---
slug: 06-sabor-brasil-plano
cliente: Cliente_E360F9
business_id_oimpresso: 199
date: 2026-10-29
controlador: Wagner
---

# Plano de migração — Sabor Brasil (`Cliente_E360F9` → `business_id = 199`)

> Etapas do início à conclusão. Segue o [pattern canônico de migração](../../../reference/migracao-officeimpresso-pattern.md) (importers em `scripts/legacy-migration/`, idempotência por `legacy_id`, audit JSON, dry-run antes de aplicar). Este documento **não repete** o pattern: diz o que é próprio deste cliente e o que fecha cada etapa.
>
> **Estado vivo não mora aqui** (tasks não vão em markdown, [ADR 0070](../../../decisions/0070-jira-style-task-management-current-md-removed.md)). Cada etapa fecha com um **recibo** (PR, audit JSON, run de teste, screenshot) — é ele que prova a conclusão, não um ✅ escrito à mão.
>
> Perfil e números de origem: [01-perfil.md](01-perfil.md).

## Visão geral

| # | Etapa | Dono | Fecha quando |
|---|---|---|---|
| 0 | Preparação técnica | Claude + [W] | adapter lê a versão 1514 sem erro e a empresa 199 está configurada para dois CNPJs |
| 1 | Casos de uso | [M] lista · Claude confere | toda linha da lista tem veredito ✅/🟡/❌ com prova |
| 2 | Construir o que falta | Claude · merge [W] | todo caso ❌/🟡 que trava a virada tem PR mergeado e teste verde |
| 3 | Configurar a empresa 199 | Claude · [M] confere | loja(s), regras fiscais, contas bancárias e representantes conferidos na tela |
| 4 | Migrar os dados | Claude · aprovação [W] por fase | todas as fases aplicadas com audit JSON e contagem origem = destino |
| 5 | Conferência dos números | Claude · [W] | dupla prova de totais por ano (Delphi × oimpresso) apresentada e aceita |
| 6 | Homologação com o cliente | [M] + Ricardo | Ricardo emite NF-e e boleto de teste e opera uma semana em paralelo |
| 7 | Virada | [W] + [M] | Delphi para de emitir; delta final migrado; primeira nota real autorizada |
| 8 | Acompanhamento e encerramento | [M] | 30 dias sem incidente aberto; perfil vai para `status: migrado` |

## Etapa 0 — Preparação técnica

1. **Adapter da versão 1514.** O intervalo conhecido vai até 1474. Rodar a introspecção de schema (`RDB$RELATION_FIELDS`) em `VENDA`, `VENDA_PRODUTO`, `FINANCEIRO`, `PESSOAS`, `PRODUTO`, `BOLETOS`, `COMISSAO_FINANCEIRO` e comparar com o que os importers esperam. Saída: diferenças registradas em `03-schema-v1514.md` nesta pasta + ajustes no `lib/firebird_reader.py`. (O agente cita um `firebird-schema-drift-by-version.md` em `memory/reference/`, mas ele **não existe** no repo em 2026-10-29.)
2. **Dois CNPJs, dois regimes.** Empresa 4 é Regime Normal, empresa 5 é Simples Nacional, e as duas vendem. **Decisão [W] 2026-10-29: uma empresa (199) com dois locais emissores**, não duas empresas. Consequência medida no código: o local emissor (`nfe_locais_emissores`) já tem CNPJ, IE e série próprios, mas o regime é um só por empresa (`nfe_business_configs.regime`, lido em 7 arquivos do NfeBrasil). Falta o **regime por local** — caso P-155 em `Fiscal/Config.casos.md`, que entra na Etapa 2 como trava da virada. **Bloqueia as Etapas 3 e 4** até ele estar pronto.
3. **Segredos.** Certificado A1, senhas de SEFAZ e credenciais de banco (Inter, BB) **não saem do Delphi pelo importer** (`EMPRESA_SECRET_FIELDS`). Ricardo/[W] cadastram direto no oimpresso; cópia em Vaultwarden.
4. **Congelar a foto de origem.** Registrar as contagens do [perfil §3](01-perfil.md) com data — é a régua da Etapa 5.

## Etapa 1 — Casos de uso

