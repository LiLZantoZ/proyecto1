Option Explicit
' =============================================================================================
'  modFormatoA — FORMATO A (registro de cargue), HOJA FORMATO A (impresión) e HISTORIAL
' =============================================================================================

Public Const FX_PLACA As String = "D6"
Public Const FX_COND As String = "G6"
Public Const FX_EMP As String = "K6"
Public Const FX_TIPO As String = "D7"
Public Const FX_AUD As String = "G7"
Public Const FX_MUELLE As String = "K7"
Public Const FX_FCARGUE As String = "D8"
Public Const FX_HINI As String = "G8"
Public Const FX_HFIN As String = "K8"
Public Const FX_HDESP As String = "D9"
Public Const FX_TCARGA As String = "G9"
Public Const FX_CARROC As String = "K9"
Public Const FX_PREC As String = "D10"
Public Const FX_TENT As String = "G10"
Public Const FX_TSAL As String = "K10"
Public Const FX_FPROG As String = "D11"
Public Const FX_OBS As String = "G11"
Public Const FX_EDIT As String = "D12"

Private Function ClaseFa(ByVal f As Long) As String
    ClaseFa = ClaseVehiculo(Txt(faArr(f, FA_TIPO)), Txt(faArr(f, FA_PLACA)), Txt(faArr(f, FA_ZONA)))
End Function

Private Function IdsMarcados(ByVal ws As Worksheet, ByVal filaIni As Long) As String
    Dim f As Long, ult As Long, k As String, s As String
    ult = UltimaFila(ws, COL_CLAVE)
    For f = filaIni To ult
        k = Txt(ws.Cells(f, COL_CLAVE).Value)
        If Left(k, 2) = "F|" And EstaMarcada(ws.Cells(f, 1).Value) Then AgregarUnico s, Mid(k, 3)
    Next f
    IdsMarcados = s
End Function

' ---------------------------------------------------------------------------------------------
'  Lista de Formatos A vigentes
'   A Sel | B N.º | C Placa | D Número Clientes | E N° de Factura | F Nombre del Cliente
'   G Pedidos | H Peso | I Cajas | J Registrado | K Observaciones
' ---------------------------------------------------------------------------------------------
Public Sub RenderFormatoA()
    Dim ws As Worksheet, i As Long, j As Long, f As Long, id As Long, nPed As Long, peso As Double, cajas As Double
    Dim vig As Long, pesoTot As Double, pedTot As Long, filtro As String, texto As String, ok As Boolean
    Set ws = Hoja(H_FORMATO_A)
    Congelar True
    On Error GoTo fin
    CargarModelo
    ActualizarListas
    LimpiarDesde ws, FD_FA
    LimpiarPastillas ws
    filtro = Txt(ws.Range("K12").Value)
    f = FD_FA
    For i = nFa To 1 Step -1
        If Not FaAnulado(i) Then
            id = CLng(Num(faArr(i, FA_ID)))
            nPed = 0: peso = 0: cajas = 0: texto = Txt(faArr(i, FA_PLACA)) & " " & ClaseFa(i)
            For j = 1 To nDt
                If CLng(Num(dtArr(j, DT_ID))) = id Then
                    nPed = nPed + 1
                    peso = peso + Num(dtArr(j, DT_PESO))
                    cajas = cajas + Num(dtArr(j, DT_CAJAS))
                    texto = texto & " " & Txt(dtArr(j, DT_REF)) & " " & Txt(dtArr(j, DT_CLIENTE))
                End If
            Next j
            ok = (filtro = "") Or Contiene(texto, filtro)
            If ok Then
                vig = vig + 1
                pesoTot = pesoTot + peso
                pedTot = pedTot + nPed
                ws.Cells(f, 2).Value = id
                ws.Cells(f, 3).Value = IIf(EsNacionales(), ClaseFa(i), Txt(faArr(i, FA_PLACA)))
                ws.Cells(f, 4).Value = nPed & " cliente(s)"
                ws.Cells(f, 7).Value = nPed
                ws.Cells(f, 8).Value = peso
                ws.Cells(f, 9).Value = cajas
                ws.Cells(f, 10).Value = faArr(i, FA_FREG)
                ws.Cells(f, 11).Value = Txt(faArr(i, FA_OBS))
                ws.Cells(f, COL_CLAVE).Value = "F|" & id
                With ws.Range(ws.Cells(f, 1), ws.Cells(f, 11))
                    .Interior.Color = ColorHex("E8F5E9")
                    .Font.Bold = True
                    .Font.Size = 10
                End With
                Bordes ws.Range(ws.Cells(f, 1), ws.Cells(f, 11)), "C5E0B4"
                ws.Cells(f, 1).HorizontalAlignment = XL_CENTER
                ws.Cells(f, 8).NumberFormat = "#,##0.0"
                ws.Cells(f, 9).NumberFormat = "#,##0"
                ws.Cells(f, 10).NumberFormat = "dd/mm/yyyy hh:mm"
                f = f + 1
                For j = 1 To nDt
                    If CLng(Num(dtArr(j, DT_ID))) = id Then
                        ws.Cells(f, 4).Value = dtArr(j, DT_CONSEC)
                        ws.Cells(f, 5).Value = Txt(dtArr(j, DT_REF)) & IIf(Txt(dtArr(j, DT_PARTE)) <> "", "-" & Txt(dtArr(j, DT_PARTE)), "")
                        ws.Cells(f, 6).Value = Txt(dtArr(j, DT_CLIENTE))
                        ws.Cells(f, 8).Value = Num(dtArr(j, DT_PESO))
                        ws.Cells(f, 9).Value = Num(dtArr(j, DT_CAJAS))
                        ws.Cells(f, COL_CLAVE).Value = "f|" & id
                        EstiloDatos ws.Range(ws.Cells(f, 1), ws.Cells(f, 11))
                        ws.Cells(f, 4).HorizontalAlignment = XL_CENTER
                        ws.Cells(f, 8).NumberFormat = "#,##0.0"
                        ws.Cells(f, 9).NumberFormat = "#,##0"
                        f = f + 1
                    End If
                Next j
            End If
        End If
    Next i
    If vig = 0 Then
        ws.Cells(FD_FA, 2).Value = "No hay Formatos A vigentes. Elija una placa programada en el panel y pulse «Crear Formato A»."
        ws.Cells(FD_FA, 2).Font.Italic = True
    End If
    Pastilla ws, 1, "Formatos A", FmtNum(CDbl(vig))
    Pastilla ws, 2, "Pedidos", FmtNum(CDbl(pedTot)), "libre"
    Pastilla ws, 3, "Peso", FmtKg(pesoTot), "disponible"
    Pastilla ws, 4, "Placas programadas", FmtNum(CDbl(ContarLista(PlacasProgramadas()))), "total"
    If Txt(ws.Range(FX_EDIT).Value) <> "" Then
        Aviso ws, "Editando el Formato A N.º " & Txt(ws.Range(FX_EDIT).Value) & ": solo se cambian Fecha de programación y Observaciones. Pulse «Guardar cambios».", "aviso"
    Else
        Aviso ws, "Nuevo Formato A: llene el panel (solo la placa es obligatoria) y pulse «Crear Formato A». Se congela con lo programado en ese momento."
    End If
