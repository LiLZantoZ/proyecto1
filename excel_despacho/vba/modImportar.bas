Option Explicit
' =============================================================================================
'  modImportar — botón "Importar datos del software".
'  Lee el archivo que baja el software (Pedidos -> "Datos para Excel con macros", acción
'  exportar_para_excel, modules/despacho/helper_exportar_excel_macros.php) y reemplaza con él las
'  hojas de datos de este libro. Cada hoja del archivo se llama igual que la hoja que alimenta y
'  trae las columnas en el mismo orden; si cambian allá, hay que cambiarlas acá.
'
'  Tipos de columna (una letra por columna, en orden):
'    t = texto (conserva ceros a la izquierda: SKU, documentos, placas, condición de pago)
'    n = número (llega con punto decimal)       d = fecha AAAA-MM-DD
'    h = fecha y hora AAAA-MM-DD HH:MM:SS       o = hora HH:MM:SS
' =============================================================================================

Private Const VERSION_FORMATO As String = "1"
Private Const SIN_DATOS As String = "No hay datos para exportar."

Private mResumen As String

Public Sub ImportarDatosSoftware()
    Dim ruta As Variant, wb As Workbook, tipoArchivo As String, versionArchivo As String, generado As String
    Dim faltan As String, nombres As Variant, i As Long, k As Long
    If gModoPrueba Then
        ruta = gRutaImportacion
    Else
        ruta = Application.GetOpenFilename("Datos del software (*.xlsx), *.xlsx", , _
                                           "Elija el archivo «datos_despacho_...» que bajó del software")
        If VarType(ruta) = vbBoolean Then Exit Sub
    End If
    On Error GoTo fallo
    Application.EnableEvents = False
    Set wb = Workbooks.Open(CStr(ruta), False, True)
    Application.EnableEvents = True
    ThisWorkbook.Activate

    ' ---- Comprobaciones antes de tocar nada ----
    If Not HojaEn(wb, "INFO") Then
        CerrarSinGuardar wb
        Msg "Ese archivo no es el de «Datos para Excel con macros» del software (no tiene la hoja INFO)." & vbLf & _
            "Bájelo desde el software: Despacho -> Pedidos -> «Datos para Excel con macros».", vbExclamation, "Importar datos"
        Exit Sub
    End If
    tipoArchivo = DatoInfo(wb, "Tipo de despacho")
    versionArchivo = DatoInfo(wb, "Versión del formato")
    generado = DatoInfo(wb, "Generado el")
    If tipoArchivo <> TIPO_DESPACHO Then
        CerrarSinGuardar wb
        Msg "Ese archivo trae los datos de Despacho " & tipoArchivo & " y este libro es de Despacho " & TIPO_DESPACHO & "." & vbLf & _
            "Baje el archivo de " & TIPO_DESPACHO & " o abra el otro libro.", vbExclamation, "Importar datos"
        Exit Sub
    End If
    nombres = Array("MAESTRA PRODUCTOS", "UBICACIONES", "BD CLIENTES", "VEHÍCULOS", "BD PEDIDOS SAP", "BD CORTE", _
                    "BD PROGRAMACIÓN", "BD FORMATO A", "BD FA DETALLE", "BD FA PRODUCTOS")
    For i = LBound(nombres) To UBound(nombres)
        If Not HojaEn(wb, CStr(nombres(i))) Then faltan = faltan & vbLf & "  - " & nombres(i)
    Next i
    If faltan <> "" Then
        CerrarSinGuardar wb
        Msg "Al archivo le faltan estas hojas:" & faltan & vbLf & "Vuelva a bajarlo del software.", vbExclamation, "Importar datos"
        Exit Sub
    End If
    If versionArchivo <> VERSION_FORMATO Then
        If Msg("El archivo es de otra versión del formato (" & versionArchivo & "; este libro espera la " & VERSION_FORMATO & ")." & vbLf & _
               "Puede que alguna columna no quede en su lugar. ¿Importar de todas formas?", vbYesNo + vbExclamation, "Importar datos") <> vbYes Then
            CerrarSinGuardar wb
            Exit Sub
        End If
    End If
    If Msg("Se van a REEMPLAZAR los datos de este libro por los del software" & IIf(generado <> "", " (archivo generado el " & generado & ")", "") & ":" & vbLf & vbLf & _
           "maestra de productos, ubicaciones, clientes, vehículos, pedidos SAP, corte, programación y Formatos A." & vbLf & vbLf & _
           "Lo que se haya hecho solo en este libro y no esté en el software se pierde. ¿Continuar?", _
           vbYesNo + vbQuestion, "Importar datos del software") <> vbYes Then
        CerrarSinGuardar wb
        Exit Sub
    End If

    ' ---- Carga ----
    Congelar True
    mResumen = ""
    CopiarTabla wb, "MAESTRA PRODUCTOS", H_MAESTRA, "tttnnnn"
    CopiarTabla wb, "UBICACIONES", H_UBICACIONES, "ttttdtnt"
    CopiarTabla wb, "BD CLIENTES", H_BD_CLIENTES, String(CL_N, "t")
    CopiarVehiculos wb
    CopiarTabla wb, "BD PEDIDOS SAP", H_BD_PEDIDOS, "tdttttttttnnntdottttt"
    CopiarTabla wb, "BD CORTE", H_BD_CORTE, "ttddttntttnth"
    CopiarTabla wb, "BD PROGRAMACIÓN", H_BD_PROG, "ttttnntttth"
    CopiarTabla wb, "BD FORMATO A", H_BD_FA, "ntttttttddooottttttthth"
    CopiarTabla wb, "BD FA DETALLE", H_BD_FA_DET, "nttntttnn"
    CopiarTabla wb, "BD FA PRODUCTOS", H_BD_FA_PROD, "nttnttttdtnnnn"
    CerrarSinGuardar wb
    Set wb = Nothing
    Registrar "Importar", "Datos del software", "Despacho " & tipoArchivo & " (generado " & generado & "): " & Replace(Mid(mResumen, 2), vbLf, ", ")
    Congelar False
    ThisWorkbook.Activate
    RenderInicio
    IrAHoja H_INICIO
    Msg "Datos del software cargados (Despacho " & tipoArchivo & ", generado el " & generado & "):" & vbLf & mResumen & vbLf & vbLf & _
        "Revise en PARÁMETROS los márgenes de seguridad de cada tipo de vehículo.", vbInformation, "Importar datos del software"
    Exit Sub
