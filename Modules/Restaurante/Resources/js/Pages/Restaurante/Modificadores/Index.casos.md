---
id: resources-js-pages-restaurante-modificadores-index-casos
casos: Modificadores · /modules/modifiers
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: conjunto ou produto de outro negócio na tela é incidente Tier 0; esconder a lista de quem cadastra é a classe A (#5432).
owner: wagner
last_run: "2026-12-17"
---

> ℹ️ **`last_run` 2026-11-03 → 2026-12-17 (G-6).** Neste PR a `Index.tsx` ganhou a gaveta de cadastro e edição e as ações por linha (UC-MODIF-05..07) e, por último, só trocou o import de `chamarConjunto`, que foi para `_components/chamarConjunto.ts` (ESLint `react-refresh/only-export-components`). O bump diz *trio reconciliado com a tela nesta data*; não afirma que todo UC foi reexecutado.

# Casos de Uso & Aceite — Modificadores

> Thread `restaurante/playbook/02` (Modificadores). Derivados do `ModifierSetsController` e da Blade
> `restaurant.modifier_sets.index` (RUNBOOK-modificadores) — não do `Index.tsx`.
> Teste: [`tests/Feature/Restaurante/ModificadoresContratoTest.php`](../../../../../tests/Feature/Restaurante/ModificadoresContratoTest.php),
> lane `acessos-pest.yml` (MySQL). A Blade está travada em `ModificadoresBaselineTest`.
>
> **Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC (veredito do CI) · ⬜ não verificado · ❌ quebrou.

---

## UC-MODIF-01 · Com a flag ligada, a tela abre em React
- **Persona:** quem cuida do catálogo e dos acabamentos oferecidos no PDV.
- **Aceite:** Dado `product.view` e a flag `useV2RestauranteModificadores` ligada · Quando faço `GET /modules/modifiers`
  como o browser faz (`X-Inertia` **e** `X-Requested-With`) · Então renderiza **`Restaurante/Modificadores/Index`**.
- **Status: 🧪**

## UC-MODIF-02 · Com a flag desligada, ou com `?classico=1`, a Blade continua
- **Aceite:** Dado a flag desligada · Quando faço `GET /modules/modifiers` · Então a resposta é a Blade
  `restaurant.modifier_sets.index` · E com a flag ligada e `?classico=1` também.
- **Status: 🧪**

## UC-MODIF-03 · Meus conjuntos, com modificadores e produtos do meu negócio · `[T0]`
- **Aceite:** Dado um conjunto meu com os modificadores Bastão e Ilhós, ligado a um produto meu e a um produto de outro
  negócio, e um conjunto de outro negócio · Quando a lista carrega (prop deferida `conjuntos`) · Então vejo o meu com
  `modificadores` [Bastão, Ilhós] · E `produtos` só com o produto meu · E não vejo o conjunto alheio.
- **Status: 🧪**

## UC-MODIF-04 · Quem só cadastra também vê a lista
- **Aceite:** Dado um usuário só com `product.create` (sem `product.view`) · Quando abro a tela com a flag ligada ·
  Então ela abre · E `pode_gerenciar` vem verdadeiro · E um usuário só com `product.view` recebe `pode_gerenciar` falso.
- **Status: 🧪**

## UC-MODIF-05 · Cadastrar conjunto na gaveta, com o preço lido como na Blade · `[T0]`
- **Persona:** quem cuida do catálogo e monta os acabamentos do item.
- **Aceite:** Dado `product.create` · Quando crio "Novo conjunto" com nome e linhas de modificador e preço · Então o
  conjunto nasce no meu negócio · E o preço gravado é o que a Blade gravaria para o mesmo texto (`Util::num_uf`):
  `2,50` → 2,50 · `1.234,56` → 1.234,56 · `80.00` → 80 · `25.000` → 25.000 · `R$ 3,90` → 3,90 · E sem nome, sem
  modificador ou com preço sem número volta erro no campo (422). **Regra mestre de valor: dupla prova** (valor à mão ×
  `num_uf`) no teste.
- **Status: 🧪**

## UC-MODIF-06 · Editar na gaveta sem mudar o preço de quem não mexeu · `[T0]`
- **Aceite:** Dado `product.update` · Quando abro o conjunto (JSON de `GET /modules/modifiers/{id}/edit`) e salvo sem
  mexer · Então os preços ficam idênticos (a gaveta mostra `2.5000` como `2,5`, sem arredondar) · E ao mudar um preço e
  incluir uma linha, só esses mudam · E o conjunto de outro negócio não abre (404) nem muda (`success: 0`).
  Antes, editar respondia 500 (`updateVariableProductVariations` chamado sem o `$sku_type`).
- **Status: 🧪**

## UC-MODIF-07 · Excluir com confirmação, cada ação com a sua permissão · `[T0]`
- **Aceite:** Dado `product.delete` · Quando confirmo "Excluir" · Então sai só o conjunto do meu negócio · E os botões
  seguem a DataTable: "Novo conjunto" com `product.create`, "Editar"/"Produtos" com `product.update`, "Excluir" com
  `product.delete`.
- **Status: 🧪**

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)
- [BACKLOG] Ligar produtos ao conjunto na gaveta (hoje "Produtos" abre a tela clássica) — falta antes de apagar a Blade.
- [BACKLOG] Preço do modificador na lista — decisão [W], com dupla prova (regra mestre de valor).

## Trilha do tempo
- 2026-10-13 · [CL] criado com a F3 da thread `restaurante/playbook/02`.
- 2026-12-17 · [W+C] cadastro, edição e exclusão na gaveta (UC-MODIF-05..07, ADR 0503); conserto do update que dava 500.
