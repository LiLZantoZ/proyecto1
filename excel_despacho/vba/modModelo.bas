Option Explicit
' =============================================================================================
'  modModelo — carga las tablas y calcula lo mismo que model_despacho.php:
'    · cajas = cantidad / unidades por caja; peso = cajas × peso bruto de la caja
'    · zona, municipio y barrio del cliente
'    · ubicación del SKU (primera estiba "Disponible", si no la primera)
'    · margen de seguridad y carga útil de cada vehículo
'    · programación, Formato A vigente y estado de cada pedido
' =============================================================================================

Public Type TLinea
    fila As Long            ' fila en BD CORTE
    ref As String
    parte As String
    creado As Variant       ' "Creado el" = fecha de liberación
    fechaDoc As Variant
    solic As String
    razon As String
    valor As Double
    asesor As String
    mat As String
    texto As String
    cant As Double
    lote As String
    cajas As Double
    peso As Double
    pesoCaja As Double
    upc As Double
    cpe As Double
    ean As String
    sinMaestra As Boolean
    ped As Long             ' índice del pedido (P) al que pertenece
End Type

Public Type TPedido
    ref As String
    parte As String
    codCli As String
    cliente As String       ' Nombre 2 del cliente o razón social del corte
    nombre1 As String
    zona As String
    municipio As String
    barrio As String
    vencimiento As String   ' nombre 2.2 del cliente
    creado As Variant
    fechaDoc As Variant
    asesor As String
    solic As String
    peso As Double
    cajas As Double
    valor As Double
    lineas As Long
    sinMaestra As Long
    progFila As Long        ' fila en BD PROGRAMACIÓN (0 = sin programar)
    tipoV As String
    placa As String
    cantVeh As Long
    consec As Long          ' 0 = sin consecutivo
    zonaDest As String
    dia As String
    cita As String
    obs As String
    faId As Long            ' Formato A vigente que lo incluye (0 = ninguno)
End Type

Public L() As TLinea
Public nL As Long
Public P() As TPedido
Public nP As Long
Public colPed As Collection       ' "ref|parte" -> índice en P

' Maestras en memoria
Public mArr As Variant, nMa As Long, colMat As Collection
Public cArr As Variant, nCl As Long, colCli As Collection
Public uArr As Variant, nUb As Long
Public colSku As Collection       ' sku -> grupo de ubicaciones
Public gPrimera() As Long, gDisp() As Long, gUnid() As Double, nGr As Long
' Vehículos
Public V_placa() As String, V_tipo() As String, V_cap() As Double, V_util() As Double, V_activo() As Boolean
Public V_fila() As Long, nV As Long
' Programación y Formato A
Public prArr As Variant, nPr As Long, colProg As Collection
Public faArr As Variant, nFa As Long, colFaId As Collection
Public dtArr As Variant, nDt As Long
Public fpArr As Variant, nFp As Long
Public colFaVig As Collection     ' "ref|parte" -> id del Formato A vigente
' Márgenes
Public mgTipo() As String, mgKg() As Double, nMg As Long, mgDef As Double
' Caché de las maestras (productos, clientes, ubicaciones): se leen de nuevo solo si cambiaron
Private gMaeOk As Boolean, gMaeFirma As String

Public Function ClavePed(ByVal ref As String, ByVal parte As String) As String
    ClavePed = Clave(ref) & "|" & UCase(Trim(parte))
End Function

' ---------------------------------------------------------------------------------------------
' Hace que la próxima carga vuelva a leer las maestras (se llama al editarlas o importarlas, y con «Actualizar»)
Public Sub InvalidarMaestras()
    gMaeOk = False
End Sub

' Filas usadas de las tres maestras: si alguien agrega o borra filas sin que salte el evento, se nota aquí
Private Function FirmaMaestras() As String
    FirmaMaestras = UltimaFilaTabla(Hoja(H_MAESTRA), MA_N) & "|" & UltimaFilaTabla(Hoja(H_BD_CLIENTES), CL_N) & "|" & _
                    UltimaFilaTabla(Hoja(H_UBICACIONES), UB_N)
End Function

