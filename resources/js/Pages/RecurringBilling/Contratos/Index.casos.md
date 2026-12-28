---
id: resources-js-pages-recurring-billing-contratos-index-casos
casos: Contratos da mensalidade · /recurring-billing/contratos
irmaos: Index.charter.md (lei)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: contrato é dinheiro todo mês — um erro aqui se repete em toda fatura.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "2026-12-25 (PR #13440, contrato da mensalidade) — Pest EXECUTADO em MySQL 8 e vitest EXECUTADO, os dois fora da CI; o Status segue do manifesto G-7. ---- REGISTRO ANTERIOR: 2026-12-24 (PR do contrato da mensalidade) — Pest EXECUTADO em MySQL 8 e vitest EXECUTADO, os dois fora da CI; o Status segue 🧪 até o manifesto G-7."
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

## UC-RBCTR-52 · Plano a cada tantos dias: quem já era cliente não muda sozinho · `must` `[V0]`
- **Aceite:** Dado um plano de 15 dias, um contrato de antes e um novo, Então o de antes segue cobrado uma vez por mês até a empresa ligar a função, o novo cobra a cada 15 dias, e as duas conferências listam o de antes.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-52`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** cobrar quem já é cliente com outra frequência no dia da publicação.
- **Status: 🧪**

## UC-RBCTR-53 · Ligar o teste grátis não cobra o passado · `must` `[V0]`
- **Aceite:** Dado um teste que acabou há sete meses, Quando ligo a função, Então sai uma fatura, com a data do dia; teste que acaba hoje cobra hoje, e próxima cobrança no futuro fica como está.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-53`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** sete faturas atrasadas de uma vez.
- **Status: 🧪**

## UC-RBCTR-54 · Acordo com o banco fora do ar · `must` `[V0]`
- **Aceite:** Dado que o banco recusou cancelar a fatura antiga, Então ela não conta como dívida, não bloqueia quem está em dia com o acordo, aparece na conferência, não entra em outro acordo, e a rotina tenta cancelar todo dia.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-54`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** bloquear cliente que cumpre o acordo e cobrar a mesma dívida duas vezes.
- **Status: 🧪**

## UC-RBCTR-55 · O mesmo envio vale uma vez · `must` `[V0]`
- **Aceite:** Quando o mesmo pedido de lançamento chega repetido, Então entra um só, com ou sem a chave do formulário; a mesma oferta no mesmo dia dá um desconto só; outro formulário lança outro.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) e [`recurring-contratos.test.tsx`](../../../../../tests/js/recurring-contratos.test.tsx) — `UC-RBCTR-55`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** seis implantações cobradas por conexão lenta.
- **Status: 🧪**

## UC-RBCTR-57 · Pausar com data de volta · `must`
- **Aceite:** Quando pauso com data, Então a resposta diz se o contrato volta sozinho; ele só volta na empresa que ligou a função, sem cobrar os meses parados.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-57`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** contrato esquecido na pausa, ou cobrado sem aviso.
- **Status: 🧪**

## UC-RBCTR-58 · CNPJ do cadastro em página inteira · `must`
- **Aceite:** Dado um cliente com o CNPJ só em `cpf_cnpj`, Então bloqueio, licença a mais, protesto, planilha, nota, boleto, Pix Automático e as buscas acham esse cliente.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) · [`NfseDaFaturaRecorrenteContratoTest`](../../../../../Modules/NFSe/Tests/Feature/NfseDaFaturaRecorrenteContratoTest.php) — `UC-RBCTR-58`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** devedor de 100 dias sem bloqueio por falta de um número que estava no cadastro.
- **Status: 🧪**

