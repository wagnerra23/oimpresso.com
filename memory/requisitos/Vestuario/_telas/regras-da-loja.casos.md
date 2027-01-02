---
id: requisitos-vestuario-telas-regras-da-loja-casos
casos: Regras de loja (crediário, promoção no caixa, estoque entre lojas, troca) · serviços em app/Services/Loja e as rotas de sempre da venda, compra, transferência e devolução
irmaos: ../SPEC.md
tecnica: Caso de uso = narrativa de quem usa a loja + critério de aceite verificável (Dado/Quando/Então)
por_que: os casos da loja de roupa mexem em dinheiro e em estoque; cada um tem de estar provado e o que muda o dia a dia só vale para a empresa que ligou.
owner: wagner
last_run: "2026-12-28"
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
- **Aceite:** Dado a chave `limite_de_credito` ligada e uma cliente sem limite · Quando a gerente digita limite 500 e prazo 45 na aba Comercial da ficha · Então ficam gravados 500,00 e 45 dias, e apagar o campo tira o limite e o prazo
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
- **Aceite:** Dado a chave `limite_de_credito` ligada, limite 200 e uma venda de 160 a prazo · Quando a loja recebe 60 e depois 100 pelo Financeiro · Então a venda de 100, recusada antes, passa; e a que levaria a dívida a 201 é recusada
- **Teste:** `tests/Feature/Domain/Loja/LimiteDeCreditoTest.php`
- **Regressão que defende:** o limite só olhava o pagamento feito na venda, e a cliente que quitou seguia bloqueada
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-05 · a peça devolvida libera o limite; a devolução paga em dinheiro, não
- **Persona:** vendedora no caixa
- **Aceite:** Dado a chave `limite_de_credito` ligada, limite 200 e uma venda de 180 a prazo devolvida · Quando a loja não pagou nada de volta · Então a cliente pode comprar 200; quando levou os 180 em dinheiro, segue devendo 180 e só pode mais 20
- **Teste:** `tests/Feature/Domain/Loja/LimiteDeCreditoTest.php`
- **Regressão que defende:** devolução ignorada no limite, ou contada mesmo quando o dinheiro já saiu
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-06 · pagamento na venda e recebimento no Financeiro não contam em dobro, e a vizinha não entra
- **Persona:** vendedora no caixa
- **Aceite:** Dado a chave `limite_de_credito` ligada, limite 200 e venda de 200 · Quando entram 50 na venda (espelhados no Financeiro) e 30 no Financeiro · Então deve 120: passa mais 80 e não passa 81; título da vizinha com os mesmos números não muda a conta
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
- **Aceite:** Dado a chave `crediario` ligada e duas vendas de 100 · Quando recebe 150 em "receber a dívida" · Então a 1ª fica paga, a 2ª fica com 50 em aberto também no Financeiro, e entram 150 no caixa uma vez só
- **Teste:** `tests/Feature/Domain/Loja/ReceberDividaDoClienteTest.php`
- **Regressão que defende:** o Financeiro seguir cobrando 100 de quem já pagou 50
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-11 · o que o Financeiro já recebeu não é cobrado de novo; a sobra vira saldo da cliente
- **Persona:** quem recebe no balcão
- **Aceite:** Dado a chave `crediario` ligada e uma venda de 160 com 60 recebidos no Financeiro · Quando recebe 130 · Então 100 quitam a venda e 30 viram saldo da cliente
- **Teste:** `tests/Feature/Domain/Loja/ReceberDividaDoClienteTest.php`
- **Regressão que defende:** os 130 irem inteiros para a venda, a cliente pagar 190 por 160 e continuar devendo na tela
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-12 · a ordem é pelo vencimento, parcela a parcela, e a vizinha não é tocada
- **Persona:** quem recebe no balcão
- **Aceite:** Dado a chave `crediario` ligada, uma venda antiga que vence depois e uma nova que vence antes · Quando recebe 100 · Então quita a que vence antes; com venda parcelada, as parcelas entram na fila cada uma pela sua data
- **Teste:** `tests/Feature/Domain/Loja/ReceberDividaDoClienteTest.php`
- **Regressão que defende:** pagar o que ainda não venceu e deixar parcela atrasada
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-13 · [T0] venda paga e reembolsada não paga comissão, com e sem a chave
- **Persona:** gerente que fecha a comissão
- **Aceite:** Dado comissão de 5% sobre o recebido e uma venda de 100 paga e reembolsada · Quando a comissão é calculada · Então a base é 0 em toda empresa, e a chave `comissao_desconta_devolucao` não desconta de novo; o desconto cai no mês em que o dinheiro voltou; a tela e o app dão o mesmo número
- **Teste:** `tests/Feature/Domain/Loja/ComissaoDescontaDevolucaoTest.php`
- **Regressão que defende:** pagar comissão de venda desfeita
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-14 · vale-troca também sai da base, e a parcela a pagar só quando é paga
- **Persona:** gerente que fecha a comissão
- **Aceite:** Dado uma venda de 100 devolvida por vale, e o vale gasto em outra peça de 100 · Quando a chave está ligada · Então a base é 100, e não 200; com a chave, a devolução com parcela a pagar só desconta no dia em que o Financeiro paga; sem ela, no dia da devolução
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
- **Aceite:** Dado a chave `conferir_loja_ao_gravar` ligada, 150,00 na A e 30,00 na B · Quando ela abre a Caixa · Então vê 150,00, 2 vendas, dinheiro 110,00 e cartão 40,00; a dona vê 180,00 ou escolhe uma loja; loja fora da permissão, de outra empresa ou inexistente responde 404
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

## UC-VLOJ-100 · condicional nasce desligada e liga sozinha, sem abrir a consignação
- **Persona:** dono da loja
- **Aceite:** Dado a chave `condicional` ligada e a consignação desligada · Quando abre Vendas › Condicionais · Então a tela abre, o menu mostra só Condicionais e a consignação segue 404; desligada, tudo responde 404 e a consignação não recebe nada novo; o número da chave é o prazo sugerido (sem número, 3 dias)
- **Teste:** `tests/Feature/Domain/Loja/CondicionalTest.php`
- **Regressão que defende:** função nova aparecendo em quem não ligou
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-101 · a saída registra cliente, vendedora e prazo, e tira as peças da loja
- **Persona:** vendedora
- **Aceite:** Dado 5 P e 5 M a 80,00 · Quando o cliente leva 3 P e 1 M · Então nasce a CD, sobram 2 P e 4 M, 320,00 ficam fora e nada fica a receber; vendedora de outra empresa é recusada
- **Teste:** `tests/Feature/Domain/Loja/CondicionalTest.php`
- **Regressão que defende:** peça na rua sem registro de quem levou e até quando
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-102 · sem saldo não sai, e a peça fora não vende no balcão
- **Persona:** vendedora
- **Aceite:** Dado 5 P · Quando pede 6 · Então é recusado, mesmo na loja que vende sem estoque; com as 5 fora, a venda no balcão é recusada
- **Teste:** `tests/Feature/Domain/Loja/CondicionalTest.php`
- **Regressão que defende:** a mesma peça prometida a duas pessoas
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-103 · sem prazo, prazo no passado ou consumidor final: recusado
- **Persona:** vendedora
- **Aceite:** Dado a saída sem prazo, com prazo de ontem, para o consumidor final ou para cliente de outra empresa · Quando registra · Então é recusada, com texto de cliente, e o estoque não muda
- **Teste:** `tests/Feature/Domain/Loja/CondicionalTest.php`
- **Regressão que defende:** condicional que nunca vence ou sem dono
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-104 · o limite de crédito conta o que deve, o que está fora e o que vai levar
- **Persona:** vendedora
- **Aceite:** Dado limite 300,00 e dívida 80,00 · Quando leva 160,00 · Então sai; quando tenta mais 80,00 (320,00) · Então é recusado com os três valores
- **Teste:** `tests/Feature/Domain/Loja/CondicionalTest.php`
- **Regressão que defende:** limite furado pela condicional
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-105 · cliente com parcela vencida não leva; o administrador libera
- **Persona:** vendedora e administrador
- **Aceite:** Dado `bloqueio_por_atraso` de 10 dias e 80,00 vencidos há 40 · Quando a vendedora registra a saída · Então é recusada; o administrador consegue
- **Teste:** `tests/Feature/Domain/Loja/CondicionalTest.php`
- **Regressão que defende:** mais mercadoria na mão de quem já não paga
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-106 · volta parte e o resto vira venda
- **Persona:** vendedora
- **Aceite:** Dado 3 P e 1 M fora a 80,00 · Quando voltam 1 P e o M em dois acertos · Então nasce uma venda de 160,00 paga, pelo preço da saída, com a comissão de quem atendeu; loja com 3 P e 5 M; a condicional encerra e os dois acertos ficam no histórico
- **Teste:** `tests/Feature/Domain/Loja/CondicionalTest.php`
- **Regressão que defende:** peça que ficou com o cliente sem virar venda
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-107 · não acerta mais do que o cliente levou
- **Persona:** vendedora
- **Aceite:** Dado 2 P fora · Quando acerta 3 · Então é recusado; depois de encerrada, outro acerto também é
- **Teste:** `tests/Feature/Domain/Loja/CondicionalTest.php`
- **Regressão que defende:** venda ou estoque a mais
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-108 · o mesmo envio repetido não gera duas vendas nem duas saídas
- **Persona:** vendedora com internet ruim
- **Aceite:** Dado o acerto parcial de 1 P · Quando a mesma requisição chega duas vezes · Então há uma venda de 80,00; com a mesma chave e outro conteúdo, é recusado; outro acerto igual, com outra chave, vale
- **Teste:** `tests/Feature/Domain/Loja/CondicionalTest.php`
- **Regressão que defende:** venda em dobro por clique duplo ou rede que caiu
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-109 · comprovante para assinar em A4 e 80 mm
- **Persona:** cliente
- **Aceite:** Dado a condicional de 320,00 · Quando imprime · Então saem as peças, tamanho/cor, valores, prazo e linha de assinatura, com o texto digitado escapado; sem permissão de ver venda, 403
- **Teste:** `tests/Feature/Domain/Loja/CondicionalTest.php`
- **Regressão que defende:** peça que o cliente nega ter levado
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-110 · vencidas com filtro, contador e lembrete pronto
- **Persona:** gerente
- **Aceite:** Dado três abertas, duas vencidas · Quando abre Vencidas · Então vê 2, a mais antiga primeiro, e o texto do lembrete com as peças que faltam; nada é enviado; acertada, sai da lista
- **Teste:** `tests/Feature/Domain/Loja/CondicionalTest.php`
- **Regressão que defende:** peça esquecida na casa do cliente, ou mensagem enviada sem ninguém pedir
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-111 · [T0] não se mistura com a consignação nem com a vizinha
- **Persona:** duas empresas
- **Aceite:** Dado uma CD na 98 · Quando a consignação ou a 99 tenta ver, acertar, imprimir ou cancelar · Então 404 e nada muda
- **Teste:** `tests/Feature/Domain/Loja/CondicionalTest.php`
- **Regressão que defende:** condicional de uma loja aparecendo em outra
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-112 · o ajuste e a venda da condicional não se excluem por fora
- **Persona:** gerente
- **Aceite:** Dado a CD aberta · Quando tenta excluir o ajuste ou a venda pelas telas deles · Então é recusado com "condicional" no texto; cancelar o acerto e a CD devolve as 5 peças
- **Teste:** `tests/Feature/Domain/Loja/CondicionalTest.php`
- **Regressão que defende:** estoque em dois lugares e mensagem que fala em revendedor
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-113 · preço da promoção, e nada abaixo do que a vendedora pode
- **Persona:** vendedora
- **Aceite:** Dado P com 25% e limite de 10% · Quando leva a P · Então sai a 60,00; a M sai a 72,00 e é recusada a 40,00
- **Teste:** `tests/Feature/Domain/Loja/CondicionalTest.php`
- **Regressão que defende:** condicional como atalho para dar desconto proibido
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-114 · o que ficou, vendido a prazo, passa pela porta de crédito
- **Persona:** vendedora
- **Aceite:** Dado limite que caiu para 200,00 · Quando 240,00 ficam a prazo · Então é recusado e nada muda; com 160,00 passa; à vista passa sempre
- **Teste:** `tests/Feature/Domain/Loja/CondicionalTest.php`
- **Regressão que defende:** crediário acima do limite pelo acerto
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-115 · a condicional na tela
- **Persona:** vendedora
- **Aceite:** Dado o acerto · Quando marca o que voltou e clica em "O que não voltou vira venda" · Então o resto é preenchido e o envio leva a chave; sem rede, o reenvio leva a mesma; o leitor inclui a peça na saída; a consignação fica com os textos e campos de antes
- **Teste:** `tests/js/condicional-da-loja.test.tsx`
- **Regressão que defende:** peça sem marcar virando venda, ou texto de revendedor na loja
- **Status: ⬜** (contrato nasce neste PR; veredito pendente do Vitest do ci.yml)

## UC-VLOJ-116 · contagem nasce desligada e só abre para quem conta ou aprova
- **Persona:** dono da loja
- **Aceite:** Dado a chave `contagem_de_estoque` · Quando desligada · Então 404 e sem menu; ligada, só abre com `estoque.contar` ou `estoque.aprovar_contagem`
- **Teste:** `tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php`
- **Regressão que defende:** tela que mexe no estoque aberta a qualquer um
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-117 · o leitor soma e a leitura reenviada não soma de novo
- **Persona:** quem conta
- **Aceite:** Dado a P lida · Quando a mesma leitura chega duas vezes · Então conta uma; quantidade em lote soma; o número errado se corrige; código desconhecido é recusado; o saldo não muda
- **Teste:** `tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php`
- **Regressão que defende:** contagem inflada pela rede
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-118 · contagem por categoria, marca ou coleção
- **Persona:** quem conta
- **Aceite:** Dado a contagem de um setor · Quando lê peça de fora · Então é recusada, e só as peças do setor aparecem como faltando
- **Teste:** `tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php`
- **Regressão que defende:** ter de contar a loja inteira
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-119 · conta com a loja aberta
- **Persona:** quem conta
- **Aceite:** Dado P contada com 3 de 5 · Quando vende 1 depois e a contagem é aprovada · Então fica 5 − 1 − 2 = 2
- **Teste:** `tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php`
- **Regressão que defende:** venda feita durante a contagem virando falta
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-120 · só a diferença aprovada mexe no saldo, uma vez
- **Persona:** gerente
- **Aceite:** Dado P 3 de 5 e M 6 de 5 · Quando aprova · Então P 3 e M 6, falta 20,00 e sobra 10,00, os lotes fecham com o saldo, e aprovar de novo é recusado
- **Teste:** `tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php`
- **Regressão que defende:** ajuste em dobro ou sem conferência
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-121 · quem contou não aprova
- **Persona:** gerente que também contou
- **Aceite:** Dado que leu uma peça, mesmo corrigida depois por outra pessoa · Quando aprova · Então é recusado com o motivo; o administrador consegue
- **Teste:** `tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php`
- **Regressão que defende:** a mesma pessoa conta errado e acerta o estoque
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-122 · quem só conta não vê o saldo nem a diferença
- **Persona:** quem conta
- **Aceite:** Dado a contagem aberta ou fechada · Quando quem só conta abre · Então o servidor não manda saldo, diferença nem custo, e reabrir ou cancelar a fechada dá 403; o custo só vai a quem tem permissão
- **Teste:** `tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php`
- **Regressão que defende:** contar para "dar certo"
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-123 · peça que ninguém leu aparece e só vira zero com confirmação
- **Persona:** quem conta
- **Aceite:** Dado P lida e M não · Quando confirma "contar como zero", fecha e aprova · Então P 5 e M 0; contagem vazia não fecha
- **Teste:** `tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php`
- **Regressão que defende:** peça furtada que nunca aparece como falta
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-124 · mandar contar de novo congela o saldo da hora
- **Persona:** gerente
- **Aceite:** Dado a P com falta · Quando manda recontar, vende uma e acham 4 · Então não há falta e o saldo fica 4
- **Teste:** `tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php`
- **Regressão que defende:** recontagem comparada com o saldo antigo
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-125 · uma aberta por loja, e a mesma falta não sai duas vezes
- **Persona:** gerente
- **Aceite:** Dado duas contagens fechadas que viram a mesma falta · Quando aprova a segunda · Então é recusada, com o número da primeira; cancelar não mexe no saldo
- **Teste:** `tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php`
- **Regressão que defende:** falta tirada em dobro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-126 · sugestão do dia
- **Persona:** quem conta
- **Aceite:** Dado P 800,00, M 160,00 e outra 40,00 em 90 dias · Quando abre a sugestão · Então vem só a P (80% do faturamento da loja); venda antiga e de outra loja não contam; contada, não repete por 7 dias
- **Teste:** `tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php`
- **Regressão que defende:** contar o que não vende e deixar de contar o que vende
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-127 · [T0] contagem de outra empresa ou loja
- **Persona:** duas empresas e duas lojas
- **Aceite:** Dado uma contagem na loja A · Quando a 99 ou quem só tem a loja B tenta ver, ler, fechar ou aprovar · Então 404 e nada muda
- **Teste:** `tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php`
- **Regressão que defende:** ajuste na loja errada
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-128 · falta maior que o saldo de agora é recusada inteira
- **Persona:** gerente
- **Aceite:** Dado falta de 4 e 3 vendidas depois · Quando aprova · Então é recusado com o que fazer, e nem a sobra da outra peça entra
- **Teste:** `tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php`
- **Regressão que defende:** saldo negativo ou ajuste pela metade
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-129 · a contagem na tela
- **Persona:** quem conta e quem aprova
- **Aceite:** Dado o leitor · Quando lê · Então soma e o foco volta ao campo; sem rede a leitura fica guardada e fechar espera; quem aprova vê −2 e +1, manda recontar só o marcado e confirma antes de aprovar
- **Teste:** `tests/js/contagem-de-estoque.test.tsx`
- **Regressão que defende:** leitura perdida ou estoque mudado sem confirmar
- **Status: ⬜** (contrato nasce neste PR; veredito pendente do Vitest do ci.yml)

