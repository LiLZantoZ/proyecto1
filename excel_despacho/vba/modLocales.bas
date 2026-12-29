Option Explicit
' =============================================================================================
'  modLocales — solo Despacho Locales: CONSOLIDADO COMERCIAL, DOCUMENTOS DE RUTA y CLIENTES
' =============================================================================================

Private Function PlacasFiltro(ByVal texto As String) As String
    Dim arr() As String, i As Long, s As String
    texto = Replace(Replace(texto, ";", ","), vbLf, ",")
    If Trim(texto) = "" Or UCase(Trim(texto)) = "(TODAS)" Then Exit Function
    arr = Split(texto, ",")
    For i = 0 To UBound(arr)
        AgregarUnico s, NormPlaca(arr(i))
    Next i
    PlacasFiltro = s
End Function

Private Function EnLista(ByVal lista As String, ByVal s As String) As Boolean
    If lista = "" Then
        EnLista = True
    Else
        EnLista = InStr(1, vbLf & lista & vbLf, vbLf & s & vbLf, vbTextCompare) > 0
    End If
End Function

' ---------------------------------------------------------------------------------------------
'  CONSOLIDADO COMERCIAL: A Material | B Denominación | C EAN | D Ubicación | E Piezas | F Cajas
'                         G Peso | H Pedidos | I Vehículos
' ---------------------------------------------------------------------------------------------
Public Sub RenderConsolidado()
    Dim ws As Worksheet, placas As String, i As Long, k As String, g As Long, n As Long, colS As Collection
    Dim sMat() As String, sTxt() As String, sEan() As String, sPz() As Double, sCj() As Double, sPs() As Double
    Dim sPed() As String, sVeh() As String, sSinM() As Boolean, idx() As Long, claves() As String, f As Long
    Dim datos() As Variant, tPz As Double, tCj As Double, tPs As Double, nSinM As Long, pp As Long
    Set ws = Hoja(H_CONSOLIDADO)
    Congelar True
    On Error GoTo fin
    CargarModelo
    ActualizarListas
    LimpiarDesde ws, FD_CONS
    LimpiarPastillas ws
    placas = PlacasFiltro(Txt(ws.Range("C6").Value))
    Set colS = New Collection
    ReDim sMat(1 To nL + 1): ReDim sTxt(1 To nL + 1): ReDim sEan(1 To nL + 1): ReDim sPz(1 To nL + 1)
    ReDim sCj(1 To nL + 1): ReDim sPs(1 To nL + 1): ReDim sPed(1 To nL + 1): ReDim sVeh(1 To nL + 1)
    ReDim sSinM(1 To nL + 1)
    For i = 1 To nL
        pp = L(i).ped
        If EnLista(placas, P(pp).placa) Then
            k = Clave(L(i).mat)
            g = CGet(colS, k)
            If g = 0 Then
                n = n + 1: g = n
                CPut colS, k, g
                sMat(g) = L(i).mat: sTxt(g) = L(i).texto: sEan(g) = L(i).ean
            End If
            sPz(g) = sPz(g) + L(i).cant
            sCj(g) = sCj(g) + L(i).cajas
            sPs(g) = sPs(g) + L(i).peso
            If L(i).sinMaestra Then sSinM(g) = True
            AgregarUnico sPed(g), P(pp).ref
            If P(pp).placa <> "" Then AgregarUnico sVeh(g), P(pp).placa
        End If
    Next i
    If n > 0 Then
        ReDim idx(1 To n): ReDim claves(1 To n)
        For g = 1 To n
            idx(g) = g
            claves(g) = ClaveOrden(sTxt(g)) & ClaveOrden(sMat(g))
        Next g
        OrdenarIndices idx, claves, 1, n
        ReDim datos(1 To n, 1 To 9)
        For i = 1 To n
            g = idx(i)
            datos(i, 1) = sMat(g)
            datos(i, 2) = sTxt(g)
            datos(i, 3) = sEan(g)
            datos(i, 4) = UbicacionTexto(sMat(g))
            datos(i, 5) = sPz(g)
            If sSinM(g) Then datos(i, 6) = "Sin maestra" Else datos(i, 6) = sCj(g)
            datos(i, 7) = sPs(g)
            datos(i, 8) = ContarLista(sPed(g))
            datos(i, 9) = Replace(sVeh(g), vbLf, ", ")
            tPz = tPz + sPz(g): tCj = tCj + sCj(g): tPs = tPs + sPs(g)
            If sSinM(g) Then nSinM = nSinM + 1
        Next i
        ws.Range(ws.Cells(FD_CONS, 1), ws.Cells(FD_CONS + n - 1, 3)).NumberFormat = "@"
        EscribirBloque ws, FD_CONS, 1, datos, n, 9
        EstiloDatos ws.Range(ws.Cells(FD_CONS, 1), ws.Cells(FD_CONS + n - 1, 9))
        ws.Range(ws.Cells(FD_CONS, 5), ws.Cells(FD_CONS + n - 1, 5)).NumberFormat = "#,##0"
        ws.Range(ws.Cells(FD_CONS, 6), ws.Cells(FD_CONS + n - 1, 7)).NumberFormat = "#,##0.0"
        For i = 1 To n
            If VarType(datos(i, 6)) = vbString Then
                ws.Cells(FD_CONS + i - 1, 6).Interior.Color = ColorHex("FEE2E2")
                ws.Cells(FD_CONS + i - 1, 6).Font.Color = ColorHex("C62828")
            End If
        Next i
        f = FD_CONS + n
        ws.Cells(f, 1).Value = "TOTAL GENERAL"
        ws.Cells(f, 5).Value = tPz
        ws.Cells(f, 6).Value = tCj
        ws.Cells(f, 7).Value = tPs
        ws.Cells(f, 5).NumberFormat = "#,##0"
        ws.Range(ws.Cells(f, 6), ws.Cells(f, 7)).NumberFormat = "#,##0.0"
        EstiloTotal ws.Range(ws.Cells(f, 1), ws.Cells(f, 9))
    Else
        ws.Cells(FD_CONS, 1).Value = "No hay líneas en el corte" & IIf(placas <> "", " para esas placas", "") & "."
        ws.Cells(FD_CONS, 1).Font.Italic = True
    End If
    Pastilla ws, 1, "SKU", FmtNum(CDbl(n))
    Pastilla ws, 2, "Piezas", FmtNum(tPz), "libre"
    Pastilla ws, 3, "Cajas", FmtNum(tCj, 1), "disponible"
    Pastilla ws, 4, "Peso", FmtKg(tPs), "disponible"
    Pastilla ws, 5, "SKU sin maestra", FmtNum(CDbl(nSinM)), IIf(nSinM > 0, "defectuoso", "total")
    Aviso ws, "Placas disponibles: " & IIf(PlacasProgramadas() = "", "(ninguna programada)", Replace(PlacasProgramadas(), vbLf, ", ")) & _
              "   ·   Escriba en C6 las placas separadas por coma; vacío = todas."
