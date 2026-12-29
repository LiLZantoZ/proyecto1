Option Explicit
' =============================================================================================
'  modCorteFact — pantallas CORTE y FACTURACIÓN (una fila por línea de producto)
' =============================================================================================

Private Function OrdenLineas() As Variant
    Dim idx() As Long, claves() As String, i As Long
    If nL = 0 Then
        ReDim idx(0 To 0)
        OrdenLineas = idx
        Exit Function
    End If
    ReDim idx(1 To nL)
    ReDim claves(1 To nL)
    For i = 1 To nL
        idx(i) = i
        claves(i) = Rellenar(Num(L(i).ref), 15) & ClaveOrden(L(i).ref) & ClaveOrden(L(i).parte) & ClaveOrden(L(i).mat) & Rellenar(CDbl(i), 7)
    Next i
    OrdenarIndices idx, claves, 1, nL
    OrdenLineas = idx
End Function

' ---------------------------------------------------------------------------------------------
'  CORTE: A Pedido | B Parte | C Fecha Doc. | D Cliente | E Material | F Descripción
'         G Ubicación | H Cantidad | I Cajas | J Peso (kg) | K Valor | L Asesor
' ---------------------------------------------------------------------------------------------
Public Sub RenderCorte()
    Dim ws As Worksheet, filtro As String, idx As Variant, i As Long, k As Long, n As Long, f As Long
    Dim datos() As Variant, peso As Double, sinM As Long, ped As String, alterna As Boolean, ultRef As String
    Dim pedidosVistos As String, nPed As Long
    Set ws = Hoja(H_CORTE)
    Congelar True
    On Error GoTo fin
    CargarModelo
    LimpiarDesde ws, FD_CORTE
    LimpiarPastillas ws
    filtro = Txt(ws.Range("C6").Value)
    idx = OrdenLineas()
    If nL > 0 Then ReDim datos(1 To nL, 1 To 12)
    For i = 1 To nL
        k = idx(i)
        With L(k)
            If filtro = "" Or Contiene(.ref, filtro) Or Contiene(.mat, filtro) Or Contiene(.texto, filtro) Or _
               Contiene(P(.ped).cliente, filtro) Or Contiene(.asesor, filtro) Then
                n = n + 1
                datos(n, 1) = .ref
                datos(n, 2) = .parte
                datos(n, 3) = .fechaDoc
                datos(n, 4) = P(.ped).cliente
                datos(n, 5) = .mat
                datos(n, 6) = .texto
                datos(n, 7) = UbicacionTexto(.mat)
                datos(n, 8) = .cant
                If .sinMaestra Then
                    datos(n, 9) = "Sin maestra"
                    datos(n, 10) = "—"
                    sinM = sinM + 1
                Else
                    datos(n, 9) = .cajas
                    datos(n, 10) = .peso
                End If
                datos(n, 11) = .valor
                datos(n, 12) = .asesor
                peso = peso + .peso
                AgregarUnico pedidosVistos, ClavePed(.ref, .parte)
            End If
        End With
    Next i
    If n > 0 Then
        EscribirBloque ws, FD_CORTE, 1, datos, n, 12
        EstiloDatos ws.Range(ws.Cells(FD_CORTE, 1), ws.Cells(FD_CORTE + n - 1, 12))
        ws.Range(ws.Cells(FD_CORTE, 3), ws.Cells(FD_CORTE + n - 1, 3)).NumberFormat = "dd/mm/yyyy"
        ws.Range(ws.Cells(FD_CORTE, 8), ws.Cells(FD_CORTE + n - 1, 8)).NumberFormat = "#,##0"
        ws.Range(ws.Cells(FD_CORTE, 9), ws.Cells(FD_CORTE + n - 1, 10)).NumberFormat = "#,##0.0"
        ws.Range(ws.Cells(FD_CORTE, 11), ws.Cells(FD_CORTE + n - 1, 11)).NumberFormat = "$ #,##0"
        ' Sombreado alterno por pedido y SKU sin maestra en rojo
        For i = 1 To n
            f = FD_CORTE + i - 1
            If datos(i, 1) & "|" & datos(i, 2) <> ultRef Then
                alterna = Not alterna
                ultRef = datos(i, 1) & "|" & datos(i, 2)
                ws.Cells(f, 1).Font.Bold = True
            End If
            If alterna Then ws.Range(ws.Cells(f, 1), ws.Cells(f, 12)).Interior.Color = ColorHex("F6FBF6")
            If VarType(datos(i, 9)) = vbString Then
                ws.Range(ws.Cells(f, 9), ws.Cells(f, 10)).Interior.Color = ColorHex("FEE2E2")
                ws.Range(ws.Cells(f, 9), ws.Cells(f, 10)).Font.Color = ColorHex("C62828")
            End If
            If datos(i, 7) = "" Then
                ws.Cells(f, 7).Value = "Sin ubicar"
                ws.Cells(f, 7).Font.Color = ColorHex("C62828")
            End If
        Next i
        f = FD_CORTE + n
        ws.Cells(f, 1).Value = "TOTAL"
        ws.Cells(f, 10).Value = peso
        ws.Cells(f, 10).NumberFormat = "#,##0.0"
        EstiloTotal ws.Range(ws.Cells(f, 1), ws.Cells(f, 12))
    Else
        ws.Cells(FD_CORTE, 1).Value = IIf(nL = 0, "El corte está vacío. Anexe pedidos desde la hoja PEDIDOS.", "Ninguna línea coincide con la búsqueda.")
        ws.Cells(FD_CORTE, 1).Font.Italic = True
    End If
    nPed = ContarLista(pedidosVistos)
    Pastilla ws, 1, "Líneas", FmtNum(CDbl(n))
    Pastilla ws, 2, "Pedidos", FmtNum(CDbl(nPed)), "libre"
    Pastilla ws, 3, "Peso", FmtKg(peso), "disponible"
    Pastilla ws, 4, "SKU sin maestra", FmtNum(CDbl(sinM)), IIf(sinM > 0, "defectuoso", "total")
    If sinM > 0 Then
        Aviso ws, "Hay " & sinM & " línea(s) cuyo SKU no está en MAESTRA PRODUCTOS: su peso no se cuenta (peso incompleto).", "aviso"
    Else
        Aviso ws, "Corte del día: estas son las líneas que se van a programar, alistar y despachar.", "info"
    End If
