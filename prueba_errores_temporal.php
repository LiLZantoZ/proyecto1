<?php
// ARCHIVO TEMPORAL DE VERIFICACIÓN — se borra al terminar la prueba.
require_once __DIR__ . '/config/config.php';

switch ($_GET['tipo'] ?? '') {
    case 'excepcion':
        throw new RuntimeException('Fallo provocado a proposito para probar el manejador');
    case 'fatal':
        $nada = null;
        $nada->metodoQueNoExiste();
        break;
    case 'json':
        header('Content-Type: application/json');
        echo json_encode(['paso' => 1]);
        throw new RuntimeException('Fallo despues de empezar a escribir JSON');
    case 'memoria':
        trigger_error('Error de usuario provocado', E_USER_ERROR);
        break;
    default:
        echo "sin tipo";
}