## UC-VLOJ-130 · 100,00 com 10,00 de entrada em 4 vira quatro títulos de 22,50
- **Persona:** vendedora no caixa
- **Aceite:** Dado a chave `crediario` ligada e uma venda de 100,00 com 10,00 pagos na hora · Quando vende em 4 parcelas · Então nascem quatro títulos de 22,50, um por mês, que somados à entrada dão os 100,00
- **Teste:** `tests/Feature/Domain/Loja/CrediarioNoBalcaoTest.php` · `tests/js/crediario-no-balcao.test.tsx`
- **Regressão que defende:** a venda a prazo do balcão virar um título só
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-131 · 100,00 em 3 fecha o centavo na última
- **Persona:** vendedora no caixa
- **Aceite:** Dado uma venda de 100,00 a prazo · Quando divide em 3 · Então as parcelas são 33,33, 33,33 e 33,34; plano que não soma o que falta recusa a venda inteira, sem gravar nada
- **Teste:** `tests/Feature/Domain/Loja/CrediarioNoBalcaoTest.php` · `tests/js/crediario-no-balcao.test.tsx`
- **Regressão que defende:** centavo perdido na divisão ou venda gravada com parcelas que não fecham
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-132 · chave desligada: a venda é a de antes
- **Persona:** vendedora no caixa
- **Aceite:** Dado a chave `crediario` desligada · Quando a venda chega com um pedido de parcelas · Então ele é ignorado, nasce um título só e a tela não recebe a seção
- **Teste:** `tests/Feature/Domain/Loja/CrediarioNoBalcaoTest.php` · `tests/js/crediario-no-balcao.test.tsx`
- **Regressão que defende:** função nova aparecendo em empresa que não pediu
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-133 · carnê e promissória impressos da venda
- **Persona:** vendedora no caixa
- **Aceite:** Dado uma venda em parcelas · Quando imprime · Então o carnê traz uma folha por parcela com vencimento e valor, e a promissória traz o total, com a multa e os juros da loja
- **Teste:** `tests/Feature/Domain/Loja/CrediarioNoBalcaoTest.php`
- **Regressão que defende:** papel entregue à cliente diferente do que foi gravado
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-134 · parte da 2ª parcela no Financeiro e depois pagamento na venda
- **Persona:** quem cuida do financeiro da loja
- **Aceite:** Dado 120,00 em 3 × 40,00 com 10,00 da 2ª recebidos no Financeiro · Quando a cliente paga 50,00 pela venda · Então falta 60,00 no Financeiro e na venda, contado uma vez só
- **Teste:** `tests/Feature/Domain/Loja/CrediarioNoBalcaoTest.php`
- **Regressão que defende:** dívida em aberto de 70,00 quando a cliente deve 60,00
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-135 · parte da 1ª parcela no Financeiro e o resto dela na venda
- **Persona:** quem cuida do financeiro da loja
- **Aceite:** Dado 3 × 40,00 com parte da 1ª recebida no Financeiro · Quando o resto da 1ª é pago na venda · Então a 1ª fica quitada e sobram as outras duas, 80,00
- **Teste:** `tests/Feature/Domain/Loja/CrediarioNoBalcaoTest.php`
- **Regressão que defende:** cobrar de novo 10,00 de parcela já paga
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-136 · quem pode comprar na ficha guarda só os 4 últimos dígitos
- **Persona:** vendedora no caixa
- **Aceite:** Dado a ficha da cliente · Quando inclui nome, parentesco e os 4 últimos dígitos do documento · Então a pessoa entra na lista; o documento inteiro é recusado e nada é gravado
- **Teste:** `tests/Feature/Domain/Loja/AutorizadosNaFichaTest.php` · `tests/js/crediario-no-balcao.test.tsx`
- **Regressão que defende:** documento completo de terceiro guardado no sistema
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-137 · a venda guarda quem retirou
- **Persona:** vendedora no caixa
- **Aceite:** Dado uma pessoa autorizada na ficha · Quando a venda a prazo é feita com ela retirando · Então o nome aparece no carnê e na venda, mesmo depois de ela sair da ficha
- **Teste:** `tests/Feature/Domain/Loja/AutorizadosNaFichaTest.php` · `tests/js/crediario-no-balcao.test.tsx`
- **Regressão que defende:** não saber quem levou a peça quando a cliente contesta
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-138 · [T0] autorizados: chave desligada e empresa vizinha
- **Persona:** vendedora no caixa
- **Aceite:** Dado a chave desligada, ou outra empresa · Quando tenta ver ou mudar os autorizados · Então não vê nem grava
- **Teste:** `tests/Feature/Domain/Loja/AutorizadosNaFichaTest.php`
- **Regressão que defende:** pessoa autorizada de uma loja visível em outra
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-139 · receber 110,00 de um título de 100,00 vencido
- **Persona:** quem cuida do financeiro da loja
- **Aceite:** Dado 2% de multa, 8% de juros ao mês e um título de 100,00 vencido há 30 dias · Quando recebe 110,00 · Então o título baixa 100,00, a baixa guarda 2,00 de multa e 8,00 de juros, e o Recebido sobe 110,00
- **Teste:** `tests/Feature/Domain/Loja/JurosEMultaNoBalcaoTest.php` · `tests/js/financeiro-juros-e-multa.test.tsx`
- **Regressão que defende:** os 10,00 a mais sumirem do Financeiro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-140 · juros com a chave desligada
- **Persona:** quem cuida do financeiro da loja
- **Aceite:** Dado a chave `juros_no_crediario` desligada · Quando recebe um título vencido · Então grava como antes, sem acréscimo, e a tela não recebe nada novo
- **Teste:** `tests/Feature/Domain/Loja/JurosEMultaNoBalcaoTest.php` · `tests/js/financeiro-juros-e-multa.test.tsx`
- **Regressão que defende:** loja que não cobra juros passar a cobrar
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-141 · percentual com 2 casas e valor acima do devido recusado
- **Persona:** quem cuida do financeiro da loja
- **Aceite:** Dado 2% de multa e 1,99% ao mês em 250,00 há 11 dias (256,82) · Quando informa mais do que isso · Então a baixa é recusada com a conta na mensagem; o valor não é cortado
- **Teste:** `tests/Feature/Domain/Loja/JurosEMultaNoBalcaoTest.php` · `tests/js/financeiro-juros-e-multa.test.tsx`
- **Regressão que defende:** 1,99% virar 1% ou 2%, ou dinheiro recebido gravado a menor
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-142 · recebimento em partes com multa e juros
- **Persona:** quem cuida do financeiro da loja
- **Aceite:** Dado um título vencido com acréscimo · Quando recebe uma parte · Então ela paga primeiro multa e juros, depois a parcela, e o resto não paga multa de novo
- **Teste:** `tests/Feature/Domain/Loja/JurosEMultaNoBalcaoTest.php` · `tests/js/financeiro-juros-e-multa.test.tsx`
- **Regressão que defende:** multa cobrada duas vezes da mesma parcela
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-143 · dispensar multa e juros só com permissão
- **Persona:** quem cuida do financeiro da loja
- **Aceite:** Dado quem tem, ou não, a permissão de dispensar · Quando dispensa o acréscimo · Então sem permissão é recusado; com ela recebe 100,00 e a baixa guarda quanto foi dispensado
- **Teste:** `tests/Feature/Domain/Loja/JurosEMultaNoBalcaoTest.php` · `tests/js/financeiro-juros-e-multa.test.tsx`
- **Regressão que defende:** perdão de juros sem rastro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-144 · lote e gaveta da venda com parcela vencida
- **Persona:** quem cuida do financeiro da loja
- **Aceite:** Dado títulos marcados e um deles vencido com acréscimo · Quando recebe em lote · Então a vencida fica de fora com aviso; a gaveta da venda propõe o valor com multa e juros
- **Teste:** `tests/Feature/Domain/Loja/JurosEMultaNoBalcaoTest.php`
- **Regressão que defende:** lote baixar vencida sem multa sem ninguém notar
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-145 · compra de 100,00 em 30/60/90
- **Persona:** compradora da loja
- **Aceite:** Dado a chave `parcelas_na_compra` ligada · Quando lança a compra em 30/60/90 · Então nascem três contas a pagar de 33,33, 33,33 e 33,34; plano que não fecha recusa a compra
- **Teste:** `tests/Feature/Domain/Loja/CompraEmParcelasTest.php` · `tests/js/compra-em-parcelas.test.tsx`
- **Regressão que defende:** compra parcelada aparecer inteira num vencimento só
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-146 · compra com a chave desligada
- **Persona:** compradora da loja
- **Aceite:** Dado a chave desligada · Quando lança uma compra a prazo · Então nasce uma conta a pagar só e a tela não recebe a seção
- **Teste:** `tests/Feature/Domain/Loja/CompraEmParcelasTest.php` · `tests/js/compra-em-parcelas.test.tsx`
- **Regressão que defende:** compra de quem não ligou mudar de comportamento
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-147 · editar a compra sem parcela paga
- **Persona:** compradora da loja
- **Aceite:** Dado 3 contas em aberto · Quando o total passa a 130,00, o plano muda ou as parcelas são tiradas · Então as contas são refeitas (43,33, 43,33 e 43,34 nas mesmas datas) e somam o total
- **Teste:** `tests/Feature/Domain/Loja/CompraEmParcelasTest.php` · `tests/js/compra-em-parcelas.test.tsx`
- **Regressão que defende:** contas a pagar com a soma antiga depois da edição
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-148 · editar a compra com parcela paga
- **Persona:** compradora da loja
- **Aceite:** Dado uma parcela já paga · Quando tenta mudar o plano ou o total · Então é recusado dizendo por quê; o resto da compra ainda pode ser corrigido
- **Teste:** `tests/Feature/Domain/Loja/CompraEmParcelasTest.php` · `tests/js/compra-em-parcelas.test.tsx`
- **Regressão que defende:** refazer o plano por cima de pagamento feito
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-149 · devolução ao fornecedor em compra parcelada
- **Persona:** compradora da loja
- **Aceite:** Dado uma compra em parcelas · Quando a devolução é agrupada com a 1ª parcela · Então o abatimento cai só nela e as outras não mudam
- **Teste:** `tests/Feature/Domain/Loja/CompraEmParcelasTest.php`
- **Regressão que defende:** crédito do fornecedor abatido em dobro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-150 · desfazer um recebimento pelo computador
- **Persona:** quem cuida do financeiro da loja
- **Aceite:** Dado a chave `crediario` ligada e um título recebido por engano · Quando desfaz com o motivo · Então ele volta a receber, a venda volta a dever e a baixa original continua no histórico
- **Teste:** `tests/Feature/Domain/Loja/EstornoPeloComputadorTest.php` · `tests/js/financeiro-estornar-e-renegociar.test.tsx`
- **Regressão que defende:** só conseguir desfazer pelo celular, ou apagar o rastro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-151 · desfazer recebimento com multa e juros
- **Persona:** quem cuida do financeiro da loja
- **Aceite:** Dado 110,00 recebidos (100,00 + 10,00) · Quando desfaz · Então saem os 110,00 do Recebido
- **Teste:** `tests/Feature/Domain/Loja/EstornoPeloComputadorTest.php`
- **Regressão que defende:** 10,00 de juros continuarem como recebidos
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-152 · desfazer uma parte recebida
- **Persona:** quem cuida do financeiro da loja
- **Aceite:** Dado uma parcela recebida em partes · Quando desfaz a última · Então só aquele pedaço volta a dever, somado à parcela de onde saiu, e a multa dela volta a valer
- **Teste:** `tests/Feature/Domain/Loja/EstornoPeloComputadorTest.php`
- **Regressão que defende:** parcela atrasada sem multa depois do estorno
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-153 · [T0] quando não se desfaz por aqui
- **Persona:** quem cuida do financeiro da loja
- **Aceite:** Dado quem não tem permissão, um título de outra empresa, um pago na própria venda ou um já agrupado · Quando tenta desfazer · Então é recusado e nada muda
- **Teste:** `tests/Feature/Domain/Loja/EstornoPeloComputadorTest.php` · `tests/js/financeiro-estornar-e-renegociar.test.tsx`
- **Regressão que defende:** estorno por quem não pode ou em dobro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-154 · renegociar com acréscimo e entrada
- **Persona:** quem cuida do financeiro da loja
- **Aceite:** Dado parcelas vencidas que somam 120,00 · Quando renegocia com 10,00 de juros e 30,00 de entrada em 3 · Então as novas somam 100,00 (120 + 10 − 30) e a composição fica guardada
- **Teste:** `tests/Feature/Domain/Loja/RenegociarParcelasTest.php` · `tests/js/financeiro-estornar-e-renegociar.test.tsx`
- **Regressão que defende:** acordo que não bate com a dívida antiga
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-155 · renegociar com desconto
- **Persona:** quem cuida do financeiro da loja
- **Aceite:** Dado 120,00 em aberto · Quando dá 20,00 de desconto em 2 vezes · Então ficam 2 × 50,00 e as vendas só aparecem pagas quando o acordo inteiro é recebido
- **Teste:** `tests/Feature/Domain/Loja/RenegociarParcelasTest.php`
- **Regressão que defende:** venda paga antes de o dinheiro entrar
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-156 · desfazer o acordo
- **Persona:** quem cuida do financeiro da loja
- **Aceite:** Dado um acordo · Quando desfaz · Então sem nada pago, tudo volta ao que era; com parcela paga, é recusado
- **Teste:** `tests/Feature/Domain/Loja/RenegociarParcelasTest.php` · `tests/js/financeiro-estornar-e-renegociar.test.tsx`
- **Regressão que defende:** desfazer acordo e perder o pagamento feito
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-157 · acordo renegociado de novo
- **Persona:** quem cuida do financeiro da loja
- **Aceite:** Dado um acordo que foi renegociado outra vez · Quando a cliente paga · Então a venda só fica paga quando a última parcela do último acordo é paga
- **Teste:** `tests/Feature/Domain/Loja/RenegociarParcelasTest.php`
- **Regressão que defende:** venda dada como paga no meio do caminho
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-158 · [T0] recusas da renegociação
- **Persona:** quem cuida do financeiro da loja
- **Aceite:** Dado desconto sem permissão, conta que não fecha, clientes diferentes, chave desligada ou empresa vizinha · Quando tenta renegociar · Então é recusado e as parcelas ficam como estavam
- **Teste:** `tests/Feature/Domain/Loja/RenegociarParcelasTest.php` · `tests/js/financeiro-estornar-e-renegociar.test.tsx`
- **Regressão que defende:** acordo misturando dívida de duas clientes ou de duas empresas
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-160 · coleção e estação no cadastro e na edição
- **Persona:** gerente que cadastra a coleção nova
- **Aceite:** Dado a chave `colecao` ligada · Quando cadastra ou edita a peça escolhendo a coleção (com sugestão das já usadas) e a estação · Então as duas ficam gravadas, "verao 27" cai na mesma "Verão 27", duplicar leva as duas e vazio apaga. Desligada, a tela não mostra os campos, o que vier é ignorado e o que já existia não some
- **Teste:** `tests/Feature/Domain/Loja/ColecaoDaPecaTest.php` · `tests/js/produto-grade-cruzada.test.tsx`
- **Regressão que defende:** a mesma coleção partida em duas por causa da grafia, ou coleção apagada por uma tela que não manda o campo
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-161 · a remarcação filtra por coleção e estação de verdade
- **Persona:** gerente que liquida a coleção
- **Aceite:** Dado duas peças da coleção e um casaco com o nome dela, mas de outra coleção · Quando pede a prévia pela coleção · Então vêm só as duas; com a estação, só a daquela estação; gravar −25% muda 20,00 para 15,00 só nelas, e a empresa 99 fica igual. Desligada, a tela e o envio são os de antes
- **Teste:** `tests/Feature/Domain/Loja/ColecaoDaPecaTest.php` · `tests/js/loja-colecao.test.tsx`
- **Regressão que defende:** remarcar peça errada porque o nome parecia o da coleção
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-162 · a planilha aceita coleção e estação
- **Persona:** gerente que importa a coleção inteira
- **Aceite:** Dado a chave ligada · Quando a planilha traz duas colunas a mais no fim · Então cada peça nasce com coleção e estação; estação desconhecida recusa dizendo a linha; sem as colunas importa como antes
- **Teste:** `tests/Feature/Domain/Loja/ColecaoDaPecaTest.php`
- **Regressão que defende:** coluna a mais mudando a importação de quem não usa coleção
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-163 · desempenho por coleção, loja, tamanho e cor
- **Persona:** dona da rede
- **Aceite:** Dado 30 peças recebidas, 4 vendidas já sem a devolvida, uma transferência e descontos no total e no item · Quando abre o relatório · Então vê recebido 30, vendido 4, saldo 26, giro 13,3%, receita 71,00, custo 40,00 e margem 43,7%, e cada loja, tamanho e cor com a sua parte; o saldo bate com a movimentação e a receita com o que foi pago menos o devolvido. Cada um vê as suas lojas, e sem permissão de custo o custo não sai do servidor
- **Teste:** `tests/Feature/Domain/Loja/DesempenhoDaColecaoTest.php` · `tests/js/loja-colecao.test.tsx`
- **Regressão que defende:** peça transferida contada duas vezes, desconto ignorado na receita ou loja alheia no total
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-164 · mais vendidas e encalhadas
- **Persona:** dona que decide o que liquidar
- **Aceite:** Dado uma peça com giro de 20% e outra que nunca vendeu, as duas de 60 dias · Quando pede encalhadas com mais de 45 dias e giro abaixo de 40% · Então vêm as duas, com o que sobrou por tamanho; abaixo de 20% vem só a que nunca vendeu; com mais de 60 dias não vem nenhuma
- **Teste:** `tests/Feature/Domain/Loja/DesempenhoDaColecaoTest.php`
- **Regressão que defende:** a peça que nunca vendeu ficar fora da lista
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-165 · da encalhada para a remarcação já filtrada
- **Persona:** gerente com permissão de remarcar
- **Aceite:** Dado as encalhadas na tela · Quando marca algumas e clica em remarcar · Então a remarcação abre só com elas; sem a permissão, o pacote ou a remarcação ligada, o atalho não aparece
- **Teste:** `tests/Feature/Domain/Loja/DesempenhoDaColecaoTest.php` · `tests/js/loja-colecao.test.tsx`
- **Regressão que defende:** atalho que leva a uma tela proibida ou à remarcação sem filtro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-166 · sugestão de remanejamento vira transferência pendente
- **Persona:** gerente da rede
- **Aceite:** Dado M/Preto zerada na loja B, que vendeu 3 em 30 dias, com 8 na A (que vendeu 2) e 5 no centro · Quando abre a sugestão · Então a A manda 3 para a B; gerar grava a transferência como pendente pela rota de sempre, nenhum saldo muda e a sugestão some; ao concluir, a A fica com 5, a B com 3 e a rede com a mesma soma
- **Teste:** `tests/Feature/Domain/Loja/RemanejamentoTest.php` · `tests/js/loja-colecao.test.tsx`
- **Regressão que defende:** peça saindo sozinha da loja, ou a mesma peça sugerida duas vezes
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-167 · a sugestão respeita período, reserva, loja e empresa
- **Persona:** gerente que só tem duas lojas
- **Aceite:** Dado venda de 40 dias atrás e 4 peças reservadas · Quando olha 30 dias · Então nada é sugerido; em 60 dias a reservada não conta como sobra; quem só tem A e B não vê o centro; a empresa 99 não vê nada
- **Teste:** `tests/Feature/Domain/Loja/RemanejamentoTest.php`
- **Regressão que defende:** mandar embora a peça já separada para uma cliente
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-168 · recolher a coleção
- **Persona:** gerente no fim da estação
- **Aceite:** Dado a coleção espalhada em três lojas · Quando escolhe a coleção e o destino · Então sai uma transferência pendente por loja com todo o saldo livre; concluídas, tudo está no destino (14 M, 5 P e 6 azuis) e a linha fixa não saiu do lugar
- **Teste:** `tests/Feature/Domain/Loja/RemanejamentoTest.php` · `tests/js/loja-colecao.test.tsx`
- **Regressão que defende:** recolher peça de outra coleção ou deixar tamanho para trás
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-169 · aba, menu e recusa no lugar certo
- **Persona:** cada papel da rede
- **Aceite:** Dado as chaves `colecao` e `remanejamento` · Quando muda a chave ou a permissão · Então cada aba e cada item de menu aparece só com a sua; sem nenhuma, 404; transferência recusada volta com o motivo e nada é gravado
- **Teste:** `tests/Feature/Domain/Loja/RemanejamentoTest.php`
- **Regressão que defende:** menu que leva a tela proibida ou recusa que parece sucesso
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-170 · grade cor × tamanho sem digitar par por par
- **Persona:** quem cadastra a coleção
- **Aceite:** Dado a chave `grade_cruzada` ligada · Quando escolhe as cores e uma grade pronta (PP a GG, 36 a 48, 2 a 16, único) · Então todos os pares "M/Preto" entram com o preço da primeira linha, o que já estava fica, e a compra abre a grade de duas entradas. O modelo "Tamanho e cor" nasce uma vez só. Barra no nome e mais de 100 variações são recusadas. Desligada, nada muda
- **Teste:** `tests/Feature/Domain/Loja/GradeCruzadaTest.php` · `tests/js/produto-grade-cruzada.test.tsx`
- **Regressão que defende:** par repetido, preço perdido ao gerar de novo ou nome que a compra não lê
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-171 · uma foto para todos os tamanhos da cor
- **Persona:** quem cadastra as fotos
- **Aceite:** Dado a foto de P/Preto · Quando clica em "Repetir na cor" · Então M/Preto recebe a mesma e P/Azul não; cada variação grava o seu arquivo; acima de 20 MB a tela avisa e não repete
- **Teste:** `tests/Feature/Domain/Loja/GradeCruzadaTest.php` · `tests/js/produto-grade-cruzada.test.tsx`
- **Regressão que defende:** foto na cor errada, ou apagar a de um tamanho e sumir a dos outros
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-175 · mínimo e máximo por loja e tamanho
- **Persona:** gerente da rede
- **Aceite:** Dado a grade de um produto por loja · Quando preenche mínimo e máximo · Então só o que mudou é gravado, vazio nos dois apaga a regra daquela loja, e máximo menor que o mínimo, loja alheia ou peça de outra empresa recusam o pedido inteiro
- **Teste:** `tests/Feature/Domain/Loja/MinimoEMaximoTest.php` · `tests/js/loja-minimo-maximo.test.tsx`
- **Regressão que defende:** regra gravada pela metade ou em loja que não é da pessoa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-176 · repor até o máximo
- **Persona:** gerente da rede
- **Aceite:** Dado a B com 2 M (2/6), a A com 5 M (1/4) e 1 P (2/5) e o centro com 3 M · Quando pede da loja com sobra · Então 3 M vêm do centro, 1 M da A e 4 P são para comprar; do centro, 3 M e comprar 1 M e 4 P; só comprar, 4 M e 4 P. Com 3 M na B não repõe
- **Teste:** `tests/Feature/Domain/Loja/MinimoEMaximoTest.php`
- **Regressão que defende:** repor acima do máximo ou esvaziar quem manda
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-177 · a reposição vira transferência pendente e requisição
- **Persona:** gerente e compradora
- **Aceite:** Dado a sugestão · Quando gera as transferências e a requisição · Então nada muda de lugar e nada é sugerido de novo; concluídas, a B fica com 6, a A com 4 e a rede com as mesmas 10
- **Teste:** `tests/Feature/Domain/Loja/MinimoEMaximoTest.php` · `tests/js/loja-minimo-maximo.test.tsx`
- **Regressão que defende:** pedir duas vezes o que já está a caminho
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-178 · mínimo e máximo só com a chave e na loja da pessoa
- **Persona:** gerente de uma loja só
- **Aceite:** Dado quem só tem a B · Quando abre a tela · Então vê e grava só a B; sem permissão, 403; sem a chave, 404; a empresa 99 não vê nada
- **Teste:** `tests/Feature/Domain/Loja/MinimoEMaximoTest.php`
- **Regressão que defende:** ver ou mexer no estoque de loja alheia
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-200 · leve 3 pague 2 fecha em 180,00 e cada peça guarda o valor pago
- **Persona:** vendedora no caixa
- **Aceite:** Dado blusas de 100, 80 e 60 na campanha "leve 3, pague 2" · Quando vende as três · Então a de 60 sai de graça, o total é 180,00 e as linhas guardam 75,00, 60,00 e 45,00; a soma das linhas, o total e o pagamento batem
- **Teste:** `tests/Feature/Domain/Loja/LevePagueTest.php` · `tests/js/sells-descontos-da-loja.test.tsx`
- **Regressão que defende:** a peça "de graça" gravada com valor zero ou cheio
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-201 · a troca credita o que foi pago por peça
- **Persona:** vendedora na troca
- **Aceite:** Dado a venda de 180,00 · Quando a cliente devolve a de 60 · Então o crédito é 45,00; devolvendo as três, 180,00 exatos
- **Teste:** `tests/Feature/Domain/Loja/LevePagueTest.php`
- **Regressão que defende:** devolver a peça grátis pelo preço cheio
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-202 · conta que não fecha em centavos parte a linha
- **Persona:** vendedora no caixa
- **Aceite:** Dado 3 peças de 100,00 por 200,00 · Quando vende · Então grava 2 × 66,67 e 1 × 66,66, e devolver as três dá 200,00; em 300 carrinhos sorteados não se perde nem se cria centavo
- **Teste:** `tests/Feature/Domain/Loja/LevePagueTest.php`
- **Regressão que defende:** centavo sumido na repartição
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-203 · saem de graça as peças mais baratas da venda
- **Persona:** vendedora no caixa
- **Aceite:** Dado 2, 4 e 7 peças da campanha · Quando fecha a conta · Então nenhuma, uma e duas saem de graça, sempre as mais baratas; peça de fora da campanha não conta para o grupo
- **Teste:** `tests/Feature/Domain/Loja/LevePagueTest.php`
- **Regressão que defende:** a peça cara sair de graça, ou contar peça que não participa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-204 · o servidor confere a conta da tela
- **Persona:** dona da loja
- **Aceite:** Dado uma tela com desconto a mais, a menos ou de campanha vencida · Quando salva · Então é recusado, nada é gravado e o estoque não baixa
- **Teste:** `tests/Feature/Domain/Loja/LevePagueTest.php`
- **Regressão que defende:** desconto inventado no navegador
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-205 · não soma com a promoção da peça
- **Persona:** cliente
- **Aceite:** Dado uma peça da campanha também em promoção · Quando vende · Então vale o que dá a conta menor, nunca os dois
- **Teste:** `tests/Feature/Domain/Loja/LevePagueTest.php`
- **Regressão que defende:** desconto dobrado
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-206 · a campanha não gasta o limite da vendedora
- **Persona:** vendedora com limite de 10%
- **Aceite:** Dado a campanha de 25% · Quando ela dá mais 10% · Então passa, por 162,00; com 11% é recusado
- **Teste:** `tests/Feature/Domain/Loja/LevePagueTest.php`
- **Regressão que defende:** vendedora impedida de vender a campanha da loja
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-207 · chave desligada, outra loja e empresa vizinha
- **Persona:** dona da loja
- **Aceite:** Dado a chave `leve_pague` desligada, a campanha de outra loja ou a empresa 99 · Quando vende · Então a venda é como antes, e a 99 não vê campanha nem peça alheia
- **Teste:** `tests/Feature/Domain/Loja/LevePagueTest.php`
- **Regressão que defende:** mudança em loja que não ligou a função
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-208 · cadastro da campanha com o resultado
- **Persona:** gerente
- **Aceite:** Dado quem pode mexer em descontos · Quando cadastra na tela · Então a lista mostra vendas e desconto dado, regra sem sentido é recusada e quem só vê não grava
- **Teste:** `tests/Feature/Domain/Loja/LevePagueTest.php` · `tests/js/discount-loja.test.tsx`
- **Regressão que defende:** campanha "leve 3 pague 3" gravada
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-209 · cupom de 10%: 160,00 sai por 144,00 e gasta um uso
- **Persona:** vendedora no caixa
- **Aceite:** Dado o cupom de 10% · Quando vende 2 peças de 80,00 com ele · Então o total é 144,00, conferir não gasta e salvar gasta um uso; a devolução de uma peça credita 72,00
- **Teste:** `tests/Feature/Domain/Loja/CupomNaVendaTest.php` · `tests/js/sells-descontos-da-loja.test.tsx`
- **Regressão que defende:** cupom avaliado que não descontava nem gastava
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-210 · o servidor confere o cupom
- **Persona:** dona da loja
- **Aceite:** Dado valor diferente, cupom vencido, abaixo do mínimo ou inexistente · Quando salva · Então nada grava e nenhum uso é gasto
- **Teste:** `tests/Feature/Domain/Loja/CupomNaVendaTest.php`
- **Regressão que defende:** cupom vencido aceito pela tela
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-211 · cupom com desconto da vendedora e com promoção
- **Persona:** cliente
- **Aceite:** Dado 5% da vendedora e cupom de 10% · Quando vende 160,00 · Então paga 136,00; com peça em promoção, o cupom que não soma só completa a diferença e, se a promoção for maior, é recusado
- **Teste:** `tests/Feature/Domain/Loja/CupomNaVendaTest.php`
- **Regressão que defende:** desconto contado duas vezes
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-212 · venda cancelada ou excluída devolve o uso
- **Persona:** gerente
- **Aceite:** Dado o último uso gasto · Quando cancela ou exclui a venda · Então o uso volta, uma vez só
- **Teste:** `tests/Feature/Domain/Loja/CupomNaVendaTest.php`
- **Regressão que defende:** cupom perdido numa venda que não aconteceu
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-213 · o último uso não serve para duas vendas
- **Persona:** dois caixas ao mesmo tempo
- **Aceite:** Dado um uso só · Quando dois caixas salvam juntos, em dois processos de verdade · Então uma venda grava e a outra volta inteira, com o motivo
- **Teste:** `tests/Feature/Domain/Loja/CupomNaVendaTest.php` · `tests/Feature/Domain/Loja/CupomEValeDoisCaixasTest.php`
- **Regressão que defende:** limite estourado na corrida
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-214 · cadastro, chave desligada e empresa vizinha do cupom
- **Persona:** gerente
- **Aceite:** Dado a chave `cupom` desligada · Quando manda um código · Então a venda é recusada com o motivo, e sem código é a de sempre; o código da 98 não vale na 99
- **Teste:** `tests/Feature/Domain/Loja/CupomNaVendaTest.php` · `tests/js/discount-loja.test.tsx`
- **Regressão que defende:** cupom de uma empresa valendo em outra
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-215 · cupom de presente sem preço nem comprador
- **Persona:** cliente que dá o presente
- **Aceite:** Dado uma venda · Quando imprime o cupom de presente · Então ele tem a peça, o número e o código de barras, e nada de preço nem de quem comprou; o texto da peça não vira HTML
- **Teste:** `tests/Feature/Domain/Loja/TrocaDePresenteTest.php` · `tests/js/sellreturn-presente.test.tsx`
- **Regressão que defende:** presente com preço
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-216 · quem trouxe recebe o vale pelo valor pago
- **Persona:** quem ganhou o presente
- **Aceite:** Dado 2 blusas de 80,00 com 10% (72,00 cada) · Quando a presenteada troca uma · Então o vale dela é 72,00, o saldo da compradora segue zero, e uma compra de 80,00 com ele sai por 8,00
- **Teste:** `tests/Feature/Domain/Loja/TrocaDePresenteTest.php`
- **Regressão que defende:** crédito na conta da compradora ou pelo preço cheio
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-217 · a busca da troca não conta quem comprou
- **Persona:** vendedora na troca
- **Aceite:** Dado o código do cupom ou o número da venda · Quando busca · Então vêm só as peças, sem preço nem comprador; número repetido pede o código, e a recusa também não conta
- **Teste:** `tests/Feature/Domain/Loja/TrocaDePresenteTest.php` · `tests/js/sellreturn-presente.test.tsx`
- **Regressão que defende:** contar à presenteada quem deu e quanto custou
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-218 · limites da troca de presente
- **Persona:** gerente
- **Aceite:** Dado uma venda no Cliente padrão · Quando troca · Então funciona, mas o vale não vai para o Cliente padrão nem passa do que foi comprado; cancelar a troca tira o vale de quem recebeu; fora do prazo, só a administradora
- **Teste:** `tests/Feature/Domain/Loja/TrocaDePresenteTest.php`
- **Regressão que defende:** mesma peça trocada duas vezes
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-219 · troca de presente: chave, permissão e empresa vizinha
- **Persona:** dona da loja
- **Aceite:** Dado a chave `cupom_de_presente` desligada, alguém sem permissão ou a empresa 99 · Quando tenta · Então tela, cupom e troca não existem
- **Teste:** `tests/Feature/Domain/Loja/TrocaDePresenteTest.php`
- **Regressão que defende:** venda alheia aberta pelo código
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-220 · vender o vale-presente não é faturamento
- **Persona:** vendedora no caixa
- **Aceite:** Dado um vale de 100,00 · Quando vende · Então o dinheiro entra, o saldo que a loja deve sobe 100,00, e venda, faturamento e extrato da cliente não mudam; o código é sorteado e só aparece inteiro na venda e no papel
- **Teste:** `tests/Feature/Domain/Loja/ValePresenteTest.php` · `tests/js/loja-vale-presente.test.tsx`
- **Regressão que defende:** receita contada na venda do vale e de novo no uso
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-221 · usa em parte e guarda o resto
- **Persona:** quem ganhou o vale
- **Aceite:** Dado um vale de 100,00 · Quando compra 80,00 e depois 50,00 · Então usa 80, depois os 20 que sobram com 30,00 em dinheiro; o dinheiro novo (130) é igual às duas compras
- **Teste:** `tests/Feature/Domain/Loja/ValePresenteTest.php` · `tests/js/loja-vale-presente.test.tsx`
- **Regressão que defende:** saldo perdido no uso parcial
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-222 · recusas do vale na venda
- **Persona:** vendedora no caixa
- **Aceite:** Dado vale sem saldo, vencido, cancelado, repetido, acima do total ou em orçamento · Quando salva · Então recusa e não grava; no último dia ainda vale
- **Teste:** `tests/Feature/Domain/Loja/ValePresenteTest.php`
- **Regressão que defende:** vale vencido aceito
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-223 · tirar o pagamento devolve o saldo ao vale
- **Persona:** gerente
- **Aceite:** Dado uma venda paga com vale · Quando tira o pagamento para cancelar · Então o saldo volta ao vale, uma vez só
- **Teste:** `tests/Feature/Domain/Loja/ValePresenteTest.php`
- **Regressão que defende:** crédito em dobro por evento repetido
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-224 · cancelar o vale devolve só o que sobrou
- **Persona:** gerente
- **Aceite:** Dado um vale de 100,00 com 80,00 usados · Quando cancela · Então devolve 20,00, pede permissão e o código para de valer
- **Teste:** `tests/Feature/Domain/Loja/ValePresenteTest.php` · `tests/js/loja-vale-presente.test.tsx`
- **Regressão que defende:** devolver o valor inteiro de um vale já usado
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-225 · vale: empresa vizinha e chave desligada
- **Persona:** dona da loja
- **Aceite:** Dado o código da 98 na 99, ou a chave `vale_presente` desligada · Quando usa · Então o código não existe e a venda com vale é recusada
- **Teste:** `tests/Feature/Domain/Loja/ValePresenteTest.php`
- **Regressão que defende:** vale de uma empresa pagando em outra
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-226 · dois caixas com o mesmo vale
- **Persona:** dois caixas ao mesmo tempo
- **Aceite:** Dado um vale de 20,00 · Quando dois caixas usam juntos, em dois processos de verdade · Então só um leva a peça
- **Teste:** `tests/Feature/Domain/Loja/CupomEValeDoisCaixasTest.php`
- **Regressão que defende:** o mesmo saldo gasto duas vezes
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-227 · vendido líquido, % da meta e quanto falta por dia
- **Persona:** gerente
- **Aceite:** Dado Ana com 800,00 vendidos, 200,00 devolvidos e meta de 2.000,01, a 10 dias do fim · Quando abre as metas · Então vê 600,00, 30,0%, falta 140,00 por dia, ticket 400,00 e 4 peças por venda; a soma das vendedoras é a soma das lojas
- **Teste:** `tests/Feature/Domain/Loja/MetasDaLojaTest.php` · `tests/js/loja-metas.test.tsx`
- **Regressão que defende:** meta batida com venda devolvida
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-228 · a vendedora vê só a linha dela
- **Persona:** vendedora
- **Aceite:** Dado a vendedora sem permissão de metas · Quando abre a tela · Então vê a meta dela, sem colegas, sem lojas e sem poder mudar meta
- **Teste:** `tests/Feature/Domain/Loja/MetasDaLojaTest.php` · `tests/js/loja-metas.test.tsx`
- **Regressão que defende:** vendedora vendo a comissão da colega
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-229 · a folha paga o mesmo que o painel mostra
- **Persona:** gerente
- **Aceite:** Dado 1.500,00 vendidos e 100,00 devolvidos na faixa de 2% · Quando gera a folha com `metas_da_loja` ligada · Então a comissão é 28,00, igual ao painel; desligada, segue 30,00 sobre o bruto
- **Teste:** `tests/Feature/Domain/Loja/MetasDaLojaTest.php`
- **Regressão que defende:** painel prometendo um valor e a folha pagando outro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-230 · meta da loja
- **Persona:** gerente
- **Aceite:** Dado a loja com 700,00 vendidos · Quando grava a meta de 1.200,00 · Então vê 58,3% e 50,00 por dia; zero apaga a meta; a 99 e a chave desligada ficam de fora
- **Teste:** `tests/Feature/Domain/Loja/MetasDaLojaTest.php` · `tests/js/loja-metas.test.tsx`
- **Regressão que defende:** meta gravada em loja de outra empresa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-231 · a lista da vez anda na ordem
- **Persona:** vendedoras no balcão
- **Aceite:** Dado Ana, Bia e Caren na fila · Quando Ana atende e termina · Então vai para o fim; fora da vez só atende quem a cliente pediu, e essa não perde o lugar; pausa passa a vez; no dia seguinte a fila começa vazia
- **Teste:** `tests/Feature/Domain/Loja/ListaDaVezTest.php` · `tests/js/loja-lista-da-vez.test.tsx`
- **Regressão que defende:** duas vendedoras com a mesma vez
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-232 · o atendimento termina ligado à venda
- **Persona:** vendedora
- **Aceite:** Dado uma venda de hoje nesta loja · Quando termina o atendimento com ela · Então os dois ficam ligados; venda de outra loja ou já ligada é recusada, e sem venda pede o motivo
- **Teste:** `tests/Feature/Domain/Loja/ListaDaVezTest.php` · `tests/js/loja-lista-da-vez.test.tsx`
- **Regressão que defende:** a mesma venda contada na conversão de duas vendedoras
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-233 · conversão, motivos e tamanho que faltou
- **Persona:** gerente
- **Aceite:** Dado 4 atendimentos e 1 venda · Quando olha o período · Então vê 25%, 2 por falta de tamanho (a peça e o GG) e 1 por preço, e vendas mais motivos dá 4; a vendedora não vê o resultado
- **Teste:** `tests/Feature/Domain/Loja/ListaDaVezTest.php` · `tests/js/loja-lista-da-vez.test.tsx`
- **Regressão que defende:** atendimento em aberto baixando a conversão
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-234 · lista da vez: empresa vizinha, loja e chave
- **Persona:** dona da rede
- **Aceite:** Dado vendedora de outra empresa, loja sem permissão ou a chave `lista_da_vez` desligada · Quando mexe na fila · Então é recusado, e desligada a tela e o menu não existem
- **Teste:** `tests/Feature/Domain/Loja/ListaDaVezTest.php`
- **Regressão que defende:** fila de uma empresa aparecendo em outra
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-235 · a gerente libera só aquela venda
- **Persona:** vendedora com limite de 10% e gerente com 30%
- **Aceite:** Dado 25% de desconto recusado · Quando a gerente digita usuário e senha no aviso · Então a venda grava por 60,00, com quem liberou no histórico; outro desconto, outra peça ou a mesma venda de novo pedem de novo, e a liberação vence em 10 minutos
- **Teste:** `tests/Feature/Domain/Loja/LiberacaoDaGerenteTest.php` · `tests/js/sells-liberar-desconto.test.tsx`
- **Regressão que defende:** liberar uma vez e a vendedora ficar sem limite
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-236 · quem não libera, tentativas e senha fora do log
- **Persona:** dona da loja
- **Aceite:** Dado senha errada, gerente da 99, sem acesso, que não vende ali ou com limite menor · Quando tenta · Então é recusado; cinco erros travam por 10 minutos, a senha não aparece em log, sessão nem banco, e com a chave desligada o aviso é o de antes
- **Teste:** `tests/Feature/Domain/Loja/LiberacaoDaGerenteTest.php` · `tests/js/sells-liberar-desconto.test.tsx`
- **Regressão que defende:** senha da gerente guardada em algum lugar
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-237 · motivo do ajuste e total por motivo
- **Persona:** gerente que confere perda
- **Aceite:** Dado furto de 3 peças, avaria de 1 e uma sem motivo, a 40,00 · Quando abre o relatório de ajuste · Então vê 120,00, 40,00 e 40,00, que somam o total de 200,00, e as 5 peças são o que saiu do estoque; motivo fora da lista é recusado sem baixar; a 99 não vê nada
- **Teste:** `tests/Feature/Domain/Loja/MotivoDoAjusteTest.php` · `tests/js/stock-adjustment-motivo.test.tsx`
- **Regressão que defende:** não saber quanto se perde por furto
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-238 · tamanhos da cliente na ficha
- **Persona:** vendedora
- **Aceite:** Dado a ficha de uma pessoa · Quando preenche blusa M, calça 40 e calçado 38/39 · Então cada um grava ao sair do campo, apagar vale, e a lista devolve para a gaveta; da 99, não grava
- **Teste:** `tests/Feature/Domain/Loja/TamanhosDaClienteTest.php` · `tests/js/cliente-tamanhos.test.tsx`
- **Regressão que defende:** tamanho digitado que some ao reabrir a ficha
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-239 · Vale do presente é o que foi pago, com desconto na linha `[V0]`
- **Persona:** quem ganhou o presente
- **Aceite:** Dado uma peça de 80,00 vendida por 60,00 com desconto na linha e a chave `troca_pelo_valor_pago` desligada · Quando a presenteada troca · Então o vale é 60,00, e a devolução comum segue como era
- **Teste:** `tests/Feature/Domain/Loja/TrocaDePresenteTest.php`
- **Regressão que defende:** loja dar 80,00 por uma peça de 60,00
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `domain-pest`)

## UC-VLOJ-240 · Venda com cupom ou leve e pague trava as peças e os valores `[V0]`
- **Persona:** vendedora
- **Aceite:** Dado uma venda de 144,00 com cupom, sem pagamento · Quando a edição troca 2 peças por 3 · Então é recusada com o motivo e nada muda; a observação segue livre
- **Teste:** `tests/Feature/Domain/Loja/CupomNaVendaTest.php`
- **Regressão que defende:** desconto de duas peças numa venda de três
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `domain-pest`)

## UC-VLOJ-241 · Desfazer recebimento devolve só o dinheiro `[V0]`
- **Persona:** financeiro
- **Aceite:** Dado 100,00 com 30,00 abatidos por devolução ou desconto e 70,00 recebidos · Quando desfaz · Então voltam 70,00 a receber, não 100,00; quitado só por abatimento é recusado
- **Teste:** `tests/Feature/Domain/Loja/EstornoPeloComputadorTest.php`
- **Regressão que defende:** cobrar de novo o que a cliente já devolveu
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `domain-pest`)

## UC-VLOJ-242 · Carnê reimpresso cobra só o que falta `[V0]`
- **Persona:** cliente do crediário
- **Aceite:** Dado uma parcela de 40,00 com 10,00 recebidos · Quando reimprime · Então as duas vias dizem que faltam 30,00; desfeito o recebimento, voltam os 40,00
- **Teste:** `tests/Feature/Domain/Loja/CrediarioNoBalcaoTest.php`
- **Regressão que defende:** cliente pagar a parcela inteira duas vezes
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `domain-pest`)

## UC-VLOJ-243 · Vale cancelado que recebe saldo de volta reabre `[V0]`
- **Persona:** gerente
- **Aceite:** Dado um vale cancelado depois de pagar uma compra de 80,00 · Quando o pagamento da compra é desfeito · Então o saldo de 80,00 volta e a loja consegue devolver
- **Teste:** `tests/Feature/Domain/Loja/ValePresenteTest.php`
- **Regressão que defende:** dinheiro da cliente preso em vale cancelado
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `domain-pest`)

## UC-VLOJ-244 · Quem só tem venda direta também calcula o cupom `[V0]`
- **Persona:** vendedora
- **Aceite:** Dado uma pessoa com venda direta e sem `sell.create` · Quando digita o cupom · Então a conta aparece; sem nenhuma das duas, 403
- **Teste:** `tests/Feature/Domain/Loja/CupomNaVendaTest.php`
- **Regressão que defende:** tela que vende mas não consegue calcular
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `domain-pest`)

