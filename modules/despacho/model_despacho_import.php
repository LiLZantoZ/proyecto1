<?php
// Los helpers de separación Nacionales/Locales viven en el modelo (tipoDespachoParaGuardar,
// tipoDespachoActual): las importaciones también tienen que estampar y recortar por tipo.
require_once __DIR__ . '/model_despacho.php';
// modules/despacho/model_despacho_import.php
// Lectura del Excel "CONSOLIDADOS PLANILLA LOCALES" hacia las tablas del módulo Despacho.
//
// OJO con el tamaño: ese archivo pesa ~15 MB y tiene hojas enormes (UB llega a 1.048.576 filas,
// BD Clientes a 15.684). Cargarlo entero con IOFactory::load() se come el max_execution_time.
// Por eso SIEMPRE: createReaderForFile() + setReadDataOnly(true) + setLoadSheetsOnly([hoja]).
// Mismo aprendizaje que ya costó una vez en este proyecto (ver scripts/importar_maestra_materiales.php).

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as FechaExcel;

// Abre UNA hoja del libro y devuelve sus filas como array. $hoja debe ser el nombre exacto
// (ojo: en este libro varias tienen espacios al principio o al final, como ' BD Productos').
function leerHojaExcel($rutaArchivo, $hoja) {
    $lector = IOFactory::createReaderForFile($rutaArchivo);
    $lector->setReadDataOnly(true);
    $lector->setLoadSheetsOnly([$hoja]);
    $libro = $lector->load($rutaArchivo);

    $hojaCargada = $libro->getSheetByName($hoja);
    if (!$hojaCargada) {
        return null;
    }
    $filas = $hojaCargada->toArray(null, false, false, false);
    $libro->disconnectWorksheets();
    unset($libro);

    return $filas;
}

// Las fechas llegan como número de serie de Excel (46245 = 14/08/2026). Devuelve 'Y-m-d' o null.
function fechaDesdeExcel($valor) {
    if ($valor === null || $valor === '') {
        return null;
    }
    if (is_numeric($valor)) {
        try {
            return FechaExcel::excelToDateTimeObject((float) $valor)->format('Y-m-d');
        } catch (Exception $e) {
            return null;
        }
    }
    $tiempo = strtotime((string) $valor);
    return $tiempo ? date('Y-m-d', $tiempo) : null;
}

function textoLimpio($valor, $maximo = 255) {
    $texto = trim((string) ($valor ?? ''));
    return $texto === '' ? null : mb_substr($texto, 0, $maximo);
}

// Lee la PRIMERA hoja de un archivo sin importar cómo se llame (a diferencia de leerHojaExcel(),
// que exige un nombre exacto). Pensada para el export crudo de SAP de "Pedidos": su hoja se llama
// "Hoja1" y ese nombre podría cambiar según cómo lo genere cada exportación. Solo para archivos
// chicos como ese (unos 40 KB) — el consolidado de 15 MB sigue necesitando leerHojaExcel() con
// setLoadSheetsOnly().
function leerPrimeraHojaExcel($rutaArchivo) {
    $lector = IOFactory::createReaderForFile($rutaArchivo);
    $lector->setReadDataOnly(true);
    $libro = $lector->load($rutaArchivo);

    $hoja = $libro->getSheet(0);
    $filas = $hoja->toArray(null, false, false, false);
    $libro->disconnectWorksheets();
    unset($libro);

    return $filas;
}

// La "Hora de creación" del export de SAP llega como fracción de día (0.6439... = 15:27:16
// aprox., igual que Excel guarda cualquier hora). Devuelve 'H:i:s' o null.
function horaDesdeFraccion($valor) {
    if ($valor === null || $valor === '' || !is_numeric($valor)) {
        return null;
    }
    $segundos = (int) round(((float) $valor) * 86400);
    $segundos = max(0, min(86399, $segundos));
    return gmdate('H:i:s', $segundos);
}

