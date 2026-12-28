---
page: /estoque/contagens
component: resources/js/Pages/Estoque/Contagem/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Estoque
related_prototype: n/a (herda PT-01 Lista; segue o Padrão de Tela)
alcance:
  rota: /estoque/contagens
  rota_nome: estoque.contagens.index
  permission: estoque.contar ou estoque.aprovar_contagem
  menu_hook: Contagem de estoque (AdminSidebarMenu, só com a chave `contagem_de_estoque` da empresa)
tier: B
charter_version: 1
related_us: [US-ESTOQUE-002]
---

# Charter — Contagem de estoque (`/estoque/contagens`)

> Tela do `ContagemInventarioService`, que já contava e aprovava sem rota. Atrás da chave
> `contagem_de_estoque` (RegrasDaLoja), desligada por padrão: desligada, 404.

**Permissão:** estoque.contar (abrir, contar, fechar) · estoque.aprovar_contagem (diferenças, recontar, aprovar) · **Casos:** [Index.casos.md](Index.casos.md)

## Mission

Contar o estoque aos poucos, por setor, sem fechar a loja.

## Goals — Features (faz)

- G1 Lista das contagens das lojas do usuário, com setor, itens e situação (contando, espera aprovação, estoque ajustado, cancelada); as abertas primeiro.
- G2 Nova contagem: loja e o que contar (um setor por categoria, marca ou coleção; os mais vendidos; a loja inteira).
- G3 Sugestão do dia: os itens que somam 80% do faturamento da loja em 90 dias, até 50 por vez, sem os contados nos últimos 7 dias. Com a chave `contagem_rotativa`, a lista do dia é a da curva ABC (A a cada 30 dias, B 90, C 180), a mais atrasada primeiro, e a tela mostra quanto de cada classe está em dia.
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Não abre duas contagens ao mesmo tempo na mesma loja (várias pessoas contam na mesma).
- ❌ Não mexe no saldo: isso é só na aprovação, em [Show](Show.charter.md).
- ❌ Coleção só aparece quando há produto com coleção no cadastro.

## UX Targets

- Cabe em 1280px sem scroll horizontal e funciona no celular

## Refs

- Testes: `tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php` · `tests/js/contagem-de-estoque.test.tsx`.
