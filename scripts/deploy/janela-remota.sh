#!/usr/bin/env bash
# Roda NO SERVIDOR (via `ssh ... bash -s -- <args> < este arquivo`), dentro do checkout de produção.
# Tudo o que o deploy faz com o site FECHADO, numa conexão só: fecha, troca o código, confere, abre.
# Quem chama e lê o resultado é o scripts/deploy/janela.sh, na máquina do deploy.
#
# Por quê: eram 17 passos do deploy.yml, cada um com uma conexão SSH nova (2 a 3 s cada). O que
# dá para fazer com o site aberto saiu daqui: git fetch, autoload, token do OPcache e assets.
#
# <sha> <segredo> <migra sim|nao> <instala sim|nao> <site> [artisan extra]
#
# Saída: uma linha "ETAPA <nome> <epoch>" ao começar cada etapa, "ABERTO <epoch>" quando o site
# volta, e por último "FIM rc=<n> etapa=<onde parou> migrou=<sim|nao>". Parar no meio deixa o
# site em maintenance: quem decide entre voltar e abrir são a volta automática e o Failsafe.
set -euo pipefail
ETAPA=inicio
MIGROU=nao
IGNORA="--ignore-platform-req=ext-opentelemetry --ignore-platform-req=ext-sodium"
etapa() { ETAPA="$1"; echo "ETAPA $1 $(date +%s)"; }
fim() { local rc=$?; echo "FIM rc=$rc etapa=$ETAPA migrou=$MIGROU"; }

dump() { composer dump-autoload -o --no-interaction --no-scripts $IGNORA 2>&1 | tail -10; }

# Põe no lugar o autoload que o autoload-prepara-remoto.sh gerou com o site aberto. Só serve se
# for deste commit E deste vendor.
usa_preparado() {
  local f
  [ "$(cat "$AO_LADO/PRONTO" 2>/dev/null)" = "$SHA $(md5sum < vendor/composer/installed.json | cut -d' ' -f1)" ] || return 1
  # Os arquivos que o `dump-autoload` escreve, e mais nenhum. O que ele deixou de gerar sai.
  for f in ClassLoader InstalledVersions platform_check include_paths autoload_files autoload_namespaces \
           autoload_psr4 autoload_classmap autoload_static autoload_real; do
    if [ -f "$AO_LADO/vendor/composer/$f.php" ]; then
      mv -f "$AO_LADO/vendor/composer/$f.php" "vendor/composer/$f.php" || return 1
    else
      rm -f "vendor/composer/$f.php"
    fi
  done
  mv -f "$AO_LADO/vendor/autoload.php" vendor/autoload.php || return 1
  rm -f "$AO_LADO/PRONTO" # usado: os arquivos já saíram de lá
}

zera_opcache() {
  local token
  token=$(tr -d '\r\n' < storage/app/opcache_reset_token 2>/dev/null) || true
  [ -n "$token" ] || { echo "::warning::sem token de OPcache; o gate web pode ver bytecode velho"; return 0; }
  # Pela config do curl: o token não aparece na lista de processos nem no log.
  printf 'url = "%s/_ops_opcache_reset.php?token=%s"\n' "$SITE" "$token" | curl -sS --max-time 30 -K - 2>/dev/null \
    | grep -E 'OPCACHE_(RESET_OK|UNAVAILABLE)' \
    || echo "::warning::reset de OPcache pré-gate não confirmado (o obrigatório, depois de abrir, segue validando)"
}

# /login no PHP web de verdade, pelo cookie de bypass do maintenance. O `artisan about` não monta
# o pipeline HTTP: middleware web que não resolve passa por ele e dá 500 em toda rota (2026-06-23).
# Só reprova com prova de 5xx. 503 = o bypass não engatou; 000 = sem resposta. Esses dois ficam
# para o smoke depois de abrir, para uma sonda ruim não derrubar um deploy bom.
# A rota do bypass conta: se o middleware GLOBAL estoura, é ela que dá 500, o cookie não vem e o
# /login responde 503 como se o bypass não tivesse engatado (visto no ensaio de 2026-12-31).
gate_web() {
  local code pote bypass
  pote=$(mktemp)
  bypass=$(printf 'url = "%s/%s"\n' "$SITE" "$SEGREDO" | curl -sS -c "$pote" -o /dev/null -w '%{http_code}' --max-time 30 -K -) || true
  code=$(curl -sL -b "$pote" -o /dev/null -w '%{http_code}' --max-time 30 "$SITE/login") || true
  rm -f "$pote"
  echo "gate web: bypass => HTTP $bypass, /login => HTTP $code"
  if [[ "$bypass" == 5* && "$bypass" != 503 ]]; then code="$bypass"; fi
  case "$code" in
    200|301|302) ;;
    503) echo "::warning::gate web inconclusivo (503: o bypass não engatou); fica para o smoke" ;;
    5*) echo "::error::gate web: HTTP $code no PHP web. O site fica em maintenance."
        tail -40 storage/logs/laravel.log 2>/dev/null || true
        return 1 ;;
    *) echo "::warning::gate web inconclusivo (HTTP ${code:-000}); fica para o smoke" ;;
  esac
}

