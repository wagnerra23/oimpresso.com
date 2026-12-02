---
slug: 0468-dossie-do-paciente-no-linhacuidado-emenda-0466
number: 468
title: "Dossiê do paciente mora no LinhaCuidado, em /linha-cuidado/pacientes/{id}, com o acesso do plano (emenda à ADR 0466)"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-02"
module: null
quarter: 2026-Q4
tags: [saude, paciente, linha-de-cuidado, dossie, nucleopaciente, fisio, tier-0]
supersedes: []
supersedes_partially: []
superseded_by: []
amends:
  - 0466-paciente-comum-no-nucleopaciente-emenda-0461
related:
  - 0466-paciente-comum-no-nucleopaciente-emenda-0461
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0467-sugestao-ia-ao-medico-impressa-e-origem-dos-dados-emenda-0458
  - 0093-multi-tenant-isolation-tier-0
pii: false
review_triggers:
  - "o lote N2 trocar o dono do paciente para o NucleoPaciente — conferir que só PacientesDaLinha mudou"
  - "um módulo de saúde precisar abrir o dossiê sem ter o pacote do LinhaCuidado"
---

# ADR 0468 — Onde mora o Dossiê do paciente (emenda à ADR 0466)

> **Status `aceito`.** Lote N3 da ADR 0466, pedido por [W] em 2026-12-02 com o desenho aprovado no
> canvas "Dossiê do paciente".

## Contexto

A ADR 0466 D5 diz que a ficha do paciente é o **Dossiê**, mas não diz em que módulo e em que rota ele
mora. O LinhaCuidado é o núcleo multiprofissional (ADR 0461) e já tem a regra de acesso ao caso
(`LinhaCuidadoAcesso`); o paciente ainda é do Fisio até o lote N2.

## Decisão

1. O Dossiê mora no **LinhaCuidado**: rota `/linha-cuidado/pacientes/{id}` (`linha-cuidado.paciente.dossie`),
   tela `LinhaCuidado/Dossie`.
2. **Acesso = o do plano:** pacote `linhacuidado_module` + `linhacuidado.access`; com
   `linhacuidado.carteira`, qualquer paciente da empresa; sem ela, só pacientes de planos em que o
   usuário está na equipe. Outra empresa ou fora do alcance → 404 (ADR 0093). Abrir grava
   `dossie_visto` no log do plano.
3. O paciente é lido só pela porta `PacientesDaLinha` (hoje Models do Fisio). No N2 muda só essa
   classe; a rota fica.
4. Até o N2, "Pacientes" do grupo SAÚDE segue abrindo `/fisio/pacientes`; a lista e a ficha do Fisio
   ganham o link "Dossiê".
5. O Direitos entra sem dependência dura (só se a classe existir e o módulo estiver liberado). Registro
   de psicologia não entra (ADR 0461 D4). A origem de cada dado segue a ADR 0467 D1: documento
   anexado ou enviado pelo app é `manual · não conferido`.

## Consequências

- Uma rota só para o dossiê, estável entre N2 e N3.
- Quem não tem o pacote do LinhaCuidado não vê o dossiê, mesmo com o Fisio.
