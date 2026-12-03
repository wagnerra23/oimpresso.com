---
id: requisitos-educacaofisica-briefing
module: EducacaoFisica
status: ativo
status_nota: "Planejado pela ADR 0461 (linha de cuidado multiprofissional da fibromialgia, decidida por [W] em 2026-12-01). Lote 7 em construção: US-EF-001, 002 e 003 no código."
updated_at: "2026-12-01"
owner: W
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# BRIEFING — Educação física (exercício para a vida toda e turmas)

## O que é

O exercício para a vida toda depois da alta da fisio: dose controlada pelo sintoma e turmas em grupo. Não concorre com EVO e Tecnofit em gestão de academia.

## Estado

- **Cifra em repouso (PR C1 · [ADR 0473](../../decisions/0473-campos-clinicos-cifrados-em-repouso.md)):** nota do ajuste de dose, resumo da alta e objetivo do plano grava cifrado (`App\Casts\CifradoEmRepouso`); o legado em texto puro segue legível e é cifrado por `clinico:cifrar-legado` onde o trigger deixa.

- **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — linha de cuidado multiprofissional da fibromialgia em módulos separados.
- **Especificação:** [SPEC](SPEC.md), US-EF-001 a US-EF-010: 5 do MVP (`todo`) e 5 do Premium (`backlog`).
- **Fronteira:** [SCOPE](SCOPE.md). Acesso a dado de outro módulo só pelo Model do módulo dono.
- **Código:** `Modules/EducacaoFisica` (pacote `educacaofisica_module`, desligado por padrão; depende do pacote do LinhaCuidado) com passagem da fisio e encaminhamento anexado, plano individual assinado com CREF (ou CREFITO no pilates) e termo da Res. CONFEF 542/2024, e motor de dose por regra explícita com a decisão registrada (US-EF-001, 002, 003). Telas `/educacao-fisica` e `/educacao-fisica/planos/{id}`, menu no grupo SAÚDE. Próximo: bateria de testes TC6, sentar-levantar e TUG com reavaliação (US-EF-004) e turmas com check-in por QR Code, lista de espera e retomada pelo WhatsApp (US-EF-005).
- **Roadmap:** lote 7, fase 2. Depende de: LinhaCuidado, Fisio (biblioteca de exercícios e app).
- **Lote C3 ([ADR 0472](../../decisions/0472-profissional-varias-associacoes-conselho-conferido-assinatura-icp.md)):** na associação com linha de cuidado, receber a passagem, prescrever e ajustar a dose exigem o conselho do papel conferido na consulta pública — CREF, ou CREFITO do fisioterapeuta no pilates (`EducacaoFisicaAcesso::podePrescrever`, usado pelas três ações e pela tela).

## Critério de pronto do MVP

Um paciente com alta da fisio entra numa turma, faz check-in por QR Code e tem a dose ajustada pela dor de 24 h.

## Normas

CONFEF 542/2024 (plano com CREF, termo de consentimento, prescrição remota até 30 dias), CONFEF 436/2022, TRF-1 jul/2026 (pilates também da fisio), LGPD.

## Riscos e pendências [a conferir]

Disputa entre CONFEF e COFFITO (perfis por conselho); IA que promete correção vira dispositivo médico; imagem da câmera é dado sensível, processar no aparelho.

## Fonte

Doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas" (https://claude.ai/artifact/EktCZqAaqfuxVRw5PXuaDn), aba do módulo e "Visão geral e comparativo", pesquisa de 2026-12-01.
