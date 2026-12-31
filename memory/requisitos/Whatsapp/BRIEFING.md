---
id: requisitos-whatsapp-briefing
module: Whatsapp
status: producao
updated_at: "2026-12-30"
distilled_at: "2026-09-06"
distilled_by: jana:distill-module-truth
---

# BRIEFING — Whatsapp (verdade destilada)

## Estado atual
Módulo de atendimento multicanal (inbox omnichannel) com WhatsApp como canal principal. Driver default `meta_cloud` (`Modules/Whatsapp/Config/config.php`); o whatsmeow (daemon WuzAPI/Go no CT 100, ADR 0204) substituiu o Baileys (descontinuado pela ADR 0202, 2026-05-27 — classe do driver e tabelas/colunas removidas; `forbidden_drivers` no config impede a volta e `Channel::TYPE_WHATSAPP_BAILEYS` segue na lista de tipos, lido por comandos de reconciliação/health, mas o `ChannelDriverFactory` lança `NotImplementedDriverException` — nenhum envio é possível) e é o driver dos canais `Suporte` e `Jana` (biz=1), medidos no incidente de 2026-09-02. Há também `ZapiDriver`. Estado operacional não é afirmado aqui — ver o incidente aberto em Gaps. Absorveu o antigo módulo Atendimento (fusão KL-E2 — `_TRIAGEM-IDENTIDADE-2026-06.md` §Estado de execução E2/E3, recibos #2750 e #3653).

## Capacidades
- Integração Meta Cloud (`MetaCloudDriver`); Embedded Signup v4 (Fase 2 da ADR 0202; em main desde 2026-05-27, PR #1768). O SPEC não tem story própria pra ele — quem carrega a âncora é US-WA-001 (Wizard 2 passos), `_parcial_` · verificado@dd3ed7c (2026-07-01), com nota de que a tela evoluiu pro Embedded Signup.
- Jana (IA conversacional) no inbox.
- Persistência de mensagens (`Services/Webhook/MessagePersister`) e lembretes (`Services/Notes/LembreteHandler`).
- Testes de saturação da Wave 26 (`Wave26WhatsappSaturationTest` e irmãs — o D3 dessa suíte exige a menção "Wave 26" nesta porta), idempotência de webhook e isolamento Tier 0; rota admin sob `can:whatsapp.access`.
- Feedback do cliente em dois canais: `canal=whatsapp` (capturado no inbox) e `canal=web_form` (link público assinado, `php artisan feedback:link {biz}`, validade de 30 dias; a rota não tem auth — o global scope é no-op sem auth — então o `business_id` vem do HMAC da URL, nunca do input). Decisão de 2026-07-17 (`RUNBOOK-feedback-publico.md`): o canal público grava em `clients_feedbacks`, sem tabela nova; a ADR 0334 classificou a atrofia do órgão sensor (US-INFRA-002) e a entidade dedicada saiu depois em `Modules/VozDoCliente` (`voz_sinais`, 2026-07-28).

- Assistente virtual no canal escolhido (US-WA-333, 2026-12-24, **desligado**: `WHATSAPP_ROBO_ENABLED`): responde pelo módulo do ramo, chama uma pessoa no que não sabe, obedece PARAR e respeita a trava de envio e o limite de IA. Passo a passo em `memory/requisitos/ComunicacaoVisual/RUNBOOK-robo.md`.

- Conversa ligada ao cliente pelo telefone (US-WA-332, 2026-12-21): mensagem nova e abertura da conversa casam DDD + 8 últimos dígitos com o contato da empresa (no WhatsMeow a conversa vem pelo LID e o telefone fica em `phone_e164`), gravam o vínculo e o código do Delphi na memória do cliente, e o cabeçalho mostra o cliente ou "Vincular cliente". As conversas antigas ficam para `whatsapp:auto-link-contacts --pelo-telefone`, rodado à mão com o sim do [W] (estimativa no business 1: 39 de 418).

- Transcrição de áudio por canal de atendimento (US-WA-330, 2026-12-11): o canal liga e desliga em Configuração, nasce desligado e cada áudio transcrito grava uso (empresa, canal, segundos) para cobrança. Substitui a trava por empresa de saúde, que tirou a transcrição da WR2 por ela ter o Fisio para teste.

- Canal caído avisa a equipe (2026-12-30, ligado): canal `active` fora do ar além do limiar (10 min) grava um aviso no sino da equipe da plataforma, um por canal, por pessoa e por dia, e repete a cada dia enquanto durar, com o tempo real de queda (`whatsapp:channel-health-snapshot`). Antes o alerta só ia para `mcp_alertas_eventos`, que ninguém recebe, e disparava uma vez por queda. Chave `whatsapp.whatsmeow.health_alert_bell_enabled`, ligada no código (sem variável de ambiente). Motivo em `LICOES_CODE.md` LC-37.
- Segredo do webhook por canal (US-WA-338, 2026-12-31, **código pronto, troca não executada**): `whatsapp:whatsmeow-segredo-webhook` faz o daemon assinar cada entrega com a chave do canal, aceita a anterior por uma janela e só tira o `?wh=` da URL depois de ver uma entrega real assinada. Até o [W] mandar rodar, vale o `?wh=` de sempre. A cópia cifrada das sessões para fora do CT 100 também está pronta e não instalada (`runbooks/restore-auth-state.md`).
- Conexão única de tempo real no layout (2026-12-30, ligada): toda tela recebe em `tempo_real` o endereço e o token do Centrifugo, com o canal da própria pessoa e os canais de atendimento liberados para ela. O layout abre uma conexão por aba e repassa as publicações; a Caixa deixou de abrir a dela e escuta essa. Notificação gravada pelo Laravel avisa o sino da pessoa na hora, e mensagem nova atualiza a contagem de não lidas do menu em qualquer tela. O que grava direto na tabela fora deste módulo (por exemplo o aviso da conferência de estoque) não avisa na hora: o sino pega na conferência de um minuto. `centrifugoConfig` continua sendo enviado à Caixa, sem uso pela tela.

## Gaps
- Bot de atendimento com menu (opção → fila, pergunta de nome, depois humano): motor pronto atrás de `WHATSAPP_BOT_MENU_ENABLED` (US-WA-324, desligado); menu configurado na aba "Menu do bot" do canal (US-WA-327).
- Campanha por WhatsApp: motor de disparo real com anti-ban (intervalo aleatório, horário comercial, limite diário com aquecimento) e rechecagem de opt-in pronto atrás de `WHATSAPP_BROADCAST_DISPARO_ENABLED` (US-WA-322, desligado); botão "Salvar e disparar" e cancelar na Caixa Unificada (US-WA-323). Desde 2026-12-30 o botão "Envio em massa" do cabeçalho da Caixa só aparece com essa chave ligada.
- Régua de relacionamento (aniversário e recompra, só com opt-in de marketing, espaçada anti-ban): motor + cron diário prontos atrás de `WHATSAPP_REGUA_RELACIONAMENTO_ENABLED` (US-WA-326, desligado); texto e liga/desliga por empresa em "Templates + Bot Jana" (US-WA-328).
- Inbox omnichannel: Instagram e Messenger recebem (`/whatsapp/webhook/social/{canal}`) e respondem dentro de 24 horas quando o canal tem as chaves do Meta (US-WA-335); nenhum canal está configurado. E-mail vira conversa e responde no mesmo assunto quando a empresa liga a função `canal_email` e um serviço como o Mailgun encaminha a caixa (`/whatsapp/webhook/email/{canal}`, UC-CXU-94); nenhum canal está configurado. Mercado Livre não existe (Fase 3 da ADR 0135).
- Canais `Suporte` e `Jana` (biz=1) estavam sem inbound de julho a setembro/2026. O `Suporte` voltou a receber: 187 conversas entre 21/09 e 20/12 (sessão `2026-12-20-analise-suporte-whatsapp-clientes-delphi`); o canal `Jana` não foi reconferido. Histórico na sessão `2026-09-02-whatsapp-incident-canais-biz1-mudos-whatsmeow` §7.
- Aviso de venda do núcleo pela API: pronto atrás de `WHATSAPP_AVISO_AUTOMATICO_ENABLED` (US-WA-320); DANFE da NF-e autorizada por WhatsApp atrás de `WHATSAPP_AVISO_DANFE_ENABLED` (US-WA-321). Os dois desligados; ligar é decisão [W]. Anexos automáticos (boleto/NFe/Pix) nas conversas: o envio já tem dono — `NotificadorClienteWhatsapp` (US-WA-319) manda texto (anexos como link) pela API, pelo canal omnichannel da caixa, com LGPD e canal por evento. Os avisos de OS pronta e de instalação, que resolviam número por `whatsapp_business_phones` (0 linhas em produção, medido 2026-10-26) e nunca saíam, passam pelo notificador (US-WA-325); falta quem chame com boleto/Pix (régua do Financeiro). US-WA-038 · US-RB-044 v2.

## Última mudança
Última mudança de capacidade: navegação do Atendimento reorganizada — três abas (Conversas, Relatórios com Painel, Métricas e Satisfação, e Configurar com Canais, Filas, Modelos e Macros), cabeçalho de Conversas só com ações da tela e menu anterior com os mesmos nomes (UC-CXU-96 e UC-CXU-97, 2026-12-30). Antes: atendimento completo, com painel, prazo, distribuição, contrato, chamado e função ligada por empresa, tudo desligado ao publicar (US-WA-334 e US-WA-335, 2026-12-24). Antes: conversa ligada ao cliente pelo telefone, com o cliente no cabeçalho (US-WA-332, 2026-12-21). Antes: transcrição de áudio por canal, com uso para cobrança (US-WA-330, 2026-12-11). Antes: notificador reutilizável de aviso automático ao cliente por WhatsApp (US-WA-319, 2026-10-26). Antes: `dias_ativos_30d` nunca era calculado (PR #6293, 2026-08-26); depois só higiene cross-cutting (copy "Copiloto" #6344, fonte de design #6459, a11y #6465). Antes: trio charter/casos/teste da CaixaUnificada (#6190, 2026-08-24) e o canal público de feedback (#4413, 2026-07-17), que reusa dedup/relevância/status/dashboard.

## Proveniência (destilado de)

- audit `requisitos/Whatsapp/AUDIT-LOG.md` — AUDIT-LOG.md
- audit `requisitos/Whatsapp/AUDITORIA-MIDIA-OUTBOUND-2026-05-28.md` — AUDITORIA-MIDIA-OUTBOUND-2026-05-28.md
- audit `requisitos/Whatsapp/AUDITORIA-REALTIME-WEBHOOK-UI-2026-05-28.md` — AUDITORIA-REALTIME-WEBHOOK-UI-2026-05-28.md
- audit `requisitos/Whatsapp/AUDITORIA-WEBHOOK-SYNC-HANDLERS-2026-05-14.md` — AUDITORIA-WEBHOOK-SYNC-HANDLERS-2026-05-14.md
- audit `requisitos/Whatsapp/AUDITORIA-WHATSMEOW-DAEMON-2026-05-28.md` — AUDITORIA-WHATSMEOW-DAEMON-2026-05-28.md
- audit `requisitos/Whatsapp/CAPTERRA-FICHA.md` — CAPTERRA-FICHA.md
- audit `requisitos/Whatsapp/CAPTERRA-INVENTARIO.md` — CAPTERRA-INVENTARIO.md
- session `sessions/2026-09-02-whatsapp-incident-canais-biz1-mudos-whatsmeow.md` (2026-09-02) — 2026-09-02-whatsapp-incident-canais-biz1-mudos-whatsmeow.md
- handoff `handoffs/2026-08-13-0750-smoke-real-pages-no-modulo-dono-a-divida-paga.md` (2026-08-13) — 2026-08-13-0750-smoke-real-pages-no-modulo-dono-a-divida-paga.md
- handoff `handoffs/2026-08-07-1530-quarentena-era-sqlite-piloto-lane-whatsapp.md` (2026-08-07) — 2026-08-07-1530-quarentena-era-sqlite-piloto-lane-whatsapp.md
- session `sessions/2026-07-26-fronteira-modulo-e-obra-parada.md` (2026-07-26) — 2026-07-26-fronteira-modulo-e-obra-parada.md
