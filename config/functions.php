<?php
// Calcula BASE_URL dinámicamente usando realpath() para resolver symlinks
(function () {
    $docRoot = rtrim(str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'])), '/');
    $appRoot  = rtrim(str_replace('\\', '/', realpath(dirname(__DIR__))), '/');
    $relative = (strpos($appRoot, $docRoot) === 0)
        ? substr($appRoot, strlen($docRoot))
        : '';
    define('BASE_URL', ($relative ?: '') . '/');
})();

// Versión del sistema (archivo VERSION; el detalle de cada versión está en CHANGELOG.md)
define('APP_VERSION', trim((string)@file_get_contents(dirname(__DIR__) . '/VERSION')) ?: '0.0.0');

/**
 * URL de un archivo estático del sistema (CSS, JS, librerías de assets/vendor) con marca de
 * versión: el navegador lo conserva en caché y lo vuelve a pedir cuando el archivo cambia.
 */
function recurso(string $ruta): string {
    $f = dirname(__DIR__) . '/' . $ruta;
    return BASE_URL . $ruta . '?v=' . (is_file($f) ? filemtime($f) : APP_VERSION);
}

// ── Número correlativo ────────────────────────────────────────────
function generarNumero(PDO $pdo, string $tabla, string $campo, string $prefijo, int $anio = 0): string {
    if (!$anio) $anio = (int) date('Y');
    // Serializa la numeración entre usuarios concurrentes: el bloqueo con nombre se
    // mantiene hasta que termina la petición (después del INSERT/commit del documento),
    // así dos usuarios guardando a la vez no obtienen el mismo correlativo.
    static $bloqueos = [];
    if (!isset($bloqueos[$tabla])) {
        // El nombre del bloqueo incluye la base de la empresa: cada empresa numera por separado
        // (SHA1 mantiene el nombre dentro del límite de 64 caracteres de GET_LOCK)
        $l = $pdo->prepare("SELECT GET_LOCK(SHA1(CONCAT(DATABASE(), '_num_', ?)), 15)");
        $l->execute([$tabla]);
        if ((int)$l->fetchColumn() !== 1) {
            throw new RuntimeException('Otro usuario está generando un documento; intente de nuevo en unos segundos.');
        }
        $bloqueos[$tabla] = true;
    }
    // Dentro de una transacción, FOR UPDATE lee el último número confirmado (no una foto vieja)
    $lectura = $pdo->inTransaction() ? ' FOR UPDATE' : '';
    $stmt = $pdo->prepare("SELECT MAX(CAST(SUBSTRING($campo, ?) AS UNSIGNED)) FROM $tabla WHERE $campo LIKE ?$lectura");
    $stmt->execute([strlen($prefijo . substr((string)$anio, -2) . '-') + 1, $prefijo . substr((string)$anio, -2) . '-%']);
    $max  = (int) $stmt->fetchColumn();
    // Tras un corte histórico (config/historico.php) el año continúa desde numeracion_inicio
    $max  = max($max, minimoNumeracion($pdo, $tabla, $anio) - 1);
    return $prefijo . substr((string)$anio, -2) . '-' . str_pad($max + 1, 4, '0', STR_PAD_LEFT);
}

// ── Vínculo interno entre anticipo ↔ liquidación ↔ orden de pago ───
// Solo enlaza los documentos; no se muestra. El número que se ve en el sistema y en print.php
// es el "número" de cada documento, que el proceso comparte (GV26-0012 → SG26-0012 → OP26-0012).
function generarProceso(PDO $pdo): int {
    $pdo->exec("INSERT INTO procesos_viaticos () VALUES ()");
    return (int)$pdo->lastInsertId();
}

// ── Formateo de moneda ────────────────────────────────────────────
function lps(float $v): string {
    return 'L. ' . number_format($v, 2, '.', ',');
}

/**
 * Monto en letras para cheques y comprobantes: 4600.5 → "CUATRO MIL SEISCIENTOS LEMPIRAS CON 50/100".
 * Hasta 999,999,999.99.
 */
function montoEnLetras(float $monto): string {
    $monto    = round(abs($monto), 2);
    $entero   = (int)floor($monto);
    $centavos = (int)round(($monto - $entero) * 100);
    if ($centavos === 100) { $entero++; $centavos = 0; }
    $unidades = ['', 'UNO', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE', 'DIEZ', 'ONCE', 'DOCE', 'TRECE',
                 'CATORCE', 'QUINCE', 'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE', 'VEINTE', 'VEINTIUNO', 'VEINTIDÓS',
                 'VEINTITRÉS', 'VEINTICUATRO', 'VEINTICINCO', 'VEINTISÉIS', 'VEINTISIETE', 'VEINTIOCHO', 'VEINTINUEVE'];
    $decenas  = [3 => 'TREINTA', 'CUARENTA', 'CINCUENTA', 'SESENTA', 'SETENTA', 'OCHENTA', 'NOVENTA'];
    $centenas = [1 => 'CIENTO', 'DOSCIENTOS', 'TRESCIENTOS', 'CUATROCIENTOS', 'QUINIENTOS', 'SEISCIENTOS', 'SETECIENTOS', 'OCHOCIENTOS', 'NOVECIENTOS'];
    // 0–999; $apocope: "UN" / "VEINTIÚN" / "… Y UN" delante de MIL, MILLONES o LEMPIRAS
    $menorMil = function (int $n, bool $apocope) use ($unidades, $decenas, $centenas): string {
        if ($n === 100) return 'CIEN';
        $partes = [];
        if ($n >= 100) { $partes[] = $centenas[intdiv($n, 100)]; $n %= 100; }
        if ($n >= 30) { $partes[] = $decenas[intdiv($n, 10)] . ($n % 10 ? ' Y ' . $unidades[$n % 10] : ''); }
        elseif ($n > 0) { $partes[] = $unidades[$n]; }
        $t = implode(' ', $partes);
        if ($apocope) $t = preg_replace(['/VEINTIUNO$/u', '/UNO$/u'], ['VEINTIÚN', 'UN'], $t);
        return $t;
    };
    $millones = intdiv($entero, 1000000); $miles = intdiv($entero % 1000000, 1000); $resto = $entero % 1000;
    $partes = [];
    if ($millones) $partes[] = $millones === 1 ? 'UN MILLÓN' : $menorMil($millones, true) . ' MILLONES';
    if ($miles)    $partes[] = $miles === 1 ? 'MIL' : $menorMil($miles, true) . ' MIL';
    if ($resto)    $partes[] = $menorMil($resto, true);
    $texto = $partes ? implode(' ', $partes) : 'CERO';
    if ($millones && !$miles && !$resto) $texto .= ' DE';   // "UN MILLÓN DE LEMPIRAS"
    return $texto . ($entero === 1 ? ' LEMPIRA' : ' LEMPIRAS') . ' CON ' . str_pad((string)$centavos, 2, '0', STR_PAD_LEFT) . '/100';
}

function fmtFecha(string $d): string {
    if (!$d || $d === '0000-00-00') return '—';
    return date('d/m/Y', strtotime($d));
}

/** Nombre del mes en español (1 = Enero); date('F') daría el nombre en inglés. */
function nombreMes(int $mes): string {
    return ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'][$mes - 1] ?? '';
}

// ── Planillas quincenales o mensuales (planilla_periodos.tipo) ─────
// Una mensual se guarda con quincena = 'segunda' (el índice único es año + mes + quincena) y no
// convive con quincenales del mismo mes. El sueldo es sueldo mensual / 30 × días trabajados (mes
// comercial). Las deducciones de cada empleado se configuran por quincena: la mensual lleva el doble.

function esPlanillaMensual(array $p): bool { return ($p['tipo'] ?? 'quincenal') === 'mensual'; }

/** Días de un período completo: 15 la quincena, 30 el mes. */
function diasPeriodoPlanilla(array $p): int { return esPlanillaMensual($p) ? 30 : 15; }

/** Veces la deducción quincenal del empleado que lleva el período. */
function factorDeduccionesPlanilla(array $p): int { return esPlanillaMensual($p) ? 2 : 1; }

/** "1ª Quincena (1-15)", "2ª Quincena (16-31)" o "Mensual (1-31)"; $corto sin el rango. */
function nombrePeriodoPlanilla(array $p, bool $corto = false): string {
    if (esPlanillaMensual($p)) return $corto ? 'Mensual' : 'Mensual (1-' . date('t', mktime(0, 0, 0, (int)$p['mes'], 1, (int)$p['anio'])) . ')';
    $n = $p['quincena'] === 'primera' ? '1ª Quincena' : '2ª Quincena';
    return $corto ? $n : $n . ($p['quincena'] === 'primera' ? ' (1-15)' : ' (16-31)');
}

/**
 * Días trabajados de un empleado en el período: el período completo, o desde su ingreso si entró
 * durante el período (días comerciales: el día 31 no cuenta). 0 si ingresó después del período.
 */
function diasTrabajadosPlanilla(array $p, ?string $fechaIngreso): int {
    $completo = diasPeriodoPlanilla($p);
    if (!$fechaIngreso || $fechaIngreso <= $p['fecha_inicio']) return $completo;
    if ($fechaIngreso > $p['fecha_fin']) return 0;
    $desde = esPlanillaMensual($p) || $p['quincena'] === 'primera' ? 1 : 16;   // primer día del período
    return max(1, min($completo, $completo - (min(30, (int)date('j', strtotime($fechaIngreso))) - $desde)));
}

/**
 * Anula una planilla (estado 'anulada'): se conserva con su detalle y queda fuera de la regla del
 * mes (se puede generar otra para ese período), de los reportes y de la edición. Sus órdenes de
 * pago aún no pagadas pasan a 'anulada'; una ya pagada se conserva: el dinero salió. El motivo
 * queda en las notas. Devuelve ['numero', 'ops_anuladas' => [num…], 'ops_pagadas' => [num…]].
 */
function anularPlanilla(PDO $pdo, int $id, string $motivo): array {
    $s = $pdo->prepare("SELECT id, numero, estado, notas FROM planilla_periodos WHERE id = ?");
    $s->execute([$id]);
    $p = $s->fetch();
    if (!$p) throw new RuntimeException('Planilla no encontrada.');
    if ($p['estado'] === 'anulada') throw new RuntimeException('La planilla ya está anulada.');
    $nota = 'Anulada el ' . date('d/m/Y') . ($p['estado'] === 'pagada' ? ' (estaba pagada)' : '') . ': ' . $motivo;
    $pdo->prepare("UPDATE planilla_periodos SET estado = 'anulada', notas = TRIM(CONCAT(COALESCE(notas, ''), '\n', ?)) WHERE id = ?")->execute([$nota, $id]);
    $s = $pdo->prepare("SELECT numero, estado FROM ordenes_pago WHERE origen_tabla = 'planilla_periodos' AND origen_id = ? AND estado <> 'anulada'");
    $s->execute([$id]);
    $ops = $s->fetchAll();
    $pdo->prepare("UPDATE ordenes_pago SET estado = 'anulada' WHERE origen_tabla = 'planilla_periodos' AND origen_id = ? AND estado NOT IN ('pagada', 'anulada')")->execute([$id]);
    return ['numero' => $p['numero'] ?: "#$id",
            'ops_anuladas' => array_column(array_filter($ops, fn($o) => $o['estado'] !== 'pagada'), 'numero'),
            'ops_pagadas'  => array_column(array_filter($ops, fn($o) => $o['estado'] === 'pagada'), 'numero')];
}

// ── Cálculos de Planilla Honduras ─────────────────────────────────
function calcularPlanilla(float $sueldoMensual, array $_config = []): array {
    // Todas las deducciones se ingresan manualmente en cada planilla
    $q = $sueldoMensual / 2;
    return [
        'sueldo_quincenal' => $q,
        'ihss_empleado'    => 0.0,
        'ihss_patronal'    => 0.0,
        'rap_empleado'     => 0.0,
        'rap_patronal'     => 0.0,
        'infop'            => 0.0,
        'isr'              => 0.0,
        'total_deducciones'=> 0.0,
        'sueldo_neto'      => $q,
    ];
}

function calcularISRQuincenal(float $sueldoQ, float $exentoAnual = 142771.50): float {
    $anual = $sueldoQ * 24;
    if ($anual <= $exentoAnual) return 0;

    $t1Max = 214157.26;
    $t2Max = 321235.88;
    $t3Max = 642471.75;

    $isr = 0;
    $sujeto = $anual - $exentoAnual;

    if ($anual <= $t1Max) {
        $isr = $sujeto * 0.15;
    } elseif ($anual <= $t2Max) {
        $isr  = ($t1Max - $exentoAnual) * 0.15;
        $isr += ($anual - $t1Max) * 0.20;
    } elseif ($anual <= $t3Max) {
        $isr  = ($t1Max - $exentoAnual) * 0.15;
        $isr += ($t2Max - $t1Max) * 0.20;
        $isr += ($anual - $t2Max) * 0.25;
    } else {
        $isr  = ($t1Max - $exentoAnual) * 0.15;
        $isr += ($t2Max - $t1Max) * 0.20;
        $isr += ($t3Max - $t2Max) * 0.25;
        $isr += ($anual - $t3Max) * 0.25;
    }

    return round($isr / 24, 2);
}

// ── Distribución de planillas por proyecto ────────────────────────
// Filas sin distribución se tratan como 100% "Sin proyecto" (proyecto_id 0).

/** Limpia y valida las filas enviadas por el editor; cada campo % debe sumar 100. Responde jsonErr si no es válido. */
function parseDistribucion(array $rows, array $campos): array {
    $labels = ['pct_salario' => 'salario', 'pct_patronal' => 'costo patronal', 'porcentaje' => 'beneficio'];
    $out = [];
    foreach ($rows as $r) {
        $pid = (int)($r['proyecto_id'] ?? 0);
        if (!$pid) continue;
        if (isset($out[$pid])) jsonErr('Un proyecto aparece más de una vez en la distribución.');
        $fila = ['proyecto_id' => $pid];
        foreach ($campos as $c) {
            $v = round((float)str_replace(',', '', $r[$c] ?? '0'), 6);
            if ($v < 0 || $v > 100) jsonErr('Los porcentajes deben estar entre 0 y 100.');
            $fila[$c] = $v;
        }
        if (array_sum(array_intersect_key($fila, array_flip($campos))) > 0) $out[$pid] = $fila;
    }
    if ($out) {
        foreach ($campos as $c) {
            $suma = array_sum(array_column($out, $c));
            if (abs($suma - 100) > 0.001) {
                jsonErr('El % de ' . ($labels[$c] ?? $c) . ' suma ' . number_format($suma, 2) . '%; debe sumar 100%.');
            }
        }
    }
    return array_values($out);
}

/** Reparte $monto según porcentajes [clave => %]; el proyecto con mayor % absorbe el redondeo. */
function repartirMonto(float $monto, array $pcts): array {
    $res = []; $acum = 0.0;
    $mayor = array_search(max($pcts), $pcts, true);
    foreach ($pcts as $k => $p) {
        if ($k === $mayor) continue;
        $res[$k] = round($monto * $p / 100, 2);
        $acum += $res[$k];
    }
    $res[$mayor] = round($monto - $acum, 2);
    return $res;
}

/**
 * Reparte los montos de una fila de planilla entre sus proyectos.
 * $grupos: [campo_pct => [columnas a repartir con ese %]].
 * Devuelve [proyecto_id => ['proyecto_id', campo_pct..., columna...]].
 */
function repartirFila(array $fila, array $dist, array $grupos): array {
    if (!$dist) $dist = [['proyecto_id' => 0] + array_fill_keys(array_keys($grupos), 100)];
    $out = [];
    foreach ($dist as $d) $out[(int)$d['proyecto_id']] = ['proyecto_id' => (int)$d['proyecto_id']];
    foreach ($grupos as $campoPct => $columnas) {
        $pcts = [];
        foreach ($dist as $d) {
            $pid = (int)$d['proyecto_id'];
            $pcts[$pid] = (float)$d[$campoPct];
            $out[$pid][$campoPct] = (float)$d[$campoPct];
        }
        foreach ($columnas as $col) {
            foreach (repartirMonto((float)$fila[$col], $pcts) as $pid => $v) $out[$pid][$col] = $v;
        }
    }
    return $out;
}

/**
 * Reparte todas las filas de una planilla y acumula un resumen por proyecto.
 * Devuelve [[detalle_id => reparto], [proyecto_id => totales]] con "Sin proyecto" (0) al final.
 */
function resumirDistribucion(array $detalle, array $dist, array $grupos, callable $derivar): array {
    $porFila = $resumen = [];
    foreach ($detalle as $d) {
        $rep = repartirFila($d, $dist[$d['id']] ?? [], $grupos);
        foreach ($rep as $pid => $r) {
            $rep[$pid] = $r = $derivar($r);
            $resumen[$pid]['proyecto_id'] = $pid;
            $resumen[$pid]['empleados']   = ($resumen[$pid]['empleados'] ?? 0) + 1;
            foreach ($r as $k => $v) {
                if ($k === 'proyecto_id' || isset($grupos[$k])) continue;
                $resumen[$pid][$k] = round(($resumen[$pid][$k] ?? 0) + $v, 2);
            }
        }
        $porFila[$d['id']] = $rep;
    }
    uksort($resumen, fn($a, $b) => ($a === 0) <=> ($b === 0) ?: $a <=> $b);
    return [$porFila, $resumen];
}

/** Planilla quincenal: % salario reparte bruto y deducciones; % patronal reparte IHSS/RAP patronal. */
function distribuirQuincenal(array $detalle, array $dist): array {
    return resumirDistribucion($detalle, $dist,
        ['pct_salario' => ['total_bruto', 'total_deducciones'], 'pct_patronal' => ['ihss_patronal', 'rap_patronal']],
        function (array $r): array {
            $r['sueldo_neto'] = round($r['total_bruto'] - $r['total_deducciones'], 2);
            $r['costo_total'] = round($r['total_bruto'] + $r['ihss_patronal'] + $r['rap_patronal'], 2);
            return $r;
        });
}

/** Planilla de beneficios: el % reparte el beneficio y su deducción. */
function distribuirBeneficios(array $detalle, array $dist): array {
    return resumirDistribucion($detalle, $dist,
        ['porcentaje' => ['sueldo_mensual', 'deduccion']],
        function (array $r): array {
            $r['neto'] = round($r['sueldo_mensual'] - $r['deduccion'], 2);
            return $r;
        });
}

/** Porcentaje legible: hasta 2 decimales, sin ceros sobrantes (42.857143 → "42.86"). */
function fmtPct(float $v): string {
    return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
}

/** Etiqueta corta de un proyecto para badges / reportes. */
function proyectoLabel(array $proyMap, int $pid, bool $largo = false): string {
    if (!$pid || !isset($proyMap[$pid])) return 'Sin proyecto';
    return $largo ? $proyMap[$pid]['codigo'] . ' — ' . $proyMap[$pid]['nombre'] : $proyMap[$pid]['codigo'];
}

/** Distribución guardada de varias filas de detalle: [detalle_id => [filas]]. */
function cargarDistribucion(PDO $pdo, string $tabla, array $detalleIds): array {
    if (!in_array($tabla, ['planilla_detalle_proyectos', 'planilla_beneficios_detalle_proyectos'], true) || !$detalleIds) return [];
    $marks = implode(',', array_fill(0, count($detalleIds), '?'));
    $s = $pdo->prepare("SELECT * FROM `{$tabla}` WHERE detalle_id IN ($marks) ORDER BY id");
    $s->execute(array_values($detalleIds));
    $out = [];
    foreach ($s->fetchAll() as $r) $out[$r['detalle_id']][] = $r;
    return $out;
}

/** Catálogo de proyectos indexado por id (incluye cerrados, para planillas históricas). */
function proyectosMap(PDO $pdo): array {
    $map = [];
    foreach ($pdo->query("SELECT id, codigo, nombre, estado FROM proyectos ORDER BY nombre")->fetchAll() as $p) $map[$p['id']] = $p;
    return $map;
}

// ── Config helper ──────────────────────────────────────────────────
function getConfig(PDO $pdo, string $clave, string $default = ''): string {
    // Caché por conexión: los cron recorren varias empresas en la misma ejecución
    static $cache = [];
    $k = spl_object_id($pdo) . "\0" . $clave;
    if (!isset($cache[$k])) {
        $s = $pdo->prepare("SELECT valor FROM configuracion WHERE clave = ?");
        $s->execute([$clave]);
        $cache[$k] = $s->fetchColumn() ?: $default;
    }
    return $cache[$k];
}

function getAllConfig(PDO $pdo): array {
    $rows = $pdo->query("SELECT clave, valor FROM configuracion")->fetchAll();
    $cfg  = [];
    foreach ($rows as $r) $cfg[$r['clave']] = $r['valor'];
    return $cfg;
}

// ── Logo de la empresa ─────────────────────────────────────────────
// Cada empresa sube su logo en Configuración; se guarda en esta carpeta.
const LOGOS_DIR = 'assets/uploads/logos/';

/** Ruta relativa del logo de la empresa, o '' si no tiene. Solo acepta archivos de LOGOS_DIR. */
function logoEmpresa(PDO $pdo): string {
    $s = $pdo->prepare("SELECT valor FROM configuracion WHERE clave = 'logo'");
    $s->execute();
    return rutaLogo($s->fetchColumn() ?: '');
}

/** Logo de la empresa como data URI (para documentos impresos y PDF), o '' si no tiene. */
function logoEmpresaDataUri(PDO $pdo): string {
    return logoDataUri(logoEmpresa($pdo));
}

/** Ruta relativa de un archivo de logo guardado en LOGOS_DIR, o '' si no existe. */
function rutaLogo(?string $archivo): string {
    $archivo = basename((string)$archivo);
    return ($archivo !== '' && is_file(dirname(__DIR__) . '/' . LOGOS_DIR . $archivo)) ? LOGOS_DIR . $archivo : '';
}

/** Imagen de LOGOS_DIR como data URI, o '' si la ruta está vacía. */
function logoDataUri(string $ruta): string {
    if ($ruta === '') return '';
    $abs = dirname(__DIR__) . '/' . $ruta;
    return 'data:' . mime_content_type($abs) . ';base64,' . base64_encode(file_get_contents($abs));
}

/**
 * Valida y guarda en LOGOS_DIR un logo subido ($_FILES[...]): PNG, JPG o WEBP de hasta 2 MB.
 * Devuelve el nombre del archivo guardado; si no es válido responde el error (jsonErr).
 */
function guardarLogoSubido(?array $archivo, string $prefijo): string {
    if (!$archivo || $archivo['error'] !== UPLOAD_ERR_OK) jsonErr('No se recibió ningún archivo.');
    $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][mime_content_type($archivo['tmp_name'])] ?? null;
    if (!$ext) jsonErr('Solo se permiten imágenes PNG, JPG o WEBP.');
    if ($archivo['size'] > 2 * 1024 * 1024) jsonErr('El logo no debe superar 2 MB.');
    $dir = dirname(__DIR__) . '/' . LOGOS_DIR;
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $nuevo = $prefijo . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($archivo['tmp_name'], $dir . $nuevo)) jsonErr('No se pudo guardar el archivo.');
    return $nuevo;
}

