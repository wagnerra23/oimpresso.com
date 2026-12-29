---
id: requisitos-compras-telas-purchase-create-visual-comparison
tela: purchase/create
modulo: Purchase
tipo: FORM CREATE
generated_at: 2026-05-15
generated_by: Agent W2-D (Wave2 B5 Stock/Purchase MWART)
status: medido
runbook: memory/requisitos/Compras/_telas/RUNBOOK-purchase-create.md
draft_tsx: resources/js/Pages/Purchase/Create.tsx
controller_delta: app/Http/Controllers/PurchaseController.php@createInertia
cowork_source: prototipo-ui/cowork/Wagner/compras-page.jsx
---

# Visual Comparison — `purchase/create` (FORM CREATE)

> Gate visual ADR 0114. Wagner aprova SCREENSHOT, não tabela.

## Como rodar smoke local

```bash
# 1. Build front
npm run build
# 2. Login user biz=1 em http://oimpresso.test/login
# 3. Acessar Blade legacy: http://oimpresso.test/purchases/create
# 4. Acessar Inertia novo: http://oimpresso.test/purchases/create?v=2
# 5. Comparar lado-a-lado
```

## 15 dimensões — visão executiva

| # | Dimensão | Blade legacy | Draft Inertia | Status |
|---|---|---|---|---|
| 1 | Hierarquia visual | H1 sem ícone, sections widget | PageHeader + 4 Cards | OK |
| 2 | Densidade campos | 18+ campos pull-request espalhados | 8 sempre visíveis + 4 cards focados | melhor |
| 3 | Filtros | n/a (FORM) | n/a | OK |
| 4 | Tabela itens | Sortable+inline JQuery | React state + inline edit | reduzido MVP |
| 5 | Ações | 4 botões (Save/Cancel/Print/Stock) | 2 botões (Cancelar/Salvar) | reduzido MVP |
| 6 | Status pill | (não no form) | select dropdown | OK |
| 7 | Tipografia | system 14px | system 13px | mais compacto |
| 8 | Cores | bootstrap blue | stone-50 + rose-700 | aderente |
| 9 | Espaçamento | row gutter 20px | gap-3 grid | OK |
| 10 | Interatividade | jQuery select2 + datepicker | shadcn Input HTML5 | simplificado |
| 11 | Multi-tenant Tier 0 | ✅ business_id sessão | ✅ business_id via Controller param | OK |
| 12 | Performance | JS pesado (~120kb select2+datepicker) | useForm Inertia | melhor |
| 13 | a11y | bootstrap default | shadcn defaults | OK |
| 14 | Responsividade | row-col bootstrap | grid md/lg | OK |
| 15 | i18n | __() lang keys | PT-BR hardcoded MVP | 🟡 v0.2 |

## Limitações MVP1 (conscientes)

1. **Autocomplete fornecedor reduzido** — Input texto + ID (não busca). v0.2: ContactSearchAutocomplete reutilizar do Sells.
2. **Autocomplete produto reduzido** — Input texto manual. v0.2: ProductSearchAutocomplete.
3. **Sem pagamento embutido** — pagamento V2 (drawer/modal). Foco entrada estoque primeiro.
4. **Sem custom_field_1..4** — v0.2 dentro de `<details>` "Mais opções".
5. **Sem upload document** — v0.2.

## Decisão Wagner — aprova screenshot?

- [ ] Renderiza sem erro com biz=1
- [ ] Permite criar compra mínima (filial + fornecedor_id + 1 item + total)
- [ ] POST `/purchases` aceita FormData e cria `transactions.type='purchase'`
- [ ] Tier 0 preservado (locations só da business)

---

## Modo grade tam×cor (US-COM-005) — comparação adicional

