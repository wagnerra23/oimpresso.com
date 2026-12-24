---
id: requisitos-vestuario-telas-regras-da-loja-casos
casos: Regras de loja (crediário, promoção no caixa, estoque entre lojas, troca) · serviços em app/Services/Loja e as rotas de sempre da venda, compra, transferência e devolução
irmaos: ../SPEC.md
tecnica: Caso de uso = narrativa de quem usa a loja + critério de aceite verificável (Dado/Quando/Então)
por_que: os casos da loja de roupa mexem em dinheiro e em estoque; cada um tem de estar provado e o que muda o dia a dia só vale para a empresa que ligou.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "0 UC executado na lane: nasce neste PR"
related_us: [US-VEST-020, US-VEST-021, US-VEST-031]
---

# Casos de Uso & Aceite: regras da loja

> Pedido do [W] em 2026-12-24: casos da loja pequena, média e grande, com teste. Testes em `tests/Feature/Domain/Loja/`
> (a lane `domain-pest` roda o diretório inteiro), sempre na empresa fictícia 98 com a 99 de vizinha.
>
> As chaves ficam em `business.common_settings.regras_da_loja`, nascem desligadas e são ligadas uma a uma com
> `php artisan loja:regras <empresa> --ligar=<regra>`. A lista e o que cada uma muda estão em `App\Services\Loja\RegrasDaLoja`.

## UC-VLOJ-00 · Regra de loja nasce desligada e vale só na empresa que ligou `[T0]`
- **Persona:** quem cuida do sistema, ligando uma regra a pedido da loja.
- **Aceite:** Dado uma empresa sem nada ligado · Quando liga uma regra com `php artisan loja:regras` · Então só ela passa a usar; a vizinha segue sem nada e desligar volta ao de antes. Regra ou empresa que não existe é recusada.
- **Teste:** `tests/Feature/Domain/Loja/RegrasDaLojaTest.php`
- **Regressão que defende:** regra nova valendo para todas as lojas sem ninguém ligar.
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `domain-pest`)

