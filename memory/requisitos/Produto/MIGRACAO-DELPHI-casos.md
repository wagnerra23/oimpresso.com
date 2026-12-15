---
title: "Casos de uso da migração de produtos e compras do Delphi"
owner: maiara
date: "2026-12-15"
parent_module: Produto
fonte: memory/decisions/proposals/2026-12-14-migracao-delphi-produtos-e-compras-decisao-w.md
---

# Casos de uso da migração do Delphi

Revisão da Maiara em 2026-12-15 sobre as 5 regras aceitas pelo [W] em 2026-12-14
([decisão](../../decisions/proposals/2026-12-14-migracao-delphi-produtos-e-compras-decisao-w.md)).
Princípio: não levar lixo para o oimpresso. O que se decide por grupo é decidido antes da carga; aviso
"a conferir" só para o que precisa de alguém olhar item por item.

**Status:** ✅ decidido e com teste · 🟡 decidido, falta código · ❓ em aberto (falta resposta ou [W]).

Números: cópias de 5 bancos de clientes (bancos 1 a 5) lidas só com SELECT em 2026-12-15 e apagadas;
o cliente A é o mesmo da decisão de 2026-12-14. Os nomes ficam fora porque este repositório é público.

| UC | O quê | Status |
|---|---|---|
| UC-MIG-01 | Tipo do item sai do modelo do Delphi; o nome e o modelo de lá não vão para o produto | ✅ tipo pelo modelo · ❓ não guardar a origem (aguarda a Maiara) |
| UC-MIG-02 | Tipo chamado de um jeito e com modelo de outro | ✅ |
| UC-MIG-03 | Produto sem tipo no Delphi | ✅ |
| UC-MIG-04 | Corrigir no Delphi antes da carga, não por aviso | ✅ (é o UC-MIG-02) |
| UC-MIG-05 | NCM inválido não gera aviso | ✅ |
| UC-MIG-06 | Código antigo: de-para só na carga, não aparece em tela | ✅ |
| UC-MIG-07 | Lista "a conferir" só com o que precisa de gente | 🟡 |
| UC-MIG-08 | Compra ligada ao produto errado | 🟡 abertas na conferência (tela ainda não existe) |
| UC-MIG-09 | Item de venda/compra cujo produto não existe | ❓ |
| UC-MIG-10 | Estoque inicial | ❓ |
| UC-MIG-11 | Tipo do item na linha da compra | ❓ |
| UC-MIG-12 | Composição, Personalizado e Fórmula | 🟡 aviso fica; falta levar até a Fabricação |

## UC-MIG-01 · Tipo do item pelo modelo, sem guardar a origem no produto

**Status:** ✅ o tipo do item sai do modelo · ❓ não guardar o nome e o modelo do Delphi (proposta deste
PR, aguarda a decisão da Maiara).

### O que são os três dados
No Delphi, cada produto aponta para um tipo (`PRODUTO.CODPRODUTO_TIPO` → `PRODUTO_TIPO`). O tipo tem:

| Dado no Delphi | Exemplo | Vai para o oimpresso como |
|---|---|---|
| Nome livre (`PRODUTO_TIPO.DESCRICAO`), digitado pelo cliente | "SERVIÇO", "Insumos" | `products.tipo_origem_nome` |
| Modelo fixo (`PRODUTO_TIPO.CLASSIFICACAO`), que o Delphi usa para se comportar | `PRODUTO`, `MATERIAPRIMA` | `products.tipo_origem_modelo` |
| — | — | `products.tipo_item` (Produto, Serviço, Matéria-prima, Uso e consumo, Patrimônio), **calculado pelo modelo** |

O **Tipo do item** é o dado que o oimpresso usa. Ele é sempre gravado e não muda com este caso.
A dúvida é só sobre as duas colunas de origem, que copiam o texto do Delphi.

### Regra proposta
- **Dado** um produto do Delphi com tipo "SERVIÇO" e modelo `PRODUTO` · **Quando** a carga roda ·
  **Então** o produto fica com Tipo do item = Produto, e `tipo_origem_nome`/`tipo_origem_modelo`
  ficam vazios.
- **Dado** um tipo cujo modelo o importador não conhece (ou banco sem `CLASSIFICACAO`) · **Então** o
  Tipo do item fica vazio, e o nome e o modelo do Delphi ficam no detalhe do aviso `sem_tipo`
  ("Tipo no Delphi: X; modelo: Y"), para quem for conferir.