> Consolidado P5 (2026-07-02): incorpora o gate visual do **modo grade** (antes em `Purchase/create-visual-comparison.md`, `last_validated 2026-06-22`). Gate visual ADR 0114/0107 — Wagner aprova o **SCREENSHOT 1280px**, não a tabela. Blueprint Cowork: `prototipo-ui/cowork/Wagner/compras-grade-matrix.jsx`. Status: `pendente-aprovacao-wagner`.

Adiciona um bloco **"Adicionar por grade"** dentro do card "Itens da compra" da `Purchase/Create.tsx`: combobox de produto `variable` → `<GradeMatrixInput>` (matriz tam×cor, Σ linha/coluna/total, teclado Cin7/Lightspeed) → botão "Adicionar à compra" que acumula as células no repeater `linhas` existente. O fluxo manual (buscar texto → "Adicionar item") permanece intacto.

| # | Dimensão | Protótipo (`compras-grade-matrix`) | Implementação Inertia | OK |
|---|---|---|---|---|
| 1 | Layout matriz | linhas=tam, cols=cor, Σ canto | idem (`GradeMatrixInput`) | ☐ |
| 2 | Σ on-the-fly | useMemo por linha/coluna/grand | idem | ☐ |
| 3 | Teclado | Tab/Enter/Esc/setas | idem (handleKeyDown) | ☐ |
| 4 | Célula com valor | destaque visual | input destacado | ☐ |
| 5 | Empty state single | 1 input qty | mode='single' | ☐ |
| 6 | Custo unitário | 1 por modelo | input unitCost | ☐ |
| 7 | Densidade 1280px | cabe sem scroll-x | conferir no smoke | ☐ |
| 8 | Tokens/cor | neutros stone + accent | Tailwind stone + primary | ☐ |
| 9 | Tipografia | tabular-nums | tabular-nums | ☐ |
| 10 | Barra de atalhos | rodapé kbd | rodapé kbd | ☐ |
| 11 | Combobox produto | select mock | `GradeProductCombobox` (real `/purchases/get_products`) | ☐ |
| 12 | Feedback "adicionado" | badge linhas | linhas no repeater + total | ☐ |
| 13 | Acessibilidade | aria-label célula | aria-label célula | ☐ |
| 14 | Integração ao form | payload `{model,lines}` | expande pra `purchases` (POST único) | ☐ |
| 15 | Coerência com a tela | bloco isolado | dentro do card "Itens da compra" | ☐ |

**Divergências conhecidas (aceitas):** visual Tailwind/shadcn (não bundle Cowork denso) — coerência com a própria tela MWART, não com o cockpit `/compras`; `2× clique col-head` (preencher coluna) fica V1.1; quick-fill OCR/paste Excel fora de escopo (V2).

**Aprovação grade:**
- [ ] **F1.5/F2 screenshot 1280px** anexado + `[W2]: approved` (Wagner) — **PENDENTE**
- [ ] **F5 canary biz=4** — Larissa faz 1 entrada por grade cronometrada (meta ≤2min/modelo)

---

## Medição de 2026-11-09 (lote 6 da auditoria de Compras)

> Substitui como estado atual o "aguardando screenshot" acima, que fica como registro de 2026-05-15.

