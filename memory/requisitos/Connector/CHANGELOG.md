# Modules/Connector — CHANGELOG

> As entradas de agosto a dezembro de 2026 foram escritas em 2026-12-22, a partir dos PRs mergeados. As entradas "Wave" abaixo registram o que se escreveu na época; parte do que elas citam (rota de handshake, rota de sync) nunca virou endpoint.

## 2026-12-29 — Despesa e caixa pela API recusam valor e data errados

- Decisão [W] 2026-12-29. Valor com vírgula ou texto, despesa zerada ou negativa, abertura de caixa negativa, pagamento negativo ou maior que a despesa, data fora de aaaa-mm-dd, falta de loja caixa fechado antes de abrir, forma de pagamento ou situação de caixa que não existe, fechamento negativo e repetição negativa respondem 422, e nada é gravado. Antes `1.234,56` virava 1,23 e a data virava zeros.
- `is_recurring` = 0 cria despesa que não se repete.
- Editar despesa só alcança despesa: antes o mesmo endereço mudava o total de uma venda.

## 2026-12-29 — Atualizar contato pela API volta a funcionar

- `PUT contactapi/{id}` falhava sempre: gravava colunas de nome que a tabela não tem. Agora só o que veio no corpo muda, e mandar só o celular basta. O saldo inicial não é tocado.
- A permissão conferida é a do tipo do cadastro, não a do tipo enviado; quem só vê os próprios contatos ou leads só muda os próprios. Grupo, origem, etapa e responsável de outra empresa são recusados.
- Tipo, e-mail, data, documento ou código repetido respondem 422 com o motivo. A troca entre lead e cliente segue só na tela do CRM.

## 2026-12-29 — Código sem uso removido

- Saem seis FormRequests (`AcceptDelphiTokenHandshakeRequest`, `StoreAttendanceApiRequest`, `StoreNotificationDeliveryRequest`, `StoreProductApiRequest`, `StoreSellPosApiRequest`, `StoreSyncRequest`), o `DelphiSyncService` e o `ContactPayloadValidatorService`. Nenhuma rota os chamava. Nada muda na API nem no Delphi.
- `StoreExpenseApiRequest`, `StoreCashRegisterApiRequest` e `UpdateContactApiRequest` ficam: também não são usados, mas as rotas deles existem e não conferem o formato do que recebem. Ligar ou apagar é decisão [W].

## 2026-12-29 — Criar follow-up pela API exige permissão

- Criar follow-up pela API passa a exigir a permissão de acompanhamentos do CRM (todos ou os próprios), como já era para listar e editar; sem ela, 403.

## 2026-12-29 — Provider de autenticação sem uso removido

- Sai o `AuthConnectorServiceProvider`. Nunca foi registrado e chamava `Passport::routes()`, que não existe no Passport 13. As rotas de token continuam vindo do próprio Passport.

## 2026-12-28 — Empresa nova pelo desktop volta a ser cadastrada

- A data de cadastro que o desktop manda (dia/mês/ano) derrubava o cadastro quando o dia passava de 12, e o Delphi recebia "liberado" sem empresa nem máquina gravadas. Eram 11 empresas e 17 máquinas entre junho e dezembro. Agora a empresa é cadastrada.
- As máquinas que já trabalhavam assim entram liberadas; as demais continuam nascendo bloqueadas. Nada muda no programa instalado.
- A máquina é reconhecida pelo HD e pela razão social. Só o HD não bastava: um mesmo número aparece em 45 empresas, e uma empresa nova podia entrar liberada.

## 2026-12-25 — Aba Webhooks na tela

- O painel ganha a aba Webhooks: destinos da empresa ativa, cadastro com a escolha do que cada um recebe, desativar e os últimos 20 avisos. O segredo aparece uma vez e fica até fechar (US-CONN-021).

## 2026-12-24 — Rotas de field-force removidas

- `GET field-force`, `POST field-force/create` e `POST field-force/update-visit-status/{id}` saem da API e passam a responder 404. Antes respondiam sempre 403: o módulo FieldForce nunca existiu neste repositório. A aba Documentação perde o grupo vazio.

## 2026-12-24 — A API exige as permissões da tela

