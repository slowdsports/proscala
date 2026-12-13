<?php
// ── Vouchers Individuales de Beneficios ─────────────────────────
// Plantilla de impresión (print.php): datos del documento y su contenido.

$s = $pdo->prepare("SELECT * FROM planilla_beneficios WHERE id = ?");
$s->execute([$id]); $doc = $s->fetch();
if (!$doc) die('Planilla de beneficios no encontrada.');
$s2 = $pdo->prepare("SELECT pbd.*, CONCAT(e.nombre,' ',e.apellidos) AS emp_nombre,
    e.cargo, e.identidad, e.banco, e.cuenta_banco
    FROM planilla_beneficios_detalle pbd JOIN empleados e ON pbd.empleado_id = e.id
    WHERE pbd.beneficio_id = ? ORDER BY e.apellidos, e.nombre");
$s2->execute([$id]); $detalle = $s2->fetchAll();
$pbvTipos = ['decimo_tercero' => 'Décimo Tercer Mes', 'decimo_cuarto' => 'Décimo Cuarto Mes'];
$proyMap = proyectosMap($pdo);
$distV   = cargarDistribucion($pdo, 'planilla_beneficios_detalle_proyectos', array_column($detalle, 'id'));
[$repartosV] = distribuirBeneficios($detalle, $distV);
$title  = 'RECIBOS DE BENEFICIO — ' . mb_strtoupper($pbvTipos[$doc['tipo']] ?? $doc['tipo']);
$docNum = $doc['numero'];

// Recibo de un solo empleado (?emp_id=)
if (isset($_GET['emp_id'])) {
    $vEmp    = (int)$_GET['emp_id'];
    $detalle = array_values(array_filter($detalle, fn($d) => ($d['empleado_id'] ?? 0) === $vEmp));
}
// Comprobante de pago (PDF) de cada empleado: tras su recibo al descargar (pdf_download.php)
[$pdfTrasHoja, $compVistas] = comprobantesParaRecibos($pdo, 'planillas_beneficios.php', $id, $detalle, 'emp_nombre');
$pdfHojas = count($detalle);

require __DIR__ . '/_inicio.php';
?>
<div id="all-pages">
<?php
$pbvTiposLabel = ['decimo_tercero' => 'Décimo Tercer Mes', 'decimo_cuarto' => 'Décimo Cuarto Mes'];
$pbvLabel = $pbvTiposLabel[$doc['tipo']] ?? ucfirst($doc['tipo']);
$vp = datosVoucherPlanilla($pdo, 'planilla_beneficios', $id, 'pb', 'planillas_beneficios.php', (string)$doc['estado'], (string)$orgDir);
foreach ($detalle as $i => $d):
    $safeEmpName = preg_replace('/[^\w]/', '_', $d['emp_nombre']);
?>
<div class="page voucher" id="voucher-<?= $i ?>" data-empname="<?= htmlspecialchars($safeEmpName) ?>" data-empfull="<?= htmlspecialchars($d['emp_nombre']) ?>">
  <div class="top-bar"></div>
  <div class="doc-header">
    <?php $orgContacto = false; require __DIR__ . '/_org.php'; ?>
  </div>
  <?php
  $idTipo = 'RECIBO DE BENEFICIO'; $idNumero = $pbvLabel; $idExtra = ['Año', (string)$doc['anio']];
  require __DIR__ . '/_identificacion.php'; ?>

  <?php
  // Formato del donante "Voucher o comprobante de pago": datos del pago, concepto y partida contable
  $tieneDist = !empty($distV[$d['id']]);
  $proyEmp = $tieneDist ? implode(', ', array_map(fn($pid) => proyectoLabel($proyMap, (int)$pid, true), array_keys($repartosV[$d['id']]))) : 'General';
  $dedEmp = min((float)$d['deduccion'], (float)$d['sueldo_mensual']);
  echo voucherPagoDonante(['fecha' => $vp['op']['fecha_pago'] ?? $doc['fecha_pago'], 'lugar' => $vp['lugar'], 'nombre' => $d['emp_nombre'], 'cargo' => $d['cargo'],
      'monto' => $d['neto'], 'banco' => $d['banco'], 'cuenta' => $d['cuenta_banco'], 'cheque' => $vp['cheque'],
      'descripcion' => "Pago del {$pbvLabel} {$doc['anio']} (planilla de beneficios {$doc['numero']})", 'proyecto' => $proyEmp, 'linea' => $vp['linea']]);
  $partida = [[$vp['linea'] ?: 'Beneficios laborales', $pbvLabel . ' ' . $doc['anio'], (float)$d['sueldo_mensual'], 0]];
  if ($dedEmp > 0) $partida[] = ['Cuentas por cobrar al empleado', 'Deducción por compromisos pendientes', 0, $dedEmp];
  $partida[] = ['Bancos', 'Pago neto al empleado', 0, (float)$d['neto']];
  echo voucherPartida($partida);

  if ($tieneDist) echo voucherDistTabla($repartosV[$d['id']], $proyMap,
      ['porcentaje' => '%', 'sueldo_mensual' => 'BENEFICIO', 'deduccion' => 'DEDUCCIÓN', 'neto' => 'NETO']);

  echo voucherFirmasDonante($vp['firmas'], $d['emp_nombre'], (string)($d['identidad'] ?? ''),
      'Yo, <strong>' . htmlspecialchars(mb_strtoupper($d['emp_nombre'])) . '</strong>'
      . (($d['identidad'] ?? '') ? ', portador/a de la Tarjeta de Identidad número <strong>' . htmlspecialchars($d['identidad']) . '</strong>' : '')
      . ', declaro haber recibido la suma de <strong>' . lps($d['neto']) . '</strong> correspondiente al <em>' . htmlspecialchars($pbvLabel) . '</em> del año <strong>'
      . $doc['anio'] . '</strong>, en conformidad con lo indicado' . ($tieneDist ? ', incluida la distribución por proyecto.' : '.')); ?>

  <div class="spacer"></div>
  <div class="doc-footer">
    <div class="footer-left"><?= htmlspecialchars($org) ?><br>Generado el <span class="gen-ts"></span> — Sistema de Administración Proscala</div>
    <div class="footer-right"><?= htmlspecialchars($pbvLabel) ?> <?= $doc['anio'] ?> — <?= htmlspecialchars($d['emp_nombre']) ?></div>
  </div>
  <div class="bottom-bar"></div>
</div>
<?php endforeach; ?>
</div><!-- #all-pages pbv -->
<?= vistaComprobantesRecibos($compVistas, count($detalle)) ?>
<?php require __DIR__ . '/_fin.php';
