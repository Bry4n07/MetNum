from __future__ import annotations

import shutil
import struct
import zipfile
from pathlib import Path

from inspect_cfb import CFB, ENDOFCHAIN, FREESECT
from vba_compress import compress_container, decompress_container


ROOT = Path(__file__).resolve().parents[1]
XLSM = ROOT / "MetodosNumericosExcel_mejorado.xlsm"
BACKUP = ROOT / "MetodosNumericosExcel_mejorado_before_vba_fix.xlsm"
TMP_VBA = ROOT / "tools" / "_vbaProject_patched.bin"


MODULE1_SOURCE = '''Attribute VB_Name = "Module1"
Option Explicit

Public Function FX(ByVal valorX As Double, ByVal funcion As String) As Variant
    On Error GoTo ErrHandler
    Application.Volatile True
    Dim expr As String
    expr = PrepararExpresion(funcion, valorX)
    FX = Application.Evaluate(expr)
    If IsError(FX) Then FX = Application.Evaluate("=" & expr)
    Exit Function
ErrHandler:
    FX = CVErr(xlErrValue)
End Function

Private Function PrepararExpresion(ByVal funcion As String, ByVal valorX As Double) As String
    Dim i As Long, ch As String, salida As String, valX As String
    Dim ant As String, sig As String
    valX = CStr(valorX)
    valX = Replace(valX, Application.International(xlDecimalSeparator), ".")
    funcion = Replace(funcion, " ", "")
    For i = 1 To Len(funcion)
        ch = Mid$(funcion, i, 1)
        ant = IIf(i > 1, Mid$(funcion, i - 1, 1), "")
        sig = IIf(i < Len(funcion), Mid$(funcion, i + 1, 1), "")
        If (ch = "x" Or ch = "X") And Not EsLetra(ant) And Not EsLetra(sig) Then
            salida = salida & "(" & valX & ")"
        Else
            salida = salida & ch
        End If
    Next i
    If Application.International(xlDecimalSeparator) <> "." Then
        salida = Replace(salida, ".", Application.International(xlDecimalSeparator))
    End If
    PrepararExpresion = salida
End Function

Private Function EsLetra(ByVal texto As String) As Boolean
    If Len(texto) = 0 Then
        EsLetra = False
    Else
        EsLetra = (UCase$(texto) >= "A" And UCase$(texto) <= "Z") Or texto = "_"
    End If
End Function

Public Sub RecalcularTodo()
    On Error GoTo Salida
    Application.ScreenUpdating = False
    Application.EnableEvents = False
    Application.Calculation = xlCalculationAutomatic
    Dim ws As Worksheet
    For Each ws In ThisWorkbook.Worksheets
        ws.EnableCalculation = False
        ws.EnableCalculation = True
        ws.Calculate
    Next ws
    Application.CalculateFullRebuild
    ThisWorkbook.RefreshAll
Salida:
    Application.EnableEvents = True
    Application.ScreenUpdating = True
End Sub

Public Function MacroVersion() As String
    MacroVersion = "MetNum VBA corregido"
End Function

Public Sub LimpiarResultados()
    On Error Resume Next
    Worksheets("Bisección").Range("C6,C7,E7,C8,E8").ClearContents
    Worksheets("Regla Falsa").Range("C6,C7,E7,C8,E8").ClearContents
    Worksheets("Newton").Range("C6,C7,C8,E8,C9").ClearContents
    Worksheets("Secante").Range("C6,C7,E7,C8,E8").ClearContents
    Worksheets("Raíces Múltiples").Range("C6,C7,C8,C9,E9").ClearContents
    Worksheets("Müller").Range("C6,C7,E7,C8,E8,G8").ClearContents
    Worksheets("Interpolación Lineal").Range("C6:C10").ClearContents
    Worksheets("Interpolación de Lagrange").Range("C6,B9:C9,B11:C11").ClearContents
    RecalcularTodo
End Sub
'''


THISWORKBOOK_SOURCE = '''Attribute VB_Name = "ThisWorkbook"
Option Explicit

Private Sub Workbook_Open()
    RecalcularTodo
End Sub
'''


def u16(data: bytes | bytearray, offset: int) -> int:
    return struct.unpack_from("<H", data, offset)[0]


def u64_pack(value: int) -> bytes:
    return struct.pack("<Q", value)


