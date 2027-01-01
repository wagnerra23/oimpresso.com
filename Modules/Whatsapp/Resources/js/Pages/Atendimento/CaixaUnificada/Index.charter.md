---
id: resources-js-pages-atendimento-caixa-unificada-index-charter
page: /atendimento/caixa-unificada
component: Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/Index.tsx
related_visual_comparison: memory/requisitos/Whatsapp/CaixaUnificadaV4-visual-comparison.md
owner: wagner
status: live
last_validated: "2026-08-24"
cutover_at: "2026-05-15"
supersedes: resources/js/Pages/Atendimento/Inbox/Index.charter.md
parent_module: Whatsapp
parent_adr: memory/decisions/0135-omnichannel-inbox-arquitetura.md
related_prototype: "n/a (âncora retirada por [W] em 2026-12-30; a tela segue casos e testes. prototipo-ui/cowork/Wagner/inbox-page.jsx fica como referência histórica)"
related_us: [US-WA-012, US-WA-055, US-WA-066, US-WA-095, US-WA-335]
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
  - 0094-constituicao-v2-7-camadas-8-principios
  - 0104-processo-mwart-canonico-unico-caminho
  - 0107-emendation-0104-visual-comparison-gate-f3
  - 0110-cockpit-pattern-v2-canon-list-detail
  - 0114-prototipo-ui-cowork-loop-formalizado
  - 0135-omnichannel-inbox-arquitetura
related_charters: [resources/js/Pages/Atendimento/Inbox/Index.charter.md]
tier: A
charter_version: 28
permissao: whatsapp.access
states: [default, dark]  # gate L2 — sync com tests/Browser/visreg-states.json (hotspot: 15 fixes visuais jun-jul/2026, 2º maior re-trabalho do mês)
smoke: "2026-07-10 — render prod OK biz=1 (Chrome MCP, sessão WR2 Sistemas; https://oimpresso.com/atendimento/caixa-unificada: header 'Atendimento · 2 contas ativas · 2 filas · 475 abertas', lista 477 conversas reais, ChannelHealthBanner vivo 'WhatsApp — Jana está fora do ar + Reconectar canal' (US-WA-308), topnav Templates/Filas/Canais/Broadcast/Guia/+Nova conversa; 0 erro console pós-reload com tracking ativo)."
---

# Page Charter — `/atendimento/caixa-unificada` (V4)

> Caixa Unificada V4 — redesign Cowork omnichannel da Inbox (`/atendimento/inbox`).
> Coexiste com a tela legacy durante canary 7d. Cutover em PR seguinte após Wagner
> aprovar screenshot da tela rodando localhost.

---

## Decisões & reclamações da tela (memória viva — LER ANTES de perguntar)

> Registro append-only de tudo que o Wagner já **decidiu / aprovou / recusou** sobre
> ESTA tela. `charter-first` (Tier A) obriga ler o charter antes de editar o `.tsx` —
> então **nunca re-perguntar** o que já está aqui. Reclamação nova → vira linha aqui.
> Formato: `data · status · decisão`. Status: **LEI** (irrevogável) · **APLICADO** ·
> **EM ANDAMENTO** · **PENDENTE** · **RECUSADO**.

| Data | Status | Decisão |
|---|---|---|
| 2026-12-30 | **LEI** | **Esta tela não tem mais âncora de protótipo.** [W]: "acho que o protótipo ou perde a âncora ou tem que ser melhorado primeiro" → "Tirar a âncora". Exceção desta tela à UI-0029 (protótipo soberano na forma): a forma passa a ser regida, como o comportamento, por teste verde > `Index.casos.md` > este charter > SPEC. Motivo medido: o `inbox-page.jsx` já copiava a produção (comentário "PUXAR 2026-10-05") e não tinha nada do atendimento completo de dezembro (presença, chamado, contrato, Painel). O arquivo fica no repositório como referência histórica e **não precisa mais ser editado** quando a tela muda. Os dois contratos de tela (`governance/design/contracts/*caixa-unificada*.contract.json`) seguem valendo como trava da tela; o campo `fonte` deles aponta para o arquivo congelado. Mudança de forma daqui em diante: caso novo em `Index.casos.md` com teste, sem passar pelo protótipo. |
| 2026-12-30 | **APLICADO** | **Três abas no Atendimento: Conversas, Relatórios e Configurar (UC-CXU-97).** [W] aceitou a recomendação da comparação com sistemas maduros. Relatórios reúne Painel, Métricas e Satisfação; Configurar reúne Canais, Filas, Modelos da Jana, Modelos do WhatsApp e Macros. As Filas continuam sendo a gaveta desta tela, aberta pelo endereço `?filas=1`. A engrenagem do cabeçalho, criada horas antes, saiu: sobrou o ícone "Canais e contas" (gaveta só de leitura). Quem não administra deixa de ver a gaveta de Filas. |
| 2026-12-30 | **APLICADO** | **Cabeçalho só com ação desta tela; lugar é aba (UC-CXU-96).** [W], depois da avaliação da navegação: "Aplicar tudo". Saem do cabeçalho os links Painel, Templates (menu) e Canais, que repetiam abas do Atendimento com outro nome. O Painel vira aba. Filas e "Canais e contas" vão para a engrenagem "Configurar"; o Guia vira o "?". **Broadcast:** [W] "acho que não preciso isso, pode dar confusão" — o botão passa a se chamar "Envio em massa" e só aparece na empresa com o disparo ligado (`WHATSAPP_BROADCAST_DISPARO_ENABLED`); servidor, rascunhos e campanhas não mudam. Protótipo `inbox-page.jsx` corrigido no mesmo PR. Revoga, só para o cabeçalho, a linha de 2026-06-10 (Templates como menu Jana + HSM no topo). |
| 2026-12-24 | **APLICADO** | **Atendimento completo (US-WA-335).** Ao lado da conversa: atendimento em curso, chamado, contrato, acessos e histórico, no lugar dos botões que não faziam nada (Emitir cobrança, Enviar arte). No topo: avisos, presença e Painel. Na resposta: artigo aprovado e agendar. Função que a empresa não ligou não aparece. |
| 2026-12-10 | **APLICADO** | **Faixa "reconectar" some quando o canal volta, sem recarregar a página (UC-CXU-25).** Queixa [W]: _"depois que conectou não desapareceu a mensagem para reconectar da página fixa, só fechou a mensagem aberta"_. Duas causas: o `connect` "já pareado" mostrava "Canal reconectado!" sem recarregar `unhealthyChannels`, e o `status` só gravava `healthy` em canal que não estava `active`. |
| 2026-12-10 | **APLICADO** | **A coluna de conversas rola (UC-CXU-26).** Queixa [W]: _"cadê a barra de rolagem nos contatos"_. Medido em produção: 50 conversas = lista de 2878px numa coluna de 899px, cortada pelo grid sem barra. O protótipo (`inbox-page.css` `.om-list`: `flex:1; overflow-y:auto`) rola. |
| 2026-06-18 | **LEI** | **A Caixa é o OURO — não repintar.** Plano do design "Caixa Unificada → DS": _"nenhuma cor muda"_, _"extrair, não repintar"_. Mudança visual da Caixa exige prova `diff de computed-style = 0`. "Aplicar o design" = extrair o DS dela pras OUTRAS telas, NÃO mexer aqui. |
| 2026-06-18 | **LEI** | **O verde do WhatsApp fica.** Vira token de canal governado (`--ch-wa`) com o mesmo valor; nunca trocado por roxo. |
| 2026-06-18 | **APLICADO** | **Port `inbox-cur` (curadoria do protótipo) — escopo: TUDO; comentários por-mensagem em `localStorage` v1** (per-user, sem DB — mesmo anti-hook dos favoritos; DB compartilhado = US futura se a equipe precisar). Conteúdo dos troubleshooters/trilhas portado COMO ESTÁ (regra de negócio real). PR-1 "Guia" (troubleshooters + trilhas) = esta entrega. |
| 2026-06-18 | **PENDENTE** | **Saúde de canal Onda 2/3** (handoff `CHANNEL-HEALTH-BANNER`, validado vs main): composer pausa em canal `disconnected`/`banned` + thread mostra `● fora do ar`; drawer Canais conserta `HEALTH_LABELS` stale + botão Reconectar. Banner US-WA-308 já é live. |
| 2026-06-18 | **RECUSADO** | **`workspace-3` como padrão universal.** Só primitivo opcional pras telas mestre→corpo→aside (CRM, OS, atendimento). Forçar em cadastro/dashboard = anti-padrão (decisão [W], confirmada pelo design). |
| 2026-06-18 | **RECUSADO** | **Trocar Cowork por Figma como ponte.** Figma só vale pro design SYSTEM e só com designer humano (não há). Caminho: DS-como-contrato + gerar-na-stack. Ver `memory/sessions/2026-06-18-arte-ponte-design-producao.md`. |
| 2026-06-18 | **APLICADO** | **Reconectar canal via QR in-place** (port do design Cowork · `inbox-page.jsx` "Modal Reconectar"). O botão "Reconectar" do banner de saúde abre modal com o **QR REAL do backend** (reusa `atendimento.channels.connect`/`status`, gate `whatsapp.settings.manage` — NÃO a matriz fake do protótipo). Canal Meta Cloud = sem QR (token/webhook). **1º piloto da catraca Contrato de Tela** (contrato abaixo · gate ✅ passou). |
| 2026-09-23 | **APLICADO** | **Título "Atendimento" 14px → 22px** (`var(--fs-7)`, 600, tracking -0.015em — âncora `styles.css` `.os-page-h-l h1`). Decisão [W] D-PH-0923, playbook PageHeader/06. **Exceção explícita à LEI "não repintar" de 2026-06-18, só para o h1**: a mudança de computed style é deliberada (medida 14px→22px), não deriva. Aplicado em 2026-09-24. Não adota o `<PageHeader>` canon (padding/altura mudariam o header da tela de 3 colunas). |

