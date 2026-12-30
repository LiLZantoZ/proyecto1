Option Explicit
' =============================================================================================
'  modDespacho — PENDIENTES (despachar por vehículo), PICKING y FORMATO P
' =============================================================================================

' Pedidos del corte ordenados por vehículo y consecutivo (descendente si desc = True)
Private Function OrdenPorVehiculo(ByVal desc As Boolean, ByVal sinPlacaAlFinal As Boolean) As Variant
    Dim idx() As Long, claves() As String, i As Long, c As Double
    If nP = 0 Then
        ReDim idx(0 To 0)
        OrdenPorVehiculo = idx
        Exit Function
    End If
    ReDim idx(1 To nP)
    ReDim claves(1 To nP)
    For i = 1 To nP
        idx(i) = i
        c = P(i).consec
        If desc Then c = 999999 - c
        If P(i).placa = "" Then
            claves(i) = IIf(sinPlacaAlFinal, "2", "0") & ClaveOrdenPedido(i)
        Else
            claves(i) = "1" & ClaveOrden(P(i).placa) & Rellenar(c, 6) & ClaveOrdenPedido(i)
        End If
    Next i
    OrdenarIndices idx, claves, 1, nP
    OrdenPorVehiculo = idx
End Function

' ---------------------------------------------------------------------------------------------
'  PENDIENTES: A Sel | B Vehículo | C Consecutivo | D Pedido | E Parte | F Cliente | G Zona
'              H Fecha liberación | I Peso | J Cajas | K Formato A | L Estado
' ---------------------------------------------------------------------------------------------
Public Sub RenderPendientes()
    Dim ws As Worksheet, idx As Variant, i As Long, j As Long, f As Long, placa As String, ant As String
    Dim nAtras As Long, pesoTot As Double, v() As Variant, grupoIni As Long, ip As Long
    Dim nG As Long, pesoG As Double, conFa As Long, primero As Boolean
    Set ws = Hoja(H_PENDIENTES)
    Congelar True
    On Error GoTo fin
    CargarModelo
    LimpiarDesde ws, FD_PEND
    LimpiarPastillas ws
    idx = OrdenPorVehiculo(False, True)
    f = FD_PEND
    ant = Chr(1)
    For i = 1 To nP
        ip = idx(i)
        placa = P(ip).placa
        If placa <> ant Then
            ' Encabezado del grupo (una fila por vehículo, con su resumen)
            nG = 0: pesoG = 0: conFa = 0
            For j = 1 To nP
                If P(j).placa = placa Then
                    nG = nG + 1
                    pesoG = pesoG + P(j).peso
                    If P(j).faId > 0 Then conFa = conFa + 1
                End If
            Next j
            If f > FD_PEND Then f = f + 1
            If placa = "" Then
                ws.Cells(f, 2).Value = "SIN VEHÍCULO"
                ws.Cells(f, 4).Value = nG & " pedido(s) · " & FmtKg(pesoG) & "   —   Sin vehículo: asígnelo en PROGRAMACIÓN para poder despacharlo."
                EstiloBanda ws.Range(ws.Cells(f, 1), ws.Cells(f, 12)), "FDEBC8", "8A5A00"
            Else
                ws.Cells(f, 2).Value = EtiquetaPlaca(placa)
                ws.Cells(f, 4).Value = nG & " pedido(s) · " & FmtKg(pesoG) & " · Formato A: " & conFa & "/" & nG & _
                                       "   —   Marque X aquí y pulse «Despachar vehículo» (Despachar " & nG & ")"
                EstiloBanda ws.Range(ws.Cells(f, 1), ws.Cells(f, 12)), "C5E0B4", "1B5E20"
                If conFa < nG Then ws.Cells(f, 4).Font.Color = ColorHex("C62828")
            End If
            ws.Cells(f, COL_CLAVE).Value = "V|" & placa
            ws.Cells(f, 1).HorizontalAlignment = XL_CENTER
            f = f + 1
            ant = placa
        End If
        ReDim v(1 To 1, 1 To 12)
        v(1, 2) = IIf(placa = "", "—", placa)
        If P(ip).consec > 0 Then v(1, 3) = P(ip).consec
        v(1, 4) = P(ip).ref
        v(1, 5) = P(ip).parte
        v(1, 6) = P(ip).cliente
        v(1, 7) = P(ip).zona
        v(1, 8) = P(ip).creado
        v(1, 9) = P(ip).peso
        v(1, 10) = P(ip).cajas
        v(1, 11) = IIf(P(ip).faId > 0, "Sí (N.º " & P(ip).faId & ")", "Falta")
        If Not IsEmpty(P(ip).creado) Then
            If P(ip).creado < Date Then
                v(1, 12) = "Atrasado"
                nAtras = nAtras + 1
            Else
                v(1, 12) = "Del día"
            End If
        End If
        ws.Range(ws.Cells(f, 1), ws.Cells(f, 12)).Value = v
        ws.Cells(f, COL_CLAVE).Value = "G|" & P(ip).ref & "|" & P(ip).parte
        EstiloDatos ws.Range(ws.Cells(f, 1), ws.Cells(f, 12))
        ws.Cells(f, 8).NumberFormat = "dd/mm/yyyy"
        ws.Range(ws.Cells(f, 9), ws.Cells(f, 10)).NumberFormat = "#,##0.0"
        ws.Cells(f, 4).Font.Bold = True
        If P(ip).faId = 0 Then
            ws.Cells(f, 11).Font.Color = ColorHex("C62828")
            ws.Cells(f, 11).Interior.Color = ColorHex("FEE2E2")
        Else
            ws.Cells(f, 11).Font.Color = ColorHex("2E7D32")
            ws.Cells(f, 11).Interior.Color = ColorHex("E8F5E9")
        End If
        If v(1, 12) = "Atrasado" Then
            ws.Range(ws.Cells(f, 2), ws.Cells(f, 12)).Interior.Color = ColorHex("FDECEA")
            ws.Cells(f, 12).Font.Color = ColorHex("C62828")
            ws.Cells(f, 12).Font.Bold = True
        End If
        pesoTot = pesoTot + P(ip).peso
        f = f + 1
    Next i
    If nP = 0 Then
        ws.Cells(FD_PEND, 2).Value = "No hay pedidos pendientes de despacho: el corte está vacío."
        ws.Cells(FD_PEND, 2).Font.Italic = True
    End If
    Pastilla ws, 1, "Pendientes", FmtNum(CDbl(nP))
    Pastilla ws, 2, "De días anteriores", FmtNum(CDbl(nAtras)), IIf(nAtras > 0, "defectuoso", "total")
    Pastilla ws, 3, "Peso", FmtKg(pesoTot), "disponible"
    Aviso ws, "Despachar saca los pedidos del Corte y de la Programación (quedan en el Historial). Exige el Formato A registrado."
