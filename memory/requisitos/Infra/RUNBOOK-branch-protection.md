---
id: requisitos-infra-runbook-branch-protection
title: "Branch protection main — required checks + janela de force-push segura"
owner: "W"
status: "ativo"
last_validated: "2026-07-02"
preconditions:
  - "gh autenticado com admin no repo (Wagner)"
  - "governance/required-checks-baseline.json atualizado (fonte única dos 23+ contexts)"
steps:
  - "Aplicar/alterar protection: §Como aplicar (payload SEMPRE via --input arquivo UTF-8 sem BOM)"
  - "Janela de force-push (history rewrite): §Janela de force-push + restauração segura"
  - "Validar pós-PUT: node scripts/governance/protection-drift.mjs (byte-compare vs baseline)"
---

# RUNBOOK — Branch protection com required checks (US-INFRA-011)

> **Status:** receita Wagner-only (aprovação UI/API)
> **Branch alvo:** `main` (e `6.7-react` legacy)
> **Decisão:** [ADR 0094](../../decisions/0094-constituicao-v2-7-camadas-8-principios.md) governance · [ADR 0095](../../decisions/0095-skills-tiers-convencao-interna.md) lifecycle
>
> ⚠️ **ATUALIZAÇÃO 2026-07-02:** os exemplos históricos abaixo (era US-INFRA-011) mostram `contexts: ["ADR frontmatter"]` — **NÃO copie esse payload hoje.** A lista canônica vive em [`governance/required-checks-baseline.json`](../../../governance/required-checks-baseline.json) (23 classic + rulesets, ADR 0275 §5). Re-postar a protection com lista menor = demoção em massa (o sentinela `protection-drift` acusa 🔴). E **NUNCA** monte o payload inline no shell Windows — ver §Janela de force-push (incidente mojibake 2026-07-02).

## O quê

Configurar GitHub Branch Protection em `main` exigindo:

1. **Status checks obrigatórios** antes de merge:
   - `ADR frontmatter` (workflow `.github/workflows/adr-lint.yml`)
   - `Quick Sync` (deploy validator) — se houver
   - `mwart-gate` (workflow `.github/workflows/mwart-gate.yml`) — opcional Tier 2

2. **Required reviewers** ≥ 1 (Wagner aprova PRs do time)

3. **Linear history** habilitado (squash-only)

4. **No force push** em `main`

## Por que

US-INFRA-011 (CYCLE-03 p0): hoje qualquer PR pode mergear sem ADR-lint passar — alguém edita `memory/decisions/*.md` com frontmatter quebrado, mergeia, MCP server falha em sync próximo. Detectar em CI **antes** do merge resolve.

## Como aplicar

### Opção A — GitHub UI (recomendado pra primeira vez)

1. Settings → Branches → Add branch protection rule
2. Branch name pattern: `main`
3. Marcar:
   - ☑ **Require a pull request before merging**
   - ☑ **Require approvals** → 1
   - ☑ **Require status checks to pass before merging**
   - Search box: digitar `ADR frontmatter` → selecionar
   - Adicionar outros: `Quick Sync` (se existir), `mwart-gate`
   - ☑ **Require branches to be up to date before merging**
   - ☑ **Require linear history**
   - ☑ **Do not allow bypassing the above settings**
4. Save

Repetir pro branch `6.7-react`.

### Opção B — gh API (1 comando, audit-loggable)

```bash
# Em D:\oimpresso.com
gh api -X PUT repos/wagnerra23/oimpresso.com/branches/main/protection \
  --input - <<'EOF'
{
  "required_status_checks": {
    "strict": true,
    "contexts": ["ADR frontmatter"]
  },
  "enforce_admins": false,
  "required_pull_request_reviews": {
    "required_approving_review_count": 1,
    "dismiss_stale_reviews": true
  },
  "restrictions": null,
  "required_linear_history": true,
  "allow_force_pushes": false,
  "allow_deletions": false
}
EOF
```

> ⚠️ `enforce_admins: false` permite Wagner mergear emergência. Para **enforce total**, mudar pra `true` (Wagner também precisa aprovar próprio PR).

### Verificar pós-aplicação

```bash
gh api repos/wagnerra23/oimpresso.com/branches/main/protection --jq .required_status_checks
# Esperado: {"strict":true,"contexts":["ADR frontmatter"]}
```

## Janela de force-push + restauração segura (history rewrite)

