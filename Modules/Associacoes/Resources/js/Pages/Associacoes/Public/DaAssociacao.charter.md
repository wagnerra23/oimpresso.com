---
id: modules-associacoes-pages-associacoes-public-daassociacao-charter
page: /associacoes/m/{token}/descontos · /pesquisas · /aulas
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Public/DaAssociacao.tsx
related_prototype: "prototipo-ui/cowork/Wagner/prototipos/saude/AppAssociado.dc.html (telas descontos, pesquisa e grupos)"
owner: wagner
status: draft
last_validated: "2026-12-04"
parent_module: Associacoes
related_adrs: [483, 486, 488]
tier: A
charter_version: 1
---

# Page Charter — O que a associação oferece no app (DRAFT)

> Nasce com a onda D (US-ASSOC-044, 045 e 046). Casos: [`DaAssociacao.casos.md`](DaAssociacao.casos.md) e UC-AMB-60..64 em [`Membro.casos.md`](Membro.casos.md).

## Mission

O associado vê, pelo celular, os exames com desconto, a pesquisa da associação e as aulas em grupo do Premium.

## Goals — Features (faz)

- Descontos com parceiros: exame ou consulta por especialidade, parceiro, preço particular e com desconto, como usar, coleta em grupo e o caminho pelo SUS
- Voucher (US-ASSOC-048): pedir, ver a situação (liberado, esperando a associação, não aprovado, vencido) e abrir o liberado para imprimir ou salvar em PDF
- Pesquisa: responde se quiser, vê a resposta dele e retira
- Aulas em grupo: vê as aulas com vagas, entra depois da avaliação e sai quando quiser

## Non-Goals — Features (NÃO faz)

- Nada sem o PIN (volta para a tela do PIN)
- Não fala em plano de saúde nem em cobertura (US-ASSOC-044)
- Não mostra quem mais se inscreveu na aula (ADR 0483 D2.3)
- Não oferece compra nem mostra cadeado: sem Premium, as aulas não existem para o associado (ADR 0483 D4)
- O vídeo ao vivo da aula é outro lote
- Não libera voucher de parceiro marcado para aprovação sem a associação aprovar, nem com a mensalidade atrasada (US-ASSOC-048)

## UX Targets

- Celular primeiro: 390 px sem rolagem lateral, alvos de 44 px, letra de 16 px
