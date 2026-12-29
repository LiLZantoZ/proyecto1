Option Explicit
' =============================================================================================
'  modPruebas — recorre el flujo completo con los datos de ejemplo y anota cada verificación.
'  Solo se incluye al construir con --con-pruebas. Resultado en PARÁMETROS!F1 y en la BITÁCORA.
' =============================================================================================

Private gRes As String, gFallos As Long, gOk As Long

Public Sub Traza(ByVal s As String)
    Dim n As Integer
    n = FreeFile
    Open ThisWorkbook.Path & Application.PathSeparator & "traza_pruebas.txt" For Append As #n
    Print #n, Format(Now, "hh:mm:ss") & " " & s
    Close #n
End Sub

Private Sub Verificar(ByVal cond As Boolean, ByVal texto As String)
    Traza IIf(cond, "OK ", "FALLO ") & texto
    If cond Then
        gOk = gOk + 1
        gRes = gRes & "OK  " & texto & vbLf
    Else
        gFallos = gFallos + 1
        gRes = gRes & "FALLO  " & texto & vbLf
    End If
End Sub

Private Function FilaClave(ByVal ws As Worksheet, ByVal claveFila As String) As Long
    Dim f As Long
    For f = 1 To UltimaFila(ws, COL_CLAVE)
        If Txt(ws.Cells(f, COL_CLAVE).Value) = claveFila Then
            FilaClave = f
            Exit Function
        End If
    Next f
End Function

Private Sub MarcarClave(ByVal ws As Worksheet, ByVal claveFila As String)
    Dim f As Long
    f = FilaClave(ws, claveFila)
    If f > 0 Then ws.Cells(f, 1).Value = "X"
End Sub

Private Function ContarFilas(ByVal nombre As String, ByVal nCols As Long) As Long
    Dim n As Long, d As Variant
    d = LeerTabla(Hoja(nombre), 2, nCols, n)
    ContarFilas = n
End Function

