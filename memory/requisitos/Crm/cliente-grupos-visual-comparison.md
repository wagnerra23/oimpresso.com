---
id: requisitos-crm-cliente-grupos-visual-comparison
inertia_target: resources/js/Pages/Cliente/Grupos/Index.tsx
date: '2026-12-22'
---

# Visual comparison — Grupos de cliente (`Cliente/Grupos/Index`)

## Medição produção × protótipo — 2026-12-22 (design-diff, escuro, 1280px)

- **Âncora:** `ancora.mjs Cliente/Grupos/Index` → `prototipo-ui/cowork/Wagner/cliente-grupos.jsx`, rota `cli-grupos` do `app.jsx`.
- **Vivo:** staging `345ac23a25`, `/customer-group`, usuário de teste do tenant 98. Sonda `design-diff --probe` igual nos dois lados (`design-diff-lote.mjs`), `--compare prod design --check` → rc=0. D0: contrato `governance/design/contracts/cliente-grupos.contract.json`, apontado no override `Cliente--Grupos--Index.json` (copy casou nos dois lados).
- **JSONs da sonda** (fora do repo, pasta de notas da sessão `crm-l7-medidas-2026-12-22/Cliente--Grupos--Index/`): prod `250b4b598e75` · design `cda2a61b496f` (sha256, 12 primeiros). Método e canário: `chamadas-parity.md` §Método e canário da sonda (PR #13208).

| Item | Veredito | Produção | Protótipo |
|---|---|---|---|
| D2 estrutura · D4 título · D6 cor (escuro, 3 marcas) | igual | título 22px / 600 · oklch(0.94 0.005 90) | título 22px / 600 · oklch(0.94 0.005 90) |
| D7 respiro acima do conteúdo | **diferente** | 24px | 34,5px |
| Tabela | não medido | estado vazio (tenant de teste sem grupos) | linhas de exemplo |
| Botão primário ("Novo grupo") | não medido | seletor não casou | roxo oklch(0.7 0.15 295) |
| D9 seções · barra lateral · D1/D3/D5 | não medido | protótipo sem `data-contract` · shell sem par nos seletores · D1/D3/D5 não mecanizados | — |

rc=0 não é "igual" na tela inteira: só os itens marcados igual foram medidos. O contrato declara `tela: "Cliente/Grupos"` e o id da tela é `Cliente/Grupos/Index`; sem o override o lote não acha o contrato e o D0 fica sem prova (aconteceu na 1ª rodada).