fin:
    If Err.Number <> 0 Then gErrTxt = Err.Description & " (" & Err.Number & ")" Else gErrTxt = ""
    Congelar False
    If gErrTxt <> "" Then Msg "Error al mostrar Pendientes: " & gErrTxt, vbExclamation
End Sub

Public Sub DespacharVehiculo()
    Dim ws As Worksheet, f As Long, ult As Long, k As String, placas As String, arr() As String, i As Long
    Dim j As Long, faltan As String, nPed As Long, peso As Double, recordatorio As String, claves As String
    Dim wc As Worksheet, datos As Variant, n As Long, marcar() As Boolean, wp As Worksheet, sinPlaca As Boolean
    Dim p2() As String
    Set ws = Hoja(H_PENDIENTES)
    CargarModelo
    ult = UltimaFila(ws, COL_CLAVE)
    For f = FD_PEND To ult
        If EstaMarcada(ws.Cells(f, 1).Value) Then
            k = Txt(ws.Cells(f, COL_CLAVE).Value)
            If Left(k, 2) = "V|" Then
                If Mid(k, 3) = "" Then sinPlaca = True Else AgregarUnico placas, Mid(k, 3)
            ElseIf Left(k, 2) = "G|" Then
                p2 = Split(Mid(k, 3) & "|", "|")
                j = CGet(colPed, ClavePed(p2(0), p2(1)))
                If j > 0 Then
                    If P(j).placa = "" Then sinPlaca = True Else AgregarUnico placas, P(j).placa
                End If
            End If
        End If
    Next f
    If placas = "" Then
        If sinPlaca Then
            Msg "Sin vehículo: esos pedidos no tienen placa. Asígnela en PROGRAMACIÓN antes de despachar.", vbExclamation
        Else
            Msg "Marque con X la fila del vehículo que va a despachar.", vbExclamation
        End If
        Exit Sub
    End If
    arr = Split(placas, vbLf)
    For i = 0 To UBound(arr)
        For j = 1 To nP
            If P(j).placa = arr(i) Then
                nPed = nPed + 1
                peso = peso + P(j).peso
                AgregarUnico claves, ClavePed(P(j).ref, P(j).parte)
                If P(j).faId = 0 Then AgregarUnico faltan, P(j).ref & IIf(P(j).parte <> "", "-" & P(j).parte, "") & " (" & arr(i) & ")"
            End If
        Next j
    Next i
    If faltan <> "" Then
        Msg "No se puede despachar: estos pedidos no tienen Formato A registrado (es obligatorio):" & vbLf & vbLf & _
            Replace(faltan, vbLf, vbLf) & vbLf & vbLf & "Regístrelo en la hoja FORMATO A y vuelva a intentarlo.", vbCritical, "Despacho bloqueado"
        Exit Sub
    End If
    recordatorio = "Antes de despachar, confirme:" & vbLf & _
                   "  • Picking: Formato P impreso y firmado" & vbLf & _
                   "  • Formato A: registrado" & vbLf
    If Not EsNacionales() Then
        recordatorio = recordatorio & "  • Consolidado Comercial revisado" & vbLf & "  • Documentos de Ruta impresos (Rutero, Planilla, Informe…)" & vbLf
    End If
    recordatorio = recordatorio & vbLf & "Se despacharán " & nPed & " pedido(s) · " & FmtKg(peso) & " en: " & Replace(placas, vbLf, ", ") & _
                   vbLf & "Salen del Corte y de la Programación (quedan en el Historial)." & vbLf & vbLf & "¿Despachar?"
    If Msg(recordatorio, vbYesNo + vbQuestion, "Despachar") <> vbYes Then Exit Sub
    Congelar True
    Set wc = Hoja(H_BD_CORTE)
    datos = LeerTabla(wc, 2, CO_N, n)
    If n > 0 Then
        ReDim marcar(1 To n)
        For i = 1 To n
            If InStr(1, vbLf & claves & vbLf, vbLf & ClavePed(Txt(datos(i, CO_REF)), Txt(datos(i, CO_PARTE))) & vbLf, vbTextCompare) > 0 Then marcar(i) = True
        Next i
        BorrarFilasMarcadas wc, 2, CO_N, marcar
    End If
    Set wp = Hoja(H_BD_PROG)
    datos = LeerTabla(wp, 2, PR_N, n)
    If n > 0 Then
        ReDim marcar(1 To n)
        For i = 1 To n
            If InStr(1, vbLf & claves & vbLf, vbLf & ClavePed(Txt(datos(i, PR_REF)), Txt(datos(i, PR_PARTE))) & vbLf, vbTextCompare) > 0 Then marcar(i) = True
        Next i
        BorrarFilasMarcadas wp, 2, PR_N, marcar
    End If
    Congelar False
    Registrar "Pendientes", "Despachar", nPed & " pedido(s) en " & Replace(placas, vbLf, ", ") & ": " & Replace(claves, vbLf, ", ")
    RenderPendientes
    Msg "Despachados " & nPed & " pedido(s) en " & Replace(placas, vbLf, ", ") & ".", vbInformation
