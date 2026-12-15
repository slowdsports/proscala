<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/functions.php';
requireLogin();

$action = $_GET['action'] ?? 'list';
$id     = (int)($_GET['id'] ?? 0);
$pagina = 'Solicitud de Gastos';

// ── AJAX ──────────────────────────────────────────────────────────
if (isAjax() && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $_act = $_POST['_action'] ?? '';

    if ($_act === 'guardar') {
        $sgId        = (int)($_POST['id'] ?? 0);
        // Beneficiario: un empleado o un proveedor (consultor que no es empleado). La liquidación de
        // un anticipo es de quien lo recibió.
        [$empleadoId, $proveedorId] = beneficiarioGastoDelFormulario($pdo);
        if ($_POST['viaje_id'] ?? '') {
            $s = $pdo->prepare("SELECT empleado_id, proveedor_id FROM gastos_viaje WHERE id = ?");
            $s->execute([(int)$_POST['viaje_id']]);
            if ($v = $s->fetch()) [$empleadoId, $proveedorId] = [$v['empleado_id'] ?: null, $v['proveedor_id'] ?: null];
        }
        // Firmante #1: quien llena la solicitud (su empleado vinculado; si no tiene, el empleado beneficiario).
        // Se fija al crearla; al editarla se conserva.
        $firmante1Id = (int)($_SESSION['empleado_id'] ?? 0) ?: $empleadoId;
        $d = [
            'fecha'        => $_POST['fecha'],
            'empleado_id'  => $empleadoId,
            'proveedor_id' => $proveedorId,
            'firmante1_id' => $firmante1Id,
            'descripcion'  => trim($_POST['descripcion']),
            'proyecto_id'  => proyectoDelFormulario($pdo, 'solicitud_gastos', $sgId),   // consultor: solo los suyos
            'viaje_id'     => $_POST['viaje_id'] ?: null,
            'notas'        => trim($_POST['notas'] ?? ''),
        ];
        // Reporte de viaje: solo en la liquidación de un anticipo de viaje (Formulario de reporte de viaje)
        $esViaje = false;
        if ($d['viaje_id']) {
            $s = $pdo->prepare("SELECT tipo FROM gastos_viaje WHERE id = ?");
            $s->execute([(int)$d['viaje_id']]);
            $esViaje = $s->fetchColumn() === 'viaje';
        }
        $rep = fn(string $c) => $esViaje && trim((string)($_POST[$c] ?? '')) !== '' ? mb_substr(trim((string)$_POST[$c]), 0, 10000) : null;
        $d += ['reporte_actividades' => $rep('reporte_actividades'), 'reporte_resultados' => $rep('reporte_resultados'),
               'reporte_observaciones' => $rep('reporte_observaciones')];

        $items = json_decode($_POST['items'] ?? '[]', true);
        $total = array_sum(array_column($items, 'monto'));

        $pdo->beginTransaction();
        try {
            if ($sgId) {
                $pdo->prepare("UPDATE solicitud_gastos SET fecha=?,empleado_id=?,proveedor_id=?,descripcion=?,proyecto_id=?,viaje_id=?,monto_total=?,notas=?,
                    reporte_actividades=?,reporte_resultados=?,reporte_observaciones=? WHERE id=?")
                    ->execute([$d['fecha'],$d['empleado_id'],$d['proveedor_id'],$d['descripcion'],$d['proyecto_id'],$d['viaje_id'],$total,$d['notas'],
                               $d['reporte_actividades'],$d['reporte_resultados'],$d['reporte_observaciones'],$sgId]);
                $pdo->prepare("DELETE FROM solicitud_gastos_detalle WHERE solicitud_id=?")->execute([$sgId]);
            } else {
                // Si viene vinculada a un anticipo, heredar su proceso_id
                $procesoId = null;
                if ($d['viaje_id']) {
                    $ps = $pdo->prepare("SELECT proceso_id FROM gastos_viaje WHERE id=?");
                    $ps->execute([$d['viaje_id']]);
                    $procesoId = $ps->fetchColumn() ?: null;
                }
                $num = numeroProceso($pdo,'solicitud_gastos',getConfig($pdo,'prefijo_sg','SG'), numeroDe($pdo,'gastos_viaje',$d['viaje_id']));
                $pdo->prepare("INSERT INTO solicitud_gastos (numero,proceso_id,fecha,empleado_id,proveedor_id,firmante1_id,descripcion,proyecto_id,viaje_id,monto_total,notas,estado,
                    reporte_actividades,reporte_resultados,reporte_observaciones)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,'pendiente',?,?,?)")
                    ->execute([$num,$procesoId,$d['fecha'],$d['empleado_id'],$d['proveedor_id'],$d['firmante1_id'],$d['descripcion'],$d['proyecto_id'],$d['viaje_id'],$total,$d['notas'],
                               $d['reporte_actividades'],$d['reporte_resultados'],$d['reporte_observaciones']]);
                $sgId = $pdo->lastInsertId();
            }
            foreach ($items as $item) {
                $pdo->prepare("INSERT INTO solicitud_gastos_detalle (solicitud_id,fecha,descripcion,cuenta_id,monto)
                    VALUES (?,?,?,?,?)")
                    ->execute([$sgId,$item['fecha']??$d['fecha'],$item['descripcion'],$item['cuenta_id']??null,$item['monto']]);
            }
            $pdo->commit();
            registrarAuditoria($pdo,'INSERT','solicitud_gastos',$sgId,'Nueva solicitud de gastos');
            jsonOk(['id'=>$sgId],'Solicitud guardada correctamente.');
        } catch(\Exception $e) { $pdo->rollBack(); jsonErr($e->getMessage()); }
    }

    if ($_act === 'cambiar_estado') {
        $sgId   = (int)$_POST['id'];
        $estado = $_POST['estado'];
        $pdo->prepare("UPDATE solicitud_gastos SET estado=?,aprobador_id=?,fecha_aprobacion=CURDATE() WHERE id=?")
            ->execute([$estado,$_SESSION['empleado_id'] ?? null,$sgId]);
        jsonOk([],'Estado actualizado.');
    }
    jsonErr('Acción desconocida.');
}

// ── Load ──────────────────────────────────────────────────────────
$sg = null; $detalle = []; $viaje_link = null;
$prefill_viaje_id = (int)($_GET['viaje_id'] ?? 0);
if (in_array($action,['ver','editar']) && $id) {
    $s = $pdo->prepare("SELECT sg.*," . SQL_BENEFICIARIO_GASTO . " as emp_nombre
        FROM solicitud_gastos sg " . joinBeneficiarioGasto('sg') . " WHERE sg.id=?");
    $s->execute([$id]); $sg = $s->fetch();
    $s2 = $pdo->prepare("SELECT d.*, cc.nombre as cuenta_nombre FROM solicitud_gastos_detalle d
        LEFT JOIN cuentas_contables cc ON d.cuenta_id=cc.id WHERE d.solicitud_id=?");
    $s2->execute([$id]); $detalle = $s2->fetchAll();
    if ($sg && $sg['viaje_id']) {
        $sv = $pdo->prepare("SELECT gv.*, " . SQL_BENEFICIARIO_GASTO . " as emp_nombre FROM gastos_viaje gv " . joinBeneficiarioGasto('gv') . " WHERE gv.id=?");
        $sv->execute([$sg['viaje_id']]); $viaje_link = $sv->fetch();
    }
}
// Liquidación de un anticipo de viaje: lleva el reporte de la gira y sus fotos (print.php?tipo=rv)
$esReporteViaje = $sg && $viaje_link && $viaje_link['tipo'] === 'viaje';

// ── Auxiliares ────────────────────────────────────────────────────
$empleados = $pdo->query("SELECT id, CONCAT(nombre,' ',apellidos) as nombre FROM empleados WHERE activo=1 ORDER BY apellidos")->fetchAll();
$proveedores = $pdo->query("SELECT id,nombre,categoria FROM proveedores WHERE activo=1 ORDER BY nombre")->fetchAll();   // includes/beneficiario_gasto.php
$cuentas   = $pdo->query("SELECT id,codigo,nombre FROM cuentas_contables WHERE activa=1 AND tipo='gasto' ORDER BY codigo")->fetchAll();
// Roles que solo ven sus solicitudes: también solo pueden ligar sus propios anticipos
[$fpGv, $fpGvParams] = filtroPropios('gastos_viajes.php', 'gv');
$s = $pdo->prepare("SELECT gv.id, gv.numero, gv.tipo, gv.destino, gv.fecha_salida, gv.viaticos_anticipados FROM gastos_viaje gv WHERE $fpGv ORDER BY gv.id DESC");
$s->execute($fpGvParams); $viajes = $s->fetchAll();
// Anticipos autorizados que su beneficiario aún no ha liquidado (sin liquidación vigente): al
// elegir al empleado o proveedor, el formulario los liga solo y pasa a "Liquidación de gastos".
// Por beneficiario: 'e12' (empleado 12) o 'p5' (proveedor 5), como Beneficiario.clave() en proscala.js
$s = $pdo->prepare("SELECT gv.id, gv.numero, IF(gv.proveedor_id IS NULL, CONCAT('e', gv.empleado_id), CONCAT('p', gv.proveedor_id)) AS beneficiario,
        gv.destino, gv.viaticos_anticipados FROM gastos_viaje gv
    WHERE gv.estado = 'aprobada' AND $fpGv
      AND NOT EXISTS (SELECT 1 FROM solicitud_gastos sg WHERE sg.viaje_id = gv.id AND sg.estado <> 'rechazada')
    ORDER BY gv.fecha_salida");
$s->execute($fpGvParams);
$anticiposPendientes = [];
foreach ($s->fetchAll() as $a) $anticiposPendientes[$a['beneficiario']][] = $a;

// Ligada a un anticipo es una liquidación; si no, una solicitud de gastos (reembolso)
function tipoSolicitudGastos(?array $sg): string {
    return !empty($sg['viaje_id']) ? 'Liquidación de gastos' : 'Solicitud de gastos';
}
$listaSolicitudes = [];
if ($action === 'list') {
    [$fp, $fpParams] = filtroPropios('gastos_solicitud.php', 'sg');
    $s = $pdo->prepare("SELECT sg.*," . SQL_BENEFICIARIO_GASTO . " as emp_nombre
        FROM solicitud_gastos sg " . joinBeneficiarioGasto('sg') . " WHERE $fp AND " . filtroHistorico('sg') . " ORDER BY sg.id DESC");
    $s->execute($fpParams); $listaSolicitudes = $s->fetchAll();
}

include __DIR__ . '/includes/header.php';
?>

<div class="page-header">
  <h1><i class="fas fa-file-invoice-dollar"></i> Liquidaciones / Reembolsos</h1>
  <?php if ($action === 'list'): ?>
  <a href="?action=nuevo" class="btn-proscala"><i class="fas fa-plus"></i> Nueva Solicitud</a>
  <?php else: ?>
  <a href="?" class="btn-proscala-outline"><i class="fas fa-arrow-left"></i> Volver</a>
  <?php endif; ?>
</div>

<?php if ($action === 'list'): ?>
<div class="d-flex justify-content-end mb-2"><?= selectorHistorico() ?></div>
<div class="card">
  <div class="card-body p-0">
    <table id="tbl-sg" class="table-proscala w-100">
      <thead><tr><th>Número</th><th>Fecha</th><th>Beneficiario</th><th>Descripción</th><th>Total</th><th>Estado</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($listaSolicitudes as $r): ?>
        <tr>
          <td class="font-mono"><?= $r['numero'] ?><?= badgeHistorico($r) ?>
            <div class="text-muted" style="font-size:.72rem;font-family:inherit"><?= $r['viaje_id'] ? '<i class="fas fa-hand-holding-dollar"></i> Liquidación' : '<i class="fas fa-receipt"></i> Solicitud' ?></div></td>
          <td><?= fmtFecha($r['fecha']) ?></td>
          <td><?= htmlspecialchars($r['emp_nombre'] ?? '') ?><?= $r['proveedor_id'] ? ' <span class="badge bg-secondary-subtle text-secondary-emphasis" title="Proveedor / consultor">Proveedor</span>' : '' ?></td>
          <td><?= htmlspecialchars(substr($r['descripcion'],0,60)) ?></td>
          <td class="font-mono"><?= lps($r['monto_total']) ?></td>
          <td><?= estadoBadge($r['estado']) ?></td>
          <td>
            <a href="?action=ver&id=<?= $r['id'] ?>" class="btn btn-sm btn-outline-primary py-0 px-2"><i class="fas fa-eye"></i></a>
            <?= botonEditar($pdo, 'gastos_solicitud.php', (int)$r['id'], '?action=editar&id=' . $r['id'], true) ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$listaSolicitudes): ?>
        <tr><td colspan="7" class="text-center text-muted py-4">No hay solicitudes registradas</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php elseif ($action === 'ver' && $sg): ?>
<?php $flujoModulo = 'gastos_solicitud.php'; $flujoId = $sg['id']; include __DIR__ . '/includes/flujo_aprobacion.php'; ?>
<!-- ── VIEW ── -->

<?php // Cadena del proceso (config/cadena.php)
$cadModulo = 'gastos_solicitud.php'; $cadId = $sg['id']; include __DIR__ . '/includes/cadena_proceso.php'; ?>

<div id="print-area">
<div class="card mb-3">
  <div class="card-header">
    <i class="fas fa-file-invoice-dollar"></i> <?= tipoSolicitudGastos($sg) ?> <?= $sg['numero'] ?> — <?= estadoBadge($sg['estado']) ?>
    <div class="ms-auto d-flex gap-2 no-print">
      <?= botonEditar($pdo, 'gastos_solicitud.php', (int)$sg['id'], '?action=editar&id=' . $sg['id']) ?>
      <?php if (!soloRegistrosPropios() && $sg['estado']==='aprobada'): ?>
      <button class="btn btn-sm btn-info text-white" onclick="cambiarEstado('gastos_solicitud.php',<?=$sg['id']?>,'pagada','solicitud_gastos',()=>Nav.recargar())">
        <i class="fas fa-money-bill"></i> Pagar
      </button>
      <a href="<?= BASE_URL ?>compras_pago.php?action=nuevo&sg_id=<?= $sg['id'] ?>" class="btn btn-sm btn-success">
        <i class="fas fa-money-bill-transfer"></i> Crear Orden de Pago
      </a>
      <?php endif; ?>
      <a href="<?= BASE_URL ?>print.php?tipo=sg&id=<?= $sg['id'] ?>" target="_blank" class="btn btn-sm btn-outline-danger"><i class="fas fa-file-pdf"></i> PDF</a>
      <a href="<?= BASE_URL ?>print.php?tipo=sg&id=<?= $sg['id'] ?>&memo=1" target="_blank" class="btn btn-sm btn-outline-secondary" title="Memorándum que remite el documento (editable antes de imprimir)"><i class="fas fa-envelope-open-text"></i> Memorándum</a>
      <?php if ($esReporteViaje): ?>
      <a href="<?= BASE_URL ?>print.php?tipo=rv&id=<?= $sg['id'] ?>" target="_blank" class="btn btn-sm btn-outline-primary"><i class="fas fa-route"></i> Reporte de viaje</a>
      <?php endif; ?>
    </div>
  </div>
  <div class="card-body">
    <div class="row g-2" style="font-size:.85rem;">
      <div class="col-md-3"><strong>Fecha:</strong> <?= fmtFecha($sg['fecha']) ?></div>
      <div class="col-md-4"><strong><?= $sg['proveedor_id'] ? 'Proveedor / consultor:' : 'Empleado:' ?></strong> <?= htmlspecialchars($sg['emp_nombre'] ?? '') ?></div>
      <div class="col-md-5"><strong>Descripción:</strong> <?= htmlspecialchars($sg['descripcion']) ?></div>
      <?php if ($sg['notas']): ?><div class="col-12"><strong>Notas:</strong> <?= htmlspecialchars($sg['notas']) ?></div><?php endif; ?>
    </div>
  </div>
</div>
<div class="card">
  <div class="card-header"><i class="fas fa-list"></i> Detalle de Gastos</div>
  <div class="card-body p-0">
    <table class="table-proscala w-100">
      <thead><tr><th>#</th><th>Fecha</th><th>Descripción</th><th>Cuenta</th><th>Monto</th></tr></thead>
      <tbody>
        <?php $i=1; foreach ($detalle as $d): ?>
        <tr>
          <td><?= $i++ ?></td>
          <td><?= fmtFecha($d['fecha']??'') ?></td>
          <td><?= htmlspecialchars($d['descripcion']) ?></td>
          <td><?= htmlspecialchars($d['cuenta_nombre']??'—') ?></td>
          <td class="font-mono"><?= lps($d['monto']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot><tr><td colspan="4" class="text-end fw-bold">TOTAL</td><td class="font-mono fw-bold"><?= lps($sg['monto_total']) ?></td></tr></tfoot>
    </table>
  </div>
</div>
<?php if ($esReporteViaje): ?>
<div class="card mt-3">
  <div class="card-header"><i class="fas fa-route"></i> Reporte de viaje</div>
  <div class="card-body" style="font-size:.85rem;">
    <?php foreach (['reporte_actividades' => 'Actividades realizadas', 'reporte_resultados' => 'Resultados obtenidos',
                    'reporte_observaciones' => 'Observaciones y recomendaciones'] as $campo => $etiqueta): ?>
    <div class="mb-2"><strong><?= $etiqueta ?>:</strong>
      <?= ($sg[$campo] ?? '') !== '' && $sg[$campo] !== null ? '<div>' . nl2br(htmlspecialchars($sg[$campo])) . '</div>' : '<span class="text-muted">— sin completar —</span>' ?></div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>
</div><!-- /print-area -->

<?php if ($esReporteViaje) { $adjModulo = 'gastos_solicitud.php'; $adjId = $sg['id']; $adjSeccion = FOTOS_VIAJE; include __DIR__ . '/includes/adjuntos.php'; } ?>
<?php $adjModulo = 'gastos_solicitud.php'; $adjId = $sg['id']; include __DIR__ . '/includes/adjuntos.php'; ?>
<?php else: ?>
<!-- ── FORM ── -->
<div class="card">
  <div class="card-header"><i class="fas fa-plus"></i>
    <span id="titulo-sg"><?= ($sg ? 'Editar ' : 'Nueva ') . mb_strtolower(tipoSolicitudGastos($sg ?: ['viaje_id' => $prefill_viaje_id])) ?></span><?= $sg ? ': ' . $sg['numero'] : '' ?>
  </div>
  <div class="card-body">
    <form id="form-sg" action="gastos_solicitud.php" method="POST">
      <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
      <input type="hidden" name="_action" value="guardar">
      <input type="hidden" name="id" value="<?= $sg['id'] ?? 0 ?>">
      <input type="hidden" name="items" id="items-json">
      <input type="hidden" name="monto_total" id="monto_total">

      <div class="row g-3">
        <div class="col-md-3">
          <label class="form-label">Fecha *</label>
          <input type="text" name="fecha" class="form-control date-input" required value="<?= $sg['fecha'] ?? date('Y-m-d') ?>">
        </div>
        <?php $benefFila = $sg; $benefIdEmpleado = 'sel-empleado-sg'; $benefCol = 'col-md-4'; include __DIR__ . '/includes/beneficiario_gasto.php'; ?>
        <div class="col-md-5">
          <label class="form-label">Descripción General *</label>
          <input type="text" name="descripcion" class="form-control" required value="<?= htmlspecialchars($sg['descripcion']??'') ?>">
        </div>
        <div class="col-md-3">
          <label class="form-label">Firmante (Firma 1 del documento)</label>
          <input type="text" class="form-control" readonly value="<?= htmlspecialchars(firmante1Nombre($pdo, $sg ? (int)$sg['firmante1_id'] : 0)) ?>">
          <div class="form-text">Es quien llena la solicitud.</div>
        </div>
        <div class="col-md-4">
          <label class="form-label">Proyecto</label>
          <select name="proyecto_id" class="form-select" <?= proyectoGeneralPermitido($pdo) ? '' : 'required' ?>><?= opcionesProyecto($pdo, $sg['proyecto_id'] ?? null) ?></select>
        </div>
        <div class="col-md-8">
          <label class="form-label">Anticipo Relacionado <small class="text-muted">(liquidación de un anticipo de viaje o de compra)</small></label>
          <select name="viaje_id" id="sel-viaje" class="form-select">
            <option value="">— Ninguno (solicitud de gastos) —</option>
            <?php
            $sgViajeId = $sg['viaje_id'] ?? $prefill_viaje_id;
            foreach ($viajes as $v):
            ?>
            <option value="<?= $v['id'] ?>" data-tipo="<?= htmlspecialchars($v['tipo']) ?>" <?= $sgViajeId==$v['id']?'selected':'' ?>>
              [<?= $v['tipo']==='compra' ? 'Compra' : 'Viaje' ?>] <?= $v['numero'] ?> — <?= htmlspecialchars($v['destino']) ?> (<?= fmtFecha($v['fecha_salida']) ?>) — Anticipo: <?= lps($v['viaticos_anticipados']) ?>
            </option>
            <?php endforeach; ?>
          </select>
          <div id="aviso-anticipo" class="form-text text-primary" style="display:none"></div>
        </div>
        <div class="col-md-12">
          <label class="form-label">Notas / Justificación</label>
          <input type="text" name="notas" class="form-control" value="<?= htmlspecialchars($sg['notas']??'') ?>">
        </div>
      </div>

      <div class="form-section-title mt-3">Detalle de Gastos</div>
      <div class="table-responsive">
        <table class="table-proscala w-100" id="tbl-items">
          <thead><tr><th>#</th><th>Fecha</th><th>Descripción</th><th>Cuenta Contable</th><th>Monto (L.)</th><th></th></tr></thead>
          <tbody id="tbody-items">
            <?php
            $initItems = $detalle ?: [['fecha'=>date('Y-m-d'),'descripcion'=>'','cuenta_id'=>'','cuenta_nombre'=>'','monto'=>0]];
            foreach ($initItems as $idx => $it): ?>
            <tr class="detail-row" id="row-<?= $idx ?>">
              <td class="row-num"><?= $idx+1 ?></td>
              <td><input type="text" class="form-control form-control-sm date-input" placeholder="Fecha" value="<?= $it['fecha']??date('Y-m-d') ?>" data-field="fecha"></td>
              <td><input type="text" class="form-control form-control-sm" placeholder="Descripción del gasto" value="<?= htmlspecialchars($it['descripcion']??'') ?>" data-field="descripcion" required></td>
              <td>
                <select class="form-select form-select-sm" data-field="cuenta_id">
                  <option value="">-- Cuenta --</option>
                  <?php foreach ($cuentas as $cc): ?>
                  <option value="<?= $cc['id'] ?>" <?= ($it['cuenta_id']??0)==$cc['id']?'selected':'' ?>><?= $cc['codigo'] ?> - <?= htmlspecialchars($cc['nombre']) ?></option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td><input type="number" class="form-control form-control-sm row-monto text-end" step="0.01" min="0" placeholder="0.00" value="<?= $it['monto']??0 ?>" data-field="monto"></td>
              <td><button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" onclick="removeDetailRow(this)"><i class="fas fa-trash"></i></button></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr>
              <td colspan="4" class="text-end fw-bold">TOTAL:</td>
              <td class="font-mono fw-bold" id="grand-total">L. 0.00</td>
              <td></td>
            </tr>
          </tfoot>
        </table>
      </div>
      <button type="button" class="btn btn-sm btn-outline-success mt-2" onclick="addGastoRow()">
        <i class="fas fa-plus"></i> Agregar Línea
      </button>

      <!-- Reporte de viaje: solo en la liquidación de un anticipo de viaje (se imprime en el Formulario de reporte de viaje) -->
      <div id="grp-reporte" style="display:none">
        <div class="form-section-title mt-4"><i class="fas fa-route"></i> Reporte de viaje
          <span class="text-muted fw-normal small ms-2" style="text-transform:none;letter-spacing:0">Explique los resultados de la gira. Se imprime en el Formulario de reporte de viaje.</span></div>
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label">Actividades realizadas</label>
            <textarea name="reporte_actividades" class="form-control" rows="3" maxlength="10000" placeholder="Qué se hizo durante la gira: visitas, reuniones, talleres, supervisiones…"><?= htmlspecialchars($sg['reporte_actividades'] ?? '') ?></textarea>
          </div>
          <div class="col-12">
            <label class="form-label">Resultados obtenidos</label>
            <textarea name="reporte_resultados" class="form-control" rows="3" maxlength="10000" placeholder="Logros, acuerdos, avances, personas atendidas…"><?= htmlspecialchars($sg['reporte_resultados'] ?? '') ?></textarea>
          </div>
          <div class="col-12">
            <label class="form-label">Observaciones y recomendaciones</label>
            <textarea name="reporte_observaciones" class="form-control" rows="2" maxlength="10000" placeholder="Dificultades, pendientes, siguientes pasos…"><?= htmlspecialchars($sg['reporte_observaciones'] ?? '') ?></textarea>
          </div>
        </div>
        <?php $adjModulo = 'gastos_solicitud.php'; $adjSeccion = FOTOS_VIAJE; include __DIR__ . '/includes/adjuntos_form.php'; ?>
        <?php if ($sg): ?><div class="form-text">Las fotos que ya subió están en la vista de la liquidación (panel "<?= FOTOS_VIAJE ?>").</div><?php endif; ?>
      </div>

      <?php $adjModulo = 'gastos_solicitud.php'; include __DIR__ . '/includes/adjuntos_form.php'; ?>
      <div class="mt-4 d-flex gap-2">
        <button type="submit" class="btn-proscala"><i class="fas fa-save"></i> Guardar <span id="boton-sg"><?= $sg && $sg['viaje_id'] || $prefill_viaje_id ? 'liquidación' : 'solicitud' ?></span></button>
        <a href="?" class="btn btn-outline-secondary btn-sm">Cancelar</a>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php
$cuentasJson = json_encode(array_map(fn($c)=>['id'=>$c['id'],'codigo'=>$c['codigo'],'nombre'=>$c['nombre']],$cuentas));
$extraJs = strtr(<<<'JS'

initDataTable('#tbl-sg');
recalcTotals();

function addGastoRow() {
  const idx = document.querySelectorAll('#tbody-items .detail-row').length;
  const cuentaOpts = __CUENTAS_JSON__.map(c=>`<option value="${c.id}">${c.codigo} - ${c.nombre}</option>`).join('');
  const tr = document.createElement('tr');
  tr.className='detail-row';
  tr.innerHTML = `
    <td class="row-num">${idx+1}</td>
    <td><input type="text" class="form-control form-control-sm date-input" placeholder="Fecha" value="__DATE__" data-field="fecha"></td>
    <td><input type="text" class="form-control form-control-sm" placeholder="Descripción" data-field="descripcion" required></td>
    <td><select class="form-select form-select-sm" data-field="cuenta_id"><option value="">-- Cuenta --</option>${cuentaOpts}</select></td>
    <td><input type="number" class="form-control form-control-sm row-monto text-end" step="0.01" min="0" placeholder="0.00" value="0" data-field="monto"></td>
    <td><button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" onclick="removeDetailRow(this)"><i class="fas fa-trash"></i></button></td>`;
  document.getElementById('tbody-items').appendChild(tr);
  flatpickr(tr.querySelector('.date-input'), {locale:'es',dateFormat:'Y-m-d',allowInput:true});
  updateDetailRowNumbers('tbody-items');
}

document.getElementById('form-sg')?.addEventListener('submit', function(e) {
  e.preventDefault();
  const items = [];
  document.querySelectorAll('#tbody-items .detail-row').forEach(row => {
    items.push({
      fecha:       row.querySelector('[data-field=fecha]')?.value,
      descripcion: row.querySelector('[data-field=descripcion]')?.value,
      cuenta_id:   row.querySelector('[data-field=cuenta_id]')?.value,
      monto:       row.querySelector('[data-field=monto]')?.value,
    });
  });
  document.getElementById('items-json').value = JSON.stringify(items);
  const total = items.reduce((s,i)=>s+parseFloat(i.monto||0),0);
  document.getElementById('monto_total').value = total.toFixed(2);
  const fd = new FormData(this);
  post('gastos_solicitud.php', fd).then(r => {
    if (r.success) { Toast.show(r.message,'success'); setTimeout(()=>Nav.ir('gastos_solicitud.php?action=ver&id='+r.id), 1200); }
    else Toast.show(r.message,'error');
  }).catch(()=>Toast.show('Error de conexión','error'));
});

JS, [
    '__CUENTAS_JSON__' => $cuentasJson,
    '__DATE__' => date('Y-m-d'),
]);
if ($action !== 'list' && $action !== 'ver') {
    $extraJs .= strtr(<<<'JS'
const ANTICIPOS_PENDIENTES = __ANTICIPOS_PENDIENTES__;
const SG_NUEVA = __SG_NUEVA__;

JS, [
    '__ANTICIPOS_PENDIENTES__' => json_encode($anticiposPendientes, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
    '__SG_NUEVA__' => ($sg ? 'false' : 'true'),
]);
    $extraJs .= <<<'ENDJS'
// Ligada a un anticipo es una liquidación de gastos; si no, una solicitud de gastos
function actualizarTipoSG() {
  const sel = document.getElementById('sel-viaje');
  const liq = !!sel.value;
  document.getElementById('titulo-sg').textContent = (SG_NUEVA ? 'Nueva ' : 'Editar ') + (liq ? 'liquidación de gastos' : 'solicitud de gastos');
  document.getElementById('boton-sg').textContent = liq ? 'liquidación' : 'solicitud';
  // Reporte de viaje: solo al liquidar un anticipo de viaje
  const deViaje = liq && sel.options[sel.selectedIndex]?.dataset.tipo === 'viaje';
  document.getElementById('grp-reporte').style.display = deViaje ? '' : 'none';
}

// Al elegir al empleado o proveedor: si tiene anticipos autorizados sin liquidar, se liga solo.
// Un anticipo ligado automáticamente se quita si luego se elige a otro beneficiario.
let anticipoAuto = '';
function detectarAnticipo() {
  const aviso = document.getElementById('aviso-anticipo');
  const pend = ANTICIPOS_PENDIENTES[Beneficiario.clave(document.querySelector('#form-sg .beneficiario-gasto'))] || [];
  if (anticipoAuto && document.getElementById('sel-viaje').value === anticipoAuto) $('#sel-viaje').val('').trigger('change');
  anticipoAuto = '';
  aviso.style.display = pend.length ? '' : 'none';
  if (!pend.length) return;
  if (pend.length === 1) {
    anticipoAuto = String(pend[0].id);
    $('#sel-viaje').val(anticipoAuto).trigger('change');
    aviso.innerHTML = '<i class="fas fa-circle-info"></i> El beneficiario tiene el anticipo <strong>' + pend[0].numero
      + '</strong> pendiente de liquidar: se registrará como su liquidación de gastos.';
  } else {
    aviso.innerHTML = '<i class="fas fa-circle-info"></i> El beneficiario tiene ' + pend.length + ' anticipos pendientes de liquidar ('
      + pend.map(a => a.numero).join(', ') + '). Seleccione cuál está liquidando.';
  }
}

$('#sel-viaje').on('change', actualizarTipoSG);
// Cambia el empleado, el proveedor o el tipo de beneficiario (Beneficiario.cambiar avisa con 'change')
$('#form-sg .beneficiario-gasto').on('change', e => { if (SG_NUEVA && !$(e.target).is('[name=beneficiario_tipo]')) detectarAnticipo(); });
if (SG_NUEVA && !document.getElementById('sel-viaje').value) detectarAnticipo();
actualizarTipoSG();
ENDJS;
}
include __DIR__ . '/includes/footer.php';
?>