- **Dado** um produto que já tem a origem gravada (por exemplo, pelo `import-produtos.py` do #12524)
  · **Quando** o importador de tipos roda de novo · **Então** a origem fica como está: o importador
  não grava nem apaga essas colunas.

### Por que não guardar
- A Maiara (2026-12-15) disse que a linha "Veio do Delphi como" não é útil depois da migração.
- O nome que importa para corrigir o cadastro (tipo chamado de um jeito e com modelo de outro) é
  tratado **antes** da carga, pela lista do dry-run (UC-MIG-02), e não por produto.
- Quando o tipo não pôde ser decidido, a informação não se perde: fica no aviso `sem_tipo`.

### O que se perde
- Depois da carga, não dá para saber, pelo produto, como ele estava classificado no Delphi (ex.: os
  172 produtos do cliente A que estavam num tipo chamado "SERVIÇO" com modelo `PRODUTO`). Para isso
  seria preciso abrir o banco do Delphi.

### Opções para a Maiara decidir
| | A · guardar e esconder | B · não guardar (este PR) |
|---|---|---|
| Importador | grava `tipo_origem_*`, como no main | não grava |
| Tela "Veio do Delphi como" | sai (PR de tela à parte) | sai (PR de tela à parte); sem dado, a linha já não aparece |
| Banco | colunas ficam, com o texto do Delphi | colunas ficam vazias; tirá-las é migration para o [W] |
| #12524 (produto já nasce com o tipo) | segue como está | precisa deixar de gravar a origem na criação |

Escolhendo A, este PR é fechado sem merge. Escolhendo B, o #12524 tem de ser ajustado antes ou junto.

### Testes
`scripts/legacy-migration/tests/test_produto_tipos.py`:
- `test_cada_modelo_vira_o_tipo_combinado` — o tipo do item sai do modelo (já existia).
- `test_uc_mig_01_tipo_do_item_e_gravado_e_a_origem_nao` — "SERVIÇO"/`PRODUTO` vira Produto e a origem
  fica vazia. Falha com o importador anterior.
- `test_uc_mig_01_tipo_nao_decidido_guarda_nome_e_modelo_no_aviso` — o nome e o modelo ficam no aviso.
- `test_uc_mig_01_recarga_nao_apaga_origem_ja_gravada` — o importador não apaga a origem que já existe.
- `test_banco_sem_o_modelo_nao_adivinha_pelo_nome` — ajustado: a origem fica vazia. Falha com o
  importador anterior.

## UC-MIG-02 · Nome do tipo diferente do modelo
- **Situação:** no Delphi, o tipo tem um nome livre ("SERVIÇO") e um modelo fixo (`PRODUTO`). O Delphi
  se comporta pelo modelo. No cliente A, 172 produtos ativos estão em um tipo chamado "SERVIÇO" com
  modelo `PRODUTO`.
- **Decidido (Maiara 2026-12-15):** corrige antes de migrar. O dry-run do importador lista os tipos cujo
  nome é o de outro modelo, com quantos produtos cada um tem, para o cliente corrigir no Delphi. Na carga
  vale o modelo e o produto não ganha aviso.
- **Teste:** `test_uc_mig_02_nome_de_outro_modelo_nao_gera_aviso_e_sai_na_lista_para_corrigir`.

## UC-MIG-03 · Produto sem tipo
- **Medido:** 0 ativos sem tipo em 4 bancos; 1 no cliente A; 751 de 16.688 no banco 5. Nele, 558 deles têm venda (1.221 linhas) e 748 têm compra (807 linhas); 117 foram vendidos desde
  2025. Na linha da venda, o Delphi gravou "PRODUTO" em 1.088 das 1.221; na compra, 802 de 807 estão
  sem tipo.
- **Decidido (Maiara 2026-12-15, 3A):** entra como Produto, sem aviso, que é como o Delphi já o
  tratava na venda. Tipo com modelo desconhecido continua com o aviso `sem_tipo`.
- **Teste:** `test_uc_mig_03_produto_sem_tipo_entra_como_produto_sem_aviso`.

## UC-MIG-04 · Corrigir antes da carga
- **Aceite:** o que se resolve por grupo é corrigido no Delphi antes de migrar, a partir da lista que o
  dry-run do importador mostra (UC-MIG-02). A carga não grava aviso por produto para isso.

## UC-MIG-05 · NCM inválido não gera aviso
- **Aceite:** produto sem NCM ou com NCM inválido entra sem aviso. Quem cuida disso é o filtro
  "sem NCM válido" da lista de produtos e o NCM em lote (UC-PIDX-42).
- **Teste:** `test_uc_mig_05_ncm_invalido_nao_gera_aviso` e `test_um_aviso_para_cada_motivo`.

## UC-MIG-06 · Código antigo do produto
- **Aceite:** a troca de código registrada no Delphi vira um de-para interno
  (`product_codigos_anteriores`), que a carga das vendas usa para ligar o código antigo ao produto novo
  (`import-venda-itens.py`). Não aparece em tela nem na busca: o PR da tela (#12497) foi fechado.
- **Teste:** `test_uc_mig_06_troca_de_codigo_segue_a_corrente`; `tests/test_import_venda_itens.py`.

## UC-MIG-07 · Lista "a conferir"
- **Aceite:** o produto só entra na lista com um aviso que precisa de alguém olhar item por item:
  compra ligada ao produto errado, Fórmula sem lista de materiais, unidade de compra diferente, código do
  fornecedor repetido, era variação, produto sem descrição.

## UC-MIG-08 · Compra ligada ao produto errado
- **Decidido:** vem como está, com aviso, e a pessoa confirma vendo o antes e o depois.
- **Decidido (Maiara 2026-12-15):** compra fechada não tem mais o que fazer e não ganha aviso. Na compra
  em aberto, o item ligado errado fica pendente na tela de conferência de vínculos, para o responsável
  decidir. É a D-20 do [W] (2026-11-05, `Purchase/Create.casos.md`); essa tela ainda não existe.

## UC-MIG-09 · Item cujo produto não existe
- **Hoje (decisão 2A do [W], 2026-12-15):** vai para `itens_historico_texto`, fora de estoque, custo e
  relatório.
- **Revisão da Maiara:** está errado, o valor some dos relatórios por produto. Correção em aberto.

## UC-MIG-10 · Estoque inicial
- **Hoje (`import-estoque.py`):** o saldo atual do Delphi (`PRODUTO_ESTOQUE`) é escrito direto no saldo do
  produto, com os locais somados num só e o negativo mantido. Não há lançamento de estoque inicial, então
  o histórico do produto começa sem nada que explique o saldo.
- **Proposta:** o mesmo número, lançado como estoque inicial por local, com o custo médio atual, na data
  da virada. Mexe em estoque: regra mestre, aprovação do [W].

## UC-MIG-11 · Tipo do item na linha da compra
- **Medido:** o Delphi grava o tipo em cada item de compra (`NF_ENTRADA_PRODUTOS.CODPRODUTO_TIPO`),
  inclusive no item sem produto cadastrado: banco 1 101 de 316, banco 4 22 de 82, banco 5 129 de
  18.307 (mais 207 sem tipo nenhum). Com produto, o tipo da compra às vezes difere do tipo do produto:
  banco 1 39 de 215 (22 comprados como matéria-prima e cadastrados como produto), banco 5 10.
- **Em aberto:** onde guardar no oimpresso. A linha de compra exige produto, e o item sem produto vai
  para `itens_historico_texto`, que não tem tipo.

## UC-MIG-12 · Composição, Personalizado e Fórmula
- **No Delphi:** Composição é o produto com lista de materiais (`PRODUTO_COMPOSICAO`). Personalizado é
  um produto feito sob encomenda (`PRODUTO.TEM_PERSONALIZADO`, tela `Controller.Produto.Personalizado.pas`,
  que é o cadastro de produto com filtro). Fórmula é nome de tipo, com modelo `PRODUTO`.
- **Decidido ([W] 2026-12-14):** com lista de materiais, vira receita na Fabricação, ligada ao produto.
- **Decidido (Maiara 2026-12-15, 1B):** sem lista, entra como Produto com o aviso
  `formula_sem_composicao`. O produto não aparece sozinho na Fabricação: lá, a receita nasce em
  "Nova receita", buscando o produto.
- **Em aberto:** levar o responsável do aviso até a Fabricação (ex.: botão "Criar receita" no aviso,
  abrindo a Nova receita com o produto já escolhido).

## Trilha do tempo
- 2026-12-15 · [M+C] UC-MIG-01 detalhado em PR próprio: regra proposta (não guardar a origem), o que se perde, opções A e B e testes.
- 2026-12-15 · [M+C] UC-MIG-01: guardar a origem volta a ficar em aberto e sai para um PR próprio; o importador continua gravando, como no main.
- 2026-12-15 · [M+C] segunda revisão da Maiara: UC-MIG-02 e 03 decididos e com teste; 04 vira o 02;
  08 e 12 decididos em parte; 10 descrito como está hoje.
- 2026-12-15 · [M+C] nasce com a revisão da Maiara: UC-MIG-01, 05 e 06 decididos e com teste no importador.
