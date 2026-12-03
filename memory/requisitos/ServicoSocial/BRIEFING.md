---
id: requisitos-servicosocial-briefing
module: ServicoSocial
status: ativo
status_nota: "Lote 5 em construção (ADR 0461): laudo conjunto em seções, compartimento sigiloso e estudo/parecer social entregues em Modules/ServicoSocial; checklist de direitos e ficha CadÚnico planejados."
updated_at: "2026-12-01"
owner: W
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# BRIEFING — Serviço social e laudo biopsicossocial conjunto

## O que é

Serviço social mais o laudo biopsicossocial conjunto, em que cada profissional assina só a sua seção. É o módulo que fecha a equiparação a PcD da Lei 15.176/2025 e a carteira da FCEE.

## Estado

- **Cifra em repouso (PR C1 · [ADR 0473](../../decisions/0473-campos-clinicos-cifrados-em-repouso.md)):** conclusão do laudo e texto das seções grava cifrado (`App\Casts\CifradoEmRepouso`); o legado em texto puro segue legível e é cifrado por `clinico:cifrar-legado` onde o trigger deixa.

- **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — linha de cuidado multiprofissional da fibromialgia em módulos separados.
- **Especificação:** [SPEC](SPEC.md), US-SS-001 a US-SS-009: 001, 002 e 003 `done`; 004 e 005 do MVP `todo`; 4 do Premium (`backlog`).
- **Fronteira:** [SCOPE](SCOPE.md). Acesso a dado de outro módulo só pelo Model do módulo dono.
- **Código:** `Modules/ServicoSocial` (instalação 1-clique, pacote `servicosocial_module` desligado por padrão, menu no grupo Saúde) e telas `resources/js/Pages/ServicoSocial` (Index, Laudo, Caso). Inventário: [SUPERFICIE](SUPERFICIE.md).
- **Assinatura:** ICP-Brasil por CMS destacado (.p7s) do assinador do profissional; cadeia até a AC Raiz só com `SERVICOSOCIAL_ICP_CADEIA` configurado.
- **Roadmap:** lote 5, fase 1. Depende de: LinhaCuidado. Medicina, Psicologia e TO entram como fontes das seções quando existirem (lotes 2 e 3); até lá, texto livre do profissional.
- **Lote C3 ([ADR 0472](../../decisions/0472-profissional-varias-associacoes-conselho-conferido-assinatura-icp.md)):** a conferência do .p7s que nasceu aqui passou para o LinhaCuidado (`CmsDestacadoIcpBrasil`) e serve a todos; `AssinaturaIcpBrasil::verificar` delega a ela com a cadeia e o emissor do Serviço Social. Escrever no caso e nas seções do laudo exige o conselho da profissão conferido; o laudo conjunto concluído se assina por versão (`servicosocial-laudo`).

## Critério de pronto do MVP

Uma associação monta o laudo de um paciente com 4 seções assinadas por 4 profissionais e gera o dossiê para a carteira da FCEE.

## Normas

CFESS 557/2009 (laudo conjunto com parte destacada), 556/2009 (material sigiloso), Lei 15.176/2025 art. 1º-C, Lei 13.146/2015, LC 142/2013, Lei SC 18.928/2024 (TJSC: só o CID não basta).

## Riscos e pendências [a conferir]

IFBr-M sem decreto (sai como "subsídio técnico"); aceite do laudo de entidade pela FCEE e pelo INSS; validar com o CRESS-SC.

## Fonte

Doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas" (https://claude.ai/artifact/EktCZqAaqfuxVRw5PXuaDn), aba do módulo e "Visão geral e comparativo", pesquisa de 2026-12-01.

## Atualização 2026-12-03 · PR E1 (ADR 0478)

Entrou a parte "Encantar e vender": cadastro em 30 s pelo QR da associação, escalas no app antes da consulta, rascunho da Jana sempre marcado até revisão e assinatura, laudo conjunto com estado por seção e aviso "seu laudo ficou pronto", agenda em 3 toques com remarcar de um toque, rubrica de tecnologia do edital pela tabela aprovada e prontuário FHIR/PDF que vai e volta. Depende de C1–C4/U1 só por contratos (`EtapaDoLaudo`, `AvisaClienteWhatsapp`, `TabelaDePrecosAprovada`).