## UC-VLOJ-01 · o limite e o prazo digitados na ficha ficam gravados
- **Persona:** gerente da loja
- **Aceite:** Dado uma cliente sem limite · Quando a gerente digita limite 500 e prazo 45 na aba Comercial da ficha · Então ficam gravados 500,00 e 45 dias, e apagar o campo tira o limite e o prazo
- **Teste:** `tests/Feature/Domain/Loja/FichaLimiteEPrazoTest.php`
- **Regressão que defende:** a tela mandava `limite_credito` e `prazo_padrao_dias`, o servidor só lia os nomes em inglês, respondia "salvo" e não gravava
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-02 · número em formato brasileiro, nomes antigos e valor inválido
- **Persona:** gerente da loja
- **Aceite:** Dado a ficha da cliente · Quando chega "1.500,50", "1500,5", "1.500" ou "R$ 2.000,00" · Então grava 1.500,50, 1.500,50, 1.500,00 e 2.000,00; "1,500.50", texto e negativo são recusados com o erro no campo; prazo antigo em meses não vira dias se o número não mudou
- **Teste:** `tests/Feature/Domain/Loja/FichaLimiteEPrazoTest.php`
- **Regressão que defende:** limite gravado multiplicado por dez (o campo tirava a vírgula) ou apagado por erro de digitação
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-03 · [T0] a loja vizinha não grava limite na ficha, e quem não edita cliente também não
- **Persona:** gerente da loja vizinha e vendedora
- **Aceite:** Dado a ficha de uma cliente da loja 98 · Quando a gerente da 99 ou a vendedora sem permissão manda um limite · Então recebe 404 e 403, e nada muda nas duas lojas
- **Teste:** `tests/Feature/Domain/Loja/FichaLimiteEPrazoTest.php`
- **Regressão que defende:** limite de crédito alterado por outra empresa ou por quem não pode
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-04 · a cliente que quitou no Financeiro volta a comprar a prazo
- **Persona:** vendedora no caixa
- **Aceite:** Dado limite 200 e uma venda de 160 a prazo · Quando a loja recebe 60 e depois 100 pelo Financeiro · Então a venda de 100, recusada antes, passa; e a que levaria a dívida a 201 é recusada
- **Teste:** `tests/Feature/Domain/Loja/LimiteDeCreditoTest.php`
- **Regressão que defende:** o limite só olhava o pagamento feito na venda, e a cliente que quitou seguia bloqueada
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-05 · a peça devolvida libera o limite; a devolução paga em dinheiro, não
- **Persona:** vendedora no caixa
- **Aceite:** Dado limite 200 e uma venda de 180 a prazo devolvida · Quando a loja não pagou nada de volta · Então a cliente pode comprar 200; quando levou os 180 em dinheiro, segue devendo 180 e só pode mais 20
- **Teste:** `tests/Feature/Domain/Loja/LimiteDeCreditoTest.php`
- **Regressão que defende:** devolução ignorada no limite, ou contada mesmo quando o dinheiro já saiu
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-06 · pagamento na venda e recebimento no Financeiro não contam em dobro, e a vizinha não entra
- **Persona:** vendedora no caixa
- **Aceite:** Dado limite 200 e venda de 200 · Quando entram 50 na venda (espelhados no Financeiro) e 30 no Financeiro · Então deve 120: passa mais 80 e não passa 81; título da vizinha com os mesmos números não muda a conta
- **Teste:** `tests/Feature/Domain/Loja/LimiteDeCreditoTest.php`
- **Regressão que defende:** somar o pagamento com o espelho dele e liberar crédito que não existe
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-07 · [T0] sem a chave a venda a prazo passa como antes, e a chave da vizinha não vale aqui
- **Persona:** vendedora no caixa
- **Aceite:** Dado uma cliente com 90 dias de atraso e a chave `bloqueio_por_atraso` ligada só na vizinha · Quando compra a prazo · Então a venda grava como antes
- **Teste:** `tests/Feature/Domain/Loja/BloqueioPorAtrasoTest.php`
- **Regressão que defende:** bloqueio novo aparecer em loja que não pediu
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-08 · com a chave, quem tem parcela vencida além do prazo só leva à vista
- **Persona:** vendedora no caixa
- **Aceite:** Dado tolerância de 10 dias · Quando a parcela venceu há 11 dias · Então a venda a prazo (mesmo com entrada, ou vinda de orçamento) é recusada com valor e dias na mensagem, sem mexer no estoque; à vista passa; com 10 dias de atraso passa; quitou, volta a comprar
- **Teste:** `tests/Feature/Domain/Loja/BloqueioPorAtrasoTest.php`
- **Regressão que defende:** vender fiado para quem está devendo, ou travar quem paga na hora
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-09 · o administrador da empresa libera; conta avulsa vencida também barra
- **Persona:** vendedora e dona da loja
- **Aceite:** Dado uma conta avulsa de 45,50 vencida há 40 dias · Quando a vendedora vende a prazo · Então é recusada; quando a administradora vende, grava
- **Teste:** `tests/Feature/Domain/Loja/BloqueioPorAtrasoTest.php`
- **Regressão que defende:** a loja ficar sem saída para o caso combinado com a dona
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-10 · recebe 150 de duas vendas de 100: a 1ª quita e a 2ª fica com 50, na venda e no título
- **Persona:** quem recebe no balcão
- **Aceite:** Dado duas vendas de 100 · Quando recebe 150 em "receber a dívida" · Então a 1ª fica paga, a 2ª fica com 50 em aberto também no Financeiro, e entram 150 no caixa uma vez só
- **Teste:** `tests/Feature/Domain/Loja/ReceberDividaDoClienteTest.php`
- **Regressão que defende:** o Financeiro seguir cobrando 100 de quem já pagou 50
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-11 · o que o Financeiro já recebeu não é cobrado de novo; a sobra vira saldo da cliente
- **Persona:** quem recebe no balcão
- **Aceite:** Dado venda de 160 com 60 recebidos no Financeiro · Quando recebe 130 · Então 100 quitam a venda e 30 viram saldo da cliente
- **Teste:** `tests/Feature/Domain/Loja/ReceberDividaDoClienteTest.php`
- **Regressão que defende:** os 130 irem inteiros para a venda, a cliente pagar 190 por 160 e continuar devendo na tela
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-12 · a ordem é pelo vencimento, parcela a parcela, e a vizinha não é tocada
- **Persona:** quem recebe no balcão
- **Aceite:** Dado uma venda antiga que vence depois e uma nova que vence antes · Quando recebe 100 · Então quita a que vence antes; com venda parcelada, as parcelas entram na fila cada uma pela sua data
- **Teste:** `tests/Feature/Domain/Loja/ReceberDividaDoClienteTest.php`
- **Regressão que defende:** pagar o que ainda não venceu e deixar parcela atrasada
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-13 · [T0] venda paga e reembolsada não paga comissão, só na loja que ligou a chave
- **Persona:** gerente que fecha a comissão
- **Aceite:** Dado comissão de 5% sobre o recebido e uma venda de 100 paga e reembolsada · Quando a chave `comissao_desconta_devolucao` está ligada · Então a base é 0; desligada, segue 100; o desconto cai no mês em que o dinheiro voltou; a tela e o app dão o mesmo número
- **Teste:** `tests/Feature/Domain/Loja/ComissaoDescontaDevolucaoTest.php`
- **Regressão que defende:** pagar comissão de venda desfeita
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-14 · vale-troca também sai da base, e a parcela a pagar só quando é paga
- **Persona:** gerente que fecha a comissão
- **Aceite:** Dado uma venda de 100 devolvida por vale, e o vale gasto em outra peça de 100 · Quando a chave está ligada · Então a base é 100, e não 200; a devolução com parcela a pagar só desconta no dia em que o Financeiro paga
- **Teste:** `tests/Feature/Domain/Loja/ComissaoDescontaDevolucaoTest.php`
- **Regressão que defende:** os mesmos 100 reais pagarem comissão duas vezes
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-15 · [T0] ponto vencido sai uma vez só, conta o que já foi usado e nunca deixa saldo negativo
- **Persona:** cliente do programa de pontos
- **Aceite:** Dado 100 pontos vencidos e 50 válidos · Quando a rotina roda três dias seguidos · Então o saldo é 50 nos três dias; ponto usado não vence de novo; ponto ganho depois fica até a validade dele
- **Teste:** `tests/Feature/Domain/Loja/PontosDeFidelidadeTest.php`
- **Regressão que defende:** 150 pontos virarem 50, −50 e −150 em três dias
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-16 · a venda soma os pontos, e a devolução tira os da peça devolvida
- **Persona:** cliente do programa de pontos
- **Aceite:** Dado 1 ponto por real, sem validade · Quando compra 30 e 100 e devolve a de 100 · Então o saldo vai a 130 e volta a 30
- **Teste:** `tests/Feature/Domain/Loja/PontosDeFidelidadeTest.php`
- **Regressão que defende:** cliente ficar com ponto de peça que devolveu. Fora deste caso, relatado e não consertado: com validade configurada a devolução não tira os pontos, e cancelar a venda nunca tira
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-17 · [T0] o aniversário preenchido na ficha aparece entre os aniversariantes
- **Persona:** dona da loja
- **Aceite:** Dado aniversário preenchido na ficha nova ou no cadastro antigo · Quando abre o painel do CRM · Então os de hoje e os dos próximos 30 dias aparecem, cada pessoa uma vez, valendo a data da ficha
- **Teste:** `tests/Feature/Domain/Loja/AniversarioESumidosTest.php`
- **Regressão que defende:** cliente com aniversário na ficha nunca aparecer na lista
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-18 · [T0] a mensagem de aniversário só usa a ficha quando a empresa liga a chave
- **Persona:** dona da loja
- **Aceite:** Dado a régua de aniversário ligada · Quando a chave `aniversario_da_ficha_na_regua` está desligada · Então só vai para quem ia antes; ligada, vai também para quem tem a data na ficha e autorizou marketing, uma vez por ano
- **Teste:** `tests/Feature/Domain/Loja/AniversarioESumidosTest.php`
- **Regressão que defende:** disparar mensagem para clientes que nunca receberam sem a loja decidir
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-19 · [T0] cliente sumida é a que já comprou e não compra há mais de 90 dias
- **Persona:** dona da loja
- **Aceite:** Dado clientes com última compra há 91 e 89 dias, uma que sumiu e voltou, uma que nunca comprou, uma só com orçamento e uma da vizinha · Quando abre a lista de clientes · Então o indicador conta só a de 91 dias
- **Teste:** `tests/Feature/Domain/Loja/AniversarioESumidosTest.php`
- **Regressão que defende:** chamar de sumida quem nunca comprou ou acabou de voltar
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-20 · só grava em loja sua (venda, compra, transferência e ajuste)
- **Persona:** vendedora da loja A numa rede de duas lojas
- **Aceite:** Dado a chave `conferir_loja_ao_gravar` ligada e a permissão só da loja A · Quando o pedido chega com o local da loja B · Então o servidor recusa antes de gravar (a venda volta para a tela com o motivo; as outras, 403), a loja B segue com 10 peças e não nasce lançamento; na loja A grava
- **Teste:** `tests/Feature/Domain/Loja/GravarSoNaPropriaLojaTest.php`
- **Regressão que defende:** a permissão por loja só filtrava listas; mandando o local no pedido, B ia de 10 para 9 (venda), 15 (compra), 6 (transferência) ou 8 (ajuste)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-21 · chave desligada grava como antes e deixa aviso no registro
- **Persona:** dona da rede, antes de ligar a chave
- **Aceite:** Dado a chave desligada · Quando a vendedora da A grava na B · Então grava como sempre e o registro do sistema ganha um aviso com empresa, usuário e loja por número, sem nome nem valor
- **Teste:** `tests/Feature/Domain/Loja/GravarSoNaPropriaLojaTest.php`
- **Regressão que defende:** ligar a regra sem saber quem seria barrado; dado pessoal no registro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-22 · não edita nem devolve lançamento de loja que não é sua
- **Persona:** vendedora da loja A
- **Aceite:** Dado a chave ligada, uma venda e uma compra em cada loja · Quando ela edita ou devolve a da B, ou edita uma venda trocando a loja no pedido · Então é recusado e nada muda; na A, devolve normalmente
- **Teste:** `tests/Feature/Domain/Loja/GravarSoNaPropriaLojaTest.php`
- **Regressão que defende:** contornar a regra pela edição ou pela devolução antiga
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-23 · transferência: manda quem tem a loja de origem; quem tem o destino só recebe
- **Persona:** gerentes das lojas A e B
- **Aceite:** Dado a chave ligada e uma transferência de A para B · Quando a gerente da B tenta concluir, pôr em trânsito ou excluir a que ainda está pendente · Então é recusado; quando a A já pôs em trânsito, a da B conclui o recebimento
- **Teste:** `tests/Feature/Domain/Loja/GravarSoNaPropriaLojaTest.php`
- **Regressão que defende:** uma loja puxar mercadoria da outra; ou a loja de destino não conseguir receber
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-24 · [T0] nenhum lançamento cai em loja de outra empresa
- **Persona:** qualquer usuário, com a chave ligada ou desligada
- **Aceite:** Dado uma loja da empresa 99 · Quando a 98 manda compra ou transferência (origem ou destino) para ela · Então 403 e nada é gravado em nenhuma das duas
- **Teste:** `tests/Feature/Domain/Loja/GravarSoNaPropriaLojaTest.php`
- **Regressão que defende:** compra e transferência não conferiam a empresa do local: a loja da 99 ganhava saldo (0 → 5 → 9)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-25 · dois caixas ao mesmo tempo
- **Persona:** duas vendedoras em dois caixas
- **Aceite:** Dado a última peça e a empresa que não vende sem estoque · Quando os dois caixas gravam juntos, em conexões separadas · Então uma venda grava e a outra é recusada, estoque 0; com venda sem estoque permitida as duas gravam (−1), como antes; venda e transferência com as peças em ordem contrária passam as duas; a loja que vende enquanto recebe transferência não perde a baixa (10 − 1 + 4 = 13)
- **Teste:** `tests/Feature/Domain/Loja/UltimaPecaDoisCaixasTest.php`
- **Regressão que defende:** saldo do lote lido sem travar (estoque −1); travamento mútuo que derrubava um dos lançamentos; entrada que apagava a venda feita no meio (14 em vez de 13)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-26 · em trânsito, a peça sai da loja de origem na hora
- **Persona:** gerente da loja de origem
- **Aceite:** Dado a chave `transito_fora_do_saldo` ligada, A com 10 P e 6 M · Quando transfere 4 P e 1 M para B em trânsito · Então A fica com 6 P e 5 M (saldo e lotes), B com 0; ao receber, B fica com 4 P e 1 M e A não baixa de novo; repetir a situação não muda nada; pedir 11 P de 10 é recusado
- **Teste:** `tests/Feature/Domain/Loja/TransferenciaEmTransitoTest.php`
- **Regressão que defende:** peça no caminhão continuava à venda na origem
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-27 · editar a transferência em trânsito acerta só a diferença
- **Persona:** gerente da loja de origem
- **Aceite:** Dado 4 P e 1 M em trânsito · Quando edita para 7 P e 1 M, depois tira o M, depois conclui com 2 P · Então A fica com 3 P e 5 M, depois 3 P e 6 M, depois 8 P e 6 M, e B com 2 P
- **Teste:** `tests/Feature/Domain/Loja/TransferenciaEmTransitoTest.php`
- **Regressão que defende:** baixar duas vezes ao editar ou concluir pela edição
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-28 · desfazer devolve à origem, e transferência antiga conclui certo
- **Persona:** gerente da loja de origem
- **Aceite:** Dado uma transferência em trânsito · Quando volta a pendente ou é excluída · Então a origem recebe de volta e o destino não muda; a aberta antes de ligar a chave conclui baixando uma vez; a que já baixou conclui certo mesmo com a chave desligada no meio
- **Teste:** `tests/Feature/Domain/Loja/TransferenciaEmTransitoTest.php`
- **Regressão que defende:** estoque perdido ou dobrado na virada da chave
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-29 · estoque final conta a peça a caminho uma vez só
- **Persona:** dona, no relatório de Lucro e Prejuízo
- **Aceite:** Dado 16 peças a 10,00 na empresa · Quando 5 peças são transferidas (pendente, em trânsito ou concluída) com a chave ligada · Então o estoque final não muda; desligada, pendente e em trânsito somam 50,00 a mais, como hoje
- **Teste:** `tests/Feature/Domain/Loja/TransferenciaEmTransitoTest.php` e `tests/Feature/Relatorios/ConservacaoEstoqueRelatoriosTest.php` (UC-CONS-PE-04, destravado)
- **Regressão que defende:** estoque final e lucro inflados pela transferência aberta
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-30 · pedido de compra fecha tamanho por tamanho
- **Persona:** compradora
- **Aceite:** Dado um pedido de 5 P + 5 M · Quando chegam 7 P + 3 M · Então fica parcial (faltam 2 M); chegando os 2 M, concluído, com 7 P e 5 M no estoque
- **Teste:** `tests/Feature/Domain/Loja/PedidoDeCompraLinhaALinhaTest.php`
- **Regressão que defende:** a soma das peças fechava o pedido com tamanho faltando
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-31 · recebeu mais do que pediu: concluído
- **Persona:** compradora
- **Aceite:** Dado um pedido de 10 · Quando chegam 12 (6 P + 6 M) · Então concluído; quando chega só o P, parcial
- **Teste:** `tests/Feature/Domain/Loja/PedidoDeCompraLinhaALinhaTest.php`
- **Regressão que defende:** pedido parcial para sempre
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-32 · a tela Caixa mostra só as lojas do usuário
- **Persona:** gerente da loja A
- **Aceite:** Dado 150,00 na A e 30,00 na B · Quando ela abre a Caixa · Então vê 150,00, 2 vendas, dinheiro 110,00 e cartão 40,00; a dona vê 180,00 ou escolhe uma loja; loja fora da permissão, de outra empresa ou inexistente responde 404
- **Teste:** `tests/Feature/Domain/Loja/CaixaPorLojaTest.php`
- **Regressão que defende:** todo mundo via a soma de todas as lojas
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-33 · fechamento do dia por loja
- **Persona:** dona da rede
- **Aceite:** Dado o dia acima e dois turnos abertos na A · Quando a tela pede `porLoja` · Então vem por loja: vendas, total, turnos abertos e desde quando; a soma das lojas é o total da tela; quem só tem a A recebe só a A
- **Teste:** `tests/Feature/Domain/Loja/CaixaPorLojaTest.php`
- **Regressão que defende:** não saber em que loja ficou caixa aberto
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-34 · aviso de estoque baixo por tamanho
- **Persona:** compradora de loja de roupa
- **Aceite:** Dado alerta 5, P = 0 e M = 20 · Quando a chave `alerta_por_tamanho` está ligada · Então o produto entra no "Abaixo do alerta", com o tamanho P na lista, e o indicador conta o mesmo que o filtro; desligada, não avisa (soma 20), como antes
- **Teste:** `tests/Feature/Domain/Loja/AlertaPorTamanhoTest.php`
- **Regressão que defende:** tamanho zerado escondido pela soma da grade
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-35 · a necessidade de compra diz o tamanho
- **Persona:** compradora
- **Aceite:** Dado P = 0 com mínimo 5 · Quando abre a necessidade de compra · Então a linha é "Camiseta · P", 5 peças; produto sem grade fica como era
- **Teste:** `tests/Feature/Domain/Loja/AlertaPorTamanhoTest.php`
- **Regressão que defende:** linhas iguais na lista, sem saber que tamanho pedir
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-36 · "tem o M na outra loja?"
- **Persona:** vendedora da loja A
- **Aceite:** Dado permissão de venda e só a loja A · Quando consulta o saldo do produto nas lojas · Então vê cada tamanho com o nome e a quantidade de cada loja da empresa, e nada de custo, preço ou loja de outra empresa
- **Teste:** `tests/Feature/Domain/Loja/OutraLojaTest.php`
- **Regressão que defende:** perder a venda por não ver o estoque da loja ao lado; vazar custo
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-37 · [T0] a consulta exige permissão de venda e é só da empresa
- **Persona:** estoquista sem venda; vendedora da empresa vizinha
- **Aceite:** Dado um produto da 98 · Quando consulta quem não vende · Então 403; quando consulta a 99 · Então 404
- **Teste:** `tests/Feature/Domain/Loja/OutraLojaTest.php`
- **Regressão que defende:** vazamento de estoque entre empresas
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-38 · comprou na A, devolve na B e troca na B com o vale
- **Persona:** cliente da rede, atendida por quem tem as duas lojas
- **Aceite:** Dado uma peça de 20,00 comprada na A · Quando devolve na B · Então a peça entra na B (11), a A segue em 9 e o vale é 20,00; levando outra na B com o vale, B volta a 10 e o vale zera. Quem só tem a B não acha a venda da A (404), como hoje
- **Teste:** `tests/Feature/Domain/Loja/OutraLojaTest.php`
- **Regressão que defende:** peça devolvida na loja errada ou vale que não vale na outra loja
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-40 · promoção de 25% vale no caixa e o preço volta sozinho
- **Persona:** vendedora
- **Aceite:** Dado uma peça de 80,00 com promoção de 25% cadastrada em Descontos e a regra `promocao_no_caixa` ligada · Quando a vendedora busca e vende 2 P e 1 M (sem promoção) · Então a P sai a 60,00, a venda soma 200,00, a linha guarda a promoção, devolver uma P credita 60,00 e, fora do período, a busca volta a 80,00
- **Teste:** `tests/Feature/Domain/Loja/PromocaoNoCaixaTest.php`
- **Regressão que defende:** promoção cadastrada que não mudava o preço no caixa React (P59)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-41 · com a regra desligada nada muda
- **Persona:** vendedora
- **Aceite:** Dado a mesma promoção e a regra desligada · Quando busca e vende · Então a resposta da busca é idêntica à de antes, a peça sai a 80,00 e a linha não guarda promoção
- **Teste:** `tests/Feature/Domain/Loja/PromocaoNoCaixaTest.php`
- **Regressão que defende:** loja em produção mudar de preço sem ter ligado a regra
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-42 · promoção em reais e centavos quebrados
- **Persona:** vendedora
- **Aceite:** Dado promoção de 15,00 em 80,00, de 15% em 79,90 e de 500,00 · Quando busca · Então 65,00, 67,92 e 0,00
- **Teste:** `tests/Feature/Domain/Loja/PromocaoNoCaixaTest.php`
- **Regressão que defende:** preço com mais de 2 casas ou negativo
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-43 · vale só a de maior prioridade, na loja e no período
- **Persona:** vendedora
- **Aceite:** Dado promoções de 10% (prioridade 1) e 25% (prioridade 5), mais uma futura, uma vencida e uma desativada de 50% · Quando busca na loja da promoção e na outra · Então 60,00 na loja dela e 80,00 na outra
- **Teste:** `tests/Feature/Domain/Loja/PromocaoNoCaixaTest.php`
- **Regressão que defende:** desconto acumulado, fora do período ou em loja errada (M24)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-44 · por marca, por categoria e pelas duas
- **Persona:** vendedora
- **Aceite:** Dado promoção de marca com categoria, só de categoria, só de marca e de uma peça escolhida · Quando a peça casa ou não com o cadastro · Então só a que casa com tudo que foi preenchido recebe o desconto
- **Teste:** `tests/Feature/Domain/Loja/PromocaoNoCaixaTest.php`
- **Regressão que defende:** peça sem marca ou de outra coleção entrando na promoção
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-45 · com tabela de preço e grupo de cliente
- **Persona:** vendedora
- **Aceite:** Dado atacado a 50,00 na P e promoção de 10% · Quando busca com a tabela, com a promoção presa a uma tabela e com cliente que tem grupo · Então 45,00 na P e 72,00 na M; fora da tabela da promoção, 80,00; cliente com grupo só entra se a promoção permite
- **Teste:** `tests/Feature/Domain/Loja/PromocaoNoCaixaTest.php`
- **Regressão que defende:** a tela escolher o preço da tabela e perder a promoção
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-46 · [T0] promoção e regra não chegam à empresa vizinha
- **Persona:** vendedora da loja vizinha
- **Aceite:** Dado a regra ligada na 98 e uma promoção da 98 apontando para a peça da 99 · Quando a 99 busca · Então segue 80,00 até ela ligar a regra e cadastrar a promoção dela
- **Teste:** `tests/Feature/Domain/Loja/PromocaoNoCaixaTest.php`
- **Regressão que defende:** preço de uma empresa mudando o da outra
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-47 · lista grande não faz uma consulta por peça
- **Persona:** vendedora
- **Aceite:** Dado 60 peças numa promoção de coleção · Quando busca todas · Então faz no máximo uma consulta a mais do que a busca de duas peças
- **Teste:** `tests/Feature/Domain/Loja/PromocaoNoCaixaTest.php`
- **Regressão que defende:** busca do caixa lenta com a promoção ligada
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-48 · a promoção da linha é a que o servidor confere
- **Persona:** dona da loja
- **Aceite:** Dado a promoção de 25% · Quando a venda chega com o id dela e preço cheio, preço digitado ou em outra loja · Então grava sem a promoção
- **Teste:** `tests/Feature/Domain/Loja/PromocaoNoCaixaTest.php`
- **Regressão que defende:** relatório de promoção contando venda que não foi da promoção
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-49 · com a trava de preço, o preço da promoção é o piso
- **Persona:** vendedora sem permissão de preço
- **Aceite:** Dado a trava de preço ligada e a promoção a 60,00 · Quando vende a 59,00, a 60,00 com 10% no item e a 60,00 · Então só a última grava
- **Teste:** `tests/Feature/Domain/Loja/PromocaoNoCaixaTest.php`
- **Regressão que defende:** trava recusando o preço da promoção, ou o id da promoção liberando qualquer desconto
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-50 · 50% no item passa do limite de 10% e é recusado
- **Persona:** vendedora com teto de 10%
- **Aceite:** Dado a regra `desconto_do_item_no_limite` ligada · Quando dá 50% numa peça de 80,00 · Então a venda é recusada e o estoque não muda; com 10% grava; com a regra desligada, os 50% gravam como antes
- **Teste:** `tests/Feature/Domain/Loja/LimiteDeDescontoNoItemTest.php`
- **Regressão que defende:** teto que só media o desconto do total (P16)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-51 · o limite soma item e total
- **Persona:** vendedora com teto de 10%
- **Aceite:** Dado uma peça de 80,00 · Quando dá 5% no item e 5% no total (7,80 = 9,75%) ou 5% e 6% (8,56 = 10,7%) · Então a primeira grava e a segunda não
- **Teste:** `tests/Feature/Domain/Loja/LimiteDeDescontoNoItemTest.php`
- **Regressão que defende:** desconto dividido em dois campos para fugir do limite
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-52 · a promoção da loja não gasta o limite da vendedora
- **Persona:** vendedora com teto de 10%
- **Aceite:** Dado a peça em promoção a 60,00 · Quando ela dá mais 10% ou mais 11% · Então 54,00 grava e 53,40 não; dizer que 50% é da promoção de 25% não passa
- **Teste:** `tests/Feature/Domain/Loja/LimiteDeDescontoNoItemTest.php`
- **Regressão que defende:** vendedora barrada por vender em promoção, ou promoção usada como disfarce
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-53 · desconto em reais: da linha na tela da venda, por peça na V3
- **Persona:** vendedora com teto de 10%
- **Aceite:** Dado 2 peças de 80,00 · Quando dá 16,00 ou 17,00 na linha pela tela da venda, ou 16,00 por peça na V3 · Então 16,00 (10%) grava, 17,00 não, e os 32,00 da V3 (20%) não
- **Teste:** `tests/Feature/Domain/Loja/LimiteDeDescontoNoItemTest.php`
- **Regressão que defende:** limite medido pela metade ou pelo dobro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-54 · sem teto vende com 50%, e a vendedora reabre sem mexer no desconto
- **Persona:** gerente e vendedora
- **Aceite:** Dado um orçamento com 50% dado pela gerente · Quando a vendedora salva com 60% ou mantendo os 50% · Então 60% é recusado e os 50% gravam
- **Teste:** `tests/Feature/Domain/Loja/LimiteDeDescontoNoItemTest.php`
- **Regressão que defende:** vendedora impedida de corrigir uma venda que a gerente já liberou
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-55 · a tela da venda recebe a tabela de cada loja
- **Persona:** vendedora de rede com varejo e atacado
- **Aceite:** Dado a loja B com a tabela Atacado · Quando abre a venda · Então recebe a tabela de cada loja só com a regra `tabela_por_loja` ligada, só das lojas e tabelas que ela pode usar, e a empresa vizinha não recebe
- **Teste:** `tests/Feature/Domain/Loja/TabelaPorLojaTest.php`
- **Regressão que defende:** tabela ou loja sem permissão vazando para a tela
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-56 · trocar a loja troca a tabela sem mexer no preço digitado
- **Persona:** vendedora
- **Aceite:** Dado 2 camisetas a 80,00 e 1 calça com 100,00 digitado na loja A (260,00) · Quando troca para a loja B, onde a camiseta é 60,00 · Então o total vira 220,00, a calça fica em 100,00, voltar desfaz e a peça sem preço na loja nova é avisada
- **Teste:** `tests/js/sells-tabela-por-loja.test.ts`
- **Regressão que defende:** venda da loja B com a tabela da loja A (M06)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente do vitest)