End Sub

' ---------------------------------------------------------------------------------------------
'  PICKING por vehículo (orden de cargue: consecutivo descendente)
' ---------------------------------------------------------------------------------------------
Public Sub CalcularEstibas(ByVal k As Long, ByRef completas As Double, ByRef saldos As Double)
    Dim est As Double
    If L(k).cpe > 0 Then
        est = Int(L(k).cajas / L(k).cpe + 0.0000001)
        completas = est * L(k).cpe
    Else
        completas = 0
    End If
    saldos = L(k).cajas - completas
    If Abs(saldos) < 0.0000001 Then saldos = 0
End Sub

Public Function ColsPicking() As Long
    If EsNacionales() Then ColsPicking = 12 Else ColsPicking = 10
End Function

Public Sub RenderPicking()
    Dim ws As Worksheet, sel As String, idx As Variant, i As Long, j As Long, k As Long, f As Long, ip As Long
    Dim placa As String, ant As String, orden As Long, nc As Long, v() As Variant, comp As Double, sal As Double
    Dim tE As Double, tS As Double, tU As Double, vE As Double, vS As Double, vU As Double, nVeh As Long
    Dim nPed As Long, nLin As Long, cajasTot As Double, pesoTot As Double, c0 As Long
    Set ws = Hoja(H_PICKING)
    Congelar True
    On Error GoTo fin
    CargarModelo
    ActualizarListas
    LimpiarDesde ws, FD_PICK
    LimpiarPastillas ws
    nc = ColsPicking()
    sel = NormPlaca(ws.Range("C6").Value)
    If UCase(Txt(ws.Range("C6").Value)) = "(TODOS)" Then sel = ""
    idx = OrdenPorVehiculo(True, True)
    f = FD_PICK
    ant = Chr(1)
    If EsNacionales() Then c0 = 1 Else c0 = 0
    For i = 1 To nP
        ip = idx(i)
        placa = P(ip).placa
        If placa <> "" And (sel = "" Or placa = sel) Then
            If placa <> ant Then
                If ant <> Chr(1) Then f = FilaTotalVehiculo(ws, f, ant, vE, vS, vU, nc)
                orden = orden + 1
                nVeh = nVeh + 1
                vE = 0: vS = 0: vU = 0
                ant = placa
            End If
            nPed = nPed + 1
            tE = 0: tS = 0: tU = 0
            For k = 1 To nL
                If L(k).ped = ip Then
                    CalcularEstibas k, comp, sal
                    ReDim v(1 To 1, 1 To nc)
                    If EsNacionales() Then
                        v(1, 1) = orden
                        v(1, 2) = ClaseDePedido(ip)
                        v(1, 3) = P(ip).consec
                        v(1, 4) = PosicionTexto(L(k).mat)
                        v(1, 5) = L(k).lote
                        v(1, 6) = L(k).mat
                        v(1, 7) = L(k).texto
                        v(1, 8) = UbicacionTexto(L(k).mat)
                        v(1, 9) = P(ip).cliente
                        v(1, 10) = comp
                        v(1, 11) = sal
                        v(1, 12) = L(k).cant
                    Else
                        v(1, 1) = placa
                        v(1, 2) = P(ip).consec
                        v(1, 3) = L(k).lote
                        v(1, 4) = L(k).mat
                        v(1, 5) = L(k).texto
                        v(1, 6) = UbicacionTexto(L(k).mat)
                        v(1, 7) = P(ip).cliente
                        v(1, 8) = comp
                        v(1, 9) = sal
                        v(1, 10) = L(k).cant
                    End If
                    ws.Range(ws.Cells(f, 1), ws.Cells(f, nc)).Value = v
                    EstiloDatos ws.Range(ws.Cells(f, 1), ws.Cells(f, nc))
                    ws.Range(ws.Cells(f, nc - 2), ws.Cells(f, nc - 1)).NumberFormat = "#,##0.##"
                    ws.Cells(f, nc).NumberFormat = "#,##0"
                    If UbicacionTexto(L(k).mat) = "" Then
                        ws.Cells(f, 6 + c0 * 2).Value = "Sin ubicar"
                        ws.Cells(f, 6 + c0 * 2).Font.Color = ColorHex("C62828")
                    End If
                    tE = tE + comp: tS = tS + sal: tU = tU + L(k).cant
                    nLin = nLin + 1
                    cajasTot = cajasTot + L(k).cajas
                    pesoTot = pesoTot + L(k).peso
                    f = f + 1
                End If
            Next k
            ' Subtotal del pedido: "Total N"
            ws.Cells(f, 1 + c0).Value = IIf(EsNacionales(), ClaseDePedido(ip), placa)
            ws.Cells(f, 2 + c0).Value = "Total " & IIf(P(ip).consec > 0, P(ip).consec, P(ip).ref)
            ws.Cells(f, nc - 2).Value = tE
            ws.Cells(f, nc - 1).Value = tS
            ws.Cells(f, nc).Value = tU
            ws.Range(ws.Cells(f, nc - 2), ws.Cells(f, nc - 1)).NumberFormat = "#,##0.##"
            ws.Cells(f, nc).NumberFormat = "#,##0"
            EstiloTotal ws.Range(ws.Cells(f, 1), ws.Cells(f, nc))
            ws.Range(ws.Cells(f, 1), ws.Cells(f, nc)).Interior.Color = ColorHex("E8F5E9")
            f = f + 1
            vE = vE + tE: vS = vS + tS: vU = vU + tU
        End If
    Next i
    If ant <> Chr(1) Then f = FilaTotalVehiculo(ws, f, ant, vE, vS, vU, nc)
    If nVeh = 0 Then
        ws.Cells(FD_PICK, 1).Value = "No hay pedidos programados" & IIf(sel <> "", " en " & sel, "") & ". Asigne vehículos en PROGRAMACIÓN."
        ws.Cells(FD_PICK, 1).Font.Italic = True
    End If
    Pastilla ws, 1, "Vehículos", FmtNum(CDbl(nVeh))
    Pastilla ws, 2, "Pedidos", FmtNum(CDbl(nPed)), "libre"
    Pastilla ws, 3, "Líneas", FmtNum(CDbl(nLin)), "total"
    Pastilla ws, 4, "Cajas", FmtNum(cajasTot, 1), "disponible"
    Pastilla ws, 5, "Peso", FmtKg(pesoTot), "disponible"
    Aviso ws, "Orden de alistamiento por vehículo: el último en entregarse se carga primero (consecutivo descendente)."
