#!/usr/bin/env bash
# Roda NO SERVIDOR (via `ssh ... bash -s -- <fase> < este arquivo`), dentro do checkout de produção.
# Publica os bundles que o runner deixou em public/.deploy_incoming, em três fases:
#
#   acrescenta  site ABERTO, antes do maintenance: põe os assets novos ao lado dos que estão no ar.
#   troca       site em maintenance: troca o índice (manifest.json e afins) e o css.
#   poda        site ABERTO, depois: apaga asset sem uso há mais de 3 dias.
#
# Por quê: tudo isso rodava com o site fechado e levava de 3 a 187 s (30 deploys, 2026-12-25),
# porque a pasta junta os assets de todos os deploys de 3 dias.
#
# Quem está com o sistema aberto não percebe: o asset tem hash no nome, então o novo não toma o
# lugar do que a tela pede, e o índice só muda na troca. Parar no meio de `acrescenta` deixa só
# arquivo a mais, que ninguém pede.
set -euo pipefail
FASE="${1:?fase (acrescenta|troca|poda)}"
cd public
VEM=.deploy_incoming

case "$FASE" in
  acrescenta)
    test -s "$VEM/build-inertia/manifest.json" && test -d "$VEM/build-inertia/assets" && test -d "$VEM/css" \
      || { echo "bundle incompleto em $VEM"; exit 1; }
    mkdir -p build-inertia/assets
    (cd "$VEM/build-inertia/assets" && find . -type f) > "$VEM/lista"
    test -s "$VEM/lista" || { echo "nenhum asset no bundle"; exit 1; }
    (cd "$VEM/build-inertia/assets" && find . -type d) | (cd build-inertia/assets && xargs -d '\n' mkdir -p)
    # rename no mesmo disco: não regrava o conteúdo, e quem está baixando um asset nunca pega metade.
    (cd "$VEM/build-inertia/assets" && find . -maxdepth 1 -type f -exec mv -f -t ../../../build-inertia/assets {} +)
    while IFS= read -r f; do
      if [ -f "$VEM/build-inertia/assets/$f" ]; then mv -f "$VEM/build-inertia/assets/$f" "build-inertia/assets/$f"; fi
      test -s "build-inertia/assets/$f" || { echo "asset não chegou: $f"; exit 1; }
    done < "$VEM/lista"
    touch "$VEM/ASSETS_OK"
    echo "assets no lugar: $(wc -l < "$VEM/lista"); o índice ainda é o anterior"
    ;;
  troca)
    test -f "$VEM/ASSETS_OK" || { echo "a fase acrescenta não terminou; não troco o índice"; exit 1; }
    if [ -f build-inertia/manifest.json ]; then cp -a build-inertia/manifest.json build-inertia/manifest.anterior.json; fi
    rmdir "$VEM"/build-inertia/assets 2>/dev/null || rm -rf "$VEM/build-inertia/assets"
    # O manifest vai por último e por rename: ou é o anterior, ou é o novo inteiro.
    mkdir -p css
    cp -af "$VEM/css/." css/
    mv -f "$VEM/build-inertia/manifest.json" "$VEM/manifest.novo"
    cp -af "$VEM/build-inertia/." build-inertia/
    mv -f "$VEM/manifest.novo" build-inertia/manifest.json
    rm -rf "$VEM" build-inertia.old
    echo "índice e css trocados"
    head -c 200 build-inertia/manifest.json; echo
    ;;
  poda)
    echo "assets sem uso há mais de 3 dias apagados: $(find build-inertia/assets -type f -mtime +3 -print -delete | wc -l)"
    ;;
  *) echo "fase desconhecida: $FASE"; exit 2 ;;
esac
