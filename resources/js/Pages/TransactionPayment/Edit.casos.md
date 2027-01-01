---
id: resources-js-pages-transaction-payment-edit-casos
casos: Editar pagamento · /payments/v2/{id}/edit
irmaos: Edit.charter.md (lei) · tests/Feature/TransactionPayment/TransactionPaymentEditContratoTest.php (defesa)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso E material de treino.
owner: wagner
last_run: "2026-12-31"
last_run_ci: "PR de 2026-12-28 (salvar sem mudar nada não refaz a baixa, UC-TPEDT-09): local, os testes do TransactionPaymentEditContratoTest passaram, os dois do UC-TPEDT-09 vermelhos antes da correção; os outros UCs não mudaram de texto. O CI deste PR é a prova que vale. Antes: 0 UC executado — trio nasce neste PR; veredito pendente da lane PHP / Pest (Financeiro · MySQL)"
---

<!-- REVALIDAÇÃO 2026-12-31: nasce o UC-TPEDT-10. Rodados no CT 100 e no Vitest: UC-TPEDT-01 a 08 e 10 verdes. Os dois do UC-TPEDT-09 ficaram vermelhos na base de teste, e iguais com o código de antes; quem decide por eles é a lane do CI. -->
<!-- REVALIDAÇÃO 2026-12-29: a lista de formas segue o UC-S16 e o UC-S19 da venda nova (`../Sells/Create.casos.md`). Nenhum UC daqui muda. -->

# Casos de Uso & Aceite — Editar pagamento

> A tela **altera o valor de um pagamento já lançado** e, por tabela, a situação da venda ou da
> compra (paga, parcial, em aberto). Vive sob a **REGRA MESTRE valor/estoque** de
> [`memory/proibicoes.md`](../../../../memory/proibicoes.md): os casos de escrita provam o valor
> por dois caminhos (a linha do pagamento e o lado da transação), com a conta antes → depois à mão.
>
> **Status:** ✅ passa (com prova no manifesto G-7) · 🧪 em teste/prova parcial · ⬜ não verificado · ❌ quebrou.
>
> **De onde os casos saem (ordem de fonte, [`memory/how-trabalhar.md`](../../../../memory/how-trabalhar.md)):**
> `Edit.charter.md` §Intent, §Diferenças vs Blade, §Props, §Tier 0, §Validação ·
> [`RUNBOOK-transaction-payment.md`](../../../../memory/requisitos/Financeiro/RUNBOOK-transaction-payment.md)
> F2/F4 e §Tier 0 · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) ·
> paridade com o modal legado (`TransactionPaymentController::edit` →
> `resources/views/transaction_payment/edit_payment_row.blade.php` → o mesmo `update`).
> Não há US de SPEC para `/payments/v2` (varrido em 2026-10-14) nem `ANTI-REGRESSAO` Delphi.
> O `TransactionPaymentController` foi lido só para **confirmar** — nenhum caso deriva dele
> (`memory/proibicoes.md` §5 2026-06-05).
>
> **Tenant:** fictício **98** ([ADR 0358](../../../../memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)) contra o 2º business semeado.
> `biz=4` (ROTA LIVRE) é proibido em teste, fixture ou exemplo.
>
> **Força do veredito:** a lane `PHP / Pest (Financeiro · MySQL)` está na lista de contexts required de
> [`governance/required-checks-baseline.json`](../../../../governance/required-checks-baseline.json)
> (lido em 2026-10-14) — a fonte do que bloqueia merge é aquele arquivo, não este.

---

## UC-TPEDT-01 · Pagamento de outra empresa não abre na edição `[T0]` `[must]`
- **Persona:** qualquer operador. O isolamento entre empresas não depende de ninguém digitar o id certo na URL.
- **Aceite:** Dado um pagamento de OUTRO business, e um usuário COM permissão de editar pagamento · Quando abro `/payments/v2/{id}/edit` · Então recebo 404 e nada do pagamento alheio viaja na resposta.
- **Âncora:** `Edit.charter.md` §Tier 0 ("editInertia já valida Transaction.business_id == session → 404 cross-tenant") + RUNBOOK F4 cenário 7 + ADR 0093.
- **Teste:** `tests/Feature/TransactionPayment/TransactionPaymentEditContratoTest.php` — pré-condições anti-vácuo: o pagamento alheio existe e o usuário tem `edit_sell_payment` (o 404 não pode ser o gate de permissão).
- **Regressão que defende:** um `findOrFail` sem o escopo da transação devolvendo a tela de pagamento de outra empresa.
- **Status: 🧪 sem veredito** — o arquivo nunca foi executado (Pest roda só no CI/CT 100, ADR 0062).