fin:
    If Err.Number <> 0 Then gErrTxt = Err.Description & " (" & Err.Number & ")" Else gErrTxt = ""
    Congelar False
    If gErrTxt <> "" Then Msg "Error al mostrar Picking: " & gErrTxt, vbExclamation
End Sub

Private Function FilaTotalVehiculo(ByVal ws As Worksheet, ByVal f As Long, ByVal placa As String, _
                                   ByVal e As Double, ByVal s As Double, ByVal u As Double, ByVal nc As Long) As Long
    ws.Cells(f, 1).Value = "TOTAL VEHÍCULO " & EtiquetaPlaca(placa)
    ws.Cells(f, nc - 2).Value = e
    ws.Cells(f, nc - 1).Value = s
    ws.Cells(f, nc).Value = u
    ws.Range(ws.Cells(f, nc - 2), ws.Cells(f, nc - 1)).NumberFormat = "#,##0.##"
    ws.Cells(f, nc).NumberFormat = "#,##0"
    EstiloTotal ws.Range(ws.Cells(f, 1), ws.Cells(f, nc))
    FilaTotalVehiculo = f + 2
End Function

' ---------------------------------------------------------------------------------------------
'  FORMATO P (hoja de alistamiento para imprimir). Encabezado fijo en las filas 1-17.
' ---------------------------------------------------------------------------------------------
Public Sub GenerarFormatoP()
    Dim wsP As Worksheet, wsK As Worksheet, sel As String, idx As Variant, i As Long, k As Long, f As Long
    Dim ip As Long, comp As Double, sal As Double, tE As Double, tS As Double, tU As Double
    Dim vE As Double, vS As Double, vU As Double, hay As Boolean, clase As String, filaIni As Long
    Set wsK = Hoja(H_PICKING)
    Set wsP = Hoja(H_FORMATO_P)
    CargarModelo
    sel = NormPlaca(wsK.Range("C6").Value)
    If sel = "" Or UCase(Txt(wsK.Range("C6").Value)) = "(TODOS)" Then
        Msg "Elija en la celda C6 de PICKING el vehículo (placa) del que quiere el Formato P.", vbExclamation
        Exit Sub
    End If
    Congelar True
    On Error GoTo fin
    SinSaltosDePagina wsP
    With wsP.Range(wsP.Cells(18, 1), wsP.Cells(1000, 16))
        .UnMerge
        .Clear
    End With
    wsP.Range("M9").Value = Format(Date, "dd/mm/yyyy")
    idx = OrdenPorVehiculo(True, True)
    f = 18
    filaIni = f
    For i = 1 To nP
        ip = idx(i)
        If P(ip).placa = sel Then
            hay = True
            clase = ClaseDePedido(ip)
            tE = 0: tS = 0: tU = 0
            For k = 1 To nL
                If L(k).ped = ip Then
                    CalcularEstibas k, comp, sal
                    wsP.Cells(f, 4).Value = clase
                    wsP.Cells(f, 5).Value = P(ip).consec
                    wsP.Cells(f, 6).NumberFormat = "@"
                    wsP.Cells(f, 6).Value = L(k).mat
                    If EsNacionales() Then
                        wsP.Cells(f, 7).Value = P(ip).cliente
                    Else
                        wsP.Cells(f, 7).NumberFormat = "@"
                        wsP.Cells(f, 7).Value = L(k).ean
                    End If
                    wsP.Cells(f, 8).Value = L(k).texto
                    wsP.Cells(f, 9).Value = L(k).lote
                    wsP.Cells(f, 10).Value = VencimientoDe(L(k).mat)
                    wsP.Cells(f, 10).NumberFormat = "dd/mm/yyyy"
                    wsP.Cells(f, 11).Value = UbicacionTexto(L(k).mat)
                    wsP.Cells(f, 12).Value = comp
                    wsP.Cells(f, 13).Value = sal
                    wsP.Cells(f, 14).Value = L(k).cant
                    FilaFormatoP wsP, f, False
                    tE = tE + comp: tS = tS + sal: tU = tU + L(k).cant
                    f = f + 1
                End If
            Next k
            wsP.Cells(f, 4).Value = clase
            wsP.Cells(f, 5).Value = "Total " & P(ip).consec
            wsP.Cells(f, 12).Value = tE
            wsP.Cells(f, 13).Value = tS
            wsP.Cells(f, 14).Value = tU
            FilaFormatoP wsP, f, True
            f = f + 1
            vE = vE + tE: vS = vS + tS: vU = vU + tU
        End If
    Next i
    If Not hay Then
        Congelar False
        Msg "El vehículo " & sel & " no tiene pedidos programados.", vbExclamation
        Exit Sub
    End If
    wsP.Cells(f, 4).Value = "Total " & clase
    wsP.Cells(f, 12).Value = vE
    wsP.Cells(f, 13).Value = vS
    wsP.Cells(f, 14).Value = vU
    FilaFormatoP wsP, f, True
    f = f + 2
    ' CAJAS · Total general
    wsP.Rows(f).RowHeight = 49.95
    wsP.Cells(f, 12).Value = "CAJAS"
    wsP.Cells(f, 13).Value = "Total general"
    wsP.Cells(f, 14).Value = vE + vS
    RotuloP wsP.Range(wsP.Cells(f, 12), wsP.Cells(f, 13)), 20, True
    RotuloP wsP.Cells(f, 14), 20, False
    f = f + 3
    ' AUDITORIA
    wsP.Range(wsP.Cells(f, 3), wsP.Cells(f, 14)).Merge
    wsP.Cells(f, 3).Value = "AUDITORIA"
    RotuloP wsP.Range(wsP.Cells(f, 3), wsP.Cells(f, 14)), 20, True
    wsP.Rows(f).RowHeight = 49.95
    f = f + 1
    wsP.Range(wsP.Cells(f, 3), wsP.Cells(f, 7)).Merge: wsP.Cells(f, 3).Value = "RESPONSABLE"
    wsP.Range(wsP.Cells(f, 8), wsP.Cells(f, 12)).Merge: wsP.Cells(f, 8).Value = "CAJAS"
    wsP.Range(wsP.Cells(f, 13), wsP.Cells(f, 14)).Merge: wsP.Cells(f, 13).Value = "FIRMA"
    RotuloP wsP.Range(wsP.Cells(f, 3), wsP.Cells(f, 14)), 20, True
    wsP.Rows(f).RowHeight = 49.95
    f = f + 1
    For i = 1 To 3
        wsP.Range(wsP.Cells(f, 3), wsP.Cells(f, 7)).Merge
        wsP.Cells(f, 3).Value = Choose(i, "ALISTADOR RESPONSABLE 1", "ALISTADOR RESPONSABLE 2", "Vo Bo ALMACENISTA")
        RotuloP wsP.Range(wsP.Cells(f, 3), wsP.Cells(f, 7)), 20, True
        wsP.Range(wsP.Cells(f, 8), wsP.Cells(f, 12)).Merge
        wsP.Range(wsP.Cells(f, 13), wsP.Cells(f, 14)).Merge
        RotuloP wsP.Range(wsP.Cells(f, 8), wsP.Cells(f, 14)), 20, False
        wsP.Rows(f).RowHeight = 49.95
        f = f + 1
    Next i
    ImpresionFormatoP wsP, f
    Congelar False
    Registrar "Picking", "Formato P", sel & " (" & (f - filaIni) & " filas)"
    wsP.Activate
    wsP.Range("A1").Select
    Exit Sub
