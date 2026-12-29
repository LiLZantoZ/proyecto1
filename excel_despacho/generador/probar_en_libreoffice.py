"""Abre un .xlsm en LibreOffice (sin pantalla), lista los módulos VBA que importó y, si se pide,
ejecuta macros y vuelca celdas. Sirve para comprobar que el vbaProject.bin generado es legible y
que el código corre, sin tener Excel a mano.

    python3 probar_en_libreoffice.py libro.xlsm [VBAProject.Modulo.Macro ...] [--celdas Hoja!A1:C5 ...]

Variables opcionales: GUARDAR_COMO=ruta.xlsx guarda el resultado; OCULTO=1 abre sin vista
(algunas macros de VBA necesitan la vista, por eso por defecto se abre con ella en modo headless).
"""
import os
import subprocess
import sys
import time

import uno
from com.sun.star.beans import PropertyValue


def prop(name, value):
    p = PropertyValue()
    p.Name, p.Value = name, value
    return p


def conectar():
    import tempfile
    perfil = uno.systemPathToFileUrl(os.path.join(tempfile.gettempdir(), "lo_perfil_despacho"))
    proc = subprocess.Popen(["soffice", "--headless", "--invisible", "--nologo", "--norestore",
                             "-env:UserInstallation=" + perfil,
                             "--accept=socket,host=localhost,port=2099;urp;"],
                            stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    local = uno.getComponentContext()
    resolver = local.ServiceManager.createInstanceWithContext("com.sun.star.bridge.UnoUrlResolver", local)
    for _ in range(60):
        try:
            ctx = resolver.resolve("uno:socket,host=localhost,port=2099;urp;StarOffice.ComponentContext")
            return proc, ctx
        except Exception:
            time.sleep(0.5)
    raise RuntimeError("LibreOffice no respondió")


def main():
    args = sys.argv[1:]
    ruta = os.path.abspath(args[0])
    macros, celdas, modo = [], [], "m"
    for a in args[1:]:
        if a == "--celdas":
            modo = "c"
            continue
        (macros if modo == "m" else celdas).append(a)

    proc, ctx = conectar()
    try:
        smgr = ctx.ServiceManager
        desktop = smgr.createInstanceWithContext("com.sun.star.frame.Desktop", ctx)
        doc = desktop.loadComponentFromURL(uno.systemPathToFileUrl(ruta), "_blank", 0,
                                           (prop("Hidden", os.environ.get("OCULTO") == "1"), prop("MacroExecutionMode", 4)))
        libs = doc.BasicLibraries
        for nombre in libs.ElementNames:
            libs.loadLibrary(nombre)
            lib = libs.getByName(nombre)
            print("Biblioteca", nombre, "->", ", ".join(lib.ElementNames))
        sp = doc.ScriptProvider
        for m in macros:
            if "." not in m:
                m = "Standard." + m
            try:
                sp.getScript("vnd.sun.star.script:%s?language=Basic&location=document" % m).invoke((), (), ())
                print("OK macro", m)
            except Exception as e:  # noqa
                print("ERROR macro", m, "->", getattr(e, "Message", e))
        for c in celdas:
            hoja, rango = c.split("!")
            sh = doc.Sheets.getByName(hoja)
            r = sh.getCellRangeByName(rango)
            for fila in r.DataArray:
                print(hoja, "|", " | ".join(str(x) for x in fila))
        if os.environ.get("GUARDAR_COMO"):
            doc.storeToURL(uno.systemPathToFileUrl(os.environ["GUARDAR_COMO"]),
                           (prop("FilterName", "Calc MS Excel 2007 XML"),))
        doc.close(True)
    finally:
        try:
            desktop.terminate()
        except Exception:
            pass
        time.sleep(1)
        proc.kill()


if __name__ == "__main__":
    main()