fin:
    If Err.Number <> 0 Then gErrTxt = Err.Description & " (" & Err.Number & ")" Else gErrTxt = ""
    Congelar False
    If gErrTxt <> "" Then Msg "Error al mostrar el Consolidado: " & gErrTxt, vbExclamation
End Sub

Public Sub ExportarConsolidado()
    Dim ws As Worksheet, ult As Long
    Set ws = Hoja(H_CONSOLIDADO)
    ult = UltimaFila(ws, 1)
    If ult < FD_CONS Then Exit Sub
    ExportarRangoALibro ws.Range(ws.Cells(FD_CONS - 1, 1), ws.Cells(ult, 9)), "Consolidado Comercial"
End Sub

' ---------------------------------------------------------------------------------------------
'  DOCUMENTOS DE RUTA
' ---------------------------------------------------------------------------------------------
Public Sub RuteroEntrega()
    Hoja(H_DOC_RUTA).Range("F6").Value = "RUTERO DE ENTREGA"
    RenderDocRuta
End Sub
Public Sub PlanillaEntregas()
    Hoja(H_DOC_RUTA).Range("F6").Value = "SEGUIMIENTO ENTREGAS"
    RenderDocRuta
End Sub
Public Sub InformeDespacho()
    Hoja(H_DOC_RUTA).Range("F6").Value = "INFORME DE DESPACHO"
    RenderDocRuta
End Sub
Public Sub PrioridadesCargue()
    Hoja(H_DOC_RUTA).Range("F6").Value = "PRIORIDADES PARA CARGUE"
    RenderDocRuta
