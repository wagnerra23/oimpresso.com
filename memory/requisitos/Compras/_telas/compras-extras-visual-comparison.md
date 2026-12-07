---
tela: PurchaseOrder/Index · PurchaseRequisition/Index · PurchaseReturn/Index
modulo: Compras
tipo: LIST
generated_at: 2026-12-07
status: medido
prod_url: https://oimpresso.com/purchase-order · /purchase-requisition · /purchase-return
design_ancora: prototipo-ui/cowork/Wagner/compras-extras.jsx (rotas cmp-pedidos · cmp-requisicoes · cmp-devolucoes)
---

# Comparação visual — Pedidos, Requisições e Devoluções de compra

As três telas têm o mesmo protótipo (`compras-extras.jsx`) e as mesmas peças em produção
(cartões de resumo locais + tabela compartilhada `Components/shared/DataTable`), por isso ficam
num registro só.

## Medição de 2026-12-07 — temas claro e escuro

Produção (empresa de teste do time, só leitura; as três telas já em React por essa empresa) e
protótipo com a mesma função de leitura. Devoluções tem 1 linha em produção; Pedidos e Requisições
estão vazias nessa empresa, então só a estrutura e os cartões delas foram comparados. A janela do
Chrome ficou minimizada durante a leitura: **alturas e larguras não valem**; tamanho de fonte, peso,
maiúsculas e cor valem.

| Item | Produção antes | Protótipo | Depois do PR |
|---|---|---|---|
| Caixa de aviso (Devoluções) | cinza, borda neutra, cantos 6 px, texto 14 px | fundo e borda roxos bem claros, cantos 8 px, título 13 px, texto 12,5 px `--text-dim` | igualado |
| Cartões de resumo: moldura | cantos 6 px, folga 16 px, sem fundo | cantos 8 px, folga 10/12 px, fundo `--surface` | igualado |
| Cartões de resumo: rótulo | 14 px, letra normal | 10,5 px, MAIÚSCULAS, 0,06 em, `--text-mute` | igualado |
| Cartões de resumo: número | 24 px | 19 px, negrito | igualado |
| Cartões de resumo: nota | 12 px | 11,5 px, `--text-mute` | igualado |
| Tabela | cabeçalho 12 px peso médio, letra normal, sem fundo; célula 14 px | = Design System (DataGrid): cabeçalho 10 px negrito MAIÚSCULAS com fundo; célula 12,5 px | **não mudou**: tabela compartilhada por 65 telas; decisão [W] 2026-12-07 de tratar à parte |
| Abas das 4 listas de Compras sob o título "Compras" | não existem | existem | não mudou: navegação nova |
| Conteúdo dos cartões (ex.: "Total devolvido", "Total devido") | outros números (ex.: contagem "Recebido") | | não mudou: dado |
| Coluna "Ação" no fim, botão Confortável/Compacto | não existem | existem | não mudou: função nova |
| 1280 px | não medido | | |
