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
| UC-MIG-01 | Tipo do item sai do modelo do Delphi; guardar ou não o nome e o modelo de lá | ✅ tipo pelo modelo · ❓ guardar a origem (PR próprio) |
| UC-MIG-02 | Tipo chamado de um jeito e com modelo de outro | ✅ |
| UC-MIG-03 | Produto sem tipo no Delphi | ✅ |
| UC-MIG-04 | Corrigir no Delphi antes da carga, não por aviso | ✅ (é o UC-MIG-02) |
| UC-MIG-05 | NCM inválido não gera aviso | ✅ |
| UC-MIG-06 | Código antigo: de-para só na carga, não aparece em tela | ✅ |
| UC-MIG-07 | Lista "a conferir" só com o que precisa de gente | 🟡 |
| UC-MIG-08 | Compra ligada ao produto errado | 🟡 abertas na conferência (tela ainda não existe) |
| UC-MIG-09 | Item de venda/compra cujo produto não existe | ❓ |
| UC-MIG-10 | Estoque inicial | ❓ |
| UC-MIG-11 | Tipo do item na linha da compra | ✅ no item sem produto |
| UC-MIG-12 | Composição, Personalizado e Fórmula | 🟡 aviso fica; falta levar até a Fabricação |
| UC-MIG-13 | Banco do oimpresso desatualizado | ✅ a carga de compras para sem gravar |
| UC-MIG-14 | Item de compra sem produto vira cadastro inativo | 🟡 opção pronta, depende do [W] (troca a 2A) |
| UC-MIG-15 | Item de venda sem produto vira cadastro inativo | 🟡 opção pronta, depende do [W] (troca a 2A) |

## UC-MIG-01 · Tipo do item pelo modelo
- **Aceite:** o tipo do item sai de `PRODUTO_TIPO.CLASSIFICACAO` (tabela na decisão).
- **Teste:** `scripts/legacy-migration/tests/test_produto_tipos.py` — `test_cada_modelo_vira_o_tipo_combinado`.
- **Em aberto:** guardar ou não o nome e o modelo do Delphi no produto (`tipo_origem_nome`,
  `tipo_origem_modelo`). Neste PR o importador continua gravando, como no main. A questão está
  detalhada num PR próprio, a pedido da Maiara (2026-12-15).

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
- **Decidido (Maiara 2026-12-15, opção B):** o tipo vai só no item **sem** produto, que fica como texto
  em `itens_historico_texto`, na coluna nova `tipo_item` (mesmos valores de `products.tipo_item`). Item
  com produto segue o tipo do produto: a linha de compra não ganha campo.
- **Aceite:**
  - O tipo sai do modelo do tipo do item (`CODPRODUTO_TIPO` → `PRODUTO_TIPO.CLASSIFICACAO`): vale o
    modelo, como no UC-MIG-02. Tipo chamado "SERVIÇO" com modelo Produto grava `produto`.
  - Item sem tipo no Delphi entra como Produto, como o produto sem tipo (UC-MIG-03; Maiara
    2026-12-15: "todo produto sem tipo entra como PRODUTO"). Medido: banco 5 tem 207 itens sem
    produto e sem tipo, e nenhum banco tem o texto do tipo na linha sem o código, então não há outra
    fonte. Modelo desconhecido fica vazio, sem adivinhar.
  - A carga mostra quantos itens sem produto vieram com tipo.
- **Relatório:** nenhum relatório lê os itens sem produto hoje (eles só aparecem na própria venda). O
  tipo fica guardado para quando um relatório de compras os incluir (ex.: separar insumo de despesa).
- **Teste:** `scripts/legacy-migration/tests/test_import_compras.py` —
  `test_uc_mig_11_item_sem_produto_guarda_o_tipo_com_que_foi_comprado`. No CI, rodam pelo `tests/Feature/LegacyMigration/ImportadorDelphiPythonTest.php` (lane PHP / Pest (Unit)).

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

## UC-MIG-13 · Banco do oimpresso desatualizado
- **Pedido (Maiara 2026-12-15):** a migração tem que dar certo em qualquer banco. Se o banco do
  oimpresso ainda não recebeu as atualizações que a carga usa, ela não pode seguir pela metade nem
  perder informação calada.
- **Aceite (carga de compras):**
  - Falta a lista de itens sem produto (`itens_historico_texto`) ou a coluna do tipo dela
    (`tipo_item`, UC-MIG-11): a carga para **antes de gravar qualquer coisa**.
  - A mensagem diz o que falta e o que fazer ("rode as migrations antes").
- **Teste:** `scripts/legacy-migration/tests/test_import_compras.py` —
  `test_uc_mig_13_falta_a_coluna_do_tipo_para_sem_gravar_nada`,
  `test_uc_mig_13_falta_a_tabela_para_sem_gravar_nada`. No CI, rodam pelo `tests/Feature/LegacyMigration/ImportadorDelphiPythonTest.php` (lane PHP / Pest (Unit)).