fin:
    If Err.Number <> 0 Then gErrTxt = Err.Description & " (" & Err.Number & ")" Else gErrTxt = ""
    Congelar False
    If gErrTxt <> "" Then Msg "Error al mostrar Formato A: " & gErrTxt, vbExclamation
End Sub

Public Sub LimpiarPanelFA()
    Dim ws As Worksheet, c As Variant
    Set ws = Hoja(H_FORMATO_A)
    Application.EnableEvents = False
    For Each c In Array(FX_PLACA, FX_COND, FX_EMP, FX_TIPO, FX_AUD, FX_MUELLE, FX_FCARGUE, FX_HINI, FX_HFIN, _
                        FX_HDESP, FX_TCARGA, FX_CARROC, FX_PREC, FX_TENT, FX_TSAL, FX_FPROG, FX_OBS, FX_EDIT)
        ws.Range(c).Value = ""
    Next c
    Application.EnableEvents = True
    RenderFormatoA
End Sub

Private Function ValorFX(ByVal ws As Worksheet, ByVal celda As String) As Variant
    Dim v As Variant
    v = ws.Range(celda).Value
    If IsEmpty(v) Then
        ValorFX = ""
    ElseIf VarType(v) = vbString Then
        ValorFX = Trim(v)
    Else
        ValorFX = v
    End If
End Function

Public Sub CrearFormatoA()
    Dim ws As Worksheet, placa As String, i As Long, k As Long, id As Long, n As Long, conFa As String
    Dim wf As Worksheet, wd As Worksheet, wpr As Worksheet, fila As Long, tipo As String, zona As String
    Dim comp As Double, sal As Double, idx() As Long, claves() As String, j As Long, fprog As Variant
    Set ws = Hoja(H_FORMATO_A)
    CargarModelo
    If Txt(ws.Range(FX_EDIT).Value) <> "" Then
        Msg "El panel está en modo edición (Formato A N.º " & Txt(ws.Range(FX_EDIT).Value) & "). Pulse «Limpiar panel» para crear uno nuevo.", vbExclamation
        Exit Sub
    End If
    placa = NormPlaca(ws.Range(FX_PLACA).Value)
    If placa = "" Then
        Msg "Hay que elegir una placa.", vbExclamation
        Exit Sub
    End If
    For i = 1 To nP
        If P(i).placa = placa Then
            n = n + 1
            If tipo = "" Then tipo = P(i).tipoV
            If zona = "" Then zona = P(i).zonaDest
            If P(i).faId > 0 Then AgregarUnico conFa, P(i).ref & " (N.º " & P(i).faId & ")"
        End If
    Next i
    If n = 0 Then
        Msg "Esa placa no tiene pedidos programados en este momento.", vbExclamation
        Exit Sub
    End If
    If conFa <> "" Then
        If Msg("Estos pedidos ya tienen un Formato A vigente:" & vbLf & conFa & vbLf & vbLf & "¿Crear otro de todas formas?", vbYesNo + vbQuestion) <> vbYes Then Exit Sub
    End If
    If Txt(ws.Range(FX_TIPO).Value) <> "" Then tipo = Txt(ws.Range(FX_TIPO).Value)
    If Not EsNacionales() Then zona = ""
    id = SiguienteIdFa()
    Congelar True
    Set wf = Hoja(H_BD_FA)
    fila = UltimaFilaTabla(wf, FA_N) + 1
    If fila < 2 Then fila = 2
    wf.Cells(fila, FA_ID).Value = id
    wf.Cells(fila, FA_PLACA).NumberFormat = "@"
    wf.Cells(fila, FA_PLACA).Value = placa
    wf.Cells(fila, FA_TIPO).Value = tipo
    wf.Cells(fila, FA_ZONA).Value = zona
    wf.Cells(fila, FA_CONDUCTOR).Value = ValorFX(ws, FX_COND)
    wf.Cells(fila, FA_EMPRESA).Value = ValorFX(ws, FX_EMP)
    wf.Cells(fila, FA_PROCESO).Value = "AUDITOR"
    wf.Cells(fila, FA_AUDITOR).Value = ValorFX(ws, FX_AUD)
    fprog = AFecha(ws.Range(FX_FPROG).Value)
    If IsEmpty(fprog) Then fprog = Date
    wf.Cells(fila, FA_FPROG).Value = fprog
    wf.Cells(fila, FA_FCARGUE).Value = AFecha(ws.Range(FX_FCARGUE).Value)
    wf.Cells(fila, FA_HINI).Value = ValorFX(ws, FX_HINI)
    wf.Cells(fila, FA_HFIN).Value = ValorFX(ws, FX_HFIN)
    wf.Cells(fila, FA_HDESP).Value = ValorFX(ws, FX_HDESP)
    wf.Cells(fila, FA_TCARGA).Value = UCase(ValorFX(ws, FX_TCARGA))
    If Txt(wf.Cells(fila, FA_TCARGA).Value) = "" Then wf.Cells(fila, FA_TCARGA).Value = IIf(EsNacionales(), "NACIONAL", "LOCAL")
    wf.Cells(fila, FA_CARROC).Value = UCase(ValorFX(ws, FX_CARROC))
    wf.Cells(fila, FA_PRECINTOS).Value = UCase(ValorFX(ws, FX_PREC))
    wf.Cells(fila, FA_TENT).Value = ValorFX(ws, FX_TENT)
    wf.Cells(fila, FA_TSAL).Value = ValorFX(ws, FX_TSAL)
    wf.Cells(fila, FA_MUELLE).Value = ValorFX(ws, FX_MUELLE)
    wf.Cells(fila, FA_OBS).Value = ValorFX(ws, FX_OBS)
    wf.Cells(fila, FA_FREG).Value = Now
    wf.Cells(fila, FA_ANULADO).Value = "NO"
    wf.Range(wf.Cells(fila, FA_FPROG), wf.Cells(fila, FA_FCARGUE)).NumberFormat = "dd/mm/yyyy"
    wf.Cells(fila, FA_FREG).NumberFormat = "dd/mm/yyyy hh:mm"
    ' Detalle por pedido y productos, congelados (en orden de consecutivo)
    ReDim idx(1 To nP)
    ReDim claves(1 To nP)
    For i = 1 To nP
        idx(i) = i
        claves(i) = Rellenar(CDbl(P(i).consec), 6) & ClaveOrdenPedido(i)
    Next i
    OrdenarIndices idx, claves, 1, nP
    Set wd = Hoja(H_BD_FA_DET)
    Set wpr = Hoja(H_BD_FA_PROD)
    For j = 1 To nP
        i = idx(j)
        If P(i).placa = placa Then
            AgregarFila wd, DT_N, Array(id, P(i).ref, P(i).parte, IIf(P(i).consec > 0, P(i).consec, ""), P(i).codCli, _
                                       P(i).cliente, P(i).municipio, Redondear(P(i).peso, 3), Redondear(P(i).cajas, 3))
            For k = 1 To nL
                If L(k).ped = i Then
                    CalcularEstibas k, comp, sal
                    AgregarFila wpr, FP_N, Array(id, P(i).ref, P(i).parte, IIf(P(i).consec > 0, P(i).consec, ""), L(k).mat, _
                                                 L(k).ean, L(k).texto, L(k).lote, VencimientoDe(L(k).mat), UbicacionTexto(L(k).mat), _
                                                 L(k).cant, Redondear(L(k).cajas, 3), comp, Redondear(sal, 3))
                End If
            Next k
        End If
    Next j
    Congelar False
    Registrar "Formato A", "Crear", "N.º " & id & " · " & placa & " · " & n & " pedido(s)"
    LimpiarPanelFA
    Msg "Formato A N.º " & id & " registrado para " & placa & " con " & n & " pedido(s)." & vbLf & _
        "Use «Ver / Imprimir» para sacar la hoja.", vbInformation
