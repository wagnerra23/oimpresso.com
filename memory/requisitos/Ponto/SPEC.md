---
id: requisitos-ponto-spec
module: Ponto
status: ativo
version: "1.3.0"
last_updated: "2026-12-22"
owners: [W, E]
parent_adr: 0094-constituicao-v2-7-camadas-8-principios
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
  - 0094-constituicao-v2-7-camadas-8-principios
  - 0358-doutrina-de-teste-tenant-98-supersede-0101
  - 0121-oimpresso-modular-especializado-por-vertical
  - 0155-rubrica-module-grade-v3
piloto: biz=1 WR2 Sistemas (Wagner operador interno — time CLT real) — NÃO biz=4 (Larissa vestuário <20 empregados Art. 74 CLT desobriga)
prazo_regulatorio_critico: AEJ canon Portaria 671/2021 Anexo VI (substitui AFDT) + eSocial S-2230 novo formato afastamento 2026
---

# SPEC — Modules/Ponto

> Modulo de controle eletronico de ponto eletronico do oimpresso, fundacao legal CLT + Portaria MTP 671/2021. Originalmente nasceu como Ponto WR2 (legacy Delphi/Firebird) e foi reimplementado em Laravel modular como prova-conceito de modulo Tier 1 com compliance forte.
>
> **Status atual (2026-05-25):** Backbone funcional (marcacao + REP-P + apuracao + intercorrencia + banco horas). Nota module-grade-v3 = **69/100**. Audit sênior 2026-05-25 identificou 5 gaps P0 + revelou que **AFDT está OUTDATED** (Portaria 671/2021 substituiu por AEJ canon — ver US-PONTO-006 + US-PONTO-009 nova).
> **Cliente piloto:** WR2 Sistemas (interno, biz=1) — homologa pre-cliente externo.
> **Multi-tenant:** Tier 0 IRREVOGAVEL ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)).

## Mission

Atender empregador BR (CLT) com **registro eletronico de ponto auditavel + imutavel + LGPD-compliant** que satisfaca AFD e AEJ (Portaria 671/2021 Anexos I e VI; o AFDT saiu do catalogo pela ADR 0413), apuracao automatica de horas (jornada/HE/intervalo/banco horas), e workflow de intercorrencias (atestado/abono/falta) com aprovacao hierarquica.

## Non-Goals

- ❌ Folha de pagamento (handoff via eSocial S-1200/S-2299 — out of scope)
- ❌ Biometria facial/digital propria (REP-P certificado terceiros)
- ❌ Substituicao de REP-A homologado INMETRO (apenas REP-P web/mobile)

## Stakeholders

| Papel | Quem | Interesse |
|---|---|---|
| Dono | Wagner [W] | Compliance + diferencial vs concorrentes (Replicon, Tangerino, Pontotel) |
| Suporte CLT | Eliana[E] (advogada) | Lei aplicada certa (Art. 66, 71, 74 §2o) |
| Cliente piloto | WR2 (biz=1) | Funciona pra time interno antes de oferecer pra cliente externo |
| Auditor MTE | externo | Geracao AFD e AEJ integra a Portaria 671/2021 (Anexos I e VI) |

## User Stories canon

> Numerac.: US-PONTO-NNN. Status: `done` (em prod) · `wip` (em sprint) · `backlog` (gap aberto).

### US-PONTO-001 · Relogio web pra registrar entrada/saida (REP-P)

