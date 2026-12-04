---
page: /juridico/escritorio/equipe
component: resources/js/Pages/Juridico/EscritorioEquipe.tsx
owner: wagner
status: draft
parent_module: Juridico
related_prototype: prototipo-ui/cowork/Wagner/prototipos/advpericia/Equipe.dc.html
alcance:
  rota: /juridico/escritorio/equipe
  rota_nome: juridico.escritorio.gestao.equipe
  permission: user.view
  menu_hook: Modules/Juridico/Http/Controllers/DataController.php::menuDoEscritorio
  pacote: juridico_escritorio
tier: B
related_us: [US-JURIDICO-020]
charter_version: 1
---

# Page Charter — Juridico/EscritorioEquipe (DRAFT · herda PT-01 Lista)

> Herda o Padrão de Tela **PT-01 Lista** (UI-0013). Desenho em
> `prototipo-ui/cowork/Wagner/prototipos/advpericia/Equipe.dc.html`. Casos: [EscritorioEquipe.casos.md](EscritorioEquipe.casos.md).
> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Mostrar quem do escritório acessa o Jurídico, com que papel e registro na OAB, usando os usuários e papéis da própria empresa (ADR 0468 · US-JURIDICO-020).

## Goals — Features (faz)

- Pessoas da empresa da sessão (usuários, sem comissionados), papel Spatie sem o sufixo `#biz`, OAB ativa e último acesso ao Jurídico
- Quem tem `juridico.access` acessa todos os casos do escritório; quem não tem, nenhum
- Limite de usuários do pacote; no limite, aviso para mudar de plano
- Convidar, editar e ajustar papéis levam às telas de usuários e de papéis
- PT-BR em todo label/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Tabela nova de equipe ou de papel: são os usuários e papéis do núcleo
- ❌ Listar pessoa de outra empresa
- ❌ Ranking, nota ou destaque de advogado (OAB)

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- ADR 0468 · SPEC US-JURIDICO-020 · LOTE-J2.md
