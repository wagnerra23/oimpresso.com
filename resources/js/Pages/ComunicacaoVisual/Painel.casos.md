---
id: resources-js-pages-comunicacao-visual-painel-casos
casos: Painel da gráfica · /comunicacao-visual/painel
irmaos: Painel.charter.md (lei) · Painel.tsx (código)
tecnica: Caso de uso = narrativa + critério de aceite verificável (Dado/Quando/Então)
por_que: com muitas OS abertas, quem coordena precisa saber o que imprimir primeiro, o que comprar e aonde ir sem abrir uma por uma.
owner: wagner
last_run: "2026-12-30"
last_run_ci: "2026-12-24 — nasce com a tela; Pest (MySQL) e vitest passaram na máquina de desenvolvimento, o veredito vem do CI do PR."
---

# Casos de Uso & Aceite — Painel da gráfica (`/comunicacao-visual/painel`)

> **Âncora:** SPEC [US-COMVIS-039 a 061](../../../../memory/requisitos/ComunicacaoVisual/SPEC.md). A compra só lê o estoque.

| UC | Caso | Prioridade | Teste | Status |
|---|---|---|---|---|
| UC-CVPNL-01 | Só o que está ligado, só para quem pode | must | `PainelDaGraficaContratoTest` | 🧪 |
| UC-CVPNL-02 | A fila pelo prazo, com previsão | must | `PainelDaGraficaContratoTest` | 🧪 |
| UC-CVPNL-03 | Urgente mostra quem atrasa | must | `PainelDaGraficaContratoTest` | 🧪 |
| UC-CVPNL-04 | Prazo só de uma peça | should | `PainelDaGraficaContratoTest` | 🧪 |
| UC-CVPNL-05 | Refugo, produtividade e lote | must | `PainelDaGraficaContratoTest` | 🧪 |
| UC-CVPNL-06 | Desligada, o apontamento é o de sempre | must | `PainelDaGraficaContratoTest` | 🧪 |
| UC-CVPNL-07 | Pontualidade justa | should | `PainelDaGraficaContratoTest` | 🧪 |
| UC-CVPNL-08 | Compra somando as OS | must `[V0]` | `PainelDaGraficaContratoTest` · `OsDaCalculadoraContratoTest` | 🧪 |
| UC-CVPNL-09 | Rota do dia | should | `PainelDaGraficaContratoTest` | 🧪 |
| UC-CVPNL-10 | Manutenção segura a máquina | must | `PainelDaGraficaContratoTest` | 🧪 |
| UC-CVPNL-11 | Lucro de verdade | must `[V0]` | `GraficaGrandeContratoTest` | 🧪 |
| UC-CVPNL-12 | Meta da equipe | should `[V0]` | `GraficaGrandeContratoTest` | 🧪 |
| UC-CVPNL-13 | Empenho com saldo | must `[V0]` | `GraficaGrandeContratoTest` | 🧪 |
| UC-CVPNL-14 | Vender aqui, produzir lá | should `[T0]` | `GraficaGrandeContratoTest` | 🧪 |
| UC-CVPNL-15 | Mesmos preços em todas as unidades | must | `GraficaGrandeContratoTest` | 🧪 |
| UC-CVPNL-16 | Cliente sem limite | must `[V0]` | `GraficaGrandeContratoTest` | 🧪 |
| UC-CVPNL-17 | Lucro com o que foi gasto | must `[V0]` | `OsDaCalculadoraContratoTest` | 🧪 |
| UC-CVPNL-18 | Previsão pula o feriado | should | `OsDaCalculadoraContratoTest` | 🧪 |
| UC-CVPNL-19 | A previsão não conta o resto de um dia que já acabou, e avisa se falta feriado | should | `PainelDaGraficaContratoTest` · `tests/js/cv-grafica-grande.test.tsx` | 🧪 |
| UC-CVPNL-20 | Apontamento de segundos não vira m² por hora | must `[V0]` | `PainelDaGraficaContratoTest` · `tests/js/cv-grafica-grande.test.tsx` | 🧪 |
| UC-CVPNL-21 | Empenho se corrige, reforça e anula, com histórico | must `[V0]` `[T0]` | `GraficaGrandeContratoTest` · `tests/js/cv-grafica-grande.test.tsx` | 🧪 |
| UC-CVPNL-22 | O lucro do mês se lê sem confusão | should | `tests/js/cv-grafica-grande.test.tsx` | 🧪 |
| UC-CVPNL-23 | Quem espera o cliente não tem data na fila | must | `PainelDaGraficaContratoTest` | 🧪 |
| UC-CVPNL-24 | O empenho se escolhe onde se aprova, e a correção abre no lugar | should | `tests/js/cv-aprovar-e-lista.test.tsx` · `tests/js/cv-grafica-grande.test.tsx` | 🧪 |
| UC-CVPNL-25 | Parcela em dia não é conta vencida | must `[V0]` | `GraficaGrandeContratoTest` | 🧪 |
| UC-CVAUT-01 | Ritmo que a máquina mostra | must `[V0]` | `AutomacaoDaGraficaContratoTest` | 🧪 |
| UC-CVAUT-02 | O que pede atenção | must | `AutomacaoDaGraficaContratoTest` | 🧪 |
| UC-CVAUT-03 | Aviso no sino | should `[T0]` | `AutomacaoDaGraficaContratoTest` | 🧪 |
| UC-CVAUT-04 | Menos troca de bobina | should | `AutomacaoDaGraficaContratoTest` | 🧪 |
| UC-CVAUT-05 | Preço de trabalho parecido | should `[T0]` | `AutomacaoDaGraficaContratoTest` | 🧪 |
| UC-CVAUT-06 | Texto de retorno pronto | should `[LGPD]` | `AutomacaoDaGraficaContratoTest` | 🧪 |