End Sub

Public Sub EditarFormatoA()
    Dim ws As Worksheet, ids As String, f As Long
    Set ws = Hoja(H_FORMATO_A)
    ids = IdsMarcados(ws, FD_FA)
    If ids = "" Or InStr(ids, vbLf) > 0 Then
        Msg "Marque con X un solo Formato A (la fila verde) para editarlo.", vbExclamation
        Exit Sub
    End If
    CargarFormatosA
    f = CGet(colFaId, ids)
    If f = 0 Then Exit Sub
    Application.EnableEvents = False
    ws.Range(FX_EDIT).Value = ids
    ws.Range(FX_PLACA).Value = Txt(faArr(f, FA_PLACA))
    ws.Range(FX_FPROG).Value = faArr(f, FA_FPROG)
    ws.Range(FX_FPROG).NumberFormat = "dd/mm/yyyy"
    ws.Range(FX_OBS).Value = Txt(faArr(f, FA_OBS))
    Application.EnableEvents = True
    RenderFormatoA
End Sub

Public Sub GuardarCambiosFormatoA()
    Dim ws As Worksheet, id As String, f As Long, wf As Worksheet, fprog As Variant
    Set ws = Hoja(H_FORMATO_A)
    id = Txt(ws.Range(FX_EDIT).Value)
    If id = "" Then
        Msg "Primero marque un Formato A y pulse «Editar seleccionado».", vbExclamation
        Exit Sub
    End If
    CargarFormatosA
    f = CGet(colFaId, id)
    If f = 0 Then
        Msg "No se encontró el Formato A N.º " & id & ".", vbExclamation
        Exit Sub
    End If
    fprog = AFecha(ws.Range(FX_FPROG).Value)
    If IsEmpty(fprog) Then
        Msg "La fecha de programación no es válida (use dd/mm/aaaa).", vbExclamation
        Exit Sub
    End If
    Set wf = Hoja(H_BD_FA)
    wf.Cells(f + 1, FA_FPROG).Value = fprog
    wf.Cells(f + 1, FA_FPROG).NumberFormat = "dd/mm/yyyy"
    wf.Cells(f + 1, FA_OBS).Value = ValorFX(ws, FX_OBS)
    Registrar "Formato A", "Editar", "N.º " & id
    LimpiarPanelFA
    Aviso ws, "Formato A N.º " & id & " actualizado.", "ok"
End Sub

Public Sub EliminarFormatoA()
    Dim ws As Worksheet, ids As String, arr() As String, i As Long, f As Long, wf As Worksheet
    Set ws = Hoja(H_FORMATO_A)
    ids = IdsMarcados(ws, FD_FA)
    If ids = "" Then
        Msg "Marque con X el Formato A que quiere eliminar.", vbExclamation
        Exit Sub
    End If
    If Msg("¿Eliminar " & ContarLista(ids) & " Formato(s) A (N.º " & Replace(ids, vbLf, ", ") & ")?" & vbLf & _
           "Queda en el Historial marcado como Eliminado y se puede recuperar con «Rehacer flujo».", vbYesNo + vbExclamation) <> vbYes Then Exit Sub
    CargarFormatosA
    Set wf = Hoja(H_BD_FA)
    arr = Split(ids, vbLf)
    For i = 0 To UBound(arr)
        f = CGet(colFaId, arr(i))
        If f > 0 Then
            wf.Cells(f + 1, FA_ANULADO).Value = "SI"
            wf.Cells(f + 1, FA_FANUL).Value = Now
            wf.Cells(f + 1, FA_FANUL).NumberFormat = "dd/mm/yyyy hh:mm"
        End If
    Next i
    Registrar "Formato A", "Eliminar", "N.º " & Replace(ids, vbLf, ", ")
    RenderFormatoA
End Sub

