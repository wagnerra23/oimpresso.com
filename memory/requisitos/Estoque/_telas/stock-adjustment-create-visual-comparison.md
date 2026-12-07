---
id: requisitos-estoque-telas-stock-adjustment-create-visual-comparison
tela: stock_adjustment/create
modulo: Inventory / StockAdjustment
tipo: FORM CREATE
generated_at: 2026-05-15
generated_by: Agent W2-D
status: aguardando-screenshot-wagner
runbook: memory/requisitos/Estoque/_telas/RUNBOOK-stock-adjustment-create.md
draft_tsx: resources/js/Pages/StockAdjustment/Create.tsx
controller_delta: app/Http/Controllers/StockAdjustmentController.php@createInertia
# corrigido em 2026-09-09: apontava prototipo-ui/cowork/Wagner/legado/inventario-migracao/,
# que e o relatorio "Migracao Blade -> React" (medido: Blade=67 React=36 · estoque=0 SKU=0
# saldo=0 ajuste=0), nao o desenho desta tela -- casou por homonimo. Alinhado ao main:
# o PR #7079 fez a mesma correcao nos 4 charters. Regiao que desenha esta tela: FormAjuste (estoque-forms.jsx:157).
cowork_source: prototipo-ui/cowork/Wagner/estoque-forms.jsx
---

# Visual Comparison — `stock_adjustment/create` (FORM CREATE)

## Smoke

```
Blade: /stock-adjustments/create
Inertia: /stock-adjustments/create?v=2
```

## Destaques

| Dimensão | Blade legacy | Draft Inertia | Status |
|---|---|---|---|
| Layout | row-col bootstrap | Cards + grid responsivo | melhor |
| Tipo destaque | select plain | select com bg-rose se abnormal | melhor |
| Recuperado vs Total | só visual JS | useMemo + AlertCircle se exceder | melhor UX |
| Perda líquida | n/a (não calculado) | calculado e destacado rose | novo |
| Multi-tenant | ✅ business_id | ✅ idem | OK |

## Limitações MVP1

1. Busca produto = input texto (sem autocomplete API).
2. Sem lot_no picker — `lot_no_line_id` null por enquanto.
3. Sem batch tracking (Fase Inventory ROADMAP F2).

## Decisão Wagner

- [ ] Renderiza biz=1
- [ ] Recuperado > total bloqueia submit
- [ ] POST cria transaction stock_adjustment + decrementa estoque
- [ ] Tier 0 preservado

## Medição protótipo × produção — 2026-12-04

Âncora: `prototipo-ui/cowork/Wagner/estoque-forms.jsx`, FormAjuste (rota `est-ajuste-novo`).

Veredito: **diferente** nos dois temas, medido em 2026-12-07. Mesmo padrão nos dois temas, mudando só as cores.

| Componente | Produção | Protótipo |
|---|---|---|
| Botões Salvar e Cancelar | 32px de altura, fonte 14px, raio 6px, com ícone | 30px, 12,5px, raio 8px, sem ícone |
| Botão Salvar, peso | 500 | 600 |
| Botão Cancelar, cor do texto | escura (a do texto) | apagada (texto secundário) |
| Campo de texto | 30px de altura, fonte 12,5px, raio 5px | 34px, 13px, raio 8px |
| Lista de seleção | 36px, fundo transparente, raio 6px | 34px, fundo preenchido, raio 8px |
| Cartão de seção | respiro 24px em cima e embaixo, sem respiro lateral, 24px entre partes, com sombra | 16px em volta, 12px entre partes, sem sombra |
| Título da seção | peso 500, espaçamento 1,1px | peso 600, espaçamento 0,66px |
| Quantidade | 4 cartões, 4 campos de texto | 3 cartões, 3 campos de texto |

No tema escuro, dois pontos da produção ficam com a cor do tema claro: a borda da lista de seleção (`oklch(0.923 0.003 48.717)` nos dois temas) e o título da seção (`oklch(0.553 0.013 58.071)` nos dois temas). O protótipo troca as duas. É defeito do tema escuro na produção, independente de igualar ao protótipo.

Papéis da sonda (mesmo nome nos dois lados): cartão = `.rounded-xl.border.bg-card` × `.est-form section.est-card`; campos, listas e títulos dentro deles; Salvar = `button[type=submit]` × `.est-form-acoes button:last-child`; Cancelar = botão com seta × `.est-form-acoes button:first-child`. Cada papel mede o primeiro elemento visível.

Rótulo do campo: **não medido**. No protótipo o `<label>` envolve o campo inteiro e o texto é o `span` de dentro; a primeira medição pegou a caixa toda e a nova medição com o seletor certo não estabilizou (DOM em movimento) em nenhuma tentativa.

Como foi medido: a mesma sonda (`node scripts/design/design-diff.mjs --probe --min`) nos dois lados, janela de 1280 px, temas claro e escuro.
Protótipo: `node scripts/design/design-diff-lote.mjs --lado design --tema ambos --tela <Tela>`.
Produção: oimpresso.com, empresa WR2 (biz=1), logado, sonda injetada num quadro de 1280 px.
Comparação: `design-diff.mjs --compare prod.json design.json --check` (produção primeiro).
Os retratos ficaram fora do git: o da produção traz nomes e valores da empresa.

Fora desta tabela, nas 4 telas medidas: o protótipo mostra o menu lateral recolhido (55 px) e 48 px de margem lateral no conteúdo; a produção mostra o menu aberto (249 px) e 24 px. É do layout geral, não desta tela, e fica a classificar.

Pela decisão [W] de 2026-12-03 (US-ESTOQUE-005), no protótipo esta aba virou consulta: o lançamento nasce pendente na Movimentação. Igualar só o visual deixaria a tela com cara nova e comportamento antigo.
