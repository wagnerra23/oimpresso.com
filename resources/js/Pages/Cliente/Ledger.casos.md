---
id: resources-js-pages-cliente-ledger-casos
casos: Extrato financeiro do cliente · /contacts/ledger
irmaos: Ledger.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — o SALDO do cliente ("quem me deve quanto") não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2026-12-22"
---

# Casos de Uso & Aceite — Extrato financeiro do cliente (Ledger)

> Primeiro trio aceso do módulo Cliente (casos_coverage era 0%). Tela que toca **VALOR** (saldo débito/crédito) — cada UC é ancorado no dente de cálculo `CalculoValorClienteTest`, que caracteriza e trava o saldo ATUAL sob a REGRA MESTRE (dupla confirmação por dois caminhos). Derivam do SDD [§6.2 CU-CLI-08/09](../../../../memory/requisitos/Cliente/SDD-cadastro-cliente-v1.0.md).
>
> ⚖️ **Onde estes UC rodam, e com que força** (medido 2026-07-27): lane `PHP / Pest (Cliente · MySQL)` — [`cliente-pest.yml`](../../../../.github/workflows/cliente-pest.yml), criada 2026-07-27, **advisory** (não está em [`required-checks-baseline.json`](../../../../governance/required-checks-baseline.json): reprova visível, **não bloqueia merge**). **Antes dela** o `CalculoValorClienteTest` rodava só no full-suite nightly do CT 100 e em **nenhuma** lane de PR — apesar de ser o dente `[V0]` do saldo do cliente. Onde as linhas abaixo dizem "passa no CI", leia-se **passava no nightly**. A frase "primeira lane acesa" da redação original era figurada; **lane de CI mesmo, só agora**.
>
> ⚠️ **Errata 2026-12-06:** o parágrafo acima afirmava que a lane `cliente-pest.yml` rodava o `CalculoValorClienteTest`. **Não rodava:** ela seleciona só `tests/Feature/Cliente/**`, e nenhuma das 5 versões do workflow na história do GitHub (controle positivo: `tests/Feature/Cliente` aparece 5× em cada) citava `CalculoValorCliente`; `test-lane-coverage.mjs` o listava fora de qualquer lane. Desde 2026-12-06 o arquivo é Pest com o UC no título de cada `it()` (o manifesto G-7 só carimba UC no título) e entra na lane como extra nomeado, com `app/Utils/Util.php` e `app/Utils/TransactionUtil.php` no gatilho.
>
> **Status:** ✅ passa (com prova no manifesto G-7) · 🧪 em teste/prova (teste cita o UC mas manifesto não regravado) · ⬜ não verificado · ❌ quebrou.

---

## UC-CLED-01 · Ver o saldo devedor do cliente já contando a devolução
- **Persona:** Larissa / Kamila — "quanto esse cliente me deve?" olhando o extrato, sem montar planilha.
- **Aceite:** Dado um cliente com venda finalizada + uma devolução (`is_return=1`) · Quando o saldo é computado · Então o número reflete a devolução com o **sinal certo** (a devolução SOBE o saldo devedor), sem dupla contagem — e uma implementação que ignorasse `is_return` daria um número diferente (red).
- **Teste:** `tests/Feature/Calculo/CalculoValorClienteTest.php` — `UC-CLED-01 · get contact due golden com devolucao` + `UC-CLED-01 · discriminacao versao que ignora is return seria red` (Pest, CT100, harness G-2).
- **Regressão que defende:** o incidente `num_uf` (2026-06-05, saldo inflado ~×100k) tornou concreto o risco de o saldo do cliente sair errado. Este UC trava o número golden.
- **Status: 🧪** — teste de cálculo escrito e passa no CI; volta a ✅ quando `casos:results` regravar o manifesto por-UC (G-7, sem fingir prova).

---

## UC-CLED-02 · A devolução sobe o saldo pelo valor exato, nunca em dobro
- **Persona:** Larissa — devolveu uma peça de R$ X; o saldo tem que subir exatamente X, não 2X nem descer.
- **Aceite:** Dado um saldo inicial · Quando entra uma devolução de valor X · Então o saldo devedor sobe em **exatamente +X** (property, para qualquer X).
- **Teste:** `tests/Feature/Calculo/CalculoValorClienteTest.php` — `UC-CLED-02 · property devolucao sobe saldo em exatamente o valor devolvido` (Pest property, CT100, harness G-2).
- **Status: 🧪** — property escrita e passa; volta a ✅ com o manifesto regravado.