Public Sub PruebaFlujo()
    Dim ws As Worksheet, placa1 As String, placa2 As String, i As Long, partes As Long, n As Long, paso As String
    gModoPrueba = True
    gRespuestaMsg = 0
    gRes = "": gFallos = 0: gOk = 0
    On Error GoTo fallo
    Application.EnableEvents = False

    paso = "Inicio"
    Traza "PASO Inicio"
    RenderInicio
    Verificar Txt(Hoja(H_INICIO).Range("D2").Value) Like "Bienvenido Despacho:*", "INICIO muestra la bienvenida"
    Verificar Hoja(H_INICIO).Range("D19").Value = 2, "INICIO cuenta 2 pedidos SAP"

    paso = "Pedidos"
    Traza "PASO Pedidos"
    RenderPedidos
    Set ws = Hoja(H_PEDIDOS)
    Verificar FilaClave(ws, "P|4500001") > 0 And FilaClave(ws, "P|4500002") > 0, "PEDIDOS muestra los 2 documentos"
    Verificar Abs(Num(ws.Cells(FilaClave(ws, "P|4500001"), 11).Value) - 336) < 0.01, "Peso pedido 4500001 = 20 cajas x 12,5 + 10 x 8,6 = 336 kg"
    PedidosSeleccionarTodo
    Verificar InStr(Txt(ws.Range("B5").Value), "2 pedido(s)") > 0, "Resumen de selección: " & Txt(ws.Range("B5").Value)
    AnexarSeleccionadosACorte
    Verificar ContarFilas(H_BD_CORTE, CO_N) = 4, "Anexar a Corte copia las 4 líneas"
    Verificar Txt(Hoja(H_BD_CORTE).Cells(2, CO_LOTE).Value) = "69", "Lote = condición de pago sin ceros (0069 -> 69)"
    MarcarTodo ws, FD_PEDIDOS, "P|", True
    AnexarSeleccionadosACorte
    Verificar ContarFilas(H_BD_CORTE, CO_N) = 4, "Volver a anexar no duplica (ya estaban en el Corte)"

    paso = "Corte"
    Traza "PASO Corte"
    RenderCorte
    Verificar InStr(Txt(Hoja(H_CORTE).Range("B3").Value), "4") > 0, "CORTE pastilla Líneas: " & Txt(Hoja(H_CORTE).Range("B3").Value)
    paso = "Facturación"
    Traza "PASO Facturación"
    RenderFacturacion
    Verificar Txt(Hoja(H_FACTURACION).Cells(FD_FACT, 33).Value) Like "PASILLO*", "FACTURACIÓN calcula la ubicación (" & Txt(Hoja(H_FACTURACION).Cells(FD_FACT, 33).Value) & ")"

    paso = "Programación"
    Traza "PASO Programación"
    RenderProgramacion
    Set ws = Hoja(H_PROGRAMACION)
    If EsNacionales() Then
        placa1 = "12": placa2 = "7"
        ws.Range(PG_TIPO).Value = "Turbo"
        ws.Range(PG_PLACA).Value = placa1
        ws.Range(PG_ZONA).Value = "CALI"
        ws.Range(PG_DIA).Value = DiaProyectadoTexto(Date + 1)
        ws.Range(PG_CITA).Value = "8:00 AM"
    Else
        placa1 = "EJM001": placa2 = "EJM002"
        ws.Range(PG_PLACA).Value = placa1
        ws.Range(PG_TIPO).Value = ""
    End If
    ws.Range(PG_CANT).Value = 1
    MarcarClave ws, "G|4500002|"
    CargarModelo
    ActualizarAvisoCapacidad
    Verificar InStr(Txt(ws.Range(PG_AVISO).Value), "Entra") > 0, "Aviso de capacidad: " & Txt(ws.Range(PG_AVISO).Value)
    GuardarTransporte
    CargarModelo
    i = CGet(colPed, ClavePed("4500002", ""))
    Verificar P(i).placa = placa1 And P(i).tipoV = "Turbo", "Guardar transporte asigna " & placa1 & " (tipo " & P(i).tipoV & ")"
    ' Dividir 4500001 con un vehículo chico (capacidad 3100 - margen 3000 = 100 kg útiles)
    With Hoja(H_VEHICULOS)
        n = UltimaFila(Hoja(H_VEHICULOS), VE_TIPO()) + 1
        If VE_PLACA() > 0 Then .Cells(n, VE_PLACA()).Value = "PRB999"
        .Cells(n, VE_TIPO()).Value = "Mini prueba"
        .Cells(n, VE_CAP()).Value = 3100
        .Cells(n, VE_ESTADO()).Value = "Disponible"
    End With
    RenderProgramacion
    ws.Range(PG_TIPO).Value = "Mini prueba"
    If Not EsNacionales() Then ws.Range(PG_PLACA).Value = "PRB999"
    MarcarClave ws, "G|4500001|"
    DividirPedido
    CargarModelo
    partes = 0
    For i = 1 To nP
        If P(i).ref = "4500001" Then
            partes = partes + 1
            Verificar P(i).peso <= 100.001, "Parte " & P(i).parte & " pesa " & Format(P(i).peso, "0.0") & " kg (<= 100 útiles)"
        End If
    Next i
    Verificar partes = 4, "Dividir pedido: 336 kg en envíos de 100 kg -> 4 partes (hay " & partes & ")"
    ' Armar ruta con las 4 partes en el segundo vehículo
    RenderProgramacion
    For i = 1 To 4
        ws.Cells(FilaClave(ws, "G|4500001|" & LetraParte(i)), 2).Value = 5 - i
    Next i
    If EsNacionales() Then
        ws.Range(PG_TIPO).Value = "Sencillo"
        ws.Range(PG_PLACA).Value = placa2
    Else
        ws.Range(PG_TIPO).Value = ""
        ws.Range(PG_PLACA).Value = placa2
    End If
    AplicarRuta
    CargarModelo
    i = CGet(colPed, ClavePed("4500001", "D"))
    Verificar P(i).placa = placa2 And P(i).consec = 1, "Aplicar ruta: la parte D (N.º 1) queda con consecutivo 1 en " & placa2
    i = CGet(colPed, ClavePed("4500001", "A"))
    Verificar P(i).consec = 4, "Aplicar ruta: la parte A (N.º 4) queda con consecutivo 4"

    paso = "Pendientes"
    Traza "PASO Pendientes"
    RenderPendientes
    Set ws = Hoja(H_PENDIENTES)
    MarcarClave ws, "V|" & NormPlaca(placa1)
    DespacharVehiculo
    Verificar ContarFilas(H_BD_CORTE, CO_N) = 5 + 1, "Despachar sin Formato A queda bloqueado (" & Left(gUltimoMensaje, 40) & ")"

    paso = "Picking"
    Traza "PASO Picking"
    RenderPicking
    Hoja(H_PICKING).Range("C6").Value = placa2
    RenderPicking
    Verificar UltimaFila(Hoja(H_PICKING), 1) > FD_PICK + 3, "PICKING lista las líneas del vehículo " & placa2
    GenerarFormatoP
    Verificar Txt(Hoja(H_FORMATO_P).Range("M9").Value) <> "" And Txt(Hoja(H_FORMATO_P).Range("F18").Value) <> "", "FORMATO P generado (" & Txt(Hoja(H_FORMATO_P).Range("D18").Value) & ")"

    paso = "Formato A"
    Traza "PASO Formato A"
    RenderFormatoA
    Set ws = Hoja(H_FORMATO_A)
    ws.Range(FX_PLACA).Value = placa1
    ws.Range(FX_COND).Value = "CONDUCTOR PRUEBA"
    ws.Range(FX_CARROC).Value = "FURGON"
    CrearFormatoA
    ws.Range(FX_PLACA).Value = placa2
    CrearFormatoA
    CargarFormatosA
    Verificar nFa = 2 And nDt = 5, "Formato A: 2 registros y 5 pedidos congelados (" & nFa & "/" & nDt & ")"
    Verificar nFp = 6, "Formato A: productos congelados = 6 (" & nFp & ")"
    ConstruirHojaFA 1, False
    Verificar InStr(Txt(Hoja(H_HOJA_FA).Range("C8").Value), IIf(EsNacionales(), "TURBO 12 CALI", "EJM001")) > 0, "HOJA FORMATO A clase de vehículo: " & Txt(Hoja(H_HOJA_FA).Range("C8").Value)
    ' Editar observaciones
    RenderFormatoA
    MarcarClave ws, "F|2"
    EditarFormatoA
    ws.Range(FX_OBS).Value = "Editado en prueba"
    GuardarCambiosFormatoA
    CargarFormatosA
    Verificar Txt(faArr(2, FA_OBS)) = "Editado en prueba", "Editar Formato A cambia observaciones"

    paso = "Despachar"
    Traza "PASO Despachar"
    RenderPendientes
    MarcarClave Hoja(H_PENDIENTES), "V|" & NormPlaca(placa1)
    DespacharVehiculo
    Verificar ContarFilas(H_BD_CORTE, CO_N) = 4, "Despachar " & placa1 & " saca sus 2 líneas del Corte"
    CargarModelo
    Verificar CGet(colProg, ClavePed("4500002", "")) = 0, "Despachar borra su programación"

    paso = "Historial"
    Traza "PASO Historial"
    RenderHistorial
    Verificar FilaClave(Hoja(H_HISTORIAL), "F|1") > 0, "HISTORIAL muestra el Formato A 1"
    ' Eliminar el FA 1 y rehacer su flujo
    RenderFormatoA
    MarcarClave Hoja(H_FORMATO_A), "F|1"
    EliminarFormatoA
    CargarFormatosA
    Verificar FaAnulado(1), "Eliminar Formato A = anulado (borrado lógico)"
    RenderHistorial
    MarcarClave Hoja(H_HISTORIAL), "F|1"
    RehacerFlujo
    CargarModelo
    i = CGet(colPed, ClavePed("4500002", ""))
    Verificar i > 0, "Rehacer flujo devuelve 4500002 al Corte"
    If i > 0 Then Verificar P(i).placa = NormPlaca(placa1) And P(i).faId = 1, "Rehacer flujo restaura placa y Formato A vigente"
    Verificar ContarFilas(H_BD_CORTE, CO_N) = 6, "Corte vuelve a tener 6 líneas"

    paso = "Vehículos"
    Traza "PASO Vehículos"
    RenderVehiculos
    paso = "Exportar (modo prueba)"
    Traza "PASO Exportar (modo prueba)"
    ExportarPedidosExcel

    If Not EsNacionales() Then
        paso = "Consolidado"
        Application.Run "RenderConsolidado"
        Verificar Txt(Hoja(H_CONSOLIDADO).Cells(FD_CONS, 1).Value) <> "", "CONSOLIDADO lista SKU"
        paso = "Documentos de ruta"
        Hoja(H_DOC_RUTA).Range("C6").Value = placa2
        Application.Run "RuteroEntrega"
        Verificar Txt(Hoja(H_DOC_RUTA).Range("A8").Value) = "RUTERO DE ENTREGA", "Rutero de entrega"
        Application.Run "PlanillaEntregas"
        Application.Run "InformeDespacho"
        Application.Run "PrioridadesCargue"
        Verificar Txt(Hoja(H_DOC_RUTA).Range("A8").Value) = "PRIORIDADES PARA CARGUE", "Prioridades para cargue"
        Application.Run "TrazabilidadDespacho"
        paso = "Clientes"
        Application.Run "RenderClientes"
        With Hoja(H_CLIENTES)
            .Range("C6").Value = "999001"
            .Range("C7").Value = "CLIENTE NUEVO PRUEBA"
            .Range("I7").Value = "ZONA SUR"
        End With
        Application.Run "GuardarCliente"
        CargarMaestras
        Verificar FilaCliente("999001") > 0, "Guardar cliente nuevo"
    End If
    paso = "Fin"
    Traza "PASO Fin"
    Application.EnableEvents = True
    gModoPrueba = False
    Hoja(H_PARAMETROS).Range("F1").Value = "PRUEBA: " & gOk & " OK, " & gFallos & " FALLOS"
    Hoja(H_PARAMETROS).Range("F2").Value = gRes
    Exit Sub
