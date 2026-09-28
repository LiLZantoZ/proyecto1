<?php
// scripts/crear_rol_visitante.php
//
// Crea el rol 7, VISITANTE: la gente de afuera —proveedores y transportadores— que entra al
// sistema únicamente a pedir hora para cargar o descargar y a ver en qué quedó esa solicitud.
//
// NO RECIBE NINGÚN PERMISO, y eso no es un olvido. Las dos pantallas a las que llega
// (public/agendar_cita.php y public/estado_cita.php) son públicas: no exigen sesión y así se
// quedan. Su cuenta no abre nada que estuviera cerrado; le da un panel donde las dos cosas que
// necesita están juntas, en vez de tener que guardarse dos direcciones. Como no tiene permisos,
// cada requierePermiso() del sistema lo rebota sin que haya que escribir una sola excepción.
//
// El id es fijo (7) porque panelDeInicioDelRol() en config/config.php decide con él a qué panel
// entra cada rol. Con otro número, un Visitante iniciaría sesión y no llegaría a ninguna parte.
//
// Se puede correr las veces que haga falta: el INSERT es IGNORE y el UPDATE deja la descripción
// como debe estar sin depender de cómo estaba.

require_once __DIR__ . '/../config/config.php';

if (PHP_SAPI !== 'cli' && !defined('EJECUTADO_DESDE_INSTALADOR')) {
    http_response_code(403);
    exit("Este script se corre desde la línea de comandos.\n");
}

const ROL_VISITANTE = 7;
const DESCRIPCION_VISITANTE = 'Proveedores y transportadores: solo agendan y consultan citas de cargue y descargue';

$pdo->prepare("INSERT IGNORE INTO roles (id_rol, nombre_rol, descripcion) VALUES (?, 'Visitante', ?)")
    ->execute([ROL_VISITANTE, DESCRIPCION_VISITANTE]);

$pdo->prepare("UPDATE roles SET nombre_rol = 'Visitante', descripcion = ? WHERE id_rol = ?")
    ->execute([DESCRIPCION_VISITANTE, ROL_VISITANTE]);

echo "rol       7 -> Visitante (sin permisos: sus dos pantallas son públicas)\n";

// Una comprobación barata que vale la pena: si alguien le otorgara un permiso a este rol por
// error, dejaría de ser "solo citas" y nadie se enteraría hasta que abriera un módulo que no
// le toca.
$cuantos = $pdo->prepare("SELECT COUNT(*) FROM rolespermisos WHERE id_rol = ?");
$cuantos->execute([ROL_VISITANTE]);
$tiene = (int) $cuantos->fetchColumn();

if ($tiene > 0) {
    echo "AVISO     el rol Visitante tiene {$tiene} permiso(s) asignado(s); debería tener 0.\n";
} else {
    echo "permisos  rol 7 -> 0, como corresponde\n";
}
