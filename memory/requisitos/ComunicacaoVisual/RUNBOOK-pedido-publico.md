---
last_validated: "2026-12-24"
slug: runbook-comunicacao-visual-pedido-publico
title: "RUNBOOK — /pedido-cv/{codigo} (Pedido pela internet)"
type: runbook
module: ComunicacaoVisual
page: /pedido-cv/{codigo}
component: resources/js/Pages/ComunicacaoVisual/PedidoPublico.tsx
status: rascunho
updated_at: 2026-12-24
version: 0.1
owner: W
---

# RUNBOOK — /pedido-cv/{codigo} (Pedido pela internet)

> Tela **nova**, sem Blade anterior. Charter: [`PedidoPublico.charter.md`](../../../resources/js/Pages/ComunicacaoVisual/PedidoPublico.charter.md) ·
> casos: [`PedidoPublico.casos.md`](../../../resources/js/Pages/ComunicacaoVisual/PedidoPublico.casos.md).

## 1. Estrutura

- `GET /pedido-cv/{codigo}`, `POST …/preco` e `POST /pedido-cv/{codigo}` → `Public\PedidoPublicoController`. Sem login; 30, 60 e 5 por minuto por IP.
- O código é da empresa (`comvis_recursos.config_json` de `pedido_internet`) e nasce no Painel. Função desligada = 404.
- O pedido vira orçamento em rascunho com `pela_internet`. Limite de 50 por dia por empresa.

## 2. Âncoras de contrato

| âncora | elemento |
|---|---|
| `pedido-publico` | página |
| `item` | um item do pedido |
| `total` | total vindo do servidor |
| `feito` | confirmação |

## 3. Verificação

- Pest `Modules/ComunicacaoVisual/Tests/Feature/GraficaGrandeContratoTest.php` (UC-CVPED) · vitest `tests/js/cv-grafica-grande.test.tsx`.
