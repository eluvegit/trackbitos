#!/usr/bin/env python3
"""
Forja, fase 1: censo de discos. SOLO LECTURA: en los discos no escribe,
mueve, renombra ni borra nada (salvo su ficha `.forja_disco.json`, y solo con
--identificar). La lista se guarda en una base SQLite en este
PC (C:\\ServBay\\forja\\censo.sqlite; otra carpeta con FORJA_DATOS).

    forja                  lista los discos conectados y pregunta cuál censar
    forja H: BKRAW-23      censa esos, por letra o por nombre
    forja --conectados     qué disco es cada letra ahora mismo
    forja --identificar    escribe en los conectados la ficha que dice cuál es cada uno
    forja --discos         todos los discos ya censados
    forja --informe VID23  repite el informe de un disco
    forja --nota VID23 "…" cambia lo que dijiste de un disco
    forja --web            manda el resumen a Trackbitos (también tras cada censo)
    forja --copia R:\\…     carpeta donde dejar una copia de la base tras cada censo

De cada archivo: ruta, tamaño, fechas y una huella rápida (hash del tamaño +
los primeros y los últimos 64 KB). La huella orienta; antes de borrar algo hay
que comparar los archivos enteros. Se puede cortar y repetir: lo que no ha
cambiado de tamaño ni de fecha no se vuelve a leer.

Las copias se cuentan por DISCO FÍSICO: dos letras del mismo aparato (C: y H:)
no protegen una de la otra.
"""
from __future__ import annotations

import argparse
import datetime as dt
import hashlib
import json
import os
import re
import sqlite3
import subprocess
import sys
import time
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent.parent / "silo-agente"))
from agente import api_post, _info_volumen, _serie_disco, _sistema_archivos, raices_montadas  # noqa: E402

DATOS = Path(os.environ.get("FORJA_DATOS", r"C:\ServBay\forja"))
CONFIG = Path(__file__).resolve().parent / "config.json"
TROZO = 64 * 1024
IGNORAR = {".silo_proxies", "$recycle.bin", "system volume information", "recycler", ".trashes", ".spotlight-v100", ".fseventsd"}

FOTO = {"jpg", "jpeg", "png", "tif", "tiff", "heic", "bmp", "psd", "psb", "webp"}
RAW = {"arw", "srf", "sr2", "raw", "cr2", "cr3", "nef", "dng", "raf", "orf", "rw2"}
VIDEO = {"mp4", "mov", "avi", "mkv", "mpg", "mpeg", "m4v", "wmv", "webm", "3gp", "mts", "m2ts", "mxf", "braw", "vob", "dv"}
AUDIO = {"wav", "mp3", "aac", "m4a", "flac", "aif", "aiff"}
CATALOGO = {"lrcat", "cocatalogdb", "cosessiondb", "drp", "dra", "xmp", "cos", "prproj"}
TIPOS = [("RAW de foto", RAW), ("Foto", FOTO), ("Vídeo", VIDEO), ("Audio", AUDIO), ("Catálogos y proyectos", CATALOGO)]
CON_HUELLA = RAW | FOTO | VIDEO | AUDIO | CATALOGO
FICHA = ".forja_disco.json"
MINIMO_RESTO = 1024 * 1024  # lo demás solo lleva huella a partir de 1 MB

ESQUEMA = """
CREATE TABLE IF NOT EXISTS discos (
  id INTEGER PRIMARY KEY, nombre TEXT UNIQUE, serie_disco TEXT, serie_volumen TEXT, etiqueta TEXT,
  sistema TEXT, modelo TEXT, medio TEXT, capacidad INTEGER, libre INTEGER, letra TEXT, nota TEXT, papel TEXT,
  pasada INTEGER DEFAULT 0, censado_en TEXT, creado_en TEXT);
CREATE TABLE IF NOT EXISTS archivos (
  disco_id INTEGER, ruta TEXT, carpeta TEXT, nombre TEXT, ext TEXT, tam INTEGER, mtime INTEGER, creado INTEGER,
  huella BLOB, fecha_foto TEXT, error TEXT, pasada INTEGER, PRIMARY KEY (disco_id, ruta)) WITHOUT ROWID;
CREATE INDEX IF NOT EXISTS i_huella ON archivos (huella) WHERE huella IS NOT NULL;
CREATE INDEX IF NOT EXISTS i_nombre ON archivos (nombre, tam);
CREATE TABLE IF NOT EXISTS carpetas_ilegibles (disco_id INTEGER, ruta TEXT, error TEXT);
CREATE TABLE IF NOT EXISTS etiquetas (nombre TEXT PRIMARY KEY, teras REAL, nota TEXT, copia_de TEXT);
CREATE TABLE IF NOT EXISTS ajustes (clave TEXT PRIMARY KEY, valor TEXT);
"""


# Pegatinas de los discos del usuario (fotos del 2027-01-01): nombre, TB, qué debería tener, de quién es copia.
# El guion es «en adelante» detrás (24-) y «hasta» delante (-23).
ETIQUETAS = [
    ("RAW25-", 2, "RAW desde 2025", None),
    ("RAW24-VID24-", 1.5, "RAW y vídeo desde 2024", None),
    ("VID23", 1, "Vídeo de 2023", None),
    ("RAW-23 VID-22", 5, "RAW hasta 2023 y vídeo hasta 2022", None),
    ("BKVID23", 1, "Copia del vídeo de 2023", "VID23"),
    ("BKRAW-23", 3, "Copia de los RAW hasta 2023", "RAW-23 VID-22"),
    ("BKVID-22", 2, "Copia del vídeo hasta 2022", "RAW-23 VID-22"),
    ("BKRAW24-BKVID24-", 1.5, "Copia de RAW y vídeo desde 2024", "RAW24-VID24-"),
]


class DiscoPerdido(Exception):
    pass


def abrir_bd() -> sqlite3.Connection:
    DATOS.mkdir(parents=True, exist_ok=True)
    bd = sqlite3.connect(DATOS / "censo.sqlite", timeout=30)
    bd.row_factory = sqlite3.Row
    bd.execute("PRAGMA journal_mode=WAL")
    bd.execute("PRAGMA synchronous=NORMAL")
    bd.executescript(ESQUEMA)
    bd.executemany("INSERT OR IGNORE INTO etiquetas VALUES (?,?,?,?)", ETIQUETAS)
    bd.commit()
    return bd


