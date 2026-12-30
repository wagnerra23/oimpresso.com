---
id: resources-js-pages-financeiro-rotinas-index-casos
casos: Rotinas · /financeiro/rotinas
irmaos: Index.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2026-12-30"
---

# Casos de Uso & Aceite — Rotinas do Financeiro

> **Âncora:** US-FIN-100, US-FIN-101, US-FIN-112, US-FIN-113, US-FIN-114, US-FIN-115 e US-FIN-118 do [SPEC do Financeiro](../../../../../memory/requisitos/Financeiro/SPEC.md).
>
> **Status:** ✅ passa (prova no manifesto) · 🧪 em teste/prova parcial · ⬜ não verificado · ❌ quebrou.

## UC-FROT-01 · Desligada não existe `[must]`
- **Persona:** Eliana [E].
- **Aceite:** Dado nenhuma função ligada · Quando abre a tela ou chama uma rotina · Então responde 404; ligada uma, só ela aparece.
- **Teste:** RotinasDoFinanceiroContratoTest ("nasce desligada").
- **Status: 🧪**

## UC-FROT-02 · A prévia não grava, e o envio repetido grava uma vez `[must]`
- **Persona:** Eliana [E].
- **Aceite:** Dado uma rotina preenchida · Quando vê a prévia, confirma e o envio chega duas vezes · Então nada é gravado na prévia e só uma vez na confirmação; se os números mudaram, para.
- **Teste:** RotinasDoFinanceiroContratoTest ("a prévia não grava").
- **Status: 🧪**

## UC-FROT-03 · Só se confirma o que se viu `[must]`
- **Persona:** Eliana [E].
- **Aceite:** Dado a prévia na tela · Quando muda um campo · Então a prévia some e o botão de confirmar também.
- **Teste:** tests/js/financeiro-rotinas.test.tsx.
- **Status: 🧪**

## UC-FROT-04 · A consulta só mostra `[must]`
- **Persona:** Wagner [W].
- **Aceite:** Dado uma consulta ligada · Quando pede o resultado · Então vê o quadro e baixa a planilha; confirmar não existe e responde 404.
- **Teste:** RotinasDaEmpresaGrandeContratoTest ("a consulta mostra e não confirma").
- **Status: 🧪**

## UC-FROT-05 · Conta de outra empresa não entra `[must]`
- **Persona:** invariante de plataforma (ADR 0093).
- **Aceite:** Dado conta, pessoa ou plano da empresa vizinha · Quando tenta usar o id · Então a rotina recusa e nada é gravado.
- **Teste:** RotinasDoFinanceiroContratoTest e RotinasDaEmpresaGrandeContratoTest.
- **Status: 🧪**

## UC-FROT-06 · Quem pede não aprova `[must]`
- **Persona:** Wagner [W].
- **Aceite:** Dado alçada, troca de dados bancários ou protesto · Quando a mesma pessoa tenta aprovar · Então é recusada; outra pessoa consegue.
- **Teste:** RotinasDaEmpresaGrandeContratoTest ("alçada", "lote de pagamentos", "protesto").
- **Status: 🧪**

## UC-FROT-07 · Cobrar no cartão em até 12 vezes `[must]`
- **Persona:** quem cobra na empresa.
- **Aceite:** Dado uma conta de 100,00 sem cobrança · Quando pede em 3 vezes e confirma · Então a página do Asaas aparece para abrir, nada vai ao cliente, e a compra aprovada recebe a conta inteira uma vez só.
- **Teste:** ReprovadosDaQuintaAvaliacaoContratoTest ("M26") e tests/js/financeiro-rotinas.test.tsx.
- **Status: 🧪**

## UC-FROT-08 · Negativar só depois da aprovação e do prazo `[must]`
- **Persona:** Wagner [W].
- **Aceite:** Dado uma conta vencida separada por uma pessoa e aprovada por outra · Quando o prazo dado ao cliente passa · Então dá para pedir a negativação; antes, ou já paga, é recusado, e o pagamento pede a retirada sozinho.
- **Teste:** ReprovadosDaQuintaAvaliacaoContratoTest ("M28").
- **Status: 🧪**

