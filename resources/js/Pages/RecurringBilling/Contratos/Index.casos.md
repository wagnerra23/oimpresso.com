---
id: resources-js-pages-recurring-billing-contratos-index-casos
casos: Contratos da mensalidade · /recurring-billing/contratos
irmaos: Index.charter.md (lei)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: contrato é dinheiro todo mês — um erro aqui se repete em toda fatura.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "2026-12-24 (PR do contrato da mensalidade) — Pest EXECUTADO em MySQL 8 e vitest EXECUTADO, os dois fora da CI; o Status segue 🧪 até o manifesto G-7."
---

# Casos de Uso & Aceite — Contratos (`/recurring-billing/contratos`)

> **Âncora:** US-RB-072 e US-RB-073 do [SPEC](../../../../../memory/requisitos/RecurringBilling/SPEC.md). As regras valem para o
> bloco **Contrato** da assinatura e para esta tela. Toda função nasce desligada, por empresa.

## UC-RBCTR-01 · Tudo nasce desligado, por empresa · `must` `[T0]` `[V0]`
- **Aceite:** Dado uma empresa que não ligou nada, Quando a fatura do ciclo sai, Então o valor é o de sempre e a ação nova recusa. Ligar numa empresa não liga na vizinha nem apaga as outras configurações dela.
- **Teste:** [`ContratoDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratoDaMensalidadeContratoTest.php) — `UC-RBCTR-01`.
- **Regressão que defende:** publicar e mudar a fatura de quem não pediu.
- **Status: 🧪**

## UC-RBCTR-02 · Implantação, módulo extra, desconto e crédito entram na fatura · `must` `[V0]`
- **Aceite:** Dado lançamentos no contrato, Quando a fatura sai, Então a implantação entra uma vez, o módulo todo mês, o desconto pelo número de meses combinado e o crédito até acabar; a fatura nunca fica negativa.
- **Teste:** [`ContratoDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratoDaMensalidadeContratoTest.php) — `UC-RBCTR-02`.
- **Regressão que defende:** desconto que não acaba e crédito usado duas vezes.
- **Status: 🧪**

## UC-RBCTR-03 · Cancelar a fatura devolve o que ela usou · `must` `[V0]`
- **Aceite:** Dado uma fatura com desconto e crédito, Quando é cancelada, Então o mês do desconto e o crédito voltam ao contrato, uma vez só.
- **Teste:** [`ContratoDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratoDaMensalidadeContratoTest.php) — `UC-RBCTR-03`.
- **Regressão que defende:** cliente perder o crédito porque a fatura foi refeita.
- **Status: 🧪**

## UC-RBCTR-04 · Troca de plano no meio do mês com acerto pelos dias · `must` `[V0]` `[T0]`
- **Aceite:** Dado um contrato já faturado, Quando troco de plano, Então a prévia mostra o acerto pelos dias que faltam e o aplicado é igual à prévia; plano menor vira crédito; contrato ainda sem fatura não tem acerto; plano de outra empresa, desativado ou de outro prazo é recusado.
- **Teste:** [`ContratoDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratoDaMensalidadeContratoTest.php) — `UC-RBCTR-04`.
- **Regressão que defende:** cobrar o mês inteiro duas vezes na troca.
- **Status: 🧪**

## UC-RBCTR-05 · Mensalidade por licença, com faixa de preço · `must` `[V0]`
- **Aceite:** Dado um plano com faixas, Quando mudo o número de licenças, Então o valor muda pela faixa e os dias que faltam entram como acerto.
- **Teste:** [`ContratoDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratoDaMensalidadeContratoTest.php) — `UC-RBCTR-05`.
- **Regressão que defende:** licença nova usada sem cobrança.
- **Status: 🧪**

## UC-RBCTR-06 · Trocar o dia de vencimento · `must` `[V0]`
- **Aceite:** Quando troco o dia, Então nenhum mês é pulado, a diferença de dias é cobrada uma vez e o dia 31 volta a ser 31 depois de fevereiro.
- **Teste:** [`ContratoDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratoDaMensalidadeContratoTest.php) — `UC-RBCTR-06`.
- **Regressão que defende:** mês sem fatura depois da troca.
- **Status: 🧪**