fin:
    gErrTxt = Err.Description & " (" & Err.Number & ")"
    Congelar False
    Msg "Error al generar el Formato P: " & gErrTxt, vbExclamation
End Sub

' Impresión de la hoja FORMATO P: horizontal, ajustada al ancho de la hoja (carta), centrada, con el
' encabezado de la tabla (fila 17) repetido en cada hoja y el marco verde oscuro de las columnas B y O
Private Sub ImpresionFormatoP(ByVal ws As Worksheet, ByVal ult As Long)
    Dim marco As Long
    marco = ColorHex("375623")
    With ws.Range(ws.Cells(18, 2), ws.Cells(ult, 2)).Borders(7)
        .LineStyle = XL_CONTINUOUS
        .Weight = XL_MEDIUM
        .Color = marco
    End With
    With ws.Range(ws.Cells(18, 15), ws.Cells(ult, 15)).Borders(10)
        .LineStyle = XL_CONTINUOUS
        .Weight = XL_MEDIUM
        .Color = marco
    End With
    With ws.Range(ws.Cells(ult, 2), ws.Cells(ult, 15)).Borders(9)
        .LineStyle = XL_CONTINUOUS
        .Weight = XL_MEDIUM
        .Color = marco
    End With
    If ImpresionYaAplicada(ws, "P|" & ult) Then Exit Sub
    PausarImpresora True
    On Error Resume Next
    With ws.PageSetup
        .PaperSize = XL_PAPEL_CARTA
        .PrintArea = "$B$2:$O$" & ult
        .PrintTitleRows = "$17:$17"
        .Orientation = 2
        .Zoom = False
        .FitToPagesWide = 1
        .FitToPagesTall = False
        .CenterHorizontally = True
        .LeftMargin = Application.InchesToPoints(0.25)
        .RightMargin = Application.InchesToPoints(0.25)
        .TopMargin = Application.InchesToPoints(0.3937)
        .BottomMargin = Application.InchesToPoints(0.3937)
        .HeaderMargin = Application.InchesToPoints(0.315)
        .FooterMargin = Application.InchesToPoints(0.315)
    End With
    PausarImpresora False
    Err.Clear
