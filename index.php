<?php
// index.php
// Entrada de la raíz del proyecto. Quien escriba solo la dirección del servidor
// (http://10.7.12.119/proyecto_bogeda/) antes recibía un 403: la carpeta no tenía índice y el
// .htaccess prohíbe listarla. Ahora llega a la portada.
require_once __DIR__ . '/config/config.php';
header('Location: ' . BASE_URL . '/public/login.php');
exit();
