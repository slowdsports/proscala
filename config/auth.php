<?php
// La sesión (cookies seguras, inactividad) y las conexiones se preparan en db.php
require_once __DIR__ . '/db.php';

// ── Roles ──────────────────────────────────────────────────────────
// Cada empresa define sus puestos en Roles y Permisos (tabla roles: nombre, de quién
// depende, si sus miembros se revisan entre sí, si solo ve sus solicitudes; quién revisa,
// autoriza y corrige es de cada usuario: config/aprobaciones.php). El Administrador (y el
// super administrador) tiene acceso total; los demás puestos ven solo los módulos que
// se les asignan (tabla rol_modulos). 'admin' y 'empleado' existen siempre: el sistema
// los usa (administradores de empresa y usuarios creados desde Empleados).
const ROLES_SISTEMA = ['admin', 'empleado'];

// Contraseñas incorrectas seguidas antes de bloquear al usuario (lo desbloquea un Administrador)
const MAX_INTENTOS_LOGIN = 5;
// Largo mínimo de una contraseña nueva (Mi Perfil y restablecer por correo)
const MIN_PASSWORD = 8;

// ── Bloqueo por IP del inicio de sesión (tabla intentos_login de la base central) ──
// MAX_FALLOS_IP inicios fallidos en MINUTOS_BLOQUEO_IP minutos desde una misma IP la bloquean
// durante MINUTOS_BLOQUEO_IP minutos contados desde el último fallo. Un ingreso correcto limpia
// sus fallos. Es aparte del bloqueo del usuario (MAX_INTENTOS_LOGIN), que libera un Administrador.
const MAX_FALLOS_IP      = 5;
const MINUTOS_BLOQUEO_IP = 15;

/** Minutos que le faltan a la IP para poder intentar de nuevo (0 = no está bloqueada). */
function minutosBloqueoIp(PDO $pdoMaster, string $ip): int {
    $s = $pdoMaster->prepare("SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) FROM intentos_login WHERE ip = ? ORDER BY id DESC LIMIT " . MAX_FALLOS_IP);
    $s->execute([$ip]);
    $hace = array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));   // segundos desde cada fallo, el más reciente primero
    if (count($hace) < MAX_FALLOS_IP || end($hace) > MINUTOS_BLOQUEO_IP * 60) return 0;
    $resta = MINUTOS_BLOQUEO_IP * 60 - $hace[0];
    return $resta > 0 ? (int)ceil($resta / 60) : 0;
}

function registrarFalloIp(PDO $pdoMaster, string $ip): void {
    $pdoMaster->prepare("INSERT INTO intentos_login (ip) VALUES (?)")->execute([$ip]);
    if (random_int(1, 20) === 1) $pdoMaster->exec("DELETE FROM intentos_login WHERE created_at < NOW() - INTERVAL 1 DAY");
}

function limpiarFallosIp(PDO $pdoMaster, string $ip): void {
    $pdoMaster->prepare("DELETE FROM intentos_login WHERE ip = ?")->execute([$ip]);
}

// ── Respaldo semanal del super administrador (respaldo.php) ──────────
// Al iniciar sesión, el super administrador descarga un respaldo completo del sistema si ya
// pasaron DIAS_RESPALDO_SEMANAL días desde el último que se descargó (tabla respaldos_descargas).
const DIAS_RESPALDO_SEMANAL = 7;

function respaldoSemanalPendiente(PDO $pdoMaster): bool {
    return !$pdoMaster->query("SELECT 1 FROM respaldos_descargas WHERE created_at > NOW() - INTERVAL " . DIAS_RESPALDO_SEMANAL . " DAY LIMIT 1")->fetchColumn();
}

/** Puestos de la empresa: clave => fila de la tabla roles, en el orden del organigrama. */
function roles(bool $recargar = false): array {
    static $roles = null;
    if ($roles === null || $recargar) {
        $roles = [];
        if (!empty($GLOBALS['pdo'])) {
            foreach ($GLOBALS['pdo']->query("SELECT * FROM roles ORDER BY orden, nombre") as $r) $roles[$r['clave']] = $r;
        }
    }
    return $roles;
}

/** clave => nombre de los puestos (selectores). */
function rolesNombres(): array {
    return array_map(fn($r) => $r['nombre'], roles());
}

// ── Módulos (cada archivo PHP) ─────────────────────────────────────
// Agrupados como en el menú lateral, que se arma a partir de esta lista.
const MODULOS = [
    '' => [
        'dashboard.php' => ['fa-gauge-high', 'Dashboard'],
    ],
    'Personal' => [
        'empleados.php'            => ['fa-users',              'Empleados'],
        'planillas.php'            => ['fa-money-check-dollar', 'Planillas de Sueldos'],
        'planillas_asignacion.php' => ['fa-list-check',         'Planillas de Asignación'],
        'planillas_beneficios.php' => ['fa-gift',               'Planillas de Beneficios'],
    ],
    'Contabilidad' => [
        'gastos_solicitud.php'      => ['fa-file-invoice-dollar', 'Liquidaciones / Reembolsos'],
        'gastos_viajes.php'         => ['fa-hand-holding-dollar', 'Anticipos'],
        'gastos_viaje_auxiliar.php' => ['fa-scale-balanced',      'Auxiliar de Anticipos'],
    ],
    'Proceso de Compras' => [
        'compras_solicitud.php'    => ['fa-cart-plus',           'Solicitud de Compra'],
        'compras_cotizaciones.php' => ['fa-file-lines',          'Resumen de Cotizaciones'],
        'compras_orden.php'        => ['fa-file-circle-check',   'Orden de Compra'],
        'compras_pago.php'         => ['fa-money-bill-transfer', 'Orden de Pago'],
        'compras_recepcion.php'    => ['fa-boxes-stacked',       'Nota de Recepción'],
        'proveedores.php'          => ['fa-truck',               'Proveedores'],
    ],
    'Proyectos y Presupuesto' => [
        'proyectos.php'   => ['fa-diagram-project', 'Proyectos / Donantes'],
        'presupuesto.php' => ['fa-chart-pie',       'Presupuesto'],
    ],
    'Activos' => [
        'activos.php' => ['fa-laptop', 'Activos Fijos'],
    ],
    'Recursos Humanos' => [
        'vacaciones.php'    => ['fa-umbrella-beach',      'Control de Vacaciones'],
        'permisos.php'      => ['fa-calendar-xmark',      'Permisos y Ausencias'],
        'asistencia.php'    => ['fa-calendar-check',      'Control de Asistencia'],
        'prestamos.php'     => ['fa-hand-holding-dollar', 'Préstamos a Empleados'],
        'constancias.php'   => ['fa-file-contract',       'Constancias y Refs.'],
        'liquidaciones.php' => ['fa-file-invoice',        'Liquidaciones'],
    ],
    'Documentos Internos' => [
        'memorandos.php' => ['fa-file-lines',     'Memorandos y Comunicados'],
        'actas.php'      => ['fa-clipboard-list', 'Actas de Reunión'],
    ],
    'Reportes' => [
        'reportes.php'         => ['fa-chart-bar',   'Reportes Financieros'],
        'reportes_legales.php' => ['fa-file-export', 'Reportes Legales'],
    ],
    'Administración' => [
        'caja_chica.php'    => ['fa-cash-register',  'Caja Chica'],
        'configuracion.php' => ['fa-gear',           'Configuración'],
        'catalogos.php'     => ['fa-book',           'Catálogos'],
        'auditoria.php'     => ['fa-shield-halved',  'Bitácora de Actividad'],
        'usuarios.php'      => ['fa-user-shield',    'Usuarios'],
        'roles.php'         => ['fa-user-lock',      'Roles y Permisos'],
    ],
];

// Solo el Administrador: quien gestiona usuarios o permisos podría darse acceso total
const MODULOS_SOLO_ADMIN = ['usuarios.php', 'roles.php'];
// Solo el super administrador (ni siquiera el admin de la empresa); prueba_correo.php: herramienta de desarrollador
const PAGINAS_SUPERADMIN = ['empresas.php', 'prueba_correo.php'];