Public Sub CargarMaestras()
    Dim i As Long, k As String, g As Long, firma As String
    ' Las maestras son las tablas grandes (miles de clientes): si no cambiaron desde la última vez, no se releen
    firma = FirmaMaestras()
    If gMaeOk And firma = gMaeFirma Then
        If Not (colMat Is Nothing) And Not (colCli Is Nothing) And Not (colSku Is Nothing) Then
            CargarMargenes
            CargarVehiculos
            Exit Sub
        End If
    End If
    gMaeOk = False
    ' Productos
    mArr = LeerTabla(Hoja(H_MAESTRA), 2, MA_N, nMa)
    Set colMat = New Collection
    For i = 1 To nMa
        k = Clave(mArr(i, MA_SKU))
        If k <> "" Then
            CAgregar colMat, k, i
        End If
    Next i
    ' Clientes
    cArr = LeerTabla(Hoja(H_BD_CLIENTES), 2, CL_N, nCl)
    Set colCli = New Collection
    For i = 1 To nCl
        k = Clave(cArr(i, CL_DEUDOR))
        If k <> "" Then
            CAgregar colCli, k, i
        End If
    Next i
    ' Ubicaciones por SKU
    uArr = LeerTabla(Hoja(H_UBICACIONES), 2, UB_N, nUb)
    Set colSku = New Collection
    nGr = 0
    ReDim gPrimera(0 To nUb + 1)
    ReDim gDisp(0 To nUb + 1)
    ReDim gUnid(0 To nUb + 1)
    For i = 1 To nUb
        k = Clave(uArr(i, UB_SKU))
        If k <> "" Then
            g = CGet(colSku, k)
            If g = 0 Then
                nGr = nGr + 1
                g = nGr
                CPut colSku, k, g
                gPrimera(g) = i
            End If
            If gDisp(g) = 0 And UCase(Txt(uArr(i, UB_ESTADO))) = "DISPONIBLE" Then gDisp(g) = i
            gUnid(g) = gUnid(g) + CajasEstiba(i) * UpcDe(k)
        End If
    Next i
    gMaeFirma = firma
    gMaeOk = True
    CargarMargenes
    CargarVehiculos
End Sub

' Cajas que hay en UNA estiba: completa = cajas por estiba de la maestra; parcial = lo anotado
Public Function CajasEstiba(ByVal i As Long) As Double
    Dim k As String, m As Long, completa As String
    completa = UCase(Txt(uArr(i, UB_COMPLETA)))
    If completa = "SI" Or completa = "SÍ" Or completa = "X" Or completa = "1" Then
        k = Clave(uArr(i, UB_SKU))
        m = CGet(colMat, k)
        If m > 0 Then CajasEstiba = Num(mArr(m, MA_CPE))
        If CajasEstiba = 0 Then CajasEstiba = Num(uArr(i, UB_CAJAS))
    Else
        CajasEstiba = Num(uArr(i, UB_CAJAS))
    End If
End Function

Public Function UpcDe(ByVal skuClave As String) As Double
    Dim m As Long
    m = CGet(colMat, skuClave)
    If m > 0 Then UpcDe = Num(mArr(m, MA_UPC))
End Function

' Índice en uArr de la ubicación que se usa para despachar ese SKU (0 = no tiene)
Public Function UbicacionElegida(ByVal sku As String) As Long
    Dim g As Long
    g = CGet(colSku, Clave(sku))
    If g = 0 Then Exit Function
    If gDisp(g) > 0 Then UbicacionElegida = gDisp(g) Else UbicacionElegida = gPrimera(g)
End Function

Public Function UbicacionTexto(ByVal sku As String) As String
    Dim u As Long
    u = UbicacionElegida(sku)
    If u = 0 Then Exit Function
    ' Pasillo numérico -> "PASILLO 10"; zona con nombre (comercializados en ZMEZANINE / ZMEZANINE 2) -> tal cual
    If Txt(uArr(u, UB_PASILLO)) = "" Then
    ElseIf IsNumeric(Txt(uArr(u, UB_PASILLO))) Then
        UbicacionTexto = "PASILLO " & Txt(uArr(u, UB_PASILLO))
    Else
        UbicacionTexto = UCase(Txt(uArr(u, UB_PASILLO)))
    End If
End Function

Public Function PosicionTexto(ByVal sku As String) As String
    Dim u As Long
    u = UbicacionElegida(sku)
    If u > 0 Then PosicionTexto = Txt(uArr(u, UB_POS))
