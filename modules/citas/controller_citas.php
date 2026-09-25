<?php
// modules/citas/controller_citas.php
// Lado INTERNO del módulo de citas: ver la agenda, confirmar y rechazar.
//
// Quien agenda desde afuera no pasa por acá, sino por public/agendar_cita.php, que es la única
// pantalla del sistema sin inicio de sesión. Todo lo de este archivo exige el permiso
// modulo_citas.
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth_guard.php';
require_once __DIR__ . '/../../config/permisos.php';
require_once __DIR__ . '/../../config/csrf.php';
require_once __DIR__ . '/../../config/helper_actividades.php';
require_once __DIR__ . '/model_citas.php';

requierePermiso('modulo_citas', BASE_URL . '/public/login.php');

$accion = $_GET['accion'] ?? '';
$vista  = BASE_URL . '/modules/citas/views/citas.php';

switch ($accion) {

    // -------------------------------------------------------------
    // AJAX: la agenda de un día, para moverse entre días sin recargar
    // -------------------------------------------------------------
    case 'dia':
        header('Content-Type: application/json; charset=utf-8');
        $fecha = trim($_GET['fecha'] ?? '');
        if (!esFechaDeCitaValida($fecha)) {
            $fecha = date('Y-m-d');
        }
        echo json_encode([
            'fecha'     => $fecha,
            'habil'     => esDiaHabilDeCitas($fecha),
            'franjas'   => franjasDelDia($pdo, $fecha, true),
            'pendientes' => contarCitasPendientes($pdo),
        ], JSON_UNESCAPED_UNICODE);
        exit;

    // -------------------------------------------------------------
    // AJAX: las citas de una semana, para detectar si algo cambió
    //
    // Devuelve una lista plana (no la cuadrícula) porque quien la consume solo compara: le
    // alcanza con saber qué citas hay y en qué estado, no dónde van dibujadas.
    // -------------------------------------------------------------
    case 'semana':
        header('Content-Type: application/json; charset=utf-8');
        $fecha = trim($_GET['fecha'] ?? '');
        if (!esFechaDeCitaValida($fecha)) {
            $fecha = date('Y-m-d');
        }
        $lunes = lunesDeLaSemana($fecha);

        $lista = [];
        foreach (citasDeLaSemana($pdo, $lunes) as $fechaDia => $porHora) {
            foreach ($porHora as $hora => $cita) {
                $lista[] = [
                    'fecha'   => $fechaDia,
                    'hora'    => $hora,
                    'id_cita' => (int) $cita['id_cita'],
                    'estado'  => $cita['estado'],
                ];
            }
        }

        echo json_encode([
            'lunes'      => $lunes,
            'citas'      => $lista,
            'pendientes' => contarCitasPendientes($pdo),
        ], JSON_UNESCAPED_UNICODE);
        exit;

    // -------------------------------------------------------------
    // Confirmar o rechazar una cita
    // -------------------------------------------------------------
    case 'gestionar':
        validarCSRF();

        $idCita = (int) ($_POST['id_cita'] ?? 0);
        $nuevoEstado = $_POST['estado'] ?? '';
        $motivo = trim($_POST['motivo'] ?? '');
        $fechaVolver = esFechaDeCitaValida($_POST['fecha'] ?? '') ? $_POST['fecha'] : date('Y-m-d');

        // El motivo del rechazo NO es opcional, y se comprueba acá además del `required` del
        // formulario: ese atributo lo salta cualquiera con las herramientas del navegador, y sin
        // motivo el proveedor ve "no aprobada" sin la menor idea de qué hacer.
        if ($nuevoEstado === 'Rechazada' && $motivo === '') {
            header('Location: ' . $vista . '?fecha=' . $fechaVolver . '&error=cita_motivo_requerido');
            exit();
        }

        $cita = obtenerCita($pdo, $idCita);
        if (!$cita) {
            header('Location: ' . $vista . '?fecha=' . $fechaVolver . '&error=invalid_id');
            exit();
        }

        if (!gestionarCita($pdo, $idCita, $nuevoEstado, $_SESSION['usuario_id'], $motivo)) {
            // El caso normal de que falle: otra persona ya la respondió desde su pantalla.
            header('Location: ' . $vista . '?fecha=' . $fechaVolver . '&error=cita_ya_gestionada');
            exit();
        }

        registrarActividad(
            $pdo,
            $_SESSION['usuario_id'],
            'Citas',
            $nuevoEstado === 'Confirmada' ? 'Confirmó una cita' : 'Rechazó una cita',
            sprintf('%s la cita %s de %s para el %s a las %s%s',
                $nuevoEstado === 'Confirmada' ? 'Confirmó' : 'Rechazó',
                $cita['codigo'], $cita['empresa'],
                date('d/m/Y', strtotime($cita['fecha'])), substr($cita['hora'], 0, 5),
                $motivo !== '' ? ' (motivo: ' . $motivo . ')' : '')
        );

        header('Location: ' . $vista . '?fecha=' . $fechaVolver
             . '&exito=' . ($nuevoEstado === 'Confirmada' ? 'cita_confirmada' : 'cita_rechazada'));
        exit();

    default:
        header('Location: ' . $vista);
        exit();
}
