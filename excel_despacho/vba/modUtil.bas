Option Explicit
' =============================================================================================
'  modUtil — utilidades comunes: lectura de tablas, textos, números, fechas, colores, estilos,
'  mensajes, bitácora y ordenamiento. No conoce reglas de negocio.
' =============================================================================================

Public gModoPrueba As Boolean       ' True = los mensajes no se muestran (pruebas automáticas)
Public gUltimoMensaje As String     ' último mensaje que se habría mostrado
Public gRespuestaTexto As String    ' respuesta simulada a InputBox en modo prueba
Public gRespuestaMsg As Long        ' respuesta simulada a MsgBox con preguntas (0 = Sí/Aceptar)
Public gErrTxt As String         ' texto del último error capturado
Public gHoraFinPintado As Double    ' Timer al terminar el último pintado
Public gOcupado As Boolean          ' evita que los eventos de hoja se disparen mientras se pinta
Private colImpresion As Collection  ' configuración de impresión ya aplicada a cada hoja en esta sesión

Public Const XL_UP As Long = -4162
Public Const XL_CENTER As Long = -4108
Public Const XL_LEFT As Long = -4131
Public Const XL_RIGHT As Long = -4152
Public Const XL_CONTINUOUS As Long = 1
Public Const XL_THIN As Long = 2
Public Const XL_MEDIUM As Long = -4138
Public Const XL_THICK As Long = 4
Public Const XL_PAPEL_CARTA As Long = 1      ' xlPaperLetter: siempre carta, aunque la impresora esté en A4
Public Const XL_NONE As Long = -4142
Public Const MAX_FILAS As Long = 60000

' ---------------------------------------------------------------------------------------------
'  Hojas
' ---------------------------------------------------------------------------------------------
Public Function Hoja(ByVal nombre As String) As Worksheet
    Set Hoja = ThisWorkbook.Worksheets(nombre)
End Function

Public Function ExisteHoja(ByVal nombre As String) As Boolean
    Dim ws As Worksheet
    On Error Resume Next
    Set ws = ThisWorkbook.Worksheets(nombre)
    ExisteHoja = Not ws Is Nothing
    On Error GoTo 0
End Function

Public Sub IrAHoja(ByVal nombre As String)
    If Not ExisteHoja(nombre) Then
        Msg "La hoja " & nombre & " no existe en este libro.", vbExclamation
        Exit Sub
    End If
    Hoja(nombre).Activate
    Hoja(nombre).Range("A1").Select
End Sub

Public Function UltimaFila(ByVal ws As Worksheet, Optional ByVal col As Long = 1) As Long
    UltimaFila = ws.Cells(ws.Rows.Count, col).End(XL_UP).Row
End Function

' Última fila con algo escrito en cualquiera de las primeras nCols columnas
Public Function UltimaFilaTabla(ByVal ws As Worksheet, ByVal nCols As Long) As Long
    Dim c As Long, f As Long, m As Long
    m = 1
    For c = 1 To nCols
        f = ws.Cells(ws.Rows.Count, c).End(XL_UP).Row
        If f > m Then m = f
    Next c
    UltimaFilaTabla = m
End Function

' Devuelve las filas de datos de una tabla como arreglo 2D (1..n, 1..nCols) y su cantidad en n.
Public Function LeerTabla(ByVal ws As Worksheet, ByVal filaIni As Long, ByVal nCols As Long, _
                          ByRef n As Long) As Variant
    Dim ult As Long, v As Variant
    ult = UltimaFilaTabla(ws, nCols)
    If ult < filaIni Then
        n = 0
        LeerTabla = Empty
        Exit Function
    End If
    n = ult - filaIni + 1
    If nCols = 1 Then
        Dim a() As Variant, i As Long
        ReDim a(1 To n, 1 To 1)
        For i = 1 To n
            a(i, 1) = ws.Cells(filaIni + i - 1, 1).Value
        Next i
        LeerTabla = a
    Else
        v = ws.Range(ws.Cells(filaIni, 1), ws.Cells(ult, nCols)).Value
        LeerTabla = v
    End If
