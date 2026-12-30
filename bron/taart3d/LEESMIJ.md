# 3D-taart

Bron van `assets/taart3d.js`. De taart is in code gemodelleerd, de huid komt uit eigen foto's.

    npm i three@0.170.0 esbuild
    npx esbuild pagina.mjs --bundle --minify --format=iife --target=es2020 --outfile=../../assets/taart3d.js

Verhoog na een wijziging het getal achter `taart3d.js?v=` in `index.html`.
