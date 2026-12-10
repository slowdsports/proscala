<?php
// ── Orden de Compra (formato del donante "Orden de compra") ──────
// Plantilla de impresión (print.php): fecha y número; datos del proveedor (nombre, dirección,
// persona de contacto, fecha de entrega) y sobre la solicitud y entrega (solicitado por, fecha de
// solicitud, lugar de entrega, persona de contacto, correo de administración); observaciones y
// comentarios; los artículos (No., descripción, unidad, cantidad, precio unitario y total); las
// notas del formato y los totales (importe gravado 15 %, ISV 15 %, otros impuestos, descuentos,
// envío / otros, total); firmas Elaborado / Revisado / Aprobado por del flujo de aprobación.

$s = $pdo->prepare("SELECT oc.*, p.nombre AS prov_nombre, p.rtn AS prov_rtn, p.direccion AS prov_dir,
    p.contacto AS prov_contacto, p.telefono AS prov_tel, p.email AS prov_email,
    proy.codigo AS proy_codigo, proy.nombre AS proy_nombre,
    sc.numero AS sc_numero, sc.fecha AS sc_fecha, COALESCE(CONCAT(sol.nombre,' ',sol.apellidos), solp.nombre) AS sol_nombre,
    IF(sc.proveedor_id IS NULL, sol.cargo, 'Consultor') AS sol_cargo
    FROM ordenes_compra oc
    JOIN proveedores p ON oc.proveedor_id = p.id
    LEFT JOIN proyectos proy ON oc.proyecto_id = proy.id
    LEFT JOIN solicitud_compra sc ON oc.solicitud_id = sc.id
    LEFT JOIN empleados sol ON sc.solicitante_id = sol.id
    LEFT JOIN proveedores solp ON sc.proveedor_id = solp.id
    WHERE oc.id = ?");
$s->execute([$id]); $doc = $s->fetch();
if (!$doc) die('Orden de compra no encontrada.');
$s2 = $pdo->prepare("SELECT * FROM ordenes_compra_detalle WHERE orden_id = ? ORDER BY id");
$s2->execute([$id]); $detalle = $s2->fetchAll();
$title  = 'ORDEN DE COMPRA';
$docNum = $doc['numero'];

// Totales del formato. El ISV es el 15 %: el importe gravado es la base de ese impuesto. "Otros
// impuestos" es el impuesto de turismo; "Envío / otros", lo que el total tenga además (normalmente 0).
$subtotal = (float)$doc['subtotal'];
$desc     = (float)$doc['descuento'];
$isv      = (float)$doc['impuestos'];
$otrosImp = (float)$doc['impuesto_turismo'];
$total    = (float)$doc['total'];
$gravado  = $isv > 0 ? round($isv / 0.15, 2) : 0.0;
$envio    = round($total - ($subtotal - $desc + $isv + $otrosImp), 2);
if (abs($envio) < 0.005) $envio = 0.0;
$cant = fn($q) => rtrim(rtrim(number_format((float)($q ?? 1), 2), '0'), '.');
$orgNom = $orgFull ?: $org;

// Firmas del flujo con el cargo de cada empleado (ficha del empleado); sin cargo registrado o con
// el paso pendiente, el cargo genérico del formato
$fOC = firmasFlujo($pdo, loadFirmantes($pdo, 'oc'), 'compras_orden.php', $id);
$fFormato = [];
foreach ([['Elaborado por', 'Asistente administrativo'], ['Revisado por', 'Contabilidad'], ['Aprobado por', 'Administrador / Coordinador / Director']] as $i => [$paso, $cargoFormato]) {
    $nombre = trim((string)($fOC[$i]['emp_nombre'] ?? ''));
    $cargo  = $nombre !== '' ? trim((string)($fOC[$i]['emp_cargo'] ?? '')) : '';
    $fFormato[] = ['etiqueta' => $paso . ' · ' . ($cargo ?: $cargoFormato), 'emp_nombre' => $nombre ?: "\u{00A0}"];   // sin nombre: espacio fijo, la línea a la misma altura
}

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
.oc-notas { border-right:1px solid #e2e8f0; font-size:7.8pt; line-height:1.5; color:#374151; text-align:justify; }
.oc-notas .t { background:#0D3F6A; color:#fff; font-size:7pt; font-weight:700; letter-spacing:.08em; text-transform:uppercase; padding:4px 10px; }
.oc-notas ol { margin:6px 0 8px; padding:0 10px 0 26px; }
.oc-tot { width:100%; border-collapse:collapse; font-size:8.5pt; }
.oc-tot td { padding:4px 12px; border-bottom:1px solid #f1f5f9; }
.oc-tot td.m { text-align:right; font-family:'Courier New', monospace; white-space:nowrap; }
.oc-tot tr.total td { font-weight:800; color:#0D3F6A; border-top:2px solid #1B6BA8; border-bottom:none; font-size:9.5pt; }
.items-wrap { margin:0 28px; padding:0; }
.items td.r { white-space:nowrap; }
</style>

  <div class="meta-section">
    <div class="meta-grid cols-4">
      <div class="meta-item"><div class="meta-label">Fecha</div><div class="meta-value"><?= fmtFecha($doc['fecha']) ?></div></div>
      <div class="meta-item" style="grid-column:span 2"><div class="meta-label">Proyecto</div><div class="meta-value"><?= htmlspecialchars($doc['proy_codigo'] ? $doc['proy_codigo'] . ($doc['proy_nombre'] ? ' — ' . $doc['proy_nombre'] : '') : '—') ?></div></div>
      <div class="meta-item"><div class="meta-label">Correo de administración</div><div class="meta-value"><?= htmlspecialchars($orgEmail ?: '—') ?></div></div>
    </div>
  </div>

  <div class="oc-datos">
    <div>
      <div class="t">Datos del proveedor</div>
      <table class="oc-campos">
        <tr><td class="l">Nombre</td><td class="v" style="font-weight:700"><?= htmlspecialchars($doc['prov_nombre']) ?></td></tr>
        <tr><td class="l">RTN</td><td class="v mono"><?= htmlspecialchars($doc['prov_rtn'] ?: '—') ?></td></tr>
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
        <tr><td class="l">Persona de contacto</td><td class="v"><?= htmlspecialchars($doc['sol_nombre'] ?: '—') ?></td></tr>
        <tr><td class="l">Condiciones de pago</td><td class="v"><?= htmlspecialchars($doc['condiciones_pago'] ?: '—') ?></td></tr>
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
          <td class="r"><?= $cant($d['cantidad']) ?></td>
          <td class="r"><?= lps($d['precio_unitario']) ?></td>
          <td class="r"><?= lps($d['total']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="oc-pie">
    <div class="oc-notas">
      <div class="t">Notas</div>
      <ol>
        <li>Al momento de recibir parte o todos los bienes, servicios y/o productos descritos en esta orden, se reserva el derecho de devolverlos sin incurrir en ningún tipo de costo por cualquier incumplimiento por parte del proveedor.</li>
        <li>El proveedor se compromete a entregar los siguientes documentos al momento de la entrega de todos los bienes, servicios y/o productos: factura, comprobante de entrega y recibo a nombre de <strong><?= htmlspecialchars($orgNom) ?></strong>, todos en original.</li>
      </ol>
    </div>
    <table class="oc-tot">
      <tr><td>Sub-total</td><td class="m"><?= lps($subtotal) ?></td></tr>
      <tr><td>Importe gravado 15%</td><td class="m"><?= lps($gravado) ?></td></tr>
      <tr><td>ISV 15%</td><td class="m"><?= lps($isv) ?></td></tr>
      <tr><td>Otros impuestos</td><td class="m"><?= lps($otrosImp) ?></td></tr>
      <tr><td>Descuentos</td><td class="m"><?= $desc > 0 ? '−' . lps($desc) : lps(0) ?></td></tr>
      <tr><td>Envío / otros</td><td class="m"><?= lps($envio) ?></td></tr>
      <tr class="total"><td>TOTAL</td><td class="m"><?= lps($total) ?></td></tr>
    </table>
  </div>

  <?= sigBlock($fFormato) ?>
  <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:20px;margin:2px 28px 0;text-align:center;font-size:7pt;font-weight:700;color:#0D3F6A"><?php for ($i = 0; $i < 3; $i++): ?><div><?= htmlspecialchars($org) ?></div><?php endfor; ?></div>

<?php require __DIR__ . '/_pagina_fin.php'; ?>
<?php require __DIR__ . '/_fin.php';
