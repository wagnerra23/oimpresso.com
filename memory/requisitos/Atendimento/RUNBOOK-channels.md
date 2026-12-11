---
last_validated: "2026-12-11"
slug: runbook-atendimento-channels
title: "RUNBOOK — /atendimento/canais (lista e detalhe do canal)"
type: runbook
module: Whatsapp
page: /atendimento/canais/{id}
component: Modules/Whatsapp/Resources/js/Pages/Atendimento/Channels/Show.tsx
status: rascunho
owner: W
---

# RUNBOOK — `/atendimento/canais` e `/atendimento/canais/{id}`

As duas telas moram no módulo Whatsapp (`Modules/Whatsapp/Resources/js/Pages/Atendimento/Channels/`).
Backend: `Modules/Whatsapp/Http/Controllers/Admin/ChannelsController`. Permissão: `whatsapp.settings.manage`.
Contrato de cada tela: `Index.charter.md`/`Index.casos.md` e `Show.charter.md`/`Show.casos.md`, ao lado do `.tsx`.

## Abas do detalhe

| Aba | O que faz | Onde |
|---|---|---|
| Configuração | dados do canal, saúde da conexão, re-parear (Baileys) e a transcrição de áudio | `ConfigTab` + `_components/TranscricaoAudioCard.tsx` |
| Usuários | quem atende pelo canal; conceder e revogar | `_components/ChannelUsersTab.tsx` |
| Histórico | concessões e revogações | `audit` (deferred) |
| Menu do bot | menu de atendimento do canal (US-WA-327) | `_components/BotMenuTab.tsx` |

## Transcrição de áudio por canal (decisão [W] 2026-12-11)

- Liga e desliga em Configuração › "Transcrever áudios". Rota `PATCH /atendimento/canais/{id}/transcricao`
  (`atendimento.channels.transcricao`), corpo `{ ligado: bool }`.
- Nasce desligada. Quem liga aceita mandar o áudio do cliente ao provedor (Whisper) e pagar pelo uso.
- Quem decide é só o canal da conversa (`TranscribeAudioJob::canalTranscreve`). A trava por empresa de saúde
  (ADR 0476) deixou de valer para a transcrição: ela misturava módulos (a WR2 tem o Fisio para teste e treino).
- Cada áudio transcrito grava uma linha em `whatsapp_transcricao_usos` (empresa, canal, mensagem, segundos).
  O cartão mostra o uso do mês do canal (`transcricaoUso`, deferred). O preço é decisão do [W]; nada de R$ aqui.
- O limite diário por empresa (`whatsapp.audio.transcription.rate_limit_minutes_per_day`) continua valendo.

## Como conferir

1. Abrir `/atendimento/canais/{id}` como quem tem `whatsapp.settings.manage`.
2. Ligar "Transcrever áudios", mandar um áudio para o número do canal e abrir a conversa na Inbox:
   a transcrição aparece abaixo do player.
3. Voltar ao canal: o uso do mês soma 1 áudio.
4. Testes: `Modules/Whatsapp/Tests/Feature/TranscricaoPorCanalContratoTest.php` (lane `whatsapp-pest`, MySQL).
