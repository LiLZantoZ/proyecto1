Option Explicit
' =============================================================================================
'  modInicio — menú (barra lateral), tablero de INICIO, VEHÍCULOS, eventos de las hojas y
'  utilidades del libro (actualizar, reiniciar).
' =============================================================================================

' ---- Navegación (botones del menú) ----------------------------------------------------------
Public Sub IrInicio()
    IrAHoja H_INICIO
End Sub
Public Sub IrPedidos()
    IrAHoja H_PEDIDOS
End Sub
Public Sub IrCorte()
    IrAHoja H_CORTE
End Sub
Public Sub IrFacturacion()
    IrAHoja H_FACTURACION
End Sub
Public Sub IrProgramacion()
    IrAHoja H_PROGRAMACION
End Sub
Public Sub IrPendientes()
    IrAHoja H_PENDIENTES
End Sub
Public Sub IrPicking()
    IrAHoja H_PICKING
End Sub
Public Sub IrFormatoP()
    IrAHoja H_FORMATO_P
End Sub
Public Sub IrFormatoA()
    IrAHoja H_FORMATO_A
End Sub
Public Sub IrHojaFormatoA()
    IrAHoja H_HOJA_FA
End Sub
Public Sub IrHistorial()
    IrAHoja H_HISTORIAL
End Sub
Public Sub IrComercializados()
    IrAHoja H_COMERCIALIZADOS
End Sub
Public Sub IrConsolidado()
    IrAHoja H_CONSOLIDADO
End Sub
Public Sub IrDocRuta()
    IrAHoja H_DOC_RUTA
End Sub
Public Sub IrClientes()
    IrAHoja H_CLIENTES
End Sub
Public Sub IrVehiculos()
    IrAHoja H_VEHICULOS
End Sub
Public Sub IrMaestra()
    IrAHoja H_MAESTRA
End Sub
Public Sub IrUbicaciones()
    IrAHoja H_UBICACIONES
End Sub
Public Sub IrBdClientes()
    IrAHoja H_BD_CLIENTES
End Sub
Public Sub IrBdPedidos()
    IrAHoja H_BD_PEDIDOS
End Sub
Public Sub IrParametros()
    IrAHoja H_PARAMETROS
End Sub
Public Sub IrBitacora()
    IrAHoja H_BITACORA
End Sub

Public Sub ActualizarPantalla()
    InvalidarMaestras
    AlActivar ActiveSheet.Name
End Sub

' ---- Eventos que reenvían los módulos de cada hoja ------------------------------------------
Public Sub AlActivar(ByVal nombre As String)
    If gOcupado Or gModoPrueba Then Exit Sub
    ' LibreOffice activa la hoja por su cuenta al agrupar filas: no repintar justo después de pintar
    If Abs(Timer - gHoraFinPintado) < 2 Then Exit Sub
    Select Case nombre
        Case H_INICIO: RenderInicio
        Case H_PEDIDOS: RenderPedidos
        Case H_CORTE: RenderCorte
        Case H_FACTURACION: RenderFacturacion
        Case H_PROGRAMACION: RenderProgramacion
        Case H_PENDIENTES: RenderPendientes
        Case H_PICKING: RenderPicking
        Case H_FORMATO_A: RenderFormatoA
        Case H_HISTORIAL: RenderHistorial
        Case H_COMERCIALIZADOS: RenderComercializados
        Case H_CONSOLIDADO: RenderConsolidado
        Case H_DOC_RUTA: RenderDocRuta
        Case H_CLIENTES: RenderClientes
        Case H_VEHICULOS: RenderVehiculos
    End Select
End Sub

Private Function FilaDatosDe(ByVal nombre As String) As Long
    Select Case nombre
        Case H_PEDIDOS: FilaDatosDe = FD_PEDIDOS
        Case H_PROGRAMACION: FilaDatosDe = FD_PROG
        Case H_PENDIENTES: FilaDatosDe = FD_PEND
        Case H_FORMATO_A: FilaDatosDe = FD_FA
        Case H_HISTORIAL: FilaDatosDe = FD_HIST
        Case H_CLIENTES: FilaDatosDe = FD_CLI
        Case H_VEHICULOS: FilaDatosDe = FD_VEH
        Case Else: FilaDatosDe = 0
    End Select
End Function