End Sub
Public Sub TrazabilidadDespacho()
    Hoja(H_DOC_RUTA).Range("F6").Value = "TRAZABILIDAD DE DESPACHO"
    RenderDocRuta
End Sub

Private Function OrdenRuta(ByVal placa As String, ByRef n As Long) As Variant
    Dim idx() As Long, claves() As String, i As Long, m As Long
    ReDim idx(1 To nP + 1)
    ReDim claves(1 To nP + 1)
    n = 0
    For i = 1 To nP
        If P(i).placa = placa Then
            n = n + 1
            idx(n) = i
            claves(i) = IIf(P(i).consec > 0, "0" & Rellenar(CDbl(P(i).consec), 6), "1") & ClaveOrdenPedido(i)
        End If
    Next i
    If n > 1 Then OrdenarIndices idx, claves, 1, n
    OrdenRuta = idx
End Function

Private Sub TituloDoc(ByVal ws As Worksheet, ByVal f As Long, ByVal titulo As String, ByVal subtitulo As String, ByVal nc As Long)
    ws.Range(ws.Cells(f, 1), ws.Cells(f, nc)).Merge
    ws.Cells(f, 1).Value = titulo
    With ws.Range(ws.Cells(f, 1), ws.Cells(f, nc))
        .Font.Size = 16
        .Font.Bold = True
        .Font.Color = ColorHex("FFFFFF")
        .Interior.Color = ColorHex("2E7D32")
        .HorizontalAlignment = XL_CENTER
        .VerticalAlignment = XL_CENTER
    End With
    ws.Rows(f).RowHeight = 30
    ws.Range(ws.Cells(f + 1, 1), ws.Cells(f + 1, nc)).Merge
    ws.Cells(f + 1, 1).Value = subtitulo
    ws.Cells(f + 1, 1).HorizontalAlignment = XL_CENTER
    ws.Cells(f + 1, 1).Font.Bold = True
    ws.Cells(f + 1, 1).Font.Color = ColorHex("1B5E20")
End Sub

Private Sub EncabezadoDoc(ByVal ws As Worksheet, ByVal f As Long, ByVal enc As Variant)
    Dim nc As Long
    nc = UBound(enc) - LBound(enc) + 1
    ws.Range(ws.Cells(f, 1), ws.Cells(f, nc)).Value = enc
    EstiloEncabezado ws.Range(ws.Cells(f, 1), ws.Cells(f, nc))
    ws.Rows(f).RowHeight = 30
End Sub

