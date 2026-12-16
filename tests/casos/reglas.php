<?php
// Reglas del sistema con datos de prueba dentro de transacciones que se revierten:
// jerarquía, delegación, notificaciones, recordatorios, orden de pago atómica, bloqueo por IP,
// respaldo semanal y Excel.

/** Reemplaza las facultades de un usuario: [facultad => true (todos por debajo) | [ids elegidos]]. */
function darFacultades(PDO $pdo, int $uid, array $f): void {
    $pdo->prepare("DELETE FROM usuario_facultad_usuarios WHERE usuario_id = ?")->execute([$uid]);
    $pdo->prepare("DELETE FROM usuario_facultades WHERE usuario_id = ?")->execute([$uid]);
    foreach ($f as $fac => $alcance) {
        $pdo->prepare("INSERT INTO usuario_facultades (usuario_id, facultad, alcance) VALUES (?,?,?)")->execute([$uid, $fac, $alcance === true ? 'todos' : 'seleccion']);
        if (is_array($alcance)) foreach ($alcance as $id) $pdo->prepare("INSERT INTO usuario_facultad_usuarios (usuario_id, facultad, sobre_usuario_id) VALUES (?,?,?)")->execute([$uid, $fac, $id]);
    }
    facultadesUsuario(0, true);
}
const TODAS_FACULTADES = ['revisar' => true, 'autorizar' => true, 'corregir' => true];

/**
 * Escenario: puestos zz_jefe (depende del Administrador), zz_asistente (depende de zz_jefe) y
 * zz_par (sin relación con el asistente); un usuario por puesto, el jefe y el par con las tres
 * facultades sobre todos los puestos por debajo, y un permiso creado por el asistente. Corre $fn
 * dentro de una transacción que siempre se revierte.
 */
