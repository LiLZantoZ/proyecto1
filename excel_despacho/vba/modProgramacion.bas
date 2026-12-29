Option Explicit
' =============================================================================================
'  modProgramacion — pantalla PROGRAMACIÓN
'   Panel "Modificar medio de transporte" (filas 6-10) + "Armando una ruta" (fila 11)
'   Datos desde la fila 15:
'    A Sel | B N.º ruta | C Pedido | D Parte | E Cliente | F Zona | G Municipio/Barrio | H Peso
'    I Cajas | J Valor | K Tipo vehículo | L Placa / N.º vehículo | M Consecutivo
'    Nacionales: N Zona destino | O Día proyectado | P Cita | Q Observación
'    Locales:    N Observación
'   Columna Z: "G|ref|parte" (pedido) o "V|placa" (encabezado de vehículo)
' =============================================================================================

Public Const PG_TIPO As String = "D7"
Public Const PG_PLACA As String = "G7"
Public Const PG_CANT As String = "J7"
Public Const PG_CONSEC As String = "D8"
Public Const PG_OBS As String = "G8"
Public Const PG_ZONA As String = "D9"
Public Const PG_DIA As String = "G9"
Public Const PG_CITA As String = "J9"
Public Const PG_AVISO As String = "C10"

Public Function ColsProg() As Long
    If EsNacionales() Then ColsProg = 17 Else ColsProg = 14
End Function

Public Sub RenderProgramacion()
    Dim ws As Worksheet, i As Long, idx() As Long, claves() As String, f As Long, nc As Long
    Dim nPend As Long, nProg As Long, pesoTot As Double, placas As String, arr() As String, j As Long
    Dim pesoV As Double, utilV As Double, cantV As Long, nPedV As Long, ini As Long
    Set ws = Hoja(H_PROGRAMACION)
    Congelar True
    On Error GoTo fin
    CargarModelo
    ActualizarListas
    LimpiarDesde ws, FD_PROG
    LimpiarPastillas ws
    nc = ColsProg()
    If nP > 0 Then
        ReDim idx(1 To nP)
        ReDim claves(1 To nP)
        For i = 1 To nP
            idx(i) = i
            If P(i).placa <> "" Then
                claves(i) = "2" & ClaveOrden(P(i).placa) & Rellenar(CDbl(P(i).consec), 6) & ClaveOrdenPedido(i)
            Else
                claves(i) = "1" & ClaveOrdenPedido(i)
            End If
            pesoTot = pesoTot + P(i).peso
        Next i
        OrdenarIndices idx, claves, 1, nP
    End If

    f = FD_PROG
    ws.Cells(f, 3).Value = "PENDIENTES DE PROGRAMAR"
    EstiloBanda ws.Range(ws.Cells(f, 1), ws.Cells(f, nc)), "FDEBC8", "8A5A00"
    f = f + 1
    For i = 1 To nP
        If P(idx(i)).placa = "" Then
            PintarFilaProg ws, f, idx(i)
            f = f + 1
            nPend = nPend + 1
        End If
    Next i
    If nPend = 0 Then
        ws.Cells(f, 3).Value = "Todos los pedidos del corte tienen vehículo."
        ws.Cells(f, 3).Font.Italic = True
        f = f + 1
    End If
    f = f + 1
    ws.Cells(f, 3).Value = "YA PROGRAMADOS"
    EstiloBanda ws.Range(ws.Cells(f, 1), ws.Cells(f, nc)), "C5E0B4", "1B5E20"
    f = f + 1
    placas = ""
    For i = 1 To nP
        If P(idx(i)).placa <> "" Then AgregarUnico placas, P(idx(i)).placa
    Next i
    If placas <> "" Then
        arr = Split(placas, vbLf)
        For j = 0 To UBound(arr)
            ' Encabezado del vehículo
            pesoV = 0: nPedV = 0: utilV = 0: cantV = 1
            For i = 1 To nP
                If P(i).placa = arr(j) Then
                    pesoV = pesoV + P(i).peso
                    nPedV = nPedV + 1
                    If utilV = 0 Then utilV = UtilDePedido(i)
                    If P(i).cantVeh > cantV Then cantV = P(i).cantVeh
                End If
            Next i
            ws.Cells(f, 2).Value = ChrW(9654)
            ws.Cells(f, 3).Value = "VEHÍCULO " & EtiquetaPlaca(arr(j)) & "   ·   " & nPedV & " pedido(s)   ·   " & FmtKg(pesoV) & _
                                   IIf(utilV > 0, " de " & FmtKg(utilV * cantV) & " útiles" & IIf(cantV > 1, " (" & cantV & " vehículos)", ""), "")
            ws.Cells(f, COL_CLAVE).Value = "V|" & arr(j)
            With ws.Range(ws.Cells(f, 1), ws.Cells(f, nc))
                .Interior.Color = ColorHex("E8F5E9")
                .Font.Bold = True
                .Font.Color = ColorHex("1B5E20")
            End With
            If utilV > 0 And pesoV > utilV * cantV Then
                ws.Cells(f, 3).Font.Color = ColorHex("C62828")
                ws.Cells(f, 3).Value = ws.Cells(f, 3).Value & "   ·   ¡SOBRECUPO!"
            End If
            f = f + 1
            ini = f
            For i = 1 To nP
                If P(idx(i)).placa = arr(j) Then
                    PintarFilaProg ws, f, idx(i)
                    f = f + 1
                    nProg = nProg + 1
                End If
            Next i
        Next j
    Else
        ws.Cells(f, 3).Value = "Todavía no hay pedidos con vehículo."
        ws.Cells(f, 3).Font.Italic = True
    End If
    Pastilla ws, 1, "Pedidos", FmtNum(CDbl(nP))
    Pastilla ws, 2, "Sin programar", FmtNum(CDbl(nPend)), IIf(nPend > 0, "aviso", "total")
    Pastilla ws, 3, "Programados", FmtNum(CDbl(nProg)), "disponible"
    Pastilla ws, 4, "Vehículos", FmtNum(CDbl(ContarLista(placas))), "libre"
    Pastilla ws, 5, "Peso", FmtKg(pesoTot), "total"
    ActualizarAvisoCapacidad
