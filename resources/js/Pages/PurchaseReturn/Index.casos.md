---
id: resources-js-pages-purchasereturn-index-casos
casos: Devoluções de compra · /purchase-return
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: é dinheiro — devolução de outro negócio na tela, ou devido diferente do da Blade, faz cobrar ou pagar errado o fornecedor.
owner: wagner
last_run: "2026-12-22"
---

<!-- REVALIDAÇÃO 2026-12-14 (G-6, correções da onda 7): Index.tsx: "Registrar saída" na gaveta (_components/RegistrarSaida.tsx) e o aviso de quando o acerto
     entra no Financeiro. Com a chave da onda 7 desligada, nenhum dos dois aparece. -->

> ℹ️ **`last_run` 2026-10-13 → 2026-12-07 (G-6): só `className` no `Index.tsx`.** Cartões de resumo e caixa de aviso com o tamanho, as maiúsculas, as cores e os cantos do protótipo `compras-extras.jsx` (decisão [W] 2026-12-07: só aviso e cartões; a tabela compartilhada fica). Nenhum texto, dado ou comportamento mudou; nenhum UC foi reexecutado.

<!-- REVALIDAÇÃO 2026-12-10 (G-6, onda 5 do roteiro Devolução V3.2, "Compras: achar a nota do
     fornecedor"): o Index.tsx passou a listar as ocorrências DC-xxxx (ADR 0465 item 11) com abas por
     estado, KPIs, busca e gaveta (itens, nota de entrada, devolução da compra, cancelar/excluir). A
     lista de antes virou a aba "Por compra", com a MESMA prop `devolucoes` e os mesmos data-contract
     (devolucoes-aviso, devolucoes-kpis, devolucoes-filtros, devolucoes-table): UC-DEVC-01..05 seguem
     valendo como estavam. Empresa sem nenhuma ocorrência abre direto em "Por compra". Novos:
     UC-DEVC-09..11, teste em tests/Feature/Domain/Devolucao/DevolucaoCompraOnda5Test.php. -->

<!-- REVALIDAÇÃO 2026-12-11 (G-6, onda 6 do roteiro Devolução V3.2, "Compras: NF-e de devolução de
     compra"): o Index.tsx ganhou a seção "NF-e de devolução" na gaveta (_components/NfeDevolucaoCompra.tsx),
     atrás da flag NFEBRASIL_DEVOLUCAO_COMPRA (desligada por padrão) e da permissão fiscal.nfe.acoes. Com
     a flag desligada a prop `detalhe.nfe` é null e a gaveta fica como estava: UC-DEVC-01..11 seguem
     valendo. Com a NF-e de devolução valendo, "Cancelar devolução" some (acoes.cancelar false) e a rota
     recusa. Novos: UC-DEVC-12..15, teste em tests/Feature/Domain/Devolucao/DevolucaoCompraOnda6Test.php;
     o imposto (c1..c5 do protótipo) em Modules/NfeBrasil/Tests/Feature/NfeDevolucaoCompraTest.php. -->

<!-- REVALIDAÇÃO 2026-12-11 (G-6, onda 7 do roteiro Devolução V3.2, "Compras: expedição e conta a
     pagar"): o Index.tsx ganhou o estado "Expedida", e a gaveta as seções "Expedição" e "Financeiro"
     (_components/ExpedicaoEAcertoGaveta.tsx), atrás da chave COMPRAS_DEVOLUCAO_EXPEDICAO (desligada por
     padrão). Com a chave desligada nenhuma ocorrência nova ganha expedição nem acerto; as de antes
     mostram "o estoque saiu ao concluir" e nada muda no que já valia: UC-DEVC-01..15 seguem valendo.
     Novos: UC-DEVC-16..17, teste em tests/Feature/Domain/Devolucao/DevolucaoCompraOnda7Test.php. -->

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

## UC-DEVC-09 · As devoluções DC por estado, com a gaveta · `[T0]`
- **Persona:** o comprador que devolveu parte de uma compra e quer ver em que pé está cada devolução.
- **Aceite:** Dado uma devolução concluída pela tela nova (DC-xxxx) · Quando abro `/purchase-return` · Então a aba
  "Concluída" conta mais uma · E a linha traz o número, a compra, o fornecedor, a nota de entrada e o valor que o
  servidor gravou · E `?ver=` abre a gaveta com os itens, a compra, a devolução da compra (total, recebido, a receber)
  e as ações do estado · E a ocorrência de outra empresa não aparece na lista, não abre na gaveta e cancelar/excluir
  dela é 404 · E a empresa que só tem devoluções de antes abre direto na aba "Por compra".
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda5Test.php` (testes `UC-DEVC-09`).
- **Contrato:** ADR 0465 item 11 · ADR 0093. Onda 5 do roteiro "Devolução V3.2 em produção" (2026-12-10).
- **Status: 🧪**

## UC-DEVC-10 · Cancelar na gaveta devolve a mercadoria e desfaz o valor · `[valor]` `[estoque]`
- **Aceite:** Dado a DC de 3 un de uma compra de 10 un × 12,50, estoque 50 → 47 e devolução da compra 37,50 · Quando
  cancelo com um motivo · Então o estoque volta a 50, o devolvido da linha volta a 0 e a devolução da compra some
  (soma zero) · E sem motivo é recusado · E cancelar de novo é recusado.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda5Test.php` (teste `UC-DEVC-10`).
- **Contrato:** regra mestre de valor e estoque · ADR 0465 (C4).
- **Status: 🧪**

## UC-DEVC-11 · A tela antiga não mexe em compra que já tem DC · `[estoque]`
- **Aceite:** Dado uma compra com devolução pela tela nova · Quando a tela antiga tenta gravar (`POST /purchase-return`)
  ou excluir a devolução da compra · Então nada muda (estoque, devolvido e valor) e a mensagem manda para
  Compras › Devoluções. A tela antiga reescreve a quantidade devolvida inteira e apagaria as ocorrências.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda5Test.php` (teste `UC-DEVC-11`).
- **Status: 🧪**

## UC-DEVC-12 · A NF-e de devolução da DC sai da nota do fornecedor, só nesta empresa · `[T0]` `[valor]`
- **Persona:** o comprador que devolveu mercadoria e precisa mandar a nota de devolução ao fornecedor.
- **Aceite:** Dado a DC-xxxx concluída de 3 un de uma compra de 10 un × 12,50 com a NF-e do fornecedor (ICMS 17%) e o
  XML guardado · Quando abro a prévia na gaveta · Então a nota é de saída (tpNF 1), de devolução (finNFe 4), CFOP 5202,
  referencia o item 1 da nota do fornecedor, e traz vProd 37,50, base 37,50 e ICMS 6,38 (21,25 × 3/10) · E montar a
  prévia não grava nada · E a ocorrência, a compra e o XML de outra empresa são 404 · E com a flag desligada as rotas
  são 404 e a gaveta não mostra a seção; sem `fiscal.nfe.acoes`, 403.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda6Test.php` (testes `UC-DEVC-12`).
- **Contrato:** onda 6 do roteiro "Devolução V3.2 em produção" · ADR 0093 · regra mestre de valor.
- **Status: 🧪**

## UC-DEVC-13 · Não declara duas vezes · `[valor]`
- **Aceite:** Dado a NF-e da primeira DC (3 un) já valendo · Quando monto a da segunda DC (2 un) · Então ela vai pela
  fração acumulada (25,00 e ICMS 4,25; 6,38 + 4,25 = 10,63 = 21,25 × 5/10) · E se as notas já declaradas mais esta
  passarem do que voltou na linha, a emissão é recusada.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda6Test.php` (teste `UC-DEVC-13`).
- **Status: 🧪**

## UC-DEVC-14 · Emitir pela gaveta, uma vez; com a nota valendo a DC não cancela
- **Aceite:** Dado a DC concluída sem nota · Quando emito · Então o emissor recebe a nota uma vez · E a segunda tentativa
  é recusada ("já tem a NF-e de devolução") · E "Cancelar devolução" some da gaveta e a rota recusa ("Cancele a NF-e
  antes") · E os parâmetros não mudam mais · E cancelar a NF-e só vale para a autorizada (justificativa de 15 a 255).
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda6Test.php` (teste `UC-DEVC-14`).
- **Status: 🧪**

## UC-DEVC-15 · Regime e parâmetros na gaveta
- **Aceite:** Dado a DC concluída sem nota · Quando troco a finalidade para industrialização e escolho o item da nota ·
  Então fica guardado na ocorrência, valores fora da lista voltam ao padrão, e a nota passa a CFOP 5201.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda6Test.php` (teste `UC-DEVC-15`).
- **Status: 🧪**

## UC-DEVC-16 · Com NF-e, o estoque sai na autorização e volta no cancelamento · `[T0]` `[estoque]`
- **Persona:** o estoquista que só deve baixar a mercadoria quando a nota de devolução sai ("emitiu a nota, baixou do
  estoque" — Luiz, 2026-12-11).
- **Aceite:** Dado a compra com NF-e do fornecedor · Quando concluo a devolução de 16 un do local G · Então ela fica
  "Concluída", a expedir: o saldo da compra já conta e o estoque de G não muda · E com a nota ainda a caminho nada sai ·
  E com a nota autorizada G vai de 20 a 4 e a devolução fica "Expedida" (uma vez só) · E com a nota cancelada, ao
  abrir a gaveta, G volta a 20 e a devolução fica a expedir de novo · E a nota de uma empresa não mexe no estoque da
  outra.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda7Test.php` (testes `UC-DEVC-16`).
- **Status: 🧪**

## UC-DEVC-17 · A gaveta mostra o acerto, e cancelar o desfaz
- **Aceite:** Dado a devolução concluída com crédito com o fornecedor · Quando abro a gaveta · Então vejo a opção, o
  valor e que foi aplicada · E depois de cancelar, a gaveta mostra o acerto desfeito e o estoque de volta · E uma opção
  fora da lista é recusada sem gravar nada.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda7Test.php` (teste `UC-DEVC-17`).
- **Status: 🧪**

## UC-DEVC-18 · Com NF-e, o que está separado não é prometido duas vezes, e falta de saldo avisa · `[estoque]`
- **Aceite:** Dado 20 un em G e 16 separadas numa devolução à espera da NF-e · Quando concluo outra de 5 un de G · Então é
  recusada (sobram 4) · E sem a mercadoria em G a nota não é enviada · E se a nota for autorizada assim mesmo, o estoque
  não sai pela metade, a gaveta avisa, e a saída acontece ao abri-la com o saldo acertado.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda7Test.php` (teste `UC-DEVC-18`).
- **Status: 🧪**

## UC-DEVC-19 · Nota e acerto com valores diferentes são avisados · `[T0]` `[valor]`
- **Aceite:** Dado a devolução de 200,00 · Quando a NF-e dela dá 215,00 (IPI do fornecedor) · Então a prévia, a emissão e
  a gaveta dizem os dois valores e a diferença · E com valores iguais não há aviso · E a devolução de outra empresa não é lida.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda7Test.php` (teste `UC-DEVC-19`).
- **Status: 🧪**

## UC-DEVC-20 · Registrar a saída quando a NF-e não sai por aqui · `[T0]` `[estoque]` `[valor]`
- **Persona:** o estoquista cuja nota de devolução foi emitida pelo contador, ou que recusou a carga na entrega.
- **Aceite:** Dado a devolução de 16 un de G a expedir · Quando registro a saída com a chave da nota emitida fora · Então G
  vai de 20 a 4, a devolução fica "Expedida", a parcela de 200,00 nasce e a NF-e deixa de ser oferecida · E sem nota
  pede o motivo · E chave com dígito errado, a da nota de entrada, uma já usada, ou a devolução com NF-e a caminho são
  recusadas sem gravar nada · E cancelar devolve tudo · E a devolução de outra empresa não é achada.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda7Test.php` (testes `UC-DEVC-20`).
- **Status: 🧪**

## UC-DEVC-21 · Com NF-e, o acerto só entra no Financeiro quando a mercadoria sai · `[valor]`
- **Persona:** o financeiro que não pode abater uma devolução cuja nota a SEFAZ rejeitou.
- **Aceite:** Dado a compra de 1.000,00 com NF-e · Quando concluo a devolução de 200,00 com "Abater" e a nota é rejeitada ·
  Então não há parcela a receber · E com a nota autorizada nasce a parcela de 200,00, uma vez só · E com a nota cancelada
  a parcela é cancelada, e outra nota autorizada a reabre · E com crédito o saldo do fornecedor segue o mesmo caminho ·
  E com a parcela já agrupada ou o crédito usado a NF-e não é cancelada por aqui.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda7Test.php` (testes `UC-DEVC-21`).
- **Status: 🧪**

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)
- [BACKLOG] Homologação real da NF-e de devolução de compra na SEFAZ (precisa de certificado; roteiro no handoff, seção 22).
- [BACKLOG] Total devolvido e total devido (rodapé/KPIs) — decisão [W], com dupla prova.
- [BACKLOG] Registrar pagamento, editar e excluir pela tela nova (PR próprio, regra mestre de valor).
- [BACKLOG] Cancelar com a conta a receber já baixada no Financeiro: o serviço recusa ("estorne a baixa antes"), falta o teste.
- [BACKLOG] Cancelar com o fornecedor já tendo pago mais do que a devolução valeria depois: o serviço recusa (C4), falta o teste.

## Trilha do tempo
- 2026-12-14 · [W+C] UC-DEVC-17 ampliado: devolução cancelada não aparece "A expedir" e diz se a mercadoria chegou a sair.
- 2026-12-14 · [W+C] UC-DEVC-20..21 (saída registrada à mão; acerto lançado só quando a mercadoria sai).
- 2026-12-14 · [W+C] UC-DEVC-18..19 (reserva e falta de saldo na saída pela NF-e; diferença entre a nota e o acerto).
- 2026-10-13 · [CL] criado com a F3 da thread `compras/playbook/08`.
- 2026-11-05 · [CL] UC-DEVC-06 (lote 0 da auditoria de Compras, PR 0.5).
- 2026-12-02 · [F+C] UC-DEVC-07 e UC-DEVC-08 (onda 0 do roteiro "Devolução V3.2 em produção").
- 2026-12-04 · [C] UC-DEVC-07 🧪 → ✅ (teste entrou na lane de Purchase no #11905; 5 pass no manifesto).
- 2026-12-10 · [F+C] UC-DEVC-09..11 (onda 5 do roteiro "Devolução V3.2": ocorrências DC, abas, gaveta, cancelar).
- 2026-12-11 · [F+C] UC-DEVC-12..15 (onda 6: NF-e de devolução de compra na gaveta).
- 2026-12-11 · [F+C] UC-DEVC-16..17 (onda 7: expedição pela NF-e e acerto no Financeiro na gaveta).