End Sub

Private Sub FilaFormatoP(ByVal ws As Worksheet, ByVal f As Long, ByVal total As Boolean)
    Dim alto As Double, lin As Long
    ' Alto de la fila: 79,85 como el original; en Nacionales crece si el nombre del CLIENTE (G, letra 30, unos
    ' 30 caracteres por renglón) o el TEXTO (H, letra 20, unos 34) necesitan más renglones, para que salgan completos
    alto = 79.85
    If Not total And EsNacionales() Then
        lin = Int((Len(Txt(ws.Cells(f, 7).Value)) - 1) / 30) + 1
        If lin * 36 + 8 > alto Then alto = lin * 36 + 8
        lin = Int((Len(Txt(ws.Cells(f, 8).Value)) - 1) / 34) + 1
        If lin * 24 + 8 > alto Then alto = lin * 24 + 8
        If alto > 409 Then alto = 409
    End If
    ws.Rows(f).RowHeight = alto
    With ws.Range(ws.Cells(f, 3), ws.Cells(f, 14))
        .Font.Name = "Arial"
        .HorizontalAlignment = XL_CENTER
        .VerticalAlignment = XL_CENTER
        .WrapText = True
    End With
    ws.Range(ws.Cells(f, 3), ws.Cells(f, 4)).Font.Size = 20
    ws.Range(ws.Cells(f, 5), ws.Cells(f, 14)).Font.Size = 30
    ws.Range(ws.Cells(f, 8), ws.Cells(f, 8)).Font.Size = 20
    BordesNegros ws.Range(ws.Cells(f, 3), ws.Cells(f, 14))
    If total Then
        ws.Range(ws.Cells(f, 3), ws.Cells(f, 14)).Interior.Color = ColorHex("A9D08E")
        ws.Range(ws.Cells(f, 3), ws.Cells(f, 14)).Font.Bold = True
    End If
    ws.Range(ws.Cells(f, 12), ws.Cells(f, 13)).NumberFormat = "General"
    ws.Cells(f, 14).NumberFormat = "#,##0"
