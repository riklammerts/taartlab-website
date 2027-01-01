"""De Taartlab-kraam als filmset (Blender/Cycles). Taarten krijgen hun uiterlijk uit de eigen foto's.
gebruik: python kraam.py <map met t/top.png t/snij.png af.ttf cu.ttf> <breed|hoog> <uitvoermap> <frames bv. 0 of 0-95> [schaal%] [samples]"""
import bpy, sys, math, os, numpy as np
from mathutils import Vector, Matrix, Euler
M, VORM, UIT, FR = sys.argv[1:5]; SCH = int(sys.argv[5]) if len(sys.argv) > 5 else 50; SMP = int(sys.argv[6]) if len(sys.argv) > 6 else 48
HOOG = VORM == 'hoog'; N = 72
bpy.ops.wm.read_factory_settings(use_empty=True); sc = bpy.context.scene; col = sc.collection
lin = lambda h: tuple(((c/255)/12.92 if c/255 <= .04045 else ((c/255+.055)/1.055)**2.4) for c in (int(h[i:i+2], 16) for i in (1, 3, 5)))+(1,)
def mat(naam, kleur, ruw=.5, lak=0, bump=0, schaal=40, sheen=0, door=0, rek=(1, 1, 1)):
    m = bpy.data.materials.new(naam); m.use_nodes = True; n = m.node_tree; b = n.nodes['Principled BSDF']
    b.inputs['Base Color'].default_value = lin(kleur); b.inputs['Roughness'].default_value = ruw; b.inputs['Coat Weight'].default_value = lak; b.inputs['Coat Roughness'].default_value = .12; b.inputs['Sheen Weight'].default_value = sheen
    if bump:
        t = n.nodes.new('ShaderNodeTexNoise'); t.inputs['Scale'].default_value = schaal; t.inputs['Detail'].default_value = 5
        c = n.nodes.new('ShaderNodeTexCoord'); mp = n.nodes.new('ShaderNodeMapping'); mp.inputs['Scale'].default_value = rek; n.links.new(c.outputs['Object'], mp.inputs[0]); n.links.new(mp.outputs[0], t.inputs['Vector'])
        u = n.nodes.new('ShaderNodeBump'); u.inputs['Strength'].default_value = bump; u.inputs['Distance'].default_value = .02; n.links.new(t.outputs[0], u.inputs['Height']); n.links.new(u.outputs[0], b.inputs['Normal'])
    if door:
        tr = n.nodes.new('ShaderNodeBsdfTranslucent'); tr.inputs[0].default_value = lin(kleur); mx = n.nodes.new('ShaderNodeMixShader'); mx.inputs[0].default_value = door
        n.links.new(b.outputs[0], mx.inputs[1]); n.links.new(tr.outputs[0], mx.inputs[2]); n.links.new(mx.outputs[0], n.nodes['Material Output'].inputs[0])
    return m
ROZE = '#F0A19B'
m_muur = mat('muur', ROZE, .85, bump=.12, schaal=3); m_lak = mat('lak', '#5A1020', .25, .6); m_steen = mat('steen', '#F3DDCF', .2, .55); m_keram = mat('keramiek', '#F2A7A0', .2, .8); m_bord = mat('bord', '#FFF8EE', .15, .8)
m_doekw = mat('doekw', '#6E1226', .85, bump=.25, schaal=60, sheen=.3, door=.25, rek=(1, 1, 6)); m_doekc = mat('doekc', '#FFF1DC', .85, bump=.25, schaal=60, sheen=.3, door=.3, rek=(1, 1, 6))
m_letter = mat('letter', '#660F22', .35, .4); m_kaart = mat('kaart', '#FFF6E8', .7); m_goud = mat('messing', '#C98F3C', .28); m_goud.node_tree.nodes['Principled BSDF'].inputs['Metallic'].default_value = 1
m_doos = mat('doos', '#FBF1E6', .6, bump=.05, schaal=20)
def obj(naam, v, f, m=None, glad=True, uv=None, mi=None):
    me = bpy.data.meshes.new(naam); me.from_pydata([tuple(x) for x in v], [], [tuple(x) for x in f]); me.update()
    for x in (m if isinstance(m, list) else [m]): me.materials.append(x)
    if mi is not None: me.polygons.foreach_set('material_index', mi)
    me.polygons.foreach_set('use_smooth', [glad]*len(me.polygons))
    if uv is not None:
        l = me.uv_layers.new(); li = np.zeros(len(me.loops), int); me.loops.foreach_get('vertex_index', li); l.data.foreach_set('uv', np.asarray(uv)[li].ravel())
    o = bpy.data.objects.new(naam, me); col.objects.link(o); return o
