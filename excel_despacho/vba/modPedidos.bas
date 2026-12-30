Option Explicit
' =============================================================================================
'  modPedidos — pantalla PEDIDOS (pedidos SAP agrupados por documento comercial)
'    A Sel | B Pedido | C Cliente | D Zona | E Barrio/Municipio | F Estado SAP | G Situación
'    H Fecha | I Productos | J Valor | K Peso (kg) | L Cajas | M Día proyectado | N Cita
'  Cada pedido trae debajo su detalle (agrupado, se abre con el botón + del margen).
'  Columna Z (oculta) = clave de la fila: "P|documento" para pedidos.
' =============================================================================================

Public Const COL_CLAVE As Long = 26
Public gRutaImportacion As String   ' en modo prueba se usa esta ruta en vez del diálogo

Private sDoc() As String, sCli() As String, sZona() As String, sBarrio() As String, sEstado() As String
Private sFecha() As Variant, sLineas() As Long, sValor() As Double, sPeso() As Double, sCajas() As Double
Private sSinUb() As Long, sSinMa() As Long, sPrimera() As Long, sProg() As Boolean, sEnCorte() As Boolean
Private sDesp() As Boolean, sDia() As String, sCita() As String, sSolic() As String, sAsesor() As String
Private sCond() As String, sMun() As String
Private nS As Long, colDoc As Collection, spArr As Variant, nSp As Long

' Agrupa BD PEDIDOS SAP por documento y calcula peso, cajas, valor y estado de cada uno
Private Sub CargarPedidosSap()
    Dim i As Long, k As String, d As Long, m As Long, c As Long, upc As Double, cajas As Double
    Dim j As Long
    spArr = LeerTabla(Hoja(H_BD_PEDIDOS), 2, SP_N, nSp)
    nS = 0
    Set colDoc = New Collection
    ReDim sDoc(1 To nSp + 1): ReDim sCli(1 To nSp + 1): ReDim sZona(1 To nSp + 1): ReDim sBarrio(1 To nSp + 1)
    ReDim sEstado(1 To nSp + 1): ReDim sFecha(1 To nSp + 1): ReDim sLineas(1 To nSp + 1): ReDim sValor(1 To nSp + 1)
    ReDim sPeso(1 To nSp + 1): ReDim sCajas(1 To nSp + 1): ReDim sSinUb(1 To nSp + 1): ReDim sSinMa(1 To nSp + 1)
    ReDim sPrimera(1 To nSp + 1): ReDim sProg(1 To nSp + 1): ReDim sEnCorte(1 To nSp + 1): ReDim sDesp(1 To nSp + 1)
    ReDim sDia(1 To nSp + 1): ReDim sCita(1 To nSp + 1): ReDim sSolic(1 To nSp + 1): ReDim sAsesor(1 To nSp + 1)
    ReDim sCond(1 To nSp + 1): ReDim sMun(1 To nSp + 1)
    For i = 1 To nSp
        If Txt(spArr(i, SP_DOC)) <> "" Then
            k = Clave(spArr(i, SP_DOC))
            d = CGet(colDoc, k)
            If d = 0 Then
                nS = nS + 1
                d = nS
                CPut colDoc, k, d
                sDoc(d) = Txt(spArr(i, SP_DOC))
                sPrimera(d) = i
                sSolic(d) = Txt(spArr(i, SP_SOLIC))
                sCli(d) = NombreClientePedidos(sSolic(d), Txt(spArr(i, SP_NOMBRE)))
                c = FilaCliente(sSolic(d))
                If c > 0 Then
                    sZona(d) = ZonaCliente(c)
                    sBarrio(d) = Txt(cArr(c, CL_DIST))
                    sMun(d) = Txt(cArr(c, CL_POB))
                End If
                sEstado(d) = Txt(spArr(i, SP_ESTADO))
                sFecha(d) = AFecha(spArr(i, SP_FECHA))
                sAsesor(d) = Txt(spArr(i, SP_ASESOR))
                sCond(d) = Txt(spArr(i, SP_CONDPAGO))
                sEnCorte(d) = DocEnCorte(sDoc(d))
                ' Programado: alguna parte del documento tiene vehículo, o ya tiene Formato A vigente
                For j = 1 To nPr
                    If Clave(prArr(j, PR_REF)) = k Then
                        If Txt(prArr(j, PR_PLACA)) <> "" Then sProg(d) = True
                        If sDia(d) = "" Then sDia(d) = Txt(prArr(j, PR_DIA))
                        If sCita(d) = "" Then sCita(d) = Txt(prArr(j, PR_CITA))
                    End If
                Next j
                If DocConFaVigente(sDoc(d)) Then
                    sProg(d) = True
                    If Not sEnCorte(d) Then sDesp(d) = True
                End If
            End If
            sLineas(d) = sLineas(d) + 1
            sValor(d) = sValor(d) + Num(spArr(i, SP_TOTAL))
            m = CGet(colMat, Clave(spArr(i, SP_MAT)))
            upc = 0
            If m > 0 Then upc = Num(mArr(m, MA_UPC))
            If upc > 0 Then
                cajas = Num(spArr(i, SP_CANT)) / upc
                sCajas(d) = sCajas(d) + cajas
                sPeso(d) = sPeso(d) + cajas * Num(mArr(m, MA_PESOCAJA))
            Else
                sSinMa(d) = sSinMa(d) + 1
            End If
            If Not TieneUbicacion(Txt(spArr(i, SP_MAT))) Then sSinUb(d) = sSinUb(d) + 1
        End If
    Next i