// ---------------------------------------------------------------------------------------------
// BD Clientes -> despacho_clientes
// El encabezado real está en la fila 2 del Excel (la 1 es un título), así que los datos empiezan
// en la 3. Clave: Deudor. Se hace UPSERT para poder reimportar el archivo actualizado sin
// duplicar ni perder los clientes que ya no vengan en la nueva versión.
// ---------------------------------------------------------------------------------------------
function importarClientesDespacho($pdo, $rutaArchivo, $hoja = 'BD Clientes') {
    $filas = leerHojaExcel($rutaArchivo, $hoja);
    if ($filas === null) {
        return ['error' => "No se encontró la hoja '{$hoja}' en el archivo."];
    }

    $sql = "INSERT INTO despacho_clientes
                (deudor, sociedad, org_ventas, cuenta_deudor, nif, nombre1, nombre2, nombre22,
                 nombre3, nombre4, calle, poblacion, distrito, telefono, teletex,
                 concepto_busqueda, oficina_ventas, zona_transporte, denominacion, tipo_despacho)
            VALUES (:deudor, :sociedad, :org_ventas, :cuenta_deudor, :nif, :nombre1, :nombre2, :nombre22,
                    :nombre3, :nombre4, :calle, :poblacion, :distrito, :telefono, :teletex,
                    :concepto_busqueda, :oficina_ventas, :zona_transporte, :denominacion, :tipo_despacho)
            ON DUPLICATE KEY UPDATE
                sociedad = VALUES(sociedad), org_ventas = VALUES(org_ventas),
                cuenta_deudor = VALUES(cuenta_deudor), nif = VALUES(nif),
                nombre1 = VALUES(nombre1), nombre2 = VALUES(nombre2), nombre22 = VALUES(nombre22),
                nombre3 = VALUES(nombre3), nombre4 = VALUES(nombre4), calle = VALUES(calle),
                poblacion = VALUES(poblacion), distrito = VALUES(distrito),
                telefono = VALUES(telefono), teletex = VALUES(teletex),
                concepto_busqueda = VALUES(concepto_busqueda), oficina_ventas = VALUES(oficina_ventas),
                zona_transporte = VALUES(zona_transporte), denominacion = VALUES(denominacion)";

    $stmt = $pdo->prepare($sql);
    $resumen = ['procesadas' => 0, 'omitidas' => 0];

    $pdo->beginTransaction();
    try {
        foreach ($filas as $i => $f) {
            if ($i < 2) { continue; }               // fila 1 = título, fila 2 = encabezados
            $deudor = textoLimpio($f[0] ?? null, 20);
            if ($deudor === null) { $resumen['omitidas']++; continue; }

            $stmt->execute([
                ':deudor'            => $deudor,
                ':sociedad'          => textoLimpio($f[1] ?? null, 10),
                ':org_ventas'        => textoLimpio($f[2] ?? null, 10),
                ':cuenta_deudor'     => textoLimpio($f[3] ?? null, 20),
                ':nif'               => textoLimpio($f[4] ?? null, 30),
                ':nombre1'           => textoLimpio($f[5] ?? null),
                ':nombre2'           => textoLimpio($f[6] ?? null),
                ':nombre22'          => textoLimpio($f[7] ?? null),
                ':nombre3'           => textoLimpio($f[8] ?? null),
                ':nombre4'           => textoLimpio($f[9] ?? null),
                ':calle'             => textoLimpio($f[10] ?? null),
                ':poblacion'         => textoLimpio($f[11] ?? null, 120),
                ':distrito'          => textoLimpio($f[12] ?? null, 120),
                ':telefono'          => textoLimpio($f[13] ?? null, 60),
                ':teletex'           => textoLimpio($f[14] ?? null, 60),
                ':concepto_busqueda' => textoLimpio($f[15] ?? null, 60),
                ':oficina_ventas'    => textoLimpio($f[16] ?? null, 20),
                ':zona_transporte'   => textoLimpio($f[17] ?? null, 20),
                ':denominacion'      => textoLimpio($f[18] ?? null, 120),
                ':tipo_despacho' => tipoDespachoParaGuardar(),
            ]);
            $resumen['procesadas']++;
        }
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        error_log('Error en importarClientesDespacho: ' . $e->getMessage());
        return ['error' => 'No se pudo importar la hoja de clientes.'];
    }

    return $resumen;
}

