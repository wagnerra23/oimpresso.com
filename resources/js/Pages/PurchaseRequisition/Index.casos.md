---
id: resources-js-pages-purchaserequisition-index-casos
casos: Requisições de compra · /purchase-requisition
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: requisição de outro negócio ou de local vetado, ou prazo diferente do da Blade, leva o comprador a repor errado.
owner: wagner
last_run: "2026-12-14"
---

> ℹ️ **`last_run` 2026-12-07 → 2026-12-14 (onda E parte 3):** a tela ganhou o cartão do gerente do estoque mínimo e o botão "Comprar" em cada linha da necessidade (UC-REQC-09 e UC-REQC-10). Os UCs novos têm teste; os antigos não mudaram de comportamento.
>
> ℹ️ **`last_run` 2026-10-27 → 2026-12-07 (G-6): só `className` no `Index.tsx`.** Cartões de resumo com o tamanho, as maiúsculas, as cores e os cantos do protótipo `compras-extras.jsx` (decisão [W] 2026-12-07: só aviso e cartões; a tabela compartilhada fica). Nenhum texto, dado ou comportamento mudou; nenhum UC foi reexecutado.

# Casos de Uso & Aceite — Requisições de compra

> Thread `compras/playbook/07`. Derivados do `PurchaseRequisitionController` e da Blade `purchase_requisition/index`
> (RUNBOOK-purchase-requisition-index, `purchase-requisition-parity.md`) — não do `Index.tsx`.
> Teste: [`tests/Feature/Purchase/RequisicoesCompraContratoTest.php`](../../../../tests/Feature/Purchase/RequisicoesCompraContratoTest.php),
> lane `purchase-pest.yml` (MySQL). A Blade está travada em `RequisicoesCompraBaselineTest`.
>
> **Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC (veredito do CI) · ⬜ não verificado · ❌ quebrou.

---

## UC-REQC-01 · Com a flag ligada, a tela abre em React
- **Persona:** o comprador que acompanha o que os locais pediram para repor.
- **Aceite:** Dado `purchase_requisition.view_all` e a flag `useV2ComprasRequisicoes` ligada · Quando faço
  `GET /purchase-requisition` como o browser faz (`X-Inertia` **e** `X-Requested-With`) · Então renderiza
  **`PurchaseRequisition/Index`**.
- **Status: 🧪**

## UC-REQC-02 · Com a flag desligada, ou com `?legacy=1`, a Blade continua
- **Aceite:** Dado a flag desligada · Quando faço `GET /purchase-requisition` · Então a resposta é a Blade
  `purchase_requisition.index` · E com a flag ligada e `?legacy=1` também.
- **Status: 🧪**

## UC-REQC-03 · Minhas requisições, com o mesmo "necessário até" da Blade · `[T0]`
- **Aceite:** Dado uma requisição minha necessária até 10/03/2031, um pedido de compra do meu negócio e uma requisição de
  outro negócio · Quando a lista carrega (prop deferida `requisicoes`) · Então vejo a minha com `necessario_ate` igual à
  coluna da DataTable da Blade para a mesma requisição · E não vejo o pedido nem a requisição alheia.
- **Status: 🧪**

## UC-REQC-04 · Sem acesso a todos os locais, só as requisições dos meus locais · `[T0]`
- **Aceite:** Dado um usuário sem `access_all_locations`, com permissão só no local L · Quando a lista carrega · Então
  vejo a requisição de L · E não vejo a de outro local do mesmo negócio.
- **Status: 🧪**

## UC-REQC-05 · O filtro de status chega ao servidor e os KPIs contam pelo status
- **Aceite:** Dado uma requisição ordenada, uma parcial e uma concluída · Quando a lista carrega com `status=partial` ·
  Então vejo só a parcial · E sem filtro, `sem_pedido` conta as ordenadas e `parciais` conta as parciais da lista.
- **Status: 🧪**

## UC-REQC-06 · A coluna Fornecedor mostra o fornecedor da requisição · `[T0]`
- **Aceite:** Dado uma requisição com fornecedor (razão social), uma com fornecedor sem razão social, uma sem
  fornecedor e uma apontando para fornecedor de outro negócio · Quando a lista carrega · Então vejo a razão
  social, o nome, vazio e vazio, nessa ordem · E o nome do outro negócio não aparece.
