---
page: /meus-direitos
component: resources/js/Pages/Direitos/Index.tsx
owner: wagner
status: draft
parent_module: Direitos
related_prototype: n/a (herda PT-01 Lista; segue o Padrão de Tela)
alcance:
  rota: /meus-direitos
  rota_nome: direitos.index                # name() da rota — é o que o guard procura
  permission: direitos.access              # declarada em DataController::user_permissions
  menu_hook: Modules/Direitos/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: direitos_module                  # superadmin_package (premium, desligado por padrão)
tier: B
related_us: [US-DIREITOS-003, US-DIREITOS-006]
charter_version: 1
---

# Page Charter — Direitos/Index (DRAFT · herda PT-01)

> Herda o Padrão de Tela **PT-01 Lista** (UI-0013), no mesmo molde do `TerapiaOcupacional/Index`.
> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Ser a porta do premium de Direitos: os pacientes do alcance do usuário na linha de cuidado, cada um com o
seu dossiê, e os próximos prazos — perícias marcadas e prazos de recurso (ADR 0461 · US-DIREITOS-003/006).

## Goals — Features (faz)

- Lista os planos do alcance do LinhaCuidado (equipe do plano; carteira vê todos); a 99 nunca
- Pedidos e pedidos em andamento por paciente
- Próximos prazos ordenados por data, com link para o dossiê
- Atalhos para o guia gratuito e o simulador LC 142
- Menu "Direitos" no grupo REDE (ADR 0180/0462): dossiê com o premium; guia gratuito na empresa da rede sem o premium

## Non-Goals — Features (NÃO faz)

- ❌ Criar plano de cuidado ou equipe — é do LinhaCuidado
- ❌ Parecer jurídico, valor de benefício ou indicação de advogado

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Casos: [Index.casos.md](Index.casos.md) · Dossiê: [Dossie.charter.md](Dossie.charter.md)
- ADR 0461 · ADR 0462 (grupo REDE) · SPEC US-DIREITOS-003/006
