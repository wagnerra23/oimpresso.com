---
id: modules-associacoes-pages-associacoes-cadastropelolink-charter
page: /associacoes/{id}/cadastro-pelo-link
component: Modules/Associacoes/Resources/js/Pages/Associacoes/CadastroPeloLink.tsx
related_prototype: n/a (herda PT-01 Lista; segue o Padrão de Tela)
related_us: [US-ASSOC-034]
owner: wagner
status: draft
last_validated: "2026-12-03"
parent_module: Associacoes
related_adrs: [93, 478]
alcance:
  rota: /associacoes/{id}/cadastro-pelo-link
  rota_nome: associacoes.cadastro-link
  permission: associacoes.access
  pacote: associacoes_module
tier: B
charter_version: 2
---

# Page Charter — /associacoes/{id}/cadastro-pelo-link (cartaz com QR)

> E1-01 · ADR 0478. Casos: [`CadastroPeloLink.casos.md`](CadastroPeloLink.casos.md).

## Mission

Quem cuida da associação imprime o cartaz com o QR (ou copia o link) e as pessoas se cadastram sozinhas.

## Goals — Features (faz)

- Mostrar o link e o QR da associação, prontos para imprimir ou copiar — UC-ACQ-01.
- Trocar o código quando o link vazar (o antigo para de abrir).
- Só quem edita e tem alcance vê; outra empresa não vê a associação (404) — UC-ACQ-02.

## Non-Goals — Features (NÃO faz)

- Não lista quem já entrou: isso é a lista de associadas. Aqui aparece só quem pediu e ainda não confirmou (UC-ACQ-03).

## Anti-hooks

- ⛔ O QR não carrega dado pessoal: só o código da associação.

## Refs

- ADR 0478 · `Modules/Associacoes/Http/Controllers/CadastroPeloLinkController.php`

## Alcance — notas

- Permissão: a rota passa pelo AssociacoesLiberado (pacote + associacoes.access); trocar o link exige associacoes.editar (ou superadmin), checado no CadastroPeloLinkController; a tela só abre a associação que está no alcance de quem pede.