main() {
  SHA="${1:?commit obrigatório}" SEGREDO="${2:?segredo obrigatório}"
  local MIGRA="${3:?migra (sim|nao)}" INSTALA="${4:?instala (sim|nao)}" k
  SITE="${5:?site obrigatório}"
  local EXTRA="${6:-}"
  AO_LADO="${AO_LADO:-$HOME/deploy-autoload}"
  trap fim EXIT

  # Sem o commit no servidor não há o que publicar: para aqui, com o site aberto.
  git cat-file -e "$SHA^{commit}" 2>/dev/null || git fetch -q origin
  git cat-file -e "$SHA^{commit}"

  etapa fecha
  # --render: o HTML fica pronto em storage/framework/maintenance.php e o 503 sai sem subir o
  # Laravel (sem isso, autoload pela metade vira 500: 2026-06-18 e 06-23). Sem o --render é o
  # plano B. Se nem assim fechar, segue: o código no ar não boota, e este deploy é o conserto.
  php artisan down --retry=60 --refresh=15 --render='errors::503' --secret="$SEGREDO" >/dev/null 2>&1 \
    || php artisan down --retry=60 --refresh=15 --secret="$SEGREDO" >/dev/null 2>&1 \
    || echo "::warning::o código no ar não deixou entrar em maintenance; sigo"

  etapa codigo
  # Sempre o commit que gerou os bundles, nunca a ponta do main (par descasado: 2026-09-21).
  git checkout -q main
  git reset -q --hard "$SHA"
  [ "$(git rev-parse HEAD)" = "$SHA" ] || { echo "::error::o servidor não ficou em $SHA"; exit 1; }

  etapa autoload
  if [ "$INSTALA" = sim ]; then
    # Sem --no-dev: o Faker é usado em produção (2026-04-25). Os manifestos saem porque podem citar
    # um provider que este install removeu, e o artisan não bootaria (2026-10-06).
    composer install --optimize-autoloader --no-interaction --no-scripts $IGNORA 2>&1 | tail -20
    rm -f bootstrap/cache/packages.php bootstrap/cache/services.php
    dump
  elif usa_preparado; then
    echo "autoload preparado com o site aberto: no lugar"
  else
    echo "::warning::sem autoload preparado para este commit; gerando com o site fechado (~50 s)"
    dump
  fi

  etapa classmap
  # Classe do boot fora do mapa: refaz uma vez (fonte pego em fluxo) e, se ainda faltar, para.
  php scripts/deploy/verify-classmap.php || { echo "classmap incompleto; refaço 1x"; dump; php scripts/deploy/verify-classmap.php; }

  etapa console
  # Comando registrado que não resolve derruba o schedule:run do cron com a web em 200 (2026-06-17).
  php artisan about 2>&1 | tail -40

  if [ "$MIGRA" = sim ]; then
    etapa migrate
    MIGROU=sim
    php artisan migrate --force 2>&1 | tail -20
  fi
  if [ -n "$EXTRA" ]; then
    etapa extra
    eval "php artisan $EXTRA" 2>&1 | tail -30
  fi

  etapa bundles
  bash scripts/deploy/bundles-remoto.sh troca

  etapa caches
  php scripts/deploy/caches.php
  chmod -R 775 storage bootstrap/cache 2>/dev/null || true
  # O chmod acima abre as chaves do Passport para outros usuários do servidor: 660.
  for k in storage/oauth-private.key storage/oauth-public.key; do
    if [ -f "$k" ]; then chmod 660 "$k"; fi
  done

  etapa opcache
  find app bootstrap config routes public -name '*.php' -exec touch {} + 2>/dev/null || true
  zera_opcache

  etapa web
  gate_web

  etapa abre
  php artisan up
  echo "ABERTO $(date +%s)"
}
# O script chega por stdin: o main é lido inteiro antes de rodar, e nenhum comando come o resto.
main "$@" </dev/null
