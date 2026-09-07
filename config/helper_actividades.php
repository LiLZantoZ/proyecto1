<?php
// config/helper_actividades.php

// Traduce el nasdadombre técnico de una acción (accion=crear, accion=eliminar_detalle, etc.)
// a una frasasdade legible para mostrar en el historial de rendimiento de usuarios.
function describirAccionHumana($modulo, $accionSolicitada) {
    $mensajes = [
        'Posiciones' => [
            'crear'              => 'Creó una nueva posición',
            'eliminar'           => 'Eliminó una posición',
            'agregar_detalle'    => 'Agregó una estiba a una posición',
            'actualizar_detalle' => 'Editó los datos de una estiba',
            'eliminar_detalle'   => 'Sacó una estiba de una posición',
            'obtener_detalle'    => 'Consultó el detalle de una posición',
            'estadisticas'       => 'Consultó las estadísticas de ocupación',
        ],
        'Productos' => [
            'crear'        => 'Registró un nuevo producto',
            'editar'       => 'Editó un producto',
            'eliminar'     => 'Eliminó un producto',
            'obtener_json' => 'Consultó los datos de un producto',
        ],
        'Usuarios' => [
            'crear'           => 'Registró un nuevo usuario',
            'actualizar'      => 'Actualizó los datos de un usuario',
            'eliminar'        => 'Eliminó un usuario',
            'ver_rendimiento' => 'Consultó el historial de otro usuario',
        ],
        'Perfil' => [
            'ver'              => 'Consultó su perfil',
            'actualizar_datos' => 'Actualizó sus datos personales',
            'actualizar_foto'  => 'Actualizó su foto de perfil',
        ],
        'Tienda' => [
            'crear_seccion'      => 'Creó una sección en Administrar Tienda',
            'actualizar_seccion' => 'Renombró una sección en Administrar Tienda',
            'eliminar_seccion'   => 'Eliminó una sección en Administrar Tienda',
            'crear'              => 'Creó una nueva posición en Administrar Tienda',
            'eliminar'           => 'Eliminó una posición en Administrar Tienda',
            'agregar_detalle'    => 'Agregó un producto a una posición en Administrar Tienda',
            'actualizar_detalle' => 'Editó los datos de un producto en Administrar Tienda',
            'eliminar_detalle'   => 'Sacó un producto de una posición en Administrar Tienda',
            'obtener_detalle'    => 'Consultó el detalle de una posición en Administrar Tienda',
            'estadisticas'       => 'Consultó las estadísticas de ocupación de Administrar Tienda',
        ],
        'Catalogo_sku' => [
            'crear'    => 'Registró un nuevo SKU en el catálogo',
            'editar'   => 'Editó un SKU del catálogo',
            'importar' => 'Importó el catálogo de SKU desde Excel',
        ],
        'Rendimiento' => [
            'estadisticas_usuario' => 'Consultó las estadísticas de rendimiento de un usuario',
            'exportar_excel'       => 'Exportó el rendimiento de un usuario a Excel',
        ],
        'Inventario' => [
            'registrar_conteo'    => 'Registró un conteo de una posición',
            'eliminar_registro'   => 'Eliminó un conteo de una posición',
            'obtener_registro'    => 'Consultó el conteo de una posición',
            'asignar'             => 'Asignó una zona de conteo a un colaborador',
            'completar_asignacion'=> 'Actualizó el estado de una asignación de conteo',
            'eliminar_asignacion' => 'Eliminó una asignación de conteo',
            'cargar_stock_sap'    => 'Cargó un archivo de stock de SAP',
            'estadisticas'        => 'Consultó las estadísticas del conteo de inventario',
            'exportar_excel'      => 'Exportó el conteo de inventario a Excel',
        ],
    ];

    if ($accionSolicitada !== null) {
        $clave = strtolower($accionSolicitada);

        if (isset($mensajes[$modulo][$clave])) {
            return $mensajes[$modulo][$clave];
        }

        // Acción todavía no mapeada: mensaje genérico pero legible, en vez del nombre técnico crudo
        return 'Realizó la acción "' . htmlspecialchars(str_replace('_', ' ', $accionSolicitada)) . '" en ' . $modulo;
    }

    return 'Accedió al módulo de ' . $modulo;
}

// Inserta la fila base del historial y devuelve su ID para poder completarla
// después con el detalle (una vez se confirme que la acción tuvo éxito).
function registrarActividad($pdo, $idUsuario, $modulo, $accion, $detalle = null) {
    try {
        $sql = "INSERT INTO historial_actividades (id_usuario, modulo, accion, detalle, fecha_hora)
                VALUES (:id_usuario, :modulo, :accion, :detalle, NOW())";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':id_usuario' => $idUsuario,
            ':modulo'     => $modulo,
            ':accion'     => $accion,
            ':detalle'    => $detalle
        ]);
        return (int) $pdo->lastInsertId();
    } catch (PDOException $e) {
        error_log("Error al registrar actividad: " . $e->getMessage());
        return false;
    }
}

// Completa el detalle humano de una actividad ya registrada, una vez la
// operación (crear/editar/eliminar) se confirma exitosa en el controlador.
function actualizarDetalleActividad($pdo, $idActividad, $detalle) {
    if (empty($idActividad)) {
        return false;
    }
    try {
        $sql = "UPDATE historial_actividades SET detalle = :detalle WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([
            ':detalle' => $detalle,
            ':id'      => $idActividad
        ]);
    } catch (PDOException $e) {
        error_log("Error al actualizar detalle de actividad: " . $e->getMessage());
        return false;
    }
}
?>