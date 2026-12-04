---
page: /juridico/escritorio/plano
component: resources/js/Pages/Juridico/EscritorioPlano.tsx
owner: wagner
status: draft
parent_module: Juridico
related_prototype: prototipo-ui/cowork/Wagner/prototipos/advpericia/Plano.dc.html
alcance:
  rota: /juridico/escritorio/plano
  rota_nome: juridico.escritorio.gestao.plano
  permission: superadmin.access_package_subscriptions
  menu_hook: Modules/Juridico/Http/Controllers/DataController.php::menuDoEscritorio
  pacote: juridico_escritorio
tier: B
related_us: [US-JURIDICO-020]
charter_version: 1
---

# Page Charter — Juridico/EscritorioPlano (DRAFT · herda PT-03 Detalhe)

> Herda o Padrão de Tela **PT-03 Detalhe** (UI-0013). Desenho em
> `prototipo-ui/cowork/Wagner/prototipos/advpericia/Plano.dc.html`. Casos: [EscritorioPlano.casos.md](EscritorioPlano.casos.md).
> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Mostrar ao escritório o plano que ele assina e encaminhar a troca e o pagamento para a tela de assinatura do Superadmin, como nos outros módulos pagos (ADR 0468 · US-JURIDICO-020).

## Goals — Features (faz)

- Plano atual: pacote, situação, período de teste e vigência, lidos da assinatura do Superadmin
- Uso: casos do escritório (sem limite por caso) e usuários contra o limite do pacote
- Planos do AdvPerícia = pacotes do Superadmin com `juridico_escritorio`; escolher leva a `/subscription/{id}/pay`
- Faturas = histórico da assinatura da empresa da sessão; a tela de assinatura em `/subscription` tem o detalhe
- Abas da gestão: Plano e cobrança · Equipe e acessos · Auditoria
- PT-BR em todo label/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Cobrança nova, gateway novo ou preço calculado aqui: o texto do preço sai do mesmo formatador da tela de assinatura
- ❌ Valor ligado a caso, a êxito ou a honorário; repasse (OAB)
- ❌ Ver assinatura de outra empresa

## UX Targets

- Cabe em 1280px; os planos em três colunas

## Refs

- ADR 0468 · SPEC US-JURIDICO-020 · LOTE-J2.md
