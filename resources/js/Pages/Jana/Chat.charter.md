---
page: /ia/conversa
component: resources/js/Pages/Jana/Chat.tsx
related_visual_comparison: memory/requisitos/Jana/Chat-visual-comparison.md
related_prototype: prototipo-ui/cowork/Wagner/jana-merge.jsx
owner: wagner
status: live
last_validated: "2026-09-03"
parent_module: Jana
related_us: [US-COPI-001, US-COPI-005, US-COPI-148]
related_adrs: [110, 94, 107, 114, 180]
tier: A
charter_version: 4
---

# Page Charter — /ia/conversa

> **Status:** novo (P2 do `TELAS_REVIEW_QUEUE.md`). Charter criado ANTES do refator visual pra fixar escopo — evita virar Christmas tree de features. Este é o **único ponto de IA conversacional cliente-facing** do oimpresso (Brain B / Sonnet via gateway interno).

---

## Mission

Conversar com a Jana (IA assistente do oimpresso) pra **consultar dados** (vendas, OS, financeiro, estoque) e **pedir ações cross-módulo** (criar OS, registrar pagamento, listar inadimplentes) via linguagem natural — sem o usuário trocar de tela e sem aprender SQL/atalho de cada módulo.

---

## Goals — Features (faz)

- AppShellV2 + topnav inline com breadcrumb (Cockpit V2 canon)
- **Header sticky área "JANA"** com dot da área (hue 220 — SIDEBAR_GROUP_HUE.ia) + label "JANA" à esquerda + **tabs `Dashboard | Chat`** (navegação Inertia entre `/jana/dashboard` e `/jana`). Espelha `prototipo-ui/_cowork-export-2026-05-15/app.jsx` Header function (L247-336) _(removido em 2026-05-20, 1070e3759b7; âncora atual no `related_prototype`)_. Componente compartilhado `JanaAreaHeader` plugado em Chat.tsx + Dashboard.tsx. Tabs usam `<Link>` (Inertia router.get) com `data-active` baseado em URL atual. Sticky `top-0 z-10 backdrop-blur` mantém referência visual durante scroll thread. Charter §UX Anti-patterns respeitado: ícones lucide (LayoutDashboard + MessageSquare), nunca emoji.
- Layout 2-col: histórico de conversas (lista esquerda, ~280px) + thread ativa (centro, fluido). O histórico é um **card** (superfície, borda completa, raio 12, respiro de 10px até a thread) — não uma coluna colada por `border-right`: âncora `jana-merge.jsx` §`JmConversa` / `.jm-hist`
- **Card da conversa** (v4, âncora §`JmThreadItem`): título + hora da última mensagem na mesma linha, resumo de uma linha, rodapé com `última em <hora>` e o selo `fixada`. `preview` e `ultima_em` vêm do `ChatController::buildConversasListPayload` (UC-JCHAT-12) e são formatados **no cliente** — formatar no servidor herdaria o shift +3h do `format_date` legado ([ADR 0066](../../../../memory/decisions/0066-format-date-shift-3h-preservado-legacy-clientes.md)). Sem o dado, a linha **não é desenhada**: card sem resumo é a verdade, resumo fabricado não
- Sidebar "Conversas" com pills de filtro `rounded-full`: **Todas / Arquivadas** (2 abas, v3 — ver §Histórico). `Todas` = tudo que **não** está arquivado; `Arquivadas` = `status === 'arquivada'`, campo que o `ChatController::buildConversasListPayload` envia em `ConversaResumo.status`
- **Histórico recolhível**: painel de conversas colapsa pra rail de 40px (⌘⇧H / Ctrl+⇧H, ou o chevron no header), com dica visível `J K anda · ⌘⇧H recolhe` no rodapé do painel. Estado persistido em `localStorage['oimpresso.jana.hist']`. Recolhido, o rail mantém o rótulo vertical "Histórico" + contagem — nunca fica inalcançável
- **Sobreposição ≤1100px**: em tela estreita o histórico vira overlay sobre a thread (com scrim clicável), em vez de sumir. Escolher conversa fecha o overlay
- **Região viva `aria-live="polite"`** anuncia a troca de conversa (`Conversa: <título>`) — cobre tanto clique quanto J/K
- **Cabeçalho da thread** no vocabulário da âncora (`jana-merge.jsx` §`JmConversa`, `.jm-conv-h`): título 13px/600 + `só sua` em mono + pílula `arquivada` quando `conversa.status` for isso. Sem avatar circular, sem subtítulo de contato e sem ações de mensageiro (ligar / detalhes / ⋯) — v4 substitui o `ThreadHeader` de `@/Components/cockpit/Thread`, que trazia as três e cujo avatar circular violava o §UX Anti-pattern logo abaixo. `só sua` é constante porque **é** o modelo: `abort_unless($conversa->user_id === auth()->id(), 403)` em 4 pontos do `ChatController`
- **Chips de sugestão abaixo do composer** — `Quem deve mais?` · `Onde estou perdendo?` · `Quais ações hoje?`, copy e ícones literais de `data.suggestions` da âncora. Só com a conversa em andamento; no vazio quem aparece são os prompts grandes. Cada chip **envia de verdade** (`autoSend` do runtime já existente) — UC-JPAIN-16 por analogia
- Thread central com bubbles separadas por papel: `user` (direita, `bg-primary/5`) e `assistant` (esquerda, `bg-card`)
- Cada mensagem do assistente pode renderizar **blocos estruturados** alinhados com o output do Brain B:
  - `tool_use` — chip mostrando ferramenta acionada (ex: "Consultou /sells-list-json")
  - `data_table` — tabela inline read-only quando resposta traz lista (ex: "5 vendas atrasadas")
  - `action_card` — confirmação de ação executada (ex: "Pagamento R$ [redacted Tier 0] registrado em fatura #1234")
  - `markdown` — fallback texto quando resposta livre
