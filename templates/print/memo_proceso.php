<?php
// ── Memorándum de un proceso ────────────────────────────────────
// print.php?tipo=<documento principal del proceso>&id=N&memo=1 (ver MEMO_PROCESO en print.php).
// Memorándum que remite el documento: PARA (quien autoriza), DE (quien lo elaboró o solicitó),
// ASUNTO y cuerpo armados con los datos del documento. En pantalla se editan antes de imprimir;
// "Descargar PDF" envía el texto editado (POST memo_*) a pdf_download.php, que vuelve a este archivo.

$TIPOS_PER_MEMO = ['enfermedad' => 'enfermedad / incapacidad', 'personal' => 'personal', 'maternidad' => 'maternidad',
                   'paternidad' => 'paternidad', 'luto' => 'luto / duelo', 'capacitacion' => 'capacitación', 'otro' => 'otro motivo'];
$MOTIVOS_LIQ_MEMO = ['renuncia' => 'renuncia voluntaria', 'despido_injustificado' => 'despido injustificado',
                     'despido_justificado' => 'despido justificado', 'vencimiento_contrato' => 'vencimiento de contrato',
                     'mutuo_acuerdo' => 'mutuo acuerdo', 'fallecimiento' => 'fallecimiento'];
$FORMAS_PAGO_MEMO = ['cheque' => 'cheque', 'transferencia' => 'transferencia bancaria', 'efectivo' => 'efectivo'];

$fila = function (string $sql) use ($pdo, $id) { $s = $pdo->prepare($sql); $s->execute([$id]); return $s->fetch(); };
$proy = fn($r) => !empty($r['proy_codigo']) ? ', con cargo al proyecto ' . $r['proy_codigo'] . (!empty($r['proy_nombre']) ? ' (' . $r['proy_nombre'] . ')' : '') : '';
$rango = fn($a, $b) => 'del ' . fmtFecha($a) . ' al ' . fmtFecha($b);

