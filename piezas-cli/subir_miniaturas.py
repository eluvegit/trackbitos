#!/usr/bin/env python3
"""
Sube a Trackbitos los JPG que deja miniaturas.py, cada uno a su pieza y versión.

  python subir_miniaturas.py carpeta                        solo enseña qué haría
  python subir_miniaturas.py carpeta --subir                sube las que faltan
  python subir_miniaturas.py carpeta --subir --reemplazar   además sustituye las que ya hay

Servidor y token: TRACKBITOS_URL y TRACKBITOS_TOKEN (las dos) o, si no están,
~/.trackbitos/config.json, el mismo que usan trackbitos.py y stl.py.
"""
from __future__ import annotations

import argparse
import os
import re
import sys
from pathlib import Path
from typing import Optional

from trackbitos import api_post, api_post_fichero, cargar_config

CODIGO = re.compile(r"^(S-\d{5})-", re.IGNORECASE)
VERSION_PIEZA = re.compile(r"-v(\d{3,})(?=-|$)", re.IGNORECASE)


class ServidorNoDisponible(RuntimeError):
    pass


def configuracion() -> dict:
    url, token = os.environ.get("TRACKBITOS_URL"), os.environ.get("TRACKBITOS_TOKEN")
    if bool(url) != bool(token):
        raise RuntimeError("TRACKBITOS_URL y TRACKBITOS_TOKEN van juntas: falta una de las dos.")
    if url:
        return {"url_base": url, "token": token, "uuid": "subir-miniaturas"}
    return cargar_config()


def leer_nombre(ruta: Path) -> Optional[tuple]:
    codigo = CODIGO.match(ruta.stem)
    versiones = set(VERSION_PIEZA.findall(ruta.stem))
    if not codigo or len(versiones) != 1:
        return None
    return codigo.group(1).upper(), int(versiones.pop())


def pedir(accion) -> dict:
    try:
        return accion()
    except OSError as e:
        raise ServidorNoDisponible(f"se ha cortado la conexión: {e}") from e
    except ValueError as e:
        raise ServidorNoDisponible("el servidor no ha respondido con JSON.") from e
    except RuntimeError as e:
        texto = str(e)
        detalle = texto.split("\n", 1)[-1].strip()
        if texto.startswith("no se pudo conectar") or texto.startswith(("HTTP 401", "HTTP 5")):
            raise ServidorNoDisponible(texto[:400]) from e
        if texto.startswith("HTTP 404") and not detalle.startswith(("No hay ninguna pieza", "La pieza")):
            raise ServidorNoDisponible("este servidor todavía no admite subir miniaturas: faltan los ficheros nuevos por FTP.") from e
        raise RuntimeError(detalle[:300]) from e


def confirmar(pregunta: str) -> bool:
    try:
        return input(pregunta).strip().lower() in {"s", "si", "sí"}
    except EOFError:
        return False


def elegir(sku: str, version: int, lista: list) -> Optional[Path]:
    print(f"\n  {sku} v{version:03d} tiene {len(lista)} fotos:")
    for i, f in enumerate(lista, 1):
        print(f"    {i}) {f.name}")
    try:
        respuesta = input("  ¿Cuál subo? [Intro = ninguna] ").strip()
    except EOFError:
        respuesta = ""
    return lista[int(respuesta) - 1] if respuesta.isdigit() and 1 <= int(respuesta) <= len(lista) else None


