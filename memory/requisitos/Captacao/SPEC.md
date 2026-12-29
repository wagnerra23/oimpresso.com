---
id: requisitos-captacao-spec
module: Captacao
status: ativo
version: "1.9"
last_updated: "2026-12-24"
lifecycle: em-construcao
related_adrs:
  - "0452-captacao-projetos-de-captacao-de-recursos"
  - "0093-multi-tenant-isolation-tier-0"
  - "0358-doutrina-de-teste-tenant-98-supersede-0101"
  - "0478-laudo-rascunho-ia-revisao-obrigatoria-e-agenda-integrada"
owner: [W]
---

# Especificação funcional — Captação

> Convenção do ID: `US-CAPT-NNN`. A ordem segue as ondas da [ADR 0452](../../decisions/0452-captacao-projetos-de-captacao-de-recursos.md).

## User stories

### US-CAPT-001 · Camada de dados dos projetos de captação — **P0**

> owner: claude · priority: p0 · status: done · type: story

**Implementado em:** `Modules/Captacao/Database/Migrations/2026_11_14_000001_create_captacao_tables.php` · `Modules/Captacao/Entities/` · `Modules/Captacao/Services/CaptacaoAcesso.php`

**Testado em:** `Modules/Captacao/Tests/Feature/CaptacaoEsquemaContratoTest.php`

**DoD:** as quatro tabelas têm business_id com FK; os models filtram por empresa (98 não vê 99); um projeto aceita proponente sem CNPJ (grupo em formação) e líder que é contato do núcleo, com FK que recusa líder inexistente; aporte e comprovante não se apagam pelo Model e saem da lista com `removido_em` + motivo; a regra de acesso (`CaptacaoAcesso`) libera só com o pacote `captacao_module` e `captacao.access`.

### US-CAPT-002 · Fontes e projetos — **P0**

> owner: claude · priority: p0 · status: done · type: story

**Implementado em:** `Modules/Captacao/Http/Controllers/FontesController.php` · `Modules/Captacao/Http/Controllers/ProjetosController.php` · `Modules/Captacao/Http/Controllers/DataController.php` (menu "Captação") · `Modules/Captacao/Routes/web.php` · `Modules/Captacao/Resources/js/Pages/Captacao/Fontes.tsx` · `Modules/Captacao/Resources/js/Pages/Captacao/Projetos.tsx`

**Testado em:** `Modules/Captacao/Tests/Feature/CaptacaoFontesProjetosContratoTest.php` (UC-CAPTF-00..04 e UC-CAPTP-00..07, lane verticais-pest)

Cadastro e lista das fontes (edital, lei de incentivo, **emenda parlamentar**, convênio SUS, fundo, doação PJ e PF, parceria, voluntariado) e dos projetos (título, objetivo, proponente com nome e CNPJ, líder, valores, período de execução), com mudança de situação de `ideia` a `encerrado`.

**DoD:** `/captacao/fontes` e `/captacao/projetos` no dropdown "Captação", com a mesma regra de acesso da rota; listas só da empresa da sessão (98 não vê 99; editar o de outra empresa responde 404); gravar exige `captacao.editar`; fonte não se apaga, é desativada; projeto nasce em `ideia` com a data, aceita grupo sem CNPJ e recusa CNPJ com dígito errado; líder só contato da mesma empresa (D8); a situação anda pela lista do D5 e grava a data da mudança; valores voltam como número e a tela formata a moeda em runtime.

**Emenda parlamentar como tipo de fonte:** já existia em `Fonte::TIPOS` e `Projeto::TIPOS` desde a onda 1 (coluna `tipo` é texto, sem enum no banco — ADR 0452 D4), então **nenhuma migration** foi necessária. A onda 2 só dá a ela rótulo e filtro na tela. O acompanhamento da emenda até o pagamento é a US-CAPT-006.

### US-CAPT-003 · Aportes — **P0**

> owner: claude · priority: p0 · status: done · type: story

**Implementado em:** `Modules/Captacao/Http/Controllers/AportesController.php` · `Modules/Captacao/Http/Controllers/DataController.php` (item "Aportes") · `Modules/Captacao/Routes/web.php` · `Modules/Captacao/Resources/js/Pages/Captacao/Aportes.tsx`

