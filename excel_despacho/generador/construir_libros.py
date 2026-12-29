"""Construye Despacho_Nacionales.xlsm y Despacho_Locales.xlsm.

Cada libro replica el módulo de Despacho de la aplicación (modules/despacho): las mismas pantallas,
columnas, colores y reglas. Las hojas y el diseño se arman acá con XlsxWriter; la lógica va en los
módulos VBA de ../vba, que se empaquetan con vba_project.py en el vbaProject.bin del libro.

    python3 construir_libros.py [--salida DIR] [--con-pruebas]

--con-pruebas agrega el módulo modPruebas (flujo completo automático) para probar en LibreOffice.
"""
import argparse
import datetime as dt
import io
import os
import sys

import xlsxwriter
from PIL import Image

AQUI = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, AQUI)
import vba_project  # noqa: E402

RAIZ = os.path.abspath(os.path.join(AQUI, "..", ".."))
VBA_DIR = os.path.join(AQUI, "..", "vba")
IMG = os.path.join(RAIZ, "assets", "img")

VERDE, VERDE_OSC, VERDE_CLARO = "#2E7D32", "#1B5E20", "#EAF6EC"
GRIS_TXT = "#6B7280"
AZUL = "#1565C0"

MODULOS_STD = ["modConfig", "modUtil", "modModelo", "modPedidos", "modCorteFact", "modProgramacion",
               "modDespacho", "modFormatoA", "modInicio", "modImportar"]


# ------------------------------------------------------------------------------------------------
#  Imágenes (se reducen para que el libro no pese de más)
# ------------------------------------------------------------------------------------------------
def imagen(nombre, ancho_max=None):
    ruta = os.path.join(IMG, nombre)
    im = Image.open(ruta)
    if ancho_max and im.width > ancho_max:
        im = im.resize((ancho_max, round(im.height * ancho_max / im.width)), Image.LANCZOS)
    buf = io.BytesIO()
    if nombre.lower().endswith(".jpg"):
        im.convert("RGB").save(buf, "JPEG", quality=82)
    else:
        im.save(buf, "PNG", optimize=True)
    buf.seek(0)
    return buf, im.width, im.height