End Function

' Borra el contenido y formato desde una fila hacia abajo (sin tocar botones ni imágenes)
Public Sub LimpiarDesde(ByVal ws As Worksheet, ByVal fila As Long, Optional ByVal ultimaCol As Long = 60)
    Dim ult As Long
    SinSaltosDePagina ws
    ult = ws.UsedRange.Row + ws.UsedRange.Rows.Count - 1
    If ult < fila Then ult = fila
    On Error Resume Next
    ws.Rows(fila & ":" & ult).ClearOutline
    ws.Rows(fila & ":" & ult).Hidden = False
    On Error GoTo 0
    With ws.Range(ws.Cells(fila, 1), ws.Cells(ult, ultimaCol))
        .UnMerge
        .Clear
    End With
    ws.Rows(fila & ":" & ult).RowHeight = 15
End Sub

' Escribe un arreglo 2D a partir de una celda
Public Sub EscribirBloque(ByVal ws As Worksheet, ByVal fila As Long, ByVal col As Long, _
                          ByRef datos As Variant, ByVal nFilas As Long, ByVal nCols As Long)
    If nFilas <= 0 Then Exit Sub
    ws.Range(ws.Cells(fila, col), ws.Cells(fila + nFilas - 1, col + nCols - 1)).Value = datos
End Sub

' Agrega una fila al final de una tabla de datos (encabezado en la fila 1)
Public Function AgregarFila(ByVal ws As Worksheet, ByVal nCols As Long, ByRef valores As Variant) As Long
    Dim f As Long, i As Long
    f = UltimaFilaTabla(ws, nCols) + 1
    If f < 2 Then f = 2
    For i = LBound(valores) To UBound(valores)
        ws.Cells(f, i - LBound(valores) + 1).Value = valores(i)
    Next i
    AgregarFila = f
End Function

' Borra las filas marcadas (marcar(i)=True corresponde a la fila filaIni+i-1). Reescribe en bloque.
Public Sub BorrarFilasMarcadas(ByVal ws As Worksheet, ByVal filaIni As Long, ByVal nCols As Long, _
                               ByRef marcar() As Boolean)
    Dim n As Long, datos As Variant, i As Long, j As Long, k As Long, nuevos() As Variant, quedan As Long
    datos = LeerTabla(ws, filaIni, nCols, n)
    If n = 0 Then Exit Sub
    For i = 1 To n
        If Not marcar(i) Then quedan = quedan + 1
    Next i
    ws.Range(ws.Cells(filaIni, 1), ws.Cells(filaIni + n - 1, nCols)).ClearContents
    If quedan = 0 Then Exit Sub
    ReDim nuevos(1 To quedan, 1 To nCols)
    k = 0
    For i = 1 To n
        If Not marcar(i) Then
            k = k + 1
            For j = 1 To nCols
                nuevos(k, j) = datos(i, j)
            Next j
        End If
    Next i
    EscribirBloque ws, filaIni, 1, nuevos, quedan, nCols
End Sub

' ---------------------------------------------------------------------------------------------
'  Textos, números y claves
' ---------------------------------------------------------------------------------------------
Public Function Txt(ByVal v As Variant) As String
    If IsError(v) Then
        Txt = ""
    ElseIf IsEmpty(v) Or IsNull(v) Then
        Txt = ""
    ElseIf VarType(v) = vbDouble Or VarType(v) = vbCurrency Or VarType(v) = vbSingle Then
        If v = Int(v) And Abs(v) < 1E+15 Then
            Txt = Trim(Format(v, "0"))
        Else
            Txt = Trim(CStr(v))
        End If
    Else
        Txt = Trim(CStr(v))
    End If
End Function