// ── Logo del donante (por proyecto) ────────────────────────────────
// Sale a la derecha del encabezado de los documentos impresos de ese proyecto.
/** Logo del donante del proyecto como data URI, o '' si el proyecto no tiene (o no hay proyecto). */
function logoProyectoDataUri(PDO $pdo, ?int $proyectoId): string {
    static $cache = [];
    if (!$proyectoId) return '';
    $k = spl_object_id($pdo) . "\0" . $proyectoId;
    if (!isset($cache[$k])) {
        $s = $pdo->prepare("SELECT logo FROM proyectos WHERE id = ?");
        $s->execute([$proyectoId]);
        $cache[$k] = logoDataUri(rutaLogo($s->fetchColumn() ?: ''));
    }
    return $cache[$k];
}

// ── Respuestas JSON ────────────────────────────────────────────────
function jsonOk(array $data = [], string $msg = 'OK'): void {
    $GLOBALS['_resultado'] = ['ok', $msg, $data['id'] ?? null];   // para la bitácora (registrarPeticion)
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'message' => $msg] + $data);
    exit;
}

function jsonErr(string $msg, int $code = 400): void {
    $GLOBALS['_resultado'] = ['error', $msg, null];
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => $msg]);
    exit;
}

function isAjax(): bool {
    return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
}