- Venda, devolução, entrega, despesa, caixa, contato e usuário pela API passam a exigir a mesma permissão da tela; sem ela, 403. **Quem integra precisa de um usuário com essas permissões.**
- Venda com nota, paga ou cancelada tem na API as mesmas travas da tela (UC-VAPI-02).
- Venda final pela API volta a gravar: a leitura do client do token usava uma classe que não existe mais e respondia 500.

## 2026-12-23 — Follow-up do CRM só com ids da empresa

- Criar e editar follow-up pela API recusa (422) contato, responsável ou categoria de outra empresa. Com ids próprios nada muda.

## 2026-12-23 — Cadastro de destino de webhook (servidor)

- `POST /connector/webhooks` cadastra e `DELETE /connector/webhooks/{id}` desativa o destino, só para superadmin e só na empresa da sessão. O painel passa a receber os destinos e os últimos 20 avisos; a aba que os mostra vem no PR seguinte (US-CONN-021).

## 2026-12-23 — Testes com token de verdade

- Isolamento entre empresas provado pela API, com token real de 98 e de 99: 20 leituras de lista e por id, mais `business-details`. O `MultiTenantIsolationTest` volta para a lane, reescrito. Chamada sem token passa a exigir 401 exato, e o `connector:health` é conferido nos dois resultados (0 e 1).
- Os 3 casos do contrato do desktop que exigem token válido voltam para a lane. `Tests\Support\TokenPassport` emite token real da empresa pedida. O 401 antigo vinha da fixture: client pessoal com segredo, sem dono e com o mesmo id do usuário.

## 2026-12-23 — Filial e contato só da própria empresa no cadastro de usuário

- `POST user-registration` responde 422 e não grava nada quando `location_permissions` ou `selected_contact_ids` trazem id de outra empresa. A conferência vale também para `createUser`, `giveLocationPermissions` e a tela `/users`.
- `location_permissions` aceita o id puro da filial, como a documentação da API já dizia. Antes, o número era lido como id de permissão.

## 2026-12-22 — Contratos de teste

