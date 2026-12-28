"""
subir — sube a producción por FTP lo que hay en los commits de git.

    subir               enseña qué subiría y pregunta
    subir --ver         solo lo enseña, no sube nada
    subir --vigilar     se queda abierto y sube solo cada commit nuevo
    subir --borrar      además borra del servidor lo borrado en git
    subir --dias 90     repasa todo lo cambiado en esos días (la primera vez, 60)
    subir --forzar      sube también lo que en el servidor tiene cambios que no están en git

Sirve para trackbitos y sterclicks (PROYECTOS): sube el de la carpeta en la que
estés. Fuera de los dos no hace nada.

Git solo se LEE. Se sube el contenido del último commit, no lo que esté a medias.
Servidor, usuario y contraseña salen del sitio de cada proyecto en FileZilla en
cada uso: aquí no se guarda ninguna clave.

Lo ya comparado y lo que falta por subir se apunta en ~/.trackbitos/, un fichero por proyecto. Antes de pisar un fichero
se baja el del servidor: si no coincide con ninguna versión de git, alguien lo
cambió allí y se deja como está.
"""
import argparse
import base64
import ftplib
import io
import json
import os
import ssl
import subprocess
import sys
import threading
import time
import xml.etree.ElementTree as ET
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

WWW = Path(__file__).resolve().parent.parent.parent
FILEZILLA = Path(os.environ['APPDATA']) / 'FileZilla' if os.name == 'nt' else Path.home() / '.config/filezilla'
ESTADOS = Path.home() / '.trackbitos'
DIAS_PRIMERA = 60
CONEXIONES = 3  # a la vez, solo para comparar; más y el hosting puede cortar

CARPETAS = ('app/', 'public/')
# sitios: nombres en FileZilla (Windows, Mac). nunca: propios de cada servidor, o subidos desde la web; no se pisan ni se borran.
PROYECTOS = {
    'trackbitos': {
        'sitios': ('Trackbitos', 'eluve.es'), 'remoto': '/trackbitos', 'estado': 'ftp-subido.json',
        'nunca': ('public/index.php', 'public/.htaccess', 'public/images/', 'public/upload/', 'public/uploads/',
                  'public/piezas-img/', 'public/enlaces-img/', 'public/assets/silo/proxies/'),
    },
    'sterclicks': {
        'sitios': ('Sterclicks.es', 'Sterclicks'), 'remoto': '/sterclicks_v2', 'estado': 'ftp-subido-sterclicks.json',
        'nunca': ('public/index.php', 'public/.htaccess', 'public/assets/images/products/',
                  'public/assets/images/email_attachments/', 'public/assets/images/piezas/',
                  'public/assets/images/complementary_images/', 'public/assets/images/huerfanas/'),
    },
}
# Los rellena elegir_proyecto()
REPO = ESTADO = None
PROYECTO = REMOTO = ''
SITIOS = NUNCA = ()
MIGRACIONES = 'app/Database/Migrations/'


class Aviso(Exception):
    """Error que se le cuenta al usuario tal cual, sin traza."""


def elegir_proyecto(carpeta):
    """El proyecto de esa carpeta (o de cualquiera de dentro)."""
    global PROYECTO, REPO, SITIOS, REMOTO, ESTADO, NUNCA
    for nombre, p in PROYECTOS.items():
        if carpeta.resolve().is_relative_to(WWW / nombre):
            PROYECTO, REPO, SITIOS, REMOTO = nombre, WWW / nombre, p['sitios'], p['remoto']
            ESTADO, NUNCA = ESTADOS / p['estado'], p['nunca']
            return
    raise Aviso('Esta carpeta no es de ningún proyecto. Entra antes en una de estas:\n  '
                + '\n  '.join(str(WWW / n) for n in PROYECTOS))


# ------------------------------------------------------------------ git (solo lectura)

