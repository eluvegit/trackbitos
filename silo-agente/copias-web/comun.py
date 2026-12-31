import json,subprocess,ctypes,sys,os,time
from pathlib import Path
sys.stdout.reconfigure(encoding='utf8',errors='replace')
k=ctypes.windll.kernel32; k.GetCurrentProcess.restype=ctypes.c_void_p; k.SetPriorityClass(ctypes.c_void_p(k.GetCurrentProcess()),int(os.environ.get('PRIO','0x80'),16)) # 0x80 alta, 0x4000 baja
L=json.load(open('C:/ServBay/silo-conversion/lista.json',encoding='utf8'))
def origen(f): return Path('J:/')/f['c']/f['n']
def destino(base,f,ext):
    p=Path(base)/f['id']/(f['n']+ext); p.parent.mkdir(parents=True,exist_ok=True); return p
def run(*a,**k): return subprocess.run(a,capture_output=True,stdin=subprocess.DEVNULL,**k)
def info(p):
    j=json.loads(run('ffprobe','-v','error','-show_entries','format=duration:stream=codec_type','-of','json',str(p),timeout=60).stdout or b'{}')
    return float(j['format']['duration']),any(s['codec_type']=='audio' for s in j['streams'])
def esc(n): return f"scale='trunc(iw*sar/2)*2':ih,setsar=1,scale='if(gt(iw,ih),-2,min({n},trunc(iw/2)*2))':'if(gt(iw,ih),min({n},trunc(ih/2)*2),-2)'"
AV1=['-c:v','libsvtav1','-preset','5','-crf','50','-svtav1-params','lp=5','-g','240','-pix_fmt','yuv420p','-c:a','libopus','-b:a','40k','-ac','2','-map_metadata','-1','-map_chapters','-1']
k.SetThreadExecutionState(ctypes.c_uint(0x80000001)) # que el PC no se suspenda mientras dura