End Function

Public Function PasilloDe(ByVal sku As String) As String
    Dim u As Long
    u = UbicacionElegida(sku)
    If u > 0 Then PasilloDe = Txt(uArr(u, UB_PASILLO))
End Function

Public Function VencimientoDe(ByVal sku As String) As Variant
    Dim u As Long
    u = UbicacionElegida(sku)
    If u > 0 Then VencimientoDe = AFecha(uArr(u, UB_FVENC)) Else VencimientoDe = Empty
End Function

Public Function UnidadesDisponibles(ByVal sku As String) As Double
    Dim g As Long
    g = CGet(colSku, Clave(sku))
    If g > 0 Then UnidadesDisponibles = gUnid(g)
End Function

Public Function TieneUbicacion(ByVal sku As String) As Boolean
    TieneUbicacion = CGet(colSku, Clave(sku)) > 0
End Function

' ---------------------------------------------------------------------------------------------
'  Clientes: nombre, zona, municipio y barrio (mismas reglas que la aplicación)
' ---------------------------------------------------------------------------------------------
Public Function FilaCliente(ByVal codigo As String) As Long
    FilaCliente = CGet(colCli, Clave(codigo))
End Function

Public Function ZonaCliente(ByVal c As Long) As String
    Dim z As String
    If c = 0 Then Exit Function
    z = Txt(cArr(c, CL_DENOM))
    If EsNacionales() Then
        ' En Nacionales la "zona" comercial NUTRIMENTI / COMODIN no dice a dónde va el camión:
        ' se usa la población y, si tampoco hay, el distrito.
        If z = "" Or InStr(1, z, "NUTRIMENTI", vbTextCompare) > 0 Or InStr(1, z, "COMODIN", vbTextCompare) > 0 _
           Or InStr(1, z, "COMODÍN", vbTextCompare) > 0 Then
            z = Txt(cArr(c, CL_POB))
            If z = "" Then z = Txt(cArr(c, CL_DIST))
        End If
    End If
    ZonaCliente = z
End Function

' "Nombre 1 - Nombre 2" (como en la tarjeta de Pedidos); si no está en la maestra, el de SAP
Public Function NombreClientePedidos(ByVal codigo As String, ByVal nombreSap As String) As String
    Dim c As Long, n1 As String, n2 As String
    c = FilaCliente(codigo)
    If c > 0 Then
        n1 = Txt(cArr(c, CL_N1))
        n2 = Txt(cArr(c, CL_N2))
        If n1 <> "" And n2 <> "" Then
            NombreClientePedidos = n1 & " - " & n2
        ElseIf n1 <> "" Then
            NombreClientePedidos = n1
        ElseIf n2 <> "" Then
            NombreClientePedidos = n2
        End If
    End If
    If NombreClientePedidos = "" Then NombreClientePedidos = nombreSap
End Function

' ---------------------------------------------------------------------------------------------
'  Márgenes de seguridad y vehículos
' ---------------------------------------------------------------------------------------------
Public Sub CargarMargenes()
    Dim ws As Worksheet, f As Long
    Set ws = Hoja(H_PARAMETROS)
    mgDef = Num(ws.Range(PAR_MARGEN_DEF).Value)
    If Txt(ws.Range(PAR_MARGEN_DEF).Value) = "" Then mgDef = 3000
    nMg = 0
    ReDim mgTipo(1 To 50)
    ReDim mgKg(1 To 50)
    f = PAR_FILA_MARGENES
    Do While Txt(ws.Cells(f, 2).Value) <> "" And nMg < 50
        nMg = nMg + 1
        mgTipo(nMg) = LCase(Txt(ws.Cells(f, 2).Value))
        mgKg(nMg) = Num(ws.Cells(f, 3).Value)
        f = f + 1
    Loop
End Sub

Public Function MargenTipo(ByVal tipo As String) As Double
    Dim i As Long
    tipo = LCase(Trim(tipo))
    For i = 1 To nMg
        If mgTipo(i) = tipo Then
            MargenTipo = mgKg(i)
            Exit Function
        End If
    Next i
    MargenTipo = mgDef
End Function