**Testado em:** `Modules/Captacao/Tests/Feature/CaptacaoAportesContratoTest.php` (UC-CAPTA-00..06, lane verticais-pest)

Registro dos recursos que entram em cada projeto (dinheiro, bens, serviços, horas de voluntário), com o total captado contra o aprovado. O cálculo de total segue a regra mestre de valor (dupla prova).

**DoD:** `/captacao/aportes` no dropdown "Captação", com a mesma regra de acesso da rota; projeto, fonte e doador só da empresa da sessão (doador é contato do núcleo, D8); lista só da empresa (98 não vê 99; retirar o de outra empresa responde 404); gravar exige `captacao.editar`; horas de voluntário exigem horas e descrição, as outras naturezas exigem valor maior que zero; aporte não se apaga, sai da lista com motivo, quem e quando; o total captado sai de uma soma no banco sobre os aportes não retirados, e o contrato prova a mesma conta pela soma das linhas (dupla prova) e pelo antes→depois de lançar e retirar; valores voltam como número e a tela formata a moeda em runtime.

### US-CAPT-004 · Comprovantes e prestação de contas — **P1**

> owner: claude · priority: p1 · status: done · type: story

**Implementado em:** `Modules/Captacao/Database/Migrations/2026_12_01_000002_create_captacao_prestacao_tables.php` · `Modules/Captacao/Entities/PlanoItem.php` · `Modules/Captacao/Entities/Comprovante.php` · `Modules/Captacao/Services/PrestacaoDeContas.php` · `Modules/Captacao/Services/DespesasDoProjeto.php` · `Modules/Captacao/Services/RelatorioPrestacaoPdf.php` · `Modules/Captacao/Http/Controllers/PrestacaoController.php` · `Modules/Captacao/Http/Controllers/DataController.php` (item "Prestação de contas") · `Modules/Captacao/Routes/web.php` · `Modules/Captacao/Resources/js/Pages/Captacao/Prestacao.tsx`

**Testado em:** `Modules/Captacao/Tests/Feature/CaptacaoPrestacaoContratoTest.php` (UC-CAPTC-00..08, lane verticais-pest)

Prestação de contas pelas regras do MROSC (Lei 13.019/2014): plano de trabalho por projeto (tabela nova `captacao_plano_itens`, item numerado com meta, valor previsto e resultado alcançado); despesa com **nota** (número), **comprovante** (arquivo no `Modules/Arquivos`) e **item do plano** que executa, paga dentro do período de execução, fornecedor em texto com CNPJ opcional (D8, sem CPF); execução financeira por item contra o dinheiro recebido; prazo do projeto ou, sem ele, 90 dias do fim da execução (art. 69); relatórios de **execução do objeto** e de **execução financeira** em PDF (art. 66).

**DoD:** `/captacao/prestacao` no dropdown "Captação" (grupo Rede), com a mesma regra de acesso da rota; item do plano nasce numerado na empresa do projeto; despesa sem nota, comprovante ou item do plano (do mesmo projeto e empresa) é recusada, e também fora do período de execução ou no futuro; o comprovante abre por rota própria com `nosniff`; 98 não vê 99 (tudo de outra empresa responde 404); gravar exige `captacao.editar`; despesa e item saem da lista com motivo, sem apagar, e item com despesa não sai; o executado sai de uma soma no banco e o contrato prova a mesma conta pela soma das linhas e por item (dupla prova) e pelo antes→depois de lançar e retirar; o alerta lista os projetos em execução ou em prestação de contas com prazo a até 30 dias ou vencido, e para com a entrega registrada; os PDFs trazem os mesmos números da tela, formatados só na hora de gerar; valores voltam como número.

**Relação com a US-ASSOC-011** (Associações, "do recurso à prestação de contas"): a execução e a prestação de contas do recurso moram **aqui** — plano de trabalho, despesa com nota, comprovante e item do plano, e os PDFs. A US-ASSOC-011 usa este módulo para isso e fica só com o que é da rede: presença ligada à meta e painel do gabinete com agregados. Nada é duplicado lá.

### US-CAPT-005 · Integração com o Financeiro — **P2**

