---
id: resources-js-pages-recurring-billing-index-casos
casos: Cobrança recorrente — carteira de assinaturas · /recurring-billing
irmaos: Index.charter.md (lei)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: o comportamento de cobrar é durável — a assinatura que fatura hoje tem que faturar depois do refactor.
owner: wagner
last_run: "2026-12-30"
last_run_ci: "2026-12-25 (PR #13440, contrato da mensalidade) — Pest EXECUTADO em MySQL 8 e vitest EXECUTADO, os dois fora da CI; o Status segue do manifesto G-7. ---- REGISTRO ANTERIOR: 2026-12-20 (PR histórico real + tela estreita + 5 testes HTTP) — Pest EXECUTADO no CT 100 (oimpresso-staging, MySQL): CarteiraIndexHttpContratoTest + RecurringBillingTenantIsolationTest + FiltroEmLinhaContratoTest + Wave4PresenterIndexTest = 24 passed (184 assertions); depois da correção de tipo, CarteiraIndexHttpContratoTest 8 passed (63 assertions). vitest recurring-billing-historico-e-tela-estreita 8 passed. ---- REGISTRO ANTERIOR: 2026-12-20 (PR lista acessível + Ctrl+K, screen-qa) — vitest EXECUTADO local: tests/js/recurring-billing-index-a11y.test.tsx 11 passed (UC-RBSUB-15), também depois do ajuste do cartão MRR no tema escuro; contra a Page anterior 10 de 11 falham. Pest da lane NÃO executado neste PR (só CT 100/CI); o Status segue do manifesto G-7. ---- REGISTRO ANTERIOR: last_run 2026-12-10. 2026-12-10 (PR filtro em linha) — os filtros sairam da coluna da esquerda e viraram duas linhas acima da lista; situacao multi-select e filtro por plano no servidor, cobertos pelos UC-RBSUB-10/11 novos (FiltroEmLinhaContratoTest na lane recurringbilling-pest MySQL). Status segue do manifesto G-7. ---- REGISTRO ANTERIOR: 2026-12-03 (PR #11880, seguimento U2) — a busca de cliente da nova assinatura passa por FiltroDePessoa + LimiteDeBusca: o nome pode vir null para quem acha por CPF/CNPJ/e-mail sem ver clientes (o drawer mostra Cliente encontrado) e o 429 do limite por minuto vira aviso em vez de nenhum cliente. Lane verticais-pest MySQL run 47133924769 no head dc2068f6d1: 2486 passed, 1 falha alheia (UC-ASSOC-05, falha também na main). Nenhum UC deste arquivo asserta o texto do dropdown; Status segue do manifesto G-7. ---- REGISTRO ANTERIOR: 2026-11-23 (PR forma do protótipo, auditoria RecurringBilling) — REVALIDACAO ANALITICA, suite NAO executada (Pest só no CT 100). O que a mudanca E: as abas com contador a direita do titulo sairam; a navegacao entre as 4 vistas vira a faixa RecurringBillingSubNav abaixo do titulo, derivada dos ghosts do sidebar (mesmos destinos /recurring-billing, /planos, /faturas, /configuracoes). Zero linha de controller, presenter ou query. Nenhum UC asserta as abas; os de status, tenant, drawer, cartao e Pix leem o mesmo payload. Status segue do manifesto G-7. ---- REGISTRO ANTERIOR: last_run 2026-11-23. 2026-10-26 (PR #9870, Pix Automatico BCB) — a tela ganhou o bloco Pix Automatico no drawer (PixAutomaticoBloco, so com o recurso ligado), coberto pelo UC-RBPA-14 deste arquivo; MandatoPixAutomaticoContratoTest rodou no CT 100 MySQL no head combinado da pilha (29 passed, 104 assertions, com os testes de webhook, cobranca e driver) e o vitest do bloco deu 6 passed. Os demais UCs nao tocam o drawer de mandato. ---- REGISTRO ANTERIOR: last_run 2026-10-13. 2026-10-13 (PR contratos de tela, recorrente thread 01) — REVALIDACAO ANALITICA, suite NAO executada. A mudanca na tela sao so atributos data-contract (ancoras do contrato de tela), sem dado, handler, copy nem classe; nenhum UC afirma ancora. ---- REGISTRO ANTERIOR: last_run 2026-09-11. 2026-09-08 (PR tokenizacao da superficie) — REVALIDACAO ANALITICA, suite NAO executada. Por que: Pest so roda no CT 100 (proibicao Tier 0) e o checkout de la nao contem esta mudanca, entao rodar ali produziria recibo de OUTRO codigo. O que a mudanca E: 518 trocas de `className` (cor crua -> token do DS: bg-white->bg-card, text-stone-*->text-foreground/muted-foreground, ring/border-stone-*->ring/border-border). Zero linha de logica, controller, service ou query. MEDIDO, nao lido: (a) grep por `className|bg-white|text-stone|oklch|css|tailwind|style=` nos 14 arquivos de teste citados por estes casos.md devolveu 0 hits em TODOS, com controle positivo (8 a 33 asserts casam por arquivo, logo o grep funciona); (b) as cores de STATUS ficaram INTACTAS — o diff toca emerald/amber/rose em 2 pontos e ambos sao vizinhanca neutra (`border-stone-300`->`border-border` ao lado de um `focus:ring-rose-100` preservado, e o cinza do icone NAO-pinado ao lado de um `fill-amber-500` preservado), o que mantem o UC-RBSUB-07 ("Larissa/Wagner leem a lista por cor") valido; (c) contraste medido no runtime antes/depois: identico (425 passam AA / 27 reprovam / pior 1.00 nos dois estados). Isto NAO substitui execucao: o Status continua vindo do manifesto G-7, que a lane do PR alimenta. ---- REGISTRO ANTERIOR: 2026-08-28 (PR desta sessão) — REVALIDAÇÃO ANALÍTICA, suíte NÃO executada. Por quê: Pest só roda no CT 100 (proibição Ti..."
---

<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-RBSUB-20; os demais UCs não mudam. -->

> ℹ️ **`last_run` 2026-09-08 → 2026-09-11 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.tsx` no [#7224](https://github.com/wagnerra23/oimpresso.com/pull/7224) foi **1 linha(s) de COMENTÁRIO** —
> o path do protótipo (`prototipo-ui/cowork/…` → `prototipo-ui/cowork/Wagner/…`, topologia por dono da ADR 0397).
> Zero JSX estrutural, zero handler, zero prop, zero copy alterada (verificado: `git diff origin/main...HEAD -- resources/js/Pages/RecurringBilling/Index.tsx`
> só tem linhas iniciadas por `//`, `*` ou `{/*`). **Nenhum UC desta tela foi reexecutado nem revalidado**; o bump é o que o campo
> significa na prática (*trio reconciliado com a tela nesta data*), não afirmação de re-run — mesmo tratamento do #6913.

# Casos de Uso & Aceite — Carteira de assinaturas (`/recurring-billing`)