// ---------------------------------------------------------------------------------------------
// BD Productos -> catalogo_sku (NO una tabla nueva: la maestra de materiales ya existe)
//
// Columnas del Excel: A No · B Cod SAP · C Texto Breve · D Marca · E Conver (PZA/CJ) ·
// F Peso neto (g/pza) · G peso cj · H Conformación (CJs/Estiba) · I EAN 13 ·
// J Peso bruto (kg/pza) · K Peso bruto (kg/CJs) · L Volumen (M3/CJ)
//
// IMPORTANTE: el peso que manda para calcular un pedido es el de la columna K (por CAJA).
// En este archivo 197 de 865 productos tienen K != J * E — los datos se cargaron a mano y no
// cuadran entre sí — y las fórmulas del Excel usan siempre K. Guardar las dos y calcular con K.
// ---------------------------------------------------------------------------------------------
function importarProductosDespacho($pdo, $rutaArchivo, $hoja = ' BD Productos') {
    $filas = leerHojaExcel($rutaArchivo, $hoja);
    if ($filas === null) {
        return ['error' => "No se encontró la hoja '{$hoja}' en el archivo."];
    }

    $sql = "INSERT INTO catalogo_sku
                (sku, nombre_producto, marca, unidades_por_caja, cajas_por_estiba,
                 ean13, peso_neto_g, peso_bruto_kg, volumen_m3)
            VALUES (:sku, :nombre, :marca, :un_caja, :cj_estiba,
                    :ean13, :peso_neto, :peso_bruto_caja, :volumen)
            ON DUPLICATE KEY UPDATE
                nombre_producto   = VALUES(nombre_producto),
                marca             = VALUES(marca),
                unidades_por_caja = VALUES(unidades_por_caja),
                cajas_por_estiba  = VALUES(cajas_por_estiba),
                ean13             = VALUES(ean13),
                peso_neto_g       = VALUES(peso_neto_g),
                peso_bruto_kg     = VALUES(peso_bruto_kg),
                volumen_m3        = VALUES(volumen_m3)";

    $stmt = $pdo->prepare($sql);
    $resumen = ['procesadas' => 0, 'omitidas' => 0];

    $pdo->beginTransaction();
    try {
        foreach ($filas as $i => $f) {
            if ($i < 2) { continue; }
            $sku = textoLimpio($f[1] ?? null, 20);
            if ($sku === null) { $resumen['omitidas']++; continue; }

            $stmt->execute([
                ':sku'             => $sku,
                ':nombre'          => textoLimpio($f[2] ?? null),
                ':marca'           => textoLimpio($f[3] ?? null, 100),
                ':un_caja'         => is_numeric($f[4] ?? null) ? (int) $f[4] : null,
                ':cj_estiba'       => is_numeric($f[7] ?? null) ? (int) $f[7] : null,
                ':ean13'           => textoLimpio($f[8] ?? null, 20),
                ':peso_neto'       => is_numeric($f[5] ?? null) ? (float) $f[5] : null,
                // K = peso bruto por CAJA: es el que usan las fórmulas del Excel para el peso
                ':peso_bruto_caja' => is_numeric($f[10] ?? null) ? (float) $f[10] : null,
                ':volumen'         => is_numeric($f[11] ?? null) ? (float) $f[11] : null,
            ]);
            $resumen['procesadas']++;
        }
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        error_log('Error en importarProductosDespacho: ' . $e->getMessage());
        return ['error' => 'No se pudo importar la hoja de productos.'];
    }

    return $resumen;
}