function conEscenario(PDO $pdo, callable $fn): void {
    $pdo->beginTransaction();
    try {
        $emp = (int)$pdo->query("SELECT id FROM empleados ORDER BY id LIMIT 1")->fetchColumn();
        $pdo->exec("INSERT INTO roles (clave, nombre, depende_de, aprueba, solo_propios, orden) VALUES
            ('zz_jefe', 'ZZ Jefe', 'admin', 1, 0, 90), ('zz_asistente', 'ZZ Asistente', 'zz_jefe', 0, 0, 91), ('zz_par', 'ZZ Par', 'admin', 1, 0, 92)");
        $pdo->exec("INSERT INTO rol_modulos (rol, modulo) VALUES ('zz_jefe', 'permisos.php'), ('zz_asistente', 'permisos.php')");
        $u = [];
        foreach (['jefe', 'asistente', 'par'] as $p) {
            $pdo->prepare("INSERT INTO usuarios (nombre, email, password, rol, activo) VALUES (?,?,?,?,1)")
                ->execute(["ZZ " . ucfirst($p), "zz.$p." . bin2hex(random_bytes(3)) . '@prueba.local', 'x', "zz_$p"]);
            $u[$p] = (int)$pdo->lastInsertId();
        }
        $pdo->prepare("INSERT INTO permisos (numero, empleado_id, fecha_solicitud, fecha_inicio, fecha_fin, dias, tipo, motivo, estado)
                       VALUES ('ZZPRUEBA-PER', ?, CURDATE(), CURDATE(), CURDATE(), 1, 'personal', 'Prueba automática', 'pendiente')")->execute([$emp]);
        $per = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO registro_usuarios (tabla, registro_id, usuario_id, participacion) VALUES ('permisos', ?, ?, 'creador')")->execute([$per, $u['asistente']]);
        roles(true);
        darFacultades($pdo, $u['jefe'], TODAS_FACULTADES);
        darFacultades($pdo, $u['par'], TODAS_FACULTADES);
        $fn($u, $per);
    } finally {
        if ($pdo->inTransaction()) $pdo->rollBack();
        roles(true);
        facultadesUsuario(0, true);
    }
}
$accion = fn(PDO $pdo, int $per, string $paso) => accionesFlujo(estadoFlujo($pdo, 'permisos.php', $per), 'permisos.php')[$paso];

prueba('Jerarquía: solo un superior de quien creó el proceso puede revisarlo', function () use ($pdo, $accion) {
    conEscenario($pdo, function ($u, $per) use ($pdo, $accion) {
        comoUsuario($pdo, $u['jefe']);      iguales(true, $accion($pdo, $per, 'revisar'), 'el jefe (superior) revisa');
        comoUsuario($pdo, $u['asistente']); afirmar($accion($pdo, $per, 'revisar') !== true, 'quien lo creó no puede revisarlo');
        comoUsuario($pdo, $u['par']);       afirmar(str_contains((string)$accion($pdo, $per, 'revisar'), 'organigrama'), 'un puesto que no es superior no puede revisarlo');
    });
});

prueba('Quien revisó no puede autorizar el mismo proceso', function () use ($pdo, $accion) {
    conEscenario($pdo, function ($u, $per) use ($pdo, $accion) {
        comoUsuario($pdo, $u['jefe']);
        registrarPasoFlujo($pdo, 'permisos.php', $per, 'revisado');
        afirmar(str_contains((string)$accion($pdo, $per, 'autorizar'), 'Quien revisó'), 'el revisor no debe poder autorizar');
    });
});

prueba('Delegación: el delegado aprueba "en nombre de" quien delegó, con sus límites', function () use ($pdo, $accion) {
    conEscenario($pdo, function ($u, $per) use ($pdo, $accion) {
        $pdo->prepare("INSERT INTO delegaciones (usuario_id, delegado_id, desde, hasta) VALUES (?,?,CURDATE(),CURDATE())")->execute([$u['jefe'], $u['par']]);
        comoUsuario($pdo, $u['par']);
        afirmar(puedeAcceder('permisos.php'), 'la delegación da acceso al módulo de quien delegó');
        iguales(true, $accion($pdo, $per, 'revisar'), 'el delegado revisa como el jefe');
        registrarPasoFlujo($pdo, 'permisos.php', $per, 'revisado');
        $c = $pdo->query("SELECT comentario FROM aprobaciones WHERE tabla = 'permisos' AND registro_id = $per AND paso = 'revisado'")->fetchColumn();
        iguales('En nombre de ZZ Jefe', $c, 'anotación del paso');
        // Quien delegó revisó → el delegado no puede autorizar (sería la misma persona)
        $pdo->exec("UPDATE aprobaciones SET usuario_id = {$u['jefe']}, comentario = NULL WHERE tabla = 'permisos' AND registro_id = $per");
        afirmar(str_contains((string)$accion($pdo, $per, 'autorizar'), 'Lo revisó quien le delegó'), 'no debe autorizar lo que revisó quien delegó');
        // Las notificaciones de lo que le toca al jefe también llegan al delegado
        $dest = aprobadoresProceso($pdo, 'permisos.php', $per, [$u['asistente']]);
        afirmar(in_array($u['jefe'], $dest, true) && in_array($u['par'], $dest, true), 'avisos al jefe y a su delegado: ' . json_encode($dest));
    });
});

prueba('Delegación vencida o cancelada no da permisos', function () use ($pdo, $accion) {
    conEscenario($pdo, function ($u, $per) use ($pdo, $accion) {
        $pdo->prepare("INSERT INTO delegaciones (usuario_id, delegado_id, desde, hasta) VALUES (?,?,CURDATE() - INTERVAL 5 DAY, CURDATE() - INTERVAL 1 DAY)")->execute([$u['jefe'], $u['par']]);
        $pdo->prepare("INSERT INTO delegaciones (usuario_id, delegado_id, desde, hasta, cancelada) VALUES (?,?,CURDATE(),CURDATE(),1)")->execute([$u['jefe'], $u['par']]);
        comoUsuario($pdo, $u['par']);
        afirmar($accion($pdo, $per, 'revisar') !== true, 'una delegación vencida o cancelada no debe permitir revisar');
    });
});

prueba('Acceso total con otro puesto: permisos del Administrador sin dejar su puesto; Empresas solo el super administrador', function () use ($pdo, $accion) {
    conEscenario($pdo, function ($u, $per) use ($pdo, $accion) {
        // Antes: el par (otra rama) no abre Usuarios ni el organigrama, ni revisa lo del asistente
        comoUsuario($pdo, $u['par']);
        afirmar(!tieneAccesoTotal() && !puedeAcceder('usuarios.php') && !puedeAcceder('roles.php'), 'sin la casilla no entra a Usuarios ni a Roles y Permisos');
        $pdo->exec("UPDATE usuarios SET acceso_total = 1 WHERE id = {$u['par']}");
        $pdo->exec("DELETE FROM usuario_facultades WHERE usuario_id = {$u['par']}");   // Usuarios las borra: las tiene todas
        facultadesUsuario(0, true);
        comoUsuario($pdo, $u['par']);
        iguales('zz_par', $_SESSION['usuario_rol'], 'conserva su puesto');
        afirmar(tieneAccesoTotal(), 'tiene acceso total');
        foreach (['usuarios.php', 'roles.php', 'configuracion.php', 'planillas.php'] as $m) afirmar(puedeAcceder($m), "abre $m");
        foreach (PAGINAS_SUPERADMIN as $m) afirmar(!puedeAcceder($m), "no abre $m (solo el super administrador)");
        iguales(TODAS_FACULTADES, facultadesUsuario($u['par']), 'todas las facultades sobre todos');
        iguales(true, $accion($pdo, $per, 'revisar'), 'revisa lo de otra rama, como el Administrador');
        // Avisos: un usuario con acceso total en el puesto superior (sin facultades guardadas) va en el nivel de su puesto
        $pdo->exec("UPDATE usuarios SET acceso_total = 1 WHERE id = {$u['jefe']}");
        $pdo->exec("DELETE FROM usuario_facultades WHERE usuario_id = {$u['jefe']}");
        facultadesUsuario(0, true);
        $niveles = nivelesAprobadores($pdo, 'permisos.php', $per, [$u['asistente']]);
        iguales([$u['jefe']], $niveles[0] ?? null, 'el jefe con acceso total, en el nivel de su puesto');
        $ultimo = end($niveles);
        afirmar(in_array($u['par'], $ultimo, true) && !in_array($u['jefe'], $ultimo, true), 'el par con acceso total, en el nivel de los Administradores; el jefe no se repite: ' . json_encode($niveles));
    });
});

prueba('Notificaciones: niveles de aprobadores según el organigrama', function () use ($pdo) {
    conEscenario($pdo, function ($u, $per) use ($pdo) {
        $niveles = nivelesAprobadores($pdo, 'permisos.php', $per, [$u['asistente']]);
        iguales([$u['jefe']], $niveles[0] ?? null, 'nivel 1 (superior inmediato)');
        afirmar(isset($niveles[1]) && !in_array($u['jefe'], $niveles[1], true), 'el último nivel son los Administradores');
    });
});

/** Agrega zz_director por encima de zz_jefe (zz_asistente → zz_jefe → zz_director → Administrador) con un usuario. */
function conDirector(PDO $pdo): int {
    $pdo->exec("INSERT INTO roles (clave, nombre, depende_de, aprueba, solo_propios, orden) VALUES ('zz_director', 'ZZ Director', 'admin', 0, 0, 94)");
    $pdo->exec("UPDATE roles SET depende_de = 'zz_director' WHERE clave = 'zz_jefe'");
    $pdo->prepare("INSERT INTO usuarios (nombre, email, password, rol, activo) VALUES ('ZZ Director', ?, 'x', 'zz_director', 1)")
        ->execute(['zz.director.' . bin2hex(random_bytes(3)) . '@prueba.local']);
    $id = (int)$pdo->lastInsertId();
    roles(true);
    return $id;
}

prueba('Facultades independientes: quien revisa no autoriza y quien autoriza no revisa; cada uno rechaza en su paso', function () use ($pdo, $accion) {
    conEscenario($pdo, function ($u, $per) use ($pdo, $accion) {
        $dir = conDirector($pdo);
        darFacultades($pdo, $u['jefe'], ['revisar' => true]);
        darFacultades($pdo, $dir, ['autorizar' => true]);
        comoUsuario($pdo, $dir);
        afirmar(str_contains((string)$accion($pdo, $per, 'revisar'), 'facultad de revisar'), 'el director (solo autoriza) no debe revisar');
        iguales('Primero debe ser revisado.', $accion($pdo, $per, 'autorizar'), 'el director espera la revisión');
        afirmar($accion($pdo, $per, 'rechazar') !== true, 'sin revisar, rechaza quien revisa, no el director');
        comoUsuario($pdo, $u['jefe']);
        iguales(true, $accion($pdo, $per, 'revisar'), 'el jefe revisa');
        iguales(true, $accion($pdo, $per, 'rechazar'), 'el jefe rechaza lo que espera revisión');
        registrarPasoFlujo($pdo, 'permisos.php', $per, 'revisado');
        afirmar(str_contains((string)$accion($pdo, $per, 'autorizar'), 'facultad de autorizar'), 'el jefe (solo revisa) no debe autorizar');
        afirmar($accion($pdo, $per, 'rechazar') !== true, 'ya revisado, el jefe no rechaza');
        comoUsuario($pdo, $dir);
        iguales(true, $accion($pdo, $per, 'autorizar'), 'revisado: el director autoriza');
        iguales(true, $accion($pdo, $per, 'rechazar'), 'revisado: el director rechaza');
    });
});

prueba('Avisos según la facultad: a quien solo autoriza no le llegan los de revisar', function () use ($pdo) {
    conEscenario($pdo, function ($u, $per) use ($pdo) {
        $dir = conDirector($pdo);
        darFacultades($pdo, $u['jefe'], ['revisar' => true]);
        darFacultades($pdo, $dir, ['autorizar' => true]);
        $revisar = nivelesAprobadores($pdo, 'permisos.php', $per, [$u['asistente']], 'revisar');
        iguales([$u['jefe']], $revisar[0] ?? null, 'revisar: el jefe');
        afirmar(!in_array($dir, array_merge(...$revisar), true), 'el director no aparece en ningún nivel de revisar');
        $autorizar = nivelesAprobadores($pdo, 'permisos.php', $per, [$u['asistente']], 'autorizar');
        iguales([$dir], $autorizar[0] ?? null, 'autorizar: el director (salta al jefe, que no autoriza)');
        iguales([$dir], aprobadoresProceso($pdo, 'permisos.php', $per, [$u['asistente']], 'autorizar'), 'aviso de autorizar');
        // Recordatorio de un permiso revisado: va a quien autoriza
        comoUsuario($pdo, $u['jefe']);
        registrarPasoFlujo($pdo, 'permisos.php', $per, 'revisado');
        $pdo->exec("UPDATE aprobaciones SET created_at = NOW() - INTERVAL 3 DAY WHERE tabla = 'permisos' AND registro_id = $per");
        $a = array_values(array_filter(recordarPendientes($pdo, false), fn($x) => str_contains($x['proceso'], 'ZZPRUEBA-PER')));
        iguales('autorizar', $a[0]['paso'] ?? null, 'paso del recordatorio');
        iguales([$dir], $a[0]['usuarios'] ?? null, 'el recordatorio de autorizar va al director');
    });
});

prueba('Alcance: solo los usuarios elegidos, y siempre dentro del organigrama', function () use ($pdo, $accion) {
    conEscenario($pdo, function ($u, $per) use ($pdo, $accion) {
        darFacultades($pdo, $u['jefe'], ['revisar' => [$u['par']]]);   // eligió a alguien que no es el asistente
        comoUsuario($pdo, $u['jefe']);
        afirmar(str_contains((string)$accion($pdo, $per, 'revisar'), 'alcance'), 'fuera de su selección no revisa');
        afirmar(!in_array($u['jefe'], array_merge(...nivelesAprobadores($pdo, 'permisos.php', $per, [$u['asistente']])), true), 'fuera de su selección no recibe avisos');
        darFacultades($pdo, $u['jefe'], ['revisar' => [$u['asistente']]]);
        iguales(true, $accion($pdo, $per, 'revisar'), 'eligió al asistente: lo revisa');
        iguales([$u['jefe']], nivelesAprobadores($pdo, 'permisos.php', $per, [$u['asistente']])[0] ?? null, 'eligió al asistente: recibe el aviso');
        // El par eligió al asistente, pero no está por encima de él: el organigrama manda
        darFacultades($pdo, $u['par'], ['revisar' => [$u['asistente']]]);
        comoUsuario($pdo, $u['par']);
        afirmar(str_contains((string)$accion($pdo, $per, 'revisar'), 'organigrama'), 'una selección fuera de su rama no habilita');
    });
});

prueba('Corregir es una facultad aparte: revisar no da permiso de editar lo de otro', function () use ($pdo) {
    conEscenario($pdo, function ($u, $per) use ($pdo) {
        darFacultades($pdo, $u['jefe'], ['revisar' => true, 'autorizar' => true]);
        comoUsuario($pdo, $u['jefe']);
        afirmar(str_contains((string)puedeEditar($pdo, 'permisos.php', $per), 'facultad de corregir'), 'sin "corregir" no edita');
        darFacultades($pdo, $u['jefe'], ['corregir' => [$u['asistente']]]);
        iguales(true, puedeEditar($pdo, 'permisos.php', $per), 'con "corregir" sobre el asistente, edita');
    });
});

prueba('Recordatorio a los 2 días y escalamiento al siguiente nivel a los 5', function () use ($pdo) {
    conEscenario($pdo, function ($u, $per) use ($pdo) {
        $pdo->exec("UPDATE configuracion SET valor = '2' WHERE clave = 'recordatorio_dias'");
        $pdo->exec("UPDATE configuracion SET valor = '5' WHERE clave = 'escalamiento_dias'");
        $buscar = fn() => array_values(array_filter(recordarPendientes($pdo, false), fn($a) => str_contains($a['proceso'], 'ZZPRUEBA-PER')));
        $edad = fn(int $d) => $pdo->exec("UPDATE registro_usuarios SET created_at = NOW() - INTERVAL $d DAY - INTERVAL 1 HOUR WHERE tabla = 'permisos' AND registro_id = $per");
        $edad(1); iguales([], $buscar(), 'un día: nada');
        $edad(3); $a = $buscar(); iguales(0, $a[0]['nivel'] ?? null, 'tres días: recordatorio'); afirmar(in_array($u['jefe'], $a[0]['usuarios'], true), 'el recordatorio va al jefe');
        $edad(6); $a = $buscar(); iguales(1, $a[0]['nivel'] ?? null, 'seis días: escalado al nivel siguiente'); afirmar(!in_array($u['jefe'], $a[0]['usuarios'], true), 'el escalamiento va por encima del jefe');
        // Ya enviado: no se repite
        $pdo->prepare("INSERT INTO recordatorios (tabla, registro_id, paso, inicio, nivel) VALUES ('permisos', ?, 'revisar', ?, 1)")
            ->execute([$per, date('Y-m-d H:i:s', strtotime(estadoFlujo($pdo, 'permisos.php', $per)['creado']['fecha']))]);
        iguales([], $buscar(), 'un aviso ya enviado no se repite');
    });
});

prueba('Orden de pago atómica: si no se genera la OP, la autorización se revierte', function () use ($pdo) {
    $pdo->beginTransaction();
    try {
        $gv = $pdo->query("SELECT id FROM gastos_viaje ORDER BY id DESC LIMIT 1")->fetchColumn();
        if (!$gv) throw new Omitir('no hay anticipos para probar');
        $pdo->exec("UPDATE gastos_viaje SET estado = 'pendiente' WHERE id = $gv");
        $pdo->exec("DELETE FROM aprobaciones WHERE tabla = 'gastos_viaje' AND registro_id = $gv");
        $_POST = ['_action' => 'cambiar_estado', 'estado' => 'aprobada', 'id' => $gv];
        ob_start();                                       // capa propia de la prueba
        prepararOrdenPago($pdo, 'gastos_viajes.php');     // guarda el estado y retiene la respuesta
        echo '{"success":true,"message":"Estado actualizado."}';   // lo que respondería el módulo
        $pdo->exec("UPDATE gastos_viaje SET estado = 'aprobada' WHERE id = $gv");
        $pdo->exec("INSERT INTO aprobaciones (tabla, registro_id, paso, usuario_id) VALUES ('gastos_viaje', $gv, 'autorizado', 1)");
        revertirSinOrdenPago($pdo, 'gastos_viajes.php', (int)$gv, new RuntimeException('prueba'));
        $respuesta = json_decode((string)ob_get_clean(), true);
        iguales('pendiente', $pdo->query("SELECT estado FROM gastos_viaje WHERE id = $gv")->fetchColumn(), 'estado tras revertir');
        iguales(0, (int)$pdo->query("SELECT COUNT(*) FROM aprobaciones WHERE tabla = 'gastos_viaje' AND registro_id = $gv AND paso = 'autorizado'")->fetchColumn(), 'paso autorizado');
        iguales(false, $respuesta['success'] ?? null, 'la respuesta pasa a ser un error');
        afirmar(str_contains($respuesta['message'] ?? '', 'NO se autorizó'), 'el mensaje explica que no se autorizó');
    } finally {
        while (ob_get_level() > 1) ob_end_clean();
        $_POST = [];
        unset($GLOBALS['_op_previo']);
        if ($pdo->inTransaction()) $pdo->rollBack();
        http_response_code(200);
    }
});

prueba('Bloqueo por IP: 5 fallos en 15 minutos bloquean 15 minutos', function () use ($pdoMaster) {
    $pdoMaster->beginTransaction();
    try {
        $ip = 'prueba-' . bin2hex(random_bytes(4));
        $fallo = fn(int $minutos) => $pdoMaster->prepare("INSERT INTO intentos_login (ip, created_at) VALUES (?, NOW() - INTERVAL $minutos MINUTE)")->execute([$ip]);
        foreach ([20, 18, 16, 3] as $m) $fallo($m);
        iguales(0, minutosBloqueoIp($pdoMaster, $ip), '4 fallos recientes: sin bloqueo');
        $fallo(2);
        iguales(0, minutosBloqueoIp($pdoMaster, $ip), '5 fallos repartidos en más de 15 minutos: sin bloqueo');
        foreach ([1, 1, 0] as $m) $fallo($m);
        afirmar(minutosBloqueoIp($pdoMaster, $ip) >= 14, '5 fallos en menos de 15 minutos: bloqueada unos 15 minutos');
        limpiarFallosIp($pdoMaster, $ip);
        iguales(0, minutosBloqueoIp($pdoMaster, $ip), 'tras un ingreso correcto se limpia');
    } finally { $pdoMaster->rollBack(); }
});

prueba('Respaldo semanal: uno cada 7 días', function () use ($pdoMaster) {
    $pdoMaster->beginTransaction();
    try {
        $pdoMaster->exec("DELETE FROM respaldos_descargas");
        iguales(true, respaldoSemanalPendiente($pdoMaster), 'sin respaldos: pendiente');
        $pdoMaster->exec("INSERT INTO respaldos_descargas (email, created_at) VALUES ('prueba', NOW() - INTERVAL 3 DAY)");
        iguales(false, respaldoSemanalPendiente($pdoMaster), 'hace 3 días: no');
        $pdoMaster->exec("UPDATE respaldos_descargas SET created_at = NOW() - INTERVAL 8 DAY");
        iguales(true, respaldoSemanalPendiente($pdoMaster), 'hace 8 días: pendiente');
    } finally { $pdoMaster->rollBack(); }
});

prueba('Excel: números, textos y un .xlsx válido', function () {
    foreach (['L. 1,234.56' => 1234.56, '(250.00)' => -250.0, '15' => 15.0, '-3.5' => -3.5] as $t => $n) iguales($n, numeroExcel($t), "número de \"$t\"");
    foreach (['0801199012345', '20/10/2026', 'OC26-0012', '9999-0000', 'Texto'] as $t) iguales(null, numeroExcel($t), "\"$t\" debe quedar como texto");
    $tmp = tempnam(sys_get_temp_dir(), 'x');
    file_put_contents($tmp, generarXlsx('Prueba <&>', ['Número', 'Monto'], [['A&B <c>', 'L. 10.00']]));
    $z = new ZipArchive();
    afirmar($z->open($tmp) === true, 'no es un zip válido');
    foreach (['[Content_Types].xml', 'xl/workbook.xml', 'xl/styles.xml', 'xl/worksheets/sheet1.xml'] as $f) {
        afirmar(@simplexml_load_string((string)$z->getFromName($f)) !== false, "$f no es XML válido");
    }
    $z->close();
    @unlink($tmp);
});

prueba('Búsqueda: catálogo de procesos coherente con los módulos del sistema', function () {
    // buscar.php no se incluye (responde y termina): se lee su catálogo
    preg_match_all("/'(\w+\.php)'\s*=>\s*\['(\w+)'/", (string)file_get_contents(RAIZ . '/buscar.php'), $m, PREG_SET_ORDER);
    afirmar(count($m) >= 15, 'catálogo de búsqueda incompleto');
    $todos = []; foreach (MODULOS as $items) $todos += $items;
    foreach ($m as [, $modulo]) afirmar(isset($todos[$modulo]), "$modulo no es un módulo del menú");
});

require_once RAIZ . '/config/catalogo_cuentas.php';
prueba('Catálogo de cuentas en Excel: la plantilla con el catálogo actual se vuelve a importar sin errores', function () use ($pdo) {
    $tmp = tempnam(sys_get_temp_dir(), 'x');
    try {
        file_put_contents($tmp, plantillaCatalogo($pdo));
        $filas = leerXlsx($tmp);
        iguales(CATALOGO_COLUMNAS, array_values($filas[1]), 'encabezados de la plantilla');
        $v = validarCatalogo($pdo, $filas, false);
        iguales([], array_slice($v['errores'], 0, 3), 'errores al releer el catálogo actual');
        iguales(0, $v['resumen']['nuevas'] ?? -1, 'cuentas nuevas al releer el catálogo actual');
        iguales((int)$pdo->query("SELECT COUNT(*) FROM cuentas_contables")->fetchColumn(), $v['resumen']['total'], 'cuentas leídas');
        // Plantilla vacía: solo encabezados → no hay nada que importar
        file_put_contents($tmp, plantillaCatalogo());
        afirmar(validarCatalogo($pdo, leerXlsx($tmp), false)['errores'], 'una plantilla vacía no debe importarse');
    } finally { @unlink($tmp); }
});

prueba('Catálogo de cuentas en Excel: rechaza archivos que no son la plantilla', function () {
    $tmp = tempnam(sys_get_temp_dir(), 'x');
    $rechaza = function (string $que) use ($tmp) {
        try { leerXlsx($tmp); } catch (RuntimeException $e) { return; }
        throw new AssertionError("aceptó $que");
    };
    try {
        file_put_contents($tmp, "Código,Nombre,Tipo\n1,Caja,activo");          $rechaza('un CSV renombrado');
        $z = new ZipArchive(); $z->open($tmp, ZipArchive::OVERWRITE);
        $z->addFromString('word/document.xml', '<w/>'); $z->addFromString('[Content_Types].xml', '<Types/>'); $z->close();
        $rechaza('un ZIP que no es libro de Excel');
        file_put_contents($tmp, generarXlsx('H', ['a'], [['b']]));
        $z->open($tmp); $z->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><worksheet>&e;</worksheet>'); $z->close();
        $rechaza('un XML con entidades externas');
    } finally { @unlink($tmp); }
});

prueba('Catálogo de cuentas en Excel: valida cada celda y aplica todo o nada', function () use ($pdo) {
    $enc = [1 => array_values(CATALOGO_COLUMNAS)];
    $errores = fn(array $filas, bool $desactivar = false) => validarCatalogo($pdo, $enc + $filas, $desactivar)['errores'];
    afirmar(validarCatalogo($pdo, [1 => ['Codigo', 'Nombre', 'Tipo']] + [2 => ['1', 'Caja', 'Activo']], false)['errores'], 'aceptó encabezados distintos');
    $e = $errores([2 => ['ZZ1', 'Caja', 'Activo'], 3 => ['ZZ1', 'Otra', 'Gasto'], 4 => ['ZZ 2', '', 'Gastos'], 5 => ['ZZ3', 'X', 'Gasto', '', 'NOEXISTE'],
                   6 => ['ZZ4', 'X', 'Gasto', '', '', '0', '', 'Tal vez'], 7 => ['ZZ5', 'X', 'Gasto', '', '', '', '', '', 'extra']]);
    foreach (['ya aparece en la fila 2', '«ZZ 2» no es válido', 'columna «Nombre»: es obligatorio', '«Gastos» no es un tipo válido',
              'cuenta padre NOEXISTE no está', 'columna «Nivel»', 'debe ser «Sí» o «No»', 'fuera de las columnas'] as $esperado) {
        afirmar((bool)array_filter($e, fn($x) => str_contains($x, $esperado)), "falta el error: $esperado");
    }
    afirmar((bool)array_filter($errores([2 => ['ZZA', 'A', 'Gasto', '', 'ZZB'], 3 => ['ZZB', 'B', 'Gasto', '', 'ZZA']]), fn($x) => str_contains($x, 'ciclo')), 'no detectó el ciclo');

    $pdo->beginTransaction();
    try {
        $existente = $pdo->query("SELECT codigo FROM cuentas_contables ORDER BY id LIMIT 1")->fetchColumn();
        $filas = $enc + [2 => ['ZZP', 'Grupo de prueba', 'Gasto'], 3 => ['zzh', 'Hija de prueba', 'otro gasto', 'Sub', 'ZZP', '', 'Desc', 'No']];
        if ($existente) $filas[4] = [$existente, 'Renombrada por la prueba', 'Activo'];
        $v = validarCatalogo($pdo, $filas, true);
        iguales([], $v['errores'], 'errores de un archivo correcto');
        aplicarCatalogo($pdo, $v['cuentas'], true);
        $h = $pdo->query("SELECT c.*, p.codigo AS padre FROM cuentas_contables c LEFT JOIN cuentas_contables p ON p.id = c.cuenta_padre_id WHERE c.codigo = 'zzh'")->fetch();
        afirmar($h && $h['padre'] === 'ZZP' && (int)$h['nivel'] === 2 && $h['tipo'] === 'otro_gasto' && !$h['activa'], 'la cuenta hija no quedó como en el archivo');
        if ($existente) iguales('Renombrada por la prueba', $pdo->query("SELECT nombre FROM cuentas_contables WHERE codigo = " . $pdo->quote($existente))->fetchColumn(), 'cuenta existente actualizada por código');
        iguales(0, (int)$pdo->query("SELECT COUNT(*) FROM cuentas_contables WHERE activa = 1 AND codigo NOT IN ('ZZP', " . $pdo->quote((string)$existente) . ")")->fetchColumn(), 'las que no venían quedaron inactivas');
    } finally { $pdo->rollBack(); }
});

prueba('Planillas quincenales y mensuales: días trabajados, deducciones y nombre del período', function () {
    $q1 = ['tipo' => 'quincenal', 'quincena' => 'primera', 'anio' => 2026, 'mes' => 2, 'fecha_inicio' => '2026-02-01', 'fecha_fin' => '2026-02-15'];
    $q2 = ['tipo' => 'quincenal', 'quincena' => 'segunda', 'anio' => 2026, 'mes' => 2, 'fecha_inicio' => '2026-02-16', 'fecha_fin' => '2026-02-28'];
    $m  = ['tipo' => 'mensual',   'quincena' => 'segunda', 'anio' => 2026, 'mes' => 2, 'fecha_inicio' => '2026-02-01', 'fecha_fin' => '2026-02-28'];
    iguales([15, 15, 30], [diasPeriodoPlanilla($q1), diasPeriodoPlanilla($q2), diasPeriodoPlanilla($m)], 'días de un período completo');
    iguales([1, 1, 2], [factorDeduccionesPlanilla($q1), factorDeduccionesPlanilla($q2), factorDeduccionesPlanilla($m)], 'factor de deducciones');
    iguales(15, diasTrabajadosPlanilla($q1, '2020-05-10'), 'empleado antiguo: quincena completa');
    iguales(30, diasTrabajadosPlanilla($m, null), 'sin fecha de ingreso: mes completo');
    iguales(11, diasTrabajadosPlanilla($q1, '2026-02-05'), 'ingresó el 5: del 5 al 15');
    iguales(11, diasTrabajadosPlanilla($q2, '2026-02-20'), 'ingresó el 20: del 20 al 30 (comercial)');
    iguales(21, diasTrabajadosPlanilla($m, '2026-02-10'), 'mensual, ingresó el 10: del 10 al 30');
    iguales(0, diasTrabajadosPlanilla($q1, '2026-02-20'), 'ingresó después del período: no entra');
    iguales('Mensual (1-28)', nombrePeriodoPlanilla($m), 'nombre de la mensual de febrero');
    iguales('2ª Quincena (16-31)', nombrePeriodoPlanilla($q2), 'nombre de la segunda quincena');
    iguales('Mensual', nombrePeriodoPlanilla($m, true), 'nombre corto');
});

prueba('Recibos propios: cada empleado ve solo su recibo de las planillas pagadas, no la planilla ni el de otros', function () use ($pdo) {
    $pdo->beginTransaction();
    try {
        // "Yo": un empleado sin usuario (un empleado solo puede tener uno)
        $yo = (int)$pdo->query("SELECT id FROM empleados e WHERE NOT EXISTS (SELECT 1 FROM usuarios u WHERE u.empleado_id = e.id) ORDER BY id LIMIT 1")->fetchColumn();
        $otro = (int)$pdo->query("SELECT id FROM empleados WHERE id <> $yo ORDER BY id LIMIT 1")->fetchColumn();
        if (!$yo || !$otro) throw new Omitir('se necesitan dos empleados, uno sin usuario');
        $pdo->exec("INSERT INTO roles (clave, nombre, depende_de, aprueba, solo_propios, orden) VALUES ('zz_emp', 'ZZ Empleado', 'admin', 0, 1, 93)");
        $pdo->prepare("INSERT INTO usuarios (nombre, email, password, rol, empleado_id, activo) VALUES ('ZZ Emp', ?, 'x', 'zz_emp', ?, 1)")
            ->execute(['zz.emp.' . bin2hex(random_bytes(3)) . '@prueba.local', $yo]);
        $uid = (int)$pdo->lastInsertId();
        $pdo->exec("INSERT INTO planilla_periodos (numero, anio, mes, quincena, fecha_inicio, fecha_fin, estado) VALUES
            ('ZZPL-1', 2099, 1, 'primera', '2099-01-01', '2099-01-15', 'pagada'), ('ZZPL-2', 2099, 1, 'segunda', '2099-01-16', '2099-01-31', 'aprobada')");
        $pagada = (int)$pdo->query("SELECT id FROM planilla_periodos WHERE numero = 'ZZPL-1'")->fetchColumn();
        $aprobada = (int)$pdo->query("SELECT id FROM planilla_periodos WHERE numero = 'ZZPL-2'")->fetchColumn();
        foreach ([[$pagada, $yo], [$pagada, $otro], [$aprobada, $yo]] as [$p, $e]) {
            $pdo->prepare("INSERT INTO planilla_detalle (periodo_id, empleado_id) VALUES (?, ?)")->execute([$p, $e]);
        }
        roles(true);
        comoUsuario($pdo, $uid);
        afirmar(!puedeAcceder('planillas.php'), 'el empleado no abre el módulo de planillas');
        afirmar(!puedeVerDocumento('plv'), 'por su puesto no ve los recibos');
        iguales(true, esReciboPropio($pdo, 'plv', $pagada, (string)$yo), 've su recibo de la planilla pagada');
        iguales(false, esReciboPropio($pdo, 'plv', $pagada, (string)$otro), 'no ve el recibo de un compañero');
        iguales(false, esReciboPropio($pdo, 'plv', $pagada, null), 'sin emp_id no ve los recibos de todos');
        iguales(false, esReciboPropio($pdo, 'plv', $pagada, "$yo,$otro"), 'emp_id que no es exactamente el suyo');
        iguales(false, esReciboPropio($pdo, 'plv', $aprobada, (string)$yo), 'planilla aún no pagada');
        iguales(false, esReciboPropio($pdo, 'pl', $pagada, (string)$yo), 'la planilla completa sigue bloqueada');
        iguales(false, esReciboPropio($pdo, 'plp', $pagada, (string)$yo), 'la planilla por proyecto sigue bloqueada');
    } finally {
        if ($pdo->inTransaction()) $pdo->rollBack();
        roles(true);
    }
});

prueba('Edición: quien creó el proceso lo edita hasta que alguien lo revisa; después, solo un superior', function () use ($pdo) {
    conEscenario($pdo, function ($u, $per) use ($pdo) {
        comoUsuario($pdo, $u['asistente']); iguales(true, puedeEditar($pdo, 'permisos.php', $per), 'el creador edita su permiso sin revisar');
        comoUsuario($pdo, $u['par']);       afirmar(puedeEditar($pdo, 'permisos.php', $per) !== true, 'alguien fuera de su rama no lo edita');
        comoUsuario($pdo, $u['jefe']);      iguales(true, puedeEditar($pdo, 'permisos.php', $per), 'el superior lo edita');
        registrarPasoFlujo($pdo, 'permisos.php', $per, 'revisado');
        comoUsuario($pdo, $u['asistente']); afirmar(str_contains((string)puedeEditar($pdo, 'permisos.php', $per), 'Ya fue revisado'), 'revisado: el creador ya no lo edita');
        comoUsuario($pdo, $u['jefe']);      iguales(true, puedeEditar($pdo, 'permisos.php', $per), 'revisado: el superior aún lo corrige');
    });
});
require_once RAIZ . '/config/cotizaciones.php';
prueba('Cotizaciones: recomienda el proveedor único y la compra por artículo según los precios', function () {
    $items = [['id' => 1, 'cantidad' => 2], ['id' => 2, 'cantidad' => 10], ['id' => 3, 'cantidad' => 1]];
    $of = [
        ['id' => 10, 'total' => 0, 'precios' => [1 => 100, 2 => 5, 3 => 50]],   // completo: 200 + 50 + 50 = 300
        ['id' => 20, 'total' => 0, 'precios' => [1 => 90,  2 => 6, 3 => 40]],   // completo: 180 + 60 + 40 = 280
        ['id' => 30, 'total' => 0, 'precios' => [2 => 4]],                       // solo el artículo 2: 40
    ];
    $a = analizarCotizacion($items, $of);
    iguales(true, $a['con_detalle'], 'hay precios por artículo');
    iguales(['oferta_id' => 20, 'total' => 280.0, 'completo' => true, 'faltan' => 0], $a['unico'], 'proveedor único: el más barato entre los que cotizaron todo');
    iguales([1 => 20, 2 => 30, 3 => 20], $a['por_articulo']['asignacion'], 'cada artículo al menor precio');
    iguales(260.0, $a['por_articulo']['total'], 'total comprando por artículo');
    iguales(20.0, $a['ahorro'], 'ahorro frente al proveedor único');
    iguales(1, $a['ofertas'][30]['cubre'], 'artículos que cotizó el proveedor parcial');
    // Empate de precio en un artículo (no en el total): va al proveedor único recomendado (menos órdenes de compra)
    $of[0]['precios'][1] = 90; $of[0]['precios'][3] = 60;   // el 10 queda en 290; el único sigue siendo el 20 (280)
    iguales(20, analizarCotizacion($items, $of)['por_articulo']['asignacion'][1], 'el empate va al proveedor único');
    // Nadie cotizó todo: el que más cubre
    $parcial = analizarCotizacion($items, [['id' => 1, 'total' => 0, 'precios' => [1 => 1]], ['id' => 2, 'total' => 0, 'precios' => [1 => 5, 2 => 5]]]);
    iguales([2, false, 1], [$parcial['unico']['oferta_id'], $parcial['unico']['completo'], $parcial['unico']['faltan']], 'sin oferta completa: el que más cubre');
    iguales([3], $parcial['por_articulo']['sin_oferta'], 'artículo sin ninguna oferta');
    // Cotización anterior con montos globales
    $g = analizarCotizacion([], [['id' => 1, 'total' => 500, 'precios' => []], ['id' => 2, 'total' => 450, 'precios' => []]]);
    iguales([false, 2, null], [$g['con_detalle'], $g['unico']['oferta_id'], $g['por_articulo']], 'montos globales: la oferta más baja');
});
prueba('Jerarquía: en la cima del organigrama los colegas del mismo puesto se aprueban entre sí; abajo, no', function () use ($pdo, $accion) {
    conEscenario($pdo, function ($u) use ($pdo, $accion) {
        $pdo->exec("INSERT INTO roles (clave, nombre, depende_de, aprueba, solo_propios, orden) VALUES ('zz_cima', 'ZZ Cima', NULL, 1, 0, 93)");
        $emp = (int)$pdo->query("SELECT id FROM empleados ORDER BY id LIMIT 1")->fetchColumn();
        $nuevo = function (string $rol) use ($pdo) {
            $pdo->prepare("INSERT INTO usuarios (nombre, email, password, rol, activo) VALUES (?,?,?,?,1)")
                ->execute(["ZZ $rol", "zz.$rol." . bin2hex(random_bytes(4)) . '@prueba.local', 'x', $rol]);
            return (int)$pdo->lastInsertId();
        };
        $permiso = function (int $creador, string $num) use ($pdo, $emp) {
            $pdo->prepare("INSERT INTO permisos (numero, empleado_id, fecha_solicitud, fecha_inicio, fecha_fin, dias, tipo, motivo, estado)
                           VALUES (?, ?, CURDATE(), CURDATE(), CURDATE(), 1, 'personal', 'Prueba automática', 'pendiente')")->execute([$num, $emp]);
            $id = (int)$pdo->lastInsertId();
            $pdo->prepare("INSERT INTO registro_usuarios (tabla, registro_id, usuario_id, participacion) VALUES ('permisos', ?, ?, 'creador')")->execute([$id, $creador]);
            return $id;
        };
        $c1 = $nuevo('zz_cima'); $c2 = $nuevo('zz_cima'); $p2 = $nuevo('zz_par');
        roles(true);
        foreach ([$c1, $c2, $p2] as $id) darFacultades($pdo, $id, TODAS_FACULTADES);
        $deCima = $permiso($c1, 'ZZPRUEBA-CIMA');
        comoUsuario($pdo, $c2); iguales(true, $accion($pdo, $deCima, 'revisar'), 'un colega de la cima revisa');
        iguales(true, puedeEditar($pdo, 'permisos.php', $deCima), 'un colega de la cima corrige');
        comoUsuario($pdo, $c1); afirmar($accion($pdo, $deCima, 'revisar') !== true, 'nadie revisa lo que creó, ni en la cima');
        $deMedio = $permiso($u['par'], 'ZZPRUEBA-MEDIO');
        comoUsuario($pdo, $p2); afirmar($accion($pdo, $deMedio, 'revisar') !== true, 'abajo de la cima, un colega del mismo puesto no revisa');
        // Con "sus miembros se revisan entre sí" (p. ej. Administración), sí
        $pdo->exec("UPDATE roles SET aprueba_colegas = 1 WHERE clave = 'zz_par'");
        roles(true);
        iguales(true, $accion($pdo, $deMedio, 'revisar'), 'con la opción del puesto, un colega revisa');
        iguales(true, puedeEditar($pdo, 'permisos.php', $deMedio), 'con la opción del puesto, un colega corrige');
        comoUsuario($pdo, $u['par']); afirmar($accion($pdo, $deMedio, 'revisar') !== true, 'con la opción, tampoco se revisa lo propio');
    });
});
prueba('Jerarquía: los subordinados directos revisan y autorizan los procesos de un puesto alto que lo permite (no los corrigen)', function () use ($pdo, $accion) {
    conEscenario($pdo, function ($u) use ($pdo, $accion) {
        $emp = (int)$pdo->query("SELECT id FROM empleados ORDER BY id LIMIT 1")->fetchColumn();
        // zz_nieto depende del asistente: no es subordinado directo del jefe
        $pdo->exec("INSERT INTO roles (clave, nombre, depende_de, aprueba, solo_propios, orden) VALUES ('zz_nieto', 'ZZ Nieto', 'zz_asistente', 0, 0, 93)");
        $pdo->prepare("INSERT INTO usuarios (nombre, email, password, rol, activo) VALUES ('ZZ Nieto', ?, 'x', 'zz_nieto', 1)")->execute(['zz.nieto.' . bin2hex(random_bytes(3)) . '@prueba.local']);
        $nieto = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO permisos (numero, empleado_id, fecha_solicitud, fecha_inicio, fecha_fin, dias, tipo, motivo, estado)
                       VALUES ('ZZPRUEBA-JEFE', ?, CURDATE(), CURDATE(), CURDATE(), 1, 'personal', 'Prueba automática', 'pendiente')")->execute([$emp]);
        $deJefe = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO registro_usuarios (tabla, registro_id, usuario_id, participacion) VALUES ('permisos', ?, ?, 'creador')")->execute([$deJefe, $u['jefe']]);
        roles(true);
        darFacultades($pdo, $u['asistente'], TODAS_FACULTADES);
        darFacultades($pdo, $nieto, TODAS_FACULTADES);

        comoUsuario($pdo, $u['asistente']);
        afirmar(str_contains((string)$accion($pdo, $deJefe, 'revisar'), 'organigrama'), 'sin la opción, el subordinado no revisa lo del jefe');
        afirmar(!in_array($u['asistente'], nivelesAprobadores($pdo, 'permisos.php', $deJefe, [$u['jefe']])[0] ?? [], true), 'sin la opción, no le llegan los avisos');

        $pdo->exec("UPDATE roles SET aprueban_subordinados = 1 WHERE clave = 'zz_jefe'");
        roles(true);
        iguales(true, $accion($pdo, $deJefe, 'revisar'), 'con la opción, el subordinado directo revisa');
        iguales(true, $accion($pdo, $deJefe, 'rechazar'), 'con la opción, el subordinado directo puede rechazar');
        afirmar(puedeEditar($pdo, 'permisos.php', $deJefe) !== true, 'el subordinado no corrige lo del jefe');
        iguales([$u['asistente']], nivelesAprobadores($pdo, 'permisos.php', $deJefe, [$u['jefe']])[0] ?? [], 'los avisos de revisar le llegan al subordinado');
        comoUsuario($pdo, $nieto);
        afirmar($accion($pdo, $deJefe, 'revisar') !== true, 'quien no depende directamente del jefe no revisa');
        comoUsuario($pdo, $u['jefe']);
        afirmar($accion($pdo, $deJefe, 'revisar') !== true, 'el jefe no revisa lo propio');

        // Revisa el asistente; quien revisó no autoriza, pero otro subordinado directo sí
        comoUsuario($pdo, $u['asistente']);
        registrarPasoFlujo($pdo, 'permisos.php', $deJefe, 'revisado');
        afirmar(str_contains((string)$accion($pdo, $deJefe, 'autorizar'), 'Quien revisó'), 'quien revisó no autoriza');
        $pdo->prepare("INSERT INTO usuarios (nombre, email, password, rol, activo) VALUES ('ZZ Asistente 2', ?, 'x', 'zz_asistente', 1)")->execute(['zz.asistente2.' . bin2hex(random_bytes(3)) . '@prueba.local']);
        $asis2 = (int)$pdo->lastInsertId();
        darFacultades($pdo, $asis2, ['autorizar' => [$u['jefe']]]);
        comoUsuario($pdo, $asis2);
        iguales(true, $accion($pdo, $deJefe, 'autorizar'), 'otro subordinado directo, que eligió al jefe, autoriza');
        // Corregir sigue siendo solo hacia abajo
        iguales(false, enRango('zz_asistente', 'zz_jefe', 'corregir'), 'corregir no alcanza al jefe');
        iguales(true, enRango('zz_asistente', 'zz_jefe', 'autorizar'), 'autorizar alcanza al jefe');
    });
});

prueba('Puesto que revisa los procesos de todos: revisa lo de cualquier puesto (también de sus superiores), sin autorizar ni corregir', function () use ($pdo, $accion) {
    conEscenario($pdo, function ($u, $per) use ($pdo, $accion) {
        $emp = (int)$pdo->query("SELECT id FROM empleados ORDER BY id LIMIT 1")->fetchColumn();
        // zz_revisor está en lo más bajo del organigrama (depende del asistente) y no tiene facultades en Usuarios
        $pdo->exec("INSERT INTO roles (clave, nombre, depende_de, aprueba, solo_propios, orden) VALUES ('zz_revisor', 'ZZ Revisor', 'zz_asistente', 0, 0, 93)");
        $pdo->prepare("INSERT INTO usuarios (nombre, email, password, rol, activo) VALUES ('ZZ Revisor', ?, 'x', 'zz_revisor', 1)")->execute(['zz.revisor.' . bin2hex(random_bytes(3)) . '@prueba.local']);
        $revisor = (int)$pdo->lastInsertId();
        $nuevoPermiso = function (string $num, int $creador) use ($pdo, $emp): int {
            $pdo->prepare("INSERT INTO permisos (numero, empleado_id, fecha_solicitud, fecha_inicio, fecha_fin, dias, tipo, motivo, estado)
                           VALUES (?, ?, CURDATE(), CURDATE(), CURDATE(), 1, 'personal', 'Prueba automática', 'pendiente')")->execute([$num, $emp]);
            $id = (int)$pdo->lastInsertId();
            $pdo->prepare("INSERT INTO registro_usuarios (tabla, registro_id, usuario_id, participacion) VALUES ('permisos', ?, ?, 'creador')")->execute([$id, $creador]);
            return $id;
        };
        $deJefe = $nuevoPermiso('ZZPRUEBA-RT-JEFE', $u['jefe']);
        $propio = $nuevoPermiso('ZZPRUEBA-RT-PROPIO', $revisor);
        roles(true);

        comoUsuario($pdo, $revisor);
        afirmar($accion($pdo, $per, 'revisar') !== true, 'sin la opción no revisa');
        afirmar(!in_array($revisor, nivelesAprobadores($pdo, 'permisos.php', $deJefe, [$u['jefe']])[0] ?? [], true), 'sin la opción no le llegan los avisos');

        $pdo->exec("UPDATE roles SET revisa_todos = 1 WHERE clave = 'zz_revisor'");
        roles(true);
        comoUsuario($pdo, $revisor);
        iguales(true, $accion($pdo, $per, 'revisar'), 'revisa lo de un puesto que está por encima del suyo');
        iguales(true, $accion($pdo, $deJefe, 'revisar'), 'revisa lo del jefe, en otra rama');
        iguales(true, $accion($pdo, $per, 'rechazar'), 'puede rechazar lo que espera revisión');
        afirmar($accion($pdo, $propio, 'revisar') !== true, 'no revisa lo propio');
        afirmar(puedeEditar($pdo, 'permisos.php', $per) !== true, 'no corrige lo de otros');
        iguales(false, enRango('zz_revisor', 'zz_jefe', 'autorizar'), 'no autoriza fuera del organigrama');
        afirmar(in_array($revisor, nivelesAprobadores($pdo, 'permisos.php', $deJefe, [$u['jefe']], 'revisar')[0] ?? [], true), 'le llegan los avisos de revisar en el primer nivel');
        afirmar(!in_array($revisor, array_merge(...nivelesAprobadores($pdo, 'permisos.php', $deJefe, [$u['jefe']], 'autorizar')), true), 'no le llegan los de autorizar');

        // Revisa; luego autoriza otro (el jefe del asistente), nunca quien revisó
        registrarPasoFlujo($pdo, 'permisos.php', $per, 'revisado');
        afirmar($accion($pdo, $per, 'autorizar') !== true, 'quien revisó no autoriza');
        comoUsuario($pdo, $u['jefe']);
        iguales(true, $accion($pdo, $per, 'autorizar'), 'lo autoriza el superior de quien lo creó');

        // Con "solo sus solicitudes" no revisa nada
        $pdo->exec("UPDATE roles SET solo_propios = 1 WHERE clave = 'zz_revisor'");
        roles(true);
        comoUsuario($pdo, $revisor);
        afirmar($accion($pdo, $deJefe, 'revisar') !== true, 'un puesto con "solo sus solicitudes" no revisa aunque tenga la opción');
    });
});
prueba('Caja chica: el responsable la edita (no la elimina) mientras está abierta; liquidada, solo un rango superior', function () use ($pdo) {
    conEscenario($pdo, function ($u) use ($pdo) {
        // Un empleado sin usuario: el asistente pasa a ser su único usuario (el responsable de la caja)
        $emp = (int)$pdo->query("SELECT id FROM empleados WHERE id NOT IN (SELECT empleado_id FROM usuarios WHERE empleado_id IS NOT NULL) ORDER BY id LIMIT 1")->fetchColumn();
        if (!$emp) throw new Omitir('todos los empleados tienen usuario');
        $pdo->exec("UPDATE usuarios SET empleado_id = $emp WHERE id = {$u['asistente']}");   // el asistente (no aprueba) es el responsable
        $pdo->exec("INSERT INTO caja_chica (numero, empleado_id, anticipo, fecha_apertura) VALUES ('ZZPRUEBA-CC', $emp, 1000, CURDATE())");
        $cc = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO registro_usuarios (tabla, registro_id, usuario_id, participacion) VALUES ('caja_chica', ?, ?, 'creador')")->execute([$cc, $u['asistente']]);
        comoUsuario($pdo, $u['asistente']);
        iguales(true, puedeEditar($pdo, 'caja_chica.php', $cc), 'el responsable registra gastos en su caja (aunque la creó)');
        afirmar(puedeEditar($pdo, 'caja_chica.php', $cc, 'eliminar') !== true, 'el responsable no la elimina');
        comoUsuario($pdo, $u['par']); afirmar(puedeEditar($pdo, 'caja_chica.php', $cc) !== true, 'alguien que no es responsable ni superior no la edita');
        $pdo->exec("INSERT INTO ordenes_pago (numero, fecha, beneficiario, concepto, monto, estado, origen_tabla, origen_id)
                    VALUES ('ZZPRUEBA-OP', CURDATE(), 'Prueba', 'Fondo de caja chica', 1000, 'pagada', 'caja_chica', $cc)");
        comoUsuario($pdo, $u['asistente']);
        iguales(true, puedeEditar($pdo, 'caja_chica.php', $cc), 'con el fondo pagado se siguen registrando gastos');
        $pdo->exec("UPDATE caja_chica SET estado = 'liquidada' WHERE id = $cc");
        afirmar(str_contains((string)puedeEditar($pdo, 'caja_chica.php', $cc), 'rango superior'), 'liquidada: el responsable ya no la edita');
        comoUsuario($pdo, $u['jefe']);
        iguales(true, puedeEditar($pdo, 'caja_chica.php', $cc), 'liquidada: el jefe del responsable la corrige');
        afirmar(puedeEditar($pdo, 'caja_chica.php', $cc, 'eliminar') !== true, 'liquidada: no se elimina, ni el jefe');
        comoUsuario($pdo, $u['par']); afirmar(puedeEditar($pdo, 'caja_chica.php', $cc) !== true, 'liquidada: un puesto que no es superior del responsable no la edita');
        // Quien la creó a su nombre sin tener su usuario vinculado a su ficha de empleado: se le dice cómo resolverlo
        $pdo->exec("UPDATE caja_chica SET estado = 'abierta' WHERE id = $cc");
        $pdo->exec("UPDATE usuarios SET empleado_id = NULL WHERE id = {$u['asistente']}");
        comoUsuario($pdo, $u['asistente']);
        afirmar(str_contains((string)puedeEditar($pdo, 'caja_chica.php', $cc), 'Empleado vinculado'), 'sin empleado vinculado, el mensaje no explica cómo resolverlo');
    });
});
require_once RAIZ . '/config/esquema.php';
prueba('Paso único 1.15.1: anula (no borra) las quincenas de octubre 2026 de AHDECO y deja generar la mensual', function () use ($pdo, $pdoMaster) {
    if (!empresaDeBase($pdo, $pdoMaster, '08269016867779')) throw new Omitir('la base de prueba no es la de AHDECO');
    iguales([], cambiosPlanillasAnuladas($pdo), 'la base local tiene el estado "anulada" y no tiene el índice único');
    $cuenta = fn(string $sql) => (int)$pdo->query($sql)->fetchColumn();
    $oct = "anio = 2026 AND mes = 10 AND tipo = 'quincenal'";
    $pdo->beginTransaction();
    try {
        // Escenario: una quincena de octubre con OP pendiente y otra con OP pagada, como antes del paso
        // (si la base ya lo aplicó, se deshace dentro de la transacción)
        $pdo->exec("UPDATE planilla_periodos SET estado = 'procesada' WHERE $oct AND estado = 'anulada'");
        $pdo->exec("DELETE FROM configuracion WHERE clave = 'paso_quincenas_oct2026'");
        $q = $pdo->query("SELECT id FROM planilla_periodos WHERE $oct ORDER BY quincena")->fetchAll(PDO::FETCH_COLUMN);
        if (count($q) < 2) {
            foreach (['primera', 'segunda'] as $i => $qn) if (!isset($q[$i])) {
                $pdo->exec("INSERT INTO planilla_periodos (anio, mes, quincena, tipo, fecha_inicio, fecha_fin, estado) VALUES (2026, 10, '$qn', 'quincenal', '2026-10-01', '2026-10-15', 'procesada')");
                $q[$i] = (int)$pdo->lastInsertId();
            }
        }
        $op = fn(int $pl, string $estado) => $pdo->exec("INSERT INTO ordenes_pago (numero, fecha, beneficiario, concepto, monto, estado, origen_tabla, origen_id)
            VALUES ('ZZOP-$pl-$estado', CURDATE(), 'Planilla', 'Prueba', 100, '$estado', 'planilla_periodos', $pl)");
        $op((int)$q[0], 'pagada'); $op((int)$q[1], 'pendiente');
        $detalle = $cuenta("SELECT COUNT(*) FROM planilla_detalle");
        $otras = $cuenta("SELECT COUNT(*) FROM planilla_periodos WHERE NOT ($oct) AND estado <> 'anulada'");
        $resumen = anularQuincenasOctubre2026($pdo);
        iguales(0, $cuenta("SELECT COUNT(*) FROM planilla_periodos WHERE $oct AND estado <> 'anulada'"), 'quedan quincenas de octubre sin anular');
        afirmar($cuenta("SELECT COUNT(*) FROM planilla_periodos WHERE $oct AND notas LIKE '%planilla mensual%'") >= 2, 'el motivo no quedó en las notas');
        iguales($detalle, $cuenta("SELECT COUNT(*) FROM planilla_detalle"), 'no se borra el detalle: queda como constancia');
        iguales('anulada', $pdo->query("SELECT estado FROM ordenes_pago WHERE numero = 'ZZOP-{$q[1]}-pendiente'")->fetchColumn(), 'la OP pendiente se anula');
        iguales('pagada', $pdo->query("SELECT estado FROM ordenes_pago WHERE numero = 'ZZOP-{$q[0]}-pagada'")->fetchColumn(), 'la OP pagada se conserva');
        iguales($otras, $cuenta("SELECT COUNT(*) FROM planilla_periodos WHERE NOT ($oct) AND estado <> 'anulada'"), 'no tocó otras planillas');
        afirmar((bool)$cuenta("SELECT COUNT(*) FROM configuracion WHERE clave = 'paso_quincenas_oct2026'"), 'no dejó la marca de una sola vez');
        afirmar(str_contains($resumen, 'se conserva'), 'el resumen no menciona la OP pagada que se conserva');
        // La mensual de octubre ya se puede guardar (ocupa el lugar de la 2.ª quincena: sin índice único no choca)
        $pdo->exec("INSERT INTO planilla_periodos (anio, mes, quincena, tipo, fecha_inicio, fecha_fin, estado) VALUES (2026, 10, 'segunda', 'mensual', '2026-10-01', '2026-10-31', 'borrador')");
        iguales(0, $cuenta("SELECT COUNT(*) FROM planilla_periodos WHERE anio = 2026 AND mes = 10 AND estado <> 'anulada' AND tipo = 'quincenal'"), 'la regla del mes ya no ve quincenas vigentes');
    } finally { if ($pdo->inTransaction()) $pdo->rollBack(); }
    foreach ($pdoMaster->query("SELECT db_nombre FROM empresas WHERE rtn <> '08269016867779'") as $otra) {
        try { $db = conectarBD($otra['db_nombre']); } catch (Throwable $e) { continue; }
        iguales(null, empresaDeBase($db, $pdoMaster, '08269016867779'), "{$otra['db_nombre']} no se reconoce como AHDECO");
    }
});

prueba('Flujo de aprobación: todo proceso con flujo muestra su panel (compras y viáticos incluidos)', function () {
    foreach (array_keys(PROCESOS) as $modulo) {
        $src = (string)file_get_contents(RAIZ . "/$modulo");
        afirmar(preg_match('/\$flujoModulo\s*=\s*\'' . preg_quote($modulo, '/') . '\'.*?flujo_aprobacion\.php/s', $src), "$modulo no incluye el panel del flujo (includes/flujo_aprobacion.php)");
        afirmar(isset(NOMBRES_PROCESO[$modulo]), "$modulo no tiene nombre para los avisos (NOMBRES_PROCESO)");
    }
    foreach (['compras_solicitud.php', 'compras_cotizaciones.php', 'compras_orden.php', 'compras_recepcion.php', 'compras_pago.php', 'gastos_viajes.php', 'gastos_solicitud.php'] as $m) {
        afirmar(isset(PROCESOS[$m]), "$m (compras / viáticos) no tiene flujo de aprobación");
    }
});
require_once RAIZ . '/config/cadena.php';
/** Inserta una fila con los valores dados y relleno para las columnas obligatorias sin valor por omisión. */
function insertarMinimo(PDO $pdo, string $tabla, array $v): int {
    foreach ($pdo->query("SHOW COLUMNS FROM `$tabla`")->fetchAll() as $c) {
        if (array_key_exists($c['Field'], $v) || $c['Extra'] === 'auto_increment' || $c['Null'] === 'YES' || $c['Default'] !== null) continue;
        $t = strtolower($c['Type']);
        $v[$c['Field']] = str_starts_with($t, 'date') || str_starts_with($t, 'timestamp') ? date('Y-m-d') : (preg_match('/int|decimal/', $t) ? 1
            : (str_starts_with($t, 'enum') ? trim(explode(',', substr($t, 5))[0], "')") : 'ZZ ' . $c['Field']));
    }
    $pdo->prepare("INSERT INTO `$tabla` (`" . implode('`,`', array_keys($v)) . "`) VALUES (" . implode(',', array_fill(0, count($v), '?')) . ")")->execute(array_values($v));
    return (int)$pdo->lastInsertId();
}
prueba('Cadena del proceso: la misma desde cualquier documento, con todas las órdenes y sin las anuladas', function () use ($pdo) {
    $pdo->beginTransaction();
    try {
        $emp  = (int)$pdo->query("SELECT id FROM empleados ORDER BY id LIMIT 1")->fetchColumn();
        $prov = (int)$pdo->query("SELECT id FROM proveedores ORDER BY id LIMIT 1")->fetchColumn();
        $sc  = insertarMinimo($pdo, 'solicitud_compra', ['numero' => 'ZZSC-1', 'solicitante_id' => $emp, 'estado' => 'adjudicada']);
        $co  = insertarMinimo($pdo, 'cotizaciones', ['numero' => 'ZZCO-1', 'solicitud_id' => $sc, 'estado' => 'aprobada']);
        $ocA = insertarMinimo($pdo, 'ordenes_compra', ['numero' => 'ZZOC-1-A', 'solicitud_id' => $sc, 'cotizacion_id' => $co, 'proveedor_id' => $prov, 'estado' => 'emitida']);
        $ocB = insertarMinimo($pdo, 'ordenes_compra', ['numero' => 'ZZOC-1-B', 'solicitud_id' => null, 'cotizacion_id' => $co, 'proveedor_id' => $prov, 'estado' => 'emitida']);
        $nr  = insertarMinimo($pdo, 'notas_recepcion', ['numero' => 'ZZNR-1', 'orden_compra_id' => $ocA, 'proveedor_id' => $prov]);
        $op  = insertarMinimo($pdo, 'ordenes_pago', ['numero' => 'ZZOP-1', 'orden_compra_id' => $ocB, 'estado' => 'pendiente']);
        insertarMinimo($pdo, 'ordenes_pago', ['numero' => 'ZZOP-1-ANULADA', 'origen_tabla' => 'ordenes_compra', 'origen_id' => $ocA, 'estado' => 'anulada']);
        // La orden de pago va antes de la nota de recepción
        $esperado = [['ZZSC-1'], ['ZZCO-1'], ['ZZOC-1-A', 'ZZOC-1-B'], ['ZZOP-1'], ['ZZNR-1']];
        foreach (['compras_solicitud.php' => $sc, 'compras_cotizaciones.php' => $co, 'compras_orden.php' => $ocB,
                  'compras_recepcion.php' => $nr, 'compras_pago.php' => $op] as $m => $id) {
            iguales($esperado, array_map(fn($p) => array_column($p['docs'], 'numero'), cadenaProceso($pdo, $m, $id)), "cadena de compras desde $m");
        }
        // Viáticos: anticipo → liquidación → órdenes de pago (la del anticipo y la del reembolso)
        $gv  = insertarMinimo($pdo, 'gastos_viaje', ['numero' => 'ZZGV-1', 'empleado_id' => $emp, 'tipo' => 'viaje', 'estado' => 'liquidada']);
        $sg  = insertarMinimo($pdo, 'solicitud_gastos', ['numero' => 'ZZSG-1', 'empleado_id' => $emp, 'viaje_id' => $gv, 'estado' => 'aprobada']);
        $op1 = insertarMinimo($pdo, 'ordenes_pago', ['numero' => 'ZZOP-GV', 'origen_tabla' => 'gastos_viaje', 'origen_id' => $gv, 'estado' => 'pagada']);
        insertarMinimo($pdo, 'ordenes_pago', ['numero' => 'ZZOP-SG', 'solicitud_gastos_id' => $sg, 'estado' => 'pendiente']);
        foreach (['gastos_viajes.php' => $gv, 'gastos_solicitud.php' => $sg, 'compras_pago.php' => $op1] as $m => $id) {
            iguales([['ZZGV-1'], ['ZZSG-1'], ['ZZOP-GV', 'ZZOP-SG']], array_map(fn($p) => array_column($p['docs'], 'numero'), cadenaProceso($pdo, $m, $id)), "cadena de viáticos desde $m");
        }
        // Otros: proceso → su orden de pago
        $cc = insertarMinimo($pdo, 'caja_chica', ['numero' => 'ZZCC-1', 'empleado_id' => $emp]);
        $opc = insertarMinimo($pdo, 'ordenes_pago', ['numero' => 'ZZOP-CC', 'origen_tabla' => 'caja_chica', 'origen_id' => $cc, 'estado' => 'pagada']);
        iguales([['ZZCC-1'], ['ZZOP-CC']], array_map(fn($p) => array_column($p['docs'], 'numero'), cadenaProceso($pdo, 'compras_pago.php', $opc)), 'cadena de caja chica desde su orden de pago');
    } finally { $pdo->rollBack(); }
});

prueba('Anticipo con vehículo: fechas y descripción obligatorias; el acta solo ya autorizado', function () {
    iguales(['requiere_vehiculo' => 0, 'vehiculo_desde' => null, 'vehiculo_hasta' => null, 'vehiculo_descripcion' => null],
        datosVehiculoDelFormulario(['requiere_vehiculo' => '0', 'vehiculo_desde' => '2026-05-01']), 'sin vehículo no guarda sus datos');
    afirmar(is_string(datosVehiculoDelFormulario(['requiere_vehiculo' => '1', 'vehiculo_descripcion' => 'Pick-up'])), 'sin fechas debe rechazarse');
    afirmar(is_string(datosVehiculoDelFormulario(['requiere_vehiculo' => '1', 'vehiculo_desde' => '2026-05-03', 'vehiculo_hasta' => '2026-05-01', 'vehiculo_descripcion' => 'x'])), 'hasta antes de desde');
    afirmar(is_string(datosVehiculoDelFormulario(['requiere_vehiculo' => '1', 'vehiculo_desde' => '2026-05-01', 'vehiculo_hasta' => '2026-05-03', 'vehiculo_descripcion' => '  '])), 'sin descripción');
    iguales(['requiere_vehiculo' => 1, 'vehiculo_desde' => '2026-05-01', 'vehiculo_hasta' => '2026-05-03', 'vehiculo_descripcion' => 'Pick-up para materiales'],
        datosVehiculoDelFormulario(['requiere_vehiculo' => '1', 'vehiculo_desde' => '2026-05-01', 'vehiculo_hasta' => '2026-05-03', 'vehiculo_descripcion' => ' Pick-up para materiales ']), 'con vehículo');
    iguales(3, diasIncluidos('2026-05-01', '2026-05-03'), 'días de uso (ambos incluidos)');
    foreach (['pendiente' => false, 'rechazada' => false, 'aprobada' => true, 'liquidada' => true] as $estado => $esperado) {
        iguales($esperado, actaVehiculoDisponible(['requiere_vehiculo' => 1, 'estado' => $estado]), "acta con el anticipo $estado");
    }
    afirmar(!actaVehiculoDisponible(['requiere_vehiculo' => 0, 'estado' => 'aprobada']), 'sin vehículo no hay acta');
    // Documentos nuevos: con su módulo (permisos) y como documentos del registro (solo sus solicitudes)
    iguales(['gastos_viajes.php'], DOCUMENTOS_MODULO['arv'], 'módulo del acta');
    iguales(['gastos_solicitud.php'], DOCUMENTOS_MODULO['rv'], 'módulo del reporte de viaje');
    afirmar(in_array('arv', SOLICITUDES['gastos_viajes.php']['docs'], true) && in_array('rv', SOLICITUDES['gastos_solicitud.php']['docs'], true), 'docs de SOLICITUDES');
    iguales(['gastos_viajes.php'], DOCUMENTOS_MODULO['ccv'], 'módulo del control de combustible');
    iguales(['compras_pago.php'], DOCUMENTOS_MODULO['cp'], 'módulo del comprobante de pago');
    iguales(['compras_recepcion.php'], DOCUMENTOS_MODULO['nr'], 'módulo del acta de recepción de bienes');
    foreach ([[1, 'UN LEMPIRA CON 00/100'], [21000, 'VEINTIÚN MIL LEMPIRAS CON 00/100'], [4600.5, 'CUATRO MIL SEISCIENTOS LEMPIRAS CON 50/100'],
              [1000000, 'UN MILLÓN DE LEMPIRAS CON 00/100'], [1234567.89, 'UN MILLÓN DOSCIENTOS TREINTA Y CUATRO MIL QUINIENTOS SESENTA Y SIETE LEMPIRAS CON 89/100']]
             as [$monto, $letras]) iguales($letras, montoEnLetras((float)$monto), "monto en letras de $monto");
    afirmar(in_array('ccv', SOLICITUDES['gastos_viajes.php']['docs'], true), 'el control de combustible es documento del anticipo (solo sus solicitudes)');
    $gv = (string)file_get_contents(RAIZ . '/templates/print/gv.php');
    afirmar(str_contains($gv, "requiere_vehiculo") && str_contains($gv, 'SOLICITUD DE VEHÍCULO'), 'gv.php no imprime la solicitud de vehículo');
    afirmar(str_contains((string)file_get_contents(RAIZ . '/templates/print/arv.php'), 'actaVehiculoDisponible'), 'arv.php no valida que el anticipo esté autorizado');
});

prueba('Reporte de viaje: sus fotos van en su propia sección, aparte de los documentos adjuntos', function () use ($pdo) {
    iguales(FOTOS_VIAJE, seccionAdjunto('gastos_solicitud.php', FOTOS_VIAJE), 'sección de la liquidación');
    afirmar(seccionAdjunto('gastos_viajes.php', FOTOS_VIAJE) === null && seccionAdjunto('gastos_solicitud.php', 'Otra') === null, 'solo la sección definida');
    $pdo->beginTransaction();
    try {
        $emp = (int)$pdo->query("SELECT id FROM empleados ORDER BY id LIMIT 1")->fetchColumn();
        $usr = (int)$pdo->query("SELECT id FROM usuarios ORDER BY id LIMIT 1")->fetchColumn();
        $sg = insertarMinimo($pdo, 'solicitud_gastos', ['numero' => 'ZZSG-RV', 'empleado_id' => $emp]);
        foreach ([['factura.pdf', null, 'application/pdf'], ['foto1.jpg', FOTOS_VIAJE, 'image/jpeg'], ['foto2.png', FOTOS_VIAJE, 'image/png']] as [$nom, $cat, $mime]) {
            $pdo->prepare("INSERT INTO adjuntos (tabla, registro_id, categoria, nombre, archivo, mime, tamano, usuario_id) VALUES ('solicitud_gastos', ?, ?, ?, ?, ?, 1, ?)")
                ->execute([$sg, $cat, $nom, "solicitud_gastos/$sg/$nom", $mime, $usr]);
        }
        iguales(['factura.pdf'], array_column(adjuntosPanel($pdo, 'gastos_solicitud.php', $sg), 'nombre'), 'documentos adjuntos sin las fotos');
        iguales(['foto1.jpg', 'foto2.png'], array_column(adjuntosPanel($pdo, 'gastos_solicitud.php', $sg, FOTOS_VIAJE), 'nombre'), 'fotos del reporte');
    } finally { $pdo->rollBack(); }
    $tpl = (string)file_get_contents(RAIZ . '/templates/print/rv.php');
    afirmar(str_contains($tpl, 'fotosParaImprimir') && str_contains($tpl, 'FORMULARIO DE REPORTE DE VIAJE'), 'rv.php no imprime el reporte con sus fotos');
});

prueba('Caja chica: al liquidarla con gastos de más, el reembolso sale con su propia orden de pago (-B)', function () use ($pdo) {
    $pdo->beginTransaction();
    try {
        $emp = (int)$pdo->query("SELECT id FROM empleados ORDER BY id LIMIT 1")->fetchColumn();
        $cc  = insertarMinimo($pdo, 'caja_chica', ['numero' => 'CC26-9871', 'empleado_id' => $emp, 'anticipo' => 1000, 'total_gastos' => 1250,
                                                   'saldo' => -250, 'estado' => 'abierta', 'historico' => 0]);
        $op = fn(int $re) => $pdo->query("SELECT numero, monto, estado FROM ordenes_pago WHERE origen_tabla = 'caja_chica' AND origen_id = $cc AND reembolso = $re")->fetch();
        // Al abrirla: la orden de pago del fondo
        iguales('OP26-9871', generarOrdenPago($pdo, 'caja_chica', $cc), 'orden de pago del fondo');
        afirmar(generarOrdenPago($pdo, 'caja_chica', $cc, true) === null, 'abierta no debe generar el reembolso');
        // Al liquidarla: el reembolso de lo gastado de más, con sufijo
        $pdo->exec("UPDATE caja_chica SET estado = 'liquidada' WHERE id = $cc");
        iguales('OP26-9871-B', generarOrdenPago($pdo, 'caja_chica', $cc, true), 'orden de pago del reembolso');
        iguales('OP26-9871-B', generarOrdenPago($pdo, 'caja_chica', $cc, true), 'no debe duplicar el reembolso');
        iguales(250.0, (float)$op(1)['monto'], 'monto del reembolso');
        iguales(1000.0, (float)$op(0)['monto'], 'la del fondo no cambia');
        // Un superior corrige los gastos: el reembolso se ajusta; sin gastos de más se anula; si vuelven, se reactiva
        $pdo->exec("UPDATE caja_chica SET total_gastos = 1400, saldo = -400 WHERE id = $cc");
        actualizarOrdenPago($pdo, 'caja_chica', $cc);
        iguales(400.0, (float)$op(1)['monto'], 'reembolso tras la corrección');
        $pdo->exec("UPDATE caja_chica SET total_gastos = 900, saldo = 100 WHERE id = $cc");
        actualizarOrdenPago($pdo, 'caja_chica', $cc);
        iguales('anulada', $op(1)['estado'], 'sin gastos de más el reembolso se anula');
        $pdo->exec("UPDATE caja_chica SET total_gastos = 1100, saldo = -100 WHERE id = $cc");
        actualizarOrdenPago($pdo, 'caja_chica', $cc);
        iguales(['OP26-9871-B', 100.0, 'pendiente'], [$op(1)['numero'], (float)$op(1)['monto'], $op(1)['estado']], 'el reembolso se reactiva');
        // El fondo pagado no cierra la caja; el reembolso pagado sí
        $pdo->exec("UPDATE ordenes_pago SET estado = 'pagada' WHERE origen_tabla = 'caja_chica' AND origen_id = $cc AND reembolso = 0");
        afirmar(motivoCierre($pdo, 'caja_chica.php', $cc) === null, 'el fondo pagado no debe cerrar la caja');
        $pdo->exec("UPDATE ordenes_pago SET estado = 'pagada' WHERE origen_tabla = 'caja_chica' AND origen_id = $cc AND reembolso = 1");
        afirmar(motivoCierre($pdo, 'caja_chica.php', $cc) !== null, 'el reembolso pagado debe cerrar la caja');
        // Sin fondo (caja de puro reembolso): la única orden de pago, al liquidar, toma el número sin sufijo
        $cc2 = insertarMinimo($pdo, 'caja_chica', ['numero' => 'CC26-9872', 'empleado_id' => $emp, 'anticipo' => 0, 'total_gastos' => 300,
                                                    'saldo' => -300, 'estado' => 'liquidada', 'historico' => 0]);
        afirmar(generarOrdenPago($pdo, 'caja_chica', $cc2) === null, 'sin fondo no hay orden de pago del fondo');
        iguales('OP26-9872', generarOrdenPago($pdo, 'caja_chica', $cc2, true), 'reembolso de una caja sin fondo');
        // Con saldo a devolver no hay reembolso
        $cc3 = insertarMinimo($pdo, 'caja_chica', ['numero' => 'CC26-9873', 'empleado_id' => $emp, 'anticipo' => 1000, 'total_gastos' => 850,
                                                    'saldo' => 150, 'estado' => 'liquidada', 'historico' => 0]);
        afirmar(generarOrdenPago($pdo, 'caja_chica', $cc3, true) === null, 'con saldo a devolver no debe haber reembolso');
    } finally { $pdo->rollBack(); $GLOBALS['_correos_notificacion'] = []; }
    afirmar(str_contains((string)file_get_contents(RAIZ . '/caja_chica.php'), "generarOrdenPago(\$pdo, 'caja_chica', \$ccId, true)"),
        'caja_chica.php no genera el reembolso al liquidar');
});

prueba('Compras: la nota de recepción solo se registra sobre una orden de compra con orden de pago vigente', function () use ($pdo) {
    $pdo->beginTransaction();
    try {
        $prov = (int)$pdo->query("SELECT id FROM proveedores ORDER BY id LIMIT 1")->fetchColumn();
        $oc = insertarMinimo($pdo, 'ordenes_compra', ['numero' => 'ZZOC-NR', 'proveedor_id' => $prov, 'estado' => 'emitida']);
        afirmar(!compraTieneOrdenPago($pdo, $oc), 'sin orden de pago no debe permitir la recepción');
        insertarMinimo($pdo, 'ordenes_pago', ['numero' => 'ZZOP-NR-A', 'origen_tabla' => 'ordenes_compra', 'origen_id' => $oc, 'estado' => 'anulada']);
        afirmar(!compraTieneOrdenPago($pdo, $oc), 'una orden de pago anulada no cuenta');
        insertarMinimo($pdo, 'ordenes_pago', ['numero' => 'ZZOP-NR', 'origen_tabla' => 'ordenes_compra', 'origen_id' => $oc, 'estado' => 'pendiente']);
        afirmar(compraTieneOrdenPago($pdo, $oc), 'con la orden de pago automática sí se permite');
    } finally { $pdo->rollBack(); }
    afirmar(str_contains((string)file_get_contents(RAIZ . '/compras_recepcion.php'), 'compraTieneOrdenPago'), 'compras_recepcion.php no valida la orden de pago al guardar');
});

prueba('Cadena del proceso: la muestran todos los módulos de compras, viáticos y los que generan orden de pago', function () {
    foreach (array_unique(array_merge(array_keys(CADENA_COMPRAS), array_keys(CADENA_VIATICOS), array_keys(CADENA_ORIGENES))) as $m) {
        afirmar(preg_match('/\$cadModulo\s*=\s*\'' . preg_quote($m, '/') . '\'.*?cadena_proceso\.php/s', (string)file_get_contents(RAIZ . "/$m")), "$m no muestra la cadena del proceso");
    }
});