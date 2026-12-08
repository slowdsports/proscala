<?php
// Funciones de las plantillas de impresión (firmas, distribución por proyecto)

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
        CONCAT(e.nombre,' ',e.apellidos) AS emp_nombre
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
