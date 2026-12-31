---
paths:
  - "resources/js/Pages/**"
  - "resources/js/Components/**"
  - "resources/css/**"
  - "Modules/**/Resources/js/**"
  - "prototipo-ui/**"
  - "**/*.charter.md"
  - "**/*.casos.md"
---

# Rule path-scoped — fonte de design e Constituição UI

> Saiu do `CLAUDE.md` em 2026-12-28 (ADR 0512), texto literal. Carrega quando Claude toca tela, componente, CSS, protótipo, charter ou casos.

## Leitura antes de tocar

4. **Antes de tocar UI** (Pages/Components/css): ler [Constituição UI v2 · ADR UI-0013](../../memory/requisitos/_DesignSystem/adr/ui/0013-constituicao-ui-v2-camadas.md) + [PT aplicável](../../memory/requisitos/_DesignSystem/padroes-tela/) + rodar [PRE-MERGE-UI](../../memory/requisitos/_DesignSystem/PRE-MERGE-UI.md)
4b. **Antes de tocar design-memory** (`prototipo-ui/**` · charters · `*.casos.md` · build visual): ler [`memory/reference/prototipo-ui/PROCESSO_MEMORIA_CC.md`](../../memory/reference/prototipo-ui/PROCESSO_MEMORIA_CC.md) (raiz do método anti-regressão — §5 REGRESSÕES PROIBIDAS + NÚCLEO 13 invariantes) + [`memory/LICOES_CC.md`](../../memory/LICOES_CC.md) (L-01… — lista viva). No fim da build, rodar `node scripts/design/ds-guard.mjs <arquivos tocados>` (§8) e, ao formalizar, `node scripts/design/integrity-check.mjs` (§15). _REGRESSÃO É INACEITÁVEL._

## Constituição UI v2 (4 camadas · UI-0013)

Documento mãe UI: **[ADR UI-0013](../../memory/requisitos/_DesignSystem/adr/ui/0013-constituicao-ui-v2-camadas.md)** (accepted 2026-05-24).

Hierarquia: **Fundações** (tokens cor/tipo/espaço · imutável via ADR) → **Shell** (AppShellV2 + PageHeader · 1× pro app) → **Padrão de Tela** ([PT-01 Lista](../../memory/requisitos/_DesignSystem/padroes-tela/PT-01-Lista.md) · 5-7 templates) → **Módulo** (varia). Camada superior **herda** das inferiores e **nunca contradiz**.

Regra-mestre: pedido vago = agente **pergunta** antes de implementar (skill `wagner-request-refiner` + agente `wagner-understand` operacionalizam). Sidebar **PRETA (dark-fixo)** nos dois modos — **DEFINITIVO** ([UI-0023](../../memory/requisitos/_DesignSystem/adr/ui/0023-sidebar-dark-fixo-preto-definitivo-supersede-0019.md) — Wagner 2026-07-16 "sidebar é como esta black então"; supersede UI-0019 + UI-0009 + UI-0014, que afirmavam "light" e estavam **erradas**; fonte da verdade = `resources/css/cockpit.css` bloco `Sidebar — DARK FIXO` (Wagner 2026-05-05); dark-sidebar de protótipo está **DE ACORDO**, não gera gap).

## Fonte de design: onde não inventar

- **F3 (protótipo → Inertia/React):** ler [`memory/reference/prototipo-ui/LICOES_F3_FINANCEIRO_REJEITADO.md`](../../memory/reference/prototipo-ui/LICOES_F3_FINANCEIRO_REJEITADO.md) antes de Edit/Write em `Modules/<Mod>/Http/Controllers/*.php` ou `resources/js/Pages/<Mod>/<Tela>.tsx` — 6 meta-anti-padrões + 15 técnicos catalogados (sessão 2026-05-09 batch Financeiro rejeitado)
- **Fonte de design ≠ Figma** ([ADR 0299](../../memory/decisions/0299-figma-nao-e-fonte-de-design.md)): fonte = protótipo versionado em `prototipo-ui/` ([ADR 0438](../../memory/decisions/0438-artefato-substitui-cowork-como-superficie-do-prototipo.md)) + Design System + charter. Figma/Notion/screenshot/link **só com Wagner explícito** ("figma") — bloqueado por `block-figma-without-optin` (PreToolUse fail-closed). Resolva a fonte em [INDEX-DESIGN-MEMORIAS.md §0](../../memory/requisitos/_DesignSystem/INDEX-DESIGN-MEMORIAS.md)
- **Acesso ao design (v2) — Code É o designer-agente, GERA (não espera)** ([ADR 0282](../../memory/decisions/0282-protocolo-v2-colapso-ratificacao.md) + [ADR 0438](../../memory/decisions/0438-artefato-substitui-cowork-como-superficie-do-prototipo.md)): a **fonte** de design = protótipo escrito no git em `prototipo-ui/` + Design System em git + charter ([ADR 0239](../../memory/decisions/0239-governanca-design-system-git-ssot-regressao-ia.md)/[0299](../../memory/decisions/0299-figma-nao-e-fonte-de-design.md)). Falta a fonte visual de uma tela? **GERO** ancorado no DS canon (plugin Claude Design) + valido por CI (visual-regression + PR UI Judge) — **NUNCA** "precisa vir de fora / esperar handoff / me autorize a desenhar". Para o [W] **ver e comentar**, publico um **Artefato** a partir do arquivo do repo; o comentário vira commit num PR, e o Artefato nunca é fonte. O Cowork (claude.ai/design) **não é mais rota de entrada nem de saída** desde 2026-10-23 (ADR 0438 D4): escrever lá segue gated por opt-in ([ADR 0315](../../memory/decisions/0315-design-sync-claude-design-vs-cowork-charter.md), hook `block-design-sync-without-optin`), e ler um arquivo antigo é só arqueologia até o fechamento em 2026-12-14. Soberania [W] Tier 0 = merge · produto · token/componente novo, não "posso desenhar". **Ativação no momento:** hook `design-agente-ativa.mjs` (UserPromptSubmit). _(Incidente 2026-07-15 wizard cartão Financeiro.)_