## UC-RBCTR-59 · Abater aos poucos não escapa da aprovação · `must` `[V0]`
- **Aceite:** Dado o limite de 10%, Então descontos, créditos e baixas de valor somam no mesmo limite; o que passa espera outra pessoa ou é recusado com o caminho certo.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-59`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** cinco descontos de 10% dados por uma pessoa só.
- **Status: 🧪**

## UC-RBCTR-60 · Prazo apagado volta ao padrão · `must`
- **Aceite:** Quando apago um prazo na tela, Então vale o de fábrica; zero dia para bloquear é recusado, e texto não é enviado.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) e [`recurring-contratos.test.tsx`](../../../../../tests/js/recurring-contratos.test.tsx) — `UC-RBCTR-60`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** bloquear todo mundo com um dia de atraso.
- **Status: 🧪**

## UC-RBCTR-61 · Um reajuste por ano · `must` `[V0]`
- **Aceite:** Então antes da data o contrato não entra, e data atrasada há anos dá um reajuste só, com a próxima data no futuro.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-61`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** o mesmo percentual aplicado três vezes no dia.
- **Status: 🧪**

## UC-RBCTR-62 · Vencimento em 29, 30 e 31 · `must` `[V0]`
- **Aceite:** Dado quem vence no 31, Então a troca em fevereiro conta 28 dias, e pedir o dia 31 em fevereiro volta ao 31 em março.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-62`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** cobrar dias que o ciclo não tem e perder o dia do cliente.
- **Status: 🧪**

## UC-RBCTR-63 · Multa de fidelidade ao sair · `must` `[V0]`
- **Aceite:** Dado um contrato dentro da fidelidade, Então cancelar mostra a multa e exige cobrar ou dispensar; cobrada, vira uma fatura só, na hora ou no dia em que o contrato encerra; desistir apaga a decisão.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) e [`recurring-cancelar-assinatura.test.tsx`](../../../../../tests/js/recurring-cancelar-assinatura.test.tsx) — `UC-RBCTR-63`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** multa combinada que ninguém cobra nem dispensa.
- **Status: 🧪**

## UC-RBCTR-64 · Fatura única com alguém saindo, e comissão de cada contrato · `must` `[V0]`
- **Aceite:** Então filial que está saindo não entra na fatura da matriz, matriz que está saindo não leva a filial, e a comissão de cada contrato vai para o vendedor dele.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-64`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** cobrar filial encerrada e pagar comissão à pessoa errada.
- **Status: 🧪**

## UC-RBCTR-65 · Desconto e item na previsão e na receita mensal · `must` `[V0]`
- **Aceite:** Então o que se repete entra nas duas contas, e o que vale por algumas faturas entra só nelas.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-65`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** prever o dobro do que a fatura vai cobrar.
- **Status: 🧪**

## UC-RBCTR-66 · Valor por data em contrato por licença · `must` `[V0]`
- **Aceite:** Então o valor combinado é o preço de cada licença, e a tela diz isso.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-66`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** aceitar 300,00 e cobrar 100,00.
- **Status: 🧪**

## UC-RBCTR-67 · Saída marcada e função desligada · `must` `[V0]`
- **Aceite:** Dado um cancelamento marcado, Então trocar o dia ou o plano é recusado, e a função não desliga enquanto houver contrato que ficaria sem cobrança ou cliente que ficaria bloqueado.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-67`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** contrato ativo que nunca mais fatura.
- **Status: 🧪**

## UC-RBCTR-68 · Bloqueado por engano · `must`
- **Aceite:** Quando clico em Foi engano, Então o cliente volta na hora, o aviso fica pronto para copiar e ele não bloqueia de novo por 30 dias; pagamento estornado volta a contar como atraso.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) e [`recurring-contratos.test.tsx`](../../../../../tests/js/recurring-contratos.test.tsx) — `UC-RBCTR-68`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** bloquear de novo na mesma noite.
- **Status: 🧪**

## UC-RBCTR-69 · Mudar o valor na edição · `must` `[V0]`
- **Aceite:** Quando edito o valor ou o prazo, Então a resposta diz por quanto a próxima fatura sai; no contrato antigo, que segue o plano (UC-RBSUB-23), ela diz isso e qual função ligar.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-69`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** a tela dizer "atualizada" e a fatura sair pelo preço do plano.
- **Status: 🧪**

