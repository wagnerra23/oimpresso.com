---
modulo: Relatorios
prototipo: prototipo-ui/cowork/Wagner/relatorios-page.jsx (+ relatorios-data.jsx, relatorios-page.css)
medido_em: 2026-12-02
sonda: scripts/design/design-diff.mjs --probe --min (mesma sonda nos dois lados)
---

# Relatórios — protótipo × produção

Inventário do módulo Relatórios. Cada linha fecha como **igual**, **diferente** (com a tabela
medida) ou **fora** (com o motivo). Só se diz "igualado" quando todas as linhas estiverem fechadas
como iguais.

## Como foi medido (2026-12-02)

- **Protótipo:** `prototipo-ui/cowork/Wagner/oimpresso.com.html`, rota `relatorios`. Janela
  1440 px. O lote abriu cada relatório pelo cartão do índice e cada aba pelo controle de abas.
- **Produção:** `https://oimpresso.com/reports/<rota>?tela=nova`, logado, empresa 1. Janela 2560 px.
- **Mesma sonda** nos dois lados (`design-diff.mjs --probe --min`). Os papéis foram declarados por
  nome: `campoFiltro`, `cabecalhoTabela`, `celula` e `botaoPagina`.
- **Leitura da estrutura:** um extrator comum aos dois lados conta período, botões, seleção, coluna
  Ação, ordenação, cartões de resumo, filtros, abas e colunas.
- **Tema:** trocado pelas três marcas (classe `dark` e `data-theme` no `html`, `data-theme` no
  `.cockpit`). Cada tela foi medida nos dois temas.
- **Não comparado:**
  - larguras e posições absolutas, porque as janelas diferem;
  - valores e números, porque o protótipo usa dado de exemplo;
  - colunas que o protótipo esconde atrás da rolagem horizontal (a lista dele é a visível).
- O `--compare` do dono não rodou. O resultado da produção só sai do Chrome em pedaços, então as
  tabelas abaixo foram montadas das duas saídas da sonda, campo a campo.

## Achado de escopo: o que o usuário vê hoje

Sem `?tela=nova`, quase todo relatório ainda abre a **tela Blade**. Só **Compras e vendas** e
**Despesas** abrem a React por padrão (`ReportController.php:236` e `:1527`). A comparação é contra
a tela React, que é a que substitui a Blade.

## Inventário

| # | Relatório (protótipo) | Tela em produção | Veredito |
|---|---|---|---|
| 1 | Índice com busca e grupos | — | **não existe na produção** (construir é decisão [W]). O protótipo do índice segue o DS desde 2026-12-03 (§I) |
| 2 | Lucros e perdas | `Relatorios/LucroPrejuizo` | **diferente** (§A, §D) |
| 2b | Lucros e perdas, abas "Por …" | `Relatorios/LucroAbas` (`/reports/get-profit/{aba}`) | **diferente** (§A, §D) |
| 3 | Compras e vendas | `Relatorios/CompraVenda` | **diferente** (§A, §E) |
| 4 | Pagamentos de venda | `Relatorios/PagamentosVenda` | **diferente** (§A, §F) |
| 5 | Pagamentos de compra | `Relatorios/PagamentosCompra` | **diferente** (§A, §F) |
| 6 | Despesas | `Relatorios/Despesas` | **diferente** (§A, §F) |
| 7 | Caixa (registro) | `Relatorios/Caixa` | ver [`Sells/Caixa-r1-visual-comparison.md`](../Sells/Caixa-r1-visual-comparison.md) |
| 8 | Clientes e fornecedores | `Relatorios/Contatos` | **diferente** (§A, §F) |
| 9 | Grupos de clientes | `Relatorios/GruposClientes` | **diferente** (§A, §F) |
| 10 | Atendentes | `Relatorios/ItensPorAtendente` + `Mesas` | **diferente** (§A, §F) |
| 11 | Estoque | `Relatorios/Estoque` | **diferente** (§A, §B) |
| 12 | Lotes | `Relatorios/Lotes` | **diferente** (§A, §F, §G) |
| 13 | Vencimento de estoque | `Relatorios/Validade` | **diferente** (§A, §F, §G) |
| 14 | Compras por produto | `Relatorios/ComprasProduto` | **diferente** (§A, §F) |
| 15 | Vendas por produto, aba Por venda | `Relatorios/VendasProduto` | **diferente** (§A, §C) |
| 15b | Vendas por produto, aba Por lote | `Relatorios/VendasComCompra` | **diferente** (§A, §C) |
| 15c | Vendas por produto, aba Por produto | `Relatorios/VendasAgrupado` | **diferente** (§A, §C) |
| 16 | Fiscal | `Relatorios/Impostos` | **diferente** (§A, §F) |
| 16b | Produtos em tendência | `Relatorios/Tendencia` | **diferente** (§A, §H) |
| 17 | Agente comercial | `Report/SalesRepresentative` | fora: Blade por padrão desde 2026-10-09, âncora é `comissoes-page.jsx` |
| 18–23 | Vendas · Compras · Detalhes de estoque · Ajustes de estoque · Itens · Registro de atividade | Blade (`view('report.*')`) | fora: ainda sem tela React (migração MWART, não ajuste) |
| 24–27 | Gráfica: m² · sobra de bobina · lucro por OS · retrabalho | — | fora: telas novas, decisão [W] (charter) |

