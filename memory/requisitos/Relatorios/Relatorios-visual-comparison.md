---
modulo: Relatorios
prototipo: prototipo-ui/cowork/Wagner/relatorios-page.jsx (+ relatorios-data.jsx, relatorios-page.css)
medido_em: 2026-12-02
sonda: scripts/design/design-diff.mjs --probe --min (mesma sonda nos dois lados)
---

# Relatórios — protótipo × produção

Inventário do módulo Relatórios. Cada linha fecha como **igual**, **diferente** (com a tabela
medida) ou **não medida** (com o motivo). Só se diz "igualado" com todas as linhas fechadas.

## Como foi medido (2026-12-02)

- **Protótipo:** `prototipo-ui/cowork/Wagner/oimpresso.com.html`, rota `relatorios`, relatório
  aberto por `localStorage["oimpresso.rel.aberto"]`. Janela 1440 px.
- **Produção:** `https://oimpresso.com/reports/<rota>?tela=nova`, logado, empresa 1. Janela 2560 px.
- **Mesma sonda** (`design-diff.mjs --probe --min`) nos dois lados, com papéis declarados por nome
  (`campoFiltro`, `cabecalhoTabela`, `celula`, `botaoPagina`). Tema trocado pelas três marcas
  (classe `dark` e `data-theme` no `html`, `data-theme` no `.cockpit`).
- **Não comparado:** larguras e posições absolutas (as janelas diferem: 1440 × 2560); valores e
  números das tabelas (o protótipo usa dado de exemplo).
- O `--compare` do dono não rodou: o resultado da produção só sai do Chrome em pedaços, então as
  tabelas abaixo foram montadas a partir das duas saídas da sonda, campo a campo.

## Achado de escopo: o que o usuário vê hoje

Sem `?tela=nova`, quase todo relatório ainda abre a **tela Blade**. Só **Compras e vendas** e
**Despesas** abrem a React por padrão (`ReportController.php:236` e `:1527`). A comparação abaixo é
contra a tela React, que é a que substitui a Blade.

## Inventário

| # | Relatório (protótipo) | Tela em produção | Veredito |
|---|---|---|---|
| 1 | Índice com busca e grupos | — | **não existe na produção** (construir é decisão [W]) |
| 2 | Lucros e perdas | `Relatorios/LucroPrejuizo` + `LucroAbas` | **diferente** (§A, §D) |
| 3 | Compras e vendas | `Relatorios/CompraVenda` | não medida (próxima rodada, grupo Financeiro) |
| 4 | Pagamentos de venda | `Relatorios/PagamentosVenda` | não medida (próxima rodada) |
| 5 | Pagamentos de compra | `Relatorios/PagamentosCompra` | não medida (próxima rodada) |
| 6 | Despesas | `Relatorios/Despesas` | não medida (próxima rodada) |
| 7 | Caixa (registro) | `Relatorios/Caixa` | ver [`Sells/Caixa-r1-visual-comparison.md`](../Sells/Caixa-r1-visual-comparison.md) |
| 8 | Clientes e fornecedores | `Relatorios/Contatos` | não medida (próxima rodada, grupo Comercial) |
| 9 | Grupos de clientes | `Relatorios/GruposClientes` | não medida (próxima rodada) |
| 10 | Atendentes | `Relatorios/ItensPorAtendente` + `Mesas` | não medida (próxima rodada) |
| 11 | Estoque | `Relatorios/Estoque` | **diferente** (§A, §B) |
| 12 | Lotes | `Relatorios/Lotes` (+ gaveta de rastreio) | não medida (próxima rodada, grupo Estoque) |
| 13 | Vencimento de estoque | `Relatorios/Validade` (+ modal de validade) | não medida (próxima rodada) |
| 14 | Compras por produto | `Relatorios/ComprasProduto` | não medida (próxima rodada) |
| 15 | Vendas por produto (3 abas) | `Relatorios/VendasProduto` + `VendasComCompra` + `VendasAgrupado` | **diferente** (§A, §C) |
| 16 | Fiscal | `Relatorios/Impostos` | não medida (próxima rodada, grupo Fiscal) |
| 17 | Agente comercial | `Report/SalesRepresentative` | fora: Blade por padrão desde 2026-10-09, âncora é `comissoes-page.jsx` |
| 18–23 | Vendas · Compras · Detalhes de estoque · Ajustes de estoque · Itens · Registro de atividade | Blade (`view('report.*')`) | fora: ainda sem tela React (migração MWART, não ajuste) |
| 24–27 | Gráfica: m² · sobra de bobina · lucro por OS · retrabalho | — | fora: telas novas, decisão [W] (charter) |

## §A — Diferenças comuns às 3 telas medidas (tema claro)

Mesma régua nas três (Estoque, Vendas por produto, Lucros e perdas). O protótipo monta a tabela
com o `DataTablePro` do Design System, então nesses pontos **protótipo e DS concordam** e a
diferença é só da produção.