// ── Estado badge ───────────────────────────────────────────────────
function estadoBadge(string $estado): string {
    $map = [
        'pendiente'   => 'warning',
        'aprobada'    => 'success',
        'rechazada'   => 'danger',
        'pagada'      => 'info',
        'liquidada'   => 'info',
        'borrador'    => 'secondary',
        'procesada'   => 'primary',
        'emitida'     => 'primary',
        'completa'    => 'success',
        'parcial'     => 'warning',
        'cotizando'   => 'warning',
        'adjudicada'  => 'success',
        'anulada'     => 'dark',
        'activo'      => 'success',
        'cerrado'     => 'secondary',
        'suspendido'  => 'warning',
    ];
    $cls = $map[$estado] ?? 'secondary';
    return "<span class=\"badge bg-{$cls}\">" . ucfirst($estado) . "</span>";
}

// ── Tipo de Anticipo (viaje/viáticos o compra de insumos/activos) ──
function tipoAnticipoLabel(string $tipo): string {
    return $tipo === 'compra' ? 'Compra de Insumos/Activos' : 'Viaje (Viáticos)';
}

function tipoAnticipoIcon(string $tipo): string {
    return $tipo === 'compra' ? 'fa-box-open' : 'fa-plane-departure';
}

function tipoAnticipoBadge(string $tipo): string {
    $cls = $tipo === 'compra' ? 'secondary' : 'primary';
    return "<span class=\"badge bg-{$cls}\"><i class=\"fas " . tipoAnticipoIcon($tipo) . "\"></i> " . tipoAnticipoLabel($tipo) . "</span>";
}

