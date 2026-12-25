---
id: resources-js-pages-financeiro-conciliacao-index-casos
casos: Conciliação bancária · /financeiro/conciliacao
irmaos: Index.charter.md (lei)
tecnica: Caso de uso = narrativa + critério de aceite verificável
owner: wagner
last_run: "2026-12-25"
---

> ℹ️ **`last_run` 2026-08-02 → 2026-09-23 (G-6) — FIN-4a: o que mudou na tela foi só FORMA.**
> Em `Index.tsx`: cores dos selos de status e da tabela passaram a tokens do tema (fim da cor crua que o charter proíbe),
> os 4 KPIs viraram um cartão único no formato do protótipo (mesmos rótulos `PENDENTES`/`SUGERIDOS`/`CONCILIADOS`/`IGNORADOS`,
> mesmos contadores, ainda em `<small>`/`<b>` que o E2E lê), o título virou "Financeiro · Conciliação" e entrou o primário
> "Novo título" (só navega). Zero cálculo, prop, rota ou handler alterado: upload, confirmar, ignorar, reabrir e o filtro de
> resolvidos seguem idênticos. Ordem e conteúdo das colunas da tabela não mudaram. **Nenhum UC foi reexecutado**: o bump
> registra que o trio foi reconciliado contra o `.tsx` novo, não um veredito novo.
>
> **FIN-4b (mesmo dia):** a tabela ganhou os grupos de colunas "Extrato bancário" × "Sistema oimpresso";
> a coluna de índice 4 deixou de ser "Tipo" (o tipo foi para baixo da descrição) e passou a ser
> "Título", com o resumo do título vinculado (UC-FCC-15). As colunas lidas pelo E2E (1 origem · 3 valor
> · 5 status) e os botões de cada linha não mudaram; o "criar título" da linha pendente é link, não botão.
> A faixa de KPIs ganhou "Período" e "Total no extrato" (UC-FCC-14), vindos da prop deferida `resumo`.

# Casos de uso — /financeiro/conciliacao

> **Status:** ✅ passa (provado pelo manifesto da lane) · 🧪 teste existe e passou em run
> avulso, mas a lane **não** produz veredito pra ele (quarentena) · ⬜ não verificado ·
> ❌ quebrou.

> **Derivação (ordem-de-fonte, não do `.tsx`):** os UC abaixo derivam do
> [SDD Financeiro §6.2 `CU-FIN-10/11/12`](../../../../../memory/requisitos/Financeiro/SDD-tela-financeiro-v1.0.md)
> e dos **Goals** do [charter](Index.charter.md) (lista unificada das duas origens,
> [ADR 0236](../../../../../memory/decisions/0236-extrato-conciliacao-modelo-unificado.md) Fase 1).
> O código foi lido só para **confirmar** comportamento. Persona: Eliana [E] (financeiro).
> US âncora: `US-FIN-009`.