End Sub

Private Sub RotuloP(ByVal rng As Range, ByVal tam As Long, ByVal verde As Boolean)
    With rng
        .Font.Name = "Arial"
        .Font.Size = tam
        .Font.Bold = verde
        .HorizontalAlignment = XL_CENTER
        .VerticalAlignment = XL_CENTER
        .WrapText = True
        If verde Then .Interior.Color = ColorHex("C6E0B4")
    End With
    BordesNegros rng
End Sub

Public Sub FormatoPPdf()
    ExportarPDF Hoja(H_FORMATO_P), "Formato P"
End Sub

' ---------------------------------------------------------------------------------------------
'  COMERCIALIZADOS: productos de las ubicaciones con nombre (ZMEZANINE, ZMEZANINE 2…) de los pedidos
'  del corte, por placa y en orden de cargue (consecutivo de mayor a menor), con total por placa y
'  total general, como la hoja «Comercializados» del Excel de despacho.
'   A Placa | B Secuencia | C Cliente | D Pedido | E Material | F Denominación | G Ubicación | H Cajas
'   I Und x caja | J Unidades.   Filtros: C6 placa, F6 ubicación.
' ---------------------------------------------------------------------------------------------
Public Function EsComercializado(ByVal sku As String) As Boolean
    Dim u As String
    u = UbicacionTexto(sku)
    EsComercializado = (u <> "" And Left(u, 8) <> "PASILLO ")
End Function

