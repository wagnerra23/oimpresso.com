---
id: modules-associacoes-pages-associacoes-documentos-charter
page: /associacoes/documentos
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Documentos.tsx
owner: wagner
related_us: [US-ASSOC-002]
status: draft
last_validated: "2026-12-02"
parent_module: Associacoes
related_prototype: "n/a (canvas aprovado por [W] em 2026-12-02 no artifact Associação: quadro AssocDocumentos — fora do prototipo-ui)"
related_adrs: [93, 358, 451, 469, 470]
alcance:
  rota: /associacoes/documentos
  rota_nome: associacoes.documentos
  permission: associacoes.access
  menu_hook: Modules/Associacoes/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: associacoes_module
tier: B
charter_version: 1
---

# Page Charter — /associacoes/documentos (DRAFT · documentos e diretoria)

> Nasce na ADR 0470 (canvas aprovado). Cada associação é uma empresa (D0). Casos: [`Documentos.casos.md`](Documentos.casos.md).

## Mission

Manter em dia os documentos que abrem portas (estatuto, ata, certidões) e a diretoria vigente.

## Goals — Features (faz)

- Grade com validade (vence em N dias até 30, vencido), abrir e tirar da lista — UC-ASSOCD-00.
- Enviar documento (volta para esta tela) — UC-ASSOCD-00.
- Trocar diretoria pela ata: nomes e cargos confirmados à mão — UC-ASSOCD-01.
- Regra da mensalidade e Dossiê pela mesma ficha — UC-ASSOCD-02, UC-ASSOCD-03.
- Painel da associação com dados, diretoria, regra, KPIs, documentos e atalhos — UC-ASSOCD-04.

## Non-Goals — Features (NÃO faz)

- ❌ Ler os nomes da ata automaticamente (IA) — fora deste lote.

## UX Targets

- Cabe em 1280px sem scroll horizontal; abas do módulo pelo `AssociacaoHeader` (ghosts do DataController); breadcrumb Associação › tela. Só tokens do Design System.

## Refs

- ADR 0470 · ADR 0469 · ADR 0451