def draai(naam, prof, m, n=128):
    """omwentelingslichaam uit (r,z)"""
    v = [(r*math.cos(2*math.pi*i/n), r*math.sin(2*math.pi*i/n), z) for r, z in prof for i in range(n)]
    f = [(k*n+i, k*n+(i+1) % n, (k+1)*n+(i+1) % n, (k+1)*n+i) for k in range(len(prof)-1) for i in range(n)]
    o = obj(naam, v, f, m); return o
def blok(naam, maat, plek, m, rond=.06, seg=4):
    x, y, z = [a/2 for a in maat]; v = [(a*x, b*y, c*z) for a in (-1, 1) for b in (-1, 1) for c in (-1, 1)]
    o = obj(naam, v, [(0, 1, 3, 2), (4, 6, 7, 5), (0, 4, 5, 1), (2, 3, 7, 6), (0, 2, 6, 4), (1, 5, 7, 3)], m, True); o.location = plek
    b = o.modifiers.new('b', 'BEVEL'); b.width = rond; b.segments = seg; o.modifiers.new('n', 'WEIGHTED_NORMAL'); return o
# ---- taart uit foto
im = bpy.data.images.load(M+'/t/top.png'); W = im.size[0]; px = np.array(im.pixels[:], dtype=np.float32).reshape(W, W, 4)[::-1]
alfa = px[..., 3]; lum = px[..., :3].mean(2)
def waas(a, r):
    k = np.ones(2*r+1)/(2*r+1)
    for _ in range(2): a = np.apply_along_axis(lambda q: np.convolve(np.pad(q, r, 'edge'), k, 'valid'), 0, a); a = np.apply_along_axis(lambda q: np.convolve(np.pad(q, r, 'edge'), k, 'valid'), 1, a)
    return a
hoogte = .6*waas(lum, 3)+.4*waas(lum, 12); CX, CY = W*500/1024, W*512/1024
def straal(h):
    for r in range(int(W*.5), int(W*.3), -1):
        x, y = int(CX+r*math.cos(h)), int(CY+r*math.sin(h))
        if 0 <= x < W and 0 <= y < W and alfa[y, x] > .6: return r-5
    return W*.45
def beeldmat(naam, pad, ruw, lak, sterk=1, helder=1.0):
    m = bpy.data.materials.new(naam); m.use_nodes = True; n = m.node_tree; b = n.nodes['Principled BSDF']; t = n.nodes.new('ShaderNodeTexImage'); t.image = bpy.data.images.load(pad, check_existing=True); t.interpolation = 'Cubic'; t.extension = 'EXTEND'
    g = n.nodes.new('ShaderNodeHueSaturation'); g.inputs['Saturation'].default_value = 1.14; g.inputs['Value'].default_value = helder; n.links.new(t.outputs[0], g.inputs['Color']); n.links.new(g.outputs[0], b.inputs['Base Color'])
    b.inputs['Roughness'].default_value = ruw; b.inputs['Coat Weight'].default_value = lak; b.inputs['Coat Roughness'].default_value = .25; b.inputs['Subsurface Weight'].default_value = .16; b.inputs['Subsurface Radius'].default_value = (.16, .08, .03)
    bw = n.nodes.new('ShaderNodeRGBToBW'); mr = n.nodes.new('ShaderNodeMapRange'); mr.inputs['From Min'].default_value = .05; mr.inputs['From Max'].default_value = .5; mr.inputs['To Min'].default_value = ruw+.16; mr.inputs['To Max'].default_value = ruw-.16; n.links.new(bw.outputs[0], mr.inputs['Value']); n.links.new(mr.outputs[0], b.inputs['Roughness']); u = n.nodes.new('ShaderNodeBump'); u.inputs['Strength'].default_value = .5*sterk; u.inputs['Distance'].default_value = .03; n.links.new(t.outputs[0], bw.inputs[0]); n.links.new(bw.outputs[0], u.inputs['Height']); n.links.new(u.outputs[0], b.inputs['Normal']); return m
