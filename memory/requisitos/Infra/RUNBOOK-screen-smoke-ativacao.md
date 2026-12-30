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

## 3b. Tela alterada sem rota em `routes.json` (NÃO MEDIDO)

| Telas alteradas no deploy | O que o smoke abre | Job |
|---|---|---|
| todas com rota | todas, mais as `nav_critical` | conforme o veredito |
| parte com rota, parte sem | as que têm rota, mais as `nav_critical` | **vermelho**: o resumo traz o veredito das medidas e a lista das NÃO MEDIDAS |
| nenhuma com rota | nada | **vermelho**, NÃO MEDIDO |

O vermelho por tela sem rota é proposital (fail-closed do #7648). Até 30/12/2026 uma única tela sem rota impedia abrir também as que tinham. Teste: `node scripts/screen-smoke/smoke-diff-misto.test.mjs`.

**Medição (26 a 30/12/2026, logs do GitHub):** o passo executou 25 vezes. Uma abriu a lista inteira (`routes.json` ou o workflow mudou) e 24 pararam em NÃO MEDIDO. Nessas 24 houve 155 arquivos distintos sem rota: 80 telas e 75 componentes (`_components/`, `_shared/`, `_drawer/` etc.), que não têm URL própria. Em 6 das 24 havia tela com rota que deixou de ser aberta.

**Antes de incluir uma rota, confira duas coisas:**

1. Ela existe em produção: `php artisan route:list --method=GET --json` (só leitura).
2. A conta do smoke consegue abri-la (depende do pacote e da permissão da empresa de teste dela). Rota existir não basta: no run 52805404333, 16 das 42 rotas da lista deram QUEBRADO porque responderam 403 (15) ou 404 (1) a essa conta. Uma rota assim troca um NÃO MEDIDO honesto por uma acusação falsa de tela quebrada.

O job `smoke` tem teto de 20 minutos. As 42 rotas levaram cerca de 8 min 30 s em 30/12/2026.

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

## 4c. O passo de bundle passou e o smoke não rodou (NÃO MEDIDO)

O job espera runner de minutos a horas. Quando chega ao passo "Aguardar produção servir o build deste deploy", produção pode já estar num deploy mais novo. A sonda separa os casos:

| O que a sonda viu | Saída | Passo | Smoke |
|---|---|---|---|
| `/login` serve o bundle deste deploy | 0 | verde | roda |
| outro bundle, e um deploy mais novo concluiu com sucesso | 3 | sem vermelho, com aviso | **não roda: NÃO MEDIDO** |
| outro bundle, e nenhum deploy mais novo concluiu com sucesso | 1 | vermelho, "Bundle antigo em produção" | não roda |
| não deu para saber (artefato `vite-build` ausente, produção ou API do GitHub sem resposta, deploy mais novo ainda em andamento) | 2 | vermelho, "NÃO MEDIDO" | não roda |

**Job verde com o aviso "Smoke NÃO MEDIDO" não é smoke verde.** O resumo do job diz qual deploy substituiu este e qual bundle estava no ar.

- **Telas dos clientes vivos:** quem mede é o smoke do deploy mais novo, que abre o mesmo conjunto.
- **Smoke visual:** as telas alteradas no deploy substituído ficam sem medição, porque o smoke seguinte cobre só o diff dele. Para medir à mão, o disparo da §3 sem `-f rota=...` abre todas as rotas da lista.

"Deploy mais novo" = run de `deploy.yml` com número maior que o do deploy que disparou o smoke, `completed` e `success`. A pergunta vai ao GitHub por duas vias (listagem do workflow e consulta por commit); o vermelho de "bundle antigo" só sai com as duas completas e sem nenhum deploy mais novo.

A sonda não confere se o bundle no ar é o do deploy mais novo. O deploy completo confere o dele ao publicar (linhas ESPERADO e SERVIDO do log), mas o sync leve termina `success` sem publicar bundle. Por isso a saída 3 é NÃO MEDIDO, e não "produção está à frente". Se produção estiver mesmo para trás, quem acusa é o smoke do deploy mais novo: ele não tem sucessor e cai na saída 1.

A sonda sai com 3 na primeira resposta que traz outro bundle. Página de manutenção (HTTP 503, sem bundle) não conta como outro bundle: ela segue esperando, porque deploys seguidos que não mexem no front têm o mesmo bundle e o deste deploy pode voltar ao ar. Se voltar, o smoke roda.

Medição que motivou (28 a 30/12/2026): 184 runs do workflow, 26 falhas deste passo. Nas 26 o bundle no ar era o de um deploy de número maior (linha ESPERADO do log de cada deploy), e em 25 já havia um concluído com sucesso antes da primeira tentativa. Teste: `node scripts/screen-smoke/aguardar-bundle-live.test.mjs`.

---

## 5. Pegadinhas

- ⛔ **Credencial biz=1/biz=4** em SMOKE_PROD_USER/PASS → vazamento BRL/PII Tier 0 (artifact + OpenAI). Só **biz=99 fake**.
- 🟠 **tsx→rota não é 1:1** → o smoke cobre um conjunto CURADO (routes.json), priorizando rotas cujo `source` mudou. Expandir routes.json conforme telas críticas.
- 🟢 **#7 race, eixo bundle** (fechado em 2026-09-29, emendado em 2026-12-30): antes do smoke, o passo "Aguardar produção servir o build deste deploy" confere que o `/login` serve o `app-*.js` do build deste deploy ([`aguardar-bundle-live.mjs`](../../../scripts/screen-smoke/aguardar-bundle-live.mjs)). Como ler o resultado: §4c.
- 🟠 **#7 race, eixo PHP** (aberto): bundle no ar não prova que o OPcache recarregou o PHP. O smoke é de render, e render sai do bundle.
- ⚠️ Ao validar de verdade, atualizar `last_validated` + `status: ativo` e registrar o que funcionou.

---

## 6. Cross-refs

- [ADR 0164](../../decisions/0164-screen-review-pdca-tela-smoke-pos-merge.md) — PDCA fase C (§3 browser-MCP-CT100 superseded por este mecanismo; emenda append-only é follow-up)
- [`.github/workflows/screen-smoke-after-merge.yml`](../../../.github/workflows/screen-smoke-after-merge.yml)
- [`scripts/screen-smoke/smoke.mjs`](../../../scripts/screen-smoke/smoke.mjs) · [`routes.json`](../../../scripts/screen-smoke/routes.json) · [`aguardar-bundle-live.mjs`](../../../scripts/screen-smoke/aguardar-bundle-live.mjs)
- [feedback-deploy-smoke-browser-obrigatorio §6](../../reference/feedback-deploy-smoke-browser-obrigatorio.md)
