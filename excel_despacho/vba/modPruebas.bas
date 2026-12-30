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
    RenderComercializados
    Verificar InStr(Txt(Hoja(H_COMERCIALIZADOS).Cells(FD_COM, 1).Value), "No hay productos comercializados") = 1, "COMERCIALIZADOS: los ejemplos están en pasillos numerados, no hay comercializados"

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
    Verificar InStr(Txt(Hoja(H_HOJA_FA).Range("J14").Value), IIf(EsNacionales(), "TURBO 12 CALI", "EJM001")) > 0, "HOJA FORMATO A clase de vehículo: " & Txt(Hoja(H_HOJA_FA).Range("J14").Value)
    RevisarHojaFA 1, "plantilla"
    ConstruirHojaFA 2, False
    RevisarHojaFA 2, "varios clientes"
    Verificar ConsecDescendente(Hoja(H_HOJA_FA)), "HOJA FA: clientes y productos del consecutivo mayor al menor (" & _
              Hoja(H_HOJA_FA).Range("B23").Value & "," & Hoja(H_HOJA_FA).Range("B24").Value & "," & Hoja(H_HOJA_FA).Range("B62").Value & ")"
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
        Verificar Txt(Hoja(H_DOC_RUTA).Range("A12").Value) = "Secuencia" And Txt(Hoja(H_DOC_RUTA).Range("D13").Value) <> "", "Rutero de entrega: " & Txt(Hoja(H_DOC_RUTA).Range("D13").Value)
        Application.Run "PlanillaEntregas"
        Verificar EstadoBanners(Hoja(H_DOC_RUTA)) = "BANNER_RUTERO=0 BANNER_SEGUIMIENTO=1 BANNER_INFORME=0", "Seguimiento: solo su banner (" & EstadoBanners(Hoja(H_DOC_RUTA)) & ")"
        Application.Run "InformeDespacho"
        Application.Run "PrioridadesCargue"
        Verificar EstadoBanners(Hoja(H_DOC_RUTA)) = "BANNER_RUTERO=0 BANNER_SEGUIMIENTO=0 BANNER_INFORME=0", "Prioridades: sin banner (" & EstadoBanners(Hoja(H_DOC_RUTA)) & ")"
        Verificar Txt(Hoja(H_DOC_RUTA).Range("A10").Value) = "PRIORIDADES PARA CARGUE LOCAL" And Txt(Hoja(H_DOC_RUTA).Range("B14").Value) <> "", "Prioridades para cargue: " & Txt(Hoja(H_DOC_RUTA).Range("B14").Value)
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