// ── Vehículo de un anticipo (gastos_viaje) ─────────────────────────
// Quien pide el anticipo indica si necesita vehículo: del… al… y una breve descripción. El PDF del
// anticipo lleva entonces la hoja "Solicitud de vehículo" y, ya revisado y autorizado, se imprime el
// "Acta de recepción de vehículo" (print.php?tipo=arv).

/** Datos del vehículo del formulario del anticipo (columnas de gastos_viaje), o el motivo si están incompletos. */
function datosVehiculoDelFormulario(array $post) {
    if (empty($post['requiere_vehiculo'])) {
        return ['requiere_vehiculo' => 0, 'vehiculo_desde' => null, 'vehiculo_hasta' => null, 'vehiculo_descripcion' => null];
    }
    $fecha = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) && strtotime((string)$v) ? (string)$v : null;
    $desde = $fecha($post['vehiculo_desde'] ?? '');
    $hasta = $fecha($post['vehiculo_hasta'] ?? '');
    $desc  = trim((string)($post['vehiculo_descripcion'] ?? ''));
    if (!$desde || !$hasta) return 'Indique desde y hasta qué fecha necesita el vehículo.';
    if ($hasta < $desde) return 'La fecha final del uso del vehículo no puede ser anterior a la inicial.';
    if ($desc === '') return 'Describa brevemente para qué necesita el vehículo.';
    return ['requiere_vehiculo' => 1, 'vehiculo_desde' => $desde, 'vehiculo_hasta' => $hasta, 'vehiculo_descripcion' => mb_substr($desc, 0, 2000)];
}