fin:
    If Err.Number <> 0 Then gErrTxt = Err.Description & " (" & Err.Number & ")" Else gErrTxt = ""
    Congelar False
    If gErrTxt <> "" Then Msg "Error al mostrar Programación: " & gErrTxt, vbExclamation
End Sub

Private Sub PintarFilaProg(ByVal ws As Worksheet, ByVal f As Long, ByVal i As Long)
    Dim nc As Long, v() As Variant
    nc = ColsProg()
    ReDim v(1 To 1, 1 To nc)
    v(1, 3) = P(i).ref
    v(1, 4) = P(i).parte
    v(1, 5) = P(i).cliente
    v(1, 6) = P(i).zona
    If EsNacionales() Then v(1, 7) = P(i).municipio Else v(1, 7) = P(i).barrio
    v(1, 8) = P(i).peso
    v(1, 9) = P(i).cajas
    v(1, 10) = P(i).valor
    v(1, 11) = P(i).tipoV
    v(1, 12) = P(i).placa
    If P(i).consec > 0 Then v(1, 13) = P(i).consec
    If EsNacionales() Then
        v(1, 14) = P(i).zonaDest
        v(1, 15) = P(i).dia
        v(1, 16) = P(i).cita
        v(1, 17) = P(i).obs
    Else
        v(1, 14) = P(i).obs
    End If
    ws.Range(ws.Cells(f, 1), ws.Cells(f, nc)).Value = v
    ws.Cells(f, COL_CLAVE).Value = "G|" & P(i).ref & "|" & P(i).parte
    EstiloDatos ws.Range(ws.Cells(f, 1), ws.Cells(f, nc))
    ws.Cells(f, 8).NumberFormat = "#,##0.0"
    ws.Cells(f, 9).NumberFormat = "#,##0.0"
    ws.Cells(f, 10).NumberFormat = "$ #,##0"
    ws.Cells(f, 1).HorizontalAlignment = XL_CENTER
    ws.Cells(f, 2).HorizontalAlignment = XL_CENTER
    ws.Cells(f, 2).Interior.Color = ColorHex("FFFDE7")
    ws.Cells(f, 3).Font.Bold = True
    If P(i).placa = "" Then ws.Range(ws.Cells(f, 3), ws.Cells(f, nc)).Interior.Color = ColorHex("EAF6EC")
    If P(i).sinMaestra > 0 Then
        ws.Cells(f, 8).NumberFormat = "#,##0.0"" +"""
        ws.Cells(f, 8).Font.Color = ColorHex("C62828")
    End If
    If P(i).parte <> "" Then
        ws.Cells(f, 4).Interior.Color = ColorHex("FCE7F3")
        ws.Cells(f, 4).Font.Color = ColorHex("BE185D")
        ws.Cells(f, 4).Font.Bold = True
        ws.Cells(f, 4).HorizontalAlignment = XL_CENTER
    End If
End Sub

' Claves "ref|parte" de los pedidos marcados con X
Public Function PedidosMarcadosProg() As String
    Dim ws As Worksheet, f As Long, ult As Long, k As String, s As String
    Set ws = Hoja(H_PROGRAMACION)
    ult = UltimaFila(ws, COL_CLAVE)
    For f = FD_PROG To ult
        k = Txt(ws.Cells(f, COL_CLAVE).Value)
        If Left(k, 2) = "G|" And EstaMarcada(ws.Cells(f, 1).Value) Then AgregarUnico s, Mid(k, 3)
    Next f
    PedidosMarcadosProg = s
