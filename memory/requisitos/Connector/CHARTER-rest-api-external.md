---
id: requisitos-connector-charter-rest-api-external
---

# CHARTER — REST API Externa (`Modules/Connector`)

> **Contrato vivo** entre oimpresso e consumidores externos (desktop Delphi WR Comercial e integrações por token).
> **Status:** `live` · **Owner:** [F] Felipe + [W] Wagner · **Última revisão:** 2026-12-28, contra `origin/main` `e0869ab4f5`

## Mission

Expor capacidades transacionais e cadastrais do oimpresso a clientes externos via REST API com **contrato congelado**, garantindo que:

1. Clientes com o desktop Delphi continuem operando sem regressão durante migração para o oimpresso novo
2. Integrações externas consumam só os dados da empresa do token (o app das lojas usa outro contrato: [API-CONTRATO-v1](../AppMobile/API-CONTRATO-v1.md))
3. Pipeline de auth, log e isolamento Tier 0 seja imutável (mudança = ADR + canary 7d)

## Goals

- ✅ **Auth Passport** (`auth:api` Bearer) em 100% das rotas `/connector/api/*`
- ✅ **business_id automático** via token nas rotas de cadastro e operação. Nas rotas Delphi a empresa vem do CNPJ ou do HD, porque o desktop usa um usuário central
- ✅ **3 formatos de payload Delphi** aceitos (array_tabelas / json_flat / pipe)
- ✅ **Response `text/plain`** legacy preservado pros endpoints Delphi (`S;msg`/`N;motivo`)
- ✅ **Middleware `log.delphi`** em todas as rotas: grava as chamadas autenticadas em `licenca_log`. É do Officeimpresso (`Modules/Officeimpresso/module.json`). A recusada por token para no `auth:api`, que o Laravel executa antes, e não é gravada
- ✅ **Permissão da tela:** venda, devolução, entrega, despesa, caixa, contato e usuário pela API exigem a mesma permissão da tela (403 sem ela)
- ✅ **Regras por credencial:** leitura, área, rede, ritmo e validade, opcionais (UC-CONN-28). Nunca se aplicam à credencial do desktop
- ✅ **Repetição segura:** com o cabeçalho `Idempotency-Key`, repetir a mesma gravação não duplica (UC-CONN-42)
- ✅ **Limite por empresa**, opcional e desligado de fábrica (UC-CONN-41); o usuário central do desktop fica fora dele
- 🟡 **Webhook de saída** assinado, com cadastro de destino na tela (US-CONN-021, parcial: faltam os eventos de cliente, venda cancelada e estoque)
- 🟡 **Documentação OpenAPI 3.0:** tela e arquivo no ar para o administrador da empresa (US-CONN-013, parcial: falta a jornada de suporte)

## Non-Goals (NÃO faremos aqui)

- ❌ **GraphQL** — REST é o contrato; GraphQL viraria módulo separado se ROI provado
- ❌ **Streaming/WebSocket** — Centrifugo cuida disso ([ADR 0058](../../decisions/0058-reverb-substituido-por-centrifugo-frankenphp.md)); Connector é HTTP request/response
- ❌ **MCP tools exposed em Hostinger** — Hostinger não suporta MCP ([ADR 0062](../../decisions/0062-separacao-runtime-hostinger-ct100.md))
- ❌ **Modificar payload/response legacy sem ADR** — Delphi parsa literal, mudança quebra as máquinas em campo

## UX targets (consumidor externo)

- **Latência p95 < 800ms** em endpoints transacionais (`sell`, `processa-dados-cliente`)
- **401 fail-secure** em <50ms (auth pipeline curto)
- **Limite por minuto** (`ConnectorServiceProvider`): 120 por usuário e IP, com teto de 600 por usuário. O limite de 60 do grupo `api` não vale nestas rotas. Chamada sem login: 120 recusas por IP (`LimitaChamadaSemLogin`). Acima disso, 429
- **Erros em JSON:** validação de FormRequest responde `{message, errors}`; os controllers respondem `{error: {message}}` (`ApiController`)
- **Content negotiation** — Aceita `application/json` (novo) e `text/plain` (legacy Delphi)

## Automation hooks

- `php artisan officeimpresso:inspect-api` — inspeciona últimos request_headers/body_preview de cada endpoint
- `php artisan route:list --path=connector/api` — lista rotas e middleware
- `php artisan auditoria:enviar` — a cada 10 minutos, manda em lotes a auditoria aos destinos que assinam `auditoria.lote`
- `php artisan connector:health` — tokens, licenças, rotas e desvio Delphi; roda às 06:15 BRT e alimenta a aba Saúde do painel
- `php artisan jana:health-check` — inclui checks que poderiam tocar `connector` (drift de schema, vazamento PII em log)
- Pest CI: `Modules/Connector/Tests/Feature/*Test.php` + `tests/Feature/Connector/DelphiOImpressoContractTest.php`

