---
page: /meus-direitos/planos/{id}
component: resources/js/Pages/Direitos/Dossie.tsx
owner: wagner
status: draft
parent_module: Direitos
related_prototype: n/a (herda PT-03 Detalhe; segue o Padrão de Tela)
alcance:
  rota: /meus-direitos/planos/{id}
  rota_nome: direitos.dossie               # name() da rota — é o que o guard procura
  permission: direitos.access
  menu_hook: n/a (abre pela lista de dossiês — o id vai na URL)
  pacote: direitos_module
tier: B
related_us: [US-DIREITOS-003, US-DIREITOS-004, US-DIREITOS-006, US-DIREITOS-007, US-DIREITOS-009]
charter_version: 1
---

# Page Charter — Direitos/Dossie (DRAFT · herda PT-03)

> Herda o Padrão de Tela **PT-03 Detalhe** (UI-0013). Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Reunir num lugar os direitos de um paciente: o laudo conjunto (do ServicoSocial), os pedidos com situação e
linha do tempo, os documentos gerados e os atalhos para gerar documento e simular a LC 142 (ADR 0461).

## Goals — Features (faz)

- Laudo biopsicossocial conjunto lido do ServicoSocial pelo Model do dono: só situação e link; conteúdo e sigilo ficam lá
- Pedidos como cartões: preparando → protocolado → perícia marcada → decidido → recurso, com protocolo, perícia, decisão e prazo de recurso (referência; a carta manda)
- Mudar a situação grava o evento; perícia marcada e decisão avisam o paciente pelo WhatsApp quando ele pediu (contrato do núcleo, Modules/Whatsapp)
- Lista de modelos do gerador e dos documentos já gerados
- Aviso educativo visível
- Exportar o dossiê de direitos em PDF só com a autorização vigente do paciente no app (consentimento do NucleoPaciente); cada saída registrada na auditoria do núcleo (US-DIREITOS-009)

## Non-Goals — Features (NÃO faz)

- ❌ Copiar ou editar o laudo conjunto — é do ServicoSocial
- ❌ Exportar o dossiê para fora do sistema sem o consentimento registrado no NucleoPaciente (US-DIREITOS-009)
- ❌ Recurso pronto ou petição — é do advogado

## UX Targets

- Cabe em 1280px sem scroll horizontal; em telas estreitas, as colunas viram uma

## Refs

- Casos: [Dossie.casos.md](Dossie.casos.md) · Gerador: [Documento.charter.md](Documento.charter.md)
- ADR 0461 · SPEC US-DIREITOS-003/004/006/007/009 · RUNBOOK: [RUNBOOK-dossie.md](../../../../memory/requisitos/Direitos/RUNBOOK-dossie.md)
