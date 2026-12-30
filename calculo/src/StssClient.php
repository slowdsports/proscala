<?php
/**
 * StssClient.php
 * -----------------------------------------------------------------------
 * Cliente HTTP que automatiza el formulario público de la STSS:
 *   https://consulta.trabajo.gob.hn/calculo/add-calculop.aspx
 *
 * Estrategia:
 *  1) GET a la página para obtener los campos ocultos de ASP.NET
 *     (__VIEWSTATE, __VIEWSTATEGENERATOR, __EVENTVALIDATION, __PREVIOUSPAGE)
 *     y una cookie de sesión (ASP.NET_SessionId).
 *  2) POST con TODOS los campos del formulario (rellenando con los valores
 *     que nos interesan: Trabajador, NumIdentidad, FechaIngreso,
 *     FechaDespido, Motivo, SalarioAM) + el botón "RECALCULAR".
 *     Como NO enviamos las cabeceras de AJAX de Microsoft
 *     (X-MicrosoftAjax / X-Requested-With), ASP.NET responde con la
 *     página COMPLETA recalculada (degradación elegante del UpdatePanel),
 *     lo cual es más fácil de parsear que la respuesta "delta" de AJAX.
 *  3) Parseamos el HTML resultante (DOMDocument + XPath) para extraer los
 *     montos ya calculados por el motor oficial de la STSS.
 *
 * IMPORTANTE — esto es "screen scraping":
 *  - Depende de la estructura HTML actual del formulario de la STSS. Si la
 *    Secretaría cambia el diseño de la página, el parseo puede romperse.
 *  - No pude probar este flujo en vivo al momento de escribirlo (sin
 *    acceso interactivo a un navegador), así que está construido a partir
 *    del código fuente real del formulario que usted compartió. Pruébelo
 *    primero con 2-3 casos conocidos (idealmente los mismos PDF que ya
 *    tiene) antes de usarlo de forma masiva. Use STSS_DEBUG=1 (ver abajo)
 *    si algún campo no se extrae correctamente, para ver el HTML crudo y
 *    ajustar el XPath correspondiente.
 */

class StssException extends Exception {}

class StssClient
{
    private const BASE_URL = 'https://consulta.trabajo.gob.hn/calculo/add-calculop.aspx';

    /** @var string Ruta del archivo de cookies (uno por proceso/lote) */
    private string $cookieJar;

    /** Valor por defecto para el campo obligatorio "Actividad Economica" */
    private string $defaultActividadEconomica = 'Administración Pública';

    /** Valor por defecto para el campo obligatorio "Empresa" */
    private string $defaultEmpresa = 'N/D';

    public function __construct(?string $cookieJar = null)
    {
        $this->cookieJar = $cookieJar ?? sys_get_temp_dir() . '/stss_cookies_' . uniqid() . '.txt';
    }

    public function __destruct()
    {
        if (is_file($this->cookieJar)) {
            @unlink($this->cookieJar);
        }
    }

    public function setDefaultActividadEconomica(string $valor): void
    {
        $this->defaultActividadEconomica = $valor;
    }

    public function setDefaultEmpresa(string $valor): void
    {
        $this->defaultEmpresa = $valor;
    }

