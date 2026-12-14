---
id: modules-associacoes-pages-associacoes-contratooperador-charter
page: /associacoes/contrato-operador
component: Modules/Associacoes/Resources/js/Pages/Associacoes/ContratoOperador.tsx
owner: wagner
related_us: [US-ASSOC-006]
status: draft
last_validated: "2026-12-04"
parent_module: Associacoes
related_prototype: "n/a (herda PT-02; segue o Padrão de Tela)"
related_adrs: [93, 463, 469]
alcance:
  rota: /associacoes/contrato-operador
  rota_nome: associacoes.contrato-operador
  permission: associacoes.access
  pacote: associacoes_module
tier: B
charter_version: 1
---

# Page Charter — Termo de operador dos dados (DRAFT)

> Nasce com a onda D (US-ASSOC-006). Casos: [`ContratoOperador.casos.md`](ContratoOperador.casos.md).

## Mission

A associação lê o termo de operador entre ela e a plataforma e aceita a versão atual, com o aceite registrado.

## Goals — Features (faz)

- Mostra o termo com a marca "MINUTA — revisão jurídica pendente" e a versão
- Registra o aceite com quem, quando, a versão e o hash do texto
- Pede aceite de novo quando a versão muda, sem apagar o anterior

## Non-Goals — Features (NÃO faz)

- Não escreve cláusula jurídica nova: o texto só repete o que as ADRs 0463 D1 e 0469 decidem
- A plataforma não aceita em nome da associação (ADR 0469 D6)

## UX Targets

- Padrão de tela PT-02; leitura em coluna única