## UC-RBCTR-07 · Adiar uma fatura muda só ela · `must` `[V0]` `[T0]`
- **Aceite:** Quando mudo o vencimento de uma fatura em aberto, Então só ela muda, a conta a receber acompanha e o mês seguinte sai normal. Fatura com cobrança já no banco é recusada, com o motivo.
- **Teste:** [`ContratoDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratoDaMensalidadeContratoTest.php) — `UC-RBCTR-07`.
- **Regressão que defende:** conta a receber com outra data e mês pulado.
- **Status: 🧪**

## UC-RBCTR-08 · O valor do contrato não segue o preço do plano · `must` `[V0]`
- **Aceite:** Dado a função ligada, Quando o preço do plano sobe, Então quem já é cliente segue no valor combinado; contrato novo pega o preço novo.
- **Teste:** [`ContratoDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratoDaMensalidadeContratoTest.php) — `UC-RBCTR-08`.
- **Regressão que defende:** aumento sem querer para a carteira toda.
- **Status: 🧪**

## UC-RBCTR-09 · Teste grátis vira cobrança sozinho · `must` `[V0]`
- **Aceite:** Dado um contrato em teste, Quando o prazo acaba, Então ele fica ativo e a primeira fatura sai; antes disso, nenhuma.
- **Teste:** [`ContratoDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratoDaMensalidadeContratoTest.php) — `UC-RBCTR-09`.
- **Regressão que defende:** teste que nunca vira receita.
- **Status: 🧪**

## UC-RBCTR-10 · Fim da vigência: renova ou para · `must` `[V0]`
- **Aceite:** Dado um contrato com data de fim, Quando ela chega, Então renova pelo mesmo prazo ou para de cobrar, conforme o combinado, também para a fatura gerada com antecedência.
- **Teste:** [`ContratoDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratoDaMensalidadeContratoTest.php) — `UC-RBCTR-10`.
- **Regressão que defende:** cobrar contrato vencido.
- **Status: 🧪**

## UC-RBCTR-11 · Cancelar no fim do período já pago · `must` `[V0]`
- **Aceite:** Quando marco o cancelamento, Então o cliente usa até a data, nenhuma fatura nova sai e dá para desistir antes.
- **Teste:** [`ContratoDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratoDaMensalidadeContratoTest.php) — `UC-RBCTR-11`.
- **Regressão que defende:** cobrar o mês seguinte de quem avisou que sai.
- **Status: 🧪**

## UC-RBCTR-12 · Cliente que voltou · `must` `[V0]`
- **Aceite:** Quando reabro um contrato cancelado, Então é o mesmo contrato, com a história dele, cobrando a partir da data dita e sem os meses de fora.
- **Teste:** [`ContratoDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratoDaMensalidadeContratoTest.php) — `UC-RBCTR-12`.
- **Regressão que defende:** cadastro repetido e cobrança retroativa.
- **Status: 🧪**

## UC-RBCTR-13 · Multa por sair antes da fidelidade · `must` `[V0]`
- **Aceite:** Então a multa é o percentual combinado das mensalidades que faltam, e aparece antes de cancelar.
- **Teste:** [`ContratoDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratoDaMensalidadeContratoTest.php) — `UC-RBCTR-13`.
- **Regressão que defende:** multa calculada à mão.
- **Status: 🧪**

## UC-RBCTR-14 · Valor que muda em datas combinadas · `must` `[V0]`
- **Aceite:** Dado valores com data, Quando a data chega, Então a fatura sai com o valor novo, sem ninguém mexer.
- **Teste:** [`ContratoDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratoDaMensalidadeContratoTest.php) — `UC-RBCTR-14`.
- **Regressão que defende:** desconto de entrada que fica para sempre.
- **Status: 🧪**