> ⚠️ **ATUALIZAÇÃO 2026-08-02 — as duas travas caíram.** Este bloco dizia que 3 dos 4 arquivos
> estavam na [quarentena da lane](../../../../../.github/financeiro-pest-quarantine.list) por
> "RefreshDatabase incompatível com o processo compartilhado", e que por isso nenhum UC podia
> passar de 🧪. **O motivo era falso:** medido, os 3 **não usam** `RefreshDatabase` — o bucket
> tinha sido montado por grep da string, que casou comentários dizendo *"NÃO usa
> RefreshDatabase"*. Saíram da quarentena e rodam na lane required desde
> [#5178](https://github.com/wagnerra23/oimpresso.com/pull/5178) — veredito da lane no processo
> compartilhado: `MatchScore 3/0/0` · `UploadDedupe 4/0/0` · `AuditReabrir 5/0/0` ·
> lane inteira 325 testcases · **0 failures**.
>
> A 2ª trava era de atribuição: o manifesto G-7 lê o UC do `name` do `<testcase>`, e método
> PHPUnit vira nome humanizado sem hífen. `LeExtratoApi` foi convertido pra `it()` em
> [#5177](https://github.com/wagnerra23/oimpresso.com/pull/5177) e `UploadDedupe` neste PR —
> agora **os 13 UCs desta tela têm o id no título**.
>
> Os Status abaixo seguem 🧪 **de propósito**: quem carimba ✅ é o manifesto, alimentado pelo
> cron `casos-results-publish` (07:30 BRT, colhe o JUnit do último run verde de `main`).
> Declarar ✅ antes disso seria "status sem prova" (G-7) — exatamente o que este arquivo
> passou o dia inteiro corrigindo.

---

## Recibo do run (2026-08-02, CT 100 · MySQL real)

Rodado um arquivo por processo (attribution limpa) no container `oimpresso-staging`,
database `oimpresso_staging`. Os 4 blobs conferidos idênticos aos de `origin/main`
(`ConciliacaoController` `d62be2db`, testes `40412192`/`4d901c7b`/`731a3abe`) — o
checkout do CT 100 é de 2026-07-23 e estes arquivos não mudam desde 2026-06-08.

| Arquivo | Veredito | Assertions |
|---|---|---|
| `ConciliacaoUploadDedupeTest` | 4 passed | 24 |
| `ConciliacaoMatchScoreTest` | 3 passed | 15 |
| `ConciliacaoAuditReabrirTest` | **1 failed**, 4 passed | 15 |

`assertions > 0` em todos — nenhum passou por não-execução (§5 2026-07-24 · LC-13).

---

## CU-FIN-10 — Importar OFX é idempotente por hash

## UC-FCC-01 — Upload de OFX cria as linhas novas do extrato
Status: 🧪 (`ConciliacaoUploadDedupeTest::test_happy_path_importa_todas_as_transacoes_novas` — 2026-08-02 passou avulso; lane não roda)
Eliana envia um arquivo OFX. Cada `<STMTTRN>` do arquivo vira uma linha pendente em
`fin_bank_statement_lines`, com valor/data/descrição **como vieram da fonte**.
**Pronto quando:** a contagem de linhas criadas = a contagem de `<STMTTRN>` do arquivo.

## UC-FCC-02 — Reenviar o mesmo OFX não duplica linha
Status: 🧪 (`ConciliacaoUploadDedupeTest::test_fitid_duplicado_e_pulado_sem_excecao_e_count_correto` + `::test_upload_duplicado_double_click_e_idempotente`)
O `FITID` de cada transação é a chave de deduplicação. Reenviar o arquivo inteiro — ou o
double-click que dispara dois POSTs concorrentes — **pula** o que já existe, sem exceção,
e reporta a contagem correta de importadas. Âncora: `US-FIN-009` DoD; charter Automation
Hooks (*"`upload()` … faz `insertOrIgnore` idempotente (anti-race)"*).
**Pronto quando:** 2º upload do mesmo arquivo cria 0 linhas e não lança.

## UC-FCC-03 — Linha importada nasce com o business_id do tenant `[T0]`
Status: 🧪 (`ConciliacaoUploadDedupeTest::test_todas_as_linhas_recebem_business_id_do_tenant`)
Toda linha gravada pelo upload carrega o `business_id` da sessão — nunca nulo, nunca de
outro tenant. Âncora: [ADR 0093](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
**Pronto quando:** nenhuma linha criada tem `business_id` diferente do da sessão.

---

## CU-FIN-11 — `match_score` discrimina candidatos

> Este CU **corrige o charter**, que descrevia *"score fixo 0.85 no MVP"*. O 0.85 constante
> era o **bug B1** ([ADR 0236](../../../../../memory/decisions/0236-extrato-conciliacao-modelo-unificado.md)),
> já corrigido: `ConciliacaoController::calcularMatchScore()` computa `0.7·valor + 0.3·data`.
> Precedência (teste verde > casos > charter): o charter perdeu e foi corrigido no mesmo PR.

## UC-FCC-04 — Valor exato no mesmo dia dá score ≈1.0, nunca a constante 0.85
Status: 🧪 (`ConciliacaoMatchScoreTest` — *"valor exato + mesmo dia gera score ~1.0 (NÃO o constante 0.85)"* + *"score nunca é o constante 0.85 pra candidatos distintos"*)
Candidato com o mesmo valor e a mesma data recebe score próximo de 1.0. Dois candidatos
**distintos** nunca recebem o mesmo 0.85 — se receberem, o score voltou a ser decorativo e a
UI mente ao mostrar "match 85%".
**Pronto quando:** `match_score` do par exato > 0.85 e dois candidatos distintos têm scores distintos.

## UC-FCC-05 — Candidato com data afastada pontua estritamente menos
Status: 🧪 (`ConciliacaoMatchScoreTest` — *"candidato com data afastada tem score estritamente menor que o exato"*)
Dentro da janela de ±3 dias, o componente de data decai — logo o candidato afastado tem
score **estritamente menor** que o do mesmo dia. Âncora: `US-FIN-009` DoD
(`valor_exato + tolerancia_3_dias`).
**Pronto quando:** `score(data afastada) < score(mesmo dia)` para o mesmo valor.

---

## CU-FIN-12 — `reabrir()` é reversível, idempotente e tenant-safe `[T0]`

## UC-FCC-06 — Reabrir volta a linha pra pendente e zera o vínculo
Status: ❌ **não provado** — o teste morre no setup, não na asserção (recibo abaixo)
Reabrir uma linha conciliada devolve `status = pendente`, e zera `titulo_id` **e**
`match_score` (o vínculo com o título é desfeito por inteiro, não pela metade).

> **O achado (run 2026-08-02, CT 100):** `ConciliacaoAuditReabrirTest.php:73 (verificado@8cd20a3)`
> insere a linha de fixture com `titulo_id = 12345` **hardcoded**, que não existe em `fin_titulos` →
> `SQLSTATE[23000] … foreign key constraint fails (fin_bank_statement_lines_titulo_id_foreign)`.
> O caso **nunca chega** a exercer `reabrir()`. Portanto o comportamento central deste CU
> `[must]` `[T0]` está **sem prova** — não reprovado. É defeito de fixture, não de produto:
> os outros 4 casos do mesmo arquivo passam. Correção = decisão [W] (ver `[BACKLOG]` abaixo).

## UC-FCC-07 — Reabrir duas vezes não quebra
Status: 🧪 (`ConciliacaoAuditReabrirTest` — *"reabrir() é idempotente — linha já pendente continua pendente (sem erro)"*)
Reabrir uma linha que já está pendente é no-op silencioso — não lança, não muda estado.
**Pronto quando:** 2ª chamada devolve sucesso e o status segue `pendente`.

## UC-FCC-08 — Reabrir linha de outro business devolve 404 `[T0]`
Status: 🧪 (`ConciliacaoAuditReabrirTest` — *"Tier 0: reabrir() de linha de OUTRO business retorna 404 (ADR 0093)"*)
A linha de outro tenant não é "proibida" — ela **não existe** para esta sessão (404, não 403).
Âncora: [ADR 0093](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md);
charter Automation Anti-hooks (*"Não acessa dados de outro `business_id`"*).
**Pronto quando:** POST de reabertura em linha de outro business responde 404 e não altera a linha.

## UC-FCC-09 — Conciliar e ignorar deixam trilha de auditoria
Status: 🧪 (`ConciliacaoAuditReabrirTest` — *"match() escreve entrada de auditoria…"* + *"ignorar() escreve entrada de auditoria…"*)
`match()` e `ignorar()` gravam entrada via `FinanceiroAuditLogger`. Sem trilha, a conciliação
vira mudança de dinheiro sem autor.
**Pronto quando:** cada ação produz 1 entrada de auditoria referenciando a linha.

---

## Lista unificada das duas origens (charter Goals · ADR 0236 Fase 1)

> ⚠️ **ERRATA 2026-08-02 (mesmo dia).** A 1ª redação deste bloco dizia que estes quatro *"são
> os únicos desta tela que **podem virar ✅** pelo manifesto"*. **É FALSO, e o erro é meu.**
> Eles rodam mesmo na lane required (`ConciliacaoLeExtratoApiTest` não está na quarentena), mas
> `casos-results-collect.mjs` lê o UC do atributo `name` do `<testcase>` — ou seja, do **título**
> do teste. Estes são métodos PHPUnit (`public function test_index_lista_linha_api_alem_de_ofx`),
> cujo `name` no JUnit não carrega UC nenhum; eu pus o id em **docblock**, que o coletor não lê.
> Medido, não inferido: dos **82 UCs do manifesto, 82 vêm de título `it()`/`test()` e 0 de método
> `test_`**. Nome de método PHP não aceita hífen, e o regex canônico (`scripts/lib/uc-regex.mjs`)
> exige `UC-FCC-NN` — logo **não havia forma de docblock que funcionasse**.
>
> **CORRIGIDO** (PR seguinte ao da errata — o #5175 mergeou por auto-merge antes da conversão
> entrar): o `ConciliacaoLeExtratoApiTest` foi convertido de classe PHPUnit
> para `it('UC-FCC-NN · …')` (estilo Pest), único invólucro que põe o UC no `name` do
> `<testcase>`. Nenhuma asserção mudou — os 5 corpos são verbatim. Baseline a preservar,
> medido no JUnit de `main` (run 30764392026): **5 testcases · 0 fail · 0 skip**.
> A partir do próximo `casos-results-publish` (cron 07:30 BRT, colhe o JUnit do último run
> verde de `main`), `UC-FCC-10..13` passam a carregar veredito real — sem ninguém commitar
> manifesto à mão.
>
> Lição da classe LC-11 (presence ≠ prova): o G-2 ficou verde porque eu **escrevi a string do id
> no arquivo** — isso prova acoplamento de texto, não que o teste exerça o caso. Foi só ao ir
> atrás do veredito de verdade que o buraco apareceu.

## UC-FCC-10 — A lista mostra extrato de API junto com o de OFX
Status: 🧪 (`ConciliacaoLeExtratoApiTest::test_index_lista_linha_api_alem_de_ofx` — lane required)
A tela reúne `fin_bank_statement_lines` (OFX) **e** `fin_extrato_lancamentos` (sync API do
banco) no mesmo shape, com a coluna **Origem** distinguindo Banco de OFX.
**Pronto quando:** `props.linhas` contém a linha de `origem = 'api'`.

## UC-FCC-11 — A sugestão marca a linha na tabela de origem certa
Status: 🧪 (`ConciliacaoLeExtratoApiTest::test_sugerir_matches_casa_linha_api_e_marca_na_tabela_do_extrato` — lane required)
`sugerirMatches()` roda contra as duas origens; ao casar uma linha de API com um título
aberto, grava `status = sugerido` + `titulo_id` **em `fin_extrato_lancamentos`**, não na
tabela do OFX.
**Pronto quando:** a linha de API fica `sugerido` com `titulo_id` preenchido.

## UC-FCC-12 — Conciliar/ignorar com `origem=api` atualiza a tabela do extrato
Status: 🧪 (`ConciliacaoLeExtratoApiTest::test_match_origem_api_atualiza_tabela_extrato` + `::test_ignorar_origem_api_atualiza_tabela_extrato` — lane required)
O POST carrega a `origem`; o controller resolve a tabela por ela. `match` deixa
`conciliado` + `titulo_id`; `ignorar` deixa `ignorado`. Sem `window.location.reload()`
(charter UX Anti-patterns).
**Pronto quando:** a linha de API reflete o novo status e o redirect volta pra tela sem erro de sessão.

## UC-FCC-13 — Linha de API de outro business nunca é conciliada `[T0]`
Status: 🧪 (`ConciliacaoLeExtratoApiTest::test_match_api_respeita_business_id_tier0` — lane required)
O UPDATE de match filtra por `business_id` da sessão. Uma linha pertencente a outro business
permanece intocada (`status` segue nulo).
**Pronto quando:** após o POST cross-tenant, `status` da linha do outro business continua nulo.

## UC-FCC-14 — O resumo do extrato soma as duas origens com o sinal da tela
Status: 🧪 (`ConciliacaoResumoTituloTest` — *"resumo soma as duas origens com o sinal que a tela mostra"* · nasce em 2026-09-23, FIN-4b; ainda sem run)
Fonte: KPIs "Período" e "Total no extrato" do protótipo (`TelaConciliacao`, `financeiro-telas-extras.jsx`).
A prop deferida `resumo` traz período (menor e maior data) e entradas/saídas do extrato das
**duas** origens, **todas** as situações — o mesmo universo dos 4 contadores de `stats`, não a
fila filtrada nem o limite de 200 da lista. Sinal igual ao da tela: OFX já vem com sinal; API
`tipo = D` vira negativo. Linha excluída (soft delete) fica fora.
**Pronto quando:** o total bate por dois caminhos — soma à mão das fixtures **e** soma dos
`valor` que a tela recebe em `props.linhas` pras mesmas linhas (regra mestre de valor).

## UC-FCC-15 — Linha com título vinculado chega com o resumo do título
Status: 🧪 (`ConciliacaoResumoTituloTest` — *"linha sugerida chega com o resumo do título vinculado"* · nasce em 2026-09-23; ainda sem run)
Fonte: coluna "Sistema" do protótipo, que mostra o título casado ao lado da linha do extrato.
Cada linha de `props.linhas` ganha `titulo` (id, número, tipo, descrição, valor, vencimento)
quando tem `titulo_id`; sem vínculo, `titulo = null`. Leitura só de exibição — a tela segue sem
criar nem editar título (Automation Anti-hook do charter).
**Pronto quando:** a linha sugerida traz o título certo e a linha sem vínculo traz `null`.

## UC-FCC-16 — Resumo e título de outro business ficam fora `[T0]`
Status: 🧪 (`ConciliacaoResumoTituloTest` — *"Tier 0: extrato e título de outro business ficam fora"* · nasce em 2026-09-23; ainda sem run)
Linhas de extrato de outro business não entram no `resumo`, e uma linha que aponte para
título de outro business recebe `titulo = null` (ADR 0093).
**Pronto quando:** o resumo não se move com as linhas do outro business e o título dele não é anexado.

## UC-FCC-17 — Extrato do Pluggy chega à lista com o sinal certo
Status: 🧪 (`PluggySyncContratoTest` — *"UC-FCC-17 · ..."* · nasce em 2026-10-26, US-FIN-074; ainda sem run)
Fonte: SPEC US-FIN-074 + ADR 0236 (a Conciliação lê `fin_extrato_lancamentos` com `tipo` `C`/`D`).
O sync do Pluggy grava cada transação com `tipo = C` (crédito) ou `D` (débito) — o `type` do
Pluggy decide, o sinal do `amount` só na falta dele — e lê todas as páginas da janela.
**Pronto quando:** um débito de 50,00 vira linha `tipo = D` · `valor = 50.00` **e** a lista da
Conciliação mostra `-50.00` para ela; um crédito de 120,00 mostra `120.00`; a 2ª página do Pluggy
também entra.

## UC-FCC-18 — `financeiro:pluggy-sync` só sincroniza contas vinculadas, cada uma no seu business `[T0]`
Status: 🧪 (`PluggySyncContratoTest` — *"UC-FCC-18 · ..."* · nasce em 2026-10-26, US-FIN-074; ainda sem run)
Fonte: SPEC US-FIN-074 + ADR 0093.
Com `PLUGGY_ENABLED=false` o comando não chama a API. Ligado, sincroniza só as contas com
`metadata.pluggy.account_id`, gravando o `business_id` da própria conta; rodar de novo não duplica.
**Pronto quando:** flag desligada → zero linhas e zero chamadas HTTP; ligada → as linhas da conta do
98 ficam no 98, a conta do 99 sem vínculo fica sem linha, e o 2º run atualiza em vez de inserir.

## UC-FCC-19 · Regra casa a linha com o único título do alvo, sem mexer no título
- **Persona:** Eliana [E], financeiro, com a regra "mensalidade → cliente X, conciliar sozinho" cadastrada.
- **Aceite:** Dado a flag ligada, a regra e dois títulos abertos de 249,90 (um do cliente X, outro de outro cliente) · Quando entra no extrato a linha "PIX RECEBIDO Mensalidade abril" de 249,90 · Então a linha fica `conciliado` com o título do cliente X e a regra, sem `conciliado_by`; o título tem o mesmo valor total, o mesmo aberto e o mesmo status, e nenhuma baixa nasce.
- **Teste:** `Modules/Financeiro/Tests/Feature/ConciliacaoRegrasContratoTest.php` — `UC-FCC-19 · regra casa a linha com o único título do cliente e não mexe no título`.
- **Regressão que defende:** SPEC US-FIN-080 (regra casa sem revisão) + Anti-hook do charter "não cria/edita Título".
- **Status: ⬜** — o teste cita o UC e ainda não rodou (CT 100 fora do ar; lane `PHP / Pest (Financeiro · MySQL)`, que roda `find Modules/Financeiro/Tests`). Vira 🧪 com o run do CI e as assertions.

## UC-FCC-20 · Regra só decide com um candidato; "sugerir" espera a pessoa; reabrir solta a regra
- **Persona:** Eliana [E] revisando a fila da Conciliação.
- **Aceite:** Dado dois títulos abertos de 80,00 e uma regra de faixa 50–100 · Quando entra a linha "Mensalidade sem cliente" de 80,00 · Então a linha não recebe regra nem fica conciliada; Dado uma regra "tarifa, saída, sugerir" e um título a pagar de 33,33 · Quando entra "TARIFA PACOTE" de −33,33 · Então a linha fica `sugerido` com o título e a regra; Quando reabro a linha · Então status, título e regra voltam a vazio.
- **Teste:** `Modules/Financeiro/Tests/Feature/ConciliacaoRegrasContratoTest.php` — `UC-FCC-20 · com dois títulos possíveis a regra não decide; sugerir deixa para revisão; reabrir limpa a regra`.
- **Regressão que defende:** SPEC US-FIN-080 ("deixando para revisão só o que não casou") + CU-FIN-12 (reabrir é reversível).
- **Status: ⬜** — o teste cita o UC e ainda não rodou (CT 100 fora do ar; lane `PHP / Pest (Financeiro · MySQL)`, que roda `find Modules/Financeiro/Tests`). Vira 🧪 com o run do CI e as assertions.

## UC-FCC-21 · Flag desligada, regra nenhuma roda
- **Persona:** empresa em produção antes de ligar a função.
- **Aceite:** Dado `FINANCEIRO_CONCILIACAO_REGRAS_ENABLED=false`, uma regra e um título que ela casaria · Quando o motor roda · Então a linha não ganha regra nem fica conciliada.
- **Teste:** `Modules/Financeiro/Tests/Feature/ConciliacaoRegrasContratoTest.php` — `UC-FCC-21 · com a flag desligada nenhuma regra roda`.
- **Regressão que defende:** SPEC US-FIN-080 (casar sozinho nasce atrás de flag desligada).
- **Status: ⬜** — o teste cita o UC e ainda não rodou (CT 100 fora do ar; lane `PHP / Pest (Financeiro · MySQL)`, que roda `find Modules/Financeiro/Tests`). Vira 🧪 com o run do CI e as assertions.

## UC-FCC-22 · Regra e título de outro business não casam a linha `[T0]`
- **Persona:** empresa 98 com extrato; empresa 99 com regra e título de mesmo valor.
- **Aceite:** Dado a regra e o título de 412,00 no business 99 e a linha de 412,00 no 98 · Quando o motor roda para o 98 e para o 99 · Então a linha do 98 continua sem status, sem título e sem regra.
- **Teste:** `Modules/Financeiro/Tests/Feature/ConciliacaoRegrasContratoTest.php` — `UC-FCC-22 · regra e título de outro business nunca casam a linha [T0]`.
- **Regressão que defende:** ADR 0093 (business_id Tier 0) — o motor roda também sem sessão, com o business por parâmetro.
- **Status: ⬜** — o teste cita o UC e ainda não rodou (CT 100 fora do ar; lane `PHP / Pest (Financeiro · MySQL)`, que roda `find Modules/Financeiro/Tests`). Vira 🧪 com o run do CI e as assertions.

## UC-FCC-23 · Confirmar com título de outra empresa devolve 404 e não grava nada `[T0]`
- **Persona:** usuário da empresa 98 com `financeiro.conciliacao.manage`; a empresa 99 tem um título aberto.
- **Aceite:** Dado uma linha pendente do extrato da 98 (OFX ou API) · Quando o POST `/financeiro/conciliacao/{linha}/match` manda o `titulo_id` da 99 · Então a resposta é 404 e a linha segue sem status novo, sem `titulo_id` e sem `conciliado_at`; com um título da própria 98 o mesmo usuário concilia (controle).
- **Teste:** `Modules/Financeiro/Tests/Feature/ConciliacaoMatchTituloTenantTest.php` — os dois `UC-FCC-23 · ...` (OFX e API).
- **Regressão que defende:** ADR 0093. Complementa o UC-FCC-13, que cobre a linha de outra empresa; este cobre o título. Achado da auditoria Financeiro 2026-11-05 (lote 0): `match()` validava só `required|integer` e gravava o id.
- **Status: 🧪** — verde no run [42108549702](https://github.com/wagnerra23/oimpresso.com/actions/runs/42108549702) (lane `PHP / Pest (Financeiro · MySQL)`, os casos passaram, nenhum pulado); vermelho antes do conserto no run [42068872058](https://github.com/wagnerra23/oimpresso.com/actions/runs/42068872058). Vira ✅ quando o manifesto registrar o pass depois do merge.

---

---

## UC-FCC-24 · Conciliar dá baixa, e reabrir tira
- **Aceite:** Dado a função ligada · Quando confirmo a linha com uma conta em aberto · Então a baixa sai na conta do banco e no dia do extrato, e o que passou do valor vira juros · Quando reabro · Então a baixa é estornada uma vez.
- **Teste:** `Modules/Financeiro/Tests/Feature/FuncoesDoFinanceiroContratoTest.php` — `UC-FCC-24`.
- **Regressão que defende:** conciliar e a conta seguir em aberto; reabrir e a baixa ficar.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FCC-25 · Uma linha paga várias contas, e várias linhas pagam uma
- **Aceite:** Dado a função ligada · Quando divido a linha entre contas que somam o valor dela · Então todas são baixadas · Quando a soma não fecha · Então nenhuma é.
- **Teste:** `Modules/Financeiro/Tests/Feature/FuncoesDoFinanceiroContratoTest.php` — `UC-FCC-25`.
- **Regressão que defende:** baixa pela metade.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FCC-26 · A linha sem conta vira lançamento já pago
- **Aceite:** Dado a função ligada e uma tarifa no extrato · Quando lanço pela linha · Então nasce uma despesa paga no dia e no valor dela · Quando reabro · Então o lançamento é cancelado.
- **Teste:** `Modules/Financeiro/Tests/Feature/FuncoesDoFinanceiroContratoTest.php` — `UC-FCC-26`.
- **Regressão que defende:** lançar duas vezes a mesma linha.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## Eixo RENDER (novo em 2026-08-31) — o que o contrato não alcança

> **O buraco medido:** `node scripts/qa/screen-coverage-map.mjs --screen Financeiro/Conciliacao/Index`
> devolvia trio ✓ · scorecard ✓ · RUNBOOK ✓ · visual-comparison ✓ · proto-baseline ✓ ·
> 13/13 UC citados por teste — e **`e2e (Browser) ✗`**. Os 13 UCs acima provam o
> comportamento no **servidor**; nenhum deles prova o que a tela **desenha**.
>
> Fecha isso [`tests/Browser/Financeiro/ConciliacaoIndexTest.php`](../../../../../tests/Browser/Financeiro/ConciliacaoIndexTest.php)
> (Pest 4 Browser, Chromium real, auth-bridge). Ele **não duplica** assert de contrato:
> cobre chip de origem + `title`, KPI concordando com a tabela, cor computada do valor
> negativo × positivo, `match_score` chegando à UI como "match NN%", affordância por
> status (Confirmar/Ignorar/Reabrir) e axe CRITICAL. Só um caso cita UC (`UC-FCC-10`,
> na metade RENDER); os demais guardam Goals/UX Targets do charter que não têm UC —
> pôr id onde o caso não exerce o critério seria citação por presença.

**Sem veredito ainda, e isso é deliberado.** O step nasce **advisory**
(`continue-on-error: true` em [`visual-regression.yml`](../../../../../.github/workflows/visual-regression.yml),
ADR 0261/0275): o arquivo não pôde ser executado antes do PR — Pest Browser é CI/CT-100
only — e o job já é required. Nenhum `Status:` acima foi alterado por causa dele: quem
carimba veredito é o manifesto G-7, e o `visual-regression` **não emite JUnit**, logo esse
arquivo não alimenta o manifesto por construção.

**Resíduo declarado (o que continua sem prova no render):**

- a metade **"Banco"** do `UC-FCC-10`. A origem API exige `fin_contas_bancarias` + `accounts`
  (FK NOT NULL) — 3 tabelas de fixture num teste que não pode ser rodado local. Ficou fora
  de propósito: E2E frágil ensina o time a ignorar vermelho. O chip "Banco" segue provado
  só no servidor (`ConciliacaoLeExtratoApiTest`).
- **"cabe em 1280 sem scroll horizontal"** (UX Target do charter): probe de `scrollWidth`
  não foi escrita porque não dá pra calibrá-la sem executar.
- **escrita**: nada clica em Confirmar/Ignorar/Reabrir. A tela mexe em DINHEIRO
  (REGRA MESTRE) — o arquivo é read-only sobre o render.

---

## Backlog declarado (prosa honesta, ainda sem UC — não tem teste que cite)

> ✅ **Fechados em 2026-08-02** (ficam registrados, não apagados): (a) a fixture do
> `AuditReabrirTest` com `titulo_id = 12345` — virou título real, e o `UC-FCC-06` saiu de
> `1 failed` pra `5/0/0` na lane; (b) a saída da quarentena — **não** exigiu "job com banco
> próprio", porque o motivo do bucket era falso (ver bloco no topo); (c) a atribuição de UC
> via título de `it()` nos 13 UCs.

- `[BACKLOG]` Os Non-Goals do charter (❌ editar linha · ❌ conciliação N:N · ❌ desfazer
  conciliação confirmada · ❌ export) ainda não têm Pest GUARD. Charter manda virar guarda;
  quem preenche Non-Goal é [W].

- 2026-12-09 · [W+C] revalidado (bump `last_run`): a barra de abas do Financeiro saiu da linha do título
  para uma linha própria (`FinanceiroAbas` no `below` do PageHeader, PR #12170), com as abas que cabem
  no espaço e o resto no `⋯`. Só o chrome do header mudou — botões, filtros, dados e cálculo intocados;
  nenhum UC desta tela fala da barra de abas, então nenhum muda de status.

- 2026-12-24 · [CC] US-FIN-099: funções novas, desligadas por empresa. Com elas desligadas a tela não muda.
- 2026-12-25 · [CC] revalidado: a navegação de páginas do extrato passou para o componente de linha do sistema, sem mudar texto nem ação.

## UC-FCC-27 — Extrato grande: páginas e busca
Status: 🧪 (`Modules/Financeiro/Tests/Feature/RotinasDeIntegracaoContratoTest.php`)
Dado mais de 200 linhas no período · Quando a pessoa avança a página ou busca por texto ou valor · Então nenhuma linha se repete nem some, e a busca acha também a mais antiga.