## UC-VLOJ-57 · a venda na loja B sai pela tabela dela
- **Persona:** vendedora
- **Aceite:** Dado a P a 60,00 no atacado da loja B · Quando vende 2 P e 1 M na loja B · Então grava 200,00, a tabela usada e baixa só a loja B
- **Teste:** `tests/Feature/Domain/Loja/TabelaPorLojaTest.php`
- **Regressão que defende:** preço ou estoque da loja errada
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-60 · planilha com 200 modelos e 5 tamanhos
- **Persona:** gerente que está começando
- **Aceite:** Dado uma planilha com 1000 variações · Quando importa num pedido só · Então cada uma tem código próprio, preço, custo e estoque certos (2.500 peças), em menos de 2 minutos
- **Teste:** `tests/Feature/Domain/Loja/GradeNaLojaTest.php`
- **Regressão que defende:** grade importada com preço ou estoque trocado de tamanho
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-61 · etiqueta pela compra: uma por peça recebida
- **Persona:** estoquista
- **Aceite:** Dado uma compra de 5 P, 10 M e 3 G · Quando abre as etiquetas por ela · Então vêm 18, com o código de cada tamanho, e a empresa vizinha não vê nada
- **Teste:** `tests/Feature/Domain/Loja/GradeNaLojaTest.php`
- **Regressão que defende:** etiqueta faltando ou sobrando na chegada da mercadoria
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-62 · etiqueta reimpressa depois de remarcar
- **Persona:** gerente
- **Aceite:** Dado uma peça de 79,90 remarcada em 30% · Quando reimprime 2 cópias dos 2 tamanhos · Então saem 4 etiquetas a 55,93, com o mesmo código
- **Teste:** `tests/Feature/Domain/Loja/GradeNaLojaTest.php`
- **Regressão que defende:** peça na arara com o preço velho
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-63 · a referência traz todos os tamanhos da peça
- **Persona:** vendedora com peça sem etiqueta
- **Aceite:** Dado uma peça com 3 tamanhos e códigos do fornecedor · Quando busca pela referência · Então vêm P, M e G dela e de mais nenhuma
- **Teste:** `tests/Feature/Domain/Loja/GradeNaLojaTest.php`
- **Regressão que defende:** peça sem etiqueta que não se acha no caixa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-64 · saldo de cada tamanho na loja da venda
- **Persona:** vendedora
- **Aceite:** Dado P 2, M 0 e azul 5 na loja A e 7, 3 e 0 na B · Quando busca em cada loja · Então vê os números daquela loja
- **Teste:** `tests/Feature/Domain/Loja/GradeNaLojaTest.php`
- **Regressão que defende:** prometer tamanho que só tem em outra loja
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-65 · perda, furto e avaria com motivo
- **Persona:** gerente
- **Aceite:** Dado 10 P · Quando ajusta 1 por furto, 2 por avaria e 1 por perda · Então sobram 6 e cada motivo aparece no detalhe e na lista; a vizinha recebe 404
- **Teste:** `tests/Feature/Domain/Loja/GradeNaLojaTest.php`
- **Regressão que defende:** quebra de estoque sem explicação
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-66 · condicional encerrada não aceita segundo acerto
- **Persona:** vendedora
- **Aceite:** Dado 3 peças levadas, 2 vendidas e 1 devolvida · Quando manda outro acerto · Então é recusado e seguem 1 venda de 160,00 e 3 peças na loja
- **Teste:** `tests/Feature/Domain/Loja/TrocaECondicionalTest.php`
- **Regressão que defende:** venda em dobro da mesma condicional (P31)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-67 · a última peça em condicional não vende no balcão
- **Persona:** vendedora
- **Aceite:** Dado a única M fora em condicional e venda sem estoque desligada · Quando tenta vender · Então é recusada, e volta a vender quando a peça volta
- **Teste:** `tests/Feature/Domain/Loja/TrocaECondicionalTest.php`
- **Regressão que defende:** vender a peça que está na casa da cliente (P32)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-68 · troca de tamanho pelo mesmo preço
- **Persona:** cliente que errou o tamanho
- **Aceite:** Dado um M de 80,00 pago · Quando devolve por vale e leva o P de 80,00 só com o vale · Então a venda nova fica paga, o saldo da cliente zera e o estoque fica P 4 e M 5
- **Teste:** `tests/Feature/Domain/Loja/TrocaECondicionalTest.php`
- **Regressão que defende:** cliente pagando diferença ou ficando com sobra na troca simples (P44)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-69 · A troca credita o que a cliente pagou na peça com desconto `[V0]`
- **Persona:** a vendedora trocando uma peça comprada com desconto na linha.
- **Aceite:** Dado uma peça de 80,00 vendida por 60,00 (25% ou R$ 20,00 na linha) · Quando ela volta como vale, com a chave `troca_pelo_valor_pago` ligada · Então o vale é de 60,00. Em duas peças com R$ 20,00 na linha, pagou 140,00: cada uma volta por 70,00. Venda gravada com o preço já líquido credita certo com ou sem a chave.
- **Teste:** `tests/Feature/Domain/Loja/TrocaECondicionalTest.php`
- **Regressão que defende:** devolver mais do que a cliente pagou.
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `domain-pest`)

