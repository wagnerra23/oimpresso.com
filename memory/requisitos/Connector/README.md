# Modules/Connector

> API REST externa do oimpresso, em `/connector/api/*`, autenticada por token Passport. Atende o desktop Delphi (licenciamento) e integrações de fora, e avisa sistemas externos quando uma venda é finalizada.
> **Tier 0:** multi-tenant `business_id` ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)); contrato Delphi congelado ([contrato](../../reference/contrato-delphi-inviolavel.md)).

## Onde está cada resposta

| Pergunta | Onde olhar |
|---|---|
| Quais endpoints existem hoje? | Aba **Documentação** do painel (`/connector/client?aba=docs`), montada a partir das rotas registradas. A fonte é `Modules/Connector/Routes/api.php` |
| Que arquivos, rotas e testes o módulo tem? | [SUPERFICIE.md](SUPERFICIE.md) (gerado) |
| O que falta fazer? | [SPEC.md](SPEC.md) |
| O que não pode mudar? | [CHARTER-rest-api-external.md](CHARTER-rest-api-external.md) |
| Como está o módulo hoje? | [BRIEFING.md](BRIEFING.md) · [CHANGELOG.md](CHANGELOG.md) |
| Como funciona o licenciamento do Delphi, ponta a ponta? | [SDD do Officeimpresso](../Officeimpresso/SDD-licenciamento-delphi-v1.0.md) |

Este README não lista endpoint por endpoint de propósito: a lista copiada envelheceu e passou a descrever rotas que não existem.

## Como um cliente usa a API

1. **Credencial.** O superadmin cria um client OAuth no painel (`/connector/client`). O segredo aparece uma vez, na criação; o banco guarda só o hash.
2. **Token.** `POST /oauth/token` com `grant_type=password`, o client e o usuário da empresa. O usuário define a empresa que o token enxerga.
3. **Chamada.** `Authorization: Bearer <token>` e `Accept: application/json`. Sem o `Accept`, uma chamada não autenticada é redirecionada para o login (302) em vez de receber 401.

Exemplo de leitura:

```http
GET /connector/api/product
Authorization: Bearer <token>
Accept: application/json
```

## Os grupos de rota

| Grupo | Para que serve | Código |
|---|---|---|
| Delphi | registro de empresa e máquina, autorização `S`/`N`, versão | `LicencaComputadorController`, `OImpressoRegistroController`, `CheckUpdateController`, `BusinessController::saveBusiness` |
| Cadastros | contatos (leitura e escrita); produto, unidade, marca, categoria, imposto, mesa, tipo de serviço, filial e usuário (leitura) | um controller por recurso |
| Operação | venda, devolução, despesa, caixa | `SellController`, `ExpenseController`, `CashRegisterController` |
| Consulta da empresa | dados da empresa, relatórios, notificações, assinatura e pacotes | `CommonResourceController`, `SuperadminController` |
| CRM | follow-up, leads e registro de ligação | `Api/Crm/*` |

Os controllers ficam em `Modules/Connector/Http/Controllers/Api/`. Produto não tem rota de escrita. As rotas de presença (`get-attendance`, `clock-in`, `clock-out`) respondem 410: a marcação passou para o módulo Ponto.

Fora da API, o módulo tem o painel do superadmin (`ClientController`), a verificação diária `php artisan connector:health` e o [webhook de saída](SPEC.md) da venda finalizada (`Modules/Connector/Services/WebhookSaida/`).

## Regras que valem para toda rota

- **Empresa.** Nas rotas de cadastro e operação, `business_id` vem do usuário do token, nunca do corpo. As rotas Delphi são a exceção: o desktop usa um usuário central, e a empresa é resolvida pelo CNPJ ou pelo HD enviados.
- **Limite.** Dois limites se somam, ambos contados por usuário: o do grupo `api` (60 por minuto, `app/Providers/RouteServiceProvider.php`) e o `throttle:120,1` das rotas. Vale o menor, 60. Estações que usam o mesmo usuário dividem a mesma cota.
- **Log.** O middleware `log.delphi` pertence ao Officeimpresso e grava as chamadas autenticadas em `licenca_log`. Com o Officeimpresso desligado, a API do Connector não responde; a dependência está declarada em `Modules/Officeimpresso/module.json`.
- **Resposta Delphi.** O desktop lê o texto literal. Mudar formato, ordem ou status quebra máquinas em campo.

## Testes

`Modules/Connector/Tests/Feature/` e `tests/Feature/Connector/`, na lane `.github/workflows/connector-pest.yml`. Tenants fictícios 98 e 99 ([ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)).

## Decisões

- [ADR 0019](../../decisions/0019-officeimpresso-delphi-nao-autentica.md): login do desktop por password grant
- [ADR 0021](../../decisions/0021-officeimpresso-contrato-api-delphi.md): contrato da API Delphi
- [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md): isolamento por empresa