def git(*args, entrada=None):
    r = subprocess.run(['git', '-c', 'core.quotepath=off', *args], cwd=REPO, input=entrada, capture_output=True)
    if r.returncode:
        raise Aviso('git: ' + r.stderr.decode('utf-8', 'replace').strip())
    return r.stdout


def lineas(*args):
    return [x for x in git(*args).decode('utf-8').split('\0') if x.strip()]


def head():
    return git('rev-parse', 'HEAD').decode().strip()


def se_sube(ruta):
    return ruta.startswith(CARPETAS) and not ruta.startswith(NUNCA) and not ruta.endswith('.DS_Store')


def blobs(refs):
    """Contenido de varios objetos de git de una vez (None si no existe)."""
    datos, sal, pos = git('cat-file', '--batch', entrada=('\n'.join(refs) + '\n').encode()), [], 0
    for _ in refs:
        fin = datos.index(b'\n', pos)
        cab = datos[pos:fin]
        pos = fin + 1
        if cab.endswith(b' missing'):
            sal.append(None)
            continue
        largo = int(cab.rsplit(b' ', 1)[1])
        sal.append(datos[pos:pos + largo])
        pos += largo + 1
    return sal


def versiones(ruta, commit):
    crudo = git('log', commit, '--format=', '--raw', '--no-abbrev', '--no-renames', '--', ruta).decode('utf-8')
    ids = {campo for l in crudo.splitlines() if l.startswith(':') for campo in l.split()[2:4]} - {'0' * 40}
    return [b for b in blobs(sorted(ids)) if b is not None] if ids else []


def igual(a, b):
    """FileZilla cambia los saltos de línea al subir: no cuentan como diferencia."""
    return a == b or a.replace(b'\r\n', b'\n') == b.replace(b'\r\n', b'\n')


# ------------------------------------------------------------------------------- FTP

class FTPS(ftplib.FTP_TLS):
    """Reutiliza la sesión TLS en los datos: muchos servidores lo exigen."""

    def ntransfercmd(self, cmd, rest=None):
        conn, largo = ftplib.FTP.ntransfercmd(self, cmd, rest)
        if self._prot_p:
            conn = self.context.wrap_socket(conn, server_hostname=self.host, session=self.sock.session)
        return conn, largo


def sitio():
    try:
        raiz = ET.parse(FILEZILLA / 'sitemanager.xml')
    except OSError:
        raise Aviso('No encuentro el gestor de sitios de FileZilla.')
    for s in raiz.iter('Server'):
        nombre = (s.findtext('Name') or '').strip()
        if nombre in SITIOS:
            clave = s.find('Pass')
            if clave is None or clave.get('encoding') != 'base64':
                raise Aviso(f'El sitio «{nombre}» de FileZilla no tiene la contraseña guardada (o usa contraseña maestra).')
            return (s.findtext('Host'), int(s.findtext('Port') or 21), s.findtext('User'),
                    base64.b64decode(clave.text or '').decode('utf-8'))
    raise Aviso(f'No hay ningún sitio «{"» ni «".join(SITIOS)}» en FileZilla.')


def certificados_aceptados(host):
    """Los que ya aceptaste en FileZilla para este servidor."""
    try:
        raiz = ET.parse(FILEZILLA / 'trustedcerts.xml')
    except (OSError, ET.ParseError):
        return set()
    return {(c.findtext('Data') or '').strip().lower() for c in raiz.iter('Certificate') if c.findtext('Host') == host} - {''}


