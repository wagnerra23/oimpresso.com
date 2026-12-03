---
id: requisitos-medicina-briefing
module: Medicina
status: ativo
status_nota: "Planejado pela ADR 0461 (linha de cuidado multiprofissional da fibromialgia, decidida por [W] em 2026-12-01). Lote 2 em construção: US-MED-001, 003 e 005 no código."
updated_at: "2026-12-01"
owner: W
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# BRIEFING — Medicina (prontuário médico da linha de cuidado)

## O que é

Prontuário do médico (reumatologista, médico da dor, clínico/MFC, psiquiatra), com receita pela Memed e o laudo médico da Lei 15.176/2025.

## Estado

- **Cifra em repouso (PR C1 · [ADR 0473](../../decisions/0473-campos-clinicos-cifrados-em-repouso.md)):** SOAP do registro (subjetivo, objetivo, avaliação, conduta, adendo) grava cifrado (`App\Casts\CifradoEmRepouso`); o legado em texto puro segue legível e é cifrado por `clinico:cifrar-legado` onde o trigger deixa.

- **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — linha de cuidado multiprofissional da fibromialgia em módulos separados.
- **Especificação:** [SPEC](SPEC.md), US-MED-001 a US-MED-014: 8 do MVP (3 `done`, 5 `todo`) e 6 do Premium (`backlog`).
- **Fronteira:** [SCOPE](SCOPE.md). Acesso a dado de outro módulo só pelo Model do módulo dono.
- **Código:** `Modules/Medicina` (pacote `medicina_module`, desligado por padrão; exige o `linhacuidado_module`) com perfil do médico (CRM), prontuário SOAP com CID-10, adendo, alergias, medicamentos em uso, PHQ-9/GAD-7/ISI calculados, WPI/SSS da avaliação assinada e log de acesso (US-MED-001, 003, 005). Telas `/medicina` e `/medicina/planos/{id}`, no grupo SAÚDE do menu. Próximo: receita pela Memed (US-MED-002, ponto de integração em `Contracts/PrescricaoEletronica.php`), laudo, exames e atestado (US-MED-004/006/007, dependem dos documentos do Fisio, lote G) e publicação no plano (US-MED-014, depende da US-LC-006).
- **Roadmap:** lote 2, fase 1. Depende de: LinhaCuidado, Fisio (Documentos e assinatura, lote G).
- **Lote C3 ([ADR 0472](../../decisions/0472-profissional-varias-associacoes-conselho-conferido-assinatura-icp.md)):** na associação com linha de cuidado, só escreve o médico com CRM conferido na consulta pública (`ConferenciaDoConselho`, porta em `MedicinaAcesso::medicoQueEscreve`); a consulta (inclusive a nota de psiquiatria) se assina com ICP-Brasil pelo serviço único da linha (`medicina-registro`, `Modules/Medicina/Services/RegistroAssinavel.php`).

## Critério de pronto do MVP

O médico atende, receita pela Memed, calcula o ACR 2016 e emite o laudo assinado que entra no laudo biopsicossocial.

## Normas

CFM 1.821/2007 (NGS2, guarda de 20 anos), CFM 2.299/2021 (ICP-Brasil com QR do ITI), CFM 2.314/2022 (telemedicina), RDC Anvisa 1.000/2025 (controle especial via SNCR), RDC 657/2022, LGPD.

## Riscos e pendências [a conferir]

Sem NGS2, vender como apoio ao prontuário; prescritor próprio é inviável pelo SNCR; dizer "escore calculado", nunca "diagnóstico"; confirmar se a Memed cobre o SNCR. A soma do ACR 2016 (WPI, SSS) é do núcleo regulado do DiagnosticoFibro (ADR 0458 D7): o Medicina só mostra a avaliação assinada de lá. Licença comercial do ISI [a conferir]. Laudo, exames e atestado esperam os documentos e a assinatura do Fisio (lote G, PR #11696).

## Fonte

Doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas" (https://claude.ai/artifact/EktCZqAaqfuxVRw5PXuaDn), aba do módulo e "Visão geral e comparativo", pesquisa de 2026-12-01.
