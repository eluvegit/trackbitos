#!/usr/bin/env python3
"""
silo --web: copias comprimidas de Silo para verlas en Trackbitos.

  silo --web          convierte lo nuevo de J:\\ (fotos, vídeos y resúmenes)
  silo --web subir    además sube a Hostinger lo que falte allí
  silo --web ver      solo cuenta lo que falta; no convierte ni sube nada

Se puede cortar y repetir cuando sea: solo hace lo pendiente. De J:\\ solo lee.
Lo que ya no está en J:\\ (borrado o renombrado) se avisa, no se borra.
"""
import ftplib
import json
import os
import sys
import threading
import time
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

AQUI = Path(__file__).resolve().parent
REPO = AQUI.parent.parent
TRABAJO = Path('C:/ServBay/silo-conversion')
FOTOS, VIDEOS = Path('C:/ServBay/silo-fotos'), Path('C:/ServBay/silo-videos')
ESTADO = TRABAJO / 'estado.json'
REMOTO = '/trackbitos/writable/silo-web'
CONEXIONES = 3   # con más, el hosting puede cortar
os.environ.setdefault('PRIO', '0x4000')


def catalogo():
    """La lista sale de J:, con el mismo criterio que el agente: ficheros sueltos de cada carpeta «ID fecha …»."""
    if not Path('J:/').exists():
        return False
    sys.path.insert(0, str(AQUI.parent))
    import agente
    negra = {n.lower() for n in json.loads((AQUI.parent / 'config.json').read_text('utf8')).get('lista_negra', [])}
    lista = []
    for d in sorted(os.scandir('J:/'), key=lambda d: d.name):
        if not d.is_dir() or d.name.lower() in negra or not agente._RE_CANDIDATA.match(d.name):
            continue
        for f in sorted(os.scandir(d.path), key=lambda f: f.name):
            tipo = agente._tipo_extension(f.name) if f.is_file() and not f.name.startswith('.') else 'otro'
            if tipo != 'otro':
                lista.append({'id': d.name.split()[0], 'c': d.name, 'n': f.name, 't': tipo, 'b': f.stat().st_size})
    (TRABAJO / 'lista.json').write_text(json.dumps(lista, ensure_ascii=False), 'utf8')
    return True


def clave(f):
    return f"{f['t']}/{f['id']}/{f['n']}"


def copia(f):
    return (FOTOS if f['t'] == 'foto' else VIDEOS) / f['id'] / (f['n'] + ('.avif' if f['t'] == 'foto' else '.webm'))


def tanda(nombre, fn, lista, hilos, malos):
    if not lista:
        return []
    hechos, ok, t = 0, [], time.time()
    visto = t
    with ThreadPoolExecutor(hilos) as x:
        for r in x.map(fn, lista):
            hechos += 1
            if r and r[0] == 'ERROR':
                malos.append(f"{r[1]['c']}/{r[1]['n']}: {' '.join(str(r[2]).split())[-160:]}")
            else:
                ok.append(r)
            if hechos == len(lista) or time.time() - visto > 20:
                visto = time.time()
                print(f'  {nombre}: {hechos}/{len(lista)}  ({time.time() - t:.0f} s)', flush=True)
    return ok


def convertir(solo_ver):
    if not catalogo():
        print('No está conectado J:, así que no miro si hay algo nuevo.')
        return
    import comun
    lista = comun.L
    est = json.loads(ESTADO.read_text('utf8')) if ESTADO.exists() else {}

    # Original cambiado con el mismo nombre (otro tamaño): su copia ya no vale.
    cambiados = [f for f in lista if clave(f) in est and est[clave(f)]['b'] != int(f['b'] or 0)]
    viejos = {clave(f) for f in cambiados}
    faltan = [f for f in lista if clave(f) in viejos or not copia(f).is_file()]
    nf, nv = (sum(f['t'] == t for f in faltan) for t in ('foto', 'video'))
    print(f'En J: hay {len(lista)} fotos y vídeos. Por convertir: {nf} fotos y {nv} vídeos'
          + (f' ({len(cambiados)} porque ha cambiado el original).' if cambiados else '.'))

    sabidas = {str(copia(f)).lower() for f in lista}
    sobran = [p for r in (FOTOS, VIDEOS) for p in r.rglob('*') if p.is_file() and not p.name.endswith('.tmp') and p.name != 'indice.json'
              and str(p).lower().replace('.resumen.webm', '.webm') not in sabidas]
    if sobran:
        print(f'Aviso: {len(sobran)} copias ya no están en J: (borradas o renombradas). No las toco; por ejemplo {sobran[0]}')
    if solo_ver:
        return

    malos = []
    if faltan:
        import fotos, videos
        for f in cambiados:
            for p in (copia(f), copia(f).with_name(f['n'] + '.resumen.webm')):
                p.unlink(missing_ok=True)
            est.pop(clave(f), None)
        tanda('Fotos', fotos.una, [f for f in faltan if f['t'] == 'foto'], 16, malos)
        tanda('Vídeos', videos.uno, [f for f in faltan if f['t'] == 'video'], 4, malos)
    for f in lista:
        if copia(f).is_file():
            est.setdefault(clave(f), {})['b'] = int(f['b'] or 0)

    # Resumen para los de más de 5 min; los cortos se apuntan para no volver a mirarlos.
    dudosos = [f for f in lista if f['t'] == 'video' and copia(f).is_file() and not est[clave(f)].get('corto')
               and not copia(f).with_name(f['n'] + '.resumen.webm').is_file()]
    if dudosos:
        import resumen
        def uno(f):
            r = resumen.hacer(f)
            if r is None:
                est[clave(f)]['corto'] = True
            return r
        tanda('Mirando cuáles necesitan resumen', uno, dudosos, 2, malos)
    import indice
    indice.hacer(lista, tanda, malos)
    tmp = ESTADO.with_suffix('.tmp')
    tmp.write_text(json.dumps(est, ensure_ascii=False), 'utf8')
    os.replace(tmp, ESTADO)
    if malos:
        print(f'\n{len(malos)} no se han podido convertir (mira si el original se abre):')
        for m in malos:
            print('  ' + m)


