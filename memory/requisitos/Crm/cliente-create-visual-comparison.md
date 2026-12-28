---
id: requisitos-crm-cliente-create-visual-comparison
inertia_target: resources/js/Pages/Cliente/Create.tsx
date: 2026-05-15
---

# Visual Comparison — Cliente/Create (W1-B3)

## Pattern reuse (ADR 0149)
Deriva blueprint Cowork Index — mesma família visual (AppShellV2, OKLCH tokens, header pattern).

## Dimensões diff vs Index

| Dimensão | Index | Create |
|---|---|---|
| Layout | list 7xl | form 3xl |
| Header | h1 + KPIs | h1 + breadcrumb |
| Body | table + drawer | 4 sections |
| Action | row click | submit + cancel |

## 4 seções
1. Identificação (tipo + pessoa + nome + doc)
2. Contato (celular + fixo + email)
3. Endereço (linha + cidade + UF + CEP)
4. Financeiro (saldo inicial + crédito + grupo)

## Validação
- HTML5 `required` em campos *
- Server errors display via `useForm.errors`
- Tax number client-side opcional (regex CNPJ/CPF futuro)

## Acessibilidade
- `<Label>` shadcn pra cada Field
- Error text com `text-rose-600` semântico
- Radio person/business com keyboard nav

## Gate F1.5
✅ Aprovado via ADR 0149 (pattern reuse Index canon)

## Medição produção × protótipo — 2026-12-22 (design-diff, escuro, 1280px)

- **Âncora:** `ancora.mjs Cliente/Create` → `prototipo-ui/cowork/Wagner/cliente-form.jsx`, rota `cli-novo` do `app.jsx`.
- **Vivo:** staging `345ac23a25`, `/contacts/create`, usuário de teste do tenant 98. Sonda `design-diff --probe` igual nos dois lados (`design-diff-lote.mjs`), `--compare prod design --check` → rc=1. D0: **não provada** (a tela não tem contrato em `governance/design/contracts/`; a vista vem do token da rota).
- **JSONs da sonda** (fora do repo, pasta de notas da sessão `crm-l7-medidas-2026-12-22/Cliente--Create/`): prod `333c13d097a8` · design `44cb5e64426c` (sha256, 12 primeiros). Método e canário: `chamadas-parity.md` §Método e canário da sonda (PR #13208).

| Item | Veredito | Produção | Protótipo |
|---|---|---|---|
| D2 estrutura · D6 cor dos fundos (escuro, 3 marcas) · peso do título | igual | 600 | 600 |
| D4 título: tamanho | **diferente** | 24px | 22px |
| Cor do título (lida no JSON; o `--check` não acusa) | **diferente** | oklch(0.965 0.004 240) | oklch(0.94 0.005 90) |
| Botão primário: fundo · texto (lido no JSON) | fundo igual · texto **diferente** | oklch(0.7 0.15 295) · oklch(0.14 0.02 295) | oklch(0.7 0.15 295) · branco |
| D7 página: margem lateral · largura máxima · respiro esq. · respiro topo | **diferente** | 32px · 1024px · 132px · 48px | 24px · sem limite · 24px · 34,5px |
| D9 seções · barra lateral · D1/D3/D5 | não medido | protótipo sem `data-contract` · shell sem par nos seletores · D1/D3/D5 não mecanizados | — |

Override `governance/design/targets/roles/Cliente--Create.json` (token `cli-novo`): o `cliente-form.jsx` serve Create e Edit pelo mesmo componente e, sem token, o lote recusa medir.