fallo:
    gErrTxt = Err.Description & " (" & Err.Number & ")"
    Congelar False
    Application.EnableEvents = True
    On Error Resume Next
    If Not wb Is Nothing Then CerrarSinGuardar wb
    Msg "No se pudo importar el archivo: " & gErrTxt & vbLf & _
        "Si la importación quedó a medias, vuelva a importar el mismo archivo.", vbExclamation, "Importar datos"
End Sub

Private Function HojaEn(ByVal wb As Workbook, ByVal nombre As String) As Boolean
    Dim ws As Worksheet
    For Each ws In wb.Worksheets
        If ws.Name = nombre Then
            HojaEn = True
            Exit Function
        End If
    Next ws
End Function

Private Sub CerrarSinGuardar(ByVal wb As Workbook)
    On Error Resume Next
    Application.EnableEvents = False
    wb.Close False
    Application.EnableEvents = True
End Sub

' Valor de la hoja INFO del archivo (columna A = dato, columna B = valor)
Private Function DatoInfo(ByVal wb As Workbook, ByVal dato As String) As String
    Dim ws As Worksheet, f As Long
    Set ws = wb.Worksheets("INFO")
    For f = 1 To 60
        If Txt(ws.Cells(f, 1).Value) = dato Then
            DatoInfo = Txt(ws.Cells(f, 2).Value)
            Exit Function
        End If
    Next f
End Function

