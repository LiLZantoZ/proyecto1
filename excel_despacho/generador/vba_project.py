"""Genera un vbaProject.bin (proyecto VBA de Excel) a partir de código fuente, sin Excel.

Implementa lo mínimo de dos especificaciones públicas de Microsoft:
  * [MS-CFB]  Compound File Binary Format: el contenedor (un "sistema de archivos" OLE).
  * [MS-OVBA] Office VBA File Format: el stream `dir`, `_VBA_PROJECT`, `PROJECT`, `PROJECTwm`
              y la compresión RLE con que se guarda el código de cada módulo.

El truco que lo hace posible es que `_VBA_PROJECT` se escribe con la versión 0xFFFF: eso le dice
a Excel que NO hay código compilado (PerformanceCache) y que debe compilar desde el fuente al
abrir el libro. Así no hace falta reproducir el p-code, que no está documentado.
"""
import random
import struct
import uuid

CODEPAGE = 1252
ENCODING = "cp1252"


# ---------------------------------------------------------------------------------------------
# [MS-OVBA] 2.4.1 Compresión
# ---------------------------------------------------------------------------------------------
def _copy_token_help(diff):
    bit_count = max((diff - 1).bit_length(), 4)
    length_mask = 0xFFFF >> bit_count
    max_length = length_mask + 3
    return bit_count, max_length


def _compress_chunk(chunk):
    out = bytearray()
    n = len(chunk)
    pos = 0
    index = {}
    while pos < n:
        flag_pos = len(out)
        out.append(0)
        flags = 0
        for bit in range(8):
            if pos >= n:
                break
            best_len, best_off = 0, 0
            if pos > 0 and pos + 3 <= n:
                bit_count, max_len = _copy_token_help(pos)
                max_len = min(max_len, n - pos)
                key = chunk[pos:pos + 3]
                for cand in reversed(index.get(key, [])[-48:]):
                    off = pos - cand
                    if off > (1 << bit_count):
                        continue
                    ln = 0
                    while ln < max_len and chunk[cand + ln] == chunk[pos + ln]:
                        ln += 1
                    if ln > best_len:
                        best_len, best_off = ln, off
                        if ln == max_len:
                            break
            if best_len >= 3:
                bit_count, _ = _copy_token_help(pos)
                token = ((best_off - 1) << (16 - bit_count)) | (best_len - 3)
                out += struct.pack("<H", token)
                flags |= 1 << bit
                step = best_len
            else:
                out.append(chunk[pos])
                step = 1
            for k in range(pos, min(pos + step, n - 2)):
                index.setdefault(chunk[k:k + 3], []).append(k)
            pos += step
        out[flag_pos] = flags
    return bytes(out)


def compress(data):
    out = bytearray([0x01])
    for start in range(0, len(data), 4096):
        chunk = data[start:start + 4096]
        comp = _compress_chunk(chunk)
        if len(comp) <= 4096 or len(chunk) < 4096:
            size = len(comp) + 2
            header = ((size - 3) & 0x0FFF) | 0x3000 | 0x8000
            out += struct.pack("<H", header) + comp
        else:  # trozo crudo: solo válido con 4096 bytes exactos
            out += struct.pack("<H", 0x3FFF & 0x7FFF) + chunk
    return bytes(out)


def decompress(data):
    """Solo para verificar lo que se comprime (ida y vuelta)."""
    assert data[0] == 1
    pos = 1
    out = bytearray()
    while pos < len(data):
        header = struct.unpack_from("<H", data, pos)[0]
        pos += 2
        size = (header & 0x0FFF) + 3
        end = pos + size - 2
        start = len(out)
        if not header & 0x8000:
            out += data[pos:pos + 4096]
            pos += 4096
            continue
        while pos < end:
            flags = data[pos]
            pos += 1
            for bit in range(8):
                if pos >= end:
                    break
                if flags & (1 << bit):
                    token = struct.unpack_from("<H", data, pos)[0]
                    pos += 2
                    bit_count, _ = _copy_token_help(len(out) - start)
                    length = (token & (0xFFFF >> bit_count)) + 3
                    offset = (token >> (16 - bit_count)) + 1
                    for _ in range(length):
                        out.append(out[-offset])
                else:
                    out.append(data[pos])
                    pos += 1
    return bytes(out)