> owner: claude · priority: p2 · status: done · type: story

**Implementado em:** `Modules/Captacao/Events/AporteLancado.php` · `Modules/Captacao/Listeners/AporteViraTitulo.php` · `Modules/Captacao/Providers/CaptacaoServiceProvider.php` (escuta o evento) · `Modules/Captacao/Http/Controllers/AportesController.php` (dispara o evento) · `Modules/Captacao/Config/config.php` (`titulo_no_financeiro`, literal ligado)

**Testado em:** `Modules/Captacao/Tests/Feature/CaptacaoFinanceiroContratoTest.php` (UC-CAPTA-07..08, lane verticais-pest)

Onda 5 da ADR 0452 (D7), opcional e atrás de flag (`captacao.titulo_no_financeiro`, **ligada por [W] em 2026-12-02**). Lançar aporte dispara `AporteLancado`; o listener, se a flag estiver ligada e a natureza for `financeiro`, pede um título a receber pela porta pública do dono, `Modules\Financeiro\Contracts\CriaTituloAReceber` (US-FIN-085), com origem `captacao_aporte:{id}`. O Captação **não lê nem escreve tabela do Financeiro**.

**DoD:** ligado, aporte em dinheiro vira um título a receber na empresa do aporte, com o valor do aporte (conferido pelos dois lados) e vencimento na data em que entrou; o mesmo aporte nunca vira dois títulos; bens, serviços e horas não viram título; desligado, nada vira; falha no Financeiro não desfaz o aporte e o aviso no log não leva dado pessoal nem valor.

**Fora (pendente no Financeiro):** despesa virar título a pagar e aporte retirado cancelar o título — o Financeiro ainda não tem porta pública para contas a pagar nem para cancelamento.

### US-CAPT-006 · Emendas parlamentares até o pagamento — **P1**

> owner: claude · priority: p1 · status: done · type: story

**Implementado em:** `Modules/Captacao/Database/Migrations/2026_12_01_000001_create_captacao_emendas_tables.php` · `Modules/Captacao/Entities/Emenda.php` · `Modules/Captacao/Entities/EmendaPendencia.php` · `Modules/Captacao/Http/Controllers/EmendasController.php` · `Modules/Captacao/Http/Controllers/DataController.php` (item "Emendas parlamentares") · `Modules/Captacao/Routes/web.php` · `Modules/Captacao/Resources/js/Pages/Captacao/Emendas.tsx`

**Testado em:** `Modules/Captacao/Tests/Feature/CaptacaoEmendasContratoTest.php` (UC-CAPTE-00..06, lane verticais-pest)

**Decisão:** [W] pediu a entrega no lote C2 (2026-12-01), registrada aqui, dentro da [ADR 0452](../../decisions/0452-captacao-projetos-de-captacao-de-recursos.md) (D2 Tier 0, D3 texto em vez de FK, D5 situação por lista fechada com data, D8 contato do núcleo). A 0452 é append-only no canon: se [W] quiser a emenda como decisão própria, ela vira ADR nova que cite esta US. Tabelas novas: `captacao_emendas` e `captacao_emenda_pendencias`; situação `indicada` → `cadastrada_sigef` → `em_analise` → `com_pendencia` → `aprovada` → `empenhada` → `paga` → `prestada_contas`, ou `cancelada`. Entregue no **menor recorte útil**: cadastro, situação até o pagamento, SIGEF e pendências com prazo. O resto ficou na US-CAPT-007.

**DoD:** (recorte entregue) `/captacao/emendas` no dropdown "Captação"; emenda nasce `indicada` com a data, na empresa da sessão; número único por empresa e ano; beneficiária município ou entidade com CNPJ opcional validado; "cadastrada no SIGEF" exige o número do cadastro e "paga" exige o valor pago; a data da última mudança fica gravada; pendência tem descrição e prazo, põe a emenda em "com pendência" quando ela está cadastrada ou em análise, e é resolvida sem ser apagada; 98 não vê 99 (tudo de outra empresa responde 404); gravar exige `captacao.editar`; valores voltam como número.

As associações de fibromialgia (primeira: Uniafibro-SC / AGFESC) recebem recurso por emenda parlamentar estadual. A emenda tem ciclo próprio, que a fonte genérica não guarda:

