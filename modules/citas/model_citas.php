<?php
// modules/citas/model_citas.php
// Agenda de citas de cargue y descargue.
//
// Las reglas del negocio viven todas acá arriba, como constantes, para que cambiar el horario
// no obligue a buscar números sueltos en tres archivos.
//
// LO QUE SE VALIDA ACÁ SE VALIDA DE NUEVO AUNQUE EL FORMULARIO YA LO HAYA VALIDADO. El
// formulario de agendamiento es público: cualquiera puede mandar una petición sin pasar por la
// pantalla, con la fecha, la hora y el texto que quiera. El JavaScript del navegador es una
// comodidad para quien agenda de buena fe; la validación de verdad es esta.

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../notificaciones/model_notificaciones.php';

// Jornada de atención: franjas de una hora, de 07:00 a 16:00. La última empieza a las 15:00 y
// termina a las 16:00. Sale de la jornada real de la bodega, que se ve en los datos de
// actividad del propio sistema: arranca a las 7, cae a las 12 por el almuerzo y se corta a las 16.
const CITAS_HORA_INICIO = 7;
const CITAS_HORA_FIN = 16;

// Días que se atiende. 1 = lunes ... 7 = domingo (igual que WEEKDAY()+1 de MySQL y que N de
// date()). El domingo queda afuera; el sábado se atiende, aunque con menos movimiento.
const CITAS_DIAS_HABILES = [1, 2, 3, 4, 5, 6];

// Con cuánta anticipación se puede agendar. El tope existe para que nadie reserve la agenda
// de un año entero en un rato.
const CITAS_DIAS_ANTICIPACION = 60;

// Cuántas citas puede pedir una misma dirección de internet en un día. La pantalla es pública:
// sin este tope, una sola persona puede ocupar todas las franjas de todos los días.
const CITAS_MAX_POR_IP_DIA = 5;

// Devuelve las franjas horarias del día, como 'HH:MM:SS'.
function franjasDeCitas() {
    $franjas = [];
    for ($hora = CITAS_HORA_INICIO; $hora < CITAS_HORA_FIN; $hora++) {
        $franjas[] = sprintf('%02d:00:00', $hora);
    }
    return $franjas;
}

function esFranjaDeCitaValida($hora) {
    return in_array($hora, franjasDeCitas(), true);
}

// 'AAAA-MM-DD' con un día real. checkdate rechaza el 31 de febrero, que una comparación de
// texto con expresión regular dejaría pasar.
function esFechaDeCitaValida($fecha) {
    if (!is_string($fecha) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) !== 1) {
        return false;
    }
    [$anio, $mes, $dia] = array_map('intval', explode('-', $fecha));
    return checkdate($mes, $dia, $anio);
}

function esDiaHabilDeCitas($fecha) {
    return esFechaDeCitaValida($fecha) && in_array((int) date('N', strtotime($fecha)), CITAS_DIAS_HABILES, true);
}

// Primer y último día que se pueden elegir. Se puede agendar para hoy mismo (una franja que
// todavía no pasó), porque un camión que ya salió no puede esperar a mañana.
function rangoDeFechasDeCitas() {
    return [
        'desde' => date('Y-m-d'),
        'hasta' => date('Y-m-d', strtotime('+' . CITAS_DIAS_ANTICIPACION . ' days')),
    ];
}

// Una franja de hoy que ya pasó no se puede reservar. Se compara con la hora de INICIO de la
// franja: a las 08:10 la franja de las 08:00 ya empezó y deja de ofrecerse.
function franjaYaPaso($fecha, $hora) {
    return strtotime($fecha . ' ' . $hora) < strtotime(date('Y-m-d H:i:s'));
}