Public Sub RenderDocRuta()
    Dim ws As Worksheet, doc As String, placa As String, f As Long, ini As Long, idx As Variant, n As Long, i As Long
    Dim ip As Long, tP As Double, tC As Double, tV As Double, nc As Long, buscar As String
    Set ws = Hoja(H_DOC_RUTA)
    Congelar True
    On Error GoTo fin
    CargarModelo
    ActualizarListas
    LimpiarDesde ws, 8
    doc = UCase(Txt(ws.Range("F6").Value))
    If doc = "" Then doc = "RUTERO DE ENTREGA"
    placa = NormPlaca(ws.Range("C6").Value)
    If UCase(Txt(ws.Range("C6").Value)) = "(TODAS)" Then placa = ""
    buscar = Txt(ws.Range("I6").Value)
    f = 8
    Select Case doc
    Case "RUTERO DE ENTREGA", "SEGUIMIENTO ENTREGAS", "INFORME DE DESPACHO"
        If placa = "" Then
            ws.Cells(f, 1).Value = "Elija la placa en C6 para armar el " & LCase(doc) & "."
            ws.Cells(f, 1).Font.Italic = True
            GoTo listo
        End If
        idx = OrdenRuta(placa, n)
        If doc = "RUTERO DE ENTREGA" Then
            nc = 8
            TituloDoc ws, f, "RUTERO DE ENTREGA", "PLACA " & EtiquetaPlaca(placa) & "   ·   " & Format(Date, "dd/mm/yyyy"), nc
            f = f + 3
            EncabezadoDoc ws, f, Array("Secuencia", "Observación", "Documento Comercial", "Razón Social", "Municipio", "Barrio", "Peso", "Cajas")
            f = f + 1
            ini = f
            For i = 1 To n
                ip = idx(i)
                ws.Range(ws.Cells(f, 1), ws.Cells(f, nc)).Value = Array(IIf(P(ip).consec > 0, P(ip).consec, ""), P(ip).obs, _
                    P(ip).ref & IIf(P(ip).parte <> "", "-" & P(ip).parte, ""), P(ip).cliente, P(ip).municipio, P(ip).barrio, P(ip).peso, P(ip).cajas)
                tP = tP + P(ip).peso: tC = tC + P(ip).cajas
                f = f + 1
            Next i
            ws.Range(ws.Cells(f, 1), ws.Cells(f, nc)).Value = Array("Total general", "", "", "", "", "", tP, tC)
        ElseIf doc = "SEGUIMIENTO ENTREGAS" Then
            nc = 5
            TituloDoc ws, f, "SEGUIMIENTO ENTREGAS", "PLACA " & EtiquetaPlaca(placa) & "   ·   FECHA RUTA: " & Format(Date, "dd/mm/yyyy"), nc
            f = f + 3
            EncabezadoDoc ws, f, Array("Secuencia", "Razón Social", "Hora Inicio", "Hora Final", "Firma Cliente")
            f = f + 1
            ini = f
            For i = 1 To n
                ip = idx(i)
                ws.Range(ws.Cells(f, 1), ws.Cells(f, nc)).Value = Array(IIf(P(ip).consec > 0, P(ip).consec, ""), P(ip).cliente, "", "", "")
                ws.Rows(f).RowHeight = 30
                f = f + 1
            Next i
            ws.Range(ws.Cells(f, 1), ws.Cells(f, nc)).Value = Array("Total general", n & " entrega(s)", "", "", "")
        Else
            nc = 8
            TituloDoc ws, f, "INFORME DE DESPACHO", "PLACA " & EtiquetaPlaca(placa) & "   ·   " & Format(Date, "dd/mm/yyyy"), nc
            f = f + 3
            EncabezadoDoc ws, f, Array("Fecha de Liberación", "Documento Comercial", "Razón Social", "Municipio", "Vendedor", "Peso", "Cajas", "Venta")
            f = f + 1
            ini = f
            For i = 1 To n
                ip = idx(i)
                ws.Range(ws.Cells(f, 1), ws.Cells(f, nc)).Value = Array(P(ip).creado, P(ip).ref & IIf(P(ip).parte <> "", "-" & P(ip).parte, ""), _
                    P(ip).cliente, P(ip).municipio, P(ip).asesor, P(ip).peso, P(ip).cajas, P(ip).valor)
                tP = tP + P(ip).peso: tC = tC + P(ip).cajas: tV = tV + P(ip).valor
                f = f + 1
            Next i
            ws.Range(ws.Cells(f, 1), ws.Cells(f, nc)).Value = Array("TOTAL GENERAL", "", "", "", "", tP, tC, tV)
            ws.Range(ws.Cells(ini, 1), ws.Cells(f, 1)).NumberFormat = "dd/mm/yyyy"
            ws.Range(ws.Cells(ini, 8), ws.Cells(f, 8)).NumberFormat = "$ #,##0"
        End If
        If f > ini Then EstiloDatos ws.Range(ws.Cells(ini, 1), ws.Cells(f - 1, nc))
        EstiloTotal ws.Range(ws.Cells(f, 1), ws.Cells(f, nc))
        If doc <> "SEGUIMIENTO ENTREGAS" Then
            ws.Range(ws.Cells(ini, 7), ws.Cells(f, 7)).NumberFormat = "#,##0.0"
            If doc = "RUTERO DE ENTREGA" Then ws.Range(ws.Cells(ini, 8), ws.Cells(f, 8)).NumberFormat = "#,##0.0"
            If doc = "INFORME DE DESPACHO" Then
                ws.Range(ws.Cells(ini, 6), ws.Cells(f, 7)).NumberFormat = "#,##0.0"
            End If
        End If
    Case "PRIORIDADES PARA CARGUE"
        f = DocPrioridades(ws, f)
        nc = 8
    Case "TRAZABILIDAD DE DESPACHO"
        f = DocTrazabilidad(ws, f, placa, buscar)
        nc = 9
    Case Else
        ws.Cells(f, 1).Value = "Documento desconocido: elija uno en F6."
    End Select
    ConfigurarImpresion ws, "$A$8:$" & Chr(64 + IIf(nc < 1, 9, nc)) & "$" & (f + 8), True
