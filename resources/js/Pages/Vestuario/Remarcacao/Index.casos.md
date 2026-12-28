---
id: resources-js-pages-vestuario-remarcacao-index-casos
casos: Remarcação por coleção · /vestuario/remarcacao
irmaos: Index.charter.md (lei) · Index.tsx (código) · RUNBOOK-remarcacao.md (MWART F1) · memory/requisitos/Vestuario/_telas/remarcacao.casos.md (serviço)
tecnica: Caso de uso = narrativa de quem remarca + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela muda preço em massa; ela só pode existir para quem ligou e tem permissão, e as etiquetas e a reversão não podem vazar entre empresas.
owner: wagner
related_us: [US-VEST-032]
last_run: "2026-12-24"
last_run_ci: "2026-12-22: UC-VREM-07 e UC-VREM-08 rodados localmente em vestuario-remarcacao-valor.test.tsx; a parte Pest roda na lane verticais-pest do PR"
---

<!-- REVALIDAÇÃO 2026-12-24 (G-6), por leitura do diff do .tsx (#13249): a confirmação de reverter virou o diálogo
do sistema, a lista mostra quantos conflitos houve e a diferença ganhou cor. Preço, prévia e gravação não mudam. -->

# Casos de Uso & Aceite — Remarcação por coleção (`/vestuario/remarcacao`)

> Deriva da US-VEST-032 (decisão [W] 2026-10-27), nunca do `Index.tsx`. A conta, a prévia e a
> reversão estão em [`_telas/remarcacao.casos.md`](../../../../../memory/requisitos/Vestuario/_telas/remarcacao.casos.md)
> (UC-VREM-01..04); aqui ficam os casos da tela e dos endpoints.
> Testes no tenant 98 × 99. Nunca biz=4 (ROTA LIVRE).

## Rastreabilidade

| UC | O que defende | Peso | Âncora | Teste |
|---|---|---|---|---|
| UC-VREM-05 | desligada por padrão: sem o setting a tela e os endpoints dão 404 | must | US-VEST-032 | `RemarcacaoTelaContratoTest` |
| UC-VREM-06 | ligada, a tela abre com categorias e marcas só da empresa; sem `vestuario.remarcacao.aplicar`, 403; o menu só mostra a tela com a permissão e o setting ligado | must `[T0]` | US-VEST-032 | `RemarcacaoTelaContratoTest` |
| UC-VREM-07 | prévia → gravar → etiquetas do lote; etiquetas de lote alheio dão 404 | must `[T0]` | US-VEST-032 | `RemarcacaoTelaContratoTest` |
| UC-VREM-08 | o número digitado chega ao servidor como foi digitado, com ponto ou vírgula; texto inválido não é enviado | must `[V0]` | US-VEST-032 · regra mestre de valor | `vestuario-remarcacao-valor.test.tsx` |
| UC-VREM-09 | a jornada da loja de roupa fecha: grade, compra, etiqueta, venda, troca com vale, remarcação e caixa do dia | must `[V0]` `[E0]` | pedido [W] 2026-12-24 (jornada por ramo) | `JornadaLojaDeRoupaTest` |
| UC-VREM-10 | na mesma jornada, cada papel faz só o seu e a loja vizinha não vê nem mexe | must `[T0]` | pedido [W] 2026-12-24 (jornada por ramo) | `JornadaLojaDeRoupaTest` |
| UC-VREM-11 | a venda a prazo vira conta a receber e a baixa em duas vezes quita | must `[V0]` | pedido [W] 2026-12-24 (jornada por ramo) | `JornadaLojaDeRoupaTest` |

## UC-VREM-05 · Desligada por padrão
- **Persona:** empresa que ainda não ligou a remarcação.
- **Aceite:** Dado uma empresa sem `remarcacao.enabled` · Quando abre `/vestuario/remarcacao` ou
  chama a prévia · Então recebe 404 e nada é calculado.
- **Teste:** `Modules/Vestuario/Tests/Feature/RemarcacaoTelaContratoTest.php`
- **Regressão que defende:** tela ou endpoint de remarcação acessível com o setting desligado.
- **Status: ⬜** (não verificado — nasce neste PR; roda na lane `verticais-pest`)

## UC-VREM-06 · Ligada, só com permissão, só dados da empresa `[T0]`
- **Persona:** quem cuida dos preços da loja e recebeu a permissão de remarcar.
- **Aceite:** Dado o setting ligado · Quando quem tem `vestuario.remarcacao.aplicar` abre a tela · Então recebe a
  página com categorias e marcas da própria empresa (nenhuma de outra). Sem a permissão, 403, mesmo com
  `product.update` (decisão [W] 2026-11-09: a operação altera até 2.000 preços de uma vez). No menu, "Remarcação"
  só aparece para quem tem a permissão, na empresa com o setting ligado.
- **Teste:** `Modules/Vestuario/Tests/Feature/RemarcacaoTelaContratoTest.php`
- **Regressão que defende:** remarcação aberta a quem só edita produto, ou listando categoria/marca de outra empresa.
- **Status: ⬜** (não verificado — nasce neste PR; roda na lane `verticais-pest`)

## UC-VREM-07 · Do filtro às etiquetas `[T0]`
- **Persona:** quem remarca e precisa reimprimir as etiquetas das peças remarcadas.
- **Aceite:** Dado o setting ligado · Quando pede a prévia, grava com a assinatura dela e pede as
  etiquetas do lote · Então recebe os itens com o preço de hoje no formato de `lote/pdf`, e produto
  simples sai sem o tamanho interno. Lote revertido não imprime. Lote acima de 500 etiquetas sai em
  partes de 500, sem nenhuma de fora. Depois de reverter, some o atalho de imprimir daquele lote.
  Reverter pede confirmação com o nome do lote (cancelar não muda nada), e o histórico mostra quantas peças
  ficaram de fora por terem o preço mexido depois. Pedir
  as etiquetas (ou reverter) um lote de outra empresa dá 404/422 e não muda preço.
- **Teste:** `Modules/Vestuario/Tests/Feature/RemarcacaoTelaContratoTest.php` · `tests/js/vestuario-remarcacao-valor.test.tsx`
- **Regressão que defende:** etiqueta ou reversão de lote de outra empresa, etiqueta saindo com o preço antigo ou com "DUMMY", ou lote cortado em silêncio.
- **Status: ⬜** (não verificado — nasce neste PR; roda na lane `verticais-pest`)

## UC-VREM-08 · O valor digitado é o valor enviado `[V0]`
- **Persona:** quem remarca e digita o percentual ou o preço novo do jeito que sai no teclado.
- **Aceite:** Dado o campo de valor · Quando digita `-2.5`, `-2,5`, `39.90`, `39,90` ou `1.234,56` e
  pede a prévia ou grava · Então o servidor recebe -2,5, -2,5, 39,90, 39,90 e 1.234,56. Quando digita
  algo que não é número · Então a tela avisa e nada é enviado.
- **Teste:** `tests/js/vestuario-remarcacao-valor.test.tsx`
- **Regressão que defende:** ponto decimal lido como milhar, multiplicando o valor por 10 ou 100
  (`-2.5` virava -25% e passava na validação do servidor).
- **Status: ⬜** (não verificado — nasce neste PR; roda no job `Frontend / Vite build` do `ci.yml`)

## UC-VREM-09 · A jornada da loja de roupa `[V0]` `[E0]`
- **Persona:** a gerente, que cadastra, compra e remarca, e a vendedora, que vende, troca e fecha o caixa.
- **Aceite:** Dado uma camiseta com quatro cores/tamanhos, custo 40,00 e venda 80,00 · Quando a compra de 25 peças
  é pedida · Então o estoque não muda; quando é marcada como recebida, cada cor/tamanho recebe a sua quantidade e
  ficam 1.000,00 a pagar. A etiqueta sai com o código da cor/tamanho, e esse código acha só ela no balcão. Desconto
  acima do limite da vendedora é recusado; com 10%, três peças saem por 216,00 em dinheiro e cartão e só as
  cores/tamanhos vendidas baixam. A peça devolvida volta ao estoque dela e vira vale de 72,00 (o que foi pago, não
  a etiqueta); o vale paga parte da troca e zera, e vale acima do saldo é recusado. Remarcada em 25%, a peça vende a
  60,00 e a venda antiga não muda. A tela Caixa mostra 184,00 em dinheiro, 100,00 em cartão e 72,00 em vale, e o
  fechamento grava a contagem da gaveta. Nada sai para fora.
- **Lacuna declarada:** a remarcação precisa do setting `remarcacao.enabled`. As vendas da tela de balcão não entram
  no turno do caixa, então o "esperado em dinheiro" do turno não é conferido aqui.
- **Teste:** `tests/Feature/Sells/JornadaLojaDeRoupaTest.php`
- **Regressão que defende:** estoque da cor/tamanho errada, vale pelo preço cheio, venda pelo preço antigo depois da
  remarcação ou forma de pagamento trocada no caixa do dia.
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `sells-pest`)