## UC-CVPNL-01 · Só o que está ligado, só para quem pode · `must`

**Dado** uma empresa sem nenhum bloco ligado **Quando** quem produz abre o painel **Então** recebe 404; com a fila ligada abre só ela e os números, e quem não vê OS recebe 403.
Teste: `PainelDaGraficaContratoTest` · `tests/js/cv-media-e-grande.test.tsx`.

Status: 🧪

## UC-CVPNL-02 · A fila pelo prazo, com previsão · `must`

**Dado** 10, 15 e 40 m² por imprimir e um ritmo de 20 m² por dia **Quando** abro a fila **Então** as peças saem pelo prazo, prontas em 1, 2 e 4 dias úteis, e a última ainda soma 48 horas de secagem.
Teste: `PainelDaGraficaContratoTest`.

Status: 🧪

## UC-CVPNL-03 · Urgente mostra quem atrasa · `must`

**Dado** a mesma fila **Quando** quero passar a maior na frente **Então** a tela diz antes quais OS passam a atrasar e para quando; só depois grava.
Teste: `PainelDaGraficaContratoTest` · `tests/js/cv-media-e-grande.test.tsx`.

Status: 🧪

## UC-CVPNL-04 · Prazo só de uma peça · `should`

**Dado** um pedido com peças para dias diferentes **Quando** dou prazo próprio a uma peça **Então** a fila usa esse prazo no lugar do prazo da OS.
Teste: `PainelDaGraficaContratoTest`.

Status: 🧪

## UC-CVPNL-05 · Refugo, produtividade e lote · `must`

**Dado** uma impressão com perda **Quando** finalizo dizendo quanto, por quê e o lote **Então** o mês mostra a perda por motivo, os m² por hora de cada máquina e as peças com lotes misturados; por pessoa só com permissão. A ficha da OS diz a peça e quanto se perdeu em cada impressão, a próxima começa em branco, e menos de cinco minutos no mês não vira ritmo por hora.
Teste: `PainelDaGraficaContratoTest` · `tests/js/cv-media-e-grande.test.tsx`.

