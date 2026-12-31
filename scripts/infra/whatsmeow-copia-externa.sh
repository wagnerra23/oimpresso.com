#!/usr/bin/env bash
# whatsmeow-copia-externa.sh — leva o backup das sessões do WhatsApp para fora do CT 100 (US-WA-338).
#
# POR QUE EXISTE: os 14 dias de backup moram no mesmo servidor do daemon. Se ele se perder, todo canal pede
# QR de novo e o histórico pendente se perde (achado 9 da auditoria de 2026-12-30).
#
# O arquivo abre as contas de WhatsApp, por isso sai daqui CIFRADO para um certificado: o CT 100 só tem a
# parte pública, e o destino só guarda. Antes de cifrar, o ensaio de restauração tem de passar.
#
# Saídas: 0 = em dia · 2 = o backup local está velho · 3 = a cópia falhou. Quem avisa a equipe é a produção:
# `backup:de-fora` acusa no sino quando a última cópia recebida passa de 26 horas (vale até com o CT 100 fora).
# Instalação: memory/requisitos/Whatsapp/runbooks/restore-auth-state.md §Cópia fora do CT 100
set -uo pipefail
umask 077

AQUI="$(cd "$(dirname "$0")" && pwd)"
ORIGEM="${WM_ORIGEM:-/srv/backup/whatsmeow}"
CERT="${WM_CERT:-/etc/oimpresso/whatsmeow-copia.crt}"
SSH_ALVO="${WM_SSH_ALVO:-u906587222@148.135.133.115}"
SSH_PORTA="${WM_SSH_PORTA:-65002}"
SSH_CHAVE="${WM_SSH_CHAVE:-/root/.ssh/whatsmeow_copia}"
IDADE_MAX_H="${WM_IDADE_MAX_H:-26}"
NOME_OK='^whatsmeow-auth-[0-9]{8}-[0-9]{4}\.tar\.gz$'

log() { echo "[$(date -Is)] [whatsmeow-copia] $*"; }
encerrar() { log "$2"; exit "$1"; }

remoto() {
  ssh -4 -i "$SSH_CHAVE" -p "$SSH_PORTA" -o BatchMode=yes -o IdentitiesOnly=yes \
    -o ConnectTimeout=60 -o ServerAliveInterval=15 -o ServerAliveCountMax=8 "$SSH_ALVO" "$@"
}
# A Hostinger recusa a primeira conexão de vez em quando.
tentar() { local i; for i in 1 2 3; do "$@" && return 0; [ "$i" = 3 ] || sleep "${WM_ESPERA:-20}"; done; return 1; }

[ -f "$CERT" ] || encerrar 3 "falhou: sem o certificado $CERT"
nome="$(find "$ORIGEM" -maxdepth 1 -type f -printf '%f\n' 2>/dev/null | grep -E "$NOME_OK" | sort | tail -1)"
[ -n "$nome" ] || encerrar 3 "falhou: nenhum backup em $ORIGEM"
idade_h="$(( ($(date +%s) - $(stat -c %Y "$ORIGEM/$nome")) / 3600 ))"

existentes="$(tentar remoto listar)" || encerrar 3 "falhou: sem conexao com o destino"
if ! grep -qxF "$nome.cms" <<< "$existentes"; then
  "$AQUI/whatsmeow-ensaio-restauracao.sh" "$ORIGEM/$nome" || encerrar 3 "falhou: $nome nao restaura"

  T="$(mktemp -d)" || encerrar 3 "falhou: sem pasta temporaria"
  trap 'rm -rf "${T:?}"' EXIT
  openssl cms -encrypt -binary -stream -aes-256-cbc -outform DER -in "$ORIGEM/$nome" -out "$T/c" "$CERT" \
    || encerrar 3 "falhou: nao cifrei"
  hash="$(sha256sum "$T/c" | cut -d' ' -f1)"
  enviar() { remoto guardar "$nome.cms" "$hash" < "$T/c" >/dev/null; }
  if ! tentar enviar; then
    # A conexão pode ter caído depois de o destino guardar: quem decide é a lista dele.
    remoto listar | grep -qxF "$nome.cms" || encerrar 3 "falhou: o destino nao guardou $nome"
  fi
  log "levado: $nome.cms ($(stat -c %s "$T/c") bytes)"
fi

[ "$idade_h" -le "$IDADE_MAX_H" ] || encerrar 2 "origem velha: o backup mais novo tem ${idade_h}h"
encerrar 0 "em dia: $nome"