def procesar(carpeta, config: dict, subir=False, reemplazar=False, preguntar=False, solo: Optional[set] = None) -> int:
    """`preguntar`: enseña la lista y sube solo si se confirma. `solo`: limita a esos nombres, sin extensión."""
    carpeta = Path(carpeta).expanduser().resolve()
    if not carpeta.is_dir():
        raise RuntimeError(f"no existe la carpeta {carpeta}")
    ficheros = sorted(
        f for f in carpeta.iterdir()
        if f.is_file() and f.suffix.lower() in {".jpg", ".jpeg"} and not f.name.startswith(".")
        and (solo is None or f.stem in solo)
    )
    if not ficheros:
        raise RuntimeError(f"no hay ningún JPG en {carpeta}")

    print(f"\n  Servidor: {config['url_base']}")
    print(f"  Carpeta:  {carpeta} ({len(ficheros)} JPG)\n")

    sin_codigo, errores, omitidas, grupos = [], [], [], {}
    for f in ficheros:
        clave = leer_nombre(f)
        if clave:
            grupos.setdefault(clave, []).append(f)
        else:
            sin_codigo.append(f.name)

    pendientes = []
    for (sku, version), lista in grupos.items():
        f, campos = lista[0], {"sku": sku, "version": str(version)}
        try:
            r = pedir(lambda: api_post(config, "/render", {
                **campos, "simular": "1", "reemplazar": "1" if reemplazar else "0",
            }))
        except ServidorNoDisponible:
            raise
        except RuntimeError as e:
            errores.append(f"{f.name}: {e}")
            continue
        pieza = f"{r['pieza']} · {r['variante']} v{r['version']:03d}"
        if r["resultado"] == "omitida":
            omitidas.append(f"{f.name}: {pieza} ya tiene imagen")
            continue
        if len(lista) > 1:
            f = elegir(sku, version, lista) if preguntar else None
            if f is None:
                errores.append(f"{sku} v{version:03d}: hay {len(lista)} JPG y no se ha elegido cuál ({', '.join(x.name for x in lista)})")
                continue
        verbo = "SUSTITUYE" if r["resultado"] == "reemplazada" else "nueva"
        print(f"  {verbo:<9}  {f.name}  →  {pieza}")
        pendientes.append((f, campos, pieza, r["resultado"] == "reemplazada"))

    subidas, sustituidas = 0, 0
    if preguntar and pendientes:
        subir = confirmar(f"\n  ¿Subir {len(pendientes)} imagen(es)? [s/N] ")
    if subir:
        a_sustituir = [p for p in pendientes if p[3]]
        if a_sustituir and not confirmar(f"\n  ¿Sustituir {len(a_sustituir)} imagen(es) que ya existen? [s/N] "):
            omitidas += [f"{f.name}: {pieza}, sustitución no confirmada" for f, _, pieza, _ in a_sustituir]
            pendientes = [p for p in pendientes if not p[3]]
        print()
        for i, (f, campos, pieza, sustituye) in enumerate(pendientes, 1):
            print(f"  [{i}/{len(pendientes)}] {pieza}...", end="", flush=True)
            try:
                r = pedir(lambda: api_post_fichero(
                    config, "/render", {**campos, "reemplazar": "1" if sustituye else "0"}, f, campo="imagen",
                ))
            except ServidorNoDisponible as e:
                print(" ERROR")
                errores.append(f"{f.name}: {e}")
                errores += [f"{p[0].name}: sin intentar" for p in pendientes[i:]]
                break
            except RuntimeError as e:
                print(" ERROR")
                errores.append(f"{f.name}: {e}")
                continue
            print(f" {r['resultado']}")
            if r["resultado"] == "omitida":
                omitidas.append(f"{f.name}: {pieza} ya tiene imagen")
            elif r["resultado"] == "reemplazada":
                sustituidas += 1
            else:
                subidas += 1

    print("\n  Resumen" + ("" if subir else " (no se ha subido nada)"))
    if subir:
        print(f"    Subidas:     {subidas + sustituidas}" + (f" ({sustituidas} sustituidas)" if sustituidas else ""))
    else:
        print(f"    Se subirían: {len(pendientes)}")
    for titulo, lista in (("Omitidas:", omitidas), ("Sin código:", sin_codigo), ("Con error:", errores)):
        print(f"    {titulo:<12} {len(lista)}")
        for linea in lista:
            print(f"      - {linea}")
    if not subir and not preguntar and pendientes:
        print("\n  Si está bien, repite el comando añadiendo --subir.")
    print()

    return 1 if errores else 0


def main(argv: Optional[list] = None) -> int:
    for flujo in (sys.stdout, sys.stderr):
        if hasattr(flujo, "reconfigure"):
            flujo.reconfigure(encoding="utf-8", errors="replace")

    parser = argparse.ArgumentParser(prog="subir_miniaturas", description="Sube a Trackbitos los JPG de miniaturas.py.")
    parser.add_argument("carpeta", help="Carpeta con los JPG.")
    parser.add_argument("--subir", action="store_true", help="Sube de verdad. Sin esto solo simula.")
    parser.add_argument("--reemplazar", action="store_true", help="Sustituye también las imágenes que ya existen (pide confirmación).")
    args = parser.parse_args(argv)

    try:
        return procesar(args.carpeta, configuracion(), args.subir, args.reemplazar)
    except RuntimeError as e:
        print(f"\n  ⚠ {e}\n", file=sys.stderr)
        return 2


if __name__ == "__main__":
    sys.exit(main())