Status: 🧪

## UC-CVPNL-06 · Desligada, o apontamento é o de sempre · `must`

**Dado** a função desligada **Quando** finalizo uma impressão **Então** perda e lote não são gravados.
Teste: `PainelDaGraficaContratoTest`.

Status: 🧪

## UC-CVPNL-07 · Pontualidade justa · `should`

**Dado** uma OS atrasada porque o cliente remarcou **Quando** vejo a porcentagem do mês **Então** ela fica fora da conta e a tela diz quantas ficaram.
Teste: `PainelDaGraficaContratoTest`.

Status: 🧪

## UC-CVPNL-08 · Compra somando as OS · `must` `[V0]`

**Dado** 25 m² por imprimir, 10% de perda, mínimo de 5 e saldo de 20 **Quando** abro a compra **Então** ela pede 12,5 m²; material sem produto ligado não inventa saldo, e nada muda no estoque. A conta é a da baixa na entrega: 3 placas orçadas em 2 chapas pedem 5,954 m², e com saldo de 4 a compra sugere 1,954.
Teste: `PainelDaGraficaContratoTest` · `OsDaCalculadoraContratoTest`.

Status: 🧪

## UC-CVPNL-09 · Rota do dia · `should`

**Dado** instalação às 14h30 e uma entrega para hoje **Quando** abro a rota **Então** as duas aparecem com horário, quem recebe e endereço, e a tela avisa as que não têm endereço.
Teste: `PainelDaGraficaContratoTest`.

Status: 🧪

## UC-CVPNL-10 · Manutenção segura a máquina · `must`

**Dado** uma parada marcada das 10h às 12h **Quando** alguém tenta pôr uma etapa nesse horário **Então** a agenda recusa e diz até quando; e a parada não entra por cima de etapa marcada.
Teste: `PainelDaGraficaContratoTest`.

Status: 🧪

## UC-CVPNL-11 · Lucro de verdade · `must` `[V0]`

**Dado** as OS entregues no mês **Quando** vejo o lucro por cliente, vendedor ou tipo **Então** cada quebra soma o mesmo total, o serviço de terceiro entra no custo, a OS sem custo cadastrado fica fora e é contada, e só quem vê custo enxerga. Trocar o material por uma versão nova leva o custo dele.
Teste: `GraficaGrandeContratoTest` · `tests/js/cv-grafica-grande.test.tsx`.

Status: 🧪

## UC-CVPNL-12 · Meta da equipe · `should` `[V0]`

**Dado** uma equipe com meta de 1.000, 1,5% e 2% ao bater **Quando** ela vende 600 e depois 1.000 **Então** o supervisor tem 9,00 e depois 20,00; venda sem vendedor não conta.
Teste: `GraficaGrandeContratoTest` · `tests/js/cv-grafica-grande.test.tsx`.

Status: 🧪

## UC-CVPNL-13 · Empenho com saldo · `must` `[V0]`

**Dado** um empenho de 30 m² com preço fechado e 20 usados **Quando** aprovo um pedido de 11 m², com outro preço, outro material ou depois da validade **Então** ele não vira OS e a tela diz por quê; a versão nova da mesma OS e a OS cancelada devolvem o saldo.
Teste: `GraficaGrandeContratoTest` · `tests/js/cv-grafica-grande.test.tsx`.

Status: 🧪

## UC-CVPNL-14 · Vender aqui, produzir lá · `should` `[T0]`

**Dado** uma OS vendida numa unidade **Quando** escolho produzir em outra **Então** ela aparece na fila daquela unidade e a venda não muda de lugar; unidade de outra empresa é recusada.
Teste: `GraficaGrandeContratoTest` · `tests/js/cv-grafica-grande.test.tsx`.

Status: 🧪

## UC-CVPNL-15 · Mesmos preços em todas as unidades · `must`