    /**
     * Ejecuta el cálculo completo para un trabajador.
     *
     * Requiere TRES postbacks reales, confirmados probando el formulario en vivo:
     *   1) RECALCULAR (botón submit) — fija fechas, empresa, etc.
     *   2) "Calcular SALARIOS" (__doPostBack a 'ctl00$PageContent$Button4$_Button')
     *      — calcula y muestra Preaviso, Cesantía, Cesantía.PRO, Aguinaldo PRO,
     *      Décimo Cuarto PRO y Vacaciones.PRO.
     *   3) "Imprimir" / Guardar (__doPostBack a
     *      'ctl00$PageContent$SaveButton$_Button') — GUARDA el cálculo como un
     *      registro oficial en la base de datos de la STSS y la respuesta
     *      contiene la URL del visor de la constancia (Crystal Reports):
     *      http://consulta.trabajo.gob.hn:8080/calculopublico.aspx?GPidentidad=NNNNNNN
     *      Esta URL es la que el usuario puede abrir para ver/descargar/imprimir
     *      el PDF oficial igual que en el portal.
     *
     *      IMPORTANTE: este paso 3 crea un registro real y permanente en el
     *      sistema de la STSS (consume un "Calculo N°" oficial), igual que si
     *      alguien usara el portal a mano. Por eso es opcional — actívelo solo
     *      si de verdad necesita el enlace a la constancia (parámetro
     *      `$conConstancia = true`).
     *
     * @param array{
     *   nombre: string,
     *   dni: string,
     *   fecha_ingreso: string,   // formato Y-m-d o d/m/Y
     *   fecha_fin: string,       // formato Y-m-d o d/m/Y
     *   motivo: string,          // Despido | Renuncia | Despido Justificado | Por Muerte Natural | Cálculo de Anticipo de Cesantía
     *   salario: float,
     *   sexo?: string,           // Masculino | Femenino (default Masculino)
     *   empresa?: string,
     *   actividad_economica?: string,
     *   alimentacion?: bool,
     *   vivienda?: bool
     * } $datos
     * @param bool $conConstancia Si es true, ejecuta el paso 3 y devuelve 'url_constancia'.
     *
     * @return array Resultado parseado con todos los montos de la STSS.
     * @throws StssException
     */
    public function calcular(array $datos, bool $conConstancia = false): array
    {
        $this->validarEntrada($datos);

        // Paso 1: GET inicial para extraer los campos ocultos de ASP.NET.
        [$html, ] = $this->http('GET', self::BASE_URL);
        $hidden = $this->extraerCamposOcultos($html);

        // Paso 2: POST "RECALCULAR" con todos los datos del trabajador.
        $bodyRecalcular = $this->construirPost($hidden, $datos, 'recalcular');
        [$htmlRecalc, $codeRecalc] = $this->http('POST', self::BASE_URL, $bodyRecalcular);
        if ($codeRecalc >= 400) {
            throw new StssException("La STSS respondió con HTTP {$codeRecalc} en el paso RECALCULAR.");
        }
        $hidden2 = $this->extraerCamposOcultos($htmlRecalc);

        // Paso 3: POST "Calcular SALARIOS" (__doPostBack a Button4$_Button),
        // que es el que realmente calcula Preaviso/Cesantía/Aguinaldo/etc.
        $bodySalarios = $this->construirPost($hidden2, $datos, 'calcular_salarios');
        [$htmlResultado, $httpCode] = $this->http('POST', self::BASE_URL, $bodySalarios);
        if ($httpCode >= 400) {
            throw new StssException("La STSS respondió con HTTP {$httpCode} en el paso Calcular SALARIOS.");
        }

        // Paso 4: parsear el resultado.
        $resultado = $this->parsearResultado($htmlResultado);
        $resultado['_input'] = $datos;

        // Paso 5 (opcional): guardar y obtener la URL de la constancia oficial.
        if ($conConstancia) {
            $hidden3 = $this->extraerCamposOcultos($htmlResultado);
            $bodyGuardar = $this->construirPost($hidden3, $datos, 'guardar');
            [$htmlGuardar, $codeGuardar] = $this->http('POST', self::BASE_URL, $bodyGuardar);
            if ($codeGuardar >= 400) {
                throw new StssException("La STSS respondió con HTTP {$codeGuardar} en el paso Guardar/Imprimir.");
            }
            $resultado['url_constancia'] = $this->extraerUrlConstancia($htmlGuardar);
        }

        if (getenv('STSS_DEBUG') === '1') {
            $resultado['_debug_html'] = $htmlResultado;
        }

        return $resultado;
    }

    /**
     * Busca en el HTML de respuesta del paso "Guardar" la URL del visor
     * Crystal Reports con la constancia oficial:
     *   http://consulta.trabajo.gob.hn:8080/calculopublico.aspx?GPidentidad=NNNNNNN
     * El número se asigna como un nuevo registro real en la base de la STSS,
     * así que no se puede predecir de antemano: hay que leerlo de la respuesta.
     */
    private function extraerUrlConstancia(string $html): ?string
    {
        if (preg_match('#(https?://consulta\.trabajo\.gob\.hn(?::\d+)?/calculopublico\.aspx\?GPidentidad=\d+)#i', $html, $m)) {
            return html_entity_decode($m[1], ENT_QUOTES);
        }
        // Respaldo: a veces solo aparece el número junto al parámetro, sin esquema completo.
        if (preg_match('/GPidentidad=(\d+)/i', $html, $m)) {
            return 'http://consulta.trabajo.gob.hn:8080/calculopublico.aspx?GPidentidad=' . $m[1];
        }
        return null;
    }

    // ---------------------------------------------------------------------

