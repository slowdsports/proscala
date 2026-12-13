<?php
// ── Vouchers Individuales de Asignación ─────────────────────────
// Plantilla de impresión (print.php): datos del documento y su contenido.

$s = $pdo->prepare("SELECT pa.*, p.codigo AS proy_codigo, p.nombre AS proy_nombre
    FROM planilla_asignacion pa LEFT JOIN proyectos p ON pa.proyecto_id = p.id WHERE pa.id = ?");
$s->execute([$id]); $doc = $s->fetch();
if (!$doc) die('Planilla de asignación no encontrada.');
$s2 = $pdo->prepare("SELECT pad.*, CONCAT(e.nombre,' ',e.apellidos) AS emp_nombre,
    e.cargo, e.identidad, e.banco, e.cuenta_banco
    FROM planilla_asignacion_detalle pad JOIN empleados e ON pad.empleado_id = e.id
    WHERE pad.asignacion_id = ? ORDER BY e.apellidos, e.nombre");
$s2->execute([$id]); $detalle = $s2->fetchAll();
$title  = 'RECIBOS DE ASIGNACIÓN';
$docNum = $doc['numero'];

// Recibo de un solo empleado (?emp_id=)
if (isset($_GET['emp_id'])) {
    $vEmp    = (int)$_GET['emp_id'];
    $detalle = array_values(array_filter($detalle, fn($d) => ($d['empleado_id'] ?? 0) === $vEmp));
}
// Comprobante de pago (PDF) de cada empleado: tras su recibo al descargar (pdf_download.php)
[$pdfTrasHoja, $compVistas] = comprobantesParaRecibos($pdo, 'planillas_asignacion.php', $id, $detalle, 'emp_nombre');
$pdfHojas = count($detalle);

require __DIR__ . '/_inicio.php';
?>
<div id="all-pages">
<?php
$mesesPAV = ['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
$periodoLabel = isset($doc['mes']) ? ($mesesPAV[$doc['mes']-1] . ' ' . $doc['anio']) : '';
$vp = datosVoucherPlanilla($pdo, 'planilla_asignacion', $id, 'pa', 'planillas_asignacion.php', (string)$doc['estado'], (string)$orgDir);
foreach ($detalle as $i => $d):
    $safeEmpName = preg_replace('/[^\w]/', '_', $d['emp_nombre']);
?>
<div class="page voucher" id="voucher-<?= $i ?>" data-empname="<?= htmlspecialchars($safeEmpName) ?>" data-empfull="<?= htmlspecialchars($d['emp_nombre']) ?>">
  <div class="top-bar"></div>
  <div class="doc-header">
    <?php $orgContacto = false; require __DIR__ . '/_org.php'; ?>
    <?php $proyDonante = $doc['proyecto_id']; require __DIR__ . '/_donante.php'; ?>
  </div>
  <?php
  $idTipo = 'RECIBO DE ASIGNACIÓN'; $idNumero = $doc['numero'];
  $idExtra = $periodoLabel ? ['Periodo', $periodoLabel] : null;
  require __DIR__ . '/_identificacion.php'; ?>

  <?php
  // Formato del donante "Voucher o comprobante de pago": datos del pago, concepto y partida contable
  echo voucherPagoDonante(['fecha' => $vp['op']['fecha_pago'] ?? null, 'lugar' => $vp['lugar'], 'nombre' => $d['emp_nombre'], 'cargo' => $d['cargo'],
      'monto' => $d['monto'], 'banco' => $d['banco'], 'cuenta' => $d['cuenta_banco'], 'cheque' => $vp['cheque'],
      'descripcion' => $d['concepto'] . ($doc['descripcion'] ? " — {$doc['descripcion']}" : '') . " (planilla de asignación {$doc['numero']}, $periodoLabel)",
      'proyecto' => $doc['proy_codigo'] ? $doc['proy_codigo'] . ($doc['proy_nombre'] ? " — {$doc['proy_nombre']}" : '') : 'General', 'linea' => $vp['linea']]);
  echo voucherPartida([[$vp['linea'] ?: 'Asignaciones al personal', $d['concepto'], (float)$d['monto'], 0],
                       ['Bancos', 'Pago al empleado', 0, (float)$d['monto']]]);
  echo voucherFirmasDonante($vp['firmas'], $d['emp_nombre'], (string)($d['identidad'] ?? ''),
      'Yo, <strong>' . htmlspecialchars(mb_strtoupper($d['emp_nombre'])) . '</strong>'
      . (($d['identidad'] ?? '') ? ', portador/a de la Tarjeta de Identidad número <strong>' . htmlspecialchars($d['identidad']) . '</strong>' : '')
      . ', declaro haber recibido la suma de <strong>' . lps($d['monto']) . '</strong> en concepto de <em>' . htmlspecialchars($d['concepto']) . '</em>, en conformidad con lo indicado.'); ?>

  <div class="spacer"></div>
  <div class="doc-footer">
    <div class="footer-left"><?= htmlspecialchars($org) ?><br>Generado el <span class="gen-ts"></span> — Sistema de Administración Proscala</div>
    <div class="footer-right">ASIGNACIÓN <?= htmlspecialchars($doc['numero']) ?> — <?= htmlspecialchars($d['emp_nombre']) ?></div>
  </div>
  <div class="bottom-bar"></div>
</div>
<?php endforeach; ?>
</div><!-- #all-pages pav -->
<?= vistaComprobantesRecibos($compVistas, count($detalle)) ?>
<?php require __DIR__ . '/_fin.php';
