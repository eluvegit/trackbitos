#!/usr/bin/env python3
"""
Miniaturas de las piezas sin foto, de principio a fin: baja la escena, saca los
STL, abre Blender para revisarlas y, con tu visto bueno, las sube.

  miniaturas            las que faltan
  miniaturas --todas    abre también las ya renderizadas, para retocarlas

Se puede cortar en cualquier momento: al repetirlo sigue donde estaba.
"""
from __future__ import annotations

import argparse
import subprocess
import sys
import time
from pathlib import Path
from typing import Optional

import stl
from subir_miniaturas import procesar
from trackbitos import api_descargar, api_get, cargar_config, sha256_de

SKU_ESCENA = "S-73611"
CARPETA = Path.home() / "Trackbitos-miniaturas"
SCRIPT_BLENDER = Path(__file__).resolve().parent / "miniaturas.py"


def bajar_escena(config: dict, base: Path) -> Path:
    pieza = next((v for v in api_get(config, "/variantes").get("variantes", []) if v.get("sku") == SKU_ESCENA), None)
    version = pieza and pieza.get("version_para_imprimir")
    if not version:
        raise RuntimeError(f"no encuentro la escena de miniaturas ({SKU_ESCENA}) en Trackbitos.")

    destino = base / f"escena-v{version['numero']:03d}.blend"
    if destino.is_file() and sha256_de(destino) == version.get("hash_blend"):
        return destino
    temporal = destino.with_suffix(".tmp")
    entrega = api_descargar(config, f"/version/{version['id']}/blend", temporal)
    if entrega["hash"] and sha256_de(temporal) != entrega["hash"]:
        temporal.unlink()
        raise RuntimeError("la escena ha llegado dañada. Repite el comando.")
    temporal.replace(destino)
    return destino


def sacar_stl(base: Path) -> list:
    """Vacía si no falta ninguna foto: entonces stl.py no rehace la carpeta y lo que haya es de otra vez."""
    inicio = time.time() - 2
    if stl.main(["sin-imagen", "--dir", str(base)]) == 2:
        raise RuntimeError("no se han podido sacar los STL.")
    carpeta = base / stl.NOMBRE_CARPETA_SIN_IMAGEN
    marca = carpeta / "sin-imagen.txt"
    if not marca.is_file() or marca.stat().st_mtime < inicio:
        return []
    return sorted(carpeta.glob("*.stl"))


def lote(args) -> int:
    config = cargar_config()
    blender = stl.exigir_blender(stl.cargar_stl_config())
    base = Path(args.dir).expanduser().resolve()
    base.mkdir(parents=True, exist_ok=True)
    salida = base / "miniaturas"

    escena = bajar_escena(config, base)
    print(f"\n  Escena: {escena}")
    piezas = sacar_stl(base)
    if not piezas:
        print("  No hay nada que fotografiar.\n")
        return 0

    def pendientes() -> list:
        return [p for p in piezas if not (salida / f"{p.stem}.jpg").is_file()]

    faltan = pendientes()
    if faltan or args.todas:
        print(f"  Abriendo Blender con {len(piezas) if args.todas else len(faltan)} pieza(s). Al acabar, «Renderizar y terminar».\n")
        orden = [blender, str(escena), "--python-exit-code", "3", "-P", str(SCRIPT_BLENDER), "--",
                 str(piezas[0].parent), str(salida)] + ([] if args.todas else ["--pendientes"])
        codigo = subprocess.run(orden).returncode
        if codigo:
            raise RuntimeError(f"Blender ha terminado con error ({codigo}). Lo ya renderizado se conserva: repite el comando.")
        faltan = pendientes()

    if faltan:
        print(f"\n  Se quedan sin renderizar {len(faltan)}; saldrán la próxima vez:")
        for p in faltan:
            print(f"    - {p.stem}")
    if len(faltan) == len(piezas):
        print()
        return 0

    return procesar(salida, config, preguntar=True, solo={p.stem for p in piezas})


def main(argv: Optional[list] = None) -> int:
    for flujo in (sys.stdout, sys.stderr):
        if hasattr(flujo, "reconfigure"):
            flujo.reconfigure(encoding="utf-8", errors="replace")

    parser = argparse.ArgumentParser(prog="miniaturas", description="Miniaturas de las piezas sin foto, de principio a fin.")
    parser.add_argument("--todas", action="store_true", help="Abre también las ya renderizadas, para retocarlas.")
    parser.add_argument("--dir", default=str(CARPETA), help=f"Carpeta de trabajo. Por defecto, {CARPETA}.")
    args = parser.parse_args(argv)

    try:
        return lote(args)
    except KeyboardInterrupt:
        print("\n  Cortado. Al repetirlo sigue donde estaba.\n")
        return 130
    except (RuntimeError, OSError) as e:
        print(f"\n  ⚠ {e}\n", file=sys.stderr)
        return 2


if __name__ == "__main__":
    sys.exit(main())