End Sub

Private Function Situacion(ByVal d As Long) As String
    If sDesp(d) Then
        Situacion = "Despachado"
    ElseIf sEnCorte(d) And sProg(d) Then
        Situacion = "En corte · Programado"
    ElseIf sEnCorte(d) Then
        Situacion = "En corte"
    ElseIf sProg(d) Then
        Situacion = "Programado"
    Else
        Situacion = "Sin corte"
    End If
End Function

Public Sub RenderPedidos()
    Dim ws As Worksheet, filtro As String, mostrar As String, f As Long, banda As Long, d As Long
    Dim i As Long, idx() As Long, claves() As String, totLin As Long, totVal As Double, totSinUb As Long
    Dim visibles As Long, ini As Long, j As Long, sku As String, fila1 As Long
    Set ws = Hoja(H_PEDIDOS)
    Congelar True
    On Error GoTo fin
    CargarModelo
    CargarPedidosSap
    ActualizarListas
    LimpiarDesde ws, FD_PEDIDOS
    LimpiarPastillas ws
    ws.Range("B5:N5").ClearContents
    filtro = Txt(ws.Range("C6").Value)
    mostrar = Txt(ws.Range("F6").Value)
    On Error Resume Next
    ws.Outline.SummaryRow = 0           ' resumen arriba del detalle (Excel)
    On Error GoTo fin

    If nS > 0 Then
        ReDim idx(1 To nS)
        ReDim claves(1 To nS)
        For d = 1 To nS
            idx(d) = d
            claves(d) = ClaveOrden(sZona(d)) & ClaveOrden(sBarrio(d)) & Rellenar(Num(sDoc(d)), 15) & sDoc(d)
        Next d
        OrdenarIndices idx, claves, 1, nS
    End If

    f = FD_PEDIDOS
    For banda = 1 To 2
        ini = f
        If banda = 1 Then
            ws.Cells(f, 2).Value = "PENDIENTES DE PROGRAMAR"
            EstiloBanda ws.Range(ws.Cells(f, 1), ws.Cells(f, 14)), "FDEBC8", "8A5A00"
        Else
            ws.Cells(f, 2).Value = "YA PROGRAMADOS"
            EstiloBanda ws.Range(ws.Cells(f, 1), ws.Cells(f, 14)), "C5E0B4", "1B5E20"
        End If
        f = f + 1
        visibles = 0
        For i = 1 To nS
            d = idx(i)
            If (banda = 1 And Not sProg(d)) Or (banda = 2 And sProg(d)) Then
                If PasaFiltro(d, filtro, mostrar) Then
                    visibles = visibles + 1
                    totLin = totLin + sLineas(d)
                    totVal = totVal + sValor(d)
                    totSinUb = totSinUb + sSinUb(d)
                    f = PintarPedido(ws, f, d)
                End If
            End If
        Next i
        If visibles = 0 Then
            ws.Cells(f, 2).Value = IIf(banda = 1, "No hay pedidos pendientes de programar.", "Todavía no hay pedidos programados.")
            ws.Cells(f, 2).Font.Italic = True
            ws.Cells(f, 2).Font.Color = ColorHex("6B7280")
            f = f + 1
        Else
            ws.Cells(ini, 9).Value = visibles & " pedido(s)"
        End If
        f = f + 1
    Next banda

    On Error Resume Next
    ws.Outline.ShowLevels 1
    On Error GoTo fin
    Pastilla ws, 1, "Pedidos", FmtNum(CDbl(nS))
    Pastilla ws, 2, "Líneas", FmtNum(CDbl(totLin)), "libre"
    Pastilla ws, 3, "Valor", FmtPesos(totVal), "disponible"
    Pastilla ws, 4, "SKU sin ubicar", FmtNum(CDbl(totSinUb)), IIf(totSinUb > 0, "defectuoso", "total")
    Aviso ws, "Marque con X (doble clic en la columna A) los pedidos que quiere anexar al Corte. Use los botones + / - del margen para ver el detalle."
