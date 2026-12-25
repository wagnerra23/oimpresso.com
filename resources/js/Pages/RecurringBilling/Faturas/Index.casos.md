---
id: resources-js-pages-recurring-billing-faturas-index-casos
casos: Faturas da cobrança recorrente · /recurring-billing/faturas
irmaos: Index.charter.md (lei)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: fatura é dinheiro — cancelar a errada, duplicar a certa ou perder o filtro tem custo direto.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "2026-12-25 (PR #13440, contrato da mensalidade) — Pest EXECUTADO em MySQL 8 e vitest EXECUTADO, os dois fora da CI; o Status segue do manifesto G-7. ---- REGISTRO ANTERIOR: 2026-12-21 (PR hero do tema escuro) — só a cor do cartão Pago este mês no tema escuro (sem dado, handler nem copy). vitest EXECUTADO local: recurring-faturas-cancelar-e-vazio 6 passed. ---- REGISTRO ANTERIOR: last_run 2026-12-20. 2026-12-20 (PR cancelar sem JSON cru, screen-qa) — vitest EXECUTADO local: tests/js/recurring-faturas-cancelar-e-vazio.test.tsx 6 passed (UC-RBFAT-20/21 e parte de tela do UC-RBFAT-16); contra a tela anterior 6 failed. Pest da lane NAO executado aqui (só CT 100/CI): o Status segue vindo do manifesto G-7. ---- REGISTRO ANTERIOR: last_run 2026-12-19. 2026-12-19 (lane recurringbilling-pest, run 50468870988, workflow_dispatch na branch do PR #12806) — SUITE EXECUTADA: 115 passed (539 assertions), 0 skip. Revalida a mudanca da tela no #12742 (boleto da fatura, UC-RBFAT-14..17 via BoletoDaFaturaContratoTest) e prova os novos UC-RBFAT-18/19 (MensalidadeComNfsePontaAPontaTest). ---- REGISTRO ANTERIOR: last_run 2026-12-03. 2026-12-03 (casos-coverage do main) — REVALIDACAO ANALITICA por conferência do diff, suite NAO executada. O único commit na tela depois do last_run é o #11393 (merge em 24/11): a largura dos selects de gateway e período passa para um contêiner de 150px e 160px. aria-label, valores e applyFilters iguais; UC-RBFAT-01 segue com os mesmos parâmetros. A revalidação já estava no registro abaixo, com a data da véspera do merge. ---- REGISTRO ANTERIOR: last_run 2026-11-23. 2026-11-23 (PR forma do protótipo, auditoria RecurringBilling) — REVALIDACAO ANALITICA, suite NAO executada (Pest só no CT 100). O que a mudanca E: so a largura dos selects de gateway e periodo (contêiner de 150px e 160px), que ocupavam a linha inteira em producao. Nenhum UC asserta layout; os parametros do filtro sao os mesmos. ---- REGISTRO ANTERIOR: last_run 2026-11-23. 2026-11-23 (PR forma do protótipo, auditoria RecurringBilling) — REVALIDACAO ANALITICA, suite NAO executada (Pest só no CT 100). O que a mudanca E: forma da tela (filtros numa linha, busca no cabecalho da lista, pilula com borda e cor por token, gateway como etiqueta de texto, sem o CTA desabilitado, chip Reembolsadas). Zero linha de controller, service ou query. Os 13 UCs sao de dado, tenant, cancelamento, geracao e estorno: nenhum asserta marcacao. O UC-RBFAT-01 (filtros combinam) segue com os mesmos parametros status/gateway/periodo/q no router.reload; o status refunded ja era aceito pelo repositorio. Status segue do manifesto G-7. ---- REGISTRO ANTERIOR: last_run 2026-10-13. 2026-10-13 (PR contratos de tela, recorrente thread 01) — REVALIDACAO ANALITICA, suite NAO executada. A mudanca na tela sao so atributos data-contract (ancoras do contrato de tela), sem dado, handler, copy nem classe; nenhum UC afirma ancora. ---- REGISTRO ANTERIOR: last_run 2026-09-08. 2026-09-08 (PR tokenizacao da superficie) — REVALIDACAO ANALITICA, suite NAO executada. Por que: Pest so roda no CT 100 (proibicao Tier 0) e o checkout de la nao contem esta mudanca, entao rodar ali produziria recibo de OUTRO codigo. O que a mudanca E: 518 trocas de `className` (cor crua -> token do DS: bg-white->bg-card, text-stone-*->text-foreground/muted-foreground, ring/border-stone-*->ring/border-border). Zero linha de logica, controller, service ou query. MEDIDO, nao lido: (a) grep por `className|bg-white|text-stone|oklch|css|tailwind|style=` nos 14 arquivos de teste citados por estes casos.md devolveu 0 hits em TODOS, com controle positivo (8 a 33 asserts casam por arquivo, logo o grep funciona); (b) as cores de STATUS ficaram INTACTAS — o diff toca emerald/amber/rose em 2 pontos e ambos sao vizinhanca neutra (`border-stone-300`->`border-border` ao lado de um `focus:ring-rose-100` preservado, e o cinza do icone NAO-pinado ao lado de um `fill-amber-500` preservado), o que mantem o UC-RBSUB-07 ("Larissa/Wagner leem a lista por cor") valido; (c) contraste medido no runtime antes/depois: identico (425 passam AA / 27 reprovam / pior 1.00 nos dois estados). Isto NAO substitui execucao: o Status continua vindo do manifesto G-7, que a lane do PR alimenta. ---- REGISTRO ANTERIOR: last_run 2026-07-28."
---

# Casos de Uso & Aceite — Faturas (`/recurring-billing/faturas`)