fallo:
    Application.EnableEvents = True
    gModoPrueba = False
    Hoja(H_PARAMETROS).Range("F1").Value = "PRUEBA: ERROR en " & paso & ": " & Err.Number & " " & Err.Description
    Hoja(H_PARAMETROS).Range("F2").Value = gRes
End Sub

Public Sub Depurar()
    Dim ws As Worksheet, n As Long, d As Variant
    Set ws = Hoja(H_BD_PEDIDOS)
    Hoja(H_PARAMETROS).Range("F5").Value = "rows=" & ws.Rows.Count
    Hoja(H_PARAMETROS).Range("F6").Value = "end=" & ws.Cells(ws.Rows.Count, 4).End(XL_UP).Row
    Hoja(H_PARAMETROS).Range("F7").Value = "ult=" & UltimaFilaTabla(ws, SP_N)
    d = LeerTabla(ws, 2, SP_N, n)
    Hoja(H_PARAMETROS).Range("F8").Value = "n=" & n
    Hoja(H_PARAMETROS).Range("F9").Value = "clave=" & Clave(d(1, SP_DOC)) & " txt=" & Txt(d(1, SP_DOC))
    gRes = ""
    Verificar True, "x"
    Hoja(H_PARAMETROS).Range("F10").Value = "res=" & gRes
    CargarModelo
    Hoja(H_PARAMETROS).Range("F11").Value = "nV=" & nV & " nMa=" & nMa & " nCl=" & nCl
End Sub