- **Deputado** autor da emenda (nome e partido em texto; gabinete como contato do núcleo, opcional).
- **Indicação:** número e ano da emenda, data da indicação e objeto.
- **Beneficiária:** município ou entidade, com nome e CNPJ em texto (mesma regra do proponente, D3).
- **Valor** indicado e valor pago, em decimal; a tela formata em runtime.
- **Situação até o pagamento:** indicada → cadastrada no SIGEF/SC Transferências → em análise → com pendência → aprovada → empenhada → paga (ou cancelada), com a data de cada mudança.
- **Cadastro no SIGEF/SC Transferências:** número do cadastro e data; **pendências** apontadas pelo órgão, cada uma com descrição, prazo e data em que foi resolvida.
- Ligação opcional com o projeto de captação que a emenda financia e com a fonte `emenda_parlamentar`.

**Fora:** integração automática com o SIGEF/SC Transferências (o envio continua no sistema do Estado — ADR 0452, fora da decisão).

### US-CAPT-007 · Emendas — histórico, gabinete e emenda paga virando aporte — **P2**

> owner: — · priority: p2 · status: planejada · type: story

**Implementado em:** _pendente_ — o que ficou fora do recorte da US-CAPT-006 (lote C2, 2026-12-01).

- **Histórico de cada mudança de situação** (hoje fica a data da última, como no projeto — D5).
- **Gabinete do deputado** como contato do núcleo, opcional, validado na empresa da sessão (D8).
- **Emenda paga vira aporte** `financeiro` do projeto ligado, com a fonte `emenda_parlamentar`, sem digitar duas vezes — segue a regra mestre de valor.
- **Alerta de prazo** (pendência e prestação de contas da emenda) fora da tela de emendas, junto do alerta do D6 (que a US-CAPT-004 entregou para os projetos em `/captacao/prestacao`).

### US-CAPT-008 · Captação ligada de ponta a ponta — **P1**

> owner: claude · priority: p1 · status: done · type: story

**Implementado em:** `Modules/Captacao/Database/Migrations/2026_12_02_000001_add_fonte_id_to_captacao_projetos.php` · `Modules/Captacao/Entities/Projeto.php` · `Modules/Captacao/Entities/Fonte.php` · `Modules/Captacao/Entities/Aporte.php` · `Modules/Captacao/Entities/Comprovante.php` · `Modules/Captacao/Http/Controllers/ProjetosController.php` · `Modules/Captacao/Http/Controllers/FontesController.php` · `Modules/Captacao/Http/Controllers/EmendasController.php` · `Modules/Captacao/Resources/js/Pages/Captacao/Projetos.tsx` · `Modules/Captacao/Resources/js/Pages/Captacao/Fontes.tsx` · `Modules/Captacao/Resources/js/Pages/Captacao/Emendas.tsx` · `Modules/Captacao/Resources/js/Pages/Captacao/Aportes.tsx`

Relações novas nos models: projeto → fonte e emendas; fonte → projetos, aportes e emendas; aporte → doador e comprovantes; comprovante → aporte.

**Testado em:** `Modules/Captacao/Tests/Feature/CaptacaoFontesProjetosContratoTest.php` (UC-CAPTP-08, UC-CAPTP-09, UC-CAPTF-05, UC-CAPTE-07, lane verticais-pest)

**DoD:** projeto grava a fonte da mesma empresa e recusa a de outra; a lista de projetos filtra por fonte e mostra aportes na lista (retirado não conta) e emendas ligadas, com link para aportes, emendas e prestação de contas filtrados pelo projeto; a fonte mostra projetos, aportes e emendas ligados; emendas filtram por projeto e fonte e ignoram id de outra empresa.

Pedido de [W] em 2026-12-02 ("tudo tem que estar ligado, eu quero ver"). Até aqui as telas eram ilhas e o projeto não sabia a que fonte concorria.

