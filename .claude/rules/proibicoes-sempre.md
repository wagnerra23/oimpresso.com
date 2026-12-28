---
paths:
  - "Modules/**/*.php"
  - "app/**/*.php"
  - "scripts/governance/**"
  - ".claude/hooks/**"
---

<!-- GERADO por scripts/governance/sec5-derive.mjs --write — NÃO EDITE. Fonte: memory/proibicoes.md (ADR 0512). -->

## Sempre fazer

- ✅ **LIGUE A MÁQUINA — máquina é sempre melhor que fazer na mão** ([W] 2026-07-26, textual: *"isso ligue as maquinas, é sempre melhor que fazer na mão. isso é regra no sistema. deve ser"*). Ordem obrigatória, nesta sequência:
  1. **Antes de fazer qualquer coisa à mão, procure a porta viva** — a resposta já pode ser um comando (`screen:files`, `casos:report`, `dominio:report`, `module-surface`, `cron-watchdog`). Responder por `Glob`/olho quando existe porta é a classe **LC-08**, a que mais reincide neste projeto.
  2. **Máquina que existe e NINGUÉM invoca é bug, não neutralidade.** Trate como defeito a corrigir no mesmo PR. Medido 2026-07-26: **9 de 89** scripts de `scripts/governance/` sem nenhum invocador — e o precedente do `plans-index` (2026-07-24) mostrou o custo: o `--check` existia, mordia, e o índice ficou drifado em +95/−78 linhas *sem nenhum sinal*. Varredura reprodutível: procurar o basename do script em `.github/workflows/`, `package.json`, `.claude/**` e `scripts/**`; zero ocorrência fora do próprio arquivo = órfão.
  3. **Mas nem todo órfão deve ser ligado.** Separe antes: **medidor** (lê e reporta → ligue) · **ferramenta sob demanda** (stamper, supersede, relink → fica órfã por design) · **a que ESCREVE ou DECIDE** (`charter-promote-signal` promove `draft→live`; ligar sozinha é mudar estado sem humano → **não ligue**, é decisão [W]).
  4. **Ligar ≠ criar.** Máquina **nova** exige **FP medido ANTES** de instalar — o §5 tem 4 lápides de guard sintático que reprovava o legítimo (allowlist-de-pasta · `@scope` · vocabulário 130 FP · `toHaveKey` 100% FP no mesmo dia desta regra). Primeiro `--measure` no corpus real, depois decidir.
  5. **Gate mudo é pior que gate ausente** — porque parece cobertura. Se o check depende de um input que pode faltar (ref de git, secret, artefato), garanta o input **ou** faça-o falhar visivelmente; nunca deixe cair em `exit 0` silencioso. Prove com **bite-test** (fixture ruim → exit≠0, boa → 0).
  6. **Nasce advisory e forward-only** ([ADR 0275](../../memory/decisions/0275-scorecard-sdd-canonico-10-metricas-calendario-promocoes.md)): cobre o que **nasce** no diff, deixa o legado grandfathered (backfill em massa de legado morre no CI — §5 2026-07-12). Promoção a required é flip [W] com mordida provada ([ADR 0336](../../memory/decisions/0336-gates-design-promocao-por-mordida-provada-emenda-0314.md)).
