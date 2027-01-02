---
casos: Registrar — ocorrência de devolução de venda · /vendas/devolucoes/venda/{venda}
irmaos: Registrar.charter.md (lei) · Registrar.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: valor e estoque da devolução passam por aqui; o saldo por item e o isolamento por empresa não mudam num refactor visual.
owner: wagner
last_run: "2027-01-01"
last_run_ci: "criado em 2026-12-03 (ADR 0465, onda 1, passo 3). Veredito dos UCs segue o da lane Domain · Pest (MySQL); passo 4 trouxe UC-DVREG-09 e 10 (prévia financeira e vale-troca); onda 2 (2026-12-04) trouxe UC-DVREG-11 (NF-e de devolução ao concluir); onda 3 (2026-12-08) trouxe UC-DVREG-12 (o que fazer com o valor: abater, crédito, vale, parcela a pagar, estorno, cobrar), teste em DevolucaoFinanceiroOnda3Test; onda 4 (2026-12-08) trouxe UC-DVREG-13..18 (resolução por item: Devolver, Refazer, Abater), teste em DevolucaoRefazerAbaterOnda4Test; pontos do Wagner (2026-12-09) trouxeram UC-DVREG-19 e 20 (item em partes com motivo e causa; razão de lançamentos), teste em DevolucaoRastroOnda4Test; comparação com o mercado (2026-12-09) trouxe UC-DVREG-21..23 (prazo da troca, refazer na Oficina/Assistência, abrir a venda da troca), teste em DevolucaoSetoresOnda4Test; onda 5 (2026-12-09) trouxe UC-DVREG-24 e 25 (aprovação por valor e inspeção no recebimento), teste em DevolucaoAlcadaInspecaoOnda5Test; decisão 4 do Luiz (2026-12-10) mudou o caminho sem escolha financeira do UC-DVREG-14 (parcela a pagar em vez de abater a parcela da venda), teste em Modules/Financeiro/Tests/Feature/DevolucaoSemEscolhaAPagarContratoTest; decisão 8 do Luiz (2026-12-10) trouxe UC-MM-03 (de qual parcela sai o abatimento; a próxima em aberto vem marcada), teste em DevolucaoAbaterParcelaEscolhidaTest; decisão 4 do Luiz (2026-12-10) trouxe UC-DVREG-26 (o abater agrupa sozinho, com a prévia na tela), teste em DevolucaoFinanceiroOnda3Test e tests/js/devolucao-agrupa-sozinho.test.tsx"
---

<!-- REVALIDAÇÃO 2027-01-02 (G-6): os campos de cada opção do Financeiro ficam dentro dela, o aviso diz o que falta de fato (UC-DVREG-32, novo) e no celular cada item é um quadro (UC-DVREG-33, novo). Valor, estoque e Financeiro não mudam. Os testes de tela da devolução foram reexecutados e passam. -->
<!-- REVALIDAÇÃO 2027-01-01 (G-6): o aviso de causa fica junto da causa (UC-DVREG-31, novo). Os testes de tela da devolução foram reexecutados e passam. Nenhum UC anterior muda de texto. -->
<!-- REVALIDAÇÃO 2026-12-31 (G-6): desde 28/12 a tela mudou só no texto (#13526). Com o destino em Perdas, ou com o laudo
"Avariado", a linha diz "Vai para Perdas · NF-e de devolução" e o cartão da NF-e diz para onde a peça vai, em vez de
"volta ao estoque" (UC-VLOJ-814, teste em `tests/js/devolucao-desconto-da-venda.test.tsx`). Destino, valor, estoque e o
pedido enviado são os mesmos. Nenhum UC daqui muda; UC-DVREG-27, 29 e 30 já têm teste que os cita e passam de ⬜ para 🧪. -->

<!-- REVALIDAÇÃO 2026-12-24 (G-6): troca recebida em outra loja da rede (chave `troca_de_outra_loja`, UC-VLOJ-405 a 407). Só quando o
servidor manda `local_que_recebe` a peça entra na loja de quem atende; sem ele, a tela é a de antes. Nenhum UC daqui muda. -->

<!-- REVALIDAÇÃO 2026-12-23 (G-6, aprovado pela Maiara em 2026-12-23, caso DV-0005 da Rota Livre): a devolução
devolve o VALOR PAGO. O desconto geral da venda vem sugerido em % também quando foi lançado em valor fixo
(antes vinha 0 e a troca devolvia o preço das peças). A tela avisa que a venda teve desconto e mostra os dois
valores; desconto menor que o da venda pede o motivo, que fica na ocorrência, e o servidor recusa concluir
ou confirmar sem ele. Percentual gravado fora de 0–100% aparece como "desconto errado" e não trava.
Nasce UC-DVREG-29; os demais UCs não mudam. -->

<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-DVREG-27; os demais UCs não mudam. -->

# Casos de Uso & Aceite — Registrar — ocorrência de devolução de venda

<!-- REVALIDAÇÃO 2026-12-21 (G-6: o .tsx mudou): "Abrir a venda da troca" vai para a venda que o servidor
     indica (`troca.venda_url`). Só mudam o destino e quando a opção aparece; o pedido de concluir, o
     valor e o estoque são os mesmos. UC-DVREG-23 muda; novo: UC-DVREG-28. -->

<!-- REVALIDAÇÃO 2026-12-10 (G-6, decisão 4 do Luiz, aprovada em 2026-12-10): no bloco Financeiro,
     "Abater" passa a mostrar a prévia do agrupamento que o recebimento faz sozinho com a parcela
     escolhida (decisão 8) — "Ao receber, agrupada com a parcela X (300,00): fica 250,00 a receber,
     vence em dd/mm" (vence com a parcela; sobra a pagar ao cliente também, nunca antes de hoje;
     valor igual ao aberto: "fica quitada"). Parcela com boleto
     registrado no banco: aviso de que não agrupa sozinho e fica para o Financeiro. Mudou só o texto
     do efeito (EscolhaFinanceira.tsx); o pedido enviado é o mesmo. UC-DVREG-12 muda; novo: UC-DVREG-26. -->