// Archivos de apoyo que no son módulos: abiertos a todos (los de impresión
// validan el documento con puedeImprimirDocumento; mis_recibos.php muestra solo los del propio empleado; adjuntos.php, el proceso con puedeVerProceso)
// (respaldo.php valida que sea el super administrador; mis_solicitudes.php y buscar.php muestran
// solo lo que cada usuario puede ver; alta_rapida.php, que tenga acceso a un módulo que use el tipo)
const PAGINAS_LIBRES = ['perfil.php', 'print.php', 'pdf_download.php', 'index.php', 'login.php', 'logout.php', 'adjuntos.php', 'sesion.php',
                        'notificaciones.php', 'respaldo.php', 'mis_solicitudes.php', 'buscar.php', 'exportar_excel.php', 'alta_rapida.php', 'borradores.php',
                        'mis_recibos.php'];

// Tipos de documento de print.php / pdf_download.php → módulo(s) donde se generan
const DOCUMENTOS_MODULO = [
    'sc'  => ['compras_solicitud.php'], 'co' => ['compras_cotizaciones.php'], 'oc' => ['compras_orden.php'], 'op' => ['compras_pago.php'],
    'proceso' => ['compras_solicitud.php', 'compras_orden.php', 'compras_pago.php'],
    'cp'  => ['compras_pago.php'],                          // comprobante de pago de la orden de pago
    'nr'  => ['compras_recepcion.php'],                     // acta de recepción de bienes (nota de recepción)
    'pl'  => ['planillas.php'], 'plp' => ['planillas.php'], 'plc' => ['planillas.php'], 'plv' => ['planillas.php'],
    'pa'  => ['planillas_asignacion.php'], 'pav' => ['planillas_asignacion.php'],
    'pb'  => ['planillas_beneficios.php'], 'pbp' => ['planillas_beneficios.php'], 'pbv' => ['planillas_beneficios.php'],
    'gv'  => ['gastos_viajes.php'], 'gva' => ['gastos_viajes.php', 'gastos_viaje_auxiliar.php'],
    'arv' => ['gastos_viajes.php'],                         // acta de recepción del vehículo del anticipo
    'ccv' => ['gastos_viajes.php'],                         // control de combustible de vehículo del anticipo de viaje
    'sg'  => ['gastos_solicitud.php'], 'rv' => ['gastos_solicitud.php'],   // rv: formulario de reporte de viaje
    'vac' => ['vacaciones.php'], 'per' => ['permisos.php'], 'liq' => ['liquidaciones.php'],
    'trabajo' => ['constancias.php'], 'salario' => ['constancias.php'], 'referencia' => ['constancias.php'], 'tiempo' => ['constancias.php'],
    'cc'  => ['caja_chica.php'], 'memo' => ['memorandos.php'], 'acta' => ['actas.php'],
];

// Nombre legible de un archivo .php (módulo o página de apoyo) para la bitácora
function moduloLabel(?string $archivo): string {
    static $mapa = null;
    if ($mapa === null) {
        // index.php: inicio de sesión hasta la versión 1.5 (eventos anteriores de la bitácora)
        $mapa = ['login.php' => 'Inicio de sesión', 'index.php' => 'Inicio de sesión', 'logout.php' => 'Cierre de sesión', 'perfil.php' => 'Mi Perfil',
                 'print.php' => 'Impresión de documentos', 'pdf_download.php' => 'Descarga de PDF',
                 'empresas.php' => 'Empresas', 'prueba_correo.php' => 'Prueba de correo', 'adjuntos.php' => 'Documentos adjuntos', 'notificaciones.php' => 'Notificaciones',
                 'respaldo.php' => 'Respaldo del sistema', 'mis_solicitudes.php' => 'Mis solicitudes', 'mis_recibos.php' => 'Mis recibos de pago', 'buscar.php' => 'Búsqueda', 'borradores.php' => 'Borradores'];
        foreach (MODULOS as $items) foreach ($items as $f => [, $label]) $mapa[$f] = $label;
    }
    return $mapa[$archivo] ?? (string)$archivo;
}

// Acciones de la bitácora → [etiqueta, color de Bootstrap]
const ACCIONES_BITACORA = [
    'LOGIN'           => ['Inicio de sesión',  'info'],
    'LOGIN_FALLIDO'   => ['Inicio fallido',    'danger'],
    'LOGOUT'          => ['Cierre de sesión',  'secondary'],
    'INSERT'          => ['Creación',          'success'],
    'UPDATE'          => ['Modificación',      'warning'],
    'DELETE'          => ['Eliminación',       'danger'],
    'IMPRIMIR'        => ['Impresión',         'primary'],
    'DESCARGAR_PDF'   => ['Descarga PDF',      'primary'],
    'ACCESO_DENEGADO' => ['Acceso denegado',   'dark'],
    'PASSWORD'        => ['Cambio de contraseña', 'warning'],
    'RECUPERAR'       => ['Restablecer contraseña', 'warning'],
    'BLOQUEO'         => ['Usuario bloqueado', 'danger'],
    'DESBLOQUEO'      => ['Usuario desbloqueado', 'info'],
    'REVISAR'         => ['Revisión',          'info'],
    'AUTORIZAR'       => ['Autorización',      'success'],
    'RECHAZAR'        => ['Rechazo',           'danger'],
    'ADJUNTAR'        => ['Documento adjuntado', 'success'],
    'QUITAR_ADJUNTO'  => ['Adjunto quitado',   'danger'],
    'RESPALDO'        => ['Respaldo descargado', 'dark'],
    'ACTIVACION'      => ['Enlace de activación', 'info'],
    'EXPORTAR'        => ['Exportación a Excel', 'success'],
    'DUPLICADO'       => ['Envío repetido bloqueado', 'secondary'],
];

// ── Solicitudes ────────────────────────────────────────────────────
// Módulos cuyos registros pertenecen a quien los crea o edita. Un puesto con
// "solo sus solicitudes" (roles.solo_propios) solo ve y edita las que creó o
// editó (registro_usuarios) y las hechas a su nombre (columna empleado).
//   tabla    → tabla del registro            empleado → columna del empleado al que corresponde
//   proveedor → columna del proveedor (consultor con usuario) al que corresponde, si la hay
//   docs     → tipos de print.php del registro (su id es el del registro)
//   refs     → parámetros que apuntan a otra solicitud (también deben ser propias)
const SOLICITUDES = [
    'compras_solicitud.php' => ['tabla' => 'solicitud_compra', 'empleado' => 'solicitante_id', 'docs' => ['sc', 'proceso'], 'refs' => [], 'proveedor' => 'proveedor_id'],
    'gastos_viajes.php'     => ['tabla' => 'gastos_viaje',     'empleado' => 'empleado_id',    'docs' => ['gv', 'gva', 'arv', 'ccv'], 'refs' => [], 'proveedor' => 'proveedor_id'],
    'gastos_solicitud.php'  => ['tabla' => 'solicitud_gastos', 'empleado' => 'empleado_id',    'docs' => ['sg', 'rv'],       'refs' => ['viaje_id' => 'gastos_viajes.php'], 'proveedor' => 'proveedor_id'],
    'vacaciones.php'        => ['tabla' => 'vacaciones',       'empleado' => 'empleado_id',    'docs' => ['vac'],            'refs' => []],
    'permisos.php'          => ['tabla' => 'permisos',         'empleado' => 'empleado_id',    'docs' => ['per'],            'refs' => []],
];

function rolLabel(string $rol): string {
    return roles()[$rol]['nombre'] ?? ucfirst(str_replace('_', ' ', $rol));
}

// ── Administradores de la empresa ──────────────────────────────────
// Acceso total: el puesto Administrador ('admin') o la casilla "Acceso total" del usuario
// (usuarios.acceso_total), que se da en Usuarios a quien ocupa otro puesto (p. ej. Director
// Ejecutivo): tiene los mismos permisos que el Administrador y en sus procesos figura su puesto.
// Nunca abre Empresas, el respaldo ni la prueba de correo: son solo del super administrador.
const SQL_ADMINISTRADOR = "(rol = 'admin' OR acceso_total = 1)";

function tieneAccesoTotal(): bool {
    return ($_SESSION['usuario_rol'] ?? '') === 'admin' || !empty($_SESSION['acceso_total']) || esSuperadmin();
}

