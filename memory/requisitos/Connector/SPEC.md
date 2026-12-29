---
id: requisitos-connector-spec
module: Connector
version: "1.2"
last_updated: "2026-12-28"
status: ativo
owner: wagner
na_justified:
  D7.a: "PII em payloads REST passa via Passport auth — PiiRedactor aplicado em logs HTTP errors do TrustedDevicesMiddleware."
related_adrs: [0153-module-grade-rubrica-v1, 0154-module-grade-v2-na-justificado]
---

# SPEC — Modules/Connector

> **Módulo:** Connector (REST API externa)
> **Status:** ✅ ATIVO em produção — contrato externo congelado pra clientes Delphi
> **Owner técnico:** [F] (Felipe) + [W] (Wagner)
> **Última atualização:** 2026-12-28, conferida contra `origin/main` `e0869ab4f5`
> **Pareado com:** [BRIEFING.md](BRIEFING.md) · [CHARTER-rest-api-external.md](CHARTER-rest-api-external.md)

## Propósito

REST API externa do oimpresso, sob o prefixo `/connector/api/*`. A pilha de middleware está na variável `$pilha` de `Modules/Connector/Routes/api.php` e vale para todas as rotas. Consumidores:

- **Delphi WR Comercial**: desktop dos clientes em migração do OfficeImpresso para o oimpresso
- **Integrações por token**: sistema de fora que lê cadastros e lança vendas da empresa do token
- **Destinos de webhook**: sistema de fora que a empresa escolhe avisar (US-CONN-021)

O app das lojas não usa esta API: tem rotas próprias ([contrato](../AppMobile/API-CONTRATO-v1.md)). O módulo tem ainda três telas: o painel da plataforma (`/connector/client`), os avisos da empresa (`/connector/avisos`) e a documentação da API (`/connector/documentacao`).

## Regras Tier 0

- ⛔ **Não modificar contratos de payload/response** sem ADR (Delphi parsa string literal `S;msg`)
- ⛔ **Não remover o middleware `log.delphi`** de nenhuma rota. Ele grava as chamadas autenticadas; a recusada por token para no `auth:api`, que o Laravel executa antes, e não é gravada
- ⛔ **business_id global scope** em toda query Eloquent ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md))
- ⛔ **Token Passport NUNCA real em testes** — mocks/fakes
- ⛔ **Não rodar `route:cache` sem FQCN `::class`** — rotas em strings legacy quebram ([rule routes.md](../../../.claude/rules/routes.md))

## User Stories

### US-CONN-001 — Auth Passport `auth:api` bloqueia anônimo
**Como** consumidor REST externo
**Quero** receber `401 Unauthenticated` sem Bearer token
**Para** garantir fail-secure em todos os endpoints `/connector/api/*`
**Status:** ✅ implementado (`AuthApiTest`)
**Implementado em:** `Modules/Connector/Routes/api.php` · `Modules/Connector/Tests/Feature/AuthApiTest.php` · verificado@8af585a (2026-07-02) — middleware auth:api em todos os grupos de rotas connector/api

### US-CONN-002 — Sync Delphi via `/processa-dados-cliente`
**Como** cliente Delphi WR Comercial
**Quero** enviar JSON array com NOME_TABELA=EMPRESA + LICENCIAMENTO
**Para** sincronizar cadastro + heartbeat do equipamento
**Contrato:** request JSON array; response STRING `S;msg` ou `N;motivo`
**Empresa nova:** `DT_CADASTRO` chega em dia/mês/ano. Máquina nova nasce bloqueada, menos a que a mesma empresa (HD e razão social) já usava antes de ter cadastro (decisão [W] 2026-12-28). Cadastro que falha responde `S;`. Teste: `DelphiCadastroNovoTest`
**Status:** ✅ ativo (G1 legacy ADR 0021)
**Implementado em:** `Modules/Connector/Http/Controllers/Api/LicencaComputadorController.php` · `Modules/Connector/Http/Controllers/Api/BusinessController.php` · verificado@8af585a (2026-07-02) — rota connector.delphi.processa-dados-cliente em Routes/api.php; doProcessaDadosCliente delega saveBusiness ao BusinessController e chama saveEquipamento local ($this->)

