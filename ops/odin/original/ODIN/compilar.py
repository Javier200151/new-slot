import argparse
import os
import re
import struct
import subprocess
from hashlib import sha1, sha256
from pathlib import Path
from tempfile import TemporaryDirectory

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


def build_extension():
    if os.name != "nt":
        raise SystemExit("La extensión de lanzamiento se compila en Windows x64.")
    framework = Path(os.environ["WINDIR"]) / "Microsoft.NET" / "Framework64" / "v4.0.30319"
    compiler = framework / "csc.exe"
    assembler = framework / "ilasm.exe"
    if not compiler.is_file() or not assembler.is_file():
        raise SystemExit("Se necesita .NET Framework 4.8 con csc.exe e ilasm.exe de 64 bits.")

    sources = root / "servidor" / "extension"
    output = root.parent / "@ODIN" / "odin_launch_x64.dll"
    with TemporaryDirectory(prefix="odin-extension-") as temp:
        assembly_source = Path(temp) / "odin_launch.il"
        assembly_source.write_bytes((sources / assembly_source.name).read_bytes())
        subprocess.run([
            str(compiler), "/nologo", "/target:library", "/optimize+", "/warnaserror+",
            "/out:odin_launch_core.dll", "/r:System.Net.Http.dll", "/r:System.Web.Extensions.dll",
            str(sources / "odin_launch_core.cs"),
        ], cwd=temp, check=True)
        subprocess.run([
            str(assembler), "/nologo", "/quiet", "/dll", "/x64", "/pe64",
            f"/output:{output.name}", assembly_source.name,
        ], cwd=temp, check=True)
        output.parent.mkdir(parents=True, exist_ok=True)
        data = (Path(temp) / output.name).read_bytes()
        staged = output.with_suffix(".tmp")
        staged.write_bytes(data)
        staged.replace(output)
    print(f"{output} | {len(data)} bytes | SHA-256 {sha256(data).hexdigest()}")


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--extension", action="store_true", help="Compila también la extensión para Windows x64.")
    if parser.parse_args().extension:
        build_extension()
    build()
