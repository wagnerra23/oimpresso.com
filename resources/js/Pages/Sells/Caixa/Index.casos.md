---
id: resources-js-pages-sells-caixa-index-casos
casos: Caixa do dia · /vendas/caixa
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: o que a tela garante é o agregado do dia (valor, forma de pagamento, origem, caixa aberto) — isso não muda num refactor visual.
owner: wagner
last_run: "2027-01-01"
last_run_ci: "revalidado no PR #10366 (props do dia deferidas, UC-SCAIXA-15); veredito pendente da lane PHP / Pest (Sells · MySQL)"
---

<!-- REVALIDAÇÃO 2027-01-01 (G-6): venda em dinheiro com o caixa fechado avisa na volta da venda (UC-SCAIXA-31, novo). A tela do caixa não mudou neste envio; os casos dela foram reexecutados no servidor e passam. -->
# Casos de Uso & Aceite — Caixa do dia

> 2026-12-25: a venda de outra loja não entra no turno e aparece ao lado dele (UC-VLOJ-730); dia só com venda a prazo mostra "A receber" (UC-VLOJ-736).

> **Fonte:** derivados do CÓDIGO atual — `SellController@inertiaCaixa` + `Sells/Caixa/Index.tsx`.
> Decisão [W] 2026-09-23, textual: *"o caixa segue o código atual, escreve os UC da thread 04"*.
> O charter divergia em 4 pontos (KPIs, link da OS, botão Fechar/Abrir, Imprimir Z) e foi
> reconciliado no mesmo trabalho.
>
> **Teste:** `tests/Feature/Sells/SellsCaixaContratoTest.php` — tenant 98 × adversário 99
> (`seededSupportClientTenant()`, criado se faltar), `DatabaseTransactions`, valores esperados
> derivados à mão da fixture (dia isolado 2031-03-17) e escritos no cabeçalho do teste.
>
> ⚖️ **Lane:** `PHP / Pest (Sells · MySQL)` — [`.github/workflows/sells-pest.yml`](../../../../../.github/workflows/sells-pest.yml).
> Se ela bloqueia merge é o [`required-checks-baseline.json`](../../../../../governance/required-checks-baseline.json) que diz, não este arquivo.
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.
>
> **Os 4 KPIs e de onde vêm:** Faturado no dia = `totalDia`/`countDia` (UC-SCAIXA-01) · Vendas em
> dinheiro = linha `cash` de `porFormaPagamento`, derivada no front (UC-SCAIXA-05) · Caixa
> aberto/fechado = `caixaAberto`/`cashRegisterId` (UC-SCAIXA-07) · Origens hoje = quantidade de
> linhas de `porOrigem` (UC-SCAIXA-06). O teste prova o **dado** que alimenta cada KPI; o desenho
> do KPI no front não tem teste de render.

## UC-SCAIXA-01 · Faturado do dia `[V0]` `[must]`
- **Persona:** Larissa — no fim do dia confere quanto vendeu e em quantas vendas.
- **Aceite:** Dado vendas `final` do tipo `sell` no dia · Quando abro `/vendas/caixa?date=D` · Então `totalDia` = soma de `final_total` dessas vendas e `countDia` = quantidade; rascunho não entra.
- **Teste:** `SellsCaixaContratoTest` — `UC-SCAIXA-01 [V0] faturado do dia soma só vendas finais do dia` (espera 150.00 / 2, com um rascunho de 999.00 fora).
- **Regressão que defende:** faturado contando rascunho ou venda de outro dia.
- **Status: 🧪**

## UC-SCAIXA-02 · Outro business não entra `[T0]` `[must]`
- **Persona:** Larissa — o caixa dela nunca mostra dinheiro de outra empresa.
- **Aceite:** Dado uma venda de 70000.00 do business 99 no mesmo dia · Quando o business 98 abre o caixa · Então total, contagem, linha de dinheiro, origem oficina e refs de OS ficam iguais aos do 98 sozinho.
- **Teste:** `SellsCaixaContratoTest` — `UC-SCAIXA-02 [T0] venda de outro business não entra em nenhum agregado`.
- **Regressão que defende:** agregado perdendo o `where business_id` (ADR 0093).
- **Status: 🧪**

