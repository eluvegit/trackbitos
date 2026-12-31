from comun import *
from concurrent.futures import ThreadPoolExecutor
def uno(f):
    p=origen(f); d=destino('C:/ServBay/silo-videos',f,'.webm')
    if d.exists(): return 'hecho',f,d.stat().st_size
    try: dur,_=info(p)
    except Exception as e: return 'ERROR',f,'ilegible '+repr(e)[:80]
    t=d.with_name(d.name+'.tmp')
    r=run('ffmpeg','-v','error','-nostdin','-y','-i',str(p),'-map','0:v:0','-map','0:a:0?','-vf',"bwdif=mode=0:deint=1,fps='min(source_fps,30)',"+esc(720),*AV1,'-f','webm',str(t))
    if r.returncode: t.unlink(missing_ok=True); return 'ERROR',f,r.stderr.decode('utf8','replace')[-200:]
    try: d2=info(t)[0]
    except Exception: d2=0
    if abs(d2-dur)>max(1,dur*.03): os.replace(t,d); return 'ERROR',f,f'duracion {dur:.1f} -> {d2:.1f} (guardado)'
    os.replace(t,d); return 'ok',f,d.stat().st_size
if __name__=='__main__':
    F=sorted((f for f in L if f['t']=='video'),key=lambda f:int(f['b']))
    if len(sys.argv)>1: F=sorted(F,key=lambda f:int(f['b']))[100:1000:180]
    t=time.time(); n=0; by=0; err=open('errores-videos.txt','w',encoding='utf8')
    with ThreadPoolExecutor(4) as x:
        for r,f,z in x.map(uno,F):
            n+=1
            if r=='ERROR': err.write(f"{origen(f)}\t{z}\n"); err.flush(); print('ERROR',origen(f).name,z,flush=True)
            else: by+=z
            if n%100==0: print(n,'de',len(F),round(by/1e9,2),'GB',round(time.time()-t),'s',flush=True)
    print('VIDEOS FIN',n,round(by/1e9,4),'GB',round(time.time()-t),'s',flush=True)
