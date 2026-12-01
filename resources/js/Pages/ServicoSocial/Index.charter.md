---
page: /servico-social
component: resources/js/Pages/ServicoSocial/Index.tsx
owner: wagner
status: draft
parent_module: ServicoSocial
related_prototype: n/a (herda PT-01 Lista; segue o Padrão de Tela)
alcance:
  rota: /servico-social
  rota_nome: servico-social.index        # name() da rota — é o que o guard procura
  permission: servicosocial.access      # declarada em DataController::user_permissions
  menu_hook: Modules/ServicoSocial/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: servicosocial_module              # superadmin_package
tier: B
related_us: [US-SS-001, US-SS-003]
charter_version: 1
---

# Page Charter — ServicoSocial/Index (DRAFT · herda o PT-01)

> Padrão de Tela **PT-01 Lista** (UI-0013 — herança de padrão, NÃO bespoke). Golden do arquétipo:
> [PT-01](../../../../memory/requisitos/_DesignSystem/padroes-tela/PT-01-Lista.md).
> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Ser a porta do Serviço social na linha de cuidado da fibromialgia: os laudos biopsicossociais
conjuntos ao alcance do usuário, o laudo novo, os casos do assistente social e, para o gestor, os
perfis CRESS e o desligamento com transferência do sigiloso (ADR 0461 · US-SS-001/003).

## Goals — Features (faz)

- Lista dos laudos conjuntos no alcance do LinhaCuidado (carteira ou equipe), com seções assinadas
- Iniciar o laudo de um plano aberto: seções obrigatórias (médico e assistente social) + as escolhidas
- Perfil CRESS do usuário e atalho para os casos em que ele é o assistente social
- Gestor: registrar perfil CRESS de outro usuário e o desligamento (substituto ou lacre para o CRESS)
- Aviso fixo: subsídio técnico, nunca certificação da deficiência; o laudo SES-SC do Fisio segue valendo
- Menu no grupo SAÚDE; cartões no padrão premium do Fisio (rótulo caixa-alta 12px/600, tokens do DS)
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Ler o sigiloso — só na tela do caso, só para assistente social (Res. CFESS 556/2009)
- ❌ Checklist de direitos e ficha socioeconômica — US-SS-004/005, próximo PR
- ❌ Dossiê para FCEE/INSS/Defensoria — US-SS-008 (Premium)

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Casos: [Index.casos.md](Index.casos.md) · Laudo: [Laudo.charter.md](Laudo.charter.md) · Caso: [Caso.charter.md](Caso.charter.md)
- ADR 0461 · SPEC US-SS-001, US-SS-003