## UC-RBCTR-70 · Nota, Pix Automático e volta da pausa por empresa · `must` `[T0]`
- **Aceite:** Então cada uma liga na aba Funções, só para a empresa, sem variável do servidor.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-70`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** ligar em todas para atender uma.
- **Status: 🧪**

## UC-RBCTR-71 · Carteira da revenda, atendimento e próxima cobrança · `should`
- **Aceite:** Então a revenda aparece com a lista dos clientes dela, o atendimento combinado grava e apaga, e a lista filtra pelo intervalo da próxima cobrança.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-71`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** ver só um total, sem saber de quem.
- **Status: 🧪**

## UC-RBCTR-72 · Sem permissão e pedido torto · `must` `[T0]`
- **Aceite:** Então quem não pode recebe 403 antes da conferência dos campos, e filtro ou código em lista não derruba a tela.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-72`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** ensinar os campos a quem não pode, e erro 500.
- **Status: 🧪**

## UC-RBCTR-73 · Outro sistema lê contratos e faturas · `should` `[T0]`
- **Aceite:** Dado um token com a permissão, Então `/connector/api/mensalidade` devolve contratos e faturas só da empresa dele; de outra empresa, 404; sem permissão, 403.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-73`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** vazar a carteira da vizinha.
- **Status: 🧪**

## UC-RBCTR-74 · Índices do Banco Central sem comando à mão · `must`
- **Aceite:** Então o botão busca na hora, a rotina busca todo mês só se alguma empresa usa o reajuste, e o Banco Central fora do ar vira um recado.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-74`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** reajuste parado porque ninguém rodou o comando.
- **Status: 🧪**

## UC-RBCTR-75 · Foto do mês só na virada · `must`
- **Aceite:** Dado que liguei a função no dia 20, Então a primeira foto sai no começo do mês seguinte.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-75`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** guardar os valores de hoje como se fossem do mês fechado.
- **Status: 🧪**

## UC-RBCTR-76 · Adiar fatura em plano por dias · `must` `[V0]`
- **Aceite:** Dado um plano de 15 dias, Quando adio uma fatura para o dia da seguinte, Então saem as duas.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-76`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** perder uma cobrança.
- **Status: 🧪**

## UC-RBCTR-77 · Contrato parado só volta com alguém mandando · `must` `[T0]` `[V0]`
- **Aceite:** Dado um contrato de antes que parou porque a fatura do mês foi cancelada, apagada ou teve a data mudada, Quando a rotina roda, Então nada é cobrado e ele aparece em Conferência e em `rb:regras-novas` com os vencimentos parados. Quando confirmo Voltar a cobrar, Então a próxima fatura sai do próximo vencimento em diante, e o que venceu parado não é gerado.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-77`, e `tests/js/recurring-contratos.test.tsx`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** a publicação cobrar sozinha meses passados.
- **Status: 🧪**

## UC-RBCTR-78 · Troca no meio do mês com desconto · `must` `[V0]`
- **Aceite:** Dado um contrato com desconto em %, Quando troco de plano ou de dia, Então o acerto é a diferença do que o cliente paga, com o desconto da fatura do ciclo.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-78`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** crédito maior do que o cliente pagou.
- **Status: 🧪**

## UC-RBCTR-79 · Cancelar pelo aplicativo pergunta o mesmo que a tela · `must` `[V0]`
- **Aceite:** Dado um contrato com fidelidade, Quando interrompo pelo aplicativo, Então a multa precisa ser cobrada ou dispensada, a história registra quem cancelou, e o aviso diz o que acontece com a fatura a vencer.
- **Teste:** [`AppFinanceiroRecorrenciasApiContratoTest`](../../../../../tests/Feature/Sells/AppFinanceiroRecorrenciasApiContratoTest.php) — `UC-RBCTR-79`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** sair pelo aplicativo sem multa e sem registro.
- **Status: 🧪**

## UC-RBCTR-80 · Mudar o prazo também é mudar o preço · `must` `[V0]`
- **Aceite:** Dado o limite de desconto sem aprovação, Quando passo de mensal para anual pelo mesmo valor, Então a edição é recusada e aponta o lançamento de desconto; pelo valor proporcional, passa.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-80`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** doze meses pelo preço de um, sem ninguém aprovar.
- **Status: 🧪**