---

## UC-CLED-03 · O saldo do resumo bate com o saldo do extrato (dupla confirmação)
- **Persona:** Larissa / Guilherme — o número que aparece na listagem (coluna "devendo") tem que ser o MESMO que fecha no rodapé do extrato; senão não dá pra confiar.
- **Aceite:** Dado o mesmo cliente · Quando comparo `Util::getContactDue` (resumo da listagem) com `TransactionUtil::getLedgerDetails(...)['all_balance_due']` (rodapé do extrato) · Então os **dois caminhos independentes convergem** para o mesmo valor (REGRA MESTRE — dupla confirmação).
- **Teste:** `tests/Feature/Calculo/CalculoValorClienteTest.php` — `UC-CLED-03 · dupla confirmacao contact due bate com ledger all balance due` (Pest, CT100, harness G-2).
- **Regressão que defende:** dois caminhos de cálculo (resumo vs extrato) com SQL próprio podem divergir silenciosamente; este UC torna a divergência uma falha de CI.
- **Status: 🧪** — teste escrito e passa; volta a ✅ com o manifesto regravado.

---

## UC-CLED-04 · O saldo de um cliente de outro tenant nunca entra no meu
- **Persona:** operador de qualquer negócio — o extrato só pode somar lançamentos do próprio `business_id` (Cliente é PII-heavy, Tier 0).
- **Aceite:** Dado um cliente com lançamentos e um cliente homônimo em OUTRO `business_id` · Quando computo o saldo do tenant corrente · Então o lançamento estrangeiro **nunca** entra na conta (isolamento multi-tenant é a única catraca de vazamento).
- **Teste:** `tests/Feature/Calculo/CalculoValorClienteTest.php` — `UC-CLED-04 · regua multi tenant business id estrangeiro zera o saldo` (Pest, CT100, harness G-2).
- **Regressão que defende:** vazamento cross-tenant no cálculo de saldo (ADR 0093 Tier 0 IRREVOGÁVEL).
- **Status: 🧪** — régua multi-tenant escrita e passa; volta a ✅ com o manifesto regravado.

---

## UC-CLED-05 · Parcelar um pagamento não muda o saldo (aditividade)
- **Persona:** Larissa — receber R$ X de uma vez ou em duas parcelas de X/2 tem que dar o mesmo saldo final.
- **Aceite:** Dado um pagamento de valor X · Quando ele é dividido em parcelas que somam X · Então o saldo do cliente é **idêntico** ao do pagamento único (property de aditividade).
- **Teste:** `tests/Feature/Calculo/CalculoValorClienteTest.php` — `UC-CLED-05 · property saldo e aditivo no split de pagamentos` (Pest property, CT100, harness G-2).
- **Status: 🧪** — property escrita e passa; volta a ✅ com o manifesto regravado.

---

## UC-CLED-06 · Abrir o extrato de um contato de outra empresa responde 404
- **Persona:** operador de qualquer empresa — trocar o `contact_id` na URL do extrato não pode mostrar o cliente de outra empresa.
- **Aceite:** Dado um contato da minha empresa e um de outra · Quando abro `/contacts/ledger?contact_id=` com cada um · Então o meu abre (200) e o alheio responde **404**, sem nome, celular nem e-mail dele; e `POST /contacts/send-ledger` com o contato alheio responde 404 sem enviar e-mail.
- **Teste:** `tests/Feature/Cliente/ClienteLedgerTenantIsolationTest.php` (Pest, lane Cliente · MySQL).
- **Regressão que defende:** até 2026-10-27 o extrato fazia `Contact::find($contact_id)` sem `business_id` e devolvia os dados do contato de outra empresa (ADR 0093 Tier 0). `Contact` não tem escopo global.
- **Status: ⬜** — teste novo (tenant 98 × adversário 99); vira 🧪 com o run verde da lane Cliente.

