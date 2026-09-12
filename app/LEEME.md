# Eloquent y Blade en este proyecto

Laravel **no** está instalado como framework. Están sus dos piezas útiles —**Eloquent** (el ORM)
y **Blade** (las plantillas)— montadas como librerías, sin tocar el esqueleto del sistema.

Por qué así: Laravel es un esqueleto entero, con su arranque por `public/index.php` y su router.
Este sistema arranca distinto (el navegador entra directo al archivo de la vista) y los dos
puntos de partida no conviven. Pero Eloquent y Blade funcionan sueltos, dan el 90% del beneficio
diario, y **los modelos que se escriban acá sirven tal cual en un Laravel completo más adelante**:
nada de este trabajo se tira si algún día se migra en serio.

## Cómo está montado

| Pieza | Dónde |
|---|---|
| Arranque de Eloquent y Blade | `config/eloquent.php` (lo carga `config/config.php`) |
| Modelos | `app/Modelos/` — namespace `App\Modelos` |
| Plantillas Blade | `recursos/vistas/` |
| Caché compilado de Blade | `almacen/vistas/` (fuera del repo, bloqueado por `.htaccess`) |
| Pruebas de la infraestructura | `tests/Feature/EloquentBladeTest.php` |

**Eloquent usa la misma conexión PDO que el resto del código.** Está hecho con `setPdo()` a
propósito: si abriera la suya, cada petición usaría dos conexiones a MySQL, y con 100 usuarios
serían 200 simultáneas contra un `max_connections` que viene en 151. Hay una prueba que lo
vigila, porque en desarrollo —con un usuario— eso no se nota nunca.

## Las dos convenciones que esta base de datos rompe

Eloquent asume cosas que acá no se cumplen. Ya están resueltas en `ModeloBodega`, pero hay que
saberlo al crear un modelo nuevo:

1. **La clave primaria no se llama `id`.** De 33 tablas, 20 tienen la suya (`id_usuario`, `sku`,
   `deudor`, `id_corte`…). Cada modelo declara su `$primaryKey`. Si además no es un entero
   autoincremental (`catalogo_sku` usa el SKU, `despacho_clientes` usa el deudor), hay que
   agregar `$keyType = 'string'` y `$incrementing = false`.
2. **Ninguna tabla tiene `created_at` / `updated_at`.** `ModeloBodega` apaga `$timestamps`; sin
   eso el primer `save()` falla con *Unknown column 'updated_at'*.

## Cómo migrar el próximo archivo

El módulo de Trazabilidad ya está migrado y sirve de plantilla:
`modules/trazabilidad/model_trazabilidad.php` (el modelo) y
`recursos/vistas/trazabilidad/meses-guardados.blade.php` (un trozo de vista).

### Regla de oro: no cambiar las firmas

Las funciones siguen recibiendo `$pdo` como primer parámetro aunque ya no lo usen, y siguen
devolviendo arrays con las mismas claves. Así los archivos que las llaman **no se tocan**, las
URLs no cambian, y las 94 pruebas siguen pasando durante toda la migración. Cuando ya no quede
ningún llamador con `$pdo` en la mano, el parámetro se saca de un tirón.

```php
// Antes
function obtenerProductos($pdo, $sku) {
    $stmt = $pdo->prepare("SELECT * FROM productos WHERE sku_producto = :sku");
    $stmt->execute([':sku' => $sku]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Después: misma firma, mismo tipo de retorno
function obtenerProductos($pdo, $sku) {
    return Producto::where('sku_producto', $sku)->get()->map(fn($p) => $p->toArray())->all();
}
```

### Modelos o constructor de consultas

Eloquent son dos cosas, y conviene no forzar una donde va la otra:

- **Modelos** (`Producto::find($sku)`) para guardar, actualizar y recorrer entidades de verdad.
  Ahí ganás las relaciones, los `$casts` y el `$hidden`.
- **Constructor de consultas** (`Capsule::table('...')`) para informes: filas planas con
  columnas de varias tablas unidas y campos calculados. Forzarlas a ser modelos no aporta nada.

### Lo que se gana, concretamente

- **Desaparece el bug de los parámetros repetidos.** Con `ATTR_EMULATE_PREPARES=false`, MySQL
  rechaza reutilizar un parámetro con nombre (`SQLSTATE[HY093]`), así que el código viejo tenía
  que declarar `:busqueda1 ... :busqueda5` con el mismo valor cinco veces. El constructor usa
  parámetros posicionales y el problema no existe.
- **`LIMIT`/`OFFSET` ya no se interpolan a mano** en la cadena SQL: `->forPage($pagina, $porPagina)`.
- **El contador y las filas salen de la misma consulta** (`(clone $consulta)->getCountForPagination()`).
  Antes eran dos sentencias escritas aparte, y una condición agregada a una sola hacía que el
  contador de páginas dejara de coincidir con lo que se ve.
- **En las plantillas, `{{ }}` escapa solo.** El panel migrado tenía nueve `htmlspecialchars()`
  escritos a mano; alcanzaba con olvidar uno para tener un XSS. Para imprimir HTML a propósito
  hay que pedirlo explícito con `{!! !!}`, así que el descuido pasa a ser una decisión.

### Tres trampas ya pisadas

1. **Los `OR` de una búsqueda van agrupados.** Si no se envuelven en `where(function ($q) { ... })`,
   se mezclan con el `AND` del filtro de fecha y la búsqueda empieza a traer filas de otros
   meses. Pasa en silencio. Hay una prueba que lo vigila.
2. **Nunca envolver una columna indexada en una función.**
   `DATE_FORMAT(fecha_hora, '%Y-%m') = '2026-08'` es lo obvio de escribir y descarta el índice:
   medido en esta base, `possible_keys` pasa de `idx_fecha_hora` a `NULL`. Filtrar por rango
   `[desde, hasta)` — para eso están los scopes `entre()`, `delMes()` y `ultimosDias()` de
   `Actividad`.
3. **`cursor()` de Eloquent no reemplaza a PDO sin búfer.** Para que la memoria quede plana con
   175.000 filas hay que apagar `MYSQL_ATTR_USE_BUFFERED_QUERY`, que es del driver y Eloquent lo
   abstrae. Y apagarlo sobre la conexión compartida es peligroso: mientras una consulta sin
   búfer está abierta, ninguna otra puede correr por esa conexión. Por eso
   `recorrerTrazabilidadDelMes()` se quedó en PDO crudo, con el motivo escrito al lado.
   **Migrar no es pasar todo a Eloquent por decreto, es usarlo donde suma.**

### Plantillas Blade

```php
echo vista('trazabilidad.meses-guardados', ['archivos' => $archivos, 'baseUrl' => BASE_URL]);
```

El punto separa carpetas: `trazabilidad.meses-guardados` es
`recursos/vistas/trazabilidad/meses-guardados.blade.php`.

Una plantilla **devuelve** texto, así que no sirve llamar adentro a funciones que imprimen
directamente (como `campoCSRF()`). El token se pasa como dato:
`'csrf' => generarTokenCSRF()`.

El caché de `almacen/vistas/` se regenera solo cuando la plantilla cambia. En el servidor, esa
carpeta tiene que existir y ser escribible por el usuario de Apache.

## Qué falta

Quedan **44 archivos** con SQL crudo (unas 353 consultas) y **20 vistas** sin migrar. No hay
apuro ni hay que hacerlas todas: el sistema funciona igual con las dos formas conviviendo, y
cada archivo migrado es una mejora independiente.
