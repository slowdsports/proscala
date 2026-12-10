<?php
// Estructura de la base de datos: lectura de los esquemas (database/*.sql), comparación con una
// base real y requisitos del servidor. Lo usan actualizar_bd.php, empresas.php y las pruebas (tests/).

/** Ejecuta un archivo .sql sentencia por sentencia (alta de una empresa en empresas.php). */
function ejecutarArchivoSQL(PDO $db, string $archivo): void {
    $sql = preg_replace('/^--.*$/m', '', file_get_contents($archivo));
    foreach (preg_split('/;\s*$/m', $sql) as $sentencia) {
        if (trim($sentencia) !== '') $db->exec($sentencia);
    }
}

// ── Requisitos del servidor (REQUISITOS.md) ──────────────────────────
/** [requisito, cumple, detalle, obligatorio] */
function requisitosServidor(PDO $pdo): array {
    $mb = function (string $v): float {
        $n = (float)$v;
        return match (strtoupper(substr(trim($v), -1))) { 'G' => $n * 1024, 'M' => $n, 'K' => $n / 1024, default => $n / 1048576 };
    };
    $r = [['PHP 8.0 o superior', PHP_VERSION_ID >= 80000, PHP_VERSION, true]];
    foreach (['pdo_mysql', 'mbstring', 'fileinfo', 'openssl', 'zip', 'zlib', 'json', 'session'] as $ext) $r[] = ["Extensión $ext", extension_loaded($ext), '', true];
    $r[] = ['Extensión gd (fotos de perfil)', extension_loaded('gd'), 'recomendada', false];
    $r[] = ['upload_max_filesize ≥ 10M', $mb(ini_get('upload_max_filesize')) >= 10, ini_get('upload_max_filesize'), false];
    $r[] = ['post_max_size mayor que upload_max_filesize', $mb(ini_get('post_max_size')) > $mb(ini_get('upload_max_filesize')), ini_get('post_max_size'), false];
    $v = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
    $esMaria = stripos($v, 'mariadb') !== false;
    $r[] = ['MySQL 5.7+ / MariaDB 10.3+', version_compare(preg_replace('/[^0-9.].*$/', '', $v), $esMaria ? '10.3' : '5.7', '>='), $v, true];
    // Desde el navegador: la dirección de proscala_config.php ('url') es la de los enlaces de los
    // correos (activar la cuenta, restablecer la contraseña); debe ser la que se está usando
    if (PHP_SAPI !== 'cli' && !empty($_SERVER['HTTP_HOST'])) {
        $url = rtrim((string)(credenciales()['url'] ?? ''), '/');
        $https = ($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        $actual = ($https ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . rtrim(BASE_URL, '/');
        $r[] = ['Dirección del sistema (url) para los enlaces de los correos', strcasecmp($url, $actual) === 0,
                $url === '' ? "sin definir; debería ser $actual" : (strcasecmp($url, $actual) === 0 ? $url : "es $url y debería ser $actual"), false];
    }
    return $r;
}

// ── Utilidades de estructura ─────────────────────────────────────────
function tablaExiste(PDO $db, string $t): bool {
    $s = $db->prepare("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
    $s->execute([$t]);
    return (bool)$s->fetchColumn();
}
function columnasDe(PDO $db, string $t): array {
    $s = $db->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
    $s->execute([$t]);
    return array_map('strtolower', $s->fetchAll(PDO::FETCH_COLUMN));
}
function indicesDe(PDO $db, string $t): array {
    $s = $db->prepare("SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
    $s->execute([$t]);
    return array_map('strtolower', $s->fetchAll(PDO::FETCH_COLUMN));
}

/**
 * Tablas de un archivo de esquema: nombre => ['sql' => CREATE completo, 'columnas' => [nombre => definición],
 * 'orden' => [nombres], 'indices' => [nombre => definición]].
 */
function leerEsquema(string $archivo): array {
    $sql = (string)file_get_contents($archivo);
    preg_match_all('/CREATE TABLE (?:IF NOT EXISTS )?`?(\w+)`?\s*\((.*?)\n\)\s*(ENGINE[^;]*);/si', $sql, $m, PREG_SET_ORDER);
    $tablas = [];
    foreach ($m as [$completo, $nombre, $cuerpo]) {
        $t = ['sql' => preg_replace('/^CREATE TABLE (?!IF NOT EXISTS)/i', 'CREATE TABLE IF NOT EXISTS ', $completo),
              'columnas' => [], 'orden' => [], 'indices' => []];
        foreach (preg_split('/,\s*\n/', trim($cuerpo)) as $linea) {
            $linea = trim(preg_replace('/\s+/', ' ', $linea), " ,");
            if ($linea === '') continue;
            if (preg_match('/^(PRIMARY KEY|CONSTRAINT|FOREIGN KEY)/i', $linea)) continue;
            if (preg_match('/^(UNIQUE KEY|UNIQUE INDEX|KEY|INDEX)\s+`?(\w+)`?\s*(\(.*\))/i', $linea, $k)) {
                $t['indices'][strtolower($k[2])] = (stripos($k[1], 'UNIQUE') === 0 ? 'UNIQUE KEY' : 'KEY') . " `{$k[2]}` {$k[3]}";
                continue;
            }
            if (preg_match('/^`?(\w+)`?\s+(.+)$/', $linea, $c)) {
                // "id INT AUTO_INCREMENT PRIMARY KEY": la clave primaria no se agrega a una tabla existente
                $t['columnas'][strtolower($c[1])] = "`{$c[1]}` " . preg_replace('/\s+PRIMARY KEY\b/i', '', $c[2]);
                $t['orden'][] = strtolower($c[1]);
            }
        }
        $tablas[strtolower($nombre)] = $t;
    }
    return $tablas;
}

/** Cambios que le faltan a una base para coincidir con su esquema: lista de [descripción, sql]. */
function cambiosEsquema(PDO $db, array $esquema): array {
    $cambios = [];
    foreach ($esquema as $nombre => $t) {
        if (!tablaExiste($db, $nombre)) { $cambios[] = ["Crear la tabla $nombre", $t['sql']]; continue; }
        $existentes = columnasDe($db, $nombre);
        $anterior = null;
        foreach ($t['orden'] as $col) {
            if (!in_array($col, $existentes, true)) {
                $cambios[] = ["Agregar la columna $nombre.$col", "ALTER TABLE `$nombre` ADD COLUMN {$t['columnas'][$col]}" . ($anterior ? " AFTER `$anterior`" : ' FIRST')];
            }
            $anterior = $col;
        }
        $indices = indicesDe($db, $nombre);
        foreach ($t['indices'] as $idx => $def) {
            if (!in_array($idx, $indices, true)) $cambios[] = ["Agregar el índice $nombre.$idx", "ALTER TABLE `$nombre` ADD $def"];
        }
    }
    return $cambios;
}

// ── Correcciones de datos de una sola vez (pasos de actualizar_bd.php) ──

/** Id de la empresa (base central) cuyo RTN es $rtn, si $db es su base; si no, null. Sirve en local y en producción. */
function empresaDeBase(PDO $db, PDO $master, string $rtn): ?int {
    $s = $master->prepare("SELECT id FROM empresas WHERE rtn = ? AND db_nombre = ?");
    $s->execute([$rtn, (string)$db->query('SELECT DATABASE()')->fetchColumn()]);
    return ($id = $s->fetchColumn()) ? (int)$id : null;
}

/**
 * 1.15.1 · Estructura para anular planillas: el estado 'anulada' y, en lugar del índice único
 * (año, mes, quincena), uno normal por año y mes. Una base de datos no puede exigir "único entre
 * las no anuladas": la regla del período la aplica planillas.php al generar. Devuelve las
 * sentencias que faltan (vacío si ya está).
 */
function cambiosPlanillasAnuladas(PDO $db): array {
    $sql = [];
    $tipo = (string)$db->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                                AND TABLE_NAME = 'planilla_periodos' AND COLUMN_NAME = 'estado'")->fetchColumn();
    if ($tipo !== '' && !str_contains($tipo, "'anulada'")) {
        $sql[] = "ALTER TABLE `planilla_periodos` MODIFY `estado` enum('borrador','procesada','aprobada','pagada','anulada') DEFAULT 'borrador'";
    }
    if (in_array('uk_periodo', indicesDe($db, 'planilla_periodos'), true)) $sql[] = "ALTER TABLE `planilla_periodos` DROP INDEX `uk_periodo`";
    return $sql;
}

/**
 * 1.21.0 · Anticipos y liquidaciones/reembolsos a nombre de un proveedor (consultores que no son
 * empleados): el empleado deja de ser obligatorio y proveedor_id (lo agrega el esquema) apunta a
 * proveedores. Devuelve las sentencias que faltan (vacío si ya está).
 */
function cambiosGastosProveedor(PDO $db): array {
    $sql = [];
    foreach (['gastos_viaje' => 'fk_gv_proveedor', 'solicitud_gastos' => 'fk_sg_proveedor'] as $tabla => $fk) {
        $s = $db->prepare("SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'empleado_id'");
        $s->execute([$tabla]);
        if ($s->fetchColumn() === 'NO') $sql[] = "ALTER TABLE `$tabla` MODIFY `empleado_id` int(11) DEFAULT NULL";
        $s = $db->prepare("SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?");
        $s->execute([$tabla, $fk]);
        if (!$s->fetchColumn()) $sql[] = "ALTER TABLE `$tabla` ADD CONSTRAINT `$fk` FOREIGN KEY (`proveedor_id`) REFERENCES `proveedores` (`id`)";
    }
    return $sql;
}

/**
 * 1.62.0 · Solicitudes de compra a nombre de un consultor con usuario: el empleado solicitante deja
 * de ser obligatorio y proveedor_id (lo agrega el esquema) apunta a proveedores. Devuelve las
 * sentencias que faltan (vacío si ya está).
 */
function cambiosCompraConsultor(PDO $db): array {
    $sql = [];
    $s = $db->query("SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'solicitud_compra' AND COLUMN_NAME = 'solicitante_id'");
    if ($s->fetchColumn() === 'NO') $sql[] = "ALTER TABLE `solicitud_compra` MODIFY `solicitante_id` int(11) DEFAULT NULL";
    $s = $db->query("SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'solicitud_compra' AND CONSTRAINT_NAME = 'fk_sc_proveedor'");
    if (!$s->fetchColumn()) $sql[] = "ALTER TABLE `solicitud_compra` ADD CONSTRAINT `fk_sc_proveedor` FOREIGN KEY (`proveedor_id`) REFERENCES `proveedores` (`id`)";
    return $sql;
}

/**
 * 1.22.0 · Consultores contratistas con acceso al sistema: la categoría "consultor" de proveedores
 * (las columnas proveedores.identidad y usuarios.proveedor_id las agrega el esquema) y, una sola vez
 * (marca paso_rol_consultor: si después se borra el puesto, no vuelve), el puesto Consultor bajo
 * Administración con sus anticipos y liquidaciones. Devuelve las sentencias que faltan.
 */
function cambiosConsultores(PDO $db): array {
    $sql = [];
    $tipo = (string)$db->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                                AND TABLE_NAME = 'proveedores' AND COLUMN_NAME = 'categoria'")->fetchColumn();
    if ($tipo !== '' && !str_contains($tipo, "'consultor'")) {
        $sql[] = "ALTER TABLE `proveedores` MODIFY `categoria` enum('bienes','servicios','ambos','consultor') DEFAULT 'ambos'";
    }
    if (!$db->query("SELECT 1 FROM configuracion WHERE clave = 'paso_rol_consultor'")->fetchColumn()) {
        $padre = $db->query("SELECT clave FROM roles WHERE clave = 'administracion'")->fetchColumn() ? "'administracion'" : 'NULL';
        $orden = (int)$db->query("SELECT COALESCE(MAX(orden), 0) + 1 FROM roles")->fetchColumn();
        $sql[] = "INSERT IGNORE INTO roles (clave, nombre, depende_de, aprueba, aprueba_colegas, solo_propios, orden)
                  VALUES ('consultor', 'Consultor', $padre, 0, 0, 1, $orden)";
        $sql[] = "INSERT IGNORE INTO rol_modulos (rol, modulo) VALUES ('consultor', 'gastos_viajes.php'), ('consultor', 'gastos_solicitud.php')";
        $sql[] = "INSERT IGNORE INTO configuracion (clave, valor, descripcion) VALUES
                  ('paso_rol_consultor', '1', 'actualizar_bd.php ya creó el puesto Consultor (consultores con acceso al sistema)')";
    }
    return $sql;
}

/**
 * 1.31.0 · Las facultades del flujo de aprobación pasan del puesto a cada usuario (config/aprobaciones.php).
 * Una sola vez (marca paso_facultades_usuarios: después se configuran en Usuarios y no se vuelven a
 * copiar): cada usuario de un puesto que "aprobaba procesos" (roles.aprueba) recibe revisar, autorizar y
 * corregir sobre todos los puestos por debajo, como hasta ahora. Devuelve cuántas facultades asignó.
 */
function pasarFacultadesAUsuarios(PDO $db): int {
    $n = $db->exec("INSERT IGNORE INTO usuario_facultades (usuario_id, facultad, alcance)
                    SELECT u.id, f.facultad, 'todos' FROM usuarios u JOIN roles r ON r.clave = u.rol
                    JOIN (SELECT 'revisar' AS facultad UNION ALL SELECT 'autorizar' UNION ALL SELECT 'corregir') f
                    WHERE r.aprueba = 1 AND r.solo_propios = 0 AND u.rol <> 'admin'");
    $db->exec("INSERT IGNORE INTO configuracion (clave, valor, descripcion) VALUES
               ('paso_facultades_usuarios', '1', 'actualizar_bd.php ya pasó las facultades de aprobación de los puestos a cada usuario')");
    return (int)$n;
}

/**
 * 1.15.1 · Pedido expreso, una sola vez y solo en AHDECO: anula (no borra) las planillas
 * quincenales de octubre de 2026 para pagar ese mes con una planilla mensual. Se conservan con su
 * detalle, como constancia; sus órdenes de pago aún no pagadas se anulan y las ya pagadas quedan
 * como están (ese dinero salió). En una transacción (o en la que esté abierta); deja constancia en
 * la bitácora y la marca paso_quincenas_oct2026 en la configuración. Devuelve el resumen.
 */
function anularQuincenasOctubre2026(PDO $db): string {
    $propia = !$db->inTransaction();
    if ($propia) $db->beginTransaction();
    try {
        $pl = $db->query("SELECT id FROM planilla_periodos WHERE anio = 2026 AND mes = 10 AND tipo = 'quincenal' AND estado <> 'anulada' ORDER BY quincena")
                 ->fetchAll(PDO::FETCH_COLUMN);
        $partes = [];
        foreach ($pl as $id) {
            $r = anularPlanilla($db, (int)$id, 'octubre 2026 se paga con una planilla mensual (actualizar_bd.php, versión 1.15.1)');
            $partes[] = $r['numero'] . ($r['ops_anuladas'] ? ' (OP anulada: ' . implode(', ', $r['ops_anuladas']) . ')' : '')
                      . ($r['ops_pagadas'] ? ' (OP ya pagada, se conserva: ' . implode(', ', $r['ops_pagadas']) . ')' : '');
        }
        $resumen = $partes ? 'Planillas quincenales de octubre 2026 anuladas para generar la mensual: ' . implode('; ', $partes)
                           : 'No había planillas quincenales de octubre 2026 que anular.';
        $db->prepare("INSERT INTO auditoria (accion, modulo, tabla_afectada, resultado, detalle) VALUES ('ANULAR', 'actualizar_bd.php', 'planilla_periodos', 'ok', ?)")
            ->execute([$resumen]);
        $db->exec("INSERT IGNORE INTO configuracion (clave, valor, descripcion) VALUES
            ('paso_quincenas_oct2026', '1', 'actualizar_bd.php ya anuló las planillas quincenales de octubre 2026 (se pagó con una mensual)')");
        if ($propia) $db->commit();
    } catch (Throwable $e) {
        if ($propia) $db->rollBack();
        throw $e;
    }
    return $resumen;
}
