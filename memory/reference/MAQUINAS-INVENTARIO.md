---
name: MAQUINAS-INVENTARIO — inventário derivado das máquinas do oimpresso
description: Censo GERADO por scripts/governance/maquinas-inventario.mjs (workflows, hooks, skills, agents, scripts, baselines). NÃO editar à mão (regenera). Cada descrição vem do cabeçalho/frontmatter/_meta da própria máquina.
type: reference
authority: generated
lifecycle: ativo
---

# Máquinas do oimpresso — inventário consolidado (DERIVADO)

> ⚙️ **Auto-gerado** por `scripts/governance/maquinas-inventario.mjs` — cada descrição vem do
> cabeçalho/frontmatter/`_meta` do PRÓPRIO arquivo (medido, não escrito à mão · ADR 0256).
> Regerar: `node scripts/governance/maquinas-inventario.mjs --write` · drift de COBERTURA
> acusado por `--check` (advisory em `governance-script-tests.yml`): morde quando uma máquina
> é adicionada/removida sem regenerar. Bite-test: `maquinas-inventario.test.mjs`.
>
> **Donos canônicos** (esta página só CONSOLIDA — a fonte viva de cada eixo é):
> - Hooks → `.claude/hooks/_HOOKS-INDEX.md` · Skills → `.claude/skills/_SKILLS-INDEX.md`
> - Gates/Workflows → `scripts/governance/gates-registry.json` · Required → `governance/required-checks-baseline.json`

## 1. Workflows / Gates de CI — 185 (48 contexts required)

> `Invocador` = gatilho `on:` do YAML · `Documento` = doc canônico de maior precedência que o cita.
> **Evidência não é derivável aqui** (medido: 0 de 123): o `gate-selftest` prova que o SCRIPT morde,
> nunca o workflow. Marcar o workflow como provado por causa do script dele seria medir outra coisa.

