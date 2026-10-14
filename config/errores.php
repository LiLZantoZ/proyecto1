<?php
// config/errores.php
// La red de seguridad del sistema: ningún error llega crudo al usuario, y ninguno se pierde.
//
// QUÉ PASABA ANTES. El proyecto ya tenía un catálogo de mensajes amables (config/mensajes.php)
// para los errores PREVISTOS — los que un controlador detecta y devuelve como ?error=codigo. Pero
// los IMPREVISTOS no pasaban por ahí, porque no había ningún manejador global:
//
//   · un error fatal de PHP dejaba la página cortada a la mitad, o en blanco en producción
//     (display_errors=0 esconde el texto, pero no completa la página);
//   · una excepción sin atrapar escupía el mensaje y la traza con rutas del servidor;
//   · un fetch que fallaba solo hacía console.error: para quien está trabajando, el botón
//     simplemente no hacía nada.
//
// QUÉ HACE AHORA. Tres manejadores atrapan todo lo que PHP puede tirar, y cada corte termina en
// lo mismo: QUÉ pasó en palabras, QUÉ hacer, y un CÓDIGO DE REFERENCIA. El detalle técnico va al
// log, nunca a la pantalla.
//
// EL CÓDIGO DE REFERENCIA es la pieza que hace esto útil de verdad. El usuario no puede leer un
// stack trace, pero sí puede leer «ERR-261014-9F3A» por teléfono; con eso, quien administra lo
// busca en el log y ve el archivo, la línea y la traza completa del caso exacto. Sin él, el
// reporte sería "me salió un error" y habría que adivinar.

// =================================================================================================
// Cómo responder: ¿pantalla o JSON?
// =================================================================================================

// La aplicación pide datos con fetch() en 34 lugares. Si a una de esas peticiones se le contesta
// con una página HTML de error, el JSON.parse del navegador revienta y el usuario no ve nada.
//
// `Sec-Fetch-Dest` lo resuelve sin tocar los 34 llamados: el navegador lo manda solo, y vale
// 'document' en una navegación normal y 'empty' en un fetch. Es el mismo criterio que ya usaba
// validarCSRF() para decidir entre redirigir y devolver JSON — acá se centraliza para que los dos
// no puedan separarse. Los otros dos encabezados son el respaldo para clientes que no lo mandan
// (las pruebas automatizadas con cURL, entre otros).
function peticionEsperaJson() {
    $destino = $_SERVER['HTTP_SEC_FETCH_DEST'] ?? '';
    if ($destino !== '') {
        return $destino !== 'document';
    }

    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') {
        return true;
    }

    $acepta = $_SERVER['HTTP_ACCEPT'] ?? '';
    return $acepta !== '' && strpos($acepta, 'application/json') !== false
        && strpos($acepta, 'text/html') === false;
}

// Si la respuesta ya empezó a salir con tipo JSON, hay que seguir hablando JSON aunque
// Sec-Fetch-Dest diga otra cosa: a mitad de una respuesta no se puede cambiar de idioma.
function respuestaYaEsJson() {
    foreach (headers_list() as $encabezado) {
        if (stripos($encabezado, 'content-type:') === 0 && stripos($encabezado, 'json') !== false) {
            return true;
        }
    }
    return false;
}

// =================================================================================================
// La referencia y el registro
// =================================================================================================

// Corto a propósito: tiene que poder dictarse por teléfono o copiarse a mano sin equivocarse.
// Lleva la fecha adelante para que, al buscarlo en el log, se sepa de entrada por dónde mirar.
function referenciaDeError() {
    return 'ERR-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
}

// El detalle completo va SIEMPRE al log, nunca a la pantalla: un mensaje de excepción puede traer
// la ruta del servidor, el nombre de la base o un fragmento de consulta.
//
// Se escribe en una sola línea con la referencia adelante para poder encontrarlo con un buscador
// de texto, y la traza va aparte porque es lo único que ocupa varias líneas.
function registrarFalloEnLog($referencia, $titulo, $detalle, $traza = '') {
    $usuario = $_SESSION['usuario_id'] ?? 'sin sesión';
    $url     = $_SERVER['REQUEST_URI'] ?? 'CLI';
    $metodo  = $_SERVER['REQUEST_METHOD'] ?? '-';

    error_log("[{$referencia}] {$titulo}: {$detalle} | {$metodo} {$url} | usuario: {$usuario}");
    if ($traza !== '') {
        error_log("[{$referencia}] traza: {$traza}");
    }
}

// =================================================================================================
// La respuesta al usuario
// =================================================================================================