- Composer fixo no bottom, multi-line, com `⌘+Enter` / `Ctrl+Enter` pra enviar. **Placeholder = copy literal da âncora** (`Pergunte algo à Jana sobre vendas, OS, financeiro…  ( / para focar )`) — e como ele anuncia o `/`, o binding é obrigatório, não opcional: rótulo que promete atalho inexistente é a LC-15
- Indicador "Jana está pensando..." (`animate-pulse` curto, sem skeleton infinito) durante stream
- Streaming token-a-token (resposta aparece progressiva, não em bloco)
- Atalhos teclado: `/` foca composer, **`J/K` navega entre CONVERSAS do histórico** (v3 — era "entre mensagens da thread"; ver §Histórico), **`⌘K`/`Ctrl+K` foca a busca do histórico (v4 — o rótulo `⌘K` existia desde 2026-05-15 SEM handler; rótulo que anuncia atalho inexistente é afordância falsa)**, `⌘⇧H` recolhe o histórico, `Esc` desfoca. J/K são letras cruas: inertes enquanto o foco está em `input`/`textarea`/`contentEditable`
- Persistência: thread atual + filtro lista em localStorage prefix `oimpresso.jana.*`
- Multi-tenant Tier 0: toda thread, mensagem e ação respeitam `business_id` global scope
- PII: composer mostra aviso sutil quando detecta padrão CPF/CNPJ/cartão antes de enviar

---

## Non-Goals — Features (NÃO faz)

> Anti-alucinação. Cada item vira Pest GUARD test (Non-Goal violado = CI quebra).