// ---------------------------------------------------------------------------------------------
// CORTE -> despacho_corte
// Es lo que se pega cada día. Se reemplaza TODO el corte anterior salvo que se pida agregar:
// el archivo del día es la foto completa de lo que hay que despachar.
// ---------------------------------------------------------------------------------------------
function importarCorteDespacho($pdo, $rutaArchivo, $idUsuario = null, $reemplazar = true, $hoja = 'CORTE') {
    $filas = leerHojaExcel($rutaArchivo, $hoja);
    if ($filas === null) {
        return ['error' => "No se encontró la hoja '{$hoja}' en el archivo."];
    }

    $sql = "INSERT INTO despacho_corte
                (creado_el, fecha_documento, solicitante, razon_social, valor_neto, asesor_comercial,
                 material, texto_breve, cantidad, referencia, medio_pago, dia_juliano,
                 fecha_fabricacion, ruta, id_usuario_carga, tipo_despacho)
            VALUES (:creado_el, :fecha_documento, :solicitante, :razon_social, :valor_neto, :asesor,
                    :material, :texto_breve, :cantidad, :referencia, :medio_pago, :dia_juliano,
                    :fecha_fabricacion, :ruta, :id_usuario, :tipo_despacho)";

    $stmt = $pdo->prepare($sql);
    $resumen = ['procesadas' => 0, 'omitidas' => 0, 'reemplazadas' => 0];

    $pdo->beginTransaction();
    try {
        if ($reemplazar) {
            // "Reemplazar" borra SOLO lo del propio tipo de despacho: importar el corte de
            // Nacionales no puede llevarse por delante el de Locales.
            $stmtContar = $pdo->prepare("SELECT COUNT(*) FROM despacho_corte WHERE 1 = 1" . sqlTipoDespacho('', 'td'));
            $stmtContar->execute(paramsTipoDespacho('td'));
            $resumen['reemplazadas'] = (int) $stmtContar->fetchColumn();
            // La programación se conserva: se vuelve a enganchar sola por (referencia, parte).
            $stmtBorrar = $pdo->prepare("DELETE FROM despacho_corte WHERE 1 = 1" . sqlTipoDespacho('', 'td'));
            $stmtBorrar->execute(paramsTipoDespacho('td'));
        }

        foreach ($filas as $i => $f) {
            if ($i < 1) { continue; }               // fila 1 = encabezados
            $referencia = textoLimpio($f[9] ?? null, 40);
            $material   = textoLimpio($f[6] ?? null, 20);
            if ($referencia === null || $material === null) { $resumen['omitidas']++; continue; }

            $stmt->execute([
                ':creado_el'         => fechaDesdeExcel($f[0] ?? null),
                ':fecha_documento'   => fechaDesdeExcel($f[1] ?? null),
                ':solicitante'       => textoLimpio($f[2] ?? null, 20) ?? '',
                ':razon_social'      => textoLimpio($f[3] ?? null),
                ':valor_neto'        => is_numeric($f[4] ?? null) ? (float) $f[4] : 0,
                ':asesor'            => textoLimpio($f[5] ?? null, 120),
                ':material'          => $material,
                ':texto_breve'       => textoLimpio($f[7] ?? null),
                ':cantidad'          => is_numeric($f[8] ?? null) ? (float) $f[8] : 0,
                ':referencia'        => $referencia,
                ':medio_pago'        => textoLimpio($f[10] ?? null, 20),
                ':dia_juliano'       => textoLimpio($f[11] ?? null, 20),
                ':fecha_fabricacion' => fechaDesdeExcel($f[12] ?? null),
                ':ruta'              => textoLimpio($f[13] ?? null, 60),
                ':id_usuario'        => $idUsuario,
                ':tipo_despacho'     => tipoDespachoParaGuardar(),
            ]);
            $resumen['procesadas']++;
        }
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        error_log('Error en importarCorteDespacho: ' . $e->getMessage());
        return ['error' => 'No se pudo importar la hoja de corte.'];
    }

    return $resumen;
}

