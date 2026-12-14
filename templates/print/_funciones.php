<?php
// Funciones de las plantillas de impresión (firmas, distribución por proyecto)

// ── Cambios escritos en pantalla en los documentos editables ─────────
// memo_proceso.php (memo_*), cp.php (cp_*), co.php (co_*), ccv.php (ccv_*): lo que el usuario cambia
// se guarda solo (_fin.php → print.php, _action=guardar_impreso) como JSON {campo: texto} en
// impresos_editados, uno por documento (tipo, id y variante: el memorándum aparte). Solo van los
// campos que el usuario tocó: los demás siguen saliendo de los datos del proceso. Al abrir el
// documento, print.php los pasa a la plantilla como si los hubiera enviado "Descargar PDF".
const IMPRESO_MAX_BYTES = 512 * 1024;
const IMPRESO_MAX_CAMPOS = 400;

/** Variante del documento: el memorándum (?memo=1) se guarda aparte del documento. */
function varianteImpreso(): string {
    return ($_GET['memo'] ?? '') === '1' ? 'memo' : '';
}

/** Campos guardados del documento ([campo => texto]), o [] (también si la tabla aún no existe). */
function impresoGuardado(PDO $pdo, string $tipo, int $id): array {
    try {
        $s = $pdo->prepare("SELECT datos FROM impresos_editados WHERE tipo = ? AND registro_id = ? AND variante = ?");
        $s->execute([$tipo, $id, varianteImpreso()]);
        $d = json_decode((string)$s->fetchColumn(), true);
        return is_array($d) ? array_filter($d, 'is_string') : [];
    } catch (PDOException $e) {
        return [];   // falta actualizar_bd.php: el documento se abre sin lo guardado
    }
}

