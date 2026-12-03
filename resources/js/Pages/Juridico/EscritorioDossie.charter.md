---
page: /juridico/escritorio/casos/{id}/dossie
component: resources/js/Pages/Juridico/EscritorioDossie.tsx
owner: wagner
status: draft
parent_module: Juridico
related_prototype: prototipo-ui/cowork/Wagner/prototipos/advpericia/Dossie.dc.html
alcance:
  rota: /juridico/escritorio/casos/{id}/dossie
  rota_nome: juridico.escritorio.casos.dossie.show
  permission: juridico.access
  menu_hook: Modules/Juridico/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: juridico_escritorio
tier: B
related_us: [US-JURIDICO-019]
charter_version: 1
---

# Page Charter — Juridico/EscritorioDossie (DRAFT · herda PT-03 Detalhe)

> Herda o Padrão de Tela **PT-03 Detalhe** (UI-0013). Desenho em
> `prototipo-ui/cowork/Wagner/prototipos/advpericia/Dossie.dc.html`. Casos: [EscritorioDossie.casos.md](EscritorioDossie.casos.md).
> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Gerar o PDF que o advogado junta ao processo e leva para a perícia: sumário, resumo, matriz prova × quesito, linha do tempo, índice de provas com sha256 e os anexos na ordem do índice (ADR 0468 · US-JURIDICO-019).

## Goals — Features (faz)

- Prévia com a MESMA montagem do PDF (seções, matriz, índice), para o advogado conferir o que vai sair
- Só prova aceita pelo advogado (`leitura = conferida`) entra na prévia e no PDF; a matriz é recalculada sem as não aceitas
- Revisão obrigatória de quatro itens antes de gerar; o botão diz quantos faltam
- Cada geração é uma versão nova em `jr_dossies` (só inclusão) com o hash do PDF; as versões ficam listadas para baixar
- Ver a prévia, gerar e baixar ficam no registro de acesso (`jr_acessos`)
- Lacunas abertas avisam que saem marcadas como “sem prova”
- PT-BR em todo label/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Texto lido por IA/OCR ou prova não conferida no PDF (ADR 0468 D5)
- ❌ Valor de benefício, honorário ou êxito em qualquer parte do dossiê (OAB)
- ❌ Texto que prometa resultado da perícia
- ❌ Apagar ou editar uma versão gerada: gerar de novo cria a versão seguinte

## UX Targets

- Cabe em 1280px em três colunas (seções, prévia, revisão); a lista de versões vem abaixo

## Refs

- ADR 0468 · SPEC US-JURIDICO-019 · LOTE-J2.md
