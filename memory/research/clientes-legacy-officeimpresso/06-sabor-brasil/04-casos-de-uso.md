---
slug: 06-sabor-brasil-casos-de-uso
cliente: Cliente_E360F9
business_id_oimpresso: 199
date: 2026-12-08
controlador: Wagner
fonte: servidor-crm:D:\DadosClientes\Sabor Brasil\Auditar\BANCO.FDB (VERSAO_BANCO 1525, última venda 2026-10-26)
---

# Casos de uso do Sabor Brasil (Camargo), medidos no banco

> **O que é:** o que o Camargo faz no Delphi ("Camargo" é o apelido da instalação no Delphi, no registro do Windows, e o nome pelo qual o pedido chama o cliente; quem decide é o dono, Ricardo, já nomeado no plano; nenhum cliente final é nomeado), medido no banco, e para cada uso o caso de uso do
> oimpresso que o cobre, o teste que prova e o veredito. É a Etapa 1 do [plano](02-plano-migracao.md).
>
> **Escopo confirmado pelo [W] em 2026-12-08:** produto, venda, financeiro, emissão de NF-e e boleto.
>
> **LGPD:** só contagens, datas, NCM e códigos internos do Delphi. Sem nome de cliente, CNPJ ou valor em
> R$. Dois tipos de venda têm nome de cliente no Delphi; aqui aparecem só pelo código.
>
> **Como foi medido:** só `SELECT`, pelo `lib/firebird_reader.py` (driver `fdb`), em 2026-12-08, na cópia
> `Auditar`. Janela de **12 meses = 2025-10-27 a 2026-10-26** (a cópia termina em 26/10). Fato datado: o
> Delphi segue vivo, re-meça antes de citar. As consultas estão no fim.
>
> **Duas colunas de veredito, de propósito.** *Capacidade (CI)*: o teste que cita o UC passa na lane do
> CI, lido em `scripts/casos-test-results.json` do `main` (manifesto G-7). *Na 199*: o que já se sabe da
> empresa 199 em produção pelo plano (revisão de 13/11). Nenhum teste foi rodado à mão e **a conferência
> na tela (screenshot em produção na biz=1, gravação no staging), que a Etapa 1 do plano pede, ainda não
> foi feita**: este documento é a parte da Etapa 1 que se faz pelo banco e pelo CI.

## 1. O que ele usa (12 meses)

Denominadores: **392 vendas** (352 ativas, 40 canceladas ou excluídas) e **4.038 itens** das ativas.

| Área | Medido | Leitura |
|---|---|---|
| Venda B2B | 392 vendas; 34 clientes e 42 produtos nas ativas | pequena e repetitiva, para supermercado |
| Tipo de venda (392) | "venda simples" 294 · "venda sem ST" 75 · "venda" 13 · tipo 18: 3 · tipo 16: 2 · devolução de mercadoria 2 · bonificação 2 · "nota fiscal" 1 | os tipos 16 e 18 têm nome de cliente (§3) |
| Empresa que emite | empresa 4 (Regime Normal): última nota autorizada em **2026-03-23** · empresa 5 (Simples): primeira venda em 2026-03-15, primeira nota autorizada em 2026-03-23 | trocou de CNPJ em março |
| NF-e 55 autorizada | **298**, em produção, com protocolo, chave e XML: 74 da empresa 4 e 224 da 5. CRT no XML: empresa 5 = 1 nas 224; empresa 4 = **3 (Regime Normal) em 73**, 1 em uma | ver §6 |
| NF-e rejeitada | 34 não autorizadas (18 da empresa 4, 16 da 5) · 7 vendas com "nota reemitida" | rejeita e reenvia |
| Cancelamento | 66 notas canceladas (14 da empresa 4 em dez/2025, 52 da 5). Na empresa 5: 40 com protocolo de cancelamento gravado na nota e 49 eventos de cancelamento (registro de eventos começa em 2026-03-24). Os três campos não fecham entre si; o Delphi não grava os três sempre | cancela 18% das notas que chegaram a ser autorizadas: 66 de 364 (298 seguem autorizadas + 66 canceladas); contando as 34 rejeitadas, 66 de 398 (17%); não usa carta de correção |
| Itens por NCM, CFOP e CST (4.038) | tempero **21039021**: 5405+CSOSN 500 2.822 · 5405+CST 10 733 · devolução 1411+500 26 · bonificação 5910+CST 10 19 · sem CFOP 9 — alho **07032090**: 5102+400 150 · 5102+CST 20 90 · 5102+**102** 12 · 5102+**101** 5 · sem CFOP 8 · devolução 1202+400 1 · bonificação 5910+70 1 — desidratados **07129090**: 5102+400 109 · 5102+CST 20 49 · 5102+**102** 2 · sem CFOP 2 | 3 NCMs, igual ao plano |
| ST nos itens | valor de ST destacado (`NF_VICMSST`) = **0** em todos, inclusive nos 752 com CST 10; MVA preenchida em todos os itens CST 10 e CSOSN 500; ST retido informado em 70 (CST 10) e 9 (500) | o XML confirma: nos 3.144 itens 5405 das notas autorizadas (729 CST 10 e 18 CSOSN 500 da empresa 4, 2.397 CSOSN 500 da empresa 5) o `vICMSST` é zero. É como ele emite (§6) |
| Natureza de operação | 67 edições na tela (última 2026-10-14) | ele mesmo mexe na configuração fiscal |
| Tabela de preço | 192 das 352 vendas ativas (55%) usam tabela; 8 tabelas diferentes, com 179 preços: 167 com % por item (101 de desconto, 66 de acréscimo, nenhum com os dois), **todos sem margem fixa** (`TEM_MARGEM_FIXA_CONTIBUICAO` diferente de 'S'); os 12 sem % valem o preço base do produto, como no Delphi; 27 preços editados no período, todos com %; 10 edições na tela (última 2026-10-26) | preço por rede; sem margem fixa, o Delphi recalcula o % a partir do VALOR, ou seja, vale um preço fixo por item |
| Prazo (392) | 45 dias 146 · 14 dias 130 · boleto 28 dias 53 · 21 dias 31 · outras 11 · sem condição 21 | prazo por cliente |
| Representante (392) | 363 com representante (300 e 62 em dois deles, 1 num terceiro); % de comissão em 224 das 352 ativas; 1 fechamento de comissão, em 2026-10-04 (o anterior é de 2022) | comissão por venda viva; fechamento quase parou |
| Duplicar venda | 25 registros de duplicação no log em 12 meses, o último em 2026-03-06 (108 desde sempre) | em uso; o log de telas só vai até 2026-05-15 |
| Boleto emitido | **Banco do Brasil 118** linhas de boleto em 117 títulos, todas com juros e multa, 55 com desconto, último em 2026-10-26 · **Inter 46** (46 títulos), último em 2026-08-11 (conta hoje inativa) | hoje só BB |
| Baixa | 45 pelo arquivo de retorno CNAB (2026-09-15 a 2026-10-14) · 18 à mão (até 2026-02-09) | de fevereiro a setembro ninguém baixou |
| A receber em aberto | 591 parcelas abertas · **561 vencidas até 26/10** · **553 vencidas há mais de 30 dias**, de **112 clientes** (por ano de vencimento: 2019 46 · 2020 47 · 2021 10 · 2022 39 · 2023 74 · 2024 65 · 2025 110 · 2026 162); 369 das 553 têm nosso número (`BOLETO_NOSSO_NR`) e 337 têm linha em `BOLETOS` | provavelmente boa parte é pagamento que ele esqueceu de baixar (§4) |
| Estoque | das 352 vendas ativas, **286 movimentaram estoque** (3.449 movimentos de saída) e 66 não (47 com status "ATIVO CRIADO", 19 com status "ATIVO") · 392 de entrada por cancelamento (itens de 34 vendas) · **12 balanços, um por mês** (24 registros, 2025-10-31 a 2026-09-30) | a venda baixa o estoque; ele confere todo mês |
| Cadastro | 25 clientes e 106 produtos alterados | mantém o cadastro |
| Fora de uso | manifesto e entrada de NF-e (2023) · contas a pagar (1 título em 12 meses) · caixa (última abertura em 2018-08-21) · produção · NFC-e · carta de correção | não precisa para a virada |