## UC-RBCTR-81 · Crédito, previsão e documento sem surpresa · `should`
- **Aceite:** Dado um contrato com saída marcada, Quando devolvo em crédito, Então recusa e aponta o dinheiro. A previsão conta o desconto a partir da data dele. "ISENTO" no campo do CPF não vale como documento.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-81`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** crédito que o cliente nunca usa, previsão a mais e protesto sem documento.
- **Status: 🧪**

## UC-RBCTR-82 · Reajuste do Financeiro e do contrato não se somam · `must` `[V0]`
- **Aceite:** Dado um contrato reajustado pela rotina do Financeiro perto da data combinada, Quando faço a prévia do reajuste, Então ele fica de fora, com o motivo. Dado um contrato de antes já reajustado, Quando desfaço um reajuste novo, Então a fatura segue pelo valor anterior do contrato, e não pelo preço do plano.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) — `UC-RBCTR-82`.
- **Contrato:** US-RB-079 · US-FIN-100.
- **Regressão que defende:** dois reajustes no mesmo ano.
- **Status: 🧪**

## UC-RBCTR-83 · Quem desiste no teste não vira cliente · `must` `[V0]`
- **Aceite:** Dado testes grátis que desistiram, Quando olho tempo médio, permanência, custo de trazer cliente e motivos, Então eles não contam como cliente nem somam valor perdido. Quem segue depois do teste entra no dia em que passa a pagar.
- **Teste:** [`CrescimentoDaCarteiraContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/CrescimentoDaCarteiraContratoTest.php) — `UC-RBCTR-83`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** custo por cliente dividido por quem nunca pagou.
- **Status: 🧪**

## UC-RBCTR-84 · Quem sai e volta · `must` `[V0]`
- **Aceite:** Dado um cliente que saiu e voltou meses depois, pelo mesmo contrato ou por outro, Quando olho a permanência, Então os meses em que esteve fora continuam sem ele, e o motivo da saída segue na conta.
- **Teste:** [`CrescimentoDaCarteiraContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/CrescimentoDaCarteiraContratoTest.php) — `UC-RBCTR-84`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** passado que muda quando o cliente volta.
- **Status: 🧪**

## UC-RBCTR-85 · Previsão com o valor já combinado · `must` `[V0]`
- **Aceite:** Dado um valor combinado para uma data, no contrato ou por licença, Quando olho a previsão, Então ele vale da fatura daquele dia em diante, igual ao que a rotina cobra.
- **Teste:** [`CrescimentoDaCarteiraContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/CrescimentoDaCarteiraContratoTest.php) — `UC-RBCTR-85`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** previsão menor que a fatura.
- **Status: 🧪**

## UC-RBCTR-86 · Voltar durante o teste grátis continua o teste · `must` `[V0]`
- **Aceite:** Dado quem desistiu no teste, Quando reabro antes do fim dele, Então o contrato segue em teste e a primeira cobrança não vem antes do fim. Depois do fim, ou sem a função, volta pagando.
- **Teste:** [`CrescimentoDaCarteiraContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/CrescimentoDaCarteiraContratoTest.php) — `UC-RBCTR-86`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** cliente cobrado durante o teste e receita que não existe.
- **Status: 🧪**

## UC-RBCTR-87 · Mudar o dia antes da primeira fatura · `must` `[V0]`
- **Aceite:** Dado um contrato novo sem fatura, Quando mudo o dia, Então só a data muda. Depois da primeira fatura, os dias a mais ou a menos são acertados. Vale até um mês depois da primeira data combinada; além disso, ou se o contrato já teve fatura, mesmo apagada, os dias entram na conta.
- **Teste:** [`CrescimentoDaCarteiraContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/CrescimentoDaCarteiraContratoTest.php) — `UC-RBCTR-87`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** cobrar dias extras de quem ainda não pagou nada.
- **Status: 🧪**