- ✅ **PT-BR em tudo** — texto, commit, comentário, label. Código em inglês ok; domínio negócio em PT (`Marcacao`, `Intercorrencia`, `BancoHoras`)
- ✅ **Cite a lei quando aplicável** — *Art. 66 CLT*, *Portaria 671/2021 Anexo I*, *LGPD Art. 7º*
- ✅ **Preserve imutabilidade** de marcações e movimentos de banco de horas
- ✅ **Mantenha `business_id` scopado** em todas queries (skill `multi-tenant-patterns` Tier A)
- ✅ **Escreva tests Pest** ao menos pra regras CLT (tolerâncias, intra/interjornada, HE) e isolamento multi-tenant
- ✅ **Antes de criar/mudar módulo, abra `Modules/Jana/`/`Repair/`/`Project/`** e imite. Se quiser divergir — registre ADR
- ✅ **Use stack de middlewares UltimatePOS** pra rotas web: `['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin']`
- ✅ **`Inertia::defer()` DEFAULT em props caras** ([RUNBOOK-inertia-defer-pattern.md](../../memory/requisitos/_DesignSystem/RUNBOOK-inertia-defer-pattern.md)) — toda prop com `paginate()`, `count()`, `with()` eager-load, aggregated query, Service call DB, subquery scalar, ou HTTP externo **DEVE** ser `Inertia::defer(fn () => $this->buildXxxPayload(...))`. Frontend wrap em `<Deferred data="..." fallback={skeleton}>`. Exceções (sempre eager): filters UI state, IDs/booleanos, config static, tokens curtos (~1ms), props target de partial reload (`thread`/`messages` no Inbox por ex). **Origem da regra:** D-14 incident 2026-05-15 — switch conversa Inbox sentia "carregando página inteira" (~300-800ms) apesar de partial reload existir, porque Controller executava queries todas mesmo com `only:[...]`. Fix: defer pula closures não-solicitadas. Pattern validado: 300ms → 50ms (-83%). Skill `inertia-defer-default` (Tier B) auto-trigger ANTES de Edit em qualquer Controller `Inertia::render(...)`.
- ✅ **`BRIEFING.md` atualizado em todo PR mergeado** que altere capacidades/diferenciais/UX de um módulo — skill `brief-update` (Tier B) auto-ativa ao terminar feature que toque `Modules/<X>/` + `resources/js/Pages/<X>/`. BRIEFING canônico em `memory/requisitos/<Modulo>/BRIEFING.md` mantém estado consolidado da capacidade (1 página executiva, atualizado por PR). Wagner enxerga estado real do módulo sem precisar pedir. Template em [memory/requisitos/_DesignSystem/BRIEFING-TEMPLATE.md](../../memory/requisitos/_DesignSystem/BRIEFING-TEMPLATE.md). **Origem da regra:** Wagner 2026-05-15: "manter atualizado o briefing acho isso super necessário" + "ja era para ser assim sempre, é chato alterar algo no módulo e ter que avisar para fazer isso".
- ✅ **Verificar `gh pr checks <PR>` VERDE antes de declarar "PR pronto" / "feito" / propor merge** ([ADR 0094](../../memory/decisions/0094-constituicao-v2-7-camadas-8-principios.md) §Princípio 7 Transparência + §Princípio 8 Confiabilidade com fallback). Workflow operacional pós-`gh pr create`: (1) rodar `gh pr checks <PR>`; (2) se 100% pass → declarar pronto; (3) se algum fail → investigar logs via `gh run view <ID> --log-failed` ANTES de pedir merge ao Wagner. **Anti-padrão catalogado sessão 2026-05-17:** abri PR #1031 + #1037 + declarei "PR aberto, próximo passo merge" sem rodar `gh pr checks`. Wagner descobriu CI vermelho ao tentar mergear (drift Waves 23-28 + falso-positivo PII pré-existentes em main). PR #1038 corrigiu drift; esta regra previne reincidência. Complementa §"Claim sem evidência" — aquela cobre smoke em prod, esta cobre CI antes de propor merge. Skill pareada Tier B auto-trigger: `smoke-prod-evidence` (descrição menciona "PR/commit acaba de ser mergeado e deploy SSH foi feito" — agora extendida pra cobrir pré-merge também).

  > ⚠️ **Emenda 2026-09-08 — o passo (2) "se 100% pass → declarar pronto" NÃO basta mais em PR com 2+ pushes.** Desde o [#6622](https://github.com/wagnerra23/oimpresso.com/pull/6622) (2026-09-03) **69 workflows advisory** rodam em `types: [opened, reopened, ready_for_review]`, sem `synchronize` — decisão medida e correta ([sessão](../../memory/sessions/2026-09-03-fila-ci-teto-de-concorrencia.md): corta 49% do volume de jobs por push, com 848 runs em fila). Consequência para quem lê o CI: `gh pr checks` reporta o **head SHA**, e a lane que não re-rodou **não fica verde — ela SOME da lista**. O total cai e o `0 fail` vira **ausência de medição**, não aprovação — é o `0 failed` de suíte que não rodou (LC-13), no eixo *check*.
  >
  > **Medido no [#6972](https://github.com/wagnerra23/oimpresso.com/pull/6972) (2026-09-08):** **123** checks distintos no 1º SHA → **82** no head; **41 ausentes**, entre eles o `charter related_us join (advisory)`, que havia acusado **5 blockers** no 1º SHA. Quem corrige um advisory num commit posterior nunca vê o verde; quem **introduz** o problema num commit posterior nunca vê o vermelho.
  >
  > **Antes de declarar pronto em PR com 2+ commits, liste o que sumiu** (testado nos dois sentidos: 41 no #6972 · "nada a comparar" no #6985 de 1 commit):
  >
  > ```bash
  > PR=6972; R=$(gh repo view --json nameWithOwner --jq .nameWithOwner)
  > F=$(gh pr view "$PR" --json commits --jq '.commits[0].oid'); H=$(gh pr view "$PR" --json headRefOid --jq .headRefOid)
  > runs() { gh api --paginate "repos/$R/commits/$1/check-runs?per_page=100" --jq '.check_runs[].name' | sort -u; }
  > [ "$F" = "$H" ] && echo "PR de 1 commit — nada a comparar" || comm -23 <(runs "$F") <(runs "$H")
  > ```
  >
  > O que voltar dali **não rodou no head**. Re-rode o que importa para o seu diff — os 69 têm `workflow_dispatch` (`gh workflow run <lane>.yml --ref <branch>`) — ou diga explicitamente que aquele veredito é do SHA anterior. **`--paginate` não é enfeite:** sem ele o `per_page=100` trunca e a lista de ausentes sai errada (§5 2026-08-13).
  >
  > **Required NÃO está exposto a isso**, e é garantido por máquina: `required-always-run.mjs` reprova required cujo `types:` omita `synchronize` (4º eixo, [#6985](https://github.com/wagnerra23/oimpresso.com/pull/6985)) — medido no mesmo dia, **0 required ausentes** no head do #6972. O buraco é só de advisory, e o conserto é de leitura, não de YAML.
