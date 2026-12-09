<?php
// ── Comprobante de pago (formato del donante "Voucher o comprobante de pago") ──
// Plantilla de impresión (print.php?tipo=cp&id=<orden de pago>): lugar y fecha, beneficiario, monto
// y valor en letras, cuentas, concepto con la partida contable (debe / haber) y las firmas Elaborado /
// Revisado / Autorizado / Recibí conforme. Sale con los datos de la orden de pago (el número de cheque
// o transferencia) y de su proyecto (la cuenta bancaria, proyectos.php); lo que el sistema no guarda
// (cuenta del banco en el haber…) se escribe en pantalla, y "Descargar PDF" envía todo lo escrito
// (POST cp_*), como en el memorándum.
// En las hojas siguientes, los documentos adjuntos de la orden de pago (copia del cheque o del
// comprobante de transferencia): cada imagen en su hoja; los PDF se unen al descargar el PDF
// (pdf_download.php, $pdfAnexos) y en pantalla se ven aparte.

$s = $pdo->prepare("SELECT op.*, pr.codigo AS proy_codigo, pr.nombre AS proy_nombre, pr.numero_cuenta AS proy_cuenta,
    cc.codigo AS cuenta_codigo, cc.nombre AS cuenta_nombre,
    COALESCE(e.identidad, pv.rtn) AS benef_dni
    FROM ordenes_pago op
    LEFT JOIN proyectos pr ON op.proyecto_id = pr.id
    LEFT JOIN cuentas_contables cc ON op.cuenta_id = cc.id
    LEFT JOIN empleados e ON op.empleado_id = e.id
    LEFT JOIN proveedores pv ON op.proveedor_id = pv.id
    WHERE op.id = ?");
$s->execute([$id]); $doc = $s->fetch();
if (!$doc) die('Orden de pago no encontrada.');

$title  = 'COMPROBANTE DE PAGO';
$docNum = $doc['numero'];
$idExtra = ['Fecha de la orden', fmtFecha($doc['fecha'])];
$doc['estado'] = '';
$docEditable = true;   // _inicio.php: "Descargar PDF" envía lo escrito en pantalla

// Firmas: quien elaboró, revisó y autorizó la orden de pago en el flujo; recibe el beneficiario
$fOP = firmasFlujo($pdo, loadFirmantes($pdo, 'op'), 'compras_pago.php', $id);
$cargoDe = function (string $nombre) use ($pdo): string {
    if (trim($nombre) === '') return '';
    $s = $pdo->prepare("SELECT cargo FROM empleados WHERE CONCAT(nombre,' ',apellidos) = ? AND cargo <> '' LIMIT 1");
    $s->execute([trim($nombre)]);
    return (string)$s->fetchColumn();
};
$nombreFirma = fn(int $i) => trim((string)($fOP[$i]['emp_nombre'] ?? ''));

$fechaPago = $doc['fecha_pago'] ?: $doc['fecha'];
$ciudadOrg = implode(', ', array_slice(array_map('trim', explode(',', $orgDir ?: 'Tegucigalpa, Honduras')), -2));
$monto     = (float)$doc['monto'];
$FORMAS    = ['cheque' => 'cheque', 'transferencia' => 'transferencia', 'efectivo' => 'efectivo'];

// Valores por omisión; con POST, lo escrito en pantalla
$def = [
    'lugar_fecha'  => $ciudadOrg . ', ' . (int)date('j', strtotime($fechaPago)) . ' de ' . nombreMes((int)date('n', strtotime($fechaPago))) . ' de ' . date('Y', strtotime($fechaPago)),
    'beneficiario' => $doc['beneficiario'],
    'monto'        => number_format($monto, 2),
    'letras'       => montoEnLetras($monto),
    'cta_proyecto' => (string)$doc['proy_cuenta'],   // proyectos.php: No. de cuenta bancaria del proyecto
    'cheque'       => (string)$doc['numero_cheque'],
    'banco'        => (string)$doc['banco'],
    'cta_benef'    => (string)$doc['cuenta_bancaria'],
    'descripcion'  => $doc['concepto'],
    'proyecto'     => $doc['proy_codigo'] ? $doc['proy_codigo'] . ($doc['proy_nombre'] ? " — {$doc['proy_nombre']}" : '') : 'General',
    'linea'        => $doc['cuenta_nombre'] ? trim($doc['cuenta_codigo'] . ' ' . $doc['cuenta_nombre']) : '',
    // Partida: el gasto al debe y el banco al haber
    'p0_cuenta' => $doc['cuenta_codigo'] ? trim($doc['cuenta_codigo'] . ' ' . $doc['cuenta_nombre']) : '',
    'p0_desc'   => $doc['concepto'], 'p0_debe' => number_format($monto, 2), 'p0_haber' => '',
    'p1_cuenta' => 'Bancos', 'p1_desc' => 'Pago por ' . ($FORMAS[$doc['forma_pago']] ?? $doc['forma_pago']) . ($doc['numero_cheque'] ? " N° {$doc['numero_cheque']}" : '') . " — {$doc['numero']}",
    'p1_debe'   => '', 'p1_haber' => number_format($monto, 2),
    'f0_nombre' => $nombreFirma(0), 'f0_cargo' => $cargoDe($nombreFirma(0)),
    'f1_nombre' => $nombreFirma(1), 'f1_cargo' => 'Contabilidad',
    'f2_nombre' => $nombreFirma(2), 'f2_cargo' => 'Administrador / Coordinador',
    'f3_nombre' => $doc['beneficiario'], 'f3_cargo' => (string)$doc['benef_dni'],
];
const CP_PARTIDAS = 4;
for ($i = 2; $i < CP_PARTIDAS; $i++) foreach (['cuenta', 'desc', 'debe', 'haber'] as $c) $def["p{$i}_$c"] = '';
$v = [];
foreach ($def as $k => $d) {
    $p = $_POST["cp_$k"] ?? null;
    $v[$k] = is_string($p) ? mb_substr(str_replace("\r", '', trim($p)), 0, 1000) : $d;
}
$num = function (string $t): float { $t = str_replace([',', ' ', 'L.', 'L'], '', $t); return is_numeric($t) ? (float)$t : 0.0; };
// Monto cambiado en pantalla sin tocar el valor en letras: las letras siguen al monto
if ($v['monto'] !== $def['monto'] && $v['letras'] === $def['letras']) $v['letras'] = montoEnLetras($num($v['monto']));
$totDebe = $totHaber = 0.0;
for ($i = 0; $i < CP_PARTIDAS; $i++) { $totDebe += $num($v["p{$i}_debe"]); $totHaber += $num($v["p{$i}_haber"]); }

// Documentos adjuntos de la orden de pago: imágenes (una hoja cada una) y PDF (se unen al descargar)
$anexos     = adjuntosParaImprimir($pdo, 'compras_pago.php', $id);
$anexosImg  = array_values(array_filter($anexos, fn($a) => $a['src']));
$anexosPdf  = array_values(array_filter($anexos, fn($a) => $a['pdf']));
$pdfAnexos  = array_column(array_filter($anexosPdf, fn($a) => $a['legible']), 'pdf');   // pdf_download.php
$pdfIlegibles = array_values(array_filter($anexosPdf, fn($a) => !$a['legible']));

require __DIR__ . '/_inicio.php';
if ($anexosImg || $pdfIlegibles) echo '<div id="all-pages">';
require __DIR__ . '/_pagina_inicio.php';
$ed = fn(string $k, string $extra = '') => "class=\"memo-edit\" contenteditable=\"true\" data-campo=\"$k\"$extra";
$e  = fn(string $k) => nl2br(htmlspecialchars($v[$k]));
?>
<style>
/* Compacto: el comprobante cabe en una hoja */
.doc-header { padding-top:12px; padding-bottom:10px; }
.meta-section { padding-top:8px; padding-bottom:8px; }
.section-head { padding-top:5px; padding-bottom:5px; }
.doc-footer { margin-top:8px; }
.cp-anexo { padding:12px 28px 0; text-align:center; }
.cp-anexo img { max-width:100%; max-height:215mm; object-fit:contain; border:1px solid #e2e8f0; border-radius:4px; }
.cp-anexo .n { font-size:7pt; color:#64748b; margin-top:4px; }
.cp-pdf-vista { width:210mm; margin:24px auto 0; background:#fff; box-shadow:0 4px 30px rgba(0,0,0,.18); }
.cp-pdf-vista .t { padding:8px 14px; font-size:8.5pt; color:#374151; border-bottom:1px solid #e2e8f0; }
.cp-pdf-vista iframe { width:100%; height:270mm; border:0; display:block; }
.cp-campos { width:100%; border-collapse:collapse; font-size:9pt; }
.cp-campos td { padding:3px 0; vertical-align:top; }
.cp-campos td.l { width:150px; padding-right:12px; font-size:7pt; font-weight:700; letter-spacing:.08em; text-transform:uppercase; color:#94a3b8; padding-top:6px; }
.cp-campos td.v { border-bottom:1px solid #e2e8f0; }
.cp-monto { border:1.5px solid #1B6BA8; border-radius:8px; padding:8px 14px; text-align:right; font-family:'Courier New', monospace;
  font-size:15pt; font-weight:800; color:#0D3F6A; background:#f0f5fc; white-space:nowrap; }
.cp-firmas { width:100%; border-collapse:collapse; font-size:8pt; table-layout:fixed; }
.cp-firmas th { background:#0D3F6A; color:#fff; padding:5px 8px; font-size:7pt; font-weight:600; letter-spacing:.04em; text-align:center; }
.cp-firmas td { border:1px solid #e2e8f0; padding:4px 8px; vertical-align:top; }
.cp-firmas td .r { font-size:6.5pt; font-weight:700; letter-spacing:.08em; text-transform:uppercase; color:#94a3b8; }
.cp-firmas tr.firma td { height:46px; }
</style>

  <div class="no-print memo-aviso">✎ Puede escribir o cambiar cualquier dato del comprobante (cuenta del proyecto, línea presupuestaria, partida contable, firmas…) antes de imprimir o descargar. Los totales del debe y el haber se suman solos.
    <?php if (!$anexos): ?><br>📎 La orden de pago no tiene adjunta la copia del cheque o del comprobante de transferencia: súbala en <strong>Documentos adjuntos</strong> de la orden de pago y saldrá en la hoja siguiente.
    <?php elseif ($pdfAnexos): ?><br>📎 <?= count($pdfAnexos) === 1 ? 'El adjunto en PDF se agrega' : 'Los adjuntos en PDF se agregan' ?> como hojas siguientes al usar <strong>Descargar PDF</strong> (abajo se ve<?= count($pdfAnexos) === 1 ? '' : 'n' ?> en pantalla).<?php endif; ?></div>

  <div class="meta-section" style="margin-top:10px;border-top:1px solid #e2e8f0">
    <div style="display:grid;grid-template-columns:1fr 190px;gap:20px;align-items:start">
      <table class="cp-campos">
        <tr><td class="l">Lugar y fecha</td><td class="v" <?= $ed('lugar_fecha') ?>><?= $e('lugar_fecha') ?></td></tr>
        <tr><td class="l">Nombre empleado / proveedor</td><td class="v" style="font-weight:700" <?= $ed('beneficiario') ?>><?= $e('beneficiario') ?></td></tr>
        <tr><td class="l">Valor en letras</td><td class="v" <?= $ed('letras') ?>><?= $e('letras') ?></td></tr>
        <tr><td class="l">No. cuenta del proyecto</td><td class="v" <?= $ed('cta_proyecto') ?>><?= $e('cta_proyecto') ?></td></tr>
      </table>
      <div class="cp-monto">L. <span <?= $ed('monto') ?>><?= $e('monto') ?></span></div>
    </div>
    <table class="cp-campos" style="margin-top:6px">
      <tr>
        <td class="l">Número de cheque / transferencia</td><td class="v" style="width:18%" <?= $ed('cheque') ?>><?= $e('cheque') ?></td>
        <td class="l" style="width:70px;text-align:right">Banco</td><td class="v" style="width:22%" <?= $ed('banco') ?>><?= $e('banco') ?></td>
        <td class="l" style="width:110px;text-align:right">No. cuenta beneficiario</td><td class="v" <?= $ed('cta_benef') ?>><?= $e('cta_benef') ?></td>
      </tr>
    </table>
  </div>

  <div class="section-head">Concepto</div>
  <div class="meta-section" style="background:#fff">
    <table class="cp-campos">
      <tr><td class="l">Descripción del gasto</td><td class="v" <?= $ed('descripcion') ?>><?= $e('descripcion') ?></td></tr>
      <tr><td class="l">Nombre del proyecto</td><td class="v" <?= $ed('proyecto') ?>><?= $e('proyecto') ?></td></tr>
      <tr><td class="l">Línea presupuestaria</td><td class="v" <?= $ed('linea') ?>><?= $e('linea') ?></td></tr>
    </table>
  </div>

  <div class="items-wrap">
    <table class="items" id="cp-partida">
      <thead><tr><th style="width:26%">Objeto de gasto / No. de cuenta contable</th><th>Descripción</th><th class="r" style="width:15%">Debe</th><th class="r" style="width:15%">Haber</th></tr></thead>
      <tbody>
        <?php for ($i = 0; $i < CP_PARTIDAS; $i++): ?>
        <tr>
          <td <?= $ed("p{$i}_cuenta") ?>><?= $e("p{$i}_cuenta") ?></td>
          <td <?= $ed("p{$i}_desc") ?>><?= $e("p{$i}_desc") ?></td>
          <td class="r" <?= $ed("p{$i}_debe") ?>><?= $e("p{$i}_debe") ?></td>
          <td class="r" <?= $ed("p{$i}_haber") ?>><?= $e("p{$i}_haber") ?></td>
        </tr>
        <?php endfor; ?>
      </tbody>
      <tfoot><tr><td colspan="2" style="text-align:right;padding-right:12px">Totales</td>
        <td class="r" id="cp-tot-debe"><?= lps($totDebe) ?></td><td class="r" id="cp-tot-haber"><?= lps($totHaber) ?></td></tr></tfoot>
    </table>
  </div>

  <div style="margin:14px 28px 0">
    <table class="cp-firmas">
      <tr><th>Elaborado por</th><th>Revisado por</th><th>Autorizado por</th><th>Recibí conforme</th></tr>
      <tr>
        <?php for ($i = 0; $i < 4; $i++): ?><td><div class="r">Nombre</div><div <?= $ed("f{$i}_nombre") ?>><?= $e("f{$i}_nombre") ?></div></td><?php endfor; ?>
      </tr>
      <tr>
        <?php foreach (['Cargo', 'Cargo', 'Cargo', 'DNI'] as $i => $rot): ?><td><div class="r"><?= $rot ?></div><div <?= $ed("f{$i}_cargo") ?>><?= $e("f{$i}_cargo") ?></div></td><?php endforeach; ?>
      </tr>
      <tr class="firma">
        <?php foreach (['Firma / sello', 'Firma / sello', 'Firma / sello', 'Firma'] as $rot): ?><td><div class="r"><?= $rot ?></div></td><?php endforeach; ?>
      </tr>
    </table>
  </div>

<?php require __DIR__ . '/_pagina_fin.php'; ?>

<?php
// Hojas siguientes: cada imagen adjunta; un PDF que no se puede unir, con el aviso para imprimirlo aparte
$title = 'COPIA DEL CHEQUE / COMPROBANTE DE TRANSFERENCIA';
foreach ($anexosImg as $a):
  require __DIR__ . '/_pagina_inicio.php'; ?>
  <div class="section-head">Documento adjunto de la orden de pago <?= htmlspecialchars($doc['numero']) ?></div>
  <div class="cp-anexo">
    <img src="<?= $a['src'] ?>" alt="">
    <div class="n"><?= htmlspecialchars($a['nombre']) ?></div>
  </div>
<?php require __DIR__ . '/_pagina_fin.php'; endforeach;
foreach ($pdfIlegibles as $a):
  require __DIR__ . '/_pagina_inicio.php'; ?>
  <div class="section-head">Documento adjunto de la orden de pago <?= htmlspecialchars($doc['numero']) ?></div>
  <div style="padding:16px 28px;font-size:9pt;color:#374151">El documento adjunto <strong><?= htmlspecialchars($a['nombre']) ?></strong> (PDF) no se pudo incorporar a este comprobante. Imprímalo aparte desde los Documentos adjuntos de la orden de pago.</div>
<?php require __DIR__ . '/_pagina_fin.php'; endforeach; ?>
<?php if ($anexosImg || $pdfIlegibles): ?></div><!-- #all-pages comprobante + adjuntos --><?php endif; ?>

<?php foreach ($anexosPdf as $a): ?>
<div class="cp-pdf-vista no-print">
  <div class="t">📎 <?= htmlspecialchars($a['nombre']) ?> — <?= $a['legible'] ? 'se agrega como hojas siguientes al usar <strong>Descargar PDF</strong>.' : 'no se puede unir al PDF: imprímalo aparte.' ?></div>
  <iframe src="<?= BASE_URL ?>adjuntos.php?action=ver&amp;id=<?= $a['id'] ?>" title="<?= htmlspecialchars($a['nombre']) ?>"></iframe>
</div>
<?php endforeach; ?>
<script>
(function () {
  var num = function (t) { t = (t || '').replace(/[,\sL]/g, '').replace(/^\./, ''); return t !== '' && !isNaN(t) ? parseFloat(t) : 0; };
  var fmt = function (v) { return 'L. ' + v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
  // Totales del debe y el haber (los mismos de cp.php para el PDF)
  document.getElementById('cp-partida').addEventListener('input', function () {
    var d = 0, h = 0;
    document.querySelectorAll('[data-campo$="_debe"]').forEach(function (el) { d += num(el.innerText); });
    document.querySelectorAll('[data-campo$="_haber"]').forEach(function (el) { h += num(el.innerText); });
    document.getElementById('cp-tot-debe').textContent = fmt(d);
    document.getElementById('cp-tot-haber').textContent = fmt(h);
  });
  // Lo escrito → campos cp_* del formulario de "Descargar PDF"
  document.getElementById('memo-form').addEventListener('submit', function () {
    var form = this;
    form.querySelectorAll('input[name^="cp_"]').forEach(function (i) { i.remove(); });
    document.querySelectorAll('[data-campo]').forEach(function (el) {
      var input = document.createElement('input');
      input.type = 'hidden'; input.name = 'cp_' + el.dataset.campo; input.value = el.innerText.trim();
      form.appendChild(input);
    });
  });
})();
</script>
<?php require __DIR__ . '/_fin.php';