- **Fonte:** a Maiara lista, um caso por linha: *quem faz · o que faz · como faz hoje no Delphi · o que tem de sair · se trava a virada*.
- **Conferência:** para cada caso, Claude acha a tela no oimpresso e testa — produção só leitura na empresa de teste (biz=1), fluxo que grava (venda, NF-e, boleto) no **staging**. Veredito ✅/🟡/❌ com screenshot.
- **Registro:** caso 🟡/❌ entra como pedido pelo `npm run casos:novo -- --caso <caso.json>`, com `Clientes: Sabor Brasil`, no `.casos.md` da tela certa. Assim aparece na página "Casos de uso por tela". Caso que já existe como `[BACKLOG]` (ex.: duplicar venda) **ganha o cliente**, não vira pedido repetido.
- **Ponto de partida** (o que o banco mostra que ele usa — a lista da Maiara completa e corrige):

| Área | Uso medido no Delphi | O oimpresso hoje (pelo código, **não testado em produção**) |
|---|---|---|
| ICMS-ST com MVA, CST 10/20/60 e CSOSN 500 | 215 itens com ST, MVA 62,3% | 🟡 cálculo no XML existe (`NfeIcmsStNoXmlTest`); ST no total da venda em andamento (US-SELL-078, `Sells/Create.casos.md`) |
| Regras tributárias por regime/UF/CFOP | 22 regras | 🟡 `nfe_fiscal_rules` existe; falta carregar as 22 e conferir CST 20 (redução de base) |
| Duas empresas, dois regimes | 4 = Normal, 5 = Simples | 🟡 decidido: uma empresa com dois locais; falta o regime por local (P-155) |
| Bonificação (CFOP 5910) e "venda sem ST" | 8 + 184 vendas desde 2024 | ❓ a conferir como natureza de operação |
| Tabela de preço por cliente | 74 tabelas, 192 clientes | ✅ grupo de preço por cliente (`selling_price_groups` → `customer_groups` → `contacts`); importer `import-tabelas-preco.py` existe. ⚠️ ele grava só o **valor**; % de desconto/acréscimo por item (453/213 linhas) não é importado |
| Comissão por cliente, paga por parcela recebida | 1.643 lançamentos, 2%–15% | ❌ o oimpresso tem % por **vendedor** (`users.cmmsn_percent`), não por cliente, e calcula pela venda, não pelo recebimento |
| Boleto Inter e BB | Inter desde 2023, BB em 2026 | 🟡 Inter por API (`InterDriver`); BB só por CNAB (`BBCnabDriver`), sem API |
| Desconto no boleto pago até o vencimento | 52 clientes com 3/5/7% | ❌ o campo existe no cliente (`contacts.boleto_desconto_pontualidade_pct`) mas **ninguém o lê**; `InterDriver` não manda desconto |
| Juros e multa no boleto | por boleto | a conferir no `InterDriver` |
| Manifesto do destinatário / importação de XML de entrada | 453 notas (até 2023) | ✅ `ManifestacaoController` + `PuxarDfesRecebidosCommand`; entrada por XML em `ImportarXmlEntradaService` |
| Duplicar venda | 106 usos, último 2026-03 | 🟡 rota antiga `/sells/duplicate/{id}` existe; tela nova não tem o botão (`[BACKLOG]` em `Sells/Index.casos.md`) |
| Contas a receber por boleto | 188 títulos em 12 meses | ✅ Financeiro; pergunta aberta: por que só 18 baixados no Delphi |

## Etapa 2 — Construir o que falta

- Só entra o que a Etapa 1 marcou como **trava a virada**. O resto fica como pedido registrado.
- Um PR por caso, ≤300 linhas, teste citando o UC, lane MySQL real.
- **Valor e estoque** (ICMS-ST, desconto de boleto, comissão, tabela de preço) seguem a regra mestre: dupla prova do cálculo + tabela antes→depois + aprovação [W] antes do merge ([proibicoes.md](../../../proibicoes.md) §Cálculo de valor).
- Fecha quando: todo caso que trava está mergeado, verde no CI e com smoke em produção.

## Etapa 3 — Configurar a empresa 199

