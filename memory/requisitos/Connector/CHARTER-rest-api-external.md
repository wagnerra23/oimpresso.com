---
id: requisitos-connector-charter-rest-api-external
---

# CHARTER — REST API Externa (`Modules/Connector`)

> **Contrato vivo** entre oimpresso e consumidores externos (desktop Delphi WR Comercial e integrações por token).
> **Status:** `live` · **Owner:** [F] Felipe + [W] Wagner · **Última revisão:** 2026-12-22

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
- ✅ **Webhook de saída** assinado, para a venda finalizada (US-CONN-021, parcial: falta cadastro de destino)
- 🟡 **Documentação OpenAPI 3.0** (P0 — gerador configurado, nada gerado; falta decidir quem lê)
- 🟡 **Limite por empresa** (P1 — hoje o limite é por usuário)

## Non-Goals (NÃO faremos aqui)

- ❌ **GraphQL** — REST é o contrato; GraphQL viraria módulo separado se ROI provado
- ❌ **Streaming/WebSocket** — Centrifugo cuida disso ([ADR 0058](../../decisions/0058-reverb-substituido-por-centrifugo-frankenphp.md)); Connector é HTTP request/response
- ❌ **MCP tools exposed em Hostinger** — Hostinger não suporta MCP ([ADR 0062](../../decisions/0062-separacao-runtime-hostinger-ct100.md))
- ❌ **Modificar payload/response legacy sem ADR** — Delphi parsa literal, mudança quebra as máquinas em campo

## UX targets (consumidor externo)

- **Latência p95 < 800ms** em endpoints transacionais (`sell`, `processa-dados-cliente`)
- **401 fail-secure** em <50ms (auth pipeline curto)
- **Limite de 60 chamadas por minuto por usuário**: o grupo `api` aplica 60 (`app/Providers/RouteServiceProvider.php`) e as rotas somam `throttle:120,1`; vale o menor
- **Erros em JSON:** validação de FormRequest responde `{message, errors}`; os controllers respondem `{error: {message}}` (`ApiController`)
- **Content negotiation** — Aceita `application/json` (novo) e `text/plain` (legacy Delphi)

## Automation hooks

- `php artisan officeimpresso:inspect-api` — inspeciona últimos request_headers/body_preview de cada endpoint
- `php artisan route:list --path=connector/api` — lista rotas e middleware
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
- **Trava:** `salvar-equipamento` só aceita o dono da empresa ou o usuário central; os demais recebem 403 com `N;Acesso negado…`

### Webhook de saída: `venda.finalizada`
- **Request:** `POST` no destino da empresa, com `X-Oimpresso-Event`, `X-Oimpresso-Delivery` e `X-Oimpresso-Signature: t=<unix>,v1=<HMAC-SHA256 de "<t>.<corpo>">`
- **Entrega:** uma por venda e destino, até 5 tentativas
- **Alcance:** a venda criada por `POST /connector/api/sell` não dispara o evento

### REST UltimatePOS (`/contactapi`, `/product`, `/sell`, etc)
- **Request/Response:** JSON Laravel API Resource padrão
- **Scope:** automático via token (`business_id` do user)
- **Paginação:** `?per_page=20&page=2` (padrão 10)

## Mudança no charter

1. Abre PR editando este arquivo
2. Cita ADR mãe (criar se mudança estrutural)
3. Wagner aprova explicitamente
4. Se mudança quebra contrato Delphi: **canary 7d + aviso prévio 30d aos clientes ativos**

## Skills relacionadas

`charter-first` · `commit-discipline` · `multi-tenant-patterns` · `preflight-modulo` · `mwart-quality` (painel em `/connector/client`)