def conectar():
    host, puerto, usuario, clave = sitio()

    def abrir(verificar):
        ctx = ssl.create_default_context()
        ctx.maximum_version = ssl.TLSVersion.TLSv1_2  # con 1.3 la sesión no se puede reutilizar a tiempo
        if not verificar:
            ctx.check_hostname = False
            ctx.verify_mode = ssl.CERT_NONE
        f = FTPS(context=ctx, timeout=40, encoding='utf-8')
        try:
            f.connect(host, puerto)
            f.auth()
        except BaseException:
            f.close()
            raise
        return f

    try:
        ftp = abrir(True)
    except ssl.SSLCertVerificationError:
        ftp = abrir(False)
        if ftp.sock.getpeercert(True).hex() not in certificados_aceptados(host):
            ftp.close()
            raise Aviso('El certificado del servidor ha cambiado. Conéctate una vez con FileZilla, acéptalo y repite.')
    # La contraseña solo viaja con el certificado ya comprobado.
    ftp.login(usuario, clave)
    ftp.prot_p()
    ftp.voidcmd('TYPE I')
    for c in CARPETAS:
        try:
            ftp.cwd(f'{REMOTO}/{c}')
        except ftplib.error_perm:
            raise Aviso(f'En el servidor no existe {REMOTO}/{c}: no sigo.')
    return ftp


def cerrar(ftp):
    try:
        ftp.quit()
    except Exception:
        ftp.close()


class Linea:
    """Una conexión que, si el servidor la corta, se vuelve a abrir y repite."""

    def __init__(self):
        self.ftp = None

    def hacer(self, fn, *args):
        for intento in range(4):
            try:
                if self.ftp is None:
                    self.ftp = conectar()
                return fn(self.ftp, *args)
            except (OSError, EOFError, ftplib.error_temp, ftplib.error_reply, ftplib.error_proto):
                self.cerrar(de_golpe=True)
                if intento == 3:
                    raise
                time.sleep(2 * (intento + 1))

    def cerrar(self, de_golpe=False):
        if self.ftp is not None:
            self.ftp.close() if de_golpe else cerrar(self.ftp)
            self.ftp = None


def bajar_todos(rutas):
    """Contenido en el servidor de cada ruta (None si no está)."""
    local, lineas_abiertas, hechos = threading.local(), [], []

    def una(ruta):
        if not hasattr(local, 'linea'):
            local.linea = Linea()
            lineas_abiertas.append(local.linea)
        datos = local.linea.hacer(bajar, ruta)
        hechos.append(ruta)
        if sys.stdout.isatty():
            print(f'\r  Comparando con el servidor {len(hechos)}/{len(rutas)}', end='', flush=True)
        return datos

    grupo = ThreadPoolExecutor(CONEXIONES)
    try:
        return list(grupo.map(una, rutas))
    finally:
        grupo.shutdown(cancel_futures=True)
        for l in lineas_abiertas:
            l.cerrar()
        if sys.stdout.isatty():
            print('\r' + ' ' * 60 + '\r', end='')


def no_existe(e):
    return 'no such file' in str(e).lower() or 'not found' in str(e).lower()


def bajar(ftp, ruta):
    b = io.BytesIO()
    try:
        ftp.retrbinary(f'RETR {REMOTO}/{ruta}', b.write)
    except ftplib.error_perm as e:
        if no_existe(e):
            return None
        raise
    return b.getvalue()


def crear_carpetas(ftp, ruta):
    partes = ruta.split('/')[:-1]
    for n in range(1, len(partes) + 1):
        d = f'{REMOTO}/' + '/'.join(partes[:n])
        try:
            ftp.cwd(d)
        except ftplib.error_perm:
            ftp.mkd(d)


def poner(ftp, ruta, datos):
    """Sube con otro nombre y renombra: la web nunca ve un fichero a medias."""
    destino, tmp = f'{REMOTO}/{ruta}', f'{REMOTO}/{ruta}.subiendo'
    crear_carpetas(ftp, ruta)
    ftp.storbinary(f'STOR {tmp}', io.BytesIO(datos))
    ftp.voidcmd('TYPE I')
    if ftp.size(tmp) != len(datos):
        ftp.delete(tmp)
        raise Aviso(f'{ruta} ha llegado incompleto; el del servidor sigue como estaba.')
    try:
        ftp.rename(tmp, destino)
    except ftplib.error_perm:  # servidores que no renombran encima de otro
        ftp.delete(destino)
        ftp.rename(tmp, destino)