## UC-VLOJ-300 · a nota do fornecedor vira compra, casando a peça que existe e criando a nova
- **Persona:** compradora
- **Aceite:** Dado uma nota com 4 cintos já cadastrados e 12 vestidos novos, desconto 35,00, frete 20,00 e IPI 15,00 · Quando confere e gera · Então a compra é de 700,00, o estoque ganha 4 e 12, o vestido nasce com a grade, o fornecedor entra no cadastro e há uma conta a pagar de 700,00
- **Teste:** `tests/Feature/Domain/Loja/EntradaXmlTest.php`
- **Regressão que defende:** digitar a nota inteira, ou total da compra diferente do da nota
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-813 · IPI e ST da nota entram no custo da peça · `[V0]`
- **Persona:** compradora
- **Aceite:** Dado 4 cintos por 100,00 com IPI 8,00 e ST 4,00 na linha · Quando gera a compra · Então cada cinto custa 28,00, no estoque e no cadastro, e o total da compra continua o da nota · E, se a empresa recupera PIS, Cofins e IPI, o cinto custa 24,00 e os 16,00 a recuperar ficam no valor a pagar
- **Teste:** `tests/Feature/Domain/Loja/EntradaXmlTest.php`
- **Regressão que defende:** margem calculada sobre custo menor que o pago, diferente da tela Nova compra (UC-EST-50)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-301 · a mesma nota não entra duas vezes
- **Persona:** compradora
- **Aceite:** Dado uma nota que já virou compra · Quando envia o arquivo de novo ou manda gerar outra vez · Então é recusada e o estoque não muda; excluindo a compra, a nota volta a esperar
- **Teste:** `tests/Feature/Domain/Loja/EntradaXmlTest.php`
- **Regressão que defende:** estoque e dívida em dobro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-302 · nota que não fecha a conta fica de fora, e os vencimentos dela viram as contas a pagar
- **Persona:** financeiro
- **Aceite:** Dado uma nota cujas partes não somam o total · Quando abre · Então lê o motivo e não gera; dada uma nota de 100,00 em 60,00 e 40,00, com a chave `parcelas_na_compra`, nascem as duas contas nas datas da nota
- **Teste:** `tests/Feature/Domain/Loja/EntradaXmlTest.php`
- **Regressão que defende:** conta a pagar com valor ou data errada
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-303 · linha única da nota abre por cor e tamanho, e a soma tem de bater
- **Persona:** compradora
- **Aceite:** Dado "vestido, 12 un." · Quando distribui 11 ou 13 · Então é recusado e nada é gravado; com 12, cada tamanho e cor recebe a sua parte
- **Teste:** `tests/Feature/Domain/Loja/EntradaXmlTest.php`
- **Regressão que defende:** peça sobrando ou faltando no estoque
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-304 · a próxima nota do mesmo fornecedor já vem casada
- **Persona:** compradora
- **Aceite:** Dado códigos já conferidos numa nota · Quando chega outra · Então o cinto vem casado direto e o vestido vem com a peça escolhida, pedindo os tamanhos
- **Teste:** `tests/Feature/Domain/Loja/EntradaXmlTest.php`
- **Regressão que defende:** 12 vestidos num tamanho só, ou conferir tudo de novo
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-305 · nota com uma linha por tamanho cria uma peça só; caixa de 6 conta 6 peças
- **Persona:** compradora
- **Aceite:** Dado linhas "Blusa P" e "Blusa M" e 2 caixas de meia com 6 · Quando dá o mesmo nome às blusas · Então nasce uma blusa com dois tamanhos e seus códigos de barras, e entram 12 meias a 5,00
- **Teste:** `tests/Feature/Domain/Loja/EntradaXmlTest.php`
- **Regressão que defende:** um cadastro por tamanho, ou caixa contada como peça
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-306 · a entrada por XML respeita chave, permissão, loja e empresa
- **Persona:** dona da loja
- **Aceite:** Dado a empresa vizinha, uma loja que não é da pessoa ou a chave desligada · Quando tenta conferir ou gerar · Então é recusado e nada muda
- **Teste:** `tests/Feature/Domain/Loja/EntradaXmlTest.php`
- **Regressão que defende:** peça ou nota de outra empresa na compra
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-310 · preço sugerido é o custo mais o markup, com final ,90
- **Persona:** dona da loja
- **Aceite:** Dado custo 50,00 e markup 120% · Quando pede a sugestão · Então lê 110,90; a tela e o servidor fazem a mesma conta
- **Teste:** `tests/Feature/Domain/Loja/MarkupNaCompraTest.php` · `tests/js/loja-entrada-xml.test.tsx`
- **Regressão que defende:** preço quebrado ou abaixo do markup
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-311 · sugerir não muda preço; só a peça aceita muda
- **Persona:** dona da loja
- **Aceite:** Dado M e P a 20,00 com custo 10,00 · Quando aceita M e recusa P · Então M vai a 22,90 com margem de 129% e P fica em 20,00
- **Teste:** `tests/Feature/Domain/Loja/MarkupNaCompraTest.php`
- **Regressão que defende:** preço trocado sem ninguém pedir
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-312 · aceitar tudo de uma vez não atropela preço mexido depois
- **Persona:** dona da loja
- **Aceite:** Dado duas sugestões e um preço mudado depois · Quando aceita todas · Então uma é aceita e a outra fica na fila; a peça que nasceu sem preço volta a vender
- **Teste:** `tests/Feature/Domain/Loja/MarkupNaCompraTest.php`
- **Regressão que defende:** preço da promoção apagado pela sugestão antiga
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-313 · a sugestão de preço respeita chave, permissão, compra recebida e empresa
- **Persona:** dona da loja
- **Aceite:** Dado compra por receber, usuário sem poder de preço ou a empresa vizinha · Quando pede · Então é recusado
- **Teste:** `tests/Feature/Domain/Loja/MarkupNaCompraTest.php`
- **Regressão que defende:** outra empresa mexendo no preço
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-314 · o detalhe da compra sugere e aceita pela tela
- **Persona:** dona da loja
- **Aceite:** Dado a chave ligada · Quando abre a compra · Então vê o markup, sugere e aceita; desligada, a tela é a de antes
- **Teste:** `tests/js/loja-compras.test.tsx`
- **Regressão que defende:** função que só existe no servidor
- **Status: ⬜** (contrato nasce neste PR; veredito pendente do Vitest do ci.yml)

## UC-VLOJ-315 · cadastro do pack de fábrica
- **Persona:** compradora
- **Aceite:** Dado a caixa 1P-2M-2G-1GG · Quando grava · Então vale 6 peças; nome ou tamanho repetido e caixa vazia são recusados
- **Teste:** `tests/Feature/Domain/Loja/PackNaCompraTest.php`
- **Regressão que defende:** caixa com conta errada
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-316 · a caixa entra no estoque como peças
- **Persona:** compradora
- **Aceite:** Dado 2 caixas de 6 a 240,00 · Quando salva a compra · Então entram 12 peças a 40,00 (P 2, M 4, G 4, GG 2), somando 480,00
- **Teste:** `tests/Feature/Domain/Loja/PackNaCompraTest.php`
- **Regressão que defende:** caixa lançada como uma peça
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-317 · o pack respeita chave, permissão e empresa
- **Persona:** dona da loja
- **Aceite:** Dado a chave desligada ou a empresa vizinha · Quando abre a compra ou o cadastro · Então não vê nem muda o pack
- **Teste:** `tests/Feature/Domain/Loja/PackNaCompraTest.php`
- **Regressão que defende:** pack de outra empresa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-318 · o pack preenche a grade por cor e recusa tamanho que a peça não tem
- **Persona:** compradora
- **Aceite:** Dado 2 caixas pretas e 1 vinho · Quando abre em peças · Então a grade soma 18; se a peça não tem GG, nada é preenchido e a tela diz qual falta
- **Teste:** `tests/js/loja-entrada-xml.test.tsx`
- **Regressão que defende:** caixa aberta com peça a menos
- **Status: ⬜** (contrato nasce neste PR; veredito pendente do Vitest do ci.yml)

