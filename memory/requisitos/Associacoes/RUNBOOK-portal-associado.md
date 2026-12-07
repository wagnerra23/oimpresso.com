---
title: "RUNBOOK — Associacoes/Public/Membro (portal do associado, C2 · US-ASSOC-027)"
module: Associacoes
tela: Associacoes/Public/Membro
owner: W
status: ativo
last_validated: "2026-12-02"
preconditions:
  - "Pacote associacoes_module na empresa da associação"
  - "Migrations do Modules/Associacoes aplicadas (inclui assoc_avisos)"
  - "Link + PIN gerados pelo botão Área da tela de associadas"
steps:
  - "Abrir o link no celular, digitar o PIN e conferir carteirinha digital, laudo, direitos e documentos"
  - "Ler o QR com outro celular e conferir que aparece Carteirinha confere"
  - "Retirar e dar de novo Mostrar minha saúde à associação e conferir o dossiê do lado da associação"
  - "TWA: incluir /associacoes/m/ e /associacoes/carteirinha/ no intent-filter (seção 1)"
related_adrs:
  - 0451-associacoes-rede-uniafibro-area-de-membros
  - 0093-multi-tenant-isolation-tier-0
  - 0358-doutrina-de-teste-tenant-98-supersede-0101
---

# RUNBOOK — Portal do associado (C2)

Como pôr no ar e operar a área do associado (`/associacoes/m/{token}`) com a carteirinha digital,
o laudo da equipe, os direitos, os documentos e os avisos por WhatsApp (US-ASSOC-027).

## 1. Abrir dentro do app (TWA da Play)

O app "Uniafibro" na Play (`com.oimpresso.fisio`) é o invólucro TWA do portal do paciente do Fisio,
no repositório `oimpresso-app`, pasta `fisio-twa` (ADR 0451). Hoje ele só captura `/fisio/...`; o link
do associado abre no navegador. Para abrir no app:

1. No `oimpresso-app/fisio-twa`, no `twa-manifest.json` (Bubblewrap), acrescentar ao intent-filter
   os caminhos `/paciente/` (o link único do associado desde a ADR 0488), `/associacoes/m/` (link antigo, que leva ao novo) e `/associacoes/carteirinha/` do domínio em que o link é gerado
   (`config('associacoes.portal.url_base')`, hoje `https://vivafibro.com.br`). Se o domínio for outro
   que o do app, ele entra também em `additionalTrustedOrigins`.
2. No domínio do link, publicar `/.well-known/assetlinks.json` com o `package_name` e a impressão SHA-256
   da chave de assinatura da Play (a mesma do app atual). Sem isso o Android abre a barra do navegador.
3. `bubblewrap update` → `bubblewrap build`, subir o `.aab` numa faixa de teste interno da Play.
4. Conferir num celular: tocar no link do WhatsApp abre o app, pede o PIN e mostra a carteirinha.
5. Promover para produção na Play. **Decisão e execução de [W]** (conta da Play).

Sem o passo 1, nada quebra: o link abre no navegador do celular, com a mesma tela.

## 2. Avisos por WhatsApp

- Desligados por padrão: `associacoes.avisos.ligado = false` em `Modules/Associacoes/Config/config.php`.
  Ligar manda mensagem a pessoas reais; só com decisão de [W].
- Só sai para quem tem o aceite `whatsapp` vigente, pelo contrato `AvisaClienteWhatsapp` (o Modules/Whatsapp
  confere canal, contato da mesma empresa, opt-out e celular). Um aviso por evento (`assoc_avisos`).
- Varredura diária `php artisan associacoes:avisos-whatsapp` às 09:10 (só no ambiente `live`).
  Antes de ligar, conferir se a empresa também usa `fisio:confirmacoes` (confirmação de consulta do
  Fisio): os dois avisam consulta e o associado receberia duas mensagens.

## 3. Conferir uma carteirinha

O QR abre `/associacoes/carteirinha/{codigo}`. Quem confere de fora vê iniciais e associação; a
associação, logada na empresa dela, vê o nome. "Não confere" = código adulterado, associado desligado
ou empresa sem o pacote.
