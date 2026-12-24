---
id: requisitos-crm-cliente-ledger-visual-comparison
inertia_target: resources/js/Pages/Cliente/Ledger.tsx
date: 2026-05-15
---

# Visual Comparison — Cliente/Ledger (W1-B3)

## Divergência (ADR 0149)
**Tabela financeira densa** — layout extrato (débito/crédito/saldo) divergente do Index card list.

## Justificativa
- Foco em densidade dados (tabela 6 colunas) — diferente de Index list-detail
- Background blanco puro (sem `bg-muted/30`) pra contraste em PDF print
- Cores semânticas obrigatórias: débito rose / crédito emerald / saldo neutro

## Layout
- Header 7xl + breadcrumb voltar + 3 KPIs
- Filter bar: 2 datas + format select + location select + apply button
- Table 6 cols: Data | Documento | Descrição | Débito | Crédito | Saldo
- Empty state mensagem PT-BR

## Cores semânticas
- Débito: `text-rose-700` (saída)
- Crédito: `text-emerald-700` (entrada)
- Saldo positivo: vermelho rose (a receber)
- Saldo zero: neutro foreground

## Action exports
- PDF (abre nova aba — fluxo legacy mPDF preservado)
- Excel (download direto)

## Gate F1.5
✅ Divergência aprovada via ADR 0149 (utility report genérico)

## Medição produção × protótipo — 2026-12-22 (design-diff, escuro, 1280px)

- **Âncora:** `ancora.mjs Cliente/Ledger` → `prototipo-ui/cowork/Wagner/cliente-extrato.jsx`, rota `cli-extrato` do `app.jsx`.
- **Vivo:** staging `345ac23a25`, `/contacts/ledger?contact_id=617`, usuário de teste do tenant 98. Sonda `design-diff --probe` igual nos dois lados (`design-diff-lote.mjs`), `--compare prod design --check` → rc=1. D0: **não provada** (a tela não tem contrato em `governance/design/contracts/`; a vista vem do token da rota).
- **JSONs da sonda** (fora do repo, pasta de notas da sessão `crm-l7-medidas-2026-12-22/Cliente--Ledger/`): prod `afadc76a1dde` · design `4eaf9563062d` (sha256, 12 primeiros). Método e canário: `chamadas-parity.md` §Método e canário da sonda (PR #13208).

| Item | Veredito | Produção | Protótipo |
|---|---|---|---|
| D2 estrutura · D6 cor dos fundos (escuro, 3 marcas) · peso do título | igual | 600 | 600 |
| D4 título: tamanho | **diferente** | 24px | 22px |
| Cor do título (lida no JSON; o `--check` não acusa) | **diferente** | oklch(0.965 0.004 240) | oklch(0.94 0.005 90) |
| Colunas | **diferente** | 6 | 7: a coluna "Local" só existe no protótipo |
| Células: tamanho | **diferente** | 12–14px | 13px |
| Coluna 1 (documento): mono · peso | **diferente** | sem mono · 500 | mono · 400 |
| Débito, crédito e saldo: alinhamento | **diferente** | à direita | à esquerda |
| Saldo: peso | **diferente** | 500 | 600 |
| Cabeçalho: espaçamento entre letras | **diferente** | 0,55px | 0,44px |
| Cor das células | não medido | cor própria | herda a da linha (a sonda não separa token de valor aqui) |
| Botão primário | não medido | seletor não casou | roxo oklch(0.7 0.15 295) |
| D7 página: margem lateral · largura máxima · respiro esq. · respiro topo | **diferente** | 32px · 1280px · 32px · 48px | 24px · sem limite · 24px · 34,5px |
| D9 seções · barra lateral · D1/D3/D5 | não medido | protótipo sem `data-contract` · shell sem par nos seletores · D1/D3/D5 não mecanizados | — |

A célula vem de 1 linha real do extrato do contato de teste. A 1ª rodada, sem `contact_id`, mediu a página 404 do Laravel (sem `.cockpit`, título preto, `SAÚDE tokens.prod NÃO MEDI`); o charter declara `page: /contacts/ledger`, que sozinho não abre o extrato. Essa rodada ficou na pasta de notas como `Cliente--Ledger-sem-contact_id-404/` e não conta.