Run [42621542024](https://github.com/wagnerra23/oimpresso.com/actions/runs/42621542024), artifact `paridade-lote-42621542024`, branch descartável `claude/compras-lote6-medir-nao-mergear` (não mergeada). App efêmero do `design-smoke-ci` sobre o `main` em `d1826f8357`, biz=1 fictício, 1280×900, tema escuro real nos dois lados. Em produção não deu: o Chrome não tinha sessão e o staging está 26 dias atrás.

**Veredito: NÃO MEDIDO (2026-11-09).** A sonda rodou e o `design-diff` recusou a comparação em D0: das 24 copies do contrato `purchase-create`, a produção casou 22 e o protótipo 0.

**Causa:** o charter declara `related_prototype: compras-grade-matrix.jsx`, que desenha só o modo grade (`route=cmp-grade`). A tela viva é o formulário inteiro (Dados gerais, Itens, Descontos, Totais, Notas). Comparar uma com a outra mede telas diferentes.

Divergências de forma não foram registradas porque, sem D0, elas não dizem nada.

**O que falta decidir:** se a âncora do formulário é mesmo o protótipo de grade, ou se a tela deve declarar `n/a (herda PT-02)` como o `_nota_fonte` do contrato ainda afirma. Enquanto charter e contrato discordarem, a tela não tem comparação válida contra protótipo. Decisão de âncora é de [W], par a par (§5 2026-08-28).

## Medição de 2026-12-04 — protótipo da Nova compra, temas claro e escuro

O protótipo não desenha o formulário inteiro (`compras-page.jsx` diz que a Nova compra "abre o
formulário em modo foco — fora deste protótipo"). O que existe são duas vistas: `cmp-cards-novos`
(`compras-cards-novos.jsx`, cartões da Nova compra) e `cmp-grade` (bloco de grade). Comparei o que
existe nos dois lados: moldura e título dos cartões, cabeçalho da tabela de itens, cartão Totais e
rótulos dos campos. Produção `/purchases/create` (empresa de teste do time, só leitura) e protótipo
com a mesma função de leitura, janela de 2560 px; **1280 px não medido** (o Chrome não encolhe).

| Vista do protótipo | Produção | Veredito |
|---|---|---|
| Cartão "Itens da compra" e "Totais": título | 11 px, linha 16,5, espaçamento 1,1 px, cinza fixo (`stone-500`) que não muda no tema escuro | igualado neste PR: linha 13,2, espaçamento 0,88 px, cor `--text-mute` nos dois temas |
| Cabeçalho da tabela de itens | espaçamento 1 px, cores fixas `stone` | igualado: 0,08 em, cores do tema |
| Rótulos de "Totais" (Subtotal, Desconto, Impostos, Frete) | cinza apagado | igualado: cor do texto, como no protótipo |
| Rótulos dos campos (Filial, Fornecedor, Data…) | cinza fixo `stone-600` | cor: igual ao protótipo nos dois temas. Tamanho: **11 px** (padrão do sistema, ADR UI-0015; protótipo 12 px, DS 10,5 px em maiúsculas) — o `text-[12px]` da tela nunca teve efeito porque o `.cw-label` vence; mantido 11 px, decisão [W] 2026-12-07 |
| Moldura dos cartões | cantos 12 px (Card compartilhado do sistema) | mantido 12 px, igual às outras telas de formulário (protótipo 6 px, DS 8 px): decisão [W] 2026-12-06 |
| Linhas da tabela de itens | 44 px, 13 px, com campos editáveis | não mudou: no protótipo a linha é texto, sem campo |
| Cartões "Despesas adicionais e anexo", "Prazo, frete e campos da empresa", "Pagamento (opcional)" e "Importar planilha" | não existem | não mudou: comportamento; os PRs #10061, #10070, #10071, #10073, #10074 e #10077 foram fechados sem merge, e dois mexem no total da compra (regra de valor) |
| Cartão "Dados gerais", "Descontos / Impostos / Frete", "Notas adicionais" | existem | sem par no protótipo |
| Bloco "Adicionar por grade" (`cmp-grade`) | — | não medida: a matriz só aparece com um produto com variações escolhido |

Verificação antes do PR: as classes novas foram aplicadas na página de produção e medidas nos dois
temas; título dos cartões 11 px · linha 13,2 · 0,88 px · cor 0.555 (claro) e 0.67 (escuro), igual ao
protótipo. Todas as classes já existiam no CSS de produção.

> **2026-12-28:** a vista `cmp-cards-novos` saiu do protótipo. Os mesmos cartões estão na Nova compra em
> tela cheia (`cmp-nova`, `compras-nova-compra.jsx`), que também desenha Dados gerais, Desconto e frete e
> Notas, com o `data-contract` da produção. A comparação com ela ainda não foi medida.
