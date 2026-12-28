---
id: requisitos-crm-marketplace-visual-comparison
inertia_target: Modules/Crm/Resources/js/Pages/Crm/Marketplace/Index.tsx
date: '2026-12-22'
---

# Visual comparison — Marketplace B2B (`Crm/Marketplace/Index`)

## Medição produção × protótipo — 2026-12-22 (design-diff, escuro, 1280px)

- **Âncora:** `ancora.mjs Crm/Marketplace/Index` → `prototipo-ui/cowork/Wagner/crm-blade-telas.jsx`, rota `crm-marketplace` do `app.jsx`.
- **Vivo:** staging `345ac23a25`, usuário de teste do tenant 98. Sonda `design-diff --probe` igual nos dois lados (`design-diff-lote.mjs`), `--compare prod design --check` → rc=0. D0: **não provada** — a tela não tem contrato em `governance/design/contracts/`; a vista vem só do token da rota.
- **JSONs da sonda** (fora do repo, pasta de notas da sessão `crm-l7-medidas-2026-12-22/Crm--Marketplace--Index/`): prod `99fae696be17` · design `befe0c2ba2dc`. Método e canário: [chamadas-parity.md](chamadas-parity.md#método-e-canário-da-sonda-2026-12-22).

| Item | Veredito | Produção | Protótipo |
|---|---|---|---|
| D2 estrutura · D4 título · D6 cor (escuro, 3 marcas) | igual | título 22px / 600 | título 22px / 600 |
| D7 respiro acima do conteúdo | **diferente** | 20,5px | 36px |
| Tabela | não medido | sem tabela medível | — |
| D9 seções do contrato · barra lateral · D1/D3/D5 | não medido | contrato: protótipo sem `data-contract` · shell: 0 elementos nos seletores · D1/D3/D5: não mecanizados | — |

Mesma ressalva dos Modelos de proposta: sem contrato e fora do `application-report.json`; rc=0 não vira "igual".