> **Âncora:** `CU-RB-11` (consultar faturas), `CU-RB-06` (cancelar fatura no gateway) e `CU-RB-03`
> (gerar as faturas do ciclo) do
> [SDD §6.1](../../../../../memory/requisitos/RecurringBilling/SDD-cobranca-recorrente-v1.0.md).
> Os UC derivam do **contrato**, nunca do `.tsx`.
>
> **Por que o gerador e o refund moram aqui:** eles não têm tela própria, e esta é a tela **do
> artefato que eles produzem e desfazem** (a fatura). Criar um arquivo paralelo pra "fluxo sem tela"
> seria tipo novo — proibido ([ADR 0351](../../../../../memory/decisions/0351-sdd-from-source.md) D-B).
>
> ⚠️ **Força do veredito.** _(atualizado 2026-08-02; a redação anterior dizia "zero linhas do módulo
> em `.github/ci-sqlite-pest.list`" — era verdade até
> [PR #5194](https://github.com/wagnerra23/oimpresso.com/pull/5194) e deixou de ser.)_
>
> Os `it()` passaram a carregar o **UC-id no título** (antes só no docblock, o que os deixava fora do
> manifesto G-7 por construção) e os arquivos desta tela entraram na **lane sqlite** do `ci.yml`, que
> o `casos-results-publish` colhe — **os 4, desde 2026-08-03**.
>
> ### `UC-RBFAT-08` — o que a lane revelou, e a errata do meu próprio diagnóstico
>
> _(A redação de 02/08 dizia que **o contador do serviço** estava errado e que o remédio era `[V0]`
> de [W]. **Estava errado — o defeito era do teste.** Fica registrado, não apagado.)_
>
> Quando a lane rodou `InvoiceGeneratorServiceTest` pela primeira vez (run 30778559754),
> `2. Idempotência: 2x run() nao duplica invoice` reprovou em `skipped == 1` (veio `0`).
>
> O que estava realmente acontecendo: o teste simulava a re-execução com
> `$sub->update(['next_due_date' => …])` sobre uma instância **stale**. O 1º run já gravara
> `2026-08-15` no banco, mas o modelo em memória ainda acreditava valer `2026-07-15` — então
> `getDirty()` vinha **vazio** e o Eloquent **não emitia UPDATE nenhum**. A linha continuava em
> agosto, o 2º run **não achava candidato**, e `generated == 0` passava por **ausência de trabalho**.
>
> Ou seja: o assert que "passava" (linha 225) passava pelo motivo errado — **verde por não-execução**
> (`LC-13`) dentro do teste que afirma provar idempotência. O `skipped == 1` era o **único** assert
> que denunciava isso, e eu o li como "o contador mente".
>
> Fix: `UPDATE` de query-builder (que sempre emite SQL) + **pré-condição anti-vácuo** provando que a
> assinatura voltou a ser candidata antes de afirmar qualquer coisa sobre o 2º run.
> **O serviço está correto e não foi tocado** — zero mudança em código que mexe com valor.
>
> Status segue **🧪**: quem carimba ✅ é o cron `casos-results-publish` (07:30 BRT); não rodei nada
> localmente (CT 100).

## Rastreabilidade

| UC | Caso de uso | Prio | CU | Teste | Status |
|----|-------------|------|----|-------|--------|
| UC-RBFAT-01 | Filtros de status · gateway · período · busca combinam | must | `CU-RB-11` 1 | `Wave7FaturasIndexTest` | 🧪 |
| UC-RBFAT-02 | KPIs agregam pago-mês, pendente, atrasado e total | must | `CU-RB-11` 2 | `Wave7FaturasIndexTest` | 🧪 |
| UC-RBFAT-03 | Fatura de outro business não aparece | must `[T0]` | `CU-RB-11` 3 | `Wave7FaturasIndexTest` | 🧪 |
| UC-RBFAT-04 | Paginação reporta meta correta | must | `CU-RB-11` 4 | `Wave7FaturasIndexTest` | 🧪 |
| UC-RBFAT-05 | **Fatura paga NUNCA é cancelada** — 422 "use estorno" | must `[V0]` | `CU-RB-06` 2 | `AssinaturaCobrancaServiceTest` | 🧪 |
| UC-RBFAT-06 | Cancelar de novo é no-op — não chama o gateway | must `[V0]` | `CU-RB-06` 3 | `AssinaturaCobrancaServiceTest` | 🧪 |
| UC-RBFAT-07 | Fatura que nunca foi ao gateway cancela local | must | `CU-RB-06` 4 | `AssinaturaCobrancaServiceTest` | 🧪 |
| UC-RBFAT-08 | Uma fatura por competência — 2× o job não duplica | must `[V0]` | `CU-RB-03` 2 | `InvoiceGeneratorServiceTest` | 🧪 |
| UC-RBFAT-09 | Vencimento avança sem transbordar o mês | must `[V0]` | `CU-RB-03` 3 | `InvoiceGeneratorServiceTest` | 🧪 |
| UC-RBFAT-10 | Pausada/cancelada não faturam · dry-run não escreve · lead antecipa | must | `CU-RB-03` 4 | `InvoiceGeneratorServiceTest` | 🧪 |
| UC-RBFAT-11 | O job de um business não toca o outro | must `[T0]` | `CU-RB-03` 5 | `InvoiceGeneratorServiceTest` | 🧪 |
| UC-RBFAT-12 | **Sem a flag, o estorno não sai** | must `[V0]` | `CU-RB-08` 1 | `RefundCobrancaAsaasJobTest` | 🧪 |
| UC-RBFAT-13 | Estorno é idempotente e recusa documento alheio | must `[V0]` `[T0]` | `CU-RB-08` 2/3/4 | `RefundCobrancaAsaasJobTest` | 🧪 |
| UC-RBFAT-14 | Gerar boleto manda o valor da fatura em centavos exatos e liga a fatura à cobrança | must `[V0]` | US-RECURRINGBILLING-003 | `BoletoDaFaturaContratoTest` | 🧪 |
| UC-RBFAT-15 | Fatura com boleto pagável não emite outro; atrasada sai com vencimento de hoje | must `[V0]` | US-RECURRINGBILLING-003 | `BoletoDaFaturaContratoTest` | 🧪 |
| UC-RBFAT-16 | Paga, cancelada, abaixo de 1,00 ou com a chave desligada não emite | must `[V0]` | US-RECURRINGBILLING-003 | `BoletoDaFaturaContratoTest` | 🧪 |
| UC-RBFAT-17 | Boleto de outra empresa não aparece nem é emitido; sem permissão é 403 | must `[T0]` | US-RECURRINGBILLING-003 | `BoletoDaFaturaContratoTest` | 🧪 |
| UC-RBFAT-20 | Cancelar confirma num diálogo acessível e mostra a recusa do servidor | must | `CU-RB-06` | `recurring-faturas-cancelar-e-vazio.test.tsx` | 🧪 |
| UC-RBFAT-21 | Vazio de primeira vez ≠ vazio de filtro; prazo só em fatura aberta | should | `CU-RB-11` | `recurring-faturas-cancelar-e-vazio.test.tsx` | 🧪 |

---

## UC-RBFAT-01 · Os filtros combinam · `must`
- **Persona:** Eliana [E] procura "quem está atrasado no Inter" pra cobrar.
- **Aceite:** Dado faturas de status e gateways variados · Quando aplico `status=paid` +
  `gateway=inter` + `periodo=atrasados` + busca por nome do cliente **ou** número do documento ·
  Então só sobram as linhas que satisfazem **todos** os filtros ao mesmo tempo.
- **Teste:** [`Wave7FaturasIndexTest`](../../../../../Modules/RecurringBilling/Tests/Feature/Wave7FaturasIndexTest.php) — `R-RB-WAVE7-2`.
- **Contrato:** `CU-RB-11` item 1.
- **Regressão que defende:** filtro virar `orWhere` (mostra o que não devia) ou a busca deixar de
  cobrir o número do documento — que é como o cliente identifica o boleto ao telefone.
- **Status: 🧪**

---

## UC-RBFAT-02 · Os KPIs agregam o que dizem agregar · `must`
- **Aceite:** Dado faturas pagas, pendentes e vencidas · Quando a tela carrega · Então
  `pago_mes` + `pendente` + `atrasado` + `count_overdue` + `total_faturas` refletem o conjunto real.
- **Teste:** [`Wave7FaturasIndexTest`](../../../../../Modules/RecurringBilling/Tests/Feature/Wave7FaturasIndexTest.php) — `R-RB-WAVE7-5`.
- **Contrato:** `CU-RB-11` item 2.
- **Regressão que defende:** o hero "Pago este mês" contar fatura cancelada/estornada.
- **Status: 🧪**

---

## UC-RBFAT-03 · Fatura de outro business não aparece · `must` `[T0]`
- **Aceite:** Dado faturas em biz=1 · Quando um usuário biz=99 abre a lista · Então nenhuma linha
  de biz=1 aparece.
- **Teste:** [`Wave7FaturasIndexTest`](../../../../../Modules/RecurringBilling/Tests/Feature/Wave7FaturasIndexTest.php) — `R-RB-WAVE7-3`.
- **Contrato:** `CU-RB-11` item 3 + `CU-RB-10` + [ADR 0093](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
  Teste biz=1 vs biz=99, **nunca biz=4** ([ADR 0101](../../../../../memory/decisions/0101-tests-business-id-1-nunca-cliente.md)).
- **Regressão que defende:** ver o valor a receber de outra empresa é o pior bug do projeto.
- **Status: 🧪**

---

## UC-RBFAT-04 · A paginação reporta meta correta · `must`
- **Aceite:** Dado N faturas · Quando pagino · Então `current_page`/`last_page`/`per_page`/`total`
  batem — e os eager loads (cliente, assinatura, plano) vêm juntos (sem N+1).
- **Teste:** [`Wave7FaturasIndexTest`](../../../../../Modules/RecurringBilling/Tests/Feature/Wave7FaturasIndexTest.php) — `R-RB-WAVE7-1`, `-4`.
- **Contrato:** `CU-RB-11` itens 4 e 5.
- **Regressão que defende:** meta errada faz o operador achar que cobrou tudo quando faltam páginas.
- **Status: 🧪**

---

## UC-RBFAT-05 · Fatura paga NUNCA é cancelada · `must` `[V0]`
- **Persona:** Eliana clica "Cancelar" numa linha errada. O sistema tem que **impedir**, não obedecer.
- **Aceite:** Dado uma fatura `status='paid'` · Quando peço o cancelamento · Então **422** com
  *"Invoice já paga. Use estorno em vez de cancelamento."*, o gateway **não** é chamado, e o status
  permanece `paid`.
- **Teste:** [`AssinaturaCobrancaServiceTest`](../../../../../Modules/RecurringBilling/Tests/Feature/AssinaturaCobrancaServiceTest.php)
  — `bloqueia cancelamento quando invoice paga e sugere estorno`.
- **Contrato:** `CU-RB-06` item 2 + [proibicoes](../../../../../memory/proibicoes.md) §REGRA MESTRE
  valor — dinheiro recebido não some por clique de tela.
- **Regressão que defende:** o guard virar `if (!in_array($status, [...]))` mal escrito e deixar
  `paid` passar → o título é baixado no banco e o dinheiro já entrou: divergência silenciosa entre
  conciliação e sistema.
- **Status: 🧪**

---

## UC-RBFAT-06 · Cancelar de novo é no-op · `must` `[V0]`
- **Aceite:** Dado uma fatura já `canceled` · Quando peço o cancelamento outra vez · Então a resposta
  é `ok` com `skipped='already_canceled'` e **o gateway não é chamado** (`gateway_call:false`).
- **Teste:** [`AssinaturaCobrancaServiceTest`](../../../../../Modules/RecurringBilling/Tests/Feature/AssinaturaCobrancaServiceTest.php)
  — `retorna idempotente quando invoice já canceled (skip gateway)`.
- **Contrato:** `CU-RB-06` item 3 + [ADR tech/0001](../../../../../memory/requisitos/RecurringBilling/adr/tech/0001-idempotencia-charge-attempts-e-webhooks.md).
- **Regressão que defende:** duplo-clique disparando 2 cancelamentos no banco — o segundo pode voltar
  erro do gateway e assustar o operador com um problema que não existe.
- **Status: 🧪**

---

## UC-RBFAT-07 · Fatura que nunca foi ao gateway cancela local · `must`
- **Aceite:** Dado uma fatura sem `gateway`/`gateway_ref` (nunca virou boleto) · Quando cancelo ·
  Então ela vira `canceled` **localmente**, com `gateway_call:false` e sem erro.
- **Teste:** [`AssinaturaCobrancaServiceTest`](../../../../../Modules/RecurringBilling/Tests/Feature/AssinaturaCobrancaServiceTest.php)
  — `cancela local quando invoice nunca foi enviada ao gateway`.
- **Contrato:** `CU-RB-06` item 4.
- **Regressão que defende:** tentar cancelar no gateway uma referência que não existe → exceção que
  trava a tela por um caso trivial.
- **Status: 🧪**

---

## UC-RBFAT-08 · Uma fatura por competência · `must` `[V0]`
- **Persona:** o cliente recebe **um** boleto por mês. Dois = ligação de reclamação e risco de
  pagamento duplicado.
- **Aceite:** Dado uma assinatura vencendo · Quando `InvoiceGeneratorService::run()` roda **duas
  vezes** no mesmo dia · Então existe **exatamente uma** fatura naquela competência `YYYY-MM` e a 2ª
  execução conta `skipped`. A competência já faturada **avança o vencimento** para o próximo ciclo
  (sem criar fatura): até 2026-11-19 a assinatura ficava presa, contando `skipped` todo dia e sem
  nunca gerar o mês seguinte (achado d7 da auditoria RecurringBilling).
- **Teste:** [`InvoiceGeneratorServiceTest`](../../../../../Modules/RecurringBilling/Tests/Feature/InvoiceGeneratorServiceTest.php)
  — `1. Cria invoice…` + `2. Idempotência: 2x run() nao duplica invoice` +
  `d7. Competência já faturada avança o vencimento sem criar fatura`.
- **Contrato:** `CU-RB-03` itens 1 e 2 + [ADR tech/0001](../../../../../memory/requisitos/RecurringBilling/adr/tech/0001-idempotencia-charge-attempts-e-webhooks.md).
- **Regressão que defende:** a chave de idempotência mudar de competência pra `created_at` — o job
  reexecutado (retry, cron duplicado) passaria a cobrar 2×.
- **Status: 🧪** · **cross-check `[V0]`:** o 2º caminho independente é
  [`tests/Feature/Calculo/CalculoRecurringBillingTest`](../../../../../tests/Feature/Calculo/CalculoRecurringBillingTest.php),
  que trava a cópia `plan.valor → invoice.valor` a partir de fora do módulo.

---

## UC-RBFAT-09 · O vencimento avança sem transbordar o mês · `must` `[V0]`
- **Persona:** cliente com âncora no dia 31. Em fevereiro, o vencimento tem que cair no **último dia
  de fevereiro** — não em 3 de março.
- **Aceite:** Dado `next_due_date` = dia 31 e ciclo mensal · Quando o job avança o ciclo · Então usa
  `addMonthsNoOverflow` (31/jan → 28 ou 29/fev), **nunca** transbordando pro mês seguinte.
- **Teste:** [`InvoiceGeneratorServiceTest`](../../../../../Modules/RecurringBilling/Tests/Feature/InvoiceGeneratorServiceTest.php)
  — `3. Avanca next_due_date += 1 mes (monthly) preservando anchor`.
- **Contrato:** `CU-RB-03` item 3.
- **Regressão que defende:** trocar por `addMonth()` cru — o vencimento deslizaria pra frente todo
  mês e a assinatura "andaria" no calendário. É `[V0]` porque muda **quando** o dinheiro entra.
- **Status: 🧪** · **cross-check `[V0]`:** `CalculoRecurringBillingTest` caracteriza as **3**
  implementações divergentes de "próximo vencimento" (`SDD §9.2` · US-RB-056) e declara esta como a
  fonte de verdade — é ela que fatura.

---

## UC-RBFAT-10 · Pausada não fatura · dry-run não escreve · lead antecipa · `must`
- **Aceite:** Dado assinaturas `paused`/`canceled` · Quando o job roda · Então elas são puladas. Dado
  `dryRun=true` · Então o job **conta** sem gravar nada. Dado `leadDays=3` · Então vencimentos até
  hoje+3 entram (e com `leadDays=0`, não).
- **Teste:** [`InvoiceGeneratorServiceTest`](../../../../../Modules/RecurringBilling/Tests/Feature/InvoiceGeneratorServiceTest.php)
  — `4. Skipa subscription paused/canceled`, `5. dry-run nao escreve mas conta`, `6. lead-days antecipa`.
- **Contrato:** `CU-RB-03` item 4.
- **Regressão que defende:** faturar assinatura pausada é cobrar quem pediu pra parar — dano de
  reputação direto. E `dry-run` que escreve destrói a única ferramenta segura de simulação (que a
  REGRA MESTRE exige antes de qualquer escrita em prod).
- **Status: 🧪**

---

## UC-RBFAT-11 · O job de um business não toca o outro · `must` `[T0]`
- **Aceite:** Dado assinaturas vencidas em biz=1 · Quando `run(99)` executa · Então **nada** de biz=1
  é lido, faturado ou avançado. E cada fatura gerada deixa rastro na timeline
  (`SubscriptionEvent kind=charge`).
- **Teste:** [`InvoiceGeneratorServiceTest`](../../../../../Modules/RecurringBilling/Tests/Feature/InvoiceGeneratorServiceTest.php)
  — `7. Cross-tenant Tier 0: biz=99 NAO vaza biz=1`, `8. Logga SubscriptionEvent kind=event-charge`.
- **Contrato:** `CU-RB-03` itens 5 e 6 + `CU-RB-10`.
- **Regressão que defende:** um job de fila sem `$businessId` explícito no construtor lê `session()`
  (que não existe em fila) e vira "business 0" — o vetor Tier 0 nº 1 dos jobs.
- **Status: 🧪**

---

## UC-RBFAT-12 · Sem a flag, o estorno não sai · `must` `[V0]`
- **Persona:** [W] é o único que pode decidir devolver dinheiro. O sistema **não** decide sozinho.
- **Aceite:** Dado `ASAAS_REFUND_ENABLED=false` (**o default**) · Quando o
  `RefundCobrancaAsaasJob` roda · Então **nenhuma** chamada `POST /v3/payments/{id}/refund` é feita —
  só um `warning` de log com o TODO.
- **Teste:** [`RefundCobrancaAsaasJobTest`](../../../../../Modules/RecurringBilling/Tests/Feature/RefundCobrancaAsaasJobTest.php)
  — `3. flag ASAAS_REFUND_ENABLED=false → NÃO chama API, só loga TODO`.
- **Contrato:** `CU-RB-08` item 1 + [proibicoes](../../../../../memory/proibicoes.md) §FSM —
  *"Wagner ativa manual no `.env` após validação homolog"*.
- **Regressão que defende:** o dia em que alguém "simplificar" a guarda e o job passar a estornar em
  produção sozinho. Este é o UC mais barato de escrever e o mais caro de perder.
- **Status: 🧪**

---

## UC-RBFAT-13 · Estorno é idempotente e recusa documento alheio · `must` `[V0]` `[T0]`
- **Aceite:** Dado uma charge **já** `REFUNDED` · Então o job é **no-op** (não estorna 2×). Dado um
  `businessId` diferente do dono do documento · Então **`RuntimeException`**. Dado `doc_type` que não
  é `boleto_asaas` · Então **`RuntimeException`**.
- **Teste:** [`RefundCobrancaAsaasJobTest`](../../../../../Modules/RecurringBilling/Tests/Feature/RefundCobrancaAsaasJobTest.php)
  — `2. idempotência…`, `4. cross-tenant…`, `5. doc_type != boleto_asaas…`.
- **Contrato:** `CU-RB-08` itens 2, 3 e 4.
- **Regressão que defende:** estorno duplo (devolve 2× o mesmo dinheiro) e estorno cross-tenant
  (devolve dinheiro de outra empresa) — os dois piores desfechos possíveis deste fluxo.
- **Status: 🧪**

---

## UC-RBFAT-14 · Gerar boleto manda o valor da fatura em centavos exatos · `must` `[V0]`
- **Aceite:** Dado a fatura em aberto de 149,90 · Quando o operador clica "Gerar boleto" · Então o
  banco recebe **14.990 centavos** (e 1.234,56 → 123.456), `origem_type = invoice`, `origem_id` = a
  fatura, vencimento da fatura e chave `rbinvoice-{id}-e1`; e a fatura passa a ter `gateway_ref` da
  cobrança (o cancelamento dela cancela no banco).
- **Teste:** [`BoletoDaFaturaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/BoletoDaFaturaContratoTest.php) — `UC-RBFAT-14`.
- **Contrato:** US-RECURRINGBILLING-003 (boleto impresso; o envio ao cliente é o da US-RB-060).
- **Regressão que defende:** boleto com valor diferente da fatura (float no caminho) ou cobrança
  solta, que o pagamento não fecha e o cancelamento não alcança.
- **Status: 🧪**

---

## UC-RBFAT-15 · Fatura com boleto pagável não emite outro · `must` `[V0]`
- **Aceite:** Dado a fatura com cobrança de boleto `emitida` ou `vencida` · Quando pede o boleto ·
  Então recebe o PDF e a linha do existente e o banco **não** é chamado. Dado só um boleto
  `cancelado` e a fatura atrasada · Então emite outro, com vencimento **hoje** e chave `-e2`.
- **Teste:** [`BoletoDaFaturaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/BoletoDaFaturaContratoTest.php) — `UC-RBFAT-15`.
- **Contrato:** US-RECURRINGBILLING-003.
- **Regressão que defende:** dois boletos vivos para a mesma fatura (o cliente paga duas vezes; o
  banco cobra duas tarifas).
- **Status: 🧪**

---

## UC-RBFAT-16 · Paga, cancelada, abaixo de 1,00 ou chave desligada não emite · `must` `[V0]`
- **Aceite:** Fatura `paid` ou `canceled` → **422**; valor 0,99 → **422**; com
  `recurringbilling.boleto_da_fatura` desligada → **403**. Em nenhum caso o banco é chamado nem a
  fatura muda.
- **Teste:** [`BoletoDaFaturaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/BoletoDaFaturaContratoTest.php) — `UC-RBFAT-16`.
- **Contrato:** US-RECURRINGBILLING-003; chave desligada por padrão (ligar é decisão [W]).
- **Na tela:** [`recurring-faturas-cancelar-e-vazio.test.tsx`](../../../../../tests/js/recurring-faturas-cancelar-e-vazio.test.tsx)
  — com a chave no padrão (desligada) nenhuma ação de boleto aparece; ligada só dentro do teste.
- **Status: 🧪**

---

## UC-RBFAT-17 · Boleto de outra empresa não aparece nem é emitido · `must` `[T0]`
- **Aceite:** Fatura do 99 pedida pelo 98 → **404**. Cobrança do 99 com o mesmo `origem_id` de uma
  fatura do 98 **não** conta como "já tem boleto" no 98. Sem `recurringbilling.invoices.charge` →
  **403**, antes de tocar o serviço.
- **Teste:** [`BoletoDaFaturaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/BoletoDaFaturaContratoTest.php) — `UC-RBFAT-17`.
- **Contrato:** US-RECURRINGBILLING-003 + ADR 0093.
- **Status: 🧪**

---

## UC-RBFAT-22 · O boleto da mensalidade sai sozinho a tempo do lembrete, uma vez só · `must` `[V0]`
- **Aceite:** Com as duas chaves ligadas, `rb:emitir-boletos` emite o boleto da fatura em aberto que vence
  de hoje a 10 dias, com o valor e o vencimento dela. Fatura que já teve cobrança (mesmo cancelada),
  vencida, longe do vencimento ou de assinatura pausada fica de fora. `--dry-run` não chama o banco.
  A exceção é o boleto que **não saiu** (UC-RBFAT-27 e 28).
- **Teste:** [`BoletoDaFaturaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/BoletoDaFaturaContratoTest.php) — `UC-RBFAT-22`.
- **Contrato:** US-RECURRINGBILLING-003 · régua de atraso (UC-CRREG-24).
- **Status: 🧪**

---

## UC-RBFAT-23 · Boleto automático só na empresa que ligou · `must` `[T0]`
- **Aceite:** Sem a lista de empresas, sem a chave do boleto, ou pedindo uma empresa fora da lista, nada é
  emitido. As duas chaves nascem desligadas (ligar é decisão [W]: o banco cobra tarifa).
- **Teste:** [`BoletoDaFaturaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/BoletoDaFaturaContratoTest.php) — `UC-RBFAT-23`.
- **Contrato:** US-RECURRINGBILLING-003 + ADR 0093.
- **Status: 🧪**

---

## UC-RBFAT-27 · Boleto recusado pelo banco volta à fila, com limite · `must` `[V0]`
- **Aceite:** Quando o banco lê o pedido e diz não, a cobrança fica com erro e guarda o motivo (sem o dado do
  cliente que foi recusado). A rotina tenta de novo no dia seguinte e para depois de três recusas. O botão
  "Gerar boleto" continua podendo.
- **Teste:** [`BoletoDaFaturaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/BoletoDaFaturaContratoTest.php) — `UC-RBFAT-27`.
- **Contrato:** US-RECURRINGBILLING-003 · muda em parte a regra que deixava a cobrança com erro de fora.
- **Status: 🧪**

---

## UC-RBFAT-28 · Banco sem resposta: pergunta antes de emitir outro · `must` `[V0]`
- **Aceite:** Se o banco não respondeu, a próxima emissão pergunta a ele primeiro. O boleto saiu: a cobrança
  recebe os dados dele e nenhum outro é pedido. Não saiu, com a lista inteira na mão: emite um. Na dúvida
  (banco fora do ar, lista incompleta, dois iguais, valor diferente, pedido de menos de 15 minutos): não emite.
  Só o Inter tem essa consulta; nos outros bancos a rotina não reemite.
- **Teste:** [`BoletoDaFaturaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/BoletoDaFaturaContratoTest.php) — `UC-RBFAT-28`.
- **Contrato:** US-RECURRINGBILLING-003.
- **Status: 🧪**

---

## UC-RBFAT-29 · Boleto cancelado não volta sozinho · `must` `[V0]`
- **Aceite:** Cancelado por gente aqui ou direto no banco, a rotina não emite outro. Segunda via é ato de gente.
- **Teste:** [`BoletoDaFaturaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/BoletoDaFaturaContratoTest.php) — `UC-RBFAT-29`.
- **Contrato:** US-RECURRINGBILLING-003.
- **Status: 🧪**

---

## UC-RBFAT-30 · A recusa e o boleto de uma empresa não valem para a outra · `must` `[T0]`
- **Aceite:** Recusas da empresa 99 não seguram a 98. Com as duas na mesma conta do banco, o boleto da 99 não é
  adotado pela 98.
- **Teste:** [`BoletoDaFaturaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/BoletoDaFaturaContratoTest.php) — `UC-RBFAT-30`.
- **Contrato:** US-RECURRINGBILLING-003 + ADR 0093.
- **Status: 🧪**

---

## UC-RBFAT-31 · O aviso e a conferência do Inter acham a cobrança certa · `must` `[V0]`
- **Aceite:** O aviso de pagamento do Inter traz uma lista e acha a cobrança pelo código da solicitação, que é o que a
  emissão grava. O nosso número só vale quando aponta para uma só, na mesma empresa e conta. A conferência de
  hora em hora segue só nas empresas da lista; com `PAYMENTGATEWAY_INTER_CONFERIR_TODAS` (desligada), entra toda
  empresa com boleto do Inter em aberto.
- **Teste:** [`InterBoletoAssincronoContratoTest`](../../../../../Modules/PaymentGateway/Tests/Feature/InterBoletoAssincronoContratoTest.php) — `UC-RBFAT-31`.
- **Contrato:** US-RECURRINGBILLING-003 + ADR 0093.
- **Status: 🧪**

---

## UC-RBFAT-32 · Uma dívida, uma cobrança viva · `must` `[V0]`
- **Aceite:** A mensalidade cobrada pelo título do Financeiro não ganha outro boleto pela fatura, e vice-versa. O mesmo entre a
  venda e o título dela. A tela devolve a cobrança que existe, sem falar com o banco. Parcelas da mesma venda não se
  impedem. Cancelada a primeira, a segunda pode sair.
- **Teste:** [`BoletoDaFaturaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/BoletoDaFaturaContratoTest.php) — `UC-RBFAT-32`.
- **Contrato:** US-RECURRINGBILLING-003.
- **Status: 🧪**

---

## UC-RBFAT-33 · O boleto automático não liga pela metade nem perde o dia · `must` `[V0]`
- **Aceite:** O boleto da fatura só funciona junto com a quitação da fatura pela cobrança: sem ela, quem pagou seguiria cobrado.
  Na empresa com boleto automático a fatura nasce 5 dias antes, mesmo com a régua desligada. A vencida há até 5 dias que
  nunca teve boleto sai com vencimento de hoje; mais velha, é decisão de gente.
- **Teste:** [`BoletoDaFaturaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/BoletoDaFaturaContratoTest.php) — `UC-RBFAT-33`.
- **Contrato:** US-RECURRINGBILLING-003 · muda em parte o UC-RBFAT-22, que deixava toda vencida de fora.
- **Status: 🧪**

---

## UC-RBFAT-34 · Pago a menos não some · `must` `[V0]`
- **Aceite:** O boleto pago por menos que a fatura não a quita e aparece uma vez em "Pagamentos sem destino" do Financeiro, com o
  valor que entrou, para uma pessoa resolver.
- **Teste:** [`FaturaPagaPorCobrancaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/FaturaPagaPorCobrancaContratoTest.php) — `UC-RBFAT-34`.
- **Contrato:** US-RB-057.
- **Status: 🧪**

---

## UC-RBFAT-24 · O boleto do Inter leva a linha digitável e o Pix · `must`
- **Aceite:** O Inter devolve só o código da solicitação ao emitir. A emissão espera alguns segundos e
  grava linha digitável, Pix e nosso número. Se o banco ainda não terminou, a emissão vale mesmo assim e
  `paymentgateway:inter-conferir-boletos` (de hora em hora, aos :40, antes da régua das 9h) completa depois.
- **Teste:** [`InterBoletoAssincronoContratoTest`](../../../../../Modules/PaymentGateway/Tests/Feature/InterBoletoAssincronoContratoTest.php) — `UC-RBFAT-24`.
- **Contrato:** US-RECURRINGBILLING-003.
- **Status: 🧪**

---

## UC-RBFAT-25 · Boleto pago no Inter dá baixa sozinho, e quem pagou não é cobrado · `must` `[V0]` `[T0]`
- **Aceite:** A mesma conferência pergunta ao banco por cada boleto em aberto. Pago vira pago uma vez, com
  o valor e a data do banco; cancelado ou expirado no banco sai da mensagem. Só roda nas empresas com
  boleto automático (lista vazia = não consulta). A fatura fecha com
  `recurringbilling.marcar_fatura_paga_por_cobranca` ligada (decisão [W]).
- **Teste:** [`InterBoletoAssincronoContratoTest`](../../../../../Modules/PaymentGateway/Tests/Feature/InterBoletoAssincronoContratoTest.php) — `UC-RBFAT-25`.
- **Contrato:** US-RECURRINGBILLING-003 + ADR 0093.
- **Status: 🧪**

---

## UC-RBFAT-26 · Duas empresas na mesma conta do Inter não repetem a receita · `must` `[V0]`
- **Aceite:** O boleto que o oimpresso emitiu por uma empresa não é importado como recebimento da outra
  pela rotina das 7h; o boleto emitido fora do oimpresso segue sendo importado.
- **Teste:** [`InterBoletoAssincronoContratoTest`](../../../../../Modules/PaymentGateway/Tests/Feature/InterBoletoAssincronoContratoTest.php) — `UC-RBFAT-26`.
- **Contrato:** US-PG-008.
- **Status: 🧪**

---

## UC-RBFAT-18 · Fatura paga da mensalidade emite UMA NFS-e e ela aparece na ficha do cliente · `must` `[T0]`
- **Aceite:** Dado a empresa na lista `fiscal.nfse_fatura_recorrente_business_ids` e a assinatura com
  nota `nfse`, serviço `1.05` e descrição `Licença de uso {mes}/{ano} — {cliente}` · Quando o boleto
  da fatura de 20/01/2027 é pago (`CobrancaPaga` → fatura `paid` → `InvoicePaid`) · Então sai **uma**
  NFS-e de 150,00 com o serviço da assinatura, descrição `Licença de uso janeiro/2027 — <cliente> —
  fatura <número>`, o CPF do contato como tomador e o ambiente da config da empresa; a nota
  autorizada aparece na fatura da ficha do cliente (`/cliente/{id}/mensalidades-json`) como
  `emitida`, com o número. A empresa 99 não acha a fatura da 98 pelo número.
- **Teste:** [`MensalidadeComNfsePontaAPontaTest`](../../../../../Modules/RecurringBilling/Tests/Feature/MensalidadeComNfsePontaAPontaTest.php) — `UC-RBFAT-18` (a história inteira, com o provedor falso de NFS-e).
- **Contrato:** US-RECURRINGBILLING-004 (PR #12788, listener `EmitirNfseDaFaturaRecorrente`) + ficha
  do cliente (PR #12797) + ADR 0093. A nota da fatura é achada pela `metadata.nfse_idempotency`,
  porque a emissão é assíncrona e não grava `recurring_invoice_id`.
- **Regressão que defende:** fatura paga sem nota, nota com o serviço do plano em vez do da
  assinatura, ou nota emitida que a ficha mostra como "pendente".
- **Status: 🧪**

---

## UC-RBFAT-19 · Pagamento repetido ou evento reemitido não emite a segunda NFS-e · `must` `[V0]` `[T0]`
- **Aceite:** Dado a fatura paga com a NFS-e já despachada · Quando a mesma cobrança chega paga de
  novo, o `InvoicePaid` é reemitido (inclusive com o número da fatura sob a empresa 99) e o job de
  emissão roda outra vez · Então o job sai **uma** vez, o provedor é chamado **uma** vez e há **uma**
  linha em `nfse_emissoes` com aquela chave; a 99 não ganha linha nenhuma.
- **Teste:** [`MensalidadeComNfsePontaAPontaTest`](../../../../../Modules/RecurringBilling/Tests/Feature/MensalidadeComNfsePontaAPontaTest.php) — `UC-RBFAT-19`.
- **Contrato:** US-RECURRINGBILLING-004 (marca `nfse_despachada_em` sob trava da fatura, PR #12788) +
  idempotência do `NfseEmissaoService`.
- **Regressão que defende:** duas notas para a mesma mensalidade (imposto em dobro, cliente cobrado
  duas vezes no fiscal).
- **Status: 🧪**

---

## UC-RBFAT-20 · Cancelar confirma num diálogo acessível e mostra a recusa do servidor · `must`
- **Persona:** Eliana [E] cancela a fatura duplicada pelo teclado e precisa saber quando o sistema recusa.
- **Aceite:** Dado uma fatura cancelável · Quando aciono "Cancelar fatura <número>" · Então abre um
  `alertdialog` com número, cliente e o que acontece no gateway; "Voltar" (ou Esc) não envia nada e o
  foco volta ao botão da linha. Ao confirmar, o pedido vai por `fetch` à rota de cancelar (o endpoint
  devolve JSON; por `router.post` o Inertia abria o JSON cru num modal), motivo em branco **não** vai
  no corpo (o servidor grava o padrão na auditoria) e o sucesso fecha e recarrega. Recusa (ex.: 422
  "use estorno") fica escrita no diálogo, que segue aberto.
- **Teste:** [`recurring-faturas-cancelar-e-vazio.test.tsx`](../../../../../tests/js/recurring-faturas-cancelar-e-vazio.test.tsx) — `UC-RBFAT-20`.
- **Contrato:** `CU-RB-06` + charter §UX Anti-patterns ("AlertDialog confirm minimal com motivo opcional").
- **Regressão que defende:** cancelar "dar certo" no servidor e a tela mostrar um modal de erro; a
  recusa da fatura paga sumir sem o operador ler.
- **Status: 🧪**

---

## UC-RBFAT-21 · Vazio de primeira vez ≠ vazio de filtro · `should`
- **Aceite:** Sem filtro e sem faturas · "Nenhuma fatura gerada ainda." Com filtro sem resultado ·
  "Nenhuma fatura encontrada." + "Ajuste os filtros ou a busca." Fatura paga, cancelada ou
  reembolsada não mostra "há Nd" no vencimento; a tabela tem legenda e cabeçalhos de coluna.
- **Teste:** [`recurring-faturas-cancelar-e-vazio.test.tsx`](../../../../../tests/js/recurring-faturas-cancelar-e-vazio.test.tsx) — `UC-RBFAT-21`.
- **Contrato:** `CU-RB-11` + protótipo `Faturas()` (os dois vazios e o prazo só em pendente/atrasada).
- **Status: 🧪**

## UC-RBFAT-35 · Mudar a data de uma fatura · `must` `[V0]` `[T0]`
- **Aceite:** Dado a função Adiar fatura ligada, Quando mudo a data pela tela, Então só aquela fatura muda e a conta a receber acompanha. Sem a função, o botão não aparece.
- **Teste:** [`ContratosTelaContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ContratosTelaContratoTest.php) — `UC-RBFAT-35`.
- **Regressão que defende:** data diferente na fatura e na conta a receber.
- **Status: 🧪**

## UC-RBFAT-36 · O filtro Atrasada acha a vencida · `must` `[V0]`
- **Aceite:** Então a fatura em aberto com vencimento passado sai em Atrasada, e não se repete em Pendente.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBFAT-36`.
- **Regressão que defende:** filtro vazio com cliente devendo.
- **Status: 🧪**

## UC-RBFAT-37 · Cada prazo sai na data certa · `must` `[V0]`
- **Aceite:** Então mensal, trimestral, semestral, anual e de tantos dias geram três ciclos seguidos nas datas certas.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBFAT-37`.
- **Regressão que defende:** plano semestral cobrado todo mês.
- **Status: 🧪**

## UC-RBFAT-38 · Fatura cancelada não trava o mês · `must` `[V0]`
- **Aceite:** Dado um contrato novo, Quando a fatura do ciclo foi cancelada e o contrato volta àquele vencimento, Então sai outra, com número próprio. O contrato de antes segue o UC-RBCTR-77.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBFAT-38`.
- **Regressão que defende:** mês sem cobrança depois de um cancelamento.
- **Status: 🧪**

## UC-RBFAT-39 · Muitos contratos, uma vez cada · `must` `[V0]`
- **Aceite:** Dado dois contratos do mesmo cliente e uma carteira de centenas, Quando a rotina para no meio e roda de novo, Então cada contrato tem uma fatura do mês, sem falta e sem repetição.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBFAT-39`.
- **Regressão que defende:** fatura em dobro depois de uma queda.
- **Status: 🧪**

---

## UC-RBFAT-40 · Dar a fatura como perda · `must` `[V0]`
- **Aceite:** Dado a função ligada e uma fatura vencida, Quando dou como perda com o motivo, Então a cobrança é cancelada no
  banco e a conta a receber fecha como perda, sem contar como recebida nem gerar comissão ou nota. Se o banco não cancelar,
  nada é gravado. Perda dada no financeiro vale igual, e estornar lá reabre a fatura.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) · `tests/js/recurring-faturas-cancelar-e-vazio.test.tsx` — `UC-RBFAT-40`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** fatura perdida somando no recebido do mês.
- **Status: 🧪**

## UC-RBFAT-41 · Devolver valor de fatura paga · `must` `[V0]`
- **Aceite:** Dado a função ligada, Quando devolvo parte ou tudo, Então vira crédito na próxima fatura ou conta a pagar ao
  cliente; a soma nunca passa do que foi pago, e o reenvio do mesmo pedido vale uma vez. Nenhum dinheiro sai sozinho.
- **Teste:** [`ConsertosDaMensalidadeContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/ConsertosDaMensalidadeContratoTest.php) · `tests/js/recurring-faturas-cancelar-e-vazio.test.tsx` — `UC-RBFAT-41`.
- **Contrato:** US-RB-079.
- **Regressão que defende:** devolver duas vezes o mesmo valor.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Sem a permissão `recurringbilling.invoices.cancel` → **403** antes de tocar o gateway
  (`CU-RB-06` item 1). O código existe (`InvoiceController@cancel`); **nenhum teste hoje o prova**.
- **[BACKLOG]** A auditoria (`activity('recurringbilling.invoice')`) grava **sucesso E falha**, com
  quem/quando/motivo/erro (`CU-RB-06` item 5) — exigência Procon/LGPD do charter.
- **[BACKLOG]** `C6Driver::cancelar()` deixa de lançar `BadMethodCallException` (CNAB ocorrência 02) —
  hoje é stub declarado na US-RB-042. Vira UC junto com a implementação.
- **[BACKLOG]** Fatura em atraso dispara a régua de dunning (3/7/15d) — hoje a régua é **texto
  hardcoded na tela de Configurações**, não motor. Sem código, não há UC.
- **[BACKLOG]** `POST /recurring-billing/invoices/{id}/charge` (US-RB-004) com `ChargeResult`
  distinguindo soft × hard decline — endpoint **não existe** (SDD D6).

---

## Refs

- Charter (lei): [`Index.charter.md`](Index.charter.md)
- SDD (âncora dos CU): [`SDD-cobranca-recorrente-v1.0.md`](../../../../../memory/requisitos/RecurringBilling/SDD-cobranca-recorrente-v1.0.md) §6.1 · §5.3 F2/F5/F7
- SPEC (US): US-RB-003 · US-RB-004 · US-RB-042
- Símbolos: `InvoiceController@cancel` · `AssinaturaCobrancaService::cancelInvoice` ·
  `InvoiceGeneratorService::processarSubscription` · `RefundCobrancaAsaasJob`
- Gate: `scripts/casos-coverage-guard.mjs` ([ADR 0264](../../../../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md))