def subir(solo_ver, prueba=0):
    sys.path.insert(0, str(REPO / 'ftp-cli'))
    import subir as ftpcli
    ftpcli.elegir_proyecto(REPO)
    local, abiertas = threading.local(), []

    def linea():
        if not hasattr(local, 'l'):
            local.l = ftpcli.Linea()
            abiertas.append(local.l)
        return local.l

    def listar(ftp, carpeta):
        try:
            return {n: int(d.get('size', 0)) for n, d in ftp.mlsd(f'{REMOTO}/{carpeta}', ['type', 'size']) if d.get('type') == 'file'}
        except ftplib.error_perm as e:
            if ftpcli.no_existe(e):
                return None
            raise

    def pendientes(x):
        grupos = {}
        for raiz, nombre in ((FOTOS, 'fotos'), (VIDEOS, 'videos')):
            for p in raiz.rglob('*'):
                if p.is_file() and '.tmp' not in p.suffixes[-2:]:
                    r = p.relative_to(raiz).as_posix()
                    grupos.setdefault(f'{nombre}/{r.rsplit("/", 1)[0]}', []).append(p)
        carpetas = sorted(grupos)
        hay = dict(zip(carpetas, x.map(lambda c: linea().hacer(listar, c), carpetas)))
        faltan = [(c, p) for c in carpetas for p in grupos[c] if (hay[c] or {}).get(p.name) != p.stat().st_size]
        return faltan, [c for c in carpetas if hay[c] is None]

    def carpeta(ftp, ruta):
        hecho = ''
        for t in ruta.strip('/').split('/'):
            hecho += '/' + t
            try:
                ftp.cwd(hecho)
            except ftplib.error_perm:
                ftp.mkd(hecho)

    def mandar(ftp, ruta, p):
        with open(p, 'rb') as fh:
            ftp.storbinary(f'STOR {ruta}', fh, blocksize=256 * 1024)

    x = ThreadPoolExecutor(CONEXIONES)
    try:
        print('Comparando con Hostinger…', flush=True)
        faltan, nuevas = pendientes(x)
        total = sum(p.stat().st_size for _, p in faltan)
        print(f'Por subir: {len(faltan)} archivos, {total / 1e9:.2f} GB.')
        if solo_ver or not faltan:
            return
        with_ = ftpcli.Linea()
        abiertas.append(with_)
        with_.hacer(carpeta, REMOTO)
        import io
        with_.hacer(lambda f: f.storbinary(f'STOR {REMOTO}/.htaccess', io.BytesIO(b'Require all denied\n')))
        faltan.sort(key=lambda a: a[1].stat().st_size)
        if prueba:
            faltan = faltan[::max(1, len(faltan) // prueba)][:prueba]
            total = sum(p.stat().st_size for _, p in faltan)
            nuevas = sorted({c for c, _ in faltan} & set(nuevas))
        for c in nuevas:
            with_.hacer(carpeta, f'{REMOTO}/{c}')
        cerrojo, n, by, t, visto = threading.Lock(), 0, 0, time.time(), 0.0

        def una(a):
            nonlocal n, by, visto
            c, p = a
            linea().hacer(mandar, f'{REMOTO}/{c}/{p.name}', p)
            with cerrojo:
                n += 1
                by += p.stat().st_size
                if time.time() - visto > 20 or n == len(faltan):
                    visto = time.time()
                    print(f'  Subidos {n}/{len(faltan)}  {by / 1e9:.2f} de {total / 1e9:.2f} GB  ({visto - t:.0f} s)', flush=True)
        list(x.map(una, faltan))
        quedan, _ = pendientes(x)   # lo que cuenta es lo que hay allí, con su tamaño
        print('Comprobado: está todo en Hostinger.' if not quedan else f'Faltan {len(quedan)} por subir: repite `silo --web subir`.')
    except ftpcli.Aviso as e:
        sys.exit(str(e))
    except ftplib.all_errors as e:
        sys.exit(f'Se ha cortado la subida ({e}). Lo subido se queda: repite `silo --web subir`.')
    finally:
        x.shutdown(cancel_futures=True)
        for l in abiertas:
            l.cerrar()


if __name__ == '__main__':
    modo = sys.argv[1] if len(sys.argv) > 1 else 'convertir'
    convertir(modo == 'ver')
    if modo in ('ver', 'subir'):
        subir(modo == 'ver', int(sys.argv[2]) if len(sys.argv) > 2 else 0)   # nº: solo unos pocos, de prueba