## 2. Casos de uso, testes e veredito

Legenda: ✅ provado · 🟡 em parte · ❌ não existe ou bloqueado · ? não medido na 199 · — não se aplica.

### Produto e cadastro

| # | Caso de uso | UC (arquivo) | Teste | Capacidade (CI) | Na 199 |
|---|---|---|---|---|---|
| CU-01 | Produto com CEST e GTIN vai certo para a nota (o NCM vem do cadastro; não há UC próprio citado aqui para o NCM no XML) | UC-FNFE-61, 62 (`Fiscal/Nfe.casos.md`) | `Modules/NfeBrasil/Tests/Feature/NfeCestGtinNoXmlTest.php` | ✅ | 🟡 NCM dos 141 produtos era "0" e todos sem CEST; o `--so-fiscal` do #10876 corrige, aplicação com ok [W] |
| CU-02 | Cliente tem a tabela de preço da rede dele, com preço por item | UC-CIDX-06, 07 (`Cliente/Index.casos.md`) · P-087 (`Sells/Create.casos.md`) | `tests/Feature/Cliente/ClienteTabelaPropriaContratoTest.php` | 🟡 provado que a busca de cliente devolve a tabela própria em vez da do grupo; **na venda nova a reprecificação não tem assert de valor** (o preço da tabela só é provado na duplicação, UC-SDUP-08, ver CU-10). A **carga dos preços** vem do `import-tabelas-preco.py` (#10163: sem margem fixa vira `fixed` = VALOR, que é o caso dos 167 com %), e esse importador **não tem teste**; preço é valor (regra mestre) | 🟡 0 de 74 tabelas na 199 em 13/11; falta aplicar o importador (dry-run com ok [W]) |
| CU-03 | Prazo do cliente preenche a venda | UC-SCOND-01..03 (`Sells/Create.casos.md`) · P-025 (`Cliente/Index.casos.md`), P-026 (`Sells/Create.casos.md`) | `tests/Feature/Sells/SellsCondicaoClienteContratoTest.php` | 🟡 provado que a busca de cliente traz o prazo e o sinal; o preenchimento na tela está "falta conferir no runtime" (P-026). Ele não usa sinal (P-025) | ? |

**Fora destes casos, de propósito:** criar e editar produto, cliente e representante. São as telas de
cadastro do núcleo, usadas por todas as empresas; o que o Camargo tem de próprio no cadastro (NCM e CEST,
tabela, prazo, % de comissão) está nos casos acima.

### Venda

| # | Caso de uso | UC (arquivo) | Teste | Capacidade (CI) | Na 199 |
|---|---|---|---|---|---|
| CU-04 | Tempero no Simples sai como ST já retida (5405 + CSOSN 500), sem destacar nem recalcular ST | UC-NFTR-40 ("5405+CSOSN 500 não avisa", `NfeBrasil/Tributacao/Index.casos.md`) · UC-NFIM-05 · pedido **P-153** (`Sells/Create.casos.md`, já com `Clientes: Sabor Brasil`) | `Modules/NfeBrasil/Tests/Feature/CoerenciaFiscalAvisoTest.php` · `ImportRegrasLegadoSaborBrasilTest.php` | 🟡 ausência de aviso provada (UC-NFTR-40, sem a marca de substituta); **a regra do tempero no Simples não tem teste** (ver CU-11). O P-153 já tem no "Fazer" conferir CSOSN 500; **falta provar que, com o cliente contribuinte da mesma UF (caso do Camargo), o motor não recalcula ST num item CSOSN 500** — mexe em valor | 🟡 regras fiscais na 199: 12 de 22; e os 141 produtos estão sem CEST, o que faz 5405 + CSOSN 500 gerar o aviso "ICMS-ST sem CEST" (`CoerenciaFiscalAvisoTest`) |
| CU-05 | Bonificação gravada como bonificação, sem título a receber | UC-SBON-01 (`Sells/Create.casos.md`) · UC-SBON-02 (`Sells/Index.casos.md`) · UC-FBON-01, 02 (`Financeiro/Unificado/Index.casos.md`) · P-154 (o "Hoje: part" dele está atrás destes UC) | `tests/Feature/Sells/SellsBonificacaoContratoTest.php` · `SellsBonificacaoVisivelContratoTest.php` · `SellsBonificacaoNaoEReceitaContratoTest.php` · `Modules/Financeiro/Tests/Feature/BonificacaoSemTituloContratoTest.php` | ✅ | ? |
| CU-06 | Comissão do representante pelo % do cliente | UC-SBCOM-01..04 (`Report/SalesRepresentative/Index.casos.md`) · P-156 · decisão **D-11** (`Comissionados/Index.casos.md`, 2026-11-04: apura no faturamento, libera no recebimento, configurável por empresa) | `tests/Feature/Sells/ComissaoPorClienteContratoTest.php` | 🟡 cálculo provado; falta a seção na tela e o % no cadastro. O aceite do P-156 ainda diz "falta decisão [W]" e precisa ser atualizado com a D-11 | 🟡 % de comissão vazio nos clientes migrados |
| CU-07 | Devolução de mercadoria, estoque voltando | UC-SRADD-07, 08 (sem seção própria de UC; em `SellReturn/Create.casos.md` o 07 está no P-039 e o 08 no P-038, com teste e `pass` no manifesto) · UC-EST-03 (`Estoque/Movimentacao.casos.md`) | `tests/Feature/Sells/SellReturnAddContratoTest.php` · `tests/Feature/Estoque/EstoqueDevolucaoVendaTest.php` | ✅ | 🟡 ver CU-08 |
| CU-08 | A venda baixa o estoque; o cancelamento devolve | UC-EST-01 · UC-INV-05 (`Estoque/Movimentacao.casos.md`) · UC-VCAN-01 (`Sells/Show.casos.md`: cancelar devolve o estoque) | `tests/Feature/Estoque/EstoqueMovimentacaoVendaTest.php` · `EstoqueInvarianteEnableStockTest.php` · `tests/Feature/Sells/CancelamentoDaVendaContratoTest.php` | ✅ | 🟡 os 141 produtos estão com `enable_stock = 0`, e o UC-INV-05 prova que aí a venda não baixa |
| CU-09 | Balanço mensal de estoque | nenhum UC de contagem | — | ❌ sem tela (só o serviço de contagem e o ajuste de estoque) | — decisão [W] 13/11: não trava, ele não vai controlar estoque no oimpresso |
| CU-10 | Duplicar a venda (recompra), com o preço da tabela de hoje | UC-SDUP-01, 04, 08 (`Sells/Create.casos.md`, `Sells/Index.casos.md`) · P-035 | `tests/Feature/Sells/SellsDuplicarContratoTest.php` | ✅ | ? |

### Nota fiscal

| # | Caso de uso | UC (arquivo) | Teste | Capacidade (CI) | Na 199 |
|---|---|---|---|---|---|
| CU-11 | Regras do tempero (CSOSN 500/5405) e do alho e desidratados (CSOSN 400/5102) por regime | UC-NFIM-05, 06 (`NfeBrasil/Tributacao/ImportCsv.casos.md`) | `Modules/NfeBrasil/Tests/Feature/ImportRegrasLegadoSaborBrasilTest.php` | 🟡 o teste confere o desidratado no Normal (CST 20) e no Simples (CSOSN 400) e o tempero no Normal (CST 10); **não confere o tempero no Simples (5405 + CSOSN 500, 2.822 itens) nem o CSOSN do alho**; o UC-NFIM-06 só conta as regras | 🟡 12 de 22 regras fiscais na 199 |
| CU-12 | PIS/COFINS pela regra (CST 01, 06 e 49) | UC-NFRF-09 (`NfeBrasil/Tributacao/RegraForm.casos.md`) | `Modules/NfeBrasil/Tests/Feature/RegraTributariaIbsCbsValidacaoTest.php` | 🟡 prova que a regra **grava e reabre** o CST; **CST 49 (335 itens no gabarito do plano) se perde na importação**: o CSV de regras (`scripts/legacy-migration/data/sabor-brasil-regras-fiscais.csv`) só tem CST de PIS/COFINS 01 e 06; o CST 01, 06 e 07 no XML são provados por `Modules/NfeBrasil/Tests/Feature/NfeEmissaoPorItemTest.php` (testes R-NFE-025b: CST 01, 06 e fallback 07) e `ImportRegrasLegadoSaborBrasilTest`, sem id de UC | 🟡 depende das regras carregadas (12 de 22) |
| CU-13 | Bonificação sai com a regra da operação dela (5910) | UC-FNFE-57..60 (`Fiscal/Nfe.casos.md`) | `Modules/NfeBrasil/Tests/Feature/NfeBonificacaoTest.php` · `NfeBonificacaoSemStTest.php` | ✅ | 🟡 operação a cadastrar |
| CU-14 | Emitir a NF-e e ela ser **autorizada pela SEFAZ** | nenhum UC de transmissão real | — | ❌ os testes usam SEFAZ simulada | ❌ nenhuma NF-e autorizada pelo oimpresso em produção até 13/11; certificado e local emissor vazios; fecha na homologação (Etapa 6) |
| CU-15 | Nota rejeitada é retransmitida sem perder a antiga (corrigir o dado é na venda) | UC-FNFE-09, 65 (`Fiscal/Nfe.casos.md`) | `Modules/Fiscal/Tests/Feature/AcoesContratoTest.php` · `AcoesEscritaEntreEmpresasTest.php` | ✅ | ❌ bloqueado pelo CU-14 |
| CU-16 | Cancelar a nota com motivo, no prazo, escolhendo se cancela a venda junto | UC-FNFE-02, 04, 51, 52, 63 (`Fiscal/Nfe.casos.md`; o 52 prova "cancela a venda junto", o 51 só recusa escolha inválida) | `Modules/Fiscal/Tests/Feature/AcoesContratoTest.php` · `AcoesCancelarEscopoTest.php` · `AcoesEscritaEntreEmpresasTest.php` | ✅ | ❌ bloqueado pelo CU-14 |
| CU-17 | NF-e de devolução (finalidade 4, CFOP 1411/1202) | UC-FNFE-40, 41, 75 (`Fiscal/Nfe.casos.md`) · UC-DVOC-10, 12 (`SellReturn/Ocorrencias/Index.casos.md`) | `Modules/Fiscal/Tests/Feature/AcoesDevolucaoTest.php` · `AcoesDevolucaoDaVendaTest.php` · `tests/Feature/Domain/Devolucao/DevolucaoVendaGavetaNfeTest.php` | 🟡 permissão, quantidade e escopo provados; a conversão para 1202 (UC-NFTR-75, aceite 5202/1202) só tem teste JS e não está no manifesto; **a devolução do tempero com ST (1411 + 500, 26 itens) não tem UC** | ❌ operação de devolução não cadastrada |
| CU-18 | Dois CNPJs na mesma conta, cada um com o seu regime | P-155 (`Fiscal/Config.casos.md`), pedido sem UC | — | ❌ não construído: o local emissor tem CNPJ próprio, mas o regime é um só por empresa | 🟡 decisão [W] 13/11: configurar os dois locais; ver §6 |
| CU-19 | **Tributação fora da regra do contador para não perder cliente** (§3) | (A) UC-NFCD-07 (`NfeBrasil/Tributacao/ConfigDefault.casos.md`) · UC-NFTR-41 e o ramo "substituto" do UC-NFTR-40 (`NfeBrasil/Tributacao/Index.casos.md`) · (B) nenhum | `Modules/NfeBrasil/Tests/Feature/ConfigDefaultContratoTest.php` · `CoerenciaFiscalAvisoTest.php` | 🟡 (A) a marca de substituta grava e avisa ao salvar (UC-NFCD-07) e a nota guarda o aviso por item (UC-NFTR-41); que a nota sai com 5405 + 500 com a marca ligada não tem teste (homologação); (B) tipo de venda de um cliente com CSOSN 101/102 no alho: não avisa | ? a 199 não tem configuração padrão (13/11), então a marca de substituta não está ligada |
| CU-26 | Regime Normal (empresa 4), o tipo "venda sem ST" (75 vendas): tempero 5405 + CST 10 e alho/desidratado 5102 + CST 20 com redução de base | UC-NFIM-05 (`ImportCsv.casos.md`; o aceite escrito fala do desidratado 07129090 com CST 20 e CSOSN 400) — o **teste** `ImportRegrasLegadoSaborBrasilTest.php:99` dá `valor_st = 0` no tempero CST 10, porque a linha CST 10 de `scripts/legacy-migration/data/sabor-brasil-regras-fiscais.csv` não tem MVA · P-153 (aceite: CST 10 com MVA calcula ST) · UC-NFTR-40 (avisa 5405 + CST 10) | `ImportRegrasLegadoSaborBrasilTest.php` · `CoerenciaFiscalAvisoTest.php` | 🟡 **conflito**: o dado importado e o XML do Delphi dizem CST 10 sem ST; o P-153 diz CST 10 com MVA e ST; o UC-NFTR-40 avisa a combinação. Pergunta ao contador (§5) | 🟡 só importa se a empresa 4 voltar a emitir (§6) |

### Financeiro e boleto

| # | Caso de uso | UC (arquivo) | Teste | Capacidade (CI) | Na 199 |
|---|---|---|---|---|---|
| CU-20 | Boleto do BB com juros, multa e desconto até o vencimento | UC-CTB-12..15 (`Financeiro/ContasBancarias/Index.casos.md`) · UC-BBC-01..04 (só no teste, sem `.casos.md`) · UC-DESC-01..07 (desconto de pontualidade, inclusive no BB; só no teste, sem `.casos.md`) · P-086 (`Cliente/Index.casos.md`; o "Hoje" dele está atrás desses UC) · P-157 (BB por CNAB) | `Modules/PaymentGateway/Tests/Feature/JurosMultaCarteiraBoletoTest.php` · `BoletoBbCnabPontaAPontaTest.php` · `DescontoPontualidadeBoletoTest.php` | 🟡 juros, multa e desconto passam **pelo arquivo de remessa**; ele registra pela API e o [W] decidiu API | 🟡 conta BB e carteira a configurar (Etapa 3) |
| CU-21 | Boleto do BB **registrado pela API** | US-PG-014 (`PaymentGateway/SPEC.md`, `status: todo`) | — | ❌ o driver não existe | ❌ **trava a virada** |
| CU-22 | Baixa pelo arquivo de retorno do banco | UC-BBC-03 (retorno do BB, só no teste) · UC-PGCNAB-01..07, 10 (`CnabRetorno.casos.md`, fixture Bradesco) | `Modules/PaymentGateway/Tests/Feature/BoletoBbCnabPontaAPontaTest.php` · `CnabRetornoProcessorTest.php` · `tests/Feature/PaymentGateway/CnabRetornoUploadContratoTest.php` (UC-PGCNAB-10) | ✅ (UC-PGCNAB-08 e 09 são de navegador e não têm veredito no manifesto) | ? |
| CU-23 | Boleto pago no banco baixa o título migrado, sem criar outro | UC-FBOL-01..06 (`Financeiro/Unificado/Index.casos.md`) | `Modules/PaymentGateway/Tests/Feature/BaixaBoletoMigradoContratoTest.php` | 🟡 prova o recebimento do Inter; o BB depende do CU-21 ou do CU-22 | 🟡 títulos migrados sem `cliente_id`: o casamento por pagador não acontece |
| CU-24 | Baixa manual de um título, sem perder valor | UC-FUNI-01..04 (`Financeiro/Unificado/Index.casos.md`): parcial com split, acima do aberto quita só o aberto, cancelado recusa baixa (o UC fala em quitado ou cancelado; o teste só exercita o cancelado), conta bancária de outra empresa recusada | `Modules/Financeiro/Tests/Feature/BaixaConservacaoValorContratoTest.php` | ✅ | ? |
| CU-25 | ~~Parcelas esquecidas ficam para a revisão dele~~ (§4) | nenhum | — | descartado: decisão [W] 2026-12-08, as parcelas migram como estão | — |

**Resumo da coluna Capacidade (CI), 26 casos: ✅ 10 · 🟡 11 · ❌ 4 · descartado 1.**
- ✅ CU-01, 05, 07, 08, 10, 13, 15, 16, 22, 24
- 🟡 CU-02, 03, 04, 06, 11, 12, 17, 19, 20, 23, 26
- ❌ CU-09, 14, 18, 21
- descartado: CU-25

**Travam a virada:**
- **CU-21** — boleto BB pela API (o driver não existe); a baixa pela API também entra nele, o CU-22 prova só
  a baixa pelo arquivo de retorno.
- **CU-14** — primeira nota autorizada; fecha na homologação, junto com o CU-04 (2.822 itens CSOSN 500,
  valor): a nota de homologação com cliente contribuinte da mesma UF prova se o ST fica zero.
- **Títulos migrados sem `cliente_id`** — impede o CU-23 de casar pagamento por pagador (conserto do
  importador no #12114). O CU-25 (títulos para revisão) saiu da lista: descartado pelo [W] em 2026-12-08.
- **CU-18** — o plano (`02-plano-migracao.md`) trata o P-155 como trava das Etapas 3 e 4; o §6 mostra que
  isso só vale se a empresa 4 seguir emitindo. Fica como trava condicional até o Ricardo responder.
- Na 199: as pendências da coluna "Na 199" do CU-01, 02, 04, 06, 11, 12, 13, 17, 18, 20 e 23, que o plano
  já lista.

Não trava: o estoque (CU-08 e CU-09). Os produtos estão com `enable_stock = 0` e a decisão [W] de 13/11 é
que ele não controla estoque no oimpresso; se isso mudar, o CU-08 passa a travar.

## 3. A tributação fora da regra (CU-19)

**O que o [W] disse (2026-12-08):** um cliente pede que as notas saiam com uma tributação que não é a
correta. O Camargo sabe que o contador não aprovou e emite assim para não perder o cliente.

**Duas leituras possíveis, e o canon já registra a primeira.**

**(A) O tempero sai como substituído.** O código guarda o pedido do [F] de 2026-11-04 com o caso do Ricardo
(`Modules/NfeBrasil/Services/Tributacao/CoerenciaFiscalDoItem.php`, cabeçalho): *"O Ricardo vai poder
emitir com o CST e o CFOP que está emitindo (ele sabe que não é recomendável, mas faz para não perder o
cliente), mas o sistema vai avisar que está errado."* Quem envasa tempero da lista do ST deveria reter o
ST (CFOP 5401, CSOSN 201); ele emite 5405 + CSOSN 500 ("ST já retido"). O banco confirma: 2.822 itens
5405 + 500 no período e `vICMSST` zero no XML de todos. **O aviso já está construído e testado:** a marca
"esta empresa é substituta" na configuração padrão grava e avisa ao salvar (UC-NFCD-07,
`ConfigDefault.casos.md`, persona Ricardo, ✅ pass), e a nota emitida com a marca guarda o aviso por item
(UC-NFTR-41, `CoerenciaFiscalAvisoTest`, ✅ pass). Que a nota sai com 5405 + 500 com a marca ligada não tem
teste: fecha na homologação (CU-14). Mas no banco isso vale para **todos** os
clientes, não para um.

**(B) Um cliente com tipo de venda próprio.** A regra normal do alho (07032090) e dos desidratados (07129090) no Simples é
**5102 + CSOSN 400**. Dois tipos de venda, com nome de cliente, mandam esses mesmos produtos com outra
tributação:

| Tipo (código) | Última alteração | Natureza (código) | Cliente (código Delphi) | Itens no período | Antes, o mesmo cliente comprava |
|---|---|---|---|---|---|
| 16 | 2026-04-30 | 1000 "venda de mercadoria" | 123-2 | 5 itens de alho com **CSOSN 101**, na venda de 2026-04-29 | empresa 4: 12 itens CST 20 e 1 bonificação |
| 16 | idem | idem | 7-5 | 3 itens de alho com CSOSN 102 | — |
| 18 | 2026-09-14 | 1002 "venda de produto", alterada em 2026-10-14 | 12-5 e 15-5 (duas lojas da mesma rede, pelo nome do tipo) | 11 itens com **CSOSN 102** e 7 **sem CFOP nem CST**, em 13 e 14/10 | 5102 + 400 (27 e 20 itens) até 12/10 |

**Leitura.** O CSOSN 400 diz que a mercadoria não é tributada pelo Simples. O **101** destaca crédito de
ICMS para quem compra; o **102** diz que é tributada pelo Simples, sem crédito. Para o comprador, o 101
é o que tem vantagem direta (o crédito); por isso o tipo 16 é o candidato mais forte a "o cliente
pediu". O tipo 18 é o mais recente e ainda saiu com 7 itens sem CFOP nem CST. **Qual é o caso (A, o tipo 16, o
tipo 18, ou mais de um) é a pergunta 1 do §5.** O tempero não está nos tipos 16 e 18: os 7 itens sem CFOP nem CST do tipo 18 são 6 de alho e 1 de
desidratado. Os 9 itens de tempero sem CFOP do §1 são de "venda simples", não deste caso.

**O oimpresso hoje, para (B).** Emitir assim é possível: a operação própria tem regra própria por NCM
(UC-FNFE-59/60, é como a bonificação funciona). **Avisar não acontece.** O verificador
`Modules/NfeBrasil/Services/Tributacao/CoerenciaFiscalDoItem.php` (`avisos($crt, $cfop, $cst, $csosn,
$cest, $substituto)`) não recebe o NCM nem a regra padrão do NCM, e o UC-NFTR-40 diz que "5102+CSOSN 102
não avisam". Nada compara a regra da operação com a regra padrão do mesmo NCM.

**Pedido novo P-258, só para (B)** (tela `NfeBrasil/Tributacao/Index`, marca fiscal, cliente Sabor Brasil). Estende o
dono que já existe (`CoerenciaFiscalDoItem` passa a receber a regra padrão do NCM), não abre verificador
paralelo; e a marca "exceção do cliente" vale também para (A):

> **Dado** o NCM 07032090 com a regra padrão 5102 + CSOSN 400 e uma operação própria que o manda sair
> como 5102 + CSOSN 101 · **Quando** a regra da operação é salva · **Então** ela grava e avisa que diverge
> da regra padrão do mesmo NCM, dizendo qual é a padrão · **E** a operação pode ser marcada "exceção do
> cliente, não aprovada pelo contador", com quem marcou e quando · **E** a nota emitida por essa operação
> guarda o aviso por item (UC-NFTR-41) e aparece na Saúde fiscal (UC-NFTR-43), sem relatório novo. O
> fechamento do mês para o contador (UC-NFTR-26) hoje não lê o aviso; incluí-lo é parte do pedido.

O aviso ao salvar entra no mesmo ponto que já avisa hoje (`TributacaoController`, ao gravar a regra).

Testes que nascem com ele: operação 101 para NCM cuja padrão é 400 avisa; operação igual à padrão não
avisa (controle); a marca grava autor e data; a Saúde fiscal só lista notas da própria empresa (tenant 98 × outra empresa); o fechamento do mês (UC-NFTR-26) mostra a nota da operação marcada. Hoje nenhum assert cobre o CSOSN 101 em 5102; o UC-NFTR-40 cita só o 102.
À parte: 7 itens do tipo 18 saíram sem CFOP nem CST no Delphi; conferir na homologação que o oimpresso
não emite item sem CFOP ou CST (não medido aqui). A decisão de emitir assim é do dono (Ricardo); o sistema registra e mostra. Antes de construir, a [E] (advogada)
olha o desenho: a marca guarda a prova de que a empresa sabia da divergência, e isso tem efeito para o
cliente e para a WR.

## 4. Parcelas esquecidas ficam para revisão (CU-25) — DESCARTADO

> **Decisão [W] 2026-12-08:** as parcelas migram do jeito que estão, sem marca, sem revisão e sem nenhuma
> alteração nossa. O P-259 fica registrado como descartado e o PR que o implementava (#12115) foi fechado
> sem merge. O texto abaixo é o registro da medição e da proposta, mantido como histórico.

**O que o [W] disse (2026-12-08):** o financeiro deve ter parcelas que ele esqueceu de baixar. Essas têm
de ficar para a revisão do Camargo.

**O que o banco mostra:** 553 parcelas a receber em aberto vencidas há mais de 30 dias, de 112 clientes,
de 2019 a 2026. O Delphi não tem outra prova de pagamento além da baixa: retorno bancário só de setembro
a outubro de 2026, conciliação vazia, caixa sem abertura desde 2018-08-21. Pela data de pagamento gravada, nenhuma
parcela tem pagamento depois de 2026-02-09 e antes de 2026-09-15 (as 45 de setembro e outubro entraram por um retorno
processado em 14/10).

**Isto muda duas decisões anteriores, pelo mesmo dono.** No plano, a Fase 7 diz "título vencido há mais
de 365 dias, sem boleto e sem movimento fica fora"; a revisão de 13/11 diz "importar como estão; na Etapa
8 a [M] confere com o Ricardo". O importador cumpre só em parte a primeira: ele marca, não exclui. Agora: a parcela entra **marcada para revisão do dono (Ricardo)**, não como dívida viva.

**O que existe hoje.** `scripts/legacy-migration/import-financeiro.py` marca
`metadata.is_write_off_candidate` só quando a parcela venceu há 365 dias ou mais **contados do dia da
importação** (`date.today()`), sem boleto, sem juros e sem desconto; os scripts SQL do Martinho
(`scripts/legacy-migration/sql-martinho-financeiro/`) gravam a mesma marca. **Nenhum código PHP ou TS lê
essa marca** (busca no `main`: zero). Pelo critério dela (vencida há 365 dias ou mais no corte, sem nosso
número, sem juros e sem desconto) ela pega **43 das 553** (o mesmo número com `<` e com `<=` no limite); 369 das 553 têm nosso número. E os títulos migrados estão sem `cliente_id`, o que impede revisar por cliente.

**Pedido novo P-259** (tela `Financeiro/Unificado/Index`, marca valor, cliente Sabor Brasil):

> **Dado** uma parcela a receber migrada do Delphi, em aberto e vencida há mais de 30 dias **na data do
> corte da migração** · **Quando** a migração grava o título · **Então** ele entra em aberto, marcado
> "a revisar (migrado)", fora da régua de cobrança e do aviso de atraso ao cliente, e aparece num filtro
> próprio do Financeiro, agrupado por cliente · **Quando** o dono baixa, cancela ou confirma que segue
> em aberto · **Então** a marca sai e fica o registro de quem decidiu e quando · **E** o boleto pago que
> chegar pelo banco baixa o título normalmente (UC-FBOL-01).

A marca nova **substitui** a `is_write_off_candidate`: o importador passa a gravar "a revisar (migrado)" pelo
critério do corte e deixa de gravar a antiga, que hoje ninguém lê. Duas marcas com sentido parecido seriam a
máquina paralela que o §3 evita.

Testes que nascem com ele (corte de 30 dias, decisão [W] 2026-12-08): 31 dias vencida no corte é marcada, 30 e 29 não (o corte é a data da migração);
o filtro mostra só as marcadas; um título marcado com vencimento numa data de etapa da régua não é cobrado, e o controle sem a marca na mesma data é (a régua só olha vencimento em data de etapa, então título antigo sem esse controle passaria por vácuo); baixar tira a marca e grava o autor; o
tenant 98 não vê as de outra empresa. Depende de os títulos migrados terem cliente.

## 5. Perguntas para o Ricardo / [W]

| # | Pergunta | Bloqueia |
|---|---|---|
| 1 | A tributação não aprovada é (A) o tempero como substituído, (B) o tipo 16, (B) o tipo 18, ou mais de um? E a 199 deve ser marcada como substituta (toda nota de tempero sai com aviso)? | CU-19, CU-04 |
| 2 | ~~O corte da revisão é "vencida há mais de 30 dias na data da migração"?~~ Não se aplica mais: o [W] descartou a revisão em 2026-12-08 (o corte chegou a ir de 30 para 90 dias e voltar no mesmo dia). | CU-25 |
| 3 | Qual configuração da D-11 a 199 usa (libera a comissão quando o cliente paga cada parcela, como no Delphi)? | CU-06 |
| 4 | Empresa 4 em Regime Normal: o tempero sai 5405 + CST 10 sem ST (como hoje, e como o UC-NFIM-05 trava) ou com ST (como o UC-VST-06)? Pergunta para o contador | CU-26 |

Já decidido e não reaberto aqui: dois locais emissores e balanço não trava (13/11), BB pela API (18/11),
momento da comissão (D-11, 04/11).

## 6. O que esta medição acrescenta ao plano

- **Janela.** O "12 meses" da revisão de 13/11 vai até 13/11: refazendo nesta cópia a partir de
  2025-11-13 dão as mesmas **385 vendas** que o plano. Este documento usa 27/10 a 26/10, o fim da cópia;
  por isso 392. Nessa janela de 13/11 há 292 NF-e autorizadas, 66 canceladas e 22 registros de balanço;
  o plano cita 276 notas e 41 cancelamentos sem dizer o filtro, então esses dois números não dão para
  reconciliar daqui.
- **Empresa 4 em Regime Normal.** O plano diz que, pelo XML de 222 notas desde 2024, nenhuma saiu pelo
  regime normal. Nesta cópia, de 2025-10-27 a 2026-03-23, **73 notas autorizadas da empresa 4 têm CRT 3**
  no XML gravado no Delphi (campo `ARQUIVO_XML`), 67 com CST 10. As duas medições divergem; a desta cópia
  tem a consulta e o script abaixo. O gabarito de 13/11 diz que as 222 têm CRT 1,
  "inclusive a única da empresa 4"; esta cópia também tem 1 nota CRT 1 da empresa 4, mas tem outras 73 com
  CRT 3. A fonte do gabarito não está registrada no plano, então a diferença fica sem explicação daqui. Para decidir
  o local de Regime Normal vale esta medição, que conta todas as autorizadas da janela. Isso pesa no CU-18 e na importação das notas históricas.
- **CST 10 sem ST.** O XML das notas autorizadas da empresa 4 tem 729 itens 5405 + CST 10, todos com
  `vICMSST` zero; os 18 itens CSOSN 500 de lá e os 2.397 da empresa 5 também. No oimpresso, o CSV importado não tem
  MVA na linha CST 10, então o motor dá ST zero (teste do UC-NFIM-05); o aceite do P-153 pede ST com MVA;
  e o UC-NFTR-40 avisa a combinação. O
  plano e o P-153 citam "215 itens com ST" desde 2024; nesta cópia, em 12 meses, nenhum item tem ST no
  XML. O conflito vai ao contador (§5); o documento não decide qual regra é a certa.
- **Parcelas em aberto.** 591 abertas, 561 vencidas até 26/10. O plano cita 581 sem dizer o corte; com
  vencimento até 13/11 dá 583. Diferença de corte, não de dado.
- **"A empresa 4 ainda emite"** (decisão de 13/11) × última nota autorizada da empresa 4 em 2026-03-23
  nesta cópia. Configurar os dois locais (P-155) segue valendo para o histórico; se ela não emitir mais,
  o regime por local deixa de travar a virada. Vai para o Ricardo junto com o §5.
- **Retorno bancário.** O perfil de 29/10 diz que não havia baixa por retorno; esta cópia tem 45 baixas
  pelo arquivo de retorno CNAB (15/09 a 14/10), como a revisão de 13/11 já registrava.
- **Boletos.** O perfil de 29/10 cita "188 a receber por boleto em 12 meses" e diz que não conseguiu
  reproduzir o número. Aqui: 163 títulos com boleto emitidos de 27/10 a 26/10 (117 BB + 46 Inter; 164 linhas de boleto), contados pela data
  de emissão do título. Não dá para reconciliar com um número que a própria fonte não reproduziu.
- **Tabela de preço.** O plano dizia que o % por item não era importado (linhas 51 e 84 dele). O #10163
  (2026-10-29) fechou isso no importador; e nas tabelas usadas no período nenhum preço tem margem fixa, então
  todos entram como preço fixo. Na 199 falta aplicar o importador.
- **PIS/COFINS.** O plano (Conferência fiscal, 13/11) diz que o oimpresso grava CST 07 fixo, com a
  R-NFE-025b pendente. A R-NFE-025b entrou em 13/11 (#10877) e o `NfeEmissaoPorItemTest` prova CST 01 e 06
  no XML; o plano ficou atrás.
- **ST no CSOSN 500.** O plano afirma que o motor do oimpresso não recalcula ST nesse caso. Não achei teste
  que prove isso para cliente contribuinte da mesma UF; por isso o CU-04 fica 🟡.
- **Comissão.** O fechamento não parou de todo em 2022: há um em 2026-10-04.
- **Duplicar venda.** Segue em uso (25 em 12 meses). O plano cita 106 usos com "duplic" no log da tela de
  venda; aqui são 108 desde sempre, contando também os campos `EVENTO` e `MENSAGEM` do log (o plano não
  registra o filtro).

## 7. Próximos passos

1. Registrar os dois pedidos (CU-19 §3 e CU-25 §4) com `npm run casos:novo`, no `main` atualizado.
2. Construir CU-21 (driver da API do BB, US-PG-014) num PR próprio (o CU-25 foi descartado), com os testes listados,
   dupla prova e aprovação [W] antes do merge (regra mestre de valor). CU-19 depois da resposta do §5.
3. No **P-153** (já com o Sabor Brasil e já com o CSOSN 500 no "Fazer"): acrescentar o **teste** de que o
   CSOSN 500 para contribuinte da mesma UF não recalcula ST. Registrar UC-BBC-01..04 e UC-DESC-01..07 no
   `.casos.md` do PaymentGateway (hoje só no teste). Dar teste ao `import-tabelas-preco.py`. Criar o UC da
   devolução 1411 + 500.
4. Fazer a conferência na tela que a Etapa 1 pede (biz=1 em produção, staging para o que grava).

## Consultas usadas

```sql
-- vendas 12m por tipo e empresa
SELECT TRIM(VENDA_TIPO), CODEMPRESA, COUNT(*), MIN(DT_EMISSAO), MAX(DT_EMISSAO)
FROM VENDA WHERE DT_EMISSAO>=DATE '2025-10-27' GROUP BY 1,2;
SELECT TRIM(STATUS), TRIM(SITUACAO), COUNT(*) FROM VENDA WHERE DT_EMISSAO>=DATE '2025-10-27' GROUP BY 1,2;
-- tabela de preço e comissão (vendas ativas)
SELECT COUNT(*), SUM(CASE WHEN CODPRODUTO_TABELA<>0 THEN 1 ELSE 0 END), SUM(CASE WHEN COMISSAO_REPRESENTANTE>0 THEN 1 ELSE 0 END)
FROM VENDA WHERE DT_EMISSAO>=DATE '2025-10-27' AND STATUS NOT LIKE 'INATIVO%';
SELECT CODCONDICAOPAGTO, COUNT(*) FROM VENDA WHERE DT_EMISSAO>=DATE '2025-10-27' GROUP BY 1;
-- notas
SELECT CODEMPRESA, TRIM(NF_SITUACAO), COUNT(*), MIN(NF_DT_EMISSAO), MAX(NF_DT_EMISSAO)
FROM NOTA_FISCAL WHERE NF_DT_EMISSAO>=DATE '2025-10-27' GROUP BY 1,2;
SELECT TRIM(TIPO_OPERACAO), COUNT(*), MIN(DT_RECEBIMENTO), MAX(DT_RECEBIMENTO) FROM NOTA_FISCAL_EVENTOS GROUP BY 1;
-- tributação dos itens, geral e por cliente
SELECT VP.CODNF_CFOP, VP.CODNF_CST, COUNT(*) FROM VENDA_PRODUTO VP JOIN VENDA V ON V.CODIGO=VP.CODVENDA
WHERE V.DT_EMISSAO>=DATE '2025-10-27' AND V.STATUS NOT LIKE 'INATIVO%' GROUP BY 1,2;
SELECT V.PESSOA_RESPONSAVEL_CODIGO, V.CODEMPRESA, TRIM(V.VENDA_TIPO), VP.CODNF_CFOP, VP.CODNF_CST, COUNT(*)
FROM VENDA_PRODUTO VP JOIN VENDA V ON V.CODIGO=VP.CODVENDA
WHERE V.DT_EMISSAO>=DATE '2025-10-27' AND V.STATUS NOT LIKE 'INATIVO%' GROUP BY 1,2,3,4,5;
SELECT CODIGO, CODNF_NATUREZA_OPERACAO_PADRAO, DT_ALTERACAO FROM VENDA_TIPO WHERE CODIGO IN (12,15,16,18);
SELECT CODIGO, DT_ALTERACAO FROM NF_NATUREZA_OPERACAO WHERE CODIGO IN (998,999,1000,1002);
-- boletos e baixa
SELECT B.CODBANCO, COUNT(*), SUM(CASE WHEN B.DESCONTO>0 THEN 1 ELSE 0 END), SUM(CASE WHEN B.JUROS_MORA>0 THEN 1 ELSE 0 END),
       SUM(CASE WHEN B.MULTA>0 THEN 1 ELSE 0 END), MAX(F.EMISSAO)
FROM BOLETOS B JOIN FINANCEIRO F ON F.CODIGO=B.CODFINANCEIRO WHERE F.EMISSAO>=DATE '2025-10-27' GROUP BY 1;
SELECT TRIM(BAIXA_ORIGEM), COUNT(*), MIN(DATAPAGTO), MAX(DATAPAGTO) FROM FINANCEIRO WHERE DATAPAGTO>=DATE '2025-10-27' GROUP BY 1;
-- parcelas em aberto vencidas há mais de 30 dias (corte 2026-10-26)
SELECT EXTRACT(YEAR FROM VENCTO), COUNT(*), SUM(CASE WHEN VENCTO < DATE '2026-09-26' THEN 1 ELSE 0 END),
       SUM(CASE WHEN EXISTS(SELECT 1 FROM BOLETOS B WHERE B.CODFINANCEIRO=F.CODIGO) THEN 1 ELSE 0 END)
FROM FINANCEIRO F WHERE TRIM(TIPO)='A RECEBER' AND TRIM(STATUS)='ATIVO' AND DT_EXCLUSAO IS NULL GROUP BY 1;
SELECT COUNT(*), COUNT(DISTINCT PESSOA_RESPONSAVEL_CODIGO) FROM FINANCEIRO
WHERE TRIM(TIPO)='A RECEBER' AND TRIM(STATUS)='ATIVO' AND DT_EXCLUSAO IS NULL AND VENCTO < DATE '2026-09-26';
-- CRT e CST no XML das notas autorizadas (lido em Python: regex <CRT> e <CST>/<CSOSN> em ARQUIVO_XML)
SELECT CODEMPRESA, ARQUIVO_XML FROM NOTA_FISCAL WHERE NF_DT_EMISSAO>=DATE '2025-10-27' AND NF_SITUACAO='Autorizada';
SELECT CODEMPRESA, COUNT(*), SUM(CASE WHEN TRIM(NF_PROTOCOLO_CANCELAMENTO)<>'' THEN 1 ELSE 0 END)
FROM NOTA_FISCAL WHERE NF_DT_EMISSAO>=DATE '2025-10-27' AND NF_SITUACAO='Cancelada' GROUP BY 1;
-- NCM dos tipos especiais e ST gravado por CST
SELECT TRIM(V.VENDA_TIPO), V.PESSOA_RESPONSAVEL_CODIGO, TRIM(VP.CODNF_NCM), VP.CODNF_CFOP, VP.CODNF_CST, COUNT(*)
FROM VENDA_PRODUTO VP JOIN VENDA V ON V.CODIGO=VP.CODVENDA
WHERE V.DT_EMISSAO>=DATE '2025-10-27' AND V.STATUS NOT LIKE 'INATIVO%' GROUP BY 1,2,3,4,5;
SELECT VP.CODNF_CST, COUNT(*), SUM(CASE WHEN VP.NF_VICMSST>0 THEN 1 ELSE 0 END), SUM(CASE WHEN VP.NF_VICMSSTRET>0 THEN 1 ELSE 0 END),
       SUM(CASE WHEN VP.NF_PMVAST>0 THEN 1 ELSE 0 END)
FROM VENDA_PRODUTO VP JOIN VENDA V ON V.CODIGO=VP.CODVENDA WHERE V.DT_EMISSAO>=DATE '2025-10-27' AND V.STATUS NOT LIKE 'INATIVO%' GROUP BY 1;
-- janela do plano (desde 2025-11-13), comissão, duplicar, vencidas até o corte
SELECT COUNT(*) FROM VENDA WHERE DT_EMISSAO>=DATE '2025-11-13';
SELECT TRIM(NF_SITUACAO), COUNT(*) FROM NOTA_FISCAL WHERE NF_DT_EMISSAO>=DATE '2025-11-13' GROUP BY 1;
SELECT CODIGO, DT_FINANCEIRO FROM COMISSAO WHERE EXTRACT(YEAR FROM DT_FINANCEIRO)=2026;
SELECT COUNT(*), MAX(DATA) FROM HISTORICO WHERE DATA>=DATE '2025-10-27'
  AND (UPPER(EVENTO) CONTAINING 'DUPLIC' OR UPPER(MENSAGEM) CONTAINING 'DUPLIC' OR UPPER(TELA) CONTAINING 'DUPLIC');
SELECT COUNT(*) FROM FINANCEIRO WHERE TRIM(TIPO)='A RECEBER' AND TRIM(STATUS)='ATIVO' AND DT_EXCLUSAO IS NULL AND VENCTO<=DATE '2026-10-26';
-- tabela de preço: % por item nas tabelas usadas
SELECT COUNT(*), SUM(CASE WHEN PERC_DESCONTO>0 THEN 1 ELSE 0 END), SUM(CASE WHEN PERC_ACRESCIMO>0 THEN 1 ELSE 0 END)
FROM PRODUTO_TABELA_PRECO WHERE CODPRODUTO_TABELA IN
  (SELECT DISTINCT CODPRODUTO_TABELA FROM VENDA WHERE DT_EMISSAO>=DATE '2025-10-27' AND CODPRODUTO_TABELA>0);
SELECT COUNT(*), SUM(CASE WHEN PERC_DESCONTO>0 OR PERC_ACRESCIMO>0 THEN 1 ELSE 0 END)
FROM PRODUTO_TABELA_PRECO WHERE DT_ALTERACAO>=DATE '2025-10-27';
SELECT COUNT(DISTINCT CODPRODUTO_TABELA) FROM VENDA WHERE DT_EMISSAO>=DATE '2025-10-27' AND CODPRODUTO_TABELA>0;
-- clientes e produtos vendidos, cadastros alterados, contas
SELECT COUNT(DISTINCT PESSOA_RESPONSAVEL_CODIGO) FROM VENDA WHERE DT_EMISSAO>=DATE '2025-10-27' AND STATUS NOT LIKE 'INATIVO%';
SELECT COUNT(DISTINCT VP.CODPRODUTO), COUNT(*) FROM VENDA_PRODUTO VP JOIN VENDA V ON V.CODIGO=VP.CODVENDA
WHERE V.DT_EMISSAO>=DATE '2025-10-27' AND V.STATUS NOT LIKE 'INATIVO%';
SELECT COUNT(*) FROM PESSOAS WHERE DT_ALTERACAO>=DATE '2025-10-27';
SELECT COUNT(*) FROM PRODUTO WHERE DT_ALTERACAO>=DATE '2025-10-27';
SELECT CODIGO, ATIVO FROM CONTAS;
-- das 553: com linha em BOLETOS
SELECT SUM(CASE WHEN EXISTS(SELECT 1 FROM BOLETOS B WHERE B.CODFINANCEIRO=F.CODIGO) THEN 1 ELSE 0 END) FROM FINANCEIRO F
WHERE TRIM(TIPO)='A RECEBER' AND TRIM(STATUS)='ATIVO' AND DT_EXCLUSAO IS NULL AND VENCTO < DATE '2026-09-26';
-- marca de 365 dias do importador, aplicada às 553 (aproximação: o importador usa a data da execução)
SELECT COUNT(*), SUM(CASE WHEN TRIM(BOLETO_NOSSO_NR)<>'' THEN 1 ELSE 0 END),
       SUM(CASE WHEN VENCTO < DATE '2025-10-26' AND COALESCE(TRIM(BOLETO_NOSSO_NR),'')='' AND COALESCE(JUROS,0)=0
                 AND COALESCE(DESCONTO,0)=0 THEN 1 ELSE 0 END)
FROM FINANCEIRO WHERE TRIM(TIPO)='A RECEBER' AND TRIM(STATUS)='ATIVO' AND DT_EXCLUSAO IS NULL AND VENCTO < DATE '2026-09-26';
-- vendas que movimentaram estoque
SELECT COUNT(DISTINCT CODVENDA), COUNT(*) FROM PRODUTO_MOVIMENTO WHERE DT_ALTERACAO>=DATE '2025-10-27' AND TRIM(TIPO_MOVIMENTO)='S';
SELECT TRIM(V.STATUS), COUNT(*) FROM VENDA V WHERE V.DT_EMISSAO>=DATE '2025-10-27' AND V.STATUS NOT LIKE 'INATIVO%'
  AND NOT EXISTS (SELECT 1 FROM PRODUTO_MOVIMENTO PM WHERE PM.CODVENDA=V.CODIGO AND TRIM(PM.TIPO_MOVIMENTO)='S') GROUP BY 1;
-- vendas ativas que movimentaram estoque (pela data da venda)
SELECT COUNT(*), SUM(CASE WHEN EXISTS(SELECT 1 FROM PRODUTO_MOVIMENTO PM WHERE PM.CODVENDA=V.CODIGO AND TRIM(PM.TIPO_MOVIMENTO)='S') THEN 1 ELSE 0 END)
FROM VENDA V WHERE V.DT_EMISSAO>=DATE '2025-10-27' AND V.STATUS NOT LIKE 'INATIVO%';
SELECT COUNT(*) FROM PRODUTO_MOVIMENTO PM JOIN VENDA V ON V.CODIGO=PM.CODVENDA
WHERE V.DT_EMISSAO>=DATE '2025-10-27' AND V.STATUS NOT LIKE 'INATIVO%' AND TRIM(PM.TIPO_MOVIMENTO)='S';
-- % por item sem contagem dupla
SELECT COUNT(*), SUM(CASE WHEN PERC_DESCONTO>0 OR PERC_ACRESCIMO>0 THEN 1 ELSE 0 END), SUM(CASE WHEN PERC_DESCONTO>0 AND PERC_ACRESCIMO>0 THEN 1 ELSE 0 END)
FROM PRODUTO_TABELA_PRECO WHERE CODPRODUTO_TABELA IN
  (SELECT DISTINCT CODPRODUTO_TABELA FROM VENDA WHERE DT_EMISSAO>=DATE '2025-10-27' AND CODPRODUTO_TABELA>0);
-- representante, nota reemitida, duplicar (sempre), contas a pagar, caixa, itens sem CFOP
SELECT PESSOA_REPRESENTANTE_CODIGO, COUNT(*) FROM VENDA WHERE DT_EMISSAO>=DATE '2025-10-27' GROUP BY 1;
SELECT TRIM(SITUACAO), COUNT(*) FROM VENDA WHERE DT_EMISSAO>=DATE '2025-10-27' GROUP BY 1;
SELECT COUNT(*), MAX(DATA) FROM HISTORICO
WHERE UPPER(EVENTO) CONTAINING 'DUPLIC' OR UPPER(MENSAGEM) CONTAINING 'DUPLIC' OR UPPER(TELA) CONTAINING 'DUPLIC';
SELECT COUNT(*) FROM FINANCEIRO WHERE TRIM(TIPO) CONTAINING 'PAGAR' AND EMISSAO>=DATE '2025-10-27';
SELECT MAX(DATA_ABERTURA) FROM CAIXA;
SELECT CASE WHEN VP.CODNF_CFOP IS NULL THEN 'nulo' ELSE 'vazio' END, COUNT(*) FROM VENDA_PRODUTO VP JOIN VENDA V ON V.CODIGO=VP.CODVENDA
WHERE V.DT_EMISSAO>=DATE '2025-10-27' AND V.STATUS NOT LIKE 'INATIVO%' AND COALESCE(TRIM(VP.CODNF_CFOP),'')='' GROUP BY 1;
-- margem fixa nas tabelas usadas
SELECT TRIM(TEM_MARGEM_FIXA_CONTIBUICAO), SUM(CASE WHEN PERC_DESCONTO>0 OR PERC_ACRESCIMO>0 THEN 1 ELSE 0 END), COUNT(*)
FROM PRODUTO_TABELA_PRECO WHERE CODPRODUTO_TABELA IN
  (SELECT DISTINCT CODPRODUTO_TABELA FROM VENDA WHERE DT_EMISSAO>=DATE '2025-10-27' AND CODPRODUTO_TABELA>0) GROUP BY 1;
-- eventos de cancelamento por empresa; histórico do cliente 123-2; tempero sem CFOP por tipo
SELECT CODEMPRESA, TRIM(TIPO_OPERACAO), COUNT(*), MIN(DT_RECEBIMENTO) FROM NOTA_FISCAL_EVENTOS GROUP BY 1,2;
SELECT TRIM(V.VENDA_TIPO), VP.CODNF_CST, COUNT(*) FROM VENDA_PRODUTO VP JOIN VENDA V ON V.CODIGO=VP.CODVENDA
WHERE V.PESSOA_RESPONSAVEL_CODIGO='123-2' AND V.DT_EMISSAO>=DATE '2025-10-27' AND V.STATUS NOT LIKE 'INATIVO%' GROUP BY 1,2;
SELECT TRIM(V.VENDA_TIPO), COUNT(*) FROM VENDA_PRODUTO VP JOIN VENDA V ON V.CODIGO=VP.CODVENDA
WHERE V.DT_EMISSAO>=DATE '2025-10-27' AND V.STATUS NOT LIKE 'INATIVO%' AND TRIM(VP.CODNF_NCM)='21039021'
  AND COALESCE(TRIM(VP.CODNF_CFOP),'')='' GROUP BY 1;
-- boletos por título
SELECT B.CODBANCO, COUNT(*), COUNT(DISTINCT B.CODFINANCEIRO) FROM BOLETOS B JOIN FINANCEIRO F ON F.CODIGO=B.CODFINANCEIRO
WHERE F.EMISSAO>=DATE '2025-10-27' GROUP BY 1;
-- estoque e telas
SELECT TRIM(TIPO_MOVIMENTO), TRIM(TIPO_USO), COUNT(*) FROM PRODUTO_MOVIMENTO WHERE DT_ALTERACAO>=DATE '2025-10-27' GROUP BY 1,2;
SELECT COUNT(DISTINCT EXTRACT(YEAR FROM DATA)*100+EXTRACT(MONTH FROM DATA)), COUNT(*) FROM BALANCO WHERE DATA>=DATE '2025-10-27';
SELECT COUNT(DISTINCT CODVENDA), COUNT(*) FROM PRODUTO_MOVIMENTO WHERE DT_ALTERACAO>=DATE '2025-10-27' AND TRIM(TIPO_MOVIMENTO)='E';
SELECT TRIM(FORMULARIO), COUNT(*), MAX(DATA) FROM HISTORICO_EDITANDO WHERE DATA>=DATE '2025-10-27' GROUP BY 1;
```

CRT e CST das notas autorizadas, lidos do XML gravado no Delphi (Python, driver `fdb`, só leitura):

```python
import re, collections
contagem, itens = collections.Counter(), collections.Counter()
cur = con.cursor()  # con = firebird_connect(..., path_override=<cópia Auditar>)
cur.execute("SELECT CODEMPRESA, ARQUIVO_XML FROM NOTA_FISCAL "
            "WHERE NF_DT_EMISSAO>=DATE '2025-10-27' AND NF_SITUACAO='Autorizada'")
for emp, xml in cur:
    xml = xml.read() if hasattr(xml, "read") else xml
    xml = xml.decode("latin-1", "ignore") if isinstance(xml, bytes) else (xml or "")
    crt = re.search(r"<CRT>(\d)</CRT>", xml)
    csts = set(re.findall(r"<(?:CST|CSOSN)>(\d+)</(?:CST|CSOSN)>", xml))
    contagem[(emp, crt and crt.group(1), "10" in csts)] += 1
    # por item (3.144 itens 5405, 729 CST 10, ST zero):
    for det in re.findall(r"<det .*?</det>", xml, re.S):
        cfop = re.search(r"<CFOP>(\d+)</", det)
        cst = re.search(r"<(?:CST|CSOSN)>(\d+)</", det)
        st = re.search(r"<vICMSST>([\d.]+)</", det)
        itens[(emp, crt and crt.group(1), cfop and cfop.group(1), cst and cst.group(1), bool(st and float(st.group(1)) > 0))] += 1
```

**Limites.** O log de telas (`HISTORICO`) vai só até 2026-05-15; o de edição (`HISTORICO_EDITANDO`) até
26/10. Os itens "sem CFOP" incluem 12 com o campo nulo e 7 vazio. A linha "Fora de uso" vem de uma varredura das 409 tabelas: contagem de linhas e a data mais recente de
cada coluna de data (script de medição fora do repo; refazer com as consultas acima por tabela). "Esqueceu de baixar" é a leitura do [W] somada às fontes vazias, não prova: só o extrato do BB e
do Inter confirma. O veredito ✅ é do teste na lane, não de uso em produção na empresa 199.