End Function

Private Function IndicePedido(ByVal k As String) As Long
    Dim p2() As String
    p2 = Split(k & "|", "|")
    IndicePedido = CGet(colPed, ClavePed(p2(0), p2(1)))
End Function

' Carga útil que ofrece el vehículo escrito en el panel (0 = no se reconoce)
Private Function UtilPanel(ByVal ws As Worksheet, ByRef descripcion As String) As Double
    Dim v As Long, tipo As String, placa As String
    tipo = Txt(ws.Range(PG_TIPO).Value)
    placa = NormPlaca(ws.Range(PG_PLACA).Value)
    If Not EsNacionales() And placa <> "" Then v = VehiculoPorPlaca(placa)
    If v = 0 And tipo <> "" Then v = VehiculoPorTipo(tipo)
    If v > 0 Then
        UtilPanel = V_util(v)
        descripcion = V_tipo(v) & " (capacidad " & FmtKg(V_cap(v)) & " - margen " & FmtKg(MargenTipo(V_tipo(v))) & ")"
    End If
End Function

Public Sub ActualizarAvisoCapacidad()
    Dim ws As Worksheet, marcados As String, arr() As String, i As Long, ip As Long, peso As Double
    Dim util As Double, desc As String, cabe As Boolean, cant As Long, txt_ As String, n As Long
    Set ws = Hoja(H_PROGRAMACION)
    If colPed Is Nothing Then CargarModelo
    marcados = PedidosMarcadosProg()
    If marcados <> "" Then
        arr = Split(marcados, vbLf)
        For i = 0 To UBound(arr)
            ip = IndicePedido(arr(i))
            If ip > 0 Then
                peso = peso + P(ip).peso
                n = n + 1
            End If
        Next i
    End If
    cant = CLng(Num(ws.Range(PG_CANT).Value))
    If cant < 1 Then cant = 1
    util = UtilPanel(ws, desc)
    If n = 0 Then
        txt_ = "Marque con X (doble clic en la columna A) los pedidos a los que les va a asignar vehículo."
        ws.Range(PG_AVISO).Font.Color = ColorHex("1565C0")
    Else
        txt_ = n & " pedido(s) marcados · " & FmtKg(peso) & ".  " & AvisoCapacidad(peso, util, cant, cabe)
        If util = 0 Then txt_ = txt_ & "  " & TextoRecomendacion(peso)
        If cabe Then
            ws.Range(PG_AVISO).Font.Color = ColorHex("1B5E20")
        Else
            ws.Range(PG_AVISO).Font.Color = ColorHex("C62828")
        End If
    End If
    ws.Range(PG_AVISO).Value = txt_
    ws.Range(PG_AVISO).Font.Bold = True
End Sub

