"""
Miniaturas automáticas de piezas STL con tu escena de Blender.

Preparado para "Miniaturas base v002": usa la colección "En ESCENA" y el
material "Grey ABS 3.0". No hay que tocar nada en la escena.

USO:
  Revisar una a una (abre Blender, panel "Miniaturas" en la barra lateral, tecla N):
    blender escena.blend -P miniaturas.py -- carpeta_stl carpeta_salida

  Todo automático, sin abrir ventana:
    blender -b escena.blend -P miniaturas.py -- carpeta_stl carpeta_salida
    (añade  --todas  para rehacer también las que ya tienen miniatura)

  Con  --pendientes  solo se cargan los STL que aún no tienen su JPG.

Los ajustes a mano se guardan en carpeta_salida/ajustes.json y se reutilizan.
El script nunca guarda ni modifica tu archivo .blend.
"""
import json
import math
import sys
from pathlib import Path

import bpy
import numpy as np
from mathutils import Matrix, Vector

# ---------- Configuración ----------
COLECCION = "En ESCENA"   # aquí se coloca cada pieza (lo que haya dentro se quita)
MATERIAL = "Grey ABS 3.0"
CENTRO = (0, 0)           # punto del suelo donde se apoya la pieza
SUELO = 0                 # altura del suelo
LLENADO = 0.84            # parte de la imagen que ocupa la pieza (1 = de borde a borde)
ROTACION = (0, 0, 90)     # giro inicial en grados: de frente a la cámara
# Los modelos generados con IA suelen medir 1 o 2 unidades y venir tumbados
# (vertical en Y). Si la pieza mide esto o menos, se pone de pie sola.
TAMANO_TUMBADA = 2.01
ROTACION_TUMBADA = (90, 0, 90)
ANGULO_SUAVIZADO = 30     # grados; aristas más marcadas que esto se ven vivas
# -----------------------------------

E = {}  # estado de la sesión


# ---------- Preparación ----------
def leer_argumentos():
    args = sys.argv[sys.argv.index("--") + 1:] if "--" in sys.argv else []
    todas, pendientes = "--todas" in args, "--pendientes" in args
    rutas = [a for a in args if not a.startswith("--")]
    base = Path(bpy.data.filepath).parent if bpy.data.filepath else Path.cwd()
    stl = Path(rutas[0]) if rutas else base / "stl"
    salida = Path(rutas[1]) if len(rutas) > 1 else base / "miniaturas"
    return stl.resolve(), salida.resolve(), todas, pendientes


def preparar():
    stl, salida, todas, pendientes = leer_argumentos()
    if not stl.is_dir():
        raise RuntimeError(f"No existe la carpeta de STL: {stl}")
    archivos = sorted(p for p in stl.iterdir() if p.suffix.lower() == ".stl")
    if not archivos:
        raise RuntimeError(f"No hay archivos .stl en {stl}")
    escena = bpy.context.scene
    escena.render.use_file_extension = True   # formato y calidad: los de tu escena (JPEG)
    if pendientes:
        archivos = [p for p in archivos if not (salida / f"{p.stem}{escena.render.file_extension}").exists()]
        if not archivos:
            raise RuntimeError("Todas las piezas tienen ya su miniatura.")
    if not escena.camera:
        raise RuntimeError("La escena no tiene cámara activa.")
    col = bpy.data.collections.get(COLECCION)
    if not col:
        raise RuntimeError(f"Falta la colección {COLECCION} en la escena.")
    material = bpy.data.materials.get(MATERIAL)
    if not material:
        raise RuntimeError(f"Falta el material {MATERIAL} en la escena.")
    material.use_fake_user = True

    salida.mkdir(parents=True, exist_ok=True)
    fichero = salida / "ajustes.json"
    E.update(
        archivos=archivos, salida=salida, todas=todas, fichero=fichero,
        ajustes=json.loads(fichero.read_text(encoding="utf-8")) if fichero.exists() else {},
        col=col, material=material, camara=escena.camera,
        shift=escena.camera.data.shift_y, suelo=SUELO, centro=CENTRO,
        i=0, obj=None, rotacion=None, cargada=None,
    )
    for o in list(col.all_objects):
        bpy.data.objects.remove(o, do_unlink=True)