// Texto único para todos los cortes imprevistos. No se intenta adivinar qué falló —si se supiera,
// sería un error previsto y tendría su propio mensaje en config/mensajes.php—, así que lo honesto
// es decir que no se completó, que no se guardó nada a medias que el usuario deba deshacer, y
// cómo seguir.
function textoDeFalloInesperado($referencia) {
    return [
        'mensaje'      => 'El sistema no pudo completar esa operación.',
        'recomendacion' => 'Volvé a intentarlo en un momento. Si vuelve a pasar, pasale este código '
                        . "al administrador: {$referencia} — con él puede ver en el registro del "
                        . 'servidor qué falló exactamente.',
        'referencia'   => $referencia,
    ];
}

// En desarrollo (XAMPP local) sí se muestra el detalle técnico, porque ahí el usuario es quien
// programa y esconderle la causa solo le hace perder tiempo. En producción nunca.
function detalleVisibleEnDesarrollo($detalle) {
    return (defined('APP_ENV') && APP_ENV !== 'production') ? $detalle : null;
}

function responderFalloInesperado($referencia, $detalleTecnico) {
    $aviso = textoDeFalloInesperado($referencia);
    $detalle = detalleVisibleEnDesarrollo($detalleTecnico);

    // Los scripts de scripts/ corren por consola: ahí una página HTML no se lee, se ve como una
    // sopa de etiquetas encima del error de verdad. El mismo contenido, en texto.
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "\n" . $aviso['mensaje'] . "\n" . $aviso['recomendacion'] . "\n");
        if ($detalle !== null) {
            fwrite(STDERR, "\n" . $detalle . "\n");
        }
        return;
    }

    if (!headers_sent()) {
        http_response_code(500);
    }

    if (peticionEsperaJson() || respuestaYaEsJson()) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        // `error_app` es la marca que busca el JavaScript del navegador para distinguir un fallo
        // del sistema de una respuesta normal (ver leerJson() en assets/js/avisos.js).
        echo json_encode([
            'error_app'     => true,
            'mensaje'       => $aviso['mensaje'],
            'recomendacion' => $aviso['recomendacion'],
            'referencia'    => $referencia,
            'detalle'       => $detalle,
        ], JSON_UNESCAPED_UNICODE);
        return;
    }

    // Si la página ya empezó a imprimirse no se puede reemplazar lo que el usuario ya está viendo,
    // así que el aviso se superpone (es `position: fixed`, va encima de lo que haya quedado a
    // medias). Si no salió nada todavía —el caso habitual de un corte en un controlador— se pinta
    // la página de error completa.
    if (headers_sent()) {
        imprimirAvisoFlotanteDeFallo($aviso, $detalle);
        return;
    }

    imprimirPaginaDeFallo($aviso, $detalle);
}