## UC-VREM-10 · Cada papel no seu lugar, e a vizinha de fora `[T0]`
- **Persona:** gerente, vendedora e alguém de outra loja, com todas as permissões na loja dela.
- **Aceite:** Dado a loja com a peça comprada, vendida e remarcada · Quando a vendedora tenta cadastrar, comprar ou
  remarcar, ou a gerente tenta vender ou devolver · Então recebe 403. Quando a pessoa da outra loja procura a peça,
  abre a grade, devolve a venda ou pede as etiquetas do lote · Então não acha nada (lista vazia ou 404), e o estoque
  e os preços da loja ficam iguais.
- **Teste:** `tests/Feature/Sells/JornadaLojaDeRoupaTest.php`
- **Regressão que defende:** papel fazendo o que não é dele ou dado de uma loja aparecendo na outra.
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `sells-pest`)

## UC-VREM-11 · Crediário: vender a prazo e receber em partes `[V0]`
- **Persona:** a vendedora que vende fiado e a gerente que recebe depois.
- **Aceite:** Dado uma venda de 160,00 com prazo de 30 dias e nada pago · Quando é gravada · Então o estoque baixa e
  nasce uma conta a receber de 160,00 da cliente, vencendo em 30 dias. Quando a gerente recebe 60,00 · Então restam
  100,00 e a venda fica paga em parte; quando recebe os 100,00, a conta e a venda ficam quitadas. A vendedora recebe
  403 na baixa e a outra loja, 404.
- **Teste:** `tests/Feature/Sells/JornadaLojaDeRoupaTest.php`
- **Regressão que defende:** venda a prazo sem conta a receber, ou recebimento que não chega à venda.
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `sells-pest`)

## UC-VREM-12 · Pix no balcão grava a venda `[V0]` `[must]`
- **Fonte:** defeito achado pela jornada de demonstração de 24/12/2026, a pedido de [W].
- **Aceite:** Dado uma venda de 80,00 paga em Pix · Quando gravo, com ou sem o código da transação · Então a venda fica paga, o estoque baixa e o código informado fica no pagamento.
- **Teste:** `tests/Feature/Sells/JornadaLojaDeRoupaTest.php` — `UC-VREM-12`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

> 2026-12-24 · [W+C] **UC-VLOJ-161 e 165** ([casos da loja](../../../../../memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md)): com a chave de loja `colecao`, filtro por coleção e estação
> e a lista de peças que vem do relatório. Desligada, a tela e o envio são os de antes (`tests/js/loja-colecao.test.tsx`).
