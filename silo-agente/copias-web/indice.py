"""Un `indice.json` por carpeta, junto a sus fotos: medidas, fecha, color y duración de cada copia.
Con eso la galería coloca el mosaico por días sin abrir ninguna imagen. Solo mira lo que ha cambiado."""
from comun import *
import re, zlib
from collections import defaultdict
from concurrent.futures import ThreadPoolExecutor
from datetime import datetime
from PIL import Image

FOTOS, VIDEOS = Path('C:/ServBay/silo-fotos'), Path('C:/ServBay/silo-videos')
_FECHA = re.compile(r'(?<!\d)((?:19|20)\d\d)[-_.]?(0[1-9]|1[0-2])[-_.]?(0[1-9]|[12]\d|3[01])(?:[-_ .T]+([01]\d|2[0-3])[-_.]?([0-5]\d)[-_.]?[0-5]\d)?(?!\d{3}(?!\d))')


def del_nombre(n):
    m = _FECHA.search(n)
    return m and '-'.join(m.group(1, 2, 3)) + (f'T{m[4]}:{m[5]}' if m[4] else '')


def fecha_buena(s, carpeta):
    """None si no es una fecha real o si se va más de un año de la de su carpeta (reloj de la cámara mal puesto)."""
    try:
        d = datetime.fromisoformat(s)
    except (TypeError, ValueError):
        return None
    m = re.match(r'\S+ (\d{4})', carpeta)
    if d.year < 1990 or d > datetime.now() or (m and abs(d.year - int(m[1])) > 1):
        return None
    return s


def copia(f):
    foto = f['t'] == 'foto'
    return (FOTOS if foto else VIDEOS) / f['id'] / (f['n'] + ('.avif' if foto else '.webm'))


def mirar(f):
    foto, p = f['t'] == 'foto', copia(f)
    try:
        r = {'b': p.stat().st_size}
        if foto:
            with Image.open(p) as im:
                r['w'], r['h'] = im.size
                e = im.getexif()
                s = str(e.get_ifd(0x8769).get(36867) or e.get(306) or '')
                r['c'] = '#%02x%02x%02x' % im.convert('RGB').resize((1, 1), Image.BOX).getpixel((0, 0))
            m = re.match(r'(\d{4}):(\d\d):(\d\d)[ T](\d\d):(\d\d)', s)
            s = m and '{}-{}-{}T{}:{}'.format(*m.groups())
        else:
            j = json.loads(run('ffprobe', '-v', 'error', '-select_streams', 'v:0', '-show_entries', 'format=duration:stream=width,height', '-of', 'json', str(p), timeout=60).stdout)
            r['w'], r['h'] = j['streams'][0]['width'], j['streams'][0]['height']
            r['d'] = round(float(j['format']['duration']))
            # La copia no lleva fecha: la interna está en el original, en hora UTC.
            j = json.loads(run('ffprobe', '-v', 'error', '-show_entries', 'format_tags=creation_time', '-of', 'json', str(origen(f)), timeout=60).stdout or b'{}')
            s = (j.get('format', {}).get('tags') or {}).get('creation_time')
            try:
                s = s and datetime.fromisoformat(s.replace('Z', '+00:00')).astimezone().strftime('%Y-%m-%dT%H:%M')
            except (ValueError, OSError, OverflowError):
                s = None
            s = (del_nombre(f['n']) if fecha_buena(del_nombre(f['n']), f['c']) else None) or s
        r['f'] = fecha_buena(s, f['c']) or fecha_buena(del_nombre(f['n']), f['c'])
        return 'ok', f, r
    except Exception as ex:
        return 'ERROR', f, repr(ex)[:200]


def hacer(lista, tanda, malos):
    grupos, viejo = defaultdict(list), {}
    for f in lista:
        grupos[f['id']].append(f)
    for i in grupos:
        p = FOTOS / i / 'indice.json'
        viejo[i] = json.loads(p.read_text('utf8')) if p.is_file() else {}

    hay = [f for f in lista if copia(f).is_file()]
    faltan = [f for f in hay if viejo[f['id']].get(f['n'], {}).get('b') != copia(f).stat().st_size]
    nuevo = defaultdict(dict)
    for f in hay:
        if f['n'] in viejo[f['id']]:
            nuevo[f['id']][f['n']] = viejo[f['id']][f['n']]
    for _, f, r in tanda('Fechas y medidas', mirar, faltan, 6, malos):
        nuevo[f['id']][f['n']] = r
    for i, d in nuevo.items():
        if d == viejo[i]:
            continue
        t = json.dumps(d, ensure_ascii=False, separators=(',', ':')).encode('utf8')
        # La subida compara por tamaño: el relleno hace que otro contenido pese distinto.
        t += b' ' * (zlib.crc32(t) % 997)
        p = FOTOS / i / 'indice.json'
        p.parent.mkdir(parents=True, exist_ok=True)
        tmp = p.with_name('indice.json.tmp')
        tmp.write_bytes(t)
        os.replace(tmp, p)
