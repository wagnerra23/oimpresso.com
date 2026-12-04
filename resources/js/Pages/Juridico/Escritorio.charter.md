---
page: /juridico/escritorio
component: resources/js/Pages/Juridico/Escritorio.tsx
owner: wagner
status: draft
parent_module: Juridico
related_prototype: prototipo-ui/cowork/Wagner/prototipos/advpericia/Casos.dc.html
alcance:
  rota: /juridico/escritorio
  rota_nome: juridico.escritorio.casos.index        # name() da rota — é o que o guard procura
  permission: juridico.access      # declarada em DataController::user_permissions
  menu_hook: Modules/Juridico/Http/Controllers/DataController.php::menuDoEscritorio
  pacote: juridico_escritorio              # superadmin_package
tier: B
related_us: [US-JURIDICO-013, US-JURIDICO-014]
charter_version: 1
---

# Page Charter — Juridico/Escritorio (DRAFT · herda PT-01)

> Herda o Padrão de Tela **PT-01 Lista** (UI-0013). Desenho em
> `prototipo-ui/cowork/Wagner/prototipos/advpericia/Casos.dc.html` (AdvPerícia, ADR 0468). Sobe de `draft` → `live` com
> screenshot aprovado por Wagner.

## Mission

Ser a caixa de casos do escritório que assina o AdvPerícia: os casos dos próprios clientes, num lugar só (ADR 0468 · US-JURIDICO-014).

## Goals — Features (faz)

- Lista só os casos do escritório da empresa da sessão (`origem = escritorio`); o caso da associação (J1) nunca aparece
- Mostra cliente, benefício pretendido, situação e data de abertura; busca pelo nome do cliente
- Abre o caso ao clicar na linha
- Menu "Casos" no grupo JURÍDICO, com o pacote `juridico_escritorio` e a permissão `juridico.access`
- Aviso fixo de que a análise é do advogado e o sistema não indica nem promete resultado
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Vitrine, ranking, indicação de clientes ou advogados (OAB · ADR 0468 D6)
- ❌ Valor ligado ao resultado do caso
- ❌ Mostrar caso de outra empresa ou caso da associação

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- ADR 0468 · SPEC US-JURIDICO-013/014 · LOTE-J2.md