Public Sub AlDobleClic(ByVal ws As Worksheet, ByVal Target As Range, ByRef Cancel As Boolean)
    Dim fd As Long, k As String
    If gOcupado Then Exit Sub
    fd = FilaDatosDe(ws.Name)
    If fd = 0 Or Target.Column <> 1 Or Target.Row < fd Then Exit Sub
    If Target.Cells.Count > 1 Then Exit Sub
    k = Txt(ws.Cells(Target.Row, COL_CLAVE).Value)
    If ws.Name = H_VEHICULOS Then
        If Txt(ws.Cells(Target.Row, VE_TIPO()).Value) = "" Then Exit Sub
    ElseIf k = "" Or Left(k, 2) = "f|" Then
        Exit Sub
    End If
    Cancel = True
    Application.EnableEvents = False
    If ws.Name = H_PROGRAMACION And Left(k, 2) = "V|" Then
        MarcarPedidosDeVehiculo ws, Target.Row
    Else
        AlternarMarca Target
    End If
    Application.EnableEvents = True
    Select Case ws.Name
        Case H_PEDIDOS: ResumenSeleccionPedidos
        Case H_PROGRAMACION
            CargarPanelDesdePedido
            ActualizarAvisoCapacidad
    End Select
End Sub

Public Sub AlCambiar(ByVal ws As Worksheet, ByVal Target As Range)
    Dim c As String
    If ws.Name = H_MAESTRA Or ws.Name = H_BD_CLIENTES Or ws.Name = H_UBICACIONES Then InvalidarMaestras
    If gOcupado Then Exit Sub
    If Target.Cells.Count > 50 Then Exit Sub
    c = Replace(Target.Cells(1, 1).Address, "$", "")
    Select Case ws.Name
        Case H_PEDIDOS
            If c = "C6" Or c = "F6" Then
                RenderPedidos
            ElseIf Target.Column = 1 And Target.Row >= FD_PEDIDOS Then
                ResumenSeleccionPedidos
            End If
        Case H_CORTE
            If c = "C6" Then RenderCorte
        Case H_FACTURACION
            If c = "C6" Or c = "F6" Then RenderFacturacion
        Case H_PROGRAMACION
            If c = PG_TIPO Or c = PG_PLACA Or c = PG_CANT Or (Target.Column = 1 And Target.Row >= FD_PROG) Then
                Application.EnableEvents = False
                If c = PG_PLACA And Not EsNacionales() Then
                    ' Al elegir la placa se completa el tipo con el de la flota
                    CargarVehiculos
                    If VehiculoPorPlaca(ws.Range(PG_PLACA).Value) > 0 Then ws.Range(PG_TIPO).Value = V_tipo(VehiculoPorPlaca(ws.Range(PG_PLACA).Value))
                End If
                Application.EnableEvents = True
                CargarModelo
                ActualizarAvisoCapacidad
            End If
        Case H_PICKING
            If c = "C6" Then RenderPicking
        Case H_FORMATO_A
            If c = "K12" Then RenderFormatoA
        Case H_HISTORIAL
            If c = "C6" Then RenderHistorial
        Case H_COMERCIALIZADOS
            If c = "C6" Or c = "F6" Then RenderComercializados
        Case H_CONSOLIDADO
            If c = "C6" Then RenderConsolidado
        Case H_DOC_RUTA
            If c = "C6" Or c = "F6" Or c = "I6" Then RenderDocRuta
        Case H_CLIENTES
            If c = "F9" Then RenderClientes
        Case H_VEHICULOS
            If Target.Row >= FD_VEH And Target.Column > 1 Then PastillasVehiculos
    End Select
End Sub

' ---- INICIO ----------------------------------------------------------------------------------
Public Sub RenderInicio()
    Dim ws As Worksheet, i As Long, nSap As Long, prog As Long, atras As Long, peso As Double, vig As Long
    Dim act As Long, datos As Variant, docs As Collection, k As String
    Set ws = Hoja(H_INICIO)
    Congelar True
    On Error GoTo fin
    CargarModelo
    datos = LeerTabla(Hoja(H_BD_PEDIDOS), 2, SP_N, nSap)
    Set docs = New Collection
    For i = 1 To nSap
        k = Clave(datos(i, SP_DOC))
        If k <> "" And Not CTiene(docs, k) Then CPut docs, k, 1
    Next i
    For i = 1 To nP
        If P(i).placa <> "" Then prog = prog + 1
        peso = peso + P(i).peso
        If Not IsEmpty(P(i).creado) Then
            If P(i).creado < Date Then atras = atras + 1
        End If
    Next i
    For i = 1 To nFa
        If Not FaAnulado(i) Then vig = vig + 1
    Next i
    For i = 1 To nV
        If V_activo(i) Then act = act + 1
    Next i
    ws.Range("D2").Value = "Bienvenido Despacho: " & NombreUsuario()
    ws.Range("D19").Value = docs.Count
    ws.Range("F19").Value = nP
    ws.Range("H19").Value = prog
    ws.Range("J19").Value = nP - prog
    ws.Range("D23").Value = vig
    ws.Range("F23").Value = act
    ws.Range("H23").Value = peso
    ws.Range("J23").Value = atras
    ws.Range("D25").Value = "Actualizado: " & AhoraTexto()
