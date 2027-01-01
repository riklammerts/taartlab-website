"""zet de filmbeelden om naar webp. gebruik: python3 verpak.py <map film> <map poster> <uitvoermap>"""
import sys, glob, os
import numpy as np
from PIL import Image
def kleur(pad):
    """korst van oranje naar goudbruin; roze muur en wijnrood blijven zoals ze zijn"""
    a = np.asarray(Image.open(pad).convert('RGB').convert('HSV')).astype(float); h, s, v = a[..., 0], a[..., 1], a[..., 2]
    m = np.clip((s-118)/40, 0, 1)*np.clip((h-4)/5, 0, 1)*np.clip((34-h)/8, 0, 1)
    a[..., 0] = h+m*3.3; a[..., 1] = s*(1-.02*m); a[..., 2] = v*(1-.05*m)
    return Image.fromarray(a.clip(0, 255).astype('uint8'), 'HSV').convert('RGB')
f, p, u = sys.argv[1:]
for v, q in (('breed', 84), ('hoog', 82)):
    a = f'{p}/{v}000.jpg'
    if os.path.exists(a): kleur(a).save(f'{u}/poster-{v}.webp', quality=q, method=6)
for a in sorted(glob.glob(f+'/*.jpg')):
    n = os.path.basename(a)[:-4]; d = f'{u}/{n[:-3]}-{n[-2:]}.webp'
    if not os.path.exists(d): kleur(a).save(d, quality=68, method=6)
