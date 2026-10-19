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
//
// CADA ERROR TIENE DOS PARTES, y están separadas a propósito:
//   [0] el MENSAJE   — qué pasó, en palabras de quien usa el sistema, sin jerga.
//   [1] la RECOMENDACIÓN — qué hacer ahora. Una instrucción, no una disculpa.
//
// La separación no es cosmética. Antes todo venía en una sola frase y la mitad de los mensajes
// terminaba en "inténtalo de nuevo", que no le dice nada a nadie: no es lo mismo un dato mal
// escrito (lo arregla quien está en la pantalla) que la base caída (no lo arregla reintentando).
// Partirlo obliga a contestar la pregunta que realmente tiene la persona, que nunca es "¿qué
// falló?" sino "¿y ahora qué hago?".
//
// Los éxitos son un texto solo: no hace falta recomendar nada cuando salió bien.
//
// Un código que no esté acá igual muestra un aviso genérico con su recomendación genérica: es
// preferible un mensaje impreciso a que la pantalla se quede muda.
function catalogoMensajesSistema() {
    return [
        'error' => [
            // --- Cortes de seguridad y de sesión ---
            'csrf' => [
                'La página estuvo abierta demasiado tiempo y el enlace de seguridad venció.',
                'Volvé a cargar la página (F5) y repetí la acción. Lo que escribiste en el formulario se pierde, así que copialo antes de recargar si era largo.',
            ],
            'acceso_denegado' => [
                'No tenés permiso para realizar esa acción.',
                'Si necesitás hacerla como parte de tu trabajo, pedile al administrador que le agregue ese permiso a tu rol. No es algo que se active desde tu usuario.',
            ],
            'rol_no_permitido' => [
                'Tu rol no tiene acceso a esa pantalla.',
                'Entrá desde el menú de la izquierda, que solo muestra lo que te corresponde. Si falta algo que necesitás, pedíselo al administrador.',
            ],
            'demasiados_intentos' => [
                'Demasiados intentos fallidos seguidos.',
                'Esperá unos minutos antes de volver a probar. Si no recordás la contraseña, pedile al administrador que te la restablezca en vez de seguir intentando.',
            ],
            'inactividad' => [
                'Se cerró la sesión porque pasó mucho rato sin actividad.',
                'Volvé a iniciar sesión. Es una medida de seguridad para que nadie use tu cuenta si dejás el equipo solo.',
            ],
            'no_session' => [
                'Hay que iniciar sesión para continuar.',
                'Ingresá con tu cédula y contraseña. Si ya estabas adentro, la sesión venció por inactividad.',
            ],
            'usuario_no_encontrado' => [
                'No se encontró ese usuario.',
                'Revisá que la cédula esté bien escrita, sin puntos ni espacios. Si es alguien nuevo, hay que crearlo primero en Administrar Usuarios.',
            ],
            'usuario_inactivo' => [
                'Esa cuenta está inactiva.',
                'Pedile al administrador que la reactive en Administrar Usuarios. Mientras esté inactiva no puede entrar.',
            ],
            'contrasena_incorrecta' => [
                'La contraseña no es correcta. No se borró ni se cambió nada.',
                'Escribila de nuevo con cuidado, revisando que no esté activado Bloq Mayús. Es tu propia contraseña de ingreso al sistema, no una clave aparte.',
            ],
            'password_corta' => [
                'La contraseña es demasiado corta.',
                'Usá al menos 8 caracteres, combinando letras y números. Evitá la cédula o el nombre: son lo primero que alguien probaría.',
            ],

            // --- Problemas con lo que se escribió ---
            'vacio' => [
                'Faltan datos obligatorios, o alguno no es válido.',
                'Revisá el formulario: los campos obligatorios están marcados y no pueden quedar en blanco. Fijate también en las fechas y las cantidades, que no aceptan cualquier valor.',
            ],
            'campos_vacios' => [
                'Quedaron campos obligatorios sin completar.',
                'Completá todos los campos marcados antes de guardar.',
            ],
            'invalid_id' => [
                'No se encontró el registro que intentás modificar.',
                'Puede que alguien lo haya eliminado mientras tenías la pantalla abierta. Recargá la lista para ver cómo está ahora.',
            ],
            'duplicado' => [
                'Ya existe un registro igual.',
                'Buscalo en la lista y editá el que ya está, en vez de crear otro. Si de verdad son dos cosas distintas, cambiá el dato que los diferencia.',
            ],
            'sku_duplicado' => [
                'Ese SKU ya está en el catálogo.',
                'Buscalo con "Ver SKUs" y editá el que ya existe. Un SKU no puede estar dos veces: es lo que identifica al producto en todo el sistema.',
            ],
            'seccion_duplicada' => [
                'Ya existe una sección con ese nombre.',
                'Usá otro nombre, o editá la sección que ya está en vez de crear una nueva.',
            ],
            'placa_duplicada' => [
                'Ya hay un vehículo registrado con esa placa.',
                'Buscá la placa en la lista de vehículos y editá ese registro. Si el camión cambió de capacidad o de tipo, se corrige ahí.',
            ],
            'capacidad_invalida' => [
                'La capacidad del vehículo tiene que ser un número mayor que cero.',
                'Escribí la capacidad en kilos, solo números y sin puntos de miles. Es el dato con el que el sistema decide cuántos pedidos entran en ese camión.',
            ],
            'misma_persona' => [
                'No se puede asignar a la misma persona dos veces.',
                'Elegí dos personas distintas. La zona se cuenta entre dos justamente para que los conteos sean independientes.',
            ],

            // --- Reglas del negocio (bodega) ---
            'sku_no_catalogado' => [
                'Ese SKU no está en el catálogo.',
                'Agregalo primero con el botón "Agregar SKU" en Administrar Productos. El catálogo es la fuente del nombre y del contenido neto, así que nada se puede ubicar sin estar ahí.',
            ],
            'sku_no_existe' => [
                'Ese SKU no existe en el catálogo.',
                'Revisá el número; si el producto es nuevo, cargalo con "Agregar SKU" antes de seguir.',
            ],
            'sku_sin_unidades_por_caja' => [
                'Ese SKU no tiene cargadas las unidades por caja en la maestra de materiales.',
                'Completá "Und. x Caja" en el catálogo de SKU. Sin ese dato el sistema no puede convertir cajas a unidades, que es como se cuenta en el conciliador.',
            ],
            'sin_registro_conciliador' => [
                'Ese producto (SKU, lote y vencimiento) no está registrado en el Formato Conciliador.',
                'Registralo primero en Formato Conciliador. Esa es la lista de lo que entró a bodega, y una estiba no se puede ubicar si no entró.',
            ],
            'cupo_conciliador_agotado' => [
                'Ya se ubicaron todas las estibas registradas de ese producto en el Formato Conciliador.',
                'Si llegaron más estibas de las que están registradas, sumalas en Formato Conciliador y volvé a guardar. Si no, revisá si alguna quedó ubicada en una posición equivocada.',
            ],
            'sin_estiba' => [
                'Esa posición no tiene ninguna estiba para llevar a picking.',
                'Recargá la pantalla: lo más probable es que alguien la haya sacado mientras tenías el detalle abierto.',
            ],

            // --- Reglas del negocio (despacho) ---
            'placa_sin_pedidos' => [
                'Esa placa no tiene pedidos programados en este momento.',
                'Asignale pedidos al vehículo en Programación antes de generar su documentación.',
            ],
            'sin_vehiculo' => [
                'Ese pedido todavía no tiene vehículo asignado.',
                'Asignale uno en Programación. Hasta que no viaje en algún camión no se puede marcar como despachado.',
            ],
            'sin_formato_a' => [
                'Ese pedido todavía no tiene su Formato A registrado.',
                'Registrá primero el control de despacho del vehículo en Formato A. Es el documento que respalda la salida.',
            ],
            'pedidos_ya_en_corte' => [
                'Esos pedidos ya estaban anexados al corte, así que no se agregó nada.',
                'No hace falta hacer nada: ya están en Programación y en Pedidos Pendientes.',
            ],
            'formato_a_anulado' => [
                'Ese control de despacho ya se eliminó, así que no se puede editar.',
                'Queda guardado tal como está en el Historial de Pedidos. Si hay que corregirlo, usá "Rehacer" para devolverlo al flujo y recién ahí editarlo.',
            ],
            'nada_que_rehacer' => [
                'Ese despacho todavía está en el flujo de trabajo, así que no hay nada que rehacer.',
                'Buscalo en Formato A o en Programación: ahí se edita directamente.',
            ],
            'sin_productos' => [
                'Ese despacho no tiene productos guardados, así que no hay Formato P que armar.',
                'Sus Documentos de Ruta sí se pueden ver desde el mismo Historial. El picking solo existe para los controles que se registraron con productos en el corte.',
            ],
            'pedidos_sin_datos' => [
                'No hay pedidos cargados para borrar.',
                'Subí el Excel del día antes de intentar vaciarlo.',
            ],

            // --- Citas ---
            'cita_ya_gestionada' => [
                'Esa cita ya fue respondida por otra persona.',
                'Actualizá la agenda para ver cómo quedó. Si hay que cambiar la respuesta, hablalo con quien la gestionó.',
            ],
            'cita_motivo_requerido' => [
                'Para rechazar una cita hay que escribir el motivo.',
                'Escribí el motivo en el recuadro: es exactamente lo que el proveedor va a leer cuando consulte su código, así que conviene que sea claro y concreto.',
            ],

            // --- Archivos ---
            'archivo' => [
                'Hubo un problema con el archivo enviado.',
                'Revisá que hayas elegido un archivo y que no esté abierto en Excel mientras lo subís. Si pesa mucho, probá dividirlo.',
            ],
            'lectura' => [
                'No se pudo leer el archivo.',
                'Abrilo en Excel y volvé a guardarlo como .xlsx antes de subirlo. Si viene de otro sistema, suele traer un formato que Excel arregla al guardar.',
            ],
            'formato' => [
                'El archivo no tiene el formato esperado.',
                'Compará las columnas con las del archivo de ejemplo: tienen que estar en el mismo orden y con los mismos encabezados.',
            ],
            'sin_datos' => [
                'El archivo no traía datos para procesar.',
                'Revisá que los datos estén en la primera hoja del Excel y que no sean solo los encabezados.',
            ],
            'archivo_mes_no_existe' => [
                'Todavía no hay un archivo guardado de ese mes.',
                'Generalo con el botón de archivar ese mes. Mientras no se archive, las acciones siguen en la lista normal de Trazabilidad.',
            ],
            'mes_en_curso' => [
                'Ese mes todavía no terminó, así que no se puede archivar.',
                'Esperá a que termine el mes. Archivarlo antes dejaría afuera las acciones que falten, y el archivo quedaría incompleto.',
            ],

            // --- Fallos del sistema (no son culpa de quien está en la pantalla) ---
            'bd' => [
                'No se pudo guardar el cambio en la base de datos.',
                'Volvé a intentarlo. Si vuelve a pasar, avisale al administrador: necesita revisar el registro del servidor, no es algo que se resuelva desde la pantalla.',
            ],
            'error_bd' => [
                'No se pudo guardar el cambio en la base de datos.',
                'Volvé a intentarlo. Si vuelve a pasar, avisale al administrador: necesita revisar el registro del servidor, no es algo que se resuelva desde la pantalla.',
            ],
            'error_eliminar' => [
                'No se pudo eliminar el registro.',
                'Suele ser porque otro registro todavía depende de él. Revisá si está en uso en otra pantalla; si no encontrás el motivo, avisale al administrador.',
            ],
            'archivo_mes_fallo' => [
                'No se pudo generar el archivo de ese mes.',
                'Volvé a intentarlo. Si vuelve a fallar, avisale al administrador: puede que el servidor se haya quedado sin espacio o sin memoria para armarlo.',
            ],
            'inesperado' => [
                'El sistema no pudo completar esa operación.',
                'Volvé a intentarlo en un momento. Si vuelve a pasar, avisale al administrador con la hora exacta en que ocurrió.',
            ],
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

// El aviso completo de un código: ['texto' => ..., 'recomendacion' => ...].
// La recomendación es null en los éxitos (no hay nada que recomendar) y nunca falta en un error:
// un código desconocido cae en el genérico, que igual dice qué hacer.
function avisoDelSistema($tipo, $codigo) {
    $catalogo = catalogoMensajesSistema();
    $entrada = $catalogo[$tipo][$codigo] ?? null;

    if ($tipo === 'exito') {
        return ['texto' => $entrada ?? 'Acción completada.', 'recomendacion' => null];
    }

    if (is_array($entrada)) {
        return ['texto' => $entrada[0], 'recomendacion' => $entrada[1] ?? null];
    }

    // Un error sin entrada propia. Pasa con códigos nuevos que todavía no se agregaron acá, y es
    // mejor contestar algo útil que quedarse mudo.
    $generico = $catalogo['error']['inesperado'];
    return ['texto' => $generico[0], 'recomendacion' => $generico[1]];
}

// Solo el texto. Se conserva porque config/csrf.php y cualquier código viejo la llaman esperando
// una cadena.
function textoMensajeSistema($tipo, $codigo) {
    return avisoDelSistema($tipo, $codigo)['texto'];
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
        return ['tipo' => $flash['tipo']] + avisoDelSistema($flash['tipo'], $flash['codigo']);
    }

    if ($soloFlash) {
        return null;
    }

    foreach (['exito', 'error'] as $tipo) {
        if (!empty($_GET[$tipo])) {
            $codigo = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $_GET[$tipo]));
            return ['tipo' => $tipo] + avisoDelSistema($tipo, $codigo);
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