# ---------------------------------------------------------------------------------------------
# [MS-OVBA] 2.4.3 "Data Encryption" de CMG / DPB / GC del stream PROJECT
# ---------------------------------------------------------------------------------------------
def _encrypt(project_id, data, seed=None):
    seed = random.randint(0, 255) if seed is None else seed
    version = 2
    proj_key = sum(project_id.encode(ENCODING)) & 0xFF
    version_enc = seed ^ version
    proj_key_enc = seed ^ proj_key
    out = bytearray([seed, version_enc, proj_key_enc])
    unenc1, enc1, enc2 = proj_key, proj_key_enc, version_enc

    def emit(byte):
        nonlocal unenc1, enc1, enc2
        b = byte ^ ((enc2 + unenc1) & 0xFF)
        out.append(b)
        enc2, enc1, unenc1 = enc1, b, byte

    for _ in range((seed & 6) // 2):
        emit(0x07)
    for b in struct.pack("<I", len(data)):
        emit(b)
    for b in data:
        emit(b)
    return out.hex().upper()


# ---------------------------------------------------------------------------------------------
# Stream `dir` ([MS-OVBA] 2.3.4.2)
# ---------------------------------------------------------------------------------------------
def _rec(rec_id, payload):
    return struct.pack("<HI", rec_id, len(payload)) + payload


def _build_dir(modules, project_name="VBAProject"):
    b = bytearray()
    b += _rec(0x0001, struct.pack("<I", 1))          # SYSKIND win32
    b += _rec(0x0002, struct.pack("<I", 0x0409))     # LCID
    b += _rec(0x0014, struct.pack("<I", 0x0409))     # LCIDINVOKE
    b += _rec(0x0003, struct.pack("<H", CODEPAGE))   # CODEPAGE
    b += _rec(0x0004, project_name.encode(ENCODING))
    b += _rec(0x0005, b"") + _rec(0x0040, b"")      # DOCSTRING
    b += _rec(0x0006, b"") + _rec(0x003D, b"")      # HELPFILEPATH
    b += _rec(0x0007, struct.pack("<I", 0))          # HELPCONTEXT
    b += _rec(0x0008, struct.pack("<I", 0))          # LIBFLAGS
    b += struct.pack("<HIIH", 0x0009, 4, 1, 0)       # VERSION
    b += _rec(0x000C, b"") + _rec(0x003C, b"")      # CONSTANTS
    # Referencia a stdole (OLE Automation), la que trae todo proyecto
    name = b"stdole"
    b += _rec(0x0016, name) + _rec(0x003E, name.decode().encode("utf-16-le"))
    libid = (b"*\\G{00020430-0000-0000-C000-000000000046}#2.0#0#"
             b"C:\\Windows\\System32\\stdole2.tlb#OLE Automation")
    reg = struct.pack("<I", len(libid)) + libid + struct.pack("<IH", 0, 0)
    b += _rec(0x000D, reg)
    # Módulos
    b += _rec(0x000F, struct.pack("<H", len(modules)))
    b += _rec(0x0013, struct.pack("<H", 0xFFFF))
    for m in modules:
        n = m["name"]
        b += _rec(0x0019, n.encode(ENCODING))
        b += _rec(0x0047, n.encode("utf-16-le"))
        b += _rec(0x001A, n.encode(ENCODING)) + _rec(0x0032, n.encode("utf-16-le"))
        b += _rec(0x001C, b"") + _rec(0x0048, b"")
        b += _rec(0x0031, struct.pack("<I", 0))      # OFFSET: el fuente empieza en 0
        b += _rec(0x001E, struct.pack("<I", 0))
        b += _rec(0x002C, struct.pack("<H", 0xFFFF))
        b += struct.pack("<HI", 0x0022 if m["type"] != "std" else 0x0021, 0)
        b += struct.pack("<HI", 0x002B, 0)
    b += struct.pack("<HI", 0x0010, 0)
    return bytes(b)


DOC_BASE = {
    "workbook": "0{00020819-0000-0000-C000-000000000046}",
    "sheet": "0{00020820-0000-0000-C000-000000000046}",
}


def _module_source(m):
    if m["type"] == "std":
        head = 'Attribute VB_Name = "%s"\r\n' % m["name"]
    else:
        head = ('Attribute VB_Name = "%s"\r\n'
                'Attribute VB_Base = "%s"\r\n'
                'Attribute VB_GlobalNameSpace = False\r\n'
                'Attribute VB_Creatable = False\r\n'
                'Attribute VB_PredeclaredId = True\r\n'
                'Attribute VB_Exposed = True\r\n'
                'Attribute VB_TemplateDerived = False\r\n'
                'Attribute VB_Customizable = True\r\n') % (m["name"], DOC_BASE[m["type"]])
    code = m.get("code", "").replace("\r\n", "\n").replace("\n", "\r\n")
    return (head + code).encode(ENCODING)


def _project_stream(modules, project_id):
    lines = ['ID="%s"' % project_id]
    for m in modules:
        if m["type"] == "std":
            lines.append("Module=%s" % m["name"])
        else:
            lines.append("Document=%s/&H00000000" % m["name"])
    lines += ['Name="VBAProject"', 'HelpContextID="0"', 'VersionCompatible32="393222000"',
              'CMG="%s"' % _encrypt(project_id, b"\x00\x00\x00\x00"),
              'DPB="%s"' % _encrypt(project_id, b"\x00"),
              'GC="%s"' % _encrypt(project_id, b"\xFF"),
              "", "[Host Extender Info]",
              "&H00000001={3832D640-CF90-11CF-8E43-00A0C911005A};VBE;&H00000000",
              "", "[Workspace]"]
    for m in modules:
        lines.append("%s=0, 0, 0, 0, C" % m["name"])
    return ("\r\n".join(lines) + "\r\n").encode(ENCODING)


def _projectwm(modules):
    b = bytearray()
    for m in modules:
        b += m["name"].encode(ENCODING) + b"\x00" + m["name"].encode("utf-16-le") + b"\x00\x00"
    return bytes(b + b"\x00\x00")


# ---------------------------------------------------------------------------------------------
# [MS-CFB] escritor mínimo (versión 3, sectores de 512 bytes)
# ---------------------------------------------------------------------------------------------
FREESECT, ENDOFCHAIN, FATSECT, NOSTREAM = 0xFFFFFFFF, 0xFFFFFFFE, 0xFFFFFFFD, 0xFFFFFFFF
SECTOR, MINI, CUTOFF = 512, 64, 4096


class _Node:
    def __init__(self, name, kind, data=None):
        self.name, self.kind, self.data = name, kind, data
        self.children = []
        self.left = self.right = self.child = NOSTREAM
        self.start, self.size, self.sid = ENDOFCHAIN, 0, None


def _cfb_key(name):
    return (len(name), name.upper())


def _write_cfb(root):
    # Ordenar el árbol: cada storage arma un BST balanceado de sus hijos (todos negros)
    nodes = []

    def number(node):
        node.sid = len(nodes)
        nodes.append(node)
        for c in node.children:
            number(c)

    number(root)

    def bst(items):
        if not items:
            return NOSTREAM
        mid = len(items) // 2
        n = items[mid]
        n.left = bst(items[:mid])
        n.right = bst(items[mid + 1:])
        return n.sid

    for n in nodes:
        if n.children:
            n.child = bst(sorted(n.children, key=lambda c: _cfb_key(c.name)))

    streams = [n for n in nodes if n.kind == 2]
    small = [n for n in streams if len(n.data) < CUTOFF]
    big = [n for n in streams if len(n.data) >= CUTOFF]

    # Mini stream
    ministream = bytearray()
    minifat = []
    for n in small:
        n.size = len(n.data)
        if n.size == 0:
            n.start = ENDOFCHAIN
            continue
        count = (n.size + MINI - 1) // MINI
        first = len(ministream) // MINI
        n.start = first
        ministream += n.data + b"\x00" * (count * MINI - n.size)
        for i in range(count):
            minifat.append(first + i + 1 if i < count - 1 else ENDOFCHAIN)

    dir_bytes_len = len(nodes) * 128
    n_dir = (dir_bytes_len + SECTOR - 1) // SECTOR
    n_minifat = (len(minifat) * 4 + SECTOR - 1) // SECTOR
    n_ministream = (len(ministream) + SECTOR - 1) // SECTOR
    big_counts = [(len(n.data) + SECTOR - 1) // SECTOR for n in big]
    data_sectors = n_dir + n_minifat + n_ministream + sum(big_counts)
    n_fat = 1
    while n_fat * 128 < data_sectors + n_fat:
        n_fat += 1
    assert n_fat <= 109

    fat = [FATSECT] * n_fat
    cursor = n_fat

    def chain(count):
        nonlocal cursor
        if count == 0:
            return ENDOFCHAIN
        first = cursor
        for i in range(count):
            fat.append(cursor + 1 if i < count - 1 else ENDOFCHAIN)
            cursor += 1
        return first

    first_dir = chain(n_dir)
    first_minifat = chain(n_minifat)
    root.start = chain(n_ministream)
    root.size = len(ministream)
    for n, cnt in zip(big, big_counts):
        n.start = chain(cnt)
        n.size = len(n.data)
    total = cursor
    fat += [FREESECT] * (n_fat * 128 - len(fat))

    header = bytearray()
    header += bytes.fromhex("D0CF11E0A1B11AE1") + b"\x00" * 16
    header += struct.pack("<HHHHH", 0x003E, 0x0003, 0xFFFE, 9, 6) + b"\x00" * 6
    header += struct.pack("<IIIIIIIII", 0, n_fat, first_dir, 0, CUTOFF,
                          first_minifat if n_minifat else ENDOFCHAIN, n_minifat, ENDOFCHAIN, 0)
    difat = list(range(n_fat)) + [FREESECT] * (109 - n_fat)
    header += struct.pack("<109I", *difat)
    assert len(header) == 512

    def entry(n):
        name = n.name.encode("utf-16-le") + b"\x00\x00"
        e = name + b"\x00" * (64 - len(name))
        e += struct.pack("<HBB", len(name), n.kind, 1)
        e += struct.pack("<III", n.left, n.right, n.child)
        e += b"\x00" * 16 + struct.pack("<I", 0) + b"\x00" * 16
        e += struct.pack("<IQ", n.start, n.size)
        assert len(e) == 128
        return e

    dirdata = b"".join(entry(n) for n in nodes)
    empty = b"\x00" * 64 + struct.pack("<HBB", 0, 0, 0) + struct.pack("<III", NOSTREAM, NOSTREAM, NOSTREAM) \
        + b"\x00" * 36 + struct.pack("<IQ", 0, 0)
    while len(dirdata) % SECTOR:
        dirdata += empty

    def pad(b):
        return b + b"\x00" * ((-len(b)) % SECTOR)

    body = bytearray()
    body += struct.pack("<%dI" % len(fat), *fat)
    body += dirdata
    body += pad(struct.pack("<%dI" % len(minifat), *minifat)) if minifat else b""
    body += pad(bytes(ministream))
    for n in big:
        body += pad(n.data)
    assert len(body) == total * SECTOR
    return bytes(header + body)


def build_vba_project(modules):
    """modules: lista de dicts {name, type: 'workbook'|'sheet'|'std', code}."""
    project_id = "{%s}" % str(uuid.uuid4()).upper()
    root = _Node("Root Entry", 5)
    vba = _Node("VBA", 1)
    vba.children = [
        _Node("_VBA_PROJECT", 2, bytes([0xCC, 0x61, 0xFF, 0xFF, 0x00, 0x00, 0x00])),
        _Node("dir", 2, compress(_build_dir(modules))),
    ]
    for m in modules:
        vba.children.append(_Node(m["name"], 2, compress(_module_source(m))))
    root.children = [_Node("PROJECT", 2, _project_stream(modules, project_id)),
                     _Node("PROJECTwm", 2, _projectwm(modules)), vba]
    return _write_cfb(root)


if __name__ == "__main__":
    texto = ("Sub Hola()\r\n    MsgBox \"Hola\"\r\nEnd Sub\r\n" * 300).encode()
    assert decompress(compress(texto)) == texto
    print("compresion ok", len(texto), "->", len(compress(texto)))
