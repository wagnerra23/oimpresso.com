---
id: requisitos-crm-leads-visual-comparison
inertia_target: Modules/Crm/Resources/js/Pages/Crm/Leads/Index.tsx
date: '2026-12-22'
---

# Visual comparison — Leads (`Crm/Leads/Index`)

## Medição produção × protótipo — 2026-12-22 (design-diff, escuro, 1280px)

- **Âncora:** `ancora.mjs Crm/Leads/Index` → `prototipo-ui/cowork/Wagner/crm-blade.jsx`, rota `crm-leads` do `app.jsx`.
- **Vivo:** staging `345ac23a25`, usuário de teste do tenant 98. Sonda `design-diff --probe` igual nos dois lados (`design-diff-lote.mjs`), `--compare prod design --check` → rc=1. D0: contrato `governance/design/contracts/crm-leads.contract.json` (copy casou nos dois lados).
- **JSONs da sonda** (fora do repo, pasta de notas da sessão `crm-l7-medidas-2026-12-22/Crm--Leads--Index/`): prod `bdadce9c4b4a` · design `7812a24e461a`. Método e canário: [chamadas-parity.md](chamadas-parity.md#método-e-canário-da-sonda-2026-12-22).

| Item | Veredito | Produção | Protótipo |
|---|---|---|---|
| D2 estrutura · D4 título · D6 cor (escuro, 3 marcas) | igual | título 22px / 600 | título 22px / 600 |
| D7 respiro acima do conteúdo | **diferente** | 20,5px | 36px |
| Tabela (colunas, células, alinhamento) | não medido | só a linha de vazio | linhas de exemplo |
| D9 seções do contrato · barra lateral · D1/D3/D5 | não medido | contrato: protótipo sem `data-contract` · shell: 0 elementos nos seletores · D1/D3/D5: não mecanizados | — |

O tenant 98 do staging não tem registro nesta tela; a produção mostra só a linha "nenhum registro" e os `DIVERGE` de coluna/célula do `--check` vêm daí. Não contam como diferença. As 15 colunas do protótipo saem como "só no design" pelo mesmo motivo.