## UC-FROT-09 · Vendido contra recebido `[must]`
- **Persona:** Dono da empresa micro.
- **Aceite:** Dado 5.000,00 de lucro pelo vendido, com parte ainda sem receber · Quando abre a rotina no mês · Então vê, conta por conta, as duas colunas e −1.000,00 pelo recebido; empréstimo e aplicação não entram.
- **Teste:** DreMicroPequenaContratoTest (caso 3 do documento "DRE por porte").
- **Status: 🧪**

## UC-FROT-10 · Abrir uma linha do resultado `[must]`
- **Persona:** Gerente da empresa pequena.
- **Aceite:** Dado a receita bruta de 1.250,00 · Quando abre a linha · Então vê data, número, pessoa, conta e valor de 1.000,00 e 250,00; se a soma não fecha com a tela, o aviso diz a diferença.
- **Teste:** DreMicroPequenaContratoTest (caso 6 do documento "DRE por porte").
- **Status: 🧪**

## UC-FROT-11 · Previsto contra realizado `[must]`
- **Persona:** Gestora da empresa média.
- **Aceite:** Dado Frete previsto em 3.000,00 e gasto de 3.800,00 · Quando compara · Então vê 800,00 (passou), e a conta sem previsto aparece como "Sem previsão"; repete de 1 a 24 meses e não impede o gasto.
- **Teste:** DreMediaContratoTest (caso 7 do documento "DRE por porte").
- **Status: 🧪**

## UC-FROT-12 · Dividir uma conta entre setores `[must]`
- **Persona:** Financeiro da empresa média.
- **Aceite:** Dado uma conta de 1.000,00 · Quando divide em 60% e 40% · Então o resultado por centro mostra 600,00 e 400,00, e a conta sem divisão em "Sem centro"; soma diferente de 100% e conta já paga são recusadas.
- **Teste:** DreMediaContratoTest (caso 8 do documento "DRE por porte").
- **Status: 🧪**

## UC-FROT-13 · Fechar o mês `[must]`
- **Persona:** Responsável pelo fechamento.
- **Aceite:** Dado contas vencidas e linhas do extrato sem conferir · Quando fecha · Então vê antes o que está pendente; depois, a pessoa é recusada com o motivo, o aviso do banco entra, e reabrir guarda quem, quando e por quê.
- **Teste:** DreMediaContratoTest (caso 9 do documento "DRE por porte").
- **Status: 🧪**

## UC-FROT-14 · Doze meses lado a lado `[must]`
- **Persona:** Gestora da empresa média.
- **Aceite:** Dado uma despesa que cresce 100,00 por mês · Quando escolhe o último mês · Então vê ele e os onze anteriores, com o total no fim; o décimo terceiro mês para trás fica fora.
- **Teste:** DreMediaContratoTest (caso 10 do documento "DRE por porte").
- **Status: 🧪**

## UC-FROT-15 · Resultado por loja `[must]`
- **Persona:** Controladora.
- **Aceite:** Dado duas lojas e uma conta digitada no Financeiro · Quando separa por loja · Então vê receitas, gastos e resultado de cada uma, e a digitada em "Sem loja"; custo e despesa ficam juntos em Gastos.
- **Teste:** DreGrandeContratoTest (caso 11 do documento "DRE por porte").
- **Status: 🧪**

## UC-FROT-16 · Resultado do grupo `[must]`
- **Persona:** Dono de duas empresas.
- **Aceite:** Dado 5.000,00 que uma cobra da outra · Quando abre o resultado do grupo · Então o valor sai dos dois lados; se uma lançou 4.000,00, o aviso aparece. O código vale 7 dias, e cada uma vê só o total da outra.
- **Teste:** DreGrandeContratoTest (caso 12 do documento "DRE por porte").
- **Status: 🧪**