- **Status: 🧪**

---


## UC-REQC-07 · A necessidade de compra (MRP) aparece acima das requisições · `must`

- **Pedido de origem:** P-110 (documento de casos de uso, pedido de 2026-10-27)
- **Persona:** o comprador.
- **Aceite:** Dado insumos cuja reserva das OS e das vendas, somada ao estoque mínimo, passa do saldo
  mais o que está a caminho · Quando a tela abre · Então a seção "Necessidade de compra" lista, por
  insumo e local, quanto comprar, a conta (reservado + mínimo − saldo − a caminho), o fornecedor da
  última compra e a data de pedir (já formatada pelo servidor), com "Atrasado" quando ela passou. O
  filtro de local da tela também filtra a seção; só aparecem os locais que o usuário pode ver.
- **Teste:** [`RequisicoesNecessidadeContratoTest`](../../../../tests/Feature/Purchase/RequisicoesNecessidadeContratoTest.php)
  (lane purchase-pest) e `tests/purchase-necessidade-compra.test.tsx` (vitest).
- **Contrato:** SPEC Compras US-COM-030 (decisão coordenação 2026-10-26). A conta é provada com
  números em `NecessidadeDeCompraTest`.
- **Status: 🧪 comportamento**

## UC-REQC-11 · O bloqueado não atende a necessidade, e a conta mostra isso · `[T0]` estoque
- **Aceite:** Dado a regra `enderecos_do_estoque` ligada e um insumo com reservado 8, mínimo 5, saldo 3 (2 em endereço
  bloqueado) e 3 a caminho · Quando a seção abre · Então pede 9, com a conta "8 + 5 − 3 − 3 + 2 bloqueado" · E o que está em
  inspeção segue contando como saldo · E com a regra desligada pede 7, com a conta de sempre · E endereço de outra
  empresa não conta.
- **Teste:** `Modules/Compras/Tests/Feature/NecessidadeDeCompraTest.php` (lane compras-pest) e
  `tests/purchase-necessidade-compra.test.tsx` (vitest).
- **Status: 🧪**

## Estoque mínimo vira requisição de compra (US-COM-027 · UC-FLX-19)

> **Âncora:** [US-COM-027](../../../../memory/requisitos/Compras/SPEC.md) e o UC-FLX-19 do catálogo de
> fluxos ("Abaixo do mínimo → cria a requisição"). Nesta entrega é o job diário por business
> (`RequisicaoEstoqueMinimoJob`, agendado via `compras:requisicao-estoque-minimo`) que grava a requisição
> do núcleo que esta tela lista; a tela não mudou. Mínimo = `products.alert_quantity`. Regra **desligada
> por padrão** (`business.common_settings['compras_requisicao_estoque_minimo']`), ligada na tela Fluxos
> (aba Fluxos da empresa, card Compra — UC-FLXT-24). A requisição sai com o fornecedor e o preço da
> última compra recebida do item, uma por local e fornecedor (UC-REQMIN-07). Prova:
> `Modules/Compras/Tests/Feature/RequisicaoEstoqueMinimoContratoTest.php`, lane `compras-pest.yml`.
> Nenhum estoque muda; só nasce requisição.

## UC-REQMIN-01 · Abaixo do mínimo nasce uma requisição por local · `[T0]` estoque
- **Aceite:** Dado a regra ligada e, no local L1, A (mínimo 10, saldo 3,5), B (mínimo 20, saldo 0), C (mínimo 5,
  saldo 12) e D (mínimo 8, saldo 8), e no local L2 A com saldo 9,99 · Quando o job do dia roda · Então L1 ganha 1
  requisição `ordered` com A = 7 e B = 20 (sem C nem D) · E L2 ganha 1 requisição com A = 1.
- **Status: 🧪**

## UC-REQMIN-02 · Rodar de novo não duplica; o item novo entra na mesma requisição
- **Aceite:** Dado A abaixo do mínimo em L1 · Quando o job roda duas vezes · Então há 1 requisição com 1 linha de A
  (6 = 10 − 4) · E quando outro item cai abaixo do mínimo e o job roda · Então ele entra nessa mesma requisição aberta.