Private Function IdParaVer(ByVal ws As Worksheet, ByVal filaIni As Long) As String
    Dim ids As String
    ids = IdsMarcados(ws, filaIni)
    If ids = "" And ws.Name = H_FORMATO_A Then ids = Txt(ws.Range(FX_EDIT).Value)
    If ids = "" Or InStr(ids, vbLf) > 0 Then
        Msg "Marque con X un solo Formato A (la fila verde).", vbExclamation
        IdParaVer = ""
    Else
        IdParaVer = ids
    End If
End Function

Public Sub VerFormatoA()
    Dim id As String
    id = IdParaVer(Hoja(H_FORMATO_A), FD_FA)
    If id <> "" Then ConstruirHojaFA CLng(id), True
End Sub

Public Sub PdfFormatoA()
    Dim id As String
    id = IdParaVer(Hoja(H_FORMATO_A), FD_FA)
    If id = "" Then Exit Sub
    ConstruirHojaFA CLng(id), False
    ExportarPDF Hoja(H_HOJA_FA), "Formato A " & id
End Sub

Public Sub VerFormatoAHistorial()
    Dim id As String
    id = IdParaVer(Hoja(H_HISTORIAL), FD_HIST)
    If id <> "" Then ConstruirHojaFA CLng(id), True
End Sub

' ---------------------------------------------------------------------------------------------
'  HOJA FORMATO A (NG-F-LOG-011 v002) — columnas A..L
' ---------------------------------------------------------------------------------------------
Private Sub Caja(ByVal ws As Worksheet, ByVal rango As String, ByVal valor As Variant, ByVal rotulo As Boolean, _
                 Optional ByVal tam As Long = 9, Optional ByVal izquierda As Boolean = False)
    Dim r As Range
    Set r = ws.Range(rango)
    r.Merge
    r.Cells(1, 1).Value = valor
    With r
        .Font.Name = "Arial"
        .Font.Size = tam
        .Font.Bold = rotulo
        .WrapText = True
        .VerticalAlignment = XL_CENTER
        If izquierda Then .HorizontalAlignment = XL_LEFT Else .HorizontalAlignment = XL_CENTER
        If rotulo Then .Interior.Color = ColorHex("E2EFDA")
    End With
    BordesNegros r
End Sub