## UC-VLOJ-320 · pedido acima do limite só é recebido depois de aprovado
- **Persona:** gerente
- **Aceite:** Dado limite de 100,00 e pedido de 150,00 · Quando tenta receber · Então é recusado; aprovado pela tela, a mercadoria entra
- **Teste:** `tests/Feature/Domain/Loja/AlcadaDaCompraTest.php`
- **Regressão que defende:** compra cara sem ninguém ver
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-321 · acima do limite do gerente só a diretoria decide, e recusar pede motivo
- **Persona:** diretora
- **Aceite:** Dado pedido de 600,00 com limite do gerente em 500,00 · Quando o gerente aprova · Então é recusado; a diretoria recusa com motivo e o pedido fica travado
- **Teste:** `tests/Feature/Domain/Loja/AlcadaDaCompraTest.php`
- **Regressão que defende:** gerente aprovando além da alçada
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-322 · a alçada respeita chave, permissão e empresa
- **Persona:** dona da loja
- **Aceite:** Dado limite invertido, usuário comum ou a empresa vizinha · Quando grava ou decide · Então é recusado
- **Teste:** `tests/Feature/Domain/Loja/AlcadaDaCompraTest.php`
- **Regressão que defende:** limite mudado por quem compra
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-325 · consignado entra sem dívida e o acerto paga só o vendido
- **Persona:** dona da loja
- **Aceite:** Dado 10 bolsas a 40,00 · Quando recebe, vende 3 e acerta · Então o estoque é 7, a conta a pagar é de 120,00 e as mesmas 3 não são pagas de novo
- **Teste:** `tests/Feature/Domain/Loja/ConsignadoDoFornecedorTest.php`
- **Regressão que defende:** dever 400,00 por mercadoria que não é da loja
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-326 · devolução da cliente sai da conta, e devolver o resto não gera crédito
- **Persona:** dona da loja
- **Aceite:** Dado 3 acertadas, mais 2 vendidas e 1 devolvida pela cliente · Quando acerta e devolve as 6 que sobraram · Então pagou 160,00 por 4 peças, o estoque é zero e não há crédito
- **Teste:** `tests/Feature/Domain/Loja/ConsignadoDoFornecedorTest.php`
- **Regressão que defende:** pagar peça que voltou, ou crédito de quem não recebeu
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-327 · peça que saiu sem venda não é cobrada sozinha, e excluir o acerto desfaz
- **Persona:** dona da loja
- **Aceite:** Dado 1 vendida e 2 baixadas · Quando acerta 2 · Então paga 80,00 e sobra 1 à parte; excluindo o acerto, tudo volta
- **Teste:** `tests/Feature/Domain/Loja/ConsignadoDoFornecedorTest.php`
- **Regressão que defende:** cobrança escondida de perda
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-328 · as telas comuns de compra não mexem no consignado
- **Persona:** financeiro
- **Aceite:** Dado um consignado · Quando edita, devolve ou exclui pelas telas de compra · Então é recusado, menos excluir o que ninguém mexeu
- **Teste:** `tests/Feature/Domain/Loja/ConsignadoDoFornecedorTest.php`
- **Regressão que defende:** consignado virando dívida ao editar
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-329 · o consignado respeita chave, permissão, loja e empresa
- **Persona:** dona da loja
- **Aceite:** Dado a empresa vizinha ou outra loja · Quando abre, acerta ou devolve · Então não acha o consignado
- **Teste:** `tests/Feature/Domain/Loja/ConsignadoDoFornecedorTest.php`
- **Regressão que defende:** acerto de outra empresa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-330 · a divisão da compra vem sugerida pela venda de cada loja ou pelo mínimo
- **Persona:** gerente do centro
- **Aceite:** Dado 10 M que chegaram e lojas que venderam 3 e 1 · Quando abre · Então a sugestão é 8 e 2; pelo mínimo, completa 5 na loja que está abaixo
- **Teste:** `tests/Feature/Domain/Loja/DistribuirCompraTest.php`
- **Regressão que defende:** divisão no olho
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-331 · as transferências saem de uma vez, pendentes, e a rede não ganha nem perde peça
- **Persona:** gerente do centro
- **Aceite:** Dado a divisão feita · Quando gera e conclui · Então há uma transferência por loja, o centro baixa o que saiu e a soma das lojas é a mesma
- **Teste:** `tests/Feature/Domain/Loja/DistribuirCompraTest.php`
- **Regressão que defende:** peça criada ou sumida na divisão
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-332 · passar do que a compra trouxe recusa tudo
- **Persona:** gerente do centro
- **Aceite:** Dado 7 peças · Quando divide 8 · Então lê quantas há e nenhuma transferência nasce; o que já foi dividido não divide de novo
- **Teste:** `tests/Feature/Domain/Loja/DistribuirCompraTest.php`
- **Regressão que defende:** mesma peça prometida a duas lojas
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-333 · a divisão respeita chave, permissão, loja e empresa
- **Persona:** dona da loja
- **Aceite:** Dado quem não é da loja que recebeu, ou a empresa vizinha · Quando abre ou gera · Então não acha a compra
- **Teste:** `tests/Feature/Domain/Loja/DistribuirCompraTest.php`
- **Regressão que defende:** transferência de outra empresa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-335 · a amostra diz quantas olhar, e o lote reprovado sai do estoque
- **Persona:** estoquista
- **Aceite:** Dado 20 M e 15 P a 10,00 com amostra de 10% · Quando reprova o lote de M e só 1 defeito de P · Então o estoque é 0 e 14 e a devolução é de 210,00
- **Teste:** `tests/Feature/Domain/Loja/QualidadeNoRecebimentoTest.php`
- **Regressão que defende:** lote ruim no salão
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-336 · sem defeito nada sai, e conta sem sentido é recusada
- **Persona:** estoquista
- **Aceite:** Dado mais defeitos que peças olhadas, ou reprovar sem motivo · Quando grava · Então é recusado e nada muda
- **Teste:** `tests/Feature/Domain/Loja/QualidadeNoRecebimentoTest.php`
- **Regressão que defende:** estoque baixado por erro de digitação
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-337 · peça já vendida não volta com o lote
- **Persona:** estoquista
- **Aceite:** Dado 5 vendidas de 20 · Quando reprova o lote · Então saem 15 e as 5 contam como aprovadas
- **Teste:** `tests/Feature/Domain/Loja/QualidadeNoRecebimentoTest.php`
- **Regressão que defende:** estoque negativo
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-338 · a qualidade respeita chave, permissão, loja e empresa
- **Persona:** dona da loja
- **Aceite:** Dado a empresa vizinha ou outra loja · Quando confere · Então não acha a compra
- **Teste:** `tests/Feature/Domain/Loja/QualidadeNoRecebimentoTest.php`
- **Regressão que defende:** devolução de outra empresa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-340 · confecção própria: ficha por tamanho, ordem na facção e retorno com estoque e custo certos
- **Persona:** dona da confecção
- **Aceite:** Dado malha a 10,00 o metro e facção a 8,00 a peça · Quando manda cortar 10 M e 5 GG e voltam 9 e 5 · Então o estoque ganha 9 e 5, a malha cai de 40 para 15 m e as peças custam 25,56 e 28,00, somando 370,00
- **Teste:** `tests/Feature/Domain/Loja/ConfeccaoPropriaTest.php`
- **Regressão que defende:** peça pronta sem custo, ou malha que não baixa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-341 · o retorno da facção entra uma vez só, e só pela própria empresa
- **Persona:** dona da confecção
- **Aceite:** Dado uma ordem finalizada · Quando finaliza de novo, ou a vizinha tenta · Então o estoque não muda
- **Teste:** `tests/Feature/Domain/Loja/ConfeccaoPropriaTest.php`
- **Regressão que defende:** entrada em dobro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-350 · Reservar com sinal tira a peça do saldo de venda
- **Persona:** vendedora
- **Aceite:** Dado 5 P e 5 M · Quando reserva 2 P e 1 M (240,00) com 50,00 de sinal · Então sobram 3 P e 4 M, o cliente tem 50,00 de saldo, não há venda e faltam 190,00
- **Teste:** `tests/Feature/Domain/Loja/ReservasEPedidosTest.php`
- **Regressão que defende:** peça reservada vendida no balcão
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-351 · Retirada vira uma venda só, abatendo o sinal
- **Persona:** vendedora
- **Aceite:** Dado a reserva de 240,00 com 50,00 · Quando o cliente busca e paga em dinheiro · Então a venda tem 50,00 do sinal e 190,00 em dinheiro, o estoque não muda de novo e desfazer volta tudo
- **Teste:** `tests/Feature/Domain/Loja/ReservasEPedidosTest.php`
- **Regressão que defende:** cobrar o sinal duas vezes; baixar estoque duas vezes
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-352 · Destino do sinal no cancelamento
- **Persona:** gerente
- **Aceite:** Dado uma reserva com sinal · Quando cancela · Então escolhe crédito, devolver ou reter, e a peça volta sempre; sem permissão de excluir, só crédito
- **Teste:** `tests/Feature/Domain/Loja/ReservasEPedidosTest.php`
- **Regressão que defende:** sinal sumido
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-353 · Prazo vencido solta a peça
- **Persona:** gerente
- **Aceite:** Dado uma reserva vencida · Quando a rotina da madrugada roda · Então a peça volta a vender e o sinal espera a decisão
- **Teste:** `tests/Feature/Domain/Loja/ReservasEPedidosTest.php`
- **Regressão que defende:** peça presa em reserva esquecida
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-354 · Envio repetido e sinal já gasto
- **Persona:** vendedora com internet ruim
- **Aceite:** Dado o mesmo envio duas vezes · Quando chega · Então há uma reserva e um sinal; se o saldo já foi gasto, a conclusão é recusada com o motivo
- **Teste:** `tests/Feature/Domain/Loja/ReservasEPedidosTest.php`
- **Regressão que defende:** sinal em dobro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-355 · Mensagem do catálogo vira pedido
- **Persona:** vendedora no WhatsApp
- **Aceite:** Dado a mensagem com os códigos · Quando cola · Então as peças vêm com quantidade, preço e saldo, e o cliente novo entra com nome e celular, sem duplicar
- **Teste:** `tests/Feature/Domain/Loja/ReservasEPedidosTest.php`
- **Regressão que defende:** digitar tudo de novo; cadastro repetido
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-356 · Pedido com entrega até o fim
- **Persona:** vendedora no Instagram
- **Aceite:** Dado um pedido com entrega e 15,00 de frete · Quando separa, manda e entrega · Então a venda é de 255,00, o envio anda junto e a mensagem de cada etapa vem pronta
- **Teste:** `tests/Feature/Domain/Loja/ReservasEPedidosTest.php`
- **Regressão que defende:** frete fora da venda
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-357 · Empresa vizinha
- **Persona:** outra empresa
- **Aceite:** Dado a reserva da empresa · Quando a vizinha tenta ver ou mexer · Então 404 e nada muda
- **Teste:** `tests/Feature/Domain/Loja/ReservasEPedidosTest.php`
- **Regressão que defende:** vazamento entre empresas
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-358 · A ordem nasce da peça vendida
- **Persona:** vendedora
- **Aceite:** Dado uma venda de 2 calças · Quando manda ajustar · Então a ordem guarda cliente, loja, prazo e costureira; a terceira unidade é recusada; desligada, 404 e sem botão na venda
- **Teste:** `tests/Feature/Domain/Loja/AjusteEBainhaTest.php`
- **Regressão que defende:** ordem solta, sem a venda
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-359 · Pronto com o aviso escrito
- **Persona:** vendedora
- **Aceite:** Dado um ajuste na costureira · Quando fica pronto · Então entra na lista de prontos com a mensagem, e o papel da costureira escapa o que foi digitado
- **Teste:** `tests/Feature/Domain/Loja/AjusteEBainhaTest.php`
- **Regressão que defende:** cliente sem aviso
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-360 · Cobrado vira uma venda do serviço
- **Persona:** vendedora
- **Aceite:** Dado um ajuste de 20,00 · Quando entrega no Pix, com clique duplo · Então há uma venda de 20,00 paga e o estoque da peça não muda de novo
- **Teste:** `tests/Feature/Domain/Loja/AjusteEBainhaTest.php`
- **Regressão que defende:** cobrar duas vezes
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-361 · Cortesia
- **Persona:** vendedora
- **Aceite:** Dado um ajuste cortesia · Quando entrega · Então nenhuma venda nasce
- **Teste:** `tests/Feature/Domain/Loja/AjusteEBainhaTest.php`
- **Regressão que defende:** venda de valor zero no relatório
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-362 · Empresa vizinha
- **Persona:** outra empresa
- **Aceite:** Dado o ajuste da empresa · Quando a vizinha tenta · Então 404 ou recusa
- **Teste:** `tests/Feature/Domain/Loja/AjusteEBainhaTest.php`
- **Regressão que defende:** vazamento entre empresas
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-363 · Preço com o desconto dela
- **Persona:** vendedora
- **Aceite:** Dado 30% de desconto e uma peça de 100,00 · Quando compra · Então paga 70,00; com promoção de 40%, paga 60,00 e não 42,00; só gerente define; desligada, 404
- **Teste:** `tests/Feature/Domain/Loja/CompraDaFuncionariaTest.php`
- **Regressão que defende:** desconto em cima de promoção
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-364 · Limite e clique duplo
- **Persona:** gerente
- **Aceite:** Dado limite de 150,00 · Quando compra a terceira de 70,00 para a folha · Então é recusada com a conta; o mesmo envio repetido é uma compra só; à vista passa
- **Teste:** `tests/Feature/Domain/Loja/CompraDaFuncionariaTest.php`
- **Regressão que defende:** dívida maior que o combinado
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-365 · A folha traz a linha
- **Persona:** quem faz a folha
- **Aceite:** Dado 140,00 em compras · Quando abre a folha do mês · Então a linha "Compras na loja" já vem com 140,00
- **Teste:** `tests/Feature/Domain/Loja/CompraDaFuncionariaTest.php`
- **Regressão que defende:** esquecer de descontar
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-366 · Folha definitiva quita
- **Persona:** quem faz a folha
- **Aceite:** Dado a folha com 140,00 · Quando vira definitiva · Então as vendas ficam pagas, sem entrada no caixa; de volta a rascunho, voltam a dever
- **Teste:** `tests/Feature/Domain/Loja/CompraDaFuncionariaTest.php`
- **Regressão que defende:** descontar e continuar cobrando; dinheiro que não entrou no caixa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-367 · Empresa vizinha
- **Persona:** outra empresa
- **Aceite:** Dado a funcionária da empresa · Quando a vizinha tenta · Então recusa e lista vazia
- **Teste:** `tests/Feature/Domain/Loja/CompraDaFuncionariaTest.php`
- **Regressão que defende:** vazamento entre empresas
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-368 · A empresa liga a venda sem internet
- **Persona:** gerente
- **Aceite:** Dado a chave ligada · Quando abre o caixa · Então a tela sabe perguntar pela internet e guardar as peças; desligada, 404 e a venda de sempre
- **Teste:** `tests/Feature/Domain/Loja/VendaSemInternetTest.php`
- **Regressão que defende:** ligar para todas sem querer
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-369 · Reenvio não repete
- **Persona:** vendedora
- **Aceite:** Dado uma venda gravada cuja resposta se perdeu · Quando a fila reenvia duas vezes · Então há uma venda de 160,00 e o saldo baixa uma vez
- **Teste:** `tests/Feature/Domain/Loja/VendaSemInternetTest.php`
- **Regressão que defende:** venda em dobro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-370 · O limite de desconto não vira atalho
- **Persona:** gerente
- **Aceite:** Dado limite de 10% · Quando vende com 50% · Então com internet é recusada; sem internet entra e fica escrito na venda o que passou
- **Teste:** `tests/Feature/Domain/Loja/VendaSemInternetTest.php`
- **Regressão que defende:** desligar o wi-fi para dar desconto
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-371 · Empresa vizinha
- **Persona:** outra empresa
- **Aceite:** Dado a chave de uma empresa · Quando a vizinha pergunta · Então 404 e não acha a venda
- **Teste:** `tests/Feature/Domain/Loja/VendaSemInternetTest.php`
- **Regressão que defende:** vazamento entre empresas
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-372 · Só conclui com o banco confirmando
- **Persona:** vendedora
- **Aceite:** Dado uma venda de 80,00 no Pix · Quando tenta sem confirmação · Então é recusada e o estoque não muda; confirmado, grava uma vez, com um recebimento, e o mesmo Pix não paga outra
- **Teste:** `tests/Feature/Domain/Loja/PixConfirmadoNoCaixaTest.php`
- **Regressão que defende:** comprovante falso; recebimento em dobro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-373 · O caixa pergunta ao banco
- **Persona:** vendedora
- **Aceite:** Dado o aviso que não chegou · Quando o caixa espera · Então ele consulta o banco; Pix menor que a venda é recusado e dinheiro passa direto
- **Teste:** `tests/Feature/Domain/Loja/PixConfirmadoNoCaixaTest.php`
- **Regressão que defende:** caixa preso esperando aviso
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-374 · Pix pago sem venda e liberação
- **Persona:** gerente
- **Aceite:** Dado um Pix pago e sem venda · Quando abre de novo · Então ele é oferecido; cancelado não aceita mais; só a gerente conclui sem esperar, e fica escrito
- **Teste:** `tests/Feature/Domain/Loja/PixConfirmadoNoCaixaTest.php`
- **Regressão que defende:** dinheiro recebido e esquecido
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-375 · Desligada, sem conta ou vizinha
- **Persona:** outra empresa
- **Aceite:** Dado a chave desligada ou sem conta de cobrança · Quando vende no Pix · Então é como antes; a vizinha recebe 404
- **Teste:** `tests/Feature/Domain/Loja/PixConfirmadoNoCaixaTest.php`
- **Regressão que defende:** travar o Pix de quem não usa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-376 · A 2ª parcela pelo Pix
- **Persona:** cliente do crediário
- **Aceite:** Dado 3 × 40,00 · Quando paga a 2ª pelo link, com clique duplo e aviso repetido · Então ela quita, a venda recebe 40,00 uma vez e fica parcial
- **Teste:** `tests/Feature/Domain/Loja/PagarParcelaPeloLinkTest.php`
- **Regressão que defende:** baixa em dobro; parcela errada
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-377 · Boleto e Pix fecham a venda
- **Persona:** cliente do crediário
- **Aceite:** Dado as outras parcelas · Quando paga por boleto e Pix · Então a venda fica paga com 120,00 e nada em aberto
- **Teste:** `tests/Feature/Domain/Loja/PagarParcelaPeloLinkTest.php`
- **Regressão que defende:** centavo perdido
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-378 · Cada empresa liga a sua
- **Persona:** outra empresa
- **Aceite:** Dado a chave desligada · Quando gera ou abre o link · Então 404; a vizinha não gera link da outra
- **Teste:** `tests/Feature/Domain/Loja/PagarParcelaPeloLinkTest.php`
- **Regressão que defende:** ligar para todas as empresas
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-450 · Só quem mexe nas configurações abre, grava ou desfaz as regras
- **Persona:** dona da loja
- **Aceite:** Dado uma vendedora · Quando abre ou grava em /loja/regras · Então 403 e nada muda; com a permissão, toda chave aparece uma vez
- **Teste:** `tests/Feature/Domain/Loja/RegrasNaTelaTest.php`
- **Regressão que defende:** vendedora ligando regra de caixa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-451 · [T0] Liga e desliga só na própria empresa
- **Persona:** dona da loja
- **Aceite:** Dado duas empresas · Quando liga e desliga o cupom · Então só a dela muda; pedir outra empresa dá 403; o superadmin escolhe
- **Teste:** `tests/Feature/Domain/Loja/RegrasNaTelaTest.php`
- **Regressão que defende:** regra ligada na empresa vizinha
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-452 · Regra que é número só liga com o número certo
- **Persona:** dona da loja
- **Aceite:** Dado o bloqueio por atraso · Quando manda vazio, 0, 2,5 ou 366 · Então recusa; 30 grava 30; a condicional aceita sem prazo
- **Teste:** `tests/Feature/Domain/Loja/RegrasNaTelaTest.php`
- **Regressão que defende:** bloqueio ligado com 1 dia por engano
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-453 · Histórico e desfazer
- **Persona:** dona da loja
- **Aceite:** Dado 30 e depois 45 dias · Quando olha · Então vê as duas mudanças com nome e hora; desfazer volta para 30; a antiga é recusada; o comando também fica no histórico
- **Teste:** `tests/Feature/Domain/Loja/RegrasNaTelaTest.php`
- **Regressão que defende:** ninguém saber quem ligou
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-454 · O aviso do que falta
- **Persona:** dona da loja
- **Aceite:** Dado nenhuma promoção cadastrada · Quando olha "Promoção no caixa" · Então lê que falta cadastrar; ao cadastrar, o aviso some
- **Teste:** `tests/Feature/Domain/Loja/RegrasNaTelaTest.php`
- **Regressão que defende:** regra ligada sem efeito
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-455 · Cada função de IA tem a sua chave e a permissão do trabalho
- **Persona:** gerente
- **Aceite:** Dado tudo desligado · Quando chama · Então 404; com a chave e sem a permissão, 403; a vendedora só vê a aba de resposta
- **Teste:** `tests/Feature/Domain/Loja/IaDaLojaTest.php`
- **Regressão que defende:** IA paga acessível a qualquer pessoa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-456 · Descrição da peça e legenda do post, com a pessoa aprovando
- **Persona:** gerente
- **Aceite:** Dado a peça com P, M e G em preto · Quando pede o texto · Então recebe os dois textos sem gravar; ao aprovar, grava só o texto, com sinais escapados; peça da vizinha dá 404 sem usar IA
- **Teste:** `tests/Feature/Domain/Loja/IaDaLojaTest.php`
- **Regressão que defende:** texto da IA publicado sem revisão
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-457 · Peça nova pela foto, com a categoria da empresa
- **Persona:** gerente
- **Aceite:** Dado a foto · Quando pede · Então vem nome, descrição e a categoria só se existir na empresa; foto sem roupa é recusada
- **Teste:** `tests/Feature/Domain/Loja/IaDaLojaTest.php`
- **Regressão que defende:** categoria inventada
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-458 · [T0] Foto da nota do fornecedor vira compra pendente
- **Persona:** compradora
- **Aceite:** Dado 2 M e 5 G a 40,50 · Quando lê e grava · Então a compra fica pendente em 283,50 = soma das linhas e o estoque não muda; tamanho em dúvida fica para a pessoa; o mesmo número do mesmo fornecedor é recusado
- **Teste:** `tests/Feature/Domain/Loja/IaDaLojaTest.php`
- **Regressão que defende:** nota lançada duas vezes
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-459 · Resposta sugerida, sem dado pessoal e dentro do limite
- **Persona:** vendedora
- **Aceite:** Dado que só tem o M · Quando pede a resposta · Então a IA recebe "tem M, acabou P e G" e a pergunta sem CPF nem telefone; no limite ou sem limite a IA não é chamada; se ela cai, não conta uso
- **Teste:** `tests/Feature/Domain/Loja/IaDaLojaTest.php`
- **Regressão que defende:** dado da cliente indo a provedor de fora
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-460 · Mais vendidas e encalhadas por tamanho e cor
- **Persona:** compradora
- **Aceite:** Dado 5 M pretas vendidas com 1 devolvida, 2 P e 5 M azuis paradas desde junho · Quando abre dezembro · Então M preta 4 (400,00), P 2 (200,00), encalhe 5 (100,00 de custo); a que chegou dia 20 não é encalhe; a soma por tamanho é o total
- **Teste:** `tests/Feature/Domain/Loja/ResumoEMaisVendidasTest.php`
- **Regressão que defende:** comprar de novo o que está parado
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-461 · Peça que veste diferente
- **Persona:** compradora
- **Aceite:** Dado 3 clientes que trocaram a 38 pela 40 · Quando abre · Então diz que veste pequeno; com 2 ainda não; troca de cor e venda sem cliente não contam
- **Teste:** `tests/Feature/Domain/Loja/ResumoEMaisVendidasTest.php`
- **Regressão que defende:** grade comprada errada de novo
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-462 · Resumo do dia contra a semana passada
- **Persona:** dona da loja
- **Aceite:** Dado 400 vendidos e 50 devolvidos ontem, e 500 na outra quarta · Quando abre · Então 350, 2 vendas, ticket 200 e 30% abaixo
- **Teste:** `tests/Feature/Domain/Loja/ResumoEMaisVendidasTest.php`
- **Regressão que defende:** número do dia diferente do relatório
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-463 · Tamanho acabando com a reposição montada
- **Persona:** compradora
- **Aceite:** Dado P zerado que vendeu 6 e M com 1 que vendeu 15 e 4 já pedidas · Quando abre · Então pede 6 P e 10 M; G com 200 dias e GG sem venda ficam fora
- **Teste:** `tests/Feature/Domain/Loja/ResumoEMaisVendidasTest.php`
- **Regressão que defende:** pedir duas vezes
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-464 · Aviso da manhã no sino
- **Persona:** dona da loja
- **Aceite:** Dado o comando rodado duas vezes · Quando a pessoa entra · Então tem um aviso só, com as lojas dela; vendedora sem o relatório e empresa vizinha não recebem
- **Teste:** `tests/Feature/Domain/Loja/ResumoEMaisVendidasTest.php`
- **Regressão que defende:** aviso repetido ou com loja alheia
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-465 · [T0] Nada da vizinha nas contas
- **Persona:** dona da loja
- **Aceite:** Dado venda e peça da vizinha · Quando pede a loja dela · Então o filtro é ignorado e nada dela aparece
- **Teste:** `tests/Feature/Domain/Loja/ResumoEMaisVendidasTest.php`
- **Regressão que defende:** número de outra empresa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-466 · O que combina com a peça
- **Persona:** vendedora
- **Aceite:** Dado a saia que saiu 2 vezes com a blusa · Quando consulta · Então vê a blusa com os tamanhos que tem; peça sem saldo, de uma venda só ou devolvida não entra; sem histórico, a mesma coleção
- **Teste:** `tests/Feature/Domain/Loja/AjudaNoAtendimentoTest.php`
- **Regressão que defende:** oferecer o que não tem
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-467 · O tamanho da cliente
- **Persona:** vendedora
- **Aceite:** Dado que ela levou M duas vezes e devolveu a P · Quando consulta · Então M, com o porquê e a P que voltou; sem compra, o da ficha; cliente da vizinha dá 404
- **Teste:** `tests/Feature/Domain/Loja/AjudaNoAtendimentoTest.php`
- **Regressão que defende:** chute de tamanho
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-468 · Contagem rotativa pela curva ABC
- **Persona:** responsável pelo estoque
- **Aceite:** Dado A contada há 45 dias, B há 60, C há 200 e uma nunca contada · Quando abre a lista do dia · Então vem a nunca contada, a A e a C, e a B está em dia; contada, a peça sai da lista
- **Teste:** `tests/Feature/Domain/Loja/ContagemRotativaTest.php`
- **Regressão que defende:** contar sempre as mesmas peças
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-469 · Regra de promoções no caixa: prioridade, não acumular, por loja
- **Persona:** dona da loja
- **Aceite:** Dado 10% e 25% na mesma peça na loja A, leve 3 pague 2 e cupom que não soma · Quando vende · Então A cobra 155,00 (só os 25%), B cobra 162,00 (só o cupom) e as três peças em A saem por 180,00 (só o leve e pague); somar é recusado
- **Teste:** `tests/Feature/Domain/Loja/RegraDePromocoesTest.php`
- **Regressão que defende:** cliente levando dois descontos
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-470 · Sugestão de remarcação pelas faixas da loja
- **Persona:** dona da loja
- **Aceite:** Dado peça com 70 dias e 20% vendida, faixas de 10% e 20% · Quando abre · Então sugere 20% (100,00 → 80,00); a de 40 dias, 10%; a que vende bem e a nova ficam fora; sem faixa, nada
- **Teste:** `tests/Feature/Domain/Loja/RemarcacaoProgramadaTest.php`
- **Regressão que defende:** remarcar o que ainda vende
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-471 · A remarcação acontece no dia aprovado, uma vez
- **Persona:** dona da loja
- **Aceite:** Dado aprovada para dia 26 · Quando o dia chega · Então o preço muda uma vez, com o de antes guardado; o que alguém mexeu depois é pulado; cancelada não roda
- **Teste:** `tests/Feature/Domain/Loja/RemarcacaoProgramadaTest.php`
- **Regressão que defende:** preço mudando antes ou duas vezes
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-472 · Desconto sempre sobre o preço cheio
- **Persona:** dona da loja
- **Aceite:** Dado 100,00 já a 90,00 · Quando aprova 20% · Então 80,00, e não 72,00; 10% de novo é recusado
- **Teste:** `tests/Feature/Domain/Loja/RemarcacaoProgramadaTest.php`
- **Regressão que defende:** desconto sobre desconto
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-473 · [T0] Remarcação da vizinha, sem permissão, desligada ou vencida
- **Persona:** dona da loja
- **Aceite:** Dado cada um desses · Quando tenta · Então nenhum preço muda; aprovação com mais de 3 dias de atraso vence
- **Teste:** `tests/Feature/Domain/Loja/RemarcacaoProgramadaTest.php`
- **Regressão que defende:** preço mudando de surpresa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-379 · A resposta do cliente fica registrada, com a data e por onde veio, e tirar a permissão vale na hora
- **Persona:** cliente que pede para não receber mensagem
- **Aceite:** Dado a ficha sem resposta · Quando a loja registra que aceita e depois que não aceita · Então ficam a data e por onde veio, e sem a permissão ela sai do envio em massa na hora; quem só vê a ficha não muda
- **Teste:** `tests/Feature/Domain/Loja/DadosDoClienteTest.php`
- **Regressão que defende:** mandar mensagem a quem recusou
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-380 · Com conta em aberto, crédito ou peça fora o pedido espera, e diz por quê
- **Persona:** gerente
- **Aceite:** Dado a cliente com 60,00 em aberto, ou crédito, ou que também é fornecedora · Quando pede para apagar os dados · Então o pedido é recusado e diz por quê, e nada muda
- **Teste:** `tests/Feature/Domain/Loja/DadosDoClienteTest.php`
- **Regressão que defende:** apagar o nome de quem ainda deve
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-381 · Apagar limpa cadastro, autorizados, tamanhos, medidas, endereços, anotações e conversas, e a venda não muda
- **Persona:** cliente que pede para apagar os dados
- **Aceite:** Dado uma compra de 100,00, autorizado, endereço, medidas e conversa · Quando apaga · Então nada mais fala dela e a venda, as peças e o pagamento continuam iguais
- **Teste:** `tests/Feature/Domain/Loja/DadosDoClienteTest.php`
- **Regressão que defende:** dado pessoal esquecido em outra tabela; venda alterada
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-382 · [T0] desligada nada aparece nem funciona, e a vizinha não alcança a ficha
- **Persona:** outra empresa
- **Aceite:** Dado a chave desligada · Quando abre ou apaga · Então a ficha é a de antes e a rota responde 404; a vizinha não alcança a ficha
- **Teste:** `tests/Feature/Domain/Loja/DadosDoClienteTest.php`
- **Regressão que defende:** apagar cliente de outra empresa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-400 · Conta peça por peça: entra o que chegou, e a falta fica fora das duas lojas até a decisão
- **Persona:** vendedora da loja de destino
- **Aceite:** Dado 4 P e 2 M enviados · Quando conta 3 P e 2 M · Então entram 3 P e 2 M, e 1 P fica fora das duas lojas até a decisão
- **Teste:** `tests/Feature/Domain/Loja/ReceberConferindoTest.php`
- **Regressão que defende:** peça que some sem ninguém saber
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-401 · A gerente dá o destino: volta à origem, perda com motivo, ou apareceu no destino
- **Persona:** gerente
- **Aceite:** Dado 1 P que faltou · Quando diz que voltou, se perdeu ou apareceu · Então o saldo volta à origem, sai com motivo ou entra no destino; a soma fecha em 16 peças
- **Teste:** `tests/Feature/Domain/Loja/ReceberConferindoTest.php`
- **Regressão que defende:** estoque que não fecha entre as lojas
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-402 · Peça que não veio nenhuma, contagem incompleta ou a mais, e a falta que não se mexe pela lista
- **Persona:** vendedora
- **Aceite:** Dado a contagem · Quando nada veio, falta contar ou contou a mais · Então zero é aceito, e as outras duas são recusadas; a transferência com falta não se mexe pela lista
- **Teste:** `tests/Feature/Domain/Loja/ReceberConferindoTest.php`
- **Regressão que defende:** contagem pela metade valendo
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-403 · [T0] só quem está no destino recebe; empresa vizinha e chave desligada não alcançam
- **Persona:** outra empresa
- **Aceite:** Dado a chave desligada, outra loja ou a vizinha · Quando tenta receber · Então é recusado
- **Teste:** `tests/Feature/Domain/Loja/ReceberConferindoTest.php`
- **Regressão que defende:** receber no estoque alheio
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-405 · Quem só tem a loja B acha a venda da A pelo número, a peça entra na B e a cliente leva outra com o vale
- **Persona:** vendedora da loja B
- **Aceite:** Dado uma venda da loja A · Quando acha pelo número e recebe a troca · Então a peça entra na B, a cliente ganha vale de 20,00 e leva outra com ele
- **Teste:** `tests/Feature/Domain/Loja/TrocaDeOutraLojaTest.php`
- **Regressão que defende:** mandar a cliente voltar à loja da compra
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-406 · Achar uma venda não abre as outras da loja A, nem deixa devolver no estoque da A
- **Persona:** gerente
- **Aceite:** Dado a venda achada · Quando tenta abrir outra venda da A ou devolver no estoque da A · Então é recusado
- **Teste:** `tests/Feature/Domain/Loja/TrocaDeOutraLojaTest.php`
- **Regressão que defende:** uma busca abrir as vendas da rede inteira
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-407 · [T0] chave desligada responde 404, e a empresa vizinha não acha a venda
- **Persona:** outra empresa
- **Aceite:** Dado a chave desligada ou a vizinha · Quando procura o número · Então 404
- **Teste:** `tests/Feature/Domain/Loja/TrocaDeOutraLojaTest.php`
- **Regressão que defende:** ver venda de outra empresa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-408 · Vende na A a peça da B: a venda é da A, o saldo sai da B, e a B separa e entrega
- **Persona:** vendedora
- **Aceite:** Dado A com 0 e B com 3 · Quando vende na A saindo da B · Então a venda é da A, B fica com 2, separa e entrega
- **Teste:** `tests/Feature/Domain/Loja/PecaDeOutraLojaTest.php`
- **Regressão que defende:** perder a venda por falta do tamanho
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-409 · Não vende da outra loja mais do que ela tem livre, e a recusa não grava nada
- **Persona:** vendedora
- **Aceite:** Dado B com 3 e parte reservada · Quando pede mais do que está livre · Então a venda é recusada e nada é gravado
- **Teste:** `tests/Feature/Domain/Loja/PecaDeOutraLojaTest.php`
- **Regressão que defende:** vender a mesma peça duas vezes
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-410 · Reserva na B: segura o saldo livre até o prazo, e vira venda na A ou na própria B
- **Persona:** vendedora
- **Aceite:** Dado 2 reservadas na B · Quando vende na A ou na B, ou o prazo passa · Então a reserva vira venda sem baixar duas vezes, ou solta as peças
- **Teste:** `tests/Feature/Domain/Loja/PecaDeOutraLojaTest.php`
- **Regressão que defende:** reserva presa para sempre
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-411 · Venda desfeita antes da entrega devolve o saldo à loja onde a peça está
- **Persona:** gerente
- **Aceite:** Dado a venda saindo da B · Quando é cancelada, excluída ou devolvida antes da entrega · Então o saldo volta para a B
- **Teste:** `tests/Feature/Domain/Loja/PecaDeOutraLojaTest.php`
- **Regressão que defende:** devolver o saldo à loja errada
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-412 · A B não achou a peça: a A é avisada e passa a sair da C
- **Persona:** vendedora da loja B
- **Aceite:** Dado a peça que a B não achou · Quando avisa · Então a A vê o problema e passa a sair da C: B 3, C 1
- **Teste:** `tests/Feature/Domain/Loja/PecaDeOutraLojaTest.php`
- **Regressão que defende:** cliente esperando peça que não existe
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-413 · [T0] chave desligada vende como sempre; loja, peça e separação de outra empresa não entram
- **Persona:** outra empresa
- **Aceite:** Dado a chave desligada · Quando vende · Então é como antes; loja, peça e separação da vizinha são recusadas
- **Teste:** `tests/Feature/Domain/Loja/PecaDeOutraLojaTest.php`
- **Regressão que defende:** baixar estoque alheio
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-415 · Sugere a loja que tem a peça e mais saldo; a escolhida guarda, separa e só baixa na entrega
- **Persona:** vendedora
- **Aceite:** Dado o pedido do site e três lojas · Quando escolhe a sugerida · Então ela guarda, separa, e o saldo só sai dela na entrega; o canal recupera a peça
- **Teste:** `tests/Feature/Domain/Loja/PedidoDoSiteNaLojaTest.php`
- **Regressão que defende:** baixar duas vezes a mesma peça
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-416 · A loja não achou: passa para outra, e a primeira solta a peça
- **Persona:** vendedora
- **Aceite:** Dado a loja que não achou a peça · Quando passa para outra · Então a primeira solta a peça e a outra guarda
- **Teste:** `tests/Feature/Domain/Loja/PedidoDoSiteNaLojaTest.php`
- **Regressão que defende:** peça guardada em duas lojas
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-417 · Pedido cancelado no caminho solta a peça e não pode mais ser entregue
- **Persona:** gerente
- **Aceite:** Dado o pedido cancelado no caminho · Quando tentam entregar · Então é recusado e a peça já está livre
- **Teste:** `tests/Feature/Domain/Loja/PedidoDoSiteNaLojaTest.php`
- **Regressão que defende:** entregar pedido cancelado
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-418 · Sai do próprio local do canal: separa e entrega sem mexer de novo no estoque
- **Persona:** vendedora
- **Aceite:** Dado o pedido que sai do próprio local do canal · Quando entrega · Então o estoque não mexe de novo
- **Teste:** `tests/Feature/Domain/Loja/PedidoDoSiteNaLojaTest.php`
- **Regressão que defende:** baixa em dobro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-419 · [T0] venda de balcão não entra na fila do site; outra empresa e chave desligada não alcançam o pedido
- **Persona:** outra empresa
- **Aceite:** Dado venda de balcão, a vizinha ou a chave desligada · Quando tenta mandar para a loja · Então é recusado
- **Teste:** `tests/Feature/Domain/Loja/PedidoDoSiteNaLojaTest.php`
- **Regressão que defende:** mexer em pedido alheio
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-420 · Uma tela com o dia de cada loja e as pendências: caixa, diferença, transferência e venda sem receber
- **Persona:** dona da rede
- **Aceite:** Dado A com 150,00 vendidos e 120,00 recebidos, caixa com −5,00, e B com caixa aberto e transferência a caminho · Quando abre o dia · Então vê os números e cada pendência com o caminho para resolver
- **Teste:** `tests/Feature/Domain/Loja/FechamentoDaRedeTest.php`
- **Regressão que defende:** abrir loja por loja para saber o dia
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-421 · Fechar com pendência pede o motivo, e venda lançada depois aparece como mudança
- **Persona:** gerente
- **Aceite:** Dado loja com pendência · Quando fecha · Então precisa dizer o motivo; venda lançada depois aparece como mudança
- **Teste:** `tests/Feature/Domain/Loja/FechamentoDaRedeTest.php`
- **Regressão que defende:** dia fechado que muda calado
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-422 · [T0] cada uma vê e fecha só as suas lojas; empresa vizinha e chave desligada ficam de fora
- **Persona:** outra empresa
- **Aceite:** Dado a gerente de uma loja, a vizinha ou a chave desligada · Quando abre ou fecha · Então vê e fecha só as próprias lojas
- **Teste:** `tests/Feature/Domain/Loja/FechamentoDaRedeTest.php`
- **Regressão que defende:** ver o faturamento alheio
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-425 · A venda dividida paga a cada uma a sua parte, no relatório, no app e nas metas
- **Persona:** vendedoras
- **Aceite:** Dado venda de 200,00 dividida 70/30 · Quando olha relatório, app e metas · Então Ana tem 290,00 e 14,50, Bia 60,00 e 6,00, e a soma é a das três vendas
- **Teste:** `tests/Feature/Domain/Loja/VendaDivididaTest.php`
- **Regressão que defende:** comissão em dobro ou de uma só
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-426 · Venda feita em outra loja entra na comissão e na folha da vendedora, e a tela mostra quanto foi
- **Persona:** vendedora que cobriu outra loja
- **Aceite:** Dado venda da Ana na loja B · Quando a gerente da A abre o mês ou a folha · Então os 50,00 entram na comissão dela e a tela diz que foi em outra loja
- **Teste:** `tests/Feature/Domain/Loja/VendaDivididaTest.php`
- **Regressão que defende:** venda em outra loja sem comissão
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-427 · As partes somam 100%, a folha feita trava, e trocar a vendedora na venda desfaz a divisão
- **Persona:** gerente
- **Aceite:** Dado a divisão · Quando não soma 100%, a folha já foi feita ou a vendedora da venda muda · Então é recusada, trava, ou se desfaz
- **Teste:** `tests/Feature/Domain/Loja/VendaDivididaTest.php`
- **Regressão que defende:** mudar comissão já paga
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-428 · [T0] vendedora não divide; pessoa e venda de outra empresa são recusadas; desligada, 404
- **Persona:** outra empresa
- **Aceite:** Dado a vendedora, a vizinha ou a chave desligada · Quando divide · Então é recusado
- **Teste:** `tests/Feature/Domain/Loja/VendaDivididaTest.php`
- **Regressão que defende:** vendedora mudar a própria comissão
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-430 · Avisa quem passou do dobro da rede em desconto, cancelamento ou devolução, por vendedora e por loja
- **Persona:** dona da rede
- **Aceite:** Dado Ana com 15,0% de desconto e a rede com 3,0% · Quando abre o período · Então o alerta diz as duas contas; cupom e campanha não contam como desconto dela
- **Teste:** `tests/Feature/Domain/Loja/ForaDoPadraoTest.php`
- **Regressão que defende:** acusar quem só aplicou a campanha
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-431 · Compara com o período anterior dela e abre as vendas do caso
- **Persona:** dona da rede
- **Aceite:** Dado o período anterior dela · Quando passou do dobro · Então avisa e abre as vendas do caso, da maior para a menor
- **Teste:** `tests/Feature/Domain/Loja/ForaDoPadraoTest.php`
- **Regressão que defende:** alerta sem dar para conferir
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-432 · [T0] só as lojas da pessoa; empresa vizinha e chave desligada ficam de fora
- **Persona:** outra empresa
- **Aceite:** Dado a gerente de uma loja, a vizinha ou a chave desligada · Quando abre · Então só vê as próprias lojas
- **Teste:** `tests/Feature/Domain/Loja/ForaDoPadraoTest.php`
- **Regressão que defende:** expor vendedora de outra loja
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-435 · O canal vê o saldo menos as guardadas e as reservadas; a reserva do próprio pedido do site não desconta
- **Persona:** quem cuida do site
- **Aceite:** Dado 5 P, 1 M, 1 P reservada e guardar 2 · Quando o canal lê · Então vê P 2 e M 0, e a reserva do próprio pedido do site não desconta
- **Teste:** `tests/Feature/Domain/Loja/SaldoDoCanalTest.php`
- **Regressão que defende:** vender no site a última peça da loja
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-436 · A loja virtual recebe cada tamanho com a conta nova, num lote só
- **Persona:** quem cuida do site
- **Aceite:** Dado a conta nova · Quando envia à loja virtual · Então cada tamanho vai com a conta certa, num lote só
- **Teste:** `tests/Feature/Domain/Loja/SaldoDoCanalTest.php`
- **Regressão que defende:** site com saldo antigo
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-437 · O saldo que muda agenda o envio, e o anúncio recebe cada tamanho sem perder as outras variações
- **Persona:** quem cuida do marketplace
- **Aceite:** Dado o anúncio ligado · Quando o saldo muda · Então o envio é agendado e cada tamanho é atualizado sem perder as outras variações
- **Teste:** `tests/Feature/Domain/Loja/SaldoDoCanalTest.php`
- **Regressão que defende:** apagar variação do anúncio
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-438 · Não mexe em anúncio do Full, de outro vendedor ou sem SKU; e o motivo aparece na tela
- **Persona:** quem cuida do marketplace
- **Aceite:** Dado anúncio do Full, de outro vendedor ou sem SKU, ou o acesso recusado · Quando envia · Então não mexe e a tela diz o motivo; fora do ar, tenta de novo
- **Teste:** `tests/Feature/Domain/Loja/SaldoDoCanalTest.php`
- **Regressão que defende:** mexer no anúncio errado; falha calada
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-439 · [T0] conta, produto e anúncio de outra empresa não entram; desligada, nada sai e a tela responde 404
- **Persona:** outra empresa
- **Aceite:** Dado conta, produto ou anúncio da vizinha, ou a chave desligada · Quando tenta ligar ou enviar · Então é recusado e nada sai
- **Teste:** `tests/Feature/Domain/Loja/SaldoDoCanalTest.php`
- **Regressão que defende:** mandar estoque de uma empresa ao anúncio de outra
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-440 · Autoriza com código e prazo sem mexer em nada; a peça entra no estoque só quando o pacote chega
- **Persona:** cliente do site
- **Aceite:** Dado 3 peças compradas · Quando autoriza a volta de 2 com código e prazo · Então nada muda até o pacote chegar; aí entram 2 na loja B e o vale é de 40,00
- **Teste:** `tests/Feature/Domain/Loja/DevolucaoPeloCorreioTest.php`
- **Regressão que defende:** estoque com peça que ainda está no correio
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-441 · Veio menos do que o autorizado: vale o que chegou, e o resto pode voltar depois
- **Persona:** gerente
- **Aceite:** Dado 2 autorizadas · Quando chega 1 · Então entra 1, o vale é de 20,00 e as outras 2 ainda podem voltar
- **Teste:** `tests/Feature/Domain/Loja/DevolucaoPeloCorreioTest.php`
- **Regressão que defende:** pagar por peça que não veio
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-442 · Passou do prazo aparece atrasada e cancelar solta as peças; o reembolso no canal fica pendente até alguém fazer
- **Persona:** gerente
- **Aceite:** Dado o prazo vencido, o cancelamento ou o reembolso no canal · Quando abre a lista · Então a atrasada aparece, cancelar solta as peças e o reembolso fica pendente até alguém fazer
- **Teste:** `tests/Feature/Domain/Loja/DevolucaoPeloCorreioTest.php`
- **Regressão que defende:** reembolso esquecido
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-443 · [T0] compra de balcão, loja alheia, outra empresa e chave desligada ficam de fora
- **Persona:** outra empresa
- **Aceite:** Dado compra de balcão, loja alheia, a vizinha ou a chave desligada · Quando autoriza · Então é recusado
- **Teste:** `tests/Feature/Domain/Loja/DevolucaoPeloCorreioTest.php`
- **Regressão que defende:** devolver venda alheia
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-445 · Lista o que falta no salão e tem no depósito; levar e vender atualizam a conta sozinhos, sem mexer no estoque
- **Persona:** vendedora
- **Aceite:** Dado 5 P e 1 M sem nada exposto, ideal 2 · Quando leva 2 P e vende 3 · Então repor vai de 2 a 0, 1 e 2, sem mexer no estoque
- **Teste:** `tests/Feature/Domain/Loja/ReposicaoDoSalaoTest.php`
- **Regressão que defende:** dizer que não tem o tamanho que está no depósito
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-446 · Contar o salão corrige a conta e guarda o ideal da peça; não aceita mais do que a loja tem
- **Persona:** vendedora
- **Aceite:** Dado a contagem do salão · Quando grava com um ideal da peça · Então a conta se corrige; mais do que a loja tem é recusado
- **Teste:** `tests/Feature/Domain/Loja/ReposicaoDoSalaoTest.php`
- **Regressão que defende:** salão com mais peça que a loja
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-447 · [T0] loja e peça de fora são recusadas, e a chave desligada responde 404
- **Persona:** outra empresa
- **Aceite:** Dado loja ou peça de fora, ou a chave desligada · Quando leva ou conta · Então é recusado
- **Teste:** `tests/Feature/Domain/Loja/ReposicaoDoSalaoTest.php`
- **Regressão que defende:** mexer na loja alheia
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-474 · Quanto ainda pode comprar = verba menos o recebido menos o comprometido, sem contar o pedido duas vezes
- **Persona:** compradora
- **Aceite:** Dado a verba da coleção · Quando há compra recebida, pedida e pedido aberto · Então mostra quanto ainda pode, sem contar o pedido duas vezes
- **Teste:** `tests/Feature/Domain/Loja/OrcamentoEPrevisaoTest.php`
- **Regressão que defende:** estourar a verba sem perceber
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-475 · A previsão usa só os dias em que havia peça, e desconta o saldo e o que já vem
- **Persona:** compradora
- **Aceite:** Dado o tamanho que faltou parte do período · Quando prevê · Então o ritmo usa só os dias com peça e desconta o saldo e o que já vem
- **Teste:** `tests/Feature/Domain/Loja/OrcamentoEPrevisaoTest.php`
- **Regressão que defende:** achar que não vende o que só faltou
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-476 · A época do ano vem da categoria no ano passado, entre metade e o dobro
- **Persona:** compradora
- **Aceite:** Dado a venda da categoria no ano passado · Quando prevê · Então a época corrige entre metade e o dobro; sem histórico, vale 1
- **Teste:** `tests/Feature/Domain/Loja/OrcamentoEPrevisaoTest.php`
- **Regressão que defende:** comprar verão no inverno
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-477 · Peça nova pela parecida: o que ela vendeu nos primeiros dias, por tamanho e loja, com o ajuste da compradora
- **Persona:** compradora
- **Aceite:** Dado peça nova sem venda · Quando escolhe a parecida e o ajuste · Então vê por loja e tamanho o que ela vendeu nos primeiros dias e quanto comprar (IA-G02)
- **Teste:** `tests/Feature/Domain/Loja/OrcamentoEPrevisaoTest.php`
- **Regressão que defende:** comprar peça nova no escuro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-478 · A loja fica num grupo só, e só entram lojas da própria empresa
- **Persona:** dona da rede
- **Aceite:** Dado os grupos · Quando põe a loja em outro grupo · Então ela sai do primeiro; loja de fora é recusada
- **Teste:** `tests/Feature/Domain/Loja/GruposEComparacaoTest.php`
- **Regressão que defende:** loja em dois grupos
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-479 · Pôr a peça no grupo põe em todas as lojas dele; tirar deixa a loja que ainda tem saldo
- **Persona:** dona da rede
- **Aceite:** Dado a peça e o grupo · Quando põe ou tira · Então entra em todas as lojas dele, e fica na que ainda tem saldo
- **Teste:** `tests/Feature/Domain/Loja/GruposEComparacaoTest.php`
- **Regressão que defende:** peça com saldo que some do caixa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-480 · Sugere juntar as lojas que vendem a mesma mistura, mesmo de tamanhos diferentes
- **Persona:** dona da rede
- **Aceite:** Dado a venda de 120 dias · Quando pede a sugestão · Então junta as lojas de mistura parecida, mesmo de tamanhos diferentes, e diz o que vendem mais (IA-G04)
- **Teste:** `tests/Feature/Domain/Loja/GruposEComparacaoTest.php`
- **Regressão que defende:** juntar pela loja grande e não pelo que vende
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-481 · O crescimento da rede só conta loja que já vendia no ano passado
- **Persona:** dona da rede
- **Aceite:** Dado uma loja nova · Quando compara com o ano passado · Então ela aparece à parte e fora do crescimento
- **Teste:** `tests/Feature/Domain/Loja/GruposEComparacaoTest.php`
- **Regressão que defende:** abrir loja parecer que vendeu mais
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-482 · [T0] compara só as lojas da pessoa e da empresa dela, e a margem usa o custo do lote
- **Persona:** outra empresa
- **Aceite:** Dado a gerente de uma loja, a vizinha ou a chave desligada · Quando compara · Então vê só as próprias, e a margem usa o custo do lote
- **Teste:** `tests/Feature/Domain/Loja/GruposEComparacaoTest.php`
- **Regressão que defende:** margem alheia à mostra
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-500 · O pedido de 12 peças digitado na grade sai a 45,00, e o estoque baixa por tamanho e cor
- **Persona:** vendedora de atacado
- **Aceite:** Dado a peça de 50,00 e a faixa de 12 peças a 10% · Quando digita 5, 3, 2 e 2 na grade · Então a venda sai a 45,00 cada, 540,00, e o estoque baixa por tamanho e cor
- **Teste:** `tests/Feature/Domain/Loja/PedidoPorGradeTest.php`
- **Regressão que defende:** digitar o pedido linha a linha
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-501 · A faixa parte da tabela da venda e não soma com a promoção: vale o menor preço
- **Persona:** vendedora de atacado
- **Aceite:** Dado a tabela do cliente a 40,00 ou a promoção a 42,50 · Quando chega na faixa · Então o preço é 36,00 na tabela, e 42,50 na promoção, porque os descontos não se somam
- **Teste:** `tests/Feature/Domain/Loja/PedidoPorGradeTest.php`
- **Regressão que defende:** vender com dois descontos
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-502 · Quantidade que saiu da faixa, ou faixa mudada com a venda aberta, é recusada com o preço certo
- **Persona:** vendedora de atacado
- **Aceite:** Dado a quantidade que saiu da faixa, ou a faixa mudada · Quando grava · Então é recusada com o preço certo e o estoque não mexe
- **Teste:** `tests/Feature/Domain/Loja/PedidoPorGradeTest.php`
- **Regressão que defende:** levar 11 pelo preço de 12
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-503 · As faixas são da gerente, em ordem, e o desconto só cresce
- **Persona:** gerente
- **Aceite:** Dado as faixas · Quando grava fora de ordem, repetidas ou com desconto que cai · Então a ordem é acertada e as outras são recusadas; a vendedora não muda
- **Teste:** `tests/Feature/Domain/Loja/PedidoPorGradeTest.php`
- **Regressão que defende:** levar mais e pagar mais caro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-504 · Com a trava de preço ligada, quem não pode mudar preço vende pela faixa, e não abaixo dela
- **Persona:** vendedora sem permissão de mudar preço
- **Aceite:** Dado a trava de preço ligada · Quando vende pela faixa · Então passa; 1 peça por 45,00 é recusada
- **Teste:** `tests/Feature/Domain/Loja/PedidoPorGradeTest.php`
- **Regressão que defende:** trava barrar o preço de atacado
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-505 · [T0] desligada a tela não recebe nada e a rota responde 404; a vizinha não abre a grade nem usa as faixas
- **Persona:** outra empresa
- **Aceite:** Dado a chave desligada · Quando abre a venda · Então a tela é a de sempre e a rota responde 404; a vizinha não abre a grade nem vê as faixas
- **Teste:** `tests/Feature/Domain/Loja/PedidoPorGradeTest.php`
- **Regressão que defende:** preço de uma empresa em outra
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-510 · O nível multiplica os pontos da venda, e a compra que faz subir conta na próxima
- **Persona:** cliente fiel
- **Aceite:** Dado Prata em 500,00 (1,5×) e Ouro em 1.000,00 (2×) · Quando compra · Então 101,00 dão 75 pontos com Prata, e a compra que faz subir conta na próxima
- **Teste:** `tests/Feature/Domain/Loja/FidelidadePorNivelTest.php`
- **Regressão que defende:** ponto contado com o nível errado
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-511 · Só conta o período, e o que foi devolvido não conta
- **Persona:** dona da loja
- **Aceite:** Dado o período de 12 ou 24 meses · Quando a compra é antiga ou foi devolvida · Então não conta para o nível
- **Teste:** `tests/Feature/Domain/Loja/FidelidadePorNivelTest.php`
- **Regressão que defende:** subir de nível com compra devolvida
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-512 · Devolver tira os pontos com o nível daquela venda, mesmo que a cliente tenha subido ou a loja desligado
- **Persona:** cliente fiel
- **Aceite:** Dado venda feita com Prata · Quando devolve depois de virar Ouro, ou com a chave já desligada · Então saem os pontos que aquela venda deu
- **Teste:** `tests/Feature/Domain/Loja/FidelidadePorNivelTest.php`
- **Regressão que defende:** tirar ponto a mais na devolução
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-513 · A tela mostra o nível de cada cliente e quanto falta, e os níveis fazem sentido
- **Persona:** dona da loja
- **Aceite:** Dado as clientes · Quando abre a tela · Então vê o nível, o comprado e quanto falta; níveis repetidos, ou que pedem mais e dão menos, são recusados
- **Teste:** `tests/Feature/Domain/Loja/FidelidadePorNivelTest.php`
- **Regressão que defende:** nível que não vale a pena alcançar
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-514 · [T0] desligada os pontos são os de sempre e a tela responde 404; compra e nível da vizinha não entram
- **Persona:** outra empresa
- **Aceite:** Dado a chave desligada · Quando vende · Então os pontos são os de sempre e a tela responde 404; compra da vizinha não conta
- **Teste:** `tests/Feature/Domain/Loja/FidelidadePorNivelTest.php`
- **Regressão que defende:** nível com compra de outra empresa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-520 · O segmento por tempo, valor, tamanho, categoria e coleção traz só quem atende a tudo
- **Persona:** gerente
- **Aceite:** Dado filtros de tempo, valor, tamanho, categoria e coleção · Quando monta o segmento · Então entra só quem atende a todos; peça devolvida não diz o tamanho, a ficha diz
- **Teste:** `tests/Feature/Domain/Loja/CampanhasDaLojaTest.php`
- **Regressão que defende:** chamar para calça 42 quem devolveu a 42
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-521 · Quem recusou nunca entra, quem não respondeu só se a pessoa pedir, e a prévia diz quantas ficam de fora
- **Persona:** gerente
- **Aceite:** Dado quem recusou e quem não respondeu · Quando vê a prévia · Então quem recusou nunca entra, quem não respondeu só se pedir, e os números dizem quantas ficaram de fora
- **Teste:** `tests/Feature/Domain/Loja/CampanhasDaLojaTest.php`
- **Regressão que defende:** mensagem a quem não autorizou
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-522 · A campanha traz a mensagem com o nome, nada é enviado, e quem já foi chamada vai para o fim
- **Persona:** vendedora
- **Aceite:** Dado a campanha · Quando abre a lista · Então cada uma tem a mensagem com o nome, nada é enviado, e a já chamada vai para o fim; clique duplo marca uma vez
- **Teste:** `tests/Feature/Domain/Loja/CampanhasDaLojaTest.php`
- **Regressão que defende:** chamar a mesma cliente duas vezes
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-523 · A lista do dia traz o motivo e o texto: aniversário, peça nova do tamanho, crédito e quem sumiu
- **Persona:** vendedora
- **Aceite:** Dado aniversário, peça nova no tamanho, crédito parado e quem sumiu · Quando abre o dia · Então cada cliente aparece uma vez, com o motivo e o texto (IA-M02)
- **Teste:** `tests/Feature/Domain/Loja/CampanhasDaLojaTest.php`
- **Regressão que defende:** lista sem dizer por que chamar
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-524 · Quem foi chamada sai da lista do dia por 30 dias
- **Persona:** vendedora
- **Aceite:** Dado a cliente chamada hoje · Quando abre a lista nos 30 dias seguintes · Então ela não aparece
- **Teste:** `tests/Feature/Domain/Loja/CampanhasDaLojaTest.php`
- **Regressão que defende:** cansar a cliente
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-525 · A vendedora chama e marca, mas não cria campanha; quem só vê os próprios clientes só recebe os próprios
- **Persona:** vendedora
- **Aceite:** Dado quem só vê os próprios clientes · Quando abre a campanha · Então vê só os seus; vendedora marca, mas não cria nem exclui
- **Teste:** `tests/Feature/Domain/Loja/CampanhasDaLojaTest.php`
- **Regressão que defende:** ver a carteira da colega
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-526 · [T0] desligada responde 404, e a vizinha não vê a campanha nem os clientes da outra
- **Persona:** outra empresa
- **Aceite:** Dado a chave desligada ou a vizinha · Quando abre, conta ou marca · Então 404
- **Teste:** `tests/Feature/Domain/Loja/CampanhasDaLojaTest.php`
- **Regressão que defende:** cliente de uma empresa na lista de outra
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-530 · Pedido de apagar espera o que está aberto
- **Persona:** gerente
- **Aceite:** Dado cliente com peça separada, pedido na rua, ordem de serviço ou devolução pelo correio em aberto · Quando pede para apagar os dados · Então a ficha diz cada motivo e nada é apagado; o que é da empresa vizinha não conta
- **Teste:** `tests/Feature/Domain/Loja/DadosDoClienteTest.php`
- **Regressão que defende:** apagar nome e endereço de quem ainda tem peça para receber
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-531 · Apagar alcança CRM e mensalidade
- **Persona:** gerente
- **Aceite:** Dado ligações do CRM e telefone copiado na mensalidade · Quando apaga · Então os dois saem, inclusive a ligação achada só pelo telefone; sem CPF, a ficha e o registro dizem que as conversas com a Jana não foram verificadas
- **Teste:** `tests/Feature/Domain/Loja/DadosDoClienteTest.php`
- **Regressão que defende:** dizer que apagou e o telefone continuar gravado
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-532 · Última peça guardada não sai no caixa
- **Persona:** vendedora
- **Aceite:** Dado loja B com 2 peças, as 2 guardadas para clientes de outra loja ou do site · Quando o caixa da B vende 1 · Então a venda é recusada e o saldo segue 2, mesmo com venda sem estoque ligada; editar uma venda para levar a peça guardada também é recusado
- **Teste:** `tests/Feature/Domain/Loja/PecaDeOutraLojaTest.php`
- **Regressão que defende:** a cliente chegar e a peça dela já ter saído
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-533 · Sem reserva, o caixa vende como antes
- **Persona:** vendedora
- **Aceite:** Dado peça livre, ou a chave desligada · Quando vende · Então nada muda
- **Teste:** `tests/Feature/Domain/Loja/PecaDeOutraLojaTest.php`
- **Regressão que defende:** caixa travado em loja que não usa a função
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-534 · A mesma nota não entra duas vezes
- **Persona:** compradora
- **Aceite:** Dado a nota lançada pelo XML, pela foto ou digitada com o número · Quando ela chega por outro caminho · Então é recusada e a tela diz em qual compra está; só com a confirmação da pessoa entra (4 → 8 peças); de outro fornecedor ou outra empresa, entra direto
- **Teste:** `tests/Feature/Domain/Loja/EntradaXmlTest.php`
- **Regressão que defende:** estoque e conta a pagar em dobro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-535 · Foto sem número, clique repetido
- **Persona:** compradora
- **Aceite:** Dado uma foto sem número de nota · Quando o mesmo envio chega duas vezes · Então há uma compra de 81,00, e não duas; outra foto grava outra
- **Teste:** `tests/Feature/Domain/Loja/IaDaLojaTest.php`
- **Regressão que defende:** duas compras do mesmo papel
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-536 · Duas folhas em rascunho
- **Persona:** gerente
- **Aceite:** Dado dívida de 140,00 com 100,00 já postos numa folha em rascunho · Quando abre outra folha · Então ela sugere 40,00, e não 140,00
- **Teste:** `tests/Feature/Domain/Loja/CompraDaFuncionariaTest.php`
- **Regressão que defende:** descontar a mesma compra duas vezes do salário
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-537 · A folha não desconta mais do que a dívida
- **Persona:** gerente
- **Aceite:** Dado a folha com desconto maior que o que ainda se deve · Quando finaliza · Então é recusada com o motivo e nada é gravado
- **Teste:** `tests/Feature/Domain/Loja/CompraDaFuncionariaTest.php`
- **Regressão que defende:** salário descontado a mais
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-538 · Devolvida antes da entrega volta para a loja certa
- **Persona:** gerente
- **Aceite:** Dado peça vendida na A saindo da B (B 3 → 2) e devolvida na A antes de sair da B · Quando a separação sai da fila · Então A fica 0 e B 3; o que a cliente não devolveu não é mexido
- **Teste:** `tests/Feature/Domain/Loja/PecaDeOutraLojaTest.php`
- **Regressão que defende:** saldo na loja onde a peça não está
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-539 · Rascunho pago com Pix
- **Persona:** vendedora
- **Aceite:** Dado um rascunho · Quando vira venda com Pix no caixa · Então espera a confirmação do banco, como a venda nova
- **Teste:** `tests/Feature/Domain/Loja/PixConfirmadoNoCaixaTest.php`
- **Regressão que defende:** concluir sem o dinheiro por dentro do rascunho
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-540 · Pix não entra na venda sem internet
- **Persona:** vendedora
- **Aceite:** Dado venda guardada sem internet com Pix · Quando sobe · Então é recusada com o motivo, sem gravar
- **Teste:** `tests/Feature/Domain/Loja/PixConfirmadoNoCaixaTest.php`
- **Regressão que defende:** venda paga com Pix que ninguém confirmou
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-541 · Pix de venda desfeita volta para a lista
- **Persona:** vendedora
- **Aceite:** Dado um Pix de 80,00 usado numa venda · Quando o pagamento é removido, a venda é cancelada ou excluída · Então ele volta a ser oferecido, sem prazo, até alguém usar
- **Teste:** `tests/Feature/Domain/Loja/PixConfirmadoNoCaixaTest.php`
- **Regressão que defende:** dinheiro recebido que some da tela
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-542 · Sinal no turno do caixa
- **Persona:** vendedora
- **Aceite:** Dado turno aberto com 100,00 · Quando recebe 50,00 de sinal em dinheiro · Então a gaveta mostra 150,00; a venda de 240,00 leva a 340,00, e o sinal devolvido sai; o fechamento lança 240,00 de receita, uma vez; sem turno aberto, a tela mostra o sinal à parte
- **Teste:** `tests/Feature/Domain/Loja/ReservasEPedidosTest.php`
- **Regressão que defende:** gaveta que não bate e sinal contado como venda
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-543 · Sinal retido é receita
- **Persona:** gerente
- **Aceite:** Dado reserva cancelada com o sinal retido · Quando cancela · Então o Financeiro ganha uma receita de 50,00 já recebida, uma só; sinal devolvido, de crédito ou que virou venda não gera
- **Teste:** `tests/Feature/Domain/Loja/ReservasEPedidosTest.php`
- **Regressão que defende:** dinheiro que ficou com a loja sem aparecer no resultado
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-544 · O gasto da IA é da empresa
- **Persona:** dona da loja
- **Aceite:** Dado as quatro funções de IA da loja · Quando respondem · Então o custo fica gravado na empresa e conta no teto em reais
- **Teste:** `tests/Feature/Domain/Loja/IaDaLojaTest.php`
- **Regressão que defende:** gasto sem dono e teto que nunca chega
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-545 · Não desliga com trabalho aberto
- **Persona:** dona da loja
- **Aceite:** Dado falta de transferência, separação, condicional, contagem, reserva, consignado ou devolução pelo correio em aberto · Quando desliga pela tela, desfaz ou usa o comando · Então é recusado com a conta do que falta; terminado, desliga; o que é da vizinha não segura
- **Teste:** `tests/Feature/Domain/Loja/RegrasNaTelaTest.php`
- **Regressão que defende:** peça e dinheiro presos atrás de tela que sumiu
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-546 · O que não impede de desligar
- **Persona:** dona da loja
- **Aceite:** Dado reserva e pedido ligados · Quando desliga um deles · Então pode, porque a tela segue; o último é recusado. Vale-presente com saldo só avisa quantos e quanto (2 vales, R$ 135,50). Trocar o número segue livre
- **Teste:** `tests/Feature/Domain/Loja/RegrasNaTelaTest.php`
- **Regressão que defende:** trava onde não precisa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-547 · Peça simples no site soma todas as lojas
- **Persona:** dona da loja
- **Aceite:** Dado peça sem tamanho que nunca passou pelo local do site e 3 peças em outra loja · Quando o saldo é enviado · Então vai 3, e não 0
- **Teste:** `tests/Feature/Domain/Loja/SaldoDoCanalTest.php`
- **Regressão que defende:** site sem estoque com peça na loja
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-548 · Mercado Livre desligado, SKU como antes
- **Persona:** dona da loja
- **Aceite:** Dado a chave `saldo_no_mercado_livre` desligada · Quando chega pedido de anúncio com tamanhos · Então é recusado como antes; ligada, casa pelo SKU
- **Teste:** `tests/Feature/Domain/Loja/SaldoDoCanalTest.php`
- **Regressão que defende:** mudar quem não ligou a função
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-549 · Venda sem internet só com a chave da loja
- **Persona:** vendedora
- **Aceite:** Dado empresa que só tem a venda sem internet do servidor · Quando vende · Então a tela não ganha nada e a venda não ganha anotação
- **Teste:** `tests/Feature/Domain/Loja/VendaSemInternetTest.php`
- **Regressão que defende:** mudar quem não ligou a função
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-550 · Uma empresa com problema não para as outras
- **Persona:** suporte
- **Aceite:** Dado erro ao soltar as reservas de uma empresa · Quando o comando da noite roda · Então as outras têm as reservas vencidas soltas, o erro é registrado e o comando termina com falha
- **Teste:** `tests/Feature/Domain/Loja/ReservasEPedidosTest.php`
- **Regressão que defende:** peça presa em todas as lojas por causa de uma
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-560 · O pedido que vem pelo link da vendedora é dela
- **Persona:** vendedora
- **Aceite:** Dado o link da Ana no catálogo · Quando a loja cola a mensagem do pedido (2 P a 80,00) e conclui · Então a venda de 160,00 sai com a Ana na comissão, e a página pública não mostra o nome dela
- **Teste:** `tests/Feature/Domain/Loja/LinkDaVendedoraTest.php`
- **Regressão que defende:** venda da vendedora na comissão de quem está no caixa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-561 · Link trocado ou desligado para de valer
- **Persona:** gerente
- **Aceite:** Dado um link em uso · Quando troca ou desliga · Então o código antigo não diz mais de quem é o pedido; a vendedora só mexe no dela, e o código de uma empresa não vale em outra
- **Teste:** `tests/Feature/Domain/Loja/LinkDaVendedoraTest.php`
- **Regressão que defende:** pedido indo para quem saiu, ou para outra empresa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-562 · O extrato do canal entra pelas colunas que a pessoa aponta
- **Persona:** dona da loja
- **Aceite:** Dado CSV ou Excel com título na 3ª linha · Quando aponta pedido, valor, comissão, frete, líquido e data · Então 6 linhas entram, a do total fica de fora com o motivo, a escolha fica guardada e o mesmo arquivo de novo não repete nada
- **Teste:** `tests/Feature/Domain/Loja/RepasseDoMarketplaceTest.php`
- **Regressão que defende:** repasse contado em dobro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-563 · O que o canal pagou, não pagou e cobrou diferente
- **Persona:** dona da loja
- **Aceite:** Dado 12% + 6,00 combinados e seis pedidos somando 600,00 · Quando importa o extrato · Então vê um pago certo, um com 3,00 de comissão a mais, um não pago, um no prazo, um devolvido e um com 20,00 a menos; repassado 285,80, comissão 64,20, e nenhum lançamento criado
- **Teste:** `tests/Feature/Domain/Loja/RepasseDoMarketplaceTest.php`
- **Regressão que defende:** marketplace que não paga e ninguém vê
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-564 · Extrato importado errado se desfaz
- **Persona:** dona da loja
- **Aceite:** Dado coluna trocada · Quando desfaz · Então as linhas dele saem e o arquivo pode entrar de novo
- **Teste:** `tests/Feature/Domain/Loja/RepasseDoMarketplaceTest.php`
- **Regressão que defende:** conferência presa num erro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-565 · [T0] O repasse é da empresa e da loja da pessoa
- **Persona:** dona da loja
- **Aceite:** Dado pedido de outra loja e a empresa vizinha · Quando abre a tela ou tenta desfazer · Então não vê nem mexe; desligada, 404
- **Teste:** `tests/Feature/Domain/Loja/RepasseDoMarketplaceTest.php`
- **Regressão que defende:** venda de uma empresa na tela da outra
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-566 · Cada etiqueta de RFID conta uma vez
- **Persona:** quem conta
- **Aceite:** Dado 5 P e 5 M no saldo e a leitora achando 3 P e 1 M várias vezes · Quando cola as leituras em duas passadas · Então conta 3 e 1, mostra as desconhecidas, e o saldo só muda na aprovação (5 → 3 e 5 → 1)
- **Teste:** `tests/Feature/Domain/Loja/InventarioPorRfidTest.php`
- **Regressão que defende:** a mesma peça contada a cada leitura
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-567 · Etiqueta ligada à peça, e recontagem que libera
- **Persona:** quem conta
- **Aceite:** Dado etiqueta já lida · Quando manda contar a peça de novo · Então a etiqueta vale outra vez; etiqueta de outra peça só muda com confirmação
- **Teste:** `tests/Feature/Domain/Loja/InventarioPorRfidTest.php`
- **Regressão que defende:** recontagem que dá zero, ou etiqueta trocada sem querer
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-568 · [T0] RFID fora do setor, da vizinha e desligado
- **Persona:** quem conta
- **Aceite:** Dado contagem de uma marca, etiqueta da vizinha e chave desligada · Quando lê · Então a de fora não conta, a da vizinha é desconhecida, e desligada a rota dá 404
- **Teste:** `tests/Feature/Domain/Loja/InventarioPorRfidTest.php`
- **Regressão que defende:** contagem misturando setor ou empresa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-569 · Conversão por hora
- **Persona:** gerente
- **Aceite:** Dado 20 entradas às 10h com 4 vendas e 30 às 11h com 3 · Quando digita · Então lê 20%, 10% e 14% no total; a venda das 15h sem contagem e o pedido do site ficam fora
- **Teste:** `tests/Feature/Domain/Loja/EntradasNaLojaTest.php`
- **Regressão que defende:** conversão inflada por venda que não passou pela porta
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-570 · O arquivo do contador
- **Persona:** gerente
- **Aceite:** Dado leituras de 15 em 15 minutos · Quando envia o arquivo duas vezes · Então as da mesma hora se somam uma vez só, e a linha que não dá para ler é contada
- **Teste:** `tests/Feature/Domain/Loja/EntradasNaLojaTest.php`
- **Regressão que defende:** gente em dobro ao reenviar
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-571 · [T0] O contador manda pela API
- **Persona:** gerente
- **Aceite:** Dado o token da empresa no Connector · Quando o contador manda as leituras e reenvia · Então a hora fica com 20; loja de fora, hora futura e token da vizinha são recusados
- **Teste:** `tests/Feature/Domain/Loja/EntradasNaLojaTest.php`
- **Regressão que defende:** entrada gravada na loja de outra empresa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-572 · Ordem com a grade inteira, e o tecido sai do saldo ao ir para a facção
- **Persona:** dona da confecção
- **Aceite:** Dado 40 m de malha, 10 M (1,5 m) e 5 GG (2 m) · Quando cria e manda · Então em rascunho nada muda; mandado, a malha fica em 15 m e 25 m (250,00) aparecem com a facção, uma vez só
- **Teste:** `tests/Feature/Domain/Loja/FaccaoTest.php`
- **Regressão que defende:** tecido que saiu e ainda conta como nosso
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-573 · Retorno em partes, com perda
- **Persona:** dona da confecção
- **Aceite:** Dado 6 M boas e depois 3 M boas, 1 perdida e 5 GG · Quando grava · Então entram 9 M e 5 GG a 23,00, 28,00 e 28,00, somando 362,00 = 250,00 de tecido + 112,00 de facção
- **Teste:** `tests/Feature/Domain/Loja/FaccaoTest.php`
- **Regressão que defende:** custo da perda sumindo
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-574 · A mão de obra a pagar, uma vez por retorno
- **Persona:** dona da confecção
- **Aceite:** Dado 8,00 por peça boa · Quando voltam 6 e depois 8 boas · Então há duas contas a pagar, 48,00 e 64,00, com um título cada; o reenvio não cria outra
- **Teste:** `tests/Feature/Domain/Loja/FaccaoTest.php`
- **Regressão que defende:** pagar a facção duas vezes
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-575 · Corte que gastou mais, retorno só com perda e desistência
- **Persona:** dona da confecção
- **Aceite:** Dado 8 m gastos em vez de 6 e 2 de 4 peças perdidas · Quando voltam 2 boas · Então cada uma custa 48,00; cancelar antes de voltar peça devolve o tecido ao mesmo lote
- **Teste:** `tests/Feature/Domain/Loja/FaccaoTest.php`
- **Regressão que defende:** custo errado e tecido perdido no cancelamento
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-576 · [T0] A ordem é da loja e da empresa
- **Persona:** dona da confecção
- **Aceite:** Dado pessoa de outra loja ou da vizinha · Quando tenta receber ou cancelar · Então 404; com tecido na facção a chave não desliga
- **Teste:** `tests/Feature/Domain/Loja/FaccaoTest.php`
- **Regressão que defende:** estoque mexido por quem não é da loja
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-577 · A Jana responde o que mais vendeu, por tamanho
- **Persona:** dona da loja
- **Aceite:** Dado o fim de semana com 5 peças 42 e 2 peças 40 · Quando pergunta "o que mais vendeu no fim de semana, por tamanho?" · Então a ferramenta da conversa devolve 42 com 5 (450,00) e 40 com 2 (200,00), igual à tela Mais vendidas, e o saldo de agora
- **Teste:** `tests/Feature/Domain/Loja/PerguntarSobreALojaTest.php`
- **Regressão que defende:** resposta inventada
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-578 · [T0] A Jana só vê o que a pessoa vê
- **Persona:** dona da loja
- **Aceite:** Dado pessoa sem o relatório de estoque, de outra loja ou de outra empresa · Quando pergunta · Então não vê; a empresa nunca vem do pedido, e desligada a ferramenta não existe
- **Teste:** `tests/Feature/Domain/Loja/PerguntarSobreALojaTest.php`
- **Regressão que defende:** venda de outra loja contada na conversa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-579 · A foto aprovada entra e a original volta
- **Persona:** vendedora
- **Aceite:** Dado peça com foto · Quando aprova a arrumada, duas vezes, e volta · Então a primeira de todas está de novo no cadastro, sem arquivo apagado
- **Teste:** `tests/Feature/Domain/Loja/FotoDaPecaTest.php`
- **Regressão que defende:** perder a foto original
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-580 · Foto do aparelho guarda o original dela
- **Persona:** vendedora
- **Aceite:** Dado foto do celular · Quando aprova · Então as duas ficam guardadas; arquivo que não é foto é recusado, e "voltar" não passa por cima de foto trocada no cadastro depois
- **Teste:** `tests/Feature/Domain/Loja/FotoDaPecaTest.php`
- **Regressão que defende:** original perdido e arquivo perigoso no servidor
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-581 · [T0] A foto é da empresa
- **Persona:** vendedora
- **Aceite:** Dado a vizinha, quem não edita produto, ou a chave desligada · Quando manda a foto · Então 404, 403 e 404
- **Teste:** `tests/Feature/Domain/Loja/FotoDaPecaTest.php`
- **Regressão que defende:** trocar foto de outra empresa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-590 · multa e juros ao receber a dívida pela ficha
- **Persona:** operadora do caixa
- **Aceite:** Dado `juros_no_crediario` ligada (2% e 8% ao mês) e uma venda de 100,00 com 40 dias de atraso · Quando recebe pela ficha da cliente · Então a janela mostra e cobra 112,67 (100,00 + 2,00 + 10,67), a venda fica paga, a cliente não ganha crédito e o acréscimo entra uma vez, à parte
- **Teste:** `tests/Feature/Domain/Loja/JurosNaFichaENaVendaTest.php`
- **Regressão que defende:** o atraso cobrado só na tela do Financeiro: na ficha, 100,00 quitavam tudo
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-591 · pagar menos abate primeiro a multa e os juros
- **Persona:** operadora do caixa
- **Aceite:** Dado a mesma dívida de 112,67 · Quando a cliente paga 60,00 e volta 15 dias depois · Então 47,33 abatem o principal, sobram 52,67, e depois 54,78 quita, sem multa de novo, igual à tela do Financeiro
- **Teste:** `tests/Feature/Domain/Loja/JurosNaFichaENaVendaTest.php`
- **Regressão que defende:** duas telas com contas diferentes para a mesma dívida
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-592 · multa e juros no pagamento da venda
- **Persona:** vendedora no caixa
- **Aceite:** Dado uma venda vencida · Quando paga pela lista de vendas ou pela tela antiga · Então as duas propõem 112,67, recusam valor acima e gravam igual
- **Teste:** `tests/Feature/Domain/Loja/JurosNaFichaENaVendaTest.php`
- **Regressão que defende:** pagar pela venda era o caminho para não pagar o atraso
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-593 · dispensar multa e juros pede permissão
- **Persona:** gerente
- **Aceite:** Dado a dívida em atraso · Quando alguém sem `financeiro.juros.dispensar` pede para dispensar · Então recebe 403; quem tem a permissão recebe 100,00 e fica escrito quanto dispensou
- **Teste:** `tests/Feature/Domain/Loja/JurosNaFichaENaVendaTest.php`
- **Regressão que defende:** desconto de juros dado por quem não pode, sem registro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-594 · várias dívidas em atraso de uma vez, e desfazer
- **Persona:** operadora do caixa
- **Aceite:** Dado 100,00 há 40 dias e 50,00 há 10 dias · Quando recebe 165,00 · Então cada uma leva a sua multa e os seus juros, na ordem do vencimento; apagar o recebimento devolve a dívida inteira
- **Teste:** `tests/Feature/Domain/Loja/JurosNaFichaENaVendaTest.php`
- **Regressão que defende:** acréscimo da dívida errada; recebimento apagado que deixava a dívida menor
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-595 · chave desligada: receber continua como era
- **Persona:** lojista que não cobra atraso
- **Aceite:** Dado `juros_no_crediario` desligada, ou a dívida em dia · Quando recebe · Então cobra só o principal e a tela não muda; a empresa vizinha não é tocada
- **Teste:** `tests/Feature/Domain/Loja/JurosNaFichaENaVendaTest.php`
- **Regressão que defende:** loja que não pediu a regra passar a cobrar
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-596 · crediário recebido entra no turno do caixa
- **Persona:** operadora do caixa
- **Aceite:** Dado `crediario` ligada e o turno aberto com 100,00 · Quando a cliente que deve 80,00 entrega 100,00 · Então a gaveta espera 200,00 (os 20,00 viram saldo da cliente); apagar o recebimento volta a 100,00; com a chave desligada, nada muda
- **Teste:** `tests/Feature/Domain/Loja/FecharODiaDaLojaTest.php`
- **Regressão que defende:** gaveta com dinheiro a mais no fim do dia, sem explicação
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-597 · mudar o total da venda com carnê sem refazer é recusado
- **Persona:** vendedora
- **Aceite:** Dado a chave `crediario` ligada e uma venda de 100,00 em parcelas · Quando salva a edição com 60,00 sem parcelas novas · Então é recusada com "Esta venda tem carnê em N parcelas: refaça as parcelas" e nada muda
- **Teste:** `tests/Feature/Domain/Loja/EditarVendaComCarneTest.php`
- **Regressão que defende:** o carnê entregue sumia e ficava uma conta só
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-598 · refazer as parcelas na edição
- **Persona:** vendedora
- **Aceite:** Dado a mesma venda · Quando salva 60,00 em 3 parcelas · Então ficam 3 × 20,00 (em 7: 6 × 8,57 + 8,58), a soma é o total e o carnê sai com as novas
- **Teste:** `tests/Feature/Domain/Loja/EditarVendaComCarneTest.php`
- **Regressão que defende:** parcelas que não somam o total da venda
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-599 · refazer com parcela já paga
- **Persona:** vendedora
- **Aceite:** Dado parcelas já pagas · Quando refaz · Então as pagas ficam como estão e só o resto é repartido (50,00 em 3: 16,66 + 16,66 + 16,68)
- **Teste:** `tests/Feature/Domain/Loja/EditarVendaComCarneTest.php`
- **Regressão que defende:** parcela paga cobrada de novo
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-600 · o dinheiro do vale-presente entra no turno
- **Persona:** operadora do caixa
- **Aceite:** Dado o turno aberto com 100,00 · Quando vende um vale de 50,00 em dinheiro, recebe 60,00 de uma venda e devolve 30,00 de um vale cancelado · Então a gaveta espera 180,00; vale no cartão conta no cartão; o fechamento não lança o vale como receita
- **Teste:** `tests/Feature/Domain/Loja/ValePresenteTest.php`
- **Regressão que defende:** caixa que sobra no dia em que se vende vale
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-601 · devolução e venda sem carnê seguem como antes
- **Persona:** vendedora
- **Aceite:** Dado uma venda com carnê · Quando devolve uma peça · Então funciona como sempre; a venda sem carnê muda de total sem pedir nada; a vizinha não mexe
- **Teste:** `tests/Feature/Domain/Loja/EditarVendaComCarneTest.php`
- **Regressão que defende:** a trava nova pegar quem não tem carnê
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-602 · a edição recusada mostra o motivo
- **Persona:** vendedora
- **Aceite:** Dado uma edição que o servidor recusa, também em venda do PDV ou com dado faltando · Quando salva · Então volta para a edição com o motivo escrito
- **Teste:** `tests/Feature/Domain/Loja/EditarVendaComCarneTest.php`
- **Regressão que defende:** erro do sistema no lugar do motivo
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-603 · salvar a edição de venda paga não apaga o pagamento
- **Persona:** vendedora com permissão de pagamento
- **Aceite:** Dado uma venda paga · Quando salva a edição sem mexer no pagamento · Então ele continua lá e a venda segue paga
- **Teste:** `tests/Feature/Domain/Loja/EditarVendaComCarneTest.php`
- **Regressão que defende:** a tela não manda os pagamentos, e o servidor entendia que era para apagar
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-604 · clique duplo vende um vale só
- **Persona:** operadora do caixa
- **Aceite:** Dado seis cliques em vender um vale de 50,00, em sequência ou ao mesmo tempo · Então nasce um vale, o dinheiro entra uma vez e todos recebem o mesmo código; envio sem chave é recusado
- **Teste:** `tests/Feature/Domain/Loja/ValePresenteTest.php`, `tests/Feature/Domain/Loja/CupomEValeDoisCaixasTest.php`
- **Regressão que defende:** seis vales de 50,00 vendidos com um pagamento
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-605 · clique duplo no resto que mexe em dinheiro ou estoque
- **Persona:** quem opera a loja
- **Aceite:** Dado seis envios iguais ao reservar em outra loja, reservar com sinal, receber ou devolver consignado, dividir a compra, mandar ajustar, criar ordem da facção, autorizar devolução pelo correio ou receber a dívida na ficha · Então conta uma vez só
- **Teste:** `tests/Feature/Domain/Loja/PecaDeOutraLojaTest.php`, `tests/Feature/Domain/Loja/ReservasEPedidosTest.php`, `tests/Feature/Domain/Loja/ConsignadoDoFornecedorTest.php`, `tests/Feature/Domain/Loja/DistribuirCompraTest.php`, `tests/Feature/Domain/Loja/AjusteEBainhaTest.php`, `tests/Feature/Domain/Loja/FaccaoTest.php`, `tests/Feature/Domain/Loja/DevolucaoPeloCorreioTest.php`, `tests/Feature/Domain/Loja/JurosNaFichaENaVendaTest.php`
- **Regressão que defende:** 60 peças recebidas no lugar de 10; 6 transferências no lugar de uma
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-606 · cupom e campanha recusam lista no lugar da data ou do código
- **Persona:** gerente
- **Aceite:** Dado o cadastro de cupom ou de campanha · Quando qualquer campo chega como lista · Então é recusado com 422 e nada é gravado
- **Teste:** `tests/Feature/Domain/Loja/ListaNoLugarDoTextoTest.php`
- **Regressão que defende:** erro do sistema (500) no cadastro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-607 · nenhuma rota da loja quebra com lista no lugar de texto
- **Persona:** quem opera a loja
- **Aceite:** Dado cada rota das telas da loja · Quando os campos chegam como lista · Então nenhuma responde erro do sistema; rota e campo novos entram na conferência sozinhos
- **Teste:** `tests/Feature/Domain/Loja/ListaNoLugarDoTextoTest.php`
- **Regressão que defende:** o mesmo descuido nas buscas, nos packs e nos períodos
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-608 · avisar antes de vender sem estoque
- **Persona:** vendedora
- **Aceite:** Dado 2 peças no estoque da loja · Quando põe 3 na venda · Então a tela avisa antes de finalizar; a venda grava onde a empresa permite (saldo −1) e é recusada onde não permite
- **Teste:** `tests/Feature/Domain/Loja/FecharODiaDaLojaTest.php`
- **Regressão que defende:** saldo negativo descoberto só na contagem
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-609 · compra a prazo numa loja e paga na outra
- **Persona:** cliente da rede
- **Aceite:** Dado limite 200,00 e compra de 150,00 na loja A · Quando paga 100,00 na loja B · Então o dinheiro entra no turno da B, o da A não muda, a dívida cai para 50,00 nas duas, e compras em qualquer loja somam no mesmo limite
- **Teste:** `tests/Feature/Domain/Loja/FecharODiaDaLojaTest.php`
- **Regressão que defende:** limite em dobro ou dinheiro no caixa da loja errada
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-610 · devolver peça de uma dívida já renegociada
- **Persona:** gerente
- **Aceite:** Dado 80,00 + 40,00 renegociados em 2 × 60,00 · Quando devolve a peça de 80,00 · Então deve 40,00; pagas as parcelas e devolvidos os 80,00, a conta zera e ela pagou 40,00, o preço da peça que ficou
- **Teste:** `tests/Feature/Domain/Loja/FecharODiaDaLojaTest.php`
- **Regressão que defende:** cobrar a peça devolvida porque a dívida mudou de número
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-611 · fechar o caixa do dia com vale e crediário
- **Persona:** operadora do caixa
- **Aceite:** Dado 100,00 na abertura, vendas de 80,00 e 50,00 em dinheiro, vale de 50,00, crediário atrasado de 112,67, parcela de 31,40 e devolução de 80,00 · Quando fecha · Então a gaveta espera 344,07, a soma dos pagamentos do dia dá o mesmo e o Financeiro não recebe nada em dobro
- **Teste:** `tests/Feature/Domain/Loja/FecharODiaDaLojaTest.php`
- **Regressão que defende:** cada peça certa sozinha e o fechamento errado no conjunto
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-612 · [T0] sem a chave, a ficha não grava limite nem prazo
- **Persona:** gerente da loja
- **Aceite:** Dado a chave `limite_de_credito` desligada aqui e ligada na vizinha · Quando digita limite 500 e prazo 45 na ficha · Então a resposta é a de sempre e o cadastro não muda; os nomes antigos seguem gravando
- **Teste:** `tests/Feature/Domain/Loja/FichaLimiteEPrazoTest.php`
- **Regressão que defende:** um limite que ninguém pediu passar a recusar venda no balcão no dia da publicação
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-613 · [T0] sem a chave, a venda a prazo passa e é recusada pela conta do núcleo
- **Persona:** vendedora no caixa
- **Aceite:** Dado limite 200 e uma venda de 160 a prazo, com a chave desligada · Quando entram 60 no Financeiro e 50 na venda · Então cabem mais 100 e depois 150, a conta do núcleo (US-FIN-096: o recebido no Financeiro também abate), e um centavo a mais é recusado
- **Teste:** `tests/Feature/Domain/Loja/LimiteDeCreditoTest.php`
- **Regressão que defende:** a conta nova mudar a recusa de quem já tem limite gravado
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-614 · sem a chave, a edição da venda em parcelas não é recusada
- **Persona:** vendedora
- **Aceite:** Dado a chave `crediario` desligada e uma venda de 100,00 em 4 parcelas · Quando salva a edição com 60,00 · Então grava, e fica uma conta de 60,00, como antes
- **Teste:** `tests/Feature/Domain/Loja/EditarVendaComCarneTest.php`
- **Regressão que defende:** empresa que não usa crediário ter a edição de venda barrada
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-615 · [T0] sem a chave, receber a dívida segue o núcleo
- **Persona:** quem recebe no balcão
- **Aceite:** Dado a chave `crediario` desligada e duas vendas de 100, a mais antiga vencendo depois · Quando recebe 150 · Então a mais antiga fica paga e a outra com 50, os títulos acompanham, e a janela mostra a mesma conta
- **Teste:** `tests/Feature/Domain/Loja/ReceberDividaDoClienteTest.php`
- **Regressão que defende:** a ordem do recebimento mudar para empresa que não pediu
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-616 · sem a chave, a tela Caixa mostra o dia inteiro
- **Persona:** gerente da loja A
- **Aceite:** Dado a chave `conferir_loja_ao_gravar` desligada · Quando quem só tem a loja A abre a Caixa · Então vê os 180,00 das duas, como sempre; o quadro por loja, que é novo, só mostra a A
- **Teste:** `tests/Feature/Domain/Loja/CaixaPorLojaTest.php`
- **Regressão que defende:** alguém perder no dia da publicação o que via ontem
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-617 · sem a chave, não há desfazer recebimento na Visão Unificada
- **Persona:** financeiro
- **Aceite:** Dado a chave `crediario` desligada · Quando tenta desfazer pelo computador · Então responde 404 e nada muda · E o botão de receber da venda propõe a parcela que vai receber (40,00 de uma venda de 100,00 em 40 e 60), com ou sem a chave (desde 2026-12-29; regra em `Sells/Index.casos.md`)
- **Teste:** `tests/Feature/Domain/Loja/EstornoPeloComputadorTest.php`
- **Regressão que defende:** função nova aparecer para empresa que não ligou
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-620 · crédito da cliente em dois caixas ao mesmo tempo paga uma venda só
- **Persona:** caixa da loja
- **Aceite:** Dado cliente com 20,00 de crédito e vendas em aberto · Quando três caixas pagam com o crédito no mesmo instante · Então uma venda recebe os 20,00, as outras são recusadas e o saldo fica em zero
- **Teste:** `tests/Feature/Domain/Loja/DuasPessoasAoMesmoTempoTest.php`
- **Regressão que defende:** o mesmo crédito pagar mais de uma venda (P53)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-621 · o mesmo crédito numa venda nova e no pagamento de outra venda, juntos
- **Persona:** caixa da loja
- **Aceite:** Dado cliente com 20,00 de crédito · Quando uma venda nova, a tela de pagamentos e o pagamento rápido usam o crédito no mesmo instante · Então só um passa e o saldo não fica negativo
- **Teste:** `tests/Feature/Domain/Loja/DuasPessoasAoMesmoTempoTest.php`
- **Regressão que defende:** cada tela conferir o saldo sem esperar a outra (P53)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-622 · duas pessoas devolvem as mesmas peças consignadas
- **Persona:** estoquista
- **Aceite:** Dado 10 peças consignadas em aberto · Quando três pedidos devolvem as 10 no mesmo instante · Então um passa, os outros são recusados, o estoque fica em zero e a nota de devolução é uma só
- **Teste:** `tests/Feature/Domain/Loja/DuasPessoasAoMesmoTempoTest.php`
- **Regressão que defende:** estoque negativo na devolução ao fornecedor (P11)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-623 · dois envios juntos em receber a venda vencida gravam uma vez
- **Persona:** caixa da loja
- **Aceite:** Dado chave de multa e juros ligada e venda de 100,00 vencida há 30 dias · Quando três pedidos recebem 110,00 no mesmo instante, no pagamento rápido, em pagamentos ou na ficha · Então entra um recebimento de 100,00 + 2,00 + 8,00
- **Teste:** `tests/Feature/Domain/Loja/DuasPessoasAoMesmoTempoTest.php`
- **Regressão que defende:** recebimento repetido por clique duplo ou dois caixas (P36)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-624 · sem nenhuma chave, dois envios juntos também gravam uma vez
- **Persona:** caixa da loja
- **Aceite:** Dado empresa sem as chaves da loja · Quando dois pedidos recebem a mesma venda no mesmo instante · Então entra um recebimento só
- **Teste:** `tests/Feature/Domain/Loja/DuasPessoasAoMesmoTempoTest.php`
- **Regressão que defende:** pagamento repetido no pagamento rápido de qualquer empresa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-625 · seis vendedoras entram na lista da vez ao mesmo tempo
- **Persona:** vendedora
- **Aceite:** Dado lista da vez aberta e vazia · Quando seis vendedoras entram juntas, quatro vezes seguidas · Então todas entram, cada uma com o seu lugar
- **Teste:** `tests/Feature/Domain/Loja/DuasPessoasAoMesmoTempoTest.php`
- **Regressão que defende:** entrada perdida por trava do banco (deadlock)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-626 · pelo app, a parcela vencida custa principal, multa e juros
- **Persona:** financeiro da loja
- **Aceite:** Dado 100,00 vencida há 40 dias, multa de 2% e juros de 8% ao mês · Quando a baixa é feita pelo app · Então 100,00 é recusado com a conta, 112,67 quita separando 2,00 e 10,67, em partes o acréscimo é pago primeiro, e desfazer devolve a dívida inteira
- **Teste:** `tests/Feature/Domain/Loja/MultaEmTodaPortaTest.php`
- **Regressão que defende:** o app quitar parcela vencida pelo valor sem multa (P36)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-627 · editar a venda vencida não recebe por fora da multa
- **Persona:** vendedora
- **Aceite:** Dado venda vencida, direta ou de PDV · Quando a edição manda um pagamento novo ou maior · Então é recusada com o valor devido hoje; correção sem receber a mais segue; com a chave desligada, tudo como antes
- **Teste:** `tests/Feature/Domain/Loja/MultaEmTodaPortaTest.php`
- **Regressão que defende:** PUT /pos/{id} quitar sem multa e juros (P36)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-628 · pagamento antigo não aumenta depois do vencimento por fora da multa
- **Persona:** financeiro da loja
- **Aceite:** Dado venda com pagamento feito em dia e depois vencida · Quando alguém aumenta esse pagamento, ou muda valor ou dia do que levou multa · Então é recusado, e a correção para menos segue
- **Teste:** `tests/Feature/Domain/Loja/MultaEmTodaPortaTest.php`
- **Regressão que defende:** PUT /payments/{id} quitar sem multa e juros (P36)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-629 · o link de pagamento cobra o total do dia
- **Persona:** cliente da loja
- **Aceite:** Dado parcela vencida e link enviado · Quando a cliente abre o link · Então vê e paga principal + multa + juros do dia, a cobrança de ontem é trocada pela de hoje, e a baixa separa cada parte
- **Teste:** `tests/Feature/Domain/Loja/MultaEmTodaPortaTest.php`, `tests/js/loja-link-com-multa.test.tsx`
- **Regressão que defende:** o Pix do link quitar só o principal (P36)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-630 · data de recebimento antiga não tira multa nem juros
- **Persona:** financeiro da loja
- **Aceite:** Dado parcela vencida e pessoa sem a permissão de dispensar · Quando recebe com data anterior a hoje, em cinco telas · Então é recusado com aviso; quem tem a permissão recebe
- **Teste:** `tests/Feature/Domain/Loja/MultaEmTodaPortaTest.php`
- **Regressão que defende:** escolher a data para escapar da multa (P36)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-631 · as parcelas do acordo aparecem na ficha e se recebem no balcão
- **Persona:** caixa da loja
- **Aceite:** Dado venda renegociada em 2 × 50,00 · Quando a caixa abre a ficha e recebe · Então as parcelas do acordo aparecem na dívida, o recebimento baixa a parcela, a cliente volta a comprar a prazo e, pagas todas, a venda fica paga
- **Teste:** `tests/Feature/Domain/Loja/AcordoNoBalcaoTest.php`
- **Regressão que defende:** cliente bloqueada depois de pagar o acordo (P41)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-632 · apagar o recebimento devolve a parcela ao acordo
- **Persona:** financeiro da loja
- **Aceite:** Dado parcela de acordo recebida na ficha · Quando o recebimento, ou a parte dele, é apagado · Então a parcela volta a dever, a venda deixa de estar paga, e o turno e o saldo da cliente ficam certos
- **Teste:** `tests/Feature/Domain/Loja/AcordoNoBalcaoTest.php`
- **Regressão que defende:** recebimento do acordo sem volta
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-633 · parcela de acordo vencida leva multa e juros na ficha
- **Persona:** caixa da loja
- **Aceite:** Dado parcela de acordo vencida · Quando recebe na ficha, inteira ou em partes · Então a multa entra uma vez só; pela venda trocada, a tela diz onde receber; a empresa vizinha não vê nem recebe
- **Teste:** `tests/Feature/Domain/Loja/AcordoNoBalcaoTest.php`
- **Regressão que defende:** acordo vencido recebido sem multa, ou cobrado duas vezes
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-634 · preço digitado abaixo do preço da peça conta no limite da vendedora
- **Persona:** vendedora
- **Aceite:** Dado limite de 10% e peça de 100,00 · Quando digita 50,00, 89,90, ou 95,00 com 6% no total, na venda ou no PDV · Então é recusado; 90,00 e 95,00 com 5% gravam; com a chave desligada, 50,00 grava como antes
- **Teste:** `tests/Feature/Domain/Loja/PrecoDigitadoNoLimiteTest.php`
- **Regressão que defende:** desconto escondido no preço (P16)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-635 · na edição vale a mesma conta
- **Persona:** vendedora
- **Aceite:** Dado venda em rascunho por 92,00 · Quando baixa para 84,00, soma 5% no total, inclui peça barata ou leva mais peças do preço que a gerente deu · Então é recusado; salvar sem mudar o desconto grava
- **Teste:** `tests/Feature/Domain/Loja/PrecoDigitadoNoLimiteTest.php`
- **Regressão que defende:** dar o desconto em dois passos (P16)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-636 · o preço que a loja baixou não é desconto da vendedora
- **Persona:** vendedora
- **Aceite:** Dado tabela, promoção, preço por quantidade, grupo do cliente ou preço da funcionária · Quando vende por esse preço · Então grava; 11% abaixo dele, não; orçamento feito antes de a promoção acabar ou de a etiqueta subir continua valendo
- **Teste:** `tests/Feature/Domain/Loja/PrecoDigitadoNoLimiteTest.php`
- **Regressão que defende:** recusar venda legítima (P16)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-637 · quem não pode mudar preço não tem o campo, e o servidor recusa
- **Persona:** vendedora
- **Aceite:** Dado pessoa sem a permissão de mudar preço · Quando abre a Nova venda ou manda preço menor · Então o campo não edita e o servidor recusa, também com o preço menor só no valor final ou marcado como material por medida; com a chave desligada, digita como antes
- **Teste:** `tests/Feature/Domain/Loja/PrecoDigitadoNoLimiteTest.php`
- **Regressão que defende:** trava só na tela, ou nem nela (P16)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-638 · a gerente libera o preço digitado como libera o desconto
- **Persona:** gerente
- **Aceite:** Dado venda recusada pelo preço digitado · Quando a gerente libera com a senha dela · Então vale só para aquela venda, uma vez e até o limite dela, contando a tabela da venda
- **Teste:** `tests/Feature/Domain/Loja/PrecoDigitadoNoLimiteTest.php`
- **Regressão que defende:** liberação que não enxerga o preço digitado (P16)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-639 · tabela da empresa vizinha não serve de preço
- **Persona:** vendedora
- **Aceite:** Dado tabela de preço de outra empresa · Quando a venda a usa · Então não grava; e a chave de uma empresa não muda a venda da outra
- **Teste:** `tests/Feature/Domain/Loja/PrecoDigitadoNoLimiteTest.php`
- **Regressão que defende:** [T0] preço de outra empresa como referência
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-640 · pagamento da loja B não se mexe pela loja A
- **Persona:** caixa da loja
- **Aceite:** Dado chave de conferir a loja ligada e pessoa só com a loja A · Quando recebe, edita ou apaga pagamento de venda da B, inclusive o recebimento da ficha que pagou venda da B · Então é recusado; na A segue; com a chave desligada, como antes; pagamento de outra empresa dá 404
- **Teste:** `tests/Feature/Domain/Loja/PagamentoDeOutraLojaTest.php`
- **Regressão que defende:** dinheiro de uma loja mudado por outra (M26)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-641 · venda da loja B não se exclui nem muda de entrega pela loja A
- **Persona:** caixa da loja
- **Aceite:** Dado chave de conferir a loja ligada e pessoa só com a loja A · Quando exclui a venda da B ou muda a entrega dela, na tela ou pela integração · Então é recusado e o estoque da B não muda; com a chave desligada, como antes
- **Teste:** `tests/Feature/Domain/Loja/PagamentoDeOutraLojaTest.php`
- **Regressão que defende:** a mesma falha do M26 nas portas vizinhas
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-642 · carnê recebido não volta a rascunho
- **Persona:** vendedora
- **Aceite:** Dado carnê de 4 × 25,00 com uma parcela recebida na ficha, na venda ou no Financeiro · Quando a venda é salva como rascunho ou orçamento · Então é recusada com o valor recebido; carnê sem recebimento volta a rascunho e as parcelas saem da dívida; sem a chave, como antes
- **Teste:** `tests/Feature/Domain/Loja/CarneRascunhoECreditoVencidoTest.php`
- **Regressão que defende:** dinheiro recebido sem venda
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-643 · edição recusada antes de gravar volta com o aviso
- **Persona:** vendedora
- **Aceite:** Dado pedido de edição com dado faltando · Quando o servidor recusa cedo · Então volta com o aviso e a venda não muda
- **Teste:** `tests/Feature/Domain/Loja/CarneRascunhoECreditoVencidoTest.php`
- **Regressão que defende:** erro 500 por variável que não existia
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-644 · crédito vencido ontem não paga hoje
- **Persona:** caixa da loja
- **Aceite:** Dado a chave `credito_vence_na_hora` ligada, 60,00 de crédito vencido ontem e 40,00 de sinal que não vence · Quando paga com o saldo antes da rotina da madrugada, em quatro telas · Então 41,00 é recusado, 40,00 passa, a rotina não tira de novo, e o crédito de outra cliente e da empresa vizinha não muda; com a chave desligada, o crédito vale até a rotina passar, como antes
- **Teste:** `tests/Feature/Domain/Loja/CarneRascunhoECreditoVencidoTest.php`
- **Regressão que defende:** crédito vencido usado entre a meia-noite e a rotina
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-645 · pagamento editado para crédito tira do saldo
- **Persona:** caixa da loja
- **Aceite:** Dado cliente com 50,00 de saldo e venda com 30,00 em dinheiro · Quando a edição da venda troca dinheiro por crédito, muda o valor ou troca de volta · Então o saldo acompanha, e sem saldo é recusado
- **Teste:** `tests/Feature/Domain/Loja/CarneRascunhoECreditoVencidoTest.php`
- **Regressão que defende:** venda paga com crédito que ninguém descontou, e crédito criado do nada ao apagar
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-650 · A peça sai na condicional e a nota de demonstração nasce em rascunho
- **Persona:** vendedora
- **Aceite:** Dado a chave `nota_da_condicional` e o cadastro fiscal completo · Quando saem 3 P e 1 M a 80,00 · Então há um rascunho 5.912 de 320,00, sem ICMS, com o texto da suspensão, e nenhuma nota emitida
- **Teste:** `tests/Feature/Domain/Loja/NotaDaCondicionalTest.php`
- **Regressão que defende:** peça na rua sem documento, ou nota transmitida sozinha
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-651 · No acerto, uma nota para o que voltou e outra para o que ficou
- **Persona:** vendedora
- **Aceite:** Dado a saída de 320,00 · Quando voltam 1 P e 1 M e ficam 2 P · Então há a entrada de retorno (1.913) de 160,00 e a entrada simbólica (1.913) de 160,00, que somam a saída, e as duas citam a chave da nota da saída
- **Teste:** `tests/Feature/Domain/Loja/NotaDaCondicionalTest.php`
- **Regressão que defende:** retorno sem a nota de origem, ou valor que não fecha
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-652 · Acerto em partes faz uma nota por vez
- **Persona:** vendedora
- **Aceite:** Dado uma condicional acertada em mais de um dia · Quando fecha cada acerto · Então cada um tem as suas notas, e o acerto só com venda ou só com volta faz só a que cabe
- **Teste:** `tests/Feature/Domain/Loja/NotaDaCondicionalTest.php`
- **Regressão que defende:** peça repetida em duas notas
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-653 · Cliente de outro estado, e cliente contribuinte
- **Persona:** quem cuida do fiscal da loja
- **Aceite:** Dado cliente de outro estado · Então a saída é 6.912 e a volta 2.913 · Dado cliente contribuinte do ICMS · Então a loja não prepara a volta e a tela pede a nota dele
- **Teste:** `tests/Feature/Domain/Loja/NotaDaCondicionalTest.php`
- **Regressão que defende:** CFOP do estado errado
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-654 · O prazo de 60 dias do ICMS suspenso
- **Persona:** gerente
- **Aceite:** Dado peça fora · Quando faltam 10 dias ou menos · Então a lista avisa, a mais urgente primeiro · Quando volta depois dos 60 dias · Então a nota de volta não sai por aqui e manda falar com o contador
- **Teste:** `tests/Feature/Domain/Loja/NotaDaCondicionalTest.php`
- **Regressão que defende:** nota sem imposto fora do prazo
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-655 · Sem módulo, pacote, tributação ou CNPJ, a condicional segue como hoje
- **Persona:** vendedora
- **Aceite:** Dado a falta de um deles · Quando a peça sai e volta · Então o estoque e a venda são os de sempre, não há rascunho, e a gaveta diz o que falta
- **Teste:** `tests/Feature/Domain/Loja/NotaDaCondicionalTest.php`
- **Regressão que defende:** balcão parado por causa da nota
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-656 · Cadastro incompleto deixa o rascunho parado
- **Persona:** quem cuida do fiscal da loja
- **Aceite:** Dado cliente sem CPF, ou loja com CNPJ próprio que não é emissora · Então o rascunho diz a pendência · Quando completa e clica em "Preparar nota" · Então fica pronto, sem criar outro
- **Teste:** `tests/Feature/Domain/Loja/NotaDaCondicionalTest.php`
- **Regressão que defende:** nota da filial com o CNPJ da matriz
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-657 · Desfazer leva o rascunho; nota transmitida trava
- **Persona:** gerente
- **Aceite:** Dado um acerto · Quando cancela · Então os rascunhos dele saem · Dado a nota transmitida · Quando tenta cancelar a condicional ou o acerto · Então é recusado e o estoque não muda · Cancelada a nota, a trava solta
- **Teste:** `tests/Feature/Domain/Loja/NotaDaCondicionalTest.php`
- **Regressão que defende:** nota valendo sem a peça
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-658 · Só o clique da pessoa transmite, uma vez só
- **Persona:** quem cuida do fiscal da loja
- **Aceite:** Dado um rascunho pronto · Quando clica duas vezes em Transmitir · Então vai uma nota só · Dado recusa da SEFAZ · Então continua na lista · Quem só tem `fiscal.nfe.view` recebe 403
- **Teste:** `tests/Feature/Domain/Loja/NotaDaCondicionalTest.php`
- **Regressão que defende:** nota em dobro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-659 · [T0] Chave desligada é como antes; a vizinha não vê
- **Persona:** dona da loja
- **Aceite:** Dado a chave desligada · Quando faz a condicional inteira · Então nada é gravado de nota e a tela do Fiscal dá 404 · Dado a empresa vizinha · Então não vê, não abre e não transmite
- **Teste:** `tests/Feature/Domain/Loja/NotaDaCondicionalTest.php`
- **Regressão que defende:** nota de uma empresa na outra
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-660 · A transferência sai com a nota em rascunho, pelo custo
- **Persona:** gerente
- **Aceite:** Dado lojas de CNPJ diferente e mesma raiz, com `transferencia_com_nota` · Quando vão 4 P a 10,00 e 2 M a 12,50 · Então há um rascunho 5.152 de 65,00, um só, mesmo preparando de novo
- **Teste:** `tests/Feature/Domain/Loja/TransferenciaComNotaTest.php`
- **Regressão que defende:** mercadoria na estrada sem nota, ou nota pelo preço de venda
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-661 · Mesmo CNPJ não tem nota; raiz diferente não é transferência
- **Persona:** gerente
- **Aceite:** Dado mesmo CNPJ · Então não há nota nem linha · Dado raiz diferente · Então nada é preparado e a tela diz que é venda ou outra operação; a peça vai do mesmo jeito
- **Teste:** `tests/Feature/Domain/Loja/TransferenciaComNotaTest.php`
- **Regressão que defende:** transferência falsa entre empresas
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-662 · A nota acompanha a edição, a volta para pendente e a exclusão
- **Persona:** gerente
- **Aceite:** Dado um envio de 65,00 · Quando tira 1 P · Então o rascunho vira 55,00 · Quando volta para pendente ou exclui · Então o rascunho sai
- **Teste:** `tests/Feature/Domain/Loja/TransferenciaComNotaTest.php`
- **Regressão que defende:** nota diferente do que foi no caminhão
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-663 · Nota transmitida segura a transferência
- **Persona:** gerente
- **Aceite:** Dado a nota transmitida · Quando edita, exclui ou volta para pendente · Então é recusado; concluir segue livre · Cancelada a nota, solta
- **Teste:** `tests/Feature/Domain/Loja/TransferenciaComNotaTest.php`
- **Regressão que defende:** nota valendo com outra mercadoria
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-664 · Quem recebe confere com a nota
- **Persona:** vendedora do destino
- **Aceite:** Dado 4 P e 2 M na nota · Quando conta 3 P e 2 M · Então a tela diz onde não confere, a diferença fica guardada, a nota não muda e a falta não ganha nota
- **Teste:** `tests/Feature/Domain/Loja/TransferenciaComNotaTest.php`
- **Regressão que defende:** diferença que ninguém vê
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-665 · Recebida sem contar
- **Persona:** gerente
- **Aceite:** Dado uma transferência concluída direto, sem contagem · Quando olha a nota · Então a conferência diz que ninguém contou
- **Teste:** `tests/Feature/Domain/Loja/TransferenciaComNotaTest.php`
- **Regressão que defende:** "confere" sem ninguém ter conferido
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-666 · Outro estado e o crédito do ICMS
- **Persona:** quem cuida do fiscal da loja
- **Aceite:** Dado regime normal, de SC para PR a 12% · Então é 6.152 sem ICMS · Quando escolhe levar o crédito · Então 65,00 leva 7,80 · Sem a alíquota cadastrada, é pendência
- **Teste:** `tests/Feature/Domain/Loja/TransferenciaComNotaTest.php`
- **Regressão que defende:** crédito inventado
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-667 · [T0] Chave desligada é como antes; vizinha e loja de fora não alcançam
- **Persona:** dona da rede
- **Aceite:** Dado a chave desligada · Então a transferência não grava nada de nota e a tela dá 404 · Ligada depois, a que já saiu se prepara no botão · Quem é de outra loja ou empresa recebe 404
- **Teste:** `tests/Feature/Domain/Loja/TransferenciaComNotaTest.php`
- **Regressão que defende:** nota de uma empresa na outra
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-670 · Parcela da loja A paga na B
- **Persona:** dona da rede
- **Aceite:** Dado compra de 150,00 na A · Quando paga 100,00 na B e 50,00 na A · Então a B deve à A 100,00, com o detalhe, e nenhum título é criado
- **Teste:** `tests/Feature/Domain/Loja/AcertoEntreLojasTest.php`
- **Regressão que defende:** dinheiro da A que fica na B sem registro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-671 · Troca na B de peça da A, e o crédito gasto
- **Persona:** dona da rede
- **Aceite:** Dado troca de 80,00 na B · Então a A deve à B 80,00 · Quando a cliente gasta 50,00 do crédito na A · Então a A deve 30,00 · Gastar na própria B não muda
- **Teste:** `tests/Feature/Domain/Loja/AcertoEntreLojasTest.php`
- **Regressão que defende:** troca contada duas vezes
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-672 · Devolução paga em dinheiro no caixa da outra loja
- **Persona:** dona da rede
- **Aceite:** Dado venda de 80,00 na A · Quando a B devolve o dinheiro do caixa dela · Então a A deve à B 80,00
- **Teste:** `tests/Feature/Domain/Loja/AcertoEntreLojasTest.php`
- **Regressão que defende:** gaveta da B que paga a conta da A
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-673 · Vale-presente vendido numa loja e usado na outra
- **Persona:** dona da rede
- **Aceite:** Dado vale de 100,00 da A · Quando usa 80,00 na B · Então a A deve 80,00 · Dado vale de 60,00 da A vendido no caixa da B · Então o saldo cai para 20,00 · O código inteiro do vale nunca aparece
- **Teste:** `tests/Feature/Domain/Loja/AcertoEntreLojasTest.php`
- **Regressão que defende:** peça entregue sem a loja receber
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-674 · Junta por CNPJ; mesmo CNPJ só se pedir
- **Persona:** dona da rede
- **Aceite:** Dado A e C no mesmo CNPJ, e a B que recebeu 100,00 da A e 60,00 da C · Então a B deve 160,00 a "Loja A e Loja C" · Quando pede loja por loja · Então aparecem os três pares, e a soma dos saldos é zero nas duas vistas
- **Teste:** `tests/Feature/Domain/Loja/AcertoEntreLojasTest.php`
- **Regressão que defende:** dívida entre lojas que são a mesma empresa no papel
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-675 · Acertar fecha; o que chega depois entra no próximo
- **Persona:** dona da rede
- **Aceite:** Dado 120,00 abertos · Quando acerta · Então fica fechado com 2 operações, o segundo clique é recusado e os números que mudaram com a tela aberta também · Quando chegam mais 30,00 · Então vão para o próximo, marcados, e o fechado continua 120,00
- **Teste:** `tests/Feature/Domain/Loja/AcertoEntreLojasTest.php`
- **Regressão que defende:** acerto refeito ou operação perdida
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-676 · Desfaz só o último
- **Persona:** dona da rede
- **Aceite:** Dado dois acertos · Quando tenta desfazer o primeiro · Então é recusado · Quando desfaz o último · Então as operações dele voltam a ficar abertas
- **Teste:** `tests/Feature/Domain/Loja/AcertoEntreLojasTest.php`
- **Regressão que defende:** buraco no meio dos períodos
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-677 · Recebimento apagado depois do acerto
- **Persona:** dona da rede
- **Aceite:** Dado 100,00 já acertados · Quando o recebimento é apagado · Então o próximo acerto traz os 100,00 ao contrário, e os dois juntos dão zero
- **Teste:** `tests/Feature/Domain/Loja/AcertoEntreLojasTest.php`
- **Regressão que defende:** loja pagando por dinheiro que não ficou
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-678 · Quem tem uma loja só vê o que é dela
- **Persona:** gerente da loja B
- **Aceite:** Dado operações de A com B e de A com C · Quando a gerente da B abre · Então só vê as da B e não fecha · Sem `purchase_n_sell_report.view`, 403
- **Teste:** `tests/Feature/Domain/Loja/AcertoEntreLojasTest.php`
- **Regressão que defende:** número da rede para quem é de uma loja
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-679 · [T0] Chave desligada dá 404; a vizinha não vê nem desfaz
- **Persona:** dona da rede
- **Aceite:** Dado a chave desligada · Então ver, acertar e desfazer dão 404 · Dado a empresa vizinha · Então a tela dela é vazia, e o acerto da outra dá 404
- **Teste:** `tests/Feature/Domain/Loja/AcertoEntreLojasTest.php`
- **Regressão que defende:** acerto de uma empresa na outra
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-680 · terminal liga com código de uso único e não dá acesso a mais nada
- **Persona:** gerente
- **Aceite:** Dado a chave `autoatendimento` ligada · Quando ela cria o terminal e digita o código nele · Então o aparelho monta compras só daquela loja; código usado, segredo trocado, terminal revogado ou chave desligada recebem 401, as outras telas pedem login, e a empresa vizinha recebe 404
- **Teste:** `tests/Feature/Domain/Loja/AutoatendimentoTest.php`
- **Regressão que defende:** aparelho no salão abrindo o sistema
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-681 · lê a peça com o preço do caixa
- **Persona:** cliente da loja
- **Aceite:** Dado camiseta de 80,00 com 10% de promoção · Quando passa duas · Então mostra 144,00; com leve 3 pague 2 ligado, 3 calças de 150,00 dão 300,00; código desconhecido ou peça sem saldo manda chamar a atendente, e nada sai do estoque ainda
- **Teste:** `tests/Feature/Domain/Loja/AutoatendimentoTest.php`
- **Regressão que defende:** preço do terminal diferente do preço do caixa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-682 · tirar peça só com a atendente
- **Persona:** atendente
- **Aceite:** Dado uma peça já lida · Quando o cliente pede para tirar · Então ela continua na conta até a atendente liberar da tela dela, e fica escrito quem liberou
- **Teste:** `tests/Feature/Domain/Loja/AutoatendimentoTest.php`
- **Regressão que defende:** peça na mão do cliente e fora da conta
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-683 · fecha com sacola e CPF sem expor o cliente
- **Persona:** cliente da loja
- **Aceite:** Dado 144,00 + 150,00 + 2 sacolas de 1,50 · Quando fecha com CPF · Então o pedido é de 297,00, as peças ficam guardadas, o CPF vai para a venda e nenhuma tela devolve CPF ou nome; total que mudou e CPF inválido são recusados
- **Teste:** `tests/Feature/Domain/Loja/AutoatendimentoTest.php`
- **Regressão que defende:** dado de um cliente na tela do outro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-684 · o caixa recebe pelo código, uma vez
- **Persona:** caixa
- **Aceite:** Dado o pedido de 297,00 esperando · Quando lê o QR e recebe · Então nasce uma venda de 297,00 paga, com clique duplo ou não; a tela de Reservas não mexe nele e a chave não desliga com pedido aberto
- **Teste:** `tests/Feature/Domain/Loja/AutoatendimentoTest.php`
- **Regressão que defende:** duas vendas do mesmo pedido
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-685 · Pix no terminal conclui sozinho
- **Persona:** cliente da loja
- **Aceite:** Dado o Pix confirmado no caixa ligado · Quando o banco confirma · Então a venda é gravada uma vez, sem comissão de ninguém, e o Pix fica preso a ela; antes disso nada é entregue
- **Teste:** `tests/Feature/Domain/Loja/AutoatendimentoTest.php`
- **Regressão que defende:** venda concluída sem o dinheiro na conta
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-686 · largou sem pagar, as peças voltam sozinhas
- **Persona:** gerente
- **Aceite:** Dado 10 minutos de prazo · Quando ninguém paga · Então a rotina solta as peças e cancela o Pix; Pix pago no último minuto vira venda
- **Teste:** `tests/Feature/Domain/Loja/AutoatendimentoTest.php`
- **Regressão que defende:** peça presa ou dinheiro sem venda
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-687 · conferência por amostra
- **Persona:** atendente
- **Aceite:** Dado 1 a cada 3 pedidos · Quando fecham 6 · Então um por bloco de 3 é sorteado e só é recebido depois de conferido; "diferente" pede o motivo, cancela e solta as peças
- **Teste:** `tests/Feature/Domain/Loja/AutoatendimentoTest.php`
- **Regressão que defende:** amostra que o cliente adivinha ou o caixa pula
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-688 · franqueado com contrato e lojas
- **Persona:** dona da rede
- **Aceite:** Dado a chave `franquia` ligada · Quando cadastra · Então guarda percentuais, mínimo, vencimento e lojas; loja de outro franqueado, cliente repetido, cliente ou loja da vizinha e datas trocadas são recusados
- **Teste:** `tests/Feature/Domain/Loja/FranquiaTest.php`
- **Regressão que defende:** a mesma loja cobrada por dois contratos
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-689 · o franqueado vê só o que é dele
- **Persona:** franqueado
- **Aceite:** Dado duas lojas dele · Quando abre · Então vê só a conta dele, sem fechar nem mudar; quem trabalha em uma das duas não vê nada, quem só pede não vê percentual, e a vizinha recebe 404
- **Teste:** `tests/Feature/Domain/Loja/FranquiaTest.php`
- **Regressão que defende:** um franqueado vendo a conta do outro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-690 · a conta do mês em centavos
- **Persona:** franqueado
- **Aceite:** Dado vendas de 13.580,23 e devolução de 345,67 · Quando a conta é feita a 5% e 2% · Então base 13.234,56, royalties 661,73, fundo 264,69 e cobrança 926,42, sem orçamento, outro mês nem loja de outro
- **Teste:** `tests/Feature/Domain/Loja/FranquiaTest.php`
- **Regressão que defende:** royalty sobre venda devolvida
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-691 · loja de fora por relatório, com mínimo proporcional
- **Persona:** dona da rede
- **Aceite:** Dado contrato desde 16/11 com mínimo de 500,00 · Quando digita 3.000,00 − 100,00 · Então vale o mínimo de 250,00 mais 58,00 de fundo; o arquivo soma linha a linha e diz o que ficou de fora; sem relatório não fecha
- **Teste:** `tests/Feature/Domain/Loja/FranquiaTest.php`
- **Regressão que defende:** fechar o mês sem a venda da loja de fora
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-692 · fechar congela e cobra uma vez
- **Persona:** dona da rede
- **Aceite:** Dado o mês acabado · Quando fecha duas vezes · Então há um título a receber de 926,42; mudar o contrato ou lançar venda atrasada não muda a conta, e a tela diz a diferença
- **Teste:** `tests/Feature/Domain/Loja/FranquiaTest.php`
- **Regressão que defende:** cobrança em dobro ou mudando sozinha
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-693 · desfazer só enquanto não pagou
- **Persona:** dona da rede
- **Aceite:** Dado o mês fechado · Quando desfaz · Então a cobrança é cancelada e fechar de novo lança outra; com pagamento registrado, recusa
- **Teste:** `tests/Feature/Domain/Loja/FranquiaTest.php`
- **Regressão que defende:** dinheiro recebido num título cancelado
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-694 · mais devolução que venda
- **Persona:** franqueado
- **Aceite:** Dado 100,00 vendidos e 180,00 devolvidos · Quando fecha · Então a base é zero e vale só o mínimo; sem mínimo, fecha sem cobrança
- **Teste:** `tests/Feature/Domain/Loja/FranquiaTest.php`
- **Regressão que defende:** royalty negativo
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-695 · pedido pela grade, aprovado em parte
- **Persona:** franqueado
- **Aceite:** Dado 4 P e 6 M a 50,00 · Quando manda · Então o pedido é de 500,00, sem custo nem saldo da rede na tela dele; a rede aprova até o pedido, ou recusa com motivo
- **Teste:** `tests/Feature/Domain/Loja/FranquiaTest.php`
- **Regressão que defende:** franqueado vendo o custo da rede
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-696 · mandar para loja do sistema vira transferência
- **Persona:** estoque da rede
- **Aceite:** Dado 8 peças separadas · Quando manda com cobrança · Então uma transferência leva 8 peças e um título de 400,00 nasce, uma vez só
- **Teste:** `tests/Feature/Domain/Loja/FranquiaTest.php`
- **Regressão que defende:** mercadoria saindo duas vezes
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-697 · mandar para loja de fora vira venda a prazo
- **Persona:** estoque da rede
- **Aceite:** Dado 10 peças a 50,00 · Quando manda · Então nasce uma venda de 500,00 a receber do franqueado; sem saldo não separa
- **Teste:** `tests/Feature/Domain/Loja/FranquiaTest.php`
- **Regressão que defende:** separar o que não está na prateleira
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-698 · fotos só da compradora, em disco privado
- **Persona:** compradora
- **Aceite:** Dado a chave `tendencia_por_foto` ligada · Quando envia · Então aceita até 20 imagens, guardadas fora do site; sem permissão 403 e desligada 404
- **Teste:** `tests/Feature/Domain/Loja/TendenciasPelasFotosTest.php`
- **Regressão que defende:** foto aberta na internet
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-699 · a foto perde o que o aparelho escreveu
- **Persona:** compradora
- **Aceite:** Dado uma foto com lugar gravado · Quando envia · Então a guardada não tem o lugar e tem no máximo 1600 px
- **Teste:** `tests/Feature/Domain/Loja/TendenciasPelasFotosTest.php`
- **Regressão que defende:** guardar onde a foto foi tirada
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-700 · gasto da IA à vista e sem repetir
- **Persona:** compradora
- **Aceite:** Dado 3 fotos e 2 respostas no mês · Quando lê · Então avisou antes, lê 2, para no limite, e depois lê só a que faltou
- **Teste:** `tests/Feature/Domain/Loja/TendenciasPelasFotosTest.php`
- **Regressão que defende:** pagar duas vezes pela mesma foto
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-701 · só palavras da lista
- **Persona:** compradora
- **Aceite:** Dado a IA devolve nome de pessoa, peça e cor inventadas · Quando grava · Então ficam só as peças da lista, sem nada da pessoa
- **Teste:** `tests/Feature/Domain/Loja/TendenciasPelasFotosTest.php`
- **Regressão que defende:** guardar descrição de gente
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-702 · o que se repete contra o estoque e a venda
- **Persona:** compradora
- **Aceite:** Dado 4 fotos com vestido verde em 2 · Quando soma · Então vestido verde aparece com as 2 fotos, 2 em estoque e 6 vendidas (75%: vende bem); midi falta; floral, 1 de 10, está parado
- **Teste:** `tests/Feature/Domain/Loja/TendenciasPelasFotosTest.php`
- **Regressão que defende:** comprar o que já está encalhado
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-703 · situação e palavra inteira
- **Persona:** compradora
- **Aceite:** Dado as contas de giro e nomes do cadastro · Quando compara · Então "camisa" não acha "camiseta" e metade vendida é vende bem
- **Teste:** `tests/Feature/Domain/Loja/TendenciasPelasFotosTest.php`
- **Regressão que defende:** parecida que não é
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-704 · da tendência para a compra
- **Persona:** compradora
- **Aceite:** Dado orçamento e previsão ligados · Quando toca no botão · Então abre a verba com a coleção preenchida e a previsão da categoria; sem chave ou permissão o botão não vem
- **Teste:** `tests/Feature/Domain/Loja/TendenciasPelasFotosTest.php`
- **Regressão que defende:** botão que leva a erro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-705 · fotos e leituras só da empresa
- **Persona:** compradora
- **Aceite:** Dado uma leitura · Quando a vizinha tenta ver, ler ou excluir · Então 404; excluir apaga os arquivos
- **Teste:** `tests/Feature/Domain/Loja/TendenciasPelasFotosTest.php`
- **Regressão que defende:** foto de uma empresa na outra
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-706 · noventa dias e a foto some
- **Persona:** compradora
- **Aceite:** Dado fotos de 91 dias · Quando a rotina roda · Então os arquivos somem e a tendência lida continua
- **Teste:** `tests/Feature/Domain/Loja/TendenciasPelasFotosTest.php`
- **Regressão que defende:** foto de terceiro guardada para sempre
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-710 · a loja que ligou a grade pronta ou a coleção cadastra na tela que tem as duas
- **Persona:** quem cadastra a peça
- **Aceite:** Dado `grade_cruzada` ou `colecao` ligada · Quando abre Adicionar produto em página inteira · Então abre a tela nova; com `?classico=1`, a antiga; com as duas desligadas, ou ligadas só em outra empresa, nada muda
- **Teste:** `tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php`
- **Regressão que defende:** função ligada que não aparece em lugar nenhum
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-711 · etiqueta em empresa sem nenhum modelo
- **Persona:** quem etiqueta
- **Aceite:** Dado nenhum modelo cadastrado · Quando abre Imprimir etiquetas · Então lê o motivo; com a permissão do cadastro cria três prontos no clique, só na empresa dela, e clicar de novo não repete; abrir a tela não cria nada
- **Teste:** `tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php` e `tests/js/loja-consertos-do-percurso.test.tsx`
- **Regressão que defende:** Imprimir apagado sem explicação em toda empresa nova
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-712 · servidor lento não é falta de internet
- **Persona:** vendedora no balcão
- **Aceite:** Dado a internet boa e o servidor passando de 4 segundos · Quando salva · Então a venda segue o caminho normal, com aviso de demora; só rede caída guarda no computador; a fila espera sem marcar erro
- **Teste:** `tests/js/loja-consertos-do-percurso.test.tsx`
- **Regressão que defende:** venda sem número e sem recibo com a internet boa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-713 · a venda guardada entra na hora da loja
- **Persona:** gerente
- **Aceite:** Dado 14h na loja, computador marcando 17h e venda feita há 20 minutos · Quando a fila envia · Então grava 13h40; a data que a pessoa escolheu fica como está
- **Teste:** `tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php` e `tests/js/loja-consertos-do-percurso.test.tsx`
- **Regressão que defende:** venda em outro dia no caixa e na comissão por causa do fuso do computador
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-714 · salvar de novo a venda que gravou e não respondeu
- **Persona:** vendedora no balcão
- **Aceite:** Dado a venda de 200,00 gravada sem resposta · Quando salva de novo · Então a tela diz que entrou, há uma venda só e o estoque baixa uma vez
- **Teste:** `tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php` e `tests/js/loja-consertos-do-percurso.test.tsx`
- **Regressão que defende:** venda em dobro quando o servidor demora
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-715 · hora da promoção
- **Persona:** quem cadastra a promoção
- **Aceite:** Dado a promoção de 01:35 a 01:35 · Quando abre a lista, edita e salva duas vezes sem mudar · Então mostra 01:35 e grava 01:35
- **Teste:** `tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php`
- **Regressão que defende:** promoção empurrada 3 horas a cada salvar
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-716 · resumo do turno com venda direta e vale-presente
- **Persona:** operadora do caixa
- **Aceite:** Dado 6 vendas de 780,00 (9 peças) e um vale de 50,00 · Quando abre o resumo ou o fechamento · Então vendas 780,00, a crédito 0,00, vale 50,00 à parte, 9 peças na lista e 863,33 em dinheiro; a venda de antes do turno não entra
- **Teste:** `tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php`
- **Regressão que defende:** "Vendas a crédito -830" e lista de produtos vazia
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-717 · turno sem venda direta e sem vale
- **Persona:** operadora do caixa
- **Aceite:** Dado 300,00 no caixa antigo com 250,00 pagos · Quando abre o resumo · Então 300,00 de vendas e 50,00 a crédito, como antes; a venda direta de outra pessoa não entra
- **Teste:** `tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php`
- **Regressão que defende:** número de quem não usa a tela nova mudar
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-718 · gerar as variações no primeiro clique
- **Persona:** quem cadastra a peça
- **Aceite:** Dado cores e tamanhos digitados sem Enter · Quando clica em Gerar variações · Então gera P, M e G/Preto no primeiro clique
- **Teste:** `tests/js/loja-consertos-do-percurso.test.tsx`
- **Regressão que defende:** clique perdido porque a tela mudou de altura
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-719 · causa da troca na loja de roupa
- **Persona:** quem faz a troca
- **Aceite:** Dado a troca de tamanho · Quando escolhe a causa · Então há "Não serviu / trocou o tamanho" e "Não gostou / arrependimento"; o relatório ganha a coluna só em quem usou, e o já gravado não muda
- **Teste:** `tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php`
- **Regressão que defende:** troca de tamanho gravada como erro de Produção ou Comercial
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-720 · a busca diz que está procurando
- **Persona:** quem busca peça ou cliente
- **Aceite:** Dado a busca sem resposta ainda · Quando espera · Então lê "Procurando..."; "Nenhum" só depois da resposta; busca que falhou diz que falhou
- **Teste:** `tests/js/loja-consertos-do-percurso.test.tsx`
- **Regressão que defende:** cadastrar de novo o cliente que já existe
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-721 · acerto da condicional no cartão
- **Persona:** operadora do caixa
- **Aceite:** Dado 200,00 no crédito e 100,00 no débito · Quando acerta · Então grava cartão com o tipo, as vendas ficam pagas e o turno tem 300,00 em cartão
- **Teste:** `tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php`
- **Regressão que defende:** cartão lançado como dinheiro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-722 · terminar o atendimento com a venda certa
- **Persona:** vendedora
- **Aceite:** Dado uma venda de antes e uma de depois do início · Quando termina · Então só aparece e só é aceita a de depois; venda sem número diz "Venda sem número"
- **Teste:** `tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php` e `tests/js/loja-consertos-do-percurso.test.tsx`
- **Regressão que defende:** conversão com a venda de outra cliente
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-723 · saldo na grade da venda antes de digitar
- **Persona:** vendedora
- **Aceite:** Dado G/Azul com 5 · Quando digita 9 · Então já via "tem 5" e o botão apaga; em orçamento, em empresa que vende sem estoque ou com peça de outra loja, só avisa
- **Teste:** `tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php` e `tests/js/loja-consertos-do-percurso.test.tsx`
- **Regressão que defende:** descobrir a falta só ao errar
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-724 · valor do dia inteiro e plural certo
- **Persona:** gerente
- **Aceite:** Dado 1.020,00 vendidos hoje · Quando abre Vendas · Então lê R$ 1.020,00; cupom diz "1 de 5 vezes"
- **Teste:** `tests/js/loja-consertos-do-percurso.test.tsx` e `tests/js/discount-loja.test.tsx`
- **Regressão que defende:** "R$ 1,0k" onde a loja confere o caixa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-725 · forma de pagamento com vale na lista de vendas
- **Persona:** gerente
- **Aceite:** Dado 66,67 de crédito e 33,33 em dinheiro · Quando abre Vendas · Então lê "Adiantamento + Dinheiro"; com vale-presente, "Dinheiro + Vale-presente"; de uma forma só, igual a antes
- **Teste:** `tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php` e `tests/js/loja-consertos-do-percurso.test.tsx`
- **Regressão que defende:** vale contado como dinheiro ao conferir
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-730 · Venda de outra loja não entra no turno desta gaveta
- **Persona:** operadora de caixa que atende duas lojas
- **Aceite:** Dado a chave `caixa_por_loja` ligada e o turno aberto na loja 1 com 100,00 e 300,00 vendidos lá · Quando ela vende 200,00 em dinheiro na loja 2 · Então a venda grava paga, o esperado segue 400,00, a tela Caixa mostra "Recebido em outra loja, fora deste turno" com 200,00 e o turno fecha batendo; com a chave desligada, o turno recebe a venda das duas lojas, como antes
- **Teste:** `tests/Feature/Domain/Loja/TurnoDaLojaDaVendaTest.php` · `tests/js/loja-valores-do-percurso.test.tsx`
- **Regressão que defende:** conferência acusando falta de dinheiro que nunca passou pela gaveta
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-731 · O dinheiro entra no turno da loja da venda, e todo acerto acha o mesmo turno
- **Persona:** gerente
- **Aceite:** Dado a chave `caixa_por_loja` ligada e turno aberto na loja da venda · Quando vende, troca o valor, apaga o pagamento ou exclui a venda (mesmo por outra pessoa, com turno em outra loja) · Então só o turno da loja da venda muda; se ele já fechou, o acerto não cai na gaveta de outra loja
- **Teste:** `tests/Feature/Domain/Loja/TurnoDaLojaDaVendaTest.php`
- **Regressão que defende:** acerto caindo na gaveta errada
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-732 · PDV antigo segue a mesma regra
- **Persona:** operadora do PDV
- **Aceite:** Dado a chave `caixa_por_loja` ligada e turno aberto na loja 1 · Quando vende na loja 2 pelo PDV, edita a venda e, no dia seguinte, edita de novo com turno na loja 2 · Então nada entra no turno da loja 1 nem o dinheiro de ontem entra no de hoje
- **Teste:** `tests/Feature/Domain/Loja/TurnoDaLojaDaVendaTest.php`
- **Regressão que defende:** CashRegisterUtil olhando só a pessoa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-733 · O turno grava a loja ao abrir
- **Persona:** operadora de caixa
- **Aceite:** Dado a abertura do turno · Quando ela escolhe a loja, ou só tem uma · Então a loja fica gravada e aparece em /financeiro/caixa; com várias e nenhuma escolhida abre sem loja e recebe de todas; loja de outra empresa não é gravada
- **Teste:** `tests/Feature/Domain/Loja/TurnoDaLojaDaVendaTest.php`
- **Regressão que defende:** "Loja —" no financeiro e turno sem dono
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-734 · Empresa de uma loja só não muda
- **Persona:** dona de loja única
- **Aceite:** Dado o mesmo roteiro (vender, PDV, trocar valor, trocar forma, apagar, vender a prazo) · Quando o turno tem a loja gravada e quando não tem · Então todos os números são idênticos: 250, 350, 320, 220, 100, 100
- **Teste:** `tests/Feature/Domain/Loja/TurnoDaLojaDaVendaTest.php`
- **Regressão que defende:** mudança de número em quem tem uma loja
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-735 · Gaveta completa: a conta antiga entra no turno de quem recebeu
- **Persona:** operadora de caixa
- **Aceite:** Dado a função "gaveta completa" ligada, sem o crediário, e o turno na loja 1 · Quando recebe conta antiga das duas lojas, na venda e pela ficha · Então tudo entra no turno dela, porque o dinheiro está nessa gaveta (como já era com o crediário, UC-VLOJ-670); a venda nova feita na loja 2 segue fora
- **Teste:** `tests/Feature/Domain/Loja/TurnoDaLojaDaVendaTest.php`
- **Regressão que defende:** dinheiro na gaveta que o esperado não conta, e sobra acusada no fechamento
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-736 · Formas de pagamento mais "A receber" somam o faturado
- **Persona:** gerente
- **Aceite:** Dado 100,00 em dinheiro, 440,00 com 60,00 pagos e 80,00 a prazo · Quando abre /vendas/caixa · Então 160,00 recebidos + 460,00 a receber = 620,00, também no dia só com venda a prazo
- **Teste:** `tests/Feature/Domain/Loja/ValoresDoPercursoTest.php` · `tests/js/loja-valores-do-percurso.test.tsx`
- **Regressão que defende:** coluna que não soma o total
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-737 · CEP da loja com 8 números
- **Persona:** dona da loja
- **Aceite:** Dado o cadastro da loja · Quando grava 88700-000 ou 88700000 · Então fica inteiro; acima de 10 caracteres volta com a explicação; CEP de 7 já gravado não trava a edição
- **Teste:** `tests/Feature/Domain/Loja/ValoresDoPercursoTest.php` · `tests/js/loja-valores-do-percurso.test.tsx`
- **Regressão que defende:** CEP cortado em silêncio (88700-000 virava 88700-0)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-738 · Previsão conta os dias sem a peça desde que ela chegou
- **Persona:** compradora
- **Aceite:** Dado peça cadastrada hoje com estoque inicial (gravado em 01/01) e 2 vendidas · Quando abre a previsão de 45 dias · Então 89 dias sem peça e previsão 3,9; a peça de janeiro segue 0 e 1,0
- **Teste:** `tests/Feature/Domain/Loja/ValoresDoPercursoTest.php`
- **Regressão que defende:** previsão quatro vezes menor em peça nova
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-739 · Peça nova não aparece como encalhada nem para remarcar como velha
- **Persona:** gerente
- **Aceite:** Dado uma peça cadastrada há 2 dias e outra em 10/01, as duas com estoque inicial em 01/01 · Quando abre coleção, mais vendidas e remarcação · Então os dias são 2 e 349, só a velha está encalhada, e a data gravada não muda
- **Teste:** `tests/Feature/Domain/Loja/ValoresDoPercursoTest.php`
- **Regressão que defende:** peça de ontem com 358 dias de loja
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-740 · Percentual da rede só com as lojas que têm meta
- **Persona:** gerente da rede
- **Aceite:** Dado loja 1 com 1.433,33 sem meta e loja 2 com 200,00 e meta de 1.000,00 · Quando abre as metas · Então o cartão diz 20% e faltam 800,00, com o vendido total 1.633,33
- **Teste:** `tests/Feature/Domain/Loja/ValoresDoPercursoTest.php` · `tests/js/loja-valores-do-percurso.test.tsx`
- **Regressão que defende:** 163,3% com a loja que tem meta em 20%
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-741 · Promoção da loja não é desconto da vendedora
- **Persona:** gerente
- **Aceite:** Dado promoção de 10% vendida pelo preço baixado, como desconto do item e dentro do leve 3 pague 2, e uma venda com mais 5,00 dela · Quando abre fora do padrão · Então o desconto dela é 5,00 em 1 venda
- **Teste:** `tests/Feature/Domain/Loja/ValoresDoPercursoTest.php`
- **Regressão que defende:** acusar quem vendeu pela promoção
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-742 · Fechamento, resumo e comparar com o mesmo vendido
- **Persona:** gerente
- **Aceite:** Dado 1.640,00 vendidos na rede e 66,67 devolvidos em dinheiro · Quando abre as três telas · Então as três dizem 1.573,33, o recebido da loja cai 66,67 e a diferença é o que falta receber; devolução depois de assinar aparece como mudança
- **Teste:** `tests/Feature/Domain/Loja/ValoresDoPercursoTest.php` · `tests/js/loja-valores-do-percurso.test.tsx`
- **Regressão que defende:** três telas com dois "vendidos"
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-743 · Salão desconta o que voltou
- **Persona:** vendedora
- **Aceite:** Dado M vendido e devolvido e P com 3 vendidos e 1 devolvido · Quando abre a lista do salão · Então "vendeu em 30 dias" diz 0 e 2
- **Teste:** `tests/Feature/Domain/Loja/ValoresDoPercursoTest.php`
- **Regressão que defende:** ordem de reposição por peça que voltou
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-744 · A lista de transferências diz se a origem já baixou
- **Persona:** estoquista
- **Aceite:** Dado a regra "peça em trânsito fora do saldo" · Quando a transferência está em trânsito · Então a coluna diz "Saiu da origem, falta entrar no destino"; a aberta antes da regra diz "Não"; recebida, "Sim"
- **Teste:** `tests/Feature/Domain/Loja/ValoresDoPercursoTest.php` · `tests/js/loja-valores-do-percurso.test.tsx`
- **Regressão que defende:** lista dizendo que o saldo não mexeu quando mexeu
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-750 · a peça que chega na loja nova por transferência ou compra é achada na venda de lá
- **Persona:** gerente da rede e vendedora da loja nova
- **Aceite:** Dado uma loja sem a peça no cadastro e a chave `peca_vende_onde_chegou` ligada · Quando a peça chega por transferência ou por compra recebida · Então a busca da venda daquela loja acha a peça e vende, a ligação nasce uma vez só, e a compra apenas pedida não liga; com a chave desligada, nada muda
- **Teste:** `tests/Feature/Domain/Loja/PassosQueTravavamTest.php`
- **Regressão que defende:** a loja nova recebia 6 peças e não vendia nenhuma
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-751 · contagem aprovada com sobra e troca recebida também ligam a peça à loja
- **Persona:** gerente da loja
- **Aceite:** Dado a chave ligada · Quando a contagem aprovada soma saldo ou a troca entra em outra loja · Então a peça passa a aparecer na venda de lá; contar sem aprovar não liga
- **Teste:** `tests/Feature/Domain/Loja/PassosQueTravavamTest.php`
- **Regressão que defende:** uma das portas de entrada ficar de fora
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-752 · a tela da regra conta e liga, só no clique, o que já tem saldo e não aparece
- **Persona:** dona da loja
- **Aceite:** Dado peças com saldo em loja onde não estão no cadastro · Quando a dona abre Regras da loja · Então vê quantas são e um botão; só o clique liga, só da empresa dela, repetir liga zero, e quem não mexe nas configurações recebe 403
- **Teste:** `tests/Feature/Domain/Loja/PassosQueTravavamTest.php` e `tests/js/loja-passos-que-travavam.test.tsx`
- **Regressão que defende:** o que chegou antes da chave continuar invisível, ou ligar sem a pessoa pedir
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-753 · quem tem mais de uma loja escolhe a que recebe a troca
- **Persona:** dona e gerente da rede
- **Aceite:** Dado a venda da loja A e uma pessoa que vê todas as lojas · Quando recebe a troca dizendo que está na B · Então A fica com 9 e B com 1, a tela da devolução já abre na B; loja de outra empresa, sem permissão ou com a chave desligada responde 404
- **Teste:** `tests/Feature/Domain/Loja/PassosQueTravavamTest.php` e `tests/js/loja-passos-que-travavam.test.tsx`
- **Regressão que defende:** a peça entrar no estoque da loja da venda, e não na que recebeu
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-754 · sem as faixas no plano, Metas diz onde fica o percentual da vendedora
- **Persona:** gerente
- **Aceite:** Dado um plano sem o módulo Essentials · Quando abre Metas do mês · Então não há o botão que dava 403, a tela explica a comissão fixa no cadastro da vendedora e só leva a Usuários quem pode; com o módulo, o botão volta
- **Teste:** `tests/Feature/Domain/Loja/PassosQueTravavamTest.php` e `tests/js/loja-passos-que-travavam.test.tsx`
- **Regressão que defende:** botão que termina em "403 Unauthorized action."
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-755 · a regra da facção avisa antes de ligar que a ficha técnica é da Fabricação
- **Persona:** dona da loja
- **Aceite:** Dado um plano sem a Fabricação · Quando olha a regra ou abre Confecção e facção · Então lê o que falta e o que dá para fazer sem ela, sem link que dá 403; o plano conferido é o da empresa mostrada, mesmo para o superadmin
- **Teste:** `tests/Feature/Domain/Loja/PassosQueTravavamTest.php` e `tests/js/loja-passos-que-travavam.test.tsx`
- **Regressão que defende:** ligar a função e não conseguir criar nenhuma ordem
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-756 · ordem de confecção sem ficha técnica
- **Persona:** quem manda costurar fora
- **Aceite:** Dado uma peça sem ficha · Quando a pessoa marca que pede sem ela, com 6 peças a 8,00 · Então nada sai do estoque, 5 boas entram a 8,00 e a mão de obra a pagar soma 40,00; sem marcar, ou com mão de obra zero, a ordem é recusada
- **Teste:** `tests/Feature/Domain/Loja/PassosQueTravavamTest.php` e `tests/js/loja-passos-que-travavam.test.tsx`
- **Regressão que defende:** ordem impossível sem a Fabricação, e peça entrando com custo zero sem ninguém saber
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-757 · cadastrar o fornecedor de dentro da compra
- **Persona:** quem lança a compra
- **Aceite:** Dado um fornecedor que não existe e a permissão `supplier.create` · Quando cadastra pela busca da compra · Então ele fica escolhido sem sair da tela nem gravar a compra; sem a permissão, a opção não aparece
- **Teste:** `tests/Feature/Domain/Loja/PassosQueTravavamTest.php` e `tests/js/loja-passos-que-travavam.test.tsx`
- **Regressão que defende:** sair da compra, cadastrar em Contatos e recomeçar
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-758 · a regra diz o cadastro que falta e só leva a tela que abre
- **Persona:** dona da loja
- **Aceite:** Dado uma regra que depende de cadastro · Quando está desligada · Então o aviso diz "Depois de ligar" sem link para a tela que ainda não existe; ligada, traz o link; cadastrado, o aviso some, e o cadastro da vizinha não conta
- **Teste:** `tests/Feature/Domain/Loja/PassosQueTravavamTest.php`
- **Regressão que defende:** link que dá 404 e função ligada que não faz nada
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-759 · publicação no meio do trabalho não culpa a internet, e o campo estreito não cobre o nome
- **Persona:** vendedora
- **Aceite:** Dado o servidor em atualização (503) · Quando salva · Então lê "O sistema está sendo atualizado, tente de novo em instantes." e a nova tentativa não grava em dobro; os campos pequenos das telas da loja ficam na largura pedida
- **Teste:** `tests/js/loja-passos-que-travavam.test.tsx`
- **Regressão que defende:** a loja procurar defeito na internet dela, e o campo por cima do nome da peça ou da vendedora
- **Status: ⬜** (contrato nasce neste PR; veredito pendente do Vitest)

