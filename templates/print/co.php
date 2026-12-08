<?php
// ── Resumen y análisis de ofertas (formato del donante) ──────────
// Plantilla de impresión (print.php), hoja horizontal: para qué se cotiza, la solicitud de compra y
// la fecha; 1 el cuadro artículo × proveedor (precio unitario y total; el menor de cada artículo
// resaltado), 2 costos obligatorios (sub-total, exento, 15 % de I.S.V., otros impuestos, descuentos)
// y opcionales (empaque y manipulación, seguro, despacho) con el total de costos de cada proveedor,
// 3 plazo de entrega e información de garantía, 4 observaciones (por qué se eligió el proveedor) y
// las firmas de la comisión de compras (Elaborado / Revisado / Autorizado del flujo de aprobación).
// El sistema no guarda impuestos, descuentos, costos opcionales ni garantía: se escriben en pantalla
// y "Descargar PDF" envía lo escrito (POST co_*), como en el comprobante de pago. Las cotizaciones
// registradas con un monto global (sin precios por artículo) usan ese monto como sub-total.
require_once dirname(__DIR__, 2) . '/config/cotizaciones.php';

$s = $pdo->prepare("SELECT co.*, sc.numero AS sc_numero, sc.descripcion AS sc_desc, sc.proyecto_id,
    p.codigo AS proy_codigo, p.nombre AS proy_nombre,
    CONCAT(el.nombre,' ',el.apellidos) AS elab_nombre, CONCAT(ap.nombre,' ',ap.apellidos) AS aprobador_nombre
    FROM cotizaciones co
    JOIN solicitud_compra sc ON co.solicitud_id = sc.id
    LEFT JOIN proyectos p ON sc.proyecto_id = p.id
    LEFT JOIN empleados el ON co.elaborado_por_id = el.id
    LEFT JOIN empleados ap ON co.aprobador_id = ap.id
    WHERE co.id = ?");
$s->execute([$id]); $doc = $s->fetch();
if (!$doc) die('Cotización no encontrada.');
$cot = cargarCotizacion($pdo, $id);
$items = $cot['items'];
$ofertas = $cot['ofertas'];
$an = analizarCotizacion($items, $ofertas);
$title  = 'RESUMEN Y ANÁLISIS DE OFERTAS';
$docNum = $doc['numero'];
$docEditable = true;   // _inicio.php: "Descargar PDF" envía lo escrito en pantalla

$sel = null;
foreach ($ofertas as $o) if ((int)$o['proveedor_id'] === (int)$doc['proveedor_seleccionado_id']) $sel = $o;
$cant = fn($q) => rtrim(rtrim(number_format((float)$q, 2), '0'), '.');
// Columnas de proveedor: las ofertas registradas y, como el formato trae tres, en blanco hasta completar tres
$cols = array_values($ofertas);
while (count($cols) < 3) $cols[] = null;
$nCols   = count($cols);
$angosto = $nCols >= 5;   // con muchos proveedores, letra más chica para que quepa

// Firmas del flujo: Elaborado / Revisado / Autorizado por (con las personas reales de cada paso).
// "Elaborado por" sin creador registrado: quien figura en el resumen; una cotización aprobada antes
// del flujo (botón "Aprobar") conserva a quien la aprobó como "Autorizado por".
$fCO = firmasFlujo($pdo, loadFirmantes($pdo, 'co'), 'compras_cotizaciones.php', $id);
if (trim((string)($fCO[0]['emp_nombre'] ?? '')) === '' && $doc['elab_nombre']) $fCO[0]['emp_nombre'] = $doc['elab_nombre'];
if (trim((string)($fCO[2]['emp_nombre'] ?? '')) === '' && $doc['estado'] === 'aprobada' && $doc['aprobador_nombre']) $fCO[2]['emp_nombre'] = $doc['aprobador_nombre'];
$fComision = [
    ['etiqueta' => 'Administración · Persona que elaboró',                          'emp_nombre' => trim((string)($fCO[0]['emp_nombre'] ?? '')) ?: ' '],
    ['etiqueta' => 'Miembro de la comisión de compras',                             'emp_nombre' => trim((string)($fCO[1]['emp_nombre'] ?? '')) ?: ' '],
    ['etiqueta' => 'Dirección Ejecutiva / Coordinador · Autoriza la compra',        'emp_nombre' => trim((string)($fCO[2]['emp_nombre'] ?? '')) ?: ' '],
];

// Costos de cada proveedor: [clave, etiqueta, signo en el total (0: no suma)]
const CO_OBLIGATORIOS = [['exento', 'Exento', 0], ['isv', '15% de I.S.V.', 1], ['otros', 'Otros impuestos', 1], ['desc', 'Descuentos si los hubiera', -1]];
const CO_OPCIONALES   = [['empaque', 'Empaque y manipulación', 1], ['seguro', 'Costos de seguro', 1], ['despacho', 'Costos de despacho', 1]];

// Valores por omisión; con POST, lo escrito en pantalla
$def = ['obs' => trim((string)$doc['justificacion']) ?: ($sel
    ? "Se seleccionó al proveedor {$sel['prov_nombre']} con un total de " . lps($an['ofertas'][(int)$sel['id']]['total']) . '.' : '')];
foreach ($cols as $k => $o) {
    foreach (array_merge(CO_OBLIGATORIOS, CO_OPCIONALES) as [$c]) $def["o{$k}_$c"] = '';
    $def["o{$k}_plazo"]    = $o ? (string)$o['tiempo_entrega'] : '';
    $def["o{$k}_garantia"] = '';
}
$v = [];
foreach ($def as $k => $d) {
    $p = $_POST["co_$k"] ?? null;
    $v[$k] = is_string($p) ? mb_substr(str_replace("\r", '', trim($p)), 0, 1000) : $d;
}
$num = function (string $t): float { $t = str_replace([',', ' ', 'L.', 'L'], '', $t); return is_numeric($t) ? (float)$t : 0.0; };
$subtotal = $totalCostos = [];
foreach ($cols as $k => $o) {
    $subtotal[$k] = $o ? (float)$an['ofertas'][(int)$o['id']]['total'] : 0.0;
    $t = $subtotal[$k];
    foreach (array_merge(CO_OBLIGATORIOS, CO_OPCIONALES) as [$c, , $signo]) $t += $signo * $num($v["o{$k}_$c"]);
    $totalCostos[$k] = $t;
}

require __DIR__ . '/_inicio.php';
$ed = fn(string $k) => "class=\"memo-edit\" contenteditable=\"true\" data-campo=\"$k\"";
$e  = fn(string $k) => nl2br(htmlspecialchars($v[$k]));
?>
<style>
  /* Compacto: el resumen cabe en una hoja horizontal */
  .doc-header { padding-top:12px; padding-bottom:10px; }
  .meta-section { padding-top:6px; padding-bottom:6px; }
  .section-head { padding-top:5px; padding-bottom:5px; }
  table.cmp { width:100%; border-collapse:collapse; font-size:<?= $angosto ? '7pt' : '8pt' ?>; }
  table.cmp th { background:#0D3F6A; color:#fff; padding:5px 6px; font-weight:600; font-size:<?= $angosto ? '6.5pt' : '7pt' ?>; text-align:center; vertical-align:middle; border:1px solid rgba(255,255,255,.18); }
  table.cmp td { padding:2px 6px; border:1px solid #e2e8f0; vertical-align:top; line-height:1.35; }
  table.cmp th { padding-top:3px; padding-bottom:3px; }
  table.cmp .r { text-align:right; }
  table.cmp .c { text-align:center; }
  table.cmp td.p { text-align:right; font-family:'Courier New', monospace; white-space:nowrap; }
  table.cmp td.min { background:#dcfce7; color:#15803d; font-weight:700; }
  table.cmp td.na { color:#94a3b8; text-align:center; }
  table.cmp th .sel { color:#86efac; }
  table.cmp td.secn { text-align:center; vertical-align:middle; background:#f0f5fc; }
  table.cmp td.grp, table.cmp div.grp { background:#f0f5fc; color:#0D3F6A; font-size:6.8pt; font-weight:800; letter-spacing:.08em; text-transform:uppercase; vertical-align:middle; text-align:center; }
  table.cmp div.grp { background:none; text-align:left; }
  table.cmp td.lbl { text-align:right; font-weight:600; color:#374151; white-space:nowrap; }
  table.cmp tr.sub td { font-weight:700; color:#0D3F6A; border-top:2px solid #1B6BA8; }
  table.cmp tr.total td { background:#0D3F6A; color:#fff; font-weight:800; }
  table.cmp .memo-edit { display:inline-block; min-width:56px; text-align:right; }
  table.cmp td.txt .memo-edit { display:block; min-width:0; text-align:left; font-family:inherit; white-space:normal; }
  .sc-num { display:inline-flex; align-items:center; justify-content:center; width:16px; height:16px; margin-right:7px; border-radius:50%;
    background:#0D3F6A; color:#fff; font-size:6.8pt; font-weight:800; letter-spacing:0; }
  .doc-footer { margin-top:6px; }
  .co-comision .nota { font-size:6.8pt; font-weight:400; letter-spacing:0; text-transform:none; }
  .co-comision { display:flex; justify-content:space-between; gap:12px; margin:6px 28px 0; font-size:7pt; font-weight:700; letter-spacing:.08em; text-transform:uppercase; color:#64748b; }
  .signatures { margin-top:4px; }
  .sig-line { margin-top:30px; }
</style>
<?php require __DIR__ . '/_pagina_inicio.php'; ?>

  <div class="no-print memo-aviso">✎ Puede escribir los impuestos, descuentos, costos opcionales, plazo de entrega, garantía y observaciones de cada proveedor antes de imprimir o descargar. El total de costos se suma solo (el monto exento es informativo y no se suma).</div>

  <div class="meta-section">
    <div class="meta-grid cols-4">
      <div class="meta-item" style="grid-column:span 2"><div class="meta-label">Para qué se está cotizando</div><div class="meta-value"><?= htmlspecialchars($doc['sc_desc']) ?>
        <?php if ($doc['proy_codigo']): ?><span style="font-weight:400;color:#64748b"> · Proyecto <?= htmlspecialchars($doc['proy_codigo'] . ($doc['proy_nombre'] ? ' — ' . $doc['proy_nombre'] : '')) ?></span><?php endif; ?></div></div>
      <div class="meta-item"><div class="meta-label">Solicitud de compra No.</div><div class="meta-value mono"><?= htmlspecialchars($doc['sc_numero']) ?></div></div>
      <div class="meta-item"><div class="meta-label">Fecha</div><div class="meta-value"><?= fmtFecha($doc['fecha']) ?></div></div>
    </div>
  </div>

  <div class="items-wrap" style="margin-top:10px">
    <table class="cmp" id="co-tabla">
      <thead>
        <tr>
          <th rowspan="2" style="width:2.4em">No.</th>
          <th rowspan="2">Descripción del bien / servicio</th>
          <th rowspan="2" style="width:6.5em">Unidad de medida</th>
          <th rowspan="2" style="width:6em">Cantidad requerida</th>
          <?php foreach ($cols as $k => $o): ?>
          <th colspan="2"><?= $o ? htmlspecialchars($o['prov_nombre']) : 'Proveedor ' . ($k + 1) ?><?= $o && $sel && (int)$o['id'] === (int)$sel['id'] ? ' <span class="sel">✔</span>' : '' ?>
            <?php if ($o && $o['num_cotizacion']): ?><div style="font-weight:400;opacity:.8">Cot. <?= htmlspecialchars($o['num_cotizacion']) ?></div><?php endif; ?></th>
          <?php endforeach; ?>
        </tr>
        <tr>
          <?php foreach ($cols as $o): ?><th style="width:<?= $angosto ? 6 : 7 ?>em">Precio unit.</th><th style="width:<?= $angosto ? 6.5 : 7.5 ?>em">Precio total</th><?php endforeach; ?>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($items as $i => $it): $iid = (int)$it['id']; $min = $an['minimos'][$iid] ?? null; ?>
        <tr>
          <td class="c"><?= $i + 1 ?></td>
          <td><?= htmlspecialchars($it['descripcion']) ?></td>
          <td class="c"><?= htmlspecialchars($it['unidad'] ?? '') ?></td>
          <td class="c"><?= $cant($it['cantidad']) ?></td>
          <?php foreach ($cols as $o):
            $p = $o && $an['con_detalle'] ? ($o['precios'][$iid] ?? null) : null;
            $esMin = $p !== null && $min && in_array((int)$o['id'], $min['ofertas'], true); ?>
            <?php if ($p === null): ?><td class="na"><?= $o && $an['con_detalle'] ? '—' : '' ?></td><td class="na"><?= $o && $an['con_detalle'] ? '—' : '' ?></td>
            <?php else: ?><td class="p<?= $esMin ? ' min' : '' ?>"><?= lps($p) ?></td><td class="p<?= $esMin ? ' min' : '' ?>"><?= lps($p * (float)$it['cantidad']) ?></td><?php endif; ?>
          <?php endforeach; ?>
        </tr>
        <?php endforeach; ?>
        <?php if (!$items): ?><tr><td colspan="<?= 4 + 2 * $nCols ?>" class="na" style="padding:10px">Sin artículos registrados.</td></tr><?php endif; ?>

        <?php // 2: costos obligatorios (con el sub-total) y opcionales; el número y el grupo en las columnas de la izquierda, como en el formato
        $nOblig = 1 + count(CO_OBLIGATORIOS); $nOpc = count(CO_OPCIONALES); ?>
        <tr class="sub"><td rowspan="<?= $nOblig + $nOpc ?>" class="secn"><span class="sc-num">2</span></td><td rowspan="<?= $nOblig ?>" class="grp">Costos obligatorios</td>
          <td colspan="2" class="lbl">Sub-total<?= !$an['con_detalle'] && $ofertas ? ' (monto global)' : '' ?></td>
          <?php foreach ($cols as $k => $o): ?><td colspan="2" class="p"><?= $o ? lps($subtotal[$k]) : '' ?></td><?php endforeach; ?></tr>
        <?php foreach (CO_OBLIGATORIOS as [$c, $lbl]): ?>
        <tr><td colspan="2" class="lbl"><?= $lbl ?></td>
          <?php foreach ($cols as $k => $o): ?><td colspan="2" class="p">L. <span <?= $ed("o{$k}_$c") ?>><?= $e("o{$k}_$c") ?></span></td><?php endforeach; ?></tr>
        <?php endforeach; ?>
        <?php foreach (CO_OPCIONALES as $j => [$c, $lbl]): ?>
        <tr><?php if ($j === 0): ?><td rowspan="<?= $nOpc ?>" class="grp">Costos opcionales</td><?php endif; ?><td colspan="2" class="lbl"><?= $lbl ?></td>
          <?php foreach ($cols as $k => $o): ?><td colspan="2" class="p">L. <span <?= $ed("o{$k}_$c") ?>><?= $e("o{$k}_$c") ?></span></td><?php endforeach; ?></tr>
        <?php endforeach; ?>
        <tr class="total"><td colspan="4" class="r">TOTAL DE COSTOS</td>
          <?php foreach ($cols as $k => $o): ?><td colspan="2" class="p" id="co-total-<?= $k ?>"><?= $o || $totalCostos[$k] != 0 ? lps($totalCostos[$k]) : '' ?></td><?php endforeach; ?></tr>

        <tr><td rowspan="2" class="secn"><span class="sc-num">3</span></td><td rowspan="2" class="grp">Entrega y garantía</td>
          <td colspan="2" class="lbl">Plazo de entrega</td>
          <?php foreach ($cols as $k => $o): ?><td colspan="2" class="txt"><div <?= $ed("o{$k}_plazo") ?>><?= $e("o{$k}_plazo") ?></div></td><?php endforeach; ?></tr>
        <tr><td colspan="2" class="lbl">Información de garantía (si aplica)</td>
          <?php foreach ($cols as $k => $o): ?><td colspan="2" class="txt"><div <?= $ed("o{$k}_garantia") ?>><?= $e("o{$k}_garantia") ?></div></td><?php endforeach; ?></tr>

        <tr><td class="secn"><span class="sc-num">4</span></td>
          <td colspan="<?= 3 + 2 * $nCols ?>" class="txt"><div class="grp" style="padding:1px 0 2px">Observaciones · por qué se eligió el proveedor seleccionado</div><div <?= $ed('obs') ?>><?= $e('obs') ?></div></td></tr>
      </tbody>
    </table>
  </div>

  <div class="co-comision"><span>Representantes de la comisión de compras</span>
    <?php if ($an['con_detalle']): ?><span class="nota">En verde, el menor precio de cada artículo. «—»: no lo cotizó.<?= $sel ? ' ✔ Proveedor seleccionado.' : '' ?></span><?php endif; ?></div>
  <?= sigBlock($fComision) ?>

<?php require __DIR__ . '/_pagina_fin.php'; ?>
<script>
(function () {
  var num = function (t) { t = (t || '').replace(/[,\sL]/g, '').replace(/^\./, ''); return t !== '' && !isNaN(t) ? parseFloat(t) : 0; };
  var fmt = function (v) { return 'L. ' + v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
  var sub = <?= json_encode(array_map('floatval', $subtotal)) ?>;
  var signos = <?= json_encode(array_column(array_merge(CO_OBLIGATORIOS, CO_OPCIONALES), 2, 0)) ?>;
  // Total de costos de cada proveedor (el mismo cálculo de co.php para el PDF)
  document.getElementById('co-tabla').addEventListener('input', function () {
    sub.forEach(function (s, k) {
      var t = s;
      Object.keys(signos).forEach(function (c) {
        var el = document.querySelector('[data-campo="o' + k + '_' + c + '"]');
        if (el) t += signos[c] * num(el.innerText);
      });
      document.getElementById('co-total-' + k).textContent = fmt(t);
    });
  });
  // Lo escrito → campos co_* del formulario de "Descargar PDF"
  document.getElementById('memo-form').addEventListener('submit', function () {
    var form = this;
    form.querySelectorAll('input[name^="co_"]').forEach(function (i) { i.remove(); });
    document.querySelectorAll('[data-campo]').forEach(function (el) {
      var input = document.createElement('input');
      input.type = 'hidden'; input.name = 'co_' + el.dataset.campo; input.value = el.innerText.trim();
      form.appendChild(input);
    });
  });
})();
</script>
<?php require __DIR__ . '/_fin.php';