' ---------------------------------------------------------------------------------------------
'  Guardar medio de transporte en los pedidos marcados
' ---------------------------------------------------------------------------------------------
Public Sub GuardarTransporte()
    Dim ws As Worksheet, marcados As String, arr() As String, i As Long, ip As Long, tipo As String
    Dim placa As String, cant As Long, consec As String, obs As String, zona As String, dia As String, cita As String
    Dim v As Long, peso As Double, util As Double, cabe As Boolean, desc As String, j As Long, txtAviso As String
    Dim consecFila As String
    Set ws = Hoja(H_PROGRAMACION)
    CargarModelo
    marcados = PedidosMarcadosProg()
    If marcados = "" Then
        Msg "Marque con X (columna A) los pedidos a los que les va a asignar vehículo.", vbExclamation
        Exit Sub
    End If
    tipo = Txt(ws.Range(PG_TIPO).Value)
    placa = NormPlaca(ws.Range(PG_PLACA).Value)
    cant = CLng(Num(ws.Range(PG_CANT).Value))
    If cant < 1 Then cant = 1
    If cant > 20 Then
        Msg "La cantidad de vehículos va de 1 a 20.", vbExclamation
        Exit Sub
    End If
    consec = Txt(ws.Range(PG_CONSEC).Value)
    obs = Txt(ws.Range(PG_OBS).Value)
    If EsNacionales() Then
        zona = Txt(ws.Range(PG_ZONA).Value)
        dia = Txt(ws.Range(PG_DIA).Value)
        cita = Txt(ws.Range(PG_CITA).Value)
        If tipo = "" Then
            Msg "Elija el tipo de vehículo.", vbExclamation
            Exit Sub
        End If
        If placa = "" Then
            Msg "Escriba el número del vehículo (en Nacionales la flota no tiene placa fija: se numera a mano).", vbExclamation
            Exit Sub
        End If
        v = VehiculoPorTipo(tipo)
        If v = 0 Then
            If Msg("El tipo «" & tipo & "» no está en la hoja VEHÍCULOS, así que no se puede revisar la capacidad." & vbLf & _
                   "¿Guardar de todas formas?", vbYesNo + vbQuestion) <> vbYes Then Exit Sub
        End If
    Else
        If placa = "" Then
            Msg "Elija la placa del vehículo.", vbExclamation
            Exit Sub
        End If
        v = VehiculoPorPlaca(placa)
        If v = 0 Then
            Msg "La placa " & placa & " no está en la hoja VEHÍCULOS. Agréguela allí primero.", vbExclamation
            Exit Sub
        End If
        If Not V_activo(v) Then
            If Msg("El vehículo " & placa & " está marcado como Inactivo. ¿Usarlo de todas formas?", vbYesNo + vbQuestion) <> vbYes Then Exit Sub
        End If
        If tipo = "" Then tipo = V_tipo(v)
    End If
    If consec <> "" And Not IsNumeric(consec) Then
        Msg "El consecutivo tiene que ser un número.", vbExclamation
        Exit Sub
    End If

    arr = Split(marcados, vbLf)
    ' Peso que llevaría el vehículo: lo marcado + lo que ya tiene asignado
    For i = 0 To UBound(arr)
        ip = IndicePedido(arr(i))
        If ip > 0 Then peso = peso + P(ip).peso
    Next i
    For j = 1 To nP
        If P(j).placa = placa And InStr(1, vbLf & marcados & vbLf, vbLf & P(j).ref & "|" & P(j).parte & vbLf, vbTextCompare) = 0 Then
            peso = peso + P(j).peso
        End If
    Next j
    If v > 0 Then
        util = V_util(v)
        txtAviso = AvisoCapacidad(peso, util, cant, cabe)
        If Not cabe Then
            If Msg(txtAviso & vbLf & vbLf & "¿Guardar de todas formas?", vbYesNo + vbExclamation, "Capacidad") <> vbYes Then Exit Sub
        End If
    End If

    For i = 0 To UBound(arr)
        ip = IndicePedido(arr(i))
        If ip > 0 Then
            consecFila = ""
            If consec <> "" Then consecFila = CStr(CLng(consec) + i)
            GuardarFilaProg P(ip).ref, P(ip).parte, tipo, placa, cant, consecFila, obs, zona, dia, cita, False
        End If
    Next i
    Registrar "Programación", "Medio de transporte", (UBound(arr) + 1) & " pedido(s) -> " & tipo & " " & placa & " x" & cant
    ws.Range(PG_CONSEC).Value = ""
    ws.Range(PG_OBS).Value = ""
    RenderProgramacion
    Aviso ws, "Vehículo guardado en " & (UBound(arr) + 1) & " pedido(s).", "ok"
End Sub

' Inserta o actualiza la fila de BD PROGRAMACIÓN. Los campos opcionales vacíos no borran lo que había.
Public Sub GuardarFilaProg(ByVal ref As String, ByVal parte As String, ByVal tipo As String, ByVal placa As String, _
                           ByVal cant As Long, ByVal consec As String, ByVal obs As String, ByVal zona As String, _
                           ByVal dia As String, ByVal cita As String, ByVal soloSiVacio As Boolean)
    Dim wp As Worksheet, ult As Long, f As Long, encontrada As Long
    Set wp = Hoja(H_BD_PROG)
    ult = UltimaFilaTabla(wp, PR_N)
    For f = 2 To ult
        If Clave(wp.Cells(f, PR_REF).Value) = Clave(ref) And UCase(Txt(wp.Cells(f, PR_PARTE).Value)) = UCase(parte) Then
            encontrada = f
            Exit For
        End If
    Next f
    If encontrada = 0 Then
        encontrada = ult + 1
        If encontrada < 2 Then encontrada = 2
        wp.Cells(encontrada, PR_REF).NumberFormat = "@"
        wp.Cells(encontrada, PR_REF).Value = ref
        wp.Cells(encontrada, PR_PARTE).Value = parte
    End If
    If tipo <> "" Then wp.Cells(encontrada, PR_TIPO).Value = tipo
    wp.Cells(encontrada, PR_PLACA).NumberFormat = "@"
    wp.Cells(encontrada, PR_PLACA).Value = placa
    If cant > 0 Then wp.Cells(encontrada, PR_CANT).Value = cant
    If consec <> "" Then wp.Cells(encontrada, PR_CONSEC).Value = CLng(consec)
    If zona <> "" Then wp.Cells(encontrada, PR_ZONA).Value = zona
    If dia <> "" Then
        wp.Cells(encontrada, PR_DIA).NumberFormat = "@"
        wp.Cells(encontrada, PR_DIA).Value = dia
    End If
    If cita <> "" Then wp.Cells(encontrada, PR_CITA).Value = cita
    If obs <> "" Then wp.Cells(encontrada, PR_OBS).Value = obs
    wp.Cells(encontrada, PR_FECHA).Value = Now
    wp.Cells(encontrada, PR_FECHA).NumberFormat = "dd/mm/yyyy hh:mm"