- **Projeto → fonte:** coluna nova `captacao_projetos.fonte_id` (nullable, FK, migration aditiva). A fonte é da empresa da sessão — a FK não garante, a validação confere (ADR 0093). Projeto antigo fica sem fonte até alguém escolher.
- **Projetos:** mostra a fonte e o que está ligado a ele — aportes na lista, emendas e prestação de contas — com link para cada tela já filtrada pelo projeto. Filtro por fonte.
- **Fontes:** mostra quantos projetos, aportes e emendas estão ligados, com link para os projetos e as emendas daquela fonte.
- **Emendas:** filtro por projeto e por fonte (id de outra empresa é ignorado); o projeto da emenda é link.
- **Aportes:** o projeto é link.
- Contagens no banco (`withCount`), sem soma de valor nova — o total captado continua só na tela de aportes (regra mestre de valor).

**Fora:** emenda paga virando aporte (US-CAPT-007, planejada).

### US-CAPT-009 · Chamamento público (MROSC) e gestão dos projetos — **P1**

> owner: claude · priority: p1 · status: done · done_at: 2026-12-02 · type: story

**Implementado em:** `Modules/Captacao/Database/Migrations/2026_12_02_000002_add_mrosc_e_gestao_de_projetos_to_captacao.php` · `Modules/Captacao/Entities/Projeto.php` · `Modules/Captacao/Entities/Fonte.php` · `Modules/Captacao/Entities/Etapa.php` · `Modules/Captacao/Entities/Exigencia.php` · `Modules/Captacao/Services/GestaoDoProjeto.php` · `Modules/Captacao/Http/Controllers/ProjetosController.php` · `Modules/Captacao/Http/Controllers/GestaoDoProjetoController.php` · `Modules/Captacao/Services/DeclaracaoArt39.php` · `Modules/Captacao/Resources/js/Pages/Captacao/Projeto.tsx` · `Modules/Captacao/Resources/js/Pages/Captacao/Projetos.tsx`

**Testado em:** `Modules/Captacao/Tests/Feature/CaptacaoGestaoProjetoContratoTest.php` (UC-CAPTP-10..11, UC-CAPTF-06, UC-CAPTG-00..10)

**DoD:** tipo "Chamamento público (MROSC)" em projeto e fonte; projeto MROSC exige instrumento (termo de fomento, termo de colaboração ou acordo de cooperação) e guarda o número do termo; página do projeto com cronograma de etapas (responsável contato da empresa, prazo, concluir, reordenar), checklist das exigências do edital com documento, progresso e próximo prazo (urgente até 7 dias); lista de projetos com progresso e próximo prazo; tudo isolado por empresa.

Pedido de [W] em 2026-12-02 ("captação de verbas e gestão desses projetos"). ADR 0470. A prestação de contas continua na tela dela. Telas do canvas aprovado (CaptProjetos, CaptProjeto, CaptExigencias, CaptNovoProjeto, CaptAnexar) feitas, com "Gerar pelo modelo" da declaração do art. 39 (PDF que atende a exigência) e o mesmo cabeçalho de abas em Fontes, Emendas, Aportes e Prestação de contas.

### US-CAPT-010 · Tecnologia paga pelo edital: rubrica orçada pela tabela aprovada (PR E1) — **P1**

> owner: wagner · priority: p1 · status: done · type: story · fase: Encantar e vender · ADR 0478

**Implementado em:** `Modules/Captacao/Services/RubricaDeTecnologia.php` · `Modules/Captacao/Database/Migrations/2026_12_03_100001_add_rubrica_tecnologia_to_captacao_plano_itens.php` · `Modules/Captacao/Http/Controllers/PrestacaoController.php` (planoStore) · `Modules/Captacao/Contracts/TabelaDePrecosAprovada.php` · `Modules/Captacao/Services/PrecosDaVivaFibro.php` · `Modules/Captacao/Http/Controllers/RubricaTecnologiaController.php` · `Modules/Captacao/Resources/js/Pages/Captacao/_components/RubricaTecnologia.tsx`

**Testado em:** `Modules/Captacao/Tests/Feature/RubricaTecnologiaE1ContratoTest.php` (UC-CAPTG-11..13)

**Objetivo:** a associação põe o plano VivaFibro no plano de trabalho do projeto como rubrica de tecnologia e baixa a proposta em PDF; o valor sai só da tabela de preços aprovada: a mensalidade da faixa em que cai o número de associados ativos × meses.

