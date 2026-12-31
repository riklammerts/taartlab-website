"""Maakt het beeld voor de hero uit de eigen foto's.
gebruik: python3 beeld.py <taart.webp 1024px> <punt.jpg> <uitvoermap>"""
import sys
from PIL import Image, ImageFilter
import numpy as np
bron, punt, uit = sys.argv[1:4]
# 1. hele taart: verpakking langs de rand weg, daarna warm gegradeerd
im = Image.open(bron).convert('RGBA'); n = im.width
a = np.asarray(im).astype(float); lum = a[..., :3].mean(2); vol = a[..., 3] > 128
# van buiten naar binnen: donkere (bakje) en grijze pixels horen niet bij de taart
grijs = (a[..., :3].max(2)-a[..., :3].min(2) < 26)
weg = ~vol; kan = vol & ((lum < 44) | (grijs & (lum > 60)))
for _ in range(26):
    b = weg.copy(); b[1:] |= weg[:-1]; b[:-1] |= weg[1:]; b[:, 1:] |= weg[:, :-1]; b[:, :-1] |= weg[:, 1:]
    weg = weg | (b & kan)
alfa = Image.fromarray(((~weg)*255).astype('uint8')).filter(ImageFilter.MedianFilter(7)).filter(ImageFilter.MinFilter(3)).filter(ImageFilter.GaussianBlur(1))
M = 1560
rgb = im.convert('RGB').resize((M, M), Image.LANCZOS).filter(ImageFilter.UnsharpMask(1.8, 60, 2))
a = np.asarray(rgb).astype(float)/255; l = a.mean(2, keepdims=True)
a = a + .13*(a-.47)*(1-np.abs(2*l-1)); a = a*np.array([1.06, 1.02, .97])
doel = Image.fromarray((a.clip(0, 1)*255).astype('uint8')); doel.putalpha(alfa.resize((M, M), Image.LANCZOS))
for b, q in ((1560, 78), (1000, 76)):
    d = doel.resize((b, b), Image.LANCZOS); d.save(f'{uit}/hero-taart-{b}.webp', quality=q, alpha_quality=85, method=6)
# 2. macro van de punt, warm gegradeerd
p = Image.open(punt).convert('RGB').crop((0, 560, 1720, 2360))
a = np.asarray(p).astype(float)/255; l = a.mean(2, keepdims=True)
sat = a.max(2, keepdims=True)-a.min(2, keepdims=True); neutraal = (1-(sat/.2).clip(0, 1))
warm = np.array([.70, .47, .33]); a = a*(1-neutraal*.92) + (l*warm*1.02)*neutraal*.92   # bord en tafel naar karamel
a = a*np.array([1.09, 1.0, .88]); a = a + .2*(a-.45)*(1-np.abs(2*l-1))
p = Image.fromarray((a.clip(0, 1)*255).astype('uint8')).filter(ImageFilter.UnsharpMask(1.6, 45, 2))
for b, q in ((1720, 62), (1100, 60)):
    d = p.resize((b, round(p.height*b/p.width)), Image.LANCZOS); d.save(f'{uit}/hero-macro-{b}.webp', quality=q+14, method=6); d.save(f'{uit}/hero-macro-{b}.avif', quality=q)