End Sub

Public Sub QuitarVehiculo()
    Dim marcados As String, wp As Worksheet, n As Long, i As Long, marcar() As Boolean, datos As Variant, cuantos As Long
    marcados = PedidosMarcadosProg()
    If marcados = "" Then
        Msg "Marque con X los pedidos a los que les quiere quitar el vehículo.", vbExclamation
        Exit Sub
    End If
    If Msg("¿Quitar el vehículo, consecutivo y datos de programación de " & ContarLista(marcados) & " pedido(s)?", vbYesNo + vbQuestion) <> vbYes Then Exit Sub
    Set wp = Hoja(H_BD_PROG)
    datos = LeerTabla(wp, 2, PR_N, n)
    If n = 0 Then Exit Sub
    ReDim marcar(1 To n)
    For i = 1 To n
        If InStr(1, vbLf & marcados & vbLf, vbLf & Txt(datos(i, PR_REF)) & "|" & UCase(Txt(datos(i, PR_PARTE))) & vbLf, vbTextCompare) > 0 Then
            marcar(i) = True
            cuantos = cuantos + 1
        End If
    Next i
    BorrarFilasMarcadas wp, 2, PR_N, marcar
    Registrar "Programación", "Quitar vehículo", cuantos & " pedido(s): " & Replace(marcados, vbLf, ", ")
    RenderProgramacion
End Sub

' ---------------------------------------------------------------------------------------------
'  Armando una ruta: N.º en la columna B = orden de entrega -> consecutivo 1..N y vehículo del panel
' ---------------------------------------------------------------------------------------------
Public Sub AplicarRuta()
    Dim ws As Worksheet, f As Long, ult As Long, k As String, n As Long, keys() As String, orden() As String
    Dim idx() As Long, i As Long, tipo As String, placa As String, cant As Long, zona As String, dia As String
    Dim cita As String, yaNum As Long, maxC As Long, ip As Long, baseNum As Long, resp As Long, v As Long, j As Long
    Dim peso As Double, cabe As Boolean, listaRuta As String
    Set ws = Hoja(H_PROGRAMACION)
    CargarModelo
    ult = UltimaFila(ws, COL_CLAVE)
    ReDim keys(1 To ult + 1)
    ReDim orden(1 To ult + 1)
    For f = FD_PROG To ult
        k = Txt(ws.Cells(f, COL_CLAVE).Value)
        If Left(k, 2) = "G|" And Txt(ws.Cells(f, 2).Value) <> "" Then
            If Not IsNumeric(ws.Cells(f, 2).Value) Then
                Msg "En la columna N.º solo van números (fila " & f & ").", vbExclamation
                Exit Sub
            End If
            n = n + 1
            keys(n) = Mid(k, 3)
            orden(n) = Rellenar(Num(ws.Cells(f, 2).Value) * 1000, 12) & Rellenar(CDbl(f), 6)
        End If
    Next f
    If n = 0 Then
        Msg "Escriba 1, 2, 3… en la columna N.º (B) en el orden en que se entregan los pedidos, y vuelva a pulsar «Aplicar ruta».", vbInformation
        Exit Sub
    End If
    tipo = Txt(ws.Range(PG_TIPO).Value)
    placa = NormPlaca(ws.Range(PG_PLACA).Value)
    cant = CLng(Num(ws.Range(PG_CANT).Value))
    If cant < 1 Then cant = 1
    If EsNacionales() Then
        zona = Txt(ws.Range(PG_ZONA).Value)
        dia = Txt(ws.Range(PG_DIA).Value)
        cita = Txt(ws.Range(PG_CITA).Value)
        If tipo = "" Or placa = "" Then
            Msg "Para armar la ruta elija en el panel el tipo de vehículo y escriba su número.", vbExclamation
            Exit Sub
        End If
        v = VehiculoPorTipo(tipo)
    Else
        If placa = "" Then
            Msg "Para armar la ruta elija la placa en el panel.", vbExclamation
            Exit Sub
        End If
        v = VehiculoPorPlaca(placa)
        If v = 0 Then
            Msg "La placa " & placa & " no está en la hoja VEHÍCULOS.", vbExclamation
            Exit Sub
        End If
        If tipo = "" Then tipo = V_tipo(v)
    End If
    ReDim idx(1 To n)
    For i = 1 To n
        idx(i) = i
    Next i
    OrdenarIndices idx, orden, 1, n
    For i = 1 To n
        AgregarUnico listaRuta, keys(i)
        ip = IndicePedido(keys(i))
        If ip > 0 Then peso = peso + P(ip).peso
    Next i
    ' ¿El vehículo ya tiene pedidos numerados que no están en esta ruta?
    For j = 1 To nP
        If P(j).placa = placa And P(j).consec > 0 Then
            If InStr(1, vbLf & listaRuta & vbLf, vbLf & P(j).ref & "|" & P(j).parte & vbLf, vbTextCompare) = 0 Then
                yaNum = yaNum + 1
                If P(j).consec > maxC Then maxC = P(j).consec
                peso = peso + P(j).peso
            End If
        End If
    Next j
    baseNum = 0
    If yaNum > 0 Then
        resp = Msg("El vehículo " & placa & " ya tiene " & yaNum & " pedido(s) numerados (hasta el " & maxC & ")." & vbLf & vbLf & _
                   "Sí = seguir la numeración (" & maxC + 1 & ", " & maxC + 2 & "…)" & vbLf & _
                   "No = numerar esta ruta desde 1" & vbLf & "Cancelar = no hacer nada", vbYesNoCancel + vbQuestion, "Armando una ruta")
        If resp = vbCancel Then Exit Sub
        If resp = vbYes Then baseNum = maxC
    End If
    If v > 0 Then
        If Not (peso <= V_util(v) * cant) Then
            If Msg(AvisoCapacidad(peso, V_util(v), cant, cabe) & vbLf & vbLf & "¿Aplicar la ruta de todas formas?", vbYesNo + vbExclamation) <> vbYes Then Exit Sub
        End If
    End If
    Congelar True
    For i = 1 To n
        ip = IndicePedido(keys(idx(i)))
        If ip > 0 Then GuardarFilaProg P(ip).ref, P(ip).parte, tipo, placa, cant, CStr(baseNum + i), "", zona, dia, cita, False
    Next i
    Congelar False
    Registrar "Programación", "Aplicar ruta", n & " pedido(s) en " & tipo & " " & placa
    RenderProgramacion
    Aviso ws, "Ruta aplicada: " & n & " pedido(s) en " & placa & ", consecutivos " & (baseNum + 1) & " a " & (baseNum + n) & ".", "ok"