**Implementado em:** _parcial_ · `Modules/Ponto/Services/MarcacaoService.php` · `Modules/Ponto/Services/NsrService.php` · `Modules/Ponto/Services/MobileMarcacaoService.php` · `Modules/Ponto/Http/Controllers/Api/MobileMarcacaoController.php` · `resources/js/Pages/Ponto/Mobile/Index.tsx` · `Modules/Ponto/Tests/Feature/Wave28MobileMarcacaoTest.php` · `Modules/Ponto/Tests/Feature/RepPMobileContratoTest.php` · verificado@2a5810759 (2026-09-29) — API `/ponto/api/*` (#8130) e tela `/ponto/mobile` (thread 06) no ar, sem biometria (ADR 0383); comprovante ao trabalhador é a US-PONTO-010; IP não é gravado (2026-10-01)

**Como** colaborador,
**quero** marcar entrada/saida no celular ou desktop com 1 clique,
**para que** meu registro de jornada seja capturado em tempo real, com geolocalizacao — sem foto nem biometria ([ADR 0383](../../decisions/0383-ponto-interno-nao-coleta-biometria.md), LGPD Art. 5º II + Art. 11).
**Aceitacao:**
- Marcacao gravada em `ponto_marcacoes` com `origem=REP_P`, `hash` SHA-256 encadeado na cadeia do colaborador, `created_at` automatico
- Geolocalizacao (lat/lon) gravada; GPS com precisao pior que 500 m recusa a marcacao (ADR 0419)
- IP: ❌ **nao gravado** — a coluna `ponto_marcacoes.ip` existe, mas o `MobileMarcacaoService` nao a preenche (medido 2026-10-01). Gravar o IP ou retirar este criterio e decisao [W]
- NSR sequencial sem lacunas **por colaborador** (`NsrService::proximoRepP`, [W] 2026-09-29). O REP-P grava `rep_id` nulo, logo a constraint `unique(rep_id, nsr)` nao cobre o REP-P: a unicidade vem do lock na linha do colaborador
- Comprovante ao trabalhador (PDF assinado com QR Code, Portaria 671 arts. 79-80): **fora desta US** — e a US-PONTO-010, ainda pendente
- **Status:** doing (marcacao, NSR, hash e tela `/ponto/mobile` no ar em prod biz=1; falta o IP. Ate 2026-10-01 esta linha dizia `done` e listava o comprovante como entregue — levantamento legal no PR #8417)

**DoD:** os UC-REPP do `Mobile/Index.casos.md` verdes na lane `ponto-pest` (`RepPMobileContratoTest`) **e** a decisão [W] sobre o IP aplicada (gravar ou retirar o critério). O comprovante não entra nesta DoD: é a US-PONTO-010.

### US-PONTO-002 · Marcacao via REP-A (importacao AFD)

**Implementado em:** _parcial_ · `Modules/Ponto/Services/AfdParserService.php` · `Modules/Ponto/Entities/Importacao.php` · `Modules/Ponto/Http/Controllers/ImportacaoController.php` · `Modules/Ponto/Console/Commands/ImportAfdCommand.php` · `Modules/Ponto/Tests/Feature/ImportacaoTest.php` · `Modules/Ponto/Tests/Feature/AfdLeiaute671ContratoTest.php` · verificado@8af585a (2026-07-02) — em 2026-09-25 o `AfdLeiaute671ContratoTest` provou que o parser só lia o leiaute 1510 (o 671 caía 100% em erro; a nota de 07-02 dizia o inverso) e ele passou a ler os dois: 1510 por PIS e 671 leiaute "004" por CPF (tipos 1/3/7/9 + assinatura). Em 2026-09-28 o cabeçalho 1510 passou a ser lido nas posições do Anexo I (nº de fabricação 188-204) e o CRC-16 (671, tipos 1-5) e o hash SHA-256 encadeado (tipo 7) passaram a ser conferidos: divergência vira aviso no log da importação e nunca rejeita o arquivo (decisão [W] 2026-09-28)

**Como** RH,
**quero** importar arquivo AFD/AFDT de REP-A homologado,
**para que** marcacoes do equipamento sejam consolidadas no oimpresso sem digitacao manual.
**Aceitacao:**
- Suporta AFD da Portaria 1.510/2009 (legado, colaborador por PIS) e AFD da Portaria 671/2021 leiaute "004" (atual, colaborador por CPF), detectados pelo formato do registro. AFDT e formato da 1510 (ADR 0413 W7)
- Validacao de integridade: NSR sequencial, hash encadeado, faltas detectadas
- `Modules/Ponto/Entities/Importacao` registra arquivo + checksum + linhas processadas + erros
- Importacao idempotente (mesma AFD pode ser re-uploadada sem duplicar marcacoes)
- **Status:** doing (leitura dos 2 leiautes pronta; CRC-16/hash conferidos com aviso, sem rejeicao — ver `Importacao::ESTADO_*`)

**DoD:** `AfdLeiaute671ContratoTest` e `ImportacaoTest` verdes na lane `ponto-pest`, cobrindo os dois leiautes, a reimportação idempotente e o aviso de CRC/hash divergente.

### US-PONTO-003 · Workflow de intercorrencia (atestado/abono/falta)

**Implementado em:** `Modules/Ponto/Http/Controllers/IntercorrenciaController.php` · `Modules/Ponto/Services/IntercorrenciaService.php` · `Modules/Ponto/Services/IntercorrenciaAIClassifier.php` · `Modules/Ponto/Entities/Intercorrencia.php` · `Modules/Ponto/Tests/Feature/IntercorrenciaAIClassifierTest.php` · verificado@8af585a (2026-07-02)

**Como** colaborador,
**quero** registrar atestado medico / abono / pedido de folga,
**para que** ausencia seja justificada e nao desconte salario indevidamente.
**Aceitacao:**
- Estados: `RASCUNHO` → `PENDENTE` → `APROVADA` / `REJEITADA` → `APLICADA`
- Aprovador hierarquico (`solicitante_id`, `aprovador_id`, `aprovado_em`, `motivo_rejeicao`)
- Tipos canon: `ATESTADO`, `FALTA`, `ABONO`, `FERIAS`, `LICENCA`, `OUTROS`
- Anexo (atestado scaneado) em `anexo_path` com storage privado scoped por business
- Impacto em apuracao via flag `impacta_apuracao` e desconto banco horas via `descontar_banco_horas`
- **Status:** done (IntercorrenciaController + workflow + IntercorrenciaAIClassifier para sugerir tipo)

**DoD:** os UC-INTCRE, UC-INTEDT e UC-INTSH dos `Intercorrencias/*.casos.md` verdes na lane `ponto-pest` (`IntercorrenciaContratoTest`, `IntercorrenciaEditContratoTest`) e o `IntercorrenciaAIClassifierTest` verde. Até 2026-08-03 o `store()` não gravava (US-PONTO-013): esta US só passou a ser verdade com aquela.

### US-PONTO-004 · Banco de horas com saldo + creditos/debitos

**Implementado em:** `Modules/Ponto/Http/Controllers/BancoHorasController.php` · `Modules/Ponto/Services/BancoHorasService.php` · `Modules/Ponto/Entities/BancoHorasMovimento.php` · `Modules/Ponto/Entities/BancoHorasSaldo.php` · `Modules/Ponto/Tests/Feature/BancoHorasTest.php` · verificado@8af585a (2026-07-02)

**Como** empregador,
**quero** acumular HE extras como banco de horas e debitar faltas,
**para que** o colaborador possa compensar sem custo de HE imediato.
**Aceitacao:**
- `ponto_banco_horas_saldo` mantem saldo atual por colaborador
- `ponto_banco_horas_movimentos` registra creditos/debitos (CREDITO, DEBITO, PAGAMENTO, EXPIRACAO, AJUSTE) — **append-only**
- Multiplicador HE configuravel (1.00 normal, 1.50 50%, 2.00 100% — Art. 7o XVI CF/88)
- Vinculacao com `apuracao_dia_id` e `intercorrencia_id` (rastreabilidade)
- Validade configuravel (acordo coletivo permite ate 6 meses — Art. 59 §5o CLT)
- **Status:** done (BancoHorasMovimento + BancoHorasSaldo + BancoHorasController)

**DoD:** `BancoHorasTest` e os UC-BHIDX/UC-BHSHOW (`BancoHorasImportacaoContratoTest`) verdes na lane `ponto-pest`. A imutabilidade do ledger é a US-PONTO-011.

### US-PONTO-005 · Apuracao automatica de jornada (Art. 66 + 71 CLT)

**Implementado em:** _parcial_ · `Modules/Ponto/Services/ApuracaoService.php` · `Modules/Ponto/Entities/ApuracaoDia.php` · `Modules/Ponto/Tests/Unit/ApuracaoServiceTest.php` · `Modules/Ponto/Tests/Feature/FeriadoApuracaoContratoTest.php` · verificado@3fd59618c0 (2026-12-22) — o feriado do HRM é lido e o trabalho nele vai para `he_feriado_minutos`, fora da HE de 50% e do banco de horas (`ApuracaoService::aplicarFeriado`, UC-FER-01..08, D5 [W] 2026-09-29). Em 2026-07-02 esta linha dizia "falta HE 100% em domingo/feriado"; a parte do feriado caducou. Falta: domingo trabalhado não foi medido, e o `ApuracaoServiceTest` está fora de qualquer lane de PR (medido 2026-12-22, `test-lane-coverage`: 2 de 78 testes do Ponto fora, ele e o MarcacaoServiceTest da pasta Unit)

**Como** RH,
**quero** apuracao automatica de horas trabalhadas, HE, intervalo intra/interjornada,
**para que** folha de pagamento receba dados validos sem retrabalho.
**Aceitacao:**
- `ponto_apuracao_dia` consolida por dia: horas trabalhadas, HE 50%, HE 100% (dom/feriado), intervalo concedido, faltas
- Regras CLT aplicadas:
  - **Art. 66:** intervalo interjornada minimo 11h consecutivas
  - **Art. 71 §1o:** intervalo intrajornada 1h se jornada >6h (tolerancia 5min via Portaria)
  - **Art. 71 §4o:** intrajornada nao concedido = horas extras com adicional 50%
- Tolerancia 10min/dia (5min entrada + 5min saida) — Art. 58 §1o CLT
- **Status:** doing (ApuracaoDia + apuracao com feriado em dobro; domingo trabalhado nao medido)

**DoD:** `ApuracaoServiceTest` dentro da lane `ponto-pest` e verde, `FeriadoApuracaoContratoTest` verde, e um caso que prove o domingo trabalhado.

### US-PONTO-006 · Geracao AFD legacy pra fiscalizacao MTE (REP-A INMETRO)

**Implementado em:** _pendente_ — backlog: `RelatorioController::gerar()` so tem esqueleto (`abort(501)`), gerador AFD legacy nao implementado; baixa prioridade (AEJ canon prioritario)

**Como** RH com REP-A legacy,
**quero** gerar arquivo AFD a qualquer momento,
**para que** auditor MTE possa exportar e verificar conformidade transitiva.
**Aceitacao:**
- Layout AFD (Portaria 1.510/2009 Anexo I) — REP-A homologado INMETRO ainda valido transitivamente
- Periodo selecionavel (dia, mes, intervalo custom)
- Filtro por REP e por colaborador
- Download em `.txt` UTF-8 sem BOM
- Hash SHA-256 do arquivo final exibido na tela
- **Status:** backlog (RelatorioController estrutura pronta, gerador AFD legacy por implementar — baixa prioridade hoje, AEJ canon prioritário)
- **⚠️ Audit sênior 2026-05-25:** AFDT REMOVIDO desta US — Portaria 671/2021 substituiu AFDT + ACJEF por **AEJ** (Anexo VI). Ver US-PONTO-009 nova.

### US-PONTO-009 · Geracao AEJ canon Portaria 671/2021 Anexo VI (CRITICO REGULATORIO)

**Implementado em:** _parcial_ · `Modules/Ponto/Services/AejService.php` · `Modules/Ponto/Http/Controllers/RelatorioController.php` · `Modules/Ponto/Tests/Feature/RelatorioLegalContratoTest.php` · verificado@93d6a5d11c (2026-10-26) — o AEJ leiaute 002 sai desde o #8242 (ADR 0420, UC-RELIDX-10..12), recusando dado legal ausente. Falta a assinatura CAdES `.p7s`, que depende do e-CNPJ A1 e de ADR nova (ADR 0413 D2). Ate 2026-09-29 esta linha dizia `_pendente_` com `abort(501)`, o que era verdade naquela data

**Testado em:** `Modules/Ponto/Tests/Feature/RelatorioLegalContratoTest.php` (UC-RELIDX-10..12)

**Aceite:** (estado medido em 2026-10-26)
- [x] Leiaute AEJ versão "002" do MTE, ISO 8859-1, lendo a apuração (ADR 0420)
- [x] Dado legal ausente (CPF, PTRP, motivo de marcação manual) recusa com a contagem, nunca inventa campo
- [x] Só o empregador da sessão entra no arquivo (Tier 0, ADR 0093)
- [ ] Assinatura CAdES `.p7s` — depende do e-CNPJ A1 e de ADR nova (ADR 0413 D2)

**Como** RH,
**quero** gerar arquivo AEJ (Arquivo Eletronico de Jornada) com assinatura CAdES `.p7s`,
**para que** fiscalizacao MTE aceite auditoria (REP-P canon pos-2021).
**Aceitacao:**
- Layout AEJ Anexo VI Portaria 671/2021 — ASCII ISO 8859-1
- Assinatura digital CAdES detached `.p7s` (lib `phpseclib` ou equivalente)
- Cert A1 oimpresso institucional reutilizado (ADR 0186 chain Fiscal)
- 5 tipos de registro: cabecalho, identificacao empregador, marcacoes, ajustes, trailer
- Periodo selecionavel + filtro REP + colaborador
- Download ZIP contendo `.txt` AEJ + `.p7s` assinatura
- Pest fixtures fiscal MTE compliance + smoke biz=1 WR2 (Wagner operador interno CLT real)
- **Status:** doing (o AEJ 002 sai desde o #8242; falta só a assinatura CAdES. Ate 2026-12-22 esta linha dizia `backlog`, contradizendo a ancora `_parcial_` acima — GAP-PONTO-001 audit senior 2026-05-25)
- ~~**Eliana revisao OBRIGATORIA** ANTES implementacao~~ — o leiaute saiu pela ADR 0420 sem essa revisao; a revisao legal [E] segue pendente no `LEGAL-REP-P-portaria-671.md` (`revisora: pendente`), agora como conferencia do que existe
- **Esforco estimado:** 3-5 dev-days IA-pair (fator 10x ADR 0106)
- **Pre-req:** ADR formal "Ponto = compliance CLT append-only" + revisao Eliana SPEC AEJ vs ACJEF antigo

### US-PONTO-010 · Comprovante PDF QR Code (Anexo I §5.5 Portaria 671)

**Implementado em:** _pendente_ — GAP-PONTO-002: nao existe comprovante PDF por marcacao com QR Code nem endpoint publico de verificacao (`ReportService` so gera espelho mensal); depende de US-PONTO-009 (cert A1 + assinatura)

**Como** colaborador,
**quero** baixar comprovante PDF da minha marcacao com QR Code verificavel,
**para que** posso provar registro perante terceiros (sindicato, processo trabalhista).
**Aceitacao:**
- PDF gerado server-side (dompdf ou similar) com PAdES (assinatura embedded)
- QR Code contem hash SHA-256 da marcacao + URL publica de verificacao
- Endpoint publico GET /ponto/comprovante/{hash}/verificar (sem auth — verificacao 3os)
- Pest verifica hash em QR match com banco
- **Status:** backlog (GAP-PONTO-002 audit senior 2026-05-25)
- **Pre-req:** US-PONTO-009 (cert A1 chain + assinatura CAdES estabelecida primeiro)

### US-PONTO-007 · Multi-tenant isolation (Tier 0 IRREVOGAVEL)

**Implementado em:** `Modules/Ponto/Entities/Marcacao.php` · `Modules/Ponto/Tests/Feature/MultiTenantIsolationTest.php` · `Modules/Ponto/Tests/Feature/CrossTenantMarcacaoTest.php` · `Modules/Ponto/Tests/Feature/MultiTenantAppendOnlyTest.php` · verificado@8af585a (2026-07-02)

**Como** plataforma SaaS,
**preciso** que dados de um business NUNCA vazem pra outro,
**para que** LGPD Art. 7o + sigilo trabalhista sejam preservados.
**Aceitacao:**
- Toda Eloquent Model do modulo (Marcacao, Intercorrencia, BancoHorasMovimento, BancoHorasSaldo, Colaborador, Escala, Importacao, Rep, ApuracaoDia, EscalaTurno) tem `business_id` indexado + FK
- Pest cross-tenant biz=1 vs biz=99 cobrindo SELECT scoped + INSERT bulk + JOIN
- Jobs assincronos recebem `$businessId` no constructor — session() proibido em fila ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md))
- **Status:** done (cobertura adicionada Wave Massive 2026-05-16 — `MultiTenantAppendOnlyTest` + `CrossTenantMarcacaoTest`)

**DoD:** `MultiTenantIsolationTest`, `CrossTenantMarcacaoTest` e `MultiTenantAppendOnlyTest` verdes na lane `ponto-pest`. O `CrossTenantMarcacaoTest` é anterior à [ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md) e ainda usa biz=1 contra 99 (medido 2026-12-22); a doutrina hoje é o tenant fictício 98 contra o 99.

### US-PONTO-008 · Imutabilidade append-only (Portaria 671/2021)

**Implementado em:** `Modules/Ponto/Database/Migrations/2026_04_18_000004_create_ponto_marcacoes_table.php` · `Modules/Ponto/Entities/Marcacao.php` · `Modules/Ponto/Entities/BancoHorasMovimento.php` · `Modules/Ponto/Tests/Feature/MultiTenantAppendOnlyTest.php` · verificado@8af585a (2026-07-02) — trigger MySQL BEFORE UPDATE/DELETE + override Eloquent (defesa em profundidade)

**Como** auditor MTE,
**preciso** que marcacoes nao possam ser alteradas ou deletadas apos gravadas,
**para que** confiabilidade legal do registro seja preservada.
**Aceitacao:**
- `ponto_marcacoes` — trigger MySQL `BEFORE UPDATE` e `BEFORE DELETE` SIGNAL SQLSTATE '45000' bloqueia
- `Marcacao::update()` e `Marcacao::delete()` em PHP lancam `RuntimeException` (defesa em profundidade)
- `BancoHorasMovimento::update()` e `delete()` idem (saldo deve ser auditavel)
- Para "corrigir": criar marcacao com `origem=ANULACAO` apontando a original via `marcacao_anulada_id`
- Pest cobre tentativa UPDATE/DELETE e confirma exception
- **Status:** done (cobertura adicionada Wave Massive 2026-05-16 — `MultiTenantAppendOnlyTest`)

**DoD:** `MultiTenantAppendOnlyTest` verde na lane `ponto-pest`, provando que UPDATE e DELETE em `ponto_marcacoes` falham no trigger e no model.

### US-PONTO-011 · Fechar o append-only do ledger de banco de horas

**Implementado em:** _parcial_ · `Modules/Ponto/Entities/BancoHorasMovimento.php` · `Modules/Ponto/Tests/Feature/BancoHorasImportacaoContratoTest.php` · verificado@3fd59618c0 (2026-12-22) — a camada do ORM fechou: `static::updating` recusa o `save()` de movimento existente (`BancoHorasMovimento::booted`, PR #12370), provado pelo `UC-BHSHOW-01`. Falta a 2a camada, o trigger MySQL em `ponto_banco_horas_movimentos` (nenhuma migration do ledger tem trigger; medido 2026-12-22), que e do lote 2 da auditoria de 2026-12-22. Ate 2026-12-22 esta linha dizia `_pendente_` (GAP-PONTO-010; era GAP-PONTO-003 ate 2026-12-22, renomeado porque o `AUDIT-SENIOR-2026-05-25.md` ja usava o 003 para outro gap).

**Testado em:** `Modules/Ponto/Tests/Feature/BancoHorasImportacaoContratoTest.php`

**Como** auditor de banco de horas,
**preciso** que movimento gravado nao possa ser alterado por nenhum caminho do ORM,
**para que** o extrato mantenha valor probatorio em reclamatoria (CLT Art. 59 §5o).
**Aceitacao:**
- `$mov->minutos = X; $mov->save()` em movimento existente FALHA (hoje grava — `Model::save()` chama `performUpdate()` sem passar pelo `update()` publico)
- Caminho: guard no evento `saving` rejeitando `exists === true`, OU trigger MySQL como em `ponto_marcacoes` (defesa em profundidade, que e o que a irma tem)
- Fix medido como seguro: producao so usa `BancoHorasMovimento::create(...)`; varredura contada = ZERO `save()` em movimento existente
- **Janela barata:** medido em prod 2026-08-03 — `ponto_banco_horas_movimentos` = 0 e `ponto_banco_horas_saldo` = 0. Impacto em dados e 0→0, o que satisfaz a REGRA MESTRE trivialmente. Depois do modulo entrar em uso, exige auditoria de saldo.
**DoD:** `UC-BHSHOW-01` verde na lane `ponto-pest` (camada ORM, cumprida) **e** trigger MySQL `BEFORE UPDATE`/`BEFORE DELETE` em `ponto_banco_horas_movimentos` com teste que prove o SIGNAL (camada do banco, pendente).

- **Status:** doing (ORM fechado; trigger pendente — Tier 0 `[V0]`)

### US-PONTO-012 · Corrigir os atributos fantasma do modulo (4 instancias)

**Implementado em:** `Modules/Ponto/Http/Controllers/EspelhoController.php` · `Modules/Ponto/Http/Controllers/EscalaController.php` · `Modules/Ponto/Http/Controllers/ImportacaoController.php` · `Modules/Ponto/Tests/Feature/EspelhoContratoTest.php` · `Modules/Ponto/Tests/Feature/EscalaFormContratoTest.php` · `Modules/Ponto/Tests/Feature/ImportacaoIndexContratoTest.php` · `Modules/Ponto/Tests/Feature/BancoHorasImportacaoContratoTest.php` · `Modules/Ponto/Tests/Feature/ImportacaoShowContratoTest.php` · `Modules/Ponto/Http/Controllers/ConfiguracaoController.php` · `resources/js/Pages/Ponto/Configuracoes/Index.tsx` · `Modules/Ponto/Tests/Feature/ConfiguracaoContratoTest.php` · verificado@153a65b (2026-09-05) — GAP-PONTO-011 (era GAP-PONTO-004 ate 2026-12-22; renomeado pela colisao com o `AUDIT-SENIOR-2026-05-25.md`): padrao nomeado pelo SDD §9 (D-1/D-8); a varredura de 2026-08-03 fechou a pendencia do §10 Onda 1 e achou 2 instancias novas.

**Testado em:** `Modules/Ponto/Tests/Feature/ImportacaoShowContratoTest.php`

> Este campo lista o que declara `@covers-us US-PONTO-012` — e por isso traz UM arquivo, nao os cinco. As outras tres instancias tem teste proprio (`EspelhoContratoTest` · `EscalaFormContratoTest` · `ImportacaoIndexContratoTest` · `BancoHorasImportacaoContratoTest`, todos no `Implementado em:` acima e todos verdes no mesmo run), mas eles declaram as US que sao deles. Retro-anotar `@covers-us US-PONTO-012` neles seria escrever contrato alheio; quem cobrir mais instancias declara e entra aqui.

**Como** RH que fecha folha,
**preciso** que a tela mostre o que esta gravado no banco,
**para que** eu nao decida sobre numero que a interface inventou.
**Aceitacao:**
- `EspelhoController` le `tem_divergencia` — nao e coluna nem accessor (a verdade e `estado === DIVERGENCIA`). O RH fecha folha sem ver violacao de Art. 66/71 → `UC-ESPSH-01`
- `EscalaController@edit` le `entrada`/`saida`/`almoco_inicio`/`almoco_fim` — as colunas sao `hora_*`. A edicao de escala mostra TODOS os horarios vazios, sempre → `UC-ESCF-01`
- `ImportacaoController` le `linhas_criadas`/`linhas_ignoradas` (reais: `linhas_sucesso`/`linhas_erro`) em `index` E `show` → `UC-IMPIDX-03` e `UC-IMPSH-04`
- `ImportacaoController` le `erro_mensagem` (reais: `log`/`erros_amostra`); o `Show.tsx:82` faz `{i.erro_mensagem && <Alert>}`, logo o alerta de erro NUNCA renderiza → vira `UC-IMPSH-05`
- **5a instancia (2026-09-28):** `Configuracoes/Index.tsx` lia 13 chaves que nao existem em `Modules/Ponto/Config/config.php` (nome trocado e, em 2 casos, outra unidade) e mostrava "desligada"/"Nao" para imutabilidade, NSR e hash. Corrigida a leitura; o controller passou a enviar `marcacao` e `esocial` → `UC-CFGIDX-02`. Registrada DEPOIS da DoD abaixo (que fechou as 4 primeiras); o veredito de lane dela ainda nao existe
- Os testes assertam COMPORTAMENTO, nao a chave literal — ha mais de uma correcao legitima (renomear a leitura, accessor, ou `$appends`), e assert por chave reprovaria as outras

**DoD:** os 4 UCs verdes na lane `ponto-pest`.

> Escrito como `**DoD:**` (e nao so no bullet abaixo) porque e a forma que a maquina le: o `DOD_RE` do `anchor-lint --check-entry` aceita `DoD`/`Aceite`/`Criterios de Aceite`, nao o `**Aceitacao:**` que este SPEC usa. Uma US que se declara IMPLEMENTADA sem DoD legivel reprova o gate de entrada (ADR 0275/0303) — as demais US daqui passam por grandfather no baseline, e divida nova nao herda isenção.

- **DoD CUMPRIDA — recibo, nao afirmacao.** JUnit do run [33942364334](https://github.com/wagnerra23/oimpresso.com/actions/runs/33942364334) da lane `PHP / Pest (Ponto · MySQL)`, os 5 ids das 4 instancias no MESMO run e todos com assertions > 0 (assertions > 0 e o que separa "passou" de "pulou" — LC-13): `UC-ESPSH-01` pass/6 · `UC-ESCF-01` pass/6 · `UC-IMPIDX-03` pass/4 · `UC-IMPSH-04` pass/6 · `UC-IMPSH-05` pass/12. Lane inteira: 279 passed · 0 failed · 1 skipped · 939 assertions
- **O ultimo a fechar foi o `UC-IMPSH-05`** (PR #6802): a LEITURA do `erro_mensagem` ja tinha sido corrigida antes, mas nenhum teste exercia o caso — `git grep -l UC-IMPSH-05` devolvia 3 arquivos e ZERO de teste. Codigo consertado sem prova nao fecha DoD que pede UC verde
- ⚠️ Nos `*.casos.md` os `UC-IMPSH-01..04` seguem `🧪` e nao `✅`, e isso NAO contradiz este recibo: eles vivem em classe PHPUnit com o UC em docblock, o `name` do `<testcase>` sai sem hifen e o manifesto do G-7 nunca os enxerga — `✅` ali seria `status:unverified`. Converter `BancoHorasImportacaoContratoTest` pra `it()` e o que os tira do `⛓`, e e chip a parte
- **Status:** done (as 4 instancias de atributo fantasma leem a coluna real; os 5 UCs verdes na lane no run 33942364334)

### US-PONTO-013 · Consertar as duas telas que nao persistem

**Implementado em:** `Modules/Ponto/Http/Controllers/IntercorrenciaController.php` · `Modules/Ponto/Http/Controllers/EscalaController.php` · `Modules/Ponto/Http/Requests/StoreEscalaRequest.php` · `Modules/Ponto/Tests/Feature/IntercorrenciaContratoTest.php` · `Modules/Ponto/Tests/Feature/EscalaFormContratoTest.php` · verificado@3fd59618c0 (2026-12-22) — `IntercorrenciaController@store` injeta o `business_id` da sessao e `EscalaController@update` recebe o `StoreEscalaRequest`; `UC-INTCRE-01` e `UC-ESCF-02` constam ✅ verde na lane nos `casos.md`. GAP-PONTO-012 (era GAP-PONTO-005 ate 2026-12-22, renomeado pela colisao com o `AUDIT-SENIOR-2026-05-25.md`): dois caminhos de escrita quebrados, causas independentes, ambos provados pela lane em 2026-08-03. Ate 2026-12-22 esta linha dizia `_pendente_`.

**Testado em:** `Modules/Ponto/Tests/Feature/IntercorrenciaContratoTest.php` · `Modules/Ponto/Tests/Feature/EscalaFormContratoTest.php`

**Como** operador de RH,
**preciso** que registrar intercorrencia e salvar escala gravem de fato,
**para que** o que eu digito nao se perca em silencio.
**Aceitacao:**
- **Intercorrencia nao grava** (`CU-PONTO-05` · prova `UC-INTCRE-01`): `business_id` nunca e atribuido — o `IntercorrenciaRequest` nao declara a chave, o `Service::criar()` seta so `codigo`/`solicitante_id`/`estado`, o `creating` so gera UUID, o trait `HasBusinessScope` so adiciona scope de LEITURA, ha 0 `observe()` no modulo, e a coluna e NOT NULL + FK sem default. O Service denuncia que sabia: usa `($dados['business_id'] ?? 0)`
- **Escala nao salva** (prova `UC-ESCF-02`): `EscalaController@update` recebe `Illuminate\Http\Request` e chama `$request->validated()` — metodo que so existe em `FormRequest` (medido: 0 em `Http/Request.php`, 0 macros no projeto). O `store()` funciona, entao so a edicao quebra. O padrao certo esta no mesmo modulo: `IntercorrenciaController` usa `IntercorrenciaRequest`
- **Alerta de documentacao:** o SDD §5.3 F4 descreve o fluxo de intercorrencia como se funcionasse e US-PONTO-003 estava marcada implementada. Nenhum teste exercitava o `store()` por HTTP. Vale conferir os outros "Implementado em:" do modulo
- Prioridade baixa porque o modulo NAO tem uso em prod (medido 2026-08-03: 0 marcacoes, 0 intercorrencias, 0 escalas). **Sobe para p0 no dia em que alguem for bater ponto**
**DoD:** `UC-INTCRE-01` e `UC-ESCF-02` verdes na lane `ponto-pest`.

- **Status:** done

### US-PONTO-014 · Lane required de Ponto vira arvore-menos-quarentena

> owner: — · priority: p0 · estimate: 5h · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — o workflow `.github/workflows/ponto-pest.yml` segue com allowlist inline; `.github/ponto-pest-quarantine.list` nao existe.

> **Re-medido em 2026-12-22 — a premissa desta US caducou.** O titulo dizia "vermelha no main ha 5 runs; 27 de 38 testes fora da allowlist". Hoje a arvore tem **78** testes, **76** estao na allowlist e so **2** ficam fora (`Unit/ApuracaoServiceTest.php` e `Unit/MarcacaoServiceTest.php`, por `node scripts/governance/test-lane-coverage.mjs`), e os 6 ultimos runs da lane no `main` sao `success` (2026-12-15 a 12-22). O que segue verdade: a lane e allowlist, nao arvore-menos-quarentena, e arquivo novo nao entra rodando sozinho. Antes de executar, re-medir e decidir se a troca de mecanismo ainda vale o custo. O contexto abaixo e o de 2026-08-07 e fica como registro.

- Contexto: a lane `PHP / Pest (Ponto · MySQL)` e **required** (`governance/required-checks-baseline.json`, promovida 2026-08-05 pela ADR 0369, Tier 0 por Portaria MTP 671/2021) e os **5 ultimos runs no `main` estao em `failure`**. O step que falha e `Run Pest (Ponto · MySQL) — ALLOWLIST VERDE (catraca)` — falha de teste, nao de infra (ADR 0369 classificou 5, 0 infra).
- **A prioridade e do GATE, nao do modulo.** O modulo nao tem uso em prod (medido 2026-08-03: 0 marcacoes / 0 intercorrencias / 0 escalas — ver US-PONTO-013), mas a lane e required e fica vermelha pra qualquer PR que toque os paths de Ponto; e gate permanentemente vermelho nao detecta regressao nova.
- Medido em `origin/main` 2026-08-07 — o buraco aqui e **maior** que o do Estoque: arvore `Modules/Ponto/Tests/**Test.php` = **38** · nomeados na allowlist inline = **11** · **fora = 27 (71%)**.
- Entre os 27 ha nomes que, **pelo nome**, cobrem contrato duro: `CrossTenantMarcacaoTest`, `MultiTenantIsolationTest`, `MultiTenantAppendOnlyTest`, `Wave11LgpdComplianceTest`, `Wave18BusinessScopeTest`, `BancoHorasTest`, `EspelhoTest`. O que eles de fato provam **nao foi medido** — o nome e promessa, nao recibo.
- ⚠️ `Modules/Ponto/Tests/{Feature,Unit}` **estao** no `phpunit.xml` (linhas 36-37), mas **registro nao e execucao** (§5 proibicoes 2026-08-02). Antes de afirmar que os 27 "nao rodam em lugar nenhum", exigir as duas pernas: varredura repo-wide com `rg --hidden` (§5 2026-07-30) **+** consulta ao dono do inventario (§5 2026-07-28).
- Receita ja provada 2× no repo: `.github/workflows/financeiro-pest.yml` (origem) e `.github/workflows/estoque-pest.yml` ([#5387](https://github.com/wagnerra23/oimpresso.com/pull/5387), mergeado 2026-08-07 — o `main` saiu de 3 `failure` seguidas para `success` em `888db02a6c4`).

**Acceptance:**
- [ ] `run-set` = tudo em `Modules/Ponto/Tests/**Test.php` **menos** `.github/ponto-pest-quarantine.list` (particao total — arquivo novo entra rodando)
- [ ] cada linha da quarentena nomeia **qual contrato falha**; sem motivo escrito vira gaveta
- [ ] step de anti-apodrecimento: falha se path listado nao existir mais
- [ ] quarentena impressa por extenso em todo run
- [ ] `merge=union` pro `.list` no `.gitattributes`
- [ ] status dos 27 medido **um a um** no CT 100, nao presumido
- [ ] lane verde no `main` — com `assertions > 0` no sumario JUnit, nao so `0 failed` (LC-13)

⛔ **Tier 0 — nao vale silenciar por conveniencia:** `ponto_marcacoes` e append-only por forca de lei (Portaria 671/2021). Teste de imutabilidade, cross-tenant ou LGPD que hoje esta fora da allowlist **nao entra na quarentena so pra fechar a lane** — se ele falhar, a falha **e o achado**, e a correcao e decisao [W].

**Refs:** ADR 0369 · PR #5387 (modelo) · §5 proibicoes 2026-08-04 (isencao que esvazia o gate) · LC-13.

### US-PONTO-015 · Fechamento de competência (ADR 0413)

> owner: — · priority: p2 · estimate: — · status: done · type: story
> blocked_by: — (desbloqueada pela ADR 0413, 2026-09-24; o bloqueio original era "decisão [W] sobre o comportamento")

**Implementado em:** `Modules/Ponto/Database/Migrations/2026_09_25_000001_create_ponto_competencias_table.php` · `Modules/Ponto/Entities/Competencia.php` · `Modules/Ponto/Services/FechamentoService.php` · `Modules/Ponto/Http/Controllers/FechamentoController.php` · `resources/js/Pages/Ponto/Fechamento/Index.tsx` · `Modules/Ponto/Tests/Feature/FechamentoContratoTest.php` — thread 04 do playbook, 2026-09-25. Até 2026-09-24 estava `_pendente_`: não existe tabela, entity, service, controller nem rota de fechamento. Medido no main em 2026-09-14: zero migration com fechamento, competenc ou consolid, e os 7 arquivos do módulo que citam "competência" usam a palavra como **período** (banco de horas, relatórios), não como entidade.

- **Por que esta US existe agora:** o handoff 19 do Cowork ([#7272](https://github.com/wagnerra23/oimpresso.com/pull/7272)) trouxe `ponto-fechamento.jsx` com **três decisões [W] datadas de 2026-09-14** escritas dentro do próprio design. As decisões são reais e são dele; a tela e o domínio que elas restringem **não existem**. Registrá-las aqui é o que impede que a próxima sessão as reinvente ao contrário — ou pior, que construa a tela sem elas.
- **Estas são RESTRIÇÕES, não especificação.** Elas dizem o que o fechamento **não** faz. Nenhuma delas diz o que ele **faz** com o dado, e inventar isso seria pior que deixar em branco.

**Restrições ratificadas por [W] (2026-09-14) — não inferidas:**

| id | Restrição | Consequência de desenho |
|---|---|---|
| **D1** | **"Reabrir" NÃO existe na v1** — reabrir competência tem consequência | sem ação de reabertura na UI nem na rota; correção pós-fechamento precisa de outro caminho, e qual é ele é decisão aberta |
| **D2** | Consolidar registra **nome + data**, **sem assinatura digital** | não prometer validade jurídica de assinatura; o registro é de autoria administrativa |
| **D4** | O fechamento **não** gera arquivo fiscal — a geração vive em **Relatórios** | nenhum export AFD/AEJ nesta tela; ela consolida, não emite |

- **Respondido por [W] na [ADR 0413](../../decisions/0413-ponto-fechamento-competencia-conformidade-relatorios-legais.md) (2026-09-24)** — o resto desta linha fica como registro do que estava aberto em 2026-09-14. **O que faltava, e só [W] respondia:** o que "fechar" faz com as marcações da competência (bloqueia edição? marca estado? gera snapshot de apuração?); se fechar é por colaborador ou por empregador; qual permissão; e o que acontece com intercorrência que chega depois de fechado. Sem isso não há US implementável — há restrição registrada.
- **Fonte:** `prototipo-ui/cowork/Wagner/ponto-fechamento.jsx` (âncora de design da tela quando ela nascer) + `ponto-mobile.jsx`, que carrega a 4ª decisão do mesmo ciclo (**D3** — recusar grava anulação `ORIGEM_ANULACAO` e não altera a marcação). **D3 já está implementada** no backend (`Marcacao::ORIGEM_ANULACAO` + `anular()` + `AnularMarcacaoRequest`, e os serviços de apuração excluem os registros de anulação — 14 arquivos), então ela documenta comportamento correto existente, não trabalho pendente.

**Testado em:** `Modules/Ponto/Tests/Feature/FechamentoContratoTest.php` · `Modules/Ponto/Tests/Feature/CompetenciaAppendOnlyTest.php`

**DoD:** `UC-PTF-01..07` verdes na lane `ponto-pest` (casos em `resources/js/Pages/Ponto/Fechamento/Index.casos.md`, derivados da ADR 0413).

**Acceptance:**
- [x] [W] responder "O que falta" acima — respondido na ADR 0413 (2026-09-24)
- [x] tela nascer pelo fluxo MWART (`criar-tela.mjs`), com `related_prototype` apontando pra `ponto-fechamento.jsx` (`Fechamento/Index.charter.md:5`)
- [x] D1, D2 e D4 entrarem como **Non-Goals do charter** (viram Pest GUARD) — `Fechamento/Index.charter.md` Non-Goals, GUARD `UC-PTF-06`
- [x] append-only preservado: fechar competência **não** altera marcação (a mesma lei que D3 já respeita — Portaria MTP 671/2021) — `CompetenciaAppendOnlyTest`

### US-PONTO-016 · Painel de Conformidade CLT da competência (somente leitura)

> owner: — · priority: p2 · estimate: — · type: story

**Implementado em:** _parcial_ · `Modules/Ponto/Services/ConformidadeService.php` · `Modules/Ponto/Http/Controllers/ConformidadeController.php` · `resources/js/Pages/Ponto/Conformidade.tsx` · `Modules/Ponto/Tests/Feature/ConformidadeContratoTest.php` · verificado@3fd59618c0 (2026-12-22) — tela no ar em `/ponto/conformidade` (`routes.php:122`, trio charter + casos ao lado do `.tsx`, `RUNBOOK-conformidade.md`). Falta so a base legal do "colaborador sem PIS" ([W]). Ate 2026-12-22 esta linha dizia "falta a tela", o que era verdade em 2026-09-25
**Testado em:** `Modules/Ponto/Tests/Feature/ConformidadeContratoTest.php`

**Como** RH (Wagner no risco, Eliana na correção),
**quero** ver, por competência, as violações que a apuração já detectou, cada uma com o artigo, o apurado, o limite e o colaborador,
**para que** a correção aconteça antes de fechar o mês e antes de gerar AFD/AEJ.

**Decisão:** [ADR 0413](../../decisions/0413-ponto-fechamento-competencia-conformidade-relatorios-legais.md) D0 — rota `/ponto/conformidade`, **somente leitura**, independente do fechamento. Fonte de design: `prototipo-ui/cowork/Wagner/ponto-fechamento.jsx` (`Conformidade`) + o `Conformidade.charter.md`/`.casos.md` do protótipo.

**Aceite:**
- [x] As 6 verificações do protótipo: jornada sem fechamento (CLT Art. 74 §2º) · interjornada (Art. 66) · intrajornada (Art. 71) · HE acima do limite diário (Art. 59) · NSR fora de sequência (Portaria MTP 671/2021 Anexo I) · colaborador ativo sem PIS
- [x] Não reimplementa apuração: lê o que o `ApuracaoService` gravou em `ponto_apuracao_dia` (`*_violacao_minutos`, `divergencias[].chave`)
- [x] Limites vêm de `config('pontowr2.clt.*')`, os mesmos que a apuração usa
- [x] NSR sai como **não medido** (a apuração não expõe a sequência por colaborador; a thread proíbe query nova para suprir)
- [x] `business_id` explícito em toda query + teste cross-tenant 98 × 99
- [x] Tela `/ponto/conformidade` (PR 2): KPI por verificação + tabela caso a caso + atalho para o Espelho (`Conformidade.tsx`, UC-CONF)
- [ ] Colaborador sem PIS: [W] confirmar a base legal a citar (o protótipo diz só "bloqueia AFD e eSocial S-2230"; sem artigo, hoje entra como conferência)

### US-PONTO-017 · Presença do dia lida por outro módulo (somente leitura)

> owner: — · priority: p1 · estimate: — · status: done · type: story

**Implementado em:** `Modules/Ponto/Services/PresencaDoDiaService.php` · `Modules/Ponto/Tests/Feature/PresencaDoDiaContratoTest.php`
**Testado em:** `Modules/Ponto/Tests/Feature/PresencaDoDiaContratoTest.php`

**Como** apontamento da Produção (Modules/Producao, thread 04 + E04 do playbook PCP),
**quero** ler a entrada, a saída e a presença do dia de um usuário,
**para que** a saída do ponto feche o cronômetro de pessoa e as horas de pessoa não passem da presença.

**Decisão:** D-PONTO, confirmada por [W] em 2026-10-15: o ponto é a fonte legal e nunca é alterado pelo apontamento; a saída no ponto fecha o cronômetro de pessoa e, sem saída, ele fecha no fim do turno.

**Aceite:**
- [x] Só leitura: nada é gravado em `ponto_marcacoes` nem no cadastro (Portaria MTP 671/2021)
- [x] `business_id` explícito em toda consulta, sem depender da sessão; teste cross-tenant 98 × 99
- [x] Marcação anulada e a própria linha de anulação não contam
- [x] Mesma escolha de batidas do `ApuracaoService::carregarMarcacoes` (1ª entrada, última saída, 1º par de almoço)

### US-PONTO-018 · Férias CLT: período aquisitivo, concessivo, dias de direito e alerta de férias vencidas

> owner: — · priority: p0 · estimate: 10h · status: done · type: story

**Implementado em:** `Modules/Ponto/Services/FeriasService.php` · `Modules/Essentials/Database/Migrations/2026_10_26_000001_add_ferias_clt_to_essentials_leave_types.php` · `Modules/Ponto/Tests/Feature/FeriasCltContratoTest.php` · `Modules/Ponto/Services/ConformidadeService.php` · `Modules/Ponto/Tests/Feature/ConformidadeContratoTest.php` · `resources/js/Pages/Essentials/Tipos.tsx` · `Modules/Essentials/Tests/Feature/HrmTiposIndexTest.php` · verificado@3fd59618c0 (2026-12-22) — PR 1/3 domínio, PR 2/3 a marcação "conta como férias" na tela de Tipos do HRM (UC-TIPOS-09/10) e PR 3/3 o alerta na Conformidade (UC-CONF-10). Até 2026-12-22 esta linha dizia que o PR 2 faltava
**Testado em:** `Modules/Ponto/Tests/Feature/FeriasCltContratoTest.php`

**Como** RH (Eliana na correção, Wagner no risco),
**quero** ver, por colaborador, os períodos de férias com dias de direito, gozados, saldo e quando vencem,
**para que** nenhuma férias passe do período concessivo e vire pagamento em dobro (CLT art. 137).

**Aceite:**
- [x] Aquisitivo de 12 meses a partir da admissão; concessivo dos 12 meses seguintes (CLT arts. 130 e 134)
- [x] Dias de direito pela tabela do art. 130, com as faltas injustificadas lidas da apuração (dia previsto sem batida e com falta cheia; licença e intercorrência aprovadas já zeram a falta)
- [x] Dias gozados = licenças aprovadas do HRM de tipo com `ferias_clt = true`, abatidas do período mais antigo já completo
- [x] Situação por período: em aquisição, a gozar (com dias para vencer), vencido, quitado
- [x] Alerta por empregador: vencidos e os que vencem dentro da antecedência
- [x] `business_id` explícito em toda consulta; teste cross-tenant 98 × 99
- [x] Marcar o tipo de licença como férias na tela de Tipos do HRM (PR 2 — `Tipos.tsx`, UC-TIPOS-09/10)
- [x] Alerta visível na tela de Conformidade: 7ª verificação "Férias vencidas" (UC-CONF-10)
- Fora, por ser valor: 1/3 constitucional e abono pecuniário em dinheiro — vão com a folha. Fora por falta de dado: perda do direito do art. 133 (afastamento)

### US-PONTO-019 · Exportação do ponto para folha e contabilidade: Horas Extras, Banco de Horas e Atrasos/Faltas por competência

> owner: — · priority: p1 · estimate: 6h · status: done · type: story

**Implementado em:** `Modules/Ponto/Services/ExportacaoFolhaService.php` · `Modules/Ponto/Http/Controllers/RelatorioController.php` · `Modules/Ponto/Tests/Feature/RelatorioFolhaContratoTest.php`
**Testado em:** `Modules/Ponto/Tests/Feature/RelatorioFolhaContratoTest.php`

**Como** RH que manda o mês para a contabilidade,
**quero** baixar, por competência, as horas extras, os atrasos e faltas e o banco de horas de cada colaborador,
**para que** a folha seja lançada a partir da apuração, sem redigitar o espelho de cada um.

**Aceite:**
- [x] Os cards Horas Extras, Banco de Horas e Atrasos e Faltas do catálogo ficam disponíveis e geram CSV (`;`, UTF-8 com BOM, horas em `hh:mm`), um colaborador por linha (UC-RELIDX-13..15)
- [x] Lê o que a apuração gravou em `ponto_apuracao_dia`; não reapura e não calcula valor em dinheiro
- [x] Falta conta como dia só quando é cheia e sem trabalho, a mesma regra das férias (US-PONTO-018)
- [x] Só o empregador da sessão (UC-RELIDX-16, Tier 0)
- [ ] Leiautes próprios de Domínio, Alterdata e Questor — fora; é a lacuna P2 "Exportação para Domínio, Alterdata e Questor" da frente Plataforma

### US-PONTO-020 · Ciência do espelho mensal pelo colaborador

> owner: — · priority: p1 · estimate: 6h · status: done · type: story

**Implementado em:** `Modules/Ponto/Services/EspelhoCienciaService.php` · `Modules/Ponto/Entities/EspelhoCiencia.php` · `Modules/Ponto/Database/Migrations/2026_10_26_000001_create_ponto_espelho_ciencias_table.php` · `Modules/Ponto/Http/Controllers/Api/MobileMarcacaoController.php` · `Modules/Ponto/Http/Controllers/EspelhoController.php` · `Modules/Ponto/Tests/Feature/EspelhoCienciaContratoTest.php` · `resources/js/Pages/Ponto/Mobile/_components/CienciaEspelho.tsx` — domínio, API do app, aviso "Dou ciência" no "Meu espelho" (UC-REPP-23) e ciência visível ao RH no Espelho (UC-ESPSH-06)
**Testado em:** `Modules/Ponto/Tests/Feature/EspelhoCienciaContratoTest.php`

**Como** colaborador,
**quero** declarar que vi e concordo com o meu espelho do mês,
**para que** a empresa tenha registro da minha ciência sem papel assinado.

**Decisão de desenho:** só para competência **fechada** (ADR 0413): é o único espelho que não muda depois. Grava o SHA-256 do espelho que o colaborador viu; se uma anulação posterior o mudar, a ciência continua e passa a "não confere". Não é assinatura ICP, não grava IP (US-PONTO-001) nem biometria (ADR 0383).

**Aceite:**
- [x] `POST /ponto/api/espelho/ciencia` (e `/ponto/mobile/espelho/ciencia` na tela web): 201 com mês fechado, 422 com mês aberto, 409 se já deu ciência (UC-REPP-17..19)
- [x] `GET /ponto/api/espelho` traz `competencia_fechada` e `ciencia { ciente_em, confere }` (UC-REPP-18, UC-REPP-22)
- [x] Append-only: model e trigger MySQL recusam UPDATE/DELETE (UC-REPP-20)
- [x] Fechamento de outro empregador não libera (UC-REPP-21, Tier 0)
- [x] Aviso "Dou ciência" do último mês fechado no "Meu espelho" (UC-REPP-23)
- [x] Ciência visível ao RH no Espelho do colaborador (UC-ESPSH-06)

### US-PONTO-021 · Turnos da escala editáveis na própria tela

> owner: — · priority: p1 · estimate: 4h · status: done · type: story

**Implementado em:** `Modules/Ponto/Http/Controllers/EscalaController.php` · `resources/js/Pages/Ponto/Escalas/_components/TurnosEditor.tsx` · `Modules/Ponto/Tests/Feature/EscalaTurnosContratoTest.php` — troca o conjunto de turnos da escala; editor na edição (UC-ESCF-04..06)
**Testado em:** `Modules/Ponto/Tests/Feature/EscalaTurnosContratoTest.php`

**Como** gestor de RH,
**quero** cadastrar e mudar os turnos de cada dia da semana na tela da escala,
**para que** a jornada esperada da apuração seja a que a empresa pratica, sem depender de suporte.

**Decisão de desenho:** D-ESC-TURNOS (ata 2026-09-14), escopo liberado pelo [W] em 2026-12-15 (*"Ponto pode editar sim e turno"*). Um turno por dia da semana (a tabela não tem outra chave de dia); salvar troca o conjunto inteiro; almoço opcional e em par, dentro do expediente no turno diurno; turno que vira a noite é aceito. Intervalos da CLT (Art. 66 e 71) seguem conferidos na apuração, não aqui.

**Aceite:**
- [x] Salvar troca o conjunto e a edição mostra os horários salvos; lista vazia apaga todos (UC-ESCF-04)
- [x] Turno inválido (dia repetido, saída igual à entrada, almoço sem par, almoço fora do expediente, dia fora da semana) não grava nada (UC-ESCF-05)
- [x] Escala de outra empresa dá 404 e os turnos dela não mudam (UC-ESCF-06, Tier 0)

### US-PONTO-022 · Parâmetros CLT e de banco de horas ajustáveis por empresa

> owner: — · priority: p1 · estimate: 6h · status: done · type: story

**Implementado em:** `Modules/Ponto/Services/ParametrosDaEmpresa.php` · `Modules/Ponto/Entities/Configuracao.php` · `Modules/Ponto/Database/Migrations/2026_12_15_000001_create_ponto_configuracoes_table.php` · `Modules/Ponto/Http/Controllers/ConfiguracaoController.php` · `resources/js/Pages/Ponto/Configuracoes/_components/EditarParametros.tsx` — valor da empresa, senão o padrão do sistema; apuração, conformidade, banco de horas e painel leem por empresa; diálogo Editar nos blocos CLT e Banco de Horas (UC-CFGIDX-04..07)
**Testado em:** `Modules/Ponto/Tests/Feature/ConfiguracaoPorEmpresaContratoTest.php`

**Como** gestor de RH,
**quero** ajustar para a minha empresa as tolerâncias, intervalos, adicionais e regras do banco de horas,
**para que** a apuração siga o acordo e a política da empresa, sem pedir mudança de arquivo ao suporte.

**Decisão de desenho:** D-CFG-POR-BUSINESS, [W] 2026-12-15 (*"Ponto pode editar sim e turno"*). Só os blocos CLT e Banco de Horas; REPs, AFD, eSocial e IA seguem do sistema. Cada valor tem faixa legal (Art. 58 §1º, 66, 71, 73). Empresa sem ajuste lê o padrão do config com o mesmo valor-reserva que o código já usava. Gravar o valor do padrão apaga o ajuste. O ajuste vale para as próximas apurações; dias já apurados mudam só se forem reapurados.

**Aceite:**
- [x] Empresa sem ajuste segue o padrão, chave por chave, na apuração e na tela (UC-CFGIDX-04)
- [x] O ajuste vale só para a empresa que gravou; gravar o padrão apaga o ajuste (UC-CFGIDX-05, Tier 0)
- [x] Valor fora da faixa legal não grava nada (UC-CFGIDX-06)
- [x] Sem `ponto.configuracoes.manage`, salvar dá 403 e nada grava (UC-CFGIDX-07)

### US-PONTO-023 · A conta do dia certa: falta, noite, folga, tolerância, 12x36, banco de horas e mês fechado

> owner: wagner · status: review · type: story · origin: levantamento de gestão de 2026-12-24

**Regra legal:** CLT arts. 58 §1º, 59, 59-A, 66, 67, 71 e 73; Súmulas 146 e 366 do TST.
**O que não muda sozinho:** dia já calculado, folha e mês fechado ficam como estão. `ponto:apurar-dias --comparar` mostra
a diferença sem gravar. O cálculo automático (`apuracao.automatica`) nasce desligado por empresa.

**Aceite** (`Modules/Ponto/Tests/Feature/ApuracaoJornadaContratoTest.php`):

- `UC-APUR-01` dia de trabalho sem batida é falta, com a carga do dia
- `UC-APUR-02` não é falta antes da admissão, depois do desligamento, em folga nem no turno que ainda não acabou
- `UC-APUR-03` turno que passa da meia-noite conta inteiro no dia em que começou
- `UC-APUR-04` entrada pouco antes da meia-noite é do turno que começa 00:00
- `UC-APUR-05` quem esqueceu a saída não leva as batidas do dia seguinte
- `UC-APUR-06` dois intervalos no dia descontam os dois, e o noturno não conta o intervalo da noite
- `UC-APUR-07` intervalo mínimo é de 1 h acima de 6 h e de 15 min entre 4 h e 6 h; dois curtos não somam um
- `UC-APUR-08` sábado de meio período tem a carga do turno dele
- `UC-APUR-09` trabalho no sábado de folga é extra, e no domingo de descanso é em dobro
- `UC-APUR-10` até 5 min por marcação e 10 no dia não descontam nem viram extra
- `UC-APUR-11` passou da tolerância, conta o tempo todo (Súmula 366)
- `UC-APUR-12` escala flexível olha só a carga do dia, sem atraso
- `UC-APUR-13` 12x36 alterna trabalho e folga a partir do primeiro dia, e o feriado já está compensado
- `UC-APUR-14` atestado abona o que faltou, sem virar hora extra; consulta abona só o horário dela
- `UC-APUR-15` marcação esquecida e aprovada completa o dia sem contar o mesmo minuto duas vezes
- `UC-APUR-16` férias aprovadas não deixam o dia pendente de decisão, e aprovar depois refaz a conta
- `UC-APUR-17` feriado cadastrado depois refaz a conta do dia, só na empresa dele
- `UC-APUR-18` mês fechado não muda: nova batida fica gravada, a conta não, e aprovar pedido é recusado
- `UC-APUR-19` refazer o dia depois de anular as batidas não guarda horário velho
- `UC-APUR-20` desligada, a batida não calcula nada; ligada, calcula na hora e a madrugada marca a falta
- `UC-APUR-21` comparar mostra o que mudaria e não grava
- `UC-APUR-22` hora extra e débito entram no saldo uma vez só, e a correção lança a diferença
- `UC-APUR-23` feriado trabalhado é pago em dobro, ou vira folga quando a empresa escolhe
- `UC-APUR-24` dois toques seguidos no celular são uma marcação só; outro tipo ou outra hora entra
- `UC-APUR-25` a presença lida pelos outros módulos conta o mesmo dia que a apuração
- `UC-APUR-26` batida de outra empresa não entra na conta
- `UC-APUR-27` o relógio que só traz a hora ganha o tipo certo no turno da noite e no quinto toque
- `UC-APUR-28` a planilha da folha traz a hora noturna reduzida e o que o banco de horas já levou

### US-PONTO-024 · Ponto batido sem internet sobe depois e vai para o gestor

> owner: wagner · status: review · type: story · origin: levantamento de gestão de 2026-12-24

Parâmetro `marcacao.aceita_offline`, desligado. A batida leva a hora do aparelho, `dispositivo_id` começando em `mobile:off:`,
prazo de 72 horas, e entra na fila de conferência. Aceite: `UC-REPP-25`.

### US-PONTO-025 · Regra de ponto por loja

> owner: wagner · status: review · type: story · origin: levantamento de gestão de 2026-12-24

Ajuste gravado em `ponto_configuracoes` com a chave seguida de `@` e o número da loja. A apuração usa a loja da pessoa
(`users.location_id`); o que a loja não mudou segue a empresa. Aceite: `UC-APUR-29`.

### US-PONTO-026 · Conta nova do dia, prazo do banco de horas e aprovação por outra pessoa

> owner: wagner · status: review · type: story · origin: avaliação de gestão de 2026-12-24

Três escolhas por empresa em `ponto_configuracoes`, desligadas. `apuracao.conta_nova`: atraso na volta do almoço, atraso
compensado no mesmo dia, folga do banco debitada uma vez e adicional noturno na prorrogação (CLT art. 73, § 5º; fora na
12x36, art. 59-A). Desligada, vale `ApuracaoAnterior`, a conta de antes. `banco_horas.vence_no_prazo`: o comando diário
`ponto:vencer-banco-horas` tira o crédito vencido do saldo e o resumo do contador o mostra como hora a pagar.
`aprovacao.por_outra_pessoa`: ninguém decide o próprio ajuste. Dia já fechado não é recalculado.
Aceite: `UC-APUR-30` a `UC-APUR-39`.

## Tabelas canon

| Tabela | Append-only? | business_id scope | Imutabilidade |
|---|---|---|---|
| `ponto_marcacoes` | sim | sim | trigger MySQL + Eloquent override |
| `ponto_banco_horas_movimentos` | sim | sim | Eloquent `updating` recusa `save()` (US-PONTO-011; trigger DB pendente) |
| `ponto_intercorrencias` | nao (workflow PENDENTE→APROVADA) | sim | SoftDeletes |
| `ponto_banco_horas_saldo` | nao (saldo atualiza) | sim | atualizado via observer/transaction |
| `ponto_apuracao_dia` | regravavel (recalculavel) | sim | unique(business_id, colab, dia) |
| `ponto_colaborador_config` | nao | sim | bridge employees + escala atual |
| `ponto_escalas` / `ponto_escalas_turnos` | nao | sim | historico via versao |
| `ponto_reps` | nao | sim | unique serial+business |
| `ponto_importacoes` | nao | sim | uploaded_at + checksum |

## Skills relacionadas

`preflight-modulo` (Tier A) · `multi-tenant-patterns` (Tier A) · `commit-discipline` (Tier A) · `criar-modulo` (Tier B) · `module-completeness-audit` (Tier B)

## ADRs relacionados

- [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) — Multi-tenant isolation Tier 0 IRREVOGAVEL
- [ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md) — Teste automatizado roda no tenant fictício 98, nunca biz=4 (supersede a 0101, que fixava biz=1)
- [ADR 0061](../../decisions/0061-conhecimento-canonico-git-mcp-zero-automem.md) — Zero auto-mem privada
- [ADR 0121](../../decisions/0121-oimpresso-modular-especializado-por-vertical.md) — Modular especializado por vertical

## Referencias legais

- **CLT** Art. 58 §1o (tolerancia 10min), Art. 59 (HE + banco horas §5o validade 6m), Art. 66 (interjornada 11h), Art. 71 §1o (intrajornada 1h se >6h), Art. 74 §2o (registro obrigatorio >20 empregados)
- **Portaria MTP 671/2021** Anexo I (integridade hash, comprovante QR Code, fiscalizacao online) + **Anexo VI (AEJ — Arquivo Eletronico de Jornada)** — substitui AFDT + ACJEF pos-2021
- **Portaria MTE 1.510/2009** (AFD legacy — REP-A homologado INMETRO — ainda valido transitivamente)
- **⚠️ AFDT está deprecated regulatoriamente** (Portaria 671/2021 substituiu por AEJ). US-PONTO-006 atualizada 2026-05-25 — AFDT removido, AFD legacy mantido pra REP-A, AEJ canon vira US-PONTO-009 nova.
- **LGPD** Art. 7o II (cumprimento obrigacao legal — base legal pra tratamento de dado de jornada)
- **CF/88** Art. 7o XVI (adicional 50% HE)