**DoD:**
- E1-08 · `RubricaDeTecnologia` + contrato `TabelaDePrecosAprovada` (hoje `PrecosDaVivaFibro`; C1 troca para `config('vivafibro.planos')`) — UC-CAPTG-11..13, `RubricaTecnologiaE1ContratoTest`.
- Nenhum valor vem do formulário; plano ou duração fora da lista é recusado.
- A rubrica é marcada por coluna própria (`captacao_plano_itens.origem = rubrica_tecnologia`, `rubrica_plano`, `rubrica_meses`; migration aditiva `2026_12_03_100001`), nunca pela descrição; `PrestacaoController::planoStore` recusa (422) descrição com o prefixo "Rubrica de tecnologia"; a proposta em PDF recalcula por `orcar()` e, se o valor gravado diverge, imprime o recalculado e avisa.

### US-CAPT-011 · Anexar documento à exigência pelo painel próprio — **P2**

> owner: claude · priority: p2 · status: done · done_at: 2026-12-03 · type: story · canvas CaptAnexar + CaptExigencias

**Implementado em:** `Modules/Captacao/Resources/js/Pages/Captacao/Projeto.tsx` (`AnexarExigencia`)

**Testado em:** `Modules/Captacao/Tests/Feature/CaptacaoGestaoProjetoContratoTest.php` (UC-CAPTG-14)

**DoD:** "Anexar" na exigência abre o painel do canvas CaptAnexar: as exigências do edital à esquerda com a situação (troca sem fechar), à direita a escolhida (obrigatória ou desejável), "Gerar pelo modelo" ou "Enviar arquivo pronto" na declaração do art. 39, envio do arquivo nas demais e "Marcar como atendida"/"Reabrir". Usa as rotas que já existiam (documento, art39, atender); o anexo vai só para a exigência escolhida e a 99 recebe 404. Sem migration.

### US-CAPT-012 · Robô de editais: a Jana lê as páginas oficiais todo dia — **P1**

> owner: claude · priority: p1 · status: done · done_at: 2026-12-18 · type: story · ADR 0504 (onda 2)

**Implementado em:** `Modules/Captacao/Database/Migrations/2026_12_18_000001_create_captacao_editais_tables.php` · `Modules/Captacao/Entities/PaginaDeEditais.php` · `Modules/Captacao/Entities/EditalDoCatalogo.php` · `Modules/Captacao/Ai/Agents/ExtrairEditaisAgent.php` · `Modules/Captacao/Services/LeitorDeEditais.php` · `Modules/Captacao/Console/LerEditaisCommand.php`

**Testado em:** `Modules/Captacao/Tests/Feature/CaptacaoRoboEditaisContratoTest.php`

**DoD:** `captacao:editais-ler` roda todo dia às 06:40 e lê as páginas ativas; a Jana só é chamada quando o texto da página mudou; edital novo entra pendente; releitura não desfaz publicado nem recusado e não duplica; erro da página fica gravado nela. Catálogo e páginas sem `business_id` (exceção da ADR 0093 no contrato global). Escolha de [W] em 2026-12-18 ("Robô com a Jana").

### US-CAPT-013 · Catálogo de editais: tela da plataforma para conferir e publicar — **P1**

> owner: claude · priority: p1 · status: done · done_at: 2026-12-18 · type: story · ADR 0504 (onda 3)

**Implementado em:** `Modules/Captacao/Http/Controllers/CatalogoDeEditaisController.php` · `Modules/Captacao/Resources/js/Pages/Captacao/Editais.tsx` · `Modules/Captacao/Http/Controllers/DataController.php` (aba só para superadmin)

**Testado em:** `Modules/Captacao/Tests/Feature/CaptacaoCatalogoEditaisContratoTest.php` (UC-EDITAI-00..05)

**DoD:** `/captacao/editais` só para superadmin (`can:superadmin`; o dono da empresa toma 403); fila "Para conferir" com prazo, valor, página de origem e link do edital oficial; conferir corrige os campos e publica, recusa ou devolve à fila, guardando quem revisou e quando; edital digitado pela equipe entra publicado; painel das páginas que o robô lê, com cadastro (sem repetir endereço), pausa e o último erro. Empresas veem o publicado na onda 4.