// Estado de cada franja de un día: si está ocupada y por qué cita.
// Con $incluirDatos en false devuelve solo lo que puede ver alguien de afuera (si está libre o
// no), sin el nombre ni la empresa de quien reservó — eso es de la bodega, no del público.
function franjasDelDia($pdo, $fecha, $incluirDatos = false) {
    $ocupadas = [];
    try {
        $stmt = $pdo->prepare(
            "SELECT id_cita, codigo, TIME_FORMAT(hora, '%H:%i:%s') AS hora, tipo, producto,
                    nombre_solicitante, empresa, telefono, placa, observaciones, estado
             FROM citas
             WHERE fecha = :fecha AND activo = 1
             ORDER BY hora"
        );
        $stmt->execute([':fecha' => $fecha]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $cita) {
            $ocupadas[$cita['hora']] = $cita;
        }
    } catch (PDOException $e) {
        error_log('Error en franjasDelDia: ' . $e->getMessage());
    }

    $salida = [];
    foreach (franjasDeCitas() as $hora) {
        $cita = $ocupadas[$hora] ?? null;
        $fila = [
            'hora'      => $hora,
            'etiqueta'  => substr($hora, 0, 5),
            'ocupada'   => $cita !== null,
            'vencida'   => franjaYaPaso($fecha, $hora),
        ];
        if ($incluirDatos) {
            $fila['cita'] = $cita;
        }
        $salida[] = $fila;
    }
    return $salida;
}

// Valida los datos de una cita y devuelve [datos limpios, errores].
// Devolver los dos juntos permite que el formulario vuelva a mostrarse con lo que la persona
// ya había escrito en vez de vaciarse, que es lo que hace abandonar un formulario.
function validarDatosDeCita(array $entrada) {
    $limpio = [
        'fecha'              => trim($entrada['fecha'] ?? ''),
        'hora'               => trim($entrada['hora'] ?? ''),
        'tipo'               => trim($entrada['tipo'] ?? ''),
        'producto'           => trim($entrada['producto'] ?? ''),
        'nombre_solicitante' => trim($entrada['nombre_solicitante'] ?? ''),
        'empresa'            => trim($entrada['empresa'] ?? ''),
        'telefono'           => trim($entrada['telefono'] ?? ''),
        'placa'              => strtoupper(trim($entrada['placa'] ?? '')),
        'observaciones'      => trim($entrada['observaciones'] ?? ''),
    ];
    $errores = [];

    // La hora llega como 'HH:MM' desde el formulario y como 'HH:MM:SS' desde la base
    if (preg_match('/^\d{2}:\d{2}$/', $limpio['hora']) === 1) {
        $limpio['hora'] .= ':00';
    }

    $rango = rangoDeFechasDeCitas();
    if (!esFechaDeCitaValida($limpio['fecha'])) {
        $errores['fecha'] = 'Elige una fecha válida.';
    } elseif ($limpio['fecha'] < $rango['desde']) {
        $errores['fecha'] = 'Esa fecha ya pasó.';
    } elseif ($limpio['fecha'] > $rango['hasta']) {
        $errores['fecha'] = 'Solo se puede agendar hasta ' . CITAS_DIAS_ANTICIPACION . ' días adelante.';
    } elseif (!esDiaHabilDeCitas($limpio['fecha'])) {
        $errores['fecha'] = 'Ese día no se atiende. Se recibe de lunes a sábado.';
    }

    if (!esFranjaDeCitaValida($limpio['hora'])) {
        $errores['hora'] = 'Elige una hora de la lista.';
    } elseif (empty($errores['fecha']) && franjaYaPaso($limpio['fecha'], $limpio['hora'])) {
        $errores['hora'] = 'Esa hora ya pasó. Elige una más adelante.';
    }

    if (!in_array($limpio['tipo'], ['Cargar', 'Descargar'], true)) {
        $errores['tipo'] = 'Indica si vienes a cargar o a descargar.';
    }

    foreach ([
        'producto'           => ['Escribe qué producto traes o recoges.', 3, 255],
        'nombre_solicitante' => ['Escribe tu nombre.', 3, 150],
        'empresa'            => ['Escribe el nombre de la empresa.', 2, 150],
        'telefono'           => ['Escribe un teléfono de contacto.', 7, 30],
    ] as $campo => [$mensaje, $minimo, $maximo]) {
        $largo = mb_strlen($limpio[$campo]);
        if ($largo < $minimo) {
            $errores[$campo] = $mensaje;
        } elseif ($largo > $maximo) {
            $errores[$campo] = 'Ese texto es demasiado largo.';
        }
    }

    if ($limpio['telefono'] !== '' && preg_match('/^[0-9+()\s-]{7,30}$/', $limpio['telefono']) !== 1) {
        $errores['telefono'] = 'El teléfono solo puede tener números, espacios y los signos + ( ) -';
    }

    if ($limpio['placa'] !== '' && preg_match('/^[A-Z0-9-]{4,15}$/', $limpio['placa']) !== 1) {
        $errores['placa'] = 'La placa solo puede tener letras, números y guiones.';
    }

    if (mb_strlen($limpio['observaciones']) > 500) {
        $errores['observaciones'] = 'Las observaciones son demasiado largas.';
    }

    return [$limpio, $errores];
}

