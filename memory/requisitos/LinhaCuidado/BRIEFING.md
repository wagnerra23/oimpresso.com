---
id: requisitos-linhacuidado-briefing
module: LinhaCuidado
status: em-construcao
status_nota: "Planejado pela ADR 0461 (linha de cuidado multiprofissional da fibromialgia, decidida por [W] em 2026-12-01). Lote 1 em construção: US-LC-001, 002 e 004 no código."
updated_at: "2026-12-02"
owner: W
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0472-profissional-varias-associacoes-conselho-conferido-assinatura-icp
---

# BRIEFING — Linha de cuidado (núcleo multiprofissional)

## O que é

Núcleo que todos os módulos da linha de cuidado usam: paciente comum (sobre o NucleoPaciente), plano de cuidado, equipe, metas, instrumentos comuns e painel de evolução. Não tem prontuário de nenhuma profissão.

## Estado

- **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — linha de cuidado multiprofissional da fibromialgia em módulos separados.
- **Especificação:** [SPEC](SPEC.md), US-LC-001 a US-LC-015: 8 do MVP (`todo`) e 7 do Premium (`backlog`).
- **Fronteira:** [SCOPE](SCOPE.md). Acesso a dado de outro módulo só pelo Model do módulo dono.
- **Código:** `Modules/LinhaCuidado` (pacote `linhacuidado_module`, desligado por padrão) com plano, equipe por papel de conselho, coordenador, metas e log de acesso (US-LC-001, 002, 004). Telas `/linha-cuidado` e `/linha-cuidado/planos/{id}`. Próximo: instrumentos comuns (US-LC-003) e painel de evolução (US-LC-005), que dependem das decisões em "Riscos e pendências".
- **Empresa (lote T1, [ADR 0464](../../decisions/0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado.md)):** a linha de cuidado roda na empresa da associação; cada associação é uma empresa, então o isolamento entre associações é o escopo de empresa (ADR 0093). Provado por `LinhaCuidadoIsolamentoEntreAssociacoesContratoTest` para todo Model de LinhaCuidado, Medicina, Psicologia, Nutricao, ServicoSocial, EducacaoFisica, TerapiaOcupacional, Direitos, Juridico, NucleoPaciente e Associacoes. A rede (federação) vê só a CONTAGEM de planos ativos, pelo `AgregadoDaRede`. Profissional que atende duas associações entra com um login só e troca de associação pelo seletor de empresa (lote C3, abaixo).
- **Profissionais (lote C3 do VivaFibro, [ADR 0472](../../decisions/0472-profissional-varias-associacoes-conselho-conferido-assinatura-icp.md)):** um login em várias associações (convite + seletor de empresa, US-LC-016); registro do conselho conferido na consulta pública num serviço só, usado pelos 7 módulos de profissão (US-LC-017); assinatura ICP-Brasil do prontuário e do laudo conjunto, com hash e nova versão quando o documento muda (US-LC-018). Tela `/linha-cuidado/profissionais`. Manuais por profissão no modelo certo × errado em [manuais/](manuais/README.md).
- **Roadmap:** lote 1, fase 1. Depende de: NucleoPaciente.

## Critério de pronto do MVP

Um paciente com fibromialgia tem plano com metas de 3 profissionais, responde o FIQR nos marcos pelo app e a equipe vê a evolução num gráfico único.

## Normas

LGPD; Anvisa RDC 657/2022 (a calculadora ACR mostra "escore calculado", nunca "diagnóstico").

## Riscos e pendências [a conferir]

Licença comercial do FIQR e do FSQ obtida (decisão [W] 2026-12-08); enquadramento da calculadora ACR 2016 na Anvisa a confirmar. A soma do ACR 2016 (WPI, SSS, FSQ) mora hoje só no núcleo regulado do DiagnosticoFibro (ADR 0458 D7): conciliar com a ADR 0461 D8 antes da US-LC-003.

## Fonte

Doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas" (https://claude.ai/artifact/EktCZqAaqfuxVRw5PXuaDn), aba do módulo e "Visão geral e comparativo", pesquisa de 2026-12-01.
