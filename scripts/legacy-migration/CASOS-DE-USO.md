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
> ⚠️ **Nenhum workflow do CI roda esses testes hoje** (medido em 2026-12-15: nenhum
> `.github/workflows/*.yml` chama `unittest` nem a pasta `tests/`). Rode-os à mão antes de mergear
> um importador. Os testes Pest da tabela rodam no CI, nas lanes de Sells e de Estoque.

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

## Cadastro de produto

| UC | Regra | Teste | |
|---|---|---|---|
| UC-MIG-PRD-01 | O `PRODUTO.CODIGO` do Delphi vai para `sku` e para `officeimpresso_codigo`, que é a chave usada pelo estoque, pelas compras e pela conferência | `test_import_produtos.py::test_codigo_do_delphi_vai_tambem_para_officeimpresso_codigo` | ✅ |
| UC-MIG-PRD-02 | O produto inativo entra (itens antigos apontam para ele), mas como inativo e ainda vendável se reativado | `test_import_produtos.py::test_inativo_so_entra_quando_pedido_e_entra_como_inativo` · `test_migrar_tudo_pede_os_inativos` | ✅ |
| UC-MIG-PRD-03 | Rodar de novo não duplica produto, variação nem unidade | `test_import_produtos.py::test_recarga_nao_duplica_nada` · `test_unidades.py::test_recarga_nao_duplica_nada` | ✅ |
| UC-MIG-PRD-04 | Cada grafia de unidade entra como está, só na empresa alvo. "ML" e "ml" são unidades diferentes | `test_unidades.py::test_cada_grafia_de_unidade_como_esta_e_so_na_empresa` · `test_so_fiscal_nao_cria_unidade` | ✅ |
| UC-MIG-PRD-05 | O tipo sai do **modelo** (`PRODUTO.CODPRODUTO_TIPO` → `PRODUTO_TIPO.CLASSIFICACAO`), nunca do nome. Ver a tabela abaixo | `test_produto_tipos.py::test_cada_modelo_vira_o_tipo_combinado` | ✅ |
| UC-MIG-PRD-06 | O tipo é gravado **na criação** do produto, com o nome e o modelo originais (`tipo_origem_nome`, `tipo_origem_modelo`) | `test_import_produtos.py::TipoNaCriacao` (#12524) | 🟡 |
| UC-MIG-PRD-07 | Um banco sem `CLASSIFICACAO` ou com modelo fora da lista fica sem tipo, com aviso, sem adivinhar pelo nome | `test_produto_tipos.py::test_banco_sem_o_modelo_nao_adivinha_pelo_nome` · `TipoNaCriacao::test_banco_sem_o_modelo_nao_adivinha_pelo_nome` (#12524) | ✅ / 🟡 |
| UC-MIG-PRD-08 | O que parece errado vem como está, com um aviso "a conferir" por motivo: sem nome, sem NCM, sem tipo, nome que diverge do modelo, fórmula sem lista, variação | `test_produto_tipos.py::test_um_aviso_para_cada_motivo` | ✅ |
| UC-MIG-PRD-09 | Item com nome de serviço e modelo `PRODUTO` continua **produto** (regra 1); bem de consumo vira **uso e consumo** (regra 2) | `test_produto_tipos.py::test_cada_modelo_vira_o_tipo_combinado` | ✅ |
| UC-MIG-PRD-10 | Na recarga, o tipo corrigido e o aviso conferido ficam como estão | `test_produto_tipos.py::test_recarga_respeita_correcao_e_conferencia` · `TipoNaCriacao::test_recarga_nao_troca_o_tipo_que_alguem_corrigiu` (#12524) | ✅ / 🟡 |
| UC-MIG-PRD-11 | A troca de código registrada no Delphi (`HISTORICO`) vira "código anterior", seguindo a corrente A→B→C. Código antigo não vira produto | `test_produto_tipos.py::test_troca_de_codigo_segue_a_corrente` | ✅ |
| UC-MIG-PRD-12 | O saldo inicial é o **saldo atual** de `PRODUTO_ESTOQUE`, não a soma dos movimentos antigos. Saldo zero não desliga o controle ligado à mão | `test_saldo_custo.py::test_saldo_vem_de_produto_estoque_somando_as_linhas` · `test_saldo_zero_na_recarga_nao_desliga_o_controle_ligado_a_mao` · `test_sem_nenhuma_fonte_de_saldo_o_gravado_nao_vira_zero` | ✅ |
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
| UC-MIG-CMP-07 | Compra ligada ao produto errado (a descrição da nota não bate com o produto) vem como está, marcada "a conferir" (regra 4) | — (US-COM-035) | ❌ |
| UC-MIG-CMP-08 | Um cartão da Jana por empresa resume as compras a conferir, e a Jana não corrige sozinha | — (US-COPI-153) | ❌ |

## Venda

| UC | Regra | Teste | |
|---|---|---|---|
| UC-MIG-VND-01 | O mesmo produto pode repetir na venda (a mesma lona em duas medidas), e cada linha guarda a sua medida (decisão 1A) | `test_import_venda_itens.py::test_mesmo_produto_em_duas_medidas_vira_duas_linhas_com_as_medidas` · `tests/Feature/Sells/SellsProdutoRepetidoTravaTest.php` | ✅ |
| UC-MIG-VND-02 | A trava barra só o mesmo item do Delphi gravado duas vezes. Rodar de novo atualiza a linha no lugar | `test_import_venda_itens.py::test_rodar_de_novo_atualiza_no_lugar_e_a_medida_segue_presa_a_linha` · `SellsProdutoRepetidoTravaTest.php` ("a trava nova barra o mesmo item do Delphi…") | ✅ |
| UC-MIG-VND-03 | Uma linha de carga antiga sem o código do Delphi é trocada pela linha com código | `test_import_venda_itens.py::test_linha_de_carga_antiga_sem_codigo_sai_e_volta_com_ele` | ✅ |
| UC-MIG-VND-04 | Item cujo produto não existe mais fica só como texto e aparece na venda como "produto não cadastrado" (decisão 2A, UC-VSHOW-28). Item em texto de outra empresa não aparece | `test_import_venda_itens.py::test_produto_que_nao_existe_mais_fica_so_como_texto` · `tests/Feature/Sells/SellsShowItensTextoContratoTest.php` | ✅ |
| UC-MIG-VND-05 | Uma medida que não confere com a quantidade não é gravada, só contada | `test_import_venda_itens.py::test_medida_que_nao_confere_com_a_quantidade_nao_e_gravada_e_e_contada` | ✅ |
| UC-MIG-VND-06 | O mesmo produto em duas linhas reserva a soma das duas no estoque | `tests/Feature/Estoque/ReservaDaVendaContratoTest.php` ("o mesmo produto em duas linhas reserva a soma…") | ✅ |
| UC-MIG-VND-07 | O código trocado (regra 5) liga o item ao produto novo quando a troca está registrada. Sem registro, fica só o texto | o histórico só texto está provado (VND-04); a ligação pela troca de código, não | ❌ |
| UC-MIG-VND-08 | O cabeçalho da venda (`import-vendas`) entra como está, de forma idempotente por `ref_no` | — | ❌ |

## O que falta provar

- **Ligar os testes Python ao CI.** Hoje eles só rodam à mão. Um importador quebrado chega ao `main` com CI verde.
- **UC-MIG-PRD-15:** receita na Fabricação a partir da lista de materiais.
- **UC-MIG-CMP-07 e 08:** US-COM-035 e US-COPI-153.
- **UC-MIG-VND-07:** item de venda ligado ao produto novo pela troca de código.
- **UC-MIG-VND-08:** o cabeçalho da venda não tem teste.