// Código corto para que el proveedor pueda referirse a su cita por teléfono.
// Sin I, O, 0 ni 1: leído en voz alta o escrito a mano, nadie distingue una de otra.
function generarCodigoDeCita() {
    $alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $codigo = '';
    for ($i = 0; $i < 6; $i++) {
        $codigo .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
    }
    return 'C-' . $codigo;
}

function contarCitasDeIpHoy($pdo, $ip) {
    try {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM citas WHERE ip_solicitante = :ip AND DATE(fecha_creacion) = CURDATE()"
        );
        $stmt->execute([':ip' => $ip]);
        return (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        error_log('Error en contarCitasDeIpHoy: ' . $e->getMessage());
        return 0;
    }
}

// Registra una cita. Devuelve ['exito' => bool, 'errores' => [], 'codigo' => 'C-XXXXXX'].
function crearCita($pdo, array $entrada, $ip = null) {
    [$datos, $errores] = validarDatosDeCita($entrada);
    if ($errores) {
        return ['exito' => false, 'errores' => $errores, 'datos' => $datos];
    }

    if ($ip !== null && contarCitasDeIpHoy($pdo, $ip) >= CITAS_MAX_POR_IP_DIA) {
        return ['exito' => false, 'datos' => $datos, 'errores' => ['general' =>
            'Se alcanzó el máximo de citas que se pueden pedir hoy desde este equipo. '
            . 'Si necesitas más, comunícate con la bodega.']];
    }

    // Se intenta insertar directo y se deja que el índice único decida si la franja estaba
    // libre. Consultar primero y después insertar dejaría una ventana entre las dos cosas en la
    // que otra persona puede quedarse con la franja (ver crear_tabla_citas.php).
    for ($intento = 0; $intento < 5; $intento++) {
        $codigo = generarCodigoDeCita();
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO citas (codigo, fecha, hora, activo, tipo, producto, nombre_solicitante,
                                    empresa, telefono, placa, observaciones, estado, ip_solicitante)
                 VALUES (:codigo, :fecha, :hora, 1, :tipo, :producto, :nombre, :empresa, :telefono,
                         :placa, :observaciones, 'Pendiente', :ip)"
            );
            $stmt->execute([
                ':codigo'        => $codigo,
                ':fecha'         => $datos['fecha'],
                ':hora'          => $datos['hora'],
                ':tipo'          => $datos['tipo'],
                ':producto'      => $datos['producto'],
                ':nombre'        => $datos['nombre_solicitante'],
                ':empresa'       => $datos['empresa'],
                ':telefono'      => $datos['telefono'],
                ':placa'         => $datos['placa'] !== '' ? $datos['placa'] : null,
                ':observaciones' => $datos['observaciones'] !== '' ? $datos['observaciones'] : null,
                ':ip'            => $ip,
            ]);

            $cita = obtenerCita($pdo, (int) $pdo->lastInsertId());
            notificarCitaNueva($pdo, $cita);

            return ['exito' => true, 'errores' => [], 'codigo' => $codigo, 'cita' => $cita];
        } catch (PDOException $e) {
            // 23000 es la violación de un índice único. Puede ser por la franja (alguien se
            // adelantó) o por el código (coincidencia al azar, rarísima pero posible).
            if ($e->getCode() !== '23000') {
                error_log('Error en crearCita: ' . $e->getMessage());
                return ['exito' => false, 'datos' => $datos, 'errores' => ['general' =>
                    'No se pudo registrar la cita. Inténtalo de nuevo.']];
            }
            if (!str_contains($e->getMessage(), 'uk_codigo')) {
                return ['exito' => false, 'datos' => $datos, 'errores' => ['hora' =>
                    'Alguien acaba de tomar esa hora. Elige otra franja.']];
            }
            // Si chocó el código, se reintenta con uno nuevo
        }
    }

    return ['exito' => false, 'datos' => $datos, 'errores' => ['general' =>
        'No se pudo generar el código de la cita. Inténtalo de nuevo.']];
}

