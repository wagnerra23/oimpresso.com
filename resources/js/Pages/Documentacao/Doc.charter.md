---
page: /documentacao/{slug}
component: resources/js/Pages/Documentacao/Doc.tsx
related_runbook: memory/requisitos/Documentacao/RUNBOOK-doc.md
owner: wagner
status: draft
last_validated: "2026-12-17"
parent_module: Documentacao
related_us: [US-DOC-001]
related_prototype: prototipo-ui/cowork/Wagner/documentacao-page.jsx
tier: B
charter_version: 1
---

# Page Charter — Documentacao/Doc (DRAFT · carimbado do PT-03)

> Nascida do Padrão de Tela **PT-03 Detalhe** (UI-0013). Migração Blade→Inertia sob o contrato de
> paridade [ANTI-REGRESSAO-documentacao-blade.md](../../../../memory/requisitos/Documentacao/ANTI-REGRESSAO-documentacao-blade.md)
> (AR-DOC-030 a 034 e 051). Forma: o miolo de leitura do protótipo `documentacao-page.jsx` — meta,
> corpo, "Fonte dona deste texto", anterior/próximo e "Nesta página". Sobe de `draft` → `live` só
> com screenshot aprovado por [W].
>
> **Sem item de menu próprio, de propósito:** chega-se a esta tela pelo rail da capa, pela busca e
> por link de outro documento. A rota é a do acervo inteiro (`{slug}`), não uma tela do sidebar.

## Mission

Abrir um documento do acervo (ADR, reference, spec, runbook, briefing, charter, casos) com o mesmo
visual da leitura guiada, sem cópia: o que se lê é o arquivo do git renderizado.

## Goals — Features (faz)

- Renderiza o `content_md` do documento convertido **no servidor**, com links relativos resolvidos pela pasta do próprio documento
- Sumário "Nesta página" derivado dos títulos, recalculado a cada acesso
- Marca o documento aberto no rail e oferece anterior/próximo na ordem visível da lente ativa
- Falha honesta: 503 sem corpus; 404 para slug inexistente, de tipo fora da documentação ou com permissão exigida
- PT-BR em todo label e mensagem

## Non-Goals — Features (NÃO faz)

_Declarados por [W] em 2026-08-06 para a superfície inteira._

- ❌ **Não converte markdown no cliente**
- ❌ **Não amplia os tipos do acervo** — `session` e `handoff` ficam fora (é o `TIPOS_DOC` do controller)
- ❌ **Não manda o model inteiro pro cliente** — `doc` é moldado; `content_md`, `metadata`, `scope_required` e `admin_only` nunca saem no payload
- ❌ **Não é tela de escrita** — read-only; por isso **não** tem painel de ação FSM (o arquétipo PT-03 traz um; foi removido de propósito)

## Automation Anti-hooks

- ❌ Nenhum agente marca esta tela como validada sem o smoke real da rota e o preenchimento da coluna de verificação da lista anti-regressão

## UX Targets

- Cabe em 1280px sem scroll horizontal; tabela larga rola dentro da coluna de leitura

## Refs

- Padrão de Tela: PT-03 Detalhe · Constituição UI v2: UI-0013
- RUNBOOK: [RUNBOOK-doc.md](../../../../memory/requisitos/Documentacao/RUNBOOK-doc.md) · [RUNBOOK-documentacao.md](../../../../memory/requisitos/Documentacao/RUNBOOK-documentacao.md)
- Casos: [Doc.casos.md](Doc.casos.md)