- Duas lojas na empresa 199, cada uma local emissor com o próprio CNPJ, IE, série e regime (Etapa 0.2); certificado A1 de cada CNPJ.
- As 22 regras tributárias, conferidas contra os CST/CFOP mais usados (perfil §3).
- Contas bancárias Inter (API) e BB; carteira, juros, multa, desconto.
- Usuários (4 no Delphi) com permissões; representantes como vendedores com o % certo.
- Fecha quando: [M] confere cada item na tela, com screenshot.

## Etapa 4 — Migrar os dados

Ordem prática do pattern, sem a fase de veículos (não é oficina), com dry-run e aprovação [W] em cada fase antes de aplicar:

| Ordem | Fase | Origem (contagem 2026-10-29) | Importer | Observação deste cliente |
|---|---|---|---|---|
| 1 | Empresas | `EMPRESA` 6 | `import-empresas.py` | só as que emitem (4 e 5) viram entidade própria |
| 2 | Produtos | `PRODUTO` 141 | `import-produtos.py` | conferir NCM/CEST de cada item — base do ST |
| 3 | Clientes e fornecedores | `PESSOAS` 434 | `import-contacts-*.py` | levar `boleto_desconto_pontualidade_pct` e o % de comissão |
| 4 | Tabelas de preço | 74 tabelas · 707 preços · 192 vínculos | `import-tabelas-preco.py` | falta % desconto/acréscimo por item (Etapa 1) |
| 5 | Vendas | `VENDA` 4.089 · `VENDA_PRODUTO` 17.014 | `import-vendas.py` + `import-venda-itens.py` | cancelado/excluído (`INATIVO …`) vence pagamento; conferir que os itens vieram (o Martinho perdeu 92%) |
| 6 | NF-e emitidas | `NOTA_FISCAL` 2.745 | `import-notas-fiscais.py` | histórico, sem reenvio à SEFAZ |
| 7 | Financeiro | `FINANCEIRO` 3.226 | `import-financeiro.py` | cleanup-first: título vencido há mais de 365 dias, sem boleto e sem movimento fica fora — decisão [W] |
| 8 | Estoque e compras | `PRODUTO_MOVIMENTO` 16.467 · `NF_ENTRADA` 23 | `import-estoque.py` + `import-compras.py` | saldo final por produto é o que importa |

- Antes de cada fase: contagem do destino em produção (detecta importação anterior) — pattern §4.
- Fecha quando: as 8 fases têm audit JSON em `scripts/legacy-migration/output/` e contagem origem = destino (diferença explicada linha a linha).

## Etapa 5 — Conferência dos números

- Por ano, desde 2024: quantidade de vendas, total vendido, total de ST, a receber em aberto, comissão em aberto por representante — no Delphi e no oimpresso, por **dois caminhos** (consulta direta + relatório da tela).
- Saldo de estoque dos 141 produtos.
- Apresentar ao [W] a tabela lado a lado; diferença só fecha com explicação.
- **Ferramenta (2026-12-10):** `scripts/legacy-migration/conferir-migracao.py --alias Camargo --target-business 199`, que é só leitura nos dois bancos. Ele confere título a título (receber e pagar), o saldo em aberto por tipo (por dois caminhos) e por pessoa, o cliente ligado a cada título aberto, o estoque por produto, e lista as telas do WR2 usadas na janela (`HISTORICO` e `HISTORICO_EDITANDO`), cruzadas com `scripts/legacy-migration/data/telas-wr2-oimpresso.csv`. Tela que sair como "sem mapeamento" entra no CSV depois da revisão com a [M]. Os CSVs de divergência ficam em `scripts/legacy-migration/output/`, fora do git. Precisa rodar numa máquina com o Delphi, o driver Firebird e acesso ao MySQL de produção.
- **Antes de gravar (2026-12-22):** `scripts/legacy-migration/simular-cargas.py --alias Camargo --target-business 199` mostra numa tabela só o antes e o depois das três cargas que faltam (cliente dos títulos, fiscal dos produtos, tabelas de preço). É só leitura: abre o MySQL em transação `READ ONLY`. No terminal saem só contagens; os CSVs com o detalhe ficam em `scripts/legacy-migration/output/`, fora do git. O `--dry-run` de cada importer não serve para isso, porque não compara com o que já está gravado no oimpresso.
- **Banco vivo:** os importers de produto e de tabela de preço e a simulação aceitam `--path-override "servidor:caminho\do\BANCO.FDB"`; na conferência a opção chama `--path`. Sem isso eles leem o banco do alias, que pode ser uma cópia antiga.

