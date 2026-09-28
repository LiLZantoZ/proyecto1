<?php
// scripts/separar_rol_administrador.php
//
// Parte en dos el rol que hasta ahora lo podía todo:
//
//   · El rol 1 pasa a llamarse ADMINISTRATIVO y pierde `modulo_usuarios`. Sigue entrando a
//     todos los demás módulos — inventario, trazabilidad, rendimiento, despacho, citas — pero
//     ya no administra cuentas ni descarga backups de la base.
//   · Nace el rol 6, ADMINISTRADOR, con TODOS los permisos que existan en la tabla.
//
// POR QUÉ SE MUEVEN LAS CUENTAS. Si el rol 1 pierde `modulo_usuarios` y nadie queda con ese
// permiso, no hay forma de entrar a Administrar Usuarios — ni siquiera para crear la primera
// cuenta del rol nuevo. Quien hoy tiene el rol 1 lo tiene porque se le dio acceso total, así
// que conserva ese acceso pasando al rol 6, y desde ahí se va bajando a Administrativo a quien
// corresponda. Lo contrario —dejarlos en el rol 1— quita hoy una capacidad que tenían, y deja
// la pantalla de usuarios sin nadie que pueda abrirla.
//
// Se puede correr las veces que haga falta:
//   · Los INSERT son IGNORE y los UPDATE solo tocan lo que todavía no está como debe.
//   · El traslado de cuentas ocurre UNA sola vez, la primera, cuando el rol 6 todavía no tiene
//     ninguna. Si no fuera así, una segunda corrida volvería a ascender a quien ya se hubiera
//     bajado a Administrativo a propósito.
//
// OJO: los permisos se cargan en la sesión al iniciarla (cargarPermisosEnSesion), así que quien
// esté dentro del sistema no ve el cambio hasta volver a entrar.

require_once __DIR__ . '/../config/config.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Este script se corre desde la línea de comandos.\n");
}

const ROL_ADMINISTRATIVO = 1;
const ROL_ADMINISTRADOR  = 6;

echo "== Separar Administrativo / Administrador ==\n\n";

// ---------------------------------------------------------------------------------------------
// 1. El rol 1 pasa a llamarse Administrativo
// ---------------------------------------------------------------------------------------------
// El nombre importa más de lo que parece: la pantalla de acceso ya lo llamaba "Administrativo"
// mientras la base decía "Administrador", y el rol nuevo se llama justamente así. Con los dos
// con el mismo nombre, el desplegable de Administrar Usuarios mostraría dos opciones idénticas.
$pdo->prepare(
    "UPDATE roles
        SET nombre_rol = 'Administrativo',
            descripcion = 'Acceso a todos los módulos salvo Administrar Usuarios'
      WHERE id_rol = ?"
)->execute([ROL_ADMINISTRATIVO]);
echo "rol       1 -> Administrativo\n";

// ---------------------------------------------------------------------------------------------
// 2. Nace el rol Administrador
// ---------------------------------------------------------------------------------------------
// El id es fijo (6) porque panelDeInicioDelRol() en config/config.php decide con él a qué panel
// entra cada rol. Con otro número, nadie de este rol llegaría a ninguna parte al iniciar sesión.
$pdo->prepare(
    "INSERT IGNORE INTO roles (id_rol, nombre_rol, descripcion)
     VALUES (?, 'Administrador', 'Acceso total al sistema, incluida la administración de usuarios')"
)->execute([ROL_ADMINISTRADOR]);
echo "rol       6 -> Administrador\n";

// ---------------------------------------------------------------------------------------------
// 3. El Administrador recibe TODO
// ---------------------------------------------------------------------------------------------
// Se otorga por barrido de la tabla entera y no con una lista escrita a mano: "acceso a todo" es
// literalmente eso, y una lista habría que acordarse de ampliarla cada vez que un módulo nuevo
// siembre su permiso — que es justo lo que nadie recuerda hacer.
$otorgados = $pdo->prepare(
    "INSERT IGNORE INTO rolespermisos (id_rol, id_permiso) SELECT ?, id_permiso FROM permisos"
);
$otorgados->execute([ROL_ADMINISTRADOR]);
$totalPermisos = (int) $pdo->query("SELECT COUNT(*) FROM permisos")->fetchColumn();
echo "permisos  rol 6 -> los {$totalPermisos} que existen ({$otorgados->rowCount()} nuevos)\n";

// ---------------------------------------------------------------------------------------------
// 4. El Administrativo deja de administrar usuarios
// ---------------------------------------------------------------------------------------------
// Ese permiso es el que abre Administrar Usuarios Y el que deja descargar el backup completo de
// la base (modules/usuarios/backup_controller.php lo exige aparte). Las dos cosas se van juntas,
// y tiene sentido: quien no administra cuentas tampoco se lleva la base entera.
$quitado = $pdo->prepare(
    "DELETE rp FROM rolespermisos rp
       JOIN permisos p ON p.id_permiso = rp.id_permiso
      WHERE rp.id_rol = ? AND p.nombre_permiso = 'modulo_usuarios'"
);
$quitado->execute([ROL_ADMINISTRATIVO]);
echo "permisos  rol 1 -> se le quita modulo_usuarios"
   . ($quitado->rowCount() ? "\n" : " (ya no lo tenía)\n");

// ---------------------------------------------------------------------------------------------
// 5. Las cuentas que hoy son rol 1 pasan a Administrador
// ---------------------------------------------------------------------------------------------
// Solo la primera vez, cuando el rol nuevo todavía no tiene a nadie. Después de eso, quién es
// Administrador y quién Administrativo lo decide la pantalla de usuarios, no este script.
$cuantos = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE id_rol = ?");
$cuantos->execute([ROL_ADMINISTRADOR]);

if ((int) $cuantos->fetchColumn() > 0) {
    echo "usuarios  el rol 6 ya tiene cuentas: no se mueve ninguna\n";
} else {
    $movidos = $pdo->prepare("UPDATE usuarios SET id_rol = ? WHERE id_rol = ?");
    $movidos->execute([ROL_ADMINISTRADOR, ROL_ADMINISTRATIVO]);
    echo "usuarios  {$movidos->rowCount()} cuenta(s) del rol 1 pasan a Administrador\n";
}

// ---------------------------------------------------------------------------------------------
// Resumen
// ---------------------------------------------------------------------------------------------
echo "\n== Cómo queda ==\n";
$resumen = $pdo->query(
    "SELECT r.id_rol, r.nombre_rol,
            COUNT(DISTINCT rp.id_permiso) AS permisos,
            (SELECT COUNT(*) FROM usuarios u WHERE u.id_rol = r.id_rol) AS cuentas
       FROM roles r
       LEFT JOIN rolespermisos rp ON rp.id_rol = r.id_rol
      GROUP BY r.id_rol, r.nombre_rol
      ORDER BY r.id_rol"
);
foreach ($resumen as $fila) {
    printf("  %d  %-26s %2d permisos  %d cuenta(s)\n",
        $fila['id_rol'], $fila['nombre_rol'], $fila['permisos'], $fila['cuentas']);
}

echo "\nListo. Quien esté dentro del sistema tiene que salir y volver a entrar:\n";
echo "los permisos se leen de la sesión, que se arma al iniciarla.\n";