Public Function CargaUtil(ByVal capacidad As Double, ByVal tipo As String) As Double
    CargaUtil = capacidad - MargenTipo(tipo)
    If CargaUtil < 0 Then CargaUtil = 0
End Function

Public Sub CargarVehiculos()
    Dim ws As Worksheet, ult As Long, f As Long, cT As Long, cP As Long, est As String
    Set ws = Hoja(H_VEHICULOS)
    cT = VE_TIPO()
    cP = VE_PLACA()
    ult = UltimaFila(ws, cT)
    nV = 0
    ReDim V_placa(0 To 0): ReDim V_tipo(0 To 0): ReDim V_cap(0 To 0): ReDim V_util(0 To 0)
    ReDim V_activo(0 To 0): ReDim V_fila(0 To 0)
    If ult < FD_VEH Then Exit Sub
    ReDim V_placa(1 To ult): ReDim V_tipo(1 To ult): ReDim V_cap(1 To ult): ReDim V_util(1 To ult)
    ReDim V_activo(1 To ult): ReDim V_fila(1 To ult)
    For f = FD_VEH To ult
        If Txt(ws.Cells(f, cT).Value) <> "" Then
            nV = nV + 1
            V_fila(nV) = f
            V_tipo(nV) = Txt(ws.Cells(f, cT).Value)
            If cP > 0 Then V_placa(nV) = NormPlaca(ws.Cells(f, cP).Value)
            V_cap(nV) = Num(ws.Cells(f, VE_CAP()).Value)
            V_util(nV) = CargaUtil(V_cap(nV), V_tipo(nV))
            est = UCase(Txt(ws.Cells(f, VE_ESTADO()).Value))
            V_activo(nV) = (est = "" Or est = "DISPONIBLE" Or est = "ACTIVO")
        End If
    Next f
End Sub

Public Function VehiculoPorPlaca(ByVal placa As String) As Long
    Dim i As Long
    placa = NormPlaca(placa)
    If placa = "" Then Exit Function
    For i = 1 To nV
        If V_placa(i) = placa Then
            VehiculoPorPlaca = i
            Exit Function
        End If
    Next i
End Function

Public Function VehiculoPorTipo(ByVal tipo As String) As Long
    Dim i As Long
    For i = 1 To nV
        If StrComp(V_tipo(i), Trim(tipo), vbTextCompare) = 0 Then
            VehiculoPorTipo = i
            Exit Function
        End If
    Next i
End Function

' Carga útil del vehículo de un pedido programado (Locales: por placa; Nacionales: por tipo)
Public Function UtilDePedido(ByVal i As Long) As Double
    Dim v As Long
    If EsNacionales() Then
        v = VehiculoPorTipo(P(i).tipoV)
    Else
        v = VehiculoPorPlaca(P(i).placa)
        If v = 0 Then v = VehiculoPorTipo(P(i).tipoV)
    End If
    If v > 0 Then UtilDePedido = V_util(v)
End Function

' Vehículo más pequeño (activo) en el que cabe el peso; 0 = ninguno alcanza
Public Function VehiculoRecomendado(ByVal peso As Double) As Long
    Dim i As Long, mejor As Long
    For i = 1 To nV
        If V_activo(i) And V_util(i) >= peso Then
            If mejor = 0 Then
                mejor = i
            ElseIf V_util(i) < V_util(mejor) Then
                mejor = i
            End If
        End If
    Next i
    VehiculoRecomendado = mejor
End Function

Public Function TextoRecomendacion(ByVal peso As Double) As String
    Dim v As Long
    If peso <= 0 Then Exit Function
    v = VehiculoRecomendado(peso)
    If v = 0 Then
        TextoRecomendacion = "No entra en un solo vehículo: hay que dividirlo en Programación."
    Else
        TextoRecomendacion = "Vehículo recomendado: " & V_tipo(v)
        If V_placa(v) <> "" Then TextoRecomendacion = TextoRecomendacion & " (" & V_placa(v) & ")"
        TextoRecomendacion = TextoRecomendacion & " — carga útil " & FmtKg(V_util(v))
    End If
End Function

