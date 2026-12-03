---
id: requisitos-direitos-briefing
module: Direitos
status: ativo
status_nota: "Planejado pela ADR 0461 (linha de cuidado multiprofissional da fibromialgia). Lote D1: US-DIREITOS-001 a 007 no código."
updated_at: "2026-12-02"
owner: W
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0462-sidebar-grupos-saude-e-rede-emenda-0180
---

# BRIEFING — Direitos (paciente e associação)

## O que é

Ensina a pessoa com fibromialgia a buscar os próprios direitos e gera os documentos, com instrução de
preenchimento campo a campo. Duas camadas: a informação geral é gratuita e pública; o que é personalizado com
os dados da pessoa é premium.

## Estado

- **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — linha de cuidado multiprofissional da fibromialgia em módulos separados.
- **Especificação:** [SPEC](SPEC.md), US-DIREITOS-001 a US-DIREITOS-012: 7 entregues no lote D1, 2 do MVP planejadas (`todo`) e 3 do Premium (`backlog`).
- **Fronteira:** [SCOPE](SCOPE.md). Acesso a dado de outro módulo só pelo Model do módulo dono.
- **Código:** `Modules/Direitos`. Gratuito e público: `/meus-direitos/guia` (guia + checklist, sem dado guardado). Premium (pacote `direitos_module`, desligado por padrão; depende do pacote do LinhaCuidado): `/meus-direitos` (dossiês e próximos prazos), `/meus-direitos/planos/{id}` (dossiê com o laudo conjunto do ServicoSocial, pedidos e documentos), gerador com 6 modelos e exemplo CERTO × ERRADO, simulador da LC 142 (só tempo) e avisos de perícia e decisão pelo WhatsApp via contrato `AvisaClienteWhatsapp`. Menu "Direitos" no grupo REDE.
- **Roadmap:** lote D1. Próximo: lembretes agendados (US-DIREITOS-008) e exportação do dossiê com consentimento (US-DIREITOS-009).

## Critério de pronto do MVP

Uma associada gera o requerimento da carteira FCEE e o guia do pedido no INSS já preenchidos, com o dossiê anexado, sem ajuda.

## Normas

Lei 14.705/2023, Lei 15.176/2025, Lei 13.146/2015, LC 142/2013 e Decreto 3.048/1999 (art. 70-E), Lei 8.742/1993 (BPC), Lei 8.906/1994 (art. 1º, II — consultoria é privativa de advogado), LGPD.

## Riscos e pendências [a conferir]

- Textos do guia e dos modelos: revisão da assessoria jurídica da Uniafibro antes de divulgar fora do sistema.
- Fatores de conversão do Decreto 3.048/1999, art. 70-E, e a leitura pós-EC 103/2019: conferir.
- Requerimento da CIPF: usar o formulário vigente da FCEE quando houver; Deliberação 500/CIB/2026 e Nota Técnica Conjunta 001/2026 SES/FCEE a conferir.
- IFBr-M sem decreto regulamentador e CID isolado não basta (TJSC): o guia diz isso; acompanhar mudança.

## Fonte

Doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas" (https://claude.ai/artifact/EktCZqAaqfuxVRw5PXuaDn), aba Módulos › Direitos.