' Importa el archivo de RUTA_IMPORTAR (el del software, generado en la prueba con SQLite) y revisa
' que cada hoja quede con sus datos y tipos, y que el flujo siga andando con ellos.
' RUTA_OTRO_TIPO: un archivo del otro tipo de despacho, que tiene que rechazarse sin tocar nada.
Public Sub PruebaImportar()
    Dim paso As String, ws As Worksheet, i As Long, placa As String, n As Long
    gModoPrueba = True
    gRespuestaMsg = 0
    gRes = "": gFallos = 0: gOk = 0
    On Error GoTo fallo
    Application.EnableEvents = False
    placa = IIf(EsNacionales(), "12", "ABC123")

    paso = "Otro tipo"
    gRutaImportacion = Environ("RUTA_OTRO_TIPO")
    ImportarDatosSoftware
    Verificar InStr(gUltimoMensaje, "este libro es de Despacho " & TIPO_DESPACHO) > 0, "Rechaza el archivo del otro tipo: " & Left(gUltimoMensaje, 70)
    Verificar Txt(Hoja(H_MAESTRA).Cells(2, 1).Value) = "1001001", "Y no toca los datos (sigue la maestra de ejemplo)"

    paso = "Importar"
    gRutaImportacion = Environ("RUTA_IMPORTAR")
    ImportarDatosSoftware
    Verificar InStr(gUltimoMensaje, "Datos del software cargados") > 0, "Importación terminada: " & Replace(Left(gUltimoMensaje, 120), vbLf, " ")
    Verificar Txt(Hoja(H_MAESTRA).Cells(2, 1).Value) = "2001001" And Txt(Hoja(H_MAESTRA).Cells(4, 1).Value) = "", "Maestra reemplazada (2 SKU, sin los de ejemplo)"
    Verificar Hoja(H_MAESTRA).Cells(2, MA_PESOCAJA).Value = 12.5, "Peso de caja 12.500 -> 12,5 (" & Hoja(H_MAESTRA).Cells(2, MA_PESOCAJA).Value & ")"
    Verificar Txt(Hoja(H_MAESTRA).Cells(2, MA_TEXTO).Value) = "AVENA REAL " & ChrW(209) & "AND" & ChrW(218) & " 500G", "Tildes y eñes intactas"
    Verificar Txt(Hoja(H_BD_PEDIDOS).Cells(2, SP_CONDPAGO).Value) = "0069", "Condición de pago conserva el 0069"
    Verificar VarType(Hoja(H_BD_PEDIDOS).Cells(2, SP_FECHA).Value) = vbDate, "Fecha del pedido queda como fecha"
    Verificar Hoja(H_BD_PEDIDOS).Cells(3, SP_PRECIO).Value = 6200.5, "Precio 6200.50 -> 6200,5"
    Verificar VarType(Hoja(H_UBICACIONES).Cells(2, UB_FVENC).Value) = vbDate, "Vencimiento de la estiba queda como fecha"
    Verificar Txt(Hoja(H_UBICACIONES).Cells(4, UB_ESTADO).Value) = "Bloqueado", "Estado de la estiba (Bloqueado) viene de productos"
    Verificar Txt(Hoja(H_BD_FA).Cells(3, FA_ANULADO).Value) = "SI", "Formato A eliminado llega como anulado"
    Verificar Txt(Hoja(H_BD_FA).Cells(2, FA_HINI).Value) <> "" And HoraTexto(Hoja(H_BD_FA).Cells(2, FA_HINI).Value) = "07:00", "Hora de inicio de cargue 07:00 (" & HoraTexto(Hoja(H_BD_FA).Cells(2, FA_HINI).Value) & ")"
    Verificar Txt(Hoja(H_BD_PROG).Cells(3, 1).Value) = "", "No trae la programación ya despachada"
    Set ws = Hoja(H_VEHICULOS)
    Verificar Txt(ws.Cells(FD_VEH, VE_TIPO()).Value) <> "" And Txt(ws.Cells(FD_VEH + 2, VE_TIPO()).Value) = "", "Vehículos: 2 (sin los de ejemplo)"
    If Not EsNacionales() Then
        Verificar Txt(ws.Cells(FD_VEH + 1, VE_PLACA()).Value) = "ABC123", "Placa ABC123 en su columna"
        Verificar Txt(ws.Cells(FD_VEH, VE_ESTADO()).Value) = "Inactivo", "Vehículo inactivo se respeta"
    End If
    Application.Calculate
    Verificar Num(ws.Cells(FD_VEH + 1, VE_CAP() + 2).Value) > 0, "La fórmula de carga útil sigue viva (" & ws.Cells(FD_VEH + 1, VE_CAP() + 2).Value & ")"

    paso = "Pantallas con los datos importados"
    RenderInicio
    Verificar Hoja(H_INICIO).Range("D19").Value = 1, "INICIO: 1 pedido SAP"
    RenderPedidos
    Verificar FilaDe(Hoja(H_PEDIDOS), "P|2599025126") > 0, "PEDIDOS muestra el pedido 2599025126"
    RenderCorte
    RenderFacturacion
    Verificar Txt(Hoja(H_FACTURACION).Cells(FD_FACT, 33).Value) = "PASILLO 1", "FACTURACIÓN ubica el SKU en PASILLO 1"
    RenderProgramacion
    CargarModelo
    i = CGet(colPed, ClavePed("2599025126", ""))
    Verificar i > 0, "El pedido está en el modelo"
    If i > 0 Then Verificar P(i).placa = placa And P(i).consec = 1, "Programado en " & placa & " con consecutivo 1 (" & P(i).placa & "/" & P(i).consec & ")"
    RenderPendientes
    Hoja(H_PICKING).Range("C6").Value = placa
    RenderPicking
    Verificar UltimaFila(Hoja(H_PICKING), 1) > FD_PICK, "PICKING lista el vehículo " & placa
    RenderHistorial
    Verificar FilaDe(Hoja(H_HISTORIAL), "F|8") > 0 And FilaDe(Hoja(H_HISTORIAL), "F|7") > 0, "HISTORIAL muestra los Formatos A 7 y 8"
    paso = "Crear Formato A sobre lo importado"
    RenderFormatoA
    Hoja(H_FORMATO_A).Range(FX_PLACA).Value = placa
    CrearFormatoA
    CargarFormatosA
    Verificar Txt(faArr(nFa, FA_ID)) = "9", "El nuevo Formato A sigue la numeración del software (N.º " & Txt(faArr(nFa, FA_ID)) & ")"
    RenderPendientes
    MarcarClave Hoja(H_PENDIENTES), "V|" & NormPlaca(placa)
    DespacharVehiculo
    Verificar ContarFilas(H_BD_CORTE, CO_N) = 0, "Despachar saca el pedido importado del Corte"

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