## UC-FROT-17 · Conferir com o contador `[must]`
- **Persona:** Controladora.
- **Aceite:** Dado os números que o contador mandou · Quando digita por linha ou por conta · Então vê o daqui, o dele e a diferença, ou "Igual"; nada é gravado.
- **Teste:** DreGrandeContratoTest (caso 13 do documento "DRE por porte").
- **Status: 🧪**

## UC-FROT-18 · Mês fechado: guardado e agora `[must]`
- **Persona:** Controladora.
- **Aceite:** Dado o mês guardado em 5.000,00 · Quando entra um lançamento de 300,00 depois do fechamento · Então vê 5.000,00, 5.300,00, a diferença e o lançamento com a data; mês sem números guardados é recusado.
- **Teste:** DreGrandeContratoTest (caso 14 do documento "DRE por porte").
- **Status: 🧪**

## UC-FROT-19 · Só faz quem pode fazer `[must]`
- **Persona:** Wagner [W].
- **Aceite:** Dado uma pessoa que só vê o painel · Quando abre as Rotinas ou chama uma pelo endereço · Então as que gravam não aparecem e respondem 404; com a permissão da ação, aparecem.
- **Teste:** RotinasPedemPermissaoContratoTest.
- **Status: 🧪**

## UC-FROT-20 · A despesa que já está lançada não entra de novo `[must]`
- **Persona:** Eliana [E].
- **Aceite:** Dado uma conta de 1.500,00 lançada ou paga à mão e uma regra do extrato · Quando a linha de 1.500,00 chega do banco · Então ela espera na Conciliação e a prévia diz isso; a que ninguém lançou entra sozinha, uma vez.
- **Teste:** DinheiroLancadoUmaVezContratoTest ("a linha que é de uma conta já lançada").
- **Status: 🧪**

## UC-FROT-21 · A venda paga conta no vendido e no recebido `[must]`
- **Persona:** Dono da empresa.
- **Aceite:** Dado uma venda a prazo de 100,00 · Quando é paga em Vendas, pela ficha, na hora ou no Financeiro · Então as duas colunas mostram 100,00, cada uma no seu mês, e o fechamento do caixa não conta a mesma venda de novo; o aviso diz quanto a DRE do mês não mostra.
- **Teste:** VendaPagaNoResultadoContratoTest.
- **Status: 🧪**

## UC-FROT-22 · Tirar o limite da alçada `[must]`
- **Persona:** Quem cuida das regras da empresa.
- **Aceite:** Dado um limite de aprovação gravado · Quando escolho "Tirar o limite", vejo a prévia e confirmo · Então a conta nova não pede aprovação, a que já esperava continua esperando, e a tela mostra o que ficou gravado; sem limite para tirar, ela diz. Só quem mexe nas regras da empresa faz.
- **Teste:** HistoricoEAlcadaContratoTest; tela: `tests/js/financeiro-rotinas.test.tsx`.
- **Status: 🧪**

## UC-FROT-23 · A trilha e os avisos em palavras
- **Persona:** Dono da empresa.
- **Aceite:** Dado a trilha ligada · Quando desfaço um recebimento ou faço uma rotina · Então a trilha guarda o motivo e a rotina feita, e mostra conta, situação e valor em palavras, sem código; o aviso diz o que foi feito; a lista de vencidas marca a que já está separada para protesto; dividir entre centros soma os percentuais na tela.
- **Teste:** HistoricoEAlcadaContratoTest; tela: `tests/js/financeiro-rotinas.test.tsx`.
- **Status: 🧪**

## UC-FROT-24 · Uma dívida, uma cobrança `[must]`
- **Persona:** Eliana [E].
- **Aceite:** Dado um cartão ainda vivo, ou sem resposta, de uma conta · Quando pede boleto dela em outro banco, do que falta dela ou do grupo que a juntou · Então não sai antes de cancelar o cartão; sem cartão, sai como sempre.
- **Teste:** UmaDividaUmaCobrancaContratoTest.
- **Status: 🧪**