# ---------- Carga y encuadre ----------
def importar(ruta):
    antes = set(bpy.data.objects)
    if hasattr(bpy.ops.wm, "stl_import"):
        bpy.ops.wm.stl_import(filepath=str(ruta))
    else:
        bpy.ops.import_mesh.stl(filepath=str(ruta))
    nuevos = [o for o in bpy.data.objects if o not in antes]
    if not nuevos or not len(nuevos[0].data.vertices):
        for o in nuevos:
            bpy.data.objects.remove(o, do_unlink=True)
        raise RuntimeError("el STL está vacío o dañado")
    return nuevos[0]


def suavizar(obj):
    malla, angulo = obj.data, math.radians(ANGULO_SUAVIZADO)
    malla.polygons.foreach_set("use_smooth", [True] * len(malla.polygons))
    if hasattr(malla, "set_sharp_from_angle"):
        malla.set_sharp_from_angle(angle=angulo)
    elif hasattr(malla, "use_auto_smooth"):
        malla.use_auto_smooth, malla.auto_smooth_angle = True, angulo
    malla.update()


def cargar(i):
    quitar_pieza()
    ruta = E["archivos"][i]
    E["i"] = i
    obj = importar(ruta)
    for c in list(obj.users_collection):
        c.objects.unlink(obj)
    E["col"].objects.link(obj)

    # Origen en el centro de la pieza, para que al girarla no se vaya de sitio
    puntos = np.empty(len(obj.data.vertices) * 3)
    obj.data.vertices.foreach_get("co", puntos)
    puntos = puntos.reshape(-1, 3)
    centro = (puntos.min(0) + puntos.max(0)) / 2
    obj.data.transform(Matrix.Translation(Vector(-centro)))
    E["puntos"] = puntos - centro
    E["obj"] = obj

    suavizar(obj)
    obj.data.materials.clear()
    obj.data.materials.append(E["material"])

    a = E["ajustes"].get(ruta.name)
    obj.rotation_mode = "XYZ"
    if a:
        obj.location, obj.rotation_euler, obj.scale = a["pos"], a["rot"], a["esc"]
        E["camara"].data.shift_y = a["shift"]
        bpy.context.view_layer.update()
    else:
        tumbada = np.ptp(puntos, axis=0).max() <= TAMANO_TUMBADA
        grados = ROTACION_TUMBADA if tumbada else ROTACION
        obj.rotation_euler = E["rotacion"] or [math.radians(g) for g in grados]
        encuadrar()
    E["cargada"] = pose()
    bpy.ops.object.select_all(action="DESELECT")
    obj.select_set(True)
    bpy.context.view_layer.objects.active = obj


def quitar_pieza():
    obj = E.get("obj")
    if obj:
        malla = obj.data
        bpy.data.objects.remove(obj, do_unlink=True)
        bpy.data.meshes.remove(malla)
    E["obj"] = None


def proyeccion():
    r, cam = bpy.context.scene.render, E["camara"]
    return np.array(cam.calc_matrix_camera(
        bpy.context.evaluated_depsgraph_get(), x=r.resolution_x, y=r.resolution_y,
        scale_x=r.pixel_aspect_x, scale_y=r.pixel_aspect_y))