Nenhuma das 18 telas React medidas está igual ao protótipo. As diferenças de §A se repetem em
todas: são do componente de tabela e da barra de filtros, não de cada tela.

## §A — Diferenças comuns a todas as telas medidas

O protótipo monta a tabela com o `DataTablePro` do Design System. Nesses pontos **protótipo e DS
concordam**, e a diferença é só da produção.

**Tema claro**, idêntico nas 18 telas de cada lado:

| Elemento | Propriedade | Produção | Protótipo (= DS) |
|---|---|---|---|
| Título | tamanho · peso · cor | 22 px · 600 · `oklch(0.22 0.01 80)` | igual |
| Cabeçalho da tabela | tamanho · peso · espaçamento | 12 px · 600 · 0,6 px | 10 px · 600 · 0,5 px |
| | fundo (no `thead`) · cor do texto | `oklch(0.97 0.004 90)` · `oklch(0.55 0.012 90)` | `oklch(0.965 0.004 90)` · `oklch(0.555 0.01 80)` — praticamente igual |
| | padding | 8 px 12 px (algumas telas 8 px 16 px) | 7 px 10 px |
| | ordenação por coluna | não tem | todas as colunas (↕) |
| Célula | tamanho | 14 px (código, SKU e ref. 12 px) | 12,5 px |
| | fonte dos números | IBM Plex **Mono** | IBM Plex Sans, `tabular-nums` — **aqui protótipo e DS divergiam**; corrigido no protótipo em 2026-12-03 (§I) |
| | padding | 8 px 12 px (algumas 8 px 16 px) | 5 px 10 px |
| Campo de filtro | altura · tamanho · raio | 30 px · 12,5 px · 5 px | 34 px · 13 px · 8 px |
| | rótulo | só o texto dentro ("Todos os locais") | rótulo em caixa alta acima (10,5 px · 600) |
| Período | forma | dois campos de data | Dia / Semana / Mês + De / Até |
| Paginação | altura · tamanho · raio | 32 px · 14 px · 6 px | 28 px · 12,5 px · 8 px |
| | forma | Anterior / Próxima + "Página 1 de 5 · 106 registros" | números de página + "1 – 10 de 24" |
| Totais | tamanho | 13,5 px Mono | 13,5 px Mono — igual |

