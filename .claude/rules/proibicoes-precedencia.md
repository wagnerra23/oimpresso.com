---
paths:
  - "resources/js/Pages/**"
  - "Modules/**/Resources/js/**"
  - "**/*.charter.md"
  - "**/*.casos.md"
  - "memory/requisitos/**/SPEC.md"
---

<!-- GERADO por scripts/governance/sec5-derive.mjs --write — NÃO EDITE. Fonte: memory/proibicoes.md (ADR 0512). -->

## REGRA DE PRECEDÊNCIA — quando os artefatos de uma tela discordam (Tier 0 · Wagner 2026-07-06)

> ⛔ **Autoritativa e única.** Quando `.tsx` (código) · `.charter.md` (lei) · `.casos.md` (contrato UC) · `SPEC.md` (US) **discordam** sobre o comportamento de uma tela, a ordem de precedência é:
>
> **teste verde citando o UC  >  `.casos.md`  >  `.charter.md`  >  `SPEC.md`**
>
> E a regra de ação: **conflito detectado = corrigir o PERDEDOR no MESMO PR** (não deixar os dois divergentes — divergência silenciosa é o vetor).
>
> **Por quê nessa ordem:** o teste verde é o único que *prova* comportamento (não afirma — demonstra); o casos.md é o contrato executável defendido por gate (ADR 0264 G-2/G-7); o charter é a intenção-lei mas pode estar desatualizado ou errado (ver origem abaixo); o SPEC é o registro de escopo, o mais distante do comportamento vivo.
>
> **Eixo FORMA tem cadeia PRÓPRIA (2026-08-28):** esta regra resolve discordância sobre o **comportamento** — e é só sobre isso que ela fala. Quando a discordância é sobre **FORMA** (layout, hierarquia, cor, tipografia, ícone, rótulo, afordância, estado), a cadeia é outra: **protótipo Cowork > teste > casos > charter > SPEC**, por decisão [W] registrada em [ADR UI-0029](../../memory/requisitos/_DesignSystem/adr/ui/0029-prototipo-soberano-sobre-adr-ui.md) (*"ADRs UI que estiverem divergentes ao protótipo estão erradas"*). Ali o perdedor a corrigir no MESMO PR é o teste/caso/charter que fixou a forma antiga — **reescrito, nunca desabilitado**. O protótipo NÃO entra nos outros eixos: comportamento provado por teste, visibilidade (permissão/pacote/módulo) e dado seguem esta regra aqui, intactos.
>
> **Corolário — o charter pode estar ERRADO e ainda é "lei":** "lei" significa *autoridade de intenção*, não *garantia de correção*. Um anti-hook de charter que contradiz o código correto é instrução ativa pra regressão — corrija o charter, não o código. (CLAUDE.md princípio 3 "Charter > Spec" continua válido — o SPEC é o mais fraco; esta regra só *insere* teste e casos ACIMA do charter, porque provam o que o charter só afirma.)
>
> **Origem (2026-07-06):** adversário de arquitetura (V1) achou `Fiscal/Cockpit.charter.md` com anti-hook *"não cachear KPI por business — cache só agregado"* enquanto o código correto (`CockpitController` + `CockpitCacheTest`) cacheia POR business (`fiscal:cockpit:kpis:biz:{id}`). Obedecer a "lei" criaria **vazamento cross-tenant Tier 0**. As 3 formulações soltas de precedência que existiam (CLAUDE.md "Charter > Spec" · casos.md frontmatter "charter (lei)" · esta seção) ficam reconciliadas por esta regra como fonte única. Ver [session 2026-07-06 adversário](../../memory/sessions/2026-07-06-adversario-arquitetura-arquivos.md) + [mapa de responsabilidade](../../memory/sessions/2026-07-06-responsabilidade-arquivos-governanca.md).

---