| Workflow | Invocador | Documento | Descrição |
|---|---|---|---|
| `a11y-axe-gate.yml` | pr+push+manual | `memory/decisions/_PROPOSTA-protocolo-v2-colapso-W.md` +12 | A11y axe runtime (jsdom · componentes canon) |
| `a11y-gate.yml` | pr+push+manual | `memory/requisitos/Jana/AUDITORIA-design-as-code-token-driven-2026-06-22.md` +1 | A11y ratchet (acessibilidade = categoria protegida) |
| `acessos-pest.yml` | pr+push+manual | `memory/requisitos/Woocommerce/RUNBOOK-log.md` +19 | Acessos · Pest (MySQL) |
| `adr-index-gate.yml` | pr+manual | `memory/08-handoff.md` +3 | ADR Index Gate — ADR 0258 |
| `adr-lint.yml` | pr+push | `memory/decisions/0063-prevenir-composer-lock-drift.md` +16 | ADR frontmatter lint |
| `affects-clientes-label.yml` | pr | — | Label affects/<cliente> — rotula o PR com affects/rota-livre e/ou affects/wr2 quando ele altera o source de uma tela marcada com `clientes` em scripts/screen-smoke/routes… |
| `agenda-vigia.yml` | cron+manual | `memory/reference/deploy-recovery-patterns.md` +1 | Vigia do agendador de produção — lê `php artisan agenda:vigia --json` por SSH uma vez por dia e julga com `cron-watchdog.mjs --agenda`; só leitura, não dispara rotina |
| `agent-cost-per-pr.yml` | cron+manual | `memory/proibicoes-essencial.md` +12 | Agent cost per PR (advisory · custo USD estimado por PR do agente · unidade = SESSÃO do JSONL local atribuída por branch==headRefName ou citação /pull/N · cobertura de AL… |
| `agent-pr-outcomes.yml` | cron+manual | `memory/08-handoff.md` +2 | Agent PR outcomes (advisory · DORA dos PRs do agente · change-failure-rate + accept-rate + time-to-merge via gh pr list · weekly schedule + dispatch · card #0 grade-das-r… |
| `anchor-content-required.yml` | pr+push | `memory/decisions/0327-anchor-content-required-emenda-0314.md` +3 | Ancora de design nao-shell — REQUIRED (F2/F6 revisão adversarial 2026-07-08: related_prototype do charter != shell/fantasma; anchor-content-check --check hard-fail; emend… |
| `anchor-drift.yml` | pr+cron+manual | `memory/decisions/0314-poda-gates-onda-2-lei-fusoes.md` +21 | Anchor Drift — lint spec↔código ADR 0273 + entry/covers (0303) + doneness (0302) + charter status:live, diff-aware no PR e full-tree no cron semanal (SA-A2/A3). Enforceme… |
| `arquivos-pest.yml` | pr+push+manual | `memory/decisions/0354-teammcp-pest-required-emenda-0314.md` +10 | Arquivos · Pest (MySQL) — audit-log/download/enum rodam no MySQL real (skip no sqlite = verde mente); catraca allowlist verde |
| `assetmanagement-pest.yml` | pr+push+manual | `memory/requisitos/AssetManagement/BRIEFING.md` | AssetManagement · Pest (MySQL) |
| `auditoria-pest.yml` | pr+push+manual | `memory/requisitos/Auditoria/SDD-auditoria-v1.0.md` +3 | Auditoria · Pest (MySQL) |
| `backup-pest.yml` | pr+push+manual | `memory/decisions/proposals/2026-09-08-lane-modules-pest-sem-mysql.md` | Backup · Pest (MySQL) |
| `baseline-folga.yml` | cron+manual | `memory/requisitos/Infra/SPEC.md` +1 | Baseline folga — auto-aperto (direção oposta do tamper-guard: trava o ganho que ninguém lembrou de travar · cron semanal + PR · ADR 0256 pilar CADÊNCIA) |
| `baseline-tamper-guard.yml` | pr+manual | `memory/decisions/0331-anti-duplicacao-work-claim-gate.md` +44 | Baseline tamper-guard (anti-grandfather · afrouxar baseline + código no mesmo PR · ADR 0256/0258 · Gap-2 blueprint SDD) |
| `block-brl-values-selftest.yml` | pr+manual | — | block-brl-values selftest (meta-teste do hook Tier-0 dinheiro block-brl-values-in-memory.mjs — bite/release do detector via --selftest + registration test do settings.jso… |
| `briefing-code-staleness.yml` | pr+cron+manual | `memory/proibicoes-essencial.md` +21 | Staleness reporters (advisory · 6 eixos: BRIEFING×código briefing-code-staleness.mjs · visual-comparison×tela visual-comparison-staleness.mjs · ADR pendente adr-proposto-… |
| `briefing-coverage-required.yml` | pr+push | `memory/decisions/0348-briefing-coverage-required-emenda-0314.md` +1 | Cobertura BRIEFING (required) — modulo backend (Modules/<X>/ com dir requisitos/<X>/) sem BRIEFING.md falha o merge. Sinal = EXISTENCIA (isBriefingCoverageGap), nao data … |
| `brl-scan.yml` | pr+manual | `memory/decisions/0416-pii-redactor-arquivado-emenda-0224.md` +11 | BRL scan (advisory · valor monetário em linha NOVA do PR · diff-only · arquivos + PR body + mensagem INTEIRA dos commits) |
| `card-anatomia-gate.yml` | pr+push+manual | (só sessão/handoff · 1) | Card Anatomia — slots aditivos (badge/note/flush) sem mexer no default de 733033864088 |
| `casos-gate.yml` | pr+push | `memory/decisions/0402-denominador-de-tela-inclui-pages-de-modulo.md` +196 | Casos-coverage ratchet (trio-de-tela + caso↔teste) |
| `casos-results-publish.yml` | cron+manual | `memory/decisions/0354-teammcp-pest-required-emenda-0314.md` +11 | Casos results publish — colhe o JUnit das lanes (que já emitem --log-junit) e aterrissa o veredito por-UC em scripts/casos-test-results.json, fonte do G-7 do casos-gate; … |
| `catalog-graph.yml` | pr+manual | `memory/decisions/0370-module-surface-catalog-graph-required-emenda-0314.md` +28 | Catalog graph — prova que memory/governance/catalog.json é a derivada determinística dos SCOPE.md + SUPERFICIE.md Classe B, sem referências estruturais penduradas; exerci… |
| `charter-refs-gate.yml` | pr+manual | `memory/decisions/0314-poda-gates-onda-2-lei-fusoes.md` +6 | Charter refs (catraca charter_refs_broken ≤ teto · require-safe · US-GOV-043 · ADR 0256) |
| `charter-us-gate.yml` | pr+cron+manual | `memory/decisions/0314-poda-gates-onda-2-lei-fusoes.md` +6 | Charter ↔ US join (advisory · related_us nos Page Charters · charter-us-lint.mjs --check diff-aware no PR + cobertura full-tree no cron) |
| `ci.yml` | pr+push+manual | `memory/decisions/0063-prevenir-composer-lock-drift.md` +51 | CI |
| `ciclo-completo.yml` | pr+manual | `memory/requisitos/Jana/Index-visual-comparison.md` +2 | ciclo-completo (advisory) — catraca do CICLO-DE-TELA por tela: quantas telas roteadas têm o conjunto obrigatório (charter + Padrão de Tela declarado + pt-conforme via pt-… |
| `cliente-pest.yml` | pr+push+manual | `memory/requisitos/Cliente/SDD-cadastro-cliente-v1.0.md` +5 | Cliente · Pest (MySQL) |
| `cobranca-filtros-gate.yml` | pr+push+manual | — | Cobrança filtros gate — precedência localStorage × querystring (UC-COB-03). Trava o comportamento reescrito com prova em 2026-09-03: o servidor filtra pela querystring e … |
| `cockpit-sidebar-jsdom-gate.yml` | pr+push+manual | — | Cockpit Sidebar jsdom — os 9 specs vitest da sidebar do AppShellV2 (menu do rodapé · Sair · aparência · presença · rail) |
| `components-tree-guard.yml` | pr+push+manual | `memory/requisitos/_DesignSystem/CHANGELOG.md` +7 | Components tree guard (árvore canônica de Components/) |
| `composer-lock-sync.yml` | manual | `memory/decisions/0063-prevenir-composer-lock-drift.md` +7 | Composer lock sync |
| `compras-pest.yml` | pr+push+manual | `memory/decisions/0369-tres-lanes-pest-valor-estoque-lei-required-emenda-0314.md` +16 | Compras · Pest (MySQL) |
| `conferencia-dinheiro-confere.yml` | push | — | Financeiro — confere uma vez, só lendo, que a conferência diária do dinheiro ficou ligada, agendada para 5h40 e com alguém da equipe para receber; não roda a conferência … |
| `connector-pest.yml` | pr+push+manual | `memory/requisitos/Connector/RUNBOOK-connector-index.md` +3 | Connector · Pest (MySQL) |
| `contrato-de-tela.yml` | pr+push | `memory/decisions/0314-poda-gates-onda-2-lei-fusoes.md` +29 | Contrato de Tela — fidelidade visual do trio-de-tela (advisory na adoção · RUNBOOK-contrato-de-tela.md) |
| `dashboard-pest.yml` | pr+push+manual | `memory/decisions/proposals/2026-09-08-lane-modules-pest-sem-mysql.md` | Dashboard · Pest (MySQL) |
| `datatable-nome-acessivel-gate.yml` | pr+push+manual | — | DataTable Nome Acessível — a tabela do DS não volta a ser anônima (caption sr-only + scope col) |
| `deadlink-gate.yml` | pr | `memory/decisions/0347-deadlink-gate-required-emenda-0314.md` +44 | deadlink-gate (ratchet · integridade referencial) — catraca de integridade referencial doc↔doc: links markdown internos mortos no corpo VIVO (memory/** menos história app… |
| `deploy-reprise.yml` | — | `memory/reference/hostinger.md` | Deploy — reprise em outra máquina (refaz o deploy que parou na sonda de rota, antes de tocar o site) |
| `deploy.yml` | push+manual | `memory/decisions/0425-webhook-sync-memory-so-memory-codigo-so-pelo-deploy.md` +85 | Deploy to Hostinger |
| `design-coverage.yml` | pr+manual | `memory/decisions/0336-gates-design-promocao-por-mordida-provada-emenda-0314.md` +15 | ds-design-coverage (advisory) — catraca da cobertura de DESIGN por tela: quantas telas DECLARAM a fonte de design (protótipo via related_prototype ou 'segue DS' explícito… |
| `design-identity-gate.yml` | pr+manual | `memory/requisitos/Jana/AUDITORIA-design-as-code-token-driven-2026-06-22.md` +4 | Design Identity Gate (soft) |
| `design-memory-gate.yml` | pr+manual | `memory/decisions/0327-anchor-content-required-emenda-0314.md` +30 | Design-memory gate (advisory · FUNDIDO ADR 0314 F2 de 3 workflows: registry-check ex-component-registry O2 + gates ex-design-memory-gates §8/§15 + prove ex-dtcg-equivalen… |
| `design-return-gate.yml` | push | `memory/reference/prototipo-ui/PROTOCOL.md` +7 | Design return gate (§10.2 pós-merge) |
| `design-smoke-ci.yml` | push+cron+manual | `memory/decisions/0390-emenda-0384-smoke-em-ambiente-controlado.md` +22 | Design Smoke CI (ADR 0390 · advisory · push main + dispatch · sobe o app efêmero do CI com o MESMO setup/seed do visual-regression, renderiza as telas tested\|validated do… |
| `design-spec-gate.yml` | pr+push+manual | `memory/requisitos/Jana/AUDITORIA-design-as-code-token-driven-2026-06-22.md` +4 | Design-spec por-tela (contrato estrutural determinístico) |
| `detect-ui-drift.yml` | pr+manual | `memory/decisions/0348-briefing-coverage-required-emenda-0314.md` +7 | detect-ui-drift — M1 (advisory) — eixo de AUTORIZAÇÃO: quando uma .tsx de tela muda num PR, exige sinal FRESCO no mesmo PR (divergence_from_blueprint com razão real no ch… |
| `devcontainer-firewall.yml` | pr+cron+manual | (só sessão/handoff · 4) | devcontainer firewall (egress default-deny · chip C7) — prova que o firewall do devcontainer do agente MORDE (corta host fora da allowlist) e SOLTA (deixa passar github/a… |
| `dfib-dispositivo-gate.yml` | pr+manual | `memory/decisions/0458-modulo-apoio-diagnostico-fibromialgia-dispositivo-separado.md` +10 | DiagnosticoFibro · dispositivo gate (advisory) |
| `domain-pest.yml` | pr+push+manual | `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` +3 | Domain · Pest (MySQL) |
| `dominio-gate.yml` | pr+push | `memory/decisions/0314-poda-gates-onda-2-lei-fusoes.md` +24 | Dominio-dict ratchet (coerência de domínio) |
| `ds-gate.yml` | pr+push | `memory/decisions/0314-poda-gates-onda-2-lei-fusoes.md` +12 | DS gate (fusão F1 — cor/UI/css/index/bundle/scorer · ADR 0314) |
| `ds-mirror-drift.yml` | pr+manual | `memory/decisions/0328-ds-transicao-congelado-para-vivo-git-ssot.md` +24 | ds-mirror-drift (advisory no branch protection; job vermelho real) — sentinela de drift git↔espelho do Design System: compara os _generated-*.css do git contra o snapshot… |
| `ds-token-version.yml` | pr+manual | `memory/decisions/0335-fechamento-loop-diff-first-ds-sync-nota-honesta.md` +4 | ds-token-version — semver + changelog do pacote de tokens do DS: versiona a superfície dos _generated-*.css (296 tokens/4 escopos) por fingerprint sha256; `--check` sai ≠… |
| `ds-tokens-build-sync.yml` | pr+manual | `memory/decisions/0336-gates-design-promocao-por-mordida-provada-emenda-0314.md` +8 | ds-tokens-build-sync — ANCORA a premissa do loop diff-first (git = fonte verdadeira): `scripts/design-sync/ds-tokens-build-sync.mjs --check` builda os *.tokens.json num t… |
| `dup-detector-gate.yml` | pr+manual | `memory/decisions/0331-anti-duplicacao-work-claim-gate.md` +2 | Dup detector (advisory · L3 anti-duplicação de trabalho entre sessões paralelas · arquivo hot-path em PR aberto sem Dedup-ack · proposta anti-duplicacao-work-claim-gate) |
| `e2e-gate.yml` | pr+push+cron+manual+chamado | `memory/decisions/0339-promocao-soberana-3-gates-ratchet-ds-required-emenda-0336.md` +10 | E2E Playwright (UCs críticos) — G-3 · + job advisory `Usabilidade por tarefa · catraca (advisory)`: compara a nota das 6 tarefas (e2e/usabilidade-tarefas) com o último va… |
| `envio-teste-numero-do-dono-biz1.yml` | push+cron | — | Envio — com a trava do envio a cliente ligada, prova que outro número é barrado e manda uma mensagem de teste de cada tipo só ao WhatsApp do Wagner; nunca a cliente, sem … |
| `eslint-gate.yml` | pr+push+manual | `memory/decisions/0338-ds-lint-eixo-valor-token-fecha-por-forma.md` +10 | ESLint 9 (ADR 0209) |
| `essentials-pest.yml` | pr+push+manual | `memory/requisitos/Essentials/SPEC.md` +8 | Essentials · Pest (MySQL) |
| `estoque-pest.yml` | pr+push+manual | `memory/decisions/0369-tres-lanes-pest-valor-estoque-lei-required-emenda-0314.md` +15 | Estoque · Pest (MySQL) — movimentação de saldo (venda/compra/devolução) roda no MySQL real; skip no sqlite = verde mente |
| `exposicao-tier0-sentinel.yml` | cron+manual | `memory/requisitos/_Governanca/programa-ondas/onda-1-sells/1.5-catraca-sentinela.md` +1 | Exposição Tier-0 — sentinela de cadência (Onda 0c · débito Tier-0 por tela dinheiro/estoque/PII/fiscal × cobertura de comportamento · cron semanal + tendência + issue dur… |
| `fin-hero-gate.yml` | pr+push+manual | (só sessão/handoff · 1) | Fin Hero Gate — KPI hero claro (anti-regressão Onda 28) |
| `fin-subnav-gate.yml` | pr+push+manual | `memory/08-handoff.md` +1 | Fin SubNav Gate — abas seguem a entry do active (anti-regressão ADR 0180 split) |
| `financeiro-pest.yml` | pr+push+manual | `memory/requisitos/Financeiro/SDD-tela-financeiro-v1.0.md` +29 | Financeiro · Pest (MySQL) |
| `fiscal-cockpit-paginacao-gate.yml` | pr+push+manual | (só sessão/handoff · 1) | Fiscal Cockpit Paginacao — a tela serve uma PAGINA da lista (8/25/50 · reset ao filtrar) |
| `fiscal-cockpit-sparklines-gate.yml` | pr+push+manual | `memory/requisitos/Fiscal/fiscal-cockpit-visual-comparison.md` +1 | Fiscal Cockpit Sparklines — as series de 14 dias do ribbon sao desenhadas (3 KPIs · geometria FxSpark) |
| `fiscal-debitos-gate.yml` | pr+push+manual | — | Fiscal Débitos — a tela declara a própria dívida, e a lista é derivada dos casos.md |
| `fiscal-densidade-gate.yml` | pr+push+manual | — | Fiscal Densidade — a densidade da tabela acompanha o operador entre as telas (NF-e · NFS-e · Cockpit) |
| `fiscal-teclado-gate.yml` | pr+push+manual | `memory/requisitos/NfeBrasil/SPEC.md` | Fiscal Teclado — a lista de notas é operável por teclado (Tab · Enter · Space · J/K) |
| `fluxo-sistema.yml` | cron+manual | (só sessão/handoff · 1) | Fluxo do sistema (advisory · DORA + Flow do repo inteiro · frequência de deploy + lead time PR + falha/recuperação do PIPELINE + retrabalho + PRs>300 + adoção de telas vi… |
| `force-clean-rebuild-trigger.yml` | push+manual | `memory/decisions/0314-poda-gates-onda-2-lei-fusoes.md` +3 | Force Clean Rebuild (one-shot) |
| `forja-jsdom-gate.yml` | pr+push+manual | — | Forja jsdom — o que a tela DESENHA (Quadro: uma coluna por fase declarada · painel de papéis) |
| `forja-pest.yml` | pr+push+manual | `memory/decisions/0425-webhook-sync-memory-so-memory-codigo-so-pelo-deploy.md` +7 | Forja · Pest (MySQL) — rotas /forja executam de verdade (em sqlite a stack UltimatePOS só SKIPa, e skip vira veredito `skip` no manifesto por-UC, nunca `pass`); catraca a… |
| `foundation-ratchet.yml` | pr+manual | `memory/decisions/0369-tres-lanes-pest-valor-estoque-lei-required-emenda-0314.md` +38 | Foundation ratchet (advisory · catracas só-diminui da fundação de testes — SDD FV-Q1) |
| `gate-selftest.yml` | pr+manual | `memory/decisions/0304-alocacao-numero-ciente-trabalho-em-voo.md` +54 | Gate selftest — quem vigia os vigias: cada catraca de governança contra fixtures boa/ruim versionadas (SDD GT-G6). Enforcement POR JOB: consultar governance/required-chec… |
| `gitleaks-history.yml` | cron+manual | `memory/LICOES_CODE.md` +4 | Gitleaks histórico completo (4º portão four-gate · full-history detect · advisory · ADR 0215) |
| `governance-drift.yml` | pr+cron+manual | `memory/decisions/0216-governance-drift-framework-driftchecker-plugavel.md` +15 | Governance Drift Framework — ADR 0216 |
| `governance-filtros-gate.yml` | pr+push+manual | (só sessão/handoff · 1) | Governance filtros gate — os 4 itens de front dos GAP-SPEC de 2026-09-06 (Audit "Limpar filtros"; Policies busca local + aviso "Alternar não deixa rastro"; ModuleGrades "… |
| `governance-gate-umbrella.yml` | pr+manual | `memory/decisions/0480-revoga-trava-10-arquivos-requisitos-ledger-gt-g5.md` +18 | Governance Gate (umbrella) |
| `governance-gate.yml` | pr | `memory/decisions/0147-cascade-review-defesa-drift-time-mcp.md` +58 | Governance Gate (pre-merge) |
| `governance-pest.yml` | pr+push+manual | `memory/requisitos/Governance/BRIEFING.md` +1 | Governance · Pest (MySQL) |
| `governance-script-tests.yml` | pr+manual | `memory/decisions/0315-design-sync-claude-design-vs-cowork-charter.md` +66 | Governance script tests (advisory · scripts/governance/*.test.mjs — Onda 1) |
| `grafica-funcoes.yml` | manual | `memory/requisitos/ComunicacaoVisual/SCOPE.md` | Gráfica — mostra, liga e desliga as funções da Comunicação Visual por empresa: roda comunicacao-visual:funcoes no Hostinger via SSH, só sob demanda; sem ligar/desligar só… |
| `guards-meta-gate.yml` | pr+push+manual | `memory/reference/FLUXO-DESIGN.md` +1 | Guards meta-gate (vitest · casos + domínio · funde casos-meta + dominio-meta) |
| `handoff-integrity.yml` | pr+push+manual | `memory/decisions/0400-handoff-integrity-required-emenda-0314.md` +10 | Handoff Integrity (advisory · fila ↔ prompts) |
| `handoff-scope-guard.yml` | pr+manual | `memory/requisitos/_DesignSystem/SPEC.md` +5 | Handoff Scope Guard (files_json · escopo duro do handoff de design, ADR 0283 Fase 0) |
| `handoff-sign-submit.yml` | pr+push+manual | `memory/decisions/0285-handoff-publisher-cowork-to-repo.md` +6 | Handoff Sign & Submit (on-push · assina HMAC + POST handoff-submit → pending; advisory · PR-6b ADR 0283) |
| `ia-uso-medida.yml` | push+manual | — | IA — conta em produção (só leitura) quantas empresas passam do limite de IA por mês, via scripts/deploy/ia-uso-medida.php no Hostinger, quando o script ou o workflow cheg… |
| `infra-contract-required.yml` | pr | `memory/decisions/0224-hooks-block-vs-advisory-claude-4.8-aware.md` +12 | Infra Contract Required |
| `jana-aviso-dono-liga-biz1.yml` | push | — | Jana — liga os avisos no WhatsApp do dono só na empresa 1 pelo mesmo caminho do botão (resumo_whatsapp + reserva do celular do cadastro) quando o arquivo chega ao main; n… |
| `jana-aviso-dono-teste-biz1.yml` | push | — | Jana — lê de onde sai o celular do dono e o canal de WhatsApp da empresa 1 (4 últimos dígitos) e manda um único aviso de teste ao dono, só se ele é reconhecido; nunca a c… |
| `jana-conversas-gate.yml` | pr+push+manual | `memory/licoes-rejeitadas.md` +3 | Jana Conversas — histórico do chat (filtro real · J/K · ⌘⇧H · aria-live) |
| `jana-dono-confere-biz1.yml` | push | — | Jana — confere só lendo quem é o dono da empresa 1 para a Jana (business.owner_id, ativo, login liberado, papel Admin#1) quando o arquivo chega ao main; não grava nada |
| `jana-dono-troca-biz1.yml` | push | — | Jana — troca business.owner_id da empresa 1 de 1 para 635 (Wagner-01), confere que a Jana reconhece o dono e manda um único aviso de teste ao celular dele; nunca a client… |
| `jana-envio-cliente-liga-biz1.yml` | push | — | Jana — liga o envio ao cliente (forja_motor_politicas.envio_cliente) só na empresa 1 pelo mesmo caminho do botão da tela Decisões do dia quando o arquivo chega ao main; c… |
| `jana-logica-pura-pest.yml` | pr+manual | `memory/requisitos/Jana/AUDIT-GAPS-2026-08-10.md` +5 | Jana lógica pura Pest (event-time + histórico + audit-chain · funde 3 lanes Unit · ADR 0294/0295) |
| `jana-modelo-smoke.yml` | push+manual | — | Jana — modelo em produção: roda scripts/deploy/jana-modelo-smoke.php (só leitura) no Hostinger via SSH quando o script ou o workflow chegam ao main e sob demanda; publica… |
| `jana-pest.yml` | pr+push+manual | `memory/requisitos/Jana/AUDIT-GAPS-2026-08-10.md` +30 | Jana · Pest (MySQL) |
| `jana-ragas-canary.yml` | cron+manual | `memory/decisions/0314-poda-gates-onda-2-lei-fusoes.md` +18 | Jana RAGAS Canary (daily 06:00 UTC) |
| `jana-ragas-gate.yml` | pr+cron+manual | `memory/decisions/0318-ragas-eval-real-mata-tautologia-ct100-staging.md` +23 | Jana RAGAS Eval Gate |
| `jana-recall-eval.yml` | pr+manual | `memory/decisions/0314-poda-gates-onda-2-lei-fusoes.md` +6 | Jana recall-eval (mock gate · golden set determinístico · advisory → required ADR 0275 · P12 roadmap SDD) |
| `jana-sim-chaves-liga-biz1.yml` | push | `memory/requisitos/Jana/RUNBOOK-tela-unica.md` | Jana — liga janaSimAvisoAtrasoOs, janaSimAprovaPagamento, janaSimLembrarOrcamento e janaSimReativarCliente só na empresa 1 via php artisan flag:set quando o arquivo chega… |
| `jscpd-gate.yml` | pr+push+manual | — | jscpd ratchet (anti-duplicação de bloco copy-paste) |
| `kb-pest.yml` | pr+push+manual | `memory/requisitos/KB/SDD-tela-kb-unificado-v1.0.md` +16 | KB · Pest (MySQL) |
| `knowledge-ghost-gate.yml` | pr+manual | `memory/decisions/0314-poda-gates-onda-2-lei-fusoes.md` +4 | Knowledge Ghost Gate (catraca anti-ghost · baseline por módulo · ADVISORY — KL-A2) |
| `layout-primitives-guard.yml` | pr+push+manual | `memory/decisions/0417-aposenta-tela-piloto-0253.md` +13 | Layout primitives guard (flex/grid solto) |
| `legacy-migration-tests.yml` | pr | — | Importadores do Delphi (testes Python) |
| `load-test.yml` | manual | — | Load test k6 (manual, só staging) |
| `manufacturing-jsdom-gate.yml` | pr+push+manual | `memory/requisitos/Manufacturing/SPEC.md` +2 | Manufacturing jsdom — specs jsdom do módulo: filtro De/Até das Ordens (UC-OP-06) e as 6 regras de tela do editor de ingredientes (UC-INGRED-08..13) |
| `manufacturing-pest.yml` | pr+push+manual | `memory/requisitos/Manufacturing/RUNBOOK.md` +1 | Manufacturing · Pest (MySQL) |
| `mcp-drift-sentinel.yml` | cron+manual | `memory/requisitos/Infra/AUDITORIA-OPS-DR-2026-07.md` +7 | MCP Drift Sentinel — servido vs main (ADR 0256 + 0062) |
| `memory-health.yml` | pr+cron+manual | `memory/decisions/0314-poda-gates-onda-2-lei-fusoes.md` +89 | Memory Health — ADR 0256 |
| `memory-schema-gate.yml` | pr+push | `memory/decisions/0343-promove-adr-gate-required-emenda-0341.md` +47 | Memory schema gate (ONDA 5 S1 · FUNDIDO ADR 0314 F2: matrix AJV/frontmatter + sub-checks do corpo via validate-memory-schema.sh, ex-memory-schema-gate-extended D6 #4) |
| `module-surface.yml` | pr+push+manual | `memory/decisions/0370-module-surface-catalog-graph-required-emenda-0314.md` +36 | Module surface — guarda o índice GERADO de arquivos por módulo (memory/requisitos/<Mod>/SUPERFICIE.md) contra a árvore: self-test HARD + `--all --check` (drift real; obri… |
| `modules-pest.yml` | pr+push+manual | `memory/decisions/0193-nfeservice-retransmitir-sem-forcedelete.md` +55 | Modules Pest |
| `multi-tenant-gate.yml` | pr+push | `memory/decisions/0283-handoff-loop-zero-paste.md` +19 | Multi-tenant gate |
| `mutation-gate.yml` | pr+manual | `memory/requisitos/_Governanca/roadmap/P07-instrumentar-pcov-ci-coverage.md` +9 | Mutation Gate (advisory) |
| `mv-metabolismo.yml` | cron+manual | `memory/decisions/0408-medicao-de-paridade-agendada-advisory-emenda-0290.md` +21 | MV metabolismo (batimento nightly do Módulo Vivo · stream MV · sinais vitais + proposta de batch via auto-PR SEM auto-merge — merge Wagner = aprova batch) |
| `negocio-vs-governanca-ratio.yml` | pr+cron+manual | `memory/requisitos/_Governanca/roadmap/_ROADMAP.md` +4 | Ratio negócio × governança (sentinela anti-atrofia) — mede o FLUXO de merges (first-parent, janela 4 semanas) classificado em NEGÓCIO (A+B) × GOVERNANÇA-META (C) × INFRA,… |
| `nfebrasil-pest.yml` | pr+push+manual | `memory/decisions/0442-ibscbs-automatico-regime-normal-emenda-0321.md` +27 | NfeBrasil · Pest (MySQL) — testes fiscais rodam no MySQL real (skip no sqlite = verde mente); JUnit alimenta o verde@ do gate de entrada G1b |
| `nfse-pest.yml` | pr+push+manual | `memory/requisitos/NFSe/SDD-emissao-nfse-v1.0.md` +5 | NFSe · Pest (MySQL) |
| `no-mock-gate.yml` | pr+push | (só sessão/handoff · 5) | No-mock-in-prod ratchet (stub/mock em controller) |
| `officeimpresso-pest.yml` | pr+push+manual | `memory/requisitos/Officeimpresso/SPEC.md` +5 | Officeimpresso · Pest (MySQL) |
| `oficina-demonstracao.yml` | push+manual | — | Oficina — testa as funções novas na empresa de demonstração (248) com dado fictício, tudo desfeito no fim, quando o arquivo chega ao main; à mão, vê, liga ou desliga cada… |
| `oficinaauto-pest.yml` | pr+push+manual | `memory/requisitos/_Governanca/programa-ondas/passo-5-sdd-por-modulo.md` +6 | OficinaAuto · Pest (MySQL) |
| `onda-f-smoke-98-99.yml` | push | — | Onda F — smoke só leitura (só GET, por dentro do Laravel) das telas de CRM, Ponto, RH e Relatórios nas empresas de teste 98 e 99 quando o arquivo chega ao main; não grava… |
| `onda-f-smoke-ci.yml` | push+manual | — | Onda F — smoke só GET das telas de CRM, Ponto, RH e Relatórios nas empresas 98 e 99 do banco de teste do CI (papel Admin com todas as permissões); sem SSH, sem produção |
| `outcome-metrics.yml` | pr+manual | (só sessão/handoff · 2) | Outcome metrics (advisory · medidor de aceitação Cowork→code · rework/revert/first-pass via SYNC_LOG proxy + git Pages/*.tsx · Onda O1) |
| `pageheader-gate.yml` | pr+push+manual | `memory/decisions/0395-pageheader-ratchet-required-emenda-0314.md` +18 | PageHeader migration guard (F4 · congela header antigo) |
| `pageheader-tabs-fidelity-gate.yml` | pr+push+manual | (só sessão/handoff · 1) | PageHeaderTabs Fidelity — aba ativa fiel ao protótipo (radius 0 · accent · font 600) |
| `patrimonio-painel-gate.yml` | pr+push+manual | `memory/requisitos/AssetManagement/RUNBOOK-patrimonio-index.md` +1 | Patrimonio Painel — header (selo de frescor + linha de contexto) e numeros sem fonte |
| `paymentgateway-pest.yml` | pr+push+manual | `memory/requisitos/Producao/SPEC.md` +3 | PaymentGateway · Pest (MySQL) |
| `phpstan-baseline-regen.yml` | manual | — | PHPStan baseline regen (manual) |
| `phpstan-gate.yml` | pr+push | `memory/decisions/0208-larastan-baseline-ratchet.md` +10 | PHPStan / Larastan (ADR 0208) |
| `placar-de-lista.yml` | pr+manual | (só sessão/handoff · 1) | placar-de-lista (advisory) — PR-A8 do protocolo de export: o placar da LISTA. O A6 responde 'esta TELA foi entregue?'; este responde 'o Code terminou a LISTA inteira?' po… |
| `placar-de-tela.yml` | pr+manual | — | placar-de-tela (advisory) — PR-A6 do protocolo de export: computa o par entregue/alvo de cada tela com governance/design/targets/<tela>.alvo.json e comenta no PR (entregu… |
| `plan-health-gate.yml` | pr+manual | `memory/requisitos/Brief/BRIEFING.md` +1 | Plan Health Gate (advisory · planos órfãos/podres · sentinela plan-health.mjs --check · ADR 0294 Onda 1) |
| `playwright-deps-cache.yml` | push+cron+manual | — | Playwright deps cache — produtor no main (push em package-lock/action + semanal) do cache de .deb que visual-regression e e2e-gate só restauram via .github/actions/playwr… |
| `ponto-bancohoras-paginacao-gate.yml` | pr+push+manual | — | Ponto banco de horas paginação gate — o extrato do colaborador (Ponto/BancoHoras/Show) navega entre as páginas do histórico (UC-BHSHOW-04). vitest determinístico (jsdom, … |
| `ponto-pest.yml` | pr+push+manual | `memory/decisions/0369-tres-lanes-pest-valor-estoque-lei-required-emenda-0314.md` +18 | Ponto · Pest (MySQL) |
| `ponto-prod-check.yml` | push | — | Ponto — conferência só leitura em produção (tabela nova, padrão sem ajuste, bundle e telas GET por dentro do Laravel como usuário em memória da empresa 98) quando o arqui… |
| `pr-critic-precisao.yml` | cron+manual | — | pr-critic precisão (advisory · mede a PRÓPRIA precisão do pr-critic · taxa-de-ação dos achados: o humano mexeu no arquivo apontado depois do comentário? + first-pass + po… |
| `pr-critic.yml` | pr+manual | `memory/decisions/proposals/2026-08-01-reverter-0364-trio-colocado-opcao-b.md` +11 | pr-critic contrato (advisory) — critic adversarial de PR ancorado em contrato: em PRs tocando resources/js/Pages/** ou Modules/**, roteia o diff pros contratos (charter/c… |
| `prompt-injection-corpus.yml` | pr+cron+manual | `memory/decisions/proposals/2026-07-28-guardrails-superficie-jana-cliente.md` +4 | prompt-injection corpus (red-team do agente · OWASP LLM01) — invoca .claude/governance-eval/prompt-injection-corpus.mjs: alimenta aos hooks REAIS as ações induzidas por i… |
| `protection-drift.yml` | pr+cron+manual | `memory/decisions/0395-pageheader-ratchet-required-emenda-0314.md` +28 | Protection Drift — baseline de required checks + watchdog de staleness (advisory PERENE · cron diário 10:10 UTC — GT-G4, ADR 0275 §5/§3) |
| `pt-conformance.yml` | pr+manual | `memory/decisions/0336-gates-design-promocao-por-mordida-provada-emenda-0314.md` +23 | ds-pt-conformance (advisory) — torna 'herda PT-0X' no charter FALSIFICÁVEL: verifica que a tela tem a assinatura estrutural do Padrão de Tela declarado (PT-02 exige <form… |
| `purchase-pest.yml` | pr+push+manual | `memory/requisitos/Compras/_telas/RUNBOOK-purchase-show.md` +6 | Purchase · Pest (MySQL) |
| `quick-sync.yml` | manual | `memory/decisions/0098-build-inertia-hostinger-pos-pull.md` +36 | Quick Sync (manual escape — auto-deploy agora é deploy.yml) |
| `reconcile-triplet.yml` | pr+manual | `memory/requisitos/_DesignSystem/RESPEITAR-PROTOTIPO.md` +7 | Reconcile triplet (advisory · paridade por setor 3-way charter↔protótipo↔produção · 6 slots PT-01 · reconcile-triplet.mjs --all + charter-blueprint-pointers.mjs · self-te… |
| `recurringbilling-pest.yml` | pr+push+manual | — | RecurringBilling · Pest (MySQL) |
| `repair-shared-vocab.yml` | pr+push+manual | `memory/requisitos/Repair/RUNBOOK-repair-settings.md` +6 | Repair shared vocabulary guard |
| `required-always-run.yml` | pr+manual | `memory/proibicoes-essencial.md` +6 | Required always-run (todo context required nasce em todo PR e re-nasce em todo push · anti-deadlock de required-readiness) |
| `reuse-gate.yml` | pr+push+manual | `memory/decisions/0255-contrato-view-deterministico-charter-design-spec.md` +1 | Reuse duplicates ratchet (anti-duplicação de símbolo) |
| `route-hits-export.yml` | cron+manual | `memory/requisitos/Infra/RUNBOOK-route-hits.md` +1 | Route-hits export — dry-run do route-hits:export no Hostinger (SSH, receita do deploy.yml) aterrissa governance/route-hits.json via auto-PR semanal quando o conteúdo muda… |
| `scope-guard.yml` | pr+push+manual | `memory/decisions/0283-handoff-loop-zero-paste.md` +18 | Scope Guard (anti-drift) |
| `screen-coverage-gate.yml` | pr | `memory/decisions/0343-promove-adr-gate-required-emenda-0341.md` +16 | Screen Coverage Gate (catraca de cobertura) |
| `screen-grades-ratchet.yml` | pr | `memory/decisions/0373-screen-grades-ratchet-required-emenda-0314.md` +11 | Screen grades ratchet (nota 16-dim de tela não desce vs origin/main · cobre 2 vetores: baixar o valor e apagar o item) |
| `screen-smoke-after-merge.yml` | manual | `memory/decisions/0164-screen-review-pdca-tela-smoke-pos-merge.md` +18 | Screen Smoke After Merge (fase C do PDCA MWART — smoke visual REAL pós-deploy via Playwright headless + OpenAI vision, runner ubuntu; dispara por workflow_run após deploy… |
| `sdd-scorecard-publish.yml` | cron+manual | `memory/requisitos/_Governanca/roadmap/P01-reconectar-read-side-floor.md` +16 | SDD floor commit-back — publica o floor vivo (branch órfã governance/nightly-floor) em governance/sdd-scorecard.json no main (P01/Gap-1a · ADR 0279) |
| `sdd-scorecard-ratchet.yml` | pr+manual | `memory/requisitos/_Governanca/roadmap/P14-catraca-floor-morde-no-required.md` +7 | SDD Scorecard Ratchet (2º dente SDD · GT-G3 — métrica armada não regride; hard, candidato a required; ADR 0275 §3) |
| `sdd-scorecard.yml` | pr+cron+manual | `memory/decisions/0331-anti-duplicacao-work-claim-gate.md` +33 | SDD Scorecard meta-catraca (advisory · determinismo + staleness + ratchet vs baseline — GT-G3, ADR 0275) |
| `sells-datas-trocadas.yml` | push+manual | — | Vendas com dia e mês trocados — roda sells:datas-trocadas --json (só leitura, sem modo de correção) no Hostinger via SSH (receita do route-hits-export.yml) uma vez quando… |
| `sells-pest.yml` | pr+push+manual | `memory/requisitos/Sells/SPEC.md` +28 | Sells · Pest (MySQL) |
| `sells-v3-dominio-gate.yml` | pr+push+manual | `memory/requisitos/Sells/SPEC.md` +1 | Sells V3 Domínio — parcelas · fiscal · comissão · colunas (vitest · JUnit → manifesto G-7) |
| `shipped-log-cron.yml` | cron+manual | `memory/licoes-rejeitadas.md` +6 | Shipped log cron (auto-PR + auto-merge · regenera registro de entrega do cycle · porta de saída ADR 0294) |
| `shipped-log-gate.yml` | pr+cron+manual | `memory/proibicoes-essencial.md` +6 | Shipped log gate (advisory · freshness do registro de entrega via --check · porta de saída ADR 0294) |
| `spreadsheet-pest.yml` | pr+push+manual | `memory/requisitos/Spreadsheet/RUNBOOK-spreadsheet-index.md` +4 | Spreadsheet · Pest (MySQL) |
| `status-badge-fidelity-gate.yml` | pr+push+manual | (só sessão/handoff · 2) | StatusBadge Fidelity — pílula de status fiel ao protótipo (rounded-full · token -soft/-fg dark-aware) |
| `stylelint-gate.yml` | pr+push+manual | `memory/requisitos/Infra/SPEC.md` +5 | Stylelint CSS anti-drift (G5 · ADR 0209) |
| `system-map.yml` | pr+cron+manual | `memory/decisions/0492-proibicoes-boot-sem-limites-das-lapides.md` +24 | system-map (automação) — regenera memory/reference/PAINEL-SISTEMA.md, memory/requisitos/Jana/ARCHITECTURE.md e ONBOARDING-AGENTE-GERADO.md das fontes canônicas. Painel de… |
| `telas-a-pedido.yml` | pr | — | Telas a pedido — a etiqueta `testar-telas` roda as suítes de tela inteiras no envio atual do PR (visual-regression.yml e e2e-gate.yml por workflow_call) |
| `textos-de-venda-promessas.yml` | pr+manual | — | Textos de venda · promessas provadas — roda usabilidade-historico.mjs --promessas no memory/requisitos/Cms/TEXTOS-DE-VENDA.md contra governance/usabilidade-historico.json… |
| `tier0-guards-advisory.yml` | pr+push | `memory/decisions/0314-poda-gates-onda-2-lei-fusoes.md` +3 | Tier-0 guards (WithoutGlobalScopes + BusinessId) |
| `typecheck-gate.yml` | pr+push+manual | — | TypeScript (ratchet vs baseline) — catraca de erros do `tsc --noEmit` por par arquivo\|codigoTS vs config/typecheck-baseline.json. Congela o debito atual e reprova so REGR… |
| `uc-critico-guard.yml` | pr+manual | — | Casos críticos (aviso) — comentário no PR quando um caso [T0]/[V0]/[E0] é removido, perde a marca, muda o Aceite, ou perde/pula o teste que o cita. Autorização = rótulo u… |
| `ui-architecture-gate.yml` | pr+push+manual | `memory/decisions/0271-revisao-gates-ci-estado-real-required-e-subtracao-segura.md` +12 | UI architecture gate |
| `usabilidade-historico-publish.yml` | cron+manual | `memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md` | Usabilidade por tarefa — série histórica: colhe o artifact usabilidade-tarefas de TODOS os runs do e2e-gate no main (push + agendamento) ainda fora da série, aterrissa em… |
| `verticais-pest.yml` | pr+push+manual | `memory/requisitos/ComunicacaoVisual/SPEC.md` +44 | Verticais · Pest (MySQL) — ComunicacaoVisual/Repair/Vestuario rodam no MySQL real (skip no sqlite = verde mente); catraca allowlist verde |
| `visual-regression.yml` | pr+cron+manual+chamado | `memory/decisions/0411-snapshot-de-pixel-fora-do-passo-3-da-0409.md` +156 | Browser E2E (Pest 4 Browser) |
| `whatsapp-pest.yml` | pr+push+manual | `memory/requisitos/Whatsapp/SPEC.md` +4 | Whatsapp · Pest (MySQL) |
| `xss-content-gate.yml` | pr+push | — | XSS content ratchet (.tsx · dSIH + scheme · funde dsih-gate + scheme-gate · oráculo de conteúdo) |

## 2. Hooks (PreToolUse/PostToolUse/SessionStart) — 52 arquivos

> Fonte viva com evento×matcher×sinal-de-bloqueio: **`.claude/hooks/_HOOKS-INDEX.md`** (auto-gerado).
>
> `Invocador` = o par `evento(matcher)` que o `.claude/settings.json` registra — quem de fato
> dispara o hook. `—` aqui significa hook NO DISCO E FORA DO WIRING: existe e nunca roda.

| Hook | Invocador | Evidência | Documento | Descrição (cabeçalho) |
|---|---|---|---|---|
| `audit-creates-tasks.mjs` | PostToolUse(Write\|Edit) | — | `memory/decisions/0234-automation-registry-mcp.md` +8 | Hook PostToolUse(Write) — detecta tasks órfãs em audit doc + propõe tasks-create MCP. |
| `block-ancora-no-olho.mjs` | PreToolUse(Read\|Glob\|Grep) | test | `memory/decisions/0326-trava-ancora-compare-fingerprint.md` +13 | PreToolUse(Read): print de auditoria NÃO é âncora de design. |
| `block-askq-execution-menu.mjs` | PreToolUse(AskUserQuestion) | test + hook-bites | `memory/reference/feedback-recomendado-quando-tecnico.md` +12 | enforcement POR MÁQUINA da regra |
| `block-automem.mjs` | PreToolUse(Write\|Edit\|MultiEdit) | test | `memory/decisions/0299-figma-nao-e-fonte-de-design.md` +14 | PreToolUse:Write\|Edit\|MultiEdit (PORTE cross-plataforma do .ps1). |
| `block-bom-encoding.mjs` | PreToolUse(Write\|Edit\|MultiEdit) | test | `memory/decisions/0224-hooks-block-vs-advisory-claude-4.8-aware.md` +3 | PreToolUse:Write\|Edit\|MultiEdit (PORTE cross-plataforma do .ps1). |
| `block-brl-values-in-memory.mjs` | PreToolUse(Write\|Edit\|MultiEdit) | — | `memory/decisions/0407-regra-brl-protege-valor-de-cliente-no-canon-nao-numero-em-artefato.md` +15 | BLOQUEIA Write/Edit/MultiEdit que introduza valor BRL |
| `block-claim-without-evidence.mjs` | PreToolUse(Bash) | test | `memory/decisions/0224-hooks-block-vs-advisory-claude-4.8-aware.md` +10 | PreToolUse:Bash (PORTE cross-plataforma do .ps1). |
| `block-design-sync-without-optin.mjs` | PreToolUse(DesignSync) UserPromptSubmit(*) | test | `memory/decisions/0315-design-sync-claude-design-vs-cowork-charter.md` +13 | claude.ai/design NÃO é fonte de design canônica. |
| `block-destructive.mjs` | PreToolUse(Bash) | test + hook-bites | `memory/decisions/0224-hooks-block-vs-advisory-claude-4.8-aware.md` +72 | PreToolUse:Bash (PORTE cross-plataforma do .ps1). |
| `block-edit-authority-generated.mjs` | PreToolUse(Write\|Edit\|MultiEdit) | test | `memory/licoes-rejeitadas.md` | PreToolUse:Write\|Edit\|MultiEdit. |
| `block-figma-without-optin.mjs` | PreToolUse(mcp__.*figma.*\|mcp__.*__(use_figma\|get_desig…) UserPromptSubmit(*) | test | `memory/decisions/0315-design-sync-claude-design-vs-cowork-charter.md` +9 | Figma NÃO é fonte de design (block determinístico por tool_name). |
| `block-instrumento-sem-porta-viva.mjs` | PreToolUse(Glob\|Grep\|Bash) | hook-bites | `memory/decisions/0353-maquina-evolucao-reguas-looping.md` +15 | PreToolUse:Glob\|Grep. |
| `block-memory-drift.mjs` | PreToolUse(Write\|Edit\|MultiEdit) | test | `memory/decisions/0377-append-only-adr-excecao-por-label-emenda-0094.md` +29 | PreToolUse:Write\|Edit\|MultiEdit (PORTE cross-plataforma do .ps1). |
| `block-merge-markers.mjs` | PreToolUse(Write\|Edit\|MultiEdit) | test | `memory/decisions/0224-hooks-block-vs-advisory-claude-4.8-aware.md` +6 | PreToolUse:Write\|Edit\|MultiEdit (PORTE cross-plataforma do .ps1). |
| `block-mwart-violation.mjs` | PreToolUse(Write\|Edit\|MultiEdit) | test + hook-bites | `memory/decisions/0224-hooks-block-vs-advisory-claude-4.8-aware.md` +90 | PreToolUse:Write\|Edit\|MultiEdit (PORTE cross-plataforma do .ps1). |
| `block-routes-string-legacy.mjs` | PreToolUse(Write\|Edit\|MultiEdit) | test | `memory/decisions/0224-hooks-block-vs-advisory-claude-4.8-aware.md` +6 | PreToolUse:Write\|Edit\|MultiEdit (PORTE cross-plataforma do .ps1). |
| `block-skill-design-sync-without-optin.mjs` | PreToolUse(Skill) | test | `.claude/runbooks/design-sync-push.md` +1 | gateia a INVOCAÇÃO da skill /design-sync |
| `block-sonda-que-mente.mjs` | PreToolUse(Bash\|PowerShell\|Monitor) | — | `memory/proibicoes-essencial.md` +19 | PreToolUse, BLOQUEIA (exit 2) os pares P*; o A1 só AVISA |
| `block-test-fora-ct100.mjs` | PreToolUse(Bash\|PowerShell\|Monitor) | test + hook-bites | `memory/proibicoes-essencial.md` +18 | PreToolUse (PORTE cross-plataforma do .ps1). |
| `block-test-without-red.mjs` | PreToolUse(Write\|Edit\|MultiEdit) | test | `memory/decisions/0492-proibicoes-boot-sem-limites-das-lapides.md` | PreToolUse:Write\|Edit\|MultiEdit (PORTE cross-plataforma do .ps1). |
| `brief-fetch-curl.mjs` | SessionStart(*) | test | `memory/requisitos/Infra/SPEC.md` +22 | SessionStart (PORTE cross-plataforma do brief-fetch-curl.ps1). |
| `charter-da-tela-que-o-controller-serve.mjs` | PreToolUse(Read) | test + hook-bites | `memory/reference/FLUXO-MAQUINAS.md` +1 | PreToolUse:Read. ADVISORY (nunca bloqueia). |
| `charter-validate.mjs` | PreToolUse(Write\|Edit\|MultiEdit) | test + hook-bites | `memory/decisions/0433-fonte-do-prototipo-passa-ao-git.md` +17 | PreToolUse:Write\|Edit\|MultiEdit (PORTE cross-plataforma do .ps1, advisory). |
| `check-skills-fresh.mjs` | SessionStart(*) | test | (só sessão/handoff · 2) | SessionStart (PORTE cross-plataforma do .ps1, advisory). |
| `commit-discipline-check.mjs` | PreToolUse(Bash) | test + hook-bites | `memory/decisions/0224-hooks-block-vs-advisory-claude-4.8-aware.md` +7 | PreToolUse:Bash (PORTE cross-plataforma do .ps1). |
| `design-agente-ativa.mjs` | UserPromptSubmit(*) | — | `memory/decisions/0438-artefato-substitui-cowork-como-superficie-do-prototipo.md` +10 | ativa no momento a política do designer-agente v2. |
| `design-compare-protocol.mjs` | UserPromptSubmit(*) | — | `memory/reference/FLUXO-DESIGN.md` +12 | Hook UserPromptSubmit — ATIVA o protocolo de comparação design×prod (LC-06, strike 2). |
| `diag-pretooluse-trace.mjs` | PreToolUse(Skill\|DesignSync\|design-login) | — | `memory/decisions/0315-design-sync-claude-design-vs-cowork-charter.md` +3 | INSTRUMENTO DE DIAGNÓSTICO (NÃO é um gate). |
| `doc-fora-do-rag.mjs` | PreToolUse(Write) | test | `memory/reference/como-escrever-doc-para-o-rag.md` +5 | PreToolUse:Write. ADVISORY (nunca bloqueia). |
| `ds-preview-materialize.mjs` | SessionStart(*) | test | (só sessão/handoff · 1) | Hook SessionStart — reporta quantas refs `_ds/` o shell do espelho carrega. |
| `force-r12-closing-signal.mjs` | UserPromptSubmit(*) | — | `memory/decisions/0234-automation-registry-mcp.md` +8 | Hook UserPromptSubmit — FORÇA R12 PROTOCOLO ao detectar sinal de fechamento. |
| `git-base-freshness-guard.mjs` | SessionStart(*) | test | `memory/reference/prototipo-ui/PROTOCOL.md` +16 | Hook SessionStart — GUARD de base fresca vs `origin/main`. |
| `handoff-inline.mjs` | SessionStart(*) | test | `memory/08-handoff.md` +2 | SessionStart (PORTE cross-plataforma do comando PowerShell INLINE do settings.json). |
| `licoes-code-two-strikes.mjs` | SessionStart(*) | test | `memory/decisions/0391-regime-de-evolucao-por-loops-blade-fora.md` +27 | SessionStart (PORTE cross-plataforma do .ps1, advisory). |
| `loop-fechar-check.mjs` | SessionStart(*) | test | `memory/decisions/0391-regime-de-evolucao-por-loops-blade-fora.md` +12 | SessionStart (PORTE cross-plataforma do .ps1, advisory). |
| `maquinas-inventario-no-commit.mjs` | PreToolUse(Bash) | test | `memory/reference/FLUXO-MAQUINAS.md` +5 | o INVOCADOR do `--write` (PreToolUse · Bash · `git commit`) |
| `memory-pending.mjs` | Stop(*) | test | `.claude/commands/sync-mem.md` +2 | Stop (PORTE cross-plataforma do .ps1, advisory). |
| `memory-schema-guard.mjs` | PreToolUse(Write\|Edit\|MultiEdit) | hook-bites | `memory/08-handoff.md` +8 | PreToolUse:Write\|Edit\|MultiEdit em memory/** e charters. |
| `modulo-preflight-warning.mjs` | PreToolUse(Write\|Edit\|MultiEdit) | test + hook-bites | `memory/decisions/0225-skills-tier-a-recalibracao-claude-4.8.md` +13 | PreToolUse:Write\|Edit\|MultiEdit (PORTE cross-plataforma do .ps1, advisory). |
| `nudge-auditoria-resposta.mjs` | Stop(*) | test | — | Stop (advisory). Checklist de auditoria ANTES de responder. |
| `nudge-diagnosis-without-evidence.mjs` | Stop(*) | test | `memory/LICOES_CODE.md` | Stop (PORTE cross-plataforma do .ps1, advisory · estende R1). |
| `nudge-recommend-not-menu.mjs` | Stop(*) | test | `memory/decisions/0262-governanca-escala-com-o-time.md` +1 | Stop (PORTE cross-plataforma do .ps1, advisory · R13/ADR 0233). |
| `nudge-test-contract-anchor.mjs` | PreToolUse(Write\|Edit\|MultiEdit) | test | `memory/decisions/0492-proibicoes-boot-sem-limites-das-lapides.md` +2 | PreToolUse:Write\|Edit\|MultiEdit (PORTE cross-plataforma do .ps1, advisory). |
| `php-syntax-after-write.mjs` | PostToolUse(Write\|Edit\|MultiEdit) | test + hook-bites | `memory/08-handoff.md` +4 | PostToolUse:Write\|Edit\|MultiEdit. |
| `pii-redactor.mjs` | — | test | `memory/decisions/0416-pii-redactor-arquivado-emenda-0224.md` +15 | PreToolUse:Bash (PORTE cross-plataforma do .ps1). |
| `post-merge-ui-smoke-required.mjs` | PostToolUse(Bash) PreToolUse(Bash) PreToolUse(mcp__computer-use__screenshot\|mcp__[Cc]laude…) | test + hook-bites | `memory/decisions/0224-hooks-block-vs-advisory-claude-4.8-aware.md` +10 | PostToolUse:Bash + PreToolUse:Bash\|browser-MCP |
| `preflight-new-capability.mjs` | PreToolUse(Write\|Edit\|MultiEdit) | test + hook-bites | (só sessão/handoff · 3) | PreToolUse:Write (PORTE cross-plataforma do .ps1, advisory). |
| `tema-owner-advisory.mjs` | PreToolUse(Write\|Edit\|MultiEdit) | test + hook-bites | `memory/licoes-rejeitadas.md` +2 | PreToolUse:Write (ADVISORY, allow · ADR 0224/0314). |
| `tier-a-banner.mjs` | SessionStart(*) | test | `memory/requisitos/ADS/BRIEFING.md` +6 | SessionStart (PORTE cross-plataforma do tier-a-banner.ps1). |
| `vista-publicada-padrao.mjs` | PreToolUse(Artifact) | test | `memory/reference/VISTAS-PUBLICADAS.md` +2 | PreToolUse:Artifact. ADVISORY (nunca bloqueia). |
| `warn-red-first.mjs` | PreToolUse(Write\|Edit\|MultiEdit) | test | `memory/LICOES_CODE.md` +1 | PreToolUse:Write\|Edit\|MultiEdit (PORTE cross-plataforma do .ps1). |
| `whats-active-troca-de-alvo.mjs` | PreToolUse(Bash\|PowerShell\|Monitor) PreToolUse(Write\|Edit\|MultiEdit) | test | `.claude/skills/session-start-check/SKILL.md` +3 | AVISA (não bloqueia) quando um Edit/Write adota um ALVO |

## 3. Skills — 78

> Fonte viva com Tier/auto_trigger: **`.claude/skills/_SKILLS-INDEX.md`** (auto-gerado do frontmatter).
>
> **Invocador não é derivável** aqui: skill dispara por casamento de `description` (semântico),
> e o `Tier` já é o eixo de ativação. As 40 de 74 que aparecem em hook/workflow/script são
> MENÇÃO (o hook nudga a skill), não invocação — chamar isso de invocador seria medir outra
> propriedade. **Evidência** idem: não existe fixture boa/ruim de skill (medido: 0 de 74).

| Skill | Tier | Documento | Descrição (início) |
|---|---|---|---|
| `alinhar-tela` | B | `memory/requisitos/Cliente/audits/ALINHAMENTO-cliente-2026-06-22.md` +2 | Use quando Wagner pedir "alinhar a tela X", "ligar a máquina da tela Y", "o que já tem pronto e o que falta na tela Z", "fidelidade spec↔código de <Mo… |
| `aplicar-prototipo` | B | `memory/decisions/0325-import-prototipo-designsync-pull-direto.md` +38 | ATIVAR quando Wagner pedir para comparar ou aplicar protótipo no produto, inclusive várias telas. |
| `audit-constituicao` | C | `memory/decisions/0120-reverse-supersession-metadata-housekeeping.md` +4 | ATIVAR quando user pedir "audit pós-constituição", "/audit-constituicao", "consolidação geral", "revisão geral desde a constituição", OU trimestralmen… |
| `audit-to-backlog` | B | `memory/decisions/0213-audit-creates-tasks-loop-fechado.md` +7 | ATIVAR quando user pedir "transformar audit em tasks", "levar audit X pro backlog", "criar tasks do audit", "/audit-to-backlog <doc>", OU quando agent… |
| `automem-pending` | B | `memory/decisions/0131-tiering-memoria-canonico-local-segredo.md` +8 | BLOQUEADOR — quando user mencionar tópico/módulo OU Edit/Read em path com auto-mem stale pendente migração (ADR 0061), esta skill carrega manifesto AU… |
| `avaliar-modulo` | B | `memory/decisions/0155-module-grade-v3-sub-dimensoes-gate-ci.md` +14 | ⚰️ APOSENTADA (ADR 0399, 2026-09-15) — NÃO ATIVAR: `php artisan module:grade` não existe mais; para estado de módulo use o BRIEFING, `module-surface.m… |
| `brief-first` | B | `memory/decisions/0091-daily-brief.md` +65 | BLOQUEADOR — antes de qualquer outra tool MCP, Read, Glob, Grep ou ação no |
| `brief-update` | B | `memory/decisions/0270-ciclo-de-vida-da-informacao-porta-unica-destilacao-decaimento.md` +47 | Use SEMPRE depois de commit/merge de PR que altere capacidades, diferenciais, score Capterra, UX visível, ou gaps de um módulo do oimpresso. |
| `charter-first` | B | `memory/decisions/0102-s6-charter-capterra-postmortem-s7-backlog.md` +62 | BLOQUEADOR — ANTES de editar qualquer .tsx que tenha .charter.md ao lado (ex Index.tsx + Index.charter.md), chame tool MCP `charter-fetch <page-id>` p… |
| `charter-write` | B | `memory/decisions/0102-s6-charter-capterra-postmortem-s7-backlog.md` +47 | ATIVAR quando user pedir "criar charter da tela X", "escrever charter pra /caminho", "gerar charter de Index.tsx Y", "novo charter Page", "/charter-wr… |
| `cliente-discovery` | B | `memory/requisitos/_DesignSystem/RUNBOOK-design-deep.md` +5 | ATIVAR quando Wagner pedir /cliente-discovery, "entrevistar cliente X", "fazer discovery do cliente Y", "criar persona pra <pessoa>", "vou visitar cli… |
| `cockpit-runbook` | C | `memory/decisions/0104-processo-mwart-canonico-unico-caminho.md` +41 | Generates a detailed RUNBOOK.md or audits a screen against the Chat Cockpit pattern (ADR 0039) for the oimpresso ERP. |
| `commit-discipline` | A | `memory/decisions/0208-larastan-baseline-ratchet.md` +114 | Use ANTES de git commit ou git push em qualquer PR do oimpresso. |
| `comparar-design-prod` | B | `memory/requisitos/Jana/Index-visual-comparison.md` +20 | BLOQUEADOR de eyeball — ATIVAR SEMPRE que a tarefa envolver COMPARAR design/protótipo com tela em produção ou declarar que estão iguais. |
| `comparativo-do-modulo` | B | `memory/decisions/0213-audit-creates-tasks-loop-fechado.md` +53 | ATIVAR quando user pedir "comparar módulo X com mercado", "auditar escopo do módulo Y", "o que falta no módulo Z vs estado da arte", "inventário aprov… |
| `constituicao-ui-aware` | B | `memory/decisions/0187-constituicao-ui-v2-ponteiro-canon.md` +8 | Use SEMPRE antes de Edit/Write em qualquer `resources/js/Pages/<X>/*.tsx`, `resources/js/Components/shared/**/*.tsx`, `resources/css/cockpit.css`, `re… |
| `cowork-prototype-replication` | B | `memory/decisions/0171-oficinaauto-ativacao-piloto-martinho-faseada.md` +10 | ATIVAR quando user pedir "fazer layout estado-da-arte", "replicar protótipo Cowork", "espelhar visual-source.html", "transformar prototipo-ui/* em Ine… |
| `criar-modulo` | B | `memory/decisions/0137-modules-oficinaauto-qualificada.md` +55 | Use ao criar novo módulo Laravel modular (nWidart) no oimpresso — qualquer pasta nova em `Modules/<Nome>/`, ou pedido explícito "criar módulo", "novo … |
| `criar-staging` | B | `memory/decisions/0235-staging-ct100-clone-anonimizado.md` +1 | ATIVAR quando user pedir "criar staging", "ambiente de homologação/homolog", "replicar produção pra teste", "subir/recriar/atualizar staging.oimpresso… |
| `curador` | B | `memory/requisitos/Arquivos/RUNBOOK-ingestao-documentos.md` +5 | ATIVAR quando user pedir "ingerir conhecimento", "triar D:\\Conhecimento", "organizar arquivos do computador", "ler tudo e classificar", "/curador <su… |
| `design-deep-analysis` | B | `memory/requisitos/_DesignSystem/framework-15-dimensoes.md` +13 | ATIVAR quando Wagner pedir /design-deep <persona-slug>, "analisar visualmente tela X pra persona Y", "design profundo da tela <Z>", OU em refator visu… |
| `design-memoria-reprocess` | B | `memory/decisions/0236-governanca-evolucao-doc-design.md` +4 | ATIVAR quando (a) o Claude Design enviar handoff com bloco `## new_design_memories`; |
| `doc-projeto-abas` | B | `.claude/agents/doc-projeto.md` | ATIVAR quando o Wagner pedir um documento de projeto no Claude Docs (plano, manual, análise, levantamento, "o que falta", pedidos a órgãos) ou pedir p… |
| `encerrar-sessao` | B | `memory/reference/PROTOCOLO-WAGNER-SEMPRE.md` +14 | BLOQUEADOR — ATIVAR SEMPRE que user disser "encerrar sessão", "fim de sessão", "vamos parar", "continua depois", "salvar tudo", "salve as memórias", "… |
| `feedback-capture` | B | `memory/requisitos/Jana/LICOES-OPERACAO.md` +7 | ATIVAR quando Wagner colar feedback de cliente real OU disser "Daniela reclamou X", "Larissa pediu Y", "Kamila falou que Z", "Jair quer W", "via Whats… |
| `feedback-dashboard` | B | `.claude/skills/feedback-capture/SKILL.md` +1 | ATIVAR quando Wagner pedir "/feedback-dashboard", "mostra feedback", "como está o feedback", "que feedback tem aberto", "feedback do <cliente>", "feed… |
| `funcao-scorecard` | B | `memory/decisions/proposals/2026-07-21-funcao-scorecard-opiniao-ancorada-rubrica.md` +6 | ATIVAR quando [W] pedir "o que você acha dessas funções", "concorda com essa função?", "avalie as funções do <arquivo>", "parecer do ProductUtil", "/f… |
| `gerente-fila` | B | `.claude/skills/gerente-usabilidade/SKILL.md` | ATIVAR quando Wagner pedir "gerencie o merge", "gerente da fila", "cuida da fila de PRs", "placar dos playbooks", "qual o placar", "despacha as próxim… |
| `gerente-usabilidade` | B | — | ATIVAR quando Wagner pedir "gerente de usabilidade", "usabilidade do sistema inteiro", "suba a nota de todas as telas", "continua a usabilidade", "pla… |
| `governance-pr-summary` | B | `memory/requisitos/SRS/DEPRECATION-PLAN.md` +8 | Use ANTES de `gh pr create` em qualquer branch que toque Modules/<X>/. |
| `hostinger-dns-autonomy` | A | `memory/decisions/0225-skills-tier-a-recalibracao-claude-4.8.md` +11 | BLOQUEADOR Tier A — ATIVAR antes de pedir Wagner pra criar/editar DNS record, qualquer ação Hostinger painel/UI, OU sempre que agente cogitar "pode vo… |
| `incident-done-checklist` | A | `memory/decisions/0216-deploy-webhook-rodar-composer-dump-autoload.md` +12 | BLOQUEADOR — ATIVAR antes de declarar "incident fechado" / "está pronto" / "feature funcionando" / encerrar sessão de fix em prod, e SEMPRE que agente… |
| `inertia-defer-default` | B | `memory/decisions/0155-module-grade-v3-sub-dimensoes-gate-ci.md` +42 | Use SEMPRE antes de Edit em qualquer Controller que chama `Inertia::render(...)` no oimpresso (qualquer `Modules/<X>/Http/Controllers/**/*Controller.p… |
| `jana-arch` | B | `memory/requisitos/Jana/RUNBOOK-chat.md` +10 | Use ao trabalhar em Modules/Jana/ ou ao tocar memória/IA do projeto. |
| `jana-brief-concierge` | B | `memory/requisitos/Jana/RUNBOOK-jana-pro-concierge.md` +4 | ATIVAR quando user (Wagner) colar/citar um JSON com chaves `version`, `business_id`, `sources` (vendas/inadimplencia/tickets/nfe/oportunidades) OU ped… |
| `jana-recall-flow` | B | `memory/decisions/0148-cascade-review-onda-6-memoria-senior-98.md` +8 | Use ao tocar Modules/Jana/Services/Memoria/, ContextSnapshotService, recall hybrid (Meilisearch + HyDE + reranker), MCP memory sync (git→DB→Scout), ou… |
| `mcp-first` | B | `memory/decisions/0095-skills-tiers-convencao-interna.md` +36 | ATIVAR antes de Read/Glob/Grep em memory/, ler ADR/session/spec do projeto, buscar conhecimento canônico do oimpresso, criar arquivo em ~/.claude/proj… |
| `memory-first-secret-search` | A | `memory/decisions/0215-secrets-governance-5-camadas-automaticas.md` +13 | BLOQUEADOR Tier A — ATIVAR ANTES de qualquer busca por token / API key / password / SSH key / credential / secret. |
| `memory-schema-preflight` | B | `memory/requisitos/_Governanca/programa-ondas/onda-0-fundacao/0a-adr-proposta.md` +22 | ATIVAR ANTES de Write/Edit em `memory/requisitos/**/SPEC.md`, `RUNBOOK*.md`, `BRIEFING.md`, `memory/decisions/*.md`, `memory/sessions/*.md`, `memory/h… |
| `memory-sync` | B | `memory/decisions/0130-handoff-append-only-mcp-first.md` +22 | ATIVAR após criar/editar arquivo em memory/, atualizar SPEC.md/TEAM.md, salvar ADR/session log, ou usar trigger "salve no cofre"/"guarde"/"grave na me… |
| `meta-skill-roi-erp-autonomo` | C | `memory/decisions/0078-constituicao-uma-frase-skill-unidade-evolucao.md` +12 | ATIVAR ao criar skill nova, usar `skill:scaffold`, discutir se uma ideia merece virar skill, ou perguntar "isso vira skill?". |
| `migracao-blade-react` | B | `memory/decisions/0141-skill-migracao-blade-react.md` +44 | ATIVAR quando user pedir "migrar tela X", "migrar Blade pra React", "substituir o layout React pelo Claude Design", "planejar a migração visual em ond… |
| `migrar-modulo` | B | `memory/decisions/0152-modules-pcp-feature-wish.md` +12 | Use ao mover, renomear, ou extrair controller/módulo Laravel modular existente em `Modules/<X>/` — qualquer `git mv Modules/X Modules/Y`, `git mv Modu… |
| `migration-status` | B | (só sessão/handoff · 1) | ATIVAR quando user pedir "status migração", "% migrado {módulo}", "tabelas Firebird", "status da migração por tabelas", "dependências da migração", "/… |
| `module-completeness-audit` | B | `memory/decisions/0141-skill-migracao-blade-react.md` +27 | ATIVAR antes de marcar US como `done` (`tasks-update task_id:US-XXX-NNN status:done` ou `tasks-update from:review to:done`), OU quando user pedir "aud… |
| `module-grades-gate` | C | `memory/decisions/0261-enforcement-faseado-gates-ci.md` +52 | ⚰️ APOSENTADA (ADR 0399, 2026-09-15) — NÃO ATIVAR: o gate, o baseline e o comando `module:grade` foram deletados; aplicar as labels não destrava nada. |
| `multi-tenant-patterns` | A | `memory/decisions/0093-multi-tenant-isolation-tier-0.md` +126 | Use ao criar ou alterar Eloquent Model, Controller, Service, Job, Command ou Migration que toca dados de negócio (qualquer entidade com `business_id`)… |
| `mwart-comparative` | B | `memory/decisions/0107-emendation-0104-visual-comparison-gate-f3.md` +75 | Use SEMPRE antes de codar Page Inertia em migração MWART (Blade→React). |
| `mwart-process` | B | `memory/decisions/0104-processo-mwart-canonico-unico-caminho.md` +69 | Use SEMPRE que o trabalho envolva migrar tela Blade legacy → Inertia/React no oimpresso (MWART). |
| `mwart-quality` | B | `memory/decisions/0100-projectmgmt-ui-redesign.md` +33 | Use ANTES de criar/editar tela MWART (Module Web App React Transition Blade→Inertia/React) no oimpresso. |
| `officeimpresso-financial-snapshot` | B | `memory/decisions/0136-sells-grade-avancada-modo-toggle.md` +49 | ATIVAR quando user pedir "analisar receita do cliente X", "snapshot financeiro de {cliente OfficeImpresso}", "comparar 2 clientes legacy", "/financial… |
| `officeimpresso-source-analysis` | B | `memory/decisions/0137-modules-oficinaauto-qualificada.md` +20 | ATIVAR quando precisar entender comportamento real de uma tela/feature do OfficeImpresso legacy (Delphi WR Comercial) — em vez de inferir via probes n… |
| `oimpresso-cc-watcher-setup` | C | `memory/decisions/0122-admin-center-ct100.md` +11 | Configura o watcher local do Claude Code que sincroniza ~/.claude/projects/*.jsonl com o MCP server do oimpresso (cc-search cross-dev). |
| `oimpresso-stack` | C | `memory/decisions/0076-skills-db-primary-git-destino-drift-alert.md` +12 | Use ao iniciar trabalho no oimpresso ou ao entrar num módulo novo. |
| `oimpresso-team-onboarding` | C | `memory/decisions/0131-tiering-memoria-canonico-local-segredo.md` +24 | Configura ou valida acesso ao MCP server da empresa oimpresso (Wagner/Felipe/Maiara/Luiz/Eliana). |
| `pageheader-canon` | B | `memory/decisions/0185-drawer-760-canon-entidades-cadastrais.md` +21 | ATIVAR ao aplicar o PageHeader canon (ADR 0180/0182/0189/0190) num módulo — user pede "aplicar pageheader canon no módulo X", "padronizar header do <M… |
| `personas-resolve` | B | `.claude/skills/feedback-capture/SKILL.md` +1 | BLOQUEADOR Tier A — ATIVAR ANTES de qualquer Edit/Write/MultiEdit em arquivos de `resources/js/Pages/**/*.tsx` ou criação de tela nova. |
| `pr-ui-judge-manual` | C | `memory/requisitos/_DesignSystem/CHANGELOG.md` +4 | Use quando Wagner pedir "avaliar PR <número> contra Constituição UI v2", "rodar judge no PR X", "review semântico do PR Y", "/pr-ui-judge <PR#>", "sco… |
| `pre-adr-introspect` | B | `memory/decisions/0304-alocacao-numero-ciente-trabalho-em-voo.md` +7 | ATIVAR ANTES de qualquer Write em `memory/decisions/NNNN-*.md` (ADR nova) OU antes de propor schema novo (`database/migrations/*.php` que adiciona col… |
| `pre-decisao-git-first` | B | — | ATIVAR ANTES de interromper o Wagner com uma dúvida durante o desenvolvimento — sempre que for usar AskUserQuestion, escrever "não sei se...", "qual v… |
| `precisao-literal` | B | `memory/reference/metodo-precisao-literal.md` +1 | ATIVAR quando user pedir "compare com o protótipo", "avalie precisão", "que % literal", "ficou idêntico?", "compare lado a lado", "nota da paridade", … |
| `preflight-modulo` | B | `memory/decisions/0225-skills-tier-a-recalibracao-claude-4.8.md` +35 | BLOQUEADOR — ATIVAR ANTES de qualquer Edit/Write/MultiEdit em Modules/<X>/. |
| `proxmox-docker-host` | C | `memory/requisitos/Whatsapp/SPEC.md` +12 | Use ao mexer com infra Proxmox/CT 100/containers Docker do oimpresso. |
| `publication-policy` | B | `memory/decisions/0040-policy-publicacao-claude-supervisiona.md` +39 | Use ANTES de qualquer git push, abertura/merge de PR, deploy em produção, mudança em .env de produção, ou postagem externa (blog, rede social, email c… |
| `reguas-do-sistema` | B | `memory/decisions/0333-emenda-0330-eixo-rodar-e-observar-submedido.md` +22 | ATIVAR quando Wagner pedir "grade de réguas", "onde sou fraco vs mercado", |
| `runtime-rules-hostinger-ct100` | B | `memory/decisions/0216-deploy-webhook-rodar-composer-dump-autoload.md` +17 | Use ANTES de SSH no Hostinger, composer install/update em servidor, criar git worktree em servidor, ou qualquer comando que envolva laravel/mcp, larav… |
| `screen-grade` | B | `memory/decisions/0320-programa-ondas-regua-correcao.md` +36 | ATIVAR quando user pedir "nota da tela X", "gradear tela Y", "/screen-grade Sells/Create", "qual a maturidade da tela Z", "pré-flight da tela W", "scr… |
| `sdd-avaliar` | C | `memory/decisions/0278-arquitetura-rede-ia-duravel-anti-vazamento.md` +17 | Use ANTES de promover qualquer gate SDD a required (calendário ADR 0275), AO |
| `session-start-check` | B | `memory/decisions/0119-paralelismo-sessoes-whats-active-tier-1.md` +13 | ATIVAR depois do brief-first em toda sessão. |
| `sidebar-menu-arch` | B | `memory/decisions/0180-sidebar-v3-5-grupos-ghosts-header.md` +21 | Reconhecer, auditar e modificar a arquitetura do sidebar do AppShellV2 — DataController por módulo + agrupamento visual via SIDEBAR_GROUPS no frontend… |
| `smoke-prod-evidence` | B | `memory/decisions/0224-hooks-block-vs-advisory-claude-4.8-aware.md` +20 | ATIVAR antes de declarar "funcionando", "smoke OK", "deploy ok", "está rodando". |
| `tela-smoke-pos-merge` | B | `memory/decisions/0164-screen-review-pdca-tela-smoke-pos-merge.md` +16 | ATIVAR após PR mergeado que toca resources/js/Pages/**/*.tsx OU quando Wagner pedir "smoke a tela X", "validar tela X visualmente", "ver como ficou te… |
| `ticket-triage` | B | `memory/decisions/0141-agents-tool-use-pattern-claude-code.md` +11 | ATIVAR quando user pedir "analise esse ticket", "triage", "vale a pena atender X?", "qual a prioridade", "esse cliente é importante?", "score do ticke… |
| `triagem-tickets-dev` | B | `memory/decisions/proposals/2026-12-01-lista-de-vistas-do-prototipo.md` | ATIVAR quando o usuário colar uma LISTA de tickets/pendências de desenvolvimento (várias telas ou módulos de uma vez) ou pedir "triagem dos tickets", … |
| `ui-component-creator` | B | `memory/requisitos/NfeBrasil/SPEC.md` +8 | Use ao criar/modificar componentes React (Pages Inertia, sub-componentes em _components/, ou shareds em Components/shared/) seguindo Cockpit Pattern V… |
| `validador-modulo` | B | (só sessão/handoff · 2) | ATIVAR quando Wagner pedir "valida o módulo X inteiro", "confere a estrutura de <Mod> ligada ao protótipo", "passe adversarial do módulo <Mod>", "vali… |
| `wagner-protocol-enforce` | B | `memory/decisions/0169-errata-0168-runbook-onda-cowork-canon.md` +13 | BLOQUEADOR Tier A always-on — carrega memory/reference/PROTOCOLO-WAGNER-SEMPRE.md |
| `wagner-request-refiner` | B | `memory/decisions/0168-protocolo-wagner-sempre-tier-A-irrevogavel.md` +20 | ATIVAR quando Wagner manda múltiplos pedidos curtos não-estruturados num mesmo turno (ex: lista com 3+ items, "todo: a) b) c)", bullets numerados, scr… |

## 4. Agents (subagentes Task) — 28

> **Invocador/Evidência não são deriváveis** aqui (mesma razão das skills — agente é spawnado por
> intenção, e não há fixture de agente). Medido: 8 de 27 aparecem em script/workflow, todas como menção.

> **Coluna `Escreve?` — DERIVADA do frontmatter `tools:`** (eixo *risco*), não da prosa da
> `description`. Conta como escrita: `Write`, `Edit`, `NotebookEdit`, `Bash` — **`Bash` inclusive**, porque
> `sed -i`, `>` e `git commit` escrevem (se você discorda desse critério, ele está aqui pra ser
> discutido, não escondido). Medido agora: **28 de 28** podem escrever.
>
> ⚠️ Onde a prosa e a capacidade DISCORDAM, quem manda é a capacidade: agente que se descreve
> "read-only / nunca edita / nunca commita" e tem `Bash` está fazendo uma **promessa**, não
> operando sob **restrição**. Instrução de prompt não é mecanismo.

| Agent | Escreve? | Documento | Descrição (início) |
|---|---|---|---|
| `audit-implement-expert` | 🔴 Bash/Write/Edit | `memory/decisions/0231-processo-trabalho-canonico-especialista-por-area.md` +13 | Implementador universal de gap específico — recebe um GAP da auditoria (Fase 1 do `/audit-and-fix`), pesquisa best-of-class do gap, mini-comparativo % atual→target, e imp… |
| `audit-research-expert` | 🔴 Bash/Write | `memory/decisions/0236-scorecard-universal-entidade-arbitraria.md` +16 | Auditor universal de maturidade — recebe um TEMA (ex "reranker", "knowledge-architecture", "session-handoff", "observability"), pesquisa estado-da-arte 2025-2026, compara… |
| `audit-senior-expert` | 🔴 Bash/Write | `memory/decisions/0231-processo-trabalho-canonico-especialista-por-area.md` +15 | Auditor SÊNIOR — pesquisa profunda (5-7 WebSearch POR gap), comparativo rigoroso, dossier executável pra Onda inteira. |
| `capterra-senior` | 🔴 Write/Bash | `memory/decisions/0320-programa-ondas-regua-correcao.md` +55 | Use quando Wagner pedir "Capterra do módulo X", "compare meu módulo Y com os melhores e dá nota", "estado-da-arte profundo do módulo Z", "/capterra-senior <Modulo>", "pes… |
| `ciclo-adversary` | 🔴 Bash | `memory/requisitos/_DesignSystem/PROTOCOLO-COMPARACAO-RUNTIME.md` +30 | Adversário read-only do CICLO DE APRENDIZADO (erro → conserta → lápide §5 → ledger LC → defesa mecânica). |
| `cliente-drawer-integrar` | 🔴 Bash/Write/Edit | (só sessão/handoff · 1) | Implementador especializado da integração legacy WR Comercial/Delphi → drawer Cliente 760px (ADR 0179). |
| `como-integrar` | 🔴 Bash/Write | `memory/decisions/0200-contacts-sync-canon-amends-0197-0199.md` +30 | Use ANTES de Wagner aprovar implementação de feature nova/refactor médio no oimpresso. |
| `comunicacao-visual-expert` | 🔴 Write | `memory/requisitos/ComunicacaoVisual/CASOS-REAIS-EXTREME.md` | Especialista de domínio em Comunicação Visual industrial brasileira (CNAE 1813-0/01) — processos OS, PCP, instalação, tributação serviço vs mercadoria, NR-35 fachada, con… |
| `coordenador-paralelo` | 🔴 Write/Bash | `memory/decisions/0180-drift-numero-adr-0178-conflito-paralelo.md` +22 | Use quando Wagner pedir "coordene em paralelo X", "decompor em waves", "spawne N agents pra Y", "faça em paralelo sem invadir outras áreas", OU quando o problema admite d… |
| `cowork-to-inertia` | 🔴 Bash/Write/Edit | `memory/reference/prototipo-ui/PROTOCOL.md` +3 | Use quando Wagner mandar design Cowork pra implementar como Inertia/React real — sinais típicos "implementa essa tela", "esse design tem nota 9,75", "vou te mandar a tela… |
| `deprecar-modulo` | 🔴 Bash/Write | `memory/decisions/0301-separar-cliente-deprecar-crm-pipeline.md` +9 | Use quando Wagner decidir deprecar/aposentar um módulo Laravel modular do oimpresso (ex SRS, Officeimpresso legacy, Cms antigo, qualquer Modules/<X> em estado zumbi). |
| `design-arte` | 🔴 Write/Bash | `memory/requisitos/Sells/SPEC.md` +19 | Use quando Wagner pedir "estado da arte de design do oimpresso", "nota de design da tela X", "Capterra de design pro módulo Y", "compare meu design com Linear/Shopify/Not… |
| `doc-projeto` | ⚠️ sem `tools:` | — | ATIVAR quando o Wagner pedir para manter, atualizar ou reconciliar um documento de projeto no Claude Docs: |
| `document-relocation-adversary` | 🔴 Bash | `memory/licoes-rejeitadas.md` +2 | Adversario read-only de planos de classificacao, movimento e relink de documentacao. |
| `documentacao-sistema` | 🔴 Bash/Write/Edit | `memory/08-handoff.md` +2 | ATIVAR quando [W] pedir qualquer coisa sobre a DOCUMENTAÇÃO DO SISTEMA — "documenta o sistema", |
| `estado-da-arte` | 🔴 Write/Bash | `memory/decisions/0319-product-truth-stream-adversario-modulo-analise.md` +46 | Use quando o Wagner pedir "faça o estado da arte de X", "estado da arte de Y", "pesquise como os melhores fazem Z", "/estado-da-arte <problema>". |
| `financeiro-bridge-auditor` | 🔴 Bash/Write | `memory/requisitos/Sells/Sells-r4-cowork-kb975-2026-05-26-visual-comparison.md` +8 | Auditor especialista da bridge Sells/Compras (UltimatePOS core) → Modules/Financeiro (`fin_titulos`/`fin_titulo_baixas` via Observers). |
| `maturity-gap-expert` | 🔴 Bash/Write | `memory/requisitos/Jana/ONDA-5-DOSSIER-2026-05-13.md` +4 | Especialista em gap analysis maturidade oimpresso vs estado-da-arte 2026. |
| `memoria-senior` | 🔴 Write/Bash | `memory/decisions/0148-cascade-review-onda-6-memoria-senior-98.md` +9 | Use quando Wagner pedir "auditoria de memória", "otimizar memory/", "estado-da-arte arquitetura de memória/knowledge architecture/RAG", "compare minha memória com Mem0/Le… |
| `migracao-firebird-versoes` | 🔴 Bash/Write/Edit | `memory/reference/matriz-conhecimento-clientes-legacy.md` +4 | Use quando Wagner pedir "termine a migração", "migra os clientes legacy todos", "trate as versões diferentes Firebird", "/migrar-versoes <cliente>", "terminar Martinho", … |
| `migracao-officeimpresso` | 🔴 Bash/Write/Edit | `memory/reference/migracao-officeimpresso-pattern.md` +5 | Use quando Wagner pedir "migrar cliente legacy <hash>", "importar Firebird de <cliente>", "trazer dados Delphi pra oimpresso", "/migrar-officeimpresso <cliente>", OU quan… |
| `screen-qa-specialist` | 🔴 Bash/Write/Edit | `memory/decisions/0250-screen-qa-specialist-sustentavel.md` +5 | ATIVAR quando Wagner pedir "garantir QA da tela X", "testar a tela Y de ponta a ponta", "cobrir a tela Z", "/screen-qa <Mod>/<Tela>", "especialista de teste na tela W", "… |
| `sdd-from-source` | 🔴 Bash/Write/Edit | `memory/decisions/0351-sdd-from-source.md` +53 | ATIVAR quando [W] pedir "gera o SDD da tela X a partir do fonte", "documenta o fluxo real de <Mod>/<Tela>", "faz o SDD/casos de <Mod>/<Tela> analisando o código", "/sdd-f… |
| `tela-venda-arte` | 🔴 Write/Bash | `memory/requisitos/Sells/SPEC.md` +7 | Use quando Wagner pedir "estado da arte da tela de venda", "compare minha tela de venda com os concorrentes", "benchmark POS", "nota da minha tela de venda", "como o Blin… |
| `testador-de-maquinas` | 🔴 Bash/Write | `memory/decisions/0391-regime-de-evolucao-por-loops-blade-fora.md` +3 | ATIVAR quando [W] pedir "essa máquina morde?", "testa o gate X", "esse hook está funcionando mesmo?", "audita a máquina Y", "prova que o gate pega", "posso promover esse … |
| `wagner-understand` | 🔴 Bash/Write | `memory/decisions/0319-product-truth-stream-adversario-modulo-analise.md` +27 | ATIVAR ANTES de Claude começar a executar pedido do Wagner — especialmente quando o pedido vem cru/curto/ambíguo ("faz isso", "implementa X", "copia aquilo", screenshot c… |
| `whatsapp-arch-arte` | 🔴 Write/Bash | `memory/requisitos/Whatsapp/SPEC.md` +2 | Use quando Wagner pedir "estado da arte de arquitetura WhatsApp/mensagens", "compare minha estrutura WhatsApp com os melhores e dá nota", "auditar arquitetura técnica do … |
| `whatsapp-doctor` | 🔴 Bash/Write | `memory/requisitos/Whatsapp/runbooks/restore-auth-state.md` +15 | Use quando WhatsApp Baileys daemon der problema no CT 100 — "WhatsApp parou", "mensagem não saiu", "tá banido?", "loop de erro no daemon", "device_removed", "stream error… |

## 5. Scripts (`scripts/**`) — o gap sem índice-dono

> **Coluna `Invocador` — DERIVADA** (Trilha D · D0). Quem de fato executa o script:
> `ci` (workflow) · `npm` (package.json) · `agente` (`.claude/**`) · `script` (outro script) ·
> `php` (comando artisan/serviço). `—` = nenhum invocador encontrado; `— (só \`.test\`)` = o
> CI roda o **teste** dele, mas o script em si nunca é apontado para o repo; `?` = a varredura
> falhou (não medido — nunca leia como ausência).
>
> **Coluna `Escreve?` — DERIVADA** (eixo *risco* · Trilha D · D2). `🔴 disco` = o script chama
> API de escrita em arquivo (`writeFileSync`, `rmSync`, `mkdirSync`…); `🟢 só lê` = reporta em
> stdout e não toca o disco. Medido **com os comentários removidos** — obrigatório, não zelo: a
> nota do `SELF_REL` abaixo conta que a 1ª versão deste gerador se via como invocador dos
> scripts que ela CITA em comentário, e em 2026-08-17 o mesmo aconteceu com este eixo (o
> detector casou `git commit` escrito na prosa que explica a coluna `Escreve?` dos agents).
>
> 2 eixos MEDIDOS E REJEITADOS, com o número (pra não se tentar de novo). Corpus da medição de
> FP: `scripts/**` inteiro, **310** arquivos `.mjs/.js/.cjs` — maior que as linhas desta tabela,
> que exclui `.test.` e `node_modules/`. `git commit|push|checkout` deu **41,7%
> de FP** (12 hits, 5 só em prosa) · `--write|--apply` deu **5,9%** (68 hits, 4 em prosa) e é
> conceitualmente errado além disso, porque flag é *capacidade*, não escrita · o eixo adotado
> (`fs`) deu **0,6%** (160 hits, 1 em prosa).
>
> ⚠️ `—` **não** significa "apagar": one-shot (codemod, probe, PoC de migração) é órfão **por
> design**. O que é dívida é **medidor** órfão — a máquina existe, o teste prova que ela morde,
> e nada a executa. A matriz reporta o fato; a triagem é humana.
>
> **Coluna `Evidência` — DERIVADA** (Trilha D · D0). Prova de que a máquina MORDE, lida dos donos
> que já existem: `selftest` (par de fixtures boa/ruim rodado por `gate-selftest.mjs`) · `bite-log`
> (array do `design-gate-bites.mjs`, DR-2a da ADR 0336) · `test` (`*.test.mjs` irmão, invocado por
> algum workflow) · `test (fora do CI)` (o irmão existe mas nenhum YAML o roda — verde na máquina do
> dev, nunca no CI) · `—` (nenhuma prova).
>
> **Coluna `Documento` — DERIVADA.** É o **citador de maior precedência**, e não "o doc dono" —
> citação não prova posse. `+N` = quantos OUTROS docs também citam (é o aviso de que a escolha
> foi por regra, não por autoridade: com `+143` o dono provavelmente é outro, vá olhar).
> Precedência: `memory/decisions/` → canon raiz que o `CLAUDE.md` importa (`proibicoes.md` etc.) →
> `memory/requisitos/` → `memory/reference/` → `decisions/proposals/` → `.claude/**` → resto.
> Empate resolvido por: nome do arquivo carrega o nome da máquina → densidade de citação. Censo gerado
> (este arquivo, `_HOOKS-INDEX`, `_SKILLS-INDEX`, `AUTOMATIONS`, `PAINEL-SISTEMA`) **não conta** —
> ser listado por outro inventário não é estar documentado. `(só sessão/handoff · N)` = existe
> rastro histórico, mas **nenhum doc vivo** governa a máquina. `—` = nenhum doc a cita.

### 5.1 `scripts/` (raiz) — 34

| Script | Invocador | Escreve? | Evidência | Documento | Descrição (cabeçalho) |
|---|---|---|---|---|---|
| `a11y-ratchet.mjs` | ci, npm, script | 🔴 disco | — | `memory/requisitos/_DesignSystem/adr/ui/0032-alvo-de-toque-erp-denso-1280.md` +2 | scripts/a11y-ratchet.mjs — acessibilidade como categoria DETERMINÍSTICA PROTEGIDA. |
| `adversario-intencao-fluxo.mjs` | ci | 🟢 só lê | test | — | Adversário: procura contraprovas ao contrato, sem aceitar justificativa em prosa. |
| `auditar-intencao-fluxo.mjs` | ci, script | 🟢 só lê | test | — | Catraca estática: a prosa declara a intenção, mas não mascara evidência ausente. |
| `bundle-lint.mjs` | ci, npm | 🟢 só lê | test | `memory/decisions/0314-poda-gates-onda-2-lei-fusoes.md` +6 | esteira ≠ armazém (régua 6 da memória de proveniência). |
| `casos-coverage-guard.mjs` | agente, ci, npm, script | 🔴 disco | — | `memory/decisions/0364-trio-de-tela-mora-em-memory-emenda-0264.md` +85 | scripts/casos-coverage-guard.mjs — Gate G-1 (trio-de-tela) + G-2 (rastreabilidade caso↔teste) |
| `casos-results-collect.mjs` | ci, npm, script | 🟢 só lê | selftest | `memory/08-handoff.md` +5 | scripts/casos-results-collect.mjs — Coletor de test-results → manifesto por-UC (Salto #2, |
| `components-tree-guard.mjs` | agente, ci, npm, script | 🟢 só lê | — | `memory/decisions/0272-arvore-componentes-canonica.md` +10 | scripts/components-tree-guard.mjs — árvore canônica de Components/ (allowlist + convenção _components) |
| `conformance-gate.mjs` | ci, npm, script | 🔴 disco | — | `memory/decisions/0263-identidade-cor-gate-bloqueante.md` +32 | Determinístico, sem browser, sem dependência. Roda em CI (exit≠0 = bloqueia merge) E local. |
| `contrato-de-tela-relevante.mjs` | — (só `.test`) | 🟢 só lê | test | `memory/requisitos/_DesignSystem/RUNBOOK-contrato-de-tela.md` | decide se o check "Contratos de tela" RODA num diff. |
| `contrato-de-tela.mjs` | ci, npm, script | 🟢 só lê | test | `memory/decisions/0290-fidelity-lock-v0-recusado.md` +55 | Gate "Contrato de Tela" (a perna de fidelidade visual do trio-de-tela). |
| `css-size-baseline.mjs` | ci, npm, script | 🔴 disco | — | `memory/decisions/0311-frescor-consolidado-em-sla-escala-temporal-unica.md` +4 | scripts/css-size-baseline.mjs — ratchet de TAMANHO do CSS (anti-regrowth). |
| `design-identity-grade.mjs` | ci | 🔴 disco | — | `memory/decisions/0254-design-identity-grade-deterministico.md` +7 | GRADE de identidade visual DETERMINÍSTICO (ADR 0254). |
| `design-spec-gen.mjs` | ci, npm, script | 🔴 disco | — | `memory/decisions/0402-denominador-de-tela-inclui-pages-de-modulo.md` +6 | tela (componentes/tokens/layout) é PURA e DERIVÁVEL, mas era julgada por LLM |
| `domain-dict-guard.mjs` | ci, npm, script | 🔴 disco | — | `memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md` +19 | scripts/domain-dict-guard.mjs — Gate G-4 (dicionário de domínio) da Governança executável (ADR 0264). |
| `ds-canon-color-guard.mjs` | ci, npm | 🟢 só lê | — | `memory/decisions/0314-poda-gates-onda-2-lei-fusoes.md` +8 | scripts/ds-canon-color-guard.mjs — catraca: a camada canônica NÃO usa paleta crua |
| `ds-ledger.mjs` | ci, npm | 🔴 disco | — | `memory/requisitos/_DesignSystem/CHANGELOG.md` +8 | scripts/ds-ledger.mjs — Ledger de Conformidade DS (censo Onda 0, por tela). |
| `ds-report.mjs` | ci, npm, script | 🔴 disco | — | `memory/decisions/0240-task-ledger-git-native-cowork-code.md` +13 | scripts/ds-report.mjs — placar de adoção do Design System (ds/* por regra × módulo) |
| `dsih-gate.mjs` | ci, script | 🔴 disco | — | `memory/decisions/0283-handoff-loop-zero-paste.md` | porque NENHUM gate mordia CONTEUDO em .tsx (so canal: lint/build/conformance). |
| `eslint-baseline.mjs` | ci, npm, script | 🔴 disco | selftest | `memory/decisions/0254-design-identity-grade-deterministico.md` +17 | scripts/eslint-baseline.mjs — Onda 1.2 (ADR 0209) |
| `foundation-guard.mjs` | ci, npm, script | 🔴 disco | — | `memory/decisions/0255-contrato-view-deterministico-charter-design-spec.md` +18 | Determinístico, sem browser, sem dependência. Roda em CI (exit≠0 = bloqueia merge) E local. |
| `generate-dxt.js` | script | 🔴 disco | — | `memory/08-handoff.md` | Gera arquivo .dxt (Claude Desktop Extension) para membros do time oimpresso. |
| `handoff-integrity-guard.mjs` | ci, npm, script | 🔴 disco | test | `memory/requisitos/Governance/SPEC.md` +8 | scripts/handoff-integrity-guard.mjs — catraca de Integridade do Handoff (PROCESSO_MEMORIA_CC.md §16 · IT8). |
| `layout-primitives-guard.mjs` | ci, npm, script | 🔴 disco | selftest | `memory/decisions/0417-aposenta-tela-piloto-0253.md` +17 | scripts/layout-primitives-guard.mjs — enforcement da ADR 0253 (primitivos de layout) |
| `no-mock-in-prod.mjs` | ci, npm, script | 🔴 disco | — | `memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md` +7 | scripts/no-mock-in-prod.mjs — Frente 6 (plano anti-duplicacao 2026-06-06) |
| `pageheader-migration-guard.mjs` | ci, npm, script | 🔴 disco | — | `memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md` +3 | scripts/pageheader-migration-guard.mjs — F4 do roadmap de convergência UI (MANUAL-CSS-JS.md §5) |
| `perf-static-guard.mjs` | script | 🔴 disco | — | `memory/requisitos/KB/SPEC.md` +7 | scripts/perf-static-guard.mjs — catraca da Onda 4 lente 5b (AUDITORIA-PERFORMANCE-2026-07). |
| `reuse-index.mjs` | agente, ci, npm, script | 🔴 disco | — | `memory/decisions/0255-contrato-view-deterministico-charter-design-spec.md` +10 | índice escrito à mão APODRECE (ADR 0239: git=SSOT, derivado>escrito). Este índice é REGENERADO do código a cada |
| `scheme-gate.mjs` | ci | 🔴 disco | — | — | Por que existe: o red-team adversarial de 2026-06-17 mostrou que NENHUM gate mordia CONTEUDO |
| `scorer-sync-check.mjs` | ci, npm | 🟢 só lê | — | (só sessão/handoff · 2) | scripts/scorer-sync-check.mjs — guarda a SINCRONIA dos regex entre as duas implementações. |
| `sells-cowork-dead-css.mjs` | — | 🔴 disco | — | `memory/requisitos/Sells/DEAD-CSS-sells-cowork.md` | gate conta a cor-crua DESSAS regras mortas como se fosse dívida viva |
| `smoke-veredito-ledger.mjs` | npm | 🔴 disco | — | — | Smoke / acceptance harness do programa veredito-ledger. |
| `stylelint-baseline.mjs` | ci, npm, script | 🔴 disco | selftest | `memory/decisions/0310-tokens-semanticos-dominio-frescor-sla-kind-canal.md` +4 | scripts/stylelint-baseline.mjs — G5 anti-drift CSS (ADR 0209 pattern) |
| `typecheck-baseline.mjs` | ci, npm | 🔴 disco | — | — | scripts/typecheck-baseline.mjs — catraca de erros do TypeScript (irmão de eslint-baseline.mjs). |
| `uc-derive.mjs` | — | 🟢 só lê | — | `memory/decisions/proposals/2026-06-24-eixos-de-orfao.md` +4 | scripts/uc-derive.mjs — Auto-derivador de vínculo UC↔teste (PoC read-only, determinístico) |

### 5.2 `scripts/audit/` — 1

| Script | Invocador | Escreve? | Evidência | Documento | Descrição (cabeçalho) |
|---|---|---|---|---|---|
| `sqlite-test-corruptors.mjs` | ci, script | 🟢 só lê | selftest | `memory/requisitos/_Governanca/roadmap/P03-us-gov-021-isolamento-era-sqlite.md` +11 | auditor READ-ONLY de testes que corrompem o |

### 5.3 `scripts/casos-backlog/` — 4

| Script | Invocador | Escreve? | Evidência | Documento | Descrição (cabeçalho) |
|---|---|---|---|---|---|
| `dados-prototipo.mjs` | — | 🔴 disco | — | — | os dados da tela "Casos de uso por tela" para o protótipo do shell. |
| `gerar.mjs` | npm, script | 🔴 disco | test | `memory/requisitos/Documentacao/RUNBOOK-casos-por-tela.md` | monta a página "Casos de uso por tela" a partir do git. |
| `leitor.mjs` | script | 🟢 só lê | test | `memory/requisitos/Documentacao/RUNBOOK-casos-por-tela.md` +1 | lê os pedidos de clientes e as decisões pendentes que vivem nos *.casos.md. |
| `novo.mjs` | agente, npm | 🔴 disco | test | `memory/requisitos/Documentacao/RUNBOOK-casos-por-tela.md` | registra um pedido de cliente no casos.md da tela, já no formato que a página lê. |

### 5.4 `scripts/cc-watcher/` — 2

| Script | Invocador | Escreve? | Evidência | Documento | Descrição (cabeçalho) |
|---|---|---|---|---|---|
| `index.js` | agente, ci, npm, script | 🔴 disco | — | `memory/requisitos/Infra/SPEC.md` +8 | 1 US-COPI-CC-040/041 — Watcher Node ingere ~/.claude/projects/*/*.jsonl |
| `redact.mjs` | script | 🟢 só lê | test | `memory/LICOES_CODE.md` | redação de segredo na FRONTEIRA DE INGEST do cc-watcher. |

### 5.5 `scripts/codemods/` — 2

| Script | Invocador | Escreve? | Evidência | Documento | Descrição (cabeçalho) |
|---|---|---|---|---|---|
| `glifo-para-lucide.identidade.mjs` | — | 🔴 disco | — | — | idêntico ao blob da base (`--ref`). |
| `glifo-para-lucide.mjs` | script | 🔴 disco | — | — | Codemod R3 · glifo de texto -> ícone lucide, no MESMO tamanho ótico. |

### 5.6 `scripts/curador/` — 5

| Script | Invocador | Escreve? | Evidência | Documento | Descrição (cabeçalho) |
|---|---|---|---|---|---|
| `apply.mjs` | agente, script | 🟢 só lê | — | `memory/decisions/0124-curador-conhecimento-pipeline.md` +3 | Fase 5: APPLY |
| `classify.mjs` | agente, script | 🟢 só lê | — | `memory/decisions/0124-curador-conhecimento-pipeline.md` +1 | Fase 2: CLASSIFY |
| `discover.mjs` | agente, script | 🟢 só lê | — | `memory/decisions/0124-curador-conhecimento-pipeline.md` +4 | Fase 1: DISCOVER |
| `parity-fixtures.mjs` | php | 🟢 só lê | — | `memory/requisitos/Arquivos/SPEC.md` +1 | gerador de fixtures pra ParityTest JS×PHP (US-ARQ-007). |
| `report.mjs` | agente, ci, npm, script | 🟢 só lê | — | `memory/decisions/0124-curador-conhecimento-pipeline.md` +1 | Fase 3: REPORT |

### 5.7 `scripts/curador/lib/` — 2

| Script | Invocador | Escreve? | Evidência | Documento | Descrição (cabeçalho) |
|---|---|---|---|---|---|
| `db.mjs` | script | 🟢 só lê | — | `memory/decisions/0124-curador-conhecimento-pipeline.md` | JSONL append-only DB helpers for Curador (zero-deps, Node 24 built-ins only). |
| `rules.mjs` | agente, script | 🟢 só lê | — | `memory/decisions/0124-curador-conhecimento-pipeline.md` +4 | 18 heurísticas determinísticas pra classificar arquivos sem custar Claude. |

### 5.8 `scripts/deploy/` — 3

| Script | Invocador | Escreve? | Evidência | Documento | Descrição (cabeçalho) |
|---|---|---|---|---|---|
| `aguardar-deploy.mjs` | ci, script | 🟢 só lê | — | `memory/requisitos/Infra/RUNBOOK-deploy-producao.md` +1 | espera o 1º deploy CONCLUÍDO (não cancelado) que contenha um commit. |
| `reprise-deploy.mjs` | ci, script | 🟢 só lê | — | — | deploy.mjs: refaz em OUTRA máquina o deploy que parou porque o runner não alcança a Hostinger. |
| `smoke-bundle.mjs` | ci, script | 🔴 disco | — | `memory/licoes-rejeitadas.md` +2 | o prod serve os assets que ESTE build gerou? |

### 5.9 `scripts/design/` — 27

| Script | Invocador | Escreve? | Evidência | Documento | Descrição (cabeçalho) |
|---|---|---|---|---|---|
| `_lib-charter.mjs` | ci, script | 🟢 só lê | test | `memory/decisions/proposals/documentacao-do-fonte-layout-canonico.md` +6 | helpers compartilhados de leitura de charter/bundle. |
| `analise-regiao.mjs` | ci | 🟢 só lê | — | `memory/reference/prototipo-ui/RUNBOOK-fidelidade-fingerprint.md` | W3 do processo região-a-região: ROTEIA cada região ao crítico certo, |
| `ancora-guard.mjs` | ci, script | 🟢 só lê | — | `memory/licoes-rejeitadas.md` +8 | CATRACA: o protótipo tem 1 lugar fixo e nunca troca de lugar. |
| `ancora.mjs` | agente, ci, script | 🟢 só lê | bite-log | `memory/decisions/0326-trava-ancora-compare-fingerprint.md` +240 | a ÂNCORA de uma tela é COMPUTADA do charter, nunca escolhida no olho. |
| `build-artefato-prototipo.mjs` | — | 🔴 disco | — | `memory/reference/VISTAS-PUBLICADAS.md` +1 | gera, a partir do git, a página que é publicada como Artefato. |
| `consumir-map.mjs` | ci, script | 🔴 disco | — | `memory/requisitos/Financeiro/RUNBOOK-paridade-ondas.md` +19 | o CONSUMO do <tela>.map.json na FASE 4 (sessão limpa de aplicação). |
| `design-diff-lote.mjs` | agente, ci, script | 🔴 disco | — | `memory/decisions/0433-fonte-do-prototipo-passa-ao-git.md` +87 | DRIVER que transforma "ancorada" em "comparada por SONDA", em lote. |
| `design-diff.mjs` | agente, ci, script | 🔴 disco | — | `memory/decisions/0408-medicao-de-paridade-agendada-advisory-emenda-0290.md` +123 | comparador DETERMINÍSTICO design(Cowork vivo) × produção, por MEDIÇÃO. |
| `design-lock.mjs` | ci, script | 🔴 disco | — | `memory/requisitos/_DesignSystem/PROTOCOLO-COMPARACAO-RUNTIME.md` +3 | a FONTE de uma comparação é DECLARADA e PROVADA, nunca resolvida por sorte. |
| `detectar-telas.mjs` | agente, ci, npm, script | 🟢 só lê | selftest + test | `memory/decisions/0325-import-prototipo-designsync-pull-direto.md` +26 | Fase 0 + 0.5 do protocolo aplicar-prototipo, como MECANISMO. |
| `ds-guard.mjs` | agente, ci, script | 🟢 só lê | test | `memory/decisions/0293-governanca-decisao-design-responsavel-registro-veredito.md` +41 | DS-GUARD (defesa tipo-forte) · PROCESSO_MEMORIA_CC.md §8 |
| `ds-lint-alvos.mjs` | ci, script | 🟢 só lê | — | `memory/reference/prototipo-ui/REGRAS_DS_LINT.md` | serve o `component-registry.json` EM TEMPO DE LINT. |
| `ds-notas-gerar.mjs` | — | 🟢 só lê | — | — | Gera design-system/components/<Nome>/<Nome>.prompt.md a partir de governance/design/ds-notas-uso.json |
| `ds-runtime-path.mjs` | ci, script | 🟢 só lê | test | `memory/requisitos/RecurringBilling/Index-visual-comparison.md` | onde um artefato de RUNTIME do Design System pousa no cache de preview. |
| `fingerprint-harness.mjs` | ci, script | 🟢 só lê | — | `memory/decisions/proposals/2026-07-17-backstop-perceptual-ssim-por-regiao.md` +5 | Onda 3a do roadmap estado-da-arte (2026-07-08): DRIVER do |
| `fonte-prototipo.mjs` | — | 🟢 só lê | — | `memory/decisions/0433-fonte-do-prototipo-passa-ao-git.md` | onde mora a FONTE do protótipo de cada dono (ADR 0433). |
| `gerar-contrato.mjs` | agente, ci, script | 🟢 só lê | — | `memory/requisitos/Sells/vendas-index-gap.md` +31 | W1 do processo região-a-região: deriva o ESQUELETO do |
| `gerar-map.mjs` | agente, ci, script | 🟢 só lê | — | `memory/requisitos/Financeiro/RUNBOOK-paridade-ondas.md` +60 | deriva o ESQUELETO do <tela>.map.json a partir do <tela>-gap.md. |
| `gerar-mapas-handoff.js` | — | 🟢 só lê | — | — | (sem descrição no cabeçalho) |
| `handoff-changed.mjs` | script | 🟢 só lê | selftest | `memory/reference/prototipo-ui/CODE_NOTES.handoff-ds-2026-09-17-recusado-por-r4.md` | PORTÃO BARATO (zero LLM) da Fase −1 do protocolo aplicar-prototipo. |
| `integrity-check.mjs` | ci, script | 🟢 só lê | test | `memory/decisions/0293-governanca-decisao-design-responsavel-registro-veredito.md` +23 | Testes de Integridade · PROCESSO_MEMORIA_CC.md §15 |
| `lote-resumo-ci.mjs` | ci, script | 🟢 só lê | — | `memory/decisions/0408-medicao-de-paridade-agendada-advisory-emenda-0290.md` +2 | o CONSUMIDOR do `design-diff-lote`: transforma as medidas em um |
| `protocolo.config.mjs` | agente, ci, script | 🟢 só lê | — | `memory/decisions/0387-github-md-diario-cowork-aceito-e-tratado.md` +59 | FONTE ÚNICA EXECUTÁVEL do protocolo de aplicação de protótipo (skill |
| `recortar-regiao.mjs` | ci, script | 🔴 disco | — | `memory/requisitos/Financeiro/RUNBOOK-paridade-ondas.md` +1 | W2 do processo região-a-região: recorta o screenshot da tela pela |
| `render-proto-baseline.mjs` | agente, ci, script | 🔴 disco | — | `memory/decisions/0325-import-prototipo-designsync-pull-direto.md` +20 | o DESIGN vira BASELINE versionado (roubo #7 da pesquisa de mercado, |
| `style-fingerprint.mjs` | agente, ci, script | 🟢 só lê | — | `memory/decisions/0326-trava-ancora-compare-fingerprint.md` +22 | comparador EXAUSTIVO de estilo protótipo × produção, como MECANISMO. |
| `tema-escuro-probe.mjs` | ci | 🔴 disco | test | — | superfície CLARA no tema escuro, em todas as rotas do espelho. |

### 5.10 `scripts/design-sync/` — 14

| Script | Invocador | Escreve? | Evidência | Documento | Descrição (cabeçalho) |
|---|---|---|---|---|---|
| `alvo.mjs` | agente, ci, npm, script | 🔴 disco | — | `memory/governance/shipped/CYCLE-08.md` +3 | PR-A1 do protocolo de export: o ALVO de uma seção vira MEDIDA executável. |
| `bundle-contract.mjs` | script | 🟢 só lê | — | `memory/decisions/0398-espelho-cowork-recebe-a-arvore-da-conta.md` +6 | Contrato do MANIFESTO v2 (`oimpresso-design-manifest/2`) — o que sobrou do transporte. |
| `bundle-transaction.mjs` | ci, script | 🔴 disco | test | `memory/decisions/0406-o-que-ultimo-importado-decide-emenda-0404.md` +3 | Recibos executáveis por tela (ADR 0384 · emenda 0390) — o que sobrou do bundle-transaction. |
| `ds-domains-companion.mjs` | agente, ci, script | 🔴 disco | test | `memory/decisions/0389-emenda-0374-escrita-do-espelho-quando-o-get-file-volta-inline.md` +2 | emite o companion `cockpit_domains.css` do espelho Cowork. |
| `ds-mirror-build.mjs` | agente, script | 🟢 só lê | — | `memory/decisions/0328-ds-transicao-congelado-para-vivo-git-ssot.md` +7 | montador determinístico do colors_and_type.css do espelho a partir do git. |
| `ds-push.mjs` | ci, npm, script | 🔴 disco | test | `memory/decisions/0335-fechamento-loop-diff-first-ds-sync-nota-honesta.md` +3 | orquestrador determinístico do PUSH git→espelho (passos 1-3 do |
| `ds-token-diff.mjs` | agente, script | 🟢 só lê | test | `memory/decisions/0328-ds-transicao-congelado-para-vivo-git-ssot.md` +16 | motor do protocolo de sync DESIGN → GIT (ADR design→git, emenda 0315). |
| `ds-token-version.mjs` | ci, npm, script | 🔴 disco | bite-log + test | `memory/decisions/0335-fechamento-loop-diff-first-ds-sync-nota-honesta.md` +4 | semver + changelog do PACOTE DE TOKENS do Design System. |
| `ds-tokens-build-sync.mjs` | ci, script | 🔴 disco | bite-log | `memory/decisions/0336-gates-design-promocao-por-mordida-provada-emenda-0314.md` +7 | os `_generated-*.css` commitados batem com um build fresco? |
| `payload-dependency-graph.mjs` | script | 🟢 só lê | test | (só sessão/handoff · 1) | Grafo estático das dependências LOCAIS alcançáveis a partir de um shell HTML. |
| `pedido.mjs` | agente, npm, script | 🔴 disco | — | `.claude/commands/onda.md` +2 | PR-A7 do protocolo de export: o PEDIDO DE SEÇÃO vira DERIVADO. |
| `recibos-ci.mjs` | ci, script | 🟢 só lê | — | — | grava recibo de TESTE (ADR 0384 D-5) em massa a partir de lanes de CI. |
| `smoke-consumir.mjs` | ci | 🔴 disco | — | `memory/decisions/0390-emenda-0384-smoke-em-ambiente-controlado.md` +2 | transporta o smoke renderizado no CI até o recibo do Design Sync. |
| `status.mjs` | agente, ci, npm, script | 🟢 só lê | test | `memory/decisions/0390-emenda-0384-smoke-em-ambiente-controlado.md` +18 | painel operacional do último bundle: o que mudou, onde aplicar, o que está bloqueado — e as 2 catracas do funil (`--check-mapping`, `--check-lifecycle`). |

### 5.11 `scripts/design/audit/` — 5

| Script | Invocador | Escreve? | Evidência | Documento | Descrição (cabeçalho) |
|---|---|---|---|---|---|
| `backlog.mjs` | — | 🔴 disco | — | `memory/requisitos/Arquivos/arquivos-index-gap.md` +4 | transforma os design-report.json num BACKLOG priorizado de fixes. |
| `consolidate.mjs` | script | 🔴 disco | — | `memory/reference/prototipo-ui/TELAS_REVIEW_QUEUE.md` +5 | only sobre os reports; NÃO pontua nada (isso é dos agentes). Sem deps externas. |
| `protocol-freshness.mjs` | php | 🔴 disco | — | `memory/reference/prototipo-ui/CODE_NOTES.md` | frescor do PROTOCOLO (UC → charter PRECISA TER → GUARD). |
| `review-gen.mjs` | npm | 🔴 disco | — | `memory/requisitos/Jana/SPEC.md` +8 | `design:review <tela>` · gerador DETERMINÍSTICO do `<Tela>.review.md`. |
| `score-mechanized.mjs` | agente, ci, script | 🔴 disco | — | `memory/requisitos/_DesignSystem/RUNBOOK-contrato-de-tela.md` +16 | scorer DETERMINÍSTICO (zero LLM) da metade mecanizável da GOLDEN-REFERENCE. |

### 5.12 `scripts/evals/` — 2

| Script | Invocador | Escreve? | Evidência | Documento | Descrição (cabeçalho) |
|---|---|---|---|---|---|
| `ancora-adversario.eval.mjs` | ci | 🟢 só lê | — | — | o ADVERSÁRIO PERMANENTE do guarda de âncora. |
| `design-source-of-truth.eval.mjs` | ci | 🟢 só lê | — | `memory/decisions/0299-figma-nao-e-fonte-de-design.md` | baseline ARMADO do enforcement "Figma não é fonte" (camada L5). |

### 5.13 `scripts/governance/` — 126

| Script | Invocador | Escreve? | Evidência | Documento | Descrição (cabeçalho) |
|---|---|---|---|---|---|
| `adr-index-generate.mjs` | agente, ci, script | 🔴 disco | test | `memory/decisions/0317-maquina-revisao-adr-quando-rever-gatilhos.md` +33 | GERADOR determinístico do índice de ADR (modelo Log4brains). |
| `adr-proposto-parado.mjs` | ci, script | 🟢 só lê | — | `memory/decisions/0378-execucao-mcp-jana-para-forja-ondas.md` +7 | sentinela: decisão PENDENTE que ninguém vê acaba não sendo feita. |
| `adr-supersede.mjs` | npm | 🔴 disco | — | `memory/decisions/0364-trio-de-tela-mora-em-memory-emenda-0264.md` +6 | supersessão ATÔMICA de ADR (modelo adr-tools/pyadr, ADR 0258). |
| `agent-cost-per-pr.mjs` | agente, ci, script | 🔴 disco | test | `memory/proibicoes-essencial.md` +20 | CUSTO ESTIMADO POR PR do agente (USD/tokens · advisory). |
| `agent-pr-outcomes.mjs` | agente, ci, script | 🟢 só lê | test | `memory/requisitos/Brief/BRIEFING.md` +8 | EVALS DE OUTCOME dos PRs do agente (DORA-style). |
| `agents-md-staleness.mjs` | ci, script | 🟢 só lê | — | `memory/decisions/proposals/2026-07-23-sentinelas-staleness-prontidao-required.md` +3 | sentinela: o AGENTS.md ficou atrás do CLAUDE.md? |
| `anchor-content-check.mjs` | agente, ci, script | 🟢 só lê | test | `memory/decisions/0327-anchor-content-required-emenda-0314.md` +32 | sentinela de CONTEÚDO da âncora de design. |
| `anchor-lint.mjs` | agente, ci, script | 🟢 só lê | selftest | `memory/decisions/0303-anchor-lint-wired-testado-sa-a2-bis.md` +139 | parser da gramática anchor spec↔código (ADR 0273 · passo SA-A2 |
| `ancora-codigo-sync.mjs` | ci, script | 🔴 disco | — | `memory/requisitos/_DesignSystem/SDD-TEMPLATE.md` +5 | AUTO-SYNC da âncora doc→CÓDIGO (o mecanismo do Swimm, traduzido). |
| `baseline-folga.mjs` | ci | 🔴 disco | — | (só sessão/handoff · 1) | trava o ganho que ninguém lembrou de travar (auto-APERTO de baseline). |
| `baseline-tamper-guard.mjs` | ci, script | 🟢 só lê | selftest | `memory/decisions/0331-anti-duplicacao-work-claim-gate.md` +48 | anti-grandfather (Gap 2 do blueprint SDD · ADR 0256/0258). |
| `blade-migration-census.mjs` | agente, ci, script | 🟢 só lê | — | `memory/requisitos/Infra/RUNBOOK-governance-gate-ci.md` +62 | o CONTRATO DE COMPLETUDE da ADR 0277, derivado da árvore. |
| `briefing-code-staleness.mjs` | agente, ci, npm, script | 🟢 só lê | test | `memory/decisions/0348-briefing-coverage-required-emenda-0314.md` +27 | sentinela: a PORTA (BRIEFING.md) ficou atrás do CÓDIGO? |
| `brl-scan-diff.mjs` | ci, script | 🔴 disco | — | `memory/decisions/0407-regra-brl-protege-valor-de-cliente-no-canon-nao-numero-em-artefato.md` +6 | varre as LINHAS ADICIONADAS de um PR procurando valor BRL não-redigido. |
| `catalog-graph.mjs` | agente, ci, script | 🔴 disco | test | `memory/decisions/0370-module-surface-catalog-graph-required-emenda-0314.md` +37 | GERADOR determinístico do GRAFO TIPADO de módulos. |
| `charter-blueprint-pointers.mjs` | ci, script | 🟢 só lê | — | `memory/decisions/proposals/2026-06-23-prototipo-ssot-unico-com-historico.md` +12 | auditoria de PONTEIROS DE PROTÓTIPO dos Page Charters. |
| `charter-live-signal.mjs` | ci, script | 🟢 só lê | selftest | `memory/decisions/0330-mapa-dos-niveis-estado-real-2026-07-constituicao.md` +19 | gate de SINAL pra charter `status: live` (proposta SDD 2026-06-24). |
| `charter-promote-signal.mjs` | script | 🔴 disco | — | `memory/proibicoes-essencial.md` +7 | passe REPETÍVEL de promoção draft→live guiado por SINAL de prod. |
| `charter-refs.mjs` | agente, ci, script | 🔴 disco | test | `memory/decisions/0314-poda-gates-onda-2-lei-fusoes.md` +19 | catraca de integridade de refs dos Page Charters (ADR 0256). |
| `charter-us-lint.mjs` | ci | 🟢 só lê | — | `memory/requisitos/Sells/SPEC.md` +32 | lint do campo canônico `related_us` nos Page Charters |
| `ci-steps-falhos.mjs` | ci | 🔴 disco | — | (só sessão/handoff · 1) | escreve no step summary QUAIS steps do job falharam. |
| `ciclo-completo.mjs` | ci | 🔴 disco | — | `memory/requisitos/Jana/Index-visual-comparison.md` +5 | GATE "a tela nasceu (e segue) COMPLETA?" (Constituição UI v2 · UI-0013). |
| `component-registry-check.mjs` | ci, script | 🟢 só lê | bite-log + test | `memory/decisions/0400-handoff-integrity-required-emenda-0314.md` +20 | sentinela de DRIFT do registro de componentes (Onda O2). |
| `cowork-mirror-freshness.mjs` | agente, ci, script | 🔴 disco | selftest + test | `memory/decisions/0374-emenda-0315-espelho-cowork-e-rota-prevista.md` +53 | integridade LOCAL do espelho de protótipo (v3, 2026-10-23). |
| `cowork-ssot-guard.mjs` | ci, script | 🟢 só lê | test | `memory/decisions/0398-espelho-cowork-recebe-a-arvore-da-conta.md` +49 | trava a organização física do protótipo de design. |
| `criar-tela.mjs` | agente, ci, npm, script | 🔴 disco | — | `memory/decisions/0351-sdd-from-source.md` +35 | GERADOR de tela que NASCE do Padrão de Tela (Constituição UI v2 · UI-0013). |
| `cron-watchdog.mjs` | agente, ci | 🔴 disco | — | `memory/decisions/0391-regime-de-evolucao-por-loops-blade-fora.md` +29 | G6: heartbeat dos crons de governança (generaliza o auto-canário |
| `deadlink-gate.mjs` | ci, script | 🔴 disco | test | `memory/decisions/0347-deadlink-gate-required-emenda-0314.md` +56 | catraca de integridade referencial doc↔doc (links markdown mortos). |
| `demote-required.mjs` | — | 🔴 disco | — | — | tira UM check required da proteção clássica de `main`. |
| `design-code-map-check.mjs` | agente, ci, script | 🔴 disco | bite-log + test | `memory/requisitos/_Governanca/GRADE-MAPAS-VINCULOS-trava-frescor.md` +66 | sentinela da ponte design↔código PERSISTENTE (<tela>.map.json). |
| `design-gate-bites.mjs` | agente, ci | 🔴 disco | — | `memory/decisions/0410-ratificacao-zero-baseline-no-funil-design.md` +13 | o BITE-LOG dos gates de design (DR-2a da ADR 0336). |
| `design-return-check.mjs` | ci, script | 🔴 disco | selftest + test | (só sessão/handoff · 3) | Verifica o retorno Code -> Design definido em memory/reference/prototipo-ui/PROTOCOL.md §10.2. |
| `detect-handoff.mjs` | ci, npm | 🟢 só lê | — | `memory/requisitos/_DesignSystem/INVENTARIO-ANCORAS-2026-09-09.md` +3 | DETECTOR-EM-LOTE do G4 ("paste zip → 1 tarefa por tela"). |
| `detect-ui-drift.mjs` | ci, npm, script | 🟢 só lê | test | `memory/decisions/0348-briefing-coverage-required-emenda-0314.md` +6 | M1: detector de MUDANÇA DE UI NÃO-DECLARADA (eixo de AUTORIZAÇÃO). |
| `dfib-classifica-pr.mjs` | ci | 🔴 disco | — | `memory/requisitos/DiagnosticoFibro/SPEC.md` +1 | gate `dfib-dispositivo-gate` (ADR 0458 D5 · US-DFIB-002). |
| `doc-auto-relink.mjs` | ci, npm | 🔴 disco | — | `memory/requisitos/Infra/RUNBOOK-doc-auto-relink-orfaos.md` +9 | AUTO-RELIGADOR: dado um doc que MOVEU (A→B), religa os links. |
| `doc-freshness-score.mjs` | ci, script | 🟢 só lê | — | `memory/requisitos/Governance/SPEC.md` +10 | RADAR de frescor POR DOC (score 0-100 · régua Dosu). |
| `doc-id-index.mjs` | agente, ci, script | 🔴 disco | — | `memory/decisions/0380-errata-0292-distiller-freshness-health-check-advisory.md` +76 | GERADOR determinístico do índice `id → path atual` do corpus memory/. |
| `doc-id-stamp.mjs` | ci, npm | 🔴 disco | — | `memory/decisions/0380-errata-0292-distiller-freshness-health-check-advisory.md` +5 | STAMPER: adiciona `id:` no frontmatter dos docs SEM id. |
| `document-authority.mjs` | agente, ci, script | 🟢 só lê | selftest | (só sessão/handoff · 1) | identidade documental compartilhada pelo hook e pelo CI. |
| `document-relocation-adversary.mjs` | agente, ci, npm, script | 🟢 só lê | — | `.claude/agents/document-relocation-adversary.md` +4 | Validador read-only de planos de realocacao documental. |
| `document-relocation-classifier.mjs` | ci, npm | 🟢 só lê | — | `memory/licoes-rejeitadas.md` +2 | Classificador conservador de documentos. Produz plano v2 pinado ao HEAD; |
| `document-relocation-executor.mjs` | ci, npm, script | 🔴 disco | — | `memory/decisions/proposals/2026-07-23-referencia-id-estavel-doc-links.md` +3 | Executor transacional de planos documentais aprovados. Dry-run por padrao. |
| `documentation-loop.mjs` | agente, ci, npm, script | 🔴 disco | test | `memory/decisions/0431-pcp-sai-do-desejo-modules-producao.md` +13 | recibo determinístico do ciclo documental. |
| `doneness-lint.mjs` | ci, script | 🟢 só lê | selftest + test | `memory/decisions/0302-fonte-unica-doneness-anchor-aposenta-status-spec.md` +24 | catraca de fonte-única do "done-ness" de US (ADR 0302). |
| `ds-lint-selftest.mjs` | ci, script | 🟢 só lê | — | `memory/reference/prototipo-ui/REGRAS_DS_LINT.md` | LINT SELFTEST — controle-negativo das regras ds/* (as `no-restricted-syntax` |
| `ds-mirror-drift.mjs` | agente, ci, script | 🟢 só lê | bite-log + test | `memory/decisions/0328-ds-transicao-congelado-para-vivo-git-ssot.md` +25 | SENTINELA de drift git ↔ espelho vivo (P3). |
| `dtcg-equivalence.mjs` | ci, npm | 🟢 só lê | test | `memory/decisions/0314-poda-gates-onda-2-lei-fusoes.md` +13 | onda DTCG (ancora: ADR 0239 DS git SSOT + ADR 0249 DS v6 + |
| `dup-detector.mjs` | agente, ci | 🟢 só lê | test | `memory/decisions/0331-anti-duplicacao-work-claim-gate.md` +36 | L3 (keystone) da trava anti-duplicação de trabalho entre sessões |
| `fact-anchor.mjs` | script | 🟢 só lê | test | `memory/decisions/0349-fact-anchor-fail-emenda-0314.md` +15 | lógica PURA do Check T de memory-health.mjs (fact-anchor). |
| `feature-lint.mjs` | ci, npm, script | 🔴 disco | test | `memory/decisions/0368-funil-admissao-feature-pesquisa-propoe-w-admite.md` +28 | valida o TRIO de feature (requirements.md + plan.md + tasks.md) em |
| `fiscal-debitos-derive.mjs` | ci | 🔴 disco | — | `memory/requisitos/Fiscal/BRIEFING.md` | - |
| `flip-required.mjs` | script | 🔴 disco | — | — | promove UM check advisory a required na branch protection de `main`. |
| `fluxo-morde.mjs` | ci, script | 🔴 disco | — | `memory/licoes-rejeitadas.md` | EXERCÍCIO DE FOGO DO FLUXO: o método detém um defeito, ou só o comenta? |
| `fluxo-sistema.mjs` | agente, ci | 🟢 só lê | test | `memory/requisitos/Infra/SPEC.md` +6 | MÉTRICAS DE FLUXO DO SISTEMA INTEIRO (DORA + Flow), medidas. |
| `funcao-scorecard-calibracao.mjs` | script | 🟢 só lê | test | `memory/requisitos/_Governanca/FUNCAO-SCORECARD-METODO.md` +5 | calibração NÃO-CIRCULAR do juiz funcao-scorecard. |
| `funcao-scorecard-humano.mjs` | npm | 🟢 só lê | test | `memory/requisitos/_Governanca/FUNCAO-SCORECARD-METODO.md` +6 | template                 imprime o JSON cego que [W] preenche |
| `funcao-scorecard-outcome-probe.mjs` | ci, npm | 🟢 só lê | test | `memory/decisions/0492-proibicoes-boot-sem-limites-das-lapides.md` +4 | PROTÓTIPO de validação-por-OUTCOME do funcao-scorecard. |
| `gate-selftest.mjs` | agente, ci, script | 🔴 disco | — | `memory/decisions/0302-fonte-unica-doneness-anchor-aposenta-status-spec.md` +78 | QUEM VIGIA OS VIGIAS (frente GT-G6, plano-mãe SDD 2026-06-12 §2 |
| `gerente-fila.mjs` | ci, npm | 🔴 disco | — | `.claude/skills/gerente-usabilidade/SKILL.md` | UMA varredura da fila de PRs, classificada em LOTES de ação. |
| `ghost-fix.mjs` | agente, script | 🟢 só lê | test | `memory/requisitos/_Governanca/roadmap/P11-kl-e2-renames-reseed-distiller.md` +8 | codemod de ghost-names em memory/requisitos/** (Semana 0, frente KL). |
| `governance-audit.mjs` | script | 🟢 só lê | — | `memory/requisitos/Jana/SPEC.md` +7 | DEPRECADO 2026-08-04: agregador SEM invocador e sem casa honesta |
| `governance-backlog-sync.mjs` | ci | 🟢 só lê | — | `memory/decisions/0323-governanca-conhecimento-checks-s-w-gov-sync-story-dod.md` +3 | fecha o loop memory-health → backlog MCP. |
| `handoff-select.mjs` | ci | 🔴 disco | test | (só sessão/handoff · 1) | Seleciona handoffs novos/modificados sem reimplementar git/YAML dentro do workflow. |
| `hook-bites.mjs` | agente, script | 🔴 disco | test | `.claude/agents/testador-de-maquinas.md` +10 | DEAD MAN'S SWITCH dos hooks de runtime (advisory, exit 0 sempre). |
| `hook-replay.mjs` | npm, script | 🟢 só lê | test | `memory/08-handoff.md` +5 | testa hook contra TELEMETRIA REAL (advisory, exit 0 sempre). |
| `hooks-manifest-generate.mjs` | agente, ci | 🔴 disco | test | `memory/decisions/0400-handoff-integrity-required-emenda-0314.md` +8 | GERADOR determinístico do manifesto de hooks (grade de réguas |
| `hue-canon-check.mjs` | agente, ci | 🟢 só lê | test | `.claude/skills/pageheader-canon/SKILL.md` +1 | verificador da fonte única do hue primário (US-GOV-052 P32). |
| `junit-lanes.mjs` | ci, script | 🔴 disco | — | `memory/LICOES_CODE.md` +2 | fonte ÚNICA e DERIVADA das lanes de CI que alimentam o manifesto por-UC |
| `knowledge-drift.mjs` | agente, ci, script | 🔴 disco | selftest | `memory/decisions/0275-scorecard-sdd-canonico-10-metricas-calendario-promocoes.md` +50 | primeira batida do "batimento" (ADR 0270 / sessão 2026-06-11). |
| `lane-lista-ordenada.mjs` | ci | 🔴 disco | — | — | lista de testes das lanes Pest em ORDEM ALFABÉTICA. |
| `lapide-recheck.mjs` | agente, ci, script | 🟢 só lê | test | `memory/decisions/0376-sec5-derivado-limite-no-contexto-arqueologia-na-fonte.md` +14 | re-verificação de FRESCOR das lápides §5 (memory/proibicoes.md, |
| `ledger-check.mjs` | agente, ci, script | 🟢 só lê | selftest | `memory/decisions/0291-distiller-modulo-verdade-contrato-emenda-0270-f3.md` +32 | validador do FORMATO das entries do PROTOCOLO-REFUTADOR-BACKFILL |
| `ledger-hash-chain.mjs` | ci | 🔴 disco | test | (só sessão/handoff · 2) | transparency-log (Rekor/Sigstore-style) sobre o |
| `maquinas-inventario.mjs` | agente, ci, script | 🔴 disco | test | `memory/requisitos/Infra/SPEC.md` +21 | DERIVA um índice único e legível de TODAS as "máquinas" |
| `mcp-drift-sentinel.mjs` | ci, script | 🔴 disco | — | `memory/decisions/proposals/2026-07-23-sentinelas-staleness-prontidao-required.md` +7 | sentinela EXTERNA de drift do MCP server (ADR 0256 + 0062). |
| `memory-health.mjs` | ci, script | 🔴 disco | selftest | `memory/decisions/0317-maquina-revisao-adr-quando-rever-gatilhos.md` +122 | sentinela de saúde da base de conhecimento (ADR 0256, Onda 1). |
| `module-surface.mjs` | agente, ci, npm, script | 🔴 disco | test | `memory/decisions/0370-module-surface-catalog-graph-required-emenda-0314.md` +144 | GERADOR determinístico da "Superfície de código" de um módulo. |
| `negocio-vs-governanca-ratio.mjs` | agente, ci | 🟢 só lê | test | `memory/decisions/0334-modelo-3-camadas-invariante-anti-atrofia-inteligencia-negocio.md` +11 | o alarme anti-atrofia da inteligência de negócio. |
| `next-id.mjs` | agente, script | 🟢 só lê | — | `memory/decisions/0304-alocacao-numero-ciente-trabalho-em-voo.md` +13 | aloca o próximo número de ADR/US **ciente de trabalho em voo** (ADR 0304). |
| `normalize-adr-frontmatter.mjs` | npm | 🔴 disco | — | `memory/decisions/0257-adr-status-lifecycle-kind-modelo-canonico.md` +1 | normaliza status/lifecycle de ADR pro enum canônico. |
| `onboarding-paths-check.mjs` | agente, script | 🟢 só lê | — | `memory/governance/REALOCACAO-DOCUMENTAL.md` +5 | a CAMADA DETERMINÍSTICA do canário de onboarding. |
| `outcome-metrics.mjs` | agente, ci, script | 🟢 só lê | test | `memory/decisions/0314-poda-gates-onda-2-lei-fusoes.md` +6 | MEDIDOR DE ACEITAÇÃO do transporte Cowork→code (Onda O1). |
| `pages-colisao.mjs` | agente, ci | 🟢 só lê | — | `memory/requisitos/_DesignSystem/RUNBOOK-migrar-pages-para-modulo.md` +5 | barra DUAS fontes declarando a mesma página Inertia. |
| `palette-generate.mjs` | ci | 🔴 disco | — | `memory/requisitos/_DesignSystem/PIPELINE-TOKENS.md` +2 | GERADOR determinístico da página de paleta de cor. |
| `permissao-renomeada-lint.mjs` | ci | 🟢 só lê | — | — | barra o nome VELHO de permissão renomeada em linha NOVA. |
| `permission-drift.mjs` | ci | 🟢 só lê | test | `memory/requisitos/Governance/SPEC.md` +9 | mede o drift entre permissão DECLARADA e permissão APLICADA. |
| `plan-health.mjs` | ci, script | 🟢 só lê | — | `memory/decisions/0294-metodo-dual-track-shapeup-catraca.md` +19 | sentinela de PLANOS órfãos/podres (ADR 0294 Onda 1 · catraca da |
| `plans-index.mjs` | agente, ci | 🔴 disco | test | `memory/decisions/0294-metodo-dual-track-shapeup-catraca.md` +57 | GERADOR determinístico do Índice de Planos Vivos (ADR 0294 + 0256). |
| `pr-preflight.mjs` | npm | 🟢 só lê | — | — | roda ANTES do push o que mais derruba PR no CI, e conserta o que é gerado. |
| `protection-drift.mjs` | agente, ci, script | 🔴 disco | selftest | `memory/decisions/0314-poda-gates-onda-2-lei-fusoes.md` +50 | drift de branch protection + watchdog de staleness (GT-G4, |
| `pt-conformance.mjs` | ci, npm, script | 🟢 só lê | bite-log | `memory/decisions/0336-gates-design-promocao-por-mordida-provada-emenda-0314.md` +25 | VERIFICA que uma tela que DECLARA "herda PT-0X" tem de fato a |
| `rag-status-vocab-check.mjs` | ci | 🟢 só lê | — | `memory/licoes-rejeitadas.md` +1 | detecta documento que ENTRA no índice do RAG mas |
| `reconcile-triplet.mjs` | ci, script | 🔴 disco | test | `memory/requisitos/_DesignSystem/RESPEITAR-PROTOTIPO.md` +14 | gate de PARIDADE POR SETOR (3-way charter↔protótipo↔produção). |
| `ref-integrity.mjs` | ci, script | 🟢 só lê | — | `memory/requisitos/Governance/SPEC.md` +2 | sentinela ADVISORY de integridade referencial rota↔código |
| `refutacao-recibo.mjs` | agente | 🟢 só lê | test | (só sessão/handoff · 1) | extrai o RECIBO de uma evidência de refutação GT-G5. |
| `refuter-canary-check.mjs` | agente, script | 🟢 só lê | selftest + test | `.claude/skills/reguas-do-sistema/SKILL.md` +1 | anti-Goodhart do LAYER DE AGENTE (chip orq-anti-goodhart · |
| `reguas-cross-model.mjs` | agente, script | 🔴 disco | test | `memory/reguas/README.md` +2 | braço de verificação CROSS-MODEL (cross-VENDOR) da grade de réguas. |
| `reguas-indexar.mjs` | agente, ci, npm | 🔴 disco | — | `memory/decisions/0353-maquina-evolucao-reguas-looping.md` +8 | Órgão 4 da máquina de réguas em looping (ADR proposta reguas-loop-maquina-evolucao). |
| `reguas-ledger-check.mjs` | ci | 🔴 disco | — | `memory/proibicoes.md` +4 | o ledger de réguas contradiz a si mesmo? |
| `replica-inconsistencias.mjs` | ci, script | 🔴 disco | — | `memory/decisions/0388-replica-primeiro-conformidade-vira-lista-de-inconsistencias.md` +8 | LISTA DE INCONSISTÊNCIAS pós-aplicação do protótipo (ADR 0388). |
| `required-always-run.mjs` | ci, script | 🔴 disco | — | `memory/decisions/0395-pageheader-ratchet-required-emenda-0314.md` +18 | todo context REQUIRED nasce em TODO PR? |
| `requisitos-status.mjs` | agente, ci, npm, script | 🔴 disco | — | `memory/decisions/0364-trio-de-tela-mora-em-memory-emenda-0264.md` +123 | a CADEIA DE RASTREABILIDADE de um módulo, derivada e com STATUS. |
| `resolver-reclamacao.mjs` | ci, npm | 🟢 só lê | — | `memory/decisions/proposals/2026-07-21-resolvedor-reclamacao-cadeia.md` +4 | resolvedor reclamação → cadeia de responsabilidade. |
| `revisar-fluxos.mjs` | ci | 🟢 só lê | test | `memory/reference/FLUXO-MAQUINAS.md` +2 | revisão derivada dos fluxos e das máquinas que eles citam. |
| `sdd-flow.mjs` | npm | 🟢 só lê | test | (só sessão/handoff · 1) | recibo estrutural da cadeia: |
| `sdd-output-lint.mjs` | ci, npm | 🟢 só lê | — | `memory/decisions/proposals/2026-08-01-reverter-0364-trio-colocado-opcao-b.md` +2 | mede a QUALIDADE do artefato que o agent `sdd-from-source` (ADR 0351) produz. |
| `sdd-scorecard.mjs` | agente, ci, script | 🔴 disco | selftest | `memory/decisions/0279-sdd-medir-governar-floor-nightly.md` +74 | agregador do scorecard SDD (GT-G2, Semana 0 do plano |
| `sec5-derive.mjs` | agente, ci | 🔴 disco | — | `memory/decisions/0492-proibicoes-boot-sem-limites-das-lapides.md` +14 | o §5 do `memory/proibicoes.md` passa a ser DERIVADO. |
| `seed-tela.mjs` | script | 🟢 só lê | — | `memory/reference/prototipo-ui/CODE_NOTES.resposta-ponto-ancoras-2026-09-14.md` +2 | EMPACOTADOR DE SEED (G1 do padrão "1 clique → sessão limpa por tela"). |
| `selftest-registry-check.mjs` | agente, ci, script | 🔴 disco | — | `memory/requisitos/_Governanca/roadmap/P15-done-comportamento-evidencia-alvo.md` +17 | P15 entrega 3: teste .mjs órfão de workflow (advisory). |
| `service-scorecard.mjs` | ci | 🔴 disco | test | `memory/decisions/0399-aposentar-rubrica-module-grade-gate-e-baseline.md` +6 | SCORECARD de SINAIS-VIVOS por serviço/módulo (estilo Cortex). |
| `shipped-log-generate.mjs` | ci | 🔴 disco | test | `memory/requisitos/Brief/BRIEFING.md` +8 | generate.mjs v2 — porta de saída do loop (estende ADR 0294). |
| `skills-index-generate.mjs` | agente, ci, script | 🔴 disco | test | `memory/decisions/proposals/2026-08-03-incorporar-boost-guidelines-skills.md` +6 | GERADOR determinístico do índice de skills (US-GOV-052 P31). |
| `spec-lib-staleness.mjs` | ci | 🟢 só lê | test | `memory/decisions/proposals/2026-07-23-sentinelas-staleness-prontidao-required.md` | sentinela: o DOC que descreve uma lib externa ficou |
| `system-map.mjs` | agente, ci, script | 🔴 disco | — | `memory/decisions/0492-proibicoes-boot-sem-limites-das-lapides.md` +53 | a MATRIZ gerada do painel do sistema oimpresso. |
| `tasks-index-generate.mjs` | agente, ci, script | 🔴 disco | — | `memory/requisitos/_BACKLOG-GENERATED.md` +12 | GERADOR determinístico de BACKLOG + CHANGELOG indexados. |
| `telas-no-envio.mjs` | ci | 🔴 disco | test | — | este envio precisa repetir os testes de tela? |
| `tema-owner.mjs` | agente | 🟢 só lê | test | `memory/08-handoff.md` +5 | detector ADVISORY de DONO-DE-TEMA por sobreposição de ENTIDADE. |
| `test-lane-coverage.mjs` | agente, ci, script | 🔴 disco | — | `memory/requisitos/ComunicacaoVisual/SDD-tela-orcamento-m2-v1.0.md` +31 | quais testes EXISTEM × quais o CI realmente EXECUTA. |
| `uc-critico-guard.mjs` | ci | 🟢 só lê | test | — | avisa quando um PR mexe num caso de uso crítico. |
| `uc-sem-lane.mjs` | ci, script | 🟢 só lê | — | (só sessão/handoff · 2) | UC com o id no TÍTULO de um teste que LANE NENHUMA executa. |
| `ui-impact.mjs` | ci, script | 🔴 disco | — | `memory/decisions/0445-comparacao-de-pixel-sai-do-projeto.md` +13 | Fonte única do skip-as-pass do visual-regression. |
| `usabilidade-historico.mjs` | ci | 🔴 disco | — | `memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md` +1 | nota de usabilidade por tarefa: cálculo, série histórica, |
| `visual-comparison-staleness.mjs` | ci, script | 🟢 só lê | — | `memory/decisions/0329-doutrina-documentacao-de-processo-executavel.md` +15 | sentinela: o `<tela>-visual-comparison.md` ficou atrás da TELA? |
| `worktree-janitor.mjs` | ci, npm | 🟢 só lê | — | — | Faxineiro de worktrees — classifica worktree MORTO vs VIVO por ORÁCULO, nunca por heurística. |

### 5.14 `scripts/governance/lib/` — 4

| Script | Invocador | Escreve? | Evidência | Documento | Descrição (cabeçalho) |
|---|---|---|---|---|---|
| `git-history.mjs` | script | 🟢 só lê | — | — | DONO ÚNICO do "dá pra confiar na history deste checkout?". |
| `indice-de-citacao.mjs` | script | 🟢 só lê | — | — | citacao.mjs: "este id aparece neste corpus?", com a MESMA resposta de |
| `pt-signatures.mjs` | ci, script | 🟢 só lê | — | `memory/requisitos/Financeiro/RUNBOOK-paridade-ondas.md` +3 | FONTE ÚNICA das assinaturas estruturais dos 5 Padrões de Tela. |
| `spec-encerrado.mjs` | script | 🟢 só lê | — | — | SPEC declarado encerrado não é dívida: sai do corpus dos gates. |

### 5.15 `scripts/lib/` — 4

| Script | Invocador | Escreve? | Evidência | Documento | Descrição (cabeçalho) |
|---|---|---|---|---|---|
| `charter-signal.mjs` | script | 🟢 só lê | — | — | FONTE ÚNICA da regra "o charter tem sinal de prod?". |
| `delecao-legitima.mjs` | script | 🟢 só lê | — | — | "o item sumiu: foi REMOÇÃO legítima ou FUGA da catraca?" |
| `markdown-tabela.mjs` | ci, script | 🟢 só lê | — | `memory/LICOES_CODE.md` +1 | dono ÚNICO de "fatiar uma linha de tabela markdown em células". |
| `uc-regex.mjs` | agente, ci, script | 🟢 só lê | test | `memory/requisitos/_DesignSystem/SCREEN-GRADE-METODO.md` +10 | 7 · coletor do manifesto) que DEVIAM ser iguais e drifaram: em 2026-06-22 o guard foi |

### 5.16 `scripts/memory-schemas/` — 2

| Script | Invocador | Escreve? | Evidência | Documento | Descrição (cabeçalho) |
|---|---|---|---|---|---|
| `familia-tocada.mjs` | ci, script | 🟢 só lê | — | — | tocada.mjs: algum arquivo da lista é da família deste glob? Decide se o job da matriz do |
| `validate.mjs` | agente, ci, script | 🔴 disco | — | `memory/requisitos/_Governanca/RUNBOOK-nascimento-de-artefato.md` +36 | valida frontmatter de memory/** contra os schemas canônicos. |

### 5.17 `scripts/pr-critic/` — 4

| Script | Invocador | Escreve? | Evidência | Documento | Descrição (cabeçalho) |
|---|---|---|---|---|---|
| `coleta.mjs` | ci, script | 🔴 disco | test | `memory/requisitos/Sells/vendas-index-gap.md` +2 | roteamento determinístico diff→contratos do pr-critic (zero LLM). |
| `comentar.mjs` | ci | 🟢 só lê | — | `memory/08-handoff.md` +1 | upsert do comentário do pr-critic no PR (determinístico, GitHub API). |
| `critica.mjs` | ci, script | 🔴 disco | test | (só sessão/handoff · 3) | passe crítico do pr-critic (a parte AGENTE; o roteamento é coleta.mjs). |
| `precisao.mjs` | ci, script | 🔴 disco | test | — | MEDIDOR DE PRECISÃO DO PRÓPRIO pr-critic (fecha o loop). |

### 5.18 `scripts/qa/` — 20

| Script | Invocador | Escreve? | Evidência | Documento | Descrição (cabeçalho) |
|---|---|---|---|---|---|
| `a11y-alvo.mjs` | ci, npm | 🔴 disco | — | — | PR-A4 do plano COLAR-NO-CODE-AUTOMACAO-DO-PROTOCOLO: axe-core + as sondas que |
| `a11y-sondas.mjs` | script | 🟢 só lê | — | — | PR-A4: as sondas de a11y que o axe-core NAO faz, como codigo de PAGINA. |
| `cowork-pele-paralela.mjs` | ci, npm, script | 🔴 disco | — | `memory/reference/prototipo-ui/CODE_NOTES.md` +3 | MAQUINA contra PELE PARALELA no espelho de design. |
| `design-coverage.mjs` | agente, ci, npm, script | 🔴 disco | bite-log + test | `memory/decisions/0336-gates-design-promocao-por-mordida-provada-emenda-0314.md` +19 | mapa de cobertura de DESIGN por tela + catraca (só sobe). |
| `exposicao-tier0.mjs` | ci, npm, script | 🔴 disco | — | `memory/requisitos/_Governanca/programa-ondas/PLANO-MESTRE.md` +10 | Sentinela de cadência (Onda 0c · pilar CADÊNCIA da ADR 0256). |
| `gerente-usabilidade.mjs` | npm | 🟢 só lê | — | — | a RODADA do gerente de usabilidade do SISTEMA INTEIRO. |
| `mv-metabolismo.mjs` | ci, script | 🔴 disco | test | `memory/decisions/0408-medicao-de-paridade-agendada-advisory-emenda-0290.md` +19 | o batimento do Módulo Vivo (MV2 · stream MV do roadmap SDD). |
| `page-path.mjs` | agente, ci, script | 🟢 só lê | test | `memory/decisions/0403-errata-0402-denominador-ja-inclui-pages-de-modulo.md` +17 | localizados em resources/js/Pages/**. |
| `placar-indice.mjs` | ci, script | 🟢 só lê | test | `memory/decisions/0394-endereco-de-ui-do-patrimonio-pages-patrimonio.md` +11 | PR-A8: o PLACAR DA LISTA. "O Code terminou a lista inteira?" |
| `placar-recibo.mjs` | ci, script | 🟢 só lê | — | — | o AVALIADOR DE RECIBO do placar da lista (provas `execucao` · `revisao` · |
| `placar.mjs` | agente, ci, npm, script | 🟢 só lê | test | `memory/decisions/0427-auto-merge-de-pr-de-thread-emenda-0040.md` +13 | PR-A6 do protocolo de export: o PLACAR de entrega de uma tela vira MEDIDA |
| `prototipo-readiness.mjs` | ci | 🔴 disco | test | `memory/requisitos/_Governanca/roadmap/_ROADMAP.md` +9 | "quais telas de protótipo posso aplicar SEM me preocupar?" |
| `screen-coverage-map.mjs` | agente, ci, npm, script | 🔴 disco | — | `memory/decisions/0391-regime-de-evolucao-por-loops-blade-fora.md` +91 | mapa de cobertura de QA por tela + baseline da catraca. |
| `screen-grade-report.mjs` | npm, script | 🟢 só lê | test | `memory/requisitos/_Governanca/PLANO-APROFUNDAMENTO-AVALIACOES.md` +8 | a FOTO LADO A LADO: UX × comportamento por tela. |
| `screen-grade-seed.mjs` | script | 🔴 disco | — | `memory/decisions/0250-screen-qa-specialist-sustentavel.md` +1 | materializa os scorecards YAML por tela a partir do |
| `screen-grades-ratchet.mjs` | agente, ci, script | 🔴 disco | — | `memory/decisions/0373-screen-grades-ratchet-required-emenda-0314.md` +19 | catraca anti-regressão da nota por tela. |
| `secao-check.mjs` | ci, npm, script | 🔴 disco | — | `memory/requisitos/Mwart/SPEC.md` +3 | PR-A3 do protocolo de export: o ALVO versionado vira GATE. |
| `uc-id-lint.mjs` | ci | 🔴 disco | test | `memory/licoes-rejeitadas.md` +7 | o id de UC casa o regex canônico? (ADR 0264 · fonte única scripts/lib/uc-regex.mjs) |
| `uc-lane-coverage.mjs` | ci, script | 🔴 disco | test | `memory/LICOES_CODE.md` +4 | o teste que o `casos.md` cita EXISTE, e alguma lane de CI o RODA? |
| `vital-signs.mjs` | ci, script | 🔴 disco | test | `memory/requisitos/_Governanca/roadmap/MV1-espinha-dorsal-vital-signs.md` +8 | sinais vitais da frota por módulo (MV1 · espinha dorsal do Módulo Vivo). |

### 5.19 `scripts/screen-smoke/` — 5

| Script | Invocador | Escreve? | Evidência | Documento | Descrição (cabeçalho) |
|---|---|---|---|---|---|
| `affects-clientes.mjs` | ci | 🟢 só lê | — | — | quais clientes vivos um PR afeta? |
| `aguardar-bundle-live.mjs` | ci | 🟢 só lê | — | — | fecha o residual #7 do screen-smoke-after-merge: |
| `select-routes.mjs` | script | 🟢 só lê | test | (só sessão/handoff · 1) | Seleciona as rotas do smoke pós-deploy e mantém explícito o que não foi medido. |
| `smoke.mjs` | agente, ci, script | 🔴 disco | — | `memory/requisitos/Infra/RUNBOOK-screen-smoke-ativacao.md` +4 | ───────────────────────────────────────────────────────────────────────────── |
| `veredito.mjs` | script | 🟢 só lê | test | — | ───────────────────────────────────────────────────────────────────────────── |

### 5.20 `scripts/tests/` — 11

| Script | Invocador | Escreve? | Evidência | Documento | Descrição (cabeçalho) |
|---|---|---|---|---|---|
| `coverage-compute.mjs` | ci, script | 🔴 disco | test | `memory/requisitos/_Governanca/roadmap/P07-instrumentar-pcov-ci-coverage.md` +3 | write-side do coverage_pct (SDD P07 · ADR 0275 §2 fonte |
| `floor-compute.mjs` | ci, script | 🔴 disco | test | `memory/requisitos/_Governanca/roadmap/P04-burn-down-ate-nightly-verde.md` +9 | write-side do floor (ADR 0279 Opção A · PR-2 · US-GOV-018). |
| `foundation-ratchet.mjs` | agente, ci, script | 🔴 disco | selftest + test | `memory/decisions/0369-tres-lanes-pest-valor-estoque-lei-required-emenda-0314.md` +41 | marcadores `legacy-quarantine` (burn-down: subir = regressão) |
| `junit-corpus.mjs` | ci | 🟢 só lê | test | `memory/LICOES_CODE.md` | agrega N summaries `junit-summary/v1` na DISTRIBUIÇÃO de assertions |
| `junit-merge.mjs` | ci | 🔴 disco | — | — | junta N JUnit XML (um por shard do Pest) num só, para o |
| `junit-summary.mjs` | agente, ci, script | 🔴 disco | test | `memory/requisitos/Infra/RUNBOOK-ct100-fullsuite.md` +15 | sumário JSON por arquivo de teste a partir de JUnit XML (PHPUnit/Pest). |
| `nightly-diff.mjs` | ci | 🔴 disco | test | `memory/requisitos/Governance/SPEC.md` | tripwire de regressão QUALITATIVA do nightly (ROADMAP-SDD P15). |
| `ragas-trend-compute.mjs` | ci, script | 🔴 disco | test | `memory/requisitos/Infra/RUNBOOK-ct100-fullsuite.md` +2 | write-side do trend do RAGAS real (ADR 0318 + pattern |
| `shard-alvos.mjs` | ci | 🟢 só lê | — | — | escolhe os alvos de teste de UM shard, mantendo cada módulo |
| `shards-merge.mjs` | ci, script | 🔴 disco | test | `memory/requisitos/Infra/RUNBOOK-ct100-fullsuite.md` +2 | funde os summaries junit POR SHARD numa medição da noite (SDD P04 |
| `shards-plan.mjs` | agente, ci, script | 🔴 disco | selftest + test | `memory/requisitos/Infra/RUNBOOK-ct100-fullsuite.md` +17 | particiona a suíte Pest em N shards POR DIRETÓRIO (determinístico). |

## 6. Baselines & JSON de estado

> **Coluna `Leitor` — DERIVADA** (o eixo "invocador" desta tabela): baseline não é executado, é
> LIDO — então quem o executa é quem o consome. `ci` (workflow) · `script` · `agente` (`.claude/**`).
> `—` = **nenhum consumidor no versionado**: o arquivo é mantido e ninguém o lê. Evidência não é
> derivável aqui (medido: 0 de 46 — baseline não tem fixture própria; quem tem é a catraca que o usa).

| Arquivo | Leitor | Documento | `_meta` / propósito |
|---|---|---|---|
| `governance/a11y-alvo-baseline.json` | script | — | (baseline/estado) |
| `governance/adr-alias-map.json` | agente, ci, script | `memory/decisions/0359-errata-0358-numero-0101-nao-virou-inequivoco.md` +10 | (baseline/estado) |
| `governance/adr-collisions-baseline.json` | script | `memory/governance/shipped/CYCLE-08.md` +1 | Colisões de número de ADR — catraca anti-bifurcação (só encolhe). O detector já existia (adr-index-generate.mjs lista as colisões desde sempre); este … |
| `governance/adr-tombstones.json` | ci, script | `memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md` +7 | (baseline/estado) |
| `governance/anchor-entry-baseline.json` | ci, script | `memory/requisitos/Arquivos/SPEC.md` +11 | anchor entry/covers GRANDFATHER — US legadas isentas (ratchet só-desce · ADR 0275 advisory→required por calendário) |
| `governance/blade-migration-baseline.json` | script | (só sessão/handoff · 1) | Censo de migração Blade→React — catraca só-desce por escopo (ADR 0277 contrato de completude) |
| `governance/charter-refs-baseline.json` | ci, script | `memory/decisions/0314-poda-gates-onda-2-lei-fusoes.md` +4 | (baseline/estado) |
| `governance/cron-vermelho-esperado.json` | script | `memory/requisitos/Infra/RUNBOOK-acesso-ct100.md` +11 | (baseline/estado) |
| `governance/deadlink-baseline.json` | ci, script | `memory/decisions/0347-deadlink-gate-required-emenda-0314.md` +10 | (baseline/estado) |
| `governance/dependency-direction-baseline.json` | ci, script | `memory/audits/2026-09-21-baselines-de-tolerancia.md` | (baseline/estado) |
| `governance/doc-id-index.json` | ci, script | `memory/decisions/0399-aposentar-rubrica-module-grade-gate-e-baseline.md` +48 | (baseline/estado) |
| `governance/doneness-baseline.json` | ci, script | `memory/audits/2026-09-21-baselines-de-tolerancia.md` | doneness GRANDFATHER — conflitos status×âncora legados isentos (ratchet só-desce · ADR 0302/0275 advisory→required por calendário) |
| `governance/ds-ledger.json` | ci, script | `memory/requisitos/Governance/RUNBOOK-ds-rollout.md` +9 | (baseline/estado) |
| `governance/dup-hot-paths.json` | ci, script | `memory/decisions/0331-anti-duplicacao-work-claim-gate.md` +1 | (baseline/estado) |
| `governance/ghost-rename-map.json` | agente, script | `memory/decisions/0431-pcp-sai-do-desejo-modules-producao.md` +19 | (baseline/estado) |
| `governance/hue-canon.json` | agente, ci, script | `.claude/skills/pageheader-canon/SKILL.md` +1 | Fonte única do hue primário universal (US-GOV-052 P32). O hue vivia em 3 mapas divergentes — pageheader-canon chegou a ter check aprovando o 145 morto… |
| `governance/jana-ragas-baseline.json` | ci | `memory/requisitos/_Governanca/roadmap/P12-decay-real-ragas-recall.md` +10 | Baseline RAGAS canary Jana — recriado via workflow_dispatch jana-ragas-canary.yml (US-COPI-116). Não editar à mão; usar update_baseline=true no dispat… |
| `governance/jana-ragas-real-baseline.json` | agente, script | `memory/decisions/0318-ragas-eval-real-mata-tautologia-ct100-staging.md` +18 | (baseline/estado) |
| `governance/ledger-checkpoints.json` | script | (só sessão/handoff · 1) | (baseline/estado) |
| `governance/module-coupling-baseline.json` | ci, script | `memory/audits/2026-09-21-baselines-de-tolerancia.md` +2 | (baseline/estado) |
| `governance/module-table-coupling-baseline.json` | script | `memory/requisitos/Producao/RUNBOOK.md` +2 | (baseline/estado) |
| `governance/multi-tenant-global-model-contract.json` | php | `memory/requisitos/Cms/adr/tech/0001-site-unico-sem-escopo-por-empresa.md` +2 | (baseline/estado) |
| `governance/multi-tenant-scope-baseline.json` | php | `memory/requisitos/AssetManagement/SPEC.md` +11 | (baseline/estado) |
| `governance/prod-flags.json` | ci, script | `memory/decisions/0399-aposentar-rubrica-module-grade-gate-e-baseline.md` +17 | (baseline/estado) |
| `governance/required-checks-baseline.json` | agente, ci, script | `memory/decisions/0361-errata-0354-teammcp-pest-required-nunca-executado.md` +177 | Required checks de main CONGELADOS — GT-G4 (plano 2026-06-12 §2 GARANTIDA) |
| `governance/reseed-meilisearch-manifest.json` | — | `memory/requisitos/_Governanca/roadmap/P11-kl-e2-renames-reseed-distiller.md` +5 | (baseline/estado) |
| `governance/route-hits.json` | ci, script | `memory/decisions/0399-aposentar-rubrica-module-grade-gate-e-baseline.md` +24 | (baseline/estado) |
| `governance/sdd-scorecard-baseline.json` | agente, ci, script | `memory/requisitos/_Governanca/roadmap/P13-promover-gt-g3-required.md` +30 | SDD scorecard baseline v1 — meta-catraca GT-G3 (plano 2026-06-12 §2 GARANTIDA + §4 Semanas 1-2) |
| `governance/sdd-scorecard.json` | agente, ci, script | `memory/decisions/0391-regime-de-evolucao-por-loops-blade-fora.md` +54 | (baseline/estado) |
| `governance/sdd-verification-ledger.json` | agente, script | `memory/decisions/0319-product-truth-stream-adversario-modulo-analise.md` +46 | (baseline/estado) |
| `governance/uc-lane-baseline.json` | ci, script | `memory/audits/2026-09-21-baselines-de-tolerancia.md` +1 | (baseline/estado) |
| `governance/usabilidade-historico.json` | ci, script | `memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md` +1 | (baseline/estado) |
| `config/a11y-baseline.json` | ci, script | `memory/requisitos/_DesignSystem/adr/ui/0032-alvo-de-toque-erp-denso-1280.md` +1 | (baseline/estado) |
| `config/css-size-baseline.json` | ci, script | `memory/requisitos/TeamMcp/forja-cockpit-visual-comparison.md` +5 | (baseline/estado) |
| `config/design-identity-baseline.json` | ci, script | `memory/decisions/0254-design-identity-grade-deterministico.md` +1 | (baseline/estado) |
| `config/ds-handoff-baseline.json` | script | `memory/reference/prototipo-ui/CODE_NOTES.handoff-ds-2026-09-17-recusado-por-r4.md` | (baseline/estado) |
| `config/eslint-baseline.json` | ci, script | `memory/decisions/0254-design-identity-grade-deterministico.md` +36 | (baseline/estado) |
| `config/handoff-integrity-baseline.json` | ci, script | `memory/requisitos/_DesignSystem/SPEC.md` +2 | (baseline/estado) |
| `config/pageheader-shared-baseline.json` | agente, script | `memory/requisitos/_DesignSystem/MANUAL-CSS-JS.md` +7 | (baseline/estado) |
| `config/stylelint-baseline.json` | ci, script | `memory/requisitos/TeamMcp/forja-cockpit-visual-comparison.md` +5 | (baseline/estado) |
| `config/typecheck-baseline.json` | ci, script | `memory/audits/2026-09-21-baselines-de-tolerancia.md` | Catraca: congela o débito atual de tsc e falha só em REGRESSÃO. Débito cai quando o arquivo for tocado — não fazer backfill em massa (proibicoes §5 20… |
| `config/ui-lint-baseline.json` | ci | `memory/decisions/0209-eslint-9-flat-config.md` +19 | (baseline/estado) |
| `scripts/casos-coverage-baseline.json` | ci, script | `memory/decisions/0403-errata-0402-denominador-ja-inclui-pages-de-modulo.md` +23 | casos:check (ADR 0264 G-1 trio + G-2 rastreabilidade + G-5 metadata + G-6 frescor + G-7 status derivado) |
| `scripts/casos-test-results.json` | agente, ci, script | `memory/requisitos/_DesignSystem/RUNBOOK-contrato-de-tela.md` +21 | casos status derivado (ADR 0264 G-7 — Status por UC vem do veredito real do teste) |
| `scripts/domain-dict-baseline.json` | ci, script | `memory/requisitos/OficinaAuto/RUNBOOK-erradicacao-locacao.md` +3 | dominio:check (ADR 0264 G-4 — dicionário de domínio ⇔ enum de migration + código, Salto #3) |
| `scripts/layout-primitives-baseline.json` | ci, script | `memory/requisitos/_DesignSystem/CHANGELOG.md` +3 | Contagem de flex/grid solto POR ARQUIVO. Gate falha se um arquivo AUMENTAR ou se arquivo novo nascer com flex/grid solto. |
| `scripts/no-mock-baseline.json` | ci, script | `memory/LICOES_CODE.md` +3 | Contagem por REGRA. Gate falha so se uma regra AUMENTAR vs este baseline. |
| `scripts/perf-static-baseline.json` | script | `memory/governance/AUDITORIA-PERFORMANCE-2026-07.md` +3 | perf-static-guard (Onda 4 lente 5b — AUDITORIA-PERFORMANCE-2026-07, ratchet advisory) |
| `scripts/reuse-duplicates-baseline.json` | agente, ci, script | `memory/decisions/0272-arvore-componentes-canonica.md` +4 | (baseline/estado) |

> Total baselines JSON em governance/+config/+scripts: 49 · (mais ~5 dot-baselines na raiz + fixtures em tests/).