Private Function FilaDe(ByVal ws As Worksheet, ByVal claveFila As String) As Long
    FilaDe = FilaClave(ws, claveFila)
End Function

' Importa el archivo de RUTA_IMPORTAR (cualquiera, por ejemplo uno armado con pedidos reales) y deja
' en PARÁMETROS!F1 el mensaje final y en F2 los conteos de INICIO, para revisar a ojo.
Public Sub PruebaImportarArchivo()
    gModoPrueba = True
    gRespuestaMsg = 0
    On Error GoTo fallo
    Application.EnableEvents = False
    gRutaImportacion = Environ("RUTA_IMPORTAR")
    ImportarDatosSoftware
    Hoja(H_PARAMETROS).Range("F1").Value = Replace(gUltimoMensaje, vbLf, " | ")
    RenderInicio
    RenderPedidos
    Hoja(H_PARAMETROS).Range("F2").Value = "Pedidos SAP=" & Hoja(H_INICIO).Range("D19").Value & _
        " Filas en PEDIDOS=" & UltimaFila(Hoja(H_PEDIDOS), 2)
    Application.EnableEvents = True
    gModoPrueba = False
    Exit Sub
fallo:
    Application.EnableEvents = True
    gModoPrueba = False
    Hoja(H_PARAMETROS).Range("F1").Value = "ERROR " & Err.Number & " " & Err.Description
End Sub

' Revisa la HOJA FORMATO A del Formato A "id": clientes, productos con su total y totales
Private Sub RevisarHojaFA(ByVal id As Long, ByVal caso As String)
    Dim ws As Worksheet, i As Long, nC As Long, nP As Long, cajas As Double, rEnc As Long, rTot As Long, r As Long
    Dim vC As Long, vP As Long, grupos As String
    Set ws = Hoja(H_HOJA_FA)
    For i = 1 To nDt
        If CLng(Num(dtArr(i, DT_ID))) = id Then
            nC = nC + 1
            cajas = cajas + Num(dtArr(i, DT_CAJAS))
        End If
    Next i
    For i = 1 To nFp
        If CLng(Num(fpArr(i, FP_ID))) = id Then
            nP = nP + 1
            If InStr(grupos, "|" & Txt(fpArr(i, FP_CONSEC)) & "/" & Txt(fpArr(i, FP_REF)) & "|") = 0 Then grupos = grupos & "|" & Txt(fpArr(i, FP_CONSEC)) & "/" & Txt(fpArr(i, FP_REF)) & "|"
        End If
    Next i
    For r = 23 To 400
        If Txt(ws.Cells(r, 2).Value) = "CLIENTE" Then
            rEnc = r
            Exit For
        End If
    Next r
    For r = rEnc To rEnc + 600
        If Txt(ws.Cells(r, 10).Value) = "TOTAL CAJAS" Then
            rTot = r
            Exit For
        End If
    Next r
    For r = 23 To rEnc - 2
        If Not ws.Rows(r).Hidden And Txt(ws.Cells(r, 5).Value) <> "" Then vC = vC + 1
    Next r
    For r = rEnc + 1 To rTot - 2
        If Not ws.Rows(r).Hidden And (Txt(ws.Cells(r, 2).Value) <> "" Or Txt(ws.Cells(r, 3).Value) <> "") Then vP = vP + 1
    Next r
    Verificar Txt(ws.Range("C9").Value) <> "" And rEnc > 0 And rTot > 0, "HOJA FA (" & caso & "): proceso " & Txt(ws.Range("C9").Value) & ", productos en fila " & rEnc & ", totales en " & rTot
    Verificar vC = nC, "HOJA FA (" & caso & "): " & nC & " clientes visibles (" & vC & ")"
    Verificar vP = nP + (Len(grupos) - Len(Replace(grupos, "||", "|")) + 1) And ws.Rows(rEnc + vP + 1).Hidden = (rEnc + vP + 1 <= rTot - 2), _
              "HOJA FA (" & caso & "): " & nP & " productos + totales por cliente (" & vP & " filas visibles)"
    Verificar Num(ws.Cells(rTot, 11).Value) = cajas, "HOJA FA (" & caso & "): total cajas " & cajas & " (" & ws.Cells(rTot, 11).Value & ")"
    Verificar InStr(ws.PageSetup.PrintArea, "$L$") > 0, "HOJA FA (" & caso & "): área de impresión " & ws.PageSetup.PrintArea