Public Function SoloDigitos(ByVal s As String) As Boolean
    Dim i As Long, c As String
    If Len(s) = 0 Then Exit Function
    For i = 1 To Len(s)
        c = Mid(s, i, 1)
        If c < "0" Or c > "9" Then Exit Function
    Next i
    SoloDigitos = True
End Function

' Clave para comparar códigos (SKU, deudor, documento): mayúsculas, sin espacios y, si es
' numérica, sin ceros a la izquierda ("000123" = "123"), igual que SAP los exporta de varias formas.
Public Function Clave(ByVal v As Variant) As String
    Dim s As String
    s = UCase(Txt(v))
    If SoloDigitos(s) Then
        Do While Len(s) > 1 And Left(s, 1) = "0"
            s = Mid(s, 2)
        Loop
    End If
    Clave = s
End Function

' Placa normalizada: mayúsculas, solo letras y números ("abc-123 " -> "ABC123")
Public Function NormPlaca(ByVal v As Variant) As String
    Dim s As String, i As Long, c As String, r As String
    s = UCase(Txt(v))
    For i = 1 To Len(s)
        c = Mid(s, i, 1)
        If (c >= "A" And c <= "Z") Or (c >= "0" And c <= "9") Or c = "Ñ" Then r = r & c
    Next i
    NormPlaca = r
End Function

' Convierte a número aceptando textos con coma o punto ("1.234,5", "1,234.5", "12,5")
Public Function Num(ByVal v As Variant) As Double
    Dim s As String, pComa As Long, pPunto As Long
    If IsError(v) Or IsEmpty(v) Or IsNull(v) Then Exit Function
    If VarType(v) <> vbString Then
        If IsNumeric(v) Then Num = CDbl(v)
        Exit Function
    End If
    s = Replace(Replace(Trim(v), " ", ""), "$", "")
    If s = "" Then Exit Function
    pComa = InStrRev(s, ",")
    pPunto = InStrRev(s, ".")
    If pComa > 0 And pPunto > 0 Then
        If pComa > pPunto Then
            s = Replace(s, ".", "")
            s = Replace(s, ",", ".")
        Else
            s = Replace(s, ",", "")
        End If
    ElseIf pComa > 0 Then
        If Len(s) - pComa = 3 And InStr(s, ",") = pComa And pComa > 1 And Len(s) > 4 Then
            s = Replace(s, ",", "")          ' 1,234 -> miles
        Else
            s = Replace(s, ",", ".")
        End If
    End If
    On Error Resume Next
    Num = Val(s)
    On Error GoTo 0
End Function

Public Function SinCerosIzq(ByVal s As String) As String
    s = Trim(s)
    Do While Len(s) > 1 And Left(s, 1) = "0"
        s = Mid(s, 2)
    Loop
    If s = "0" Then s = ""
    SinCerosIzq = s
End Function

Public Function Contiene(ByVal texto As String, ByVal buscado As String) As Boolean
    If buscado = "" Then
        Contiene = True
    Else
        Contiene = InStr(1, texto, buscado, vbTextCompare) > 0
    End If
End Function

Public Function Rellenar(ByVal n As Double, ByVal ancho As Long) As String
    Dim s As String
    s = Format(n, "0")
    If Len(s) < ancho Then s = String(ancho - Len(s), "0") & s
    Rellenar = s
End Function

Public Function LetraParte(ByVal i As Long) As String
    ' 1 -> A, 2 -> B, ... 27 -> AA
    Dim s As String
    Do While i > 0
        s = Chr(65 + ((i - 1) Mod 26)) & s
        i = (i - 1) \ 26
    Loop
    LetraParte = s
End Function

Public Function Redondear(ByVal x As Double, Optional ByVal dec As Long = 2) As Double
    Redondear = Int(x * 10 ^ dec + 0.5) / 10 ^ dec
End Function