' Aviso de capacidad del modal de transporte
Public Function AvisoCapacidad(ByVal peso As Double, ByVal util As Double, ByVal cantVeh As Long, _
                               ByRef cabe As Boolean) As String
    Dim total As Double, n As Long
    If cantVeh < 1 Then cantVeh = 1
    total = util * cantVeh
    If util <= 0 Then
        cabe = True
        AvisoCapacidad = "Elija un vehículo para ver si el pedido entra."
        Exit Function
    End If
    If peso <= total Then
        cabe = True
        AvisoCapacidad = "Entra: " & FmtKg(peso) & " de " & FmtKg(total) & " utilizables (capacidad menos margen de seguridad)."
    Else
        cabe = False
        n = -Int(-peso / util)
        AvisoCapacidad = "No entra: " & FmtKg(peso) & " y el vehículo admite " & FmtKg(total) & _
                         ". Hacen falta " & n & " vehículos, o partir el pedido en " & n & " envíos (botón Dividir pedido)."
    End If
End Function

' Clase de vehículo que se imprime: Nacionales = TIPO NÚMERO ZONA en mayúsculas; Locales = placa
Public Function ClaseVehiculo(ByVal tipo As String, ByVal placa As String, ByVal zona As String) As String
    Dim s As String
    If Not EsNacionales() Then
        ClaseVehiculo = placa
        Exit Function
    End If
    If Trim(tipo) <> "" Then s = Trim(tipo)
    If Trim(placa) <> "" Then s = Trim(s & " " & Trim(placa))
    If Trim(zona) <> "" Then s = Trim(s & " " & Trim(zona))
    ClaseVehiculo = UCase(s)
End Function

Public Function ClaseDePedido(ByVal i As Long) As String
    ClaseDePedido = ClaseVehiculo(P(i).tipoV, P(i).placa, P(i).zonaDest)
End Function

' ---------------------------------------------------------------------------------------------
'  Programación y Formato A
' ---------------------------------------------------------------------------------------------
Public Sub CargarProgramacion()
    Dim i As Long, k As String
    prArr = LeerTabla(Hoja(H_BD_PROG), 2, PR_N, nPr)
    Set colProg = New Collection
    For i = 1 To nPr
        k = ClavePed(Txt(prArr(i, PR_REF)), Txt(prArr(i, PR_PARTE)))
        If Txt(prArr(i, PR_REF)) <> "" Then CPut colProg, k, i
    Next i
End Sub

Public Sub CargarFormatosA()
    Dim i As Long, id As Long, f As Long
    faArr = LeerTabla(Hoja(H_BD_FA), 2, FA_N, nFa)
    dtArr = LeerTabla(Hoja(H_BD_FA_DET), 2, DT_N, nDt)
    fpArr = LeerTabla(Hoja(H_BD_FA_PROD), 2, FP_N, nFp)
    Set colFaId = New Collection
    Set colFaVig = New Collection
    For i = 1 To nFa
        id = CLng(Num(faArr(i, FA_ID)))
        If id > 0 Then CPut colFaId, CStr(id), i
    Next i
    For i = 1 To nDt
        id = CLng(Num(dtArr(i, DT_ID)))
        f = CGet(colFaId, CStr(id))
        If f > 0 Then
            If Not FaAnulado(f) Then CPut colFaVig, ClavePed(Txt(dtArr(i, DT_REF)), Txt(dtArr(i, DT_PARTE))), id
        End If
    Next i
End Sub

Public Function FaAnulado(ByVal f As Long) As Boolean
    Dim s As String
    s = UCase(Txt(faArr(f, FA_ANULADO)))
    FaAnulado = (s = "SI" Or s = "SÍ")
End Function

' ¿Algún Formato A vigente incluye este documento (en cualquiera de sus partes)?
Public Function DocConFaVigente(ByVal ref As String) As Boolean
    Dim i As Long, f As Long
    For i = 1 To nDt
        If Clave(dtArr(i, DT_REF)) = Clave(ref) Then
            f = CGet(colFaId, CStr(CLng(Num(dtArr(i, DT_ID)))))
            If f > 0 Then
                If Not FaAnulado(f) Then
                    DocConFaVigente = True
                    Exit Function
                End If
            End If
        End If
    Next i
End Function

Public Function SiguienteIdFa() As Long
    Dim i As Long, m As Long
    For i = 1 To nFa
        If Num(faArr(i, FA_ID)) > m Then m = CLng(Num(faArr(i, FA_ID)))
    Next i
    SiguienteIdFa = m + 1
