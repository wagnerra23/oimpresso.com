---
id: requisitos-design-system-sidebar-v3-unificado-gap
tipo: gap-spec
tela: Shell / Sidebar (AppShellV2)
prototipo: TODO
prototipo_nota: "2026-09-06 [C]: o campo era `prototipo-ui/prototipos/sidebar-v3-unificado/visual-source.html` — apagado em 2026-06-23 (commit 9da73296d3, consolidação SSOT em prototipo-ui/cowork/). Não há sucessor no espelho: fonte viva é o DS em git (prototipo-ui/design-system). Âncora do lado protótipo fica TODO por desenho; o lado vivo é ancorado por grep real, arquivo a arquivo (AppShellV2 / Sidebar.tsx / shared.ts / cockpit.css)."
tela_viva:
  - resources/js/Layouts/AppShellV2.tsx
  - resources/js/Components/cockpit/Sidebar.tsx
  - resources/js/Components/cockpit/shared.ts
  - resources/css/cockpit.css
paridade_atual: 62%
gerado_em: 2026-06-23
gerado_por: agente de mapeamento read-only (Fase 1 — aplicar-prototipo)
caracter: FUNDAÇÃO / ZONA DE SERIALIZAÇÃO (NÃO paraleliza com telas)
governanca:
  - "FUNDAÇÃO: sidebar = DS compartilhado, shell de TODO o app. PR de fundação SEQUENCIAL, isolado, ANTES de qualquer batch de telas (incidente #2495)."
  - "ADR UI-0009 (sidebar light, segue data-theme) — CANON aceito 2026-05-04"
  - "ADR UI-0014 (sidebar light MANTIDA, dark-sempre rejeitado) — CANON aceito 2026-05-24, Wagner explícito 'gosto como está hoje, não gostaria de mudar'"
  - "ADR 0180 (sidebar v3 — 5 grupos + ghosts header + Cmd+K + Pinned) — CANON aceito 2026-05-21; ESTE protótipo É o artefato canônico referenciado (linha 338 da ADR)"
  - "ADR 0190 (primary roxo universal hue 295) — afeta cor do botão primary do PageHeader, NÃO o protótipo (que usa hue por grupo)"
---

# GAP-SPEC — Sidebar v3 unificado (protótipo Cowork) × Shell vivo

> **Read-only.** Nenhum código foi tocado. Este documento mapeia diferenças e
> registra governança. Aplicação é Fase 5 da skill `aplicar-prototipo`, em
> **sessão limpa, PR de fundação sequencial** (ver aviso de serialização).

## ⚠️ Aviso de serialização (Tier 0 de processo)