def quitar(ftp, ruta):
    try:
        ftp.delete(f'{REMOTO}/{ruta}')
    except ftplib.error_perm as e:
        if not no_existe(e):  # si se cortó justo después de borrar, ya no está
            raise


# ---------------------------------------------------------------------------- estado

def leer_estado():
    try:
        return json.loads(ESTADO.read_text('utf-8'))
    except FileNotFoundError:
        return {}


def confirmado():
    estado = leer_estado()
    return bool(estado.get('commit')) and not estado.get('sin_confirmar')


def guardar_estado(commit, pendientes, sin_confirmar=False):
    ESTADO.parent.mkdir(parents=True, exist_ok=True)
    tmp = ESTADO.with_suffix('.tmp')
    estado = {'commit': commit, 'pendientes': sorted(pendientes)}
    if sin_confirmar:  # comparado, pero aún no se ha dicho que sí a ninguna subida
        estado['sin_confirmar'] = True
    tmp.write_text(json.dumps(estado, indent=2, ensure_ascii=False), 'utf-8')
    tmp.replace(ESTADO)


# ------------------------------------------------------------------------------ plan

def candidatos(commit, dias):
    estado = leer_estado()
    rutas = set(estado.get('pendientes', []))
    if estado.get('commit'):
        rutas |= set(lineas('diff', '--name-only', '--no-renames', '-z', estado['commit'], commit))
    if dias or not estado.get('commit'):
        rutas |= {r.strip('\n') for r in lineas('log', commit, f'--since={dias or DIAS_PRIMERA} days ago',
                                                '--no-renames', '--name-only', '--format=', '-z')}
    return sorted(rutas)


def orden(ruta):
    """Lo que usan los demás, antes; las rutas, lo último."""
    if ruta == 'app/Config/Routes.php':
        return 9, ruta
    if ruta.startswith('app/Controllers/'):
        return 8, ruta
    if ruta.startswith('app/Views/'):
        return 7, ruta
    return 1, ruta


def planear(commit, rutas):
    plan = {'nuevo': [], 'cambia': [], 'ajeno': [], 'borrar': []}
    datos = {}
    actuales = blobs([f'{commit}:{r}' for r in rutas]) if rutas else []
    for ruta, local, remoto in zip(rutas, actuales, bajar_todos(rutas)):
        if remoto is None:
            if local is not None:
                plan['nuevo'].append(ruta)
        elif local is None or not igual(remoto, local):
            if not any(igual(remoto, v) for v in versiones(ruta, commit)):
                plan['ajeno'].append(ruta)
            else:
                plan['borrar' if local is None else 'cambia'].append(ruta)
        if local is not None:
            datos[ruta] = local
    return plan, datos


def ensenar(titulo, rutas):
    if rutas:
        print(f'\n{titulo} ({len(rutas)})')
        for r in rutas:
            print('  ' + r)


def pregunta(texto):
    try:
        return input(f'\n{texto} [s/N] ').strip().lower() in ('s', 'si', 'sí')
    except EOFError:
        return False