## UC-VLOJ-760 · só com o crediário ligado, desfazer uma parte recebida não deixa dívida solta
- **Persona:** gerente
- **Aceite:** Dado 40 recebidos de 100 no Financeiro · Quando desfaz na Visão Unificada e recebe os 100 na venda ou na ficha · Então sobra uma conta só de 100 depois de desfazer, e zero em aberto depois de receber
- **Teste:** `tests/Feature/Domain/Loja/CrediarioComGavetaEEstornoTest.php`
- **Regressão que defende:** venda paga com 40,00 ainda cobráveis
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-761 · o dinheiro recebido entra na gaveta uma vez, com a multa
- **Persona:** operadora do caixa
- **Aceite:** Dado crediário e gaveta completa em qualquer combinação · Quando recebe 100, ou 103 com multa, na venda, em Pagamentos ou na ficha · Então a gaveta espera 100 ou 103 com qualquer uma ligada e 0 com as duas desligadas, e apagar o pagamento a devolve a zero
- **Teste:** `tests/Feature/Domain/Loja/CrediarioComGavetaEEstornoTest.php`
- **Regressão que defende:** 100 contados como 200, 103 como 203 ou como 100, e o recebimento pela venda fora da gaveta
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-762 · a sobra da ficha entra uma vez, e a conta do fornecedor segue saindo uma vez
- **Persona:** operadora do caixa
- **Aceite:** Dado a gaveta completa, com ou sem crediário e com ou sem multa · Quando recebe 150 de uma dívida de 100 e paga 30 e 20 a fornecedor · Então a gaveta vai a 150, 120 e 100, e apagar o de 30 a leva a 130
- **Teste:** `tests/Feature/Domain/Loja/CrediarioComGavetaEEstornoTest.php`
- **Regressão que defende:** com as duas ligadas, o conserto deixar de contar a compra ou a sobra
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-770 · parcela de acordo da venda de uma loja, recebida na outra, entra no acerto
- **Persona:** dona das lojas
- **Aceite:** Dado uma venda da loja A trocada por um acordo · Quando a parcela de 50,00 é recebida no caixa da loja B · Então a B deve 50,00 à A; fechado o acerto, não repete; apagada a parcela depois, os 50,00 voltam ao contrário no período seguinte
- **Teste:** `tests/Feature/Domain/Loja/AcertoDoAcordoEDoAdiantamentoTest.php`
- **Regressão que defende:** a parcela do acordo entrava no turno sem venda e sumia do acerto
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-771 · acordo que junta vendas de lojas diferentes divide o recebido pela origem
- **Persona:** dona das lojas
- **Aceite:** Dado um acordo com vendas de mais de uma loja, ou um acordo de outro acordo · Quando as parcelas são recebidas em outra loja · Então cada loja recebe a parte da venda dela, em centavos, e a soma das partes é o recebido, com a multa junto
- **Teste:** `tests/Feature/Domain/Loja/AcertoDoAcordoEDoAdiantamentoTest.php`
- **Regressão que defende:** centavo perdido na divisão, ou tudo creditado a uma loja só
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-772 · adiantamento deixado em uma loja e gasto em outra entra no acerto
- **Persona:** dona das lojas
- **Aceite:** Dado 30,00 deixados pela cliente na loja B, sem nenhuma troca antes · Quando ela gasta na loja A · Então a B deve 30,00 à A; gasto na mesma loja não conta, e a sobra de um recebimento com multa conta inteira
- **Teste:** `tests/Feature/Domain/Loja/AcertoDoAcordoEDoAdiantamentoTest.php`
- **Regressão que defende:** o acerto só olhava cliente com crédito de troca
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-773 · sinal de reserva gasto, devolvido ou retido em outra loja
- **Persona:** dona das lojas
- **Aceite:** Dado o sinal recebido no caixa da loja B · Quando a reserva é concluída, devolvida ou retida em outra loja · Então a B deve o sinal à loja que entregou a peça, devolveu o dinheiro ou ficou com a receita
- **Teste:** `tests/Feature/Domain/Loja/AcertoDoAcordoEDoAdiantamentoTest.php`
- **Regressão que defende:** o sinal ficava com a loja que recebeu, sem aparecer em lugar nenhum
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-774 · recebido em um caixa e devolvido por outro
- **Persona:** dona das lojas
- **Aceite:** Dado 60,00 recebidos no caixa da loja B, com o turno já fechado · Quando a loja C apaga o recebimento e devolve o dinheiro · Então a B deve 60,00 à C, e nada à dona da venda
- **Teste:** `tests/Feature/Domain/Loja/AcertoDoAcordoEDoAdiantamentoTest.php`
- **Regressão que defende:** a loja que devolveu ficava no prejuízo
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-775 · só com a gaveta completa, o acerto conta o mesmo
- **Persona:** dona das lojas
- **Aceite:** Dado a loja sem o crediário e com a gaveta completa ligada · Quando o caixa da B recebe acordo e sobra da A e paga uma despesa da A · Então a B deve o recebido menos o que pagou, e a gaveta conta o dinheiro uma vez
- **Teste:** `tests/Feature/Domain/Loja/AcertoDoAcordoEDoAdiantamentoTest.php`
- **Regressão que defende:** o acerto dependia do crediário para enxergar o dinheiro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-776 · com a chave ligada, ninguém grava em loja que não tem, por nenhuma porta
- **Persona:** funcionária de uma loja só
- **Aceite:** Dado a chave `conferir_loja_ao_gravar` ligada e uma pessoa só da loja A · Quando ela lança, muda ou exclui despesa, muda entrega pela integração, devolve, ajusta, importa ou edita na loja B · Então recebe o motivo e nada é gravado; na loja A tudo segue
- **Teste:** `tests/Feature/Domain/Loja/OutrasPortasDaLojaTest.php`
- **Regressão que defende:** 25 portas que ainda gravavam em loja alheia
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-777 · com a chave desligada, as mesmas portas gravam como antes
- **Persona:** funcionária de uma loja só
- **Aceite:** Dado a chave desligada · Quando a pessoa usa as mesmas portas na loja B · Então grava como sempre gravou
- **Teste:** `tests/Feature/Domain/Loja/OutrasPortasDaLojaTest.php`
- **Regressão que defende:** empresa que não ligou a chave perder acesso
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-778 · [T0] a despesa não muda para loja alheia, nem para loja de outra empresa
- **Persona:** funcionária de uma loja só
- **Aceite:** Dado uma despesa da loja A · Quando a pessoa a muda para a loja B, ou para uma loja da empresa vizinha · Então a primeira é recusada com a chave ligada, e a segunda sempre
- **Teste:** `tests/Feature/Domain/Loja/OutrasPortasDaLojaTest.php`
- **Regressão que defende:** despesa empurrada para outra loja ou outra empresa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-779 · tabela de preço que a vendedora não tem é recusada
- **Persona:** vendedora
- **Aceite:** Dado a chave `desconto_do_item_no_limite` ligada e uma tabela de atacado que a vendedora não pode usar · Quando o pedido chega com essa tabela, na venda ou na edição · Então é recusado; quem tem a permissão usa, a tabela que a venda já tinha fica, e a do grupo da cliente vale para todas
- **Teste:** `tests/Feature/Domain/Loja/LimiteNaTabelaENaIntegracaoTest.php`
- **Regressão que defende:** desconto por troca de tabela, sem passar pelo limite
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-780 · a venda pela integração respeita o limite de desconto
- **Persona:** gerente da loja
- **Aceite:** Dado limite de 10% e a chave ligada · Quando a integração grava ou edita uma venda com item, desconto ou soma dos dois acima do limite · Então é recusada; no limite grava; mudar só o texto não mede nada; desligada, grava como antes
- **Teste:** `tests/Feature/Domain/Loja/LimiteNaTabelaENaIntegracaoTest.php`
- **Regressão que defende:** desconto sem limite pela porta da integração
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-781 · mudar a venda vencida não apaga a multa e os juros
- **Persona:** vendedora sem a permissão de dispensar juros
- **Aceite:** Dado `juros_no_crediario` ligada e uma venda de 100,00 vencida há 40 dias (12,67 de multa e juros) · Quando ela volta a venda a rascunho, muda a data, aumenta o prazo ou refaz o carnê, na tela ou pela integração · Então é recusado com o valor na mensagem; antecipar ou mudar só o texto segue, e quem pode dispensar também
- **Teste:** `tests/Feature/Domain/Loja/MudarPrazoNaoApagaMultaTest.php`
- **Regressão que defende:** 12,67 viravam 0,00 com uma edição de data
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-782 · mudar o vencimento da parcela também não
- **Persona:** financeiro sem a permissão de dispensar juros
- **Aceite:** Dado duas parcelas vencidas que devem 25,34 a mais · Quando a pessoa adia o vencimento na Visão Unificada ou no app, agrupa, renegocia com menos de 25,34 de acréscimo ou guarda um cheque para depois · Então é recusado com o valor; com os 25,34 o acordo sai, a parcela em dia muda à vontade, e desligada tudo segue como antes
- **Teste:** `tests/Feature/Domain/Loja/MudarPrazoNaoApagaMultaTest.php`
- **Regressão que defende:** multa e juros dispensados sem permissão e sem registro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-783 · terminais e condicionais no mesmo instante não dão erro
- **Persona:** cliente no autoatendimento e vendedora com condicional
- **Aceite:** Dado quatro terminais, ou três condicionais, fechando juntos · Quando os pedidos chegam ao mesmo tempo · Então todos são gravados, cada um com o seu número, e o estoque fecha; disputando a última peça, uma leva e a outra é avisada
- **Teste:** `tests/Feature/Domain/Loja/AutoatendimentoAoMesmoTempoTest.php`
- **Regressão que defende:** erro 500 por trava do banco na numeração da remessa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-784 · receber no caixa, fechar no terminal e vender no balcão ao mesmo tempo
- **Persona:** caixa da loja
- **Aceite:** Dado dois pedidos do terminal esperando pagamento · Quando dois caixas recebem, outro terminal fecha e uma venda comum da mesma peça é gravada, tudo junto · Então os quatro passam, e o estoque desce só o que saiu
- **Teste:** `tests/Feature/Domain/Loja/AutoatendimentoAoMesmoTempoTest.php`
- **Regressão que defende:** a fila da numeração derrubar a venda comum do balcão
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-785 · cancelar o que acabou de ser pago responde que já foi pago
- **Persona:** atendente do autoatendimento
- **Aceite:** Dado um pedido esperando pagamento · Quando a atendente cancela no instante em que o caixa recebe · Então ela lê "Este pedido já foi pago.", a venda fica e a peça não volta ao estoque
- **Teste:** `tests/Feature/Domain/Loja/AutoatendimentoAoMesmoTempoTest.php`
- **Regressão que defende:** a tela dizia que cancelou, e o pedido estava pago
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-786 · [T0] sem nenhuma chave nada muda no turno, e a vizinha não vê o acerto da outra
- **Persona:** dona das lojas e dona da loja vizinha
- **Aceite:** Dado as chaves desligadas · Quando a parcela de outra loja é recebida pela ficha · Então a venda fica paga e nenhum turno ganha linha, como antes; e a empresa vizinha, com a chave dela ligada, não vê nenhuma operação da outra
- **Teste:** `tests/Feature/Domain/Loja/AcertoDoAcordoEDoAdiantamentoTest.php`
- **Regressão que defende:** mudança de caixa para quem não ligou nada, ou vazamento entre empresas
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-787 · Venda recebida em dois caixas: apagar um pagamento mexe só no caixa dele
- **Persona:** operadora de caixa de rede
- **Aceite:** Dado uma venda de 100,00 da loja A com 40,00 recebidos no caixa da A e 60,00 no da B, os dois abertos · Quando alguém apaga os 40,00 · Então a gaveta da A fica com 0, a da B com 60,00 e a B deve 60,00 à A; apagados os 60,00, ninguém deve
- **Teste:** `tests/Feature/Domain/Loja/RecebidoEmDoisCaixasTest.php`
- **Regressão que defende:** o turno mais novo pagando pelo que entrou no outro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-788 · Mudar valor ou forma mexe só no caixa em que o pagamento entrou
- **Persona:** gerente
- **Aceite:** Dado 40,00 no cartão no caixa da A e 50,00 em dinheiro no da B · Quando o cartão cai para 10,00, depois vira 30,00 em dinheiro, e a venda volta a rascunho · Então a gaveta da A vai a 10,00, 30,00 e 0, e a da B só muda quando é o pagamento dela; dois pagamentos iguais no mesmo caixa, apagado um, sai um só
- **Teste:** `tests/Feature/Domain/Loja/RecebidoEmDoisCaixasTest.php`
- **Regressão que defende:** saída "de cartão" num caixa que só recebeu dinheiro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-789 · Parte recebida fora do caixa não esconde a que entrou nele
- **Persona:** operadora de caixa
- **Aceite:** Dado uma venda com uma parte no caixa e outra fora dele · Quando apaga a do caixa · Então a gaveta zera, com ou sem as chaves; apagar a de fora não mexe na gaveta; e, com o caixa que recebeu já fechado, o dinheiro devolvido sai do turno aberto, como sempre
- **Teste:** `tests/Feature/Domain/Loja/RecebidoEmDoisCaixasTest.php`
- **Regressão que defende:** gaveta esperando dinheiro que já foi devolvido
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-790 · excluir o recebimento na gaveta e na tela da venda
- **Persona:** gerente da loja
- **Aceite:** Dado uma venda com 40,00 recebidos no caixa aberto · Quando quem tem a permissão de apagar pagamento clica em excluir e confirma · Então o recebimento sai, a venda volta a dever e a gaveta fica com 0; quem não tem a permissão não vê o botão e a rota recusa; venda cancelada não oferece. Com o caixa em que entrou já fechado, sai do caixa aberto de quem exclui, e a janela diz isso
- **Teste:** `tests/Feature/Domain/Loja/QuartoPacoteDaLojaTest.php` e `tests/js/loja-quarto-pacote.test.tsx`
- **Regressão que defende:** "Excluir venda" mandava remover um pagamento que nenhuma tela nova deixava remover
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-791 · a gaveta da venda diz o tamanho e a cor da peça
- **Persona:** vendedora conferindo uma venda
- **Aceite:** Dado uma venda de peça com grade · Quando abre a gaveta ou a tela da venda · Então lê "P/Preto" ao lado do nome e o código daquele tamanho; produto sem grade segue como era
- **Teste:** `tests/Feature/Domain/Loja/QuartoPacoteDaLojaTest.php`
- **Regressão que defende:** duas peças de tamanhos diferentes com a mesma linha na venda
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-792 · a devolução só diz "já pago ao cliente" quando alguém pagou
- **Persona:** gerente
- **Aceite:** Dado uma venda de 100,00 devolvida · Quando a escolha foi "Cobrar normalmente" ou parcela a pagar · Então a gaveta mostra 0,00 pago e 100,00 "acertado sem pagar agora"; em vale, 100,00 pago. Na troca recebida em outra loja, o alto da tela diz a loja que recebe a peça
- **Teste:** `tests/Feature/Domain/Loja/QuartoPacoteDaLojaTest.php`
- **Regressão que defende:** a tela afirmava um pagamento que ninguém fez
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-793 · dois recebimentos iguais em menos de dois minutos
- **Persona:** operadora de caixa
- **Aceite:** Dado 30,00 recebidos com o caixa fechado e, um minuto depois, 30,00 com ele aberto, na mesma venda e forma · Quando apaga o primeiro · Então a gaveta segue com 30,00; apagado o segundo, 0; na ordem contrária, 0 e 0
- **Teste:** `tests/Feature/Domain/Loja/QuartoPacoteDaLojaTest.php`
- **Regressão que defende:** a gaveta perdia o dinheiro que estava nela ao apagar o que nunca entrou
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-794 · o Fechamento do dia mora no Caixa
- **Persona:** quem fecha o dia da rede de lojas
- **Aceite:** Dado `fechamento_da_rede` ligada · Quando abre Finanças, Caixa · Então há as abas "Caixa do turno" e "Fechamento do dia", e o item sai de Vendas; quem só fecha o dia cai direto nele; quem não tem o item Caixa (plano sem o Financeiro ou sem a permissão) segue achando em Vendas; desligada, nada muda; o endereço é o mesmo
- **Teste:** `tests/Feature/Domain/Loja/QuartoPacoteDaLojaTest.php`, `Modules/Financeiro/Tests/Feature/MenuPermissaoContratoTest.php` e `tests/financeiroSubNav.spec.ts`
- **Regressão que defende:** alguém perder o acesso à tela na mudança de lugar
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-795 · o que confundia na terceira volta
- **Persona:** vendedora, gerente e dona
- **Aceite:** "Pagar o restante" preenche a linha que está em zero; a escolha de tamanho abre dentro da tela; título a prazo antes da data diz "A vencer"; a tela que liga o terminal avisa que quem está no sistema sai dele; lojas sem CNPJ pedem o cadastro, em vez de dizer que o CNPJ é o mesmo; peça já gravada não volta como rascunho, e o que não chegou a gravar (sem internet, erro, sessão expirada) continua guardado
- **Teste:** `tests/js/loja-quarto-pacote.test.tsx`
- **Regressão que defende:** telas certas no valor que levavam a pessoa ao erro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-796 · devolver o dinheiro na hora, com a saída no caixa
- **Persona:** operadora de caixa
- **Aceite:** Dado `devolver_na_hora` ligada e uma venda paga de 100,00 (60,00 em dinheiro e 40,00 do saldo da cliente) · Quando devolve uma peça de 50,00 e escolhe "Devolver o dinheiro agora" · Então a cliente leva 50,00, a gaveta fica com 10,00, a devolução diz 50,00 pagos e não nasce conta a pagar; da outra peça só 10,00 podem voltar em dinheiro. Venda com valor a receber não oferece, quem não tem a permissão de pagamento não conclui, a devolução paga não se cancela e, desligada, a tela segue como era
- **Teste:** `tests/Feature/Domain/Loja/DevolverNaHoraTest.php` e `tests/js/loja-devolver-na-hora.test.tsx`
- **Regressão que defende:** venda em dinheiro sem cliente só podia virar "Cobrar normalmente" ou uma conta a pagar para depois
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-797 · o que a lixeira do recebimento não exclui
- **Persona:** gerente da loja
- **Aceite:** Dado um recebimento que o banco confirmou, pago no cartão pelo link do documento, que veio do extrato ou que saiu na folha · Quando abre a venda · Então não há lixeira nele e a rota recusa com a frase do Financeiro. Venda de 80,00 com 100,00 em dinheiro e 20,00 de troco: o troco aparece como troco, sem lixeira, e sai junto com o recebimento, com a gaveta de 80,00 para 0. Duas pessoas excluindo o mesmo crédito de 50,00: a segunda é avisada e a cliente volta a ter 50,00, não 100,00. Mês fechado recusa dizendo o mês; dia já assinado passa a dizer que mudou; quem só vê as próprias vendas não exclui na dos outros
- **Teste:** `tests/Feature/Domain/Loja/ExclusaoDoRecebimentoTest.php` e `tests/Feature/Domain/Loja/ExcluirRecebimentoAoMesmoTempoTest.php`
- **Regressão que defende:** cliente que já pagou o boleto voltando a dever, e saldo devolvido em dobro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-798 · salvar as Configurações da empresa não muda regra nenhuma da loja, nem com a tela aberta desde antes
- **Persona:** dona da loja
- **Aceite:** Dado regras ligadas com número (condicional 7 dias, reserva 5, fidelidade 12 meses) e a tela Configurações da empresa aberta · Quando alguém muda uma regra em Regras da loja e depois a tela antiga é salva · Então toda regra fica com o valor e o tipo gravados por último, só muda o que a tela edita, e a empresa vizinha não muda
- **Teste:** `tests/Feature/Domain/Loja/ConfiguracoesDaEmpresaERegrasTest.php`
- **Regressão que defende:** salvar as configurações voltava regra desligada e trocava 7 por "7", e a tela mostrava 0
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-799 · a empresa que já ficou com as regras em texto volta a ler o número certo, sem regravar nada
- **Persona:** dona da loja
- **Aceite:** Dado as regras gravadas como texto ("7", "5", "12", "2.5", "1") · Quando a tela, a condicional e a reserva leem · Então sai 7 dias, hoje + 5 dias, 12 meses e 2,5%, o "1" da regra só ligada vale ligada, o Desfazer volta e o gravado não é tocado
- **Teste:** `tests/Feature/Domain/Loja/ConfiguracoesDaEmpresaERegrasTest.php`
- **Regressão que defende:** condicional sugeria 3 dias com a regra em 7
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-800 · turno com troco, vendas, devolução na hora e vale: as linhas somam o total, e o esperado em dinheiro não muda
- **Persona:** caixa da loja, conferindo o turno
- **Aceite:** Dado troco 100,00, vendas em dinheiro 250,00, devolução na hora 50,00 e vale-presente 30,00 · Quando abro Caixa · Então a linha Dinheiro diz vendas 250,00 e devoluções 50,00, o total é a soma das linhas, o vale fica em "Fora das vendas" 30,00 e o esperado em dinheiro continua 330,00; a empresa vizinha não vê o turno
- **Teste:** `tests/Feature/Domain/Loja/TotaisDoTurnoTest.php` e `tests/js/loja-valores-do-percurso.test.tsx`
- **Regressão que defende:** Dinheiro 280,00 (vale dentro) com total 200,00 (devolução descontada duas vezes)
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-801 · o rascunho da venda diz há quanto tempo foi salvo, igual em qualquer fuso do computador
- **Persona:** vendedora
- **Aceite:** Dado um rascunho salvo 12 minutos atrás · Quando a tela pergunta se quero recuperar · Então ela diz "há 12 minutos", e não a hora do relógio do computador; em Editar venda também
- **Teste:** `tests/js/loja-venda-rascunho-e-pagamento.test.tsx`
- **Regressão que defende:** "às 15:25" para um rascunho das 12:25 em computador com outro fuso
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-802 · a última compra da cliente sai com o fuso da empresa, e a hora gravada não muda
- **Persona:** vendedora na lista de clientes
- **Aceite:** Dado uma compra de 2 minutos atrás, em empresa de São Paulo e de Manaus · Quando a lista de clientes abre · Então a data vai com o fuso da empresa e a tela diz "há 2min" em qualquer computador; a data gravada não muda e a venda da empresa vizinha não conta
- **Teste:** `tests/Feature/Domain/Loja/UltimaCompraNoFusoTest.php`
- **Regressão que defende:** "há 3h" para compra de 2 minutos
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-803 · venda gravada não volta como rascunho, e a que não gravou volta
- **Persona:** vendedora
- **Aceite:** Dado uma venda com rascunho guardado · Quando salvo e o sistema recarrega a página em vez de responder à tela · Então o rascunho não é oferecido de novo; e com recusa, queda da rede, erro do servidor, cancelamento, sessão vencida ou plano no limite ele volta. A pergunta aberta não é apagada pela tela vazia
- **Teste:** `tests/js/loja-venda-rascunho-e-pagamento.test.tsx`
- **Regressão que defende:** recuperar e vender em dobro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-804 · pagamento pelo atalho acompanha o total até a pessoa digitar outro valor
- **Persona:** vendedora no caixa
- **Aceite:** Dado 140,00 postos em "Restante em Dinheiro" · Quando tiro a peça de 50,00 · Então o pagamento vira 90,00 e a venda não abre a prazo; se digitei 100,00 à mão, ficam 100,00 e troco de 10,00
- **Teste:** `tests/js/loja-venda-rascunho-e-pagamento.test.tsx`
- **Regressão que defende:** pagamento de peça tirada abria "Venda a prazo, saldo devedor"
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-805 · cliente novo só é criado quando tem nome
- **Persona:** vendedora
- **Aceite:** Dado "Novo cliente" aberto · Quando desisto sem escrever o nome · Então ninguém é criado; quando escrevo o nome e saio do campo, o cadastro nasce uma vez, com o que já estava digitado; se o servidor recusa, a gaveta diz o motivo e guarda o digitado; "Salvar" sem nome avisa e não fecha
- **Teste:** `tests/js/loja-cliente-novo.test.tsx` e `tests/Feature/Domain/Loja/ClienteNovoComNomeTest.php`
- **Regressão que defende:** cliente "Sem nome" na lista só de abrir a gaveta
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-806 · tamanhos que veste aparecem em qualquer tipo de pessoa na loja que os usa
- **Persona:** vendedora
- **Aceite:** Dado a regra "tamanho da cliente" ou "campanhas" ligada e uma cliente gravada pela venda, sem tipo · Quando abro a ficha · Então "Tamanhos que veste" aparece e grava; com as regras desligadas, ou ligadas só na empresa vizinha, continua só em pessoa física
- **Teste:** `tests/js/loja-cliente-novo.test.tsx` e `tests/Feature/Domain/Loja/ClienteNovoComNomeTest.php`
- **Regressão que defende:** a loja não achava onde pôr o tamanho da cliente cadastrada na venda
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-807 · a tabela de mais vendidas soma o total de cima: o que não tem linha própria vai em "Outras"
- **Persona:** dona da loja
- **Aceite:** Dado 29 peças por 2.048,33 e 1 serviço por 316,50 no período · Quando abro Mais vendidas · Então a tabela mostra as 29 peças e a linha "Outras" com 1 e 316,50, somando 30 e 2.364,83; sem serviço a linha não existe; a venda da empresa vizinha não entra
- **Teste:** `tests/Feature/Domain/Loja/ResumoEMaisVendidasTest.php` e `tests/js/loja-resumo.test.tsx`
- **Regressão que defende:** total maior que a soma da tabela
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-808 · "Defeito de fabricação" sugere Perdas, a pessoa pode trocar, e a escolha gravada pela empresa vale mais
- **Persona:** vendedora que recebe a devolução
- **Aceite:** Dado uma empresa sem regra própria para o motivo · Quando escolho "Defeito de fabricação" · Então o depósito vira Perdas sem marcar a inspeção, e o saldo à venda não sobe (6 → 6); se troco para a loja, sobe (6 → 7); com o laudo "Avariado" a conferência diz Perdas; a regra gravada pela empresa vale mais, e a da vizinha não vale aqui
- **Teste:** `tests/Feature/Domain/Loja/DefeitoSugerePerdasTest.php` e `tests/js/devolucao-onda5-alcada-inspecao.test.tsx`
- **Regressão que defende:** peça com defeito voltando para a arara
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-809 · a recusa por falta de saldo diz a peça, a loja e quanto falta, em português; com a peça em condicional, diz o número dela
- **Persona:** vendedora no caixa
- **Aceite:** Dado 2 peças em saldo e uma venda de 5 · Quando salvo · Então nada é gravado e leio "Sem saldo de …: faltam 3."; se as peças saíram em condicionais abertas desta loja, leio também o número de cada uma e quantas; condicional encerrada, ou de outra empresa, não aparece
- **Teste:** `tests/Feature/Domain/Loja/FaltaDeSaldoTest.php`
- **Regressão que defende:** "ERRO: NÃO PERMITIDO: incompatibilidade … Quantity: 1"
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-810 · dia assinado com pendência avisa quando um recebimento sai
- **Persona:** dona da loja
- **Aceite:** Dado um dia assinado com 80,00 recebidos e uma venda a prazo pendente · Quando o recebimento é excluído · Então o dia diz "Mudou depois de fechada"; a cliente pagar o prazo depois não acusa; dia assinado antes desta versão segue a regra antiga. A tela diz quanto das devoluções não voltou em dinheiro nem em crédito
- **Teste:** `tests/Feature/Domain/Loja/ExclusaoDoRecebimentoTest.php`
- **Regressão que defende:** com uma pendência já aberta, o recebido ia de 80,00 a 0 e o dia seguia "Fechada"
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-811 · o que já saiu para a cliente ou foi confirmado pelo banco não se desfaz por fora
- **Persona:** gerente da loja
- **Aceite:** Dado um recebimento confirmado pelo banco · Quando alguém muda o valor ou a forma dele na tela de editar · Então recusa, e a observação continua podendo mudar. Dada uma venda de 60,00 + 40,00 com 50,00 já devolvidos · Quando exclui o de 60,00 · Então recusa, e o de 40,00 pode sair
- **Teste:** `tests/Feature/Domain/Loja/ExclusaoDoRecebimentoTest.php` e `tests/Feature/Domain/Loja/DevolverNaHoraTest.php`
- **Regressão que defende:** boleto de 100,00 editado para 1,00, e cliente devendo a peça que devolveu
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-812 · a loja liga a consignação com revendedora em Regras da loja
- **Persona:** dona da loja
- **Aceite:** Dado a consignação desligada no servidor · Quando a dona liga "Consignação com revendedora" · Então Vendas › Consignações abre só para a empresa dela, com saída, acerto e volta; com peça na rua a regra não desliga e diz quantas; sem peça na rua, desliga e a tela some. Empresa ligada pelo servidor segue como estava
- **Teste:** `tests/Feature/Domain/Devolucao/ConsignacaoOnda8Test.php`
- **Regressão que defende:** 404 para a loja que trabalha com sacoleira, sem jeito de ela mesma ligar
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-821 · a tela da venda abre de novo com a internet fora, e a venda guardada entra uma vez só
- **Persona:** vendedora no balcão
- **Aceite:** Dado "Vender sem internet" ligada e a tela aberta uma vez com internet nas últimas 24 horas · Quando a internet cai, a venda de 80,00 é salva, o navegador é fechado e aberto de novo ainda sem rede · Então a tela abre e diz "1 venda esperando para enviar"; quando a rede volta, a venda entra com a hora em que foi feita; enviar a mesma de novo não repete: uma venda, estoque de 10 para 9 e caixa de 100,00 para 180,00. A cópia da tela é da pessoa e da empresa: some quando ela sai, quando outra entra, quando troca de empresa, quando perde o acesso à venda e quando a regra é desligada, e não leva CPF, custo nem ficha de cliente; com internet vale sempre a do servidor. Dada a tela aberta da cópia do dia anterior e a rede de volta · Quando vende com internet sem mexer na data · Então a venda entra com a hora do servidor, e não com a da cópia; a data escolhida fica. Dadas vendas da Ana esperando e a Bia na sessão do mesmo navegador · Então elas não saem no nome da Bia, a tela diz que é preciso entrar com o usuário de quem vendeu, e com a Ana de volta saem sozinhas
- **Teste:** `e2e/venda-sem-internet.spec.ts`, `tests/js/venda-abre-sem-internet.test.ts` e `tests/Feature/Domain/Loja/VendaSemInternetTest.php`
- **Regressão que defende:** navegador fechado sem querer durante a queda: a tela não abria e a loja parava de vender até a internet voltar; e quem entra direto na venda, com a sessão nova, ficar sem a empresa: nada era guardado e a venda ia para uma fila que ninguém envia
- **Status: ⬜** (contrato nasce neste PR; veredito pendente das lanes e2e e domain-pest)