' Lee la tabla de una hoja del archivo: el encabezado es la primera fila (de las 5 primeras) que
' tiene texto en A y en B; los datos van debajo. Devuelve la cantidad de filas en n.
' El final se toma del rango usado, descartando las filas vacías de abajo: End(xlUp) no sirve acá
' porque el software escribe las celdas vacías como texto vacío y LibreOffice las cuenta distinto.
Private Function LeerOrigen(ByVal ws As Worksheet, ByVal nCols As Long, ByRef n As Long) As Variant
    Dim fEnc As Long, f As Long, ult As Long, c As Long, d As Variant, lleno As Boolean
    n = 0
    For f = 1 To 5
        If Txt(ws.Cells(f, 1).Value) <> "" And Txt(ws.Cells(f, 2).Value) <> "" Then
            fEnc = f
            Exit For
        End If
    Next f
    If fEnc = 0 Then Exit Function
    ult = ws.UsedRange.Row + ws.UsedRange.Rows.Count - 1
    If ult <= fEnc Then Exit Function
    d = ws.Range(ws.Cells(fEnc + 1, 1), ws.Cells(ult + 1, nCols)).Value   ' +1: siempre una matriz de 2 filas o más
    For f = UBound(d, 1) To 1 Step -1
        lleno = False
        For c = 1 To nCols
            If Txt(d(f, c)) <> "" Then
                lleno = True
                Exit For
            End If
        Next c
        If lleno Then
            n = f
            Exit For
        End If
    Next f
    ' El software escribe "No hay datos para exportar." cuando la tabla está vacía
    If n = 1 And Txt(d(1, 1)) = SIN_DATOS Then n = 0
    If n > 0 Then LeerOrigen = d
End Function

' Convierte un valor del archivo según su tipo de columna
Private Function Convertir(ByVal v As Variant, ByVal tipo As String) As Variant
    Dim s As String
    If IsError(v) Or IsEmpty(v) Or IsNull(v) Then
        Convertir = Empty
        Exit Function
    End If
    If VarType(v) <> vbString Then
        ' Si alguien abrió y guardó el archivo en Excel, ya pueden venir números o fechas de verdad
        If tipo = "t" Then Convertir = CStr(v) Else Convertir = v
        Exit Function
    End If
    s = Trim(v)
    If s = "" Then
        Convertir = Empty
        Exit Function
    End If
    Select Case tipo
        Case "n"
            Convertir = Val(Replace(s, ",", ""))          ' Val siempre lee el punto como decimal
        Case "d"
            Convertir = FechaIso(s, False)
        Case "h"
            Convertir = FechaIso(s, True)
        Case "o"
            Convertir = HoraIso(s)
        Case Else
            Convertir = s
    End Select
End Function

Private Function FechaIso(ByVal s As String, ByVal conHora As Boolean) As Variant
    Dim d As Variant
    On Error GoTo malo
    If Len(s) >= 10 And Mid(s, 5, 1) = "-" And Mid(s, 8, 1) = "-" Then
        d = DateSerial(CInt(Left(s, 4)), CInt(Mid(s, 6, 2)), CInt(Mid(s, 9, 2)))
        If Left(s, 10) = "0000-00-00" Then
            FechaIso = Empty
            Exit Function
        End If
        If conHora And Len(s) >= 16 Then d = d + HoraIso(Mid(s, 12))
        FechaIso = d
        Exit Function
    End If
    d = AFecha(s)
    If IsEmpty(d) Then FechaIso = s Else FechaIso = d
    Exit Function
malo:
    FechaIso = s
End Function

Private Function HoraIso(ByVal s As String) As Variant
    Dim p() As String
    On Error GoTo malo
    p = Split(Trim(s), ":")
    If UBound(p) < 1 Then GoTo malo
    If UBound(p) >= 2 Then
        HoraIso = TimeSerial(CInt(p(0)), CInt(p(1)), CInt(Val(p(2))))
    Else
        HoraIso = TimeSerial(CInt(p(0)), CInt(p(1)), 0)
    End If
    Exit Function
malo:
    HoraIso = s
End Function

