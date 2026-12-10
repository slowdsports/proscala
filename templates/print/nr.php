<?php
// ── Acta de recepción de bienes (formato del donante "Acta de recepción") ──
// Plantilla de impresión (print.php?tipo=nr&id=<nota de recepción>): fecha, orden de compra,
// teléfono y correo de administración; datos del proveedor y sobre la solicitud y entrega (de la
// orden de compra y su solicitud); observaciones y comentarios; lo recibido (No., descripción,
// unidad, cantidad, precio unitario y total); comentarios o instrucciones especiales (las
// observaciones de cada artículo y lo recibido de menos o dañado) junto al subtotal, impuesto,
// exento, envío / otros y total; firmas: fecha de recepción, quien recibe por el ejecutor y quien
// entrega por el proveedor.

$s = $pdo->prepare("SELECT nr.*, p.nombre AS prov_nombre, p.direccion AS prov_dir, p.contacto AS prov_contacto,
    p.telefono AS prov_tel, p.email AS prov_email,
    CONCAT(rec.nombre,' ',rec.apellidos) AS rec_nombre, rec.cargo AS rec_cargo,
    oc.numero AS oc_numero, oc.fecha_entrega, oc.lugar_entrega, oc.subtotal AS oc_subtotal, oc.descuento AS oc_descuento,
    oc.impuestos AS oc_isv, oc.impuesto_turismo AS oc_turismo, oc.total AS oc_total, oc.proyecto_id,
    proy.codigo AS proy_codigo, proy.nombre AS proy_nombre,
    sc.numero AS sc_numero, sc.fecha AS sc_fecha, COALESCE(CONCAT(sol.nombre,' ',sol.apellidos), solp.nombre) AS sol_nombre,
    IF(sc.proveedor_id IS NULL, sol.cargo, 'Consultor') AS sol_cargo
    FROM notas_recepcion nr
    JOIN proveedores p ON nr.proveedor_id = p.id
    LEFT JOIN empleados rec ON nr.receptor_id = rec.id
    LEFT JOIN ordenes_compra oc ON nr.orden_compra_id = oc.id
    LEFT JOIN proyectos proy ON oc.proyecto_id = proy.id
    LEFT JOIN solicitud_compra sc ON oc.solicitud_id = sc.id
    LEFT JOIN empleados sol ON sc.solicitante_id = sol.id
    LEFT JOIN proveedores solp ON sc.proveedor_id = solp.id
    WHERE nr.id = ?");
$s->execute([$id]); $doc = $s->fetch();
if (!$doc) die('Nota de recepción no encontrada.');
$s2 = $pdo->prepare("SELECT * FROM notas_recepcion_detalle WHERE nota_id = ? ORDER BY id");
$s2->execute([$id]); $detalle = $s2->fetchAll();
$title  = 'ACTA DE RECEPCIÓN';
$docNum = $doc['numero'];
$cant = fn($q) => rtrim(rtrim(number_format((float)($q ?? 0), 2), '0'), '.');

// Totales: el subtotal es lo recibido; el impuesto, el exento y el descuento salen de la orden de
// compra en la misma proporción (lo recibido ÷ el subtotal de la orden). La nota no registra envío.
$subtotal = 0.0;
foreach ($detalle as $d) $subtotal += (float)$d['total'];
$factor   = (float)$doc['oc_subtotal'] > 0 ? $subtotal / (float)$doc['oc_subtotal'] : 0.0;
$ocIsv    = (float)$doc['oc_isv'];
$impuesto = round(($ocIsv + (float)$doc['oc_turismo']) * $factor, 2);
$descuento = round((float)$doc['oc_descuento'] * $factor, 2);
$gravado  = $ocIsv > 0 ? $ocIsv / 0.15 : 0.0;
$exento   = max(0.0, round(((float)$doc['oc_subtotal'] - (float)$doc['oc_descuento'] - $gravado) * $factor, 2));
if ($exento < 0.01) $exento = 0.0;
$total    = $subtotal - $descuento + $impuesto;

// Comentarios o instrucciones especiales: lo recibido de menos, dañado o con observación
$ESTADOS = ['danado' => 'dañado', 'incompleto' => 'incompleto'];
$comentarios = [];
if ($doc['estado'] === 'parcial')    $comentarios[] = 'Recepción parcial: quedan artículos pendientes de entregar.';
if ($doc['estado'] === 'devolucion') $comentarios[] = 'Recepción con devolución de artículos al proveedor.';
foreach ($detalle as $i => $d) {
    $txt = [];
    if ($d['cantidad_pedida'] !== null && (float)$d['cantidad_recibida'] < (float)$d['cantidad_pedida'])
        $txt[] = 'se recibieron ' . $cant($d['cantidad_recibida']) . ' de ' . $cant($d['cantidad_pedida']) . ' pedidos';
    if (isset($ESTADOS[$d['estado_item']])) $txt[] = $ESTADOS[$d['estado_item']];
    if (trim((string)$d['observacion']) !== '') $txt[] = trim($d['observacion']);
    if ($txt) $comentarios[] = 'Artículo ' . ($i + 1) . ': ' . implode('; ', $txt) . '.';
}
if ($doc['factura_proveedor']) $comentarios[] = 'Factura del proveedor N° ' . $doc['factura_proveedor'] . ($doc['fecha_factura'] ? ' del ' . fmtFecha($doc['fecha_factura']) : '') . '.';

$firmasNR = [
    ['etiqueta' => 'Fecha de recepción', 'emp_nombre' => fmtFecha($doc['fecha'])],
    ['etiqueta' => 'Nombre y firma de la persona que recibe los bienes por el ejecutor', 'emp_nombre' => $doc['rec_nombre'] ?: "\u{00A0}"],
    ['etiqueta' => 'Nombre y firma de la persona que entrega los bienes / proveedor',   'emp_nombre' => "\u{00A0}"],
];

require __DIR__ . '/_inicio.php';
require __DIR__ . '/_pagina_inicio.php';
?>
<style>
.oc-datos { display:grid; grid-template-columns:1fr 1fr; gap:0 28px; padding:0 28px; }
.oc-datos .t { background:#0D3F6A; color:#fff; font-size:7pt; font-weight:700; letter-spacing:.08em; text-transform:uppercase; text-align:center; padding:4px 8px; margin-top:10px; }
.oc-campos { width:100%; border-collapse:collapse; font-size:8.5pt; }
.oc-campos td { padding:3px 0; vertical-align:top; }
.oc-campos td.l { width:118px; padding-right:10px; padding-top:5px; font-size:6.8pt; font-weight:700; letter-spacing:.08em; text-transform:uppercase; color:#94a3b8; }
.oc-campos td.v { border-bottom:1px solid #e2e8f0; }
.oc-pie { display:grid; grid-template-columns:1.15fr 1fr; margin:0 28px; border:1px solid #e2e8f0; border-top:none; }
.oc-notas { border-right:1px solid #e2e8f0; font-size:7.8pt; line-height:1.5; color:#374151; }
.oc-notas .t { background:#0D3F6A; color:#fff; font-size:7pt; font-weight:700; letter-spacing:.08em; text-transform:uppercase; padding:4px 10px; }
.oc-notas ul { margin:6px 0 8px; padding:0 10px 0 22px; min-height:60px; }
.oc-tot { width:100%; border-collapse:collapse; font-size:8.5pt; }
.oc-tot td { padding:4px 12px; border-bottom:1px solid #f1f5f9; }
.oc-tot td.m { text-align:right; font-family:'Courier New', monospace; white-space:nowrap; }
.oc-tot tr.total td { font-weight:800; color:#0D3F6A; border-top:2px solid #1B6BA8; border-bottom:none; font-size:9.5pt; }
.items-wrap { margin:0 28px; padding:0; }
.items td.r { white-space:nowrap; }
.signatures { margin-top:34px; }
</style>

  <div class="meta-section">
    <div class="meta-grid cols-4">
      <div class="meta-item"><div class="meta-label">Fecha</div><div class="meta-value"><?= fmtFecha($doc['fecha']) ?></div></div>
      <div class="meta-item"><div class="meta-label">Orden de compra No.</div><div class="meta-value mono"><?= htmlspecialchars($doc['oc_numero'] ?: '—') ?></div></div>
      <div class="meta-item"><div class="meta-label">Teléfono</div><div class="meta-value"><?= htmlspecialchars($orgTel ?: '—') ?></div></div>
      <div class="meta-item"><div class="meta-label">Correo de administración</div><div class="meta-value"><?= htmlspecialchars($orgEmail ?: '—') ?></div></div>
      <?php if ($doc['proy_codigo']): ?>
      <div class="meta-item meta-full"><div class="meta-label">Proyecto</div><div class="meta-value"><?= htmlspecialchars($doc['proy_codigo'] . ($doc['proy_nombre'] ? ' — ' . $doc['proy_nombre'] : '')) ?></div></div>
      <?php endif; ?>
    </div>
  </div>

  <div class="oc-datos">
    <div>
      <div class="t">Datos del proveedor</div>
      <table class="oc-campos">
        <tr><td class="l">Nombre</td><td class="v" style="font-weight:700"><?= htmlspecialchars($doc['prov_nombre']) ?></td></tr>
        <tr><td class="l">Dirección</td><td class="v"><?= htmlspecialchars($doc['prov_dir'] ?: '—') ?></td></tr>
        <tr><td class="l">Persona de contacto</td><td class="v"><?= htmlspecialchars(implode(' · ', array_filter([$doc['prov_contacto'], $doc['prov_tel'], $doc['prov_email']])) ?: '—') ?></td></tr>
        <tr><td class="l">Fecha de entrega</td><td class="v"><?= $doc['fecha_entrega'] ? fmtFecha($doc['fecha_entrega']) : '—' ?></td></tr>
      </table>
    </div>
    <div>
      <div class="t">Sobre la solicitud y entrega</div>
      <table class="oc-campos">
        <tr><td class="l">Solicitado por</td><td class="v"><?= htmlspecialchars($doc['sol_nombre'] ? $doc['sol_nombre'] . ($doc['sol_cargo'] ? " — {$doc['sol_cargo']}" : '') : '—') ?></td></tr>
        <tr><td class="l">Fecha de solicitud</td><td class="v"><?= $doc['sc_fecha'] ? fmtFecha($doc['sc_fecha']) . ' · ' . htmlspecialchars($doc['sc_numero']) : '—' ?></td></tr>
        <tr><td class="l">Lugar de entrega</td><td class="v"><?= htmlspecialchars($doc['lugar_entrega'] ?: '—') ?></td></tr>
        <tr><td class="l">Persona de contacto</td><td class="v"><?= htmlspecialchars($doc['rec_nombre'] ?: ($doc['sol_nombre'] ?: '—')) ?></td></tr>
      </table>
    </div>
  </div>

  <div style="padding:6px 28px 10px">
    <table class="oc-campos">
      <tr><td class="l">Observaciones</td><td class="v"><?= nl2br(htmlspecialchars($doc['notas'] ?: '')) ?: '&nbsp;' ?></td></tr>
      <tr><td class="l">Comentarios</td><td class="v">&nbsp;</td></tr>
    </table>
  </div>

  <div class="items-wrap">
    <table class="items">
      <thead>
        <tr>
          <th style="width:3em" class="c">No.</th>
          <th>Descripción del artículo</th>
          <th class="c" style="width:7em">Unidad de medida</th>
          <th class="r" style="width:5em">Cantidad</th>
          <th class="r" style="width:8em">Precio unit.</th>
          <th class="r" style="width:8.5em">Total</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($detalle as $i => $d): ?>
        <tr>
          <td class="c"><?= $i + 1 ?></td>
          <td><?= htmlspecialchars($d['descripcion']) ?></td>
          <td class="c"><?= htmlspecialchars($d['unidad'] ?: 'C/U') ?></td>
          <td class="r"><?= $cant($d['cantidad_recibida']) ?></td>
          <td class="r"><?= lps($d['precio_unitario']) ?></td>
          <td class="r"><?= lps($d['total']) ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$detalle): ?><tr><td colspan="6" class="c" style="color:#94a3b8;padding:10px">Sin artículos registrados.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>

  <div class="oc-pie">
    <div class="oc-notas">
      <div class="t">Comentarios o instrucciones especiales</div>
      <ul><?php foreach ($comentarios as $c): ?><li><?= htmlspecialchars($c) ?></li><?php endforeach; ?></ul>
    </div>
    <table class="oc-tot">
      <tr><td>Subtotal</td><td class="m"><?= lps($subtotal) ?></td></tr>
      <tr><td>Impuesto</td><td class="m"><?= lps($impuesto) ?></td></tr>
      <tr><td>Exento</td><td class="m"><?= lps($exento) ?></td></tr>
      <?php if ($descuento > 0): ?><tr><td>Descuentos</td><td class="m">−<?= lps($descuento) ?></td></tr><?php endif; ?>
      <tr><td>Envío / otros</td><td class="m"><?= lps(0) ?></td></tr>
      <tr class="total"><td>TOTAL</td><td class="m"><?= lps($total) ?></td></tr>
    </table>
  </div>

  <?= sigBlock($firmasNR) ?>

<?php require __DIR__ . '/_pagina_fin.php'; ?>
<?php require __DIR__ . '/_fin.php';
