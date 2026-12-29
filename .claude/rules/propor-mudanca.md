---
paths:
  - "CLAUDE.md"
  - "AGENTS.md"
  - "memory/proibicoes*.md"
  - "memory/licoes-rejeitadas.md"
  - "memory/decisions/**"
  - "memory/requisitos/**/SPEC.md"
  - ".claude/rules/**"
  - ".claude/skills/**"
  - ".claude/agents/**"
---

# Rule path-scoped — como propor mudança de regra, ADR, skill ou SPEC

> Saiu do `CLAUDE.md` em 2026-12-28 (ADR 0512), texto literal. Carrega quando Claude toca regra, ADR, skill, agent ou SPEC.

## Como propor mudança

| Tipo | Caminho |
|---|---|
| ADR canon | PR + ADR Nygard + aprovação Wagner |
| ADR HISTORICAL | PR opcional, status `historical` |
| Skill Tier A | PR + ADR específica + Wagner aprova |
| Skill Tier B/C | PR + SKILL.md description "Use ao/quando..." |
| Charter (S4+) | PR + `*.charter.md` ao lado do `.tsx` |
| Mudança ADR canon existente | ❌ NÃO por padrão. Append-only — criar nova com `supersedes: [N]`. **Exceção:** PR com label `adr-body-edit-W` libera o corpo, por autorização [W] por-PR ([ADR 0377](../../memory/decisions/0377-append-only-adr-excecao-por-label-emenda-0094.md)). Localmente o hook `block-memory-drift` também barra: escape `OIMPRESSO_MEMORY_OVERRIDE=1`. Libera **mexer**, não **falsificar** — ponteiro podre atualiza, fato datado preserva |
| Ratificação ADR (`proposto→aceito`) | PR flip SÓ da linha `status:` + índice regenerado + **label `adr-metadata-normalization`** (exceção ADR 0257 — sem ela o gate Append-only falha). Merge [W] = ato. Receita: [memory/decisions/README.md](../../memory/decisions/README.md) |

## Proibições: onde editar

> Versão de boot, gerada ([ADR 0492](../../memory/decisions/0492-proibicoes-boot-sem-limites-das-lapides.md)): tudo do [`proibicoes.md`](../../memory/proibicoes.md) menos o corpo das lápides §5, que entram só como índice de títulos. Antes de propor gate, hook, script ou mecanismo novo, leia o limite da lápide que bater no §5 do `proibicoes.md`. Edite sempre o `proibicoes.md` (ou `licoes-rejeitadas.md`) e rode `node scripts/governance/sec5-derive.mjs --write`.

## Estimativa, sinal de cliente e tiers de skill

> **Estimates 2026-05-08+:** todos novos SPECs nascem recalibrados ([ADR 0106](../../memory/decisions/0106-recalibracao-velocidade-fator-10x-ia-pair.md)) — fator 10x em tarefas codáveis com IA-pair + margem 2x; tarefas humano-limitadas (canary 7d, monitor 30d, smoke real) mantém relógio do mundo real.

> **Cliente como sinal qualificado** ([ADR 0105](../../memory/decisions/0105-cliente-como-sinal-guiar-sem-mandar.md)): backlog só recebe item se cliente paga + reporta OU métrica detecta drift. Hipótese sem sinal vira ADR de feature wish, não US ativa. ⚠️ **Vale pro AGENTE, nunca pro [W]** ([ADR 0382](../../memory/decisions/0382-remove-trava-de-sinal-para-trabalho-dirigido-por-w.md)): pedido do dono é decisão, não proposta — nenhum agente opõe 0105, lápide §5, `route-hits` ou contagem de uso **como motivo para não fazer**. Informar o número **uma vez** é serviço; repetir depois que [W] ouviu é recusa disfarçada.

Tier de cada skill no índice GERADO [.claude/skills/_SKILLS-INDEX.md](../skills/_SKILLS-INDEX.md) (fonte única = frontmatter; `skills-index-generate.mjs --write`). Convenção interna formalizada em [ADR 0095](../../memory/decisions/0095-skills-tiers-convencao-interna.md); histórico da auditoria S3 em [03-skills-audit.md](../../memory/sprints/s3-constituicao/03-skills-audit.md).