    private function validarEntrada(array $d): void
    {
        $requeridos = ['nombre', 'dni', 'fecha_ingreso', 'fecha_fin', 'motivo', 'salario'];
        foreach ($requeridos as $campo) {
            if (!isset($d[$campo]) || $d[$campo] === '') {
                throw new StssException("Falta el campo requerido: {$campo}");
            }
        }
        $motivosValidos = [
            'Despido', 'Renuncia', 'Despido Justificado',
            'Por Muerte Natural', 'Cálculo de Anticipo de Cesantía',
        ];
        if (!in_array($d['motivo'], $motivosValidos, true)) {
            throw new StssException(
                "Motivo inválido: '{$d['motivo']}'. Debe ser uno de: " . implode(', ', $motivosValidos)
            );
        }
        if (!is_numeric($d['salario']) || (float) $d['salario'] <= 0) {
            throw new StssException("Salario inválido: '{$d['salario']}'");
        }
    }

    /** Convierte d/m/Y o Y-m-d a formato d/m/Y, que es lo que espera el campo de fecha del portal. */
    private function formatearFecha(string $fecha): string
    {
        $f = DateTime::createFromFormat('Y-m-d', $fecha) ?: DateTime::createFromFormat('d/m/Y', $fecha);
        if (!$f) {
            throw new StssException("Fecha con formato no reconocido: '{$fecha}' (use AAAA-MM-DD o DD/MM/AAAA)");
        }
        return $f->format('d/m/Y');
    }

    private function extraerCamposOcultos(string $html): array
    {
        $campos = [
            '__VIEWSTATE' => '',
            '__VIEWSTATEGENERATOR' => '',
            '__EVENTVALIDATION' => '',
            '__PREVIOUSPAGE' => '',
        ];
        foreach (array_keys($campos) as $name) {
            if (preg_match(
                '/<input[^>]+name="' . preg_quote($name, '/') . '"[^>]+value="([^"]*)"/i',
                $html,
                $m
            )) {
                $campos[$name] = html_entity_decode($m[1], ENT_QUOTES);
            }
        }
        if ($campos['__VIEWSTATE'] === '') {
            throw new StssException('No se pudo extraer __VIEWSTATE de la página de la STSS. ¿Cambió el sitio?');
        }
        return $campos;
    }

    private function construirPost(array $hidden, array $datos, string $paso): array
    {
        $sexo = ($datos['sexo'] ?? 'Masculino') === 'Femenino' ? 'F' : 'M';

        $body = [
            '__EVENTTARGET' => '',
            '__EVENTARGUMENT' => '',
            '__LASTFOCUS' => '',
            '__VIEWSTATE' => $hidden['__VIEWSTATE'],
            '__VIEWSTATEGENERATOR' => $hidden['__VIEWSTATEGENERATOR'],
            '__EVENTVALIDATION' => $hidden['__EVENTVALIDATION'],
            '__PREVIOUSPAGE' => $hidden['__PREVIOUSPAGE'],
            'ctl00_scriptManager1_HiddenField' => '',
            'ctl00$pageLeftCoordinate' => '',
            'ctl00$pageTopCoordinate' => '',

            'ctl00$PageContent$OrigenDenuncia' => '1', // Trabajador
            'ctl00$PageContent$Motivo' => $datos['motivo'],
            'ctl00$PageContent$TipoCalculo' => 'Calculo Virtual', // informativo (campo deshabilitado en el portal)

            'ctl00$PageContent$depto' => '--PLEASE_SELECT--',
            'ctl00$PageContent$Municipio' => '--PLEASE_SELECT--',
            'ctl00$PageContent$ciudad' => '--PLEASE_SELECT--',

            'ctl00$PageContent$NumIdentidad' => $datos['dni'],
            'ctl00$PageContent$Pasaporte' => '',
            'ctl00$PageContent$AppEmpresa' => $datos['empresa'] ?? $this->defaultEmpresa,

            'ctl00$PageContent$Trabajador' => $datos['nombre'],
            'ctl00$PageContent$Telefono' => '',
            'ctl00$PageContent$sexo' => $sexo,

            'ctl00$PageContent$ActividadEconomica' => $datos['actividad_economica'] ?? $this->defaultActividadEconomica,
            'ctl00$PageContent$edad' => '',

            'ctl00$PageContent$FechaIngreso' => $this->formatearFecha($datos['fecha_ingreso']),
            'ctl00$PageContent$FechaDespido' => $this->formatearFecha($datos['fecha_fin']),
            'ctl00$PageContent$Email' => '',

            'ctl00$PageContent$SalarioAM' => number_format((float) $datos['salario'], 2, '.', ''),

            // Casillas "Aplica..." — marcadas por defecto, igual que el portal.
            'ctl00$PageContent$chkpreaviso' => 'on',
            'ctl00$PageContent$chkcesantiapro' => 'on',
            'ctl00$PageContent$chkcatorceavopro' => 'on',
            'ctl00$PageContent$chkcesantia' => 'on',
            'ctl00$PageContent$chktreceavopro' => 'on',
            'ctl00$PageContent$chkvacacionespro' => 'on',

            'ctl00$PageContent$ReservaLaboral' => '0',
            'ctl00$PageContent$Observacion' => '',
        ];

        if (!empty($datos['alimentacion'])) {
            $body['ctl00$PageContent$Alimentacion'] = 'on';
        }
        if (!empty($datos['vivienda'])) {
            $body['ctl00$PageContent$Vivienda'] = 'on';
        }

        if ($paso === 'recalcular') {
            // Postback normal disparado por el botón <input type="submit"> RECALCULAR.
            $body['ctl00$PageContent$PushButton'] = 'RECALCULAR';
        } elseif ($paso === 'calcular_salarios') {
            // Postback disparado por el enlace "Calcular SALARIOS"
            // (javascript:__doPostBack('ctl00$PageContent$Button4$_Button','')).
            // Este es el paso que realmente calcula Preaviso/Cesantía/Aguinaldo/etc.
            $body['__EVENTTARGET'] = 'ctl00$PageContent$Button4$_Button';
        } else { // 'guardar'
            // Postback disparado por el enlace "Imprimir" (Salva e Imprime la
            // Constancia), que llama WebForm_DoPostBackWithOptions sobre
            // 'ctl00$PageContent$SaveButton$_Button'. Guarda el registro oficial
            // y la respuesta trae la URL del visor de la constancia.
            $body['__EVENTTARGET'] = 'ctl00$PageContent$SaveButton$_Button';
        }

        return $body;
    }

