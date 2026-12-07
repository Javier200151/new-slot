import re
import struct
from hashlib import sha1, sha256
from pathlib import Path

root = Path(__file__).parent


def build_pbo(sources, output, prefix=None):
    header = bytearray()
    payload = bytearray()
    if prefix:
        header += b"\x00" + struct.pack("<5I", 0x56657273, 0, 0, 0, 0)
        header += b"prefix\x00" + prefix.encode("ascii") + b"\x00\x00"

    for path in sorted(sources.rglob("*")):
        if not path.is_file():
            continue
        data = path.read_bytes()
        name = str(path.relative_to(sources)).encode("ascii")
        header += name + b"\x00" + struct.pack("<5I", 0, 0, 0, 0, len(data))
        payload += data

    pbo = header + bytes(21) + payload
    output.parent.mkdir(parents=True, exist_ok=True)
    output.write_bytes(pbo + b"\x00" + sha1(pbo).digest())

def build():
    source = root / "fuente"
    addon = root.parent / "@ODIN" / "addons" / "odin.pbo"
    config = (source / "config.cpp").read_text(encoding="utf-8")
    for name in re.findall(r"^\s*class (\w+)\s*\{(?:postInit = 1;)?\};$", config, re.M):
        assert (source / "functions" / f"fn_{name}.sqf").is_file(), name
    build_pbo(source, addon, "odin")
    print(f"{addon} | {addon.stat().st_size} bytes | SHA-256 {sha256(addon.read_bytes()).hexdigest()}")


if __name__ == "__main__":
    build()