// Por documento: $m = [tipo legible, número, fecha, proyecto_id, solicitante (DE), cuerpo (párrafos)]
$m = null;
switch ($tipo) {
    case 'sc':
        $r = $fila("SELECT sc.*, CONCAT(e.nombre,' ',e.apellidos) AS persona, e.cargo AS persona_cargo, p.codigo AS proy_codigo, p.nombre AS proy_nombre,
            (SELECT SUM(COALESCE(d.cantidad,1) * COALESCE(d.precio_estimado,0)) FROM solicitud_compra_detalle d WHERE d.solicitud_id = sc.id) AS total_det
            FROM solicitud_compra sc JOIN empleados e ON sc.solicitante_id = e.id LEFT JOIN proyectos p ON sc.proyecto_id = p.id WHERE sc.id = ?");
        if (!$r) break;
        $monto = (float)($r['total_det'] ?: $r['presupuesto_estimado']);
        $m = ['Solicitud de Compra', $r, $r['fecha'], [
            "Por este medio remito la Solicitud de Compra N° {$r['numero']}, de fecha " . fmtFecha($r['fecha']) . $proy($r)
            . ", para la adquisición de: {$r['descripcion']}" . ($monto > 0 ? ", por un presupuesto estimado de " . lps($monto) : '') . '.',
            $r['justificacion'] ? "Justificación: {$r['justificacion']}" : '',
            $r['urgencia'] !== 'normal' ? 'La solicitud se clasifica como ' . str_replace('_', ' ', $r['urgencia']) . '.' : '',
            'Agradeceré su revisión y autorización para continuar con el proceso de compra.',
        ]];
        break;

    case 'co':
        $r = $fila("SELECT co.*, sc.numero AS sc_numero, sc.descripcion AS sc_desc, sc.proyecto_id, p.codigo AS proy_codigo, p.nombre AS proy_nombre,
            CONCAT(el.nombre,' ',el.apellidos) AS persona, el.cargo AS persona_cargo, pv.nombre AS prov_nombre,
            (SELECT cp.total FROM cotizaciones_proveedores cp WHERE cp.cotizacion_id = co.id AND cp.proveedor_id = co.proveedor_seleccionado_id LIMIT 1) AS prov_total,
            (SELECT COUNT(*) FROM cotizaciones_proveedores cp WHERE cp.cotizacion_id = co.id) AS n_ofertas
            FROM cotizaciones co JOIN solicitud_compra sc ON co.solicitud_id = sc.id LEFT JOIN proyectos p ON sc.proyecto_id = p.id
            LEFT JOIN empleados el ON co.elaborado_por_id = el.id LEFT JOIN proveedores pv ON co.proveedor_seleccionado_id = pv.id WHERE co.id = ?");
        if (!$r) break;
        $m = ['Resumen de Cotizaciones', $r, $r['fecha'], [
            "Por este medio remito el Resumen de Cotizaciones N° {$r['numero']}, correspondiente a la Solicitud de Compra N° {$r['sc_numero']} ({$r['sc_desc']})"
            . $proy($r) . ", en el que se compararon {$r['n_ofertas']} oferta(s).",
            $r['prov_nombre'] ? "Se recomienda adjudicar al proveedor {$r['prov_nombre']}" . ($r['prov_total'] ? ' por un monto de ' . lps($r['prov_total']) : '') . '.' : '',
            $r['justificacion'] ? "Justificación: {$r['justificacion']}" : '',
            'Agradeceré su revisión y autorización para emitir la orden de compra correspondiente.',
        ]];
        break;

    case 'oc':
        // La OC la elabora compras: DE es quien la registró (flujo), no el solicitante de la SC
        $r = $fila("SELECT oc.*, pv.nombre AS prov_nombre, sc.numero AS sc_numero, sc.descripcion AS sc_desc, sc.proyecto_id AS sc_proyecto_id,
            p.codigo AS proy_codigo, p.nombre AS proy_nombre
            FROM ordenes_compra oc JOIN proveedores pv ON oc.proveedor_id = pv.id LEFT JOIN solicitud_compra sc ON oc.solicitud_id = sc.id
            LEFT JOIN proyectos p ON p.id = COALESCE(oc.proyecto_id, sc.proyecto_id) WHERE oc.id = ?");
        if (!$r) break;
        $r['proyecto_id'] = $r['proyecto_id'] ?: $r['sc_proyecto_id'];
        $m =['Orden de Compra', $r, $r['fecha'], [
            "Por este medio remito la Orden de Compra N° {$r['numero']}, de fecha " . fmtFecha($r['fecha']) . ", emitida a favor de {$r['prov_nombre']} por un total de " . lps($r['total'])
            . ($r['sc_numero'] ? ", derivada de la Solicitud de Compra N° {$r['sc_numero']} ({$r['sc_desc']})" : '') . $proy($r) . '.',
            ($r['fecha_entrega'] || $r['lugar_entrega']) ? 'La entrega está prevista' . ($r['fecha_entrega'] ? ' para el ' . fmtFecha($r['fecha_entrega']) : '')
                . ($r['lugar_entrega'] ? " en {$r['lugar_entrega']}" : '') . ($r['condiciones_pago'] ? ", con condiciones de pago: {$r['condiciones_pago']}" : '') . '.' : '',
            'Agradeceré su revisión y autorización.',
        ]];
        break;

    case 'op':
        $r = $fila("SELECT op.*, p.codigo AS proy_codigo, p.nombre AS proy_nombre, oc.numero AS oc_numero, sg.numero AS sg_numero
            FROM ordenes_pago op LEFT JOIN proyectos p ON op.proyecto_id = p.id LEFT JOIN ordenes_compra oc ON op.orden_compra_id = oc.id
            LEFT JOIN solicitud_gastos sg ON op.solicitud_gastos_id = sg.id WHERE op.id = ?");
        if (!$r) break;
        $ref = $r['oc_numero'] ? " (Orden de Compra N° {$r['oc_numero']})" : ($r['sg_numero'] ? " (Solicitud de Gastos N° {$r['sg_numero']})" : '');
        $m = ['Orden de Pago', $r, $r['fecha'], [
            "Por este medio remito la Orden de Pago N° {$r['numero']}, de fecha " . fmtFecha($r['fecha']) . ", a favor de {$r['beneficiario']}, por un monto de " . lps($r['monto'])
            . ", en concepto de: {$r['concepto']}{$ref}" . $proy($r) . '.',
            'El pago se realizará mediante ' . ($FORMAS_PAGO_MEMO[$r['forma_pago']] ?? $r['forma_pago'])
                . ($r['banco'] ? " ({$r['banco']}" . ($r['cuenta_bancaria'] ? ", cuenta {$r['cuenta_bancaria']}" : '') . ')' : '') . '.',
            'Agradeceré su revisión y autorización para proceder con el pago.',
        ]];
        break;

    case 'gv':
        $r = $fila("SELECT gv.*, " . SQL_BENEFICIARIO_GASTO . " AS persona, IF(gv.proveedor_id IS NULL, e.cargo, 'Consultor') AS persona_cargo,
            p.codigo AS proy_codigo, p.nombre AS proy_nombre
            FROM gastos_viaje gv " . joinBeneficiarioGasto('gv') . " LEFT JOIN proyectos p ON gv.proyecto_id = p.id WHERE gv.id = ?");
        if (!$r) break;
        $esCompra = $r['tipo'] === 'compra';
        $m = [$esCompra ? 'Solicitud de Anticipo para Compra' : 'Solicitud de Anticipo de Viáticos', $r, $r['fecha_salida'], [
            $esCompra
                ? "Por este medio solicito un anticipo de " . lps($r['viaticos_anticipados']) . " para compra, según la solicitud N° {$r['numero']}" . $proy($r) . '.'
                : "Por este medio solicito un anticipo de viáticos de " . lps($r['viaticos_anticipados']) . " para la comisión a {$r['destino']}, "
                  . $rango($r['fecha_salida'], $r['fecha_regreso']) . ", según la solicitud N° {$r['numero']}" . $proy($r) . '.',
            $r['proposito'] ? "Propósito: {$r['proposito']}" : '',
            (!$esCompra && $r['requiere_vehiculo']) ? 'Para la comisión se requiere vehículo' . ($r['vehiculo_desde'] ? ' ' . $rango($r['vehiculo_desde'], $r['vehiculo_hasta'] ?: $r['vehiculo_desde']) : '') . '.' : '',
            'El anticipo será liquidado con la documentación de soporte correspondiente. Agradeceré su revisión y autorización.',
        ]];
        break;

    case 'sg':
        $r = $fila("SELECT sg.*, " . SQL_BENEFICIARIO_GASTO . " AS persona, IF(sg.proveedor_id IS NULL, e.cargo, 'Consultor') AS persona_cargo,
            p.codigo AS proy_codigo, p.nombre AS proy_nombre, gv.numero AS gv_numero, gv.viaticos_anticipados, gv.tipo AS gv_tipo
            FROM solicitud_gastos sg " . joinBeneficiarioGasto('sg') . " LEFT JOIN proyectos p ON sg.proyecto_id = p.id
            LEFT JOIN gastos_viaje gv ON sg.viaje_id = gv.id WHERE sg.id = ?");
        if (!$r) break;
        $parrafos = $r['gv_numero']
            ? ["Por este medio presento la Liquidación de Gastos N° {$r['numero']} del anticipo N° {$r['gv_numero']}" . $proy($r)
               . ", por un total de gastos de " . lps($r['monto_total']) . " frente a un anticipo recibido de " . lps($r['viaticos_anticipados']) . '.',
               ($r['monto_total'] <= $r['viaticos_anticipados'] ? 'Saldo a reintegrar: ' : 'Diferencia a pagar: ') . lps(abs($r['monto_total'] - $r['viaticos_anticipados'])) . '.']
            : ["Por este medio presento la Solicitud de Gastos N° {$r['numero']}, de fecha " . fmtFecha($r['fecha']) . $proy($r)
               . ", por un monto de " . lps($r['monto_total']) . '.'];
        $parrafos[] = "Descripción: {$r['descripcion']}";
        $parrafos[] = 'Adjunto la documentación de soporte. Agradeceré su revisión y autorización.';
        $m = [$r['gv_numero'] ? 'Liquidación de Gastos' : 'Solicitud de Gastos', $r, $r['fecha'], $parrafos];
        break;

    case 'vac':
        $r = $fila("SELECT v.*, CONCAT(e.nombre,' ',e.apellidos) AS persona, e.cargo AS persona_cargo FROM vacaciones v JOIN empleados e ON v.empleado_id = e.id WHERE v.id = ?");
        if (!$r) break;
        $m = ['Solicitud de Vacaciones', $r, $r['fecha_solicitud'], [
            "Por este medio solicito {$r['dias']} día(s) de vacaciones" . ($r['tipo'] === 'anticipada' ? ' anticipadas' : '') . ', '
            . $rango($r['fecha_inicio'], $r['fecha_fin']) . ", según la solicitud N° {$r['numero']}.",
            $r['notas'] ? "Observaciones: {$r['notas']}" : '',
            'Dejaré mis funciones debidamente coordinadas durante mi ausencia. Agradeceré su aprobación.',
        ]];
        break;

    case 'per':
        $r = $fila("SELECT p.*, CONCAT(e.nombre,' ',e.apellidos) AS persona, e.cargo AS persona_cargo FROM permisos p JOIN empleados e ON p.empleado_id = e.id WHERE p.id = ?");
        if (!$r) break;
        $m = ['Permiso', $r, $r['fecha_solicitud'], [
            "Por este medio solicito permiso " . ($r['con_goce'] ? 'con' : 'sin') . " goce de sueldo por " . ($TIPOS_PER_MEMO[$r['tipo']] ?? $r['tipo'])
            . ", por {$r['dias']} día(s), " . $rango($r['fecha_inicio'], $r['fecha_fin']) . ", según la solicitud N° {$r['numero']}.",
            $r['motivo'] ? "Motivo: {$r['motivo']}" : '',
            'Agradeceré su aprobación.',
        ]];
        break;

    case 'pl':
        $r = $fila("SELECT pp.*, (SELECT COUNT(*) FROM planilla_detalle d WHERE d.periodo_id = pp.id) AS n_emp FROM planilla_periodos pp WHERE pp.id = ?");
        if (!$r) break;
        $r['numero'] = $r['numero'] ?: nombreMes((int)$r['mes']) . ' ' . $r['anio'];
        $m = [esPlanillaMensual($r) ? 'Planilla Mensual' : 'Planilla Quincenal', $r, $r['fecha_fin'], [
            "Por este medio remito la planilla de sueldos N° {$r['numero']}, correspondiente a " . nombrePeriodoPlanilla($r) . ' de ' . nombreMes((int)$r['mes']) . " {$r['anio']} ("
            . $rango($r['fecha_inicio'], $r['fecha_fin']) . "), de {$r['n_emp']} empleado(s).",
            'Total devengado: ' . lps($r['total_bruto']) . '; deducciones: ' . lps($r['total_deducciones']) . '; total neto a pagar: ' . lps($r['total_neto'])
                . ($r['fecha_pago'] ? ', con fecha de pago ' . fmtFecha($r['fecha_pago']) : '') . '.',
            'Agradeceré su revisión y autorización para proceder con el pago.',
        ]];
        break;

    case 'pa':
        $r = $fila("SELECT pa.*, p.codigo AS proy_codigo, p.nombre AS proy_nombre,
            (SELECT COUNT(DISTINCT d.empleado_id) FROM planilla_asignacion_detalle d WHERE d.asignacion_id = pa.id) AS n_emp
            FROM planilla_asignacion pa LEFT JOIN proyectos p ON pa.proyecto_id = p.id WHERE pa.id = ?");
        if (!$r) break;
        $m = ['Planilla de Asignación', $r, date('Y-m-d', mktime(0, 0, 0, (int)$r['mes'], 1, (int)$r['anio'])), [
            "Por este medio remito la Planilla de Asignación N° {$r['numero']}, de " . nombreMes((int)$r['mes']) . " {$r['anio']}"
            . ($r['descripcion'] ? " ({$r['descripcion']})" : '') . $proy($r) . ", de {$r['n_emp']} empleado(s), por un total de " . lps($r['total']) . '.',
            'Agradeceré su revisión y autorización para proceder con el pago.',
        ]];
        break;

    case 'pb':
        $r = $fila("SELECT pb.*, (SELECT COUNT(*) FROM planilla_beneficios_detalle d WHERE d.beneficio_id = pb.id) AS n_emp FROM planilla_beneficios pb WHERE pb.id = ?");
        if (!$r) break;
        $benef = $r['tipo'] === 'decimo_tercero' ? 'Décimo Tercer Mes' : 'Décimo Cuarto Mes';
        $m = ["Planilla de Beneficios — $benef", $r, $r['fecha_pago'] ?: date('Y-m-d'), [
            "Por este medio remito la Planilla de Beneficios N° {$r['numero']}, correspondiente al $benef {$r['anio']}, de {$r['n_emp']} empleado(s).",
            'Total bruto: ' . lps($r['total_bruto']) . '; deducciones: ' . lps($r['total_deducciones']) . '; total neto a pagar: ' . lps($r['total_neto'])
                . ($r['fecha_pago'] ? ', con fecha de pago ' . fmtFecha($r['fecha_pago']) : '') . '.',
            'Agradeceré su revisión y autorización para proceder con el pago.',
        ]];
        break;

    case 'liq':
        $r = $fila("SELECT l.*, CONCAT(e.nombre,' ',e.apellidos) AS emp_nombre, e.cargo AS emp_cargo FROM liquidaciones l JOIN empleados e ON l.empleado_id = e.id WHERE l.id = ?");
        if (!$r) break;
        $m = ['Liquidación de Personal', $r, $r['fecha_salida'], [
            "Por este medio remito la Liquidación de Personal N° {$r['numero']} de {$r['emp_nombre']}" . ($r['emp_cargo'] ? ", {$r['emp_cargo']}" : '')
            . ", por " . ($MOTIVOS_LIQ_MEMO[$r['motivo']] ?? $r['motivo']) . ", con fecha de salida " . fmtFecha($r['fecha_salida']) . '.',
            'El total de prestaciones y derechos a pagar asciende a ' . lps($r['total']) . '.',
            $r['notas'] ? "Observaciones: {$r['notas']}" : '',
            'Agradeceré su revisión y autorización para proceder con el pago.',
        ]];
        break;
}
if (!$m) die('Documento no encontrado.');
[$docTipo, $r, $fechaDoc, $parrafos] = $m;

// ── Firmas del proceso: DE = quien elaboró / solicitó; PARA = quien autoriza ──
$moduloProc = '';
foreach (PROCESOS as $mod => $p) if (($p['docs'][0] ?? '') === $tipo) { $moduloProc = $mod; break; }
$fConf  = loadFirmantes($pdo, $tipo);
$fFlujo = $moduloProc ? firmasFlujo($pdo, $fConf, $moduloProc, $id) : $fConf;
$cargoDe = function (string $nombre) use ($pdo): string {
    $s = $pdo->prepare("SELECT cargo FROM empleados WHERE CONCAT(nombre,' ',apellidos) = ? AND cargo <> '' LIMIT 1");
    $s->execute([$nombre]);
    return (string)$s->fetchColumn();
};
$deNombre = trim((string)($r['persona'] ?? '')) ?: trim((string)($fFlujo[0]['emp_nombre'] ?? '')) ?: $org;
$deCargo  = trim((string)($r['persona_cargo'] ?? '')) ?: ($deNombre !== $org ? $cargoDe($deNombre) : '');
$paraNombre = '';
foreach ([$fFlujo, $fConf] as $lista) {     // el autorizador real del flujo o, si aún no autoriza, el configurado
    foreach (array_reverse($lista) as $i => $f) {
        $n = trim((string)($f['emp_nombre'] ?? ''));
        if ($n !== '' && $n !== $deNombre && (int)($f['posicion'] ?? 2) > 1) { $paraNombre = $n; break 2; }
    }
}
$paraTexto = $paraNombre ? $paraNombre . (($c = $cargoDe($paraNombre)) ? "\n$c" : '') : 'Dirección Ejecutiva';

// ── Textos por omisión, o los editados en pantalla (POST desde "Descargar PDF") ──
$mesesMemo = ['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
$hoy = new DateTime();
$memoDef = [
    'fecha'  => ($orgDir ?: 'Tegucigalpa, Honduras') . ', ' . $hoy->format('j') . ' de ' . $mesesMemo[(int)$hoy->format('n') - 1] . ' de ' . $hoy->format('Y'),
    'para'   => $paraTexto,
    'de'     => $deNombre . ($deCargo ? "\n$deCargo" : ''),
    'asunto' => "$docTipo N° {$r['numero']}",
    'cuerpo' => implode("\n\n", array_filter($parrafos, fn($p) => trim($p) !== '')),
];
$memo = [];
foreach ($memoDef as $k => $v) {
    $enviado = $_POST["memo_$k"] ?? null;
    $memo[$k] = is_string($enviado) && trim($enviado) !== '' ? mb_substr(str_replace("\r", '', trim($enviado)), 0, 8000) : $v;
}
$deLineas = explode("\n", $memo['de']);

$doc    = ['proyecto_id' => $r['proyecto_id'] ?? null, 'estado' => ''];
$title  = 'MEMORÁNDUM';
$docNum = $r['numero'];
$idExtra = ['Referencia', $docTipo];
$esMemoProceso = true;   // _inicio.php: barra con "Descargar PDF" que envía el texto editado

require __DIR__ . '/_inicio.php';
require __DIR__ . '/_pagina_inicio.php';
$e = fn(string $t) => nl2br(htmlspecialchars($t));
?>

  <div class="no-print memo-aviso">✎ Haga clic sobre la fecha, PARA, DE, ASUNTO o el texto para modificarlos antes de imprimir o descargar.</div>

  <div class="letter-body">
    <div class="letter-date memo-edit" contenteditable="true" data-campo="fecha"><?= $e($memo['fecha']) ?></div>

    <table style="width:100%;border-collapse:collapse;margin-bottom:18px;font-size:9.5pt">
      <tr>
        <td style="font-weight:800;width:80px;padding:4px 12px 4px 0;vertical-align:top;color:#0D3F6A;letter-spacing:.04em">PARA:</td>
        <td style="padding:4px 0;vertical-align:top" class="memo-edit" contenteditable="true" data-campo="para"><?= $e($memo['para']) ?></td>
      </tr>
      <tr>
        <td style="font-weight:800;padding:4px 12px 4px 0;vertical-align:top;color:#0D3F6A;letter-spacing:.04em">DE:</td>
        <td style="padding:4px 0;vertical-align:top" class="memo-edit" contenteditable="true" data-campo="de"><?= $e($memo['de']) ?></td>
      </tr>
      <tr>
        <td style="font-weight:800;padding:4px 12px 4px 0;vertical-align:top;color:#0D3F6A;letter-spacing:.04em">ASUNTO:</td>
        <td style="padding:4px 0;vertical-align:top;font-weight:700" class="memo-edit" contenteditable="true" data-campo="asunto"><?= $e($memo['asunto']) ?></td>
      </tr>
    </table>

    <hr class="letter-separator">

    <div class="memo-edit" contenteditable="true" data-campo="cuerpo">
      <?php foreach (preg_split('/\n\s*\n/', $memo['cuerpo']) as $p): if (trim($p) === '') continue; ?>
      <p class="letter-p"><?= $e(trim($p)) ?></p>
      <?php endforeach; ?>
    </div>

    <p class="letter-close" style="margin-top:20px">Atentamente,</p>
  </div>

  <?= sigBlock([['etiqueta' => trim($deLineas[1] ?? '') ?: 'Remitente', 'emp_nombre' => trim($deLineas[0])]], 'cols-1') ?>

<?php require __DIR__ . '/_pagina_fin.php'; ?>
<script>
// Texto editado → campos del formulario de "Descargar PDF" (los párrafos del cuerpo, separados por una línea en blanco)
document.getElementById('memo-form').addEventListener('submit', function () {
  document.querySelectorAll('[data-campo]').forEach(function (el) {
    var campo = el.dataset.campo, texto;
    if (campo === 'cuerpo') {
      var ps = el.querySelectorAll('p');
      texto = ps.length ? Array.prototype.map.call(ps, function (p) { return p.innerText.trim(); }).filter(Boolean).join('\n\n') : el.innerText;
    } else texto = el.innerText;
    this.elements['memo_' + campo].value = texto.trim();
  }, this);
});
// La firma sigue al DE editado: primera línea el nombre, segunda el cargo
document.querySelector('[data-campo="de"]').addEventListener('input', function () {
  var l = this.innerText.split('\n').map(function (s) { return s.trim(); });
  document.querySelector('.signatures .sig-name').textContent = l[0] || 'Remitente';
  document.querySelector('.signatures .sig-role').textContent = l[1] || 'Remitente';
});
</script>
<?php require __DIR__ . '/_fin.php';