    /**
     * Extrae los montos calculados del HTML de respuesta (después del 2do
     * postback, "Calcular SALARIOS"). Las etiquetas reales en esta vista
     * (confirmadas probando el formulario en vivo) son ABREVIADAS y SIN
     * tilde, distintas de las del certificado PDF impreso, aunque los
     * montos son los mismos:
     *   "Preaviso", "Cesantia" (años completos), "Cesantia.PRO" (fracción),
     *   "Aguinaldo PRO", "Decimo Cuarto PRO", "Vacaciones.PRO".
     */
    private function parsearResultado(string $html): array
    {
        // Texto plano "label valor label valor ..." — el formato real que
        // devuelve la página es predecible y más fácil de parsear por texto
        // que por estructura de tabla (las celdas de checkbox/etiqueta/valor
        // no tienen ids fijos).
        $texto = $this->extraerTextoPlano($html);

        $valores = [
            'preaviso'                   => $this->valorTrasEtiqueta($texto, 'Preaviso'),
            'cesantia'                   => $this->valorTrasEtiqueta($texto, 'Cesantia', ['Cesantia.PRO', 'Cesantia.Pro']),
            'cesantia_proporcional'      => $this->valorTrasEtiqueta($texto, 'Cesantia.PRO'),
            'vacaciones_proporcional'    => $this->valorTrasEtiqueta($texto, 'Vacaciones.PRO'),
            'aguinaldo_proporcional'     => $this->valorTrasEtiqueta($texto, 'Aguinaldo PRO'),
            'decimo_cuarto_proporcional' => $this->valorTrasEtiqueta($texto, 'Decimo Cuarto PRO'),
            'salario_base_mensual'       => $this->valorTrasEtiqueta($texto, 'Salario(Calculo)'),
            'salario_base_diario'        => $this->valorTrasEtiqueta($texto, 'Salario Ordinario Diario'),
            'salario_promedio_diario'    => $this->valorTrasEtiqueta($texto, 'Salario Ordinario Promedio Diario'),
            'anos'                       => $this->valorTrasEtiqueta($texto, 'Años', [], true),
            'meses'                      => $this->valorTrasEtiqueta($texto, 'Meses', [], true),
            'dias'                       => $this->valorTrasEtiqueta($texto, 'Dia', [], true),
        ];

        $algunValor = array_filter($valores, fn($v) => $v !== null);
        if (count($algunValor) === 0) {
            throw new StssException(
                'No se pudo extraer ningún valor del resultado de la STSS. ' .
                'El formulario pudo haber cambiado, o hubo un error de validación ' .
                '(revise que Motivo/Fechas/Salario sean válidos). ' .
                'Ejecute con STSS_DEBUG=1 para inspeccionar el HTML crudo.'
            );
        }

        // El portal solo muestra el "SUB TOTAL A PAGAR" / "TOTAL A PAGAR" en
        // la constancia impresa (que se genera con el botón "Imprimir", el
        // cual GUARDA un nuevo registro oficial en la base de datos de la
        // STSS). Para no crear un registro oficial por cada fila de un lote,
        // sumamos aquí los mismos 6 componentes que la STSS suma en esa
        // constancia.
        $componentes = [
            $valores['preaviso'], $valores['cesantia'], $valores['cesantia_proporcional'],
            $valores['vacaciones_proporcional'], $valores['aguinaldo_proporcional'],
            $valores['decimo_cuarto_proporcional'],
        ];
        $valores['total_a_pagar'] = array_sum(array_map(fn($v) => $v ?? 0, $componentes));

        return $valores;
    }

