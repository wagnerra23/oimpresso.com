---
id: requisitos-crm-modelo-proposta-visual-comparison
inertia_target: Modules/Crm/Resources/js/Pages/Crm/ModeloProposta/Index.tsx
date: '2026-12-22'
---

# Visual comparison — Modelos de proposta (`Crm/ModeloProposta/Index`)

## Medição produção × protótipo — 2026-12-22 (design-diff, escuro, 1280px)

- **Âncora:** `ancora.mjs Crm/ModeloProposta/Index` → `prototipo-ui/cowork/Wagner/crm-blade-telas.jsx`, rota `crm-modelo` do `app.jsx`.
- **Vivo:** staging `345ac23a25`, usuário de teste do tenant 98. Sonda `design-diff --probe` igual nos dois lados (`design-diff-lote.mjs`), `--compare prod design --check` → rc=0. D0: **não provada** — a tela não tem contrato em `governance/design/contracts/`; a vista vem só do token da rota.
- **JSONs da sonda** (fora do repo, pasta de notas da sessão `crm-l7-medidas-2026-12-22/Crm--ModeloProposta--Index/`): prod `ce6244e5cf2b` · design `1857c3ce5953`. Método e canário: [chamadas-parity.md](chamadas-parity.md#método-e-canário-da-sonda-2026-12-22).

| Item | Veredito | Produção | Protótipo |
|---|---|---|---|
| D2 estrutura · D4 título · D6 cor (escuro, 3 marcas) | igual | título 22px / 600 | título 22px / 600 |
| D7 respiro acima do conteúdo | **diferente** | 20,5px | 36px |
| Tabela | não medido | sem tabela medível (tenant sem modelos) | — |
| D9 seções do contrato · barra lateral · D1/D3/D5 | não medido | contrato: protótipo sem `data-contract` · shell: 0 elementos nos seletores · D1/D3/D5: não mecanizados | — |

rc=0 aqui não é "igual": sem contrato o D0 não prova que as duas vistas são a mesma, e a tela não está no `application-report.json` (entrou só nesta rodada, por uma entrada local que não foi commitada).