def encuadrar():
    """Apoya la pieza en el suelo y busca el tamaño y el centro exactos en cámara."""
    obj, cam, puntos = E["obj"], E["camara"], E["puntos"]
    cam.data.shift_y = E["shift"]
    bpy.context.view_layer.update()
    P = proyeccion()
    V = np.array(cam.matrix_world.normalized().inverted())
    derecha = np.array(cam.matrix_world.normalized().to_3x3().col[0])
    derecha[2] = 0
    derecha /= np.linalg.norm(derecha)

    girados = puntos @ np.array(obj.rotation_euler.to_matrix()).T
    pos = np.array([*E["centro"], E["suelo"]])
    distancia = np.linalg.norm(pos - np.array(cam.matrix_world.translation))
    escala = 0.05 * distancia / np.ptp(girados, axis=0).max()

    def en_camara(escala, pos):
        mundo = girados * escala + pos
        mundo[:, 2] += -girados[:, 2].min() * escala
        h = np.c_[mundo, np.ones(len(mundo))] @ (P @ V).T
        if (h[:, 3] <= 0).any():
            return None
        xy = h[:, :2] / h[:, 3:]
        return xy.min(0), xy.max(0), h[:, 3].mean()

    for _ in range(40):
        r = en_camara(escala, pos)
        if r is None:              # tan grande que toca la cámara: reducir
            escala *= 0.5
            continue
        mn, mx, w = r
        cx, tam = (mn[0] + mx[0]) / 2, (mx - mn).max() / 2
        pos = pos - derecha * cx * w / P[0, 0]
        factor = LLENADO / tam
        escala *= min(max(factor, 0.5), 2)
        if abs(factor - 1) < 1e-4 and abs(cx) < 1e-4:
            break

    # Centrado vertical desplazando el encuadre: la pieza no se despega del suelo
    mn, mx, _ = en_camara(escala, pos)
    cam.data.shift_y = E["shift"] + 0.1
    por_unidad = (proyeccion()[1, 2] - P[1, 2]) / 0.1
    signo = -1 if P[3, 3] == 0 else 1
    if P[3, 3] != 0:               # cámara ortográfica
        por_unidad = (proyeccion()[1, 3] - P[1, 3]) / 0.1
    cam.data.shift_y = E["shift"] - (mn[1] + mx[1]) / 2 / (signo * por_unidad)

    obj.scale = (escala,) * 3
    obj.location = (pos[0], pos[1], pos[2] - girados[:, 2].min() * escala)
    bpy.context.view_layer.update()


# ---------- Guardar y renderizar ----------
def pose():
    o = E["obj"]
    return {"pos": list(o.location), "rot": list(o.rotation_euler), "esc": list(o.scale),
            "shift": E["camara"].data.shift_y}


def jpg_de(ruta):
    return E["salida"] / f"{ruta.stem}{bpy.context.scene.render.file_extension}"


def guardar_ajuste():
    if not E["obj"]:
        return
    ruta, actual = E["archivos"][E["i"]], pose()
    if actual != E["cargada"]:     # se ha movido: su JPG ya no vale y vuelve a estar pendiente
        jpg_de(ruta).unlink(missing_ok=True)
        E["cargada"] = actual
    E["ajustes"][ruta.name] = actual
    E["fichero"].write_text(json.dumps(E["ajustes"], indent=1, ensure_ascii=False), encoding="utf-8")


def renderizar(solo=None, rehacer=False):
    r = bpy.context.scene.render
    hechas, fallos = 0, []
    indices = [solo] if solo is not None else range(len(E["archivos"]))
    for i in indices:
        ruta = E["archivos"][i]
        destino = jpg_de(ruta)
        if destino.exists() and not rehacer:
            continue
        try:
            cargar(i)
            r.filepath = str(destino)
            bpy.ops.render.render(write_still=True)
            hechas += 1
            print(f"[{i + 1}/{len(E['archivos'])}] {destino.name}")
        except Exception as e:     # una pieza mala no detiene el lote
            fallos.append(f"{ruta.name}: {e}")
            print(f"[{i + 1}/{len(E['archivos'])}] FALLO {fallos[-1]}")
    print(f"Miniaturas hechas: {hechas}. Fallos: {len(fallos)}.")
    return hechas, fallos