/** ¿El usuario $uid (activo) tiene acceso total? Por su puesto Administrador o por la casilla. */
function esAdministradorUsuario(int $uid, bool $refrescar = false): bool {
    static $cache = [];
    if ($refrescar) $cache = [];
    if (!$uid || empty($GLOBALS['pdo'])) return false;
    if (array_key_exists($uid, $cache)) return $cache[$uid];
    $s = $GLOBALS['pdo']->prepare("SELECT * FROM usuarios WHERE id = ? AND activo = 1");
    $s->execute([$uid]);
    $u = $s->fetch();
    return $cache[$uid] = $u && ($u['rol'] === 'admin' || !empty($u['acceso_total']));
}

// Carga en la sesión los módulos permitidos al rol y sus opciones (se refresca en cada petición)
function cargarPermisos(PDO $pdo, string $rol): void {
    $s = $pdo->prepare("SELECT modulo FROM rol_modulos WHERE rol = ?");
    $s->execute([$rol]);
    $_SESSION['modulos'] = $s->fetchAll(PDO::FETCH_COLUMN);
    $s = $pdo->prepare("SELECT solo_propios FROM roles WHERE clave = ?");
    $s->execute([$rol]);
    $_SESSION['solo_propios'] = (bool)$s->fetchColumn();
    unset($_SESSION['rol_aprueba']);   // antes de 1.31.0: aprobar era del puesto; ahora, facultades de cada usuario
    if (function_exists('facultadesUsuario')) facultadesUsuario(0, true);
}

// ¿El usuario solo puede ver y editar sus propias solicitudes?
function soloRegistrosPropios(): bool {
    return !tieneAccesoTotal() && !empty($_SESSION['solo_propios']);
}

/**
 * Condición SQL que limita una consulta de un módulo de solicitudes a las del usuario.
 * Devuelve [sql, params]; sin restricción → ['1=1', []].
 */
function filtroPropios(string $modulo, string $alias): array {
    if (!soloRegistrosPropios() || !isset(SOLICITUDES[$modulo])) return ['1=1', []];
    $def = SOLICITUDES[$modulo];
    $params = [$def['tabla'], (int)$_SESSION['usuario_id'], (int)($_SESSION['empleado_id'] ?? 0) ?: -1];
    // Consultor: también lo que está a nombre de su proveedor
    $deProveedor = '';
    if (isset($def['proveedor'])) { $deProveedor = " OR {$alias}.{$def['proveedor']} = ?"; $params[] = (int)($_SESSION['proveedor_id'] ?? 0) ?: -1; }
    return ["({$alias}.id IN (SELECT registro_id FROM registro_usuarios WHERE tabla = ? AND usuario_id = ?)
              OR {$alias}.{$def['empleado']} = ?$deProveedor)", $params];
}

function esRegistroPropio(PDO $pdo, string $modulo, int $id): bool {
    if (!soloRegistrosPropios() || !isset(SOLICITUDES[$modulo])) return true;
    [$cond, $params] = filtroPropios($modulo, 't');
    $s = $pdo->prepare("SELECT 1 FROM " . SOLICITUDES[$modulo]['tabla'] . " t WHERE t.id = ? AND $cond");
    $s->execute(array_merge([$id], $params));
    return (bool)$s->fetchColumn();
}

// Anota que el usuario creó (si nadie lo había hecho) o editó la solicitud / el proceso
function registrarParticipacion(PDO $pdo, string $modulo, int $id): void {
    $tabla = PROCESOS[$modulo]['tabla'] ?? EDICION_PROCESOS[$modulo]['tabla'] ?? null;
    if (!$id || !$tabla || empty($_SESSION['usuario_id'])) return;
    $s = $pdo->prepare("SELECT COUNT(*) FROM registro_usuarios WHERE tabla = ? AND registro_id = ?");
    $s->execute([$tabla, $id]);
    $pdo->prepare("INSERT IGNORE INTO registro_usuarios (tabla, registro_id, usuario_id, participacion) VALUES (?,?,?,?)")
        ->execute([$tabla, $id, $_SESSION['usuario_id'], $s->fetchColumn() ? 'editor' : 'creador']);
}

/** Nombre del firmante #1 a mostrar en un formulario: el ya fijado en la solicitud o quien la llena. */
function firmante1Nombre(PDO $pdo, int $empleadoId = 0): string {
    $empleadoId = $empleadoId ?: (int)($_SESSION['empleado_id'] ?? 0);
    if ($empleadoId) {
        $s = $pdo->prepare("SELECT CONCAT(nombre,' ',apellidos) FROM empleados WHERE id = ?");
        $s->execute([$empleadoId]);
        if ($n = $s->fetchColumn()) return $n;
    }
    return $_SESSION['usuario_nombre'] ?? '';
}

// ── Beneficiario de un anticipo o de una liquidación/reembolso ──────
// Un empleado o un proveedor (consultores que no son empleados): gastos_viaje y solicitud_gastos
// tienen empleado_id y proveedor_id, y se usa uno de los dos. Formulario: includes/beneficiario_gasto.php
const SQL_BENEFICIARIO_GASTO = "COALESCE(CONCAT(e.nombre,' ',e.apellidos), pr.nombre)";
function joinBeneficiarioGasto(string $alias): string {
    return "LEFT JOIN empleados e ON e.id = $alias.empleado_id LEFT JOIN proveedores pr ON pr.id = $alias.proveedor_id";
}
/** Beneficiario elegido en el formulario: [empleado_id, proveedor_id], uno de los dos (si falta, responde el error). */
function beneficiarioGastoDelFormulario(PDO $pdo): array {
    // Un consultor (usuario de un proveedor) solo pide a su propio nombre
    if (!empty($_SESSION['proveedor_id'])) return [null, (int)$_SESSION['proveedor_id']];
    $esProveedor = ($_POST['beneficiario_tipo'] ?? 'empleado') === 'proveedor';
    $id = (int)($_POST[$esProveedor ? 'proveedor_id' : 'empleado_id'] ?? 0);
    $s = $pdo->prepare('SELECT 1 FROM ' . ($esProveedor ? 'proveedores' : 'empleados') . ' WHERE id = ?');
    $s->execute([$id]);
    if (!$s->fetchColumn()) jsonErr($esProveedor ? 'Seleccione el proveedor o consultor.' : 'Seleccione el empleado.');
    return $esProveedor ? [null, $id] : [$id, null];
}

