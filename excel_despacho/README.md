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
3. Reemplace los datos de **EJEMPLO** de `MAESTRA PRODUCTOS`, `UBICACIONES`, `BD CLIENTES` y `VEHÍCULOS` por los reales
   (o use **Reiniciar libro** en INICIO → «Sí» para dejarlo en blanco).
4. Use el menú verde de INICIO. En las pantallas se marca una fila con **doble clic en la columna A** (aparece una X);
   las celdas con borde verde se llenan a mano.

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
6. **Formato A** — se crea por placa programada y congela pedidos y productos; «Ver / Imprimir» arma la hoja NG-F-LOG-011
   (`HOJA FORMATO A`). Editar cambia solo fecha de programación y observaciones; Eliminar es lógico.
7. *(Locales)* **Consolidado Comercial** y **Documentos de Ruta**: Rutero, Planilla de entregas, Informe de despacho,
   Prioridades para cargue y Trazabilidad.
8. **Pendientes** — «Despachar vehículo» exige el Formato A de todos sus pedidos; saca los pedidos del Corte y la Programación.
9. **Historial** — todos los Formatos A (también eliminados); «Rehacer flujo» los devuelve al Corte y a la Programación.

Cada acción queda en la **BITÁCORA**.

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
