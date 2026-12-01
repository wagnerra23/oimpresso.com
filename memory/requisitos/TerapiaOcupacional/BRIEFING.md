---
id: requisitos-terapiaocupacional-briefing
module: TerapiaOcupacional
status: ativo
status_nota: "Planejado pela ADR 0461 (linha de cuidado multiprofissional da fibromialgia, decidida por [W] em 2026-12-01). Lote 8 em construção: US-TO-001, 002 e 003 no código."
updated_at: "2026-12-01"
owner: W
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# BRIEFING — Terapia ocupacional (funcionalidade para o laudo)

## O que é

Mede o que a Lei 15.176/2025 exige comprovar: trabalho, locomoção e autocuidado. Alimenta a parte funcional do laudo conjunto com série histórica, não com uma foto única.

## Estado

- **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — linha de cuidado multiprofissional da fibromialgia em módulos separados.
- **Especificação:** [SPEC](SPEC.md), US-TO-001 a US-TO-010: 5 do MVP (`todo`) e 5 do Premium (`backlog`).
- **Fronteira:** [SCOPE](SCOPE.md). Acesso a dado de outro módulo só pelo Model do módulo dono.
- **Código:** `Modules/TerapiaOcupacional` (pacote `terapiaocupacional_module`, desligado por padrão; depende do pacote do LinhaCuidado) com prontuário da Res. COFFITO 415/2012 assinado e sem exclusão, WHODAS 2.0 (12 e 36), Barthel e Lawton com gráfico, e o mapa CIF que monta a seção funcional do laudo com série histórica (US-TO-001, 002, 003). Telas `/terapia-ocupacional` e `/terapia-ocupacional/planos/{id}`, menu no grupo SAÚDE. Próximo: ligar a seção ao laudo conjunto quando o ServicoSocial entrar (US-TO-011), diário de pacing no app (US-TO-004) e termo de telessaúde (US-TO-005).
- **Roadmap:** lote 8, fase 2. Depende de: LinhaCuidado, ServicoSocial (laudo conjunto), Fisio (app).

## Critério de pronto do MVP

O WHODAS aplicado em 3 momentos aparece em gráfico e pré-preenche a seção funcional do laudo conjunto com os códigos CIF.

## Normas

COFFITO 415/2012 (guarda de 5 anos) e 619/2025, CIF, LGPD.

## Riscos e pendências [a conferir]

Licenças da COPM e da MIF; pacing tem efeito modesto, não prometer resultado. Registro do WHODAS na OMS antes de ligá-lo em produção; mapa CIF e domínio público do Barthel e do Lawton a conferir pela responsável técnica.

## Fonte

Doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas" (https://claude.ai/artifact/EktCZqAaqfuxVRw5PXuaDn), aba do módulo e "Visão geral e comparativo", pesquisa de 2026-12-01.