' ---------------------------------------------------------------------------------------------
'  Fechas
' ---------------------------------------------------------------------------------------------
' Acepta fechas reales, números de serie y textos "dd.mm.aaaa", "dd/mm/aaaa", "aaaa-mm-dd"
Public Function AFecha(ByVal v As Variant) As Variant
    Dim s As String, p() As String
    AFecha = Empty
    If IsError(v) Or IsEmpty(v) Or IsNull(v) Then Exit Function
    If VarType(v) = vbDate Then
        AFecha = CDate(Int(CDbl(v)))
        Exit Function
    End If
    If VarType(v) <> vbString Then
        If IsNumeric(v) Then
            If v > 20000 And v < 80000 Then AFecha = CDate(Int(CDbl(v)))
        End If
        Exit Function
    End If
    s = Trim(v)
    If Len(s) > 10 Then s = Left(s, 10)
    s = Replace(Replace(s, ".", "/"), "-", "/")
    p = Split(s, "/")
    If UBound(p) <> 2 Then Exit Function
    On Error GoTo malo
    If Len(p(0)) = 4 Then
        AFecha = DateSerial(CInt(p(0)), CInt(p(1)), CInt(p(2)))
    Else
        Dim anio As Integer
        anio = CInt(p(2))
        If anio < 100 Then anio = anio + 2000
        AFecha = DateSerial(anio, CInt(p(1)), CInt(p(0)))
    End If
    Exit Function
malo:
    AFecha = Empty
End Function

Public Function FechaTexto(ByVal v As Variant) As String
    Dim d As Variant
    d = AFecha(v)
    If IsEmpty(d) Then
        FechaTexto = Txt(v)
    Else
        FechaTexto = Format(d, "dd/mm/yyyy")
    End If
End Function

Public Function NombreDia(ByVal d As Date) As String
    NombreDia = Choose(Weekday(d, vbMonday), "Lunes", "Martes", "Miércoles", "Jueves", "Viernes", "Sábado", "Domingo")
End Function

Public Function NombreMes(ByVal m As Long) As String
    NombreMes = Choose(m, "Enero", "Febrero", "Marzo", "Abril", "Mayo", "Junio", "Julio", "Agosto", _
                       "Septiembre", "Octubre", "Noviembre", "Diciembre")
End Function

' "Lunes 24 De Agosto", como lo sugiere la aplicación en Día proyectado
Public Function DiaProyectadoTexto(ByVal d As Date) As String
    DiaProyectadoTexto = NombreDia(d) & " " & Day(d) & " De " & NombreMes(Month(d))
End Function

Public Function AhoraTexto() As String
    AhoraTexto = Format(Now, "dd/mm/yyyy hh:mm")
End Function

' ---------------------------------------------------------------------------------------------
'  Colores y estilos (paleta de la aplicación)
' ---------------------------------------------------------------------------------------------
Public Function ColorHex(ByVal h As String) As Long
    h = Replace(h, "#", "")
    ColorHex = RGB(CLng("&H" & Mid(h, 1, 2)), CLng("&H" & Mid(h, 3, 2)), CLng("&H" & Mid(h, 5, 2)))
End Function

Public Sub Rellenar_(ByVal rng As Range, ByVal hexColor As String)
    rng.Interior.Color = ColorHex(hexColor)
End Sub

Public Sub Bordes(ByVal rng As Range, Optional ByVal hexColor As String = "D9DEE3")
    Dim i As Long
    For i = 7 To 12
        With rng.Borders(i)
            .LineStyle = XL_CONTINUOUS
            .Weight = XL_THIN
            .Color = ColorHex(hexColor)
        End With
    Next i
End Sub

Public Sub BordesNegros(ByVal rng As Range)
    Bordes rng, "000000"
End Sub