> **Âncora:** `CU-RB-02` (criar assinatura), `CU-RB-04` (editar cobrança) e `CU-RB-14` (consultar a
> carteira) do [SDD §6.1](../../../../memory/requisitos/RecurringBilling/SDD-cobranca-recorrente-v1.0.md).
> Os UC derivam do **contrato**, nunca do `.tsx` — teste derivado do código é tautológico e trava o
> desvio em vez de pegá-lo ([proibicoes §5](../../../../memory/proibicoes.md) 2026-06-05).
>
> **Por que nasce agora:** o módulo tinha 6 telas, 39 testes e **zero `casos.md`** — a cadeia
> `US → CU → UC → teste` quebrava no elo do meio. O SDD nasceu no mesmo PR; estes UC o citam.
>
> ⚠️ **Força do veredito — leia antes de confiar no status.** _(atualizado 2026-08-02; a redação
> anterior dizia "nenhuma linha de `RecurringBilling` em `.github/ci-sqlite-pest.list`" — era
> verdade até [PR #5194](https://github.com/wagnerra23/oimpresso.com/pull/5194) e deixou de ser.)_
>
> Duas coisas mudaram: os `it()` passaram a carregar o **UC-id no título** (antes só no docblock, o
> que os deixava fora do manifesto G-7 por construção) e os arquivos entraram na **lane sqlite** do
> `ci.yml`, que o `casos-results-publish` colhe — **9 de 13** em 02/08, **12 de 13** desde 03/08.
>
> **`UC-RBSUB-01..04` — destravados em 2026-08-03.** _(A redação de 02/08 dizia que seguiam "SEM
> lane de PR" e atribuía a falha a "a lane sqlite não semeia as permissions Spatie". A primeira
> metade deixou de ser verdade; a segunda estava **errada** — o diagnóstico é outro, abaixo.)_
>
> `Wave21NewSubscriptionTest` (4 errors) e `Wave23EditarAssinaturaTest` (1 failure + 2 errors)
> reprovaram na primeira vez que a lane os rodou. **Não era permission Spatie faltando** — era o
> teste nunca autenticar, por duas causas somadas: (a) `authorize()` devolve `$this->user() !== null`,
> logo exige **usuário**, não permissão; (b) `Gate::before(fn () => true)` tem **zero parâmetros**, e
> o Laravel só invoca before-callback para visitante anônimo quando o callback aceita `null` no 1º
> parâmetro (`Gate::callbackAllowsGuests`) — sem usuário logado o callback **nem dispara**. Os dois
> arquivos declaravam no docblock "auth bypassado via `Gate::before`", o que era falso.
>
> Fix: `actingAs(user biz=1)` no `beforeEach`, padrão vivo do `RefundCobrancaAsaasJobTest`.
> **Zero mudança em código de produto.** `UC-RBSUB-05` continua fora de propósito (🔴 failing-first).
> _(Superado em 2026-10-19: [W] escolheu o remédio "a" e o #9606 corrigiu o gerador; o UC-RBSUB-05 está 🧪 — ver o **Desfecho** dele.)_
>
> Status segue **🧪** em tudo: quem carimba ✅ é o cron `casos-results-publish` (07:30 BRT), e eu
> não rodei nada localmente (CT 100, [ADR 0062](../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md)).
>
> **Legenda:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC, veredito pendente da lane ·
> ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | Caso de uso | Prio | CU | Teste | Status |
|----|-------------|------|----|-------|--------|
| UC-RBSUB-01 | Criar assinatura mapeando forma de pagamento PT → `payment_method` | must | `CU-RB-02` 1/4 | `Wave21NewSubscriptionTest` | 🧪 |
| UC-RBSUB-02 | Validação recusa contato ausente, enum inválido e data no passado | must | `CU-RB-02` 2 | `Wave21NewSubscriptionTest` | 🧪 |
| UC-RBSUB-03 | Busca de cliente não vaza outro business nem tipo errado | must `[T0]` | `CU-RB-02` 3 | `Wave21NewSubscriptionTest` | 🧪 |
| UC-RBSUB-04 | Editar cobrança: 404 cross-tenant · 422 se cancelada | must `[T0]` `[V0]` | `CU-RB-04` | `Wave23EditarAssinaturaTest` | 🧪 |
| UC-RBSUB-05 | **Assinatura criada tem que ser faturável** | must `[V0]` | `CU-RB-02` 5 | `PlanoSemFaturaContratoTest` · `AssinaturaNegociadaSchemaRealContratoTest` | 🧪 |
| UC-RBSUB-06 | MRR normaliza o ciclo e churn ignora trial | must `[V0]` | `CU-RB-14` 2/3 | `Wave4PresenterIndexTest` | 🧪 |
| UC-RBSUB-07 | Status visual deriva do estado do banco (5 estados) | must | `CU-RB-14` 1 | `Wave4PresenterIndexTest` | 🧪 |
| UC-RBSUB-08 | Ciclo de vida completo (criar → pausar → retomar → cancelar) sem vazar tenant | must `[T0]` | `CU-RB-05` · `CU-RB-10` | `CustomerJourneyTest` | 🧪 |
| UC-RBSUB-09 | Criar assinatura recusa contato de outra empresa ou excluído | must `[T0]` | `CU-RB-02` 1/2 | `Wave21NewSubscriptionTest` | 🧪 |
| UC-RBSUB-10 | Filtro em linha: situação multi-select, Retentando × Falharam pela regra do rótulo | must | `CU-RB-14` | `FiltroEmLinhaContratoTest` | 🧪 |
| UC-RBSUB-11 | Filtro por plano não enxerga plano de outra empresa | must `[T0]` | `CU-RB-14` | `FiltroEmLinhaContratoTest` | 🧪 |
| UC-RBSUB-13 | Nota fiscal na própria assinatura (herdar / NFS-e / NF-e / sem nota) grava `metadata.nota` | must `[T0]` | `CU-RB-02` · `CU-RB-04` | `NotaDaAssinaturaContratoTest` · `nota-fiscal-bloco.test.tsx` | 🧪 |
| UC-RBSUB-14 | Mensalidade que a Jana preencheu abre o drawer Nova assinatura preenchido e o Salvar fecha o rascunho | must | `CU-RB-02` | `rascunho-assinatura.test.ts` · `AssinaturaNovaDaJanaTest` (UC-JUNICA-83) | 🧪 |
| UC-RBSUB-15 | A carteira é operável só pelo teclado e os cartões dizem o que somam | must | `CU-RB-14` | `recurring-billing-index-a11y.test.tsx` | 🧪 |
| UC-RBSUB-16 | A rota entrega a carteira da empresa da sessão (os 5 cenários HTTP do charter) | must `[T0]` | `CU-RB-14` | `CarteiraIndexHttpContratoTest` | 🧪 |
| UC-RBSUB-17 | O histórico de faturas dos últimos 12 meses é o real e não vaza empresa | must `[T0]` | `CU-RB-14` | `CarteiraIndexHttpContratoTest` · `recurring-billing-historico-e-tela-estreita.test.tsx` | 🧪 |
| UC-RBSUB-18 | Abaixo de 1100px o detalhe abre por cima da lista | must | `CU-RB-14` | `recurring-billing-historico-e-tela-estreita.test.tsx` | 🧪 |

> ℹ️ **`last_run` 2026-07-28 → 2026-08-25 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.tsx` foi **comentário de ponteiro de design**: a linha citava um
> caminho de protótipo que não existe mais no repo, e passou a citar o vivo (ou a declarar a
> ausência com data). Zero JSX, zero handler, zero prop, zero copy alterada — `git diff --numstat`
> do PR não tem uma linha sequer fora de comentário. **Nenhum UC desta tela foi reexecutado nem
> revalidado**; o bump é o que o campo significa na prática (*trio reconciliado com a tela nesta
> data*), não afirmação de re-run.
---

## UC-RBSUB-01 · Criar assinatura mapeando a forma de pagamento · `must`
- **Persona:** Wagner (biz=1) fecha um contrato mensal e cadastra pelo drawer (`?new=1` / atalho `N`).
- **Aceite:** Dado um contato do business e um plano · Quando submeto o drawer com
  `forma_pagamento='boleto'` · Então nasce uma `Subscription` **do business da sessão** com
  `payment_method` mapeado (PT da UI → enum do modelo) e o valor/ciclo/gateway registrados em
  `metadata`.
- **Teste:** [`Wave21NewSubscriptionTest`](../../../../Modules/RecurringBilling/Tests/Feature/Wave21NewSubscriptionTest.php)
  — `R-RB-WAVE21-5`.
- **Contrato:** `CU-RB-02` itens 1 e 4 — *"`business_id` vem da sessão, nunca do request"*.
- **Regressão que defende:** o `business_id` migrar pro request (é o vetor Tier 0 #1) ou o mapa
  PT→enum sumir num refactor, gravando `payment_method` nulo.
- **Status: 🧪** — o teste cita o UC; veredito pendente da lane (hoje só nightly).

---

## UC-RBSUB-02 · A validação recusa o pedido malformado · `must`
- **Persona:** qualquer operador — errar aqui cria assinatura que cobra data errada ou gateway que
  não existe.
- **Aceite:** Dado o `StoreAssinaturaRequest` · Quando falta `contact_id`, ou `ciclo`/`gateway`/
  `forma_pagamento` estão fora do enum, ou `data_proxima_cobranca` é no **passado** · Então o pedido
  é recusado com a mensagem PT-BR correspondente.
- **Teste:** [`Wave21NewSubscriptionTest`](../../../../Modules/RecurringBilling/Tests/Feature/Wave21NewSubscriptionTest.php)
  — `R-RB-WAVE21-3` e `R-RB-WAVE21-4`.
- **Contrato:** `CU-RB-02` item 2.
- **Regressão que defende:** afrouxar o `after_or_equal:today` faz o gerador emitir fatura retroativa
  no primeiro ciclo.
- **Status: 🧪**

---

## UC-RBSUB-03 · A busca de cliente não vaza outro business · `must` `[T0]`
- **Persona:** qualquer tenant. Autocomplete é o lugar clássico onde dado alheio escapa.
- **Aceite:** Dado `GET /recurring-billing/contacts/search?q=` · Quando busco · Então só voltam
  contatos **do business da sessão**, do tipo `customer`/`both` (nunca `lead`/`supplier`), e query
  com menos de 2 caracteres não consulta nada.
- **Teste:** [`Wave21NewSubscriptionTest`](../../../../Modules/RecurringBilling/Tests/Feature/Wave21NewSubscriptionTest.php)
  — `R-RB-WAVE21-6`, `-7`, `-8`.
- **Contrato:** `CU-RB-02` item 3 + [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Regressão que defende:** o `where('business_id', …)` cair do query builder do autocomplete.
- **Status: 🧪**

---

## UC-RBSUB-04 · Editar a cobrança respeita tenant e estado · `must` `[T0]` `[V0]`
- **Persona:** Wagner renegocia o valor com um cliente e ajusta pelo drawer.
- **Aceite:** Dado `PUT /recurring-billing/{id}` · Quando a assinatura é de **outro** business →
  **404**; quando está **cancelada** → **422** com a mensagem do serviço; quando é minha e está ativa
  → o novo `valor`/`ciclo`/`forma` fica gravado **sem re-emitir** título já gerado.
- **Teste:** [`Wave23EditarAssinaturaTest`](../../../../Modules/RecurringBilling/Tests/Feature/Wave23EditarAssinaturaTest.php)
  — `R-RB-WAVE23-1`, `-2`, `-3`.
- **Contrato:** `CU-RB-04` (os 3 itens).
- **Regressão que defende:** a edição virar "local-only" **e** disparar re-emissão — o cliente
  receberia dois títulos do mesmo mês. O `[V0]` está aqui: mexe em valor.
- **Status: 🧪**

---

## UC-RBSUB-05 · A assinatura criada tem que ser faturável · `must` `[V0]`
- **Persona:** Wagner cadastra uma assinatura com valor negociado (ex.: R$ 187,00, que não é o valor
  cheio de nenhum plano). Espera que ela cobre.
- **Aceite:** Dado uma assinatura ativa criada pelo fluxo real (`POST /recurring-billing`) com
  `next_due_date` vencido · Quando `InvoiceGeneratorService::run()` roda pro business dela · Então
  **existe exatamente uma fatura** pra ela naquela competência e ela **não** entra em `errors`.
- **Teste:** [`PlanoSemFaturaContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/PlanoSemFaturaContratoTest.php)
  — `UC-RBSUB-05`.
- **Contrato:** `CU-RB-02` item 5 + a DoD da **US-RB-002**, que exige literalmente *"criar … **com
  customizações de valor (override do plano)**"* — override de valor é contrato declarado.
- **Regressão que defende:** nada. **Ele não defende, ele denuncia** — hoje o
  `resolvePlanIdFromCiclo()` só casa plano por `ciclo` **E** `valor` exatos; sem match, `plan_id` fica
  `null` e o gerador descarta a assinatura com uma linha de log e **zero alarme**
  ([SDD §9.1](../../../../memory/requisitos/RecurringBilling/SDD-cobranca-recorrente-v1.0.md)).
- **Status em 2026-08 (superado pelo Desfecho abaixo) ❌ vermelho esperado** — **predição, não veredito**: eu não rodei (CT 100). O teste nasce
  failing-first de propósito. **A correção é decisão `[V0]` de [W]** — há ≥2 remédios válidos que se
  anulam (o gerador cair pra `metadata.valor` × o `store()` recusar valor sem plano × criar plano
  implícito), e escolher remédio antes do diagnóstico é o erro catalogado em
  [proibicoes §5](../../../../memory/proibicoes.md) 2026-07-15.
- **Desfecho (fato datado, o texto acima fica):** [W] escolheu o remédio "a" em 2026-10-19 e o #9606 ensinou o
  gerador a faturar por `metadata.valor`/`metadata.ciclo`. **Medido em 2026-10-26:** os dois testes desta linha
  (`PlanoSemFaturaContratoTest` e `Wave21NewSubscriptionTest`) usam schema sintético com `plan_id` **nulável**,
  mas a migration e a produção têm `NOT NULL` — no MySQL real o `store()` estourava `1048 Column 'plan_id'
  cannot be null` e a assinatura negociada nunca existia. A migration `make_plan_id_nullable_on_rb_subscriptions`
  fecha isso, e [`AssinaturaNegociadaSchemaRealContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/AssinaturaNegociadaSchemaRealContratoTest.php)
  prova no schema real: criada sem plano pelo `store()` e faturada pelo gerador com o valor negociado.
- **Status: 🧪** — verde no CT 100 (MySQL real); a lane `modules-pest` dá o veredito.

---

## UC-RBSUB-06 · O MRR normaliza o ciclo e o churn ignora o trial · `must` `[V0]`
- **Persona:** Wagner olha o header (`N ATIVAS · MRR R$ X · CHURN Y%`) pra decidir. Número inflado =
  decisão errada.
- **Aceite:** Dado uma assinatura **trimestral** · Quando o MRR é computado · Então ela entra pelo
  **equivalente mensal**, não pelo valor cheio. E dado assinaturas em `trialing` · Quando o churn é
  computado · Então o denominador é quem já era cliente no **começo do mês**, sem quem está em teste nem quem
  entrou no mês (a conta está em UC-RBSUB-30 e UC-RBSUB-33).
- **Teste:** [`Wave4PresenterIndexTest`](../../../../Modules/RecurringBilling/Tests/Feature/Wave4PresenterIndexTest.php)
  — `R-RB-WAVE4-3` e `R-RB-WAVE4-4`.
- **Contrato:** `CU-RB-14` itens 2 e 3.
- **Regressão que defende:** somar valor cheio de trimestral/anual no MRR — infla o número ~3× e ~12×.
  É `[V0]` porque é agregação de valor, mesmo sem escrever no banco.
- **Status: 🧪**

---

## UC-RBSUB-07 · O status visual deriva do estado do banco · `must`
- **Persona:** Larissa/Wagner leem a lista por cor. "Falhou" tem que significar falhou.
- **Aceite:** Dado os 5 estados do banco · Quando a lista é montada · Então o status Cowork sai do
  mapa declarado: `em_dia` ← `active|trialing` sem vencida · `retentando` ← `past_due` < 3 tentativas ·
  `falhou` ← `past_due` ≥ 3 · `pausada` ← `paused` · `cancelada` ← `canceled`. E a linha da lista +
  o payload do drawer trazem os campos canônicos (contato, nota, blocos fiscais).
- **Teste:** [`Wave4PresenterIndexTest`](../../../../Modules/RecurringBilling/Tests/Feature/Wave4PresenterIndexTest.php)
  — `R-RB-WAVE4-1`, `-2`, `-5`.
- **Contrato:** `CU-RB-14` itens 1 e 4 + o mapa literal do `Index.charter.md` §Goals.
- **Regressão que defende:** o mapa virar coluna no banco (denormalizar o derivado) ou o limiar de 3
  tentativas mudar sem ninguém perceber — "retentando" viraria "falhou" na cara do operador.
- **Status: 🧪**

---

## UC-RBSUB-08 · O ciclo de vida completo não vaza tenant · `must` `[T0]`
- **Persona:** Wagner cria, pausa nas férias do cliente, retoma e um dia cancela. Cada transição tem
  que valer e deixar rastro.
- **Aceite:** Dado a jornada completa (criar → gerar fatura → pausar → retomar → cancelar) · Quando
  ela é percorrida · Então cada passo produz o efeito esperado, um business vizinho (biz=99)
  **não interfere** em nada, e as transições emitem span de observabilidade
  (criar/pausar/retomar/cancelar/update).
- **Teste:** [`CustomerJourneyTest`](../../../../Modules/RecurringBilling/Tests/Feature/CustomerJourneyTest.php)
  — `D5 — Customer Journey completo (9 passos)`, `D5 — Multi-tenant journey: biz=99 não interfere com
  biz=1`, `D9.a — Journey valida 5+ spans OTel emitidos`.
- **Contrato:** `CU-RB-05` itens 1-3 + `CU-RB-10` +
  [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Regressão que defende:** transições isoladas passam nos testes unitários e quebram **em
  sequência** (pausar depois de cancelar, retomar assinatura de outro tenant). É o único teste do
  módulo que exercita a máquina de estados inteira de ponta a ponta.
- **Status: 🧪**

---

## UC-RBSUB-09 · Criar assinatura recusa contato de outra empresa · `must` `[T0]`
- **Persona:** qualquer tenant. O drawer só oferece clientes da empresa (UC-RBSUB-03), mas o
  `POST /recurring-billing` aceitava qualquer `contact_id` que chegasse no corpo.
- **Aceite:** Dado a sessão da empresa 98 · Quando envio `contact_id` de um contato da 99, ou de um
  contato excluído da própria 98 · Então o pedido volta 422 no `contact_id` e nenhuma assinatura é
  gravada. Com contato da própria 98 a assinatura nasce normalmente (controle positivo).
- **Teste:** [`Wave21NewSubscriptionTest`](../../../../Modules/RecurringBilling/Tests/Feature/Wave21NewSubscriptionTest.php)
  — os três casos `UC-RBSUB-09`.
- **Contrato:** `CU-RB-02` itens 1 e 2 +
  [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Regressão que defende:** `App\Contact` não tem escopo global. Sem o `Rule::exists` filtrado por
  empresa no `StoreAssinaturaRequest`, a assinatura da 98 apontava para o cliente da 99 e a lista da
  98 mostrava nome, documento e telefone dele (auditoria 2026-11-19, achado a1).
- **Status: 🧪**

---

## UC-RBSUB-10 · O filtro de situação marca várias e respeita o rótulo · `must`
- **Persona:** Wagner quer ver de uma vez tudo que precisa de ação: marca "Retentando" e "Falharam".
  Pedido [W] 2026-12-10: *"refazer o filtro da cobrança recorrente para ficar em linha, igual ao
  financeiro"*. Os filtros saíram da coluna da esquerda e viraram duas linhas acima da lista.
- **Aceite:** Dado assinaturas em dia, retentando (2 tentativas), falhou (3) e pausada · Quando marco
  um ou mais chips de situação · Então a lista traz a união dos marcados, e "Falharam" traz só quem a
  linha rotula "Falhou" (última fatura com tentativa ≥ 3, a mesma regra do UC-RBSUB-07). Nenhum chip
  marcado, ou valor fora do vocabulário na URL, traz todas. A contagem de cada chip sai do mesmo mapa.
- **Teste:** [`FiltroEmLinhaContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/FiltroEmLinhaContratoTest.php)
  — os dois casos `UC-RBSUB-10`.
- **Contrato:** `CU-RB-14` + o mapa de status do `Index.charter.md` §Goals.
- **Regressão que defende:** antes a consulta mandava "Retentando" e "Falharam" para o mesmo
  `past_due`, e o chip "Falharam 1" trazia linhas que diziam "Retentando".
- **Status: 🧪**

---

## UC-RBSUB-11 · O filtro por plano não enxerga outra empresa · `must` `[T0]`
- **Persona:** Wagner filtra a carteira de um plano (ex.: "Sinalização Mensal"). Antes a coluna
  "Plano" só listava os planos, sem filtrar.
- **Aceite:** Dado dois planos na empresa 98 e um na 99 · Quando filtro pelo plano A · Então vêm só as
  assinaturas do plano A, e o filtro combina com a situação. Com o id de um plano da 99 na URL, a lista
  da 98 vem vazia.
- **Teste:** [`FiltroEmLinhaContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/FiltroEmLinhaContratoTest.php)
  — `UC-RBSUB-11`.
- **Contrato:** `CU-RB-14` + [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Regressão que defende:** filtro por `plan_id` sem o escopo da empresa mostraria assinaturas de
  outro tenant a quem soubesse o id.
- **Status: 🧪**

## UC-RBSUB-12 · Trocar a forma de pagamento vale para a lista e fica na trilha · `must` `[T0]`
- **Persona:** atendente troca a forma da assinatura quando o cliente pede (prefere Pix, voltou ao
  boleto). US-RB-064.
- **Aceite:** Dado uma assinatura criada em cartão · Quando edito a forma para boleto · Então a troca
  acontece (antes respondia "nada mudou") e a lista mostra boleto · E de boleto para Pix grava a coluna
  `payment_method` e o `metadata.forma_pagamento`, sem mexer no valor · E o activitylog guarda de → para ·
  E a empresa vizinha recebe 404 e nada muda.
- **Teste:** [`TrocaFormaPagamentoContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/TrocaFormaPagamentoContratoTest.php)
  — `UC-RBSUB-12`.
- **Contrato:** US-RB-064 + [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Regressão que defende:** a criação grava a forma só na coluna e a edição só no `metadata`; a lista
  e a edição liam lugares diferentes.
- **Status: 🧪**

---

## UC-RBSUB-13 · A assinatura escolhe a própria nota fiscal · `must` `[T0]`
- **Persona:** Eliana [E] cobra a mensalidade de cada cliente pela Recorrência com NFS-e, assinatura
  por assinatura, como no Asaas. A assinatura sem plano (valor negociado, UC-RBSUB-05) não tinha
  onde dizer que nota sai. Pedido [E] 2026-12-18.
- **Aceite:** Dado o drawer Nova assinatura ou Editar cobrança · Quando escolho NFS-e, informo o
  código do serviço (LC 116, ex.: 17.14) e a descrição com `{mes}` `{ano}` `{cliente}` · Então
  `rb_subscriptions.metadata.nota` grava `{tipo, servico, descricao}` sem mexer em `metadata.valor`
  · E a prévia mostra a descrição com os marcadores trocados · E NFS-e sem código é recusada (422) ·
  E "Herdar do plano" remove a chave (o tipo volta a ser o do plano; sem plano, sem nota) · E NF-e
  e "sem nota" não gravam código do serviço · E o drawer mostra o tipo efetivo e de onde veio
  (assinatura ou plano) · E a empresa 99 recebe 404 e a nota da 98 não muda.
- **Teste:** [`NotaDaAssinaturaContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/NotaDaAssinaturaContratoTest.php)
  (servidor) · [`nota-fiscal-bloco.test.tsx`](../../../../tests/nota-fiscal-bloco.test.tsx) (tela) —
  `UC-RBSUB-13`.
- **Contrato:** `CU-RB-02` · `CU-RB-04` + contrato `metadata.nota` do lote NFS-e por assinatura
  ([`NotaDaAssinatura`](../../../../Modules/RecurringBilling/Services/NotaDaAssinatura.php)) +
  [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md). Este UC só grava e
  mostra; quem emite a nota lê a chave em outro lugar.
- **Regressão que defende:** nota configurável só no plano; a assinatura negociada sairia sem nota
  ou com a do plano errado.
- **Status: 🧪**

## UC-RBSUB-14 · O rascunho da Jana abre a Nova assinatura preenchida · `must`
- **Persona:** quem pede à Jana "cria a mensalidade do cliente X de R$ Y todo dia 10 com nota de serviço
  17.14". A Jana monta o rascunho e abre `/recurring-billing?rascunho={id}` ao lado da conversa; ela
  nunca grava a assinatura.
- **Aceite:** Dado a prop `rascunhoAssinatura` (UC-JUNICA-83, só o rascunho aberto desta pessoa nesta
  empresa) · Quando a tela abre · Então o drawer Nova assinatura já vem aberto com cliente, plano, valor
  (ponto e 2 casas), ciclo, próxima cobrança, gateway, forma, descrição e o bloco Nota fiscal
  (UC-RBSUB-13) preenchidos · E o que não serve no formulário cai no padrão (data no passado, ciclo,
  gateway ou forma desconhecidos) · E o cliente que saiu do cadastro abre vazio para a pessoa escolher ·
  E o Salvar manda `rascunho_id`, e o store fecha o rascunho.
- **Teste:** [`rascunho-assinatura.test.ts`](../../../../tests/rascunho-assinatura.test.ts) (estado
  inicial do drawer) — `UC-RBSUB-14`; o lado do servidor (prop e fechar no store) é do
  [`AssinaturaNovaDaJanaTest`](../../../../Modules/RecurringBilling/Tests/Feature/AssinaturaNovaDaJanaTest.php)
  — `UC-JUNICA-83`.
- **Contrato:** `CU-RB-02` + UC-JUNICA-83 (`resources/js/Pages/Jana/TelaUnica.casos.md`).
- **Regressão que defende:** a Jana preenche e a tela abre vazia (a pessoa redigita tudo), ou o
  rascunho fica aberto depois de salvo.
- **Status: 🧪**

---

## UC-RBSUB-15 · A carteira é operável só pelo teclado e os cartões dizem o que somam · `must`
- **Persona:** quem cuida da cobrança e passa a manhã na carteira, de teclado (Tab, j/k, Ctrl+K), e
  quem usa leitor de tela.
- **Aceite:** Dado a carteira com assinaturas · Quando a pessoa navega por Tab · Então cada linha é um
  botão "Abrir assinatura de <cliente>" com `aria-expanded` e a estrela é outro botão "Favoritar
  <cliente>" com `aria-pressed` (forma do `SubRow` do protótipo) · E j/k andam a seleção, e Ctrl/⌘+K
  abre a paleta sem mexer na seleção · E o resumo "N de T" é anunciado (`role=status`) ao mudar o
  recorte · E o 4º cartão é "Retentando ou falhou" e soma as duas situações · E o cartão MRR mostra
  ativas e ticket médio (MRR ÷ ativas), sem gráfico que não vem de histórico · E a carteira vazia
  oferece "Nova assinatura", e o recorte vazio oferece "Limpar filtros" · E com Pix Automático e
  cartão recorrente desligados (props `null`, o padrão de produção) os dois blocos não aparecem.
- **Teste:** [`recurring-billing-index-a11y.test.tsx`](../../../../tests/js/recurring-billing-index-a11y.test.tsx)
  — `UC-RBSUB-15` (11 casos; 10 deles reprovam contra a Page de antes de 2026-12-19, medido).
- **Contrato:** `CU-RB-14` + protótipo `prototipo-ui/cowork/Wagner/cobranca-recorrente-page.jsx`
  (`SubRow`, `KpiStrip`, vazio da lista).
- **Regressão que defende:** a linha volta a ser `<div onClick>` fora do Tab; o Ctrl+K volta a cair no
  atalho "k"; o cartão volta a dizer "Retentado falhos" contando só as que falharam.
- **Status: 🧪**

---

## UC-RBSUB-16 · A rota entrega a carteira da empresa da sessão · `must` `[T0]`
- **Persona:** quem abre `/recurring-billing`; e o auditor que precisa saber que a 99 não vê a 98.
- **Aceite (os 5 cenários que o charter prometia desde a v1):** Dado um usuário com
  `recurringbilling.access` · Quando abre a rota · Então ela renderiza `RecurringBilling/Index` com
  `subscriptions`, `kpis` e `plans` deferidas (não vêm na primeira visita), e o mesmo usuário sem a
  permissão leva 403 · E a assinatura da 98 não aparece na lista da 99, e aparece na da 98 · E o reload
  parcial `only: subscriptions` devolve só essa prop · E `status=retentando,falhou` traz só os
  `past_due` da empresa da sessão, separados pela regra do rótulo · E a soma das situações dos KPIs é o
  total da lista, e a assinatura nova mexe os dois juntos (a da vizinha não mexe em nada).
- **Teste:** [`CarteiraIndexHttpContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CarteiraIndexHttpContratoTest.php)
  — `UC-RBSUB-16 · 1..5`, pela rota com a pilha inteira de middleware, tenants 98 × 99.
- **Contrato:** `CU-RB-14` + charter §Tests anti-regressão (a promessa "Prometido e ausente" de 07-28).
- **Nota:** o charter escrevia o cenário 4 como `status=past_due`; a consulta da tela recebe a situação
  visual desde o filtro em linha (UC-RBSUB-10), então o teste usa `retentando,falhou`, os dois `past_due`.
- **Status: 🧪**

---

## UC-RBSUB-17 · O histórico de faturas dos últimos 12 meses é o real · `must` `[T0]`
- **Persona:** quem cuida da cobrança e abre o detalhe para ver se o cliente costuma pagar.
- **Aceite:** Dado as faturas da assinatura em `rb_invoices` · Quando a lista carrega · Então cada
  assinatura traz `historico` com 12 meses pelo vencimento (o mês corrente e os 11 anteriores), e cada
  mês conta pagas, vencidas (overdue, ou em aberto com vencimento antes de hoje), em aberto e canceladas
  (canceled/refunded) · E a célula mostra a pior situação, e o título diz só o que foi contado
  ("2 faturas: 1 paga, 1 vencida sem pagamento"; mês vazio = "sem fatura") · E o histórico sai de uma
  consulta para a página inteira, sem valor · E a fatura da 99 nunca entra no histórico da 98, nem
  apontando para a assinatura da 98.
- **Teste:** [`CarteiraIndexHttpContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CarteiraIndexHttpContratoTest.php)
  (conta à mão, 98 × 99, sem N+1) e [`recurring-billing-historico-e-tela-estreita.test.tsx`](../../../../tests/js/recurring-billing-historico-e-tela-estreita.test.tsx)
  (o detalhe pinta o que veio do servidor) — `UC-RBSUB-17`.
- **Contrato:** `CU-RB-14`; antes de 2026-12-19 as 12 células eram estimadas no front a partir de
  pagas/falhas da vida toda.
- **Regressão que defende:** o histórico voltar a ser desenhado a partir de contador; fatura de outra
  empresa colorir o mês de um cliente.
- **Status: 🧪**

---

## UC-RBSUB-18 · Abaixo de 1100px o detalhe abre por cima da lista · `must`
- **Persona:** quem usa a carteira em notebook pequeno ou janela dividida.
- **Aceite:** Dado a tela com menos de 1100px · Quando a pessoa abre uma linha · Então o detalhe abre
  numa folha por cima da lista (`role=dialog`, como o `Drawer` do protótipo), com "Voltar para a lista",
  e Esc fecha · E a linha diz `aria-haspopup=dialog` e `aria-expanded` só com a folha aberta · E j/k não
  andam a lista por trás da folha · E com 1100px ou mais o detalhe segue na 3ª coluna, sem dialog.
- **Teste:** [`recurring-billing-historico-e-tela-estreita.test.tsx`](../../../../tests/js/recurring-billing-historico-e-tela-estreita.test.tsx)
  — `UC-RBSUB-18`.
- **Contrato:** charter §Goals (3ª coluna em ≥1100px) + protótipo `cobranca-recorrente-page.jsx`
  (`Drawer`), forma soberana pela ADR UI-0029.
- **Status: 🧪**

---

## UC-RBSUB-19 · A assinatura guarda quantas licenças do Office Impresso o cliente contratou · `must` `[T0]`
- **Persona:** quem atende o cliente do Office Impresso e precisa saber quantas máquinas ele pode usar.
- **Aceite:** Dado uma assinatura ativa · Quando a pessoa abre "Editar cobrança" e informa 5 em
  "Licenças contratadas" · Então a assinatura grava 5, sem passar pelo serviço de cobrança e sem mudar
  `metadata.valor` · E o campo vazio grava "não informado" (null) · E 0, negativo ou fracionado é
  recusado com 422 · E assinatura cancelada recusa com 422 · E assinatura de outra empresa dá 404 ·
  E a linha da carteira devolve `licencas` (null quando não informado).
- **Teste:** [`LicencasContratadasContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/LicencasContratadasContratoTest.php)
  — `UC-RBSUB-19`.
- **Contrato:** decisão [W] 2026-12-21 — o número de licenças mora na assinatura do RB, a cobrança
  viva; o pacote do superadmin deixou de ser renovado (só 4 das 82 empresas com máquina tinham
  assinatura ativa ali, medido em produção no mesmo dia).
- **Status: 🧪**

---

## Cobrança automática pelo Pix Automático do BCB (US-RB-021 · decisão [W] 2026-10-26)

> Motor sem tela: o comando `rb:cobrar-pix-automatico` (06:00, só com `RB_COBRAR_PIX_AUTOMATICO=true`)
> cobra a fatura das assinaturas desta tela que têm recorrência Pix Automático aprovada. Fonte:
> SPEC US-RB-021 + API Pix do BCB v2.10.0 (`/cobr` criada pelo recebedor de 10 a 2 dias antes do
> vencimento). Teste: [`CobrarPixAutomaticoContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CobrarPixAutomaticoContratoTest.php).

## UC-RBPA-01 · Fatura da assinatura com recorrência aprovada é cobrada no ciclo, pelo valor dela · `must` `[V0]`
**Dado** uma assinatura mensal de 106,07 com recorrência `APROVADA` vencendo em 5 dias **Quando** o motor roda
**Então** a fatura é gerada (106,07, vencimento certo) e nasce 1 cobrança `pix_recv` `emitida` de 10.607 centavos,
e o banco recebe `valor.original = "106.07"` com o `idRec` da assinatura — os três batem.
Status: 🧪

## UC-RBPA-02 · Fora da janela de 10 a 2 dias, ou sem recorrência aprovada, não cobra · `must` `[V0]`
**Dado** vencimentos em 1 e em 11 dias, e assinaturas com recorrência `CRIADA` ou sem recorrência que já têm
fatura aberta dentro da janela **Quando** o motor roda **Então** nenhuma cobrança nasce e nada vai ao banco.
Status: 🧪

## UC-RBPA-03 · Rodar duas vezes no mesmo dia não cobra duas vezes · `must` `[V0]`
**Quando** o motor roda duas vezes **Então** existe 1 cobrança e a 2ª rodada reporta `ja_cobrada`.
Status: 🧪

## UC-RBPA-04 · Erro do banco fica registrado e a rodada seguinte tenta de novo · `must`
**Dado** o banco devolvendo erro na 1ª tentativa **Então** a cobrança fica `erro` (com a chave renomeada para
`…#erro{id}`), e a rodada seguinte cria outra com a **mesma** chave e o **mesmo** txid, que sai `emitida`. Erro na
chamada não prova recusa: se o banco aceitou e só a resposta se perdeu, o txid repetido é recusado e não sai segunda
cobrança do ciclo. Chave e txid novos só depois de uma tentativa `cancelada`. (Até 2026-11-19 a retentativa usava
txid novo — achado d8 da auditoria RecurringBilling.)
Status: 🧪

## UC-RBPA-05 · `--dry-run` mostra o que seria cobrado sem gravar nem chamar o banco · `must`
**Quando** rodo `rb:cobrar-pix-automatico --dry-run` **Então** ele informa as faturas ainda a gerar e as que seriam
cobradas, e nenhuma fatura, cobrança ou chamada ao banco acontece.
Status: 🧪

## UC-RBPA-06 · Um business não toca o outro; flag desligada não cobra · `must` `[T0]`
**Dado** 98 e 99 com assinatura e credencial **Quando** o motor roda para a 98 **Então** a 99 fica sem fatura e sem
cobrança; e com a flag desligada o comando não cobra ninguém.
Status: 🧪

## UC-RBPA-07 · Cobrança do ciclo liquidada vira paga, com o valor dela · `must` `[V0]`
Fonte: API Pix BCB v2.10.0 (webhook `cobsr[]`, status `CONCLUIDA`). Teste: `WebhookPixAutomaticoContratoTest`.
**Dado** uma cobrança `pix_recv` emitida de 10.607 centavos **Quando** chega o webhook com o `txid` dela em
`CONCLUIDA` **Então** ela fica `paga` com `valor_pago_centavos = 10607` e a data da liquidação, e sai 1
`CobrancaPaga` com esse valor (a fatura vira paga pelo listener da US-RB-057); reentrega não repete.
Status: 🧪

## UC-RBPA-08 · Recorrência aprovada atualiza o mandato; cobrança rejeitada vira erro · `must`
**Quando** chega `recs[]` com `APROVADA` **Então** o mandato da assinatura com aquele `idRec` passa a `APROVADA`
(é o que o motor exige para cobrar). E `REJEITADA` deixa a cobrança em `erro`, mas `CANCELADA` não desfaz uma
cobrança já paga.
Status: 🧪

## UC-RBPA-09 · Flag desligada: o webhook fica gravado sem processar · `must`
Status: 🧪

## UC-RBPA-10 · Um business não paga cobrança do outro · `must` `[T0]`
**Dado** a mesma `txid` numa cobrança da 99 **Quando** o evento é da 98 **Então** nada muda na 99; e o job pedido
com o business errado não carrega o evento.
Status: 🧪

## UC-RBPA-11 · Pedir a autorização do Pix Automático gera o QR com o valor da assinatura · `must` `[V0]`
Fonte: SPEC US-RB-020 + API Pix BCB v2.10.0 (jornada 2: `/locrec` → `/rec` com `loc` → `GET /rec` com `dadosQR`).
Teste: `MandatoPixAutomaticoContratoTest`.
**Dado** uma assinatura ativa com plano mensal de 106,07 e cliente com CPF **Quando** peço a autorização **Então** o
banco recebe a recorrência com `valorRec = "106.07"`, `MENSAL`, início no próximo vencimento, o CPF do cliente e o
`loc` criado; o mandato grava `id_rec`, `status = CRIADA`, o Pix copia e cola e 10.607 centavos.
Status: 🧪

## UC-RBPA-12 · Pedir de novo não cria outra recorrência · `must`
**Dado** um mandato `CRIADA` ou `APROVADA` **Quando** peço de novo **Então** volta o mesmo QR e nada vai ao banco.
Status: 🧪

## UC-RBPA-13 · A rota respeita flag, empresa e credencial · `must` `[T0]`
**Então** flag desligada → 404; assinatura de outra empresa → 404 (e o mandato dela não muda); empresa sem credencial
do Pix Automático → 422 com a mensagem; com tudo certo → o QR na resposta.
Status: 🧪

## UC-RBPA-14 · O drawer mostra o bloco Pix Automático só com o recurso ligado · `must`
**Dado** `RB_COBRAR_PIX_AUTOMATICO` desligada **Então** o drawer não recebe o bloco (`pix_automatico = null`). Ligada,
sem mandato → status nulo e o botão "Pedir autorização"; `CRIADA` → o QR e o Pix copia e cola; `APROVADA` → sem QR.
Teste: `MandatoPixAutomaticoContratoTest`.
Status: 🧪

## UC-RBPA-15 · O txid da cobrança do ciclo vai para a fatura, e o Pix do Inter com ele quita a fatura certa · `must` `[V0]`
Fonte: auditoria RecurringBilling 2026-11-19, achado a4 (nenhum código de produção gravava `rb_invoices.gateway_ref`).
Teste: `CobrarPixAutomaticoContratoTest`.
**Dado** uma assinatura com recorrência aprovada vencendo em 5 dias **Quando** o motor emite a cobrança do ciclo **Então** a
fatura guarda o `txid` da cobrança em `gateway_ref` (o mesmo `gateway_external_id` da cobrança) e o `gateway` fica nulo; e o
Pix do Inter com esse `txid` deixa só aquela fatura `paid` e dispara 1 `InvoicePaid` com o `numero_documento` dela.
Status: 🧪

## UC-RBPA-16 · Depois de três recusas seguidas, para de tentar · `must` `[V0]`
Fonte: US-RB-073. Teste: `CobrarPixAutomaticoContratoTest`.
**Dado** uma fatura recusada três vezes pelo banco **Quando** o motor roda de novo **Então** não chama o banco, não cria outra
cobrança e devolve `limite_de_tentativas`. O limite é `recurringbilling.tentativas_maximas`.
Status: 🧪

## Cartão recorrente — cartão salvo como token (US-RB-011 · reaberta por [W] 2026-10-27)

> **Tela (2026-11-23, b5 [W] 2026-11-19 "Entra"):** o drawer ganhou o bloco *Cartão recorrente*
> (`CartaoRecorrenteBloco`, forma do `CartaoRecorrenteCard` do protótipo), coberto pelos UC-RBCC-05/06.
> A lista de tentativas que o protótipo desenha fica fora: a régua de cartão (US-RB-013) não tem motor.
>
> Motor sem tela nesta fatia: quando a fatura de uma assinatura é paga no cartão pela página hospedada
> do Asaas, o listener `SalvarCartaoDaCobrancaPaga` (só com `RB_SALVAR_CARTAO=true`) guarda o token do
> cartão e o liga à assinatura, para as próximas faturas serem cobradas nele. Fonte: SPEC US-RB-011
> (PCI: o número nunca chega ao oimpresso) + payload `payment.creditCard` do webhook do Asaas. Roda na
> lane `paymentgateway-pest` (MySQL). Teste: [`CartaoSalvoContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CartaoSalvoContratoTest.php).

## UC-RBCC-01 · Fatura paga no cartão guarda o token e liga à assinatura · `must`
- **Persona:** cliente da assinatura que paga a 1ª fatura no cartão pela página hospedada do Asaas; o gestor quer que as próximas caiam no mesmo cartão sem pedir os dados de novo.
- **Aceite:** Dado uma fatura de assinatura paga no cartão, com o webhook do Asaas trazendo token, últimos 4 e bandeira · Quando o `CobrancaPaga` sai · Então nasce 1 cartão salvo com os últimos 4 e a bandeira, o token cifrado no banco (e fora do JSON do modelo), e a assinatura passa a apontar para ele.
- **Teste:** `Modules/RecurringBilling/Tests/Feature/CartaoSalvoContratoTest.php` — `UC-RBCC-01 · fatura paga no cartão salva o token cifrado com últimos 4 e bandeira, e liga à assinatura`.
- **Regressão que defende:** SPEC US-RB-011 (salvar só o token do gateway; PCI fora do oimpresso).
- **Status: 🧪** — passou na lane `paymentgateway-pest` (MySQL) do PR #9951, run 40492147242, 8 assertions; ✅ quando `casos:results` regravar o manifesto.

## UC-RBCC-02 · O mesmo cartão não duplica e a assinatura com cartão não troca sozinha · `must`
- **Persona:** gestor da carteira; o webhook do Asaas pode chegar repetido.
- **Aceite:** Dado um cartão já salvo · Quando o mesmo webhook é processado de novo · Então o resultado é `ja_salvo` e não nasce outra linha; Dado uma assinatura que já tem cartão · Quando outro cartão é salvo · Então ele não substitui o da assinatura (trocar é ato do cliente ou do gestor).
- **Teste:** `Modules/RecurringBilling/Tests/Feature/CartaoSalvoContratoTest.php` — `UC-RBCC-02 · o mesmo cartão não é salvo duas vezes e a assinatura que já tem cartão não troca`.
- **Regressão que defende:** SPEC US-RB-011 (idempotência do webhook; o cartão da assinatura não muda sem ato humano).
- **Status: 🧪** — passou na lane `paymentgateway-pest` (MySQL) do PR #9951, run 40492147242, 5 assertions; ✅ quando `casos:results` regravar o manifesto.

## UC-RBCC-03 · Número de cartão é recusado; boleto e flag desligada não salvam · `must` `[T0]`
- **Persona:** responsável pela segurança dos dados (PCI e LGPD).
- **Aceite:** Dado um campo com sequência de 13 a 19 dígitos · Quando o cartão seria salvo · Então nada é gravado (`recusado_numero`) e o log não leva o valor; Dado uma fatura paga no boleto · Então ela é ignorada; Dado `RB_SALVAR_CARTAO` desligada · Então nada é salvo.
- **Teste:** `Modules/RecurringBilling/Tests/Feature/CartaoSalvoContratoTest.php` — `UC-RBCC-03 · campo com sequência de número de cartão é recusado e nada é gravado; boleto e flag desligada não salvam`.
- **Regressão que defende:** SPEC US-RB-011 (nunca número nem CVV no banco ou log) e a flag desligada por padrão.
- **Status: 🧪** — passou na lane `paymentgateway-pest` (MySQL) do PR #9951, run 40492147242, 3 assertions; ✅ quando `casos:results` regravar o manifesto.

## UC-RBCC-04 · Um business não salva o cartão da cobrança do outro · `must` `[T0]`
- **Persona:** dono de outra empresa no mesmo servidor (isolamento Tier 0, ADR 0093).
- **Aceite:** Dado a cobrança do tenant 99 · Quando chega um evento dizendo tenant 98 · Então `ignorado`, nenhum cartão salvo e a assinatura do 99 intocada.
- **Teste:** `Modules/RecurringBilling/Tests/Feature/CartaoSalvoContratoTest.php` — `UC-RBCC-04 · evento com business errado não salva o cartão da cobrança do outro`.
- **Regressão que defende:** ADR 0093 (`business_id` em toda leitura e escrita) e ADR 0358 (98 grava, 99 fica intacto).
- **Status: 🧪** — passou na lane `paymentgateway-pest` (MySQL) do PR #9951, run 40492147242, 3 assertions; ✅ quando `casos:results` regravar o manifesto.

## UC-RBCC-05 · O drawer mostra bandeira e final do cartão salvo, nunca o token · `must` `[T0]`
- **Persona:** gestor da carteira que abre a assinatura no cartão e quer saber em qual cartão a próxima fatura vai cair, sem pedir ao cliente.
- **Aceite:** Dado `RB_SALVAR_CARTAO` ligada e uma assinatura no cartão com cartão salvo · Quando a tela monta a lista de assinaturas · Então o drawer recebe só a bandeira e os últimos 4 (`cartao_recorrente`), e o JSON não leva o token, nem cifrado nem o hash; Dado a assinatura sem cartão · Então os dois campos vêm vazios e o bloco explica que o cartão fica salvo no 1º pagamento no cartão; Dado a flag desligada · Então `cartao_recorrente = null` e o bloco não aparece.
- **Teste:** `Modules/RecurringBilling/Tests/Feature/CartaoRecorrenteDrawerContratoTest.php` — `UC-RBCC-05 · o drawer mostra bandeira e últimos 4 do cartão salvo, e o token nunca vai nas props` (lane `recurringbilling-pest`, MySQL) · render dos estados em `tests/cartao-recorrente-bloco.test.tsx` (vitest).
- **Regressão que defende:** SPEC US-RB-011 (o oimpresso guarda só o token do gateway e mostra só bandeira e final; PCI) e o charter (recurso atrás da flag, como o Pix Automático).
- **Status: 🧪** — nasce neste PR; ✅ quando `casos:results` regravar o manifesto com a lane verde.

## UC-RBCC-06 · A empresa 99 não vê o cartão da 98 · `must` `[T0]`
- **Persona:** dono de outra empresa no mesmo servidor (isolamento Tier 0, ADR 0093).
- **Aceite:** Dado um cartão salvo do tenant 98 · Quando uma assinatura do 99 aponta para ele em `cartao_salvo_id` · Então o drawer do 99 recebe `cartao_recorrente` vazio e nada do cartão do 98, e a lista do 99 não traz assinatura do 98; Dado um cartão `removido` · Então ele também não aparece.
- **Teste:** `Modules/RecurringBilling/Tests/Feature/CartaoRecorrenteDrawerContratoTest.php` — `UC-RBCC-06 · a empresa 99 não vê o cartão da 98, nem apontando para ele`.
- **Regressão que defende:** ADR 0093 (`business_id` em toda leitura) e ADR 0358 (98 × 99).
- **Status: 🧪** — nasce neste PR.

## UC-RBSUB-20 · Depois das 21h, a 1ª cobrança da assinatura nova parte de hoje `[V0]` `[must]`
- **Persona:** quem cadastra a assinatura à noite.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando abro "Nova assinatura" · Então a 1ª cobrança sugerida é 20/01, um mês depois de hoje, e o campo aceita 20/12 como mínimo.
- **Teste:** `tests/js/assinaturas-hoje-no-fuso-do-brasil.test.tsx` — `UC-RBSUB-20` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-RBSUB-21 · Salvar a edição não pula cobrança nem troca o ciclo sozinho · `must` `[V0]`
- **Aceite:** O plano diz "monthly" e a tela "mensal": é o mesmo ciclo, e salvar não muda a data. Trocar o ciclo de verdade mantém o
  próximo vencimento, e o ciclo novo conta dali. A anual sem plano aparece como anual.
- **Teste:** [`AssinaturaNegociadaSchemaRealContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/AssinaturaNegociadaSchemaRealContratoTest.php) — `UC-RBSUB-21`.
- **Contrato:** US-RB-002 · FIN-004.
- **Status: 🧪**

---

## UC-RBSUB-22 · Reativar não cobra o que venceu na pausa · `must` `[V0]`
- **Aceite:** O próximo vencimento vai para o primeiro de hoje em diante, no mesmo dia do cliente (dia 31 continua 31). A tela avisa
  desde quando não será cobrado. Vencimento ainda por vir não muda. Quem quer cobrar os meses parados manda
  `cobrar_parados`.
- **Teste:** [`AssinaturaNegociadaSchemaRealContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/AssinaturaNegociadaSchemaRealContratoTest.php) — `UC-RBSUB-22`.
- **Contrato:** US-RB-005.
- **Status: 🧪**

---

## UC-RBSUB-23 · O valor da tela e o da fatura · `must` `[V0]`
- **Aceite:** Com valor diferente do plano, a fatura do contrato de antes da regra segue saindo pelo plano até ligarem
  `RB_FATURA_USA_VALOR_DA_ASSINATURA` (desligada) ou o valor do contrato na empresa; o contrato novo já sai pelo valor dele
  (UC-RBCTR-49). `rb:conferir-assinaturas --business=N` lista, só lendo, quem mudaria e as pausadas com vencimento que já
  passou.
- **Teste:** [`AssinaturaNegociadaSchemaRealContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/AssinaturaNegociadaSchemaRealContratoTest.php) — `UC-RBSUB-23`.
- **Contrato:** US-RB-003 · FIN-004.
- **Status: 🧪**

## UC-RBSUB-24 · Cancelar a assinatura decide o que fazer com a fatura que já saiu · `must` `[V0]`
- **Aceite:** Dado um contrato com fatura em aberto, Quando cancelo, Então o diálogo pede o motivo (da lista) e pergunta
  das faturas que ainda vão vencer: cancelar (marcado) ou manter em cobrança. Cancelar usa o mesmo caminho do botão da
  tela Faturas (banco e conta a receber). A vencida é dívida e nunca é mexida. A resposta diz quantas saíram e quantas
  ficaram, também para quem chama sem escolher. A resposta à tela é redirecionamento, não JSON.
- **Teste:** [`CancelarAssinaturaFaturasContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CancelarAssinaturaFaturasContratoTest.php)
  e `tests/js/recurring-cancelar-assinatura.test.tsx` — `UC-RBSUB-24`.
- **Contrato:** US-RB-070 · US-RB-005.
- **Regressão que defende:** contrato cancelado continuar cobrando o cliente sem ninguém ser avisado.
- **Status: 🧪**

## UC-RBSUB-25 · Contrato com fatura vencida não está em dia · `must` `[V0]`
- **Aceite:** Dado uma fatura em aberto com vencimento passado, Então o contrato aparece como Em atraso na lista e no contador; fatura paga, cancelada ou a vencer não conta.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBSUB-25`.
- **Regressão que defende:** carteira toda verde com cliente devendo.
- **Status: 🧪**

## UC-RBSUB-26 · Clique duplo não cria dois contratos · `must` `[V0]`
- **Aceite:** Quando o mesmo formulário chega duas vezes, Então existe um contrato; outro formulário cria outro.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBSUB-26`.
- **Regressão que defende:** cliente cobrado em dobro.
- **Status: 🧪**

## UC-RBSUB-27 · Dias grátis do plano · `must` `[V0]`
- **Aceite:** Dado a função Teste grátis ligada na empresa, Quando crio contrato de um plano com dias grátis, Então nasce em teste e a primeira cobrança é no fim dele. Sem a função, nasce ativo, como antes.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBSUB-27`.
- **Regressão que defende:** cobrar durante o teste prometido.
- **Status: 🧪**

## UC-RBSUB-28 · Valor combinado não gruda em plano desativado · `must` `[V0]`
- **Aceite:** Quando o valor digitado é igual ao de um plano desativado, Então o contrato fica no valor combinado, sem plano.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBSUB-28`.
- **Regressão que defende:** contrato preso a um plano que saiu de venda.
- **Status: 🧪**

## UC-RBSUB-29 · Receita mensal sem quem está em teste e com o prazo certo · `must` `[V0]`
- **Aceite:** Então contrato em teste não soma, e trimestral, semestral, anual e de dias somam a parte de um mês.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBSUB-29`.
- **Regressão que defende:** receita inflada.
- **Status: 🧪**

## UC-RBSUB-30 · Cancelamento do mês sobre quem estava ativo · `must` `[V0]`
- **Aceite:** Então o percentual divide quem saiu no mês por quem estava ativo no começo dele, sem contar quem já tinha saído antes.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBSUB-30`.
- **Regressão que defende:** percentual que cai sozinho com o tempo.
- **Status: 🧪**

## UC-RBSUB-31 · Criado no dia 31 · `must` `[V0]`
- **Aceite:** Então o próximo vencimento é o último dia do mês seguinte, não o começo do outro.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBSUB-31`.
- **Regressão que defende:** fevereiro sem fatura.
- **Status: 🧪**

## UC-RBSUB-32 · Receita do mês com licenças, itens e descontos · `must` `[V0]`
- **Aceite:** Dado contrato com item, desconto de toda fatura, preço por licença, faixa por volume e cortesia de 100%, Quando abro a carteira, Então a receita do cartão é o que cada um cobra trazido para um mês, igual à do painel da plataforma; a cortesia não soma nem divide o ticket médio.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBSUB-32`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** cartão mostrando receita maior que a real.
- **Status: 🧪**

## UC-RBSUB-33 · Teste grátis abandonado não é cancelamento · `must` `[V0]`
- **Aceite:** Dado testes grátis que desistiram, Quando nenhum pagante saiu, Então a perda do mês é zero. Contrato que começou neste mês não entra na divisão.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBSUB-33`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** perda de clientes que não eram clientes.
- **Status: 🧪**

## UC-RBSUB-34 · Cada linha com o que cobra · `must` `[V0]`
- **Aceite:** Dado um contrato por licença e um anual, Quando olho a lista, Então a linha mostra o valor cobrado de verdade, a receita filtrada soma o valor por mês, e editar segue partindo do valor combinado.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBSUB-34`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** lista com valor diferente da fatura.
- **Status: 🧪**

## UC-RBSUB-35 · A próxima fatura que a tela mostra é a que sai · `must` `[V0]`
- **Aceite:** Dado desconto que acaba, item de uma vez, valor combinado para a data e desconto esperando aprovação, Quando abro a carteira, Então o valor da próxima fatura é o mesmo que o gerador grava no dia. Pausado ou de saída antes da data não tem próxima fatura.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBSUB-35`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** lateral dizendo um valor e a fatura saindo com outro.
- **Status: 🧪**

## UC-RBSUB-36 · O cartão Próxima cobrança acha a próxima data · `must` `[V0]`
- **Aceite:** Dado contratos vencendo daqui a dias, Quando abro a carteira, Então o cartão diz a próxima data com fatura, quanto e quantas, sem contar pausado nem quem sai antes; quem está em teste aparece à parte.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBSUB-36`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** "sem cobrança próxima" com a carteira inteira a vencer.
- **Status: 🧪**

## UC-RBSUB-37 · Criar, pausar e reativar ficam no histórico · `must`
- **Aceite:** Dado um contrato, Quando crio, pauso ou reativo, Então o histórico guarda quem fez e a data. O formulário recebe os dias grátis do plano só com a função ligada.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBSUB-37`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** histórico vazio num contrato que já mudou, e teste grátis que aparece de surpresa.
- **Status: 🧪**

## UC-RBSUB-38 · Nascer abaixo do plano segue o limite de desconto · `must` `[V0]`
- **Aceite:** Dado a segunda aprovação ligada, Quando crio um contrato abaixo do limite, Então ele não grava e a tela aponta o caminho do desconto. Sem a função, nada muda.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBSUB-38`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** desconto grande dado na criação, sem ninguém aprovar.
- **Status: 🧪**

## UC-RBSUB-39 · A lateral diz o que vai acontecer · `must`
- **Aceite:** Dado um contrato pausado, de saída ou em teste, Quando abro o detalhe, Então ele não promete fatura que não sai, mostra "em teste" e deixa cancelar o pausado.
- **Teste:** [`recurring-billing-index-a11y.test.tsx`](../../../../tests/js/recurring-billing-index-a11y.test.tsx) — `UC-RBSUB-39`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** "Próxima cobrança em 26 dias" num contrato que não cobra mais.
- **Status: 🧪**

## UC-RBSUB-40 · Desconto escondido no prazo · `must` `[V0]`
- **Aceite:** Dado a segunda aprovação ligada, Quando crio um contrato em prazo diferente do plano, Então a tela compara com o preço do plano trazido para aquele prazo e recusa o que passa do limite, apontando um caminho que a empresa tem.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBSUB-40`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** trimestral pelo preço de um mês, sem ninguém aprovar.
- **Status: 🧪**

## UC-RBSUB-41 · Pausar no teste grátis não encurta o teste · `must` `[V0]`
- **Aceite:** Dado um contrato em teste, Quando pauso e reativo antes do fim, Então ele continua em teste até o mesmo dia. Depois do fim, volta pagando.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBSUB-41`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** receita de quem ainda não paga.
- **Status: 🧪**

## UC-RBSUB-42 · Contrato de antes mostra o que a fatura cobra · `must` `[V0]`
- **Aceite:** Dado um contrato antigo cujo plano mudou de preço, numa empresa que não ligou o valor do contrato, Quando abro a carteira ou Planos, Então o valor é o do plano, no prazo do plano, igual à fatura.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBSUB-42`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** tela com 100 e fatura com 120.
- **Status: 🧪**

## UC-RBSUB-43 · Fatura única e fatura coberta por desconto · `must` `[V0]`
- **Aceite:** Dado contratos que saem numa fatura só, Quando olho o cartão e a lateral, Então conta uma cobrança com o total, e a filial diz em qual contrato sai. Fatura toda coberta por desconto não ocupa o cartão.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) e [`recurring-billing-index-a11y.test.tsx`](../../../../tests/js/recurring-billing-index-a11y.test.tsx) — `UC-RBSUB-43`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** duas cobranças anunciadas e uma feita.
- **Status: 🧪**

## UC-RBSUB-44 · Carteira grande por licença · `must`
- **Aceite:** Dado muitos contratos por licença, Quando a receita é calculada, Então o número de consultas não cresce com a carteira.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBSUB-44`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** tela lenta com mil contratos.
- **Status: 🧪**

## UC-RBSUB-45 · Contrato de antes com prazo diferente do plano · `must` `[V0]`
- **Aceite:** Dado um contrato com um prazo gravado e o plano com outro, Quando a fatura sai pelo plano, Então a aba Números, a previsão e a fatura única usam o prazo do plano.
- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBSUB-45`.
- **Contrato:** US-RB-077.
- **Regressão que defende:** anual somado todo mês na previsão, ou cobrado de novo no mês seguinte dentro da fatura da matriz.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

> Regra G-2: UC declarado sem teste citando o id = **órfão** = viola o `casos-gate` e **bloqueia o
> merge de quem for atendê-lo**. Prefiro 7 UC ancorados a 30 órfãos.

- **[BACKLOG]** Assinatura de plano com trial nasce `status='trialing'` — hoje o `store()` hardcoda
  `'active'` (`CU-RB-02` item 6; a DoD da US-RB-002 exige). Vira UC junto com o fix.
- **[BACKLOG]** Cancelar com `tipo_cancelamento` (fim de ciclo × imediato) + `credit_note` do saldo +
  evento `ContractCanceled` — `CU-RB-05` item 4, tudo ausente hoje.
- **[BACKLOG]** Timeline append-only: nenhum evento pode ser editado nem apagado depois de gravado.
  `rb_subscription_events` é append-only por convenção, não por trigger — o UC nasce quando houver
  teste que prove.
- **[BACKLOG]** Reenviar NFe pelo drawer (`POST /{id}/reenviar-nfe`) resolve a emissão certa por
  `(business_id, contact_id)` — a resolução é **heurística** hoje (última autorizada do business);
  precisa de contrato antes de virar UC.
- **[BACKLOG]** Limite de crédito também no contrato (pedido de 2026-10-23) `[V0]` — Dado um cliente
  acima do limite de crédito, Quando crio uma assinatura para ele, Então com a empresa em "avisar" ela
  nasce com o aviso de quanto passou; em "bloquear" ela não nasce. É a mesma escolha da venda. Fonte:
  Omie (o limite vale para OS, contrato e pedido); US-CRM-081.
  - Pedido: P-030
  - Âncora: US-CRM-081 · Omie
  - Fazer: Checar o limite ao criar a assinatura, com a mesma escolha da venda.
  - Hoje: miss | Não tem | 
  - Comunicação visual: part | Cliente empresa | contrato mensal
  - Etiquetas: valor, miss, cv

---

## Refs

- Charter (lei): [`Index.charter.md`](Index.charter.md)
- SDD (âncora dos CU): [`SDD-cobranca-recorrente-v1.0.md`](../../../../memory/requisitos/RecurringBilling/SDD-cobranca-recorrente-v1.0.md) §6.1
- SPEC (US): [`SPEC.md`](../../../../memory/requisitos/RecurringBilling/SPEC.md) — US-RB-002, US-RB-005
- Controller: `RecurringBillingController` — `store()` · `update()` · `searchContacts()`
  (`grep -n "public function" Modules/RecurringBilling/Http/Controllers/RecurringBillingController.php`)
- Gate: `scripts/casos-coverage-guard.mjs` (G-1/G-2/G-5/G-6/G-7 — [ADR 0264](../../../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md))