## UC-SCAIXA-03 · Sem permissão, sem caixa `[must]`
- **Persona:** usuário sem `direct_sell.view`, `view_own_sell_only` nem `view_commission_agent_sell`.
- **Aceite:** Dado esse usuário · Quando abre `/vendas/caixa` · Então recebe 403.
- **Teste:** `SellsCaixaContratoTest` — `UC-SCAIXA-03 sem permissão de venda a tela devolve 403`.
- **Regressão que defende:** gate removido e o caixa exposto a qualquer usuário logado.
- **Status: 🧪**

## UC-SCAIXA-04 · Filtro por data `[must]`
- **Persona:** Larissa — confere o caixa de ontem.
- **Aceite:** Dado vendas em D e D-1 · Quando escolho D-1 · Então só as de D-1 contam e `dateSelected` = D-1; sem `date`, `dateSelected` = hoje.
- **Teste:** `SellsCaixaContratoTest` — `UC-SCAIXA-04 a data escolhida muda o dia; sem data o dia é hoje`.
- **Regressão que defende:** filtro ignorado (mostra sempre hoje) ou default errado.
- **Status: 🧪**

## UC-SCAIXA-05 · Por forma de pagamento `[V0]` `[must]`
- **Persona:** Larissa — separa o que entrou em dinheiro do que entrou no cartão (é daqui que sai o KPI "Vendas em dinheiro").
- **Aceite:** Dado pagamentos dinheiro 60 + 50 e cartão 40, mais um troco de 5.00 com `is_return=1` · Quando abro o dia · Então dinheiro = 2 vendas / 110.00 e cartão = 1 venda / 40.00, com rótulos "Dinheiro" e "Cartão"; o troco não soma.
- **Teste:** `SellsCaixaContratoTest` — `UC-SCAIXA-05 [V0] por forma de pagamento conta vendas e soma valor sem o troco`.
- **Regressão que defende:** troco somado como entrada; contagem de pagamentos no lugar de vendas.
- **Status: 🧪**

## UC-SCAIXA-06 · Por origem e link da OS `[must]`
- **Persona:** Larissa — vê quanto veio do balcão e quanto veio da oficina, e abre a venda de uma OS.
- **Aceite:** Dado uma venda de balcão (100.00) e uma de oficina (50.00, `os_ref` OS-7001) · Quando abro o dia · Então `porOrigem` tem 2 linhas, a oficina traz a ref com o `id` da venda; o link `↗ #OS` navega para `/sells?open=<id>` (front, `openVenda` no `.tsx`).
- **Teste:** `SellsCaixaContratoTest` — `UC-SCAIXA-06 por origem separa balcão e oficina e entrega o id que abre a venda da OS`. A navegação em si é do front e não tem teste de render; o teste prova o `id` que ela usa.
- **Regressão que defende:** ref de OS apontando para a venda errada; origem não agrupada.
- **Status: 🧪**

## UC-SCAIXA-07 · Caixa aberto/fechado `[T0]` `[must]`
- **Persona:** Larissa — sabe se o caixa dela está aberto.
- **Aceite:** Dado nenhum caixa aberto → `caixaAberto` falso · Dado um caixa aberto do mesmo usuário em OUTRO business → continua falso · Dado um caixa aberto no próprio business → verdadeiro e `cashRegisterId` = id dele.
- **Teste:** `SellsCaixaContratoTest` — `UC-SCAIXA-07 [T0] caixa aberto é o do próprio usuário no próprio business`.
- **Regressão que defende:** KPI "Caixa" acendendo com registro de outro business.
- **Status: 🧪**

## UC-SCAIXA-08 · Botão Fechar/Abrir caixa `[should]`
- **Persona:** operador com permissão de fechar caixa.
- **Aceite:** Dado usuário sem `close_cash_register` · Então `permissions.close` falso e o botão não aparece · Dado com a permissão · Então verdadeiro. No front o botão diz "Fechar caixa" (leva à Conferência física, com `close`) com caixa aberto e "Abrir caixa" (leva ao campo do troco, com `open`) sem caixa.
- **Teste:** `SellsCaixaContratoTest` — `UC-SCAIXA-08 o botão Fechar/Abrir caixa só existe com close_cash_register`. O rótulo e o destino do botão são do front e não têm teste de render.
- **Regressão que defende:** botão de fechamento visível para quem não pode fechar.
- **Status: 🧪**

