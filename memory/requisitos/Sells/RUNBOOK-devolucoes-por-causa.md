---
slug: sells-runbook-devolucoes-por-causa
title: "Sells — Runbook do relatório de devoluções por causa /vendas/devolucoes/por-causa"
type: runbook
module: Sells
tela: SellReturn/PorCausa/Index
status: ativo
owner: W
last_validated: "2026-12-10"
date: 2026-12-10
preconditions:
  - "Permissão access_sell_return OU access_own_sell_return (a mesma da lista de devoluções)"
  - "Escopo business_id da sessão em toda query e JOIN (ADR 0093)"
  - "Tabelas devolucao_ocorrencias, devolucao_ocorrencia_itens (com causa) e devolucao_lancamentos"
steps:
  - "Serviço RelatorioDevolucaoPorCausa (só leitura) sobre RazaoDaDevolucao::partesPorOcorrencia"
  - "Controller DevolucaoPorCausaController@index com Inertia::defer do relatório"
  - "Page resources/js/Pages/SellReturn/PorCausa/Index.tsx + botão 'Por causa' na lista"
  - "Pest 98×99 em tests/Feature/Domain/Devolucao/DevolucaoPorCausaRelatorioTest.php (lane domain-pest)"
---

# RUNBOOK — Devoluções por causa (`/vendas/devolucoes/por-causa`)

> **Tipo:** tela nova, só leitura (não é migração de Blade).
> **Origem:** comparação da devolução com o mercado (2026-12-09) marcou como parcial o "relatório
> geral por causa": os totais por causa só existiam dentro de cada ocorrência, na aba Rastro.
> **Refs:** ADR 0465 (ocorrências) · ADR 0093 (multi-tenant) · `memory/requisitos/Sells/CASOS-USO-DEVOLUCAO.md`.
> **Por que mora em `Sells/`:** mesmo motivo do `RUNBOOK-sell-return-index.md` — a devolução é
> domínio de Vendas; o charter aponta este arquivo pelo campo `runbook:`.

## 1. Objetivo

Responder "quanto devolvemos e abatemos no período, e por culpa de quem" (Produção, Arte,
Comercial, Transporte, Cliente), sem abrir ocorrência por ocorrência.

## 2. Pré-condições

- A causa é gravada por parte do item desde a onda 4 (`devolucao_ocorrencia_itens.causa`) e copiada
  no razão (`devolucao_lancamentos.causa`). Ocorrência sem causa aparece em "Sem causa".
- Só leitura: nenhuma escrita em banco, nenhum backfill. Empresa 4 intocada.

## 3. Passo a passo

### 3.1 Regra da causa — reaproveitar a do Rastro

`RazaoDaDevolucao::partesPorOcorrencia($biz, $ocorrencias)` devolve as partes de várias ocorrências
com a MESMA regra do `rastro()`: do razão quando há lançamentos que valem (estornados saem); senão,
dos itens, com `valoresDasPartes` (rateio em centavos) e `efeitoDo`. O custo do retrabalho é o da
OS (`custoDaOs`), lido uma vez por OS. Duas consultas para todas as ocorrências.

### 3.2 Soma — `RelatorioDevolucaoPorCausa::gerar`

- Efetivadas: `efetivada_em` no período. Aguardando recebimento: estado `aguardando_recebimento`,
  ainda sem `efetivada_em`, `created_at` no período. Canceladas e rascunhos fora.
- Por causa: ocorrências (distintas), devolvido, abatido, valor (= devolvido + abatido) e custo da OS.
  Total do grupo conta cada ocorrência uma vez. Somas em centavos.
- Mês a mês: só efetivadas, todos os meses do período.
- Escopo: JOIN da venda com `business_id`; locais permitidos; filtro de local; "só as minhas".

### 3.3 Controller e Page

- `GET /vendas/devolucoes/por-causa?inicio=&fim=&local=` → `DevolucaoPorCausaController@index`.
  Período padrão = mês atual; invertido é desvirado; > 2 anos é cortado (aviso na tela).
- `relatorio` é `Inertia::defer` (a soma lê todas as ocorrências do período); `filtros`, `locais` e
  `so_as_minhas` vão na hora.
- Page `SellReturn/PorCausa/Index.tsx`: filtros (De, Até, Local, Ver, Este mês), uma tabela por
  grupo com linha de total e, com mais de um mês, a tabela "Mês a mês".
- Lista de devoluções ganha o botão "Por causa" no cabeçalho.

### 3.4 Testes

- Pest `DevolucaoPorCausaRelatorioTest` (98 × 99, conta à mão no cabeçalho): UC-DVCAU-01..05.
- Vitest `tests/js/devolucao-por-causa.test.tsx`: UC-DVCAU-01, 02, 03, 06 e UC-DVOC-38.

## 4. Fora deste PR

- Exportar (CSV/PDF), gráfico e filtro por motivo ou por vendedor.
- Relatório por causa das devoluções de compra (área `compra`).

## 5. Rollback

Reverter o PR: rota, controller, serviço e página são novos; o único método novo em código
existente (`partesPorOcorrencia`) não é chamado por mais ninguém. Nada grava, nada a desfazer no banco.
