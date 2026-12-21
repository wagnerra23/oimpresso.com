---
id: requisitos-crm-cliente-index-visual-comparison
inertia_target: resources/js/Pages/Cliente/Index.tsx
date: 2026-05-15
---

# Visual Comparison — Cliente/Index (W1-B3)

## Blueprint Cowork
`prototipo-ui/cowork/Wagner/clientes-page.jsx`

## Approval status (ADR 0114)
- ✅ Pattern reuse aprovado via ADR 0149 (Index = canon do blueprint)
- ⏳ Screenshot Wagner pendente (Wave 1 batch sync após canary biz=1)

## Telas derivadas que herdam aprovação
- Cliente/Index (esta — canon)
- Cliente/Create, Cliente/Show, Cliente/Edit (mesma família visual)

## Telas com divergência declarada
- Cliente/Import (wizard upload)
- Cliente/Ledger (tabela financeira)
- Cliente/Map (split-pane)

## 15 dimensões mwart-comparative V4

| Dimensão | Cowork | Inertia | Status |
|---|---|---|---|
| 1. Hierarchy header | h1 22-24px font-semibold | ✅ aplicado | OK |
| 2. KPI cards | 4 cards rounded-xl border | ✅ aplicado | OK |
| 3. Filter pills | rounded-full canon | ✅ aplicado | OK |
| 4. Table density | px-4 py-3 | ✅ aplicado | OK |
| 5. Status badge | rounded-full border 11px | ✅ aplicado | OK |
| 6. Avatar | rounded-md monocromático | ✅ aplicado | OK |
| 7. Drawer 480px right | Sheet UI canon | ✅ aplicado | OK |
| 8. Cores semânticas | rose/sky/stone/emerald | ✅ aplicado | OK |
| 9. Tabular nums | tabular-nums em dinheiro/data | ✅ aplicado | OK |
| 10. Empty state | mensagem PT-BR centrada | ✅ aplicado | OK |
| 11. Loading state | spinner + label | ✅ aplicado | OK |
| 12. Pagination | controls + per_page select | ✅ aplicado | OK |
| 13. Search debounce | 300ms | ✅ aplicado | OK |
| 14. localStorage prefix | oimpresso.cliente.* | ✅ aplicado | OK |
| 15. PII mask | tax_number_masked server | ✅ aplicado | OK |

## Acessibilidade (a11y)
- ARIA labels em filter pills + sort buttons + nav
- aria-sort em SortableTh
- aria-current em pill ativa
- aria-label em search input + actions menu

## Performance targets
- p95 first-paint < 1200ms (com 50 customers)
- KPIs defer < 800ms
- Customers paginate defer < 1500ms

## Gate F1.5 (Wagner aprova screenshot)
- ⏳ Pendente — Wagner valida após canary biz=1 mostrar render correto em prod

## Medição 2026-10-14 (thread cliente/02) — `design-diff` nos dois lados

Mesma sonda (`node scripts/design/design-diff.mjs --probe`, sha256 `a4c1cbf6…8a861c27`) injetada em:
- **prod:** `https://oimpresso.com/cliente` (sessão logada, tema escuro, 1280×900);
- **protótipo:** `prototipo-ui/cowork/Wagner/oimpresso.com.html`, rota `clientes`, tema escuro, 1280×900, servido a partir da raiz do repo (o shell só acha o DS em `../../design-system/` assim — servindo a pasta do dono, 2 folhas voltam vazias e o `--compare` acusa `NÃO MEDI`).

| Item | prod | protótipo | veredito |
|---|---|---|---|
| Título `h1` | 22px · 700 | 22px · 600 | tamanho IGUAL; o "18px" de 2026-09-18 era a página errada (`_saida-02`) |
| Altura da linha | 55,56px | 58,69px (68–71px com 2ª linha de dado) | segue o conteúdo da célula |
| Colunas | foto · Cliente · Tipo · Documento · Cidade/UF · Frescor · Saldo · OS · Tags · ★ · ⋮ | Cliente (com foto) · Tipo · Documento · Cidade/UF · Frescor · Saldo · OS · Tags · **Última OS** · ★ · ⋮ | **DIVERGE** — coluna deslocada em 1 |

Com a coluna deslocada, o `--compare` pareia `col1` da prod (Cliente) com `col1` do protótipo (Tipo): os 12 `DIVERGE (bug)` por célula daquela rodada são, na maioria, efeito do deslocamento, não da célula.

**Decisão [W] 2026-10-14:** seguir o protótipo nas duas — foto dentro da célula Cliente e coluna "Última OS" (UC-CIDX-05). A re-medição depois do deploy fica registrada aqui.

### Re-medição pós-deploy do #9414 (2026-10-14, mesma sonda, prod × protótipo)

- **Colunas alinhadas:** `Cliente(+foto) · Tipo · Documento · Cidade/UF · Frescor · Saldo · OS · Tags · Última OS · ★ · ⋮` nos dois lados. Somem os `DIVERGE` de alinhamento das colunas 5 e 7, que eram efeito do deslocamento.
- **Última OS:** com `?sort=total_os&dir=desc`, 6 de 50 linhas têm OS > 0, e as 6 mostram o link (`/sells/{id}`, IBM Plex Mono 11.5px, peso 600); as 44 com OS = 0 mostram "—" (0 linhas com OS e sem link). Na ordenação padrão (recentes) nenhuma das 50 tem venda, e por isso a sonda, que lê só a 1ª linha, registra `col8 sem elemento clicável`. É efeito do dado, não defeito.
- **Altura da linha:** 55,56px, sem mudança.
- **O que segue divergindo** (10 `DIVERGE (bug)`, fora da decisão desta thread): Tipo, Documento e Cidade em mono no protótipo; pílulas/dot de Frescor e Tags; alinhamento das colunas ★ e ⋮ (center no protótipo). Candidatos a uma próxima thread.

## Medição 2026-12-01 — lista no tema claro (prod × protótipo)

Pedido de [M] (triagem de 11 itens). Mesma função de medição (`getComputedStyle` por papel) nos dois lados, 2560px,
tema claro: produção `https://oimpresso.com/cliente` (sessão logada, só leitura) × protótipo `clientes-page.jsx`
(rota `clientes` do `oimpresso.com.html`). Os itens "fundo das linhas mais escuro" e "fundo atrás da gaveta" eram
o protótipo no tema **escuro** (padrão dele) contra a produção no **claro**: no claro, linhas transparentes nos dois.