fin:
    Congelar False
End Sub

' ---- VEHÍCULOS (flota) --------------------------------------------------------------------------
Public Sub RenderVehiculos()
    Dim ws As Worksheet, i As Long, f As Long, enUso As Long, j As Long, colUso As Long
    Set ws = Hoja(H_VEHICULOS)
    Congelar True
    On Error GoTo fin
    CargarModelo
    colUso = VE_ESTADO() + 1
    ws.Range(ws.Cells(FD_VEH, colUso), ws.Cells(FD_VEH + 300, colUso)).ClearContents
    For i = 1 To nV
        enUso = 0
        For j = 1 To nP
            If EsNacionales() Then
                If StrComp(P(j).tipoV, V_tipo(i), vbTextCompare) = 0 Then enUso = enUso + 1
            Else
                If P(j).placa = V_placa(i) Then enUso = enUso + 1
            End If
        Next j
        f = V_fila(i)
        ws.Cells(f, colUso).Value = enUso
        If V_activo(i) Then
            ws.Cells(f, VE_ESTADO()).Interior.Color = ColorHex("E8F5E9")
            ws.Cells(f, VE_ESTADO()).Font.Color = ColorHex("2E7D32")
        Else
            ws.Cells(f, VE_ESTADO()).Interior.Color = ColorHex("FEE2E2")
            ws.Cells(f, VE_ESTADO()).Font.Color = ColorHex("C62828")
        End If
    Next i
    PastillasVehiculos
fin:
    Congelar False
End Sub

Public Sub PastillasVehiculos()
    Dim ws As Worksheet, i As Long, act As Long
    Set ws = Hoja(H_VEHICULOS)
    CargarMargenes
    CargarVehiculos
    For i = 1 To nV
        If V_activo(i) Then act = act + 1
    Next i
    LimpiarPastillas ws
    Pastilla ws, 1, "Vehículos", FmtNum(CDbl(nV))
    Pastilla ws, 2, "Disponibles", FmtNum(CDbl(act)), "disponible"
    Pastilla ws, 3, "Inactivos", FmtNum(CDbl(nV - act)), IIf(nV - act > 0, "defectuoso", "total")
    If EsNacionales() Then
        Aviso ws, "En Nacionales la flota son TIPOS de vehículo sin placa: el número del camión se escribe a mano en Programación."
    Else
        Aviso ws, "Flota fija de Locales: cada vehículo con su placa. Carga útil = capacidad - margen de seguridad (ver PARÁMETROS)."
    End If
End Sub

Public Sub AgregarVehiculo()
    Dim ws As Worksheet, f As Long
    Set ws = Hoja(H_VEHICULOS)
    f = UltimaFila(ws, VE_TIPO()) + 1
    If f < FD_VEH Then f = FD_VEH
    If VE_PLACA() > 0 Then
        If UltimaFila(ws, VE_PLACA()) + 1 > f Then f = UltimaFila(ws, VE_PLACA()) + 1
    End If
    ws.Activate
    If VE_PLACA() > 0 Then ws.Cells(f, VE_PLACA()).Select Else ws.Cells(f, VE_TIPO()).Select
    ws.Cells(f, VE_ESTADO()).Value = "Disponible"
    Aviso ws, "Escriba los datos del vehículo en la fila " & f & ". El margen y la carga útil se calculan solos.", "ok"
End Sub