### US-CONN-003 — Registrar WR Comercial via `/oimpresso/registrar`
**Como** cliente WR Comercial novo
**Quero** registrar via JSON flat (cnpj, serial_hd, hostname, versao_exe)
**Para** receber autorização licença + dias_restantes + data_expiracao
**Contrato:** request JSON flat; response JSON `{autorizado: 'S'|'N', licenca_id, dias_restantes, data_expiracao}`
**Status:** ✅ ativo (G2 ADR 0021)
**Implementado em:** `Modules/Connector/Http/Controllers/Api/OImpressoRegistroController.php` · verificado@8af585a (2026-07-02) — rota connector.delphi.oimpresso.registrar em Routes/api.php

### US-CONN-004 — Check-update via `/check-update`
**Como** cliente Delphi
**Quero** enviar `CNPJ;VersaoAtual` em text/plain
**Para** receber `VersaoNova;VersaoMinObrigatoria` ou `N;VersaoMinObrigatoria`
**Status:** ✅ ativo (campos `business.versao_disponivel` + `versao_obrigatoria`)
**Implementado em:** `Modules/Connector/Http/Controllers/Api/CheckUpdateController.php` · verificado@8af585a (2026-07-02) — rota connector.delphi.check-update em Routes/api.php

### US-CONN-005 — REST CRUD `/contactapi`
**Como** app externo
**Quero** index/show/store/update de Contacts (clientes/fornecedores)
**Contrato:** JSON padrão Laravel API Resource; paginação default UltimatePOS
**Status:** ✅ ativo
**Implementado em:** `Modules/Connector/Http/Controllers/Api/ContactController.php` · verificado@8af585a (2026-07-02) — resource contactapi (index/show/store/update) + contactapi-payment em Routes/api.php

### US-CONN-006 — REST CRUD `/product`
**Como** app externo
**Quero** index/show de produtos + variations + selling-price-group
**Status:** ✅ ativo
**Implementado em:** `Modules/Connector/Http/Controllers/Api/ProductController.php` · verificado@8af585a (2026-07-02) — resource product + selling-price-group + variation/{id?} em Routes/api.php

### US-CONN-007 — REST CRUD `/sell` (vendas)
**Como** app externo
**Quero** index/store/show/update/destroy de vendas + sell-return + shipping-status
**Status:** ✅ ativo
**Implementado em:** `Modules/Connector/Http/Controllers/Api/SellController.php` · verificado@8af585a (2026-07-02) — resource sell + sell-return + list-sell-return + update-shipping-status em Routes/api.php

### US-CONN-008 — REST `/business-location` (filiais)
**Como** app externo
**Quero** index/show de business_locations da minha empresa
**Multi-tenant:** scope automático por `business_id` do token Passport
**Status:** ✅ ativo
**Implementado em:** `Modules/Connector/Http/Controllers/Api/BusinessLocationController.php` · verificado@8af585a (2026-07-02) — resource business-location (index/show) em Routes/api.php

### US-CONN-009 — REST `/taxonomy` + `/brand`
**Como** app externo
**Quero** index/show de categorias + marcas pra montar cardápio mobile
**Status:** ✅ ativo
**Implementado em:** `Modules/Connector/Http/Controllers/Api/CategoryController.php` · `Modules/Connector/Http/Controllers/Api/BrandController.php` · verificado@8af585a (2026-07-02) — resources taxonomy + brand em Routes/api.php

### US-CONN-010 — REST `/user`
**Como** app externo (gestor)
**Quero** index/show/loggedin + user-registration de usuários da empresa
**Permissão:** `user-registration` exige `user.create` (403 sem ela) e recusa filial ou contato de outra empresa (422)
**Status:** ✅ ativo
**Implementado em:** `Modules/Connector/Http/Controllers/Api/UserController.php` · verificado@8af585a (2026-07-02) — resource user + user/loggedin + user-registration + update-password + forget-password em Routes/api.php