> Fluxo usado nos rewrites de `main` (BRL 2026-06-08 · CNPJ 2026-07-02). **Origem desta seção:** incidente 2026-07-02 ~11:22–11:59 UTC — na restauração, os 23 contexts foram re-postados com payload inline pelo shell Windows → double-encoding UTF-8 (`PHPStan / Larastan Â· ratchet vs baseline`, `ConstituiÃ§Ã£o`) → os 10 contexts não-ASCII nunca eram satisfeitos → **todo merge em main deadlockado** (`mergeStateStatus BLOCKED` com 54/54 checks verdes). Regra Tier 0 em [`memory/proibicoes.md` §Ambiente](../../proibicoes.md).

Pré-requisitos: aprovação explícita Wagner (R10) + PRs abertos catalogados (vão precisar de rebase pós-rewrite).

1. **Snapshot do estado vivo ANTES de abrir a janela** (prova + material de restauração):
   ```bash
   gh api repos/wagnerra23/oimpresso.com/branches/main/protection > protection-snapshot.json
   node scripts/governance/protection-drift.mjs   # deve estar 🟢 antes de mexer
   ```
2. **Abrir a janela** — remover a protection (DELETE) OU só habilitar force-push, conforme o caso:
   ```bash
   gh api -X DELETE repos/wagnerra23/oimpresso.com/branches/main/protection
   ```
3. **Force-push** sempre `--force-with-lease` amarrado no SHA esperado (se main avançar durante a operação — sessão paralela — a lease rejeita; refazer do clone fresco, NUNCA `--force` cru).
4. **Restaurar a protection — payload SEMPRE via arquivo, NUNCA inline:**
   ```bash
   # Gerar o body a partir do baseline canônico (UTF-8 SEM BOM — io.open já grava assim):
   python -c "
   import json, io
   b = json.load(io.open('governance/required-checks-baseline.json', encoding='utf-8'))
   body = {'strict': True, 'contexts': b['classic_protection']['contexts']}
   io.open('/tmp/contexts.json','w',encoding='utf-8').write(json.dumps(body, ensure_ascii=False))
   "
   gh api -X PUT repos/wagnerra23/oimpresso.com/branches/main/protection/required_status_checks --input /tmp/contexts.json
   # (ou o PUT completo de .../protection com o protection-snapshot.json do passo 1 como base — também via --input)
   ```
   ⛔ **PROIBIDO:** `-f contexts[]=...`, heredoc no PowerShell/cmd, ou qualquer JSON montado inline pelo shell Windows — PS 5.1/cmd re-encodam não-ASCII e o GitHub grava mojibake. Vale pra QUALQUER endpoint que receba nome de check (`·` U+00B7 está em 8 dos 23 contexts).
5. **Validar por BYTES, não por contagem** — GET mostrando "23 contexts" NÃO prova nada (mojibake preserva a contagem):
   ```bash
   node scripts/governance/protection-drift.mjs   # 🟢 obrigatório; 🔴 MOJIBAKE aponta o par torto→esperado + reparo
   ```
   Conferir também `enforce_admins`, `required_linear_history` e `allow_force_pushes: false` de volta (diff do GET vs snapshot do passo 1).
6. **Registrar** (Regra Primária "mexeu, registra"): session log com janela aberta/fechada + SHAs velho→novo + PRs que precisam rebase.

## Promoção de check a required — os PRs JÁ ABERTOS