End Sub

' Corre el flujo y después prueba un Formato A que no cabe: se achica la plantilla y tiene que crecer sola
Public Sub PruebaHojaFACrece()
    Dim antes As Long
    PruebaFlujo
    antes = gFallos
    gModoPrueba = True
    Application.EnableEvents = False
    CargarFormatosA
    Hoja(H_HOJA_FA).Rows("64:327").Delete
    Hoja(H_HOJA_FA).Rows("24:59").Delete
    ConstruirHojaFA 1, False
    RevisarHojaFA 1, "plantilla achicada"
    Application.EnableEvents = True
    gModoPrueba = False
    Hoja(H_PARAMETROS).Range("F1").Value = "PRUEBA: " & gOk & " OK, " & gFallos & " FALLOS"
End Sub

' Banners de DOCUMENTOS DE RUTA: "BANNER_x=1" si está en el área del documento (A8); los demás van apartados en AD
Private Function EstadoBanners(ByVal ws As Worksheet) As String
    Dim shp As Object, k As Variant, r As String
    On Error Resume Next
    For Each k In Array("RUTERO", "SEGUIMIENTO", "INFORME")
        Set shp = Nothing
        Set shp = ws.Shapes("BANNER_" & k)
        If shp Is Nothing Then
            r = r & " BANNER_" & k & "=?"
        Else
            r = r & " BANNER_" & k & "=" & IIf(shp.Left < ws.Cells(8, 10).Left, 1, 0)
        End If
    Next k
    EstadoBanners = Mid(r, 2)
End Function

' Libro con datos reales (construir_libros.py --datos): abre cada pantalla y cuenta lo cargado
Public Sub PruebaLibroCargado()
    Dim pant As Variant, r As String, i As Long, conMuni As Long, sinUb As Long, sinUpc As Long
    gModoPrueba = True
    gRespuestaMsg = 0
    Application.EnableEvents = False
    On Error Resume Next
    For Each pant In Array("RenderInicio", "RenderPedidos", "RenderCorte", "RenderFacturacion", "RenderProgramacion", _
                           "RenderPendientes", "RenderPicking", "RenderFormatoA", "RenderHistorial", "RenderVehiculos", "RenderComercializados")
        gErrTxt = "": Err.Clear
        Application.Run pant
        If Err.Number <> 0 Or gErrTxt <> "" Then r = r & " | " & pant & ": " & Err.Description & gErrTxt
    Next pant
    If Not EsNacionales() Then
        For Each pant In Array("RenderConsolidado", "RenderClientes")
            gErrTxt = "": Err.Clear
            Application.Run pant
            If Err.Number <> 0 Or gErrTxt <> "" Then r = r & " | " & pant & ": " & Err.Description & gErrTxt
        Next pant
    End If
    CargarModelo
    For i = 1 To nP
        If P(i).municipio <> "" Then conMuni = conMuni + 1
    Next i
    For i = 1 To nL
        If Not TieneUbicacion(L(i).mat) Then sinUb = sinUb + 1
        If UpcDe(Clave(L(i).mat)) = 0 Then sinUpc = sinUpc + 1
    Next i
    Hoja(H_PARAMETROS).Range("F1").Value = "Pedidos=" & nP & " con municipio=" & conMuni & " lineas=" & nL & _
        " lineas sin ubicacion=" & sinUb & " sin und/caja=" & sinUpc & " vehiculos filas=" & UltimaFila(Hoja(H_VEHICULOS), 2)
    Hoja(H_PARAMETROS).Range("F2").Value = "Errores:" & IIf(r = "", " ninguno", r)
    Application.EnableEvents = True
    gModoPrueba = False
End Sub