// ── Solicitante de una solicitud de compra ─────────────────────────
// Un empleado o un consultor con usuario (proveedor de categoría Consultor con usuario activo):
// solicitud_compra tiene solicitante_id y proveedor_id, y se usa uno de los dos. En el formulario,
// una sola lista cuyos valores son "e:<id>" (empleado) o "p:<id>" (consultor).
const SQL_SOLICITANTE_COMPRA = "COALESCE(CONCAT(e.nombre,' ',e.apellidos), pr.nombre)";
function joinSolicitanteCompra(string $alias): string {
    return "LEFT JOIN empleados e ON e.id = $alias.solicitante_id LEFT JOIN proveedores pr ON pr.id = $alias.proveedor_id";
}
/** Consultores con usuario activo [id, nombre]; $actual (el ya guardado) sale aunque ya no lo tenga. */
function consultoresConUsuario(PDO $pdo, int $actual = 0): array {
    $s = $pdo->prepare("SELECT p.id, p.nombre FROM proveedores p
        WHERE (p.categoria = 'consultor' AND p.activo = 1 AND EXISTS (SELECT 1 FROM usuarios u WHERE u.proveedor_id = p.id AND u.activo = 1))
           OR p.id = ? ORDER BY p.nombre");
    $s->execute([$actual]);
    return $s->fetchAll();
}
/** Solicitante elegido en el formulario: [solicitante_id, proveedor_id], uno de los dos (si falta, responde el error). */
function solicitanteCompraDelFormulario(PDO $pdo, int $registroId = 0): array {
    // Un consultor (usuario de un proveedor) solo pide a su propio nombre
    if (!empty($_SESSION['proveedor_id'])) return [null, (int)$_SESSION['proveedor_id']];
    [$tipo, $id] = array_pad(explode(':', (string)($_POST['solicitante'] ?? ''), 2), 2, '');
    $id = (int)$id;
    if ($tipo === 'p') {
        $actual = 0;
        if ($registroId) {
            $s = $pdo->prepare("SELECT proveedor_id FROM solicitud_compra WHERE id = ?");
            $s->execute([$registroId]);
            $actual = (int)$s->fetchColumn();
        }
        if (!in_array($id, array_map('intval', array_column(consultoresConUsuario($pdo, $actual), 'id')), true)) jsonErr('Seleccione un consultor con usuario del sistema.');
        return [null, $id];
    }
    $s = $pdo->prepare('SELECT 1 FROM empleados WHERE id = ?');
    $s->execute([$id]);
    if ($tipo !== 'e' || !$s->fetchColumn()) jsonErr('Seleccione el solicitante.');
    return [$id, null];
}

// ── Proyectos de una solicitud ─────────────────────────────────────
// Un consultor (usuario de un proveedor) solo elige los proyectos que se le asignaron en
// Proveedores (proveedor_proyectos); si tiene alguno, debe elegirlo (no hay "General").
// Los demás usuarios eligen cualquier proyecto activo.

/** Ids de los proyectos asignados al consultor de la sesión; null si el usuario no es consultor. */
function proyectosDelConsultor(PDO $pdo): ?array {
    $prov = (int)($_SESSION['proveedor_id'] ?? 0);
    if (!$prov) return null;
    $s = $pdo->prepare("SELECT proyecto_id FROM proveedor_proyectos WHERE proveedor_id = ?");
    $s->execute([$prov]);
    return array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
}

/** Proyectos para la lista del formulario. $actual: el ya guardado en el registro, se muestra aunque ya no esté disponible. */
function proyectosDisponibles(PDO $pdo, $actual = null): array {
    $asignados = proyectosDelConsultor($pdo);
    $filtro = $asignados === null ? "estado = 'activo'"
        : ($asignados ? "estado = 'activo' AND id IN (" . implode(',', $asignados) . ')' : '0');
    $s = $pdo->prepare("SELECT id, nombre FROM proyectos WHERE ($filtro) OR id = ? ORDER BY nombre");
    $s->execute([(int)$actual]);
    return $s->fetchAll();
}

/** ¿La lista ofrece "General" (sin proyecto)? No a un consultor con proyectos asignados. */
function proyectoGeneralPermitido(PDO $pdo): bool {
    return !proyectosDelConsultor($pdo);
}

/** <option> de la lista de proyectos de una solicitud (con "General" o, para un consultor con proyectos, "Seleccione"). */
function opcionesProyecto(PDO $pdo, $actual = null, string $general = '-- General --'): string {
    $html = '<option value="">' . htmlspecialchars(proyectoGeneralPermitido($pdo) ? $general : '-- Seleccione el proyecto --') . '</option>';
    foreach (proyectosDisponibles($pdo, $actual) as $p) {
        $html .= '<option value="' . (int)$p['id'] . '"' . ((int)$actual === (int)$p['id'] ? ' selected' : '') . '>' . htmlspecialchars($p['nombre']) . '</option>';
    }
    return $html;
}

/** Proyecto elegido en el formulario, validado para el usuario (si no puede usarlo, responde el error). */
function proyectoDelFormulario(PDO $pdo, string $tabla, int $registroId) {
    $id = (int)($_POST['proyecto_id'] ?? 0) ?: null;
    if (proyectosDelConsultor($pdo) === null) return $id;
    $actual = null;
    if ($registroId) {
        $s = $pdo->prepare("SELECT proyecto_id FROM `$tabla` WHERE id = ?");
        $s->execute([$registroId]);
        $actual = $s->fetchColumn() ?: null;
    }
    if ($id === null) {
        if (!proyectoGeneralPermitido($pdo)) jsonErr('Seleccione el proyecto.');
        return null;
    }
    if (!in_array($id, array_map('intval', array_column(proyectosDisponibles($pdo, $actual), 'id')), true)) {
        jsonErr('Ese proyecto no está asignado a usted. Pida al administrador que se lo asigne en Proveedores.');
    }
    return $id;
}

// Bloquea abrir, editar, aprobar o imprimir solicitudes ajenas (roles con "solo sus solicitudes")
function verificarRegistrosPropios(PDO $pdo, string $script): void {
    $denegar = function (string $detalle) use ($pdo, $script) {
        registrarEvento($pdo, 'ACCESO_DENEGADO', ['resultado' => 'error', 'detalle' => $detalle]);
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') {
            http_response_code(403);
            header('Content-Type: application/json');
            die(json_encode(['success' => false, 'message' => 'Solo puede ver y editar sus propias solicitudes.']));
        }
        if (isset(SOLICITUDES[$script])) { header('Location: ' . BASE_URL . $script); exit; }
        http_response_code(403);
        die('No tiene permiso para ver este documento.');
    };

    if (isset(SOLICITUDES[$script])) {
        $datos = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
        if (($datos['_action'] ?? '') === 'cambiar_estado') $denegar("Intentó cambiar el estado de una solicitud en $script");
        $id = (int)($datos['id'] ?? 0);
        if ($id && !esRegistroPropio($pdo, $script, $id)) $denegar("Intentó abrir la solicitud #$id de $script");
        foreach (SOLICITUDES[$script]['refs'] as $param => $modRef) {
            $ref = (int)($datos[$param] ?? 0);
            if ($ref && !esRegistroPropio($pdo, $modRef, $ref)) $denegar("Intentó usar la solicitud #$ref de $modRef");
        }
    } elseif (in_array($script, ['print.php', 'pdf_download.php'], true)) {
        $tipo = $_GET['tipo'] ?? '';
        foreach (SOLICITUDES as $mod => $def) {
            if (in_array($tipo, $def['docs'], true) && !esRegistroPropio($pdo, $mod, (int)($_GET['id'] ?? 0))) {
                $denegar("Intentó imprimir el documento $tipo #" . (int)($_GET['id'] ?? 0));
            }
        }
    }
}

function puedeAcceder(string $pagina): bool {
    if (in_array($pagina, PAGINAS_LIBRES, true)) return true;
    if (in_array($pagina, PAGINAS_SUPERADMIN, true)) return esSuperadmin();
    if (tieneAccesoTotal()) return true;
    if (in_array($pagina, MODULOS_SOLO_ADMIN, true)) return false;
    // Módulos de procesos de quien le delegó sus aprobaciones (config/aprobaciones.php)
    return in_array($pagina, $_SESSION['modulos'] ?? [], true) || accesoPorDelegacion($pagina);
}

function puedeVerDocumento(string $tipo): bool {
    foreach (DOCUMENTOS_MODULO[$tipo] ?? [] as $modulo) {
        if (puedeAcceder($modulo)) return true;
    }
    return false;
}

// ── Recibos propios (mis_recibos.php) ──────────────────────────────
// Todo usuario vinculado a un empleado ve SOLO su propio recibo de las planillas pagadas, aunque
// su puesto no tenga acceso a los módulos de planillas: print.php / pdf_download.php con el tipo
// de recibo, el id de la planilla y ?emp_id= igual a su propio empleado. No abre la planilla,
// otros documentos de ella ni el recibo de otro empleado.
const RECIBOS_PROPIOS = [
    'plv' => ['tabla' => 'planilla_periodos',   'detalle' => 'planilla_detalle',            'fk' => 'periodo_id'],
    'pbv' => ['tabla' => 'planilla_beneficios', 'detalle' => 'planilla_beneficios_detalle', 'fk' => 'beneficio_id'],
    'pav' => ['tabla' => 'planilla_asignacion', 'detalle' => 'planilla_asignacion_detalle', 'fk' => 'asignacion_id'],
];