function imprimirAvisoFlotanteDeFallo(array $aviso, $detalle) {
    $base = defined('BASE_URL') ? BASE_URL : '';
    ?>
    <div class="mensaje-sistema mensaje-error" role="alert" style="position: fixed; top: 24px; left: 50%; transform: translateX(-50%); z-index: 9999;">
        <i class="fa-solid fa-circle-exclamation mensaje-sistema-icono" aria-hidden="true"></i>
        <div class="mensaje-sistema-cuerpo">
            <p class="mensaje-sistema-texto"><?php echo htmlspecialchars($aviso['mensaje']); ?></p>
            <p class="mensaje-sistema-recomendacion"><?php echo htmlspecialchars($aviso['recomendacion']); ?></p>
            <?php if ($detalle !== null): ?>
                <p class="mensaje-sistema-detalle"><?php echo htmlspecialchars($detalle); ?></p>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

// Página de corte. No depende de la base de datos, ni de la sesión, ni de ninguna librería: es
// justamente la pantalla que tiene que funcionar cuando algo de eso se rompió. Por eso los
// estilos van escritos acá adentro en vez de enlazar la hoja del sistema.
function imprimirPaginaDeFallo(array $aviso, $detalle) {
    $base = defined('BASE_URL') ? BASE_URL : '';
    ?><!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>No se pudo completar la operación - Nutrium</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
               background-color: #f1f5f9; font-family: "Segoe UI", system-ui, sans-serif; color: #1f2937; padding: 24px; }
        .caja { width: min(560px, 100%); background-color: #ffffff; border-radius: 16px;
                border-top: 6px solid #c62828; padding: 32px; box-shadow: 0 10px 30px rgba(15, 23, 42, 0.12); }
        .caja h1 { margin: 0 0 10px; font-size: 21px; }
        .caja p { margin: 0 0 16px; font-size: 15px; line-height: 1.55; }
        .recomendacion { padding: 14px 16px; border-radius: 10px; background-color: #fff7ed;
                         border-left: 4px solid #ea8c00; color: #7c4a03; }
        .referencia { display: inline-block; margin-top: 4px; padding: 6px 12px; border-radius: 8px;
                      background-color: #f1f5f9; font-family: Consolas, monospace; font-size: 15px;
                      letter-spacing: 0.06em; color: #334155; user-select: all; }
        .detalle { margin-top: 20px; font-family: Consolas, monospace; font-size: 12.5px; line-height: 1.5;
                   color: #475569; background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px;
                   padding: 12px; white-space: pre-wrap; word-break: break-word; }
        .acciones { margin-top: 24px; display: flex; gap: 10px; flex-wrap: wrap; }
        .boton { display: inline-block; padding: 11px 20px; border-radius: 8px; border: 1px solid #1b4d1f;
                 background-color: #2e7d32; color: #ffffff; font-size: 14px; font-weight: 600;
                 text-decoration: none; cursor: pointer; }
        .boton-suave { background-color: #ffffff; border-color: #d1d5db; color: #374151; }
    </style>
</head>
<body>
    <main class="caja" role="alert">
        <h1><?php echo htmlspecialchars($aviso['mensaje']); ?></h1>
        <p>La operación se cortó antes de terminar. Nada quedó guardado a medias, así que podés
           volver a intentarla sin revisar ni deshacer nada.</p>

        <div class="recomendacion">
            <p style="margin: 0 0 10px;">Qué hacer:</p>
            <p style="margin: 0 0 10px;">Volvé a intentarlo en un momento. Si vuelve a pasar, pasale
               este código al administrador:</p>
            <span class="referencia"><?php echo htmlspecialchars($aviso['referencia']); ?></span>
        </div>

        <?php if ($detalle !== null): ?>
            <div class="detalle"><?php echo htmlspecialchars($detalle); ?></div>
        <?php endif; ?>

        <div class="acciones">
            <button type="button" class="boton" onclick="history.back()">Volver atrás</button>
            <a class="boton boton-suave" href="<?php echo htmlspecialchars($base); ?>/modules/inicio/dashboard.php">Ir al inicio</a>
        </div>
    </main>
</body>
</html><?php
}

// =================================================================================================
// Los tres manejadores
// =================================================================================================

function registrarManejadoresDeError() {
    // 1. Excepciones que nadie atrapó.
    set_exception_handler(function ($excepcion) {
        $referencia = referenciaDeError();
        registrarFalloEnLog(
            $referencia,
            get_class($excepcion),
            $excepcion->getMessage() . ' en ' . $excepcion->getFile() . ':' . $excepcion->getLine(),
            $excepcion->getTraceAsString()
        );
        responderFalloInesperado(
            $referencia,
            get_class($excepcion) . ': ' . $excepcion->getMessage()
                . "\nen " . $excepcion->getFile() . ':' . $excepcion->getLine()
        );
    });

    // 2. Avisos y advertencias (E_WARNING, E_NOTICE, E_DEPRECATED...).
    //
    // Estos NO cortan la operación, y convertirlos en excepciones rompería pantallas que hoy
    // funcionan. Lo único que cambia es que quedan registrados: antes, en producción
    // (error_reporting(0)) se perdían sin dejar rastro, y eran justo las pistas de por qué algo
    // "a veces sale mal". Devolver false deja que PHP siga haciendo lo suyo después — o sea que
    // en desarrollo se siguen viendo en pantalla como siempre.
    set_error_handler(function ($nivel, $mensaje, $archivo, $linea) {
        if ((error_reporting() & $nivel) === 0 && APP_ENV !== 'production') {
            return false;   // silenciado con @ en desarrollo: se respeta
        }
        error_log("[aviso PHP] {$mensaje} en {$archivo}:{$linea}");
        return false;
    });

    // 3. Errores fatales: los que ni siquiera llegan a los dos de arriba.
    //
    // Un "Allowed memory size exhausted" o un "Call to a member function on null" terminan el
    // proceso ahí mismo. Lo único que sigue corriendo es esto, y es la diferencia entre una
    // página cortada a la mitad y un aviso que explica qué hacer.
    register_shutdown_function(function () {
        $ultimo = error_get_last();
        if ($ultimo === null) {
            return;
        }

        $fatales = E_ERROR | E_PARSE | E_CORE_ERROR | E_CORE_WARNING | E_COMPILE_ERROR | E_USER_ERROR;
        if (($ultimo['type'] & $fatales) === 0) {
            return;
        }

        $referencia = referenciaDeError();
        registrarFalloEnLog(
            $referencia,
            'Error fatal de PHP',
            $ultimo['message'] . ' en ' . $ultimo['file'] . ':' . $ultimo['line']
        );
        responderFalloInesperado(
            $referencia,
            $ultimo['message'] . "\nen " . $ultimo['file'] . ':' . $ultimo['line']
        );
    });
}
?>
