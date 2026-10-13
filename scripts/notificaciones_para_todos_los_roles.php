<?php
// scripts/notificaciones_para_todos_los_roles.php
//
// Le da `modulo_notificaciones` a todos los roles INTERNOS, para que la campana y la pantalla de
// Notificaciones estén en el menú de cualquiera que trabaje en la bodega.
//
// Hoy el único que no lo tenía era Despacho, que es justamente el rol al que más le llega: los
// avisos de pedidos sin despachar y las citas nuevas son suyos.
//
// POR QUÉ ESTO NO ABRE NADA DE MÁS. El módulo es el continente, no el contenido. Lo que cada quien
// ve adentro sigue decidiéndose permiso por permiso:
//
//   · las alertas de vencimiento piden `notificaciones_vencimiento`;
//   · la bandeja de productos nuevos pide `notificaciones_productos_nuevos`;
//   · y las notificaciones personales de la campana se filtran por tipo contra el permiso del
//     módulo del que hablan (ver PERMISO_POR_TIPO_NOTIFICACION en el modelo).
//
// Un rol que entre sin ninguno de esos permisos ve la pantalla vacía, que es lo correcto: no es
// que le escondamos una sección, es que no tiene nada que le corresponda.
//
// EL ROL VISITANTE QUEDA FUERA, y no por olvido. Es gente de afuera —proveedores y
// transportadores— cuyo sistema entero son las dos pantallas públicas de citas. No participa de
// ningún flujo interno, así que su campana estaría siempre vacía y el enlace del menú solo le
// daría superficie que no le corresponde.
//
// Se puede correr las veces que haga falta: el INSERT es IGNORE.

require_once __DIR__ . '/../config/config.php';

if (PHP_SAPI !== 'cli' && !defined('EJECUTADO_DESDE_INSTALADOR')) {
    http_response_code(403);
    exit("Este script se corre desde la línea de comandos.\n");
}

const ROL_VISITANTE_SIN_NOTIFICACIONES = 7;

$otorgar = $pdo->prepare(
    "INSERT IGNORE INTO rolespermisos (id_rol, id_permiso)
     SELECT r.id_rol, p.id_permiso
       FROM roles r, permisos p
      WHERE p.nombre_permiso = 'modulo_notificaciones'
        AND r.id_rol <> ?"
);
$otorgar->execute([ROL_VISITANTE_SIN_NOTIFICACIONES]);

echo "permiso   modulo_notificaciones -> todos los roles internos ({$otorgar->rowCount()} nuevos)\n\n";

echo "== Cómo queda ==\n";
$resumen = $pdo->query(
    "SELECT r.id_rol, r.nombre_rol,
            MAX(CASE WHEN p.nombre_permiso = 'modulo_notificaciones' THEN 1 ELSE 0 END) AS tiene
       FROM roles r
       LEFT JOIN rolespermisos rp ON rp.id_rol = r.id_rol
       LEFT JOIN permisos p ON p.id_permiso = rp.id_permiso
      GROUP BY r.id_rol, r.nombre_rol
      ORDER BY r.id_rol"
);
foreach ($resumen as $fila) {
    printf("  %d  %-26s %s\n", $fila['id_rol'], $fila['nombre_rol'],
        $fila['tiene'] ? 'tiene Notificaciones' : '—');
}

echo "\nQuien esté dentro del sistema tiene que salir y volver a entrar:\n";
echo "los permisos se leen de la sesión, que se arma al iniciarla.\n";
