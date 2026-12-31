from comun import *
import numpy as np
from concurrent.futures import ThreadPoolExecutor
def nota(p,s):
    b=run('ffmpeg','-v','error','-ss',f'{s:.2f}','-i',str(p),'-frames:v','1','-vf','scale=320:180,format=gray','-f','rawvideo','-').stdout
    if len(b)!=57600: return -1
    a=np.frombuffer(b,np.uint8).reshape(180,320).astype(float); g=np.abs(np.diff(a,axis=0)).mean()+np.abs(np.diff(a,axis=1)).mean()
    return g if 35<a.mean()<225 else g*.1   # descarta casi negro o quemado
def tx(s): s=int(s); return f'{s//3600} h {s%3600//60} min' if s>=3600 else f'{s//60} min'
def resumen(f,d,N=12,S=5):
    p=origen(f); dur,au=info(p); a,b=dur*.04,dur*.96-S; tr=(b-a)/N
    c=[[a+tr*(i+j) for j in(.15,.4,.65,.9)] for i in range(N)]
    el=[max(x,key=lambda s:nota(p,s+S/2)) for x in c]
    arg=[]; fl=[]
    for i,s in enumerate(el):
        arg+=['-ss',f'{s:.2f}','-t',str(S),'-i',str(p)]
        fl.append(f"[{i}:v:0]bwdif=mode=0:deint=1,fps=30,{esc(720)},format=yuv420p,setpts=PTS-STARTPTS[v{i}]")
        if au: fl.append(f"[{i}:a:0]aresample=48000,aformat=channel_layouts=stereo,afade=t=in:d=0.2,afade=t=out:st={S-.2}:d=0.2,asetpts=PTS-STARTPTS[a{i}]")
    fl.append(''.join(f'[v{i}]'+(f'[a{i}]' if au else '') for i in range(N))+f"concat=n={N}:v=1:a={int(au)}[v]"+('[a]' if au else ''))
    fl.append(f"[v]drawtext=fontfile='C\\:/Windows/Fonts/segoeuib.ttf':text='RESUMEN · 1 min de {tx(dur)}':fontcolor=white:fontsize=h/22:box=1:boxcolor=black@0.55:boxborderw=12:x=24:y=h-th-28[o]")
    r=run('ffmpeg','-v','error','-nostdin','-y',*arg,'-filter_complex',';'.join(fl),'-map','[o]',*(['-map','[a]'] if au else []),*AV1,str(d))
    return f['n'],round(dur),[round(s) for s in el],r.returncode,r.stderr.decode('utf8','replace')[-300:],info(d)[0] if not r.returncode else None,d.stat().st_size if d.exists() else 0
def hacer(f):
    d=destino('C:/ServBay/silo-videos',f,'.resumen.webm')
    try:
        if info(origen(f))[0]<=300: return None
        if d.exists(): return 'hecho',f,d.stat().st_size
        t=d.with_name(d.name+'.tmp.webm'); r=resumen(f,t)
        if r[3] or abs(r[5]-60)>2: t.unlink(missing_ok=True); return 'ERROR',f,f'codigo {r[3]} dur {r[5]} '+r[4][-150:]
        os.replace(t,d); return 'ok',f,d.stat().st_size
    except Exception as e: return 'ERROR',f,repr(e)[:150]
if __name__=='__main__':
    t=time.time(); n=0; by=0; err=open('errores-resumenes.txt','w',encoding='utf8')
    with ThreadPoolExecutor(2) as x:
        for r in x.map(hacer,[f for f in L if f['t']=='video']):
            if not r: continue
            n+=1
            if r[0]=='ERROR': err.write(f"{origen(r[1])}\t{r[2]}\n"); err.flush(); print('ERROR',origen(r[1]).name,r[2],flush=True)
            else: by+=r[2]
    print('RESUMENES FIN',n,round(by/1e9,3),'GB',round(time.time()-t),'s',flush=True)