Public Sub EstiloEncabezado(ByVal rng As Range)
    With rng
        .Interior.Color = ColorHex("2E7D32")
        .Font.Color = ColorHex("FFFFFF")
        .Font.Bold = True
        .Font.Size = 10
        .HorizontalAlignment = XL_CENTER
        .VerticalAlignment = XL_CENTER
        .WrapText = True
    End With
    Bordes rng, "1B5E20"
End Sub

Public Sub EstiloBanda(ByVal rng As Range, ByVal fondo As String, ByVal colorTexto As String)
    With rng
        .Interior.Color = ColorHex(fondo)
        .Font.Color = ColorHex(colorTexto)
        .Font.Bold = True
        .Font.Size = 11
        .VerticalAlignment = XL_CENTER
    End With
    rng.Rows(1).RowHeight = 22
End Sub

Public Sub EstiloTotal(ByVal rng As Range)
    With rng
        .Interior.Color = ColorHex("C5E0B4")
        .Font.Bold = True
        .Font.Color = ColorHex("1B5E20")
    End With
    Bordes rng, "A9D08E"
End Sub

Public Sub EstiloDatos(ByVal rng As Range)
    With rng
        .Font.Size = 10
        .VerticalAlignment = XL_CENTER
    End With
    Bordes rng, "E3E8EE"
End Sub

' Pastilla de estadística en la fila 3 (posición n = 1, 2, 3 ...), ocupa dos columnas desde B
Public Sub Pastilla(ByVal ws As Worksheet, ByVal n As Long, ByVal etiqueta As String, _
                    ByVal valor As String, Optional ByVal estilo As String = "total")
    Dim c As Long, rng As Range, fondo As String, letra As String
    c = 2 + (n - 1) * 2
    Set rng = ws.Range(ws.Cells(3, c), ws.Cells(3, c + 1))
    Select Case estilo
        Case "libre": fondo = "E0F2F1": letra = "0F766E"
        Case "ocupado": fondo = "FCE7F3": letra = "BE185D"
        Case "defectuoso": fondo = "FEE2E2": letra = "C62828"
        Case "disponible": fondo = "E8F5E9": letra = "2E7D32"
        Case "aviso": fondo = "FDEBC8": letra = "8A5A00"
        Case Else: fondo = "EEF2F7": letra = "374151"
    End Select
    rng.UnMerge
    rng.Merge
    rng.Value = etiqueta & ":  " & valor
    With rng
        .Interior.Color = ColorHex(fondo)
        .Font.Color = ColorHex(letra)
        .Font.Bold = True
        .Font.Size = 10
        .HorizontalAlignment = XL_CENTER
        .VerticalAlignment = XL_CENTER
    End With
End Sub

Public Sub LimpiarPastillas(ByVal ws As Worksheet)
    With ws.Range("B3:T3")
        .UnMerge
        .Clear
    End With
    ws.Rows(3).RowHeight = 24
End Sub

' Texto de aviso en la fila 5 (tipo: info, ok, error, aviso)
Public Sub Aviso(ByVal ws As Worksheet, ByVal texto As String, Optional ByVal tipo As String = "info", _
                 Optional ByVal fila As Long = 5)
    With ws.Cells(fila, 2)
        .Value = texto
        .Font.Bold = True
        .Font.Size = 10
        Select Case tipo
            Case "ok": .Font.Color = ColorHex("1B5E20")
            Case "error": .Font.Color = ColorHex("C62828")
            Case "aviso": .Font.Color = ColorHex("8A5A00")
            Case Else: .Font.Color = ColorHex("1565C0")
        End Select
    End With
End Sub

Public Function FmtKg(ByVal x As Double) As String
    FmtKg = Format(x, "#,##0.0") & " kg"
End Function

Public Function FmtPesos(ByVal x As Double) As String
    FmtPesos = "$ " & Format(x, "#,##0")
End Function

Public Function FmtNum(ByVal x As Double, Optional ByVal dec As Long = 0) As String
    If dec = 0 Then
        FmtNum = Format(x, "#,##0")
    Else
        FmtNum = Format(x, "#,##0." & String(dec, "0"))
    End If