/** Guarda los campos del documento (JSON del navegador). null si se guardó; si no, el motivo. */
function guardarImpreso(PDO $pdo, string $tipo, int $id, string $json): ?string {
    if (strlen($json) > IMPRESO_MAX_BYTES) return 'Los cambios son demasiado grandes para guardarse.';
    $d = json_decode($json, true);
    if (!is_array($d) || count($d) > IMPRESO_MAX_CAMPOS) return 'Cambios no válidos.';
    $campos = [];
    foreach ($d as $k => $v) {
        if (!is_string($k) || !preg_match('/^(memo|cp|co|ccv)_[A-Za-z0-9_]{1,60}$/', $k) || !is_string($v)) continue;
        $campos[$k] = mb_substr(str_replace("\r", '', $v), 0, 8000);
    }
    $pdo->prepare("INSERT INTO impresos_editados (tipo, registro_id, variante, datos, usuario_id) VALUES (?,?,?,?,?)
                   ON DUPLICATE KEY UPDATE datos = VALUES(datos), usuario_id = VALUES(usuario_id)")
        ->execute([$tipo, $id, varianteImpreso(), json_encode($campos, JSON_UNESCAPED_UNICODE), $_SESSION['usuario_id'] ?? null]);
    return null;
}

/** Quita lo guardado: el documento vuelve a salir con los datos del proceso. */
function descartarImpreso(PDO $pdo, string $tipo, int $id): void {
    $pdo->prepare("DELETE FROM impresos_editados WHERE tipo = ? AND registro_id = ? AND variante = ?")->execute([$tipo, $id, varianteImpreso()]);
}

// Firma #1 de anticipos y liquidaciones guardada en el documento (firmante1_id); las firmas
// Revisado / Autorizado las pone firmasFlujo con las personas reales del flujo
function firmante1Documento(PDO $pdo, array $fBase, int $firmante1Id): array {
    $s = $pdo->prepare("SELECT CONCAT(nombre,' ',apellidos) FROM empleados WHERE id=?");
    $s->execute([$firmante1Id]);
    if ($nombre = $s->fetchColumn()) {
        $fBase[0] = ($fBase[0] ?? ['posicion' => 1, 'etiqueta' => 'Solicitado por']);
        $fBase[0]['emp_nombre'] = $nombre;
    }
    return $fBase;
}

// Firmas configuradas de un documento (tabla firmantes; ya no se editan desde el sistema)
function loadFirmantes(PDO $pdo, string $doc): array {
    $s = $pdo->prepare("SELECT f.posicion, f.etiqueta,
        CONCAT(e.nombre,' ',e.apellidos) AS emp_nombre, e.cargo AS emp_cargo
        FROM firmantes f
        LEFT JOIN empleados e ON f.empleado_id = e.id
        WHERE f.documento = ? ORDER BY f.posicion");
    $s->execute([$doc]); return $s->fetchAll();
}
/**
 * Firmas de un proceso que se sumó al flujo después de estar en uso (planillas): con pasos del flujo
 * o aún pendiente, las personas reales (firmasFlujo); aprobado antes del flujo, los firmantes
 * configurados de siempre, para no dejar en blanco quién lo revisó y autorizó.
 */
function firmasProceso(PDO $pdo, string $doc, string $modulo, int $id, string $estado): array {
    $base = loadFirmantes($pdo, $doc);
    if (!pasosFlujoDados($pdo, PROCESOS[$modulo]['tabla'], $id) && !in_array($estado, PROCESOS[$modulo]['abiertos'], true)) return $base;
    return firmasFlujo($pdo, $base, $modulo, $id);
}

/**
 * Desglose de viáticos (formatos del donante: memorándum, solicitud y liquidación de viáticos).
 * Alimentación por día y hospedaje por noche; las demás líneas, cada una aparte. El sistema no
 * guarda el tipo de cada línea: se reconoce por su descripción o su cuenta contable.
 *   $gv            el anticipo de viaje (fechas de salida y regreso, monto de alimentación)
 *   $liquidacionId con él, los gastos efectuados de esa liquidación (solicitud_gastos_detalle);
 *                  sin él, lo pedido en el anticipo (la alimentación es su monto de alimentación)
 * Devuelve ['filas' => [[tipo, asignación diaria|null, días|null, cantidad legible, total]],
 *           'conceptos' => [concepto => monto], 'total', 'dias', 'desde', 'hasta_hosp' (última noche),
 *           'combustible', 'peajes' (alguna línea de ese tipo)].
 */
function desgloseViaticos(PDO $pdo, array $gv, ?int $liquidacionId = null): array {
    $s = $liquidacionId
        ? $pdo->prepare("SELECT d.descripcion, d.monto, cc.nombre AS cuenta FROM solicitud_gastos_detalle d
            LEFT JOIN cuentas_contables cc ON d.cuenta_id = cc.id WHERE d.solicitud_id = ? ORDER BY d.fecha, d.id")
        : $pdo->prepare("SELECT d.descripcion, d.monto, cc.nombre AS cuenta FROM gastos_viaje_detalle d
            LEFT JOIN cuentas_contables cc ON d.cuenta_id = cc.id WHERE d.viaje_id = ? ORDER BY d.id");
    $s->execute([$liquidacionId ?: $gv['id']]);
    $dias   = max(1, diasIncluidos($gv['fecha_salida'], $gv['fecha_regreso']));
    $noches = max(1, $dias - 1);
    $alim = $hosp = 0.0; $otros = []; $combustible = $peajes = false;
    foreach ($s->fetchAll() as $d) {
        $txt = mb_strtolower($d['descripcion'] . ' ' . $d['cuenta']);
        if (preg_match('/hosped|hotel|alojam/u', $txt)) $hosp += (float)$d['monto'];
        elseif (preg_match('/aliment|comida|desayuno|almuerzo|cena/u', $txt)) $alim += (float)$d['monto'];
        else {
            $concepto = trim((string)$d['descripcion']) ?: ($d['cuenta'] ?: 'Otros gastos');
            $otros[$concepto] = ($otros[$concepto] ?? 0) + (float)$d['monto'];
            if (preg_match('/combustible|gasolina|di[eé]sel/u', $txt)) $combustible = true;
            if (preg_match('/peaje/u', $txt)) $peajes = true;
        }
    }
    if (!$liquidacionId && (float)($gv['monto_alimentacion'] ?? 0) > 0) $alim = (float)$gv['monto_alimentacion'];
    $filas = [
        ['Alimentación', $alim > 0 ? $alim / $dias : 0, $dias, $dias . ' día' . ($dias > 1 ? 's' : ''), $alim],
        ['Hospedaje', $hosp > 0 ? $hosp / $noches : 0, $hosp > 0 ? $noches : null, $hosp > 0 ? $noches . ' noche' . ($noches > 1 ? 's' : '') : '—', $hosp],
    ];
    foreach ($otros as $desc => $monto) $filas[] = [$desc, null, null, '—', $monto];
    return ['filas' => $filas, 'conceptos' => ['Alimentación' => $alim, 'Hospedaje' => $hosp] + $otros,
            'total' => array_sum(array_column($filas, 4)), 'dias' => $dias,
            'desde' => $gv['fecha_salida'], 'hasta_hosp' => date('Y-m-d', strtotime($gv['fecha_salida'] . " +$noches days -1 day")),
            'combustible' => $combustible, 'peajes' => $peajes];
}

/**
 * Firmas de los formatos del donante de viáticos (solicitud gv y liquidación sg): el beneficiario,
 * quien revisó y quien autorizó en el flujo, cada uno con el cargo de su ficha de empleado. Sin cargo
 * registrado o con el paso pendiente, el cargo genérico del formato.
 *   $f    firmas del flujo (firmasFlujo)   $doc  el documento (emp_nombre, emp_cargo)
 */
function firmasFormatoViaticos(array $f, array $doc, bool $esConsultor, string $depto): array {
    $empCargo = $esConsultor ? '' : trim((string)($doc['emp_cargo'] ?? ''));
    $res = [['etiqueta' => ($esConsultor ? 'Nombre y firma del consultor · Consultor externo'
                                         : 'Nombre y firma del empleado · ' . ($empCargo ?: $depto)),
             'emp_nombre' => $doc['emp_nombre']]];
    foreach ([1 => 'Contabilidad', 2 => 'Administrador/Coordinador'] as $i => $cargoFormato) {
        $nombre = trim((string)($f[$i]['emp_nombre'] ?? ''));
        $cargo  = $nombre !== '' ? trim((string)($f[$i]['emp_cargo'] ?? '')) : '';
        $res[] = ['etiqueta' => 'Firma y sello · ' . ($cargo ?: $cargoFormato), 'emp_nombre' => $nombre ?: "\u{00A0}"];
    }
    return $res;
}

/**
 * Firmas del flujo con el formato de la orden de compra: "Paso · cargo", con el cargo de la ficha del
 * empleado que firmó; sin cargo registrado o con el paso pendiente, el cargo genérico del formato.
 *   $f      firmas del flujo (firmasFlujo)
 *   $pasos  [[paso, cargo del formato] × 3], p. ej. [['Elaborado por', 'Asistente administrativo'], …]
 */
function firmasConCargo(array $f, array $pasos): array {
    $res = [];
    foreach ($pasos as $i => [$paso, $cargoFormato]) {
        $nombre = trim((string)($f[$i]['emp_nombre'] ?? ''));
        $cargo  = $nombre !== '' ? trim((string)($f[$i]['emp_cargo'] ?? '')) : '';
        $res[] = ['etiqueta' => $paso . ' · ' . ($cargo ?: $cargoFormato), 'emp_nombre' => $nombre ?: "\u{00A0}"];   // sin nombre: espacio fijo, la línea a la misma altura
    }
    return $res;
}

/** Nombre de la organización bajo cada firma (después de sigBlock con firmasConCargo). */
function organizacionFirmas(string $org, int $n = 3): string {
    return "<div style=\"display:grid;grid-template-columns:repeat({$n},1fr);gap:20px;margin:2px 28px 0;text-align:center;font-size:7pt;font-weight:700;color:#0D3F6A\">"
         . str_repeat('<div>' . htmlspecialchars($org) . '</div>', $n) . '</div>';
}

function sigBlock(array $fs, string $cls = 'cols-3', string $sty = ''): string {
    if (empty($fs)) return '';
    $attr = $sty ? " style=\"{$sty}\"" : '';
    $html = "<div class=\"signatures {$cls}\"{$attr}>";
    foreach ($fs as $f) {
        $nm  = htmlspecialchars($f['emp_nombre'] ?: $f['etiqueta']);
        $rl  = htmlspecialchars($f['etiqueta']);
        $ext = !empty($f['ext']) ? ' sig-ext' : '';
        $html .= "<div class=\"sig-item{$ext}\"><div class=\"sig-line\"></div>"
               . "<div class=\"sig-name\">{$nm}</div>"
               . "<div class=\"sig-role\">{$rl}</div></div>";
    }
    return $html . '</div>';
}

// ── Recibos de planilla (plv, pav, pbv) con el formato del donante "Voucher o comprobante de pago" ──
/**
 * Datos comunes de los recibos de una planilla: la orden de pago que generó (número, forma de pago,
 * cheque, fecha de pago y cuenta contable), el lugar (la ciudad de la organización) y las firmas
 * Elaborado / Revisado / Autorizado del flujo con su cargo.
 */
function datosVoucherPlanilla(PDO $pdo, string $tabla, int $id, string $docFirmas, string $modulo, string $estado, string $orgDir): array {
    $s = $pdo->prepare("SELECT op.numero, op.forma_pago, op.numero_cheque, op.fecha_pago, cc.codigo AS cta_codigo, cc.nombre AS cta_nombre
        FROM ordenes_pago op LEFT JOIN cuentas_contables cc ON cc.id = op.cuenta_id
        WHERE op.origen_tabla = ? AND op.origen_id = ? AND op.estado <> 'anulada' AND op.reembolso = 0 ORDER BY op.id DESC LIMIT 1");
    $s->execute([$tabla, $id]);
    $op = $s->fetch() ?: null;
    $cheque = '';
    if ($op) $cheque = ($op['numero_cheque'] ? ($op['forma_pago'] === 'cheque' ? 'Cheque ' : '') . $op['numero_cheque']
                                            : ucfirst((string)$op['forma_pago'])) . ' · ' . $op['numero'];
    $f = firmasProceso($pdo, $docFirmas, $modulo, $id, $estado);
    $cargoDe = function (string $nombre) use ($pdo): string {
        if (trim($nombre) === '') return '';
        $s = $pdo->prepare("SELECT cargo FROM empleados WHERE CONCAT(nombre,' ',apellidos) = ? AND cargo <> '' LIMIT 1");
        $s->execute([trim($nombre)]);
        return (string)$s->fetchColumn();
    };
    $nom = fn(int $i) => trim((string)($f[$i]['emp_nombre'] ?? ''));
    // Cargo de la ficha del empleado que firmó (flujo o firmante configurado); sin él o con el paso
    // pendiente, el cargo genérico del formato
    $cargo = fn(int $i, string $formato) => $nom($i) === '' ? $formato
        : (trim((string)($f[$i]['emp_cargo'] ?? '')) ?: $cargoDe($nom($i)) ?: $formato);
    return [
        'op'     => $op,
        'cheque' => $cheque,
        'linea'  => $op && $op['cta_nombre'] ? trim($op['cta_codigo'] . ' ' . $op['cta_nombre']) : '',
        'lugar'  => implode(', ', array_slice(array_map('trim', explode(',', $orgDir ?: 'Tegucigalpa, Honduras')), -2)),
        'firmas' => [[$nom(0), $cargo(0, '')], [$nom(1), $cargo(1, 'Contabilidad')], [$nom(2), $cargo(2, 'Administrador / Coordinador')]],
    ];
}

/**
 * Parte de arriba del recibo con los campos del formato: lugar y fecha, nombre del empleado, monto
 * y valor en letras, cuenta del proyecto,
 * número de cheque / transferencia, banco y cuenta del beneficiario, y el concepto (descripción del
 * gasto, nombre del proyecto y línea presupuestaria). Lo que el sistema no guarda (la cuenta
 * bancaria del proyecto) queda en línea en blanco para llenarse a mano. La copia del cheque o del
 * comprobante de la transferencia es el PDF que se sube por empleado (comprobantesParaRecibos): va
 * en las hojas siguientes al descargar el PDF.
 *   $v: fecha, nombre, cargo, monto, banco, cuenta, cheque, descripcion, proyecto, linea, lugar
 */
function voucherPagoDonante(array $v): string {
    $h = fn($t) => htmlspecialchars((string)$t);
    $fecha = $v['fecha'] ? (int)date('j', strtotime($v['fecha'])) . ' de ' . nombreMes((int)date('n', strtotime($v['fecha']))) . ' de ' . date('Y', strtotime($v['fecha'])) : '';
    $campo = fn($l, $val, $extra = '') => "<tr><td class=\"l\">$l</td><td class=\"v\"$extra>" . ($val === '' ? '&nbsp;' : $val) . '</td></tr>';
    return '<div class="vp-bloque" style="padding-top:10px"><div class="vp-top"><table class="vp-campos">'
        . $campo('Lugar y fecha', $h(trim($v['lugar'] . ($fecha ? ", $fecha" : ''), ', ')))
        . $campo('Nombre empleado / proveedor', '<strong>' . $h($v['nombre']) . '</strong>'
                 . (!empty($v['cargo']) ? ' <span style="color:#64748b">· ' . $h($v['cargo']) . '</span>' : ''))
        . $campo('Valor en letras', $h(montoEnLetras((float)$v['monto'])))
        . $campo('No. cuenta del proyecto', '')
        . '</table><div class="vp-monto">' . lps((float)$v['monto']) . '</div></div>'
        . '<table class="vp-campos" style="margin-top:2px"><tr>'
        . '<td class="l">No. cheque / transferencia</td><td class="v" style="width:24%">' . ($v['cheque'] === '' ? '&nbsp;' : $h($v['cheque'])) . '</td>'
        . '<td class="l" style="width:48px;text-align:right">Banco</td><td class="v" style="width:16%">' . ($h($v['banco']) ?: '&nbsp;') . '</td>'
        . '<td class="l" style="width:104px;text-align:right">No. cuenta beneficiario</td><td class="v mono">' . ($h($v['cuenta']) ?: '&nbsp;') . '</td>'
        . '</tr></table></div>'
        . '<div class="section-head">Concepto</div><div class="vp-bloque"><table class="vp-campos">'
        . $campo('Descripción del gasto', $h($v['descripcion']))
        . $campo('Nombre del proyecto', $h($v['proyecto']))
        . $campo('Línea presupuestaria', $h($v['linea']))
        . '</table></div>';
}

/**
 * Recibos de planilla: aviso (solo en pantalla) de los comprobantes de pago de los empleados y su
 * vista, debajo de los recibos. Al descargar el PDF van tras el recibo de cada empleado.
 *   $vistas: [[nombre del empleado, adjunto, legible]] (comprobantesParaRecibos)
 */
function vistaComprobantesRecibos(array $vistas, int $recibos): string {
    if (!empty($GLOBALS['generandoPdf'])) return '';   // pdf_download.php: los comprobantes se unen al PDF
    if (!$vistas) return '<div class="no-print memo-aviso" style="width:210mm;margin:16px auto 0;box-sizing:border-box">📎 '
        . ($recibos === 1 ? 'Este empleado no tiene' : 'Ningún empleado tiene')
        . ' el comprobante de pago (PDF) subido: súbalo con el clip 📎 junto a su nombre en la planilla y saldrá tras su recibo al descargar el PDF.</div>';
    $html = '';
    foreach ($vistas as [$nombre, $a, $legible]) {
        $html .= '<div class="no-print" style="width:210mm;margin:24px auto 0;background:#fff;box-shadow:0 4px 30px rgba(0,0,0,.18)">'
            . '<div style="padding:8px 14px;font-size:8.5pt;color:#374151;border-bottom:1px solid #e2e8f0">📎 Comprobante de pago de <strong>'
            . htmlspecialchars($nombre) . '</strong> (' . htmlspecialchars($a['nombre']) . ') — '
            . ($legible ? 'se agrega tras su recibo al usar <strong>Descargar PDF</strong>.'
                        : '<span style="color:#b91c1c">este PDF no se puede unir al documento: imprímalo aparte.</span>') . '</div>'
            . '<iframe src="' . BASE_URL . 'adjuntos.php?action=ver&amp;id=' . (int)$a['id'] . '" title="' . htmlspecialchars($a['nombre'])
            . '" style="width:100%;height:270mm;border:0;display:block"></iframe></div>';
    }
    return $html;
}

/** Partida contable del recibo: [[cuenta, descripción, debe, haber], …] con sus totales (la columna en 0 sale vacía). */
function voucherPartida(array $filas): string {
    $td = 0.0; $th = 0.0;
    $html = '<div class="vp-bloque" style="padding-top:0"><table class="vp-partida"><thead><tr><th style="width:27%">Objeto de gasto / No. de cuenta contable</th><th>Descripción</th>'
          . '<th class="r" style="width:17%">Debe</th><th class="r" style="width:17%">Haber</th></tr></thead><tbody>';
    foreach ($filas as [$cta, $desc, $debe, $haber]) {
        $td += $debe; $th += $haber;
        $html .= '<tr><td>' . htmlspecialchars($cta) . '</td><td>' . htmlspecialchars($desc) . '</td><td class="r">' . ($debe ? lps($debe) : '') . '</td><td class="r">' . ($haber ? lps($haber) : '') . '</td></tr>';
    }
    return $html . '</tbody><tfoot><tr><td colspan="2" style="text-align:right">Totales</td><td class="r">' . lps($td) . '</td><td class="r">' . lps($th) . '</td></tr></tfoot></table></div>';
}

/**
 * Pie del recibo: la declaración de quien recibe y la tabla de firmas del formato — Elaborado /
 * Revisado / Autorizado por (nombre, cargo, firma y sello) y Recibí conforme (nombre, DNI, firma).
 *   $firmas: [[nombre, cargo] × 3]
 */
function voucherFirmasDonante(array $firmas, string $recibe, string $dni, string $declaracion): string {
    $h = fn($t) => htmlspecialchars((string)$t) ?: '&nbsp;';
    $html = '<div class="vp-declara">' . $declaracion . '</div>'
          . '<div class="vp-bloque" style="padding-top:6px"><table class="vp-firmas"><tr><th>Elaborado por</th><th>Revisado por</th><th>Autorizado por</th><th>Recibí conforme</th></tr><tr>';
    foreach ($firmas as [$n]) $html .= '<td><div class="r">Nombre</div>' . $h($n) . '</td>';
    $html .= '<td><div class="r">Nombre</div><strong>' . $h($recibe) . '</strong></td></tr><tr>';
    foreach ($firmas as [, $c]) $html .= '<td><div class="r">Cargo</div>' . $h($c) . '</td>';
    $html .= '<td><div class="r">DNI</div><span class="mono">' . $h($dni) . '</span></td></tr><tr class="firma">';
    for ($i = 0; $i < 3; $i++) $html .= '<td><div class="r">Firma / sello</div></td>';
    return $html . '<td><div class="r">Firma</div></td></tr></table></div>';
}

// ── Tabla "Distribución por Proyecto" de los recibos plv / pbv ─────
// $cols: [clave => etiqueta]; la primera clave es el porcentaje.
function voucherDistTabla(array $rep, array $proyMap, array $cols): string {
    $th  = 'padding:5px 8px;text-align:right;font-weight:700';
    $td  = "padding:6px 8px;text-align:right;font-family:'Courier New',monospace";
    $pctKey = array_key_first($cols);
    $html = '<div class="section-head" style="margin-top:12px">Distribución por Proyecto</div>'
          . '<div class="items-wrap" style="padding:0 28px;margin-top:8px">'
          . '<table style="width:100%;border-collapse:collapse;font-size:8.5pt"><thead>'
          . '<tr style="border-bottom:1.5px solid #cbd5e1;color:#64748b;font-size:7.5pt">'
          . '<th style="padding:5px 8px;text-align:left;font-weight:700">PROYECTO</th>';
    foreach ($cols as $lbl) $html .= "<th style=\"{$th}\">" . htmlspecialchars($lbl) . '</th>';
    $html .= '</tr></thead><tbody>';
    $tot = array_fill_keys(array_keys($cols), 0);
    foreach ($rep as $pid => $r) {
        $html .= '<tr style="border-bottom:1px solid #e2e8f0"><td style="padding:6px 8px;color:#374151">'
               . htmlspecialchars(proyectoLabel($proyMap, (int)$pid, true)) . '</td>';
        foreach ($cols as $k => $_) {
            $html .= "<td style=\"{$td}\">" . ($k === $pctKey ? fmtPct($r[$k]) . '%' : lps($r[$k])) . '</td>';
            $tot[$k] += $r[$k];
        }
        $html .= '</tr>';
    }
    $html .= '<tr style="background:#f0f5fc;font-weight:700;color:#0D3F6A"><td style="padding:6px 8px">Total</td>';
    foreach ($cols as $k => $_) $html .= "<td style=\"{$td}\">" . ($k === $pctKey ? fmtPct($tot[$k]) . '%' : lps($tot[$k])) . '</td>';
    return $html . '</tr></tbody></table></div>';
}
