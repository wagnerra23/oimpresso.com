---
id: requisitos-oficina-auto-runbook-funcoes
title: "RUNBOOK — Funções da oficina por empresa (OficinaAuto/Funcoes)"
module: OficinaAuto
tela: OficinaAuto/Funcoes
owner: W
status: ativo
last_validated: "2026-12-24"
related_adrs:
  - "0093-multi-tenant-isolation-tier-0"
preconditions:
  - "Entrar com um usuário de superadmin"
steps:
  - "Abrir /oficina-auto/funcoes (Procurar acha empresa sem o pacote, pelo nome ou número)"
  - "Ligar as que podem, numa empresa, e conferir uma OS dela"
  - "Desligar todas volta ao que era na hora"
---

# RUNBOOK — Funções da oficina por empresa

| Peça | Onde |
|---|---|
| Rotas | `GET /oficina-auto/funcoes` e `PUT /oficina-auto/funcoes/{empresa}` → `FuncoesPorEmpresaController` |
| Conferência | `Modules/OficinaAuto/Services/Recursos/AntesDeLigar.php` |
| Tela | `resources/js/Pages/OficinaAuto/Funcoes.tsx` + `_components/funcoes/` |
| Registro | `oficina_os_eventos`, tipo `funcoes_mudadas`: quem, quando, antes e depois |

- Função nova que possa prender OS em andamento entra em `AntesDeLigar::motivos`, com teste que prova que prenderia.
- O comando `oficinaauto:recursos` segue valendo para a empresa de demonstração, e não faz esta conferência.