fin:
    If Err.Number <> 0 Then gErrTxt = Err.Description & " (" & Err.Number & ")" Else gErrTxt = ""
    Congelar False
    If gErrTxt <> "" Then Msg "Error al mostrar Pedidos: " & gErrTxt, vbExclamation
End Sub

Private Function PasaFiltro(ByVal d As Long, ByVal filtro As String, ByVal mostrar As String) As Boolean
    Dim i As Long, ok As Boolean
    Select Case LCase(mostrar)
        Case "pendientes de programar": If sProg(d) Then Exit Function
        Case "ya programados": If Not sProg(d) Then Exit Function
        Case "en corte": If Not sEnCorte(d) Then Exit Function
        Case "sin corte": If sEnCorte(d) Or sDesp(d) Then Exit Function
        Case "despachados": If Not sDesp(d) Then Exit Function
    End Select
    If filtro = "" Then
        PasaFiltro = True
        Exit Function
    End If
    If Contiene(sDoc(d), filtro) Or Contiene(sCli(d), filtro) Or Contiene(sZona(d), filtro) Or _
       Contiene(sSolic(d), filtro) Or Contiene(sAsesor(d), filtro) Then
        PasaFiltro = True
        Exit Function
    End If
    For i = 1 To nSp
        If Clave(spArr(i, SP_DOC)) = Clave(sDoc(d)) Then
            If Contiene(Txt(spArr(i, SP_MAT)), filtro) Or Contiene(Txt(spArr(i, SP_DENOM)), filtro) Then
                PasaFiltro = True
                Exit Function
            End If
        End If
    Next i
End Function

