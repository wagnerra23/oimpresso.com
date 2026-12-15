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
| UC-MIG-01 | Tipo do item sai do modelo do Delphi; nome e modelo de lá não são gravados | ✅ importador · 🟡 tirar "Veio do Delphi como" da tela |
| UC-MIG-02 | Tipo chamado de um jeito e com modelo de outro | ❓ |
| UC-MIG-03 | Produto sem tipo no Delphi | ❓ |
| UC-MIG-04 | Decidir por grupo antes da carga, não por aviso | 🟡 |
| UC-MIG-05 | NCM inválido não gera aviso | ✅ |
| UC-MIG-06 | Código antigo: de-para só na carga, não aparece em tela | ✅ |
| UC-MIG-07 | Lista "a conferir" só com o que precisa de gente | 🟡 |
| UC-MIG-08 | Compra ligada ao produto errado | ❓ (fechadas × abertas) |
| UC-MIG-09 | Item de venda/compra cujo produto não existe | ❓ |
| UC-MIG-10 | Estoque inicial | ❓ |
| UC-MIG-11 | Tipo do item na linha da compra | ❓ |
| UC-MIG-12 | Composição, Personalizado e Fórmula | ❓ |

## UC-MIG-01 · Tipo do item pelo modelo, sem guardar a origem
- **Aceite:** o tipo do item sai de `PRODUTO_TIPO.CLASSIFICACAO` (tabela na decisão). O nome e o modelo
  do Delphi não são gravados no produto (`tipo_origem_nome` e `tipo_origem_modelo` ficam vazios).
- **Teste:** `scripts/legacy-migration/tests/test_produto_tipos.py` — `test_cada_modelo_vira_o_tipo_combinado`,
  `test_uc_mig_01_nome_e_modelo_do_delphi_nao_sao_gravados`.
- **Falta:** tirar a linha "Veio do Delphi como" do painel e do Editar (UC-PIDX-56, UC-PEDIT-37). As
  colunas saem do banco depois, numa migration aprovada pelo [W].

## UC-MIG-02 · Nome do tipo diferente do modelo
- **Situação:** no Delphi, o tipo tem um nome livre ("SERVIÇO") e um modelo fixo (`PRODUTO`). O Delphi
  se comporta pelo modelo. No cliente A, 172 produtos ativos estão em um tipo chamado "SERVIÇO" com
  modelo `PRODUTO`.
- **Hoje:** entra pelo modelo (Produto) e cada produto ganha o aviso `tipo_nome_diverge`.
- **Proposta:** o aviso some; quem decide é uma lista feita antes da carga, uma linha por tipo do Delphi
  (UC-MIG-04).

## UC-MIG-03 · Produto sem tipo
- **Medido:** 0 ativos sem tipo em 4 bancos; 1 no cliente A; 751 de 16.688 no banco 5. Nele, 558 deles têm venda (1.221 linhas) e 748 têm compra (807 linhas); 117 foram vendidos desde
  2025. Na linha da venda, o Delphi gravou "PRODUTO" em 1.088 das 1.221; na compra, 802 de 807 estão
  sem tipo.
- **Proposta:** entra como Produto, sem aviso, que é como o Delphi já o tratava na venda.

## UC-MIG-04 · Decisão por grupo antes da carga
- **Aceite:** antes de migrar, uma lista com uma linha por tipo do Delphi (nome, modelo, quantos
  produtos) e o tipo do item escolhido. A carga usa a lista; não grava aviso por produto para o que a
  lista já decidiu.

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
- **Em aberto:** separar compra fechada (só custo histórico) de compra em aberto (ainda vai mexer em
  estoque ao receber).

## UC-MIG-09 · Item cujo produto não existe
- **Hoje (decisão 2A do [W], 2026-12-15):** vai para `itens_historico_texto`, fora de estoque, custo e
  relatório.
- **Revisão da Maiara:** está errado, o valor some dos relatórios por produto. Correção em aberto.

## UC-MIG-10 · Estoque inicial
- **Proposta:** saldo atual por local e custo médio atual, no estoque inicial que o sistema já tem, na
  data da virada; movimentos antigos não são refeitos. Em aberto: saldo negativo.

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
- **Em aberto:** o que fazer sem lista (hoje: Produto com aviso `formula_sem_composicao`).

## Trilha do tempo
- 2026-12-15 · [M+C] nasce com a revisão da Maiara: UC-MIG-01, 05 e 06 decididos e com teste no importador.