def tam(n: float | None) -> str:
    n = float(n or 0)
    for u in ("B", "KB", "MB", "GB"):
        if n < 1000:  # como la web y las pegatinas; Windows divide entre 1024 y por eso enseña menos
            return f"{n:.0f} {u}" if u in ("B", "KB") else f"{n:.1f} {u}".replace(".", ",")
        n /= 1000
    return f"{n:.2f} TB".replace(".", ",")


def num(n: int) -> str:
    return f"{n:,}".replace(",", ".")


def larga(ruta: str) -> str:
    """Windows corta en 260 caracteres si no se le pide lo contrario."""
    if os.name == "nt" and not ruta.startswith("\\\\"):
        return "\\\\?\\" + os.path.abspath(ruta)
    return ruta


def limpia(texto: str) -> str:
    return texto.encode("utf-8", "surrogatepass").decode("utf-8", "replace")


# --------------------------------------------------------------------------- discos

def medio_y_modelo(raiz: Path) -> tuple[str, str]:
    if os.name != "nt" or not re.match(r"^[A-Za-z]:", str(raiz)):
        return "", ""
    orden = (
        f"$n = (Get-Partition -DriveLetter {str(raiz)[0]} -ErrorAction Stop).DiskNumber; "
        "$p = Get-PhysicalDisk | Where-Object DeviceId -eq \"$n\"; "
        "ConvertTo-Json -Compress @{ medio = \"$($p.MediaType)\"; modelo = \"$($p.FriendlyName)\" }"
    )
    try:
        r = subprocess.run(["powershell.exe", "-NoProfile", "-NonInteractive", "-Command", orden],
                           stdin=subprocess.DEVNULL, capture_output=True, text=True, timeout=30)
        d = json.loads(r.stdout)
        return d.get("medio") or "", d.get("modelo") or ""
    except (OSError, subprocess.SubprocessError, ValueError):
        return "", ""


def identificar(raiz: Path) -> dict:
    import shutil
    etiqueta, volumen = _info_volumen(raiz)
    uso = shutil.disk_usage(raiz)
    return {"etiqueta": etiqueta, "serie_volumen": volumen, "serie_disco": _serie_disco(raiz),
            "capacidad": uso.total, "libre": uso.free}


def buscar(bd: sqlite3.Connection, d: dict) -> sqlite3.Row | None:
    """
    El número del volumen solo no basta: un disco clonado sector a sector lo
    repite. Por eso tienen que casar también el aparato y la capacidad.
    """
    for f in bd.execute("SELECT * FROM discos WHERE serie_volumen = ? AND capacidad = ?", (d["serie_volumen"], d["capacidad"])):
        if not f["serie_disco"] or not d["serie_disco"] or f["serie_disco"] == d["serie_disco"]:
            return f
    return None


def leer_ficha(raiz: Path) -> dict | None:
    try:
        f = json.loads((raiz / FICHA).read_text(encoding="utf-8"))
    except (OSError, ValueError):
        return None
    return f if isinstance(f, dict) and f.get("nombre") else None


def reconocer(bd: sqlite3.Connection, raiz: Path, d: dict) -> tuple[sqlite3.Row | None, str | None]:
    """
    (disco, aviso). Manda el aparato; la ficha sola no basta, porque un clon o
    una carpeta copiada también la llevan. Si no cuadran, se avisa y no se elige.
    """
    f, ficha = buscar(bd, d), leer_ficha(raiz)
    if not ficha or (f and f["nombre"].lower() == ficha["nombre"].lower()):
        return f, None
    if f:
        return f, f"es {f['nombre']}, pero su ficha dice {ficha['nombre']}"
    if bd.execute("SELECT 1 FROM discos WHERE nombre=? COLLATE NOCASE", (ficha["nombre"],)).fetchone():
        return None, f"su ficha dice {ficha['nombre']}, pero el aparato es otro: ¿un clon, o el mismo disco en otra caja?"
    return None, None


def identificar_discos(bd: sqlite3.Connection, escribir: bool, nombres: list[str]) -> int:
    """Qué disco es cada letra. Con `escribir`, deja la ficha en los que ya están en Forja."""
    mal, vistos = 0, set()
    for raiz in raices_montadas():
        try:
            d = identificar(raiz)
        except OSError:
            continue
        f, aviso = reconocer(bd, raiz, d)
        if nombres and (not f or f["nombre"].lower() not in nombres):
            continue
        if aviso:
            print(f"{raiz}  ! {aviso}. No toco nada.")
            mal += 1
            continue
        if f is None:
            print(f"{raiz}  «{d['etiqueta']}»  no está en Forja")
            continue
        vistos.add(f["nombre"].lower())
        estado = "con ficha" if leer_ficha(raiz) else "sin ficha"
        if escribir and estado == "sin ficha":
            datos = {"forja": 1, "nombre": f["nombre"], "nota": f["nota"], "capacidad": f["capacidad"],
                     "serie_disco": f["serie_disco"], "serie_volumen": f["serie_volumen"],
                     "creado_en": dt.datetime.now().isoformat(" ", "seconds")}
            try:
                with open(raiz / FICHA, "x", encoding="utf-8") as h:  # «x»: nunca encima de otra
                    json.dump(datos, h, ensure_ascii=False, indent=4)
                estado = "ficha escrita" if leer_ficha(raiz) == datos else "la ficha no se lee bien"
            except OSError as e:
                estado = f"no he podido escribir la ficha: {e.strerror or e}"
            mal += estado != "ficha escrita"
        print(f"{raiz}  {f['nombre']}  · {estado}")
    for n in nombres:
        if n not in vistos:
            print(f"{n} no está conectado.")
            mal += 1
    return 1 if mal else 0


def montado(bd: sqlite3.Connection, nombre: str) -> Path | None:
    """La letra que tiene ahora un disco, por su nombre."""
    for raiz in raices_montadas():
        try:
            f, aviso = reconocer(bd, raiz, identificar(raiz))
        except OSError:
            continue
        if f and not aviso and f["nombre"].lower() == nombre.lower():
            return raiz
    return None


def preguntar_texto(texto: str) -> str:
    try:
        return input(texto).strip()
    except EOFError:  # lanzado en segundo plano: no hay quien conteste
        print()
        return ""


