from comun import *
import io
from concurrent.futures import ThreadPoolExecutor
from PIL import Image,ImageOps,ImageCms
import rawpy
Image.MAX_IMAGE_PIXELS=400_000_000
def abrir(p):
    if p.suffix.lower() in('.nef','.dng','.raf'):
        with rawpy.imread(str(p)) as r:
            try:
                t=r.extract_thumb()
                if t.format==rawpy.ThumbFormat.JPEG:
                    im=Image.open(io.BytesIO(t.data))
                    if min(im.size)>=720: return im
            except Exception: pass
            return Image.fromarray(r.postprocess(use_camera_wb=True))
    return Image.open(p)
def una(f):
    p=origen(f); d=destino('C:/ServBay/silo-fotos',f,'.avif')
    if d.exists(): return 'hecha',f,d.stat().st_size
    try:
        im=abrir(p); icc=im.info.get('icc_profile')
        if im.format=='JPEG':
            s=1440/min(im.size)
            if s<1: im.draft(None,(int(im.width*s),int(im.height*s)))
        e=im.getexif(); fecha=e.get_ifd(0x8769).get(36867) or e.get(306)
        im=ImageOps.exif_transpose(im)
        if icc and im.mode in('RGB','CMYK','L'):
            try: im=ImageCms.profileToProfile(im,ImageCms.ImageCmsProfile(io.BytesIO(icc)),ImageCms.createProfile('sRGB'),outputMode='RGB')
            except Exception: pass
        im=im.convert('RGB'); s=720/min(im.size)
        if s<1: im=im.resize((round(im.width*s),round(im.height*s)),Image.LANCZOS)
        x=Image.Exif()
        if fecha: x[306]=str(fecha); x.get_ifd(0x8769)[36867]=str(fecha)
        b=io.BytesIO(); im.info={}; im.save(b,'AVIF',quality=40,speed=4,max_threads=1,exif=x.tobytes())
        t=d.with_name(d.name+'.tmp'); t.write_bytes(b.getvalue()); os.replace(t,d); return 'ok',f,b.tell()
    except Exception as ex: return 'ERROR',f,repr(ex)[:200]
if __name__=='__main__':
    F=[f for f in L if f['t']=='foto']
    if len(sys.argv)>1:
        vis={}; 
        for f in F: vis.setdefault(Path(f['n']).suffix.lower(),[]).append(f)
        F=[f for v in vis.values() for f in v[::max(1,len(v)//4)][:4]]
    t=time.time(); n=0; by=0; malas=[]; err=open('errores-fotos.txt','w',encoding='utf8')
    with ThreadPoolExecutor(32) as x:
        for r,f,z in x.map(una,F):
            n+=1
            if r=='ERROR' and 'truncated' in z: malas.append(f)
            elif r=='ERROR': err.write(f"{origen(f)}\t{z}\n"); err.flush(); print('ERROR',origen(f).name,z,flush=True)
            else: by+=z
            if n%1000==0: print(n,'de',len(F),round(by/1e9,3),'GB',round(time.time()-t),'s',flush=True)
    from PIL import ImageFile
    ImageFile.LOAD_TRUNCATED_IMAGES=True   # las cortadas: se salva lo que haya y se apunta
    for g in malas:
        r,_,z=una(g); by+=z if r!='ERROR' else 0
        err.write(f"{origen(g)}\t{'original cortado, copia hecha con lo que habia' if r!='ERROR' else z}\n"); err.flush()
    print('FOTOS FIN',n,round(by/1e9,4),'GB',round(time.time()-t),'s',flush=True)