listo:
    Aviso ws, "Documento: " & doc & IIf(placa <> "", "   ·   Placa: " & placa, "") & "   ·   Use «Imprimir / PDF» para sacarlo."
fin:
    If Err.Number <> 0 Then gErrTxt = Err.Description & " (" & Err.Number & ")" Else gErrTxt = ""
    Congelar False
    If gErrTxt <> "" Then Msg "Error al armar el documento: " & gErrTxt, vbExclamation
End Sub

Private Function DocPrioridades(ByVal ws As Worksheet, ByVal f As Long) As Long
    Dim placas As String, arr() As String, i As Long, j As Long, ini As Long, cj As Double, ps As Double, np As Long
    Dim munis As String, mArr2() As String, mPeso() As Double, nm As Long, best As Long, k As Long, destino As String
    Dim tC As Double, tP As Double, tN As Long, tipo As String
    TituloDoc ws, f, "PRIORIDADES PARA CARGUE", Format(Date, "dd/mm/yyyy"), 8
    f = f + 3
    EncabezadoDoc ws, f, Array("Orden de Cargue", "Placa", "Tipo", "Auxiliares", "Destino", "Cajas", "Peso", "Pedidos")
    f = f + 1
    ini = f
    placas = PlacasProgramadas()
    If placas <> "" Then
        arr = Split(placas, vbLf)
        For i = 0 To UBound(arr)
            cj = 0: ps = 0: np = 0: nm = 0: tipo = ""
            ReDim mArr2(1 To nP + 1): ReDim mPeso(1 To nP + 1)
            For j = 1 To nP
                If P(j).placa = arr(i) Then
                    cj = cj + P(j).cajas: ps = ps + P(j).peso: np = np + 1
                    If tipo = "" Then tipo = P(j).tipoV
                    best = 0
                    For k = 1 To nm
                        If StrComp(mArr2(k), P(j).municipio, vbTextCompare) = 0 Then best = k
                    Next k
                    If best = 0 Then
                        nm = nm + 1: mArr2(nm) = P(j).municipio: best = nm
                    End If
                    mPeso(best) = mPeso(best) + P(j).peso
                End If
            Next j
            ' Destino = el municipio que más peso lleva (+N si hay otros)
            best = 1
            For k = 2 To nm
                If mPeso(k) > mPeso(best) Then best = k
            Next k
            destino = ""
            If nm > 0 Then destino = mArr2(best)
            If nm > 1 Then destino = destino & " (+" & (nm - 1) & ")"
            ws.Range(ws.Cells(f, 1), ws.Cells(f, 8)).Value = Array("", arr(i), tipo, "", destino, cj, ps, np)
            tC = tC + cj: tP = tP + ps: tN = tN + np
            f = f + 1
        Next i
    End If
    If f > ini Then EstiloDatos ws.Range(ws.Cells(ini, 1), ws.Cells(f - 1, 8))
    ws.Range(ws.Cells(f, 1), ws.Cells(f, 8)).Value = Array("TOTAL DEL DÍA", "", "", "", "", tC, tP, tN)
    EstiloTotal ws.Range(ws.Cells(f, 1), ws.Cells(f, 8))
    ws.Range(ws.Cells(ini, 6), ws.Cells(f, 7)).NumberFormat = "#,##0.0"
    f = f + 2
    ws.Range(ws.Cells(f, 1), ws.Cells(f, 8)).Merge
    ws.Cells(f, 1).Value = "OBSERVACIONES"
    EstiloEncabezado ws.Range(ws.Cells(f, 1), ws.Cells(f, 8))
    ws.Range(ws.Cells(f + 1, 1), ws.Cells(f + 4, 8)).Merge
    Bordes ws.Range(ws.Cells(f + 1, 1), ws.Cells(f + 4, 8)), "9CA3AF"
    DocPrioridades = f + 4
End Function