> **Corrigido em 2026-12-03 nas 8 telas do grupo Estoque** ([#11827](https://github.com/wagnerra23/oimpresso.com/pull/11827)):
> Estoque, Lotes, Vencimento, Compras por produto, Vendas por produto (as 3 leituras) e Produtos em
> tendência. Medido em produção depois do deploy, nos dois temas: cabeçalho 10 px · 600 · 0,5 px ·
> padding 7/10; célula 12,5 px · padding 5/10; números e SKU em Mono 12 px. Agora **igual** ao DS
> nessas linhas. A fonte dos números segue Mono (Manual). Campo de filtro, período, paginação e as
> peças ausentes continuam como na tabela acima.
>
> **Corrigido em 2026-12-03 nas outras 9 telas** ([#11877](https://github.com/wagnerra23/oimpresso.com/pull/11877)):
> Clientes e fornecedores, Despesas, Grupos de clientes, Fiscal, Atendentes, Mesas, Pagamentos de compra,
> Pagamentos de venda e Lucros por aba. Medido em produção depois do deploy, nos dois temas: cabeçalho
> 10 px · padding 7/10 nas 9. Célula com dado 12,5 px · padding 5/10 e números em Mono 12 px em Clientes
> e fornecedores, Grupos de clientes, Lucros por aba e nos dois Pagamentos. Em Despesas, Fiscal,
> Atendentes e Mesas a empresa medida não tinha linhas no período, então só o cabeçalho foi medido
> (a célula com dado ficou **não medida**). Com isso, todas as telas de relatório com tabela estão na
> medida do DS, menos o Caixa (comparação própria em `Sells/`).

> **Fonte dos números: protótipo × DS divergem.** O Manual de Identidade
> (`memory/requisitos/_DesignSystem/MANUAL-IDENTIDADE.md:53`) manda IBM Plex **Mono** em números,
> SKU e códigos. O `DataGrid` do DS (o `DataTablePro` é apelido dele) oferece isso por coluna
> (`mono`, 12 px). O protótipo de Relatórios não marca nenhuma coluna como `mono`, e a produção
> segue o Manual. Qual seguir é decisão do dono, antes de qualquer correção.
>
> **Decidido em 2026-12-03 ([W]): vale o DS.** O protótipo passou a marcar `mono` nas colunas de
> número, SKU e código (§I). Data e texto seguem em Sans, como nas 17 telas em produção.

**Peças que o protótipo tem em todas as telas com tabela e a produção não tem em nenhuma:**

- Botões **Aplicar filtros** e **Reapurar** (na produção o filtro aplica ao mudar)
- Barra da tabela: contagem de linhas apuradas, densidade Confortável / Compacto, **Colunas n/m**,
  **CSV**, **PDF** e **Imprimir**
- Coluna de seleção (checkbox) e coluna **Ação** com menu. A exceção é Despesas e Grupos de
  clientes, que no protótipo também não têm Ação
- Voltar para "Relatórios" e a nota com o blade de origem

**Tema escuro**, idêntico nas 18 telas de cada lado:

| Elemento | Produção | Protótipo |
|---|---|---|
| Título, célula | `oklch(0.94 0.005 90)` | igual |
| Cartão: fundo · borda | `oklch(0.3 0.008 240)` · `oklch(0.34 0.008 240)` | igual |
| Campo de filtro: fundo · texto · borda | `0.3` · `0.94` · `0.34` | igual |
| Cabeçalho da tabela: cor · fundo (no `thead`) | `oklch(0.74 0.008 240)` · `oklch(0.235 0.01 240)` | `oklch(0.67 0.005 90)` · `oklch(0.23 0.006 240)` |
| Borda entre linhas | `oklch(0.34 0.008 240)` | `oklch(0.31 0.008 240)` |

> Correção de 2026-12-02 (segunda): a versão anterior dizia que o cabeçalho da tabela da produção
> não tinha fundo. A sonda tinha medido o `th` e o `tr`, que são transparentes. O fundo fica no
> `thead` (`bg-muted`, presente nas 18 tabelas), e é praticamente igual ao do protótipo nos dois
> temas. No escuro, a diferença que sobra no cabeçalho é a cor do texto.

> Correção da primeira versão deste arquivo: ela dizia que, no escuro, a borda do campo de filtro
> do protótipo ficava clara. Era a transição de tema ainda em curso no momento da leitura. Medida
> depois de a transição terminar, a borda é `oklch(0.34 0.008 240)`, igual à produção.

**Estado vazio:** em Despesas, Atendentes, Mesas e Fiscal, a produção (empresa 1) não tinha linhas
no período. A mensagem aparece centralizada, em `oklch(0.55 0.012 90)` no claro e
`oklch(0.74 0.008 240)` no escuro. O protótipo sempre tem dado de exemplo, então o estado vazio
dele não foi visto.

## §B — Estoque

| Item | Produção | Protótipo |
|---|---|---|
| Cartões de resumo | não tem | 4: estoque final (compra) · estoque final (venda) · lucro potencial · margem (22 px) |
| Filtros | local · categoria · marca · unidade | + **subcategoria** (o charter da produção declara esta falta) |
| Rótulos de coluna | "Preço de venda", "Estoque", "Valor (compra)", "Vendido" | "Preço de venda unit.", "Estoque atual", "Valor de estoque (custo)", "Total vendido" |

## §C — Vendas por produto

| Item | Produção | Protótipo |
|---|---|---|
| As 3 leituras | 3 telas separadas | 3 abas na mesma tela: Por venda · Por lote · Por produto |
| Filtros | cliente · grupo · local · categoria · marca + datas | + **produto** e **faixa de hora** |
| Por venda: colunas | Produto, SKU, Cliente, **Venda**, Data, Qtd., Preço unit., Desconto, Imposto, Preço c/ imposto, **Subtotal**, **Pagamento** | + **ID do contato**, **Nº da fatura**; "Total" no lugar de "Subtotal"; "Forma de pgto." |
| Por lote: colunas | Produto, SKU, Cliente, Venda, Data, **Compra**, **Lote**, Fornecedor, Qtd. | iguais em conteúdo; rótulos "Nº da fatura", "Ref. da compra", "Nº do lote" |
| Por produto: colunas | Produto, SKU, **Data**, Estoque atual, **Qtd. vendida**, **Subtotal** | "Última venda", "Total vendido", "Total" |

## §D — Lucros e perdas

| Item | Produção | Protótipo |
|---|---|---|
| Quebras (produto, categoria, marca, local, fatura, data, cliente, dia da semana) | tela separada `LucroAbas`, aba escolhida num campo de seleção ("Por produto") | abas abaixo do resumo, na mesma tela |
| Resumo | 2 blocos ("Saídas e estoque inicial" · "Entradas e estoque final") | "Entradas do período" · "Saídas do período" + fecho de resultado |
| Rótulos das linhas | ex.: "Total de compras (sem imposto e desconto)", "Pontos de recompensa", "Total da folha de pagamento", "Custo total de produção" | ex.: "Total de compras (s/ imposto e desconto)"; sem pontos, folha e produção |
| Colunas da quebra | Produto, Lucro bruto | igual |

## §E — Compras e vendas

A tela é de resumo, sem tabela, nos dois lados.

| Item | Produção | Protótipo |
|---|---|---|
| Blocos | Compras · Vendas, 4 linhas cada (valores 13,5 px Mono) | igual (13,5 px Mono) |
| Rótulos | "Compras **com** imposto", "Devoluções de compra **com** imposto" | "Compras **c/** imposto", "Devoluções de compra **c/** imposto" |
| Fecho | 2 linhas: "Diferença (vendas − devoluções) − (compras − devoluções)" · "Diferença a receber − a pagar" | 1 linha: "Diferença (vendas − compras)" |
| Filtros | local + datas | local + **cliente** + período |

## §F — Diferenças próprias de cada tela de tabela

| Tela | Filtros (produção → protótipo) | Colunas (produção → protótipo) |
|---|---|---|
| Pagamentos de venda | iguais (cliente, local, grupo, forma) | "Ref." → "Ref. do pagamento"; "Forma" → "Forma de pgto." |
| Pagamentos de compra | iguais (fornecedor, local) | "Ref." → "Ref. do pagamento"; "Forma" → "Forma de pgto." |
| Despesas | iguais (local, categoria) | iguais |
| Clientes e fornecedores | iguais (grupo, tipo, local, contato) | "Devoluções de compra/venda" → "Devolução de compra/venda" |
| Grupos de clientes | iguais (grupo, local) | iguais; o protótipo tem linha de totais, a produção não |
| Atendentes | iguais (atendente, local) | produção mostra itens (Data, Venda, Atendente, Produto, Qtd., Preço…); protótipo abre na aba **Pedidos** (Data, Nº da fatura, Atendente, Local, Subtotal, Desconto total, Imposto total, Valor total) e tem a aba **Itens do pedido**. "Mesas" é tela separada na produção e não existe no protótipo |
| Lotes | local, categoria, marca, unidade → + **subcategoria** | "Lote" → "Nº do lote"; "Estoque" → "Estoque atual"; "Vendido/Ajustado" → "Total vendido/ajustado"; botão "Rastrear" → menu de Ação |
| Vencimento de estoque | local, categoria, marca, unidade, validade → + **subcategoria**; "Todas as validades" → "Ver estoques" | "Saldo" → "Estoque restante"; "Lote" → "Nº do lote" |
| Compras por produto | fornecedor, local, marca → + **produto** | "Preço unit." → "Preço unit. de compra" |
| Fiscal | tipo de imposto num campo de seleção → **abas** "Imposto de entrada · de saída · em despesas" | "CPF/CNPJ" → "Nº de inscrição"; "Total" → "Valor total"; "Pagamento" → "Forma de pgto."; a produção tem colunas por UF ("Imposto dentro do estado", "SC") que o protótipo não tem; a produção tem cartão "Imposto de saída menos imposto de entrada" no topo |

## §G — Menu da linha, gaveta e modal

| Peça | Produção | Protótipo |
|---|---|---|
| Menu da linha (Lotes) | não tem; botão "Rastrear" na linha (24 px · 12 px · raio 6 px) | botão de menu (32 px · 13 px · raio 6 px) com "Ver produto"; menu com raio 10 px, itens 13 px × 30 px |
| Gaveta (Lotes) | "Rastreio do lote": 512 px, título 16 px, mostra recebimento, saldo e as frações usadas em OS | "Detalhe da linha": 480 px, título 17 px, mostra os valores da linha, a origem e "Ver produto" |
| Menu da linha (Vencimento) | não tem | "Editar validade" · "Ver produto" |
| Modal de validade | não tem | 420 px, raio 12 px, um campo de data (34 px), Cancelar / Salvar |

A gaveta da produção e a do protótipo **não são a mesma coisa**. A da produção rastreia o lote em
OS (recurso de gráfica que o protótipo não desenha). A do protótipo é um detalhe genérico da linha.

## §H — Produtos em tendência

Medida em 2026-12-02, depois das outras: ela tinha ficado fora da primeira versão do inventário.

| Item | Produção | Protótipo |
|---|---|---|
| Gráfico | não tem | painel "Top 5 produtos do período — unidades vendidas" acima da tabela |
| Filtros | local, categoria, marca, unidade, tipo + datas + campo numérico | + **subcategoria**; "Nº de produtos" e "Tipo de produto" com rótulo |
| Colunas | Produto, SKU, Total vendido | + **Categoria** e **Total vendido (R$)** |
| Tabela, campos e cores | iguais às de §A nos dois temas | iguais às de §A |

## §I — Protótipo × Design System (2026-12-03)

Decisão [W] de 2026-12-03: quando o protótipo diverge do DS, **vale o DS**, e o protótipo é
corrigido antes de qualquer peça dele subir para produção. Nesta data o protótipo de Relatórios
passou a seguir o DS nos pontos abaixo. Medido no protótipo renderizado
(`oimpresso.com.html`, rota `relatorios`, tema escuro, 1440 px), lendo o estilo calculado.

| # | Ponto | Antes | Agora (medido) |
|---|---|---|---|
| 1 | Índice, caixa de busca | `.rel-busca` desenhada à parte, cantos de 6 px | `SearchInput` do DS: cantos 8 px, 13 px, lupa e atalho `/` do próprio componente |
| 2 | Índice, etiquetas dos cartões | `.rel-tag` desenhada à parte | `TagChip` do DS: pílula, 10,5 px, minúsculas (`módulo restaurante` sai em minúsculas, como o DS manda) |
| 3 | Fonte dos números nas tabelas | nenhuma coluna `mono`: tudo em IBM Plex Sans 12,5 px | colunas de dinheiro, quantidade, %, SKU e código em IBM Plex Mono 12 px (o `mono` do `DataGrid`); texto e data seguem em Sans 12,5 px. Conferido no Estoque: SKU e as 8 colunas de número em Mono |
| 4 | Cartão do índice | só variáveis do DS, mas o título e as etiquetas saíam em **Arial** (o cartão é `<button>` e não herdava a fonte) | IBM Plex Sans (`font:inherit`). O desenho fica: **o DS não tem componente de cartão genérico** — falta registrada para o DS |

**Mapa estático** (cor escrita à mão, `font-size` em px, `style={{`) dos três arquivos do módulo:

- `relatorios-page.jsx` e `relatorios-data.jsx`: nenhum `style={{`, nenhuma cor e nenhum tamanho em px.
- `relatorios-page.css`: as duas sombras com `rgba(...)` passaram para `var(--shadow-pop)`, e o
  texto branco do botão principal (`#fff`) para `var(--accent-fg)` (no tema escuro o DS pede texto
  escuro sobre o acento). Nenhum `font-size` em px. As únicas cores fixas que ficam são as do
  `@media print`, de propósito: papel branco, senão o tema escuro sairia preto na impressão.
- `node scripts/design/ds-guard.mjs` nos três arquivos: limpo.

**Trocados em 2026-12-03 depois do "sim" do [W]:** as três peças que o DS já tinha.

| Peça do protótipo | Agora | Medido |
|---|---|---|
| `.rel-btn` e `.rel-voltar` (Aplicar filtros, Reapurar, Colunas, CSV, PDF, Imprimir, Relatórios, Limpar filtros/tudo, rodapés da gaveta e do modal) | `Button` do DS, `size="sm"`, `primary` onde era o botão principal | 26 px de altura, cantos 8 px, 12 px |
| `.rel-chip` (barra "Filtrando por") | `FilterChip` do DS | pílula de 24 px; o ✕ remove o filtro e a barra some |
| `.rel-colvis` (menu de colunas) | `ColumnManager` do DS num `Modal`, como na lista de Vendas | "Colunas 13/18" no Estoque; ligar "Campo personalizado 1" vira "14/18" e a coluna entra na tabela; a escolha fica salva |

Duas consequências, ambas do DS:

- O `ColumnManager` também **reordena** colunas, o que o menu antigo não fazia. A preferência
  salva passou a ser a lista ordenada (chave `oimpresso.rel.cols.v2.*`); quem tinha a antiga
  volta ao padrão uma vez.
- O `FilterChip` não tem estado "sem efeito". O filtro que só recorta no servidor perdeu a borda
  tracejada e passa a mostrar "· só no servidor" no valor (o aviso ao passar o mouse continua).

Com isso o protótipo de Relatórios segue o DS em todos os pontos medidos. O que não tem
componente no DS (cartão do índice, painéis de resumo, barra da tabela) continua desenhado no
`relatorios-page.css`, só com variáveis do DS.