Public Sub EliminarVehiculo()
    Dim ws As Worksheet, f As Long, ult As Long, n As Long, cols As Variant, c As Long, i As Long, j As Long
    Dim datos() As Variant, quedan As Long, borrar As String, enUso As Long, colUso As Long, k As Long
    Set ws = Hoja(H_VEHICULOS)
    If VE_PLACA() > 0 Then cols = Array(VE_PLACA(), VE_TIPO(), VE_CAP(), VE_ESTADO()) Else cols = Array(VE_TIPO(), VE_CAP(), VE_ESTADO())
    colUso = VE_ESTADO() + 1
    ult = UltimaFila(ws, VE_TIPO())
    If VE_PLACA() > 0 Then
        If UltimaFila(ws, VE_PLACA()) > ult Then ult = UltimaFila(ws, VE_PLACA())
    End If
    For f = FD_VEH To ult
        If EstaMarcada(ws.Cells(f, 1).Value) Then
            n = n + 1
            If VE_PLACA() > 0 Then
                AgregarUnico borrar, Txt(ws.Cells(f, VE_PLACA()).Value)
            Else
                AgregarUnico borrar, Txt(ws.Cells(f, VE_TIPO()).Value)
            End If
            enUso = enUso + CLng(Num(ws.Cells(f, colUso).Value))
        End If
    Next f
    If n = 0 Then
        Msg "Marque con X (doble clic en la columna A) el vehículo que quiere eliminar.", vbExclamation
        Exit Sub
    End If
    If Msg("¿Eliminar " & n & " vehículo(s): " & Replace(borrar, vbLf, ", ") & "?" & _
           IIf(enUso > 0, vbLf & vbLf & "ATENCIÓN: hay " & enUso & " pedido(s) en el corte que lo usan.", ""), vbYesNo + vbExclamation) <> vbYes Then Exit Sub
    Congelar True
    ReDim datos(1 To ult - FD_VEH + 1, 0 To UBound(cols))
    For f = FD_VEH To ult
        If Not EstaMarcada(ws.Cells(f, 1).Value) Then
            quedan = quedan + 1
            For c = 0 To UBound(cols)
                datos(quedan, c) = ws.Cells(f, cols(c)).Value
            Next c
        End If
    Next f
    For f = FD_VEH To ult
        ws.Cells(f, 1).Value = ""
        For c = 0 To UBound(cols)
            ws.Cells(f, cols(c)).Value = ""
        Next c
        ws.Cells(f, colUso).Value = ""
    Next f
    For i = 1 To quedan
        For c = 0 To UBound(cols)
            ws.Cells(FD_VEH + i - 1, cols(c)).Value = datos(i, c)
        Next c
    Next i
    Congelar False
    Registrar "Vehículos", "Eliminar", Replace(borrar, vbLf, ", ")
    RenderVehiculos
End Sub

' ---- Mantenimiento del libro -----------------------------------------------------------------
Private Sub VaciarTabla(ByVal nombre As String, ByVal nCols As Long, Optional ByVal filaIni As Long = 2)
    Dim ws As Worksheet, ult As Long
    Set ws = Hoja(nombre)
    ult = UltimaFilaTabla(ws, nCols)
    If ult >= filaIni Then ws.Range(ws.Cells(filaIni, 1), ws.Cells(ult, nCols)).ClearContents
End Sub

Public Sub ReiniciarLibro()
    Dim r As Long
    r = Msg("Reiniciar el libro borra los movimientos: pedidos SAP, corte, programación, Formatos A y bitácora." & vbLf & vbLf & _
            "¿Borrar TAMBIÉN las maestras (productos, ubicaciones, clientes y vehículos)?" & vbLf & vbLf & _
            "Sí = borrar todo   ·   No = solo movimientos   ·   Cancelar = no borrar nada", vbYesNoCancel + vbExclamation, "Reiniciar libro")
    If r = vbCancel Then Exit Sub
    Congelar True
    InvalidarMaestras
    VaciarTabla H_BD_PEDIDOS, SP_N
    VaciarTabla H_BD_CORTE, CO_N
    VaciarTabla H_BD_PROG, PR_N
    VaciarTabla H_BD_FA, FA_N
    VaciarTabla H_BD_FA_DET, DT_N
    VaciarTabla H_BD_FA_PROD, FP_N
    VaciarTabla H_BITACORA, 5
    If r = vbYes Then
        VaciarTabla H_MAESTRA, MA_N
        VaciarTabla H_UBICACIONES, UB_N
        VaciarTabla H_BD_CLIENTES, CL_N
        With Hoja(H_VEHICULOS)
            .Range(.Cells(FD_VEH, 1), .Cells(FD_VEH + 300, VE_TIPO() + 1)).ClearContents
            .Range(.Cells(FD_VEH, VE_ESTADO()), .Cells(FD_VEH + 300, VE_ESTADO() + 1)).ClearContents
        End With
    End If
    Congelar False
    Registrar "Libro", "Reiniciar", IIf(r = vbYes, "Todo", "Solo movimientos")
    IrAHoja H_INICIO
    Msg "Libro reiniciado.", vbInformation
End Sub