## UC-SCAIXA-09 · Imprimir Z `[should]`
- **Persona:** Larissa — imprime o relatório do caixa.
- **Aceite:** Dado a tela · Quando clico "Imprimir Z" · Então abre `/cash-register/register-details` em nova aba — rota do caixa legado, servida por `CashRegisterController@getRegisterDetails`.
- **Teste:** `SellsCaixaContratoTest` — `UC-SCAIXA-09 Imprimir Z aponta para uma rota registrada do caixa legado` (pergunta ao router vivo; o clique é do front).
- **Regressão que defende:** botão apontando para rota removida (404).
- **Status: 🧪**

## UC-SCAIXA-10 · Movimentos e totais do turno `[V0]` `[must]`
- **Persona:** Larissa — durante o turno vê o que entrou e saiu da gaveta sem abrir o modal legado.
- **Fonte:** thread 07 venda-menu (`01-telas-legadas.md` §07) + `Caixa.charter.md` do playbook ("acompanhar o que entrou por forma de pagamento"). Totais = `CashRegisterUtil::getRegisterDetails`, o mesmo do Blade `cash_register/payment_details`.
- **Aceite:** Dado um turno aberto com abertura 100.00, vendas em dinheiro 60.00 − troco 5.00 + 50.00, cartão 40.00, despesa 20.00 e devolução 10.00 · Quando abro `/vendas/caixa` · Então a prop deferida `turno` traz troco inicial 100.00, total de vendas 135.00, despesas 20.00, devoluções 10.00, dinheiro (vendas 105.00 · despesas 20.00 · devoluções 10.00), cartão (vendas 40.00) e os 7 movimentos, o mais recente primeiro; os mesmos números que `getRegisterDetails` devolve.
- **Teste:** `SellsCaixaContratoTest` — `UC-SCAIXA-10 [V0] movimentos e totais do turno batem com o caminho do Blade e com a conta à mão`.
- **Regressão que defende:** total da tela divergindo do relatório do caixa legado; troco somado como entrada.
- **Status: 🧪**

## UC-SCAIXA-11 · Turno de outro business não aparece `[T0]` `[must]`
- **Persona:** Larissa — o turno dela nunca mostra gaveta de outra empresa.
- **Aceite:** Dado um turno aberto do mesmo `user_id` no business 99 com abertura 70000.00 · Quando o 98 abre a tela · Então `turno` é vazio; aberto também o turno do 98, `turno` é o do 98 e nenhum movimento do 99 entra.
- **Teste:** `SellsCaixaContratoTest` — `UC-SCAIXA-11 [T0] turno de outro business nunca aparece, nem os movimentos dele`.
- **Regressão que defende:** `cash_registers` sem global scope (ADR 0093) lido sem `business_id`.
- **Status: 🧪**

## UC-SCAIXA-12 · Sem turno aberto `[should]`
- **Aceite:** Dado nenhum caixa aberto · Então `turno` vem vazio e a seção mostra o link para abrir o caixa.
- **Teste:** `SellsCaixaContratoTest` — `UC-SCAIXA-12 sem caixa aberto o turno vem vazio`.
- **Status: 🧪**

## UC-SCAIXA-13 · Esperado em dinheiro `[V0]` `[must]`
- **Persona:** Larissa — antes de contar a gaveta sabe quanto deveria ter.
- **Fonte:** `Caixa.charter.md` do playbook R2 ("valor inicial + dinheiro recebido − despesas − devoluções") = a expressão com que `close_register_modal.blade.php` preenche o "Total em dinheiro".
- **Aceite:** Dado o turno do UC-SCAIXA-10 · Quando abro a tela · Então `turno.esperadoDinheiro` = 175.00 (100 + 105 − 10 − 20), igual à expressão do modal sobre `getRegisterDetails`; `cartoes` = 1 e `cheques` = 0 (o que o modal pré-preenche).
- **Teste:** `SellsCaixaContratoTest` — `UC-SCAIXA-13 [V0] esperado em dinheiro é a expressão do modal de fechamento do Blade`.
- **Regressão que defende:** a tela esperar um valor diferente do que o fechamento legado grava.
- **Status: 🧪**