### US-CAPT-020 · Execução do projeto: remanejamento, rateio, frequência, conta própria e rascunho — **P1**

> owner: claude · priority: p1 · status: done · done_at: 2026-12-24 · type: story

**Implementado em:** `Modules/Captacao/Services/ExecucaoDoProjeto.php` · `Modules/Captacao/Services/RascunhoDoProjeto.php` · `Modules/Captacao/Http/Controllers/GestaoCaptacaoController.php`

**Testado em:** `Modules/Captacao/Tests/Feature/CaptacaoExecucaoContratoTest.php`

**Objetivo:** o projeto aprovado chega ao fim com cada gasto no lugar certo e o saldo a devolver conhecido.

**DoD:**
- a mesma nota não entra duas vezes nem depois da entrega;
- quem pede o remanejamento não aprova o próprio pedido;
- cada função nasce desligada e a empresa liga em Gestão › Funções; desligada, a rota responde 404;
- tudo por `business_id`, provado na empresa 98 contra a 99;
- o sistema prepara o texto e a pessoa envia: nada sai sozinho para paciente, associado ou cliente.

**Casos:** `resources/js/Pages/Gestao/Painel.casos.md`.

## Histórico

- 2026-11-14 · v1.0 — criado com a onda 1 da ADR 0452; US-CAPT-001 entregue (camada de dados), 002 a 005 planejadas.
- 2026-12-01 · v1.1 — US-CAPT-002 entregue (telas de fontes e projetos, onda 2); emenda parlamentar registrada como tipo de fonte (já existia na lista, sem migration); US-CAPT-006 (emendas até o pagamento) planejada.
- 2026-12-01 · v1.2 — lote C2: US-CAPT-003 entregue (aportes e total captado contra o aprovado, onda 3); US-CAPT-006 entregue no menor recorte útil (cadastro, situação até o pagamento, SIGEF e pendências com prazo; decisão [W] registrada na própria US); US-CAPT-007 planejada com o restante das emendas.
- 2026-12-01 · v1.3 — lote C3: US-CAPT-004 entregue (prestação de contas pelo MROSC: plano de trabalho, despesa com nota, comprovante e item do plano, prazo com alerta e relatórios em PDF, onda 4); US-CAPT-005 entregue (aporte em dinheiro vira título a receber pela porta `CriaTituloAReceber`, por evento e atrás de flag, onda 5); relação com a US-ASSOC-011 registrada.
- 2026-12-02 · v1.4 — [W] aprovou a tela `/captacao/prestacao` (charter live com render de produção) e ligou `captacao.titulo_no_financeiro` (US-CAPT-005).
- 2026-12-02 · v1.5 — US-CAPT-008 entregue: projeto ligado à fonte (migration aditiva `fonte_id`) e as telas de projetos, fontes, aportes, emendas e prestação de contas navegando umas para as outras.
- 2026-12-02 · v1.6 — US-CAPT-009 entregue (ADR 0470): chamamento público MROSC no projeto, etapas e exigências do edital com documento, progresso e próximo prazo, e a declaração do art. 39 gerada em PDF.
- 2026-12-03 · v1.8 — US-CAPT-011: painel próprio de anexar documento à exigência (canvas CaptAnexar).
- 2026-12-03 · v1.7 — US-CAPT-010 entregue (PR E1 · ADR 0478): rubrica de tecnologia pela tabela de preços aprovada e proposta em PDF.
- 2026-12-18 · v1.9 — ADR 0504: US-CAPT-012 (robô de editais com a Jana) e US-CAPT-013 (tela da plataforma para conferir e publicar o catálogo comum).
- 2026-12-24 · v1.10 — US-CAPT-020 entregue: execução do projeto (remanejamento, rateio, frequência, conta própria e rascunho), tudo desligado de nascença.

## Referências

- [ADR 0452 — projetos de captação de recursos](../../decisions/0452-captacao-projetos-de-captacao-de-recursos.md)
- [ADR 0093 — multi-tenant Tier 0](../../decisions/0093-multi-tenant-isolation-tier-0.md)
- [ADR 0358 — doutrina de teste tenant 98](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)
- [SCOPE](SCOPE.md) · [BRIEFING](BRIEFING.md)