' Pinta la fila del pedido y su detalle; devuelve la siguiente fila libre
Private Function PintarPedido(ByVal ws As Worksheet, ByVal f As Long, ByVal d As Long) As Long
    Dim v(1 To 1, 1 To 14) As Variant, i As Long, ini As Long, sit As String, k As String
    Dim det() As Variant, nd As Long, j As Long
    sit = Situacion(d)
    v(1, 2) = sDoc(d)
    v(1, 3) = sCli(d)
    v(1, 4) = sZona(d)
    If EsNacionales() Then v(1, 5) = sMun(d) Else v(1, 5) = sBarrio(d)
    If Not EsNacionales() And Contiene(sZona(d), sBarrio(d)) And sBarrio(d) <> "" Then v(1, 5) = ""
    v(1, 6) = sEstado(d)
    v(1, 7) = sit
    v(1, 8) = sFecha(d)
    v(1, 9) = sLineas(d) & " producto(s)"
    v(1, 10) = sValor(d)
    v(1, 11) = sPeso(d)
    v(1, 12) = sCajas(d)
    v(1, 13) = sDia(d)
    v(1, 14) = sCita(d)
    ws.Range(ws.Cells(f, 1), ws.Cells(f, 14)).Value = v
    ws.Cells(f, COL_CLAVE).Value = "P|" & sDoc(d)
    With ws.Range(ws.Cells(f, 1), ws.Cells(f, 14))
        .Font.Size = 10
        .Interior.Color = ColorHex("FFFFFF")
        .RowHeight = 20
        .VerticalAlignment = XL_CENTER
    End With
    Bordes ws.Range(ws.Cells(f, 1), ws.Cells(f, 14)), "D9DEE3"
    ws.Cells(f, 2).Font.Bold = True
    ws.Cells(f, 2).Font.Color = ColorHex("1B5E20")
    ws.Cells(f, 3).Font.Bold = True
    ws.Cells(f, 8).NumberFormat = "dd/mm/yyyy"
    ws.Cells(f, 10).NumberFormat = "$ #,##0"
    ws.Cells(f, 11).NumberFormat = "#,##0.0"
    ws.Cells(f, 12).NumberFormat = "#,##0.0"
    ws.Cells(f, 1).HorizontalAlignment = XL_CENTER
    ' Insignias de color: zona, estado y situación
    ws.Cells(f, 4).Interior.Color = ColorHex("E8F5E9")
    ws.Cells(f, 4).Font.Color = ColorHex("1B5E20")
    Select Case sit
        Case "Despachado"
            ws.Cells(f, 7).Interior.Color = ColorHex("E0F2F1"): ws.Cells(f, 7).Font.Color = ColorHex("0F766E")
        Case "Sin corte"
            ws.Cells(f, 7).Interior.Color = ColorHex("EEF2F7"): ws.Cells(f, 7).Font.Color = ColorHex("374151")
        Case Else
            ws.Cells(f, 7).Interior.Color = ColorHex("FCE7F3"): ws.Cells(f, 7).Font.Color = ColorHex("BE185D")
    End Select
    If sSinMa(d) > 0 Then
        ws.Cells(f, 11).Interior.Color = ColorHex("FEE2E2")
        ws.Cells(f, 11).Font.Color = ColorHex("C62828")
        ws.Cells(f, 11).NumberFormat = "#,##0.0"" +"""
    End If
    If Not sProg(d) Then ws.Range(ws.Cells(f, 2), ws.Cells(f, 14)).Interior.Color = ColorHex("EAF6EC")
    ws.Cells(f, 4).Interior.Color = ColorHex("E8F5E9")
    ws.Cells(f, 7).Font.Bold = True

    ' ---- Detalle (filas agrupadas) ----
    ini = f + 1
    f = f + 1
    ws.Cells(f, 2).Value = "Zona: " & sZona(d) & "   ·   Solicitante: " & sSolic(d) & "   ·   Fecha: " & _
                           FechaTexto(sFecha(d)) & "   ·   Asesor: " & sAsesor(d) & "   ·   Cond. Pago: " & sCond(d) & _
                           IIf(EsNacionales(), "   ·   Día proyectado: " & sDia(d) & "   ·   Cita: " & sCita(d), "")
    ws.Cells(f, 2).Font.Size = 9
    ws.Cells(f, 2).Font.Color = ColorHex("374151")
    f = f + 1
    ws.Range(ws.Cells(f, 2), ws.Cells(f, 8)).Value = Array("SKU", "Descripción", "Ubicación", "Cantidad", "Precio Neto", "Total", "Unidades Disponibles")
    With ws.Range(ws.Cells(f, 2), ws.Cells(f, 8))
        .Interior.Color = ColorHex("E8F5E9")
        .Font.Bold = True
        .Font.Size = 9
        .Font.Color = ColorHex("1B5E20")
    End With
    f = f + 1
    nd = sLineas(d)
    ReDim det(1 To nd, 1 To 7)
    j = 0
    k = Clave(sDoc(d))
    For i = sPrimera(d) To nSp
        If Clave(spArr(i, SP_DOC)) = k Then
            j = j + 1
            If j > nd Then Exit For
            det(j, 1) = Txt(spArr(i, SP_MAT))
            det(j, 2) = Txt(spArr(i, SP_DENOM))
            det(j, 3) = UbicacionTexto(Txt(spArr(i, SP_MAT)))
            If det(j, 3) = "" Then det(j, 3) = "Sin ubicar"
            det(j, 4) = Num(spArr(i, SP_CANT))
            det(j, 5) = Num(spArr(i, SP_PRECIO))
            det(j, 6) = Num(spArr(i, SP_TOTAL))
            det(j, 7) = UnidadesDisponibles(Txt(spArr(i, SP_MAT)))
            If j = nd Then Exit For          ' ya están todas las líneas del pedido
        End If
    Next i
    If j > 0 Then
        EscribirBloque ws, f, 2, det, j, 7
        With ws.Range(ws.Cells(f, 2), ws.Cells(f + j - 1, 8))
            .Font.Size = 9
        End With
        Bordes ws.Range(ws.Cells(f, 2), ws.Cells(f + j - 1, 8)), "E3E8EE"
        ws.Range(ws.Cells(f, 5), ws.Cells(f + j - 1, 5)).NumberFormat = "#,##0"
        ws.Range(ws.Cells(f, 6), ws.Cells(f + j - 1, 7)).NumberFormat = "$ #,##0"
        ws.Range(ws.Cells(f, 8), ws.Cells(f + j - 1, 8)).NumberFormat = "#,##0"
        For i = 0 To j - 1
            If det(i + 1, 3) = "Sin ubicar" Then ws.Cells(f + i, 4).Font.Color = ColorHex("C62828")
        Next i
        f = f + j
    End If
    On Error Resume Next
    ws.Rows(ini & ":" & (f - 1)).Group
    On Error GoTo 0
    PintarPedido = f
