---
title: "RUNBOOK — Fisio · enviar meu histórico para outra clínica (US-NP-005)"
module: Fisio
tela: Fisio/Public/EnvioHistorico
owner: W
status: rascunho
last_validated: "2026-11-29"
preconditions:
  - "pacote nucleopaciente_module ligado na empresa do link (origem)"
  - "paciente com link do portal, PIN aceito e teleatendimento vigente"
  - "código gerado pela clínica de destino (POST nucleopaciente.convites.store, US-NP-004)"
steps:
  - "abrir o portal e tocar Enviar para outra clínica (GET fisio.portal.envio.show)"
  - "informar o código, marcar o que enviar e aceitar o texto (POST fisio.portal.envio.store)"
related_adrs:
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
---

# RUNBOOK — enviar meu histórico

Tela nova (sem Blade legado): nasce Inertia em `Modules/Fisio/Resources/js/Pages/Fisio/Public/EnvioHistorico.tsx`,
fora do AppShellV2, como o portal. Charter e casos ao lado do `.tsx`. Grava só o consentimento
(`np_consentimentos`); o envio é o job da US-NP-007.

## Rotas

| Rota | Método | Nome | Quem |
|---|---|---|---|
| `/fisio/p/{token}/envio` | GET | `fisio.portal.envio.show` | paciente do link, com PIN |
| `/fisio/p/{token}/envio` | POST | `fisio.portal.envio.store` | paciente do link, com PIN — 201; código ruim 422 |
| `/fisio/p/{token}/envio/{consentimento}/revogar` | POST | `fisio.portal.envio.revogar` | paciente do link, com PIN — 200; autorização de outro paciente 404 (US-NP-009) |

Sem PIN aceito ou sem teleatendimento: 403. Link inválido ou pacote `nucleopaciente_module` desligado: 404.

## Smoke manual (biz=1, nunca biz=4)

1. Numa segunda empresa de teste, gerar um convite e anotar o código.
2. No portal de um paciente de teste da biz=1, tocar "Enviar para outra clínica", informar o código e confirmar: a tela diz que nada foi enviado ainda.
3. Repetir com um código errado: aparece "Código não encontrado, vencido ou já usado".
4. Em "Quem recebeu meus dados", conferir destino e situação; tocar "Revogar esta autorização": o pacote ainda pendente vira "Cancelado por você" (US-NP-009).
