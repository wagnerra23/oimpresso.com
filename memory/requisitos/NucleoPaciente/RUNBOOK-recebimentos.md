---
title: "RUNBOOK — NucleoPaciente · caixa de entrada do destino (US-NP-008)"
module: NucleoPaciente
tela: NucleoPaciente/Recebimentos/Index
owner: W
status: rascunho
last_validated: "2026-11-30"
preconditions:
  - "pacote nucleopaciente_module ligado na empresa de destino"
  - "usuário com np.recebimento.decidir"
  - "um pacote pendente em np_recebimentos (enviado pelo job da US-NP-007)"
steps:
  - "abrir a caixa (GET nucleopaciente.recebimentos.index)"
  - "buscar e escolher o paciente desta clínica (GET nucleopaciente.recebimentos.pacientes)"
  - "aceitar (POST nucleopaciente.recebimentos.aceitar) ou recusar (POST nucleopaciente.recebimentos.recusar)"
related_adrs:
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
---

# RUNBOOK — caixa de entrada do destino

Tela nova (sem Blade legado): nasce Inertia em `Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Recebimentos/Index.tsx`,
dentro do AppShellV2. Charter e casos ao lado do `.tsx`. Aceitar materializa em `np_recursos_fhir` (+ `Provenance`);
recusar só registra a decisão.

## Rotas

| Rota | Método | Nome | Resposta |
|---|---|---|---|
| `/nucleo-paciente/recebimentos` | GET | `nucleopaciente.recebimentos.index` | página; lista deferida |
| `/nucleo-paciente/recebimentos/pacientes?q=` | GET | `nucleopaciente.recebimentos.pacientes` | JSON id + nome, até 20 |
| `/nucleo-paciente/recebimentos/{id}/aceitar` | POST | `nucleopaciente.recebimentos.aceitar` | volta; adulterado = erro `pacote`; já decidido 409 |
| `/nucleo-paciente/recebimentos/{id}/recusar` | POST | `nucleopaciente.recebimentos.recusar` | volta; já decidido 409 |

Sem login: 302 /login. Pacote desligado: 404. Sem permissão: 403. Recebimento ou paciente de outra empresa: 404.

## Smoke manual (biz=1, nunca biz=4)

1. Numa segunda empresa de teste, mandar um histórico para a biz=1 pelo portal (US-NP-005/007).
2. Na biz=1, abrir a caixa, buscar um paciente de teste e aceitar: o item some e a auditoria tem `aceite`.
3. Repetir com outro envio e recusar: o item some e nada entra em `np_recursos_fhir`.