<!-- REVALIDAÇÃO 2026-12-10 (G-6, decisão 4 do Luiz "seguir caminho do Luiz"): a devolução feita SEM
     escolha financeira (API do Connector, tela antiga, ocorrência sem o bloco Financeiro) passa a
     seguir a mesma regra do "abater": a parcela da venda NÃO muda e nasce uma parcela A PAGAR ao
     cliente (compensar no próximo acerto, data de hoje), que o Financeiro agrupa com a da venda
     (300,00 − 50,00 = 250,00). Venda quitada: a mesma parcela a pagar. Vale para devolução gravada a
     partir de 2026-12-10 (`financeiro.devolucao_a_pagar_desde`); as gravadas antes seguem abatendo a
     parcela da venda como sempre, sem reprocessar. Nada muda na tela. UC-DVREG-14 muda. -->

<!-- REVALIDAÇÃO 2026-12-09 (G-6, onda 5 · decisão do Luiz "8 pode fazer"): (1) aprovação por valor
     (alçada): com o limite da empresa configurado e a devolução acima dele, quem não aprova vê
     "passa do limite ... precisa de aprovação", "Concluir" desligado e o botão "Pedir aprovação" (salva
     o rascunho com o pedido). O rascunho aprovado conclui até o total aprovado; editado para mais,
     pede de novo. O administrador e quem tem `sell_return.aprovar` concluem direto. O POST concluir
     recusa com 422 do mesmo jeito. (2) Inspeção no recebimento: com a mercadoria na mão, cada item que
     volta ganha o laudo (Conforme, Avariado, Sem defeito constatado) e uma observação; Avariado vai
     para Perdas qualquer que seja o depósito; inspeção obrigatória sem laudo desliga "Concluir" e o
     servidor recusa. Aguardando o recebimento, o laudo é dado na gaveta. Novos: UC-DVREG-24 e 25. -->