// ---------------------------------------------------------------------------------------------
// PEDIDOS -> despacho_pedidos
// Export crudo de SAP tal como lo entrega Mike (ej. "Pedidos Local 18.08.2026.xlsx"): una sola
// hoja sin nombre fijo, 21 columnas. A diferencia de importarCorteDespacho(), NO exige el nombre
// de hoja "CORTE" — lee la primera hoja que encuentre, así se puede subir el archivo tal cual
// llega, sin que nadie tenga que normalizarlo primero en la pestaña CORTE del Excel grande.
//
// Columnas: A Nº de pedido · B Fecha documento · C Clase doc.ventas · D Documento comercial ·
// E Creado por · F Solicitante · G Nombre 1 · H Moneda del documento · I Material ·
// J Denominación · K Cantidad de pedido · L Precio neto · M Total · N Motivo de rechazo ·
// O Creado el · P Hora de creación · Q STATUS · R LOCAL · S Condición de pago · T AGOTADO ·
// U ASESOR COMERCIAL
//
// Igual que el corte: el archivo del día es la foto completa, así que por defecto se reemplaza
// todo lo anterior en vez de acumular.
// ---------------------------------------------------------------------------------------------
function importarPedidosDespacho($pdo, $rutaArchivo, $idUsuario = null, $reemplazar = true) {
    $filas = leerPrimeraHojaExcel($rutaArchivo);
    if ($filas === null || count($filas) < 1) {
        return ['error' => 'No se pudo leer el archivo.'];
    }

    $sql = "INSERT INTO despacho_pedidos
                (numero_pedido, fecha_documento, clase_documento, documento_comercial, creado_por,
                 solicitante, nombre_cliente, moneda, material, denominacion, cantidad, precio_neto,
                 total, motivo_rechazo, creado_el, hora_creacion, estado, canal, condicion_pago,
                 agotado, asesor_comercial, id_usuario_carga, tipo_despacho)
            VALUES (:numero_pedido, :fecha_documento, :clase_documento, :documento_comercial, :creado_por,
                    :solicitante, :nombre_cliente, :moneda, :material, :denominacion, :cantidad, :precio_neto,
                    :total, :motivo_rechazo, :creado_el, :hora_creacion, :estado, :canal, :condicion_pago,
                    :agotado, :asesor_comercial, :id_usuario, :tipo_despacho)";

    $stmt = $pdo->prepare($sql);
    $resumen = ['procesadas' => 0, 'omitidas' => 0, 'reemplazadas' => 0];

    $pdo->beginTransaction();
    try {
        if ($reemplazar) {
            // Igual que en el corte: se reemplaza solo lo del propio tipo de despacho.
            $stmtContar = $pdo->prepare("SELECT COUNT(*) FROM despacho_pedidos WHERE 1 = 1" . sqlTipoDespacho('', 'td'));
            $stmtContar->execute(paramsTipoDespacho('td'));
            $resumen['reemplazadas'] = (int) $stmtContar->fetchColumn();
            $stmtBorrar = $pdo->prepare("DELETE FROM despacho_pedidos WHERE 1 = 1" . sqlTipoDespacho('', 'td'));
            $stmtBorrar->execute(paramsTipoDespacho('td'));
        }

        foreach ($filas as $i => $f) {
            if ($i < 1) { continue; }               // fila 1 = encabezados
            $documentoComercial = textoLimpio($f[3] ?? null, 40);
            $material           = textoLimpio($f[8] ?? null, 20);
            if ($documentoComercial === null || $material === null) { $resumen['omitidas']++; continue; }

            $stmt->execute([
                ':numero_pedido'       => textoLimpio($f[0] ?? null, 40),
                ':fecha_documento'     => fechaDesdeExcel($f[1] ?? null),
                ':clase_documento'     => textoLimpio($f[2] ?? null, 20),
                ':documento_comercial' => $documentoComercial,
                ':creado_por'          => textoLimpio($f[4] ?? null, 60),
                ':solicitante'         => textoLimpio($f[5] ?? null, 20) ?? '',
                ':nombre_cliente'      => textoLimpio($f[6] ?? null),
                ':moneda'              => textoLimpio($f[7] ?? null, 10),
                ':material'            => $material,
                ':denominacion'        => textoLimpio($f[9] ?? null),
                ':cantidad'            => is_numeric($f[10] ?? null) ? (float) $f[10] : 0,
                ':precio_neto'         => is_numeric($f[11] ?? null) ? (float) $f[11] : null,
                ':total'               => is_numeric($f[12] ?? null) ? (float) $f[12] : 0,
                ':motivo_rechazo'      => textoLimpio($f[13] ?? null),
                ':creado_el'           => fechaDesdeExcel($f[14] ?? null),
                ':hora_creacion'       => horaDesdeFraccion($f[15] ?? null),
                ':estado'              => textoLimpio($f[16] ?? null, 30),
                ':canal'               => textoLimpio($f[17] ?? null, 30),
                ':condicion_pago'      => textoLimpio($f[18] ?? null, 20),
                ':agotado'             => textoLimpio($f[19] ?? null, 10),
                ':asesor_comercial'    => textoLimpio($f[20] ?? null, 120),
                ':id_usuario'          => $idUsuario,
                ':tipo_despacho' => tipoDespachoParaGuardar(),
            ]);
            $resumen['procesadas']++;
        }
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        error_log('Error en importarPedidosDespacho: ' . $e->getMessage());
        return ['error' => 'No se pudo importar el archivo de pedidos.'];
    }

    return $resumen;
}