def pedir_etiqueta(bd: sqlite3.Connection, d: dict, defecto: str) -> tuple[str, str | None]:
    """(nombre, nota). El nombre es lo que pone en la pegatina del disco."""
    usados = {f["nombre"].lower() for f in bd.execute("SELECT nombre FROM discos")}
    libres = [f for f in bd.execute("SELECT * FROM etiquetas ORDER BY rowid") if f["nombre"].lower() not in usados]
    # «RAW24- VID24-» en Windows es «RAW24-VID24-» en la lista; el guion sí distingue (RAW-23, RAW24-).
    sin_huecos = lambda t: re.sub(r"[\s/]+", "", t).lower()
    for f in libres:
        if sin_huecos(f["nombre"]) == sin_huecos(d["etiqueta"]):
            return f["nombre"], f["nota"]
    if not sys.stdin.isatty():
        return defecto, None
    # Solo las de tamaño parecido: un «1 TB» se ve como 931 GB.
    posibles = [f for f in libres if abs(f["teras"] * 1e12 - d["capacidad"]) < 0.15 * f["teras"] * 1e12]
    print("¿Qué pone en la pegatina?")
    for i, f in enumerate(posibles, 1):
        print(f"   {i}. {f['nombre']}  ({f['nota']})")
    while True:
        r = preguntar_texto(f"Número, otro texto, o Enter si no tiene ({defecto}): ")
        if not r:
            return defecto, None
        if r.isdigit() and 1 <= int(r) <= len(posibles):
            return posibles[int(r) - 1]["nombre"], posibles[int(r) - 1]["nota"]
        if r.isdigit() and posibles:
            print("   Ese número no está en la lista.")
        elif r.lower() in usados:
            print("   Ya hay un disco con ese nombre.")
        else:
            return next(((f["nombre"], f["nota"]) for f in libres if f["nombre"].lower() == r.lower()), (r, None))


def registrar(bd: sqlite3.Connection, raiz: Path, nota: str | None) -> sqlite3.Row:
    d = identificar(raiz)
    f, aviso = reconocer(bd, raiz, d)
    if aviso:
        raise SystemExit(f"{raiz} {aviso}. No lo censo hasta aclararlo.")
    if f is None:
        medio, modelo = medio_y_modelo(raiz)
        n = bd.execute("SELECT COALESCE(MAX(id), 0) + 1 FROM discos").fetchone()[0]
        print(f"\nDisco nuevo: {raiz} «{d['etiqueta']}», {tam(d['capacidad'])}, {modelo or 'modelo desconocido'}")
        # Sin pegatina se llama como en Windows, salvo que sea el nombre de fábrica o ya esté cogido.
        propio = d["etiqueta"].strip()
        cogido = bd.execute("SELECT 1 FROM discos WHERE nombre=? COLLATE NOCASE", (propio,)).fetchone()
        generico = re.fullmatch(r"(wd )?(elements|my passport|my book|easystore|nuevo vol|new volume|untitled|no name|usb.*)?", propio, re.IGNORECASE)
        if ficha := leer_ficha(raiz):  # Forja no lo tiene, pero el disco sabe quién es
            nombre, sabida = ficha["nombre"], ficha.get("nota")
        else:
            nombre, sabida = pedir_etiqueta(bd, d, f"F-{n:02d}" if cogido or generico else propio)
        print(f"En Forja se llama {nombre}" + (f": {sabida}." if sabida else "."))
        if nota is None and sys.stdin.isatty():
            nota = preguntar_texto("¿Algo más que deba saber de él? (Enter si no): ")
        nota = ". ".join(x for x in (sabida, nota) if x)
        bd.execute(
            "INSERT INTO discos (id, nombre, serie_disco, serie_volumen, etiqueta, sistema, modelo, medio, capacidad, libre, letra, nota, creado_en)"
            " VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)",
            (n, nombre, d["serie_disco"], d["serie_volumen"], d["etiqueta"], _sistema_archivos(raiz), modelo, medio,
             d["capacidad"], d["libre"], str(raiz), nota or None, dt.datetime.now().isoformat(" ", "seconds")))
    else:
        n = f["id"]
        bd.execute("UPDATE discos SET etiqueta=?, libre=?, letra=?, nota=COALESCE(?, nota) WHERE id=?",
                   (d["etiqueta"], d["libre"], str(raiz), nota, n))
    bd.commit()
    return bd.execute("SELECT * FROM discos WHERE id=?", (n,)).fetchone()


# --------------------------------------------------------------------------- censo

def carpetas_de_silo(raiz: str) -> set[str]:
    """
    Rutas (relativas, en minúsculas) de las carpetas que Silo ya tiene
    catalogadas en este disco, según su manifiesto. No se censan: Silo ya lleva
    su contenido y sus copias. Una que parezca de Silo pero no conste, sí.
    """
    try:
        with open(os.path.join(raiz, ".silo_manifest.json"), encoding="utf-8") as f:
            carpetas = json.load(f).get("carpetas") or {}
    except (OSError, ValueError, AttributeError):
        return set()
    return {os.path.normpath(c).lower() for c in carpetas}


def carpetas_fuera(bd: sqlite3.Connection, did: int) -> list[str]:
    """Carpetas de ese disco que no son de Forja (se apuntan con --fuera)."""
    f = bd.execute("SELECT valor FROM ajustes WHERE clave=?", (f"fuera-{did}",)).fetchone()
    return json.loads(f[0]) if f else []


def dejar_fuera(bd: sqlite3.Connection, disco: sqlite3.Row, carpeta: str) -> None:
    """Saca una carpeta del censo, ahora y en los siguientes. En el disco no toca nada."""
    did, rel = disco["id"], os.path.normpath(carpeta.strip().strip("\\/"))
    if rel in (".", "..") or ":" in rel or rel.startswith(".." + os.sep):
        raise SystemExit("Escribe la carpeta tal como está dentro del disco, sin la letra. Por ejemplo: CURSOS")
    dentro = [(did, r) for (r,) in bd.execute("SELECT ruta FROM archivos WHERE disco_id=?", (did,))
              if r.lower().startswith(rel.lower() + os.sep)]
    fuera = carpetas_fuera(bd, did)
    if rel.lower() not in (f.lower() for f in fuera):
        if not dentro:
            raise SystemExit(f"En {disco['nombre']} no consta ninguna carpeta «{rel}».")
        fuera.append(rel)
    bd.executemany("DELETE FROM archivos WHERE disco_id=? AND ruta=?", dentro)
    bd.execute("INSERT OR REPLACE INTO ajustes VALUES (?, ?)", (f"fuera-{did}", json.dumps(fuera, ensure_ascii=False)))
    bd.commit()
    print(f"{disco['nombre']}: «{rel}» queda fuera de Forja ({num(len(dentro))} archivos menos en la lista). "
          "En el disco sigue todo igual.")


