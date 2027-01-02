---
id: resources-js-pages-relatorios-fechamentocaixa-index-casos
casos: Fechamento de caixa · /cash-register/{id}
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela diz quanto devia haver na gaveta; número diferente do que se grava, ou caixa de outro negócio, é incidente.
owner: wagner
last_run: "2027-01-01"
last_run_nota: "2027-01-01: saiu o link para a versão antiga ([W]); casos relidos, nenhum muda."
---

# Casos de Uso & Aceite — Fechamento de caixa

> Derivados de `CashRegisterUtil::getRegisterDetails` e `getRegisterTransactionDetails` e das janelas `cash_register.register_details` e
> `cash_register.close_register_modal` da Blade, lidos em 2026-12-31, não do `Index.tsx`.
> Teste: [`tests/Feature/Relatorios/FechamentoDeCaixaTest.php`](../../../../../tests/Feature/Relatorios/FechamentoDeCaixaTest.php), lane `acessos-pest.yml` (MySQL).
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC · ⬜ não verificado · ❌ quebrou.

## UC-FCH-01 · O endereço abre a página inteira, em português · `must` `[T0]` `[valor]`
- **Medido antes:** "Ver fechamento", no Registro do caixa, abria o miolo da janela da clássica numa aba: sem estilo, "50.00000000000000" e data em inglês.
- **Aceite:** Dado um caixa fechado · Quando abro `/cash-register/{id}` pela linha do relatório · Então recebo esta Page, com as datas em dia/mês/ano, a
  observação e as cédulas contadas · E `/cash-register/register-details` ("Imprimir Z") abre o caixa que tenho aberto · E a janela que o PDV e o relatório
  clássico buscam por XHR continua a mesma.
- **Origem:** [W] 2026-12-25, *"Começar agora"*, à proposta de abrir os relatórios na versão nova por padrão.
- **Teste:** `tests/Feature/Relatorios/FechamentoDeCaixaTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-FCH-02 · Os números são os da clássica · `must` `[T0]` `[valor]`
- **Aceite:** Dado vendas em dinheiro e cartão, com troco, venda a prazo, vale-presente, devolução e despesa · Então formas, recebido, a prazo, total
  vendido, produtos e marcas são os da janela da clássica e os da conta à mão · E o vale e o que foi recebido no Financeiro ficam em linhas próprias, fora das formas, como na tela Caixa do dia ·
  E as formas, sem as devoluções, somam o recebido das vendas.
- **Diferença declarada:** a clássica soma o devolvido em "vendido a prazo"; aqui recebido das vendas mais a prazo é o total vendido · Ela mostra "Total de pagamento" sem descontar a despesa paga em dinheiro; aqui há só o esperado, que desconta (UC-FCH-03).
- **Teste:** `tests/Feature/Relatorios/FechamentoDeCaixaTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-FCH-03 · O esperado é o do campo que se grava · `must` `[T0]` `[valor]`
- **Aceite:** Dado troco 100, recebido 135, devolvido 10 e despesa 20 em dinheiro · Então o esperado é 205, o mesmo valor que a janela de fechar da
  clássica traz preenchido.
- **Teste:** `tests/Feature/Relatorios/FechamentoDeCaixaTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-FCH-04 · Contar por cédula e fechar uma vez só · `must` `[T0]` `[valor]`
- **Aceite:** Dado as cédulas das Configurações do PDV · Quando conto e fecho · Então o caixa guarda o informado, a observação e as cédulas, e a página
  passa a mostrar o fechamento com a diferença · E reenviar a contagem de uma aba antiga não muda o caixa já fechado nem fecha o que foi aberto depois ·
  E a janela da clássica, que não diz o número do caixa, segue fechando o que a pessoa tem aberto.
- **Teste:** `tests/Feature/Relatorios/FechamentoDeCaixaTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-FCH-05 · Mesma permissão da clássica, só o meu negócio · `must` `[T0]`
- **Aceite:** Sem `view_cash_register`, 403; sem `close_cash_register`, 403 na contagem e nenhum botão de fechar · E caixa de outra empresa é 404.
- **Teste:** `tests/Feature/Relatorios/FechamentoDeCaixaTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-FCH-06 · Sem caixa aberto, a página diz isso · `should`
- **Medido antes:** sem caixa aberto, `/cash-register/register-details` dava erro 500.
- **Aceite:** Dado que não tenho caixa aberto · Então a página diz isso e leva a abrir um · E caixa sem nenhum movimento mostra zeros.
- **Teste:** `tests/Feature/Relatorios/FechamentoDeCaixaTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-FCH-07 · O mesmo número da tela Caixa do dia · `must` `[T0]` `[valor]`
- **Aceite:** Dado o meu caixa aberto · Então o esperado, o recebido das vendas e cada forma são os da tela Caixa do dia.
- **Teste:** `tests/Feature/Relatorios/FechamentoDeCaixaTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-FCH-08 · A contagem na tela · `should` `[valor]`
- **Aceite:** Quando digito quantas cédulas há de cada · Então o contado é a soma delas e a diferença diz sobra, falta ou "bateu certinho" · E com
  diferença, fechar pede a observação · E dois cliques mandam um pedido só.
- **Teste:** `tests/js/fechamento-de-caixa.test.tsx`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-FCH-09 · O turno cabe numa folha · `should`
- **Aceite:** Quando imprimo um fechamento comum · Então ele sai em pé, numa folha só, com observação e marcas ao lado das cédulas.
- **Teste:** `tests/js/fechamento-de-caixa.test.tsx` (a ordem dos quadros); a folha é vista na foto.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-FCH-10 · O histórico guarda quem fechou · `must`
- **Aceite:** Dado um caixa aberto · Quando alguém com a permissão fecha, o próprio ou o de outra pessoa · Então o histórico do caixa tem o fechamento com o nome de quem fechou.
- **Teste:** `tests/Feature/Relatorios/FechamentoDeCaixaTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-FCH-11 · Cada um fecha o seu; quem vê os caixas fecha o de qualquer um · `must`
- **Aceite:** Dado quem só tem a permissão de fechar caixa · Então fecha o próprio · E o de outra pessoa fica com quem também pode ver os caixas, como já era na retirada e no reforço.
- **Teste:** `tests/Feature/Relatorios/FechamentoDeCaixaTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.