/** ¿Ya se puede imprimir el Acta de recepción de vehículo? (lo pidió y el anticipo está revisado y autorizado) */
function actaVehiculoDisponible(array $gv): bool {
    return !empty($gv['requiere_vehiculo']) && in_array($gv['estado'] ?? '', ['aprobada', 'liquidada'], true);
}

/** Días calendario entre dos fechas, ambas incluidas. */
function diasIncluidos(?string $desde, ?string $hasta): int {
    if (!$desde || !$hasta) return 0;
    return max(0, (int)round((strtotime($hasta) - strtotime($desde)) / 86400) + 1);
}

// ── Paginación ────────────────────────────────────────────────────
function paginate(int $total, int $page, int $perPage = 20, string $url = ''): array {
    $pages   = (int) ceil($total / $perPage);
    $offset  = ($page - 1) * $perPage;
    return compact('total', 'page', 'pages', 'perPage', 'offset');
}

// ── Urgencia badge ────────────────────────────────────────────────
function urgenciaBadge(string $urgencia): string {
    $map = ['normal' => 'secondary', 'urgente' => 'warning', 'muy_urgente' => 'danger'];
    $cls = $map[$urgencia] ?? 'secondary';
    $lbl = str_replace('_', ' ', ucfirst($urgencia));
    return "<span class=\"badge bg-{$cls}\">{$lbl}</span>";
}