---

## Contrato visual (catraca Contrato de Tela)

Contrato declarado em `governance/design/contracts/caixa-unificada.contract.json` — âncoras `data-contract` + copy literal + ordem, checados pelo gate `contrato-de-tela.yml` (advisory na adoção · doc `memory/requisitos/_DesignSystem/RUNBOOK-contrato-de-tela.md`). Seções cobertas: `reconnect-cta`, `reconnect-modal`, `reconnect-qr`, `reconnect-meta`, `reconnect-ok`. Ao tocar essas seções, manter as âncoras + a copy literal (senão o gate acusa).

Segundo contrato, desde 2026-10-06: `governance/design/contracts/atendimento-caixa-unificada.contract.json`, derivado do alvo `atendimento--caixa-unificada--index` (playbook atendimento, thread 05). Cobre a casca da tela, uma seção por seção do alvo: `atend-header`, `atend-lista-cabecalho`, `atend-busca`, `atend-saude`, `atend-lista`, `atend-thread-cabecalho`, `atend-mensagens`, `atend-composer`. As âncoras são só atributos `data-contract`, sem mudança de comportamento.

---

## Mission

Tela única que centraliza todas as conversas omnichannel do business num **3-col
visual Cowork** (chips canal em cima · lista esquerda · thread central · contexto
direita), com **paridade de capacidade** com a Inbox legacy (Centrifugo + polling
fallback 5s · ACL canal=fila · multi-tenant Tier 0) e **expansão visual** pra
suportar canais ainda em homologação (Meta Cloud, Z-API, Instagram DM, Messenger,
Email IMAP, Mercado Livre) com banner "em homologação" claro.

Substituirá `/atendimento/inbox` após canary aprovado. Durante coexistência,
**reusa endpoints backend** (`POST /atendimento/inbox/{id}/send`, `PATCH
/atendimento/inbox/{id}`, etc) — sem duplicar contrato HTTP.

---

## Goals — Features (faz)

### Layout e navegação
- **3-col limpa** (lista 320px · thread 1fr · contexto 300px) — responsivo
  para 1280px ROTA LIVRE.
- **Filtro de canal/conta no popover "Filtros" da lista** (direção [W] 2026-06-16):
  substituiu a faixa horizontal de chips acima da shell (comprimia a tela em 1280px).
  Grupo **Canal** (1 "Todos" + 7 TYPEs, count mono, "em breve" para inativos) e grupo
  **Conta** (quando o TYPE tem 2+ contas) viram seções do popover Filtros (Onda 2).
  Capacidade omnichannel e contrato `?channel=`/`?account_id=` intactos. Faixa
  `ChannelChipsRow` removida na Onda 1.
- **Dropdown de status** dentro do header da lista — 4 valores canônicos:
  Abertas / Pendentes / Aguardando / Resolvidas.
- **Busca inline** com Enter pra aplicar, Esc pra limpar.
- **Cabeçalho à direita** (2026-12-30, UC-CXU-96) — só ação desta tela: avisos e presença |
  "Envio em massa" (BroadcastSheet, só com o disparo ligado na empresa) | **?** Guia |
  ícone **"Canais e contas"** (ChannelsDrawer US-WA-304, só leitura) | **+ Nova conversa**.
  As **Filas** (QueuesSheet US-WA-301) abrem pela aba Configurar › Filas, endereço `?filas=1` (UC-CXU-97).
  (US-WA-307, 2026-06-10): dialog com conta ativa + telefone OU Contact CRM
  (ContactPickerModal US-WA-064) + mensagem inicial opcional. POST
  `atendimento.inbox.start_conversation` faz find-or-create (número que já
  conversou REABRE thread) e redireciona com a thread aberta; mensagem inicial
  reusa o pipeline send() completo (zero duplicação de driver).

