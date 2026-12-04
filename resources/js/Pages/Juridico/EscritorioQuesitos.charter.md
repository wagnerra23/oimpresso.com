---
page: /juridico/escritorio/quesitos
component: resources/js/Pages/Juridico/EscritorioQuesitos.tsx
owner: wagner
status: draft
parent_module: Juridico
related_prototype: prototipo-ui/cowork/Wagner/prototipos/advpericia/Quesitos.dc.html
alcance:
  rota: /juridico/escritorio/quesitos
  rota_nome: juridico.escritorio.quesitos.index        # name() da rota — é o que o guard procura
  permission: juridico.access      # declarada em DataController::user_permissions
  menu_hook: Modules/Juridico/Http/Controllers/DataController.php::menuDoEscritorio
  pacote: juridico_escritorio              # superadmin_package
tier: B
related_us: [US-JURIDICO-017, US-JURIDICO-018]
charter_version: 1
---

# Page Charter — Juridico/EscritorioQuesitos (DRAFT · herda PT-01)

> Herda o Padrão de Tela **PT-01 Lista** (UI-0013). Desenho em
> `prototipo-ui/cowork/Wagner/prototipos/advpericia/Quesitos.dc.html` (AdvPerícia, ADR 0468). Sobe de `draft` → `live`
> com screenshot aprovado por Wagner. Contrato: [EscritorioQuesitos.casos.md](EscritorioQuesitos.casos.md).

## Mission

Mostrar ao escritório os modelos de quesitos da perícia por benefício, que a matriz do caso usa (US-JURIDICO-017).

## Goals — Features (faz)

- Lista os modelos do catálogo (incapacidade, PcD, BPC) com os benefícios em que valem e em quantos casos do escritório
- Mostra os quesitos do modelo escolhido com código, texto, origem e versão vigente
- "Provas que costumam responder": tipos de prova que ESTE escritório ligou com força forte ao quesito
- Avisa que o texto `guia` é redação própria com bases [a conferir] e que o oficial entra como modelo novo
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Editar texto de quesito (mudança = versão nova, US-JURIDICO-017)
- ❌ Número de outro escritório (contagens e tipos são da empresa da sessão)
- ❌ Texto que prometa resultado da perícia (OAB · ADR 0468)

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- ADR 0468 · SPEC US-JURIDICO-017/018 · LOTE-J2.md