End Function

' ---------------------------------------------------------------------------------------------
'  Corte: líneas calculadas y pedidos (documento + parte)
' ---------------------------------------------------------------------------------------------
Public Sub CargarModelo()
    Dim ws As Worksheet, datos As Variant, n As Long, i As Long, k As String, ip As Long
    Dim m As Long, c As Long, pf As Long
    CargarMaestras
    CargarProgramacion
    CargarFormatosA
    Set ws = Hoja(H_BD_CORTE)
    datos = LeerTabla(ws, 2, CO_N, n)
    nL = 0: nP = 0
    ReDim L(1 To n + 1)
    ReDim P(1 To n + 1)
    Set colPed = New Collection
    For i = 1 To n
        If Txt(datos(i, CO_REF)) <> "" Then
            nL = nL + 1
            With L(nL)
                .fila = i + 1
                .ref = Txt(datos(i, CO_REF))
                .parte = UCase(Txt(datos(i, CO_PARTE)))
                .creado = AFecha(datos(i, CO_CREADO))
                .fechaDoc = AFecha(datos(i, CO_FECHADOC))
                .solic = Txt(datos(i, CO_SOLIC))
                .razon = Txt(datos(i, CO_RAZON))
                .valor = Num(datos(i, CO_VALOR))
                .asesor = Txt(datos(i, CO_ASESOR))
                .mat = Txt(datos(i, CO_MAT))
                .texto = Txt(datos(i, CO_TEXTO))
                .cant = Num(datos(i, CO_CANT))
                .lote = Txt(datos(i, CO_LOTE))
                m = CGet(colMat, Clave(.mat))
                If m > 0 Then
                    .upc = Num(mArr(m, MA_UPC))
                    .cpe = Num(mArr(m, MA_CPE))
                    .pesoCaja = Num(mArr(m, MA_PESOCAJA))
                    .ean = Txt(mArr(m, MA_EAN))
                    If .texto = "" Then .texto = Txt(mArr(m, MA_TEXTO))
                End If
                If m = 0 Or .upc <= 0 Then
                    .sinMaestra = True
                    .cajas = 0
                    .peso = 0
                Else
                    .cajas = .cant / .upc
                    .peso = .cajas * .pesoCaja
                End If
                k = ClavePed(.ref, .parte)
            End With
            ip = CGet(colPed, k)
            If ip = 0 Then
                nP = nP + 1
                ip = nP
                CPut colPed, k, ip
                With P(ip)
                    .ref = L(nL).ref
                    .parte = L(nL).parte
                    .codCli = L(nL).solic
                    .creado = L(nL).creado
                    .fechaDoc = L(nL).fechaDoc
                    .asesor = L(nL).asesor
                    .solic = L(nL).solic
                    c = FilaCliente(.codCli)
                    If c > 0 Then
                        .cliente = Txt(cArr(c, CL_N2))
                        .nombre1 = Txt(cArr(c, CL_N1))
                        .zona = ZonaCliente(c)
                        .municipio = Txt(cArr(c, CL_POB))
                        .barrio = Txt(cArr(c, CL_DIST))
                        .vencimiento = Txt(cArr(c, CL_N22))
                    End If
                    If .cliente = "" Then .cliente = L(nL).razon
                    If .nombre1 = "" Then .nombre1 = L(nL).razon
                    pf = CGet(colProg, k)
                    .progFila = pf
                    If pf > 0 Then
                        .tipoV = Txt(prArr(pf, PR_TIPO))
                        .placa = NormPlaca(prArr(pf, PR_PLACA))
                        .cantVeh = CLng(Num(prArr(pf, PR_CANT)))
                        .consec = CLng(Num(prArr(pf, PR_CONSEC)))
                        .zonaDest = Txt(prArr(pf, PR_ZONA))
                        .dia = Txt(prArr(pf, PR_DIA))
                        .cita = Txt(prArr(pf, PR_CITA))
                        .obs = Txt(prArr(pf, PR_OBS))
                    End If
                    .faId = CGet(colFaVig, k)
                End With
            End If
            L(nL).ped = ip
            With P(ip)
                .peso = .peso + L(nL).peso
                .cajas = .cajas + L(nL).cajas
                .valor = .valor + L(nL).valor
                .lineas = .lineas + 1
                If L(nL).sinMaestra Then .sinMaestra = .sinMaestra + 1
            End With
        End If
    Next i