## Constituição v2 (7 camadas + 8 princípios duros)

Documento mãe: **[ADR 0094](../../memory/decisions/0094-constituicao-v2-7-camadas-8-principios.md)**. **Estado REAL das camadas** (retrato datado e verificado — o diagrama da 0094 congelou em 2026-05): **[ADR 0330](../../memory/decisions/0330-mapa-dos-niveis-estado-real-2026-07-constituicao.md)**.

Princípios duros:
1. Context as a product · 2. Tiered cost · 3. Charter > Spec · 4. Loop fechado por métrica · 5. SoC brutal · 6. **Multi-tenant Tier 0 IRREVOGÁVEL** · 7. Transparência · 8. Confiabilidade com fallback

Lista completa de ADRs canon via tool MCP `decisions-search` (default: só ativas — convenção lifecycle [ADR 0095](../../memory/decisions/0095-skills-tiers-convencao-interna.md)).

## Onde NÃO inventar (Tier 0)

Detalhes em `memory/proibicoes.md`. Resumo:
- Tokens MCP, schema `mcp_audit_log`, ADRs CANON, `business_id` global scope
- Centrifugo + FrankenPHP runtime CT 100 ([ADR 0058](../../memory/decisions/0058-reverb-substituido-por-centrifugo-frankenphp.md))
- Hostinger ≠ CT 100 separação ([ADR 0062](../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md))
- ZERO auto-mem privada ([ADR 0061](../../memory/decisions/0061-conhecimento-canonico-git-mcp-zero-automem.md))
- **Expor/rodar** `laravel/octane`/MCP tools no Hostinger (os pacotes vivem no vendor do deploy, mas runtime/daemon/tool exposta lá NUNCA — `MCP_TOOLS_EXPOSED=false`)

## Métricas de saúde

Rodar `php artisan jana:health-check` (ou ver schedule daily 06:00 BRT em `app/Console/Kernel.php`).
Os checks vivem no próprio comando (`Modules/Jana/Console/Commands/HealthCheckCommand.php`, `$description` se auto-reporta a contagem de duros) — não fixar número aqui (apodrece · fact-anchor §5). Tier-0 críticos incl. multi_tenant_isolation, pii_leak_in_assistant_responses, profile_distiller_drift.

Se algum falhar → investigar `storage/logs/laravel.log` ALERT entries.

## Suporte ao usuário

- `/help`, `/clear`, `/compact` (slash commands Claude Code)
- Reportar bug: https://github.com/anthropics/claude-code/issues

## Histórico do CLAUDE.md

**Última atualização:** 2026-10-23 — Cowork sai do fluxo de design ([ADR 0438](../../memory/decisions/0438-artefato-substitui-cowork-como-superficie-do-prototipo.md), onda 3): fonte = protótipo no git, Artefato para ver e comentar; bullets de fonte/acesso ao design reescritos.

**2026-06-02** — Passo **4b** always-read de design-memory: [`memory/reference/prototipo-ui/PROCESSO_MEMORIA_CC.md`](../../memory/reference/prototipo-ui/PROCESSO_MEMORIA_CC.md) + [`memory/LICOES_CC.md`](../../memory/LICOES_CC.md) (método anti-regressão do loop Cowork; defesas mecânicas DS-GUARD §8 + integrity-check §15). Landeado via handoff Cowork, autorizado por Wagner.

**2026-05-24** — Constituição UI v2 ([ADR UI-0013](../../memory/requisitos/_DesignSystem/adr/ui/0013-constituicao-ui-v2-camadas.md) + [UI-0014](../../memory/requisitos/_DesignSystem/adr/ui/0014-sidebar-light-mantida-v2-parcial.md)) aceita. Adicionado passo 4 protocolo UI + seção Hierarquia UI.

**2026-05-06** — Constituição v2 ([ADR 0094](../../memory/decisions/0094-constituicao-v2-7-camadas-8-principios.md)) aceita. CLAUDE.md reescrito de 289 → ~85 linhas (Anthropic 2026 best-practice).
