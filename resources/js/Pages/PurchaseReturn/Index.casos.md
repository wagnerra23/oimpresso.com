---
id: resources-js-pages-purchasereturn-index-casos
casos: Devoluções de compra · /purchase-return
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: é dinheiro — devolução de outro negócio na tela, ou devido diferente do da Blade, faz cobrar ou pagar errado o fornecedor.
owner: wagner
last_run: "2026-12-07"
---

> ℹ️ **`last_run` 2026-10-13 → 2026-12-07 (G-6): só `className` no `Index.tsx`.** Cartões de resumo e caixa de aviso com o tamanho, as maiúsculas, as cores e os cantos do protótipo `compras-extras.jsx` (decisão [W] 2026-12-07: só aviso e cartões; a tabela compartilhada fica). Nenhum texto, dado ou comportamento mudou; nenhum UC foi reexecutado.

# Casos de Uso & Aceite — Devoluções de compra

> Thread `compras/playbook/08`. Derivados do `PurchaseReturnController` e da Blade `purchase_return/index`
> (RUNBOOK-purchase-return-index, `purchase-return-parity.md`) — não do `Index.tsx`.
> Teste: [`tests/Feature/Purchase/DevolucoesCompraContratoTest.php`](../../../../tests/Feature/Purchase/DevolucoesCompraContratoTest.php),
> lane `purchase-pest.yml` (MySQL). A Blade está travada em `DevolucoesCompraBaselineTest`.
>
> **Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC (veredito do CI) · ⬜ não verificado · ❌ quebrou.

---

## UC-DEVC-01 · Com a flag ligada, a tela abre em React
- **Persona:** o comprador que acompanha o que voltou para o fornecedor e quanto ainda é devido.
- **Aceite:** Dado `purchase.view` e a flag `useV2ComprasDevolucoes` ligada · Quando faço `GET /purchase-return` como o
  browser faz (`X-Inertia` **e** `X-Requested-With`) · Então renderiza **`PurchaseReturn/Index`**.
- **Status: 🧪**

## UC-DEVC-02 · Com a flag desligada, ou com `?legacy=1`, a Blade continua
- **Aceite:** Dado a flag desligada · Quando faço `GET /purchase-return` · Então a resposta é a Blade
  `purchase_return.index` · E com a flag ligada e `?legacy=1` também.
- **Status: 🧪**

## UC-DEVC-03 · Minhas devoluções, com o mesmo total e o mesmo devido da Blade · `[T0]` `[valor]`
- **Aceite:** Dado uma devolução minha de 1770,50 com pagamentos de 500,25 e 270,25, uma devolução minha de 640,00 sem
  pagamento, uma compra do meu negócio e uma devolução de outro negócio · Quando a lista carrega (prop deferida
  `devolucoes`) · Então a de 1770,50 vem com `devido` 1000,00 e a de 640,00 com `devido` 640,00 · E esses números são os
  mesmos `data-orig-value` das colunas `final_total`/`payment_due` da DataTable · E os textos são o `num_f` dos mesmos
  números · E os números das duas somam o mesmo que o rodapé da Blade soma (total 2410,50 e devido 1640,00), embora a
  tela não mostre soma · E não vejo a compra nem a devolução alheia.
- **Status: 🧪**

## UC-DEVC-04 · Sem acesso a todos os locais, só as devoluções dos meus locais · `[T0]`
- **Aceite:** Dado um usuário sem `access_all_locations`, com permissão só no local L · Quando a lista carrega · Então
  vejo a devolução de L · E não vejo a de outro local do mesmo negócio.
- **Status: 🧪**

## UC-DEVC-05 · A contagem por status de pagamento bate com a lista
- **Aceite:** Dado devoluções com pagamento `due` e `paid` · Quando a lista carrega · Então `por_pagamento` traz a
  quantidade de cada status igual à contagem das linhas · E o rótulo de `paid` é o "recebido" da Blade.
- **Status: 🧪**

## UC-DEVC-06 · Editar a devolução só alcança linha dela mesma · `[T0]`
- **Aceite:** Dado uma linha de compra de outra empresa · Quando a edição da devolução (`/purchase-return/update`)
  chega com o `purchase_line_id` dela · Então nada é gravado: a linha continua na compra de origem, com a quantidade
  devolvida de antes, e a devolução não ganha linha. A linha da própria devolução é editada normalmente. O mesmo vale
  no ponto de uso das compras e pedidos (`ProductUtil::createOrUpdatePurchaseLines`): só linha da transação gravada.
- **Teste:** `tests/Feature/Purchase/LinhaDeCompraPorTransacaoTenantTest.php`
- **Contrato:** ADR 0093. Auditoria Compras 2026-11-05, achado A4.
- **Status: 🧪**

## UC-DEVC-07 · A devolução avulsa só aceita o que é da empresa, e o total é do servidor · `[T0]` `[valor]` `[estoque]`
- **Aceite:** Dado uma devolução avulsa (`/purchase-return/save`) · Quando chega local, fornecedor, imposto ou produto
  de outra empresa · Então nada é gravado e o estoque de ninguém muda · E quantidade zero ou negativa é recusada ·
  E, quando grava, imposto e total saem da conta do servidor (soma das linhas × alíquota da empresa), não do
  `final_total`/`tax_amount` do formulário. Vale também para `/purchase-return/update`.
- **Teste:** `tests/Feature/Purchase/DevolucaoAvulsaServidorTest.php`
- **Contrato:** ADR 0093 e regra mestre de valor. Onda 0 do roteiro "Devolução V3.2 em produção" (2026-12-02).
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-12-04 a partir do JUnit da lane `PHP / Pest (Purchase · MySQL)`), 5 testes. Até 2026-12-04 dizia 🧪: o teste não estava na lista da lane (entrou no #11905).

## UC-DEVC-08 · A devolução de uma compra respeita o estoque e calcula o imposto no servidor · `[valor]` `[estoque]`
- **Aceite:** Dado uma compra · Quando ainda não foi recebida · Então não pode ser devolvida (tela e gravação) · E cada
  linha vai até comprado − vendido − ajustado, conferido no servidor · E o imposto é a alíquota do imposto da compra
  sobre a soma devolvida, ignorando o `tax_amount` do formulário · E compra de outra empresa é 404.
- **Teste:** `tests/Feature/Purchase/DevolucaoCompraStoreBaselineTest.php` (testes `UC-DEVC-08`).
- **Contrato:** regra mestre de valor e estoque. Onda 0 do roteiro "Devolução V3.2 em produção" (2026-12-02).
- **Status: 🧪**

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)
- [BACKLOG] Total devolvido e total devido (rodapé/KPIs) — decisão [W], com dupla prova.
- [BACKLOG] Registrar pagamento, editar e excluir pela tela nova (PR próprio, regra mestre de valor).

## Trilha do tempo
- 2026-10-13 · [CL] criado com a F3 da thread `compras/playbook/08`.
- 2026-11-05 · [CL] UC-DEVC-06 (lote 0 da auditoria de Compras, PR 0.5).
- 2026-12-02 · [F+C] UC-DEVC-07 e UC-DEVC-08 (onda 0 do roteiro "Devolução V3.2 em produção").
- 2026-12-04 · [C] UC-DEVC-07 🧪 → ✅ (teste entrou na lane de Purchase no #11905; 5 pass no manifesto).