- Testes do Connector que falhavam no main voltam a passar ([#12965](https://github.com/wagnerra23/oimpresso.com/pull/12965)).

## 2026-12-02 — Instalação pelo /modulos

- Instalar o módulo passa a ser só pelo `/modulos`; `GET /connector/install` redireciona para lá ([#11767](https://github.com/wagnerra23/oimpresso.com/pull/11767)).

## 2026-11-19 — Dependência do Officeimpresso declarada

- `Modules/Officeimpresso/module.json` declara que fornece o middleware `log.delphi`, usado por todas as rotas da API ([#11147](https://github.com/wagnerra23/oimpresso.com/pull/11147)).

## 2026-11-16 — Pagamento pertence à venda

- Editar venda pela API só aceita linha de pagamento da própria venda ([#10903](https://github.com/wagnerra23/oimpresso.com/pull/10903)).

## 2026-10-27 — Webhook de saída

- Evento `venda.finalizada` enviado aos destinos da empresa, com assinatura HMAC-SHA256 e novas tentativas; sem tela de cadastro (US-CONN-021 parcial, [#9846](https://github.com/wagnerra23/oimpresso.com/pull/9846)).

## 2026-10-26 — Gerador OpenAPI seguro

- `config/scribe.php` cobre só `connector/api/*`, sem chamar endpoint nem usar dado real; nada foi gerado ainda (US-CONN-013, [#9837](https://github.com/wagnerra23/oimpresso.com/pull/9837)).

## 2026-10-05 — Painel concluído e Blade removida

- Drawer com quem usa cada credencial, citado também na confirmação de exclusão ([#8657](https://github.com/wagnerra23/oimpresso.com/pull/8657), [#8709](https://github.com/wagnerra23/oimpresso.com/pull/8709)).
- Aba Saúde com histórico de 14 dias ([#8667](https://github.com/wagnerra23/oimpresso.com/pull/8667)).
- Ajuste de espaçamento aprovado por [W] em produção ([#8677](https://github.com/wagnerra23/oimpresso.com/pull/8677)).
- Saem a Blade, o `ConnectorController` e `GET /connector/api` ([#8696](https://github.com/wagnerra23/oimpresso.com/pull/8696)).

## 2026-10-01 — Painel em Inertia e travas da API

- Lista de clients em Inertia ([#8354](https://github.com/wagnerra23/oimpresso.com/pull/8354)) e abas Documentação, Saúde e Módulo ([#8379](https://github.com/wagnerra23/oimpresso.com/pull/8379)), com teste, charter e casos ([#8336](https://github.com/wagnerra23/oimpresso.com/pull/8336)).
- Segredo do client: ninguém lê depois da criação ([#8350](https://github.com/wagnerra23/oimpresso.com/pull/8350)); o contrato passa a aceitar o hash do Passport 13 ([#8405](https://github.com/wagnerra23/oimpresso.com/pull/8405)).
- Excluir client revoga os tokens na mesma transação; instalação sai do GET ([#8344](https://github.com/wagnerra23/oimpresso.com/pull/8344)).
- O menu abre o painel; saem `/regenerate` e a permissão `connector.access` ([#8374](https://github.com/wagnerra23/oimpresso.com/pull/8374)).
- API de licença restrita à empresa do usuário ([#8326](https://github.com/wagnerra23/oimpresso.com/pull/8326)); trava em `salvar-equipamento/{business_id}` ([#8358](https://github.com/wagnerra23/oimpresso.com/pull/8358)).
- `senha` e `contra_senha` do desktop deixam de ser gravadas ([#8365](https://github.com/wagnerra23/oimpresso.com/pull/8365)).
- Lane Pest MySQL do módulo ([#8382](https://github.com/wagnerra23/oimpresso.com/pull/8382)); `GET /connector/client/{id}` deixa de responder 500 ([#8383](https://github.com/wagnerra23/oimpresso.com/pull/8383)).

## 2026-08-24 — Testes antes da migração

- Baseline Pest do `ClientController` (US-CONN-015, [#6202](https://github.com/wagnerra23/oimpresso.com/pull/6202)).

## [Wave 28] - 2026-05-17

### Test (D2 — Pest +2 sentry Delphi handshake)
- `Tests/Feature/Wave28PolishTest.php` — +2 testes sentry Wave 28:
  - `DelphiSyncService::detectBodyFormat` preserva whitelist canônica 4 formatos
    {`array_tabelas`, `json_flat`, `pipe`, `unknown`} (regression guard contrato
    Delphi G1 legacy 3.7 / G2 WR Comercial atual / TThreadLicenca fallback).
  - `AcceptDelphiTokenHandshakeRequest` (W23 D8) preserva anti-spoofing Tier 0
    (business_id NUNCA aceito do body Delphi — vem do CNPJ resolve server-side).
- Tier 0 IRREVOGÁVEL: resposta string `S;msg` / `N;motivo` canônica (Delphi parsa
  literal — NÃO mudar). Multi-tenant ADR 0093 + biz=4 intocado (ADR 0101).

### Governance
- Saturação 70-95 → 96 (polish final excelência).

## [Wave 27] - 2026-05-17

### Docs (D5 — README handshake sequence diagram + edge cases expand)
- `README.md` — seção "Como cliente Delphi usa" Wave 27:
  - **Mermaid sequence diagram** completo (4 fases: handshake → sync batch
    → renovação proativa → rotate manual via Vaultwarden)
  - **+5 edge cases** catalogados: clock skew sem NTP, estação offline > TTL,
    rede instável TCP RST mid-batch, backoff manutenção 502/503, SQLite local
    cheio (disk full)
  - Total agora: 10 edge cases canônicos (era 5 em Wave 25)

### Code (D9 — OTel spans completos DelphiSyncService)
- `Services/DelphiSyncService.php` — +4 spans novos pra completar instrumentação:
  - `connector.delphi.format_legacy_response` — rastreia taxa S/N (sinal de
    drift quando taxa N sobe abruptamente). Attrs: ok bool + msg_len.
  - `connector.delphi.log_drift` — wrap em log warning de drift (anti-padrão
    Delphi). Attrs: reason + context_keys (NÃO logs raw — PII LGPD).
  - `connector.delphi.extract_cnpj` (novo método público `extractCnpjFromRequest`)
    — wrapper observável de helper privado.
  - `connector.delphi.detect_body_format` (`detectBodyFormatWithSpan`) —
    **fix tech debt Wave 23**: método estava referenciado em
    `Wave23ConnectorSaturationTest.php:155` mas nunca implementado (deixava
    suite com 1 fail). W27 implementa o wrapper; suite Wave 23 volta a 14/14
    green. Span permite detectar drift de formato Delphi (cliente legacy
    mandando novo formato sem aviso).
- Pré-existentes: `extract_hd` + `resolve_by_cnpj` (Wave 18). Total agora: 6 spans
  (era 2 em Wave 18). Cobre 100% das superfícies públicas do Service.

### Preserved
- D6 Inertia::defer permanece **N/A** — Connector é módulo Blade puro
  (sem `Inertia::render`). Pattern defer é específico de Pages React.

### Docs
- `CHANGELOG.md` (entry Wave 27 atual).

## [Wave 25] - 2026-05-16

### Docs (D5 — README handshake passo-a-passo)
- `README.md` — seção "Como cliente Delphi usa" expandida:
  - 4 passos do handshake (initial → token → batch sync → renewal)
  - Exemplos request/response JSON canônicos
  - 4 anti-padrões Delphi catalogados (Tier 0)
  - 5 edge cases catalogados (HD trocado, token expirado, encoding latin1,
    idempotência venda, HD cruzado entre business)
  - Referência ADR 0021 (Connector Delphi bridge mãe) explícita

### Preserved
- D6 Inertia::defer **NÃO APLICÁVEL** — Connector é módulo Blade puro
  (sem `Inertia::render`). Pattern defer é específico de Pages React.
- ContactPayloadValidatorService + DelphiSyncService permanecem fonte de
  verdade (sem extração adicional — Wave 18 RETRY já fez split máximo SoC).
- AcceptDelphiTokenHandshakeRequest (Wave 23 D8) preservado intocado —
  `business_id` prohibited no body é Tier 0 IRREVOGÁVEL.

### Docs
- `CHANGELOG.md` (entry Wave 25 atual).

## [Wave 18 RETRY] - 2026-05-16

### Added (D8 — FormRequests +5)
- `Http/Requests/StoreSyncRequest.php` — POST /api/connector/delphi-sync (cnpj + payload raw OR json).
- `Http/Requests/UpdateContactApiRequest.php` — PATCH parcial Contact (sometimes em todos campos).
- `Http/Requests/StoreProductApiRequest.php` — cria Produto (whitelist type=single|variable|combo|modifier).
- `Http/Requests/StoreSellPosApiRequest.php` — venda PDV (products[] obrigatório min:1 max:500 + sub-rules + payments[]).
- `Http/Requests/StoreAttendanceApiRequest.php` — clock in/out (required_without entre clock_in_time/clock_out_time).

### Added (D5 — Tests)
- `Tests/Feature/CustomerJourneyTest.php` — smoke journey end-to-end (Contact → Update → Product → Sell). 12 testes + dataset journey.
- `README.md` (novo) — documenta endpoints + journey + anti-patterns.

### Test (D6 — Pest saturado)
- `Tests/Feature/Wave18SaturationTest.php` — +5 testes Wave 18 RETRY (StoreSync/StoreSellPos/StoreProduct/StoreAttendance/UpdateContact rules).
- Dataset `connector_form_requests` ampliado de 8 → 13 FormRequests.

### Docs
- `BRIEFING.md` (novo) — estado consolidado Wave 18 RETRY.
- `CHANGELOG.md` (este arquivo).
- `module.json` atualizado com `governance.fsm_n_a: true`.

## [Wave 18] - 2026-05-16

### Added
- `Services/ContactPayloadValidatorService.php` — validação BR CPF/CNPJ/email/mobile.
- `Services/DelphiSyncService.php` — detect 3 formatos payload Delphi.
- 2 FormRequests: StoreCashRegisterApiRequest, StoreExpenseApiRequest.
- OTel spans `connector.*` via `App\Util\OtelHelper` canônico.

### Tests
- `Wave18SaturationTest` (D5 + D6 + D8 base).
- `ObservabilityTest` (OTel smoke).
