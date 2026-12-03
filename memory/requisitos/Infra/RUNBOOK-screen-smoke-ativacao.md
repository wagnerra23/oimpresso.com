---
id: requisitos-infra-runbook-screen-smoke-ativacao
title: "Ativar o smoke visual pós-deploy (Playwright + OpenAI, runner GitHub)"
module: Governance
owner: W
status: rascunho
last_validated: "2026-07-08"
preconditions:
  - "Admin no repo GitHub wagnerra23/oimpresso.com (secrets + variable)"
  - "Workflow screen-smoke-after-merge.yml em main (mecanismo Playwright+OpenAI)"
  - "Conta biz=99 FAKE read-only no ERP (pra smoke de telas auth sem vazar PII/BRL)"
steps:
  - "1. Confirmar secret OPENAI_API_KEY (já existe — RAGAS)"
  - "2. (telas auth) gh secret set SMOKE_PROD_USER / SMOKE_PROD_PASS = conta biz=99 FAKE"
  - "3. POR ÚLTIMO: gh variable set SCREEN_SMOKE_ENABLED --body true"
  - "4. Smoke de fumaça via workflow_dispatch + validar review PR"
related_adrs: [0164-screen-review-pdca-tela-smoke-pos-merge, 0269-deploy-automatico-build-no-runner]
---

# RUNBOOK — Ativar o smoke visual pós-deploy (Playwright + OpenAI)

> **Status:** rascunho — pendente Wagner executar/validar. Criado 2026-07-08.
> **Substitui** o `RUNBOOK-screen-smoke-runner-ct100.md` (removido — a abordagem CT 100 + browser MCP foi trocada por Playwright + OpenAI num runner GitHub, sem infra nova; Wagner 2026-07-08 "use o openai").
> **Workflow:** [`.github/workflows/screen-smoke-after-merge.yml`](../../../.github/workflows/screen-smoke-after-merge.yml) · **motor:** [`scripts/screen-smoke/smoke.mjs`](../../../scripts/screen-smoke/smoke.mjs) · **rotas:** [`scripts/screen-smoke/routes.json`](../../../scripts/screen-smoke/routes.json)

---

## 1. O que roda (sem CT 100, sem secret novo além de login)

Num runner **ubuntu do GitHub**, após o `deploy.yml` concluir:
1. **Playwright headless** (já é dep do repo) navega prod, loga por form, screenshota **1440+1280**, coleta **console errors** + os **4 sinais de render** (título, sem erro JS, conteúdo não-vazio, shell montado).
2. **OpenAI vision** (`gpt-4o-mini`, o `OPENAI_API_KEY` que **já existe**) julga se a tela **renderizou ou está QUEBRADA**.
3. Escreve `<Tela>.review.md` (append round N) + smoke-log + screenshots no artifact.
4. Job `persist` abre um **PR `screen-smoke/review-<run>`** — o **merge pelo Wagner = decisão Act** (ADR 0164 §2.4).
5. Se qualquer tela vier **QUEBRADA**, o job fica **vermelho**.

---

## 2. Ativação (3 passos, o switch por último)

```bash
# 1. Confirmar que o OpenAI já está no repo (deve listar OPENAI_API_KEY):
gh secret list --repo wagnerra23/oimpresso.com | grep OPENAI_API_KEY

# 2. (SÓ pra telas auth) credenciais de uma conta biz=99 FAKE read-only — residual #8.
#    Sem isto, o smoke cobre só /login (público). NUNCA usar sua conta (biz=1) nem
#    cliente (biz=4): screenshots com dados reais/valores R$ vazariam no artifact E
#    na OpenAI (auto-mask não cobre razão social nem BRL — Tier 0 2026-06-08).
gh secret set SMOKE_PROD_USER --repo wagnerra23/oimpresso.com   # cole o usuário biz=99
gh secret set SMOKE_PROD_PASS --repo wagnerra23/oimpresso.com   # cole a senha

# 3. POR ÚLTIMO — o switch deliberado que liga o smoke:
gh variable set SCREEN_SMOKE_ENABLED --body true --repo wagnerra23/oimpresso.com

# (opcional) trocar o modelo de vision (default gpt-4o-mini):
# gh variable set SCREEN_SMOKE_MODEL --body gpt-4o --repo wagnerra23/oimpresso.com
```

---

## 3. Smoke de fumaça (validar end-to-end)

