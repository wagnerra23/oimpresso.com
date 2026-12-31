---
paths:
  - ".htaccess"
  - "public/.htaccess"
  - "app/Http/Middleware/**"
  - "app/Http/Kernel.php"
  - "app/Providers/**"
  - "routes/**"
  - "Modules/**/Routes/**"
  - "bootstrap/app.php"
  - "resources/js/Pages/**"
  - "Modules/**/Resources/js/**"
---

<!-- GERADO por scripts/governance/sec5-derive.mjs --write — NÃO EDITE. Fonte: memory/proibicoes.md (ADR 0512). -->

## Claim sem evidência (Tier 0 — 6ª camada Governance, sessão 2026-05-17)

> Catalogado após 3 PRs em cascata em 17/mai/2026 ([#1024](https://github.com/wagnerra23/oimpresso.com/pull/1024) → [#1026](https://github.com/wagnerra23/oimpresso.com/pull/1026) → [#1028](https://github.com/wagnerra23/oimpresso.com/pull/1028)) onde Claude declarou "funcionando" sem `curl -sv` em prod. Pesquisa estado-da-arte 2025-2026 (session log purgado na auditoria de memória 2026-06-07 — o conhecimento sobrevive neste parágrafo) identificou pattern canônico Anthropic Mar 2026 (Default-FAIL + Evidence Opening + Sprint Contract upfront).

- ⛔ **"✅ funcionando"** / **"smoke OK"** / **"deploy ok"** / **"está rodando"** SEM cole literal de `curl -sv URL 2>&1 | grep '^< HTTP'` mostrando status code esperado — banido. Status code de cada hop literal, não consequência observável compatível (ex: `redirects=1, final=/login` não distingue 301 do 302).
- ⛔ **`Request::create()` em Pest** como prova de comportamento prod em middleware que olha `path()` — em prod o Symfony strip `SCRIPT_NAME` (`/public/index.php`), test com `Request::create()` não tem SCRIPT_NAME. Use `getRequestUri()` em código, e teste real via `curl -sv` pós-deploy.
- ⛔ **"Pest verde + smoke local Herd"** declarado como "funciona em prod" — Herd (nginx) ignora `.htaccess`, não reproduz LiteSpeed quirks, OPcache validate_timestamps, LSCache. Sempre validar em `https://oimpresso.com/...` real após deploy SSH.
- ⛔ **PR que modifica runtime crítico SEM seção `## Infra Contract` no body** — `.htaccess`, `app/Http/Middleware/`, `app/Http/Kernel.php`, `routes/`, `app/Providers/*ServiceProvider.php`, `bootstrap/app.php` exigem seção obrigatória com (1) happy path curl + status esperado literal, (2) regression adjacent 2-3 rotas, (3) environment delta explícito. CI workflow `infra-contract-required.yml` bloqueia merge. Template canon: [memory/templates/INFRA-CONTRACT.md](../../memory/templates/INFRA-CONTRACT.md).
- ⛔ **Hook `block-claim-without-evidence.mjs` PreToolUse Bash matcher** (Node cross-plataforma — ex-.ps1; advisory desde [ADR 0224](../../memory/decisions/0224-hooks-block-vs-advisory-claude-4.8-aware.md), gate real = CI `infra-contract-required.yml`) — avisa `gh pr create`/`gh pr merge --admin`/`git push` em branch que toca infra crítica sem evidência curl/HTTP em PR body, últimos 5 commits, ou `.claude/run/curl-evidence-*.txt` <30min. Escape valve: `<!-- evidence-override: <razão> -->` em PR body, ou `# evidence-override: <razão>` em commit message, ou `$env:OIMPRESSO_EVIDENCE_OVERRIDE='1'` (Tier 0 Wagner emergência).
- ⛔ **Cobertura de 1 caso só** em validação — sempre incluir 2-3 regression adjacent (rotas similares que NÃO devem mudar) pra detectar regressão.
- ⛔ **APÓS qualquer merge de PR que mexa em UI** (`resources/js/Pages/**/*.tsx` · `resources/js/Components/**/*.tsx` · `resources/css/*.css` · `.blade.php` ou Inertia render) — Claude **OBRIGATORIAMENTE** abre Chrome MCP + screenshot + relata o que viu **ANTES de declarar "pronto"/"deployed"/"funcionando"**. **Sem screenshot post-deploy = não está pronto**. Wagner regra reincidente Tier 0: *"sempre estou tendo que fazer isso, os metodos de memória ainda não estão sendo garantidos"* — após `feedback-brave-mcp-primeiro-sempre.md` (instalado 2026-05-15) ter falhado em prevenir 6+ reincidências. Hook bloqueador: [`.claude/hooks/post-merge-ui-smoke-required.mjs`](../hooks/post-merge-ui-smoke-required.mjs) (Node cross-plataforma — ex-.ps1) detecta `gh pr merge` em PR que tocou UI files e bloqueia próximas declarações `"pronto|deployed|funcionando|ao vivo|live em prod"` no chat até detectar uso de `mcp__computer-use__screenshot` ou `mcp__Claude_in_Chrome__*` nos últimos 5min. Escape: pra mudança backend-only OR docs, mencionar `<!-- no-ui-smoke: <razão> -->` no PR body. Skill pareada (Tier B): [`smoke-prod-evidence`](../skills/smoke-prod-evidence/SKILL.md).

Skill pareada (cultural, Tier B auto-trigger): [`.claude/skills/smoke-prod-evidence/SKILL.md`](../skills/smoke-prod-evidence/SKILL.md).