## UC-RBCTR-15 · Atraso bloqueia; pagamento libera · `must` `[V0]` `[T0]`
- **Aceite:** Dado a função ligada na empresa que cobra a mensalidade do sistema, Quando a fatura passa do prazo, Então as licenças do cliente são bloqueadas; Quando paga, liberam na hora. Dentro do prazo, sem CNPJ, de outra empresa ou bloqueada à mão, não mexe. A confiança libera por poucos dias, uma vez por atraso.
- **Teste:** [`AtrasoEAcordoContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/AtrasoEAcordoContratoTest.php) — `UC-RBCTR-15`.
- **Regressão que defende:** bloquear quem pagou ou liberar quem foi bloqueado por outro motivo.
- **Status: 🧪**

## UC-RBCTR-16 · Multa e juros do atraso na próxima fatura · `must` `[V0]`
- **Aceite:** Quando a fatura é paga com atraso, Então a multa e os juros entram na próxima, uma vez; paga em dia ou com a função desligada, nada entra.
- **Teste:** [`AtrasoEAcordoContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/AtrasoEAcordoContratoTest.php) — `UC-RBCTR-16`.
- **Regressão que defende:** juros em dobro.
- **Status: 🧪**

## UC-RBCTR-17 · Acordo de dívida · `must` `[V0]`
- **Aceite:** Dado faturas vencidas de um cliente, Quando fecho o acordo, Então as parcelas somam o total, as originais saem de cobrança e a licença volta; parcela vencida além do prazo quebra o acordo e o que falta volta como dívida antiga; pago até o fim, fica cumprido.
- **Teste:** [`AtrasoEAcordoContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/AtrasoEAcordoContratoTest.php) — `UC-RBCTR-17`.
- **Regressão que defende:** cobrar a fatura antiga e a parcela ao mesmo tempo.
- **Status: 🧪**

## UC-RBCTR-18 · Cupom e uso acima do incluído · `must` `[V0]`
- **Aceite:** Então o cupom respeita prazo, limite de contratos e número de meses; o uso acima do incluído é cobrado uma vez por mês.
- **Teste:** [`NumerosDosContratosContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/NumerosDosContratosContratoTest.php) — `UC-RBCTR-18`.
- **Regressão que defende:** cupom sem fim e excedente repetido.
- **Status: 🧪**

## UC-RBCTR-19 · Desconto grande espera outra pessoa · `must` `[V0]`
- **Aceite:** Dado um limite, Quando alguém lança desconto acima dele, Então só vale depois que outra pessoa aprova.
- **Teste:** [`NumerosDosContratosContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/NumerosDosContratosContratoTest.php) — `UC-RBCTR-19`.
- **Regressão que defende:** desconto grande sem ninguém ver.
- **Status: 🧪**

## UC-RBCTR-20 · Matriz e filiais numa fatura só · `must` `[V0]`
- **Aceite:** Então sai uma fatura na matriz com uma linha por contrato; sem a matriz, cada um tem a sua.
- **Teste:** [`NumerosDosContratosContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/NumerosDosContratosContratoTest.php) — `UC-RBCTR-20`.
- **Regressão que defende:** filial cobrada duas vezes.
- **Status: 🧪**

## UC-RBCTR-21 · Outro CNPJ paga; o pedido do cliente vai na fatura · `must` `[V0]`
- **Aceite:** Então a fatura sai para quem paga e leva o número do pedido.
- **Teste:** [`NumerosDosContratosContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/NumerosDosContratosContratoTest.php) — `UC-RBCTR-21`.
- **Regressão que defende:** fatura no CNPJ errado.
- **Status: 🧪**

## UC-RBCTR-22 · Agenda e índice de reajuste · `must` `[V0]`
- **Aceite:** Então a agenda mostra reajuste, fim de contrato, teste e cancelamento marcado; o índice vem do Banco Central, composto em 12 meses, e com mês faltando não há sugestão.
- **Teste:** [`NumerosDosContratosContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/NumerosDosContratosContratoTest.php) — `UC-RBCTR-22`.
- **Regressão que defende:** reajuste com índice incompleto.
- **Status: 🧪**