' Clientes (desde la fila 23) y bloques de productos (desde el encabezado CLIENTE) de mayor a menor consecutivo
Private Function ConsecDescendente(ByVal ws As Worksheet) As Boolean
    Dim r As Long, ant As Double, rEnc As Long, n As Long
    ant = 1E+30
    For r = 23 To 400
        If Txt(ws.Cells(r, 2).Value) = "CLIENTE" Then
            rEnc = r
            Exit For
        End If
        If Not ws.Rows(r).Hidden And IsNumeric(ws.Cells(r, 2).Value) And Txt(ws.Cells(r, 2).Value) <> "" Then
            If CDbl(ws.Cells(r, 2).Value) > ant Then Exit Function
            ant = CDbl(ws.Cells(r, 2).Value)
            n = n + 1
        End If
    Next r
    If n < 2 Or rEnc = 0 Then Exit Function
    ant = 1E+30
    For r = rEnc + 1 To rEnc + 600
        If Txt(ws.Cells(r, 10).Value) = "TOTAL CAJAS" Then Exit For
        If Not ws.Rows(r).Hidden And IsNumeric(ws.Cells(r, 2).Value) And Txt(ws.Cells(r, 2).Value) <> "" Then
            If CDbl(ws.Cells(r, 2).Value) > ant Then Exit Function
            ant = CDbl(ws.Cells(r, 2).Value)
        End If
    Next r
    ConsecDescendente = True
End Function

' Con los datos reales del 30/12/2026 (Locales): corte y programación cargados, comercializados en
' ZMEZANINE, picking, Formato A, rutero y prioridades de un vehículo real (TOE231)
Public Sub PruebaDiaReal()
    Dim ws As Worksheet, i As Long, f As Long, nMez As Long, nProg As Long, paso As String, placa As String
    Dim mezP As Boolean, malP As Boolean, mezA As Boolean
    gModoPrueba = True
    gRespuestaMsg = 0
    gRes = "": gFallos = 0: gOk = 0
    On Error GoTo fallo
    Application.EnableEvents = False
    placa = "TOE231"

    paso = "Modelo"
    CargarModelo
    For i = 1 To nP
        If P(i).placa <> "" And P(i).consec > 0 Then nProg = nProg + 1
    Next i
    For i = 1 To nL
        If Left(UbicacionTexto(L(i).mat), 4) = "ZMEZ" Then nMez = nMez + 1
    Next i
    Verificar nP = 35 And nL = 249, "Corte real: " & nP & " pedidos, " & nL & " líneas"
    Verificar nProg = 35, "Pedidos con vehículo y consecutivo: " & nProg
    Verificar nMez = 16, "Líneas de comercializados en ZMEZANINE: " & nMez

    paso = "Pantallas"
    RenderPedidos
    RenderCorte
    RenderProgramacion
    RenderPendientes

    paso = "Picking"
    RenderPicking
    Hoja(H_PICKING).Range("C6").Value = placa
    RenderPicking
    GenerarFormatoP
    Set ws = Hoja(H_FORMATO_P)
    For f = 18 To 900
        If Left(Txt(ws.Cells(f, 11).Value), 4) = "ZMEZ" Then mezP = True
        If InStr(Txt(ws.Cells(f, 11).Value), "PASILLO ZMEZ") > 0 Then malP = True
    Next f
    Verificar mezP And Not malP, "FORMATO P de " & placa & " muestra la ubicación ZMEZANINE de los comercializados"

    paso = "Comercializados"
    Set ws = Hoja(H_COMERCIALIZADOS)
    RenderComercializados
    Verificar FilasComercializados(ws) = 16, "COMERCIALIZADOS: " & FilasComercializados(ws) & " líneas en " & ContarTotalesCom(ws) & " placas"
    Verificar ContarTotalesCom(ws) = 3, "COMERCIALIZADOS agrupa por placa (TOE231, WMP883, MULA CASTILLO)"
    Verificar Txt(ws.Cells(FD_COM, 1).Value) = Txt(ws.Cells(FD_COM, 1).Value) And Num(ws.Cells(FD_COM, 2).Value) >= Num(ws.Cells(FD_COM + 1, 2).Value), _
              "COMERCIALIZADOS en orden de cargue (secuencia " & ws.Cells(FD_COM, 2).Value & ", " & ws.Cells(FD_COM + 1, 2).Value & "…)"
    ws.Range("C6").Value = placa
    RenderComercializados
    Verificar FilasComercializados(ws) = 7, "COMERCIALIZADOS de " & placa & ": " & FilasComercializados(ws) & " líneas"
    ws.Range("C6").Value = "(Todos)"
    ws.Range("F6").Value = "ZMEZANINE"
    RenderComercializados
    Verificar FilasComercializados(ws) = 4, "COMERCIALIZADOS solo ZMEZANINE: " & FilasComercializados(ws) & " líneas (compotas y lomos de atún)"
    ws.Range("F6").Value = "(Todas)"
    RenderComercializados
    Verificar Txt(ws.PageSetup.PrintArea) <> "", "COMERCIALIZADOS: área de impresión " & ws.PageSetup.PrintArea

    paso = "Formato A"
    RenderFormatoA
    Set ws = Hoja(H_FORMATO_A)
    ws.Range(FX_PLACA).Value = placa
    ws.Range(FX_COND).Value = "CONDUCTOR PRUEBA"
    ws.Range(FX_CARROC).Value = "FURGON"
    CrearFormatoA
    CargarFormatosA
    Verificar nFa = 1 And nDt = 8, "Formato A de " & placa & ": " & nDt & " clientes congelados"
    ConstruirHojaFA 1, False
    RevisarHojaFA 1, "real " & placa
    Verificar ConsecDescendente(Hoja(H_HOJA_FA)), "HOJA FA real: clientes del 8 al 1 (" & Hoja(H_HOJA_FA).Range("B23").Value & "...)"
    Set ws = Hoja(H_HOJA_FA)
    For f = 30 To 700
        If Left(Txt(ws.Cells(f, 8).Value), 4) = "ZMEZ" Then mezA = True
    Next f
    Verificar mezA, "HOJA FORMATO A muestra ZMEZANINE en la ubicación de los comercializados"

    paso = "Documentos de ruta"
    Hoja(H_DOC_RUTA).Range("C6").Value = placa
    Application.Run "RuteroEntrega"
    Verificar Txt(Hoja(H_DOC_RUTA).Range("D13").Value) <> "", "Rutero de " & placa & ": " & Txt(Hoja(H_DOC_RUTA).Range("D13").Value)
    Application.Run "PrioridadesCargue"
    Verificar Txt(Hoja(H_DOC_RUTA).Range("B14").Value) <> "", "Prioridades: " & Txt(Hoja(H_DOC_RUTA).Range("B14").Value)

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