### Banner "em homologação"
- Canais com `Channel.status != 'active'` viram preview-only no backend
  (`preview_only: true`).
- Thread mostra banner amarelo: "Email (IMAP) · em homologação. Conexão deste
  canal ainda não foi ativada. Esta conversa é uma prévia. **Ativar canal**"
  (link pra `/atendimento/canais`).
- Lista mostra chip "em breve" ao lado do nome do contato preview.
- Composer fica disabled em modo cliente — nota interna continua permitida.

### Real-time defense in depth (paridade com Inbox legacy)
- **Centrifugo WSS** subscribe em `omnichannel:business:{id}:channel:{canal}`.
- **Polling 5s SEMPRE** em paralelo (US-WA-066 — cliente real cancelou
  contrato por msg perdida).
- **preserveScroll + preserveState** em todos `router.reload` (anti-flash
  US-WA-068).
- **Pausa em aba inativa** (`document.visibilityState !== 'visible'`).

### Composer
- **Toggle Resp/Nota** inline (⌘⇧N) — replica `internalMode` do Cowork.
- **Templates** (US-WA-303, 2026-06-10): botão abre `TemplatePicker` legacy
  reusado, filtrado por provider do canal da thread (baileys/zapi/meta_cloud).
  Envia `kind=template` via `atendimento.inbox.send`. Payload deferred
  `availableTemplates` (só LOCAL/APPROVED, Tier 0).
- **Macros `/`** (US-WA-303): dropdown lazy via `atendimento.macros.list`
  (US-WA-048 backend reusado — NÃO cria tabela nova) + autocomplete inline
  digitando `/` no input (Enter aplica a 1ª; Esc dispensa). Apply via
  `atendimento.inbox.apply_macro` (MacroExecutor envia msg + aplica ações).
- **Variáveis `{{}}`** (US-WA-303): botão `{}` insere `{{nome}}`/`{{telefone}}`/
  `{{operador}}`; preview resolvido acima do input (verde=ok, vermelho=sem
  valor → literal); substituição no send (nota interna fica literal).
  TODO honesto: `{{empresa}}`/`{{os}}`/`{{saldo}}` esperam integrações
  Repair/Financeiro das sections 5-6 da sidebar.
- **Enviar/Anotar** verde-primary ou amarelo-nota.
- **Disabled** quando preview (modo cliente) ou contato bloqueado.

### Atalhos teclado (Wave 1 F1 paridade Inbox legacy — 2026-05-15)
- **J/K** — navega conversa anterior/próxima na lista esquerda
- **`/`** — foca o input de busca da lista (data-caixa-unif-search)
- **E** — resolve a conversa aberta (PATCH update_status `resolved`)
- **A** — marca a conversa como "aguardando humano" (PATCH update_status `awaiting_human`)
- **⌘⇧N** — toggle Resp/Nota no composer (já existente)
- Filtra `input/textarea/contentEditable` + ignora com ctrl/meta/alt (defense in depth)

### Tabs filtro (Wave 2 F1 paridade Inbox legacy — 2026-05-15)
> **Onda 2 (2026-06-16):** as 7 tabs passam a viver num **DropdownMenu "Status"** no header da lista (não mais fileira de pills) + um botão **"Filtros"** (popover flutuante) absorve os power-filters. Filtro segue 7-valor via `?tab=`; só a apresentação muda.
- **7 tabs canônicas** substituem dropdown 4-status anterior:
  - `all` (Todas — exceto archived)
  - `unread` (Não lidas — `unread_count > 0`)
  - `assigned` (Minhas — `assigned_user_id == auth user`)
  - `bot` (Bot — `bot_handling == true`)
  - `awaiting_human` (Aguardando — bot escalou pra humano)
  - `resolved` (Resolvidas)
  - `archived` (Arquivadas)
- Backend `CaixaUnificadaController` aceita `?tab=` (parâmetro principal) e mapeia legacy `?status=` pra `tab` automaticamente.
- Stats expandida com counters per-tab (assigned/bot/awaiting_human/archived) — exibe badge contagem na tab quando > 0.
- URL preservada via `replace: true` no router.get (não polui history).

### Filas persistidas + painel (US-WA-301 · ADR 0267, 2026-06-10)
- Tabela `whatsapp_queues` substitui `config('whatsapp.queues')` — seed lazy
  idempotente do config na 1ª visita por business; fallback config se DB vazio.
- A aba Configurar › Filas (`?filas=1`) abre **QueuesSheet** (CRUD in-place): label, hue (dot OKLCH),
  SLA em minutos, distribuição (persistida; roteamento é US futura),
  tags-gatilho (chips das tags do business). Fila default protegida de delete.
- Mutações via `atendimento.filas.*` (permission `whatsapp.settings.manage`);
  leitura nos props (`queues` shape compat + `queuesAdmin` deferred).
- Heurística tag→fila e `stats.queues_count` passam a ler o DB.

### Sidebar direita (8 sections)
1. **Fila** — heurística tag→fila + **override manual** (US-WA-305, 2026-06-10):
   Popover "mover" lista filas do business; PATCH `atendimento.inbox.move_queue`
   grava `queue_override` (vence heurística sem re-tagar); badge "manual" +
   opção "Voltar pra automática". Slug órfão de fila deletada cai no fallback.
2. **Atribuído** — assignee picker real (US-WA-302, 2026-06-10): Popover com
   operadores do business (grant ativo OU `whatsapp.access`/`whatsapp.send`),
   avatar iniciais + hue determinístico, "remover atribuição". PATCH
   `atendimento.inbox.assign` (Tier 0 — target user do MESMO business,
   cross-tenant = 422). Exige `whatsapp.assign`; sem ela o nome aparece e o
   seletor não. Tab "Minhas" (`assigned`) ganha utilidade real.
3. **Canal · Conta** — short label + handle mono.
4. **Tags** — chips coloridos quando há tags aplicadas.
5. **OS vinculada** — placeholder (TODO US-WA-XXX: linkar Repair).
6. **Saldo cliente** — a receber em aberto do cliente (Onda 3, US-WA-308):
   soma de `transactions` UPOS `due`/`partial` (status != draft, − pagamentos via
   subquery `transaction_payments`). Tier 0 escopado por `business_id`.
7. **Histórico** — pedidos + LTV (Onda 3, US-WA-308): count + `SUM(final_total)`
   de sells reais (status != draft) por `contact_id`. Tier 0. Eager,
   refresca no thread switch via `only:['customerContext']`.