End Sub

Public Sub LimpiarRuta()
    Dim ws As Worksheet, ult As Long
    Set ws = Hoja(H_PROGRAMACION)
    ult = UltimaFila(ws, COL_CLAVE)
    If ult >= FD_PROG Then ws.Range(ws.Cells(FD_PROG, 2), ws.Cells(ult, 2)).ClearContents
End Sub

Public Sub ProgSeleccionarTodo()
    MarcarTodo Hoja(H_PROGRAMACION), FD_PROG, "G|", True
    ActualizarAvisoCapacidad
End Sub

Public Sub ProgQuitarSeleccion()
    MarcarTodo Hoja(H_PROGRAMACION), FD_PROG, "", False
    ActualizarAvisoCapacidad
End Sub

' Doble clic en el encabezado de un vehículo: marca todos sus pedidos
Public Sub MarcarPedidosDeVehiculo(ByVal ws As Worksheet, ByVal fila As Long)
    Dim f As Long, k As String
    Application.EnableEvents = False
    For f = fila + 1 To UltimaFila(ws, COL_CLAVE)
        k = Txt(ws.Cells(f, COL_CLAVE).Value)
        If Left(k, 2) <> "G|" Then Exit For
        ws.Cells(f, 1).Value = "X"
        ws.Cells(f, 1).HorizontalAlignment = XL_CENTER
        ws.Cells(f, 1).Font.Bold = True
        ws.Cells(f, 1).Font.Color = ColorHex("2E7D32")
    Next f
    Application.EnableEvents = True
End Sub

' Al marcar un solo pedido, el panel se llena con su vehículo actual (como al abrir el modal)
Public Sub CargarPanelDesdePedido()
    Dim ws As Worksheet, marcados As String, ip As Long
    Set ws = Hoja(H_PROGRAMACION)
    marcados = PedidosMarcadosProg()
    If marcados = "" Or InStr(marcados, vbLf) > 0 Then Exit Sub
    If colPed Is Nothing Then CargarModelo
    ip = IndicePedido(marcados)
    If ip = 0 Then Exit Sub
    If P(ip).placa = "" Then Exit Sub
    Application.EnableEvents = False
    ws.Range(PG_TIPO).Value = P(ip).tipoV
    ws.Range(PG_PLACA).Value = P(ip).placa
    ws.Range(PG_CANT).Value = IIf(P(ip).cantVeh > 0, P(ip).cantVeh, 1)
    If P(ip).consec > 0 Then ws.Range(PG_CONSEC).Value = P(ip).consec Else ws.Range(PG_CONSEC).Value = ""
    ws.Range(PG_OBS).Value = P(ip).obs
    If EsNacionales() Then
        ws.Range(PG_ZONA).Value = P(ip).zonaDest
        ws.Range(PG_DIA).Value = P(ip).dia
        ws.Range(PG_CITA).Value = P(ip).cita
    End If
    Application.EnableEvents = True