' Líneas de producto de COMERCIALIZADOS (sin las de total)
Private Function FilasComercializados(ByVal ws As Worksheet) As Long
    Dim f As Long
    For f = FD_COM To UltimaFila(ws, 1)
        If Txt(ws.Cells(f, 5).Value) <> "" Then FilasComercializados = FilasComercializados + 1
    Next f
End Function

' Filas «Total <placa>» de COMERCIALIZADOS
Private Function ContarTotalesCom(ByVal ws As Worksheet) As Long
    Dim f As Long
    For f = FD_COM To UltimaFila(ws, 1)
        If Left(Txt(ws.Cells(f, 1).Value), 6) = "Total " Then ContarTotalesCom = ContarTotalesCom + 1
    Next f
End Function

' Deja el libro listo para medir macros sueltas desde fuera (sin mensajes ni eventos)
Public Sub PrepararTiempos()
    gModoPrueba = True
    gRespuestaMsg = 0
    Application.EnableEvents = False
    CargarModelo
    If nP > 0 Then Hoja(H_PICKING).Range("C6").Value = P(1).placa
End Sub

' Mide cuánto tarda cada pantalla (segundos) con los datos del libro. Resultado en la traza y en PARÁMETROS!F1.
Public Sub PruebaTiempos()
    Dim pasos As Variant, i As Long, t As Double, s As String, tot As Double
    gModoPrueba = True
    gRespuestaMsg = 0
    On Error Resume Next
    Application.EnableEvents = False
    t = Timer
    CargarModelo
    s = "CargarModelo=" & Format(Timer - t, "0.00")
    Traza "TIEMPO CargarModelo " & Format(Timer - t, "0.00") & " s (pedidos " & nP & ", líneas " & nL & ")"
    If nP > 0 Then
        Hoja(H_PICKING).Range("C6").Value = P(1).placa
        Hoja(H_COMERCIALIZADOS).Range("C6").Value = "(Todos)"
    End If
    pasos = Array("RenderInicio", "RenderPedidos", "RenderCorte", "RenderFacturacion", "RenderProgramacion", "RenderPendientes", _
                  "RenderPicking", "GenerarFormatoP", "RenderFormatoA", "RenderHistorial", "RenderComercializados", _
                  "RenderVehiculos", "RenderConsolidado", "RuteroEntrega", "PlanillaEntregas", "InformeDespacho", _
                  "PrioridadesCargue", "TrazabilidadDespacho", "RenderClientes")
    For i = 0 To UBound(pasos)
        Err.Clear
        t = Timer
        Application.Run pasos(i)
        t = Timer - t
        tot = tot + t
        Traza "TIEMPO " & pasos(i) & " " & Format(t, "0.00") & " s" & IIf(Err.Number <> 0, " (error " & Err.Description & ")", "")
        s = s & " " & pasos(i) & "=" & Format(t, "0.00")
    Next i
    Traza "TIEMPO total " & Format(tot, "0.00") & " s"
    Hoja(H_PARAMETROS).Range("F1").Value = "TIEMPOS total=" & Format(tot, "0.00") & " " & s
    gModoPrueba = False
    Application.EnableEvents = True