**Dado** uma empresa com duas unidades **Quando** alguém da filial faz um orçamento **Então** materiais, preços e regras são os mesmos, e o orçamento é de quem fez.
Teste: `GraficaGrandeContratoTest`.

Status: 🧪

## UC-CVPNL-16 · Cliente sem limite · `must` `[V0]`

**Dado** um cliente com limite de 1.000, 400 em aberto e 600 em produção **Quando** aprovo mais um pedido **Então** ele não vira OS; com conta vencida também não. Pelo link o cliente lê só "Fale com a gráfica". O que conta como vencido na venda parcelada está no UC-CVPNL-25.
Teste: `GraficaGrandeContratoTest`.

Status: 🧪

## UC-CVPNL-17 · Lucro com o que foi gasto · `must` `[V0]`

**Dado** a OS entregue **Então** o material é o que saiu do estoque pelo custo do lote; sem isso, o impresso mais o perdido, nunca menos que o vendido; sem apontamento, o previsto. O painel diz em quantas OS o custo é o gasto.
Teste: `OsDaCalculadoraContratoTest`.

Status: 🧪

## UC-CVPNL-18 · Previsão pula o feriado · `should`

**Dado** um feriado nacional, ou um da cidade cadastrado no RH **Então** a previsão da fila não conta aquele dia; feriado de outra empresa não vale.
Teste: `OsDaCalculadoraContratoTest`.

Status: 🧪

## UC-CVPNL-19 · A previsão não conta o resto de um dia que já acabou, e avisa se falta feriado · `should`

**Dado** que o expediente do RH acabou (18h quando a empresa não cadastrou) **Quando** olho a fila **Então** a conta começa no dia seguinte. Sem nenhum feriado cadastrado para os próximos doze meses, a fila diz que pula só os nacionais e, para quem tem o RH no pacote e pode cadastrar, leva ao cadastro dos da cidade.
Teste: `PainelDaGraficaContratoTest` · `tests/js/cv-grafica-grande.test.tsx`.

Status: 🧪

## UC-CVPNL-20 · Apontamento de segundos não vira m² por hora · `must` `[V0]`

**Dado** 5 m² em 30 minutos e 25 m² apontados em 7 segundos **Quando** olho o mês **Então** o impresso soma 30 m², o ritmo é 10 m² por hora, e a tela diz que 1 apontamento de menos de 1 minuto ficou fora.
Teste: `PainelDaGraficaContratoTest` · `tests/js/cv-grafica-grande.test.tsx`.

Status: 🧪

## UC-CVPNL-21 · Empenho se corrige, reforça e anula, com histórico · `must` `[V0]` `[T0]`

**Dado** um empenho de 30 m² com 20 em OS **Quando** reforço 15 **Então** o saldo é 25; anular mais que o saldo é recusado, corrigir para menos do que está em OS também, e material que está em OS não sai. Cada mudança pede o motivo e guarda quem fez, quando e o que mudou. Anulado inteiro sem uso, sai da lista e o número pode ser cadastrado de novo. Enquanto a lista nova não chega, a tela não diz que não há empenho.
Teste: `GraficaGrandeContratoTest` · `tests/js/cv-grafica-grande.test.tsx`.

Status: 🧪

## UC-CVPNL-22 · O lucro do mês se lê sem confusão · `should`

**Dado** 450,00 vendidos e 121,38 de custo **Quando** leio o cartão **Então** ele diz "Lucro de 73%", e os 73% não ficam ao lado do custo. Na tela estreita as colunas de valor têm espaço entre elas.
Teste: `tests/js/cv-grafica-grande.test.tsx`.

Status: 🧪

## UC-CVPNL-23 · Quem espera o cliente não tem data na fila · `must`

**Dada** "Só produzir com arte e sinal" ligada **Quando** olho a fila **Então** a OS a que falta arte ou sinal aparece esperando o cliente, sem data, também a que nasceu antes de ligar; a que já está em produção segue com data.
Teste: `PainelDaGraficaContratoTest`.

