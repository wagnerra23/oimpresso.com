---
authority: generated
---

<!-- GERADO por scripts/governance/requisitos-status.mjs — NÃO editar à mão.
     Status é DERIVADO da cadeia US→CU→UC→teste. Editar aqui não muda nada:
     mude o SPEC/SDD/casos/teste e re-rode. (ADR 0256: derivado sobrevive.) -->

# Requisitos — Whatsapp · status derivado

> **Cadeia medida:** `US (SPEC) → CU (SDD §6) → UC (casos.md) → teste → veredito`.
> O veredito final (✅/❌) vem da **lane de CI**, nunca deste gerador — status aqui
> nunca afirma verde sem execução (G-7 · [ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md)).

## Placar da cadeia

| Elo | Quantidade |
|---|---:|
| US no SPEC | 88 |
| CU no SDD | 0 |
| Telas (.tsx) | 12 |
| Telas com `casos.md` | 12 |
| UC declarados | 135 |
| UC com teste que os cita | 135 |

## Onde a cadeia QUEBRA — esta é a fila de crescimento

| Lacuna | O que falta escrever |
|---|---|
| `US-WA-001` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Wizard 2 passos — Z-API hoje + Meta Cloud em paralelo |
| `US-WA-002` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Driver Interface + ZapiDriver + MetaCloudDriver + NullDriver |
| `US-WA-003` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Enviar mensagem template (Job assíncrono) |
| `US-WA-004` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Listener Repair: status `ready` dispara WhatsApp |
| `US-WA-010` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Receber webhook Meta + assinatura HMAC |
| `US-WA-011` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Processar mensagem recebida (Job) |
| `US-WA-012` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Inbox UI (Cockpit pattern) |
| `US-WA-013` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Templates UI (sync Meta Business Manager) |
| `US-WA-014` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Driver Health Check + fallback automático |
| `US-WA-020` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Listener DispatchToJanaBot |
| `US-WA-021` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Métricas conversation (custo, deflection, tempo resposta) |
| `US-WA-041` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Métricas conversation (custo/deflection/tempo) — acelerar US |
| `US-WA-042` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Mídia outbound — anexar imagem/PDF na conversa (UI upload) |
| `US-WA-043` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Mídia inbound — processar foto/PDF/audio recebido do cliente |
| `US-WA-045` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Botões interativos (HSM com CTAs) |
| `US-WA-047` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Tags / labels em conversa (classificar por dept/etapa) |
| `US-WA-048` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Quick replies / atalhos atendente (respostas pré-definidas) |
| `US-WA-049` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — A/B testing templates (variantes A/B com tracking deflection |
| `US-WA-051` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — FICHA v2 — Wagner-curate ux_heuristics + automation_targets |
| `US-WA-052` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — AUDIT-LOG.md shell + 1ª entrada audit 2026-05-10 |
| `US-WA-058` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Inbox omnichannel — envio outbound via Channel (shim Phone,  |
| `US-WA-059` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Inbox omnichannel — real-time via Centrifugo (novo schema) |
| `US-WA-067` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Limpar tela Configurações WhatsApp — apagar 7 blocos de driv |
| `US-WA-068` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Tab "Usuários do canal" dentro de Canais (ACL per-canal visí |
| `US-WA-069` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Validar canal=fila — Suporte não vê inbox do Financeiro |
| `US-WA-070` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Sidebar/rotas — Canais vira entrada principal de Atendimento |
| `US-WA-071` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Notas internas (private notes) MVP — toggle Reply/Note estil |
| `US-WA-072` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Mídia (imagens, áudio, docs) inbound + outbound + Whisper tr |
| `US-WA-073` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — ADR — Notas internas como sinal de treino pra Jana (design 4 |
| `US-WA-074` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Slash /lembrar — atendente grava fato sobre cliente em copil |
| `US-WA-075` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Slash /corrigir — marca mensagem do bot como errada (trainin |
| `US-WA-076` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Slash /lembrete — cria lembrete agendado pro atendente |
| `US-WA-077` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Slash /config bot=off — toggle Jana per-contact (override gl |
| `US-WA-045` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — b · UI dialog HSM botões interativos |
| `US-WA-055` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — UX polish round 2 + skill `wagner-request-refiner` |
| `US-WA-056` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Omnichannel Fase 0 — schema polimórfico (channels + conversa |
| `US-WA-063` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Tags classificadoras com seed defaults + catálogo per-busine |
| `US-WA-064` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Vincular Contact UltimatePOS a conversa + resolver @lid JID |
| `US-WA-066` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Polling fallback 5s SEMPRE + bloquear contato |
| `US-WA-091` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Remover legacy /whatsapp/conversations (URL deprecation) |
| `US-WA-093` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — LID resolution custom + backfill (workaround pré-Baileys 7.x |
| `US-WA-094` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Anti-cross-contact P0 (incident 2026-05-14) |
| `US-WA-095` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Caixa Unificada v4 redesign (em F1 PLAN) |
| `US-WA-301` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Filas DB + drawer config (label/hue/sla/dist/members/trigger |
| `US-WA-302` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Assignee picker no Contexto (select operators ativos) |
| `US-WA-303` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Slash macros inline + Templates picker inline no composer |
| `US-WA-304` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Drawer "Canais e contas" agrupado por type (vs link /canais) |
| `US-WA-305` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Mover conversa entre filas (override manual da heurística ta |
| `US-WA-307` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — + Nova conversa (ContactPickerModal + template inicial + nov |
| `US-WA-332` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Conversa ligada ao cliente pelo telefone (DDD + 8 últimos dí |
| `US-WA-334` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — O dia a dia do atendimento funciona no canal em uso |
| `US-WA-335` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Atendimento e suporte completos, com cada função ligada pela |

### Backlog — NÃO é lacuna

> US ainda não entregue (`todo`/`backlog`) **não deve** ganhar UC agora: caso sem código vira
> **UC órfão**, que o `casos-gate` G-2 pune e que bloqueia o merge de quem for implementar
> ([proibicoes §5](../../proibicoes.md) 2026-07-16 — UC não é canal de pedido). O contrato
> nasce **junto** com a implementação, não antes.

| US | status | Título |
|---|---|---|
| US-WA-002 | `desconhecido` | b · ZapiDriver (driver não-oficial Sprint 1) |
| US-WA-002 | `desconhecido` | d · ~~BaileysDriver custom~~ [DEPRECATED 2026-05-27] |
| US-WA-010 | `desconhecido` | b · Receber webhook Z-API |
| US-WA-022 | `desconhecido` | ~~UX simplificada onboarding Baileys~~ [DEPRECATED 2026-05-27] |
| US-WA-040 | `proposto` | Múltiplos números por business — driver + escopo de atendimento per-phone (Sprin |
| US-WA-044 | `desconhecido` | Permissions UI per-phone (multi-select atendentes em Settings/Edit) |
| US-WA-046 | `desconhecido` | List messages (cardápio: orçar / acompanhar OS / segunda via) |
| US-WA-050 | `desconhecido` | Voice transcription inbound (whisper.cpp local CT 100) |
| US-WA-053 | `desconhecido` | UX /whatsapp/conversations — composer no rodapé + sidebar colapsável + responsiv |
| US-WA-060 | `todo` | Sync daemon-node source do CT 100 pra Modules/Whatsapp/daemon-node/ |
| US-WA-061 | `todo` | Drift webhook legacy Z-API/Meta — observability + cutover plan |
| US-WA-078 | `todo` | Fix banDetector falso positivo loggedOut/forbidden vira 'session_expired' |
| US-WA-079 | `todo` | Fix daemon SIGTERM revoga session (sock.logout → sock.end) preserva pareamento e |
| US-WA-057 | `backlog` | Mover conversa pra outro número/canal (admin reclassifica) |
| US-WA-062 | `desconhecido` | Busca local na conversa (Ctrl+F dentro da thread) |
| US-WA-089 | `todo` | Re-parear channels Baileys Jana (id=8) + Suporte (id=10) após purge auth_state |
| US-WA-306 | `desconhecido` | Broadcast cross-canal real (janela 24h Meta + opt-in LGPD) |
| US-WA-311 | `backlog` | Triagem automática no inbox — score + prioridade P1-P4 pro operador (L1) |
| US-WA-315 | `desconhecido` | Fechar gaps #6 nonce / #9 failover / #10 circuit-breaker (channel-reliability wh |
| US-WA-316 | `desconhecido` | Customer 360 sidebar + inferência IA (ondas 2-5 voz-cliente) |
| US-WA-317 | `desconhecido` | VoC: ContactProfile acumulativo (Gap#3) + auto-tag IA + dashboard (Gap#4) |
| US-WA-318 | `desconhecido` | DNS de mídia WhatsApp não resolve → ~48k mídias pending desde ~12/jun |
| US-WA-322 | `desconhecido` | Campanha por WhatsApp — disparo real com salvaguardas anti-ban (ADR 0268 fase 2) |
| US-WA-323 | `desconhecido` | Campanha por WhatsApp — "Salvar e disparar" e cancelar na Caixa Unificada |
| US-WA-324 | `desconhecido` | Bot de atendimento com menu — opção leva à fila, coleta o nome, depois humano |
| US-WA-327 | `desconhecido` | Tela de configurar o menu do bot por canal |
| US-WA-319 | `desconhecido` | Notificador reutilizável de aviso automático ao cliente por WhatsApp (texto + an |
| US-WA-320 | `desconhecido` | Aviso de venda do núcleo enviado pela API do WhatsApp em vez de link (flag) |
| US-WA-321 | `desconhecido` | NF-e autorizada manda a DANFE ao cliente por WhatsApp (anexo por link assinado) |
| US-WA-325 | `desconhecido` | Avisos de OS pronta e de instalação saem pelo canal vivo (notificador) |
| US-WA-326 | `desconhecido` | Régua de relacionamento por WhatsApp — aniversário e recompra |
| US-WA-328 | `desconhecido` | Tela de configurar a régua de relacionamento da empresa |
| US-WA-329 | `desconhecido` | Instagram Direct, Messenger e e-mail na mesma Caixa Unificada |
| US-WA-330 | `desconhecido` | Transcrição de áudio por canal de atendimento, com uso para cobrança |
| US-WA-331 | `desconhecido` | Saída padrão do canal, marcada na criação e na edição |
| US-WA-333 | `desconhecido` | Assistente virtual no canal escolhido: quando fala, quando se cala e o que regis |

## UC por status

| UC | Tela | Status |
|---|---|---|
| UC-ACSAT-01 | Csat/Index | 🧪 aguarda veredito da lane |
| UC-ACSAT-02 | Csat/Index | 🧪 aguarda veredito da lane |
| UC-ACSAT-03 | Csat/Index | 🧪 aguarda veredito da lane |
| UC-AMET-01 | Metricas/Index | 🧪 aguarda veredito da lane |
| UC-AMET-02 | Metricas/Index | 🧪 aguarda veredito da lane |
| UC-AMET-03 | Metricas/Index | 🧪 aguarda veredito da lane |
| UC-CNL-01 | Channels/Index | 🧪 aguarda veredito da lane |
| UC-CNL-02 | Channels/Index | 🧪 aguarda veredito da lane |
| UC-CNL-03 | Channels/Index | 🧪 aguarda veredito da lane |
| UC-CNL-04 | Channels/Index | 🧪 aguarda veredito da lane |
| UC-CNL-05 | Channels/Index | 🧪 aguarda veredito da lane |
| UC-CNLD-01 | Channels/Show | 🧪 aguarda veredito da lane |
| UC-CNLD-02 | Channels/Show | 🧪 aguarda veredito da lane |
| UC-CNLD-03 | Channels/Show | 🧪 aguarda veredito da lane |
| UC-CNLD-04 | Channels/Show | 🧪 aguarda veredito da lane |
| UC-CNLD-05 | Channels/Show | 🧪 aguarda veredito da lane |
| UC-CNLD-06 | Channels/Show | 🧪 aguarda veredito da lane |
| UC-CNLD-07 | Channels/Show | 🧪 aguarda veredito da lane |
| UC-CNLD-08 | Channels/Show | 🧪 aguarda veredito da lane |
| UC-CXU-01 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-02 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-03 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-04 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-05 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-06 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-07 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-08 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-09 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-10 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-11 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-12 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-13 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-14 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-15 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-16 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-17 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-18 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-19 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-20 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-24 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-25 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-26 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-27 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-28 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-29 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-30 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-31 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-32 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-33 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-34 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-35 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-36 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-37 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-38 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-39 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-40 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-41 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-42 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-43 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-44 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-45 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-46 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-47 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-48 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-49 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-50 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-52 | Painel/Index | 🧪 aguarda veredito da lane |
| UC-CXU-53 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-54 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-55 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-56 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-57 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-58 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-59 | Painel/Index | 🧪 aguarda veredito da lane |
| UC-CXU-60 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-61 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-62 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-63 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-64 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-65 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-66 | Painel/Index | 🧪 aguarda veredito da lane |
| UC-CXU-67 | Painel/Index | 🧪 aguarda veredito da lane |
| UC-CXU-68 | Painel/Index | 🧪 aguarda veredito da lane |
| UC-CXU-69 | Painel/Index | 🧪 aguarda veredito da lane |
| UC-CXU-70 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-71 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-72 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-73 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-74 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-75 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-76 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-77 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-78 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-79 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-80 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-81 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-82 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-83 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-84 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-85 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-86 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-87 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-88 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-89 | Painel/Index | 🧪 aguarda veredito da lane |
| UC-CXU-90 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-91 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-92 | Painel/Index | 🧪 aguarda veredito da lane |
| UC-CXU-93 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-CXU-94 | CaixaUnificada/Index | 🧪 aguarda veredito da lane |
| UC-FBP-01 | FeedbackPublico | 🧪 aguarda veredito da lane |
| UC-FBP-02 | FeedbackPublico | 🧪 aguarda veredito da lane |
| UC-FBP-03 | FeedbackPublico | 🧪 aguarda veredito da lane |
| UC-FBP-04 | FeedbackPublico | 🧪 aguarda veredito da lane |
| UC-FBP-05 | FeedbackPublico | 🧪 aguarda veredito da lane |
| UC-JTPL-01 | JanaTemplates | 🧪 aguarda veredito da lane |
| UC-JTPL-02 | JanaTemplates | 🧪 aguarda veredito da lane |
| UC-JTPL-03 | JanaTemplates | 🧪 aguarda veredito da lane |
| UC-JTPL-04 | JanaTemplates | 🧪 aguarda veredito da lane |
| UC-MAC-01 | Macros/Index | 🧪 aguarda veredito da lane |
| UC-MAC-02 | Macros/Index | 🧪 aguarda veredito da lane |
| UC-MAC-03 | Macros/Index | 🧪 aguarda veredito da lane |
| UC-MAC-04 | Macros/Index | 🧪 aguarda veredito da lane |
| UC-MAC-05 | Macros/Index | 🧪 aguarda veredito da lane |
| UC-MAC-06 | Macros/Index | 🧪 aguarda veredito da lane |
| UC-MACV-01 | Macros/Variants | 🧪 aguarda veredito da lane |
| UC-MACV-02 | Macros/Variants | 🧪 aguarda veredito da lane |
| UC-MACV-03 | Macros/Variants | 🧪 aguarda veredito da lane |
| UC-MACV-04 | Macros/Variants | 🧪 aguarda veredito da lane |
| UC-WSET-01 | Settings | 🧪 aguarda veredito da lane |
| UC-WSET-02 | Settings | 🧪 aguarda veredito da lane |
| UC-WSET-03 | Settings | 🧪 aguarda veredito da lane |
| UC-WSET-04 | Settings | 🧪 aguarda veredito da lane |
| UC-WTPL-01 | Templates/Index | 🧪 aguarda veredito da lane |
| UC-WTPL-02 | Templates/Index | 🧪 aguarda veredito da lane |
| UC-WTPL-03 | Templates/Index | 🧪 aguarda veredito da lane |

---

**Como este arquivo cresce:** cada linha da tabela "onde a cadeia quebra" é o **próximo
requisito a escrever**. Fechou? Re-rode e ela some. Descobriu que NÃO se deve fazer?
Então não é lacuna — é **Non-Goal no charter** (só [W] preenche) ou entrada no **§5 de
`proibicoes.md`** se for padrão a nunca repetir. As duas saídas são legítimas; deixar
a lacuna aberta sem decisão é a única que não é.