def asumidos(bd: sqlite3.Connection, did: int) -> dict[str, str]:
    """{ruta en minúsculas: motivo} de lo que está en un solo disco y ya se ha mirado: no preocupa."""
    f = bd.execute("SELECT valor FROM ajustes WHERE clave=?", (f"asumido-{did}",)).fetchone()
    return json.loads(f[0]) if f else {}


def motivo_de(ruta: str, lista: dict[str, str]) -> str | None:
    """El motivo si esa ruta, o una carpeta por encima, está asumida."""
    r = ruta.lower()
    return next((m for a, m in lista.items() if r == a or r.startswith(a + os.sep)), None)


def asumir(bd: sqlite3.Connection, disco: sqlite3.Row, ruta: str, motivo: str) -> None:
    """Carpeta o archivo que puede quedarse con una sola copia. Con motivo vacío, vuelve a contar."""
    did, rel = disco["id"], os.path.normpath(ruta.strip().strip("\\/"))
    lista = asumidos(bd, did)
    if not motivo.strip():
        if lista.pop(rel.lower(), None) is None:
            raise SystemExit(f"En {disco['nombre']} no estaba anotado «{rel}».")
    else:
        if not any(motivo_de(r, {rel.lower(): "x"}) for (r,) in bd.execute("SELECT ruta FROM archivos WHERE disco_id=?", (did,))):
            raise SystemExit(f"En {disco['nombre']} no consta «{rel}».")
        lista[rel.lower()] = motivo.strip()
    bd.execute("INSERT OR REPLACE INTO ajustes VALUES (?, ?)", (f"asumido-{did}", json.dumps(lista, ensure_ascii=False)))
    bd.commit()
    print(f"{disco['nombre']}: «{rel}» {'se queda como está: ' + motivo.strip() if motivo.strip() else 'vuelve a contar como sin copia'}.")


def recorrer(raiz: str, ilegibles: list, saltar: set[str] = frozenset()):
    """Archivos de todo el árbol, sin seguir enlaces (evita bucles y contar dos veces)."""
    pendientes = [raiz]
    while pendientes:
        carpeta = pendientes.pop()
        try:
            with os.scandir(larga(carpeta)) as it:
                entradas = sorted(it, key=lambda e: e.name.lower())
        except OSError as e:
            ilegibles.append((os.path.relpath(carpeta, raiz), str(e.strerror or e)))
            continue
        subcarpetas = []
        for e in entradas:
            ruta = os.path.join(carpeta, e.name)
            try:
                if e.is_symlink() or e.is_junction():
                    continue
                if e.is_dir(follow_symlinks=False):
                    if e.name.lower() not in IGNORAR and os.path.relpath(ruta, raiz).lower() not in saltar:
                        subcarpetas.append(ruta)
                elif e.name.lower() == FICHA:
                    continue
                elif e.is_file(follow_symlinks=False):
                    st = e.stat(follow_symlinks=False)
                    yield ruta, e.name, st
            except OSError as err:
                ilegibles.append((os.path.relpath(ruta, raiz), str(err.strerror or err)))
        pendientes.extend(reversed(subcarpetas))


_FECHA = re.compile(rb"(19[89]\d|20[0-4]\d):([01]\d):([0-3]\d) ([0-2]\d):([0-5]\d):([0-5]\d)")


def leer_huella(ruta: str, tamano: int, ext: str) -> tuple[bytes | None, str | None, str | None]:
    """(huella, fecha de la foto según sus datos internos, error)"""
    try:
        with open(larga(ruta), "rb", buffering=0) as f:
            principio = f.read(TROZO)
            fin = b""
            if tamano > TROZO:
                f.seek(max(TROZO, tamano - TROZO))
                fin = f.read(TROZO)
    except OSError as e:
        return None, None, str(e.strerror or e)
    h = hashlib.sha1(str(tamano).encode() + b"|" + principio + fin).digest()
    fecha = None
    if ext in RAW or ext in FOTO:
        fechas = []
        for g in _FECHA.findall(principio):
            try:
                fechas.append(dt.datetime(*map(int, g)))
            except ValueError:
                pass
        fecha = min(fechas).isoformat(" ") if fechas else None  # la más antigua: las demás son de ediciones
    return h, fecha, None


