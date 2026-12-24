---
id: requisitos-crm-cliente-import-visual-comparison
inertia_target: resources/js/Pages/Cliente/Import.tsx
date: 2026-05-15
---

# Visual Comparison — Cliente/Import (W1-B3)

## Divergência (ADR 0149 §"Casos que NÃO se qualificam")
**Wizard upload XLSX** — layout divergente do Index lista. Aprovado utility/admin page.

## Justificativa
- Wizard 2-step (download template + upload dropzone) — fluxo distinto de list-detail
- Foco em ação única (upload arquivo) vs navegação multi-row
- Progress bar dinâmica (UX moderno) — não cabe em padrão lista

## Layout
- Header 3xl + breadcrumb voltar
- Card download template (passo 1)
- Card upload form (passo 2)
- Notification banner pós-import (success/erro)

## Acessibilidade
- File input nativo escondido + button trigger
- Dropzone click handler + label visual
- Progress bar com aria-live polite

## PII
Não logar conteúdo do XLSX. Erros server-side limitados a "row N: campo X inválido" sem PII.

## Gate F1.5
✅ Divergência aprovada via ADR 0149 (utility page genérica)
⏳ Pendente: screenshot Wagner pós-canary

## Medição produção × protótipo — 2026-12-22 (design-diff, escuro, 1280px)

- **Âncora:** `ancora.mjs Cliente/Import` → `prototipo-ui/cowork/Wagner/cliente-import.jsx`, rota `cli-import` do `app.jsx`.
- **Vivo:** staging `345ac23a25`, `/contacts/import`, usuário de teste do tenant 98. Sonda `design-diff --probe` igual nos dois lados (`design-diff-lote.mjs`), `--compare prod design --check` → rc=1. D0: **não provada** (a tela não tem contrato em `governance/design/contracts/`; a vista vem do token da rota).
- **JSONs da sonda** (fora do repo, pasta de notas da sessão `crm-l7-medidas-2026-12-22/Cliente--Import/`): prod `32d48e3b77c2` · design `98620144e1ae` (sha256, 12 primeiros). Método e canário: `chamadas-parity.md` §Método e canário da sonda (PR #13208).

| Item | Veredito | Produção | Protótipo |
|---|---|---|---|
| D2 estrutura · D6 cor dos fundos (escuro, 3 marcas) · peso do título | igual | 600 | 600 |
| D4 título: tamanho | **diferente** | 24px | 22px |
| Cor do título (lida no JSON; o `--check` não acusa) | **diferente** | oklch(0.965 0.004 240) | oklch(0.94 0.005 90) |
| Botão primário: fundo | **diferente** | oklch(0.34 0.008 240) (cinza) | oklch(0.7 0.15 295) (roxo) |
| D7 página: margem lateral · largura máxima · respiro esq. · respiro topo | **diferente** | 32px · 768px · 260px · 48px | 24px · sem limite · 24px · 34,5px |
| D9 seções · barra lateral · D1/D3/D5 | não medido | protótipo sem `data-contract` · shell sem par nos seletores · D1/D3/D5 não mecanizados | — |
