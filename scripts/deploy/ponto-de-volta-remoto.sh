#!/usr/bin/env bash
# Roda NO SERVIDOR (via `ssh ... bash -s < este arquivo`), dentro do checkout de produção,
# ANTES do maintenance. Guarda o que a volta automática (volta-remota.sh) precisa e que o git
# não tem: os bundles publicados (gitignored) e o modo das chaves do Passport.
#
# O código não é copiado: o commit em produção está no git do servidor. O vendor também não:
# se o composer.lock mudar, a volta reinstala o do commit anterior.
#
# Imprime SÓ o SHA em produção na última linha (o deploy lê dali).
set -euo pipefail
GUARDA="${GUARDA:-$HOME/deploy-volta}"

rm -rf "$GUARDA.novo"
mkdir -p "$GUARDA.novo"
if [ -d public/build-inertia ]; then
  mkdir "$GUARDA.novo/build-inertia"
  # Assets têm hash no nome, então o conteúdo de um nome não muda: hard link basta (instantâneo,
  # sem gastar disco) e sobrevive à poda de 3 dias do passo que publica. Todo o resto
  # (manifest.json) é regravado no lugar, por isso vai por cópia de verdade.
  for f in public/build-inertia/* public/build-inertia/.[!.]*; do
    [ -e "$f" ] || continue
    if [ "$(basename "$f")" = assets ]; then
      cp -al "$f" "$GUARDA.novo/build-inertia/" 2>/dev/null || cp -a "$f" "$GUARDA.novo/build-inertia/"
    else
      cp -a "$f" "$GUARDA.novo/build-inertia/"
    fi
  done
fi
if [ -d public/css ]; then cp -a public/css "$GUARDA.novo/css"; fi
for k in oauth-private.key oauth-public.key; do
  if [ -f "storage/$k" ]; then echo "$(stat -c %a "storage/$k") storage/$k"; fi
done > "$GUARDA.novo/modos"
git rev-parse HEAD > "$GUARDA.novo/sha"

rm -rf "$GUARDA"
mv "$GUARDA.novo" "$GUARDA"
cat "$GUARDA/sha"