fin:
    If Err.Number <> 0 Then gErrTxt = Err.Description & " (" & Err.Number & ")" Else gErrTxt = ""
    Congelar False
    If gErrTxt <> "" Then Msg "Error al mostrar el Corte: " & gErrTxt, vbExclamation
End Sub

Public Sub ExportarCorte()
    Dim ws As Worksheet, ult As Long
    Set ws = Hoja(H_CORTE)
    ult = UltimaFila(ws, 1)
    If ult < FD_CORTE Then
        Msg "No hay datos para exportar.", vbExclamation
        Exit Sub
    End If
    ExportarRangoALibro ws.Range(ws.Cells(FD_CORTE - 1, 1), ws.Cells(ult, 12)), "Corte " & TIPO_DESPACHO
End Sub

' ---------------------------------------------------------------------------------------------
'  FACTURACIÓN (34 columnas en 4 bloques: Del corte | Calculado | Vehículo | Estibas y ubicación)
' ---------------------------------------------------------------------------------------------
Public Sub RenderFacturacion()
    Dim ws As Worksheet, filtro As String, fPlaca As String, idx As Variant, i As Long, k As Long, n As Long
    Dim datos() As Variant, peso As Double, cajas As Double, venta As Double, sinM As Long, peds As String
    Dim skus As String, u As Long, est As Double, compl As Double, f As Long, pp As Long
    Set ws = Hoja(H_FACTURACION)
    Congelar True
    On Error GoTo fin
    CargarModelo
    ActualizarListas
    LimpiarDesde ws, FD_FACT
    LimpiarPastillas ws
    filtro = Txt(ws.Range("C6").Value)
    fPlaca = NormPlaca(ws.Range("F6").Value)
    If UCase(Txt(ws.Range("F6").Value)) = "(TODAS)" Then fPlaca = ""
    idx = OrdenLineas()
    If nL > 0 Then ReDim datos(1 To nL, 1 To 34)
    For i = 1 To nL
        k = idx(i)
        pp = L(k).ped
        If (filtro = "" Or Contiene(L(k).ref, filtro) Or Contiene(L(k).mat, filtro) Or Contiene(L(k).texto, filtro) Or _
            Contiene(L(k).razon, filtro) Or Contiene(P(pp).cliente, filtro) Or Contiene(L(k).solic, filtro)) And _
           (fPlaca = "" Or P(pp).placa = fPlaca) Then
            n = n + 1
            With L(k)
                datos(n, 1) = .fechaDoc
                datos(n, 2) = .creado
                datos(n, 3) = .ref & IIf(.parte <> "", "-" & .parte, "")
                datos(n, 4) = .solic
                datos(n, 5) = P(pp).nombre1
                datos(n, 6) = .mat
                datos(n, 7) = .texto
                datos(n, 8) = .cant
                datos(n, 9) = .valor
                datos(n, 10) = .asesor
                datos(n, 11) = .lote
                If .sinMaestra Then
                    datos(n, 12) = "": datos(n, 13) = "": datos(n, 14) = "": datos(n, 15) = ""
                    sinM = sinM + 1
                Else
                    datos(n, 12) = .pesoCaja
                    datos(n, 13) = .cajas
                    datos(n, 14) = .cajas
                    datos(n, 15) = .peso
                End If
                datos(n, 16) = P(pp).zona
                datos(n, 17) = P(pp).municipio
                datos(n, 18) = P(pp).barrio
                datos(n, 19) = P(pp).cliente
                datos(n, 20) = P(pp).placa
                If P(pp).consec > 0 Then datos(n, 21) = P(pp).consec
                datos(n, 22) = P(pp).obs
                datos(n, 23) = PasilloDe(.mat)
                datos(n, 24) = VencimientoDe(.mat)
                datos(n, 25) = P(pp).vencimiento
                If .upc > 0 Then datos(n, 26) = .upc
                If Not .sinMaestra Then datos(n, 27) = .cajas
                If .cpe > 0 Then
                    datos(n, 28) = .cpe
                    datos(n, 29) = .cajas / .cpe
                    est = Int(.cajas / .cpe + 0.0000001)
                    compl = est * .cpe
                    datos(n, 30) = compl
                    datos(n, 31) = .cajas - compl
                    datos(n, 32) = est
                Else
                    datos(n, 29) = .cajas
                    datos(n, 31) = .cajas
                End If
                datos(n, 33) = UbicacionTexto(.mat)
                datos(n, 34) = PosicionTexto(.mat)
                peso = peso + .peso
                cajas = cajas + .cajas
                venta = venta + .valor
                AgregarUnico peds, ClavePed(.ref, .parte)
                AgregarUnico skus, Clave(.mat)
            End With
        End If
    Next i
    If n > 0 Then
        EscribirBloque ws, FD_FACT, 1, datos, n, 34
        EstiloDatos ws.Range(ws.Cells(FD_FACT, 1), ws.Cells(FD_FACT + n - 1, 34))
        ws.Range(ws.Cells(FD_FACT, 1), ws.Cells(FD_FACT + n - 1, 2)).NumberFormat = "dd/mm/yyyy"
        ws.Range(ws.Cells(FD_FACT, 24), ws.Cells(FD_FACT + n - 1, 24)).NumberFormat = "dd/mm/yyyy"
        ws.Range(ws.Cells(FD_FACT, 8), ws.Cells(FD_FACT + n - 1, 8)).NumberFormat = "#,##0"
        ws.Range(ws.Cells(FD_FACT, 9), ws.Cells(FD_FACT + n - 1, 9)).NumberFormat = "$ #,##0"
        ws.Range(ws.Cells(FD_FACT, 12), ws.Cells(FD_FACT + n - 1, 15)).NumberFormat = "#,##0.00"
        ws.Range(ws.Cells(FD_FACT, 26), ws.Cells(FD_FACT + n - 1, 32)).NumberFormat = "#,##0.##"
        ws.Range(ws.Cells(FD_FACT, 29), ws.Cells(FD_FACT + n - 1, 29)).NumberFormat = "0.0000"
        ' Columnas calculadas con fondo verde claro, como en la aplicación
        ws.Range(ws.Cells(FD_FACT, 12), ws.Cells(FD_FACT + n - 1, 19)).Interior.Color = ColorHex("F6FBF6")
        ws.Range(ws.Cells(FD_FACT, 20), ws.Cells(FD_FACT + n - 1, 22)).Interior.Color = ColorHex("EEF4FB")
        For i = 1 To n
            If VarType(datos(i, 12)) = vbString Then
                f = FD_FACT + i - 1
                ws.Range(ws.Cells(f, 12), ws.Cells(f, 15)).Interior.Color = ColorHex("FEE2E2")
                ws.Cells(f, 13).Value = "Sin maestra"
                ws.Cells(f, 13).Font.Color = ColorHex("C62828")
            End If
        Next i
        f = FD_FACT + n
        ws.Cells(f, 1).Value = "TOTAL"
        ws.Cells(f, 9).Value = venta
        ws.Cells(f, 9).NumberFormat = "$ #,##0"
        ws.Cells(f, 14).Value = cajas
        ws.Cells(f, 15).Value = peso
        ws.Range(ws.Cells(f, 14), ws.Cells(f, 15)).NumberFormat = "#,##0.0"
        EstiloTotal ws.Range(ws.Cells(f, 1), ws.Cells(f, 34))
    Else
        ws.Cells(FD_FACT, 1).Value = IIf(nL = 0, "El corte está vacío.", "Ninguna línea coincide con el filtro.")
        ws.Cells(FD_FACT, 1).Font.Italic = True
    End If
    Pastilla ws, 1, "Líneas", FmtNum(CDbl(n))
    Pastilla ws, 2, "Pedidos", FmtNum(CDbl(ContarLista(peds))), "libre"
    Pastilla ws, 3, "SKU", FmtNum(CDbl(ContarLista(skus))), "total"
    Pastilla ws, 4, "Cajas", FmtNum(cajas, 1), "disponible"
    Pastilla ws, 5, "Peso", FmtKg(peso), "disponible"
    Pastilla ws, 6, "Venta", FmtPesos(venta), "libre"
    Pastilla ws, 7, "Sin maestra", FmtNum(CDbl(sinM)), IIf(sinM > 0, "defectuoso", "total")
fin:
    If Err.Number <> 0 Then gErrTxt = Err.Description & " (" & Err.Number & ")" Else gErrTxt = ""
    Congelar False
    If gErrTxt <> "" Then Msg "Error al mostrar Facturación: " & gErrTxt, vbExclamation
End Sub

Public Sub ExportarFacturacion()
    Dim ws As Worksheet, ult As Long
    Set ws = Hoja(H_FACTURACION)
    ult = UltimaFila(ws, 1)
    If ult < FD_FACT Then
        Msg "No hay datos para exportar.", vbExclamation
        Exit Sub
    End If
    ExportarRangoALibro ws.Range(ws.Cells(FD_FACT - 2, 1), ws.Cells(ult, 34)), "Facturacion " & TIPO_DESPACHO
End Sub