m_top = beeldmat('korst', M+'/t/top.png', .42, .4, 1, 1.0); m_snij = beeldmat('snijkant', M+'/t/snij.png', .6, .1, .7, 1.05); m_zij = beeldmat('zijkant', M+'/t/zij.png', .6, .1, 1.2, 1.05)
H = .68; R0 = 1.75; PX = R0/(W*.47)
def taart(naam, h0=0, h1=2*math.pi, nr=150, dicht=None):
    """h0..h1 in beeldhoeken (met de klok mee, 0 = rechts)"""
    vol = h1-h0 > 6.28; na = dicht or int(560*(h1-h0)/(2*math.pi))+2; hs = np.linspace(h0, h1, na); V = []; U = []; F = []; MI = []
    zt = lambda x, y, f: H-.07*f**6+.22*(hoogte[min(W-1, max(0, int(y))), min(W-1, max(0, int(x)))]-.42)
    rr = [straal(h) for h in hs]; fr = np.linspace(0, 1, nr)**.85
    for i, h in enumerate(hs):
        for f in fr:
            r = rr[i]*f; x, y = CX+r*math.cos(h), CY+r*math.sin(h); V.append(((x-CX)*PX, -(y-CY)*PX, zt(x, y, f))); U.append((x/W, 1-y/W))
    for i in range(na-1):
        for k in range(nr-1): a = i*nr+k; F.append((a, a+nr, a+nr+1, a+1)); MI.append(0)
    # buitenkant
    nz = 14; b = len(V)
    for i, h in enumerate(hs):
        top = V[i*nr+nr-1]; r = math.hypot(top[0], top[1])
        for k in range(nz):
            q = k/(nz-1); rk = r*(1-.075*q)+.012*math.sin(q*math.pi)+.010*math.sin(h*37+k*1.7)*math.sin(q*math.pi); V.append((rk*math.cos(h), -rk*math.sin(h), top[2]*(1-q))); U.append((h/(2*math.pi)*1.0, 1-q*.97-.015))
    for i in range(na-1):
        for k in range(nz-1): a = b+i*nz+k; F.append((a, a+1, a+nz+1, a+nz)); MI.append(1)
    if not vol:
        for zij in (0, na-1):
            b = len(V); R = rr[zij]*PX
            for k in range(nr):
                t = V[zij*nr+k]; d = math.hypot(t[0], t[1]); onder = min(1, (R*.925)/max(d, 1e-6))
                for q in np.linspace(0, 1, 18): s = 1-(1-onder)*q; V.append((t[0]*s, t[1]*s, t[2]*(1-q))); U.append((1-d/R*.985, 1-(.03+q*.95)))
            for k in range(nr-1):
                for j in range(17): a = b+k*18+j; F.append((a, a+1, a+19, a+18)); MI.append(2)
    o = obj(naam, V, F, [m_top, m_zij, m_snij], True, U, MI); return o
deg = math.radians
# ---- decor
v = [(-30, 5.2, -12), (30, 5.2, -12), (30, 5.2, 16), (-30, 5.2, 16)]; obj('muur', v, [(0, 1, 2, 3)], m_muur, False)
blok('blad', (30, 5.6, .28), (0, 2.5, -.14), m_steen, .09)
ribbel = .26; nv = int(30/ribbel); v = []; f = []
for i in range(nv):
    for k in range(9): a = math.pi*k/8; v += [(-15+ribbel*i+ribbel/2-ribbel/2*math.cos(a), -.1-ribbel*.42*math.sin(a), z) for z in (-.28, -7)]
