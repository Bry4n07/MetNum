from __future__ import annotations

import struct
import sys
from pathlib import Path

ENDOFCHAIN = 0xFFFFFFFE
FREESECT = 0xFFFFFFFF


def u16(b, o): return struct.unpack_from("<H", b, o)[0]
def u32(b, o): return struct.unpack_from("<I", b, o)[0]
def u64(b, o): return struct.unpack_from("<Q", b, o)[0]


class CFB:
    def __init__(self, path: Path):
        self.data = path.read_bytes()
        self.sector_shift = u16(self.data, 30)
        self.sector_size = 1 << self.sector_shift
        self.mini_sector_size = 1 << u16(self.data, 32)
        self.num_fat_sectors = u32(self.data, 44)
        self.first_dir_sector = u32(self.data, 48)
        self.mini_cutoff = u32(self.data, 56)
        self.first_minifat_sector = u32(self.data, 60)
        self.num_minifat_sectors = u32(self.data, 64)
        self.difat = [u32(self.data, 76 + 4*i) for i in range(109)]
        self.difat = [x for x in self.difat if x != FREESECT]
        self.fat = []
        for sec in self.difat[: self.num_fat_sectors]:
            sector = self.sector(sec)
            self.fat.extend(u32(sector, i) for i in range(0, len(sector), 4))
        self.dir_bytes = self.stream_by_chain(self.first_dir_sector, len(self.fat) * self.sector_size, regular=True)
        self.entries = []
        for i in range(0, len(self.dir_bytes), 128):
            e = self.dir_bytes[i:i+128]
            if len(e) < 128:
                continue
            name_len = u16(e, 64)
            name = e[: max(0, name_len-2)].decode("utf-16le", "ignore") if name_len >= 2 else ""
            typ = e[66]
            start = u32(e, 116)
            size = u64(e, 120)
            if typ:
                self.entries.append((len(self.entries), name, typ, start, size))
        root = next(e for e in self.entries if e[2] == 5)
        self.root_start, self.root_size = root[3], root[4]
        self.ministream = self.stream_by_chain(self.root_start, self.root_size, regular=True)
        self.minifat = []
        if self.num_minifat_sectors:
            mf = self.stream_by_chain(self.first_minifat_sector, self.num_minifat_sectors*self.sector_size, regular=True)
            self.minifat = [u32(mf, i) for i in range(0, len(mf), 4)]

    def sector(self, sec):
        off = 512 + sec * self.sector_size
        return self.data[off:off+self.sector_size]

    def stream_by_chain(self, start, size, regular):
        if start in (FREESECT, ENDOFCHAIN):
            return b""
        chain = []
        sec = start
        fat = self.fat if regular else self.minifat
        while sec != ENDOFCHAIN and sec != FREESECT and sec < len(fat):
            chain.append(sec)
            sec = fat[sec]
            if len(chain) > 10000:
                raise RuntimeError("chain loop")
        if regular:
            out = b"".join(self.sector(s) for s in chain)
        else:
            out = b"".join(self.ministream[s*self.mini_sector_size:(s+1)*self.mini_sector_size] for s in chain)
        return out[:size]

    def stream(self, entry):
        idx, name, typ, start, size = entry
        regular = typ == 5 or size >= self.mini_cutoff
        return self.stream_by_chain(start, size, regular)


if __name__ == "__main__":
    cfb = CFB(Path(sys.argv[1]))
    print("sector", cfb.sector_size, "mini", cfb.mini_sector_size, "fat", cfb.num_fat_sectors, "minifat", cfb.num_minifat_sectors)
    for entry in cfb.entries:
        idx, name, typ, start, size = entry
        print(idx, repr(name), "typ", typ, "start", start, "size", size, "alloc", ("regular" if typ == 5 or size >= cfb.mini_cutoff else "mini"))