## UC-CLED-07 · Abrir o extrato serve a tela React
- **Persona:** Larissa — abre o extrato do cliente e vê a tela React, nunca o extrato Blade antigo.
- **Aceite:** Dado um contato da minha empresa, com a chave `MWART_CLIENTE_LEDGER` desligada · Quando faço `GET /contacts/ledger?contact_id=` · Então renderiza Inertia **`Cliente/Ledger`** com o contato pedido. O PDF (`action=pdf`) segue saindo pelo mPDF.
- **Teste:** `tests/Feature/Cliente/ClienteCutoverReactTest.php` (Pest, lane Cliente · MySQL).
- **Regressão que defende:** a volta do ramo Blade, apagado no cutover F5 de 2026-10-27.
- **Status: ⬜** — teste novo; vira 🧪 com o run verde da lane Cliente.

---

## UC-CLED-08 · O saldo de cada linha do extrato sai inteiro
- **Persona:** Larissa — lê a coluna Saldo para dizer ao cliente quanto ele devia em cada data.
- **Aceite:** Dado um cliente com saldo inicial de 5.000 · Quando abro o extrato · Então a primeira linha mostra 5.000,00 (nunca 5,00) · E a última linha é igual ao "Saldo atual" do topo e ao saldo da listagem de clientes · E o cartão diz de quem é a dívida.
- **Teste:** `tests/Feature/Calculo/CalculoValorClienteTest.php` (conta à mão + dois caminhos) + `tests/Feature/Cliente/ClienteLedgerTenantIsolationTest.php` (rota) + `tests/js/cliente-extrato-pagina.test.tsx` (tela) — `UC-CLED-08`.
- **Regressão que defende:** a tela fazia `(float)` do texto formatado e o saldo de mil para cima aparecia dividido por mil (visto em produção na biz=1 em 2026-12-22). Nenhum valor gravado muda.
- **Limite conhecido:** com desconto no extrato ou adiantamento não usado no período, `balance_due` não os abate e a última linha sim; é a conta herdada, não mexida aqui.
- **Status: 🧪**

## UC-CLED-11 · Sem período ou no Resumido, o saldo atual é o real
- **Persona:** Larissa — abre o extrato pela gaveta do cliente, sem escolher datas.
- **Aceite:** Dado saldo inicial de 5.000, venda de 1.234,56 e pagamento de 1.000 · Quando abro sem período, com só uma das datas ou no Resumido · Então "Saldo atual" é 5.234,56, igual ao da listagem · E no Resumido a coluna Saldo mostra o que falta em cada documento, como no PDF.
- **Teste:** `tests/Feature/Calculo/CalculoValorClienteTest.php` (cinco combinações) + `tests/Feature/Cliente/ClienteLedgerTenantIsolationTest.php` (rota sem período) — `UC-CLED-11`.
- **Regressão que defende:** sem período cada venda entrava duas vezes e o pagamento não era lido; no Resumido o pagamento não era abatido. Valia também para o PDF e para o saldo citado no e-mail. Nenhum valor gravado muda.
- **Status: ⬜** — vira 🧪 com o run verde da lane Cliente.

## UC-CLED-09 · Aplicar os filtros não recarrega a página
- **Aceite:** Dado o extrato aberto · Quando mudo as datas e clico em Aplicar · Então só o extrato é buscado, e o endereço guarda os filtros.
- **Teste:** `tests/js/cliente-extrato-pagina.test.tsx` — `UC-CLED-09`.
- **Status: 🧪**

## UC-CLED-10 · Excel baixa a planilha do que está na tela
- **Aceite:** Dado um extrato com lançamentos · Quando clico em Excel · Então baixo uma planilha com as mesmas linhas · E sem lançamento o botão fica desligado.
- **Teste:** `tests/js/cliente-extrato-pagina.test.tsx` — `UC-CLED-10`.
- **Regressão que defende:** o botão ia para `action=download`, que o servidor nunca tratou: só reabria a página.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

> Regra G-2: UC declarado sem teste citando o id = órfão. Itens SEM token de UC até existir teste real.

- **[BACKLOG] Export PDF abre em nova aba / Excel baixa** — exige stub de download no harness (mesmo padrão do caso de export da OficinaAuto). ⚠️ O id daquele UC foi **removido desta linha em 2026-07-27**: o `requisitos-status.mjs` extrai UC varrendo o TEXTO INTEIRO do `casos.md`, então citar o id de um UC de **outro módulo** em prosa o fazia entrar na contagem do Cliente (22 → 23) e ser dado como "coberto por teste" porque algum teste da Oficina contém a string. Falso-positivo do gerador, reportado ao dono do script; aqui só tirei o gatilho.
- **[BACKLOG] Os 3 KPI cards (débitos, créditos, saldo) somam a tabela** — render test da `Ledger.tsx` ancorado no payload de `getLedgerDetails`.

