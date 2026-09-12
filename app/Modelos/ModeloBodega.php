<?php
// app/Modelos/ModeloBodega.php

namespace App\Modelos;

use Illuminate\Database\Eloquent\Model;

// Clase base de todos los modelos del proyecto.
//
// EXISTE PORQUE ESTA BASE DE DATOS NO SIGUE LAS CONVENCIONES DE ELOQUENT, y son dos choques
// que aparecen en TODAS las tablas:
//
//   1. Eloquent espera que la clave primaria se llame `id`. Acá 20 de las 33 tablas tienen la
//      suya propia: id_usuario, sku, deudor, id_corte, id_conteo... Cada modelo tiene que
//      declarar su $primaryKey, y si no es un entero autoincremental (catalogo_sku usa el SKU,
//      despacho_clientes usa el deudor) también $keyType e $incrementing.
//
//   2. Eloquent espera columnas created_at y updated_at, y las escribe en cada guardado.
//      NINGUNA de las 33 tablas las tiene. Sin apagar $timestamps, el primer save() falla con
//      "Unknown column 'updated_at'". Por eso se apaga acá, una vez, en vez de repetirlo en
//      cada modelo y olvidarlo en el que se agregue mañana.
//
// El día que el proyecto migre a Laravel completo, estos modelos se mueven tal cual: la clase
// base y las declaraciones siguen siendo válidas.
abstract class ModeloBodega extends Model
{
    // Ninguna tabla del proyecto tiene created_at/updated_at (ver punto 2 de arriba).
    // Un modelo de una tabla nueva que sí las tenga puede volver a ponerlo en true.
    public $timestamps = false;

    // La conexión es la que arrancó config/eloquent.php sobre el $pdo que ya existía, así que
    // no hay nada que declarar acá: 'default' es esa.
}
