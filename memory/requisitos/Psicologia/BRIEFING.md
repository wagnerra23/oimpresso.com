---
id: requisitos-psicologia-briefing
module: Psicologia
status: ativo
status_nota: "Lote 3 em construção: US-PSI-001, 002 e 003 entregues em Modules/Psicologia; 004 e 005 planejadas (MVP todo); Premium backlog."
updated_at: "2026-12-01"
owner: W
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# BRIEFING — Psicologia (prontuário psicológico com sigilo em dois níveis)

## O que é

Prontuário psicológico com sigilo em dois níveis: um registro privado que só o psicólogo autor (e quem ele autorizar) vê, mais uma evolução para a equipe que ele mesmo publica.

## Estado

- **Cifra em repouso (PR C1 · [ADR 0473](../../decisions/0473-campos-clinicos-cifrados-em-repouso.md)):** texto da evolução para a equipe grava cifrado (`App\Casts\CifradoEmRepouso`); o legado em texto puro segue legível e é cifrado por `clinico:cifrar-legado` onde o trigger deixa.

- **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — linha de cuidado multiprofissional da fibromialgia em módulos separados.
- **Especificação:** [SPEC](SPEC.md), US-PSI-001 a US-PSI-010: 3 entregues, 2 do MVP (`todo`) e 5 do Premium (`backlog`).
- **Fronteira:** [SCOPE](SCOPE.md). Acesso a dado de outro módulo só pelo Model do módulo dono.
- **Código:** `Modules/Psicologia` (pacote `psicologia_module`, desligado por padrão; menu no grupo SAÚDE) com perfil CRP, registro privado cifrado por empresa, autorização entre psicólogos, evolução publicada para a equipe, exportação e log de acesso (US-PSI-001, 002, 003). Telas `/psicologia` e `/psicologia/planos/{id}`. Próximo: escalas (US-PSI-004) e documentos da Res. CFP 06/2019 (US-PSI-005).
- **Roadmap:** lote 3, fase 1. Depende de: LinhaCuidado.
- **Lote C3 ([ADR 0472](../../decisions/0472-profissional-varias-associacoes-conselho-conferido-assinatura-icp.md)):** na associação com linha de cuidado, só escreve o psicólogo da equipe com CRP conferido na consulta pública (`PsicologiaAcesso::podeEscrever`). O registro privado segue ilegível para Admin e superadmin, também pelo seletor de empresa e pelo convite de profissional (C3-06).

## Critério de pronto do MVP

A equipe vê só a evolução publicada, e um teste de acesso prova que nenhum outro papel lê o registro privado (`PsicologiaSigiloContratoTest`, UC-PSIP-01).

## Normas

CFP 001/2009 e 005/2010 (guarda de 5 anos), 06/2019 (documentos), 09/2024 (atendimento online), Código de Ética, SATEPSI, LGPD.

## Riscos e pendências [a conferir]

Mostrar a evolução na tela do plano do LinhaCuidado depende do consentimento LGPD (US-LC-006); licença do HADS e das escalas de sono; ICP-Brasil dos documentos; validar com o CRP-12.

## Fonte

Doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas" (https://claude.ai/artifact/EktCZqAaqfuxVRw5PXuaDn), aba do módulo e "Visão geral e comparativo", pesquisa de 2026-12-01.