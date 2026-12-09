<?php
// ── Impresión de documentos ────────────────────────────────────────
// Valida el pedido, carga los datos comunes de la empresa y entrega el documento con su
// plantilla: templates/print/<plantilla>.php (una por documento). Todas comparten el mismo
// diseño desde las partes comunes de esa carpeta:
//   _inicio.php         <head> con los estilos y la barra Cerrar / Descargar PDF
//   _org.php            bloque de la organización (logo, nombre, RTN…) del encabezado
//   _pagina_inicio.php  página común de los documentos de una página (con _pagina_fin.php)
//   _fin.php            hora de generación y descarga en PDF desde el navegador
//   _funciones.php      firmas y distribución por proyecto
// memo_proceso.php (?memo=1) es el memorándum editable de cada proceso, con el mismo encabezado y pie.
// pdf_download.php incluye este archivo para generar el PDF en el servidor.
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/functions.php';
requireLogin();

$tipo = $_GET['tipo'] ?? '';
$id   = (int)($_GET['id'] ?? 0);
if (!$id || !isset(DOCUMENTOS_MODULO[$tipo])) { http_response_code(400); die('Parámetros inválidos.'); }
if (!puedeImprimirDocumento($pdo, $tipo, $id)) { http_response_code(403); die('No tiene permiso para ver este documento.'); }

// Plantilla de cada tipo (las constancias comparten una). Con &memo=1, el memorándum que remite el
// documento principal de cada proceso (PROCESOS: sc, gv, sg, vac, per, co, oc, op, pl, pa, pb, liq)
$plantilla = in_array($tipo, ['trabajo', 'salario', 'referencia', 'tiempo'], true) ? 'constancia' : $tipo;
if (($_GET['memo'] ?? '') === '1') {
    if (!in_array($tipo, array_filter(array_map(fn($p) => $p['docs'][0] ?? null, PROCESOS)), true)) { http_response_code(400); die('Este documento no tiene memorándum.'); }
    $plantilla = 'memo_proceso';
}

$config  = getAllConfig($pdo);
$org     = $config['nombre_organizacion'] ?? 'Proscala';
$orgDir  = $config['direccion'] ?? 'Tegucigalpa, Honduras';
$orgRtn   = $config['rtn'] ?? '';
$orgTel   = $config['telefono'] ?? '';
$orgEmail = $config['correo'] ?? '';
$orgFull  = $config['nombre_completo'] ?? '';
$orgInicial = mb_strtoupper(mb_substr($org, 0, 1));
$logoData   = logoEmpresaDataUri($pdo);
$meses   = ['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];

$doc = $detalle = [];
$title = $subtitle = $docNum = '';

require_once __DIR__ . '/templates/print/_funciones.php';

// Documentos editables: cambios escritos en pantalla, guardados solos mientras se escribe (_fin.php)
$accionImpreso = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['_action'] ?? '') : '';
if (in_array($accionImpreso, ['guardar_impreso', 'descartar_impreso'], true)) {
    verifyCsrf();
    $GLOBALS['_bitacora_explicita'] = true;   // el autoguardado no va a la bitácora
    if ($accionImpreso === 'descartar_impreso') { descartarImpreso($pdo, $tipo, $id); jsonOk([], 'Se restauró el documento original.'); }
    if ($motivo = guardarImpreso($pdo, $tipo, $id, (string)($_POST['datos'] ?? ''))) jsonErr($motivo);
    jsonOk(['guardado' => date('c')], 'Cambios guardados.');
}
// Al abrir el documento (o descargarlo sin lo escrito en pantalla): lo guardado, como si se hubiera enviado
$impresoCampos = [];
if (!preg_grep('/^(memo|cp|co|ccv)_/', array_keys($_POST))) {
    $impresoCampos = impresoGuardado($pdo, $tipo, $id);
    $_POST = $impresoCampos + $_POST;
}

require __DIR__ . '/templates/print/' . $plantilla . '.php';
