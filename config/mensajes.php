<?php
// config/mensajes.php
// Mensajes de resultado hacia el usuario (el aviso flotante que aparece arriba y se va solo).
//
// Antes esto no existía: los controladores redirigían con ?error=vacio / ?exito=creado y NINGUNA
// vista leía esos parámetros, así que una acción fallida se veía igual que una exitosa — no pasaba
// nada en pantalla. Y los cortes duros (token CSRF vencido) dejaban una página en blanco con texto
// suelto, fuera del diseño del sistema.
//
// Cómo funciona:
//   1. Los controladores siguen redirigiendo con ?error=CODIGO o ?exito=CODIGO (no hubo que
//      tocarlos: ya lo hacían).
//   2. Para los cortes que no son una redirección normal existe el mensaje "flash" en sesión.
//   3. modules/inicio/layout/mensaje_sistema.php lee las dos fuentes y pinta el aviso. Va incluido
//      en el sidebar, que a su vez está en todas las vistas: una sola conexión para toda la app.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Texto humano para cada código. La clave es el valor que viaja en ?error= / ?exito=.
// Un código que no esté acá igual muestra un aviso genérico: es preferible un mensaje impreciso
// a que la pantalla se quede muda.
function catalogoMensajesSistema() {
    return [
        'error' => [
            'csrf'                      => 'La página estuvo abierta demasiado tiempo y el enlace de seguridad venció. Vuelve a cargarla e inténtalo otra vez.',
            'bd'                        => 'No se pudo guardar el cambio. Inténtalo de nuevo; si sigue igual, avisa al administrador.',
            'error_bd'                  => 'No se pudo guardar el cambio. Inténtalo de nuevo; si sigue igual, avisa al administrador.',
            'vacio'                     => 'Faltan datos obligatorios o alguno no es válido. Revisa el formulario.',
            'campos_vacios'             => 'Completa todos los campos obligatorios.',
            'acceso_denegado'           => 'No tienes permiso para realizar esa acción.',
            'rol_no_permitido'          => 'Tu rol no tiene acceso a esa pantalla.',
            'invalid_id'                => 'No se encontró el registro que intentas modificar.',
            'sin_estiba'                => 'Esa posición no tiene ninguna estiba para llevar a picking.',
            'usuario_no_encontrado'     => 'No se encontró ese usuario.',
            'usuario_inactivo'          => 'Esa cuenta está inactiva. Contacta al administrador.',
            'duplicado'                 => 'Ya existe un registro igual.',
            'sku_duplicado'             => 'Ese SKU ya está en el catálogo.',
            'seccion_duplicada'         => 'Ya existe una sección con ese nombre.',
            'sku_no_catalogado'         => 'Ese SKU no está en el catálogo. Agrégalo primero con "Agregar SKU".',
            'sin_registro_conciliador'  => 'Ese producto (SKU, lote y vencimiento) no está registrado en el Formato Conciliador, así que todavía no se puede ubicar en una posición.',
            'cupo_conciliador_agotado'  => 'Ya se ubicaron todas las estibas registradas de ese producto en el Formato Conciliador. Para guardar otra, primero hay que registrarla ahí.',
            'sku_no_existe'             => 'Ese SKU no existe en el catálogo.',
            'sku_sin_unidades_por_caja' => 'Ese SKU no tiene cargadas las unidades por caja en la maestra de materiales, así que no se pueden convertir las cajas a unidades.',
            'archivo'                   => 'Hubo un problema con el archivo enviado.',
            'lectura'                   => 'No se pudo leer el archivo.',
            'formato'                   => 'El archivo no tiene el formato esperado.',
            'sin_datos'                 => 'El archivo no traía datos para procesar.',
            'placa_sin_pedidos'         => 'Esa placa no tiene pedidos programados en este momento.',
            'sin_vehiculo'              => 'Ese pedido todavía no tiene vehículo asignado, así que no se puede marcar como despachado. Asignáselo primero en Programación.',
            'sin_formato_a'             => 'Ese pedido todavía no tiene su Formato A registrado, así que no se puede marcar como despachado. Registrá primero el control de despacho del vehículo en Formato A.',
            'pedidos_ya_en_corte'       => 'Esos pedidos ya estaban anexados al corte, así que no se agregó nada.',
            'placa_duplicada'           => 'Ya hay un vehículo registrado con esa placa.',
            'capacidad_invalida'        => 'La capacidad del vehículo tiene que ser un número mayor que cero.',
            'tipo_exportar_excel'       => 'Elige si los datos son de Despacho Nacionales o de Despacho Locales para bajar el archivo del Excel con macros.',
            'formato_a_anulado'         => 'Ese control de despacho ya se eliminó, así que no se puede editar. Queda como está en el Historial de Pedidos.',
            'nada_que_rehacer'          => 'Ese despacho todavía está en el flujo de trabajo, así que no hay nada que rehacer.',
            'error_eliminar'            => 'No se pudo eliminar el registro.',
            'password_corta'            => 'La contraseña es demasiado corta.',
            'misma_persona'             => 'No puedes asignar a la misma persona dos veces.',
            'demasiados_intentos'       => 'Demasiados intentos fallidos. Espera unos minutos antes de volver a intentar.',
            'inactividad'               => 'Se cerró la sesión por inactividad.',
            'no_session'                => 'Inicia sesión para continuar.',
            'archivo_mes_no_existe'     => 'Todavía no hay un archivo guardado de ese mes.',
            'archivo_mes_fallo'         => 'No se pudo generar el archivo de ese mes. Inténtalo de nuevo; si sigue igual, avisa al administrador.',
            'mes_en_curso'              => 'Ese mes todavía no terminó, así que no se puede archivar: le siguen entrando acciones.',
            'cita_ya_gestionada'        => 'Esa cita ya fue respondida por otra persona. Actualiza la agenda para ver cómo quedó.',
            'cita_motivo_requerido'     => 'Para rechazar una cita hay que escribir el motivo: es lo que el proveedor va a leer cuando consulte su código.',
            'contrasena_incorrecta'     => 'La contraseña no es correcta. No se borró nada.',
            'pedidos_sin_datos'         => 'No hay pedidos cargados para borrar.',
        ],
        'exito' => [
            'creado'                 => 'Registro creado correctamente.',
            'mes_archivado'          => 'El mes quedó archivado. Ya se puede descargar desde la lista de meses guardados.',
            'cita_confirmada'        => 'Cita confirmada. El vehículo queda agendado para esa franja.',
            'cita_rechazada'         => 'Cita rechazada. La franja vuelve a quedar libre para otro vehículo.',
            'pedidos_vaciados'       => 'Se borraron los pedidos cargados. Podés volver a subir el Excel del día cuando quieras.',
            'creada'                 => 'Creada correctamente.',
            'editado'                => 'Cambios guardados.',
            'actualizado'            => 'Cambios guardados.',
            'actualizada'            => 'Cambios guardados.',
            'eliminado'              => 'Registro eliminado.',
            'eliminada'              => 'Eliminada correctamente.',
            'detalle_registrado'     => 'Estiba agregada a la posición.',
            'detalle_actualizado'    => 'Estiba actualizada.',
            'detalle_eliminado'      => 'Estiba retirada de la posición.',
            'llevado_a_picking'      => 'La estiba se llevó a picking: quedó libre la posición y salió del listado de productos.',
            'ubicaciones_importadas' => 'Ubicaciones importadas desde el Excel.',
            'catalogo_importado'     => 'Catálogo de SKU importado.',
            'sku_creado'             => 'SKU agregado al catálogo.',
            'sku_editado'            => 'SKU actualizado.',
            'seccion_creada'         => 'Sección creada.',
            'seccion_actualizada'    => 'Sección actualizada.',
            'seccion_eliminada'      => 'Sección eliminada.',
            'cargado'                => 'Archivo cargado correctamente.',
            'pedido_dividido'        => 'El pedido se dividió en varios envíos para que entre en el vehículo elegido.',
            'anexado_a_corte'        => 'Los pedidos se anexaron al corte y ya aparecen en Programación y en Pedidos Pendientes.',
            'formato_a_eliminado'    => 'El control de despacho salió de Formato A. Se conserva en el Historial de Pedidos.',
            'formato_a_restaurado'   => 'Flujo rehecho: el control volvió a Formato A y sus pedidos están otra vez en el corte, en Programación y en Pedidos Pendientes.',
            'asignado'               => 'Asignación guardada.',
            'despachado'             => 'Despacho registrado. Los pedidos salieron del flujo de trabajo y quedan en el Historial de Pedidos.',
        ],
    ];
}

