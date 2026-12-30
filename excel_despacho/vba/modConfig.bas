Option Explicit
' =============================================================================================
'  modConfig — tipo de despacho de ESTE libro, nombres de hojas y columnas de las tablas.
'  El constructor reemplaza {{TIPO}} por "Nacionales" o "Locales".
' =============================================================================================

Public Const TIPO_DESPACHO As String = "{{TIPO}}"

' ---- Pantallas --------------------------------------------------------------------------------
Public Const H_INICIO As String = "INICIO"
Public Const H_PEDIDOS As String = "PEDIDOS"
Public Const H_CORTE As String = "CORTE"
Public Const H_FACTURACION As String = "FACTURACIÓN"
Public Const H_PROGRAMACION As String = "PROGRAMACIÓN"
Public Const H_PENDIENTES As String = "PENDIENTES"
Public Const H_PICKING As String = "PICKING"
Public Const H_FORMATO_P As String = "FORMATO P"
Public Const H_FORMATO_A As String = "FORMATO A"
Public Const H_HOJA_FA As String = "HOJA FORMATO A"
Public Const H_HISTORIAL As String = "HISTORIAL"
Public Const H_CONSOLIDADO As String = "CONSOLIDADO"
Public Const H_DOC_RUTA As String = "DOCUMENTOS DE RUTA"
Public Const H_CLIENTES As String = "CLIENTES"
Public Const H_COMERCIALIZADOS As String = "COMERCIALIZADOS"
Public Const H_VEHICULOS As String = "VEHÍCULOS"
' ---- Datos --------------------------------------------------------------------------------------
Public Const H_MAESTRA As String = "MAESTRA PRODUCTOS"
Public Const H_UBICACIONES As String = "UBICACIONES"
Public Const H_BD_CLIENTES As String = "BD CLIENTES"
Public Const H_BD_PEDIDOS As String = "BD PEDIDOS SAP"
Public Const H_BD_CORTE As String = "BD CORTE"
Public Const H_BD_PROG As String = "BD PROGRAMACIÓN"
Public Const H_BD_FA As String = "BD FORMATO A"
Public Const H_BD_FA_DET As String = "BD FA DETALLE"
Public Const H_BD_FA_PROD As String = "BD FA PRODUCTOS"
Public Const H_BITACORA As String = "BITÁCORA"
Public Const H_PARAMETROS As String = "PARÁMETROS"
Public Const H_LISTAS As String = "LISTAS"

' ---- Parámetros -------------------------------------------------------------------------------
Public Const PAR_USUARIO As String = "C5"
Public Const PAR_MARGEN_DEF As String = "C6"
Public Const PAR_CLAVE_VACIAR As String = "C7"
Public Const PAR_FILA_MARGENES As Long = 12     ' tabla Tipo | Margen desde B12:C12

' ---- Fila donde empiezan los datos en cada pantalla (encabezado = fila anterior) --------------
Public Const FD_PEDIDOS As Long = 9
Public Const FD_CORTE As Long = 9
Public Const FD_FACT As Long = 10
Public Const FD_PROG As Long = 15
Public Const FD_PEND As Long = 9
Public Const FD_PICK As Long = 9
Public Const FD_FA As Long = 15
Public Const FD_HIST As Long = 9
Public Const FD_CONS As Long = 9
Public Const FD_COM As Long = 9
Public Const FD_RUTA As Long = 9
Public Const FD_CLI As Long = 12
Public Const FD_VEH As Long = 9

' ---- BD PEDIDOS SAP (21 columnas, mismo orden que el Excel que exporta SAP) --------------------
Public Const SP_NUMPED As Long = 1
Public Const SP_FECHA As Long = 2
Public Const SP_CLASE As Long = 3
Public Const SP_DOC As Long = 4
Public Const SP_CREADOPOR As Long = 5
Public Const SP_SOLIC As Long = 6
Public Const SP_NOMBRE As Long = 7
Public Const SP_MONEDA As Long = 8
Public Const SP_MAT As Long = 9
Public Const SP_DENOM As Long = 10
Public Const SP_CANT As Long = 11
Public Const SP_PRECIO As Long = 12
Public Const SP_TOTAL As Long = 13
Public Const SP_MOTIVO As Long = 14
Public Const SP_CREADOEL As Long = 15
Public Const SP_HORA As Long = 16
Public Const SP_ESTADO As Long = 17
Public Const SP_CANAL As Long = 18
Public Const SP_CONDPAGO As Long = 19
Public Const SP_AGOTADO As Long = 20
Public Const SP_ASESOR As Long = 21
Public Const SP_N As Long = 21

' ---- BD CORTE ------------------------------------------------------------------------------------
Public Const CO_REF As Long = 1
Public Const CO_PARTE As Long = 2
Public Const CO_CREADO As Long = 3
Public Const CO_FECHADOC As Long = 4
Public Const CO_SOLIC As Long = 5
Public Const CO_RAZON As Long = 6
Public Const CO_VALOR As Long = 7
Public Const CO_ASESOR As Long = 8
Public Const CO_MAT As Long = 9
Public Const CO_TEXTO As Long = 10
Public Const CO_CANT As Long = 11
Public Const CO_LOTE As Long = 12
Public Const CO_FCARGA As Long = 13
Public Const CO_N As Long = 13