---

## UC-TPEDT-02 · Pagamento próprio abre a tela com o que o charter promete `[must]`
- **Persona:** Larissa corrigindo um pagamento lançado errado.
- **Aceite:** Dado um pagamento de 100,00 da minha empresa · Quando abro `/payments/v2/{id}/edit` · Então recebo a tela `TransactionPayment/Edit` com o pagamento (mesmo id, valor 100,00), a transação dele (da minha empresa), as formas de pagamento habilitadas no local da venda (exatamente as habilitadas — com `cash` e `card` ligadas, vêm só essas duas) e a chave `accounts`.
- **Âncora:** `Edit.charter.md` §Props (`payment_line` · `transaction` · `payment_types` · `accounts`) + RUNBOOK F2 (`editInertia` "retorna payment_line + transaction + payment_types + accounts").
- **Teste:** `tests/Feature/TransactionPayment/TransactionPaymentEditContratoTest.php`. O smoke em quarentena (`TransactionPaymentInertiaSmokeTest`, cenário 6) cobre só o status; este caso cobre o conteúdo.
- **Regressão que defende:** a tela abrir sem o pagamento ou com a transação errada.
- **Status: 🧪 sem veredito** — mesma condição do UC-TPEDT-01.

---

## UC-TPEDT-03 · Sem permissão de editar pagamento, nem a tela nem o salvar passam `[must]`
- **Persona:** Larissa configurando perfis — quem só vende não altera o valor de um pagamento já recebido.
- **Aceite:** Dado um usuário da MINHA empresa sem `edit_sell_payment`, `edit_purchase_payment`, `all_expense.access` e `view_own_expense` · Quando abro `/payments/v2/{id}/edit` e quando envio `PUT /payments/{id}` · Então recebo 403 nos dois, e o pagamento segue com o valor, a data e a situação da venda de antes.
- **Âncora:** `Edit.charter.md` §Tier 0 ("RBAC: `edit_purchase_payment` OR `edit_sell_payment`") + paridade do modal legado (o `edit()` e o `update()` respondem 403 sem permissão).
- **Teste:** `tests/Feature/TransactionPayment/TransactionPaymentEditContratoTest.php` — usuário novo, sem papel; o banco é conferido depois do PUT (o status sozinho não prova que nada foi gravado).
- **Regressão que defende:** salvar por baixo da tela, com o PUT direto, sem a permissão que a tela exige.
- **Status: 🧪 sem veredito** — mesma condição do UC-TPEDT-01.

---

## UC-TPEDT-04 · Alterar o valor grava o novo valor e recalcula a situação da venda `[V0]` `[must]`
- **Persona:** Larissa — a cliente pagou 60,00, não 100,00, e a venda tem de voltar a mostrar saldo em aberto.
- **Aceite:** Dado uma venda de 100,00 paga com um pagamento de 100,00 · Quando envio, no formato do modal legado, valor `60,00` e data `10/10/2026 09:15` · Então:

  | o quê | antes | depois (conta à mão) |
  |---|---|---|
  | valor do pagamento | 100,00 | **60,00** |
  | data do pagamento | 2026-10-01 08:00 | **2026-10-10 09:15** |
  | soma paga da venda | 100,00 | **60,00** |
  | situação da venda (`payment_status`) | `paid` | **`partial`** (60 < 100 e > 0) |

- **Âncora:** `Edit.charter.md` §Diferenças ("mesmo endpoint `PUT /payments/{id}` reusado") + paridade do modal legado (`edit_payment_row` manda `paid_on` no formato da empresa e `amount` em pt-BR) + REGRA MESTRE (dupla prova).
- **Teste:** `tests/Feature/TransactionPayment/TransactionPaymentEditContratoTest.php` — caminho 1: a linha do pagamento; caminho 2: soma dos pagamentos da venda e `payment_status` da transação.
- **Regressão que defende:** valor gravado diferente do enviado (o incidente `num_uf` de 2026-06-05) ou a venda continuar "paga" depois de o pagamento cair.
- **Status: 🧪 sem veredito** — mesma condição do UC-TPEDT-01.