<!-- REVALIDAÇÃO 2026-12-09 (G-6, comparação com o mercado, PR #12132): (1) prazo da troca por
     desistência: com o prazo da empresa vencido e um item com motivo "Desistência", a tela avisa
     ("Troca fora do prazo") e só o administrador conclui; o POST concluir recusa com 422 para os
     outros. Defeito e os demais motivos não têm esse prazo. (2) Venda que veio de OS da Oficina ou da
     Assistência técnica: o aviso da refação diz que abre a OS de garantia lá, ligada à original, e o
     "Cobrável" vira "cobra na própria OS" (sem venda em rascunho). (3) Com valor e a escolha "vale",
     a opção "Abrir a venda da troca ao concluir" leva para a tela de venda com o cliente; o vale
     entra como Adiantamento. Novos: UC-DVREG-21..23. UC-DVREG-14 ganha a ressalva da escolha. -->

<!-- REVALIDAÇÃO 2026-12-09 (G-6, decisão do Luiz no PR #12132): "Abater" no bloco Financeiro não
     abate mais a parcela da venda. A nota de entrada gera uma parcela A PAGAR ao cliente (compensar no
     próximo acerto, data de hoje) e o Financeiro a agrupa com a parcela da venda (+300,00 − 50,00 =
     +250,00). O "caixa fechado" não bloqueia mais o abater (a parcela não muda). A prévia por parcela
     saiu do bloco; o texto mostra a parcela a pagar e o saldo depois de agrupar. UC-DVREG-12 muda. -->
<!-- REVALIDAÇÃO 2026-12-09 (G-6, onda 4 · pontos do Wagner): o item pode ser dividido em partes
     (botão "Dividir"; cada parte tem resolução, quantidade ou %, motivo e CAUSA: Produção, Arte,
     Comercial, Transporte, Cliente). Devolver + refazer somam até o saldo; o abatimento vale sobre o
     que fica com o cliente e vários abatimentos no mesmo item vão em sequência. A causa é obrigatória
     na tela e opcional no POST (API e testes antigos). UC-DVREG-13 muda: o mesmo item pode entrar mais
     de uma vez, desde que as partes caibam no saldo. Novos: UC-DVREG-19 e 20. -->
<!-- REVALIDAÇÃO 2026-12-09 (G-6, onda 4): os cartões de documentos (DocumentosDaOcorrencia) passam a usar
     Inline/Stack em vez de flex solto (catraca de layout, ADR 0253); nada muda no comportamento. -->
<!-- REVALIDAÇÃO 2026-12-08 (G-6, onda 4): a tabela ganha a coluna "Resolução" (Não entra, Devolver,
Refazer, Abater) e "Qtd. ou %"; o botão "Devolver todo o saldo" vira "Marcar todos" (Devolver · Refazer ·
Abater · Limpar) e o "Devolver" mantém o data-contract `devolver-tudo`. Item sem resolução não vai ao
servidor; item sem `resolucao` no POST continua sendo "devolver" (API e testes antigos). A Conferência
mostra os três documentos e a ordem; o painel vira "Resultado da ocorrência" (Valor que sai da venda =
devolução + abatimento). UC-DVREG-01..12 intactos no POST (mesmo payload, campos a mais opcionais);
na tela, o item passa a precisar da resolução antes da quantidade. Novos: UC-DVREG-13..18. -->

<!-- REVALIDAÇÃO 2026-12-08 (G-6, onda 3): o bloco "Financeiro" troca o rádio "Pagar depois / Vale-troca"
pela escolha da onda 3 (EscolhaFinanceira): abater as parcelas, crédito com validade, vale-troca, parcela a
pagar, estorno na adquirente e cobrar normalmente, com as opções e os bloqueios vindos do servidor. A tela
manda `financeiro` no concluir em vez de `vale_troca`. O servidor ainda aceita `vale_troca` sem
`financeiro` (API e caminho antigo), então UC-DVREG-10 segue valendo pelo POST; UC-DVREG-01..09 e 11
intactos (mesmo payload). Novo: UC-DVREG-12. -->

> **Fonte:** protótipo `prototipo-ui/cowork/Wagner/devolucao-v3-2.html` (modo venda) + ADR 0465.
>
> **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoVendaTelasContratoTest.php` — tenant 98 × vítima 99, `DatabaseTransactions`, conta à mão no cabeçalho.
> **Lane:** `Domain · Pest (MySQL)` — `.github/workflows/domain-pest.yml`.
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## UC-DVREG-01 · Saldo por linha e "já voltou N na DV-x" `[must]`
- **Aceite:** Dado 2 de 5 já devolvidas na DV-xxxx · Quando abre o registro · Então a linha traz vendida 5, devolvida 2, reservada 0, saldo 3, preço 10,00 e a ocorrência DV-xxxx com 2; os 6 motivos com o depósito da empresa; os locais só da empresa.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVREG-01`.
- **Status: 🧪**

## UC-DVREG-02 · Venda de outra empresa: 404 e nada gravado `[T0]` `[must]`
- **Aceite:** Dado uma venda do tenant 99 · Quando abre o registro ou posta rascunho/concluir · Então 404; linha alheia em venda própria dá 422; retomar rascunho alheio dá 404; nada muda nos dois.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVREG-02`.
- **Status: 🧪**

## UC-DVREG-03 · Rascunho no servidor, sem mexer em estoque, mesmo número `[V0]` `[E0]` `[must]`
- **Aceite:** Dado um rascunho de 3 un (30,00) · Então estoque e devolvido não mudam e o saldo segue 5 · Quando salva de novo com 1 un · Então o mesmo DV-xxxx, total 10,00, um item · Quando abre `?rascunho=` · Então os itens voltam.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVREG-03`.
- **Status: 🧪**

## UC-DVREG-04 · Concluir com a mercadoria na mão `[V0]` `[E0]` `[must]`
- **Aceite:** Dado venda de 5 × 10,00 e estoque 5 · Quando conclui 2 un · Então concluída, total 20,00, estoque 7, devolvido 2, sell_return 20,00, canal tela, autor o usuário.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVREG-04`.
- **Status: 🧪**

## UC-DVREG-05 · Concluir sem a mercadoria reserva o saldo `[E0]` `[must]`
- **Aceite:** Quando conclui 2 un sem receber · Então aguardando o recebimento, estoque e devolvido iguais, e o registro mostra reservada 2 e saldo 3.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVREG-05`.
- **Status: 🧪**

## UC-DVREG-06 · Passar do saldo é recusado `[E0]` `[must]`
- **Aceite:** Quando pede 6 de um saldo 5 · Então 422 com mensagem, nada muda e não sobra rascunho.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVREG-06`.
- **Status: 🧪**

## UC-DVREG-07 · Motivo e depósito por item `[must]`
- **Aceite:** Quando grava um item "personalizado" para Perdas · Então o item guarda motivo, destino perda e o local da venda · Quando manda motivo fora da lista · Então 422.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVREG-07`.
- **Status: 🧪**

## UC-DVREG-08 · Depósito de outra empresa é recusado `[T0]` `[must]`
- **Aceite:** Quando manda como depósito um local do tenant 99 · Então 422 e nada gravado nos dois.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVREG-08`.
- **Status: 🧪**

## UC-DVREG-09 · Prévia financeira pela conta do servidor, sem gravar `[V0]` `[T0]` `[must]`
- **Aceite:** Dado a venda de 5 × 10,00 sem devolução · Quando pede a prévia de 2 un · Então a ocorrência dá 20,00, a devolução da venda vai de 0 a 20,00, o devido ao cliente é 20,00 e nada é gravado · Depois de receber essas 2, a prévia de mais 1 un dá 10,00 e leva a devolução de 20,00 a 30,00 · Com título da venda em aberto, mostra quanto abate e quanto vira crédito · Venda do tenant 99 → 404. (Vinha do registro antigo, UC-SRADD-09.)
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVREG-09`.
- **Status: 🧪**

## UC-DVREG-10 · Concluir com vale-troca `[V0]` `[E0]` `[must]`
- **Aceite:** Dado uma venda com cliente cadastrado (saldo 0) · Quando conclui 2 un com a mercadoria e "Vale-troca" · Então estoque 5 → 7, a devolução da venda é 20,00 e já fica paga, e o saldo do cliente vai a 20,00 · Sem a mercadoria · Então o vale é ignorado · Com o Cliente padrão · Então a opção vem desligada, e se pedida a devolução fica gravada e o vale é recusado com o motivo. (US-VEST-021.)
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVREG-10`.
- **Status: 🧪**

## UC-DVREG-11 · Emitir a NF-e de devolução ao concluir `[V0]` `[E0]` `[must]`
- **Aceite:** Dado a flag ligada, a permissão fiscal e a venda com NF-e autorizada · Então o registro mostra "Emitir a NF-e de devolução ao concluir" já marcado, com os avisos da nota da venda · Quando conclui 1 un com a mercadoria · Então a NF-e da ocorrência nova sai com 1 un e o devolvido vai a 3 · Dado a nota da venda cancelada · Quando conclui · Então a devolução fica gravada (devolvido 4) e a resposta diz por que a nota não saiu. Sem a mercadoria, a nota não sai (sai no recebimento).
- **Teste:** `DevolucaoNfePorOcorrenciaTest` — `UC-DVREG-11`.
- **Status: 🧪**

## UC-DVREG-12 · O que fazer com o valor da devolução (onda 3) `[V0]` `[E0]` `[must]`
- **Aceite:** Dado a venda a prazo em 3 parcelas abertas (20,00 · 15,00 · 15,00) · Quando abre o registro · Então o bloco Financeiro lista as parcelas, oferece "Abater: parcela a pagar agrupada com a da venda" já marcado, crédito com validade, vale-troca, parcela a pagar, "Cobrar normalmente" (só venda sem nota) e o estorno (só venda no cartão) · Quando conclui 2 un abatendo · Então nasce a parcela a pagar de 20,00 ligada à ocorrência, agrupada sozinha com a parcela escolhida, a próxima em aberto se não trocar (20,00 − 20,00 = 0,00: P1 fica quitada pelo agrupamento, 15,00 · 15,00 não mudam; valor_total de cada uma segue o de sempre) e o estoque vai 5 → 7 · Dado o caixa fechado (venda fora do prazo de edição) · Então o abater continua liberado, porque o valor da parcela da venda não muda (decisões do Luiz, 2026-12-09 e 2026-12-10; ver UC-DVREG-26).
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoFinanceiroOnda3Test.php` — `UC-DVREG-12` (com UC-FDEV-08..16).
- **Status: 🧪**

## UC-DVREG-13 · Resolução por item e "Marcar todos" `[must]`
- **Aceite:** Dado uma venda com 3 itens · Quando abre o registro · Então cada linha tem "Resolução" (Não entra, Devolver, Refazer, Abater) começando em "Não entra" · Quando marca todos como Devolver · Então cada linha vem com o saldo · Refazer vem com 1 · Abater vem com 10% · Limpar volta tudo para "Não entra" · Refazer some quando a Produção não está disponível e Abater quando a venda está bloqueada · O mesmo item pode entrar em várias partes (ver UC-DVREG-19); partes que passam do saldo: 422.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoRefazerAbaterOnda4Test.php` — `UC-DVREG-13`.
- **Status: 🧪**

## UC-DVREG-14 · Abater: percentual sobre o que o item ainda vale `[V0]` `[must]`
- **Aceite:** Dado 10 placas a 100,00 (venda sem NF-e) · Quando abate 20% · Então o abatimento é 200,00, o estoque não muda, o título da venda não muda e nasce a parcela a pagar de 200,00 ao cliente (caminho sem escolha financeira, regra do Luiz de 2026-12-10; devolução gravada antes disso segue abatendo o título da venda; com a escolha "abater" é o mesmo resultado: UC-DVREG-12) · Quando depois devolve 3 · Então a devolução vale 240,00 (3 × 80,00) · Dado um banner de 500,00 · Quando abate 40% (200,00) e depois mais 10% · Então o segundo vale 30,00 (10% de 300,00) · Percentual 0 ou acima de 100 é recusado · Item com devolução aguardando o recebimento não abate.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoRefazerAbaterOnda4Test.php` — `UC-DVREG-14` · `Modules/Financeiro/Tests/Feature/DevolucaoSemEscolhaAPagarContratoTest.php` — `UC-DVREG-14` (parcela em aberto, quitada, antiga intocada, isolamento 98 × 99).
- **Status: 🧪**

## UC-DVREG-15 · Refazer abre a OS de retrabalho; cobrável cria a venda em rascunho `[E0]` `[must]`
- **Aceite:** Dado 2 un a refazer em garantia · Quando conclui · Então nasce uma OS de retrabalho (origem retrabalho, tipo garantia, motivo, ligada à linha da venda) e nada muda no estoque nem no valor da venda · Cobrável · Então nasce também uma venda nova em RASCUNHO para o mesmo cliente, ao preço da venda original, sem título no financeiro e sem baixa de estoque · Sem tipo ou motivo da refação: 422.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoRefazerAbaterOnda4Test.php` — `UC-DVREG-15`.
- **Status: 🧪**

## UC-DVREG-16 · As três resoluções geram os três documentos, nesta ordem `[V0]` `[E0]` `[must]`
- **Aceite:** Dado uma venda com NF-e autorizada e a Nota de Crédito ligada · Quando uma ocorrência devolve um item, refaz outro e abate o terceiro · Então sai a NF-e de devolução (finNFe 4), depois a Nota de Crédito (finNFe 5, tpNFCredito 04, sem ICMS/PIS/COFINS, referenciando a NF-e da venda) e depois a OS de retrabalho · Se a NF-e é recusada · Então a Nota de Crédito espera e a gaveta oferece "Gerar documentos pendentes".
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoRefazerAbaterOnda4Test.php` — `UC-DVREG-16`.
- **Status: 🧪**

## UC-DVREG-17 · Abater com NF-e espera a liberação; sem nota abate só no financeiro `[must]`
- **Aceite:** Dado uma venda com NF-e 55 autorizada e a chave `fiscal.nota_credito` desligada · Então "Abater" vem bloqueado com o motivo ("espera a validação do contador") e o POST é recusado · Dado uma venda sem NF-e (ou só com NFC-e) · Então abater é permitido, só no financeiro, com o aviso.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoRefazerAbaterOnda4Test.php` — `UC-DVREG-17`.
- **Status: 🧪**

## UC-DVREG-18 · Refazer e abater em venda de outra empresa: 404 `[T0]` `[must]`
- **Aceite:** Dado uma venda do tenant 99 · Quando o tenant 98 posta abater ou refazer nela · Então 404 e nada muda nos dois (nenhuma OS, nenhuma venda nova, título intacto).
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoRefazerAbaterOnda4Test.php` — `UC-DVREG-18`.
- **Status: 🧪**

## UC-DVREG-19 · Um item em várias partes, cada uma com motivo e causa `[V0]` `[must]`
- **Aceite:** Dado 10 placas a 100,00 · Quando devolve 3 (causa Produção) e abate 10% do mesmo item (causa Comercial) · Então a devolução vale 300,00 e o abatimento 70,00 (10% das 7 que ficam) · Dado um banner de 500,00 · Quando abate 40% e 10% na mesma ocorrência · Então 200,00 + 30,00 = 230,00 · Quando devolver + refazer passam do saldo · Então 422 e nada é gravado · Causa fora da lista: 422.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoRastroOnda4Test.php` — `UC-DVREG-19`.
- **Status: 🧪**

## UC-DVREG-20 · Razão de lançamentos: cada efeito com a sua conta; cancelar estorna `[V0]` `[must]`
- **Aceite:** Dado uma ocorrência efetivada com devolução, abatimento e refação em garantia · Então o razão tem uma linha por parte (devolução → devolucao_vendas, abatimento → abatimento_concedido, garantia → perda_qualidade com valor 0) com motivo e causa, e a soma do que abate do cliente é igual ao total da ocorrência · Receber de novo não duplica · Quando cancela · Então cada linha ganha o estorno (valor negativo, ligado à original) e o saldo do razão volta a zero.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoRastroOnda4Test.php` — `UC-DVREG-20`.
- **Status: 🧪**

## UC-DVREG-21 · Prazo da troca por desistência; fora dele só o administrador `[E0]` `[must]`
- **Narrativa:** a loja de roupa aceita troca por desistência até 7 dias da venda (a regra é dela; o CDC só obriga o arrependimento na compra fora da loja). Defeito não tem esse prazo da loja.
- **Aceite:** Dado o prazo de 7 dias na configuração e uma venda de 10 dias atrás · Quando o usuário comum conclui devolvendo 1 placa com motivo Desistência · Então 422 ("vale até 7 dias da venda, e esta venda tem 10") e nada muda (estoque 20, nenhuma ocorrência) · Quando o motivo é Defeito · Então conclui (estoque 20 + 1 = 21) · Quando o administrador da empresa conclui a desistência · Então conclui (21 + 1 = 22) · A tela mostra o aviso "Troca fora do prazo" e desliga "Concluir" para quem não é administrador · A outra empresa segue sem prazo.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoSetoresOnda4Test.php` — `UC-DVREG-21`. · tela: `tests/js/devolucao-onda4-setores.test.tsx` (Vitest).
- **Status: 🧪**

## UC-DVREG-22 · Refazer em venda de OS da Oficina ou da Assistência abre a OS de garantia lá `[E0]` `[T0]` `[must]`
- **Narrativa:** a oficina mecânica e a assistência técnica não usam a Produção; o retrabalho é uma OS nova no próprio módulo, ligada à OS original (garantia do serviço).
- **Aceite:** Dado a venda V gerada pela OS O da Oficina · Quando abre o registro · Então a refação diz "abre uma OS de garantia na Oficina" · Quando conclui refazendo 1 banner em garantia · Então nasce uma OS na Oficina com `garantia_de_id` = O e `devolucao_ocorrencia_id` = a ocorrência, os itens com valor 0, na etapa inicial; a ocorrência guarda `refacao_os_modulo` = oficina e o id; nenhuma OS da Produção · Cobrável · Então não nasce venda em rascunho (cobra na própria OS) · Cancelar a ocorrência com a OS ainda na etapa inicial cancela a OS; depois que ela andou, recusa · Na Assistência técnica sem status de cancelamento cadastrado, recusa e nada é excluído (decisão do Luiz, PR #12169) · Lida como a empresa 99, a venda do 98 não tem setor · A Assistência técnica (Repair) segue o mesmo contrato pela `repair_job_sheet_id` da venda.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoSetoresOnda4Test.php` — `UC-DVREG-22`; contrato dos módulos em `Modules/OficinaAuto/Tests/Feature/OsDeGarantiaDaDevolucaoContratoTest.php` e `Modules/Repair/Tests/Feature/OsDeGarantiaDaDevolucaoTest.php`. · tela: `tests/js/devolucao-onda4-setores.test.tsx` (Vitest).
- **Status: 🧪**

## UC-DVREG-23 · Troca no balcão: abrir a venda da troca ao concluir `[must]`
- **Narrativa:** na troca, o cliente devolve e leva outra peça na hora. O vale-troca vira saldo dele, e a venda nova abre já com o cliente.
- **Aceite:** Dado uma devolução com valor, cliente identificado e a escolha "Vale-troca" · Então aparece "Abrir a venda da troca ao concluir", marcado · Quando conclui (sem esperar recebimento) · Então a tela vai para a venda com `?contact_id={cliente}&origem=devolucao_troca:{ocorrência}` e a venda nova grava a origem · O servidor diz qual venda (`troca.venda_url`): `/pos/create` com o caixa do usuário aberto; `/sells/create` sem caixa aberto, porque o balcão desviaria para a abertura de caixa e perderia o cliente; nenhuma para quem não pode vender, e aí a opção não aparece · Desmarcado, ou com outra escolha, ou aguardando o recebimento · Então segue o caminho de sempre · A tela de venda (usada pela empresa 4) não muda: só recebe o cliente pela URL, como em US-SELL-080.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoSetoresOnda4Test.php` — `UC-DVREG-23` (a tela recebe o cliente, o prazo e a venda a abrir); a venda pré-preenchida já é coberta por US-SELL-080. · tela: `tests/js/devolucao-onda4-setores.test.tsx` (Vitest) · jornada: `e2e/usabilidade-tarefas/tarefas2-vendas.spec.ts` (T24).
- **Status: 🧪**

## UC-DVREG-28 · Quem não pode devolver não vê "Devolução" no menu da venda `[must]`
- **Narrativa:** o vendedor sem a permissão clicava em "Devolução" na lista de vendas e caía num erro 403.
- **Aceite:** Dado um usuário sem `access_sell_return` nem `access_own_sell_return` · Quando abre "Ações" de uma venda em `/sells` · Então "Devolução" não aparece (a lista traz `pode_devolver: false`) · E `/vendas/devolucoes/venda/{venda}` e o concluir respondem 403, sem gravar nada · Com qualquer uma das duas permissões · Então a ação aparece e abre o registro.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoSetoresOnda4Test.php` — `UC-DVREG-28`. · tela: `tests/js/sells-index-devolucao-permissao.test.tsx` (Vitest) · jornada: `e2e/usabilidade-tarefas/tarefas2-vendas.spec.ts` (QA T24).
- **Status: 🧪**

## UC-DVREG-24 · Aprovação por valor (alçada): acima do limite, pede aprovação `[E0]` `[T0]` `[must]`
- **Narrativa:** a empresa não quer que um atendente devolva valor alto sozinho. Acima do limite, quem registra pede; o dono, o gerente ou quem tem a permissão de aprovar aprova pela lista.
- **Aceite:** Dado o limite de 150,00 e a venda de 10 placas a 100,00 (estoque 20) · Quando o usuário comum conclui devolvendo 2 placas (200,00) · Então 422 ("precisa de aprovação") e nada muda (estoque 20, nenhuma ocorrência) · Quando salva o rascunho com "Pedir aprovação" · Então o rascunho guarda quem pediu e quando · O usuário comum não aprova (422); o administrador do 99 não enxerga o rascunho do 98 (404) · Quando o administrador do 98 aprova · Então a aprovação vale até 200,00 · Quando o usuário comum conclui com 3 placas (300,00) · Então 422 · Com 2 placas (200,00) · Então conclui (20 + 2 = 22) · A outra empresa segue sem limite · Na tela: acima do limite, "Concluir" desligado, aviso e "Pedir aprovação"; quem aprova e o rascunho aprovado concluem direto.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoAlcadaInspecaoOnda5Test.php` — `UC-DVREG-24`. · tela: `tests/js/devolucao-onda5-alcada-inspecao.test.tsx` (Vitest).
- **Status: 🧪**

## UC-DVREG-25 · Inspeção no recebimento: laudo por item; avariado vai para Perdas `[E0]` `[must]`
- **Narrativa:** quem recebe a mercadoria confere o estado dela. O que chegou avariado não volta para a venda; o "sem defeito constatado" fica registrado para a conversa com o cliente.
- **Aceite:** Dado a inspeção obrigatória e a mercadoria na mão · Quando conclui devolvendo 2 placas sem laudo · Então 422 ("a inspeção é obrigatória") e nada muda (estoque 20) · Quando conclui com o laudo "Avariado" e a observação "Chegou rasgado" · Então o item grava a condição, a observação, quem e quando, e vai para Perdas: estoque 20 + 2 − 2 = 20 · A outra empresa segue sem inspeção obrigatória · Na tela: o bloco "Inspeção no recebimento" lista os itens que voltam; obrigatória sem laudo desliga "Concluir"; aguardando o recebimento, o bloco não aparece (o laudo é dado na gaveta); opcional, conclui sem laudo.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoAlcadaInspecaoOnda5Test.php` — `UC-DVREG-25`. · tela: `tests/js/devolucao-onda5-alcada-inspecao.test.tsx` (Vitest).
- **Status: 🧪**

<!-- REVALIDAÇÃO 2026-12-10 (G-6, decisão 8 do Luiz, caso UC-MM-03 metalmecânica): na escolha
     "Abater" do bloco Financeiro aparece "Abater da parcela", com as parcelas da venda que ainda têm
     saldo (a paga não aparece); a próxima em aberto já vem marcada. A parcela a pagar da devolução
     agrupa só com a parcela escolhida e vence com ela (nunca antes de hoje). O efeito mostra o saldo
     da parcela escolhida menos o valor. Só devolução nova: "abater" gravado antes segue como foi
     gravado. Os outros campos do pedido não mudam; ganha `financeiro.parcela_titulo_id`. Novo: UC-MM-03. -->

## UC-MM-03 · Obra ou venda em várias parcelas: de qual parcela sai o abatimento `[V0]` `[T0]` `[must]`
- **Narrativa:** a venda (ou obra) é faturada por etapa, em várias parcelas. Quando há abatimento ou devolução com "Abater", quem registra escolhe de qual parcela a receber ele sai; a próxima em aberto já vem marcada.
- **Aceite:** Dado a venda de 50,00 com P1 10,00 paga, P2 20,00 (vence em 30 dias) e P3 20,00 (60 dias) · Quando devolve 1 un (10,00) com "Abater" sem trocar a parcela · Então nasce a parcela a pagar de 10,00 vencendo com P2, e o recebimento já a agrupa só com P2 (decisão 4, UC-DVREG-26): 20,00 − 10,00 = 10,00 a receber, vencendo com P2; P3 não muda; o cliente deve 20,00 + 10,00 = 30,00 · Quando troca para P3 · Então a parcela a pagar vence com P3 (60 dias) · Escolher a P1 (paga), uma parcela de outra venda ou de outra empresa: 422 e nada gravado · Escolhida e paga antes do recebimento: vai para a próxima em aberto · "Abater" gravado antes desta regra segue vencendo hoje e agrupando com todas as abertas.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoAbaterParcelaEscolhidaTest.php` — `UC-MM-03`. · tela: `tests/js/devolucao-abater-parcela-escolhida.test.tsx` (Vitest).
- **Status: 🧪**

## UC-DVREG-26 · Abater agrupa sozinho a parcela a pagar com a parcela a receber `[V0]` `[E0]` `[T0]` `[must]`
- **Narrativa:** o Luiz não quer que o Financeiro precise juntar à mão a parcela a pagar da devolução com a parcela a receber da venda. Quem registra vê antes quanto o cliente vai pagar; o boleto já registrado no banco não pode continuar pagável com o valor velho.
- **Aceite:** Dado a venda a prazo com P1 30,00 (vence em 30 dias) e P2 20,00 (60 dias) · Quando conclui 2 un (20,00) abatendo · Então a parcela a pagar de 20,00 sai agrupada sozinha com a parcela escolhida no "Abater" (UC-MM-03; sem trocar, a próxima em aberto, P1): parcela nova de 30,00 − 20,00 = 10,00 a receber, vencendo com P1; P2 não muda; o cliente deve 20,00 + 10,00 = 30,00 = 50,00 − 20,00 · Se o valor passa do aberto da parcela escolhida, sobra a pagar ao cliente, vencendo com ela (nunca antes de hoje) · Dado a parcela escolhida com boleto registrado no banco · Então não agrupa sozinho: a ocorrência guarda o aviso "boleto registrado no banco" e o Financeiro agrupa depois de cancelar o boleto (UC-COB-08) · Venda quitada: "Abater" segue bloqueado ("Não há parcela em aberto.") e nada muda · Escolha gravada antes de 2026-12-10 (sem `agrupar_sozinho`) segue à mão; nada gravado muda · O agrupamento do 98 só junta parcelas do 98; nada do 99 muda · Na tela: antes de concluir, o efeito mostra "Ao receber, agrupada com a parcela X (30,00): fica 10,00 a receber, vence em dd/mm", ou o aviso do boleto.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoFinanceiroOnda3Test.php` — `UC-DVREG-26` (com UC-FDEV-08..10, 18, 20..24). · tela: `tests/js/devolucao-agrupa-sozinho.test.tsx` (Vitest).
- **Status: 🧪**

## UC-DVREG-27 · Depois das 21h, a parcela ao cliente vence 7 dias depois de hoje `[V0]` `[must]`
- **Persona:** quem registra a devolução à noite.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando escolho gerar parcela a pagar · Então o vencimento sugerido é 27/12 e o mínimo é 20/12.
- **Teste:** `tests/js/devolucoes-hoje-no-fuso-do-brasil.test.tsx` — `UC-DVREG-27` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: 🧪**

## UC-DVREG-29 · A venda teve desconto: devolve o valor pago, e devolver mais pede o motivo `[V0]` `[E0]` `[must]`
- **Persona:** quem faz a troca no balcão, com a venda de origem escolhida.
- **Aceite:** Dado a venda (valores fictícios) de 120,00 + 180,00 com 9,9% de desconto (ou 29,71 fixo) · Quando devolvo as duas peças · Então o desconto vem sugerido em %, a tela mostra "pelo valor pago 270,30; pelo preço das peças 300,00" e a devolução sai 270,30. Quando zero o desconto · Então aparece "Motivo de devolver mais que o valor pago", "Concluir" fica desligado até preenchê-lo, o servidor recusa com 422 sem ele, e com ele a devolução sai 300,00 e o motivo fica gravado com quem registrou. Percentual gravado fora de 0–100% avisa "desconto errado" e não trava. Em %, compara o percentual (9,9 de 10 pede; 10 nunca pede, qualquer que seja o arredondamento); em valor, 1 centavo de folga. O abatimento fica fora da base do desconto. O rascunho reabre em % quando o desconto é o da venda (acompanha a quantidade), em valor quando foi mudado.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoDescontoDaVendaTest.php` — `UC-DVREG-29` (lane Domain · Pest MySQL) · tela: `tests/js/devolucao-desconto-da-venda.test.tsx` (Vitest).
- **Status: 🧪**

## UC-DVREG-30 · A desistência já diz a causa `[should]`
- **Fonte:** ensaio da demonstração da loja de roupa pelas telas, 24/12/2026, a pedido de [W] ("Pode fazer as demonstrações acima de 9.75").
- **Aceite:** Dado um item a devolver sem causa · Quando escolho o motivo "Desistência do cliente" · Então a causa fica "Cliente"; causa já escolhida não muda.
- **Teste:** `tests/js/devolucao-onda4-setores.test.tsx` — `UC-DVREG-30`.
- **Regressão que defende:** a loja ter de escolher um setor de produção para trocar uma camiseta.
- **Status: 🧪**

## UC-DVREG-31 · O aviso de causa aparece na causa `[should]`
- **Aceite:** Dado um item com a quantidade certa e sem causa · Quando abro a ocorrência · Então "Escolha a causa." fica embaixo da causa, e a quantidade não fica vermelha. "Não entra" cabe numa linha.
- **Teste:** `tests/js/devolucao-onda4-setores.test.tsx` — `UC-DVREG-31`.
- **Status: 🧪**

## UC-DVREG-32 · O Financeiro da devolução diz o que é de cada opção, e o que falta `[must]`
- **Persona:** quem registra a devolução e escolhe abater da parcela.
- **Aceite:** Dado "Abater" escolhido · Quando olho as opções · Então "Abater da parcela" está logo embaixo de Abater (antes vinha embaixo de "Parcela de devolução a pagar", que é outra opção). Vencimento, forma e código do estorno também ficam na opção deles.
- **E** com a resolução escolhida e a causa em branco, o aviso pede os pontos marcados nos itens, e não a resolução que já está escolhida.
- **Teste:** `tests/js/devolucao-abater-parcela-escolhida.test.tsx` e `tests/js/devolucao-onda4-setores.test.tsx` — `UC-DVREG-32`.
- **Status: 🧪**

## UC-DVREG-33 · No celular cada item da devolução é um quadro `[must]`
- **Aceite:** Dado uma tela de 390 · Quando registro a devolução · Então cada item mostra saldo, resolução, quantidade, motivo, causa, destino e valor um embaixo do outro, com o nome de cada campo, sem rolar para o lado. No computador segue a tabela.
- **Teste:** `tests/js/devolucao-onda4-setores.test.tsx` — `UC-DVREG-33`; a largura, na foto de 390.
- **Status: 🧪**