- **Status: 🧪**

## UC-REQMIN-03 · Item já numa requisição aberta não é pedido de novo
- **Aceite:** Dado A abaixo do mínimo em L1 e uma requisição manual `partial` de L1 com A · Quando o job roda ·
  Então nenhuma requisição nem linha nova é criada.
- **Status: 🧪**

## UC-REQMIN-04 · Regra desligada (padrão) não cria nada
- **Aceite:** Dado um business sem a chave da regra · Quando o job roda com item abaixo do mínimo · Então nenhuma
  requisição é criada.
- **Status: 🧪**

## UC-REQMIN-05 · Nenhum estoque muda e nenhum pedido de compra nasce · `[T0]` estoque
- **Aceite:** Dado A em L1 com saldo 3,5 · Quando o job cria a requisição · Então o saldo de A em L1 segue 3,5 · E a
  contagem de compras/pedidos de compra do business não muda.
- **Status: 🧪**

## UC-REQMIN-06 · Um business não cria requisição no outro · `[T0]`
- **Aceite:** Dado os businesses 98 e 99 com a regra ligada, cada um com item abaixo do mínimo, e um saldo de produto
  do 99 lançado num local do 98 · Quando roda o job do 98 · Então só o local do 98 ganha requisição, sem o produto do
  99 · E o 99 fica sem requisição.
- **Status: 🧪**

## UC-REQMIN-07 · A requisição sai com o fornecedor e o preço da última compra · `[T0]` valor
- **Aceite:** Dado A abaixo do mínimo em L1, comprado do Velho (09,00) e depois do Atual (12,50 · 13,75 com
  imposto), e ainda uma compra pendente e uma devolvida por inteiro, ambas mais novas · E B comprado do
  Fornecedor do B (4,20) · E um item nunca comprado · Quando o job roda · Então A entra numa requisição do
  Atual com 12,50 / 13,75 · E B numa requisição do Fornecedor do B com 4,20 · E o item novo numa requisição
  sem fornecedor, com preço 0 · E um item novo do Atual entra na requisição aberta dele. VALOR: o preço é
  provado à mão e pela linha da compra. O preço é sugestão: a requisição não tem total.
- **Status: 🧪**

## UC-REQMIN-08 · Compra de outro business não vira fornecedor nem preço · `[T0]`
- **Aceite:** Dado A do 98 abaixo do mínimo e uma compra recebida do 99 com a variação de A · Quando roda o job
  do 98 · Então a requisição de A sai sem fornecedor e com preço 0 · E o 99 fica sem requisição.
- **Status: 🧪**

## UC-REQC-12 · A requisição à mão oferece o que só falta por causa do bloqueado · `[T0]` estoque
- **Aceite:** Dado mínimo 8 e saldo 10 com 4 em endereço bloqueado · Quando peço os produtos do local ao criar a
  requisição · Então o item aparece, com o bloqueado ao lado do estoque atual · E com 1 bloqueada não aparece · E com a
  regra desligada, ou com endereço de outra empresa, a lista é a de sempre.
- **Teste:** `tests/Feature/Purchase/RequisicoesNecessidadeContratoTest.php` (lane purchase-pest).
- **Status: 🧪**

## UC-REQMIN-09 · O que está em endereço bloqueado não conta no saldo · `[T0]` estoque
- **Aceite:** Dado itens com mínimo 8 e saldo 10 em L1, com 4, 2,5, 1, 2 e 12 em endereço bloqueado, e a regra
  `enderecos_do_estoque` desligada · Quando o job roda · Então nada é pedido, como hoje · E com a regra ligada, rodando
  duas vezes, pede 2, 1, nada, nada e 8, uma linha por item · E o item com saldo −3 e 4 bloqueadas pede 11, como sempre ·
  E nenhum saldo muda. ESTOQUE: provado à mão e por teto(mínimo − livre).
- **Status: 🧪**

## UC-REQMIN-10 · O que só espera não é pedido de novo · `[T0]` estoque
- **Aceite:** Dado mínimo 8 e saldo 10, com 5 por conferir, em inspeção ou com terceiro (a regra de cada um ligada) ·
  Quando o job roda · Então nenhuma requisição nasce, porque as 10 são nossas, mesmo que só 5 possam sair agora.