# ---------- Panel para revisar una a una ----------
class MINI_OT_accion(bpy.types.Operator):
    bl_idname = "miniaturas.accion"
    bl_label = "Miniaturas"
    bl_options = {"INTERNAL"}
    accion: bpy.props.StringProperty()

    def execute(self, context):
        a, i, n = self.accion, E["i"], len(E["archivos"])
        try:
            if a in {"SIG", "ANT"}:
                guardar_ajuste()
                j = i + (1 if a == "SIG" else -1)
                if 0 <= j < n:
                    cargar(j)
                else:
                    self.report({"INFO"}, "No hay más piezas en esta dirección.")
            elif not E["obj"] and (a[0] in "XYZ" or a in {"FIT", "DEF"}):
                self.report({"WARNING"}, "Esta pieza no se ha podido cargar.")
            elif a[0] in "XYZ":        # eje y grados: "Z-45"
                o = E["obj"]
                giro = Matrix.Rotation(math.radians(int(a[1:])), 3, a[0])
                o.rotation_euler = (giro @ o.rotation_euler.to_matrix()).to_euler("XYZ")
                encuadrar()
            elif a == "FIT":
                encuadrar()
            elif a == "DEF":
                E["rotacion"] = list(E["obj"].rotation_euler)
                self.report({"INFO"}, "Las piezas sin ajustar empezarán con este giro.")
            elif a in {"UNA", "TODAS", "FIN"}:
                guardar_ajuste()
                hechas, fallos = renderizar(i if a == "UNA" else None, rehacer=a == "UNA")
                if a == "FIN":
                    bpy.ops.wm.quit_blender()
                    return {"FINISHED"}
                if a == "TODAS":
                    cargar(i)
                self.report({"WARNING"} if fallos else {"INFO"},
                            f"Hechas: {hechas}. Fallos: {len(fallos)}. " + "; ".join(fallos))
        except Exception as e:
            self.report({"ERROR"}, f"{E['archivos'][E['i']].name}: {e}")
        return {"FINISHED"}


class MINI_PT_panel(bpy.types.Panel):
    bl_label = "Miniaturas"
    bl_idname = "MINI_PT_panel"
    bl_space_type = "VIEW_3D"
    bl_region_type = "UI"
    bl_category = "Miniaturas"

    def draw(self, context):
        c = self.layout

        def boton(sitio, texto, accion, icono="NONE"):
            sitio.operator("miniaturas.accion", text=texto, icon=icono).accion = accion

        c.label(text=f"{E['i'] + 1} de {len(E['archivos'])}: {E['archivos'][E['i']].stem}")
        f = c.row(align=True)
        boton(f, "Anterior", "ANT", "TRIA_LEFT")
        boton(f, "Siguiente", "SIG", "TRIA_RIGHT")
        c.separator()
        c.label(text="Girar (Z)")
        g = c.column(align=True)
        for grados in ((-90, -45, -15), (90, 45, 15)):
            f = g.row(align=True)
            for n in grados:
                boton(f, f"{n:+d}°", f"Z{n}")
        boton(g, "Media vuelta", "Z180", "FILE_REFRESH")
        c.label(text="Tumbar (X, Y)")
        g = c.column(align=True)
        for eje in "XY":
            f = g.row(align=True)
            boton(f, f"{eje} -90°", f"{eje}-90")
            boton(f, f"{eje} +90°", f"{eje}90")
        boton(c, "Encuadrar", "FIT", "FULLSCREEN_ENTER")
        boton(c, "Usar este giro en las demás", "DEF")
        c.separator()
        boton(c, "Renderizar esta", "UNA", "RENDER_STILL")
        boton(c, "Renderizar pendientes", "TODAS", "RENDER_ANIMATION")
        boton(c, "Renderizar y terminar", "FIN", "CHECKMARK")


def ver_por_camara():
    for v in bpy.context.window_manager.windows:
        for area in v.screen.areas:
            if area.type == "VIEW_3D":
                area.spaces.active.region_3d.view_perspective = "CAMERA"
                area.spaces.active.show_region_ui = True


def main():
    preparar()
    if bpy.app.background:
        _, fallos = renderizar(rehacer=E["todas"])
        if fallos:
            print("\n".join(["Piezas con fallo:", *fallos]))
        return
    for c in (MINI_OT_accion, MINI_PT_panel):
        bpy.utils.register_class(c)
    try:
        cargar(0)
    except Exception as e:
        print(f"FALLO {E['archivos'][0].name}: {e}")
    bpy.app.timers.register(ver_por_camara, first_interval=0.5)


if __name__ == "__main__":
    main()
