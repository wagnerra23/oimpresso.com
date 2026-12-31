---
id: resources-js-pages-produto-bulk-edit-casos
casos: Edição em massa · POST /products/bulk-edit → POST /products/bulk-update
irmaos: BulkEdit.charter.md (lei)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: editar N produtos de uma vez é a operação com maior raio de dano do catálogo — um erro silencioso aqui multiplica por N, e não há desfazer.
owner: wagner
last_run: "2026-12-30"
last_run_ci: "Revalidação de 2026-12-23, com o #13276 no main: no CT 100, no tenant 98, passaram os 284 testes de servidor do cadastro, dos vínculos, dos limites, da origem e da edição em massa (commit d45256b0bd, mesmo código desta tela e do ProductController), sem nenhum pulado; na tela, os 511 testes de tests/js/produto-*. O CI deste PR é a prova que vale. Antes: PR de 2026-12-22 (tela Blade: UC-PBULK-10 e UC-PBULK-11): no CT 100 os 8 testes do ProdutoBulkEditBladePrecoTest passaram, 5 deles vermelhos antes da correção. O CI deste PR é a prova que vale."
---

# Casos de Uso & Aceite — Edição em massa de produtos

> **Âncora:** `CU-PROD-06` (importação Excel + **bulk-edit** + mass-ops) e `CU-PROD-10` `[T0]`
> (multi-tenant) do [SDD §6.1](../../../../memory/requisitos/Produto/SDD-tela-cadastro-produto-v1.0.md),
> cruzados com o **contrato de paridade Delphi**
> ([ANTI-REGRESSAO-cadastro-produto-legacy.md](../../../../memory/requisitos/Produto/ANTI-REGRESSAO-cadastro-produto-legacy.md),
> Office Comercial 2026.1.1.38 — `AR-PROD-006/007/008` `[V0]`) e com a **Blade que define o payload
> real** (`resources/views/product/bulk-edit.blade.php` + `partials/bulk_edit_variation_row.blade.php`).
> Os UCs derivam do **contrato**, **nunca** do `BulkEdit.tsx` — teste derivado do código é
> tautológico e trava o desvio em vez de pegá-lo (`proibicoes.md` §5, 2026-06-05).
>
> **Como este arquivo nasceu:** agent `sdd-from-source` ([ADR 0351](../../../../memory/decisions/0351-sdd-from-source.md)),
> triangulando as **3 fontes** — React (`BulkEdit.tsx` → `ProductController@bulkEdit`, branch
> `X-Inertia`) + Blade (o **outro branch do mesmo método**, `view('product.bulk-edit')`) + Delphi
> (âncoras `AR-PROD-*`). Fecha `trio:missing-casos:Produto/BulkEdit.tsx` — era a **última** tela do
> módulo Produto sem `casos.md`.
>
> **Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC (veredito pendente) ·
> ⬜ não verificado · ❌ quebrou · 🔶 decisão [W].

---

## ⚠️ Três fatos medidos que emolduram TODOS os casos abaixo

Sem eles, este arquivo soaria mais forte do que a realidade. Medidos em 2026-07-26, sha `6cd0fbc4f2`:

| # | Fato | Como re-medir |
|---|---|---|
| **1** | **A tela que abre é a da empresa.** Com a chave `useV2ProdutoCadastro` ligada, a lista abre esta tela React por visita Inertia, e a página inteira também a serve; desligada, a lista manda formulário comum e abre a Blade, como sempre (UC-PBULK-14, 2026-12-25). `?classico=1` abre a Blade. Só o botão da lista **Blade** depende de `enable_product_bulk_edit` (`false`). | `grep -n "abrirEdicaoEmMassa" -r resources/js/Pages/Produto` · `grep -n "abreCadastroReact" app/Http/Controllers/ProductController.php` |
| **2** | ~~**O botão Salvar da tela React aponta pra uma rota que não existe.**~~ **FECHADO em 2026-09-21** — o `.tsx` foi repontado pro writer real. Era: `BulkEdit.tsx` fazia `post('/products/mass-update')`, **0** ocorrências em `routes/`. O writer real é `POST /products/bulk-update` → `ProductController@bulkUpdate` (`routes/web.php:443 (verificado@d4afe95)`). ⚖️ **DECIDIDO [W] 2026-07-27: repontar a tela** (não criar alias). O charter §Goals e o RUNBOOK §3.2 já declaram a rota certa; **a linha do `.tsx` foi aplicada em 2026-09-21** — destravada pelo [#7523](https://github.com/wagnerra23/oimpresso.com/pull/7523), que entregou o `UC-PBULK-05` (o writer passou a derivar a chave ausente, então o reponte deixou de ser órfão). O fato **1** segue valendo: a flag continua `false`. | `grep -rn "mass-update" routes/ resources/js/Pages/Produto/ memory/requisitos/Produto/` |
| **3** | **As telas React do Produto seguem inalcançáveis em prod** (sidebar usa `<a href>` puro, sem `X-Inertia` → cai no Blade). | mesmo enquadramento dos irmãos `Edit`/`Show`/`Index` |

**Consequência para o veredito:** vermelho aqui é **bloqueador de migração** (gate MWART F5,
[ADR 0104](../../../../memory/decisions/0104-processo-mwart-canonico-unico-caminho.md)) e **defeito
de endpoint vivo** — os endpoints `bulk-edit`/`bulk-update` respondem hoje pra qualquer um com
`product.update`, e a lista React leva o operador até a tela Blade (fato 1).

⚖️ **Força do veredito destes UC — `advisory`, não bloqueante.** Os testes rodam em
`PHP / Pest (Estoque · MySQL)` no PR (allowlist do [`estoque-pest.yml`](../../../../.github/workflows/estoque-pest.yml))
e no fullsuite nightly do CT 100 (`phpunit.xml` inclui `./tests/Feature` recursivamente +
`scripts/tests/shards-plan.mjs` enumera o diretório), mas essa lane **não consta** em
[`governance/required-checks-baseline.json`](../../../../governance/required-checks-baseline.json).
Ou seja: **reprovação aqui é visível e não bloqueia merge.**

---

## Rastreabilidade

| UC | Caso de uso | Prio | Contrato | Teste | Status |
|----|-------------|------|----------|-------|--------|
| UC-PBULK-01 | A matriz entrega o preço de venda corrente da variação | must `[V0]` | Blade `bulk_edit_variation_row` + `AR-PROD-008` | `ProdutoBulkEditContratoTest` | 🧪 (era ⨯ **confirmado** na lane; corrigido 2026-07-27 — veredito deste PR) |
| UC-PBULK-02 | Produto de outro business não entra na matriz | must `[T0]` | `CU-PROD-06`.4 + `CU-PROD-10` + RUNBOOK §1 | `ProdutoBulkEditContratoTest` | 🧪 (verde esperado) |
| UC-PBULK-03 | Tabela de preço de outro business não grava row no `bulk-update` | must `[T0][V0]` | `CU-PROD-10`.1 + precedente `UC-PTAB-04` | `ProdutoBulkEditContratoTest` | 🧪 (era ⨯ **confirmado** Tier 0; guard aplicado 2026-07-27 — veredito deste PR) |
| UC-PBULK-04 | Lote com produto alheio não persiste nada (rollback total) | must `[T0]` | `CU-PROD-06`.4 | `ProdutoBulkEditContratoTest` | 🧪 (verde esperado) |
| UC-PBULK-05 | O payload que a tela React edita persiste sem zerar o resto | must `[V0]` | charter §Goals + Blade (payload real) | `ProdutoBulkEditContratoTest` | 🧪 (vermelho **esperado** — predição) |
| UC-PBULK-06 | Preço em pt-BR (`"1.234,56"`) persiste 1234.56 — sem inflar | must `[V0]` | `CU-PROD-06`.3 + `AR-PROD-006/008` + REGRA MESTRE | `ProdutoBulkEditContratoTest` | 🧪 (verde esperado) |
| UC-PBULK-07 | O lote recusa vínculo com cadastro de outra empresa e nada grava | must `[T0]` `[V0]` | ADR 0093 · `CU-PROD-10`.1 · `CU-PROD-06`.4 | `ProdutoBulkEditRecusaTest` | 🧪 passou no CT 100 em 2026-12-22; aguarda a lane |
| UC-PBULK-09 | Só o preço que a pessoa mexeu muda; salvar sem mexer não altera nada | must `[V0]` | REGRA MESTRE de valor · `AR-PROD-007` | `ProdutoBulkEditPrecoTest` · `produto-edicao-em-massa-preco.test.tsx` | 🧪 passou no CT 100 em 2026-12-22; aguarda a lane |
| UC-PBULK-10 | Na tela Blade, salvar sem mexer mantém as quatro casas do preço | must `[V0]` | REGRA MESTRE de valor | `ProdutoBulkEditBladePrecoTest` | 🧪 passou no CT 100 em 2026-12-22; aguarda a lane |
| UC-PBULK-11 | Na tela Blade, tabela sem preço continua sem preço | must `[V0]` | REGRA MESTRE de valor · `UC-PTAB-01` | `ProdutoBulkEditBladePrecoTest` | 🧪 passou no CT 100 em 2026-12-22; aguarda a lane |
| UC-PBULK-12 | Abrir e salvar sem mexer não muda nenhuma coluna do produto | must `[V0]` | REGRA MESTRE de valor | `EdicaoEmMassaNadaMudaTest` · `produto-edicao-em-massa-preco.test.tsx` | 🧪 |
| UC-PBULK-13 | Os cinco preços e a tabela de preço: muda o mexido e o que sai dele | must `[V0]` | `AR-PROD-007` · Blade | `EdicaoEmMassaNadaMudaTest` · `produto-edicao-em-massa-preco.test.tsx` | 🧪 |
| UC-PBULK-14 | A chave da empresa decide a tela | must | ADR 0104 | `EdicaoEmMassaNadaMudaTest` · `produto-navegacao.test.ts` | 🧪 |
| UC-PBULK-15 | O lote recusado volta para a tela com o que foi digitado | must | `CU-PROD-06`.4 | `EdicaoEmMassaNadaMudaTest` · `produto-edicao-em-massa-preco.test.tsx` | 🧪 |
| UC-PBULK-16 | O local que a tela não lista fica no produto | must | Editar (`ProductController@update`) | `EdicaoEmMassaNadaMudaTest` | 🧪 |
| UC-PBULK-17 | Acrescentar produto à lista aberta | should `[T0]` | Blade `#search_product` | `EdicaoEmMassaNadaMudaTest` | 🧪 |
| UC-PBULK-18 | O que outra pessoa mudou com a tela aberta fica | must `[V0]` | conferência de 2026-12-25 | `EdicaoEmMassaNadaMudaTest` | 🧪 |
| UC-PBULK-08 | O lote recusa preço negativo e nada grava | must `[V0]` | REGRA MESTRE de valor · `CU-PROD-06`.3 | `ProdutoBulkEditRecusaTest` | 🧪 passou no CT 100 em 2026-12-22; aguarda a lane |

> 🧪 **e não ✅/❌**: eu não rodo teste (CT 100 · [ADR 0062](../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md)).
> "Vermelho esperado" é **predição** derivada de leitura + varredura contada — o veredito é da lane
> (G-7 · `proibicoes.md` §5 2026-07-15).

---

## UC-PBULK-01 · A matriz entrega o preço de venda corrente da variação · `must` `[V0]`

- **Persona:** Larissa / ROTA LIVRE — seleciona 12 peças da grade e abre a edição em massa pra
  reajustar preço. Se a coluna "venda" abre com um número que não é o preço do produto, ela
  reajusta em cima de dado errado — e confirma para os 12 de uma vez.
- **Aceite:** *Dado* uma variação com preço de venda gravado (líquido `233,11` / com imposto `256,42`)
  · *Quando* o `POST /products/bulk-edit` monta a matriz (`X-Inertia`) · *Então* algum campo daquela
  variação no payload carrega o **preço de venda corrente** — não zero.
- **Teste:** [`ProdutoBulkEditContratoTest`](../../../../tests/Feature/Produto/ProdutoBulkEditContratoTest.php)
  — `UC-PBULK-01 · a matriz entrega o preço de venda corrente da variação`.
- **Contrato:** a Blade renderiza os **dois** campos de venda com o valor do banco
  (`Form::text(...[default_sell_price], @num_format($variation->default_sell_price))` e
  `...[sell_price_inc_tax], @num_format($variation->sell_price_inc_tax)`); o Delphi destaca o
  **R$ Valor** como campo editável do cabeçalho (`AR-PROD-008` `[V0]`).
- **✅ CORRIGIDO em 2026-07-27** (decisão [W]: `sell_price_inc_tax`, preservando a intenção do nome
  quebrado e a paridade com a coluna "venda (inc)" do Blade). Os 4 sites leem a coluna real;
  `grep -rn "default_sell_price_inc_tax" app/` = **0**. O `UC-PBULK-01` era ⨯ na lane
  ([run 30264246760](https://github.com/wagnerra23/oimpresso.com/actions/runs/30264246760)) com
  *"Nenhum campo da variação carrega o preço de venda corrente (233.11 nem 256.42)"* — o veredito
  novo é da lane deste PR. O texto abaixo fica como **registro do achado**, não do estado atual.
- **Regressão que defende (o achado):** o branch Inertia montava
  `'defaultSellPrice' => (float) ($v->default_sell_price_inc_tax ?? 0)` — e
  **`default_sell_price_inc_tax` não é coluna de `variations`** (o schema tem `default_sell_price` e
  `sell_price_inc_tax`; varredura contada em `database/`: **0** referências ao nome). Sem coluna e
  sem accessor no `App\Variation` (sem `$appends`, sem `get…Attribute`), o Eloquent devolve `null` →
  `?? 0` → **toda variação chega à tela com preço de venda `0`**. O mesmo literal aparece em **4
  sites** (`ProductController@show :841` · `@addSellingPrices :2043` · `@bulkEdit :2452` ·
  `ProdutoUnificadoController :113`) — é defeito de módulo, não desta tela.
  > 🔧 **Corrige uma leitura anterior:** o `Show.casos.md` (§UC-PSHOW-04) e o SDD §CU-PROD-14
  > descreveram esse campo como *"venda **com imposto**"*, assumindo que a coluna existisse. Não
  > existe — o valor é sempre `0`. A pendência "qual base usar (exc/inc)" **continua sendo decisão
  > [W]**; o que muda é que hoje não é nenhuma das duas.
  >
  > Por isso o assert aceita **qualquer uma das duas bases**: escolher `233,11` *ou* `256,42` seria
  > escolher o remédio antes do diagnóstico (`proibicoes.md` §5, 2026-07-15).
- **Status: 🧪** — vermelho **esperado** (predição; veredito da lane).

---

## UC-PBULK-02 · Produto de outro business não entra na matriz · `must` `[T0]`

- **Persona:** qualquer tenant. A matriz é a lista do que o `bulk-update` vai gravar — se um produto
  alheio entra aqui, o passo seguinte escreve nele.
- **Aceite:** *Dado* `selected_products = "<meu_id>,<id_de_outro_business>"` · *Quando* a matriz é
  montada · *Então* o payload traz **o meu** (pré-condição) e **não** traz o alheio.
- **Teste:** [`ProdutoBulkEditContratoTest`](../../../../tests/Feature/Produto/ProdutoBulkEditContratoTest.php)
  — `UC-PBULK-02 · produto de outro business não entra na matriz (multi-tenant Tier 0)`.
- **Contrato:** `CU-PROD-06` item 4 `[T0]` (*"Bulk valida `business_id` de **cada** ID antes de
  aplicar"*) + `CU-PROD-10` + [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)
  + RUNBOOK §1 (*"`business_id` isola: produtos cross-tenant não aparecem"*) + charter §Goals.
- **Regressão que defende:** é literalmente o `it('Controller cross-tenant não inclui produtos
  biz=99')` que o `BulkEdit.charter.md` §Pest GUARD promete — e que **nunca existiu** (varredura
  contada nos 2 testes Wave2 da tela: 0 ocorrências). Os dois só fazem `grep` de string no fonte
  (*"contém `Inertia::render('Produto/BulkEdit'`"*), mesmo padrão que o `TabelaPrecoContratoTest`
  desmentiu no SellingPrices. O guard real existe no código (`Product::where('business_id', …)
  ->whereIn('id', …)`); este UC o **trava** contra refactor.
  > ⚠️ **Nota honesta de comportamento:** o ID alheio é **silenciosamente descartado**, não gera 404.
  > Isolamento não vaza; o contrato "cross-tenant → 404" do `CU-PROD-10`.2 continua falso nos POSTs
  > (mesma pendência já aberta em `SellingPrices.casos.md`). Não invento veredito novo aqui.
- **Status: 🧪** — verde esperado (o UC **trava** o invariante; não é achado).

---

## UC-PBULK-03 · Tabela de preço de outro business não grava row no `bulk-update` · `must` `[T0][V0]`

- **Persona:** qualquer tenant. É o eixo *tabela* do cross-tenant (o UC-PBULK-02 é o eixo *produto*).
- **Aceite:** *Dado* um lote com `group_prices[<tabela_do_outro_business>] = "99,00"` na minha
  variação · *Quando* o `POST /products/bulk-update` roda · *Então* a linha da **minha** tabela
  persiste (pré-condição: o laço rodou) e **nenhuma** linha é criada para a tabela alheia.
- **Teste:** [`ProdutoBulkEditContratoTest`](../../../../tests/Feature/Produto/ProdutoBulkEditContratoTest.php)
  — `UC-PBULK-03 · tabela de preço de outro business não grava row no bulk-update (Tier 0)`.
- **Contrato:** `CU-PROD-10` item 1 `[must][T0]` — e o próprio texto do CU já avisa: *"o próximo
  model pendurado em `Product` nasce com o mesmo buraco"*.
- **Regressão que defende (o achado):** é o **mesmo defeito** que o `UC-PTAB-04` provou vermelho em
  CI ([#4300](https://github.com/wagnerra23/oimpresso.com/pull/4300)) — `price_group_id` vindo **cru
  da chave do array do request**, num model (`VariationGroupPrice`) que **não tem global scope**
  (`$guarded = ['id']`) e cuja FK só exige que o grupo **exista**, não que seja seu. Lá o fix foi o
  guard `$allowedPriceGroupIds` (resolvido antes do laço + `skip` + `Log::warning`); aqui
  `bulkUpdate` fazia `VariationGroupPrice::updateOrCreate(['price_group_id' => $k, …])` **sem guard
  nenhum**. Uma tela foi corrigida, a irmã não — é exatamente a assimetria que o CU previu.
- **✅ CORRIGIDO em 2026-07-27** — a predição bateu: o `UC-PBULK-03` reprovou na lane real
  ([run 30264246760](https://github.com/wagnerra23/oimpresso.com/actions/runs/30264246760)) com
  *"Gravou preço da MINHA variação numa tabela de preço de OUTRO business (price_group_id 2)"*,
  e a falha foi no **segundo** assert (`:311`) — a **pré-condição anti-vácuo passou**, provando que
  o laço de `group_prices` rodou de verdade. Não foi verde-por-não-execução. Fix: guard
  `$allowedPriceGroupIds` resolvido antes do laço + `continue` + `Log::warning`, **idêntico** ao
  `saveSellingPrices` ([#4300](https://github.com/wagnerra23/oimpresso.com/pull/4300)).
- **Status: 🧪 → veredito da lane deste PR** (era vermelho **confirmado**, não mais predição).

---

## UC-PBULK-04 · Lote com produto alheio não persiste nada (rollback total) · `must` `[T0]`

- **Persona:** Larissa. Ela seleciona 12 produtos; se um deles for inválido, o pior desfecho é
  **meia-edição gravada** — parte do catálogo alterada + mensagem genérica de erro, sem saber o quê.
- **Aceite:** *Dado* que o mesmo lote só-com-produtos-meus **persiste** (fase 1, pré-condição) ·
  *Quando* submeto um lote misto (meu + de outro business) · *Então* nem a variação alheia é tocada,
  nem a minha metade fica meio-aplicada.
- **Teste:** [`ProdutoBulkEditContratoTest`](../../../../tests/Feature/Produto/ProdutoBulkEditContratoTest.php)
  — `UC-PBULK-04 · lote com produto de outro business não persiste nada (rollback total)`.
- **Contrato:** `CU-PROD-06` item 4 `[T0]` + [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Regressão que defende:** o `bulkUpdate` **não valida antes** — ele aplica dentro de uma
  transação e o `findOrFail` escopado só estoura no meio do laço; quem salva o dia é o
  `DB::rollBack()` do `catch` genérico. O contrato do CU (*"valida … antes de aplicar"*) é
  satisfeito **no resultado**, não no mecanismo. Este UC trava o resultado: se alguém trocar a
  transação por saves soltos (ou mover o `commit` pra dentro do laço), a meia-edição volta.
- **Status: 🧪** — verde esperado (trava de invariante).

---

## UC-PBULK-05 · O payload que a tela React edita persiste sem zerar o resto · `must` `[V0]`

- **Persona:** Larissa clica "Confirmar (12)". O charter promete que isso **atualiza os 12**.
- **Aceite:** *Dado* o payload **exato** do `useForm` de `BulkEdit.tsx` (só o preço mexido:
  `default_purchase_price` e `sell_price_inc_tax`, desde o UC-PBULK-09) · *Quando* o writer o recebe · *Então* (a) o custo
  editado persiste **e** (b) o custo **com imposto** não fica menor que o líquido (i.e. a chave
  ausente não virou zero).
- **Teste:** [`ProdutoBulkEditContratoTest`](../../../../tests/Feature/Produto/ProdutoBulkEditContratoTest.php)
  — `UC-PBULK-05 · o payload que a tela React edita persiste sem zerar o resto`.
- **Contrato:** `BulkEdit.charter.md` §Goals (*"Botão 'Atualizar {N} produtos'"* + *"Submit"*) + o
  payload real da Blade (5 campos numéricos por variação) + REGRA MESTRE (`proibicoes.md` Tier 0 —
  valor não muda em silêncio).
- **Regressão que defende (o achado):** o writer lê **5** chaves por variação
  (`default_purchase_price` · `dpp_inc_tax` · `profit_percent` · `default_sell_price` ·
  `sell_price_inc_tax`) **sem `??`**, e a tela React manda **2**. Ausência de chave vira
  `ErrorException` → engolida pelo `catch (\Exception)` genérico → `rollBack()` → o operador vê
  *"algo deu errado"* e **perde o lote inteiro**. É a mesma família do `UC-PEDIT-05/06/07`
  (`preparation_time_in_minutes` sem `??` no `update()`), agora no caminho de massa.
  A perna (b) existe porque o remédio óbvio (`?? 0`) trocaria um defeito **barulhento** por um
  **silencioso** — zerar `dpp_inc_tax`/`sell_price_inc_tax` de N produtos é exatamente o que a
  REGRA MESTRE proíbe. O assert é neutro quanto ao remédio: passa se o controller tolerar a ausência
  **preservando** o valor, ou se a tela passar a mandar os 5 campos.
- **Status: 🧪** — vermelho **esperado** (predição; veredito da lane).

---

## UC-PBULK-06 · Preço em pt-BR (`"1.234,56"`) persiste 1234.56 — sem inflar · `must` `[V0]`

- **Persona:** Larissa digita `1.234,56` (ou cola do Excel). O separador de milhar pt-BR não pode
  virar `123456`.
- **Aceite:** *Dado* o payload da Blade com `default_purchase_price = "1.234,56"` e
  `default_sell_price = "2.000,00"` · *Quando* o lote é gravado · *Então* o banco guarda `1234.56`
  e `2000.00`.
- **Teste:** [`ProdutoBulkEditContratoTest`](../../../../tests/Feature/Produto/ProdutoBulkEditContratoTest.php)
  — `UC-PBULK-06 · preço em pt-BR ("1.234,56") persiste 1234.56 — sem inflar (V0)`.
- **Contrato:** `CU-PROD-06` item 3 `[V0]` (*"passa pelo mesmo guard `num_uf`"*) + `AR-PROD-006`
  (precisão do custo) / `AR-PROD-008` (parser pt-BR sem inflar ×100) + REGRA MESTRE
  (`proibicoes.md` Tier 0 — origem: incidente 2026-06-05, `num_uf` strippando o ponto decimal e
  inflando venda ~×100k em biz=4).
- **Regressão que defende:** o `bulkUpdate` **aplica** `num_uf` nos 5 campos hoje — e é a única
  coisa entre o texto formatado da tela e a coluna `decimal(22,4)`. Nenhum teste cobria esse
  caminho: a edição em massa é justamente onde um erro de parsing se multiplica por N produtos.
  Primo do guard que `ProductUtil::fixVariationStockMisMatch` ganhou em
  [#4636](https://github.com/wagnerra23/oimpresso.com/pull/4636) — **mesmo remédio (`num_uf`), eixo
  diferente** (lá estoque, aqui valor) e **caminho de código diferente**: este UC **não** prova
  aquele, e vice-versa.
  > 🔍 **Por que a US daquele fix não é citada por id aqui:** o
  > [`requisitos-status.mjs`](../../../../scripts/governance/requisitos-status.mjs) mede "US entregue
  > sem contrato" por **substring** (`casos.src.includes(us.id)`) — bastaria escrever o id nesta
  > frase pra a lacuna sumir do painel **sem** nenhum UC provar o que foi entregue. Seria fechar a
  > régua em vez do buraco. A lacuna daquela US é real e está descrita na devolutiva/session log.
- **Status: 🧪** — verde esperado (trava de invariante `[V0]`).

---

## UC-PBULK-07 · O lote recusa vínculo com cadastro de outra empresa · `must` `[T0]` `[V0]`

- **Aceite:** *Dado* um lote com dois produtos meus · *Quando* um deles vem com categoria, subcategoria,
  marca, imposto ou local de outra empresa · *Então* nenhum dos dois grava, e a lista abre com o nome do
  produto e o que está errado. *Quando* o cadastro é da própria empresa · *Então* os dois gravam.
- **Vínculo antigo:** marca, categoria ou local de outra empresa que já estava no produto e não mudou não
  trava o lote, como no Editar. O **imposto** é a exceção: ele entra na conta do preço com imposto, então
  é recusado mesmo quando já estava gravado, até a pessoa escolher um da empresa.
- **Teste:** [`ProdutoBulkEditRecusaTest`](../../../../tests/Feature/Produto/ProdutoBulkEditRecusaTest.php).
- **Medido antes da correção (CT 100, 2026-12-22):** os cinco vínculos eram gravados, e o preço com imposto
  saía da alíquota da outra empresa.
- **Status: 🧪** — passou no CT 100; aguarda a lane.

---

## UC-PBULK-08 · O lote recusa preço negativo · `must` `[V0]`

- **Aceite:** *Dado* um lote com dois produtos · *Quando* um preço de compra, de venda (sem ou com imposto)
  ou de tabela de preço vem negativo · *Então* nada do lote grava. Preço zero e lucro negativo continuam
  aceitos.
- **Teste:** [`ProdutoBulkEditRecusaTest`](../../../../tests/Feature/Produto/ProdutoBulkEditRecusaTest.php).
- **Medido antes da correção (CT 100, 2026-12-22):** `-5,00` e `-1,00` eram gravados.
- **Status: 🧪** — passou no CT 100; aguarda a lane.

---

## UC-PBULK-09 · Só o preço que a pessoa mexeu muda · `must` `[V0]`

- **Aceite:** *Dado* produtos com compra, margem e venda gravadas · *Quando* a pessoa salva sem mexer em preço,
  uma ou mais vezes, ou muda só a marca · *Então* compra, margem, venda e tabela de preço ficam iguais, até a
  quarta casa decimal.
- **Mudar a venda** (com imposto): refaz a venda sem imposto e a margem; a compra fica.
- **Mudar a compra** (sem imposto): refaz a compra com imposto e a margem; a venda fica.
- **Mudar só o imposto:** os preços sem imposto e a margem ficam; os com imposto são refeitos. A tela mostra a
  venda nova antes de salvar.
- **Envio:** a tela manda só o campo mexido. Preço ausente no envio fica como está.
- **Teste:** [`ProdutoBulkEditPrecoTest`](../../../../tests/Feature/Produto/ProdutoBulkEditPrecoTest.php) (banco) e
  [`produto-edicao-em-massa-preco.test.tsx`](../../../../tests/js/produto-edicao-em-massa-preco.test.tsx) (o envio da tela).
- **Medido antes da correção (CT 100, 2026-12-22):** com imposto de 10%, venda de 20 (22 com imposto) virava 22
  (24,20) ao salvar sem mexer, e 24,20 (26,62) na segunda vez. A tela mostrava o preço com imposto e o devolvia
  como preço sem imposto.
- **Status: 🧪** — passou no CT 100; aguarda a lane.

---

## UC-PBULK-10 · Na tela Blade, salvar sem mexer mantém as quatro casas · `must` `[V0]`

- **Aceite:** *Dado* preços gravados com quatro casas, que a tela mostra com duas · *Quando* a pessoa salva sem
  mexer, uma ou mais vezes · *Então* tudo fica como estava, inclusive o preço da tabela de preço. Campo que volta
  igual ao mostrado não foi mexido; um centavo de diferença já é mudança e fica gravado.
- **Teste:** [`ProdutoBulkEditBladePrecoTest`](../../../../tests/Feature/Produto/ProdutoBulkEditBladePrecoTest.php),
  que abre a tela e devolve o formulário como o navegador.
- **Medido antes da correção (CT 100, 2026-12-22):** 33,3333 virava 33,33 e 36,6666 virava 36,67.
- **Status: 🧪** — passou no CT 100; aguarda a lane.

---

## UC-PBULK-11 · Na tela Blade, tabela sem preço continua sem preço · `must` `[V0]`

- **Aceite:** *Dado* um produto sem preço numa tabela de preço, que a tela mostra como 0 · *Quando* o lote é salvo
  com 0 ou vazio nesse campo · *Então* nenhum preço é criado e a venda por essa tabela segue usando o preço normal.
  Preço digitado é gravado. Preço que já existe pode mudar, inclusive para zero.
- **Teste:** [`ProdutoBulkEditBladePrecoTest`](../../../../tests/Feature/Produto/ProdutoBulkEditBladePrecoTest.php).
- **Medido antes da correção (CT 100, 2026-12-22):** salvar sem mexer gravava `0,0000`, e `getVariationGroupPrice`
  passava a devolver esse zero para o PDV.
- **Status: 🧪** — passou no CT 100; aguarda a lane.

---

## UC-PBULK-12 · Abrir e salvar sem mexer não muda nenhuma coluna · `must` `[V0]`

- **Aceite:** *Dado* um lote com produto simples, com variação e kit, todos com os campos cheios, preços de quatro casas, preço em tabela
  (em dinheiro e em percentual), estoque e um local desativado · *Quando* abro a edição em massa e salvo sem mexer, duas vezes · *Então*
  nenhuma coluna de `products`, `variations`, `product_variations`, `product_locations`, `product_racks`, `variation_group_prices` e
  `variation_location_details` muda. Vale para esta tela e para a Blade.
- **Trocar a categoria** tira a subcategoria, que é da outra; voltar à de antes traz a subcategoria de volta. Marca, categoria ou imposto que já
  saiu da lista aparece como "Cadastro atual, fora da lista" e fica como está.
- **Teste:** [`EdicaoEmMassaNadaMudaTest`](../../../../tests/Feature/Produto/EdicaoEmMassaNadaMudaTest.php) e
  [`produto-edicao-em-massa-preco.test.tsx`](../../../../tests/js/produto-edicao-em-massa-preco.test.tsx).
- **Status: 🧪**

---

## UC-PBULK-13 · Os cinco preços e a tabela de preço · `must` `[V0]`

- **Aceite:** *Quando* mudo um preço · *Então* só ele e os que saem dele mudam, na tela e no banco:
  - compra com imposto: refaz a compra sem imposto e o lucro; a venda fica;
  - lucro (%): refaz as duas vendas; a compra fica;
  - venda sem imposto: refaz a com imposto e o lucro; a compra fica;
  - preço numa tabela: muda só ele, e tabela em percentual continua em percentual. Tabela sem preço aparece vazia, não zero.
- O último preço de venda mexido é o que vale. Lucro abaixo de −100% daria venda negativa, e o lote recusa.
- **Teste:** [`EdicaoEmMassaNadaMudaTest`](../../../../tests/Feature/Produto/EdicaoEmMassaNadaMudaTest.php), com a conta à mão no comentário, e
  [`produto-edicao-em-massa-preco.test.tsx`](../../../../tests/js/produto-edicao-em-massa-preco.test.tsx).
- **Status: 🧪**

---

## UC-PBULK-14 · A chave da empresa decide a tela · `must`

- **Aceite:** *Dado* a chave do cadastro (`useV2ProdutoCadastro`) desligada, ou ligada só em outra empresa · *Então* a edição em massa abre a Blade,
  como antes. *Dado* a chave ligada · *Então* abre esta tela, pela lista ou em página inteira; `?classico=1` abre a Blade. Recarregar a página volta
  para a lista, porque a seleção vai no envio.
- **Teste:** [`EdicaoEmMassaNadaMudaTest`](../../../../tests/Feature/Produto/EdicaoEmMassaNadaMudaTest.php) e
  [`produto-navegacao.test.ts`](../../../../tests/js/produto-navegacao.test.ts).
- **Status: 🧪**

---

## UC-PBULK-15 · O lote recusado volta para a tela com o que foi digitado · `must`

- **Aceite:** *Dado* um lote com um erro (preço negativo, cadastro de outra empresa) · *Quando* salvo por esta tela · *Então* nada grava, a tela continua
  aberta com o motivo e com o que digitei. Na Blade a recusa volta para a lista, como sempre.
- **Teste:** [`EdicaoEmMassaNadaMudaTest`](../../../../tests/Feature/Produto/EdicaoEmMassaNadaMudaTest.php) e
  [`produto-edicao-em-massa-preco.test.tsx`](../../../../tests/js/produto-edicao-em-massa-preco.test.tsx).
- **Status: 🧪**

---

## UC-PBULK-16 · O local que a tela não lista fica no produto · `must`

- **Aceite:** *Dado* um produto num local ativo e em outro desativado, ou que a pessoa não tem permissão de ver · *Quando* desmarco o que a tela mostra e
  salvo · *Então* o outro continua no produto.
- **Medido antes da correção (2026-12-25):** salvar sem mexer pela Blade tirava o local desativado.
- **Teste:** [`EdicaoEmMassaNadaMudaTest`](../../../../tests/Feature/Produto/EdicaoEmMassaNadaMudaTest.php).
- **Status: 🧪**

---

## UC-PBULK-17 · Acrescentar produto à lista aberta · `should` `[T0]`

- **Aceite:** *Dado* a edição em massa aberta · *Quando* busco um produto por nome ou SKU e escolho · *Então* ele entra no fim da lista com os mesmos dados,
  sem perder o que já digitei. Produto de outra empresa não entra.
- **Teste:** [`EdicaoEmMassaNadaMudaTest`](../../../../tests/Feature/Produto/EdicaoEmMassaNadaMudaTest.php).
- **Status: 🧪**

---

## UC-PBULK-18 · O que outra pessoa mudou com a tela aberta fica · `must` `[V0]`

- **Aceite:** *Dado* que Ana abriu dois produtos e Bia, depois disso, mudou a categoria, a marca, o imposto e os locais deles · *Quando* Ana muda um preço
  num só e salva · *Então* tudo o que Bia mudou continua nos dois, o preço de Ana é calculado com o imposto de agora e o outro produto não muda nada.
- **Envio:** vai só o produto mexido, e dele só o campo mexido. Local vai como marcado ou desmarcado, e não a lista inteira. Categoria e subcategoria vão
  juntas. Trocar só o imposto refaz o preço com imposto de todas as variações. A tela aberta antes desta mudança, que manda o produto inteiro, continua aceita.
- **As duas mexeram no mesmo campo:** vale quem salvou por último.
- **Medido antes da correção (2026-12-25):** os dois produtos voltavam à categoria e ao imposto antigos e perdiam o local novo, inclusive o que Ana não tocou.
- **Teste:** [`EdicaoEmMassaNadaMudaTest`](../../../../tests/Feature/Produto/EdicaoEmMassaNadaMudaTest.php), com a conta à mão no comentário, e
  [`produto-edicao-em-massa-preco.test.tsx`](../../../../tests/js/produto-edicao-em-massa-preco.test.tsx).
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

> Regra G-2: UC declarado sem teste citando o id = **órfão** = violação no `casos-gate` (e trava o
> merge de quem for atendê-lo). Contrato em **1 fonte só** ou achado sem âncora fica aqui, como
> prosa visível.

- **[BACKLOG] `[V0]` Preço zero já gravado em tabela de preço** — a correção do UC-PBULK-11 não desfaz as linhas
  `0,0000` que a tela Blade criou antes, e ninguém mediu quantas existem. Conferir e limpar é decisão [W].
- **[BACKLOG] `[V0]` A tela Tabelas de preço também grava zero** — `add-selling-prices` (Blade) mostra 0 em tabela
  sem preço e o `saveSellingPrices` grava o que vier. Lido no código em 2026-12-22, não medido.
- ~~**[BACKLOG] O destino do submit da tela não existe**~~ — **DECIDIDO [W] 2026-07-27: repontar.**
  Era: `BulkEdit.tsx` postava em `/products/mass-update` (0× em `routes/`), com o charter §Goals e o
  RUNBOOK §3.2 declarando a mesma rota fantasma. [W] escolheu **repontar a tela** pro
  `/products/bulk-update` em vez de criar alias — alias abriria superfície de escrita nova numa
  feature que o upstream declara que vai depreciar. Os 3 artefatos foram corrigidos no mesmo PR
  (regra de precedência). **A linha do `.tsx` viaja junto com o `UC-PBULK-05`** — sozinha não
  entrega ganho e custa um contrato visreg pra tela `POST`-only (cálculo no bloco abaixo). A flag
  `enable_product_bulk_edit` segue **`false`**: repontar **não** religa a tela.

> 📐 **Por que a linha do `.tsx` não fechou sozinha — cálculo de 2026-07-27.**
> Repontar a rota **isoladamente não entrega nada**: com o destino certo, o `bulkUpdate` estoura
> em `dpp_inc_tax` na primeira variação (a tela manda **2** campos, o writer lê **5** sem `??`),
> o `catch` genérico engole e o lote reverte — é o `UC-PBULK-05`, **vermelho na lane**. O operador
> sairia de *"rota inexistente"* para *"algo deu errado"*: ganho funcional **zero**.
> E fechar sozinho **custa caro**: o `visual-regression` (required) cobra contrato visreg porque
> Page raiz tocada isolada vira `scope: targeted` (`reason: page-inertia`); a tela é **`POST`-only**
> (1 rota, `web.php:445 (verificado@9cddd08)`, **zero** GET) e o harness navega por GET — o baseline seria um redirect,
> o *verde vazio* que o próprio canário existe pra impedir.
> **Decisão: a linha viaja junto com o `UC-PBULK-05`.** Corrigir o payload toca
> `ProductController@bulkUpdate` → o diff vira `scope: global` → o gate **deixa de cobrar contrato**
> (provado rodando `classifyChanges` com os dois arquivos: `scope: global`). O obstáculo some
> sozinho no momento certo — antecipar só pagaria o custo sem colher o ganho.
> Tentativa registrada em [#4845](https://github.com/wagnerra23/oimpresso.com/pull/4845) (fechado).

- ~~**[BACKLOG] O que a tela React perdeu em relação à Blade legada**~~ — **FEITO em 2026-12-25**: buscar e acrescentar produto (UC-PBULK-17), compra
  com imposto, lucro e venda sem imposto, preço por tabela (UC-PBULK-13) e locais (UC-PBULK-16).
- **[BACKLOG] Custo/margem sem gate de permissão** — `AR-PROD-015` `[V0]`: no Delphi os campos
  **somem** para quem não pode ver custo. A matriz (React **e** Blade) mostra custo a qualquer um
  com `product.update`, sem consultar `view_purchase_price`. **1 fonte só** (Delphi) — a Blade desta
  tela também não gateia, então não há regressão de migração a provar; vira UC se [W] decidir que a
  paridade Delphi vale aqui (o `UC-PSHOW-01` já cobre o eixo ficha, onde a Blade gateia).
- **[BACKLOG] `403` sem `product.update`** — RUNBOOK §1 promete. O guard existe (`abort(403)` nos 3
  métodos). Vira UC quando houver fixture de usuário sem permissão que não dependa do papel do
  usuário seedado (hoje o seed de biz=1 é admin, então o caso não é exercitável sem montar user novo).
- ~~**[BACKLOG] `bulk-edit` sem `selected_products` devolve corpo vazio**~~ — **FEITO em 2026-12-25**: volta para a lista (UC-PBULK-14).
- **[BACKLOG] `enable_product_bulk_edit = false`** — esconde só o botão da lista Blade, com a nota upstream
  *"Will be depreciated in future"*; pela lista React a edição em massa abre (fato 1). Decisão [W]: trocar a
  Blade por esta tela, manter as duas, ou substituir pelo caminho `/unificado`.

---

## Refs

- Charter (lei): [`BulkEdit.charter.md`](BulkEdit.charter.md) — `v1`, `draft`, `last_validated: 2026-12-25`
- SDD (âncora dos CU): [`SDD-tela-cadastro-produto-v1.0.md`](../../../../memory/requisitos/Produto/SDD-tela-cadastro-produto-v1.0.md)
  §5.3 **F5** (fluxo import/bulk) + §6.1 `CU-PROD-06` / `CU-PROD-10`
- Paridade Delphi: [`ANTI-REGRESSAO-cadastro-produto-legacy.md`](../../../../memory/requisitos/Produto/ANTI-REGRESSAO-cadastro-produto-legacy.md)
  (`AR-PROD-006/007/008/015`)
- RUNBOOK: [`_telas/RUNBOOK-produto-bulk-edit.md`](../../../../memory/requisitos/Produto/_telas/RUNBOOK-produto-bulk-edit.md)
- Blade que define o payload: `resources/views/product/bulk-edit.blade.php` +
  `resources/views/product/partials/bulk_edit_variation_row.blade.php`
- Controller: `app/Http/Controllers/ProductController.php` — `bulkEdit()` (branch dual) e
  `bulkUpdate()` (writer). Re-localize com
  `grep -n "function bulkEdit\|function bulkUpdate" app/Http/Controllers/ProductController.php`
- Irmão que fechou o mesmo eixo Tier 0 primeiro: [`SellingPrices.casos.md`](SellingPrices.casos.md)
  (`UC-PTAB-04`, [#4300](https://github.com/wagnerra23/oimpresso.com/pull/4300))
- Gate: `scripts/casos-coverage-guard.mjs` (G-1/G-2/G-5/G-6/G-7 — [ADR 0264](../../../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md))
  · lane `PHP / Pest (Estoque · MySQL)` (**advisory** — fora do `required-checks-baseline.json`)

> 2026-12-30 · Quem não vê preço de compra, na empresa com `custo_so_para_quem_ve`: UC-EST-92 em [Movimentação](../Estoque/Movimentacao.casos.md).