- **Status: 🧪**

## UC-REQMIN-11 · O bloqueio de um business não muda a requisição do outro · `[T0]`
- **Aceite:** Dado 98 e 99 com as duas regras ligadas, saldo 10 e mínimo 8 em cada um, e 4 bloqueadas só no 99, mais um
  endereço do 99 apontando para o local e o produto do 98 · Quando roda o job do 98 · Então nada é pedido · E o do 99
  pede 2 só no 99.
- **Status: 🧪**

## UC-REQMIN-12 · O que já virou pedido e não chegou não é pedido de novo · `[T0]` estoque
- **Aceite:** Dado a requisição de 2 atendida, com o pedido de compra de 2 ainda não recebido · Quando o job roda na manhã
  seguinte · Então nada nasce · E se o pedido é encerrado sem chegar, a falta volta e nasce outra.
- **Status: 🧪**

## UC-REQMIN-13 · A rotina, a necessidade e o plano dão o mesmo número · `[T0]` estoque
- **Aceite:** Dado mínimo 8 e saldo 10 · Quando há 4 bloqueadas, 5 reservadas e 3 a caminho · Então os três pedem 4 · E só
  com 5 reservadas pedem 3 · E o que o pedido a caminho cobre não é pedido · E reserva e pedido de outra empresa não contam.
- **Status: 🧪**

## UC-REQC-08 · Requisição nova só com local e produto da própria empresa · `[T0]`
- **Aceite:** Dado um local ou um produto de outra empresa · Quando a requisição nova (`POST /purchase-requisition`)
  chega com o `location_id` ou o `variation_id` dele, ou com um `product_id` que não é o da variação · Então é
  recusada com 422 e nenhuma requisição nasce. Local e produto da própria empresa passam.
- **Teste:** `tests/Feature/Purchase/RequisicaoStoreTenantTest.php`
- **Contrato:** ADR 0093. Auditoria Compras 2026-11-05, achado A6.
- **Status: 🧪**

## UC-REQC-09 · O cartão do gerente do estoque mínimo aparece nas requisições · `[T0]`
- **Persona:** o comprador da gráfica que abre a tela para ver o que falta.
- **Aceite:** Dado o gerente (onda D, `EstoqueMinimoFonte`) com a proposta de repor o estoque da empresa · Quando a
  tela pede `GET /purchase-requisition/cartoes-do-gerente` · Então recebe o cartão "Fazer o rascunho de compra dos
  itens que faltam" com o motivo "N itens abaixo do mínimo, Z zerado(s)" · E outra ação do gerente com a mesma chave
  `empresa` não entra · E sem `purchase_requisition.view_all`/`view_own` responde 403 · E o contrato pedido com o id de
  outra empresa devolve lista vazia.
- **Teste:** `Modules/Forja/Tests/Feature/Motor/CartaoNasComprasTest.php` (lane sqlite)
- **Status: 🧪**

## UC-REQC-10 · "Comprar" na necessidade abre a compra com o insumo
- **Aceite:** Dado o insumo abaixo do mínimo na necessidade · Quando a lista carrega · Então a linha traz o
  `product_id` do insumo (o botão "Comprar" abre `/purchases/create?produto={id}`, que já entra com o produto pelo
  UC-PURCRE-09) · E `permissoes.comprar` só é verdadeiro para quem tem `purchase.create`.
- **Teste:** `tests/Feature/Purchase/RequisicoesNecessidadeContratoTest.php`
- **Status: 🧪**

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)
- [BACKLOG] Ver o detalhe e excluir pela tela nova (PR próprio).
- [BACKLOG] KPI "Itens requisitados" e coluna "Pedido gerado" — decisão [W].
- **[BACKLOG] Solicitação de compra** (pedido de 2026-10-23)
  - Aceite: Produção e comprador. Dado um material que a produção precisa · Quando abro a requisição com os itens e a data em que são necessários · Então o comprador vê as requisições abertas e as transforma em pedido de compra.
  - Pedido: P-075
  - Âncora: `UC-REQC-01` a `06` · `UC-REQMIN`
  - Fazer: Nada a fazer: já existe. Fica aqui para ligar os clientes.
  - Hoje: ok | Em produção | Requisição de compra; a tela nova em React depende de uma flag. Fora do PR #9786
  - Comunicação visual: ok | Sim | material pedido pela produção
  - Clientes: Martinho, Max Comunicação, Jo Painéis
  - Etiquetas: ok, cv