Public Sub ConstruirHojaFA(ByVal id As Long, ByVal mostrar As Boolean)
    Dim ws As Worksheet, f As Long, i As Long, j As Long, fila As Long, carroc As String, tP As Double, tC As Double
    Dim tEnt As String, tSal As String, grupo As String, sE As Double, sS As Double, sU As Double, temp As String
    Dim preguntas As Variant, actividades As Variant
    CargarFormatosA
    f = CGet(colFaId, CStr(id))
    If f = 0 Then
        Msg "No se encontró el Formato A N.º " & id, vbExclamation
        Exit Sub
    End If
    Set ws = Hoja(H_HOJA_FA)
    Congelar True
    On Error GoTo fin
    ws.Cells.UnMerge
    ws.Range("A5:L400").Clear
    ws.Range("C1:L4").Clear
    ws.Cells.Font.Name = "Arial"
    ' Encabezado (el logo está fijo en A1:B3)
    Caja ws, "C1:J2", "PREPARACIÓN DE CARGUE Y DESPACHO DE PRODUCTO TERMINADO", True, 13
    Caja ws, "C3:J3", "FORMATO A · DESPACHO " & UCase(TIPO_DESPACHO) & "   ·   N.º " & id & IIf(FaAnulado(f), "   ·   ELIMINADO", ""), False, 9
    Caja ws, "K1:L1", "Código: NG-F-LOG-011", False, 8
    Caja ws, "K2:L2", "Versión: 002", False, 8
    Caja ws, "K3:L3", "Página 1 de 1", False, 8
    ws.Range("C1:J2").Interior.Color = ColorHex("2E7D32")
    ws.Range("C1:J2").Font.Color = ColorHex("FFFFFF")
    ' Datos del cargue
    Caja ws, "A5:B5", "PROCESO", True
    Caja ws, "C5:D5", Txt(faArr(f, FA_PROCESO)), False
    Caja ws, "E5:F5", "FECHA DE PROGRAMACION", True
    Caja ws, "G5:H5", FechaTexto(faArr(f, FA_FPROG)), False
    Caja ws, "I5:J5", "CODIGO DEL VEHICULO", True
    Caja ws, "K5:L5", "", False
    Caja ws, "A6:B6", "FECHA DE CARGUE AA/MM/DD", True
    If IsEmpty(AFecha(faArr(f, FA_FCARGUE))) Then
        Caja ws, "C6:D6", "", False
    Else
        Caja ws, "C6:D6", Format(AFecha(faArr(f, FA_FCARGUE)), "yy/mm/dd"), False
    End If
    Caja ws, "E6:F6", "HORA INICIO DE CARGUE", True
    Caja ws, "G6:H6", HoraTexto(faArr(f, FA_HINI)), False
    Caja ws, "I6:J6", "HORA FIN DE CARGUE", True
    Caja ws, "K6:L6", HoraTexto(faArr(f, FA_HFIN)), False
    Caja ws, "A7:B7", "HORA DE DESPACHO", True
    Caja ws, "C7:D7", HoraTexto(faArr(f, FA_HDESP)), False
    Caja ws, "E7:F7", "CONDUCTOR", True
    Caja ws, "G7:H7", Txt(faArr(f, FA_CONDUCTOR)), False
    Caja ws, "I7:J7", "EMPRESA TRANSPORTADORA", True
    Caja ws, "K7:L7", Txt(faArr(f, FA_EMPRESA)), False
    Caja ws, "A8:B9", "CLASE DE VEHICULO", True
    Caja ws, "C8:H9", ClaseFa(f), False, 18
    ws.Range("C8").Font.Bold = True
    Caja ws, "I8:J8", "PLACA VEHÍCULO", True
    Caja ws, "K8:L8", "", False
    Caja ws, "I9:J9", "TIPO DE VEHÍCULO", True
    Caja ws, "K9:L9", "", False
    Caja ws, "A10:B10", "TIPO DE CARGUE", True
    Caja ws, "C10:D10", Txt(faArr(f, FA_TCARGA)), False
    Caja ws, "E10:F10", "PRECINTOS", True
    Caja ws, "G10:H10", Txt(faArr(f, FA_PRECINTOS)), False
    Caja ws, "I10:J10", "MUELLE DE CARGUE", True
    Caja ws, "K10:L10", Txt(faArr(f, FA_MUELLE)), False
    tEnt = Txt(faArr(f, FA_TENT)): tSal = Txt(faArr(f, FA_TSAL))
    If tEnt <> "" Or tSal <> "" Then temp = tEnt & " / " & tSal
    Caja ws, "A11:B11", "TEMPERATURA ENTRADA / SALIDA", True
    Caja ws, "C11:D11", temp, False
    Caja ws, "E11:F11", "TIPO DE CARROCERIA", True
    carroc = UCase(Txt(faArr(f, FA_CARROC)))
    Caja ws, "G11:L11", "ESTACAS (" & IIf(carroc = "ESTACAS", "X", " ") & ")   -   FURGON (" & IIf(carroc = "FURGON" Or carroc = "FURGÓN", "X", " ") & ")", False
    ws.Rows("5:11").RowHeight = 24
    ws.Rows("8:9").RowHeight = 26

    ' Pedidos del cargue
    fila = 13
    Caja ws, "A" & fila & ":A" & fila, "NÚMERO CLIENTES", True
    Caja ws, "B" & fila & ":C" & fila, "N° DE FACTURA", True
    Caja ws, "D" & fila & ":G" & fila, "NOMBRE DEL CLIENTE", True
    Caja ws, "H" & fila & ":I" & fila, "DESTINO", True
    Caja ws, "J" & fila & ":K" & fila, "PESO", True
    Caja ws, "L" & fila & ":L" & fila, "CAJAS", True
    ws.Rows(fila).RowHeight = 26
    fila = fila + 1
    For i = 1 To nDt
        If CLng(Num(dtArr(i, DT_ID))) = id Then
            Caja ws, "A" & fila & ":A" & fila, dtArr(i, DT_CONSEC), False
            Caja ws, "B" & fila & ":C" & fila, Txt(dtArr(i, DT_REF)) & IIf(Txt(dtArr(i, DT_PARTE)) <> "", "-" & Txt(dtArr(i, DT_PARTE)), ""), False
            Caja ws, "D" & fila & ":G" & fila, Txt(dtArr(i, DT_CLIENTE)), False, 9, True
            Caja ws, "H" & fila & ":I" & fila, Txt(dtArr(i, DT_DESTINO)), False, 9, True
            Caja ws, "J" & fila & ":K" & fila, Format(Num(dtArr(i, DT_PESO)), "#,##0.0"), False
            Caja ws, "L" & fila & ":L" & fila, Format(Num(dtArr(i, DT_CAJAS)), "#,##0"), False
            tP = tP + Num(dtArr(i, DT_PESO))
            tC = tC + Num(dtArr(i, DT_CAJAS))
            fila = fila + 1
        End If
    Next i
    Caja ws, "A" & fila & ":G" & fila, "", False
    Caja ws, "H" & fila & ":I" & fila, "TOTAL CAJAS", True
    Caja ws, "J" & fila & ":K" & fila, Format(tC, "#,##0"), False
    Caja ws, "L" & fila & ":L" & fila, "", False
    fila = fila + 1
    Caja ws, "A" & fila & ":G" & fila, "", False
    Caja ws, "H" & fila & ":I" & fila, "TOTAL PESO", True
    Caja ws, "J" & fila & ":K" & fila, Format(tP, "#,##0.0"), False
    Caja ws, "L" & fila & ":L" & fila, "", False
    fila = fila + 2

    ' Detalle de productos por cliente
    Caja ws, "A" & fila & ":L" & fila, "DETALLE DE PRODUCTOS POR CLIENTE", True, 10
    ws.Range("A" & fila).Interior.Color = ColorHex("B4E5A2")
    fila = fila + 1
    Caja ws, "A" & fila, "CLIENTE", True, 8
    Caja ws, "B" & fila, "SKU", True, 8
    Caja ws, "C" & fila, "EAN", True, 8
    Caja ws, "D" & fila & ":E" & fila, "TEXTO", True, 8
    Caja ws, "F" & fila, "LOTE", True, 8
    Caja ws, "G" & fila, "FECHA DE VENCIMIENTO", True, 8
    Caja ws, "H" & fila, "UBICACIÓN", True, 8
    Caja ws, "I" & fila & ":J" & fila, "CAJAS X ESTIBAS", True, 8
    Caja ws, "K" & fila, "CAJAS SALDOS", True, 8
    Caja ws, "L" & fila, "UND X FACTURAR", True, 8
    ws.Rows(fila).RowHeight = 26
    fila = fila + 1
    grupo = Chr(1)
    For i = 1 To nFp
        If CLng(Num(fpArr(i, FP_ID))) = id Then
            If grupo <> Chr(1) And grupo <> Txt(fpArr(i, FP_CONSEC)) & "|" & Txt(fpArr(i, FP_REF)) Then
                fila = TotalClienteFA(ws, fila, grupo, sE, sS, sU)
                sE = 0: sS = 0: sU = 0
            End If
            grupo = Txt(fpArr(i, FP_CONSEC)) & "|" & Txt(fpArr(i, FP_REF))
            Caja ws, "A" & fila, fpArr(i, FP_CONSEC), False, 8
            Caja ws, "B" & fila, Txt(fpArr(i, FP_MAT)), False, 8
            Caja ws, "C" & fila, Txt(fpArr(i, FP_EAN)), False, 8
            Caja ws, "D" & fila & ":E" & fila, Txt(fpArr(i, FP_TEXTO)), False, 8, True
            Caja ws, "F" & fila, Txt(fpArr(i, FP_LOTE)), False, 8
            Caja ws, "G" & fila, FechaTexto(fpArr(i, FP_FVENC)), False, 8
            Caja ws, "H" & fila, Txt(fpArr(i, FP_UBIC)), False, 8
            Caja ws, "I" & fila & ":J" & fila, Format(Num(fpArr(i, FP_CEST)), "#,##0"), False, 8
            Caja ws, "K" & fila, Format(Num(fpArr(i, FP_CSAL)), "#,##0.##"), False, 8
            Caja ws, "L" & fila, Format(Num(fpArr(i, FP_UNID)), "#,##0"), False, 8
            sE = sE + Num(fpArr(i, FP_CEST)): sS = sS + Num(fpArr(i, FP_CSAL)): sU = sU + Num(fpArr(i, FP_UNID))
            fila = fila + 1
        End If
    Next i
    If grupo <> Chr(1) Then fila = TotalClienteFA(ws, fila, grupo, sE, sS, sU)
    fila = fila + 1

    ' Personal responsable de cargue
    Caja ws, "A" & fila & ":L" & fila, "PERSONAL RESPONSABLE DE CARGUE", True, 10
    ws.Range("A" & fila).Interior.Color = ColorHex("B4E5A2")
    fila = fila + 1
    Caja ws, "A" & fila & ":C" & fila, "ACTIVIDAD", True, 8
    Caja ws, "D" & fila & ":F" & fila, "NOMBRE", True, 8
    Caja ws, "G" & fila & ":H" & fila, "FIRMA", True, 8
    Caja ws, "I" & fila & ":J" & fila, "CARGO", True, 8
    Caja ws, "K" & fila & ":L" & fila, "OBSERVACIONES - CAJAS", True, 8
    fila = fila + 1
    actividades = Array("HACER PICKING", "CARGUE DE VEHICULO / AUDITOR 1", "AUDITOR 2", "LLENADO DE VEHICULO", "CUBICACION", _
                        "REGISTRO FOTOGRAFICO", "INSTALACION SISTEMA SUJECION", "VERIFICAR INTRUCCIONES / CONTEO", _
                        "VERIFICAR CARGUE / ALMACENISTA")
    For j = 0 To UBound(actividades)
        Caja ws, "A" & fila & ":C" & fila, actividades(j), False, 8, True
        Caja ws, "D" & fila & ":F" & fila, IIf(j = 1, Txt(faArr(f, FA_AUDITOR)), ""), False, 8
        Caja ws, "G" & fila & ":H" & fila, "", False, 8
        Caja ws, "I" & fila & ":J" & fila, "", False, 8
        Caja ws, "K" & fila & ":L" & fila, "", False, 8
        ws.Rows(fila).RowHeight = 20
        fila = fila + 1
    Next j
    fila = fila + 1

    ' Verificación higiénico sanitaria
    Caja ws, "A" & fila & ":L" & fila, "VERIFICACIÓN HIGIÉNICO SANITARIA DEL VEHÍCULO", True, 10
    ws.Range("A" & fila).Interior.Color = ColorHex("B4E5A2")
    fila = fila + 1
    Caja ws, "A" & fila & ":J" & fila, "ASPECTO A VERIFICAR", True, 8
    Caja ws, "K" & fila, "SI", True, 8
    Caja ws, "L" & fila, "NO", True, 8
    fila = fila + 1
    preguntas = Array("¿El vehículo se encuentra limpio, sin olores extraños ni residuos de cargas anteriores?", _
                      "¿El piso, paredes y techo de la carrocería están en buen estado (sin huecos ni filtraciones)?", _
                      "¿El vehículo está libre de plagas o evidencia de ellas?", _
                      "¿La carrocería cierra correctamente y permite instalar los precintos?", _
                      "¿El vehículo transporta únicamente producto apto para alimentos (sin químicos ni tóxicos)?", _
                      "¿Se cuenta con estibas o separadores limpios y en buen estado?", _
                      "¿El conductor porta la dotación limpia y adecuada?", _
                      "¿La temperatura de la carrocería es la adecuada para el producto?")
    For j = 0 To UBound(preguntas)
        Caja ws, "A" & fila & ":J" & fila, (j + 1) & ". " & preguntas(j), False, 8, True
        Caja ws, "K" & fila, "", False, 8
        Caja ws, "L" & fila, "", False, 8
        ws.Rows(fila).RowHeight = 20
        fila = fila + 1
    Next j
    Caja ws, "A" & fila & ":J" & fila, "¿El vehículo es APTO para el cargue de producto terminado?", True, 8, True
    Caja ws, "K" & fila, "", False, 8
    Caja ws, "L" & fila, "", False, 8
    fila = fila + 2
    Caja ws, "A" & fila & ":E" & (fila + 2), "", False
    Caja ws, "H" & fila & ":L" & (fila + 2), "", False
    fila = fila + 3
    Caja ws, "A" & fila & ":E" & fila, "Firma Conductor", True, 8
    Caja ws, "H" & fila & ":L" & fila, "Firma responsable del cargue", True, 8
    fila = fila + 2
    Caja ws, "A" & fila & ":L" & fila, "OBSERVACIONES", True, 9
    fila = fila + 1
    Caja ws, "A" & fila & ":L" & (fila + 2), Txt(faArr(f, FA_OBS)), False, 9, True
    ws.Range("A" & fila).VerticalAlignment = -4160
    fila = fila + 3
    ConfigurarImpresion ws, "$A$1:$L$" & fila, False
    Congelar False
    Registrar "Formato A", "Ver / Imprimir", "N.º " & id
    If mostrar Then
        ws.Activate
        ws.Range("A1").Select
    End If
    Exit Sub