n2 = len(v)//2
for i in range(n2-1): f.append((2*i, 2*i+1, 2*i+3, 2*i+2))
obj('front', v, f, m_lak)
# luifel
BR = .92; ZT, ZV, YV = 8.4, 6.85, .35
for i in range(-14, 14):
    x0 = i*BR; v = []; f = []; nx, ny = 14, 26; uit = []
    for k in range(ny+14):
        for j in range(nx+1):
            s = j/nx; zak = math.sin(s*math.pi)
            if k <= ny: q = k/ny; y = 5.2+(YV-5.2)*q; z = ZT+(ZV-ZT)*q-.07*zak*math.sin(q*math.pi)-.05*q*zak; 
            else:
                q = (k-ny)/13; diep = .42+.36*math.sqrt(max(0, 1-(2*s-1)**2)); y = YV-.03*math.sin(q*2)-.035*math.sin(x0*1.3+s*3)*q; z = ZV-.05*zak*(1-q)-diep*q
            v.append((x0+s*BR, y, z))
    for k in range(ny+13):
        for j in range(nx): a = k*(nx+1)+j; f.append((a, a+1, a+nx+2, a+nx+1))
    o = obj('luifel', v, f, m_doekw if i % 2 else m_doekc); s = o.modifiers.new('d', 'SOLIDIFY'); s.thickness = .025
blok('stang', (26, .07, .07), (0, YV+.03, ZV-.02), m_goud, .03)
# letters op de muur
def letters(t, lt, maat, plek, kern=.93, m=m_letter, dik=.05, hoek=0, ouder=None, uitl='LEFT'):
    c = bpy.data.curves.new(t, 'FONT'); c.body = t; c.font = bpy.data.fonts.load(M+'/'+lt, check_existing=True); c.size = maat; c.extrude = dik; c.bevel_depth = dik*.25; c.bevel_resolution = 2; c.space_character = kern; c.align_x = uitl; c.materials.append(m); c.resolution_u = 24
    o = bpy.data.objects.new(t, c); col.objects.link(o); o.location = plek; o.rotation_euler = (math.pi/2+hoek, 0, 0)
    if ouder: o.parent = ouder
    return o
if HOOG: letters('Taartlab', 'af.ttf', 1.98, (0, 5.05, 3.95), .95, uitl='CENTER')
else: letters('Taartlab', 'af.ttf', 3.35, (0, 5.05, 3.72), .96, uitl='CENTER')
# hele taart op een schuine etalageplank
KAN = deg(42)
def etalage(x, y, r, kant=KAN, m=m_keram, voet=.5):
    e = bpy.data.objects.new('e', None); col.objects.link(e); e.location = (x, y, voet+r*math.sin(kant)); e.rotation_euler = (kant, 0, 0)
    p = draai('schaal', [(0, -.1), (r-.05, -.1), (r, -.06), (r+.02, .03), (r-.03, .05), (r-.09, .01), (0, 0)], m); p.parent = e
    s = draai('voet', [(0, 0), (r*.56, 0), (r*.56, .07), (r*.3, .16), (r*.16, .5), (r*.15, voet+r*math.sin(kant)-.1)], m); s.location = (x, y+.15, 0); return e
e1 = etalage(0, 2.2, 2.3, voet=.5 if HOOG else .55); t1 = taart('hele'); t1.parent = e1; t1.location = (0, 0, .01); t1.scale = (1.18,)*3; t1.rotation_euler = (0, 0, deg(-62))
# halve taart
e2 = bpy.data.objects.new('e2', None); col.objects.link(e2); e2.location = (-4.75, 1.95, .86); e2.rotation_euler = (deg(35), 0, 0)
for mt, pl, mm in (((4.1, 2.5, .16), (0, 0, -.08), m_lak), ((4.1, .1, .2), (0, -1.2, .06), m_lak)): b2 = blok('plateau', mt, pl, mm, .045); b2.parent = e2
t2 = taart('halve', deg(-54.5), deg(125.5)); t2.parent = e2; t2.location = (0, -.92, .01); t2.rotation_euler = (0, 0, deg(125.5))
# punt op een bord
bord = draai('bord', [(0, .05), (.72, .05), (.8, .07), (1.12, .17), (1.14, .2), (1.1, .2), (.78, .1), (.7, .085), (0, .085)], m_bord, 160); bord.location = (4.6, 1.3, 0); bord.scale = (1.12, 1.12, 1)
p = taart('punt', deg(0), deg(36), 190, 130); p.location = (5.4, .95, .09); p.rotation_euler = (0, 0, deg(190))
# kaartjes
def kaart(x, y, a, b, br=1.5):
    e = bpy.data.objects.new('k', None); col.objects.link(e); e.location = (x, y, .02); e.rotation_euler = (deg(-12), 0, deg(-3 if x < 0 else 4))
    k = blok('kaartje', (br, .03, .8), (0, 0, .42), m_kaart, .012); k.parent = e; v = blok('voetje', (.34, .2, .1), (0, 0, .04), m_goud, .03); v.parent = e
    letters(a, 'af.ttf', .46, (0, -.02, .4), .97, m_letter, .002, 0, e, 'CENTER'); letters(b, 'af.ttf', .2, (0, -.02, .17), 1.0, m_letter, .002, 0, e, 'CENTER')