Private Function DocTrazabilidad(ByVal ws As Worksheet, ByVal f As Long, ByVal placa As String, ByVal buscar As String) As Long
    Dim idx() As Long, claves() As String, i As Long, n As Long, k As Long, ini As Long, comp As Double, sal As Double
    Dim tE As Double, tS As Double, tU As Double, pp As Long
    TituloDoc ws, f, "TRAZABILIDAD DE DESPACHO", IIf(placa <> "", "PLACA " & placa, "TODAS LAS PLACAS") & "   ·   " & Format(Date, "dd/mm/yyyy"), 9
    f = f + 3
    EncabezadoDoc ws, f, Array("Placa", "Secuencia", "Pedido", "Material", "Denominación", "Razón Social", "Estibas Completas", "Saldos", "Cantidad")
    f = f + 1
    ini = f
    ReDim idx(1 To nL + 1): ReDim claves(1 To nL + 1)
    For i = 1 To nL
        pp = L(i).ped
        If P(pp).placa <> "" And (placa = "" Or P(pp).placa = placa) Then
            If buscar = "" Or Contiene(P(pp).ref & " " & L(i).mat & " " & L(i).texto & " " & P(pp).cliente, buscar) Then
                n = n + 1
                idx(n) = i
                claves(i) = ClaveOrden(P(pp).placa) & Rellenar(999999 - P(pp).consec, 6) & ClaveOrden(L(i).mat)
            End If
        End If
    Next i
    If n > 1 Then OrdenarIndices idx, claves, 1, n
    For i = 1 To n
        k = idx(i)
        pp = L(k).ped
        CalcularEstibas k, comp, sal
        ws.Range(ws.Cells(f, 1), ws.Cells(f, 9)).Value = Array(P(pp).placa, IIf(P(pp).consec > 0, P(pp).consec, ""), _
            P(pp).ref & IIf(P(pp).parte <> "", "-" & P(pp).parte, ""), L(k).mat, L(k).texto, P(pp).cliente, comp, sal, L(k).cant)
        tE = tE + comp: tS = tS + sal: tU = tU + L(k).cant
        f = f + 1
    Next i
    If f > ini Then EstiloDatos ws.Range(ws.Cells(ini, 1), ws.Cells(f - 1, 9))
    ws.Range(ws.Cells(f, 1), ws.Cells(f, 9)).Value = Array("TOTAL GENERAL", "", "", "", "", "", tE, tS, tU)
    EstiloTotal ws.Range(ws.Cells(f, 1), ws.Cells(f, 9))
    ws.Range(ws.Cells(ini, 7), ws.Cells(f, 8)).NumberFormat = "#,##0.##"
    ws.Range(ws.Cells(ini, 9), ws.Cells(f, 9)).NumberFormat = "#,##0"
    DocTrazabilidad = f
End Function

Public Sub ImprimirDocRuta()
    ExportarPDF Hoja(H_DOC_RUTA), "Documento de ruta"
End Sub