Public Sub RenderComercializados()
    Dim ws As Worksheet, idx As Variant, i As Long, j As Long, k As Long, f As Long, ip As Long, n As Long
    Dim selP As String, selU As String, ub As String, grupo As String, ant As String, nVeh As Long, skus As String
    Dim tC As Double, tU As Double, gC As Double, gU As Double, v() As Variant
    Set ws = Hoja(H_COMERCIALIZADOS)
    Congelar True
    On Error GoTo fin
    CargarModelo
    ActualizarListas
    LimpiarDesde ws, FD_COM
    LimpiarPastillas ws
    selP = NormPlaca(ws.Range("C6").Value)
    If UCase(Txt(ws.Range("C6").Value)) = "(TODOS)" Then selP = ""
    selU = UCase(Trim(Txt(ws.Range("F6").Value)))
    If selU = "(TODAS)" Then selU = ""
    ws.Range("A7").Value = "COMERCIALIZADOS POR PLACA   ·   " & Format(Date, "dd/mm/yyyy")
    ws.Range("A7").Font.Bold = True
    ws.Range("A7").Font.Size = 12
    idx = OrdenPorVehiculo(True, True)
    f = FD_COM
    ant = Chr(1)
    For j = 1 To nP
        ip = idx(j)
        If selP = "" Or NormPlaca(P(ip).placa) = selP Then
            For k = 1 To nL
                If L(k).ped = ip Then
                    ub = UbicacionTexto(L(k).mat)
                    If EsComercializado(L(k).mat) And (selU = "" Or ub = selU) Then
                        If P(ip).placa = "" Then grupo = "SIN VEHÍCULO" Else grupo = ClaseDePedido(ip)
                        If grupo <> ant Then
                            If ant <> Chr(1) Then
                                TotalComercializados ws, f, "Total " & ant, tC, tU
                                f = f + 1
                            End If
                            ant = grupo
                            tC = 0: tU = 0
                            nVeh = nVeh + 1
                        End If
                        ReDim v(1 To 1, 1 To 10)
                        v(1, 1) = grupo
                        If P(ip).consec > 0 Then v(1, 2) = P(ip).consec
                        v(1, 3) = P(ip).cliente
                        v(1, 4) = P(ip).ref & IIf(P(ip).parte <> "", " " & P(ip).parte, "")
                        v(1, 5) = L(k).mat
                        v(1, 6) = L(k).texto
                        v(1, 7) = ub
                        If L(k).sinMaestra Then v(1, 8) = "Sin maestra" Else v(1, 8) = Round(L(k).cajas, 2)
                        If L(k).upc > 0 Then v(1, 9) = L(k).upc
                        v(1, 10) = L(k).cant
                        ws.Range(ws.Cells(f, 4), ws.Cells(f, 5)).NumberFormat = "@"
                        ws.Range(ws.Cells(f, 1), ws.Cells(f, 10)).Value = v
                        EstiloDatos ws.Range(ws.Cells(f, 1), ws.Cells(f, 10))
                        ws.Range(ws.Cells(f, 1), ws.Cells(f, 2)).HorizontalAlignment = XL_CENTER
                        ws.Range(ws.Cells(f, 7), ws.Cells(f, 10)).HorizontalAlignment = XL_CENTER
                        ws.Cells(f, 8).NumberFormat = "#,##0.##"
                        ws.Range(ws.Cells(f, 9), ws.Cells(f, 10)).NumberFormat = "#,##0"
                        tC = tC + L(k).cajas: tU = tU + L(k).cant
                        gC = gC + L(k).cajas: gU = gU + L(k).cant
                        AgregarUnico skus, Clave(L(k).mat)
                        n = n + 1
                        f = f + 1
                    End If
                End If
            Next k
        End If
    Next j
    If n > 0 Then
        TotalComercializados ws, f, "Total " & ant, tC, tU
        f = f + 1
        TotalComercializados ws, f, "TOTAL GENERAL", gC, gU
        ws.Range(ws.Cells(f, 1), ws.Cells(f, 10)).Interior.Color = ColorHex("A9D08E")
    Else
        ws.Cells(FD_COM, 1).Value = "No hay productos comercializados (ubicaciones como ZMEZANINE) en el corte" & _
                                    IIf(selP <> "", " para " & selP, "") & IIf(selU <> "", " en " & selU, "") & "."
        ws.Cells(FD_COM, 1).Font.Italic = True
        f = FD_COM
    End If
    Pastilla ws, 1, "Vehículos", FmtNum(CDbl(nVeh))
    Pastilla ws, 2, "Líneas", FmtNum(CDbl(n)), "libre"
    Pastilla ws, 3, "SKU", FmtNum(CDbl(ContarLista(skus)))
    Pastilla ws, 4, "Cajas", FmtNum(gC, 1), "disponible"
    Pastilla ws, 5, "Unidades", FmtNum(gU), "disponible"
    Aviso ws, "Productos de las ubicaciones con nombre (ZMEZANINE, ZMEZANINE 2…) de los pedidos del corte, " & _
              "por placa y en orden de cargue.   ·   C6 = placa, F6 = ubicación; (Todos) / (Todas) = sin filtro."
    ConfigurarImpresion ws, "$A$6:$J$" & f, True, "$8:$8"
fin:
    If Err.Number <> 0 Then gErrTxt = Err.Description & " (" & Err.Number & ")" Else gErrTxt = ""
    Congelar False
    If gErrTxt <> "" Then Msg "Error al mostrar Comercializados: " & gErrTxt, vbExclamation
End Sub

Private Sub TotalComercializados(ByVal ws As Worksheet, ByVal f As Long, ByVal texto As String, _
                                 ByVal cajas As Double, ByVal unidades As Double)
    ws.Cells(f, 1).Value = texto
    ws.Cells(f, 8).Value = Round(cajas, 2)
    ws.Cells(f, 10).Value = unidades
    ws.Cells(f, 8).NumberFormat = "#,##0.##"
    ws.Cells(f, 10).NumberFormat = "#,##0"
    EstiloTotal ws.Range(ws.Cells(f, 1), ws.Cells(f, 10))
    ws.Range(ws.Cells(f, 7), ws.Cells(f, 10)).HorizontalAlignment = XL_CENTER
End Sub

Public Sub ComercializadosPdf()
    ExportarPDF Hoja(H_COMERCIALIZADOS), "Comercializados"
End Sub

Public Sub ExportarComercializados()
    Dim ws As Worksheet, ult As Long
    Set ws = Hoja(H_COMERCIALIZADOS)
    ult = UltimaFila(ws, 1)
    If ult < FD_COM Then Exit Sub
    ExportarRangoALibro ws.Range(ws.Cells(FD_COM - 1, 1), ws.Cells(ult, 10)), "Comercializados"
End Sub