' ---- BD PROGRAMACIÓN ----------------------------------------------------------------------------
Public Const PR_REF As Long = 1
Public Const PR_PARTE As Long = 2
Public Const PR_TIPO As Long = 3
Public Const PR_PLACA As Long = 4
Public Const PR_CANT As Long = 5
Public Const PR_CONSEC As Long = 6
Public Const PR_ZONA As Long = 7
Public Const PR_DIA As Long = 8
Public Const PR_CITA As Long = 9
Public Const PR_OBS As Long = 10
Public Const PR_FECHA As Long = 11
Public Const PR_N As Long = 11

' ---- BD FORMATO A --------------------------------------------------------------------------------
Public Const FA_ID As Long = 1
Public Const FA_PLACA As Long = 2
Public Const FA_TIPO As Long = 3
Public Const FA_ZONA As Long = 4
Public Const FA_CONDUCTOR As Long = 5
Public Const FA_EMPRESA As Long = 6
Public Const FA_PROCESO As Long = 7
Public Const FA_AUDITOR As Long = 8
Public Const FA_FPROG As Long = 9
Public Const FA_FCARGUE As Long = 10
Public Const FA_HINI As Long = 11
Public Const FA_HFIN As Long = 12
Public Const FA_HDESP As Long = 13
Public Const FA_TCARGA As Long = 14
Public Const FA_CARROC As Long = 15
Public Const FA_PRECINTOS As Long = 16
Public Const FA_TENT As Long = 17
Public Const FA_TSAL As Long = 18
Public Const FA_MUELLE As Long = 19
Public Const FA_OBS As Long = 20
Public Const FA_FREG As Long = 21
Public Const FA_ANULADO As Long = 22
Public Const FA_FANUL As Long = 23
Public Const FA_N As Long = 23

' ---- BD FA DETALLE ------------------------------------------------------------------------------
Public Const DT_ID As Long = 1
Public Const DT_REF As Long = 2
Public Const DT_PARTE As Long = 3
Public Const DT_CONSEC As Long = 4
Public Const DT_CODCLI As Long = 5
Public Const DT_CLIENTE As Long = 6
Public Const DT_DESTINO As Long = 7
Public Const DT_PESO As Long = 8
Public Const DT_CAJAS As Long = 9
Public Const DT_N As Long = 9

' ---- BD FA PRODUCTOS ----------------------------------------------------------------------------
Public Const FP_ID As Long = 1
Public Const FP_REF As Long = 2
Public Const FP_PARTE As Long = 3
Public Const FP_CONSEC As Long = 4
Public Const FP_MAT As Long = 5
Public Const FP_EAN As Long = 6
Public Const FP_TEXTO As Long = 7
Public Const FP_LOTE As Long = 8
Public Const FP_FVENC As Long = 9
Public Const FP_UBIC As Long = 10
Public Const FP_UNID As Long = 11
Public Const FP_CAJAS As Long = 12
Public Const FP_CEST As Long = 13
Public Const FP_CSAL As Long = 14
Public Const FP_N As Long = 14

' ---- MAESTRA PRODUCTOS ---------------------------------------------------------------------------
Public Const MA_SKU As Long = 1
Public Const MA_TEXTO As Long = 2
Public Const MA_EAN As Long = 3
Public Const MA_UPC As Long = 4
Public Const MA_CPE As Long = 5
Public Const MA_PESOCAJA As Long = 6
Public Const MA_PESONETO As Long = 7
Public Const MA_N As Long = 7

' ---- UBICACIONES (estibas en bodega) -------------------------------------------------------------
Public Const UB_POS As Long = 1
Public Const UB_PASILLO As Long = 2
Public Const UB_SKU As Long = 3
Public Const UB_LOTE As Long = 4
Public Const UB_FVENC As Long = 5
Public Const UB_COMPLETA As Long = 6
Public Const UB_CAJAS As Long = 7
Public Const UB_ESTADO As Long = 8
Public Const UB_N As Long = 8

' ---- BD CLIENTES (mismas columnas que la maestra de deudores de SAP) ----------------------------
Public Const CL_DEUDOR As Long = 1
Public Const CL_SOC As Long = 2
Public Const CL_ORG As Long = 3
Public Const CL_CTA As Long = 4
Public Const CL_NIF As Long = 5
Public Const CL_N1 As Long = 6
Public Const CL_N2 As Long = 7
Public Const CL_N22 As Long = 8
Public Const CL_N3 As Long = 9
Public Const CL_N4 As Long = 10
Public Const CL_CALLE As Long = 11
Public Const CL_POB As Long = 12
Public Const CL_DIST As Long = 13
Public Const CL_TEL As Long = 14
Public Const CL_TELETEX As Long = 15
Public Const CL_CONCEPTO As Long = 16
Public Const CL_OFICINA As Long = 17
Public Const CL_ZTRANSP As Long = 18
Public Const CL_DENOM As Long = 19
Public Const CL_N As Long = 19

' ---- VEHÍCULOS (pantalla editable; encabezado en la fila 8) ---------------------------------------
'  Locales:    A Sel | B Placa | C Tipo | D Capacidad | E Margen | F Carga útil | G Estado
'  Nacionales: A Sel | B Tipo  | C Capacidad | D Margen | E Carga útil | F Estado
Public Function VE_PLACA() As Long
    If EsNacionales() Then VE_PLACA = 0 Else VE_PLACA = 2
End Function
Public Function VE_TIPO() As Long
    If EsNacionales() Then VE_TIPO = 2 Else VE_TIPO = 3
End Function
Public Function VE_CAP() As Long
    VE_CAP = VE_TIPO() + 1
End Function
Public Function VE_ESTADO() As Long
    VE_ESTADO = VE_TIPO() + 4
End Function

Public Function EsNacionales() As Boolean
    EsNacionales = (TIPO_DESPACHO = "Nacionales")
End Function