```bash
gh workflow run screen-smoke-after-merge.yml -f rota=Sells/Create --repo wagnerra23/oimpresso.com
gh run watch
```
Esperado: `detect` (should_smoke+infra_ready true) → `smoke` (screenshots + review.md, veredito no step summary) → `persist` abre o PR de review. Validar:
- O PR `screen-smoke/review-<run>` existe com o `review.md` round 1 (`pending-wagner`).
- O artifact `screen-smoke-<run_id>` tem os PNGs **sem PII/BRL** (conferir o escopo biz=99).
- **Act:** editar `decisão: approved` no round e mergear. Um próximo smoke da mesma tela apenda **round 2** (herança append-only).

---

## 4. Desligar / ajustar (sem deploy de código)

- **Pausar:** `gh variable set SCREEN_SMOKE_ENABLED --body false` (ou deletar). Volta a dormente; `detect` emite `::warning::`.
- **Ampliar cobertura:** editar [`scripts/screen-smoke/routes.json`](../../../scripts/screen-smoke/routes.json) (rota + `auth` + `source` do .tsx). É dado, não código.

---

## 4b. Login do smoke falhando ("login FALHOU (ainda em /login)") — PR C1

Medido em 2026-12-02: das 200 últimas execuções do Screen Smoke After Merge (desde 2026-11-29)
nenhuma passou — 173 falharam (no login, com SMOKE_PROD_USER/PASS configurados), 22 foram
puladas e 5 canceladas. As 14 rotas dos clientes ficaram NÃO EXERCIDAS. O PR C1 fez duas coisas:

1. `smoke.mjs` espera a URL sair de `/login` (o POST é Inertia: 409 + navegação) em vez de
   `networkidle`, e registra o **motivo que a tela mostra** quando o login falha (sem usuário/senha).
2. Comando `php artisan smoke:usuario-teste` — diagnostica (só leitura) e, com `--criar`, cria ou
   redefine o usuário **na empresa de teste** (`TEST_BUSINESS_ID`; recusa empresa real).

**Passo a passo para o [W]** (o agente não tem nem inventa credencial):

```bash
# 1) produção, depois do deploy do C1 — diagnóstico (só lê):
php artisan smoke:usuario-teste --usuario=smoke.ci
# 2) se algum item sair [FALHA] (ou o usuário não existir): cria/redefine e mostra a senha UMA vez
php artisan smoke:usuario-teste --usuario=smoke.ci --criar
# 3) grava no GitHub (cole a senha quando pedir; não passe a senha na linha de comando)
gh secret set SMOKE_PROD_USER --body smoke.ci --repo wagnerra23/oimpresso.com
gh secret set SMOKE_PROD_PASS --repo wagnerra23/oimpresso.com
# 4) prova:
gh workflow run screen-smoke-after-merge.yml -f rota=__CLIENTES__ --repo wagnerra23/oimpresso.com
```

Verde = log com `login OK` e as rotas dos clientes EXERCIDAS. Se ainda falhar, o log agora diz o
motivo da tela (ex.: "empresa inativa", "login não permitido").

## 5. Pegadinhas

- ⛔ **Credencial biz=1/biz=4** em SMOKE_PROD_USER/PASS → vazamento BRL/PII Tier 0 (artifact + OpenAI). Só **biz=99 fake**.
- 🟠 **tsx→rota não é 1:1** → o smoke cobre um conjunto CURADO (routes.json), priorizando rotas cujo `source` mudou. Expandir routes.json conforme telas críticas.
- 🟠 **#7 race** — o health gate confirma prod de pé, não que o `DEPLOY_SHA` já está LIVE (LSCache/OPcache). Pode fotografar o build anterior por alguns segundos.
- ⚠️ Ao validar de verdade, atualizar `last_validated` + `status: ativo` e registrar o que funcionou.

---

## 6. Cross-refs

- [ADR 0164](../../decisions/0164-screen-review-pdca-tela-smoke-pos-merge.md) — PDCA fase C (§3 browser-MCP-CT100 superseded por este mecanismo; emenda append-only é follow-up)
- [`.github/workflows/screen-smoke-after-merge.yml`](../../../.github/workflows/screen-smoke-after-merge.yml)
- [`scripts/screen-smoke/smoke.mjs`](../../../scripts/screen-smoke/smoke.mjs) · [`routes.json`](../../../scripts/screen-smoke/routes.json)
- [feedback-deploy-smoke-browser-obrigatorio §6](../../reference/feedback-deploy-smoke-browser-obrigatorio.md)