## UC-RBCTR-23 · Quem deve, quanto e desde quando · `must` `[V0]` `[T0]`
- **Aceite:** Então cada cliente em atraso aparece com valor, dias e faixa, só da própria empresa.
- **Teste:** [`AtrasoEAcordoContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/AtrasoEAcordoContratoTest.php) — `UC-RBCTR-23`.
- **Regressão que defende:** atraso que ninguém vê.
- **Status: 🧪**

## UC-RBCTR-24 · Foto do mês da carteira · `must` `[V0]`
- **Aceite:** Então o número do mês fechado não muda depois, e o movimento diz o que entrou, cresceu, caiu e saiu.
- **Teste:** [`NumerosDosContratosContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/NumerosDosContratosContratoTest.php) — `UC-RBCTR-24`.
- **Regressão que defende:** relatório do mês passado que muda sozinho.
- **Status: 🧪**

## UC-RBCTR-25 · Motivos de cancelamento e previsão · `must` `[V0]`
- **Aceite:** Então os motivos são contados e a previsão de 12 meses usa os contratos de hoje, com fim e valores combinados.
- **Teste:** [`NumerosDosContratosContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/NumerosDosContratosContratoTest.php) — `UC-RBCTR-25`.
- **Regressão que defende:** previsão que ignora quem já marcou a saída.
- **Status: 🧪**

## UC-RBCTR-26 · Receita por cliente, por mês de entrada e do plano anual · `must` `[V0]`
- **Aceite:** Então o plano anual é separado mês a mês.
- **Teste:** [`NumerosDosContratosContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/NumerosDosContratosContratoTest.php) — `UC-RBCTR-26`.
- **Regressão que defende:** ano inteiro lançado em um mês.
- **Status: 🧪**

## UC-RBCTR-27 · Conferência entre contrato, fatura, conta a receber e nota · `must` `[V0]` `[T0]`
- **Aceite:** Então aparecem o contrato que não faturou, a fatura sem conta a receber e a paga sem nota.
- **Teste:** [`NumerosDosContratosContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/NumerosDosContratosContratoTest.php) — `UC-RBCTR-27`.
- **Regressão que defende:** mês sem fatura que passa calado.
- **Status: 🧪**

## UC-RBCTR-28 · Usa mais licenças do que contratou · `must` `[T0]`
- **Aceite:** Então o cliente aparece na agenda com o que contratou e o que usa.
- **Teste:** [`NumerosDosContratosContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/NumerosDosContratosContratoTest.php) — `UC-RBCTR-28`.
- **Regressão que defende:** licença usada sem cobrança.
- **Status: 🧪**

## UC-RBCTR-29 · Comissão e repasse sobre o que entrou · `must` `[V0]`
- **Aceite:** Então a base é a fatura paga no mês, não a emitida.
- **Teste:** [`NumerosDosContratosContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/NumerosDosContratosContratoTest.php) — `UC-RBCTR-29`.
- **Regressão que defende:** comissão sobre fatura que não foi paga.
- **Status: 🧪**

## UC-RBCTR-30 · Lista para protesto, risco de sair e oferta · `must` `[T0]`
- **Aceite:** Então a lista diz o que falta no cadastro, o risco diz o motivo e a oferta para ficar é registrada. Nada é enviado ao cartório nem ao cliente.
- **Teste:** [`NumerosDosContratosContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/NumerosDosContratosContratoTest.php) — `UC-RBCTR-30`.
- **Regressão que defende:** protesto recusado por falta de dado.
- **Status: 🧪**