## UC-RBCTR-88 · Ver e encerrar cupom · `must` `[V0]`
- **Aceite:** Dado os cupons da empresa, Quando encerro um, Então ninguém mais aplica e quem já aplicou segue com o desconto. O aviso diz quando o desconto espera aprovação. Cupom de outra empresa não é achado.
- **Teste:** [`ContratosTelaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratosTelaContratoTest.php) e [`recurring-contratos.test.tsx`](../../../../../tests/js/recurring-contratos.test.tsx) — `UC-RBCTR-88`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** cupom criado que ninguém consegue ver nem parar.
- **Status: 🧪**

## UC-RBCTR-89 · Janela comprida e textos do contrato · `must`
- **Aceite:** Dado o formulário comprido numa tela baixa, Quando abro, Então a janela rola e Salvar fica ao alcance. Valor futuro diz "A partir de", a previsão mostra a soma e "Ligue" só aparece com a função desligada.
- **Teste:** [`recurring-contratos.test.tsx`](../../../../../tests/js/recurring-contratos.test.tsx) — `UC-RBCTR-89`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** botão Salvar fora da tela.
- **Status: 🧪**

## UC-RBCTR-90 · Trocar o dia durante o teste grátis · `must` `[V0]`
- **Aceite:** Dado um contrato em teste, Quando troco o dia, Então a tela promete uma data depois do fim do teste, e a fatura sai nela.
- **Teste:** [`CrescimentoDaCarteiraContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/CrescimentoDaCarteiraContratoTest.php) — `UC-RBCTR-90`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** prometer dia 15 e cobrar no dia 25.
- **Status: 🧪**

## UC-RBCTR-91 · Voltar atrás na troca do dia · `must` `[V0]`
- **Aceite:** Dado um contrato que nunca teve fatura e uma troca que lançou dias, Quando volto ao dia de antes, Então o acerto deixa de valer, a prévia diz isso e a fatura sai pela mensalidade.
- **Teste:** [`CrescimentoDaCarteiraContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/CrescimentoDaCarteiraContratoTest.php) — `UC-RBCTR-91`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** cobrar pelos dias de uma troca desfeita.
- **Status: 🧪**

## UC-RBCTR-92 · Trocar o dia depois de uma pausa · `must` `[V0]`
- **Aceite:** Dado um contrato pausado no teste grátis, ou parado antes da primeira fatura, Quando troco o dia, Então a data vale depois do fim do teste e a troca não custa nada.
- **Teste:** [`CrescimentoDaCarteiraContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/CrescimentoDaCarteiraContratoTest.php) — `UC-RBCTR-92`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** prometer dia 15 e cobrar no dia 25; cobrar dias de quem nunca foi faturado.
- **Status: 🧪**

## UC-RBCTR-93 · Planilha abaixo do preço do plano · `must` `[V0]`
- **Aceite:** Dada a segunda aprovação ligada, Quando a planilha traz um contrato abaixo do limite de desconto, Então a linha volta com o motivo e não é criada; as outras entram.
- **Teste:** [`CrescimentoDaCarteiraContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/CrescimentoDaCarteiraContratoTest.php) — `UC-RBCTR-93`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** desconto sem aprovação pela planilha.
- **Status: 🧪**

## UC-RBCTR-94 · Desfazer a troca do dia não dá um mês · `must` `[V0]`
- **Aceite:** Dado um contrato que nunca teve fatura, Quando vou a outro dia e volto, uma ou mais vezes e também na virada do ano, Então a primeira cobrança fica na data combinada no começo. Data que já passou não volta, e mês já acertado sem fatura própria (na da matriz, ou coberto por desconto) não é cobrado de novo. `rb:regras-novas` lista, só lendo, quem ganhou um mês assim.
- **Teste:** [`CrescimentoDaCarteiraContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/CrescimentoDaCarteiraContratoTest.php) — `UC-RBCTR-94`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** do dia 12 para o 5 e de volta ao 12, cobrar só no mês seguinte.
- **Status: 🧪**

---

## Refs

- Charter (lei): [`Index.charter.md`](Index.charter.md)
- Símbolos: `ContratosController` · `ContratoDaMensalidade` · `ValorDaFatura` · `AcordoDeDivida` · `BloqueioPorAtraso` · `NumerosDosContratos` · `ClientesDaCarteira` · `ReceitaMensal`
- Gate: `scripts/casos-coverage-guard.mjs` ([ADR 0264](../../../../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md))
