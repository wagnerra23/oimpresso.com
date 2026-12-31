---
page: /meus-direitos/guia
component: resources/js/Pages/Direitos/Public/Guia.tsx
owner: wagner
status: draft
parent_module: Direitos
related_prototype: n/a (página pública mobile-first, no visual da área da associada)
alcance:
  rota: /meus-direitos/guia
  rota_nome: direitos.guia                 # name() da rota — é o que o guard procura
  permission: n/a (rota pública — sem login e sem pacote, throttle por IP)
  menu_hook: Modules/Direitos/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: nenhum                           # o premium é direitos_module; o guia é gratuito
tier: B
related_us: [US-DIREITOS-001, US-DIREITOS-002]
charter_version: 1
---

# Page Charter — Direitos/Public/Guia (DRAFT)

> Página pública fora do AppShellV2, no mesmo molde da área da associada (`Associacoes/Public/Membro`). Para quem entrou no
> sistema, a mesma página abre dentro do AppShellV2 (`MenuParaQuemEntrou`, UC-DRG-04): o menu a oferece e não pode deixar sem volta.
> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Ensinar a pessoa com fibromialgia a buscar os próprios direitos, de graça: o guia "Meus direitos com
fibromialgia" e um checklist de sim/não que mostra o que pode se aplicar, sem guardar dado pessoal
(ADR 0461 · US-DIREITOS-001/002).

## Goals — Features (faz)

- Guia com Lei 14.705/2023, Lei 15.176/2025, avaliação biopsicossocial, os 3 caminhos no INSS (benefício por incapacidade, LC 142, BPC/LOAS), identificação, isenções e prioridade, cada seção com a base legal
- Diz que o IFBr-M não tem decreto regulamentador e que CID isolado não basta (TJSC)
- Checklist com as regras do servidor (`ChecklistDireitos`), avaliado no navegador; respostas não saem do aparelho
- Cada caminho traz o porquê, o próximo passo e a lista de documentos
- Aviso educativo no topo e no fim; links para as leis da cidade e os modelos do site da Uniafibro
- Dentro do sistema, com o menu da empresa, para quem entrou (UC-DRG-04)
- Atalho para o dossiê só para quem tem o premium liberado

## Non-Goals — Features (NÃO faz)

- ❌ Parecer jurídico ou promessa de resultado
- ❌ Guardar ou enviar as respostas do checklist
- ❌ Valor em reais de benefício ou limite de isenção (mudam; fica com a fonte oficial)

## UX Targets

- Mobile-first: legível a 360px, botões Sim/Não com 44px de altura
- PT-BR em todo label e mensagem

## Refs

- Casos: [Guia.casos.md](Guia.casos.md)
- ADR 0461 · SPEC US-DIREITOS-001/002