End Function

' ---------------------------------------------------------------------------------------------
'  Mensajes (respetan el modo prueba)
' ---------------------------------------------------------------------------------------------
Public Function Msg(ByVal texto As String, Optional ByVal botones As Long = 0, _
                    Optional ByVal titulo As String = "Despacho") As Long
    gUltimoMensaje = texto
    If gModoPrueba Then
        If (botones And 7) = vbYesNo Or (botones And 7) = vbYesNoCancel Then
            If gRespuestaMsg = 0 Then Msg = vbYes Else Msg = gRespuestaMsg
        ElseIf (botones And 7) = vbOKCancel Then
            Msg = vbOK
        Else
            Msg = vbOK
        End If
        Registrar "Prueba", "Mensaje", Left(Replace(texto, vbLf, " / "), 250)
        Exit Function
    End If
    Msg = MsgBox(texto, botones, titulo & " " & TIPO_DESPACHO)
End Function

Public Function Pedir(ByVal texto As String, Optional ByVal titulo As String = "Despacho", _
                      Optional ByVal porDefecto As String = "") As String
    If gModoPrueba Then
        Pedir = gRespuestaTexto
        Exit Function
    End If
    Pedir = InputBox(texto, titulo & " " & TIPO_DESPACHO, porDefecto)
End Function

Public Sub Congelar(ByVal si As Boolean)
    On Error Resume Next
    Application.ScreenUpdating = Not si
    Application.EnableEvents = Not si
    gOcupado = si
    If Not si Then gHoraFinPintado = Timer
    If si Then
        Application.Cursor = 2
    Else
        Application.Cursor = -4143
    End If
End Sub

' ---------------------------------------------------------------------------------------------
'  Bitácora (lo que en la aplicación es la trazabilidad de acciones)
' ---------------------------------------------------------------------------------------------
Public Sub Registrar(ByVal modulo As String, ByVal accion As String, ByVal detalle As String)
    Dim ws As Worksheet, f As Long
    On Error Resume Next
    Set ws = Hoja(H_BITACORA)
    If ws Is Nothing Then Exit Sub
    f = UltimaFila(ws, 1) + 1
    If f < 2 Then f = 2
    ws.Cells(f, 1).Value = Now
    ws.Cells(f, 1).NumberFormat = "dd/mm/yyyy hh:mm"
    ws.Cells(f, 2).Value = NombreUsuario()
    ws.Cells(f, 3).Value = modulo
    ws.Cells(f, 4).Value = accion
    ws.Cells(f, 5).Value = detalle
End Sub

Public Function NombreUsuario() As String
    Dim s As String
    On Error Resume Next
    s = Txt(Hoja(H_PARAMETROS).Range(PAR_USUARIO).Value)
    If s = "" Then s = Application.UserName
    NombreUsuario = s
End Function

' ---------------------------------------------------------------------------------------------
'  Colecciones con clave (sustituto portátil de Scripting.Dictionary)
' ---------------------------------------------------------------------------------------------
Public Function CGet(ByVal col As Collection, ByVal k As String) As Long
    On Error GoTo no
    CGet = col("k" & k)
    Exit Function
no:
    CGet = 0
End Function

Public Function CTiene(ByVal col As Collection, ByVal k As String) As Boolean
    CTiene = CGet(col, k) <> 0
End Function

Public Sub CPut(ByVal col As Collection, ByVal k As String, ByVal valor As Long)
    ' Primero se intenta agregar (lo normal: clave nueva, sin error); solo si ya existe se reemplaza
    On Error Resume Next
    col.Add valor, "k" & k
    If Err.Number <> 0 Then
        Err.Clear
        col.Remove "k" & k
        col.Add valor, "k" & k
    End If
End Sub

