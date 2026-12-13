<?php
// ── Vouchers Individuales de Planilla ───────────────────────────
// Plantilla de impresión (print.php): datos del documento y su contenido.

$s = $pdo->prepare("SELECT * FROM planilla_periodos WHERE id = ?");
$s->execute([$id]); $doc = $s->fetch();
if (!$doc) die('Planilla no encontrada.');
$s2 = $pdo->prepare("SELECT pd.*, CONCAT(e.nombre,' ',e.apellidos) AS empleado_nombre,
    e.cargo, e.banco, e.cuenta_banco, e.identidad, e.sueldo_mensual AS sueldo_base
    FROM planilla_detalle pd
    JOIN empleados e ON pd.empleado_id = e.id
    WHERE pd.periodo_id = ? ORDER BY e.apellidos, e.nombre");
$s2->execute([$id]); $detalle = $s2->fetchAll();
$mes    = $meses[$doc['mes'] - 1] ?? '';
$quin   = nombrePeriodoPlanilla($doc);
$plMensual = esPlanillaMensual($doc);
// Distribución por proyecto (el donante requiere el recibo firmado por el empleado)
$proyMap = proyectosMap($pdo);
$distV   = cargarDistribucion($pdo, 'planilla_detalle_proyectos', array_column($detalle, 'id'));
[$repartosV] = distribuirQuincenal($detalle, $distV);
$title  = $plMensual ? 'RECIBOS DE PAGO MENSUAL' : 'RECIBOS DE QUINCENA';
$docNum = ($doc['numero'] ? "{$doc['numero']} — " : '') . "{$mes} {$doc['anio']} — {$quin}";

// Recibo de un solo empleado (?emp_id=)
if (isset($_GET['emp_id'])) {
    $vEmp    = (int)$_GET['emp_id'];
    $detalle = array_values(array_filter($detalle, fn($d) => ($d['empleado_id'] ?? 0) === $vEmp));
}
// Comprobante de pago (PDF) de cada empleado: tras su recibo al descargar (pdf_download.php)
[$pdfTrasHoja, $compVistas] = comprobantesParaRecibos($pdo, 'planillas.php', $id, $detalle, 'empleado_nombre');
$pdfHojas = count($detalle);

require __DIR__ . '/_inicio.php';
?>
<div id="all-pages">
<?php
$mesNombrePlv = $meses[$doc['mes'] - 1];
$quinceNamePlv = $quin;
$vp = datosVoucherPlanilla($pdo, 'planilla_periodos', $id, 'pl', 'planillas.php', (string)$doc['estado'], (string)$orgDir);
foreach ($detalle as $i => $d):
    $safeEmpName = preg_replace('/[^\w]/', '_', $d['empleado_nombre']);
?>
<div class="page voucher" id="voucher-<?= $i ?>" data-empname="<?= htmlspecialchars($safeEmpName) ?>" data-empfull="<?= htmlspecialchars($d['empleado_nombre']) ?>">
  <div class="top-bar"></div>
  <div class="doc-header">
    <?php $orgContacto = false; require __DIR__ . '/_org.php'; ?>
  </div>
  <?php
  $idTipo = $plMensual ? 'RECIBO DE PAGO MENSUAL' : 'RECIBO DE QUINCENA';
  $idNumero = $mesNombrePlv . ' ' . $doc['anio'];
  $idExtra = $quinceNamePlv ? ['Periodo', $quinceNamePlv] : null;
  require __DIR__ . '/_identificacion.php'; ?>

  <?php
  // Formato del donante "Voucher o comprobante de pago": datos del pago, concepto y partida contable
  $tieneDist = !empty($distV[$d['id']]);
  $proyEmp = $tieneDist ? implode(', ', array_map(fn($pid) => proyectoLabel($proyMap, (int)$pid, true), array_keys($repartosV[$d['id']]))) : 'General';
  $periodoTxt = ($plMensual ? 'Pago mensual' : 'Pago de la ' . $quinceNamePlv) . " de {$mesNombrePlv} {$doc['anio']}" . ($doc['numero'] ? " (planilla {$doc['numero']})" : '');
  echo voucherPagoDonante(['fecha' => $vp['op']['fecha_pago'] ?? $doc['fecha_pago'], 'lugar' => $vp['lugar'], 'nombre' => $d['empleado_nombre'], 'cargo' => $d['cargo'],
      'monto' => $d['sueldo_neto'], 'banco' => $d['banco'], 'cuenta' => $d['cuenta_banco'], 'cheque' => $vp['cheque'],
      'descripcion' => $periodoTxt, 'proyecto' => $proyEmp, 'linea' => $vp['linea']]);
  $partida = [[$vp['linea'] ?: 'Sueldos y salarios', ($plMensual ? 'Sueldo bruto' : 'Quincena bruta') . ' (sueldo mensual base ' . lps($d['sueldo_base'] ?? ($d['total_bruto'] * 2)) . ')', (float)$d['total_bruto'], 0],
              ['Retenciones por pagar', 'IHSS (empleado)', 0, (float)$d['ihss_empleado']],
              ['Retenciones por pagar', 'RAP (empleado)', 0, (float)$d['rap_empleado']]];
  if ($d['isr'] > 0)         $partida[] = ['Retenciones por pagar', 'ISR', 0, (float)$d['isr']];
  if ($d['credimpulsa'] > 0) $partida[] = ['Credimpulsa por pagar', 'Credimpulsa', 0, (float)$d['credimpulsa']];
  $partida[] = ['Bancos', 'Pago neto al empleado', 0, (float)$d['sueldo_neto']];
  echo voucherPartida($partida);

  if ($tieneDist) echo voucherDistTabla($repartosV[$d['id']], $proyMap,
      ['pct_salario' => '%', 'total_bruto' => $plMensual ? 'SUELDO BRUTO' : 'QUINCENA BRUTA', 'total_deducciones' => 'DEDUCCIONES', 'sueldo_neto' => 'NETO']); ?>

  <?php if (!empty($d['observacion'])): ?>
  <div style="margin:8px 28px 0;padding:6px 12px;border-left:3px solid #1B6BA8;background:#f0f7ff;border-radius:4px;font-size:8pt;color:#374151">
    <strong style="color:#1B6BA8">Observación:</strong> <?= htmlspecialchars($d['observacion']) ?>
  </div>
  <?php endif; ?>
  <?= voucherFirmasDonante($vp['firmas'], $d['empleado_nombre'], (string)$d['identidad'],
      'Yo, <strong>' . htmlspecialchars(mb_strtoupper($d['empleado_nombre'])) . '</strong>'
      . ($d['identidad'] ? ', portador/a de la Tarjeta de Identidad número <strong>' . htmlspecialchars($d['identidad']) . '</strong>' : '')
      . ', declaro haber recibido la suma de <strong>' . lps($d['sueldo_neto']) . '</strong> correspondiente a la ' . htmlspecialchars($quinceNamePlv)
      . ' del período <strong>' . htmlspecialchars($mesNombrePlv . ' ' . $doc['anio']) . '</strong>, en conformidad con el detalle'
      . ($tieneDist ? ' y la distribución por proyecto indicados.' : ' indicado.')) ?>

  <div class="spacer"></div>
  <div class="doc-footer">
    <div class="footer-left"><?= htmlspecialchars($org) ?><br>Generado el <span class="gen-ts"></span> — Sistema de Administración Proscala</div>
    <div class="footer-right">RECIBO — <?= htmlspecialchars($d['empleado_nombre']) ?></div>
  </div>
  <div class="bottom-bar"></div>
</div>
<?php endforeach; ?>
</div><!-- #all-pages plv -->
<?= vistaComprobantesRecibos($compVistas, count($detalle)) ?>
<?php require __DIR__ . '/_fin.php';