## UC-VLOJ-814 · peça com defeito vai para Perdas, e a tela não diz que ela volta ao estoque
- **Persona:** quem recebe a devolução
- **Aceite:** Dado uma peça devolvida com destino Perdas (pelo motivo, pela escolha ou pelo laudo "Avariado") · Quando confere · Então a linha diz "Vai para Perdas · NF-e de devolução" e o cartão do total diz "vai para Perdas"; se parte volta e parte se perde, o cartão diz as duas; com destino no estoque, o texto é o de antes
- **Teste:** `tests/js/devolucao-desconto-da-venda.test.tsx`
- **Regressão que defende:** a mesma tela dizendo "Item vai para Perdas" e "volta ao estoque"
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane vitest)

## UC-VLOJ-822 · Fechamento do dia conta a venda recebida em Lançamentos
- **Persona:** gerente
- **Aceite:** Dado a venda de 352,95 recebida inteira em Lançamentos · Quando abre o Fechamento do dia · Então vendido 352,95, recebido 352,95 e nada sem receber; desfeita a baixa depois da assinatura, aparece como mudança e volta a faltar 352,95. Dada a de 80,00 com 30,00 em Lançamentos · Então faltam 50,00. A venda que tem pagamento e baixa conta uma vez
- **Teste:** `tests/Feature/Domain/Loja/FechamentoDaRedeTest.php`
- **Regressão que defende:** Caixa do dia e Fechamento com dois "recebidos", e venda paga na lista das que faltam receber
- **Status: 🧪** (NASCE SEM RUN: sem veredito no manifesto ainda)