## UC-VLOJ-70 · tamanho novo em peça que já vendeu
- **Persona:** gerente
- **Aceite:** Dado P e M com venda de 3 M · Quando acrescenta GG a 90,00 pela edição · Então saldo, código, preço e venda dos outros não mudam, e o GG aparece no caixa com saldo zero
- **Teste:** `tests/Feature/Domain/Loja/GradeNaLojaTest.php`
- **Regressão que defende:** acrescentar tamanho e perder o saldo dos outros (P02)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-71 · foto de cada cor
- **Persona:** gerente
- **Aceite:** Dado um cadastro com 2 fotos no Preto e 1 no Azul · Quando abre o detalhe · Então cada foto está na cor certa e o Verde não tem nenhuma
- **Teste:** `tests/Feature/Domain/Loja/GradeNaLojaTest.php`
- **Regressão que defende:** foto na cor errada (M37)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-72 · compra do site devolvida na loja
- **Persona:** cliente do marketplace
- **Aceite:** Dado um pedido pago de 2 M que virou venda · Quando devolve 1 na loja · Então o M volta (3 → 4), abate 80,00 do que o canal deve, não aceita devolver mais do que veio, e a vizinha recebe 404
- **Teste:** `tests/Feature/Domain/Loja/TrocaECondicionalTest.php`
- **Regressão que defende:** peça do site devolvida que some do estoque (M35)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-73 · curva de compra de uma loja só
- **Persona:** compradora da rede
- **Aceite:** Dado vendas diferentes nas lojas A e B · Quando pede 20 peças para a A, para a B e sem escolher · Então 12/4/4, 0/8/12 e 6/6/8; loja de outra empresa ou sem permissão é recusada
- **Teste:** `tests/Feature/Domain/Loja/GradeNaLojaTest.php`
- **Regressão que defende:** comprar para uma loja pela venda da outra (M15)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-74 · Sem a chave, ou sem conta que feche, o crédito não muda `[V0]`
- **Persona:** a loja que não ligou a regra, ou uma venda antiga com total que nenhuma conta explica.
- **Aceite:** Dado a chave desligada · Quando a peça de 80,00 vendida por 60,00 volta · Então o vale segue 80,00, como hoje. Ligada, a venda cujo total não fecha com nenhuma leitura do desconto também segue o preço gravado.
- **Teste:** `tests/Feature/Domain/Loja/TrocaECondicionalTest.php`
- **Regressão que defende:** crédito mudar sem a loja pedir, ou por palpite.
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `domain-pest`)