## Anti-hooks (sinais de violação do charter)

- 🚨 PR que muda response Delphi de `text/plain` pra `application/json` sem ADR
- 🚨 PR que move/renomeia controller `Modules\Connector\Http\Controllers\Api\*` (URL fixa em token Delphi)
- 🚨 PR que remove `log.delphi` das rotas
- 🚨 PR que adiciona endpoint sem `auth:api` (anônimo público)
- 🚨 Query Eloquent sem `business_id` scope em controller Connector
- 🚨 Testes Connector usando `business_id=4` (cliente ROTA LIVRE) — viola a [ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)

## Contratos atômicos por endpoint

### `/connector/api/processa-dados-cliente` (Delphi G1 legacy)
- **Request:** `POST` JSON array `[{NOME_TABELA: 'EMPRESA', ...}, {NOME_TABELA: 'LICENCIAMENTO', HD: '...'}]`
- **Response:** `text/plain` literal `S;Cliente e equipamento liberados` ou `N;<motivo>`; JSON com 400 quando faltam dados
- **Imutável** — Delphi parsa split(';'), JSON quebra cliente

### `/connector/api/oimpresso/registrar` (WR Comercial G2)
- **Request:** `POST` JSON flat `{cnpj, serial_hd, hostname, versao_exe}`
- **Response:** `application/json` `{autorizado: 'S'|'N', licenca_id, dias_restantes, data_expiracao}`
- **Imutável** — Services.OImpresso.Registro.pas faz `Resp.GetValue<string>('autorizado', 'N') = 'S'`

### `/connector/api/check-update` (Services.RegistroSistema.pas)
- **Request:** `POST` `text/plain` `CNPJ;VersaoAtual`
- **Response:** `text/plain` `VersaoNova;VersaoMinObrigatoria` ou `N;VersaoMinObrigatoria`
- **Source da verdade:** `business.versao_disponivel` + `business.versao_obrigatoria` (superadmin)

### `/connector/api/salvar-cliente` e `/connector/api/salvar-equipamento/{business_id}`
- **Response de sucesso:** o registro gravado, em JSON (não é `S;`/`N;`)
- **Falha de `salvar-cliente`:** 500 com texto `S;Erro ao salvar o cliente: …`. O prefixo `S;` não indica sucesso aqui; quem integra confere o status HTTP
- **Trava:** `salvar-equipamento` só aceita o dono da empresa ou o usuário central; os demais recebem 403 com `N;Acesso negado…`

### Webhook de saída
- **Eventos:** `DisparadorWebhookSaida::EVENTOS` — venda finalizada, conversa do atendimento, contrato e fatura da mensalidade, nota fiscal e lote de auditoria. O destino recebe só os que assinou
- **Quem cadastra:** o superadmin em `/connector/client`; o administrador da empresa em `/connector/avisos`, se a plataforma liberou a regra `avisos_proprios`
- **Request:** `POST` no destino da empresa, com `X-Oimpresso-Event`, `X-Oimpresso-Delivery` e `X-Oimpresso-Signature: t=<unix>,v1=<HMAC-SHA256 de "<t>.<corpo>">`
- **Entrega:** até 5 tentativas; a que falhou pode ser reenviada com o mesmo identificador. A venda finalizada avisa uma vez por destino; mudança de conversa e nota recusada podem repetir
- **Conteúdo:** ids e campos de controle; não há campo de nome, documento nem contato de cliente. O aviso de conversa leva o assunto do atendimento, que é texto
- **Alcance:** a venda criada por `POST /connector/api/sell` não dispara `venda.finalizada`

### REST UltimatePOS (`/contactapi`, `/product`, `/sell`, etc)
- **Request/Response:** JSON Laravel API Resource padrão
- **Scope:** automático via token (`business_id` do user)
- **Paginação:** `?per_page=20&page=2` (padrão 10)

### Rotas retiradas
- `field-force`, `field-force/create` e `field-force/update-visit-status/{id}` saíram em 2026-12-25 (#13414). Verificado em produção em 2026-12-25: `connector/api/field-force` responde 404, nenhuma rota de field-force está registrada, e as outras rotas testadas respondem 401 sem login. A conexão dos programas Delphi não foi testada
- `get-attendance`, `clock-in` e `clock-out` respondem 410: a marcação é do módulo Ponto

## Mudança no charter

1. Abre PR editando este arquivo
2. Cita ADR mãe (criar se mudança estrutural)
3. Wagner aprova explicitamente
4. Se mudança quebra contrato Delphi: **canary 7d + aviso prévio 30d aos clientes ativos**

## Skills relacionadas

`charter-first` · `commit-discipline` · `multi-tenant-patterns` · `preflight-modulo` · `mwart-quality` (telas em `/connector/client`, `/connector/avisos` e `/connector/documentacao`)