' ---------------------------------------------------------------------------------------------
'  CLIENTES (maestra de clientes con formulario)
'   A Sel | B Código | C NIT/Cédula | D Nombre | E Dirección | F Municipio | G Barrio | H Zona | I Teléfono
' ---------------------------------------------------------------------------------------------
Public Sub RenderClientes()
    Dim ws As Worksheet, i As Long, n As Long, buscar As String, datos() As Variant, zonas As String, nom As String
    Set ws = Hoja(H_CLIENTES)
    Congelar True
    On Error GoTo fin
    CargarMaestras
    LimpiarDesde ws, FD_CLI
    LimpiarPastillas ws
    buscar = Txt(ws.Range("F9").Value)
    If nCl > 0 Then ReDim datos(1 To nCl, 1 To 9)
    For i = 1 To nCl
        If Txt(cArr(i, CL_DEUDOR)) <> "" Then
            nom = Txt(cArr(i, CL_N1))
            If Txt(cArr(i, CL_N2)) <> "" Then nom = nom & " - " & Txt(cArr(i, CL_N2))
            AgregarUnico zonas, Txt(cArr(i, CL_DENOM))
            If buscar = "" Or Contiene(Txt(cArr(i, CL_DEUDOR)) & " " & Txt(cArr(i, CL_NIF)) & " " & nom & " " & _
                                       Txt(cArr(i, CL_POB)) & " " & Txt(cArr(i, CL_DIST)) & " " & Txt(cArr(i, CL_DENOM)), buscar) Then
                n = n + 1
                datos(n, 2) = Txt(cArr(i, CL_DEUDOR))
                datos(n, 3) = Txt(cArr(i, CL_NIF))
                datos(n, 4) = nom
                datos(n, 5) = Txt(cArr(i, CL_CALLE))
                datos(n, 6) = Txt(cArr(i, CL_POB))
                datos(n, 7) = Txt(cArr(i, CL_DIST))
                datos(n, 8) = Txt(cArr(i, CL_DENOM))
                datos(n, 9) = Txt(cArr(i, CL_TEL))
            End If
        End If
    Next i
    If n > 0 Then
        ws.Range(ws.Cells(FD_CLI, 2), ws.Cells(FD_CLI + n - 1, 3)).NumberFormat = "@"
        EscribirBloque ws, FD_CLI, 1, datos, n, 9
        EstiloDatos ws.Range(ws.Cells(FD_CLI, 1), ws.Cells(FD_CLI + n - 1, 9))
        For i = 1 To n
            ws.Cells(FD_CLI + i - 1, COL_CLAVE).Value = "C|" & datos(i, 2)
        Next i
        ws.Range(ws.Cells(FD_CLI, 1), ws.Cells(FD_CLI + n - 1, 1)).HorizontalAlignment = XL_CENTER
        ws.Range(ws.Cells(FD_CLI, 8), ws.Cells(FD_CLI + n - 1, 8)).Interior.Color = ColorHex("E8F5E9")
    Else
        ws.Cells(FD_CLI, 2).Value = IIf(nCl = 0, "No hay clientes. Llene el formulario y pulse «Guardar cliente».", "Ningún cliente coincide con la búsqueda.")
        ws.Cells(FD_CLI, 2).Font.Italic = True
    End If
    Pastilla ws, 1, "Clientes", FmtNum(CDbl(nCl))
    Pastilla ws, 2, "Zonas", FmtNum(CDbl(ContarLista(zonas))), "libre"
    If Txt(ws.Range("I9").Value) <> "" Then
        Aviso ws, "Editando el cliente " & Txt(ws.Range("I9").Value) & " (el código no se puede cambiar). Pulse «Guardar cliente».", "aviso"
    Else
        Aviso ws, "Los campos con * son obligatorios. Para editar: marque X en un cliente y pulse «Editar seleccionado»."
    End If
fin:
    If Err.Number <> 0 Then gErrTxt = Err.Description & " (" & Err.Number & ")" Else gErrTxt = ""
    Congelar False
    If gErrTxt <> "" Then Msg "Error al mostrar Clientes: " & gErrTxt, vbExclamation
End Sub

Private Function ClienteMarcado(ByVal ws As Worksheet) As String
    Dim f As Long, ult As Long, k As String, s As String
    ult = UltimaFila(ws, COL_CLAVE)
    For f = FD_CLI To ult
        k = Txt(ws.Cells(f, COL_CLAVE).Value)
        If Left(k, 2) = "C|" And EstaMarcada(ws.Cells(f, 1).Value) Then AgregarUnico s, Mid(k, 3)
    Next f
    ClienteMarcado = s
End Function

Public Sub EditarCliente()
    Dim ws As Worksheet, cod As String, c As Long
    Set ws = Hoja(H_CLIENTES)
    cod = ClienteMarcado(ws)
    If cod = "" Or InStr(cod, vbLf) > 0 Then
        Msg "Marque con X un solo cliente.", vbExclamation
        Exit Sub
    End If
    CargarMaestras
    c = FilaCliente(cod)
    If c = 0 Then Exit Sub
    Application.EnableEvents = False
    ws.Range("C6").Value = Txt(cArr(c, CL_DEUDOR))
    ws.Range("F6").Value = Txt(cArr(c, CL_NIF))
    ws.Range("I6").Value = Txt(cArr(c, CL_TEL))
    ws.Range("C7").Value = Txt(cArr(c, CL_N1))
    ws.Range("F7").Value = Txt(cArr(c, CL_N2))
    ws.Range("I7").Value = Txt(cArr(c, CL_DENOM))
    ws.Range("C8").Value = Txt(cArr(c, CL_CALLE))
    ws.Range("F8").Value = Txt(cArr(c, CL_POB))
    ws.Range("I8").Value = Txt(cArr(c, CL_DIST))
    ws.Range("C9").Value = Txt(cArr(c, CL_ZTRANSP))
    ws.Range("I9").Value = Txt(cArr(c, CL_DEUDOR))
    Application.EnableEvents = True
    RenderClientes
End Sub

