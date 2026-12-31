---
id: resources-js-pages-relatorios-itens-index-casos
casos: Itens · /reports/items-report
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: número diferente da clássica, custo à vista de quem não pode ver, ou compra de outro negócio, é incidente.
owner: wagner
last_run: "2026-12-31"
---

# Casos de Uso & Aceite — Itens

> Derivados do `ReportController` (ramo `ajax()`) e da Blade, lidos em 2026-12-31, não do `Index.tsx`.
> Teste: [`tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php`](../../../../../tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php),
> lane `acessos-pest.yml` (MySQL).
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC · ⬜ não verificado · ❌ quebrou.

## UC-RIT-01 · O endereço abre a tela nova · `must` `[T0]`
- **Aceite:** Quando abro `/reports/items-report` pelo menu, por favorito ou pelo relatório de produção (`only_mfg=true`) · Então recebo esta Page, já filtrada · E com `?classico=1` recebo a Blade.
- **Origem:** [W] 2026-12-25, *"Começar agora"*, à proposta de abrir os relatórios na versão nova por padrão.
- **Teste:** `tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RIT-02 · Os números são os da clássica · `must` `[T0]` `[valor]`
- **Aceite:** Dado venda (com parte devolvida) e baixa por ajuste em duas lojas, dentro e fora do período · Quando filtro por loja, período da saída, período da compra, fornecedor ou cliente · Então quantidade, preço de compra, preço de venda e subtotal são os da clássica e os da conta à mão · E o total das saídas soma todas as páginas.
- **Diferença declarada:** a clássica repete a quantidade vendida no lugar da devolvida; aqui sai a devolvida. O rodapé não soma preços unitários.
- **Teste:** `tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RIT-03 · Custo só para quem vê preço de compra · `must` `[T0]` `[valor]`
- **Aceite:** Dado uma pessoa sem `view_purchase_price` · Então o preço de compra e o valor das saídas que não são venda (ajuste, transferência e fabricação, sempre a custo) não saem do servidor, nem no total, nem no arquivo · E a tela diz por quê.
- **Teste:** `tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RIT-04 · Só as minhas lojas e o meu negócio · `must` `[T0]`
- **Aceite:** Dado quem só tem uma loja · Então vê só as compras dela, e pedir a outra não abre nada · E compra de outra empresa não aparece.
- **Teste:** `tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RIT-05 · Busca e arquivo · `should`
- **Aceite:** A busca por produto, SKU, lote, compra, venda ou nome vale em todas as páginas · E o CSV traz as linhas do filtro.
- **Teste:** `tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RIT-06 · A linha abre a compra e a venda · `should`
- **Aceite:** Dado uma linha de venda · Então o número da compra e o da venda abrem cada uma · E ajuste, transferência e fabricação dizem o que são e não têm link de venda.
- **Teste:** `tests/js/relatorios-itens-ajustes-atendentes.test.tsx`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RIT-07 · No celular e no papel, o número diz do que é · `should`
- **Aceite:** No celular, quanto saiu e por quanto vem ao lado do nome, na linha e no total da página · E a lista mais larga que a tela avisa que corre para o lado · No papel, com mais de uma página, a folha diz quais registros traz e não mostra o total de todas · E filtro vazio não sai.
- **Teste:** `tests/js/relatorios-itens-ajustes-atendentes.test.tsx`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## Backlog
- [BACKLOG] Ordenar clicando em qualquer coluna, como a Blade.
