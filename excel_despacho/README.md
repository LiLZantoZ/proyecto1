# Despacho en Excel con macros (Nacionales y Locales)

Dos libros `.xlsm` que replican el módulo **Despacho** de la aplicación (`modules/despacho`):

| Archivo | Para | Pantallas |
|---|---|---|
| `Despacho_Nacionales.xlsm` | Despacho Nacionales (flota por **tipo** de vehículo, número escrito a mano) | Inicio, Pedidos, Corte, Facturación, Programación, Pendientes, Picking, Formato P, Formato A, Historial, Vehículos |
| `Despacho_Locales.xlsm` | Despacho Locales (flota fija con **placa**) | Las mismas + Consolidado Comercial, Documentos de Ruta y Clientes |

## Cómo empezar

1. Abra el libro en Excel para Windows o Mac y pulse **Habilitar contenido** (macros).
   Si Windows bloquea las macros de un archivo descargado: clic derecho al archivo → Propiedades → marcar **Desbloquear**.
2. En **PARÁMETROS** escriba su nombre, revise los márgenes de seguridad y cambie la contraseña de «Vaciar pedidos» (por defecto `despacho`).
3. Cargue los datos reales con **«Importar datos del software»** (ver abajo), o reemplace a mano los datos de
   **EJEMPLO** de `MAESTRA PRODUCTOS`, `UBICACIONES`, `BD CLIENTES` y `VEHÍCULOS`
   (**Reiniciar libro** en INICIO → «Sí» lo deja en blanco).
4. Use el menú verde de INICIO. En las pantallas se marca una fila con **doble clic en la columna A** (aparece una X);
   las celdas con borde verde se llenan a mano.

## Cargar los datos reales del software

1. En el software: **Despacho → Pedidos → «Datos para Excel con macros»**. Baja un archivo
   `datos_despacho_locales_….xlsx` (o `_nacionales_`) con la maestra de productos, las ubicaciones de bodega,
   los clientes, los vehículos, los pedidos SAP, el corte, la programación y los Formatos A (también los eliminados).
   Cada usuario baja los de su tipo de despacho; un Administrador ve los dos botones y elige.
2. En el libro: **INICIO → «Importar datos del software»** y elija ese archivo.
   - El libro comprueba que el archivo sea de su mismo tipo (Nacionales o Locales) antes de tocar nada.
   - Reemplaza las hojas de datos y los datos de EJEMPLO; en VEHÍCULOS mantiene las fórmulas de margen y carga útil.
   - Se puede repetir cuando se quiera: cada importación deja el libro igual a como está el software en ese momento.
3. Revise en **PARÁMETROS** los márgenes de seguridad por tipo de vehículo (los del software son Turbo 600,
   Sencillo 600 y 3.000 kg para el resto, que son los que trae el libro).

Lo que se haga después en el libro (programar, crear Formatos A, despachar) queda solo en el libro: no vuelve al
software.

## Flujo del día (igual que en la aplicación)

1. **Pedidos** — «Importar Excel SAP» (primera hoja, encabezados en la fila 1, las 21 columnas de SAP en su orden) o pegar en
   `BD PEDIDOS SAP`. Los pedidos se ven como tarjetas (botón + del margen para el detalle), separados en *Pendientes de programar*
   y *Ya programados*. Al marcar, se muestra el peso y el vehículo recomendado. «Anexar seleccionados a Corte».
2. **Corte** — líneas del día con cajas (cantidad ÷ unidades por caja) y peso (cajas × peso bruto de la caja). SKU sin maestra = peso incompleto.
3. **Facturación** — las 34 columnas de la hoja «Facturacion» (corte, calculado, vehículo, estibas y ubicación).
4. **Programación** — panel *Modificar medio de transporte* (tipo, placa / N.º de vehículo, cantidad de vehículos, consecutivo,
   observación y, en Nacionales, zona de destino, día proyectado y cita) con aviso de capacidad
   (carga útil = capacidad − margen de seguridad). «Dividir pedido» parte un pedido que no cabe en envíos A, B, C…
   *Armando una ruta*: escriba 1, 2, 3… en la columna N.º y pulse «Aplicar ruta».
5. **Picking** — listado por vehículo en orden de cargue y **Formato P** (hoja para imprimir / PDF).
   **Comercializados** — los productos de ubicaciones con nombre (ZMEZANINE, ZMEZANINE 2…) de los pedidos del corte, por
   placa y en orden de cargue, con cajas, unidades por caja, unidades y totales por placa; filtros de placa (C6) y
   ubicación (F6), carta horizontal ajustada al ancho, PDF y Exportar Excel.
6. **Formato A** — se crea por placa programada y congela pedidos y productos; «Ver / Imprimir» arma la hoja NG-F-LOG-011
   (`HOJA FORMATO A`). Editar cambia solo fecha de programación y observaciones; Eliminar es lógico.
