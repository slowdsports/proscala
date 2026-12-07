<?php
// ── Gasto de Viaje ──────────────────────────────────────────────
// Plantilla de impresión (print.php): datos del documento y su contenido,
// dentro de la página común con el diseño de todos los documentos.

$s = $pdo->prepare("SELECT gv.*, " . SQL_BENEFICIARIO_GASTO . " AS emp_nombre, p.codigo AS proy_nombre,
    e.cargo AS emp_cargo, e.departamento AS emp_departamento,
    CONCAT(a.nombre,' ',a.apellidos) AS aprobador_nombre
    FROM gastos_viaje gv " . joinBeneficiarioGasto('gv') . "
    LEFT JOIN proyectos p ON gv.proyecto_id = p.id
    LEFT JOIN empleados a ON gv.aprobador_id = a.id
    WHERE gv.id = ?");
$s->execute([$id]); $doc = $s->fetch();
if (!$doc) die('Gasto de viaje no encontrado.');
$s2 = $pdo->prepare("SELECT d.*, cc.codigo AS cuenta_codigo, cc.nombre AS cuenta_nombre
    FROM gastos_viaje_detalle d
    LEFT JOIN cuentas_contables cc ON d.cuenta_id = cc.id
    WHERE d.viaje_id = ? ORDER BY d.id");
$s2->execute([$id]); $detalle = $s2->fetchAll();
// Viaje: formato del donante "Solicitud de viáticos y otros gastos de viaje"
$gvViaje = $doc['tipo'] !== 'compra';
$title  = $gvViaje ? 'SOLICITUD DE VIÁTICOS Y OTROS GASTOS DE VIAJE' : 'SOLICITUD DE ANTICIPO PARA COMPRA';
$docNum = $doc['numero'];

// Firmas
$fGV = loadFirmantes($pdo, 'gv');
if (!empty($doc['firmante1_id'])) $fGV = firmante1Documento($pdo, $fGV, $doc['firmante1_id']);
elseif ($doc['proveedor_id']) $fGV[0] = ['posicion' => 1, 'etiqueta' => $fGV[0]['etiqueta'] ?? 'Solicitado por', 'emp_nombre' => $doc['emp_nombre']];   // lo pidió el consultor
$fGV = firmasFlujo($pdo, $fGV, 'gastos_viajes.php', $id);

// Si requiere vehículo, segunda hoja con su solicitud (mismas firmas del flujo del anticipo)
$gvVehiculo = !empty($doc['requiere_vehiculo']);

require __DIR__ . '/_inicio.php';
if ($gvVehiculo) echo '<div id="all-pages">';
require __DIR__ . '/_pagina_inicio.php';

if ($gvViaje):
  // ══ SOLICITUD DE VIÁTICOS Y OTROS GASTOS DE VIAJE (formato del donante) ══
  $esConsultor = !empty($doc['proveedor_id']);
  $desglose = desgloseViaticos($pdo, $doc);   // el mismo desglose del memorándum de solicitud de viáticos
  $fmtCorta = fn($f) => $f ? date('d/m/y', strtotime($f)) : '—';
  $depto    = $esConsultor ? 'Consultor externo' : (trim((string)$doc['emp_departamento']) ?: '—');
  // Firmas del formato: el empleado, Contabilidad (quien revisa) y Administrador/Coordinador (quien autoriza)
  $fSV = [
      ['etiqueta' => ($esConsultor ? 'Nombre y firma del consultor' : 'Nombre y firma del empleado') . ' · ' . $depto, 'emp_nombre' => $doc['emp_nombre']],
      ['etiqueta' => 'Firma y sello · Contabilidad',              'emp_nombre' => trim((string)($fGV[1]['emp_nombre'] ?? '')) ?: ' '],
      ['etiqueta' => 'Firma y sello · Administrador/Coordinador', 'emp_nombre' => trim((string)($fGV[2]['emp_nombre'] ?? '')) ?: ' '],
  ];
?>

  <div class="section-head">Datos del empleado</div>
  <div class="meta-section">
    <div class="meta-grid cols-3">
      <div class="meta-item">
        <div class="meta-label"><?= $esConsultor ? 'Proveedor / Consultor' : 'Nombre del empleado' ?></div>
        <div class="meta-value" style="font-weight:700"><?= htmlspecialchars($doc['emp_nombre']) ?></div>
      </div>
      <div class="meta-item">
        <div class="meta-label">Cargo desempeñado</div>
        <div class="meta-value"><?= htmlspecialchars($esConsultor ? 'Consultor' : ($doc['emp_cargo'] ?: '—')) ?></div>
      </div>
      <div class="meta-item">
        <div class="meta-label">Unidad / Departamento</div>
        <div class="meta-value"><?= htmlspecialchars($depto) ?></div>
      </div>
      <div class="meta-item">
        <div class="meta-label">Categoría del empleado</div>
        <div class="meta-value">N/A</div>
      </div>
      <div class="meta-item">
        <div class="meta-label">Memorándum de solicitud</div>
        <div class="meta-value mono"><?= htmlspecialchars($doc['numero']) ?></div>
      </div>
      <?php if ($doc['proy_nombre']): ?>
      <div class="meta-item">
        <div class="meta-label">Proyecto</div>
        <div class="meta-value"><?= htmlspecialchars($doc['proy_nombre']) ?></div>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="section-head">Datos de viaje del empleado</div>
  <div class="meta-section">
    <div class="meta-grid cols-3">
      <div class="meta-item meta-full">
        <div class="meta-label">Propósito del viaje</div>
        <div class="meta-value"><?= nl2br(htmlspecialchars($doc['proposito'] ?: '—')) ?></div>
      </div>
      <div class="meta-item">
        <div class="meta-label">Fecha de salida (dd/mm/aa)</div>
        <div class="meta-value mono"><?= $fmtCorta($doc['fecha_salida']) ?></div>
      </div>
      <div class="meta-item">
        <div class="meta-label">Fecha de regreso (dd/mm/aa)</div>
        <div class="meta-value mono"><?= $fmtCorta($doc['fecha_regreso']) ?></div>
      </div>
      <div class="meta-item">
        <div class="meta-label">Días de viaje</div>
        <div class="meta-value"><?= $desglose['dias'] ?></div>
      </div>
    </div>
  </div>

  <div class="items-wrap">
    <table class="items">
      <thead>
        <tr>
          <th rowspan="2" style="vertical-align:middle">Tipo de viático</th>
          <th rowspan="2" style="vertical-align:middle">Ciudades de ejecución de funciones</th>
          <th rowspan="2" style="vertical-align:middle;text-align:center">Zona</th>
          <th colspan="3" style="text-align:center;border-bottom:1px solid rgba(255,255,255,.25)">Asignación de gastos de viaje por día</th>
        </tr>
        <tr>
          <th class="r">Monto de asignación diaria</th>
          <th style="text-align:center">Días de viaje</th>
          <th class="r">Monto de asignación total</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($desglose['filas'] as [$tv, $diaria, $diasF, , $monto]): ?>
        <tr>
          <td><?= htmlspecialchars($tv) ?></td>
          <td><?= htmlspecialchars($doc['destino']) ?></td>
          <td class="c"></td><!-- zona: el sistema no la registra; se llena a mano si el reglamento la pide -->
          <td class="r"><?= $diaria === null ? '—' : lps($diaria) ?></td>
          <td class="c"><?= $diasF ?? '—' ?></td>
          <td class="r"><?= lps($monto) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr>
          <td colspan="5" style="text-align:right;padding-right:12px">Total de viáticos y otros gastos de viaje</td>
          <td class="r"><?= lps($desglose['total']) ?></td>
        </tr>
      </tfoot>
    </table>
  </div>

  <div class="amount-block" style="justify-content:space-between">
    <div style="font-size:9pt;color:#1a1a2e;line-height:1.5">
      Recibí de <strong><?= htmlspecialchars(mb_strtoupper($orgFull ?: $org)) ?></strong> en calidad de Viáticos y Otros Gastos de Viaje, la cantidad de:
    </div>
    <div class="amount-value" style="font-size:16pt;white-space:nowrap"><?= lps($doc['viaticos_anticipados']) ?></div>
  </div>

  <?php if (!$esConsultor): ?>
  <div style="margin:4px 28px 0;padding:12px 16px;border:1.5px dashed #cbd5e1;border-radius:8px;background:#fafafa;font-size:8.5pt;line-height:1.6;color:#374151;text-align:justify">
    <strong>Autorización especial:</strong> Por este medio autorizo al Departamento de Administración que ejecute el trámite correspondiente
    para deducir de mi sueldo mensual el valor del presente anticipo de viáticos y otros gastos de viaje si infrinjo el Reglamento de
    Viáticos y Otros Gastos de Viaje vigente.
  </div>
  <?php endif; ?>

  <?= sigBlock($fSV) ?>

<?php require __DIR__ . '/_pagina_fin.php';
else: /* anticipo para compra: formato propio del sistema */ ?>

  <div class="meta-section">
    <div class="meta-grid cols-4">
      <div class="meta-item">
        <div class="meta-label"><?= $doc['proveedor_id'] ? 'Proveedor / Consultor' : 'Empleado' ?></div>
        <div class="meta-value"><?= htmlspecialchars($doc['emp_nombre']) ?></div>
      </div>
      <div class="meta-item">
        <div class="meta-label"><?= $doc['tipo'] === 'compra' ? 'Concepto / Insumo a Comprar' : 'Destino' ?></div>
        <div class="meta-value"><?= htmlspecialchars($doc['destino']) ?></div>
      </div>
      <div class="meta-item">
        <div class="meta-label"><?= $doc['tipo'] === 'compra' ? 'Fecha del Anticipo' : 'Fecha de Salida' ?></div>
        <div class="meta-value"><?= fmtFecha($doc['fecha_salida']) ?></div>
      </div>
      <div class="meta-item">
        <div class="meta-label"><?= $doc['tipo'] === 'compra' ? 'Fecha Límite de Liquidación' : 'Fecha de Regreso' ?></div>
        <div class="meta-value"><?= fmtFecha($doc['fecha_regreso']) ?></div>
      </div>
      <?php if ($doc['proy_nombre']): ?>
      <div class="meta-item">
        <div class="meta-label">Proyecto</div>
        <div class="meta-value"><?= htmlspecialchars($doc['proy_nombre']) ?></div>
      </div>
      <?php endif; ?>
      <div class="meta-item">
        <div class="meta-label">Monto del Anticipo</div>
        <div class="meta-value mono"><?= lps($doc['viaticos_anticipados']) ?></div>
      </div>
      <?php if ($doc['tipo'] !== 'compra' && !empty($doc['monto_alimentacion']) && $doc['monto_alimentacion'] > 0): ?>
      <div class="meta-item">
        <div class="meta-label">Alimentación</div>
        <div class="meta-value mono"><?= lps($doc['monto_alimentacion']) ?></div>
      </div>
      <?php endif; ?>
      <?php if ($doc['proposito']): ?>
      <div class="meta-item meta-full">
        <div class="meta-label"><?= $doc['tipo'] === 'compra' ? 'Justificación de la Compra' : 'Propósito del Viaje' ?></div>
        <div class="meta-value"><?= htmlspecialchars($doc['proposito']) ?></div>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="section-head">Desglose del Anticipo Solicitado</div>
  <div class="items-wrap">
    <table class="items">
      <thead>
        <tr>
          <th style="width:2.5em">#</th>
          <th>Descripción del Gasto</th>
          <th>Cuenta Contable</th>
          <th class="r">Monto</th>
        </tr>
      </thead>
      <tbody>
        <?php $i = 1; foreach ($detalle as $d): ?>
        <tr>
          <td class="c"><?= $i++ ?></td>
          <td><?= htmlspecialchars($d['descripcion']) ?></td>
          <td style="font-size:7.5pt;color:#64748b"><?php
            $ctaLabel = $d['cuenta_nombre']
                ? trim(($d['cuenta_codigo'] ?? '') . ' ' . $d['cuenta_nombre'])
                : '—';
            echo htmlspecialchars($ctaLabel);
          ?></td>
          <td class="r"><?= lps($d['monto']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr>
          <td colspan="3" style="text-align:right;padding-right:12px;font-weight:700">Total Anticipo Solicitado</td>
          <td class="r" style="font-weight:700;color:#16a34a"><?= lps($doc['viaticos_anticipados']) ?></td>
        </tr>
      </tfoot>
    </table>
  </div>

  <?= sigBlock($fGV) ?>

<?php require __DIR__ . '/_pagina_fin.php';
endif; /* gvViaje */ ?>

<?php if ($gvVehiculo):
  // ══ SOLICITUD DE VEHÍCULO ══
  $title = 'SOLICITUD DE VEHÍCULO';
  require __DIR__ . '/_pagina_inicio.php'; ?>

  <div class="ref-chain">
    <span class="ref-pill"><?= $doc['tipo'] === 'compra' ? '📦' : '✈' ?> Anticipo <?= htmlspecialchars($doc['numero']) ?></span>
    <span class="ref-arrow">→</span>
    <span class="ref-pill ref-current">🚗 Solicitud de vehículo</span>
  </div>

  <div class="meta-section">
    <div class="meta-grid cols-4">
      <div class="meta-item" style="grid-column:1/3">
        <div class="meta-label">Solicitante</div>
        <div class="meta-value" style="font-weight:700"><?= htmlspecialchars($doc['emp_nombre']) ?></div>
      </div>
      <?php if ($doc['proy_nombre']): ?>
      <div class="meta-item">
        <div class="meta-label">Proyecto</div>
        <div class="meta-value"><?= htmlspecialchars($doc['proy_nombre']) ?></div>
      </div>
      <?php endif; ?>
      <div class="meta-item">
        <div class="meta-label">Fecha de la solicitud</div>
        <div class="meta-value"><?= fmtFecha(substr((string)$doc['created_at'], 0, 10)) ?></div>
      </div>
      <div class="meta-item" style="grid-column:1/3">
        <div class="meta-label"><?= $doc['tipo'] === 'compra' ? 'Concepto del anticipo' : 'Destino' ?></div>
        <div class="meta-value"><?= htmlspecialchars($doc['destino']) ?></div>
      </div>
      <div class="meta-item">
        <div class="meta-label"><?= $doc['tipo'] === 'compra' ? 'Fecha del anticipo' : 'Salida / regreso' ?></div>
        <div class="meta-value"><?= fmtFecha($doc['fecha_salida']) ?><?= $doc['fecha_regreso'] !== $doc['fecha_salida'] ? ' — ' . fmtFecha($doc['fecha_regreso']) : '' ?></div>
      </div>
    </div>
  </div>

  <div class="section-head">Uso del vehículo</div>
  <div class="amount-block" style="justify-content:space-between">
    <div>
      <div class="amount-label">Desde</div>
      <div class="amount-value" style="font-size:15pt"><?= fmtFecha($doc['vehiculo_desde'] ?? '') ?></div>
    </div>
    <div>
      <div class="amount-label">Hasta</div>
      <div class="amount-value" style="font-size:15pt"><?= fmtFecha($doc['vehiculo_hasta'] ?? '') ?></div>
    </div>
    <div>
      <div class="amount-label">Días</div>
      <div class="amount-value" style="font-size:15pt"><?= diasIncluidos($doc['vehiculo_desde'], $doc['vehiculo_hasta']) ?></div>
    </div>
  </div>

  <div class="meta-section" style="background:#fff;border-bottom:none">
    <div class="meta-label">Descripción (para qué se necesita el vehículo)</div>
    <div class="meta-value" style="line-height:1.6;margin-top:4px"><?= nl2br(htmlspecialchars($doc['vehiculo_descripcion'] ?? '')) ?></div>
    <?php if ($doc['proposito']): ?>
    <div class="meta-label" style="margin-top:12px"><?= $doc['tipo'] === 'compra' ? 'Justificación del anticipo' : 'Propósito del viaje' ?></div>
    <div class="meta-value" style="line-height:1.6;margin-top:4px"><?= nl2br(htmlspecialchars($doc['proposito'])) ?></div>
    <?php endif; ?>
  </div>

  <div style="margin:6px 28px 0;font-size:8pt;color:#64748b;line-height:1.6">
    El vehículo se entrega con el Acta de recepción de vehículo una vez revisada y autorizada esta solicitud. El solicitante
    se compromete a usarlo solo para la comisión indicada y a devolverlo en las mismas condiciones en que lo recibió.
  </div>

  <?= sigBlock($fGV) ?>

<?php require __DIR__ . '/_pagina_fin.php'; ?>
</div><!-- #all-pages gv + vehículo -->
<?php endif; ?>
<?php require __DIR__ . '/_fin.php';
