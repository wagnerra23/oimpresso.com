---
title: "RUNBOOK — Fiscal/Transporte (MDF-e · CT-e)"
owner: W
status: ativo
last_validated: "2026-12-21"
---

# RUNBOOK — Fiscal/Transporte (MDF-e · CT-e)

> **Tela:** `/fiscal/transporte` · **Permissões:** `fiscal.access` (ver) · `fiscal.nfe.acoes` (gravar) ·
> **Flag:** `useV2FiscalTransporte` (por empresa no GrowthBook; desconhecida ou desligada → 404) ·
> **US:** US-FISCAL-029 · **ADR:** 0444 · **Protótipo:** `prototipo-ui/cowork/Wagner/fiscal-transporte.jsx`

## 1. Objetivo

MDF-e da carga própria montado com as NF-e da entrega (caso da gráfica, US-COMVIS-016) e CT-e modelo 57
de quem presta o transporte. Fatia 1: lista e rascunho. Não numera, não assina, não transmite.

## 2. Estrutura

```
AppShellV2
└── FxShell route="transporte"   (ações: Novo CT-e · Novo MDF-e, só com fiscal.nfe.acoes)
    ├── Aviso "só em rascunho"
    ├── Deferred [mdfes, ctes, semMdfe]
    │   ├── Ribbon: abertos · para encerrar · MDF-e no mês · CT-e no mês
    │   ├── Aviso: N notas fora do município sem MDF-e → "Montar MDF-e com elas"
    │   ├── Chips MDF-e | CT-e
    │   └── Tabela do documento escolhido (ou EmptyState)
    └── TransporteDrawer (Novo MDF-e | Novo CT-e) → POST, volta com flash
```

## 3. Backend

- `Modules/Fiscal/Http/Controllers/TransporteController` (`index`, `storeMdfe`, `storeCte`).
- `Modules/NfeBrasil/Services/Transporte/TransporteRascunhoService`: `notasSemMdfe`, `criarMdfe`, `criarCte`.
- Tabelas `nfe_mdfes`, `nfe_mdfe_notas`, `nfe_ctes` (NfeBrasil), com `business_id` + FK.
- O `app/Http/Controllers/CteController.php` legado não é usado (ADR 0444 §3).

## 4. Multi-tenant (ADR 0093)

O business vem de `session('user.business_id')`. O service filtra cada consulta por `business_id` além do
global scope. Notas e contatos de outra empresa são recusados no servidor. Testes: `TransporteRascunhoTest`
(UC-FTX-01..04) e `TransporteControllerTest` (UC-FTX-10..15), tenant 98 com 99 de vizinho.

## 5. O que fica fora

- Emissão: `sped-mdfe ^4.2.0` / `sped-cte ^5.0.1`, homologação forçada enquanto
  `nfebrasil.transporte.producao_liberada` for `false` (ADR 0444 §4). Recorte a confirmar com [W].
- Peso por nota: a NF-e não guarda o peso hoje; o peso bruto é digitado.
- A regra de quando o MDF-e é obrigatório varia por UF; hoje a lista mostra toda nota fora do município.

## 6. Ligar

1. `useV2FiscalTransporte` ligada só para a empresa 1 (canary). Outras empresas, decisão [W].
2. A aba entra na barra do Fiscal (`_lib/paginas-fiscais.tsx` com `soComMenu`, DataController, contrato da
   sub-nav) no PR da aba: só aparece para quem tem a flag.

## 7. Histórico

- 2026-12-21 · [C] fatia 1: tabelas, rascunho e tela atrás de flag.
