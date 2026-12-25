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
  # Os assets têm hash no nome e o passo que publica só acrescenta: os do commit no ar continuam
  # na pasta, exceto se a poda de 3 dias os levar. Por isso só são guardados quando o build no ar
  # já passou de 2 dias, e só os dele (gravados junto com o manifest). Guardar a pasta inteira
  # levou 143 s na 1ª publicação (2026-12-24): ela junta os assets de todos os deploys de 3 dias.
  # Hard link basta, porque o conteúdo de um nome não muda. O resto (manifest.json) é regravado
  # no lugar, por isso vai por cópia de verdade.
  for f in public/build-inertia/* public/build-inertia/.[!.]*; do
    [ -e "$f" ] || continue
    if [ "$(basename "$f")" = assets ]; then
      mkdir "$GUARDA.novo/build-inertia/assets"
      M=$(stat -c %Y public/build-inertia/manifest.json 2>/dev/null || echo 0)
      if [ $(( $(date +%s) - M )) -gt 172800 ]; then
        DELE=(find "$f" -maxdepth 1 -type f -newermt "@$((M - 3600))")
        "${DELE[@]}" -exec cp -al -t "$GUARDA.novo/build-inertia/assets" {} + 2>/dev/null \
          || "${DELE[@]}" -exec cp -af -t "$GUARDA.novo/build-inertia/assets" {} +
      fi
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
