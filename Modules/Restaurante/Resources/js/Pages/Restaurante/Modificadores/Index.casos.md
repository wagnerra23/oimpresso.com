---
id: resources-js-pages-restaurante-modificadores-index-casos
casos: Modificadores · /modules/modifiers
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: conjunto ou produto de outro negócio na tela é incidente Tier 0; esconder a lista de quem cadastra é a classe A (#5432).
owner: wagner
last_run: "2026-12-28"
---

> ℹ️ **`last_run` 2026-11-03 → 2026-12-17 (G-6).** Neste PR a `Index.tsx` ganhou a gaveta de cadastro e edição e as ações por linha (UC-MODIF-05..07) e, por último, só trocou o import de `chamarConjunto`, que foi para `_components/chamarConjunto.ts` (ESLint `react-refresh/only-export-components`). O bump diz *trio reconciliado com a tela nesta data*; não afirma que todo UC foi reexecutado.

# Casos de Uso & Aceite — Modificadores

> Thread `restaurante/playbook/02` (Modificadores). Derivados do `ModifierSetsController` e da Blade
> `restaurant.modifier_sets.index` (RUNBOOK-modificadores) — não do `Index.tsx`.
> Teste: [`tests/Feature/Restaurante/ModificadoresContratoTest.php`](../../../../../tests/Feature/Restaurante/ModificadoresContratoTest.php),
> lane `acessos-pest.yml` (MySQL). A Blade está travada em `ModificadoresBaselineTest`. O insumo do adicional
> (UC-MODIF-08..18) está em [`AdicionalBaixaInsumoContratoTest.php`](../../../../../tests/Feature/Restaurante/AdicionalBaixaInsumoContratoTest.php), mesma lane.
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

## UC-MODIF-08 · Vender o adicional baixa o insumo ligado, sem mudar o total · `[T0]`
- **Persona:** quem cuida do estoque da cozinha.
- **Aceite:** Dado "Bacon extra" com 0,030 kg de bacon ligado e 10 kg em estoque · Quando a venda finaliza com 50
  adicionais · Então o bacon vai a 8,5 kg (50 × 0,030 = 1,5) e o lote de compra registra 1,5 vendido (**dupla prova**) ·
  E o total é o mesmo da venda sem insumo · E o insumo não aparece como item na cozinha nem nos pedidos · E 50 g
  baixam 0,050 kg. A quantidade do adicional é a que o total cobra: a da linha, não "por prato".
- **Status: 🧪**

## UC-MODIF-09 · Sem insumo ligado nada muda, e rascunho ou orçamento não baixa
- **Aceite:** Dado um adicional sem insumo · Quando vendo · Então nenhuma linha nova nem baixa · E com insumo, o
  orçamento e o rascunho não baixam · E o rascunho finalizado baixa uma vez.
- **Status: 🧪**

## UC-MODIF-10 · Editar a venda ajusta só a diferença
- **Aceite:** Dado 50 adicionais vendidos (8,5 kg) · Quando salvo sem mexer, 8,5 · mudo para 20, 9,4 · para 60, 8,2 ·
  tiro o adicional, 10 · E trocar o insumo no cadastro depois não muda a proporção da venda feita · E a venda feita
  antes de ligar o insumo continua sem ele.
- **Status: 🧪**

## UC-MODIF-11 · Cancelar, excluir, voltar a rascunho e devolver trazem o insumo de volta uma vez
- **Aceite:** Dado 50 adicionais vendidos · Quando cancelo, excluo ou volto a rascunho · Então o bacon volta a 10 kg · E
  cancelar de novo não devolve outra vez · E devolver 20 adicionais traz 0,6 kg (9,1).
- **Status: 🧪**

## UC-MODIF-12 · Insumo em falta segura a venda, e insumo de outra empresa não entra · `[T0]`
- **Aceite:** Dado "Permitir vender sem estoque" desligado e insumo insuficiente · Quando vendo · Então a venda é recusada
  e nada muda (a regra do kit) · E o insumo da 99 não liga pelo cadastro (422), não aparece na busca e, se estiver
  gravado, a venda da 98 o ignora.
- **Status: 🧪**

## UC-MODIF-13 · Ligar insumo e quantidade a cada opção, sem perder o que já estava · `[T0]`
- **Aceite:** Dado `product.create` ou `product.update` · Quando escolho o insumo, a quantidade ("0,030") e a unidade ·
  Então fica ligado à opção · E salvar sem mexer preserva · E dá para trocar e desligar · E "0.030", zero, unidade de
  outro produto e produto sem controle de estoque voltam erro no campo (422). Vale na gaveta e na tela clássica. O
  insumo já ligado que deixou de controlar estoque continua aceito: renomear o conjunto pela clássica funciona.
- **Status: 🧪**

## UC-MODIF-14 · Unidade da composição não some, e sem ela a venda não chuta a conta · `[valor]`
- **Aceite:** Dado um adicional (ou kit) com 30 Grama · Quando tento excluir a unidade Grama · Então é recusado com o nome
  de quem usa · E se a unidade já não existe (excluída antes, ou sem converter para a do produto), a venda nova é recusada
  com o motivo e o saldo não muda (antes saíam 1.500 kg no lugar de 1,5) · E a venda já feita edita pela proporção dela.
- **Status: 🧪**

## UC-MODIF-15 · Copiar a venda ou o orçamento religa o insumo ao adicional da cópia
- **Aceite:** Dado um orçamento com 50 adicionais · Quando copio, converto (8,5) e devolvo 20 · Então o bacon vai a 9,1 (antes
  ficava em 8,5) · E o adicional e a peça do kit também apontam para a linha da cópia.
- **Status: 🧪**

## UC-MODIF-16 · O insumo guardado para cliente não sai como adicional
- **Aceite:** Dado 10 kg com 9 guardados e a separação ligada · Quando vendo 50 adicionais (1,5) · Então é recusado e nada
  muda, como na peça vendida direto (UC-VLOJ-532) · E 30 (0,9) passam · E o rascunho finalizado segue a mesma regra.
- **Status: 🧪**

## UC-MODIF-17 · Rascunho que vira venda: quantidade do dia ou do cadastro atual, por empresa
- **Aceite:** Dado um rascunho de 50 adicionais salvo com 0,030 e o cadastro mudado para 0,050 · Quando vira venda (editando
  ou por "Converter em venda") · Então, sem a chave, baixa 1,5 (a do dia, como sempre) · E com "Rascunho baixa o insumo do
  adicional pelo cadastro atual" ligada em Configuração da empresa › Vendas, baixa 2,5 · E com ela o insumo desligado
  depois não sai e o ligado depois sai · E a venda já feita não muda.
- **Status: 🧪**

## UC-MODIF-18 · A margem mínima vê a venda do adicional e o custo do insumo juntos · `[valor]`
- **Aceite:** Dado 50 pratos a 10,00 (custo 6,00) com 50 adicionais a 2,00 (0,030 kg a 40,00) · Quando a margem é medida ·
  Então dá 40% (antes, 28%: o custo do insumo entrava sem a venda do adicional) · E a venda sem insumo ligado mede como antes.
- **Status: 🧪**

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)
- [BACKLOG] Ligar produtos ao conjunto na gaveta (hoje "Produtos" abre a tela clássica) — falta antes de apagar a Blade.
- [BACKLOG] Preço do modificador na lista — decisão [W], com dupla prova (regra mestre de valor).

## Trilha do tempo
- 2026-12-28 · [W+C] revisão de telas: UC-MODIF-14..18 (unidade excluída, cópia, peça guardada, rascunho configurável, margem). Testes escritos, sem veredito do CI.
- 2026-10-13 · [CL] criado com a F3 da thread `restaurante/playbook/02`.
- 2026-12-17 · [W+C] cadastro, edição e exclusão na gaveta (UC-MODIF-05..07, ADR 0503); conserto do update que dava 500.
- 2026-12-28 · [W+C] o adicional baixa o insumo ligado (UC-MODIF-08..13). Testes escritos, ainda sem veredito do CI.