def censar(bd: sqlite3.Connection, raiz: Path, disco: sqlite3.Row) -> None:
    did, base = disco["id"], str(raiz)
    pasada = disco["pasada"] + 1
    t0 = time.time()

    print(f"\n{disco['nombre']} · {raiz} — 1/2 recorriendo carpetas…")
    ilegibles: list = []
    silo = carpetas_de_silo(base)
    if silo:
        print(f"   {num(len(silo))} carpetas son de Silo y ya están en su catálogo: me las salto.")
    bd.execute("INSERT OR REPLACE INTO ajustes VALUES (?, ?)", (f"silo-{did}", str(len(silo))))
    fuera = carpetas_fuera(bd, did)
    if fuera:
        print(f"   Fuera de Forja, me las salto: {', '.join(fuera)}")
    lote, total, bytes_, aviso = [], 0, 0, time.time()
    # Si cambió de tamaño o fecha, la huella vieja ya no vale.
    sql = """INSERT INTO archivos (disco_id, ruta, carpeta, nombre, ext, tam, mtime, creado, pasada) VALUES (?,?,?,?,?,?,?,?,?)
        ON CONFLICT (disco_id, ruta) DO UPDATE SET
          huella = CASE WHEN tam = excluded.tam AND mtime = excluded.mtime THEN huella END,
          fecha_foto = CASE WHEN tam = excluded.tam AND mtime = excluded.mtime THEN fecha_foto END,
          error = NULL, tam = excluded.tam, mtime = excluded.mtime, creado = excluded.creado, pasada = excluded.pasada"""
    for ruta, nombre, st in recorrer(base, ilegibles, silo | {f.lower() for f in fuera}):
        rel = limpia(os.path.relpath(ruta, base))
        nombre = limpia(nombre)
        creado = getattr(st, "st_birthtime", st.st_ctime)
        lote.append((did, rel, os.path.dirname(rel), nombre, os.path.splitext(nombre)[1][1:].lower(), st.st_size,
                     int(st.st_mtime), int(creado), pasada))
        total += 1
        bytes_ += st.st_size
        if len(lote) >= 2000:
            bd.executemany(sql, lote)
            bd.commit()
            lote.clear()
        if time.time() - aviso > 2:
            aviso = time.time()
            print(f"\r   {num(total)} archivos, {tam(bytes_)}   ", end="", flush=True)
    bd.executemany(sql, lote)
    bd.commit()
    if not os.path.isdir(base) or not os.listdir(base):
        raise DiscoPerdido("el disco se ha desconectado a mitad del recorrido")
    print(f"\r   {num(total)} archivos, {tam(bytes_)}, en {time.time() - t0:.0f} s        ")

    # Lo que ya no está. Lo que cuelga de una carpeta que no se pudo abrir se conserva: no consta que se haya borrado.
    bd.execute("DELETE FROM carpetas_ilegibles WHERE disco_id=?", (did,))
    bd.executemany("INSERT INTO carpetas_ilegibles VALUES (?,?,?)", [(did, limpia(r), e) for r, e in ilegibles])
    for r, _ in ilegibles:
        r = limpia(r)
        bd.execute("UPDATE archivos SET pasada=? WHERE disco_id=? AND (ruta=? OR substr(ruta, 1, ?)=?)",
                   (pasada, did, r, len(r) + 1, r + os.sep))
    bd.execute("DELETE FROM archivos WHERE disco_id=? AND pasada<>?", (did, pasada))
    bd.execute("UPDATE discos SET pasada=? WHERE id=?", (pasada, did))
    bd.commit()

    marcas = ",".join("?" * len(CON_HUELLA))
    filas = bd.execute(f"""SELECT ruta, tam, ext FROM archivos WHERE disco_id=? AND huella IS NULL AND tam>0
        AND (ext IN ({marcas}) OR tam>=?) ORDER BY ruta""", (did, *CON_HUELLA, MINIMO_RESTO)).fetchall()
    # Un disco mecánico va más lento con varias lecturas a la vez.
    hilos = 8 if disco["medio"] == "SSD" else 1
    print(f"   2/2 huellas: {num(len(filas))} archivos por leer. Puedes cortar con Ctrl+C y seguir otro día.")
    t1 = aviso = time.time()
    hechos = 0

    def una(f):
        h, fecha, error = leer_huella(os.path.join(base, f["ruta"]), f["tam"], f["ext"])
        return h, fecha, error, did, f["ruta"]

    with ThreadPoolExecutor(hilos) as grupo:
        for i in range(0, len(filas), 400):
            res = list(grupo.map(una, filas[i:i + 400]))
            if any(r[2] for r in res) and not os.path.isdir(base):
                raise DiscoPerdido("el disco se ha desconectado leyendo huellas")
            bd.executemany("UPDATE archivos SET huella=?, fecha_foto=?, error=? WHERE disco_id=? AND ruta=?", res)
            bd.commit()
            hechos += len(res)
            if time.time() - aviso > 2:
                aviso = time.time()
                falta = (aviso - t1) / hechos * (len(filas) - hechos)
                print(f"\r   {num(hechos)} de {num(len(filas))} · quedan unos {falta / 60:.0f} min   ", end="", flush=True)
    bd.execute("UPDATE discos SET censado_en=? WHERE id=?", (dt.datetime.now().isoformat(" ", "seconds"), did))
    bd.commit()
    print(f"\r   Terminado en {(time.time() - t0) / 60:.1f} min.                              ")


# --------------------------------------------------------------------------- informe

def aparato(d: sqlite3.Row) -> str:
    return d["serie_disco"] or f"#{d['id']}"