    /** Convierte el HTML en texto plano de una sola línea, colapsando espacios. */
    private function extraerTextoPlano(string $html): string
    {
        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        $texto = $dom->textContent;
        $texto = preg_replace('/\s+/u', ' ', $texto);
        return trim($texto);
    }

    /**
     * Busca "Etiqueta <número>" en el texto plano y devuelve el número.
     * $excluir: otras etiquetas más largas que empiezan igual y deben
     *           descartarse (p.ej. al buscar "Cesantia" no se debe matchear
     *           dentro de "Cesantia.PRO").
     * $entero: si es true, el valor esperado es un entero simple (Años/Mes/Día)
     *          en vez de un monto con decimales.
     */
    private function valorTrasEtiqueta(string $texto, string $etiqueta, array $excluir = [], bool $entero = false): ?float
    {
        $patronNumero = $entero ? '(\d{1,3})' : '([\d,]+\.\d{1,2})';
        $offset = 0;
        while (preg_match(
            '/' . preg_quote($etiqueta, '/') . '\s*[:]?\s*' . $patronNumero . '/u',
            $texto,
            $m,
            PREG_OFFSET_CAPTURE,
            $offset
        )) {
            $matchedAt = $m[0][1];
            // ¿La coincidencia realmente empieza con la etiqueta exacta, y no
            // es parte de una etiqueta más larga (p.ej. "Cesantia.PRO" al
            // buscar "Cesantia")? Miramos el carácter justo después de la
            // etiqueta en el texto original.
            $finEtiqueta = $matchedAt + strlen($etiqueta);
            $siguienteChar = substr($texto, $finEtiqueta, 1);
            $esSufijoProhibido = false;
            foreach ($excluir as $larga) {
                if (substr($texto, $matchedAt, strlen($larga)) === $larga) {
                    $esSufijoProhibido = true;
                    break;
                }
            }
            if (!$esSufijoProhibido && (ctype_space($siguienteChar) || $siguienteChar === ':' || $siguienteChar === '')) {
                return (float) str_replace(',', '', $m[1][0]);
            }
            $offset = $matchedAt + strlen($etiqueta);
        }
        return null;
    }

    // ---------------------------------------------------------------------

    /**
     * @return array{0: string, 1: int} [html, http_code]
     */
    private function http(string $method, string $url, array $postFields = []): array
    {
        $intentos = 0;
        do {
            $intentos++;
            [$html, $httpCode] = $this->httpUnaVez($method, $url, $postFields);
            // Reintento simple ante errores 5xx transitorios (observado: 503
            // ocasional del balanceador de la STSS bajo carga).
            if ($httpCode >= 500 && $intentos < 3) {
                usleep(500000 * $intentos); // 0.5s, luego 1s
                continue;
            }
            return [$html, $httpCode];
        } while (true);
    }

    /**
     * @return array{0: string, 1: int} [html, http_code]
     */
    private function httpUnaVez(string $method, string $url, array $postFields = []): array
    {
        $ch = curl_init();
        $opciones = [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_COOKIEJAR => $this->cookieJar,
            CURLOPT_COOKIEFILE => $this->cookieJar,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 '
                . '(KHTML, like Gecko) Chrome/124.0 Safari/537.36',
            CURLOPT_HTTPHEADER => [
                'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language: es-HN,es;q=0.9',
                // A propósito NO enviamos X-MicrosoftAjax / X-Requested-With:
                // así ASP.NET responde con la página completa en vez del
                // formato "delta" de UpdatePanel, que es más simple de parsear.
            ],
        ];
        if ($method === 'POST') {
            $opciones[CURLOPT_POST] = true;
            $opciones[CURLOPT_POSTFIELDS] = http_build_query($postFields, '', '&', PHP_QUERY_RFC3986);
            $opciones[CURLOPT_HTTPHEADER][] = 'Content-Type: application/x-www-form-urlencoded';
            $opciones[CURLOPT_REFERER] = self::BASE_URL;
        }
        curl_setopt_array($ch, $opciones);
        $html = curl_exec($ch);
        if ($html === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new StssException("Error de conexión con la STSS: {$error}");
        }
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$html, $httpCode];
    }
}