fin:
    gErrTxt = Err.Description & " (" & Err.Number & ")"
    Congelar False
    Msg "Error al armar la hoja del Formato A: " & gErrTxt, vbExclamation
End Sub

Private Function TotalClienteFA(ByVal ws As Worksheet, ByVal fila As Long, ByVal grupo As String, _
                                ByVal e As Double, ByVal s As Double, ByVal u As Double) As Long
    Caja ws, "A" & fila & ":H" & fila, "Total " & Split(grupo, "|")(0), True, 8, True
    Caja ws, "I" & fila & ":J" & fila, Format(e, "#,##0"), True, 8
    Caja ws, "K" & fila, Format(s, "#,##0.##"), True, 8
    Caja ws, "L" & fila, Format(u, "#,##0"), True, 8
    ws.Range("A" & fila & ":L" & fila).Interior.Color = ColorHex("A9D08E")
    TotalClienteFA = fila + 1
End Function

Public Function HoraTexto(ByVal v As Variant) As String
    If IsEmpty(v) Then Exit Function
    If VarType(v) = vbDouble Or VarType(v) = vbDate Then
        If CDbl(v) < 1 Then
            HoraTexto = Format(v, "hh:mm")
            Exit Function
        End If
    End If
    HoraTexto = Left(Txt(v), 5)
End Function

