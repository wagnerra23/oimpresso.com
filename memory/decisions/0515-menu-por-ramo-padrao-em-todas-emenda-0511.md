---
slug: 0515-menu-por-ramo-padrao-em-todas-emenda-0511
number: 515
title: "Menu por ramo é o menu de todas as empresas, sem a opção de voltar para a pessoa; a equipe desfaz por empresa (emenda 0511)"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-31"
module: core
quarter: 2026-Q4
tags: [navegacao, menu, shell]
supersedes: []
supersedes_partially: []
amends: ["0511-menu-por-ramo-atras-de-chave-por-empresa"]
superseded_by: []
related:
  - "0511-menu-por-ramo-atras-de-chave-por-empresa"
  - "0093-multi-tenant-isolation-tier-0"
pii: false
review_triggers:
  - "30 dias sem nenhuma empresa com `menu_anterior` ligada: apagar o menu anterior do código"
  - "Uma empresa precisar voltar ao menu anterior"
---

# ADR 0515 · Menu por ramo em todas as empresas (emenda 0511)

> **Status: proposta.** [W] pediu em 2026-12-31: o menu novo como padrão em todos, sem opção de voltar. O merge do [W] confirma.

## Contexto

A [ADR 0511](./0511-menu-por-ramo-atras-de-chave-por-empresa.md) pôs o menu por ramo atrás de uma chave por empresa, desligada, com
o menu anterior a um clique em cada navegador (itens 4 e 5). Dois menus convivendo custam duas vezes: cada tela é conferida nos dois.

## Decisão

1. **O menu por ramo vale em toda empresa**, nova ou antiga, sem nada gravado. Caem os itens 4 e 5 da 0511; o resto dela segue.
2. **A pessoa não vê opção de voltar**, nem no menu, nem na tela antiga. A escolha que ficou no navegador (`oimpresso.menu`) não é
   mais lida.
3. **A equipe desfaz por empresa**, pelo menu da conta do superadmin, também dentro da empresa em que entrou: "Voltar a empresa ao
   menu anterior". Isso liga a função `menu_novo.menu_anterior` naquela empresa, com registro de quem ligou, e vale na página seguinte.
4. **Nenhum dado gravado muda.** A chave antiga (`menu_novo.menu_por_ramo`) fica como está em cada empresa e não é mais lida. Se este
   passo for revertido no código, cada empresa volta exatamente ao que tinha.

## Consequências

- Quem estava no menu anterior passa ao novo na próxima página que abrir, sem entrar de novo.
- A tela antiga ou repetida abre a atual (item 6 da 0511) agora em toda empresa, só para quem tem a atual no menu. O link que
  pede a tela clássica (`?classico=1` ou `?legacy=1`) ainda abre a antiga.
- O menu anterior continua no código para três casos: a empresa que a equipe devolveu, o portal da marca, que tem recorte próprio, e a
  tela antiga em que o arquivo do menu novo não carregar.
- `/suprimentos/regras`, que a 0511 deixou fora, entra em Super Admin, só para o superadmin. `/kb/graph` segue fora: mostra dado de exemplo.
- O endereço, a permissão e o pacote de cada tela não mudam: quem decide o acesso segue sendo a rota.
- O sistema não registrava no servidor quem voltava ao menu anterior; agora a volta é por empresa e fica no registro de atividades.
- Testes: `tests/Feature/Menu/MenuPorRamoContratoTest.php` (UC-SHELL-18, 21, 24 e 26) e `tests/js/menu-por-ramo.test.tsx`.