## UC-RBCTR-31 · Consultar não é mexer · `must` `[T0]`
- **Aceite:** Dado quem só consulta, Então vê e não altera (403); contrato, fatura e lançamento de outra empresa não existem (404); a prévia vem antes de aplicar e mudar um campo pede outra prévia; sem função ligada, o bloco não aparece.
- **Teste:** [`ContratosTelaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratosTelaContratoTest.php) e [`recurring-contratos.test.tsx`](../../../../../tests/js/recurring-contratos.test.tsx) — `UC-RBCTR-31`.
- **Regressão que defende:** alteração por quem não podia e prévia de outro número.
- **Status: 🧪**

## UC-RBCTR-32 · Mensagem pronta, nunca enviada · `must`
- **Aceite:** Então o texto sai com os números certos para copiar; nenhum envio acontece.
- **Teste:** [`ContratosTelaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratosTelaContratoTest.php) — `UC-RBCTR-32`.
- **Regressão que defende:** mensagem a cliente sem a pessoa ver.
- **Status: 🧪**

## UC-RBCTR-33 · Planilha de contratos · `must` `[T0]` `[V0]`
- **Aceite:** Então a importação confere linha a linha, só grava no aceite e não repete; a exportação traz só a própria empresa e não deixa célula virar fórmula.
- **Teste:** [`ContratosTelaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratosTelaContratoTest.php) — `UC-RBCTR-33`.
- **Regressão que defende:** carteira duplicada na segunda importação.
- **Status: 🧪**

## UC-RBCTR-34 · Contrato assinado guardado · `must` `[T0]`
- **Aceite:** Então o arquivo fica em disco privado e só baixa quem é da empresa.
- **Teste:** [`ContratosTelaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratosTelaContratoTest.php) — `UC-RBCTR-34`.
- **Regressão que defende:** contrato aberto por endereço adivinhado.
- **Status: 🧪**

## UC-RBCTR-35 · A tela Contratos em uso · `must` `[V0]`
- **Aceite:** Então o acordo mostra as parcelas antes e só recarrega a lista depois de fechado; quem só consulta não vê o acordo nem liga função; lista vazia diz que está vazia.
- **Teste:** [`recurring-contratos.test.tsx`](../../../../../tests/js/recurring-contratos.test.tsx) — `UC-RBCTR-35`.
- **Regressão que defende:** fechar acordo sem ver as parcelas.
- **Status: 🧪**

## UC-RBCTR-36 · Reajuste pelo índice de cada contrato · `must` `[V0]`
- **Aceite:** Dado contratos com IPCA, IGP-M ou percentual combinado, Quando escolho e confirmo, Então o gravado é igual à prévia, vale da próxima fatura, a que já saiu não muda, o próximo reajuste vai para o ano seguinte e o histórico diz índice, período, quem, antes e depois. Se um valor mudou depois da prévia, nada é gravado. O reajuste atrasado também aparece na agenda.
- **Teste:** [`ReajusteDosContratosContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ReajusteDosContratosContratoTest.php) e [`ContratosTelaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratosTelaContratoTest.php) e [`recurring-contratos.test.tsx`](../../../../../tests/js/recurring-contratos.test.tsx) — `UC-RBCTR-36`.
- **Regressão que defende:** reajuste de um número que ninguém viu.
- **Status: 🧪**

## UC-RBCTR-37 · Teto, percentual próprio e índice negativo · `must` `[V0]`
- **Aceite:** Então vale o teto combinado quando o índice passa dele, o percentual próprio substitui o índice, índice negativo só baixa o valor se a pessoa pedir, contrato por licença reajusta o preço da licença, e quem não dá para reajustar aparece com o motivo.
- **Teste:** [`ReajusteDosContratosContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ReajusteDosContratosContratoTest.php) — `UC-RBCTR-37`.
- **Regressão que defende:** mensalidade que cai sozinha.
- **Status: 🧪**

## UC-RBCTR-38 · Desfazer o reajuste · `must` `[V0]`
- **Aceite:** Quando desfaço antes da próxima fatura, Então valor e data voltam; o contrato que já faturou pelo valor novo fica como está, e a tela diz quantos.
- **Teste:** [`ReajusteDosContratosContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ReajusteDosContratosContratoTest.php) — `UC-RBCTR-38`.
- **Regressão que defende:** reajuste errado corrigido à mão, contrato por contrato.
- **Status: 🧪**