### US-CONN-011 — Sync `salvar-cliente` + `salvar-equipamento/{business_id}`
**Como** cliente Delphi
**Quero** persistir Business + Licenca_Computador via 2 endpoints separados
**Contrato:** request JSON; no sucesso, o registro gravado em JSON, não `S;msg`. `salvar-equipamento` recusa com 403 e `N;Acesso negado…` quem não é dono da empresa nem o usuário central. Atenção: a falha de `salvar-cliente` responde 500 com texto que começa por `S;Erro ao salvar o cliente`
**Status:** ✅ ativo
**Implementado em:** `Modules/Connector/Http/Controllers/Api/BusinessController.php` · `Modules/Connector/Http/Controllers/Api/LicencaComputadorController.php` · verificado@8af585a (2026-07-02) — rotas connector.delphi.salvar-cliente (saveBusiness) + connector.delphi.salvar-equipamento (saveEquipamento) em Routes/api.php

### US-CONN-012 — CRM API (`crm/follow-ups`, `crm/leads`)
**Como** app externo de vendas
**Quero** sincronizar follow-ups + call-logs do CRM via REST
**Status:** ✅ ativo (sub-grupo `connector/api/crm/*` com a mesma pilha). As rotas de negócio, oferta, contrato, implantação, ajustes e migração do mesmo grupo são da US-CRM-113, do módulo Crm
**Implementado em:** `Modules/Connector/Http/Controllers/Api/Crm/FollowUpController.php` · `Modules/Connector/Http/Controllers/Api/Crm/CallLogsController.php` · verificado@8af585a (2026-07-02) — grupo connector/api/crm (follow-ups, follow-up-resources, leads, call-logs) em Routes/api.php

### US-CONN-013 · Documentar a API Connector em OpenAPI 3.0 sem expor dados reais

> owner: [F] · priority: p0 · estimate: 8h · type: story
> blocked_by: —
> parent_plan: connector-openapi

**Implementado em:** _parcial_ · `Modules/Connector/Services/DocumentacaoDaApi.php` · `Modules/Connector/Http/Controllers/DocumentacaoController.php` · `Modules/Connector/Resources/js/Pages/Api/Documentacao.tsx` · verificado@e0869ab (2026-12-28) — tela e arquivo OpenAPI 3.0.3 no ar; falta a jornada de suporte

**Testado em:** `Modules/Connector/Tests/Feature/DocumentacaoDaApiContratoTest.php` · `Modules/Connector/Tests/Feature/ConnectorOpenApiConfigContratoTest.php` · `tests/js/connector-documentacao.test.tsx`

> 2026-12-28 — a documentação foi entregue por outro caminho, sem o Scribe: `/connector/documentacao`
> mostra as chamadas lidas das rotas registradas, e `/connector/documentacao/openapi.json` baixa o mesmo
> conteúdo ([casos UC-CONN-51 a 53](../../../Modules/Connector/Resources/js/Pages/Api/Documentacao.casos.md)).
> Só o administrador da empresa abre. As chamadas do desktop Delphi ficam de fora de propósito.
> Falta a jornada de suporte de Felipe/Maiara (T-06), e não há registro da decisão de audiência
> pedida na T-04.

> 2026-10-26 — T-01 e T-02 entregues: `config/scribe.php` só documenta `/connector/api/*`, não
> faz response call, não usa Model real e grava em `storage/app/scribe-connector` (fora da web);
> contrato em `Modules/Connector/Tests/Feature/ConnectorOpenApiConfigContratoTest.php`. Faltam
> T-03 (gerar e curar), T-04 (decisão de audiência [W]/[F]), T-05 e T-06.

**Detalhamento:** [features/openapi-connector/](features/openapi-connector/requirements.md) — trio
`requirements.md`/`plan.md`/`tasks.md`, validado por `feature-lint.mjs`.

**Sinal (ADR 0105):** gap P0 do BRIEFING; Felipe/Maiara não conseguem prestar suporte sem
mergulhar no código, e os clientes em migração dependem do Connector. O próprio SPEC já registrava
“clientes pedem” para a documentação OpenAPI.