- **[BACKLOG] Gerar a requisição ou a cotação dali mesmo** (pedido de 2026-10-27)
  - Aceite: Comprador. Dado a lona na lista Necessidade de compra · Quando clico em gerar na linha · Então nasce a requisição do item com a quantidade, o local e o fornecedor; quando a cotação existir, posso pedir preço a vários fornecedores a partir da mesma linha.
  - Pedido: P-111
  - Âncora: `UC-REQC-07` · US-COM-031 · comentário do Wagner no PR #9930
  - Fazer: Botão na linha da lista para gerar a requisição; depois, gerar a cotação (US-COM-031).
  - Hoje: miss | Não tem | A lista só mostra. Hoje a requisição sai pela tela de criar, que já lista os itens abaixo do mínimo, ou pela requisição automática (desligada por padrão). A cotação ainda não existe
  - Comunicação visual: ok | Sim | compra de insumo da produção
  - Etiquetas: miss, cv
- **[BACKLOG] Sistema sugere o estoque mínimo pelo consumo e pelo prazo de reposição** `[E0]` (pedido de 2026-10-27)
  - Aceite: Dono e comprador. Dado a Lona 440g, que consome em média 2 m por dia e leva 5 dias para repor (cotação, aprovação, compra e entrega do fornecedor) · Quando abro o estoque mínimo do produto · Então o sistema sugere 10 m e a pessoa confirma. Com margem de segurança de 2 dias, sugere 14 m.
  - Pedido: P-112
  - Âncora: `CU-PROD-04` item 2 (SDD do Produto, PR #9930)
  - Fazer: Calcular o consumo médio por dia contando também a baixa de insumo das OS; guardar o prazo do fornecedor e os prazos internos; sugerir o mínimo para a pessoa confirmar. Ao chegar no mínimo, "Pedir até" deve dizer pedir hoje, não atrasado.
  - Hoje: miss | Não tem | O prazo do fornecedor tem tabela, mas nenhuma tela grava nela; o consumo médio não é calculado; o giro do PR #9983 (rascunho) conta só vendas
  - Comunicação visual: ok | Sim | insumo gasto na produção, não vendido
  - Etiquetas: valor, miss, cv, decisao

## Trilha do tempo
- 2026-10-13 · [CL] criado com a F3 da thread `compras/playbook/07`.
- 2026-10-20 · [CC] UC-REQMIN-01..06 (US-COM-027 · UC-FLX-19): requisição gerada pelo estoque mínimo — job
  diário, sem mudança no `.tsx`; `last_run` intocado. Prova: `RequisicaoEstoqueMinimoContratoTest`.
- 2026-10-21 · [CC] UC-REQMIN-07/08 (fornecedor e preço da última compra) e UC-REQC-06 (coluna Fornecedor).
  A regra liga na tela Fluxos (UC-FLXT-24).
- 2026-10-28 · [CC] `last_run` 2026-10-26 → 2026-10-27, a data do commit que mudou o `.tsx` (db703989b3, MRP). Ele mexeu no `.tsx` e no casos.md no mesmo commit; ao ligar os pedidos do documento a este arquivo, o commit do casos.md deixou de ser o do `.tsx` e o G-6 passou a cobrar. Prova: os 15 UCs desta tela com veredito pass no manifesto do main (`scripts/casos-test-results.json`). Nenhum caso foi reexecutado agora.
- 2026-12-28 · [CC] UC-REQMIN-09 a 11 e UC-REQC-11: o que está em endereço bloqueado sai do saldo na requisição pelo
  mínimo e na necessidade; o que só espera continua contando. No `.tsx` só a conta da necessidade ganhou o bloqueado.
- 2026-12-28 · [CC] UC-REQC-12, UC-REQMIN-12 e 13: a criação à mão desconta o bloqueado, e a rotina conta o prometido e o a caminho.
- 2026-12-14 · [CL] UC-REQC-09 e UC-REQC-10 (onda E parte 3: cartão do gerente e "Comprar" na necessidade).
