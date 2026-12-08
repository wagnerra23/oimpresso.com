---
page: /juridico/escritorio/casos/{id}
component: resources/js/Pages/Juridico/EscritorioCaso.tsx
owner: wagner
status: draft
parent_module: Juridico
related_prototype: prototipo-ui/cowork/Wagner/prototipos/advpericia/Caso.dc.html
alcance:
  rota: /juridico/escritorio/casos/{id}
  rota_nome: juridico.escritorio.casos.show        # name() da rota — é o que o guard procura
  permission: juridico.access      # declarada em DataController::user_permissions
  menu_hook: n/a (abre pela lista de Casos do escritório — o id vai na URL)
  pacote: juridico_escritorio              # superadmin_package
tier: B
related_us: [US-JURIDICO-013, US-JURIDICO-014, US-JURIDICO-021]
charter_version: 1
---

# Page Charter — Juridico/EscritorioCaso (DRAFT · herda PT-03)

> Herda o Padrão de Tela **PT-03 Detalhe** (UI-0013). Desenho em
> `prototipo-ui/cowork/Wagner/prototipos/advpericia/Caso.dc.html` e nas telas de aba ao lado (CasoProvas, Matriz, Lacunas,
> LinhaTempo, Dossie). Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Reunir num lugar só tudo o que o caso do escritório precisa para a perícia: provas, matriz de quesitos, lacunas, linha do tempo e
dossiê (ADR 0468 · US-JURIDICO-013/014).

## Goals — Features (faz)

- Abre só o caso do escritório da empresa da sessão; outra empresa ou caso da associação → 404
- Cabeçalho com cliente, benefício pretendido e situação
- Uma aba por parte do caso (Visão geral, Provas, Matriz, Lacunas, Linha do tempo, Dossiê), cada uma preenchida pela sua onda do
  lote J2; sem dado, a aba diz o que falta e qual é a próxima ação
- Encerrar o caso com um resultado da lista e exportar o caso inteiro num .zip (dados, provas, matriz, dossiês, registro de acesso); encerrar não apaga nada (US-JURIDICO-021)
- Aviso fixo de que a análise é do advogado
- PT-BR em todo label/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Número inventado em aba sem dado (completude, lacunas): sem prova, a aba diz que falta
- ❌ Texto da IA no dossiê sem a conferência do advogado (ADR 0468 D5)
- ❌ Abrir caso de outra empresa ou da associação

## UX Targets

- Cabe em 1280px sem scroll horizontal; as 6 abas ficam visíveis

## Refs

- ADR 0468 · SPEC US-JURIDICO-013/014 · LOTE-J2.md
