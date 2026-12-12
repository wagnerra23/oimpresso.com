---
casos: Financeiro/CategoriasDespesa/Index · /expense-categories
irmaos: Index.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — o contrato de teste nasce junto com a tela, não depois.
owner: wagner
last_run: "2026-12-09"
---

# Casos de Uso & Aceite — Financeiro/CategoriasDespesa/Index

> Derivados do `ExpenseCategoryController` e da Blade `expense_category.index` (lidos em 2026-10-14), não do `.tsx`.
> A tela nova grava pelos mesmos endpoints da Blade, então os casos valem para as duas.
> Teste: `tests/Feature/Expense/CategoriasDespesaContratoTest.php` (lane `financeiro-pest`), tenant 98 × business 2.
> **Status:** ✅ passa · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.

---

## UC-CATD-01 `[T0]` · A lista nova mostra só as categorias do meu negócio
- **Aceite:** Dado uma categoria minha e uma de outro negócio · Quando abro a lista com a flag ligada · Então vejo a minha e não a outra.
- **Status: 🧪**

## UC-CATD-02 · Criar grava no meu negócio; como subcategoria, grava o pai
- **Aceite:** Dado uma categoria de topo · Quando crio uma categoria e uma subcategoria dela · Então as duas ficam no meu negócio e a subcategoria aponta para o pai.
- **Status: 🧪**

## UC-CATD-03 `[T0]` · Editar altera a minha categoria e não alcança a de outro negócio
- **Aceite:** Dado uma categoria minha e uma de outro negócio · Quando tento renomear as duas · Então só a minha muda; a outra responde `success: false` e fica como estava.
- **Status: 🧪**

## UC-CATD-04 `[T0]` · Excluir leva as minhas subcategorias junto e não alcança outro negócio
- **Aceite:** Dado uma categoria com uma subcategoria, e uma categoria de outro negócio cujo pai tem o mesmo id · Quando excluo a minha · Então a minha e a subcategoria saem (exclusão lógica) e a do outro negócio fica.
- **Status: 🧪**

## UC-CATD-05 · Com a flag desligada, ou com `?classico=1`, a tela é a Blade
- **Aceite:** Dado a flag desligada · Quando abro `/expense-categories` · Então recebo a Blade; com a flag ligada e `?classico=1`, também.
- **Status: 🧪**

## UC-CATD-06 · Com o Financeiro habilitado, a flag abre a tela própria e `?classico=1` abre a Blade
- **Aceite:** Dado uma empresa com o Financeiro habilitado e a flag ligada · Quando abro `/expense-categories` · Então recebo a tela React; com `?classico=1`, a Blade. Com a flag desligada · Então vou às categorias do Financeiro por redirect temporário (302).
- **Regressão que defende:** o `RedirectLegacyFinanceiro` chegava antes do controller e deixava a UC-CATD-05 verdadeira só no teste (o tenant de teste não tem o pacote Financeiro).
- **Status: 🧪** — run 41719505273 (lane financeiro-pest).

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Recusar a exclusão de categoria com despesa lançada, como o protótipo mostra. Hoje o servidor exclui (lógico) e as despesas ficam com a categoria antiga. É mudança de comportamento: decisão [W].
- **[BACKLOG]** Colunas "Lançamentos" e "Gasto no mês" do protótipo. Não existem na tela antiga e o gasto é valor exibido novo: decisão [W].
- **[BACKLOG]** Hipótese não testada: o `parent_id` enviado no `store`/`update` não é conferido contra o negócio da sessão. Precisa de teste antes de virar achado.

## Trilha do tempo
- 2026-10-14 · [CL] carimbado por criar-tela.mjs e preenchido na US-MWART-018 parte 2 (thread financeiro/13).
- 2026-11-03 · [W+C] UC-CATD-06: o redirect da Fase 2 do Financeiro passa a respeitar a flag e o `?classico=1` (smoke prod empresa 1).

- 2026-12-09 · [W+C] revalidado (bump `last_run`): a barra de abas do Financeiro saiu da linha do título
  para uma linha própria (`FinanceiroAbas` no `below` do PageHeader, PR #12170), com as abas que cabem
  no espaço e o resto no `⋯`. Só o chrome do header mudou — botões, filtros, dados e cálculo intocados;
  nenhum UC desta tela fala da barra de abas, então nenhum muda de status.
- 2026-12-11 · [CC] Subtítulo explica a diferença para as categorias financeiras (link para `/financeiro/categorias`): estas classificam as despesas da tela Despesas; as financeiras etiquetam os lançamentos de contas a pagar e a receber. Só texto; nenhum UC muda.