| Item | Produção (antes) | Protótipo | Corrigido para |
|---|---|---|---|
| Cantos da tabela | 0px | 8px | `rounded-lg` (8px) |
| Filtro inativo | borda transparente, 26px | borda `--border`, 29px, texto `--text-dim` | borda e texto do protótipo, `py-[5px] leading-[1.4]` |
| Busca | fundo branco, 30px, cantos 5px | fundo `--bg-2`, 39px, cantos 6px | igual ao protótipo (style inline, vence `.cw-input`) |
| Nome do cliente | 14px/500 | 13px/600 | 13px/600 |
| Cabeçalho da tabela | 11px · 0,55px | 10,5px · 0,63px | 10,5px · 0,06em |
| Folga das células | 16px | 12px | 12px |
| Cartão de KPI | cantos 6px, sem sombra, padding 12px | cantos 10px, sombra leve, 12/13px | igual ao protótipo |
| Fontes do KPI | rótulo e número iguais; apoio 10px | apoio 10,5px | sem mudança (diferença de 0,5px fica registrada) |
| Largura mínima da tabela | 1.385px (coluna Cliente 458px: fantasia sem quebra) | 1.160px | bloco do nome até 296px + folga 12px |

**Ações a 1280px:** o sidebar vai para 56px em ≤1280 (`AppShellV2.charter.md`), sobrando ~1.160px; com 1.385px a
coluna de ações ficava fora da tela. Estimado com a janela em 2560px (o Chrome não aceitou reduzir): **conferir no
deploy a 1280px**. Não medido nesta rodada: a gaveta (fundo, topo, abas — ver G-01, G-03, G-04) e a produção no escuro.

**Re-medição pós-deploy do #11745 (2026-12-01, produção, tema claro):** filtro (borda `--border`, 28,8px), busca
(`--bg-2`, 39px, cantos 6px), KPI (cantos 10px + sombra), nome 13px/600, cabeçalho 10,5px/0,63px e células 12px
iguais ao protótipo. Dois desvios corrigidos no PR seguinte: cantos da tabela saíram 12px (`rounded-lg` vale 12px
nesta base → `rounded-[8px]`) e a largura mínima ficou 1.178px (coluna Cliente 320px) → bloco do nome até 260px.

**Re-medição pós-deploy do #11748 (2026-12-02, produção):** cantos da tabela 8px. Com a caixa da tabela em 1.161px
(o que sobra a 1280px com o sidebar em 56px), a tabela ocupa 1.159px, sem rolagem lateral, e o botão de ações fica
dentro da caixa (borda direita do botão em 1.436px, da caixa em 1.445px). Simulado pela largura da caixa: a janela
do Chrome não aceitou ser reduzida.

## Medição 2026-12-02 — gaveta de 760px no tema claro (prod × protótipo)

Mesma função de medição nos dois lados, 1440px (protótipo) × 2560px (produção), gaveta aberta no 1º contato da lista.
Corrige o registro de 2026-12-01: o "fundo atrás da gaveta" **não** era só tema — o véu difere de verdade.

| Item | Produção (antes) | Protótipo | Corrigido para |
|---|---|---|---|
| Véu atrás da gaveta | preto a 50% | preto a 18% (`.os-drawer-back`) | 18% |
| Sombra do painel | nenhuma | `0 18px 50px -18px` + `0 4px 14px -6px` (roxo escuro) | igual ao protótipo |
| Fundo do painel | `--bg` 0,985 | `--bg` 0,985 | igual (sem mudança) |
| Nome no topo | 18px/600 | 15px/600 (`.cd-head-n`) | 15px/600 |
| Abas | 14px/500, 42px, ativa em roxo | 12px/500, 30px, ativa 12px/600 escura com sublinhado roxo, inativa `--text-dim` | igual ao protótipo |

Fica para depois (conteúdo, não forma): linha do documento/cidade e selos no topo (G-01) e os botões de topo (G-02).

**Re-medição pós-deploy do #11769 (2026-12-02, produção):** véu 18%, sombra do `.cd-drawer`, nome 15px/600, abas 12px com
30px (ativa 600 escura, inativa `--text-dim`) — iguais ao protótipo.

**G-01/G-02 (2026-12-02, PR seguinte):** topo refeito no desenho do `.cd-head`/`.cd-chipsrow`. O chip **Risco** do protótipo
ficou de fora: em produção o risco mora dentro da aba IA, e um botão próprio depende da decisão B-06 ([W]).

**Re-medição pós-deploy do #11778 (2026-12-02, produção):** linha 1 nome 15px + selo do cadastro; linha 2 PJ ·
cadastrado há; Imprimir e Jana à direita; faixa de atalhos com fundo `--bg-2` e a dica 1–6. Achado: o `SheetContent`
põe `gap-4` (16px) entre cabeçalho, atalhos, abas e conteúdo (G-04) — no protótipo os blocos são colados, só com a
linha. Corrigido no PR seguinte (`gap-0`) e as abas passam a margem de 18px do topo.

## Medição 2026-12-02 — lista e gaveta no tema escuro (prod × protótipo)

Mesma função de `getComputedStyle` por papel nos dois lados. Protótipo: `oimpresso.com.html`, rota `clientes`,
tema escuro pelo `__setTweak('theme','dark')`. Produção: `https://oimpresso.com/cliente`, conta no tema claro e o
escuro **forçado só na aba** (classe `dark` + `data-theme="dark"` no `<html>` e no `.cockpit`), sem salvar
preferência — decisão de [M]. Gaveta aberta no 1º contato da lista. Canário: o roxo do botão principal
(0,55 × 0,70, B-03) apareceu nos dois lados como diferença conhecida.

Achado de raiz: os textos usavam `text-foreground`/`text-muted-foreground` (L 0,965 e 0,74, matiz 240), que no
escuro **não são** os tokens do protótipo (`--text` 0,94 e `--text-mute` 0,67, matiz 90). No claro os dois
coincidem, por isso as medições anteriores não pegaram.

