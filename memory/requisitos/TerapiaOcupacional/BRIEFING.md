---
id: requisitos-terapiaocupacional-briefing
module: TerapiaOcupacional
status: ativo
status_nota: "Planejado pela ADR 0461 (linha de cuidado multiprofissional da fibromialgia, decidida por [W] em 2026-12-01). MVP do lote 8 no código: US-TO-001 a 005 e 011. Instrumentos desligados em produção até as licenças (LICENCAS.md); revisão da RT em REVISAO-RT.md."
updated_at: "2026-12-01"
owner: W
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# BRIEFING — Terapia ocupacional (funcionalidade para o laudo)

## O que é

Mede o que a Lei 15.176/2025 exige comprovar: trabalho, locomoção e autocuidado. Alimenta a parte funcional do laudo conjunto com série histórica, não com uma foto única.

## Estado

- **Cifra em repouso (PR C1 · [ADR 0473](../../decisions/0473-campos-clinicos-cifrados-em-repouso.md)):** texto do registro grava cifrado (`App\Casts\CifradoEmRepouso`); o legado em texto puro segue legível e é cifrado por `clinico:cifrar-legado` onde o trigger deixa.

- **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — linha de cuidado multiprofissional da fibromialgia em módulos separados.
- **Especificação:** [SPEC](SPEC.md), US-TO-001 a US-TO-010: 5 do MVP (`todo`) e 5 do Premium (`backlog`).
- **Fronteira:** [SCOPE](SCOPE.md). Acesso a dado de outro módulo só pelo Model do módulo dono.
- **Código:** `Modules/TerapiaOcupacional` (pacote `terapiaocupacional_module`, desligado por padrão; depende do pacote do LinhaCuidado) com prontuário da Res. COFFITO 415/2012 assinado e sem exclusão, WHODAS 2.0 (12 e 36), Barthel e Lawton com gráfico, e o mapa CIF que monta a seção funcional do laudo com série histórica (US-TO-001, 002, 003), ligada à seção da TO no laudo conjunto do ServicoSocial (US-TO-011). Telas `/terapia-ocupacional` e `/terapia-ocupacional/planos/{id}`, menu no grupo SAÚDE. Termo de telessaúde da Res. COFFITO 619/2025 aceito pelo paciente no app (US-TO-005) e diário de pacing com alerta de pico seguido de queda pelo WhatsApp (US-TO-004), por um cartão no portal do Fisio. Pendências: licenças dos instrumentos ([LICENCAS](LICENCAS.md)) e revisão da RT ([REVISAO-RT](REVISAO-RT.md)).
- **Roadmap:** lote 8, fase 2. Depende de: LinhaCuidado, ServicoSocial (laudo conjunto), Fisio (app).
- **Lote C3 ([ADR 0472](../../decisions/0472-profissional-varias-associacoes-conselho-conferido-assinatura-icp.md)):** na associação com linha de cuidado, só escreve o terapeuta ocupacional com CREFITO conferido na consulta pública (`TerapiaOcupacionalAcesso::podeEscrever`).

## Critério de pronto do MVP

O WHODAS aplicado em 3 momentos aparece em gráfico e pré-preenche a seção funcional do laudo conjunto com os códigos CIF.

## Normas

COFFITO 415/2012 (guarda de 5 anos) e 619/2025, CIF, LGPD.

## Riscos e pendências [a conferir]

Licenças da COPM e da MIF; pacing tem efeito modesto, não prometer resultado. WHODAS, Barthel e Lawton precisam de licença para uso em software comercial (pesquisa de 2026-12-02, [LICENCAS](LICENCAS.md)); ficam desligados em produção até cada uma. Mapa CIF, pontuação, termo e regra do alerta na revisão da RT ([REVISAO-RT](REVISAO-RT.md)).

## Fonte

Doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas" (https://claude.ai/artifact/EktCZqAaqfuxVRw5PXuaDn), aba do módulo e "Visão geral e comparativo", pesquisa de 2026-12-01.