7. *(Locales)* **Consolidado Comercial** y **Documentos de Ruta**: Rutero, Planilla de entregas, Informe de despacho,
   Prioridades para cargue y Trazabilidad.
8. **Pendientes** — «Despachar vehículo» exige el Formato A de todos sus pedidos; saca los pedidos del Corte y la Programación.
9. **Historial** — todos los Formatos A (también eliminados); «Rehacer flujo» los devuelve al Corte y a la Programación.

### Libros con datos reales

`python3 generador/construir_libros.py --datos datos.json` escribe filas reales en lugar de las de EJEMPLO
en `MAESTRA PRODUCTOS`, `UBICACIONES`, `BD CLIENTES`, `BD PEDIDOS SAP`, `BD CORTE`, `BD PROGRAMACIÓN` y
`VEHÍCULOS`. En `UBICACIONES`, un pasillo con nombre (por ejemplo `ZMEZANINE` para los comercializados) se muestra tal cual
en los formatos; un pasillo numérico, como `PASILLO 10`. El JSON trae, por tipo
(`Locales` / `Nacionales`), una lista de filas por hoja con las mismas columnas de la hoja. Esos libros llevan
datos de clientes: no se suben al repositorio.

### Impresión (igual al Excel de despacho de la bodega)

| Documento | Diseño e impresión |
|---|---|
| `HOJA FORMATO A` (auditor) | Clientes del consecutivo mayor al menor (6, 5, 4 … 1). Plantilla fija copiada del FORMATO A: banner, datos del cargue, clientes desde la fila 23, productos con su total por cliente, personal, verificación higiénico-sanitaria y observaciones. Carta horizontal (fijada desde la macro aunque la impresora esté en A4), ajustada al ancho de la hoja y centrada, márgenes de 0,25", encabezado de productos repetido en cada hoja. Si un Formato A no cabe, la hoja inserta filas con el mismo formato. |
| `FORMATO P` (picking) | Columna PLACA 30 % más angosta que el original; en Nacionales, PLACA y TEXTO más angostas y CLIENTE más ancha, con la fila que crece en alto para que el nombre salga completo; marco verde oscuro, carta horizontal (fijada desde la macro aunque la impresora esté en A4) ajustada al ancho de la hoja, encabezado de la tabla repetido. |
| Documentos de ruta | Rutero, Seguimiento de entregas e Informe de pedidos con su banner y los anchos de columna de las hojas RUTERO, PLANILLAS e INFORME; Prioridades para cargue local como la hoja PRIORIDADES (una página, centrada). |

Cada acción queda en la **BITÁCORA**.

### Velocidad

- Las maestras grandes (`MAESTRA PRODUCTOS`, `BD CLIENTES`, `UBICACIONES`) quedan en memoria y solo se vuelven a leer
  cuando se editan a mano, se importan, se guarda o elimina un cliente, cambian de cantidad de filas o se pulsa
  «Actualizar». Si se cambian por otro medio (otra macro, por ejemplo), «Actualizar» las vuelve a leer.
- La configuración de impresión se manda a la impresora de una sola vez (`PrintCommunication`, Excel 2010 o posterior)
  y no se repite si no cambió en la sesión; los saltos de página se ocultan antes de rehacer una hoja.
- Si sigue lento al generar el Formato P, el Formato A o los documentos de ruta, revise que la impresora
  predeterminada esté conectada: Excel la consulta para la configuración de página. Use la vista **Normal**:
  la vista *Diseño de página* hace lento cualquier cambio de la hoja.

## Hojas de datos

`BD PEDIDOS SAP`, `BD CORTE`, `BD PROGRAMACIÓN`, `BD FORMATO A`, `BD FA DETALLE`, `BD FA PRODUCTOS`, `MAESTRA PRODUCTOS`,
`UBICACIONES`, `BD CLIENTES`, `BITÁCORA`, `PARÁMETROS` y `LISTAS` (oculta, alimenta los desplegables). Tienen las mismas
columnas que las tablas `despacho_*` de la base de datos, así que se pueden llenar con exportaciones de la aplicación.

## Para regenerar los libros

```bash
cd excel_despacho/generador
python3 construir_libros.py
```

- `construir_libros.py` arma las hojas y el diseño con XlsxWriter y empaqueta los módulos de `../vba/*.bas`.
- `vba_project.py` genera el `vbaProject.bin` (formatos MS-CFB / MS-OVBA) sin necesitar Excel.
- `construir_libros.py --con-pruebas` agrega `modPruebas` y `probar_en_libreoffice.py` corre el flujo completo
  en LibreOffice: `python3 probar_en_libreoffice.py Despacho_Locales.xlsm VBAProject.modPruebas.PruebaFlujo --celdas "PARÁMETROS!F1:F2"`.

Si alguna vez Excel no abriera las macros, los mismos módulos están en `vba/` para importarlos a mano
(Alt+F11 → Archivo → Importar archivo…).