| Item | Produção (antes) | Protótipo | Veredito |
|---|---|---|---|
| Fundo da página, faixa de abas, busca, filtro inativo | `--bg` · `--bg-2` · `--border` | iguais | igual |
| Título `h1` | 0,965 0,004 240 | `--text` 0,94 | corrigido (`--text`) |
| Subtítulo | 0,74 0,008 240 | `--text-mute` 0,67 | corrigido |
| Aba ativa da página | fundo roxo `--accent-soft` 50% | sem fundo, só sublinhado | corrigido (`activeFill={false}`) |
| Aba inativa da página | peso 400, cor 0,74 | peso 500, `--text-dim` 0,72 | peso corrigido (`density="compact"`). Cor: em 2026-12-02 ficou 0,74 × 0,72 (o `tone="prototype"` trocaria o contador para `--border-2`); **corrigida em 2026-12-03 no componente ([#11886](https://github.com/wagnerra23/oimpresso.com/pull/11886))** — ver "Medição 2026-12-03" |
| Cartão de KPI (fundo, borda, cantos, sombra) | `--surface` · 10px | iguais | igual |
| Quadrado do ícone do KPI | cores iguais, cantos 6px | cantos 9px | corrigido |
| Rótulo / número / apoio do KPI | 0,74 / 0,965 / 0,74 | `--text-mute` / `--text` / `--text-mute` | corrigido |
| Caixa da tabela | `--bg` 0,26 | `--surface` 0,30 | corrigido (vale também no claro: branco) |
| Cabeçalho da tabela | fundo `muted/50`, texto 0,74 | fundo `--bg`, texto `--text-mute` | corrigido |
| Linha da tabela | borda `--border` | borda `--border` a 70% | corrigido |
| Botão "Novo cliente" | 0,55 0,15 295 | 0,70 0,15 295 | fora de escopo: B-03, decisão [W] |
| Véu atrás da gaveta | preto a 18% | 18% no claro, **45% no escuro** | corrigido (`dark:bg-black/[0.45]`) |
| Fundo da gaveta | `--cw-bg-2` 0,19 | `--bg` 0,26 | corrigido (em `style`, o `.cw-sheet` vence utilitário) |
| Linha do topo da gaveta | 0,31 | `--border` 0,34 | corrigido |
| Nome no topo e aba ativa da gaveta | 0,965 | `--text` 0,94 | corrigido |
| Faixa de atalhos | `--bg-2` | `--bg-2` | igual |
| Chips da faixa | fundo `--bg` 0,26, contador 0,235 | fundo `--surface`, contador `--border` 55% | corrigido |
| Imprimir ficha / Cancelar | fundo `--surface`, texto `--text`, 12,5px/500 | transparente, `--text-dim`, 12px/400, cantos 8px | corrigido |
| Falar com a Jana / Salvar | 12,5px, cantos 5px | 12px, cantos 8px | corrigido |
| Rodapé da gaveta | sem fundo, folga 24px | `--bg-2`, folga 18px | corrigido |
| Conteúdo das abas (rótulos, campos) | — | — | fora de escopo: outra sessão cuida de `_drawer/*Tab.tsx` |

Chip **Risco** segue fora (B-06). Conferência em produção depois do deploy: registrar abaixo.

**Re-medição pós-deploy do #11802 (2026-12-02, produção, escuro forçado só na aba, mesma função):**

- **Lista:**
  - **Textos:** título e número do KPI em `--text` (0,94); subtítulo, rótulo do KPI e cabeçalho da tabela em `--text-mute` (0,67).
  - **Aba ativa:** sem fundo.
  - **Aba inativa:** peso 500.
  - **Tabela:** caixa em `--surface` (0,30), cabeçalho em `--bg` (0,26), linha em `--border` a 70%.
  - **Ícone do KPI:** cantos de 9px.
- **Gaveta:**
  - **Véu e painel:** véu 45%, painel em `--bg` (0,26).
  - **Topo:** linha do topo em `--border` (0,34); nome e aba ativa em `--text`.
  - **Faixa de atalhos:** chips em `--surface`, contador em `--border` a 55%.
  - **Rodapé:** `--bg-2`, com folga de 18px.
  - **Botões:** Imprimir e Cancelar transparentes, em `--text-dim`, 12px/400, cantos de 8px; Jana e Salvar em 12px, cantos de 8px.

Resultado: **todos iguais ao protótipo**. Segue diferente só o que já estava declarado fora de escopo (cor da aba inativa 0,74 × 0,72, botão "Novo cliente" B-03, chip Risco B-06).

No claro, sem regressão: véu a 18%, painel em `--bg` (0,985) depois da transição de 0,5s, caixa da tabela branca como no protótipo, título 0,22.

## Medição 2026-11-25 — todas as pendências de Contatos (prod × protótipo), lista de execução

> Escrita para o Claude que vai resolver: cada item diz onde está, o que a produção faz hoje, o que deve
> fazer e como conferir. Os números de linha foram lidos em `origin/main` `cb823b8294` (2026-11-25) e
> podem ter andado: confirme com `grep` antes de editar.

### Como foi medido

- **Protótipo:** `node scripts/design/ancora.mjs Cliente/Index` → `prototipo-ui/cowork/Wagner/clientes-page.jsx`
  (+ `cliente-drawer760.jsx` e `cli-tabs.jsx`), rota `clientes` do `oimpresso.com.html`.
  ⚠️ O protótipo só carrega o Design System se a URL contiver `/prototipo-ui/cowork/` (o host decide a base
  do DS por `location.pathname`). Servido de dentro de `prototipo-ui/`, o `CliTabs` não acha o `TabBar` e a
  faixa de abas **some sem erro**. Sirva uma pasta que tenha `prototipo-ui/cowork/Wagner` e
  `prototipo-ui/design-system` com esses nomes.
- **Produção:** `https://oimpresso.com/cliente`, empresa 1, perfil Operacional, só leitura (nada foi salvo).
- Os dois lados no tema escuro, 1600×960, mesma sonda (`design-diff.mjs --probe`) e mesmo extrator de estilo
  calculado por região. **D0 (mesma tela): 24/24 textos do contrato nos dois lados.** Canário: a sonda pegou o
  roxo do botão principal (0,55 × 0,70), diferença já conhecida.
- Saída do `--compare` (aba Clientes, gaveta aberta): `DIVERGE(bug)` 4 · gaveta a classificar 37 · gaveta
  `63 de 102` propriedades iguais.

### Como executar (regras)

- Forma (layout, cor, tipografia, ícone, rótulo, estado visual): o protótipo manda ([UI-0029](../_DesignSystem/adr/ui/0029-prototipo-soberano-sobre-adr-ui.md)).
  Comportamento provado por teste, dado e permissão seguem o código e os testes ([proibicoes.md](../../proibicoes.md) §precedência).
- Itens da seção **B** dependem de decisão do [W]. Não implemente antes.
- Uma onda por PR (≤300 linhas). Ordem sugerida: **A** inteira → C.1 cabeçalho/abas/KPIs → tabela/linha/rodapé →
  filtros → gaveta (cabeçalho, abas, rodapé) → gaveta (conteúdo de cada aba) → aba Todos → abas por papel (depois de B-05).
- Antes de dizer pronto: re-medir com `design-diff --compare` nos dois lados no tema escuro e abrir a tela em
  produção (Regra 0 do [PROTOCOLO-COMPARACAO-RUNTIME](../_DesignSystem/PROTOCOLO-COMPARACAO-RUNTIME.md)).
  Atualizar `Cliente/Index.casos.md` e o charter quando o comportamento mudar.

### A · Defeitos de produção (corrigir com ou sem o protótipo)

- **A-01 — A gaveta diz "Pessoa jurídica" para todo contato.** `Pages/Cliente/Index.tsx:2165` cria
  `useState<'PF'|'PJ'>('PJ')` e não há nenhuma chamada a `setTipo`. Medido: contato com CPF, seletor
  "Pessoa física" marcado na aba Identificação, cabeçalho "Pessoa jurídica · cadastrado há…".
  Deve: ler o tipo do mesmo campo que a `IdentificacaoTab` usa. Conferir abrindo um PF e um PJ.
- **A-02 — Operações › Pessoas fica eternamente em "Carregando pessoas de contato…".**
  `Pages/Cliente/_drawer/OssTab.tsx:198` passa `contact_persons={undefined}`;
  `_show/PessoasContatoTab.tsx:23` mostra o carregando enquanto o valor for `undefined`. Nenhuma requisição sai
  (conferido na aba Rede). Deve: buscar por endpoint JSON próprio, como `SalesTab` e `PaymentsTab` já fazem
  (comentário "Fix 2026-06-08" no mesmo arquivo), e cair no estado vazio que o componente já tem.
- **A-03 — Inglês na aba Classificação.** `_drawer/ClassificacaoTab.tsx:562`: "Sells e Financeiro impedem checkout
  e cobrança quando ativo". Protótipo: "Bloquear cobrança/venda · Vendas e Financeiro impedem a venda e a cobrança
  enquanto estiver ligado".
- **A-04 — Aba IA sem acentos.** `_drawer/IATab.tsx:202, 212, 229, 266` e `_show/RiscoClienteCard.tsx:144`:
  "analises", "propoe", "voce", "e editavel", "historico", "sumario", "Proxima acao", "Saudavel". Revisar o
  arquivo inteiro.
- **A-05 — "Novo outros".** `Index.tsx:255` (`singular: 'outros'`) + `Index.tsx:1103` (`Novo ${singular}`).
  Protótipo: "Novo cadastro" (`clientes-page.jsx` `ROLE_DEFS.other.cta`).
- **A-06 — "1 ativos".** `Index.tsx:1011` não trata singular. Deve: "1 ativo".
- **A-07 — Inglês nos atalhos e no fechar da gaveta.** `Index.tsx:2855` "Busca rápida (Command Palette)" →
  protótipo "busca global do sistema". O × da gaveta tem nome acessível "Close"
  (`Components/ui/sheet.tsx:86`, componente compartilhado) → "Fechar".
- **A-08 — Cabeçalhos ordenáveis sem caixa alta.** `Index.tsx:1898-1930` (`SortableTh`): o `uppercase` está no
  `<th>`, mas o texto mora num `<button>`, que zera `text-transform`. Medido: "Cliente", "Frescor", "Saldo", "OS"
  em caixa normal; "TIPO", "DOCUMENTO", "CIDADE/UF", "TAGS", "ÚLTIMA OS" em caixa alta.
- **A-09 — "ÚLTIMA OS" quebra em duas linhas** a 1600px (coluna com 75px).
- **A-10 — KPIs com cores do tema claro no tema escuro.** `_components/KpiStripClickable.tsx:81-110`
  (`TONE_STYLES`) fixa oklch claros sem variante escura. Medido: quadrado do ícone L 0,92–0,93 e ícone L 0,45–0,50.
  Protótipo: quadrado L 0,275 (croma 0,05–0,07) e ícone L 0,80–0,84. O mesmo objeto define `bgActive`
  L 0,95–0,96: o card clicado deve ficar quase branco no escuro (lido no código, não medido na tela).
- **A-11 — Contador das abas sem ponto de milhar:** "13428" na aba e "13.428" no título. O contador é
  desenhado por `Components/shared/PageHeaderTabs.tsx:354-357` (usado por 29 arquivos): formatar onde o `Index`
  monta o número ou no componente, sabendo que o componente afeta todas as telas.
- **A-12 — Contato sem nome aparece em branco com avatar "?"** (aba Todos). Falta um texto de reserva.
- **A-13 — Trocar de aba leva cerca de 3,1 s** (requisição `/cliente?type=…`). No protótipo é instantâneo.
- **A-14 — Aba Contato abre com "Formato de e-mail inválido" sem ninguém digitar** quando o e-mail legado tem
  dois endereços separados por "; " (dado de migração). Decidir: separar em E-mail + E-mail comercial, aceitar a
  lista, ou só validar depois que a pessoa editar o campo.
- **A-15 — Conferir:** o subtítulo diz "N com saldo", mas lê `kpis.com_atraso` (`Index.tsx:1012-1016`).
  ✔ 2026-11-26, PR #11523: confirmado o defeito — `com_atraso` conta só venda vencida, e o protótipo conta quem tem
  saldo a receber. Chave nova `kpis.com_saldo` (contagem de contatos, nenhum valor muda) no subtítulo e no card
  "Com saldo"; `com_atraso` segue no payload. UC-CIDX-28. Achado ao lado, sem conserto: `com_os_aberta` ("ativos")
  usa o mesmo predicado de pagamento (due/partial), não OS aberta — os dois números saem iguais.

### B · Decisões do [W] antes de implementar

- **B-01 —** 6º card de KPI "Faturamento" (hoje · variação vs ontem). Pendente desde o #11306.
- **B-02 —** "Lançar crédito" no ⋮ da linha (modal no protótipo, `clientes-page.jsx:326-370`). Mexe em valor:
  regra mestre de [proibicoes.md](../../proibicoes.md) (dupla confirmação + antes→depois).
- **B-03 —** Botão primário ("Novo cliente", "Novo fornecedor"…): prod fundo oklch 0,55 0,15 295, texto 0,99,
  fonte do sistema (`ui-sans-serif`); protótipo fundo 0,70 0,15 295, texto branco, IBM Plex Sans 12,5px/500.
  E "Novo cliente" como página (`cli-novo`) × o que a prod faz hoje. Pendente desde o #11306.
- **B-04 —** Filtros e cliques nos KPIs só filtram a página carregada (registrado no #11309). Levar ao servidor
  é mudança de comportamento.
- **B-05 —** Visões próprias de Fornecedores, Funcionários, Representantes e Outros (detalhe em C-33 a C-36):
  pedem dado que a lista não traz hoje (lead time, a pagar, comissão, carteira, vínculo, aniversário, origem).
- **B-06 —** Aba IA: o protótipo tem 3 cartões e a prod 4, com endpoints vivos (detalhe em G-21). Decidir o que
  fica.
- **B-07 —** Se a troca de neutros (C-03) exigir mudar token (e não só trocar classe na tela), é Fundação:
  precisa de ADR.

### C.1 · Página — dívida a fechar (a produção converge ao protótipo)

**Cabeçalho**
- **C-01 —** Números do subtítulo em negrito (600) e na cor do texto principal, palavras em cinza. Prod: tudo
  400 e cinza (`Index.tsx:1008-1016`).
- **C-02 —** Unidade por papel: Funcionários "no quadro", Representantes "ativos", Todos "cadastros"; o
  "· N ativos" só aparece em Clientes. Prod mostra "cadastrados · N ativos" em todas as abas, inclusive Todos.
- **C-03 —** Neutros: prod usa `text-foreground`/`text-muted-foreground` (oklch 0,965 0,004 240 e 0,74 0,008 240,
  frios) no título, subtítulo, abas, cabeçalho da tabela e linhas; protótipo usa `--text` 0,94 0,005 90,
  `--text-dim` 0,72 e `--text-mute` 0,67 (quentes). Os KPIs da prod já usam os quentes: a tela está misturada.
  Espaçamento do título −0,55 × −0,33px. Ver B-07.

**Abas**
- **C-04 —** Aba inativa: peso 400 × 500 e cor fria × 0,72 0,005 90.
- **C-05 —** Número da aba em IBM Plex Sans × IBM Plex Mono 10,5px/600 (componente compartilhado, ver A-11).
- **C-06 —** Aba ativa: prod pinta fundo roxo translúcido (oklch 0,33 0,09 295 / 0,5); protótipo só sublinha.

**KPIs**
- **C-07 —** Card: cantos 6 × 10px; padding 12 × 12/13px; altura 75 × 79px; cursor padrão × mãozinha (são botões).
- **C-08 —** Quadrado do ícone 36px/cantos 6 × 38px/cantos 9 (as cores estão em A-10).
- **C-09 —** Texto de apoio 10 × 10,5px.
- **C-10 —** "Com saldo": o protótipo mostra o valor em reais ao lado da contagem (mono 11,5px/500, `--text-dim`).
  A prod mostra só a contagem.

**Busca e filtros**
- **C-11 —** Nenhuma opção mostra contagem; no protótipo todas mostram (Status, UF, Tags, Sem compra há, Grupo, Saldo).
- **C-12 —** Falta a primeira opção "Todos" / "Todas" / "Sem filtro".
- **C-13 —** Status: faltam "Cadastro ativo", "Inativo", "Bloqueado". Protótipo:
  Todos · Ativo (com OS aberta) · Atrasado · Sem OS · Cadastro ativo · Inativo · Bloqueado. ("Excluídos" é D-01.)
- **C-14 —** Saldo: falta "Com crédito a favor" (protótipo: Em débito · Com crédito a favor · Sem saldo).
- **C-15 —** Tipo: ordem Pessoa jurídica, Pessoa física × a inversa na prod.
- **C-16 —** UF: o protótipo ordena pelo nome do estado (AC AL AP AM BA…); a prod pela sigla (AC AL AM AP…).

**Tabela**
- **C-17 —** Cabeçalho 11px e espaçamento 0,55px × 10,5px e 0,63px (caixa alta em A-08).
- **C-18 —** Ordenação: prod põe o ícone ↑↓ (40% de opacidade) em toda coluna ordenável e nenhuma marcada; protótipo
  põe "↑" roxo só na coluna ativa, "↕" cinza nas outras, e o rótulo da ativa fica claro.
- **C-19 —** Ordem padrão: protótipo por Cliente ↑; prod por recentes, sem coluna marcada. Confirmar se a ordem
  por recentes é decisão.
- **C-20 —** Cabeçalho fixo ao rolar: protótipo `sticky`, prod `static`.
- **C-21 —** Rolagem: no protótipo a tabela rola dentro do cartão e o rodapé de paginação fica sempre visível;
  na prod a página inteira rola e o rodapé só aparece depois da última linha (com 50 linhas, a ~3.280px do topo).

**Linha**
- **C-22 —** Nome 14px/500 × 13px/600.
- **C-23 —** Selos ao lado do nome: prod só "VIP" (`Index.tsx:1388`, `bg-yellow-100 text-yellow-800`, cor fora do
  DS) e "Excluído em"; protótipo "VIP" (9,5px/700, caixa alta, âmbar oklch 0,84 0,13 75 sobre 0,275 0,07 80),
  "Inativo", "Bloqueado" e "Novo".
- **C-24 —** Segunda linha: protótipo sempre o telefone com ícone (11,5px/600, `--text-mute`); prod mostra a
  fantasia e só cai no telefone sem fantasia (`Index.tsx:1396-1416`, 11px/400 a 70%). O comentário no código
  trata a fantasia como escolha: confirmar com o [W].
- **C-25 —** Tipo: protótipo PJ azul (oklch 0,84 0,06 250 sobre 0,275 0,05 250, mono 10px/700, espaçamento 0,6px);
  prod PF verde, PJ roxo, peso 600, e "—" quando falta o tipo.
- **C-26 —** Saldo e OS em 14px × 13px; o "—" da prod a 50% de opacidade × `--text-mute`.

**Rodapé**
- **C-27 —** Protótipo: tecla "?" (IBM Plex Mono) + a palavra "atalhos". Prod: ícone de teclado + tecla "?" em
  `ui-monospace`, sem a palavra.
- **C-28 —** Texto 12 × 11,5px.
- **C-29 —** Por página padrão 50 × 25 (`Index.tsx:462-464` diz que 50 é o padrão do backend).

**Menus, modal e atalhos**
- **C-30 —** Excluir: no protótipo, se o contato tem OS, o botão vira "Desativar em vez de excluir"; sem OS, sai
  "Excluir contato" e depois um aviso com "Desfazer"; o nome vem numa linha própria. A prod (`Index.tsx:1599-1622`)
  mostra sempre "Excluir" em `bg-rose-600` (cor fora do DS) e quem recusa é o servidor.
- **C-31 —** Painel de atalhos: título "Atalhos" × "Atalhos de teclado"; descrições em minúsculas ("focar a busca",
  "descer e subir na lista", "abrir o cliente marcado", "busca global do sistema", "fechar modal ou cancelar foco",
  "mostrar ou esconder esta lista"); J e K numa linha só. A prod separa J e K e tem uma nota de rodapé a mais.

**Aba Todos (o protótipo tem uma visão própria; a prod repete a de Clientes)**
- **C-32 —** KPIs: 6 cards "No diretório · todas as pessoas", "Clientes", "Fornecedores", "Funcionários",
  "Representantes", "Outros", cada um com "abrir tela ›" e clicável (troca a aba). Aviso abaixo: "Esta é uma
  **visão consolidada** com campos comuns. Pra ver KPIs e colunas específicas de cada tipo, abra a aba dedicada."
  Filtro só "Tipo" (Todos · Outros · Clientes · Fornecedores · Funcionários · Representantes). Colunas:
  Nome ↑ · Tipo ↕ (pílula: Cliente verde, Representante roxo, Outros) · Documento ("sem documento" quando falta) ·
  Contato / Cargo / Categoria · Detalhe. Contador "N contatos encontrados". Sem botão "Novo" (igual à prod).

**Abas por papel (dependem de B-05)**
- **C-33 — Fornecedores.** KPIs: Fornecedores (cadastrados) · Críticos (atenção urgente) · Com pedido aberto
  (N ordens) · Lead time médio (da emissão à entrega) · A pagar (N fornecedores). Filtros: Categoria ·
  Status (Todos / Com pedido aberto / Críticos) · A pagar (Todos / Com saldo a pagar / Em dia). Colunas:
  Fornecedor ↑ · Categoria · CNPJ · Lead ↕ · Frequência · A pagar ↕ · Vencimento · Último pedido · Pedidos abertos ↕.
- **C-34 — Funcionários.** Subtítulo "N no quadro". KPIs: No quadro (N ativos) · Comercial · Produção ·
  Em férias · Aniversários (este mês). Filtros: Setor · Vínculo (CLT / PJ / Estagiário / Sócio) ·
  Status (Ativo / Em férias / Afastado). Colunas: Funcionário ↑ · Cargo ↕ · Setor · Vínculo · Admissão ↕ ·
  Turno · Acesso · Status · Aniversário.
- **C-35 — Representantes.** Subtítulo "N ativos". KPIs: Representantes (N ativos) · Carteira total (clientes sob
  representação) · Vendas no mês · Top performer · A pagar comissão. Filtros: Região · Status (Ativos / Ociosos).
  Colunas: Representante ↑ · CNPJ · Região · Comissão ↕ · Carteira ↕ · Vendas no mês ↕ · A pagar ↕ ·
  Última venda · Status.
- **C-36 — Outros.** Botão "Novo cadastro". KPIs: Em outros (prospects, leads e avulsos) · Sem documento
  (CPF/CNPJ não é obrigatório aqui) · Da migração (vieram do sistema antigo) · Sem contato há 90d (esfriaram).
  Filtros: Origem · Documento (Sem CPF/CNPJ / Com documento). Colunas: Contato ↑ · Documento · Origem ↕ ·
  Interesse · Cadastrado ↕ · Último contato ↕ · Responsável.

### C.2 · Gaveta de 760px — dívida a fechar (itens G)

- **G-01 — Cabeçalho.** Protótipo: linha 1 = avatar + nome (15px/600) + selo de cadastro (Ativo / Inativo /
  Bloqueado) + "VIP"; linha 2 = pílula PJ/PF + documento + cidade/UF + "cadastrado há…"; "Imprimir ficha" e
  "Falar com a Jana →" no topo à direita, ao lado do ×. Prod (`Index.tsx:2240-2298`): nome 18px; subtítulo
  "Pessoa … · cadastrado há…" com selo "Sem OS"/"Ativo" (situação de OS, não de cadastro); sem documento, cidade
  e VIP; os dois botões numa segunda linha à esquerda.
- **G-02 — Botões do topo.** Protótipo: "2 placas · Risco · IA · 0 anexos" e, à direita, "1–6 troca de aba".
  Prod: "0 placas · 0 anexos · IA" (outra ordem, sem "Risco", sem a dica).
- **G-03 — Abas da gaveta** (medido pela sonda): altura 42 × 30px; padding 10/12 × 0/14px; espaço 8 × 5px;
  fonte 14px/500 × 12px/600; altura de linha 20 × 12px; aba ativa em roxo × texto claro com sublinhado.
  Na prod aparecem setas de rolagem à direita da faixa mesmo com as 6 abas cabendo.
- **G-04 — Fundo e sombra.** Fundo oklch 0,19 × 0,26 0,006 240; sombra fraca (preto a 10%) × forte (42% / 40%);
  espaço entre blocos 16 × 0px.
- **G-05 — Rodapé.** Fundo transparente × `--bg-2` (0,23); padding 12/24 × 12/18px; espaço 0 × 8px.
  Botão Salvar: cantos 5 × 8px, altura 30 × 28px, borda 0 × 1px.
- **G-06 — Seletor PF/PJ** (`_drawer/IdentificacaoTab.tsx:605-640`): protótipo ocupa a largura toda, em duas metades,
  na ordem "Pessoa jurídica | Pessoa física"; prod é pequeno, com ícones, na ordem inversa.
- **G-07 — Rótulos dos campos** (todas as abas cadastrais): protótipo em CAIXA ALTA com a dica embaixo
  ("opcional", "Como o cliente é conhecido"); prod em minúsculas, com "(opcional)" na mesma linha e "*" nos obrigatórios.
- **G-08 — Identificação, pessoa física.** Protótipo: Nome completo · Como é conhecido · CPF + Buscar · RG ·
  Data de nascimento (opcional) · Contato principal (opcional) · Cargo do contato (opcional). Prod: Nome completo ·
  CPF · RG · Data de nascimento. Faltam "Como é conhecido", "Buscar" no CPF, Contato principal e Cargo (na prod esses
  dois são só de PJ, `IdentificacaoTab.tsx:853-885`).
- **G-09 — Identificação, pessoa jurídica.** Protótipo: Razão social · Nome fantasia · CNPJ + Buscar ("Busca na
  Receita preenche razão social e endereço") · Inscrição estadual · **Inscrição municipal** · Contato principal ·
  Cargo do contato. Prod (lido no código, não na tela, porque trocar o seletor grava): falta Inscrição municipal.
- **G-10 — Contato: falta o campo WhatsApp** ("Usado pela régua de cobrança e pelo atendimento").
- **G-11 — Contato: ordem.** Protótipo: Telefone principal · Telefone alternativo · Telefone 3 · WhatsApp ·
  Canal preferido (lista) · E-mail · E-mail comercial · E-mail NF-e · Site. Prod: telefones · e-mails · Site ·
  Canal preferido em botões, no fim.
- **G-12 — Endereço.** Protótipo: só a lista "Endereços de entrega / comerciais", com o principal como cartão
  (selos PRINCIPAL e ENTREGA · NOTA FISCAL; endereço; bairro · cidade/UF · CEP; botões copiar e editar) e
  "Adicionar". Prod: formulário do endereço principal (CEP + Buscar CEP, Número, Endereço, Complemento, Bairro,
  Cidade, UF) acima da lista, e a lista vazia "Nenhum endereço cadastrado ainda."
- **G-13 — Comercial: Tabela de preço** em lista no protótipo (Sem tabela · Padrão · Atacado · Parceiro · Evento —
  "Grupo de cliente do ERP"); botões na prod. Os campos a mais da prod estão em D-02.
- **G-14 — Classificação: ordem.** Protótipo: Papéis · Segmento · Status · Tags · VIP · Bloqueio comercial.
  Prod: Papéis · Segmento · Tags · Status · VIP · Bloqueio.
- **G-15 — Classificação: controles.** Segmento e Status são listas no protótipo (Status: Ativo · Inativo ·
  Bloqueado); botões na prod, e o Status mostra só "Ativo".
- **G-16 — Operações: sub-abas** na horizontal, abaixo das abas, no protótipo; trilho vertical de 120px à esquerda,
  com ícones, na prod (`OssTab.tsx:123-152`).
- **G-17 — Operações › Extrato.** Protótipo: resumo com 4 números (OS no total · Em aberto · Atrasadas · Valor
  total), botão "Abrir extrato completo" com a nota "período, formato e envio por e-mail ficam na página cheia",
  linha Frescor · Saldo em aberto, e a última OS (número, descrição, situação, data, valor). Prod: formulário
  Data inicial · Data final · Formato (Padrão / Resumido / Detalhado) · Aplicar · PDF · E-mail.
- **G-18 — Operações › Vendas.** Protótipo: tabela Nº · Item · Status · Valor. Prod: filtros Data inicial · Data
  final · Status pagamento · Buscar · Aplicar (o contato medido não tinha venda: conferir a tabela com um que tenha).
- **G-19 — Operações › Documentos.** Protótipo: área "Arraste os arquivos aqui — Comprovantes, contratos, arte
  aprovada · ou clique pra escolher" e o bloco "Anotações internas". Prod: abas "Notas | Anexos (0)" e botão "Enviar".
- **G-20 — Operações › Pessoas.** Protótipo: "1 pessoa de contato", "Adicionar pessoa" e tabela Nome · Usuário ·
  E-mail · Departamento · Cargo. Prod: ver A-02.
- **G-21 — IA** (ver B-06). Protótipo, 3 cartões: "Resumo do cliente" (Histórico, ritmo de compra e o que costuma
  pedir · Gerar resumo), "Risco de crédito" (Saldo em aberto vs. histórico de pagamento · Analisar), "Próxima oferta"
  (O que faz sentido oferecer agora, com base no mix · Sugerir). Prod, 4 cartões: "Resumo do relacionamento",
  "Reavaliar segmento & tags", "Próxima ação sugerida", "Score de relacionamento", com a introdução "Jana neste
  cliente — 4 análises…".
- **G-22 — Risco** tem botão próprio no protótipo: "Saudável · 0/10 · Nenhum sinal de risco neste cadastro ·
  Score determinístico — 9 sinais com peso fixo, sem IA. Serve pra priorizar cobrança e retomada, não pra recusar
  venda." Na prod o score fica dentro da IA ("Risco de relacionamento").
- **G-23 — Placas.** Protótipo: um cartão por veículo (placa, modelo, situação, tipo, ano, cor, combustível,
  km na entrada, última OS) e a nota "Somente leitura — o cadastro do veículo vive na Oficina…". Prod: "Placas do
  cliente (0 veículos)" (o contato medido não tinha veículo: conferir com um que tenha).
- **G-24 — Operações › Assinaturas.** Protótipo (2026-12-18, gerado ancorado no DS, ADR 0438): um cartão por
  assinatura da Cobrança Recorrente (plano ou valor negociado · valor · ciclo · próxima cobrança · situação · "Nota:"
  · "abrir ›") com a tabela Vencimento · Valor · Situação · NFS-e; abaixo, "Vendas recorrentes (modelo antigo)".
  Antes o protótipo só tinha o vazio "Nenhuma assinatura registrada.", e a prod listava só `transactions.is_recurring`.

#### Vereditos G-06 a G-22 — conteúdo das abas da gaveta (2026-12-03, re-medido em produção)

Medido com a mesma função de `getComputedStyle` no protótipo (`cliente-drawer760.jsx` e `clientes-page.jsx`, tema
claro) e em `https://oimpresso.com/cliente` depois do deploy, gaveta aberta no 1º contato da lista, só leitura.

| Item | Veredito | Onde | Medido em produção |
|---|---|---|---|
| G-06 Seletor PF/PJ | **feito** | #11803 | "Pessoa jurídica \| Pessoa física", largura toda, 36px (protótipo 36px) |
| G-07 Rótulos (todas as abas cadastrais) | **feito** | #11803 #11805 #11806 #11808 #11809 | campo 10.5px/400 caixa alta `.06em` (= protótipo); formulário de endereço 9.5px/600 `.04em` (= protótipo); dica embaixo do campo |
| G-08 Identificação PF | **feito, exceto "Buscar" no CPF** | #11803 | Como é conhecido · Contato principal · Cargo também na PF. O "Buscar" do CPF no protótipo só valida o dígito, o que o campo já faz ao sair dele: não foi copiado |
| G-09 Inscrição municipal | **feito** | #11803 | campo presente na PJ; grava em `contacts.inscricao_municipal` (UC-CIDX-30, Pest) |
| G-10 WhatsApp | **pendente — decisão [W]** | — | não há coluna própria; separar do celular é decisão de produto |
| G-11 Contato: ordem e canal | **feito** | #11805 | Telefone principal · alternativo · Telefone 3 · Canal preferido (lista) · E-mail · comercial · NF-e · Site |
| G-12 Endereço | **feito** | #11644 + #11809 | cartão Principal (#11644); formulário CEP · Logradouro + Número · Complemento + Bairro · Cidade + UF |
| G-13 Tabela de preço em lista | **já estava feito** | — | já era lista antes desta rodada |
| G-14 Classificação: ordem | **já estava feito** | #11644 | Papéis · Segmento · Status · Tags · VIP · Bloqueio |
| G-15 Segmento e Status em lista | **feito** | #11806 (Status: #11644) | `#cl-segmento` é combobox; os 6 botões saíram |
| G-16 Operações: sub-abas | **feito** | #11811 | barra horizontal, 8 sub-abas sem ícone, ativa 12px/600, 30px, 14px de lado, sublinhado 2px roxo (= protótipo) |
| G-17 Extrato | **feito** (decisão [F] 2026-12-16) | este PR | resumo com 4 números (OS no total · Em aberto · Atrasadas · Valor total) + "Abrir extrato completo" + Frescor · Saldo · Crédito + lançamentos (`_drawer/ExtratoResumoTab.tsx`, UC-CIDX-49). Período, formato, PDF e envio por e-mail ficam na página cheia `/contacts/ledger`, que ganhou o botão de e-mail. Diferença declarada: a coluna "item" mostra a referência da venda ou a filial (venda tem vários produtos). Antes, a sub-aba mostrava os filtros do `LedgerTab` sem dados e um carregando sem fim |
| G-18 Vendas | **feito — só o visual** (decisão [F] 2026-12-16: manter a consulta) | este PR | filtros, colunas Pago/Pendente, totais e paginação ficam; a tabela perde a moldura e ganha o cabeçalho de 10px, o nº da fatura em mono, a situação em pílula sem borda (paga · em aberto · parcial · vencida) e o vazio tracejado "Nenhuma venda registrada." (UC-CIDX-50) |
| G-19 Documentos | **pendente — decisão [W]** | — | área de arrastar arquivos + anotações no lugar das abas Notas/Anexos muda comportamento |
| G-20 Pessoas | **pendente — decisão [W]** | — | depende do A-02 |
| G-21 IA | **pendente — decisão [W] (B-06)** | — | 3 cartões no protótipo × 4 com endpoints vivos |
| G-22 Risco | **pendente — decisão [W] (B-06)** | — | botão próprio no protótipo; em produção o score mora dentro da IA |
| G-24 Assinaturas | **feito** (2026-12-18) | este PR | cartão por assinatura `rb_subscriptions` + últimas 6 faturas com a NFS-e (emitida com link · pendente · erro), pílulas pelo `<Badge>` do DS; recorrência antiga abaixo, rotulada. Sem o pacote ou sem `recurringbilling.access` o bloco não vem (UC-CIDX-51). Diferença declarada: "abrir" leva à lista da Recorrência filtrada pelo nome do cliente (a primeira assinatura abre no drawer); abrir pelo id da assinatura depende do `RecurringBilling/Index.tsx`, em mudança no #12785. Não medido por sonda nesta rodada |

Comercial (#11808): a ordem do protótipo vale para os campos que os dois lados têm; os três campos só da produção
(tabela própria, desconto no boleto, sinal mínimo — D-02) ficam entre os dois grupos. Nenhum cálculo de valor mudou.

### D · Protótipo atrasado (a produção está à frente; quem anda é o protótipo)

- **D-01 —** Filtro Status › "Excluídos", selo "Excluído em" e "Restaurar" (#10945).
- **D-02 —** Comercial: "Desconto no boleto pago até o vencimento (%)", "Sinal mínimo para liberar a produção (%)"
  e "Tabela própria do cliente" × "Usar a tabela do grupo" (#10183, P-087).
- **D-03 —** O "Excluir contato?" da prod explica onde o excluído fica (Status › Excluídos) e quais vínculos
  impedem a exclusão. O protótipo pode absorver o texto.
- **D-04 —** A gaveta da prod não fecha com Esc (decisão registrada no código, `onEscapeKeyDown`, [W] 2026-05-27).
  O painel de atalhos do protótipo diz "Esc · fechar modal": alinhar o texto.

### E · Defeitos do próprio protótipo (não copiar)

- **E-01 —** "Salvar" da gaveta e "Mais ações" saem em Arial (botão sem fonte própria, medido).
- **E-02 —** A nota "Cada campo salva sozinho ao sair do foco (autosave por PATCH) — e volta ao valor anterior se o
  backend recusar" é jargão técnico na tela.
- **E-03 —** Saldo em débito em oklch 0,50 0,16 25 sobre fundo escuro: contraste não medido; medir antes de copiar.

### F · Dado, permissão ou configuração (não é dívida de forma)

- **F-01 —** "Grupos de cliente" e "Mapa de clientes" no Mais ações só aparecem com `customer.view` (#11310). O perfil
  medido não tem: viu só Importar e Exportar CSV.
- **F-02 —** "Última OS" sem link e Saldo "—": nenhuma das 50 linhas medidas tinha OS ou saldo. Com OS o link aparece
  (re-medição de 2026-10-14, acima).
- **F-03 —** Pontos ("Programa de pontos não habilitado neste negócio"), Auditoria ("Nenhum evento registrado ainda")
  e Placas vazios: configuração e dado do contato medido.
- **F-04 —** Há cadastros com o documento colado no nome e com dois e-mails num campo: dado de migração (a parte de
  tela está em A-14).
- **F-05 —** A sonda acusa "tokens mortos" na prod: falso alarme, os tokens moram no `.cockpit` e não na raiz.
  Dentro da gaveta os 9 tokens batem com a página (o #11307 funcionou).

### Já iguais (não mexer)

Título 22px/600 · rótulo do KPI mono 10px/600 em caixa alta e valor mono 21px/600, alinhados à esquerda · busca em
faixa própria com "/ pra focar · ⌘K global" · nomes e ordem dos 7 filtros · contador "N clientes encontrados" ·
Documento mono 11,5px · Cidade em cima e UF mono embaixo · Frescor em pílula com bolinha · ★ e ⋮ centralizados ·
avatar redondo colorido · os 6 nomes das abas da gaveta · Pagamentos e Assinaturas no estado vazio · fonte e tokens
dentro da gaveta.

### Não medido nesta rodada

Tema claro · 1280px (Larissa) e celular · ⌘K · página "Novo cliente" (rota `cli-novo` do protótipo) · botões de
paginação da prod em detalhe · KPI clicado (estado ativo, ver A-10) · gaveta de Fornecedor e Funcionário (o protótipo
não abre gaveta nessas abas) · seletor PF→PJ na prod (trocar grava) · chips de filtro ativo e "Limpar" · menu ⋮ e
"Excluir" num contato com OS.

## Medição 2026-12-03 — cor da aba inativa da página, pós-deploy do #11886

O `PageHeaderTabs` passou a usar `var(--text-dim)` na aba sem seleção para todas as telas (as âncoras
medidas pedem isso: `TabBar` do DS, `.cli-moduletopnav-tab`, `.gov-tab`, `.fin-subnav-tab`). O
contador da aba inativa segue com fundo `--bg-2` (DS); `tone="prototype"` não foi ligado.

Produção, deploy do merge `b7f486f5d6`, `getComputedStyle` em todas as abas inativas da barra
"Visão da página", tema trocado em `.cockpit[data-theme]`, transição de cor desligada na aba e duas
leituras com 700ms entre elas (a primeira tentativa sem isso leu um valor de meio de transição):

| Tela | Abas inativas | Claro | Escuro |
|---|---|---|---|
| `/cliente` | 5 | oklch(0.5 0.01 80) | oklch(0.72 0.005 90) |
| `/financeiro/unificado` | 7 | oklch(0.5 0.01 80) | oklch(0.72 0.005 90) |

Controle: no mesmo tema, `text-muted-foreground` resolve para oklch(0.55 0.012 90) no claro e
oklch(0.74 0.008 240) no escuro — a sonda distingue as duas cores. Resultado: **igual ao protótipo**
(`--text-dim`). Pendência C-04 (cor) fechada.

## Medição 2026-12-04 — folga acima da tabela e cartão de endereço da nota fiscal, pós-deploy do #11956

Pedido de [M] sobre o protótipo: a tabela estava colada na linha da barra de filtros, e o cartão do endereço na
aba Endereço da gaveta não tinha o destaque roxo.

Protótipo (render local de `oimpresso.com.html`, rota `clientes`, 1440px): `.cli-toolbar-v2` → `.os-table-wrap`
com `padding-top: 14px`, logo 14px entre a barra e a tabela. O cartão do endereço de entrega/nota fiscal é
`.cli-addr-card.is-entrega`: borda `color-mix(in oklch, var(--accent) 35%, var(--border))` e
`box-shadow: inset 3px 0 0 var(--accent)`.

Produção, deploy do merge `f85f6e29d4`, `getComputedStyle`, tema trocado em `.cockpit[data-theme]`:

| Item | Antes | Claro | Escuro |
|---|---|---|---|
| Linha da barra de filtros → tabela | 0px (`mt-0`) | 14px | 14px |
| Cartão "Endereço do cadastro" — faixa à esquerda | nenhuma | `oklch(0.55 0.15 295) 3px 0 0 0 inset` | `oklch(0.7 0.15 295) 3px 0 0 0 inset` |
| Cartão — borda | `--border` | oklch(0.7775 0.0551 35.75) | oklch(0.466 0.0577 259.25) |

Contato medido: `[TESTE] Receita Federal`. Resultado: **igual ao protótipo** nos dois pontos.

A borda do cartão no claro sai rosada (matiz ~36), não lilás: a mistura em oklch de `--accent` (matiz 295) com
`--border` (matiz 90) passa pelo vermelho. O protótipo usa a mesma fórmula com os mesmos tokens
(`colors_and_type.css`: `--border` claro oklch(0.90 0.004 90)), então o tom é o dele, não um desvio da produção.
