---
id: requisitos-estoque-telas-stock-adjustment-index-visual-comparison
tela: stock_adjustment/index
modulo: Inventory / StockAdjustment
tipo: LIST
generated_at: 2026-05-15
generated_by: Agent W2-D
status: aguardando-screenshot-wagner
runbook: memory/requisitos/Estoque/_telas/RUNBOOK-stock-adjustment-index.md
draft_tsx: resources/js/Pages/StockAdjustment/Index.tsx
controller_delta: app/Http/Controllers/StockAdjustmentController.php@indexInertia
# corrigido em 2026-09-09: apontava prototipo-ui/cowork/Wagner/legado/inventario-migracao/,
# que e o relatorio "Migracao Blade -> React" (medido: Blade=67 React=36 · estoque=0 SKU=0
# saldo=0 ajuste=0), nao o desenho desta tela -- casou por homonimo. Alinhado ao main:
# o PR #7079 fez a mesma correcao nos 4 charters. Regiao que desenha esta tela: AbaAjustes (estoque-page.jsx:208).
cowork_source: prototipo-ui/cowork/Wagner/estoque-page.jsx
---

# Visual Comparison — `stock_adjustment/index` (LIST)

## Smoke

```
Blade: /stock-adjustments
Inertia: /stock-adjustments?v=2
```

## Destaques

| Dimensão | Blade legacy | Draft Inertia | Status |
|---|---|---|---|
| Hierarquia | H1 + box-primary | PageHeader + Card | melhor |
| Densidade | DataTables 10 linhas | h-11 ~15 linhas | melhor |
| Filtro location | DataTables filter | select sticky | igual / melhor |
| Tipo pill (normal/abnormal) | label texto | shadcn pill semântico | melhor (abnormal = rose) |
| Recuperado destaque | texto plain | emerald-700 se > 0 | melhor UX |
| Multi-tenant | ✅ business_id | ✅ idem | OK |

## Limitações MVP1
1. Sem update inline (legacy view modal). v0.2.
2. Sem totais agregados footer.

## Medição protótipo × produção — 2026-12-04

Âncora: `prototipo-ui/cowork/Wagner/estoque-page.jsx`, aba Ajustes (rota `est-ajustes`). Contrato D0 casou nos dois lados.

Veredito: **diferente**, 13 diferenças, as mesmas no claro e no escuro.

| O quê | Produção | Protótipo |
|---|---|---|
| Nº de colunas | 9 | 11 |
| Só na produção | Ref. Nº, Filial | — |
| Só no protótipo | — | caixa de seleção, Ajuste, Local, Itens |
| Largura das colunas (`table-layout`) | auto (o conteúdo decide) | fixed |
| Data, valor ajustado, recuperado | fonte normal, 13px | mono, 12px |
| Valor ajustado, peso | 500 | 400 |
| Recuperado e "Lançado por", cor | cor própria | a da linha |
| "Lançado por", tamanho | 12px | 12,5px |
| Ações | alinhada à direita, só ícones | à esquerda, com texto |
| Cabeçalho das colunas | peso 500, espaçamento 1px | peso 600, espaçamento 0,5px |

Como foi medido: a mesma sonda (`node scripts/design/design-diff.mjs --probe --min`) nos dois lados, janela de 1280 px, temas claro e escuro.
Protótipo: `node scripts/design/design-diff-lote.mjs --lado design --tema ambos --tela <Tela>`.
Produção: oimpresso.com, empresa WR2 (biz=1), logado, sonda injetada num quadro de 1280 px.
Comparação: `design-diff.mjs --compare prod.json design.json --check` (produção primeiro).
Os retratos ficaram fora do git: o da produção traz nomes e valores da empresa.

Fora desta tabela, nas 4 telas medidas: o protótipo mostra o menu lateral recolhido (55 px) e 48 px de margem lateral no conteúdo; a produção mostra o menu aberto (249 px) e 24 px. É do layout geral, não desta tela, e fica a classificar.

Pela decisão [W] de 2026-12-03 (US-ESTOQUE-005), no protótipo esta aba virou consulta: o lançamento nasce pendente na Movimentação. Igualar só o visual deixaria a tela com cara nova e comportamento antigo.