function obtenerCita($pdo, $idCita) {
    try {
        $stmt = $pdo->prepare(
            "SELECT c.*, TIME_FORMAT(c.hora, '%H:%i') AS hora_corta,
                    DATE_FORMAT(c.fecha, '%d/%m/%Y') AS fecha_legible,
                    COALESCE(u.nombreCompleto, u.nombre_usuario) AS gestionada_por
             FROM citas c
             LEFT JOIN usuarios u ON u.id_usuario = c.id_usuario_gestion
             WHERE c.id_cita = :id"
        );
        $stmt->execute([':id' => $idCita]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (PDOException $e) {
        error_log('Error en obtenerCita: ' . $e->getMessage());
        return null;
    }
}

// Deja un código como está guardado en la base, o devuelve null si no tiene la forma de un
// código de cita.
//
// Hace falta porque el código se escribe a mano desde un papel o una foto: en minúscula, sin
// el "C-", o con los espacios que dejó el copiar y pegar. Todas esas formas son el mismo
// código, y tanto el proveedor que consulta como quien lo busca en la agenda interna tienen
// que encontrar lo mismo escribiéndolo distinto.
//
// Validar la forma acá tiene un segundo efecto: una cadena rara ni siquiera llega a la base.
function normalizarCodigoDeCita($codigo) {
    $codigo = strtoupper(trim((string) $codigo));
    $codigo = str_replace([' ', '.'], '', $codigo);
    if ($codigo !== '' && !str_starts_with($codigo, 'C-')) {
        $codigo = 'C-' . $codigo;
    }

    return preg_match('/^C-[A-Z0-9]{6}$/', $codigo) === 1 ? $codigo : null;
}
// Busca una cita por su código, para que el proveedor pueda consultar en qué quedó.
//
// DEVUELVE SOLO LO QUE ESA PERSONA YA SABE, más la respuesta de la bodega. El código es la
// llave: son seis caracteres de un alfabeto de 32, algo más de mil millones de combinaciones,
// así que adivinarlo a ciegas no es práctico. Aun así no se devuelve nada que quien consulta no
// hubiera escrito él mismo — ni el teléfono de otro, ni notas internas.
//
// El código se normaliza porque la gente lo va a escribir a mano desde un papel: sin espacios,
// en mayúsculas, y agregando el "C-" si lo omitió.
function obtenerCitaPorCodigo($pdo, $codigo) {
    $codigo = normalizarCodigoDeCita($codigo);
    if ($codigo === null) {
        return null;
    }

    try {
        $stmt = $pdo->prepare(
            "SELECT codigo, fecha, hora, tipo, producto, empresa, nombre_solicitante, placa,
                    estado, motivo_gestion, fecha_gestion,
                    TIME_FORMAT(hora, '%H:%i') AS hora_corta,
                    DATE_FORMAT(fecha, '%d/%m/%Y') AS fecha_legible
             FROM citas
             WHERE codigo = :codigo"
        );
        $stmt->execute([':codigo' => $codigo]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (PDOException $e) {
        error_log('Error en obtenerCitaPorCodigo: ' . $e->getMessage());
        return null;
    }
}

// El mismo código, pero visto desde adentro: acá sí se devuelve la cita completa, porque quien
// pregunta ya entró al sistema con su usuario.
//
// Sirve para el buscador de la agenda. Encuentra la cita ESTÉ COMO ESTÉ —pendiente, confirmada,
// rechazada o cancelada— y esa es la gracia: una cita rechazada libera su franja, así que puede
// haber otra encima de ella en la cuadrícula y entonces no se ve por ningún lado. Buscándola por
// el código aparece igual.
function buscarCitaPorCodigo($pdo, $codigo) {
    $codigo = normalizarCodigoDeCita($codigo);
    if ($codigo === null) {
        return null;
    }

    try {
        $stmt = $pdo->prepare(
            "SELECT c.*, TIME_FORMAT(c.hora, '%H:%i') AS hora_corta,
                    DATE_FORMAT(c.fecha, '%d/%m/%Y') AS fecha_legible,
                    COALESCE(u.nombreCompleto, u.nombre_usuario) AS gestionada_por
             FROM citas c
             LEFT JOIN usuarios u ON u.id_usuario = c.id_usuario_gestion
             WHERE c.codigo = :codigo"
        );
        $stmt->execute([':codigo' => $codigo]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (PDOException $e) {
        error_log('Error en buscarCitaPorCodigo: ' . $e->getMessage());
        return null;
    }
}
// Los códigos de un mes, agrupados por estado. Es lo que hay detrás de la leyenda del calendario:
// tocar "Pendiente" y ver cuáles son.
//
// SE LIMITA AL MES QUE SE ESTÁ MIRANDO, no a toda la historia. La leyenda vive debajo del mini
// calendario, así que el mes es el contexto que ya tiene puesto quien mira; y una lista de todas
// las citas que existieron crecería sin techo hasta volverse inútil. El rótulo de cada lista dice
// de qué mes es, para que no se lea como "todas".
//
// Rechazadas y canceladas van juntas porque en la agenda ya se ven iguales —gris y tachadas— y
// separarlas en la lista inventaría una distinción que la pantalla no hace en ningún otro lado.
function codigosDelMesPorEstado($pdo, $mes) {
    $vacio = ['Pendiente' => [], 'Confirmada' => [], 'Rechazada' => []];

    if (preg_match('/^\d{4}-\d{2}$/', (string) $mes) !== 1) {
        return $vacio;
    }

    $desde = $mes . '-01';
    $hasta = date('Y-m-t', strtotime($desde));

    try {
        $stmt = $pdo->prepare(
            "SELECT codigo, fecha, hora, estado, empresa,
                    TIME_FORMAT(hora, '%H:%i') AS hora_corta,
                    DATE_FORMAT(fecha, '%d/%m') AS dia_corto
             FROM citas
             WHERE fecha BETWEEN :desde AND :hasta
             ORDER BY fecha, hora, id_cita"
        );
        $stmt->execute([':desde' => $desde, ':hasta' => $hasta]);

        $porEstado = $vacio;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $cita) {
            $grupo = $cita['estado'] === 'Cancelada' ? 'Rechazada' : $cita['estado'];
            if (isset($porEstado[$grupo])) {
                $porEstado[$grupo][] = $cita;
            }
        }
        return $porEstado;
    } catch (PDOException $e) {
        error_log('Error en codigosDelMesPorEstado: ' . $e->getMessage());
        return $vacio;
    }
}
// Citas de un día, en orden de hora, con cualquier estado (la agenda interna también quiere
// ver las rechazadas del día).
function obtenerCitasDelDia($pdo, $fecha) {
    try {
        $stmt = $pdo->prepare(
            "SELECT c.*, TIME_FORMAT(c.hora, '%H:%i') AS hora_corta,
                    COALESCE(u.nombreCompleto, u.nombre_usuario) AS gestionada_por
             FROM citas c
             LEFT JOIN usuarios u ON u.id_usuario = c.id_usuario_gestion
             WHERE c.fecha = :fecha
             ORDER BY c.hora, c.id_cita"
        );
        $stmt->execute([':fecha' => $fecha]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Error en obtenerCitasDelDia: ' . $e->getMessage());
        return [];
    }
}

// Cuántas citas pendientes hay de hoy en adelante: es el número que se muestra en el menú para
// que nadie tenga que entrar a la agenda a ver si hay algo que responder.
function contarCitasPendientes($pdo) {
    try {
        return (int) $pdo->query(
            "SELECT COUNT(*) FROM citas WHERE estado = 'Pendiente' AND fecha >= CURDATE()"
        )->fetchColumn();
    } catch (PDOException $e) {
        error_log('Error en contarCitasPendientes: ' . $e->getMessage());
        return 0;
    }
}

// La siguiente cita pendiente de responder: la que llega antes.
//
// Es el destino del contador de la barra lateral. USA EXACTAMENTE EL MISMO FILTRO que
// contarCitasPendientes() —pendiente y de hoy en adelante— y no es casualidad: si contara unas
// y llevara a otras, el contador diría "3 pendientes" y el clic caería en una cuarta que no
// entra en esa cuenta, o peor, no caería en ninguna.
//
// Ordenadas por cuándo llegan y no por cuándo se pidieron, porque lo urgente es el camión que
// está por venir. Responder la primera y volver a tocar el contador lleva a la siguiente: así el
// contador se recorre como una fila, hasta que llega a cero.
function proximaCitaPendiente($pdo) {
    try {
        $stmt = $pdo->query(
            "SELECT codigo, fecha, hora,
                    TIME_FORMAT(hora, '%H:%i') AS hora_corta,
                    DATE_FORMAT(fecha, '%d/%m') AS dia_corto
             FROM citas
             WHERE estado = 'Pendiente' AND fecha >= CURDATE()
             ORDER BY fecha, hora, id_cita
             LIMIT 1"
        );
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (PDOException $e) {
        error_log('Error en proximaCitaPendiente: ' . $e->getMessage());
        return null;
    }
}
// Confirma o rechaza. Al rechazar, activo pasa a NULL y la franja vuelve a quedar libre.
function gestionarCita($pdo, $idCita, $nuevoEstado, $idUsuario, $motivo = null) {
    if (!in_array($nuevoEstado, ['Confirmada', 'Rechazada', 'Cancelada'], true)) {
        return false;
    }

    try {
        $stmt = $pdo->prepare(
            "UPDATE citas
             SET estado = :estado,
                 activo = :activo,
                 id_usuario_gestion = :usuario,
                 fecha_gestion = NOW(),
                 motivo_gestion = :motivo
             WHERE id_cita = :id AND estado = 'Pendiente'"
        );
        $stmt->execute([
            ':estado'  => $nuevoEstado,
            // Una cita confirmada sigue ocupando su franja; una rechazada o cancelada la libera.
            ':activo'  => $nuevoEstado === 'Confirmada' ? 1 : null,
            ':usuario' => $idUsuario,
            ':motivo'  => $motivo !== '' ? $motivo : null,
            ':id'      => $idCita,
        ]);

        // rowCount 0 significa que otra persona ya la gestionó: no es un error del sistema,
        // pero la pantalla tiene que enterarse para no decir que se confirmó algo que no.
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        error_log('Error en gestionarCita: ' . $e->getMessage());
        return false;
    }
}

// Avisa por la campana a quienes reciben vehículos.
//
// Se notifica a TODOS los usuarios que tienen el permiso del módulo, y no a un cargo fijo:
// así, cuando entre alguien nuevo a Despacho, empieza a recibir los avisos sin que haya que
// tocar este archivo.
function notificarCitaNueva($pdo, $cita) {
    if (!$cita) {
        return;
    }

    try {
        $destinatarios = $pdo->query(
            "SELECT u.id_usuario
             FROM usuarios u
             JOIN rolespermisos rp ON rp.id_rol = u.id_rol
             JOIN permisos p ON p.id_permiso = rp.id_permiso
             WHERE p.nombre_permiso = 'modulo_citas' AND u.estado = 'Activo'"
        )->fetchAll(PDO::FETCH_COLUMN);

        $mensaje = sprintf(
            'Nueva cita para %s a las %s: %s viene a %s %s (%s). Código %s.',
            date('d/m/Y', strtotime($cita['fecha'])),
            substr($cita['hora'], 0, 5),
            $cita['empresa'],
            mb_strtolower($cita['tipo']),
            $cita['producto'],
            $cita['nombre_solicitante'],
            $cita['codigo']
        );

        foreach ($destinatarios as $idUsuario) {
            // Emisor NULL: la pidió alguien de afuera, no un usuario del sistema.
            crearNotificacion($pdo, null, $idUsuario, $mensaje, 'cita');
        }
    } catch (PDOException $e) {
        // Que falle el aviso no puede tumbar la cita: ya quedó registrada, y eso es lo que
        // importa. Queda en el log para poder revisarlo.
        error_log('Error al notificar la cita nueva: ' . $e->getMessage());
    }
}

// =====================================================================================
// VISTA SEMANAL
// La agenda interna muestra la semana completa, con los días en columnas y las horas en
// filas. Lo de abajo arma esa cuadrícula.
// =====================================================================================

// Lunes de la semana a la que pertenece una fecha.
//
// Con aritmética explícita y no con strtotime('monday this week'). Las dos dan LO MISMO —
// se comprobó, incluido el caso del domingo, que es el que uno sospecha: para el domingo
// 2026-09-27 las dos devuelven el lunes 21, porque la semana ISO de PHP termina el domingo
// y no lo empuja a la semana siguiente. Se deja la resta porque no obliga a recordar esa
// regla para leer la función, y porque el día de la semana ya hace falta calcularlo igual.
function lunesDeLaSemana($fecha) {
    if (!esFechaDeCitaValida($fecha)) {
        $fecha = date('Y-m-d');
    }
    $diaSemana = (int) date('N', strtotime($fecha)); // 1 lunes ... 7 domingo
    return date('Y-m-d', strtotime($fecha . ' -' . ($diaSemana - 1) . ' days'));
}

// Los siete días de la semana que arranca en $lunes, con lo que la cabecera necesita mostrar.
// Se incluye el domingo aunque no se atienda: una semana a la que le falta un día se lee mal, y
// mostrarlo cerrado explica por qué no se puede agendar ahí.
function diasDeLaSemana($lunes) {
    $nombres = [1 => 'LUN', 2 => 'MAR', 3 => 'MIÉ', 4 => 'JUE', 5 => 'VIE', 6 => 'SÁB', 7 => 'DOM'];
    $hoy = date('Y-m-d');
    $dias = [];

    for ($i = 0; $i < 7; $i++) {
        $fecha = date('Y-m-d', strtotime($lunes . ' +' . $i . ' days'));
        $numero = (int) date('N', strtotime($fecha));
        $dias[] = [
            'fecha'    => $fecha,
            'nombre'   => $nombres[$numero],
            'numero'   => (int) date('j', strtotime($fecha)),
            'es_hoy'   => $fecha === $hoy,
            'habil'    => esDiaHabilDeCitas($fecha),
            'pasado'   => $fecha < $hoy,
        ];
    }
    return $dias;
}

// Todas las citas de la semana, indexadas por fecha y hora para poder preguntar por una celda
// concreta sin recorrer nada: $citas['2026-09-28']['09:00:00'].
//
// Es UNA consulta para los siete días. Hacer una por día serían siete idas a la base para pintar
// una sola pantalla.
function citasDeLaSemana($pdo, $lunes) {
    $domingo = date('Y-m-d', strtotime($lunes . ' +6 days'));
    $porCelda = [];

    try {
        $stmt = $pdo->prepare(
            "SELECT c.*, TIME_FORMAT(c.hora, '%H:%i') AS hora_corta,
                    DATE_FORMAT(c.fecha, '%d/%m/%Y') AS fecha_legible,
                    COALESCE(u.nombreCompleto, u.nombre_usuario) AS gestionada_por
             FROM citas c
             LEFT JOIN usuarios u ON u.id_usuario = c.id_usuario_gestion
             WHERE c.fecha BETWEEN :lunes AND :domingo
             ORDER BY c.fecha, c.hora"
        );
        $stmt->execute([':lunes' => $lunes, ':domingo' => $domingo]);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $cita) {
            // Solo una cita ocupa cada celda (el índice único lo garantiza), pero una rechazada
            // y la que tomó su lugar comparten fecha y hora. Gana la vigente.
            $clave = $cita['hora'];
            if (!isset($porCelda[$cita['fecha']][$clave]) || $cita['activo'] == 1) {
                $porCelda[$cita['fecha']][$clave] = $cita;
            }
        }
    } catch (PDOException $e) {
        error_log('Error en citasDeLaSemana: ' . $e->getMessage());
    }

    return $porCelda;
}

// Cuántas citas pendientes tiene cada día de la semana, para el punto del mini calendario.
function pendientesPorDia($pdo, $desde, $hasta) {
    try {
        $stmt = $pdo->prepare(
            "SELECT fecha, COUNT(*) AS total
             FROM citas
             WHERE estado = 'Pendiente' AND fecha BETWEEN :desde AND :hasta
             GROUP BY fecha"
        );
        $stmt->execute([':desde' => $desde, ':hasta' => $hasta]);
        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (PDOException $e) {
        error_log('Error en pendientesPorDia: ' . $e->getMessage());
        return [];
    }
}

// Cuadrícula del mini calendario del mes: seis filas de siete días, empezando en lunes, con los
// días de los meses vecinos rellenando los bordes (igual que cualquier calendario impreso).
function cuadriculaDelMes($mes) {
    if (preg_match('/^\d{4}-\d{2}$/', $mes) !== 1) {
        $mes = date('Y-m');
    }
    $primero = $mes . '-01';
    $inicio = lunesDeLaSemana($primero);
    $hoy = date('Y-m-d');

    $semanas = [];
    for ($fila = 0; $fila < 6; $fila++) {
        $dias = [];
        for ($columna = 0; $columna < 7; $columna++) {
            $fecha = date('Y-m-d', strtotime($inicio . ' +' . ($fila * 7 + $columna) . ' days'));
            $dias[] = [
                'fecha'     => $fecha,
                'numero'    => (int) date('j', strtotime($fecha)),
                'otro_mes'  => substr($fecha, 0, 7) !== $mes,
                'es_hoy'    => $fecha === $hoy,
            ];
        }
        $semanas[] = $dias;
    }
    return $semanas;
}