def pasada(op, solo=False):
    commit = head()
    todas = candidatos(commit, op.dias)
    rutas = [r for r in todas if se_sube(r)]
    print(f'{PROYECTO.upper()} · commit {commit[:7]}: {len(rutas)} ficheros por comprobar.')
    if any(r in ('composer.json', 'composer.lock') for r in todas):
        print('Ojo: ha cambiado composer; vendor/ no se sube desde aquí.')
    if git('status', '--porcelain', '--', *CARPETAS).strip():
        print('Hay cambios sin commit: esos no se suben.')
    if not rutas:
        if not op.ver:
            guardar_estado(commit, [])
        print('Nada que subir.')
        return

    plan, datos = planear(commit, rutas)
    pendientes = set(plan['nuevo'] + plan['cambia'] + plan['ajeno'] + plan['borrar'])
    # Ya comparado: aunque se diga que no o se corte, no hay que repasarlo todo otra vez.
    guardar_estado(commit, pendientes, sin_confirmar=not confirmado())

    ensenar('Nuevos', plan['nuevo'])
    ensenar('Cambian', plan['cambia'])
    ensenar('Borrados en git, siguen en el servidor' + ('' if op.borrar else ' (se quedan; bórralos con --borrar)'), plan['borrar'])
    ensenar('Cambiados en el servidor, no están en git' + (' (se pisan con --forzar)' if op.forzar else ' (NO se tocan)'), plan['ajeno'])

    subir = plan['nuevo'] + plan['cambia'] + ([r for r in plan['ajeno'] if r in datos] if op.forzar else [])
    subir.sort(key=orden)
    borrar = plan['borrar'] if op.borrar else []
    migraciones = [r for r in plan['nuevo'] if r.startswith(MIGRACIONES)]
    if migraciones:
        print(f'\nTrae {len(migraciones)} migraciones: al acabar hay que lanzar en producción  php spark migrate')
    if op.ver:
        print(f'\nSolo mirar: se subirían {len(subir)} y no se ha tocado nada.')
        return

    if subir or borrar:
        # Vigilando va solo, salvo si la web necesita algo a mano o se borra algo.
        if (not solo or migraciones or borrar) and not pregunta(f'¿Subo {len(subir)}' + (f' y borro {len(borrar)}' if borrar else '') + f' en {PROYECTO}, en producción?'):
            print('No se ha subido nada.')
            return
        linea = Linea()
        try:
            for n, ruta in enumerate(subir, 1):
                linea.hacer(poner, ruta, datos[ruta])
                pendientes.discard(ruta)
                print(f'  {n}/{len(subir)} {ruta}')
            for ruta in borrar:
                linea.hacer(quitar, ruta)
                pendientes.discard(ruta)
                print(f'  borrado {ruta}')
        except BaseException:
            guardar_estado(commit, pendientes, sin_confirmar=not confirmado())
            print(f'\nCortado: faltan {len(pendientes)}. Repite «subir» y sigue por donde iba.')
            raise
        finally:
            linea.cerrar()
    guardar_estado(commit, pendientes)
    print(f'\nHecho: {len(subir)} subidos' + (f', {len(borrar)} borrados' if borrar else '') + '.')
    if migraciones:
        print('AHORA, en producción:  php spark migrate')


def vigilar(op):
    print(f'Vigilando {PROYECTO}: subo cada commit nuevo. Ctrl+C para salir.\n')
    visto = None
    while True:
        try:
            actual = head()
            if actual != visto:
                pasada(op, solo=confirmado())  # la primera vez, siempre pregunta
                op.dias = None
                visto = actual
                print(f'\n[{time.strftime("%H:%M")}] Esperando al siguiente commit…')
        except (Aviso, OSError, EOFError, ftplib.Error) as e:
            print(f'Ha fallado: {e}. Reintento en un minuto.')
            time.sleep(60)
        time.sleep(5)


def main():
    p = argparse.ArgumentParser(prog='subir', description='Sube a producción por FTP lo que hay en los commits de git.')
    p.add_argument('--ver', action='store_true', help='solo enseña qué subiría')
    p.add_argument('--vigilar', action='store_true', help='sube solo cada commit nuevo')
    p.add_argument('--borrar', action='store_true', help='borra del servidor lo borrado en git')
    p.add_argument('--forzar', action='store_true', help='pisa también lo cambiado en el servidor')
    p.add_argument('--dias', type=int, help='repasa todo lo cambiado en estos días')
    op = p.parse_args()
    for salida in (sys.stdout, sys.stderr):
        salida.reconfigure(encoding='utf-8')
    if op.ver and op.vigilar:
        p.error('--ver y --vigilar no van juntos')
    try:
        elegir_proyecto(Path.cwd())
        vigilar(op) if op.vigilar else pasada(op)
    except KeyboardInterrupt:
        print('\nHasta luego.')
    except (Aviso, OSError, EOFError, ftplib.Error) as e:
        sys.exit(f'\nHa fallado: {e}')


if __name__ == '__main__':
    main()
