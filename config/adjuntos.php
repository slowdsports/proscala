<?php
// ── Documentos adjuntos de los procesos y expedientes ──────────────
// Facturas, recibos, fotos tomadas con el celular… de cualquier proceso de EDICION_PROCESOS, y
// los expedientes de EXPEDIENTES (p. ej. el expediente digital de cada empleado).
// Los sube quien puede ver el proceso (también quien lo creó, aun ya pagado); los archivos
// viven en ADJUNTOS_DIR/<empresa>/<tabla>/<id>/, carpeta cerrada a la web: solo se sirven
// por adjuntos.php, que valida el acceso al proceso.
const ADJUNTOS_DIR    = 'assets/uploads/adjuntos/';
const ADJUNTOS_MAX_MB = 10;
const ADJUNTOS_TIPOS  = [
    'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif',
    'image/heic' => 'heic', 'image/heif' => 'heif',
    'application/pdf' => 'pdf', 'text/xml' => 'xml', 'application/xml' => 'xml',
    'application/msword' => 'doc', 'application/vnd.ms-excel' => 'xls',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'       => 'xlsx',
];
// Lo que acepta el selector de archivos (el servidor vuelve a validar el contenido)
const ADJUNTOS_ACCEPT = 'image/*,application/pdf,.pdf,.xml,.doc,.docx,.xls,.xlsx,.heic,.heif';

// Expedientes: registros que no son procesos pero guardan documentos, clasificados por categoría.
// Los ve y completa quien tiene acceso al módulo (información personal: no hay acceso "propio").
const EXPEDIENTES = [
    'empleados.php' => ['tabla' => 'empleados', 'titulo' => 'Expediente digital', 'categorias' => [
        'Identificación (DNI, RTN, licencia)', 'Contrato y adendas', 'Hoja de vida', 'Títulos y certificados',
        'Antecedentes penales y policiales', 'Constancias y referencias', 'Evaluaciones de desempeño',
        'Acciones de personal (memorandos, amonestaciones)', 'Salud y seguros', 'Planillas y pagos', 'Otros',
    ]],
    // Proveedores y consultores (proveedores.php?action=expediente)
    'proveedores.php' => ['tabla' => 'proveedores', 'titulo' => 'Expediente del proveedor', 'categorias' => [
        'Identificación (DNI)', 'RTN', 'Antecedentes penales y policiales', 'Hoja de vida', 'Títulos y certificados',
        'Contrato de servicios y adendas', 'Escritura, registro mercantil y permisos', 'Solvencias y constancias',
        'Cuenta bancaria', 'Otros',
    ]],
];

// Secciones de un proceso con su propio panel, aparte de "Documentos adjuntos": se guardan en la
// misma tabla con la sección como categoría, solo admiten imágenes y se imprimen en su documento.
// (gastos_solicitud.php: las fotos del Formulario de reporte de viaje, print.php?tipo=rv)
const FOTOS_VIAJE = 'Registro fotográfico del viaje';
const ADJUNTOS_SECCIONES = [
    'gastos_solicitud.php' => [FOTOS_VIAJE => 'Fotos de la gira: actividades, lugares visitados, participantes… Se imprimen en el Formulario de reporte de viaje.'],
];
const ADJUNTOS_IMAGENES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

// Comprobante de pago de cada empleado en los recibos de una planilla (plv, pav, pbv): un PDF por
// empleado (copia del cheque o comprobante de la transferencia), guardado como adjunto de la planilla
// con la categoría COMPROBANTE_EMPLEADO . <empleado_id>. No sale en "Documentos adjuntos": se sube en
// la fila del empleado y, al descargar el PDF de los recibos, va en las hojas que siguen a su recibo.
const COMPROBANTE_EMPLEADO = 'Comprobante de pago · empleado ';
const COMPROBANTE_PLANILLAS = [   // módulo => [tabla de detalle, columna de la planilla]
    'planillas.php'            => ['planilla_detalle',            'periodo_id'],
    'planillas_asignacion.php' => ['planilla_asignacion_detalle', 'asignacion_id'],
    'planillas_beneficios.php' => ['planilla_beneficios_detalle', 'beneficio_id'],
];

function esComprobanteEmpleado(?string $categoria): bool {
    return $categoria !== null && str_starts_with($categoria, COMPROBANTE_EMPLEADO);
}