kaart(2.35 if not HOOG else 1.45, .55 if not HOOG else .4, 'Hele', 'Tien punten'); kaart(-2.35 if not HOOG else -3.5, .5 if not HOOG else .3, 'Halve', 'Vijf punten')
# witte taartdozen en appels: leven in de kraam
for i, (dx, dr) in enumerate(((0, 2), (.08, -3), (-.05, 4))):
    o = blok('doos', (2.5, 2.5, .62), (-8.6+dx, 3.0, .31+.63*i), m_doos, .03); o.rotation_euler = (0, 0, deg(dr))
def appel(x, y, r, kleur, hz, kantel=12):
    pr = [(r*(.98*math.sin(t))*(1+.12*math.cos(t)), r*(.9*math.cos(t)-.28*math.exp(-(t/.34)**2)+.16*math.exp(-((math.pi-t)/.3)**2))) for t in np.linspace(.001, math.pi-.001, 48)]
    o = draai('appel', pr[::-1], kleur, 64); o.location = (x, y, r*.86+hz); o.rotation_euler = (deg(kantel), deg(-kantel*.7), x*3); s = draai('steel', [(.018*r/.4, 0), (.014*r/.4, .2), (.022*r/.4, .3)], m_steel, 10); s.parent = o; s.location = (0, 0, r*.58)
def appelmat(n_, a, b):
    m = mat(n_, a, .3, .5); n = m.node_tree; t = n.nodes.new('ShaderNodeTexNoise'); t.inputs['Scale'].default_value = 3; t.inputs['Detail'].default_value = 8; c = n.nodes.new('ShaderNodeTexCoord'); mp = n.nodes.new('ShaderNodeMapping'); mp.inputs['Scale'].default_value = (4, 4, .5); r = n.nodes.new('ShaderNodeValToRGB'); r.color_ramp.elements[0].position = .38; r.color_ramp.elements[1].position = .68; r.color_ramp.elements[0].color = lin(a); r.color_ramp.elements[1].color = lin(b)
    n.links.new(c.outputs['Object'], mp.inputs[0]); n.links.new(mp.outputs[0], t.inputs['Vector']); n.links.new(t.outputs[0], r.inputs[0]); n.links.new(r.outputs[0], n.nodes['Principled BSDF'].inputs['Base Color']); return m
m_steel = mat('steel', '#4A2C18', .8); a1 = appelmat('a1', '#A8202C', '#D9963B'); a2 = appelmat('a2', '#C9A53A', '#B8472E')
mand = draai('mand', [(0, .02), (.8, .02), (.95, .1), (1.18, .62), (1.24, .64), (1.2, .58), (1.0, .14), (.8, .09), (0, .09)], m_keram); mand.location = (7.9, 2.9, 0)
for x, y, r, m, z in ((7.45, 2.7, .44, a1, .12), (8.3, 2.65, .43, a2, .12), (7.9, 3.35, .44, a1, .12), (7.9, 2.7, .42, a1, .68), (-7.1, .75, .42, a1, 0), (-7.95, .95, .44, a2, 0), (6.75, .8, .42, a2, 0)): appel(x, y, r, m, z)
if HOOG: appel(-1.75, .6, .4, a1, 0)
# kruimels: een handvol vormen, honderden keren geplaatst
rng = np.random.default_rng(7); KR = []
for s in range(7):
    bpy.ops.mesh.primitive_ico_sphere_add(subdivisions=4, radius=1); o = bpy.context.object; me = o.data
    from mathutils import noise
    for w_ in me.vertices: q = w_.co*1.4+Vector((s*9, s*4, 0)); w_.co *= 1+.55*noise.noise(q)+.3*noise.noise(q*3)+.2*noise.noise(q*7)
    me.polygons.foreach_set('use_smooth', [True]*len(me.polygons))
    me.materials.append(mat('kruim%d' % s, ('#B8743A', '#9A5826', '#C78E50', '#82461D')[s % 4], .8, bump=.5, schaal=3)); bpy.data.objects.remove(o); KR.append(me)