' Agrega la clave solo si no existe (se queda el primer valor)
Public Sub CAgregar(ByVal col As Collection, ByVal k As String, ByVal valor As Long)
    On Error Resume Next
    col.Add valor, "k" & k
End Sub

' Agrega texto a una lista sin repetir (lista separada por vbLf)
Public Sub AgregarUnico(ByRef lista As String, ByVal s As String)
    If s = "" Then Exit Sub
    If InStr(1, vbLf & lista & vbLf, vbLf & s & vbLf, vbTextCompare) = 0 Then
        If lista = "" Then lista = s Else lista = lista & vbLf & s
    End If
End Sub

Public Function ContarLista(ByVal lista As String) As Long
    If lista = "" Then ContarLista = 0 Else ContarLista = UBound(Split(lista, vbLf)) + 1
End Function

' ---------------------------------------------------------------------------------------------
'  Ordenamiento: ordena idx() según claves() (texto) de menor a mayor. Quicksort no recursivo
'  profundo; las claves se arman con números rellenados para que el orden de texto sirva.
' ---------------------------------------------------------------------------------------------
Public Sub OrdenarIndices(ByRef idx() As Long, ByRef claves() As String, ByVal lo As Long, ByVal hi As Long)
    Dim i As Long, j As Long, p As String, t As Long
    If hi <= lo Then Exit Sub
    i = lo: j = hi
    p = claves(idx((lo + hi) \ 2))
    Do While i <= j
        Do While StrComp(claves(idx(i)), p, vbBinaryCompare) < 0
            i = i + 1
        Loop
        Do While StrComp(claves(idx(j)), p, vbBinaryCompare) > 0
            j = j - 1
        Loop
        If i <= j Then
            t = idx(i): idx(i) = idx(j): idx(j) = t
            i = i + 1: j = j - 1
        End If
    Loop
    If lo < j Then OrdenarIndices idx, claves, lo, j
    If i < hi Then OrdenarIndices idx, claves, i, hi
End Sub

Public Function ClaveOrden(ByVal s As String) As String
    ClaveOrden = UCase(Left(s & String(40, " "), 40))
End Function

' Marca de selección (columna A de las pantallas)
Public Function EstaMarcada(ByVal v As Variant) As Boolean
    Dim s As String
    s = UCase(Txt(v))
    EstaMarcada = (s = "X" Or s = "SI" Or s = "SÍ" Or s = "1" Or s = ChrW(10004))
End Function

Public Sub AlternarMarca(ByVal celda As Range)
    If EstaMarcada(celda.Value) Then
        celda.Value = ""
    Else
        celda.Value = "X"
    End If
    celda.HorizontalAlignment = XL_CENTER
    celda.Font.Bold = True
    celda.Font.Color = ColorHex("2E7D32")
End Sub

' ---------------------------------------------------------------------------------------------
'  Exportar e imprimir
' ---------------------------------------------------------------------------------------------
Public Function PedirRutaGuardar(ByVal nombreSugerido As String, ByVal filtro As String) As String
    Dim r As Variant
    If gModoPrueba Then
        PedirRutaGuardar = ""
        Exit Function
    End If
    r = Application.GetSaveAsFilename(nombreSugerido, filtro)
    If VarType(r) = vbBoolean Then
        PedirRutaGuardar = ""
    Else
        PedirRutaGuardar = CStr(r)
    End If
End Function

' Copia un rango (valores y formatos) a un libro nuevo y lo guarda como .xlsx
Public Sub ExportarRangoALibro(ByVal rng As Range, ByVal nombre As String)
    Dim ruta As String, wb As Workbook
    ruta = PedirRutaGuardar(nombre & " " & Format(Date, "yyyy-mm-dd") & ".xlsx", "Libro de Excel (*.xlsx), *.xlsx")
    If ruta = "" Then Exit Sub
    Application.ScreenUpdating = False
    Set wb = Workbooks.Add
    rng.Copy
    wb.Worksheets(1).Range("A1").PasteSpecial -4163     ' valores
    wb.Worksheets(1).Range("A1").PasteSpecial -4122     ' formatos
    Application.CutCopyMode = False
    wb.Worksheets(1).Name = Left(nombre, 31)
    wb.Worksheets(1).Columns.AutoFit
    Application.DisplayAlerts = False
    wb.SaveAs ruta, 51
    Application.DisplayAlerts = True
    wb.Close False
    Application.ScreenUpdating = True
    Registrar nombre, "Exportar Excel", ruta
    Msg "Archivo guardado en:" & vbLf & ruta, vbInformation