End Function

' Peso de lo marcado y vehículo recomendado (se recalcula al marcar)
Public Sub ResumenSeleccionPedidos()
    Dim ws As Worksheet, f As Long, ult As Long, n As Long, peso As Double, conSinMaestra As Boolean
    Set ws = Hoja(H_PEDIDOS)
    ult = UltimaFila(ws, COL_CLAVE)
    For f = FD_PEDIDOS To ult
        If Left(Txt(ws.Cells(f, COL_CLAVE).Value), 2) = "P|" Then
            If EstaMarcada(ws.Cells(f, 1).Value) Then
                n = n + 1
                peso = peso + Num(ws.Cells(f, 11).Value)
            End If
        End If
    Next f
    ws.Range("B5:N5").ClearContents
    If n = 0 Then
        Aviso ws, "Marque con X (doble clic en la columna A) los pedidos que quiere anexar al Corte."
    Else
        CargarMargenes
        CargarVehiculos
        Aviso ws, "Seleccionados: " & n & " pedido(s) · " & FmtKg(peso) & "   ->   " & TextoRecomendacion(peso), "ok"
    End If
End Sub

Private Function DocsMarcados(ByVal ws As Worksheet) As String
    Dim f As Long, ult As Long, s As String
    ult = UltimaFila(ws, COL_CLAVE)
    For f = FD_PEDIDOS To ult
        If Left(Txt(ws.Cells(f, COL_CLAVE).Value), 2) = "P|" Then
            If EstaMarcada(ws.Cells(f, 1).Value) Then AgregarUnico s, Mid(Txt(ws.Cells(f, COL_CLAVE).Value), 3)
        End If
    Next f
    DocsMarcados = s
End Function

Public Sub PedidosSeleccionarTodo()
    MarcarTodo Hoja(H_PEDIDOS), FD_PEDIDOS, "P|", True
    ResumenSeleccionPedidos
End Sub

Public Sub PedidosQuitarSeleccion()
    MarcarTodo Hoja(H_PEDIDOS), FD_PEDIDOS, "", False
    ResumenSeleccionPedidos
End Sub

' Marca/desmarca las filas visibles cuya clave empieza con prefijo
Public Sub MarcarTodo(ByVal ws As Worksheet, ByVal filaIni As Long, ByVal prefijo As String, ByVal marcar As Boolean)
    Dim f As Long, ult As Long, k As String
    Dim prev As Boolean
    prev = Application.EnableEvents
    Application.EnableEvents = False
    ult = UltimaFila(ws, COL_CLAVE)
    For f = filaIni To ult
        k = Txt(ws.Cells(f, COL_CLAVE).Value)
        If k <> "" Then
            If Not marcar Then
                ws.Cells(f, 1).Value = ""
            ElseIf prefijo = "" Or Left(k, Len(prefijo)) = prefijo Then
                ws.Cells(f, 1).Value = "X"
                ws.Cells(f, 1).HorizontalAlignment = XL_CENTER
                ws.Cells(f, 1).Font.Bold = True
                ws.Cells(f, 1).Font.Color = ColorHex("2E7D32")
            End If
        End If
    Next f
    Application.EnableEvents = prev
End Sub

Public Sub PedidosExpandir()
    On Error Resume Next
    Hoja(H_PEDIDOS).Outline.ShowLevels 2
End Sub

Public Sub PedidosContraer()
    On Error Resume Next
    Hoja(H_PEDIDOS).Outline.ShowLevels 1