- ❌ Voice input (microfone/whisper) — backlog M2
- ❌ Anexar arquivos (PDF/imagem) — backlog M2, depende de Brain B vision policy
- ❌ Compartilhar thread externa (link público) — risco PII alto, backlog
- ❌ Editar mensagem enviada (canon = nova mensagem)
- ❌ Comparar respostas de múltiplos modelos lado-a-lado (não é playground)
- ❌ Configurar system prompt por usuário (system prompt é canon do business — superadmin-only)
- ❌ Executar SQL livre na conversa (toda ação passa por uma das tools declaradas em `ChatCopilotoAgent::toolsAtivas()`, ADR 0094). ⚠️ Até 2026-09-09 esta linha dizia *"por TaskProvider/tool registrado"* e **as duas metades eram falsas**: o `TaskProvider` da Fase 4 da [ADR 0039](../../../../memory/decisions/0039-ui-chat-cockpit-padrao.md) nunca foi construído (medido em 2026-09-09 contra `origin/main`: `viewerComponent` = 0 linhas em `app/ Modules/ resources/`, com `AppShellV2` = 334 arquivos nos mesmos paths como controle positivo), e *"tool registry"* também não existe no Jana — as tools do chat são lista fixa em `toolsAtivas()`, e o `ToolRegistry` que existe é o da Forja, que o Jana não consome (medição própria do `ChatAntiHooksAcaoTest`, docblock (b))
- ❌ Mostrar custo $ por mensagem ao usuário final (custo vai pra `/governance` — Wagner-only)
- ❌ Histórico cross-business (cada business vê só suas threads, ADR 0093)
- ❌ Auto-execução destrutiva sem confirmação (delete/cancel exige `confirm_required` no tool result)
- ❌ **Atalho de navegação global no painel de conversas** (v4). O painel lista conversas — só isso. `Tarefas` · `Despachos` · `Personalizar` viviam ali e saíram: são da `SidebarChat` de [UI-0008](../../../../memory/requisitos/_DesignSystem/adr/ui/0008-cockpit-layout-mae-do-erp.md), que a [UI-0011](../../../../memory/requisitos/_DesignSystem/adr/ui/0011-sidebar-single-pane-cascata-user-menu.md) removeu — no protótipo eles seguem em `sidebar.jsx`, nunca em `JmConversa`. Dois eram `<div>` sem handler; `Tarefas` contraria a decisão [W] de 2026-05-22 (*"Tarefas REMOVIDO, módulo ainda não definido"*, `Sidebar.tsx`) e `Personalizar` já tem lugar canônico em `SUPERADMIN_LABELS`
- ❌ **Rótulo de atalho sem handler** (v4). `kbd` na tela promete tecla que funciona; o `⌘K` decorativo foi o caso vivo — corrigido implementando, não apagando o rótulo

---

## UX Targets

- p95 first-paint < 1000ms (sidebar + thread vazia OU última thread cached)
- Primeiro token Jana < 800ms após enviar (latência percebida)
- 0 erros JS console
- Cabe em monitor 1280px sem scroll horizontal (cliente ROTA LIVRE)
- Thread mantém scroll-bottom durante stream (auto-scroll, mas pausa se user rolou pra cima)
- Tipografia canon ADR 0110: bubble texto 14px, chip 12px, sidebar item 13px
- Cores semânticas Cockpit V2: emerald (ação ok), rose (erro/recusa), amber (warning PII), sky (info/tool_use)
- Composer expande verticalmente até 8 linhas, depois scroll interno (não empurra thread fora)
- Atalhos respondem < 100ms

---

## UX Anti-patterns

- ❌ Modal pra detalhe de mensagem (canon = expandir inline ou abrir Sheet lateral)
- ❌ Avatar circular emoji-style (canon = letra/glyph monocromático em quadrado `rounded-md`)
- ❌ Cor crua `bg-(blue|green|red)-N` em status de tool_use (canon = sky/emerald/rose semântico)
- ❌ Bubble com `rounded-2xl` ou maior (canon = `rounded-md` cards, não-WhatsApp)
- ❌ Indicador "digitando..." com 3 dots animados em loop infinito (canon = `animate-pulse` 1 chip "Jana está pensando...")
- ❌ Streaming via `dangerouslySetInnerHTML` no markdown (XSS — usar `react-markdown` com sanitizer)
- ❌ Thread infinite-scroll sem cursor estável (canon = paginação por cursor `before_message_id`)
- ❌ `sessionStorage` (canon = `localStorage` com prefix `oimpresso.jana.*`)
- ❌ Auto-enviar em colar texto longo (gatilho explícito via Enter/botão)

---

## Automation Hooks

- Endpoint `JanaController::index()` carrega lista threads do business + thread ativa (cursor)
- `POST /jana/threads/{id}/messages` envia mensagem → enfileira job `ProcessJanaMessage` → stream via SSE/Centrifugo
- `ProcessJanaMessage` chama `BrainBClient` (gateway Sonnet interno) com tool registry filtrado pelo business
- Tool execution roda em transação separada com `business_id` scope; resultado volta como bloco `tool_use` + `action_card`
- Multi-tenant: query usa `business_id` global scope nos models `JanaThread`, `JanaMessage`
- Audit: toda mensagem assistant + tool_use registrada em `jana_audit_log` (lifecycle ativo, retenção 90d)

---

## Automation Anti-hooks

> O que essa tela NUNCA dispara. Vira Pest GUARD.