| Elemento | Propriedade | Produção | Protótipo (= DS) |
|---|---|---|---|
| Título | tamanho · peso · cor | 22 px · 600 · `oklch(0.22 0.01 80)` | igual |
| Cabeçalho da tabela | tamanho · peso · espaçamento | 12 px · 600 · 0,6 px | 10 px · 600 · 0,5 px |
| | fundo | transparente | `oklch(0.965 0.004 90)` |
| | padding | 8 px 12 px | 7 px 10 px |
| | ordenação por coluna | não tem | todas as colunas (↕) |
| Célula da tabela | tamanho | 14 px (código e SKU 12 px) | 12,5 px |
| | fonte dos números | IBM Plex **Mono** | IBM Plex Sans, `tabular-nums` |
| | padding | 8 px 12 px | 5 px 10 px |
| Campo de filtro | altura · tamanho · raio | 30 px · 12,5 px · 5 px | 34 px · 13 px · 8 px |
| | rótulo | só o texto dentro ("Todos os locais") | rótulo em caixa alta acima (10,5 px · 600) |
| Paginação | altura · tamanho · raio | 32 px · 14 px · 6 px | 28 px · 12,5 px · 8 px |
| | forma | Anterior / Próxima + "Página 1 de 5 · 106 registros" | números de página + "1 – 10 de 24" |
| Totais | tamanho | 13,5 px | 13,5 px Mono — igual |

**Peças que o protótipo tem e a produção não**, nas três telas:

- Período: Dia / Semana / Mês + De / Até
- Botões **Aplicar filtros** e **Reapurar**
- Barra da tabela: contagem ("24 linhas apuradas · página 1 de 3"), densidade
  Confortável / Compacto, **Colunas n/m**, **CSV**, **PDF**, **Imprimir**
- Coluna de seleção (checkbox) e coluna **Ação** (menu da linha)
- Voltar para "Relatórios" e a nota com o blade de origem

## §B — Estoque

| Item | Produção | Protótipo |
|---|---|---|
| Cartões de resumo | não tem | 4: estoque final (compra) · estoque final (venda) · lucro potencial · margem (22 px) |
| Filtros | local · categoria · marca · unidade | + **subcategoria** (o charter da produção declara esta falta) |
| Rótulos de coluna | "Preço de venda", "Estoque", "Valor (compra)", "Vendido" | "Preço de venda unit.", "Estoque atual", "Valor de estoque (custo)", "Total vendido" |

**Tema escuro (Estoque):**

| Elemento | Produção | Protótipo |
|---|---|---|
| Fundo da página · cartão · borda | `0.26` · `0.30` · `0.34` (`oklch … 240`) | igual |
| Título, célula, totais | `oklch(0.94 0.005 90)` | igual |
| Cabeçalho da tabela: cor · fundo | `oklch(0.74 0.008 240)` · transparente | `oklch(0.67 0.005 90)` · `oklch(0.23 0.006 240)` |
| Borda entre linhas | `oklch(0.34 0.008 240)` | `oklch(0.31 0.008 240)` |
| Borda do campo de filtro | `oklch(0.34 0.008 240)` | `oklab(0.9 …)`: borda **clara** no escuro. Defeito do protótipo, não da produção |

## §C — Vendas por produto

| Item | Produção | Protótipo |
|---|---|---|
| As 3 leituras | 3 telas separadas (`VendasProduto`, `VendasComCompra`, `VendasAgrupado`) | 3 abas na mesma tela: Por venda · Por lote · Por produto |
| Colunas (aba Por venda) | Produto, SKU, Cliente, **Venda**, Data, Qtd., Preço unit., Desconto, Imposto, Preço c/ imposto, **Subtotal**, **Pagamento** | + **ID do contato**, **Nº da fatura**; "Total" no lugar de "Subtotal"; "Forma de pgto." |
| Filtros | cliente · grupo · local · categoria · marca | + produto e hora; mais período |

## §D — Lucros e perdas

| Item | Produção | Protótipo |
|---|---|---|
| Quebras (produto, categoria, marca, local, fatura, data, cliente, dia da semana) | tela separada `LucroAbas` | abas abaixo do resumo, na mesma tela |
| Resumo | 2 blocos ("Saídas e estoque inicial" · "Entradas e estoque final") | "Entradas do período" · "Saídas do período" + fecho de resultado |
| Rótulos das linhas | ex.: "Total de compras (sem imposto e desconto)", "Pontos de recompensa", "Total da folha de pagamento", "Custo total de produção" | ex.: "Total de compras (s/ imposto e desconto)"; sem pontos, folha e produção |

## Pendências da medição

- Tema escuro de Vendas por produto e Lucros e perdas: não medido.
- 12 relatórios React: não medidos (linhas 3–6, 8–10, 12–14 e 16).
- Gaveta de detalhe, menu da linha e modal de validade: não abertos nesta rodada.