End Sub

' ---------------------------------------------------------------------------------------------
'  Anexar seleccionados a Corte (copia las líneas SAP; los que ya están en el corte se saltan)
' ---------------------------------------------------------------------------------------------
Public Sub AnexarSeleccionadosACorte()
    Dim ws As Worksheet, docs As String, arr() As String, i As Long, j As Long, k As String
    Dim anexados As Long, saltados As Long, lineas As Long, wc As Worksheet, f As Long, lista As String
    Set ws = Hoja(H_PEDIDOS)
    docs = DocsMarcados(ws)
    If docs = "" Then
        Msg "Marque con X al menos un pedido (columna A).", vbExclamation
        Exit Sub
    End If
    Congelar True
    CargarModelo
    CargarPedidosSap
    Set wc = Hoja(H_BD_CORTE)
    f = UltimaFilaTabla(wc, CO_N) + 1
    If f < 2 Then f = 2
    arr = Split(docs, vbLf)
    For i = 0 To UBound(arr)
        If DocEnCorte(arr(i)) Then
            saltados = saltados + 1
        Else
            k = Clave(arr(i))
            anexados = anexados + 1
            AgregarUnico lista, arr(i)
            For j = 1 To nSp
                If Clave(spArr(j, SP_DOC)) = k And Txt(spArr(j, SP_MAT)) <> "" Then
                    wc.Cells(f, CO_REF).NumberFormat = "@"
                    wc.Cells(f, CO_REF).Value = Txt(spArr(j, SP_DOC))
                    wc.Cells(f, CO_PARTE).Value = ""
                    wc.Cells(f, CO_CREADO).Value = AFecha(spArr(j, SP_CREADOEL))
                    wc.Cells(f, CO_FECHADOC).Value = AFecha(spArr(j, SP_FECHA))
                    wc.Cells(f, CO_SOLIC).NumberFormat = "@"
                    wc.Cells(f, CO_SOLIC).Value = Txt(spArr(j, SP_SOLIC))
                    wc.Cells(f, CO_RAZON).Value = Txt(spArr(j, SP_NOMBRE))
                    wc.Cells(f, CO_VALOR).Value = Num(spArr(j, SP_TOTAL))
                    wc.Cells(f, CO_ASESOR).Value = Txt(spArr(j, SP_ASESOR))
                    wc.Cells(f, CO_MAT).NumberFormat = "@"
                    wc.Cells(f, CO_MAT).Value = Txt(spArr(j, SP_MAT))
                    wc.Cells(f, CO_TEXTO).Value = Txt(spArr(j, SP_DENOM))
                    wc.Cells(f, CO_CANT).Value = Num(spArr(j, SP_CANT))
                    wc.Cells(f, CO_LOTE).Value = SinCerosIzq(Txt(spArr(j, SP_CONDPAGO)))
                    wc.Cells(f, CO_FCARGA).Value = Now
                    wc.Range(wc.Cells(f, CO_CREADO), wc.Cells(f, CO_FECHADOC)).NumberFormat = "dd/mm/yyyy"
                    wc.Cells(f, CO_FCARGA).NumberFormat = "dd/mm/yyyy hh:mm"
                    f = f + 1
                    lineas = lineas + 1
                End If
            Next j
        End If
    Next i
    Congelar False
    Registrar "Pedidos", "Anexar a Corte", anexados & " pedido(s), " & lineas & " línea(s): " & Replace(lista, vbLf, ", ")
    RenderPedidos
    Msg "Anexados al Corte: " & anexados & " pedido(s) (" & lineas & " líneas)." & _
        IIf(saltados > 0, vbLf & saltados & " ya estaban en el Corte y se saltaron.", ""), vbInformation
End Sub

