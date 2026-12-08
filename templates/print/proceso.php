<?php
// ── Proceso de Compra Completo ──────────────────────────────────
// Plantilla de impresión (print.php?tipo=proceso&id=<solicitud de compra>): en un solo documento,
// una página por paso con el mismo formato de su impresión individual: Solicitud de Compra (sc.php),
// Orden de Compra (oc.php) y Orden de Pago (op.php), las dos últimas si existen (la más reciente).
// Cada plantilla se incluye con $enProceso: _inicio.php y _fin.php no se repiten (van una sola vez aquí).

// Variables comunes de print.php (empresa, logo, $pdo…) para cada plantilla
$comun = array_diff_key(get_defined_vars(), array_flip(['GLOBALS', '_GET', '_POST', '_COOKIE', '_FILES', '_SERVER', '_ENV', '_REQUEST', '_SESSION']));

$s = $pdo->prepare("SELECT * FROM solicitud_compra WHERE id = ?");
$s->execute([$id]); $doc = $s->fetch();
if (!$doc) die('Solicitud de compra no encontrada.');
$s = $pdo->prepare("SELECT id FROM ordenes_compra WHERE solicitud_id = ? ORDER BY id DESC LIMIT 1");
$s->execute([$id]); $ocId = (int)$s->fetchColumn();
$opId = 0;
if ($ocId) {
    $s = $pdo->prepare("SELECT id FROM ordenes_pago WHERE orden_compra_id = ? ORDER BY id DESC LIMIT 1");
    $s->execute([$ocId]); $opId = (int)$s->fetchColumn();
}
$title  = 'PROCESO DE COMPRA';
$docNum = $doc['numero'];

// Una página del proceso: la plantilla del documento en su propio ámbito (sus variables no se mezclan)
$pagina = function (string $plantilla, int $docId) use ($comun): void {
    extract($comun, EXTR_SKIP);
    $id = $docId;
    $enProceso = true;
    require __DIR__ . "/$plantilla.php";
};

require __DIR__ . '/_inicio.php';
?>
<div id="all-pages">
<?php
$pagina('sc', $id);
if ($ocId) $pagina('oc', $ocId);
if ($opId) $pagina('op', $opId);
?>
</div><!-- #all-pages -->
<?php require __DIR__ . '/_fin.php';