// ---------------------------------------------------------------------------------------------
// RESTAURACIÓN DE EMERGENCIA: reimporta despacho_clientes desde el propio Excel que exporta la
// pantalla de Clientes (accion=exportar_clientes) — NO desde el archivo original de SAP.
//
// Existe por un caso puntual: el 2026-08-19 se borró despacho_clientes a pedido del usuario, y lo
// único que quedaba a mano era un export que él mismo había descargado antes del borrado. No es
// un flujo normal del día a día (para eso está importarClientesDespacho() contra "BD Clientes").
//
// LIMITACIÓN CONOCIDA: el export junta Nombre 1 y Nombre 2 en una sola columna "Nombre" separada
// por " - " (ver nombreClienteDespacho()). Acá se deshace ese join partiendo por ese separador,
// pero no es una reconstrucción perfecta: para los pocos clientes que solo tenían Nombre 2
// (Nombre 1 vacío), el valor único vuelve como nombre1 en vez de nombre2 — no afecta nada
// funcional (nombreClienteDespacho() ya usa el que esté disponible), pero no es bit a bit igual
// al dato original. Tampoco trae de vuelta columnas que el export nunca guardó (sociedad,
// org_ventas, cuenta_deudor, nombre22/3/4, teletex, concepto_busqueda, oficina_ventas,
// zona_transporte) — quedan en NULL porque no están en ningún lado más.
//
// Columnas del export: A Código · B NIT/Cédula · C Nombre (combinado) · D Dirección ·
// E Municipio · F Barrio · G Zona · H Teléfono. Encabezado en la fila 2 (la 1 es el título).
function restaurarClientesDesdeExport($pdo, $rutaArchivo) {
    $filas = leerPrimeraHojaExcel($rutaArchivo);
    if ($filas === null || count($filas) < 2) {
        return ['error' => 'No se pudo leer el archivo.'];
    }

    $sql = "INSERT INTO despacho_clientes (deudor, nif, nombre1, nombre2, calle, poblacion, distrito, denominacion, telefono, tipo_despacho)
            VALUES (:deudor, :nif, :nombre1, :nombre2, :calle, :poblacion, :distrito, :denominacion, :telefono, :tipo_despacho)
            ON DUPLICATE KEY UPDATE
                nif = VALUES(nif), nombre1 = VALUES(nombre1), nombre2 = VALUES(nombre2),
                calle = VALUES(calle), poblacion = VALUES(poblacion), distrito = VALUES(distrito),
                denominacion = VALUES(denominacion), telefono = VALUES(telefono)";

    $stmt = $pdo->prepare($sql);
    $resumen = ['procesadas' => 0, 'omitidas' => 0];

    $pdo->beginTransaction();
    try {
        foreach ($filas as $i => $f) {
            if ($i < 2) { continue; }               // fila 1 = título, fila 2 = encabezados
            $deudor = textoLimpio($f[0] ?? null, 20);
            if ($deudor === null) { $resumen['omitidas']++; continue; }

            $nombreCombinado = trim((string) ($f[2] ?? ''));
            if (str_contains($nombreCombinado, ' - ')) {
                [$nombre1, $nombre2] = explode(' - ', $nombreCombinado, 2);
            } else {
                $nombre1 = $nombreCombinado;
                $nombre2 = '';
            }

            $stmt->execute([
                ':deudor'       => $deudor,
                ':nif'          => textoLimpio($f[1] ?? null, 30),
                ':nombre1'      => textoLimpio($nombre1),
                ':nombre2'      => textoLimpio($nombre2),
                ':calle'        => textoLimpio($f[3] ?? null),
                ':poblacion'    => textoLimpio($f[4] ?? null, 120),
                ':distrito'     => textoLimpio($f[5] ?? null, 120),
                ':denominacion' => textoLimpio($f[6] ?? null, 120),
                ':telefono'     => textoLimpio($f[7] ?? null, 60),
                ':tipo_despacho' => tipoDespachoParaGuardar(),
            ]);
            $resumen['procesadas']++;
        }
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        error_log('Error en restaurarClientesDesdeExport: ' . $e->getMessage());
        return ['error' => 'No se pudo restaurar el archivo.'];
    }

    return $resumen;
}
