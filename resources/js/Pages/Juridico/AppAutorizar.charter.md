---
page: /juridico/p/{token}
component: resources/js/Pages/Juridico/AppAutorizar.tsx
owner: wagner
status: draft
parent_module: Juridico
related_prototype: prototipo-ui/cowork/Wagner/prototipos/associacoes/AssocAppAdvogado.dc.html
alcance:
  rota: /juridico/p/{token}
  rota_nome: juridico.app.show
  permission: n/a (pública, sem login — o link, o PIN e o consentimento são os do app do paciente)
  pacote: juridico_module
tier: B
related_us: [US-JURIDICO-011]
charter_version: 1
---

# Page Charter — Juridico/AppAutorizar (DRAFT · app do paciente)

> Aberta pelo cartão "Meu advogado" do app do paciente (`/paciente/{token}`, ADR 0485 D4), com o mesmo token, PIN e
> consentimento. Moldura mobile-first do app, fora do AppShellV2. Âncora visual: o protótipo `AssocAppAdvogado.dc.html`.
> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

O próprio associado escolhe o advogado que vê o seu caso, marca o que ele vê e cancela quando quiser, sem intermediário
(US-JURIDICO-011 · LGPD art. 8º §5º e art. 18 IX). A regra é a mesma da equipe (`Autorizacoes`).

## Goals — Features (faz)

- Aviso fixo no topo: "Você pode levar o seu dossiê a qualquer advogado. A associação não indica advogado."
- "Quem pode ver o seu caso": as autorizações ativas do próprio associado, com o advogado, desde quando, o que vê e
  "Cancelar autorização" (o acesso do advogado cai na próxima requisição)
- "Autorizar um advogado": advogados ativos da associação em ordem alfabética, todos com o mesmo peso, só nome e OAB;
  partes que ele pode ver; "Autorizar" só com advogado e ao menos uma parte
- Rodapé: "Você pode cancelar quando quiser. O advogado perde o acesso na hora, e o registro de quem viu o quê continua guardado."
- Alvos de toque de 44px, PT-BR em todo texto, tokens do DS

## Non-Goals — Features (NÃO faz)

- ❌ Foto, nota, avaliação, contagem de casos, destaque ou ordem por métrica de advogado (Lei 8.906/94 art. 1º II, Provimento 205/2021)
- ❌ Indicar ou sugerir advogado
- ❌ Mostrar algo antes do PIN e do consentimento do app
- ❌ Mostrar autorização de outro associado

## UX Targets

- Cabe em 360px sem scroll horizontal

## Refs

- Casos: [AppAutorizar.casos.md](AppAutorizar.casos.md) · Tela da equipe: [Autorizacoes.charter.md](Autorizacoes.charter.md)
- ADR 0461 · ADR 0485 D4 · SPEC US-JURIDICO-011
