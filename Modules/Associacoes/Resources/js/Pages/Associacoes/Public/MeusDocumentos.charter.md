---
id: modules-associacoes-pages-associacoes-public-meusdocumentos-charter
page: /associacoes/m/{token}/documentos
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Public/MeusDocumentos.tsx
related_prototype: "n/a (herda PT-02 Form/Drawer; segue o Padrão de Tela)"
owner: wagner
status: draft
last_validated: "2026-12-04"
parent_module: Associacoes
related_adrs: [463, 451]
tier: A
charter_version: 1
---

# Page Charter — Meus documentos e pedidos (DRAFT)

> Nasce com as US-ASSOC-007, 013 e 014 (onda C). Casos: [`MeusDocumentos.casos.md`](MeusDocumentos.casos.md). O registro de onde o pedido travou também é UC-AMB-50 em [`Membro.casos.md`](Membro.casos.md).

## Mission

A associada manda pelo celular o documento que a associação pede, sabe se foi aceito ou o que corrigir, e registra onde o pedido dela travou — sem nada ficar público.

## Goals — Features (faz)

- Enviar foto ou PDF do que é dela (identidade, residência, negativa) e ver a situação; recusa mostra o motivo
- Ver a conferência do laudo ("conferido: 6 de 7" e o que falta), nunca o conteúdo
- Registrar órgão, cidade, etapa, o que disseram e a foto da negativa

## Non-Goals — Features (NÃO faz)

- Nada sem o PIN (volta para a tela do PIN)
- Laudo, exame e receita não entram: ficam no app de saúde (núcleo do paciente)
- Nada publicado no site nem em rede social

## UX Targets

- Celular primeiro: 390 px sem rolagem lateral, alvos de 44 px, letra de 16 px, sem jargão