function textoMensajeSistema($tipo, $codigo) {
    $catalogo = catalogoMensajesSistema();
    if (isset($catalogo[$tipo][$codigo])) {
        return $catalogo[$tipo][$codigo];
    }
    return $tipo === 'exito'
        ? 'Acción completada.'
        : 'No se pudo completar la acción. Inténtalo de nuevo.';
}

// Guarda un mensaje para mostrarlo en la PRÓXIMA página que se cargue. Se usa donde no hay un
// ?error= en la URL, por ejemplo cuando el token CSRF vence y hay que devolver al usuario a donde
// estaba. Se consume una sola vez.
function guardarMensajeFlash($tipo, $codigo) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $_SESSION['mensaje_flash'] = ['tipo' => $tipo, 'codigo' => $codigo];
}

// Devuelve ['tipo' => ..., 'texto' => ...] o null. Prioriza el flash de sesión sobre el parámetro
// de la URL, y limpia el flash para que no reaparezca al recargar.
// $soloFlash = true ignora ?error=/?exito= y solo mira el flash de sesión. Existe para
// modules/login/auth.php: esa pantalla ya tiene su PROPIA caja de error inline para todos los
// códigos que ella misma genera (campos_vacios, usuario_inactivo, rol_no_permitido...) — si este
// aviso también los leyera de la URL, el mismo mensaje aparecería duplicado, una vez en la caja
// del formulario y otra en el flotante. El flash sí se muestra ahí, porque es la única vía por la
// que le llega un aviso que esa pantalla no genera ella misma (el CSRF de su propio formulario).
function obtenerMensajeSistema($soloFlash = false) {
    if (!empty($_SESSION['mensaje_flash'])) {
        $flash = $_SESSION['mensaje_flash'];
        unset($_SESSION['mensaje_flash']);
        return [
            'tipo'  => $flash['tipo'],
            'texto' => textoMensajeSistema($flash['tipo'], $flash['codigo']),
        ];
    }

    if ($soloFlash) {
        return null;
    }

    foreach (['exito', 'error'] as $tipo) {
        if (!empty($_GET[$tipo])) {
            $codigo = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $_GET[$tipo]));
            return ['tipo' => $tipo, 'texto' => textoMensajeSistema($tipo, $codigo)];
        }
    }

    return null;
}

// URL a la que volver cuando hay que rechazar una petición sin saber de qué pantalla vino.
// Solo se acepta un Referer del propio sitio: seguir uno externo convertiría este rechazo en un
// redirector abierto hacia cualquier dominio.
function urlSeguraDeRetorno($porDefecto) {
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    if ($referer === '') {
        return $porDefecto;
    }

    $partes = parse_url($referer);
    $hostActual = $_SERVER['HTTP_HOST'] ?? '';

    if (!empty($partes['host']) && $partes['host'] !== $hostActual) {
        return $porDefecto;
    }
    if (empty($partes['path']) || strpos($partes['path'], BASE_URL . '/') !== 0) {
        return $porDefecto;
    }

    return $partes['path'];
}
?>
