---
id: requisitos-oficina-auto-runbook-gestao
title: "RUNBOOK — Gestão da oficina (OficinaAuto/Gestao)"
module: OficinaAuto
tela: OficinaAuto/Gestao
owner: W
status: ativo
last_validated: "2026-12-24"
related_adrs:
  - "0093-multi-tenant-isolation-tier-0"
preconditions:
  - "Função ligada na empresa (RUNBOOK-recursos-por-empresa)"
steps:
  - "Ler o charter e o casos.md da tela antes de editar"
  - "Rodar TelasDosRecursosTest e tests/js/oficina-recursos.test.tsx"
---

# RUNBOOK — Gestão da oficina

| Peça | Onde |
|---|---|
| Rotas | `GET /oficina-auto/gestao` e as listas em `Modules/OficinaAuto/Routes/recursos.php` → `GestaoOficinaController` |
| Tela | `resources/js/Pages/OficinaAuto/Gestao.tsx` + `_components/gestao/` |
| Ações | `_components/recursos/AcaoDialog.tsx` (um diálogo para todas; a ação diz os campos) |
| Buscas | `GET /oficina-auto/opcoes?tipo=&q=` → `OpcoesDaOficina` |

- A aba Gestão entra no menu só na empresa com função ligada (`DataController`).
- Lista nova: um método no controller, uma linha em `partes.tsx` com `Lista`.
- Ação nova: um objeto `Acao` com campos e rota. A recusa do servidor aparece dentro do diálogo.
