---
id: requisitos-crm-painel-visual-comparison
inertia_target: Modules/Crm/Resources/js/Pages/Crm/Painel/Index.tsx
date: '2026-12-22'
---

# Visual comparison — Painel (`Crm/Painel/Index`)

## Medição produção × protótipo — 2026-12-22 (design-diff, escuro, 1280px)

- **Âncora:** `ancora.mjs Crm/Painel/Index` → `prototipo-ui/cowork/Wagner/crm-blade.jsx`, rota `crm-painel` do `app.jsx`.
- **Vivo:** staging `345ac23a25`, usuário de teste do tenant 98. Sonda `design-diff --probe` igual nos dois lados (`design-diff-lote.mjs`), `--compare prod design --check` → rc=1. D0: contrato `governance/design/contracts/crm-painel.contract.json` (copy casou nos dois lados).
- **JSONs da sonda** (fora do repo, pasta de notas da sessão `crm-l7-medidas-2026-12-22/Crm--Painel--Index/`): prod `a88d56740937` · design `46a2ae6f4a85`. Método e canário: [chamadas-parity.md](chamadas-parity.md#método-e-canário-da-sonda-2026-12-22).

| Item | Veredito | Produção | Protótipo |
|---|---|---|---|
| D2 estrutura · D4 título · D6 cor (escuro, 3 marcas) | igual | título 22px / 600 | título 22px / 600 |
| D7 respiro acima do conteúdo | **diferente** | 20,5px | 36px |
| KPIs (quantidade, tag, valor) | não medido | 2 cartões, 22px | papel KPI não casou no protótipo |
| Primeira tabela: tamanho da coluna 1 | **diferente** | 12px | 11,5px |
| D9 seções do contrato · barra lateral · D1/D3/D5 | não medido | contrato: protótipo sem `data-contract` · shell: 0 elementos nos seletores · D1/D3/D5: não mecanizados | — |

A sonda lê a PRIMEIRA tabela de cada lado; o painel tem várias. A diferença da coluna 1 vale para essa tabela, e falta confirmar que é a mesma nos dois lados antes de corrigir.