Public Sub LimpiarFormularioCliente()
    Dim ws As Worksheet
    Set ws = Hoja(H_CLIENTES)
    Application.EnableEvents = False
    ws.Range("C6,F6,I6,C7,F7,I7,C8,F8,I8,C9,I9").ClearContents
    Application.EnableEvents = True
    RenderClientes
End Sub

Public Sub GuardarCliente()
    Dim ws As Worksheet, wb As Worksheet, cod As String, editando As String, c As Long, fila As Long
    Set ws = Hoja(H_CLIENTES)
    Set wb = Hoja(H_BD_CLIENTES)
    cod = Txt(ws.Range("C6").Value)
    editando = Txt(ws.Range("I9").Value)
    If editando <> "" Then cod = editando
    If cod = "" Or Txt(ws.Range("C7").Value) = "" Then
        Msg "El código (deudor) y el nombre son obligatorios.", vbExclamation
        Exit Sub
    End If
    CargarMaestras
    c = FilaCliente(cod)
    If editando = "" And c > 0 Then
        Msg "Ya existe un cliente con el código " & cod & ". Para cambiarlo use «Editar seleccionado».", vbExclamation
        Exit Sub
    End If
    If c > 0 Then
        fila = c + 1
    Else
        fila = UltimaFilaTabla(wb, CL_N) + 1
        If fila < 2 Then fila = 2
        wb.Cells(fila, CL_DEUDOR).NumberFormat = "@"
        wb.Cells(fila, CL_DEUDOR).Value = cod
    End If
    wb.Cells(fila, CL_NIF).NumberFormat = "@"
    wb.Cells(fila, CL_NIF).Value = Txt(ws.Range("F6").Value)
    wb.Cells(fila, CL_TEL).NumberFormat = "@"
    wb.Cells(fila, CL_TEL).Value = Txt(ws.Range("I6").Value)
    wb.Cells(fila, CL_N1).Value = Txt(ws.Range("C7").Value)
    wb.Cells(fila, CL_N2).Value = Txt(ws.Range("F7").Value)
    wb.Cells(fila, CL_DENOM).Value = Txt(ws.Range("I7").Value)
    wb.Cells(fila, CL_CALLE).Value = Txt(ws.Range("C8").Value)
    wb.Cells(fila, CL_POB).Value = Txt(ws.Range("F8").Value)
    wb.Cells(fila, CL_DIST).Value = Txt(ws.Range("I8").Value)
    wb.Cells(fila, CL_ZTRANSP).Value = Txt(ws.Range("C9").Value)
    Registrar "Clientes", IIf(c > 0, "Editar", "Agregar"), cod & " · " & Txt(ws.Range("C7").Value)
    LimpiarFormularioCliente
    Aviso ws, "Cliente " & cod & " guardado.", "ok"
End Sub

Public Sub EliminarCliente()
    Dim ws As Worksheet, cods As String, datos As Variant, n As Long, i As Long, marcar() As Boolean, cuantos As Long
    Set ws = Hoja(H_CLIENTES)
    cods = ClienteMarcado(ws)
    If cods = "" Then
        Msg "Marque con X el cliente que quiere eliminar.", vbExclamation
        Exit Sub
    End If
    If Msg("¿Eliminar " & ContarLista(cods) & " cliente(s) de la maestra?" & vbLf & Replace(cods, vbLf, ", "), vbYesNo + vbExclamation) <> vbYes Then Exit Sub
    datos = LeerTabla(Hoja(H_BD_CLIENTES), 2, CL_N, n)
    If n = 0 Then Exit Sub
    ReDim marcar(1 To n)
    For i = 1 To n
        If EnLista(cods, Txt(datos(i, CL_DEUDOR))) Then
            marcar(i) = True
            cuantos = cuantos + 1
        End If
    Next i
    BorrarFilasMarcadas Hoja(H_BD_CLIENTES), 2, CL_N, marcar
    Registrar "Clientes", "Eliminar", Replace(cods, vbLf, ", ")
    RenderClientes
End Sub

Public Sub ExportarClientes()
    Dim ws As Worksheet, ult As Long
    Set ws = Hoja(H_CLIENTES)
    ult = UltimaFila(ws, 2)
    If ult < FD_CLI Then Exit Sub
    ExportarRangoALibro ws.Range(ws.Cells(FD_CLI - 1, 2), ws.Cells(ult, 9)), "Clientes Locales"
End Sub