def informe(bd: sqlite3.Connection, disco: sqlite3.Row) -> None:
    did = disco["id"]
    uno = lambda s, *a: bd.execute(s, a).fetchone()
    todos = {d["id"]: d for d in bd.execute("SELECT * FROM discos")}
    n, b = uno("SELECT COUNT(*), COALESCE(SUM(tam),0) FROM archivos WHERE disco_id=?", did)
    print(f"\n{'=' * 70}\n{disco['nombre']} «{disco['etiqueta']}» · {disco['modelo'] or ''} · {tam(disco['capacidad'])}, libres {tam(disco['libre'])}")
    print(f"Lo que dijiste: {disco['nota'] or '(sin nota)'}")
    if not disco["censado_en"]:
        print("OJO: censo sin terminar. Vuelve a lanzarlo con el disco conectado.")
    print(f"Lo que hay: {num(n)} archivos, {tam(b)}")
    mismos = [d["nombre"] for d in todos.values() if d["id"] != did and aparato(d) == aparato(disco)]
    if mismos:
        print(f"Es el mismo aparato que {', '.join(mismos)}: entre ellos no cuentan como copia.")

    print("\nPor tipo")
    vistos: set = set()
    for nombre, exts in TIPOS:
        c, s = uno(f"SELECT COUNT(*), COALESCE(SUM(tam),0) FROM archivos WHERE disco_id=? AND ext IN ({','.join('?' * len(exts))})", did, *exts)
        vistos |= exts
        if c:
            print(f"   {nombre:<24}{num(c):>10}   {tam(s):>10}")
    c, s = uno(f"SELECT COUNT(*), COALESCE(SUM(tam),0) FROM archivos WHERE disco_id=? AND ext NOT IN ({','.join('?' * len(vistos))})", did, *vistos)
    print(f"   {'Otros':<24}{num(c):>10}   {tam(s):>10}")

    print("\nCarpetas que más ocupan")
    grupos: dict = {}
    for f in bd.execute("SELECT carpeta, COUNT(*) n, SUM(tam) s FROM archivos WHERE disco_id=? GROUP BY carpeta", (did,)):
        g = grupos.setdefault(os.sep.join(f["carpeta"].split(os.sep)[:2]) or "(sueltos)", [0, 0])
        g[0] += f["n"]
        g[1] += f["s"]
    for c, (n_, s_) in sorted(grupos.items(), key=lambda g: -g[1][1])[:15]:
        print(f"   {tam(s_):>10}  {num(n_):>8}  {c[:95]}")

    # Comparación con los demás aparatos: qué parte de este ya se ha visto en cada uno.
    con, con_b = uno("SELECT COUNT(*), COALESCE(SUM(tam),0) FROM archivos WHERE disco_id=? AND huella IS NOT NULL", did)
    otros = [d for d in todos.values() if aparato(d) != aparato(disco)]
    print("\nFrente a los otros discos censados")
    if not otros:
        print("   Es el primer aparato: todavía no hay con qué comparar.")
    for d in otros:
        c, s = uno("""SELECT COUNT(*), COALESCE(SUM(tam),0) FROM archivos a WHERE disco_id=? AND huella IS NOT NULL
            AND EXISTS (SELECT 1 FROM archivos o WHERE o.huella=a.huella AND o.disco_id=?)""", did, d["id"])
        if c:
            pc = 100 * s / con_b if con_b else 0
            print(f"   {d['nombre']} «{d['etiqueta']}»: {pc:.0f} % de este disco también está ahí ({num(c)} archivos, {tam(s)})"
                  + ("  ← casi todo" if pc >= 90 else ""))
    if otros:
        ids = [d["id"] for d in otros]
        c, s = uno(f"""SELECT COUNT(*), COALESCE(SUM(tam),0) FROM archivos a WHERE disco_id=? AND huella IS NOT NULL
            AND NOT EXISTS (SELECT 1 FROM archivos o WHERE o.huella=a.huella AND o.disco_id IN ({','.join('?' * len(ids))}))""", did, *ids)
        print(f"   Solo está aquí, de lo censado hasta ahora: {num(c)} archivos, {tam(s)}")

    c, s = uno("""SELECT COALESCE(SUM(n-1),0), COALESCE(SUM((n-1)*t),0) FROM
        (SELECT COUNT(*) n, MAX(tam) t FROM archivos WHERE disco_id=? AND huella IS NOT NULL GROUP BY huella HAVING n>1)""", did)
    print(f"\nRepetido dentro del propio disco: {num(c)} archivos de más, {tam(s)}")
    if c:
        for f in bd.execute("""SELECT MIN(ruta) a, MAX(ruta) b, COUNT(*) n, MAX(tam) t FROM archivos WHERE disco_id=? AND huella IS NOT NULL
                GROUP BY huella HAVING n>1 ORDER BY (n-1)*t DESC LIMIT 5""", (did,)):
            print(f"   {tam(f['t'])} × {f['n']}\n      {f['a']}\n      {f['b']}")

    cobertura(bd, disco)
    malos = bd.execute("SELECT ruta, error FROM archivos WHERE disco_id=? AND error IS NOT NULL", (did,)).fetchall()
    malas = bd.execute("SELECT ruta, error FROM carpetas_ilegibles WHERE disco_id=?", (did,)).fetchall()
    if malos or malas:
        print(f"\nNo se han podido leer: {len(malos)} archivos y {len(malas)} carpetas")
        for f in (malas + malos)[:15]:
            print(f"   {f['ruta']}: {f['error']}")
    print("=" * 70)


def pareja(bd: sqlite3.Connection, original: str) -> dict:
    """Qué hay en un original que no esté en sus copias, y al revés. Hace falta tenerlos todos censados."""
    nombres = [f["nombre"] for f in bd.execute("SELECT nombre FROM etiquetas WHERE copia_de=? ORDER BY rowid", (original,))]
    censados = {f["nombre"]: f["id"] for f in bd.execute("SELECT id, nombre FROM discos WHERE censado_en IS NOT NULL")}
    res = {"original": original, "copias": nombres, "sin_censar": [n for n in [original, *nombres] if n not in censados]}
    if not nombres or res["sin_censar"]:
        return res
    o, ids = [censados[original]], [censados[n] for n in nombres]
    for clave, de, en in (("falta", o, ids), ("sobra", ids, o)):
        filas = bd.execute(f"""SELECT carpeta, COUNT(*) n, SUM(tam) s FROM archivos a WHERE disco_id IN ({','.join('?' * len(de))})
            AND huella IS NOT NULL AND NOT EXISTS (SELECT 1 FROM archivos x WHERE x.huella=a.huella AND x.disco_id IN ({','.join('?' * len(en))}))
            GROUP BY carpeta ORDER BY s DESC""", (*de, *en)).fetchall()
        res[clave] = {"archivos": sum(f["n"] for f in filas), "bytes": sum(f["s"] for f in filas),
                      "carpetas": [[f["carpeta"], f["n"], f["s"]] for f in filas[:12]]}
    return res


def cobertura(bd: sqlite3.Connection, disco: sqlite3.Row) -> None:
    """Si este disco tiene copias apuntadas (o es una de ellas): qué le falta a la copia."""
    e = bd.execute("SELECT copia_de FROM etiquetas WHERE nombre=?", (disco["nombre"],)).fetchone()
    p = pareja(bd, (e and e["copia_de"]) or disco["nombre"])
    if not p["copias"]:
        return
    print(f"\n¿Está completa la copia de {p['original']}?  (copias: {', '.join(p['copias'])})")
    if p["sin_censar"]:
        print(f"   Se sabrá cuando esté censado también: {', '.join(p['sin_censar'])}")
        return
    for texto, clave in (("Está en el original y falta en la copia", "falta"), ("Está en la copia y no en el original", "sobra")):
        print(f"   {texto}: {num(p[clave]['archivos'])} archivos, {tam(p[clave]['bytes'])}")
        for c, n, b in p[clave]["carpetas"][:8]:
            print(f"      {tam(b):>10}  {num(n):>7}  {c[:90]}")
    print("   (Solo archivos con huella: fotos, vídeo, audio, catálogos y lo que pasa de 1 MB.)")


# --------------------------------------------------------------------------- resumen para Trackbitos

_CACHE = re.compile(r"(\.lrdata|^cache|cache$|^cacheclip|^proxies$|^thumbnails$|^node_modules$|^\.[^.]|^\.git$)", re.IGNORECASE)
NIVELES = 7


def plegar(carpeta: str) -> tuple[str, bool]:
    """(carpeta para el resumen, si es caché). Una caché se queda en su carpeta madre: dentro hay miles."""
    partes = carpeta.split(os.sep) if carpeta else []
    for i, x in enumerate(partes):
        if _CACHE.search(x):
            return os.sep.join(partes[:i + 1][:NIVELES]), True
    return os.sep.join(partes[:NIVELES]), False