- ❌ Não dispara emails ao abrir (read da thread é puro)
- ❌ Não dispara SMS
- ❌ Não escreve no banco no render inicial (só no POST de mensagem)
- ❌ Não chama Brain B no render (só após user submit)
- ❌ Não acessa thread de outro `business_id` (multi-tenant Tier 0)
- ❌ Não persiste credencial Brain B no client (token vive no backend)
- ❌ Não roda tool sem auth check do tool registry (cada tool declara permission required)
- ❌ Não loga PII em plain text (sanitizer obrigatório antes de `jana_audit_log`)

---

## Métricas vivas (Pest GUARD — a escrever em F1.5)

```php
// Modules/Jana/Tests/Charters/JanaChatCharterTest.php

it('renders under 1000ms p95 with empty thread')
it('streams first token under 800ms p95')
it('does not emit emails on render or send')
it('does not dispatch jobs on render (only on POST)')
it('does not call BrainB on render')
it('isolates threads by business_id')
it('returns 404 for cross-tenant thread access')
it('sanitizes PII before audit log')
it('requires confirm_required for destructive tool_use')
it('renders at 1280px without horizontal scroll')
it('uses localStorage prefix oimpresso.jana.* (never sessionStorage)')
it('debounces repeated submit keystrokes within 100ms')
it('pauses auto-scroll when user scrolls up mid-stream')
```

---

## Comparáveis canônicos (15 dimensões — `mwart-comparative` V4)

- **Linear Inbox** (densidade thread + atalhos J/K) — referência principal
- **Front conversation view** (3-col, message blocks tipados) — referência pra `data_table`/`action_card`
- **ChatGPT** — apenas pra streaming e composer behavior; **não** pra visual (bubble grande/avatar circular = anti-pattern aqui)
- **Excluir:** Notion AI sidebar (densidade incompatível Larissa), Intercom Resolution Bot (UI muito "marketing")

---

## Refs

- [DESIGN.md §16 Cockpit V2](../../../../DESIGN.md)
- [ADR 0110 Cockpit Pattern V2](../../../../memory/decisions/0110-cockpit-pattern-v2-canon-list-detail.md)
- [ADR 0094 Constituição V2](../../../../memory/decisions/0094-constituicao-v2-7-camadas-8-principios.md) — IA + audit
- [ADR 0107 Visual gate F1.5](../../../../memory/decisions/0107-emendation-0104-visual-comparison-gate-f3.md)
- [memory/reference/prototipo-ui/CLAUDE_DESIGN_BRIEFING.md §7 proibições](../../../../memory/reference/prototipo-ui/CLAUDE_DESIGN_BRIEFING.md)

---

## Histórico

