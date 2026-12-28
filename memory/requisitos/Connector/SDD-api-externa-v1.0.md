---
id: requisitos-connector-sdd-api-externa-v1-0
slug: connector-sdd
title: "SDD — API externa, ponta a ponta (Connector)"
type: sdd
module: Connector
status: ativo
owner: W
version: 1.0.0
last_updated: "2026-12-22"
related_docs:
  - SPEC.md
  - BRIEFING.md
  - SCOPE.md
  - SUPERFICIE.md
  - CHARTER-rest-api-external.md
  - RUNBOOK-connector-index.md
related_adrs:
  - 0019-officeimpresso-delphi-nao-autentica
  - 0021-officeimpresso-contrato-api-delphi
  - 0093-multi-tenant-isolation-tier-0
  - 0351-sdd-from-source
related_us:
  - US-CONN-001
  - US-CONN-007
  - US-CONN-021
---

# SDD — API externa, ponta a ponta

> **Unidade:** o caminho de uma chamada, do sistema externo até o núcleo, e o aviso que volta para fora. Atravessa Passport, Connector, Officeimpresso e o núcleo de vendas.
>
> **Regra deste documento:** descreve o que o código faz em `origin/main` `5adfe4dbe8` (2026-12-22), inclusive os buracos. O que depende do dono está no §9 e não foi decidido aqui.

## 0. Base empírica 🖐 curado (foto de 2026-12-22)

- Código lido no commit acima; os arquivos estão citados em cada etapa.
- Medição de produção reaproveitada, com data própria: [#8358](https://github.com/wagnerra23/oimpresso.com/pull/8358) (log do desktop, 23/04 a 30/09/2026).
- Nenhuma chamada foi feita à API para escrever este texto. O que foi só lido e não executado está dito no ponto.

## 1. Visão geral ⚙️ derivado

São três fluxos sobre a mesma porta:

| Fluxo | Quem inicia | Onde está descrito |
|---|---|---|
| **A. Desktop Delphi:** licença, registro e versão | WR Comercial | [SDD do licenciamento](../Officeimpresso/SDD-licenciamento-delphi-v1.0.md), que é o dono deste ramo |
| **B. Integração por token:** ler cadastro e lançar venda | sistema externo, como um PDV | §5.2 e §5.3 |
| **C. Webhook de saída:** avisar que uma venda foi finalizada | oimpresso | §5.4 |

O **app das lojas** não usa esta porta. Ele pega token no mesmo `/oauth/token`, mas chama rotas próprias em `routes/api.php` ([contrato](../AppMobile/API-CONTRATO-v1.md)).

## 2. Público-alvo e personas 🖐 curado — [W] valida

- **Superadmin da plataforma:** emite e exclui a credencial em `/connector/client`.
- **Sistema externo:** guarda o client e um usuário da empresa; não tem tela.
- **Dono da empresa integrada:** hoje não vê credencial, uso nem destino de webhook.

## 3. Governança aplicável ⚙️ derivado

- **Isolamento ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)):** no fluxo B a empresa vem do usuário do token. No A vem do CNPJ ou HD do corpo. No C vem da venda e segue explícita no job.
- **Contrato Delphi:** [contrato-delphi-inviolavel](../../reference/contrato-delphi-inviolavel.md).
- **LGPD:** o webhook não leva nome, documento nem contato do cliente. O log de chamadas redige segredo e PII antes de gravar.

## 4. Design system aplicável ⚙️ derivado

Não se aplica ao fluxo. O painel tem [RUNBOOK](RUNBOOK-connector-index.md) e charter próprios.

## 5. Arquitetura ⚙️ derivado

### 5.1 O caminho de uma chamada

```mermaid
flowchart LR
  X[Sistema externo] -->|POST /oauth/token| P[Passport]
  P -->|token| X
  X -->|Bearer| A[auth:api]
  A -->|401 ou 302| X
  A --> T[limite por usuário]
  T --> L[log.delphi]
  L --> C[Controller do Connector]
  C --> N[Núcleo: utils de venda e estoque]
  W[Venda gravada na web ou no app] -->|SellCreatedOrModified| D[Disparador do webhook]
  D -->|fila| Y[Destino da empresa]
```

| Etapa | O que acontece | Código |
|---|---|---|
| 1. Credencial | o superadmin cria um client de senha; o segredo sai uma vez e fica guardado com hash | `Modules/Connector/Http/Controllers/ClientController.php::store` |
| 2. Token | `POST /oauth/token`, `grant_type=password`. Client do desktop é recusado se a empresa está bloqueada; client do app das lojas repete as travas do login web | `app/Providers/AuthServiceProvider.php` · `app/User.php::validateForPassportPasswordGrant` |
| 3. Autenticação | sem token válido: 401 com `Accept: application/json`, 302 para o login sem ele | `auth:api` · `app/Http/Middleware/Authenticate.php` |
| 4. Limite | 60 por minuto por usuário (grupo `api`) e 120 por minuto por usuário (rota); vale o menor | `app/Providers/RouteServiceProvider.php` · `Modules/Connector/Routes/api.php` |
| 5. Log | grava `api_call` em `licenca_log` | `Modules/Officeimpresso/Http/Middleware/LogDelphiAccess.php` |
| 6. Controller | resolve a empresa e chama o núcleo | `Modules/Connector/Http/Controllers/Api/` |

