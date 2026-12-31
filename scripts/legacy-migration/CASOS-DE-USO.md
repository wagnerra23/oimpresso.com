# Migração do Delphi: regras e casos de uso (produto, compra, venda)

> **O que é:** as regras que a migração Delphi → oimpresso segue no **cadastro de produto**, na
> **compra** e na **venda**, cada uma como caso de uso com o teste que a prova. As regras vêm das
> decisões do [W]; aqui não nasce regra nova. Quando uma regra mudar, mude a decisão e depois esta
> tabela.
>
> **Fontes das regras:**
> - [Produtos e compras: as 5 regras](../../memory/decisions/proposals/2026-12-14-migracao-delphi-produtos-e-compras-decisao-w.md) (aceita, #12388)
> - [Mesmo produto repetido na venda e item sem produto](../../memory/decisions/proposals/2026-12-14-mesmo-produto-repetido-na-venda-decisao-w.md) (aceita, 1A e 2A)
> - Decisões do [W] em 2026-12-15: o tipo do produto é gravado na criação; nota de compra aberta com item sem produto é resolvida no Delphi antes de migrar
> - [Pipeline da migração](../../memory/reference/migracao-officeimpresso-pattern.md) e [ADR 0203](../../memory/decisions/0203-legacy-migration-pipeline-firebird-oimpresso-w29.md)
>
> **Princípio de todas:** o dado vem **como está** no Delphi. O que parecer errado ganha o aviso
> "a conferir", e ninguém corrige por conta própria. **A exceção** é o que não dá para trazer sem
> gerar lixo (nota aberta com item sem produto): esse caso para a migração e é resolvido no Delphi.
>
> **Como rodar os testes Python:** `cd scripts/legacy-migration/tests && python -m unittest`. Eles
> usam SQLite em memória com o schema real do MySQL (`falsos.py`), sem Firebird e sem MySQL.
> No CI, a esteira `legacy-migration-tests.yml` roda todos eles em cada PR que mexe nesta pasta.
> Os testes Pest da tabela rodam nas lanes de Sells e de Estoque.

Legenda do **Teste**: ✅ existe e passa · 🟡 em PR aberto · ❌ sem teste.

## Ordem da migração

O `migrar-tudo.py` roda, nesta ordem:

0. **Conferência das notas de compra abertas.** Se houver item sem produto, para tudo antes de gravar (UC-MIG-CMP-06).
1. Contas bancárias e empresas.
2. Contatos.
3. **Produtos**, inclusive os inativos, e depois o tipo e os avisos.
4. **Vendas** e itens de venda.
5. Financeiro e notas fiscais.
6. Complementos: enriquecimentos, estoque e, por último, **compras**.

## Cliente

| UC | Regra | Teste | |
|---|---|---|---|
| UC-MIG-CLI-01 | Carregar o cadastro de novo não duplica nem sobrescreve cliente | `test_repetir_a_carga.py::test_cadastro_repetido_nao_duplica_e_so_entra_o_novo` · `test_cadastro_que_entrou_por_outra_carga_e_achado_pelo_documento` | ✅ |
| UC-MIG-CLI-02 | Quem entrou sem documento (`PES:<CODIGO>`) e ganhou CPF ou CNPJ no Delphi continua sendo o mesmo cliente, agora com o documento | `test_repetir_a_carga.py::test_quem_ganhou_documento_no_delphi_continua_sendo_o_mesmo_cliente` | ✅ |
| UC-MIG-CLI-03 | Documento digitado diferente no oimpresso, ou cadastro já em dobro, só é avisado no relatório (`conferir:`): a carga não junta nem troca | `test_repetir_a_carga.py::test_documento_digitado_diferente_e_cadastro_ja_em_dobro_so_avisam` | ✅ |
| UC-MIG-CLI-04 | Texto maior que a coluna é cortado no tamanho que o banco diz, e o valor inteiro vai para `cortados-*.csv` no `--output-dir`. Antes, o enriquecimento perdia a linha inteira de quem tinha rua ou segundo telefone comprido | `test_tamanhos.py` | ✅ |

## Cadastro de produto

| UC | Regra | Teste | |
|---|---|---|---|
| UC-MIG-PRD-01 | O `PRODUTO.CODIGO` do Delphi vai para `sku` e para `officeimpresso_codigo`, que é a chave usada pelo estoque, pelas compras e pela conferência | `test_import_produtos.py::test_codigo_do_delphi_vai_tambem_para_officeimpresso_codigo` | ✅ |
| UC-MIG-PRD-02 | O produto inativo entra (itens antigos apontam para ele), mas como inativo e ainda vendável se reativado | `test_import_produtos.py::test_inativo_so_entra_quando_pedido_e_entra_como_inativo` · `test_migrar_tudo_pede_os_inativos` | ✅ |
| UC-MIG-PRD-03 | Rodar de novo não duplica produto, variação nem unidade | `test_import_produtos.py::test_recarga_nao_duplica_nada` · `test_unidades.py::test_recarga_nao_duplica_nada` | ✅ |
| UC-MIG-PRD-04 | Cada grafia de unidade entra como está, só na empresa alvo. "ML" e "ml" são unidades diferentes | `test_unidades.py::test_cada_grafia_de_unidade_como_esta_e_so_na_empresa` · `test_so_fiscal_nao_cria_unidade` | ✅ |
| UC-MIG-PRD-05 | O tipo sai do **modelo** (`PRODUTO.CODPRODUTO_TIPO` → `PRODUTO_TIPO.CLASSIFICACAO`), nunca do nome. Ver a tabela abaixo | `test_produto_tipos.py::test_cada_modelo_vira_o_tipo_combinado` | ✅ |
| UC-MIG-PRD-06 | O tipo é gravado **na criação** do produto. O nome e o modelo do Delphi não vão para o produto (UC-MIG-01) | `test_import_produtos.py::TipoNaCriacao` (#12524) | 🟡 |
| UC-MIG-PRD-07 | Um banco sem `CLASSIFICACAO` ou com modelo fora da lista fica sem tipo, com aviso, sem adivinhar pelo nome | `test_produto_tipos.py::test_banco_sem_o_modelo_nao_adivinha_pelo_nome` · `TipoNaCriacao::test_banco_sem_o_modelo_nao_adivinha_pelo_nome` (#12524) | ✅ / 🟡 |
| UC-MIG-PRD-08 | O que parece errado vem como está, com um aviso "a conferir" por motivo: sem nome, sem NCM, sem tipo, nome que diverge do modelo, fórmula sem lista, variação | `test_produto_tipos.py::test_um_aviso_para_cada_motivo` | ✅ |
| UC-MIG-PRD-09 | Item com nome de serviço e modelo `PRODUTO` continua **produto** (regra 1); bem de consumo vira **uso e consumo** (regra 2) | `test_produto_tipos.py::test_cada_modelo_vira_o_tipo_combinado` | ✅ |
| UC-MIG-PRD-10 | Na recarga, o tipo corrigido e o aviso conferido ficam como estão | `test_produto_tipos.py::test_recarga_respeita_correcao_e_conferencia` · `TipoNaCriacao::test_recarga_nao_troca_o_tipo_que_alguem_corrigiu` (#12524) | ✅ / 🟡 |
| UC-MIG-PRD-11 | A troca de código registrada no Delphi (`HISTORICO`) vira "código anterior", seguindo a corrente A→B→C. Código antigo não vira produto | `test_produto_tipos.py::test_troca_de_codigo_segue_a_corrente` | ✅ |
| UC-MIG-PRD-12 | O saldo inicial é o **saldo atual** de `PRODUTO_ESTOQUE`, não a soma dos movimentos antigos. Saldo zero não desliga o controle ligado à mão | `test_saldo_custo.py::test_saldo_vem_de_produto_estoque_somando_as_linhas` · `test_saldo_zero_na_recarga_nao_desliga_o_controle_ligado_a_mao` · `test_sem_nenhuma_fonte_de_saldo_o_gravado_nao_vira_zero` | ✅ |
| UC-MIG-PRD-17 | A carga só das mudanças (`--delta-since-last-sync`) soma **todas** as linhas do produto que mudou, e a carga cortada por `--limit` não grava produto pela metade | `test_repetir_a_carga.py::test_so_as_mudancas_e_carga_cortada_gravam_o_saldo_do_produto_inteiro` | ✅ |
| UC-MIG-PRD-13 | O custo vem de `CUSTO`, mesmo zerado. Banco antigo sem `CUSTO` segue a ordem anterior | `test_saldo_custo.py::test_custo_vem_de_CUSTO_mesmo_zerado` · `test_banco_antigo_sem_CUSTO_segue_a_ordem_de_antes` | ✅ |
| UC-MIG-PRD-14 | O código do produto no fornecedor só grava o vínculo sem dúvida e avisa o resto. Com código repetido e um só ativo, fica o ativo. A recarga respeita o que foi corrigido | `test_produto_fornecedor.py` (4 testes) | ✅ |
| UC-MIG-PRD-15 | Fórmula, Composição e Personalizado **com** lista de materiais viram receita na Fabricação | — | ❌ |
| UC-MIG-PRD-16 | Fórmula **sem** lista entra como Produto "a conferir" | aviso `formula_sem_composicao` em `test_um_aviso_para_cada_motivo`; a regra ainda espera o [W] (US-PROD-033) | 🟡 |

**Modelo do Delphi → tipo no oimpresso** (fonte única: `lib/produto_tipo.py` a partir do #12524):

| `CLASSIFICACAO` | `tipo_item` |
|---|---|
| `PRODUTO`, `COMPOSICAO`, `PERSONALIZADO`, `VARIACAO` | `produto` |
| `SERVICO` | `servico` |
| `MATERIAPRIMA` | `materia_prima` |
| `USOECONSUMO`, `BEMDECONSUMO` | `uso_consumo` |
| `PATRIMONIO` | `patrimonio` |
| vazio ou fora da lista | vazio, com aviso `sem_tipo` |

## Compra

| UC | Regra | Teste | |
|---|---|---|---|
| UC-MIG-CMP-01 | Toda nota de `NF_ENTRADA` entra **como está**, de qualquer tipo. O tipo vai em `sub_type`. Finalizada → `received`, aberta → `pending`, inativa → `draft` | `test_import_compras.py::test_toda_nota_entra_como_esta_com_tipo_e_situacao` | ✅ |
| UC-MIG-CMP-02 | Item de nota **finalizada** cujo produto não existe vai para `itens_historico_texto`, só como texto (regra 2A). Rodar de novo não duplica. Produto de outra empresa não é usado | `test_import_compras.py::test_item_sem_produto_vai_para_o_historico_e_rodar_de_novo_nao_duplica` | ✅ |
| UC-MIG-CMP-03 | Compra já gravada pela tabela antiga (`NOTA_FISCAL_ENTRADA`) é reaproveitada, não duplicada | `test_import_compras.py::test_compra_gravada_antes_pela_tabela_antiga_e_reaproveitada` | ✅ |
| UC-MIG-CMP-04 | Banco antigo, com os itens ligados à tabela antiga, continua lendo a tabela antiga | `test_import_compras.py::test_banco_com_itens_na_tabela_antiga_continua_lendo_a_antiga` | ✅ |
| UC-MIG-CMP-05 | Nota **aberta** com todos os produtos cadastrados migra como `pending`, com os itens | `test_import_compras.py::test_nota_aberta_com_todos_os_produtos_migra_como_pendente` (#12526) | 🟡 |
| UC-MIG-CMP-06 | Nota **aberta** (sem `DT_FATURAMENTO`, não inativa) com item sem código, ou com código que não existe na `PRODUTO`, **para a migração inteira** antes de gravar qualquer coisa. A lista completa vai para um CSV. Resolve-se no Delphi: vincular o produto, ou faturar ou cancelar a nota | `test_import_compras.py::test_nota_aberta_com_item_sem_produto_bloqueia_e_nao_grava_nada` · `test_so_conferir_nao_grava_e_diz_ok_quando_nao_ha_pendencia` · `test_migrar_tudo.py::test_nota_aberta_sem_produto_para_tudo_antes_de_gravar` (#12526) | 🟡 |
| UC-MIG-CMP-12 | Com `--abertas-sem-produto texto`, escolhido pelo dono, a nota aberta entra como `pending` e o item sem produto fica só como texto. O padrão continua sendo o bloqueio (UC-MIG-CMP-06) | `test_import_compras.py::test_com_a_opcao_texto_a_nota_aberta_entra_pendente_e_o_item_fica_so_texto` · `test_migrar_tudo.py::test_abertas_sem_produto_so_e_repassada_quando_pedida` | ✅ |
| UC-MIG-CMP-07 | Compra ligada ao produto errado (a descrição da nota não bate com o produto) vem como está, marcada "a conferir" (regra 4) | — (US-COM-035) | ❌ |
| UC-MIG-CMP-08 | Um cartão da Jana por empresa resume as compras a conferir, e a Jana não corrige sozinha | — (US-COPI-153) | ❌ |
| UC-MIG-CMP-09 | Nota que não é compra (cotação, solicitação, saída, transferência, devolução, remessa) **não soma como compra recebida** no estoque do Lucro/Prejuízo, nas compras a pagar e no relatório por fornecedor. Hoje entra como `purchase` e os relatórios somam sem olhar `sub_type`. **Falta a decisão do [W]:** fica fora de `purchase`, ou os relatórios passam a filtrar | — | ❌ |
| UC-MIG-CMP-10 | A situação de pagamento da compra vem do Delphi. Hoje toda compra importada fica "a pagar" (`payment_status='due'`), mesmo a já paga | — | ❌ |
| UC-MIG-CMP-11 | Nota sem data de emissão nem de recebimento **não vira compra de hoje**: fica sem data e com aviso "a conferir". Hoje recebe a data da carga e infla o mês corrente | — | ❌ |

## Venda

| UC | Regra | Teste | |
|---|---|---|---|
| UC-MIG-VND-01 | O mesmo produto pode repetir na venda (a mesma lona em duas medidas), e cada linha guarda a sua medida (decisão 1A) | `test_import_venda_itens.py::test_mesmo_produto_em_duas_medidas_vira_duas_linhas_com_as_medidas` · `tests/Feature/Sells/SellsProdutoRepetidoTravaTest.php` | ✅ |
| UC-MIG-VND-02 | A trava barra só o mesmo item do Delphi gravado duas vezes. Rodar de novo atualiza a linha no lugar | `test_import_venda_itens.py::test_rodar_de_novo_atualiza_no_lugar_e_a_medida_segue_presa_a_linha` · `SellsProdutoRepetidoTravaTest.php` ("a trava nova barra o mesmo item do Delphi…") | ✅ |
| UC-MIG-VND-03 | Uma linha de carga antiga sem o código do Delphi é trocada pela linha com código | `test_import_venda_itens.py::test_linha_de_carga_antiga_sem_codigo_sai_e_volta_com_ele` | ✅ |
| UC-MIG-VND-04 | Item cujo produto não existe mais fica só como texto e aparece na venda como "produto não cadastrado" (decisão 2A, UC-VSHOW-28). Item em texto de outra empresa não aparece | `test_import_venda_itens.py::test_produto_que_nao_existe_mais_fica_so_como_texto` · `tests/Feature/Sells/SellsShowItensTextoContratoTest.php` | ✅ |
| UC-MIG-VND-05 | Uma medida que não confere com a quantidade não é gravada, só contada | `test_import_venda_itens.py::test_medida_que_nao_confere_com_a_quantidade_nao_e_gravada_e_e_contada` | ✅ |
| UC-MIG-VND-06 | O mesmo produto em duas linhas reserva a soma das duas no estoque | `tests/Feature/Estoque/ReservaDaVendaContratoTest.php` ("o mesmo produto em duas linhas reserva a soma…") | ✅ |
| UC-MIG-VND-07 | O código trocado (regra 5) liga o item ao produto novo quando a troca está registrada. Sem registro, fica só o texto | `test_import_venda_itens.py::test_produto_que_nao_existe_mais_fica_so_como_texto` (PS1 → produto 11 pela troca; PS2 sem troca vai para o texto) | ✅ |
| UC-MIG-VND-08 | O cabeçalho da venda (`import-vendas`) entra como está, de forma idempotente por `ref_no` | `test_repetir_a_carga.py::test_venda_repetida_nao_duplica_e_o_que_mudou_atualiza` | ✅ |
| UC-MIG-VND-09 | Quantidade zero no Delphi vem **zero**, contada no relatório. Antes virava 1 e inventava uma unidade vendida | `test_import_venda_itens.py::test_quantidade_zero_vai_como_esta_e_e_contada` (#12528) | 🟡 |
| UC-MIG-VND-10 | O item se liga à venda **só pelo número exato** (`VENDA.CODIGO = VENDA_PRODUTO.CODVENDA`). Item cuja venda não foi importada é pulado e listado; nunca cai na venda de número parecido (`1-2` → `1`) | `test_import_venda_itens.py::test_item_sem_a_venda_dele_nao_cai_na_venda_de_codigo_parecido` (#12529) | 🟡 |
| UC-MIG-VND-11 | Venda e nota de entrada têm numeração própria no Delphi: o mesmo número existe nas duas. O item de venda só vai para **venda** (`type='sell'`), e o cabeçalho da venda nunca atualiza uma compra | `test_import_venda_itens.py::test_compra_com_o_mesmo_numero_nao_recebe_item_de_venda` (#12530); o lado do `import-vendas`: `test_repetir_a_carga.py::test_venda_repetida_nao_duplica_e_o_que_mudou_atualiza` | 🟡 |
| UC-MIG-VND-12 | Preencher **só as vendas sem nenhum item** (`--so-vendas-sem-itens`): as que já têm item nem são visitadas, e o dry-run lê o banco para contar o que de fato entraria | `test_import_venda_itens.py::test_so_vendas_sem_itens_nao_toca_venda_que_ja_tem_item` · `test_so_vendas_sem_itens_no_dry_run_le_o_banco_e_nao_grava` (#12535) | 🟡 |
| UC-MIG-VND-13 | Venda sem data de emissão usa a de faturamento. Sem as duas, entra com o dia da carga, é contada no relatório, e carregar de novo não muda o dia dela | `test_repetir_a_carga.py::test_venda_sem_data_nao_muda_de_dia_a_cada_carga` | ✅ |
| UC-MIG-VND-14 | Na recarga vale a situação do Delphi. Antes de gravar, a carga avisa quantas vendas recebidas no oimpresso voltariam a "em aberto"; `--preservar-recebidas` (desligada) mantém essas vendas recebidas. A escolha é da virada de cada cliente | `test_repetir_a_carga.py::test_venda_recebida_aqui_e_avisada_antes_de_gravar_e_so_fica_com_a_opcao` | ✅ |

## Financeiro e notas fiscais

| UC | Regra | Teste | |
|---|---|---|---|
| UC-MIG-FIN-01 | O título do Financeiro se liga à transação pelo número exato **e pelo tipo certo** (a receber → venda; a pagar → compra), sem cortar o "-N". Hoje `import-financeiro.py` busca só pelo número e ainda tenta sem o sufixo. Antes de filtrar, confirmar de onde vem o `CODPEDIDO` do título a pagar | — | ❌ |
| UC-MIG-NFE-01 | A NF-e se liga à venda pelo número exato e por `type='sell'`. Nota carregada antes da venda, ou presa a uma compra por carga antiga, é ligada na carga seguinte; a ligação feita no oimpresso não é trocada | `test_repetir_a_carga.py::test_nota_liga_so_na_venda_de_numero_exato_e_se_liga_quando_a_venda_chega` | ✅ |
| UC-MIG-NFE-02 | Venda com mais de uma nota traz todas. O banco aceita uma ligada por venda: fica a autorizada, e o resumo lista as que entraram sem ligação | `test_repetir_a_carga.py::test_venda_com_mais_de_uma_nota_traz_todas_e_liga_a_autorizada` | ✅ |

## Duas empresas do Delphi em duas lojas

| UC | Regra | Teste | |
|---|---|---|---|
| UC-MIG-LOJ-01 | Com `--lojas 1:10,2:11`, venda, item, compra, nota e saldo vão para a loja da empresa do Delphi, e o cadastro de cliente e de produto é um só | `test_lojas.py::test_venda_vai_para_a_loja_da_empresa_e_numero_igual_nao_sobrescreve` · `test_produto_comum_tem_um_saldo_em_cada_loja` · `test_a_carga_inteira_duas_vezes_nao_repete_cliente_nem_produto` | ✅ |
| UC-MIG-LOJ-02 | Registro sem empresa, ou de empresa fora do mapa, não é gravado: é contado e listado. Loja de outra empresa ou apagada recusa antes de gravar | `test_lojas.py::test_loja_de_outra_empresa_ou_apagada_recusa_antes_de_gravar` · `test_migrar_tudo.py::test_loja_errada_no_mapa_para_antes_do_primeiro_passo` | ✅ |
| UC-MIG-LOJ-03 | Nota da segunda loja com modelo, série e número que a primeira já tem não troca a da primeira: fica de fora e é listada, porque o banco aceita um número por série na empresa | `test_lojas.py::test_nota_fiscal_fica_na_loja_e_numero_da_outra_loja_nao_e_trocado` | ✅ |
| UC-MIG-LOJ-04 | O título do Financeiro mostra a loja | — (`fin_titulos` não tem onde guardar) | ❌ |

## Conferência e correção depois da carga

A carga de junho do 164 pendurou itens de venda em compras de mesmo número, porque a busca não olhava o tipo (UC-MIG-VND-11). Isso foi medido e corrigido em 2026-12-15. Estes casos cobrem a correção e a conferência que devia ter pegado o erro.

| UC | Regra | Teste | |
|---|---|---|---|
| UC-MIG-POS-01 | Item de venda pendurado numa compra recebe uma decisão. A **cópia** de item que a venda já tem sai. O item que **falta** na venda vai para ela se o Delphi confirmar (número, código, quantidade). Sem confirmação, sem venda importada ou com venda ambígua, **fica** | `test_corrigir_itens_venda_em_compra.py::test_grava_apaga_a_copia_move_o_que_falta_e_nao_toca_o_resto` (#12533) | 🟡 |
| UC-MIG-POS-02 | Cada item do Delphi confirma **um** item só: a segunda cópia do mesmo item nunca duplica a venda | `test_corrigir_itens_venda_em_compra.py::test_segunda_copia_do_mesmo_item_nao_vai_para_a_venda` (#12533) | 🟡 |
| UC-MIG-POS-03 | A correção só toca compras da empresa alvo; outra empresa com o mesmo número fica intocada. É dry-run por padrão. Ao gravar, faz backup das linhas e usa uma transação que se desfaz se a contagem não bater. Rodar de novo não acha mais nada | `test_corrigir_itens_venda_em_compra.py::test_dry_run_decide_mas_nao_grava` · `test_grava_apaga_a_copia_move_o_que_falta_e_nao_toca_o_resto` (#12533) | 🟡 |
| UC-MIG-POS-04 | Item de venda cuja venda nunca foi importada só sai da compra quando pedido (`--remover-sem-venda`): ele continua no Delphi e volta quando a venda for importada | `test_corrigir_itens_venda_em_compra.py::test_sem_venda_so_sai_quando_pedido` (#12533) | 🟡 |
| UC-MIG-POS-05 | **Conferência automática no fim do `migrar-tudo`.** Falha a carga e lista os casos: item de venda em transação que não é venda, venda sem item que tem item no Delphi, soma dos itens × total da venda diferente do que o Delphi tem, compra e venda com o mesmo número | — | ❌ |
| UC-MIG-POS-06 | O dry-run de **todo** importador lê o oimpresso (só leitura) e diz o que entraria, o que seria atualizado e o que seria pulado. Clientes, produtos, vendas, itens, estoque e compras já têm isso pelo `simular-carga-completa.py` (UC-MIG-SIM). Falta o financeiro e as notas fiscais | parcial: UC-MIG-SIM-01 a 05 · UC-MIG-VND-12 | 🟡 |
| UC-MIG-POS-07 | A carga só das mudanças guarda a hora **do Delphi** (o relógio do `DT_ALTERACAO`) e relê um dia. Carga cortada, ou que pulou linha, não avança a hora. Hoje a tabela `sync_checkpoint` não existe no oimpresso: sem ela a carga é sempre completa | `test_repetir_a_carga.py::test_cinco_importadores_usam_o_relogio_do_delphi_e_leem_um_dia_a_mais` · `test_carga_que_deixou_linha_de_fora_nao_avanca_a_hora` | ✅ |

## Simular a carga antes de rodar (P48)

`simular-carga-completa.py` roda os próprios importadores numa cópia em memória da empresa. O MySQL só recebe `SHOW` e `SELECT`, numa conexão só de leitura, e o Delphi só recebe `SELECT`. Não existe modo de gravar. O usuário do banco pode ter só `SELECT`.

| UC | O que precisa valer | Prova | Status |
|---|---|---|---|
| UC-MIG-SIM-01 | Antes da carga, a pessoa vê por assunto quanto há hoje, quanto haveria depois, o que entra, o que muda e o que sai, e o que fica de fora com o motivo. O terminal só conta; nomes e valores ficam no CSV | `test_simular_carga_completa.py::test_empresa_nova_mostra_o_que_entra_e_o_que_fica_de_fora` · `test_com_o_cadastro_de_pessoas_o_fornecedor_entra_e_a_compra_tambem` | ✅ |
| UC-MIG-SIM-02 | A simulação não tem caminho que grave: o banco fica idêntico, e um comando que não seja leitura para tudo | `test_simular_carga_completa.py::test_o_mysql_so_recebe_leitura_da_propria_empresa` · `test_nao_ha_como_mandar_sql_de_fora_pelo_leitor` · `test_o_delphi_so_aceita_select` | ✅ |
| UC-MIG-SIM-03 | O previsto é o que a carga grava, e simular depois da carga não mostra mudança nenhuma. A carga de compras apaga e põe de volta os itens de cada nota: o item igual não conta como entrada nem saída, e sai numa linha à parte ("apagado e posto de volta igual", só o número interno troca) | `test_simular_carga_completa.py::test_o_previsto_e_o_que_a_carga_grava_e_repetir_nao_muda_nada` · `test_item_de_compra_regravado_igual_nao_conta_como_mudanca` | ✅ |
| UC-MIG-SIM-04 | Numa empresa que já tem dados, aparece cada campo que a carga trocaria, com o valor de antes e o de depois (por exemplo, venda recebida aqui que voltaria a em aberto) | `test_simular_carga_completa.py::test_mostra_o_que_a_carga_mudaria_em_registro_que_ja_existe` | ✅ |
| UC-MIG-SIM-05 | Carga que pararia no meio, ou valor que o banco recusaria, aparece como aviso com o ponto exato. A simulação não esconde o erro nem inventa número | `test_simular_carga_completa.py::test_importador_que_para_vira_aviso_e_nao_numero_errado` · `test_o_que_o_mysql_recusaria_aparece` | ✅ |
| UC-MIG-SIM-06 | Só lê a empresa pedida; local e usuário de outra empresa são recusados | `test_simular_carga_completa.py::test_local_e_usuario_tem_de_ser_da_empresa` · `test_tabela_sem_dono_conhecido_nao_e_lida` | ✅ |
| UC-MIG-SIM-07 | Produtos cujo código só difere no acento ou na maiúscula (`AÇO`, `ACO`, `aço`) entram como produtos separados, e a simulação avisa quantos grupos há e lista os códigos. Antes, um gravava por cima do outro, porque para o MySQL os três são o mesmo texto | `test_simular_carga_completa.py::test_codigo_que_so_muda_no_acento_entra_separado_e_e_avisado` · `test_import_produtos.py::test_codigo_que_so_muda_no_acento_e_outro_produto` | ✅ |

## Certificado e nota de serviço

| Id | Regra | Teste | |
|---|---|---|---|
| UC-MIG-CER-01 | O certificado A1 vai do Delphi direto para o cofre do oimpresso. O arquivo e a senha não aparecem em comando, tela, log nem arquivo; sem `--gravar`, só confere | `test_certificado_e_nfse.py::test_segredo_so_vai_pela_entrada_do_ssh` · `test_so_grava_com_a_opcao` · Pest `ReceberCertificadoDoDelphiTest` | ✅ |
| UC-MIG-CER-02 | Banco com mais de uma empresa com certificado pede a escolha; o servidor recusa certificado vencido ou de outra raiz de CNPJ | `test_certificado_e_nfse.py::test_duas_empresas_pede_a_escolha` · Pest `ReceberCertificadoDoDelphiTest` | ✅ |
| UC-MIG-NFS-01 | O Delphi diz se o cliente emite NF-e, NFS-e ou as duas, e com que serviço, ISS e município. Coluna que a versão do banco não tem é avisada | `test_certificado_e_nfse.py::test_separa_o_que_cada_empresa_emite` · `test_versao_antiga_sem_nfse_avisa` | ✅ |

## O que falta provar

- **UC-MIG-NFS-02:** gravar no oimpresso o serviço e o ISS que o `extract-nfse.py` lê; hoje ele só gera o CSV.
- **UC-MIG-PRD-15:** receita na Fabricação a partir da lista de materiais.
- **UC-MIG-CMP-07 e 08:** US-COM-035 e US-COPI-153.
- **UC-MIG-CMP-09:** decisão do [W] sobre as notas que não são compra. CMP-10 e CMP-11 vêm depois dela.
- **UC-MIG-FIN-01:** a mesma busca sem tipo, no Financeiro.
- **UC-MIG-POS-05 e 06:** a conferência depois da carga, e a simulação do financeiro e das notas fiscais.
