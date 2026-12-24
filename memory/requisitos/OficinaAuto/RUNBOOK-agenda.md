---
id: requisitos-oficina-auto-runbook-agenda
title: "RUNBOOK — Aba Agenda da oficina (OficinaAuto/Agenda)"
module: OficinaAuto
tela: OficinaAuto/Agenda
owner: W
status: ativo
last_validated: "2026-12-22"
related_adrs:
  - "0093-multi-tenant-isolation-tier-0"
preconditions:
  - "Migração 2026_12_22_190000 aplicada (coluna confirmado_em)"
steps:
  - "Ler o charter e o casos.md da tela antes de editar Agenda.tsx"
  - "Rodar AgendaDaOficinaTest no CT 100 ou na lane oficinaauto-pest"
---

# RUNBOOK — Agenda (`/oficina-auto/agenda`)

Protótipo: `prototipo-ui/cowork/Wagner/oficina-page.jsx` §Agenda. Contrato: `Agenda.charter.md` e
`Agenda.casos.md` (UC-OAG-01 a 08).

## Peças

| Peça | Onde |
|---|---|
| Rotas | `GET/POST /oficina-auto/agenda` · `POST agenda/{id}/confirmar` · `POST agenda/{id}/cancelar` → `AgendaController` |
| Regras | `Modules/OficinaAuto/Services/AgendaDaOficina.php` |
| Tabela | `oficina_agendamentos`, a mesma do app das lojas |
| Tela | `resources/js/Pages/OficinaAuto/Agenda.tsx` |
| Chegada | `ServiceOrders/Create?agendamento={id}` → `ServiceOrderController@store` |
| Testes | `AgendaDaOficinaTest` · `tests/js/oficina-agenda.test.tsx` · `tests/js/oficina-os-create-ux.test.tsx` |

## Regras

- **Iguais às do app** (`memory/requisitos/AppMobile/api/oficina-agenda.md`): dois no mesmo horário
  valem; dia passado é recusado, hoje vale; só muda o que está em aberto. A API do app usa token, sem
  sessão, e tem a própria consulta: mudou uma regra, mude nos dois lugares.
- **Chegada:** criar a OS e marcar a entrada como atendida é uma transação só.
- **Confirmado** é a coluna `confirmado_em`. Não é um `status`, para o app não receber um estado novo.
- **Cliente:** o dono do veículo no cadastro.
- **Dias:** hoje e os seis seguintes, mais os dias adiante que tenham entrada. Quem não chegou nos
  últimos 30 dias fica em "Não vieram".

## Diferenças em relação ao protótipo

- **Dia** no formulário: sem ele, revisão marcada para daqui a um mês não teria onde entrar.
- **Cancelar** a entrada: o app já cancela, e sem isso a desistência ficaria na lista para sempre.
- **Não vieram:** entrada de dia passado sumiria da tela sem ter sido atendida nem cancelada.
- Sem número na aba: exigiria uma consulta em toda página do sistema, porque a aba vem do menu.
