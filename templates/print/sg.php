<?php
// ── Solicitud de Gastos / Reembolsos ────────────────────────────
// Plantilla de impresión (print.php): datos del documento y su contenido,
// dentro de la página común con el diseño de todos los documentos.

$s = $pdo->prepare("SELECT sg.*, " . SQL_BENEFICIARIO_GASTO . " AS emp_nombre,
    COALESCE(e.identidad, pr.rtn) AS emp_identidad, IF(sg.proveedor_id IS NULL, e.cargo, 'Consultor') AS emp_cargo,
    e.departamento AS emp_departamento,
    p.codigo AS proy_nombre,
    gv.numero AS gv_numero, gv.id AS gv_id, gv.viaticos_anticipados, gv.tipo AS gv_tipo,
    gv.monto_alimentacion, gv.fecha_salida AS gv_fecha_salida,
    gv.fecha_regreso AS gv_fecha_regreso, gv.destino AS gv_destino,
    CONCAT(a.nombre,' ',a.apellidos) AS aprobador_nombre
    FROM solicitud_gastos sg
    " . joinBeneficiarioGasto('sg') . "
    LEFT JOIN proyectos p ON sg.proyecto_id = p.id
    LEFT JOIN gastos_viaje gv ON sg.viaje_id = gv.id
    LEFT JOIN empleados a ON sg.aprobador_id = a.id
    WHERE sg.id = ?");
$s->execute([$id]); $doc = $s->fetch();
if (!$doc) die('Solicitud de gastos no encontrada.');
$s2 = $pdo->prepare("SELECT d.*, cc.codigo AS cuenta_codigo, cc.nombre AS cuenta_nombre FROM solicitud_gastos_detalle d
    LEFT JOIN cuentas_contables cc ON d.cuenta_id = cc.id WHERE d.solicitud_id = ? ORDER BY d.fecha, d.id");
$s2->execute([$id]); $detalle = $s2->fetchAll();
// Liquidación de un anticipo de viaje: formato del donante "Liquidación de viáticos y otros gastos de viaje"
$sgViaje = $doc['viaje_id'] && ($doc['gv_tipo'] ?? '') !== 'compra';
$title  = $sgViaje ? 'LIQUIDACIÓN DE VIÁTICOS Y OTROS GASTOS DE VIAJE'
        : ($doc['viaje_id'] ? 'LIQUIDACIÓN DE GASTOS' : 'SOLICITUD DE GASTOS');   // ligada a un anticipo
$docNum = $doc['numero'];

// Firmas
$fSG = loadFirmantes($pdo, 'sg');
if (!empty($doc['firmante1_id'])) $fSG = firmante1Documento($pdo, $fSG, $doc['firmante1_id']);
elseif ($doc['proveedor_id']) $fSG[0] = ['posicion' => 1, 'etiqueta' => $fSG[0]['etiqueta'] ?? 'Solicitado por', 'emp_nombre' => $doc['emp_nombre']];   // lo pidió el consultor
$fSG = firmasFlujo($pdo, $fSG, 'gastos_solicitud.php', $id);

// Liquidación con viáticos de alimentación: segunda página con su voucher
$sgHasAlim = ($doc['monto_alimentacion'] ?? 0) > 0;

require __DIR__ . '/_inicio.php';
if ($sgHasAlim) echo '<div id="all-pages">';
require __DIR__ . '/_pagina_inicio.php';

if ($sgViaje):
  // ══ LIQUIDACIÓN DE VIÁTICOS Y OTROS GASTOS DE VIAJE (formato del donante) ══
  $esConsultor = !empty($doc['proveedor_id']);
  $gvViaje  = ['id' => $doc['gv_id'], 'fecha_salida' => $doc['gv_fecha_salida'], 'fecha_regreso' => $doc['gv_fecha_regreso'],
               'monto_alimentacion' => $doc['monto_alimentacion']];
  $anticipo = desgloseViaticos($pdo, $gvViaje);                 // lo pedido en el anticipo
  $gastos   = desgloseViaticos($pdo, $gvViaje, (int)$doc['id']); // lo gastado según esta liquidación
  $fmtCorta = fn($f) => $f ? date('d/m/y', strtotime($f)) : '—';
  $depto    = $esConsultor ? 'Consultor externo' : (trim((string)$doc['emp_departamento']) ?: '—');
  $recibido = (float)$doc['viaticos_anticipados'];
  $gastado  = (float)$doc['monto_total'];
  // Ítems de la liquidación: los conceptos del anticipo y de los gastos, en ese orden, sin repetir
  $items = [];
  foreach ([$anticipo['conceptos'], $gastos['conceptos']] as $lista)
      foreach (array_keys($lista) as $c) $items[$c] = [(float)($anticipo['conceptos'][$c] ?? 0), (float)($gastos['conceptos'][$c] ?? 0)];
  $items = array_filter($items, fn($v) => $v[0] > 0 || $v[1] > 0);
  // Documentos adjuntos que corresponden a los gastos efectuados (para marcar con X)
  $adjMarcas = [
      'Factura de hotel'       => $gastos['conceptos']['Hospedaje'] > 0,
      'Factura de combustible' => $gastos['combustible'],
      'Recibo de peajes'       => $gastos['peajes'],
      'Otros gastos'           => count($gastos['conceptos']) > 2 + (int)$gastos['combustible'] + (int)$gastos['peajes'],
      'Informe de gira'        => trim((string)($doc['reporte_actividades'] ?? '')) !== '',
  ];
  $fLV = [
      ['etiqueta' => ($esConsultor ? 'Nombre y firma del consultor' : 'Nombre y firma del empleado') . ' · ' . $depto, 'emp_nombre' => $doc['emp_nombre']],
      ['etiqueta' => 'Firma y sello · Contabilidad',              'emp_nombre' => trim((string)($fSG[1]['emp_nombre'] ?? '')) ?: ' '],
      ['etiqueta' => 'Firma y sello · Administrador/Coordinador', 'emp_nombre' => trim((string)($fSG[2]['emp_nombre'] ?? '')) ?: ' '],
  ];
  $th2 = 'style="text-align:center;border-bottom:1px solid rgba(255,255,255,.25)"';
?>

  <div class="meta-section">
    <div class="meta-grid cols-3">
      <div class="meta-item">
        <div class="meta-label"><?= $esConsultor ? 'Proveedor / Consultor' : 'Nombre del empleado' ?></div>
        <div class="meta-value" style="font-weight:700"><?= htmlspecialchars($doc['emp_nombre']) ?></div>
      </div>
      <div class="meta-item">
        <div class="meta-label">Cargo desempeñado</div>
        <div class="meta-value"><?= htmlspecialchars($doc['emp_cargo'] ?: '—') ?></div>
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
        <div class="meta-value mono"><?= htmlspecialchars($doc['gv_numero']) ?></div>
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
      <div class="meta-item">
        <div class="meta-label">Fecha de salida (dd/mm/aa)</div>
        <div class="meta-value mono"><?= $fmtCorta($doc['gv_fecha_salida']) ?></div>
      </div>
      <div class="meta-item">
        <div class="meta-label">Fecha de regreso (dd/mm/aa)</div>
        <div class="meta-value mono"><?= $fmtCorta($doc['gv_fecha_regreso']) ?></div>
      </div>
      <div class="meta-item">
        <div class="meta-label">Destino</div>
        <div class="meta-value"><?= htmlspecialchars($doc['gv_destino'] ?? '—') ?></div>
      </div>
    </div>
  </div>

  <!-- Viáticos por día según los gastos efectuados -->
  <div class="items-wrap">
    <table class="items">
      <thead>
        <tr>
          <th rowspan="2" style="vertical-align:middle">Fecha</th>
          <th rowspan="2" style="vertical-align:middle">Tipo de viático</th>
          <th rowspan="2" style="vertical-align:middle">Ciudades de ejecución de funciones</th>
          <th rowspan="2" style="vertical-align:middle;text-align:center">Zona</th>
          <th colspan="3" <?= $th2 ?>>Asignación de gastos de viaje por día</th>
        </tr>
        <tr>
          <th class="r">Monto de asignación diaria</th>
          <th style="text-align:center">Días de viaje</th>
          <th class="r">Monto de asignación total</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach (array_slice($gastos['filas'], 0, 2) as $i => [$tv, $diaria, $diasF, , $monto]):
          $hasta = $i === 1 ? $gastos['hasta_hosp'] : $doc['gv_fecha_regreso']; ?>
        <tr>
          <td style="white-space:nowrap"><?= $monto > 0 ? $fmtCorta($gastos['desde']) . ($hasta !== $gastos['desde'] ? ' – ' . $fmtCorta($hasta) : '') : '—' ?></td>
          <td><?= htmlspecialchars($tv) ?></td>
          <td><?= htmlspecialchars($doc['gv_destino'] ?? '') ?></td>
          <td class="c"></td><!-- zona: el sistema no la registra; se llena a mano si el reglamento la pide -->
          <td class="r"><?= lps($diaria) ?></td>
          <td class="c"><?= $diasF ?? '—' ?></td>
          <td class="r"><?= lps($monto) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr>
          <td colspan="6" style="text-align:right;padding-right:12px">TOTAL</td>
          <td class="r"><?= lps($gastos['filas'][0][4] + $gastos['filas'][1][4]) ?></td>
        </tr>
      </tfoot>
    </table>
  </div>

  <div class="section-head">Liquidación de viáticos</div>
  <div class="items-wrap">
    <table class="items">
      <thead>
        <tr><th style="width:3em">Ítem</th><th>Descripción</th><th class="r">Anticipo recibido</th><th class="r">Gastos efectuados</th></tr>
      </thead>
      <tbody>
        <?php $n = 1; foreach ($items as $concepto => [$ant, $gas]): ?>
        <tr>
          <td class="c"><?= $n++ ?></td>
          <td><?= htmlspecialchars($concepto) ?></td>
          <td class="r"><?= lps($ant) ?></td>
          <td class="r"><?= lps($gas) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr>
          <td colspan="2" style="text-align:right;padding-right:12px;color:#64748b;font-size:8pt">Suma de gastos</td>
          <td class="r"><?= lps($recibido) ?></td>
          <td class="r"><?= lps($gastado) ?></td>
        </tr>
        <tr>
          <td colspan="3" style="text-align:right;padding-right:12px">
            Diferencia con relación al anticipo:
            &nbsp;Saldo a favor ( <?= $gastado > $recibido ? 'X' : '&nbsp;' ?> )
            &nbsp;A reintegrar ( <?= $gastado < $recibido ? 'X' : '&nbsp;' ?> )
          </td>
          <td class="r" style="color:<?= $gastado > $recibido ? '#dc2626' : '#16a34a' ?>"><?= lps(abs($gastado - $recibido)) ?></td>
        </tr>
      </tfoot>
    </table>
  </div>

  <div style="display:grid;grid-template-columns:1fr 210px;gap:16px;margin:14px 28px 0;align-items:start">
    <div style="border:1px solid #dbeafe;border-radius:8px;overflow:hidden">
      <div class="section-head" style="padding:6px 12px">Importante</div>
      <div style="padding:8px 12px;font-size:8pt;line-height:1.55;color:#374151;text-align:justify">
        <p style="margin-bottom:6px">Los viáticos se asignarán con base al Artículo N° 10 del Reglamento de Viáticos y Otros Gastos de Viaje para los empleados del proyecto.</p>
        <p>La asignación diaria de viáticos se contará por cada noche que el viajero permanezca fuera de su domicilio habitual. Para computar los días se
        reconocerá una suma equivalente al 25% de la tarifa diaria por el día en el que el viajero regrese a su sede, según se establece en el Artículo N° 20
        del Reglamento de Viáticos y Otros Gastos de Viaje.</p>
      </div>
    </div>
    <div style="border:1px solid #dbeafe;border-radius:8px;overflow:hidden">
      <div class="section-head" style="padding:6px 12px">Documentos adjuntos</div>
      <table style="width:100%;border-collapse:collapse;font-size:8pt">
        <?php foreach ($adjMarcas as $docAdj => $marcado): ?>
        <tr style="border-bottom:1px solid #eef2f7">
          <td style="padding:4px 12px"><?= $docAdj ?></td>
          <td style="padding:4px 12px;width:2.5em;text-align:center;font-weight:700;color:#0D3F6A"><?= $marcado ? 'X' : '' ?></td>
        </tr>
        <?php endforeach; ?>
      </table>
    </div>
  </div>

  <?= sigBlock($fLV) ?>

<?php else: /* solicitud de gastos, o liquidación de un anticipo para compra: formato propio del sistema */ ?>

  <?php if ($doc['gv_numero']): ?>
  <div class="ref-chain">
    <span class="ref-pill"><?= ($doc['gv_tipo'] ?? '') === 'compra' ? '📦' : '✈' ?> <?= htmlspecialchars($doc['gv_numero']) ?></span>
    <span class="ref-arrow">→</span>
    <span class="ref-pill ref-current">📄 <?= htmlspecialchars($doc['numero']) ?></span>
  </div>
  <?php endif; ?>

  <div class="meta-section">
    <div class="meta-grid cols-4">
      <div class="meta-item">
        <div class="meta-label">Fecha</div>
        <div class="meta-value"><?= fmtFecha($doc['fecha']) ?></div>
      </div>
      <div class="meta-item">
        <div class="meta-label"><?= $doc['proveedor_id'] ? 'Proveedor / Consultor' : 'Empleado' ?></div>
        <div class="meta-value"><?= htmlspecialchars($doc['emp_nombre']) ?></div>
      </div>
      <?php if ($doc['proy_nombre']): ?>
      <div class="meta-item">
        <div class="meta-label">Proyecto</div>
        <div class="meta-value"><?= htmlspecialchars($doc['proy_nombre']) ?></div>
      </div>
      <?php endif; ?>
      <?php if ($doc['gv_numero']): ?>
      <div class="meta-item">
        <div class="meta-label">Anticipo<?= ($doc['gv_tipo'] ?? '') === 'compra' ? ' de Compra' : ' de Viaje' ?></div>
        <div class="meta-value mono"><?= htmlspecialchars($doc['gv_numero']) ?> — <?= lps($doc['viaticos_anticipados']) ?></div>
      </div>
      <?php endif; ?>
      <div class="meta-item meta-full">
        <div class="meta-label">Descripción</div>
        <div class="meta-value"><?= htmlspecialchars($doc['descripcion']) ?></div>
      </div>
      <?php if ($doc['notas']): ?>
      <div class="meta-item meta-full">
        <div class="meta-label">Notas / Justificación</div>
        <div class="meta-value"><?= htmlspecialchars($doc['notas']) ?></div>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="section-head">Detalle de Gastos</div>
  <div class="items-wrap">
    <table class="items">
      <thead>
        <tr>
          <th style="width:2.5em">#</th>
          <th>Fecha</th>
          <th>Descripción</th>
          <th>Cuenta Contable</th>
          <th class="r">Monto</th>
        </tr>
      </thead>
      <tbody>
        <?php $i=1; foreach ($detalle as $d): ?>
        <tr>
          <td class="c"><?= $i++ ?></td>
          <td><?= fmtFecha($d['fecha'] ?? '') ?></td>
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
          <td colspan="4" style="text-align:right;padding-right:12px;color:#64748b;font-size:8pt">TOTAL GASTOS</td>
          <td class="r"><?= lps($doc['monto_total']) ?></td>
        </tr>
        <?php if ($doc['gv_numero']): ?>
        <tr>
          <td colspan="4" style="text-align:right;padding-right:12px;color:#64748b;font-size:8pt">Anticipo de Viaje Recibido</td>
          <td class="r"><?= lps($doc['viaticos_anticipados']) ?></td>
        </tr>
        <tr>
          <td colspan="4" style="text-align:right;padding-right:12px">
            <?= $doc['monto_total'] <= $doc['viaticos_anticipados'] ? 'Saldo a Reintegrar' : 'Diferencia a Pagar' ?>
          </td>
          <td class="r" style="color:<?= $doc['monto_total'] <= $doc['viaticos_anticipados'] ? '#16a34a' : '#dc2626' ?>;font-weight:700">
            <?= lps(abs($doc['monto_total'] - $doc['viaticos_anticipados'])) ?>
          </td>
        </tr>
        <?php endif; ?>
      </tfoot>
    </table>
  </div>

  <?= sigBlock($fSG) ?>

<?php endif; /* sgViaje */
require __DIR__ . '/_pagina_fin.php'; ?>

<?php if ($sgHasAlim): ?>
<!-- ══ VOUCHER DE ALIMENTACIÓN ══ -->
<div class="page">
  <div class="top-bar"></div>
  <div class="doc-header">
    <?php $orgContacto = false; require __DIR__ . '/_org.php'; ?>
    <?php $proyDonante = $doc['proyecto_id']; require __DIR__ . '/_donante.php'; ?>
  </div>
  <?php
  $idTipo = 'VOUCHER DE ALIMENTACIÓN'; $idNumero = $doc['numero']; $idExtra = ['Concepto', 'Viáticos de viaje'];
  require __DIR__ . '/_identificacion.php'; ?>

  <div class="meta-section" style="background:#f0f5fc;border-color:#dbeafe">
    <div class="meta-grid cols-4">
      <div class="meta-item" style="grid-column:1/3">
        <div class="meta-label"><?= $doc['proveedor_id'] ? 'Proveedor / Consultor' : 'Empleado' ?></div>
        <div class="meta-value" style="font-size:12pt;font-weight:800;color:#0D3F6A"><?= htmlspecialchars($doc['emp_nombre']) ?></div>
      </div>
      <div class="meta-item">
        <div class="meta-label"><?= $doc['proveedor_id'] ? 'RTN' : 'N° Identidad' ?></div>
        <div class="meta-value mono"><?= htmlspecialchars($doc['emp_identidad'] ?? '—') ?></div>
      </div>
      <div class="meta-item">
        <div class="meta-label">Cargo</div>
        <div class="meta-value"><?= htmlspecialchars($doc['emp_cargo'] ?? '—') ?></div>
      </div>
      <?php if ($doc['gv_numero']): ?>
      <div class="meta-item">
        <div class="meta-label">Ref. Anticipo de Viaje</div>
        <div class="meta-value mono"><?= htmlspecialchars($doc['gv_numero']) ?></div>
      </div>
      <?php endif; ?>
      <?php if ($doc['gv_destino']): ?>
      <div class="meta-item">
        <div class="meta-label">Destino</div>
        <div class="meta-value"><?= htmlspecialchars($doc['gv_destino']) ?></div>
      </div>
      <?php endif; ?>
      <?php if ($doc['gv_fecha_salida']): ?>
      <div class="meta-item">
        <div class="meta-label">Fecha de Salida</div>
        <div class="meta-value"><?= fmtFecha($doc['gv_fecha_salida']) ?></div>
      </div>
      <?php endif; ?>
      <?php if ($doc['gv_fecha_regreso']): ?>
      <div class="meta-item">
        <div class="meta-label">Fecha de Regreso</div>
        <div class="meta-value"><?= fmtFecha($doc['gv_fecha_regreso']) ?></div>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="section-head">Detalle de Alimentación</div>
  <div class="items-wrap" style="padding:0 28px;margin-top:10px">
    <table style="width:100%;border-collapse:collapse;font-size:9pt">
      <tbody>
        <tr style="border-bottom:2px solid #e2e8f0;background:#f0f5fc">
          <td style="padding:8px 8px;font-weight:700;color:#0D3F6A">Concepto</td>
          <td style="padding:8px 8px;font-weight:700;color:#0D3F6A">Viáticos de Alimentación por comisión a <?= htmlspecialchars($doc['gv_destino'] ?? 'destino del viaje') ?></td>
        </tr>
      </tbody>
    </table>
  </div>

  <div class="amount-block" style="margin:14px 28px">
    <div>
      <div class="amount-label">Monto de Alimentación</div>
      <div class="amount-value"><?= lps($doc['monto_alimentacion']) ?></div>
    </div>
  </div>

  <div style="margin:18px 28px 0;padding:18px 20px;border:1.5px dashed #cbd5e1;border-radius:8px;background:#fafafa">
    <p style="font-size:9pt;line-height:1.7;color:#374151;margin-bottom:16px">
      Yo, <strong><?= htmlspecialchars(mb_strtoupper($doc['emp_nombre'])) ?></strong><?php if ($doc['emp_identidad'] ?? ''): ?>,
      <?= $doc['proveedor_id'] ? 'con RTN' : 'portador/a de la Tarjeta de Identidad número' ?> <strong><?= htmlspecialchars($doc['emp_identidad']) ?></strong><?php endif; ?>,
      declaro haber recibido la suma de <strong><?= lps($doc['monto_alimentacion']) ?></strong>
      en concepto de <em>viáticos de alimentación</em> correspondientes a la comisión<?php if ($doc['gv_destino']): ?> a <strong><?= htmlspecialchars($doc['gv_destino']) ?></strong><?php endif; ?><?php if ($doc['gv_fecha_salida'] && $doc['gv_fecha_regreso']): ?>, del <?= fmtFecha($doc['gv_fecha_salida']) ?> al <?= fmtFecha($doc['gv_fecha_regreso']) ?><?php endif; ?>, en conformidad con lo indicado.
    </p>
    <div style="display:grid;grid-template-columns:1fr 180px;gap:20px;margin-top:8px">
      <div style="text-align:center">
        <div style="border-top:1.5px solid #64748b;margin-bottom:5px;margin-top:36px"></div>
        <div style="font-size:8pt;font-weight:600"><?= htmlspecialchars($doc['emp_nombre']) ?></div>
        <div style="font-size:7.5pt;color:#64748b">Firma y nombre <?= $doc['proveedor_id'] ? 'del beneficiario' : 'del empleado' ?></div>
      </div>
      <div>
        <div style="font-size:8pt;color:#64748b;margin-bottom:4px">Fecha de recibo:</div>
        <div style="border-bottom:1px solid #64748b;height:28px"></div>
      </div>
    </div>
  </div>
  <!-- Solo lo firma el empleado que recibió el viático (arriba): sin las firmas del flujo -->

  <div class="spacer"></div>
  <div class="doc-footer">
    <div class="footer-left"><?= htmlspecialchars($org) ?><br>Generado el <span class="gen-ts"></span> — Sistema de Administración Proscala</div>
    <div class="footer-right">VOUCHER ALIMENTACIÓN — <?= htmlspecialchars($doc['numero']) ?></div>
  </div>
  <div class="bottom-bar"></div>
</div>
<?php endif; /* sgHasAlim */ ?>

<?php if ($sgHasAlim): ?></div><!-- #all-pages sg+alim --><?php endif; ?>
<?php require __DIR__ . '/_fin.php';