## UC-RBCTR-39 · Reajuste com segunda aprovação · `must` `[V0]` `[T0]`
- **Aceite:** Dado a segunda aprovação ligada, Então o reajuste só vale depois que outra pessoa aprova; quem pediu não aprova; empresa nenhuma vê ou aprova o de outra.
- **Teste:** [`ReajusteDosContratosContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ReajusteDosContratosContratoTest.php) e [`recurring-contratos.test.tsx`](../../../../../tests/js/recurring-contratos.test.tsx) — `UC-RBCTR-39`.
- **Regressão que defende:** reajuste da carteira toda por uma pessoa só.
- **Status: 🧪**

## UC-RBCTR-40 · Pedido do cliente na nota · `must` `[V0]`
- **Aceite:** Dado um contrato com número de pedido, Então a NFS-e da fatura leva o pedido na descrição; sem pedido, a descrição é a de sempre.
- **Teste:** [`NfseDaFaturaRecorrenteContratoTest`](../../../../../Modules/NFSe/Tests/Feature/NfseDaFaturaRecorrenteContratoTest.php) — `UC-RBCTR-40`.
- **Regressão que defende:** nota recusada pelo cliente por falta do pedido.
- **Status: 🧪**

## UC-RBCTR-41 · Quem fez, com o antes e o depois · `must` `[T0]`
- **Aceite:** Então a anotação guarda o autor, a troca de valor fica no histórico com o valor antigo e o novo, e anotação em contrato de outra empresa não existe (404).
- **Teste:** [`ContratosTelaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratosTelaContratoTest.php) — `UC-RBCTR-41`.
- **Regressão que defende:** mudança de valor sem dono.
- **Status: 🧪**

## UC-RBCTR-42 · Mensalidade total sem teste, cortesia nem pausado · `must` `[V0]`
- **Aceite:** Então o painel da plataforma e a tela dão o mesmo número, com o anual e o semestral divididos por mês.
- **Teste:** [`CrescimentoDaCarteiraContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/CrescimentoDaCarteiraContratoTest.php) — `UC-RBCTR-42`.
- **Regressão que defende:** plano anual somado inteiro em um mês.
- **Status: 🧪**

## UC-RBCTR-43 · O movimento do mês fecha a conta · `must` `[V0]`
- **Aceite:** Então começo mais entrada, volta e aumento, menos redução e saída, dá o fim; e a perda sai em clientes e em receita, sobre quem pagava no começo.
- **Teste:** [`CrescimentoDaCarteiraContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/CrescimentoDaCarteiraContratoTest.php) — `UC-RBCTR-43`.
- **Regressão que defende:** cliente que voltou contado como novo.
- **Status: 🧪**

## UC-RBCTR-44 · Valor médio, tempo médio e quem ficou · `must` `[T0]`
- **Aceite:** Então a conta é por cliente, não por contrato; quem entrou em cada mês mostra quantos estavam no fim de cada mês seguinte, só meses fechados; outra empresa não entra.
- **Teste:** [`CrescimentoDaCarteiraContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/CrescimentoDaCarteiraContratoTest.php) — `UC-RBCTR-44`.
- **Regressão que defende:** média inflada por cliente com dois contratos.
- **Status: 🧪**

## UC-RBCTR-45 · Quanto custa trazer um cliente · `must` `[V0]` `[T0]`
- **Aceite:** Dado o gasto digitado ou uma conta de despesa da empresa, Então sai o custo por cliente novo e em quantos meses ele se paga; sem gasto ou sem cliente novo, não há número; quem está em teste não conta.
- **Teste:** [`CrescimentoDaCarteiraContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/CrescimentoDaCarteiraContratoTest.php) e [`recurring-contratos.test.tsx`](../../../../../tests/js/recurring-contratos.test.tsx) — `UC-RBCTR-45`.
- **Regressão que defende:** número inventado sem gasto lançado.
- **Status: 🧪**