---

## UC-TPEDT-05 · Salvar pela tela React grava o valor digitado `[V0]` `[must]`
- **Persona:** Larissa usando a tela nova em vez do modal.
- **Aceite:** Dado uma venda de 100,00 com um pagamento de 100,00 · Quando abro a tela, troco só o valor para `60.5` e salvo · Então a tela envia `paid_on` no formato do campo de data e hora (`AAAA-MM-DDTHH:MM`) e o valor com vírgula decimal e 2 casas (`60,5`, via `paraNumUf`), o `update()` aceita, o pagamento passa a 60,50 com a mesma data, e a venda passa a `partial`.
- **Âncora:** `Edit.charter.md` §Intent ("editar um pagamento existente em página full ao invés de modal") + §Diferenças (submit reusa `PUT /payments/{id}`) + RUNBOOK F2 ("POST update reusa update() existente").
- **Teste:** `tests/Feature/TransactionPayment/TransactionPaymentEditContratoTest.php` — o caso confere primeiro o desfecho que o `update()` grava no flash `status`, depois o banco pelos dois caminhos (linha do pagamento + situação da venda). O formato do modal Blade segue coberto pelo UC-TPEDT-04.
- **Regressão que defende:** a tela nova não conseguir salvar o que ela mesma mostra.
- **Status: 🧪 sem veredito** — o vermelho foi medido no [run 38569047207](https://github.com/wagnerra23/oimpresso.com/actions/runs/38569047207) (`success=false`). Conserto: o `update()` lê `paid_on` com `uf_datetime_input` (ISO ou formato da empresa) e o `Edit.tsx` envia o valor por `paraNumUf`; o veredito novo vem da lane `PHP / Pest (Financeiro · MySQL)`.

---

## UC-TPEDT-06 · Salvar em cima de pagamento de outra empresa não muda nada dela `[T0]` `[V0]` `[must]`
- **Persona:** qualquer operador — o PUT pode ser montado à mão, fora da tela.
- **Aceite:** Dado um pagamento de 100,00 de OUTRO business · Quando envio `PUT /payments/{id}` com valor `10,00` · Então o pagamento alheio segue com 100,00, a mesma data e a mesma observação, e a venda alheia segue `paid`. **Controle:** o mesmo usuário com o mesmo payload altera o pagamento da própria empresa para 10,00.
- **Âncora:** `Edit.charter.md` §Tier 0 (multi-tenant) + RUNBOOK §Tier 0 ("`Transaction::where('business_id', $businessId)` em todo query") + ADR 0093.
- **Teste:** `tests/Feature/TransactionPayment/TransactionPaymentEditContratoTest.php` — assere o banco, não o status (sucesso e recusa podem sair com o mesmo código).
- **Regressão que defende:** alterar valor de pagamento de outra empresa pelo endpoint compartilhado.
- **Status: 🧪 sem veredito** — mesma condição do UC-TPEDT-01.

---

## UC-TPEDT-07 · Salvar em cima de pagamento alheio não mexe no adiantamento alheio `[T0]` `[V0]` `[must]`
- **Persona:** qualquer operador — pagamento que consome um adiantamento do cliente.
- **Aceite:** Dado um adiantamento de 500,00 de OUTRO business e um pagamento alheio de 100,00 que nasce dele · Quando envio `PUT /payments/{id}` do pagamento alheio com valor `10,00` · Então o adiantamento alheio segue com 500,00 e o pagamento alheio segue com 100,00. O `PUT` é recusado com **404** antes de qualquer escrita. **Controle (mesmo cálculo, empresa própria):** adiantamento 500,00 com filho 100,00 → `PUT` 10,00 → pai 410,00 = 500,00 − (100,00 − 10,00), filho 10,00.
- **Âncora:** as mesmas do UC-TPEDT-06 — o adiantamento também é dado de outra empresa.
- **Teste:** `tests/Feature/TransactionPayment/TransactionPaymentEditContratoTest.php` (dois `it()`: o cross-tenant e o controle do adiantamento próprio).
- **Regressão que defende:** escrita em outra empresa feita antes de o endpoint descobrir que a transação não é da empresa logada.
- **Status: 🧪 sem veredito** — o vermelho foi medido no [run 38569047207](https://github.com/wagnerra23/oimpresso.com/actions/runs/38569047207) (adiantamento alheio 500,00 → 410,00). O `update()` passou a conferir a empresa da venda antes de qualquer escrita (PR do conserto); o veredito novo vem da lane `PHP / Pest (Financeiro · MySQL)`.

---

## UC-TPEDT-08 · A tela abre quando a empresa tem contas bancárias `[must]`
- **Persona:** qualquer operador de empresa com o módulo de contas ativo.
- **Aceite:** Dado que a lista de contas vem do `accountsDropdown` com a entrada `"" => "nenhum"` que o Blade usa · Quando abro `/payments/v2/{id}/edit` · Então o formulário aparece, com o campo "Conta bancária", e a opção "— Nenhuma —" aparece uma vez só.
- **Fonte:** charter §Props (`accounts`, dropdown opcional) + §UX (campo "Account (select accounts, opcional)").
- **Teste:** `tests/js/transaction-payment-edit.test.tsx`.
- **Regressão que defende:** o Radix `Select` recusa item com valor vazio e derruba a tela inteira. Medido em produção em 2026-10-14 (biz=1, `/payments/v2/16482/edit`): tela em branco, console com *"A <Select.Item /> must have a value prop that is not an empty string"*.
- **Status: 🧪 sem veredito** — o veredito vem da lane do Vitest.

## UC-TPEDT-09 · Salvar o pagamento sem mudar nada não refaz a baixa `[V0]` `[must]`
- **Persona:** quem abre o pagamento para conferir ou corrigir a observação.
- **Aceite:** Dado um pagamento com baixa no Financeiro · Quando salvo sem mudar valor, forma, conta nem dia, pela tela, pela janela antiga ou pela edição da venda · Então nenhuma baixa nem movimento novo aparece no Financeiro, e a hora do pagamento fica com os segundos · E mudar o valor estorna a baixa e lança a nova, como antes.
- **Teste:** `tests/Feature/TransactionPayment/TransactionPaymentEditContratoTest.php` — `UC-TPEDT-09`.
- **Regressão que defende:** "30,25" da tela e "30.2500" do banco contavam como valores diferentes, e cada salvamento lançava um estorno e uma baixa iguais.
- **Status: 🧪**

## UC-TPEDT-10 · A recusa aparece como recusa, e a pessoa fica na tela `[V0]` `[must]`
- **Persona:** quem corrige o valor e digita mais do que a venda vale.
- **Aceite:** Dado uma venda de 100,00 com um pagamento de 100,00 · Quando salvo 100,01 pela tela · Então leio o motivo, continuo na tela com o que digitei, e o pagamento segue 100,00 · E, salvando 60,50, ele é gravado, o aviso de certo aparece uma vez e vou para a lista · E a janela antiga segue recebendo o aviso dela.
- **Teste:** `tests/Feature/TransactionPayment/TransactionPaymentEditContratoTest.php` (servidor) e `tests/js/transaction-payment-edit.test.tsx` (tela) — `UC-TPEDT-10`.
- **Regressão que defende:** a recusa voltava sem erro na página; a tela dizia "Pagamento atualizado.", ia para a lista e o digitado se perdia.
- **Status: 🧪**

---

## Backlog — achados sem teste ainda (prosa honesta, sem id)

- **[BACKLOG]** O GET da tela aceita 2 permissões (`edit_sell_payment`, `edit_purchase_payment`); o PUT aceita 4 (mais `all_expense.access` e `view_own_expense`). Quem tem só as de despesa salva por PUT sem conseguir abrir a tela. Decisão de produto: alinhar ou não.
- **[BACKLOG]** Pagamento com método `advance` não abre na edição (o `editInertia` e o `edit()` legado filtram `method != 'advance'`). O charter não fala disso.
- **[BACKLOG]** O charter cita `custom_pay_1/2/3`; o `update()` só lê `transaction_no_1..3`, e as formas de pagamento podem ir além do 3.
- **[BACKLOG]** O modal legado tem anexo (`document`) e contagem de cédulas (`denominations`); a tela React não tem nenhum dos dois. Lacuna de paridade para o cutover, sem decisão registrada.