## UC-SCAIXA-14 · Fechar com a contagem `[V0]` `[T0]` `[must]`
- **Persona:** operador com `close_cash_register` — conta a gaveta, vê a diferença e fecha.
- **Aceite:** Dado contado 170,00 contra esperado 175,00 · Então a tela diz que falta 5,00 (diferença negativa) e exige a observação (front) · Quando fecho · Então o `POST /cash-register/close-register` existente grava `closing_amount` 170.00, a observação e os comprovantes no turno do 98, o turno do mesmo usuário no 99 continua aberto e intocado, e a tela fica sem turno.
- **Teste:** `SellsCaixaContratoTest` — `UC-SCAIXA-14 [V0] [T0] fechar com a contagem grava pelo caminho legado e só o turno do próprio business`. O texto da diferença e a nota obrigatória são do front, sem teste de render.
- **Regressão que defende:** valor contado gravado com separador errado (`num_uf`); fechamento atingindo o caixa de outro business.
- **Status: 🧪**

## UC-SCAIXA-15 · Agregações do dia chegam deferidas `[should]`
- **Persona:** operador que abre a Caixa — o shell e os botões aparecem antes das contas do dia.
- **Aceite:** Dado o 1º load de `/vendas/caixa` · Então `porFormaPagamento`, `porOrigem`, `totalDia` e `countDia` não vêm nas props e estão no grupo deferido `dia` · Quando o `<Deferred>` pede o grupo · Então chegam com os mesmos números de UC-SCAIXA-01 (150,00 · 2). O fallback mostra "…" e "Carregando…", nunca um R$ 0,00 provisório.
- **Teste:** `SellsCaixaContratoTest` — `UC-SCAIXA-15 as agregações do dia não vêm no 1º load: chegam deferidas no grupo dia`. Os UC-SCAIXA-01/02/04/05/06 passam a ler as 4 props pelo pedido deferido, com os valores esperados inalterados. O fallback é do front, sem teste de render.
- **Regressão que defende:** voltar a calcular as 4 agregações no 1º load (RUNBOOK-caixa §3, regra `Inertia::defer`).
- **Status: 🧪**