**DoD:**
- OpenAPI 3.0 cobre o inventário `/connector/api/*` sem incluir `oauth/*` por acidente.
- Geração não realiza response calls, não consulta registros reais e não incorpora token, segredo ou PII.
- Payloads, responses e ordem dos middlewares legados permanecem byte/semanticamente compatíveis.
- Audiência e URL são decididas explicitamente antes de qualquer publicação.
- Felipe/Maiara completam uma jornada de suporte usando a documentação, com evidência de smoke.

### US-CONN-014 · [EPIC] Migrar a tela Conector (API) de Blade para Inertia (MWART)

> owner: [W] · priority: p2 · estimate: 2h · status: superseded · type: epic
> blocked_by: —

**Implementado em:** _pendente_ — superada: a migração foi entregue pelo playbook do Connector (threads 01 a 07, #8336 a #8709, 2026-10-01 a 2026-10-05), não pelas subtasks abaixo. A tela é `Modules/Connector/Resources/js/Pages/Api/Index.tsx`, com [charter](../../../Modules/Connector/Resources/js/Pages/Api/Index.charter.md) e [casos](../../../Modules/Connector/Resources/js/Pages/Api/Index.casos.md) próprios; a Blade saiu no #8696. Registro no [RUNBOOK §12](RUNBOOK-connector-index.md).

> O escopo e as subtasks 015 a 020 ficam como registro do plano de 2026-08.

**Escopo:** a ÚNICA tela viva do módulo — `clients/index.blade.php` (96 linhas), servida por
`ClientController@index` em `/connector/client`. Medido 2026-08-24: das 5 views referenciadas
pelos controllers, só essa existia em disco.

**Fora de escopo:** as 3 vistas novas do protótipo (`docs`, `saude`, `modulo`) — são capacidade
nova, não migração. Entram por US própria se [W] decidir.

**Sinal (ADR 0105):** o sidebar novo ([W] 2026-08) declara `connector` como item do
`SUPERADMIN_MENU` com 3 ghosts, o que pressupõe a tela em Inertia. O
[CHARTER](CHARTER-rest-api-external.md) já previa "futuro UI admin".

**DoD:** as 6 subtasks abaixo fechadas, nesta ordem.

### US-CONN-015 · F2 — Pest baseline do ClientController antes de tocar

> owner: [F] · priority: p2 · estimate: 1h · status: done · type: story
> blocked_by: US-CONN-014

**Implementado em:** `Modules/Connector/Tests/Feature/ClientControllerBaselineTest.php` · verificado@e0869ab (2026-12-28) — roda na lane connector-pest desde 2026-10-01 (#8382)

**Testado em:** `Modules/Connector/Tests/Feature/ClientControllerBaselineTest.php`

**DoD:**
- ≥5 fixtures cobrindo `index` e `store`.
- Cross-tenant: client de outro `business_id` NÃO aparece (o filtro é `LEFT JOIN users` — `oauth_clients` não tem `business_id` próprio).
- Sem `superadmin` → 403.
- `APP_ENV=demo` → tabela some.
- Token Passport nunca real (Regra Tier 0 do módulo).

### US-CONN-016 · F2 — Dual render + feature flag + comando artisan

> owner: [F] · priority: p2 · estimate: 1h · status: superseded · type: story
> blocked_by: US-CONN-015

**Implementado em:** _pendente_ — superada: a flag e o comando `connector:enable-v2` nunca foram construídos; desde 2026-10-01 (#8354) `ClientController::index` responde só Inertia.

**DoD:**
- `ClientController@index` devolve `Inertia::render('Connector/Index')` só com header `X-Inertia` E flag ligada; senão Blade.
- Flag default OFF em `pos_settings`.
- `connector:enable-v2 <biz>` liga/desliga em menos de 30s.

### US-CONN-017 · F2 — Mapa de paridade campo-a-campo

> owner: [F] · priority: p2 · estimate: 30min · status: superseded · type: story
> blocked_by: US-CONN-016

**Implementado em:** _pendente_ — superada: sem fase de convivência entre Blade e Inertia, o mapa de paridade não foi escrito. As duas propostas foram decididas por [W]: o segredo não é exibível e excluir pede confirmação (charter da tela, D2 e D6).

**DoD:**
- `index-parity.md` pelo [template](../_DesignSystem/PARITY-TEMPLATE.md), toda coluna do Blade com linha e severidade.
- Divergências propostas registradas como proposta, NÃO aplicadas: mascarar `secret` e confirmar antes de excluir (RUNBOOK §10.2 e §10.5) são decisão [W].

### US-CONN-018 · F3 — Tela Pages/Connector/Index.tsx

> owner: [F] · priority: p2 · estimate: 2h · status: superseded · type: story
> blocked_by: US-CONN-017

**Implementado em:** _pendente_ — superada: a tela existe em `Modules/Connector/Resources/js/Pages/Api/Index.tsx` (#8354 e #8379), com UCs próprios.

**DoD:**
- PT-01 Lista, 6 slots canônicos; ≤300 LOC; audit ≥70.
- Persistent layout AppShellV2; tokens semânticos (zero cor crua).
- Criação por modal/drawer — a rota `create` não é usada hoje (RUNBOOK §10.4).
- Estados `default`/`empty`/`demo`/`loading` conforme RUNBOOK §5.

### US-CONN-019 · F4 — QA hardening + smoke real

> owner: [W] · priority: p2 · estimate: 1h · status: superseded · type: story
> blocked_by: US-CONN-018

**Implementado em:** _pendente_ — superada: [W] aprovou a tela em produção a 1280px em 2026-10-05, depois do ajuste do #8677. O audit pontuado deste DoD não foi registrado.

**DoD:**
- Audit ≥80, CRITICAL=0, WARN=0.
- Cada item de severidade `alta` da paridade com teste de comportamento citando o UC.
- Smoke real com status HTTP colado (R1) — narração não conta.

### US-CONN-020 · F5 — Cutover e sunset do Blade

> owner: [W] · priority: p3 · estimate: 30min · status: superseded · type: story
> blocked_by: US-CONN-019

**Implementado em:** _pendente_ — superada: a Blade saiu em 2026-10-05 (#8696). A espera de 30 dias supunha uma Blade de reserva atrás de flag, que nunca existiu.

**DoD:**
- Flag ON — sem janela de aviso (admin de plataforma, sem cliente externo; MWART F0).
- 30 dias sem incidente antes de remover `clients/index.blade.php` e o dual render.

### US-CONN-021 · Webhooks de saída assinados por empresa (venda, pedido, cliente, estoque)

> owner: — · priority: p1 · estimate: 12h · type: story
> blocked_by: —

**Implementado em:** _parcial_ · `Modules/Connector/Services/WebhookSaida/DisparadorWebhookSaida.php` · `Modules/Connector/Jobs/EnviarWebhookSaidaJob.php` · `Modules/Connector/Listeners/VendaFinalizadaParaWebhookSaida.php` · `Modules/Connector/Http/Controllers/WebhookDestinoController.php` · `Modules/Connector/Services/WebhookSaida/PainelWebhooks.php` · `Modules/Connector/Resources/js/Pages/Api/_components/WebhooksAba.tsx` · `Modules/Connector/Tests/Feature/ConnectorWebhookSaidaContratoTest.php` — 2026-10-26: núcleo + evento `venda.finalizada`; 2026-12-23: cadastro do destino no painel (UC-CONN-30 a 35); 2026-12-25: aba Webhooks na tela, com a escolha do que cada destino recebe (UC-CONN-36 a 38); 2026-12-25 e 28: avisos da própria empresa, reenvio (UC-CONN-46, 47 e 50) e eventos de mensalidade, atendimento, nota fiscal e auditoria; faltam os eventos de cliente, venda cancelada e estoque, e os avisos no arquivo OpenAPI

**Testado em:** `Modules/Connector/Tests/Feature/ConnectorWebhookSaidaContratoTest.php` · `Modules/Connector/Tests/Feature/AvisosDaEmpresaContratoTest.php` · `Modules/Connector/Tests/Feature/ApiClientsPanelTest.php` · `tests/js/connector-webhooks.test.tsx`

**DoD:** venda finalizada da empresa avisa só os destinos dela, uma vez por venda, com payload sem dado pessoal; a entrega sai assinada (HMAC-SHA256 conferível pelo destino); recusa do destino não vira entregue e, esgotadas as tentativas, fica falhou; job com empresa errada não envia; segredo cifrado no banco; "uma vez por venda" garantido por índice único; destino só https em endereço público, conferido de novo a cada envio, sem seguir redirecionamento.

Origem: levantamento de lacunas 2026-10-25 (P1 Plataforma — API pública e webhooks de saída).
- A empresa cadastra URL de destino + eventos (venda finalizada, venda cancelada, cliente criado/alterado, estoque alterado).
- Cada entrega é um job com `business_id` no construtor; payload assinado com HMAC-SHA256 por segredo da empresa (cabeçalho `X-Oimpresso-Signature`), id de entrega idempotente, até 5 tentativas com backoff.
- Log de entrega por empresa (status, código HTTP, duração), sem PII em claro no log.
- Nenhuma entrega cruza empresa: teste 98 × 99.
- Payload documentado no OpenAPI da US-CONN-013.

> A lista dos eventos que esta versão emite é `DisparadorWebhookSaida::EVENTOS`. A venda criada por
> `POST /connector/api/sell` não dispara `venda.finalizada`; a venda da web e a do app disparam. Se a
> venda pela API deve avisar, e também emitir NFC-e, é decisão de [W] em aberto.

## Rotas sem US própria

Estão no ar e não têm US nesta SPEC. A lista completa está em `Modules/Connector/Routes/api.php`.

- **Consultas:** unidade, imposto, mesa, tipo de serviço, conta e forma de pagamento, dados da empresa, resultado, estoque, notificações, `active-subscription`, `packages`, `get-location`, `new_product`, `new_sell` e `new_contactapi`.
- **Operação:** despesa e caixa.
- **De outros módulos:** contratos e faturas da mensalidade (US-RB-079), entradas na loja (UC-VLOJ-571) e a venda do Crm (US-CRM-113).
- **Presença:** `get-attendance`, `clock-in` e `clock-out` respondem 410 e apontam para o Ponto; `holidays` segue ativa.
- **Removidas:** as rotas de `field-force` saíram em 2026-12-25 (#13414). Verificado em produção em 2026-12-25: `connector/api/field-force` responde 404 e não há rota de field-force registrada. A conexão dos programas Delphi não foi testada nessa verificação.

## Pegadinhas catalogadas

- **3 formatos de body Delphi** (`array_tabelas`, `json_flat`, `pipe`) — quem reconhece o formato em uso é `LogDelphiAccess::detectBodyFormat()`, do Officeimpresso. `DelphiSyncService` tem uma cópia que nenhuma rota chama: os testes dela não provam o caminho real
- **CNPJ resolution** prioriza `business_locations.cnpj` (filial), fallback `business.cnpj` (matriz)
- **HD compartilhado** entre N businesses (notebook de suporte remoto) — `update all` em `licenca_computador.hd`
- **Response `text/plain` literal** — NÃO mudar pra JSON nos endpoints legacy (Delphi parsa split(';'))
- **Repetir gravação:** com o cabeçalho `Idempotency-Key` a repetição igual não duplica (UC-CONN-42); sem ele, reenviar `POST /sell` cria outra venda

## Próximos passos potenciais

- Fechar a US-CONN-013 com a jornada de suporte
- Eventos de webhook que faltam na US-CONN-021: cliente, venda cancelada e estoque
- Limite por empresa: existe desde 2026-12-25 (UC-CONN-41) e nasce desligado (`conector_por_minuto_empresa` = 0); ligar é decisão de [W]

## ADRs relacionadas

- [ADR 0019](../../decisions/0019-officeimpresso-delphi-nao-autentica.md) — Login do desktop
- [ADR 0021](../../decisions/0021-officeimpresso-contrato-api-delphi.md) — Contrato da API Delphi
- [ADR 0062](../../decisions/0062-separacao-runtime-hostinger-ct100.md) — Runtime Hostinger ≠ CT 100
- [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) — Multi-tenant Tier 0
- [ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md) — Testes nos tenants fictícios 98 e 99