End Sub

Public Sub ExportarPDF(ByVal ws As Worksheet, ByVal nombre As String)
    Dim ruta As String
    ruta = PedirRutaGuardar(nombre & " " & Format(Date, "yyyy-mm-dd") & ".pdf", "PDF (*.pdf), *.pdf")
    If ruta = "" Then Exit Sub
    On Error GoTo fallo
    ws.ExportAsFixedFormat 0, ruta
    Registrar ws.Name, "Exportar PDF", ruta
    Msg "PDF guardado en:" & vbLf & ruta, vbInformation
    Exit Sub
fallo:
    Msg "No se pudo crear el PDF: " & Err.Description, vbExclamation
End Sub

Public Sub ConfigurarImpresion(ByVal ws As Worksheet, ByVal area As String, Optional ByVal horizontal As Boolean = True, _
                               Optional ByVal titulos As String = "")
    If ImpresionYaAplicada(ws, "C|" & area & "|" & horizontal & "|" & titulos) Then Exit Sub
    PausarImpresora True
    On Error Resume Next
    With ws.PageSetup
        .PaperSize = XL_PAPEL_CARTA
        .PrintArea = area
        If titulos <> "" Then .PrintTitleRows = titulos
        If horizontal Then .Orientation = 2 Else .Orientation = 1
        .Zoom = False
        .FitToPagesWide = 1
        .FitToPagesTall = False
        .CenterHorizontally = True
        .LeftMargin = Application.InchesToPoints(0.3)
        .RightMargin = Application.InchesToPoints(0.3)
        .TopMargin = Application.InchesToPoints(0.4)
        .BottomMargin = Application.InchesToPoints(0.4)
    End With
    PausarImpresora False
    Err.Clear
End Sub

' Excel habla con la impresora en CADA propiedad de PageSetup que se cambia (es lo que más demora al
' armar el Formato P, el Formato A y los documentos de ruta). Con la comunicación en pausa los cambios
' se mandan todos juntos al reanudarla. Excel 2010 o posterior; en otros programas no hace nada.
Public Sub PausarImpresora(ByVal pausar As Boolean)
    Dim app As Object
    On Error Resume Next
    Set app = Application
    app.PrintCommunication = Not pausar
    Err.Clear
End Sub

' True si esa misma configuración de impresión ya se le puso a la hoja en esta sesión (no hace falta repetirla);
' si no, la anota como aplicada.
Public Function ImpresionYaAplicada(ByVal ws As Worksheet, ByVal cfg As String) As Boolean
    Dim actual As String
    If colImpresion Is Nothing Then Set colImpresion = New Collection
    On Error Resume Next
    actual = colImpresion("k" & ws.Name)
    If actual = cfg Then
        ImpresionYaAplicada = True
    Else
        colImpresion.Remove "k" & ws.Name
        colImpresion.Add cfg, "k" & ws.Name
    End If
    Err.Clear
End Function

' Con los saltos de página visibles (quedan así después de imprimir o de la vista previa) Excel vuelve a
' calcular las páginas con cada cambio de la hoja, y eso hace muy lento rehacerla.
Public Sub SinSaltosDePagina(ByVal ws As Worksheet)
    On Error Resume Next
    If ws.DisplayPageBreaks Then ws.DisplayPageBreaks = False
    Err.Clear
End Sub