End Sub

' La maestra en memoria se vuelve a leer al editar BD CLIENTES, con «Actualizar» y al agregar o quitar filas
Public Sub PruebaCacheMaestras()
    Dim ws As Worksheet, c As Long, antes As Variant, ult As Long
    gModoPrueba = True
    gRespuestaMsg = 0
    gRes = "": gFallos = 0: gOk = 0
    On Error GoTo fallo
    Application.EnableEvents = False
    InvalidarMaestras
    CargarModelo
    Verificar nP > 0, "Hay pedidos en el corte (" & nP & ")"
    c = FilaCliente(P(1).codCli)
    Verificar c > 0, "Cliente " & P(1).codCli & " en la maestra (fila " & c + 1 & ")"
    Set ws = Hoja(H_BD_CLIENTES)
    antes = ws.Cells(c + 1, CL_N2).Value
    ws.Cells(c + 1, CL_N2).Value = "CLIENTE CAMBIADO 1"
    AlCambiar ws, ws.Cells(c + 1, CL_N2)
    CargarModelo
    Verificar P(1).cliente = "CLIENTE CAMBIADO 1", "Al editar BD CLIENTES se relee la maestra: " & P(1).cliente
    ws.Cells(c + 1, CL_N2).Value = "CLIENTE CAMBIADO 2"
    ActualizarPantalla
    CargarModelo
    Verificar P(1).cliente = "CLIENTE CAMBIADO 2", "«Actualizar» relee la maestra: " & P(1).cliente
    ws.Cells(c + 1, CL_N2).Value = antes
    InvalidarMaestras
    Set ws = Hoja(H_MAESTRA)
    ult = UltimaFilaTabla(ws, MA_N) + 1
    ws.Cells(ult, MA_SKU).Value = "999999991"
    ws.Cells(ult, MA_UPC).Value = 12
    CargarModelo
    Verificar CGet(colMat, "999999991") > 0, "Un producto agregado al final de la maestra se ve sin «Actualizar»"
    ws.Rows(ult).Delete
    CargarModelo
    Verificar CGet(colMat, "999999991") = 0, "Al borrar esa fila deja de verse"
    t0Tiempos
    GoTo fin
fallo:
    Verificar False, "Error " & Err.Number & ": " & Err.Description
fin:
    Hoja(H_PARAMETROS).Range("F1").Value = "PRUEBA: " & gOk & " OK, " & gFallos & " FALLOS"
    Hoja(H_PARAMETROS).Range("F2").Value = gRes
    gModoPrueba = False
    Application.EnableEvents = True
End Sub

' Con la maestra en memoria, cargar el modelo otra vez debe costar mucho menos que la primera
Private Sub t0Tiempos()
    Dim t As Double, t1 As Double, t2 As Double, i As Long
    InvalidarMaestras
    t = Timer
    For i = 1 To 3
        InvalidarMaestras
        CargarModelo
    Next i
    t1 = Timer - t
    t = Timer
    For i = 1 To 3
        CargarModelo
    Next i
    t2 = Timer - t
    Verificar t2 <= t1, "Modelo x3 sin caché " & Format(t1, "0.00") & " s, con caché " & Format(t2, "0.00") & " s"
End Sub