Status: 🧪

## UC-CVPNL-24 · O empenho se escolhe onde se aprova, e a correção abre no lugar · `should`

**Dado** um cliente com empenho **Quando** vou aprovar sem ter escolhido **Então** a tela avisa ali mesmo e deixa escolher; quem não tem empenho não vê nada. **Quando** corrijo um empenho no painel **Então** o formulário abre embaixo dele, não no fim da lista.
Teste: `tests/js/cv-aprovar-e-lista.test.tsx` · `tests/js/cv-grafica-grande.test.tsx`.

Status: 🧪

## UC-CVPNL-25 · Parcela em dia não é conta vencida · `must` `[V0]`

**Dado** uma venda de 900 de um cliente sem prazo no cadastro, com entrada de 200 paga e o resto em três parcelas (233,33 · 233,33 · 233,34) **Quando** ele pede outro trabalho no dia seguinte **Então** nada conta como vencido e o pedido vira OS. Vencida a primeira parcela sem pagamento, contam 233,33 e o pedido é recusado com esse valor; paga, volta a passar. Se o total da venda mudou depois do plano (950 com 433,33 pagos: 516,67), ou a parcela está gravada em outra empresa (466,67), vale a data da venda mais o prazo. A entrada que ninguém pagou conta a partir do dia seguinte ao da venda (venda de 300 com uma parcela de 200: 100).
Teste: `GraficaGrandeContratoTest`.

Status: 🧪

## UC-CVAUT-01 · Ritmo que a máquina mostra · `must` `[V0]`

**Dado** cinco dias com impressão no último mês **Quando** abro o painel **Então** ele diz quantos m² a gráfica faz por dia e usa esse número na previsão, até alguém informar outro.
Teste: `AutomacaoDaGraficaContratoTest` · `tests/js/cv-automacao.test.tsx`.

Status: 🧪

## UC-CVAUT-02 · O que pede atenção · `must`

**Dado** OS que vai atrasar, semana com mais m² do que cabe, material que dura menos de 7 dias, OS que gastou demais, máquina perdendo mais ou OS parada há mais de 30 dias **Quando** abro o painel **Então** cada uma vira uma frase com o número; sem nada disso, não há aviso.
Teste: `AutomacaoDaGraficaContratoTest` · `tests/js/cv-automacao.test.tsx`.

Status: 🧪

## UC-CVAUT-03 · Aviso no sino · `should` `[T0]`

**Dado** a função ligada **Quando** começa o dia útil **Então** quem cuida da gráfica recebe um resumo no sino, uma vez, e ninguém de outra empresa.
Teste: `AutomacaoDaGraficaContratoTest` · `tests/js/cv-automacao.test.tsx`.

Status: 🧪

## UC-CVAUT-04 · Menos troca de bobina · `should`

**Dado** lona, vinil, lona e vinil na fila **Quando** há folga **Então** o painel sugere juntar e diz quantas trocas economiza; se alguém passaria a atrasar, não sugere.
Teste: `AutomacaoDaGraficaContratoTest` · `tests/js/cv-automacao.test.tsx`.

Status: 🧪

## UC-CVAUT-05 · Preço de trabalho parecido · `should` `[T0]`

**Dado** três ou mais trabalhos aprovados do mesmo material e tamanho parecido **Quando** orço uma peça **Então** vejo o preço do meio e a faixa por m²; o preço da peça não muda.
Teste: `AutomacaoDaGraficaContratoTest` · `tests/js/cv-automacao.test.tsx`.

Status: 🧪

## UC-CVAUT-06 · Texto de retorno pronto · `should` `[LGPD]`

**Dado** um orçamento enviado há 3 dias ou mais e ainda válido **Quando** abro o painel **Então** o texto está pronto para copiar, e o sistema não manda nada.
Teste: `AutomacaoDaGraficaContratoTest` · `tests/js/cv-automacao.test.tsx`.

Status: 🧪
