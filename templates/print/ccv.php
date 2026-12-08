<?php
// ── Formato de control de combustible de vehículo (formato del donante) ─────
// Plantilla de impresión (print.php?tipo=ccv&id=<anticipo de viaje>): reconocimiento del combustible
// por kilómetro recorrido en la gira del anticipo. El sistema no guarda el vehículo ni el kilometraje:
// la hoja sale con los datos del anticipo (memorándum, colaborador, identidad, proyecto, fechas y
// lugares del viaje) y lo demás se escribe en pantalla, como en el memorándum. Kilómetros recorridos
// (final − inicio, o el que se escriba), litros a reconocer (km ÷ km por litro) y total a pagar
// (litros × costo del litro) se calculan en pantalla y otra vez aquí para el PDF ("Descargar PDF"
// envía lo escrito, POST ccv_*). Hoja horizontal (_inicio.php / _fin.php).

$s = $pdo->prepare("SELECT gv.*, " . SQL_BENEFICIARIO_GASTO . " AS emp_nombre, p.codigo AS proy_codigo, p.nombre AS proy_nombre,
    COALESCE(e.identidad, pr.rtn) AS emp_identidad, IF(gv.proveedor_id IS NULL, e.cargo, 'Consultor') AS emp_cargo
    FROM gastos_viaje gv " . joinBeneficiarioGasto('gv') . " LEFT JOIN proyectos p ON gv.proyecto_id = p.id WHERE gv.id = ?");
$s->execute([$id]); $doc = $s->fetch();
if (!$doc) die('Anticipo no encontrado.');
if ($doc['tipo'] === 'compra') die('El control de combustible es de los anticipos de viaje.');

$title  = 'FORMATO DE CONTROL DE COMBUSTIBLE DE VEHÍCULO';
$docNum = $doc['numero'];
$doc['estado'] = '';   // la hoja no muestra el estado del anticipo
$docEditable = true;   // _inicio.php: "Descargar PDF" envía lo escrito en pantalla

const CCV_FILAS = 8;
const CCV_COLS  = ['fecha', 'salida', 'destino', 'inicio', 'final', 'km', 'rend', 'costo', 'obs'];

// Valor escrito en pantalla (POST) o el de la hoja nueva
$ciudadOrg = implode(', ', array_slice(array_map('trim', explode(',', $orgDir ?: 'Tegucigalpa, Honduras')), -2));
$campo = function (string $k, string $def = '') {
    $v = $_POST["ccv_$k"] ?? null;
    return is_string($v) ? mb_substr(str_replace("\r", '', trim($v)), 0, 500) : $def;
};
$num = function (string $v): ?float {   // "1,234.50" → 1234.5; vacío o texto → null
    $v = str_replace([',', ' ', 'L.', 'L'], '', $v);
    return is_numeric($v) ? (float)$v : null;
};
$cab = [
    'marca' => $campo('marca'), 'placa' => $campo('placa'), 'color' => $campo('color'),
    'memo' => $campo('memo', $doc['numero']), 'colaborador' => $campo('colaborador', $doc['emp_nombre']),
    'identidad' => $campo('identidad', (string)$doc['emp_identidad']),
    'proyecto' => $campo('proyecto', $doc['proy_codigo'] ? $doc['proy_codigo'] . ($doc['proy_nombre'] ? " — {$doc['proy_nombre']}" : '') : ''),
];
// Hoja nueva: la ida (fecha de salida) y el regreso (fecha de regreso), a 15 km por litro
$filasDef = [
    ['fecha' => fmtFecha($doc['fecha_salida']), 'salida' => $ciudadOrg, 'destino' => $doc['destino']],
    ['fecha' => fmtFecha($doc['fecha_regreso']), 'salida' => $doc['destino'], 'destino' => $ciudadOrg],
];
$filas = []; $tot = ['km' => 0.0, 'litros' => 0.0, 'total' => 0.0];
for ($i = 0; $i < CCV_FILAS; $i++) {
    $f = [];
    foreach (CCV_COLS as $c) $f[$c] = $campo("r{$i}_$c", $c === 'rend' ? '15' : ($filasDef[$i][$c] ?? ''));
    // Cálculo (el mismo de la pantalla): km = final − inicio si no se escribió; litros = km ÷ km/l; total = litros × costo
    $km = $num($f['km']);
    if ($km === null && $num($f['inicio']) !== null && $num($f['final']) !== null && $num($f['final']) >= $num($f['inicio'])) {
        $km = $num($f['final']) - $num($f['inicio']);
        $f['km'] = rtrim(rtrim(number_format($km, 2, '.', ''), '0'), '.');
    }
    $rend = $num($f['rend']);
    $f['litros'] = ($km !== null && $rend) ? $km / $rend : null;
    $f['total']  = ($f['litros'] !== null && $num($f['costo']) !== null) ? $f['litros'] * $num($f['costo']) : null;
    $tot['km'] += $km ?? 0; $tot['litros'] += $f['litros'] ?? 0; $tot['total'] += $f['total'] ?? 0;
    $filas[] = $f;
}

// Firmas: elabora el colaborador del anticipo; revisa quien revisó el anticipo en el flujo
$flujoGv = estadoFlujo($pdo, 'gastos_viajes.php', $id);
$firmasCcv = [
    ['etiqueta' => 'Elaborado por' . ($doc['emp_cargo'] ? ' · ' . $doc['emp_cargo'] : '') . ' · Firma / sello', 'emp_nombre' => $doc['emp_nombre']],
    ['etiqueta' => 'Revisado por · Firma / sello', 'emp_nombre' => $flujoGv['revisado']['nombre'] ?? ' '],
];

require __DIR__ . '/_inicio.php';
require __DIR__ . '/_pagina_inicio.php';
$ed  = fn(string $k) => "class=\"memo-edit\" contenteditable=\"true\" data-campo=\"$k\"";
$dec = fn(?float $v, int $d = 2) => $v === null ? '' : number_format($v, $d);
?>
<style>
/* Compacto: la hoja horizontal cabe en una página */
.doc-header { padding-top:12px; padding-bottom:10px; }
.meta-section { padding-top:8px; padding-bottom:8px; }
.section-head { padding-top:5px; padding-bottom:5px; }
.signatures { margin-top:14px; }
.sig-line { margin-top:26px; }
.doc-footer { margin-top:10px; }
.ccv-datos { display:grid; grid-template-columns: repeat(4, 1fr); gap:4px 20px; }
.ccv-datos .meta-value { min-height: 1.4em; }
.ccv-tabla { width:100%; border-collapse:collapse; font-size:7.5pt; }
.ccv-tabla thead th { background:#0D3F6A; color:#fff; padding:4px 5px; font-weight:600; font-size:6.8pt; letter-spacing:.03em; text-align:center; border:1px solid rgba(255,255,255,.18); line-height:1.25; }
.ccv-tabla tbody td { border:1px solid #e2e8f0; padding:3px 5px; height:19px; vertical-align:middle; line-height:1.25; }
.ccv-tabla tbody tr:nth-child(even) { background:#f8fafc; }
.ccv-tabla td.n { text-align:right; font-family:'Courier New', monospace; }
.ccv-tabla td.calc { background:#f0f5fc; color:#0D3F6A; }
.ccv-tabla tfoot td { padding:6px; font-weight:700; color:#0D3F6A; border-top:2px solid #1B6BA8; font-size:8.5pt; }
.ccv-nota { margin:6px 28px 0; font-size:7pt; color:#64748b; }
</style>

  <div class="no-print memo-aviso">✎ Escriba la marca, placa y color del vehículo, el kilometraje inicial y final de cada recorrido y el costo del litro: los kilómetros, litros y el total se calculan solos. Puede cambiar cualquier dato antes de imprimir o descargar.</div>

  <div class="section-head">Vehículo y colaborador</div>
  <div class="meta-section">
    <div class="ccv-datos">
      <?php foreach (['marca' => 'Marca', 'placa' => 'Placa', 'color' => 'Color', 'memo' => 'Número de memorándum de solicitud',
                      'colaborador' => 'Nombre del colaborador', 'identidad' => 'Número de identidad', 'proyecto' => 'Nombre del proyecto'] as $k => $rot): ?>
      <div class="meta-item"<?= $k === 'proyecto' ? ' style="grid-column:span 2"' : '' ?>>
        <div class="meta-label"><?= $rot ?></div>
        <div class="meta-value" <?= $ed($k) ?>><?= htmlspecialchars($cab[$k]) ?></div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div style="padding:8px 28px 0">
    <table class="ccv-tabla" id="ccv-tabla">
      <thead>
        <tr>
          <th rowspan="2" style="width:7%">Fecha</th>
          <th rowspan="2" style="width:16%">Lugar de salida</th>
          <th rowspan="2" style="width:16%">Lugar de destino</th>
          <th colspan="2">Kilometraje</th>
          <th colspan="5">Cálculo del valor a pagar por kilómetro recorrido</th>
          <th rowspan="2">Observaciones</th>
        </tr>
        <tr>
          <th style="width:6%">Inicio</th><th style="width:6%">Final</th>
          <th style="width:7%">Kilómetros recorridos</th><th style="width:7%">Reconocimiento km por litro</th>
          <th style="width:7%">Cantidad litros a reconocer</th><th style="width:7%">Costo litro combustible</th>
          <th style="width:8%">Total a pagar</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($filas as $i => $f): ?>
        <tr data-fila="<?= $i ?>">
          <?php foreach (['fecha', 'salida', 'destino'] as $c): ?><td <?= $ed("r{$i}_$c") ?>><?= htmlspecialchars($f[$c]) ?></td><?php endforeach; ?>
          <?php foreach (['inicio', 'final', 'km', 'rend'] as $c): ?><td class="n" <?= $ed("r{$i}_$c") ?>><?= htmlspecialchars($f[$c]) ?></td><?php endforeach; ?>
          <td class="n calc" data-calc="litros"><?= $dec($f['litros']) ?></td>
          <td class="n" <?= $ed("r{$i}_costo") ?>><?= htmlspecialchars($f['costo']) ?></td>
          <td class="n calc" data-calc="total"><?= $dec($f['total']) ?></td>
          <td <?= $ed("r{$i}_obs") ?>><?= htmlspecialchars($f['obs']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr>
          <td colspan="5" style="text-align:right;padding-right:10px">Totales</td>
          <td class="n" id="ccv-tot-km"><?= $dec($tot['km']) ?></td>
          <td></td>
          <td class="n" id="ccv-tot-litros"><?= $dec($tot['litros']) ?></td>
          <td></td>
          <td class="n" id="ccv-tot-total"><?= lps($tot['total']) ?></td>
          <td></td>
        </tr>
      </tfoot>
    </table>
  </div>
  <div class="ccv-nota">Toda liquidación de viáticos y otros gastos de viaje debe presentarse en un plazo no mayor de 5 días hábiles posterior a la fecha de retorno de la gira de trabajo. Para realizar una segunda liquidación de viáticos, deberá haber presentado la liquidación anterior.</div>

  <?= sigBlock($firmasCcv, 'cols-2', 'max-width:720px;margin-left:auto;margin-right:auto') ?>

<?php require __DIR__ . '/_pagina_fin.php'; ?>
<script>
// Cálculo en pantalla (el mismo de ccv.php para el PDF)
(function () {
  var num = function (t) { t = (t || '').replace(/[,\sL]/g, '').replace(/^\./, '0.'); return t !== '' && !isNaN(t) ? parseFloat(t) : null; };
  var fmt = function (v) { return v === null ? '' : v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
  var celda = function (tr, c) { return tr.querySelector('[data-campo$="_' + c + '"]'); };
  var kmAuto = {};   // filas cuyo km se calculó solo (se recalcula mientras no se escriba a mano)
  function calcular() {
    var tKm = 0, tLit = 0, tTot = 0;
    document.querySelectorAll('#ccv-tabla tbody tr').forEach(function (tr) {
      var i = tr.dataset.fila, ini = num(celda(tr, 'inicio').innerText), fin = num(celda(tr, 'final').innerText);
      var kmEl = celda(tr, 'km');
      if ((kmAuto[i] || kmEl.innerText.trim() === '') && ini !== null && fin !== null && fin >= ini) {
        kmEl.innerText = String(Math.round((fin - ini) * 100) / 100); kmAuto[i] = true;
      }
      var km = num(kmEl.innerText), rend = num(celda(tr, 'rend').innerText), costo = num(celda(tr, 'costo').innerText);
      var lit = km !== null && rend ? km / rend : null, tot = lit !== null && costo !== null ? lit * costo : null;
      tr.querySelector('[data-calc="litros"]').textContent = fmt(lit);
      tr.querySelector('[data-calc="total"]').textContent = fmt(tot);
      tKm += km || 0; tLit += lit || 0; tTot += tot || 0;
    });
    document.getElementById('ccv-tot-km').textContent = fmt(tKm);
    document.getElementById('ccv-tot-litros').textContent = fmt(tLit);
    document.getElementById('ccv-tot-total').textContent = 'L. ' + fmt(tTot);
  }
  document.getElementById('ccv-tabla').addEventListener('input', function (e) {
    var c = e.target.dataset && e.target.dataset.campo;
    if (c && /_km$/.test(c)) delete kmAuto[c.replace(/^r(\d+)_km$/, '$1')];   // km escrito a mano: no se pisa
    calcular();
  });
  // Lo escrito → campos ccv_* del formulario de "Descargar PDF"
  document.getElementById('memo-form').addEventListener('submit', function () {
    var form = this;
    form.querySelectorAll('input[name^="ccv_"]').forEach(function (i) { i.remove(); });
    document.querySelectorAll('[data-campo]').forEach(function (el) {
      var input = document.createElement('input');
      input.type = 'hidden'; input.name = 'ccv_' + el.dataset.campo; input.value = el.innerText.trim();
      form.appendChild(input);
    });
  });
})();
</script>
<?php require __DIR__ . '/_fin.php';