## Rastreabilidade (UC → CU do SDD → US do SPEC)

| UC | CU (SDD §6) | US (SPEC) |
|---|---|---|
| UC-CLED-01 | CU-CLI-08 | — |
| UC-CLED-02 | CU-CLI-08 | — |
| UC-CLED-03 | CU-CLI-08 | — |
| UC-CLED-04 | CU-CLI-09 · CU-CLI-11 | — |
| UC-CLED-05 | CU-CLI-08 | — |
| UC-CLED-06 | CU-CLI-09 · CU-CLI-11 | — |
| UC-CLED-07 | CU-CLI-08 | — |
| UC-CLED-08 | CU-CLI-08 | — |
| UC-CLED-09 | CU-CLI-08 | — |
| UC-CLED-10 | CU-CLI-08 | — |
| UC-CLED-11 | CU-CLI-08 | — |

> Coluna US vazia de propósito: o saldo do cliente (`getContactDue`/`getLedgerDetails`) **não tem US no SPEC** — o dente nasceu como onda de cálculo, não como US. É registro honesto de que a régua de valor mais crítica do módulo está fora do escopo declarado.

## Como rodar a suíte
1. **Pest (cálculo):** `docker exec oimpresso-staging php artisan test --filter=CalculoValorClienteTest` no CT100 (nunca local/Hostinger — proibições Tier 0).
2. **Manifesto:** `npm run casos:results` regrava `scripts/casos-test-results.json` (merge per-UC) → 🧪 vira ✅ quando o veredito real bate.
3. **Cadência:** rodar ao fim de toda mexida em `Ledger.tsx` ou nos métodos de saldo (`getContactDue`/`getLedgerDetails`). UC ❌ = regressão → lição + conserto.

## Trilha do tempo
- 2026-12-22 · [W+C] saldo por linha corrigido, filtros sem recarregar, Excel que baixa, coluna Local do protótipo (UC-CLED-08/09/10).
- 2026-12-16 · [F+C] A página ganha o botão **Enviar por e-mail** (modal compartilhado `_components/EnviarExtratoEmail.tsx`, já preenchido com o e-mail do cadastro), porque o Extrato da gaveta virou resumo e manda para cá (UC-CIDX-12 e UC-CIDX-49 em `Index.casos.md`). Os UC desta tela não citam o cabeçalho de botões; seguem como estão.
- 2026-10-27 · [CC] cutover F5: tela só React, fallback Blade apagado (sessão mig-nucleo-contatos-geral).
- 2026-07-27 · [CC] chip S-Cliente do passo 5 (agent `sdd-from-source`). **Nenhum UC reescrito** — o dente `[V0]` segue intacto (mexer em `getContactDue`/`getLedgerDetails` é US separada sob REGRA MESTRE). Correção factual: o dente de valor do saldo do cliente rodava **só no nightly**, em nenhuma lane de PR; lane criada agora, **advisory**, com a força declarada. + ponteiro pro SDD §6.2. Refs: [SDD Cliente](../../../../memory/requisitos/Cliente/SDD-cadastro-cliente-v1.0.md) · [ADR 0351](../../../../memory/decisions/0351-sdd-from-source.md).
- 2026-07-08 · [CC] criado — 1ª lane do módulo Cliente (casos_coverage 0% → trio Ledger fechado). 5 UCs ancorados no dente `CalculoValorClienteTest` (getContactDue + getLedgerDetails all_balance_due + dupla confirmação + multi-tenant), parte de "ligar a máquina do protocolo" (SDD anti-fachada). Statuses 🧪 (teste cita o UC e passa; manifesto per-UC regrava depois). Refs: [ADR 0264](../../../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md) G-1/G-2 · REGRA MESTRE cálculo de valor (proibicoes.md).
- 2026-10-27 · [CC] UC-CLED-06: extrato e envio por e-mail passam a recusar contato de outra empresa (404). Furo achado na migração do núcleo (sessão mig-nucleo-contatos-geral).
