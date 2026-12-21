---
last_validated: "2026-12-06"
slug: runbook-comunicacao-visual-materiais
title: "RUNBOOK — /comunicacao-visual/materiais (Materiais e acabamentos)"
type: runbook
module: ComunicacaoVisual
page: /comunicacao-visual/materiais
component: resources/js/Pages/ComunicacaoVisual/Materiais.tsx
status: rascunho
updated_at: 2026-12-06
version: 0.1
owner: W
---

# RUNBOOK — /comunicacao-visual/materiais (Materiais e acabamentos)

> **F1 PLAN do MWART** ([ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md)) para tela
> **nova**, sem Blade anterior. Nasce da auditoria de uso de 2026-12-06 (BRIEFING §Auditoria, lacuna B2).
> Charter: [`Materiais.charter.md`](../../../resources/js/Pages/ComunicacaoVisual/Materiais.charter.md) · casos:
> [`Materiais.casos.md`](../../../resources/js/Pages/ComunicacaoVisual/Materiais.casos.md) · SPEC: US-COMVIS-002.

## 1. Estrutura

- Rota `GET /comunicacao-visual/materiais` → `CatalogoController@index` → `Inertia::render('ComunicacaoVisual/Materiais')`.
- Listas `materiais` e `acabamentos` e a `sugestao` do catálogo pronto são `Inertia::defer`.
- Gravar: `POST/PUT /comunicacao-visual/api/materiais[/{id}]`, `POST/PUT /comunicacao-visual/api/acabamentos[/{id}]`.
  Nada se apaga: sai de uso com `ativo: false`.
- "Catálogo pronto": `POST /comunicacao-visual/api/materiais/catalogo-pronto` → `CatalogoPronto::aplicar`. O servidor
  decide o que falta (`sugestao`), grava o preço confirmado e cria e liga o produto em m² (UC-CVCAT-04).

## 2. Semente por empresa (UC-CVCAT)

Até 2026-12-06 o `InstallController` semeava na empresa da sessão de quem instalava (o superadmin). Agora:
instalar só migra; a empresa recebe os materiais padrão ao abrir o módulo pela primeira vez (hub ou esta tela),
desde que quem abre seja usuário dela e não superadmin.

## 3. Valor

A tela grava o **preço de catálogo digitado** pela empresa. Não toca a conta do orçamento
(`OrcamentoCalculator`); a calculadora só lê o preço/m² como sempre leu.

## 4. Padrão de Tela

PT-01 Lista (UI-0013): PageHeader + abas do módulo (`ModuleTabs`) + duas `DataTable` + `Sheet` de edição.
Sem protótipo no espelho (o `comunicacao-visual-page.jsx` não desenha cadastro); forma vem do PT-01.
