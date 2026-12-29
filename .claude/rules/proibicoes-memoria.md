---
paths:
  - "memory/**"
  - ".claude/rules/**"
  - ".claude/skills/**"
---

<!-- GERADO por scripts/governance/sec5-derive.mjs --write — NÃO EDITE. Fonte: memory/proibicoes.md (ADR 0512). -->

## Memória/governança

- ⛔ **ZERO auto-mem privada legada** ([ADR 0061](../../memory/decisions/0061-conhecimento-canonico-git-mcp-zero-automem.md) + [ADR 0131](../../memory/decisions/0131-tiering-memoria-canonico-local-segredo.md)). Hook `block-automem.mjs` (Node cross-plataforma — ex-.ps1) BLOQUEIA `Write/Edit` em `~/.claude/projects/*/memory/*.md`. **Escape valves legítimas (ADR 0131):** (a) `~/.claude/oimpresso-local/**` pra máquina-local pessoal; (b) Vaultwarden pra segredos. Critério: segredo? → Vaultwarden; só seu? → oimpresso-local; time precisa ver? → git canônico
- ⛔ **Não duplicar info entre sistemas.** Git é canônico; MCP é cache governado
- ⛔ **ADRs CANON são append-only — com três exceções, todas por label e por-PR.** Por padrão, NUNCA editar accepted records: criar nova com `supersedes: [N]`. CI `governance-gate.yml` Job 1 (Mecanismo #2 ENFORCEMENT) bloqueia merge de PR que tenha status `M`/`R*` em `memory/decisions/NNNN-*.md` ou `memory/handoffs/*.md`. **As exceções:** `adr-metadata-normalization` libera só frontmatter ([ADR 0257](../../memory/decisions/0257-adr-status-lifecycle-kind-modelo-canonico.md)) · migração legacy→canônico com corpo intacto (ADR 0297) · **`adr-body-edit-W` libera o CORPO, por autorização [W]** ([ADR 0377](../../memory/decisions/0377-append-only-adr-excecao-por-label-emenda-0094.md), Constituição v1.3.0). Todas **fail-closed**: label ausente ⇒ bloqueio normal. E todas liberam **mexer**, nunca **falsificar** — ponteiro que apodreceu se atualiza, afirmação sobre o que era verdade numa data se preserva. ⚠️ **Handoffs não têm exceção.** Localmente o hook `block-memory-drift` também barra e **não lê label** (roda antes de existir PR): escape `OIMPRESSO_MEMORY_OVERRIDE=1`, que ele mesmo documenta. CONSTITUTION editada exige label `constitution-amendment` + `audit-*.md` no mesmo PR (§10.4 Cascade Review). Runbook: [RUNBOOK-governance-gate-ci.md](../../memory/requisitos/Infra/RUNBOOK-governance-gate-ci.md).
- ⛔ **Tasks NÃO em markdown.** Estado vivo via tools MCP (`cycles-active`, `tasks-list`) — CURRENT.md/TASKS.md REMOVIDOS ([ADR 0070](../../memory/decisions/0070-jira-style-task-management-current-md-removed.md))
- ⛔ **NUNCA pular `brief-fetch` no início de sessão** — Tier A bloqueador via skill `brief-first` (custo trivial ~3k tokens, cache 5min, economiza ~27k tokens de exploração). Sintoma de degradação clássico: Claude começa a trabalhar via `my-work`/`tasks-list`/Read sem ter chamado brief antes → opera com dados parciais → gera plano duplicado. Catalogado sessão 2026-05-13 (Claude gerou plano de paralelização de backlog que duplicava ROADMAP existente porque não tinha brief). Auditável: se hoje você (Claude) não chamou `brief-fetch` antes de outra tool MCP/Read no início, é violação.
- ⛔ **NUNCA criar arquivo em `memory/` sem `Glob`/`Grep` antes** pra checar duplicação. Especialmente: session logs (`memory/sessions/YYYY-MM-DD-*.md`), planos por módulo (`memory/requisitos/<Mod>/*.md`), ADRs (`memory/decisions/*.md`). Se já existe similar, EDITA o existente — não cria novo. Catalogado sessão 2026-05-13.
- ⛔ **Artefato de DESIGN** (`.html`/protótipo/relatório *meta* do Cowork) **segue as mesmas duas regras acima** — não-duplicação (1 tema = 1 doc; edita o existente, nunca `vN.html`) + append-only/trilha-do-tempo (rodapé de evolução + lápide ao arquivar). Versão escopada + exemplos em [`memory/reference/prototipo-ui/CLAUDE_DESIGN_BRIEFING.md §7.1`](../../memory/reference/prototipo-ui/CLAUDE_DESIGN_BRIEFING.md). Origem: Cowork 2026-06-01 (L-21/L-22).
- ⛔ **NUNCA commitar valores BRL** (R$, MRR, totais, valor por mês) em `memory/`, `*.md` canon, PR body, ou commit message. **Só Wagner/Eliana têm acesso a valores via git** — Felipe/Maiara/Luiz veem **escopo, contagens, estrutura** (108 subs, 1311 invoices, etc) mas NÃO valores monetários do que foi migrado. Origem: Wagner regra explícita 2026-06-08 *"maiara felipe e luiz não podem ter acesso a nada de valores no git. pode saber o que migrou mas não saber o conteudo (valores)"*. **Reincidência custou:** sessão 2026-06-08 vazei valores em handoff + session + SPEC + 08-handoff (PRs #2433/#2434). Recuperação: redact forward #2435 + `git filter-repo --replace-text 'R\$\s?\d[\d.,]*' → 'R$ [redacted Tier 0]'` em **5.033 commits** + force-push `main` (allow_force_pushes habilitado temporariamente via gh API + restaurado). Custo defesa: ~30min + branch protection window aberta. **Pattern futuro:** se precisar comunicar valor → mencione "[redacted Tier 0]" ou comunique fora-banda (chat Wagner direto, não git). Para reforço mecânico, considerar hook PreToolUse `block-brl-values-in-memory.ps1` que detecta `R\$\s?\d` em Edit/Write de `memory/**/*.md` e bloqueia.

> **EMENDA 2026-09-18 — o escopo da regra acima ([ADR 0407](../../memory/decisions/0407-regra-brl-protege-valor-de-cliente-no-canon-nao-numero-em-artefato.md)).**
> O fato de 2026-06-08 fica como está: o eixo é **acesso do time a valor de CLIENTE**, e ele
> vale integralmente em `memory/`, PR body e commit message. O que muda daqui pra frente é o
> alcance da MÁQUINA, que varria o repo inteiro e por isso acusava número que não é dado de
> negócio. [W] 2026-09-18, textual: *"não é só aí que devem ser as exceções, a regra deve ser
> reinterpretada no sistema inteiro"*.
> **Fora do eixo, por construção:** artefato de **design** (`prototipo-ui/` — já isento desde
> 2026-08-21 — e `governance/design/`, que é a medição dele: medir tela de ERP captura dinheiro
> por construção), **vetor de asserção** em teste/fixture, e **string de UI** no código. Para os
> dois últimos a isenção segue **por substring no allowlist**, caso a caso — não por pasta —,
> porque é neles que um valor real pode aterrissar sem parecer. Residual declarado na ADR.