/** Comprobantes de pago de los empleados de una planilla: [empleado_id => adjunto] (el más reciente). */
function comprobantesEmpleados(PDO $pdo, string $modulo, int $id): array {
    $tabla = tablaAdjuntos($modulo);
    if (!$tabla || !isset(COMPROBANTE_PLANILLAS[$modulo])) return [];
    $s = $pdo->prepare("SELECT a.*, u.nombre AS usuario FROM adjuntos a LEFT JOIN usuarios u ON u.id = a.usuario_id
                        WHERE a.tabla = ? AND a.registro_id = ? AND a.categoria LIKE ? ORDER BY a.id");
    $s->execute([$tabla, $id, COMPROBANTE_EMPLEADO . '%']);
    $lista = [];
    foreach ($s->fetchAll() as $a) $lista[(int)substr($a['categoria'], strlen(COMPROBANTE_EMPLEADO))] = $a;
    return $lista;
}

/** ¿El empleado está en la planilla? */
function empleadoEnPlanilla(PDO $pdo, string $modulo, int $id, int $empleadoId): bool {
    if (!isset(COMPROBANTE_PLANILLAS[$modulo])) return false;
    [$det, $fk] = COMPROBANTE_PLANILLAS[$modulo];
    $s = $pdo->prepare("SELECT 1 FROM `$det` WHERE `$fk` = ? AND empleado_id = ? LIMIT 1");
    $s->execute([$id, $empleadoId]);
    return (bool)$s->fetchColumn();
}

/**
 * Comprobantes de pago para los recibos impresos de una planilla ($detalle ya filtrado, en el orden
 * de los recibos). Devuelve [porHoja, vistas]: porHoja = [índice del recibo => [ruta del PDF]] para
 * pdf_download.php (unirPdfs, tras su recibo); vistas = [[nombre del empleado, adjunto, legible]]
 * para verlos en pantalla.
 */
function comprobantesParaRecibos(PDO $pdo, string $modulo, int $id, array $detalle, string $campoNombre): array {
    $comp = comprobantesEmpleados($pdo, $modulo, $id);
    $porHoja = []; $vistas = [];
    foreach (array_values($detalle) as $i => $d) {
        $a = $comp[(int)$d['empleado_id']] ?? null;
        if (!$a || !is_file($ruta = rutaAdjunto($a))) continue;
        $legible = pdfLegible($ruta);
        if ($legible) $porHoja[$i] = [$ruta];
        $vistas[] = [$d[$campoNombre], $a, $legible];
    }
    return [$porHoja, $vistas];
}

/** Celda del comprobante de pago de un empleado en la tabla de la planilla (subir / ver / quitar). */
function htmlComprobanteEmpleado(string $modulo, int $id, int $empleadoId, ?array $a, bool $quitar): string {
    $datos = 'data-modulo="' . htmlspecialchars($modulo) . '" data-id="' . $id . '" data-emp="' . $empleadoId . '"';
    if (!$a) return '<span class="comp-emp" ' . $datos . '><a href="#" class="ms-1" style="color:var(--text-2);font-size:.75rem" '
        . 'title="Subir el comprobante de pago (PDF): se imprime junto a su voucher" onclick="ComprobanteEmp.elegir(this);return false">'
        . '<i class="fas fa-paperclip"></i></a></span>';
    $url = BASE_URL . 'adjuntos.php?action=ver&id=' . (int)$a['id'];
    return '<span class="comp-emp" ' . $datos . '><a href="' . $url . '" target="_blank" rel="noopener" class="ms-1 text-success" style="font-size:.75rem" '
        . 'title="Comprobante de pago: ' . htmlspecialchars($a['nombre']) . '"><i class="fas fa-receipt"></i></a>'
        . ($quitar ? '<a href="#" class="ms-1 text-danger" style="font-size:.7rem" title="Quitar el comprobante de pago" '
                     . 'onclick="ComprobanteEmp.quitar(this,' . (int)$a['id'] . ');return false"><i class="fas fa-xmark"></i></a>' : '')
        . '</span>';
}

/** La celda en la fila del empleado; $comp: comprobantesEmpleados() de la planilla. */
function celdaComprobanteEmpleado(PDO $pdo, string $modulo, int $id, int $empleadoId, array $comp): string {
    $a = $comp[$empleadoId] ?? null;
    return htmlComprobanteEmpleado($modulo, $id, $empleadoId, $a, $a && puedeQuitarAdjunto($pdo, $a, $modulo) === true);
}

/** Sección válida del proceso (ADJUNTOS_SECCIONES), o null. */
function seccionAdjunto(string $modulo, ?string $categoria): ?string {
    return $categoria !== null && isset(ADJUNTOS_SECCIONES[$modulo][$categoria]) ? $categoria : null;
}

/**
 * Adjuntos de un panel: los de la sección $seccion o, sin ella, los "Documentos adjuntos" (sin las
 * fotos de las secciones del proceso). Los expedientes no tienen secciones.
 */
function adjuntosPanel(PDO $pdo, string $modulo, int $id, ?string $seccion = null): array {
    // Los comprobantes de pago de los empleados de una planilla van en su fila, no en el panel
    $lista = array_values(array_filter(adjuntosDe($pdo, tablaAdjuntos($modulo), $id), fn($a) => !esComprobanteEmpleado($a['categoria'])));
    $secciones = array_keys(ADJUNTOS_SECCIONES[$modulo] ?? []);
    if (!$secciones) return $lista;
    return array_values(array_filter($lista, fn($a) => $seccion !== null
        ? $a['categoria'] === $seccion
        : !in_array($a['categoria'], $secciones, true)));
}

/** Tabla donde se guardan los registros del módulo (proceso o expediente), o null si no admite adjuntos. */
function tablaAdjuntos(string $modulo): ?string {
    return EDICION_PROCESOS[$modulo]['tabla'] ?? EXPEDIENTES[$modulo]['tabla'] ?? null;
}

/** Extensión segura del archivo subido según su contenido, o null si no se permite. */
function tipoAdjunto(string $tmp, string $nombre): ?array {
    $mime = mime_content_type($tmp) ?: '';
    if (isset(ADJUNTOS_TIPOS[$mime])) return [$mime, ADJUNTOS_TIPOS[$mime]];
    // Office moderno se detecta a veces como zip, y HEIC (iPhone) como binario genérico
    $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
    $porExt = ['docx' => ['application/zip'], 'xlsx' => ['application/zip'],
               'heic' => ['application/octet-stream'], 'heif' => ['application/octet-stream']];
    if (in_array($mime, $porExt[$ext] ?? [], true)) return [array_search($ext, ADJUNTOS_TIPOS, true), $ext];
    return null;
}

/** Archivos recibidos en un campo múltiple (name="campo[]"), como lista de [nombre, tmp, tamano, error]. */
function archivosSubidos(string $campo): array {
    $f = $_FILES[$campo] ?? null;
    if (!$f || !is_array($f['name'])) return [];
    $lista = [];
    foreach ($f['name'] as $i => $nombre) {
        if ($nombre === '' && $f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        $lista[] = ['nombre' => trim(basename(str_replace('\\', '/', (string)$nombre))) ?: 'documento',
                    'tmp' => $f['tmp_name'][$i], 'tamano' => (int)$f['size'][$i], 'error' => (int)$f['error'][$i]];
    }
    return $lista;
}

/** ¿Se puede guardar este archivo? null si sí; si no, el motivo. Devuelve también [mime, ext] en $tipo. */
function validarAdjunto(array $a, ?array &$tipo = null): ?string {
    if (in_array($a['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $a['tamano'] > adjuntosMaxMb() * 1048576) {
        return 'supera ' . adjuntosMaxMb() . ' MB';
    }
    if ($a['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($a['tmp'])) return 'no se recibió completo';
    $tipo = tipoAdjunto($a['tmp'], $a['nombre']);
    return $tipo ? null : 'tipo de archivo no permitido';
}

/**
 * Guarda un archivo subido como adjunto del proceso ($rechazoId: evidencia de un rechazo).
 * true o el motivo por el que no se guardó.
 */
function guardarAdjunto(PDO $pdo, string $tabla, int $id, array $a, ?int $rechazoId = null, ?string $categoria = null) {
    if ($motivo = validarAdjunto($a, $tipo)) return $motivo;
    [$mime, $ext] = $tipo;
    $archivo = "$tabla/$id/" . bin2hex(random_bytes(10)) . '.' . $ext;
    $destino = rutaAdjunto(['archivo' => $archivo]);
    if (!is_dir(dirname($destino)) && !@mkdir(dirname($destino), 0755, true)) return 'no se pudo crear la carpeta en el servidor';
    if (!move_uploaded_file($a['tmp'], $destino)) return 'no se pudo guardar';
    $pdo->prepare("INSERT INTO adjuntos (tabla, registro_id, rechazo_id, categoria, nombre, archivo, mime, tamano, usuario_id) VALUES (?,?,?,?,?,?,?,?,?)")
        ->execute([$tabla, $id, $rechazoId, $categoria, mb_substr($a['nombre'], 0, 255), $archivo, $mime, $a['tamano'], $_SESSION['usuario_id']]);
    return true;
}

/** Módulo (EDICION_PROCESOS o EXPEDIENTES) al que pertenece una tabla. */
function moduloDeTabla(string $tabla): ?string {
    foreach (EDICION_PROCESOS + EXPEDIENTES as $modulo => $def) if ($def['tabla'] === $tabla) return $modulo;
    return null;
}

/** ¿Puede el usuario ver (y adjuntar a) este proceso o expediente? */
function puedeVerProceso(PDO $pdo, string $modulo, int $id): bool {
    $tabla = tablaAdjuntos($modulo);
    if (!$tabla || !$id || !puedeAcceder($modulo)) return false;
    $s = $pdo->prepare("SELECT 1 FROM `$tabla` WHERE id = ?");
    $s->execute([$id]);
    return $s->fetchColumn() && esRegistroPropio($pdo, $modulo, $id);
}

/** Categoría válida del expediente del módulo (null si no usa categorías o no se eligió una de la lista). */
function categoriaAdjunto(string $modulo, ?string $categoria): ?string {
    $lista = EXPEDIENTES[$modulo]['categorias'] ?? [];
    return $lista && in_array($categoria, $lista, true) ? $categoria : null;
}

/** Quitar un adjunto: quien lo subió mientras el proceso siga abierto; el Administrador siempre. */
function puedeQuitarAdjunto(PDO $pdo, array $a, string $modulo) {
    if (!empty($a['rechazo_id'])) return 'La evidencia de un rechazo forma parte de su constancia y no se puede quitar.';
    if (tieneAccesoTotal()) return true;
    if ((int)$a['usuario_id'] !== (int)($_SESSION['usuario_id'] ?? 0)) return 'Solo quien subió el documento (o el Administrador) puede quitarlo.';
    if (!isset(EDICION_PROCESOS[$modulo])) return true;   // expediente: no se cierra
    if (esComprobanteEmpleado($a['categoria'])) return true;   // el comprobante se sube ya pagada la planilla: se puede corregir
    return motivoCierre($pdo, $modulo, (int)$a['registro_id']) === null ? true
        : 'El proceso ya está cerrado: sus documentos solo los puede quitar el Administrador.';
}

/** Tamaño máximo por archivo (MB): ADJUNTOS_MAX_MB, o menos si el servidor PHP admite menos. */
function adjuntosMaxMb(): float {
    $mb = function (string $v): float {
        $n = (float)$v;
        return match (strtoupper(substr(trim($v), -1))) { 'G' => $n * 1024, 'K' => $n / 1024, 'M' => $n, default => $n / 1048576 };
    };
    return min(ADJUNTOS_MAX_MB, $mb(ini_get('upload_max_filesize')), $mb(ini_get('post_max_size')));
}

function rutaAdjunto(array $a): string {
    return dirname(__DIR__) . '/' . ADJUNTOS_DIR . (int)$_SESSION['empresa_id'] . '/' . $a['archivo'];
}

/** Documentos del proceso (sin las evidencias de rechazo, salvo $conEvidencias). */
function adjuntosDe(PDO $pdo, string $tabla, int $id, bool $conEvidencias = false): array {
    $s = $pdo->prepare("SELECT a.*, u.nombre AS usuario FROM adjuntos a LEFT JOIN usuarios u ON u.id = a.usuario_id
                        WHERE a.tabla = ? AND a.registro_id = ?" . ($conEvidencias ? '' : ' AND a.rechazo_id IS NULL') . " ORDER BY a.id");
    $s->execute([$tabla, $id]);
    return $s->fetchAll();
}

/** Al eliminar un proceso: sus adjuntos y evidencias (registros y archivos) y su historial de rechazos. */
function eliminarAdjuntosDe(PDO $pdo, string $tabla, int $id): void {
    foreach (adjuntosDe($pdo, $tabla, $id, true) as $a) @unlink(rutaAdjunto($a));
    @rmdir(dirname(__DIR__) . '/' . ADJUNTOS_DIR . (int)$_SESSION['empresa_id'] . "/$tabla/$id");
    $pdo->prepare("DELETE FROM adjuntos WHERE tabla = ? AND registro_id = ?")->execute([$tabla, $id]);
    $pdo->prepare("DELETE FROM rechazos WHERE tabla = ? AND registro_id = ?")->execute([$tabla, $id]);
}

/**
 * Fotos de una sección listas para imprimir: [['src' => data URI, 'nombre' => …]]. Van incrustadas
 * porque el PDF se genera desde un archivo local (pdf_download.php) sin la sesión del usuario.
 * Con GD, las grandes se reducen a $lado px para que el documento no pese de más.
 */
function fotosParaImprimir(PDO $pdo, string $modulo, int $id, string $seccion, int $lado = 1400): array {
    $fotos = [];
    foreach (adjuntosPanel($pdo, $modulo, $id, $seccion) as $a) {
        if ($src = imagenParaImprimir($a, $lado)) $fotos[] = ['src' => $src, 'nombre' => $a['nombre']];
    }
    return $fotos;
}

/** Un adjunto de imagen como data URI para imprimir (reducido a $lado px con GD), o null si no es imagen o no está. */
function imagenParaImprimir(array $a, int $lado = 1400): ?string {
    $ruta = rutaAdjunto($a);
    if (!in_array($a['mime'], ADJUNTOS_IMAGENES, true) || !is_file($ruta)) return null;
    $datos = null; $mime = $a['mime'];
    $info = @getimagesize($ruta);
    if ($info && max($info[0], $info[1]) > $lado && function_exists('imagecreatetruecolor') && $mime !== 'image/gif') {
        $img = @imagecreatefromstring((string)file_get_contents($ruta));
        if ($img) {
            $k = $lado / max($info[0], $info[1]);
            $red = imagecreatetruecolor((int)round($info[0] * $k), (int)round($info[1] * $k));
            imagefill($red, 0, 0, imagecolorallocate($red, 255, 255, 255));
            imagecopyresampled($red, $img, 0, 0, 0, 0, imagesx($red), imagesy($red), $info[0], $info[1]);
            ob_start(); imagejpeg($red, null, 82); $datos = ob_get_clean(); $mime = 'image/jpeg';
            imagedestroy($img); imagedestroy($red);
        }
    }
    $datos ??= (string)file_get_contents($ruta);
    return "data:$mime;base64," . base64_encode($datos);
}

/**
 * Documentos adjuntos de un proceso para agregarlos como hojas de su documento impreso: las
 * imágenes como data URI (van dentro de la hoja) y los PDF con su ruta, para unirlos al PDF
 * descargado (unirPdfs); los demás tipos (Word, Excel, XML) no se imprimen. 'legible': el PDF se
 * puede unir (el lector gratuito de FPDI no abre algunos PDF con compresión moderna).
 * [['nombre', 'id', 'src' => data URI|null, 'pdf' => ruta|null, 'legible' => bool], …]
 */
function adjuntosParaImprimir(PDO $pdo, string $modulo, int $id): array {
    $lista = [];
    foreach (adjuntosPanel($pdo, $modulo, $id) as $a) {
        $ruta = rutaAdjunto($a);
        if ($a['mime'] === 'application/pdf' && is_file($ruta)) {
            $lista[] = ['nombre' => $a['nombre'], 'id' => (int)$a['id'], 'src' => null, 'pdf' => $ruta, 'legible' => pdfLegible($ruta)];
        } elseif ($src = imagenParaImprimir($a, 1800)) {
            $lista[] = ['nombre' => $a['nombre'], 'id' => (int)$a['id'], 'src' => $src, 'pdf' => null, 'legible' => true];
        }
    }
    return $lista;
}

/** Carpeta temporal de mPDF (la de vendor puede no tener permiso de escritura). */
function mpdfTempDir(): string {
    require_once dirname(__DIR__) . '/vendor/autoload.php';
    $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'proscala_mpdf';
    if (!is_dir($tmp)) @mkdir($tmp, 0755, true);
    return $tmp;
}

/** ¿Puede mPDF/FPDI leer las páginas de este PDF para unirlo a otro? */
function pdfLegible(string $ruta): bool {
    $tmp = mpdfTempDir();   // antes del new: carga el autoload de mPDF
    try { return (new \Mpdf\Mpdf(['tempDir' => $tmp]))->setSourceFile($ruta) > 0; }
    catch (\Throwable $e) { return false; }
}

/**
 * Une a $pdf las páginas de los PDF $anexos (al final, cada una en su tamaño), con mPDF/FPDI.
 * $trasHoja = [índice de hoja (desde 0) => [anexos]]: van detrás de esa hoja (el comprobante de
 * pago tras el recibo de cada empleado). Solo si $pdf tiene exactamente $hojas páginas (cada
 * recibo en una hoja); si no, para no separar un recibo de su comprobante, van al final en orden.
 * Devuelve los anexos que no se pudieron unir; si falla el propio $pdf, lo deja como estaba y
 * los devuelve todos.
 */
function unirPdfs(string $pdf, array $anexos, array $trasHoja = [], int $hojas = 0): array {
    $todos = array_merge($anexos, ...array_values($trasHoja));
    if (!$todos) return [];
    $fallidos = [];
    $tmp = mpdfTempDir();   // antes del new: carga el autoload de mPDF
    try {
        $m = new \Mpdf\Mpdf(['tempDir' => $tmp, 'format' => 'A4']);
        $pagina = function (int $p) use ($m) {
            $tpl = $m->importPage($p);
            $t   = $m->getTemplateSize($tpl);
            $m->AddPageByArray(['orientation' => $t['width'] > $t['height'] ? 'L' : 'P', 'sheet-size' => [$t['width'], $t['height']],
                                'margin-left' => 0, 'margin-right' => 0, 'margin-top' => 0, 'margin-bottom' => 0]);
            $m->useTemplate($tpl, 0, 0, $t['width'], $t['height']);
        };
        $agregar = function (string $archivo) use ($m, $pagina, &$fallidos) {
            // Se prueba aparte: un anexo ilegible no debe dejar páginas a medias
            if (!pdfLegible($archivo)) { $fallidos[] = $archivo; return; }
            $n = $m->setSourceFile($archivo);
            for ($p = 1; $p <= $n; $p++) $pagina($p);
        };
        $n = $m->setSourceFile($pdf);
        $intercalar = $trasHoja && $n === $hojas;
        for ($p = 1; $p <= $n; $p++) {
            $m->setSourceFile($pdf);   // vuelve al documento tras un anexo
            $pagina($p);
            if ($intercalar) foreach ($trasHoja[$p - 1] ?? [] as $a) $agregar($a);
        }
        if (!$intercalar) { ksort($trasHoja); foreach ($trasHoja as $lista) array_push($anexos, ...$lista); }
        foreach ($anexos as $a) $agregar($a);
        $unido = $m->Output('', \Mpdf\Output\Destination::STRING_RETURN);
        unset($m, $agregar, $pagina); gc_collect_cycles();   // suelta $pdf (en Windows no se puede escribir abierto)
        if ($unido === '' || file_put_contents($pdf, $unido) === false) return $todos;
        return $fallidos;
    } catch (\Throwable $e) {
        return $todos;
    }
}

function tamanoLegible(int $bytes): string {
    return $bytes >= 1048576 ? number_format($bytes / 1048576, 1) . ' MB' : max(1, round($bytes / 1024)) . ' KB';
}

/** Lista de adjuntos de un proceso o expediente (includes/adjuntos.php y adjuntos.php?action=lista); $seccion: la de ADJUNTOS_SECCIONES. */
function htmlAdjuntos(PDO $pdo, string $modulo, int $id, ?string $seccion = null): string {
    $lista = adjuntosPanel($pdo, $modulo, $id, $seccion);
    if (!$lista) return $seccion
        ? '<div class="text-muted small py-2"><i class="fas fa-images"></i> Aún no hay fotos.</div>'
        : '<div class="text-muted small py-2"><i class="fas fa-paperclip"></i> Aún no hay documentos adjuntos.</div>';
    $categorias = EXPEDIENTES[$modulo]['categorias'] ?? null;
    if (!$categorias) {
        $html = '<div class="adjuntos-lista">';
        foreach ($lista as $a) $html .= htmlAdjunto($a, puedeQuitarAdjunto($pdo, $a, $modulo) === true);
        return $html . '</div>';
    }
    // Expediente: agrupado por categoría, en el orden de la lista (los sin categoría, en "Otros")
    $grupos = [];
    foreach ($lista as $a) $grupos[categoriaAdjunto($modulo, $a['categoria']) ?? 'Otros'][] = $a;
    $html = '';
    foreach ($categorias as $cat) {
        if (empty($grupos[$cat])) continue;
        $html .= '<div class="adj-categoria-titulo">' . htmlspecialchars($cat) . ' <span class="badge bg-secondary">' . count($grupos[$cat]) . '</span></div>'
               . '<div class="adjuntos-lista mb-2">';
        foreach ($grupos[$cat] as $a) $html .= htmlAdjunto($a, puedeQuitarAdjunto($pdo, $a, $modulo) === true);
        $html .= '</div>';
    }
    return $html;
}

/** Tarjeta de un adjunto: vista previa (imágenes) o ícono, nombre, datos y descarga. */
function htmlAdjunto(array $a, bool $quitar = false): string {
    $url  = BASE_URL . 'adjuntos.php?action=ver&id=' . (int)$a['id'];
    $nom  = htmlspecialchars($a['nombre']);
    $esImagen = in_array($a['mime'], ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true);
    $icono = $a['mime'] === 'application/pdf' ? 'fa-file-pdf text-danger'
        : (str_contains($a['mime'], 'sheet') || str_contains($a['mime'], 'excel') ? 'fa-file-excel text-success'
        : (str_contains($a['mime'], 'word') ? 'fa-file-word text-primary'
        : (str_starts_with($a['mime'], 'image/') ? 'fa-file-image text-info' : 'fa-file-code text-secondary')));
    $vista = $esImagen
        ? '<img src="' . $url . '" alt="' . $nom . '" loading="lazy">'
        : '<i class="fas ' . $icono . '"></i>';
    $btnQuitar = $quitar
        ? '<button type="button" class="btn btn-sm btn-link text-danger p-0 ms-auto" title="Quitar" onclick="Adjuntos.quitar(this, ' . (int)$a['id'] . ')"><i class="fas fa-trash"></i></button>'
        : '';
    return '<div class="adjunto">'
        . '<a class="adjunto-vista" href="' . $url . '" target="_blank" rel="noopener" title="' . $nom . '">' . $vista . '</a>'
        . '<div class="adjunto-info">'
        . '<a href="' . $url . '" target="_blank" rel="noopener" class="adjunto-nombre">' . $nom . '</a>'
        . '<div class="text-muted">' . tamanoLegible((int)$a['tamano']) . ' · ' . htmlspecialchars($a['usuario'] ?? '—')
        . ' · ' . date('d/m/Y H:i', strtotime($a['created_at'])) . '</div>'
        . '</div>'
        . '<div class="d-flex gap-2 align-items-start">'
        . '<a href="' . $url . '&descargar=1" class="btn btn-sm btn-link p-0" title="Descargar"><i class="fas fa-download"></i></a>'
        . $btnQuitar . '</div>'
        . '</div>';
}

/** Historial de rechazos de un proceso, el más reciente primero, cada uno con su evidencia. */
function rechazosDe(PDO $pdo, string $tabla, int $id): array {
    $nombre = "COALESCE(CONCAT(e.nombre,' ',e.apellidos), u.nombre)";
    $s = $pdo->prepare("SELECT r.*, $nombre AS nombre FROM rechazos r JOIN usuarios u ON u.id = r.usuario_id
        LEFT JOIN empleados e ON e.id = u.empleado_id WHERE r.tabla = ? AND r.registro_id = ? ORDER BY r.created_at DESC, r.id DESC");
    $s->execute([$tabla, $id]);
    $rechazos = $s->fetchAll();
    if ($rechazos) {
        $s = $pdo->prepare("SELECT a.*, u.nombre AS usuario FROM adjuntos a LEFT JOIN usuarios u ON u.id = a.usuario_id
            WHERE a.rechazo_id IN (" . implode(',', array_map(fn($r) => (int)$r['id'], $rechazos)) . ") ORDER BY a.id");
        $s->execute();
        $ev = [];
        foreach ($s->fetchAll() as $a) $ev[$a['rechazo_id']][] = $a;
        foreach ($rechazos as &$r) $r['evidencias'] = $ev[$r['id']] ?? [];
        unset($r);
    }
    return $rechazos;
}
