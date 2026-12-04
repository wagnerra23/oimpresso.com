---
page: /juridico/escritorio/auditoria
component: resources/js/Pages/Juridico/EscritorioAuditoria.tsx
owner: wagner
status: draft
parent_module: Juridico
related_prototype: prototipo-ui/cowork/Wagner/prototipos/advpericia/Auditoria.dc.html
alcance:
  rota: /juridico/escritorio/auditoria
  rota_nome: juridico.escritorio.gestao.auditoria
  permission: user.view
  menu_hook: Modules/Juridico/Http/Controllers/DataController.php::menuDoEscritorio
  pacote: juridico_escritorio
tier: B
related_us: [US-JURIDICO-021]
charter_version: 1
---

# Page Charter — Juridico/EscritorioAuditoria (DRAFT · herda PT-01 Lista)

> Herda o Padrão de Tela **PT-01 Lista** (UI-0013). Desenho em
> `prototipo-ui/cowork/Wagner/prototipos/advpericia/Auditoria.dc.html`. Casos: [EscritorioAuditoria.casos.md](EscritorioAuditoria.casos.md).
> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Mostrar ao escritório quem leu prova, gerou dossiê ou exportou dado, a partir do registro de acesso só-inclusão (LGPD art. 37 · ADR 0468 · US-JURIDICO-021).

## Goals — Features (faz)

- Lista de `jr_acessos` dos casos do escritório e da própria gestão, da empresa da sessão, mais recentes primeiro (até 500 na tela)
- Filtros Tudo · Dado de saúde · Exportações · Consentimento, com contagem; busca por pessoa, caso ou ação
- Detalhe legível a partir dos ids gravados (nunca conteúdo)
- Exportar em CSV; a exportação também fica registrada
- PT-BR em todo label/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Editar ou apagar registro (só inclusão, trigger no MySQL)
- ❌ Registro de outra empresa
- ❌ Conteúdo de prova, dossiê ou CNIS no registro

## UX Targets

- Cabe em 1280px; filtros numa linha

## Refs

- ADR 0468 · SPEC US-JURIDICO-021 · LOTE-J2.md