8. **Último contato** — relativeTimeBR do `last_message_at`.
9. **Ações** — 3 botões (Emitir cobrança · Enviar arte · Ligar) — placeholders.

### IA na thread (PR-9, 2026-06-10 — do protótipo inbox-ai.jsx)
- **Validação pré-PR** (regra do brief): infra Jana EXISTE — laravel/ai SDK
  (ADR 0035) + pattern Agents (`BriefingAgent`/`ChatCopilotoAgent`) → IA REAL,
  não scaffold.
- **3 endpoints finos** (`InboxAiController` + `InboxAssistAgent`):
  `POST .../inbox/{id}/ai/summarize` (resumo 5 bullets) · `.../ai/ask`
  (pergunta sobre o transcript) · `.../ai/suggest-reply` (preenche o composer;
  humano SEMPRE revisa antes de enviar — nada vai pro cliente automático).
- **LGPD**: transcript passa pelo `PiiRedactor` da Jana ANTES do provider;
  notas internas entram marcadas e o Agent é instruído a nunca expô-las.
- **Custo**: `config('copiloto.dry_run')` (mesma chave da Jana) devolve fixture
  sem tocar LLM — dev/test nunca gastam token. Provider fora → 503 legível.
- UI: header "Resumir"/"Perguntar" (`InboxAiDialog`) + composer "✦ Sugerir".

### Polish V2 (PR-8, 2026-06-10 — do protótipo inbox-extras/out/cur)
1. **SLA pill** — `slaState()` client-side (75% = âmbar, estourado = vermelho)
   na lista e no header da thread; só conta quando o cliente falou por último.
