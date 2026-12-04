---
page: /juridico/escritorio/casos/{id}/importar
component: resources/js/Pages/Juridico/EscritorioImportar.tsx
owner: wagner
status: draft
parent_module: Juridico
related_prototype: prototipo-ui/cowork/Wagner/prototipos/advpericia/Importar.dc.html
alcance:
  rota: /juridico/escritorio/casos/{id}/importar
  rota_nome: juridico.escritorio.casos.importar        # name() da rota — é o que o guard procura
  permission: juridico.access      # declarada em DataController::user_permissions; aceitar/recusar pedem np.recebimento.decidir, convite pede np.convite.criar
  menu_hook: n/a (abre pelo caso do escritório — o id vai na URL)
  pacote: juridico_escritorio              # superadmin_package (+ nucleopaciente_module para receber)
tier: B
related_us: [US-JURIDICO-015]
charter_version: 1
---

# Page Charter — Juridico/EscritorioImportar (DRAFT · herda PT-03)

> Herda o Padrão de Tela **PT-03 Detalhe** (UI-0013). Desenho em
> `prototipo-ui/cowork/Wagner/prototipos/advpericia/Importar.dc.html` (AdvPerícia, ADR 0468). Contrato: [EscritorioImportar.casos.md](EscritorioImportar.casos.md).
> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Trazer para o caso do escritório o histórico que o próprio cliente decidiu enviar pelo NucleoPaciente — diário de dor e função,
escalas e documentos — sem que o escritório leia dado de outra empresa (ADR 0468 · ADR 0459 D2-D4 · US-JURIDICO-015).

## Goals — Features (faz)

- Abre com o caso pré-selecionado; caso de outra empresa ou da associação → 404
- Gera o convite do NucleoPaciente a partir do caso; o código aparece uma vez só
- Lista só os pacotes que chegaram pelos convites deste caso, com período coberto, registros funcionais, documentos e o que o cliente liberou
- Importar aceita o pacote pelo próprio NucleoPaciente, vinculado ao cliente do caso, e grava provas (`origem = pacote`) e eventos no caso
- Recusar recusa pelo NucleoPaciente e não grava nada no caso
- Aceite feito na caixa do NucleoPaciente também entra no caso, se o convite saiu dele e o paciente é o cliente do caso
- Leitura da tela, convite, importação e recusa gravam em `jr_acessos` (só ids)

## Non-Goals — Features (NÃO faz)

- ❌ Ler pacote, consentimento ou tabela de outra empresa
- ❌ Gravar no caso pacote pendente, recusado ou cancelado pela revogação
- ❌ Casar o pacote com o cliente por nome, CPF ou CNS (o vínculo é o convite do caso e o aceite)
- ❌ Copiar o arquivo do documento recebido (o binário fica no NucleoPaciente; a prova entra com o texto do recurso)

## UX Targets

- Cabe em 1280px sem scroll horizontal; ações Importar/Recusar visíveis sem rolar com um pacote selecionado

## Refs

- ADR 0468 · ADR 0459 · SPEC US-JURIDICO-015 · LOTE-J2.md onda 2

## Alcance — notas

- Permissão: abrir com juridico.access; aceitar e recusar pedem np.recebimento.decidir; convite pede np.convite.criar.
