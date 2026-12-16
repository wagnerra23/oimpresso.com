---
slug: sells-runbook-devolucoes-ocorrencias
title: "Sells — Runbook da lista de ocorrências de devolução /vendas/devolucoes"
type: runbook
module: Sells
tela: SellReturn/Ocorrencias/Index
status: ativo
owner: W
last_validated: "2026-12-10"
date: 2026-12-10
preconditions:
  - "Permissão access_sell_return OU access_own_sell_return (esta só vê o que registrou)"
  - "Escopo business_id da sessão em toda query e JOIN (ADR 0093); locais permitidos ao usuário"
steps:
  - "Ler o charter e os casos ao lado da Page antes de mexer (UC-DVOC-*)"
  - "Valor e estoque só pelo serviço OcorrenciaDevolucaoVenda (o controller não calcula)"
  - "Bloco novo da gaveta = componente em Ocorrencias/_components + campo novo em `detalhe`"
  - "Cada mudança no .tsx: bump last_run + bloco REVALIDAÇÃO (G-6) no Index.casos.md"
---

# RUNBOOK — Lista de ocorrências de devolução (`/vendas/devolucoes`)

> **Tipo:** runbook de manutenção de tela já existente (a tela nasceu na onda 1 da ADR 0465 e
> cresceu por ondas). Este arquivo foi escrito em 2026-12-10, depois da tela: registra como ela é
> montada hoje para quem for mexer, não reconstrói o histórico.
> **Refs:** ADR 0465 (ocorrências) · ADR 0093 (multi-tenant) · `memory/requisitos/Sells/CASOS-USO-DEVOLUCAO.md`.
> **Por que mora em `Sells/`:** mesmo motivo do `RUNBOOK-sell-return-index.md`; o charter aponta
> este arquivo pelo campo `runbook:`.

## 1. Objetivo

Ver as devoluções de venda por estado e agir em cada uma pela gaveta, sem sair da lista.

## 2. Pré-condições

- Tabelas `devolucao_ocorrencias` e `devolucao_ocorrencia_itens` (e, por onda, `devolucao_lancamentos`,
  `devolucao_rmas`). Cada bloco da gaveta some sozinho quando a tabela ou o módulo dele falta.
- Escrita de valor e estoque: só `OcorrenciaDevolucaoVenda` (REGRA MESTRE de valor/estoque).

## 3. Como a tela é montada

### 3.1 Controller — `app/Http/Controllers/DevolucaoVendaController.php`

- `index`: props `abas`, `anteriores`, `kpis`, `ocorrencias` (paginado), `detalhe` (`?ver=`),
  `filtros`, `permissions`. Escopo em `base()`: empresa, área venda, locais permitidos e "só as minhas".
- Ações (JSON `{mensagem, ocorrencia}`): rascunho, concluir, confirmar, receber, cancelar, excluir,
  vale-troca, reembolso, boleto, documentos, NF-e (prévia e emissão), aprovar.
- RMA e relatório por causa têm controllers próprios (`DevolucaoRmaController`, `DevolucaoPorCausaController`).

### 3.2 Front — `resources/js/Pages/SellReturn/Ocorrencias/Index.tsx`

- Cabeçalho com "Por causa", "RMA", "Motivo → depósito" e "Nova devolução"; abas por estado; KPIs;
  `DataTable`; gaveta com os blocos de `_components/` (Rastro, Financeiro, Refazer/Abater, Alçada e
  Inspeção, RMA, Documentos).

### 3.3 Testes

- Pest em `tests/Feature/Domain/Devolucao/` (lane `domain-pest.yml`, tenants 98 × 99).
- Vitest em `tests/js/devolucao-*.test.tsx`.

## 4. Fora deste runbook

- O registro (`Registrar.tsx`) e a configuração (`Destinos.tsx`) têm charter e casos próprios.

## 5. Rollback

Cada onda é um PR próprio; reverter o PR da onda. Nada nesta lista grava sem passar pelo serviço.
