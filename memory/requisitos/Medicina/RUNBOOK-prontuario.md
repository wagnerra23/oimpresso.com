---
title: "RUNBOOK — Medicina · prontuário médico da linha de cuidado"
module: Medicina
tela: Medicina/Prontuario
owner: W
status: rascunho
last_validated: "2026-12-08"
preconditions:
  - "pacotes medicina_module e linhacuidado_module ligados na empresa"
  - "médico com perfil ativo (CRM) na equipe do plano no papel medico"
  - "um plano de cuidado do paciente em lc_planos"
steps:
  - "abrir o prontuário (GET medicina.prontuario)"
  - "registrar consulta SOAP, escores, alergias e medicamentos"
  - "publicar no plano da equipe o que o médico liberar (POST medicina.publicacoes.store)"
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0472-profissional-varias-associacoes-conselho-conferido-assinatura-icp
---

# RUNBOOK — prontuário médico

Tela nova (sem Blade legado): nasce Inertia em `resources/js/Pages/Medicina/Prontuario.tsx`, no AppShellV2,
padrão PT-03 Detalhe. Charter e casos ao lado do `.tsx`. Este RUNBOOK foi criado com a US-MED-014; as seções das
US-MED-001, 003 e 005 entraram antes dele.

## Rotas

| Rota | Método | Nome | O que faz |
|---|---|---|---|
| `/medicina/planos/{id}` | GET | `medicina.prontuario` | o prontuário; nota de psiquiatria só para médico |
| `/medicina/planos/{id}/registros` | POST | `medicina.registros.store` | consulta SOAP com CID-10 |
| `/medicina/planos/{id}/escores` | POST | `medicina.escores.store` | PHQ-9, GAD-7, ISI |
| `/medicina/planos/{id}/publicacoes` | POST | `medicina.publicacoes.store` | resumo e escores escolhidos vão ao plano da equipe |

## Como validar

1. Sem consentimento do paciente no plano, o cartão "Publicar para a equipe" avisa e não mostra o formulário.
2. Com consentimento, publicar um resumo com um escore marcado: aparece na linha do tempo do plano (LinhaCuidado).
3. Fisioterapeuta da equipe não publica pela Medicina (403).