/** ¿Es el recibo del propio empleado del usuario, de una planilla pagada en la que aparece? */
function esReciboPropio(PDO $pdo, string $tipo, int $id, $empIdPedido): bool {
    $emp = (int)($_SESSION['empleado_id'] ?? 0);
    // emp_id exacto (sin "5abc" ni vacío): el recibo se filtra por ese empleado
    if (!isset(RECIBOS_PROPIOS[$tipo]) || !$emp || !$id || (string)$empIdPedido !== (string)$emp) return false;
    $r = RECIBOS_PROPIOS[$tipo];
    $s = $pdo->prepare("SELECT 1 FROM `{$r['tabla']}` t JOIN `{$r['detalle']}` d ON d.`{$r['fk']}` = t.id
                        WHERE t.id = ? AND t.estado = 'pagada' AND d.empleado_id = ? LIMIT 1");
    $s->execute([$id, $emp]);
    return (bool)$s->fetchColumn();
}

/** ¿Puede abrir este documento de print.php / pdf_download.php? Por su módulo o por ser su recibo. */
function puedeImprimirDocumento(PDO $pdo, string $tipo, int $id): bool {
    return puedeVerDocumento($tipo) || esReciboPropio($pdo, $tipo, $id, $_GET['emp_id'] ?? null);
}

// Página de inicio: Mis solicitudes para quien solo ve las suyas; si no, la primera página
// permitida en el orden del menú (Mis solicitudes si no tiene módulos)
function paginaInicio(): string {
    if (soloRegistrosPropios()) return 'mis_solicitudes.php';
    foreach (MODULOS as $items) {
        foreach (array_keys($items) as $modulo) {
            if (puedeAcceder($modulo)) return $modulo;
        }
    }
    return 'mis_solicitudes.php';
}

/**
 * Página a la que se va al iniciar sesión: la de ?ir= (enlace de un correo de notificación o
 * página que se abrió con la sesión vencida) si es del sistema, de esta empresa (?e=) y el
 * usuario puede abrirla; si no, su página de inicio.
 */
function destinoTrasLogin(int $empresaId): string {
    $ir = (string)($_GET['ir'] ?? '');
    $e  = (int)($_GET['e'] ?? $empresaId);
    if ($e === $empresaId && preg_match('/^([a-z_]+\.php)(\?[\w=&%.\-]*)?$/', $ir, $m)
        && !in_array($m[1], ['index.php', 'login.php', 'logout.php', 'sesion.php', 'notificaciones.php'], true) && puedeAcceder($m[1])) return $ir;
    return paginaInicio();
}

function cerrarSesionYSalir() {
    // Se conserva el aviso para el login (p. ej. "su sesión se cerró por inactividad")
    $aviso = $_SESSION['aviso_login'] ?? null;
    $_SESSION = $aviso ? ['aviso_login' => $aviso] : [];
    if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') {
        http_response_code(401);
        header('Content-Type: application/json');
        die(json_encode(['success' => false, 'sesion_expirada' => true,
            'message' => $aviso ?? 'Su sesión terminó. Ingrese de nuevo.'], JSON_UNESCAPED_UNICODE));
    }
    // Al entrar de nuevo se vuelve a la página que se intentaba abrir
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $ir = $_SERVER['REQUEST_METHOD'] === 'GET' && !in_array($script, ['index.php', 'login.php', 'logout.php'], true)
        ? '?' . http_build_query(['ir' => $script . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : '')]) : '';
    header('Location: ' . BASE_URL . 'login.php' . $ir);
    exit;
}