End Sub

Public Sub LimpiarPanelTransporte()
    Dim ws As Worksheet
    Set ws = Hoja(H_PROGRAMACION)
    Application.EnableEvents = False
    ws.Range(PG_TIPO).Value = ""
    ws.Range(PG_PLACA).Value = ""
    ws.Range(PG_CANT).Value = 1
    ws.Range(PG_CONSEC).Value = ""
    ws.Range(PG_OBS).Value = ""
    If EsNacionales() Then
        ws.Range(PG_ZONA).Value = ""
        ws.Range(PG_DIA).Value = ""
        ws.Range(PG_CITA).Value = ""
    End If
    Application.EnableEvents = True
    ActualizarAvisoCapacidad
End Sub

' ---------------------------------------------------------------------------------------------
'  Dividir un pedido que no entra: reparte sus líneas en envíos A, B, C… (first-fit decreciente;
'  si una línea sola no entra, se parte por cajas enteras)
' ---------------------------------------------------------------------------------------------
Public Sub DividirPedido()
    Dim ws As Worksheet, marcados As String, ip As Long, util As Double, desc As String, i As Long, j As Long
    Dim li() As Long, nLi As Long, claves() As String, ord() As Long, e As Long, nEnv As Long
    Dim resto() As Double, pzLin() As Long, pzCant() As Double, pzEnv() As Long, nPz As Long
    Dim k As Long, unidRest As Double, nCaj As Double, unid As Double, wc As Worksheet, marcar() As Boolean
    Dim filaVals() As Variant, c As Long, f As Long, resumen As String, pesoEnv() As Double, nCorte As Long
    Dim datos As Variant, pesoU As Double
    Set ws = Hoja(H_PROGRAMACION)
    CargarModelo
    marcados = PedidosMarcadosProg()
    If marcados = "" Or InStr(marcados, vbLf) > 0 Then
        Msg "Marque con X un solo pedido para dividirlo.", vbExclamation
        Exit Sub
    End If
    ip = IndicePedido(marcados)
    If ip = 0 Then Exit Sub
    If P(ip).parte <> "" Then
        Msg "El pedido " & P(ip).ref & " ya está dividido (esta es la parte " & P(ip).parte & ").", vbExclamation
        Exit Sub
    End If
    util = UtilPanel(ws, desc)
    If util = 0 Then util = UtilDePedido(ip)
    If util <= 0 Then
        Msg "Elija en el panel el tipo de vehículo (o la placa) con el que se va a despachar, para saber cuánto cabe.", vbExclamation
        Exit Sub
    End If
    If P(ip).peso <= util Then
        Msg "El pedido " & P(ip).ref & " (" & FmtKg(P(ip).peso) & ") cabe en un solo vehículo de " & FmtKg(util) & " útiles. No hace falta dividirlo.", vbInformation
        Exit Sub
    End If
    ' Líneas del pedido, de mayor a menor peso
    ReDim li(1 To nL)
    ReDim claves(1 To nL)
    For i = 1 To nL
        If L(i).ped = ip Then
            nLi = nLi + 1
            li(nLi) = i
        End If
    Next i
    ReDim ord(1 To nLi)
    For i = 1 To nLi
        ord(i) = i
        claves(i) = Rellenar(1E+11 - L(li(i)).peso * 1000, 14) & Rellenar(CDbl(i), 5)
    Next i
    OrdenarIndices ord, claves, 1, nLi
    ReDim resto(1 To nLi * 50 + 10)
    ReDim pesoEnv(1 To nLi * 50 + 10)
    ReDim pzLin(1 To nLi * 50 + 10)
    ReDim pzCant(1 To nLi * 50 + 10)
    ReDim pzEnv(1 To nLi * 50 + 10)
    For i = 1 To nLi
        k = li(ord(i))
        With L(k)
            If .peso <= 0 Then
                If nEnv = 0 Then nEnv = 1: resto(1) = util
                nPz = nPz + 1: pzLin(nPz) = k: pzCant(nPz) = .cant: pzEnv(nPz) = 1
            ElseIf .peso <= util + 0.0001 Then
                e = 0
                For j = 1 To nEnv
                    If resto(j) + 0.0001 >= .peso Then
                        e = j
                        Exit For
                    End If
                Next j
                If e = 0 Then
                    nEnv = nEnv + 1: e = nEnv: resto(e) = util
                End If
                resto(e) = resto(e) - .peso
                pesoEnv(e) = pesoEnv(e) + .peso
                nPz = nPz + 1: pzLin(nPz) = k: pzCant(nPz) = .cant: pzEnv(nPz) = e
            Else
                If .pesoCaja > util Then
                    Msg "Una sola caja del SKU " & .mat & " pesa más que la carga útil del vehículo. No se puede dividir.", vbExclamation
                    Exit Sub
                End If
                unidRest = .cant
                pesoU = .pesoCaja / .upc
                Do While unidRest > 0.0001
                    e = 0
                    For j = 1 To nEnv
                        If resto(j) + 0.0001 >= .pesoCaja Then
                            e = j
                            Exit For
                        End If
                    Next j
                    If e = 0 Then
                        nEnv = nEnv + 1: e = nEnv: resto(e) = util
                    End If
                    nCaj = Int(resto(e) / .pesoCaja + 0.0001)
                    unid = nCaj * .upc
                    If unid >= unidRest Or unid <= 0 Then unid = unidRest
                    resto(e) = resto(e) - unid * pesoU
                    pesoEnv(e) = pesoEnv(e) + unid * pesoU
                    nPz = nPz + 1: pzLin(nPz) = k: pzCant(nPz) = unid: pzEnv(nPz) = e
                    unidRest = unidRest - unid
                    If nPz > UBound(pzLin) - 2 Then Exit Do
                Loop
            End If
        End With
    Next i
    If nEnv <= 1 Then
        Msg "El pedido cabe en un solo envío. No se dividió.", vbInformation
        Exit Sub
    End If
    For e = 1 To nEnv
        resumen = resumen & vbLf & "   Parte " & LetraParte(e) & ": " & FmtKg(pesoEnv(e))
    Next e
    If Msg("El pedido " & P(ip).ref & " (" & FmtKg(P(ip).peso) & ") no entra en " & FmtKg(util) & " útiles." & vbLf & _
           "Se va a partir en " & nEnv & " envíos:" & resumen & vbLf & vbLf & "¿Dividir el pedido?", vbYesNo + vbQuestion, "Dividir pedido") <> vbYes Then Exit Sub

    Congelar True
    Set wc = Hoja(H_BD_CORTE)
    datos = LeerTabla(wc, 2, CO_N, nCorte)
    ReDim marcar(1 To nCorte)
    For i = 1 To nLi
        marcar(L(li(i)).fila - 1) = True
    Next i
    ' Filas nuevas (copiando todo de la línea original y cambiando parte, cantidad y valor)
    ReDim filaVals(1 To nPz, 1 To CO_N)
    For j = 1 To nPz
        k = pzLin(j)
        For c = 1 To CO_N
            filaVals(j, c) = datos(L(k).fila - 1, c)
        Next c
        filaVals(j, CO_PARTE) = LetraParte(pzEnv(j))
        filaVals(j, CO_CANT) = pzCant(j)
        If L(k).cant > 0 Then filaVals(j, CO_VALOR) = Redondear(L(k).valor * pzCant(j) / L(k).cant, 2)
    Next j
    BorrarFilasMarcadas wc, 2, CO_N, marcar
    f = UltimaFilaTabla(wc, CO_N) + 1
    If f < 2 Then f = 2
    wc.Range(wc.Cells(f, CO_REF), wc.Cells(f + nPz - 1, CO_REF)).NumberFormat = "@"
    wc.Range(wc.Cells(f, CO_MAT), wc.Cells(f + nPz - 1, CO_MAT)).NumberFormat = "@"
    EscribirBloque wc, f, 1, filaVals, nPz, CO_N
    ' La programación del pedido entero ya no aplica
    BorrarProgramacion P(ip).ref, ""
    Congelar False
    Registrar "Programación", "Dividir pedido", P(ip).ref & " en " & nEnv & " partes:" & Replace(resumen, vbLf, " ")
    RenderProgramacion
    Aviso ws, "Pedido " & P(ip).ref & " dividido en " & nEnv & " envíos. Asigne un vehículo a cada parte.", "ok"
End Sub

Public Sub BorrarProgramacion(ByVal ref As String, ByVal parte As String)
    Dim wp As Worksheet, datos As Variant, n As Long, i As Long, marcar() As Boolean, hay As Boolean
    Set wp = Hoja(H_BD_PROG)
    datos = LeerTabla(wp, 2, PR_N, n)
    If n = 0 Then Exit Sub
    ReDim marcar(1 To n)
    For i = 1 To n
        If Clave(datos(i, PR_REF)) = Clave(ref) And UCase(Txt(datos(i, PR_PARTE))) = UCase(parte) Then
            marcar(i) = True
            hay = True
        End If
    Next i
    If hay Then BorrarFilasMarcadas wp, 2, PR_N, marcar
End Sub
