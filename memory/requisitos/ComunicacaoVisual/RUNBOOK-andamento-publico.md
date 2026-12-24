---
last_validated: "2026-12-24"
slug: runbook-comunicacao-visual-andamento-publico
title: "RUNBOOK — /andamento-cv/{token} (Andamento para o cliente)"
type: runbook
module: ComunicacaoVisual
page: /andamento-cv/{token}
component: resources/js/Pages/ComunicacaoVisual/AndamentoPublico.tsx
status: rascunho
updated_at: 2026-12-24
version: 0.1
owner: W
---

# RUNBOOK — /andamento-cv/{token} (Andamento para o cliente)

> Tela **nova**, sem Blade anterior. Charter: [`AndamentoPublico.charter.md`](../../../resources/js/Pages/ComunicacaoVisual/AndamentoPublico.charter.md) ·
> casos: [`AndamentoPublico.casos.md`](../../../resources/js/Pages/ComunicacaoVisual/AndamentoPublico.casos.md).

## 1. Estrutura

- `GET /andamento-cv/{token}` → `Public\AndamentoPublicoController`. Sem login, 30 por minuto por IP, `noindex` e `no-referrer`.
- O código nasce em `POST /comunicacao-visual/api/os/{os}/andamento` e é sempre o mesmo da OS. Função desligada, OS cancelada ou 90 dias depois da entrega = 404.

## 2. Âncoras de contrato

| âncora | elemento |
|---|---|
| `andamento-publico` | página |
| `esperando` | aviso de que depende do cliente |
| `passos` | etapas |

## 3. Verificação

- Pest `Modules/ComunicacaoVisual/Tests/Feature/CombinadoMediaEGrandeContratoTest.php` (UC-CVAND) · vitest `tests/js/cv-media-e-grande.test.tsx`.
