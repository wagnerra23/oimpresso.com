#!/usr/bin/env bash
# Roda NO SERVIDOR (via `ssh ... bash -s -- <anterior> <novo> <migrou> < este arquivo`), dentro
# do checkout de produção. Volta o código ao commit que estava no ar antes deste deploy.
# Quem decide chamar, abre o site e confere por HTTP é o scripts/deploy/volta.sh, na máquina
# do deploy. Este script TERMINA COM O SITE EM MAINTENANCE.
#
#   <migrou>: sim | nao, se o passo `migrate` chegou a começar.
#
# Banco: nunca é revertido. O down() das migrations apaga coluna e tabela com dado dentro, e
# entre o migrate e a falha pode ter entrado dado. Ou a migration é só adição, que o código
# anterior ignora (migrations-aditivas.php), ou a volta é recusada.
#
# O que não é tocado: storage/ (sessões, uploads, chaves, logs), .env e o banco. O agendador
# não roda em maintenance, então nenhum comando pega o código pela metade.
#
# Saída: 0 = código anterior no lugar e bootando · 3 = recusada, nada foi mexido ·
#        outro = começou e não terminou (o site fica em maintenance).
set -uo pipefail
ANTERIOR="${1:?commit anterior obrigatório}"
NOVO="${2:?commit novo obrigatório}"
MIGROU="${3:?migrou (sim|nao) obrigatório}"
GUARDA="${GUARDA:-$HOME/deploy-volta}"
IGNORA="--ignore-platform-req=ext-opentelemetry --ignore-platform-req=ext-sodium"

recusa() { echo "VOLTA RECUSADA: $*"; exit 3; }
passo() { echo "--- $*"; }

# ── Dá para voltar? Nada é mexido até o fim deste bloco. ─────────────────────────────────
git cat-file -e "$ANTERIOR^{commit}" 2>/dev/null || recusa "o commit anterior ($ANTERIOR) não está no servidor."
[ "$(cat "$GUARDA/sha" 2>/dev/null)" = "$ANTERIOR" ] || recusa "o ponto de volta guardado não é do commit $ANTERIOR."
if [ "$MIGROU" = sim ]; then
  TMP=$(mktemp -d)
  # quotepath=off: nome com acento sai literal. Só migration ADICIONADA: editar uma já rodada não roda de novo.
  NOVAS=$(git -c core.quotepath=off diff --name-only --diff-filter=A "$ANTERIOR" "$NOVO" -- | grep -iE '(^|/)migrations/[^/]+\.php$') || true
  if [ -n "$NOVAS" ]; then
    git show "$NOVO:scripts/deploy/migrations-aditivas.php" > "$TMP/confere.php" || recusa "sem o conferidor de migrations no commit novo."
    ARQS=()
    while IFS= read -r f; do
      git show "$NOVO:$f" > "$TMP/$(basename "$f")" || recusa "não li $f no commit novo."
      ARQS+=("$TMP/$(basename "$f")")
    done <<< "$NOVAS"
    php "$TMP/confere.php" "${ARQS[@]}" | sed "s#$TMP/##"
    [ "${PIPESTATUS[0]}" = 0 ] || recusa "há migration que não é só adição; o código anterior pode quebrar com este banco."
  fi
fi

# ── Volta ────────────────────────────────────────────────────────────────────────────────
passo "site em maintenance"
if [ ! -f storage/framework/down ]; then
  # Se o código novo não boota, o artisan falha aqui; tenta de novo com o anterior, adiante.
  php artisan down --retry=60 --refresh=15 --render='errors::503' >/dev/null 2>&1 \
    || php artisan down --retry=60 --refresh=15 >/dev/null 2>&1 || echo "o código novo não deixou entrar em maintenance; sigo"
fi

passo "código em $ANTERIOR"
rm -f .git/index.lock .git/refs/heads/main.lock
git checkout -q -f main && git reset -q --hard "$ANTERIOR" || exit 5

if ! git diff --quiet "$ANTERIOR" "$NOVO" -- composer.lock || [ ! -f vendor/autoload.php ]; then
  passo "composer install do commit anterior (o lock mudou)"
  composer install --optimize-autoloader --no-interaction --no-scripts $IGNORA 2>&1 | tail -5
  [ "${PIPESTATUS[0]}" = 0 ] || exit 6
fi
# Manifesto de pacotes e config em cache são do código novo: um provider que não existe mais
# impede o artisan de bootar (2026-10-06). O Laravel os refaz.
rm -f bootstrap/cache/packages.php bootstrap/cache/services.php bootstrap/cache/config.php
passo "autoload"
composer dump-autoload -o --no-interaction --no-scripts $IGNORA 2>&1 | tail -2
[ "${PIPESTATUS[0]}" = 0 ] || exit 7

if [ ! -f storage/framework/down ]; then
  php artisan down --retry=60 --refresh=15 --render='errors::503' >/dev/null 2>&1 || exit 8
fi

passo "bundles do commit anterior"
if [ -d "$GUARDA/build-inertia" ]; then
  mkdir -p public/build-inertia/assets
  # Os assets do deploy que falhou ficam: quem abriu a tela nesse intervalo ainda os pede.
  cp -an "$GUARDA/build-inertia/assets/." public/build-inertia/assets/ 2>/dev/null || true
  for f in "$GUARDA"/build-inertia/* "$GUARDA"/build-inertia/.[!.]*; do
    [ -f "$f" ] && { cp -af "$f" public/build-inertia/ || exit 9; }
  done
fi
if [ -d "$GUARDA/css" ]; then mkdir -p public/css; cp -af "$GUARDA/css/." public/css/ || exit 9; fi
while read -r modo arq; do [ -f "$arq" ] && chmod "$modo" "$arq"; done < "$GUARDA/modos"

passo "caches"
for c in config:clear route:clear view:clear cache:clear config:cache package:discover; do
  php artisan "$c" >/dev/null 2>&1 || { echo "falhou: artisan $c"; exit 10; }
done
find app bootstrap config routes public Modules -name '*.php' -exec touch {} + 2>/dev/null || true

passo "o código anterior boota?"
php artisan about >/dev/null 2>&1 || exit 11
echo "CÓDIGO ANTERIOR NO LUGAR: $(git rev-parse HEAD)"
