---
id: requisitos-nutricao-briefing
module: Nutricao
status: em-construcao
status_nota: "Planejado pela ADR 0461 (linha de cuidado multiprofissional da fibromialgia, decidida por [W] em 2026-12-01). Lote 4 em construção: US-NUT-001, 002 e 005 no código."
updated_at: "2026-12-24"
owner: W
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# BRIEFING — Nutrição (prontuário nutricional e diário cruzado com a dor)

## O que é

Prontuário do nutricionista com plano alimentar calculado e diário no app, cruzado com a dor. Construído dentro do oimpresso, sem integrar com outro sistema.

## Estado

- **US-NUT-013 (2026-12-24):** o plano é somado pela tabela de alimentos que a clínica importa, e o que falta na tabela aparece na conta. Nenhuma tabela vem no sistema, por causa da licença.
- **Cifra em repouso (PR C1 · [ADR 0473](../../decisions/0473-campos-clinicos-cifrados-em-repouso.md)):** texto do registro grava cifrado (`App\Casts\CifradoEmRepouso`); o legado em texto puro segue legível e é cifrado por `clinico:cifrar-legado` onde o trigger deixa.

- **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — linha de cuidado multiprofissional da fibromialgia em módulos separados.
- **Especificação:** [SPEC](SPEC.md), US-NUT-001 a US-NUT-012: 6 do MVP (`todo`) e 6 do Premium (`backlog`).
- **Fronteira:** [SCOPE](SCOPE.md). Acesso a dado de outro módulo só pelo Model do módulo dono.
- **Código:** `Modules/Nutricao` (pacote `nutricao_module`, desligado por padrão; depende do pacote do LinhaCuidado) com prontuário da Res. CFN 594/2017 sem exclusão, antropometria com IMC calculado e gráfico, e escrita só para nutricionista da equipe com CRN (US-NUT-001, 002, 005). Telas `/nutricao` e `/nutricao/planos/{id}`, menu no grupo SAÚDE. Próximo: recordatório 24h e plano alimentar (US-NUT-003, depende dos termos da TACO), diário no app cruzado com a dor (US-NUT-004) e termo de telenutrição com suplementos ICP-Brasil (US-NUT-006).
- **Roadmap:** lote 4, fase 1. Depende de: LinhaCuidado, Fisio (portal e app do paciente).
- **Lote C3 ([ADR 0472](../../decisions/0472-profissional-varias-associacoes-conselho-conferido-assinatura-icp.md)):** na associação com linha de cuidado, só escreve o nutricionista com CRN conferido na consulta pública (`NutricaoAcesso::podeEscrever`); o autor assina o registro com ICP-Brasil (`nutricao-registro`, UC-NUTP-06/07).

## Critério de pronto do MVP

O nutricionista monta um plano calculado com a TACO, o paciente registra refeições e sintomas no app, e a equipe vê peso e dor no mesmo painel.

## Normas

CFN 594/2017 (prontuário), 760/2023 (telenutrição: e-Nutricionista e termo antes do 1º atendimento), 656/2020 (suplementos), 680/2021 (fitoterapia), LGPD.

## Riscos e pendências [a conferir]

Erro de cálculo na base de alimentos; termos de reuso comercial da TACO; não prometer "dieta que cura".

## Fonte

Doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas" (https://claude.ai/artifact/EktCZqAaqfuxVRw5PXuaDn), aba do módulo e "Visão geral e comparativo", pesquisa de 2026-12-01.