Private Function FormatoDe(ByVal tipo As String) As String
    Select Case tipo
        Case "t": FormatoDe = "@"
        Case "n": FormatoDe = "General"
        Case "d": FormatoDe = "dd/mm/yyyy"
        Case "h": FormatoDe = "dd/mm/yyyy hh:mm"
        Case "o": FormatoDe = "hh:mm"
        Case Else: FormatoDe = "General"
    End Select
End Function

' Reemplaza una hoja de datos (encabezado en la fila 1, datos desde la 2) con la del archivo
Private Sub CopiarTabla(ByVal wb As Workbook, ByVal origen As String, ByVal destino As String, ByVal tipos As String)
    Dim wsO As Worksheet, ws As Worksheet, d As Variant, n As Long, nCols As Long, ult As Long
    Dim i As Long, c As Long, sal() As Variant
    InvalidarMaestras
    nCols = Len(tipos)
    Set wsO = wb.Worksheets(origen)
    Set ws = Hoja(destino)
    d = LeerOrigen(wsO, nCols, n)
    ult = UltimaFilaTabla(ws, nCols)
    If ult >= 2 Then ws.Range(ws.Cells(2, 1), ws.Cells(ult, nCols)).ClearContents
    If n > 0 Then
        ReDim sal(1 To n, 1 To nCols)
        For i = 1 To n
            For c = 1 To nCols
                sal(i, c) = Convertir(d(i, c), Mid(tipos, c, 1))
            Next c
        Next i
        For c = 1 To nCols
            ws.Range(ws.Cells(2, c), ws.Cells(n + 1, c)).NumberFormat = FormatoDe(Mid(tipos, c, 1))
        Next c
        ws.Range(ws.Cells(2, 1), ws.Cells(n + 1, nCols)).Value = sal
    End If
    mResumen = mResumen & vbLf & "  " & destino & ": " & n & " fila(s)"
End Sub

' VEHÍCULOS es una pantalla con fórmulas (margen y carga útil): solo se escriben las columnas que
' se llenan a mano. El archivo trae Placa | Tipo | Capacidad | Estado; Nacionales no usa la placa.
Private Sub CopiarVehiculos(ByVal wb As Workbook)
    Dim wsO As Worksheet, ws As Worksheet, d As Variant, n As Long, i As Long, f As Long, ult As Long
    Dim cols As Variant, c As Variant, sinTipo As Long
    Set wsO = wb.Worksheets("VEHÍCULOS")
    Set ws = Hoja(H_VEHICULOS)
    d = LeerOrigen(wsO, 4, n)
    ult = FD_VEH + 299
    If VE_PLACA() > 0 Then
        cols = Array(1, VE_PLACA(), VE_TIPO(), VE_CAP(), VE_ESTADO())
    Else
        cols = Array(1, VE_TIPO(), VE_CAP(), VE_ESTADO())
    End If
    For Each c In cols
        ws.Range(ws.Cells(FD_VEH, c), ws.Cells(ult, c)).ClearContents
    Next c
    If VE_PLACA() > 0 Then ws.Range(ws.Cells(FD_VEH, VE_PLACA()), ws.Cells(ult, VE_PLACA())).NumberFormat = "@"
    f = FD_VEH
    For i = 1 To n
        If Txt(d(i, 2)) = "" Then
            sinTipo = sinTipo + 1
        ElseIf f <= ult Then
            If VE_PLACA() > 0 Then ws.Cells(f, VE_PLACA()).Value = Txt(d(i, 1))
            ws.Cells(f, VE_TIPO()).Value = Txt(d(i, 2))
            ws.Cells(f, VE_CAP()).Value = Convertir(d(i, 3), "n")
            ws.Cells(f, VE_ESTADO()).Value = IIf(Txt(d(i, 4)) = "", "Disponible", Txt(d(i, 4)))
            f = f + 1
        End If
    Next i
    mResumen = mResumen & vbLf & "  " & H_VEHICULOS & ": " & (f - FD_VEH) & " vehículo(s)"
End Sub