' ---------------------------------------------------------------------------------------------
'  Importar el Excel que exporta SAP (primera hoja, encabezados en la fila 1, 21 columnas)
' ---------------------------------------------------------------------------------------------
Public Sub ImportarPedidosSap()
    Dim ruta As Variant, wb As Workbook, wsO As Worksheet, datos As Variant, n As Long, i As Long, j As Long
    Dim resp As Long, ws As Worksheet, f As Long, ok As Long, saltadas As Long, ult As Long, nc As Long
    Dim fila() As Variant
    If gModoPrueba Then
        ruta = gRutaImportacion
    Else
        ruta = Application.GetOpenFilename("Excel de SAP (*.xlsx;*.xls;*.xlsm;*.csv), *.xlsx;*.xls;*.xlsm;*.csv", , "Importar pedidos de SAP")
        If VarType(ruta) = vbBoolean Then Exit Sub
    End If
    resp = Msg("¿Reemplazar los pedidos que ya están cargados?" & vbLf & vbLf & _
               "Sí = borrar los actuales y cargar el archivo" & vbLf & "No = agregar al final" & vbLf & _
               "Cancelar = no importar", vbYesNoCancel + vbQuestion, "Importar pedidos SAP")
    If resp = vbCancel Then Exit Sub
    Congelar True
    On Error GoTo fallo
    Set wb = Workbooks.Open(CStr(ruta), False, True)
    Set wsO = wb.Worksheets(1)
    ult = UltimaFilaTabla(wsO, SP_N)
    Set ws = Hoja(H_BD_PEDIDOS)
    If resp = vbYes Then
        If UltimaFilaTabla(ws, SP_N) >= 2 Then ws.Range(ws.Cells(2, 1), ws.Cells(UltimaFilaTabla(ws, SP_N), SP_N)).ClearContents
    End If
    f = UltimaFilaTabla(ws, SP_N) + 1
    If f < 2 Then f = 2
    If ult >= 2 Then
        datos = wsO.Range(wsO.Cells(2, 1), wsO.Cells(ult, SP_N)).Value
        n = ult - 1
        ReDim fila(1 To 1, 1 To SP_N)
        For i = 1 To n
            If Txt(datos(i, SP_DOC)) = "" Or Txt(datos(i, SP_MAT)) = "" Then
                saltadas = saltadas + 1
            Else
                For j = 1 To SP_N
                    fila(1, j) = datos(i, j)
                Next j
                ws.Range(ws.Cells(f, 1), ws.Cells(f, SP_N)).Value = fila
                f = f + 1
                ok = ok + 1
            End If
        Next i
    End If
    wb.Close False
    Congelar False
    Registrar "Pedidos", "Importar SAP", ok & " línea(s) de " & CStr(ruta) & IIf(resp = vbYes, " (reemplazo)", " (agregadas)")
    RenderPedidos
    Msg "Importación terminada: " & ok & " línea(s) cargadas." & _
        IIf(saltadas > 0, vbLf & saltadas & " fila(s) sin documento o sin material se saltaron.", ""), vbInformation
    Exit Sub
fallo:
    gErrTxt = Err.Description
    Congelar False
    On Error Resume Next
    If Not wb Is Nothing Then wb.Close False
    Msg "No se pudo importar el archivo: " & gErrTxt, vbExclamation
End Sub

' Vaciar pedidos (pide la contraseña de PARÁMETROS)
Public Sub VaciarPedidos()
    Dim claveTxt As String, ws As Worksheet, ult As Long
    claveTxt = Pedir("Esto borra TODOS los pedidos SAP cargados (no toca el Corte ni la Programación)." & vbLf & _
                  "Escriba la contraseña para confirmar:", "Vaciar pedidos")
    If claveTxt = "" Then Exit Sub
    If claveTxt <> Txt(Hoja(H_PARAMETROS).Range(PAR_CLAVE_VACIAR).Value) Then
        Msg "Contraseña incorrecta. No se borró nada.", vbExclamation
        Exit Sub
    End If
    Set ws = Hoja(H_BD_PEDIDOS)
    ult = UltimaFilaTabla(ws, SP_N)
    If ult >= 2 Then ws.Range(ws.Cells(2, 1), ws.Cells(ult, SP_N)).ClearContents
    Registrar "Pedidos", "Vaciar", "Se vaciaron los pedidos SAP (" & (ult - 1) & " líneas)"
    RenderPedidos
    Msg "Pedidos vaciados.", vbInformation
End Sub