> **Origem: incidente 2026-08-05 → 08-08 (2 dias de deadlock).** O commit `9199a82a12f`
> ([#5318](https://github.com/wagnerra23/oimpresso.com/pull/5318), ADR 0370) removeu o `paths:`
> de `module-surface.yml`/`catalog-graph.yml` **e** promoveu 3 jobs deles a required **no mesmo
> commit**. PRs abertos antes tiveram os check-runs computados quando ainda havia filtro de path —
> os jobs **não nasceram naquele SHA** — e passaram a ser exigidos. Resultado: `Expected — waiting
> for status` permanente em 4 PRs (o mais velho havia 8 dias). Lápide em
> [`proibicoes.md` §5](../../proibicoes.md).

**A regra:** promover check a required **mexendo no `name:` do job ou no gatilho** (`paths:`,
`branches:`, `on:`) deixa órfão todo PR aberto cuja branch ainda carrega o workflow antigo. O
vetor não é o `paths:` — é a **divergência entre o workflow que a branch carrega e o context que
a proteção exige**.

### Antes do flip: o `types:` precisa ter `synchronize`

> **Origem: #6622 (2026-09-03).** A sessão *"Fila do CI: o gargalo era o teto de 20 jobs
> simultâneos"* tirou `synchronize` de 68 workflows advisory (`types: [opened, reopened,
> ready_for_review]`) para cortar 49% do volume de jobs por push. Decisão medida e correta —
> **ela não se toca**. Mas ela criou uma segunda condição de alcançabilidade para required, e
> um advisory promovido sem reinserir `synchronize` trava o repo.

Um check cujo `types:` omite `synchronize` nasce quando o PR **abre** e nunca mais. A branch
protection avalia o **head SHA**: no segundo push o check-run não existe naquele SHA, e o PR
fica `BLOCKED` com **0 falhas e 0 pendentes** — a mesma assinatura de 2026-07-02, por outra
porta. É a única das 4 formas de "required que não nasce" que **passa no PR recém-aberto**,
então não aparece em teste manual de um push só.

**Antes de promover qualquer advisory, confira o `types:` do workflow dono e acrescente
`synchronize` no MESMO PR do flip.** Medido em `main` 2026-09-08: **69** workflows estão
nessa condição (todos advisory hoje, **0 required** — o gate abaixo garante que continue assim).

```bash
node scripts/governance/required-always-run.mjs   # 4 eixos, incl. `types:` sem synchronize
```

**No MESMO PR da promoção**, atualize os PRs abertos:

```bash
for p in $(gh pr list --state open --limit 100 --json number --jq '.[].number'); do gh pr update-branch "$p"; done
```

`gh pr update-branch` traz o base para a branch, e só então o workflow novo roda e o check nasce
com o nome novo. **`workflow_dispatch` NÃO resolve** — o dispatch usa o arquivo da *branch*, então
o check nasce com o nome *antigo* (medido: `catalog.json == SCOPEs + Classes B (advisory)` em vez
de `catalog.json == SCOPEs + Classes B`). PR em conflito (`mergeable_state: dirty`) não aceita
`update-branch`: resolver o conflito primeiro.

**Diagnóstico (o sintoma engana):** PR `BLOCKED` com **0 falhas e 0 pendentes** é a assinatura de
required que nunca nasce — não é fila e não é teste vermelho.

```bash
# quais required faltam no head de um PR (união classic + rulesets — são 41, não 40)
gh api repos/:owner/:repo/branches/main/protection --jq '.required_status_checks.contexts[]' > /tmp/req.txt
for r in $(gh api repos/:owner/:repo/rulesets --jq '.[].id'); do
  gh api "repos/:owner/:repo/rulesets/$r" --jq '.rules[]?|select(.type=="required_status_checks")|.parameters.required_status_checks[]?.context'
done >> /tmp/req.txt
S=$(gh api repos/:owner/:repo/pulls/<N> --jq '.head.sha')
gh api --paginate "repos/:owner/:repo/commits/$S/check-runs?per_page=100" --jq '.check_runs[].name' | sort -u > /tmp/have.txt
comm -23 <(sort -u /tmp/req.txt) /tmp/have.txt   # <- o que falta e nunca vai nascer
```

### Depois do flip: regenerar os ÍNDICES DERIVADOS do baseline

> **Origem: 2026-08-08, o flip de `Required always-run`.** Segui esta receita à risca —
> snapshot → PUT aditivo → `protection-drift` **🟢** — e mesmo assim havia drift, **em outro
> arquivo**: o `governance script tests` saiu vermelho no próprio PR do flip, no step
> `Hooks manifest em dia`. O `protection-drift` compara **baseline ↔ vivo**; ele não sabe que
> outros artefatos **derivam** do baseline.

Alterar `governance/required-checks-baseline.json` deixa stale, no mesmo instante, todo índice
gerado que **embute a contagem/lista de required**. Medido caso a caso após o flip 40→41:

| artefato | derivado? | precisa ação manual? |
|---|---|---|
| `.claude/hooks/_HOOKS-INDEX.md` | **sim** — embute `Gates CI no baseline: **N** classic` + a lista | **SIM** — `node scripts/governance/hooks-manifest-generate.mjs --write` |
| `PAINEL-SISTEMA.md` · `Jana/ARCHITECTURE.md` · `ONBOARDING-AGENTE-GERADO.md` | sim (`system-map.mjs`) | **não** — o job `schedule` regenera diário (medido `schedule/success`); ficar stale entre refreshes é o desenho |
| `memory/reference/MAQUINAS-INVENTARIO.md` | não depende do baseline | não (medido `--check` rc=0 após o flip) |

**No MESMO PR que reconcilia o baseline:**

```bash
node scripts/governance/hooks-manifest-generate.mjs --write
node scripts/governance/hooks-manifest-generate.mjs --check   # rc=0 obrigatório
```

⚠️ **Armadilha de diagnóstico — o controle não pode conter o tratamento.** Ao investigar esse
vermelho, rodei o `--check` em `origin/main` e concluí *"pré-existente, não é meu"*. **Errado:**
o `main` já continha o merge do flip. O controle correto é o commit **anterior ao flip**
(`<sha-do-flip>~1`), e aí o veredito inverte — `rc=0` antes, `rc=1` depois. Vale pra qualquer
"isso já era assim?" logo após mergear: se o seu commit já está no `main`, `main` **não** é
controle (família **LC-08**).

⚠️ **O `Governance Gate` vive em ruleset, não na proteção clássica.** Ler só
`branches/main/protection` devolve **40** contexts e esconde o 41º — quem inventariar por ali
conclui "não é required" e mergeia num deadlock. A fonte única segue sendo
[`governance/required-checks-baseline.json`](../../../governance/required-checks-baseline.json),
que tem as **duas** chaves (`classic_protection.contexts` **e** `rulesets.contexts`).

**O que `required-always-run.mjs` cobre — e o que não:** ele valida o **main** (*"todo required
nasce em PR novo?"*) e dava **verde** durante todo o incidente, corretamente. Ele **não** verifica
se PRs já abertos conseguem satisfazer um check recém-promovido. Esse eixo é humano, por ora.

## Risco / rollback

- **Risco:** PRs em andamento ficam bloqueadas até ADR-lint workflow rodar com sucesso
- **Mitigação:** rodar Opção B fora de hora-pico; se quebrar, mesmo comando com `"contexts": []` desativa required checks sem remover proteção

## Critério de aceitação US-INFRA-011

- [ ] `gh api .../protection --jq .required_status_checks.contexts` inclui `"ADR frontmatter"`
- [ ] PR de teste com frontmatter ADR quebrado → merge bloqueado até fix
- [ ] PR de teste com frontmatter ADR válido → workflow verde + merge habilitado

## Quem faz

**Wagner** (decisão + aplicação). Claude pode ajudar com Opção B se Wagner autorizar `gh api PUT` direto.

## Referências

- Workflow: `.github/workflows/adr-lint.yml`
- Validador: `tests/Feature/Memory/AdrFrontmatterLinterTest.php`
- Schema: `memory/decisions/_schema.json`

## Histórico movido do proibicoes.md (2026-12-10)

> Texto integral do bullet que estava em `memory/proibicoes.md` até 2026-12-10, movido sem alteração quando o bullet foi encurtado para caber no boot de sessão (P2 do diagnóstico `memory/sessions/2026-12-10-diagnostico-contexto-boot.md`). Os alvos dos links foram recalculados para a pasta deste arquivo; o texto não mudou. É fato datado: não reflete o estado de hoje.

- ⛔ **NUNCA re-postar branch protection / `required_status_checks/contexts` com payload JSON inline no shell Windows** (PowerShell 5.1/cmd.exe re-encodam não-ASCII → nomes chegam ao GitHub com double-encoding UTF-8 mojibake). Catalogado 2026-07-02 (~11:22–11:59 UTC): os 23 required contexts de `main` foram re-postados com mojibake (ex: `PHPStan / Larastan Â· ratchet vs baseline`, `ConstituiÃ§Ã£o`) durante restauração de protection pós-rewrite — os 10 contexts com não-ASCII (`·` U+00B7, `ç`, `ã`, `⇔`) nunca eram satisfeitos por check-run nenhum → **TODO merge em main deadlockado** (`mergeStateStatus BLOCKED` com 54/54 checks verdes). **Caminho canônico:** gerar arquivo UTF-8 **sem BOM** com os nomes lidos de [`governance/required-checks-baseline.json`](../../../governance/required-checks-baseline.json) e passar via `gh api --input <arquivo>` — NUNCA `-f`/`-F`/heredoc inline pelo shell. **Validação pós-PUT obrigatória:** `node scripts/governance/protection-drift.mjs` (compara os nomes string-exata vs baseline e diagnostica par mojibake `missing`↔`extra`) — contagem "23 contexts" via GET NÃO prova nada (o mojibake mantém a contagem). Mesma família: "execSync no Windows=cmd.exe quebra `--jq`", "red-lock por nome torto incl. `·` U+00B7" ([handoff 2026-06-30](../../handoffs/2026-06-30-1715-tier0-anchor-gates-armados-required.md)) e a lição BOM acima. Receita completa da janela force-push→restauração em [`memory/requisitos/Infra/RUNBOOK-branch-protection.md`](RUNBOOK-branch-protection.md) §Janela de force-push
