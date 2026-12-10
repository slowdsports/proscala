<?php
// ── Solicitud de Compra ─────────────────────────────────────────
// Plantilla de impresión (print.php) con el formato del donante "Solicitud de compras":
// 1 nombre del proyecto · 2 presupuesto autorizado · 3 descripción de los artículos requeridos ·
// 4 financiamiento de la compra · 5 objetivo / descripción general · firmas solicitado / autorizado
// (nombre, cargo, firma y sello, fecha), dentro de la página común de todos los documentos.

$s = $pdo->prepare("SELECT sc.*, " . SQL_SOLICITANTE_COMPRA . " AS sol_nombre, IF(sc.proveedor_id IS NULL, e.cargo, 'Consultor') AS sol_cargo,
    p.codigo AS proy_codigo, p.nombre AS proy_nombre
    FROM solicitud_compra sc
    " . joinSolicitanteCompra('sc') . "
    LEFT JOIN proyectos p ON sc.proyecto_id = p.id
    WHERE sc.id = ?");
$s->execute([$id]); $doc = $s->fetch();
if (!$doc) die('Solicitud no encontrada.');
$s2 = $pdo->prepare("SELECT * FROM solicitud_compra_detalle WHERE solicitud_id = ? ORDER BY id");
$s2->execute([$id]); $detalle = $s2->fetchAll();
$title  = 'SOLICITUD DE COMPRAS';
$docNum = $doc['numero'];

$totDet   = 0.0; $cantTot = 0.0;
foreach ($detalle as $d) { $totDet += (float)($d['cantidad'] ?? 1) * (float)($d['precio_estimado'] ?? 0); $cantTot += (float)($d['cantidad'] ?? 1); }
$presup   = (float)$doc['presupuesto_estimado'] > 0 ? (float)$doc['presupuesto_estimado'] : $totDet;
$cantFmt  = fn($c) => rtrim(rtrim(number_format((float)$c, 2, '.', ','), '0'), '.');
$proyecto = $doc['proy_codigo'] ? $doc['proy_codigo'] . ($doc['proy_nombre'] ? ' — ' . $doc['proy_nombre'] : '') : '—';
$filasVacias = max(0, 4 - count($detalle));   // el formato trae al menos cuatro líneas

// Firmas: solicitado por (el solicitante) y autorizado por (quien autorizó en el flujo o el firmante configurado)
$fSC   = firmasFlujo($pdo, loadFirmantes($pdo, 'sc'), 'compras_solicitud.php', $id);
$flujo = estadoFlujo($pdo, 'compras_solicitud.php', $id);
$cargoDe = function (string $nombre) use ($pdo): string {
    if (trim($nombre) === '') return '';
    $s = $pdo->prepare("SELECT cargo FROM empleados WHERE CONCAT(nombre,' ',apellidos) = ? AND cargo <> '' LIMIT 1");
    $s->execute([trim($nombre)]);
    return (string)$s->fetchColumn();
};
$autNombre = trim((string)($fSC[2]['emp_nombre'] ?? ''));
$firmasSC = [
    ['Solicitado por', $doc['sol_nombre'], (string)$doc['sol_cargo'], fmtFecha($doc['fecha'])],
    ['Autorizado por', $autNombre, $cargoDe($autNombre), !empty($flujo['autorizado']['fecha']) ? fmtFecha(substr($flujo['autorizado']['fecha'], 0, 10)) : ''],
];

require __DIR__ . '/_inicio.php';
require __DIR__ . '/_pagina_inicio.php';
?>
<style>
.sc-num { display:inline-flex; align-items:center; justify-content:center; width:17px; height:17px; margin-right:8px; border-radius:50%;
  background:#0D3F6A; color:#fff; font-size:7pt; font-weight:800; letter-spacing:0; }
.sc-campos { width:100%; border-collapse:collapse; font-size:9pt; }
.sc-campos td { padding:4px 0; vertical-align:top; }
.sc-campos td.l { width:170px; padding-right:12px; font-size:7pt; font-weight:700; letter-spacing:.08em; text-transform:uppercase; color:#94a3b8; padding-top:6px; }
.sc-campos td.v { border-bottom:1px solid #e2e8f0; }
.sc-firmas { width:100%; border-collapse:collapse; font-size:8.5pt; table-layout:fixed; }
.sc-firmas th { background:#0D3F6A; color:#fff; padding:5px 8px; font-size:7pt; font-weight:600; letter-spacing:.04em; text-align:center; }
.sc-firmas td { border:1px solid #e2e8f0; padding:6px 8px; vertical-align:top; }
.sc-firmas td.rol { width:16%; font-size:7pt; font-weight:700; letter-spacing:.08em; text-transform:uppercase; color:#0D3F6A; background:#f0f5fc; vertical-align:middle; }
.sc-firmas tr td { height:52px; }
</style>

  <div class="meta-section">
    <div class="meta-grid cols-3">
      <div class="meta-item">
        <div class="meta-label">Fecha de solicitud</div>
        <div class="meta-value"><?= fmtFecha($doc['fecha']) ?></div>
      </div>
      <div class="meta-item">
        <div class="meta-label">Solicitante</div>
        <div class="meta-value"><?= htmlspecialchars($doc['sol_nombre']) ?></div>
      </div>
      <div class="meta-item">
        <div class="meta-label">Urgencia</div>
        <div class="meta-value"><?= str_replace('_', ' ', ucfirst($doc['urgencia'])) ?></div>
      </div>
    </div>
  </div>

  <div class="section-head"><span class="sc-num">1</span>Nombre del proyecto</div>
  <div class="meta-section" style="background:#fff">
    <div class="meta-value" style="font-weight:700"><?= htmlspecialchars($proyecto) ?></div>
  </div>

  <div class="section-head"><span class="sc-num">2</span>Presupuesto autorizado</div>
  <div class="meta-section" style="background:#fff">
    <div class="meta-grid cols-3">
      <div class="meta-item">
        <div class="meta-label">Presupuesto autorizado</div>
        <div class="meta-value mono" style="font-weight:700;font-size:11pt;color:#0D3F6A"><?= lps($presup) ?></div>
      </div>
      <div class="meta-item">
        <div class="meta-label">Moneda</div>
        <div class="meta-value">Lempiras (L.)</div>
      </div>
      <div class="meta-item">
        <div class="meta-label">Cantidad total</div>
        <div class="meta-value"><?= $cantFmt($cantTot) ?></div>
      </div>
    </div>
  </div>

  <div class="section-head"><span class="sc-num">3</span>Descripción de los artículos requeridos</div>
  <div class="items-wrap">
    <table class="items">
      <thead>
        <tr>
          <th style="width:16%">Cantidad</th>
          <th>Descripción de artículos / servicios</th>
          <th class="r" style="width:17%">Precio unitario</th>
          <th class="r" style="width:17%">Total</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($detalle as $d):
          $sub = (float)($d['cantidad'] ?? 1) * (float)($d['precio_estimado'] ?? 0); ?>
        <tr>
          <td class="c"><?= $cantFmt($d['cantidad'] ?? 1) ?><?= $d['unidad'] ? ' ' . htmlspecialchars($d['unidad']) : '' ?></td>
          <td><?= htmlspecialchars($d['descripcion']) ?></td>
          <td class="r"><?= lps($d['precio_estimado'] ?? 0) ?></td>
          <td class="r"><?= lps($sub) ?></td>
        </tr>
        <?php endforeach; ?>
        <?php for ($i = 0; $i < $filasVacias; $i++): ?>
        <tr><td>&nbsp;</td><td></td><td></td><td class="r">—</td></tr>
        <?php endfor; ?>
      </tbody>
      <tfoot>
        <tr>
          <td colspan="3" style="text-align:right;padding-right:12px">Total</td>
          <td class="r"><?= lps($totDet) ?></td>
        </tr>
      </tfoot>
    </table>
  </div>

  <div class="section-head"><span class="sc-num">4</span>Financiamiento de la compra</div>
  <div class="items-wrap">
    <table class="items">
      <thead><tr><th class="r" style="width:22%">% de financiamiento</th><th>Nombre del proyecto</th></tr></thead>
      <tbody><tr><td class="r">100.00%</td><td><?= htmlspecialchars($proyecto) ?></td></tr></tbody>
    </table>
  </div>

  <div class="section-head"><span class="sc-num">5</span>Objetivo / descripción general</div>
  <div class="meta-section" style="background:#fff">
    <div class="meta-value" style="line-height:1.55"><?= nl2br(htmlspecialchars($doc['descripcion'])) ?></div>
    <?php if ($doc['justificacion']): ?>
    <div class="meta-value" style="line-height:1.55;margin-top:6px"><span class="meta-label" style="display:inline">Justificación:</span> <?= nl2br(htmlspecialchars($doc['justificacion'])) ?></div>
    <?php endif; ?>
  </div>

  <div style="margin:16px 28px 0">
    <table class="sc-firmas">
      <tr><th style="width:16%"></th><th>Nombre</th><th>Cargo</th><th>Firma y sello</th><th style="width:15%">Fecha</th></tr>
      <?php foreach ($firmasSC as [$rol, $nom, $cargo, $fecha]): ?>
      <tr>
        <td class="rol"><?= $rol ?>:</td>
        <td><?= htmlspecialchars($nom) ?></td>
        <td><?= htmlspecialchars($cargo) ?></td>
        <td></td>
        <td><?= htmlspecialchars($fecha) ?></td>
      </tr>
      <?php endforeach; ?>
    </table>
  </div>

<?php require __DIR__ . '/_pagina_fin.php'; ?>
<?php require __DIR__ . '/_fin.php';
