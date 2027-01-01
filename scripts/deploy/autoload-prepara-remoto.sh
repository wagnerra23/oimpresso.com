#!/usr/bin/env bash
# Roda NO SERVIDOR (via `ssh ... bash -s -- <sha> < este arquivo`), dentro do checkout de produção,
# com o site ABERTO. Gera o autoload do commit que vai entrar num diretório ao lado
# (~/deploy-autoload), sem tocar em nada que o site lê. Com o site fechado, o janela-remota.sh só
# põe os arquivos prontos no lugar.
#
# Por quê: o `composer dump-autoload` levava ~52 dos ~115 s em que o site ficava em 503
# (run 53058475615, 2026-12-31), porque varre app/, Modules/ e todo o vendor.
#
# Por que no servidor e não no runner: o mapa depende do vendor INSTALADO e da versão do Composer.
# Aqui são os mesmos do dump que rodava antes, então o resultado é o mesmo, byte a byte.
#
# O vendor/ ao lado é feito de links para os pacotes do vendor/ no ar, com uma CÓPIA de
# vendor/composer/ e de autoload.php, que são os únicos arquivos que o dump escreve.
#
# Falhar aqui não para o deploy: sem o PRONTO deste commit, o janela-remota.sh gera o autoload
# com o site fechado, como era antes.
set -euo pipefail
main() {
  local SHA="${1:?commit obrigatório}" SITE="$PWD" AO_LADO="${AO_LADO:-$HOME/deploy-autoload}" p
  # Apaga primeiro: preparo velho nunca sobrevive a uma falha. O rm não segue os links.
  rm -rf "$AO_LADO"
  git cat-file -e "$SHA^{commit}" 2>/dev/null || git fetch -q origin
  git cat-file -e "$SHA^{commit}"
  test -f vendor/autoload.php
  git show "$SHA:composer.lock" | cmp -s - composer.lock \
    || { echo "o composer.lock mudou: o autoload sai do composer install, com o site fechado"; exit 1; }

  mkdir -p "$AO_LADO/vendor"
  git show "$SHA:composer.json" > "$AO_LADO/composer.json"
  git show "$SHA:composer.lock" > "$AO_LADO/composer.lock"
  # Só as pastas que o composer.json DESTE commit manda varrer.
  # Sem `< <(...)`: a Hostinger não tem /dev/fd, e o preparo morria aqui (run 53067991425).
  local -a RAIZES=()
  local LISTA
  LISTA=$(php -r '
    $c = json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR); $r = [];
    foreach (["autoload", "autoload-dev"] as $b) { array_walk_recursive($c[$b], function ($p) use (&$r) { $r[] = rtrim($p, "/"); }); }
    echo implode("\n", array_unique(array_filter($r))), "\n";' "$AO_LADO/composer.json")
  while IFS= read -r p; do
    if [ -n "$p" ] && git cat-file -e "$SHA:$p" 2>/dev/null; then RAIZES+=("$p"); fi
  done <<< "$LISTA"
  [ "${#RAIZES[@]}" -gt 0 ] || { echo "nenhuma pasta de autoload no composer.json"; exit 1; }
  git archive "$SHA" -- "${RAIZES[@]}" | tar -x -C "$AO_LADO"

  for p in vendor/* vendor/.[!.]*; do
    [ -e "$p" ] || continue
    case "$p" in
      vendor/composer) cp -a "$p" "$AO_LADO/vendor/" ;;
      *) if [ -d "$p" ]; then ln -s "$SITE/$p" "$AO_LADO/$p"; else cp -a "$p" "$AO_LADO/vendor/"; fi ;;
    esac
  done

  (cd "$AO_LADO" && composer dump-autoload -o --no-interaction --no-scripts \
    --ignore-platform-req=ext-opentelemetry --ignore-platform-req=ext-sodium 2>&1 | tail -3)

  test -s "$AO_LADO/vendor/composer/autoload_classmap.php"
  # Os caminhos são relativos ao próprio vendor/. Um caminho do diretório ao lado gravado no mapa
  # faria o site depender dele.
  if grep -lF "$AO_LADO" "$AO_LADO"/vendor/autoload.php "$AO_LADO"/vendor/composer/autoload_*.php; then
    echo "o autoload gerado aponta para $AO_LADO; não serve"; exit 1
  fi
  # As classes de que o boot depende, no fonte deste commit (mesmo conferidor da janela).
  git archive "$SHA" -- bootstrap/app.php scripts/deploy/verify-classmap.php | tar -x -C "$AO_LADO"
  php "$AO_LADO/scripts/deploy/verify-classmap.php"
  # O PRONTO prende o preparo a este commit e a este vendor. É a última coisa gravada.
  echo "$SHA $(md5sum < vendor/composer/installed.json | cut -d' ' -f1)" > "$AO_LADO/PRONTO"
  echo "autoload de $SHA pronto em $AO_LADO"
}
main "$@" </dev/null
