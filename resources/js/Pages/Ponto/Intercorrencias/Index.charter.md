---
id: resources-js-pages-ponto-intercorrencias-index-charter
page: /ponto/intercorrencias
component: resources/js/Pages/Ponto/Intercorrencias/Index.tsx
related_prototype: prototipo-ui/cowork/Wagner/ponto-telas.jsx
owner: wagner
status: draft
last_validated: "2026-07-11"
parent_module: Ponto
related_us: [US-PONT-001]
related_adrs: [114, 101, 93, 182]
tier: B
charter_version: 1
---

# Page Charter — /ponto/intercorrencias (DRAFT)

> **Status:** draft criado em 2026-07-11 no lote de cobertura de charters. Wagner aprova **Non-Goals + Anti-hooks** ANTES de virar `status: live`.
>
> Backend: `Modules/Ponto/Http/Controllers/IntercorrenciaController@index` (rota `ponto.intercorrencias.index`, middleware `ponto.access`). Lista as intercorrências do business com filtros por estado e tipo.

---

## Mission
Lista das intercorrências (ocorrências de ponto) do business — ausências, atestados, esquecimentos, horas extras autorizadas — com o estado do fluxo de aprovação de cada uma. Serve pro RH acompanhar o pipeline (rascunho → pendente → aprovada/rejeitada → aplicada) e abrir o detalhe de cada item.

---

## Goals — Features (faz)
- Lista paginada (25/página) ordenada por data e criação (padrão), data mais antiga ou criadas por último, do business; busca por código, matrícula ou nome — no servidor, todas as páginas (onda F backend 2026-12-14, UC-INTIDX-05).
- Filtros por estado e por tipo (`PageFilters` + chips ativos removíveis + reset) via partial reload (`only: ['intercorrencias','filtros']`).
- Colunas: código, colaborador (nome+matrícula), tipo (rotulado), data, estado (`StatusBadge`) + badge de prioridade urgente, criada (humanizado).
- Empty state distinto para "sem itens" vs "sem resultado do filtro".
- Botão primário "Nova" → `/ponto/intercorrencias/create`; link "Ver" por linha → `Show`.

---

## Non-Goals — Features (NÃO faz)
- ❌ Não aprova/rejeita/submete a partir da lista (essas ações vivem no `Show`/Aprovações).
- ❌ Não edita intercorrência inline.
  — os dois itens acima estão **ratificados** por [W] como `D-INTERC-ACOES` (ATA-DECISOES-2026-09-14,
  bloco 2, linha 23): *"Submeter sem abrir o detalhe é decisão cega, e o Show já existe pra isso."*
  A linha da lista oferece só "Ver". Por R1 da ata, Non-Goal ratificado vira Pest GUARD: defendido
  por `UC-INTIDX-04` (`Modules/Ponto/Tests/Feature/IntercorrenciaContratoTest.php`, it
  `UC-INTIDX-04 · a linha da fila só oferece Ver — não submete nem edita`), que lê o fonte da
  `Index.tsx` e reprova rota `/submeter`, `/cancelar` ou `/edit`, qualquer `router.post|put|patch|delete`
  e os rótulos "Editar"/"Submeter" na lista. Região no map: `acao-por-linha`
  (`memory/requisitos/Ponto/intercorrencias-index.map.json`).
- ❌ Não mostra intercorrências de outro tenant — scope por `business_id` da sessão.
- ❌ Não aplica efeito na apuração — é só visão de acompanhamento.

---

## UX targets
- p95 < 1500ms (admin) ; cabe em 1280px (ROTA LIVRE) ; AppShellV2 + PageHeader canon (ADR 0182).

---

## Automation hooks (faz)
- Filtros aplicam partial reload seletivo, preservando estado/scroll.

---

## Anti-hooks (NÃO faz automaticamente)
- ❌ Não faz polling nem auto-refresh.
- ❌ Nenhuma mutação em GET — read-only.
- ❌ Filtrar não muda estado de nenhuma intercorrência.

---

## Pendências antes de `status: live`
- [ ] Wagner aprova Non-Goals + Anti-hooks
- [ ] Smoke visual 1280/1440 (screenshot) da lista + filtros + empty states
- [ ] Confirmar se a menção "submeter pelo app mobile" (empty state) reflete capacidade viva
