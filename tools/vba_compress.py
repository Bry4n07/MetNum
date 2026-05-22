from __future__ import annotations


def decompress_container(data: bytes) -> bytes:
    if not data or data[0] != 0x01:
        raise ValueError("bad compressed container signature")
    pos = 1
    out = bytearray()
    while pos < len(data):
        if pos + 2 > len(data):
            break
        header = data[pos] | (data[pos + 1] << 8)
        pos += 2
        chunk_size = (header & 0x0FFF) + 3
        compressed = bool(header & 0x8000)
        chunk_end = pos + chunk_size - 2
        chunk_start_out = len(out)
        if not compressed:
            out.extend(data[pos:pos + 4096])
            pos += 4096
            continue
        while pos < min(chunk_end, len(data)):
            flags = data[pos]
            pos += 1
            for bit in range(8):
                if pos >= min(chunk_end, len(data)):
                    break
                if flags & (1 << bit):
                    token = data[pos] | (data[pos + 1] << 8)
                    pos += 2
                    chunk_pos = len(out) - chunk_start_out
                    bit_count = 4
                    temp = chunk_pos
                    while temp >= 16:
                        bit_count += 1
                        temp >>= 1
                    length_mask = (1 << (16 - bit_count)) - 1
                    length = (token & length_mask) + 3
                    offset = (token >> (16 - bit_count)) + 1
                    for _ in range(length):
                        out.append(out[-offset])
                else:
                    out.append(data[pos])
                    pos += 1
        pos = chunk_end
    return bytes(out)


def _copy_token_help(decompressed_chunk_size: int):
    bit_count = 4
    temp = decompressed_chunk_size
    while temp >= 16:
        bit_count += 1
        temp >>= 1
    length_bits = 16 - bit_count
    max_len = (1 << length_bits) + 2
    max_offset = 1 << bit_count
    return bit_count, length_bits, max_len, max_offset


def compress_container(raw: bytes) -> bytes:
    out = bytearray([0x01])
    for chunk_start in range(0, len(raw), 4096):
        chunk = raw[chunk_start:chunk_start + 4096]
        payload = bytearray()
        i = 0
        while i < len(chunk):
            flag_pos = len(payload)
            payload.append(0)
            flags = 0
            for bit in range(8):
                if i >= len(chunk):
                    break
                bit_count, length_bits, max_len, max_offset = _copy_token_help(i)
                search_start = max(0, i - max_offset)
                best_len = 0
                best_offset = 0
                max_candidate = min(max_len, len(chunk) - i)
                if max_candidate >= 3:
                    for j in range(search_start, i):
                        length = 0
                        while length < max_candidate and chunk[j + length] == chunk[i + length]:
                            length += 1
                            if j + length >= i and i + length < len(chunk):
                                # Overlapping matches are legal; compare from already matched bytes.
                                pass
                        if length > best_len and length >= 3:
                            best_len = length
                            best_offset = i - j
                            if best_len == max_candidate:
                                break
                if best_len >= 3:
                    flags |= (1 << bit)
                    length_mask = (1 << length_bits) - 1
                    token = ((best_offset - 1) << length_bits) | ((best_len - 3) & length_mask)
                    payload.extend((token & 0xFF, token >> 8))
                    i += best_len
                else:
                    payload.append(chunk[i])
                    i += 1
            payload[flag_pos] = flags
        compressed_size = len(payload) + 2
        if len(chunk) == 4096 and len(payload) >= len(chunk):
            header = 0x3000 | (4096 - 3)
            out.extend((header & 0xFF, header >> 8))
            out.extend(chunk)
            if len(chunk) < 4096:
                out.extend(b"\x00" * (4096 - len(chunk)))
        else:
            header = 0xB000 | (compressed_size - 3)
            out.extend((header & 0xFF, header >> 8))
            out.extend(payload)
    return bytes(out)
