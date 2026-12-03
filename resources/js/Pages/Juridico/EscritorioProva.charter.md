---
page: /juridico/escritorio/casos/{id}/provas/{prova}
component: resources/js/Pages/Juridico/EscritorioProva.tsx
owner: wagner
status: draft
parent_module: Juridico
related_prototype: prototipo-ui/cowork/Wagner/prototipos/advpericia/ProvaAberta.dc.html
alcance:
  rota: /juridico/escritorio/casos/{id}/provas/{prova}
  rota_nome: juridico.escritorio.casos.provas.show        # name() da rota — é o que o guard procura
  permission: juridico.access      # declarada em DataController::user_permissions
  menu_hook: Modules/Juridico/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: juridico_escritorio              # superadmin_package
tier: B
related_us: [US-JURIDICO-016]
charter_version: 1
---

# Page Charter — Juridico/EscritorioProva (DRAFT · herda PT-03)

> Herda o Padrão de Tela **PT-03 Detalhe** (UI-0013). Desenho em
> `prototipo-ui/cowork/Wagner/prototipos/advpericia/ProvaAberta.dc.html`. Casos: [EscritorioProva.casos.md](EscritorioProva.casos.md).
> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Abrir uma prova do caso do escritório para o advogado ler o que a leitura automática (OCR) tirou do documento e conferir:
o que a IA leu é rascunho até ele aceitar, e só o texto conferido vai para o dossiê (ADR 0468 D5 · US-JURIDICO-016).

## Goals — Features (faz)

- Abre só prova de caso do escritório da empresa da sessão; outra empresa → 404; abrir grava em jr_acessos
- Texto lido com os trechos citados marcados e numerados; ao lado, tipo, data, especialidade, CID e os trechos
- Aviso de rascunho enquanto a leitura está `lida`; o advogado aceita ou corrige tipo, data e texto e marca como conferida
- Leitura pendente, desligada ou que falhou: diz o que aconteceu e deixa conferir pelo original
- "Abrir original" (download registrado), "Ler de novo" (só com o OCR ligado) e "Ver lacunas do caso"
- PT-BR em todo label/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Texto da IA no dossiê sem a conferência do advogado (ADR 0468 D5)
- ❌ Dizer se a prova basta, se há incapacidade ou prometer resultado (OAB)
- ❌ Citação que não está no texto lido (o serviço descarta antes de gravar)

## UX Targets

- Cabe em 1280px sem scroll horizontal; texto e conferência lado a lado a partir de `lg`

## Refs

- ADR 0468 · SPEC US-JURIDICO-016 · LOTE-J2.md onda 3