## UC-VLOJ-823 · o fechamento do caixa conta a venda direta que ficou inteira a prazo
- **Persona:** operadora do caixa
- **Aceite:** Dado no turno 100,00 e 160,00 em dinheiro e 200,00 sem entrada · Quando abre o resumo ou o fechamento · Então vendido 460,00 e a prazo 200,00; venda de antes do turno, bonificação e venda da loja virtual não entram; recebida no dia seguinte, ou com um orçamento de ontem aprovado hoje, o fechamento de ontem não muda
- **Teste:** `tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php`
- **Regressão que defende:** "a prazo 0,00" no dia em que se vendeu fiado
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-824 · a lista de produtos do fechamento soma o que foi vendido
- **Persona:** operadora do caixa
- **Aceite:** Dado 2 peças de 100,00 com 40,00 de desconto na linha · Quando abre o fechamento · Então a peça aparece com 160,00, e o total da lista e o das marcas é o vendido
- **Teste:** `tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php`
- **Regressão que defende:** total da lista maior que o vendido, sem dizer por quê
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-820 · O anúncio de kit recebe quantos kits o componente mais escasso permite
- **Persona:** quem cuida do marketplace
- **Aceite:** Dado o kit de 2 P + 1 B anunciado, com P = 5 e B = 4 · Quando o saldo é enviado · Então vão 2; vendido o componente, o anúncio do kit é agendado de novo; a margem de segurança sai de cada componente; kit sem composição vai com 0; com a chave desligada nada sai
- **Teste:** `tests/Feature/Domain/Loja/SaldoDoCanalTest.php`
- **Regressão que defende:** anúncio de kit sempre com zero, ou com kit que não dá para montar
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)