## Etapa 6 — Homologação com o cliente

- Ricardo emite em **homologação SEFAZ** uma venda de cada tipo usado (venda com ST, venda sem ST, bonificação, devolução) nos dois CNPJs.
- Gera boleto de teste no Inter e no BB com desconto até o vencimento e confere o PDF.
- Uma semana operando em paralelo (Delphi segue valendo).
- Fecha quando: Ricardo dá o ok por escrito para a [M].

## Etapa 7 — Virada

- Data combinada com aviso ao cliente. Na véspera: delta das vendas e títulos desde a migração da Etapa 4.
- Delphi para de emitir NF-e e boleto (fica só consulta).
- Primeira NF-e real autorizada e primeiro boleto real registrado no banco, com recibo.

## Etapa 8 — Acompanhamento e encerramento

- 7 dias de acompanhamento próximo + 30 dias sem incidente aberto.
- Retorno de boleto (baixa automática) conferido no primeiro mês.
- Fecha quando: perfil vai para `status: migrado`, com a data e o link do último recibo.

## Casos de uso: o que falta (medido em 2026-10-29)

Fonte: os pedidos com `Clientes: Sabor Brasil` nos `.casos.md` do `main` em `15432d80c0` e os PRs abertos. Um pedido só conta como provado com teste verde no CI. A lista da Maiara (Etapa 1) ainda não chegou e pode acrescentar linhas. A coluna "Trava a virada?" é uma proposta minha para ela confirmar.

**Entregues hoje, aguardando o CI do `main`:**