| Data | Autor | Mudança |
|---|---|---|
| 2026-09-03 | [CL] Claude Code | charter_version → 4 (**Onda 3a** da paridade Jana × protótipo; âncora `prototipo-ui/cowork/Wagner/jana-merge.jsx` §`JmConversa`/`JmThreadItem`, provada **byte-idêntica** ao Cowork vivo por `DesignSync.get_file` nesta data — hash do arquivo inteiro, `truncated:false`). **(a) histórico vira CARD** (superfície + borda + raio 12 + gap 10), era coluna colada por `border-right`. **(b) card da conversa rico** — título + hora, resumo, rodapé `última em`/`fixada`; o dado **já chegava** desde 2026-08-17 (PR #5901) e o próprio UC-JCHAT-12 registrava que desenhá-lo seria "outro PR": este é o PR. **(c) copy `Chat` → `Conversas`** no rótulo do painel (âncora `.jm-hist-t`, 11px uppercase). **(d) aba ativa soft** (accent 12%) — era sólida, anti-padrão AP7 do PRE-MERGE-UI. **(e) os 3 atalhos globais e o botão "Filtros" sem handler saíram** (vira Non-Goal + GUARD UC-JCHAT-16). **(f) `⌘K` passa a funcionar** (UC-JCHAT-17). ⚠️ **NÃO trocamos o tablist por `<SubNav>`**, apesar do `ds/no-inline-tablist`: medido nesta data, o `SubNav` chama `usePage()` nas DUAS variantes e **quebra os 18 testes jsdom** que montam o `ConvSidePanel` sem provider Inertia (`usePage must be used within the Inertia component`), e a variante `segmented` é um controle iOS (`bg-muted` + ativa `bg-background`) que **não é** o chip `r99` soft da âncora — trocaria uma divergência por outra, contra [UI-0029](../../../../memory/requisitos/_DesignSystem/adr/ui/0029-prototipo-soberano-sobre-adr-ui.md). O lint segue **warning** absorvido pelo ratchet (`config/eslint-baseline.json`: 1, inalterado). |
| 2026-05-09 | [CC] (Cowork) + [W] | Charter criado em P2 do TELAS_REVIEW_QUEUE.md, antes de qualquer refator visual. Disparado pela auditoria dos 9 charters P0/P1 (sessão 2026-05-09). |
| 2026-08-07 | [CL] Claude Code | charter_version → 3 (fatia C da fusão Jana, pacote `JANA-FUSAO-2026-08-06`; fonte: `prototipo-ui/cowork/Wagner/jana-merge.jsx` §`JmConversa` no DesignSync). **(a) `page:` corrigido `/jana/chat` → `/ia/conversa`** — a URL mudou na onda 3 ([routes.php](../../../../Modules/Jana/Http/routes.php), route name `jana.chat.index` preservado) e o charter tinha ficado para trás. **(b) J/K passa a navegar CONVERSAS, não mensagens** — trocar de conversa é o que se faz o dia todo; rolar mensagem é ↑/↓ nativo. Revoga a redação v1/v2 do goal de atalhos. ⚠️ Nota honesta: J/K **nunca chegou a existir** pra mensagens — era goal não-implementado (zero handler de teclado no `.tsx` até aqui), então não há regressão, há goal reescrito antes de nascer. **(c) filtros 4 → 2 abas.** As 3 abas extras mostravam empty state "Em breve"; medido no backend, duas eram estruturalmente impossíveis, não "flag pendente": `Minhas` é TAUTOLÓGICA (`buildConversasListPayload` já faz `where('user_id', $userId)`) e `Compartilhadas` seria SEMPRE vazia (não existe compartilhamento — `abort_unless($conversa->user_id === auth()->id(), 403)` em 4 pontos do ChatController). `Arquivadas` ficou porque a coluna `status` já existia e o PATCH já a aceitava. Reabrir `Compartilhadas` = modelar participantes + afrouxar o 403 → PR próprio e decisão [W]. **(d) histórico recolhível (⌘⇧H) + dica visível + sobreposição ≤1100px + `aria-live`.** O `display:none` em ≤1023px do [cockpit.css](../../../css/cockpit.css) foi removido: ele deixava a lista inalcançável em tela estreita. |
| 2026-09-03 | [CL] Claude Code | charter_version → 4 (**onda 3b** da paridade × `jana-merge.jsx` §`JmConversa`; fonte: `Chat-visual-comparison.md` §"Rodada MEDIDA de 2026-09-03"). **(a) Cabeçalho da thread** passa a ser o da âncora (`.jm-conv-h`) em `_components/JanaConversaHeader.tsx`; o `ThreadHeader` compartilhado **não foi tocado**, só deixou de ser consumido. Errata de premissa, medida: ele NÃO era usado pelo Whatsapp — `@/Components/cockpit/Thread` tinha **um** importador no repo inteiro, este `.tsx`. **(b) Placeholder** vira a copy literal da âncora e o `/` que ela anuncia ganha binding real (`Esc` desfoca; inerte com foco em campo). **(c) 3 chips** abaixo do composer, com envio real pelo `autoSend` do runtime — zero endpoint novo. Escopo **layout-only** herdado ([W] 2026-05-15): `ConversaResumo` e `ChatController` intocados. UCs 15/16/17 em `Chat.casos.md`, 7 casos jsdom na lane `jana-conversas-gate`, mordida provada por 5 mutações. |
| 2026-05-18 | [CL] Claude Code + [W] | charter_version → 2. Goal novo: header sticky com tabs `Dashboard | Chat` espelhando `app.jsx` Header function (linhas 247-336 protótipo Cockpit). Componente compartilhado `JanaAreaHeader` em Chat.tsx + Dashboard.tsx. Gate F1.5: `memory/requisitos/Jana/Chat-header-tabs-visual-comparison.md`. Pareado com PR #1053 (Fase 1+2 sidebar reordenada: shortcut Chat→IA). |