End Sub

Public Function PedidoProgramado(ByVal i As Long) As Boolean
    PedidoProgramado = (P(i).placa <> "")
End Function

' ¿El documento (cualquier parte) está en el corte?
Public Function DocEnCorte(ByVal ref As String) As Boolean
    Dim i As Long, k As String
    k = Clave(ref)
    For i = 1 To nP
        If Clave(P(i).ref) = k Then
            DocEnCorte = True
            Exit Function
        End If
    Next i
End Function

' Clave de orden general: zona, barrio, documento, parte
Public Function ClaveOrdenPedido(ByVal i As Long) As String
    ClaveOrdenPedido = ClaveOrden(P(i).zona) & ClaveOrden(P(i).barrio) & ClaveOrden(Rellenar(Num(P(i).ref), 15) & P(i).ref) & P(i).parte
End Function

' Lista de placas con pedidos programados en el corte (separadas por vbLf, en orden)
Public Function PlacasProgramadas() As String
    Dim i As Long, s As String
    For i = 1 To nP
        If P(i).placa <> "" Then AgregarUnico s, P(i).placa
    Next i
    PlacasProgramadas = s
End Function

' Primer pedido de una placa (para leer su tipo y zona)
Public Function PrimerPedidoDePlaca(ByVal placa As String) As Long
    Dim i As Long
    For i = 1 To nP
        If P(i).placa = placa Then
            PrimerPedidoDePlaca = i
            Exit Function
        End If
    Next i
End Function

' Texto con el que se muestra el vehículo de una placa
Public Function EtiquetaPlaca(ByVal placa As String) As String
    Dim i As Long
    i = PrimerPedidoDePlaca(placa)
    If i = 0 Then
        EtiquetaPlaca = placa
    ElseIf EsNacionales() Then
        EtiquetaPlaca = ClaseDePedido(i)
    Else
        EtiquetaPlaca = placa
        If P(i).tipoV <> "" Then EtiquetaPlaca = placa & " · " & P(i).tipoV
    End If
End Function

' ---------------------------------------------------------------------------------------------
'  Listas para los desplegables (hoja LISTAS, rangos con nombre dinámicos)
'  A Tipos de vehículo | B Placas activas | C Placas programadas | D Zonas usadas | E Días
'  F Citas usadas | G Documentos de ruta | H Estados | I Sí/No | J Carga | K Carrocería
' ---------------------------------------------------------------------------------------------
Public Sub ActualizarListas()
    Dim ws As Worksheet, i As Long, s As String, arr() As String, d As Date
    Dim tipos As String, placas As String, zonas As String, citas As String
    Set ws = Hoja(H_LISTAS)
    ws.Range("A2:F400").ClearContents
    For i = 1 To nV
        If V_activo(i) Then
            AgregarUnico tipos, V_tipo(i)
            If V_placa(i) <> "" Then AgregarUnico placas, V_placa(i)
        End If
    Next i
    EscribirLista ws, 1, tipos
    EscribirLista ws, 2, placas
    EscribirLista ws, 3, PlacasProgramadas()
    For i = 1 To nPr
        AgregarUnico zonas, Txt(prArr(i, PR_ZONA))
        AgregarUnico citas, Txt(prArr(i, PR_CITA))
    Next i
    EscribirLista ws, 4, zonas
    s = ""
    For i = 0 To 9
        d = Date + i
        AgregarUnico s, DiaProyectadoTexto(d)
    Next i
    EscribirLista ws, 5, s
    EscribirLista ws, 6, citas
End Sub

Private Sub EscribirLista(ByVal ws As Worksheet, ByVal col As Long, ByVal lista As String)
    Dim arr() As String, i As Long
    If lista = "" Then Exit Sub
    arr = Split(lista, vbLf)
    For i = 0 To UBound(arr)
        If i < 398 Then
            ws.Cells(i + 2, col).NumberFormat = "@"
            ws.Cells(i + 2, col).Value = arr(i)
        End If
    Next i
End Sub