## UC-SCAIXA-16 · A venda da tela entra no turno de quem vendeu `[V0]` `[must]`
- **Fonte:** decisão de [W] em 24/12/2026, textual: *"Fazer as quatro"*.
- **Aceite:** Dado o turno aberto com 100,00 · Quando vendo 160,00 (100 em dinheiro e 60 no cartão) e 80,00 em dinheiro · Então o turno espera 280,00 em dinheiro e 60,00 no cartão. Venda a prazo, orçamento e venda lançada com data de antes do turno não entram.
- **Teste:** `tests/Feature/Sells/TurnoDoCaixaTest.php` — `UC-SCAIXA-16`.
- **Regressão que defende:** "esperado em dinheiro" só com a abertura, e o fechamento nunca bater.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-SCAIXA-17 · Sem turno aberto a venda grava igual `[T0]` `[must]`
- **Fonte:** decisão de [W] em 24/12/2026, textual: *"Fazer as quatro"*.
- **Aceite:** Dado que não abri o caixa, um colega abriu o dele e a mesma pessoa tem turno na empresa vizinha · Quando vendo · Então a venda grava paga e nenhum turno recebe o valor.
- **Teste:** `tests/Feature/Sells/TurnoDoCaixaTest.php` — `UC-SCAIXA-17`.
- **Regressão que defende:** venda de uma pessoa ou de uma empresa caindo no turno de outra.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-SCAIXA-18 · O troco sai do dinheiro recebido `[V0]` `[must]`
- **Fonte:** decisão de [W] em 24/12/2026, textual: *"Fazer as quatro"*.
- **Aceite:** Dado uma venda de 80,00 · Quando recebo 100,00 em dinheiro · Então ficam 80,00 na venda e no turno, com "Recebido 100,00, troco 20,00" na observação do pagamento. Com cartão no meio, o troco sai só do dinheiro; cartão a mais não vira troco.
- **Teste:** `tests/Feature/Sells/TurnoDoCaixaTest.php` — `UC-SCAIXA-18`.
- **Regressão que defende:** gaveta esperando o dinheiro que voltou para o cliente.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-SCAIXA-19 · O reembolso sai do turno de quem pagou `[V0]` `[must]`
- **Fonte:** decisão de [W] em 24/12/2026, textual: *"Fazer as quatro"*.
- **Aceite:** Dado o turno com 100,00 · Quando pago 80,00 em dinheiro pela devolução · Então o turno espera 20,00 e mostra 80,00 em devoluções; apagado o pagamento da devolução, volta a 100,00.
- **Teste:** `tests/Feature/Sells/TurnoDoCaixaTest.php` — `UC-SCAIXA-19`.
- **Regressão que defende:** dinheiro devolvido ao cliente e ainda contado na gaveta.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-SCAIXA-20 · Pagamento trocado ou removido acerta o turno; turno fechado não muda `[V0]` `[must]`
- **Fonte:** decisão de [W] em 24/12/2026, textual: *"Fazer as quatro"*.
- **Aceite:** Dado uma venda de 80,00 lançada em dinheiro · Quando corrijo para cartão · Então o turno passa os 80,00 para o cartão · Quando fecho, abro outro e removo o pagamento · Então o fechado fica como foi e a saída entra no aberto.
- **Teste:** `tests/Feature/Sells/TurnoDoCaixaTest.php` — `UC-SCAIXA-20`.
- **Regressão que defende:** turno contar mais do que a venda recebeu, ou fechamento antigo mudar sozinho.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-SCAIXA-21 · Retirada e reforço mudam o esperado do caixa
- **Aceite:** Dado a função ligada e um turno com 100,00 · Quando registro reforço de 50,00 e retirada de 30,00 · Então o esperado em dinheiro é 120,00 em todas as telas · E o mesmo envio repetido conta uma vez.
- **Teste:** `Modules/Financeiro/Tests/Feature/FuncoesDoFinanceiroContratoTest.php` — `UC-SCAIXA-21`.
- **Regressão que defende:** caixa com falta falsa depois da retirada.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SCAIXA-23 · O que é pago em dinheiro com o caixa aberto passa pela gaveta
- **Aceite:** Dado a função ligada e o caixa aberto com 50,00 · Quando recebo em dinheiro 100,00 de uma venda de ontem e pago 30,00 de despesa · Então o esperado é 120,00 · E apagar o pagamento desfaz só o que ele tinha posto · Desligada, o esperado segue 50,00.
- **Teste:** `Modules/Financeiro/Tests/Feature/NumerosQueBatemContratoTest.php` — `UC-SCAIXA-23`.
- **Regressão que defende:** gaveta que nunca fecha porque o dinheiro entrou e o caixa não soube.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SCAIXA-22 · O contado de cada forma fica gravado
- **Aceite:** Dado a função ligada · Quando fecho informando o contado do cartão · Então a sobra ou falta do cartão e do dinheiro ficam gravadas em separado.
- **Teste:** `Modules/Financeiro/Tests/Feature/FuncoesDoFinanceiroContratoTest.php` — `UC-SCAIXA-22`.
- **Regressão que defende:** sobra de uma forma esconder a falta de outra.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SCAIXA-24 · A soma do dia fecha com o fiado `[V0]` `[T0]` `[must]`
- **Fonte:** ensaio da demonstração da loja de roupa pelas telas, 24/12/2026, a pedido de [W] ("Pode fazer as demonstrações acima de 9.75").
- **Aceite:** Dado 150,00 recebidos e uma venda de 120,00 com 20,00 de entrada no Pix · Quando abro o dia · Então "A receber (venda a prazo)" mostra 100,00, as formas mais o a receber dão o faturado, e o Pix aparece com o nome que a empresa deu. Sem fiado, a linha não aparece. · E, com venda recebida em parte no Financeiro e devolução abatida no dia, aparecem "Recebido no Financeiro" e "Abatido por devolução" e a soma continua fechando.
- **Teste:** `SellsCaixaContratoTest` e `PagoNoFinanceiroEmTodasAsTelasContratoTest` — `UC-SCAIXA-24`; tela: `tests/js/loja-de-roupa-demonstracao.test.tsx`.
- **Regressão que defende:** formas somando 296,00 em cima de um total de 416,00, sem explicação; "Custom pay 1" no lugar de Pix.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SCAIXA-25 · O turno abre e fecha nesta tela `[T0]` `[must]`
- **Fonte:** ensaio da demonstração da loja de roupa pelas telas, 24/12/2026, a pedido de [W] ("Pode fazer as demonstrações acima de 9.75").
- **Aceite:** Dado quem pode vender e ainda não abriu o caixa · Quando informa o troco e toca em "Abrir caixa e vender" · Então o turno abre com esse troco, na loja escolhida entre as dela, e a tela de venda aparece. Quem chega por `/cash-register/create` e vê o Caixa do dia cai aqui; o reparo segue na tela antiga. "Fechar caixa" leva à contagem desta tela.
- **Teste:** `SellsCaixaContratoTest` — `UC-SCAIXA-25`; tela: `tests/js/loja-de-roupa-demonstracao.test.tsx`.
- **Regressão que defende:** mandar a vendedora a um endereço do sistema para abrir o caixa; fechar numa página solta, sem a contagem.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SCAIXA-26 · O dinheiro do Financeiro passa pelo caixa aberto `[must]`
- **Fonte:** US-FIN-117, percurso da demonstração da gráfica em 29/12/2026.
- **Aceite:** Dado `gaveta_completa` ligada e um caixa aberto com 50,00 de troco · Quando recebo 100,00 e pago 30,00 em dinheiro no Financeiro · Então o esperado na gaveta é 120,00, com juros, multa e desconto; o que não é dinheiro fica fora; aparece com nome próprio, fora das vendas, e o fechamento não vira receita de novo. Desligada, segue 50,00.
- **Teste:** `Modules/Financeiro/Tests/Feature/GavetaDaBaixaContratoTest.php` — `UC-SCAIXA-26`.
- **Regressão que defende:** contar a gaveta e achar sobra que ninguém explica.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SCAIXA-27 · Desfazer no Financeiro devolve ao caixa `[must]`
- **Fonte:** US-FIN-117, percurso da demonstração da gráfica em 29/12/2026.
- **Aceite:** Dado uma conta recebida em dinheiro no Financeiro · Quando é desfeita com o mesmo caixa aberto · Então a gaveta volta ao que era; com aquele caixa já fechado, ele não muda e o dinheiro sai do caixa aberto de quem desfaz.
- **Teste:** `Modules/Financeiro/Tests/Feature/GavetaDaBaixaContratoTest.php` — `UC-SCAIXA-27`.
- **Regressão que defende:** mudar um caixa já conferido.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SCAIXA-28 · Sem caixa aberto, recebe do mesmo jeito `[must]`
- **Fonte:** US-FIN-117, percurso da demonstração da gráfica em 29/12/2026.
- **Aceite:** Dado quem recebe sem ter caixa aberto · Quando confirma o recebimento em dinheiro · Então a conta é recebida, nenhum caixa muda, nem o de outra pessoa, e o aviso diz que não entrou em caixa.
- **Teste:** `Modules/Financeiro/Tests/Feature/GavetaDaBaixaContratoTest.php` — `UC-SCAIXA-28`.
- **Regressão que defende:** travar o Financeiro de quem não tem caixa, ou pôr o dinheiro no caixa do colega.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SCAIXA-29 · Mais de um caixa aberto `[must]`
- **Fonte:** US-FIN-117, percurso da demonstração da gráfica em 29/12/2026.
- **Aceite:** Dado uma pessoa com dois caixas abertos e o caixa por loja ligado · Quando recebe a conta de uma venda · Então entra no caixa da loja da venda.
- **Teste:** `Modules/Financeiro/Tests/Feature/GavetaDaBaixaContratoTest.php` — `UC-SCAIXA-29`.
- **Regressão que defende:** o dinheiro de uma loja na gaveta da outra.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SCAIXA-30 · O sinal da OS fica no caixa em que entrou `[must]`
- **Fonte:** leitura do avaliador em 30/12/2026, sobre o US-FIN-117.
- **Aceite:** Dado `gaveta_completa` e "OS vira venda" ligadas e um sinal de 500,00 recebido em dinheiro · Quando a OS vira venda, no mesmo dia, no dia seguinte ou pela mão de outra pessoa · Então os 500,00 seguem no caixa de quem recebeu e nenhum outro caixa muda; na entrega em partes também. O recebimento desfeito, a devolução e o pagamento apagado na venda saem do caixa, só no valor deles.
- **Teste:** `Modules/ComunicacaoVisual/Tests/Feature/SinalDaOsNoCaixaContratoTest.php` — `UC-SCAIXA-30`.
- **Regressão que defende:** o caixa do dia seguinte, ou o do colega, amanhecer com o valor do sinal a menos.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SCAIXA-31 · Venda em dinheiro com o caixa fechado avisa `[must]`
- **Fonte:** percurso das telas com pessoas que erram, 01/01/2027, a pedido de [W].
- **Aceite:** Dado quem abriu algum caixa nos últimos 30 dias e está com ele fechado · Quando vende em dinheiro · Então a venda é gravada do mesmo jeito e a mensagem diz que o dinheiro não entrou em nenhum caixa. Quem nunca abre caixa, e a venda sem dinheiro, não veem nada. Com caixa por loja e o caixa aberto em outra, a mensagem diz isso, e não que ele está fechado.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` — `UC-SCAIXA-31`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SCAIXA-32 · Venda em dinheiro com o caixa aberto desde outro dia avisa `[should]`
- **Fonte:** percurso das telas com pessoas que erram, 01/01/2027, a pedido de [W].
- **Aceite:** Dado um caixa aberto desde ontem, há 16 horas ou mais · Quando vendo em dinheiro · Então a venda grava e a mensagem diz desde quando ele está aberto · E avisa uma vez por dia. Quem atravessa a meia-noite trabalhando, e a venda sem dinheiro, não veem nada.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` — `UC-SCAIXA-32`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