| Pedido | O quê | PR |
|---|---|---|
| P-153 | ICMS-ST dentro do estado para contribuinte | [#10162](https://github.com/wagnerra23/oimpresso.com/pull/10162) |
| P-155 | dois CNPJs, regime por local emissor | [#10161](https://github.com/wagnerra23/oimpresso.com/pull/10161) |
| P-157 | boleto BB por CNAB (remessa, PDF, retorno) | [#10168](https://github.com/wagnerra23/oimpresso.com/pull/10168) |
| P-086 | desconto de pontualidade no boleto e na baixa | [#10166](https://github.com/wagnerra23/oimpresso.com/pull/10166) |
| P-035 | duplicar guarda a venda de origem (UC-SDUP-01..06) | [#10164](https://github.com/wagnerra23/oimpresso.com/pull/10164), [#10175](https://github.com/wagnerra23/oimpresso.com/pull/10175) |

O campo "Hoje" de P-153 e P-086 nos `.casos.md` ainda diz "em parte" ou "não tem". Ele precisa ser atualizado junto com o teste verde.

**Em andamento (PR aberto, testes ainda não rodaram):**

| Pedido | Caso de uso | PR |
|---|---|---|
| P-154 bonificação, venda | UC-SBON-01 | [#10177](https://github.com/wagnerra23/oimpresso.com/pull/10177) |
| P-154 bonificação, Financeiro | UC-FBON-01..05 | [#10176](https://github.com/wagnerra23/oimpresso.com/pull/10176) |
| P-154 bonificação, NF-e | UC-FNFE-57, UC-FNFE-58 | [#10178](https://github.com/wagnerra23/oimpresso.com/pull/10178) |

**Faltam:**

| # | Pedido / área | O que falta | Trava a virada? | Depende de |
|---|---|---|---|---|
| 1 | P-156 comissão por cliente | % no cliente, liberada quando a parcela é paga (1.643 lançamentos no Delphi) | sim | decisão [W]: momento da comissão (pergunta 5) |
| 2 | Bonificação e venda "sem ST" | o Delphi tem os tipos "BONIFICAÇÃO SEM ST" e venda sem ST (184 vendas sem ST desde 2024); o P-154 não trata nenhum dos dois | sim | conferir com o contador como sai a nota |
| 3 | 22 regras tributárias | carregar as 22 e conferir CST 20 (redução de base) nos dois regimes | sim | Etapa 3 |
| 4 | Juros e multa no boleto | conferir no Inter (API) e no BB (CNAB) | sim | — |
| 5 | P-087 tabela de preço do cliente | hoje funciona pelo grupo do cliente; o cliente não tem tabela própria | não (o grupo cobre as 74 tabelas) | Maiara confirmar |
| 6 | P-026 condição do cliente preenche a venda | a venda usa a regra da empresa | não | Maiara confirmar |
| 7 | P-025 sinal e prazo por cliente | o sinal mínimo é um só para a empresa | não | Maiara confirmar |
| 8 | P-035 resto | o topo do rascunho mostrar a origem; decisão D-05 | não | decisão [W] D-05 |
| 9 | P-031 / P-037 orçamento duplicado | a lista de orçamentos mostrar de onde veio; a cópia do orçamento guardar a origem | não | — |
| 10 | P-032 / P-038 devolver tudo | a devolução parcial existe; falta "devolver tudo" | não | — |
| 11 | P-039 segunda devolução | medir se a segunda devolução desconta a primeira | não (medir antes) | — |
| 12 | Manifesto de NF-e de entrada | o último é de 2023 | a decidir | pergunta 3 |
| 13 | Contas a receber | 188 boletos e só 18 baixados no Delphi | não trava o código; trava a fase 7 da migração | pergunta 2 |

## Cronograma (proposta de 2026-10-29)

As datas valem se o CT 100 voltar ao ar e as dependências da tabela acima chegarem no prazo. Tarefas de código seguem o fator de [ADR 0106](../../../decisions/0106-recalibracao-velocidade-fator-10x-ia-pair.md). Homologação e acompanhamento seguem o relógio real.

| Quando | Etapa | O quê | Dono |
|---|---|---|---|
| 29–30/10 | 2 | P-154: CI verde, [W] vê o impacto antes→depois, merge dos 3 PRs | Claude · [W] |
| 30/10 | 0 | ~~adapter 1514~~ feito ([schema](03-schema-v1514.md)): os 10 importadores rodam em dry-run | — |
| até 03/11 | 1 | lista de casos da Maiara + respostas das perguntas 2, 3 e 5 | [M] · Ricardo · [W] |
| 03–05/11 | 2 | itens 1 a 4 da tabela (os que travam), um PR por item | Claude · merge [W] |
| 05–06/11 | 3 | empresa 199: dois locais emissores, 22 regras, contas Inter e BB, usuários | Claude · [M] confere |
| 06–11/11 | 4 | 8 fases de dados, dry-run e aprovação [W] em cada | Claude · [W] |
| 12/11 | 5 | conferência dos números por ano (dupla prova) | Claude · [W] |
| 13–20/11 | 6 | homologação: Ricardo emite e opera uma semana em paralelo | [M] · Ricardo |
| 23/11 | 7 | virada | [W] · [M] |
| até 23/12 | 8 | 30 dias sem incidente; perfil vira `status: migrado` | [M] |

Os itens 5 a 11 (não travam) entram depois da virada, na ordem que a Maiara pedir.

## Perguntas abertas

| # | Pergunta | Para quem | Bloqueia |
|---|---|---|---|
| 1 | ~~Uma empresa com dois locais ou duas empresas no oimpresso?~~ Respondida: uma empresa com dois locais ([W] 2026-10-29) | [W] | — |
| 2 | Por que, em 12 meses, 188 boletos a receber e só 18 baixados no Delphi? A baixa acontece fora do sistema? | [M] / Ricardo | Etapa 4 (financeiro) |
| 3 | O manifesto de NF-e de entrada ainda é usado? O último é de 2023 | [M] / Ricardo | Etapa 1 |
| 4 | O BB em 2026 é a conta nova ou um teste? Inter continua? | Ricardo | Etapa 3 |
| 5 | Comissão: sempre pela parcela recebida, ou alguma pelo faturamento? | [M] / Ricardo | Etapa 2 |

## Revisão de 2026-11-13: medições, decisões e cronograma novo

> Fato datado. Delphi lido por `SELECT` na cópia `Camargo` (`VERSAO_BANCO` agora **1525**; a cópia vai até 2026-10-26). Empresa 199 lida em produção pelo `tinker`, só leitura. As seções acima ficam como estavam em 29/10; onde discordam, vale esta.

### O que o cliente usa nos últimos 12 meses (Delphi)

| Função | Medido | No oimpresso |
|---|---|---|
| Venda/pedido B2B | 385 vendas, prazos 14 a 45 dias | tela existe |
| NF-e 55 | 276 notas, quase todas da empresa 5 (Simples); a empresa 4 emitiu a última em 23/03 | código existe; nenhuma NF-e autorizada pelo oimpresso em produção até hoje |
| Cancelamento de NF-e | 41 em 12 meses | existe, nunca usado em produção |
| Tabela de preço | 54% das vendas | existe (P-087) |
| Boleto BB | ver "Boleto BB" abaixo | só CNAB |
| Balanço de estoque | todo mês (11 em 12 meses, 30 a 50 produtos) | sem tela: só o `ContagemInventarioService` (backend) e o ajuste de estoque |
| Fora de uso | manifesto (2023), entrada/compras (0), contas a pagar (1), fechamento de comissão (parou 09/2022), produção, CC-e, NFC-e | não precisa para a virada |

### Boleto BB: CNAB ou API?

Conta 11 do Delphi ("BANCO DO BRASIL - EDC FOODS"), única de boleto ativa (a conta Inter está inativa):

- **Registro: indica API, não remessa.** A conta tem `TEM_WS`, `CLIENTID`, `CLIENTSECRET`, `APPKEY`, `WS_SCOPO` e `API_AMBIENTE = P` preenchidos (as credenciais da API de cobrança do BB). Nenhum arquivo de remessa foi gerado para ela (`FINANCEIRO_BOLETO`: 0 remessas), e os 45 boletos pagos em 2026 têm `REMESSA` vazio. Boleto BB só é pago se estiver registrado; sem remessa, o registro saiu pela API. É inferência pelas fontes, não leitura do código do Delphi.
- **Baixa: arquivo de retorno CNAB 240.** Um arquivo de retorno em 14/10/2026 baixou os 45 títulos (`BAIXA_ORIGEM = RETORNO_CNAB`).
- **oimpresso:** para o BB só existe o `BBCnabDriver` (remessa 240, PDF e retorno, P-157). Não há driver da API do BB. Inter, Sicoob, C6 e Asaas têm API; o BB não.
- **Consequência:** dá para virar com o BB por CNAB, mas o Ricardo passa a subir o arquivo de remessa no portal do BB, o que hoje ele não faz. Manter o fluxo dele exige um driver da API de cobrança do BB. Decisão pendente: [W].
- **Decisão [W] 2026-11-18: API.** Textual: *"vai ser api"*, *"arquivo é um pé no saco"*. A 199 vira com o boleto BB registrado pela API de cobrança do BB, como o Ricardo faz hoje; o `BBCnabDriver` não é o caminho da virada. Falta o driver da API do BB no oimpresso. A regra vale para toda empresa migrada: ver o pattern de migração, Fase 4.

### Decisões do [W] em 2026-11-13

| Assunto | Decisão |
|---|---|
| Pacote fiscal | renovar a assinatura da 199 com o `fiscal_module` (o pacote 182 só tem `auditoria_module`; a assinatura venceu em 2026-04-23). Vale para toda empresa migrada que emite NF-e: ver o pattern de migração, §8 |
| Empresa 4 (Regime Normal) | ainda emite: configurar os dois locais emissores, cada um com o seu regime (P-155) |
| 581 títulos a receber em aberto (desde 2019) | importar como estão. Provavelmente o Ricardo esqueceu de baixar. **Lembrete:** na Etapa 8, a [M] confere a lista com o Ricardo e baixa o que já foi pago |
| Balanço de estoque | não trava a virada: o Ricardo não controla estoque no oimpresso |
| Financeiro migrado | corrigir os títulos `RECEBIDA` gravados como "pagar" |

### Dados já migrados na 199 (medido 2026-11-13)

| Item | Estado |
|---|---|
| Vendas | 4.212, igual ao Delphi |
| Títulos `RECEBIDA` como "pagar" | 2.099. Importador corrigido em #10868; comando de correção em #10870 e #10871 |
| Itens de venda | 16.768 de 18.337; 15 vendas finalizadas sem item; imposto zerado em todos |
| Produtos | 141, todos sem CEST e sem controle de estoque |
| Tabelas de preço | 0 de 74 |
| Clientes | 253 (o Delphi tem 434 pessoas); % de comissão e desconto de pontualidade vazios; nenhum título ligado a cliente (`cliente_id` vazio, só o nome em `cliente_descricao`) |
| Regras fiscais | 12 de 22 |
| NF-e históricas | 1.604 de 2.881 |
| Configuração | 1 usuário de 4; 0 certificado; 0 local emissor; 0 configuração fiscal |

### Cronograma revisado

| Quando | O quê | Dono |
|---|---|---|
| 13/11 | corrigir os 2.099 títulos | Claude · ok [W] dado |
| 16–18/11 | renovar o pacote fiscal; cópia nova do Delphi (BB decidido em 18/11: API) | [W] · Ricardo |
| 16–20/11 | importadores: CEST, itens com imposto, tabelas de preço, clientes ligados aos títulos; dry-run com antes→depois | Claude · [W] |
| 23–27/11 | reimportação aprovada; configuração da 199 (certificados dos dois CNPJs, dois locais, regras, usuários, BB) | Claude · [M] confere |
| 30/11–04/12 | homologação SEFAZ nos dois CNPJs, com cancelamento; boleto BB de ponta a ponta | [M] · Ricardo |
| 07–11/12 | uma semana em paralelo | Ricardo · [M] |
| **14/12** | virada (se a homologação falhar: 05/01/2027) | [W] · [M] |
| até 15/01/2027 | acompanhamento; conferência dos 581 títulos abertos com o Ricardo | [M] |

Se o [W] escolher a API do BB, ela entra antes da homologação e empurra a virada em cerca de uma semana. **O [W] escolheu a API em 2026-11-18.** O driver entra antes da homologação; as datas de homologação, paralelo e virada acima andam cerca de uma semana, e a data nova sai quando o driver tiver prazo.

### Conferência fiscal (2026-11-13, pedido da [M])

> Pergunta da [M]: *onde vejo os impostos do Ricardo depois da migração, e isso não é pré-requisito para dizer que a migração deu certo?* É, sim. A conferência abaixo compara o que de fato sai nas notas do Ricardo com o que o oimpresso geraria.

**Gabarito: XML das notas autorizadas no Delphi desde 2024** (222 notas). Não usei o cadastro, que tem regra sem uso; usei o que foi para a SEFAZ.

| NCM | Itens | CFOP | ICMS | PIS/COFINS no XML | Regra na 199 (CRT 1) | Situação |
|---|---:|---|---|---|---|---|
| 21039021 (tempero com ST) | 2.366 | 5405 | CSOSN 500, sem ST destacado | CST 01 (2.031) ou 49 (335), 0,65% / 3% | 5405 · CSOSN 500 · 0,65% / 3% | ICMS bate. **PIS/COFINS não:** o oimpresso grava CST 07 fixo (R-NFE-025b, pendente) |
| 07032090 (alho) | 129 | 5102 | CSOSN 400 (e 102/101 em 17) | CST 06, sem alíquota | 5102 · CSOSN 400 | ICMS bate. PIS/COFINS sai 07, o Delphi manda 06 |
| 07129090 (desidratados) | 83 | 5102 | CSOSN 400 | CST 06 | 5102 · CSOSN 400 | idem |
| Devolução (finNFe 4) | 28 | 1411 / 1202 | CSOSN 500 / 400 | 01 / 06 | não há operação de devolução cadastrada | **falta** |

Fatos que mudam o plano:

- **Desde 2024 nenhuma nota saiu pelo regime normal.** As 222 têm CRT 1, inclusive a única da empresa 4. Os CST 10/20 que aparecem nas vendas da empresa 4 são de venda sem nota emitida por este Delphi. A decisão "a empresa 4 ainda emite" precisa dizer **por qual sistema e com que regime**, antes de configurar o local emissor de regime normal.
- **ICMS-ST nunca é destacado**: o CSOSN 500 é "ST já retida", e o motor do oimpresso também não recalcula nesse caso. Na prática, MVA e alíquota interna não pesam no Simples.
- **Os 42 produtos vendidos em 12 meses usam só 3 NCMs**, e os três têm regra na 199.

**O que trava a primeira nota real, medido em produção:**

| # | Falta | Onde corrige | Estado |
|---|---|---|---|
| 1 | NCM dos 141 produtos (hoje "0") | importador, `--so-fiscal` | PR #10876, aplicar com ok [W] |
| 2 | CST de PIS/COFINS da regra (hoje 07 fixo) | R-NFE-025b: coluna na regra + motor + XML | pendente (playbook fiscal, thread 17) |
| 3 | Operação de devolução (CFOP 1411/1202) | Tributação → operações | não cadastrada |
| 4 | Regime e NCM padrão da empresa | Tributação → Configuração padrão | vazio (Saúde fiscal: bloqueante) |
| 5 | Certificado A1 e local emissor | Certificado · Locais | vazio (Saúde fiscal: bloqueante) |
| 6 | Pacote com `fiscal_module` | superadmin | pendente |

**Onde a [M] vê tudo isso**, depois que o pacote fiscal estiver ativo (sem ele, toda tela `/nfe-brasil/*` fica bloqueada para a 199):

- `/nfe-brasil/tributacao`: as regras por NCM e regime, a aba **Saúde fiscal** (o que bloqueia a emissão) e o **Simulador de nota** (`/nfe-brasil/tributacao/simular`), que mostra CFOP, CST e valores de um produto sem emitir.
- `/nfe-brasil/tributacao/config-default`: regime e NCM padrão.
- No cadastro do produto: NCM, CEST e origem. A lista de produtos filtra "sem NCM".

**Critério de aceite fiscal da migração:** Saúde fiscal com "pronto" sem bloqueante, e o simulador reproduzindo a tabela de gabarito acima nos 3 NCMs, mais a devolução. A conferência final é emitir em homologação uma nota de cada linha e comparar o XML com o de uma nota real do Delphi.

## Clientes sem CPF/CNPJ (medido em 2026-11-21)

> Fato datado. Delphi lido por `SELECT` na cópia `Auditar` (até 26/10); empresa 199 lida em produção pelo `tinker`, só leitura. Documentos comparados por hash, sem sair do processo.

**O que faltava:** dos 434 cadastros de `PESSOAS`, 250 estavam na 199. Os 146 clientes que faltavam têm 129 com venda (551 vendas, 13 compraram desde 2024) e 8 com título a receber em aberto. **134 deles não têm CPF/CNPJ**, e o `import-contacts-from-venda.py` deduplica pelo documento, então os pulou. As vendas deles estão no cliente padrão: 898 vendas da 199 apontam para ele.

**Importador novo:** `scripts/legacy-migration/import-contacts-from-pessoas.py` lê o cadastro `PESSOAS` e usa `PES:<CODIGO>` como `legacy_id` quando não há documento. Não sobrescreve quem já existe; só promove cliente que também é fornecedor para "ambos". Representante, funcionário e pessoa sem papel não viram contato.

Dry-run na cópia `Auditar`:

| | Clientes | Fornecedores |
|---|---:|---:|
| Entram (novos) | 146 (12 com documento, 134 sem; 16 inativos) | 12 |
| Já existem (nada muda, ou vira "ambos") | 245 | 3 |
| Fora | 22 representantes, 5 sem papel, 1 documento repetido | |

**Ainda não aplicado.** Aplicar em produção exige o ok [W] sobre este dry-run.

**Fica para PR próprio, porque mexe em valor** (regra mestre de `proibicoes.md`): % de comissão (113 clientes já migrados deveriam ter), desconto de pontualidade (45) e tabela de preço (167). E religar as 898 vendas do cliente padrão ao cliente certo, que depende deste importador aplicado.

## Certificado e tributação saem do Delphi (decisão [W] 2026-12-28)

> Vale sobre a Etapa 0.3 (segredos) e sobre as perguntas de tributação ao contador.

- **Certificado A1:** copiado direto da tabela `EMPRESA` do Delphi para o cofre de produção, sem ninguém ler
  (`enviar-certificado.py --codempresa 5`, primeiro sem `--gravar`). As credenciais do BB seguem cadastradas à mão.
- **Tributação:** copiar o que o Delphi emite. O gabarito é o XML das notas autorizadas, como na conferência fiscal acima.
- **Dois CNPJs:** o cofre guarda um certificado ativo por empresa. Se as empresas 4 e 5 tiverem raízes de CNPJ
  diferentes, falta certificado por local emissor antes de a segunda emitir.