function requireLogin() {
    // Sin empresa en sesión (o sesiones anteriores al modo multiempresa) → login
    if (!isset($_SESSION['usuario_id'], $_SESSION['empresa_id']) || empty($GLOBALS['pdo'])) {
        cerrarSesionYSalir();
    }
    // Refresca rol y estado desde la BD: un cambio de rol, una baja o la
    // desactivación de la empresa aplican de inmediato.
    // (*: acceso_total puede faltar hasta correr actualizar_bd.php)
    $s = $GLOBALS['pdo']->prepare("SELECT * FROM usuarios WHERE id=?");
    $s->execute([$_SESSION['usuario_id']]);
    $u = $s->fetch();
    if (!$u || !$u['activo']) cerrarSesionYSalir();

    $s = $GLOBALS['pdoMaster']->prepare(
        "SELECT a.superadmin, e.activo, e.nombre FROM accesos a JOIN empresas e ON e.id = a.empresa_id
         WHERE a.email = ? AND a.empresa_id = ?");
    $s->execute([$u['email'], $_SESSION['empresa_id']]);
    $a = $s->fetch();
    if (!$a || !$a['activo']) cerrarSesionYSalir();

    $_SESSION['usuario_rol']    = $u['rol'];
    $_SESSION['acceso_total']   = !empty($u['acceso_total']);
    $_SESSION['es_superadmin']  = (bool)$a['superadmin'];
    $_SESSION['empresa_nombre'] = $a['nombre'];
    $_SESSION['empleado_id']    = $u['empleado_id'] ? (int)$u['empleado_id'] : null;
    $_SESSION['proveedor_id']   = $u['proveedor_id'] ? (int)$u['proveedor_id'] : null;   // consultor (proveedores.php)
    cargarPermisos($GLOBALS['pdo'], $u['rol']);

    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $esAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
    $esPost = $_SERVER['REQUEST_METHOD'] === 'POST';

    // Contraseña inicial (usuarios creados desde Empleados): debe cambiarla antes de seguir
    if ($u['debe_cambiar_password'] && !in_array($script, ['perfil.php', 'logout.php'], true)) {
        if ($esPost) registrarEvento($GLOBALS['pdo'], 'ACCESO_DENEGADO', ['resultado' => 'error', 'detalle' => "Intentó usar $script sin cambiar su contraseña inicial"]);
        if ($esAjax) {
            http_response_code(403);
            header('Content-Type: application/json');
            die(json_encode(['success' => false, 'message' => 'Debe cambiar su contraseña inicial en Mi Perfil.']));
        }
        header('Location: ' . BASE_URL . 'perfil.php?cambiar=1');
        exit;
    }

    if (!puedeAcceder($script)) {
        registrarEvento($GLOBALS['pdo'], 'ACCESO_DENEGADO', ['resultado' => 'error', 'detalle' => 'Intentó abrir ' . $script]);
        if ($esAjax) {
            http_response_code(403);
            header('Content-Type: application/json');
            die(json_encode(['success' => false, 'message' => 'No tiene permiso para este módulo.']));
        }
        header('Location: ' . BASE_URL . paginaInicio());
        exit;
    }

    // ?action=ver&id=… de un proceso que no existe (o con su número en vez del id): config/edicion.php
    verificarRegistroAbierto($GLOBALS['pdo'], $script);
    if (soloRegistrosPropios()) verificarRegistrosPropios($GLOBALS['pdo'], $script);

    // Mismo envío repetido en pocos segundos (varios clics en Guardar): no se ejecuta (config/envios.php).
    // Antes de la bitácora: el rechazo ya deja su propio evento
    if ($esPost) controlarEnvioDuplicado($GLOBALS['pdo'], $script);

    // Bitácora: toda acción enviada (POST) se registra al terminar la petición, con su resultado
    static $bitacoraLista = false;
    if (!$bitacoraLista && $esPost) {
        $bitacoraLista = true;
        register_shutdown_function('registrarPeticion');
    }

    // Procesos históricos: no se editan ni eliminan (config/historico.php)
    verificarHistorico($GLOBALS['pdo'], $script);
    // Editar o eliminar procesos: rangos superiores, nunca quien los creó (config/edicion.php)
    verificarEdicion($GLOBALS['pdo'], $script);

    // Al ver un proceso: su orden de pago (o, en una orden de pago, su proceso de origen)
    if (!$esPost && ($_GET['action'] ?? '') === 'ver' && (int)($_GET['id'] ?? 0)) {
        $GLOBALS['enlaces_orden_pago'] = enlacesOrdenPago($GLOBALS['pdo'], $script, (int)$_GET['id']);
        if (isset(PROCESOS[$script])) marcarNotificacionesLeidas($GLOBALS['pdo'], PROCESOS[$script]['tabla'], (int)$_GET['id']);
    }

    // Acción que genera orden de pago: se guarda el estado previo para revertir si la OP falla
    // (config/correlativos.php). Antes del flujo: "autorizar" una OC termina en validarFlujoAprobacion
    if ($esPost) prepararOrdenPago($GLOBALS['pdo'], $script);
    // Flujo Creado → Revisado → Autorizado (config/aprobaciones.php)
    if ($esPost && isset(PROCESOS[$script])) validarFlujoAprobacion($GLOBALS['pdo'], $script);

    // Impresión / descarga de documentos (pdf_download.php incluye print.php: se registra una vez)
    static $impresionRegistrada = false;
    // (no el autoguardado de lo escrito en pantalla: print.php, guardar_impreso / descartar_impreso)
    if (!$impresionRegistrada && in_array($script, ['print.php', 'pdf_download.php'], true)
        && !($esPost && in_array($_POST['_action'] ?? '', ['guardar_impreso', 'descartar_impreso'], true))) {
        $impresionRegistrada = true;
        registrarEvento($GLOBALS['pdo'], $script === 'pdf_download.php' ? 'DESCARGAR_PDF' : 'IMPRIMIR', [
            'tabla' => $_GET['tipo'] ?? null, 'registro_id' => (int)($_GET['id'] ?? 0) ?: null,
            'detalle' => 'Documento: ' . http_build_query($_GET),
        ]);
    }
}

function isLoggedIn() {
    return isset($_SESSION['usuario_id']);
}

function currentUser() {
    return [
        'id'     => $_SESSION['usuario_id'] ?? null,
        'nombre' => $_SESSION['usuario_nombre'] ?? '',
        'rol'    => $_SESSION['usuario_rol'] ?? '',
        'email'  => $_SESSION['usuario_email'] ?? '',
        'foto'   => $_SESSION['usuario_foto']  ?? '',
    ];
}

function hasRole(array $roles) {
    return in_array($_SESSION['usuario_rol'] ?? '', $roles);
}

// Super administrador: gestiona las empresas dadas de alta en Proscala
function esSuperadmin(): bool {
    return !empty($_SESSION['es_superadmin']);
}

// ¿El correo ya está registrado en esa empresa? (un correo puede estar en varias empresas)
function emailEnUso(PDO $pdoMaster, string $email, int $empresaId, string $exceptoEmail = ''): bool {
    $s = $pdoMaster->prepare("SELECT 1 FROM accesos WHERE email = ? AND empresa_id = ? AND email <> ?");
    $s->execute([$email, $empresaId, $exceptoEmail]);
    return (bool)$s->fetchColumn();
}

// ── Activación de cuentas nuevas por correo ─────────────────────────
// Un usuario nuevo (desde Empleados o Usuarios) se crea sin contraseña conocida y con
// pendiente_activacion = 1; recibe un enlace (tabla recuperaciones de la base central, motivo
// 'activar', válido DIAS_ACTIVACION días) para crear su contraseña en recuperar.php. Los usuarios
// creados antes de la versión 1.8 conservan su contraseña inicial (número de identidad).
const DIAS_ACTIVACION = 7;

/** Contraseña que nadie conoce, para un usuario que aún no activa su cuenta. */
function claveSinActivar(): string {
    return password_hash(bin2hex(random_bytes(24)), PASSWORD_BCRYPT);
}

/** Envía (o reenvía) el enlace de activación a un usuario. true o el motivo del fallo. */
function enviarActivacion(PDO $pdo, PDO $pdoMaster, int $empresaId, int $usuarioId) {
    require_once __DIR__ . '/correo.php';
    $s = $pdo->prepare("SELECT id, nombre, email FROM usuarios WHERE id = ? AND activo = 1");
    $s->execute([$usuarioId]);
    if (!$u = $s->fetch()) return 'El usuario no existe o está inactivo.';
    $s = $pdoMaster->prepare("SELECT nombre, rtn FROM empresas WHERE id = ?");
    $s->execute([$empresaId]);
    $emp = $s->fetch() ?: ['nombre' => '', 'rtn' => ''];

    $token = bin2hex(random_bytes(32));
    // Un solo enlace vigente por usuario: los anteriores (activación o recuperación) dejan de servir
    $pdoMaster->prepare("UPDATE recuperaciones SET usado_en = NOW() WHERE email = ? AND empresa_id = ? AND usado_en IS NULL")
        ->execute([$u['email'], $empresaId]);
    $pdoMaster->prepare("INSERT INTO recuperaciones (empresa_id, email, token_hash, motivo, expira, ip)
                         VALUES (?,?,?,'activar', NOW() + INTERVAL " . DIAS_ACTIVACION . " DAY, ?)")
        ->execute([$empresaId, $u['email'], hash('sha256', $token), $_SERVER['REMOTE_ADDR'] ?? '']);
    $h = fn($x) => htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8');
    $html = plantillaCorreo('Active su cuenta de Proscala',
        '<p>Hola ' . $h($u['nombre']) . ',</p>'
        . '<p>Se creó su usuario en el sistema de <strong>' . $h($emp['nombre']) . '</strong>. Para empezar, cree su contraseña con el botón de abajo.</p>'
        . '<p>Después ingrese con estos datos:</p>'
        . '<p style="margin:0 0 12px;padding:10px 14px;background:#f0f4f8;border-radius:8px">RTN de la empresa: <strong>' . $h($emp['rtn']) . '</strong><br>'
        . 'Correo: <strong>' . $h($u['email']) . '</strong></p>'
        . '<p>El enlace vence en ' . DIAS_ACTIVACION . ' días y sirve una sola vez. Si vence, pida uno nuevo con "¿Olvidó su contraseña?" en la pantalla de ingreso.</p>',
        'Crear mi contraseña', urlAbsoluta('recuperar.php?token=' . $token));
    $envio = enviarCorreo($u['email'], 'Proscala: active su cuenta', $html);
    registrarEvento($pdo, 'ACTIVACION', ['tabla' => 'usuarios', 'registro_id' => $u['id'], 'resultado' => $envio === true ? 'ok' : 'error',
        'detalle' => $envio === true ? "Enlace de activación enviado a {$u['email']}" : "No se pudo enviar el enlace de activación a {$u['email']}: $envio"]);
    return $envio;
}

// ── Usuarios de empleados ──────────────────────────────────────────
// Cada empleado con correo tiene un usuario vinculado (usuarios.empleado_id), con rol
// Empleado, que activa su cuenta con el enlace que recibe por correo (enviarActivacion).
// Si el correo ya era de un usuario (p. ej. un administrador), solo se vincula.
// Devuelve 'creado', 'creado_sin_correo' (no se pudo enviar el enlace), 'vinculado',
// 'actualizado' o el motivo por el que no se pudo.
function sincronizarUsuarioEmpleado(PDO $pdo, PDO $pdoMaster, int $empresaId, int $empleadoId): string {
    $s = $pdo->prepare("SELECT id, nombre, apellidos, identidad, email, activo FROM empleados WHERE id=?");
    $s->execute([$empleadoId]);
    if (!$e = $s->fetch()) return 'Empleado no encontrado';
    $email  = trim((string)$e['email']);
    $nombre = trim($e['nombre'] . ' ' . $e['apellidos']);
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return "Correo inválido ($email)";

    // Ya tiene usuario: se mantienen correo, nombre y estado al día
    $s = $pdo->prepare("SELECT * FROM usuarios WHERE empleado_id=?");
    $s->execute([$empleadoId]);
    if ($u = $s->fetch()) {
        if ($email !== '' && strcasecmp($email, $u['email']) !== 0) {
            if (emailEnUso($pdoMaster, $email, $empresaId, $u['email'])) return "El correo $email ya pertenece a otro usuario";
            $pdo->prepare("UPDATE usuarios SET email=? WHERE id=?")->execute([$email, $u['id']]);
            $pdoMaster->prepare("UPDATE accesos SET email=? WHERE email=? AND empresa_id=?")->execute([$email, $u['email'], $empresaId]);
        }
        // La baja del empleado desactiva su usuario; a un Administrador (puesto o acceso total) nunca: se gestiona en Usuarios
        $activo = $u['rol'] === 'admin' || !empty($u['acceso_total']) ? (int)$u['activo'] : (int)$e['activo'];
        $pdo->prepare("UPDATE usuarios SET nombre=?, activo=? WHERE id=?")->execute([$nombre, $activo, $u['id']]);
        return 'actualizado';
    }

    if ($email === '') return 'Sin correo';
    $s = $pdo->prepare("SELECT id, empleado_id, proveedor_id FROM usuarios WHERE email=?");
    $s->execute([$email]);
    if ($x = $s->fetch()) {
        if ($x['empleado_id']) return "El correo $email ya es el usuario de otro empleado";
        if ($x['proveedor_id']) return "El correo $email ya es el usuario de un consultor (Proveedores)";
        $pdo->prepare("UPDATE usuarios SET empleado_id=? WHERE id=?")->execute([$empleadoId, $x['id']]);
        return 'vinculado';
    }
    if (!$e['activo']) return 'Empleado inactivo';
    if (emailEnUso($pdoMaster, $email, $empresaId)) return "El correo $email ya está registrado en la empresa";

    $pdoMaster->prepare("INSERT INTO accesos (email, empresa_id) VALUES (?,?)")->execute([$email, $empresaId]);
    try {
        $pdo->prepare("INSERT INTO usuarios (nombre, email, password, pendiente_activacion, rol, empleado_id, activo)
                       VALUES (?,?,?,1,'empleado',?,1)")
            ->execute([$nombre, $email, claveSinActivar(), $empleadoId]);
    } catch (PDOException $ex) {
        $pdoMaster->prepare("DELETE FROM accesos WHERE email=? AND empresa_id=?")->execute([$email, $empresaId]);
        return 'No se pudo crear: ' . $ex->getMessage();
    }
    return enviarActivacion($pdo, $pdoMaster, $empresaId, (int)$pdo->lastInsertId()) === true ? 'creado' : 'creado_sin_correo';
}

// ── Usuarios de consultores ───────────────────────────────────────
// Un proveedor de categoría Consultor puede tener un usuario (usuarios.proveedor_id) con el puesto
// Consultor: entra con su correo y solo ve y pide sus anticipos y liquidaciones (SOLICITUDES →
// proveedor). Sin contraseña inicial recibe el enlace de activación por correo; con ella, debe
// cambiarla al entrar. Quitar el acceso, darlo de baja o cambiarle la categoría desactiva el usuario.
const CATEGORIAS_PROVEEDOR = ['bienes' => 'Bienes', 'servicios' => 'Servicios', 'ambos' => 'Ambos', 'consultor' => 'Consultores'];
const ROL_CONSULTOR = 'consultor';

/**
 * Deja el usuario del consultor $proveedorId como corresponde. Devuelve [true, mensaje] o
 * [false, motivo]. $clave: contraseña inicial ('' = enlace de activación o la que ya tiene).
 */
function sincronizarUsuarioProveedor(PDO $pdo, PDO $pdoMaster, int $empresaId, int $proveedorId, bool $acceso, string $clave = ''): array {
    $s = $pdo->prepare("SELECT id, nombre, email, categoria, activo FROM proveedores WHERE id = ?");
    $s->execute([$proveedorId]);
    if (!$p = $s->fetch()) return [false, 'Proveedor no encontrado.'];
    $s = $pdo->prepare("SELECT id, email, activo, pendiente_activacion FROM usuarios WHERE proveedor_id = ?");
    $s->execute([$proveedorId]);
    $u = $s->fetch() ?: null;

    if (!$acceso || $p['categoria'] !== 'consultor' || !$p['activo']) {
        if ($u && $u['activo']) {
            $pdo->prepare("UPDATE usuarios SET activo = 0 WHERE id = ?")->execute([$u['id']]);
            return [true, 'Se desactivó su usuario del sistema.'];
        }
        return [true, ''];
    }
    $email = trim((string)$p['email']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return [false, 'Para darle acceso al sistema, escriba un correo válido: es su usuario.'];
    if ($clave !== '') {
        if (mb_strlen($clave) < MIN_PASSWORD) return [false, 'La contraseña inicial debe tener al menos ' . MIN_PASSWORD . ' caracteres.'];
        if (!preg_match('/[A-Za-zÁÉÍÓÚÑáéíóúñ]/u', $clave) || !preg_match('/\d/', $clave)) return [false, 'La contraseña inicial debe combinar letras y números.'];
    }
    // Con contraseña puesta aquí: la cambia al entrar (como las que pone el Administrador)
    $conClave = fn(int $id) => $pdo->prepare("UPDATE usuarios SET password = ?, pendiente_activacion = 0, debe_cambiar_password = 1 WHERE id = ?")
        ->execute([password_hash($clave, PASSWORD_BCRYPT), $id]);

    if ($u) {
        if (strcasecmp($email, $u['email']) !== 0) {
            if (emailEnUso($pdoMaster, $email, $empresaId, $u['email'])) return [false, "El correo $email ya pertenece a otro usuario de la empresa."];
            $pdo->prepare("UPDATE usuarios SET email = ? WHERE id = ?")->execute([$email, $u['id']]);
            $pdoMaster->prepare("UPDATE accesos SET email = ? WHERE email = ? AND empresa_id = ?")->execute([$email, $u['email'], $empresaId]);
        }
        $pdo->prepare("UPDATE usuarios SET nombre = ?, activo = 1 WHERE id = ?")->execute([$p['nombre'], $u['id']]);
        if ($clave !== '') { $conClave((int)$u['id']); return [true, 'Usuario actualizado con la nueva contraseña inicial (deberá cambiarla al entrar).']; }
        return [true, $u['activo'] ? 'Usuario actualizado.' : 'Se reactivó su usuario del sistema.'];
    }

    if (emailEnUso($pdoMaster, $email, $empresaId)) return [false, "El correo $email ya pertenece a otro usuario de la empresa."];
    $rol = isset(roles()[ROL_CONSULTOR]) ? ROL_CONSULTOR : 'empleado';
    $pdoMaster->prepare("INSERT INTO accesos (email, empresa_id) VALUES (?,?)")->execute([$email, $empresaId]);
    try {
        $pdo->prepare("INSERT INTO usuarios (nombre, email, password, pendiente_activacion, rol, proveedor_id, activo) VALUES (?,?,?,1,?,?,1)")
            ->execute([$p['nombre'], $email, claveSinActivar(), $rol, $proveedorId]);
    } catch (PDOException $ex) {
        $pdoMaster->prepare("DELETE FROM accesos WHERE email = ? AND empresa_id = ?")->execute([$email, $empresaId]);
        return [false, 'No se pudo crear el usuario: ' . $ex->getMessage()];
    }
    $nuevo = (int)$pdo->lastInsertId();
    registrarEvento($pdo, 'INSERT', ['tabla' => 'usuarios', 'registro_id' => $nuevo, 'detalle' => "Usuario del consultor {$p['nombre']} ($email), puesto " . rolLabel($rol)]);
    if ($clave !== '') { $conClave($nuevo); return [true, "Se creó su usuario ($email) con la contraseña inicial; deberá cambiarla al entrar."]; }
    $envio = enviarActivacion($pdo, $pdoMaster, $empresaId, $nuevo);
    return [true, $envio === true ? "Se creó su usuario y se envió a $email el enlace para crear su contraseña."
                                  : "Se creó su usuario, pero no se pudo enviar el correo de activación ($envio). Póngale una contraseña inicial o reenvíelo."];
}

// RTN hondureño: 14 dígitos. Acepta guiones o espacios al escribirlo.
function normalizarRtn(string $rtn): string {
    return preg_replace('/\D/', '', $rtn);
}

function rtnValido(string $rtn): bool {
    return (bool)preg_match('/^\d{14}$/', $rtn);
}

function csrfToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Token que no coincide: casi siempre una página abierta antes de cerrar sesión y volver a entrar
// (en otra pestaña). La respuesta lo marca con csrf_invalido: proscala.js (ajax) toma el token
// vigente de sesion.php y reenvía una vez, así no se pierde lo escrito. Queda en la bitácora.
function verifyCsrf() {
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', (string)$token)) {
        $msg = 'La página se abrió en una sesión anterior (token de seguridad vencido). Recargue la página e intente de nuevo.';
        $GLOBALS['_resultado'] = ['error', 'Token de seguridad vencido o inválido', null];
        http_response_code(403);
        header('Content-Type: application/json');
        die(json_encode(['success' => false, 'csrf_invalido' => true, 'message' => $msg], JSON_UNESCAPED_UNICODE));
    }
}

// ── Bitácora de actividad (tabla auditoria de cada empresa) ─────────
// Registra inicios de sesión, accesos denegados, impresiones y toda acción enviada
// por los usuarios. Nunca interrumpe la operación si la escritura falla.
function registrarEvento(PDO $pdo, string $accion, array $o = []): void {
    try {
        $pdo->prepare("INSERT INTO auditoria (usuario_id, email, accion, modulo, tabla_afectada, registro_id, resultado, ip, detalle)
                       VALUES (?,?,?,?,?,?,?,?,?)")
            ->execute([
                array_key_exists('usuario_id', $o) ? $o['usuario_id'] : ($_SESSION['usuario_id'] ?? null),
                $o['email']       ?? ($_SESSION['usuario_email'] ?? null),
                $accion,
                $o['modulo']      ?? basename($_SERVER['SCRIPT_NAME'] ?? ''),
                $o['tabla']       ?? null,
                $o['registro_id'] ?? null,
                $o['resultado']   ?? 'ok',
                $_SERVER['REMOTE_ADDR'] ?? '',
                isset($o['detalle']) ? mb_substr($o['detalle'], 0, 4000) : null,
            ]);
    } catch (Throwable $e) { /* la bitácora no debe impedir el trabajo del usuario */ }
}

// Registro explícito de un módulo (tabla y registro afectados). Si un módulo lo usa,
// la bitácora automática de esa petición no duplica el evento.
function registrarAuditoria(PDO $pdo, string $accion, string $tabla, int $id, string $detalle = '') {
    $GLOBALS['_bitacora_explicita'] = true;
    registrarEvento($pdo, $accion, ['tabla' => $tabla, 'registro_id' => $id ?: null, 'detalle' => $detalle]);
}

// Datos enviados, sin contraseñas ni tokens, para el detalle de la bitácora
function resumenDatosBitacora(array $datos): string {
    $partes = [];
    foreach ($datos as $k => $v) {
        if ($k === '_action' || preg_match('/csrf|pass|clave|token/i', (string)$k)) continue;
        $v = is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (string)$v;
        if ($v === '') continue;
        // El número de identidad es la contraseña inicial de los empleados: solo sus últimos 4 dígitos
        if ($k === 'identidad') $v = '…' . substr(preg_replace('/\D/', '', $v), -4);
        $partes[] = $k . '=' . (mb_strlen($v) > 150 ? mb_substr($v, 0, 150) . '…' : $v);
    }
    foreach ($_FILES as $k => $f) {
        if (!empty($f['name']) && !is_array($f['name'])) $partes[] = $k . '=[archivo ' . $f['name'] . ']';
    }
    return implode('; ', $partes);
}

// Se ejecuta al terminar cada petición POST de un usuario con sesión (ver requireLogin)
function registrarPeticion(): void {
    if (empty($GLOBALS['pdo'])) return;
    $res    = $GLOBALS['_resultado'] ?? null;               // [ok|error, mensaje, id] desde jsonOk/jsonErr
    $err    = error_get_last();
    $fatal  = $err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true);
    $error  = $fatal || ($res && $res[0] === 'error') || http_response_code() >= 400;
    $act    = (string)($_POST['_action'] ?? '');
    $postId = (int)($_POST['id'] ?? 0);

    // Procesos: quién los creó o editó (visibilidad, firma "Elaborado por") y pasos del flujo
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if (!$error && isset(PROCESOS[$script])) {
        $regId = $postId ?: (int)($res[2] ?? 0);
        try {
            if (in_array($act, ['guardar', 'crear', 'generar'], true)) registrarParticipacion($GLOBALS['pdo'], $script, $regId);
            anotarFlujoTrasPeticion($GLOBALS['pdo'], $script, $act, $regId);
        } catch (Throwable $e) {}
    } elseif (!$error && isset(EDICION_PROCESOS[$script]) && in_array($act, ['guardar', 'crear', 'generar'], true)) {
        // Procesos sin flujo (planillas, préstamos…): quién los creó, para la regla de edición
        try { registrarParticipacion($GLOBALS['pdo'], $script, $postId ?: (int)($res[2] ?? 0)); } catch (Throwable $e) {}
    }
    // Proceso editado: vuelve a su estado inicial, sin aprobaciones, y su OP se actualiza (config/edicion.php)
    $paramEdicion = EDICION_PROCESOS[$script]['acciones'][$act] ?? null;
    if (!$error && $paramEdicion && $act !== 'eliminar' && ($idEditado = (int)($_POST[$paramEdicion] ?? 0))) {
        try { aplicarEdicion($GLOBALS['pdo'], $script, $idEditado); } catch (Throwable $e) {}
    }
    // Proceso eliminado: también sus documentos adjuntos (config/adjuntos.php)
    if (!$error && $act === 'eliminar' && isset(EDICION_PROCESOS[$script]) && $postId) {
        try {
            $tablaEl = EDICION_PROCESOS[$script]['tabla'];
            $s = $GLOBALS['pdo']->prepare("SELECT 1 FROM `$tablaEl` WHERE id = ?");
            $s->execute([$postId]);
            if (!$s->fetchColumn()) eliminarAdjuntosDe($GLOBALS['pdo'], $tablaEl, $postId);
        } catch (Throwable $e) {}
    }
    // Proceso autorizado: su Orden de Pago con el mismo correlativo (config/correlativos.php). Si no
    // se puede generar, la autorización se revierte y la respuesta retenida se cambia por el error
    $opFallo = false;
    if (!$error && isset(ORDEN_PAGO_AUTOMATICA[$script])) {
        try { ordenPagoTrasPeticion($GLOBALS['pdo'], $script, $act, $postId ?: (int)($res[2] ?? 0)); }
        catch (Throwable $e) {
            $opFallo = true;
            registrarEvento($GLOBALS['pdo'], 'INSERT', ['modulo' => 'compras_pago.php', 'resultado' => 'error',
                'detalle' => 'No se pudo generar la orden de pago automática: ' . $e->getMessage()]);
            revertirSinOrdenPago($GLOBALS['pdo'], $script, $postId ?: (int)($res[2] ?? 0), $e);
            $error = true;
        }
    }
    // Avisos (campana y correo) a quien le toca el siguiente paso o sigue el proceso: solo si la
    // acción quedó completa (con su orden de pago, si correspondía)
    if (!$error && isset(PROCESOS[$script])) {
        try { notificarFlujo($GLOBALS['pdo'], $script, $act, $postId ?: (int)($res[2] ?? 0)); }
        catch (Throwable $e) { error_log('Proscala: no se pudieron generar las notificaciones: ' . $e->getMessage()); }
    }
    if ($opFallo) return;   // revertirSinOrdenPago ya dejó el evento en la bitácora

    if (!empty($GLOBALS['_bitacora_explicita'])) return;   // el módulo ya registró el evento

    // Tipo de acción: eliminación, creación/modificación según traiga id, o el nombre de la acción
    if (preg_match('/elimin|borrar|anular|quitar|baja|delete/i', $act))           $accion = 'DELETE';
    elseif ($act === '' || preg_match('/^(guardar|crear|nuevo|registrar|agregar|editar)/i', $act)) $accion = $postId ? 'UPDATE' : 'INSERT';
    else                                                                            $accion = strtoupper($act);

    $mensaje = $fatal ? 'Error interno: ' . $err['message'] : ($res[1] ?? '');
    registrarEvento($GLOBALS['pdo'], $accion, [
        'registro_id' => $postId ?: ((int)($res[2] ?? 0) ?: null),
        'resultado'   => $error ? 'error' : 'ok',
        'detalle'     => trim(($act ? "[$act] " : '') . $mensaje . ' | ' . resumenDatosBitacora($_POST), ' |'),
    ]);
}

require_once __DIR__ . '/aprobaciones.php';
require_once __DIR__ . '/historico.php';
require_once __DIR__ . '/correlativos.php';
require_once __DIR__ . '/edicion.php';
require_once __DIR__ . '/adjuntos.php';
require_once __DIR__ . '/notificaciones.php';
require_once __DIR__ . '/envios.php';