- `[BACKLOG]` Contagem por cédula (denominações) na tela — segue no modal legado `/cash-register/close-register/{id}`.
- ~~`[BACKLOG]`~~ Feito no US-FIN-099 (UC-SCAIXA-21). Sangria e suprimento: o caixa do UltimatePOS não grava esses tipos (`cash_register_transactions.transaction_type` só tem `initial`/`sell`/`expense`/`refund`); exigiria regra e endpoint novos — decisão [W].

## Trilha do tempo
- 2026-12-24 · [CC] US-FIN-099: funções novas, desligadas por empresa. Com elas desligadas a tela não muda.
- 2026-11-24 · [CL] revalidação G-6: a tela ganhou a barra de abas do módulo Vendas (`Pages/Sells/_components/AbasVendas.tsx`, slot `below` do `PageHeader`). Nenhum UC desta tela descreve o cabeçalho nem a navegação entre telas, então nenhum muda. Prova da barra: `tests/js/sells-abas-modulo.test.tsx`.
- 2026-12-10 · [L+C] revalidação G-6: a barra de abas do módulo ganhou a linha de cima e o recuo de 24px da Fabricação (`AbasVendas`), fecha com a linha de baixo (`linhaInferior`), e os KPIs ganharam 14px de respiro abaixo dela (`.os-kpis`). Só espaçamento; nenhum UC desta tela descreve o cabeçalho nem a barra, então nenhum muda. PR #12201.
- 2026-12-31 · [CC] no celular a compensação vai embaixo do nome da forma e a coluna some: com ela, o Total saía cortado em 360 px. Nas tabelas do turno, o mesmo com despesa e devolução (só quando existem) e com a forma do lançamento. Só forma: os números de UC-SCAIXA-05 não mudam. Prova: `tests/js/sells-caixa-grid.test.tsx`.
- 2026-12-11 · [L+C] revalidação G-6: o grid ficou no padrão das listas de Vendas — títulos em caixa alta (10,5px/600, `--text-dim` sobre `--bg-2`), valores à direita (o `text-align:left` da célula ganhava do `.vc-num`) e um título "Lançamentos do turno" separando os lançamentos dos totais por forma (antes as duas tabelas coladas pareciam uma só). Só forma: os números de UC-SCAIXA-05/10 não mudam. Prova: `tests/js/sells-caixa-grid.test.tsx`.

- 2026-12-25 · [W+C] defeitos do percurso da loja de roupa, casos UC-VLOJ em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md`. **UC-VLOJ-716**: vale-presente, sinal e crédito saem do "Total do turno" e aparecem numa linha própria, só quando existem.