Este NÃO é um gap de tela. A sidebar é a camada **Shell** da Constituição UI v2
(ADR UI-0013) — muda o chrome de TODO o ERP. **Não paraleliza** com aplicação de
protótipos de tela. Tem que virar **um PR de fundação isolado, sequencial,
mergeado e validado ANTES** de qualquer batch de telas que dependa do shell
(incidente #2495). Tocar sidebar + telas no mesmo lote = colisão garantida.

## ⚠️ Conflito de canon DETECTADO (precisa decisão Wagner antes de aplicar tema)

O protótipo é **light** (`--bg-sb: oklch(0.985 0.003 250)`), coerente com **ADR
UI-0009 + UI-0014** (sidebar light, segue tema). MAS o código vivo tem uma
**contradição interna**:

- `cockpit.css` linhas 6-19 (`.cockpit{}`): declara `--sb-*` **light** "espelha
  protótipo Claude Design" — bate com o canon.
- `cockpit.css` linhas 286-309 (`.cockpit .sb`): **sobrescreve `--sb-*` pra DARK
  FIXO** `oklch(0.18 0.006 240)`, com comentário literal _"Reverte UI-0009 …
  Wagner: 'Menu Fundo Black como no cokpit'"_ (2026-05-05).

Resultado: a sidebar viva **renderiza dark fixo**, contradizendo UI-0009/UI-0014
(que são CANON aceitos, e UI-0014 é POSTERIOR — 2026-05-24 — ao override dark de
2026-05-05). Há `not_adopted`/drift na própria base.

→ **Aplicar o tema light do protótipo é tecnicamente "voltar pro canon", mas
exige Wagner desempatar explicitamente** (matriz governance UI-0013: Wagner é
único aprovador). NÃO aplicar tema sem essa decisão. `_pendente_` decisão.

---

## Tabela de gaps por PARTE

> ⚠️ **Errata datada 2026-09-08 — as linhas #6/#7/#11 falam de um protótipo que já não é a fonte.**
> Elas medem contra `prototipo-ui/prototipos/sidebar-v3-unificado/visual-source.html`, apagado em
> 2026-06-23 (ver `prototipo_nota` no frontmatter). A fonte de hoje é `prototipo-ui/cowork/Wagner/data.jsx`
> — e ele **não** "congelou nos 5 originais": tem os **mesmos 8 grupos do vivo, na mesma ordem**, mais
> um 9º (`PLATAFORMA`). O veredito "NÃO regredir 8→5" continua certo pelo motivo certo, mas a
> premissa "protótipo desatualizado" caducou. Medição e o que mudou: §"Paridade do MENU" no fim.

| # | PARTE | Protótipo | Código vivo | Mudou/Falta | POR QUÊ | Esforço | Risco |
|---|---|---|---|---|---|---|---|
| 1 | **Tema (light/dark)** | Sidebar **light** creme (`--bg-sb` 0.985) | **Dark fixo** override em `.cockpit .sb` (linhas 286-309) reverte UI-0009 | DIVERGE | Override dark de 2026-05-05 contradiz UI-0009 + UI-0014 (canon posteriores) | M | **Tier 0 governança** — conflito de canon, precisa Wagner desempatar |
| 2 | **Largura sidebar** | `--sb-w: 248px` | grid `260px` (cockpit.css `grid-template-columns`) | DIVERGE leve | 12px de diferença, cosmético | P | Visual baixo |
| 3 | **Logo/topo (CompanyPicker)** | avatar gradient + nome + chevron `▾` | `CompanyPicker` (avatar gradient + nome + ChevronDown) | PARIDADE ~alta | Já implementado, igual conceito | — | Nenhum |
| 4 | **Busca / Cmd+K na sidebar** | Caixa "Buscar tudo… ⌘K" **dentro** da `sb-top` | Cmd+K existe global (`CommandPalette`, atalho no AppShellV2) mas **NÃO há caixa de busca na sidebar** | FALTA (entry visual na sidebar) | Discoverability: protótipo coloca trigger visível no topo; vivo só tem atalho de teclado | P-M | Visual + a11y |
| 5 | **Seção FIXADOS / Pinned** | Grupo `★ Fixados` no topo do scroll (Financeiro·Receber, Vendas, Compras) com estrela | **NÃO existe** seção pinned na sidebar (favs vivos são por-página em kb/Financeiro/Atendimento, não no shell) | **FALTA** | ADR 0180 §4 prevê Pinned/Favoritos LocalStorage `oimpresso.cockpit.b<bizId>.pinned[]` (Fase 7, não entregue) | G | Visual + Tier 0 (LocalStorage scopado por business_id) |
| 6 | **Grupos de navegação** | 5 grupos + 3 shortcuts topo (IA/Atendimento/Equipe). Headers uppercase | `SIDEBAR_GROUPS` = **7 keys** (CADASTRO/COMERCIAL/FINANÇAS/FISCAL/PRODUÇÃO/ESTOQUE/RH/SISTEMA = na verdade 8) + `SidebarShortcuts` (IA/Forja/Atendimento) | DIVERGE (taxonomia) | Vivo evoluiu p/ 7-8 grupos (Wagner 2026-05-22 split CADASTRO/COMERCIAL/FISCAL); protótipo congelou nos 5 originais da ADR 0180 §2 | M | **Tier 0 governança** — protótipo está DESATUALIZADO vs direção Wagner 2026-05-22; NÃO regredir 8→5 |
| 7 | **Labels dos grupos** | TOPO/VENDER/OPERAR/FINANÇAS/PESSOAS/SISTEMA | CADASTRO/COMERCIAL/FINANÇAS/FISCAL/PRODUÇÃO/ESTOQUE/RH/SISTEMA | DIVERGE | idem #6 — vivo é mais recente | — | governança (vivo vence) |
| 8 | **Atalhos kbd (`G I`, `G V`…)** | Hint `G X` à direita de cada item, aparece on-hover/active | **NÃO renderizado** (atalho `G X X` é Fase 8 da ADR 0180, não entregue) | FALTA | ADR 0180 §4 + Fase 8 — overlay de sequência de teclas | M | Visual + a11y |
| 9 | **Ícones dos itens** | glyphs unicode (`✦ ☎ $ ⚙ ₿`…) | **Lucide React** (`Bot`, `MessageCircle`, `Wallet`, `Factory`…) via `MENU_ICON_MAP`/`GROUP_ICON_MAP` | DIVERGE (vivo melhor) | Vivo usa Lucide (canon, tree-shaken); protótipo usa glyph só pra mock standalone | — | Nenhum — **NÃO trocar Lucide por glyph** (regressão) |
| 10 | **Item ativo / hover** | `.active` bg `oklch(0.94 0.02 var(--gh))` + texto colorido por hue; hover bg neutro | `.sb-item.active` com `::before` rail + hue por grupo via `--gh` (SIDEBAR_GROUP_HUE); hover `--sb-hover` | PARIDADE conceitual | Ambos usam hue por grupo. Diferença é só light(proto) vs dark(vivo) — ligado ao gap #1 | P | depende de #1 |
| 11 | **Hue por grupo** | `--gh` por `data-group` (ia 220, vender 60, financas 145…) | `SIDEBAR_GROUP_HUE` (comercial 55, financas 145, fiscal 175…) — escala canon Wagner 2026-05-22, ≥25° entre grupos | DIVERGE (vivo mais elaborado) | Vivo tem escala cromática espaçada p/ 8 grupos; protótipo tem 5 hues antigos | — | governança (vivo vence) |
| 12 | **Colapso (rail/expanded)** | **Não tem** (protótipo é só expanded) | `sb--rail` 56px + `SidebarMenuRail` + alça `sb-collapse-handle` + atalho `⌘\` | **VIVO TEM A MAIS** | Wagner 2026-05-16 — feature além do protótipo | — | Nenhum — **preservar rail** (protótipo não cobre, não remover) |
| 13 | **Mobile / off-canvas** | **Não tem** | drawer `≤768px` + hambúrguer + backdrop (Wagner 2026-06-17) | **VIVO TEM A MAIS** | handoff Cowork posterior | — | Nenhum — preservar |
| 14 | **Rodapé / usuário** | avatar `WR` + nome + `⚙` + `▾` | `SidebarFooter` (avatar + nomeCurto + cargo + ChevronUp) → `SidebarUserMenu` cascata completa (perfil/status/aparência/vibes/superadmin/logout) | PARIDADE+ (vivo bem mais rico) | Vivo entrega user menu completo; protótipo só mostra a casca | — | Nenhum — preservar |
| 15 | **Densidade / tema tweaks** | n/a | `TweaksPanel` (vibe/densidade/accentHue) flutuante | VIVO TEM A MAIS | — | — | Nenhum |
| 16 | **PageHeader + ghosts ARIA** | Header da tela com `[+ Novo]` primary + ghosts `role=tablist` + overflow "Mais" + chip Exportar | NÃO está no shell da sidebar — é responsabilidade da tela (PageHeader canon ADR 0180/0182/0189) | FORA DE ESCOPO (sidebar) | Protótipo desenha a tela inteira p/ contexto; o gap de ghosts/header é por-tela, não da fundação sidebar | — | n/a — separar do PR de fundação |
| 17 | **Topbar / breadcrumb** | `page-topbar` com crumbs + `⌘K ? 🔔` | `topbar` existe mas `hideTopbar=true` default (Wagner 2026-05-17 removeu topbar global) | DIVERGE (vivo decidiu remover) | Wagner removeu topbar global; protótipo ainda desenha | — | governança (vivo vence — NÃO ressuscitar topbar) |

---

## Ordem sugerida (se Wagner aprovar aplicação)

Tudo num **único PR de fundação sequencial** (ou poucos PRs atômicos ≤300 LOC,
um por sub-gap), **isolado de telas**:

1. **DECISÃO Wagner primeiro (bloqueante):** gap #1 (tema). Sem isso, não mexer
   em `--sb-*`. Opções: (a) aplicar light do protótipo = voltar pro canon
   UI-0009/0014 e remover override dark 286-309; (b) manter dark fixo e abrir
   ADR `supersedes UI-0014` formalizando; (c) sidebar segue `data-theme` de
   verdade (remover override, deixar tokens dos dois temas funcionarem).
2. **#4 Caixa de busca/Cmd+K na sidebar** (P-M) — entry visual no topo, plugando
   no `CommandPalette` já existente. Ganho de discoverability barato.
3. **#5 Seção FIXADOS/Pinned** (G) — Fase 7 da ADR 0180. LocalStorage scopado
   `b<bizId>` (Tier 0). Maior esforço; pode ser PR próprio.
4. **#8 Hints de atalho kbd** (M) — Fase 8 da ADR 0180. Cosmético + a11y.
5. **#2 Largura 260→248** (P) — trivial, só se Wagner quiser paridade exata.

**NÃO fazer (seriam regressões):** #6/#7/#11/#17 — o código vivo está MAIS
recente que o protótipo (direção Wagner 2026-05-22 / 2026-05-17). #9/#12/#13/#14
— vivo tem features além do protótipo; preservar.

---

## Veredito

**Paridade ~62%.** O protótipo `sidebar-v3-unificado` foi o **artefato de origem
da ADR 0180** (2026-05-21) e o código vivo **já implementou o grosso** dele e
**evoluiu além** em várias frentes (rail, mobile, user menu, escala de 8 grupos,
Lucide). Em vários eixos o **código vivo é mais novo que o protótipo** — aplicar
o protótipo cegamente seria REGREDIR (grupos 8→5, Lucide→glyph, ressuscitar
topbar). 

Os gaps reais e legítimos são **3, todos internos à sidebar**:
1. **Tema** (#1) — bloqueado por conflito de canon, precisa Wagner desempatar.
2. **Caixa de busca/Cmd+K visível na sidebar** (#4) — falta genuína, barata.
3. **Seção FIXADOS/Pinned** (#5) — Fase 7 da própria ADR 0180, nunca entregue.
   (+ #8 hints de atalho, menor.)

**Recomendação:** NÃO tratar como "aplicar protótipo". Tratar como **3 itens de
backlog de fundação**, cada um PR sequencial isolado, com gap #1 **bloqueado em
decisão Wagner** (é mexer em canon UI-0009/0014). Caráter de serialização
mandatório — nada disso entra num lote de telas.

---

## Tabela de partes (derivada 2026-09-06 — veredito da prosa × código medido)

> Escrita por [C] em 2026-09-06. Regra: cada Ação cita o veredito da prosa (tabela de gaps · §Ordem sugerida · §Veredito) **e** o estado do código medido hoje com `arquivo:linha`. "**Decidir.**" só onde a prosa registra gap aberto; "Nada — <veredito>" onde a prosa fecha ("NÃO fazer", "preservar", paridade) ou onde o código/uma decisão posterior fechou. Em conflito prosa × decisão datada posterior, a decisão vence e a linha diz qual. Lado protótipo = `TODO` (expurgado — ver `prototipo_nota`). Consumida por `scripts/design/gerar-map.mjs` → `sidebar-v3-unificado.map.json`.

| Parte | Estado no vivo (medido 2026-09-06) | Ação |
|---|---|---|
| Tema (light/dark) | `resources/css/cockpit.css:187-204` bloco "Sidebar — DARK FIXO (Wagner 2026-05-05)": `.cockpit .sb { --sb-bg: oklch(0.21 0.025 295) … }`. | Nada — decisão [W] 2026-07-16 POSTERIOR à prosa: [ADR UI-0023](adr/ui/0023-sidebar-dark-fixo-preto-definitivo-supersede-0019.md) (dark fixo DEFINITIVO; supersede UI-0019/0009/0014). O "conflito de canon" acima foi desempatado — não reabrir. |
| Largura sidebar | `cockpit.css:26` `grid-template-columns: 260px 1fr 320px`. | **Decidir.** 260→248 (P) — §Ordem sugerida 5: "trivial, só se Wagner quiser paridade exata". |
| Logo/topo (CompanyPicker) | `resources/js/Components/cockpit/Sidebar.tsx:412` `CompanyPicker`; montado em `resources/js/Layouts/AppShellV2.tsx:570`. | Nada — paridade (#3). |
| Busca / Cmd+K na sidebar | `AppShellV2.tsx:89,731` `CommandPalette` global; `Sidebar.tsx`: 0 ocorrências de caixa de busca ("Buscar"/`search`). | **Decidir.** Entry visual "Buscar tudo… ⌘K" na `sb-top` plugando no `CommandPalette` existente — §Ordem sugerida 2 (P-M, sem valor). |
| Seção FIXADOS / Pinned | `Sidebar.tsx`: 0 ocorrências de `pinned`/`Fixados` no menu (o `.sb-pin-empty` de `cockpit.css:344` é da aba Chat, não do menu). | **Decidir.** Seção Pinned — §Ordem sugerida 3 (G · Fase 7 da ADR 0180 · LocalStorage scopado `b<bizId>` = Tier 0 multi-tenant). |
| Grupos de navegação | `Sidebar.tsx` `SIDEBAR_GROUPS` = **9 keys** desde 2026-09-08 (as 8 da direção [W] 2026-05-22 + `plataforma`) + `mais` (fallback). Mesma lista e mesma ordem do `GROUP_META`/`MENU` de `prototipo-ui/cowork/Wagner/data.jsx`. | Nada — fechado em 2026-09-08 ([W]: "no sidebar pode colocar a Forja na PLATAFORMA, como está no protótipo"). O "NÃO regredir 8→5" do #6 segue valendo; o que mudou é que o 9º grupo veio DO design, não contra ele. Ver §"Paridade do MENU". |
| Labels dos grupos | `Sidebar.tsx:175` (mesmo array). | Nada — NÃO fazer (#7, vivo vence). |
| Atalhos kbd (`G I`, `G V`…) | A prosa media "NÃO renderizado". Hoje: `Sidebar.tsx:490-501` `ItemEnd` renderiza `.sb-kbd` com o atalho; `:523-527` só pra atalho que o listener realmente liga (`atalhosUsaveis` — "não prometemos atalho que não funciona"); a sequência `G X` é ligada por `useSidebarShortcut` (`AppShellV2.tsx:355` → `resources/js/Components/cockpit/useSidebarShortcut.ts:178` `keydown`). | Nada — fechado no código depois da prosa (§Ordem 4 era "hints kbd (M)"): hint existe e só aparece pra atalho ligado. Quantos itens têm sequência `G X` ligada não foi medido aqui. |
| Ícones dos itens | `Sidebar.tsx:60` `MENU_ICON_MAP` · `:130` `GROUP_ICON_MAP` (Lucide). | Nada — preservar Lucide (#9 "NÃO trocar por glyph"). |
| Item ativo / hover | `cockpit.css:199` `--sb-hover`; `Sidebar.tsx:757-759` `--gh` por grupo. | Nada — paridade conceitual (#10); o eixo tema foi resolvido em #1. |
| Hue por grupo | `resources/js/Components/cockpit/shared.ts` `SIDEBAR_GROUP_HUE` (comercial 55 · financas 145 · fiscal 175 …). ⚠️ **Dois hues declarados não são os efetivos** — `estoque` e `fiscal` aparecem 2× no mesmo objeto e o alias legado vence: efetivo `estoque=350` (declarado 315) e `fiscal=145` (declarado 175). Medido 2026-09-08, comando em §"Paridade do MENU". | **Decidir.** Remover as 2 chaves duplicadas devolve ESTOQUE/FISCAL ao hue que o design declara — mas muda a cor de 2 grupos em toda tela e mexe na baseline visual: é PR próprio com aprovação de [W]. O resto do eixo segue "vivo vence" (#11). |
| Colapso (rail/expanded) | `Sidebar.tsx:927-931` `SidebarMenuRail`; `AppShellV2.tsx:590-594` `.sb-collapse-handle`; `cockpit.css:55` rail 56px. | Nada — preservar (#12: "protótipo não cobre, não remover"). |
| Mobile / off-canvas | `AppShellV2.tsx:357-366` `matchMedia('(max-width: 768px)')`; `:603-618` `.sb-mobile-toggle` + `.sb-mobile-backdrop`. | Nada — preservar (#13, [W] 2026-06-17). |
| Rodapé / usuário | `Sidebar.tsx:1429` `SidebarFooter` → `:1091` `SidebarUserMenu`. | Nada — preservar (#14, vivo bem mais rico). |
| Densidade / tema tweaks | `AppShellV2.tsx:104,734` `TweaksPanel`. | Nada — vivo tem a mais (#15). |
| PageHeader + ghosts ARIA | Não é do shell — dono: [`pageheader-canon-v3-gap.md`](pageheader-canon-v3-gap.md). | Nada — fora de escopo (#16 "separar do PR de fundação"). |
| Topbar / breadcrumb | `AppShellV2.tsx:144-149,245` `hideTopbar = true` default ([W] 2026-05-17); CSS em `cockpit.css:98`. | Nada — NÃO ressuscitar (#17, vivo decidiu remover). |

---

## Paridade do MENU — vivo × protótipo, medição de 2026-09-08

- **Pedido:** [W] em 2026-09-08 — *"no sidebar pode colocar a Forja na PLATAFORMA, como está no protótipo?. e fazer um relatório paridade com prototipo?"*.
- **Base:** `origin/main` em `0ff7ff328e`; repo **não** raso (`git rev-parse --is-shallow-repository` = `false`).
- **Fonte do lado design:** `prototipo-ui/cowork/Wagner/data.jsx` (`MENU` + `GROUP_META`) e `prototipo-ui/cowork/Wagner/sidebar.jsx` (o accordion). **Conferido contra o Cowork VIVO por ID**, não só contra o espelho: `DesignSync.get_file(projectId=019dcfd3-…, path=data.jsx)` devolveu `truncated: false` e o bloco `PLATAFORMA` **idêntico** ao do espelho — o espelho está em 2026-08-25 e, neste arquivo, não drifou.
- **Fonte do lado vivo:** `SIDEBAR_GROUPS` + `SidebarShortcuts` + `SidebarMenuRail` (`resources/js/Components/cockpit/Sidebar.tsx`), `SIDEBAR_GROUP_HUE` (`cockpit/shared.ts`) e o `group` que cada `DataController@modifyAdminMenu` declara.

> **Limite — leia antes de usar.** Isto mede a **estrutura do menu** (que grupos existem, em que ordem, o que cai em cada um, que atalhos ficam no topo, que hue cada grupo recebe). **Não** mede fidelidade de pixel: para isso é `design-diff.mjs --probe` nos dois renders, e ele **não rodou** — o lado vivo exige a app autenticada. Nenhuma linha daqui autoriza dizer "está igual ao design".

### Grupos — paridade total (9 de 9, mesma ordem)

Derivado, não escrito à mão — o comando está em `#pergunta-1` no fim desta seção.

| # | Design (`data.jsx`) | Vivo (`SIDEBAR_GROUPS`) | Veredito |
|---|---|---|---|
| 1-8 | CADASTRO · COMERCIAL · FINANÇAS · FISCAL · PRODUÇÃO · ESTOQUE · RH · SISTEMA | idênticos, mesma ordem | ✅ |
| 9 | **PLATAFORMA** (era "MAIS"; fechado por default; `hue: null`; ícone `folder`) | **criado em 2026-09-08** — último grupo nomeado, fechado por default, neutro, ícone `Folder` | ✅ (era o gap deste PR) |
| — | (não existe: o design é mock, sem fallback) | `mais` — fallback de `findGroupKey`, depois do PLATAFORMA, só aparece com item visível | ⚠️ **vivo tem a mais, e é de propósito** |

O `mais` **não** foi renomeado para PLATAFORMA, apesar de o design dizer que um "era" o outro: no vivo ele é o balde de quem não declara `group`, e renomeá-lo faria módulo novo não-mapeado nascer dentro de "Plataforma" por acidente — coisa que o design não diz em lugar nenhum.

### Atalhos de topo — paridade total (3 de 3), depois de duas correções

| Design | Vivo ANTES de 2026-09-08 | Vivo DEPOIS |
|---|---|---|
| IA · Visão geral · Atendimento | expandido: IA · Visão geral · **Forja** · Atendimento | IA · Visão geral · Atendimento ✅ |
| (idem — o design não tem modo rail) | rail: IA · Visão geral · **Equipe → `/team-mcp/team`** · Atendimento | IA · Visão geral · Atendimento ✅ |

O 3º botão **divergia entre os dois modos do próprio vivo**: o expandido apontava `/forja` ("Forja") desde a fusão de 2026-06-16, o rail continuou apontando `/team-mcp/team` ("Equipe") — o rail nunca acompanhou aquela mudança. Os dois saíram no mesmo PR.

### Itens do grupo PLATAFORMA — 1 de 4

| Design | Vivo | Veredito |
|---|---|---|
| **Forja** (`icon: bot`) | entry `Forja` → `/forja`, `group => 'plataforma'`, declarada em `Modules/Forja/Http/Controllers/DataController@modifyAdminMenu` | ✅ **fechado neste PR** |
| **Governança** (`icon: scale`, 4 ghosts) | entry existe e é rica (10 ghosts), mas declara `group => 'sistema'` | ❌ **grupo diferente** |
| **Tarefas** (`icon: inbox`) | a tela existe (`/team-mcp/tasks`, rota `team-mcp.tasks.index` viva), mas **não há entry de menu** — as únicas referências são ghosts do bloco morto do `DataController` da Forja | ❌ **alcançável só por URL / ⌘K** |
| **Equipe** (`icon: users`) | idem — `/team-mcp/team`, rota `team-mcp.team.index` viva, sem entry | ❌ **alcançável só por URL / ⌘K** |

Os três abertos **não** entraram: mover a Governança de grupo e criar duas entries novas muda onde as pessoas acham telas que já usam, e o pedido de [W] nomeou a Forja. São decisão dele, não conserto silencioso.

### Hue por grupo — 8 de 9, com dois efetivos ≠ declarados

Comando em `#pergunta-2` no fim desta seção. Saída em 2026-09-08: **`fiscal` design 175 · vivo 145** e **`estoque` design 315 · vivo 350** divergem; os outros 7 batem (`plataforma` bate como neutro dos dois lados).

A causa não é escolha de cor — é que `estoque` e `fiscal` estão **declarados duas vezes** no mesmo objeto literal, e o alias legado (que vem depois) sobrescreve o canon. O `vite:esbuild` avisa isso em toda build de teste (`Duplicate key "estoque" in object literal`). Pré-existente, **não** tocado aqui: corrigir muda a cor de dois grupos em toda tela do ERP e mexe na baseline visual — PR próprio, com aprovação visual de [W].

Uma terceira duplicata, `plataforma: 200` (alias v2 → sistema), **foi** removida: com `plataforma` virando key canon, ela deixaria de ser alias e passaria a pintar o grupo de ciano, contra o `hue: null` que o design declara. Isso foi consequência direta desta mudança, não faxina.

### Divergências que este relatório NÃO fechou

| # | O quê | Por que ficou | Custo de fechar |
|---|---|---|---|
| 1 | Governança em `sistema`, design diz `plataforma` | muda onde a equipe acha a tela hoje — decisão [W] | 1 linha no `DataController` do Governance |
| 2 | Tarefas e Equipe sem entry de menu | duas entries novas num grupo recém-criado; e há a pergunta anterior de se o hub Forja já as cobre | ~2 entries + decisão de dono |
| 3 | `estoque`/`fiscal` com hue efetivo ≠ declarado | muda cor de 2 grupos em todas as telas | 2 linhas + rebake de baseline visual |
| 4 | `App\Sidebar\SidebarGroup` (enum PHP) não tem `Plataforma`, e seu `fromLegacy('plataforma')` devolve `Sistema` | o enum é do contrato v2 (`items()`), que **nenhum** DataController usa hoje — a Forja publica pelo v1 (`modifyAdminMenu`), onde o `group` viaja como string e o frontend resolve | latente: só morde quando alguém migrar um módulo para o contrato v2 declarando este grupo |

### O que foi medido e como

- Comportamento do menu: `tests/js/sidebar-plataforma-forja.test.tsx` — 6 casos de **render** (grupo existe · Forja dentro dele · último grupo · nasce fechado · neutro com controle positivo · atalhos de topo iguais nos dois modos). Render, não leitura de constante: três camadas independentes decidem o que aparece (o `group` declarado, o `findGroupKey`, o `hasVisibleItem`), e assertar a constante passaria com qualquer uma delas quebrada.
- Gates locais verdes na medição: `layout-primitives-guard` · `components-tree-guard` · `cowork-ssot-guard` · `casos-coverage-guard` · `eslint-baseline` · `ds-guard`. `tsc --noEmit` acusa 2 erros neste arquivo, **os dois pré-existentes** e idênticos ao `origin/main` (`LEGACY_GROUP_MAP[item.group]` sob `noUncheckedIndexedAccess`; `tarefasCount` desestruturado e não lido).
- **Não** medido: render em produção. O smoke de tela é pós-deploy (R1).

### Comandos que reproduzem os dois números

`#pergunta-1` — *quais grupos o design declara, em que ordem?*

    node -e "const j=require('fs').readFileSync('prototipo-ui/cowork/Wagner/data.jsx','utf8'); console.log([...j.matchAll(/group: \"([A-ZÇÃÕÁÉÍÓÚ]+)\", items:/g)].map(m=>m[1]).join(' > '))"

`#pergunta-2` — *o hue efetivo de cada grupo bate com o que o design declara?* (salve como `.mjs` e rode com `node`; o `eval` é sobre dois literais de objeto simples, dentro do repo)

    import fs from 'node:fs';
    const ts = fs.readFileSync('resources/js/Components/cockpit/shared.ts', 'utf8');
    const corpo = ts.match(/SIDEBAR_GROUP_HUE:[^{]*\{([\s\S]*?)\n\};/)[1].replace(/\/\/[^\n]*/g, '');
    const hue = eval('({' + corpo + '})');            // chave posterior VENCE — é o efetivo
    const jsx = fs.readFileSync('prototipo-ui/cowork/Wagner/data.jsx', 'utf8');
    const meta = jsx.match(/const GROUP_META = \{([\s\S]*?)\n\};/)[1].replace(/\/\/[^\n]*/g, '');
    for (const m of Object.values(eval('({' + meta + '})'))) {
      const v = hue[m.key];
      const ok = m.hue === null ? v === undefined : m.hue === v;
      console.log(m.key.padEnd(11), String(m.hue).padEnd(6), String(v).padEnd(6), ok ? 'OK' : 'DIVERGE');
    }

O segundo é uma sonda de uma sessão, não uma porta viva — por isso vive aqui como texto e não como script no repo. Se este eixo voltar a importar, o certo é **estender** um medidor existente do design, nunca nascer um terceiro (lápide §5 2026-07-09).

## Forma do menu — medição de 2026-12-21, classificada (ADR 0385 D-1)

- **Pedido:** [W] em 2026-12-21 — *"classifique as divergências do menu lateral"*, depois da nova medição das 7 vistas do Fiscal ([#12900](https://github.com/wagnerra23/oimpresso.com/pull/12900)), onde o menu entrou pela primeira vez na sonda.
- **Como foi medido:** `design-diff.mjs --compare` com a sonda do [#12887](https://github.com/wagnerra23/oimpresso.com/pull/12887), 2560 x 951, claro e escuro. Produção: empresa 1, só leitura. Protótipo: `prototipo-ui/cowork/Wagner/` do `main` em `79ecc0fdec`. As mesmas divergências saíram nas 7 vistas e nos dois temas. Depois, cada uma foi conferida no DOM dos dois lados no **mesmo Chrome** (não no Chromium sem janela do lote), para separar diferença real de efeito do ambiente.
- **Histórico:** o repo local é raso (`--is-shallow-repository` = `true`, corte em 2026-12-18). A origem das linhas de CSS foi achada pela API do GitHub (`commits?path=` + busca binária no conteúdo de cada versão), não por `git log -S`.

| # | Divergência que a sonda deu | O que é, conferido no DOM | Categoria | Prova |
|---|---|---|---|---|
| 1 | `grupoHeader.icone.strokeWidth` 2 × 1.6 | o ícone do cabeçalho de grupo não recebe `strokeWidth` e fica no padrão 2 do Lucide, enquanto os ícones dos itens e atalhos recebem 1.6; no protótipo é 1.6 | **DERIVA** | `resources/js/Components/cockpit/Sidebar.tsx`, `GroupIcon` dentro do `sb-group-h` |
| 2 | `grupoHeader.height` 27.75 × 26 e `lineHeight` 15.75 × normal | o cabeçalho é `<button>`; em produção o reset do Tailwind faz o botão herdar a altura de linha 1.5 do corpo, no protótipo vale o `normal` do navegador. São 1,75 px a mais por cabeçalho | **DERIVA** | ninguém escolheu: vem do reset, não de regra do menu |
| 3 | `atalhoTopo.width` 217 × 243 | em produção os 3 atalhos ficam dentro de `.sb-shortcuts` com `padding: 8px`: começam em x=16 e têm 217 px; no protótipo começam em x=8 e têm 233 px | **DERIVA** | `resources/css/cockpit.css` `.cockpit .sb-shortcuts`, desde `f8f59421ba` (2026-05-05, sidebar minimalista); o protótipo não tem esse recuo e nenhuma ADR o pede |
| 4 | `itemGrupo.width` 225 × 243 | os itens de grupo ficam dentro de `.sb-group-body` com `padding: 2px 4px 6px`: começam em x=12 e têm 225 px; no protótipo começam em x=8 e têm 233 px | **DERIVA** | `resources/css/cockpit.css` `.cockpit .sb-group-body`, desde `7634b4bc61` (2026-05-05, grupos voltam em acordeão). [W] decidiu o acordeão, não o recuo |
| 5 | `atalhoTopo` "Visão geral**G D**" só no protótipo | os dois lados mostram a dica `G X` no passar do mouse, mas com mapas diferentes. Protótipo (fixo em `sidebar.jsx`): D Visão geral · C Clientes · P Produtos · R CRM · V Vendas · X Caixa · F Financeiro · E Movimentações. Produção (o `shortcut` de cada `DataController`, e só se o atalho funciona): P Fabricação · Y Oficina Auto · V Vestuário · F Financeiro · B Banco · O Assistência técnica · S Compras · H HRM · G Governança | **DERIVA** | dois mapas, nenhum registro que os concilie. Consertar é escolher as letras, e isso muda o teclado de quem já usa |
| 6 | `itemGrupo.n` 45–55 × 40, `grupoHeader.n` 12 × 11, `containerMenu.height` | parte é o protótipo de hoje: o grupo GESTÃO e a nova arrumação dos itens entraram no protótipo em [#12867](https://github.com/wagnerra23/oimpresso.com/pull/12867) (2026-12-21, [W]) e ainda não estão em produção | **DESIGN-ANDOU** | `prototipo-ui/cowork/Wagner/data.jsx` (GESTÃO, comentário "[W] 2026-12-21") |
| 7 | (mesma linha) Jurídico, Associação e os itens a mais da empresa 1 | o menu mostra o que o pacote e as permissões da empresa liberam | **DECIDIDA** | habilitar módulo é por pacote, nunca por código (`memory/proibicoes.md`, camadas 1 a 3); grupos de ADR 0468 (Jurídico) e ADR 0451 (Associações) |
| 8 | `atalhoTopo.sequencia` Jana**144** · Atendimento**784** × Jana**3** · Atendimento**6** | rótulos iguais e na mesma ordem; o número é o contador de cada lado | **DECIDIDA** | contador é dado, não forma |
| 9 | `borderColor` em atalho, item, cabeçalho e contêiner | a sonda lê a cor da borda de cima, que tem largura 0 nos dois lados. O único lado com borda é o esquerdo do item de grupo, 2 px **transparente** nos dois (`cockpit.css` `.sb-item.sb-sub` = `styles.css` `.sb-item.sb-sub`) | sem efeito na tela | conferido: nada a classificar |
| 10 | `containerMenu.width` 249 × 259 | efeito do ambiente: no Chromium sem janela do lote a barra de rolagem não ocupa espaço. No mesmo Chrome da produção, o protótipo também reserva 10 px e o menu tem 249 px nos dois lados | sem efeito na tela | `.sb-body` com `offsetWidth` 259 e `clientWidth` 249 nos dois lados |
| 11 | `minHeight` auto × 0 e `lineHeight` dos itens e atalhos | os dois têm altura fixa de 34 px com conteúdo centrado; nem a altura mínima nem a altura de linha mudam a caixa | sem efeito na tela | `height: 34px` nos dois lados |
| 12 | `fontFamily` com `-apple-system, "Segoe UI"` só em produção | produção segue o token do Design System: `prototipo-ui/design-system/colors_and_type.css` (camada `.cockpit`) e a linha 49 do `styles.css` do próprio protótipo declaram a lista longa. A curta vem da camada de compatibilidade v4→v5 do `styles.css` (2026-06-02, linha ~6452), feita para manter a IBM Plex no lugar da Hanken, não para tirar as duas fontes. Além disso, as duas nunca são usadas: `system-ui` vem antes e todo navegador atual o resolve | sem efeito na tela | a primeira versão desta tabela dizia DERIVA, porque eu tinha lido só o valor calculado do protótipo, sem ler de onde ele vinha. Corrigido no mesmo dia |
| 13 | `containerMenu.display` flex × block e `gap` 0 × normal | estrutura diferente para empilhar os grupos. Em bloco a margem entre grupos se junta, em flex não | **não medido** | o espaço entre grupos não foi conferido |

**O que se faz com cada uma** (ADR 0385 D-1, que segue `proposto`):

- DERIVA (1 a 5): conserta. As linhas 1 a 4 são CSS e uma prop, e mexem no shell de todas as telas, então as baselines visuais se movem junto. A linha 5 exige escolher as letras.
- DESIGN-ANDOU (6): seguir é decisão. O protótipo de hoje rearrumou o menu.
- DECIDIDA (7 e 8): mantém.
- Linhas 9 a 12: nada a fazer na tela.
- Linha 13: medir o espaço entre grupos antes de classificar.

**Achado à parte, fora da classificação:** em produção há letra repetida entre módulos: `G C` no Crm e no Financeiro, `G F` no Financeiro e na Forja (`Modules/*/Http/Controllers/DataController.php`). Não conferi qual vence no ouvinte do teclado.
