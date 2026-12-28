---
id: resources-js-pages-financeiro-contas-bancarias-index-charter
page: /financeiro/contas-bancarias
component: resources/js/Pages/Financeiro/ContasBancarias/Index.tsx
owner: wagner
status: live
last_validated: "2026-12-10"
parent_module: Financeiro
parent_capterra: memory/requisitos/Financeiro/CAPTERRA-INVENTARIO.md
related_adrs: [101, 144, 170]
related_us: [US-FIN-008]
smoke: "2026-07-02 — render prod OK biz=1 (Chrome MCP, sessão WR2 Sistemas; lista as 20 contas reais + status boleto/carteira). Antes: 2026-07-01 empty-state sob sessão matriz biz=0."
related_prototype: prototipo-ui/cowork/Wagner/financeiro-contas-bancarias-page.jsx
tier: A
charter_version: 3
---

# Page Charter — /financeiro/contas-bancarias

> **Status:** live. v2 (2026-05-19) — credenciais API saíram daqui pra `/settings/payment-gateways` (PR #1153/#1154 + ADR 0170). Esta tela passa a cuidar SÓ de dados bancários + beneficiário pra boleto CNAB direto.

---

## Mission

Listar contas bancárias do business + permitir configurar dados pra emissão de boleto (banco, agência, carteira, beneficiário) por conta. Credenciais de gateway (Inter, Asaas, C6 etc) NÃO ficam aqui — vivem em `/settings/payment-gateways` e referenciam a conta via FK `payment_gateway_credentials.conta_bancaria_id`.

---

## Goals — Features (faz)

- Listar accounts com beneficiário + carteira + status
- Badge contextual do DS: "Faltam dados" | "Boleto desligado" | "Falta configurar em Gateways" | "Ativo · Carteira X" (UC-CTB-01). "Ativo" exige credencial ativa em Gateways ligada à conta (`gateway_configurado` no payload) — a emissão lê só de lá.
- Painel "Configurar boleto" avisa que a emissão usa os dados de Gateways de pagamento e leva até lá (2026-12-11).
- Sheet "Configurar boleto" pra editar dados bancários da conta (`ConfigurarBoletoSheet`)
- Suporta bancos CNAB tradicionais (BB, Caixa, Sicoob, Inter etc) + conta virtual PJ (Asaas)
- Link rápido pro cadastro de credenciais em `/settings/payment-gateways`
- Tela única de contas (decisão [W] 2026-10-27, opção A): Nova conta, Editar conta, Encerrar e Reativar pelos endpoints do `ContaBancariaController` (UC-CTB-05..11), com tipo · subtipo, saldo formatado pelo servidor e filtro Ativa/Encerrada
- Conta criada só com o nome já serve para receber e pagar: a linha em `fin_contas_bancarias` nasce junto, sem boleto (UC-CTB-19)
- Lista e tipos de conta por `Inertia::defer`, com esqueleto na tabela; vazio com ação ("Cadastrar a primeira conta" · "Ver contas ativas") — UC-CTB-16
- Painéis (Nova/Editar conta, Configurar/Editar boleto) com título + descrição, rótulo ligado, erro junto do campo e anunciado, "Salvando…" e foco devolvido ao botão que abriu — UC-CTB-17
- Multi-tenant: `business_id` global scope

---

## Non-Goals — Features (NÃO faz)

- ❌ Cadastrar/editar credencial API de gateway (vai em `/settings/payment-gateways`)
- ❌ Persistir `client_secret` / certificado mTLS / API token (foi removido em 2026-05-19; cofre vive em `payment_gateway_credentials`)
- ~~❌ Criação de conta nova nesta tela (vem do flow de cadastro UltimatePOS)~~ — **revogado pela decisão [W] 2026-10-27 (opção A)**: o cadastro das contas do núcleo passa para esta tela (#10046 backend, v3 a tela)
- ❌ Somar saldos, total ou KPIs de saldo (decisão [W] pendente — a tela só mostra `saldo_texto` do servidor)
- ❌ Sincronizar saldo direto desta tela (`/financeiro/extrato/{id}` faz)
- ❌ Emitir boleto avulso aqui (vai pra outras telas do RB/Cobrança)
- ❌ Configurar webhook (admin separado)
- ❌ Teste de conectividade gateway (botão "Testar" fica em Settings)

---

## UX Targets

- p95 first-paint < 1000ms
- 0 erros JS console
- Cabe em 1280px sem scroll horizontal
- StatusBadge usa cores semânticas (amber=warning, emerald=ok)
- Sheet `ConfigurarBoletoSheet` carrega <300ms
- Subtítulo deixa claro que credenciais vivem em outro lugar (link direto)

---

## UX Anti-patterns

- ❌ Confirmação dupla pra abrir Sheet (low-risk, 1 click suficiente)
- ❌ Modal sobre Sheet (anti-stack)
- ❌ Status text-only (sempre badge com cor)
- ❌ Mostrar nome do gateway aqui (info pertence a `/settings/payment-gateways`)

---

## Automation Hooks

- Endpoint controller carrega accounts + bancos_suportados (CNAB BANCO_MAP + Asaas 274)
- `ConfigurarBoletoSheet` faz POST em `/financeiro/contas-bancarias/{id}` (upsert)
- Validação dados beneficiário no save (CEP, UF, etc)

---

## Automation Anti-hooks

- ❌ Não dispara teste de credencial gateway no abrir (gateway vive em `/settings/payment-gateways`)
- ❌ Não emite boletos ao salvar (config-only)
- ❌ Não acessa contas de outro `business_id`
- ❌ Não persiste credencial em plain text (responsabilidade movida pra módulo PaymentGateway)
- ❌ Não chama driver Inter/Asaas/C6 daqui

---

## Métricas vivas (Pest GUARD)

> Corrigido em 2026-12-10: os nomes `FinanceiroContasBancariasCharterTest::*` que estavam aqui nunca existiram (âncora podre apontada no `casos.md` em 2026-08-17). As provas reais:

- `Modules/Financeiro/Tests/Feature/ContaBancariaIndexTest.php` — UC-CTB-01 (render + lista adiada)
- `Modules/Financeiro/Tests/Feature/UpsertContaBancariaRequestTest.php` — UC-CTB-02 (validação do boleto)
- `tests/Feature/Configuracoes/ContasNoFinanceiroContratoTest.php` — UC-CTB-05..11 (Tier 0 98×99, saldo por dois caminhos)
- `tests/js/financeiro-contas-categorias-paineis.test.tsx` — UC-CTB-16/17 (eixo cliente)
- Pendente: teste que poste campo `gateway_*` e prove o descarte ([BACKLOG] no `casos.md`)

---

## Histórico

| Data | Autor | Mudança |
|---|---|---|
| 2026-05-07 | Opus + Wagner | Stub criado em S6 F1. Detalhamento Pest GUARD pendente F1.5. |
| 2026-05-19 | Opus + Wagner | v2 — removidos campos gateway_* (credencial API). PaymentGateway extraído (ADR 0170). FK canon agora é `payment_gateway_credentials.conta_bancaria_id` (PR #1154). Tela passa a ser CNAB-only + beneficiário. |
| 2026-07-20 | Claude + Wagner | Piloto migração PT (US-COPI-146): saiu da ilha `.fin-cowork`/`.fin-curadoria`/`.vendas-aplus` → layout via tokens do tema global (`.cockpit`); botão "Nova conta" `oklch` inline → `<Button variant="default">` (roxo canon 295 por token, dark-aware). Config-only, zero mudança de comportamento. Conteúdo já usava tokens shadcn. |
| 2026-11-03 | Claude + Wagner | v3 — tela única de contas (decisão [W] 2026-10-27, opção A; forma do protótipo `financeiro-contas-bancarias-page.jsx`): lista com tipo · subtipo, saldo do servidor e filtro Ativa/Encerrada; menu da linha com Editar conta, Configurar/Editar boleto e Encerrar/Reativar; painel Nova/Editar conta. "Tipos de conta" fica para outro PR. |
| 2026-12-10 | Claude (QA de tela) | Lista/tipos por `Inertia::defer` + esqueleto; vazio com ação; banco pelo nome; badges do DS; colunas que cedem abaixo de 768px; painéis com erro ligado e anunciado, foco devolvido; "Nova conta" pelo `PageHeaderPrimary`. Métricas vivas apontam para os testes reais. Nada muda no que é salvo nem na validação. |
| 2026-12-11 | Claude | Badge "Ativo" passa a exigir credencial ativa em Gateways ligada à conta (novo "Falta configurar em Gateways"); payload ganha só o booleano `gateway_configurado` (nome do gateway segue fora desta tela, anti-hook mantido); aviso no painel de boleto apontando a `/settings/payment-gateways`. Nada muda no que é salvo. |