' ---------------------------------------------------------------------------------------------
'  Exportar a Excel: informe de despachados hoy + pendientes por consecución de vehículo
' ---------------------------------------------------------------------------------------------
Public Sub ExportarPedidosExcel()
    Dim ruta As String, wb As Workbook, ws As Worksheet, f As Long, i As Long, d As Long, sec As Long
    Dim enc As Variant, nc As Long
    ruta = PedirRutaGuardar("Pedidos " & TIPO_DESPACHO & " " & Format(Date, "yyyy-mm-dd") & ".xlsx", "Libro de Excel (*.xlsx), *.xlsx")
    If ruta = "" And Not gModoPrueba Then Exit Sub
    Congelar True
    CargarModelo
    CargarPedidosSap
    Set wb = Workbooks.Add
    Set ws = wb.Worksheets(1)
    ws.Name = "Pedidos"
    ws.Cells.Font.Name = "Arial"
    ws.Cells.Font.Size = 10
    f = 1
    ws.Cells(f, 1).Value = "NUTRIUM · DESPACHO " & UCase(TIPO_DESPACHO)
    ws.Cells(f, 1).Font.Bold = True
    ws.Cells(f, 1).Font.Size = 14
    ws.Cells(f, 1).Font.Color = ColorHex("2E7D32")
    f = 3
    For sec = 1 To 2
        If sec = 1 Then
            ws.Cells(f, 1).Value = "Informes Pedidos " & TIPO_DESPACHO & " Despachados El Día De Hoy " & Format(Date, "dd/mm/yyyy") & "."
            enc = Array("VENDEDOR", "FECHA DEL PEDIDO", "FECHA DE LIBERACION", "# PEDIDO", "CODIGO SAP", "CLIENTE", _
                        "CIUDAD", "PESO", "CAJAS", "VALOR ANTES DE IMPUESTO", "DIA PROYECTADO DE DESPACHO", "CITA")
        Else
            ws.Cells(f, 1).Value = "Pedidos Pendientes Por Despachar Por Consecución De Vehículos."
            enc = Array("VENDEDOR", "FECHA DEL PEDIDO", "FECHA DE LIBERACION", "# PEDIDO", "CODIGO SAP", "CLIENTE", _
                        "CIUDAD", "PESO", "CAJAS", "VALOR ANTES DE IMPUESTO", "CITA")
        End If
        ws.Cells(f, 1).Font.Bold = True
        ws.Cells(f, 1).Font.Size = 12
        f = f + 1
        nc = UBound(enc) + 1
        ws.Range(ws.Cells(f, 1), ws.Cells(f, nc)).Value = enc
        EstiloEncabezado ws.Range(ws.Cells(f, 1), ws.Cells(f, nc))
        f = f + 1
        For d = 1 To nS
            If (sec = 1 And sProg(d)) Or (sec = 2 And Not sProg(d)) Then
                i = sPrimera(d)
                ws.Cells(f, 1).Value = sAsesor(d)
                ws.Cells(f, 2).Value = sFecha(d)
                ws.Cells(f, 3).Value = AFecha(spArr(i, SP_CREADOEL))
                ws.Cells(f, 4).Value = sDoc(d)
                ws.Cells(f, 5).Value = sSolic(d)
                ws.Cells(f, 6).Value = sCli(d)
                ws.Cells(f, 7).Value = sZona(d)
                ws.Cells(f, 8).Value = sPeso(d)
                ws.Cells(f, 9).Value = sCajas(d)
                ws.Cells(f, 10).Value = sValor(d)
                If sec = 1 Then
                    ws.Cells(f, 11).Value = sDia(d)
                    ws.Cells(f, 12).Value = sCita(d)
                Else
                    ws.Cells(f, 11).Value = sCita(d)
                End If
                ws.Range(ws.Cells(f, 2), ws.Cells(f, 3)).NumberFormat = "dd/mm/yyyy"
                ws.Range(ws.Cells(f, 8), ws.Cells(f, 9)).NumberFormat = "#,##0.0"
                ws.Cells(f, 10).NumberFormat = "$ #,##0"
                Bordes ws.Range(ws.Cells(f, 1), ws.Cells(f, nc)), "D9DEE3"
                f = f + 1
            End If
        Next d
        f = f + 2
    Next sec
    ws.Columns("A:L").ColumnWidth = 16
    ws.Columns("F").ColumnWidth = 40
    Congelar False
    If gModoPrueba Then
        wb.Close False
        Exit Sub
    End If
    Application.DisplayAlerts = False
    wb.SaveAs ruta, 51
    Application.DisplayAlerts = True
    Registrar "Pedidos", "Exportar Excel", ruta
    Msg "Archivo guardado en:" & vbLf & ruta, vbInformation
End Sub