class EditableCFB(CFB):
    def __init__(self, path: Path):
        super().__init__(path)
        self.bytes = bytearray(self.data)

    def chain(self, start: int, regular: bool) -> list[int]:
        if start in (FREESECT, ENDOFCHAIN):
            return []
        fat = self.fat if regular else self.minifat
        out: list[int] = []
        sec = start
        while sec not in (FREESECT, ENDOFCHAIN) and sec < len(fat):
            out.append(sec)
            sec = fat[sec]
            if len(out) > 10000:
                raise RuntimeError("CFB chain loop")
        return out

    def entry_pos(self, name: str) -> int:
        for index, entry_name, *_ in self.entries:
            if entry_name == name:
                return index
        raise KeyError(name)

    def write_regular_chain(self, start: int, payload: bytes) -> None:
        chain = self.chain(start, regular=True)
        capacity = len(chain) * self.sector_size
        if len(payload) > capacity:
            raise ValueError("regular stream does not fit")
        payload = payload + b"\x00" * (capacity - len(payload))
        for i, sec in enumerate(chain):
            off = 512 + sec * self.sector_size
            self.bytes[off:off + self.sector_size] = payload[i*self.sector_size:(i+1)*self.sector_size]

    def write_mini_stream(self, name: str, payload: bytes) -> None:
        stream_size = len(payload)
        entry = next(e for e in self.entries if e[1] == name)
        chain = self.chain(entry[3], regular=False)
        capacity = len(chain) * self.mini_sector_size
        if len(payload) > capacity:
            raise ValueError(f"{name} stream does not fit in existing mini chain")

        mini = bytearray(self.ministream)
        payload = payload + b"\x00" * (capacity - len(payload))
        for i, sec in enumerate(chain):
            off = sec * self.mini_sector_size
            mini[off:off + self.mini_sector_size] = payload[i*self.mini_sector_size:(i+1)*self.mini_sector_size]

        root_capacity = len(self.chain(self.root_start, regular=True)) * self.sector_size
        if len(mini) < root_capacity:
            mini.extend(b"\x00" * (root_capacity - len(mini)))
        self.write_regular_chain(self.root_start, bytes(mini[:root_capacity]))
        self.ministream = bytes(mini[:self.root_size])
        self.set_cfb_stream_size(name, stream_size)

    def set_cfb_stream_size(self, name: str, size: int) -> None:
        idx = self.entry_pos(name)
        offset = idx * 128 + 120
        dir_data = bytearray(self.dir_bytes)
        dir_data[offset:offset + 8] = u64_pack(size)
        self.dir_bytes = bytes(dir_data)
        self.write_regular_chain(self.first_dir_sector, self.dir_bytes)

    def save(self, path: Path) -> None:
        path.write_bytes(self.bytes)


def replace_vba_project() -> None:
    if not BACKUP.exists():
        shutil.copy2(XLSM, BACKUP)

    with zipfile.ZipFile(XLSM, "r") as zin:
        original_vba = zin.read("xl/vbaProject.bin")

    temp_original = ROOT / "tools" / "_vbaProject_original.bin"
    temp_original.write_bytes(original_vba)
    cfb = EditableCFB(temp_original)

    compressed_module = compress_container(MODULE1_SOURCE.encode("cp1252"))
    compressed_thisworkbook = compress_container(THISWORKBOOK_SOURCE.encode("cp1252"))

    vba_dir_entry = next(e for e in cfb.entries if e[1] == "dir")
    vba_dir = bytearray(decompress_container(cfb.stream(vba_dir_entry)))
    module_offset_records = [
        i for i in range(len(vba_dir) - 10)
        if vba_dir[i:i + 6] == b"\x31\x00\x04\x00\x00\x00"
    ]
    if len(module_offset_records) < 3:
        raise RuntimeError("No se encontraron offsets de módulos VBA esperados")
    # ThisWorkbook y Module1 ahora empiezan directo con el contenedor de código comprimido.
    for record_pos in (module_offset_records[0], module_offset_records[-1]):
        vba_dir[record_pos + 6:record_pos + 10] = b"\x00\x00\x00\x00"
    compressed_dir = compress_container(bytes(vba_dir))

    cfb.write_mini_stream("ThisWorkbook", compressed_thisworkbook)
    cfb.write_mini_stream("Module1", compressed_module)
    cfb.write_mini_stream("dir", compressed_dir)
    cfb.save(TMP_VBA)

    tmp_xlsm = XLSM.with_suffix(".patched.xlsm")
    with zipfile.ZipFile(XLSM, "r") as zin, zipfile.ZipFile(tmp_xlsm, "w", zipfile.ZIP_DEFLATED) as zout:
        for item in zin.infolist():
            data = zin.read(item.filename)
            if item.filename == "xl/vbaProject.bin":
                data = TMP_VBA.read_bytes()
            zout.writestr(item, data)
    tmp_xlsm.replace(XLSM)
    temp_original.unlink(missing_ok=True)
    TMP_VBA.unlink(missing_ok=True)


if __name__ == "__main__":
    replace_vba_project()
    print(XLSM)