## UC-RBCTR-46 · Previsão: assinado e suposto · `must` `[V0]`
- **Aceite:** Então contrato com prazo entra como assinado até o fim dele; contrato sem prazo, renovação e teste entram como suposto; a soma é a da previsão.
- **Teste:** [`CrescimentoDaCarteiraContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/CrescimentoDaCarteiraContratoTest.php) — `UC-RBCTR-46`.
- **Regressão que defende:** contar como certo o que depende de renovação.
- **Status: 🧪**

## UC-RBCTR-47 · Sinais de quem pode sair · `must` `[T0]`
- **Aceite:** Então atraso, licença sem abrir há 15 dias ou mais e atendimento sem resposta aparecem com os dias; respondido, o sinal some.
- **Teste:** [`CrescimentoDaCarteiraContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/CrescimentoDaCarteiraContratoTest.php) — `UC-RBCTR-47`.
- **Regressão que defende:** cliente que some sem ninguém notar.
- **Status: 🧪**

## UC-RBCTR-48 · A IA explica e reescreve, sem enviar · `must` `[T0]`
- **Aceite:** Dado a função Ajuda da IA ligada, Então ela fala só de quem os sinais apontam, nome não sai do sistema, número que não estava nos dados é descartado, a chamada conta no limite da empresa e, no limite, não roda. Nada é enviado ao cliente.
- **Teste:** [`CrescimentoDaCarteiraContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/CrescimentoDaCarteiraContratoTest.php) e [`recurring-contratos.test.tsx`](../../../../../tests/js/recurring-contratos.test.tsx) — `UC-RBCTR-48`.
- **Regressão que defende:** mensagem com valor errado e IA sem teto de gasto.
- **Status: 🧪**

## UC-RBCTR-49 · Contrato novo guarda o próprio preço · `must` `[V0]`
- **Aceite:** Dado um plano com um contrato novo e um de antes, Quando o preço do plano muda, Então a fatura do novo sai pelo preço dele, a do antigo pelo do plano, e o aviso da tela do plano conta só o antigo.
- **Teste:** [`RegrasNovasDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/RegrasNovasDaMensalidadeContratoTest.php) — `UC-RBCTR-49`.
- **Contrato:** US-RB-078.
- **Regressão que defende:** cliente novo pagar outro valor porque alguém editou o plano.
- **Status: 🧪**

## UC-RBCTR-50 · Contrato novo nasce com IPCA; reajuste e bloqueio seguem desligados · `must`
- **Aceite:** Então o índice é o IPCA, o aniversário é em um ano, e nada reajusta nem bloqueia até a empresa ligar, com 15 dias de prazo e 3 de confiança.
- **Teste:** [`RegrasNovasDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/RegrasNovasDaMensalidadeContratoTest.php) — `UC-RBCTR-50`.
- **Contrato:** US-RB-078.
- **Regressão que defende:** contrato novo sem índice, ou função ligada sem o sim do dono.
- **Status: 🧪**

## UC-RBCTR-51 · Contar quem mudaria, sem mudar ninguém · `must` `[T0]`
- **Aceite:** Quando rodo `rb:regras-novas`, Então vejo por empresa quantos e quais contratos e licenças de antes mudariam; nada é gravado, nenhum nome aparece e a empresa vizinha não entra.
- **Teste:** [`RegrasNovasDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/RegrasNovasDaMensalidadeContratoTest.php) — `UC-RBCTR-51`.
- **Contrato:** US-RB-078.
- **Regressão que defende:** levar a regra a contrato gravado sem o dono ver antes.
- **Status: 🧪**

---

## Refs

- Charter (lei): [`Index.charter.md`](Index.charter.md)
- Símbolos: `ContratosController` · `ContratoDaMensalidade` · `ValorDaFatura` · `AcordoDeDivida` · `BloqueioPorAtraso` · `NumerosDosContratos`
- Gate: `scripts/casos-coverage-guard.mjs` ([ADR 0264](../../../../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md))