# ------------------------------------------------------------------------------------------------
class Libro:
    def __init__(self, tipo, ruta, con_pruebas=False):
        self.tipo = tipo
        self.nac = tipo == "Nacionales"
        self.con_pruebas = con_pruebas
        self.wb = xlsxwriter.Workbook(ruta, {"default_format_properties": {"font_name": "Arial", "font_size": 10}})
        self.wb.set_vba_name("ThisWorkbook")
        self.wb.set_properties({"title": "Despacho %s" % tipo, "subject": "Bodega Nutrium - Despacho %s" % tipo,
                                "company": "Nutrium", "comments": "Generado desde el módulo de Despacho de proyecto1"})
        self.hojas = []          # (nombre, codename, tiene_eventos)
        self.f = {}
        self._formatos()

    # ---- formatos -------------------------------------------------------------------------
    def _formatos(self):
        F = self.wb.add_format
        self.f["titulo"] = F({"bold": True, "font_size": 16, "font_color": "#FFFFFF", "bg_color": VERDE, "valign": "vcenter", "indent": 1})
        self.f["subtitulo"] = F({"italic": True, "font_color": GRIS_TXT, "font_size": 9, "indent": 1})
        self.f["enc"] = F({"bold": True, "font_color": "#FFFFFF", "bg_color": VERDE, "align": "center", "valign": "vcenter",
                           "text_wrap": True, "border": 1, "border_color": VERDE_OSC})
        self.f["bloque"] = F({"bold": True, "font_color": VERDE_OSC, "bg_color": "#C5E0B4", "align": "center", "valign": "vcenter",
                              "border": 1, "border_color": "#A9D08E"})
        self.f["etq"] = F({"bold": True, "font_color": "#374151", "font_size": 9, "align": "right", "valign": "vcenter", "text_wrap": True})
        self.f["etq_izq"] = F({"bold": True, "font_color": "#374151", "font_size": 9, "valign": "vcenter"})
        self.f["input"] = F({"bg_color": "#FFFFFF", "border": 1, "border_color": VERDE, "valign": "vcenter"})
        self.f["input_fecha"] = F({"bg_color": "#FFFFFF", "border": 1, "border_color": VERDE, "valign": "vcenter", "num_format": "dd/mm/yyyy"})
        self.f["panel"] = F({"bg_color": "#F6FBF6"})
        self.f["panel_tit"] = F({"bold": True, "font_color": "#FFFFFF", "bg_color": AZUL, "valign": "vcenter", "indent": 1})
        self.f["nota"] = F({"italic": True, "font_color": GRIS_TXT, "font_size": 9, "text_wrap": True, "valign": "top"})
        self.f["ruta"] = F({"bold": True, "font_color": "#8A5A00", "bg_color": "#FDEBC8", "valign": "vcenter", "indent": 1})
        self.f["ruta_wrap"] = F({"bold": True, "font_color": "#8A5A00", "bg_color": "#FDEBC8", "valign": "vcenter",
                                 "indent": 1, "text_wrap": True})
        self.f["dato"] = F({"border": 1, "border_color": "#E3E8EE"})
        self.f["dato_txt"] = F({"border": 1, "border_color": "#E3E8EE", "num_format": "@"})
        self.f["dato_num"] = F({"border": 1, "border_color": "#E3E8EE", "num_format": "#,##0.##"})
        self.f["dato_fecha"] = F({"border": 1, "border_color": "#E3E8EE", "num_format": "dd/mm/yyyy"})
        self.f["dato_fh"] = F({"border": 1, "border_color": "#E3E8EE", "num_format": "dd/mm/yyyy hh:mm"})
        self.f["calc"] = F({"border": 1, "border_color": "#E3E8EE", "bg_color": "#F6FBF6", "num_format": "#,##0", "font_color": VERDE_OSC})
        self.f["ejemplo"] = F({"italic": True, "font_color": "#8A5A00", "font_size": 9})
        self.f["menu_tit"] = F({"bold": True, "font_color": "#FFFFFF", "bg_color": VERDE_OSC, "align": "center", "valign": "vcenter", "font_size": 12})
        self.f["menu_fondo"] = F({"bg_color": VERDE})
        self.f["bienvenida"] = F({"bold": True, "font_size": 20, "font_color": VERDE_OSC})
        self.f["kpi_etq"] = F({"bold": True, "font_size": 9, "font_color": "#374151", "bg_color": "#EEF2F7", "align": "center",
                               "valign": "vcenter", "text_wrap": True, "border": 1, "border_color": "#D9DEE3"})
        self.f["kpi_val"] = F({"bold": True, "font_size": 20, "font_color": VERDE, "bg_color": "#FFFFFF", "align": "center",
                               "valign": "vcenter", "border": 1, "border_color": "#D9DEE3", "num_format": "#,##0"})
        self.f["kpi_val_kg"] = F({"bold": True, "font_size": 20, "font_color": VERDE, "bg_color": "#FFFFFF", "align": "center",
                                  "valign": "vcenter", "border": 1, "border_color": "#D9DEE3", "num_format": "#,##0\" kg\""})
        self.f["paso_n"] = F({"bold": True, "font_color": "#FFFFFF", "bg_color": VERDE, "align": "center", "valign": "vcenter", "font_size": 11})
        self.f["paso"] = F({"font_size": 10, "valign": "vcenter", "text_wrap": True, "border": 1, "border_color": "#E3E8EE"})
        self.f["leyenda"] = {}
        for k, (bg, fg) in {"total": ("#EEF2F7", "#374151"), "libre": ("#E0F2F1", "#0F766E"), "ocupado": ("#FCE7F3", "#BE185D"),
                            "defectuoso": ("#FEE2E2", "#C62828"), "disponible": ("#E8F5E9", "#2E7D32"),
                            "pend": ("#FDEBC8", "#8A5A00"), "prog": ("#C5E0B4", "#1B5E20"), "sin": (VERDE_CLARO, VERDE_OSC),
                            "atras": ("#FDECEA", "#C62828")}.items():
            self.f["leyenda"][k] = F({"bold": True, "bg_color": bg, "font_color": fg, "align": "center", "valign": "vcenter",
                                      "border": 1, "border_color": "#FFFFFF", "font_size": 9})

    # ---- hoja base ------------------------------------------------------------------------
    def hoja(self, nombre, codename, eventos=True, color=VERDE):
        ws = self.wb.add_worksheet(nombre)
        ws.set_vba_name(codename)
        ws.set_tab_color(color)
        self.hojas.append((nombre, codename, eventos))
        return ws

    def pantalla(self, nombre, codename, titulo, subtitulo, cols, fila_enc, botones, ult_col=None):
        """Hoja con el diseño de las pantallas de la aplicación.
        cols: lista de (encabezado, ancho). fila_enc: fila (1-based) del encabezado de la tabla."""
        ws = self.hoja(nombre, codename)
        ws.hide_gridlines(2)
        ws.set_zoom(90)
        n = len(cols) if ult_col is None else ult_col
        n = max(n, 9)
        for i, (_, ancho) in enumerate(cols):
            ws.set_column(i, i, ancho)
        ws.set_column(25, 25, None, None, {"hidden": True})       # Z = clave de fila (VBA)
        ws.set_row(0, 34)
        ws.merge_range(0, 0, 0, n - 1, titulo + "   ·   Despacho " + self.tipo, self.f["titulo"])
        logo, w, h = imagen("logonutrium.png")
        ws.insert_image(0, n - 1, "logo.png", {"image_data": logo, "x_scale": 0.15, "y_scale": 0.15, "x_offset": 2, "y_offset": 7,
                                               "object_position": 3})
        ws.write(1, 0, subtitulo, self.f["subtitulo"])
        ws.set_row(2, 24)
        ws.set_row(3, 30)
        self.botones(ws, 3, botones)
        if cols and cols[0][0] is not None and fila_enc:
            ws.set_row(fila_enc - 1, 32)
            for i, (enc, _) in enumerate(cols):
                ws.write(fila_enc - 1, i, enc, self.f["enc"])
            ws.freeze_panes(fila_enc, 0)
        return ws

    def botones(self, ws, fila, botones, col=0, x0=6):
        x = x0
        for cap, macro, ancho in botones:
            ws.insert_button(fila, col, {"macro": macro, "caption": cap, "width": ancho, "height": 28,
                                         "x_offset": x, "y_offset": 1})
            x += ancho + 6

    def filtro(self, ws, fila, etq_rango, etiqueta, in_rango, valor=None, validacion=None, fmt=None):
        f_in = fmt or self.f["input"]
        if ":" in etq_rango:
            ws.merge_range(etq_rango, etiqueta, self.f["etq"])
        else:
            ws.write(etq_rango, etiqueta, self.f["etq"])
        if ":" in in_rango:
            ws.merge_range(in_rango, valor if valor is not None else "", f_in)
            celda = in_rango.split(":")[0]
        else:
            ws.write(in_rango, valor if valor is not None else "", f_in)
            celda = in_rango
        if validacion:
            ws.data_validation(celda, validacion)
        ws.set_row(fila - 1, 22)

    @staticmethod
    def lista(fuente, error=False, mensaje=None):
        v = {"validate": "list", "source": fuente, "ignore_blank": True}
        if not error:
            v["show_error"] = False
        if mensaje:
            v["input_title"] = "Sugerencia"
            v["input_message"] = mensaje[:250]
        return v

    # ---- tabla de datos (encabezado en la fila 1) -----------------------------------------------
    def tabla_datos(self, nombre, codename, columnas, filas=(), formatos=None, nota=None):
        ws = self.hoja(nombre, codename, eventos=False, color="#6B7280")
        for i, (enc, ancho) in enumerate(columnas):
            ws.set_column(i, i, ancho, (formatos or {}).get(i))
            ws.write(0, i, enc, self.f["enc"])
        ws.set_row(0, 30)
        ws.freeze_panes(1, 0)
        ws.autofilter(0, 0, max(1, len(filas)), len(columnas) - 1)
        for r, fila in enumerate(filas, start=1):
            for c, v in enumerate(fila):
                if v is None or v == "":
                    continue
                fmt = (formatos or {}).get(c)
                if isinstance(v, (dt.date, dt.datetime)):
                    ws.write_datetime(r, c, v if isinstance(v, dt.datetime) else dt.datetime(v.year, v.month, v.day), fmt)
                elif isinstance(v, (int, float)):
                    ws.write_number(r, c, v, fmt)
                else:
                    ws.write_string(r, c, str(v), fmt)
        if nota:
            ws.write_comment(0, 0, nota, {"x_scale": 2.5, "y_scale": 2})
        return ws

    # =========================================================================================
    def construir(self):
        hoy = dt.date.today()
        self.inicio()
        self.pedidos()
        self.corte()
        self.facturacion()
        self.programacion()
        self.pendientes()
        self.picking()
        self.formato_p()
        self.formato_a()
        self.hoja_formato_a()
        self.historial()
        if not self.nac:
            self.consolidado()
            self.doc_ruta()
            self.clientes()
        self.vehiculos()
        self.datos(hoy)
        self.parametros()
        self.listas()
        self.vba()
        self.wb.close()

    # ---- INICIO (tablero con la barra lateral) -----------------------------------------------
    def inicio(self):
        ws = self.hoja("INICIO", "shInicio")
        ws.activate()
        ws.hide_gridlines(2)
        ws.set_column("A:A", 2)
        ws.set_column("B:B", 30, self.f["menu_fondo"])
        ws.set_column("C:C", 3)
        ws.set_column("D:D", 19)
        ws.set_column("E:K", 15)
        ws.set_column("L:L", 3)
        for r in range(0, 60):
            ws.set_row(r, 21)
        ws.write("B1", "", self.f["menu_fondo"])
        ws.set_row(1, 40)
        ws.write("B2", "NUTRIUM", self.f["menu_tit"])
        ws.write("B3", "Despacho " + self.tipo, self.f["menu_tit"])
        logo, w, h = imagen("logonutrium.png")
        ws.insert_image("B4", "logo.png", {"image_data": logo, "x_scale": 0.42, "y_scale": 0.42, "x_offset": 62, "y_offset": 4})
        menu = [("Pedidos", "IrPedidos"), ("Corte", "IrCorte"), ("Facturación", "IrFacturacion"),
                ("Programación", "IrProgramacion"), ("Pedidos Pendientes", "IrPendientes"), ("Picking", "IrPicking"),
                ("Formato A", "IrFormatoA")]
        if not self.nac:
            menu += [("Consolidado Comercial", "IrConsolidado"), ("Documentos de Ruta", "IrDocRuta")]
        menu += [("Historial de Pedidos", "IrHistorial")]
        if not self.nac:
            menu += [("Clientes", "IrClientes")]
        menu += [("Vehículos", "IrVehiculos"), ("Maestra de productos", "IrMaestra"), ("Ubicaciones (estibas)", "IrUbicaciones"),
                 ("Base de clientes", "IrBdClientes"), ("Pedidos SAP (datos)", "IrBdPedidos"), ("Parámetros", "IrParametros"),
                 ("Bitácora", "IrBitacora")]
        y = 0
        for cap, macro in menu:
            ws.insert_button("B9", {"macro": macro, "caption": cap, "width": 196, "height": 26, "x_offset": 8, "y_offset": y})
            y += 30
        ws.insert_button("B9", {"macro": "ImportarDatosSoftware", "caption": "Importar datos del software", "width": 196,
                                "height": 30, "x_offset": 8, "y_offset": y + 16})
        ws.insert_button("B9", {"macro": "ReiniciarLibro", "caption": "Reiniciar libro", "width": 196, "height": 26,
                                "x_offset": 8, "y_offset": y + 56})

        ws.merge_range("D2:K2", "Bienvenido Despacho: Usuario Despacho", self.f["bienvenida"])
        ws.merge_range("D3:K3", "Bodega Nutrium · Despacho %s · réplica en Excel del módulo de Despacho de la aplicación" % self.tipo,
                       self.f["subtitulo"])
        marca, w, h = imagen("nutrium_wordmark.png")
        ws.insert_image("D5", "wordmark.png", {"image_data": marca, "x_scale": 0.62, "y_scale": 0.62})
        foto, w, h = imagen("bodega_racks.jpg", 900)
        ws.insert_image("H4", "bodega.jpg", {"image_data": foto, "x_scale": 0.52, "y_scale": 0.52, "x_offset": 10})
        ws.merge_range("D9:G13", ("Este libro hace lo mismo que la pantalla de Despacho %s: importar los pedidos de SAP, armar el "
                                  "Corte, programar vehículos y rutas, alistar (Picking y Formato P), registrar el Formato A, "
                                  "despachar y consultar el Historial.%s" % (
                                      self.tipo, "" if self.nac else " Incluye Consolidado Comercial, Documentos de Ruta y Clientes.")),
                       self.f["nota"])
        ws.merge_range("D16:K16", "Para cargar los datos reales: en el software, Despacho -> Pedidos -> «Datos para Excel con "
                       "macros»; aquí, «Importar datos del software» (menú de la izquierda).", self.f["ruta_wrap"])
        ws.set_row(15, 30)
        ws.merge_range("D14:G15", ("Use el menú verde de la izquierda. En las pantallas marque filas con doble clic en la columna A "
                                   "(aparece una X). Las celdas con borde verde se llenan a mano."), self.f["nota"])
        # Indicadores (los llena VBA)
        kpis = [("D18:E18", "D19:E19", "Pedidos SAP"), ("F18:G18", "F19:G19", "En corte"), ("H18:I18", "H19:I19", "Programados"),
                ("J18:K18", "J19:K19", "Sin programar"),
                ("D22:E22", "D23:E23", "Formatos A vigentes"), ("F22:G22", "F23:G23", "Vehículos disponibles"),
                ("H22:I22", "H23:I23", "Peso en corte"), ("J22:K22", "J23:K23", "Pedidos de días anteriores")]
        for etq, val, texto in kpis:
            ws.merge_range(etq, texto, self.f["kpi_etq"])
            ws.merge_range(val, 0, self.f["kpi_val_kg"] if texto == "Peso en corte" else self.f["kpi_val"])
        ws.set_row(18, 36)
        ws.set_row(22, 36)
        ws.write("D25", "Actualizado: (abra el libro con macros habilitadas)", self.f["subtitulo"])
        # Flujo del día
        ws.merge_range("D27:K27", "FLUJO DE TRABAJO DEL DÍA", self.f["enc"])
        pasos = [("PEDIDOS", "Importe el Excel de SAP (o péguelo en «BD PEDIDOS SAP»), revise y anexe al Corte los pedidos del día."),
                 ("CORTE", "Revise peso y cajas de cada línea. Los SKU sin maestra no suman peso: complete MAESTRA PRODUCTOS."),
                 ("PROGRAMACIÓN", "Asigne vehículo a cada pedido (panel de transporte) o arme rutas con N.º de entrega. "
                                  "Si no cabe, use «Dividir pedido»."),
                 ("PICKING", "Saque el listado por vehículo y genere el Formato P para alistar."),
                 ("FORMATO A", "Registre el Formato A de cada placa (se congela lo cargado) e imprímalo."),
                 ("PENDIENTES", "Despache el vehículo: exige Formato A. Los pedidos salen del Corte y quedan en el Historial."),
                 ("HISTORIAL", "Consulte despachos anteriores; «Rehacer flujo» recupera un Formato A eliminado.")]
        if not self.nac:
            pasos.insert(5, ("DOC. DE RUTA", "Imprima Rutero, Planilla de entregas, Informe, Prioridades y Trazabilidad; "
                                             "revise el Consolidado Comercial."))
        for i, (paso, texto) in enumerate(pasos):
            r = 27 + i
            ws.write(r, 3, "%d. %s" % (i + 1, paso), self.f["paso_n"])
            ws.merge_range(r, 4, r, 10, texto, self.f["paso"])
            ws.set_row(r, 30)
        r = 28 + len(pasos) + 1
        ws.merge_range(r, 3, r, 10, "LEYENDA DE COLORES (los mismos de la aplicación)", self.f["enc"])
        ley = [("pend", "Pendientes de programar"), ("prog", "Ya programados / totales"), ("sin", "Pedido sin vehículo"),
               ("atras", "Atrasado (día anterior)"), ("defectuoso", "Falta dato / bloqueo"), ("disponible", "Disponible / OK"),
               ("libre", "Indicador"), ("ocupado", "En corte / parte de pedido")]
        for i, (k, texto) in enumerate(ley):
            c = 3 + (i % 4) * 2
            ws.merge_range(r + 1 + i // 4, c, r + 1 + i // 4, c + 1, texto, self.f["leyenda"][k])
        ws.set_row(r + 1, 24)
        ws.set_row(r + 2, 24)

    # ---- PEDIDOS -------------------------------------------------------------------------------
    def pedidos(self):
        cols = [("Sel", 5), ("Pedido", 13), ("Cliente", 38), ("Zona", 18),
                ("Municipio" if self.nac else "Barrio", 16), ("Estado SAP", 12), ("Situación", 19), ("Fecha", 11),
                ("Productos", 13), ("Valor", 14), ("Peso (kg)", 11), ("Cajas", 9),
                ("Día proyectado", 20), ("Cita", 12)]
        bot = [("Actualizar", "ActualizarPantalla", 80), ("Importar Excel SAP", "ImportarPedidosSap", 120),
               ("Exportar Excel", "ExportarPedidosExcel", 100), ("Anexar seleccionados a Corte", "AnexarSeleccionadosACorte", 180),
               ("Seleccionar todo", "PedidosSeleccionarTodo", 105), ("Quitar selección", "PedidosQuitarSeleccion", 105),
               ("Expandir", "PedidosExpandir", 70), ("Contraer", "PedidosContraer", 70),
               ("Vaciar pedidos", "VaciarPedidos", 100), ("Ir a Corte", "IrCorte", 75), ("Inicio", "IrInicio", 60)]
        ws = self.pantalla("PEDIDOS", "shPedidos", "PEDIDOS", "Pedidos importados de SAP agrupados por documento comercial. "
                           "Doble clic en la columna A para marcar; botones + / - del margen izquierdo para ver el detalle.",
                           cols, 8, bot)
        self.filtro(ws, 6, "B6", "Buscar:", "C6", validacion=None)
        self.filtro(ws, 6, "E6", "Mostrar:", "F6:G6", "Todos",
                    self.lista(["Todos", "Pendientes de programar", "Ya programados", "En corte", "Sin corte", "Despachados"], True))

    # ---- CORTE ---------------------------------------------------------------------------------
    def corte(self):
        cols = [("Pedido", 13), ("Parte", 7), ("Fecha Doc.", 11), ("Cliente", 34), ("Material", 12), ("Descripción", 38),
                ("Ubicación", 13), ("Cantidad", 10), ("Cajas", 9), ("Peso (kg)", 11), ("Valor", 14), ("Asesor", 22)]
        bot = [("Actualizar", "ActualizarPantalla", 80), ("Ir a Pedidos", "IrPedidos", 90), ("Ir a Programación", "IrProgramacion", 115),
               ("Exportar Excel", "ExportarCorte", 100), ("Inicio", "IrInicio", 60)]
        ws = self.pantalla("CORTE", "shCorte", "CORTE", "Líneas que se van a despachar hoy: cajas = cantidad ÷ unidades por caja; "
                           "peso = cajas × peso bruto de la caja (MAESTRA PRODUCTOS).", cols, 8, bot)
        self.filtro(ws, 6, "A6:B6", "Buscar:", "C6:D6")

    # ---- FACTURACIÓN ---------------------------------------------------------------------------
    def facturacion(self):
        enc = ["Fecha Documento", "Fecha Liberación", "Documento Comercial", "Solicitante", "Nombre 1", "Material", "Denominación",
               "Cantidad", "Venta", "Vendedor", "Lote", "Peso Producto", "C/U P", "Total/Caja", "Total/Peso", "Zona", "Municipio",
               "Barrio", "Razón Social", "Placa", "Secuencia", "Observaciones", "Pasillo", "Fecha de Vencimiento", "Vencimiento",
               "Unidades por Caja", "Cantidad Cajas", "Cajas × Estiba", "Estibas × Caja", "Estibas Completas", "Saldos", "Estibas",
               "Ubicación", "Posición"]
        anchos = {2: 14, 4: 26, 6: 32, 9: 20, 15: 14, 16: 14, 17: 14, 18: 26, 21: 20}
        cols = [(e, anchos.get(i, 11)) for i, e in enumerate(enc)]
        bot = [("Actualizar", "ActualizarPantalla", 80), ("Exportar a Excel", "ExportarFacturacion", 110), ("Inicio", "IrInicio", 60)]
        ws = self.pantalla("FACTURACIÓN", "shFacturacion", "FACTURACIÓN", "Una fila por línea de producto del corte, con todas las "
                           "columnas calculadas de la hoja «Facturacion».", cols, 9, bot)
        for (a, b, t) in [(0, 10, "Del corte"), (11, 18, "Calculado"), (19, 21, "Vehículo"), (22, 33, "Estibas y ubicación")]:
            ws.merge_range(7, a, 7, b, t, self.f["bloque"])
        ws.freeze_panes(9, 3)
        self.filtro(ws, 6, "A6:B6", "Buscar:", "C6:D6")
        self.filtro(ws, 6, "E6", "Placa:", "F6:G6", "(Todas)", self.lista("=LISTA_PLACAS_PROG"))

    # ---- PROGRAMACIÓN --------------------------------------------------------------------------
    def programacion(self):
        if self.nac:
            cols = [("Sel", 5), ("N.º", 6), ("Pedido", 13), ("Parte", 6), ("Cliente", 32), ("Zona", 16), ("Municipio", 16),
                    ("Peso (kg)", 11), ("Cajas", 9), ("Valor", 13), ("Tipo vehículo", 13), ("N.º vehículo", 12), ("Consecutivo", 11),
                    ("Zona destino", 14), ("Día proyectado", 22), ("Cita", 12), ("Observación", 26)]
        else:
            cols = [("Sel", 5), ("N.º", 6), ("Pedido", 13), ("Parte", 6), ("Cliente", 32), ("Zona", 16), ("Barrio", 16),
                    ("Peso (kg)", 11), ("Cajas", 9), ("Valor", 13), ("Tipo vehículo", 13), ("Placa", 12), ("Consecutivo", 11),
                    ("Observación", 30)]
        bot = [("Actualizar", "ActualizarPantalla", 80), ("Guardar transporte", "GuardarTransporte", 125),
               ("Dividir pedido", "DividirPedido", 100), ("Aplicar ruta", "AplicarRuta", 90), ("Limpiar N.º", "LimpiarRuta", 80),
               ("Quitar vehículo", "QuitarVehiculo", 105), ("Seleccionar todo", "ProgSeleccionarTodo", 105),
               ("Quitar selección", "ProgQuitarSeleccion", 105), ("Limpiar panel", "LimpiarPanelTransporte", 90),
               ("Vehículos", "IrVehiculos", 75), ("Inicio", "IrInicio", 60)]
        n = len(cols)
        ws = self.pantalla("PROGRAMACIÓN", "shProgramacion", "PROGRAMACIÓN", "Asigne el medio de transporte a los pedidos del corte. "
                           "Marque pedidos con doble clic en A (doble clic en la fila de un vehículo marca todos sus pedidos).",
                           cols, 14, bot)
        for r in range(5, 11):
            for c in range(2, n):
                ws.write_blank(r, c, None, self.f["panel"])
        ws.merge_range(5, 2, 5, n - 1, "MODIFICAR MEDIO DE TRANSPORTE  —  se aplica a los pedidos marcados con X", self.f["panel_tit"])
        ws.set_row(5, 22)
        self.filtro(ws, 7, "C7", "Tipo de vehículo", "D7:E7", "", self.lista("=LISTA_TIPOS", mensaje="Tipos de la hoja VEHÍCULOS"))
        if self.nac:
            self.filtro(ws, 7, "F7", "N.º de vehículo", "G7", "", None)
        else:
            self.filtro(ws, 7, "F7", "Placa", "G7", "", self.lista("=LISTA_PLACAS", mensaje="Placas activas de la flota"))
        self.filtro(ws, 7, "H7:I7", "Cantidad de vehículos", "J7", 1,
                    {"validate": "integer", "criteria": "between", "minimum": 1, "maximum": 20,
                     "error_message": "Entre 1 y 20 vehículos."})
        self.filtro(ws, 8, "C8", "Consecutivo", "D8:E8", "")
        self.filtro(ws, 8, "F8", "Observación", "G8:J8", "")
        if self.nac:
            self.filtro(ws, 9, "C9", "Zona de destino", "D9:E9", "", self.lista("=LISTA_ZONAS", mensaje="Zonas ya usadas; puede escribir otra."))
            self.filtro(ws, 9, "F9", "Día proyectado", "G9:H9", "", self.lista("=LISTA_DIAS", mensaje="Próximos 10 días; puede escribir otro."))
            self.filtro(ws, 9, "I9", "Cita", "J9", "", self.lista("=LISTA_CITAS", mensaje="Citas ya usadas; puede escribir otra."))
        else:
            ws.merge_range(8, 2, 8, n - 1, "En Locales la flota tiene placa fija: al elegir la placa se completa el tipo.", self.f["nota"])
        ws.merge_range(9, 2, 9, n - 1, "Marque con X los pedidos para ver si entran en el vehículo.", self.f["etq_izq"])
        ws.set_row(9, 24)
        ws.merge_range(10, 2, 10, n - 1, "ARMANDO UNA RUTA:  escriba 1, 2, 3… en la columna N.º en el orden de entrega, elija el "
                       "vehículo en el panel y pulse «Aplicar ruta» (asigna vehículo y consecutivo 1..N).", self.f["ruta"])
        ws.set_row(10, 24)

    # ---- PENDIENTES ----------------------------------------------------------------------------
    def pendientes(self):
        cols = [("Sel", 5), ("Vehículo", 26), ("Consecutivo", 11), ("Pedido", 13), ("Parte", 6), ("Cliente", 34), ("Zona", 16),
                ("Fecha liberación", 13), ("Peso (kg)", 11), ("Cajas", 9), ("Formato A", 14), ("Estado", 11)]
        bot = [("Actualizar", "ActualizarPantalla", 80), ("Despachar vehículo", "DespacharVehiculo", 130),
               ("Ir a Formato A", "IrFormatoA", 100), ("Ir a Picking", "IrPicking", 90), ("Historial", "IrHistorial", 75),
               ("Inicio", "IrInicio", 60)]
        self.pantalla("PENDIENTES", "shPendientes", "PEDIDOS PENDIENTES", "Pedidos del corte agrupados por vehículo. Marque con X la "
                      "fila del vehículo y pulse «Despachar vehículo».", cols, 8, bot)

    # ---- PICKING -------------------------------------------------------------------------------
    def picking(self):
        if self.nac:
            cols = [("Orden De Vehículo", 10), ("Placa", 30), ("Secuencia", 10), ("Posición", 12), ("Lote", 8), ("Material", 12),
                    ("Denominación", 36), ("Ubicación", 12), ("Razón Social", 30), ("Estibas Completas", 11), ("Saldos", 9),
                    ("Cantidad", 10)]
        else:
            cols = [("Placa", 12), ("Secuencia", 10), ("M. Pago", 9), ("Material", 12), ("Denominación", 36), ("Ubicación", 12),
                    ("Razón Social", 30), ("Estibas Completas", 11), ("Saldos", 9), ("Cantidad", 10)]
        bot = [("Actualizar", "ActualizarPantalla", 80), ("Generar Formato P", "GenerarFormatoP", 125),
               ("Formato P en PDF", "FormatoPPdf", 115), ("Ver Formato P", "IrFormatoP", 95), ("Inicio", "IrInicio", 60)]
        ws = self.pantalla("PICKING", "shPicking", "PICKING", "Listado de alistamiento por vehículo, en orden de cargue "
                           "(consecutivo descendente). Estibas completas = estibas enteras × cajas por estiba; saldos = el resto.",
                           cols, 8, bot)
        self.filtro(ws, 6, "A6:B6", "Vehículo:", "C6:D6", "(Todos)", self.lista("=LISTA_PLACAS_PROG_T", True))

    # ---- FORMATO P (hoja para imprimir) --------------------------------------------------------
    def formato_p(self):
        ws = self.hoja("FORMATO P", "shFormatoP", eventos=False, color="#A9D08E")
        anchos = [1.5546875, 3.33203125, 26.6640625, 158.109375, 26.6640625, 22, 53.44140625, 135.33203125, 47.33203125,
                  45.33203125, 46.109375, 30.5546875, 34.88671875, 31.109375]
        for i, a in enumerate(anchos):
            ws.set_column(i, i, a)
        ws.set_default_row(25.05)
        ws.set_row(0, 8.3)
        for r in range(1, 8):
            ws.set_row(r, 49.95)
        ws.set_zoom(25)
        ws.hide_gridlines(2)
        ban, w, h = imagen("despacho_banner.png")
        ws.insert_image("C3", "banner.png", {"image_data": ban, "x_offset": 32, "y_offset": 64, "x_scale": 4715 / w, "y_scale": 256 / h})
        marca, w, h = imagen("nutrium_wordmark.png")
        ws.insert_image("I4", "wordmark.png", {"image_data": marca, "x_offset": 408, "y_offset": 59, "x_scale": 122 / h, "y_scale": 122 / h})
        cod, w, h = imagen("despacho_codigo_version.png")
        ws.insert_image("C5", "codigo.png", {"image_data": cod, "x_offset": 160, "y_offset": 20})
        F = self.wb.add_format
        rot = lambda t, wrap=False: F({"bold": True, "font_size": t, "bg_color": "#B4E5A2", "align": "center", "valign": "vcenter",
                                       "border": 1, "text_wrap": wrap})
        val = lambda t, b=True: F({"bold": b, "font_size": t, "align": "center", "valign": "vcenter", "border": 1, "text_wrap": True})
        for r in range(8, 16):
            ws.set_row(r, 49.95)
        ws.merge_range("C9:D11", "PROCESO", rot(48))
        ws.merge_range("E9:G11", "PICKING", val(48))
        ws.merge_range("J9:L11", "FECHA DE PROGRAMACION", rot(48, True))
        ws.merge_range("M9:N11", "", val(48))
        for i, etq in enumerate(["FECHA DE PICKING", "ALISTADOR RESPONSABLE 1", "ALISTADOR RESPONSABLE 2"]):
            r = 12 + i
            ws.merge_range(r, 2, r, 6, etq, rot(30))
            ws.write(r, 7, "", val(30, False))
            if i < 2:
                ws.write(r, 8, ["HORA DE INICIO", "HORA FINAL"][i], F({"bold": True, "font_size": 30, "bg_color": "#B4E5A2",
                                                                       "valign": "vcenter", "border": 1}))
            else:
                ws.write(r, 8, "", F({"border": 1}))
            ws.merge_range(r, 9, r, 11, "", val(30))
        ws.merge_range("M13:M15", "PASILLO", val(40))
        ws.merge_range("N13:N15", "(Todas)", val(40))
        ws.set_row(16, 99.55)
        enc = ["CODIGO VEHICULO", "PLACA", "CLIENTE", "SKU", "CLIENTE " if self.nac else "EAN ", "TEXTO", "LOTE",
               "FECHA DE VENCIMIENTO", "UBICACIÓN", "CAJAS X ESTIBAS", "CAJAS SALDOS", "UND X FACTURAR"]
        for i, t in enumerate(enc):
            ws.write(16, 2 + i, t, rot(20 if i == 0 else 22, True))
        ws.write("D18", "Genere el formato desde PICKING (elija el vehículo y pulse «Generar Formato P»).",
                 F({"italic": True, "font_size": 20, "font_color": GRIS_TXT}))
        ws.set_landscape()
        ws.fit_to_pages(1, 0)
        ws.print_area("B1:N60")

    # ---- FORMATO A -----------------------------------------------------------------------------
    def formato_a(self):
        cols = [("Sel", 5), ("N.º", 7), ("Placa", 26), ("Número Clientes", 14), ("N° de Factura", 14), ("Nombre del Cliente", 34),
                ("Pedidos", 9), ("Peso", 11), ("Cajas", 9), ("Registrado", 16), ("Observaciones", 30)]
        bot = [("Actualizar", "ActualizarPantalla", 80), ("Crear Formato A", "CrearFormatoA", 110),
               ("Ver / Imprimir", "VerFormatoA", 95), ("PDF", "PdfFormatoA", 50), ("Editar seleccionado", "EditarFormatoA", 125),
               ("Guardar cambios", "GuardarCambiosFormatoA", 110), ("Eliminar", "EliminarFormatoA", 70),
               ("Limpiar panel", "LimpiarPanelFA", 90), ("Pendientes", "IrPendientes", 80), ("Inicio", "IrInicio", 60)]
        ws = self.pantalla("FORMATO A", "shFormatoA", "FORMATO A", "Registro de preparación de cargue y despacho (NG-F-LOG-011). "
                           "Se congela con los pedidos programados de la placa en el momento de crearlo.", cols, 14, bot)
        for r in range(5, 12):
            for c in range(2, 11):
                ws.write_blank(r, c, None, self.f["panel"])
        campos = [
            (6, ("C6", "Placa programada *", "D6:E6", self.lista("=LISTA_PLACAS_PROG", True, "Placas con pedidos programados"))),
            (6, ("F6", "Conductor", "G6:I6", None)), (6, ("J6", "Empresa transportadora", "K6", None)),
            (7, ("C7", "Tipo de vehículo", "D7:E7", self.lista("=LISTA_TIPOS"))), (7, ("F7", "Auditor", "G7:I7", None)),
            (7, ("J7", "Muelle de cargue", "K7", None)),
            (8, ("C8", "Fecha de cargue", "D8:E8", None)), (8, ("F8", "Hora inicio de cargue", "G8:I8", None)),
            (8, ("J8", "Hora fin de cargue", "K8", None)),
            (9, ("C9", "Hora de despacho", "D9:E9", None)),
            (9, ("F9", "Tipo de cargue", "G9:I9", self.lista(["LOCAL", "NACIONAL"], True))),
            (9, ("J9", "Tipo de carrocería", "K9", self.lista(["ESTACAS", "FURGON"], True))),
            (10, ("C10", "Precintos instalados", "D10:E10", self.lista(["SI", "NO"], True))),
            (10, ("F10", "Temperatura entrada", "G10:I10", None)), (10, ("J10", "Temperatura salida", "K10", None)),
            (11, ("C11", "Fecha de programación", "D11:E11", None)), (11, ("F11", "Observaciones", "G11:K11", None)),
        ]
        for fila, (etq_c, etq, in_r, val) in campos:
            fmt = self.f["input_fecha"] if "Fecha" in etq else None
            self.filtro(ws, fila, etq_c, etq, in_r, "", val, fmt)
        ws.write("C12", "Editando N.º", self.f["etq"])
        ws.write("D12", "", self.f["etq_izq"])
        self.filtro(ws, 12, "J12", "Buscar:", "K12", "")

    # ---- HOJA FORMATO A (impresión, la arma VBA) -----------------------------------------------
    def hoja_formato_a(self):
        ws = self.hoja("HOJA FORMATO A", "shHojaFA", eventos=False, color="#A9D08E")
        ws.hide_gridlines(2)
        for c, a in enumerate([11, 10, 12, 12, 11, 11, 11, 12, 11, 11, 11, 11]):
            ws.set_column(c, c, a)
        ws.set_row(0, 22)
        ws.set_row(1, 22)
        ws.set_row(2, 18)
        logo, w, h = imagen("logonutrium.png")
        ws.insert_image("A1", "logo.png", {"image_data": logo, "x_scale": 0.28, "y_scale": 0.28, "x_offset": 30, "y_offset": 2})
        ws.write("C5", "Elija un Formato A en la hoja FORMATO A y pulse «Ver / Imprimir».", self.f["subtitulo"])
        ws.set_paper(9)
        ws.fit_to_pages(1, 0)
        ws.set_margins(0.3, 0.3, 0.4, 0.4)

    # ---- HISTORIAL -----------------------------------------------------------------------------
    def historial(self):
        cols = [("Sel", 5), ("N.º", 7), ("Placa", 24), ("N° de Factura", 22), ("Nombre del Cliente", 36), ("Destino", 18),
                ("Pedidos", 9), ("Peso", 11), ("Cajas", 9), ("Registrado", 16), ("Estado", 11), ("En el flujo", 17)]
        bot = [("Actualizar", "ActualizarPantalla", 80), ("Ver / Imprimir", "VerFormatoAHistorial", 95),
               ("Rehacer flujo", "RehacerFlujo", 100), ("Inicio", "IrInicio", 60)]
        ws = self.pantalla("HISTORIAL", "shHistorial", "HISTORIAL DE PEDIDOS", "Todos los despachos (Formatos A), también los "
                           "eliminados.", cols, 8, bot)
        self.filtro(ws, 6, "A6:B6", "Buscar:", "C6:D6")

    # ---- Locales: CONSOLIDADO, DOCUMENTOS DE RUTA, CLIENTES ------------------------------------
    def consolidado(self):
        cols = [("Material", 12), ("Denominación", 38), ("EAN", 16), ("Ubicación", 13), ("Piezas", 10), ("Cajas", 10),
                ("Peso", 12), ("Pedidos", 9), ("Vehículos", 24)]
        bot = [("Actualizar", "ActualizarPantalla", 80), ("Exportar Excel", "ExportarConsolidado", 100), ("Inicio", "IrInicio", 60)]
        ws = self.pantalla("CONSOLIDADO", "shConsolidado", "CONSOLIDADO COMERCIAL", "Totales por SKU de los vehículos elegidos "
                           "(lo que se carga en el camión).", cols, 8, bot)
        self.filtro(ws, 6, "A6:B6", "Placas (separadas por coma; vacío = todas):", "C6:D6", "")

    def doc_ruta(self):
        cols = [(None, 14), (None, 22), (None, 18), (None, 30), (None, 16), (None, 16), (None, 13), (None, 13), (None, 14)]
        bot = [("Actualizar", "ActualizarPantalla", 80), ("Rutero", "RuteroEntrega", 70), ("Planilla", "PlanillaEntregas", 70),
               ("Informe", "InformeDespacho", 70), ("Prioridades", "PrioridadesCargue", 85),
               ("Trazabilidad", "TrazabilidadDespacho", 90), ("Imprimir / PDF", "ImprimirDocRuta", 100), ("Inicio", "IrInicio", 60)]
        ws = self.pantalla("DOCUMENTOS DE RUTA", "shDocRuta", "DOCUMENTOS DE RUTA", "Rutero de entrega, seguimiento de entregas, "
                           "informe de despacho, prioridades para cargue y trazabilidad.", cols, 0, bot)
        self.filtro(ws, 6, "B6", "Placa:", "C6", "", self.lista("=LISTA_PLACAS_PROG_T", True))
        self.filtro(ws, 6, "E6", "Documento:", "F6:G6", "RUTERO DE ENTREGA",
                    self.lista(["RUTERO DE ENTREGA", "SEGUIMIENTO ENTREGAS", "INFORME DE DESPACHO", "PRIORIDADES PARA CARGUE",
                                "TRAZABILIDAD DE DESPACHO"], True))
        self.filtro(ws, 6, "H6", "Buscar:", "I6", "")

    def clientes(self):
        cols = [("Sel", 5), ("Código", 12), ("NIT/Cédula", 14), ("Nombre", 38), ("Dirección", 26), ("Municipio", 16),
                ("Barrio", 16), ("Zona", 18), ("Teléfono", 14)]
        bot = [("Actualizar", "ActualizarPantalla", 80), ("Guardar cliente", "GuardarCliente", 105),
               ("Editar seleccionado", "EditarCliente", 125), ("Eliminar", "EliminarCliente", 70),
               ("Limpiar formulario", "LimpiarFormularioCliente", 120), ("Exportar Excel", "ExportarClientes", 100),
               ("Inicio", "IrInicio", 60)]
        ws = self.pantalla("CLIENTES", "shClientes", "CLIENTES", "Maestra de clientes de Locales (los mismos datos de la hoja "
                           "BD CLIENTES). Zona = Denominación; Municipio = Población; Barrio = Distrito.", cols, 11, bot)
        for r in range(5, 9):
            for c in range(1, 9):
                ws.write_blank(r, c, None, self.f["panel"])
        for fila, a, b, c, d, e, f2 in [(6, "Código (Deudor) *", "NIT/Cédula", "Teléfono", "C6", "F6", "I6"),
                                        (7, "Nombre *", "Nombre comercial", "Zona", "C7", "F7", "I7"),
                                        (8, "Dirección", "Municipio", "Barrio", "C8", "F8", "I8")]:
            self.filtro(ws, fila, "B%d" % fila, a, d, "")
            self.filtro(ws, fila, "E%d" % fila, b, e, "")
            self.filtro(ws, fila, "H%d" % fila, c, f2, "")
        self.filtro(ws, 9, "B9", "Zona de transporte", "C9", "")
        self.filtro(ws, 9, "E9", "Buscar:", "F9", "")
        ws.write("H9", "Editando:", self.f["etq"])
        ws.write("I9", "", self.f["etq_izq"])

    # ---- VEHÍCULOS -----------------------------------------------------------------------------
    def vehiculos(self):
        if self.nac:
            cols = [("Sel", 5), ("Tipo", 18), ("Capacidad (kg)", 14), ("Margen (kg)", 13), ("Carga útil (kg)", 15), ("Estado", 13),
                    ("Pedidos en el corte", 14)]
            filas = [("Turbo", 5500), ("Sencillo", 9300), ("Botellero", 32000), ("Tractomula", 32000)]
        else:
            cols = [("Sel", 5), ("Placa", 12), ("Tipo", 16), ("Capacidad (kg)", 14), ("Margen (kg)", 13), ("Carga útil (kg)", 15),
                    ("Estado", 13), ("Pedidos en el corte", 14)]
            filas = [("EJM001", "Turbo", 5500), ("EJM002", "Sencillo", 9300)]
        bot = [("Actualizar", "ActualizarPantalla", 80), ("Agregar vehículo", "AgregarVehiculo", 110),
               ("Eliminar seleccionado", "EliminarVehiculo", 135), ("Ir a Programación", "IrProgramacion", 115),
               ("Parámetros", "IrParametros", 80), ("Inicio", "IrInicio", 60)]
        ws = self.pantalla("VEHÍCULOS", "shVehiculos", "GESTIONAR VEHÍCULOS",
                           ("Tipos de vehículo de la flota de Nacionales (sin placa)." if self.nac else
                            "Flota de Locales con placa fija.") + " Escriba directamente en las celdas.", cols, 8, bot)
        c_tipo = 1 if self.nac else 2
        c_cap = c_tipo + 1
        tipo_l = xlsxwriter.utility.xl_col_to_name(c_tipo)
        cap_l = xlsxwriter.utility.xl_col_to_name(c_cap)
        mar_l = xlsxwriter.utility.xl_col_to_name(c_cap + 1)
        margen_ej = {"Turbo": 600, "Sencillo": 600}
        for r in range(8, 308):
            ex = r - 8
            if ex < len(filas):
                t_ej, c_ej = filas[ex][-2], filas[ex][-1]
                m_ej = margen_ej.get(t_ej, 3000)
                vals_cache = (m_ej, max(0, c_ej - m_ej))
            else:
                vals_cache = ("", "")
            if ex < len(filas):
                vals = filas[ex]
                if self.nac:
                    ws.write(r, 1, vals[0], self.f["dato"])
                    ws.write(r, 2, vals[1], self.f["dato_num"])
                else:
                    ws.write(r, 1, vals[0], self.f["dato_txt"])
                    ws.write(r, 2, vals[1], self.f["dato"])
                    ws.write(r, 3, vals[2], self.f["dato_num"])
                ws.write(r, c_cap + 3, "Disponible", self.f["dato"])
            else:
                for c in range(1, c_cap + 1):
                    ws.write_blank(r, c, None, self.f["dato_txt"] if (not self.nac and c == 1) else self.f["dato"])
                ws.write_blank(r, c_cap + 3, None, self.f["dato"])
            fila = r + 1
            ws.write_formula(r, c_cap + 1, '=IF(%s%d="","",IFERROR(VLOOKUP(%s%d,\'PARÁMETROS\'!$B$12:$C$61,2,FALSE),\'PARÁMETROS\'!$C$6))'
                             % (cap_l, fila, tipo_l, fila), self.f["calc"], vals_cache[0])
            ws.write_formula(r, c_cap + 2, '=IF(%s%d="","",MAX(0,%s%d-%s%d))' % (cap_l, fila, cap_l, fila, mar_l, fila), self.f["calc"], vals_cache[1])
            ws.write_blank(r, c_cap + 4, None, self.f["dato"])
            ws.write_blank(r, 0, None, self.f["dato"])
        ws.data_validation(8, c_cap + 3, 307, c_cap + 3, self.lista(["Disponible", "Inactivo"], True))
        ws.data_validation(8, c_cap, 307, c_cap, {"validate": "decimal", "criteria": ">=", "value": 0,
                                                  "error_message": "La capacidad es un número de kilos."})
        ws.write(5, 1, "Ejemplos: reemplácelos por su flota real." if not self.nac else
                 "Ejemplos de tipos: ajuste capacidades a su flota real.", self.f["ejemplo"])

    # ---- tablas de datos ----------------------------------------------------------------------
    def datos(self, hoy):
        nac = self.nac
        f = self.f
        ayer = hoy - dt.timedelta(days=1)
        # MAESTRA PRODUCTOS
        self.tabla_datos("MAESTRA PRODUCTOS", "shMaestra",
                         [("Material (SKU)", 14), ("Texto breve", 40), ("EAN13", 16), ("Unidades por caja", 12),
                          ("Cajas por estiba", 12), ("Peso bruto caja (kg)", 13), ("Peso neto unidad (g)", 13)],
                         [("1001001", "AVENA EN HOJUELAS 500G (EJEMPLO)", "7701234000017", 24, 60, 12.5, 500),
                          ("1001002", "GRANOLA FRUTOS ROJOS 400G (EJEMPLO)", "7701234000024", 20, 50, 8.6, 400),
                          ("1001003", "CEREAL ARROZ INFLADO 250G (EJEMPLO)", "7701234000031", 30, 40, 7.9, 250)],
                         {0: f["dato_txt"], 2: f["dato_txt"]},
                         "Maestra de SKU (catalogo_sku). Peso bruto POR CAJA. Filas de EJEMPLO: reemplácelas por la maestra real.")
        # UBICACIONES
        venc = hoy + dt.timedelta(days=180)
        self.tabla_datos("UBICACIONES", "shUbicaciones",
                         [("Posición", 13), ("Pasillo", 9), ("SKU", 13), ("Lote", 9), ("Fecha vencimiento", 13),
                          ("Estiba completa (SI/NO)", 12), ("Cantidad cajas", 11), ("Estado", 13)],
                         [("AAM1N1A1", "1", "1001001", "69", venc, "SI", 60, "Disponible"),
                          ("AAM1N2A1", "1", "1001001", "69", venc, "NO", 25, "Disponible"),
                          ("BBM2N1A1", "2", "1001002", "71", venc + dt.timedelta(days=30), "NO", 30, "Disponible"),
                          ("CCM3N1A2", "3", "1001003", "72", venc, "SI", 40, "Defectuoso"),
                          ("CCM3N2A2", "3", "1001003", "72", venc, "SI", 40, "Disponible")],
                         {0: f["dato_txt"], 1: f["dato_txt"], 2: f["dato_txt"], 3: f["dato_txt"], 4: f["dato_fecha"]},
                         "Estibas en bodega (detalle_posiciones). Para despachar se usa la primera estiba «Disponible» del SKU. "
                         "Estiba completa = SI: lleva las cajas por estiba de la maestra. Filas de EJEMPLO.")
        ws = self.wb.get_worksheet_by_name("UBICACIONES")
        ws.data_validation("F2:F5000", self.lista(["SI", "NO"], True))
        ws.data_validation("H2:H5000", self.lista(["Disponible", "Ocupado", "Defectuoso", "Bloqueado"]))
        # BD CLIENTES
        enc_cli = [("Deudor", 12), ("Sociedad", 9), ("Org. ventas", 9), ("Cuenta deudor", 12), ("NIF", 13), ("Nombre 1", 30),
                   ("Nombre 2", 30), ("Nombre 2.2 (vencimiento)", 16), ("Nombre 3", 14), ("Nombre 4", 14), ("Calle", 26),
                   ("Población", 16), ("Distrito", 16), ("Teléfono", 13), ("Teletex", 10), ("Concepto búsqueda", 14),
                   ("Oficina ventas", 10), ("Zona transporte", 11), ("Denominación (zona)", 18)]
        if nac:
            cli = [("100200", "1000", "1000", "100200", "900123456", "CLIENTE EJEMPLO UNO", "DISTRIBUIDORA EL EJEMPLO",
                    "MAYOR 4 MESES", "", "", "CL 10 # 20-30", "MEDELLIN", "LAURELES", "6040000000", "", "EJEMPLO", "OF01",
                    "ZT01", "NUTRIMENTI"),
                   ("100300", "1000", "1000", "100300", "900654321", "CLIENTE EJEMPLO DOS", "SUPERMERCADO DEMO", "",
                    "", "", "AV 5 # 1-20", "CALI", "SAN FERNANDO", "6020000000", "", "DEMO", "OF02", "ZT02", "VALLE")]
        else:
            cli = [("100200", "1000", "1000", "100200", "900123456", "CLIENTE EJEMPLO UNO", "TIENDA EL EJEMPLO",
                    "MAYOR 4 MESES", "", "", "CL 10 # 20-30", "BOGOTA", "CHAPINERO", "6010000000", "", "EJEMPLO", "OF01",
                    "ZT01", "ZONA NORTE"),
                   ("100300", "1000", "1000", "100300", "900654321", "CLIENTE EJEMPLO DOS", "SUPERMERCADO DEMO", "",
                    "", "", "AV 68 # 1-20", "BOGOTA", "SUBA", "6010000001", "", "DEMO", "OF02", "ZT02", "ZONA OCCIDENTE")]
        self.tabla_datos("BD CLIENTES", "shBdClientes", enc_cli, cli, {0: f["dato_txt"], 3: f["dato_txt"], 4: f["dato_txt"],
                                                                     13: f["dato_txt"]},
                         "Maestra de deudores de SAP (despacho_clientes). Zona: " +
                         ("Denominación; si está vacía o es NUTRIMENTI / COMODIN se usa Población y luego Distrito."
                          if nac else "Denominación.") + " Filas de EJEMPLO.")
        # BD PEDIDOS SAP
        enc_sap = [("Número de pedido", 12), ("Fecha documento", 11), ("Clase de documento", 9), ("Documento comercial", 13),
                   ("Creado por", 12), ("Solicitante", 11), ("Nombre del cliente", 30), ("Moneda", 7), ("Material", 12),
                   ("Denominación", 34), ("Cantidad", 9), ("Precio neto", 11), ("Total", 13), ("Motivo de rechazo", 10),
                   ("Creado el", 11), ("Hora", 8), ("Estado", 10), ("Canal", 7), ("Condición de pago", 10), ("Agotado", 8),
                   ("Asesor comercial", 22)]
        sap = []
        for doc, sol, nom, creado, lineas, cond in [
                ("4500001", "100200", "CLIENTE EJEMPLO UNO", ayer, [("1001001", "AVENA EN HOJUELAS 500G (EJEMPLO)", 480, 3500),
                                                                     ("1001002", "GRANOLA FRUTOS ROJOS 400G (EJEMPLO)", 200, 6200)], "0069"),
                ("4500002", "100300", "CLIENTE EJEMPLO DOS", hoy, [("1001003", "CEREAL ARROZ INFLADO 250G (EJEMPLO)", 300, 2900),
                                                                   ("1001001", "AVENA EN HOJUELAS 500G (EJEMPLO)", 1440, 3500)], "0071")]:
            for mat, den, cant, precio in lineas:
                sap.append((doc, creado, "ZPED", doc, "USUARIO", sol, nom, "COP", mat, den, cant, precio, cant * precio, "",
                            creado, "08:15", "Liberado", "10", cond, "", "ASESOR EJEMPLO"))
        self.tabla_datos("BD PEDIDOS SAP", "shBdPedidos", enc_sap, sap,
                         {0: f["dato_txt"], 1: f["dato_fecha"], 3: f["dato_txt"], 5: f["dato_txt"], 8: f["dato_txt"],
                          11: f["dato_num"], 12: f["dato_num"], 14: f["dato_fecha"], 18: f["dato_txt"]},
                         "Pedidos como los exporta SAP (21 columnas, en este orden). Se llena con «Importar Excel SAP» en PEDIDOS "
                         "o pegando aquí desde la fila 2. Pedidos de EJEMPLO.")
        # Tablas que llena el flujo
        self.tabla_datos("BD CORTE", "shBdCorte",
                         [("Referencia (documento)", 13), ("Parte", 6), ("Creado el (liberación)", 12), ("Fecha documento", 12),
                          ("Solicitante", 11), ("Razón social", 30), ("Valor neto", 13), ("Asesor", 20), ("Material", 12),
                          ("Texto breve", 34), ("Cantidad", 9), ("Lote / medio de pago", 10), ("Fecha de carga", 15)],
                         formatos={0: f["dato_txt"], 2: f["dato_fecha"], 3: f["dato_fecha"], 4: f["dato_txt"], 8: f["dato_txt"],
                                   12: f["dato_fh"]},
                         nota="Corte del día (despacho_corte). Lo llena «Anexar seleccionados a Corte». Parte A, B, C… = pedido dividido.")
        self.tabla_datos("BD PROGRAMACIÓN", "shBdProg",
                         [("Referencia", 13), ("Parte", 6), ("Tipo vehículo", 13), ("Placa / N.º", 11), ("Cantidad vehículos", 10),
                          ("Consecutivo", 10), ("Zona destino", 14), ("Día proyectado", 22), ("Cita", 12), ("Observación", 28),
                          ("Fecha registro", 15)],
                         formatos={0: f["dato_txt"], 3: f["dato_txt"], 7: f["dato_txt"], 10: f["dato_fh"]},
                         nota="Programación (despacho_programacion): vehículo y consecutivo de cada pedido/parte.")
        self.tabla_datos("BD FORMATO A", "shBdFa",
                         [("ID", 6), ("Placa", 11), ("Tipo vehículo", 12), ("Zona destino", 13), ("Conductor", 18),
                          ("Empresa transportadora", 18), ("Proceso", 10), ("Auditor", 16), ("Fecha programación", 12),
                          ("Fecha cargue", 12), ("Hora inicio cargue", 9), ("Hora fin cargue", 9), ("Hora despacho", 9),
                          ("Tipo carga", 10), ("Tipo carrocería", 10), ("Precintos", 9), ("Temperatura entrada", 9),
                          ("Temperatura salida", 9), ("Muelle cargue", 9), ("Observaciones", 26), ("Fecha registro", 15),
                          ("Anulado", 8), ("Fecha anulación", 15)],
                         formatos={1: f["dato_txt"], 8: f["dato_fecha"], 9: f["dato_fecha"], 20: f["dato_fh"], 22: f["dato_fh"]},
                         nota="Cabecera del Formato A (despacho_formato_a). Eliminar = Anulado SI (borrado lógico).")
        self.tabla_datos("BD FA DETALLE", "shBdFaDet",
                         [("ID Formato A", 8), ("Referencia", 13), ("Parte", 6), ("Consecutivo", 10), ("Código cliente", 12),
                          ("Cliente", 30), ("Destino", 16), ("Peso", 10), ("Cajas", 9)],
                         formatos={1: f["dato_txt"], 4: f["dato_txt"]},
                         nota="Pedidos de cada Formato A, congelados al crearlo.")
        self.tabla_datos("BD FA PRODUCTOS", "shBdFaProd",
                         [("ID Formato A", 8), ("Referencia", 13), ("Parte", 6), ("Consecutivo", 10), ("Material", 12), ("EAN13", 15),
                          ("Texto breve", 32), ("Lote", 8), ("Fecha vencimiento", 12), ("Ubicación", 12), ("Unidades", 9),
                          ("Cajas", 9), ("Cajas estibas", 9), ("Cajas saldos", 9)],
                         formatos={1: f["dato_txt"], 4: f["dato_txt"], 5: f["dato_txt"], 8: f["dato_fecha"]},
                         nota="Productos de cada Formato A, congelados (hoja «Formato Auditor»).")
        self.tabla_datos("BITÁCORA", "shBitacora", [("Fecha y hora", 16), ("Usuario", 18), ("Módulo", 14), ("Acción", 20),
                                                     ("Detalle", 90)],
                         formatos={0: f["dato_fh"]}, nota="Trazabilidad de acciones (lo que la aplicación registra en su log).")

    def parametros(self):
        ws = self.hoja("PARÁMETROS", "shParametros", eventos=False, color="#6B7280")
        ws.hide_gridlines(2)
        ws.set_column("A:A", 2)
        ws.set_column("B:B", 42)
        ws.set_column("C:C", 22)
        ws.set_column("D:D", 70)
        ws.merge_range("A1:D1", "PARÁMETROS   ·   Despacho " + self.tipo, self.f["titulo"])
        ws.set_row(0, 34)
        ws.write("B3", "Celdas con borde verde: se pueden cambiar.", self.f["subtitulo"])
        filas = [(5, "Nombre del usuario (Bienvenido Despacho: …)", "Usuario Despacho", "Se muestra en INICIO y en la bitácora."),
                 (6, "Margen de seguridad por defecto (kg)", 3000, "Se resta de la capacidad cuando el tipo no está en la tabla de abajo "
                                                                   "(MARGEN_SEGURIDAD_POR_DEFECTO de la aplicación)."),
                 (7, "Contraseña para «Vaciar pedidos»", "despacho", "Cámbiela: la pide el botón Vaciar pedidos de PEDIDOS."),
                 (8, "Tipo de despacho de este libro", self.tipo, "Fijo (cada libro trae su propio tipo).")]
        for r, etq, val, nota in filas:
            ws.write(r - 1, 1, etq, self.f["etq"])
            ws.write(r - 1, 2, val, self.f["input"] if r != 8 else self.f["etq_izq"])
            ws.write(r - 1, 3, nota, self.f["nota"])
            ws.set_row(r - 1, 22)
        ws.write("B11", "Tipo de vehículo", self.f["enc"])
        ws.write("C11", "Margen de seguridad (kg)", self.f["enc"])
        ws.write("D11", "Margen por tipo (MARGENES_SEGURIDAD_POR_TIPO): carga útil = capacidad − margen.", self.f["nota"])
        for i, (t, m) in enumerate([("Turbo", 600), ("Sencillo", 600)]):
            ws.write(11 + i, 1, t, self.f["input"])
            ws.write(11 + i, 2, m, self.f["input"])
        for i in range(2, 50):
            ws.write_blank(11 + i, 1, None, self.f["input"])
            ws.write_blank(11 + i, 2, None, self.f["input"])

    def listas(self):
        ws = self.hoja("LISTAS", "shListas", eventos=False, color="#9CA3AF")
        for c, t in enumerate(["Tipos de vehículo", "Placas activas", "Placas programadas", "Zonas usadas", "Días proyectados",
                               "Citas usadas", "Placas programadas + (Todos)"]):
            ws.write(0, c, t, self.f["enc"])
            ws.set_column(c, c, 22)
        ws.write("G2", "(Todos)")
        ws.write_formula("G3", "=IF(C2=\"\",\"\",C2)")
        for r in range(3, 400):
            ws.write_formula(r, 6, '=IF(C%d="","",C%d)' % (r, r))
        ws.hide()
        nombres = {"LISTA_TIPOS": "A", "LISTA_PLACAS": "B", "LISTA_PLACAS_PROG": "C", "LISTA_ZONAS": "D",
                   "LISTA_DIAS": "E", "LISTA_CITAS": "F"}
        for n, c in nombres.items():
            self.wb.define_name(n, "=OFFSET(LISTAS!$%s$2,0,0,MAX(1,COUNTA(LISTAS!$%s$2:$%s$400)),1)" % (c, c, c))
        self.wb.define_name("LISTA_PLACAS_PROG_T", "=OFFSET(LISTAS!$G$2,0,0,1+COUNTA(LISTAS!$C$2:$C$400),1)")

    # ---- VBA ------------------------------------------------------------------------------------
    def vba(self):
        mods = [{"name": "ThisWorkbook", "type": "workbook", "code": (
            "Option Explicit\n\nPrivate Sub Workbook_Open()\n    On Error Resume Next\n"
            "    Application.EnableEvents = True\n    ThisWorkbook.Worksheets(\"INICIO\").Activate\n    RenderInicio\nEnd Sub\n")}]
        evento = ("Option Explicit\n\nPrivate Sub Worksheet_Activate()\n    AlActivar Me.Name\nEnd Sub\n\n"
                  "Private Sub Worksheet_BeforeDoubleClick(ByVal Target As Range, Cancel As Boolean)\n"
                  "    AlDobleClic Me, Target, Cancel\nEnd Sub\n\n"
                  "Private Sub Worksheet_Change(ByVal Target As Range)\n    AlCambiar Me, Target\nEnd Sub\n")
        for nombre, code, eventos in self.hojas:
            mods.append({"name": code, "type": "sheet", "code": evento if eventos else "Option Explicit\n"})
        nombres = list(MODULOS_STD)
        if not self.nac:
            nombres.append("modLocales")
        if self.con_pruebas:
            nombres.append("modPruebas")
        for m in nombres:
            with open(os.path.join(VBA_DIR, m + ".bas"), encoding="utf-8") as fh:
                code = fh.read()
            if m == "modConfig":
                code = code.replace("{{TIPO}}", self.tipo)
            code.encode("cp1252")   # falla si hay caracteres que el VBA no puede guardar
            verificar_orden(m, code)
            mods.append({"name": m, "type": "std", "code": code})
        if self.nac:
            # Nacionales no tiene CONSOLIDADO / DOC. RUTA / CLIENTES: se dejan stubs para que compile
            mods.append({"name": "modLocales", "type": "std", "code": STUB_LOCALES})
        ruta_bin = os.path.join(os.path.dirname(self.wb.filename), "vbaProject_%s.bin" % self.tipo)
        with open(ruta_bin, "wb") as fh:
            fh.write(vba_project.build_vba_project(mods))
        self.wb.add_vba_project(ruta_bin)
        self._bin = ruta_bin


def verificar_orden(nombre, code):
    """Excel exige que las declaraciones del módulo (Const, Dim, Public, Type) vayan antes del primer
    procedimiento; LibreOffice no lo exige, así que se comprueba aquí."""
    import re
    dentro = visto = False
    for i, linea in enumerate(code.splitlines(), 1):
        s = linea.split("'")[0].strip()
        if not s:
            continue
        if re.match(r"(?i)^(public |private |friend )?(static )?(sub|function|property) ", s):
            dentro = visto = True
        elif re.match(r"(?i)^end (sub|function|property)\b", s):
            dentro = False
        elif visto and not dentro:
            raise SystemExit("%s línea %d: declaración después de un procedimiento (Excel no compila): %s" % (nombre, i, s))


STUB_LOCALES = """Option Explicit
' En Despacho Nacionales no existen Consolidado Comercial, Documentos de Ruta ni Clientes
' (igual que en la aplicación). Estos procedimientos vacíos solo permiten compilar el proyecto.
Public Sub RenderConsolidado()
End Sub
Public Sub RenderDocRuta()
End Sub
Public Sub RenderClientes()
End Sub
"""


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--salida", default=os.path.abspath(os.path.join(AQUI, "..")))
    ap.add_argument("--con-pruebas", action="store_true")
    a = ap.parse_args()
    os.makedirs(a.salida, exist_ok=True)
    for tipo in ("Nacionales", "Locales"):
        ruta = os.path.join(a.salida, "Despacho_%s.xlsm" % tipo)
        lib = Libro(tipo, ruta, a.con_pruebas)
        lib.construir()
        os.remove(lib._bin)
        print("OK", ruta, os.path.getsize(ruta), "bytes")


if __name__ == "__main__":
    main()