def strooi(n_, cx, cy, sx, sy, z, ouder=None, groot=.022):
    for _ in range(n_):
        o = bpy.data.objects.new('kr', KR[rng.integers(7)]); col.objects.link(o); m = groot*(.35+rng.pareto(3)); m = min(m, .05); o.scale = (m, m*rng.uniform(.7, 1.2), m*.8); o.location = (cx+rng.normal()*sx, cy+rng.normal()*sy, z+m*.55); o.rotation_euler = rng.uniform(0, 6, 3)
        if ouder: o.parent = ouder
strooi(150, 0, -1.05, 1.0, .045, 0, e2); strooi(60, .2, -1.08, 1.5, .04, 0, e2, .014)
strooi(110, 4.45, .75, .42, .12, .085); strooi(40, 4.1, 1.0, .3, .25, .085, None, .014); strooi(45, 3.9, .1, .9, .16, 0, None, .014); strooi(40, -2.6, .0, 1.2, .12, 0, None, .014); strooi(50, .1, .55, .6, .18, 0, None, .016)
# ---- licht: laag zonlicht van links, zachte hemel
def licht(soort, e, plek, doel, kleur, maat=1, maat2=None):
    l = bpy.data.lights.new(soort, soort); l.energy = e; l.color = lin(kleur)[:3]
    if soort == 'SUN': l.angle = maat
    else: l.shape = 'RECTANGLE'; l.size = maat; l.size_y = maat2 or maat
    o = bpy.data.objects.new(soort, l); col.objects.link(o); o.location = plek; o.rotation_euler = (Vector(doel)-Vector(plek)).to_track_quat('-Z', 'Y').to_euler(); return o
licht('SUN', 5.2, (-9, -14, 6.3), (0, 2.5, 1), '#FFDDB0', deg(1.5)); licht('AREA', 500, (9, -9, 8), (0, 2, 1), '#FFE3D6', 7); licht('AREA', 130, (0, 2.6, 6.4), (0, 2.6, 0), '#FFD9A8', 12, 2)
w = bpy.data.worlds.new('w'); sc.world = w; w.use_nodes = True; w.node_tree.nodes['Background'].inputs[0].default_value = lin('#FFE9DF'); w.node_tree.nodes['Background'].inputs[1].default_value = .55
MIST = float(os.environ.get('MIST', '0'))
if MIST:
    mv = bpy.data.materials.new('mist'); mv.use_nodes = True; nn = mv.node_tree; vs = nn.nodes.new('ShaderNodeVolumeScatter'); vs.inputs['Density'].default_value = MIST; vs.inputs['Anisotropy'].default_value = .55; vs.inputs['Color'].default_value = lin('#FFE6C8'); nn.links.new(vs.outputs[0], nn.nodes['Material Output'].inputs['Volume']); nn.links.remove(nn.nodes['Material Output'].inputs['Surface'].links[0])
    bx = blok('lucht', (24, 7.5, 10), (0, 1.3, 5), mv, .01, 1)