2. **⌘K palette** — TODO honesto: palette GLOBAL já existe (PMG-002 no
   AppShellV2); estender com convs/contatos = US própria cross-módulo
   (não duplicar palette — MANUAL #5 anti-duplicação).
3. **Cheat-sheet `?`** — `InboxCheatSheet` com os atalhos REAIS (J/K///E/A/⌘⇧N/⌘K/?).
4. **Lightbox in-app** — imagem da bubble abre `MediaFullscreenModal` reusado
   (navegação entre todas as imagens da thread) em vez de `window.open`.
5. **Mobile tabs <lg** — `InboxMobileTabs` Conversas/Thread/Contexto; abrir
   conversa salta pra Thread; desktop 3-col intacto.
6. **Favoritos** — estrela na conversa (`useInboxFavs`, localStorage per-user,
   SEM DB — anti-hook preservado); favoritas ordenam no topo.
7. **Transcript imprimível** — `InboxTranscriptDialog` print-friendly com
   header Oimpresso; notas internas FORA por default (toggle consciente).
8. **Modo apresentação** — `InboxPresenterMode` overlay limpo (sem IDs
   internos nem notas), Esc fecha.

### Multi-tenant Tier 0 (ADR 0093 IRREVOGÁVEL)
- Todas queries via global scope `business_id` (Eloquent).
- ACL canal=fila (US-WA-069) — user sem `channel_user_access` ATIVO não vê
  convs do canal proibido. `?account_id=X` proibido → 403 fail-loud.
- Centrifugo channel segregado por `business_id`.

---

## Non-Goals — Features (NÃO faz nesta tela)

- ❌ **Configurar Channel** — `/atendimento/canais` continua.
- ❌ **Editar templates HSM** — `/whatsapp/templates`.
- ❌ **Wizard de conexão** — `/atendimento/canais/{id}` show + tabs.
- ❌ **Roteamento automático de filas** (round-robin/sticky/members) —
  `dist`/`members` são persistidos (ADR 0267) mas o roteamento é US futura.
- ~~❌ **Disparo em massa do broadcast** — fase 2 (ADR 0268)~~ — **destravado por [W] em
  2026-10-26** (US-WA-322/323): "Salvar e disparar" agenda o envio real, só com a flag
  `WHATSAPP_BROADCAST_DISPARO_ENABLED` ligada; desligada, o botão fica disabled e diz por quê.
  Segue Non-Goal: disparo de template HSM (só texto livre por enquanto) e retry por destinatário
  (reenvio automático em campanha é mensagem duplicada).
- ❌ **Mídia outbound/inbound** UI — preserva legacy `MediaPreviewCard`
  durante coexistência. PR seguinte unifica.

---

## UX Targets

- **First-paint:** p95 < 1500ms em Hostinger frio (Inertia::defer skip
  garante shell rendiriza enquanto closures async resolvem).
- **Switch entre conversas:** p95 < 300ms (paridade com Inbox legacy
  pós-D-14 — só thread+messages no `only:[]`).
- **Latência WSS:** p95 < 1s.
- **0 erros JS console** com config válida.
- **Cabe em 1280px** sem scroll horizontal (ROTA LIVRE monitor).
- **A lista de conversas rola dentro da própria coluna** (barra visível), em qualquer altura de janela; a página não cresce (UC-CXU-26).
- **Atalho ⌘⇧N** toggle modo nota funcional.

---

## UX Anti-patterns

- ❌ **Reload total** quando msg chega — `preserveScroll: true` +
  `preserveState: true` SEMPRE (US-WA-068).
- ❌ **Polling sem `visibilityState` check** — drena bateria.
- ❌ **Re-buscar `conversations` no thread switch** — só thread+messages
  no `only:[]` (lição perf D-14).
- ❌ **Recarga de fundo passar por cima da troca de conversa** — `router.reload`
  é assíncrono no Inertia 3 e, na mesma página, não é cancelado pelo `router.get`
  da troca; chegava depois e devolvia a tela à conversa anterior (medido em
  produção 2026-12-10: abriu em 1296ms, voltou em 1374ms). A troca cancela as
  recargas em voo e o polling/Centrifugo esperam ela terminar (UC-CXU-24).
- ❌ **Filtrar ou paginar pedindo só `conversations`+`stats`** — as props dos filtros ficam com o valor da
  abertura e o filtro seguinte apaga o anterior. Todo pedido de lista passa por `pedirLista`, que traz os
  filtros de volta e segura a recarga automática (UC-CXU-100, 101).
- ❌ **Eager `paginate()` no Controller** — `Inertia::defer()` em TODAS
  props caras (Tier 0 IRREVOGÁVEL ADR 2026-05-15).
- ❌ **Substituir `/atendimento/inbox`** antes de Wagner aprovar SCREENSHOT
  da tela rodando localhost — coexistência canary 7d primeiro.
- ❌ **Inventar Models/Services** que não existem (anti-pattern LICOES_F3
  T-AP-1 + T-AP-7) — placeholders TODO honestos.
- ❌ **Tom de "completude" em maturidade real WIP** — Filas/Broadcast/Painéis
  são placeholders; commit message + PR title refletem `scaffold` ou `WIP`
  (anti-pattern M-AP-2).

---

## Automation Hooks

- **Centrifugo subscribe** `omnichannel:business:{id}:channel:{canal}` no `useEffect`.
- **Polling 5s SEMPRE** com cleanup no unmount + pausa visibilityState.
- **Prop que consulta o banco vai em closure** (ou `Inertia::defer`): a recarga parcial só roda o que o `only` pede.
  A conversa do `?thread=` é marcada como lida só no pedido que traz `thread` ou `messages` (UC-CXU-99).
- **Send via** `route('atendimento.inbox.send', conversationId)` —
  reusa contrato legacy (US-WA-069 + ADR 0142 notas internas).
- **Resolve via** `route('atendimento.inbox.update_status')` —
  PATCH com `status: 'resolved'`.

---

## Automation Anti-hooks

- ❌ Não chama daemon Baileys direto no `Inertia::render` — backend reusa
  `InboxController::send` que orquestra.
- ❌ Não emite token Centrifugo no frontend — backend emite via
  `CentrifugoTokenIssuer::issue` em cada `Inertia::render`.
- ❌ Não persiste filtros em DB — tudo via query string + LS (per-user
  per-browser, sem leakage cross-tenant).

---

## Métricas vivas (Pest GUARD)

> **Contrato executável ao lado:** [`Index.casos.md`](Index.casos.md) — 16 UCs (`UC-CXU-01..16`)
> derivados DESTE charter e das US do SPEC, cada um citado pelo título de um teste abaixo
> (G-2 da [ADR 0264](../../../../../../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md)).
>
> **Onde esta suíte roda — leia antes de citar "verde".** É lane **sqlite** do CI
> (`.github/ci-sqlite-pest.list:110`). O `beforeEach` pula por desenho fora do sqlite
> (`era-sqlite`, quarentena Onda 2 SDD floor), então rodá-la no CT 100 em MySQL dá
> **16 skipped (0 assertions)** — ausência de medição, não verde (LC-13). Medido 2026-08-24:
> MySQL `16 skipped (0 assertions)` · sqlite `16 passed (129 assertions)`.
>
> ⚠️ **Dívida preexistente:** o id `R-WA-CAIXA-UNIF-013` está **duplicado** no arquivo de teste
> (linhas 401 e 977, títulos distintos). Os UCs desambiguam (`UC-CXU-13` × `UC-CXU-14`);
> renumerar o R-WA é conserto próprio, fora deste PR.

| UC | Test | Arquivo |
|---|---|---|
| UC-CXU-01 | `UC-CXU-01 · R-WA-CAIXA-UNIF-001 — happy path render com props básicas + queue derivada` | `Modules/Whatsapp/Tests/Feature/CaixaUnificadaControllerTest.php` |
| UC-CXU-02 | `UC-CXU-02 · R-WA-CAIXA-UNIF-002 — cross-tenant biz=99 invisível pra biz=1 (Tier 0)` | mesmo arquivo |
| UC-CXU-03 | `UC-CXU-03 · R-WA-CAIXA-UNIF-003 — user sem ACL no canal NÃO vê convs daquele canal` | mesmo arquivo |
| UC-CXU-04 | `UC-CXU-04 · R-WA-CAIXA-UNIF-004 — availableAssignees só lista operadores do business atual (Tier 0)` | mesmo arquivo |
| UC-CXU-05 | `UC-CXU-05 · R-WA-CAIXA-UNIF-005 — assign atribui/remove operador + bloqueia cross-tenant (Tier 0)` | mesmo arquivo |
| UC-CXU-06 | `UC-CXU-06 · R-WA-CAIXA-UNIF-006 — availableTemplates só ready (LOCAL/APPROVED) do business atual (Tier 0)` | mesmo arquivo |
| UC-CXU-07 | `UC-CXU-07 · R-WA-CAIXA-UNIF-007 — filas: seed lazy idempotente do config + payload lê DB + Tier 0` | mesmo arquivo |
| UC-CXU-08 | `UC-CXU-08 · R-WA-CAIXA-UNIF-008 — CRUD filas: store/update/destroy + default protegida + Tier 0` | mesmo arquivo |
| UC-CXU-09 | `UC-CXU-09 · R-WA-CAIXA-UNIF-009 — moveQueue: override vence heurística, null volta, slug inválido 422` | mesmo arquivo |
| UC-CXU-10 | `UC-CXU-10 · R-WA-CAIXA-UNIF-010 — startConversation: cria, reabre (não duplica) + guards canal/phone` | mesmo arquivo |
| UC-CXU-11 | `UC-CXU-11 · R-WA-CAIXA-UNIF-011 — broadcast pre-flight: opt-in LGPD + janela 24h + draft auditável` | mesmo arquivo |
| UC-CXU-12 | `UC-CXU-12 · R-WA-CAIXA-UNIF-012 — inbox AI: dry_run devolve fixture sem LLM + ACL canal fail-loud` | mesmo arquivo |
| UC-CXU-13 | `UC-CXU-13 · R-WA-CAIXA-UNIF-013 — canal whatsmeow ativo vira chip ativo com count real (PARTE 4)` | mesmo arquivo |
| UC-CXU-14 | `UC-CXU-14 · R-WA-CAIXA-UNIF-013 — customerContext agrega Saldo+Histórico do contact (Tier 0) + fallback sem contact` | mesmo arquivo |
| UC-CXU-15 | `UC-CXU-15 · R-WA-CAIXA-UNIF-014 — media_inbound_24h filtra pela relação messages (schema novo), não whatsapp_messages legacy` | mesmo arquivo |
| UC-CXU-16 | `UC-CXU-16 · R-WA-CAIXA-UNIF-015 — canal caído entra business-wide (sem grant) + saudável fora + Tier 0` | mesmo arquivo |

---

## Roadmap — O que falta (priorizado pelo Wagner)

### §1 Filas — UI de configuração (P1) — ✅ ENTREGUE 2026-06-10 (US-WA-301)
Tabela `whatsapp_queues` (ADR 0267) + QueuesSheet CRUD + seed lazy do config.
Roteamento automático (dist/members) fica dormente até US futura.

### §2 Broadcast cross-canal (P2) — 🟡 FASE 1 ENTREGUE 2026-06-10 (US-WA-306 · ADR 0268) · fase 2 em PR 2026-10-26 (US-WA-322/323)
Entregue: modelo `whatsapp_broadcasts` + opt-in LGPD (`contacts.whatsapp_opt_in_at`)
+ pre-flight real (total/opt-in/janela 24h/só-HSM) + rascunho auditável
(snapshot congelado server-side) + BroadcastSheet.
**Fase 2 (gate [W])**: extrair dispatch do send() pra Service + Job rate-limited
anti-ban + retry por destinatário + relatório de entrega. Botão "Disparar"
permanece disabled até lá (anti M-AP-2).

### §3 Assignee picker (P1) — ✅ ENTREGUE 2026-06-10 (US-WA-302)
Dropdown no contexto da sidebar pra atribuir conv a operador específico.
Reusa `assigned_user_id` nullable já existente em `conversations`.
Endpoint PATCH `atendimento.inbox.assign` + payload `availableAssignees`.

### §4 Mover conversa entre filas (P2) — ✅ ENTREGUE 2026-06-10 (US-WA-305)
Coluna `queue_override` em conversations + PATCH `atendimento.inbox.move_queue`
+ Popover na section Fila. Override vence heurística; null volta pra automática.

### §5 Painel "Canais e contas" drawer — ✅ ENTREGUE 2026-06-10 (US-WA-304)
`ChannelsDrawer` (Sheet) agrupado por type + contas com status/health + link
"Gerenciar" pra página completa. Zero backend novo (reusa `availableChannels`
+ `availableAccounts`).

### §6 Cutover Inbox legacy → Caixa Unificada V4 (P0 — pós-canary)
Após Wagner aprovar canary 7d:
1. Redirect `/atendimento/inbox` → `/atendimento/caixa-unificada` (301)
2. Sidebar topnav substituir entry
3. Charter Inbox vira `status: historical`
4. Remover `Pages/Atendimento/Inbox/` em PR seguinte (~1h)

---

## Histórico

| Data | Autor | Mudança |
|---|---|---|
| 2026-12-30 | Claude Code [C] (avaliação da navegação pedida por [W]) | **Cabeçalho enxuto e Painel como aba (UC-CXU-96).** Cabeçalho: saem Painel, Templates e Canais; entram a engrenagem "Configurar" (Filas, Canais e contas) e o "?" do Guia; "Broadcast" vira "Envio em massa" e some com o disparo desligado. Menu: Painel entra nas abas (`config/menu_novo.php`) e nos atalhos do menu anterior (`DataController`), que passa a usar os mesmos nomes (Conversas, Modelos da Jana, Modelos do WhatsApp, Satisfação). Teste: `tests/js/caixa-unificada-cabecalho-acoes.test.tsx`. |
| 2026-12-10 | Claude Code [C] (queixas [W] na Caixa, produção biz=1) | **Faixa de reconectar e rolagem da lista (UC-CXU-25, UC-CXU-26).** (1) `ReconnectModal` avisa a faixa e recarrega `unhealthyChannels` assim que a sessão fica ativa, venha do `connect` ("já pareado") ou do poll do `status`; a faixa tira o canal na hora e volta a mostrá-lo se ele cair de novo; o modal fica sempre na mesma posição da árvore. `ChannelsController::status` converge `channel_health` também para canal já `active`. (2) `aside` da lista ganha `h-full`: o wrapper do grid é `block`, então a coluna crescia com o conteúdo. Medido em produção (sonda de computed style, a mesma nos dois estados): sem a classe, lista 2878/2878px; com a classe aplicada no navegador, 803/2878px e barra de 10px. A medição pós-deploy fica para depois do merge. Charter v25. |
| 2026-12-10 | Claude Code [C] (queixa [W]: "fica carregando e atualiza por completo" ao trocar de contato) | **Troca de conversa não é mais desfeita pelo polling (UC-CXU-24).** Medido em produção (biz=1): a troca já era parcial (`only:[thread,messages,customerContext]`), mas a recarga automática de 5s (1,2–3,6s cada, quase sempre em voo) chegava depois e reaplicava a URL e a thread antigas. Guarda `_components/trocaDeConversa.ts` cancela as recargas assíncronas em voo ao trocar e segura polling/Centrifugo até a troca terminar; a conversa clicada fica destacada na hora. ⚠️ UX Target "switch p95 < 300ms" segue **não atingido**: a troca leva ~1,2–1,3s e o piso é da plataforma (qualquer requisição Inertia autenticada medida em ~1,0–1,1s, inclusive `/home` só com `marca`), não desta tela. |
| 2026-10-26 | Claude Code [C] (frente CRM/WhatsApp, [W] destravou a fase 2) | **Broadcast fase 2 — "Salvar e disparar" + cancelar** (US-WA-322 motor anti-ban · US-WA-323 botão/endpoints). Non-Goal do disparo em massa riscado com data; seguem Non-Goal o template HSM e o retry por destinatário. Botão ligado só com `WHATSAPP_BROADCAST_DISPARO_ENABLED` (padrão desligado). Novo `UC-CXU-19` no casos. Charter v24. |
| 2026-08-24 | Claude Code [C] (frente 4 — pendências de charter) | **Trio fechado: nasce o `Index.casos.md`.** A tela era a única do módulo com `.tsx` + charter e **sem** contrato executável. 16 UCs (`UC-CXU-01..16`) derivados DESTE charter (Goals · Non-Goals · Tier 0 · Anti-hooks) e das US do SPEC — **não** do `.tsx` (§5 2026-06-05, teste tautológico). Cada UC citado pelo TÍTULO de um teste (G-2 alcançável pelo manifesto, conforme recomenda o `casos:report`); os ids `R-WA-CAIXA-UNIF-*` foram **preservados** nos títulos, então nenhuma referência externa quebra. Medido: `casos:check` 110→109 violações, UCs declarados 703→719 (+16), **órfãos 12→12** (nenhum novo), metadata/STALE/G-7 = 0; os 3 modos do CI verdes. **Achado registrado:** rodar esta suíte no CT 100 em MySQL dá `16 skipped (0 assertions)` — a suíte é da lane **sqlite** (`ci-sqlite-pest.list:110`), onde dá `16 passed (129 assertions)`; a tabela abaixo trocou o `✅` atemporal por essa medição datada (LC-13 · LC-10). Charter v21. |
| 2026-06-19 | Claude Code [CL] (rebase de #2964 · direção [W] "qualquer conta pode ver") | **Banner de saúde business-wide.** `buildUnhealthyChannelsPayload` perde o filtro ACL-de-canal (assinatura cai pra `(int $businessId)`): o alerta "seu WhatsApp caiu" aparece pra QUALQUER conta com `whatsapp.access`, não só admin `view-all-phones` — o business pode não ter grants de canal e ninguém via o banner. Tier 0 preservado por `business_id`. Pest renomeado `R-WA-CAIXA-UNIF-014 (health) → 015` (business-wide; resolve a colisão com o `014 media_inbound_24h` pré-existente no main). A parte "probe detecta provision_pending" do #2964 original foi **descartada**: o main já cobre via ADR 0287 (`decideAction` com guard `healthBefore==healthy` + supressão por inbound recente) — superior. Charter v19. |
| 2026-06-18 | Claude Code [CL] (follow-up de #2963 · direção [W]) | **Banner de saúde movido pro topo da LISTA + layout via primitivos.** Após [W] apontar o screenshot do protótipo ("esse seria o lugar correto? mantenha íntegro"), o `ChannelHealthBanner` saiu do `Index.tsx` (full-width no topo da tela) e foi pro topo da **coluna de conversas** (renderizado por `ConversationListV4`, logo após a busca — fiel ao protótipo). Prop eager `unhealthyChannels` desce `Index → ConversationListV4 → banner`. **Também conserta o `main`:** o #2963 mergeou só o 1º commit (versão com `<div className="flex/grid">` cru) e o **layout-primitives ratchet (ADR 0253)** ficou vermelho no `main` — refeito 100% com `<Stack>`/`<Inline>` (centragem de ícone via idioma permitido `grid place-items-center`); `node scripts/layout-primitives-guard.mjs` verde. `R-WA-CAIXA-UNIF-014` (payload) intacto. Charter v18. |
| 2026-06-18 | Claude Code [CL] (handoff Cowork [CC]→[CL] · escolha [W]) | **Redesign visual do `ChannelHealthBanner` (Cowork).** O handoff `PROMPT_PARA_CODE_CHANNEL-HEALTH-BANNER` chegou com premissa stale ("a tela não avisa") — validei vs `main` (§10.4) e o banner US-WA-308 já estava live no topo (`Index.tsx:422`), e o agregado backend (`unhealthyChannels` + `last_health_check_at`) já existia (a "Onda 4" do prompt). [W] escolheu **trocar o visual** pelo design Cowork mantendo a arquitetura: tom graduado warn/err, dispensável, resumo multi-canal e CTA Reconectar. Adaptado aos estados REAIS do `whatsmeow:health-probe` — `disconnected`/`banned` (err) + `degraded` (warn); o prompt assumia um estado `down` que o backend **nunca emite** (seria dead-code). Único arquivo de produção: `_components/ChannelHealthBanner.tsx` (mesmo prop `channels: UnhealthyChannel[]` → `Index.tsx` intocado). Cor 100% semântica (tokens `warning`/`destructive`, R1 + ADR 0281). `R-WA-CAIXA-UNIF-014` (payload) intacto. Charter v17. |
| 2026-06-18 | Claude (incidente WhatsApp atendimento) | **US-WA-308/309 banner "canal caiu — religar".** Origem: canal 11 (biz=1) deslogou "logged out from another device" às 07:50 sem webhook `LoggedOut` (WuzAPI não assina) → `channel_health` ficou `healthy`, a Caixa não avisou, linha caída ~3h sem ninguém ver. Fix: (1) prop eager `unhealthyChannels` no `CaixaUnificadaController` (ACL + Tier 0) + `ChannelHealthBanner` no topo da Caixa (clique → `/atendimento/canais/{id}` re-parear, QR já existente); (2) comando `whatsmeow:health-probe` (cron 3min, Kernel) que sonda `/session/status` real e converge disconnected/banned/healthy — fecha a lacuna do reconciler Baileys-only. Charter v16. Pest R-WA-CAIXA-UNIF-014. Sem dev server no worktree → build/typecheck/visual-regression no CI + screenshot [W] na prod (Wagner re-pareia e valida o fluxo real). |
| 2026-06-16 | Claude Code [CL] (Caixa filtros 2-botões · Onda 2) | **Header da lista em 2 controles.** `ConversationListV4`: a fileira de 7 tabs + a fileira de power-filters (chips/selects) viram **Status** (DropdownMenu, 7-valor `?tab=`) + **Filtros** (botão funil `lucide Filter` + badge → Popover flutuante, não empurra a lista). Grupos do popover: Canal · Conta · Fila · Tags · Ordenar · Esperando há · Sem CRM · Janela 24h · Mídia 24h + "Limpar". **Atribuição omitida** — não há param backend (`CaixaUnificadaController` não filtra por assignee; só a tab "Minhas" + picker da sidebar) → não inventei grupo morto (anti M-AP-2). Contrato backend intacto (mesmos params na querystring; `buildQuery` agora carrega channel/account_id/queue → filtros persistem na navegação). Index.tsx passa accounts/channelTypeFilter/accountFilter/queues/queueFilter pra lista. Charter v15. **Verificado:** `tsc --noEmit` limpo nos 2 arquivos (só erros pré-existentes de `preserveScroll`) + `vite build:inertia` verde (4431 módulos, ConversationListV4 bundlou). Sem screenshot local (sem dev server no worktree) — visual-regression CI + revisão [W]. |
| 2026-06-16 | Claude Code [CL] (Caixa filtros 2-botões · Onda 1) | **Faixa de canais removida.** Direção [W] 2026-06-16: a faixa horizontal `ChannelChipsRow` acima da shell (comprimia 1280px) sai; Canal/Conta viram grupos do popover **Filtros** da lista (Onda 2). Onda 1: removida a faixa + `ChannelChipsRow.tsx` (dead-code, único consumidor era esta tela); `availableChannels`/`availableAccounts` (props), URL-sync `?channel=`/`?account_id=` e os demais consumidores (Thread/Sidebar/Drawers/Nova-conversa) **intactos**. Charter v14. PR off origin/main; CI verifica build/typecheck (worktree sem node_modules). Onda 2 adiciona os grupos no popover Filtros + Status em DropdownMenu. |
| 2026-06-16 | Claude Code (brief [CC] PARTE 4) | **Fix chips de canal — WhatsApp LIVE sumia.** `buildAvailableChannelsPayload` listava o WhatsApp como `whatsapp_baileys` (provider deletado, ADR 0202); o Channel ativo real é `whatsapp_whatsmeow` (WuzAPI/whatsmeow, ADR 0204), então `$activeTypesCount[id]` nunca casava → TODOS os chips caíam em 'em_breve' e o canal vivo (de onde as conversas chegam) ficava escondido. Row trocada pra `whatsapp_whatsmeow` (label/short "WhatsApp", hue 145 verde, glyph W); `?channel=whatsapp_whatsmeow` filtra via whereHas channel.type. Helper Pest e R-WA-CAIXA-UNIF-001 seedavam o type morto (mascaravam o bug) → migrados pro LIVE; novo R-WA-CAIXA-UNIF-013 (regressão: chip 'ativo' + count real + filtro). Tier 0 multi-tenant preservado. Completa a PARTE 4 que o item dark-mode abaixo deixou pra PR backend. Charter v12. PR próprio off origin/main. |
| 2026-06-16 | Claude Code (brief [CC] dark-mode) | **Fix MODO ESCURO + empty-state Customer 360.** Tokenização dark-aware das folhas que usavam cor clara crua (a tela foi portada antes da auditoria de escuro): bolha inbound `bg-white`→`bg-card`; nota interna, banner "em homologação", SLA-pill e chip de Tag → `warning-soft`/`warning-fg`/`warning` (flipam no `.dark`), corpo da nota `text-foreground` (contraste nos 2 temas); read-tick `text-blue-600`→`oklch` inline (passa R1). `CustomerMemoryBlock` colapsa o card vazio (sem Contact CRM **e** sem enriquecimento) numa linha — compartilhado com o Inbox legacy, sem prop nova (não regride). Repo ativa dark via `.dark` (não `[data-theme]`) → **zero token novo, zero override CSS**. Verificado por probe token-flip nos 2 temas. PARTE 4 (chips "em breve" — catálogo sem `whatsapp_whatsmeow`) fica em PR backend separado. Charter v11. |
| 2026-05-15 | Wagner + Opus 4.7 (Agente D wave fix) | Charter inicial. Implementação F3-F5 do RUNBOOK `cowork-prototype-replication` ADR 0114. Fonte canônica `prototipo-ui/cowork/Wagner/inbox-page.jsx` (802 LOC Cowork). Coexiste com `/atendimento/inbox` legacy durante canary 7d. Próximo gate: Wagner aprovar SCREENSHOT manual rodando localhost antes de canary começar. |
| 2026-06-10 | Claude (mandato [W] "aplicar todas") | **IA na thread** (PR-9/10): validação pré-PR confirmou infra Jana (laravel/ai + Agents) → IA REAL. `InboxAssistAgent` + `InboxAiController` (summarize/ask/suggest-reply) com PII redigida (PiiRedactor), dry_run gateando custo, 503 gracioso. UI: header Resumir/Perguntar + composer ✦ Sugerir (humano revisa). Charter v10. Pest R-WA-CAIXA-UNIF-012. |
| 2026-06-10 | Claude (mandato [W] "aplicar todas") | **Polish V2** (PR-8/10): SLA pill lista+thread (slaState 75%/estourado) · cheat-sheet `?` · lightbox MediaFullscreenModal reusado · mobile tabs <lg (InboxMobileTabs) · favoritos localStorage (useInboxFavs, sem DB) · transcript imprimível (notas fora por default) · modo apresentação (Esc). ⌘K = TODO honesto (palette global PMG-002 já existe; estender = US cross-módulo). 100% frontend — payloads cobertos por R-WA-CAIXA-UNIF-001/002. Charter v9. |
| 2026-06-10 | Claude (mandato [W] "aplicar todas") | **US-WA-306 Broadcast FASE 1** (PR-7/10, scaffold honesto previsto no brief): ADR 0268 + `whatsapp_broadcasts` + `contacts.whatsapp_opt_in_at` (LGPD) + `BroadcastController` pre-flight real (opt-in/janela 24h/só-HSM) + draft auditável + `BroadcastSheet`. Disparo em massa = fase 2 com gate [W] (botão disabled, anti M-AP-2). Charter v8. Pest R-WA-CAIXA-UNIF-011. |
| 2026-06-10 | Claude (mandato [W] "aplicar todas") | **US-WA-307 + Nova conversa** (PR-6/10): dialog conta ativa + telefone/Contact CRM + mensagem inicial opcional; `InboxController::startConversation` find-or-create Tier 0 (canal ativo do business + ACL US-WA-069; cross/inativo = 403/422) reusando pipeline send(). Charter v7. Pest R-WA-CAIXA-UNIF-010. |
| 2026-06-10 | Claude (mandato [W] "aplicar todas") | **US-WA-304 Drawer Canais e contas** (PR-5/10): topnav "Canais" deixa de navegar pra página e abre `ChannelsDrawer` (Sheet in-place agrupado por type, contas com status ativo/em-breve + health, link Gerenciar pra `/atendimento/canais`). ZERO backend novo — reusa payloads `availableChannels`/`availableAccounts` (cobertos por R-WA-CAIXA-UNIF-001/002). Charter v6. |
| 2026-06-10 | Claude (mandato [W] "aplicar todas") | **US-WA-305 Mover entre filas** (PR-4/10): coluna `queue_override` (migration idempotente, slug não-FK de propósito — fila deletada não quebra conversa) + `InboxController::moveQueue` (slug validado contra filas do business, 422 fail-loud) + Popover "mover" na section Fila com badge "manual" e volta pra automática. Charter v5. Pest R-WA-CAIXA-UNIF-009. |
| 2026-06-10 | Claude (mandato [W] "aplicar todas") | **US-WA-301 Filas DB + painel** (PR-3/10): tabela `whatsapp_queues` (ADR 0267, per-schema antes da migration) + seed lazy idempotente do config + QueuesSheet CRUD (label/hue/SLA/dist/tags-gatilho, default protegida) + heurística tag→fila lê DB com fallback config. Topnav "Filas" deixa de ser disabled. Charter v4. Pest R-WA-CAIXA-UNIF-007/008. |
| 2026-06-10 | Claude (mandato [W] "aplicar todas") | **US-WA-303 Composer completo** (PR-2/10): Templates via `TemplatePicker` legacy filtrado por provider do canal + payload `availableTemplates` (LOCAL/APPROVED) · Macros dropdown + autocomplete `/` inline reusando backend US-WA-048 (`macros.list` + `apply_macro`) · Variáveis `{{nome}}`/`{{telefone}}`/`{{operador}}` com botão `{}`, preview verde/vermelho e substituição no send. Charter v3. Pest R-WA-CAIXA-UNIF-006. |
| 2026-06-10 | Claude (mandato [W] "aplicar todas" — brief [CC] Caixa Unificada completa) | **US-WA-302 Assignee picker** (PR-1/10): section 2 da sidebar vira picker real (Popover operadores + avatar hue + remover atribuição). Backend: PATCH `atendimento.inbox.assign` (InboxController::assign, Tier 0 cross-tenant 422) + prop deferred `availableAssignees` + relação `Conversation::assignedUser`. Charter v2. Pest R-WA-CAIXA-UNIF-004/005. |
| 2026-05-15 | Wagner + Opus 4.7 | Adicionado `<CustomerMemoryBlock>` (US-WA-VOZ-001/002/003 — PR #919) no topo do `ContextSidebarV4`. Lazy fetch `GET /atendimento/customer/{ext}/profile`. Mostra identidade Contact CRM, stats agregados, top 3 reclamações 30d com severity, external_sources Firebird, flags VIP/frágil, LGPD. Mesmo componente usado pelo Inbox legacy (`ConversationSidebar.tsx`) — atendente vê Customer 360 em qualquer tela durante cutover. |
