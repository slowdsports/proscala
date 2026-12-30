<?php
/**
 * exportar.php — Descarga de los resultados en Excel (.xlsx)
 * -----------------------------------------------------------------------
 * Recibe (POST, campo "datos") el JSON con las filas de la tabla de index.php
 * y devuelve un libro de Excel con los mismos datos que el CSV, con los montos
 * como números y una fila de total general.
 */

declare(strict_types=1);

require __DIR__ . '/../config/excel.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Use POST');
}

$filas = json_decode((string) ($_POST['datos'] ?? ''), true);
if (!is_array($filas) || !$filas || count($filas) > 5000) {
    http_response_code(400);
    exit('No hay filas para exportar.');
}

$columnas = ['Nombre', 'DNI', 'Fecha Ingreso', 'Fecha Finalización', 'Motivo', 'Salario Mensual',
    'Preaviso', 'Cesantía', 'Cesantía Proporcional', 'Vacaciones Proporcional', 'Aguinaldo Proporcional',
    'Décimo Cuarto Proporcional', 'TOTAL A PAGAR', 'Constancia', 'Estado'];
$montos = ['salario', 'preaviso', 'cesantia', 'cesantia_proporcional', 'vacaciones_proporcional',
    'aguinaldo_proporcional', 'decimo_cuarto_proporcional', 'total_a_pagar'];

// Monto como "1234.56" (lo reconoce generarXlsx como número con 2 decimales), o vacío si no se calculó
$monto = fn($v) => is_numeric($v) ? number_format((float) $v, 2, '.', '') : '';
$texto = fn($v) => mb_substr(trim((string) ($v ?? '')), 0, 300);

$salida = [];
$total = 0.0;
foreach ($filas as $f) {
    if (!is_array($f)) continue;
    $fila = [$texto($f['nombre'] ?? ''), $texto($f['dni'] ?? ''), $texto($f['fecha_ingreso'] ?? ''),
             $texto($f['fecha_fin'] ?? ''), $texto($f['motivo'] ?? '')];
    foreach ($montos as $m) $fila[] = $monto($f[$m] ?? null);
    $fila[] = $texto($f['url_constancia'] ?? '');
    $fila[] = $texto($f['estado'] ?? '');
    $total += is_numeric($f['total_a_pagar'] ?? null) ? (float) $f['total_a_pagar'] : 0;
    $salida[] = $fila;
}
$salida[] = array_merge(['TOTAL GENERAL'], array_fill(0, 11, ''), [$monto($total), '', '']);

// DNI, fechas y constancia siempre como texto (el DNI no pierde los ceros a la izquierda)
$xlsx = generarXlsx('Prestaciones', $columnas, $salida, ['texto' => [1, 2, 3, 13]]);

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="calculo_prestaciones_stss_' . date('Y-m-d') . '.xlsx"');
header('Content-Length: ' . strlen($xlsx));
echo $xlsx;
