---
page: /juridico/p/{token}
component: resources/js/Pages/Juridico/Public/MeuAdvogado.tsx
owner: wagner
status: draft
parent_module: Juridico
related_prototype: n/a (segue a moldura do app do paciente, mobile-first, como TerapiaOcupacional/Public/Diario)
alcance:
  rota: /juridico/p/{token}
  rota_nome: juridico.portal.show
  permission: n/a (pública, sem login — o link e o PIN são os do app do paciente, NucleoPaciente)
  pacote: juridico_module
tier: B
related_us: [US-JURIDICO-011, US-JURIDICO-007]
charter_version: 1
---

# Page Charter — Juridico/Public/MeuAdvogado (DRAFT · app do paciente)

> Aberta pelo cartão "Meu advogado" do app do paciente (contrato `CartaoDoPortal` do NucleoPaciente, ADR 0485 D4),
> com o mesmo token e PIN. Moldura mobile-first do app, fora do AppShellV2. Sobe de `draft` → `live` com screenshot
> aprovado por Wagner.

## Mission

O próprio associado escolher o advogado da associação, marcar o que ele pode ver e revogar quando quiser, sem
intermediário (ADR 0461 · US-JURIDICO-011 · LGPD art. 7º I, 8º §5º e 18 IX); e pedir o aviso das datas de perícia,
recurso e audiência pelo WhatsApp (US-JURIDICO-007).

## Goals — Features (faz)

- Mostra quem pode ver o caso (ativas e revogadas), o que cada advogado vê e desde quando
- Autoriza com a mesma regra da equipe (`Autorizacoes`): advogado da lista, partes liberadas, para quê e a confirmação
  de que a escolha é do associado; o caso nasce para o advogado
- Revoga: o advogado deixa de ver na próxima requisição
- Pede ou cancela o aviso das datas pelo WhatsApp, por autorização ativa
- Lembra que escolher é opcional e que o associado pode levar o dossiê a qualquer advogado ou à Defensoria
- Alvos de toque de 44px, PT-BR em todo texto, tokens do DS

## Non-Goals — Features (NÃO faz)

- ❌ Sugerir, ordenar por mérito, avaliar, destacar ou mostrar preço de advogado (OAB: Lei 8.906/94 art. 1º II,
  Provimento 205/2021) — lista alfabética, só nome e OAB
- ❌ Mostrar algo antes do PIN do app
- ❌ Mostrar advogado de outra associação
- ❌ Conteúdo jurídico na mensagem do aviso — só a data e o que levar

## UX Targets

- Cabe em 360px sem scroll horizontal

## Refs

- Casos: [MeuAdvogado.casos.md](MeuAdvogado.casos.md) · Registro pela equipe: [../Autorizacoes.charter.md](../Autorizacoes.charter.md)
- ADR 0461 · ADR 0485 D4 · SPEC US-JURIDICO-011, US-JURIDICO-007