## UC-MIG-14 · Item de compra sem produto vira cadastro inativo
- **Problema (UC-MIG-09):** pela regra atual (2A), o item sem produto fica só como texto. O total da nota
  fica certo, mas os relatórios por produto (compra de produtos, venda de produtos) somam só as linhas
  com produto e ficam menores que a nota.
- **Proposta da Maiara (2026-12-15):** criar um cadastro novo, **inativo**, para o item. Ele entra como
  linha normal da compra e aparece nos relatórios com o próprio nome. Conferido no código: os
  relatórios por produto não deixam o produto inativo de fora.
- **Aceite (carga de compras, opção `--item-sem-produto produto-inativo`):**
  - Item cujo produto não existe no Delphi ganha um cadastro: **inativo** (fora da venda e da compra),
    **sem controle de estoque** (não mexe em saldo), com a descrição do item como nome, a unidade da
    linha e o tipo com que foi comprado (UC-MIG-11, que aqui vai no próprio cadastro).
  - Um cadastro por código do Delphi. Sem código, um por descrição (maiúsculas e minúsculas contam
    como iguais): o mesmo item comprado em várias notas vira um cadastro só.
  - A linha da compra entra normal, com o produto, a quantidade e o preço do Delphi. A lista só de texto
    não é usada.
  - Rodar a carga de novo não cria outro cadastro nem repete a linha.
  - Sem a opção, vale a regra atual (só texto).
- **Para o [W] decidir:** troca a 2A. Se aprovar, a opção vira o padrão, e o tipo na lista de texto
  (UC-MIG-11) deixa de ser necessário na compra. A carga das **vendas** tem a mesma regra (UC-MIG-15). A compra em aberto com item sem produto continua travando a carga (#12526), se essa for a
  decisão dele.
- **Medido:** itens de compra sem produto por banco: 101, 1, 0, 22 e 336.
- **Teste:** `scripts/legacy-migration/tests/test_import_compras.py` —
  `test_uc_mig_14_item_sem_produto_vira_cadastro_inativo_e_linha_normal`,
  `test_uc_mig_14_sem_a_opcao_segue_a_regra_atual_so_texto`. No CI, rodam pelo `tests/Feature/LegacyMigration/ImportadorDelphiPythonTest.php` (lane PHP / Pest (Unit)).

## UC-MIG-15 · Item de venda sem produto vira cadastro inativo
- **Pedido (Maiara 2026-12-15):** o mesmo do UC-MIG-14, na carga das vendas.
- **Achado:** hoje a carga das vendas **pula sem aviso** o item vendido sem código de produto. Ele não
  vira linha nem texto, só entra na contagem "Skipped (sem transaction)" do relatório da carga. Esse
  valor some dos relatórios por produto e também da própria venda no oimpresso.
- **Aceite (carga de vendas, opção `--item-sem-produto produto-inativo`):**
  - A regra é a mesma do UC-MIG-14 e vem do mesmo código (`lib/item_sem_cadastro.py`): cadastro
    inativo e sem estoque, um por código do Delphi ou, sem código, um por descrição.
  - O item sem código de produto **também** ganha cadastro e entra na venda.
  - O cadastro leva o tipo do item na venda (`VENDA_PRODUTO.CODPRODUTO_TIPO`, pelo modelo). Item sem
    tipo entra como Produto.
  - A troca de código registrada continua indo para o produto novo, sem cadastro inativo.
  - A linha entra normal, com quantidade, preço e medidas. Rodar de novo não duplica.
  - Sem a opção, vale a regra atual: o item com código inexistente vira texto, e o item sem código
    continua de fora.
- **Teste:** `scripts/legacy-migration/tests/test_import_venda_itens.py` —
  `test_uc_mig_15_item_sem_produto_vira_cadastro_inativo_e_linha_normal`,
  `test_uc_mig_15_sem_a_opcao_segue_a_regra_atual`. No CI, rodam pelo `tests/Feature/LegacyMigration/ImportadorDelphiPythonTest.php` (lane PHP / Pest (Unit)).

## Trilha do tempo
- 2026-12-15 · [M+C] UC-MIG-15: a mesma opção na carga das vendas; o item vendido sem código deixa de ser pulado com ela.
- 2026-12-15 · [M+C] UC-MIG-14: opção de criar cadastro inativo para o item de compra sem produto (para o [W]).
- 2026-12-15 · [M+C] UC-MIG-13: a carga de compras para sem gravar se o banco do oimpresso estiver desatualizado.
- 2026-12-15 · [M+C] UC-MIG-11 decidido (B) e com teste: coluna `tipo_item` em `itens_historico_texto`.
- 2026-12-15 · [M+C] UC-MIG-01: guardar a origem volta a ficar em aberto e sai para um PR próprio; o importador continua gravando, como no main.
- 2026-12-15 · [M+C] segunda revisão da Maiara: UC-MIG-02 e 03 decididos e com teste; 04 vira o 02;
  08 e 12 decididos em parte; 10 descrito como está hoje.
- 2026-12-15 · [M+C] nasce com a revisão da Maiara: UC-MIG-01, 05 e 06 decididos e com teste no importador.