**A ordem escrita não é a ordem executada.** As rotas declaram `throttle`, `log.delphi`, `auth:api`, `timezone`. O Laravel reordena por prioridade e põe a autenticação antes do limite; `log.delphi` não está na lista de prioridade e fica depois. Por isso a chamada recusada por token não entra em `licenca_log`, medido no CI pelo [#11147](https://github.com/wagnerra23/oimpresso.com/pull/11147). O efeito sobre o limite foi lido do código, não medido.

**Dependência:** o alias `log.delphi` é registrado pelo Officeimpresso e declarado no `module.json` dele. Com aquele módulo desligado, toda chamada autenticada responde 500.

### 5.2 Fluxo B, leitura

O controller filtra pelo `business_id` do usuário do token e devolve um Transformer em JSON. A paginação padrão é 10 (`ApiController`); `per_page=-1` traz tudo nos recursos que aceitam esse valor. Os recursos disponíveis estão na aba Documentação do painel.

### 5.3 Fluxo B, venda criada por fora

`POST /connector/api/sell` → `SellController::store`, com uma lista `sells[]`:

1. A empresa do token sobrescreve qualquer `business_id` enviado.
2. `__formatSellData` busca filial, cliente, produto e imposto dentro da empresa. O preço enviado prevalece; sem ele, usa o da variação.
3. Cada venda roda na própria transação: cabeçalho, itens, pagamentos e troco.
4. Com `status = final`: baixa de estoque, situação do pagamento, pontos, custo da compra correspondente, notificação de venda nova e registro de atividade com o nome do client (`from_api`).
5. A resposta é uma lista na ordem do envio. Uma venda com erro não desfaz as outras, e o erro vem dentro da lista: o status HTTP da chamada não indica a falha.

`PUT /connector/api/sell/{id}` recalcula a venda da empresa, ajusta estoque e recusa venda de acerto de consignação. `DELETE` usa `TransactionUtil::deleteSale`.

O que este caminho **não** faz, comparado à venda na web:

- não dispara `SellCreatedOrModified`. Sem o evento não há webhook de saída nem NFC-e automática. Quem dispara é `app/Http/Controllers/SellPosController.php` e `app/Http/Controllers/Api/App/VendaRapidaController.php`;
- não confere permissão de venda do usuário;
- na criação, não confere se o usuário pode vender naquela filial: a checagem está desligada com um TODO. Na edição ela existe;
- não tem chave de idempotência: reenviar o mesmo corpo cria outra venda.

### 5.4 Fluxo C, webhook de saída

1. `SellCreatedOrModified` chega a `Listeners/VendaFinalizadaParaWebhookSaida.php`, que só segue com `type = sell` e `status = final`.
2. `Services/WebhookSaida/DisparadorWebhookSaida.php` cria uma entrega por destino ativo que assina `venda.finalizada`. A mesma venda não repete para o mesmo destino, mesmo editada depois.
3. `Jobs/EnviarWebhookSaidaJob.php` é despachado depois do commit, com `business_id` no construtor.
4. O corpo tem `id`, `evento`, `ocorrido_em` e `dados` (`venda_id`, `numero`, `data`, `total`, `situacao_pagamento`, `local_id`).
5. Cabeçalhos: `X-Oimpresso-Event`, `X-Oimpresso-Delivery` e `X-Oimpresso-Signature: t=<unix>,v1=<hex>`, com `v1 = HMAC-SHA256(segredo, "<t>.<corpo>")`.
6. O destino tem 10 segundos para responder 2xx. São até 5 tentativas, com esperas de 1, 5, 15 e 60 minutos; depois a entrega fica `falhou`.

O listener engole erro para não derrubar a venda. O job segue a conexão de fila padrão, e o padrão de `config/queue.php` é `sync`; o PR #12992, aberto nesta data, fixa a conexão `database`.

### 5.5 Dados

| Tabela | Dono | Papel |
|---|---|---|
| `oauth_clients`, `oauth_access_tokens`, `oauth_refresh_tokens` | Passport | credencial e token |
| `connector_webhook_destinos` | Connector | URL, eventos e segredo cifrado, por empresa |
| `connector_webhook_entregas` | Connector | cada envio: status, tentativas, HTTP, duração |
| `licenca_computador`, `licenca_log` | Officeimpresso | máquinas e log de chamadas |
| `transactions` e tabelas ligadas | núcleo | a venda lançada pela API |

## 6. Casos de uso ⚙️+🖐 — agente propõe, **[W] confere**

Os casos do Delphi são os `CU-OI-*` do SDD do licenciamento. Nenhum veredito de execução foi lido para marcar os casos abaixo, por isso todos ficam `⬜`.

#### CU-CONN-01 — Chamada sem token não chega ao controller `[T0]` ⬜
1. `[must]` com `Accept: application/json` responde 401 (`AuthApiTest`)
2. `[must]` sem o `Accept` responde 302

#### CU-CONN-02 — O token só enxerga a própria empresa `[T0]` ⬜
1. `[T0]` token da 98 não lê nem altera registro da 99
2. `[T0]` `business_id` no corpo é ignorado

`MultiTenantIsolationTest.php` cobre parte disso e não está na lane.

#### CU-CONN-03 — Venda lançada pela API `[must]` ⬜
1. `[must]` venda final baixa estoque uma vez e grava pagamento
2. `[must]` erro em uma venda não desfaz as outras do mesmo envio
3. `[T0]` filial, cliente, produto, imposto, item e pagamento são da empresa do token

Sem teste que chame `POST /connector/api/sell`; `CustomerJourneyTest.php` exercita FormRequests que o controller não usa.

#### CU-CONN-04 — Venda finalizada avisa o destino `[must]` ⬜
1. `[T0]` só os destinos da empresa da venda recebem
2. `[must]` um aviso por venda e destino, assinado e sem dado pessoal
3. `[must]` recusa do destino não vira entregue; esgotadas as tentativas, fica `falhou`

Coberto por `ConnectorWebhookSaidaContratoTest.php`, na lane.

### 6.1 Non-goals explícitos — 🖐 **só [W] preenche**

_vazio_

## 7. Requisitos não-funcionais ⚙️ derivado

- As chamadas são síncronas; só o webhook de saída usa fila.
- `php artisan connector:health` roda às 06:15 BRT e mede tokens, licenças, rotas e desvio Delphi. Não mede entrega de webhook.

## 8. Estratégia de qualidade ⚙️ derivado

- Lane `.github/workflows/connector-pest.yml`; a lista de arquivos e as exclusões estão nela.
- Mudança em `SellController` mexe em valor e estoque: vale a regra mestre de `memory/proibicoes.md`.

## 9. Riscos e dívidas 🖐 curado

| # | Pendência | Estado no código | Quem decide |
|---|---|---|---|
| **C1** | Venda criada pela API deve avisar o webhook e emitir NFC-e como a da web? | não dispara o evento | [W] |
| **C2** | Quem são os integradores do fluxo B hoje? | os documentos citam "app POS"; nenhum consumidor foi identificado no repositório | [W] |
| **C3** | A API deve exigir permissão de venda e de filial do usuário? | exige as mesmas permissões da tela desde 2026-12-24 (venda, despesa, caixa, contato e usuário); filial de outra empresa é recusada | decidido por [W] em 2026-12-24, ao mandar consertar a revisão de QA |
| **C4** | Quem pode ler a OpenAPI? | nada gerado (US-CONN-013) | [W] |
| — | Cadastro do destino de webhook | só direto no banco | US-CONN-021 |
| — | Item de venda na edição | `__formatSellData` lê o `sell_line_id` sem conferir a empresa e usa os valores dele como padrão; a gravação (`TransactionUtil::sellLineDoNegocio`) confere | engenharia, Tier 0 |
| — | Reenvio duplica venda | sem chave de idempotência | engenharia |
| — | Cota única do desktop | todas as estações usam o mesmo usuário | lote L4 |
| — | Pacote `connector_module` | oferecido nos pacotes; nenhum código confere | [W] |

## 10. Roadmap 🖐 [W] prioriza

Os lotes L1 a L9 da auditoria de 2026-12 mexem no §5 e no §9. Cada um que mudar o fluxo acrescenta uma linha ao Changelog.

## 11. Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md) · [SCOPE](SCOPE.md) · [CHARTER](CHARTER-rest-api-external.md) · [SUPERFICIE](SUPERFICIE.md)
- [SDD do licenciamento Delphi](../Officeimpresso/SDD-licenciamento-delphi-v1.0.md)
- ADRs [0019](../../decisions/0019-officeimpresso-delphi-nao-autentica.md) · [0021](../../decisions/0021-officeimpresso-contrato-api-delphi.md) · [0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) · [0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)

## Changelog (append-only — correção não apaga, vira linha)

- 1.0.0 (2026-12-22) — criado no lote L8 da auditoria do Connector, lido de `origin/main` `5adfe4dbe8`.
