---
id: requisitos-crm-cliente-edit-visual-comparison
inertia_target: resources/js/Pages/Cliente/Edit.tsx
date: 2026-05-15
---

# Visual Comparison — Cliente/Edit (W1-B3)

## Pattern reuse (ADR 0149)
Family visual idêntica a Create — mesma estrutura 4 sections 3xl + Field/Section/Input pattern.

## Diff vs Create

| Dimensão | Create | Edit |
|---|---|---|
| Submit | POST | PUT |
| Breadcrumb | "voltar pra lista" | "voltar pra detalhe" |
| Title | "Novo cliente" | "Editar cliente" + nome |
| Subtitle | "preencha…" | nome do cliente |
| Prefill | `?prefill_name=` | Eloquent contact |

## Gate F1.5
✅ Aprovado via ADR 0149 (pattern reuse Index, family Create)

## Hidden behaviors
- Não muda `type` (customer→supplier) durante edição: dropdown disabled
- `opening_balance` já vem ajustado (descontado paid amount)
- `customer_group_id` mostra dropdown só pra `type=customer/both`

## Medição produção × protótipo — 2026-12-22 (design-diff, escuro, 1280px)

- **Âncora:** `ancora.mjs Cliente/Edit` → `prototipo-ui/cowork/Wagner/cliente-form.jsx`, rota `cli-editar` do `app.jsx`.
- **Vivo:** staging `345ac23a25`, `/contacts/617/edit`, usuário de teste do tenant 98. Sonda `design-diff --probe` igual nos dois lados (`design-diff-lote.mjs`), `--compare prod design --check` → rc=1. D0: **não provada** (a tela não tem contrato em `governance/design/contracts/`; a vista vem do token da rota).
- **JSONs da sonda** (fora do repo, pasta de notas da sessão `crm-l7-medidas-2026-12-22/Cliente--Edit/`): prod `8659f221ed8c` · design `531c192cd333` (sha256, 12 primeiros). Método e canário: `chamadas-parity.md` §Método e canário da sonda (PR #13208).

| Item | Veredito | Produção | Protótipo |
|---|---|---|---|
| D2 estrutura · D6 cor dos fundos (escuro, 3 marcas) · peso do título | igual | 600 | 600 |
| D4 título: tamanho | **diferente** | 24px | 22px |
| Cor do título (lida no JSON; o `--check` não acusa) | **diferente** | oklch(0.965 0.004 240) | oklch(0.94 0.005 90) |
| Botão primário: fundo · texto (lido no JSON) | fundo igual · texto **diferente** | oklch(0.7 0.15 295) · oklch(0.14 0.02 295) | oklch(0.7 0.15 295) · branco |
| D7 página: margem lateral · largura máxima · respiro esq. · respiro topo | **diferente** | 32px · 1024px · 132px · 48px | 24px · sem limite · 24px · 34,5px |
| D9 seções · barra lateral · D1/D3/D5 | não medido | protótipo sem `data-contract` · shell sem par nos seletores · D1/D3/D5 não mecanizados | — |

Os números são os mesmos da Cliente/Create. Override `Cliente--Edit.json` (token `cli-editar`). A rota viva tem `{id}`: medida com `--url /contacts/617/edit` (contato do tenant de teste) e `MSYS_NO_PATHCONV=1` no Git Bash, que senão reescreve o caminho.