def en_originales(bd: sqlite3.Connection) -> dict:
    """Qué hay en los discos originales, por tipo. Lo que esté en dos originales se cuenta una vez."""
    ids = [f["id"] for f in bd.execute("SELECT d.id FROM discos d JOIN etiquetas e ON e.nombre=d.nombre WHERE e.copia_de IS NULL AND d.censado_en IS NOT NULL")]
    tipo_de = {e: n for n, exts in TIPOS for e in exts}
    tipos, vistas, repetido, plegadas = {}, set(), 0, {}
    for carpeta, ext, t, h in bd.execute(f"SELECT carpeta, ext, tam, huella FROM archivos WHERE disco_id IN ({','.join('?' * len(ids))})", ids):
        if h is not None:
            if h in vistas:
                repetido += t
                continue
            vistas.add(h)
        if carpeta not in plegadas:
            plegadas[carpeta] = plegar(carpeta)[1]
        tipo = "Otros" if plegadas[carpeta] else tipo_de.get(ext, "Otros")
        if tipo == "Foto":
            tipo = "JPG" if ext in ("jpg", "jpeg") else "TIFF y Photoshop"
        x = tipos.setdefault(tipo, [0, 0])
        x[0] += 1
        x[1] += t
    return {"tipos": tipos, "repetido": repetido}


def resumen(bd: sqlite3.Connection) -> dict:
    """
    Solo números y nombres de carpeta; la lista de archivos no sale del PC.
    «Solo aquí» = fotos, vídeo, audio y catálogos (sin cachés) que no se han
    visto en ningún otro aparato.
    """
    discos = {d["id"]: d for d in bd.execute("SELECT * FROM discos WHERE censado_en IS NOT NULL ORDER BY id")}
    donde: dict = {}
    for h, d in bd.execute("SELECT DISTINCT huella, disco_id FROM archivos WHERE huella IS NOT NULL"):
        if d in discos:
            donde[h] = donde.get(h, ()) + (d,)
    tipo_de = {e: n for n, exts in TIPOS for e in exts}
    carpetas: dict = {}
    salida = {d: {"archivos": 0, "bytes": 0, "solo_archivos": 0, "solo_bytes": 0, "asumido": {}, "tipos": {}} for d in discos}
    asumido = {d: asumidos(bd, d) for d in discos}
    plegadas: dict = {}
    for did, ruta_archivo, carpeta, ext, t, h in bd.execute("SELECT disco_id, ruta, carpeta, ext, tam, huella FROM archivos"):
        if did not in discos:
            continue
        if carpeta not in plegadas:
            plegadas[carpeta] = plegar(carpeta)
        ruta, cache = plegadas[carpeta]
        tipo = "Otros" if cache else tipo_de.get(ext, "Otros")
        c = carpetas.setdefault((did, ruta), [0, 0, 0, 0, 0, set(), 0, 0])
        s = salida[did]
        c[0] += 1
        c[1] += t
        s["archivos"] += 1
        s["bytes"] += t
        x = s["tipos"].setdefault(tipo, [0, 0])
        x[0] += 1
        x[1] += t
        if h is None or tipo == "Otros":
            continue
        c[2] += t
        fuera = [o for o in donde[h] if aparato(discos[o]) != aparato(discos[did])]
        if fuera:
            c[5].update(fuera)
        elif motivo := motivo_de(ruta_archivo, asumido[did]):
            c[6] += 1
            c[7] += t
            x = s["asumido"].setdefault(motivo, [0, 0])
            x[0] += 1
            x[1] += t
        else:
            c[3] += 1
            c[4] += t
            s["solo_archivos"] += 1
            s["solo_bytes"] += t
    etiquetas = [dict(e) for e in bd.execute("SELECT * FROM etiquetas ORDER BY rowid")]
    for did, d in discos.items():
        malos = bd.execute("SELECT (SELECT COUNT(*) FROM archivos WHERE disco_id=? AND error IS NOT NULL) + (SELECT COUNT(*) FROM carpetas_ilegibles WHERE disco_id=?)", (did, did)).fetchone()[0]
        salida[did].update({k: d[k] for k in ("id", "nombre", "etiqueta", "modelo", "medio", "capacidad", "libre", "nota", "censado_en")})
        silo = bd.execute("SELECT valor FROM ajustes WHERE clave=?", (f"silo-{did}",)).fetchone()
        salida[did].update(ilegibles=malos, silo=int(silo[0]) if silo else 0, mismo_aparato=[o["nombre"] for o in discos.values() if o["id"] != did and aparato(o) == aparato(d)],
                           copia_de=next((e["copia_de"] for e in etiquetas if e["nombre"] == d["nombre"]), None))
    con_copia = [e["nombre"] for e in etiquetas if not e["copia_de"]]
    return {
        "discos": list(salida.values()),
        "etiquetas": etiquetas,
        "parejas": [pareja(bd, n) for n in con_copia],
        "originales": en_originales(bd),
        "carpetas": [[did, r or "(sueltos)", c[0], c[1], c[2], c[3], c[4], c[6], c[7], ", ".join(discos[o]["nombre"] for o in sorted(c[5]))]
                     for (did, r), c in carpetas.items()],
    }


def enviar(bd: sqlite3.Connection) -> bool:
    if not CONFIG.is_file():
        print("Sin Trackbitos configurado (falta forja-agente/config.json): el resumen se queda en este PC.")
        return False
    config = json.loads(CONFIG.read_text(encoding="utf-8"))
    r = resumen(bd)
    try:
        # En tandas y con un «fin»: mientras tanto la web sigue enseñando el resumen anterior.
        censo = api_post(config, "/forja/agente/censo", {k: r[k] for k in ("discos", "etiquetas", "parejas", "originales")})["censo_id"]
        for i in range(0, len(r["carpetas"]), 1000):
            api_post(config, f"/forja/agente/censo/{censo}/carpetas", {"filas": r["carpetas"][i:i + 1000]})
        api_post(config, f"/forja/agente/censo/{censo}/fin", {"carpetas": len(r["carpetas"])})
    except (RuntimeError, OSError, ValueError, KeyError) as e:
        print(f"AVISO: el resumen no ha llegado a Trackbitos: {e}\nRepítelo con: forja --web")
        return False
    print(f"Resumen en {config['api_base'].rstrip('/')}/forja · {len(r['discos'])} discos, {num(len(r['carpetas']))} carpetas")
    return True


