# Hojas de estilo de la aplicación

Estos archivos eran, hasta ahora, un único `assets/css/style.css` de **5.581 líneas y 147 KB**.

## Cómo se cargan

**No hay que enlazarlos a mano.** Las vistas incluyen una sola línea dentro del `<head>`:

```php
<?php include ROOT_PATH . '/modules/inicio/layout/estilos.php'; ?>
```

Ese archivo es el que emite los `<link>`, en orden y con el `?v=` de cache-busting.
Es también el único lugar donde hay que tocar si se agrega o se quita una hoja.

## El orden es la cascada

La numeración **no es decorativa**. Estos archivos son el `style.css` viejo cortado en pedazos,
en su orden original y sin cambiarle un solo byte: concatenarlos del 01 al 15 devuelve
exactamente el archivo que había antes (verificado byte a byte al hacer el corte).

Si se reordena la lista de `estilos.php`, reglas que hoy pierden pasan a ganar y la interfaz
cambia en pantallas que nadie está mirando en ese momento.

**Para agregar estilos nuevos:** crear un archivo con el número siguiente y agregarlo *al final*
de la lista en `estilos.php`. Insertarlo en el medio solo si se sabe exactamente a qué le tiene
que ganar.

## Reglas repetidas que siguen ahí

El corte no cambió ni una regla, así que las duplicaciones que traía el archivo original siguen
en pie. La que más muerde:

- **`.modal-overlay` está definida tres veces**: en `05-modales.css`, en `07-posiciones.css` y en
  `08-productos.css`. Al tener las tres la misma especificidad, gana **la última**, o sea la de
  `08-productos.css` — que trae `display: none` **y** `opacity: 0`.

  De ahí sale la regla del proyecto: abrir los modales **siempre** con la clase `.active`, nunca
  con `style.display`. Poniendo `display: flex` a mano se gana el `display: none` pero no el
  `opacity: 0`, así que el modal queda técnicamente visible y completamente transparente: parece
  que el botón no hace nada. `.modal-overlay.active` es la única que arregla las dos cosas.

  Consolidar las tres es un trabajo aparte, porque cambia qué regla gana en cada pantalla que use
  la clase; hay que revisarlas una por una. Mientras tanto queda anotado acá y en `05-modales.css`.

Consolidarlas es un trabajo aparte: cambia qué regla gana, así que hay que mirar pantalla por
pantalla. Mientras tanto, quedan documentadas acá.

## Qué hay en cada archivo

| Archivo | Contenido |
|---|---|
| `01-base.css` | Reseteo, fondo, selección de rol, formulario de login |
| `02-inicio-y-marca.css` | Paneles de bienvenida, fotos de marca, portafolio, cerrar sesión |
| `03-perfil.css` | Pantalla de perfil (la única sin sidebar) |
| `04-crud-y-tablas.css` | Contenedor del CRUD, buscador, tablas, botones de acción |
| `05-modales.css` | Overlay genérico, modal de rendimiento, scrollbar, responsive |
| `06-trazabilidad.css` | Trazabilidad, filtro por mes y panel de meses archivados |
| `07-posiciones.css` | Posiciones y sus dos modales (el más grande después de despacho) |
| `08-productos.css` | Productos, semáforo de vencimiento y su modal |
| `09-tienda.css` | |
| `10-inventario.css` | Confirmación de inventario |
| `11-notificaciones.css` | Incluye la campana flotante, que se ve en todos los módulos |
| `12-rendimiento.css` | Rendimiento: ranking, gráficos, panel de análisis detallado y tarjetas de cifras |
| `13-conciliador-y-rotulo.css` | Formato Conciliador y el rótulo imprimible |
| `14-despacho.css` | El módulo más grande: 48 KB de los 147 |
| `15-chatbot.css` | Burbuja y panel de NutriBot |