' ---------------------------------------------------------------------------------------------
'  HISTORIAL (todos los Formatos A, también los eliminados)
'   A Sel | B N.º | C Placa | D N° de Factura | E Nombre del Cliente | F Destino | G Pedidos
'   H Peso | I Cajas | J Registrado | K Estado | L En el flujo
' ---------------------------------------------------------------------------------------------
Public Sub RenderHistorial()
    Dim ws As Worksheet, i As Long, j As Long, f As Long, id As Long, facts As String, clis As String, dest As String
    Dim nPed As Long, peso As Double, cajas As Double, enFlujo As Long, filtro As String, nVig As Long, nAnu As Long
    Dim pedTot As Long, pesoTot As Double, k As String
    Set ws = Hoja(H_HISTORIAL)
    Congelar True
    On Error GoTo fin
    CargarModelo
    LimpiarDesde ws, FD_HIST
    LimpiarPastillas ws
    filtro = Txt(ws.Range("C6").Value)
    f = FD_HIST
    For i = nFa To 1 Step -1
        id = CLng(Num(faArr(i, FA_ID)))
        facts = "": clis = "": dest = "": nPed = 0: peso = 0: cajas = 0: enFlujo = 0
        For j = 1 To nDt
            If CLng(Num(dtArr(j, DT_ID))) = id Then
                nPed = nPed + 1
                AgregarUnico facts, Txt(dtArr(j, DT_REF)) & IIf(Txt(dtArr(j, DT_PARTE)) <> "", "-" & Txt(dtArr(j, DT_PARTE)), "")
                AgregarUnico clis, Txt(dtArr(j, DT_CLIENTE))
                AgregarUnico dest, Txt(dtArr(j, DT_DESTINO))
                peso = peso + Num(dtArr(j, DT_PESO))
                cajas = cajas + Num(dtArr(j, DT_CAJAS))
                If CGet(colPed, ClavePed(Txt(dtArr(j, DT_REF)), Txt(dtArr(j, DT_PARTE)))) > 0 Then enFlujo = enFlujo + 1
            End If
        Next j
        If filtro = "" Or Contiene(Txt(faArr(i, FA_PLACA)) & " " & facts & " " & clis & " " & dest & " " & id, filtro) Then
            ws.Cells(f, 2).Value = id
            ws.Cells(f, 3).Value = IIf(EsNacionales(), ClaseFa(i), Txt(faArr(i, FA_PLACA)))
            ws.Cells(f, 4).Value = Replace(facts, vbLf, ", ")
            ws.Cells(f, 5).Value = Replace(clis, vbLf, ", ")
            ws.Cells(f, 6).Value = Replace(dest, vbLf, ", ")
            ws.Cells(f, 7).Value = nPed
            ws.Cells(f, 8).Value = peso
            ws.Cells(f, 9).Value = cajas
            ws.Cells(f, 10).Value = faArr(i, FA_FREG)
            If FaAnulado(i) Then
                ws.Cells(f, 11).Value = "Eliminado"
                nAnu = nAnu + 1
            Else
                ws.Cells(f, 11).Value = "Vigente"
                nVig = nVig + 1
                pedTot = pedTot + nPed
                pesoTot = pesoTot + peso
            End If
            If enFlujo = nPed And nPed > 0 Then
                ws.Cells(f, 12).Value = "En el flujo"
            ElseIf enFlujo = 0 Then
                ws.Cells(f, 12).Value = "Despachado / fuera"
            Else
                ws.Cells(f, 12).Value = enFlujo & " de " & nPed
            End If
            ws.Cells(f, COL_CLAVE).Value = "F|" & id
            EstiloDatos ws.Range(ws.Cells(f, 1), ws.Cells(f, 12))
            ws.Range(ws.Cells(f, 4), ws.Cells(f, 6)).WrapText = True
            ws.Cells(f, 8).NumberFormat = "#,##0.0"
            ws.Cells(f, 9).NumberFormat = "#,##0"
            ws.Cells(f, 10).NumberFormat = "dd/mm/yyyy hh:mm"
            ws.Cells(f, 1).HorizontalAlignment = XL_CENTER
            ws.Cells(f, 2).Font.Bold = True
            If FaAnulado(i) Then
                ws.Cells(f, 11).Interior.Color = ColorHex("FEE2E2")
                ws.Cells(f, 11).Font.Color = ColorHex("C62828")
                ws.Range(ws.Cells(f, 2), ws.Cells(f, 10)).Font.Color = ColorHex("9CA3AF")
            Else
                ws.Cells(f, 11).Interior.Color = ColorHex("E8F5E9")
                ws.Cells(f, 11).Font.Color = ColorHex("2E7D32")
            End If
            ws.Cells(f, 11).Font.Bold = True
            f = f + 1
        End If
    Next i
    If nFa = 0 Then
        ws.Cells(FD_HIST, 2).Value = "Todavía no hay despachos registrados."
        ws.Cells(FD_HIST, 2).Font.Italic = True
    End If
    Pastilla ws, 1, "Despachos", FmtNum(CDbl(nVig))
    Pastilla ws, 2, "Pedidos", FmtNum(CDbl(pedTot)), "libre"
    Pastilla ws, 3, "Peso", FmtKg(pesoTot), "disponible"
    Pastilla ws, 4, "Eliminados", FmtNum(CDbl(nAnu)), IIf(nAnu > 0, "defectuoso", "total")
    Aviso ws, "«Rehacer flujo» recupera un Formato A eliminado y vuelve a poner sus pedidos en el Corte y la Programación."
fin:
    If Err.Number <> 0 Then gErrTxt = Err.Description & " (" & Err.Number & ")" Else gErrTxt = ""
    Congelar False
    If gErrTxt <> "" Then Msg "Error al mostrar el Historial: " & gErrTxt, vbExclamation
End Sub

