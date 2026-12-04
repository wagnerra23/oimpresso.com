---
id: requisitos-estoque-telas-stock-transfer-create-visual-comparison
tela: stock_transfers/create
modulo: Inventory / StockTransfer
tipo: FORM CREATE
generated_at: 2026-05-15
generated_by: Agent W2-D
status: aguardando-screenshot-wagner
runbook: memory/requisitos/Estoque/_telas/RUNBOOK-stock-transfer-create.md
draft_tsx: resources/js/Pages/StockTransfer/Create.tsx
controller_delta: app/Http/Controllers/StockTransferController.php@createInertia
# corrigido em 2026-09-09: apontava prototipo-ui/cowork/Wagner/legado/inventario-migracao/,
# que e o relatorio "Migracao Blade -> React" (medido: Blade=67 React=36 · estoque=0 SKU=0
# saldo=0 ajuste=0), nao o desenho desta tela -- casou por homonimo. Alinhado ao main:
# o PR #7079 fez a mesma correcao nos 4 charters. Regiao que desenha esta tela: FormTransferencia (estoque-forms.jsx:253).
cowork_source: prototipo-ui/cowork/Wagner/estoque-forms.jsx
---

# Visual Comparison — `stock_transfers/create` (FORM CREATE)

## Smoke

```
Blade legacy: /stock-transfers/create
Inertia novo: /stock-transfers/create?v=2
```

## Destaques

| Dimensão | Blade legacy | Draft Inertia | Status |
|---|---|---|---|
| Origem→Destino | 2 selects soltos col-6 | Bloco destacado + validação inline R-XFER-004 | melhor |
| Validação origem≠destino | só server-side | client (button disabled) + server | melhor UX |
| Itens repeater | jQuery + manual sum | React useMemo subtotal | igual / melhor |
| view_purchase_price | esconde via CSS class | esconde via condicional JSX | melhor |
| Multi-tenant | ✅ business_locations já filtrado | ✅ idem (param do create()) | OK |

## Limitações MVP1

1. Busca produto = input texto (sem autocomplete API real).
2. Sem lot_number / batch tracking (Fase Inventory ROADMAP).
3. Sem "mark in transit / completed" toggle (status muda via select).

## Decisão Wagner

- [ ] Renderiza biz=1
- [ ] Origem≠Destino bloqueia submit visualmente
- [ ] POST cria 2 transactions (origem sell_transfer + destino purchase) sem erro
- [ ] Tier 0 preservado

## Medição protótipo × produção — 2026-12-04

Âncora: `prototipo-ui/cowork/Wagner/estoque-forms.jsx`, FormTransferencia (rota `est-transferencia-nova`).

Veredito: **não medida** além do título. O título é igual (22px, peso 600, mesma cor) nos dois temas. Campos e botões não foram comparados porque a sonda não tem os papéis desta tela declarados (`governance/design/targets/roles/StockTransfer--Create.json` não existe); o "0 diferenças" do comparador vale só para o título.

A edição (`StockTransfer/Edit`) não foi medida: não existe tela correspondente no protótipo.

Como foi medido: a mesma sonda (`node scripts/design/design-diff.mjs --probe --min`) nos dois lados, janela de 1280 px, temas claro e escuro.
Protótipo: `node scripts/design/design-diff-lote.mjs --lado design --tema ambos --tela <Tela>`.
Produção: oimpresso.com, empresa WR2 (biz=1), logado, sonda injetada num quadro de 1280 px.
Comparação: `design-diff.mjs --compare prod.json design.json --check` (produção primeiro).
Os retratos ficaram fora do git: o da produção traz nomes e valores da empresa.

Fora desta tabela, nas 4 telas medidas: o protótipo mostra o menu lateral recolhido (55 px) e 48 px de margem lateral no conteúdo; a produção mostra o menu aberto (249 px) e 24 px. É do layout geral, não desta tela, e fica a classificar.

Pela decisão [W] de 2026-12-03 (US-ESTOQUE-005), no protótipo esta aba virou consulta: o lançamento nasce pendente na Movimentação. Igualar só o visual deixaria a tela com cara nova e comportamento antigo.
