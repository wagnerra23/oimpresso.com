---
page: /documentacao/buscar
component: resources/js/Pages/Documentacao/Busca.tsx
related_runbook: memory/requisitos/Documentacao/RUNBOOK-busca.md
owner: wagner
status: draft
last_validated: "2026-12-17"
parent_module: Documentacao
related_us: [US-DOC-001]
related_prototype: prototipo-ui/cowork/Wagner/documentacao-page.jsx
tier: B
charter_version: 1
---

# Page Charter — Documentacao/Busca (DRAFT · carimbado do PT-01)

> Padrão de Tela **PT-01 Lista** (UI-0013), dentro do shell da documentação. Migração Blade→Inertia
> sob o contrato de paridade [ANTI-REGRESSAO-documentacao-blade.md](../../../../memory/requisitos/Documentacao/ANTI-REGRESSAO-documentacao-blade.md)
> (AR-DOC-020 a 025). Forma: a página "Corpus" do protótipo `documentacao-page.jsx`, com o cartão
> `doc-hit` e o termo destacado. Sobe de `draft` → `live` só com screenshot aprovado por [W].
>
> **Desvio consciente do protótipo:** lá os chips de tipo e módulo filtram uma amostra local; aqui
> a busca é do servidor e os filtros não entram nesta migração (paridade com a Blade, que não os
> tinha). Entram como US nova, se [W] pedir.
>
> **Sem item de menu próprio, de propósito:** chega-se pela caixa de busca do rail da documentação.

## Mission

Achar um documento do acervo por termo, sem misturar diário de bordo (sessões e handoffs) com
documentação.

## Goals — Features (faz)

- Busca full-text no corpus sincronizado do git: `MATCH … AGAINST` **ou** `LIKE` no título, por relevância, até 25 resultados
- Cada resultado mostra tipo, módulo, caminho no git e um trecho com o termo destacado, e abre o documento
- Distingue três estados: índice indisponível · termo vazio · nada encontrado
- PT-BR em todo label e mensagem

## Non-Goals — Features (NÃO faz)

_Declarados por [W] em 2026-08-06 para a superfície inteira._

- ❌ **Não cria índice novo** — usa o `mcp_md_fulltext_idx` que já existe
- ❌ **Não simplifica a consulta para uma condição só** — sem o `LIKE`, "NFe" e "MCP" voltam vazios sem erro
- ❌ **Não colapsa "índice indisponível" em "nenhum resultado"** — HTTP 200 com estado próprio
- ❌ **Não amplia os tipos do acervo** — `session` e `handoff` ficam fora
- ❌ **Não é tela de escrita**

## Automation Anti-hooks

- ❌ Nenhum agente marca esta tela como validada sem o smoke real da rota contra o FULLTEXT do MySQL (o teste de CI roda em sqlite e prova a consulta enviada, não o resultado)

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Padrão de Tela: PT-01 Lista · Constituição UI v2: UI-0013
- RUNBOOK: [RUNBOOK-busca.md](../../../../memory/requisitos/Documentacao/RUNBOOK-busca.md) · [RUNBOOK-documentacao.md](../../../../memory/requisitos/Documentacao/RUNBOOK-documentacao.md)
- Casos: [Busca.casos.md](Busca.casos.md)