Public Sub RehacerFlujo()
    Dim ws As Worksheet, ids As String, arr() As String, a As Long, f As Long, id As Long, i As Long, j As Long
    Dim wf As Worksheet, wc As Worksheet, fila As Long, k As String, devueltos As Long, lineas As Long
    Dim spArr2 As Variant, nSp2 As Long, s As Long, valorU As Double, reporte As String, enCorte As String
    Set ws = Hoja(H_HISTORIAL)
    ids = IdsMarcados(ws, FD_HIST)
    If ids = "" Then
        Msg "Marque con X el despacho (Formato A) que quiere rehacer.", vbExclamation
        Exit Sub
    End If
    If Msg("Rehacer flujo de " & ContarLista(ids) & " Formato(s) A:" & vbLf & _
           "  • si está eliminado, vuelve a quedar vigente" & vbLf & _
           "  • sus pedidos que ya no estén en el Corte se vuelven a cargar (con sus partes)" & vbLf & _
           "  • se restaura la placa y el consecutivo en Programación" & vbLf & vbLf & "¿Continuar?", vbYesNo + vbQuestion) <> vbYes Then Exit Sub
    Congelar True
    CargarModelo
    spArr2 = LeerTabla(Hoja(H_BD_PEDIDOS), 2, SP_N, nSp2)
    Set wf = Hoja(H_BD_FA)
    Set wc = Hoja(H_BD_CORTE)
    arr = Split(ids, vbLf)
    For a = 0 To UBound(arr)
        id = CLng(arr(a))
        f = CGet(colFaId, CStr(id))
        If f > 0 Then
            If FaAnulado(f) Then
                wf.Cells(f + 1, FA_ANULADO).Value = "NO"
                wf.Cells(f + 1, FA_FANUL).Value = ""
            End If
            ' Volver a poner en el corte lo que salió (desde los productos congelados)
            For i = 1 To nFp
                If CLng(Num(fpArr(i, FP_ID))) = id Then
                    k = ClavePed(Txt(fpArr(i, FP_REF)), Txt(fpArr(i, FP_PARTE)))
                    If CGet(colPed, k) = 0 Then
                        fila = UltimaFilaTabla(wc, CO_N) + 1
                        If fila < 2 Then fila = 2
                        wc.Cells(fila, CO_REF).NumberFormat = "@"
                        wc.Cells(fila, CO_REF).Value = Txt(fpArr(i, FP_REF))
                        wc.Cells(fila, CO_PARTE).Value = Txt(fpArr(i, FP_PARTE))
                        wc.Cells(fila, CO_MAT).NumberFormat = "@"
                        wc.Cells(fila, CO_MAT).Value = Txt(fpArr(i, FP_MAT))
                        wc.Cells(fila, CO_TEXTO).Value = Txt(fpArr(i, FP_TEXTO))
                        wc.Cells(fila, CO_CANT).Value = Num(fpArr(i, FP_UNID))
                        wc.Cells(fila, CO_LOTE).Value = Txt(fpArr(i, FP_LOTE))
                        wc.Cells(fila, CO_FCARGA).Value = Now
                        wc.Cells(fila, CO_FCARGA).NumberFormat = "dd/mm/yyyy hh:mm"
                        ' El resto sale del pedido de SAP, si sigue cargado
                        For s = 1 To nSp2
                            If Clave(spArr2(s, SP_DOC)) = Clave(fpArr(i, FP_REF)) Then
                                wc.Cells(fila, CO_CREADO).Value = AFecha(spArr2(s, SP_CREADOEL))
                                wc.Cells(fila, CO_FECHADOC).Value = AFecha(spArr2(s, SP_FECHA))
                                wc.Cells(fila, CO_SOLIC).NumberFormat = "@"
                                wc.Cells(fila, CO_SOLIC).Value = Txt(spArr2(s, SP_SOLIC))
                                wc.Cells(fila, CO_RAZON).Value = Txt(spArr2(s, SP_NOMBRE))
                                wc.Cells(fila, CO_ASESOR).Value = Txt(spArr2(s, SP_ASESOR))
                                Exit For
                            End If
                        Next s
                        For s = 1 To nSp2
                            If Clave(spArr2(s, SP_DOC)) = Clave(fpArr(i, FP_REF)) And Clave(spArr2(s, SP_MAT)) = Clave(fpArr(i, FP_MAT)) Then
                                If Num(spArr2(s, SP_CANT)) > 0 Then valorU = Num(spArr2(s, SP_TOTAL)) / Num(spArr2(s, SP_CANT)) Else valorU = 0
                                wc.Cells(fila, CO_VALOR).Value = Redondear(valorU * Num(fpArr(i, FP_UNID)), 2)
                                Exit For
                            End If
                        Next s
                        If Txt(wc.Cells(fila, CO_SOLIC).Value) = "" Then
                            For j = 1 To nDt
                                If CLng(Num(dtArr(j, DT_ID))) = id And ClavePed(Txt(dtArr(j, DT_REF)), Txt(dtArr(j, DT_PARTE))) = k Then
                                    wc.Cells(fila, CO_SOLIC).NumberFormat = "@"
                                    wc.Cells(fila, CO_SOLIC).Value = Txt(dtArr(j, DT_CODCLI))
                                    wc.Cells(fila, CO_RAZON).Value = Txt(dtArr(j, DT_CLIENTE))
                                    Exit For
                                End If
                            Next j
                        End If
                        wc.Range(wc.Cells(fila, CO_CREADO), wc.Cells(fila, CO_FECHADOC)).NumberFormat = "dd/mm/yyyy"
                        lineas = lineas + 1
                        AgregarUnico enCorte, k
                    End If
                End If
            Next i
            ' Restaurar la programación (placa y consecutivo)
            For j = 1 To nDt
                If CLng(Num(dtArr(j, DT_ID))) = id Then
                    GuardarFilaProg Txt(dtArr(j, DT_REF)), UCase(Txt(dtArr(j, DT_PARTE))), Txt(faArr(f, FA_TIPO)), _
                                    Txt(faArr(f, FA_PLACA)), 0, Txt(dtArr(j, DT_CONSEC)), "", Txt(faArr(f, FA_ZONA)), "", "", False
                    devueltos = devueltos + 1
                End If
            Next j
            reporte = reporte & vbLf & "  N.º " & id & " (" & Txt(faArr(f, FA_PLACA)) & ")"
        End If
    Next a
    Congelar False
    Registrar "Historial", "Rehacer flujo", "Formatos A" & Replace(reporte, vbLf, " ") & " · " & lineas & " línea(s) devueltas al Corte"
    RenderHistorial
    Msg "Flujo rehecho:" & reporte & vbLf & vbLf & devueltos & " pedido(s) con su placa y consecutivo; " & lineas & _
        " línea(s) devueltas al Corte.", vbInformation
End Sub
