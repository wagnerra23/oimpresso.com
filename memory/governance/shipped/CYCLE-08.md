<!-- GERADO por scripts/governance/shipped-log-generate.mjs (v2, fonte completa). NÃO editar à mão. Rode --write. -->
---
status: parcial
cycle: CYCLE-08
window: "2026-05-31..2026-12-30"
generated: "2026-12-30"
---

# Shipped log (PARCIAL) · CYCLE-08

> ⚠️ **PARCIAL** — janela ainda aberta. Regenerar ao fechar o cycle.
> **Rótulo honesto:** lista o que foi **mergeado em `main`** em `2026-05-31..2026-12-30` (BRT). Merge ≠ deploy ≠ funciona em produção.
> Fonte: REST por sub-janela de dia (sem teto da Search API) + API `/commits` pra push-direto + revert reconciliado. **Não** depende de `Refs: US-XXX`.
> 🚀 = no ar (mergeado ≤ deploy de produção) · ⏳ = mergeado, aguardando deploy (G8, via /api/mcp/version, por data). Limite: área = scope do título (G5 paths-por-PR fora por custo).

## Contagem

- **10702 PRs** mergeados em `main` · 5840 de produto · 4862 de manutenção (docs/chore/test/ci/build)
- **37 entregas push-direto** (commits sem objeto-PR — invisíveis a query de PR)
- **5 revert reconciliado** (par riscado — entrega líquida zero)
- **1157 tocam Design System**
- 🚀 **Deploy de produção:** `48855ba29` (2026-12-30T14:15:08-03:00) · **10702** no ar · **0** mergeados **aguardando deploy**

## Reconciliação — merge ≠ entrega

- ⚠️ **#2104 revertido por #2107** — entrega líquida **zero**.
- ⚠️ **#3150 revertido por #3184** — entrega líquida **zero**.
- ⚠️ **#7637 revertido por #7654** — entrega líquida **zero**.
- ⚠️ **#8825 revertido por #8858** — entrega líquida **zero**.
- ⚠️ **#8857 revertido por #8880** — entrega líquida **zero**.

## Entregas push-direto na main (sem PR)

> Classe que o registro via-PR nunca vê.

- feat(arquivos): OTel no CuradorEngine — o último Service sem span fecha o D9.a
- docs(design): desce 64 .md do Cowork para `prototipo-ui/design-docs/` (lotes 1-4) [C]
- fix(governance): a migração levou 73 telas e 4 máquinas de design ficaram cegas [C]
- feat(jana): contrato visual do Painel — 5 seções pinadas + âncoras + baseline [C]
- fix(main): restaura codebase apagado pelo squash do #2413
- docs(audit): auditoria IA OS 2026-06-06 — 79/100 (era 68 em maio)
- chore(governance): hook PreToolUse bloqueia menu de execução em AskUserQuestion
- ci(financeiro): lane Pest MySQL (baseline+seed) — 5 guards verde [M]
- test(financeiro): lane CI MySQL verde — baseline completo + cleanup + seed mínimo (US-FIN-052) [M]
- chore(repo): remove paths duplicados por case (pt-BR/pt-br · Nfe-/nfe-)
- fix(oficina): tokens da placa em oklch (não hex) — destrava stylelint color-no-hex ratchet
- fix(oficina): tokeniza placa Mercosul (--plate-frame / --plate-ink)
- feat(oficina): re-tokeniza Kanban Oficina → família stage DS (UI-Lint #2228)
- docs(adr): 0244 DS v5 canon + Oficina tela-padrão + Inbox 9.75 régua congelada
- docs(handoff): sessão 2026-06-02 handoff Cowork → main + retorno pro Design
- fix(multi-tenant): recalibra guard business_id + ativa no CI (Tier 0)
- ci(ui): gate de arquitetura roda os testes AppShell/accent/core-screens
- docs(prototipo-ui): mirror charters Vendas/Compras + inventario classes
- refactor(css): tokeniza background #fff -> var(--surface) no bundle financeiro
- test(core-screens): smoke estrutural + scaffold browser das telas-nucleo
- test(arch): gate "toda tela Inertia usa AppShellV2"
- fix(cockpit): accent default = roxo canon 295 (era azul 220 no shell)
- docs(handoff): 2026-06-01 17:45 — US-CRM-078 backend CT-100 + sqlite fora da memoria
- docs(memoria): remove sqlite dos docs de teste (canon = CT-100 MySQL)
- chore(grades): rebaseline Crm 88->87 (drift pos-merge US-CRM-078 backend)
- docs(design): brief tela EnderecoTab lista + seletor na venda (US-CRM-078)
- test(cliente): ContactAddressController test no CT 100 MySQL real, nao sqlite (US-CRM-078 PR2)
- feat(cliente): ContactAddressController CRUD enderecos + rotas + Pest (US-CRM-078 PR2 backend)
- test(cliente): created_by NOT NULL no Contact (MySQL real pegou, sqlite mascarava)
- test(cliente): ContactAddress cross-tenant roda no CT 100 MySQL real, nao sqlite (US-CRM-078)
- docs(canon): testes CT 100 = MySQL real, NAO sqlite (retira conflito que induziu erro)
- fix(spec): last_updated string + US-CRM-078 no us_list (schema gate)
- feat(cliente): contact_addresses + ContactAddress model + Pest cross-tenant (US-CRM-078 PR1)
- fix(charter): page rota valida (schema gate)
- fix(charter): page rota valida (schema gate)
- design: 7 telas overlap — minha versao superset (complementa #2037) [CI-green]
- design: 37 telas <70 -> >=70 + XSS Cms + sidebar dedup (US-TR-309..314) [CI-green]

## Por área (PRs mergeados)

### governance — 618 (+1307 manutenção)
- fix: guard automático de base STALE vs origin/main + PROTOCOL §10.4 Passo 0 (#2033) 🚀
- feat: G4 retorno automático §10.2 — design_return_skipped + workflow pós-merge (#2064) 🚀
- feat: governanca:scorecard — placar [CC]×Jana mecanizado (graduação de lições) (#2151) 🚀
- feat: governanca:ciclo-diario — orquestrador diário advisory (#2152) 🚀
- feat: UC-guards + protocol_freshness — Casos de Uso → GUARD Pest (#2153) · `DS` 🚀
- feat: US-GOV-013 — tornar gate visual ADR 0108 real (sair do stub) (#2217) 🚀
- feat: nudge hook contract-anchor — mecaniza Check 9 (anti-regressão Stage 1) (#2278) 🚀
- feat: reuse-index + gate anti-duplicação de símbolo (JS+PHP) (#2343) 🚀
- feat: gate no-mock-in-prod (stub/mock/rand/NO-OP em controller) (#2344) 🚀
- feat: gate design-spec:check — contrato estrutural por-tela (enactment ADR 0255) (#2357) 🚀
- feat: a11y ratchet — acessibilidade como categoria protegida (determinístico) (#2359) 🚀
- feat: loop de aprendizado two-strikes pra erros de código (#2366) 🚀
- feat: mutation gate advisory (infection) — fecha LC-03 (#2368) 🚀
- fix: registra colisões ADR 0236/0246 + conserta links-fantasma 0180 + ref screen-qa (#2381) 🚀
- feat: sentinela memory-health — batimento cardíaco da memória (ADR 0256 Onda 1) (#2386) 🚀
- feat: ADR 0257 — modelo status/lifecycle/kind de ADR + exceção de normalização (#2387) 🚀
- feat: comando supersede atômico de ADR (peça #2 — modelo adr-tools) (#2393) 🚀
- feat: gerador determinístico de índice de ADR (modelo Log4brains) (#2391) 🚀
- fix: gate libera superseded_by/supersedes + conserta parser do índice (#2395) 🚀
- fix: resolve conflitos de ADR — supersessão atômica de 12 ADRs (ADR 0258) (#2396) 🚀
- feat: revisão de conflitos + GAP 1 (supersede gate duro) + GAP 3 (anti-ressurreição) (#2399) 🚀
- feat: GAP 2 — memory-health ENFORCE + baseline ratchet (#2401) 🚀
- feat: F1 gates — casos:check (trio+rastreabilidade) + dominio:check (ADR 0264) (#2463) · `DS` 🚀
- feat: F1b — harness Playwright + spec Oficina UC-06 (G-3, não-required) (#2466) 🚀
- feat: casos:check G-5 — metadata viva (owner + last_run + Status por UC) (#2467) · `DS` 🚀
- feat: casos:check G-6 — frescor via git (Salto #1 dos 3) (#2469) · `DS` 🚀
- feat: dominio:check Salto #3 — domínio além do enum (cobertura de código) (#2471) 🚀
- feat: casos:check G-7 — Status derivado do verde (Salto #2, F1) (#2472) · `DS` 🚀
- feat: components-tree-guard — arvore canonica de Components/ enforcada (#2542) 🚀
- feat: hook red-first em modo WARN - advisory de nascenca (SDD FV-T0) (#2589) 🚀
- feat: sdd-scorecard agregador GT-G2 — scorecard v1 (3 vivas + 7 not_yet_measured) (#2597) 🚀
- feat: protocolo refutador de backfill IA + ledger + ledger-check (GT-G5, advisory) (#2588) 🚀
- feat: codemod ghost-fix + tabela curada de renames (KL-A1, dry-run only) (#2593) 🚀
- feat: gate-selftest — quem vigia os vigias, fixtures versionadas boa/ruim por catraca (GT-G6, advisory) (#2605) 🚀
- feat: tela DS Rollout + Ledger de Conformidade DS (censo ds-ledger.mjs) (#2621) 🚀
- feat: snapshot diário do scorecard SDD em mcp_sdd_scorecard_history (GT-G7 1/2) (#2617) 🚀
- fix: GLOB_BRACE indefinido no musl derrubava ~6 detects do Module Grade v4 (LC-bug-1) (#2668) 🚀
- feat: hook bloqueador red-first FV-T0 (motor de block, nasce advisory) (#2662) 🚀
- fix: // SUPERADMIN nos bypass de global scope — KB/Financeiro/NfeBrasil (US-GOV-019) (#2679) 🚀
- fix: // SUPERADMIN nos bypass de global scope — OficinaAuto (US-GOV-019) (#2694) 🚀
- fix: // SUPERADMIN nos bypass de global scope — KB/NFSe/Crm/Arquivos (US-GOV-019) (#2696) 🚀
- fix: // SUPERADMIN nos bypass de global scope — PaymentGateway (US-GOV-019) (#2698) 🚀
- fix: // SUPERADMIN nos bypass de global scope — NfeBrasil/ComVis (US-GOV-019) (#2699) 🚀
- fix: // SUPERADMIN nos bypass de global scope — Superadmin/Financeiro/app/misc (US-GOV-019) (#2707) 🚀
- fix: // SUPERADMIN nos bypass de global scope — Whatsapp (US-GOV-019 · fecha a lane) (#2721) 🚀
- fix: ghost-fix.mjs pula **/adr/** (append-only) + teste-guard (#2729) 🚀
- feat: scorecard mede n_quarantine (FV-Q3) — 27 arquivos (#2731) 🚀
- fix: KL-E2 — remove 2 ghosts dos stubs (Modules/Index, Modules/Sells) (#2757) 🚀
- fix: KL-E2 Estoque — falso-ghost Modules/Inventory + baseline órfão (#2763) 🚀
- fix: resolver drift doc↔código US-GOV-018 (ledger §E) (#2772) 🚀
- fix: scorecard honesto — anchor_coverage fonte única + re-arma ratchets (ledger §A-C) (#2770) 🚀
- fix: e2e screen-coverage conta só caminho exato (remove 106 falsos-positivos) (#2783) 🚀
- feat: gerador de backlog indexado read-only (US dos SPEC.md) (#2808) 🚀
- fix: foundation-ratchet conta uso real de RefreshDatabase, não menção (#2810) 🚀
- feat: gate de frescor visual_source (Catraca Viva F0) (#2941) 🚀
- feat: gate de tela órfã/morta (Catraca Viva F1) (#2943) 🚀
- feat: reincidencia-guard standalone (C3/C4/C5 · advisory) (#2950) 🚀
- feat: catraca Contrato de Tela — fidelidade visual (advisory) (#2973) 🚀
- feat: status `recusado` first-class no adr.schema + seção Recusadas no índice (#2989) 🚀
- fix: sincroniza enum `recusado` nos 4 enforcement points (completa #2989) (#2991) 🚀
- feat: stream MEM no sdd-scorecard — une SDD + memória num só sistema (keystone peça 4) (#3012) 🚀
- feat: distiller_freshness instrumentado (PR-D · peça 3) (#3020) 🚀
- fix: decodifica títulos !!binary base64 no índice de ADR (#3056) 🚀
- fix: registra hook R10 (block-pr-without-approval) em settings.json (#3058) 🚀
- feat: plan-health Check J (Onda 1 do ADR 0294) (#3076) 🚀
- feat: gerador plans-index + fix Check J (resto da Onda 1, ADR 0294) (#3082) 🚀
- feat: gerador do Índice de Planos Vivos + teste canário (ADR 0294) (#3086) 🚀
- feat: memory-health Check K — detector dos planos perdidos (advisory) (#3087) 🚀
- feat: memory-health Check K — decisão em session log sem âncora (#3084) 🚀
- fix: índice de planos gerado não propaga Modules/<X> (anti-ghost) (#3089) 🚀
- feat: adr-index double-supersede — conflito de herança vira gate (#3085) 🚀
- fix: endurece Check K após review adversarial (idade + âncora estrutural) (#3091) 🚀
- fix: endurece hook R10 — comentário stale + 3 bypasses (review adversarial) (#3093) 🚀
- feat: bateria de sentinelas honesta + bite-tests + agregador (#3098) 🚀
- feat: plan-health — sentinela de planos órfãos (ADR 0294 Onda 1) (#3100) 🚀
- feat: plan-health no Daily Brief + gate CI advisory (ADR 0294 Onda 1) (#3103) 🚀
- fix: drift-sentinel skip-guard honesto — dormant sem OPENAI_API_KEY (#3108) 🚀
- feat: jana:plan-drift — drift plano↔tasks MCP (ADR 0294 Onda 2) (#3105) 🚀
- feat: baseline-tamper-guard — anti-grandfather (Gap 2 blueprint SDD) (#3128) 🚀
- feat: exceção append-only p/ migração legacy→canônico de frontmatter ADR (ADR 0297) (#3139) 🚀
- fix: mapeia colisão ADR 0294 no adr-alias-map (13→14) (#3134) 🚀
- feat: baseline-tamper-guard cobre +5 baselines (1/6→6/6) — Onda 1 (#3151) 🚀
- feat: gitleaks full-history scan + .gitleaks.toml (Onda 1 · segredos) (#3148) 🚀
- feat: sentinela transporte CT100→main — mcp_served_drift + index_freshness + escalonamento (Onda 1) (#3160) 🚀
- feat: 8 US-GOV do roadmap SDD (sweep ao vivo da sessão) (#3168) 🚀
- feat: promover foundation-ratchet a required — 1º dente SDD em L3 (DRAFT pré-14d) (#3143) 🚀
- feat: US-GOV-042 — anchor-lint status:arquivado + MemCofre/SRS (A3 do sweep) (#3169) 🚀
- feat: reconcilia detector×corretor ghost + renames Classe A + cron distiller (P11 KL-E2/E3) (#3155) 🚀
- feat: commit-back do floor SDD pra main (scorecard não-stale · P01/Gap-1a) (#3142) 🚀
- feat: instrumenta pcov no CT100 + measureCoverage no scorecard (SDD P07) (#3150) 🚀 — ⚠️ REVERTIDO por #3184 (líquido 0)
- fix: isenta _Governanca/roadmap/ no anti-ghost (fecha US-GOV-035 + o vermelho) (#3175) 🚀
- feat: tamper-guard fecha grandfather dos 4 baselines (P05 · vetor #2848) (#3144) 🚀
- fix: isenção roadmap no allMdLive — fecha o anti-ghost vermelho (de verdade) (#3176) 🚀
- feat: 2º dente SDD — SDD scorecard ratchet (GT-G3) required-candidate [DRAFT] (#3181) 🚀
- fix: shipped-log gerador honesto v2 + test (fonte completa) (#3188) 🚀
- fix: cron shipped-log usa PAT no auto-PR (senão CI não dispara) (#3194) 🚀
- feat: linha de saúde do shipped-log no Daily Brief (resíduo fase 2) (#3196) 🚀
- feat: catraca charter_refs_broken — required-ready no main (US-GOV-043) (#3195) 🚀
- feat: dup-detector L3 — trava anti-duplicação de trabalho (MVP) (#3200) 🚀
- fix: cron shipped-log sem concorrência nem PR duplicado (#3198) 🚀
- fix: soak de promoção 14d→3d (Wagner) + anti-dup L3 implementada (#3205) 🚀
- feat: G8 — shipped-log cruza deploy real (no-ar vs aguardando) (#3208) 🚀
- feat: teto de gates — Check M exige terminal+anchor em workflow novo (ADR 0298) (#3210) 🚀
- feat: O2 — registro de componentes máquina-legível + sentinela de drift (a 'única coisa') (#3215) 🚀
- feat: block-figma-without-optin — Figma não é fonte de design (rede L0–L5) (#3213) 🚀
- feat: O1 — medidor de aceitação Cowork→code (rework/first-pass · a '%' contada) (#3214) 🚀
- feat: reconcile-triplet — gate de paridade por setor 3-way (charter↔protótipo↔produção) (#3232) 🚀
- feat: doneness-lint — catraca advisory de conflito status:×âncora (ADR 0298) (#3237) 🚀
- fix: doneness-lint cita ADR 0302 (era 0298 — colisão de número) (#3239) 🚀
- fix: G-7 lê só o primeiro glyph do Status (prosa não vira green) (#3241) 🚀
- feat: anchor-lint SA-A2-bis (wired+testado) + ADR 0303 (#3240) 🚀
- feat: alocação de número ciente de trabalho em voo + Check N (ADR 0304) (#3249) 🚀
- fix: exige trailer BASELINE-GROW pra crescer casos-coverage-baseline (#3258) · `DS` 🚀
- feat: liga doneness-lint no CI (advisory) — ADR 0302 (#3305) 🚀
- feat: G1a — anchor-lint covers-check (testado_sem_covers, advisory) (#3310) 🚀
- feat: G1b-entry — gate de entrada (regra nova exige aceite + teste) (#3315) 🚀
- feat: G1b-verde — anchor-lint --junit prova teste-que-cobre VERDE por arquivo (Phase B) (#3318) 🚀
- feat: armar gates da âncora (entry/covers) — advisory diff-aware + baseline grandfather (ratchet só-desce) (#3320) 🚀
- fix: reconcilia 6 âncoras NfeBrasil (doneness) + grandfather entry/covers legado (#3324) 🚀
- feat: baseline-grandfather no doneness-lint (espelha #3320) — só conflito NOVO morde (#3330) 🚀
- feat: charter-live-signal — status:live precisa de sinal de prod (Fase 1 · consumidor) (#3339) 🚀
- feat: armar charter-live-signal — gate-selftest + job diff-aware no anchor-drift (#3341) 🚀
- feat: governance:prod-flags — produtor do prod-flags.json (metade produtor) (#3346) 🚀
- feat: anchor-lint req_sem_lane — covers só conta com teste em lane de JUnit (item b) (#3344) 🚀
- fix: allowlist perfil + if:always nos gates advisory design-memory (#3352) 🚀
- feat: pluga anchor-coverage + sdd-scorecard no painel governance-audit (#3362) 🚀
- fix: R10 aceita afirmativo curto só sob gate de contexto (#3365) 🚀
- fix: R10 aceita "ok merge" curto + escape acionável via arquivo-marcador (#3370) 🚀
- refactor: cor de status crua -> token semântico DS (10 -> 4) [CC] (#3399) 🚀
- refactor: Audit filtros <select> nativo → Select Radix DS (ds/no-native-select 4→0) [CC] (#3405) 🚀
- fix: Audit white-screen — filtra value="" nos SelectItem (regressão #3405) [CC] (#3411) 🚀
- feat: catraca anti-bifurcação de número de ADR (colisão nova morde) (#3434) 🚀
- fix: zera 2 violações dos guards Tier-0 (destrava armamento do gate) (#3438) 🚀
- fix: destrava commit-back do floor SDD (auto-PR em vez de push rejeitado desde 24/jun) (#3442) 🚀
- feat: gateia DesignSync (claude.ai/design) — fecha Gap 1 da ADR 0299 [CC] (#3460) 🚀
- feat: gate-skill design-sync — matcher Skill (Eixo B real do ADR 0315) [CC] (#3474) 🚀
- feat: repontar gates de colisão de ADR pro adr-collisions-baseline.json (ADR 0274 §3) [CC] (#3479) 🚀
- fix: rodar AdrNumberCollisionTest per-PR (fecha falsa-cobertura) + resíduos #3479 [CC] (#3480) 🚀
- fix: RAGAS baseline via auto-PR — destrava P12-D (branch protection) [CC] (#3485) 🚀
- feat: esquecimento real de ADR morta — mecanismo (ADR 0316 + gerador tombstone-aware) [CC] (#3487) 🚀
- fix: anchor-lint reconhece "Acceptance criteria" como DoD [CC] (#3489) 🚀
- feat: auto-canário do cron memory-health (Onda 1b · ADR 0317) [CC] (#3491) 🚀
- feat: máquina de revisão de ADR — ADR 0317 + supersedes_partially (Onda 1a) [CC] (#3490) 🚀
- fix: 0035 volta a viva — corrige over-claim da 0048 (1a aplicação da máquina ADR 0317) [CC] (#3496) 🚀
- feat: endurece gate append-only — G1 supersedes_partially na allowlist + G5 delete exige lápide [CC] (#3497) 🚀
- fix: 5 ADRs mortas-por-erro → vivas (colisão + seção, incl. 0005 Tier-0) — G3 cluster 1 [CC] (#3502) 🚀
- fix: 4 ADRs da memória mortas-por-erro → vivas (supersede parcial) — G3 cluster 2 [CC] (#3504) 🚀
- fix: 0078 morta-por-erro → viva-parcial (meta-skill viva) — G3 (#3514) 🚀
- feat: Check O (morta-mas-canon) — G4/Onda 2 da máquina de revisão (ADR 0317) (#3517) 🚀
- feat: EVENTO-prosa — fecha a Onda 2 da máquina de revisão (ADR 0317) (#3518) 🚀
- feat: Check R (revisão vencida por TTL) — Onda 3 parte 1 (ADR 0317) (#3519) 🚀
- feat: G6 — watchdog dos 13 crons de governança (ADR 0317 §2) (#3522) 🚀
- feat: ledger-check exige refutador tier SUPERIOR + reconhece fable/mythos (P10) (#3530) 🚀
- fix: P14 — catraca do floor MORDE no required [CC] (#3536) 🚀
- feat: arma n_quarantine no baseline GT-G3 — 27 arquivos, catraca só-desce (P14 carona) [CC] (#3537) 🚀
- feat: métrica sqlite_corruptors ARMADA no scorecard — fusão no GT-G3 required (P14 carona 2) [CC] (#3548) 🚀
- fix: CODEOWNERS aponta paths vivos pós-renames (Copiloto→Jana, PontoWr2→Ponto, MemCofre→SRS) (#3559) 🚀
- fix: mapeia sqlite_corruptors no WATCHDOG_SOURCES — protection-drift 100% verde (P14 fecho) [CC] (#3567) 🚀
- feat: arma anchor_coverage no baseline GT-G3 — floor 55.2% (risco nº 1 da avaliação 75/100) [CC] (#3586) 🚀
- feat: promove gate-selftest a REQUIRED (GT-G6 — quem vigia os vigias) [CC] (#3591) 🚀
- feat: arma distiller_freshness no baseline GT-G3 + reconcilia fonte ragas_real_uptime [CC] (#3603) 🚀
- feat: M3 — linha de revisão de ADR no Daily Brief + flush trimestral (ADR 0317 Onda 3) [CC] (#3606) 🚀
- feat: transporte do RAGAS real semanal — órfã governance/ragas-real-trend + measureRagasRealUptime [CC] (#3612) 🚀
- feat: Onda 0c — sentinela exposicao-tier0 (Tier-0 × cobertura + cron semanal) [CC] (#3697) 🚀
- feat: Onda 0b — régua estendida (casos_coverage + D1 + foto lado a lado) [CC] (#3698) 🚀
- feat: sentinela BRIEFING × código — staleness porta-vs-código (eixo ausente) [CC] (#3720) 🚀
- fix: anchor-lint aguarda flush do stdout antes do exit — mata truncamento sob pipe (node ≥22) [CC] (#3782) 🚀
- feat: promove ledger-check GT-G5 a enforce — refutação de lote IA vira gate [CC] (#3783) 🚀
- feat: Check S — sentinela de frescor da camada de entrada [CC] (#3799) 🚀
- feat: Check T (fact-anchor) + Check U (limbo) [CC] (#3802) 🚀
- feat: Check V — links internos quebrados na canon [CC] (#3803) 🚀
- feat: governance-backlog-sync — proponente memory-health → Stories [CC] (#3809) 🚀
- feat: US-GOV-046/047/048 — Stories do backlog de conhecimento [CC] (#3810) 🚀
- feat: fecha gap #1 backlog — regen + Check W frescor [CC] (#3812) 🚀
- feat: Check X cobertura de auditoria + plano de aprofundamento das avaliações [CC] (#3816) 🚀
- fix: grader D8.a detecta throttle em array + D4.d detecta OtelHelper/Activitylog [CC] (#3833) 🚀
- feat: MV1 espinha dorsal dos sinais vitais — stream Módulo Vivo [CC] (#3856) 🚀
- feat: MV2 cron-metabolismo — batimento nightly do Módulo Vivo [CC] (#3857) 🚀
- fix: fixes do adversário de arquitetura — 5 achados alta + docs canon [CC] (#3861) 🚀
- feat: fila de prontidão do protótipo (MV3) + regra de precedência [CC] (#3863) 🚀
- feat: boost de protótipo no metabolismo MV — telas 1-ciclo sobem na fila [CC] (#3864) 🚀
- governance: identidade canônica de âncora/espelho — path completo + hash normalizado (arte #1+#2) (#3882) 🚀
- governance: frescor do espelho — dispatch logado + ledger + SLA advisory (arte #3+#4+#5) (#3883) 🚀
- feat: design-diff.mjs — comparação design×prod MEDIDA (defesa mecânica do strike 2) [CC] (#3918) 🚀
- feat: freshness manifest v3 — deps de render (fecha o furo LC-07 do app.jsx) [CC] (#3919) 🚀
- feat: produtor prod-flags merge-safe — liga a máquina sem regredir outros módulos [CC] (#3963) 🚀
- feat: sentinela de drift git↔espelho do DS (advisory) — P3 [CC] (#3991) 🚀
- feat: sentinela visual-comparison-staleness — fecha o último órfão de frescor do loop de design [CC] (#4002) 🚀
- fix: reconcilia canon do processo com a realidade — pageheader C4 aprovava o hue morto [CC] (#4003) · `DS` 🚀
- feat: hook block-brl-values-in-memory (.mjs) — nega valor BRL nao-redigido em memory/**/*.md [CC] (#4004) 🚀
- feat: knowledge-drift detecta citação-fantasma de path (workflow/script) + tombstone + --selftest [CC] (#4006) 🚀
- feat: ref-integrity.mjs — integridade referencial rota↔código (P10, advisory) (#4010) 🚀
- feat: sentinela adr-proposto-parado — pendência de ratificação vira alerta, não esquecimento [CC] (#4011) 🚀
- feat: âncora estável data-contract no lado vivo do &lt;tela&gt;.map.json (#4022) 🚀
- feat: evals de outcome dos PRs do agente (DORA) — change-failure/accept/time-to-merge (#4024) 🚀
- feat: fonte única de skills-tier (índice gerado) + hue-canon com verificador — US-GOV-052 P31+P32 [CC] (#4032) 🚀
- feat: doc-freshness-score — radar de frescor 0-100 por doc (Roubo #5 · régua Dosu) [CC] (#4031) 🚀
- feat: pr-critic — critic adversarial de PR ancorado em contrato (advisory) [CC] (#4029) 🚀
- fix: sentinela libera proposta FORMALIZADA — mata os 5 🔴 permanentes pós-#4034 [CC] (#4038) 🚀
- feat: anchor-lint 4º veredito `servido` + charter-live-signal 3ª fonte (ledger de hits) [CC] (#4051) 🚀
- feat: feature-trio requirements/plan/tasks com blocked_by — template + lint advisory + piloto US-RB-052 [CC] (#4044) 🚀
- feat: sinal "servido" — coleta de hits por rota (flag default OFF) [CC] (#4043) 🚀
- fix: MOD_REF_RE ignora path de teste tests/{Feature,Unit}/Modules/<X> (ghost falso) [CC] (#4063) 🚀
- feat: complementos estado-da-arte 2026 no feature-trio (Clarify + design.md Kiro + EARS 6 formas) [CC] (#4066) 🚀
- feat: reguas-do-sistema ganha Fase Integração — mata o "0 acima" falso (#4074) 🚀
- feat: ADR 0334 — modelo 3-camadas + alarme anti-atrofia da inteligência de negócio (proposto) (#4077) 🚀
- feat: gerador criar-tela — tela nasce carimbada do Padrão de Tela [CC] (#4111) 🚀
- feat: gate ciclo-completo — ciclo obrigatório por tela + GOLDEN-LIVE [CC] (#4112) 🚀
- feat: M1 — detector de mudança de UI não-declarada + norma RESPEITAR-PROTOTIPO (#4134) 🚀
- feat: passe repetível charter-promote-signal + 1ª run (Produto/Index) [CC] (#4155) 🚀
- fix: anchor-lint loadJunit resiliente — junit inválido → behavior_unknown, não crash/false-red (V6-A) [CC] (#4161) 🚀
- feat: system-map emite seção Auditorias & Gates (#4163) 🚀
- feat: agenda snapshot diário do scorecard SDD no CT 100 (P06/GT-G7) [CC] (#4171) 🚀
- feat: onboarding-canary — máquina que re-testa o onboarding (#4173) 🚀
- fix: mapeia distiller_freshness no WATCHDOG_SOURCES (zera o último 🟡) (#4178) 🚀
- fix: anchor-lint verde só julga teste in-lane — US nightly-only → behavior_unknown, não false-red (V6-C) [CC] (#4182) 🚀
- fix: watchdog GT-G4 mede frescor da órfã pelo computed_at do CONTEÚDO, não pelo tip (#4160) 🚀
- feat: anchor-lint consome nightly full-suite sharded + noite parcial → unknown (V6-B link 3) [CC] (#4184) 🚀
- feat: ativa o gate verde advisory da nightly — transporte (elo 2) + job anchor-drift (elo 4) (V6-B) [CC] (#4185) 🚀
- fix: snapshot SDD CT100 consome artefato versionado — UMA composta reproduzível (#4193) 🚀
- feat: agent-cost-per-pr — custo USD por PR do agente (advisory · item #7 grade-das-réguas) [CC] (#4195) 🚀
- fix: fia drift_alarms + read_path_hops no scorecard SDD (2/3 not_yet_measured saem) (#4196) 🚀
- fix: tamper-guard compara com base fresca (origin/main), não base.sha da criação do PR (#4215) 🚀
- feat: P15 done=comportamento — doneness v2 (done×DoD aberto) + sweep selftest-registry [CC] (#4210) 🚀
- refactor: detector de papel reconhece consumo transitivo do canon [CC] (#4293) 🚀
- feat: US-GOV-054 — bite-log retroativo dos 3 gates DS required [CC] (#4311) 🚀
- feat: hook design-agente-ativa + reconciliação memória (parte 2 do #4320) [CC] (#4322) 🚀
- feat: classificar impacto visual fail-closed (#4335) 🚀
- feat: plumbing do manifesto por-UC — JUnit das lanes → G-7 (10%→17%) [CC] (#4377) 🚀
- fix: gate para de chamar ganho não travado de "all clear" (#4394) 🚀
- feat: liga o alarme da 0334 — a sentinela existia e nunca disparava [CC] (#4410) 🚀
- feat: C11 — invoca o corpus de injection (path-filter + cron) (#4409) 🚀
- feat: C8 — âncora ganha eixo TEMPORAL (verificado@sha × HEAD) (#4429) 🚀
- feat: Check P — registry de automação apontando pra arquivo morto (memory-health) (#4434) 🚀
- feat: memory-schema REQUIRED em charter+spec (ADR 0341 — o commit que ficou fora do #4411) (#4439) 🚀
- feat: anchor-content-check NO-SECTION — dead-anchor de fragmento [CC] (#4441) 🚀
- feat: C1 — aritmética de viabilidade do contrafactual de corpus (#4451) 🚀
- feat: F2 — sentinela de staleness do AGENTS.md (eixo 5) (#4453) 🚀
- feat: validador-modulo-prototipo — passe adversarial de módulo × protótipo [CC] (#4445) 🚀
- feat: scaffold + smoke do contrafactual de corpus ([W] gastar) (#4469) 🚀
- feat: tipo `juiz` no ledger — calibração do juiz vs rótulo humano (chip C10) (#4472) 🚀
- feat: sink da sentinela de staging → mcp_alertas (brief/inbox) [CC] (#4473) 🚀
- feat: promove gate ADR (memory/decisions/*.md) a required — emenda 0341 (Fase 3) [CC] (#4479) 🚀
- feat: passo 7 governance-pr-summary — injeta bloco de custo por PR (pós-merge, advisory) [CC] (#4491) 🚀
- feat: bite-log dos gates de design (DR-2a da ADR 0336) [CC] (#4522) 🚀
- feat: IngestLivenessChecker — alarme anti-SPOF do pipe MEM-CC-1 [CC] (#4519) 🚀
- fix: append-only gate exclui _TEMPLATE.md do check de handoff [CC] (#4523) 🚀
- fix: fecha furos forward-only nos templates/skills de memory [CC] (#4518) 🚀
- feat: custo-por-PR-sobrevivente — cruza custo × change-failure [CC] (#4534) 🚀
- feat: --strict-coverage no briefing-staleness (bite não-gameável de cobertura) (#4545) 🚀
- feat: refuter-canary — anti-Goodhart do layer de agente (fixture-plantada + selftest) [CC] (#4559) 🚀
- feat: manifesto de hooks fonte-única — gerador + --check + selftest [CC] (#4562) 🚀
- feat: spec-lib-staleness — eixo 6, doc de lib × versão travada no composer.lock [CC] (#4565) 🚀
- feat: two-strikes cobre erro de PROCESSO — advisory ≠ defesa mecânica [CC] (#4589) 🚀
- feat: auto-feed do ledger — reconciliacao secao5<->LICOES_CODE (surface forward-only) [CC] (#4599) 🚀
- feat: module-surface — Superfície de código derivada por módulo (Gap 2, Financeiro) [CC] (#4607) 🚀
- feat: rubrica FUNCAO-scorecard + skill juiz (Fase C, rubrica-primeiro) [CC] (#4614) 🚀
- feat: espalha SUPERFICIE.md (7 módulos) + gerador cobre Classe B/Venda [CC] (#4612) 🚀
- feat: 1º scorecard de função (ProductUtil) — bite-test passou (Fase C, PR-C2) [CC] (#4616) 🚀
- feat: tópicos vivos e aprendizado por crítica revisada (#4617) 🚀
- feat: fixture não-circular do juiz funcao-scorecard (grade 4/10 → provado) [CC] (#4619) 🚀
- feat: arrume da fixture — twins difíceis + κ (não-circular 6,5→7,5) [CC] (#4620) 🚀
- feat: braço-incidente + C4/C5/C7 na fixture funcao-scorecard (N 11→20; não-circular 7,5→8,5) [CC] (#4625) 🚀
- governance: calibração funcao-scorecard vs gold HUMANO (folha cega + gabarito selado) [CC] (#4626) 🚀
- feat: grafo tipado derivado dos SCOPE.md — catalog.json consultável [CC] (#4629) 🚀
- feat: module-surface cobre Produto (Classe B) + SUPERFICIE [CC] (#4624) 🚀
- feat: desdobra C7 do funcao-scorecard em C7a–C7d (binário) + integra fixture 25-twin [CC] (#4634) 🚀
- feat: module-surface cobre os 5 módulos com namespace Inertia ≠ nome (PAGES_NS) [CC] (#4633) 🚀
- feat: fato bi-temporal no tópico (valid_from/valid_until ancorados em supersessor) [CC] (#4639) 🚀
- feat: resolvedor reclamação → cadeia de responsabilidade (read-only) [C] (#4641) 🚀
- feat: funcao-scorecard validação-por-outcome — probe + ADR-proposta (r=0.26 medido) [CC] (#4642) 🚀
- feat: hash-chain Rekor-style + proveniência pinada no ledger + re-check de frescor das lápides §5 [C] (#4643) 🚀
- feat: funcao-scorecard rodada 6 — cross-família + fronteira + 2 leaks residuais fechados (não-circular 8,5→9,0) [CC] (#4645) 🚀
- feat: promove gate Tópico a required — override soberano [W] (emenda ADR 0346) [CC] (#4646) 🚀
- feat: fechar scorecards e catálogo consultável (#4644) 🚀
- fix: mwart-hook aceita RUNBOOK por rota/subdir + charter validado (falso-positivo tela aninhada) [CC] (#4653) 🚀
- feat: scorecard de sinais-vivos por serviço + aba consultável (Catálogo/IDP) [CC] (#4648) 🚀
- fix: funcao-scorecard stripTells preserva @covered-by (evidência C2) — regressão do merge #4644 [CC] (#4654) 🚀
- feat: tema-owner — detector advisory de dono-de-tema (anti-duplicação de estrutura) [CC] (#4649) 🚀
- fix: module-surface --all fecha silent-cap dos módulos ativos com active ausente (#4655) 🚀
- fix: funcao-scorecard --pack cego por default (--fossil pro pack cru) (#4657) 🚀
- feat: rodada HUMANA do juiz funcao-scorecard (gap #1) — [W] rotulou 9 às cegas · K/9=7/9 κ=0,591 · não-circular 9,0→9,2 [CC] (#4659) 🚀
- feat: hook bloqueia editar arquivo GERADO à mão (authority: generated) [CC] (#4667) 🚀
- feat: fecha ciclo documental com recibo (#4671) 🚀
- fix: comparativos/ classifica como research, não governance (#4682) 🚀
- feat: deadlink-gate — catraca de integridade referencial doc↔doc (ADR 0256) (#4700) 🚀
- feat: promove deadlink-gate a REQUIRED — emenda ADR 0347 à 0314 (#4704) 🚀
- feat: promove briefing-coverage a REQUIRED com teste de mordida (ADR 0348) [CC] (#4706) 🚀
- feat: fact-anchor cobre versões deriváveis de stack + teste hermético (#4707) 🚀
- feat: ID estável doc↔doc — índice + auto-religador + triagem [CC] (#4711) 🚀
- feat: promove fact-anchor (Check T) a FAIL-class — emenda ADR 0349 (#4713) 🚀
- feat: PR5 — backfill físico de id: (reference + governance, 126 docs) [CC] (#4714) 🚀
- feat: PR6 Compras — id: físico (16 docs) + pré-checks toxic completos [CC] (#4719) 🚀
- feat: PR6 lote grande — id: físico em 777 docs (requisitos + charters) [CC] (#4723) 🚀
- fix: reconcilia âncora morta US-MWART-001 (.ps1 → .mjs) (#4726) 🚀
- feat: PR6 fresh-6 — id: físico em 172 docs (módulos destilados frescos) [CC] (#4729) 🚀
- feat: PR6 stale bundle — 4 módulos re-destilados + id: em 116 docs [CC] (#4737) 🚀
- feat: PR6 stale — PaymentGateway re-destilado + id: em 7 docs [CC] (#4734) 🚀
- feat: LC-08 ganha sonda que morde — instrumento errado vs porta viva [W] (#4771) 🚀
- fix: fecha 2ª porta do P1 — Grep entra por `glob`, não por `pattern` [W] (#4772) 🚀
- feat: LC-08 ganha o par P3 — data de git log em clone raso [F+C] (#4779) 🚀
- fix: fia o --check do tasks-index — a maquina existia, o fluxo nao [F+C] (#4784) 🚀
- feat: catalog-graph ganha --mermaid — o grafo derivado vira VISTA [F+C] (#4788) 🚀
- feat: régua sobrevive a morte parcial + 2 propostas mortas por medição [F+C] (#4794) 🚀
- fix: reconcilia fronteira de módulo — owner/trust Whatsapp, dono único de tabela, rubrica de bucket [W+C] (#4795) 🚀
- feat: watchdog mede ENTREGA, não só liveness + flag "obra parada" no brief [W+C] (#4798) 🚀
- fix: banner two-strikes atribui o ledger a quem conserta + para de mandar re-propor gate enterrado (#4801) 🚀
- fix: scorecard _template atribuía a um escritor que NÃO EXISTE (a causa dos 71d invisíveis) (#4804) 🚀
- feat: hook-bites — dead man's switch dos hooks de runtime (advisory) (#4810) 🚀
- feat: liga o sdd-output-lint + regra "ligue a máquina" no canon (#4811) 🚀
- feat: hook-replay — testa hook contra telemetria REAL, não fixture inventada (#4813) 🚀
- feat: valida coerência do ledger de réguas — achou 6 vereditos falsos [W+C] (#4818) 🚀
- fix: SDD entra no radar de frescor — era o único artefato do programa sem sentinela (#4814) 🚀
- feat: cadeia de requisitos US→CU→UC→teste, derivada e com status (#4816) 🚀
- refactor: terceira via do v4 — poda o morto, mantém o vivo, revisa os 5 [W+C] (#4822) 🚀
- fix: reconcilia as 2 portas que contam tela (280 vs 235) na fonte única (#4836) 🚀
- fix: loop IA-OS dizia "LOOP FECHADO" com o item #6 aberto (LC-11) (#4833) 🚀
- fix: unifica as 2 definições restantes de "tela" na fonte única (280/243 → 235) (#4840) 🚀
- feat: US-GOV-056/057/058 — as 3 pendências entram no canal HITL (#4841) 🚀
- feat: medidor de drift declarado × aplicado em permissão (fase 1: medição) (#4849) 🚀
- feat: elo detectar→decidir — sentinela escala pro canal HITL do brief (#4846) 🚀
- feat: sentinela de exposição Tier-0 publica no Daily Brief + fix do medidor (4→29 cobertas) (#4843) 🚀
- fix: a porta da cadeia contava tela sem recursão e stub como cobertura [W+C] (#4855) 🚀
- feat: loop IA-OS ganha o 3º estado — descartado ≠ feito ≠ pendente (#4856) 🚀
- fix: 3 máquinas que cobram estavam cegas — todas achadas pelos chips [W+C] (#4858) 🚀
- feat: elo do alerta — o vermelho do eval da Jana chega no HITL (#4857) 🚀
- fix: status da US vivia fora da janela — 228 US em falso-verde [W+C] (#4863) 🚀
- refactor: fonte única do parser de UC ganha o BLOCO — 4 dos 5 usos precisavam dele [CC] (#4871) 🚀
- refactor: casos-coverage-guard consome a lib que saiu dele — fecha o ciclo [CC] (#4889) · `DS` 🚀
- refactor: screen-grade-report usa o parser da lib em vez da cópia do split [CC] (#4888) 🚀
- fix: 3 regex de UC fora da fonte única — um PERDIA 3 UC que o casos-gate cobrava [CC] (#4885) · `DS` 🚀
- feat: teammcp-pest promovido a REQUIRED — emenda ADR 0354 à 0314 [W+C] (#4901) 🚀
- fix: ledger lia `Gate: none — <justificativa>` como nome de gate [CC] (#4915) 🚀
- fix: o detector de "UC morto" truncava no hífen e acusava um id que não existe [CC] (#4925) 🚀
- fix: CT 100 provisionado + errata — nunca foi sqlite, os dois artefatos erravam [CC] (#4926) 🚀
- fix: requisitos-status enxerga módulo cujo namespace de Pages difere do nome (#4940) 🚀
- fix: SPEC encerrado sai do corpus dos gates (56 US) + grade do ciclo de vida — 5,0/10 [C] (#4950) 🚀
- feat: ADR 0355 consolida done-ness (supersede 0302+0337) + SPEC encerrado sai dos gates [C] (#4959) 🚀
- fix: o detector de órfãos contava COMENTÁRIO como invocador (#4964) 🚀
- feat: censo da camada de IA derivado no system-map [C] (#4973) 🚀
- fix: âncora do system-map compara estrutura, não alinhamento [C] (#4993) 🚀
- feat: grupo de memória por módulo + ciclo-adversary [C] (#4995) 🚀
- fix: lapide-recheck deixa de gritar 100% falso-positivo [C] (#4997) 🚀
- fix: watchdog para de afirmar verde quando não conseguiu medir [C] (#4999) 🚀
- feat: registry enxerga a 2ª forma de selftest órfão, e a fila vai a zero [C] (#5000) 🚀
- fix: knowledge-drift separa ghost JÁ TRIADO de ghost NOVO [C] (#4998) 🚀
- feat: a porta por tela responde "posso ligar?" (charter × sinal) [F+C] (#5013) 🚀
- feat: hook avisa quando doc nasce fora do índice do RAG (#5020) 🚀
- fix: deadlink-gate resolve ADR tombada — destrava o esquecimento real (0316 × 0347) (#5027) 🚀
- feat: ADR 0358 doutrina de teste (tenant biz=98) + esquece a 0101-tests fisicamente (#5028) 🚀
- fix: consertos pós-merge da 0358 — golden set do recall, labels honestos, errata 0359 (#5033) 🚀
- feat: resgata o gerador de UI-CATALOG do Modules/Admin [C] (#5045) 🚀
- feat: fecha impacto documental por diff (#5049) 🚀
- fix: anti-ghost — escape valve fantasma + honra citação histórica de módulo REMOVIDO [C] (#5053) 🚀
- fix: arma o bite-test do escape anunciado + lápide LC-15 com errata do #5053 [C] (#5055) 🚀
- fix: fecha primeiro recibo documental real (#5059) 🚀
- fix: module:specs afirmava ausência medindo comando que nem rodou [C] (#5085) 🚀
- fix: liga o doc-id-index --check e resolve a colisão de id que ele acusava (#5087) 🚀
- fix: SUPERFICIE do Ponto volta a bater com a árvore (176→177) [C] (#5093) 🚀
- fix: reponta as 2 âncoras órfãs do rename Brief→Forja (anchored_dead 2 → 0) [C] (#5103) 🚀
- refactor: incorpora a POLÍTICA do ADS — PolicyEngine + GovernanceRulesService [C] (#5128) 🚀
- feat: fecha gap "scripts/** + agents sem índice-dono" (MAQUINAS-INVENTARIO enforçado) (#5155) 🚀
- feat: auto-sync da âncora doc→código — o mecanismo do Swimm, traduzido [C] (#5157) 🚀
- feat: resolve 83% das âncoras e carimba as 55 — a dimensão sai de cobertura zero [C] (#5159) 🚀
- feat: expande as 8 refs ambíguas e liga o --check em CI [C] (#5163) 🚀
- feat: casos:report publica o TETO de prova (advisory) [C] (#5185) · `DS` 🚀
- feat: mede alcance teste-x-lane + regra forward-only no PR (#5203) 🚀
- fix: transcrição de lápide não é ponteiro — destrava a matriz do painel [C] (#5232) 🚀
- feat: watchdog passa a ver "rodou ≠ deu certo" — eixo 3 do cron [C] (#5234) 🚀
- fix: errata da revisão adversarial dos #5232/#5234 [C] (#5235) 🚀
- fix: auto-PR de secrets afirmava sucesso enquanto abortava [C] (#5248) 🚀
- feat: fact-anchor ganha a fonte "tabela" — §5.2 do SDD ancorada no schema versionado (#5247) 🚀
- feat: gerar trio SDD pela máquina dona [C] (#5254) 🚀
- feat: faxineiro de worktrees decide por oráculo, não por palpite [C] (#5263) 🚀
- fix: sentinela do MCP mede há quanto tempo o servidor deve, não a distância entre commits [C] (#5266) 🚀
- fix: enforcement afirmado em presente — registry aponta pro dono, sinal de hook vira por-ramo [C] (#5274) 🚀
- feat: o miolo do ciclo passa a EMITIR sinal — plan-drift invocado, feature-lint mordendo, agregador declarado morto [C] (#5275) 🚀
- fix: shipped-log-gate morde — isenção `parcial` esvaziava o conjunto verificado (#5276) 🚀
- feat: eixo temporal da âncora deixa de ser cego em 67,7% — base derivada do git [C] (#5279) 🚀
- feat: fluxo-morde — exercício de fogo do ciclo (acusa → transmite → bloqueia) [C] (#5277) 🚀
- feat: estado de espera por decisão humana, distinto de blocked (ADR 0368 §3) [C] (#5283) 🚀
- feat: casos:report lista os UCs presos por módulo (fila acionável) (#5285) · `DS` 🚀
- fix: colheita do manifesto — lanes derivadas + run com artifact (destrava 45 UCs) (#5286) 🚀
- feat: uc-sem-lane — UC alcançável que lane nenhuma executa (81 medidos) [C] (#5289) 🚀
- fix: observabilidade das máquinas — amplia o radar de órfão + liga o dead man's switch (#5294) 🚀
- fix: liga o dead man's switch dos hooks + fecha a delegação órfã do promote_by (#5296) 🚀
- feat: inventário de máquinas entra no acervo — aparece em /documentacao (#5299) 🚀
- fix: brl-scan não confunde SUBTRAÇÃO PURA com instrumento cego (#5301) 🚀
- feat: reativa entrada de sidebar + strip de sub-navegacao [C] (#5308) · `DS` 🚀
- feat: promove Compras, Estoque e Ponto (Pest MySQL) a required — ADR 0369 (#5313) 🚀
- feat: torna observáveis os 11 hooks BLOQUEADORES mudos (#5314) 🚀
- feat: promove module-surface e catalog-graph a required — ADR 0370 (#5318) 🚀
- feat: funde a Governanca MCP no painel da Governanca [C] (#5312) 🚀
- feat: torna observáveis os 15 hooks CONDICIONAIS mudos (#5323) 🚀
- feat: recebe Custos de IA e Qualidade IA do Jana [C] (#5309) 🚀
- fix: SCOPE.md com chave YAML duplicada quebrava /governance/drift (#5328) 🚀
- feat: automatiza fluxo SDD com smart token (#5329) 🚀
- feat: GT-G5 aceita gerador nao-Anthropic — vendor cruzado destrava sem afrouxar o tier [C] (#5330) 🚀
- feat: lint estático que impede deadlock de required-readiness (#5332) 🚀
- fix: required-always-run lia so classic_protection — 1 context de rulesets ficava fora da guarda [C] (#5341) 🚀
- feat: eixo INVOCADOR derivado no inventário de máquinas (Trilha D · D0) (#5342) 🚀
- feat: liga o medidor permission-drift no CI (advisory) (#5347) 🚀
- fix: permission-drift lia COMENTÁRIO como uso — 43 órfãs viram 38 (#5351) 🚀
- feat: ativação documental atômica dos módulos — rebase do #5069 sobre o main (#5327) 🚀
- feat: US-GOV-060 — 5 testes dropam tabela CORE sem skip [C] (#5411) 🚀
- fix: documentation-loop lia caminho com acento como "sem dono" [M+C] (#5417) 🚀
- feat: censo Blade→React derivado — o contrato da ADR 0277 ganha máquina [C] (#5424) 🚀
- feat: sentinela cobra a rota Blade→React — o elo que faltava (peça 2/3) [C] (#5425) 🚀
- feat: fact-anchor ancora PATH e COMANDO dos docs de instrução (Fase 0 medida) (#5255) 🚀
- feat: catraca só-desce da migração Blade→React (peça 3/3) [C] (#5431) 🚀
- fix: censo contava rota 2× no Windows — baseline inflado 45% cegava a catraca [C] (#5438) 🚀
- fix: snapshot SDD estava agendado 2x — o dono do cron e o CT 100 [C] (#5444) 🚀
- fix: migrations do modulo nunca entraram no migrate do deploy [C] (#5443) 🚀
- feat: declara edit_purchase_price — a metade "editar" do par que o upstream esqueceu [C] (#5451) 🚀
- feat: sentinela Blade ganha cron semanal — e não nasce mudo sem node [C] (#5450) 🚀
- feat: separa leitura de mutação no gate de estoque — `report.stock_details` deixa de autorizar escrita [C] (#5455) 🚀
- feat: fecha o IT8 pagando a dívida + lint que barra YAML de workflow quebrado [C] (#5457) 🚀
- fix: adversário achou minha fixture cega e um overclaim de enforcement [C] (#5481) 🚀
- fix: restaura o --migracao deletado por rebase, agora lendo o censo [C] (#5499) 🚀
- fix: o Blade para de se esconder no SUPERFICIE.md [C] (#5502) 🚀
- feat: criar-tela PROCURA o protótipo antes de escrever `n/a` [C] (#5512) 🚀
- feat: eixo 2 do test-lane-coverage + B8 do Guia (quem altera, camadas, sobrevivência) [C] (#5522) 🚀
- feat: deadlink-gate passa a varrer charters de tela (FP medido = 0) [C] (#5531) 🚀
- fix: validate.mjs saía VERDE sem ter medido nada — cego ≠ limpo [C] (#5538) 🚀
- fix: o campo que diz onde mora o desenho entra no schema [C] (#5537) 🚀
- fix: contains[] sem lastro 6 → 0 — 5 declarações falsas + 1 ponto cego do gate [C] (#5543) 🚀
- feat: screen-grades-ratchet a required — ADR 0373 (emenda à 0314) [W] (#5556) 🚀
- fix: validate.mjs — 5 buracos que sobreviveram ao conserto do #5538 [C] (#5558) 🚀
- fix: required-always-run passa a ver `if:` de JOB — 3º vetor [C] (#5570) 🚀
- fix: memory-schema-gate — o diff podia falhar e virar "0 arquivos" em silêncio [C] (#5569) 🚀
- fix: módulo REMOVIDO não é "fronteira" no diagnóstico do grafo [C] (#5582) 🚀
- fix: SUPERFICIE aponta pro dir REAL de cada arquivo que conta [C] (#5501) 🚀
- fix: liga as 5 máquinas que existiam e ninguém invocava [C] (#5590) 🚀
- fix: o snapshot do metabolismo para de ser descartado nas noites sem batch [C] (#5589) 🚀
- fix: Check A reconhece `promoted_to` — 2 ADRs acusadas há 21 dias eram falso-positivo [C] (#5599) 🚀
- feat: lapide-recheck passa a medir o CUSTO do §5 — o degrau F5 da grade [C] (#5601) 🚀
- feat: promove sells-pest a required — 14 dias de FP zero [W+C] (#5593) 🚀
- feat: publica a linhagem ADR→ADR no grafo do catálogo (0 → 82 arestas) [C] (#5614) 🚀
- feat: hook-replay escala 1→2 contratos — mwart entra com oráculo independente [C] (#5612) 🚀
- fix: mwart reconhece RUNBOOK-<modulo>-<tela>.md — 3 telas bloqueadas tendo runbook [C] (#5617) 🚀
- fix: 5 referências de ADR stale/tombada nos SCOPE.md ganham lastro [C] (#5629) 🚀
- fix: isenção de tombstone falhava com aspas+comentário — alarme falso em gate DURO [C] (#5632) 🚀
- fix: grade de réguas grava a evidência INTEIRA, o incremento e o caveat de denominador [C] (#5619) 🚀
- feat: §5 vira DERIVADO — limite no contexto, arqueologia na fonte (ADR 0376) [C] (#5635) 🚀
- fix: regenera _HOOKS-INDEX — o drift era meu, não herdado (#5653) 🚀
- feat: catalog-graph mede a fronteira REAL (import), não só a declarada [C] (#5657) 🚀
- fix: re-aplica a identidade por FQCN — o fix se perdeu no squash [C] (#5674) 🚀
- fix: o glob do Inertia é escolha nossa, e o gate que o protegia era mudo [C] (#5679) 🚀
- fix: teto de politica do GT-G5 — "maximo disponivel" e o que o projeto USA [C] (#5685) 🚀
- feat: catraca do 3o eixo de fronteira — DB::table cru em tabela alheia [C] (#5702) 🚀
- feat: eixo tabela enxerga ALTER cross-module + estreia o allowlist_razoes [C] (#5716) 🚀
- feat: catalog-graph para de esconder o par DECLARADO [C] (#5720) 🚀
- fix: PAGES_NS 1:N + 2ª raiz — os 2 consumidores que ficaram para trás [C] (#5728) 🚀
- fix: o batimento para de gravar a DATA DA RUN como frescor (clone raso) [C] (#5727) 🚀
- fix: +8 cegos da 2ª raiz — a varredura que [W] mandou fechar [C] (#5730) 🚀
- fix: um dono para o guard de clone raso — 13 derivadores, 6 detectores viram 1 [C] (#5741) 🚀
- feat: o cron-watchdog ganha a saída que ele anunciava e não tinha [C] (#5744) 🚀
- fix: o cron-watchdog acusou 2 mortos lendo um retrato de 4 semanas atrás [C] (#5749) 🚀
- fix: o espelho não renderizava e o --sla não sabia disso [C] (#5751) 🚀
- feat: a FRONTEIRA liga — namespace multi-dono exige decisão declarada [C] (#5748) 🚀
- fix: o --compare sem --check terminava VERDE com STALE no corpo [C] (#5759) 🚀
- fix: "sem stale" entre 2 de 121 medidos não é espelho em dia [C] (#5760) 🚀
- fix: a migração levou 73 telas e 4 máquinas de design ficaram cegas (#5768) 🚀
- feat: a poda do espelho Cowork agora tem catraca — --check-refs [C] (#5769) 🚀
- feat: criar-tela deriva o import do component-registry (Code Connect) [C] (#5777) 🚀
- feat: liga a COLETA do bite-log — 0 mordidas era falta de coletor [C] (#5783) 🚀
- fix: ds-tokens-build-sync era mudo — re-levanta o exit, ganha selftest e entra no bite-log [C] (#5787) 🚀
- fix: desinertiza o sub-check de âncora do map.json e publica a cobertura 3/15 [C] (#5789) 🚀
- fix: bite-log lia só o stdout — 3 dos 6 gates de design escrevem o drift no stderr [C] (#5793) 🚀
- feat: doc-auto-relink --orfaos — fecha o elo detectar→consertar (−265 links mortos no piloto) [C] (#5818) 🚀
- fix: ciclo da documentação para de mentir em clone raso + fica navegável (#5826) 🚀
- fix: inventário contava required de UMA fonte só (44 → 45) (#5838) 🚀
- fix: o dead man's switch dos hooks estava cego em 3 frentes (#5846) 🚀
- fix: S2 acusava prosa (5/5 FP) + corpus LC-13 + armar --check-assertions (#5824) 🚀
- fix: floor noturno publica o CONJUNTO, não só a contagem [C] (#5856) 🚀
- feat: eixo risco da família `scripts` — 3 critérios testados, 2 rejeitados por FP medido (#5858) 🚀
- feat: flip do espelho a REQUIRED + handoff da sessão [C] (#5860) 🚀
- fix: o dead-man's-switch dos hooks lia 28% do corpus — 845 dos 1173 .jsonl eram de subagente [C] (#5885) 🚀
- fix: brl-scan sobrevive ao EAGAIN no stdin em vez de morrer sem medir (#6035) 🚀
- fix: `.md` DESCE — mensagem do --live-only afirmava o oposto do código [C] (#6118) 🚀
- feat: o ledger route-hits passa a ser cobrado pela janela que ele mesmo declara (#6156) 🚀
- fix: auto-merge do manifesto por-UC olhava vermelho ABSOLUTO e travou 9 dias [C] (#6173) 🚀
- feat: o "nunca desceu" do espelho Cowork vira medição registrada e cobrada [C] (#6179) 🚀
- fix: ancora-codigo-sync verde — 16 dias de vermelho crônico na main [C] (#6182) 🚀
- fix: o ledger de lições virou ilegível (1 linha de 360KB) + fecha os 3 pendentes [C] (#6181) 🚀
- fix: tela nova para de nascer afirmando validação e teste que não houve [C] (#6203) 🚀
- feat: catraca de tipos — a checagem TS nunca teve gate e estava vermelha com 298 [C] (#6211) 🚀
- fix: o assert congelava a cobertura e escondia .tsx que nao compila [C] (#6219) 🚀
- feat: workflow de migração visual em ondas [W] (#6220) 🚀
- fix: a folga do shipped-log-cron era ZERO — seg/qua/sex [C] (#6242) 🚀
- feat: o gerador de tela passa a exigir a ROTA — a camada de alcance [C] (#6254) 🚀
- fix: registra o vermelho ESPERADO do shipped-log-gate — com prazo [C] (#6255) 🚀
- feat: o gerador de tela passa a carimbar o CONTRATO — o 5º artefato [C] (#6258) 🚀
- feat: o ciclo-de-tela passa a cobrar ALCANCE — a camada que ninguém mede [CC] (#6257) 🚀
- fix: a copy do contrato de tela deixa de casar por SUBSTRING [C] (#6267) 🚀
- fix: a mensagem do gate de lápides mandava pro arquivo errado [C] (#6292) 🚀
- fix: o G-6 acusava quem revalidou — o squash reescreve a data que ele lê [C] (#6296) 🚀
- feat: a trava de sinal vale pro agente, nunca pro [W] — e o RUNBOOK que ela bloqueava [W] (#6320) 🚀
- fix: o auto-feed era cego a 49% dos proprios recibos — e o SLA do live-only estava verde com 4 prototipos fora do espelho [C] (#6352) 🚀
- feat: o --sla do espelho passa a ver o eixo que NUNCA desceu — e a desqualificar a leitura do outro [C] (#6377) 🚀
- fix: o detector de live-only conhecia 1 dos 3 desfechos do exportador — 72% do que ele acusava era ruído próprio [C] (#6389) 🚀
- feat: o smoke pós-merge passa a cobrar a COMPARAÇÃO com a âncora, não só o screenshot [C] (#6397) 🚀
- fix: o registry dizia advisory sobre um gate que É required [C] (#6404) 🚀
- fix: fechar auditoria pós-merge do Design Sync [C] (#6422) 🚀
- fix: as regras ds/* nunca rodaram nas telas de módulo — o glob apontava pra pasta inexistente [C] (#6438) 🚀
- fix: o ciclo-completo era cego ao PT-07 — delega pra fonte única em vez de copiar o regex [C] (#6443) 🚀
- fix: o PT_FILE entrou sem cobertura, e a lib que decide o PT não dispara o gate [C] (#6473) 🚀
- fix: a perna de MÓDULO do retorno §10.2 nunca disparou — `resources` minúsculo contra uma árvore que só tem `Resources` [C] (#6478) 🚀
- feat: github.md do Cowork aceito e tratado no protocolo (ADR 0387) + emenda 0315 [W] (#6492) 🚀
- feat: T1 — frescor dos .md pousados em design-docs (github.md) entra no freshness [C] (#6494) 🚀
- fix: live-only aprende o 3º destino (mirror-snapshot) — 10 FPs do _ds mortos [C] (#6497) 🚀
- feat: T2 — órfão na adição ao espelho vira regra DELTA no dono (--check-orfaos) [C] (#6502) 🚀
- fix: gramática de US id aceita underscore inicial — destrava as 44 US do _DesignSystem [C] (#6503) 🚀
- fix: encerra o silencio vencido do shipped-log-gate (origem consertada, 7 runs verdes) [C] (#6523) 🚀
- fix: o canary abria issue de REGRESSAO quando nao conseguiu MEDIR [C] (#6540) 🚀
- fix: 6 SCOPEs declaravam prefixo de URL que rota nenhuma serve [C] (#6551) 🚀
- feat: ADR 0388 — réplica primeiro; conformidade do DS vira lista de inconsistências pós-aplicação [C] (#6547) 🚀
- fix: completa url_prefixes em 17 SCOPEs — 29 superfícies de URL não declaradas [C] (#6552) 🚀
- feat: reporter de inconsistências cobre os avisos ESLint ds/* [C] (#6569) 🚀
- fix: re-ancora 9 ponteiros doc→código — e o gate estava insatisfazível pelo range [C] (#6641) 🚀
- feat: workflow refutador-gt-g5 — caminho executável do §2 do PROTOCOLO-REFUTADOR-BACKFILL [C] (#6907) 🚀
- feat: programa "regime de evolucao" com etapas MEDIDAS no loop-fechar-check [C] (#6948) 🚀
- fix: tira o token fantasma da frase que diz que ele não existe — destrava o anti-ghost pra todo PR que toca memory/requisitos [C] (#6953) 🚀
- feat: fluxo-sistema — DORA + Flow do sistema inteiro, medido e com o nao-medido declarado [C] (#6956) 🚀
- fix: agent-pr-outcomes enxerga o marcador vivo ([C]/[CC]/[X+C]) [C] (#6954) 🚀
- feat: a fila Blade→React chega ao brief sozinha, e o ganho passa a ficar travado [C] (#6960) 🚀
- feat: required-always-run ganha o 4º eixo — `types:` sem `synchronize` [C] (#6985) 🚀
- feat: gate `can:` nas 7 rotas que só tinham auth — ADR 0392 §D-D passo 2 [C] (#7021) 🚀
- fix: regenera SUPERFICIE do AssetManagement — o `main` está com drift num gate required [C] (#7051) 🚀
- feat: reconcile-triplet passa a enxergar `bundle_source` na cadeia de protótipo [C] (#7102) 🚀
- fix: coleta do shipped-log para de confiar em resposta truncada com rc=0 [C] (#7118) 🚀
- feat: fecha 4 itens de front dos GAP-SPEC — busca, limpar filtros e o aviso sem-rastro [C] (#7089) 🚀
- feat: auto-aperto de baseline — trava o ganho que ninguem lembrou de travar [C] (#7173) 🚀
- feat: catraca de cobertura de tela compara com origin/main COMPUTADO, sem baseline [C] (#7168) 🚀
- fix: o gerador do refutador GT-G5 volta a emitir `## TL;DR` na evidência [C] (#7185) 🚀
- fix: resume do refutador GT-G5 lê o recibo por extrator, não por tail -n 40 [C] (#7232) 🚀
- fix: paths residuais da topologia por dono nas máquinas de design — commit órfão do #7225 [C] (#7233) 🚀
- fix: detector PALETA invocava o ds-guard num path morto desde o #7224 [C] (#7240) 🚀
- feat: inventário de máquinas deriva os diretórios de scripts/** [C] (#7247) 🚀
- fix: refutador GT-G5 aborta se o checkout nao for o do PR (#7273) 🚀
- fix: fechar ponto cego do map-check (partes n/a nunca eram medidas) (#7274) 🚀
- fix: religa o handoff-integrity ao path novo da fila (3 sites) (#7285) 🚀
- feat: promove `handoff integrity` a required (ADR 0400, emenda à 0314) (#7286) 🚀
- fix: scorecard preserva o fato medido quando não consegue LER a fonte (#7300) 🚀
- feat: 5º eixo do required-always-run — promoção que renomeia o job órfã os PRs abertos (#7306) 🚀
- fix: remove o 3º site de module_grades_days e conserta o teste (#7321) 🚀
- feat: distiller_freshness soma a data-git do CÓDIGO à do doc (#7328) 🚀
- fix: as strings do distiller_freshness diziam só "doc" (#7342) 🚀
- feat: charter-blueprint-pointers ganha 2ª raiz — memory/requisitos (#7373) 🚀
- feat: o gate distingue "removido" de "mudou de casa" (#7392) 🚀
- fix: C1 — alcance (35%), dispensa por destino e errata dos numeros (#7402) 🚀
- fix: `--json` crashava sem `--todos` + re-medição do limiar com o extrator corrigido [C] (#7409) 🚀
- feat: o C1 troca a fração pelo predicado `>=1`, com piso de 200B dentro do tree [C] (#7413) 🚀
- fix: sem índice de `origin/main` o C1 dizia "medi e não achei" — era NÃO MEDI [C] (#7424) 🚀
- fix: `medido: false` nao dizia QUAL porta fechou — as duas se consertam diferente [C] (#7429) 🚀
- fix: o espelho tem DOIS universos — liveOnly pergunta continência, não frescor [C] (#7437) 🚀
- feat: ADR 0407 — a regra BRL protege valor de CLIENTE no canon [C] (#7504) 🚀
- fix: as 2 máquinas param de chamar divergência de "autorizada" [C] (#7559) 🚀
- fix: o auto-canário do cron confirma a leitura em vez de decidir com UMA amostra (#7629) 🚀
- fix: pageheader-guard required era cego a 2a raiz de telas [C] (#7718) · `DS` 🚀
- feat: revisar fluxos e máquinas sem baseline (#7720) 🚀
- fix: fechar lacunas dos fluxos (#7725) 🚀
- feat: dependency-direction pela ADR 0409 — tocar acorda a divida [C] (#7726) 🚀
- refactor: pageheader-guard pela ADR 0409 — a lista ADIA, nao perdoa [C] (#7722) · `DS` 🚀
- refactor: dependency-direction do toque vira report-only [W+C] (#7731) 🚀
- fix: hook-bites não acusa hook morto com corpus sem história (#7729) 🚀
- fix: aviso do sdd-scorecard aponta o dono, não "rode e commite" (#7730) 🚀
- fix: inventário enxerga leitor PHP de baseline (2 falsos "estado morto") (#7733) 🚀
- fix: hook do inventário compara o conteúdo inteiro, não só a cobertura (#7734) 🚀
- feat: summary do governance-script-tests lista quais steps falharam (#7735) 🚀
- fix: RX_ARQUIVO casa .json antes de .js no inventário de máquinas [C] (#7748) 🚀
- fix: gate "mexeu depois de verificar" compara datas por instante, não por string [C] (#7877) 🚀
- fix: doc-id-index ganha dono do frescor — regen diário no system-map [CL] (#8085) 🚀
- refactor: os 3 parsers de tabela restantes passam a usar celulas() [CL] (#8102) 🚀
- fix: as 4 abas desenhadas voltam aos rótulos do protótipo, em PT-BR [CL] (#8203) 🚀
- fix: botão principal sai do inglês — "Gerenciar políticas" [CL] (#8233) 🚀
- feat: dup-detector ganha modo --path [CL] (#8235) 🚀
- fix: links do Painel saem do inglês e perdem o emoji [CL] (#8236) 🚀
- fix: ícone do header do Painel volta a ficar na linha do título [CL] (#8243) 🚀
- fix: KPIs do Painel saem do inglês, com o texto do protótipo [CL] (#8250) 🚀
- fix: o cron-watchdog confirmava com 3 leituras da mesma URL, e as 3 saíam velhas [C] (#8397) 🚀
- fix: catraca de acoplamento não oferece not_contains no eixo tabela (#8466) 🚀
- fix: TarefasController na allowlist da direção de dependência [CL] (#8519) 🚀
- feat: test-lane-coverage --pr — o teste tocado executou no head? (eixo 3) [CL] (#8703) 🚀
- fix: test-lane-coverage --pr lê lanes no head do PR [CL] (#8764) 🚀
- fix: eixo 3 do test-lane-coverage acha o passo do Pest pelo YAML [CL] (#8846) 🚀
- fix: SUPERFICIE.md no PR reprova só módulo tocado; drift herdado vira aviso [CL] (#8876) 🚀
- fix: eixo entrega do cron-watchdog aceita frescor declarado por evento [CL] (#9176) 🚀
- feat: contrato vigente sem a vista Notas + âncoras nas 4 telas — thread 07 (G-NOTAS) [CL] (#9273) 🚀
- feat: gerente da fila em lotes — uma varredura por rodada [CL] (#9345) 🚀
- fix: comentário dentro da matriz não encerra a lista no test-lane-coverage (#9376) 🚀
- fix: inventário de máquinas lê o cabeçalho de script com fim de linha CRLF [F+C] (#9499) 🚀
- fix: baseline de acoplamento por tabela volta a bater com o main (#10288) 🚀
- fix: watchdog de entrega volta a zero artefatos parados (#10290) 🚀
- fix: watchdog de entrega para de acusar o scorecard e re-mede o Blade [C] (#10636) 🚀
- fix: aba do menu só para quem abre a tela + FilterAuditRequest no Audit [CC] (#11202) 🚀
- refactor: Audit, Policies e DriftAlerts no PageHeader canônico [CC] (#11217) · `DS` 🚀
- refactor: Custos e Qualidade IA no PageHeader canônico [CC] (#11228) · `DS` 🚀
- fix: /governance/dashboard exige governance.dashboard.view [W+C] (#11216) 🚀
- fix: McpServedDriftCheckerTest cria storage/app antes de escrever (lane required vermelha) [CC] (#11274) 🚀
- fix: linha do brief diz "não medido (motivo)" quando a sonda Node falha [L2.2] (#11231) 🚀
- fix: toggle de política responde 404 e grava trilha [W+C] (#11232) 🚀
- fix: estado "não medido" no DriftCheckResult + ci_health medindo de verdade [L2.1] (#11213) 🚀
- fix: eval da Jana que não mede (skipped) passa a gerar alerta (#11292) 🚀
- fix: data da próxima revisão em dd/mm/aaaa no Painel [CC] (#11407) 🚀
- fix: Audit marca linha com erro e alinha cor/mono das colunas ao protótipo (#11405) 🚀
- fix: 4 pedidos de cliente da devolução voltam ao backlog e lane Verticais em ordem [W+C] (#11925) 🚀
- fix: ciclo-completo resolve o prefixo de nome dos grupos de rota (#11926) 🚀
- fix: alcance das telas — charters corrigidos e telas sem caminho no menu do módulo [W] (#11929) 🚀
- fix: watchdog de crons sai do índice status=completed atrasado [C] (#12275) 🚀
- feat: aviso no PR quando um caso de uso crítico muda [W+C] (#12271) 🚀
- fix: system-map aceita agente com nome em português; silêncios vencidos saem [C] (#12377) 🚀
- fix: sondas do brief acham o node do nvm no cron do Hostinger (#12665) 🚀
- fix: sonda Revisão ADR do brief com 120 s de teto (#12718) 🚀
- fix: shipped-log-cron não quebra com cycle que ainda não começou [W+C] (#12841) 🚀
- fix: shipped-log-cron enxerga o registro do cycle novo [W+C] (#12844) 🚀
- fix: governance.* é só da plataforma, dono de empresa recebe 403 [W+C] (#13035) 🚀
- feat: o CI monta todo dia o pacote de auditoria para quem audita de fora [W+C] (#13699) 🚀

### jana — 379 (+117 manutenção)
- feat: health-check de charter (advisory) no jana:health-check (#2055) 🚀
- feat: tela Jana Pro paywall (/ia/pro) — F3 do design aprovado (#2069) 🚀
- feat: health-check alerta recall backend down (resiliência Meilisearch) + Pest (#2070) 🚀
- fix: Pro.tsx usa token semântico success (corrige drift ui:lint R1) (#2091) 🚀
- feat: ledger de lições de operação (Reflexion runtime) + graduação no health-check (#2131) 🚀
- feat: Advisor Metade A — clarify reativo (Modo Consultor §10.4) (#2134) 🚀
- feat: Advisor Metade B — próxima-melhor-pergunta proativa (ADR 0245) (#2139) 🚀
- feat: ADR 0245 + liga Metade A (clarify) em homolog (#2137) 🚀
- fix: clarify funcional — schema strict-compliant + modelo acessível (gpt-4o-mini) (#2143) 🚀
- fix: juiz de UI vira de fato Sonnet 4.6 + G-Eval rationale-first (G2+G3 do parecer #2270) (#2284) 🚀
- feat: medição do PR UI Judge — jana_ui_judge_runs + jana:ui-judge-trend (#2287) 🚀
- fix: model_suggestions default gpt-4o → gpt-4o-mini (acesso real OpenAI) (#2329) 🚀
- feat: Onda 1 — PR UI Judge 6/9 dims LLM→determinístico (#2362) 🚀
- fix: KL-C1 - conserta duplo-OFF do peso_real (config nao-null + vocabulario lifecycle alinhado, flag OFF) (#2610) 🚀
- feat: porta jana:recall-eval pra main (KL-C2 órfão de stack) (#2730) 🚀
- fix: /ia/dashboard sem encavalamento (cockpit vazava sobre Metas) (#2774) 🚀
- feat: TasksClaimTool propaga X-Claude-Code-Session pro lease (LEASE-HABITO) (#2789) 🚀
- fix: corrige custo MCP — config certa + unidade por-1k (sumiu fator 1000x) (#2786) 🚀
- feat: triggers de imutabilidade append-only em mcp_task_events (#2790) 🚀
- feat: detecta divergencia descritiva SPEC<->DB no sync (SDD C4) (#2788) 🚀
- feat: updateInner ATÔMICO — DB::transaction + lockForUpdate (Fase 2b, ADR 0278) (#2785) 🚀
- feat: TasksReconciler detect-only (R-A/R-B/R-E) em jana:reconcile — B-R0 Leva 2 (#2799) 🚀
- feat: enforce mcp_tasks FSM transition matrix (proíbe todo→done teleporte) — A1+A8 Leva 2 (#2798) 🚀
- feat: server-side scope gate via AuthorizesMcpMutation trait — A4 Leva 2 (#2801) 🚀
- feat: whats-active injeta liveness — pipeline cego vira 'NÃO SEI' (B-SPOF-WA, Leva 2) (#2803) 🚀
- feat: A5 — aviso SOFT de mutação claim-less (instrumenta sinal pré-A7, Leva 2) (#2804) 🚀
- feat: A3 — split tasks.write em advance vs close (Leva 2, último item) (#2805) 🚀
- feat: sentinela de fluxo de inbound WhatsApp — detecta recebimento parado (nunca mais #2726) (#2813) 🚀
- feat: sensor de valor sells_value_sanity (Frente 1 — caso Guilherme) (#2907) 🚀
- fix: McpAuthMiddleware seta user no auth manager — destrava mutações MCP (PR-7c · ADR 0283/0081) (#2934) 🚀
- fix: remove nome morto 'Copiloto' do peso_real (ADR 0088) (#2967) 🚀
- feat: Onda 3 (webhook) — trava cobertura MCP dos vereditos do ledger (read-only) (#2995) 🚀
- fix: `recusado` consultável no decisions-search + fecha landmine de corrupção (#2998) 🚀
- fix: `recusado` no filtro da busca híbrida Meili (completa #2998) (#3000) 🚀
- fix: mensagem do decisions-search diz 'recusadas' (completa honestidade #2998) (#3008) 🚀
- feat: ModuleTruthEventCollector — núcleo puro do distiller (PR-B) (#3016) 🚀
- feat: DistillerModuloVerdade — motor diário→manual (PR-C1) (#3023) 🚀
- feat: jana:distill-module-truth + cron gated (PR-C2) (#3028) 🚀
- feat: DesignDossieAssembler — dossiê de tela puro (PR-1a) (#3032) 🚀
- feat: DesignIngestPlanner — núcleo puro da ingestão de design-zip (PR-2a) (#3034) 🚀
- feat: comando design:dossie (PR-1b) (#3033) 🚀
- feat: design:ingest-zip + cowork-map (PR-2b) (#3037) 🚀
- feat: design:mine-raw — chats raw → candidatos 🔍 (PR-3, opcional) (#3036) 🚀
- fix: estação de design — diff por conteúdo (sem git) + resolver de paths robusto (#3039) 🚀
- feat: estação ingere handoff completo — diff sobre roteados + extras inteligentes (#3041) 🚀
- feat: bi-temporal event-time na memória — slice 1 (ADR 0295, T4) (#3073) 🚀
- feat: mcp_audit_log tamper-evident por hash-chain SHA-256 (ADR 0294, T5) (#3069) 🚀
- feat: bi-temporal time-travel — slice 2 (memoria-historica + buscarHistorico, ADR 0295 T4) (#3078) 🚀
- feat: bi-temporal slice 3 — deteccao de supersede event-time atras de flag OFF (ADR 0295, T4) (#3081) 🚀
- fix: tasks-create não reusa task_id de row órfã no DB (incidente US-RB-052) (#3106) 🚀
- fix: parent_plan dos 22 US plano-perdido em meta-line > (custom_fields) (#3111) 🚀
- fix: procedure_drift falso positivo — normalize ignora backticks do SHOW CREATE (#3113) 🚀
- fix: regex de SPEC casa #### (4 hashes) — corrige 70 falsos-positivos do mcp:tasks:orphans (#3112) 🚀
- fix: agenda ProfileDistiller — job que faltava (COPI-26) (#3115) 🚀
- fix: ProfileDistiller não zera created_at em regen (COPI-26) (#3118) 🚀
- fix: spec_id_drift robustez — check tolera emoji `?` + parser captura sub-letra (#3116) 🚀
- fix: flag `u` no parser de US — raiz dos "? " no cache mcp_tasks (#3124) 🚀
- feat: write-canary no health-check — pega GRANT de escrita revogado (#3125) 🚀
- feat: db_storage_quota check + causa-raiz real (incidente 2026-06-21) (#3126) 🚀
- feat: jana:memory-history-prune — teto preventivo pra history bloat (Fase 2 · 1/2) (#3130) 🚀
- feat: recall-eval mock gate em CI + schedule real pronto-pra-ligar (P12) (#3138) 🚀
- feat: G18 — cycles-create propõe corte do backlog por prioridade (#3209) 🚀
- feat: comando mcp:tasks:unassigned — sentinela US sem cycle/owner (US-INFRA-043) (#3302) 🚀
- fix: poda de history vira teto duro por doc (não reinfla em burst) (#3374) 🚀
- feat: scaffold memory_ct100 (no-op) + aceita proposta estrutural CT 100 (#3375) 🚀
- fix: history metadata-only — para de guardar content_md (Opção c) (#3376) 🚀
- feat: decisions-search resume a decisão no snippet (não chunk posicional) (#3383) 🚀
- feat: decisions-search volta ao FULLTEXT — hybrid de docs desligado (ADR 0312) (#3385) 🚀
- refactor: cor de status crua → token + rounded-2xl → rounded-lg (13 → 0) (#3392) 🚀
- feat: liga peso_real.retrieval_enabled (P12-5b · Tier 0) [CC] (#3498) 🚀
- feat: RAGAS eval real — mata a tautologia answer=ground_truth (#3516) 🚀
- feat: fecha loop IA-OS #2 — RAGAS real agendado no CT 100 + gate PR honesto + ADR 0318 (#3521) 🚀
- fix: distiller musl-safe — GLOB_BRACE indefinida em Alpine derrubava jana:distill-module-truth (P11 E3) (#3532) 🚀
- feat: listener global Langfuse nos events laravel/ai — religa observabilidade LLM [CC] (#3607) 🚀
- feat: loop IA-OS #3 fechado — recall-eval real live→staging + registry do loop [CC] (#3621) 🚀
- fix: buscarHybrid via API REST do Meilisearch — recall 7.4%→70.4% no chat [CC] (#3791) 🚀
- fix: indexar BRIEFING.md no índice — sync gap do estado consolidado [CC] (#3815) 🚀
- feat: sync-memory robusto — lock + retry deadlock + --only=<type> [CC] (#3821) 🚀
- feat: sentinela mcp_index_sync_gap — doc canônico ausente do índice [CC] (#3823) 🚀
- feat: canary recall@k com piso --min-recall=0.80 no jana:recall-eval [CC] (#3825) 🚀
- feat: sentinela sync gap — critério STALE por heartbeat indexed_at [CC] (#3824) 🚀
- feat: reabre hybrid docs com instruction-prefix qwen3 — ADR 0322 (recall@5 0.556→0.852) [CC] (#3829) 🚀
- perf: D-14 partial reload — only: + closures Qualidade/Roadmap/Chat [CC] (#3897) 🚀
- feat: US-COPI-132 — business_id como TAG no trace Langfuse (Tier 0) (#4145) 🚀
- feat: US-COPI-111 B2 — drag-drop reschedule do prazo no Roadmap Gantt (#4159) 🚀
- feat: instrumenta 4 call-sites LLM Http:: no Langfuse — checkbox falso da US-COPI-108 corrigido [CC] (#4208) 🚀
- fix: time-decay passa a REORDENAR o recall (US-COPI-110) + reconciliação SPEC 110/087 [CC] (#4207) 🚀
- feat: forward-close de card por âncora verificada no sync (ADR 0337, emenda 0144) (#4262) 🚀
- fix: distiller emite status/updated_at no frontmatter do BRIEFING (#4268) 🚀
- refactor: seção da Governança MCP por rota na barra canônica PageHeaderTabs (Onda 3) [CC] (#4288) · `DS` 🚀
- feat: 5 US da grade 2026-07-17 — as que movem o cliente, não a régua (#4402) 🚀
- feat: piso de context_recall — o recall era medido e jogado fora (US-COPI-136) (#4412) 🚀
- fix: OtelGenAiEmissionTest asseria biz=4 (cliente) — chip C5 [CC] (#4427) 🚀
- fix: errata US-COPI-140 + invocador dos evals (caminho A) — corrige canon pós-#4412 (#4426) 🚀
- feat: US-COPI-140 — a Jana passa a poder LER via tool no chat (flag OFF) (#4421) 🚀
- feat: heartbeat langfuse_trace_uptime_24h — US-COPI-138 [CC] (#4425) 🚀
- feat: fecha residual do heartbeat — desligado-prod advisory (empilhado no #4425) [CC] (#4444) 🚀
- fix: drift-sentinel e tautologico — honesto + guard, nao regravar (US-COPI-143) (#4457) 🚀
- feat: distiller para de restatear número derivado — fecha a lei #4411 na raiz do bug "85%" [CC] (#4466) 🚀
- feat: US-COPI-143 — modelo forte no chat via JANA_CHAT_MODEL (cirúrgico) (#4459) 🚀
- feat: eval online RAGAS em 5% do trafego real — atras de flag OFF (US-COPI-137) (#4460) 🚀
- fix: ScopeByBusinessViaParent não filtrava — vazamento cross-tenant Tier 0 (ADR 0093) [CC] (#4474) 🚀
- fix: PeriodosController gate de tenant — fecha IDOR cross-tenant (follow-up #4474) (#4512) 🚀
- feat: liga eval online com juiz LOCAL Ollama + corrige wiring copiloto.* (US-COPI-137) (#4536) 🚀
- feat: migra /ia/dashboard pro padrão PT-04 — JanaCockpit shared+tokens (US-COPI-146) (#4588) 🚀
- feat: indexa conhecimento gerado no corpus — SUPERFICIE (type=surface) + conserta briefing type='' [CC] (#4661) 🚀
- feat: liga `can:jana.access` no grupo /ia — a permissão que existia e não valia nada (#4859) 🚀
- fix: report do ragas-real-eval parava de esconder metade das falhas (#4860) 🚀
- feat: health-check detecta token MCP ativo sem o gate jana.mcp.use [C] (#4969) 🚀
- fix: retrieval da KB distingue DEGRADACAO de AUSENCIA (#4979) 🚀
- fix: tokens do chat gravam no turno correto (deslocamento de 1 turno) [C] (#4980) 🚀
- fix: mcp_handoff_drafts era tabela fantasma — custo nunca persistia [CC] (#4978) 🚀
- feat: fecha raiz observável do chat SSE (#4985) 🚀
- fix: decisions-search e memoria-search tambem distinguem DEGRADACAO de AUSENCIA (#4990) 🚀
- feat: ativa avaliação online local no CT 100 (#5005) 🚀
- fix: golden set apontava pra ADR DELETADA — destrava o CI de todo PR [C] (#5034) 🚀
- fix: gold-set ensinava que MemCofre era cofre de senhas [C] (#5054) 🚀
- fix: scopes MCP viram checkbox da tela de roles — o save parava de existir [C] (#5060) 🚀
- refactor: endpoints /api/mcp voltam pro módulo dono das rotas (E2b · TeamMcp) (#5083) 🚀
- refactor: SkillsService + skill:scaffold saem do ADS pra Jana [C] (#5129) 🚀
- feat: B3 — trio de tela entra no RAG in-place, sem sair do lugar [C] (#5167) 🚀
- fix: redactor apagava run id do GitHub achando que era CPF [C] (#5169) 🚀
- fix: redactor do INDEXADOR ainda apagava run id — #5169 não alcançava o sync [C] (#5193) 🚀
- fix: CNPJ cru exige DV nos DOIS redactors — LID do WhatsApp não é CNPJ [C] (#5211) 🚀
- fix: conserta fixture podre de IndexarMemoryGitParaDbTest + caso Tier 0 multi-tenant (#5219) 🚀
- refactor: mata o stub /ia/regras — domínio ADS/MCP fora da fronteira da Jana [C] (#5270) 🚀
- feat: trio de feature entra no acervo da /documentacao [C] (#5284) 🚀
- feat: funil de admissão alcança pending_approval e recusa exige motivo [C] (#5288) 🚀
- fix: 2 ghosts que os comentarios diziam removidos seguiam no menu (#5333) 🚀
- fix: tira os ghosts 'governanca' e 'kb' do menu ([W]) (#5334) 🚀
- refactor: remove Painel — hub mock sem uso, capacidade já vive no Dashboard [CL] (#5357) 🚀
- fix: caso 010 afirmava o oposto do código — vermelho na nightly há 15 runs [CL] (#5363) 🚀
- feat: abas viram Painel | Conversa | Memória — onda 2 da fusão [CC] (#5380) 🚀
- refactor: Painel vira a raiz /ia e Conversa vai pra /ia/conversa — onda 3 [CC] (#5385) 🚀
- refactor: remove o Cockpit e fecha a US-COPI-123 p0 — onda 4 [CC] (#5390) 🚀
- fix: farol vai pro servidor — o charter proibia o cálculo no frontend [CC] (#5394) 🚀
- fix: telas dizem "Jana", não "Copiloto" — fidelidade ao protótipo [CC] (#5401) 🚀
- feat: histórico da conversa vira operável — filtro que filtra, J/K, ⌘⇧H e overlay [CC] (#5405) 🚀
- feat: drill-down "de onde vem esse número" nas análises do Painel [CC] (#5416) 🚀
- feat: motivo obrigatório na edição da memória — o charter mandava e o código não fazia [C] (#5404) 🚀
- refactor: fatia A da fusão — barra única no PageHeader canon [CC] (#5429) · `DS` 🚀
- fix: botao primary "Conversar" renderizava sem estilo [C] (#5439) 🚀
- fix: Memória perde o 2º h1 e o "Copiloto" residual do título [CC] (#5447) 🚀
- feat: onda 5 — verdade nos botões (reapurar despacha, config para de fingir) [C] (#5496) 🚀
- fix: o brief para de prometer cadência que não existe [C] (#5505) 🚀
- fix: tool MCP parava de mandar rodar comando artisan inexistente [C] (#5539) 🚀
- fix: a âncora de design do Painel era o cockpit do Martinho [C] (#5535) 🚀
- fix: errata da errata — 8 defeitos que a revisão adversarial achou no canon de hoje [C] (#5555) 🚀
- feat: contrato visual do Painel — 5 seções pinadas + âncoras no tsx [C] (#5551) 🚀
- fix: cron para de fabricar cycle fantasma (--no-auto-create-next) [C] (#5627) 🚀
- fix: leitura indisponível de git_sha não é mudança — mata o loop eterno do mcp:sync-memory [C] (#5663) 🚀
- perf: memoiza o gate jana.mcp.use — 3 queries por request viravam ~1102ms [C] (#5682) 🚀
- perf: throttle no carimbo de uso do token — era 1 UPDATE por requisição [C] (#5687) 🚀
- perf: fast-path memoizado do QuotaEnforcer — a promessa do docblock virou código [C] (#5703) 🚀
- feat: paridade de tema escuro no Painel /ia — tint opaco sobre card [C] (#5719) 🚀
- fix: conserta os 3 defeitos da âncora do /ia — o #5719 sinalizou, este conserta [C] (#5738) 🚀
- fix: restaura chave-oráculo do gabarito redigida pelo filter-repo [C] (#5797) 🚀
- fix: congela o relógio no BriefDiarioAgentTest — falhava 1h por dia [C] (#5823) 🚀
- fix: pill de categoria era claro-sobre-claro no escuro — nas CINCO, não numa (#5865) 🚀
- fix: o Painel pintava R$ 0 como se fosse resultado enquanto a prop deferida não chegava [C] (#5862) 🚀
- feat: os 8 anti-hooks do Chat viram Pest GUARD — e os 2 últimos acusam [C] (#5874) 🚀
- feat: o botão "Configurar" era promessa — agora abre drawer, e ele é menor que o protótipo [C] (#5878) · `DS` 🚀
- feat: 4 das 7 divergências do Painel fecham — e 3 do briefing não procediam [C] (#5881) 🚀
- feat: a meta abre na própria tela — e o doc que media isso errava em 7 linhas [C] (#5882) 🚀
- feat: o backend do HITL das ações do Painel — prévia do servidor + aprovação auditada [C] (#5889) 🚀
- feat: o CTA das ações do Painel deixa de ser decorativo — abre o modal HITL [C] (#5895) 🚀
- fix: o casos.md do Chat listava como AUSENTE o que existia há 10 dias — errata + UC-11 [C] (#5898) · `DS` 🚀
- fix: o charter do Chat nunca declarou a âncora — `ancora.mjs` dizia "registre o protótipo" [C] (#5899) 🚀
- fix: o header da conversa e o pill ativo estavam sem estilo — 2 tokens que o port largou [C] (#5897) 🚀
- feat: o card da conversa não mostrava preview porque o PAYLOAD não tinha o dado [C] (#5901) 🚀
- fix: o teste de preview media o gate, não o payload — lane Jana · Pest vermelha no main (#5912) 🚀
- fix: onda 2 — empresa e biz= voltam ao header do Chat e da Memória [C] (#5919) 🚀
- fix: onda 5 — origem do número, escopo e a projeção que ninguém lia [C] (#5923) 🚀
- fix: onda 4 — Configurar no header da Conversa e da Memória [C] (#5922) 🚀
- fix: onda 1 — Pro entra no PageHeader canon, e o slot que faltava pra isso [C] (#5918) · `DS` 🚀
- fix: o header da área ganha o avatar da âncora, no lugar do dot de 8px [C] (#5940) 🚀
- feat: churn ouro no Painel — a 5a analise, com recorte RELATIVO [C] (#6088) 🚀
- fix: o rotulo do KPI passa a declarar a janela que o dado TEM [C] (#6094) 🚀
- feat: o card do vencido passa a dizer o PESO, nao so a contagem [C] (#6100) 🚀
- fix: breadcrumb que nunca renderizou, e o separador que só o Chat usava [C] (#5907) 🚀
- fix: a âncora do Pro apontava pra fonte que sumiu — e o gate de âncora×DS medido antes de instalar [C] (#6266) 🚀
- fix: a aba "Jana Pro" sai da SubNav — virou redundante, e a âncora não a tem [C] (#6271) 🚀
- feat: a projeção volta ao RODAPÉ do card de meta — e o casos.md para de mentir [C] (#6269) · `DS` 🚀
- fix: distiller_freshness vira ADVISORY — o alarme DURO cobrava um remédio que prod não pode executar [C] (#6295) 🚀
- fix: a chave de assinatura vira `jana_module` — [W]: "copiloto_module é erro" [C] (#6301) 🚀
- fix: os 4 anti-hooks Tier 0 do Chat nunca rodaram — faltava o TestCase [C] (#6310) 🚀
- fix: os 2 anti-hooks de AÇÃO do Chat — um era defeito real, o outro era a sonda [C] (#6319) 🚀
- fix: as 4 telas voltam ao Design System — 26 widgets reinventados [C] (#6298) 🚀
- fix: "Copiloto" sai da copy visível — as 134 chaves ficam byte-idênticas [C] (#6344) 🚀
- fix: o Painel tem 5 botões mudos e 5 docblocks que mentiam [C] (#6346) 🚀
- feat: o selo `plano Pro` ganha FONTE — `jana_pro_module` no pacote, sem billing [C] (#6390) 🚀
- fix: o selo dizia "plano Pro" pra TODO superadmin — método certo, pergunta errada [C] (#6394) 🚀
- feat: o selo de plano entra no CONTRATO do Painel — com bite-test que prova a mordida [C] (#6402) 🚀
- fix: /ia/superadmin/metas entregava as metas de TODOS os tenants pro dono de qualquer negócio [C] (#6421) 🚀
- refactor: a pasta `components/` (sem underscore) some — 2 componentes vão pro canon `_components/` [C] (#6424) 🚀
- fix: dois itens de copy do Painel vêm da âncora; o terceiro não era divergência [C] (#6474) 🚀
- feat: o Painel fica com os 3 KPIs da âncora — e 3 afirmações de canon caducaram no caminho [C] (#6479) 🚀
- fix: gold-set citava 3 caminhos que não existem na árvore [C] (#6525) 🚀
- feat: alarme nomeado pra provedor LLM sem crédito — o check que faltava [C] (#6594) 🚀
- fix: CT 100 fora do ar para de virar 288 ERRORs/dia no mcp:sync-memory [C] (#6593) 🚀
- fix: a permissão do charter da Memória era fantasma — trava declarada, não prometida [C] (#6604) 🚀
- fix: a curadoria do brief vira CÓDIGO — o conserto anterior vivia só no prompt [C] (#6603) 🚀
- feat: aba Alertas — 3ª aba da paridade com o protótipo, lista dos desvios do servidor [C] (#6607) 🚀
- feat: ct100_reachability — 1 veredito "CT 100 fora desde X" no lugar de N sintomas [C] (#6611) 🚀
- fix: registra 4 comandos artisan que não existiam e remove 1 duplicado [C] (#6601) 🚀
- feat: aba Ações — a fila HITL de /ia/acoes, 4ª aba da paridade com o protótipo [C] (#6608) 🚀
- fix: Plataforma — filhas da Meta fora do escopo, errata da porta user_type e o teste órfão do #6421 na lane (delta sobre #6609) [C] (#6627) 🚀
- feat: Onda 1 da paridade — abas em FAIXA PRÓPRIA abaixo do header, como o protótipo [C] (#6655) 🚀
- feat: a linha do fato da Memória toma a forma da âncora — e o AlertDialog do charter era o perdedor [C] (#6660) 🚀
- feat: Onda 3b — cabeçalho da thread, `/` no composer e os 3 chips da âncora [C] (#6661) 🚀
- feat: Onda 3a — histórico vira card e a conversa ganha resumo, hora e rodapé [C] (#6664) 🚀
- feat: Onda 2 da paridade — os KPIs viram RÉPLICA do `.jc-kpi` da âncora [C] (#6662) 🚀
- fix: reconcilia a âncora morta da US-COPI-060 — required `anchor-lint` vermelho desde 03/09 [C] (#6818) 🚀
- feat: o report do ragas real grava a CONFIG e o sinal de triplo zero [C] (#6796) 🚀
- feat: janela centrada no match no renderFontes — context_recall 0,2954 → 0,5565 [C] (#6801) 🚀
- fix: guarda de coleta vazia no prune do indexador de memory [C] (#6845) 🚀
- fix: guarda de coleta vazia no cancelamento em massa do TaskRegistry (#6859) 🚀
- feat: card de meta lê "<valor> de <alvo>" e "<pct>% do alvo" (onda 2.1 da paridade) [C] (#6944) 🚀
- feat: CRUD da meta passa a viver no drawer do Painel — o link pra Blade morre [C] (#6958) · `DS` 🚀
- feat: comando artisan revoga scope `admin_only` concedido antes do filtro [C] (#6967) 🚀
- feat: `--todos` varre todos os businesses e só reporta (ficou fora do merge do #6967) [C] (#6969) 🚀
- feat: drawer da meta absorve `metas/show` e `fontes/show` [C] (#6968) · `DS` 🚀
- fix: whatsapp_inbound_flow para de re-alarmar canal ja caido [C] (#7068) 🚀
- feat: sentinela de comando agendado fantasma e duplicado [C] (#7076) 🚀
- feat: US-COPI-149 — `tasks-create` afirma sucesso e o dado morre no deploy (#7372) 🚀
- feat: decide o caminho da US-COPI-149 — (3) na forma forte (#7386) 🚀
- fix: US-COPI-149 — `tasks-create` para de escrever no servidor e de afirmar durabilidade (#7387) 🚀
- fix: o charter media o titulo no eixo errado — era PESO, nao TAMANHO [C] (#7546) 🚀
- fix: a personalização da área lia `users.name` — coluna que não existe [C] (#7556) 🚀
- fix: o Painel não batia com a âncora — sujeito, métrica e cabeçalho de METAS [C] (#7555) 🚀
- fix: colisão de UC-id em main + aba a 13px/500 via `density` [C] (#7558) 🚀
- fix: as janelas comparavam coluna UTC com `now()` local — e a fixture codificava a hora errada [C] (#7575) 🚀
- feat: o tier Pro passa a governar brief, análises e ações do Painel [C] (#7587) 🚀
- feat: business sem histórico vê UM estado de página, não 6 caixas vazias [C] (#7591) 🚀
- fix: a grade de Análises do Painel vai a 3 colunas, com os breakpoints da ÂNCORA [C] (#7638) 🚀
- fix: os gráficos do Painel passam a ser os da âncora — medição + conserto [C] (#7640) 🚀
- fix: h1 do Painel herda o 600 do DS por réplica local — o canon fica em 700 [C] (#7637) 🚀 — ⚠️ REVERTIDO por #7654 (líquido 0)
- fix: o ritmo vertical do Painel vai a 18px — e METAS foge dele, como na âncora [C] (#7653) 🚀
- fix: a grade e o card de META viram réplica da âncora — 4 colunas, card compacto, valor em mono [C] (#7646) 🚀
- feat: comando de backfill das apurações — a série do Painel passa a ter o que desenhar [C] (#7652) 🚀
- revert: desfaz #7637 e #7640 — entraram por auto-merge sem aprovação [C] (#7654) 🚀
- fix: o grid de KPIs quebra no breakpoint da âncora (1100px), não no do shared [C] (#7655) 🚀
- fix: meta criada pelo caminho manual nasce COM alvo — a órfã era estrutural [C] (#7659) 🚀
- fix: os gráficos do Painel passam a ser os da âncora — refeito para revisão [C] (#7678) 🚀
- fix: REFAZ o h1 do Painel a 600 por réplica local — o #7637 foi revertido [C] (#7681) 🚀
- fix: o tenant do teste sai do seed, não de um id escrito à mão [C] (#7689) 🚀
- refactor: Pro sem style inline — card de prova vira classes nos mesmos tokens [C] (#7862) 🚀
- feat: liga a trava de jana.chat e jana.metas.manage (UC-JPERM-02/03) [C] (#7895) 🚀
- fix: fixtures ganham jana.metas.manage — o 404 cross-tenant volta a ser medido (lane jana-pest verde) [C] (#8015) 🚀
- fix: jana.superadmin deixa de ser concedível no editor de papéis da empresa [CL] (#9401) 🚀
- feat: cutover das Blades de criar, ver, editar e fonte da meta (RUNBOOK-metas §9.4 PR-4) (#10092) 🚀
- fix: valida empresa do pedido na tool lgpd-esquecer-titular (#10923) 🚀
- fix: invocador dos evals repõe o corpus antes de medir (#11291) 🚀
- fix: pedido e pergunta de decisão não recebem mais resposta guardada [W+C] (#12390) 🚀
- feat: modelo padrão da Jana passa a ser gpt-6-luna (#12399) 🚀
- feat: menu mostra quantas decisões esperam o dono [W+C] (#12398) 🚀
- feat: Jana como núcleo, com contrato para todo módulo se conectar [W+C] (#12401) 🚀
- feat: memória única do dono na conversa da Jana [W+C] (#12405) 🚀
- feat: configurações dos módulos dentro de Ajustes [W+C] (#12406) 🚀
- feat: liga a tela única (useV2JanaTelaUnica) só na empresa 1 (#12411) 🚀
- feat: decisão dentro da conversa, uma por vez, e celular só com a conversa [W+C] (#12409) 🚀
- feat: tarefas em duas listas e aviso na conversa quando a Jana termina [W+C] (#12410) 🚀
- feat: cobrança e recado pedidos na conversa viram decisão ali mesmo [W+C] (#12413) 🚀
- feat: liga os avisos no WhatsApp do dono só na empresa 1 (#12435) 🚀
- feat: etapa 5 — aviso de OS atrasada sai com o sim do dono (chave por empresa, desligada) (#12436) 🚀
- feat: o sim do dono aprova o título a pagar no Financeiro (#12438) 🚀
- feat: perguntas ao motor ficam na mesma conversa da Jana [W+C] (#12416) 🚀
- feat: título do Financeiro abre ao lado da conversa [W+C] (#12417) 🚀
- feat: cliente abre ao lado da conversa e pela lista de Tarefas [W+C] (#12419) 🚀
- feat: venda e OS abrem ao lado da conversa [W+C] (#12421) 🚀
- feat: produto e caixa previsto abrem ao lado da conversa [W+C] (#12424) 🚀
- fix: conferência do dono espera o deploy pela API do GitHub (#12443) 🚀
- feat: teste do aviso no WhatsApp do dono da empresa 1 (#12449) 🚀
- feat: dono da empresa 1 passa a ser o Wagner-01 + aviso de teste (#12452) 🚀
- feat: buscar conversas acha também pelo que foi dito [W+C] (#12457) 🚀
- feat: agenda de hoje do dono em Tarefas, com choque de horário [W+C] (#12463) 🚀
- fix: alerta de falta de crédito volta a chegar ao [W] (#12472) 🚀
- fix: juiz de UI e driver legado sem temperatura no gpt-6-luna (#12476) 🚀
- feat: avisa o dono quando a IA para de responder e quando volta [C] (#12474) 🚀
- feat: faixa na tela única enquanto a IA não responde (#12477) 🚀
- feat: tela única com abas por conversa, teclado no painel e barras do protótipo [W+C] (#12475) 🚀
- feat: orçamento pela conversa e telas ao lado, na empresa 1 [W+C] (#12480) 🚀
- feat: Resumo | Tela no registro ao lado da conversa (#12487) 🚀
- feat: rascunho da Jana na etapa da OS da gráfica (etapa 2) (#12517) 🚀
- feat: salvou na tela ao lado, a conversa sabe o que mudou (#12519) 🚀
- feat: no celular a tela cobre a conversa e volta sem perder nada (UC-JUNICA-40) (#12523) 🚀
- feat: pedir no chat abre a OS da gráfica ao lado (UC-JUNICA-31) (#12531) 🚀
- feat: o registro pedido no chat abre direto em Tela (UC-JUNICA-31) (#12538) 🚀
- feat: pedir no chat abre a venda ao lado (UC-JUNICA-31) (#12534) 🚀
- feat: pedir no chat abre o cliente ao lado (UC-JUNICA-31) (#12536) 🚀
- feat: a Jana fala primeiro — aviso ao dono no sino e no app, sem Firebase [W+C] (#12558) 🚀
- feat: mandar depois — aprovar no app e marcar a hora de a mensagem sair [W+C] (#12562) 🚀
- feat: Salvar do rascunho não sobrescreve a OS que um colega mudou (UC-JUNICA-37) (#12540) 🚀
- feat: rascunho diz antes do Salvar o que não tem volta (UC-JUNICA-38) (#12541) 🚀
- feat: o orçamento pela conversa abre a calculadora ao lado no lugar do cartão (#12559) 🚀
- feat: desfazer o prazo do orçamento que a Jana preencheu, por 5 minutos (#12560) 🚀
- feat: perguntas prontas, aviso da IA e Ctrl+Enter na tela única (#12577) 🚀
- feat: o "Desfazer" do prazo aparece também na conversa (UC-JUNICA-38) (#12574) 🚀
- feat: "Você deixou para depois" traz de volta a decisão adiada (#12580) 🚀
- feat: "Peça uma tarefa" em Tarefas entrega o pedido à conversa (#12581) 🚀
- feat: pedir no chat abre o produto ao lado (UC-JUNICA-31) (#12583) 🚀
- feat: a pausa aparece na própria conversa, com "Voltar a trabalhar" (#12595) 🚀
- feat: pedir no chat abre o título do Financeiro ao lado (UC-JUNICA-31) (#12585) 🚀
- feat: "Avisos da Jana" em Tarefas com os desvios de meta (#12586) 🚀
- feat: pedir no chat abre o caixa previsto ao lado (UC-JUNICA-31) (#12588) 🚀
- feat: a Jana propõe a quantidade de um item da venda, com o total do núcleo (#12603) 🚀
- feat: Artefatos na tela única (UC-JUNICA-54) (#12599) 🚀
- feat: pedir no chat abre a OS por item da Produção ao lado (UC-JUNICA-31) (#12591) 🚀
- feat: seção Plano em Ajustes da tela única (UC-JUNICA-49) (#12584) 🚀
- feat: sair da conversa com rascunho da Jana sem salvar pergunta antes (UC-JUNICA-34) (#12593) 🚀
- feat: comandos no campo da tela única — pare, volte e aprovar escrito (UC-JUNICA-50) (#12587) 🚀
- feat: Assuntos na tela única (UC-JUNICA-55) (#12602) 🚀
- feat: "lembre que" num assunto guarda só ali (O que combinamos aqui) (#12606) 🚀
- feat: Sugestões da Jana em Tarefas, com "Pode fazer" pela conversa (#12594) 🚀
- feat: orientar e assumir a tarefa da Jana no detalhe (UC-JUNICA-48) (#12590) 🚀
- feat: trocar contato e aprendizado depois do sim na decisão da conversa (#12589) 🚀
- feat: voz e o "+" no campo da tela única (UC-JUNICA-51) (#12592) 🚀
- feat: "Pedir uma tarefa" no "+" do campo (UC-JUNICA-52) (#12598) 🚀
- feat: perguntas prontas de cada assunto na tela única (UC-JUNICA-57) (#12619) 🚀
- feat: a Jana preenche o desconto da venda na edição ao lado (#12620) 🚀
- fix: divisa da tela única com as larguras do protótipo (#12618) 🚀
- feat: a Jana preenche o preço do item da venda na edição ao lado (#12628) 🚀
- feat: decisões de cada assunto na tela única (UC-JUNICA-59) (#12630) 🚀
- feat: responde o caixa na conversa, com os números (UC-JUNICA-58) (#12623) 🚀
- feat: Registro do que foi aprovado em Ajustes, atrás de chave (UC-JUNICA-58) (#12625) 🚀
- feat: Artefatos com Corrigir e versões (UC-JUNICA-60) (#12635) 🚀
- feat: a Jana preenche item em caixa, kit e preço de item com adicional na venda (#12636) 🚀
- feat: rascunho de compra nova da Jana, aberto ao lado e fechado no Salvar (#12638) 🚀
- feat: Pedir uma mudança em Artefatos (UC-JUNICA-61) (#12639) 🚀
- feat: o arquivo aberto em Artefatos vira aba (UC-JUNICA-62) (#12641) 🚀
- feat: a conversa preenche a compra e a abre ao lado (UC-JUNICA-36) (#12643) 🚀
- feat: tira as chaves da tela única e liga para todas as empresas (#12645) 🚀
- feat: selo do assunto nas mensagens de Tudo (UC-JUNICA-63) (#12662) 🚀
- feat: o gráfico vem dentro da resposta, começando pelo caixa (UC-JUNICA-63) (#12664) 🚀
- feat: foto de nota vira a conta a pagar ao lado (UC-JUNICA-65) (#12700) 🚀
- feat: aprovar o orçamento pelo WhatsApp do dono (UC-JUNICA-64) (#12688) 🚀
- fix: last_run da TelaUnica.casos.md para 2026-12-18 (destrava o Casos-coverage no main) (#12716) · `DS` 🚀
- feat: tasks-update vincula task a cycle e o sync não apaga mais o vínculo [W+C] (#12679) 🚀
- feat: o que a Jana monta pela conversa entra em Artefatos (UC-JUNICA-63) (#12672) 🚀
- feat: aviso "Terminei" abre o arquivo em Artefatos (UC-JUNICA-68) (#12663) 🚀
- feat: topo do assunto mostra a última conversa (UC-JUNICA-68) (#12658) 🚀
- feat: abas da tela única voltam por conversa depois de visita inteira (UC-JUNICA-67) (#12661) 🚀
- feat: telas antigas com equivalente levam à tela única (etapa 8) (#12659) 🚀
- fix: mudança de arquivo que para ou termina destrava Artefatos (UC-JUNICA-61) (#12729) 🚀
- fix: foco do campo da conversa só muda a borda, como o protótipo [W+C] (#12725) 🚀
- feat: "Nova conversa" sai da barra e fica dentro do histórico (#12727) 🚀
- feat: comando do campo vira troca de mensagens na conversa (UC-JUNICA-50) [W+C] (#12732) 🚀
- feat: menu leva à tela única; Painel das abas antigas abre ?classico=1 [W+C] (#12704) 🚀
- fix: quatro casos de uso da tela única ganham número próprio (72 a 75) [W+C] (#12752) · `DS` 🚀
- feat: protótipo da tela única e do menu iguais à produção [W+C] (#12746) 🚀
- fix: conversa da tela única igual ao protótipo, pela medida [W+C] (#12754) 🚀
- fix: barra e painel da tela única como no protótipo [W+C] (#12755) 🚀
- fix: ícones com traço 1,8, perguntas prontas e resumo no tamanho do protótipo [W+C] (#12763) 🚀
- fix: menu do "+" com o desenho do protótipo [W+C] (#12769) 🚀
- fix: resumo da manhã igual nos dois lados, onda 4 [W+C] (#12772) 🚀
- fix: valor da cobrança aparece uma vez só nas Tarefas [W+C] (#12775) 🚀
- feat: envio que não saiu volta à conversa e Quem recebe no recado [W+C] (#12776) 🚀
- refactor: tamanhos da tela única pelos tokens --fs-* e charter em dia [W+C] (#12777) 🚀
- feat: "pode cobrar até N sem me perguntar" na conversa cria o degrau com o limite [W+C] (#12774) 🚀
- feat: linha de Tarefas na forma do protótipo, título numa linha só [W+C] (#12779) 🚀
- fix: barras de rolagem da conversa e do painel iguais à do menu [W+C] (#12780) 🚀
- feat: a Jana responde as mensalidades e o motor avisa a paga sem NFS-e [W+C] (#12786) 🚀
- feat: Ajustes com "O que ela faz sozinha" em linhas, sem rolagem para o lado [W+C] (#12778) 🚀
- feat: Ajustes com "Quem responde" por área, só no Jana Pro [W+C] (#12877) 🚀
- feat: quem responde por uma área decide na própria conversa [W+C] (#12889) 🚀
- fix: contraste do atalho e da aba ativa no histórico passa 4,5:1 [W+C] (#12893) 🚀
- feat: Quem responde avisa com quem a área ficou [W+C] (#12895) 🚀
- fix: Esc volta a fechar Ajustes e Artefatos na tela única [W+C] (#12894) 🚀
- feat: o dono vê o que está com a equipe, e o parado volta para ele [W+C] (#12890) 🚀
- refactor: geração do arquivo do Claude Desktop sai do controller da equipe [W+C] (#13231) 🚀
- feat: pedidos de ponto e licença esperando decisão viram cartão que só avisa [W+C] (#13252) 🚀
- feat: chave do Claude de um cliente só enxerga a empresa dele [W+C] (#13230) 🚀
- fix: avisos da empresa e pagamento a aprovar saem do grupo de controle [W+C] (#13307) 🚀
- feat: tela "Conectar meu Claude" para o dono da empresa [W+C] (#13232) 🚀
- feat: aba Conexões de IA em Plataforma › Manutenção [W+C] (#13233) 🚀
- feat: liga mcp:tasks:orphans e jana:reconcile --check no Kernel, advisory [C] (#13227) 🚀
- feat: limite de IA por empresa, consultado por toda função com IA e à vista no rodapé do menu (#13384) 🚀
- fix: a tarefa sabe se a mensagem saiu, e quem pediu para parar não recebe [W+C] (#13660) 🚀
- fix: limite do mês, consulta da meta e ganho medido não erram a conta [W+C] (#13661) 🚀

### financeiro — 277 (+89 manutenção)
- fix: agingBucket usa diffInDays absoluto (Carbon 3 signed) (#2050) 🚀
- feat: Fase 1 ADR 0236 — conciliação lê extrato API (+ dedupe OFX) (#2060) 🚀
- feat: Fase 2 ADR 0236 — backfill OFX→extrato canônico (código, sem exec prod) (#2068) 🚀
- fix: caixa_movimento_freshness usa diffInDays absoluto (Carbon 3 signed) (#2052) 🚀
- fix: botões honestos em DRE + Cobrança (B6) (#2046) 🚀
- fix: match_score real na Conciliação (re-impl #2042 sobre Fase 1/2 ADR 0236) (#2083) 🚀
- fix: Extrato — rota /extrato sem id (B4) + session key canon (B5) [re-impl #2043] (#2085) 🚀
- fix: Conciliação — audit-log + reabrir/undo BACKEND (re-impl #2044) (#2087) 🚀
- feat: UI reabrir + toggle ver-resolvidos na Conciliação (#2044 UI) (#2090) 🚀
- refactor: BankStatementLine model + BusinessScope na Conciliação (re-impl #2045 sobre ADR 0236) (#2094) 🚀
- fix: realinha chips de filtro + primary do header (DS v4) (#2156) 🚀
- feat: filtro por campo de data (paridade WR) na Visão Unificada [M] (#2157) 🚀
- fix: alinha visual do filtro de data aos chips/selects da toolbar [M] (#2159) 🚀
- fix: date-input com a mesma caixa do select vizinho na toolbar [M] (#2161) 🚀
- fix: borda do date-input do filtro WR agora aparece [M] (#2166) 🚀
- fix: borda visível no filtro de data + selects da toolbar casam [M] (#2172) 🚀
- feat: forma de pagamento no lançamento unificado (#2169) 🚀
- feat: cards ignoram baixas de cancelado + filtro Arquivados [M] (#2176) 🚀
- fix: forma de pagamento no botão Editar do drawer (TituloEditSheet) (#2188) · `DS` 🚀
- feat: drawer exibe campos do lançamento (paridade WR · Fase 1) [M] (#2196) · `DS` 🚀
- fix: DS v6 dark flip - corrige selector morto .fin-cowork (#2200) 🚀
- feat: diálogo de baixa (valor/conta/forma/plano) + coluna Conta (#2197) 🚀
- feat: 8 ajustes na consulta/baixa/edição (pedido Wagner) (#2206) 🚀
- feat: drawer — Número/Parcela/Pedido/Vencimento/Data pgto/Valor aberto + Desconto·Juros sempre [M] (#2207) · `DS` 🚀
- fix: hero KPI legível no dark — eleva .fin-stat-hero (#2209) · `DS` 🚀
- fix: health command consultava coluna deleted_at inexistente em fin_caixa_movimentos (#2253) 🚀
- fix: HOTFIX P0 — remove trait órfão RendersMockCowork dos 11 controllers (main quebrado pós-#2256) (#2261) 🚀
- fix: /unificado 500 com título de conta vinculada — eager-load coluna inexistente nome (US-FIN-053 Batch 4) (#2257) 🚀
- feat: <FinStatStrip> — piloto tokenização passo 2-3 (PROPOSE-ONLY · precisa smoke visual) (#2301) · `DS` 🚀
- fix: cards Recebido/Pago somam juros+multa-desconto [E+C] (#2363) 🚀
- feat: tela-piloto Prova Viva 100% primitivos (ADR 0253) (#2372) 🚀
- feat: wr2:backfill-recurring-2026 — recorrência 2026 biz=1 (assinaturas+invoices+cobranças+boletos Firebird) [E] (#2416) 🚀
- fix: wr2:backfill etapa4 sem shell_exec (Hostinger) [E] (#2430) 🚀
- fix: wr2:backfill etapa2 created_by FK fin_titulos [E] (#2431) 🚀
- fix: wr2:backfill cobrancas.origem_type ENUM válido [E] (#2432) 🚀
- feat: US-FIN-053 done — WR2 backfill recorrência 2026 biz=1 [E] (#2434) 🚀
- feat: gerar boleto Inter no drawer da Visão Unificada (#2452) · `DS` 🚀
- feat: Impostos & obrigações — DAS estimado + costura caixa unificado [F2 PR-2] (#2496) 🚀
- feat: drawer Unificado 3 camadas — hero fixo + lentes + Lente Fiscal [F2 PR-3 · re-land] (#2497) · `DS` 🚀
- fix: Impostos — data legacy com timestamp renderizava '18 00:00:00/12' (#2499) 🚀
- style: snap tipográfico — 479 font-size px → var(--fs-1..9) (FA-2) (#2572) 🚀
- style: tempero aplicado — sombras de elevação + transições → tokens (FA-3) (#2574) 🚀
- fix: resync-from-core — corrige fin_titulos inflados (incidente num_uf, ROTA LIVRE biz=4) (#2576) 🚀
- style: fechamento — cor residual segura + handoff dos achados FX-1..5 (FA-4) (#2577) 🚀
- fix: achados do print do Unificado — período/vencida/−0,00/delta/segmented (FX-1..5) (#2582) 🚀
- feat: drawer Unificado 9.75 F3 — J/K/R + CopyVal + recibo + hero R3 (FA-5) (#2584) · `DS` 🚀
- fix: derivar restante do bridge expense→titulos (coluna total_remaining_amount nunca existiu) (#2744) 🚀
- fix: % pt-BR no audit trail + alarme de saldo previsto negativo (adversário Wave 1) (#2830) 🚀
- feat: Tribunal Onda 2 — drawer/lista lideram com a conclusão (#2836) · `DS` 🚀
- fix: hero KPI vira claro (caixa preta → superfície da identidade) (#2844) · `DS` 🚀
- fix: sub-nav segue a entry do active (corrige regressão split ADR 0180) (#2847) 🚀
- fix: "realizado" do hero volta ao tamanho de apoio (#2851) · `DS` 🚀
- fix: hero bate pixel com o gabarito Cowork (handoff Claude Design) (#2856) · `DS` 🚀
- refactor: Dashboard adota PageHeader canon v3.8 + primary roxo (#2863) · `DS` 🚀
- feat: Unificado header migra pro <PageHeader> canon v3.8 (#2947) · `DS` 🚀
- feat: US-FIN-061 — otimizar LCP das telas núcleo (perf budget L5) (#3298) 🚀
- fix: reconcilia anchors do SPEC — US-FIN-013 zombie + 14 testes-fantasma (anchor-lint ADR 0273) (#3299) 🚀
- refactor: rounded-2xl → rounded-lg (Advisor/Login badge) (#3382) 🚀
- refactor: cor de status crua → token semântico DS (sweep camadas 1+2+3) (#3381) 🚀
- refactor: <select> nativo inline → Radix <Select> (categoria inline) (#3384) 🚀
- refactor: refino premium da curadoria — chips/contador + DirIcon [CL] (#3391) 🚀
- feat: filtro de intervalo de vencimento na Cobrança recorrente [CL] (#3394) 🚀
- refactor: conformar Unificado ao protótipo aprovado — remove aging + dot no status [CL] (#3413) 🚀
- refactor: categoria = dot + texto leve (fidelidade protótipo) [CL] (#3415) 🚀
- feat: subnav unificada fiel ao protótipo Cowork (ADR 0313, supersede parcial 0180) [CL] (#3416) · `DS` 🚀
- fix: subnav em linha própria na Unificada + maxVisible prop (corrige header espremido) [CL] (#3417) 🚀
- feat: PeriodBar (presets + Personalizado) na Unificada — fidelidade protótipo [CL] (#3418) 🚀
- fix: remove FinPillFrescor (✕/✓) da linha — [W] remova [CL] (#3419) 🚀
- fix: re-define --fin-* em :root — corrige KPIs/UI brancos (Lightning CSS dropava defs) [CL] (#3420) 🚀
- fix: Extrato tela branca em prod — guard nas props Inertia::defer [CC] (#3605) 🚀
- fix: primary da Unificado trava no roxo 295 (não ghost/magenta) + diff completo prod×protótipo (#3885) 🚀
- fix: Unificada fiel ao protótipo — filtro de data segmentado + ação "✓ Recebi/Paguei" (#3886) · `DS` 🚀
- fix: rótulo da ação vira "✓ Recebi/Paguei" (fidelidade protótipo) (#3887) 🚀
- fix: mata o full-reload (D-14) + fidelidade final ao protótipo (Unificada) (#3889) 🚀
- feat: US-FIN-031 bulk actions Unificado — endpoint bulk 5 ações + Sheets destrutivos + GUARDs UC-F04 [CC] (#3905) 🚀
- perf: D-14 partial reload — only: + closures por-business [CC] (#3894) 🚀
- fix: dark-mode — Unificado/Index legível no escuro (stone/bg-white → tokens shadcn) [CC] (#3917) 🚀
- fix: copy da lente Conciliação exibia placeholder de redação (artefato filter-repo) [CC] (#3925) 🚀
- feat: fecha a fila do inventário por região na Unificada — 7 itens [CC] (#3928) 🚀
- fix: anel do KPI e toggles ON não rendiam (bespoke fora de @layer vence utility) [CC] (#3930) 🚀
- fix: dark do smoke [W] — KPIs brancos, botão nu, linha sumida [CC] (#3931) 🚀
- fix: period bar em pills fiéis ao protótipo (Unificado) (#3940) 🚀
- fix: toolbar Unificado empurra período à direita (fidelidade) (#3947) 🚀
- fix: fin-filter-group w-full — completa o alinhamento do período (#3951) 🚀
- fix: borda neutra dark 0.30→0.335 fiel ao proto (token, app-wide · ADR UI-0022) (#3958) · `DS` 🚀
- fix: dark dos tokens --fin-* (curadoria) — mata linha branca forte [DRAFT] (#3983) 🚀
- fix: header e footer da lista Unificada sem tint bg-muted — 1 cor [CC] (#3988) 🚀
- fix: Unificado converge ao design (dark) — rodapé/ícones/segmented/mono [CC] (#4094) 🚀
- feat: trava intenção e estados visuais (#4220) 🚀
- fix: usa tenant autenticado quando sessão está vazia (#4235) 🚀
- feat: pill "Conta indefinida" na Visão Unificada (US-FIN-038 PR1/3) (#4263) 🚀
- refactor: navheader 100% no PageHeader canon v3.8 + limpa FinSubNav órfão [CC] (#4279) · `DS` 🚀
- refactor: PlanoContaCombobox → canon Popover+Command (1ª migração onda combobox) [CC] (#4302) 🚀
- refactor: ClienteCombobox → canon Command inline (3ª migração onda combobox · async texto-livre) [CC] (#4304) 🚀
- refactor: ContasBancarias sai da ilha .fin-cowork pro padrão (piloto US-COPI-146) (#4598) 🚀
- fix: CaixaControllerTest UC-FCX-05 dependia de ordem — destrava o required vermelho no main [CC] (#4933) 🚀
- fix: lane Pest seleciona por quarentena — 56 testes estavam escuros [CC] (#4963) 🚀
- fix: quarentena BackfillExtratoOfxTest — flake por dependência de ordem [CC] (#4965) 🚀
- feat: B7 — contrato da tela Conciliação (UC-FCC-01..13) [C] (#5174) 🚀
- fix: UC-FCC-10..13 rodavam verdes e valiam 0 — errata + conversão pra it() [C] (#5175) 🚀
- fix: UC-FCC-10..13 rodavam verdes e valiam 0 — conversão pra it() [C] (#5177) 🚀
- fix: 4 testes saem da quarentena — o motivo era falso [C] (#5178) 🚀
- fix: UC-FCC-01..03 saem do balde "nunca vira verde" [C] (#5180) 🚀
- fix: ProvaVivaControllerTest sai da quarentena — exigia duas coisas incompatíveis (#5196) 🚀
- fix: TituloCriadoEventTest sai da quarentena — morria no cleanup, não no produto (#5192) 🚀
- fix: ProvaVivaContractTest sai da quarentena — acusava a própria documentação (#5197) 🚀
- fix: ExtratoControllerTest sai da quarentena — o caso [T0] cross-tenant morria na FK (#5195) 🚀
- fix: Onda23OcrBoletoTest sai da quarentena — falhava por chave real no ambiente de medição (#5200) 🚀
- fix: Wave23SaturationTest sai da quarentena — cobrava que o health NÃO crescesse (#5198) 🚀
- fix: FluxoControllerTest sai da quarentena — 3 drifts de teste, zero de produto (#5206) 🚀
- fix: Onda9ResumirMesTest sai da quarentena — sintaxe vira cadeia de wiring (1º do bucket A) (#5214) 🚀
- fix: Onda7bTroubleshootPresentTest sai da quarentena — mesmo molde do #5214 (#5216) 🚀
- fix: bridge expense quebrava com transactions.deleted_at inexistente [C] (#5319) 🚀
- fix: botao primary renderizava sem estilo em 6 telas [C] (#5436) 🚀
- refactor: remove o dead code do render órfão Boletos/Index [C] (#5871) 🚀
- fix: tira a prosa de dentro do path da âncora em 6 charters [W+C] (#5930) 🚀
- fix: `financeiro:install` grava onde o gate lê, e para de dizer sucesso sem entregar [C] (#6305) 🚀
- fix: SetSessionData nas rotas de conciliacao — o E2E nascia vermelho por business_id 0 [C] (#6629) 🚀
- fix: KPI do Unificado alinha à esquerda como o design [CC] (#6989) 🚀
- fix: a aba Realizado do Fluxo de Caixa devolvia HTTP 500 [C] (#7540) 🚀
- fix: gate de permissão nas 13 rotas que só exigiam login [C] (#7766) 🚀
- fix: SetSessionData no grupo de rotas operacionais [C] (#7771) 🚀
- feat: DRE segue o tema e o protótipo — FIN-1 [CL] (#7767) 🚀
- fix: financeiro:install deriva as permissões do DataController [C] (#7772) 🚀
- feat: Fluxo de caixa na forma do protótipo — FIN-2 [CL] (#7773) 🚀
- feat: de-para conta → linha da DRE (dre_linha) [C] (#7789) 🚀
- fix: PlanoContaControllerTest concede a permissão que a rota passou a exigir [C] (#7793) 🚀
- feat: Conciliação na forma Extrato × Sistema do protótipo — FIN-4b (backend + tela) [C] (#7784) 🚀
- feat: Cobrança com o cabeçalho e o funil do protótipo (FIN-5) [C] (#7786) 🚀
- feat: Impostos na forma do protótipo e selo legível — FIN-3 [CL] (#7776) 🚀
- feat: FIN-8 Unificado — cabeçalhos, busca, placeholder e paleta no layout do protótipo [C] (#7806) 🚀
- feat: Plano de contas na forma do protótipo TelaPContas (FIN-6) [C] (#7795) 🚀
- feat: Plano de contas com "Lanç. mês" e "Saldo mês" do protótipo — FIN-6b [C] (#7829) 🚀
- fix: aba Balancete do DRE não dá 500 com conta de código só numérico [C] (#7831) 🚀
- fix: balancete soma título lançado em conta não-folha [C] (#7833) 🚀
- fix: drawer legível no dark + aba IA com estilo — thread 07 [C] (#7970) · `DS` 🚀
- fix: banner SCOPED-OK vira comentário em fin-cowork e fin-curadoria [C] (#7972) 🚀
- fix: banner SCOPED-OK vira comentário em fin-output — pílula .fin-xlink volta a ter forma [C] (#7973) 🚀
- fix: banner do bundle vira comentário e o bloco de tokens fica inerte de propósito [C] (#7974) 🚀
- fix: drawer usa --color-primary (o --primary não existe) [C] (#7976) · `DS` 🚀
- fix: liga o bundle Cowork que o comentário do inertia.css engolia desde maio [C] (#7980) 🚀
- fix: remove regra morta do drawer e fecha a thread 07 [C] (#7983) · `DS` 🚀
- feat: DRE — coluna Conta em mono (thread 10) [CL] (#8238) 🚀
- refactor: aposenta POST /boletos/{id}/cancelar (0 remessas em prod) [CL] (#8813) 🚀
- fix: vínculo #BL- do Unificado leva à Cobrança [CL] (#9249) 🚀
- fix: cartões de KPI do Plano de Contas seguem o tema escuro — tema-escuro 03 [CL] (#9321) 🚀
- fix: ações do lançamento da API do app vão para Modules/Financeiro (DependencyDirectionTest) [CC] (#9576) 🚀
- feat: régua de cobrança do título vencido D+1/D+5/D+15 (US-FIN-071 · UC-FLX-29) (#9634) 🚀
- fix: aberto do título de venda/compra parcial sobrevive à re-sincronização (US-FIN-073) (#9656) 🚀
- feat: custeio RKW e ponto de equilíbrio do mês, só leitura (US-FIN-070 · UC-FLX-20) (#9650) 🚀
- feat: retenção da NFS-e entra como baixa no título e na venda (US-FIN-072 · UC-FLX-30) (#9638) 🚀
- feat: Contas a Receber mostra Bruto, Retido e Líquido da NFS-e [W+C] (#9698) 🚀
- feat: painel Lembretes na tela Contas a Receber (#9704) 🚀
- feat: telas do custeio RKW — aba na DRE, classe de custo no plano, aplicar custo-hora nos postos (#9716) 🚀
- feat: custo-hora direto separado da parcela fixa do custeio RKW [W+C] (#9741) 🚀
- feat: extrato com sinal certo + sync Pluggy inerte (US-FIN-074; [W] escolheu banco direto) (#9826) 🚀
- feat: régua avisa antes do vencimento (US-FIN-033) (#9835) 🚀
- feat: centro de custo e rateio do título — schema e serviço (US-FIN-075 parcial) (#9950) 🚀
- feat: DDA vira conta a pagar sugerida, atrás de flag (US-FIN-078 parcial) (#9952) 🚀
- feat: link para o cliente pagar o título a receber (US-FIN-081) (#9961) 🚀
- feat: cadastro da conta do núcleo na tela de contas bancárias [W+C] (#10046) 🚀
- feat: conciliação por regras atrás de flag — motor (US-FIN-080) (#9955) 🚀
- feat: pagar título a pagar pelo banco — serviço com aprovação, atrás de flag (US-FIN-079 parcial) (#9987) 🚀
- feat: OFX por conta no extrato canônico + gravação comum dos drivers (US-FIN-084 PR 1) (#9981) 🚀
- feat: exporta lançamentos contábeis para Domínio e Alterdata (US-FIN-077 fatia 1) (#9974) 🚀
- feat: venda bonificada não cria título a receber (P-154) (#10176) 🚀
- fix: baixa do boleto com desconto grava o principal cheio (#10204) 🚀
- fix: devolução de venda abate o título a receber da venda (#10249) 🚀
- feat: tela Contabilidade — de-para e arquivo para o contador (US-FIN-077 fatia 2) [W+C] (#10273) 🚀
- feat: contas bancárias vira a tela única de contas [W+C] (#10269) 🚀
- feat: despesas — rótulos e recorrência iguais à Blade e ao protótipo [W+C] (#10274) 🚀
- fix: despesas e categorias deixam de ser engolidas pelo redirect da Fase 2 (#10287) 🚀
- feat: boleto pago no Inter baixa o título migrado do Delphi (Sabor Brasil) [F+C] (#10303) 🚀
- fix: conciliação não aceita título de outra empresa (Tier 0) [W+C] (#10438) 🚀
- fix: baixa e cobrança não aceitam conta ou cliente de outra empresa (Tier 0) [W+C] (#10468) 🚀
- fix: quarentena — ponte do caixa, aprovação de título e flakes [W+C] (#10487) 🚀
- fix: erro no Financeiro não derruba a venda (US-FIN-059) [W+C] (#10466) 🚀
- fix: cobrança paga grava na empresa do evento, não na 1 [W+C] (#10471) 🚀
- fix: retention carregado, publish sem colisão, agenda só em live [W+C] (#10477) 🚀
- fix: limite de tentativas no login do contador e testes reais [W+C] (#10652) 🚀
- fix: baixas e movimentos de caixa não mudam pela query [W+C] (#10662) 🚀
- fix: tela de assinatura exige permissão, com testes do PATCH [W+C] (#10648) 🚀
- fix: menu por permissão, marcadores SUPERADMIN e e-mail fora do log [W+C] (#10663) 🚀
- fix: lançamento retroativo do caixa com UC-FCX-06 e ponte da ADR 0183 [W+C] (#10664) 🚀
- feat: comando que corrige título RECEBIDA do Delphi gravado como pagar (Sabor Brasil) (#10870) 🚀
- fix: corrigir-tipo-legado roda no MariaDB de produção (#10871) 🚀
- fix: conta bancária acha a credencial no PaymentGateway, não em rb_boleto_credentials (#11416) 🚀
- feat: massa fictícia [TESTE] + comandos de limpeza e acesso (#11552) 🚀
- fix: Caixa do turno com tokens do DS no lugar de stone-* (#11553) 🚀
- feat: porta CriaTituloAReceber + criação única de título; fatura RB vira título (US-FIN-085, US-RB-058) (#11670) 🚀
- fix: botão principal clareia no tema escuro na Visão unificada e na gaveta [M+C] (#11897) 🚀
- fix: botões da gaveta deixam de ficar brancos no tema escuro [M+C] (#11912) 🚀
- feat: usabilidade de Caixa, Extrato e Categorias — atalhos, confirmação no DS e estados úteis (#12021) 🚀
- feat: simulação das regras D4, D2 e D3 na DRE, por mês e por empresa [M+C] (#12057) 🚀
- feat: ADR 0482 D4+D2 por empresa e devolução travada (lane Domain obrigatória) [W+C] (#12125) 🚀
- feat: baixa automática grava a cobrança que pagou [W+C] (#12152) 🚀
- feat: boleto do título sai de qualquer banco, sem Inter fixo [W+C] (#12153) 🚀
- feat: boleto do título pago baixa o título em qualquer empresa [W+C] (#12154) 🚀
- feat: boleto pago sem título aberto vira pendência (US-FIN-089 PR 1) (#12156) 🚀
- feat: Cobrança mostra boletos pagos sem título aberto (US-FIN-089 PR 2) (#12157) 🚀
- feat: baixar em outro título e devolver o boleto pago sem título, aviso no DS (#12159) 🚀
- feat: Cobrança no Design System e responsiva [C] (#12160) 🚀
- fix: mesma barra de abas em todas as telas, cabendo a 1280px [W+C] (#12170) 🚀
- fix: tira a aba "Assinaturas" da barra do Financeiro [W+C] (#12176) 🚀
- fix: barra de abas sem Gateway, Despesas pela flag e Relatórios ao lado da DRE [W+C] (#12184) 🚀
- feat: Contas a Pagar vira a aba A pagar da Unificada, com a aba travada pela permissão [W+C] (#12185) 🚀
- feat: abas por assunto — Caixa, Financeiro e Banco na sidebar [W+C] (#12186) · `DS` 🚀
- feat: Contas a Receber vira a aba A receber da Unificada, com lembretes e bruto/retido/líquido [W+C] (#12187) 🚀
- feat: Relatórios e Categorias agrupados, "Caixa do PDV" na sidebar [W+C] (#12206) · `DS` 🚀
- feat: Fluxo de caixa sobe de 79 para 83 no screen-grade [W+C] (#12212) 🚀
- feat: Resumo do período sobe de 72 para 87 no screen-grade [W+C] (#12210) 🚀
- feat: drawers da Unificada com rótulo, erro no campo e foco; Novo título sem 404 [W+C] (#12218) 🚀
- feat: DRE sobe de 80 para 86 no screen-grade [W+C] (#12211) 🚀
- feat: não cancela título com pagamento ativo; estorne antes [W+C] (#12226) 🚀
- feat: Contas bancárias e Categorias sobem para 89, com os painéis [W+C] (#12221) 🚀
- feat: regra única de recebido/pago e simulação antes→depois, sem mudar telas [W+C] (#12225) 🚀
- refactor: remove a emissão antiga de boleto (CnabDirectStrategy) [W+C] (#12228) 🚀
- refactor: apaga fin_boleto_remessas e o model BoletoRemessa [W+C] (#12230) 🚀
- feat: botão Baixar PDF / 2ª via no painel da cobrança (UC-COB-12) (#12237) 🚀
- feat: botão PDF / 2ª via no drawer do título da Visão Unificada (UC-FBT-16) (#12239) · `DS` 🚀
- feat: régua de cobrança também por WhatsApp, pela preferência do cliente [W+C] (#12253) 🚀
- feat: manda a cobrança ao cliente ao emitir (boleto/Pix), por e-mail e WhatsApp [W+C] (#12255) 🚀
- fix: cancelar cobrança pelo app exige permissão própria e motivo (UC-COB-15) [W+C] (#12273) 🚀
- fix: Resumo do período sem TS2532 nas setas das abas [C] (#12272) 🚀
- feat: "Enviar ao cliente" no drawer da cobrança + troca de forma da assinatura gravada certo [W+C] (#12274) · `DS` 🚀
- fix: Gerar boleto só para título de boleto; Recibo só com pagamento (UC-FBT-17) (#12278) 🚀
- fix: valor da Nova cobrança lido no formato brasileiro (#12281) 🚀
- feat: usabilidade onda 2 — só apresentação (Tier 0, merge [W]) (#12349) 🚀
- fix: mensagens sem jargão no plano de contas, DRE, categorias e boleto (#12301) 🚀
- fix: Cobrança sem remessa de mentira, Pix real e textos claros (#12303) 🚀
- fix: lista unificada sem informação inventada e baixa com confirmação (#12302) 🚀
- fix: atrasados de meses anteriores não somem da lista nem do card A receber (#12369) 🚀
- fix: caixa e cartão de crédito não mostram aviso de Gateways (#12378) 🚀
- feat: valor de título mudado pelo financeiro espera o dono confirmar (#12367) 🚀
- fix: fluxo de caixa previsto passa a contar cada título no dia em que vence [W+C] (#12422) 🚀
- feat: extrato do C6 pela API na Conciliação (#12504) 🚀
- feat: extrato da Cora pela API na Conciliação (#12512) 🚀
- feat: boletos liquidados do Sicredi na Conciliação [W+C] (#12525) 🚀
- feat: fatura recorrente paga baixa o título dela [W+C] (#12678) 🚀
- feat: fatura recorrente cancelada cancela o título dela [W+C] (#12702) 🚀
- feat: baixa por perda e linha "Perdas com clientes" na DRE (#12817) 🚀
- fix: pagamento feito ao gravar a venda vira baixa do título a receber [M+C] (#12904) 🚀
- feat: régua de atraso por etapas, cliente "não cobrar" de fora e medida D+10/D+30 [W+C] (#12917) 🚀
- fix: lembrete da mensalidade sai 3 dias antes, com o boleto ou o Pix da fatura [W+C] (#12935) 🚀
- fix: drawer no tema escuro [W+C] (#12948) · `DS` 🚀
- fix: Dashboard e Unificada com as cores do DS nos dois temas [W+C] (#12960) 🚀
- fix: Cobrança usa as cores do DS, com par escuro [W+C] (#12959) 🚀
- fix: barra do total e janelas certas nos dois temas [W+C] (#12967) 🚀
- fix: janela Resolver fecha com Esc e funciona pela gaveta [W+C] (#13225) 🚀
- fix: trava os seis riscos de dinheiro e permissão da Visão Unificada [W+C] (#13245) 🚀
- fix: conta a pagar vencida diz "pagar", e o atraso conta os dias certos [W+C] (#13274) 🚀
- feat: desconto concedido, com dedução na DRE e o abatimento da sobra de centavos [M+C] (#13299) 🚀
- fix: cobrança da venda ignora título importado do sistema antigo [F+C] (#13329) 🚀
- feat: o dia do financeiro na API do app (#13334) 🚀
- fix: seis defeitos de dinheiro no financeiro do app, com teste para cada um (#13367) 🚀
- fix: uma dívida com uma cobrança, sempre com o valor que falta (#13371) 🚀
- feat: conferência diária do dinheiro, só leitura e desligada [W+C] (#13368) 🚀
- feat: conferência diária do dinheiro ligada, com resumo no sino da equipe [W+C] (#13374) 🚀
- fix: recorrência uma vez por ciclo, conta da própria empresa e mês certo no dia 31 [W+C] (#13397) 🚀
- fix: cobrança cancelada que recebe pagamento vira pendência, não baixa [W+C] (#13356) 🚀
- fix: receber e pagar uma vez só, cobrança na conta certa e extrato fiel [W+C] (#13418) 🚀
- feat: funções para empresa pequena, média e grande, desligadas por empresa, e consertos da cobrança [W+C] (#13434) 🚀
- fix: quarta leva, recebimento e estorno ao mesmo tempo sem erro de conta (#13450) 🚀
- feat: quinta leva, com cartão em várias vezes, negativação e centros de custo, desligados por empresa [W+C] (#13472) 🚀
- feat: sexta leva, conserta cartão em várias vezes, negativação e contratos, desligados por empresa [W+C] (#13476) 🚀
- fix: agrupar, renegociar e dar destino a um pagamento esperam o cartão do link; casos do fiscal em Fluxos [W+C] (#13500) · `DS` 🚀
- refactor: app/ pergunta pelo contrato de onde veio o recebimento [CC] (#13504) 🚀
- fix: editar uma conta não a desliga mais da venda [W+C] (#13535) 🚀
- feat: o que falta lançar para analisar a DRE de cada ramo [L+C] (#13592) 🚀
- feat: DAS pela tabela do Simples do Fiscal, não 6% fixo [W+C] (#13550) 🚀
- feat: ICMS-ST cobrado na venda sai da receita da DRE, desligado por empresa [L+C] (#13580) 🚀
- feat: ICMS-ST fora da receita da DRE ligado para todas as empresas [L+C] (#13646) 🚀
- fix: plano em lote e na baixa confere se combina com o lançamento [L+C] (#13689) 🚀
- fix: variação da DRE mostra despesa que sobe com sinal de mais [L+C] (#13691) 🚀
- fix: mensalidade paga duas vezes ou com baixa interrompida não perde o dinheiro [W+C] (#13612) 🚀
- fix: mensalidade paga pelo arquivo do banco move o saldo da conta [W+C] (#13613) 🚀
- feat: lançamento manual escolhe o mês de competência [L+C] (#13690) 🚀

### produto — 213 (+90 manutenção)
- feat: aba Preço especial — F1 + charter v2→v3 (8 cortes de [F]) (#4403) 🚀
- fix: UC-PCAD-05 — store() recusa FK de insumo cross-tenant (Tier 0) [DRAFT — CT 100 + review M/F] (#4554) 🚀
- feat: Kardex real na StockHistory (CU-PROD-11) + trio casos.md/teste (#4658) · `DS` 🚀
- fix: update() cross-tenant retorna 404, não 500 (Tier 0) [W] (#4769) 🚀
- fix: 8 asserts apontavam pra RUNBOOK inexistente — vermelho real no nightly (#4807) 🚀
- fix: fecha 2 dos 3 achados Tier 0 do #4823 (preço de venda + guard cross-tenant) [W+C] (#4832) 🚀
- fix: editar produto para de zerar estoque/flags que a tela não envia [F+C] (#4943) 🚀
- fix: destrava o 500 de /products/unificado (sub-tela Categorias) [F+C] (#5383) 🚀
- fix: fecha 2 vazamentos cross-tenant Tier 0 (quick-add + BOM) [W+C] (#5631) 🚀
- fix: fecha o gate de visibilidade do Catálogo Unificado — os 6 UCs saem do vermelho [C] (#5733) 🚀
- feat: /products/unificado vira a Consulta de Produtos do handoff [M+C] (#5906) 🚀
- feat: onda 1 — toolbar volta pra uma linha (pacote 17/08) [M+C] (#5920) 🚀
- feat: pacote V2 · onda 1/2 — moldura, abas e recorte da Consulta de Produtos [C] (#5995) 🚀
- feat: pacote V2 · onda 2/2 — paginação server-side na Consulta de Produtos [C] (#5996) 🚀
- feat: pacote V2 · onda 3/3 — revelação progressiva na Consulta de Produtos [C] (#5997) 🚀
- feat: consulta unificada — pacote V2 de 21/08 (vocabulário, painel, lote, teclado) [M+C] (#6171) 🚀
- feat: consulta unificada — fecha as divergências §15 do pacote V3 (24/08) [M+C] (#6184) 🚀
- feat: handoff V6 + patch de cor na Consulta de Produtos — DS vence onde o patch discorda [M+C] (#6204) 🚀
- feat: consulta unificada — fecha 4 itens da rev.9 (moldura, densidade, tipografia do drawer) (#6265) · `DS` 🚀
- fix: custo e preço param de vazar no payload Inertia da ficha e da lista [C] (#7516) 🚀
- fix: bulk edit deixa de reverter o lote calado — writer deriva chave ausente [C] (#7523) 🚀
- fix: editar produto para de zerar estoque e flags que a tela não envia [C] (#7522) 🚀
- fix: o botão Salvar do BulkEdit posta no writer real — destravado pelo #7523 [C] (#7580) 🚀
- feat: liga a Consulta de Produtos na navegação — decisão [W] 2026-09-21 [C] (#7590) 🚀
- feat: permissões em Variações, Garantias e Etiquetas — thread 01 (A-P1) [CL] (#8349) 🚀
- feat: Cadastros de apoio em Inertia — abas Unidades e Marcas (thread 02) [CL] (#8371) 🚀
- feat: Cadastros — aba Categorias em Inertia (thread 02, parte 2) [CL] (#8375) 🚀
- feat: Atualizar preço por planilha em Inertia com conferência (thread 06) [CL] (#8377) 🚀
- feat: Importação de produtos em Inertia com conferência dry-run (thread 05) [CL] (#8376) 🚀
- feat: Importação de estoque inicial em Inertia com conferência dry-run (thread 05, PR-b) [CL] (#8381) 🚀
- fix: import de preço grava só no próprio negócio e exige product.update [CL] (#8380) 🚀
- feat: units:auditar-multiplicador mede o dano do modal Editar unidade (#8404) 🚀
- fix: modelo de variação só do próprio negócio — 404 pro vizinho [CL] (#8688) 🚀
- fix: servidor recusa excluir modelo de variação em uso (thread 03, PR 1) [CL] (#8668) 🚀
- feat: Unidades e Marcas em drawer — thread 10, PR-a [CL] (#8721) · `DS` 🚀
- feat: linha de etiqueta em JSON com o preço que a impressão sairia [CL] (#8749) 🚀
- feat: tela Imprimir etiquetas em Inertia (Produto/Etiquetas) [CL] (#8774) 🚀
- feat: menu Produtos — telas novas pela permissão da tela, apoio vira deep-link de aba [CL] (#8812) 🚀
- feat: Etiquetas em React para todas as empresas, sem flag [CL] (#8870) 🚀
- feat: lista de produtos abre o React pelo menu — cutover thread 01 [CL] (#9094) 🚀
- fix: menu de Produtos volta à lista Blade até a lista React seguir o protótipo [F+C] (#9117) 🚀
- feat: dados da lista nova de /products — mesma consulta da lista Blade, paginada no servidor [F+C] (#9119) 🚀
- feat: bundle CSS do protótipo de Produto, cópia na íntegra [F+C] (#9120) 🚀
- feat: /products no desenho do protótipo — tela da lista (etapa 2) [F+C] (#9124) 🚀
- feat: /products abre a lista nova no desenho do protótipo — ?classico=1 mantém o Blade [F+C] (#9125) 🚀
- feat: os 4 indicadores do protótipo na lista de /products [F+C] (#9127) 🚀
- feat: aba "Relatório de estoque" na lista de /products [F+C] (#9129) 🚀
- fix: "Ver" da lista não abre mais página quebrada; entra "estoque inicial" no menu [F+C] (#9130) 🚀
- feat: dados do painel de detalhe da lista de /products [F+C] (#9131) 🚀
- feat: painel de detalhe do produto na lista de /products [F+C] (#9132) 🚀
- feat: "Exportar filtrados" (CSV) e "Etiquetas" da seleção na lista de /products [F+C] (#9134) 🚀
- fix: lista de /products — preços e botão de ações como no protótipo (medido com design-diff) [F+C] (#9135) 🚀
- feat: "Comprar" na lista de /products abre a nova compra com o produto [F+C] (#9136) 🚀
- fix: painel de detalhe recebe as cores e a fonte do design e a moldura do protótipo [F+C] (#9143) 🚀
- feat: 3 indicadores na aba Estoque do painel de detalhe [F+C] (#9147) 🚀
- fix: clicar no cabeçalho volta a ordenar a lista [F+C] (#9154) 🚀
- feat: cadastro rápido na lista de produtos [F+C] (#9162) 🚀
- feat: estoque inicial abre em janela na lista de produtos [F+C] (#9181) 🚀
- feat: arrastar a borda do cabeçalho redimensiona a coluna da lista [F+C] (#9233) 🚀
- fix: largura arrastada da coluna sobrevive a ordenar, paginar e filtrar [F+C] (#9244) 🚀
- feat: "Dados fiscais (NCM/CFOP)" no menu da linha abre o painel na aba Fiscal [F+C] (#9311) 🚀
- feat: aba Relatório de estoque — linhas por página e lucro potencial com cor [F+C] (#9324) 🚀
- feat: aba Fiscal do painel mostra o tipo de imposto na venda [F+C] (#9331) 🚀
- fix: cor do lucro e linha vermelha de alerta pintam de verdade na aba de relatório [F+C] (#9354) 🚀
- feat: painel mostra total da composição, preços dos itens e imagens [F+C] (#9373) 🚀
- feat: painel avisa quando o produto não controla estoque [F+C] (#9386) 🚀
- style: painel com as medidas do protótipo (altura de linha, abas, botão) [F+C] (#9397) 🚀
- fix: produto sem foto mostra "Sem imagem" no painel e "IMG" na lista [F+C] (#9422) 🚀
- fix: botões do rodapé do painel com as cores do protótipo [F+C] (#9423) 🚀
- fix: abas do painel com as cores do protótipo [F+C] (#9424) 🚀
- fix: corpo do painel com o fundo mais escuro do protótipo [F+C] (#9425) 🚀
- feat: marca do WooCommerce ao lado do nome na lista de produtos [F+C] (#9431) 🚀
- fix: linha entre a faixa do código e o título no painel, como no protótipo [F+C] (#9468) 🚀
- feat: aba Fiscal do painel com origem, ajuda e "Abrir no módulo Fiscal" [F+C] (#9450) 🚀
- feat: origem da mercadoria por produto, no cadastro e nas duas emissões [CL] (#9465) 🚀
- fix: "Abrir no módulo Fiscal" segue o pacote do módulo Fiscal [F+C] (#9470) 🚀
- feat: aba Fiscal do painel lê a origem gravada no produto [CL] (#9469) 🚀
- fix: "Abrir no módulo Fiscal" exige o módulo Fiscal no pacote e a permissão fiscal.access [F+C] (#9478) 🚀
- refactor: Novo e Editar passam a usar um formulário só, um arquivo por seção [F+C] (#9482) 🚀
- feat: Novo produto da /products abre o cadastro React com a chave da empresa ligada [F+C] (#9502) 🚀
- fix: Novo e Editar não ficam em branco quando a lista do servidor traz opção vazia [F+C] (#9491) 🚀
- feat: Novo produto grava o preço digitado, com a conta do cadastro Blade [W+C] (#9527) 🚀
- feat: Novo produto nasce nos locais do negócio, como no cadastro Blade [W+C] (#9529) 🚀
- fix: Novo produto React não salva variável nem composto sem o editor [W+C] (#9532) 🚀
- fix: lista de produtos cabe em 1366px e lembra a largura das colunas [F+C] (#9535) 🚀
- fix: cabeçalho "Categoria" não vaza sobre "Marca" em 1366px [F+C] (#9544) 🚀
- fix: Novo produto grava a validade digitada, com o período como no Blade [F+C] (#9579) 🚀
- fix: Editar não apaga campos personalizados nem validade ao salvar [F+C] (#9577) 🚀
- feat: NCM no cadastro do produto, sem exigir NCM (UC-PCAD-13/14) [M+C] (#9670) 🚀
- feat: quantidade vendida por local na aba Estoque do painel (UC-PIDX-33) [M+C] (#9799) 🚀
- feat: preço proposto e roteiro com setor na consulta de produto, com testes [M+C] (#9778) 🚀
- feat: NCM na tela Editar produto (UC-PEDIT-11) [M+C] (#9678) 🚀
- feat: CEST no cadastro do produto, Novo e Editar (UC-PCAD-15 · UC-PEDIT-12) [M+C] (#9730) 🚀
- feat: peso líquido e dimensões no cadastro (UC-PCAD-16 · UC-PEDIT-13) [M+C] (#9736) 🚀
- feat: natureza fiscal no Editar do produto (UC-PEDIT-14) [M+C] (#9744) 🚀
- feat: aviso de SKU que não vira código EAN válido (UC-PCAD-17 · UC-PEDIT-15) [M+C] (#9747) 🚀
- feat: requisição de compra aberta na consulta de produto (UC-PIDX-30) [M+C] (#9896) 🚀
- feat: método de custo do insumo na consulta de produto (UC-PIDX-32) [M+C] (#9898) 🚀
- feat: /import-products só em React — Blade sai (MWART F5) (#10027) 🚀
- feat: imposto junto do preço no painel e aba Fiscal só para quem emite nota (#9934) 🚀
- feat: natureza fiscal na consulta de produto (UC-PIDX-31) [M+C] (#9897) 🚀
- feat: clicar em "Abaixo do alerta" e "Inativos" filtra a lista (UC-PIDX-35) (#10253) 🚀
- feat: grupo de preço cria e edita no drawer da tela Cadastros (UC-PCADAP-23) (#10270) · `DS` 🚀
- feat: lista abre Novo, Preços e Histórico na tela React com a chave do cadastro (#10266) 🚀
- feat: preço do produto simples na edição React + variação presa ao produto (UC-PEDIT-16) (#10272) 🚀
- feat: saldo de cada cor e tamanho na lista (UC-PIDX-37) (#10307) 🚀
- feat: separado para vendas e livre na coluna Estoque (UC-PIDX-38) (#10311) 🚀
- feat: saldo também em rolos na coluna Estoque (UC-PIDX-39) (#10316) 🚀
- feat: quantos kits dá para vender, por local, no painel (UC-PIDX-40) (#10325) 🚀
- feat: Novo e Editar produto na forma do protótipo do Wagner, etapa 1 [F+C] (#10380) 🚀
- fix: cadastro segue o tema escuro e Configurações nas linhas do protótipo [F+C] (#10488) 🚀
- feat: giro de 90 dias e últimas compras no painel do produto (D8) (#10498) 🚀
- feat: método de custo nas telas Novo e Editar React (US-COM-024) [F+C] (#10495) 🚀
- feat: filtro "Falta NCM" e o card de Saúde fiscal abrindo a lista [F+C] (#10549) 🚀
- feat: informar NCM em vários produtos de uma vez [F+C] (#10553) 🚀
- feat: aviso de margem mínima no preço, com a regra de Fluxos da empresa (UC-PCAD-20) [F+C] (#10540) 🚀
- feat: "Salvar e adicionar estoque inicial" na tela React do Novo produto (UC-PCAD-21) [F+C] (#10541) 🚀
- feat: filtro "Uso" na consulta — Para vender, Material e Serviço [F+C] (#10581) 🚀
- feat: excluir não apaga — "Excluídos" e "Restaurar" na consulta [F+C] (#10589) 🚀
- feat: card Produção no Editar, só leitura (CU-PROD-22, opção A) [F+C] (#10604) 🚀
- feat: local padrão de armazenagem no servidor (CU-PROD-20) [F+C] (#10627) 🚀
- feat: bloco Locais de armazenagem no Novo e no Editar (CU-PROD-20) [F+C] (#10628) 🚀
- feat: política de preço gravada no cadastro, sem mexer em preço (#10693) 🚀
- feat: "Em estoque" e tirar local sem saldo no Editar (CU-PROD-20) (#10715) 🚀
- design: protótipo da formação de preço (US-PROD-032) [F+C] (#10592) 🚀
- feat: o excluído não oferece editar, estoque inicial, código de barras nem preços [F+C] (#10764) 🚀
- feat: permissão product.armazenagem e rota só dos locais (CU-PROD-20) (#10834) 🚀
- feat: Editar só com os locais para quem tem só product.armazenagem (UC-PEDIT-23) (#10841) 🚀
- fix: componente zerado zera os kits disponíveis na venda (D-30) [F+C] (#10843) 🚀
- fix: caixinha de seleção e botão Ações cabem nas colunas da lista (#10845) 🚀
- fix: servidor recusa editar o produto excluído (UC-PIDX-45) (#10848) 🚀
- feat: painel diz "O que é" o produto e a coluna Tipo sai do padrão (UC-PIDX-46) (#10853) 🚀
- feat: "Locais de armazenagem" na lista, no painel e na ficha (CU-PROD-20) (#10852) 🚀
- feat: receita da Fabricação no painel do produto, só leitura (UC-PIDX-48 · D-29) (#10859) 🚀
- fix: valida nome de variação como parâmetro na busca de modelo/valor (#10920) 🚀
- feat: campos personalizados com o nome que a empresa deu (UC-PCAD-24 · UC-PEDIT-24) [F+C] (#10937) 🚀
- feat: subcategoria, sub-unidades e IMEI no Novo e no Editar (UC-PCAD-25..27 · UC-PEDIT-25..27) [F+C] (#10939) 🚀
- feat: aba Lotes no painel, com o relatório de Lotes filtrado (UC-PIDX-49 · CV3) [F+C] (#10946) 🚀
- feat: Bipar no SKU e "+" de unidade e marca no cadastro (UC-PCAD-28 · UC-PEDIT-28) [F+C] (#10943) 🚀
- feat: imagem e folheto no Novo e no Editar (UC-PCAD-29 · UC-PEDIT-29) [F+C] (#10944) 🚀
- feat: rascunho automático no Novo e aviso ao sair (UC-PCAD-30 · UC-PEDIT-30) [F+C] (#10947) 🚀
- fix: Novo produto não salva sem unidade nem nome (UC-PCAD-31) (#10999) 🚀
- fix: caixa de seleção não zera ao receber valor por código; Bipar não come o clique (#10998) 🚀
- feat: servidor da grade de variação no Novo produto (UC-PCAD-32) (#11094) 🚀
- feat: grade do produto variável no Novo produto (UC-PCAD-32) (#11102) 🚀
- fix: grade da variação com título visível, Enter que leva o cursor e Select controlado [F+C] (#11169) 🚀
- feat: grade do variável com o que o cadastro antigo tem [F+C] (#11265) 🚀
- refactor: apaga a Consulta de Produtos (/products/unificado) e religa os links [F+C] (#11251) 🚀
- fix: a opção do SKU da variação diz o que grava, "SKU + valor da variação" [M+C] (#11285) 🚀
- fix: peças flutuantes da lista abrem dentro do tema, como no protótipo (#11329) 🚀
- design: protótipo da lista alcança a produção na gaveta, nos filtros e no menu (#11361) 🚀
- fix: janelas da lista com a moldura do Modal do DS [W+C] (#11418) 🚀
- fix: Editar produto da lista abre a tela React [W+C] (#11445) 🚀
- feat: Ctrl+K da lista abre as telas do módulo e a busca de produto [W+C] (#11420) 🚀
- feat: "Transferir entre locais" no menu da linha da lista [W+C] (#11426) 🚀
- feat: aviso "Você veio de… / Voltar e usar" na lista [W+C] (#11429) 🚀
- fix: rótulos e textos de exemplo do cadastro iguais ao protótipo [W+C] (#11457) 🚀
- fix: ícones do rodapé do painel com 13px e contador da aba com a altura do protótipo [W+C] (#11456) 🚀
- fix: lista pode usar sessionStorage só para a origem da busca (UC-PIDX-53) [W+C] (#11469) 🚀
- fix: Editar mostra o local com saldo e os Locais do negócio (UC-PEDIT-34) [W+C] (#11466) 🚀
- feat: "Transferir" por local na aba Estoque do painel abre a transferência com produto e origem [W+C] (#11461) 🚀
- fix: Editar mostra "Mercadoria · padrão" quando o contador não decidiu (UC-PEDIT-14) [W+C] (#11468) 🚀
- feat: grade do variável no Editar novo, só as linhas mexidas vão no envio (UC-PEDIT-32) [W+C] (#11459) 🚀
- fix: imagem e folheto numa área de arrastar, como no protótipo [W+C] (#11482) 🚀
- fix: Locais do negócio em etiquetas, como no protótipo [W+C] (#11479) 🚀
- fix: editar variável pela tela antiga não alcança grupo de variação de outra empresa [T0] [W+C] (#11473) 🚀
- fix: pergunta do imposto em duas opções com exemplo, como no protótipo [W+C] (#11463) 🚀
- fix: Editar mostra a descrição da tela antiga sem as tags HTML (UC-PEDIT-33) [W+C] (#11465) 🚀
- fix: blocos, rótulos, caixas e rodapé do cadastro na forma do protótipo [W+C] (#11477) 🚀
- fix: Editar volta a ter "Salvar e adicionar preços por grupo" e "estoque inicial" (UC-PEDIT-35) [W+C] (#11467) 🚀
- fix: cabeçalho fixo do Novo e do Editar usa o fundo da página, não branco [W+C] (#11474) 🚀
- fix: Cadastros de apoio com a tabela, os botões, o drawer e a janela do DS [W+C] (#11484) · `DS` 🚀
- fix: Editar em página inteira segue a chave do Novo (UC-PEDIT-31) [W+C] (#11455) 🚀
- fix: Cadastros — ajustes que a medição em produção achou [W+C] (#11494) 🚀
- feat: Editar mostra a última alteração ao lado do SKU (UC-PEDIT-36) [C] (#11520) 🚀
- fix: SKU digitado repetido é recusado no Novo e no Editar (UC-PCAD-34) [C] (#11525) 🚀
- fix: tabela da Importação na grade do protótipo [F+C] (#11564) 🚀
- fix: bloco da variação do Novo produto igual ao protótipo [M+C] (#11651) 🚀
- fix: botões do rodapé do painel do produto iguais ao protótipo [M+C] (#11648) 🚀
- feat: Preços por grupo na forma do protótipo do Felipe [M+C] (#11657) 🚀
- fix: seletor de tipo em Preços por grupo com 26px e 12px, como o protótipo [M+C] (#11662) 🚀
- fix: "Usar em uma OS" sai também das cópias do protótipo da lista [M+C] (#11774) 🚀
- fix: toolbar, menu de Ações e ícone do cabeçalho como o protótipo da lista [M+C] (#11777) 🚀
- fix: faixa das abas da lista com a linha e as cores do protótipo [M+C] (#11798) 🚀
- fix: nome do produto com prioridade de largura na lista [W+C] (#11986) 🚀
- fix: nome do produto quebra de verdade na lista [W+C] (#11992) 🚀
- fix: em janela baixa o painel de filtros da lista nasce recolhido [W+C] (#12035) 🚀
- fix: cor das linhas das abas dos Cadastros de apoio igual ao protótipo [F+C] (#12277) 🚀
- fix: histórico de estoque no layout das telas do Produto e Voltar ao painel [F+C] (#12280) 🚀
- fix: cabeçalho das tabelas e quadros de leitura do Editar como no protótipo [F+C] (#12295) 🚀
- feat: campos do cadastro para receber os dados do Delphi [M+C] (#12400) 🚀
- feat: tipo do item e origem do Delphi no Editar e no painel [M+C] (#12494) 🚀
- feat: avisos a conferir no painel e filtro na lista [M+C] (#12503) 🚀
- fix: link direto abre o React na ficha, histórico e preços por tabela [CC] (#12696) 🚀
- refactor: F5 de variações, garantias, grupos de preço e importações [CC] (#12690) 🚀
- fix: recusar cadastro de outra empresa ao salvar produto, kit e locais [W+C] (#13240) 🚀
- fix: ficha mostra saldo por local, preços no topo e aba no endereço [W+C] (#13287) 🚀
- fix: recusar preço negativo, sub-SKU repetido e valor que o banco cortaria [W+C] (#13242) 🚀
- fix: filtros recolhidos ocupam uma linha só [W+C] (#13272) 🚀
- fix: meio centavo do preço arredonda para cima, como na conta à mão [M+C] (#13284) 🚀
- fix: duplicar abre a cópia com o SKU em branco, como no Blade [M+C] (#13241) 🚀
- fix: edição em massa recusa vínculo de outra empresa e preço negativo [W+C] (#13247) 🚀
- fix: edição em massa não aumenta mais o preço ao salvar sem mexer [W+C] (#13276) 🚀
- fix: Editar recusa modelo de variação de outra empresa [W+C] (#13253) 🚀
- fix: edição em massa antiga não cria preço zero nem arredonda ao salvar [W+C] (#13281) 🚀
- fix: preço mal formado é recusado em vez de gravado pela metade [M+C] (#13270) 🚀
- fix: preço mal formado na variação é recusado em vez de gravado pela metade [M+C] (#13342) 🚀
- fix: duplicar produto variável traz a grade do original [M+C] (#13344) 🚀
- fix: duplicar produto simples traz os preços do original [M+C] (#13348) 🚀
- fix: Editar produto pela tela nova não apaga mais segunda unidade, loja virtual e estoque mínimo [W+C] (#13439) 🚀
- fix: aba Fiscal sem o CFOP e o CST que a nota não usa [W+C] (#13552) 🚀
- fix: textos que ainda citavam CFOP e imposto fora da tela [W+C] (#13644) 🚀
- feat: EAN ganha campo próprio no cadastro, na nota e na busca [W+L+C] (#13680) 🚀

### sells — 169 (+36 manutenção)
- feat: navegação por teclado no dropdown de produto + 1ª infra de teste de componente (#2029) 🚀
- feat: endereço de entrega 1ª classe consome contact_addresses (US-CRM-078 PR2) (#2104) 🚀 — ⚠️ REVERTIDO por #2107 (líquido 0)
- feat: CTA "Enviar pra faturamento" source-agnostic (gap balcão · Passo-0 Dani) (#2146) 🚀
- feat: adiciona botão de excluir no modal de detalhes da venda (#2167) 🚀
- feat: botão de excluir venda (tela React + fallback blade) (#2168) 🚀
- feat: botão de excluir venda na tela React (Sells/Show) (#2180) 🚀
- feat: botão "Excluir venda" no Sells/Show + paridade de permissão (#2175) 🚀
- fix: data da venda automática (hoje) — venda sem data sumia da consulta (#2208) 🚀
- fix: parsear transaction_date d/m/Y do Inertia (venda sumia da consulta) (#2213) 🚀
- fix: avisar quando a venda é bloqueada (estoque) em vez de falhar silencioso (#2222) 🚀
- feat: confirmar Cancelar quando há venda montada (não perde o carrinho) (#2236) 🚀
- fix: venda bloqueada fica na tela (não perde o carrinho) (#2230) 🚀
- feat: veículo na venda direta de oficina — seletor + cadastro rápido + placa na consulta (ADR 0251) (#2276) 🚀
- fix: valor inflado ×100k — num_uf strippava ponto decimal (incidente prod ROTA LIVRE) (#2279) 🚀
- feat: enviar venda pra oficina + breadcrumb "onde a venda está" (#2299) 🚀
- refactor: breadcrumb oficina read-only + remove botão "Enviar para a oficina" (#2309) 🚀
- design: residual chrome azul 220 → roxo 295 — finaliza Trilho A (modelo único de identidade) (#2425) 🚀
- fix: exibe desconto da venda no drawer (Resumo de valores) (#2932) · `DS` 🚀
- fix: Resumo de valores usa <Inline> — destrava Layout primitives ratchet em main (#2933) 🚀
- fix: tamanho selecionado no popover não era adicionado à venda (#2962) 🚀
- fix: total de itens no card de produtos + desconto antes do pagamento (#2965) 🚀
- feat: link "Caixa do dia" no dropdown Visões (redo #3231, gates corrigidos) (#3234) 🚀
- refactor: pílulas SLA do Vendas → escala canônica --sla-* (ADR 0310) (#3363) 🚀
- feat: restaura menu "Ações" por linha na lista + Devolução (perdido no #1032) [CC] (#3494) 🚀
- feat: US-SELL-054..057 — gaps novos da CAPTERRA-FICHA (Onda 1.1) (#3702) 🚀
- fix: restaura indicador de devolução na lista (setinha de retorno) [CC] (#3734) 🚀
- fix: preserva ordem de bipagem no recibo/romaneio da venda (#4768) 🚀
- fix: liga os 3 testes de Sells que existiam e não rodavam + mata o path fantasma [CC] (#4921) 🚀
- feat: tela Venda V3 paralela em /sells/create-v3 [L+C] (#5356) 🚀
- feat: porta o handoff de design na tela de venda V3 [L+C] (#5514) 🚀
- feat: onda 1 do preview V3 — lançamento do item por modal [L+C] (#5529) 🚀
- feat: fonte de design versionada + onda 2 (entrega e frete · CU-SELL-11) do preview v3 [C] (#5560) 🚀
- feat: onda 3 do preview v3 — parcelas com rateio provado (CU-SELL-09) [C] (#5561) 🚀
- feat: onda 4 do preview v3 — detalhe do item, 7 abas e coerência fiscal [C] (#5562) 🚀
- feat: onda 5 do preview v3 — modelo de comissão de ERP [C] (#5563) 🚀
- feat: onda 6 do preview v3 — colunas do grid (a última) [C] (#5564) 🚀
- feat: consulta de clientes no preview v3 — o extra do handoff [C] (#5579) 🚀
- feat: promove 29 [BACKLOG] a UC-V330..V366 + lane que faz os 70 testes de domínio EXECUTAREM [CC] (#5578) 🚀
- fix: densidade da V3 converge na caixa do protótipo (34,19px) [C] (#5613) 🚀
- fix: onda A1 do preview V3 — a lupa que faltava e a aba certa por botão [L+C] (#5618) 🚀
- fix: detalhe do item vira drawer lateral, como a âncora manda [L+C] (#5734) · `DS` 🚀
- fix: parcelas viram drawer de verdade + cabeçalho da âncora [L+C] (#5740) · `DS` 🚀
- fix: recibo e orçamento imprimiam um CNPJ inventado como se fosse da empresa [C] (#5773) 🚀
- feat: a lista de parcelas conta a história certa — vazio, conta e data do recebimento [L+C] (#5782) 🚀
- feat: editor de parcela — o que [L] usava no original e sumiu na V3 [L+C] (#5804) 🚀
- fix: parcelas ganham as seções nomeadas do protótipo [L+C] (#5808) 🚀
- fix: sentinela de redação vazou pro placeholder da tela de venda [C] (#5798) 🚀
- fix: fidelidade do drawer de parcelas ao protótipo + conserta a coluna Conta que eu quebrei [L+C] (#5879) · `DS` 🚀
- fix: campo Valor do editor de parcela usa MoneyInput — desfaz uma decisão errada minha [L+C] (#5883) 🚀
- feat: onda D1 — casca do drawer de detalhe ganha os selos do rodapé [L+C] (#5927) · `DS` 🚀
- fix: devolução exige lastro — trava no serviço + contrato + inventário Blade [C] (#5928) 🚀
- feat: onda D2 — aba Geral ganha as 3 seções do protótipo [L+C] (#6026) 🚀
- fix: fechar o diálogo de rascunho apagava a venda montada, e o 503 do deploy tirava a operadora da tela [C] (#6309) 🚀
- feat: as 4 abas do drawer de item que o porte deixou pela metade [C] (#6360) · `DS` 🚀
- feat: destrava o tema escuro das 5 paletas --vd-* órfãs do Sells [C] (#6718) 🚀
- fix: banner SCOPED-OK vira comentário e o bloco de tokens .sells-cowork fica inerte de propósito [C] (#7975) 🚀
- fix: PDV React grava venda de reparo como reparo (tipo de venda, onda 1) [CL] (#8412) 🚀
- fix: edição de venda abre o Blade (que salva) enquanto a tela React não salva — paliativo [CL] (#8452) 🚀
- fix: PDV React aplica o preço do grupo ao adicionar produto [CL] (#8455) 🚀
- fix: edição React salva pelo SellPosController e salvar sem mexer não muda o valor (UC-SEDIT-09) [CL] (#8503) 🚀
- fix: remove o paliativo da edição — navegação React abre a tela React (UC-SEDIT-08) (#8506) 🚀
- fix: preço de grupo percentual 0 cai no preço base, como no Blade [CL] (#8507) 🚀
- fix: filtro de período até um dia inclui as vendas do dia inteiro [CL] (#8502) 🚀
- feat: filtro is_direct_sale para a Lista de POS [CL] (#8488) 🚀
- feat: editShipping responde JSON pro drawer de Remessas — backend da thread 02 [CL] (#8491) · `DS` 🚀
- fix: alerta "Cliente vencido" do Sells/Edit mostra a dívida no valor certo [CL] (#8546) 🚀
- feat: Lista de POS em React — Sells/Pos/Index [CL] (#8490) 🚀
- feat: seção Reparo no PDV React — aparelho e atendimento na venda de reparo (onda 2) [CL] (#8426) 🚀
- feat: checklist pré-reparo, senha/padrão e modelos filtrados na venda de reparo (onda 3) [CL] (#8439) 🚀
- feat: tela Remessas em React — lista PT-01 + drawer PT-02 (thread 02) [CL] (#8493) · `DS` 🚀
- feat: venda de reparo aberta a partir da OS — peças, cliente e aparelho (UC-S06) [CL] (#8447) 🚀
- feat: edição da venda de reparo mostra e salva a seção Reparo (UC-SEDIT-12) (#8578) 🚀
- feat: flags de cutover MWART por empresa nas telas React de Vendas (#8630) 🚀
- fix: split e comissionado da venda passam a ser auditados [CL] (#8811) 🚀
- feat: converter cotação em venda pela Page de Cotações (Q3 venda-menu) [CL] (#8843) 🚀
- feat: Rascunhos, Cotações e Assinaturas abrem React pelo menu — cutover-menu thread 02 [CL] (#9093) 🚀
- feat: rascunhos viram pílula da consulta de vendas, com ações da venda (#9573) 🚀
- fix: TS2345 em Sells/Index — lista de pílulas tipada como PillKey[] (#9575) 🚀
- feat: termômetro de acesso da proposta e retorno de 48 h (US-SELL-070 · UC-FLX-04) (#9631) 🚀
- feat: pesquisa de satisfação depois da entrega (US-SELL-071 · UC-FLX-25) (#9637) 🚀
- feat: volumes no protocolo de entrega do app (US-SELL-073 · UC-FLX-23) (#9658) 🚀
- feat: totais do filtro abaixo da lista de vendas (US-SELL-017 · UC-SIDX-06) [M+C] (#9672) 🚀
- feat: orçamento mostra se o cliente abriu a proposta (UC-FLX-04) (#9713) 🚀
- feat: entrega prevista ao converter cotação e data prometida no detalhe [W+C] (#9702) 🚀
- feat: liga a pesquisa depois da entrega nas configurações e mostra a nota na venda (#9708) 🚀
- feat: detalhe da venda mostra o protocolo de entrega do app (UC-FLX-23) [W+C] (#9709) 🚀
- feat: venda com nota ou pagamento trava itens e valores (US-SELL-072) (#9655) 🚀
- feat: cancelar a venda devolve o estoque, vira cancelled e cancela o título [W+C] (#9911) 🚀
- feat: vale-troca — devolução vira saldo de Adiantamento do cliente [W+C] (#9867) 🚀
- fix: cobrança da venda leva o saldo em aberto e não duplica [W+C] (#9819) 🚀
- feat: resgate de pontos de fidelidade no caixa React, com conferência no servidor [W+C] (#10051) 🚀
- feat: link para o cliente aprovar o orçamento — fatia 1 (US-SELL-074) (#9988) 🚀
- feat: duplicar guarda a venda de origem na cópia [W+C] (#10164) 🚀
- feat: lista e drawer mostram de qual venda a cópia veio + Duplicar [W+C] (#10175) · `DS` 🚀
- feat: o rascunho duplicado mostra no topo de qual venda veio (P-035) (#10190) 🚀
- feat: venda marcada como bonificação (P-154 parte 1) (#10177) 🚀
- feat: o sinal e o prazo do cliente preenchem a venda (P-026) (#10195) 🚀
- feat: lista mostra devolução parcial "2 de 3" ou "Devolvida" (P-032) (#10193) 🚀
- fix: a venda bonificada aparece na lista, no drawer e no lote (P-154) (#10199) · `DS` 🚀
- fix: linha de pedido e linha de venda de outra empresa não entram na venda (#10203) 🚀
- fix: Venda V3 só mostra o aviso de preview quando não grava (#10247) 🚀
- fix: devolução abre por visita Inertia e cai no React (#10251) 🚀
- fix: devolução React igual ao protótipo na tabela e no aviso (#10258) 🚀
- feat: devolução mostra antes de salvar quanto abate e quanto vira crédito (#10254) 🚀
- fix: venda e orçamento da V3 nascem no pipeline FSM (#10255) 🚀
- feat: flag por empresa para a virada da devolução para o React (F5) (#10256) 🚀
- feat: venda e orçamento duplicados saem com o preço da tabela de hoje do cliente (D-05) [F+C] (#10297) 🚀
- style: cabeçalho do /sells igual ao protótipo medido (#10373) 🚀
- style: PDV balcão do protótipo segue o tema pelos tokens do DS (#10374) 🚀
- style: tema escuro da Caixa, Comissões e Relatórios pelos tokens do DS (#10368) 🚀
- perf: agregações do dia da Caixa deferidas (#10366) 🚀
- style: cabeçalho da Caixa igual ao protótipo medido (#10367) 🚀
- feat: pílulas Faturada e Cancelada filtram no servidor (UC-SIDX-07) [W+C] (#10382) 🚀
- feat: lista de vendas segue o layout do protótipo nas pílulas, controles e KPIs [W+C] (#10383) 🚀
- fix: excluir cotação com quotation.delete e avisar recusa na lista de vendas [F] (#10844) 🚀
- fix: desconto no razão só aceita contato da empresa da sessão (#10904) 🚀
- fix: layout de nota e produtos em destaque restritos à empresa da sessão (#10906) 🚀
- fix: token do link público da venda com fonte criptográfica + rotação (#10902) 🚀
- feat: escolher a natureza de operação ao emitir a NF-e (onda 5b) [F+C] (#10938) 🚀
- feat: smoke diário acusa ROTA LIVRE sem venda em 5 dias e informa o Ponto da WR2 (#10926) 🚀
- fix: kit não tem estoque próprio, a venda segue os componentes (D-30, UC-PIDX-50) [F+C] (#10953) 🚀
- feat: item Nova venda (V3) no menu Vendas [W+C] (#11235) 🚀
- fix: número da venda legível e avatar do vendedor com as cores do protótipo [F+C] (#11293) 🚀
- fix: tabela de vendas alinhada aos KPIs e linhas com as medidas do protótipo [F+C] (#11294) 🚀
- fix: barra do PIX hoje e coluna própria para as ações da venda, como no protótipo [F+C] (#11295) 🚀
- fix: busca ⌘K no cabeçalho, campo de busca na lista e Visão como no protótipo [F+C] (#11298) 🚀
- feat: botão "Emitir NF-e de devolução" no registro da devolução, atrás de flag [W+C] (#11378) 🚀
- feat: "+ Nova devolução" abre a escolha da venda (protótipo Devolução V3) (#11413) 🚀
- feat: mesma barra de abas em todas as telas de Vendas [W+C] (#11421) 🚀
- feat: Nova devolução escolhe a venda com um clique e junta vendas do mesmo cliente [W+C] (#11427) 🚀
- feat: registro da devolução no layout do protótipo Devolução V3 [W+C] (#11428) 🚀
- feat: devolução sem nota no layout do protótipo + "volta agora" (item 4) [W+C] (#11446) 🚀
- feat: Nova venda procura produto na lista em outra aba [W+C] (#11434) 🚀
- fix: lista de vendas segue o protótipo em 5 pontos de CSS [W+C] (#11505) 🚀
- feat: lista de vendas com a barra do módulo e o subtítulo de hoje [W+C] (#11521) 🚀
- feat: botão Colunas na lista de vendas [W+C] (#11532) 🚀
- feat: lista de vendas abre na visão Hoje para quem nunca escolheu [W+C] (#11526) 🚀
- fix: renomeia colunasPadrao da Venda V3 para colunasPadraoDoGrid [F+C] (#11559) 🚀
- feat: tabela da Nova devolução na tipografia do protótipo V3 [F+C] (#11625) 🚀
- fix: Nova devolução com nome do cliente e botão em peso 600, como o protótipo [M+C] (#11635) 🚀
- feat: venda abre com cliente e produto do link — US-SELL-080 (Fisio A2) (#11666) 🚀
- feat: usabilidade das listas e da venda — estados PT-01, ordenação, atalhos e confirmações do DS (#12027) 🚀
- feat: venda e lista de vendas rumo a 97,5 — pagar o restante com 1 clique, gaveta e tabela acessíveis (#12051) 🚀
- fix: arredonda restante a 2 casas ao adicionar pagamento (#12054) 🚀
- fix: venda a prazo em dias não dá mais 500 ao salvar [W+C] (#12167) 🚀
- fix: cancelar a venda cancela no banco a cobrança aberta dela (UC-VCAN-17/18) (#12260) 🚀
- fix: Assinaturas — data trocada, "NaN dias", chip vazio gigante e linha sem id [L+C] (#12264) 🚀
- fix: recibo impresso usa CSS versionado em vez de arquivo que só existe no servidor (#12486) 🚀
- feat: painel Etapa do protótipo e trilha de etapas no endpoint [L+C] (#12508) 🚀
- feat: o Salvar da venda confere o total que a Jana mostrou (#12604) 🚀
- feat: a edição da venda abre com a quantidade que a Jana preencheu (#12605) 🚀
- fix: edição React guarda a unidade da linha vendida em caixa (#12631) 🚀
- fix: edição React mantém as peças do kit e os adicionais (#12633) 🚀
- fix: link direto e F5 de /sells/{id} e /sells/{id}/edit abrem o React [W+C] (#12691) 🚀
- refactor: apaga as Blades de nova venda, V2 React sempre [W+C] (#12682) 🚀
- fix: lista de Vendas no DS — filtro de data em chip, fiscal, Faturada e prazo por extenso [L+C] (#12726) 🚀
- fix: checklist da nota na aba Fiscal da gaveta da venda [L+C] (#12737) 🚀
- feat: abas do Detalhes do item com a gravação ligada [L+C] (#12799) 🚀
- fix: filtro Cliente de Remessas busca no servidor e não trava a tela [L+C] (#12796) 🚀
- fix: "hoje" nas telas de venda é o dia de Brasília, também depois das 21h [F+C] (#12850) 🚀
- fix: auditoria acusa o desconto % da venda gravado como milhar (espera o sim do Wagner) [M+C] (#13328) 🚀
- fix: salvar a edição de venda paga não apaga mais o pagamento (#13420) 🚀
- fix: Editar venda não apaga mais o que a tela não mostra, e o orçamento continua orçamento [W+C] (#13446) 🚀
- fix: duas vendas no mesmo instante não saem com o mesmo número [W+C] (#13461) 🚀
- fix: a venda que vem da OS mostra tudo o que soma no total [W+C] (#13452) 🚀
- feat: ICMS-ST aparece e entra no total da venda [W+C] (#13547) 🚀
- fix: "Adicionar" em pedidos de venda grava pedido, e não venda [W+C] (#13629) 🚀
- feat: Consultar produto (F3) da Venda V3 completo, no lugar do "Procurar na lista" [L+C] (#13648) 🚀
- fix: dois caixas gravando no mesmo instante não perdem a venda [W+C] (#13662) 🚀

### fiscal — 126 (+63 manutenção)
- feat: FiscalStatusBadge unificado (NFC-e/NF-e/NFS-e) (#2130) 🚀
- refactor: controles nativos -> DS (Select/Checkbox/RadioGroup) — 14 ds/* -> 0 [CC] (#3407) 🚀
- feat: US-FISCAL-022 health-check proativo do certificado A1 [CC] (#3775) 🚀
- refactor: abas Config/DF-e por rota na barra canônica PageHeaderTabs (Onda 3) [CC] (#4287) · `DS` 🚀
- fix: Sped fecha a G-2 com 10 UC e revoga o guard que era verde por nome [CC] (#4878) 🚀
- fix: Nfe ganha contrato REAL das regras e sai de 0 testes executando [CC] (#4883) 🚀
- feat: contrato de tela das 7 telas — copy literal sob gate [C] (#6513) 🚀
- feat: acento --fis sai de hue 30 para o roxo canonico do DS [C] (#6516) 🚀
- feat: Nfe troca fx-btn/fx-chip/fx-search pelas primitivas do DS [C] (#6517) 🚀
- feat: Nfse + Sped trocam fx-* pelas primitivas do DS (leva 2) [C] (#6530) 🚀
- feat: CU-FISC-16 — a lista do cockpit passa a servir DADO REAL [C] (#6541) 🚀
- feat: Dfe + Eventos trocam fx-* pelas primitivas do DS (leva 3) [C] (#6531) 🚀
- feat: Cockpit + Config trocam fx-* pelas primitivas do DS (leva 4) [C] (#6532) 🚀
- hotfix: cockpit serve `notas` E `notasMock` — prod com tela preta [C] (#6559) 🚀
- feat: os 8 _components trocam os 32 fx-btn pelas primitivas do DS (leva 5) [C] (#6534) 🚀
- feat: ligar/desligar contingência pela tela — US-NFE-006 fase 6 (UI) [C] (#6567) 🚀
- feat: a lista de NF-e vira operável por teclado — linha focável, não botão [C] (#6707) 🚀
- feat: regua de geracao do SPED com 4 checagens + golden file do EFD-ICMS/IPI [C] (#6708) 🚀
- feat: export CSV da timeline de Eventos, escopado por business [C] (#6704) 🚀
- feat: a fila de alertas do cockpit passa a ser desenhada [C] (#6705) 🚀
- fix: 13 ícones decorativos saem da árvore de acessibilidade (UC-FNFE-11) [C] (#6713) 🚀
- feat: destrava o tema escuro — 24 superfícies cruas viram token e nasce o bloco dark [C] (#6712) 🚀
- feat: Onda 3 — o cockpit serve uma PÁGINA da lista, e filtrar volta à 1ª [C] (#6711) 🚀
- fix: cockpit passa a alertar certificado A1 JÁ VENCIDO — o `> 0` calava o pior estado [C] (#6722) 🚀
- feat: a lista do cockpit vira operável por teclado — linha focável, não botão [C] (#6719) 🚀
- feat: o cockpit passa a dizer o que é leitura real e o que é demonstração [C] (#6733) 🚀
- feat: as 4 abas do protótipo e o card "Envio de documentos" (A5, PR 1/3) (#6725) 🚀
- feat: SPED mostra a régua na página e o que sabe do arquivo [C] (#6723) 🚀
- fix: a lista de NF-e mostrava "— · —" e ensinava duas teclas mortas [C] (#6731) 🚀
- feat: gate próprio `fiscal.config.ambiente`, recusado no servidor (A5, PR 2/3) (#6730) 🚀
- feat: "Débitos conhecidos desta tela" nas 7 telas — a lista é DERIVADA dos casos.md [C] (#6729) · `DS` 🚀
- feat: bloco "Decisão [W] pendente" — mesma fonte do A6, bloco próprio [C] (#6739) 🚀
- feat: o bypass de superadmin no SPED deixa de ser silencioso [C] (#6728) 🚀
- feat: troca de ambiente exige destino digitado, motivo e vira evento (A5, PR 3/3) (#6738) 🚀
- feat: a densidade da tabela vira preferência do operador nas 3 telas de notas (UC-FNFE-14 · UC-FNFSE-05) [C] (#6736) 🚀
- feat: prévia do SPED mostra o layout de um arquivo de referência [C] (#6741) 🚀
- fix: a pílula SEFAZ dizia "Status" — e traduzia 5 códigos errado [C] (#6726) 🚀
- fix: as 4 acoes de manifestar DF-e nao manifestavam nada — TypeError engolido pelo catch [C] (#6727) 🚀
- feat: as sparklines do cockpit passam a ser DESENHADAS (3 KPIs · UC-FCKP-12) [C] (#6732) 🚀
- feat: manifestacao DF-e em lote com falha parcial NOMEADA — e o botao inerte sai da tela [C] (#6740) 🚀
- fix: o teste de procedência reprovava na FORMA — a mensagem virava needle do toContain [C] (#6816) 🚀
- fix: as 7 abas voltam aos rótulos e à ordem do protótipo [C] (#7110) 🚀
- feat: cadastro do contador e papel Contador em /fiscal/config — thread 15c [CL] (#9018) 🚀
- feat: NF-e de devolução ganha rota, com permissão e na empresa da sessão (R-NFE-039) [W+C] (#9851) 🚀
- feat: cancelar NF-e pergunta se cancela a venda junto — backend (R-NFE-044) [W+C] (#9909) 🚀
- fix: SPED EFD-ICMS/IPI com os 10 blocos e COD_VER do leiaute (US-FISCAL-028 fatia 1) (#9985) 🚀
- feat: apuração do DAS pelo Anexo, só cálculo (US-FISCAL-030 fatia 1) [W+C] (#10021) 🚀
- feat: tela de apuração do DAS atrás da flag por empresa useV2FiscalDas (US-FISCAL-030 fatia 2) (#10268) 🚀
- fix: Manifesto DF-e ganha teste de prazo, chips e busca — e a busca por nome para de trazer tudo [C] (#10378) 🚀
- fix: fallback do CNPJ titular no Config lia a chave errada (D12) (#10407) 🚀
- fix: cache do cockpit cai em cancelamento, inutilização, DF-e e certificado (D14) (#10450) 🚀
- fix: item do menu só aparece para quem a rota aceita (lote 1.2) (#10416) 🚀
- fix: erro técnico não aparece mais na mensagem ao usuário (lote 1.4) (#10462) 🚀
- fix: cert-health-check respeita fiscal.cert_health_check_alert_days (D13) (#10421) 🚀
- fix: cockpit recusa sem empresa na sessão e filtra a empresa nas consultas (D15) (#10480) 🚀
- fix: busca e eventos pedem a permissão da tela dona do dado (lote 1.3) (#10439) 🚀
- feat: rotas exigem o pacote fiscal_module e CheckUserLogin (lote 1.1) (#10404) 🚀
- fix: habilitar-business --dry-run não quebra sem as fiscal.* (#10530) 🚀
- feat: tira o card de baixa por incobrabilidade do Cockpit (B10) (#10571) 🚀
- fix: cabeçalho do download SPED declara o COD_VER do período (#10645) 🚀
- feat: atalho para as Naturezas de operação no topo do /fiscal [F+C] (#10942) 🚀
- feat: item "Tributação" no menu Fiscal (#11099) 🚀
- feat: tela do ambiente e do prestador da NFS-e em /fiscal/config [W+C] (#11138) 🚀
- feat: aba Séries com as séries reais da empresa [W+C] (#11187) 🚀
- feat: aba Histórico do DF-e com as manifestações reais [W+C] (#11197) 🚀
- feat: envio automático do DANFE escolhido por empresa [W+C] (#11218) 🚀
- feat: barra de lote do Painel baixa XMLs, DANFEs e reenvia e-mail [W] (#11331) 🚀
- fix: Cockpit na forma do protótipo — título, colunas da tabela e débitos [W] (#11363) 🚀
- fix: NF-e e SPED na forma do protótipo [W] (#11392) 🚀
- feat: NF-e de devolução a partir da devolução de venda registrada, atrás de flag [W+C] (#11374) 🚀
- fix: Eventos na forma do protótipo [W] (#11399) 🚀
- fix: NFS-e, DF-e e Config na forma do protótipo [W] (#11397) 🚀
- fix: faixa de KPIs na forma do protótipo [W+C] (#11547) 🚀
- fix: tokens de cor do Fiscal com os valores do protótipo [W+C] (#11544) 🚀
- fix: busca, filtros, densidade e visões salvas [W+C] (#11548) 🚀
- fix: tabela e pílulas de status e prazo [W+C] (#11549) 🚀
- fix: abas do módulo como a TabBar do protótipo [W+C] (#11546) 🚀
- fix: cabeçalho e espaçamento da página [W+C] (#11545) 🚀
- fix: gaveta da nota na forma do protótipo [W+C] (#11550) 🚀
- fix: gaveta da NF-e na forma do protótipo [M+C] (#11653) 🚀
- fix: chips de filtro e avisos no tamanho do protótipo [M+C] (#11741) 🚀
- fix: linha clicada e lupa da busca como no protótipo [M+C] (#11770) 🚀
- fix: régua da competência no SPED sem texto vermelho, como no protótipo [M+C] (#11771) 🚀
- fix: botões do contador e do envio no tamanho do protótipo [M+C] (#11775) 🚀
- fix: caixa "Todos os tipos" da NF-e com a largura do conteúdo [M+C] (#11768) 🚀
- fix: chip de filtro ativo com fundo roxo-claro também no tema escuro [M+C] (#11796) 🚀
- feat: NFS-e com XML e PDF na linha, sem Emitir no topo [M+C] (#11810) 🚀
- fix: período dos Eventos com os rótulos do protótipo [M+C] (#11807) 🚀
- fix: roxo do Fiscal clareia no escuro e barra de lote na forma do protótipo [M+C] (#11801) 🚀
- fix: texto legível no aviso e no flash dos atalhos, nos dois temas [M+C] (#11830) 🚀
- feat: aba Eventos mostra as faixas inutilizadas [W+C] (#11909) 🚀
- fix: XML, PDF e retransmitir da linha em Notas fiscais ligados às rotas [M+C] (#11829) 🚀
- feat: sem "Emitir" no Fiscal — NF-e e NFC-e só pelas vendas [M+C] (#11882) 🚀
- feat: Apuração do DAS no menu do Fiscal [W] (#11934) 🚀
- fix: Tributação vira aba do painel Fiscal, com o shell das outras telas [F+C] (#12199) 🚀
- fix: barra de abas do Fiscal segue o modelo da Fabricação [F+C] (#12207) 🚀
- fix: cabeçalho e barra de abas na largura toda, como na Fabricação [F+C] (#12298) 🚀
- fix: Carta de correção, Cancelar, Retransmitir e downloads na gaveta da aba Notas fiscais [F+C] (#12299) 🚀
- fix: gaveta da NFS-e na forma do protótipo, aberta também pela aba NFS-e [F+C] (#12418) 🚀
- fix: barra de abas não sobrepõe mais o subtítulo do cabeçalho [F+C] (#12483) 🚀
- fix: gaveta da NF-e sem caixa vermelha na autorizada e selo na forma do protótipo [F+C] (#12499) 🚀
- feat: Itens, Eventos SEFAZ e Auditoria na gaveta da NF-e [F+C] (#12644) 🚀
- feat: paginação da lista de NF-e na forma do protótipo [F+C] (#12709) 🚀
- feat: filtros da lista de NF-e na forma do protótipo [F+C] (#12680) 🚀
- feat: busca da lista de NF-e acha por cliente e CNPJ [F+C] (#12712) 🚀
- feat: "Jana sugere" da NF-e pela tabela oficial da SEFAZ, com aviso ao cliente [F+C] (#12803) 🚀
- fix: card NFS-e com a série antiga "RPS" abre com "1" e salva [W+C] (#12870) 🚀
- feat: "Jana sugere" explica os códigos 709, 716 e 781 da SEFAZ [F+C] (#12881) 🚀
- feat: botões Eventos e Enviar p/ contabilidade na lista de NF-e [F+C] (#12753) 🚀
- feat: aba Apuração do DAS na barra do Fiscal e no protótipo [W+C] (#12898) 🚀
- fix: nota cancelada ou inutilizada mostra a própria situação na lista de NF-e [F+C] (#12920) 🚀
- feat: aba MDF-e · CT-e na barra, só onde a tela está ligada [W+C] (#12919) 🚀
- fix: nota trocada por outra aparece como Substituída, e o topo não diz mais "no mês" [F+C] (#13295) 🚀
- fix: gaveta da NF-e baixa XML e DANFE, e as janelas abrem na frente dela [W+C] (#13271) 🚀
- refactor: as nove telas mantêm o menu montado ao trocar de página [W+C] (#13277) 🚀
- feat: seção Cobrança na gaveta da nota, com o título da venda no Financeiro [F+C] (#12972) 🚀
- fix: topo da gaveta rolada segue o tema escuro [F+C] (#13335) 🚀
- fix: nota de teste fica fora do pacote do contador [F+C] (#13346) 🚀
- feat: lote de NF-e de verdade, notas de teste na SEFAZ e o que faltava do fiscal (#13424) 🚀
- feat: SPED das notas, MDF-e, CT-e e o que falta da média e da grande, desligado por empresa [W+C] (#13447) 🚀
- fix: o quadro interno das telas aparece só ao superadmin (#13477) 🚀
- feat: a empresa preenche os próprios dados que saem na nota (#13480) 🚀
- fix: código da cidade na nota é sempre do estado (#13491) 🚀
- fix: CNPJ preso por qualquer nota, regime e estado da loja sem mudança calada (#13486) 🚀
- fix: pedido do cliente na venda, mês certo no painel e textos das telas (#13499) 🚀
- feat: saldo de estoque no SPED, K200 e K280, desligado por empresa [W+C] (#13570) 🚀

### ponto — 126 (+53 manutenção)
- refactor: cor/raio cru -> token DS nos cards do dashboard (ds/* 11 -> 6) [CC] (#3397) 🚀
- fix: Dashboard embrulha props deferidas em <Deferred> — first render crashava [CC] (#3862) 🚀
- fix: 5 telas embrulham props deferidas em <Deferred> — first render crashava [CC] (#3866) 🚀
- perf: D-14 partial reload — only: nos filtros/paginação [CC] (#3895) 🚀
- feat: B7-cobertura — 7 telas com trio + 5 achados de produto [C] (#5191) 🚀
- fix: ledger de banco de horas aceitava save() — append-only tinha buraco [C] (#5225) 🚀
- fix: as 2 telas que não persistiam — intercorrência e escala [C] (#5231) 🚀
- fix: 5 atributos fantasma — controllers liam campo que o modelo não tem [C] (#5228) 🚀
- fix: importação AFD exigia permissão inexistente + authorize era fail-OPEN (#5382) 🚀
- fix: botao primary renderizava sem estilo em 4 telas [C] (#5441) 🚀
- feat: F3 do Painel — contrato `ponto-painel` fecha verde [C] (#6114) 🚀
- feat: F3 do Espelho — `ponto-espelho` fecha, e o gate inteiro vira verde [C] (#6115) 🚀
- fix: SCOPE declarava prefixo e permission que não existem — corrige com a medição junto [C] (#6159) 🚀
- feat: aplica o Painel do protótipo — legendas, navegação, NSR, Estado e o rodapé legal [C] (#6160) 🚀
- feat: ratchet da lane (25→9 fora), conserta @dataProvider morto e pluga um guard órfão (#6162) 🚀
- fix: os 9 vermelhos eram testes envelhecidos fora de lane — 25→0 fora, 42 ids de UC→0 (#6168) 🚀
- fix: paleta crua do Espelho vira token semântico — e o nome do tom para de convidar azul [C] (#6362) 🚀
- fix: a faixa de presença dizia "atrasado" por um 08:15 hardcoded — agora lê a escala [C] (#6381) 🚀
- feat: o ponto interno não coleta biometria — selfie removida do REP-P [C] (#6393) 🚀
- feat: Espelho — divergência para de ser só cor, e o dia-a-dia cabe no telefone [C] (#6407) 🚀
- fix: o único botão habilitado do catálogo de relatórios levava a um 501 [C] (#6411) 🚀
- feat: a edição de intercorrência sai do Blade — a última tela AdminLTE viva do módulo [C] (#6412) 🚀
- fix: título de seção usa o token do DS — o app tinha 16px onde o design manda 12,5 [C] (#6431) 🚀
- fix: os 4 UC-APROV eram provados por um teste do Forja — prefixo próprio + 7 UC no título do it() [C] (#6785) 🚀
- fix: a lane flaky era o Gate::before, nao o `first()` sem ordem [C] (#6788) 🚀
- fix: a busca de colaboradores agrupa o OR — o filtro do controller volta a valer [C] (#6842) 🚀
- fix: tira o assert que NÃO discrimina de 2 casos — e registra a classe [C] (#6846) · `DS` 🚀
- feat: licença aprovada abona o dia e sinaliza a batida — HRM-O6 PR-7 [C] (#6891) 🚀
- feat: remover escala entra na UI, e o servidor recusa escala em uso [C] (#7278) 🚀
- feat: lista de colaboradores redige CPF e PIS — aplica D-COLAB-CPF [C] (#7277) 🚀
- feat: ponto_competencias append-only — fechamento PR 1/2 (thread 04) [CL] (#7985) 🚀
- feat: FechamentoService — pré-checagem + fechar (thread 04, PR 2) [CL] (#7993) 🚀
- fix: importador AFD passa a ler o leiaute da Portaria 671/2021 [C] (#7992) 🚀
- feat: ConformidadeService — 6 verificações CLT da competência, só leitura (thread 05, PR 1/2) (#7988) 🚀
- feat: POST /ponto/fechamento + permissão ponto.fechar (thread 04, PR 3) [CL] (#7996) 🚀
- feat: tela /ponto/conformidade — painel CLT só leitura (thread 05, PR 2/3) (#7994) 🚀
- feat: tela Fechamento + charter + casos + contrato ponto-fechamento (thread 04, PR 5) [CL] (#7998) · `DS` 🚀
- feat: GET /ponto/fechamento + menu + recibo _saida-04 (thread 04, PR 6) [CL] (#7999) 🚀
- fix: SCOPE.md declara ConformidadeController e FechamentoController [C] (#8021) 🚀
- fix: Conformidade distingue sem colaborador / sem apuração / apurado (#8013) 🚀
- fix: cabeçalho e trailer do AFD 1510 lidos nas posições do Anexo I [C] (#8011) 🚀
- feat: AFD 671 confere CRC-16 e hash SHA-256 e registra aviso, sem rejeitar [C] (#8024) 🚀
- fix: AFD 1510 casa o PIS pelos dígitos, sem zero à esquerda nem máscara [C] (#8036) 🚀
- fix: PIS não cadastrado vai mascarado para o log da importação AFD [C] (#8047) 🚀
- fix: tela de nova intercorrência para de prometer envio ao RH ao salvar [CL] (#8076) 🚀
- fix: Configurações lê as chaves reais do config (13 eram fantasma) [CL] (#8078) 🚀
- fix: confirmação de remover escala e de aprovar em lote usa o diálogo do DS [CL] (#8079) 🚀
- feat: data-contract na lista e no form de Colaboradores [CL] (#8090) 🚀
- feat: data-contract nas telas de Importações [CL] (#8091) 🚀
- feat: data-contract nas listas de Intercorrências e Banco de Horas [CL] (#8088) 🚀
- feat: data-contract nos cards de Configurações e REPs [CL] (#8096) 🚀
- fix: painel para de afirmar que assina marcações [CL] (#8101) 🚀
- fix: extrato de banco de horas ganha navegação de página [CL] (#8077) 🚀
- feat: extrato de banco de horas na forma do detalhe do protótipo [CL] (#8113) 🚀
- feat: data-contract na fila de Aprovações — thread 17 PR-2 [CL] (#8114) 🚀
- feat: Escalas/Index na forma do protótipo — barra, lista e nota [CL] (#8115) 🚀
- fix: last_run do casos de Aprovações após o data-contract do #8114 [C] (#8122) · `DS` 🚀
- feat: âncoras do extrato de banco de horas no map — thread 17 PR-2b [CL] (#8119) 🚀
- fix: item Ponto da sidebar segue o protótipo — link direto, 1º do grupo RH [CL] (#8116) · `DS` 🚀
- feat: amostra de erros no detalhe da importação — UC-IMPSH-06 [CL] (#8124) 🚀
- feat: filtro "Sem PIS cadastrado" em Colaboradores — UC-COLIDX-04 [CL] (#8121) 🚀
- fix: extrato de banco de horas com as medidas do render do protótipo [CL] (#8126) 🚀
- feat: renomeia os 2 ids feios nos dois lados — thread 17 PR-5 [CL] (#8120) 🚀
- feat: comprovante anexado na intercorrência — UC-INTCRE-04 [CL] (#8128) 🚀
- feat: REP-P marcar/hoje/saldo saem do 501 — thread 06 PR-1a [CL] (#8130) 🚀
- fix: botão "Painel do ponto" sem o "+" de criação [CL] (#8141) 🚀
- feat: header de módulo e 12 abas do protótipo em todas as telas do Ponto (W9) [CL] (#8118) 🚀
- fix: GET /ponto/escalas/{id} dá 405, não 500 — resource sem show [CL] (#8145) 🚀
- fix: faixa de abas não empurra a página pra rolagem horizontal [CL] (#8152) 🚀
- fix: last_run de 6 telas após o header de módulo do #8118 [C] (#8154) 🚀
- fix: id fora do formato dá 404, não 500 — whereNumber/whereUuid nas rotas de id [CL] (#8143) 🚀
- feat: NSR do REP-P sequencial por colaborador [CL] (#8160) 🚀
- feat: contagens nas abas do header de módulo, como o protótipo (W9) [CL] (#8123) 🚀
- feat: hash do REP-P encadeado por colaborador [CL] (#8162) 🚀
- fix: pílulas do Escalas sólidas como no protótipo [CL] (#8166) 🚀
- feat: motivo da anulação de marcação guardado em texto [CL] (#8170) 🚀
- fix: rótulos do Ponto traduzidos em qualquer idioma do app [CL] (#8181) 🚀
- feat: anulação REP-P entra na sequência e na cadeia do colaborador [CL] (#8165) 🚀
- feat: tela REP-P no celular + aba REP-P (celular) — thread 06 PR-2a [CL] (#8156) 🚀
- fix: tela REP-P com nota legível, largura das outras telas e header completo [CL] (#8188) 🚀
- feat: REP-P — Meu espelho e Justificar — thread 06 PR-2b [CL] (#8157) 🚀
- feat: recupera #8158 + #8159 para o main — contrato REP-P e fila do gestor [CL] (#8192) 🚀
- feat: Painel — tiles KPI em variant=filter + contagem da fila no badge (thread 13) [CL] (#8204) 🚀
- feat: Aprovações 15a — KPI-filtro e barra Estado·Tipo·Prioridade do protótipo [CL] (#8205) 🚀
- feat: Espelho/Index na forma do protótipo — Toolbar e lista densa [CL] (#8210) 🚀
- feat: Aprovações 15b — fila como widget do protótipo, tabela densa e rodapé legal [CL] (#8216) 🚀
- feat: AFD do REP-P por colaborador; AFDT sai do catálogo [CL] (#8224) 🚀
- feat: grava o NSR original do AFD na marcação importada [CL] (#8232) 🚀
- feat: AEJ do empregador no leiaute 002, lendo a apuração, com falha fechada [CL] (#8242) 🚀
- feat: páginas públicas do app de ponto — privacidade e exclusão de dados (#8416) 🚀
- fix: US-PONTO-001 deixa de dizer que o comprovante foi entregue [CL] (#8420) 🚀
- feat: assetlinks.json e apple-app-site-association do app de ponto via env (#8419) 🚀
- feat: registro do aparelho para o lembrete de bater ponto — ADR 0423 PR 1 [CL] (#8432) 🚀
- feat: comando ponto:demo-revisor — conta demo da revisão das lojas (#8428) 🚀
- feat: comando ponto:lembretes-push a cada 5 min — ADR 0423 PR 2b [CL] (#8434) 🚀
- feat: ponto:demo-smoke — smoke automático da conta demo, sem senha (#8450) 🚀
- feat: registro do aparelho também pela API do app (auth:api) — ADR 0423 [CL] (#8457) 🚀
- feat: ponto:demo-dados — dados fictícios de Início e Pessoas no business demo (#8464) 🚀
- feat: API do app — /ponto/api/me, /espelho?mes= e /intercorrencias/tipos [CL] (#8481) 🚀
- feat: demo-smoke cobre a API do app (Passport) + notas do revisor para o app próprio (#8478) 🚀
- feat: demo-smoke confere /ponto/api/me e /ponto/api/espelho (#8499) 🚀
- feat: demo-revisor dá cadastro de ponto ao gestor.demo (área Ponto no app) (#8543) 🚀
- feat: Painel mostra "marcações de hoje" no card de atividade, como o protótipo [CL] (#8541) 🚀
- feat: contratos de tela de Aprovações, Intercorrências, Banco de horas e Colaboradores [CL] (#8565) 🚀
- feat: contratos de tela de Escalas, Configurações e Importações [CL] (#8567) 🚀
- feat: apuração lê o feriado do HRM — sem falta no feriado e HE 100% separada (D5, #8200) [CL] (#9066) 🚀
- feat: presença do dia só leitura para a Produção (US-PONTO-017) [CL] (#9455) 🚀
- feat: assetlinks.json publica também o app Fisio (#9583) 🚀
- feat: férias CLT — aquisitivo, concessivo, dias de direito e vencidas (US-PONTO-018) [C] (#9823) 🚀
- feat: Conformidade lista férias vencidas — CLT art. 137 (US-PONTO-018 PR 3/3) [C] (#9839) 🚀
- feat: Espelho do RH mostra a ciência do colaborador no mês (US-PONTO-020) [C] (#9865) 🚀
- feat: "Meu espelho" pede a ciência do último mês fechado (US-PONTO-020 PR 2) [C] (#9854) 🚀
- feat: ciência do espelho mensal pelo colaborador — domínio e API (US-PONTO-020 PR 1/2) [C] (#9849) 🚀
- feat: exportação para a folha — Horas Extras, Banco de Horas e Atrasos/Faltas (US-PONTO-019) [C] (#9845) 🚀
- feat: REP-P sem cadastro deixa de parecer quebrado + vazio do Espelho e aviso de leitura nas Configurações (#12025) 🚀
- feat: usabilidade das telas do Ponto — só apresentação (Tier 0, merge [W]) (#12323) 🚀
- feat: usabilidade das 26 telas do Ponto — só apresentação (onda F, Tier 0, merge [W]) (#12356) 🚀
- feat: listas do Ponto filtradas no servidor + divergência no Espelho + erro do relatório + trava do banco de horas (onda F backend) (#12370) 🚀
- fix: atalho Config dos Colaboradores abre a configuração, não um 404 (#12380) 🚀
- feat: parâmetros CLT e de banco de horas ajustáveis por empresa (#12462) 🚀
- feat: turnos da escala editáveis na própria tela (US-PONTO-021) (#12460) 🚀
- fix: validação de colaborador e escala presa à empresa da sessão [W+C] (#13034) 🚀
- fix: lembrete por push não fica como enviado quando falha, e apuração sem Essentials não quebra [W+C] (#13108) 🚀
- fix: batida anulada deixa de contar na apuração e no espelho [W+C] (#13157) 🚀
- feat: banco de horas append-only também no banco, e Marcacao recusa save() [W+C] (#13201) 🚀
- feat: ensaio do vencimento do banco de horas por empresa antes de ligar [W+C] (#13619) 🚀

### fisio — 108 (+24 manutenção)
- feat: migrations, models e append-only — US-FISIO-003 [CC] (#9537) 🚀
- feat: pacientes e prontuário — US-FISIO-005 (#9546) 🚀
- feat: questionários de uso livre na ficha — US-FISIO-011 (parcial) (#9550) 🚀
- feat: núcleo de cálculo do jogo e do painel — US-FISIO-008/010 (#9547) 🚀
- feat: biblioteca de exercícios com busca por texto — US-FISIO-004 (parcial) (#9549) 🚀
- fix: paciente bloqueado só aceita adendo e não edita perfil — US-FISIO-005 [CC] (#9554) 🚀
- feat: exportar prontuário do paciente em PDF [CC] (#9556) 🚀
- feat: favoritos e filtros de equipamento e posição na biblioteca [CC] (#9558) 🚀
- feat: criar contato na hora ao cadastrar paciente + recusa contato apagado [CC] (#9559) 🚀
- feat: fisioterapeuta responsável e transferência de paciente [CC] (#9557) 🚀
- feat: painel, evolução e fila de atenção — US-FISIO-010 [CC] (#9553) 🚀
- feat: foto e vídeo no exercício próprio da clínica [CC] (#9555) 🚀
- feat: editor de programa, protocolos-modelo e aviso de contraindicação — US-FISIO-006 [CC] (#9552) 🚀
- feat: jogo de constância — XP, nível, sequência e pausa por dor — US-FISIO-008 [CC] (#9564) 🚀
- feat: portal do paciente — link + PIN e consentimentos — US-FISIO-007a [CC] (#9565) 🚀
- feat: envio do link e lembrete diário por WhatsApp pelo módulo Whatsapp — US-FISIO-009 [CC] (#9566) 🚀
- feat: telas do paciente — entrada, hoje e check-in ligados ao jogo — US-FISIO-007b [CC] (#9567) 🚀
- feat: portal do paciente instalável no celular — etapa 02 T-13 parte 1 [CC] (#9569) 🚀
- fix: portal do paciente sem login dava 500 no link válido (#9570) 🚀
- feat: biblioteca global com os 38 exercícios aprovados — US-FISIO-004 [CC] (#9571) 🚀
- feat: entrada /fisio/app para o app do paciente na Google Play [CC] (#9578) 🚀
- feat: Biblioteca no menu do Fisio, na ordem da ADR 0437 §3.3 [CC] (#9593) 🚀
- feat: lint de linguagem Anvisa ao salvar texto da clínica (B-06) [CC] (#9594) 🚀
- feat: fila offline do check-in no portal do paciente [CC] (#9595) 🚀
- feat: painel lista WhatsApp que não chegou hoje, com wa.me (T-09e) [CC] (#9596) 🚀
- feat: missões, desafio semanal e medalhas do jogo (T-08c) [CC] (#9600) 🚀
- feat: folha A4 do programa para imprimir (B-12) [CC] (#9599) 🚀
- fix: teste da fila offline manda o cookie do aparelho no postJson [CC] (#9603) 🚀
- fix: lista de pacientes no DataTable do DS, como o PT-01 que o charter declara [F+C] (#9694) 🚀
- design: canvas Prescreve Pro do Artefato para prototipo-ui [W+C] (#10321) 🚀
- feat: Painel mais perto do canvas Prescreve Pro [W+C] (#10329) 🚀
- feat: laudo de evolução em PDF ao lado do prontuário (Lote 2) (#10338) 🚀
- feat: cadastro do paciente em blocos numerados do canvas [W+C] (#10335) 🚀
- feat: Biblioteca mais perto do canvas Prescreve Pro [W+C] (#10334) 🚀
- feat: evolução e relato do portal no formato do canvas [W+C] (#10339) 🚀
- feat: avaliação em seções na ficha do paciente (Lote 2) (#10344) 🚀
- feat: Configurações › WhatsApp — a clínica escolhe o canal (Lote 5) [W+C] (#10340) 🚀
- design: módulo Fisio dentro do shell do oimpresso.com.html [W+C] (#10324) 🚀
- feat: Configurações do paciente no portal — autorizações por finalidade (Lote 5) [W+C] (#10349) 🚀
- feat: primeira configuração da clínica em 5 passos (Lote 5, US-FISIO-050) [W+C] (#10345) 🚀
- feat: pacote de sessões com saldo derivado de ledger append-only (US-FISIO-020) [W+C] (#10337) 🚀
- feat: pré-anamnese no portal antes da primeira consulta (Lote 5, US-FISIO-051) [W+C] (#10359) 🚀
- feat: aba Pacote e cobrança da ficha do paciente (US-FISIO-021) [W+C] (#10343) 🚀
- feat: schema da agenda — tipos, atendimentos e bloqueios (#10330) 🚀
- feat: tela dos protocolos-modelo (Lote 2, US-FISIO-006) (#10333) 🚀
- feat: Agenda da clínica e agendamento pelo portal (Lote 3) (#10361) 🚀
- feat: liga a venda do núcleo ao pacote; venda cancelada tira a sobra do saldo (US-FISIO-022) [W+C] (#10354) 🚀
- feat: Protocolos no menu do Fisio, depois da Agenda [W+C] (#10394) 🚀
- feat: documentos fiscais do dia — NFS-e e fila do Receita Saúde (US-FISIO-023) [W+C] (#10348) 🚀
- fix: lane verticais-pest verde — status padrão do atendimento + 2 testes errados (#10395) 🚀
- fix: lembrete diário do WhatsApp só agendado em produção (live) (#10408) 🚀
- fix: envio do programa por WhatsApp — falha na fila não revoga o link; 2º clique do dia responde 409 (#10424) 🚀
- fix: mensagem de sucesso dos controllers aparece no toast [W+C] (#10505) 🚀
- fix: pré-anamnese ganha model com escopo de empresa e não muda depois de enviada [W+C] (#10463) 🚀
- fix: CREFITO da assinatura do prontuário vem do perfil de quem assina [W+C] (#10461) 🚀
- fix: aviso de sinal de alerta do check-in não se perde quando falha [W+C] (#10458) 🚀
- feat: ações da sessão e da lista de espera na Agenda (Lote 4, d5) [W+C] (#10454) 🚀
- feat: configurações e fila fiscal no menu do Fisio [W+C] (#10528) 🚀
- feat: consentimento de pesquisa por estudo, separado do treino de IA [C] (#10741) 🚀
- feat: estudo com participantes, momentos de avaliação e pendências [C] (#10748) 🚀
- design: protótipo do laudo biopsicossocial no modelo SES-SC [C] (#10753) 🚀
- feat: laudo biopsicossocial no modelo SES-SC — matriz IFBr-M, tabelas e imutabilidade [C] (#10750) 🚀
- feat: tela da área do estudo /fisio/pesquisa [C] (#10755) 🚀
- feat: questionários de fibromialgia atrás da licença (etapa 07, P-03) [C] (#10742) 🚀
- feat: eventos adversos do estudo a partir do check-in [C] (#10757) 🚀
- feat: ficha mostra os questionários de fibromialgia (etapa 07, P-03) [C] (#10759) 🚀
- feat: laudo biopsicossocial — preencher, equipe, finalizar e nova versão [C] (#10751) 🚀
- feat: laudo biopsicossocial — PDF no layout SES-SC e apoio de dor e adesão [C] (#10752) 🚀
- feat: exportação do estudo sem identificação e travamento [C] (#10760) 🚀
- feat: laudo biopsicossocial na ficha do paciente [C] (#10754) 🚀
- feat: aviso da avaliação do estudo no portal e pelo WhatsApp [C] (#10768) 🚀
- feat: assistente de IA da pesquisadora, só sugestões [C] (#10767) 🚀
- feat: base visual comum dos impressos (prontuário, laudo de evolução, folha do programa) [C] (#10782) 🚀
- feat: dados sociais do paciente, todos opcionais — US-FISIO-061 [C] (#10788) 🚀
- fix: questionário pelo nome e cadastro de paciente diz o que falta [C] (#10777) 🚀
- feat: relatório agregado para a associação — US-FISIO-062 [C] (#10791) 🚀
- feat: laudo biopsicossocial com impresso profissional e formulário guiado [C] (#10780) 🚀
- design: protótipo do consentimento de pesquisa e do aviso de avaliação [C] (#10761) 🚀
- feat: paciente vê o estudo e sai dele nas Configurações do portal [C] (#10775) 🚀
- fix: assistente não acusa momento futuro e grava o modelo que respondeu [C] (#10778) 🚀
- feat: exames e receitas anexados à ficha do paciente [C] (#10787) 🚀
- feat: medicamentos em uso estruturados na ficha do paciente [C] (#10789) 🚀
- feat: transcrição da foto pela IA conferida pelo profissional [C] (#10790) 🚀
- feat: paciente envia exame ou receita pelo portal, pendente de conferência [C] (#10792) 🚀
- feat: paciente baixa o próprio laudo biopsicossocial no portal [C] (#10839) 🚀
- feat: atestado médico como tipo de documento na ficha e no portal [C] (#10838) 🚀
- feat: comprovante do pacote de sessões em PDF para entregar ao paciente [C] (#10846) 🚀
- fix: títulos dos cartões do portal maiores que a explicação [C] (#10840) 🚀
- design: protótipo de exames e receitas na ficha e envio pelo portal [C] (#10786) 🚀
- fix: portal não promete vídeo na teleconsulta [W+C] (#10866) 🚀
- fix: filtro explícito de empresa no paciente dos controllers e no update de tipos online [W+C] (#10460) 🚀
- feat: botão "Enviar ao paciente" na aba Programa (d6, UC-FPS-42) (#11341) 🚀
- feat: marcar "retificar" na fila do Receita Saúde (d19, UC-FFI-06) (#11343) 🚀
- feat: confirmação da consulta pelo WhatsApp, com resposta de um toque [W+C] (#11342) 🚀
- feat: navegação padronizada do módulo e da ficha — US-FISIO-070 (#11659) 🚀
- feat: premium — NFS-e IBS/CBS de fisioterapia, planos e Painel do protótipo (#11663) 🚀
- feat: questionários pelo link do paciente + catálogo (onda 1 · lote B · US-FISIO-011/012) (#11675) 🚀
- feat: Painel, Agenda, Biblioteca e Protocolos no padrão premium do protótipo — US-FISIO-072 (lote E1) (#11676) 🚀
- feat: Lote D — laudo de evolução com destinatário e acompanhamento em casa; exames e receitas no protótipo (#11673) 🚀
- feat: profissional escolhe os questionários e libera o texto na clínica (#11683) 🚀
- feat: vender e renovar pacote pela venda do núcleo — US-FISIO-022 (Fisio A3) (#11686) 🚀
- feat: abas Evolução e Programa da ficha no padrão premium do protótipo — US-FISIO-073 (lote E2) (#11687) 🚀
- feat: portal do paciente no padrão premium do protótipo — US-FISIO-074 (lote F) (#11688) 🚀
- feat: lote 6 da fibromialgia — kit T0/T4/T12, CIF, progressão pela dor e Res. 619 (US-FISIO-080..083 · ADR 0461) (#11723) 🚀
- feat: documentos da clínica — comparecimento, receituário, atestado, exames, encaminhamento (lote G · US-FISIO-085..090) (#11696) 🚀
- feat: libera FIQR e TSK em produção com a licença obtida [W+C] (#12119) 🚀
- feat: lote de usabilidade em 20 telas do Fisio — só apresentação (merge [W]) (#12348) 🚀
- feat: usabilidade de seis telas — busca de paciente, tabela do estudo e erro com nova tentativa [W+C] (#13403) 🚀

### design — 102 (+130 manutenção)
- design: 37 telas <70 → ≥70 (US-TR-309..314) + XSS sanitize Cms (#2037) 🚀
- design: 7 telas overlap — minha versão superset (complementa #2037) (#2038) 🚀
- feat: gerador design:review por tela (charter page viva) + gate de frescor [Tier 0 · espera W] (#2078) · `DS` 🚀
- feat: crava DS v6 como nome canonico unico (ADR 0249) — fecha GAP-A (#2237) · `DS` 🚀
- feat: primitivos de layout (Box/Stack/Inline/Grid/Container/Text) — F3 / ADR 0253 (#2333) · `DS` 🚀
- feat: pilot — ServiceOrderItemRow → primitivos de layout (ADR 0253) (#2335) · `DS` 🚀
- feat: grade de identidade DETERMINÍSTICO + ratchet (ADR 0254) (#2336) · `DS` 🚀
- fix: corrige link local quebrado no DESIGN.md (§16.8) (#2677) · `DS` 🚀
- fix: âncora podre 2/9 (shell + fantasma) + sentinela de conteúdo [CC] (#3872) · `DS` 🚀
- feat: gate design-coverage — catraca da fonte de design por tela (UI-0013) [CC] (#4106) · `DS` 🚀
- feat: pt-conformance — torna "herda PT-0X" FALSIFICÁVEL (mata o count-pump) [CC] (#4108) · `DS` 🚀
- feat: wave 1 — Padrão de Tela em 63 telas (verificado por pt-conformance, 0 count-pump) [CC] (#4109) · `DS` 🚀
- design: retriagem 7 telas atípicas wave-1 + PT-07 Feed/Timeline [CC] (#4117) 🚀
- feat: bundle transacional, incremental e auditável [C] (#6150) · `DS` 🚀
- feat: `design-diff --check` recusa carimbar "igual" contra espelho de frescor não provado [C] (#6169) · `DS` 🚀
- feat: desce os 103 que faltavam e prova a cobertura pela porta viva [C] (#6183) · `DS` 🚀
- fix: desce o CSS de Arquivos — o .jsx veio sem a folha e não renderiza [C] (#6208) · `DS` 🚀
- fix: refresca o shell do espelho — o detector de arquivo faltando estava cego [C] (#6212) · `DS` 🚀
- fix: `ancora.mjs` lia UMA linha do ledger e afirmava "nunca verificado" — falso em 60% [C] (#6342) · `DS` 🚀
- fix: rodada de `--live-only` sequestrava o veredito de frescor de TODA âncora — e a justificativa do chat-jana citava um defeito consertado há 6 dias [C] (#6353) · `DS` 🚀
- feat: exigir recibos executáveis por tela (#6408) · `DS` 🚀
- fix: catraca design-coverage volta a morder — piso 93→194 [C] (#6461) · `DS` 🚀
- feat: Prova Viva vira âncora histórica em prototipos/ + R4 host único no ssot-guard [C] (#6499) · `DS` 🚀
- fix: consertos mecânicos na FONTE do forja-page.css — sintaxe, !important e rampa [C] (#6596) · `DS` 🚀
- feat: Onda 7 — vincula os 8 inventários de paridade do Fiscal + NfeBrasil e fecha as 2 telas silenciosas [C] (#6977) · `DS` 🚀
- fix: as 2 chaves que a cadeia de ancoras ignorava viram REPORTE rotulado, e o atalho ambiguo para de mentir [C] (#7100) · `DS` 🚀
- fix: remove a heuristica startsWith(dir) do ancora.mjs — ela sobrescrevia a decisao do charter [C] (#7106) · `DS` 🚀
- feat: fonte de design das 4 telas de NfeBrasil/Tributacao [C] (#7145) · `DS` 🚀
- feat: fonte de design de Nfse/Emitir + achado de divergência no design [C] (#7151) · `DS` 🚀
- feat: fonte de design das 4 telas de Veículos da OficinaAuto [C] (#7153) · `DS` 🚀
- feat: as 7 telas de dinheiro ganham fonte de design [C] (#7148) · `DS` 🚀
- fix: o placar de compras e fiscal aponta pro script que existe [C] (#7187) · `DS` 🚀
- fix: recusa baseline antigo e atualiza cache do DS [C] (#7178) · `DS` 🚀
- feat: procedência por tela — de qual CONTA vem a fonte de design [C] (#7214) · `DS` 🚀
- feat: passo 0 da Fase -1 — "de quem é este handoff?" antes de importar [C] (#7217) · `DS` 🚀
- feat: o espelho Cowork recebe a árvore da conta, `.md` incluído [C] (#7256) · `DS` 🚀
- fix: a 3ª rota de ingestão para de repartir a árvore do Cowork [C] (#7264) · `DS` 🚀
- fix: staging de ingestão sai da raiz do protótipo — o R1 volta a passar localmente [C] (#7271) · `DS` 🚀
- feat: importar handoff 19 do Cowork — ciclo Ponto detalhe + a11y [C] (#7272) · `DS` 🚀
- fix: ligar o PASSO 0 na rota ZIP — o passo obrigatório não era chamado [C] (#7275) · `DS` 🚀
- fix: o hook do _ds afirmava em presente um estado que durou 3 dias [C] (#7393) · `DS` 🚀
- fix: resolve o DS bound (`_ds/`) no servidor de preview, sem materializar cache [C] (#7396) · `DS` 🚀
- feat: traz os 36 do cowork-inbox — 19 novos + 17 espelhados na árvore da conta [C] (#7422) · `DS` 🚀
- fix: tela de módulo perdia a tela viva e o destino — `Resources` é maiúsculo [C] (#7427) · `DS` 🚀
- fix: paridade do último bundle e espaços independentes por conta (#7445) · `DS` 🚀
- feat: recebe o pacote 21 e cruza as 162 do report com trio/contrato/âncora [C] (#7451) · `DS` 🚀
- refactor: uma fonte só pra "que extensão é conteúdo do espelho" (#7453) · `DS` 🚀
- feat: recebe o pacote 22 — A/B de tokens pro [W] decidir vendo (#7455) · `DS` 🚀
- feat: --css-refs — o 404 silencioso de fonte volta a ter quem o veja [C] (#7466) · `DS` 🚀
- fix: handoff 24 medido e RECUSADO — devolutiva + a sonda para de ficar muda [C] (#7474) · `DS` 🚀
- feat: importa o handoff 25 — [W] abriu a exceção, e 2 defeitos do transporte caíram [C] (#7475) · `DS` 🚀
- feat: as 77 telas executaveis medidas contra o staging [C] (#7503) · `DS` 🚀
- fix: o `gerar-map.mjs --atualizar` que a mensagem de STALE prescreve não escrevia nada [C] (#7533) · `DS` 🚀
- fix: o derivador de rota era CEGO a `Object.assign(window, {…})` [C] (#7547) · `DS` 🚀
- feat: recebe o handoff 28 — playbook da Jana e o COLAR-NO-CODE que ele absorveu [C] (#7579) · `DS` 🚀
- feat: liga a cadência do lote de paridade — medição agendada, advisory (ADR 0408) [C] (#7574) · `DS` 🚀
- fix: conserta o transporte do lote — serve com canário que mede (ADR 0408) [C] (#7598) · `DS` 🚀
- fix: consumir-map resolve o atalho &lt;Mod/Tela&gt; pelo registro, não só pela convenção (#7615) · `DS` 🚀
- fix: reconcilia o map do Financeiro/Unificado — as 5 ações `aplicar-delta` estavam todas entregues (#7633) · `DS` 🚀
- fix: varredura dos 66 maps — o mecanismo real do stale, e uma errata em canon que eu escrevi ontem (#7647) · `DS` 🚀
- feat: papel de GRÁFICO e dimensão SAÚDE na sonda — 2 buracos do protocolo [C] (#7661) · `DS` 🚀
- feat: o alvo da Jana passa a medir a tipografia do h1 do Painel [C] (#7683) · `DS` 🚀
- fix: o gate e o placar do alvo eram cegos à DECLARAÇÃO — declarada-e-não-medida saía "conforme" e "100%" [C] (#7686) · `DS` 🚀
- fix: elimina falsos verdes do funil até produção (#7648) · `DS` 🚀
- feat: DS único, lock de fonte e resolução sem ambiguidade — a máquina, não só a regra [W+C] (#7709) · `DS` 🚀
- feat: alvo medido do shell da sidebar — thread 07 [C] (#7943) · `DS` 🚀
- fix: render do proto-baseline volta a medir — o "3 design systems" era prosa de comentário [C] (#7971) · `DS` 🚀
- feat: alvos medidos do Painel, Espelho e Aprovações do Ponto — threads 32–34 [CL] (#8074) · `DS` 🚀
- fix: parsePartes respeita pipe escapado — usa o celulas() compartilhado [CL] (#8082) · `DS` 🚀
- feat: ALVO medido de Ponto/Escalas — 1ª tela da Vaga 3 do playbook [CL] (#8109) · `DS` 🚀
- feat: alvos medidos do lote A1 de Vendas (pos, remessas, devolucao, descontos) [CL] (#8212) · `DS` 🚀
- feat: alvos medidos do lote trio + medida — 5 de 9 telas (thread A1) [CL] (#8337) · `DS` 🚀
- feat: alvos medidos do Crm lote 1 — leads, acompanhamentos, painel (thread A1) [CL] (#8340) · `DS` 🚀
- feat: alvo medido de Officeimpresso/Licencas (thread A1) [CL] (#8368) · `DS` 🚀
- feat: alvo medido de Grupos de cliente (thread A2) [CL] (#8663) · `DS` 🚀
- feat: ALVO do Usuário 360° do Superadmin — thread A1 [CL] (#8664) · `DS` 🚀
- feat: ALVO das 7 telas soltas — thread A1 [CL] (#8757) · `DS` 🚀
- feat: sonda de superfície clara no tema escuro, todas as rotas do espelho [CL] (#8759) · `DS` 🚀
- feat: ALVO de Comissões medido na rota comissoes — thread A1 [CL] (#8814) · `DS` 🚀
- feat: ALVO da Caixa Unificada do Atendimento — thread A1 [CL] (#8815) · `DS` 🚀
- feat: ALVO do Gerenciador de Módulos medido na rota modulos — thread A1 [CL] (#8841) · `DS` 🚀
- feat: alvo da Tributação + âncora fiscal-tributacao.jsx nos charters — thread 12 [CL] (#8832) · `DS` 🚀
- feat: sonda tema-escuro nas Pages Inertia de produção — thread 02 [CL] (#8888) · `DS` 🚀
- fix: superfícies claras no tema escuro — Fiscal, Financeiro e Cobrança — thread 03 PR-b [CL] (#8929) · `DS` 🚀
- fix: superfície clara no tema escuro do protótipo — thread 04 [CL] (#8897) · `DS` 🚀
- fix: sanidade da sonda de produção não encolhe no main flex — tema-escuro 02 [CL] (#8951) · `DS` 🚀
- feat: alvo forja--roadmap-gantt — thread A1b da Forja [CL] (#8954) · `DS` 🚀
- feat: contratos documentacao, suporte-empresas e cobranca do alvo — telas-soltas 01 (3 de 7) [CL] (#8934) · `DS` 🚀
- fix: rotaViva usa só a rota do page: do charter, não a prosa — thread cliente 02 [CL] (#9242) · `DS` 🚀
- feat: alvo produto--unificado--index (Produto A1) [CL] (#9251) · `DS` 🚀
- feat: 6 alvos do Restaurante (Restaurante A1) [CL] (#9256) · `DS` 🚀
- feat: alvos do Woocommerce — painel, API, log (Woocommerce A1) [CL] (#9257) · `DS` 🚀
- feat: catraca da sonda de tema escuro nas Pages de produção, job próprio — tema-escuro 05 [CL] (#9265) · `DS` 🚀
- feat: alvos medidos da Produção (PCP) — thread A1 [CL] (#9439) · `DS` 🚀
- feat: a fonte do protótipo do [W] passa a ser o git — ADR 0433 [CC] (#9454) · `DS` 🚀
- fix: loop-fechar-check aceita etapa descartada do regime [C] (#9795) · `DS` 🚀
- feat: build gera do git a página do protótipo publicada como Artefato [W+C] (#9806) · `DS` 🚀
- fix: sonda do design-diff mede só elemento visível [F+C] (#11560) · `DS` 🚀
- fix: saúde da sonda detecta fonte que não carregou [F+C] (#11568) · `DS` 🚀
- feat: sonda mede os dois temas, a margem dos cartões e pareia por papel [M+C] (#11726) · `DS` 🚀
- feat: Jana no uso do Claude Duet, seis mudanças aprovadas [W+C] (#12407) · `DS` 🚀
- fix: autoteste do resolvedor de âncora volta a rodar até o fim [W+C] (#13715) · `DS` 🚀

### ds — 100 (+20 manutenção)
- refactor: migra controles RecurringBilling -> DS (baixa baseline) (#1988) · `DS` 🚀
- fix: T0-A — --bubble-me azul → roxo canon (último drift de cor) (#2128) · `DS` 🚀
- feat: DS v6 — tokens de fundação --stage-* (PR1 token delta) (#2170) · `DS` 🚀
- feat: DS v6 — tokens semânticas --pos/--neg/--warn(+soft) + gate /sells (PR3 kickoff) (#2184) · `DS` 🚀
- feat: DS v6 PR3 slice 1 — status pills /sells → tokens semânticos [DRAFT · gate] (#2186) · `DS` 🚀
- feat: DS v6 PR3 slice 2 — camada --vd-* do /sells → tokens canônicos (#2187) · `DS` 🚀
- feat: DS v6 PR3 slice 3 — origem /sells → --origin-* (recolor gabarito) (#2190) · `DS` 🚀
- feat: DS v6 PR3 slice 4 — pipeline FSM dots /sells → --stage-* (#2191) · `DS` 🚀
- feat: DS v6 PR3 slice 5 — fiscal badges /sells fg → token (#2193) · `DS` 🚀
- refactor: higiene token /sells — danger-red oklch → var(--neg) (-16) (#2194) · `DS` 🚀
- feat: refino v2 dos primitivos de layout (ADR 0253) — cobertura ERP real (#2371) · `DS` 🚀
- feat: gate de enforcement anti-flex-solto (ADR 0253 follow-up) (#2373) · `DS` 🚀
- feat: paleta de cor oficial auto-gerada do cockpit.css (#2443) · `DS` 🚀
- feat: Type ramp --fs-1..9 — ancora unica tipografica (fundacao + gate) [F2 PR-4] (#2493) · `DS` 🚀
- feat: eleva o Design System — tokens oklch extraídos da tela-ouro (Passo 1) (#2639) · `DS` 🚀
- fix: camada canônica consome o DS — badge/KpiCard/EmptyState tokenizam status (Onda M1) (#2641) · `DS` 🚀
- fix: StatusBadge consome o DS — mapa de status app-wide tokenizado (Onda M1) (#2643) · `DS` 🚀
- feat: catraca trava a camada canônica em 0 paleta crua (Onda M1 · keystone) (#2644) · `DS` 🚀
- feat: tokens de motion — vocabulário de duração + easing (Onda M1 · D8) (#2645) · `DS` 🚀
- refactor: unifica tokens de cor em oklch — fim da mistura hsl/oklch (Onda M1 · D1) (#2651) · `DS` 🚀
- feat: adoção em massa do DS — 329 tokenizações verificadas por adversário (132 arquivos, 32 módulos) (#2666) · `DS` 🚀
- refactor: font-ramp migration — sells/cockpit/fiscal CSS (FORJA-140) (#2870) · `DS` 🚀
- refactor: font-ramp — snap dos 15 off-ramp restantes (FORJA-140) (#2873) · `DS` 🚀
- feat: onda DTCG — tokens W3C portáveis + Style Dictionary + prova de equivalência (aditivo) (#3220) · `DS` 🚀
- feat: PR-1 fundo dark menos agressivo (+0.04 L · handoff Cowork F1) (#3227) · `DS` 🚀
- feat: ativar DTCG como fonte da camada de token (CSS vira saída · UI provada idêntica) (#3230) · `DS` 🚀
- refactor: rounded -> rounded-lg em Home/Site/ConsultaOs [CC] (#3403) · `DS` 🚀
- refactor: cor de status crua -> token em Sells/NfeBrasil/Nfse [CC] (#3406) · `DS` 🚀
- refactor: cor de status crua -> token em Atendimento/kb [CC] (#3410) · `DS` 🚀
- refactor: cor de status crua -> token em Produto/OficinaAuto [CC] (#3408) · `DS` 🚀
- feat: dark WARM (hue 282, DS-v6) — retune de 37 tokens dark [W] (ADR UI-0020) (#3932) · `DS` 🚀
- feat: primary roxo no dark 0.62→0.7 app-wide (emenda ADR 0190) (#3942) · `DS` 🚀
- feat: FASE 1 — canvas dark do cockpit → opção C (hue 240) [DRAFT, aguarda screenshot Wagner] (#3981) · `DS` 🚀
- feat: FASE 2 — tokens dark 240 + sidebar preto-fixa + protocolo pull design→git [DRAFT] (#3982) · `DS` 🚀
- fix: SafeSelectItem — defesa de borda contra crash de value vazio no Radix Select [CC] (#4007) · `DS` 🚀
- feat: companion cockpit_domains.css — camada de domínio pro espelho (aposenta ds-v6) [CC] (#4097) · `DS` 🚀
- fix: aba ativa do PageHeaderTabs fiel ao protótipo cadastro — 1 roxo só (0.55) [CC] (#4280) · `DS` 🚀
- feat: barra-de-abas canônica fiel ao protótipo cliente — pill+ícone+badge roxo [CC] (#4281) · `DS` 🚀
- fix: aba do PageHeaderTabs slim e reta na base (fiel ao protótipo) [CC] (#4282) · `DS` 🚀
- feat: cadastro usa a barra canônica — faixa própria + contadores (fiel protótipo) [CC] (#4283) · `DS` 🚀
- refactor: remove ModuleTopNav.tsx morto (Onda 3 barra-de-abas única) [CC] (#4284) · `DS` 🚀
- feat: governança tab-nav — 1 componente por papel + 4 máquinas (fecha a CAUSA do dark/radius) [CC] (#4286) · `DS` 🚀
- fix: linhas divisoras dark-aware no cadastro (header + contorno KPI) [CC] (#4285) · `DS` 🚀
- refactor: SubNav = papel próprio (sub-nav contextual), sai do drift do tab-nav [CC] (#4294) · `DS` 🚀
- feat: onda combobox — canon Popover+Command + tripé (ds/no-handrolled-combobox + ROLE_SIGNATURES) [CC] (#4295) · `DS` 🚀
- feat: Onda "status-badge" — tripé componente-por-papel (canon + ds/no-* + fidelidade) [CC] (#4298) · `DS` 🚀
- feat: abre onda de detecção in-page do papel sub-navegacao-contextual [CC] (#4306) · `DS` 🚀
- feat: PageHeader ganha slot `leading` opt-in; Jana recupera o dot da área [CC] (#5445) · `DS` 🚀
- feat: as 4 woff2 do IBM Plex Sans descem pro mirror-snapshot — o preview renderizava com fonte do sistema [C] (#5863) · `DS` 🚀
- feat: kind `licenca` no StatusBadge + os testes passam a citar os UC [C] (#5976) · `DS` 🚀
- fix: valor do KpiCard cai no degrau da type ramp — 24px estava FORA da escala [C] (#6107) · `DS` 🚀
- fix: a âncora `painel-kpis` nunca chegou ao DOM — KpiGrid engolia a prop [C] (#6163) · `DS` 🚀
- fix: rótulo de KPI truncava e comia copy de contrato a partir de 1280 [C] (#6175) · `DS` 🚀
- fix: pill de ESTADO deixa o fill sólido e volta ao par soft — 9 badges [C] (#6268) · `DS` 🚀
- feat: o PageHeader do Design System desce pro espelho — 4 arquivos, fidelidade DECLARADA [C] (#6284) · `DS` 🚀
- feat: 6 tokens dark-fixos fecham as cores cruas da ilha de prova da Jana [C] (#6308) · `DS` 🚀
- fix: a R7/AP7 sinalizava o conserto e era cega ao defeito — regex re-mirado nas duas cópias [C] (#6336) · `DS` 🚀
- fix: a lupa encavalada e o fill sólido do prazo — os dois eram do primitivo [C] (#6338) · `DS` 🚀
- fix: KpiCard danger com hierarquia invertida + os 5 sites ambíguos resolvidos [C] (#6356) · `DS` 🚀
- fix: ds-ledger enxerga Modules/*/Resources/js — e a linha de módulo entra no censo [C] (#6481) · `DS` 🚀
- fix: ds-report enxerga Modules/*/Resources/js — e agrupa pelo módulo certo [C] (#6460) · `DS` 🚀
- fix: AP7 ganha a perna que faltava — o dot do status badge [C] (#6510) · `DS` 🚀
- fix: Badge com asChild derruba a pagina — o defeito e ARIDADE, nao o dot [C] (#6528) · `DS` 🚀
- feat: a fundação no escuro adota a família accent do protótipo (0,55 → 0,70) [C] (#6581) · `DS` 🚀
- fix: pill do contador da aba sai de cor crua e vai pro token de tema [C] (#6734) · `DS` 🚀
- fix: Grid volta a ler a variante `fit` — a Home empilhou os 4 KPIs em produção [C] (#6745) · `DS` 🚀
- fix: o pill do contador da aba passa a seguir o TabBar do DS (--bg-2) [C] (#6762) · `DS` 🚀
- fix: a tabela do `shared/DataTable` ganha nome acessivel — e o axe nunca teve como pegar isto [C] (#6767) · `DS` 🚀
- fix: -foreground de success/warning vira cor de contraste — 1,41:1 medido em prod [M+C] (#7007) · `DS` 🚀
- feat: o Design System inteiro desce pro espelho — 4 → 251 arquivos, fiel por construção [C] (#7096) · `DS` 🚀
- feat: KpiCard ganha variant="filter" — o tile clicável do protótipo, aditivo [C] (#7251) · `DS` 🚀
- feat: shared/Toolbar — a barra de 3 zonas que o protótipo já chamava e não existia [C] (#7252) · `DS` 🚀
- feat: o Card ganha badge, note e flush — e os 139 consumidores não mudam de pixel [C] (#7253) · `DS` 🚀
- fix: empurra os 8 tokens divergentes pro espelho e refresca a foto (#7456) · `DS` 🚀
- fix: reverte 3 @font-face que eu apontei pra arquivos inexistentes (#7462) · `DS` 🚀
- feat: o handoff 4 importa inteiro — R4 zerada e os 4 pesos reais chegam [C] (#7465) · `DS` 🚀
- feat: importa o handoff de 18/09 do Design System — 25 arquivos com delta [C] (#7651) · `DS` 🚀
- fix: remove o seletor de matiz — a cor do DS deixa de depender do navegador [M+C] (#7030) · `DS` 🚀
- fix: StatusBadge sem fill sólido — variantes soft (AP7, ds-atomos 08) [C] (#7849) · `DS` 🚀
- feat: abas do PageHeaderTabs com 36px (PageHeader thread 05) [C] (#7909) · `DS` 🚀
- feat: StatusBadge ganha kinds sla, frescor e atendimento + rel/tone [CL] (#7990) · `DS` 🚀
- feat: separa Vencido de Atrasado no tema escuro (tokens v1.5.0) [CL] (#8035) · `DS` 🚀
- feat: DataTable ganha density="dense" aditiva (tabela densa do protótipo) [CL] (#8045) · `DS` 🚀
- feat: CardTitle ganha nível de cabeçalho opcional (as="h2" | "h3") [CL] (#8060) · `DS` 🚀
- fix: mensagem de lista vazia do DataTable fica na área visível da rolagem [CL] (#8252) · `DS` 🚀
- fix: X de fechar do Sheet com alvo de toque de 44px, sem mover o ícone [CL] (#8334) · `DS` 🚀
- fix: texto apagado com contraste AA nos dois temas (tokens v1.6.0) [CL] (#8535) · `DS` 🚀
- fix: --warn claro com contraste AA (tokens v1.7.0) [CL] (#8545) · `DS` 🚀
- feat: KpiCard ganha size="catchup" (19px) para as telas catch-up (#10277) · `DS` 🚀
- feat: ModuleTabs — abas de topo do módulo saem da mesma lista do sidebar [W+C] (#10547) · `DS` 🚀
- fix: caixinha (Checkbox) igual à do DS em todas as telas (#10847) · `DS` 🚀
- fix: botão primário no escuro com o tom do protótipo, no app todo [W] (#11365) · `DS` 🚀
- fix: no tema claro, o texto do shadcn usa o texto do shell [W+C] (#11462) · `DS` 🚀
- fix: no tema claro, hover e anel de foco do shadcn seguem o shell [W+C] (#11480) · `DS` 🚀
- fix: botão principal do cabeçalho clareia no tema escuro, como o protótipo [M+C] (#11881) · `DS` 🚀
- fix: botão "Mais" da barra de abas sai de dentro do tablist (axe critical) [W+C] (#12214) · `DS` 🚀
- feat: Chart com teclado, grade, eixo, cor por barra, legenda e resumo [W+C] (#12217) · `DS` 🚀
- feat: DeferredComErro — aviso e "Tentar de novo" quando a prop adiada falha [W+C] (#12216) · `DS` 🚀
- feat: token de superfície tinta --ink (tokens v1.8.0) [W+C] (#12215) · `DS` 🚀
- fix: contraste dos botões e do segmentado nos dois temas (tokens v1.9.0) [W+C] (#12223) · `DS` 🚀

### prototipo — 100 (+21 manutenção)
- fix: completa o SSOT na main (squash da #3259 entrou prematuro) (#3262) 🚀
- fix: Fase 0.0 de sanidade de checkout + baseline Perfil (#3332) 🚀
- feat: detectar-telas.mjs — Fase 0/0.5 vira mecanismo (gate anti-órfão) (#3350) 🚀
- feat: máquina de âncora + import atômico (fecha incidente #7) [CL] (#3421) 🚀
- feat: desambigua format-2 por @memcofre + wira selftests no CI (#7 follow-ups) [CL] (#3422) 🚀
- feat: adversário permanente + fecha fail-open do hook de âncora [CL] (#3423) 🚀
- feat: guarda de âncora vira allowlist de proveniência (mata rename-bypass) [CL] (#3424) 🚀
- fix: guarda de âncora charter-aware (mata o backfire da allowlist) [CL] (#3425) 🚀
- feat: W0 — prova 'região = unidade de aceite' (processo região-a-região) [CL] (#3427) 🚀
- feat: W1 — gerar-contrato deriva contrato-região do gap.md (não no olho) [CL] (#3428) 🚀
- feat: W2 — recortar-regiao (aceite por região, não pela tela) [CL] (#3429) 🚀
- refactor: W3+W4 + limpa os 3 focos da auditoria [CL] (#3430) 🚀
- fix: detecção de tela charter-first via bundle_source (mata o silêncio do A_CRIAR) (#3431) 🚀
- fix: detecção lê visual_source + desarma a mina oficina/os (#3432) 🚀
- refactor: _lib-charter.mjs — fonte única read/frontmatter/walk (passo 0 dente charter) (#3435) 🚀
- feat: arma sentinela ALIAS↔charter em CI + check C fonte-única (dente nº 2) (#3436) 🚀
- fix: protótipo em 1 lugar fixo (apaga cowork-preview antigo + reaponta âncoras + catraca) (#3520) 🚀
- feat: SSOT cowork/ import build-only + refresh handoff ComVis (#3528) 🚀
- feat: style-fingerprint — comparador exaustivo proto×prod (mecanismo das regras 4/5/7) [CC] (#3934) 🚀
- fix: style-fingerprint conta linhas só do text node (falso-positivo ícone+texto) [CC] (#3937) 🚀
- feat: fingerprint v2 — glifo-strip recupera headers do ruído SO_* (#3939) 🚀
- feat: fingerprint furo 1 — captura divisórias/bordas (constar tudo) (#3944) 🚀
- feat: fingerprint furo 6 — captura posição (xnorm), mata o IDENTICO mentiroso (#3948) 🚀
- feat: fingerprint resumoCampos — a máquina nomeia o padrão dominante (#3953) 🚀
- feat: fonte única executável do protocolo (protocolo.config.mjs) + selftest no CI [CC] (#4001) 🚀
- fix: P34 charter fonte-unica — §14 → resources/js/Pages + IT2 charter↔.tsx (advisory) [CC] (#4005) 🚀
- fix: PR-4 auditoria — IT5 detecta benchmark stale (não só presença) [CC] (#4018) 🚀
- feat: jana-merge desce pro git — a fonte de design da Jana existia e não estava versionada [C] (#5572) 🚀
- fix: portão de frescor gravava sha ABREVIADO e dava falso-vermelho [C] (#5775) 🚀
- fix: resolveGap casava o gap do IRMÃO — exato antes de substring [C] (#5774) 🚀
- fix: 3º consumidor do sha ficou de fora do #5775 — 8 falso-STALE em main [C] (#5794) 🚀
- fix: design-diff morde lados trocados + painel declara que a emissão do bundle não tem dono [C] (#6490) 🚀
- feat: design-diff-lote — sonda D1–D9 em N telas de uma vez, sob demanda [C] (#6904) 🚀
- refactor: separar fontes por dono e remover paralelos (#7224) 🚀
- fix: regra "só fontes" do espelho cobre os DOIS donos (via .gitignore raiz) (#7314) 🚀
- fix: portais de CRM e Repair usam o segmented do DS [CC] (#9466) 🚀
- feat: devolução completa e processos de OS na aba Processos [W+C] (#9498) 🚀
- feat: indicador de cobertura no ERP na aba Processos [W+C] (#9506) 🚀
- feat: OS por item — situação do item, motivos e OS na venda [W+C] (#9517) 🚀
- feat: Liberar pede o responsável de cada etapa da OS [W+C] (#9530) 🚀
- feat: Linha do tempo da Produção segue as regras de Fluxos [W+C] (#9763) 🚀
- feat: vista Postos e cadastros da Produção, trazida da tela do main [W+C] (#9788) 🚀
- design: protótipos de 27/10 integrados ao shell e ao sidebar (#10055) · `DS` 🚀
- feat: OS em "Aguardando material" no protótipo da Produção (US-PCP-032) (#10107) 🚀
- feat: Documentação › Casos de uso por tela no shell do protótipo (#10151) · `DS` 🚀
- fix: cabeçalho "em produção" do Painel usa a mesma conta do indicador (#10116) 🚀
- fix: carga das máquinas usa a capacidade de cada posto (D4) (#10130) 🚀
- fix: fim do turno sai da configuração da empresa, não de "18h" fixo (#10131) 🚀
- fix: aproveitamento de mídia mostra só o % na 1ª versão (D-ENCAIXE) (#10132) 🚀
- fix: Liberar a OS respeita o sinal mínimo pago (US-PCP-025) (#10133) 🚀
- feat: tarefas da OS com responsável e prazo na Produção (P-099) (#10169) 🚀
- feat: manutenção preventiva das máquinas na Produção (#10173) 🚀
- feat: modo terminal fixo na máquina na Produção (T1 · UC-PCV-41) (#10174) 🚀
- feat: inspeção da etapa e não conformidade na Produção (US-PCP-033) (#10171) 🚀
- feat: despesas da OS com recibo na Produção (P-098) (#10170) 🚀
- fix: orçamento → OS respeita as opções do orçamento (UC-PCV-12, 14) (#10250) 🚀
- feat: roteiro converte a unidade do orçamento para a do posto (UC-PCV-12) (#10275) 🚀
- feat: cronômetro esquecido avisa o PCP no painel da Produção (UC-PCV-22) (#10306) 🚀
- feat: Configurações ganha o que a tela em produção já tinha [W+C] (#10291) 🚀
- feat: mover etapa à mão fecha o apontamento aberto (UC-PCV-07) (#10308) 🚀
- feat: produtividade por pessoa só com a permissão, com log de acesso (UC-PCV-27) (#10312) 🚀
- design: menu do avatar sem itens de módulo, como o vivo [W+C] (#10315) 🚀
- feat: página que o cliente abre pelo link da prova de arte (UC-PCV-04) (#10319) 🚀
- feat: Locais e Fatura ganham o que a tela em produção já tinha [W+C] (#10353) 🚀
- feat: lista de vendas com 5 KPIs numa linha a 1280 [W+C] (#10384) 🚀
- feat: Modelos de notificação ganha o que a tela em produção já tinha [W+C] (#10352) 🚀
- feat: cadastro de produto do Wagner recebe os campos do artefato [F+C] (#10362) 🚀
- design: sidebar abre sub-itens inline + listas da Fisio e do Repair como em produção [W+C] (#10560) · `DS` 🚀
- feat: Caixa Unificada — tokens do DS e acessibilidade (Lote 6 · 6.3) (#10522) 🚀
- feat: Caixa Unificada — estados que faltavam (Lote 6 · 6.2) (#10524) 🚀
- feat: Caixa Unificada — ética e regulatório (Lote 6 · 6.1) (#10526) 🚀
- feat: Caixa Unificada — paridade com a produção medida (Lote 6 · 6.4) (#10527) 🚀
- fix: a Produção rola até o fim em todas as abas [M+C] (#10673) 🚀
- fix: régua da Linha sem rolagem lateral e botões do aviso com espaço [M+C] (#10705) 🚀
- fix: rota cv lê a Produção e leva ao painel [W+C] (#10720) 🚀
- fix: Officeimpresso — corrige o protótipo (lote 7 da auditoria) (#11159) 🚀
- fix: pílula de status da lista de vendas volta a ter fundo [F+C] (#11296) 🚀
- fix: roxo do botão principal no tema escuro da Configuração de Tributos [F+C] (#11452) 🚀
- fix: controles da Configuração de Tributos com a medida do Design System [W+C] (#11475) 🚀
- fix: design system carrega servindo só prototipo-ui [M+C] (#11730) 🚀
- feat: Devolução V3.2 no padrão do DS [F+C] (#11727) 🚀
- feat: app do associado segue as respostas de 04/12 (ADR 0487) [CC] (#11949) 🚀
- feat: app único do associado, cartão da associação e autorizações juntas (ADR 0488) [CC] (#11961) 🚀
- feat: tela única da Jana com as decisões do dono (#12373) 🚀
- feat: Jana com tarefas e telas abrindo ao lado da conversa (#12382) 🚀
- feat: Jana em tela única no menu do sistema, com o plano de integração [W+C] (#12386) 🚀
- feat: Jana em tela única responsiva, com divisa ajustável e lista de conversas [W+C] (#12389) 🚀
- feat: Jana com avisos e resultados da semana em Tarefas [W+C] (#12465) 🚀
- feat: Jana com o plano em Ajustes e o Pro ao lado [W+C] (#12469) 🚀
- feat: Jana abre registros em abas ao lado, até três [W+C] (#12470) 🚀
- feat: Jana abre a tela de verdade ao lado da conversa [W+C] (#12576) 🚀
- feat: tela ao lado da Jana abre larga e pode ampliar [W+C] (#12582) 🚀
- feat: Jana tela única com as melhorias da tela viva, numa fonte só [W+C] (#12730) 🚀
- feat: aba A conferir do Financeiro substitui a Conferência do motor [W+C] (#12842) 🚀
- fix: menu Ações das linhas usa o DropdownMenu e o Button do DS [L+C] (#12860) 🚀
- feat: Ajustes da Jana com "Quem responde" por área [W+C] (#12875) 🚀
- feat: sidebar revisada pelas tarefas de cada persona [W+C] (#12867) · `DS` 🚀
- fix: SPED diz "trava do gerador" em vez do nome da flag [W+C] (#12883) 🚀
- feat: Jana de quem responde por uma área, visão do dono e aviso [W+C] (#12888) 🚀
- feat: Oficina Auto redesenhada, com abas fixas em todas as telas [W+C] (#13268) 🚀

### compras — 96 (+53 manutenção)
- design: chrome navy → roxo canon + paleta hex → tokens DS (modelo único de identidade) (#2427) 🚀
- fix: restaura menu "Lista de compras" no sidebar (gated por compras_module) (#2903) · `DS` 🚀
- fix: estágio em PT-BR + filtros de aba funcionando (PR-A/3 · qualidade /compras) (#4273) 🚀
- fix: copy dos KPIs em linguagem de negócio (PR-B/3 · qualidade /compras) (#4275) 🚀
- feat: instrumenta Compras/Index com âncoras data-contract [C] (#6806) 🚀
- feat: mede o cockpit contra o protótipo no runtime — 1 divergência real de 4 acusadas [C] (#6951) 🚀
- feat: as colunas Itens e NF-e do protótipo entram no cockpit [C] (#6955) 🚀
- fix: a coluna NF-e lê a chave fiscal, não o anexo genérico [C] (#6961) 🚀
- fix: assert morto ressuscitado + CU-COM-05 (escopo por loja no cockpit) [C] (#7715) 🚀
- feat: atalho Fornecedores no menu aponta pra lista de contatos [W+C] (#7918) 🚀
- fix: tira do catálogo 3 permissões que nenhum código checava [W+C] (#7915) 🚀
- feat: lista e nova compra abrem o React pelo menu — cutover thread 03 [CL] (#9095) 🚀
- fix: botão Exportar do cockpit volta a abrir a Blade que exporta (#9156) 🚀
- fix: quadro da grade tamanho×cor segue o tema escuro [CL] (#9193) 🚀
- fix: painel da grade e rótulos seguem o tema escuro [CL] (#9201) 🚀
- feat: Pedidos de compra em React atrás da flag OFF — thread 06 (F3) [CL] (#9203) 🚀
- feat: Requisições de compra em React atrás da flag OFF — thread 07 (F3) [CL] (#9222) 🚀
- feat: Devoluções de compra em React atrás da flag OFF — thread 08 (F3) [CL] (#9229) 🚀
- fix: revalida o casos.md de Compras depois do tema escuro (G-6) [CL] (#9339) · `DS` 🚀
- fix: nova compra e edição pela tela React voltam a salvar [C] (#9528) 🚀
- feat: custo do insumo numa data pelo método da empresa (US-COM-024) (#9608) 🚀
- feat: custo do insumo pelo método próprio do insumo (US-COM-024 · UC-FLX-38) (#9624) 🚀
- feat: compra recebida aplica a regra de custo e preço (US-COM-026 · UC-FLX-17) (#9640) 🚀
- feat: estoque mínimo vira requisição de compra (US-COM-027 · UC-FLX-19) (#9651) 🚀
- feat: requisição do estoque mínimo com fornecedor da última compra e interruptor em Fluxos (US-COM-027) (#9705) 🚀
- feat: método de custo do insumo na gaveta de Insumos (US-COM-024 · UC-FLX-38) [W+C] (#9720) 🚀
- feat: método de custo no cadastro do produto (US-COM-024 · UC-FLX-38) [W+C] (#9728) 🚀
- fix: instalar grava system.compras_version [W+C] (#9732) 🚀
- feat: fila de preços propostos no detalhe da compra (US-COM-028 · UC-FLX-17) (#9714) 🚀
- feat: schema da entrada por XML de compra — fase 1 [C] (#9836) 🚀
- feat: alçada de valor no pedido de compra (US-COM-032) [C] (#9891) 🚀
- feat: cotação entre fornecedores — criar, responder e comparar (US-COM-031) [C] (#9887) 🚀
- feat: MRP — necessidade de compra das OS e do estoque mínimo (US-COM-030) [C] (#9878) 🚀
- feat: pedidos abertos do fornecedor para receber em partes (US-COM-013) [C] (#9872) 🚀
- fix: compra a partir de pedido não aceita pedido de outra empresa [C] (#9820) 🚀
- feat: inspeção de qualidade no recebimento, reprovado vira devolução, atrás de flag (US-COM-034) [C] (#9996) 🚀
- feat: cutover do detalhe da compra — Blade purchase.show apagada [C] (#10037) 🚀
- feat: custo médio móvel recalculado a cada compra recebida, atrás de flag (US-PROD-024) [C] (#9965) 🚀
- feat: curva ABC e sugestão de reposição pelo giro, só leitura, atrás de flag (US-ESTOQUE-003) [C] (#9983) 🚀
- fix: borda do chip de paginação sai do navy para o roxo canon (FORJA-138) (#10355) 🚀
- fix: requisição nova só aceita local e produto da própria empresa (#10481) 🚀
- fix: editar pedido de compra só alcança a própria empresa e reaplica a alçada (#10451) 🚀
- fix: linha de compra só se resolve dentro da própria transação (devolução combinada e ProductUtil) (#10476) 🚀
- fix: pedido de compra novo só aceita requisição e linha da própria empresa (#10464) 🚀
- fix: store recusa linha de compra de outra empresa; linha de entrada escopada (#10425) 🚀
- fix: rotas de /compras conferem o pacote compras_module (D1) [W+C] (#10572) 🚀
- fix: status do pedido tipado, can() nos endpoints de apoio e sub-unidade da empresa (D3) [W+C] (#10577) 🚀
- fix: histórico da alçada e aprovação de preço no activity_log (D4) [W+C] (#10578) 🚀
- fix: detalhe e KPIs do cockpit respeitam as lojas do usuário (D2) [W+C] (#10575) 🚀
- fix: agenda só em produção e falha visível no canal do brief (D6) [W+C] (#10579) 🚀
- fix: Purchase/Create sem violação axe critical [W+C] (#10626) 🚀
- fix: estorna o custo medio ao cancelar ou excluir compra [W+C] (#10608) 🚀
- feat: comando de reconciliacao do custo medio, dry-run por padrao [W+C] (#10610) 🚀
- feat: botão Sugerir pela curva na nova compra [C] (#10660) 🚀
- fix: campo Total de peças não ocupa a linha inteira [C] (#10708) 🚀
- feat: recebimento segue a política de preço do produto, atrás de chave desligada (CU-PROD-21) [F+C] (#11173) 🚀
- fix: migration grava system.compras_version para o menu do módulo aparecer [F+C] (#11632) 🚀
- fix: título e moldura da gaveta como o protótipo [M+C] (#11828) 🚀
- fix: lista e gaveta com os tamanhos e cantos do protótipo (#11985) 🚀
- fix: Nova compra com as cores do tema e a tipografia do protótipo (#11993) 🚀
- refactor: tira as classes sem efeito dos rótulos da Nova compra (#12037) 🚀
- fix: aviso e cartões de Pedidos, Requisições e Devoluções como o protótipo (#12041) 🚀
- fix: fonte da tela pelos tokens do Design System [W+C] (#12060) 🚀
- feat: devolução de compra em ocorrências DC e a nota do fornecedor (onda 5) [F+C] (#12227) 🚀
- feat: NF-e de devolução de compra por ocorrência DC — onda 6 Devolução V3.2 (#12256) 🚀
- fix: detalhe da compra mostra o item sem produto e soma no subtotal [M+C] (#12579) 🚀
- fix: editar preserva as despesas adicionais e o detalhe mostra o imposto da nota [M+C] (#12634) 🚀
- feat: protótipo da aba Pedidos ganha o que /purchases já tem [L+C] (#12637) 🚀
- feat: tela de compra aplica o rascunho da Jana (UC-PURCRE-22) (#12642) 🚀
- fix: grade alinhada e filtros do DS na aba Pedidos [L+C] (#12646) 🚀
- fix: ações da linha, lista dos filtros e modal de exclusão no DS [L+C] (#12654) 🚀
- feat: drawer da compra com componentes do DS [L+C] (#12677) · `DS` 🚀
- feat: tira a linha de sub-abas e a aba Fornecedores [L+C] (#12695) 🚀
- fix: atalhos do Painel limpam o filtro de Etapa [L+C] (#12781) 🚀
- fix: botões de Pedidos, Requisições e Devoluções no Button do DS [L+C] (#12794) 🚀
- fix: abas do drawer ganham o tabpanel [L+C] (#12790) · `DS` 🚀
- fix: lista, cards e filtro seguem a etapa do drawer; Cancelado no filtro [L+C] (#12783) · `DS` 🚀
- feat: painel de Compras vira tela própria na Visão geral [L+C] (#12871) 🚀
- feat: botões da gaveta da compra passam a funcionar no protótipo [L+C] (#12966) 🚀
- feat: vencimentos calculados de cada compra no protótipo [L+C] (#12974) 🚀
- feat: Importar XML e Nova compra levam às telas prontas do protótipo [L+C] (#12988) 🚀
- feat: Nova compra em tela cheia no protótipo [L+C] (#13224) 🚀
- fix: Esc fecha o detalhe e "/" vai para a busca, como o rodapé já dizia [W+C] (#13244) 🚀
- feat: Reposição e curva ABC com os componentes do DS [L+C] (#13229) 🚀
- feat: matriz de grade e campo de seleção com o DS [L+C] (#13343) 🚀
- feat: entrada por XML com os componentes do DS [L+C] (#13352) 🚀
- fix: editar a compra não muda unidade, câmbio, lote, validade nem pedido [W+C] (#13445) 🚀
- feat: busca e tabela da lista com componentes do DS no protótipo [L+C] (#13531) 🚀
- fix: item simples entra na compra pela matriz de grade do protótipo [L+C] (#13534) 🚀
- refactor: sai a página "cards novos" do protótipo [L+C] (#13541) 🚀
- feat: tela de Cotações no protótipo, com os componentes do DS [L+C] (#13557) 🚀
- feat: tela Conferir mercadoria no protótipo [L+C] (#13579) 🚀
- fix: IPI e ST no custo da peça na entrada por XML da loja [W+C] (#13549) 🚀
- feat: filtros na lista, e o rodapé soma o que a busca e os filtros listam [L+C] (#13643) 🚀
- fix: botão "Ações" da lista volta a aparecer nos dois temas [L+C] (#13686) 🚀
- fix: lista de /purchases filtra com uma data só e avisa quando passa de 200 compras [L+C] (#13688) 🚀

### forja — 93 (+38 manutenção)
- fix: fusão real — Jana não rouba /team-mcp/* (follow-up adversário) (#2855) · `DS` 🚀
- refactor: marca única 'Forja' — atalho sidebar + breadcrumbs (#2857) · `DS` 🚀
- fix: tab-strip não colapsa nas telas absorvidas (shrink-0) (#2862) · `DS` 🚀
- feat: aba MCP projeta handoffs reais de cowork_handoffs (ADR 0283 F1) (#2913) · `DS` 🚀
- fix: instrumenta ForjaMcpService com OtelHelper::span — recupera TeamMcp 78→79 (D9.a) (#2915) · `DS` 🚀
- refactor: renomeia Modules/ProjectMgmt -> Modules/Forja (PHP-only, padrão ADR 0088) [C] (#5089) · `DS` 🚀
- refactor: endpoints /api/mcp passam da Jana pra Forja (receptor corrigido) (#5101) · `DS` 🚀
- refactor: absorve Modules/Brief — tool, cron e serviços vão pra Forja [C] (#5098) · `DS` 🚀
- refactor: identidade do MCP (actors + emissão de token) sai do TeamMcp (#5111) · `DS` 🚀
- refactor: loop de handoff zero-paste sai do TeamMcp (#5114) · `DS` 🚀
- refactor: ingest de sessões Claude Code sai do TeamMcp (#5116) · `DS` 🚀
- refactor: Admin do MCP (tools registry + team scopes) sai do TeamMcp (#5117) · `DS` 🚀
- refactor: hub Equipe (time, tasks, sessões CC, scorecard) sai do TeamMcp (#5118) · `DS` 🚀
- refactor: cockpit /forja sai do TeamMcp — movido, não fundido (#5120) · `DS` 🚀
- feat: apaga Modules/TeamMcp — 7 etapas, 89 → 0 arquivos (#5122) · `DS` 🚀
- refactor: as 9 rotas do Admin do MCP saem do ADS — URL inalterada (#5132) · `DS` 🚀
- refactor: o REGISTRO do ADS vem pra Forja — ToolRegistry, UserScope, ProjectDecomposer [C] (#5131) · `DS` 🚀
- refactor: preserva o que sobrevive ao núcleo do ADS — parte 6, passo 1 [C] (#5134) · `DS` 🚀
- feat: atalho `?` abre overlay de ajuda e Enter abre o detalhe no Board [C] (#5261) · `DS` 🚀
- feat: recebe o Roadmap Gantt do Jana [C] (#5310) · `DS` 🚀
- feat: registra 'Roadmap (Gantt)' no topnav — a tela abria sem faixa (#5339) · `DS` 🚀
- fix: aba Roadmap (Gantt) na faixa REAL do hub — e a tela deixa de abrir solta (#5346) · `DS` 🚀
- feat: Mesa de Aprovações — a tela que a ADR 0368 deixou pendente [C] (#5456) · `DS` 🚀
- feat: topnav em 3 grupos + trava de paridade entre as duas superfícies [C] (#5469) · `DS` 🚀
- fix: rótulos de grupo só a partir de 2xl — eu quebrei a faixa em 1512 [C] (#5476) · `DS` 🚀
- feat: Handoffs sai de dentro da aba MCP e vira tela [C] (#5479) · `DS` 🚀
- feat: Trabalho — a lista única que funde os três backlogs (onda 6a) [C] (#5486) · `DS` 🚀
- feat: Quadro unificado — os 2 eixos sobre a MESMA lista (onda 6b) [C] (#5492) · `DS` 🚀
- feat: Gantt como 3ª vista do Trabalho — atalho com filtros, não fusão de payload (onda 7) [C] (#5493) · `DS` 🚀
- feat: o card do Quadro usa os selos CANÔNICOS — agente vs humano [C] (#5513) · `DS` 🚀
- fix: registra `claude` no Identity Mesh — o selo lê dado, não palpite [C] (#5517) · `DS` 🚀
- fix: registra as migrations do módulo (loadMigrationsFrom) + guards de idempotência [C] (#5626) · `DS` 🚀
- feat: F4 Merge vira coluna do Quadro — fecha a divergência com a fonte de design [C] (#5625) · `DS` 🚀
- feat: Onda 1 — a mesa de aprovações ganha a fila do protótipo [C] (#5931) · `DS` 🚀
- feat: topnav do hub converge com o protótipo — 13 → 9 destinos [C] (#6537) · `DS` 🚀
- feat: Onda 1 — bundle CSS do protótipo inteiro no chão [C] (#6544) · `DS` 🚀
- feat: Onda 2 — o header do Cockpit é o do protótipo: 6 destinos em 3 pílulas na linha do título + Integrador [C] (#6553) · `DS` 🚀
- fix: Onda 2.1 — header padding, line-height do preflight e --accent dark medidos em prod [C] (#6563) · `DS` 🚀
- fix: 10 glifos de UI viram ícone lucide (R3 238 → 228) — e a medição de por que não são 238 [C] (#6570) · `DS` 🚀
- feat: view Saúde do protótipo em /forja/saude (PARIDADE §11 Onda 7) [C] (#6572) · `DS` 🚀
- feat: Onda 4 — a lista do Trabalho é a do protótipo (filtros em 3 barras, linha densa, KPI que filtra) [C] (#6582) · `DS` 🚀
- feat: Aprovações vira a view `hoje` do protótipo (PARIDADE §11 Onda 3) [C] (#6571) · `DS` 🚀
- feat: a view MCP vira réplica do protótipo, com o painel Handoffs F1→F3 dentro [C] (#6575) · `DS` 🚀
- fix: alertOps do brief:generate escrevia em mcp_inbox, tabela que nunca existiu [C] (#6592) · `DS` 🚀
- feat: Onda 6 — o Gantt ganha a âncora e a barra de totais do protótipo (réplica parcial, com o resto medido) [C] (#6624) · `DS` 🚀
- feat: Changelog vira o feed do protótipo — dot + corpo, e o título da sessão sai do 1º prompt [C] (#6591) · `DS` 🚀
- refactor: Onda 11 — revogação parcial de /project-mgmt (7 das 8 telas, receptor medido) [C] (#6617) · `DS` 🚀
- feat: as abas do Integrador passam a ser o TabBar do DS (PARIDADE §11 Onda 10) [C] (#6620) · `DS` 🚀
- feat: Onda 5 — o Quadro do Trabalho é a réplica do KanbanView (2 eixos) [C] (#6616) · `DS` 🚀
- fix: a lista do Trabalho ganha papéis ARIA e região viva — a linha não navega, logo é `listitem` [C] (#6669) · `DS` 🚀
- fix: Onda 6 — a tipografia da mesa de Aprovações volta ao token do ramp [C] (#6678) · `DS` 🚀
- fix: Onda 7 — desfaz a colisão de UC-FORJA-15 e mede a tipografia que o §7 deixou aberta [C] (#6679) · `DS` 🚀
- fix: Onda 8 verificada pos-deploy — 0 DIVERGE medido, e o link do PR volta a mostrar o numero [C] (#6684) · `DS` 🚀
- feat: Onda 1 do export — o badge de pendências existe em toda tela do hub [C] (#6682) · `DS` 🚀
- fix: dois UC-FORJA-18 no mesmo casos.md — o meu vira 19 [C] (#6689) · `DS` 🚀
- feat: painel "Papéis" na aba Trabalho — forma do protótipo, conteúdo da fonte viva [C] (#6691) · `DS` 🚀
- fix: a âncora de FJ_GROUPS segue o protótipo dividido — e a sessão loga o Benchmark §11 [C] (#6942) · `DS` 🚀
- feat: cc:secret-sweep — varre/redige credencial no corpus de transcripts (#7418) · `DS` 🚀
- feat: contratos de tela de Aprovações, Trabalho e Gantt [CL] (#8508) · `DS` 🚀
- fix: isModuleInstalled aceita a row legada projectmgmt_version — a Forja volta à sidebar [CL] (#8949) · `DS` 🚀
- fix: decompor project alcançava project de outra empresa — UC-ADPS-03 [CL] (#8985) · `DS` 🚀
- fix: alvo de toque 24×24 no Trabalho — pin, estrela, grupo e busca (D3) [CL] (#8996) · `DS` 🚀
- fix: permissão própria em grant/revoke/execute + audit por empresa + autor real — thread 11 [CL] (#9062) · `DS` 🚀
- fix: Equipe confere o negócio em token/DXT/cota e apaga a rota legacy de revogar [CL] (#9060) · `DS` 🚀
- fix: Projects exige permissão do módulo e charter perde decisões (D10 · D11) [CL] (#9080) · `DS` 🚀
- fix: estados de erro/vazio em Equipe, Sessões CC e Saúde — thread 08 PR-b [CL] (#9083) · `DS` 🚀
- fix: autor do movimento de tarefa = usuário logado, não o body — thread 08 PR-a [CL] (#9077) · `DS` 🚀
- fix: transição proibida pelo FSM de tarefas responde 422, não 404 — thread 14 [CL] (#9079) · `DS` 🚀
- fix: Roadmap em ordem cronológica e cancelado fora por contrato — thread 12 [CL] (#9087) · `DS` 🚀
- fix: lista de devs do TeamScopes lê users.business_id — thread 10 [CL] (#9090) · `DS` 🚀
- fix: botões da Mesa de aprovações ganham estilo, "Aprovar" com o roxo do tema [M+C] (#11907) · `DS` 🚀
- feat: motor de decisão, fase 1 — Decisões do dia para o dono (#12307) · `DS` 🚀
- feat: motor de decisão, fases 2 e 3 — 5 objetivos, resumo, execução com envio desligado, respostas, conversa e relatório (#12313) · `DS` 🚀
- feat: motor fase 4 — conferir e mandar cobranças com o texto que o dono viu (#12315) · `DS` 🚀
- feat: motor fase 4b — cartão no título, aprovar pelo celular e sugestões prontas (#12316) · `DS` 🚀
- feat: gerente de gabinete — avisos no WhatsApp do dono e leitura da empresa pelo MCP (#12318) · `DS` 🚀
- fix: motor declara as ligações com outros módulos e lê o recibo pelo Model da Jana (#12376) · `DS` 🚀
- feat: pausar o motor segura também o que já foi aprovado, com botão na tela [W+C] (#12391) · `DS` 🚀
- refactor: decisões do dia e resumo viram peças reaproveitáveis [W+C] (#12396) · `DS` 🚀
- feat: a Jana responde no WhatsApp do dono, atrás de chave (UC-MOTOR-474) (#12626) · `DS` 🚀
- feat: Jana do WhatsApp do dono responde por job na fila (#12657) · `DS` 🚀
- fix: confere o limite do dia antes de chamar a Jana no WhatsApp do dono (#12653) · `DS` 🚀
- feat: o sim do dono manda o lembrete de orçamento parado (chave por empresa) (#12660) · `DS` 🚀
- feat: o sim do dono manda a recompra ao cliente parado (chave por empresa) [W+C] (#12734) · `DS` 🚀
- feat: o sim do dono no cartão de reposição abre o pedido de compra por fornecedor (chave por empresa) [W+C] (#12766) · `DS` 🚀
- feat: o sim do dono no cartão da nota recusada retransmite a nota (chave por empresa) [W+C] (#12767) · `DS` 🚀
- feat: retenção de mcp_cc_messages/mcp_cc_blobs + cota de 2 GB no health-check [W+C] (#12961) · `DS` 🚀
- feat: um topo só, com Aprovações como aba e /forja em Decisões [W+C] (#12977) · `DS` 🚀
- fix: cores de Aprovações nos dois temas [W+C] (#13283) · `DS` 🚀
- fix: ferramentas, concessão de acesso e Gantt só para a plataforma [W+C] (#13070) · `DS` 🚀
- fix: Equipe grava o autor certo, valida o prazo e conta igual à lista [W+C] (#13238) · `DS` 🚀
- fix: código da tarefa numa linha só e número do gráfico fora do título [W+C] (#13350) · `DS` 🚀
- fix: brief-fetch audita e trava force_refresh por permissão; retransmissão na fila do motor [W+C] (#13361) · `DS` 🚀

### ci — 87 (+30 manutenção)
- feat: stylelint ratchet anti-drift CSS (fecha G5 · ADR 0209) (#2054) 🚀
- fix: quick-sync robusto — composer dump-autoload + ssh-keyscan não-fatal [M] (#2162) 🚀
- fix: quick-sync build single-thread (RAYON_NUM_THREADS=1) — evita 500 por estouro de threads [M] (#2183) 🚀
- feat: fundação DS — foundation-guard + conformance-gate (gates-only) (#2216) 🚀
- fix: auto-heal de índice git corrompido no quick-sync (deploys travados) (#2214) 🚀
- feat: schema-squash real pra visual-regression (US-GOV-013) (#2221) · `DS` 🚀
- feat: gate visual REAL — Fase A (smoke público /login) · US-GOV-013 (#2224) 🚀
- fix: juiz UI usa gpt-4o-mini (projeto OpenAI sem acesso ao gpt-4o) (#2328) 🚀
- fix: restaura ratchet PHPStan em main (gerar-boleto + demo-seeder) (#2457) 🚀
- feat: gates de papel de token + probes G2/G3/G4 computed-style (PACOTE-Q9 PR-3) (#2489) 🚀
- fix: debug-caixa-logs — path absoluto da prod (#2516) 🚀
- fix: deploy keyscan não-fatal — espelha fix canônico do quick-sync (#2162) (#2505) 🚀
- fix: nightly full-suite roda contra MySQL real, não sqlite vazio (C1 triage Q2) (#2632) 🚀
- fix: US-GOV-018 Frente A — harness de DB do nightly (mariadb-client + FK-off só-no-nightly) (#2640) 🚀
- fix: re-land US-GOV-020 — grants Frente C + revert A.2 (floor reproduzível) (#2728) 🚀
- feat: PR-5 handoff scope-guard (files_json) — escopo duro do handoff (Fase 0 ADR 0283) (#2908) 🚀
- fix: cowork-inbox usa COWORK_BOT_PAT (escopo workflows) no push/PR/merge (#2949) 🚀
- feat: handoff-sign-submit — workflow_dispatch re-submete handoff pousado (#2951) 🚀
- fix: deploy failsafe boot-gated — 503 gracioso em vez de 500 quando código não boota (#2952) 🚀
- fix: deconflita insertAuditLog() global que matava o full-suite CT100 (FV-F3) (#2953) 🚀
- fix: ct100-fullsuite quarentena fatal de "Parse error" no load (FV-F3) (#2955) 🚀
- fix: comentário de regressão visual distingue enforcing de advisory (#3136) 🚀
- feat: lane MySQL fiscal NfeBrasil (advisory) — verde@ pro gate de entrada (#3316) 🚀
- fix: sdd-scorecard-publish materializa nightly-coverage.json da órfã [CC] (#3600) 🚀
- fix: reset OPcache PRÉ-Boot-gate — mata o deploy-smoke flaky (5xx fantasma) (#3890) 🚀
- feat: screen-smoke-after-merge — smoke visual pós-deploy automático + INCONDICIONAL [CC] (#3949) 🚀
- fix: endurecer screen-smoke-after-merge — revisão adversarial (fail-safe + injeção + least-privilege) [CC] (#3952) 🚀
- feat: smoke visual pós-deploy real — Playwright + OpenAI vision (sem CT100) [CC] (#3956) 🚀
- fix: foundation-ratchet contava MENÇÃO de @group como quarentena (falso-positivo) [CC] (#3978) 🚀
- fix: visreg modo update cria PR com COWORK_BOT_PAT — GITHUB_TOKEN não dispara CI (anti-recursão) (#4092) 🚀
- fix: visual-regression cancela só em synchronize — destrava merge preso em run cancelado [CC] (#4478) · `DS` 🚀
- fix: DS gate confundia CANCELADO com FALHO — vermelho falso em run supersedido [F+C] (#4783) 🚀
- fix: registra o guard dos scopes MCP na lista do lane sqlite [C] (#5063) 🚀
- feat: liga junit-summary nas 12 lanes — cria o corpus da LC-13 (#5202) 🚀
- fix: 5 Tests/Unit da Jana existiam e nenhuma lane executava (#5208) 🚀
- fix: liga lane sqlite pros testes de regressão de IndexarMemoryGitParaDb (#5213) 🚀
- fix: pt-conformance e design-coverage engoliam o exit do --check (gate mudo) (#5273) 🚀
- fix: lane de Estoque vira árvore-menos-quarentena (destrava e para de esconder) [F+C] (#5387) 🚀
- fix: conserta os 3 achados do adversário da lane de Estoque [W+C] (#5399) 🚀
- fix: sentinela do MCP para de alarmar quando o servidor esta A FRENTE do checkout [W+C] (#5410) 🚀
- fix: revive a lane governance-script-tests — YAML quebrado + 2 dívidas que ele escondia [C] (#5442) 🚀
- feat: lane MySQL pros 3 verticais sem nenhuma — 13 testes saem do mudo [W+C] (#5554) 🚀
- fix: bite-test da catraca de nota entra no metaguard REQUIRED [C] (#5574) 🚀
- fix: gate verde para de empilhar comentário a cada push [C] (#5710) 🚀
- fix: o alarme do protection-drift NUNCA disparava — `rc=$?` depois de `| tee` [C] (#5778) 🚀
- fix: liga o BackupMonitorScheduleTest, que se dizia catraca e não mordia (#5841) 🚀
- fix: o PainelContratoTest nunca rodou — a lane Jana lista ARQUIVO, e ele não estava na lista [C] (#5880) 🚀
- fix: o filtro que DECIDE o skip não espelhava o gatilho — 3 lanes, 6 arquivos mudos [C] (#6103) 🚀
- fix: `bash -e` engolia o alarme do SLA do espelho — 3 steps sem `set +e` [C] (#6341) 🚀
- feat: destrava os gates de permissão do Fiscal — seed ganha superadmin + 7 fiscal.* [C] (#6514) 🚀
- fix: o Pest do modulo roda quando a TELA muda — 176 telas estavam mudas [C] (#6526) 🚀
- fix: 2 lanes emitiam JUnit e ninguem colhia — F4 QA do Repair fecha em 8 pass [C] (#6864) 🚀
- fix: memory-schema-gate deixa de ser mudo — pathspec :(glob) em pasta plana (#7182) 🚀
- fix: o rc do `git diff` deixa de ser engolido nos 3 jobs de schema (#7189) 🚀
- fix: governance-gate diffa contra origin/main vivo, não contra base.sha congelada (#7287) 🚀
- fix: retry no npm install do memory-schema-gate — 9 lanes mortas por flake de rede [C] (#7290) 🚀
- fix: a base do diff vira SHA, não nome de branch — 50 lanes mortas por PR empilhado [C] (#7297) 🚀
- fix: base do diff de PR vira HEAD^1 do merge ref em 10 workflows [C] (#7301) 🚀
- fix: memory-schema-gate mede o diff do PR, não o de main junto [C] (#7312) 🚀
- fix: o validador de schema para de chamar "campo ausente" o que ele não conseguiu LER [C] (#7345) 🚀
- fix: o validador para de sair VERDE sem ter medido — rodapé + tipo inválido [C] (#7361) 🚀
- fix: CredentialShapesTest não rodava em lane nenhuma (LC-13 no PR que existia pra evitá-la) (#7431) 🚀
- fix: sdd-scorecard-publish falhava por tracking ref residual (stale info) (#7438) 🚀
- fix: o lote de paridade roda em dispatch, mas pagava o teto do smoke [C] (#7669) 🚀
- fix: semeia system.app_currency_id no seed do Pest MySQL [CL] (#8705) 🚀
- fix: comentário do sells-pest não cita ADR 0434 ainda proposta [W+C] (#9508) 🚀
- fix: gate de vocabulário do Repair isenta a API do app da oficina (#9605) 🚀
- fix: cache do Composer aponta pra pasta que existe (#9602) 🚀
- feat: runners self-hosted ct100-leve para gates leves (infra, desligado) (#10086) 🚀
- fix: runner ct100-leve esvazia o workspace antes de cada job (#10093) 🚀
- feat: runner ct100-leve se atualiza sozinho quando docker/ci-runner-leve muda no main (#10097) 🚀
- fix: fixa ubuntu-24.04 nos jobs que instalam o Chromium do Playwright (#10293) 🚀
- fix: o lote de paridade sobe o app mesmo sem tela de smoke [C] (#10426) 🚀
- fix: lane essentials-pest volta a rodar — "\n" literal virava arquivo "n" [W+C] (#10535) 🚀
- feat: label affects/rota-livre e affects/wr2 em PR que toca tela de cliente vivo (#10927) 🚀
- fix: baseline-folga mede o main atual e leva só o aperto ao push [C] (#11184) 🚀
- fix: lane sqlite cria storage/app antes do Pest [C] (#11275) 🚀
- fix: runners ct100-leve sem auto-update e com a versão acompanhada pelo timer [C] (#11255) 🚀
- fix: baseline-folga idempotente por dia — 2ª run no mesmo dia não colide (#11322) 🚀
- fix: runner ct100-leve compacta os packs do .git antes que o tmpfs encha [W+C] (#11436) 🚀
- fix: parar vaga ct100-leve não derruba mais job entregue no mesmo segundo [W+C] (#11447) 🚀
- fix: conferência das datas trocadas espera o commit chegar ao servidor (#12402) 🚀
- feat: smoke só leitura do modelo da Jana em produção (#12404) 🚀
- fix: testes só leitura em prod esperam o deploy até 120 min (#12408) 🚀
- fix: conferência do dono espera deploy que contenha o script (#12444) 🚀
- fix: limite de memória das rotinas não derruba mais a lane do Financeiro [W+C] (#13442) 🚀
- fix: gate de vocabulário do Repair isenta o envelopamento de veículo [W+C] (#13571) 🚀

### nfebrasil — 86 (+32 manutenção)
- fix: reconcilia dead_tests do SPEC (refs de teste reais · ADR 0303) (#3312) 🚀
- feat: IBS/CBS camada de cálculo no MotorTributarioService (US-FISCAL-021 PR-B) [CC] (#3771) 🚀
- feat: feature flag reforma_tributaria_modo + seleção schema PL_010 (US-FISCAL-021 PR-C) [CC] (#3774) 🚀
- feat: serializa grupo UB IBS/CBS no XML (US-FISCAL-021 PR-D) [CC] (#3778) 🚀
- fix: guard Schema::hasTable no ReformaSchemaModoTest — desbloqueia lane sqlite [CC] (#3911) 🚀
- fix: inutilização usa hasRole — `fiscal.inutilizar` é ROLE, não permissão (#5361) 🚀
- fix: a manifestacao DF-e nunca chegou a SEFAZ — 3 defeitos empilhados no motor [C] (#6748) 🚀
- fix: apagar regra tributária exige nfe.tributacao.manage (UC-NFRF-04) (#8828) 🚀
- feat: aceita CNPJ alfanumérico no cadastro e no XML do destinatário [CL] (#8831) 🚀
- feat: Fator R calcula o anexo III/V e avisa ao cruzar 28% [CL] (#8824) 🚀
- feat: configurar pelo certificado — leitura, sugestão e aplicar exige NCM [CL] (#8829) 🚀
- feat: motor calcula ICMS-ST pela MVA, FCP e DIFAL — thread 06 [CL] (#8874) 🚀
- fix: regra tributária grava os 5 campos de IBS/CBS — thread 04 [CL] (#8889) 🚀
- fix: declara EmpresaFiscalLookupController no SCOPE.md [CL] (#8910) 🚀
- feat: configurar pelo certificado — drawer de 4 passos na Tributação — thread 22 [CL] (#8903) · `DS` 🚀
- feat: seção Reforma tributária no RegraForm — thread 05 [CL] (#8923) 🚀
- feat: operação fiscal + vigência nas regras — thread 07 [CL] (#8941) 🚀
- fix: seção Reforma alinha com as grades de 3 e 4 colunas do form — thread 05 [CL] (#8968) 🚀
- feat: simulador read-only na Tributação — thread 08 [CL] (#8973) 🚀
- feat: tabela ICMS/FCP por UF curada — thread 09 [CL] (#8974) 🚀
- feat: sugestões da Jana na tributação — thread 10 [CL] (#8997) 🚀
- feat: revisão do contador por versão de regra — thread 15a [CL] (#9003) 🚀
- feat: link de revisão do contador com código por e-mail — thread 15b [CL] (#9015) 🚀
- fix: TributacaoControllerTest cria business_locations no SQLite [M+C] (#9073) 🚀
- feat: retenções PIS/COFINS/CSLL na NFS-e — thread 23 Fiscal [CL] (#9188) 🚀
- feat: saúde fiscal lista o que vira rejeição — thread 14 PR-a [CL] (#9271) 🚀
- feat: card de Saúde fiscal no topo da Tributação — thread 14 PR-b [CL] (#9279) 🚀
- feat: devolução copia base e alíquotas da nota de origem — thread 20 [W] [CL] (#9355) 🚀
- feat: fechamento do mês para o contador — 10 conferências no link — thread 28 [W] [CL] (#9356) 🚀
- feat: bloqueio de NCM padrão devolve a saída de 1 clique — thread 16 [CL] (#9359) 🚀
- feat: benefício fiscal na regra — base reduzida e cBenef no item, thread 25 [W] [CL] (#9365) 🚀
- feat: filial emite com a própria UF, emitente e série — thread 26 [W] [CL] (#9380) 🚀
- feat: natureza ICMS × ISS por produto e DIFAL do Simples por UF — thread 29 [W] [CL] (#9387) 🚀
- feat: contingência com dhCont/xJust e retransmissão agendada (UC-FLX-32) (#9629) 🚀
- feat: separa a venda em parte NF-e e parte NFS-e pela natureza do item (US-NFE-069 · UC-FLX-27) (#9659) 🚀
- feat: NF-e da mercadoria + NFS-e do serviço na mesma venda (US-NFE-069 · UC-FLX-27) [W+C] (#9727) 🚀
- fix: frete inteiro em vFrete e desconto em vDesc no XML da NF-e (R-NFE-025) [W+C] (#9738) 🚀
- fix: item do regime normal sai com base e alíquotas em percentual (R-NFE-040) [W+C] (#9861) 🚀
- fix: config da SEFAZ leva o CSC da empresa nas chaves que a sped-nfe lê (R-NFE-045) [W+C] (#9915) 🚀
- feat: IBS/CBS automático para todo emissor do regime normal — ADR 0442, emenda 0321 [W+C] (#9901) 🚀
- fix: busca de DF-e usa o CNPJ que a empresa tem e a falha vira alarme no cockpit (R-NFE-041/042) [W+C] (#9873) 🚀
- feat: NF-e interestadual da venda — destinatário, DIFAL, ICMS-ST (na nota e na venda) e destinatário/CFOP de marketplace (US-NFE-072) [W+C] (#9828) 🚀
- feat: XML do mês vai ao contador, uma vez por competência (R-NFE-038) [W+C] (#9847) 🚀
- feat: um leitor só para o XML da NF-e de compra, por NSU ou upload (US-NFE-076) [C] (#10024) 🚀
- fix: manifestação, DF-e e inutilização usam o ambiente da empresa (#10405) 🚀
- fix: XML, DANFE e DF-e fora da pasta pública (#10692) 🚀
- fix: XML autorizado guardado com o protocolo (#10696) 🚀
- fix: inutilização não sobrescreve nota autorizada ou cancelada (#10701) 🚀
- fix: Detalhes da venda abre a nota certa em NF-e e NFC-e (#10702) 🚀
- fix: consulta a SEFAZ antes de liberar número em duplicidade (#10698) 🚀
- fix: emitir NF-e exige nfebrasil.emit.manage (lote 3.1) (#10722) 🚀
- fix: permissão nas ações fiscais que só exigiam login (lote 3.2) (#10728) 🚀
- fix: toda nota autorizada avisa o sistema (lote 1.1, N4-09) (#10723) 🚀
- fix: uma emissão por venda de cada vez (lote 1.2, N4-16) (#10725) 🚀
- fix: CC-e usa ambiente, UF e CNPJ das fontes do emitente (lote 1.4, N4-14) (#10731) 🚀
- fix: DF-e espera 1 h após 137 e trata o 656 (lote 1.3, N4-05) (#10729) 🚀
- fix: certificado A1 só de nfe_certificados, sem fallback legado (lote 1.5 · ADR 0449 proposta) (#10733) 🚀
- fix: rotas de /nfe-brasil exigem o pacote fiscal_module (lote 3.3) (#10732) 🚀
- feat: tela das naturezas de operação na Tributação (onda 3b) [F+C] (#10896) 🚀
- feat: o motor calcula pela natureza criada na tela (onda 4) [F+C] (#10919) 🚀
- feat: natureza de operação escolhida ao emitir a NF-e (onda 5a) [F+C] (#10934) 🚀
- feat: IBS/CBS por ano na configuração, com 2027 e 2028 [F+C] (#11000) 🚀
- feat: IPI da natureza da tela no XML da NF-e [F+C] (#11001) 🚀
- feat: PIS/COFINS sem o ICMS na base pela natureza da tela [F+C] (#11002) 🚀
- fix: upload de certificado A1 aceita .pfx no formato antigo (RC2-40) (#11142) 🚀
- feat: lista de naturezas na forma do protótipo [F+C] (#11174) 🚀
- feat: "Como fica no lançamento" nas naturezas de operação [F+C] (#11175) 🚀
- feat: editor da natureza em 7 passos, na forma do protótipo [F+C] (#11264) 🚀
- fix: naturezas iguais ao protótipo nos pontos medidos em produção [F+C] (#11286) 🚀
- fix: upload do certificado A1 aceita .pfx e não corta espaço da senha (#11316) 🚀
- feat: importar nota de referência na natureza nova [F+C] (#11319) 🚀
- fix: busca e manifestação de DF-e passam o modelo 55 como int (#11401) 🚀
- fix: lote do Importar CSV sai da sessão do usuário (UC-NFIM-15) [W+C] (#11449) 🚀
- feat: recusa regra tributária com a chave de outra já cadastrada (UC-NFRF-10) [W+C] (#11419) 🚀
- fix: resumo do Importar CSV chega à tela; 5 MB, codificação, separador e confirmação (UC-NFIM-10..13) [W+C] (#11432) 🚀
- fix: reimportar CSV não duplica e muda a versão vigente da regra (UC-NFIM-08/09) [W+C] (#11424) 🚀
- fix: abrir as telas de regra e de import por CSV pede nfe.tributacao.manage (UC-NFRF-11 · UC-NFIM-14) [W+C] (#11448) 🚀
- fix: textos da natureza nova iguais ao protótipo [W+C] (#11472) 🚀
- fix: lateral e prévia dizem que a alíquota do IPI vem da regra do NCM [W+C] (#11478) 🚀
- fix: natureza nova trava até escolher como preencher, como o protótipo [W+C] (#11476) 🚀
- fix: trocar o regime na regra tributária já salva no 1º clique (UC-NFRF-12) [W+C] (#11471) 🚀
- fix: rodapé de "Como fica no lançamento" igual ao protótipo [W+C] (#11486) 🚀
- fix: alíquota criada pela regra fiscal grava em percentual, não decimal [M+C] (#11988) 🚀
- fix: DPS enviada à Sefin Nacional com a declaração UTF-8 (rejeição E1229) [W+C] (#12829) 🚀
- feat: o motor fiscal é a única fonte de imposto; o imposto antigo sai das telas [W+C] (#13545) 🚀
- fix: prévia de imposto do item igual à da NF-e [W+C] (#13548) 🚀

### producao — 83 (+24 manutenção)
- feat: PCP sai do feature-wish — ADR 0431 e esqueleto do Modules/Producao [CL] (#9440) 🚀
- feat: fundo do PCP 1/3 — 6 tabelas pcp_* e triggers append-only [CL] (#9451) 🚀
- feat: fundo do PCP 2/3 — entities com escopo por empresa e turno [CL] (#9452) 🚀
- feat: fundo do PCP 3/3 — apontamento máquina × pessoa e custo real da OS [CL] (#9453) 🚀
- feat: bundle CSS da Produção — cópia inteira do producao-cv.css (pcv11) [CL] (#9463) 🚀
- feat: cadastros do PCP — roteiros (2 trilhas), postos, motivos, veículo, ferramenta — thread 03 + E03 [CL] (#9459) 🚀
- feat: regra do apontamento do operador — thread 04 + E04, 1/2 [CL] (#9458) 🚀
- feat: tela do operador no celular — thread 04 + E04, 2/3 [CL] (#9461) 🚀
- feat: comando agendado fecha o cronômetro esquecido + recibo — thread 04, 3/3 [CL] (#9462) 🚀
- fix: API de apontamento do app vai para Modules/Producao (DependencyDirectionTest) [CL] (#9475) 🚀
- feat: QR da OS no PDF A4 com o formato único do PCP (P8 · PR 07 propostas-app · E05 a4_os) [CL] (#9474) 🚀
- feat: lista de motivos de pausa do apontamento para o app (P8 tela 02) [CL] (#9476) 🚀
- feat: OS por item — pcp_ordens no motor FSM e roteiro no PCP [W+C] (#9518) 🚀
- feat: cliente aprova cria a OS por item e as programações do PCP [W+C] (#9519) 🚀
- feat: concluir item — OS pronta e custo real congelado [W+C] (#9522) 🚀
- fix: nome some e campo estica no custo-hora e em ferramentas [CC] (#9574) 🚀
- feat: a OS baixa o material de cada etapa pelo custo do lote (US-PCP-021) (#9616) 🚀
- feat: a regra da compra (congela | vivo) vale para a OS aberta (US-PCP-022) (#9617) 🚀
- feat: romaneio de impressão peça a peça (US-PCP-023 · UC-FLX-12) (#9633) 🚀
- feat: etapas da OS vêm do roteiro do produto (US-PCP-026 · UC-FLX-07) (#9641) 🚀
- feat: OS só libera com o sinal pago, e o pagamento libera sozinho (US-PCP-025) (#9639) 🚀
- feat: simulador de aproveitamento de mídia na bobina (US-PCP-024 · UC-FLX-13) (#9666) 🚀
- feat: rastreio do rolo por OS e baixa do rolo escolhido (US-COM-025 · UC-FLX-18) (#9636) 🚀
- feat: prazo em dias úteis pelo calendário do RH e data prometida na aprovação (US-PCP-028 · UC-FLX-06) (#9654) 🚀
- feat: reserva o insumo na venda, baixa real na produção (US-PCP-031 · UC-FLX-14) (#9657) 🚀
- feat: alocador decide quem e quando começa cada etapa (US-PCP-029 · UC-FLX-10) (#9647) 🚀
- feat: cliente aprova a arte por link (US-COMVIS-NEW-004 · UC-FLX-02) (#9645) 🚀
- fix: fixture da reserva de insumo sem a coluna ingredients (verticais-pest vermelha no main) (#9685) 🚀
- feat: refugo com motivo, material reposto e retrabalho somam custo à OS (US-PCP-027 · UC-FLX-16) (#9644) 🚀
- fix: rotas do prazo e do rastreio do rolo voltam ao grupo autenticado (verticais-pest vermelha no main) (#9688) 🚀
- feat: previsto × realizado por OS e por venda (US-COMVIS-005 · UC-FLX-15) (#9642) 🚀
- feat: operadores por posto limitam responsável e início da etapa (US-PCP-030 · UC-FLX-08) (#9653) 🚀
- feat: alocador só troca o responsável para operador do posto (US-PCP-029 · US-PCP-030) (#9691) 🚀
- feat: campo "Operadores do posto" na gaveta e lista na linha do posto [W+C] (#9699) 🚀
- feat: botão "Registrar refugo" na etapa rodando do apontamento [W+C] (#9712) 🚀
- feat: m² impresso e tinta CMYK no Concluir etapa do apontamento [W+C] (#9710) 🚀
- feat: Painel + Quadro da produção, com alocador e simulador de bobina (thread 06) [W+C] (#9717) 🚀
- feat: trava da arte aprovada — trocar o arquivo pede nova aprovação (UC-PCV-11) [W+C] (#9743) 🚀
- feat: OS liberada sem material fica Aguardando material (US-PCP-032 · D3) (#9752) 🚀
- feat: botão Material com rolo na tela do operador (US-PCP-021 · UC-FLX-18) [W+C] (#9719) 🚀
- feat: seletor "Produtos que usam este roteiro" na tela de Roteiros [CL] (#9706) 🚀
- feat: fecha a thread 06 — filtro na URL e mover a OS de coluna à mão [CL] (#9754) 🚀
- feat: Linha do tempo por máquina — reprogramar e gargalo (thread 07, backend) [W+C] (#9766) 🚀
- feat: tela da Linha do tempo por máquina (thread 07) [W+C] (#9769) 🚀
- feat: QR da etapa abre aquela etapa (thread 05a · E05 E1) [M+C] (#9764) 🚀
- fix: um calendário só para o turno, e folga sem cadastro no RH vale sábado e domingo [W+C] (#9781) 🚀
- feat: link da prova da arte vai ao cliente por WhatsApp (UC-PCART-06) (#9980) 🚀
- feat: Enviar nova prova e Reenviar link na fila de arte do Painel (UC-PCART-07) (#10048) 🚀
- feat: custo do fabricado numa conta só, desligada (US-PCP-034 fatia 1) (#9964) 🚀
- fix: renumera "Aguardando material" para UC-PCAGM-01..05 [W+C] (#10398) 🚀
- fix: só a prova mais recente vale e a recusa pública não depende da sessão [W+C] (#10400) 🚀
- fix: Painel mostra erro e "Tentar de novo" quando a carga falha [W+C] (#10504) 🚀
- feat: apontamento mostra a arte aprovada e o material já baixado [W+C] (#10503) 🚀
- feat: venda cancelada cancela as OS dela [W+C] (#10411) 🚀
- feat: rotas Liberar, Refazer e Cancelar item da OS [W+C] (#10441) 🚀
- fix: fechar-turno e job da OS com falha visível [W+C] (#10478) 🚀
- feat: recopia inteira do producao-cv.css (pcv15) no bundle [W+C] (#10546) 🚀
- fix: cadastros exigem o pacote; motivo usado fica inativo [W+C] (#10479) 🚀
- feat: Ficha da OS com Liberar, Refazer e Cancelar item [W+C] (#10548) 🚀
- feat: aba Custo da Ficha da OS, só leitura [W+C] (#10551) 🚀
- feat: a arte ganha versão (v1, v2, v3) e o operador vê "v2 · arquivo" (UC-PCART-09) (#10559) 🚀
- feat: abas Materiais e Arte na Ficha da OS [W+C] (#10552) 🚀
- feat: cartão do Quadro e bloco da Linha abrem a Ficha da OS [W+C] (#10554) 🚀
- fix: aba Arte da Ficha lê a versão gravada, não conta envios (UC-PCART-09) [M+C] (#10588) 🚀
- fix: custo-hora em decimal, sem float (lote 8.2) [W+C] (#10668) 🚀
- feat: aviso de mesma mídia na linha do tempo [W+C] (#10661) 🚀
- fix: revê as dispensas de escopo por empresa (lote 8.1) [W+C] (#10656) 🚀
- fix: recopia o CSS do protótipo (pcv17) — régua da Linha sem rolagem lateral [M+C] (#10832) 🚀
- refactor: conteúdo da Ficha da OS vira componente FichaDaOs (UC-PCV-10) [M+C] (#10954) 🚀
- fix: banco recusa UPDATE e DELETE no romaneio gravado [W+C] (#11012) 🚀
- feat: Quadro entrega a Ficha da OS com ?os= para o painel lateral (UC-PCOSF-07) [M+C] (#10952) 🚀
- feat: Ficha da OS abre no painel lateral do Quadro [M+C] (#11077) 🚀
- feat: Linha do tempo abre a Ficha da OS no painel lateral [M+C] (#11091) 🚀
- feat: /producao/ordens/{id} leva ao Quadro com a Ficha aberta [M+C] (#11108) 🚀
- feat: Lucro por OS ganha o total do período [M+C] (#12056) 🚀
- feat: a Jana preenche o material gasto na OP (UC-JUNICA-36) (#12656) 🚀
- feat: Apontamento abre o material preenchido pelo rascunho da Jana (UC-JUNICA-36) (#12666) 🚀
- feat: lista geral de Ordens de Serviço sobre as 4 fontes, atrás de flag [W+C] (#12855) 🚀
- fix: leituras entre módulos na catraca e charter de Ordens adiado para a Page [W+C] (#12864) 🚀
- feat: Page da lista geral de Ordens de Serviço, forma do os-page.jsx [W+C] (#12866) 🚀
- feat: OS da venda leva as instruções de produção do item [M+C] (#12985) 🚀
- fix: erro do servidor não fecha a gaveta do posto [M+C] (#13312) 🚀
- feat: desativar e reativar roteiro [M+C] (#13313) 🚀

### cliente — 82 (+28 manutenção)
- feat: chip "anexos" no header do drawer ao lado de placas (#2082) · `DS` 🚀
- feat: carrega anexos existentes no painel Documentos do drawer (#2086) · `DS` 🚀
- feat: habilita enviar/excluir anexos no drawer (era read-only) (#2088) · `DS` 🚀
- fix: chip "anexos" reflete contagem viva (não somava após upload) (#2092) 🚀
- feat: múltiplos endereços por contato — PR1 backend (US-CRM-078) (#2095) 🚀
- feat: CRUD endereços do contato — backend (US-CRM-078, ex-#2096) (#2100) 🚀
- feat: endereço de entrega no cadastro de cliente (#2114) 🚀
- feat: lista de endereços estruturados no drawer (US-CRM-078 fase 2) (#2118) · `DS` 🚀
- fix: /cliente?type=other caía em Clientes — whitelist da rota faltava 'other' (ADR 0246) (#2297) 🚀
- fix: consolida menu ⋮ da linha no drawer 760 (remove Blade legacy) (#2420) · `DS` 🚀
- feat: excluir contato pelo menu ⋮ da listagem (soft delete + confirmação) (#2422) 🚀
- feat: duplo-clique na linha de venda abre a venda (#2445) 🚀
- fix: abrir a venda via Inertia (Sells/Show estilizada, não partial cru) (#2451) 🚀
- fix: demais links de venda abrem via Inertia (Sells/Show estilizada) (#2455) 🚀
- feat: abas Pagamentos/Pontos/Assinaturas carregam no drawer (self-fetch) (#2458) · `DS` 🚀
- fix: KPIs do placar Cliente reais server-side (fim do número sem prova) (#2622) 🚀
- fix: paginação server-side funcionando + FAB não cobre o pager (#2623) 🚀
- fix: subtítulo não duplica o nome (P1) (#2624) 🚀
- fix: sort server-side — default Recentes + cabeçalho funciona (P1b) (#2625) 🚀
- fix: P3 — header do drawer não encavala o X + cor tokenizada (#2626) · `DS` 🚀
- feat: tela-linda slice 1 — Pills.tsx tokeniza ESTADO, preserva CATEGORIA (#2655) · `DS` 🚀
- feat: tela-linda slice 2 — 9 componentes limpo-semânticos → tokens (#2660) · `DS` 🚀
- fix: status-dot compara EN canon (active/inactive) — corrige cor sempre vermelha (#2665) 🚀
- fix: lupa da busca não encavala + Auditoria entra em Operações (#2685) 🚀
- fix: encaixa atalhos de teclado no rodapé (remove FAB flutuante) (#2778) 🚀
- refactor: cor de status crua → token semântico DS (18 → 0) (#3387) 🚀
- feat: Import — drag-and-drop que a UI já prometia + teclado no dropzone [C] (#5937) 🚀
- fix: o veredito que mandava NÃO aplicar o protótipo era de junho e media artefato morto [C] (#6294) 🚀
- feat: o Mapa sai do Google e vai pro OSM — Onda 3 da paridade, a 1ª mudança que o cliente VÊ [C] (#6303) 🚀
- feat: Cliente/Create aceita destino e campos de lead (thread Crm/06, PR 1) [CL] (#8648) 🚀
- feat: Grupos de cliente em Inertia — thread 03 [CL] (#8722) 🚀
- feat: Cliente/Edit parametrizado para editar lead [CL] (#8755) 🚀
- feat: contrato cliente-index derivado do alvo — thread 01 [CL] (#9238) 🚀
- feat: /contacts?type=X redireciona para /cliente?type=X — thread 04 [CL] (#9239) 🚀
- feat: lista segue o protótipo — foto na célula Cliente e coluna Última OS — thread 02 [CL] (#9414) 🚀
- refactor: apaga a casca Blade da lista de contatos — thread 04 [CL] (#9411) 🚀
- fix: ClienteUltimaOsTest pede a versão do Inertia ao middleware [CL] (#9419) 🚀
- fix: extrato e envio por e-mail recusam contato de outra empresa (Tier 0) (#9975) 🚀
- refactor: cutover F5 — mapa, importação, cadastro, edição e extrato só em React (#10007) 🚀
- feat: tabela de preço no próprio cliente, além do grupo (P-087) (#10183) 🚀
- feat: sinal mínimo por cliente para liberar a produção (P-025) (#10189) 🚀
- fix: busca de cliente da venda casa cada palavra em separado [F] (#10719) 🚀
- fix: extrato por e-mail, desconto e anotação da gaveta mostram a recusa do servidor [F] (#10854) 🚀
- fix: excluir exige "Remover cliente", conta todos os vínculos e a ficha mostra a recusa [F] (#10933) 🚀
- feat: filtro Excluídos e Restaurar na lista de clientes [F] (#10945) 🚀
- fix: anexos e extrato exigem ver clientes; ativar/desativar aplica o estado pedido [F] (#10955) 🚀
- fix: desconto no extrato grava de verdade e exige discount.manage [F+C] (#11076) 🚀
- fix: ficha respeita "só os próprios" pelo número e remove 8 rotas sem permissão (#11109) 🚀
- fix: endereços de entrega mostram quando o servidor recusa (#11110) 🚀
- fix: cadastro e edição em página inteira não ficam mais em branco [F+C] (#11305) 🚀
- feat: lista de clientes no desenho do protótipo — linha, título e KPIs [F+C] (#11306) 🚀
- fix: gaveta de 760px monta dentro do .cockpit e recebe a fonte e os tokens do DS [F+C] (#11307) 🚀
- feat: barra de filtros da lista no desenho do protótipo — busca primeiro, Grupo e contador total [F+C] (#11309) 🚀
- feat: menus da lista no desenho do protótipo — Mapa de clientes e Ativar/Desativar cadastro [F+C] (#11310) 🚀
- fix: Contatos — tipo PF/PJ na gaveta, textos em português e KPIs no tema escuro (onda A · 2/2) (#11492) 🚀
- fix: gaveta de Contatos — Pessoas carrega, e-mail legado sem falso erro, abas em paralelo (onda A · 1/2) (#11491) 🚀
- fix: "Com saldo" conta quem tem saldo a receber, não só os vencidos (A-15) [C] (#11523) 🚀
- feat: Classificação alinhada e endereço da nota fiscal como cartão Principal [F+C] (#11644) 🚀
- fix: lista de Contatos com a forma do protótipo — tabela, filtros, busca, nome e KPIs [M+C] (#11745) 🚀
- fix: cantos da tabela em 8px e bloco do nome até 260px, para caber em 1280px [M+C] (#11748) 🚀
- fix: gaveta de Contatos com o véu, a sombra, o nome e as abas do protótipo [M+C] (#11769) 🚀
- feat: topo da gaveta de Contatos no desenho do protótipo — selo do cadastro, documento, cidade e atalhos [M+C] (#11778) 🚀
- fix: blocos da gaveta colados e abas na margem do topo, como o protótipo [M+C] (#11792) 🚀
- fix: aba Identificação da gaveta como o protótipo, com Inscrição municipal [M+C] (#11803) 🚀
- fix: aba Contato da gaveta como o protótipo — ordem, canal em lista e dica embaixo [M+C] (#11805) 🚀
- fix: formulários da aba Endereço no desenho do protótipo [M+C] (#11809) 🚀
- fix: tema escuro de Contatos igual ao protótipo — textos, tabela, aba ativa e gaveta [M+C] (#11802) 🚀
- fix: aba Classificação da gaveta — Segmento em lista e rótulos como o protótipo [M+C] (#11806) 🚀
- fix: aba Comercial da gaveta na ordem e na forma do protótipo [M+C] (#11808) 🚀
- fix: sub-abas de Operações na horizontal, como o protótipo [M+C] (#11811) 🚀
- fix: folga de 14px acima da tabela e destaque roxo no endereço da nota fiscal [C] (#11956) 🚀
- fix: exportar, anexos e ações respeitam permissão do papel e "só os próprios" (#12036) 🚀
- fix: fornecedor cadastrado aparece na compra e na aba Fornecedores [W+C] (#12126) 🚀
- fix: papel e tipo andam juntos em todo caminho de cadastro [W+C] (#12133) 🚀
- feat: comando que alinha tipo e papéis dos cadastros antigos [W+C] (#12139) 🚀
- fix: linha acima das abas, como na Fabricação [F+C] (#12219) 🚀
- feat: "Cobrança por" na aba Contato — WhatsApp e e-mail, só WhatsApp ou só e-mail [W+C] (#12270) 🚀
- feat: a ficha do cliente mostra a mensalidade da Recorrência com faturas e NFS-e [W+C] (#12797) 🚀
- fix: abas da ficha com teclado e URL, tokens do DS e tipo em PT-BR (scorecard 89) (#12818) 🚀
- fix: lista e gaveta de clientes sem defeitos de a11y e sem pendência inventada (scorecard 89) (#12820) 🚀
- fix: a aba Documentos e notas volta a abrir [W+C] (#13341) 🚀
- fix: abrir o cliente pelo link abre a ficha dele [W+C] (#13340) 🚀

### whatsapp — 81 (+29 manutenção)
- fix: inbound usa hora real do evento, não now() (fuso London na fila) (#2057) 🚀
- refactor: dedup formatBytes → re-export de @/Lib/utils (#2346) 🚀
- feat: US-WA-302 assignee picker na Caixa Unificada V4 (PR-1/10) (#2503) 🚀
- feat: US-WA-303 composer completo — templates + macros + variáveis (PR-2/10) (#2506) 🚀
- feat: US-WA-301 filas DB whatsapp_queues + painel QueuesSheet (PR-3/10) (#2507) 🚀
- feat: US-WA-305 mover conversa entre filas — queue_override (PR-4/10) (#2509) 🚀
- feat: US-WA-304 drawer Canais e contas in-place (PR-5/10) (#2511) · `DS` 🚀
- feat: US-WA-307 + Nova conversa — find-or-create + thread aberta (PR-6/10) (#2512) 🚀
- feat: US-WA-306 broadcast FASE 1 — pre-flight LGPD + draft auditável (PR-7/10) (#2514) 🚀
- hotfix: caixa unificada — queuesAdmin degrade gracioso (incidente 'carregando canais 500') (#2515) 🚀
- feat: pacote polish V2 — SLA pill, cheat-sheet, lightbox, mobile tabs, favoritos, transcript, apresentação (PR-8/10) (#2517) 🚀
- feat: PR-9 IA na thread — resumir, perguntar, sugerir resposta (PR-9/10) (#2518) 🚀
- fix: touch() upsert portável MySQL+SQLite (#2650) 🚀
- fix: enforce 1 grant ativo por (canal,user) em channel_user_access (#2648) 🚀
- fix: typo $i_ no AuthStateDriftCheckTest derrubava regression-guard Baileys (LC-bug-2) (#2669) 🚀
- fix: macro_variant_id no $fillable de Message (A/B tracking persiste) (#2646) 🚀
- fix: dispara CSAT na transição open→resolved do inbox (US-GOV-019) (#2672) 🚀
- fix: auditor do flip-flop ACL canal (revoke/reativação) + auditor de corruptores SQLite (#2689) 🚀
- fix: remove spoofable IP-whitelist fallback from whatsmeow webhook auth (#2726) 🚀
- fix: religa recebimento — segredo na URL do webhook whatsmeow (incidente 2026-06-16, pós-#2726) (#2812) 🚀
- feat: canário do webhook (Fase 1 perda-zero, detecção <5min do #2726) (#2828) 🚀
- fix: caixa unificada — filtro media_inbound_24h lê messages, não whatsapp_messages legacy (#2944) 🚀
- feat: banner "canal caiu — religar" na Caixa + whatsmeow:health-probe (US-WA-308/309) (#2956) 🚀
- feat: Caixa — Guia (troubleshooters + trilhas) · port inbox-cur (#2971) 🚀
- feat: Caixa — notas internas por-mensagem · port inbox-cur (PR-2) (#2972) 🚀
- feat: Caixa — Reconectar canal via QR in-place (port Cowork · piloto da catraca) (#2974) 🚀
- fix: tela do QR fecha sozinha ao parear o canal (#2979) 🚀
- fix: label da tela Caixa Unificada → Atendimento (#2981) 🚀
- fix: ESLint ratchet — deps do effect de auto-close (#2979 follow-up) (#2983) 🚀
- fix: health-probe corrobora channel_health com mensagem real (anti falso "fora do ar") (#2985) 🚀
- feat: Fase B parte 2 — comando re-subscribe LoggedOut nos canais existentes (#2997) 🚀
- feat: Fase B — assina LoggedOut no WuzAPI (detecção de logout em segundos) (#2994) 🚀
- feat: probe detecta queda invisível (ADR 0287) + ADRs 0288/0289 + índice (roadmap saúde de canal) (#3003) 🚀
- feat: observabilidade de canal — snapshot + alerta canal-down + uptime% (ADR 0288) (#3005) 🚀
- feat: alerta canal-down via Centrifugo + mcp_alertas_eventos (ADR 0288 fase 2) (#3017) 🚀
- fix: remover --stop-when-empty do queue:work — corta latência de msg entrante (~30s→~1-3s) (#3022) 🚀
- fix: banner canal-caiu business-wide (qualquer conta vê) — rebase de #2964 (#3029) 🚀
- fix: probe whatsmeow no health-probe (detect-only) — queda deixa de ser invisível (#3055) 🚀
- feat: US-WA-311 triagem no inbox (promove E2 do plano) (#3074) 🚀
- fix: renomeia makeWmChannel duplicado em 2 testes (fatal Cannot redeclare) [CC] (#3439) 🚀
- feat: canal público de feedback — o cliente reporta sem o [W] no meio [CC] (#4413) 🚀
- feat: trio da CaixaUnificada — nasce o casos.md com 16 UC ancorados em teste [C] (#6190) · `DS` 🚀
- fix: dias_ativos_30d nunca era calculado — alias no agregado + catch silencioso [C] (#6293) 🚀
- feat: título da Caixa Unificada 14px → 22px pelo token do DS [C] (#7910) 🚀
- fix: status do whatsmeow lia a resposta errada — modal Reconectar não fechava [W+C] (#7940) 🚀
- fix: re-pina WuzAPI — QR voltava "failed to Connect" [W+C] (#7934) 🚀
- fix: chip do canal legível no tema escuro [CL] (#8244) 🚀
- fix: atendimento do app em Modules/Whatsapp — conserta o UI architecture gate do main [CL] (#9471) 🚀
- fix: aviso de OS do Repair filtra empresa e respeita opt-out LGPD [W+C] (#9725) 🚀
- feat: bot de atendimento com menu (opção → fila, nome, humano), atrás de flag [C] (#9877) 🚀
- feat: disparo real de campanha com salvaguardas anti-ban, atrás de flag [C] (#9863) 🚀
- fix: OpcaoMenu vira type para o router.put aceitar o payload (TS2322) [C] (#9939) 🚀
- feat: notificador reutilizável de aviso automático ao cliente [C] (#9817) 🚀
- feat: liga o contrato AvisaClienteWhatsapp ao notificador (US-WA-319) (#9992) 🚀
- feat: Instagram, Messenger e e-mail na mesma Caixa Unificada — recebimento (US-WA-329 fatia 1) (#9969) 🚀
- fix: fecha o webhook Baileys — fail-closed no HMAC e remove as 2 rotas mortas (ADR 0202) (#10427) 🚀
- fix: tira "Time" do menu Atendimento — a rota devolve JSON cru (#10449) 🚀
- fix: webhook Meta recusa evento quando meta_app_secret está vazio (#10434) 🚀
- fix: SUPERFICIE.md com drift no main depois de #10449 + #10434 (#10591) 🚀
- feat: aviso de status da OS leva o link do portal da empresa [W+C] (#11135) 🚀
- fix: troca de conversa não é mais desfeita pela atualização automática [W+C] (#12195) 🚀
- fix: grava o histórico que o celular reenvia ao reparear o whatsmeow (#12197) 🚀
- feat: comando que importa o histórico que ficou só no WuzAPI (#12198) 🚀
- fix: importação do histórico casa a conversa do tempo real e cria as novas como resolvidas (#12202) 🚀
- fix: reenviar a inscrição de eventos não apaga mais o segredo do webhook (#12220) 🚀
- fix: faixa de reconectar some ao parear e lista de conversas rola [W+C] (#12222) 🚀
- feat: transcrição de áudio por canal de atendimento, com uso para cobrança [W] (#12242) 🚀
- feat: saída padrão do canal na criação e na edição (#12455) 🚀
- fix: whatsmeow tenta sem o nono dígito quando o WhatsApp não acha o número (#12481) 🚀
- fix: nome do cliente em linha própria no cabeçalho da conversa (#12863) 🚀
- fix: isolamento por canal, mídia privada e envio confiável, 11 correções da auditoria [W+C] (#13262) 🚀
- fix: entregue e lido chegam nas mensagens do whatsmeow [W+C] (#13544) 🚀
- fix: código do Delphi sempre visível no cabeçalho da conversa [W+C] (#13416) 🚀
- fix: perfil do cliente exige acesso ao canal [W+C] (#13021) 🚀
- fix: atribuir conversa e ver métricas exigem a própria permissão [W+C] (#13212) 🚀
- fix: abrir mídia exige acesso ao canal da conversa [W+C] (#13582) 🚀
- feat: Atendimento em três abas e cabeçalho de Conversas só com ações da tela [W+C] (#13704) 🚀
- fix: canal caído avisa a equipe no sino e repete a cada dia enquanto durar [W+C] (#13709) 🚀
- fix: estado vazio dos Modelos volta a receber o ícone pela prop que existe [W+C] (#13718) 🚀
- fix: queda e reconexão do canal chegam na Caixa em tempo real [W+C] (#13716) 🚀
- fix: mensagem de antes da abertura não conta mais como primeira resposta [W+C] (#13728) 🚀

### patrimonio — 68 (+42 manutenção)
- fix: index() de Bens exige asset.view, como create() já exigia [CL] (#7008) 🚀
- fix: subconsulta de revoke passa a filtrar business_id — vazamento Tier 0 [CL] (#7011) 🚀
- fix: o orWhereNull do dashboard escapava do filtro de tenant [CL] (#7018) 🚀
- fix: o playbook mandava escrever a trava num Request que nunca roda [C] (#7016) 🚀
- fix: destrava os 2 testes Tier 0 do Patrimônio — 0 assertions → 26 [CL] (#7020) 🚀
- feat: ADR 0394 — endereço de UI é Pages/Patrimonio/**; a frente de telas destrava [W] (#7029) 🚀
- fix: as 28 chaves que faltavam no pt/lang.php e caíam no inglês [C] (#7031) 🚀
- feat: a thread 06 vira FRENTE — 7 threads, uma por tela [C] (#7033) 🚀
- fix: o gate de Manutencoes era insatisfazivel E anulado — os dois defeitos do mesmo if [C] (#7034) 🚀
- feat: migra a listagem de Bens de Blade para Inertia/React [CC] (#7035) 🚀
- feat: Painel em Inertia + o _shared que as telas 08-12 herdam [CL] (#7040) 🚀
- fix: a tabela de Bens NUNCA chegava ao browser — guarda `! inertia()` [CC] (#7047) 🚀
- fix: a catraca Tier 0 da garantia morreu no #7040 — volta a rodar, e a morder [CC] (#7048) 🚀
- feat: Alocacoes migrada de Blade pra Inertia — 3a tela, reusa o `_shared` [C] (#7046) 🚀
- feat: Configuracoes migra de 3 blades para 1 tela Inertia [C] (#7044) 🚀
- feat: migra a listagem de Manutencoes de Blade para Inertia/React [C] (#7045) 🚀
- fix: Alocações e Manutenções tinham o MESMO defeito de Bens — guarda `! inertia()` [CC] (#7053) 🚀
- feat: trava de saldo na alocação — thread 02 (Tier 0) [C] (#7062) 🚀
- fix: Painel migra pro PageHeader canon — destrava o ratchet vermelho no main [C] (#7109) · `DS` 🚀
- fix: o header do Painel alinha com os cards — `px-6` do canon dobrava com o `p-6` [C] (#7115) 🚀
- feat: o Painel ganha a forma do protótipo — header, chips, seções e ações [C] (#7133) 🚀
- fix: a aba dizia "Ativos" e o h1 da mesma tela dizia "Bens" [C] (#7159) 🚀
- feat: header ganha o selo de frescor e a linha de contexto do prototipo [C] (#7161) 🚀
- feat: icone no resumo e selo da categoria dominante no painel [C] (#7157) 🚀
- feat: contrato de tela da lista de Bens + as âncoras que ele lê [C] (#7165) 🚀
- feat: contador de manutencoes abertas na aba, deferido [C] (#7162) 🚀
- fix: tira 8 links que abriam página em branco (create/edit só-ajax) [C] (#7810) 🚀
- feat: drawer "Adicionar recurso" — cadastro de bem sem sair da lista [C] (#7832) · `DS` 🚀
- fix: drawer avisa quando a empresa não tem categoria de ativo [C] (#7837) · `DS` 🚀
- fix: tira do ar as 4 rotas show que chamavam view inexistente [W+C] (#7904) 🚀
- feat: thread 13 — aba Auditoria vira deep-link para o Modules/Auditoria [W+C] (#7916) 🚀
- feat: recorte Garantia crítica dentro de Bens, no servidor [CL] (#8211) 🚀
- fix: garantia crítica e baldes do Painel pela garantia mais recente [CL] (#8231) 🚀
- fix: chip Garantia crítica do Painel abre Bens já no recorte [CL] (#8237) 🚀
- feat: recorte Em manutenção dentro de Bens, no servidor [CL] (#8240) 🚀
- fix: coluna Bem da tabela de Bens deixa de ter 0px [CL] (#8246) 🚀
- fix: coluna Bem da tabela de Manutenções deixa de ter 0px [CL] (#8248) 🚀
- fix: edição de bem não alcança garantia de outra empresa (Tier 0) [CL] (#8253) 🚀
- feat: editar bem em drawer — thread 17 [CL] (#8258) · `DS` 🚀
- fix: gravar manutenção não alcança outra empresa (Tier 0) [CL] (#8260) 🚀
- feat: drawer de detalhe do bem com devoluções 1:N [CL] (#8261) · `DS` 🚀
- feat: alocar, editar e devolver em drawer, com Excluir devolução — thread 18 [CL] (#8262) · `DS` 🚀
- fix: espaçamentos do drawer de detalhe do bem pelo protótipo [CL] (#8269) · `DS` 🚀
- feat: manutenção em drawer — thread 19 [CL] (#8264) · `DS` 🚀
- fix: Painel concorda em número e nomeia o bem Sem categoria [CL] (#8275) 🚀
- fix: assert do UC-BENS-10 que reprovava sempre [CL] (#8271) 🚀
- fix: altura de linha do cabeçalho do drawer do bem [CL] (#8281) · `DS` 🚀
- fix: /asset/settings só com index e store — thread 20 [CL] (#8272) 🚀
- fix: /asset/revocation redireciona para Alocações — thread 16 [CL] (#8286) 🚀
- fix: excluir o bem apaga as garantias dele; comando para as órfãs [CL] (#8293) 🚀
- fix: fechar o drawer de Alocações devolve o foco a quem o abriu [CL] (#8292) · `DS` 🚀
- fix: sub-menu sem o ghost Devoluções [CL] (#8297) 🚀
- fix: linha do nome no cartão de alocação igual ao protótipo [CL] (#8308) 🚀
- feat: "Enviar pra manutenção" pela linha do bem [CL] (#8310) 🚀
- feat: "Enviar pra manutenção" no rodapé do drawer do bem [CL] (#8316) · `DS` 🚀
- fix: /asset/revocation sem edit e update mortos [CL] (#8317) 🚀
- fix: fechar o drawer de Manutenções devolve o foco a quem o abriu [CL] (#8333) · `DS` 🚀
- feat: ADR 0430 reabre a retenção LGPD como anonimização e corrige as chaves do retention.php [CL] (#9211) 🚀
- feat: depreciação gerencial linear no valor residual (US-ASSET-009) [C] (#9881) 🚀
- fix: alocação só com bem e pessoa da empresa, e saldo na edição (lote 0.1) [W+C] (#10403) 🚀
- fix: responsável e destinatário de aviso só da própria empresa (lote 0.2) [W+C] (#10511) 🚀
- fix: bem só com categoria e local da própria empresa (lote 0.3) [W+C] (#10513) 🚀
- fix: view_own só alcança a própria manutenção e o painel confere permissão (lote 0.5) [W+C] (#10517) 🚀
- fix: devolvido da lista de alocações só da própria empresa (lote 0.4) [W+C] (#10516) 🚀
- feat: excluir bem pelo AlertDialog do DS, com falha visível (lote 2.2) [C] (#10445) 🚀
- feat: estado de erro quando a carga deferida falha, nas 5 telas (lote 2.1) [C] (#10486) 🚀
- fix: a carga deferida que falha não abre o modal do Inertia por cima do estado de erro (#10557) 🚀
- fix: excluir manutenção pelo AlertDialog do DS, com falha visível [C] (#10963) 🚀

### crm — 66 (+31 manutenção)
- fix: vendas do cliente aparecem no drawer (SalesTab self-fetch) (#2437) · `DS` 🚀
- fix: avisar "já existe cadastro" em vez de erro 500 ao salvar CNPJ duplicado (#2444) 🚀
- fix: gate de módulo real no endpoint de veículos — a rota afirmava um guard que não existia [C] (#5725) 🚀
- fix: o teste do gate de veículos AGORA RODA — 3 fixtures erradas, achadas rodando [C] (#5729) 🚀
- fix: declara `crm_module` no catálogo do pacote — salvar a tela apagava o CRM em silêncio [C] (#6302) 🚀
- feat: Acompanhamentos em Inertia — lista + contrato + trio (thread 03) [CL] (#8352) 🚀
- feat: Leads em Inertia com detalhe em drawer — thread Crm/02 [CL] (#8370) · `DS` 🚀
- feat: Painel do CRM em Inertia — PT-04 + contrato + trio (thread 04) [CL] (#8369) 🚀
- fix: getLeadsListQuery sem colunas de nome removidas de contacts [CL] (#8373) 🚀
- fix: ticket médio e saldo da pessoa deixam de sair 0 (D8 do mapa Mobile) (#8479) 🚀
- fix: ficha do lead (/crm/leads/{id}) só abre type = lead [CL] (#8645) 🚀
- feat: Acompanhamentos — adicionar, editar e excluir em Inertia (thread 07, PR-a) [CL] (#8649) 🚀
- feat: formulário de lead em Inertia pelo Cliente/Create (thread Crm/06, PR 2) [CL] (#8650) 🚀
- feat: acompanhamento recorrente em Inertia — adicionar e editar (thread 07, PR-b) [CL] (#8678) 🚀
- feat: "Adicionar registro" de acompanhamento em Inertia (thread 07, PR-b2) [CL] (#8680) 🚀
- fix: antecipado só aceita contato, usuário e fatura do negócio — thread 07 PR-c1 [CL] (#8734) 🚀
- fix: ScheduleLogController captura Exception de verdade, 404 fora do negócio [CL] (#8771) 🚀
- feat: editar lead abre o Cliente/Edit; update e destroy só em lead do negócio [CL] (#8756) 🚀
- feat: notificação no acompanhamento antecipado — thread 07 PR-c4 [CL] (#8907) 🚀
- fix: registro de acompanhamento segue o escopo de quem lê e confere o negócio — thread 10 [CL] (#9088) 🚀
- fix: login de contato só edita login de contato do próprio negócio — achado da thread 16 [CL] (#9315) 🚀
- fix: exclusão em massa de chamadas respeita "só os meus" — achado B2 da thread 12 [CL] (#9302) 🚀
- fix: campanha só alcança contato do próprio negócio — achado A1 da thread 11 [CL] (#9293) 🚀
- feat: Login de contatos em React atrás da flag OFF — thread 16 F3 [CL] (#9299) 🚀
- feat: Configurações do CRM em React atrás da flag OFF — thread 15 (F3) [CL] (#9310) 🚀
- feat: Pedido de ordem em React atrás da flag OFF — thread 17 F3 [CL] (#9312) 🚀
- fix: dados dos Relatórios exigem admin, como a tela — achado C1 da thread 13 [CL] (#9298) 🚀
- feat: Registro de chamadas em Inertia atrás da flag useV2CrmChamadas (OFF) — thread 12 F3-1 [CL] (#9333) 🚀
- feat: Campanhas em Inertia atrás da flag useV2CrmCampanhas (OFF) — thread 11 F3-1 [CL] (#9332) 🚀
- feat: Propostas em React atrás da flag OFF — thread 14 (F3) [CL] (#9301) 🚀
- feat: tela React do Registro de chamadas (atrás da flag OFF) — thread 12 F3-2 [CL] (#9334) 🚀
- refactor: consultas dos Relatórios em métodos próprios — thread 13 F3, preparo [CL] (#9336) 🚀
- feat: tela React de Campanhas (atrás da flag OFF) — thread 11 F3-2 [CL] (#9335) 🚀
- feat: Relatórios em Inertia atrás da flag useV2CrmRelatorios (OFF) — thread 13 F3-1 [CL] (#9340) 🚀
- feat: tela React dos Relatórios (atrás da flag OFF) — thread 13 F3-2 [CL] (#9341) 🚀
- feat: funil de vendas em kanban + ADR 0441 (sai da depreciação do pipeline) [C] (#9883) 🚀
- feat: Início do portal do contato em React atrás da flag — thread 18 [CL] (#10023) 🚀
- feat: Perfil do portal do contato em React atrás da flag — thread 19 [CL] (#10041) 🚀
- feat: captura pública de lead com origem e UTM, direto no funil [C] (#9973) 🚀
- feat: chamado de garantia com SLA — abertura com prazo por tipo, fila e responsável (US-CRM-094 fatia 1) (#9984) 🚀
- feat: segmentação RFM por cliente, com contrato para campanha e régua [C] (#9970) 🚀
- feat: abas do módulo no topo das 10 telas, a mesma lista do sidebar [W+C] (#10558) · `DS` 🚀
- fix: importação de leads do marketplace reaproveita só lead da própria empresa (#10907) 🚀
- fix: abas do topo seguem a permissão da rota e recarregam quando a tela é Blade (#11504) 🚀
- fix: gavetas, janelas e menus do CRM montam dentro do .cockpit (#11506) 🚀
- feat: pendências produção × protótipo — cabeçalho, Painel, Acompanhamentos, Leads e aba Garantia (CRM-10..33) [W+C] (#11510) 🚀
- fix: botão Ações da linha no tamanho do protótipo [F+C] (#11563) 🚀
- feat: Marketplace B2B ligado e em React, com save() validado por empresa [F+C] (#11574) 🚀
- feat: Modelo de proposta em React, onda 1 [F+C] (#11570) 🚀
- fix: Leads e Acompanhamento iguais ao protótipo + "Etapa do funil" [F+C] (#11630) 🚀
- feat: usabilidade das 15 telas do CRM — só apresentação (onda F) (#12358) 🚀
- feat: onda F-backend — rotas JSON e telas que as consomem (8 itens) (#12368) 🚀
- fix: Extrato da gaveta do cliente na forma do protótipo, e-mail na página cheia [F+C] (#12607) 🚀
- fix: Vendas da gaveta do cliente com o visual do protótipo, consulta completa mantida [F+C] (#12614) 🚀
- refactor: F5 de Configurações, Pedidos, Marketplace e Modelo de proposta [CC] (#12689) 🚀
- fix: proposta só aceita contato do próprio negócio [W+C] (#13075) 🚀
- fix: envio de campanha pela Blade exige permissão e não reenvia [W+C] (#13156) 🚀
- fix: crons do acompanhamento sem empilhar e de plataforma [W+C] (#13162) 🚀
- fix: reserva do portal grava o contato logado num local da empresa [W+C] (#13142) 🚀
- fix: pedido do portal grava o contato logado e o total do servidor [W+C] (#13114) 🚀
- fix: campanha não sai duas vezes e proposta respeita quem recusou e-mail [W+C] (#13539) 🚀
- fix: permissão conferida nas portas que a auditoria deixou abertas [W+C] (#13538) 🚀
- fix: lead sem celular é salvo e campanha sai pela conta de e-mail da empresa [W+C] (#13574) 🚀
- fix: ficha do lead abre como página depois de salvar, com a mensagem [W+C] (#13621) 🚀
- fix: textos do CRM em português: Lead, não Conduzir [W+C] (#13637) 🚀
- feat: excluir lead pela lista nova, com confirmação pelo nome (#13679) 🚀

### design-sync — 60 (+156 manutenção)
- feat: conclui o loop — push git→espelho + sentinela vivo (drift 0) [CC] (#3997) 🚀
- feat: loop design→code otimizado (diff-first) + ds-project-diff.mjs testado [CC] (#4099) 🚀
- refactor: ds-token-diff companion-aware + remove tool reinventado + salva protocolo [CC] (#4100) 🚀
- feat: ds-push — orquestrador determinístico do PUSH git→espelho [CC] (#4102) 🚀
- feat: ds-token-version — semver + changelog do pacote de tokens [CC] (#4103) 🚀
- fix: bloquear download truncado e preview incompleto (#5910) 🚀
- fix: consolidar fonte executável única (#5914) 🚀
- fix: restaurar runtime completo dos drawers (#5915) 🚀
- fix: 3a guarda do lerPayload — o ENVELOPE do get_file escapava das duas [C] (#6023) 🚀
- feat: .md do Cowork deixa de ser descartado — pousa em design-docs/ [C] (#6085) 🚀
- feat: gerador de payload em partes — o par produtor do applier (#6138) 🚀
- fix: piso de persistência — parte minúscula é inaplicável (#6139) 🚀
- fix: fecha regressões do protocolo Code Design (#6147) 🚀
- fix: o gerador truncava o bundle EM SILÊNCIO — 7 arquivos nunca desceram [C] (#6187) 🚀
- fix: a âncora do Cowork nasce resolvível — normaliza na entrada, não no espelho [C] (#6189) 🚀
- fix: o roteamento de .md criou um CANON-SOMBRA de 30 arquivos fora de todo gate [C] (#6326) 🚀
- fix: fecha os 3 achados da rodada 4 e registra as 4 refutações no ledger [C] (#6414) 🚀
- feat: o ALVO de uma seção vira medida executável (PR-A1) [C] (#6681) 🚀
- feat: aviso pré-recibo de base envelhecida (LC-20) no status.mjs [C] (#6896) 🚀
- feat: smoke em ambiente controlado — ADR 0390, host no recibo, job de CI + consumidor [C] (#6905) 🚀
- feat: ALVO do Painel da Jana exportado por máquina — e ela aprendeu a esperar carga em fases [C] (#6918) 🚀
- feat: 4 arquivos do ciclo Jana 04/09 descem pela rota inline da ADR 0389 (liberada por [W]) [C] (#6933) 🚀
- fix: alvo do Painel da Jana re-medido contra o espelho pós-#6940 (1022 → 1038) [C] (#6943) 🚀
- feat: a recusa do transporte vira DEVOLUTIVA ao design, e o mapa para de omitir o pedido [C] (#6945) 🚀
- feat: recepção do handoff ZIP em 1 comando — extrai, audita, regera e valida [C] (#7201) 🚀
- feat: live-only vira subproduto do import — o ZIP dispensa a sessão logada [C] (#7202) 🚀
- fix: o ds-push ensinava a ordem errada do próprio loop (#7458) 🚀
- fix: o import honra o .gitignore e reconcilia o _ds/ pela ÁRVORE [C] (#7470) 🚀
- fix: os 3 instrumentos do espelho param de mentir e de ficar mudos [C] (#7471) 🚀
- fix: a trava do DS + import do handoff 27 [C] (#7477) 🚀
- feat: PR-A5 — o pacote do espelho sai por máquina, como artifact [C] (#7480) 🚀
- feat: PR-A9 — dependência de DS declarada e verificada (nunca escrita) [C] (#7478) 🚀
- feat: PR-A9 completo — DS por DONO, convertido na APLICAÇÃO [C] (#7482) 🚀
- fix: o --compare-bundle enxerga o DONO do espelho — o do Felipe estava cego [C] (#7487) 🚀
- feat: PR-A6 — placar de tela como bot de PR, medido pelo CONTEÚDO [C] (#7486) 🚀
- feat: PR-A2 — cálculo derivado de cor só roda após caso de valor conhecido (#7483) 🚀
- feat: PR-A7 — o pedido de seção vira DERIVADO, e a sessão nasce lida [C] (#7485) 🚀
- feat: o DoD gerado ensina o exit 2 do --check — senão o estranho conserta a tela errada [C] (#7492) 🚀
- feat: PR-A3 — o ALVO versionado vira gate, e reprova nomeando o slot [C] (#7488) 🚀
- feat: PR-A8 — o placar da LISTA, com estado DERIVADO (ninguem escreve) [C] (#7493) 🚀
- fix: as 4 telas aplicadas voltam a valer — e os recibos que nao valiam caem [C] (#7499) 🚀
- fix: o funil volta a andar — 4 recibos de teste + lane de arvore deixa de ser invisivel [C] (#7507) 🚀
- fix: 59 pares já analisados param de pedir análise — o recibo morreu, o trabalho não [C] (#7518) 🚀
- fix: os 4 maps STALE voltam a provar comparação — e 1 âncora estava errada em +16 [C] (#7539) 🚀
- feat: a rota ZIP importa a conta do Felipe — e grava no espelho DELE [F+C] (#7656) 🚀
- fix: importação do zip do Felipe passa sem conserto à mão — CRLF, cópia do DS, R4 e ref em subpasta [F+C] (#7672) 🚀
- fix: import de árvore deixa de apagar os _saida do Code e passa a dizer o que poda [C] (#7800) 🚀
- feat: retorno Code → Cowork pelo DesignSync, com trava no import [C] (#7888) 🚀
- feat: retorno de canon mergeado ao Cowork sem opt-in + mensagem honesta [C] (#7891) 🚀
- feat: alvo.mjs mede os 3 modos da sidebar — thread 15 do playbook [C] (#7967) · `DS` 🚀
- fix: alvo.mjs fixa o mouse fora da sidebar antes de medir [CL] (#8089) · `DS` 🚀
- feat: um git, dois projetos no Claude Design — pendências, conferência e lembrete [W+C] (#8168) 🚀
- feat: conferir do projeto-cópia também prova o espelho [W+C] (#8198) 🚀
- fix: re-ancora os 25 .map.json + re-mede os gap.md após o handoff (43) [CL] (#8195) 🚀
- feat: ALVO financeiro--dre--index medido (thread 09) [CL] (#8207) 🚀
- feat: ALVO lote 2 de Vendas — importacao · pedidos · caixa [CL] (#8209) 🚀
- fix: --conferir prova .md e para de afirmar verificação que não gravou [CL] (#8299) 🚀
- feat: projeto mobile no painel + rota cópia-fiel no receber-handoff [CL] (#8509) 🚀
- feat: alvo.mjs aceita --clicar em cadeia — thread 07 da Forja [CL] (#8948) 🚀
- feat: --verificar-pacote confere sync/ x árvore e falha ao divergir [CL] (#9404) 🚀

### relatorios — 58 (+11 manutenção)
- feat: Compras e vendas em Inertia atrás de ?tela=nova — thread 07 [CL] (#8926) 🚀
- fix: filtros de Compras e vendas com a largura certa — thread 07 [CL] (#8961) 🚀
- fix: filtros da Comissão por vendedor com a largura certa [CL] (#8963) 🚀
- fix: despesa só dos locais permitidos do usuário (Tier 0) [CL] (#8986) 🚀
- feat: Despesas em Inertia atrás de ?tela=nova — thread 07 [CL] (#8977) 🚀
- feat: Grupos de clientes em Inertia atrás de ?tela=nova — thread 07 [CL] (#8989) 🚀
- feat: Produtos em tendência em Inertia atrás de ?tela=nova — thread 07 [CL] (#9002) 🚀
- fix: id da request vira inteiro antes de entrar cru no SQL — 6 relatórios (Tier 0) [CL] (#9008) 🚀
- fix: /reports/stock-details exige stock_report.view (Tier 0) [CL] (#9010) 🚀
- feat: Pagamentos de venda em Inertia atrás de ?tela=nova, com tabela paginada no servidor — thread 07 [CL] (#9016) 🚀
- feat: Pagamentos de compra em Inertia atrás de ?tela=nova, com tabela paginada — thread 07 [CL] (#9020) 🚀
- feat: Caixa (registro) em Inertia atrás de ?tela=nova, com tabela paginada — thread 07 [CL] (#9022) 🚀
- feat: Clientes e fornecedores em Inertia atrás de ?tela=nova, com tabela paginada — thread 07 [CL] (#9023) 🚀
- feat: Lotes em Inertia atrás de ?tela=nova, com tabela paginada — thread 07 [CL] (#9024) 🚀
- feat: Compras por produto em Inertia atrás de ?tela=nova, com tabela paginada — thread 07 [CL] (#9025) 🚀
- feat: Vendas por produto em Inertia atrás de ?tela=nova, com tabela paginada — thread 07 [CL] (#9026) 🚀
- feat: Vendas por produto, aba Detalhado com compra, em Inertia atrás de ?tela=nova — thread 07 [CL] (#9027) 🚀
- feat: Vendas por produto, aba Agrupado, em Inertia atrás de ?tela=nova — thread 07 [CL] (#9029) 🚀
- feat: Validade de estoque em Inertia atrás de ?tela=nova, com tabela paginada — thread 07 [CL] (#9030) 🚀
- feat: Relatório por mesa em Inertia atrás de ?tela=nova, com tabela paginada — thread 07 [CL] (#9031) 🚀
- fix: Compra e venda só dos locais permitidos do usuário — thread 07 [CL] (#9032) 🚀
- fix: relatório por mesa só dos locais permitidos do usuário — thread 07 [CL] (#9033) 🚀
- feat: Equipe de serviço, itens por atendente, em Inertia atrás de ?tela=nova — thread 07 [CL] (#9034) 🚀
- fix: endpoint de itens por atendente com permissão e só os locais permitidos — thread 07 [CL] (#9035) 🚀
- feat: Relatório de impostos (abas entrada, saída e despesa) em Inertia atrás de ?tela=nova — thread 07 [CL] (#9036) 🚀
- feat: Relatório de impostos parte 2 — resumo "saída menos entrada" na tela nova — thread 07 [CL] (#9037) 🚀
- feat: Lucro e prejuízo em Inertia atrás de ?tela=nova — thread 07 [CL] (#9038) 🚀
- fix: estoque pelo preço de venda só com a permissão do relatório de lucro — thread 07 [CL] (#9039) 🚀
- fix: getProfit — busca por produto com binding (SQLi) e permissão do relatório de lucro — thread 07 [CL] (#9040) 🚀
- feat: abas de lucro em Inertia atrás de ?tela=nova — thread 07 [CL] (#9041) 🚀
- feat: relatório de estoque em Inertia atrás de ?tela=nova — thread 07 [CL] (#9042) 🚀
- fix: resumo do estoque (get-stock-value) só com stock_report.view e view_product_stock_value — thread 07 [CL] (#9043) 🚀
- fix: JSON do relatório de estoque sem as colunas de valor para quem não pode vê-las — thread 07 [CL] (#9044) 🚀
- fix: "Total devido" de Clientes e fornecedores abate o desconto de razão de venda — thread 07 [CL] (#9047) 🚀
- fix: tipos das telas de impostos e lucro — zera 8 erros do TypeScript ratchet — thread 07 [CL] (#9049) 🚀
- feat: Compra × Venda abre o React pelo menu — cutover thread 05 [CL] (#9097) 🚀
- feat: rastrear o rolo a partir do relatório de Lotes (US-COM-025 · UC-RLT-06) (#9703) 🚀
- feat: Despesas abre o React pelo menu — ?classico=1 mantém a Blade (#9949) 🚀
- feat: Lotes filtrados por produto, porta de entrada da consulta de produto (UC-RLT-07 · CV3) (#10936) 🚀
- fix: totais do Relatório de estoque na forma do protótipo [M+C] (#11655) 🚀
- fix: espaços dos totais do estoque iguais ao protótipo [M+C] (#11661) 🚀
- fix: tabela das telas de Estoque na tipografia do DataGrid do DS [M+C] (#11827) 🚀
- fix: tabela das demais telas na tipografia do DataGrid do DS [M+C] (#11877) 🚀
- fix: protótipo segue o Design System — busca, etiquetas, números em Mono [C] (#11892) 🚀
- fix: protótipo troca botões, chips e menu de colunas pelos do DS [C] (#11900) 🚀
- fix: paginação no desenho do Pagination do DS [M+C] (#11894) 🚀
- fix: página atual da paginação volta a ter o fundo de destaque [M+C] (#11917) 🚀
- feat: relatório Lucro por OS do grupo Gráfica [M+C] (#11903) 🚀
- fix: o último dia do período volta a entrar nos relatórios [M+C] (#12055) 🚀
- feat: usabilidade dos 21 relatórios — só apresentação (onda F) (#12357) 🚀
- feat: itens de servidor da onda F — total do período, links, ordem, CSV, participação (valor: espera [W]) (#12366) 🚀
- feat: Tendência e Grupos de clientes abrem o React pelo menu [CC] (#12698) 🚀
- refactor: F5 de Compra × Venda e Despesas, só a tela React [CC] (#12694) 🚀
- feat: oito relatórios abrem na tela nova por padrão, com link para a clássica [W+C] (#13505) 🚀
- feat: vendas por produto e vendedores abrem na tela nova, com o que só a clássica tinha (#13525) 🚀
- feat: relatório de impostos lido das notas autorizadas [W+C] (#13551) 🚀
- fix: imposto das notas por contrato, sem o núcleo importar do módulo [W+C] (#13665) 🚀
- feat: material gasto nas OS é custo no Lucro e prejuízo, ligado e configurável por empresa [W+C] (#13658) 🚀

### superadmin — 57 (+23 manutenção)
- fix: registra comando superadmin:health no ServiceProvider (#2647) 🚀
- fix: enum de subscriptions.status aceita expired/cancelled [C] (#5945) 🚀
- feat: SA-O1 — a home vira Inertia, com o trio da tela [C] (#5948) 🚀
- fix: UC-SADASH-04 não cria mais tenant (FK owner_id) — main verde [C] (#5952) 🚀
- feat: SA-O1b — KPI de MRR + tendência sem buraco na série [C] (#5955) 🚀
- feat: motivo do cancelamento passa a ser PERSISTIDO [W+C] (#5957) 🚀
- feat: SA-O2 — lista de Negócios sai do DataTables pra Inertia [C] (#5965) 🚀
- feat: SA-O2b — drawer de detalhe do negócio (PT-02) [C] (#5982) · `DS` 🚀
- fix: MRR lia a fonte ERRADA — passa a delegar ao RecurringBilling [W+C] (#5981) 🚀
- fix: revalida os casos do Dashboard — main estava vermelha e travava todo PR [C] (#6006) · `DS` 🚀
- fix: parar de consultar a tabela do RecurringBilling por query crua [C] (#6013) 🚀
- feat: o contrato de tela do F1 vira máquina [C] (#6027) 🚀
- fix: remove as 2 rotas de negócio que estavam QUEBRADAS [C] (#6048) 🚀
- feat: SA-O4a — Assinaturas sai do DataTables e vira Inertia [C] (#6064) 🚀
- feat: SA-O4b — ações por linha na tela de Assinaturas [C] (#6086) 🚀
- feat: SA-O4c — Pacotes vira grid de cards Inertia [C] (#6087) 🚀
- feat: navegação do módulo — Assinaturas no menu + o dropdown que não aparecia [C] (#6096) 🚀
- fix: uma assinatura de 2021 apagava, em silêncio, todo módulo habilitado depois dela [C] (#6290) 🚀
- fix: salvar pacote para de apagar chave que a tela não consegue mostrar [C] (#6304) 🚀
- fix: comando agendado que nao existia + schedule duplicado [C] (#7074) 🚀
- feat: Comunicador em Inertia — thread 05 (1/2) [CL] (#8342) 🚀
- feat: Configurações em Inertia com segredos mascarados — thread 05 (2/2) [CL] (#8361) 🚀
- feat: log de acesso do superadmin ao raio-X do Usuário 360 (US-SUPER-010) [CL] (#8364) 🚀
- fix: Usuario360 cria biz=99 com owner válido, sem flaky de ordem [CL] (#8398) 🚀
- feat: contratos de tela do Comunicador e das Configurações [CL] (#8504) 🚀
- feat: Minha assinatura em Inertia — thread 07 [CL] (#8669) 🚀
- fix: Minha assinatura dava 500 — moduleUtil chegava null [CL] (#8700) 🚀
- feat: página do negócio vira o drawer da lista — thread 02, PR-1 [CL] (#8706) · `DS` 🚀
- feat: Novo negócio vira drawer da lista — thread 02, PR-2 [CL] (#8714) · `DS` 🚀
- refactor: formulários Blade de assinatura levam à lista — thread 04 [CL] (#8726) 🚀
- feat: pacote vira drawer da grade, preço lido igual ao criar e editar — thread 03 [CL] (#8725) · `DS` 🚀
- feat: Adicionar assinatura no drawer do negócio [CL] (#8733) · `DS` 🚀
- feat: Páginas do site em Inertia atrás de ?tela=nova — thread 08 [CL] (#9082) 🚀
- feat: cutover de Páginas — tela React vira o padrão (MWART F5) (#10028) 🚀
- feat: tela de pagar assinatura em React atrás de flag (MWART) (#10267) 🚀
- fix: notificações saem do request e vão para a fila superadmin-mail [C] (#10973) 🚀
- fix: confirm de assinatura só com gateway configurado e por POST [C] (#10974) 🚀
- fix: trancar/destrancar deixam rastro e o menu leva às telas do grupo [C] (#11033) 🚀
- fix: agenda superadmin:health às 06:20 BRT [C] (#11022) 🚀
- fix: pacote e página validados pelos FormRequests, página oculta dá 404 [C] (#11037) 🚀
- fix: pagamento de assinatura confere o valor e aprova pelo serviço [C] (#11048) 🚀
- fix: empresa operadora vem do config e telas de pagamento sem exceção crua [C] (#11040) 🚀
- fix: teste da fila sobe o app com uses(TestCase) [C] (#11046) 🚀
- fix: desativar e excluir empresa/pacote só por POST/DELETE; resources sem métodos inexistentes [C] (#11034) 🚀
- fix: excluir empresa só desativa, não apaga dados (B5) [C] (#11123) 🚀
- fix: painel, Assinaturas e Usuário 360 usam o PageHeader canon, sem o menu do módulo [W+C] (#12840) · `DS` 🚀
- feat: abas do módulo abaixo do PageHeader nas 9 telas [W+C] (#12846) · `DS` 🚀
- fix: Configurações lê o .env do arquivo e grava só o que mudou [W+C] (#12954) 🚀
- fix: menu Super Admin sem entradas repetidas e com o total certo [W+C] (#12952) 🚀
- fix: campos de Configurações visíveis no tema escuro [W+C] (#12955) 🚀
- feat: lista única de Clientes, Office e online separados [W+C] (#12958) 🚀
- refactor: licenças do Office lidas em um só lugar [W+C] (#12962) 🚀
- fix: aba Módulos abre a lista, com as abas e sem diálogo [W+C] (#12968) 🚀
- feat: pacotes em lista, com busca, comparação e detalhe [W+C] (#12970) 🚀
- feat: menu da PLATAFORMA sem submenu e Backup na tela nova [W+C] (#12976) 🚀
- feat: Visão geral em faixa de números e tendência em português [W+C] (#12984) 🚀
- feat: empresa de demonstração sem senha, sem cobrança e fora dos números (#13438) 🚀

### app-mobile — 56 (+9 manutenção)
- feat: client OAuth público do app das lojas + travas do login web no token [CL] (#8480) 🚀
- feat: API de Tarefas do app das lojas — ToDo + justificativas do Ponto [CL] (#8496) 🚀
- feat: API de Pessoas do app das lojas + regra de visibilidade num serviço só [CL] (#8497) 🚀
- feat: API de Pedidos, Produção e Início do app das lojas — só leitura [CL] (#8495) 🚀
- fix: /api/app/inicio dava 500 para quem tem stock_report.view [CL] (#8534) 🚀
- feat: CPF mascarado na API de Pessoas; CNPJ inteiro [CL] (#8537) 🚀
- refactor: aba Tarefas fala com Essentials e Ponto por contrato do núcleo [CL] (#8540) 🚀
- feat: API da Ficha cadastral (tela 34) — só leitura [CL] (#8552) 🚀
- feat: API de Orçamentos (tela 04) — só leitura [CL] (#8555) 🚀
- feat: API de Notificações (tela 16) — só leitura [CL] (#8557) 🚀
- feat: API de Nova pessoa (tela 09) — POST /api/app/pessoas [CL] (#8559) 🚀
- feat: API do Detalhe da tarefa (tela 28) — só leitura [CL] (#8556) 🚀
- feat: busca de CEP pelo ERP (tela 09, botão Buscar) [CL] (#8560) 🚀
- feat: marcar notificação como lida — uma ou todas (tela 16) [CL] (#8569) 🚀
- feat: editar cadastro da pessoa — PATCH parcial (telas 09/34) [CL] (#8570) 🚀
- feat: API de Produtos (tela 19) — só leitura [CL] (#8574) 🚀
- feat: API de Ordens de serviço (tela 07) — só leitura [CL] (#8585) 🚀
- feat: busca de produtos da Venda rápida (tela 11) — só leitura [CL] (#8589) 🚀
- feat: API de marcações a validar — fila do gestor do REP-P (tela 39) [CL] (#8586) 🚀
- feat: API de Estoque (tela 05) — só leitura [CL] (#8577) 🚀
- feat: API do Detalhe da OS (tela 03) — só leitura [CL] (#8607) 🚀
- feat: Perfil de menu do app guardado no ERP (tela 30) [CL] (#8592) 🚀
- feat: API do Financeiro (tela 06) — só leitura [CL] (#8584) 🚀
- feat: API de Equipe — só leitura (tela 26) [CL] (#8588) 🚀
- feat: Movimentações de um item (tela 29) — só leitura [CL] (#8581) 🚀
- feat: Chat com a Jana no app (tela 25) [CL] (#8596) 🚀
- feat: Novo produto pelo app (tela 20) — sem preço [CL] (#8582) 🚀
- feat: API do Fiscal (tela 14) — só leitura [CL] (#8593) 🚀
- feat: API do Dashboard (tela 35) — só leitura [CL] (#8599) 🚀
- refactor: telas 39 e 25 chegam ao Ponto e à Jana por contrato do núcleo [CL] (#8614) 🚀
- feat: criar venda pela Venda rápida (tela 11) — POST /api/app/vendas [CL] (#8597) 🚀
- feat: API de Pagamentos (tela 15) — só leitura [CL] (#8600) 🚀
- feat: gerar, consultar e cancelar cobrança pelo app (tela 15) — NÃO MERGEAR sem ok [W] [CL] (#8603) 🚀
- feat: API de Veículos (tela 08, lista) — só leitura [CL] (#8611) 🚀
- refactor: cobrança da tela 15 chega ao PaymentGateway por contrato do núcleo [CL] (#8618) 🚀
- feat: histórico de OS do veículo (tela 08) — só leitura [CL] (#8635) 🚀
- feat: avançar etapa da OS pelo app (tela 03) [CL] (#8637) 🚀
- feat: nova OS pelo app (tela 07) [CL] (#8639) 🚀
- feat: cancelar OS e recusar orçamento pelo app (tela 03) [CL] (#8646) 🚀
- feat: acionar garantia pelo app com motivo obrigatório (tela 03) [CL] (#8654) 🚀
- feat: ajuste por empresa para bloquear venda de preço zero no app [CL] (#8655) 🚀
- feat: cadastrar veículo pelo app, recusando placa já ativa [CL] (#8687) 🚀
- feat: consulta de placa pelo app (preencher novo veículo) [CL] (#8695) 🚀
- feat: editar veículo pelo app [CL] (#8708) 🚀
- feat: excluir veículo pelo app, recusando com OS em andamento [CL] (#8717) 🚀
- feat: histórico de km do veículo no app [CL] (#8732) 🚀
- feat: ajustes da empresa do app das lojas — aba nas configurações e `ajustes` no /inicio [CL] (#9442) 🚀
- feat: abas lucratividade e comissões nos relatórios do app — P6 [CL] (#9448) 🚀
- feat: atendimento WhatsApp no app — /api/app/atendimento (P5, tela 41) [CL] (#9449) 🚀
- feat: avançar etapa do pedido pelo app — só a lista segura (P1 · tela 22) [CL] (#9445) 🚀
- feat: entrega do pedido pelo app — protocolo ENT-NNNN, assinatura e FSM numa transação (P3 · tela 22) [CL] (#9464) 🚀
- feat: orçamento rápido no app com dupla prova do total — P4 tela 04 [CL] (#9460) 🚀
- feat: apontamento do app grava no PCP — etiqueta QR e apontamentos com token (P8, tela 02) [CL] (#9447) 🚀
- feat: filtro avançado do Financeiro na API (tela 06) [CL] (#9520) 🚀
- feat: Recorrências do Financeiro na API (tela 06) [CL] (#9523) 🚀
- feat: novo lançamento e ações do Financeiro na API (tela 06) [CL] (#9526) 🚀

### recurringbilling — 55 (+18 manutenção)
- feat: re-skin DS v6 — stone+roxo canon (charter Cobrança Recorrente) (#2212) · `DS` 🚀
- refactor: conformance DS — cor status crua → token + rounded-lg (9 → 0) [CC] (#3402) 🚀
- feat: US-RB-052 backfill gateway das 109 assinaturas dormentes — rb:backfill-gateway (default dry-run) [CC] (#4045) 🚀
- fix: 2 gates usavam permissão inexistente — assinatura e fatura (#5369) 🚀
- fix: plan_id nulável — assinatura com valor negociado passa a existir (UC-RBSUB-05) (#9858) 🚀
- feat: Pix Automático BCB — driver, motor, webhooks, mandato e tela, atrás de flag (US-RB-020/021) (#9870) 🚀
- feat: cobrança paga marca a fatura paga e dispara InvoicePaid (US-RB-057) (#9844) 🚀
- feat: cartão pago guarda o token na assinatura (US-RB-011) (#9951) 🚀
- fix: rb:generate-invoices não prende a assinatura na competência já faturada (d7) (#11193) 🚀
- fix: Pix Automático não cobra duas vezes na retentativa (d8) (#11206) 🚀
- fix: reais→centavos num helper único, com sinal certo e sem float (d9) (#11221) 🚀
- fix: Configurações mostra URL e header reais dos webhooks [CC] (#11203) 🚀
- fix: reenviar NF-e só pela nota vinculada e com a permissão do NfeBrasil [CC] (#11209) 🚀
- fix: timeline só aceita nota humana, evento é imutável e nota só o autor apaga [CC] (#11233) 🚀
- fix: FK de business_id, idempotência de webhook por empresa e limpeza de scaffold [CC] (#11242) 🚀
- fix: cada rota do módulo exige a sua permissão [CC] (#11247) 🚀
- fix: webhook_secret cifrado e valor/ciclo na trilha da assinatura [CC] (#11227) 🚀
- fix: rotas web exigem o pacote recurringbilling_module (#11205) 🚀
- fix: assinatura só aceita contato da empresa da sessão (#11196) 🚀
- fix: webhook Asaas credita uma vez e só na quitação (#11223) 🚀
- fix: testes da lane voltam a medir o comando e o usuário reais [F+C] (#11287) 🚀
- fix: webhook Inter acha a fatura pelo txid e credita só na quitação (#11352) 🚀
- fix: Faturas na forma do protótipo — filtros numa linha, pílula com borda, sem CTA vazio (#11366) 🚀
- fix: régua de cobrança não promete e-mail nem WhatsApp (#11350) 🚀
- fix: apagar contato ou plano não leva assinaturas e faturas junto (#11346) 🚀
- fix: Planos na forma do protótipo — pílula com borda e Novo/Editar no drawer (#11367) · `DS` 🚀
- feat: /planos/novo e /planos/{id}/editar abrem a lista com o drawer do protótipo (#11368) · `DS` 🚀
- fix: selects de Faturas com largura fixa — gateway e período na linha dos status (#11393) 🚀
- fix: Configurações fala português — régua e NFe sem identificador técnico (#11390) 🚀
- fix: Index navega pela faixa de abas do protótipo, sem contador (#11391) 🚀
- fix: cancelar e estornar cobrança Asaas pelo driver do PaymentGateway (#11358) 🚀
- fix: cancelar boleto Inter e fatura pelo driver do PaymentGateway (#11359) 🚀
- refactor: remove BoletoService e drivers próprios do RB (#11409) 🚀
- refactor: reajuste Asaas e sync de saldo leem a credencial do PaymentGateway (#11412) 🚀
- refactor: remove BoletoDriverContract e BoletoResult (#11411) 🚀
- fix: webhooks Asaas e Inter conferem o segredo na credencial do PaymentGateway (#11414) 🚀
- fix: Configurações lista os gateways da credencial do PaymentGateway (#11415) 🚀
- fix: backfill de gateway e rb:health leem a credencial do PaymentGateway (#11417) 🚀
- refactor: remove BoletoCredential, o resolver e o script que gravava em rb_boleto_credentials (#11423) 🚀
- feat: migration apaga rb_boleto_credentials e a coluna rb_gateway_credential_id (#11430) 🚀
- feat: a fatura gera boleto e a tela imprime e copia a linha [W+C] (#12742) 🚀
- feat: nota fiscal na assinatura (metadata.nota) [W+C] (#12785) 🚀
- feat: cliente que retém paga a mensalidade pelo líquido, e o título mostra bruto/retido/líquido [E+C] (#12804) 🚀
- feat: mensalidade pedida na conversa vira rascunho de assinatura para o drawer [W+C] (#12793) · `DS` 🚀
- feat: rascunho da Jana abre a Nova assinatura preenchida [W+C] (#12795) 🚀
- feat: NFS-e da fatura recorrente paga para qualquer empresa [W+C] (#12788) 🚀
- fix: cancelar fatura sem modal de JSON cru e recusa visível no diálogo (scorecard 91) (#12819) 🚀
- fix: lista de assinaturas acessível, Ctrl+K e cartões fiéis ao protótipo (scorecard 93) (#12816) 🚀
- feat: comando que cria a empresa de cobrança com o CNPJ da origem [W+C] (#12825) 🚀
- feat: comando que configura a NFS-e da empresa de cobrança em homologação [W+C] (#12826) 🚀
- fix: configurar a NFS-e da empresa de cobrança copia o regime fiscal da origem [W+C] (#12827) 🚀
- feat: fatura recorrente vira título no Financeiro — flag ligada por [W] [W+C] (#12831) 🚀
- feat: mensalidade quitada à mão marca a fatura paga; estorno reabre (US-RB-066) [W+C] (#12834) 🚀
- fix: cartão Pago este mês não vira superfície clara no tema escuro (#12837) 🚀
- feat: histórico real de 12 meses, detalhe por cima abaixo de 1100px e os 5 testes HTTP do charter (#12821) 🚀

### hooks — 54 (+4 manutenção)
- feat: gatilho block-test-fora-ct100 — testes/PHPStan só no CT 100 (#2081) 🚀
- fix: pii-redactor escaneia só git commit, libera debug por CPF/CNPJ (#2683) 🚀
- fix: matcher de Chrome morto (casing) + ref morta mwart-gate.yml [CC] (#3970) 🚀
- feat: porta block-test-fora-ct100 .ps1→.mjs cross-plataforma (Tier-0 pré-time MCP) (#4025) 🚀
- feat: porta block-automem + block-mwart-violation .ps1→.mjs cross-plataforma (Tier-0 pré-time MCP) [CC] (#4028) 🚀
- feat: porta block-claim-without-evidence + post-merge-ui-smoke .ps1→.mjs cross-plataforma (R1 pré-time MCP) [CC] (#4035) 🚀
- feat: porta block-memory-drift .ps1→.mjs cross-plataforma (Tier-0 append-only pré-time MCP) [CC] (#4049) 🚀
- feat: porta pii-redactor + block-destructive .ps1→.mjs cross-plataforma (Tier-0 pré-time MCP) [CC] (#4046) 🚀
- feat: P15 evidência do ambiente-alvo — dimensão CT100/cron no block-claim-without-evidence [CC] (#4211) 🚀
- feat: porta os 2 blockers do lote B .ps1→.mjs cross-plataforma (#4416) 🚀
- fix: pré-flight de módulo volta a morder — evidência vira âncora estrutural (#4797) 🚀
- fix: --selftest volta a rodar no Windows nos 26 hooks (fileURLToPath) (#4799) 🚀
- feat: php -l onde o arquivo nasce — fecha a latência de 7min do lint (#4911) 🚀
- feat: ao abrir o Controller, aponta o charter da tela que ele serve (#4954) 🚀
- feat: P4 — bloqueia contagem com pathspec cru quando o número MUDA [C] (#4957) 🚀
- fix: design-agente-ativa não disparava em verbo de ACESSO — buraco medido [CL] (#5371) 🚀
- fix: brief-fetch restaura settings.local.json do cofre local quando some [C] (#5373) 🚀
- fix: selftest do brief-fetch era dependente de plataforma — verde no Windows, vermelho no Linux [C] (#5377) 🚀
- fix: hook enxerga o corpo do PR (heredoc) e cobra completude [M+C] (#5077) 🚀
- fix: block-mwart-violation para de oferecer o escape que nunca existiu [C] (#5683) 🚀
- fix: resgate por related_runbook estava morto no Windows [C] (#5936) 🚀
- feat: trava que BLOQUEIA a sonda que mente — 3 padroes, FP medido antes [C] (#6102) 🚀
- fix: os 8 hooks mudos ganham a tag que o medidor procura [C] (#6239) 🚀
- feat: o charter-validate passa a ver o FRESCOR da âncora que o charter declara — 3 de 44 telas, não 25 [C] (#6370) 🚀
- feat: ds-preview-materialize — `_ds/` do espelho não abre mais vazio em worktree fresco [C] (#6568) 🚀
- feat: P5 no block-sonda-que-mente — jq local, que não existe nesta máquina [C] (#6835) 🚀
- feat: aviso advisory em git push --delete não-literal — LC-12 3ª ocorrência [C] (#6900) 🚀
- fix: BITE do ds-preview-materialize media comportamento que o hook perdeu [C] (#7259) 🚀
- fix: declarar ajv/ajv-formats/gray-matter e desmutar o memory-schema-guard (#7284) 🚀
- feat: session-start-check ganha braço mecânico na TROCA DE ALVO [C] (#7347) 🚀
- fix: recalibra o block-sonda-que-mente — P5 alcança o Monitor, P4 para de acusar uso correto [C] (#7350) 🚀
- feat: liga o INVOCADOR do `maquinas-inventario --write` no commit [C] (#7365) 🚀
- fix: escopa o P3 — ele tinha falso-negativo E falso-positivo ao mesmo tempo [C] (#7368) 🚀
- fix: o `.*` do block-destructive atravessava statements e mordia o inocente [C] (#7444) 🚀
- fix: whitelist do rm passa a valer por STATEMENT, não pelo comando inteiro [C] (#7447) 🚀
- fix: isenção do rm passa a valer por ALVO, não pelo 1º argumento [C] (#7448) 🚀
- fix: alvo do rm tem que ser reconstruível ANTES e DEPOIS de resolver `..` [C] (#7452) 🚀
- feat: P6 no block-sonda-que-mente — revspec MSYS que devolve 0 mentindo [C] (#7581) 🚀
- fix: o matcher bloqueava prosa dentro de echo — o hook impedia ler o próprio hook [C] (#7586) 🚀
- feat: a isencao do rm passa a valer pelo CONJUNTO de flags, nao pelo literal `-rf` [C] (#7604) 🚀
- feat: P7 no block-sonda-que-mente — campo derivado de PR sem o de estado [C] (#7610) 🚀
- feat: a categoria rm passa a cobrir o rm(1) SEM FLAG — e o <tool> rm sai fora [C] (#7613) 🚀
- fix: o corpo de heredoc de DADO deixa de virar statement — e o de EXECUTOR nao [C] (#7625) 🚀
- feat: inventário de máquinas regenera também em commit só de documento (#7747) 🚀
- feat: hook de commit regenera o SUPERFICIE.md do módulo que ganhou ou perdeu arquivo [C] (#7794) 🚀
- feat: hook de commit regenera backlog e índice de planos — e passa a enxergar o `git add` do mesmo comando [C] (#7824) 🚀
- fix: parser do hook de commit ignora o heredoc da mensagem e separa por quebra de linha [C] (#7828) 🚀
- fix: commit-discipline-check enxerga o commit em qualquer posição e mede o que o `git add` do mesmo comando leva [C] (#7834) 🚀
- feat: hook de commit regenera o _STATUS-GENERATED do módulo quando a cadeia muda [C] (#7841) 🚀
- feat: block-sonda-que-mente ganha o aviso A1 — "é required?" pela lista, não pelo texto [CL] (#8167) 🚀
- feat: aviso de PR aberto nos mesmos arquivos antes do gh pr create [CL] (#8295) 🚀
- fix: block-mwart-violation acha o RUNBOOK do worktree (raiz do arquivo, não cwd) (#8438) 🚀
- fix: P7 reconhece o estado pedido como chave abreviada do jq [CL] (#9168) 🚀
- perf: handoff-inline cabe no limite do app (P5 do diagnóstico de boot) [C] (#12177) 🚀

### oficina — 52 (+11 manutenção)
- feat: handoff design Produção — charter v3 + drawer Vendas×Oficina + arrasto preditivo (#2228) · `DS` 🚀
- feat: re-tokeniza Kanban Oficina → família stage DS (UI-Lint #2228) (#2234) · `DS` 🚀
- feat: P0-2 — baixa de estoque ao concluir OS + Tier 0 no product_id (#2314) 🚀
- design: converge produção caçamba→modelo (A) reparo (camada visível) + primitivos de layout (#2417) 🚀
- feat: Fase 2 do kanban reparo — D-04 SLA · D-05 KPI filtra · D-06 persiste · D-07 teclado (#2421) 🚀
- feat: filtro funcional por box + mecânico no kanban (eixo de recurso reparo) (#2423) 🚀
- feat: Foco re-pivot do kanban (Etapa / Box / Mecânico) (#2424) 🚀
- feat: erradica order_type=locacao no backend — schema + write-path (ADR 0265) (#2468) 🚀
- fix: sweep ADR 0265 no front (locação erradicada da UI de OS) + Imprimir OS confiável em Chromium (#2477) 🚀
- refactor: erradica order_type=locacao dead-code (G-7 ratchet zera) + P4 fixtures (#2475) 🚀
- feat: drawer OS V2 — DVI semáforo inline (OS-V2-2) + Fotos & Laudo upload real (OS-V2-1) (#2482) · `DS` 🚀
- feat: consulta de placa no cadastro de veiculo (so dados tecnicos) (#2483) 🚀
- feat: fechamento total do drawer de OS — OS-V2-3..6 (gate, timeline, StageGate, item inline) (#2485) · `DS` 🚀
- fix: card sem OS fala reparo - Abrir OS + vocabulario ADR 0265 (#2492) 🚀
- fix: fio usável ponta a ponta — pipeline correto no create, RBAC sem beco, OS órfãs, labels de locação erradicados (ADR 0265) (#2500) 🚀
- fix: board cortado sob a sidebar - remove -m-6 orfao (+ sweep das 11 telas com o mesmo anti-pattern) (#2508) · `DS` 🚀
- feat: board com KPIs-filtro, menu Visão, atalhos de teclado, imprimir fila e capacidade de boxes — paridade onda 1 Cowork (#2510) 🚀
- feat: board paridade total Cowork — KPIs+sublinha, abas de box, cards ricos e botão de ação FSM (Onda 1.5) (#2520) 🚀
- fix: drawer da OS nao quebra (tela branca) com item de tipo fora do enum (#2529) · `DS` 🚀
- feat: toolbar canon (toggle+Visão na busca), views Grade/Fila, drawer com tipografia canon do protótipo — fecha paridade Cowork (#2530) · `DS` 🚀
- feat: Lista e Fila alinhadas ao canon do Board — KPIs clicáveis, filtros consolidados, meta-grid, timeline e sheets canon (#2533) 🚀
- refactor: UNIFICA a tela de OS — 1 workspace com 4 views in-page (sem duplicar) (#2544) 🚀
- feat: Onda 2 — Fila com detalhe RICO inline (mesmo corpo do drawer, zero duplicação) (#2548) · `DS` 🚀
- fix: workspace preenche o shell — chrome fixo, só o conteúdo rola (corta ao rolar) (#2551) 🚀
- refactor: remove shim MercosulPlate — fonte unica shared/ (ADR 0251 cumprida) (#2555) 🚀
- fix: corrige mis-anchor oficina-page (C=Repair/JobSheet, não duplicata) — migração C cancelada (#3446) 🚀
- fix: Board usa tokens semânticos do DS — dark deixa de renderizar branco [CC] (#4367) 🚀
- fix: par dark: nos 6 tons de KPI do Board (sub 1.92:1 → 6.3:1) [CC] (#4373) 🚀
- fix: consulta de placa não inventa dado em produção [CL] (#8694) 🚀
- feat: web também recusa placa já em outro veículo ativo [CL] (#8697) 🚀
- feat: lembrete de revisão por km no app (próxima revisão manual) [CL] (#8750) 🚀
- feat: campo Próxima revisão (km) no cadastro web de veículo [CL] (#8769) 🚀
- feat: agenda de revisão na API do app — listar, agendar, cancelar e Abrir OS [CL] (#8784) 🚀
- feat: histórico do veículo no app traz serviços e peças de cada OS [CL] (#8798) 🚀
- feat: entrega da OS exige foto do serviço feito (US-OFICINA-047 · UC-FLX-22) (#9660) 🚀
- feat: assinatura do cliente na entrega da OS, por empresa (UC-FLX-22) (#9711) 🚀
- fix: trava FSM no ServiceOrder (US-OFICINA-006) (#9840) 🚀
- feat: lembrete de revisão por km estimado e por data (US-AUTO-014) (#9888) 🚀
- feat: catálogo de peças por veículo, marca e modelo em texto, atrás de flag (US-AUTO-008) (#9979) 🚀
- fix: aprovação pública — PIN atômico no banco, contato por empresa, "enviado" honesto (lote 2.2) (#10412) 🚀
- fix: aprovação pública mostra itens e total depois do PIN, sem notas internas antes (lote 2.1) (#10448) 🚀
- fix: aviso da aprovação pública chega à tela e some a faixa vazia (#10672) 🚀
- feat: Pátio na forma aprovada, com o que pede ação e o que falta em cada OS [W+C] (#13278) 🚀
- feat: Veículos e a ficha na forma aprovada [W+C] (#13353) 🚀
- feat: Nova OS e Editar OS na forma aprovada [W+C] (#13408) 🚀
- fix: "Sem veículo" em carro com placa e menu apagado fora do Pátio [W+C] (#13349) 🚀
- refactor: tira duas duplicatas que deixavam a catraca vermelha em todos os PRs [W+C] (#13409) 🚀
- refactor: o grupo do relato na OS ganha nome próprio [W+C] (#13421) 🚀
- fix: uma venda por OS quando várias telas concluem ao mesmo tempo (#13431) 🚀
- fix: oficina nova nasce com as etapas, peça da OS vem do cadastro e só se diz enviado o que saiu (#13436) 🚀
- fix: a venda da OS sai numerada e a OS se explica sozinha [W+C] (#13454) 🚀
- fix: OS cancelada não fala de cobrança, e retorno em garantia mostra zero (#13465) 🚀

### associacoes — 48 (+9 manutenção)
- feat: esqueleto do módulo + camada de dados da rede (US-ASSOC-001) [W+C] (#10878) 🚀
- feat: associações e documentos com pendência de ata da diretoria (US-ASSOC-002, onda 3) [W+C] (#10883) 🚀
- feat: associadas e consentimentos (US-ASSOC-003, onda 4) (#10882) 🚀
- feat: painel da rede em /associacoes (US-ASSOC-004, onda 5) (#10881) 🚀
- feat: comando associacoes:semear-rede — associações-membro iniciais [C] (#10891) 🚀
- feat: área da associada no app por link + PIN (US-ASSOC-005) (#10880) 🚀
- fix: UC-ASSOC-01 lia a lista numa cópia da arrow fn (#11066) 🚀
- feat: prontidão para as oportunidades no painel da rede (#11684) 🚀
- feat: US-ASSOC-003 fechada — autorizações por finalidade na tela (lote A1) (#11703) 🚀
- feat: painel e área da associada fechados - botão Área na tela de associadas (lote A2) (#11711) 🚀
- feat: dossiê privado da rede, biblioteca de leis, mapeamento e preços do VivaFibro [W+C] (#11766) 🚀
- feat: empresa própria da associação (US-ASSOC-016) (#11784) 🚀
- fix: vazios do mapeamento com o mesmo traço (#11788) 🚀
- feat: cobrança dos planos VivaFibro (US-ASSOC-018) (#11794) 🚀
- fix: texto do card de cobrança do dossiê (#11797) 🚀
- feat: pedido da carteirinha em 6 etapas (US-ASSOC-019) (#11786) 🚀
- feat: importar no dossiê os documentos já entregues pelas associações [W+C] (#11795) 🚀
- feat: cada associação é uma empresa; a rede vê só o agregado (lote T1 · ADR 0464 · US-ASSOC-006) [W+C] (#11772) 🚀
- feat: dossiê do paciente com acesso em duas camadas (US-ASSOC-020) (#11816) 🚀
- feat: portal do associado — carteirinha digital, laudo, direitos e avisos por WhatsApp (C2 · US-ASSOC-027) (#11836) 🚀
- feat: Lote 2 — Entidades da plataforma, Dossiê da entidade e gestão da associação completa [W+C] (#11846) 🚀
- fix: tela Entidades em branco (Tooltip sem provider) [W+C] (#11854) 🚀
- fix: filtros do /associacoes/mapa alinhados [W+C] (#11856) 🚀
- feat: experiência da associação — espaço, Início, importar e ficha única (PR U1 · ADR 0475) (#11844) 🚀
- fix: 13 falhas da lane Verticais, ata em PDF, dossiê sem 'não divulgar' na impressão e CNPJ desde certo [W+C] (#11857) 🚀
- fix: main volta a verde na lane Verticais — cache velho de acesso e testes atrasados (#11849) 🚀
- fix: painel da plataforma sem (s) e colunas separadas [W+C] (#11862) 🚀
- fix: painel da plataforma — coluna Plano com respiro e traço dos vazios em cinza [W+C] (#11864) 🚀
- fix: painel da plataforma — respiro entre Planos ativos e Plano [W+C] (#11865) 🚀
- feat: plataforma (empresa 1) com acesso geral às associadas e ao dossiê, com registro (#11867) 🚀
- fix: link do cartaz do cadastro numa linha só [W+C] (#11889) 🚀
- feat: layout premium na área do associado [W+C] (#11920) 🚀
- fix: cobrança VivaFibro lê e grava rb_* pelo RecurringBilling (ADR 0485 D5) (#11924) 🚀
- feat: Minha aposentadoria no app do associado (LC 142 sobre o CNIS) [CC] (#11938) 🚀
- feat: associada vira paciente do núcleo e recebe o link do app (US-NP-017 passo a) [CC] (#11960) 🚀
- feat: cartão da associação no início do app do paciente (US-NP-017 passo b) [CC] (#11962) 🚀
- feat: telas da associada abrem pelo link do app do paciente (US-NP-017 passo b) [CC] (#11963) 🚀
- fix: caso duplicado UC-AMB-20 → "Minha aposentadoria" vira UC-AMB-23 (#11983) 🚀
- feat: gestão — motor de documentos e processos, direitos, laudo, negativas, presença, gabinete, pesquisa, descontos, aulas, LGPD (#11995) 🚀
- feat: confirmação no diálogo do DS, erro de ação visível e a11y em 13 telas (#12026) 🚀
- feat: voucher dos parceiros pedido pelo associado (US-ASSOC-048) (#12066) 🚀
- feat: Pagar a mensalidade pela área do associado (US-ASSOC-024) (#12079) 🚀
- feat: lote voucher dos parceiros, uso, tabela em lote e agrupamento (US-ASSOC-049/050/051) (#12106) 🚀
- fix: lista de descontos sem o teto de 300 serviços [W+C] (#12203) 🚀
- feat: busca na lista de descontos com parceiros [W+C] (#12205) 🚀
- feat: aba Para o associado no menu da associação [W+C] (#12208) 🚀
- feat: lote de usabilidade em 11 telas da Associação (#12322) 🚀
- feat: falhas visíveis e filtros do DS em 14 telas [W+C] (#13405) 🚀

### officeimpresso — 47 (+27 manutenção)
- feat: permissão delegável `clientes.liberar` (separa "liberar clientes" do superadmin) (#3246) 🚀
- fix: exige permissão nas telas de licença (rota pedia só auth) (#5044) 🚀
- fix: porta de entrada /officeimpresso devolvia 404 [C] (#5074) 🚀
- feat: delega gestão de licença ao suporte — tira o superadmin do gargalo [C] (#5075) 🚀
- fix: menu Blade legado ainda gateava licenças por superadmin [C] (#5078) 🚀
- fix: teste irmao sabotava o SetSessionData — main vermelha na lane [C] (#6020) 🚀
- refactor: F2 extrai o payload das telas Logs (o render foi pras telas) [C] (#5969) 🚀
- feat: F3 tela 1 — Maquinas Cadastradas em Inertia (PT-01) [C] (#5977) 🚀
- feat: F3 tela 2 — Timeline da maquina em Inertia (PT-07) [C] (#5978) 🚀
- refactor: catálogo index/show redirecionam pro ProductCatalogue (thread 08) [CL] (#8346) 🚀
- fix: segredo OAuth some da lista e aparece 1x na criação — thread 05 parcial [CL] (#8362) 🚀
- fix: bloquear licença/empresa e install/* fora de GET (thread 04) [CL] (#8367) 🚀
- feat: lista de licenças em Inertia — thread 06 PR-a [CL] (#8372) 🚀
- feat: drawer da licença + bloquear com motivo — thread 06 PR-b [CL] (#8378) · `DS` 🚀
- fix: permissões delegáveis de licença só valem no negócio operador [CL] (#8388) 🚀
- fix: officeimpresso.access só vale no negócio operador [CL] (#8389) 🚀
- fix: painel OAuth fica e delegação vale no negócio operador (D1 2ª rodada) [CL] (#8399) 🚀
- fix: topnav esconde licenças de quem não é da operadora [CL] (#8395) 🚀
- feat: alinhar pacotes ao catálogo antes do redirect do QR [CL] (#8401) 🚀
- feat: QR do catálogo redireciona pro ProductCatalogue [CL] (#8403) 🚀
- feat: cutover da lista de Licenças, sem flag nem Blade [CL] (#8783) 🚀
- feat: Clientes OAuth em Inertia atrás da flag useV2OfficeimpressoClientes — thread 10 [CL] (#9081) 🚀
- feat: Empresas licenciadas em React atrás de flag OFF [CL] (#9145) 🚀
- feat: ficha da empresa (Computadores) em React atrás de flag OFF [CL] (#9153) 🚀
- fix: catálogo 5 liga a chave do Catálogo QR antes de exigir a tela React [CL] (#9179) 🚀
- feat: ficha React edita a configuração e bloqueia a empresa [CL] (#9178) 🚀
- feat: ficha React bloqueia e libera máquina com motivo [CL] (#9182) 🚀
- feat: liga Logs em React para todas as empresas — decisão [W] 14/10 [CL] (#9412) 🚀
- feat: cutover F5 da lista de Empresas — sai a Blade e a flag [CL] (#10035) 🚀
- fix: officeimpresso:health olha as tabelas que existem [L1] (#11145) 🚀
- feat: mede as telas contra o protótipo e registra os 6 visual-comparison [CC] (#11163) 🚀
- fix: /api/officeimpresso/audit só aceita evento do desktop (#11157) 🚀
- fix: show de licença devolve DTO, sem credenciais do desktop (#11146) 🚀
- fix: regenerate de chaves só por POST, e o erro deixa de dizer sucesso (#11148) 🚀
- fix: senha, serial, token e X-API-Key fora do licenca_log (#11154) 🚀
- fix: declara que o Connector depende do alias log.delphi (#11147) 🚀
- fix: importador recusa gravar fixtures do mock e conta falha como falha [L2] (#11158) 🚀
- fix: login de licença só grava token do client Delphi (#11150) 🚀
- fix: senha do Firebird só por env e log do importador sem PII [L2] (#11177) 🚀
- fix: licenças no contrato de isolamento e segredos fora do activity_log [W+C] (#11179) 🚀
- feat: abas do módulo abaixo do cabeçalho nas 6 telas [W+C] (#11181) 🚀
- fix: "Estado no último login" mostra Bloqueada quando o acesso foi recusado (#12042) 🚀
- refactor: F5 dos logs de licença, só a tela React [CC] (#12684) 🚀
- feat: mensalidade em dia ou em atraso na ficha e na lista (#12872) 🚀
- feat: cartão de licenças e "último contato" na ficha da empresa (#12865) 🚀
- feat: cartão de licenças lê as contratadas da assinatura do RB [W+C] (#12901) 🚀
- fix: licenca_log copia para o activity_log só a ação de admin [W+C] (#13115) 🚀

### manufacturing — 46 (+28 manutenção)
- feat: a tela de Fabricação em produção no endereço /manufacturing/recipe [C] (#6546) 🚀
- feat: as 6 ondas restantes de Fabricação — escopo e ordem por custo [C] (#6573) 🚀
- fix: o PermissionsTest usa o tenant canônico 98, e a catraca foundation-ratchet volta ao verde [C] (#6672) 🚀
- feat: Relatório de produção do período (US-MANU-002) (#6686) 🚀
- feat: Configurações do módulo em Inertia (US-MANU-003) (#6706) 🚀
- feat: as 8 colunas das Ordens de produção (US-MANU-004) (#6724) 🚀
- feat: Insumos — impacto reverso e simulador de preço (US-MANU-005) (#6750) 🚀
- feat: cutover — o módulo inteiro serve React nos endereços reais [F+C] (#6764) 🚀
- fix: navegar entre abas devolvia JSON do DataTables [M+C] (#6770) 🚀
- fix: Ordens de produção era beco sem saída — a barra de abas sumia [M+C] (#6771) 🚀
- fix: o acento da tela é o do DS (roxo), não a preferência do navegador [M+C] (#6782) 🚀
- fix: o azul sobrevivia em `--accent-2`, numa regra que eu não vi [M+C] (#6783) 🚀
- fix: o cabeçalho ordenado perdeu o acento — empate de especificidade [M+C] (#6786) 🚀
- fix: 3 divergências de FORMA vs protótipo — rótulos, subtítulo e âmbar [M+C] (#7022) 🚀
- design: as 5 telas ancoram no handoff do Felipe, por caminho completo [W+C] (#7696) 🚀
- feat: filtro De/Até das ordens aplica ao escolher [C] (#7989) 🚀
- feat: contrato de tela manufacturing-index + data-contract no Index [C] (#8016) 🚀
- feat: janela Nova receita + cópia com grupos próprios [M+C] (#8853) 🚀
- fix: lista da Nova receita cabe na janela [M+C] (#8914) 🚀
- fix: trocar produto na Nova receita limpa a busca [M+C] (#8956) 🚀
- feat: registra as respostas do [W] e tira o desperdício da receita no protótipo (#9811) 🚀
- feat: tira o desperdício da receita das telas da Fabricação (#9812) 🚀
- feat: cutover de Receitas — apaga as 6 Blades e serve só a tela React (#10045) 🚀
- fix: update-product-prices só alcança receita da própria empresa (#10630) 🚀
- fix: ordem de produção recusa produto e local de outra empresa (#10631) 🚀
- fix: erro ao gravar a ordem é tratado, sem esconder 404 nem validação (#10632) 🚀
- fix: ordem grava quantidade e custo sem reconverter número [C] (#10813) 🚀
- fix: trocar o local do rascunho leva entrada e baixa juntas [C] (#10814) 🚀
- fix: lista e relatório falam a unidade da ordem com sub-unidade [C] (#10815) 🚀
- fix: total da ordem calculado no servidor [C] (#10816) 🚀
- fix: receita exige forma do custo extra; nula mostra fixo como a conta (lote 2.3) (#11006) 🚀
- fix: CheckUserLogin e access_production em settings, relatório e is-recipe-exist (lote 2.1) (#11004) 🚀
- fix: ordem respeita os locais permitidos ao usuário (lote 2.5) (#11008) 🚀
- fix: excluir rascunho leva a venda filha e deixa trilha; trilha da receita com empresa (lote 2.7) (#11009) 🚀
- fix: ordem valida quantidade, perda, custo extra e consumo no servidor (lote 2.2) (#11005) 🚀
- fix: menu lateral e abas seguem a permissão, com Insumos (lote 2.4) (#11007) 🚀
- fix: custo da Fabricação só sai para quem tem view_purchase_price (lote 2.6) (#11011) 🚀
- refactor: botões de nova ordem com destino único (ADR 0448) — lote 5.1 (#11093) 🚀
- fix: preço simulado do insumo vem do servidor (UC-INS-06) — lote 5.2 (#11096) 🚀
- feat: comando que copia as receitas para o product_bom, etapa 2 da ADR 0448 [F+C] (#11130) 🚀
- fix: relatório da cópia conta as receitas cujo produto não existe mais [F+C] (#11140) 🚀
- feat: relatório abre no mês corrente (UC-REPORT-08) [W+C] (#11501) 🚀
- fix: cabeçalho na forma do PageHeader do DS e "ordens" no plural [W+C] (#11490) · `DS` 🚀
- feat: receita abre pelo endereço e o Insumo liga para ela (UC-RECIPE-27, UC-INS-08) [W+C] (#11502) 🚀
- fix: "Excluir receita" com contraste legível no tema claro [W+C] (#11534) 🚀
- fix: custo unitário da produção com 10 casas (UC-OP-20) [W+C] (#12414) 🚀

### vendas — 45 (+6 manutenção)
- feat: importação de vendas vai para a fila acima do limite — thread 05, PR 1 de 2 [CL] (#8516) 🚀
- feat: reverter lote importado tudo-ou-nada com retrato no log (D3 · opção 2) [CL] (#8542) 🚀
- feat: Importação de vendas em React — ImportSales/{Index,Preview} — thread 05, PR 2 de 2 [CL] (#8520) 🚀
- feat: Caixa mostra movimentos do turno aberto (thread 07, PR 1 leitura) [CL] (#8631) 🚀
- feat: Caixa ganha conferencia fisica do turno (thread 07, PR 2) [CL] (#8633) 🚀
- fix: placa do total e superfícies claras no tema escuro — thread 03 PR-a [CL] (#8919) 🚀
- fix: linha branca no hover e no foco do /sells no tema escuro — tema-escuro 03 [CL] (#8971) 🚀
- design: referência da Venda V3 passa a ser a cópia do [W] [CL] (#9000) 🚀
- feat: cotações entram na chave de cutover mwart.vendas_cotacoes [CL] (#9152) 🚀
- feat: orçamento guarda o custo do dia em cada linha (US-SELL-067) (#9609) 🚀
- feat: orçamento aberto mostra se o custo mudou (US-SELL-068) (#9612) 🚀
- feat: orçamento abaixo da margem mínima só vira venda com aprovação (US-SELL-069) (#9614) 🚀
- design: menu Ações com Excluir na lista de rascunhos do protótipo [M+C] (#9800) 🚀
- feat: venda offline grava uma vez só — chave por venda, atrás de flag (US-SELL-054) (#10011) 🚀
- feat: maquininha no caixa — camada TEF independente da adquirente (US-SELL-075) (#9993) 🚀
- feat: cupom por código com regra de acúmulo — servidor, atrás de flag (US-SELL-076 parcial) [W+C] (#9990) 🚀
- design: Venda V3 no protótipo — FSM real, cadastro completo, edição e regras de produção [W+C] (#10206) 🚀
- feat: excluir rascunho pela lista + coluna Valor [F] (#10736) 🚀
- fix: crédito do cliente aparece como crédito e já preenche o Adiantamento [W+C] (#11972) 🚀
- fix: telas de Vendas com o espaçamento e as linhas da barra de abas da Fabricação [L+C] (#12201) 🚀
- fix: barra de filtros alinhada com as abas, os KPIs e a tabela [L+C] (#12224) 🚀
- feat: conta as vendas gravadas com dia e mês trocados (só leitura) (#12379) 🚀
- feat: contagem de datas trocadas lista cada venda com a origem (#12395) 🚀
- fix: grid do Caixa do dia no padrão das listas de Vendas [L+C] (#12268) 🚀
- fix: Descontos, Importação e Remessas com o layout das outras telas de Vendas [L+C] (#12267) 🚀
- fix: botão ⋮ das ações da linha igual ao de Todas as vendas [L+C] (#12266) 🚀
- fix: cabeçalho do grid com a faixa --bg-2 do protótipo nas listas de Vendas [L+C] (#12265) 🚀
- fix: quem só vê as próprias vendas não abre a de outro vendedor pelo número (#12423) 🚀
- fix: transcript em PDF deixa de dar 500 e segue a regra da lista (#12428) 🚀
- fix: quem só vê as próprias vendas não imprime nem copia a de outro vendedor (#12427) 🚀
- feat: o mesmo produto pode repetir na venda; trava só contra importação em dobro [M+C] (#12478) 🚀
- fix: "Imprimir nota" do menu imprime em vez de abrir aba em branco [L+C] (#12773) 🚀
- fix: gaveta Emitir cobrança legível no tema escuro e Esc fecha só ela [W+C] (#13243) 🚀
- fix: gaveta da venda em português e botão de cobrança no padrão do DS [W+C] (#13251) 🚀
- refactor: 24 telas de Vendas, Devolução, Oficina e Reparo mantêm o menu montado [W+C] (#13279) 🚀
- fix: página de pagamento e confirmação usam o mesmo link [W+C] (#13473) 🚀
- fix: uma cobrança só pela página de pagamento, e o Caixa do dia fecha com o Financeiro [W+C] (#13482) 🚀
- fix: impressão da venda e o que o percurso das telas mostrou (#13520) 🚀
- fix: a venda diz como foi recebida, serviço não pede nota de mercadoria e o número é um só (#13528) 🚀
- fix: recebimento entra na conta combinada na parcela [L+C] (#13555) 🚀
- fix: o número de série digitado na venda fica guardado e leva a peça [W+C] (#13565) 🚀
- fix: editar a venda abre depois de salvar as configurações da empresa [W+C] (#13641) 🚀
- fix: recusa na edição mantém o que foi digitado; número de série pedido e travado nos casos que faltavam [W+C] (#13627) · `DS` 🚀
- fix: "Receber" da gaveta propõe a parcela que vai receber [L+C] (#13667) 🚀
- fix: recebimento do Financeiro aparece no Histórico da venda [L+C] (#13682) 🚀

### essentials — 44 (+16 manutenção)
- fix: stored-XSS no chat de mensagens (+ href scheme no Jana) (#2891) 🚀
- fix: sanitiza HTML da KB com HTMLPurifier antes do dSIH (#2895) 🚀
- fix: scopa pos:autoClockOutUser por business_id + fuso per-tenant (ADR 0093) (#3367) 🚀
- fix: trata wrap de meia-noite na janela do pos:autoClockOutUser (#3369) 🚀
- fix: 5 telas guardam props deferidas — first render crashava [CC] (#3867) 🚀
- perf: D-14 partial reload — only: em Holidays/Todo [CC] (#3898) 🚀
- fix: gate de tenant nos writes com id cru — SalesTarget + Shift (follow-up #4474) (#4514) 🚀
- fix: vocabulário PT do HRM — licença, presença, turno, colaborador [C] (#6778) 🚀
- fix: exclusao de tipo de licenca e de turno com guarda de uso (HRM-O6 PR-5, achado A4) [C] (#6789) 🚀
- fix: valida faixa de meta de venda antes de gravar (HRM-O6 PR-4, achado A5) [C] (#6799) 🚀
- feat: valida licença e aplica o limite do tipo (HRM-O6 PR-2/PR-3) (#6797) 🚀
- feat: import de presenca valida linha a linha e sai do request [C] (#6798) 🚀
- feat: tela Metas de venda em Inertia — PR-9 da onda HRM-O7 [C] (#6869) 🚀
- feat: tela Licenças em Inertia — PR-9 da onda HRM-O7 [C] (#6868) 🚀
- fix: o servidor recalcula o total do contracheque em vez de confiar no formulário [C] (#6880) 🚀
- feat: tela Tipos de licença em Inertia, com o 422 de exclusão visível [C] (#6867) 🚀
- feat: 4 telas passam a seguir o protótipo — 3 colunas e a copy dos contratos [C] (#7070) 🚀
- feat: Documentos e Memorandos seguem o protótipo — vazio que ensina, rótulo por aba [C] (#7080) 🚀
- feat: Mensagens ganha o filtro de localidade do cabeçalho [C] (#7082) 🚀
- feat: Tarefas ganha a FORMA do protótipo — toolbar, busca, vazio duplo [C] (#7078) 🚀
- feat: Lembretes volta a ser CALENDÁRIO — a grade do mês do protótipo [C] (#7088) 🚀
- fix: declara US-ESS-007 no charter de Documentos (charter-us-lint) [C] (#7092) 🚀
- feat: Base de conhecimento ganha a busca — 1ª seção do charter, ausente no vivo [C] (#7086) 🚀
- feat: US-ESS-012 + MessagesIndexTest — fecha o que o filtro de localidade abriu [C] (#7094) 🚀
- fix: Metas e Tipos saem do skeleton — ramo DataTables não captura visita Inertia [C] (#7769) 🚀
- fix: excluir documento apaga junto os compartilhamentos [C] (#7814) 🚀
- feat: Painel do HRM vira Page Inertia — thread 06 [C] (#7917) 🚀
- feat: rotula a folha atual como "gerencial" e avisa que não declara [W+C] (#7927) 🚀
- feat: tipo de licença marca "conta como férias (CLT)" (US-PONTO-018 PR 2/3) [C] (#9829) 🚀
- feat: modelo de verba da folha CLT — rubrica, vigência, competência e item (US-ESS-015) (#10031) 🚀
- feat: criar e editar tipo de licença pelo painel lateral (o "Novo tipo" dava 500) (#10032) 🚀
- refactor: criação de tarefa vai para TodoService::criar (ADR 0440) (#9962) 🚀
- feat: lote de usabilidade em 11 telas + nota de Licenças e Painel (#12324) 🚀
- feat: usabilidade das 17 telas de RH — só apresentação (onda F) (#12355) 🚀
- fix: remoção de comentário e anexo da tarefa só por DELETE (#12362) 🚀
- feat: backend da onda F do RH — metas sem DataTables, lembretes adiados, polling pausado, tamanho e prefetch (#12364) 🚀
- fix: tarefa e base de conhecimento só aceitam usuário e pai da empresa [W+C] (#13111) 🚀
- fix: folha exige pacote E a permissão de cada ação [W+C] (#13105) 🚀
- fix: folha grava só campos do contracheque e pagamento da empresa [W+C] (#13134) 🚀
- fix: salário e banco da folha só para quem vê a folha de todos [W+C] (#13158) 🚀
- fix: só o dono altera o compartilhamento do documento [W+C] (#13087) 🚀
- fix: hook do cadastro de usuário respeita evento e pacote, e salário grava em pt-BR [W+C] (#13125) 🚀
- fix: tarefas e metas exigem pacote E permissão [W+C] (#13149) 🚀
- fix: livro restrito da base de conhecimento barra quem chega pelo link [W+C] (#13575) 🚀

### kb — 44 (+20 manutenção)
- fix: modo dark da tela /sops — vars quebradas + pares de cor claro-fixo (#4419) 🚀
- fix: âncora repo-relativa nos charters — o ../../../ desligava o guarda de frescor [CC] (#4423) 🚀
- refactor: D4 do charter Index.v2 — cores cruas → tokens DS na tela /sops (#4442) 🚀
- feat: classificador auto_match — preenche category_id NULL (dry-run default) [W] (#4465) 🚀
- feat: reference/comparativo sob Governança — reclassifica os 120 sem casa [W] (#4492) 🚀
- feat: liga o Controller indexV2 — /kb/v2 serve DADO REAL (sai do mock) [W] (#4500) 🚀
- fix: FontesController::update gate de tenant — fecha injeção driver:sql cross-tenant (follow-up #4474) (#4513) 🚀
- fix: OTel span no KbAutoClassifierService — restaura D9.a (module-grade CI 77) (#4566) 🚀
- fix: helper de teste dropa kb_* com FK checks off (ciclo/self-FK MySQL) [CC] (#4569) 🚀
- fix: kbCreateBusinessRow clona biz=1 no MySQL real — cross-tenant KB tests destravam [CC] (#4573) 🚀
- feat: persiste veredito do drift-detector (Fase A1 doc↔código) [CC] (#4715) 🚀
- feat: drift-detector cobre nós bridge via content_md (Fase A2 doc↔código) [CC] (#4720) 🚀
- feat: kb:code-scan — auto-document código→KbNode via AST (Fase B, ADR 0350) [CC] · DRAFT (falta composer.lock) (#4727) 🚀
- fix: destrava 2 bloqueadores de lane + ratcheteia KbIndexV2ContractTest (follow-up #4725) (#4735) 🚀
- feat: kb:code-scan multi-repo via --project (Fase C doc↔código) [CC] (#4733) 🚀
- feat: kb:code-graph — grafo de dependências do código (Fase D doc↔código) [CC] (#4740) 🚀
- feat: fecha gap kb_edge cross-tenant (validação escopada) + acende CrossTenant na lane (#4746) 🚀
- feat: surfacar code_drift_state na UI — 5º quadrante + badge (Fase #5) [CC] (#4745) 🚀
- feat: fecha os 4 bugs restantes do GAP 2 + isolamento Spatie → ratcheteia os 7 na lane (#4748) 🚀
- feat: régua derivada doc↔código no kb:health-check + série kb_health_history [CC] (#4744) 🚀
- fix: registra loadMigrationsFrom no KBServiceProvider (migration A1 encalhada em prod) [CC] (#4750) 🚀
- fix: hotfix — recua a lane KB pra 13 (o #4748 mergeou 19 e quebrou a lane) (#4752) 🚀
- fix: mata flake order-dependent do CrossTenant bridge (mcp_memory_documents nunca resetada) (#4758) 🚀
- fix: degradação do RAG deixa de ser invisível na resposta e no audit (#4989) 🚀
- fix: bridge classifica no fill — nó novo nascia sem categoria [C] (#5017) 🚀
- feat: leitor do corpo em /kb/v2 — liga o consumidor do endpoint que já existia [C] (#5018) 🚀
- fix: o leitor se contradizia — "Sem conteúdo ainda" junto com o corpo + excerpt em eco [C] (#5029) 🚀
- fix: kbActAsUser não sincronizava o tenant — REDUZ o flaky 403 da lane (não elimina) [C] (#5032) 🚀
- fix: flag ai_ask usava 'kb.ai', que não existe — registra triagem da US-GOV-059 (#5352) 🚀
- fix: 403 da lane KB era modelo pela metade no kbActAsUser — nao era flake (#5606) 🚀
- fix: controle positivo no cross-tenant — o gate Tier 0 nao podia reprovar (#5604) 🚀
- feat: PageHeader canon + contrato de tela kb — telas-soltas thread 01 [CL] (#9282) · `DS` 🚀
- feat: fica a v2 — /kb serve a v2, /kb/v2 e /sops viram 302 [W+C] (#12693) 🚀
- fix: drift-detector falha visível e rotinas semanais só em live [W+C] (#13112) 🚀
- fix: ponte só leva documento global para a empresa da plataforma [W+C] (#13101) 🚀
- feat: pergunta à IA usa a busca da Jana, e a busca própria do KB sai [W+C] (#13618) 🚀
- fix: lista, busca e contagens da /kb alcançam todos os documentos [W+C] (#13635) 🚀
- feat: seis categorias e manuais do Essenciais na /kb [W+C] (#13636) 🚀
- feat: lateral enxuta e texto sem marcas de markdown na /kb [W+C] (#13639) 🚀
- feat: tira a aba "Artigos do Essenciais" e o endereço antigo abre a /kb [W+C] (#13681) 🚀
- feat: níveis de acesso equipe e interno, desligados por empresa [W+C] (#13692) 🚀
- feat: com os níveis ligados, a equipe abre a /kb só para ler [W+C] (#13693) 🚀
- feat: kb:niveis mostra quem lê o quê e liga ou desliga por empresa [W+C] (#13694) 🚀
- fix: documento com ":", "/" ou "." no nome volta a abrir [W+C] (#13698) 🚀

### arquivos — 43 (+26 manutenção)
- fix: audita signed_url_consumed (enum) + conserta detector anti-scraping [CC] (#3658) 🚀
- refactor: resgata o CuradorStatsReader do Modules/Admin [C] (#5046) 🚀
- fix: captura $businessId na closure do retention-cleanup [W+C] (#5546) 🚀
- fix: 'exported' nunca esteve no enum — trilha LGPD Art. 18 não gravava [C] (#5553) 🚀
- feat: trio da tela Arquivos/Index — charter e casos (contrato vai pra onda 1) [C] (#6199) · `DS` 🚀
- feat: acervo — a tela nasce e fecha as 3 catracas que o main carregava [C] (#6216) 🚀
- fix: a tela mostrava prazo SEM a lei — o config do módulo nunca foi registrado [C] (#6217) 🚀
- fix: a tela existia em prod e não tinha entrada no sidebar [C] (#6245) · `DS` 🚀
- feat: a Trilha entra — e a barra de abas nasce com a segunda vista [C] (#6243) 🚀
- fix: o filtro de bucket estava quebrado nas 4 camadas — só "Todos" funcionava [C] (#6244) 🚀
- fix: o label que o [W] lê ao marcar a permission dizia "Admin Center" [C] (#6249) 🚀
- style: respiro e frescor na tela — o conteúdo não tinha padding lateral nenhum [C] (#6250) 🚀
- feat: desce o bundle CSS do protótipo — etapa 1 de 2 [C] (#6251) 🚀
- feat: contrato de tela da Arquivos/Index — a perna que faltava do trio [C] (#6259) 🚀
- feat: o Cofre entra — espaço por disco e os 3 achados, sem botão nenhum [C] (#6262) 🚀
- feat: paridade com o protótipo vivo — PT-BR, badge de prazo e os contadores [C] (#6273) 🚀
- feat: a Retenção entra — a onda 1 fecha com as 4 vistas do protótipo [C] (#6283) 🚀
- feat: OTel no CuradorEngine — o último Service sem span fecha o D9.a [C] (#6287) 🚀
- fix: a tela falava enum cru em 2 lugares e pintava estado como ação destrutiva [C] (#6325) 🚀
- fix: 8 refinos de copy e formato — data BR, PT-BR no rótulo, valor cru fora da tela [C] (#6339) 🚀
- feat: a linha do acervo ganha Baixar e o dono em PT-BR — 0 botões viram 1, 6 colunas viram 7 [C] (#6345) 🚀
- fix: a geometria da tabela e a ETAPA 2 do bundle — e a sonda que devia ter pego [C] (#6350) 🚀
- fix: dedupe preserva o storage, cria o vínculo do novo dono e protege o blob no purge (#8133) 🚀
- fix: fecha 4 dos 5 bugs do design-diff em Arquivos/Index — thread 01 [CL] (#8323) 🚀
- feat: classificar arquivo pela tela do acervo — thread 02 (PR-6) [CL] (#8338) 🚀
- feat: excluir (soft-delete) e restaurar no grace — thread 03 (PR-7) [CL] (#8353) 🚀
- feat: simular retenção em dry-run — thread 04 (PR-8, D4) [CL] (#8356) 🚀
- fix: install/uninstall/update fora de GET (thread 06) [CL] (#8359) 🚀
- feat: aviso ao titular — registro e janela (PR-9, D5) [CL] (#8360) 🚀
- fix: restaurar e simular retenção só para superadmin [CL] (#8400) 🚀
- feat: aviso ao titular por e-mail e WhatsApp, liga/desliga por negócio [CL] (#8402) 🚀
- fix: download por link assinado confere a empresa do contexto (Tier 0) [C] (#10962) 🚀
- fix: escopo de empresa do Arquivo lê o ContextoEmpresa (ADR 0453) [C] (#10969) 🚀
- fix: três vazamentos pequenos — empresa 1, nome do arquivo e redator fail-open [C] (#10981) 🚀
- fix: upload compartilhado valida tipo e tamanho [C] (#10986) 🚀
- feat: trilha recusa UPDATE e business_id ganha FK [C] (#10992) 🚀
- fix: /arquivos confere o pacote da empresa, como o menu [C] (#10977) 🚀
- fix: download do vault que não decifra responde 409 claro (L2 · 2.6b) (#11017) 🚀
- fix: reencrypt-vault lê a chave antiga de APP_PREVIOUS_KEYS (L2 · 2.6a) (#11016) 🚀
- fix: Wave26 volta a verde depois do #10969 e do #10981 [C] (#11052) 🚀
- refactor: ids dos casos de Arquivos/Index viram UC-ARQIDX [W+C] (#11020) · `DS` 🚀
- fix: disco padrão dos anexos vai para a pasta privada (#11122) 🚀
- feat: anexo enviado entregue pelo sistema, com a empresa de quem pede [W+C] (#13444) 🚀

### comunicacao-visual — 43 (+15 manutenção)
- fix: charter reflete a tela real + refinos R2/R3/R6 [C] (#7854) 🚀
- fix: prévia do total espelha o servidor — round por item, sem clamp (R4) [C] (#7868) 🚀
- fix: o catálogo de materiais chega à calculadora (R1, UC-CV-07) [C] (#7870) 🚀
- refactor: remove CalcularOrcamentoRequest órfã com contrato divergente (R5) [C] (#7872) 🚀
- feat: item do orçamento guarda o custo do material no dia (US-COMVIS-019) (#9611) 🚀
- feat: orçamento guarda o custo da hora de máquina do dia (UC-FLX-33) (#9625) 🚀
- feat: orçamento aprovado vira OS sem redigitar (US-COMVIS-020 · UC-FLX-01) (#9643) 🚀
- feat: agenda da equipe de instalação com bloqueio sem janela (US-COMVIS-007 · UC-FLX-21) (#9661) 🚀
- feat: pós-cálculo da OS — custo orçado × real e margem (US-COMVIS-005) (#9994) 🚀
- fix: troca CNPJ real do ROADMAP pelo fictício canônico [C] (#10667) 🚀
- fix: recusa SVG no anexo do orçamento [C] (#10685) 🚀
- fix: API de apontamento com permissão, sem PII e escopada por empresa [C] (#10704) 🚀
- feat: comprovante da instalação com foto e assinatura (API) [M+C] (#11124) 🚀
- feat: tela do instalador com foto antes e depois [M+C] (#11128) 🚀
- feat: assinatura do cliente e Concluir na tela do instalador [M+C] (#11129) 🚀
- feat: protocolo da instalação em PDF [M+C] (#11170) 🚀
- feat: botão "Baixar protocolo" na instalação concluída [M+C] (#11252) 🚀
- feat: link público assinado do protocolo da instalação [M+C] (#11253) 🚀
- feat: ao concluir, o cliente recebe o protocolo por WhatsApp [M+C] (#11256) 🚀
- feat: cadastro dos tipos de instalação com os itens de verificação (API) (#11289) 🚀
- feat: OS concluída vira uma venda do core (flag desligada) (#12020) 🚀
- feat: materiais, cliente no orçamento e fechar a OS (#12023) 🚀
- feat: prazo prometido, produtos do faturamento e casos reais da Extreme (#12050) · `DS` 🚀
- fix: máquinas da gráfica fictícia pelo contrato da Produção [M+C] (#12046) 🚀
- feat: orçamento por m² pronto para o primeiro cliente (#12262) 🚀
- fix: Salvar orçamento confere no mesmo clique (#12365) 🚀
- feat: pedir no chat abre o orçamento da gráfica ao lado (UC-JUNICA-31) (#12532) 🚀
- feat: calculadora abre preenchida pelo rascunho da Jana (UC-JUNICA-39, parte 1) (#12547) 🚀
- feat: orçamento da Jana grava o total que a tela mostrou (UC-JUNICA-36) (#12552) 🚀
- feat: a Jana preenche o prazo do orçamento e a pessoa salva na calculadora (#12553) 🚀
- feat: Jana preenche o desconto do orçamento gravado (#12596) 🚀
- feat: Salvar do orçamento com rascunho da Jana não sobrescreve o colega (UC-JUNICA-37) (#12723) 🚀
- fix: a agenda de instalação sugere hoje, não a segunda-feira que já passou (#13381) 🚀
- feat: o que fazer quando o combinado muda, desligado por empresa (#13379) 🚀
- feat: regras de preço e dia a dia da OS da gráfica, desligados por empresa (#13383) 🚀
- feat: gráfica média e grande, rua, venda da OS e assistente virtual, desligados por empresa (#13388) 🚀
- fix: conserta o que travou no percurso completo da gráfica; lista do balcão, remessas e edição em massa novas, desligadas [W+C] (#13458) 🚀
- fix: o que a segunda volta na demonstração ainda achou (#13475) 🚀
- fix: a lista de OS só oferece o passo que a OS aceita [W+C] (#13497) 🚀
- fix: a entrega baixa a chapa inteira e a perda do orçamento [W+C] (#13563) 🚀
- fix: duas telas ao mesmo tempo não aceitam errado, não repetem entrega e não cobram em dobro [W+C] (#13657) 🚀
- fix: função desligada não prende a OS nem deixa o link do serviço a mais aberto [W+C] (#13703) 🚀
- fix: orçamento recusa material de outra empresa, e o isolamento entre gráficas ganha casos que rodam [W+C] (#13701) · `DS` 🚀

### repair — 43 (+26 manutenção)
- fix: resolve conflito de merge commitado no CHANGELOG.md (#2807) 🚀
- refactor: cor de status crua -> token semântico DS + rounded-lg (10 -> 0) [CC] (#3396) 🚀
- perf: D-14 partial reload — only: + closures DeviceModels [CC] (#3901) 🚀
- fix: o smoke que declara rodar "sem booting Laravel" chamava base_path() [C] (#6240) 🚀
- feat: Onda 1 F2+F3 — configuracoes viram Inertia, com os DOIS endpoints certos [C] (#6779) 🚀
- fix: Settings/Index migra do PageHeader antigo pro canon [C] (#6814) · `DS` 🚀
- feat: DeviceModels/Index mostra o checklist e quanto cada modelo roda [C] (#7083) 🚀
- feat: Status/Index ganha a forma do protótipo — SMS, contagem e o aviso de FK [C] (#7081) 🚀
- feat: Dashboard mostra a operação da oficina, não a contagem de status [C] (#7090) 🚀
- fix: o cast `array` quebrava o checklist do DeviceModel nos DOIS sentidos [C] (#7588) 🚀
- fix: "Editar" da venda de reparo deixa de dar 404 — encaminha pra edição do POS [CL] (#8456) 🚀
- fix: fila /repair/repair deixa de dar 500 com entrega preenchida (#8483) 🚀
- fix: fila /repair/repair volta a mostrar data da venda e de entrega (#8500) 🚀
- fix: "Editar" de venda fora do prazo volta pro detalhe em vez de entrar em loop [CL] (#8482) 🚀
- fix: filtro de status da fila deixa de mostrar chips "" e "null" (#8529) 🚀
- fix: portal de status do reparo não devolve OS sem critério de busca (Tier 0) [CL] (#8527) 🚀
- fix: editar venda de reparo pela lista não apaga entrega e conclusão (UC-SEDIT-11) (#8554) 🚀
- fix: título 22px em Repair/Index e JobSheet/Index via PageHeader canon (thread 02) [CL] (#8531) · `DS` 🚀
- refactor: remove repair.create/edit Blade sem rota — reparo é venda do PDV (thread 03) [CL] (#8658) 🚀
- feat: cada status diz se avisa o cliente pelo WhatsApp (UC-FLX-24) [W+C] (#9740) 🚀
- refactor: cutover do portal antigo — /repair-status só leva ao ConsultaOs (#10072) 🚀
- feat: indicadores da OS lidos da FSM no Painel (US-REPA-006 parcial) (#9972) 🚀
- feat: telas React do Repair ligáveis por empresa via GrowthBook (#10265) 🚀
- feat: abas do módulo no topo das telas, a mesma lista do sidebar [W+C] (#10550) · `DS` 🚀
- feat: Painel e Modelos com o header canon e as abas do módulo [W+C] (#10555) 🚀
- feat: impressão da OS traz link e QR do portal de consulta [W+C] (#11136) 🚀
- fix: abas Reparos, Folhas de OS, Status e Configurações abrem a tela React [F+C] (#11556) 🚀
- fix: kanban da Produção na forma do protótipo [M+C] (#11656) 🚀
- fix: lista Folhas de OS não quebra mais com status cadastrado [M+C] (#11698) 🚀
- feat: usabilidade das telas de OS — só apresentação (onda 2) (#12352) 🚀
- feat: a venda da OS soma as peças e baixa o estoque [W+C] (#12936) 🚀
- fix: OS só aceita cliente, loja, status e cadastros da própria empresa [W+C] (#13085) 🚀
- fix: SMS e e-mail ao cliente respeitam o opt-in LGPD [W+C] (#13130) 🚀
- fix: bancada, painel e início de pipeline exigem permissão [W+C] (#13106) 🚀
- fix: falha da venda da OS aparece para o usuário e o log sai sem PII [W+C] (#13168) 🚀
- fix: modelos, impressões, anexo e OS de outro técnico exigem permissão [W+C] (#13154) 🚀
- fix: snapshot da bancada não depende da permissão do usuário [W+C] (#13364) 🚀
- fix: rotas sem método saem, abas por permissão e venda só liga OS da empresa [W+C] (#13186) 🚀
- fix: salvar peças dá 404 em OS alheia e status só grava se for da empresa [W+C] (#13199) 🚀
- fix: editar OS de outra empresa responde 404, não 302 [W+C] (#13196) 🚀
- fix: aprovar o orçamento reserva as peças da OS, e elas saem uma vez só [W+C] (#13564) 🚀
- fix: concluir uma OS não conclui outra, e peça de OS cobrada não muda [W+C] (#13632) 🚀
- fix: peças da OS cabem no celular e a recusa volta ao valor gravado [W+C] (#13652) 🚀

### payment-gateway — 42 (+31 manutenção)
- feat: InterDriver registerWebhook + artisan command [E] (#2155) 🚀
- feat: reconciliacao por polling PIX Inter (fallback do webhook) (#2158) 🚀
- feat: cert mTLS base64 inline + testes Inter polling (delta #2158) (#2164) 🚀
- feat: import recebimentos Inter -> Financeiro (US-PG-008) (#2177) 🚀
- feat: cron diario import recebimentos Inter (US-PG-008) (#2179) 🚀
- fix: config_json json→longtext alinha schema ao cast (US-GOV-018 frente B) (#2636) 🚀
- fix: mata ghost-scheduled retry-orphan-webhooks (schedule dormente flag-off) (#3364) 🚀
- feat: destrava linkage cobranca_id no webhook genérico (US-PG-008) — flag OFF (#3371) 🚀
- fix: $queue redeclarada colide com trait Queueable e é FATAL na carga [C] (#5987) 🚀
- feat: contrato de tela da lista de gateways [CL] (#8505) 🚀
- feat: retorno do banco grava o pagamento da venda e libera a OS (US-PCP-025) (#9715) 🚀
- fix: marcarPaga trava a cobrança e não redispara CobrancaPaga (PG 2.1) (#11190) 🚀
- fix: retorno CNAB liquida com lock e ENTRADA não reabre cobrança paga (PG 2.2) (#11195) 🚀
- fix: exige business_settings.access nas telas de gateway (#11200) 🚀
- fix: certificado mTLS do Inter só da pasta da própria credencial (#11201) 🚀
- fix: TEF só aceita loja da empresa da sessão (#11211) 🚀
- fix: retry só em método idempotente ou com chave de idempotência (PG 2.4) (#11215) 🚀
- fix: replay de webhook órfão marca a cobrança e não confunde estorno com pago (PG 2.5) (#11224) 🚀
- fix: agenda worker da fila paymentgateway (#11248) 🚀
- fix: trilha de webhooks e CNAB só cresce; credencial usada é desativada (#11236) 🚀
- fix: import Inter registra o valor recebido e o autor da empresa (PG 2.6) (#11234) 🚀
- fix: id de webhook compõe a cobrança com evento e situação (PG 2.3) (#11208) 🚀
- fix: teste da trilha de auditoria volta a subir a aplicação [F+C] (#11290) 🚀
- fix: cópia das credenciais do RB decifra o segredo e não liga a conta (#11356) 🚀
- fix: cobranças com status vazio — fonte corrigida + reparo com simulação [C] (#12162) 🚀
- feat: driver do Banco do Brasil pela API Cobrança v2 [W+C] (#12130) 🚀
- feat: credenciais do C6 pela API no cadastro de gateways (#12496) 🚀
- fix: driver C6 pela API oficial do Bolepix v2 (#12495) 🚀
- feat: driver da Cora pela Integração Direta (#12506) 🚀
- feat: credencial da Cora no cadastro de gateways (#12509) 🚀
- fix: aviso do C6 sem assinatura, tratado como gatilho (#12501) 🚀
- feat: tela de credencial do Sicredi API [W+C] (#12520) 🚀
- feat: driver do Sicredi pela API de Cobrança (#12515) 🚀
- fix: assistente de gateway exige a credencial, avisa conta sem vínculo e tarifas com fonte (#12570) 🚀
- fix: cores de status da tela de gateways nos tokens do DS (#12572) 🚀
- feat: ações da linha de gateways testam a conexão e abrem menu (#12573) 🚀
- fix: tela de gateways acessível por teclado e leitor de tela (#12575) 🚀
- fix: boleto do Inter leva linha e Pix, e o pago dá baixa sozinho [W+C] (#12946) 🚀
- feat: cálculo da prévia do retorno CNAB, com a mesma regra do processador (PG 4.3a) [CC] (#13062) 🚀
- feat: retorno CNAB só é aplicado depois da prévia e da confirmação (PG 4.3b) [CC] (#13120) 🚀
- fix: cadastro aceita o certificado e a chave que o banco manda (UC-PGSET-18) [W+C] (#13674) 🚀
- fix: emissão do C6 sem resposta é conferida no banco (UC-COBJ-08) [W+C] (#13670) 🚀

### estoque — 41 (+21 manutenção)
- feat: documento raiz de estoque + fix R1 (consumo FSM auditável) (#2258) 🚀
- fix: US-PROD-028 — fixVariationStockMisMatch aplica num_uf (saldo locale-safe) [CC] (#4636) 🚀
- refactor: a tela Ajustes para de duplicar o DS à mão [C] (#6765) 🚀
- feat: Transferências ganha "Mexeu no saldo?" e sai da paleta crua [C] (#6766) 🚀
- fix: transferência concluída é terminal — repetir não movimenta o saldo de novo [C] (#6769) 🚀
- feat: as 4 telas adotam a forma do protótipo, sem tocar valor nem saldo [C] (#7079) 🚀
- fix: os 8 irmãos do ponteiro morto passam a apontar o desenho real [C] (#7097) 🚀
- fix: os testes de Stock saem de órfãos e param de mentir sobre 3 coisas [C] (#7104) 🚀
- feat: transferências e ajustes abrem o React pelo menu — cutover thread 04 [CL] (#9096) 🚀
- refactor: filtros, contas de valor e linha do relatório de estoque vão para o ProductUtil [F+C] (#9128) 🚀
- fix: transferência aceita a data da tela React e ganha os dados da linha em JSON [F+C] (#9141) 🚀
- fix: ajuste de estoque aceita a data que a tela React manda [F+C] (#9142) 🚀
- fix: "Ver" das listas React de transferências e ajustes abre o detalhe [W+C] (#9158) 🚀
- feat: contratos estoque-ajustes e estoque-transferencias derivados do alvo — thread 02 [CL] (#9185) 🚀
- fix: Nova transferência no PageHeader canônico e selos no tema escuro — tema-escuro 03 [CL] (#9405) · `DS` 🚀
- feat: contagem de inventário — abrir, contar, fechar e divergência [W+C] (#9831) 🚀
- fix: nova transferência em React escolhe o produto de verdade [C] (#10049) 🚀
- fix: Imprimir da lista de transferências chama a rota certa [C] (#10068) 🚀
- fix: novo ajuste em React escolhe o produto de verdade [C] (#10053) 🚀
- feat: editar transferência em React [C] (#10064) 🚀
- refactor: apaga a lista e o formulário Blade dos ajustes — cutover [C] (#10029) 🚀
- feat: reserva da venda usa os itens da venda e encerra na saída [W] (#11542) 🚀
- fix: zerar linha de estoque inicial passa a baixar o saldo do local (#11582) 🚀
- design: tela de Movimentação do Luiz entra no protótipo oficial do Estoque [W+C] (#11908) 🚀
- design: Movimentação e telas ligadas seguem o DS [W+C] (#11952) 🚀
- fix: ajuste, vencido e transferência só na empresa da sessão; estoque pelo preço de venda respeita locais [M+C] (#11958) 🚀
- feat: painel de Estoque passa para a Visão geral [L+C] (#12912) 🚀
- fix: o servidor confere filial, produto, quantidade e total antes de mexer no saldo [W+C] (#13419) 🚀
- feat: compras, custo, depósito, planejamento, fabricação e patrimônio, desligados por empresa [W+C] (#13441) 🚀
- fix: o mesmo documento em duas telas mexe no saldo uma vez só [W+C] (#13456) 🚀
- feat: segundo pacote de compras, estoque e fabricação, com a tela das regras por empresa (#13474) 🚀
- fix: data do documento, custo em outra moeda e devolução que desconta da compra (#13519) 🚀
- fix: o que está bloqueado não conta no plano nem na reposição pelo mínimo [W+C] (#13568) 🚀
- feat: onze funções de estoque por ramo, desligadas por empresa [W+C] (#13610) 🚀
- refactor: núcleo reserva peça da OS por contrato, sem importar o módulo de assistência [W+C] (#13611) 🚀
- feat: ligar em todas as empresas as funções que só acrescentam tela [W+C] (#13614) 🚀
- fix: falta da contagem sai do endereço bloqueado, e o log do pedido fica sem valor [W+C] (#13617) 🚀
- feat: estoque inicial em mês já entregue no SPED pede confirmação [W+C] (#13633) 🚀
- fix: mensagens, margens e avisos achados no teste das telas [W+C] (#13628) 🚀
- feat: as conferências de estoque rodam todo dia e avisam a equipe quando acham algo [W+C] (#13702) 🚀
- fix: conferência de estoque lê o local como número [W+C] (#13713) 🚀

### sells-v3 — 41 (+5 manutenção)
- fix: a preferência de colunas não chegava no grid [C] (#6313) 🚀
- feat: o fechamento passa a MOSTRAR as parcelas geradas [C] (#6349) 🚀
- feat: aba Tributação igual à âncora — acordeão, valor, DIFAL [C] (#6351) 🚀
- feat: payload de gravação da Venda V3 no formato do Create + prova dupla (#10216) 🚀
- feat: botão Gravar venda na V3, atrás da flag useV3SellsGravar (desligada) (#10217) 🚀
- feat: permissões do usuário na gravação da V3 (grupo 1 da paridade) (#10223) 🚀
- feat: configurações do business na gravação da V3 (grupo 2a, sem valor) (#10224) 🚀
- feat: desconto, preço mínimo, estoque e arredondamento seguem a empresa (grupo 2b, [V0]) (#10225) 🚀
- feat: cliente de verdade, novo cadastro, comissionado e sell.payments (grupo 3a) (#10226) 🚀
- feat: tabelas de preço permitidas e reprecificação pela regra do Create (grupo 3b, [V0]) (#10228) 🚀
- feat: carregar venda existente para edição na V3 (onda 1, flag OFF) (#10238) 🚀
- fix: diálogos da Venda V3 montam dentro do .cockpit (fundo transparente) (#10252) 🚀
- feat: prepara fechamento independente da onda 2 (#10227) 🚀
- fix: notas gravadas; parcelas e comissão dividida recusadas com motivo [M+C] (#11317) 🚀
- fix: gravando, a Nova venda não mostra dados de demonstração [M+C] (#11326) 🚀
- fix: gravando, comissão, parcelas e item sem valores de demonstração [M+C] (#11364) 🚀
- fix: "Impostos" abre o detalhe do item na aba Tributação [M+C] (#11376) 🚀
- fix: fechamento sem anotação de bastidor e resumo de comissão do protótipo [M+C] (#11402) 🚀
- feat: topo e passos da Nova venda iguais ao protótipo [W+C] (#11425) 🚀
- feat: gaveta de comissão na forma da âncora [W+C] (#11431) 🚀
- feat: "Consultar produto… F3" na Nova venda [W+C] (#11433) 🚀
- feat: Situação mostra as etapas do processo da venda [W+C] (#11439) 🚀
- fix: medidas para produto em M2 + modal sem vãos (#11442) 🚀
- feat: colunas do grid com o nome e o grupo da âncora [W+C] (#11444) 🚀
- feat: entrega grava transportadora, veículo, volumes, remessa e endereço [W+C] (#11443) 🚀
- fix: lançamento leva funcionário, local e impressão à linha da venda [C] (#11531) 🚀
- feat: iguala ao protótipo o que não mexe no Design System [L+C] (#12647) 🚀
- feat: Colunas, Consulta de clientes e botões da Comissão como o protótipo [L+C] (#12686) 🚀
- feat: prazo de pagamento editável na venda, como a tela atual (UC-V427) [L+C] (#12711) 🚀
- feat: detalhe do destinatário com os dados fiscais do cadastro (UC-V428) [L+C] (#12713) 🚀
- fix: salvar o orçamento reaberto mantém o transporte (UC-V429) [L+C] (#12728) 🚀
- fix: a UF de destino do DIFAL oferece as 27 UFs (UC-V432) [L+C] (#12749) 🚀
- feat: ANTT, marca dos volumes e previsão de entrega gravam na venda (UC-V434) [L+C] (#12828) 🚀
- feat: entregador da entrega grava na venda (UC-V435) [L+C] (#12874) 🚀
- feat: rascunho com desconto em R$ e pagamento ao virar venda [W+C] (#12876) 🚀
- feat: F3 mostra a categoria do cadastro (UC-V426) [L+C] (#12697) 🚀
- feat: plano de parcelas grava um título por parcela, com forma e conta (UC-V436) (#12891) 🚀
- feat: orçamento por m² da gráfica, com catálogo pronto, PDF e envio (#12932) 🚀
- feat: campos de produção e observação interna do item gravam [M+C] (#12982) 🚀
- feat: aba Tributação do item só para conferir o cadastro [M+C] (#12975) 🚀
- fix: aviso do detalhe do item diz o que a nova venda grava [M+C] (#13285) 🚀

### site — 40 (+3 manutenção)
- feat: política de privacidade pública do app oimpresso (ERP + ponto) em /privacidade (#8437) 🚀
- feat: política de privacidade declara os registros de falhas do app (ADR 0429) [W] (#8972) 🚀
- feat: página da Uniafibro em uniafibro.com.br [W+C] (#10856) 🚀
- feat: página da Uniafibro completa — história da Giselli Cunha, fibromialgia e direitos [W+C] (#10860) 🚀
- feat: Uniafibro — cuidado em equipe, a rede, app e perguntas frequentes (#10861) 🚀
- feat: política de privacidade do Portal do Paciente e do app Uniafibro em /fisio/privacidade [W+C] (#10864) 🚀
- fix: Uniafibro usa o nome do estatuto — União das Associações de Fibromiálgicos de Santa Catarina [W+C] (#10865) 🚀
- feat: Uniafibro mostra que está em formação até o registro [W+C] (#10867) 🚀
- fix: Uniafibro — revisão de conteúdo antes da divulgação [CC] (#10869) 🚀
- fix: "Ajuda" do topo e do rodapé leva ao Fale conosco, não a um 404 (#10901) 🚀
- fix: menu do celular no topo do site — Preços, Ajuda e Contato alcançáveis (#10913) 🚀
- feat: Uniafibro — hub /direitos com páginas em Markdown, PDF e busca (Onda A 1/5) [W+C] (#10908) 🚀
- feat: Uniafibro — Lei federal e Lei estadual SC em /direitos (Onda A 2/5) [W+C] (#10912) 🚀
- feat: Uniafibro — INSS e Trabalho (CLT) em /direitos, IR sem isenção (Onda A 3/5) [W+C] (#10914) 🚀
- feat: Uniafibro — Como pedir cada benefício em /direitos (Onda A 4/5) [W+C] (#10915) 🚀
- feat: Uniafibro — 4 guias práticos em /direitos (Onda A 5/5) [W+C] (#10916) 🚀
- feat: Instagrams da Uniafibro e do Homens de Fibro SC no Contato [W] (#11323) 🚀
- feat: associações da rede com região e Instagram no site da Uniafibro [W] (#11327) 🚀
- feat: uniafibro /direitos ganha 5 guias de documentos e modelos para baixar (#11631) 🚀
- feat: publica as primeiras notícias e o primeiro evento da rede Uniafibro (#11690) 🚀
- feat: notícias das 7 associações da rede Uniafibro (#11693) 🚀
- feat: completa as páginas das 7 associações da rede (#11697) 🚀
- feat: manual do laudo para baixar e historia de cada associacao na pagina dela (#11734) 🚀
- feat: manual do laudo versao 2 (relatorio do fisioterapeuta com a CIF) (#11746) 🚀
- feat: vivafibro.com.br como domínio principal (uniafibro → 301) (#11729) 🚀
- feat: dois sites — uniafibro.com.br institucional, vivafibro.com.br comercial (#11751) 🚀
- feat: landing comercial da VivaFibro (#11758) 🚀
- fix: links do menu da VivaFibro com 44px de altura para toque [W+C] (#11783) 🚀
- feat: entrada com a marca VivaFibro (US-ASSOC-017) (#11785) 🚀
- fix: link do app do paciente abre no vivafibro.com.br em vez de voltar ao início (#12002) 🚀
- fix: telas do app no vivafibro.com.br carregam o JS do próprio site (tela em branco) (#12004) 🚀
- feat: sistema com a marca VivaFibro em app.vivafibro.com.br [W+C] (#12108) 🚀
- fix: política de privacidade do app com o nome VivaFibro (#12110) 🚀
- feat: pelo app.vivafibro.com.br só os módulos da VivaFibro [W+C] (#12111) 🚀
- fix: recorte VivaFibro também tira as telas de ERP do sistema base [W+C] (#12120) 🚀
- fix: app.vivafibro.com.br/ vai ao login, não à home do oimpresso [W+C] (#12117) 🚀
- fix: link de cadastro, confirmação e voucher da associação abrem em vivafibro.com.br [W+C] (#12363) 🚀
- feat: Jana, a funcionária virtual, na home e em página própria [W+C] (#12956) 🚀
- fix: site público sem texto de exemplo nem promessa fora do plano [W+C] (#12957) 🚀
- fix: política de privacidade declara a localização no comprovante de entrega [W] (#13502) 🚀

### configuracoes — 39 (+9 manutenção)
- feat: Impressoras em React atrás da flag — thread sistema 04 (F3-1) [CL] (#8947) 🚀
- feat: Código de barras em React atrás da flag — thread sistema 04 (F3-1) [CL] (#8964) 🚀
- feat: Locais comerciais em React atrás da flag — thread sistema 04 (F3-1) [CL] (#8965) 🚀
- feat: Impressoras — drawer cadastrar/editar e abas de Configurações — thread sistema 04 (F3-2) [CL] (#8966) · `DS` 🚀
- feat: Código de barras — drawer cadastrar/editar e abas — thread sistema 04 (F3-2) [CL] (#8975) · `DS` 🚀
- feat: Locais — drawer cadastrar/editar e abas — thread sistema 04 (F3-2) [CL] (#8976) · `DS` 🚀
- feat: Impostos em React atrás da flag — thread sistema 05 (F3-1) [CL] (#9006) 🚀
- feat: Tipos de serviço em React atrás da flag — thread sistema 05 (F3-1) [CL] (#9007) 🚀
- feat: Esquemas de fatura em React atrás da flag — thread sistema 05 (F3-1) [CL] (#9009) 🚀
- feat: Impostos — drawer cadastrar/editar alíquota — thread sistema 05 (F3-2) [CL] (#9011) · `DS` 🚀
- feat: Tipos de serviço — drawer cadastrar/editar — thread sistema 05 (F3-2) [CL] (#9012) · `DS` 🚀
- feat: Esquemas de fatura — drawer cadastrar/editar — thread sistema 05 (F3-2) [CL] (#9013) · `DS` 🚀
- fix: editar Impressora, Código de barras e Local com id de outro negócio dá 404 — thread sistema 12 [CL] (#9055) 🚀
- feat: Contas de pagamento em React atrás da flag OFF — thread sistema 06 (F3) [CL] (#9171) 🚀
- feat: Configuração da empresa em React — aba Negócio atrás da flag (F3-1) [CL] (#9172) 🚀
- fix: chaves secretas de pagamento fora da tela React da empresa [CL] (#9198) 🚀
- feat: abas Impostos, Produtos e Contatos da Configuração da empresa (F3-2) [CL] (#9194) 🚀
- fix: fixture do UC-EMP-06 completo — lane Acessos volta a passar no main [CL] (#9232) 🚀
- feat: abas Vendas e Pagamento da Configuração da empresa (F3-3a) [CL] (#9199) 🚀
- feat: aba Venda no PDV com balança da Configuração da empresa (F3-3b) [CL] (#9204) 🚀
- feat: aba Compras da Configuração da empresa (F3-3c) [CL] (#9207) 🚀
- feat: grupo Sistema da Configuração da empresa — Painel, Sistema, Prefixos (F3-4) [CL] (#9210) 🚀
- feat: abas E-mail e SMS da Configuração da empresa, segredos só de escrita (F3-5a) [CL] (#9217) 🚀
- feat: abas Pontos de fidelidade e Módulos da Configuração da empresa (F3-5b) [CL] (#9219) 🚀
- feat: aba Rótulos personalizados da Configuração da empresa — fecha as 16 abas (F3-5c) [CL] (#9223) 🚀
- fix: salvar pela Blade não apaga chaves de common_settings de outras features (#9707) 🚀
- feat: aba Financeiro liga a régua de cobrança (#9700) 🚀
- feat: aba App das lojas na Configuração da empresa [C] (#9923) 🚀
- feat: Configuração da empresa em React para todas as empresas [C] (#9938) 🚀
- refactor: cutover de Locais, Impressoras e Código de barras (flag e Blade saem) (#9957) 🚀
- feat: grupos de imposto editados na tela React de Impostos (UC-IMPOS-05) (#10264) 🚀
- feat: CSS do protótipo de Configurações entra inteiro, com escopo [W+C] (#10294) 🚀
- feat: cabeçalho e abas da Configuração da empresa como o protótipo [W+C] (#10298) 🚀
- feat: painel lateral, cabeçalho da aba e barra de salvar como o protótipo [W+C] (#10299) 🚀
- feat: campos, interruptores e blocos no formato do protótipo [W+C] (#10301) 🚀
- feat: textos e ordem de cada aba como o protótipo [W+C] (#10302) 🚀
- fix: rótulos da aba Módulos com os nomes do protótipo [W+C] (#10350) 🚀
- design: módulos e menu do protótipo iguais aos da produção [W+C] (#10346) 🚀
- feat: cabeçalho e faixa de abas das 8 telas como o protótipo [W+C] (#10342) 🚀

### connector — 38 (+19 manutenção)
- fix: excluir revoga tokens em transação; install fora de GET (thread 02) [CL] (#8344) 🚀
- fix: ninguém lê o segredo do client — thread 03 [CL] (#8350) 🚀
- feat: lista de API clients em Inertia — thread 04 PR-a [CL] (#8354) 🚀
- fix: guard Tier 0 em salvar-equipamento/{business_id} [CL] (#8358) 🚀
- fix: escopo de negócio na API de licença (L1+L7) [CL] (#8326) 🚀
- fix: para de gravar senha/contra_senha do desktop (Officeimpresso/02 · L2) [CL] (#8365) 🚀
- fix: menu abre o painel; sai /regenerate e connector.access (thread 05) [CL] (#8374) 🚀
- feat: abas Documentação, Saúde e Módulo do painel (thread 04 PR-b) [CL] (#8379) 🚀
- fix: GET /connector/client/{id} sem 500 e testes de auth:api medindo o lugar certo [CL] (#8383) 🚀
- feat: saúde com histórico de 14 dias — thread 08 [CL] (#8667) 🚀
- fix: espaçamento da tabela de clients e ícone da busca [CL] (#8677) 🚀
- feat: quem usa cada credencial — drawer e confirmação nomeiam o acesso (thread 07) [CL] (#8657) · `DS` 🚀
- refactor: apaga o legado Blade e o ConnectorController — thread 06 [CL] (#8696) 🚀
- feat: drawer quem usa e a confirmação nomeada entram no contrato visual [CL] (#8709) · `DS` 🚀
- feat: geração OpenAPI fail-closed, sem dado real (US-CONN-013 T-01/T-02) (#9837) 🚀
- feat: webhooks de saída assinados por empresa — venda finalizada (US-CONN-021 parcial) (#9846) 🚀
- fix: valida que a linha de pagamento pertence à venda editada (#10903) 🚀
- feat: protótipo com quem usa, instalação em /modulos e saúde sem número inventado [W+C] (#13002) 🚀
- fix: envio do webhook de saída nunca roda na gravação da venda [W+C] (#12992) 🚀
- fix: webhook de saída com índice único e trava de rede interna [W+C] (#13000) 🚀
- fix: user-registration só aceita papel da empresa do token (#13041) 🚀
- fix: escritas financeiras recusam id de outra empresa (espera o sim do Wagner) (#13049) 🚀
- fix: endpoints do Delphi exigem vínculo com o negócio do CNPJ (espera o sim do Wagner) (#13053) 🚀
- feat: protótipo com estados, rótulos em português, acessibilidade e tokens do DS [W+C] (#13028) 🚀
- fix: follow-up do CRM pela API recusa id de outra empresa [W+C] (#13351) 🚀
- fix: cadastro de usuário só aceita filial e contato da própria empresa [W+C] (#13357) 🚀
- feat: cadastro de destino de webhook por empresa, lado do servidor [W+C] (#13410) 🚀
- feat: aba Webhooks na tela, com a escolha do que cada destino recebe [W+C] (#13435) 🚀
- fix: venda e devolução pela API usam a mesma regra da lista [W+C] (#13487) 🚀
- fix: tela da API na forma do protótipo e exclusão recusada dita na tela [W+C] (#13554) 🚀
- fix: empresa nova do Delphi volta a ser cadastrada e quem já trabalhava entra liberado [W+C] (#13560) 🚀
- fix: só entra liberada a máquina da mesma empresa que já trabalhava [W+C] (#13576) 🚀
- fix: botão de confirmar exclusão do client fica vermelho [W+C] (#13615) 🚀
- fix: criar follow-up pela API exige a permissão de acompanhamentos [W+C] (#13626) 🚀
- refactor: remove provider de autenticação que nunca foi registrado [W+C] (#13642) 🚀
- refactor: remove formulários e serviços que nenhuma rota chama [W+C] (#13640) 🚀
- fix: atualizar contato pela API volta a gravar [W+C] (#13645) 🚀
- fix: despesa e caixa pela API recusam valor e data errados [W+C] (#13650) 🚀

### visreg — 38 (+91 manutenção)
- feat: auth bridge cross-process — destrava smoke das telas autenticadas (Fase B) (#2317) 🚀
- feat: VisregTenantSeeder minimal — ativa smoke autenticado (US-GOV-013 Fase B) (#2319) 🚀
- feat: amplia smoke autenticado pro núcleo-6 de retenção (US-GOV-013 Fase B) (#2320) 🚀
- feat: ativa Clientes no gate via MWART_CLIENTE_INDEX — fecha o núcleo-6 (8 telas) (#2323) 🚀
- feat: modo UPDATE via workflow_dispatch — baselines no runner canônico [CC] (#3933) 🚀
- fix: restaura baseline oficina-os dark sobrescrito pelo regen #4251 [CC] (#4256) 🚀
- fix: executar impacto visual classificado (#4338) 🚀
- fix: fechar falsos negativos do impacto visual (#4339) 🚀
- fix: rastrear consumidores visuais reais (#4341) 🚀
- fix: validar identidade runtime das telas (#4342) 🚀
- fix: fixar ambiente do runner visual (#4348) 🚀
- fix: exigir ledger completo de execução (#4349) 🚀
- fix: atualizar baseline explícita correta (#4353) 🚀
- fix: validar permissão do publicador (#4359) 🚀
- fix: preservar artefatos entre suítes (#4360) 🚀
- fix: estabelecer pré-condição FSM da Oficina no gate (update ⇄ verify) [CC] (#4366) 🚀
- fix: bloquear zona cinza sem aprovação (#4364) 🚀
- fix: cobrança de contrato é de `targeted` — em `global` o pixel roda o núcleo-6 [CC] (#4391) 🚀
- feat: contrato visual das 5 telas da Governanca (manifesto + baselines) (#5326) 🚀
- fix: congela o relógio do navegador E do servidor nas capturas do gate visual [C] (#5800) 🚀
- fix: o afterAll da zona cinza bloqueava MUDO — exit 2 sem uma linha de causa [C] (#5994) 🚀
- fix: classificar impacto contra HEAD^1, não contra o base.sha de quando o PR abriu [C] (#6009) 🚀
- fix: teto de passo no install-deps — espelho apt degradado comia o orçamento inteiro do job [C] (#6014) 🚀
- fix: o comentário de falha nomeia o step que reprovou, em vez de escolher a narrativa plausível [C] (#6036) 🚀
- fix: gate reprovava por tela que o PR não tocou — dívida herdada da main [C] (#6188) 🚀
- fix: dispatch escopado por `screens` regenerava as 27 baselines — faltava VISREG_SCOPE [C] (#6256) 🚀
- fix: o raio do PR não chegava a 4 dos 5 steps ENFORCING — herdada bloqueava terceiro [C] (#6272) 🚀
- fix: o raio do PR existia — e só alcançava 1 das 5 suítes de baseline [C] (#6280) 🚀
- fix: a linha VISREG-FIN-001 para de depender de QUAL suíte escreveu por último [C] (#6289) 🚀
- fix: o lever da Jana tornava a suíte L2 não-idempotente — um flake fabricaria regressão em sells-index [C] (#6361) 🚀
- fix: adição de contrato visual precisa NOMEAR a tela — `targeted` nascia vazio [C] (#6423) 🚀
- fix: zera a zona cinza — a baseline de main era foto de codigo velho, nao render nao-deterministico [C] (#6579) 🚀
- fix: o modo update escopado regrava também o estado isolado da tela pedida [C] (#6667) 🚀
- fix: as 4 frases que o #6757 tornou falsas — e a que virou no-op esconde regressão real [C] (#6761) 🚀
- feat: staging entra na allowlist do bypass — com segredo obrigatório [C] (#6994) 🚀
- fix: baseline ausente vira `skipped`, não `passed` — 2 estados da Jana eram verde estrutural [C] (#7668) 🚀
- fix: falha do Lint L2 reprova o job no fim em vez de pular a cadeia (#8012) 🚀
- fix: setup quebrado não vira "gate visual reprovou" + teto das deps 5→8 min [CL] (#8396) 🚀

### fabricacao — 36 (+19 manutenção)
- design: protótipo do Felipe — correções da tela, menu Aparência e sincronia com o Wagner [F+C] (#7991) 🚀
- design: espelho do Wagner recebe a versão do Felipe [W+C] (#8052) 🚀
- design: nome "Fabricação" no título, na ficha impressa e no rodapé [M+C] (#8110) 🚀
- design: cartões de Ordens com linha de apoio e sem o alias obsoleto do DS [M+C] (#8176) 🚀
- feat: título "Fabricação" nas telas do módulo, como no protótipo [M+C] (#8239) 🚀
- fix: "Fabricação" no rodapé de Configurações e na ficha impressa [M+C] (#8255) 🚀
- feat: Receitas com os componentes do DS, como o protótipo atual — onda 1 [M+C] (#8289) 🚀
- feat: barra de abas única das 5 telas, sobre o PageHeaderTabs do DS — onda 2a [M+C] (#8312) · `DS` 🚀
- feat: busca e categorias da Receitas como o protótipo — onda 2b [M+C] (#8320) 🚀
- feat: Receitas na grade do DS, paginando no servidor [M+C] (#8604) 🚀
- feat: Insumos e Relatório na grade do DS + 3 ajustes medidos [M+C] (#8628) 🚀
- feat: Ordens de produção na grade do DS + rascunho em contorno [M+C] (#8651) 🚀
- fix: "Copiar da receita" só copia receita da própria empresa [M+C] (#8671) 🚀
- feat: filtros das Ordens nas medidas do protótipo [M+C] (#8690) 🚀
- fix: "salvar receita" só grava dado da própria empresa [M+C] (#8698) 🚀
- feat: indicadores das Ordens com a linha de apoio do protótipo [M+C] (#8707) 🚀
- fix: canto 8px nos filtros das Ordens e cor do "Só finalizadas" [M+C] (#8715) 🚀
- fix: indicadores das Ordens na forma do protótipo [M+C] (#8745) 🚀
- fix: salvar receita aceita custo "Por unidade" [M+C] (#8741) 🚀
- feat: detalhe da ordem de produção no servidor [M+C] (#8742) 🚀
- feat: painel lateral da ordem de produção [M+C] (#8743) 🚀
- fix: quantidade da ordem diz que é a do estoque e mostra as perdidas [CC] (#8761) 🚀
- fix: "N ingredientes" da lista conta os consumidos pela ordem [CC] (#8758) 🚀
- fix: cabeçalho da aba Ordens igual ao das outras abas [M+C] (#8781) 🚀
- fix: barra de abas na mesma altura nas 5 abas (subtítulo sem teto de 60ch) [M+C] (#8790) 🚀
- fix: mesmos controles nas 5 abas — datas, rótulos, busca e interruptores [M+C] (#8795) 🚀
- feat: indicadores das Ordens seguem o filtro de local e período [M+C] (#8991) 🚀
- feat: editor de ingredientes React — etapa 1, a ficha em leitura [M+C] (#9059) 🚀
- fix: salvar receita — servidor calcula o custo e recusa receita inválida [M+C] (#9051) 🚀
- feat: editor de ingredientes React — etapa 2, a edição [M+C] (#9068) 🚀
- fix: excluir receita só apaga receita da própria empresa [M+C] (#9071) 🚀
- feat: editor de ingredientes — etapa 3, excluir receita e o link da lista [M+C] (#9072) 🚀
- fix: painel da ordem com a moldura do protótipo, montado dentro do .cockpit [F+C] (#9582) 🚀
- fix: ordem de produção só lê e grava receita da própria empresa (H1/H2) [M+C] (#9652) 🚀
- fix: gavetas de Receita e Insumo com a moldura do protótipo [F+C] (#9615) 🚀
- fix: lista de ordens em páginas e custo do período do filtro inteiro [W+C] (#13289) 🚀

### sdd — 36 (+24 manutenção)
- fix: mata o comentário factualmente falso do full_suite no scorecard (#2957) 🚀
- feat: read-side do floor MEDIR→GOVERNAR (ADR 0279 PR-1 · US-GOV-023) (#2958) 🚀
- feat: write-side do floor MEDIR→GOVERNAR (ADR 0279 PR-2) (#2961) 🚀
- feat: A5 batch 1 — 16 anchors reais (coverage 5.4→7.5%) (#2970) 🚀
- feat: conectar 2 métricas GT (drift_alarms + backfill) + 6ª catraca anchor-lint (#3140) 🚀
- feat: tripwire qualitativo do nightly (diff por-arquivo + classe de falha · P15) (#3158) 🚀
- feat: P02 — arma baseline da full-suite (armed false→true, floor 298) [CC] (#3500) 🚀
- fix: P04 piloto — self-healing do tenant biz=1 mata a cascata FK do floor [CC] (#3507) 🚀
- fix: coverage P07 vira 2ª invocação separada — floor nunca mais refém do pcov [CC] (#3622) 🚀
- fix: FV-F4 — run inválido do nightly nunca mais é silencioso (post-mortem + alerta) [CC] (#3629) 🚀
- fix: FV-F1 — Run 1 diagnóstico 2G→4G, mitiga a morte mid-suite por OOM (#3676) 🚀
- feat: sharding do junit floor — crash de 1 shard não zera a noite (SDD P04) (#4166) 🚀
- fix: V4 — lane de coverage nao estrangula mais a cadencia do floor (timeout -k + guard anti-truncamento) (#4170) 🚀
- fix: V1 sharding — shards sobrevivem (exclude Browser + quarentena killer-test mid-run) (#4188) 🚀
- fix: shards-plan v2 — disjunção recursiva (mata a classe 1062/coleta da nightly) [CC] (#4199) 🚀
- fix: distiller_freshness não fabrica stale em checkout shallow (o 6 era artefato de medição, não dívida) [CC] (#4201) 🚀
- fix: corrige 2 mentiras do scorecard (comentário armed:true + enum status:aceito) (#4760) 🚀
- feat: RE-ARMA full_suite_pass_rate no GT-G3 — a métrica-mãe volta a morder (#4761) 🚀
- feat: sdd-from-source — agent das 3 camadas (ADR 0351) + piloto Produto/Edit [W] (#4767) 🚀
- feat: trio de Produto/Show e Produto/Index — 13 UC ancorados nas 3 fontes (#4808) 🚀
- feat: template de SDD + máquina calibrada por 3 corridas e 3 avaliações céticas (#4809) 🚀
- feat: trio do Produto/BulkEdit — módulo 7/7 telas + anti-gaming no painel (#4823) 🚀
- feat: contratos dos 4 fluxos Blade do Produto + anti-gaming v2 (#4826) 🚀
- feat: SDD + contratos de Financeiro — anchor-lint 93,1% → 100% [C] (#4867) 🚀
- feat: SDD + contratos de Compras — chip da Onda 2 [C] (#4864) 🚀
- feat: SDD + contratos de Sells — lane nova e o 1º teste HTTP/DB [C] (#4868) 🚀
- feat: SDD + contratos de OficinaAuto — 12 → 51 UC, lacunas 18 → 6 [C] (#4869) 🚀
- feat: SDD + contratos de Fiscal — reaplicado sobre o main atual [C] (#4891) 🚀
- feat: SDD + contratos de Ponto — 2 bugs 🔴 de compliance CLT [C] (#4865) 🚀
- feat: SDD + contratos de Cliente — 7/7 telas, e o mascarador que não redige [C] (#4870) 🚀
- feat: SDD + contratos de ComunicacaoVisual — chip da Onda 4 [C] (#4907) 🚀
- feat: SDD + contratos de KB — chip da Onda 4 [C] (#4904) 🚀
- feat: SDD + contratos de TeamMcp — chip da Onda 4 [C] (#4905) 🚀
- feat: SDD + contratos de Vestuario — chip da Onda 4 [C] (#4906) 🚀
- feat: SDD + contratos de RecurringBilling — chip da Onda 5 (#4914) 🚀
- feat: SDD + contratos de NfeBrasil — chip da Onda 5 (#4913) 🚀

### legacy-migration — 34 (+2 manutenção)
- fix: leitor Firebird ganha has_column e schema 1514 do Sabor Brasil medido [W+C] (#10167) 🚀
- fix: itens de venda, produtos inativos e venda sem documento (Sabor Brasil) (#10248) 🚀
- feat: tabela legacy_archive_rows para arquivar log e histórico do Delphi [F+C] (#10245) 🚀
- fix: título RECEBIDA do Delphi entra como receber, não pagar (Sabor Brasil) (#10868) 🚀
- fix: produto do Delphi leva NCM e origem; modo --so-fiscal (Sabor Brasil) (#10876) 🚀
- feat: contatos pelo cadastro PESSOAS do Delphi, inclusive sem CPF/CNPJ (Sabor Brasil) [F+C] (#11297) 🚀
- feat: conferência WR2 × oimpresso por cliente, só leitura [W+C] (#12231) 🚀
- fix: produto do Delphi com o código de ligação e os inativos [M+C] (#12429) 🚀
- fix: unidades do Delphi com cada grafia como está [M+C] (#12430) 🚀
- fix: saldo e custo do produto vêm dos campos que o Delphi usa [M+C] (#12431) 🚀
- feat: código do produto no fornecedor e aviso de unidade de compra [M+C] (#12432) 🚀
- feat: tipo do item pelo modelo do Delphi e avisos a conferir [M+C] (#12433) 🚀
- feat: estoque, compras e complementos no migrar-tudo [M+C] (#12434) 🚀
- feat: itens de venda pelo código do Delphi, com medidas e item só texto [M+C] (#12479) 🚀
- feat: compras do Delphi lidas de NF_ENTRADA, como estão [M+C] (#12500) 🚀
- fix: item de venda com quantidade zero não vira 1 (#12528) 🚀
- feat: produto do Delphi já nasce com o tipo do modelo (#12524) 🚀
- feat: nota de compra aberta com item sem produto trava a migração (#12526) 🚀
- feat: script que tira das compras os itens de venda pendurados nelas (#12533) 🚀
- feat: conferência depois da carga no fim do migrar-tudo (#12537) 🚀
- feat: reimportar itens só das vendas que estão sem item (#12535) 🚀
- feat: regrava só as vendas de um arquivo, com antes -> depois no dry-run (#12539) 🚀
- feat: itens de venda medidos sem gravar, só pelo Firebird [M+C] (#12551) 🚀
- feat: item vendido por peça traz largura e comprimento [M+C] (#12543) 🚀
- feat: casos de uso da migração e importador sem aviso de NCM [M+C] (#12544) · `DS` 🚀
- feat: importador grava IPI, ST e outras despesas da compra (UC-MIG-14) [M+C] (#12673) 🚀
- feat: importar só os mensalistas do Delphi e levar e-mail de NF-e e IM [W+C] (#12791) 🚀
- feat: histórico de mensalidade do Delphi no Financeiro [W+C] (#12792) 🚀
- fix: chave do título do Financeiro é a PK do Delphi em todos os modos [W+C] (#12800) 🚀
- feat: separar títulos juntados pela carga antiga e lançar perda 2011–2016 [W+C] (#12822) 🚀
- fix: conferência e perda em 4 casas, como a coluna grava [W+C] (#12823) 🚀
- fix: simulação única das 3 cargas da migração e conferência pela chave nova (#12945) 🚀
- feat: simular a carga inteira do Delphi sem gravar (#13506) 🚀
- feat: UC-MIG-01 — não gravar o nome e o modelo do Delphi no produto (para decidir) [M+C] (#12549) 🚀

### prototipo-ui — 32 (+29 manutenção)
- feat: PROCESSO_MEMORIA_CC + DS-GUARD/integrity (handoff Cowork) (#2116) · `DS` 🚀
- feat: kit DS v6 — showcase + receita + gabarito-vendas (#2165) · `DS` 🚀
- feat: registra caixa-unificada no cowork-map (destrava ingest da Inbox) (#3040) · `DS` 🚀
- feat: cowork-map v2 — handoff completo por prefixo (18 telas + handoff-buckets) (#3042) · `DS` 🚀
- feat: portao barato pra handoff Cowork — detecta se mudou (zero LLM) [CC] (#3409) · `DS` 🚀
- fix: detectar-telas aceita header `module=` (falso AMBIGUO no Caixa) [CC] (#3923) · `DS` 🚀
- feat: fingerprint Onda 1 — vetor 14→25 campos + furo 4/5 + captioning-lite [CC] (#3959) · `DS` 🚀
- feat: fingerprint Onda 2 — containers (causa do layout) + compostos/cards (furo 3) [CC] (#3961) · `DS` 🚀
- feat: fingerprint Onda 3a — harness Playwright (responsivo + matriz de temas) [CC] (#3962) · `DS` 🚀
- feat: trava de âncora no --compare do fingerprint (fail-closed) [CC] (#3967) · `DS` 🚀
- feat: F5 — trava de âncora ganha check de conteúdo (rótulos .jsx × captura) [CC] (#3971) · `DS` 🚀
- fix: F5 extração poluída por código → falso-refuse (pego pelo teste do processo) [CC] (#3973) · `DS` 🚀
- feat: style-fingerprint passada de elevação por inventário (Onda 3) [CC] (#3993) · `DS` 🚀
- feat: mecanismo do &lt;tela&gt;.map.json — ponte design↔código persistente (#4020) · `DS` 🚀
- feat: proto vira BASELINE versionado — render-proto-baseline mecaniza o passo 1 do loop de fidelidade [CC] (#4033) · `DS` 🚀
- feat: consumir-map fecha o ciclo do <tela>.map.json — Fase 4 consome + sha por CONTEÚDO (ADR 0324) [CC] (#4048) · `DS` 🚀
- feat: operacionaliza proto-baselines — Sells+Compras reais + nudge de compare no design-memory-gate [CC] (#4042) · `DS` 🚀
- feat: fingerprint cobre estados hover/focus/active + mobile 375 (Onda 3a.2 · chip C-F2) [CC] (#4489) · `DS` 🚀
- feat: G14 contraste AA + G15 foco visível no probe qa-conformance [CC] (#4597) · `DS` 🚀
- fix: espelho Cowork incoerente — 14 arquivos que nunca desceram + a fiação [C] (#5743) · `DS` 🚀
- fix: os 7 achados do adversário no medidor de frescor do espelho [C] (#5754) · `DS` 🚀
- fix: separa MEDIR de CONSERTAR + reconcilia o protocolo (o ZIP morreu) [C] (#5757) · `DS` 🚀
- fix: 13 duplicatas na raiz, 7 DEFASADAS — e o charter tinha 2 âncoras discordando [C] (#5758) · `DS` 🚀
- fix: 3 arquivos do espelho DEFASADOS — e o piso do harness, medido [C] (#5761) · `DS` 🚀
- fix: o protocolo de import ainda mandava usar o ZIP morto — skill, RUNBOOK e ADR 0325 [C] (#5767) · `DS` 🚀
- feat: tolerância declarada por eixo na fidelidade — banda medida no corpus, fronteira travada [C] (#5791) · `DS` 🚀
- fix: o --preview-ds era CEGO pras fontes — 7 @font-face falhavam calados [C] (#5806) · `DS` 🚀
- feat: chat-jana.jsx desce do vivo — 7 semanas de defasagem fechadas [C] (#5816) · `DS` 🚀
- fix: o espelho foi remendado à mão e ninguém soube — conserta e arma a defesa [C] (#5854) · `DS` 🚀
- fix: declara no charter o destino de 6 protótipos órfãos — 26→19 [C] (#6195) · `DS` 🚀
- fix: --atualizar preserva chave extra por PARTE no map.json [C] (#6915) · `DS` 🚀
- fix: restaura 11 recibos _saida apagados pelo #7224 [C] (#7842) · `DS` 🚀

### deploy — 31 (+12 manutenção)
- fix: forçar invalidação OPcache pra novas mudanças entrarem em prod (#2288) 🚀
- fix: remove --no-dev do dump-autoload OPcache — destrava prod (Scribe 500) (#2316) 🚀
- fix: set -o pipefail nos comandos críticos remotos — fim do mascaramento (#2321) 🚀
- fix: OPcache step usa composer do PATH + Maintenance OFF if:always() (fix outage #2484) (#2486) 🚀
- fix: OPcache cache-bust redundante nunca bloqueia o smoke gate (#2487) 🚀
- fix: publish corrige path (public/css) + failsafe maintenance (#2523) 🚀
- fix: OPcache-invalidate só touch (best-effort), remove dump-autoload flaky (#2524) 🚀
- fix: SSH robusto Hostinger — -4 IPv4 + warm-up + retries (causa raiz dos 255) (#2526) 🚀
- fix: SSH robusto de verdade — warm-up na PORTA SSH + retry no comando (resolve 255 recorrente) (#2535) 🚀
- fix: restaura ConnectTimeout em MINUTOS (canon hostinger.md) — meu fix anterior encurtou e piorou (#2538) 🚀
- fix: boot smoke console gate + dump-autoload no force-rebuild (ADR 0216, reincidência 2026-06-17) (#2912) 🚀
- fix: ignora ext-sodium no composer (desbloqueia deploys do main) (#2959) 🚀
- fix: ignora ext-sodium no composer (desbloqueia pipeline de prod) (#2960) 🚀
- fix: Failsafe/Tail só SSHam se maintenance ligou (para de pendurar no flake do pré-check) (#3060) 🚀
- fix: endurece classmap-authoritative stale — verify pós-dump + boot gate WEB + token self-heal (#3296) 🚀
- fix: site para de cair a cada compilacao — 2 causas medidas [C] (#5690) 🚀
- fix: o failsafe desfazia a página de manutenção — eram 3 invocações, o #6309 consertou 1 [C] (#6330) 🚀
- fix: sai o --classmap-authoritative — a flag que transformava classmap atrasado em 500 [C] (#6333) 🚀
- fix: o runbook de recuperação ainda mandava rodar a flag que o #6333 tirou [C] (#6334) 🚀
- fix: fonte e bundle passam a sair do MESMO commit — 11 de 13 deploys publicavam par descasado [C] (#7679) 🚀
- perf: o snapshot pré-deploy para de comprimir .git e os backups do spatie — 305s → 66s [C] (#7685) 🚀
- fix: classifica leve×completo contra o último deploy OK, não contra event.before [C] (#7820) 🚀
- fix: classifica-push não derruba o deploy por SIGPIPE na lista longa (#8033) 🚀
- fix: base do deploy procurada commit a commit, não pela listagem velha [CL] (#8190) 🚀
- feat: aguardar-deploy.mjs — espera o deploy que contém um commit, sem perder o intermediário [CL] (#8169) 🚀
- fix: gate de bundle compara o /login com o manifest do build [CL] (#8309) 🚀
- fix: chaves do Passport em 660 (estavam 775) [CL] (#8538) 🚀
- fix: sonda sem credencial das chaves do Passport [CL] (#8544) 🚀
- revert: volta o composer install com require-dev em produção (desfaz #8857) [CL] (#8880) 🚀
- fix: smoke da onda F abre as telas mesmo sem usuário com login nas empresas 98/99 (#12456) 🚀
- perf: guardar o ponto de volta não percorre mais bundles antigos [W+C] (#13432) 🚀

### nfse — 31 (+18 manutenção)
- fix: ambiente de emissão resolvido por-business (cutover fiscal biz=164) (#2147) 🚀
- fix: FK nfse_emissao_id INT casa com nfse_emissoes (erro 3780, destrava suíte MySQL) (#2218) 🚀
- fix: instrumenta cancelar() com OtelHelper::spanBiz nfse.cancelar (D9 Wave 28) (#2678) 🚀
- fix: OtelHelper spanBiz extras array + DatabaseTransactions teste RC-16 (#2717) 🚀
- fix: paga a dívida de frontmatter do BRIEFING (ficou fora do #7329) (#7334) 🚀
- fix: certificado da NFS-e lido pelo CertificadoService — pfxDecriptado/senhaDecriptada não existiam [CL] (#9218) 🚀
- feat: retenção federal marcada na nota vai para a DPS — thread 23b Fiscal [CL] (#9215) 🚀
- feat: cTribNac pela lista de serviços nacional (Anexo B) com escolha do desdobro — thread 23d Fiscal [CL] (#9226) 🚀
- fix: tipa o grupo 2 da chaveLc116 e volta o typecheck do main ao verde [W+C] (#9241) 🚀
- fix: NFS-e só se liga a venda da própria empresa (Tier 0) [C] (#10972) 🚀
- fix: cancelamento honesto — só grava cancelada com confirmação do provedor [C] (#10987) 🚀
- fix: detalhe com cancelamento que mostra erro e progresso, data, ambiente e nova emissão com a venda — lote 3.2 [C] (#11044) 🚀
- fix: retentativa não cria nota em dobro (lote 2, PR 2.2) [C] (#11025) 🚀
- fix: lista filtra competência pelo mês, sem XML na prop e com defer — lote 3.1 [C] (#11041) 🚀
- fix: certificado fora da fila e PII redigida (lote 2, PR 2.3) [C] (#11032) 🚀
- fix: config apagada não emite e testes alinham ao contrato do lote 2 [C] (#11069) 🚀
- fix: testes da tela que caíram com o #11041 (closure + D6 defer) [C] (#11067) 🚀
- fix: campos do formulário de emissão com rótulo associado (axe CRITICAL) — lote 3 [C] (#11062) 🚀
- fix: nfse:health lê o certificado e os erros que existem [C] (#11023) 🚀
- fix: agenda queue:work da fila nfse no Kernel [C] (#11080) 🚀
- fix: emite e cancela com o certificado ativo da empresa, o mesmo da NF-e [W+C] (#11144) 🚀
- feat: cancela pelo evento e101101 assinado, no lugar do DELETE (#11132) 🚀
- feat: endpoint do ambiente e do prestador da NFS-e por empresa [W+C] (#11137) 🚀
- feat: NFS-e autorizada vai ao tomador com PDF, XML e boleto anexados (US-FIN-091 CU-BJ-04) [W+C] (#12784) 🚀
- fix: rejeição da Sefin mostra o Complemento (qual elemento falhou) [W+C] (#12832) 🚀
- feat: DPS e cancelamento no leiaute 1.02 em homologação; produção segue 1.01 [W+C] (#12836) 🚀
- fix: DPS do optante ME/EPP leva regApTribSN=1 (regra da Sefin) [W+C] (#12838) 🚀
- feat: ME/EPP manda pTotTribSN com a alíquota do Simples da empresa [W+C] (#12848) 🚀
- feat: /nfse vira a aba NFS-e do Fiscal; detalhe e emissão com as abas [W+C] (#12853) 🚀
- feat: alíquota provisória do Simples não vai para produção [W+C] (#13573) 🚀
- fix: sem alíquota do ISS, o sistema não presume 5% [W+C] (#13553) 🚀

### outros — 31
- outros: Reforço AppShell + testes + CSS (handoff Cowork 2026-06-02) (#2119) 🚀
- outros: Handoff Cowork (Claude Design) — fix KPI Financeiro @container + mirror CRM trio (#2126) 🚀
- outros: EVAL-001: evals de comportamento dos agentes (onda 1/3) (#2478) 🚀
- outros: ADR 0266: status proposto -> aceito (#2479) 🚀
- outros: US-FIN-029 — Unificado: 3 lentes no header (direção [W] 2026-05-31) [F2 PR-1] (#2494) 🚀
- outros: PR-A2: Onda A — memória git=SSOT, demove autoridade da espinha (Tier 0 · decisão [W]) (#2877) 🚀
- outros: PR-A3: [W] para de colar — memória via cowork-inbox (Onda A · decisão [W]) (#2878) 🚀
- outros: PR Onda B: intake via GitHub Issue + congela fila COWORK_NOTES (decisão [W]) (#2880) 🚀
- outros: Onda E: ratificação do Protocolo v2 (colapso) — você numera [W] (#2884) 🚀
- outros: docs+test(governance): P09 — trio das 12 US-PONT (anchor + covering tests) [CC] (#3473) 🚀
- outros: [WIP] P10 batch 1 — âncoras Sells verificadas (0 dead, entry gate pendente trio) [CC] (#3483) 🚀
- outros: test/fix(arquivos): lane Pest MySQL + assert multi-tenant robusto + fix --suspicious crash (follow-up #3658) [CC] (#3666) 🚀
- outros: design-memory: sentinela de frescor do espelho Cowork + limpeza de 42 relatórios meta (0325 retirada, alinhado ao §0.2) (#3880) 🚀
- outros: ⚠️ perf(vendas,compras,estoque): D-14 partial reload nas LISTAGENS — NÃO MERGEAR sem Wagner [CC] (#3904) 🚀
- outros: Delete readme.pdf (#4697) 🚀
- outros: Revert "fix(produto): editar produto para de zerar estoque/flags" (#4943) — Blade de produção sem smoke [C] (#4994) 🚀
- outros: Trilha D · três artefatos medidos por fora (D2 agents · D4 índice · D7 fluxo de venda) (#5847) 🚀
- outros: governança: elimina tolerância multi-tenant ao tocar Model (#7601) 🚀
- outros: design-sync: handoff 40 + alvo medido do drawer do Financeiro (thread 00) [C] (#7969) · `DS` 🚀
- outros: Gerente de gabinete: celular do dono sem formulário e onda A (Jana pelo motor, painel em todas as telas) (#12332) 🚀
- outros: Onda B do gerente de gabinete: desfazer, degraus, tarefas, rotinas e recados (#12333) 🚀
- outros: Gerente de gabinete, onda C: memória, jeito de escrever, trabalho longo, e-mail e agenda (#12334) 🚀
- outros: Núcleo da gráfica na Venda V3: medidas, OS da produção, painel e faturar (#12335) 🚀
- outros: Orçamento abre na Venda V3 pela gaveta, e a gráfica virtual medida (#12338) 🚀
- outros: Venda V3: 3 casas gravadas como digitadas, conversão que aprova e baixa que marca paga (#12340) 🚀
- outros: Casas decimais da quantidade e do unitário por empresa (UC-V425) (#12342) 🚀
- outros: Gerente de gabinete, onda D: cartão na tela do trabalho, ações nas revisões e 12 fontes novas (#12344) 🚀
- outros: Onda E: telas da Produção, Comunicação Visual, Fiscal e compras prontas para o ar (#12347) 🚀
- outros: [F+C] Devolução V3.2 onda 7 — compra: expedição e conta a pagar (#12296) 🚀
- outros: [F+C] feat(vendas): consignação — remessa e acerto (onda 8 Devolução V3.2) (#12393) 🚀
- outros: [W+C] Arquivos do Inter: tela guiada com o passo de hoje (#13426) 🚀

### nfe — 29 (+4 manutenção)
- fix: retry pós-falha não viola nfe_emissoes_biz_tx_unique (#2120) 🚀
- fix: retry-with-backoff em erro de transporte SEFAZ (connection reset) (#2125) 🚀
- fix: FS-DA é tpEmis=5 (NF-e mod 55), não 9/NFC-e — 6 sites do canon [C] (#6524) 🚀
- feat: schema da contingência SEFAZ — US-NFE-006 fase 1 [C] (#6527) 🚀
- feat: ativar/desativar contingência por tenant — US-NFE-006 fase 2 [C] (#6529) 🚀
- feat: persistir saúde da SEFAZ por UF — US-NFE-006 fase 3 [C] (#6538) 🚀
- feat: emitir E transmitir em contingência — US-NFE-006 fases 4+5 [C] (#6549) 🚀
- fix: colisão de constante CONT_BIZ entre 2 testes da contingência [C] (#6562) 🚀
- feat: nota com os itens reais — um det por linha da venda (thread 17) [CL] (#8836) 🚀
- feat: contingência SVC-AN/SVC-RS e evento EPEC 110140, com escolha de modo [C] (#9718) 🚀
- feat: regime próprio do local emissor e regra fiscal por regime (P-155) (#10161) 🚀
- fix: ICMS-ST dentro do estado para contribuinte, na nota e na venda (P-153) (#10162) 🚀
- feat: venda bonificada sai como NF-e de bonificação — CFOP 5910/6910, tPag 90 (P-154) (#10178) 🚀
- feat: regras tributárias do Delphi do Sabor Brasil por CSV com dry-run (#10185) 🚀
- fix: testes de bonificação sem banco na lane SQLite (UC-FNFE-58) (#10197) 🚀
- feat: bonificação tributa pela regra da operação dela (Sabor Brasil item 2) (#10196) 🚀
- feat: --criar-operacoes no nfe:importar-regras-csv (UC-NFIM-07) (#10198) 🚀
- feat: histórico do manifesto do Delphi + CNPJ destinatário no DF-e (ADR ARQ-0007 p.6) [F+C] (#10305) 🚀
- feat: CST/CFOP incoerente avisa e não bloqueia (Sabor Brasil) [F+C] (#10300) 🚀
- feat: CEST e GTIN do cadastro no XML da NF-e [F+C] (#10314) 🚀
- fix: DIFAL, ST e FCP também no nível 4 do motor tributário [W+C] (#10377) 🚀
- feat: CST de PIS/COFINS vem da regra fiscal; 07 só como fallback (R-NFE-025b) (#10877) 🚀
- feat: tela da regra mostra e edita o CST de PIS/COFINS (R-NFE-025b · UC-NFRF-09) (#10879) 🚀
- fix: destinatário lê o indicador de IE gravado pelo drawer [W+C] (#11509) · `DS` 🚀
- fix: recorrência — a nota da fatura paga só sai se o plano estiver marcado com nota (#12244) 🚀
- feat: a NF-e da venda leva os boletos em aberto anexados (US-FIN-091 onda 1) (#12245) 🚀
- feat: chave da reforma (CBS e IBS) por empresa na tela de config default (#12305) 🚀
- feat: CBS e IBS ligado para todas as empresas do Simples e MEI (#12652) 🚀
- fix: segura CBS e IBS do Simples e MEI até março (#12938) 🚀

### team-mcp — 27 (+4 manutenção)
- fix: McpToken SoftDeletes — corrige crash deleted_at + completa audit LGPD (#2742) · `DS` 🚀
- feat: heartbeat do ingest pra matar SPOF do watcher (#2791) · `DS` 🚀
- feat: IngestLivenessService — heartbeat fresh/stale/dead (B-LIVE-CHECK, Leva 2) (#2796) · `DS` 🚀
- fix: IngestLivenessService array shapes — restaura TeamMcp 81 (follow-up #2796) (#2797) · `DS` 🚀
- feat: Forja PR-2 — re-skin DS v6 da tela CcSessions (#2821) · `DS` 🚀
- feat: Forja PR-4 — re-skin DS v6 conservador da tela Team (tokens MCP) (#2824) · `DS` 🚀
- fix: corrige link SPEC morto no empty-state CcSessions (#2827) · `DS` 🚀
- feat: Forja PR-1 — re-skin DS v6 da tela Tasks (#2819) · `DS` 🚀
- feat: Forja PR-3 — cria a tela Scorecard (Saúde · Facts+Checks) (#2823) · `DS` 🚀
- feat: Forja PR-A — shell do cockpit do cowork loop (#2840) · `DS` 🚀
- feat: Forja — aba Triagem real (fiel ao protótipo) (#2843) · `DS` 🚀
- feat: Forja — completa as 5 abas restantes do cockpit (#2848) · `DS` 🚀
- refactor: Forja vira hub único — fusão com TeamMcp (sem telas concorrentes) (#2853) · `DS` 🚀
- feat: PR-1 loop handoff zero-paste — persistência + ingest assinado (Fase 0 ADR 0283) (#2904) · `DS` 🚀
- feat: PR-2 tools handoff-pending + handoff-ack (Fase 0 ADR 0283) (#2905) · `DS` 🚀
- feat: PR-4 handoff:stale-alert — pending-velho → inbox ops (Fase 0 ADR 0283) (#2906) · `DS` 🚀
- fix: recupera grade 75→79 — cross-tenant guard do CoworkHandoff + OTel no GitMainResolver (#2914) · `DS` 🚀
- fix: A2 guard ignora docblock ao grep Cache::flush (HandoffAckTool) (#2916) · `DS` 🚀
- feat: handoff zero-paste sync Cowork→repo (PR-6 · ADR 0283) (#2921) · `DS` 🚀
- feat: handoff-lever — liga as levers da fila (PR-7 · ADR 0283) (#2924) · `DS` 🚀
- feat: badge 'conflito' cruza ack × required checks reais do PR (ADR 0283 Gap 2) (#2927) · `DS` 🚀
- feat: fia os botões de lever da Forja ao handoff-lever (PR-7b · ADR 0283) (#2930) · `DS` 🚀
- fix: TeamScopes + Tools guardam props deferidas — first render crashava [CC] (#3869) · `DS` 🚀
- refactor: migra barra de visão Tasks/Index pro SubNav canon [CC] (#4312) · `DS` 🚀
- fix: cc-ingest para de stripar content/tokens no /api/cc/ingest [CC] (#4503) · `DS` 🚀
- feat: captura model por mensagem no cc-ingest (G5 pricing) [CC] (#4517) · `DS` 🚀
- fix: o Pest das rotas Forja nunca rodou — conserta e dá lane ao módulo [CC] (#4887) · `DS` 🚀

### caixa-unificada — 26 (+1 manutenção)
- fix: modo escuro legível + colapsa Customer 360 vazio (#2818) · `DS` 🚀
- fix: chip do canal WhatsApp live (whatsmeow) caía em "em breve" (#2822) · `DS` 🚀
- fix: alinha bolhas/timestamp/fundo ao protótipo (batch visual 1) (#2838) · `DS` 🚀
- fix: botões de ação uniformes (.os-btn baseline) — Onda 2.1 (#2839) · `DS` 🚀
- fix: SLA pill 4 estados + dot animado (Onda 2.2) (#2841) · `DS` 🚀
- feat: Saldo + Histórico do cliente no Contexto (US-WA-308 · Onda 3) (#2845) · `DS` 🚀
- fix: wrapper flex-col alinha bolhas enviadas à direita (#2849) · `DS` 🚀
- fix: wrapper da bolha usa primitivo Stack (catraca layout) (#2850) · `DS` 🚀
- fix: composer com botões discretos (fiel ao protótipo) (#2852) · `DS` 🚀
- feat: Contexto recolhível (trilho 44px, canon Cowork) (#2858) · `DS` 🚀
- fix: SLA pill nítida (contorno na lista, sólido no header) (#2859) · `DS` 🚀
- fix: header sem ícone-caixa (fiel ao canon Cowork) (#2860) · `DS` 🚀
- refactor: remove faixa de canais (Onda 1 — Canal vai pro popover Filtros) (#2875) · `DS` 🚀
- feat: filtros em 2 botões — Status (dropdown) + Filtros (popover) — Onda 2 (#2879) · `DS` 🚀
- fix: header usa <Inline> — fecha o layout-primitives ratchet do #2879 (#2883) · `DS` 🚀
- fix: scrollbar fina visível na lista e no thread (#2888) · `DS` 🚀
- feat: redesign ChannelHealthBanner com visual Cowork (warn/err, dispensável, multi-canal) (#2963) · `DS` 🚀
- fix: banner de saúde no topo da LISTA + layout via primitivos (follow-up #2963) (#2968) · `DS` 🚀
- fix: Reconectar não pinta "sessão ativa" como erro vermelho (#2984) · `DS` 🚀
- feat: saúde de canal em tempo real — Caixa consome whatsmeow.* do Centrifugo (último elo Phase B) (#3002) · `DS` 🚀
- feat: composer em 2 linhas (input no topo) — C1 handoff Cowork (#3047) · `DS` 🚀
- feat: composer polish C2/C3/C4 (botões discretos + Resp/Nota ícone + divisor) (#3050) · `DS` 🚀
- feat: composer polish (C2/C3/C4) + thread favorito/cleanup (T2/T3) (#3052) · `DS` 🚀
- feat: T1 — Resumir/Perguntar do header → Contexto (seção Inteligência) (#3053) · `DS` 🚀
- feat: Contexto vira drawer lateral (handoff [W] 2026-06-19) (#3054) · `DS` 🚀
- fix: composer — ordem de foco do teclado = ordem visual (a11y, WCAG 2.4.3) (#3061) · `DS` 🚀

### docs — 25 (+14 manutenção)
- fix: corrige 5 links internos quebrados (slug + profundidade) (#3147) 🚀
- fix: corrige 12 links decisions/ com slug defasado em 5 SPECs (#3152) 🚀
- feat: porta única e guardião contra duplicatas (#4672) 🚀
- feat: adversário de realocação documental (#4675) 🚀
- feat: classifica realocação pelas três camadas (#4676) 🚀
- feat: fecha ciclo de realocação documental transacional (#4677) 🚀
- fix: limita histórico de movimentos ao HEAD (#4678) 🚀
- fix: fecha P1/P2 do review da máquina de realocação documental (#4679) 🚀
- feat: lote coeso + confiança de consolidação + piloto real dominio/→dominios/ (#4681) 🚀
- fix: histórico de realocação verifica realidade no HEAD (mata recibo fantasma) [CC] (#4685) 🚀
- fix: banner STALE auto-declarado derruba confiança do realocador [CC] (#4687) 🚀
- feat: move-with-tombstone na máquina de realocação documental [CC] (#4688) 🚀
- fix: doc já na família não é achatado (bug pego em teste real) (#4691) 🚀
- feat: Fase 1 — registro de placement declarado (classificador lê, não adivinha) (#4692) 🚀
- feat: relink contexto-consciente + convergência dos 11 comparativos→research [CC] (#4693) 🚀
- fix: frontmatter YAML válido em concorrentes-com-visual.md (reference schema) [CC] (#4695) 🚀
- feat: convergência comparativos→research/comparativos/ + registro Fase 2 (pós-colisão #4692/#4693) (#4694) 🚀
- feat: raiz canonical — fecha organização documental (Onda 2/3 dissolvidas) (#4696) 🚀
- feat: registro, padrão e trava das vistas publicadas [C] (#5006) 🚀
- feat: /documentacao — a pagina E a fonte, renderizada (#5182) 🚀
- feat: busca no acervo + abrir qualquer documento em /documentacao (#5199) 🚀
- feat: diagramas viram Mermaid — versionados e revisaveis em PR (#5210) 🚀
- feat: briefing entra no acervo de /documentacao [W] (#5295) 🚀
- fix: escopo do acervo deriva de TIPOS_DOC, nunca digitado (#5297) 🚀
- fix: reaponta 6 refs de código do stub Copiloto pra verdade viva em Jana [C] (#5596) 🚀

### qa — 25 (+7 manutenção)
- feat: especialista de tela + catraca de cobertura sustentável (proposta) (#2215) 🚀
- feat: screen-grade enforcement — seed 222 scorecards + catraca anti-regressão (#2223) 🚀
- fix: contar contratos visuais executáveis (#4343) 🚀
- fix: publicar cobertura em todo PR (#4350) 🚀
- fix: medir apenas telas Inertia reais (#4351) 🚀
- fix: preservar cobertura por identidade de tela (#4352) 🚀
- feat: resolver por-tela (--screen) — acha TODOS os arquivos da tela + flag de ambiguidade (#4549) 🚀
- feat: charter DECLARA artefatos → resolver por-tela resolve por DECLARAÇÃO, não por nome (#4553) 🚀
- fix: catraca de nota passa a ver DELEÇÃO de scorecard (vetor 2) [C] (#5552) 🚀
- fix: porta viva ganha kebab nas chaves de nome — 8 artefatos existiam e ela dizia "ausente" [C] (#5628) 🚀
- feat: publica cobertura de VRT como eixo próprio no screen-coverage-map [C] (#5785) 🚀
- feat: uc-id-lint — id de UC fora do formato não falha, fica INVISÍVEL (#6157) 🚀
- feat: uc-lane-coverage — o teste que o casos.md cita roda em alguma lane? (#6158) · `DS` 🚀
- fix: uc-lane-coverage consome o DONO da derivação, e conserta um falso-negativo nele (#6161) 🚀
- fix: o uc-lane-coverage lia SO a tabela — 57 casos.md com 386 UC eram invisiveis [C] (#6315) · `DS` 🚀
- fix: o meta-teste do casos-gate não acordava — nem mordia — no drift das suas 2 deps [C] (#6331) · `DS` 🚀
- feat: guard de pele paralela no espelho Cowork + limpeza da esteira [C] (#6489) 🚀
- fix: eixo a11y credita auditoria DECLARADA no contrato visreg — Ponto sai de 0 [C] (#6852) 🚀
- fix: eixo a11y mede a CHAMADA de axe, não a palavra — 2 falso-positivos saem [C] (#6872) 🚀
- feat: PR-A4 — a11y medida nos dois lados, com ratchet que so desce [C] (#7489) 🚀
- refactor: o cálculo de contraste passa a ter UM dono — a duplicata do A2 sai [C] (#7494) 🚀
- fix: prototipo-readiness troca o ponto do slug por hífen (kb/Index.v2) [C] (#7751) 🚀
- fix: screen-grades-ratchet mede o que o PR mudou vs merge-base, não a ponta (#7775) 🚀
- fix: screen:files acha RUNBOOK/visual-comparison na pasta que o charter declara [C] (#10492) 🚀
- feat: gerente de usabilidade do sistema inteiro (#12320) 🚀

### shell — 25 (+1 manutenção)
- feat: sidebar vira drawer flutuante no mobile (≤768px) (#2887) · `DS` 🚀
- fix: main-body position:relative — elimina o branco infinito no fim das telas do cockpit [CC] (#3915) · `DS` 🚀
- fix: subnav tab ativo roxo universal (não hue-por-grupo verde 145) [CC] (#3921) · `DS` 🚀
- fix: D-2 da ADR 0340 — o modo `auto` deixa de colapsar em direções opostas [CC] (#4386) · `DS` 🚀
- feat: sidebar vira rail automaticamente em viewport estreita (<=1280) [C] (#6578) · `DS` 🚀
- feat: Forja vira item do grupo PLATAFORMA no sidebar, como no protótipo [C] (#7038) · `DS` 🚀
- fix: Aparência com as 2 opções do protótipo e o ✓ seguindo a escolha [C] (#7864) · `DS` 🚀
- fix: Sair pede confirmação inline antes de encerrar a sessão [C] (#7867) · `DS` 🚀
- fix: Central de ajuda leva à documentação, não às configurações [W+C] (#10292) · `DS` 🚀
- fix: só um item ativo por grupo na sidebar — Profissionais não acende Linha de cuidado junto (#11851) · `DS` 🚀
- fix: remove o painel "Tweaks" que aparecia como texto solto no canto [W+C] (#12168) · `DS` 🚀
- fix: telas internas ocupam a largura disponível em vez da largura do conteúdo [W+C] (#12209) · `DS` 🚀
- fix: "Reclamar ou sugerir" fixo na barra lateral, sem cobrir a venda [W+C] (#12269) · `DS` 🚀
- feat: moldura ao lado, a mesma tela sem menu para o painel da Jana (#12484) · `DS` 🚀
- feat: cliente abre ao lado da conversa (#12493) · `DS` 🚀
- fix: moldura ao lado lê a empresa da sessão na hora de desenhar (#12516) · `DS` 🚀
- feat: plano da Jana e anel de uso da IA no rodapé do menu (#12724) · `DS` 🚀
- feat: tira o botão "Assistente" da barra lateral [W+C] (#12798) · `DS` 🚀
- fix: anel de uso da Jana no fim do rodapé, sem cobrir a seta [W+C] (#12801) · `DS` 🚀
- feat: menu, trilha e atalhos trocam só a página filha, sem recarregar o navegador [W+C] (#13266) · `DS` 🚀
- refactor: 11 telas com título variável mantêm o menu montado [W+C] (#13296) · `DS` 🚀
- refactor: 33 telas mantêm o menu montado e o CI trava a volta do padrão antigo [W+C] (#13280) · `DS` 🚀
- feat: menu por ramo, busca de telas e barra no celular, atrás de chave por empresa [W+C] (#13490) · `DS` 🚀
- feat: o sistema inteiro instala como app, com janela própria e ícone [W+C] (#13714) · `DS` 🚀
- feat: sino no layout lê as notificações do Laravel da pessoa [W+C] (#13717) · `DS` 🚀

### design-diff — 23
- fix: o comparador passa a LER o valor do KPI — a sonda media, ninguem consumia [C] (#6098) 🚀
- feat: D9 — o comparador passa a medir TEXTO, por classe de formato [C] (#6337) 🚀
- fix: a célula de tabela — o que D2/D4/D6/D8 declaravam e a mecanização nunca mediu [C] (#6343) 🚀
- fix: o `blocos` contava nós de texto e emitia veredito que não podia emitir [C] (#6348) 🚀
- feat: D0 — prova que os dois lados são a MESMA tela antes de comparar [C] (#6480) 🚀
- fix: o --check crashava no caminho VERDE — resolve nunca foi importado, + o bite-test que faltava [C] (#7484) 🚀
- feat: --canario <snap.json> — separa "tudo verde" de "não estou medindo" [C] (#7490) 🚀
- fix: célula só-ícone mede a cor do controle [CC] (#9421) 🚀
- feat: a régua mede a gaveta — passo abrir, papel drawer e tokens no portal [F+C] (#9597) · `DS` 🚀
- fix: D4 passa a comparar o peso do título [CC] (#10370) 🚀
- fix: sonda acusa tema aplicado pela metade [F+C] (#11571) 🚀
- fix: parear colunas da tabela pelo cabeçalho [F+C] (#11573) 🚀
- fix: ler tokens de cor no escopo da página [F+C] (#11584) 🚀
- fix: sonda mede a margem da página [F+C] (#11585) 🚀
- feat: sonda grava o snapshot em disco e devolve recibo [F+C] (#11623) 🚀
- fix: medir e comparar o tamanho da célula sem arredondar [M+C] (#11628) 🚀
- fix: comparar o peso do texto da célula da tabela [M+C] (#11627) 🚀
- fix: cabeçalho da coluna lê só o texto que aparece na tela [M+C] (#11641) 🚀
- feat: snapshot sai em partes pelo resultado da ferramenta [M+C] (#11640) 🚀
- feat: sonda mede a tipografia do cabeçalho da tabela [M+C] (#11636) 🚀
- fix: sonda lê só a tabela da linha e marca snapshot em transição [M+C] (#11707) 🚀
- fix: NÃO MEDI para janela/zoom, temas diferentes e tela montando [M+C] (#11737) 🚀
- fix: linha de filtro por sobreposição e caixa de seleção igual nos dois lados [W+C] (#12887) 🚀

### fsm — 21 (+2 manutenção)
- fix: garante reset do FsmAuthorizationFlag no lifecycle (Octane + fila) [CC] (#4660) 🚀
- feat: retomar_producao (Em espera → Em produção) + ADR 0434 [W+C] (#9484) 🚀
- feat: catálogo dos 7 modelos de fluxo por porte × atividade [W+C] (#9489) 🚀
- feat: modelo da empresa e "aplicar modelo" no motor FSM [W+C] (#9492) 🚀
- feat: catálogo dos 18 processos do protótipo aprovado + cobertura do ERP por transição [W+C] (#9496) 🚀
- feat: casos de uso, fontes, portes e regra de custo da compra no catálogo [W+C] (#9501) · `DS` 🚀
- feat: cobertura do ERP em venda, NF-e, NFS-e e cobrança [W+C] (#9505) 🚀
- feat: pagamento sai das etapas — entregar a partir de Faturada + SituacaoPagamentoVenda [W+C] (#9486) 🚀
- feat: cobertura do ERP nos outros 9 processos [W+C] (#9507) 🚀
- fix: regra de baixa de material dos modelos sem OS diz por que não executa (UC-FLX-14 · UC-FLXT-20/21) (#9649) 🚀
- fix: cobertura do Retorno de autorização reconhece a retenção no Financeiro (UC-FLX-30) (#9674) 🚀
- feat: botão "Marcar perdido" na venda de modelo, com motivo obrigatório [W+C] (#9695) 🚀
- fix: catálogo registra a rota da NF-e de devolução (R-NFE-039) [C] (#9932) 🚀
- fix: catálogo reconhece o kanban do funil como chamador de moverStage [C] (#9937) 🚀
- fix: catálogo de processos reconhece que a devolução abate o título (#10261) 🚀
- fix: recusa entre empresas sai como Unauthorized e side effects aceitam a OS (#10625) 🚀
- fix: tira da ação emitir_nfe o evento que não existe [C] (#10700) 🚀
- fix: cancelar a venda cancela a NF-e autorizada [C] (#10697) 🚀
- fix: catálogo reconhece o cancelamento honesto da NFS-e (main vermelho na lane Sells) (#11070) 🚀
- fix: OS e venda com o mesmo id não mexem na reserva uma da outra [W+C] (#13118) 🚀
- fix: marketplaces.access marca como enviado e confirma entrega da venda de marketplace [W+C] (#13061) 🚀

### reguas — 21 (+4 manutenção)
- fix: args.base tolera string OU objeto + corrige nota errada [CC] (#4080) 🚀
- fix: grade lia 20% da evidência e saía com cara de completa (#4398) 🚀
- fix: script tolera dimensoes como string — parcial não mede a dimensão errada em silêncio [CC] (#4477) 🚀
- fix: estratifica cap das fases adversariais + loga descarte — Verificar não zera mais eixos [CC] (#4542) 🚀
- feat: máquina de evolução em looping — ledger + modo delta + composição determinística [CC] (#4548) 🚀
- fix: guarda anti-null nos .then das 3 fases adversariais [CC] (#4547) 🚀
- feat: estratégia de modelo Opus-4.8 + fiação do looping no Zelador + indexa os 19 invisíveis [CC] (#4550) 🚀
- fix: persistir não clobbera indexado + topic <=250 — follow-ups #4550/#4551 [CC] (#4552) 🚀
- fix: braço discriminativo na Fase Integração (81/81 carimbo) + emenda §5 [CC] (#4558) 🚀
- feat: braço cross-model no refutador da grade — oráculo cross-vendor vs same-model bias [CC] (#4560) 🚀
- feat: dimensão catalogo-modulo-opiniao-codigo na grade do sistema [CC] (#4615) 🚀
- fix: 9 das 12 notas eram BUG de string, não método — achados do passe adversarial [F+C] (#4796) 🚀
- fix: reconcilia o ledger — 3 vereditos impossíveis removidos, 3 resíduos declarados [W+C] (#4820) 🚀
- fix: guard de âncora — o delta gravava retrato vazio DEPOIS de gastar 39 agentes [C] (#5480) 🚀
- fix: o ledger-check imprimia 3 violações e saía 0 — agora morde drift NOVO [C] (#5484) 🚀
- fix: dossiê da grade lê o inventário derivado — 80% das máquinas eram invisíveis [C] (#5607) 🚀
- feat: a nota ganha RUBRICA — a escala tinha degraus, mas nunca escritos [C] (#5634) 🚀
- feat: OUTCOME entra como coluna própria — a régua "funciona?" ao lado da "existe?" [C] (#5645) 🚀
- fix: uniformiza agentType general-purpose nas 14 chamadas de agent() (#5839) 🚀
- fix: a máquina de medir se declarava completa sem ter medido (#6151) 🚀
- fix: preservar a última medição efetiva (#6152) 🚀

### cms — 20 (+6 manutenção)
- fix: o whitelist de `type` recusava blog e depoimento — alinha ao domínio real [C] (#5992) 🚀
- feat: lista do conteúdo do site em Inertia — thread Cms/01 fase 1 [C] (#7865) 🚀
- feat: exclusão de página de sistema recusada no servidor — Cms/01 fase 3 [C] (#7879) 🚀
- feat: detalhes do site em Inertia + validação que aceita o formulário — Cms/01 fase 4a [C] (#7892) 🚀
- fix: post e banner saem do whitelist de type — Delete alinha ao domínio [W+C] (#7869) 🚀
- feat: aba "Detalhes do site" no painel do Cms [C] (#7941) 🚀
- fix: página de contato em português e sem telefone/e-mail de exemplo (#10910) 🚀
- fix: importador do WordPress não duplica título acentuado [W+C] (#12995) 🚀
- fix: falha de e-mail no formulário de contato não vira mais erro 500 [W+C] (#12990) 🚀
- fix: endereços de site-details sem tela dão 404, não erro 500 [W+C] (#12993) 🚀
- fix: cms:health reprova de verdade e avisa no brief [W+C] (#12991) 🚀
- fix: alinhar início, preços e contato à oferta do oimpresso (#13246) 🚀
- fix: limite próprio no formulário de contato, resposta sem AJAX e extensão do logo pelo conteúdo [W+C] (#13306) 🚀
- fix: página não publicada, post e depoimento não abrem mais em /c/page [W+C] (#13126) 🚀
- fix: texto despublicado do início e do contato não aparece mais no site [W+C] (#13318) 🚀
- refactor: formulário de contato passa pelo CmsLeadService [W+C] (#13322) 🚀
- feat: rastreio do site público só com aceite de cookies [W+C] (#13326) 🚀
- fix: páginas /old filtram o conteúdo antes de mostrar [W+C] (#13413) 🚀
- fix: auditoria registra quem mudou páginas e configurações do site [W+C] (#13411) 🚀
- fix: contato sem JavaScript mostra o resultado do envio [W+C] (#13471) 🚀

### sidebar — 20 (+2 manutenção)
- fix: Ponto em 1º no grupo RH — ordem explícita por grupo, como no protótipo [CL] (#8140) · `DS` 🚀
- feat: Produção em PRODUÇÃO, Fisio em COMERCIAL, Arquivos em SISTEMA (#9598) · `DS` 🚀
- feat: Configurações e usuários no SISTEMA; rodapé arrumado [W+C] (#10310) · `DS` 🚀
- fix: rodapé com um traço só, como o protótipo [W+C] (#10313) · `DS` 🚀
- feat: rótulos e ordem como o protótipo [W+C] (#10317) · `DS` 🚀
- feat: Super Admin e Suporte no grupo Plataforma [W+C] (#10320) · `DS` 🚀
- feat: item com sub-itens abre dentro do sidebar, como o Financeiro [W+C] (#10525) · `DS` 🚀
- fix: só o sub-item de caminho mais longo leva aria-current [W+C] (#10582) · `DS` 🚀
- fix: item com filhos também desenha os ghosts quando ativo (#11026) · `DS` 🚀
- fix: rota de um atalho abre o item e marca o atalho ativo [C] (#11115) · `DS` 🚀
- feat: itens de superadmin dentro do Super Admin da PLATAFORMA (#11180) · `DS` 🚀
- fix: sub-item da tela aberta marcado e bloco de sub-itens (#11186) · `DS` 🚀
- feat: grupos SAÚDE e REDE logo após COMERCIAL (lote S1 · ADR 0462) (#11712) · `DS` 🚀
- fix: ícones dos módulos de SAÚDE e REDE [W+C] (#11781) · `DS` 🚀
- feat: SAÚDE com Pacientes no topo e Equipe clínica agrupada (lote N1) [W+C] (#11790) · `DS` 🚀
- fix: recuos, altura do cabeçalho e traço do ícone iguais ao protótipo [W+C] (#12905) · `DS` 🚀
- fix: atalhos G C e G F deixam de ser repetidos entre módulos [W+C] (#12906) · `DS` 🚀
- feat: Restaurante ganha grupo próprio no menu [W+C] (#12983) · `DS` 🚀
- feat: PLATAFORMA com 8 itens, Chamados e Visão geral única [W+C] (#12979) · `DS` 🚀
- fix: item WooCommerce do hub Vendas só com pacote e permissão do módulo [W+C] (#13136) · `DS` 🚀

### documentacao — 19 (+7 manutenção)
- feat: sumario navegavel derivado + link relativo resolve certo na rota (#5227) 🚀
- fix: link de doc em subpasta resolvia contra memory/, não contra a pasta dele (#5237) 🚀
- style: paleta e tipografia vêm dos tokens do DS, travadas por teste (#5238) 🚀
- feat: rail derivado, lente Operar/Construir e anterior/próximo (#5244) 🚀
- feat: tela do programa (Trilha D) — renderiza o plano, não é cópia [CC] (#5354) 🚀
- feat: charter e casos entram no acervo — e o `:` do slug para de dar 404 [C] (#6233) · `DS` 🚀
- feat: onda 1 — bundle CSS do protótipo inteiro no chão [C] (#7882) 🚀
- feat: onda 2a — rail, lentes e sumário da superfície Inertia [C] (#7883) 🚀
- feat: onda 2b — capa /documentacao em Inertia (Index) [C] (#7885) 🚀
- feat: Non-Goals/Anti-hooks do Programa + convenção task→onda [C] (#8018) 🚀
- feat: Programa (Trilha D) em React/Inertia — thread 02 programa-doc [C] (#8049) 🚀
- feat: casos de uso do catálogo de fluxos na documentação (#9622) · `DS` 🚀
- feat: casos de uso levam ao SPEC da US e aos .casos.md que os citam (#9635) · `DS` 🚀
- feat: página Casos de uso por tela dentro do sistema (#10143) · `DS` 🚀
- fix: folga no corpo de Casos de uso por tela [W+C] (#10391) · `DS` 🚀
- feat: documento do acervo em Inertia — Doc.tsx (US-DOC-001 onda 3) (#12671) 🚀
- feat: busca no acervo em Inertia — Busca.tsx (US-DOC-001 onda 4) (#12674) 🚀
- refactor: cutover — remove as views Blade (US-DOC-001 F5) (#12675) 🚀
- fix: /documentacao abre só para o nível Interno [W+C] (#13684) 🚀

### infra — 19 (+30 manutenção)
- feat: cowork-inbox write-path de código com review-gate (Onda D-core) (#2876) 🚀
- fix: self-update.sh sincroniza cópia do nightly fullsuite — mata drift de 13d que segurou o P07 coverage [CC] (#3587) 🚀
- fix: backup auth-state WhatsApp consistente pós-migração Baileys→wuzapi/whatsmeow [CC] (#3849) 🚀
- feat: get-secret.sh — leitura canônica de segredos via Vaultwarden service account (Opção B) [CC] (#4165) 🚀
- feat: liga a sentinela de US sem dono — cron 06:45 + flag no brief [CC] (#4862) 🚀
- fix: .gitattributes — remove aspas que tornavam `text=auto eol=lf` inerte [C] (#4945) 🚀
- fix: remove onOneServer do cron de US sem dono — buraco na série [C] (#5278) 🚀
- feat: FeatureFlagService ganha override por ambiente pra tela atras de flag ENTRAR no gate visual [C] (#6054) 🚀
- fix: mariadb-client na imagem que REALMENTE constrói a oimpresso/mcp [C] (#6081) 🚀
- fix: webhook sync-memory atualiza só memory/ — código só pelo deploy (#8547) 🚀
- feat: log de falhas no GlitchTip self-host no CT 100 (ADR 0429) (#8967) 🚀
- fix: www.oimpresso.com redireciona 301 para oimpresso.com [W+C] (#9481) 🚀
- fix: URL com barra no fim redireciona direto, sem passar por /public/ (#10888) 🚀
- fix: agendador volta a rodar todo minuto (worker soltava tarde a trava do cron) [W+C] (#12374) 🚀
- feat: agendador recupera rotina diária perdida e vigia acusa a que não começou [W+C] (#12375) 🚀
- fix: CT 100 sem core dump no checkout e com guarda de disco [W+C] (#12814) 🚀
- fix: rotina das vagas ct100-leve se recupera de checkout interrompido [W+C] (#13298) 🚀
- fix: vaga de testes com disco cheio volta a funcionar sozinha (#13390) 🚀
- feat: dados fictícios para teste na empresa 1, travados até a mudança para a 247 [W+C] (#13537) 🚀

### uniafibro — 19 (+10 manutenção)
- fix: servir .docx com o tipo do Word (#11638) 🚀
- feat: guia da perícia do INSS em /direitos (#11639) 🚀
- feat: página Leis da sua cidade e índice da perícia sem número dobrado (#11642) 🚀
- feat: central de documentos por órgão na página de modelos (#11643) 🚀
- feat: autorização de uso de imagem e tabela de documentos mais legível (#11647) 🚀
- feat: páginas de direitos com acabamento premium (#11649) 🚀
- fix: no celular toda tabela vira cartão (#11652) 🚀
- feat: lotes 1 e 2 premium — padrão calmo, fontes, fundo claro e ajustes no menu (#11660) 🚀
- feat: biblioteca de leis, páginas da rede e notícias/agenda (#11664) 🚀
- feat: roteiro de atendimento + 2 apostilas de laudo e revisão dos guias (#11672) 🚀
- feat: Apostila 3 — direitos da pessoa com fibromialgia em SC (#11678) 🚀
- feat: valor das aposentadorias, Passe Livre interestadual, prioridade, meia-entrada e JEF (#11680) 🚀
- feat: página completa da associação e página de oportunidades (#11682) 🚀
- fix: guia diagramado em /direitos/pericia-inss.pdf (#11708) 🚀
- feat: site como plataforma independente + diretorio nacional em /rede (#11709) 🚀
- feat: história da AREFI com cronologia e álbum de fotos [W+C] (#11890) 🚀
- fix: AREFI — fundação da Anfibro sem nomes parciais + último recado do Daniel (#11896) 🚀
- feat: legislação num arquivo só e leis novas só na VivaFibro (#12464) 🚀
- fix: cannabis em SC — fibromialgia não foi excluída, só não foi pedida (#12542) 🚀

### vestuario — 19 (+12 manutenção)
- fix: cria DataController com entry de sidebar (etiquetas) (#2673) · `DS` 🚀
- fix: devolução reintegra estoque (UC-EST-04, Tier 0) [CC] (#3691) 🚀
- feat: PageHeader canon + contrato de tela vestuario-etiquetas — modulos-faltantes thread 01 [CL] (#9283) · `DS` 🚀
- fix: subtítulo das Etiquetas sem o id interno US-VEST-020 [CL] (#9400) 🚀
- feat: sugestão de compra por tamanho pela curva de venda (US-VEST-031) (#9912) 🚀
- feat: remarcação por coleção — prévia, gravação e reversão (US-VEST-032 parcial) (#9968) 🚀
- feat: tela de remarcação por coleção, atrás do setting remarcacao.enabled (US-VEST-032) (#10008) 🚀
- fix: remarcação lê o valor com o parser canônico [C] (#10639) 🚀
- fix: etiqueta imprime o código que o caixa bipa e ZPL seguro [C] (#10640) 🚀
- fix: teto de etiquetas por pedido e permissão atrás de chave [C] (#10650) 🚀
- feat: etiqueta acha a peça por nome ou SKU, sem digitar id [C] (#10665) 🚀
- fix: remarcação com permissão própria, limite de etiquetas e menu [C] (#10647) 🚀
- fix: curva de compra soma só as lojas que o usuário vê [C] (#10655) 🚀
- fix: FK de empresa nas 5 tabelas e seeder sem empresa padrão [C] (#10654) 🚀
- fix: remarcacao sem corrida e reversao exata [W+C] (#10710) 🚀
- fix: etiquetas do lote com preco de hoje e sem corte [W+C] (#10711) 🚀
- fix: previa da remarcacao avisa preco de grupo [W+C] (#10713) 🚀
- fix: rotas do módulo exigem o pacote da empresa [C] (#10658) 🚀
- fix: defeitos de tela em Etiquetas e Remarcação [W+C] (#13249) 🚀

### cockpit — 18 (+4 manutenção)
- fix: o --accent-soft inline matava o par escuro em runtime [C] (#6306) 🚀
- feat: sidebar consome ghosts e atalho `G X` que o backend já declarava [C] (#6444) · `DS` 🚀
- fix: restaura o que o merge do #6444 apagou — landing "Visão geral" + tokens 295 [C] (#6449) 🚀
- fix: o contador de grupo volta pra familia mono do prototipo [C] (#7198) 🚀
- fix: o rodape da sidebar volta a altura do prototipo + bundle 16 [C] (#7203) · `DS` 🚀
- feat: a sidebar ganha o 3o modo — some inteira, com alca de reabrir [C] (#7209) · `DS` 🚀
- feat: sidebar anuncia menu no seletor de empresa e no rodape [C] (#7210) · `DS` 🚀
- feat: contrato de tela do shell da Sidebar + as 5 ancoras que faltavam [C] (#7212) · `DS` 🚀
- fix: o rodapé do seletor de empresa para de prometer navegação que não faz [C] (#7254) 🚀
- feat: cabeçalho do grupo da sidebar com a seta à direita — thread 08 do playbook [C] (#7946) · `DS` 🚀
- feat: item ativo da sidebar — aria-current + grupo abre sozinho (thread 09) [C] (#7947) · `DS` 🚀
- feat: sub-tela ativa promovida pra dentro do teto + "mostrar menos" — thread 10 do playbook [C] (#7950) 🚀
- feat: rail da sidebar — ícone do grupo, grupo ativo e dica fixa (thread 11) [C] (#7952) · `DS` 🚀
- feat: rodapé da sidebar — valor do modo, "Buscar tela ⌘K" e sem o ⌘/ morto — thread 12 do playbook [C] (#7954) · `DS` 🚀
- feat: presença clicável e persistida no menu da sidebar — thread 13 [C] (#7960) · `DS` 🚀
- fix: menu do rodapé volta a montar fora do Inertia — presença sem exigir contexto [C] (#7962) 🚀
- feat: ícone por sub-tela na sidebar — thread 14 do playbook [C] (#7964) · `DS` 🚀
- fix: rótulo do grupo da sidebar legível no tema claro — thread 08 [CL] (#8901) · `DS` 🚀

### devolucao — 18 (+3 manutenção)
- fix: ícone amarelo da Conferência mais vivo [W+C] (#11503) 🚀
- fix: ícone da Conferência mistura em oklab, sem virar oliva [W+C] (#11514) 🚀
- fix: onda 0 — base segura da devolução de venda e de compra [F+C] (#11776) 🚀
- feat: onda 1 passo 1 — tabelas, models e backfill das ocorrências [F+C] (#11789) 🚀
- feat: onda 1 passo 2 — serviço de ocorrências e addSellReturn como adaptador [F+C] (#11799) 🚀
- feat: onda 1 passo 2b — destino em outro local e em perdas [F+C] (#11873) 🚀
- feat: onda 1 passo 3 — telas das ocorrências de devolução de venda [F+C] (#11879) 🚀
- feat: onda 1 passo 4 — menu sem recarregar, telas antigas saem, cinco funções nas ocorrências [F+C] (#11899) 🚀
- fix: cancelar devolução com vale-troca somava o vale de novo no saldo do cliente [W+C] (#11967) 🚀
- feat: aba "Anteriores" mostra as devoluções antigas só para consulta [F+C] (#11974) 🚀
- feat: onda 2 — NF-e de devolução por ocorrência com fiscal completo [F+C] (#11991) 🚀
- feat: onda 3 — financeiro da devolução por ocorrência [F+C] (#12067) 🚀
- feat: onda 4 — refazer e abater por item [F+C] (#12132) 🚀
- feat: onda 4 · o que a comparação com o mercado pediu [F+C] (#12169) 🚀
- fix: explicação das opções do Financeiro embaixo do título na devolução de venda [W+C] (#12387) 🚀
- feat: onda 9 — painel "Não é devolução?" (desvios) na venda e na compra [F+C] (#12426) 🚀
- feat: onda 5 — aprovação, inspeção, garantia na margem e RMA [F+C] (#12171) 🚀
- fix: desconto da venda — rascunho em %, mesma conta na tela e no servidor, motivo na gaveta [M+C] (#13327) 🚀

### memory — 18 (+85 manutenção)
- feat: espinha STATUS + índice temático T1–T9 + ADRs 0236/0237 (ex-0200/0201) (#1990) 🚀
- fix: resolve conflito de merge em Admin/UI-CATALOG.md (#2388) 🚀
- fix: quota frontmatter date/version em SPECs pro schema gate (#3095) 🚀
- fix: zera violações do SPEC schema gate no Dashboard (#3097) 🚀
- fix: conserta 23 links de ADR quebrados na canon [CC] (#3804) 🚀
- fix: +9 links quebrados por basename único [CC] (#3806) 🚀
- fix: _TEMPLATE_SPEC.md nasce válido (owners + version quoted) (#4157) 🚀
- fix: frontmatter schema-válido no cliente-rotalivre (#4756) 🚀
- fix: normaliza frontmatter de session/handoff pro schema canônico [W+C] (#4802) 🚀
- feat: hook PreToolUse valida schema ANTES de gravar — o backstop que faltava [W+C] (#4806) 🚀
- feat: SCOPE.md e LICOES-OPERACAO.md saem de Modules/ — fase 3 (ADR 0375) [C] (#5568) 🚀
- fix: o piso do harness era (48; 49,1]KB, não 64KB — corrige o número em 2 registros [C] (#5766) 🚀
- fix: fecha 18 dos 19 links mortos da canon front-facing + trava o ganho no baseline (#5828) 🚀
- fix: re-deriva as citacoes do Ponto por grep -n — o GT-G5 reprovou o #6917 (12,50%) [C] (#6920) 🚀
- fix: comentário YAML sai da linha do valor — o leitor real colava no path (#7367) 🚀
- fix: paga os 112 órfãos mudos que a 2ª raiz revelou (#7377) 🚀
- fix: completar estrutura do session log (#7728) 🚀
- perf: bullets longos de Ambiente saem do boot (P2) [C] (#12181) 🚀

### restaurante — 18 (+7 manutenção)
- feat: Mesas em React atrás da flag OFF — thread 01 [CL] (#9272) 🚀
- feat: Modificadores em React atrás da flag OFF — thread 02 [CL] (#9281) 🚀
- feat: Cozinha em React atrás da flag OFF — thread 04 F3 [CL] (#9307) 🚀
- fix: item servido escopado ao negócio da sessão — Tier 0 [CL] (#9325) 🚀
- feat: Reservas em React atrás da flag OFF — thread 03 F3 [CL] (#9296) 🚀
- fix: componente de Mesas sem nome duplicado do Relatório por mesa [CL] (#9330) 🚀
- feat: Pedidos em React atrás da flag OFF — thread 05 F3 [CL] (#9313) 🚀
- fix: tradução PT-BR do restaurante (o arquivo pt estava em espanhol) (#10271) 🚀
- fix: Modificadores com as larguras de coluna do protótipo (#10276) 🚀
- fix: KPIs de Cozinha, Mesas e Reservas no tamanho do protótipo (19px) (#10280) 🚀
- feat: esqueleto do Modules/Restaurante liberado pelo pacote restaurante_module [W+C] (#12701) 🚀
- feat: as 5 telas e os controllers mudam para o Modules/Restaurante, atrás do pacote [W+C] (#12703) 🚀
- feat: cozinha e pedidos ficam só em React — Blades, flags e refresh saem [W+C] (#12705) 🚀
- feat: cadastrar, editar e excluir mesa na gaveta da tela React [W+C] (#12706) 🚀
- feat: criar, ver, mudar situação e excluir reserva nas gavetas, com os ids conferidos [W+C] (#12708) 🚀
- feat: cadastrar, editar e excluir modificadores na gaveta, e o editar que dava 500 [W+C] (#12707) 🚀
- fix: links dos charters e 6 erros de tipo [W+C] (#12721) 🚀
- fix: reserva com fim antes do início volta 422, não 200 [W+C] (#12851) 🚀

### tests — 18 (+2 manutenção)
- fix: green full-suite Pest discovery — guard invokePrivate + remove redundant uses() (#2263) 🚀
- fix: eliminate const-collision warnings (+ divergent-value bug) in full-suite Pest discovery (#2266) 🚀
- fix: guard FIN_* const collision dos novos Unificado*Test (#2269) 🚀
- fix: Ponto CLT roda de fato (#[Test] + registra Tests/Unit) + endurece guard @test (#2768) 🚀
- fix: Pest 4 — remover uses(TestCase) redeclarado nos 7 testes de Support (destrava suite no CT 100) (#3554) 🚀
- fix: APP_ENV=testing via tests/bootstrap.php — mata CSRF 419 em POST feature no CT100 (#3555) 🚀
- fix: InertiaDeferredFrontendGuardTest não parseava (*/ no docblock) + ligar o gate morto ao CI (#4057) 🚀
- fix: mensagem passada como needle em toContain — 38 asserts que nunca podiam passar (#4918) 🚀
- feat: junit-summary conta assertions — o único campo que prova execução [C] (#5003) 🚀
- fix: RetencaoLoopE2ETest skipava os 3 UCs dentro da lane required (#5212) 🚀
- feat: snap-diff — o repo não sabia LER o que muda numa baseline de pixel [C] (#5815) 🚀
- fix: self-healing restaura o tenant canônico biz=98, não só o biz=1 [C] (#6172) 🚀
- fix: os 4 vermelhos da suíte JS — guard lendo a fonte errada + matcher inexistente [C] (#6209) 🚀
- fix: uma redeclaracao de TestCase no Ads derrubava a suite INTEIRA no carregamento [C] (#6299) 🚀
- fix: o spec que defende o UC-PRO-07 não rodava em lane nenhuma [C] (#6327) 🚀
- fix: 18 asserts negados não asseriam nada — 9 deles de vazamento Tier 0 [C] (#7693) 🚀
- fix: zera cache estático de colunas do Eloquent — flaky do FetchTemplatesTest [CL] (#8355) 🚀
- fix: username único no SuporteLogContratoTest [CL] (#8883) 🚀

### ui — 18 (+3 manutenção)
- feat: F4 — congela PageHeader antigo (ratchet) + política incremental (#2330) · `DS` 🚀
- fix: corrige casing import @/Lib/utils em resizable.tsx (TS1149) (#2334) · `DS` 🚀
- feat: BR inputs canonicos — NumericInputPtBR promovido + DocumentInput + PhoneInput (#2540) · `DS` 🚀
- fix: dark mode real — ativa por [data-theme=dark], não só .dark (ADR 0281) (#2826) · `DS` 🚀
- refactor: PageHeaderTabs aba ativa binda tokens dark-aware [CC] (#4297) · `DS` 🚀
- fix: o h1 do PageHeader era o último ponto preso ao shadcn — título frio em tela warm [C] (#6105) · `DS` 🚀
- fix: PageHeader quebra em telefone — cabeçalho do Ponto mobile a 375px [CC] (#8448) · `DS` 🚀
- fix: campo numérico seleciona tudo ao entrar — digitar troca o valor em vez de somar [F+C] (#9216) · `DS` 🚀
- fix: diálogos e drawer da lista de produtos e da Produção montam dentro do .cockpit [F+C] (#9590) · `DS` 🚀
- fix: barra de selecionados mostra o número também com texto da tela [F+C] (#10763) · `DS` 🚀
- fix: caixinha de seleção da DataTable centrada na célula [F+C] (#11453) · `DS` 🚀
- fix: chip "Filtrando por" segue o FilterChip do DS, com rótulo e valor [F+C] (#11458) · `DS` 🚀
- fix: borda da caixinha desmarcada visível nos dois temas [W+C] (#11517) · `DS` 🚀
- fix: afastamento do painel em Cadastros, Importação e CRM [F+C] (#11558) · `DS` 🚀
- fix: borda do cabeçalho da grade usa --border do DS [F+C] (#11562) · `DS` 🚀
- fix: aba sem seleção do topo usa --text-dim, como o protótipo [C] (#11886) · `DS` 🚀
- fix: zera os 3 erros de tipo do PageHeaderTabs [C] (#11901) · `DS` 🚀
- fix: botão de confirmar exclusão volta a ser vermelho em 23 telas [W+C] (#13577) · `DS` 🚀

### marketplaces — 17 (+4 manutenção)
- feat: esqueleto do módulo + schema do primeiro pedido (US-MKT-001) (#9832) 🚀
- feat: pedido pago do Mercado Livre vira venda com baixa de estoque (US-MKT-007 parcial) (#9899) 🚀
- feat: recebe as notificações do Mercado Livre e grava o pedido (US-MKT-006) (#9869) 🚀
- feat: renovação do token do Mercado Livre (US-MKT-003) (#9864) 🚀
- feat: processo FSM da venda de marketplace (US-MKT-007, ADR 0143) (#9905) 🚀
- feat: catálogo e conexão da conta do Mercado Livre por OAuth (US-MKT-002/003) (#9850) 🚀
- feat: tela Pedidos dos marketplaces (US-MKT-008 parcial) (#9916) 🚀
- feat: CFOP do pedido e avaliação da NF-e atrás de flag (US-MKT-009 parcial) (#9908) 🚀
- feat: destinatário da NF-e a partir do faturamento do Mercado Livre (US-MKT-009) (#9920) 🚀
- feat: emite a NF-e do pedido pela interface da frente Fiscal (US-MKT-009) (#9922) 🚀
- feat: conectar a loja Nuvemshop, atrás de flag (US-MKT-026 parcial) (#9982) 🚀
- feat: receptor assinado da Nuvemshop e webhooks LGPD (US-MKT-027 parcial) (#9998) 🚀
- feat: conectar Nuvemshop e voltar para Pedidos após o OAuth [W+C] (#13011) 🚀
- fix: pedido não baixa variação nem SKU adivinhados, data no fuso da empresa [W+C] (#13005) 🚀
- fix: frete do ML fica no pedido e cupom vira motivo da recusa [W+C] (#13033) 🚀
- fix: NF-e do pedido única por venda [W+C] (#13076) 🚀
- fix: kit do Mercado Livre baixa os componentes e o cancelado volta ao estoque [W+C] (#13567) 🚀

### fluxos — 15 (+5 manutenção)
- feat: tela Sistema › Fluxos e regras — acesso, menu e aba Modelos [W+C] (#9495) 🚀
- feat: aba Fluxos da empresa e "Usar modelo" [W+C] (#9497) 🚀
- feat: assistente de configuração com IA e queda para a regra de encaixe [W+C] (#9500) 🚀
- feat: aba Processos — estados, transições e roteiro do catálogo [W+C] (#9503) 🚀
- feat: aba Casos de uso — UC-FLX com fontes e estado no oimpresso [W+C] (#9509) · `DS` 🚀
- feat: regras configuráveis por empresa — ligar/desligar e a Compra (backend) [W+C] (#9514) 🚀
- feat: aba Fluxos da empresa liga/desliga regra e a Compra é configurável [W+C] (#9515) 🚀
- feat: aba Processos mostra a cobertura do ERP por processo e por transição [W+C] (#9516) 🚀
- feat: casos de uso do custo orçado × empregado (UC-FLX-33..38) (#9607) · `DS` 🚀
- feat: interruptor "Reservar material na venda" na aba Fluxos da empresa (US-PCP-031 · UC-FLXT-22) (#9697) 🚀
- feat: campo Sinal mínimo % na aba Fluxos da empresa (US-PCP-025) (#9701) 🚀
- feat: interruptor "Aguardar o material para produzir" na aba da empresa [W+C] (#10506) 🚀
- feat: casos de uso prontos de cada ramo na aba Casos de uso, e loja de roupa como atividade (#13387) · `DS` 🚀
- feat: 20 casos da gráfica no catálogo e medida só leitura do limite de IA (#13393) · `DS` 🚀
- feat: 617 casos dos ramos na aba Casos de uso, com clínica, associação e advocacia [W+C] (#13459) · `DS` 🚀

### spreadsheet — 15 (+4 manutenção)
- feat: lista de planilhas em React atrás de flag OFF [CL] (#9161) 🚀
- fix: editor só abre e grava planilha que o usuário pode ver (#10016) 🚀
- fix: só o dono compartilha, e só com gente do negócio (#10083) 🚀
- feat: nova pasta, mover, compartilhar e excluir na lista React (#10084) 🚀
- feat: editor de planilha em React (criar e abrir) (#10033) 🚀
- refactor: F5 da lista e do editor, só a tela React [CC] (#12687) 🚀
- fix: pastas exigem permissão e pacote e só aceitam pasta do negócio [W+C] (#13362) 🚀
- fix: abrir, gravar e excluir planilha exigem o módulo no pacote [W+C] (#13616) 🚀
- fix: requests com limite de 1 MB e exists escopado ao negócio [W+C] (#13624) 🚀
- fix: global scope de business_id na planilha e no compartilhamento [W+C] (#13634) 🚀
- fix: compartilhado com qualquer papel do usuário aparece e abre [W+C] (#13649) 🚀
- feat: histórico registra quem mudou e quando, sem o conteúdo [W+C] (#13664) 🚀
- feat: renomear pasta e mover planilha para "Sem pasta" pela lista [W+C] (#13672) 🚀
- fix: lupa não cobre a busca e as telas ganham margem [W+C] (#13675) 🚀
- feat: quem abriu a versão antiga não grava por cima de quem gravou antes [W+C] (#13687) 🚀

### ancora — 14 (+3 manutenção)
- fix: o printer afirmava `✓` sem ter LIDO a âncora — e o selftest vermelho não tinha onde ser contado [C] (#5861) 🚀
- fix: a âncora de bundle nunca era medida — o printer resolvia contra o repo [C] (#6227) 🚀
- fix: 24 âncoras saíam "NÃO MEDIDO" porque ninguém classificava o valor antes de medir [C] (#6230) 🚀
- fix: a máquina tinha o dado do frescor e carimbava ✓ mesmo assim [C] (#6318) 🚀
- fix: `n/a` deixa de eclipsar o bundle na precedência do `--list` [C] (#7093) 🚀
- fix: o --list PROVA que a fonte abre — caminho/existe, 3 estados [C] (#7111) 🚀
- fix: o `-page.jsx` do bundle resolve sem `--staging` — ele está no git [C] (#7120) 🚀
- fix: a 2ª âncora que resolve vira "também declarado" — o printer diz qual vale [C] (#7129) 🚀
- fix: o selo de frescor passa a contar o eixo COBERTURA — o `✓` não cobria o vivo [C] (#7127) 🚀
- fix: query ambígua para de sortear charter — recusa na CLI (exit 2), API intacta [C] (#7131) 🚀
- fix: mata o fallback tautológico `component` — medido em 0 uso [C] (#7152) 🚀
- fix: match FRACO passa a se declarar fraco — fecha o resíduo da thread 02 [C] (#7154) 🚀
- fix: caminho com espaço que não abre passa a dizer NÃO ABRE, não "nada a ler" [C] (#8025) 🚀
- feat: resolve charter de SHELL (Components/cockpit, Layouts) pela query [CL] (#9409) 🚀

### diagnostico-fibro — 14 (+1 manutenção)
- feat: gate advisory de mudanças no núcleo regulado (B1) (#11586) 🚀
- feat: módulo com 3 modos por empresa e recusa automática (B2) (#11588) 🚀
- feat: núcleo regulado ACR 2016 + suíte de casos de referência (B3) (#11593) · `DS` 🚀
- feat: confirmação item a item pelo médico + registro auditável (B4) (#11594) 🚀
- feat: só médico com CRM ativo na empresa usa o módulo (US-DFIB-005) (#11601) 🚀
- feat: fronteira do núcleo testada + cálculo ACR 2016 sai do Fisio (US-DFIB-008/014) (#11602) 🚀
- feat: diferenciais gravados com o rótulo do dia e limites (US-DFIB-011) (#11604) 🚀
- feat: conta inteira e limites do critério na confirmação (US-DFIB-009) (#11606) 🚀
- feat: esqueleto do QMS com teste byte a byte (US-DFIB-001) (#11611) 🚀
- feat: ficha técnica em PDF para o comitê de IA (US-DFIB-016) (#11613) 🚀
- feat: assinatura do médico antes de qualquer saída (US-DFIB-012) (#11615) 🚀
- fix: UC-DFC-22 isenta a rota da ficha técnica (main vermelho) (#11618) 🚀
- feat: aviso ao paciente de apoio de software (US-DFIB-015) (#11619) 🚀
- feat: pré-preenche o laudo biopsicossocial com a avaliação assinada (US-DFIB-017) (#11622) 🚀

### oficina-auto — 14
- feat: check-in de entrada na OS (combustível + avarias) (#2136) 🚀
- feat: vistoria DVI → orçamento na OS (botão +orçamento) (#2138) 🚀
- feat: gate de aprovação do cliente na OS (WhatsApp) (#2141) 🚀
- feat: painel fiscal NF-e/NFS-e na OS (split por natureza) (#2144) 🚀
- feat: Kanban de OS de mecânica (port Cowork do carro) + FSM oficina_mecanica_os (#2142) 🚀
- feat: W28 importer Firebird fino + reconcilia domínio caçamba→caminhão (ADR 0194) (#2150) 🚀
- perf: D-14 partial reload — only: + closure kpis [CC] (#3900) 🚀
- feat: liga o stepper FSM no Show — o componente existia e estava órfão [C] (#7072) 🚀
- feat: placa via MercosulPlate nas 4 telas de Veículos [C] (#7858) 🚀
- feat: casos da oficina pequena, média e grande, em funções desligadas por empresa [W+C] (#13380) · `DS` 🚀
- feat: tela da plataforma para ligar as funções por empresa [W+C] (#13400) 🚀
- fix: peça volta ao cancelar a OS e a encomenda fica separada [W+C] (#13562) 🚀
- fix: OS cancelada não prende peça, e a separação completa com outro local [W+C] (#13591) 🚀
- fix: OS concluída com cobrança não se cancela pela metade [W+C] (#13631) 🚀

### recurring-billing — 14 (+7 manutenção)
- feat: ativa botão Nova assinatura (drawer de criação) (#2369) · `DS` 🚀
- feat: wira PUT editar cobrança da assinatura (Onda 23) (#2376) 🚀
- feat: botão Editar no drawer → PUT cobrança (Onda 24) (#2377) · `DS` 🚀
- feat: rb:generate-invoices command + scheduler daily (US-RB-003) (#2384) 🚀
- feat: preset "Personalizado" (intervalo custom) na Cobrança Recorrente [CL] (#3414) 🚀
- fix: tela passa a usar Input e Chart do DS — nota 52→68 [C] (#6464) 🚀
- refactor: tokeniza a superfície — a tela passa a seguir o tema [CC] (#6993) · `DS` 🚀
- feat: bloco Cartão recorrente no drawer da assinatura [W] (#11355) · `DS` 🚀
- feat: filtro da carteira em linha, igual ao Financeiro [W+C] (#12194) 🚀
- feat: lança as assinaturas dos mensalistas do Delphi, simulação por padrão [W+C] (#12884) 🚀
- feat: licenças do Office Impresso contratadas na assinatura [W+C] (#12899) 🚀
- feat: --pausar por lote no lançamento do Delphi [W+C] (#12913) 🚀
- fix: receita, perda e clientes da carteira numa conta só [W+C] (#13478) 🚀
- fix: desfazer a troca do dia mantém a primeira cobrança; Contraparte mostra a pessoa [W+C] (#13529) 🚀

### suporte — 14 (+1 manutenção)
- feat: resolução de tenants acessíveis do Modo Suporte (PR-A) (#3263) 🚀
- feat: auditoria append-only de acesso do Modo Suporte (PR-B) (#3264) 🚀
- feat: visão read-only cross-tenant (PR-C1, fase B) (#3266) 🚀
- fix: remove render órfão (controller+rotas) — fecha OrphanRenderGate (#3267) 🚀
- feat: SupportClientViewService read-only (business_id explícito) (#3279) 🚀
- feat: tela Empresas (lista read-only) — F3 (#3289) 🚀
- fix: rounded-lg + Inline na tela Empresas (limpa ratchets ESLint/Layout) (#3291) 🚀
- feat: "Acessar como" (login-as guardado) — Modo Suporte fase A (ADR 0306) (#3329) 🚀
- feat: comando suporte:conceder — concede/revoga capability (RF4 interino) (#3338) 🚀
- feat: operadora (biz=1) é o time de suporte — capability por membership (ADR 0309) (#3340) 🚀
- feat: item de sidebar "Suporte" no grupo SISTEMA (gated) [CC] (#3945) · `DS` 🚀
- fix: AdminSidebarMenu no stack da rota /suporte (sidebar vazio) [CC] (#3950) · `DS` 🚀
- feat: tela Log de acessos do Modo Suporte — thread 02 [CL] (#8847) 🚀
- feat: Modo Suporte e ficha do Office Impresso deixam de alcançar a empresa 247 (#12868) 🚀

### test — 14 (+9 manutenção)
- fix: PagarmeDriverTest makeCred — Crypt::encryptString pra config_json (RC-9) (#2713) 🚀
- fix: concede permissões no beforeEach ClienteDrawerAutosaveTest RC-17 (#2718) 🚀
- fix: guarda sqlite no afterEach de 4 telas Governance (anti-corrupção floor SDD) (#2746) 🚀
- fix: guarda sqlite-only em 20 corruptores Whatsapp (floor SDD · −20) (#2753) 🚀
- fix: guarda sqlite-only em 28 corruptores Jana/Mcp + Copiloto (floor SDD · −28) (#2756) 🚀
- fix: guarda os 9 corruptores genuínos restantes (floor SDD → 0) (#2759) 🚀
- fix: ImpostosContractTest usa WithSeededTenant — desfaz vermelho advisory fleet-wide [CC] (#3859) 🚀
- fix: fixture do PlanoSemFatura mentia — vermelho por schema, não por comportamento (#4962) 🚀
- fix: fecha o caso da paleta — main está com PHP inválido (#5245) 🚀
- fix: a bateria de fluxo passava com o gate DESLIGADO — controle negativo por variação [C] (#5291) 🚀
- fix: tira o contrato do glob da quarentena — ele estava mudo por herança [C] (#5681) 🚀
- fix: cobertura de producao no UC-FLXT-18 acompanha a OS por item (#9604) 🚀
- fix: fixture do RepairFsmAction cria sale_processes.dominio/modelo (#9601) 🚀
- fix: dois testes de hoje deixavam o main vermelho (UC-PCV-07 e UC-FLX-24) [W+C] (#9758) 🚀

### comvis — 13 (+7 manutenção)
- feat: tela da agenda de instalação em semana × equipe (US-COMVIS-007) [W+C] (#9721) 🚀
- feat: aviso ao cliente por WhatsApp ao agendar a instalação, com opt-in LGPD [W+C] (#9723) 🚀
- feat: salvar e reabrir orçamento na calculadora de m² [W+C] (#9722) 🚀
- feat: anexo e custo/margem no orçamento da calculadora (UC-FLX-01/03) [W+C] (#9757) 🚀
- feat: mínimo por peça e acabamentos no cálculo do orçamento (US-COMVIS-001) (#9852) 🚀
- feat: OS da gráfica nasce com o roteiro padrão e entra no quadro do PCP (US-COMVIS-003) (#9885) 🚀
- feat: link para o cliente aceitar o orçamento da gráfica (US-COMVIS-023) (#9860) 🚀
- fix: rotas do módulo exigem o pacote da empresa [C] (#10671) 🚀
- fix: aceite guarda o que foi aceito e editar fecha o link [C] (#10706) 🚀
- fix: cliente e vendedor do orçamento conferem a empresa [C] (#10717) 🚀
- fix: empresa 0, demo em produção, health agendado e Requests mortos [C] (#10737) 🚀
- feat: exportar do WR2 o catálogo de comunicação visual (só leitura) (#12304) 🚀
- feat: ficha da OS mostra a etapa que a Jana preencheu (#12518) 🚀

### woocommerce — 13 (+6 manutenção)
- fix: sync agendado 2x — boot() chamava o registrador duas vezes [C] (#7075) 🚀
- feat: painel em React atrás da flag OFF — thread 01 [CL] (#9284) 🚀
- feat: Configuração e Log em React atrás da flag OFF — thread 02 F3 [CL] (#9352) 🚀
- feat: estoque do ERP volta para a loja sozinho — produto simples (US-WOO-007 parcial) (#9855) 🚀
- feat: sincronizar e reiniciar pelo painel React (F3-2) (#10036) 🚀
- fix: webhook recusa segredo vazio, usa hash_equals e exige o pacote [W+C] (#13038) 🚀
- fix: pedido excluído na loja devolve ao estoque todas as linhas [W+C] (#13065) 🚀
- fix: pedido importado de novo não duplica a venda nem a baixa [W+C] (#13096) 🚀
- fix: loja fora do ar não grava log de sync nem avança o corte dos pedidos [W+C] (#13119) 🚀
- fix: cliente da API verifica SSL e repete 429/5xx; webhook sem id não toca venda comum [W+C] (#13589) 🚀
- fix: sync sem sobreposição, consulta só no scheduler e health agendado [W+C] (#13590) 🚀
- fix: pedido que falha no webhook entra no próximo sync em vez de se perder [W+C] (#13622) 🚀
- feat: comando para desligar a sincronização automática de uma empresa [W+C] (#13623) 🚀

### casos — 12 (+19 manutenção)
- feat: ancora 4 UCs de Impostos em testes vivos + fix colisao de id no meta-test (#3252) · `DS` 🚀
- fix: UC-ids fictícios UC-ZZx nos meta-tests (anti cobertura-fantasma latente) [US-GOV-031] (#3253) · `DS` 🚀
- fix: regex de UC em fonte unica — G-5/G-7/coletor cegos a hifen + heading-only extractor (#3254) · `DS` 🚀
- feat: derivador read-only uc-derive adotando a fonte única de regex (#3256) · `DS` 🚀
- feat: métrica advisory de cobertura execução-backed (G-2 mordida-por-execução fase 1) (#3257) · `DS` 🚀
- fix: zera 5 UC órfãos da Forja — 2 por citação provada, 3 por não serem contrato [CC] (#4879) · `DS` 🚀
- fix: fecha UC-IMP-05 citando o teste que JÁ o provava, em vez de escrever um novo [CC] (#4882) · `DS` 🚀
- fix: last_run do Logs nasceu com data de ontem e trava todo PR do repo [C] (#6043) · `DS` 🚀
- fix: remove veredito fantasma do UC-JPAIN-33 do manifesto [C] (#8051) · `DS` 🚀
- feat: página "Casos de uso por tela" gerada a partir dos casos.md (#10129) · `DS` 🚀
- feat: leitor PHP dos casos.md com teste de paridade contra o Node (#10142) · `DS` 🚀
- feat: comando que registra pedido de cliente no casos.md, já na página (#10154) · `DS` 🚀

### auditoria — 11 (+16 manutenção)
- fix: business_id do activity_log vem do registro, nunca da sessão [CL] (#8384) 🚀
- fix: log de licença do Officeimpresso nunca recebe tenant do cliente [CL] (#8410) 🚀
- feat: backfill do business_id NULL do activity_log pelo registro auditado [CL] (#8406) 🚀
- fix: log sem subject recebe o tenant que o chamador declarou [CL] (#8449) 🚀
- fix: travas do RevertService apontam para as classes reais [W+C] (#10674) 🚀
- fix: revert confere a empresa do registro e nao roda duas vezes [W+C] (#10675) 🚀
- fix: Detail espera a carga antes de dizer que nao encontrou [W+C] (#10649) 🚀
- fix: undo nunca restaura campo de valor ou estoque [W+C] (#10676) 🚀
- feat: coluna Por mostra o nome do autor [W+C] (#10657) 🚀
- fix: exige pacote e auditoria.view nas leituras de /auditoria [C] (#10646) 🚀
- fix: leitura de /auditoria exige só auditoria.view, sem o pacote [C] (#10956) 🚀

### notificacoes — 11 (+3 manutenção)
- feat: P1 — seed dos modelos em PT-BR + migration da base migrada [C] (#5984) 🚀
- fix: P2+P3+P4 — whitelist, validação de cc/bcc e sanitização do corpo [C] (#5985) 🚀
- feat: P5+P6 — confirmação ao salvar e "Enviar teste pra mim" [C] (#5986) 🚀
- refactor: P7+P8 — menu no grupo de configurações e new_booking sob a agenda [C] (#5988) 🚀
- feat: entrega backend dual com flag desligada (#9113) 🚀
- feat: entrega seleção funcional e corrige render órfão (#9115) 🚀
- feat: editor React de modelos atrás da flag OFF (#9159) 🚀
- feat: liga Modelos de notificação em React para todas as empresas [W+C] (#9175) 🚀
- feat: modo Visual, prévia e restaurar padrão no editor de modelos (US-NOTIF-004) [W+C] (#9240) 🚀
- fix: "Testar envio" não dá 500 com {contact_name} — tags seguem literais [CL] (#9247) 🚀
- feat: prévia do e-mail passa pelo HtmlSanitizer do envio (US-NOTIF-004) [W+C] (#9246) 🚀

### oficinaauto — 11 (+25 manutenção)
- feat: view Fila (master-detail) na Index de OS (#2160) 🚀
- fix: a OS não devolve a venda de outra empresa (UC-OSH-11) (#10146) 🚀
- fix: consulta de placa não loga placa nem chave do fornecedor (L3 · 3.3) (#10467) 🚀
- fix: editar item da OS só aceita produto da própria empresa (Tier 0) (#10493) 🚀
- fix: lembrete de revisão agendado só para empresa com o pacote (L3 · 3.4) (#10444) 🚀
- fix: assinatura de entrega colhida não se troca nem se apaga (L3 · 3.2) (#10433) 🚀
- fix: vehicle_id da OS só aceita veículo da própria empresa (Tier 0) (#10409) 🚀
- fix: contact_id do veículo só aceita cliente da própria empresa (Tier 0) (#10431) 🚀
- fix: rotas conferem o pacote, não só o menu (L3 · 3.1) (#10418) 🚀
- fix: formulário da OS não escreve transaction_id (Tier 0) (#10609) 🚀
- fix: teste do controller FSM apaga os processos que o seeder criou (#11283) 🚀

### purchase — 11 (+9 manutenção)
- fix: restaura atalho Etiquetas na listagem de Compras [F] (#2898) 🚀
- fix: quota last_validated no RUNBOOK (follow-up #2898) [F] (#2899) 🚀
- feat: grade tam×cor no criar compra (US-COM-005) (#3245) 🚀
- fix: cópia context-aware do modo grade single-axis (matrix-1d) (#3269) 🚀
- refactor: cor de status crua → token semântico DS (14 → 0) (#3390) 🚀
- refactor: GradeProductCombobox → canon Command inline (2ª migração onda combobox · async) [CC] (#4303) 🚀
- fix: errata Index/Show casos — não era só presence-gate, é AUSÊNCIA DE LANE [C] (#6826) · `DS` 🚀
- fix: declara o RUNBOOK de Purchase/Create no charter [C] (#6811) 🚀
- feat: declara o Contrato de Tela de /purchases/create [C] (#6821) 🚀
- fix: salvar pela tela React aceita a data do datetime-local [C] (#7919) 🚀
- fix: pedido de compra so soma em linha da propria empresa [C] (#10709) 🚀

### saude — 11 (+2 manutenção)
- feat: peças do dossiê da equipe no plano de cuidado (US-ASSOC-023 · fase 1) (#11831) 🚀
- feat: dossiê da Medicina e da Psicologia no padrão único (US-ASSOC-023 · fase 2) (#11832) 🚀
- feat: dossiê da Nutrição e da Educação física no padrão único (US-ASSOC-023 · fase 3) (#11837) 🚀
- feat: dossiê da Terapia ocupacional no padrão único (US-ASSOC-023 · fase 3b) (#11842) 🚀
- feat: dossiê do Serviço social e trilha da carteirinha no padrão único (US-ASSOC-023 · fase 4) (#11861) 🚀
- fix: abas do Fisio voltam, cor da SAÚDE, Clinica fora da SAÚDE e ordem do grupo [W+C] (#11902) 🚀
- refactor: um dossiê do paciente, o do LinhaCuidado (ADR 0485 D2) (#11923) 🚀
- feat: selo "quem vê" no cabeçalho dos dossiês das profissões (#12137) 🚀
- fix: 14 falhas da lane Pest Verticais · MySQL no main (#12140) 🚀
- feat: cifrar em repouso o texto clínico que ficava em claro (12 colunas) (#12141) 🚀
- feat: saúde, associações e escritório jurídico, da empresa pequena à grande, com as funções desligadas [W+C] (#13425) 🚀

### backup — 10 (+3 manutenção)
- fix: Onda 1 — trava travessia de caminho, catch morto e exclusao do ultimo backup [C] (#5980) 🚀
- feat: Onda 2 — backup:run sai da requisicao e vira job com worker proprio [C] (#5999) 🚀
- feat: Onda 3 F3 — a tela Inertia atras da flag, com o trio e os testes [C] (#6034) 🚀
- fix: o veredito do backup para de depender do SMTP — 3 meses de "falhou" com o zip em disco [C] (#7690) 🚀
- feat: pacote com os dados de uma empresa, um CSV por tabela (US-BKP-001 fatia 1) (#10082) 🚀
- feat: tela React por empresa via flag useV2BackupIndex do GrowthBook (#10260) 🚀
- feat: cópia diária do backup para fora da Hostinger (#12381) 🚀
- fix: backup do banco leva as rotinas, achado no teste de restauração [W+C] (#12385) 🚀
- fix: corrige falhas da tela e o alarme falso do vigia diário [W+C] (#13236) 🚀
- fix: cópia diária volta a levar a mídia do Whatsapp [W+C] (#13710) 🚀

### contrato-de-tela — 10 (+2 manutenção)
- feat: catraca semântica + hardening (anti backdoor-de-prosa) + base do eixo escopo/verdict (ADR 0286 §5) (#2986) · `DS` 🚀
- fix: (A) claim honesta (menção≠handling) + 3 fixes do 2º painel adversarial (#2992) · `DS` 🚀
- feat: Onda 2 — resolução de escopo + não-vazamento Tier 0 (P0) (#2993) · `DS` 🚀
- fix: catraca dispara em backend + hint honesto + motor de escopo dormente (#2999) · `DS` 🚀
- fix: a perna de ancestralidade para de medir a FILA DO CI em pull_request [C] (#7169) · `DS` 🚀
- feat: liga a catraca de omissão no CI, com o ruído medido e cortado (#7691) · `DS` 🚀
- fix: --omission não acusa mudança de assinatura de função [C] (#7788) · `DS` 🚀
- fix: detect cobre telas de módulo e alvos dos contratos [CL] (#8385) · `DS` 🚀
- fix: copy só conta se estiver no código, não em comentário [CL] (#8539) · `DS` 🚀
- fix: --omission só promete as saídas que lê [CL] (#8788) · `DS` 🚀

### juridico — 10 (+3 manutenção)
- feat: lote J1 — módulo Jurídico do advogado da associação: casos autorizados pelo associado, consentimento revogável, CNIS e exportação, procuração ICP-Brasil, prazos e simulador LC 142 (US-JURIDICO-001..006 · ADR 0461) (#11759) · `DS` 🚀
- feat: lote J2 AdvPerícia — SPEC, ADR 0468 e protótipo de 18 telas (#11814) 🚀
- fix: prova nasce pendente; isolamento da linha de cuidado lê o contrato de models globais (#11834) 🚀
- feat: J2-A — casos do escritório (US-014), matriz de quesitos e provas (#11840) · `DS` 🚀
- feat: liga a leitura das provas por OCR (#11919) 🚀
- feat: fecha o J1 + peças e agenda — app do associado, aviso de prazo, relatório (US-JURIDICO-007/008/010/011/012) (#11936) 🚀
- feat: cálculo previdenciário próprio — tempo, regras da EC 103 e RMI estimada (US-JURIDICO-009) (#11940) 🚀
- feat: relatório com mínimo 5 e aviso de prazo também na véspera [W+C] (#11975) 🚀
- fix: sugestão da IA na matriz só chama provedor que não treina com o conteúdo (#12129) 🚀
- feat: encerrar e exportar o caso do escritório (US-JURIDICO-021) (#12134) 🚀

### mcp — 10 (+2 manutenção)
- feat: D1 — mcp_work_leases, lease de coordenação anti-vazamento (ADR 0278) (#2781) 🚀
- feat: automação deploy main→CT100 + sentinela de drift (incidente 2026-06-17) (#2917) 🚀
- fix: git na imagem octane pra /health/auth expor o commit servido (#2919) 🚀
- feat: /api/mcp/version com token dedicado pro drift sentinel (least-privilege) (#2922) 🚀
- fix: backlog dizia "bloqueada" com o bloqueador já concluído — 12 tasks (7 de negócio, 1 P0) (#4401) 🚀
- refactor: as 61 migrations mcp_* saem da Jana e vão pra Forja [C] (#5722) 🚀
- fix: religa o servidor oimpresso — `type` obrigatório + token via ambiente (#7366) 🚀
- feat: o token pode sair do settings.local.json — Authorization aceita ${ENV} [C] (#7383) 🚀
- feat: token novo NASCE com validade — 180d, o ciclo semestral que a ADR 0057 já tinha decidido (#7388) 🚀
- fix: laravel-boost morria em worktree — artisan relativo sem vendor [C] (#7401) 🚀

### nucleo-paciente — 10
- feat: esqueleto, np_auditoria append-only e contrato FHIR (ADR 0459 PR 1) (#11592) 🚀
- feat: "Baixar meu histórico" em JSON FHIR no portal do Fisio (ADR 0459 PR 2) (#11596) 🚀
- feat: Encounter + QuestionnaireResponse e botão "Baixar meu histórico" no portal (ADR 0459 PR 3) (#11600) 🚀
- feat: convite gerado pela clínica de destino (ADR 0459 PR 4) (#11599) 🚀
- feat: consentimento de envio no portal do paciente (ADR 0459 PR 5) (#11605) 🚀
- feat: transferência por consentimento entre empresas (US-NP-007) (#11612) 🚀
- feat: Condition, DocumentReference e PDF legível (US-NP-010) (#11614) 🚀
- feat: quem recebeu meus dados e revogar no portal (US-NP-009) (#11620) 🚀
- feat: caixa de entrada no destino — aceitar, recusar e materializar (US-NP-008) (#11621) 🚀
- fix: Recebimentos declara PT-07 Feed, não PT-01 Lista (#11704) 🚀

### captacao — 9 (+1 manutenção)
- feat: ADR 0452 + esqueleto do módulo e camada de dados (US-CAPT-001) [W+C] (#10895) 🚀
- feat: fontes e projetos (US-CAPT-002, onda 2) [W+C] (#11705) 🚀
- feat: aportes e emendas parlamentares até o pagamento (US-CAPT-003, US-CAPT-006) [W+C] (#11713) 🚀
- feat: prestação de contas MROSC e aporte virando título no Financeiro (US-CAPT-004, US-CAPT-005) [W+C] (#11744) 🚀
- feat: prestação de contas aprovada (live) e aporte no Financeiro ligado [W+C] (#11753) 🚀
- feat: tudo ligado — projeto na fonte e telas navegando entre si (US-CAPT-008) [W+C] (#11764) 🚀
- feat: robô de editais com a Jana (ADR 0504 onda 2) (#12740) 🚀
- feat: tela da plataforma para o catálogo de editais (ADR 0504 onda 3) (#12741) 🚀
- fix: editar a etapa mantém o responsável [W+C] (#13407) 🚀

### dashboard — 9 (+3 manutenção)
- feat: Onda 3 — abas de grade + drawer na Visão geral (US-DASH-005) (#6385) · `DS` 🚀
- fix: 6 regressões de fidelidade à âncora + o gate que passa a vigiar (#6392) 🚀
- fix: a ordenação era inerte e a âncora do cabeçalho nunca chegou ao DOM (#6395) 🚀
- refactor: o Blade legado sai — o ponto de extensão dos widgets estava VAZIO [C] (#6401) 🚀
- feat: fecha o trio da Visão geral, aloca no topo do sidebar e alinha a métrica ao design [C] (#6435) · `DS` 🚀
- fix: a Visão geral volta à fidelidade da âncora — token do hero, sparkline e as 6 dimensões [C] (#6690) · `DS` 🚀
- fix: a Visão geral fica responsiva de verdade e mostra as 8 abas [C] (#6698) 🚀
- fix: a coluna "Situação" para de mostrar "Ordered/Packed/Shipped" em inglês [C] (#6701) 🚀
- feat: painel de Pendencias na Visao geral — o numero vem do mesmo linhas() da grade [C] (#6763) 🚀

### menu — 9 (+1 manutenção)
- fix: 4 botões principais que só navegam perdem o "+" de criação [CL] (#8148) 🚀
- fix: grupo Configurações aparece para quem só tem access_printers — thread 11 [CL] (#9075) 🚀
- fix: três links do menu lateral que davam 404, 403 e 500 (#10285) 🚀
- fix: remove "Consulta de Produtos" do menu de Produtos [F+C] (#11165) 🚀
- fix: Jana marcada na tela única e textos do menu legíveis [W+C] (#12757) 🚀
- feat: cartão de uso da Jana ao passar o mouse no anel [W+C] (#12758) 🚀
- fix: plano no rodapé com contraste de texto [W+C] (#12764) 🚀
- fix: números do menu discretos e branco nas pílulas [W+C] (#12802) 🚀
- fix: Caixa, estoque, um só Compras, Auditoria do escritório e Fiscal com abas [W+C] (#12849) 🚀

### nucleopaciente — 9
- feat: paciente comum no núcleo — np_pacientes + cópia do Fisio com o mesmo id (N2 · ADR 0466) (#11930) 🚀
- feat: app do paciente etapa 1 no núcleo (ADR 0485 D4) (#11932) 🚀
- feat: app do paciente etapa 2 — /paciente/{token}, consentimentos e agenda (ADR 0485 D4) (#11937) 🚀
- feat: "Históricos recebidos" no menu da SAÚDE (UC-NPR-08) (#11947) 🚀
- feat: lista Pacientes da SAÚDE com o alcance do Dossiê (US-NP-017) (#11946) 🚀
- fix: lista Pacientes com celular mascarado e colunas de largura fixa [W+C] (#11984) 🚀
- feat: texto de revogação e guarda antes de autorizar o envio (US-NP-006) (#12077) 🚀
- feat: lembrete no horário que a pessoa escolhe (US-ASSOC-047) (#12084) 🚀
- feat: acesso do revisor das lojas com link de validade longa (#12109) 🚀

### placar — 9
- fix: a nota de forma DERIVA do disco em vez de afirmar que o A3 não existe [C] (#7496) 🚀
- fix: o placar da lista media no endereço PRÉ-0397 e acusava thread entregue [C] (#7497) 🚀
- fix: o estágio de contrato do Cowork TINHA sucessor — eu parei no primeiro candidato [C] (#7498) 🚀
- feat: estado `sem recibo` — provas verdes sem _saida saem do balde do "nunca comecou" [CC] (#7741) 🚀
- feat: guarda de recibo apagado + /onda não reexecuta thread "sem recibo" [C] (#7846) 🚀
- fix: motivo da thread cita dependência não feita [CL] (#8265) 🚀
- fix: sai por exitCode, não process.exit — JSON chegava truncado por pipe [CL] (#9348) 🚀
- feat: repõe o avaliador de recibo do placar da lista [CC] (#9402) 🚀
- feat: estado "descartada" fora do denominador [C] (#9739) 🚀

### productcatalogue — 9 (+6 manutenção)
- fix: tela do QR dava 500 (locationsDropdown devolvia Collection) [CL] (#8429) 🚀
- feat: cutover F5 do Catálogo QR — sai a Blade e a chave mwart (#9997) 🚀
- fix: vitrine publica nao executa script gravado pelo lojista [C] (#10688) 🚀
- fix: vitrine publica so mostra produto a venda [C] (#10690) 🚀
- fix: desconto fixo da vitrine aparece em dinheiro, não em % [C] (#10779) 🚀
- fix: selo da listagem usa o mesmo critério de desconto do PDV [C] (#10800) 🚀
- refactor: apaga views, FormRequests e rota api sem consumidor [C] (#10820) 🚀
- fix: menu mostra Catálogo QR só para quem a rota deixa entrar [C] (#10822) 🚀
- fix: números da vitrine pela moeda da empresa, faixa e combo [C] (#10823) 🚀

### associado — 8
- design: app do associado no protótipo — diário, exercícios, documentos, exames com desconto [W+C] (#11914) 🚀
- feat: onda 1 de usabilidade para fibromialgia (letra, rascunho do check-in, lembrar aparelho) (#11944) 🚀
- feat: app do associado — Hoje (diário, crise, barra, lembretes) e telas de saúde (exercícios, documentos, remédios, relatório) (#11994) 🚀
- feat: liga em produção o link único do app, o link antigo e os lembretes (#11998) 🚀
- feat: remove o link antigo da área — só o link do app abre (#12003) 🚀
- feat: uma barra só no app + Carteira direto na carteirinha (#12005) 🚀
- feat: app instalável com a marca VivaFibro (#12006) 🚀
- feat: entrada /paciente para o app VivaFibro da Play (#12007) 🚀

### modulos — 8 (+4 manutenção)
- fix: a tela para de mentir sobre o estado do módulo (P1+P2) [C] (#5956) 🚀
- fix: uma lei só pra gerenciar módulos — manage_modules (D2/P5) [C] (#5961) 🚀
- feat: a linha diz quando o módulo ativo não monta menu (P3) [C] (#5958) 🚀
- feat: contrato de tela trava copy e ordem no CI (MOD-O5) [C] (#5963) 🚀
- feat: a coluna Versão passa a mostrar a versão REAL (D1/P4) [C] (#6008) 🚀
- fix: lupa da busca deixa de cobrir o placeholder [CL] (#9270) 🚀
- refactor: /manage-modules vira redirecionamento para /modulos — thread 04 [CL] (#9393) 🚀
- fix: instalação só pelo /modulos — grava <key>_version e sai do Blade (#11767) 🚀

### nfe-brasil — 8 (+1 manutenção)
- fix: Tributacao/Index guarda regras deferida — first render crashava [CC] (#3870) 🚀
- fix: import CSV só aplica no business em que foi conferido (UC-NFIM-04) (#8827) 🚀
- fix: notas de 2027 com CBS, IBS e base certos, e a nota leva pagamento, CPF e frete da venda (#13399) 🚀
- fix: nota do regime normal e devolução do Simples voltam a chegar à SEFAZ [W+C] (#13430) 🚀
- fix: Simples e MEI emitem NF-e para pessoa física de outro estado (#13457) 🚀
- fix: MEI, cobrança recorrente e item isento emitem NF-e para outro estado [W+C] (#13463) 🚀
- fix: nota da venda com kit lista só o kit, sem dobrar os produtos [W+C] (#13566) 🚀
- feat: empresa escolhe se a nota lista só o kit ou as peças [W+C] (#13593) 🚀

### cobranca — 7
- feat: emitida vencida há mais de 5 dias conta como vencida [W+C] (#12163) 🚀
- fix: boleto não sai com pagador inventado no banco (#12371) 🚀
- fix: detalhe e "Nova cobrança" usam a gaveta do DS [W+C] (#13250) 🚀
- fix: uma dívida com uma cobrança só e assinatura sem cobrança pulada, chaves desligadas [W+C] (#13369) 🚀
- feat: boleto do Inter por arquivo, com lote, retorno e lembrete que espera o banco [W+C] (#13373) 🚀
- fix: Nova cobrança sai pela conta em que o banco foi ligado (UC-COB-25) [W+C] (#13671) 🚀
- fix: cliente com contrato não é cobrado de novo no fim do teste [W+C] (#13659) 🚀

### contacts — 7 (+1 manutenção)
- feat: tipo "Outros" como categoria canônica (ADR 0246) (#2205) 🚀
- fix: incluir "other" nos whitelists $types e $inertiaTypes (ADR 0246) (#2274) 🚀
- fix: lista de clientes (React) exige customer.view, como o caminho antigo (#8442) 🚀
- fix: gate de leitura vale também para a casca Blade de /contacts (#8443) 🚀
- fix: view_own vê só os próprios contatos na tela React (#8469) 🚀
- fix: cadastro web de cliente sem celular grava vazio [CL] (#8564) 🚀
- fix: show de contato de outra empresa responde 404, não tela vazia [CL] (#8608) 🚀

### migracao — 7 (+6 manutenção)
- fix: status WR INATIVO* → cancelado (precedência sobre datapagto) [M] (#2174) 🚀
- feat: tabela de preço leva o % do Delphi como percentage [W+C] (#10163) 🚀
- fix: título migrado acha o cliente pela mesma chave do contato [W+C] (#12114) 🚀
- fix: importador de contatos grava o papel de cliente junto com o type [W+C] (#12833) 🚀
- feat: importadores filtram a empresa do Delphi (--codempresa) [W+C] (#13304) 🚀
- fix: carga do financeiro não duplica baixa e cancela título antigo fora do Delphi [W+C] (#13365) 🚀
- feat: certificado A1 e nota de serviço vêm direto do Delphi [W+C] (#13530) 🚀

### pagamentos — 7 (+1 manutenção)
- fix: update() confere a empresa da venda antes de qualquer escrita — Tier 0 [CL] (#9374) 🚀
- fix: destroy() só apaga pagamento da própria empresa (Tier 0) (#9379) 🚀
- fix: a tela React de edição de pagamento volta a salvar — UC-TPEDT-05 [CL] (#9381) 🚀
- fix: tela de edição abre quando a empresa tem contas bancárias — UC-TPEDT-08 [CL] (#9384) 🚀
- fix: viewPayment() só abre pagamento da própria empresa (Tier 0) (#9383) 🚀
- fix: modal de edição de pagamento não move mais a hora ao salvar [CL] (#9392) 🚀
- fix: modais de adicionar pagamento não gravam mais a hora deslocada [CL] (#9394) 🚀

### ragas — 7 (+4 manutenção)
- fix: canary distingue 'não consegui medir' de 'regrediu' — e o diagnóstico para de ser engolido [C] (#6518) 🚀
- fix: a tabela do canary reconhece `credit_balance_exhausted` + diagnóstico dos 3 achados do G6 [C] (#6636) 🚀
- fix: conta sem crédito abre o circuito — 102 chamadas fúteis viram 1 [C] (#6666) 🚀
- feat: roda o teste que decide — colapso acabou, e a hipótese do baseline está REFUTADA [C] (#6780) 🚀
- fix: transporte do trend nao pode ler "remoto mudo" como "orfa inexistente" [C] (#6858) 🚀
- fix: juiz no gpt-6-luna sem temperatura e canary sem silêncio (#12473) 🚀
- fix: calibra gate e canary para o juiz gpt-6-luna [W+C] (#12490) 🚀

### screen-smoke — 7 (+2 manutenção)
- feat: comando provision-tenant conta fake biz=99 (dry-run default) [CC] (#4329) 🚀
- fix: canario anti-verde-vazio — rota pulada nao passa como OK [CC] (#4340) 🚀
- fix: #6 multi-commit — base do diff é o último deploy bom, não HEAD^ [CL] (#8171) 🚀
- fix: tira 3 rotas do array de viewports, que quebrava todo smoke (#10098) 🚀
- feat: smoke dos clientes vivos (ROTA LIVRE + WR2) em todo deploy (#10925) 🚀
- fix: smoke de clientes espera o render e diz qual erro derrubou a tela (#12047) 🚀
- fix: 429 vira LIMITADO, não tela QUEBRADA; o robô respeita o limite (#12058) 🚀

### skills — 7 (+11 manutenção)
- fix: corrige drift de path Modules/Copiloto → Modules/Jana (3 skills) (#3063) 🚀
- feat: reguas-do-sistema — método canônico de medir o IA OS contra o mercado [CC] (#4050) 🚀
- feat: pre-decisao-git-first — resolve dúvida factual no git antes de interromper o Wagner [M+C] (#5068) 🚀
- fix: receita de bucket dependia de `jq`, que NÃO existe no ambiente + LC-13 11→12 [C] (#5633) 🚀
- feat: triagem-tickets-dev — triagem em lote com economia de tokens (#11554) 🚀
- feat: doc-projeto-abas — padrão de documento de projeto em abas [W] (#12092) 🚀
- perf: 10 descriptions mais longas encurtadas (P6) [C] (#12183) 🚀

### usuarios — 7 (+1 manutenção)
- fix: função e contatos de /users só do negócio da sessão; show 404 — thread 01, F2b [CL] (#8935) 🚀
- feat: ramo React de /users atrás da chave mwart (desligada) — thread 01, F3 backend [CL] (#8942) 🚀
- feat: tela Usuários em React — Usuarios/Index, thread 01, F3 Page [CL] (#8943) 🚀
- fix: bloquear exclusão de quem tem venda/OS no nome — thread 10 [CL] (#9078) 🚀
- feat: F5 — /users abre a tela React para todas as empresas [CL] (#9144) 🚀
- feat: cadastro, edição e ficha no drawer; Blades manage_user removidas [W+C] (#11733) · `DS` 🚀
- fix: erro do drawer some ao corrigir o campo [W+C] (#11739) · `DS` 🚀

### vrt — 7 (+2 manutenção)
- feat: double-threshold no pixel-diff (Wagner só na zona cinza · L7) (#3271) 🚀
- fix: captura $nome no closure do PixelBaselineTest (banded step DOA na main) (#3275) 🚀
- feat: snapshots de estados isolados (L2 — empty/loading/dark/error) (#3283) 🚀
- fix: IsolatedStatesBaselineTest errava na coleta (base_path) — gate L2 vácuo (#3288) 🚀
- fix: estados isolados honestos — remove error + poda os == default (#3290) 🚀
- fix: remove error do gate L2 (toast não determinístico) — re-aplica órfão do #3290 (#3294) 🚀
- fix: poda 4 baselines L2 flaky (não-reproduzíveis run-a-run) (#3300) 🚀

### a11y — 6 (+2 manutenção)
- feat: Fase 2 — axe-core runtime (jsdom) nos componentes canon (#2361) 🚀
- fix: AppShellV2 emite <main> e <nav> — landmarks que faltavam no cockpit [C] (#6101) 🚀
- fix: paga as 25 violações que a ampliação de escopo do #6438 revelou [C] (#6465) 🚀
- fix: nome acessivel nos 5 controles do sidebar rail (axe button-name CRITICAL) [C] (#6640) · `DS` 🚀
- fix: botão de usuário da sidebar ganha nome acessível explícito [C] (#7807) · `DS` 🚀
- fix: ícone do Alert passa a ser decorativo (aria-hidden) [CL] (#8070) 🚀

### acesso — 6
- fix: situação da conta a cada pedido e proteção da conta de administrador [W+C] (#13417) 🚀
- feat: segurança da empresa, segundo fator, modelos de função e regras da API [W+C] (#13427) 🚀
- feat: regras por empresa, plano, cópia conferida, situação do sistema e desempenho [W+C] (#13468) 🚀
- feat: permissões por loja e por leitura na API e nas listas, regras do sistema numa tela [W+C] (#13489) 🚀
- feat: loja da pessoa nas notas, no caixa do turno e na gráfica, e lista da auditoria fora do banco [W+C] (#13518) 🚀
- feat: aviso quando a cópia de fora atrasa, e gráfica e produção seguem a loja da pessoa, desligado [W+C] (#13524) 🚀

### admin — 6 (+1 manutenção)
- feat: US-ADM-021 — tela Admin/MapaTelas (mapa vivo spec-driven) (#2413) 🚀
- refactor: HealthPanelV4 usa fmtRelative canônico (data absoluta >7d) (#2837) 🚀
- refactor: cor de status crua -> token semantico DS (10 -> 0) [CC] (#3398) 🚀
- fix: FeatureFlags/Show guarda audits deferida — first render crashava [CC] (#3871) 🚀
- refactor: painel Governance v4 lê a fonte VIVA (36 módulos) em vez de 5 YAML parados (#4817) 🚀
- feat: remove o Modules/Admin (ADR 0360) [C] (#5062) 🚀

### app — 6 (+1 manutenção)
- feat: anexos da OS no app — GET/POST /api/app/os/{id}/arquivos (P2, PR 09) [C] (#9446) 🚀
- feat: passos do pedido vindos do processo FSM [W+C] (#9483) 🚀
- feat: pede_motivo nas ações e pagamento no detalhe do pedido [W+C] (#9513) 🚀
- fix: nosso número do Financeiro do app vem da cobrança do PaymentGateway [W+C] (#12229) 🚀
- feat: tarefa nova pela conversa da Jana — o usuário confirma, o sistema grava [W+C] (#12561) 🚀
- feat: decisões da Jana na API do app — listar e aprovar cartões do motor [W+C] (#12555) 🚀

### arquitetura — 6 (+2 manutenção)
- feat: catraca de direção de dependência — app/ não importa Modules/ [C] (#5670) 🚀
- refactor: PiiRedactor sai de Modules/Jana para App/Support/Privacy [C] (#5675) 🚀
- feat: as telas Inertia passam a morar no módulo dono — 5 ondas, 73 de 445 [C] (#5686) 🚀
- fix: destrava o gate de UI no main (#9946) 🚀
- fix: isenta Financeiro/PagamentoPublico do gate de AppShell (#10094) 🚀
- fix: registra NovaEmpresa (VivaFibro) nas catracas de app/ [W+C] (#11859) 🚀

### atendimento — 6 (+4 manutenção)
- fix: dark flipa sem F5 (toggle sincroniza data-theme) + thread usa token (#3044) 🚀
- feat: recibo de leitura no WhatsApp + "marcar todas como lidas" [W+C] (#7949) 🚀
- fix: abrir conversa não perde o filtro e o "não lida" some na hora [W+C] (#7948) 🚀
- fix: /atendimento/inbox redireciona pra Caixa preservando a query [CL] (#8348) 🚀
- feat: contrato atendimento-caixa-unificada derivado do alvo — thread 05 [CL] (#8873) 🚀
- feat: confirmações no DS, busca e textos em português nas telas de atendimento (#12030) 🚀

### auth — 6
- fix: SetSessionData reconstrói sessão meia-populada sem business_id (Tier 0 ADR 0093) (#3608) 🚀
- fix: porta de entrada nao pode ficar atras de permissao de feature — 403 pos-login [C] (#4949) 🚀
- fix: desliga UUID de client do Passport 13 — schema oauth_clients é INT [CL] (#8366) 🚀
- refactor: remove o login Blade legado (/login/old) (#10025) 🚀
- fix: superadmin aberto como usuário sem login consegue voltar para a conta de origem [W+C] (#12830) 🚀
- fix: token por senha exige usuário ativo, como o login web [W+C] (#13045) 🚀

### contrato — 6
- fix: campo `fonte` volta a ser path unico resolvivel nos 4 contratos do inbox [C] (#7155) 🚀
- fix: Bens passa a derivar da ÂNCORA, não da tela [C] (#7176) 🚀
- feat: catraca anti-tautologia — o contrato deriva da âncora, não da tela [C] (#7177) 🚀
- feat: Alocacoes ganha contrato de tela derivado da ANCORA [C] (#7204) 🚀
- feat: Manutencoes ganha contrato de tela derivado da ANCORA [C] (#7208) 🚀
- feat: Configuracoes ganha contrato de tela derivado da ANCORA [C] (#7207) 🚀

### fiscal-proto — 6
- refactor: cores soltas trocadas pelos tokens do DS (lote 6.4) (#10474) 🚀
- feat: ações da linha no teclado/toque e confirmação LGPD (lote 6.3) (#10446) 🚀
- feat: estados de homologação, certificado vencido e contingência (lote 6.1) (#10422) 🚀
- feat: coerência entre telas, cStat 204 e incobráveis fora (lote 6.2) (#10567) 🚀
- fix: corrige regras do Simples e completa estados na Tributação [C] (#10694) 🚀
- fix: NFS-e sem Emitir, com filtros de status e sem SEFAZ [M+C] (#11815) 🚀

### fix — 6
- fix: ExportZip signature braces + OndaComments skip + DetectDrift register (RC-12+13+14) (#2715) 🚀
- fix: placeholder aceito como token + link morto da ADR 0155 publicado em todo PR (#5850) 🚀
- fix: a bonificação não é receita nem dívida (P-154) (#10200) 🚀
- fix: cliente novo some da aba Clientes e ícone de imprimir da lista de vendas (T5/T6) (#12034) 🚀
- fix: quatro rotas da onda F respondiam 500 sem parâmetros (#12461) 🚀
- fix: destrava T19 e T20 — nome do cliente no título da mensalidade e defeito da OS como texto (#12885) 🚀

### flags — 6
- fix: GrowthBook lido via config() — com config:cache nenhuma regra por empresa valia (#10246) 🚀
- fix: flag:create e flag:set --criar criam feature desligada + --environment no lugar do --env (#10259) 🚀
- fix: feature inexistente vem como HTTP 400 do GrowthBook, não 404 (#10286) 🚀
- feat: flag:default muda o padrão de uma chave no GrowthBook, com auditoria [CC] (#12715) 🚀
- fix: auditoria do flag:default usa a ação que existe na tabela [CC] (#12722) 🚀
- fix: audit de regra guarda só a regra alterada + flag:audit-compactar para os antigos [W+C] (#12964) 🚀

### handoff — 6 (+382 manutenção)
- feat: catraca de integridade do handoff (fila ↔ prompts) — gate advisory (#2865) 🚀
- feat: + C3 (cabeçalho fundido) na catraca de integridade do handoff (#2869) 🚀
- feat: publisher Cowork→repo — fecha o 1º hop zero-paste (ADR 0285) (#2929) 🚀
- fix: refaz handoff Modo Suporte com frontmatter válido (schema) (#3347) 🚀
- fix: o índice volta a servir o estado recente — o hook lia a ponta errada [C] (#6080) 🚀
- fix: dedupe do indice — eram 3 entradas, nao 15, e a sonda era o defeito [C] (#7595) 🚀

### home — 6 (+1 manutenção)
- fix: o link do fallback legado apontava pra uma Closure de redirect — e o guard inteiro estava vermelho [C] (#6357) 🚀
- feat: a Visão geral do protótipo entra em produção — período, loja que filtra de verdade, e zero cor crua [C] (#6359) 🚀
- fix: três defeitos que só o smoke em prod mostrou [C] (#6373) 🚀
- feat: os 2 gráficos da Visão geral — e a âncora medida, não presumida [C] (#6376) 🚀
- fix: o pós-login vai pra Visão geral — o ramo `jana.access` mandava admin pra um Painel vazio [C] (#7065) 🚀
- feat: Visão geral volta a morar em /home; /dashboard-legacy vira redirect (#10152) 🚀

### loja — 6
- feat: casos da loja de roupa pequena, média e grande, com teste; funções novas desligadas por empresa [W+C] (#13382) · `DS` 🚀
- feat: segundo pacote da loja de roupa: multa em toda porta, acordo no balcão, notas em rascunho, autoatendimento e franquia, desligados por empresa [W+C] (#13451) 🚀
- fix: terceiro pacote da loja de roupa: caixa, previsão, acerto entre lojas e permissão por loja [W+C] (#13469) 🚀
- fix: quarto pacote da loja de roupa: excluir recebimento, tamanho na venda e Fechamento do dia no Caixa [W+C] (#13483) 🚀
- fix: quinto pacote da loja de roupa: regras que sobrevivem às Configurações e totais do turno [CC] (#13516) 🚀
- feat: a loja liga a consignação com revendedora em Regras da loja [CC] (#13521) 🚀

### permissoes — 6 (+2 manutenção)
- fix: alinha o código ao `jana.*` que o banco já usa desde maio (#4853) 🚀
- fix: a família INTEIRA `copiloto.mcp.*` + a máquina que impede a 4ª volta [CC] (#4928) 🚀
- fix: 5 gates da classe C que só admin passava (Crm 3 · Financeiro 1 · Whatsapp 1) (#5381) 🚀
- fix: classe D da US-GOV-059 — 4 nomes errados no menu + 3 permissões declaradas [C] (#5384) 🚀
- fix: gate da Cozinha reativado nas duas pernas — endpoint + menu [C] (#5388) 🚀
- fix: listagem de modificadores servia sem gate — e so `product.view` criaria a classe A [C] (#5432) 🚀

### sell-return — 6 (+1 manutenção)
- feat: lista de devoluções em React — thread 03, PR 1 de 2 [CL] (#8487) 🚀
- feat: registro de devolução em React (SellReturn/Add) pelo mesmo store (#8634) 🚀
- feat: botão "Devolver tudo" na devolução de venda (P-038) (#10186) 🚀
- fix: devolução volta a ter as cores do protótipo V3 [W+C] (#11460) 🚀
- fix: devolução segue o espaçamento, a fonte e a cor do protótipo V3.2 [M+C] (#11702) 🚀
- fix: botão principal e cabeçalho da devolução seguem o DS [M+C] (#11716) 🚀

### vivafibro — 6
- feat: Manual nº 2 – tratamento pelo SUS e remédio (#11755) 🚀
- feat: U2 usabilidade para os três públicos (U2-01..U2-08) [W+C] (#11863) 🚀
- feat: E1 encantar e vender — cadastro em 30 s, laudo que se monta, agenda em 3 toques, edital e prontuário FHIR/PDF (ADR 0478) (#11852) 🚀
- feat: C1 vender sozinho — cadastro, cobrança, contratos LGPD e cifra do dado de saúde (#11839) 🚀
- fix: caixas de aceite do cadastro sem quadrado preto (#11898) 🚀
- feat: Psicologia, Nutrição e Educação física juntas (US-PSI-004/005, NUT-003/006, EF-004/005) (#12105) 🚀

### acessos — 5
- feat: cadastro de comissionado MARCA o usuário que já existe, em vez de abrir 2ª linha [C] (#6069) 🚀
- feat: comissionado ganha permissao propria e larga o user.* [C] (#6072) 🚀
- fix: teste do comissionado ficou com a permissao antiga e morria em 403 [C] (#6177) 🚀
- fix: scope `admin_only` deixa de ser auto-concedível pelo admin de business [C] (#6962) 🚀
- fix: permissão de plataforma sai do bypass do Admin#empresa — D-GATE [C] (#7928) 🚀

### ads — 5 (+7 manutenção)
- fix: model_used reflete OpenAI (provider ativo) em vez de claude hardcoded (#2303) 🚀
- fix: registra ads:health no AdsServiceProvider (D9.c) (#2649) 🚀
- fix: Tier 0 — escopa contexto do Brain por business_id (vazamento cross-tenant LIVE) (#3162) 🚀
- fix: 5 dashboards admin guardam props deferidas — first render crashava [CC] (#3868) 🚀
- refactor: remove o núcleo dual-brain — parte 6, passo 2 [C] (#5135) 🚀

### agents — 5
- fix: 9 agents nao carregavam por frontmatter YAML invalido (#5168) 🚀
- feat: documentacao-sistema — especialista de escopo travado (#5205) 🚀
- feat: doc-projeto — mantém Índice, Manual, O que falta e Changelog [W+C] (#12100) 🚀
- perf: exemplos saem da description, parte 1/2 (P3) [C] (#12179) 🚀
- perf: exemplos saem da description, parte 2/2 (P3) [C] (#12180) 🚀

### brief — 5 (+1 manutenção)
- fix: detector de cycle drift distingue 3 causas (honesto, não cala) (#2410) 🚀
- feat: linha SDD + kill-switch GOVERNANCE_SDD_BRIEF_LINE no Daily Brief (GT-G8) (#2630) 🚀
- feat: leases ativos + nudge 'claim antes de pegar' no Daily Brief — C2+C3 Leva 2 (#2800) 🚀
- feat: skills:tier-review — loop telemetria→tier (Parte B T7, ADR 0095) (#3077) 🚀
- feat: OUTCOME DO AGENTE (7d) + flag ADR pendente no Daily Brief [CC] (#4053) 🚀

### consultaos — 5 (+12 manutenção)
- fix: protótipo do portal sem colisão de UC, sem mockup de gráfica e com estados de rede [C] (#11089) 🚀
- feat: empresa na URL e celular só com série no portal público [C] (#11106) 🚀
- fix: mensagem própria para 429 e 500 e acessibilidade da busca [C] (#11105) 🚀
- feat: página pública mostra quem mexeu na OS como "Maria S." (#11120) 🚀
- feat: link do portal nasce sozinho e aparece na configuração do Repair [W+C] (#11133) 🚀

### ct100 — 5 (+1 manutenção)
- fix: retenção de backups no self-update.sh (incidente disco 100%) (#3683) 🚀
- feat: harness do nightly consome o sharding (chip node #4166) — cura o OOM (V1/V3 SDD) (#4172) 🚀
- fix: shards-plan roda com cd $CODE (bug pego pela 1a nightly real) + guard anti-noite-vazia (#4183) 🚀
- fix: shard que crasha não derruba o pai (2o bug da nightly real) (#4189) 🚀
- fix: o timer passa a OnCalendar + Persistent, e a unit vira versionada [C] (#7627) 🚀

### design-diff-lote — 5
- fix: token de rota por tela nas 7 do Fiscal — 2 telas destravam e 2 vereditos falsos caem [C] (#7010) 🚀
- fix: o D0 exige COPY no contrato, nao so o arquivo existir [C] (#7501) 🚀
- feat: espelho por dono + a re-medição das 5 telas da Fabricação [W+C] (#7704) 🚀
- feat: rota por tela + medir um lado só (--lado) [CL] (#8754) 🚀
- feat: mede tela que é sub-visão de módulo do protótipo (#10371) 🚀

### funcoes — 5 (+1 manutenção)
- feat: ramo React de /roles atrás da flag (desligada) — thread sistema 02 (F3-1a) [CL] (#9061) 🚀
- feat: tela Funções e permissões em React — thread sistema 02 (F3-1b Page) [CL] (#9063) 🚀
- feat: drawer de cadastrar/editar função em React — thread sistema 02 (F3-2) [CL] (#9170) · `DS` 🚀
- fix: índice do radio_option sem undefined (TS2538) — regressão do #9170 [CL] (#9191) 🚀
- refactor: F5 de /roles, só a tela React [CC] (#12692) 🚀

### install — 5
- fix: install/uninstall/update fora de GET — trait + lote 1 (5 módulos) [CL] (#8387) 🚀
- fix: install/uninstall/update fora de GET — lote 2 (Forja, Jana, KB, Ponto, Repair, Spreadsheet) [CL] (#8411) 🚀
- fix: install/uninstall/update fora de GET — lote 3 (Auditoria, ComunicacaoVisual, ConsultaOs, Financeiro, Fiscal, Governance) [CL] (#8413) 🚀
- fix: install/uninstall/update fora de GET — lote 4 (NFSe, NfeBrasil, OficinaAuto, PaymentGateway, RecurringBilling, Vestuario) [CL] (#8415) 🚀
- fix: install/uninstall/update fora de GET — lote 5 (VozDoCliente, Whatsapp, Compras, Essentials, Superadmin, Woocommerce) [CL] (#8421) 🚀

### licoes — 5 (+134 manutenção)
- fix: ledger duplicado e bloco partido — o hook lia 24 entradas de 17 [C] (#5183) 🚀
- fix: a lápide de 2026-08-26 entra numa classe LC — o §5 derivado não carrega blockquote [C] (#6291) 🚀
- feat: contador do ledger vira DERIVADO (base congelada + 1 por `- **rec**`) [C] (#7316) 🚀
- fix: deduplica a LC-08 — 80 reprises de merge, 0 recibos perdidos [C] (#7349) 🚀
- fix: repara o byte 0x08 na lápide do `mcp_token` — a LC-26 estava DENTRO da §5 [C] (#7592) 🚀

### memoria — 5 (+43 manutenção)
- fix: corrige números do doc do RAG + arma o detector do descasamento de `status` [C] (#4951) 🚀
- fix: errata do doc do RAG — o chunker NÃO roda e os 285 eram do fallback [C] (#4955) 🚀
- fix: session log de 02/09 ganha o vocabulário canônico do schema (#7303) 🚀
- fix: `## TL;DR` rotula o resumo que o session log de 02/09 já tinha (#7307) 🚀
- fix: restaura os 3 marcadores de fronteira-de-palavra que colapsaram em byte 0x08 [C] (#7360) 🚀

### mobile — 5 (+6 manutenção)
- feat: importa o app Expo Oimpresso Mobile para mobile/ (#8193) 🚀
- feat: copia integral do bundle de tokens do protótipo mobile [CL] (#8463) 🚀
- feat: shell /m do app das lojas — MobileShell, rotas, Início e Mais [CL] (#8465) 🚀
- revert: remove o shell /m e o bundle mobile — app volta às telas próprias [CL] (#8472) 🚀
- fix: protótipo design-v4 abre com o DS (pasta _ds local) [W+C] (#11913) 🚀

### producao-proto — 5
- feat: trocar o arquivo da arte aprovada, com versões (UC-PCV-11) (#10379) 🚀
- feat: apontamento sem internet guarda e envia depois (UC-PCV-23) (#10389) 🚀
- feat: aproveitamento de mídia calculado da mídia informada no apontamento (UC-PCV-26) (#10390) 🚀
- feat: trilhas em paralelo na linha do tempo (UC-PCV-13) (#10393) 🚀
- feat: estado vazio próprio de cada vista da Produção (#10396) 🚀

### sells/create — 5
- feat: paridade Edit — nota interna (staff_note) + assinatura recorrente (is_recurring) (#2239) 🚀
- feat: paridade Edit — endereço de cobrança (customer_secondary_address) (#2241) 🚀
- feat: paridade Edit — anexar documento à venda (sell_document upload) (#2244) 🚀
- feat: paridade Edit — desconto per-linha R$/% (line discount_type) (#2242) 🚀
- feat: paridade Edit — IMEI/serial inline por linha (imei_number) (#2243) 🚀

### session — 5 (+27 manutenção)
- fix: quote date no frontmatter (schema /date must be string) (#2351) 🚀
- fix: related_adrs como slugs (corrige gate session-log de #3009) (#3010) 🚀
- fix: authors=['C'] — fecha o gate session-log (fim da cadeia #3009/#3010) (#3011) 🚀
- fix: frontmatter do log de visreg usa date/topic — o gate acusou os 2 required [C] (#6648) 🚀
- fix: acrescenta `## TL;DR` — o check required exige seção no CORPO (#7354) 🚀

### vozdocliente — 5 (+4 manutenção)
- feat: cutover F5 da caixa — sai a Blade, a flag e o ?legacy=1 (#9977) 🚀
- feat: superadmin vê a caixa de todas as empresas [W] (#12238) 🚀
- fix: item do sidebar no grupo SISTEMA, como no protótipo [W] (#12246) · `DS` 🚀
- feat: chamado onda 1 — botão para todos e contrato AbrirChamado [W] (#12247) 🚀
- fix: chamado grava só o caminho da tela, sem query string [W+C] (#12996) 🚀

### audit — 4 (+3 manutenção)
- feat: worklist de auditoria paralela — harness read-only + GOLDEN-REFERENCE + consolidador (#2035) 🚀
- fix: corruptor-linter v2 honesto + meta-teste 2 lados (a medição do floor mentia ~48%) (#2749) 🚀
- fix: corruptor-linter v3 — dual-mode if(sqlite){drop} + correção doc (CONVERT→GUARD) (#2758) 🚀
- fix: `authh` NAO e typo — errata medida + reposicao no scaffold ComunicacaoVisual [C] (#6673) 🚀

### boleto — 4
- feat: desconto de pontualidade do cliente vai ao boleto e à baixa (P-086) (#10166) 🚀
- feat: BB por CNAB de ponta a ponta — remessa 240 real, PDF e retorno (P-157) (#10168) 🚀
- feat: juros e multa da carteira no boleto Inter e BB (Sabor Brasil item 4) (#10184) 🚀
- fix: nosso número CNAB sequencial por credencial e retorno sem ambiguidade (#10205) 🚀

### canon — 4 (+3 manutenção)
- fix: resolve marcadores de conflito commitados em 11 CHANGELOG/README [CC] (#3660) 🚀
- fix: PR-1 auditoria dos guias — corrige as podres do núcleo (CLAUDE.md + imports) [CC] (#4015) 🚀
- fix: PR-3 auditoria — banner HISTÓRICO no MANUAL + AGENTS corrige stack rejeitada [CC] (#4017) 🚀
- fix: PR-2 auditoria — HOW_TO_ASK troca 6 fantasmas por âncoras reais [CC] (#4016) 🚀

### cc-watcher — 4
- feat: redige segredo na fronteira de ingest — FP medido antes de armar (1/2: código) (#7403) 🚀
- fix: o --watch nunca observou nada em 141 dias — whats-active cego [C] (#7534) 🚀
- fix: o offset existia no state e nunca cortava — 89% dos POSTs eram re-envio (#7603) 🚀
- feat: poda entrada órfã do state — 501 de 1.385, e elas voltam todo dia (#7608) 🚀

### charter — 4 (+8 manutenção)
- fix: Financeiro/Fluxo related_adrs + last_validated válidos no schema (#2901) · `DS` 🚀
- fix: re-aponta ponteiros de protótipo órfãos pro SSOT cowork/ + esvazia allowlist (#3278) · `DS` 🚀
- fix: Configuracoes — label honesto + related_us declarada pelo próprio casos.md (#5037) · `DS` 🚀
- fix: Produto Create/Edit apontavam pro protótipo do ÍNDICE, não pro form [C] (#7545) · `DS` 🚀

### clinica — 4 (+1 manutenção)
- feat: clínica do profissional indicada pelo paciente (C4 · ADR 0474) (#11847) 🚀
- fix: ids de UC dentro do formato canônico [W+C] (#11858) 🚀
- fix: estado do conselho na Equipe, recusa que diz o horário e aviso no repasse [W+C] (#13522) 🚀
- feat: lote recolhido, livro de controlados e vacinas com geladeira [W+C] (#13602) 🚀

### design-coverage — 4
- fix: o `n/a` da âncora é decisão DATADA — 49 telas já têm fonte no espelho e ninguém re-perguntava [C] (#6297) 🚀
- feat: eixo PARIDADE protótipo↔produção — vínculo lido do charter, nunca adivinhado [C] (#6966) 🚀
- fix: `--json` para de gravar o baseline — e o teste que faltava cobre os modos que ESCREVEM [C] (#6981) 🚀
- fix: charter de COMPONENTE sai da conta de TELA [C] (#7144) 🚀

### design-memory — 4 (+5 manutenção)
- fix: ponteiros de proveniência mortos — 24 reapontados, 22 declarados ausentes, 6 charters Fiscal [C] (#5776) 🚀
- feat: ABSENT-LOCAL vira modo gateável — o espelho pegou TUDO? [C] (#5781) 🚀
- fix: 11 ponteiros de protótipo que ainda apontam pra fonte morta [C] (#6270) 🚀
- fix: check de design volta a verde no main [CC] (#10376) 🚀

### despesas — 4 (+1 manutenção)
- feat: lista de /expenses em React atrás de flag (US-MWART-015/016) [CL] (#9275) 🚀
- feat: drawer e ações da despesa na tela React (US-MWART-017) [CL] (#9276) · `DS` 🚀
- feat: Nova despesa na tela React pelo mesmo store (US-MWART-018, parte 1) [CL] (#9280) 🚀
- feat: categorias de despesa em React atrás da flag (US-MWART-018, parte 2) [CL] (#9344) 🚀

### ds-lint — 4
- feat: fecha eixo de cor por FORMA + no-os-btn [CC] (#4265) 🚀
- feat: ds/no-db-jargon-in-ui — barra jargão de banco no texto da UI (PR-C/3) (#4276) 🚀
- refactor: no-db-jargon-in-ui exclui <code>/<pre>/<kbd> + PaymentGateways usa <code> (#4278) 🚀
- feat: mensagem ds/* deriva o alvo do component-registry (6/13 regras) [C] (#5790) 🚀

### errors — 4
- feat: Fase 1 — régua de severidade na origem + cano do S0 (E-1) (#2939) 🚀
- feat: Fase 2 — dedup de erros + rate-limit por contador (E-2) (#2940) 🚀
- feat: Fase 2 — auto-resolução (retry/backoff/dead-letter) (E-3) (#2946) 🚀
- fix: ErrorReporter para de escrever em mcp_audit_log [C] (#7069) 🚀

### feat — 4
- feat: G6 — endpoint /cycle-active + cron lê dele (sem dispatch manual por cycle) (#3211) 🚀
- feat: skill /alinhar-tela + alinhamento de fidelidade do Cliente (instância #1) (#3221) 🚀
- feat: agent testador-de-maquinas + painel do sistema alcançável na interface (#5298) 🚀
- feat: lote único — CI, Reclamar, Dossiê do paciente, Fisioterapia e Associação [W+C] (#11824) 🚀

### linhacuidado — 4 (+1 manutenção)
- feat: lote 1 — plano, equipe por conselho e metas (US-LC-001/002/004 · ADR 0461) (#11706) 🚀
- fix: SCOPE com as entidades reais e menu no grupo SAÚDE (#11763) 🚀
- feat: profissionais em várias associações, conselho conferido e assinatura ICP-Brasil (C3 · ADR 0472) [W+C] (#11838) 🚀
- refactor: conta única do FIQR no LinhaCuidado; Fisio chama o serviço (ADR 0485 D3) (#11921) 🚀

### matriz — 4 (+153 manutenção)
- feat: painel do sistema gerado (system-map.mjs) — índice derivado anti-drift (#4150) 🚀
- feat: system-map gera COMECE-AQUI.md — onboarding que não apodrece (#4169) 🚀
- fix: system-map se mantém via auto-PR (commit-back direto era rejeitado por GH013) (#4177) 🚀
- fix: conserta os 2 gaps do canário (88/100) + regra pega path inline (#4176) 🚀

### recorrente — 4 (+1 manutenção)
- feat: contratos de tela dos 4 Index, derivados do alvo da A1 [CL] (#9252) 🚀
- design: corrige o protótipo de Cobrança Recorrente (auditoria f1–f6) [W+C] (#11241) 🚀
- fix: contrato cancelado, pagamento e preço do plano sem surpresa na mensalidade [W+C] (#13423) 🚀
- feat: contrato de mensalidade completo, desligado por empresa [W+C] (#13440) 🚀

### secrets — 4 (+5 manutenção)
- fix: drift é MUDANÇA DE ESTADO — os 2 alarmes eram falso-positivo [C] (#5242) 🚀
- fix: o drift de segredo vira issue visível em vez de morrer no log [C] (#5271) 🚀
- fix: errata da contagem de tokens — eram 3 vivos, não 5 (#7379) 🚀
- fix: o ignore do settings.local.json era por caminho EXATO — cópia com sufixo entrava no git (#7389) 🚀

### seguranca — 4
- feat: C7 fase 2 — devcontainer com egress default-deny (#4420) 🚀
- fix: fecha a defesa Tier 0 de dinheiro — furos do hook + gate de CI diff-only [C] (#4961) 🚀
- fix: remove credencial exposta dos 4 arquivos editaveis (#5188) 🚀
- fix: upload recusa extensão executável e public/uploads não executa PHP (#10863) 🚀

### staging — 4 (+1 manutenção)
- fix: deploy.sh força restart + optimize:clear (recarrega PHP) (#2145) 🚀
- feat: sentinela de frescor do checkout — heartbeat não-destrutivo [CC] (#4462) 🚀
- fix: o web passa a refletir o disco — opcache congelava bytecode do boot [C] (#7526) 🚀
- fix: a porta viva do CT 100 para de confiar em referência podre [C] (#7612) 🚀

### tier0 — 4 (+3 manutenção)
- feat: gate de isolamento multi-tenant no RENDER (L3) (#3268) 🚀
- feat: receptor do MultiTenantScopeChecker na lane required [C] (#5112) 🚀
- fix: papel de outro negócio deixa de ser editável via /roles/{id} [C] (#5962) 🚀
- fix: superadmin para de ver o Financeiro e o NFSe de TODAS as empresas [C] (#6335) 🚀

### visual-regression — 4 (+9 manutenção)
- fix: L5 serve --no-reload (respeita PHP_CLI_SERVER_WORKERS — medição estava DOA) (#3284) · `DS` 🚀
- diag: L5 curl probe TEMPORÁRIO (não mergear) — caça o CHROME_INTERSTITIAL (#3286) · `DS` 🚀
- fix: L5 mede de verdade — APP_URL alinhado ao serve + remove DIAG temp (#3287) · `DS` 🚀
- fix: gate cego em todo PR desde #3933 (mode step auto-ref) + L2 segue advisory com flake documentado [CC] (#4088) · `DS` 🚀

### voz-do-cliente — 4
- feat: módulo Voz do Cliente — canal de sinal dentro do login [C] (#4917) 🚀
- feat: comando pra habilitar o módulo num business [C] (#4931) 🚀
- feat: caixa em React atrás da flag useV2VozDoClienteCaixa (OFF) — modulos-faltantes 03 [CL] (#9160) 🚀
- feat: Chamados em fila com o chamado aberto ao lado [W+C] (#12987) 🚀

### brl-scan — 3
- fix: varrer a mensagem INTEIRA do commit, não só o assunto [C] (#6010) 🚀
- fix: os 2 steps de pipe saíam VERDES sem ter lido nada — pipefail + bite-test [C] (#7680) 🚀
- feat: isenta mobile/ref/ (referência de design do app) [CL] (#8470) 🚀

### casos-gate — 3 (+1 manutenção)
- fix: aceitar dígito no prefixo do UC-id (fecha truncamento UC-KBV2) (#4344) · `DS` 🚀
- fix: dívida HERDADA de main não reprova quem não causou [C] (#6047) · `DS` 🚀
- fix: o teto de prova não enxergava o describe() do vitest — 10 UCs acusados de inalcançáveis já eram colhidos [C] (#6314) · `DS` 🚀

### comissao — 3 (+2 manutenção)
- feat: comissão por regra da venda — vendedor, produto ou categoria; técnico da OS como papel (US-COMM-015) [W+C] (#9971) 🚀
- feat: a venda nasce com o % de comissão do cliente (P-156, parte 1) (#10187) 🚀
- feat: comissão do representante por parcela recebida (P-156, parte 2) (#10188) 🚀

### components — 3
- refactor: dominio single-modulo sai da global para Pages/<Mod>/_components (#2539) · `DS` 🚀
- refactor: shared/ vira FLAT — CHECK 3 no guard + MOVE shared/ponto → Pages/Ponto/_components (#2547) · `DS` 🚀
- refactor: renomeia colisoes de nome (FiscalModuleTopNav, KbCommandPalette) + aperta catraca reuse 25→21 (#2549) · `DS` 🚀

### core — 3 (+1 manutenção)
- perf: D-14 partial reload — only: + closures em telas admin/core [CC] (#3903) 🚀
- fix: /manage-modules executa ações de módulo por POST + CSRF quando o módulo aceita [CL] (#8363) 🚀
- fix: consultas do núcleo passam pelo escopo da empresa (#13370) 🚀

### design-system — 3 (+11 manutenção)
- feat: tokens semânticos de domínio DS v6 (frescor/kind/kpi-feature/vip/sla/canal) via DTCG — ADR 0310 (#3356) 🚀
- refactor: consolida frescor em --sla-* (escala temporal única) — ADR 0311 (#3366) 🚀
- feat: o mapa do kit DS vira máquina — 29 entradas no component-registry [C] (#6210) 🚀

### designsystem — 3 (+6 manutenção)
- feat: backlog.mjs + US-_DESIGNSYSTEM-014..018 (backlog de fixes da worklist) (#2036) 🚀
- fix: US-014 R9 <main> aninhado -> div (12 telas) + R3 scorer FP (#2039) 🚀
- fix: US-015 emoji -> lucide em 19 telas (AP6) [visivel - gate ADR 0114] (#2041) 🚀

### espelho — 3
- fix: direção não-medida, selftest do applier e o falso-positivo do squash [C] (#5859) 🚀
- fix: o detector passa a enxergar os .md do Cowork [C] (#6019) 🚀
- fix: a máquina mandava versionar .md por uma rota que o R1 reprova [C] (#6061) 🚀

### felipe — 3
- design: espelho do Felipe = pacote Produto Unificado V2, sem conteúdo repetido [F+C] (#7620) 🚀
- design: importa o zip V5 do PRODUTO UNIFICADO V2 pela ferramenta — os 5 pontos do Design conferidos [F+C] (#7673) 🚀
- design: última leitura do telasFelipe — Fabricação onda B, porteiro de 11 testes e Clientes com o DS [F+C] (#7944) 🚀

### fisio-prototipo — 3
- fix: pré-anamnese com sinal de alerta não dá XP nem promete leitura (f1) (#11333) 🚀
- fix: WhatsApp desligado até o consentimento, responsável legal e pedido de exclusão (f4) (#11337) 🚀
- fix: check-in com sinais de alerta e dor alta; crise sem canal inexistente (f2) (#11335) 🚀

### hrm — 3 (+11 manutenção)
- feat: presença web cede ao Ponto — thread 09 + aposenta 5 chaves de presença [C] (#7884) 🚀
- feat: turnos cedem ao Ponto — thread 12, emenda 2026-09-29 da ADR 0014 [C] (#8202) 🚀
- feat: sub-tela Metas de venda no menu do HRM [W+C] (#10529) 🚀

### otel — 3
- fix: provider compatível com SDK atual + Pest provando o boot (T1.b) (#2074) 🚀
- fix: session guard + uses(TestCase) nos Settings tests — RC-4+RC-5 SDD floor (#2711) 🚀
- fix: o zero-cost path do OtelHelper deixa de derrubar a operacao que mede [C] (#7517) 🚀

### patrimonio-proto — 3 (+1 manutenção)
- fix: revogação parcial devolve só a quantidade revogada (#10452) 🚀
- fix: dados do protótipo com pessoas fictícias (#10499) 🚀
- fix: tira do protótipo o que contraria decisão do [W] (#10500) 🚀

### pg — 3 (+1 manutenção)
- feat: liga por padrão o pagamento na venda quando a cobrança é paga (UC-PCLIB-08) (#12250) 🚀
- feat: o aviso do banco dá baixa sozinho, com o valor que o banco diz (UC-COB-13) (#12248) 🚀
- feat: boleto do título da venda pago deixa a venda paga, sem baixa dupla (UC-COB-14) (#12251) 🚀

### pr-critic — 3
- feat: lentes-diversas + medidor de precisão (fecha loop grade v3) [CC] (#4058) 🚀
- fix: o critic saía VERDE sem produzir crítica há um mês [C] (#5483) 🚀
- fix: não cortar o texto no meio de um emoji [M+C] (#9745) 🚀

### processo — 3 (+2 manutenção)
- fix: impedir falso fechamento na aplicação de Patrimônio [C] (#7063) 🚀
- fix: validar todos os playbooks e explicitar limites de cobertura [C] (#7071) 🚀
- feat: integrar evidências por fluxo na aplicação de protótipos [C] (#7135) 🚀

### product-catalogue — 3 (+1 manutenção)
- fix: copiar link só confirma depois do navegador [C] (#10691) 🚀
- fix: alinha o Catálogo QR ao protótipo medido [C] (#10699) 🚀
- fix: Catálogo QR anuncia o que muda, nomeia as cores e mostra que está gerando [C] (#10837) 🚀

### protocolo — 3 (+4 manutenção)
- fix: fonte puxada do Design System não tinha onde persistir (#5888) 🚀
- fix: payload nao cabe no transporte — guarda + bite-test + painel honesto [C] (#6003) 🚀
- fix: a intake da ponte (cowork-inbox) não existia no painel executável [C] (#6206) 🚀

### prototipo-planilhas — 3
- feat: rota planilhas-editor para o editor ter baseline [W+C] (#13081) 🚀
- feat: estados e acessibilidade da tela [W+C] (#13060) 🚀
- refactor: fonte e raio pelos tokens do DS [W+C] (#13663) 🚀

### reuse — 3
- refactor: dedup fmtRelative em @/Lib/datetime-br (gate reuse verde) (#2831) 🚀
- refactor: kb/Index reusa fmtRelative canônico de @/Lib/datetime-br (#2832) 🚀
- refactor: renomeia 2 locais fmtRelative divergentes (fmtLastUsed / fmtAgoNoDate) (#2835) 🚀

### roles — 3
- sec: catálogo FECHADO de permissões + o grupo de preço que sumia no create [C] (#5964) 🚀
- fix: excluir papel em uso passa a ser bloqueado, com a contagem [C] (#5971) 🚀
- feat: editor de papéis oferece variação, garantia e etiquetas [CL] (#8351) 🚀

### sec — 3
- fix: escopa Transaction por business_id no PurchaseController@update (IDOR cross-tenant em dinheiro) (#3236) 🚀
- fix: webhook Asaas exige auth (hash_equals) antes de creditar — fecha crédito por atacante (#3235) 🚀
- fix: US-FIN-061 — fecha TODOS os IDOR cross-tenant do AccountController (edit/update/destroy + re-pointing) (#3244) 🚀

### tenancy — 3
- feat: contexto de empresa explícito para os global scopes (ADR 0453, fase 1) (#10932) 🚀
- feat: escopos de empresa do Financeiro e da NFSe leem o contexto (ADR 0453, fase 2b) (#10951) 🚀
- feat: job com businessId roda com a empresa no contexto (ADR 0453, fase 2a) (#10950) 🚀

### terapiaocupacional — 3
- feat: lote 8 — prontuário COFFITO 415 assinado, WHODAS/Barthel/Lawton com gráfico e mapa CIF da seção funcional do laudo (US-TO-001/002/003 · ADR 0461) (#11743) 🚀
- feat: termo de telessaúde (619/2025) e diário de pacing no app; instrumentos travados até a licença (US-TO-004/005 · ADR 0461) (#11756) 🚀
- feat: tela da TO pelos portões do app do núcleo (ADR 0485 D4, etapa 3) (#11939) 🚀

### amendment — 2
- constitution: v1.2.0 — Artigo 4 ganha LGPD Art. 20 + reconcilia charter_adr 0079→0094 [W][CC] (#5459) 🚀
- constitution: v1.3.0 — append-only de ADR admite exceção por label (ADR 0377) [W] (#5644) 🚀

### assinaturas — 2
- fix: o que o percurso na empresa de demonstração mostrou (#13484) 🚀
- fix: data, preço e aprovação iguais aos da fatura (#13495) 🚀

### backlog — 2 (+2 manutenção)
- feat: materializa 22 US plano-perdido (batch 2026-06-20) (#3090) 🚀
- feat: US-FIN-060 (boleto-OCR 403) + US-WA-318 (DNS mídia 48k) — A1/A2 do sweep (#3171) 🚀

### catalogo-qr — 2 (+1 manutenção)
- feat: tela Catálogo QR em React — modulos-faltantes thread 04 [CL] (#9103) 🚀
- feat: tela React atrás da chave mwart.product_catalogue_qr, desligada [CL] (#9166) 🚀

### chamados — 2
- feat: a Forja vira Chamados, com aceitar, fechar e seis abas [W+C] (#12994) 🚀
- feat: Chamados, Equipe e Manutenção separados, com resposta a quem relatou [W+C] (#13314) 🚀

### charters — 2 (+9 manutenção)
- fix: conforma frontmatter dos 9 charters incompletos ao charter.schema.json — SDD Semana-0 Charters (#2664) · `DS` 🚀
- feat: related_us canônico + lint + migra 3 legacy (P14) (#3157) · `DS` 🚀

### clientes — 2 (+2 manutenção)
- fix: nome do cliente e valor da compra numa linha só [W+C] (#13273) 🚀
- fix: saldo do extrato guarda o milhar e o mapa abre sem carregar todos [W+C] (#13288) 🚀

### config — 2
- fix: o fuso padrão deixa de ser Europe/London (e o exemplo, Asia/Kolkata) [C] (#5959) 🚀
- feat: listas dos módulos em React — Fontes, Estágios, Departamentos e Cargos [F+C] (#11572) 🚀

### consulta-os — 2 (+1 manutenção)
- feat: portal do cliente lê as OS reais do Repair — US-CONSULTA-001 (thread 04) [CL] (#8576) 🚀
- fix: charter declara related_us US-CONSULTA-001 (follow-up #8576) [CL] (#8610) 🚀

### contato — 2
- fix: escapa campos do endereço formatado do contato (#10921) 🚀
- feat: comando para ajustar o saldo de Adiantamento com prévia e trava [W+C] (#11969) 🚀

### contatos — 2
- fix: estoque por fornecedor e pagamentos antigos conferem empresa e permissão (#11126) 🚀
- fix: celular, CPF/CNPJ e desconto em português nas telas antigas [W+C] (#13638) 🚀

### cutover — 2 (+1 manutenção)
- feat: liga as telas React prontas — decisão [W] 13/10 [CL] (#9192) 🚀
- feat: C2 liga Lista de POS, Remessas e Devoluções no biz=1 [CL] (#9426) 🚀

### descontos — 2
- feat: separa ver x editar e grava pelo FormRequest — thread 04, PR 1 de 2 [CL] (#8514) 🚀
- feat: tela Descontos em React — Discount/Index, thread 04 PR 2 de 2 [CL] (#8517) 🚀

### design-map — 2 (+2 manutenção)
- feat: map da grade tam×cor — e os 2 bloqueantes "G" do gap já estavam entregues [C] (#6192) 🚀
- fix: map do Financeiro STALE — `--atualizar` sozinho ia benzer âncora deslocada em até +193 linhas [C] (#6191) 🚀

### direitos — 2
- feat: lote D1 — módulo Direitos: guia e checklist gratuitos, dossiê, gerador de documentos, simulador LC 142 e prazos (US-DIREITOS-001..007 · ADR 0461) (#11750) 🚀
- feat: documentos preenchidos com o cadastro, relatório à perícia e PDF [W+C] (#11804) 🚀

### envio — 2 (+5 manutenção)
- feat: trava do envio automático a cliente, ligada por padrão [W+C] (#13319) 🚀
- fix: teste da trava volta ao verde no main e o motivo aparece em português [W+C] (#13331) 🚀

### etiquetas — 2
- feat: tela de etiquetas aceita vários produtos de uma vez (product_ids) [F+C] (#9133) 🚀
- refactor: apaga a tela Blade de etiquetas — cutover [C] (#10069) 🚀

### foundation-ratchet — 2
- feat: a quarentena de LANE passa a ter catraca — 42 entradas que nada contava [C] (#7508) 🚀
- fix: o --write parava de apagar as chaves irmas do baseline [C] (#7535) 🚀

### freshness — 2
- feat: `--compare-bundle` — o ledger passa a aceitar o bundle v2 como evidência [C] (#6997) 🚀
- fix: o envelope do bundle sai do live-only — 44 dos 74 eram o transporte [C] (#7181) 🚀

### gates — 2 (+2 manutenção)
- fix: 4 gates diziam "você regrediu" quando NÃO tinham medido nada [C] (#6021) 🚀
- fix: detect-ui-drift e design-spec passam a enxergar as telas do módulo dono [C] (#6626) 🚀

### gateways — 2
- fix: gavetas e janelas de Formas de pagamento usam os componentes do DS [W+C] (#13248) 🚀
- fix: aba Webhook mostra o endereço real do banco, copia e grava o segredo [W+C] (#13254) 🚀

### gh — 2
- feat: safe-merge.sh — merge de PR à prova de desync headRefOid + disciplina Claude (#3768) 🚀
- fix: safe-merge post-check MSYS-safe (ls-tree) — dogfood pegou falso-positivo (#3769) 🚀

### governance-eval — 2
- feat: prompt-injection-corpus — 1º red-team do agente (advisory) (#4070) 🚀
- fix: corpus invoca hooks .mjs (não .ps1) — backstop volta a 6/6 (#4076) 🚀

### governance-proto — 2 (+1 manutenção)
- fix: dados fictícios sem cliente piloto, ADR real, Horizon nem dual-brain [CC] (#11194) 🚀
- feat: estados de vazio, erro, sem permissão e desfazer na política [CC] (#11244) 🚀

### hook — 2
- fix: endurece R10 — falso-positivo merge, ancora publish, cobre PowerShell (#3065) 🚀
- fix: design-agente-ativa aponta pra máquina de comparação, e reconhece divergência [C] (#5941) 🚀

### inertia — 2
- fix: casing de pages.paths (js/pages → js/Pages) [CC] (#3562) 🚀
- fix: o inertia.css entra uma vez só nas telas Inertia [C] (#10375) 🚀

### lint — 2 (+2 manutenção)
- fix: remove 28 unused eslint-disable directives + refresh baseline (F6) (#2326) 🚀
- fix: desliga no-undef em TS (falso-positivo) — baseline 1202→1073 (F6) (#2327) 🚀

### menus — 2
- feat: liga telas do CRM e abre abas em Compras, CRM e Assistência [F+C] (#11569) 🚀
- feat: abas Modelo de proposta, Marketplace B2B e Fontes e estágios no CRM; Departamentos e Cargos no RH [M+C] (#11637) 🚀

### onda-7 — 2 (+1 manutenção)
- feat: 1ª medição de RUNTIME da paridade — 3 telas, e 2 divergências reais verificadas [C] (#7003) 🚀
- feat: mede as 4 telas restantes — 1 medida, 1 falso-positivo, 2 sem lado design [C] (#7006) 🚀

### perfil — 2
- feat: tela Meu Perfil em Inertia (MWART · rota nova /perfil) (#3335) 🚀
- fix: header em largura total, abas canon, e-mail, idioma e remover foto (#11185) 🚀

### phpstan — 2 (+5 manutenção)
- fix: conserta 9 erros level-5 vazados pra main + encolhe baseline (Gov + Brief + Jana) (#1961) 🚀
- fix: remove 6 checagens redundantes (destrava ratchet do main) (#2229) 🚀

### plataforma — 2
- fix: a operadora sai de todos os números do Painel [W+C] (#12951) 🚀
- feat: telas antigas do site e do Office Impresso saem [W+C] (#12980) 🚀

### project-mgmt — 2 (+1 manutenção)
- feat: Forja PR-5a — Triagem/Analista (dossiê + aprovar/rejeitar/fundir) (#2829) 🚀
- perf: D-14 partial reload — only: + closure Activity [CC] (#3896) 🚀

### proposta — 2
- proposta: Protocolo v2 (colapso) — aprovado por [W] (artefato pra ratificação) (#2871) 🚀
- proposta: Protocolo v2 · Onda A — memória git=SSOT + carve-out de segurança (decisão [W]) (#2874) 🚀

### proto-baseline — 2
- fix: --gerar recusa rota fantasma + nudge para de morrer por case [CC] (#4422) 🚀
- feat: cobertura 3→10 telas ancoráveis [CC] (#4424) 🚀

### prototipo-produto — 2
- feat: uma rota prod-* por Page viva de Produto (thread 00) [CL] (#8891) 🚀
- feat: decisões do [F] de 26/10 na consulta de produtos (protótipo + documentos) (#9925) 🚀

### proveniencia — 2 (+2 manutenção)
- feat: PR-2 — `--map` gera o mapa protótipo→prod (mata o SYNC_LOG manual) (#2976) 🚀
- feat: PR-4 bundle-lint — esteira ≠ armazém (régua 6) + apaga resíduo (#2978) 🚀

### psicologia — 2
- feat: lote 3 — registro privado com sigilo, evolução para a equipe e prontuário CFP 001/2009 (US-PSI-001/002/003 · ADR 0461) (#11720) 🚀
- fix: nome do paciente pela porta do LinhaCuidado, sem importar o Fisio [M+C] (#11782) 🚀

### quarentena — 2 (+2 manutenção)
- fix: Onda23OcrBoletoTest VOLTA pra quarentena — flake por ordem (403) (#5217) 🚀
- fix: o detector de dano da union era CEGO ao caso de edicao [C] (#7543) 🚀

### restaurant — 2
- fix: Mesas escondia o botão de quem TINHA a permissão — a classe B era classe A [C] (#5362) 🚀
- fix: tabela de modificadores usava `restaurant.view`, que não existe (#5365) 🚀

### revert — 2
- revert: PR2 endereço na venda (#2104) — incidente regressão cliente pós-merge (#2107) 🚀
- revert: remove coverage.yml (Brick B) — duplicava #3150 (#3184) 🚀

### rules — 2 (+4 manutenção)
- fix: pages.md para de narrar o estado do hook mwart em tempo presente [C] (#5696) 🚀
- perf: README de .claude/rules sai do boot (P7) [C] (#12178) 🚀

### scope — 2 (+1 manutenção)
- fix: not_contains roteava 11x pra Modules/ADS removido — 2 negavam o próprio módulo [C] (#5525) 🚀
- fix: 5 contains[] sem lastro + conserta o índice cego que acusava código real [C] (#5530) 🚀

### skill — 2 (+5 manutenção)
- fix: encerrar-sessao — template de frontmatter de handoff conforme schema (#3467) 🚀
- fix: passo 3.1 — o índice de handoff é por CHEGADA, não cronológico (errata) [C] (#5662) 🚀

### taskregistry — 2
- fix: 17 US entregues destravam o forward-close — faltava o blockquote `status:` (ADR 0337) [C] (#4944) 🚀
- feat: forward-close segue a ADR 0355 + resgata a errata 0356 que ficou órfã [C] (#4970) 🚀

### testes — 2
- fix: UserFactory com sufixo aleatório no username — acaba o flaky de users_username_unique [CL] (#9028) 🚀
- fix: main volta ao verde nas Verticais e na checagem de tipos [W+C] (#13311) 🚀

### ui-lint — 2
- feat: R7 barra bundle CSS de módulo alheio em dashboard — PT-04 lei→catraca (#4582) 🚀
- fix: o skip de comentário não reconhecia a forma do JSX — documentar a cor proibida ERA a violação [C] (#6415) 🚀

### usabilidade — 2 (+5 manutenção)
- feat: medir o uso real das tarefas principais em produção (#12052) 🚀
- feat: seis jornadas entre telas de Vendas, Produção e Serviços em nota 10, com isolamento entre empresas corrigido (#12933) 🚀

### agenda — 1
- fix: vigia não cobra rotina nova por horário anterior à estreia [M+C] (#13336) 🚀

### alvo — 1
- fix: medidor espera a fila de carga do protótipo fechar (até 60 s) [F+C] (#9479) 🚀

### anotacoes — 1
- fix: anotações e documentos conferem permissão e respeitam a privada (#11127) 🚀

### app-api — 1 (+1 manutenção)
- refactor: rotas e contrato do app em um arquivo por área/tela [CL] (#8612) 🚀

### app-links — 1
- fix: assetlinks.json com um dono só (Ponto) + teste do /modulos com 14 chaves (#12032) 🚀

### atendimento,fiscal — 1
- feat: conversa ligada ao cliente pelo telefone + checagem da NF-e para a migração (#12843) 🚀

### atendimento,whatsapp — 1
- perf: D-14 partial reload — only: nos filtros [CC] (#3899) 🚀

### barcodes — 1
- fix: editar, excluir e tornar padrão alcançavam etiqueta de outro negócio — thread sistema 04 [CL] (#8924) 🚀

### busca — 1
- fix: produto da venda e lista de clientes casam cada palavra em separado [F] (#10833) 🚀

### business — 1
- fix: cadastro de filial parava com erro genérico quando faltava esquema/layout de fatura (#2441) 🚀

### cadastros — 1
- refactor: cutover Blade criar/editar — Grupos de cliente e Comissionados (#9947) 🚀

### canary — 1
- feat: camada determinística de paths + nota do juiz marcada como ruidosa (#4181) 🚀

### cash-register — 1
- fix: escopar business_id no fechar-caixa e getRegisterDetails (Tier 0) (#2708) 🚀

### casos-guard — 1
- fix: regex enxerga UC-IMP/UC-FORJA (35 UCs invisiveis ao gate) + rebaseline honesto (#3250) · `DS` 🚀

### claude-md — 1
- perf: how-trabalhar sai do @import, fica resumo (P4) [C] (#12182) 🚀

### cliente,vendas — 1
- fix: cliente novo abre em PF e venda nasce no dia certo (#12361) 🚀

### cms,crm,forja — 1
- fix: contato do site chega ao funil e relatório do motor sem ganho inventado [W+C] (#13517) 🚀

### comissionado — 1
- fix: excluir agente com venda vinculada passa a ser bloqueado [C] (#5970) 🚀

### comissionados — 1 (+1 manutenção)
- feat: tela Comissionados em React — Comissionados/Index [CL] (#8817) 🚀

### comissoes — 1
- feat: relatório de comissão por vendedor em Inertia (resumo) — thread 02 [CL] (#8877) 🚀

### contrato-tela — 1 (+1 manutenção)
- fix: re-aponta fonte CaixaUnificada pro SSOT cowork/ (CI verde) (#3273) 🚀

### cowork — 1 (+28 manutenção)
- feat: carteiro do 1º hop — bin/cowork-postman.sh (ADR 0283/0285) (#2935) · `DS` 🚀

### cowork-mirror — 1 (+1 manutenção)
- fix: rodada PONTUAL não apaga a devolutiva de outra rodada [C] (#6992) 🚀

### csrf — 1
- fix: webhooks de banco recebiam 419 — exceção por prefixo exato [W+C] (#10475) 🚀

### custo — 1
- fix: claude-opus-5 não tinha preço — toda medição de dinheiro era null [C] (#5485) 🚀

### cv — 1
- feat: a Jana preenche a quantidade e as medidas de uma peça do orçamento (#12601) 🚀

### datas — 1
- fix: telas usam a data de hoje depois das 21h, em 11 módulos [F+C] (#12934) 🚀

### datatable — 1
- feat: anatomia "grid" do DataGrid do DS + seleção por caixinha [M+C] (#8579) 🚀

### deps — 1 (+4 manutenção)
- fix: remove ajv/ajv-formats acidentais (quebrava npm ci / Vite build no main) (#2398) 🚀

### design-alvos — 1
- feat: alvos de Repair nas rotas rep-* próprias (thread A1) [CL] (#8530) 🚀

### design-docs — 1 (+2 manutenção)
- fix: ponteiro do F1 do trio CMS/Connector aponta subpasta que nao existe [C] (#7143) 🚀

### design-lock — 1 (+1 manutenção)
- feat: dono por usuário (W/F/M/L) em cada tela travada [W+C] (#8061) 🚀

### design-smoke — 1
- fix: espera a tela montar antes de exigir a fonte + role Admin#{biz} [C] (#6925) 🚀

### despesas,restaurante — 1
- fix: nomes de componente sem duplicar [CL] (#9342) 🚀

### detectar-telas — 1
- fix: o enumerador via só `*-page.jsx` — 49 telas com âncora legítima eram invisíveis [C] (#7012) 🚀

### devcontainer — 1
- fix: firewall segue com aviso quando o /meta do GitHub falha [F+C] (#11375) 🚀

### ds-prototipo — 1
- fix: caixinha do DataGrid é o Checkbox do DS e a StatusBadge é suave com ponto (D1, D2) [W+C] (#11508) 🚀

### dxt — 1
- perf: cache de tools/list no bridge — o Desktop pede a MESMA lista 3× [C] (#5707) 🚀

### e2e — 1 (+15 manutenção)
- fix: destrava e2e-gate — UC-S11 após UC-S01 (hotfix do merge stale do #3501) [CC] (#3506) 🚀

### e2e,governance — 1
- feat: nota de usabilidade por tarefa medida e acompanhada automaticamente (#12048) 🚀

### educacaofisica — 1
- feat: lote 7 — passagem da fisio, plano assinado CREF/CONFEF 542 e motor de dose (US-EF-001/002/003 · ADR 0461) (#11742) 🚀

### empresa — 1
- feat: rotina que move os dados de uma empresa do grupo para outra, desligada [W+C] (#13470) 🚀

### empresa de software — 1
- feat: vendas, suporte, desenvolvimento e gestão completos, desligados por empresa [W+C] (#13429) 🚀

### essenciais — 1 (+1 manutenção)
- feat: contratos das 5 Index derivados do alvo — thread 03 [CL] (#9225) 🚀

### estoque,compras — 1
- feat: usabilidade das listas e formulários de Estoque e Compras (#12029) 🚀

### eval — 1 (+2 manutenção)
- fix: recall-golden — tira 4 ADRs vivas (supersede parcial) de violations (#3511) 🚀

### featureflag — 1
- fix: GrowthBook vazio/down cai no fallback (tela de venda revertia pro Blade) (#2220) 🚀

### fidelidade — 1
- feat: style-fingerprint v2 — tema-cockpit + região + ícones + claro-no-dark [CC] (#4093) 🚀

### fila — 1 (+3 manutenção)
- revert: desfaz o estrago do #8825 — restaura #8813, #8836 e 7 recibos [CL] (#8858) 🚀

### financeiro,cliente — 1
- feat: "Receber" leva o título ao Unificado e "Novo cliente" lembra PF/PJ [W+C] (#12043) 🚀

### financeiro,comvis — 1
- fix: conta só com o nome já recebe; ficha com quantidade e endereço com número (#13398) 🚀

### financeiro,superadmin — 1
- fix: guarda dos listeners de pagamento por dispatcher [C] (#11038) 🚀

### fiscal-ux — 1
- feat: confirmações e erros das telas fiscais no padrão do DS (#12031) 🚀

### fisio,nfse — 1
- feat: lote do Receita Saúde, classificação RTC da NFS-e na tela e atendimento domiciliar (lote C) (#11677) 🚀

### fisio,saude — 1
- fix: hora da agenda no fuso da clínica, avaliação e ficha se completam, sem acesso em português [W+C] (#13462) 🚀

### form-shim — 1
- fix: adiciona Form::url() que o partial follow_us do Cms chamava [C] (#7936) 🚀

### foundations — 1
- feat: §TEMPERO na fundação — sombras/ease/atmosfera + atmosfera no shell (FA-1) (#2569) 🚀

### fsm,oficina — 1
- fix: main volta a passar na lane de Vendas depois do #12049 [W+C] (#12072) 🚀

### fuso — 1
- fix: o fuso de um negócio para de vazar para o resto do job [C] (#5960) 🚀

### g4 — 1
- feat: detect-handoff — detector-em-lote (diff cowork/ → chip por tela) (#3265) 🚀

### gate — 1
- feat: scheme ratchet — oráculo de conteúdo parcela 2 (anti href/scheme cru em .tsx) (#2931) 🚀

### gerar-contrato — 1
- fix: emitir o id de tela que o consumidor casa, sem a rota [C] (#7502) 🚀

### gerente — 1
- gerente: aprovação pelo código no WhatsApp, conferência para o financeiro e semana da gráfica medida (#12354) 🚀

### growthbook — 1
- fix: default do host admin deriva de GROWTHBOOK_API_HOST (evita 404 do frontend) (#2108) 🚀

### guia — 1 (+5 manutenção)
- fix: B8.2 dizia 91 hooks — 42 daqueles são os testes dos hooks (#5832) 🚀

### hrm,oficina — 1
- feat: abas do módulo no topo das telas, com as listas atuais do sidebar [W+C] (#10561) · `DS` 🚀

### i18n — 1
- fix: 3 módulos só tinham `pt-BR` e o app roda em `pt` — chaves saíam cruas na tela [C] (#6307) 🚀

### ia — 1
- fix: flags da camada de IA saem de env() para config/ — eram inoperantes em prod (#4977) 🚀

### impostos — 1
- fix: grupo de impostos só aceita alíquota da própria empresa e confere permissão [CL] (#9070) 🚀

### inventario — 1
- fix: o gerador varria o DISCO e indexava artefato que o git IGNORA [C] (#7542) 🚀

### invoice-schemes — 1
- fix: editar, excluir e tornar padrão alcançavam esquema de fatura de outro negócio — thread sistema 05 [CL] (#8979) 🚀

### jana-pest — 1
- refactor: lane vira árvore-menos-quarentena — e ela não move um teste [C] (#7529) 🚀

### jana,acesso — 1
- fix: a Jana avisa quando não consegue responder; leitura do suporte sai com o nome dele (#13527) 🚀

### jana,fluxos — 1
- feat: 100 respostas de IA por mês sem o Pro, casos da oficina no catálogo e 54 consertos das demonstrações [W+C] (#13402) · `DS` 🚀

### jana,forja — 1
- fix: abas da Jana voltam e o dono acha as Decisões do dia (#12372) 🚀

### js — 1
- refactor: paga 20 erros de tipo — import morto fora do raio do casos-gate [C] (#6214) · `DS` 🚀

### juridico,associacoes — 1
- feat: AdvPerícia J2 e telas da associação em produção (#11910) 🚀

### kernel — 1
- fix: re-comenta cron distiller — disparava diário sem gate de skim, com write-loss total (Passo 0 P11) [CC] (#3545) 🚀

### lang — 1
- fix: corrige textos errados do cadastro de produto em PT [F+C] (#9477) 🚀

### layout — 1
- fix: destrava o ratchet ADR 0253 no main (drawers de #2821/#2824) (#2834) 🚀

### ledger — 1 (+21 manutenção)
- fix: o recibo do SHELL afirmava entrega que eu mesmo revertí [C] (#6130) 🚀

### linha-cuidado — 1
- fix: Dossiê do paciente dava 500 (dossie_visto no log) [W+C] (#11845) 🚀

### linhacuidado,medicina — 1
- feat: lote das US todo da linha de cuidado e do médico [W+C] (#12107) 🚀

### loja, vendas — 1
- feat: a tela de venda abre sem internet, e o operador escolhe os campos da busca [W+C] (#13526) 🚀

### main — 1
- fix: RESTAURA codebase apagado pelo squash do #2413 🚨 (#2415) 🚀

### mcp-deploy — 1
- fix: self-update.sh +x + recreate por SHA-do-container (root cause do código-velho) (#3013) 🚀

### medicina — 1
- feat: lote 2 — prontuário SOAP com CID-10, escores calculados e permissões por CRM (US-MED-001/003/005 · ADR 0461) (#11721) 🚀

### memcofre — 1 (+1 manutenção)
- fix: corrige chamadas /docs → /memcofre (404) [CC] (#4148) 🚀

### memcofre,nfse — 1
- perf: D-14 partial reload — only: nas listagens [CC] (#3902) 🚀

### memory-health — 1
- feat: Check L — ADR vivo-mas-proposto (integridade proposto×realizado) (#3127) 🚀

### memory-schema-gate — 1
- fix: try/catch matter() + conserta charters que crashavam o gate (#2902) 🚀

### memory-schemas — 1
- refactor: roteamento arquivo→schema vira fonte única (familias.json) [C] (#5567) 🚀

### migracao,cliente — 1
- fix: repetir a carga do Delphi não erra dado, e o cliente novo aparece com nome na lista [W+C] (#13496) 🚀

### modules — 1 (+1 manutenção)
- fix: registra os 2 health commands orfaos + faz o teste de registro morder [CC] (#4968) 🚀

### modulos-faltantes — 1 (+1 manutenção)
- feat: contratos comunicacao-visual e suporte-log — thread 01 [CL] (#9269) 🚀

### motor — 1
- fix: redator e trabalho longo usam gpt-6-luna, sem temperatura (#12467) 🚀

### multi-tenant — 1 (+1 manutenção)
- fix: recalibra guard business_id + ativa no CI (Tier 0) (#2121) 🚀

### mwart — 1 (+7 manutenção)
- feat: porta GrowthBook por empresa e ?classico no Pedido de venda e no Repair [CC] (#12699) 🚀

### nightly — 1
- fix: harness builda o bundle Inertia antes dos shards [C] (#6174) 🚀

### notification — 1
- fix: modelo de notificação busca contato e venda só da empresa da sessão (#10905) 🚀

### nutricao — 1
- feat: lote 4 — prontuário CFN 594, antropometria e só CRN escreve (US-NUT-001/002/005 · ADR 0461) (#11719) 🚀

### oficina,comunicacao-visual — 1
- feat: a conclusão da OS passa pelo fluxo de etapas (#12049) 🚀

### oficina,repair,consulta-os — 1
- feat: usabilidade das telas do cliente + regrade (#12028) 🚀

### onboarding — 1
- feat: primeiros passos da empresa nova, atrás de flag (US-SUPER-012 parcial) (#10004) 🚀

### onda — 1
- fix: modo thread monta o caminho certo e indice ausente vira PARAR [CC] (#7739) 🚀

### pageheader — 1 (+1 manutenção)
- feat: h1 com peso 600 e tracking -0.015em por padrão [C] (#7857) · `DS` 🚀

### payments — 1
- refactor: remove os 3 gates `hms.*` — módulo não existe, permissão nunca existiu [C] (#5366) 🚀

### pcp — 1
- feat: colunas da composição única, etapa 1 da ADR 0448 [F+C] (#11119) 🚀

### pesquisa — 1
- pesquisa: dá pra reproduzir fiel o protótipo? + o applier passa a dizer o que não verifica (#6137) 🚀

### pessoas — 1
- refactor: saldo e ticket médio num dono só — aba IA e app do mesmo serviço [CL] (#8522) 🚀

### pii-scan — 1
- fix: protótipo inteiro fora do scan, não só cowork/ [W-pedido] [C] (#6215) 🚀

### plataforma-saude — 1
- fix: fronteira pelo dono nos acoplamentos da catraca (D5 · ADR 0485) (#11922) 🚀

### ponto,essentials — 1
- fix: corrige 5 afirmações velhas achadas no #8195 [CL] (#8196) 🚀

### produto,fabricacao — 1
- feat: Garantias com Excluir, Preços nos grupos, Insumos e filtros renomeados [F+C] (#11633) 🚀

### produto,vendas — 1
- fix: edição em massa grava só o que a pessoa mexeu; nome certo na lista de remessas [W+C] (#13466) 🚀

### projectmgmt — 1 (+1 manutenção)
- refactor: conformance DS — ds/* 10→0 (status token + rounded-lg + checkbox DS) [CC] (#3404) 🚀

### prototipo-cliente — 1
- feat: puxa as 7 Pages vivas de Cliente para o protótipo (thread 00) [CL] (#8911) 🚀

### prototipo-essenciais — 1
- feat: uma rota ess-* por Page viva de Essentials (thread 00) [CL] (#8895) 🚀

### prototipo-estoque — 1
- feat: uma rota est-* por Page viva de Estoque (thread 00) [CL] (#8905) 🚀

### prototipo-recorrente — 1
- feat: uma rota por Index viva de Cobrança Recorrente (thread 00) [CL] (#8913) 🚀

### prototipo-repair — 1
- feat: uma rota rep-* por Page viva de Repair (thread 00) [CL] (#8528) 🚀

### prototipo-vendas — 1
- feat: uma rota venda-* por Page viva de Vendas (thread 00) [CL] (#8912) 🚀

### prototipo+governance — 1
- fix: máquina de âncora Financeiro — mangle MSYS + âncoras/US/sinais de prod [CC] (#3615) 🚀

### queue — 1
- fix: worker gated pras 6 filas órfãs + jobs:purge-represados (48k jobs represados) [CC] (#3609) 🚀

### quotations — 1
- feat: orçamento copiado guarda a origem e a lista mostra (P-037) (#10182) 🚀

### rb — 1
- fix: sync bancario declara o bypass de scope — e os testes que provam isso saem do escuro [C] (#5711) 🚀

### recibos-ci — 1
- fix: errata do #7507 — comentario nao e run-set, e 7 dos 16 alvos eram inalcancaveis [C] (#7509) 🚀

### recurring — 1
- feat: assinatura sem plano fatura pelo valor negociado (UC-RBSUB-05) (#9606) 🚀

### refactor — 1
- refactor: separar Cliente (cadastro) do CRM (pipeline) + ligar a máquina + plano de depreciação (#3222) 🚀

### reference — 1 (+2 manutenção)
- fix: corrige 3 fatos stale (MCP no CT100, Baileys OUT, Reverb→Centrifugo) (#2380) 🚀

### repair,officeimpresso — 1
- fix: DeviceModels e Logs saem do skeleton — ramo DataTables não captura visita Inertia [C] (#7780) 🚀

### report — 1
- fix: percentual de comissão só de vendedor do negócio da sessão (Tier 0) [CL] (#8884) 🚀

### roadmap — 1 (+6 manutenção)
- fix: project: COPI nos 3 SPECs — destrava cycle_id (fecha furo #6 do pipeline) (#3166) 🚀

### routes — 1 (+2 manutenção)
- fix: /memcofre/modulos/{x} devolve 404 em vez de 301 para um 404 (#7318) 🚀

### routing — 1
- fix: módulo não polui root controller namespace global (fecha 500 da devolução) [CC] (#3488) 🚀

### sales-order — 1
- feat: Pedido de venda vira Page React (SalesOrder/Index) [CL] (#8486) 🚀

### saude, associacoes, juridico — 1
- fix: equipe da clínica pelo pacote, conflito que vê todo cliente e IA sem resposta (#13501) 🚀

### saude,associacoes,juridico — 1
- fix: funções prontas para ligar, equipe com quem já tem login e data da tarefa automática [W+C] (#13481) 🚀

### saude,juridico — 1
- fix: testes da Fisio na lane, fila do OCR e só leitura do escritório (#12131) 🚀

### schedule — 1
- fix: worker da fila rb_webhooks do RecurringBilling (#11230) 🚀

### scope-guard — 1
- feat: direção contains→árvore ("declarado mas ausente") — advisory [C] (#5527) 🚀

### scorecard — 1 (+11 manutenção)
- fix: n_quarantine era cega a era-sqlite — 25 medidos, 252 reais [BASELINE-ABSORB] (#5853) 🚀

### sec5-derive — 1
- fix: o derivado descartava a proibição e me deixou refazer análise já decidida [C] (#6328) 🚀

### security — 1
- fix: guard de rotas de teste vira ALLOWLIST fail-closed — bypass de auth vivo em prod [C] (#6288) 🚀

### seeders — 1
- security: guard isProduction nos 6 seeders com senha publica (repo aberto) [CC] (#4333) 🚀

### sells,compras,superadmin — 1
- fix: o que passou pelo Financeiro conta como pago em toda tela, e empresa nova nasce em português (#13460) 🚀

### sells,financeiro — 1
- feat: tema escuro da paleta --vd-* nos dois bundles verbatim [C] (#6721) 🚀

### sells,oficina-auto,comunicacao-visual — 1
- feat: turno do caixa conta a venda da tela e mais três regras (#13378) 🚀

### sells/edit — 1
- fix: pré-fill lê aliases flat reais — corrige "venda em branco" (incidente ROTA LIVRE) (#2501) 🚀

### servicosocial — 1
- feat: lote 5 — laudo biopsicossocial conjunto em seções, sigilo CFESS e estudo/parecer social (US-SS-001/002/003 · ADR 0461) (#11725) 🚀

### servicosocial,direitos — 1
- feat: lembretes, exportação do dossiê, encaminhamentos e ficha CadÚnico (US-DIREITOS-008/009, US-SS-004/005) (#12104) 🚀

### sessions — 1 (+40 manutenção)
- fix: quota o date do session log SDD (#4762) 🚀

### settings — 1
- refactor: cor de status crua -> token semantico DS (8 -> 0) [CC] (#3400) 🚀

### sistema — 1 (+5 manutenção)
- fix: ativa as três Configurações conforme D-CFG-LIGAR (#9112) 🚀

### smoke — 1 (+3 manutenção)
- feat: harness de aceitação do veredito-ledger (`npm run smoke:veredito`) (#3001) 🚀

### spec — 1 (+7 manutenção)
- fix: renumera colisões reais de id US (RecurringBilling 9×001, SELL-010 dup) (#3121) 🚀

### srs — 1 (+6 manutenção)
- fix: tela branca em /memcofre/memoria — \R sem /u partia o UTF-8 [C] (#5030) 🚀

### store-assets — 1
- feat: ícone, splash, banner do Play e rascunhos de texto/privacidade do app oimpresso (ERP + ponto) (#8425) 🚀

### suprimentos — 1
- feat: validade do preparo com etiqueta e consumo real contra a receita [W+C] (#13605) 🚀

### tamper-guard — 1
- feat: cobre casos-coverage-baseline (anti-grandfather) (#3251) · `DS` 🚀

### telas — 1
- fix: número digitado com ponto deixa de virar valor cem vezes maior [W+C] (#13406) 🚀

### telas-soltas — 1 (+2 manutenção)
- feat: contratos perfil e suporte-visao derivados do alvo — thread 01 [CL] (#9259) 🚀

### tokens — 1 (+1 manutenção)
- feat: cinturao DTCG — JSON Schema na forma e fim do `skipped` mudo [C] (#5795) 🚀

### typecheck — 1
- feat: tsc passa a cobrir Modules/*/Resources/js — 96 arquivos que nunca foram olhados [C] (#6615) 🚀

### u2 — 1
- fix: seguimento r3 — /check-mobile (view_own), buscas de contato mascaradas, textos do menu e revogação da trava de 10 arquivos (#11880) 🚀

### ui-impact — 1
- fix: adicionar baseline de tela NOVA não precisa do núcleo-6 [C] (#6033) 🚀

### ui-judge — 1
- feat: self-consistency N-amostras + confiança (juiz para de alucinar "ok") (#3280) 🚀

### user — 1
- refactor: cutover F5 do perfil — /user/profile leva para a tela React /perfil (#10019) 🚀

### v3 — 1 (+1 manutenção)
- v3: preço unitário guarda até 10 casas, como a NF-e (UC-V424) (#12341) 🚀

### vendas-v3 — 1
- feat: crédito do cliente entra como "Adiantamento do cliente" [W+C] (#11989) 🚀

### vendas,estoque,fiscal — 1
- fix: defeitos graves do QA consertados e os casos viram teste obrigatório (#13375) · `DS` 🚀

### vendas+financeiro — 1
- fix: desconto já dado não cresce sozinho e despesa não se repete no segundo clique [W+C] (#13572) 🚀

### views — 1
- fix: leitura defensiva de REMOTE_ADDR na layout do app [C] (#5989) 🚀

### voz — 1
- fix: botão Reclamar diz o que fica gravado e explica o 403 certo [W+C] (#13012) 🚀

### watchdog — 1
- fix: eixo 2 CEGO deixa de afirmar "nenhum artefato parado" [C] (#6697) 🚀

### whats-active — 1
- fix: o 'ativo' parava de apontar pro futuro — ts e UTC, display lia como local [C] (#7531) 🚀

### whatsapp/tests — 1
- fix: resolve makeChannel() redeclare blocking suite bootstrap (#2251) 🚀

### workflows — 1
- feat: fase Debate adversarial (AGREE/CHALLENGE/CONNECT/SURFACE) roubada do Open Code Review [CC] (#4240) 🚀

### xss — 1
- fix: dangerouslySetInnerHTML em campos de dado (Todo description + contact_address) (#2893) 🚀

### ziggy — 1
- perf: paginas publicas nao carregam o mapa do ERP — /login de 171KB para ~2KB [CC] (#4361) 🚀

### accounting — 0 (+2 manutenção)

### adr — 0 (+144 manutenção)

### adr-0296 — 0 (+1 manutenção)

### adr-ui — 0 (+4 manutenção)

### agentes — 0 (+1 manutenção)

### app-lojas — 0 (+3 manutenção)

### appmobile — 0 (+1 manutenção)

### arch — 0 (+2 manutenção)

### architecture — 0 (+1 manutenção)

### arte — 0 (+1 manutenção)

### assetmanagement — 0 (+4 manutenção)

### assets — 0 (+1 manutenção)

### automations — 0 (+2 manutenção)

### autopecas — 0 (+1 manutenção)

### baseline — 0 (+2 manutenção)

### blueprint — 0 (+1 manutenção)

### briefing — 0 (+1 manutenção)

### briefings — 0 (+2 manutenção)

### browser — 0 (+3 manutenção)

### calculo,financeiro — 0 (+1 manutenção)

### casos-results — 0 (+1 manutenção)

### censo — 0 (+1 manutenção)

### chore — 0 (+1 manutenção)

### claude — 0 (+1 manutenção)

### cleanup — 0 (+2 manutenção)

### clientes/uniafibro — 0 (+3 manutenção)

### cms,sells — 0 (+1 manutenção)

### code-notes — 0 (+2 manutenção)

### codeowners — 0 (+6 manutenção)

### compras,producao,asset — 0 (+1 manutenção)

### compras,vozdocliente — 0 (+1 manutenção)

### comunicacaovisual — 0 (+1 manutenção)

### cowork-inbox — 0 (+2 manutenção)

### css — 0 (+9 manutenção)

### decisao — 0 (+1 manutenção)

### decisions — 0 (+4 manutenção)

### decisoes — 0 (+2 manutenção)

### design-index-gate — 0 (+1 manutenção)

### design-memory-gate — 0 (+1 manutenção)

### design-smoke-ci — 0 (+1 manutenção)

### dominio — 0 (+1 manutenção)

### dominio-guard — 0 (+1 manutenção)

### dossier — 0 (+1 manutenção)

### ds-atomos — 0 (+2 manutenção)

### ds-gate — 0 (+1 manutenção)

### e2e-gate — 0 (+2 manutenção)

### era-sqlite — 0 (+1 manutenção)

### errata — 0 (+2 manutenção)

### esteira — 0 (+1 manutenção)

### feedback — 0 (+5 manutenção)

### fibromialgia — 0 (+1 manutenção)

### financeiro-pest — 0 (+1 manutenção)

### financeiro,estoque — 0 (+1 manutenção)

### financeiro,recurringbilling — 0 (+1 manutenção)

### financeiro+protocolo — 0 (+1 manutenção)

### fluxo — 0 (+1 manutenção)

### folha — 0 (+1 manutenção)

### fundacao — 0 (+2 manutenção)

### fv-f1 — 0 (+1 manutenção)

### git — 0 (+1 manutenção)

### gitignore — 0 (+3 manutenção)

### grades — 0 (+1 manutenção)

### guard — 0 (+1 manutenção)

### guards — 0 (+1 manutenção)

### historia — 0 (+1 manutenção)

### identidade — 0 (+1 manutenção)

### incident — 0 (+2 manutenção)

### integridade — 0 (+1 manutenção)

### inventory — 0 (+2 manutenção)

### lanes — 0 (+1 manutenção)

### layout-baseline — 0 (+1 manutenção)

### lgpd — 0 (+1 manutenção)

### load — 0 (+1 manutenção)

### lojas-app — 0 (+13 manutenção)

### loop — 0 (+1 manutenção)

### mapa — 0 (+1 manutenção)

### memory-schema — 0 (+1 manutenção)

### meta-gates — 0 (+1 manutenção)

### modules-pest — 0 (+2 manutenção)

### mv — 0 (+1 manutenção)

### nfse,oficina — 0 (+1 manutenção)

### oficina, compras — 0 (+1 manutenção)

### onda-f — 0 (+1 manutenção)

### onda-q1 — 0 (+1 manutenção)

### onda7 — 0 (+1 manutenção)

### ondas — 0 (+1 manutenção)

### ondas-q2-q5 — 0 (+1 manutenção)

### painel — 0 (+1 manutenção)

### passo-5 — 0 (+1 manutenção)

### patrimonio-playbook — 0 (+1 manutenção)

### pesquisa-concorrentes — 0 (+1 manutenção)

### pest — 0 (+1 manutenção)

### plataforma-dor-cronica — 0 (+1 manutenção)

### playbook — 0 (+19 manutenção)

### playbooks — 0 (+2 manutenção)

### playwright — 0 (+1 manutenção)

### ponte — 0 (+5 manutenção)

### ponto,essentials,jana — 0 (+1 manutenção)

### pr-template — 0 (+1 manutenção)

### programa-ondas — 0 (+4 manutenção)

### proibicoes — 0 (+14 manutenção)

### proibicoes+handoff — 0 (+1 manutenção)

### proposal — 0 (+15 manutenção)

### proto — 0 (+1 manutenção)

### protocol — 0 (+3 manutenção)

### prototipo-felipe — 0 (+1 manutenção)

### quality — 0 (+1 manutenção)

### readme — 0 (+1 manutenção)

### reconcile-triplet — 0 (+1 manutenção)

### regua-9 — 0 (+1 manutenção)

### repo — 0 (+1 manutenção)

### retriage — 0 (+1 manutenção)

### runbook — 0 (+1 manutenção)

### sabor-brasil — 0 (+6 manutenção)

### screen-review — 0 (+2 manutenção)

### seed — 0 (+1 manutenção)

### sells-pest — 0 (+1 manutenção)

### sessao — 0 (+15 manutenção)

### shell-usermenu — 0 (+1 manutenção)

### specs — 0 (+3 manutenção)

### support — 0 (+1 manutenção)

### sync — 0 (+1 manutenção)

### sync-log — 0 (+1 manutenção)

### tarefas — 0 (+2 manutenção)

### team — 0 (+6 manutenção)

### tema-escuro — 0 (+1 manutenção)

### time — 0 (+1 manutenção)

### util — 0 (+1 manutenção)

### utils — 0 (+1 manutenção)

### venda-menu — 0 (+2 manutenção)

### verticais — 0 (+3 manutenção)

### verticais-pest — 0 (+1 manutenção)

### visreg+a11y — 0 (+1 manutenção)

### vistas — 0 (+3 manutenção)

### visual — 0 (+1 manutenção)