# ---- camera: aankomen, langslopen, stilstaan, vooroverbuigen
cam = bpy.data.cameras.new('c'); co = bpy.data.objects.new('c', cam); col.objects.link(co); sc.camera = co
# (tijd, camera, kijkpunt, lens, diafragma)
if HOOG: KEY = [(0, (0, -17, 4.6), (0, 2.5, 1.95), 58, 11), (.10, (-.1, -16.2, 4.6), (0, 2.5, 1.95), 58, 11), (.34, (-4.4, -7.9, 5.1), (-4.7, 2, .6), 42, 3.2), (.44, (-4.0, -7.6, 5.1), (-4.5, 2, .6), 42, 3.2), (.64, (.3, -6.5, 5.3), (.2, 2.2, .9), 42, 3.2), (.73, (.8, -6.1, 5.2), (.45, 2.1, .85), 42, 3.2), (.90, (4.9, -4.9, 3.9), (4.6, 1.2, .1), 44, 2.8), (1, (4.75, -3.35, 2.6), (4.62, 1.1, .1), 50, 2.6)]
else: KEY = [(0, (0, -15.5, 4.5), (0, 2.5, 2.35), 40.5, 11), (.10, (-.2, -14.7, 4.5), (-.1, 2.5, 2.3), 40.5, 11), (.34, (-4.9, -6.6, 4.4), (-3.6, 2, 1.1), 42, 3.2), (.44, (-4.3, -6.3, 4.4), (-3.2, 2, 1.1), 42, 3.2), (.64, (-.4, -6.1, 4.8), (1.0, 2.2, 1.3), 42, 3.2), (.73, (.3, -5.8, 4.7), (1.3, 2.1, 1.25), 42, 3.2), (.90, (4.1, -3.6, 2.7), (4.9, 1.2, .4), 46, 2.6), (1, (4.45, -2.1, 1.75), (4.55, 1.1, .36), 52, 2.4)]
def stand(t):
    """vloeiende lijn door de sleutels (monotone tangenten, dus geen doorschieten)"""
    T = [k[0] for k in KEY]; P = np.array([[*k[1], *k[2], k[3], math.log(k[4])] for k in KEY], float); d = np.diff(P, axis=0)/np.diff(T)[:, None]; m = np.zeros_like(P)
    for i in range(1, len(T)-1): a, b = d[i-1], d[i]; m[i] = np.where(a*b > 0, 2*a*b/(a+b+1e-12), 0)
    m[-1] = d[-1]*.4; i = min(len(T)-2, max(0, np.searchsorted(T, t, 'right')-1)); h = T[i+1]-T[i]; s = (t-T[i])/h
    return (2*s**3-3*s**2+1)*P[i]+(s**3-2*s**2+s)*h*m[i]+(-2*s**3+3*s**2)*P[i+1]+(s**3-s**2)*h*m[i+1]
def zet(t):
    p = stand(t); co.location = p[:3]; kijk = Vector(p[3:6]); co.rotation_euler = (kijk-co.location).to_track_quat('-Z', 'Y').to_euler(); cam.lens = p[6]; cam.sensor_fit = 'AUTO'; cam.dof.use_dof = True; cam.dof.focus_distance = (kijk-co.location).length-.1; cam.dof.aperture_fstop = math.exp(p[7])*.12
r = sc.render; r.engine = 'CYCLES'; r.resolution_x, r.resolution_y = (900, 1800) if HOOG else (1920, 1080); r.resolution_percentage = SCH
c = sc.cycles; c.samples = SMP; c.use_denoising = True; c.denoiser = 'OPENIMAGEDENOISE'; c.max_bounces = 5; c.diffuse_bounces = 3; c.glossy_bounces = 3; c.use_adaptive_sampling = True; c.adaptive_threshold = .05; c.sample_clamp_indirect = 4; c.seed = 3
r.use_persistent_data = True; sc.view_settings.view_transform = 'ACES 2.0'; sc.view_settings.exposure = float(os.environ.get('LICHT', '.58'))
r.image_settings.file_format = 'JPEG'; r.image_settings.quality = 95
a, *b = FR.split('-'); stap = 1
if b and ':' in b[0]: b[0], stap = b[0].split(':')
import time
for i in range(N): zet(i/(N-1)); [co.keyframe_insert(k, frame=i) for k in ('location', 'rotation_euler')]; cam.keyframe_insert('lens', frame=i); cam.dof.keyframe_insert('focus_distance', frame=i); cam.dof.keyframe_insert('aperture_fstop', frame=i)
r.use_motion_blur = True; r.motion_blur_shutter = .12
for i in range(int(a), int(b[0] if b else a)+1, int(stap)):
    doel = f'{UIT}/{VORM}{i:03d}.jpg'
    if os.path.exists(doel): continue
    t0 = time.time(); sc.frame_set(i); r.filepath = doel; bpy.ops.render.render(write_still=True); print('klaar', i, round(time.time()-t0, 1), flush=True)
