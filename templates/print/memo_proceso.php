<?php
// ── Memorándum de un proceso ────────────────────────────────────
// print.php?tipo=<documento principal del proceso>&id=N&memo=1 (ver MEMO_PROCESO en print.php).
// Memorándum que remite el documento, con la estructura del formato del donante (Memorando de
// solicitud de viáticos): PARA (quien autoriza), DE (quien lo elaboró o solicitó), FECHA, ASUNTO, saludo,
// el contenido y "Atentamente". El anticipo de viáticos lleva el cuadro de la gira (salida, destino,
// fechas, proyecto, motivo) y la tabla Tipo de viático · Asignación diaria · Cantidad · Total; los
// demás procesos, párrafos con los datos del documento. En pantalla todo se edita antes de imprimir;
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

// Por documento: $m = [tipo legible, fila del documento, fecha del documento, cuerpo (párrafos)].
// El anticipo de viáticos llena además $viaticos (cuadro de datos) y $filasViaticos (tabla de montos).
$m = $viaticos = $asuntoMemo = $objetivoMemo = null; $filasViaticos = [];   // $objetivoMemo: fila OBJETIVO bajo el asunto
$saludoMemo = 'Reciba un cordial y respetuoso saludo.';   // '' = sin saludo (memorándum de liquidación de viáticos)
switch ($tipo) {
    case 'sc':
        $r = $fila("SELECT sc.*, " . SQL_SOLICITANTE_COMPRA . " AS persona, IF(sc.proveedor_id IS NULL, e.cargo, 'Consultor') AS persona_cargo, p.codigo AS proy_codigo, p.nombre AS proy_nombre,
            (SELECT SUM(COALESCE(d.cantidad,1) * COALESCE(d.precio_estimado,0)) FROM solicitud_compra_detalle d WHERE d.solicitud_id = sc.id) AS total_det
            FROM solicitud_compra sc " . joinSolicitanteCompra('sc') . " LEFT JOIN proyectos p ON sc.proyecto_id = p.id WHERE sc.id = ?");
        if (!$r) break;
        // ── Memorándum de solicitud de compra (formato del donante): asunto "Solicitud de compra",
        //    objetivo, sin saludo; el bien o servicio con sus cantidades, las fechas en que se requiere
        //    y de entrega (el sistema no las guarda: líneas para completar), el monto tentativo y el proyecto ──
        $monto = (float)($r['total_det'] ?: $r['presupuesto_estimado']);
        $s = $pdo->prepare("SELECT descripcion, unidad, cantidad, precio_estimado FROM solicitud_compra_detalle WHERE solicitud_id = ? ORDER BY id");
        $s->execute([$id]);
        $cant = fn($c) => rtrim(rtrim(number_format((float)($c ?? 1), 2, '.', ','), '0'), '.');
        $lineas = array_map(fn($d) => '• ' . $cant($d['cantidad']) . ($d['unidad'] ? " {$d['unidad']}" : '') . " — {$d['descripcion']}"
            . ((float)$d['precio_estimado'] > 0 ? ' (precio estimado ' . lps((float)$d['precio_estimado']) . ')' : ''), $s->fetchAll());
        $asuntoMemo   = 'Solicitud de compra';
        $objetivoMemo = trim((string)$r['justificacion']) ?: 'Especificar y justificar la solicitud de compra';   // la Justificación de la SC
        $saludoMemo   = '';
        $m = ['Solicitud de Compra', $r, $r['fecha'], [
            "Por este medio solicito la adquisición de {$r['descripcion']}" . ($lineas ? ', de acuerdo con el siguiente detalle:' : '.'),
            implode("\n", $lineas),
            'Se requiere para el ____/____/________, con fecha prevista de entrega el ____/____/________'
                . ($r['urgencia'] !== 'normal' ? ' (solicitud ' . str_replace('_', ' ', $r['urgencia']) . ')' : '') . '. '
                . ($monto > 0 ? 'El monto tentativo presupuestado es de ' . lps($monto) . ' (' . mb_strtolower(montoEnLetras($monto)) . ').' : ''),
            ($r['proy_codigo'] ? "La adquisición se realizará en el marco del proyecto {$r['proy_codigo']}" . ($r['proy_nombre'] ? " ({$r['proy_nombre']})" : '')
                : 'La adquisición se realizará') . ', de conformidad con las necesidades y actividades previstas para su ejecución.',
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
        if ($r['tipo'] === 'compra') {
            $m = ['Solicitud de Anticipo para Compra', $r, $r['fecha_salida'], [
                "Por este medio solicito un anticipo de " . lps($r['viaticos_anticipados']) . " para compra ({$r['destino']}), según la solicitud N° {$r['numero']}" . $proy($r) . '.',
                $r['proposito'] ? "Justificación: {$r['proposito']}" : '',
                'El anticipo será liquidado con la documentación de soporte correspondiente. Agradeceré su revisión y autorización.',
            ]];
            break;
        }
        // ── Memorándum de solicitud de viáticos (formato del donante): cuadro de datos de la gira y
        //    tabla Tipo de viático · Asignación diaria · Cantidad · Total ──
        $desglose = desgloseViaticos($pdo, $r);   // _funciones.php (el mismo de la solicitud de viáticos)
        $filasViaticos = $desglose['filas'];
        $solicita = ['viáticos de personal'];
        if ($desglose['combustible']) $solicita[] = 'orden de combustible';
        if ($r['requiere_vehiculo']) $solicita[] = 'vehículo y conductor';
        $viaticos = [   // [clave del campo editable, etiqueta, valor por omisión]
            ['v_solicitados', 'Viáticos solicitados', mb_strtoupper(mb_substr($solicita[0], 0, 1)) . mb_substr(implode(', ', $solicita), 1)],
            ['v_salida_lugar', 'Lugar de salida', implode(', ', array_slice(array_map('trim', explode(',', $orgDir ?: 'Tegucigalpa, Honduras')), -2))],   // ciudad de la organización
            ['v_salida_fecha', 'Fecha de salida', fmtFecha($r['fecha_salida'])],
            ['v_destino', 'Lugar de destino', $r['destino']],
            ['v_retorno_fecha', 'Fecha de retorno', fmtFecha($r['fecha_regreso'])],
            ['v_proyecto', 'Proyecto', $r['proy_codigo'] ? $r['proy_codigo'] . ($r['proy_nombre'] ? " — {$r['proy_nombre']}" : '') : '—'],
            ['v_motivo', 'Motivo de gira', trim((string)$r['proposito'])
                . ($r['requiere_vehiculo'] && $r['vehiculo_descripcion'] ? "\nVehículo: {$r['vehiculo_descripcion']}" : '')],
        ];
        $m = ['Solicitud de Viáticos', $r, $r['fecha_salida'], []];
        break;

    case 'sg':
        $r = $fila("SELECT sg.*, " . SQL_BENEFICIARIO_GASTO . " AS persona, IF(sg.proveedor_id IS NULL, e.cargo, 'Consultor') AS persona_cargo,
            p.codigo AS proy_codigo, p.nombre AS proy_nombre, gv.numero AS gv_numero, gv.viaticos_anticipados, gv.tipo AS gv_tipo,
            gv.destino AS gv_destino, gv.fecha_salida AS gv_salida, gv.fecha_regreso AS gv_regreso, DATE(gv.created_at) AS gv_creado
            FROM solicitud_gastos sg " . joinBeneficiarioGasto('sg') . " LEFT JOIN proyectos p ON sg.proyecto_id = p.id
            LEFT JOIN gastos_viaje gv ON sg.viaje_id = gv.id WHERE sg.id = ?");
        if (!$r) break;
        if ($r['gv_numero'] && $r['gv_tipo'] !== 'compra') {
            // ── Memorándum de liquidación de viáticos (formato del donante): entrega la liquidación
            //    en referencia al memorándum de solicitud del anticipo; sin saludo ni cuadro ──
            $fLarga = fn(string $f) => (int)date('j', strtotime($f)) . ' de ' . mb_strtolower(nombreMes((int)date('n', strtotime($f)))) . ' de ' . date('Y', strtotime($f));
            $s1 = strtotime($r['gv_salida']); $s2 = strtotime($r['gv_regreso']);
            $gira = $r['gv_salida'] === $r['gv_regreso'] ? 'el ' . $fLarga($r['gv_salida'])
                : (date('Y-m', $s1) === date('Y-m', $s2) ? 'del ' . (int)date('j', $s1) . ' al ' . $fLarga($r['gv_regreso'])
                : 'del ' . (date('Y', $s1) === date('Y', $s2) ? (int)date('j', $s1) . ' de ' . mb_strtolower(nombreMes((int)date('n', $s1))) : $fLarga($r['gv_salida']))
                  . ' al ' . $fLarga($r['gv_regreso']));
            $asuntoMemo = 'Entrega de liquidación de viáticos';
            $saludoMemo = '';
            $m = ['Liquidación de Viáticos', $r, $r['fecha'], [
                "En referencia al memorándum {$r['gv_numero']} de fecha " . $fLarga($r['gv_creado'] ?: $r['gv_salida'])
                . ", mediante el cual se solicitó la asignación de viáticos correspondientes a la gira realizada en {$r['gv_destino']} $gira"
                . ", para presentar informe correspondiente de la liquidación de {$r['persona']}.",
                'Se adjunta la liquidación de viáticos, factura original e informe de liquidación.',
            ]];
            break;
        }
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
// PARA = superior inmediato del solicitante en el organigrama (roles.depende_de): la primera persona
// activa del puesto del que depende el suyo, subiendo si ese puesto no tiene a nadie. El puesto del
// solicitante es el de su usuario; sin empleado solicitante (OC, OP, planillas…), el de quien creó el proceso.
$paraTexto = '';
$empSolicitante = (int)($r['solicitante_id'] ?? $r['empleado_id'] ?? 0);
$rolSolicitante = null;
if ($empSolicitante) {
    $s = $pdo->prepare("SELECT rol FROM usuarios WHERE empleado_id = ? LIMIT 1");
    $s->execute([$empSolicitante]);
    $rolSolicitante = $s->fetchColumn() ?: null;
} elseif (!empty($r['proveedor_id']) && in_array($tipo, ['sc', 'sg', 'gv'], true)) {   // a nombre de un consultor: el puesto de su usuario
    $s = $pdo->prepare("SELECT rol FROM usuarios WHERE proveedor_id = ? LIMIT 1");
    $s->execute([(int)$r['proveedor_id']]);
    $rolSolicitante = $s->fetchColumn() ?: ($moduloProc ? rolCreador($pdo, PROCESOS[$moduloProc]['tabla'], $id) : null);
} elseif ($moduloProc) {
    $rolSolicitante = rolCreador($pdo, PROCESOS[$moduloProc]['tabla'], $id);
}
if ($rolSolicitante) {
    $roles = roles();
    $s = $pdo->prepare("SELECT CONCAT(e.nombre,' ',e.apellidos) AS nombre, e.cargo FROM usuarios u JOIN empleados e ON e.id = u.empleado_id
                        WHERE u.rol = ? AND u.activo = 1 AND e.activo = 1 AND e.id <> ? ORDER BY u.id LIMIT 1");
    for ($p = $roles[$rolSolicitante]['depende_de'] ?? null, $n = 0; $p !== null && $n < 50; $p = $roles[$p]['depende_de'] ?? null, $n++) {
        if (!empty($roles[$p]['solo_propios'])) continue;
        $s->execute([$p, $empSolicitante]);
        if ($sup = $s->fetch()) {
            $paraTexto = $sup['nombre'] . "\n" . (trim((string)$sup['cargo']) ?: $roles[$p]['nombre']);
            break;
        }
    }
}
// Sin superior en el organigrama: el autorizador del flujo o, si aún no autoriza, el configurado
$paraNombre = '';
if ($paraTexto === '') foreach ([$fFlujo, $fConf] as $lista) {     // el autorizador real del flujo o, si aún no autoriza, el configurado
    foreach (array_reverse($lista) as $i => $f) {
        $n = trim((string)($f['emp_nombre'] ?? ''));
        if ($n !== '' && $n !== $deNombre && (int)($f['posicion'] ?? 2) > 1) { $paraNombre = $n; break 2; }
    }
}
if ($paraTexto === '') $paraTexto = $paraNombre ? $paraNombre . (($c = $cargoDe($paraNombre)) ? "\n$c" : '') : 'Dirección Ejecutiva';

// ── Textos por omisión, o los editados en pantalla (POST desde "Descargar PDF") ──
$mesesMemo = ['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
// FECHA: la de la solicitud; los documentos que no la guardan (viáticos, planillas, liquidación), la de su registro
$fechaMemo = new DateTime($r['fecha'] ?? $r['fecha_solicitud'] ?? $r['created_at'] ?? 'now');
// Estructura del formato del donante en todos los procesos: PARA / DE / FECHA / ASUNTO, saludo,
// contenido (cuadro de datos y montos en viáticos; párrafos en los demás) y "Atentamente".
$memoDef = [
    'para'   => $paraTexto,
    'de'     => $deNombre . ($deCargo ? "\n$deCargo" : ''),
    'fecha'  => $fechaMemo->format('j') . ' de ' . $mesesMemo[(int)$fechaMemo->format('n') - 1] . ' de ' . $fechaMemo->format('Y'),
    'asunto' => $asuntoMemo ?? ($viaticos ? "Solicitud de viáticos — gira a {$r['destino']}" : "$docTipo N° {$r['numero']}"),
    'saludo' => $saludoMemo,
    'cuerpo' => implode("\n\n", array_filter($parrafos, fn($p) => trim($p) !== '')),
];
if ($objetivoMemo !== null) $memoDef['objetivo'] = $objetivoMemo;
foreach ($viaticos ?? [] as [$clave, , $valor]) $memoDef[$clave] = $valor;
$memo = [];
foreach ($memoDef as $k => $v) {
    $enviado = $_POST["memo_$k"] ?? null;
    $memo[$k] = is_string($enviado) && trim($enviado) !== '' ? mb_substr(str_replace("\r", '', trim($enviado)), 0, 8000) : $v;
}

$doc    = ['proyecto_id' => $r['proyecto_id'] ?? null, 'estado' => ''];
$title  = 'MEMORÁNDUM DE ' . mb_strtoupper($docTipo);
$docNum = $r['numero'];
$idExtra = ['Fecha del documento', fmtFecha((string)$fechaDoc)];
$esMemoProceso = true;   // _inicio.php: barra con "Descargar PDF" que envía el texto editado

require __DIR__ . '/_inicio.php';
require __DIR__ . '/_pagina_inicio.php';
$e  = fn(string $t) => nl2br(htmlspecialchars($t));
$ed = fn(string $campo, string $extra = '') => "class=\"memo-edit\" contenteditable=\"true\" data-campo=\"$campo\"$extra";
$lbl = 'font-weight:800;width:92px;padding:4px 12px 4px 0;vertical-align:top;color:#0D3F6A;letter-spacing:.04em';
?>

  <div class="no-print memo-aviso">✎ Haga clic sobre cualquier texto del memorándum (PARA, DE, fecha, asunto, datos…) para modificarlo antes de imprimir o descargar.</div>

  <div class="letter-body">
    <table style="width:100%;border-collapse:collapse;margin-bottom:6px;font-size:9.5pt">
      <?php foreach (['para' => 'PARA:', 'de' => 'DE:', 'fecha' => 'FECHA:', 'asunto' => 'ASUNTO:'] + (isset($memo['objetivo']) ? ['objetivo' => 'OBJETIVO:'] : []) as $campo => $rotulo): ?>
      <tr>
        <td style="<?= $lbl ?>"><?= $rotulo ?></td>
        <td style="padding:4px 0;vertical-align:top<?= $campo === 'asunto' ? ';font-weight:700' : '' ?>" <?= $ed($campo) ?>><?= $e($memo[$campo]) ?></td>
      </tr>
      <?php endforeach; ?>
    </table>

    <hr class="letter-separator">

    <?php if ($memo['saludo'] !== ''): ?>
    <div class="memo-saludo" <?= $ed('saludo') ?>><?= $e($memo['saludo']) ?></div>
    <?php endif; ?>

    <?php if ($viaticos): ?>
    <div class="memo-cuadro">
      <table class="memo-datos">
        <?php foreach ($viaticos as [$clave, $rotulo]): ?>
        <tr>
          <td class="memo-lbl"><?= htmlspecialchars($rotulo) ?></td>
          <td <?= $ed($clave) ?>><?= $e($memo[$clave]) ?></td>
        </tr>
        <?php endforeach; ?>
      </table>
      <div class="section-head">Monto solicitado de viáticos</div>
      <table class="items">
        <thead><tr><th>Tipo de viático</th><th class="r">Asignación diaria</th><th style="text-align:center">Cantidad</th><th class="r">Total</th></tr></thead>
        <tbody>
          <?php $totV = 0; foreach ($filasViaticos as [$tv, $diaria, , $cant, $monto]): $totV += $monto; ?>
          <tr>
            <td><?= htmlspecialchars($tv) ?></td>
            <td class="r"><?= $diaria === null ? '—' : lps($diaria) ?></td>
            <td class="c"><?= htmlspecialchars($cant) ?></td>
            <td class="r"><?= lps($monto) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot><tr><td colspan="3" style="text-align:right;padding-right:12px">Total de viáticos solicitados</td><td class="r"><?= lps($totV) ?></td></tr></tfoot>
      </table>
    </div>
    <?php endif; ?>

    <?php if ($memo['cuerpo'] !== '' || !$viaticos): ?>
    <div <?= $ed('cuerpo') ?>>
      <?php foreach (preg_split('/\n\s*\n/', $memo['cuerpo']) as $p): if (trim($p) === '') continue; ?>
      <p class="letter-p"><?= $e(trim($p)) ?></p>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <p class="letter-close" style="margin-top:20px">Atentamente,</p>
  </div>

  <!-- Sin firma al pie: el memorándum se firma arriba, junto al DE -->

<?php require __DIR__ . '/_pagina_fin.php'; ?>
<script>
// Texto editado → campos memo_* del formulario de "Descargar PDF" (los párrafos del cuerpo, separados por una línea en blanco)
document.getElementById('memo-form').addEventListener('submit', function () {
  var form = this;
  form.querySelectorAll('input[name^="memo_"]').forEach(function (i) { i.remove(); });
  document.querySelectorAll('[data-campo]').forEach(function (el) {
    var campo = el.dataset.campo, texto;
    if (campo === 'cuerpo') {
      var ps = el.querySelectorAll('p');
      texto = ps.length ? Array.prototype.map.call(ps, function (p) { return p.innerText.trim(); }).filter(Boolean).join('\n\n') : el.innerText;
    } else texto = el.innerText;
    var input = document.createElement('input');
    input.type = 'hidden'; input.name = 'memo_' + campo; input.value = texto.trim();
    form.appendChild(input);
  });
});
</script>
<?php require __DIR__ . '/_fin.php';
