---
id: resources-js-pages-financeiro-categorias-index-casos
casos: Categorias · /financeiro/categorias
irmaos: charter ao lado (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2026-12-10"
---

# Casos de uso — /financeiro/categorias

> **Status:** ✅ passa (prova no manifesto) · 🧪 prova existe mas o `it()` ainda **não cita o id** (G-2 — corrigir no mesmo PR) · ⬜ sem prova · ❌ quebrou.
>
> Redigido pelo [CC] em 2026-08-17 a partir do charter da tela + do protótipo Cowork. Regra G-2 ([ADR 0264]) respeitada: comportamento **sem teste** fica em **[BACKLOG] sem id** — `UC-*` órfão quebra o `casos-gate`.

Charter em **draft**. CRUD leve de tags que complementam o plano de contas.

## UC-CAT-01 — Criar categoria com cor e tipo
Status: 🧪 (`Modules/Financeiro/Tests/Feature/CategoriaCrudTest.php`)
Quando o usuário salva o `CategoriaSheet` com nome, cor, tipo (receita/despesa/ambos) e plano opcional · Então a categoria nasce no business atual e aparece na lista.

## UC-CAT-02 — Editar categoria existente
Status: 🧪 (`CategoriaCrudTest`)
PUT no mesmo sheet altera só os campos enviados; a lista reflete sem recarregar a página.

## UC-CAT-03 — Inativar não apaga histórico
Status: 🧪 (`CategoriaCrudTest`)
Toggle ativo/inativo preserva os vínculos dos lançamentos antigos e mantém a posição de scroll.

## UC-CAT-04 — Exclusão é soft delete
Status: 🧪 (`CategoriaCrudTest`)
DELETE marca `deleted_at`; lançamentos antigos seguem vinculados (nunca hard delete).

## UC-CAT-05 — Tier 0
Status: 🧪 (`CategoriaCrudTest` / `MultiTenantIsolationTest`)
Categoria usa `BusinessScope`; nenhuma operação atravessa business ([ADR 0093]).

## UC-CAT-06 — Busca, filtro de tipo e exclusão confirmada
Status: 🧪 (`tests/js/financeiro-ux-caixa-extrato-categorias.test.tsx` — 3 casos `UC-CAT-06 · …`, eixo cliente)
Quando digita na busca ou escolhe Receita/Despesa · Então a lista mostra só o que casa ("Ambos" entra nos dois lados); sem resultado, "Limpar filtros" traz a lista de volta. Excluir abre o diálogo do DS e só chama o DELETE ao confirmar (sai o `confirm()` nativo).

## UC-CAT-07 — Lista adiada com esqueleto
Status: 🧪 (`tests/js/financeiro-ux-caixa-extrato-categorias.test.tsx` — 2 casos `UC-CAT-07 · …`, eixo cliente · eixo servidor em `CategoriaCrudTest` UC-CAT-04, que lê a lista pelo partial reload)
Dado que `categorias` chega por `Inertia::defer` · Enquanto não chega, a tabela mostra esqueleto e "Carregando categorias…", nunca "Nenhuma categoria cadastrada"; quando chega vazia, o estado vazio oferece "Criar a primeira categoria".

## UC-CAT-08 — Painel com título, rótulo ligado e erro anunciado
Status: 🧪 (`tests/js/financeiro-contas-categorias-paineis.test.tsx` — 2 casos `UC-CAT-08 · …`, eixo cliente)
O painel Nova/Editar categoria tem título (com o nome na edição) e descrição; o erro do servidor fica junto do campo, com `aria-invalid` + `aria-describedby` para a mensagem (`role=alert`); cada cor sugerida diz o nome e se está escolhida (`aria-pressed`); enquanto salva, "Salvando…" desligado.

## Backlog de casos (sem id)
- **[BACKLOG] Não recategoriza lançamentos ao inativar/excluir** — Anti-hook do charter, hoje sem asserção.
- **[PENDÊNCIA [W]]** comportamento esperado de categoria vinculada ao ser excluída (o charter deixou a pergunta aberta).

## Trilha do tempo
- 2026-08-17 · [CC] criado no espelho Cowork. Existe teste de CRUD; falta os `it()` citarem os ids (G-2).
- 2026-12-06 · [CC] lote de usabilidade: tipo e status com `Badge` do DS (sai emerald/rose/slate cru), busca + filtro de tipo, nome clicável abre a edição, botões de ícone com nome acessível, diálogo de exclusão do DS (UC-CAT-06) e estado vazio com ação.

- 2026-12-09 · [W+C] revalidado (bump `last_run`): a barra de abas do Financeiro saiu da linha do título
  para uma linha própria (`FinanceiroAbas` no `below` do PageHeader, PR #12170), com as abas que cabem
  no espaço e o resto no `⋯`. Só o chrome do header mudou — botões, filtros, dados e cálculo intocados;
  nenhum UC desta tela fala da barra de abas, então nenhum muda de status.

[ADR 0264]: ../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md
[ADR 0093]: ../../memory/decisions/0093-multi-tenant-isolation-tier-0.md
- 2026-12-10 · [CC] QA de tela: lista e planos por `Inertia::defer` com esqueleto (UC-CAT-07); sai da ilha `fin-curadoria`/`vendas-aplus`/`fin-cowork`; lupa da busca deixa de cobrir o texto (`cw-input-icon-left` — o `pl-8` perdia para o `.cw-input` sem layer); abaixo de 768px o plano vai para sob o nome; painel com `FieldError` ligado, foco no 1º campo com erro e foco devolvido ao botão que abriu (UC-CAT-08). Nada mudou no que é salvo.
- 2026-12-11 · [CC] Subtítulo explica a diferença para as categorias de despesa (link para `/expense-categories`): estas etiquetam os lançamentos de contas a pagar e a receber (`fin_titulos.categoria_id`); as de despesa servem só à tela Despesas (`expense_categories`). Só texto; nenhum UC muda.