def copiar_base(bd: sqlite3.Connection) -> None:
    f = bd.execute("SELECT valor FROM ajustes WHERE clave='copia'").fetchone()
    if not f:
        return
    destino = Path(f["valor"])
    try:
        destino.mkdir(parents=True, exist_ok=True)
        tmp = destino / "censo.sqlite.tmp"
        tmp.unlink(missing_ok=True)
        salida = sqlite3.connect(tmp)
        try:
            bd.backup(salida)
        finally:
            salida.close()
        os.replace(tmp, destino / "censo.sqlite")
        print(f"Copia de la lista guardada en {destino}")
    except (OSError, sqlite3.Error) as e:
        print(f"AVISO: no se ha podido copiar la lista a {destino}: {e}")


def por_nombre(bd: sqlite3.Connection, nombre: str) -> sqlite3.Row:
    f = bd.execute("SELECT * FROM discos WHERE nombre=? COLLATE NOCASE", (nombre,)).fetchone()
    if not f:
        raise SystemExit(f"No hay ningún disco {nombre}. Míralos con: forja --discos")
    return f


def elegir(bd: sqlite3.Connection) -> Path | None:
    while True:
        raices = raices_montadas()
        print("\nDiscos conectados")
        for r in raices:
            try:
                d = identificar(r)
            except OSError:
                continue
            f = buscar(bd, d)
            estado = "nuevo" if f is None else f"{f['nombre']}, " + (f"censado el {f['censado_en'][:10]}" if f["censado_en"] else "a medias")
            print(f"   {r}  «{d['etiqueta']}»  {tam(d['capacidad'])}  · {estado}")
        r = input("Letra del disco a censar (Enter: volver a mirar; s: salir): ").strip().rstrip(":\\").upper()
        if r == "S":
            return None
        if r and Path(f"{r}:\\") in raices:
            return Path(f"{r}:\\")


def main() -> int:
    sys.stdout.reconfigure(encoding="utf-8", errors="replace")
    p = argparse.ArgumentParser(prog="forja", description="Censo de discos. Solo lectura.")
    p.add_argument("discos", nargs="*", help="letras o nombres a censar, p. ej. H: BKRAW-23")
    p.add_argument("--discos", dest="lista", action="store_true", help="lista los discos censados")
    p.add_argument("--conectados", action="store_true", help="qué disco es cada letra")
    p.add_argument("--identificar", action="store_true", help="escribe la ficha en los conectados, o solo en los que digas")
    p.add_argument("--informe", metavar="DISCO")
    p.add_argument("--nota", nargs="+", metavar="TEXTO", help='VID23 "qué es"; o solo el texto, al censar un disco')
    p.add_argument("--fuera", nargs=2, metavar=("DISCO", "CARPETA"), help="esa carpeta no es de Forja: no censarla más")
    p.add_argument("--asumir", nargs=3, metavar=("DISCO", "RUTA", "MOTIVO"),
                   help='eso puede quedarse con una sola copia (en azul, no en rojo); con motivo "" se deshace')
    p.add_argument("--web", action="store_true", help="manda el resumen a Trackbitos")
    p.add_argument("--copia", metavar="CARPETA", help="dónde dejar una copia de la lista tras cada censo")
    a = p.parse_args()
    bd = abrir_bd()

    if a.copia:
        bd.execute("INSERT OR REPLACE INTO ajustes VALUES ('copia', ?)", (a.copia,))
        bd.commit()
        copiar_base(bd)
        return 0
    if a.fuera:
        dejar_fuera(bd, por_nombre(bd, a.fuera[0]), a.fuera[1])
        copiar_base(bd)
        return 0 if enviar(bd) else 1
    if a.asumir:
        asumir(bd, por_nombre(bd, a.asumir[0]), a.asumir[1], a.asumir[2])
        copiar_base(bd)
        return 0 if enviar(bd) else 1
    if a.conectados or a.identificar:
        return identificar_discos(bd, a.identificar, [x.lower() for x in a.discos])
    if a.web:
        return 0 if enviar(bd) else 1
    if a.lista:
        for d in bd.execute("SELECT * FROM discos ORDER BY id").fetchall():
            n, b = bd.execute("SELECT COUNT(*), SUM(tam) FROM archivos WHERE disco_id=?", (d["id"],)).fetchone()
            print(f"{d['nombre']}  «{d['etiqueta']}»  {tam(d['capacidad'])}  {num(n)} archivos, {tam(b)}"
                  f"  {'censado ' + d['censado_en'][:10] if d['censado_en'] else 'A MEDIAS'}\n      {d['nota'] or '(sin nota)'}")
        return 0
    if a.informe:
        informe(bd, por_nombre(bd, a.informe))
        return 0
    if a.nota and not a.discos:
        if len(a.nota) < 2:
            raise SystemExit('Uso: forja --nota VID23 "qué es"')
        d = por_nombre(bd, a.nota[0])
        bd.execute("UPDATE discos SET nota=? WHERE id=?", (" ".join(a.nota[1:]), d["id"]))
        bd.commit()
        print(f"Nota de {d['nombre']} cambiada.")
        return 0

    cola = []
    for x in a.discos:
        letra = x.rstrip(":\\/")
        if len(letra) == 1:
            cola.append(Path(letra.upper() + ":\\"))
        elif bd.execute("SELECT 1 FROM discos WHERE nombre=? COLLATE NOCASE", (x,)).fetchone():
            raiz = montado(bd, x)
            if raiz is None:
                raise SystemExit(f"{x} no está conectado.")
            cola.append(raiz)
        else:
            cola.append(Path(x))
    preguntar = not cola
    try:
        while True:
            raiz = cola.pop(0) if cola else (elegir(bd) if preguntar else None)
            if raiz is None:
                return 0
            if not raiz.is_dir():
                print(f"{raiz} no está conectado.")
                continue
            disco = registrar(bd, raiz, " ".join(a.nota) if a.nota else None)
            try:
                censar(bd, raiz, disco)
            except DiscoPerdido as e:
                print(f"\n{disco['nombre']}: {e}. Lo leído hasta ahora está guardado; vuelve a lanzarlo.")
                continue
            informe(bd, bd.execute("SELECT * FROM discos WHERE id=?", (disco["id"],)).fetchone())
            copiar_base(bd)
            enviar(bd)
    except (KeyboardInterrupt, EOFError):
        print("\nCortado. Lo leído está guardado: la próxima vez sigue por donde iba.")
        return 1
    finally:
        bd.close()


if __name__ == "__main__":
    sys.exit(main())
