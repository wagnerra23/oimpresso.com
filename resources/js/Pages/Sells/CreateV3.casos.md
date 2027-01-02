---
id: resources-js-pages-sells-createv3-casos
casos: Venda V3 (preview de design) · /sells/create-v3
irmaos: CreateV3.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso E material de treino.
owner: luiz
last_run: "2027-01-02"
---

<!-- REVALIDAÇÃO 2026-12-28 (G-6): o orçamento reaberto soma e mostra o que a V3 não edita (UC-V457, novo) e a consulta do que já se perdeu (UC-V458, novo). Local, os Vitest da V3 e a lista de vendas passaram. Os outros UCs não mudam de texto; o UC-V389 vale na venda nova, e na reaberta o desconto gravado fica. -->

# Casos de Uso & Aceite — Venda V3 (preview)

> **Tela de PREVIEW, não de produção.** Dono: **[L] Luiz**. A venda real continua em `/pos/create`
> (`Sells/Create.tsx`), operada pela ROTA LIVRE — e essa tela **não pode ser alterada**
> (restrição de negócio [L] 2026-08-06). Lei da tela: [`CreateV3.charter.md`](CreateV3.charter.md).
>
> **Status:** ✅ passa (com prova no manifesto) · 🧪 em teste/prova parcial · ⬜ não verificado · ❌ quebrou.

> ℹ️ **`last_run` 2026-08-12 → 2026-08-25 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `CreateV3.tsx` foi **comentário de ponteiro de design**: a linha citava um
> caminho de protótipo que não existe mais no repo, e passou a citar o vivo (ou a declarar a
> ausência com data). Zero JSX, zero handler, zero prop, zero copy alterada — `git diff --numstat`
> do PR não tem uma linha sequer fora de comentário. **Nenhum UC desta tela foi reexecutado nem
> revalidado**; o bump é o que o campo significa na prática (*trio reconciliado com a tela nesta
> data*), não afirmação de re-run.

> ℹ️ **`last_run` 2026-08-25 → 2026-08-26 (G-6) — e este É re-run, ao contrário do de cima.**
> A nota anterior descreve o bump de 08-25 e segue valendo pra ele; esta descreve outro caso, pra
> ninguém herdar dali a leitura de que bump aqui é sempre cosmético. O que mudou na tela desta vez
> foi **comportamento**: o grid passou a renderizar a preferência de colunas (UC-V367/V368). A
> lista exata da lane [`sells-v3-dominio-gate.yml`](../../../../.github/workflows/sells-v3-dominio-gate.yml)
> — 7 arquivos, 104 testes — rodou verde nesta base, incluindo os 8 de `colunas-grid.test.tsx`.
> Os UCs seguem **🧪** e não ✅: o veredito é do manifesto do G-7, não do run.

> ℹ️ **`last_run` 2026-08-26 → 2026-08-27 (G-6) — também re-run, e com achado junto.**
> O fechamento passou a mostrar as parcelas geradas (UC-V369/V370), e escrever o resumo expôs um
> bug de data que já estava em produção: vencimento exibido **um dia antes** em qualquer fuso a
> oeste de Greenwich (o CI roda em UTC e nunca veria). A lista exata da lane — **8 arquivos,
> 110 testes** — rodou verde nesta base; contador antes→depois: 7/104 → 8/110.
---

## Como esta lista cresce

Um `UC-*` só existe honestamente quando **≥1 teste o cita** — é o G-2 do `casos-gate`, que é **required**.
Criar UC sem teste faria o contrato nascer órfão e **bloquearia o merge de quem viesse atendê-lo**.

Então o que ainda não tem teste fica como **prosa declarada** no formato `[BACKLOG]` (sem id):
visível pra quem for escrever o teste, sem gate que ela não possa cumprir. Cada item vira
`UC-V3xx` **no PR que trouxer o teste que o cita** — não antes.

**2026-08-07 (US-SELL-058):** os três primeiros foram promovidos junto com
[`SellsCreateV3ContratoTest.php`](../../../../tests/Feature/Sells/SellsCreateV3ContratoTest.php).
O resto segue backlog — de propósito: eles exigem sessão autenticada, permissão semeada ou
render, e nada disso foi escrito ainda.

⚠️ **`✅` não é "o teste passou" — é "o manifesto do G-7 provou".** A primeira redação daqui
dizia *"vira ✅ com run verde citado"*, e estava errada: o `casos-gate` (required) lê
`scripts/casos-test-results.json`, e `✅` sem entrada lá vira `status:unverified` e **derruba o
gate**. Run verde é insumo; o veredito é o manifesto, alimentado por
`node scripts/casos-results-collect.mjs` (merge per-UC) a partir do JUnit da lane.

---

## UC-V301 · A rota de leitura existe e é servida pelo controller do preview

**Status:** ✅ — verde na lane `Pest (Sells · MySQL)`, [run 31203571574](https://github.com/wagnerra23/oimpresso.com/actions/runs/31203571574) sobre `c0214c6` (`40 passed · 133 assertions`; o arquivo contribuiu `passed: 3 · failed: 0`), com o veredito no manifesto do G-7.

- **Dado** o roteador da aplicação carregado,
- **Quando** se procura a rota nomeada `sells.create-v3`,
- **Então** ela existe, responde em `sells/create-v3`, aceita `GET` e é servida por `SellsV3Controller@create`.

Prova: `tests/Feature/Sells/SellsCreateV3ContratoTest.php`. Oráculo é o **roteador em runtime**
(`Route::getRoutes()`), não `grep` no `routes/web.php` — ler o arquivo responde "o texto está lá",
não "a rota está registrada" ([§5](../../../../memory/proibicoes.md), 2026-07-17).

---

## UC-V302 · Nenhuma rota de escrita aponta pro controller do preview

**Status:** ✅ — verde no mesmo [run 31203571574](https://github.com/wagnerra23/oimpresso.com/actions/runs/31203571574), veredito no manifesto do G-7.

- **Dado** que o preview existe para ensaiar desenho, não para vender,
- **Quando** se enumeram todas as rotas cujo controller é `SellsV3Controller`,
- **Então** nenhuma delas aceita `POST`, `PUT`, `PATCH` ou `DELETE`, e o controller não declara `store()`, `update()` nem `destroy()`.

> **Atualização 2026-10-30 (UC-V380).** O título dizia *"A tela não grava"*. Com a flag
> `useV3SellsGravar` ligada a tela passa a gravar — **pelo store que já existe** (`POST /pos`,
> `SellPosController@store`), nunca por rota deste controller. O que o teste prova continua
> verdadeiro e foi o que ficou no título: o controller do preview não tem rota de escrita nem
> `store()`. Com a flag desligada (o padrão) a tela segue sem gravar, como antes.

Anti-vácuo: o teste primeiro prova que o controller **está roteado** — sem isso, "zero rotas de
escrita" também seria verdade num mundo onde o controller não existe.

---

## UC-V303 · Fronteira: o preview não encosta nos artefatos da tela viva

**Status:** ✅ — verde no mesmo [run 31203571574](https://github.com/wagnerra23/oimpresso.com/actions/runs/31203571574), veredito no manifesto do G-7.

- **Dado** que a razão de a tela existir é não tocar em `Sells/Create.tsx` (ROTA LIVRE, 99% do volume),
- **Quando** se inspecionam o controller e a Page do preview,
- **Então** o controller não usa/estende/instancia `SellPosController`, e nenhum `import` da Page vem de `Sells/Create` nem de `Sells/_components`.

O acoplamento é medido no que o **parser** vê (tokens PHP sem comentário; especificador de
`import`), não no texto cru — o docblock do V3 **cita** `SellPosController@create` para explicar
por que a tela existe, e um `toContain` no arquivo inteiro reprovaria a própria documentação.

**Endurecido em 2026-08-10 (mesmo UC, assert mais forte).** A redação anterior comparava o
especificador **cru** contra `"Sells/_components"`, então um import **relativo**
(`./_components/…`) passava sem conter o prefixo — mesmo apontando para dentro da pasta
vigiada. Passava por *forma*, não por estar certo. Agora o especificador é **normalizado**
(relativo → caminho do repo) antes de comparar, com controle positivo de que a normalização
de fato aconteceu, e a exceção é explícita: `_components/v3/` é a casa dos primitivos nascidos
para o preview — a cópia local que a Fronteira do charter manda criar em vez de editar o
original. O que dá **substância** à exceção é o assert do outro lado: a tela **viva** não
importa nada de `_components/v3/`. No dia em que importar, a pasta deixa de ser exclusiva e
editar um arquivo dela volta a vazar pra ROTA LIVRE — que é o que este UC existe pra impedir.

---

## UC-V380 · A venda da V3 grava pelo payload do Create, com o mesmo total, linhas, pagamento e estoque

**Status:** 🧪 — testes escritos, sem veredito no manifesto do G-7 ainda.

- **Dado** a flag `useV3SellsGravar` ligada e uma venda nova, final, com 3 × 19,90 (10% de desconto na linha) + 2 × 50,00, desconto de 5,00, frete de 7,50 e 156,23 em dinheiro (vetor de teste sintético),
- **Quando** o operador clica em **Finalizar venda**,
- **Então** a tela posta em `/pos` o payload no formato do `transform()` do `Sells/Create.tsx`, e o store grava `final_total` 156,23, frete 7,50, desconto 5,00, pagamento 156,23 (`paid`) e baixa 3 e 2 do estoque — **igual**, campo a campo, à mesma venda feita pelo payload do Create.

Prova em duas metades que dividem uma fixture (`tests/fixtures/sells-v3/venda-simples.json`):
`tests/js/gravacao-dominio.test.ts` prova que a tela monta aquele payload e que o total bate com a
fórmula do `totalGeral` do Create em mais dois pedidos; `tests/Feature/Sells/SellsCreateV3GravarContratoTest.php`
posta o payload em `/pos` (tenant 98) e compara com a venda do Create.

⚠️ O servidor **não recalcula** o `final_total`: `TransactionUtil::createSellTransaction` grava o que
recebe. Por isso o total da V3, gravando, segue a fórmula do Create e não tem os 18% de imposto da cena.

## UC-V381 · O que o store não sabe gravar é recusado com motivo, não descartado

**Status:** 🧪 — mesmo arquivo de teste, sem veredito no manifesto ainda.

- **Dado** a gravação ligada,
- **Quando** a venda tem acréscimo na linha (o da venda grava desde o UC-V477), pagamento em forma que a empresa não tem ou em boleto (UC-V460), item que não veio do cadastro ou nenhum item,
- **Então** a tela não posta e diz o motivo (ex.: *"PIX ainda não é gravado — use Dinheiro ou Cartão."*). Venda sem pagamento vai com a linha zerada, como o Create faz (venda a prazo).
- **Quando** a venda ou o orçamento tem **plano de parcelas** montado no fechamento, ou **beneficiários** na comissão dividida,
- **Então** a tela também não posta e diz o motivo (*"O plano de parcelas ainda não é gravado — remova as parcelas para salvar."*; *"A comissão por beneficiário ainda não é gravada — remova os beneficiários para salvar."*). O store não grava plano de parcelas e só grava um comissionado (o do campo Comissionado). _Acrescentado em 2026-11-21: com a gravação ligada nas empresas desde 2026-11-19 (#11235), os dois sumiam ao gravar sem aviso._

## UC-V382 · A flag decide; ligada, o local e o cliente são da empresa do usuário

**Status:** 🧪 — `SellsCreateV3GravarContratoTest.php`, sem veredito no manifesto ainda.

- **Dado** a flag desligada, **então** a tela é o preview de sempre: sem a prop `gravacao`.
- **Dado** a flag ligada, **então** vêm `gravacao.locationId` (de `BusinessLocation::forDropdown`, que respeita os locais permitidos) e `gravacao.contactId` (o cliente padrão da empresa), os dois do mesmo `business_id` da sessão; os itens e o catálogo de cena somem e a busca passa a ser `/products/list`.

## UC-V383 · O desconto da venda respeita o teto do usuário

**Status:** 🧪 — `tests/js/gravacao-dominio.test.ts`, sem veredito no manifesto ainda.

- **Dado** a gravação ligada e um usuário com `max_sales_discount_percent` preenchido,
- **Quando** o desconto da venda passa do teto (em %, direto; em R$, contra o teto % do subtotal — a regra do `validateDiscount` do Create),
- **Então** a tela avisa no lugar da "alçada de 10%" de cena e **Finalizar venda** recusa com o motivo. Teto vazio ou 0 não limita, como no Create.

## UC-V384 · Preço e desconto da linha só se editam com a permissão do usuário

**Status:** 🧪 — `SellsCreateV3GravarContratoTest.php`, sem veredito no manifesto ainda.

- **Dado** a gravação ligada,
- **Então** `gravacao.permissoes` traz `edit_product_price_from_sale_screen`, `edit_product_discount_from_sale_screen` e o teto do usuário, e a permissão de preço da cena (sempre liberada) passa a ser a dele: sem a permissão, preço e desconto ficam só de leitura no grid e no lançamento.

⚠️ Medido em 2026-10-30: a trava é **na tela**, como no Blade. O store de `/pos` não confere essas permissões, e o `Sells/Create.tsx` de venda direta nem as lê (`SellController` manda `editPrice`/`editDiscount` = `true` fixos). Travar no servidor mexeria no store da ROTA LIVRE. **Decisão [W] 2026-10-30, textual: *"Não, só na tela"*** — a trava fica na tela; não reabrir sem decisão nova.

## UC-V385 · Sem local permitido, a tela não grava

**Status:** 🧪 — mesmo arquivo de teste, sem veredito no manifesto ainda.

- **Dado** a gravação ligada e um usuário sem `access_all_locations` e sem `location.{id}`,
- **Então** a prop `gravacao` não vem e a tela segue preview: `BusinessLocation::forDropdown` só lista os locais permitidos, e sem local não há onde gravar.

## UC-V386 · Gravando, a tela recebe as configurações do business

**Status:** 🧪 — `SellsCreateV3GravarContratoTest.php`, sem veredito no manifesto ainda.

- **Dado** a gravação ligada,
- **Então** `gravacao.config` traz o que o `SellPosController@create` e o Blade leem: `pos_settings` (com o default de `BusinessUtil::defaultPosSettings` quando vazio, e os `disable_*` invertidos para "liberado") e as colunas `default_sales_discount`, `sales_cmsn_agnt` e `item_addition_method` de `business`; e `gravacao.prazo` traz o prazo do cliente padrão. Com a flag desligada nada disso vem.

## UC-V387 · Comissionado e prazo obrigatórios impedem a gravação

**Status:** 🧪 — `tests/js/config-business-dominio.test.ts` (lane Sells V3 domínio), sem veredito no manifesto ainda.

- **Dado** `is_commission_agent_required` com `sales_cmsn_agnt` = `user` ou `cmsn_agnt` (os dois que mostram o select no Blade, `sell/create.blade.php:194-200`),
- **Então** a V3 não grava sem um comissionado escolhido e diz por quê (a escolha veio no grupo 3, UC-V395). Com `logged_in_user` não bloqueia, porque o store põe o próprio usuário.
- **Dado** `is_pay_term_required` e o cliente sem prazo (número e tipo) no cadastro,
- **Então** não grava. Com prazo, o prazo do cliente vai no payload (`pay_term_number`/`pay_term_type`), como o Blade preenche; sem a regra, segue vazio como antes.

## UC-V388 · Lançar o mesmo produto soma na linha, conforme `item_addition_method`

**Status:** 🧪 — `tests/js/config-business-dominio.test.ts`, sem veredito no manifesto ainda.

- **Dado** a gravação ligada e `item_addition_method` = 1,
- **Quando** o operador lança um produto que já está na venda,
- **Então** a quantidade soma na linha existente (pos.js `pos_product_row`). Com 0, abre linha nova.
- Só soma quando é o mesmo pedido: mesma variação, sem medidas e mesmo preço, desconto e acréscimo. A V3 deixa mudar o preço no lançamento, e somar numa linha de outro preço gravaria a quantidade nova pelo preço antigo — nesse caso abre linha nova.

## UC-V389 · Desconto da venda: some com `disable_discount` e nasce com `default_sales_discount` `[V0]`

**Status:** 🧪 — `tests/js/config-business-dominio.test.ts`, sem veredito no manifesto ainda.

- **Dado** a gravação ligada e `disable_discount`,
- **Então** o campo de desconto da venda some (como `pos_details.blade.php:81`) e o desconto vale 0 no total e no payload, mesmo que algo tenha sido digitado; o teto do usuário não tem o que conferir.
- **Dado** `business.default_sales_discount` > 0 com o desconto liberado,
- **Então** a venda nasce com esse desconto em % (`pos_form_totals.blade.php:33`). O teto do usuário (UC-V384) continua valendo sobre ele.
- Números: 3 × 49,90 = 149,70; com 10% digitados, liberado grava 134,73, desligado grava 149,70 e `discount_amount` 0.

## UC-V390 · Preço mínimo com `enable_msp`, no lugar dos 85% fixos `[V0]`

**Status:** 🧪 — `tests/js/config-business-dominio.test.ts`, sem veredito no manifesto ainda.

- **Dado** a gravação ligada e `enable_msp`,
- **Então** preço unitário abaixo do preço de venda do cadastro (o `selling_price` da busca) não grava, e o lançamento avisa "Abaixo do preço mínimo" (`row_edit_product_price_modal.blade.php:14`, `data-rule-min-value`). O desconto da linha é campo à parte e não entra, como no Blade. Um centavo abaixo (49,89 contra 49,90) bloqueia; igual passa.
- **Dado** a gravação ligada sem `enable_msp`,
- **Então** não há piso: o Blade não tem nenhum, e os 85% eram regra de cena. Na cena (flag desligada) o aviso de 85% segue igual.

## UC-V391 · Vender sem estoque só com `allow_overselling` `[E0]`

**Status:** 🧪 — `tests/js/config-business-dominio.test.ts`, sem veredito no manifesto ainda.

- **Dado** a gravação ligada sem `allow_overselling`,
- **Então** quantidade acima do saldo (o `qty_available` da busca) não grava, somando as linhas da mesma variação, e o lançamento diz que a venda não grava assim. Saldo 10: 10 grava, 10,001 não, 6 + 5 em duas linhas não. Produto que não controla estoque não entra (pos.js:440; o store também recusa a baixa sem lastro).
- **Com** `allow_overselling`, grava, e o aviso segue o de hoje (saldo negativo ou pedido de compra).

## UC-V392 · Arredondamento do total por `amount_rounding_method`, só no fim `[V0]`

**Status:** 🧪 — `tests/js/config-business-dominio.test.ts` + `SellsCreateV3GravarContratoTest.php`, sem veredito no manifesto ainda.

- **Dado** a gravação ligada e o múltiplo da empresa (1 · 0,5 · 0,1 · 0,05),
- **Então** o total de 2 casas, já com desconto e frete, fecha no múltiplo mais próximo, metade para cima (`functions.js __round`, `Decimal.toNearest`), o resumo mostra a linha "Arredondamento" e o payload leva `round_off_amount` com a diferença. Sem múltiplo, o payload é o de antes, sem a chave.
- Prova dupla: a função contra conta à mão em centavos inteiros (5.000 totais × 4 múltiplos) no vitest; e o store grava a fixture arredondada (156,23 → 156,00, `round_off_amount` −0,23) no Pest, com a mesma baixa de estoque do UC-V380.

## UC-V393 · Gravando, a consulta escolhe o cliente de verdade e ele vai no payload

**Status:** 🧪 — `tests/js/cliente-gravacao-dominio.test.ts` + `SellsCreateV3GravarContratoTest.php`, sem veredito no manifesto ainda.

- **Dado** a gravação ligada,
- **Quando** o operador abre a consulta e busca (2 letras ou mais),
- **Então** a lista vem de `/contacts/customers`, o endpoint do Create, que filtra por `business_id` da sessão: cliente de outra empresa não aparece.
- **E** o cliente escolhido vai como `contact_id`, com o prazo (`pay_term_number`/`pay_term_type`, só com tipo `days`/`months`) e o sinal (`sinal_minimo_pct`) do cadastro, como o `handleCustomerSelect` do Create. A troca entra no desfazer.
- **Dado** um cliente com tabela de preço (própria ou do grupo), **então** a tabela dele é aplicada e as linhas são reprecificadas (UC-V399). _(No grupo 3a, até o 3b entrar, esse cliente recusava a gravação.)_
- Cliente sem tabela não muda valor: o total gravado é o mesmo do cliente padrão (156,23 na fixture do UC-V380).

Até o grupo 3, gravando, a consulta de clientes ficava escondida (a lista era de cena e a venda ia sempre para o cliente padrão).

## UC-V394 · "Novo cadastro" só com `customer.create`, e grava de verdade

**Status:** 🧪 — mesmos arquivos de teste, sem veredito no manifesto ainda.

- **Dado** a gravação ligada e o usuário sem `customer.create`, **então** o botão "Novo cadastro" não aparece na consulta (o Blade mostra o + só com a permissão, `SellPosController@create`).
- **Com** a permissão, o cadastro mínimo (nome, CPF/CNPJ, telefone) posta em `/contacts` como o `QuickAddCustomerSheet` do Create e o cliente volta já selecionado. Nasce sem prazo e sem tabela de preço; o grupo de preço de cena não aparece. Erro de validação fica no modal, com os campos preenchidos.

## UC-V395 · O comissionado é escolhido e vai no payload

**Status:** 🧪 — mesmos arquivos de teste, sem veredito no manifesto ainda.

- **Dado** `sales_cmsn_agnt` = `user` ou `cmsn_agnt`, **então** a V3 mostra o select de comissionado com a lista do `SellPosController@create`: usuários (`User::forDropdown`) ou agentes (`User::saleCommissionAgentsDropdown`), só desta empresa. Com `logged_in_user` ou desligado não há select.
- O escolhido vai como `commission_agent`; sem escolha vai `null`. Obrigatório sem escolha bloqueia (UC-V387).

## UC-V397 · Tabelas de preço: só as permitidas, e a inicial é a do local `[V0]`

**Status:** 🧪 — `tests/js/tabela-preco-dominio.test.ts` + `SellsCreateV3GravarContratoTest.php`, sem veredito no manifesto ainda.

- **Dado** a gravação ligada, **então** o cartão "Tabela de preço" lista `SellingPriceGroup::forDropdown` (como o `SellPosController@create`): só as tabelas com `selling_price_group.{id}`, e o preço padrão (id 0) só com `access_default_selling_price`.
- A venda nasce com a tabela do local, se ela estiver na lista; senão, sem tabela (preço base).
- A busca de produto leva a tabela (`price_group`) e o preço que entra é o `precoDaBusca` do Create: o preço do grupo quando a variação tem, senão o preço base. O piso do preço mínimo (UC-V390) passa a ser esse preço, como a linha do Blade.
- A tabela vai no payload como `price_group` e `default_price_group`; o store grava em `transactions.selling_price_group_id`. O preço gravado é o de cada linha.

## UC-V398 · Trocar a tabela reprecifica as linhas `[V0]`

**Status:** 🧪 — mesmos arquivos de teste, sem veredito no manifesto ainda.

- **Quando** a tabela muda (no cartão, no "Voltar" ou pelo cliente), **então** cada linha é buscada de novo em `/products/list` com a tabela nova e ganha o preço dela (`handlePriceGroupChange` do Create). A linha que a busca não devolve fica com o preço que tinha, e a tela avisa quantas ficaram.
- Enquanto reprecifica, **Finalizar venda** fica desabilitado ("Aplicando a tabela…").
- Prova por dois caminhos, na venda da fixture do UC-V380 com uma tabela que dá 15,00 ao Produto A e nada ao B: à mão, 3 × 15,00 − 10% = 40,50 · 2 × 50,00 = 100,00 · 140,50 − 5,00 + frete 7,50 = **143,00** (sem tabela, 156,23). O vitest chega a 143 pela regra da tela; o Pest busca no `filterProduct` real (15,00 e 50,00) e grava 143,00 no store, com o grupo em `selling_price_group_id` e o estoque igual ao do UC-V380.

## UC-V399 · Cliente com tabela aplica a dele; sem tabela mantém a atual `[V0]`

**Status:** 🧪 — `tests/js/tabela-preco-dominio.test.ts`, sem veredito no manifesto ainda.

- **Dado** a consulta escolhendo um cliente com tabela, **então** a tabela da venda passa a ser a dele e as linhas são reprecificadas (UC-V398). Cliente sem tabela mantém a tabela atual, como o `handleCustomerSelect` do Create. Desfazer a troca volta a tabela também.

## UC-V396 · A seção de pagamento só vem com `sell.payments`

**Status:** 🧪 — `SellsCreateV3GravarContratoTest.php`, sem veredito no manifesto ainda.

- **Dado** a gravação ligada e o usuário sem `sell.payments`, **então** a V3 não mostra os meios de pagamento e grava sem pagamento (venda a prazo), como o Blade, que esconde a seção (`sell/create.blade.php:775`).
- Com a permissão, a seção é a de sempre.

## UC-V400 · A venda gravada pela V3 nasce no pipeline FSM, no estágio do `InitialStageResolver`

**Status:** 🧪 — `SellsCreateV3PipelineContratoTest.php` (lane `Pest (Sells · MySQL)`) + `tests/js/gravacao-dominio.test.ts`, sem veredito no manifesto ainda.

- **Dado** a gravação ligada,
- **Quando** o operador grava a venda,
- **Então** o payload leva `origem_tela: 'venda_v3'` e o store de `/pos` põe a venda no processo `venda_com_producao` no estágio que o `InitialStageResolver` dá (venda paga → "Paga"; a prazo ou parcial → "Faturada"), dentro da mesma transação da venda.
- O início é o caminho auditado da ADR 0143: `FsmAuthorizationFlag::mark` + uma linha em `sale_stage_history` com `action_id` nulo, `from_stage_id` nulo, o usuário e `origem: venda_v3` no `payload_snapshot`. Empresa sem o processo ganha o processo na hora (seeder idempotente, como o marketplace); processo desativado pela empresa deixa a venda fora, com aviso no log.
- `origem_tela` só aceita `venda_v3`: outro valor é recusado pela validação e nada grava.
- Total e estoque são os do UC-V380: entrar no pipeline não muda a venda.

Origem: em 2026-11-03, com a flag ligada na empresa 1, a venda OS00135 gravou com `current_stage_id` nulo — nenhuma venda criada por `/pos` entrava no pipeline sozinha. Por que uma marca no payload e não a flag no servidor: o store é o da ROTA LIVRE e não deve ler a flag da V3; a marca só chega de quem a manda, e só a V3 manda.

## UC-V401 · "Salvar como orçamento" grava o orçamento e ele nasce em "Orçamento enviado"

**Status:** 🧪 — mesmos arquivos de teste, sem veredito no manifesto ainda.

- **Dado** a gravação ligada e a venda em "Rascunho",
- **Quando** o operador clica em **Salvar como orçamento**,
- **Então** a tela posta em `/pos` o mesmo payload com `status: 'quotation'` (como o `Sells/Create.tsx` manda o orçamento), e o store grava `status` `draft`, `sub_status` `quotation`, `is_quotation` 1, com o mesmo total — 156,23 na fixture do UC-V380.
- O orçamento vai sem pagamento e sem conferir estoque, porque o store não lança pagamento nem baixa estoque de orçamento: o saldo fica em 10. Meio de pagamento que a venda não grava (PIX) não impede o orçamento.
- A venda nasce em `quote_sent` ("Orçamento enviado"), o estágio do resolver para cotação, com a linha de início no histórico.
- Gravado, o orçamento fica aberto na própria V3, com PDF e envio (UC-V448).
- Sem a gravação (preview das outras empresas), o botão só avança o estágio em memória, como antes.

## UC-V402 · Venda pelo `/pos` sem a marca da V3 continua sem pipeline

**Status:** 🧪 — `SellsCreateV3PipelineContratoTest.php`, sem veredito no manifesto ainda.

- **Dado** o mesmo pedido postado em `/pos` sem `origem_tela` (é o que o `Sells/Create.tsx`, o PDV e a venda offline mandam),
- **Então** a venda grava como sempre, com `current_stage_id` nulo e nenhuma linha em `sale_stage_history`. É a fronteira abaixo: `/pos/create` não muda de comportamento.

## UC-V403 · As notas digitadas na V3 ficam na venda

**Status:** 🧪 — `tests/js/gravacao-dominio.test.ts` e `SellsCreateV3GravarContratoTest.php`, sem veredito no manifesto ainda.

- **Dado** a gravação ligada,
- **Quando** o operador escreve a **Nota da venda (sai no documento)** e a **Nota interna do balcão** na gaveta "Observações e produção" e grava a venda ou o orçamento,
- **Então** a nota da venda vai em `sale_note` e `additional_notes` e a interna em `staff_note`, como o `transform()` do `Sells/Create.tsx`; o store grava a primeira em `transactions.additional_notes` e a segunda em `transactions.staff_note`. Total e estoque não mudam por causa da nota.
- Sem nota, os três campos vão vazios, como antes (a fixture do UC-V380 segue a mesma).

Até 2026-11-21 as duas caixas não guardavam o que se digitava: o texto sumia ao gravar, sem aviso (medido no arquivo servido em produção, `CreateV3-D5TgXVkD.js`, com `sale_note:""` e `staff_note:""` fixos).

## UC-V404 · Gravando, o cliente padrão vem do cadastro e a tela não recebe dados de demonstração

**Status:** 🧪 — `SellsCreateV3GravarContratoTest.php` e `tests/js/sells-v3-gravando-sem-cena.test.tsx`, sem veredito no manifesto ainda.

- **Dado** a gravação ligada,
- **Quando** a tela abre,
- **Então** o cartão do cliente mostra o cliente padrão **desta empresa** como está no cadastro (`getWalkInCustomer`, filtrado por `business_id`): código, nome, telefone, endereço, cidade, UF e prazo. O que a tela não lê do cadastro (documento, IE, regime, e-mail, grupo) vai como `—`, a mesma regra do cliente escolhido na consulta (UC-V393).
- **E** a cena de demonstração não vai: transportadoras, executantes, tabelas de cena e o pipeline de 7 etapas chegam vazios, como itens e catálogo já chegavam.
- Sem a gravação, a cena segue inteira, como antes.

Até 2026-11-23, gravando, só o nome do cliente vinha do cadastro: o endereço e a cidade eram os da demonstração (o consumidor final de qualquer empresa aparecia em "Termas do Gravatal/SC").

## UC-V405 · Gravando, a entrega mostra só o valor do frete, e o serviço não oferece funcionário de cena

**Status:** 🧪 — `tests/js/sells-v3-gravando-sem-cena.test.tsx`, sem veredito no manifesto ainda.

- **Dado** a gravação ligada,
- **Quando** o operador abre "Entrega e frete",
- **Então** a entrega segue o UC-V413: o que a venda grava do transporte aparece, e a lista de transportadoras é a do cadastro desta empresa, nunca a de demonstração.
- _(Até 2026-11-24 aqui aparecia só o **Valor do frete**, com o aviso "A venda grava só o valor do frete": transportadora, veículo, volumes, remessa e endereço não eram gravados.)_
- **Quando** lança um serviço,
- **Então** o lançamento diz que *"o funcionário vinculado e a data prevista ainda não são gravados"*, em vez de oferecer os funcionários da demonstração.
- Sem a gravação, a entrega e o lançamento seguem como antes.

## UC-V406 · Gravando, a situação não mostra o pipeline de demonstração

**Status:** 🧪 — `tests/js/sells-v3-gravando-sem-cena.test.tsx`, sem veredito no manifesto ainda.

- **Dado** a gravação ligada,
- **Quando** o operador abre "Situação",
- **Então** a venda aparece como **Não gravada**, e a tela diz que, ao gravar, ela entra no fluxo de vendas da empresa na etapa que o sistema escolhe pelo que foi gravado (UC-V400 e UC-V401). As 7 etapas da demonstração e os papéis de demonstração não aparecem.
- O botão **Salvar como orçamento** grava o orçamento (UC-V401), sem depender do papel de demonstração; a tela já exige `sell.create` para abrir.
- Sem a gravação, a situação segue com as etapas da cena e o botão avança em memória.

## UC-V407 · Gravando, a Tributação do item é a do cadastro, só para conferir

**Status:** 🧪 — `tests/js/sells-v3-gravando-sem-cena.test.tsx` + `tests/js/sells-v3-item-gravando.test.tsx` (tela) e `tests/Feature/Sells/SellsCreateV3ImpostosDoItemTest.php` (rota, lane `sells-pest`), sem veredito no manifesto ainda.

- **Dado** a gravação ligada e um item do cadastro na venda,
- **Quando** o operador abre **Impostos** (ou o detalhe do item e depois a aba Tributação),
- **Então** a aba **Tributação** mostra, **só para conferir**, o que a nota vai destacar para aquele produto: NCM, CFOP, origem → destino (UF do cliente), base de cálculo e cada imposto com CST/CSOSN, alíquota e valor estimado, mais o total destacado.
- O número vem de `GET /sells/create-v3/produtos/{id}/impostos`, que não calcula nada próprio: chama a mesma prévia do simulador do Fiscal (`PreviaTributariaDoItem`), que monta o item pela função da emissão da NF-e. A resposta é igual à do simulador para a mesma entrada. Só lê, do business da sessão (produto de outra empresa é 404), com a permissão de quem vende (`sell.create`).
- Produto sem NCM válido no cadastro aparece como **"produto sem NCM"**: a nota usaria o NCM padrão da empresa. Quando a emissão recusaria o item, a aba diz por quê.
- Nada se edita nem se confirma: sem campo, sem "Confirmar item", e o link **"Corrigir no cadastro do produto"** abre o cadastro em outra aba. O aviso diz que CFOP, CST e alíquotas saem das regras do Fiscal, e que só NCM e origem se corrigem no produto ([W] 2026-12-29). A tributação não se troca na venda (decisão [W] de 2026-11-19, #11191: *a venda avisa a natureza dos itens e leva ao atalho de correção do produto*).
- A estimativa não entra no total da venda, com uma exceção desde 2026-12-28: o ICMS-ST (UC-VST-11). O valor definitivo é o da emissão da nota.
- NCM `39199090`, CFOP `5102`, CST e alíquota 18 da cena não aparecem. Fluxo, preço e anexos seguem fora do detalhe gravando.
- Sem a gravação, o detalhe segue com as 7 abas da cena.

_Até 2026-12-22 a aba Tributação ficava escondida gravando. A decisão de 2026-11-19 proibia **trocar** a tributação na venda, não **mostrá-la**: esconder ia além dela e só revelava NCM ou CST errado na rejeição da SEFAZ._

_Desde 2026-12-18 (UC-V433) o detalhe gravando tem as abas Geral, Produção e Observação; até então era só o aviso._

Até 2026-11-23 o detalhe abria, para qualquer produto, com NCM, CFOP, CST e alíquota fixos da demonstração, e o fluxo e os anexos traziam pessoas e arquivos de demonstração.

## UC-V408 · Gravando, comissão, parcelas e lançamento do item não usam valores de demonstração

**Status:** 🧪 — `tests/js/sells-v3-gravando-sem-cena.test.tsx`, sem veredito no manifesto ainda.

- **Dado** a gravação ligada,
- **Quando** o operador abre o modelo de comissão da venda,
- **Então** não há base "Margem (venda − custo)" nem alerta de margem, e a gaveta diz que a margem depende do custo dos produtos, que a nova venda ainda não lê.
- **Quando** monta parcelas no fechamento,
- **Então** cada parcela é numerada só pela posição ("1/2", "2/2"), sem número de documento, e a gaveta não mostra conta de destino nem plano de contas (nem no gerador, nem na tabela, nem ao editar a parcela): diz que eles ainda não são gravados pela nova venda.
- **Quando** lança um item,
- **Então** a janela diz que observações, local da aplicação e impressão se preenchem depois, na lupa do item (UC-V449), e não mostra aqui os campos nem as listas de demonstração.
- Sem a gravação, os três seguem como na cena.

Até 2026-11-23 a margem da comissão era 30% fixos da base, as parcelas vinham numeradas como "VD-2026 1/2" e com contas e plano de contas de demonstração ("2 — Banco Itaú c/c", "1.1.5 — Recebido em depósito"), e o lançamento oferecia locais e tipos de impressão de demonstração que não chegavam à gravação. Plano de parcelas e comissão por beneficiário continuam recusados na gravação (UC-V381).

## UC-V3ADI-01 · Gravando, o crédito do cliente entra como "Adiantamento do cliente"

**Status:** 🧪 — `tests/js/gravacao-dominio.test.ts` e `tests/js/cliente-gravacao-dominio.test.ts`, sem veredito no manifesto ainda.

- **Dado** a tela gravando e um cliente escolhido na consulta com crédito (saldo de Adiantamento, vale-troca) de 60,00,
- **Então** o pagamento mostra o chip "+ Adiantamento" com o valor do crédito (60,00),
- **Quando** o operador clica nele,
- **Então** entra uma linha "Adiantamento do cliente" com o menor entre o crédito e o que falta pagar; o chip some enquanto a linha existir,
- **Quando** a venda é gravada,
- **Então** a linha vai ao `/pos` como `method: advance`, com 2 casas,
- **Quando** as linhas de crédito somam mais que o crédito (60,01, ou 40,00 + 40,00), ou o cliente não tem crédito,
- **Então** a venda não sai e a tela diz "O Adiantamento do cliente passa do crédito que ele tem."; o servidor confere de novo ao gravar,
- **Quando** o operador troca de cliente,
- **Então** a linha de crédito do cliente anterior sai.

Âncora: o chip `+ Adiantamento` e a forma "Adiantamento do cliente" de `prototipo-ui/cowork/Wagner/venda-v3.jsx` (o cliente mock com `adiantamento: 350`). Origem: ROTA LIVRE, 2026-12-04 — devolução com vale-troca e nova venda abatendo o crédito. Até aqui a V3 só gravava Dinheiro e Cartão de crédito.

## UC-V409 · O fechamento fala a língua do operador, e o resumo da comissão é o da âncora

**Status:** 🧪 — `tests/js/sells-v3-fechamento-prototipo.test.tsx`, sem veredito no manifesto ainda.

- **Dado** a tela aberta, com ou sem a gravação,
- **Então** o pagamento e a comissão não mostram anotação de bastidor: nem `payment_status`, nem "caminho normal do balcão", nem "porte da comissão".
- **Quando** a venda não tem beneficiário de comissão,
- **Então** o resumo diz "Comissão da venda" com o valor zerado, "Nenhum beneficiário — venda sem comissão", o gatilho ("A cada parcela recebida") e o botão "Configurar comissão", que abre o modelo de comissão.
- **Quando** o operador adiciona um beneficiário,
- **Então** o resumo mostra um selo com o nome (ou o tipo) e o valor dele, e o total e o percentual da venda iguais aos da gaveta.
- **Quando** abre a gaveta de parcelas,
- **Então** cada condição de pagamento aparece com código e nome ("18 — PIX", "02 — Boleto 30/60").

Âncora: `ComissaoResumo` e o pagamento de `prototipo-ui/cowork/Wagner/venda-v3.jsx`. Lá a nota sobre `payment_status=due` está dentro de `<Meta>`, que só aparece no modo de anotação do protótipo; a produção a mostrava a todo operador. Até 2026-11-24 o resumo mostrava só a "Base líquida" e um parágrafo dizendo que a comissão por beneficiário fazia "parte do porte da comissão — próximo passo", e a condição de pagamento aparecia só pelo código ("18").

## UC-V410 · O topo e os passos são os da âncora

**Status:** 🧪 — `tests/js/sells-v3-topo-passos.test.tsx`, sem veredito no manifesto ainda.

- **Dado** a tela aberta, com ou sem a gravação,
- **Então** o topo é o cabeçalho padrão da página (`PageHeader`): "Nova venda" e "Cliente, itens, pagamento. O resto tem valor padrão.", sem selo "V3" e sem botão de voltar.
- **E** os passos numerados são três: 1 Cliente · 2 Itens · 3 Fechamento. "Entrega e frete" e "Observações e produção" são gavetas, sem número.
- **Quando** a gravação está ligada,
- **Então** o botão que grava a venda final se chama "Finalizar venda" (grava com `status: 'final'`, como antes).

Âncora: `VendaV3Create` e `Create` de `prototipo-ui/cowork/Wagner/venda-v3.jsx` (`<Passo n="1" />Cliente`, `<Passo n="2" />Itens`, `<Passo n="3" />Fechamento`; as gavetas sem `Passo`). O botão "Voltar para Vendas" do protótipo só existe quando a V3 é aberta por "Adicionar venda" (rota `venda-nova`, que passa `onVoltar`); esta Page é a rota `venda-v3`, onde o protótipo não passa `onVoltar`. Até 2026-11-24 a produção tinha um `h1` escrito à mão com selo "V3", numerava as gavetas como 3 e 4, deixava o Fechamento sem número e chamava o botão de "Gravar venda".

## UC-V411 · A gaveta de comissão tem a forma da âncora

**Status:** 🧪 — `tests/js/sells-v3-comissao-gaveta-forma.test.tsx`, sem veredito no manifesto ainda.

- **Dado** a gaveta de comissão aberta,
- **Então** o título é "Comissão desta venda" e o topo mostra Bruto, Líquido de desconto e Margem estimada da venda, com o "Quando a comissão passa a ser devida" ao lado. Sem o custo dos produtos (gravando), a margem aparece como travessão, não como zero.
- **E** há um botão por tipo de beneficiário ("+ Funcionário", "+ Representante", "+ Agência / parceiro", "+ Técnico / instalador"), e cada um adiciona o seu tipo, com base líquida e 3%, como antes.
- **E** o rodapé mostra o total de comissão e só o botão "Fechar".
- Os números da faixa e do total são os do domínio (`comissaoTotal`), conferidos por dois caminhos no teste: a função e a conta à mão (3% de 90,00 = 2,70).

Âncora: `ComissaoModal` de `prototipo-ui/cowork/Wagner/venda-v3.jsx`. Até 2026-11-24 a gaveta se chamava "Modelo de comissão da venda", escolhia o tipo num seletor com "Adicionar", não mostrava as bases da venda e tinha "Fechar" e "Confirmar comissão" com a mesma ação. Ficam de fora, porque mexem em valor (REGRA MESTRE): o rateio "Liberação por parcela recebida", o ciclo provisionada · aprovada · paga, a nota de estorno e os padrões do protótipo para agência (margem a 5%).

## UC-V412 · "Consultar produto… F3" mostra a busca em tabela e lança o item escolhido

**Status:** 🧪 — `tests/js/sells-v3-consulta-produto.test.tsx`, sem veredito no manifesto ainda.

- **Dado** a venda aberta e não travada,
- **Quando** o operador clica em "Consultar produto… F3" (no cabeçalho do passo Itens) ou aperta F3 sem outra janela aberta,
- **Então** abre "Consulta de produtos e serviços", com as colunas SKU · Produto / serviço · Cód. EAN · Cód. fábrica · Categoria · Tipo · Unid. · Tabela · Estoque. O F3 deixa de abrir a busca do navegador só quando a consulta abre.
- **E** a lista é a mesma busca do passo 2: sem gravar, o catálogo da cena (todo, enquanto não se digita); gravando, o `/products/list` a partir de 2 letras ou de uma categoria (UC-V455), com aviso enquanto faltam.
- **Quando** o operador clica no SKU de uma linha,
- **Então** a consulta fecha e abre o mesmo lançamento da busca do passo 2 ("Lançar <produto>"), com o mesmo preço, unidade e estoque.
- **E** o passo Itens não tem outro botão para procurar produto: é a busca ou o F3.

Âncora: `ConsultaProduto` de `prototipo-ui/cowork/Wagner/venda-v3.jsx`.

Gravando, o EAN (UC-V453), o código de fábrica (UC-V454) e a categoria (UC-V426) vêm do cadastro.

Retirado em 2026-12-29: o botão "Procurar na lista de produtos", que abria a lista numa aba nova (pedido do [W] em 24/11/2026, #11434). Decisão do [L] em 17/12/2026: completar o F3 e depois tirar o botão. O F3 já mostra EAN, código de fábrica e categoria, e filtra por categoria (UC-V453 a V456). Na lista de produtos, o "Voltar e usar" continua (UC-PIDX-53).

- **[BACKLOG]** "Novo cadastro" no rodapé da consulta, como no protótipo: a nova venda não cadastra produto.

## UC-V413 · Gravando, a entrega grava o transporte da venda

**Status:** 🧪 — `SellsCreateV3GravarContratoTest.php`, `tests/js/gravacao-dominio.test.ts` e `tests/js/sells-v3-gravando-sem-cena.test.tsx`, sem veredito no manifesto ainda.

- **Dado** a gravação ligada,
- **Quando** o operador abre "Entrega e frete",
- **Então** aparecem **Frete por conta**, a **transportadora** (código, nome e "Consultar cadastro… F2"), **placa** e **UF do veículo**, **volumes** (quantidade, espécie, numeração, peso bruto e líquido), **status da remessa**, **rastreio** e o **endereço de entrega** ("Entregar em outro endereço").
- **E** a consulta lista as transportadoras do cadastro (`/transportadoras`) **desta empresa** (filtro por `business_id`); o código é o id do cadastro.
- **Quando** grava a venda ou o orçamento,
- **Então** o store grava em `transactions`: `mod_frete` (o código do frete por conta, 0 a 4 ou 9), `transportadora_id`, `placa`, `uf`, `qtd_volumes`, `numeracao_volumes`, `especie`, `peso_bruto`, `peso_liquido`, `shipping_status` (Pedido, Embalado, Enviado, Entregue ou Cancelado), `shipping_details` (rastreio), `shipping_address` (o endereço digitado numa linha; vazio = o do cadastro do cliente) e `delivered_to` (o recebedor).
- **E** transportadora de outra empresa não entra: o store grava `transportadora_id` nulo.
- **E** com "9 — Sem ocorrência de transporte" o grupo de transporte vai zerado; o endereço de entrega continua.
- Total e estoque não mudam por causa do transporte: o frete segue em `shipping_charges` (UC-V380).
- Gravando, item sem peso cadastrado entra como zero no peso somado (sem a massa presumida por unidade da cena).
- Renavam, modalidade, UF de destino e coleta passaram a ser gravados no UC-V430; ANTT, marca dos volumes e previsão de entrega, no UC-V434. Gravando, a gaveta não esconde mais nenhum campo.

- **[BACKLOG]** A NF-e (`Modules/NfeBrasil`) ainda monta o transporte com `modFrete = 9` e sem transportadora (medido em 2026-11-24, `NfeService.php`): ler os dados gravados aqui é trabalho fiscal à parte.
- O F2 com o cursor nesta gaveta abre a consulta de transportadora; fora dela, a de clientes (UC-V479).

## UC-V414 · Gravando, a Situação mostra as etapas do processo em que a venda vai entrar

**Status:** 🧪 — `tests/js/sells-v3-situacao-etapas.test.tsx` e `tests/Feature/Sells/SellsCreateV3GravarContratoTest.php` (UC-V414), sem veredito no manifesto ainda.

- **Dado** a gravação ligada e o processo `venda_com_producao` ativo nesta empresa,
- **Quando** o operador abre a Situação,
- **Então** ela lista as etapas desse processo, na ordem dele, sem "Em espera" (desvio da produção) e sem "Cancelada" (saída de qualquer etapa), e nenhuma fica marcada: a venda ainda não existe, e a etapa de entrada sai do que for gravado.
- **E** só aparecem etapas desta empresa (Tier 0, `business_id` na query).
- **Quando** o processo está desativado, ou o servidor não manda etapas,
- **Então** fica só o texto, como antes.

Âncora: `SituacaoVenda` de `prototipo-ui/cowork/Wagner/venda-v3.jsx`. As etapas vêm de `SellsV3Controller::etapasDaVenda`, que lê o mesmo processo de `IniciarPipelineVendaV3` — é nele que a venda da V3 entra ao gravar. **Não** é o modelo de fluxo escolhido em `/fluxos` (ADR 0435): o inventário de 2026-11-24 falava em "etapas do modelo de fluxo da empresa", mas a V3 grava sempre em `venda_com_producao`. Mostrar o modelo seria mostrar um caminho que a venda não segue.

- **[BACKLOG]** A V3 entrar no processo do modelo de fluxo da empresa, em vez de sempre em `venda_com_producao`, é decisão de produto e muda `IniciarPipelineVendaV3`; a Situação acompanha porque lê o mesmo processo.

## UC-V415 · As colunas que existem nos dois catálogos têm o nome e o grupo da âncora

**Status:** 🧪 — `tests/js/sells-v3-colunas-rotulos.test.ts`, sem veredito no manifesto ainda.

- **Dado** o catálogo de colunas do grid de itens,
- **Então** as colunas que mostram o mesmo dado nos dois catálogos têm o rótulo e o grupo do protótipo: "Cód. produto" (era SKU), "Comprimento (m)" (era Altura (m); a unidade fica), "Estoque" (era Saldo), "Funcionário" (era Executante), "Tipo de impressão" (era Impressão), "Prazo da etapa" (era Prazo), "R$ valor" e "R$ total", e "Unidade" no grupo Identificação (era Medidas).
- **E** a chave de cada coluna não muda: a escolha que o operador salvou continua carregando igual.

Âncora: `COLUNAS` de `prototipo-ui/cowork/Wagner/venda-v3.jsx`; o teste lê o protótipo, não repete os rótulos.

- **[BACKLOG]** Colunas que só o protótipo tem e não fazem conta de dinheiro: Seq., Tipo, Medidas, Fórmula, CEST, Em produção, Local da aplicação, Obs. da produção, Local de estoque.
- **[BACKLOG]** "R$ tabela", "R$ desconto" e "R$ outros" calculam dinheiro na linha (quantidade × preço × percentual): entram com dupla prova, antes→depois e aprovação [W] (REGRA MESTRE).
- **[BACKLOG]** Colunas que só a produção tem (Código de barras, Cód. de fábrica, Categoria, Área un., Alíquota, Origem, Acabamento, Aplicação, Saldo após, Lote, Depósito): tirá-las apagaria a escolha salva de quem as usa; é decisão de produto, não de forma.

## UC-V416 · O funcionário, o local da aplicação e o tipo de impressão do lançamento ficam na linha da venda

**Status:** 🧪 — `tests/js/colunas-dominio.test.ts` (2 testes) e `tests/js/sells-v3-lancar-item-producao.test.tsx` (2 testes), na lane `sells-v3-dominio-gate`; sem veredito no manifesto ainda.

- **Dado** o operador lançando um item com funcionário (serviço), local da aplicação e tipo de impressão preenchidos,
- **Quando** confirma "Adicionar à venda",
- **Então** a linha da venda guarda os três, e as colunas "Tipo de impressão" e "Funcionário", quando ligadas, mostram o que foi escolhido.
- **E** campo deixado em branco continua sem fonte: a coluna mostra travessão (UC-V368), não texto vazio.
- **E** nada disso mexe em valor nem em estoque: preço, quantidade, desconto e total seguem o caminho de antes, e os três campos não entram em preço, quantidade nem total da gravação (`paraGravar` lista os campos um a um). _Desde o UC-V417 (2026-12-13) eles vão à parte, em `producao_linhas[]`, e ficam em `sell_line_producao`; o valor continua o mesmo._ O "local" aqui é o **local da aplicação** do serviço (fachada, interno, veículo…), não o local de estoque da venda (`location_id`).

Âncora: a seção de produção do protótipo `prototipo-ui/cowork/Wagner/venda-v3.jsx` (tipo de impressão, local de aplicação, funcionário), comparada em [`CreateV3-visual-comparison.md` §3](../../../../memory/requisitos/Sells/CreateV3-visual-comparison.md), e as colunas de produção do catálogo (UC-V415). "Local da aplicação" ainda não tem coluna no catálogo de produção (fica no backlog do UC-V415); o dado já fica na linha para quando ela existir. Gravando, o lançamento não oferece local nem impressão (UC-V408), então só o funcionário pode chegar preenchido.

### O que a gravação ainda não cobre (fica para os próximos PRs)

Edição, venda de reparo, rascunho e proforma, parcelas e comissão dividida (recusadas, UC-V381), entrega,
imposto do pedido, acréscimo na linha, PIX/boleto/TEF, troca de local e `pos_settings` — a lista completa segue em "Paridade para substituir Create e Edit".

- **[BACKLOG]** `edit_invoice_number`: a V3 não tem campo de número da nota; quando tiver, ele só aparece com a permissão (`sell/create.blade.php:238`).
- **[BACKLOG]** `print_invoice`: a V3 não tem impressão; o store já não devolve o recibo sem a permissão (`SellPosController@store`), então gravar não vaza nada.
- **[BACKLOG]** Endereço de entrega do cliente: o Create preenche `shipping_address` com o do cadastro ao escolher o cliente; a V3 grava `shipping_address` vazio, como antes do grupo 3.

---

## Parcelas — onda 3 (`ParcelasDrawer` · CU-SELL-09)

> ⚠️ **Território Tier 0 — VALOR.** Diferente da onda 2 (que só derivava peso), esta onda
> divide **dinheiro**. A REGRA MESTRE de [`proibicoes.md`](../../../../memory/proibicoes.md)
> exige prova por **dois caminhos independentes**, e ela existe:
> [`tests/js/parcelas-dominio.test.ts`](../../../../tests/js/parcelas-dominio.test.ts) —
> **15/15**, comparando a função real contra aritmética à mão em centavos inteiros para
> **11 totais × 48 quantidades**. O que ainda protege: a tela **não grava** (UC-V302).
>
> **Por que estes 8 nascem 🧪 e não ✅.** O teste existe, cita o UC no título e passa — mas
> `✅` não é "o teste passou", é "**o manifesto do G-7 provou**". O manifesto
> (`scripts/casos-test-results.json`) é alimentado pelo JUnit das lanes e aterrissado pelo
> `casos-results-publish.yml`; até o primeiro run em `main` da lane
> [`sells-v3-dominio-gate.yml`](../../../../.github/workflows/sells-v3-dominio-gate.yml)
> ser colhido, não há entrada — e `✅` sem entrada vira `status:unverified`, que **derruba o
> casos-gate (required)**. `🧪` é a não-afirmação honesta que o G-7 aceita sem prova.
>
> ⚠️ **A lane nasceu neste mesmo PR, e a razão é o achado.** Os 4 specs de domínio do preview
> passavam 70/70 na máquina de quem os escreveu e rodavam em **ZERO lanes** — medido
> 2026-08-11 com `rg --hidden` pelos 4 nomes no repo inteiro: nenhum `.github/workflows`.
> Era verde-por-não-execução (LC-13). Promover UC apoiado num teste que o CI nunca roda
> teria fabricado cobertura de contrato com o gate verde — exatamente o que o §5 proíbe.

## UC-V320 · Cada ação da linha do item abre o drawer numa aba própria

**Status:** 🧪 — `tests/js/item-acoes-dominio.test.ts` (o mapa ação → aba) e `tests/js/sells-v3-item-abas.test.tsx` (a tela, desde 2026-11-23); sem entrada no manifesto.

- **Dado** uma linha de item com as ações da âncora — lupa "Detalhes do item" e "Impostos",
- **Quando** o operador escolhe uma delas,
- **Então** o drawer abre na aba **daquela** ação: a lupa em *Geral*, o Impostos direto em *Tributação*.
- Cada abertura segue o botão clicado, mesmo que o operador tenha trocado de aba antes de fechar; navegar para o item seguinte com o drawer aberto mantém a aba.

Até 2026-11-23 a tela não cumpria este caso: o drawer fica montado o tempo todo e só lia a aba
inicial na montagem da página, então o "Impostos" abria em *Geral*. O teste de domínio passava,
porque ele prova o mapa e não a tela; o teste de render foi o que faltava.

Derivado da âncora (`prototipo-ui/cowork/Felipe/venda-v3/sells-create.jsx:63-65 (verificado@70c36b4)`), onde a aba viaja
no próprio `abrirItem(i, aba)` — não do `.tsx`. O defeito que isto guarda é concreto: a aba
inicial estava **fixa** no render, então os dois botões caíam em Tributação e o de detalhe
não tinha o que fazer de diferente.

O invariante é escrito como **propriedade** (ações distintas ⇒ abas distintas), não como
"detalhe devolve `geral`" — repetir o literal do mapa passaria verde mesmo se o mapa inteiro
apontasse pro mesmo lugar, que é a lápide §5 2026-06-05 sobre teste tautológico. Provado por
mordida: revertendo o mapa pro defeito original, 2 dos 3 testes ficam vermelhos.

## UC-V330 · O rateio não perde nem inventa centavo

**Status:** 🧪 — 4 testes citam o UC e passam localmente; sem entrada no manifesto até a lane rodar em `main`.

- **Dado** um total de venda e uma quantidade de parcelas de 1 a 48,
- **Quando** `ratear(total, n)` divide o valor,
- **Então** a soma das parcelas é **exatamente** o total, a conta roda em centavos inteiros e o resto vai para as **primeiras** parcelas.

Prova por **dois caminhos independentes**, como a REGRA MESTRE exige: caminho A é a função
real; caminho B parte da **definição** do invariante (soma de inteiros), escrito de forma
diferente, para não virar tautológico — o §5 tem lápide de 2026-06-05 sobre teste que deriva
do código. Cobre também os degenerados que viram `NaN` ou lista vazia se ninguém olhar:
`n = 0`, `n` negativo, `n` fracionado (trunca, não arredonda) e total zero.

## UC-V331 · `100,00` em 3 dá `33,34 · 33,33 · 33,33`

**Status:** 🧪 — 1 teste cita o UC e passa localmente; aguardando o manifesto.

- **Dado** o caso que dá nome ao problema,
- **Quando** se divide `100,00` em 3 parcelas,
- **Então** o resultado é `33,34 · 33,33 · 33,33` — e **não** `33,33 × 3 = 99,99`.

O teste não se contenta em afirmar o certo: ele **reproduz o erro clássico** (dividir em float
e arredondar cada parcela) e prova que aquele caminho somaria `99,99`. Sem o contraste, o caso
provaria só que a implementação faz o que faz. É 1 centavo que vira diferença de conciliação
que ninguém acha depois.

## UC-V332 · "Mesmo dia de cada mês" não é somar 30 dias

**Status:** 🧪 — 3 testes citam o UC e passam localmente; aguardando o manifesto.

- **Dado** um vencimento em **31/01**,
- **Quando** se gera a parcela do mês seguinte,
- **Então** ela cai em **28/02** (grampeada no último dia do mês curto), e não em **02/03**.

A escolha do caso é o que dá força ao teste: para 31/05 os dois métodos coincidem em 30/06 e
o caso **não distinguiria nada**. Fevereiro é onde a diferença aparece — e mês diferente é
**competência diferente**, com efeito em mês fechado no financeiro.

## UC-V333 · Quantidade de parcelas digitada é saneada, nunca `NaN`

**Status:** 🧪 — 2 testes citam o UC e passam localmente; aguardando o manifesto.

- **Dado** o campo de quantidade de parcelas, que é texto livre,
- **Quando** chega vazio, lixo (`abc`), `0` ou negativo,
- **Então** vale **1**; acima de 48 é grampeado no teto.

Entrada de texto que vira `NaN` num laço de geração de parcelas é laço infinito ou tela em
branco — o saneamento é o que impede o drawer de travar com o usuário digitando.

## UC-V334 · O plano só fecha quando as parcelas somam o total

**Status:** 🧪 — 1 teste cita o UC e passa localmente; aguardando o manifesto.

- **Dado** um conjunto de parcelas editadas à mão,
- **Quando** a soma delas bate com o total da venda,
- **Então** `fechaNoTotal` é verdadeiro — é o predicado que libera o **Confirmar parcelas**.

Plano de pagamento que não paga a venda não pode sair do drawer como se estivesse pronto.
⚠️ O teste prova o **predicado**, não a ligação dele ao atributo `disabled` do botão: a
fiação para a UI segue sem prova (ver backlog).

## UC-V335 · Quando falta ou sobra, a tela diz de que lado

**Status:** 🧪 — 1 teste cita o UC e passa localmente; aguardando o manifesto.

- **Dado** parcelas que não fecham no total,
- **Quando** se pergunta a diferença,
- **Então** o **sinal** distingue os dois casos: positivo é "falta distribuir", negativo é "passou do total".

Um valor absoluto diria só "não fecha" — e "falta um centavo" e "sobrou um centavo" pedem ações
opostas do operador. ⚠️ A ação de **jogar a diferença na última parcela** segue sem prova
(ver backlog).

## UC-V336 · Vencida é comparação por DIA, não por instante

**Status:** 🧪 — 2 testes citam o UC e passam localmente; aguardando o manifesto.

- **Dado** uma parcela que vence **hoje**,
- **Quando** se pergunta se está vencida às 23h59,
- **Então** **não** está — ontem está, amanhã não.

Comparar por instante marcaria como vencida toda parcela do próprio dia depois do primeiro
milissegundo, o que encheria a tela de vermelho falso e treinaria o operador a ignorar o sinal.

## UC-V337 · O parse pt-BR sobrevive ao separador de milhar

**Status:** 🧪 — 1 teste cita o UC e passa localmente; aguardando o manifesto.

- **Dado** o valor `1.115,40` digitado no padrão brasileiro,
- **Quando** ele é somado,
- **Então** vale **mil cento e quinze**, não um milhão.

É o guard do incidente `num_uf` (ROTA LIVRE `biz=4`, 2026-06-05): 16 vendas infladas ~×100k
porque um parser leu o ponto decimal como separador de milhar. A regra perene está no §5 —
separador de milhar tem **sempre** 3 dígitos.

---

## Detalhe do item — onda 4 (`ItemDetalhe` · tributação)

> ⚠️ **Erro fiscal sai desta tela direto para a NF-e.** Rejeição da SEFAZ não é detalhe de UI:
> é a venda parada e retrabalho de quem emite. Provado em
> [`tests/js/item-fiscal-dominio.test.ts`](../../../../tests/js/item-fiscal-dominio.test.ts) — **18/18**.
>
> Todos nascem **🧪** pelo mesmo motivo da onda 3: `✅` exige entrada no manifesto do G-7, e
> ela só chega quando a lane rodar em `main`.

## UC-V340 · NCM exige 8 dígitos e a mensagem diz **quantos faltam**

**Status:** 🧪 — 2 testes citam o UC e passam localmente; aguardando o manifesto.

- **Dado** o campo NCM,
- **Quando** ele chega vazio ou incompleto,
- **Então** a mensagem diz **quantos dígitos faltam** — não apenas "inválido"; com máscara ou sem, 8 dígitos passam.

"Inválido" obriga o operador a contar dígitos na mão. Verificado em produção: NCM `3919`
acusa "faltam 4".

## UC-V341 · CFOP tem 4 dígitos e o **primeiro carrega significado**

**Status:** 🧪 — 3 testes citam o UC e passam localmente; aguardando o manifesto.

- **Dado** o campo CFOP,
- **Quando** o primeiro dígito é 1/2/3 (entradas) ou 5/6/7 (saídas),
- **Então** passa; **4, 8 e 9 não existem** como primeiro dígito e são recusados, assim como comprimento diferente de 4.

Validar só o comprimento aceitaria `9999`, que não existe na tabela — o primeiro dígito é
domínio, não formato.

## UC-V342 · CEST, GTIN e cBenef são opcionais: vazio passa, preenchido é conferido

**Status:** 🧪 — 3 testes citam o UC e passam localmente; aguardando o manifesto.

- **Dado** os campos opcionais,
- **Quando** ficam vazios,
- **Então** não acusam; **quando preenchidos**, valem CEST 7 dígitos, GTIN em 8/12/13/14 (os quatro padrões reais de código de barras) e cBenef como 2 letras de UF + 6 dígitos.

Campo opcional que acusa vazio treina o operador a ignorar erro; campo opcional que aceita
qualquer coisa quando preenchido não é validação.

## UC-V343 · Alíquota e redução vivem na faixa 0..100

**Status:** 🧪 — 2 testes citam o UC e passam localmente; aguardando o manifesto.

- **Dado** alíquota ou redução de base,
- **Quando** o valor é negativo ou acima de 100,
- **Então** é recusado — e o pt-BR (vírgula decimal) é aceito na faixa válida.

## UC-V344 · Coerência CST × alíquota — o erro que a validação campo-a-campo **não** pega

**Status:** 🧪 — 4 testes citam o UC e passam localmente; aguardando o manifesto.

- **Dado** um CST que declara **não haver imposto** (40 isenta, 41 não tributada, 60 ST cobrado anteriormente, 04),
- **Quando** vem acompanhado de alíquota **maior que zero**,
- **Então** o **par** é rejeitado — e no sentido oposto, **CST 00** (tributada integralmente) **com alíquota zero** também é contradição.

**É o caso mais forte desta onda, e o teste prova por quê:** existe um caso dedicado
mostrando que a validação de **formato** sozinha **aprovaria** o par incoerente — CST 40 é um
CST válido, 18% é uma alíquota válida, e cada campo passa isolado. Só o cruzamento pega. Sem
ele, a rejeição só apareceria na SEFAZ, com a venda já emitida. Há também o controle
positivo: os mesmos CSTs **passam** quando a alíquota é zero, então a regra não é "CST 40
sempre reprova".

## UC-V345 · CST 102 (Simples) tem **três** dígitos e não pode ser lido como "10"

**Status:** 🧪 — 1 teste cita o UC e passa localmente; aguardando o manifesto.

- **Dado** o CST `102` do Simples Nacional,
- **Quando** a coerência é avaliada,
- **Então** ele **não** entra em nenhuma das duas regras de UC-V344 — ler os dois primeiros dígitos o confundiria com um CST de 2 dígitos.

Truncar `102` em `10` é o tipo de bug que só aparece no cliente do Simples — que é a maioria
da base.

## UC-V346 · A aba mostra **todos** os erros de uma vez

**Status:** 🧪 — 3 testes citam o UC e passam localmente; aguardando o manifesto.

- **Dado** um item com mais de uma pendência fiscal,
- **Quando** os erros são apurados,
- **Então** vêm **todos de uma vez** — não um por vez a cada tentativa de salvar; item correto não acusa nada, e a incoerência de UC-V344 é pega **mesmo com todo o resto correto**.

Erro-a-erro transforma o preenchimento em tentativa e erro. ⚠️ O teste prova a **lista**; a
contagem no rótulo da aba e o `disabled` do **Confirmar item** são fiação de UI e seguem sem
prova (ver backlog).

---

## Comissão — onda 5 (`ComissaoDrawer`)

> ⚠️ **Tier 0 — comissão é dinheiro devido a alguém.** Provado em
> [`tests/js/comissao-dominio.test.ts`](../../../../tests/js/comissao-dominio.test.ts) — **16/16**.
>
> **Por que isto não é um campo "Comissionista":** quem **vendeu**, quem **trouxe** o cliente
> e quem **executou** raramente são a mesma pessoa, e cada um tem regra própria. Um select
> único não expressa isso — e o resultado é comissão calculada em planilha, fora do sistema.

## UC-V350 · Uma venda aceita **vários** beneficiários, e o total é a soma

**Status:** 🧪 — 2 testes citam o UC e passam localmente; aguardando o manifesto.

- **Dado** funcionário, representante, agência e técnico na mesma venda,
- **Quando** cada um tem base, regra e valor próprios,
- **Então** o total é a **soma** deles; lista vazia é **zero**, nunca `NaN`.

⚠️ O teste prova o número; a **mensagem** "esta venda não gera comissão" (em vez de um zero
sem explicação) é UI e segue sem prova (ver backlog).

## UC-V351 · A base é escolhida por beneficiário, e a escolha é de **incentivo**

**Status:** 🧪 — 1 teste cita o UC e passa localmente; aguardando o manifesto.

- **Dado** o mesmo percentual de 3%,
- **Quando** incide sobre o **bruto** ou sobre a **margem**,
- **Então** dá números **diferentes** — e a diferença é a política: sobre o bruto a empresa paga o vendedor para dar desconto (o desconto sai do caixa dela, não da comissão dele); sobre a margem, alinha.

Provado por **dois caminhos** (função real × aritmética à mão), como a REGRA MESTRE exige
para cálculo que vira dinheiro.

## UC-V352 · Regra **fixa** ignora a base

**Status:** 🧪 — 1 teste cita o UC e passa localmente; aguardando o manifesto.

- **Dado** um beneficiário com regra de valor fixo,
- **Quando** a base muda entre bruto e margem,
- **Então** o valor é **o mesmo** — fixo é fixo.

## UC-V353 · A faixa é por valor **TOTAL**, não progressiva por fatia

**Status:** 🧪 — 2 testes citam o UC e passam localmente; aguardando o manifesto.

- **Dado** uma tabela de faixas,
- **Quando** a venda cai na faixa de 4%,
- **Então** recebe **4% sobre tudo** — e **não** 2% até 5k + 3% até 20k + 4% no resto.

Confundir os dois muda o que a empresa paga. É o mesmo mal-entendido que existe entre
alíquota progressiva de imposto e faixa comercial — aqui a regra é comercial.

## UC-V354 · O gatilho por **recebimento** libera proporcional ao que o cliente pagou

**Status:** 🧪 — 4 testes citam o UC e passam localmente; aguardando o manifesto.

- **Dado** uma venda com comissão por recebimento,
- **Quando** o cliente pagou parte,
- **Então** libera **proporcional ao pago**: nada recebido libera zero **mesmo com a venda emitida**, tudo recebido libera tudo; em **emissão** e **faturamento** o direito nasce **inteiro** no evento.

É o que impede pagar comissão de venda inadimplente — o caso "emitida mas não paga" tem
teste próprio justamente porque é onde o dinheiro escapa.

## UC-V355 · Estorno é **proporcional** ao devolvido

**Status:** 🧪 — 3 testes citam o UC e passam localmente; aguardando o manifesto.

- **Dado** uma devolução,
- **Quando** metade é devolvida,
- **Então** estorna metade; devolução total estorna tudo, nada devolvido estorna zero, e devolvido **acima** do total não estorna mais que a comissão.

Sem isso a devolução vira **prejuízo dobrado**: a empresa devolve ao cliente e mantém a
comissão paga. O teto no estorno impede o espelho do bug — cobrar do vendedor mais do que ele
recebeu.

## UC-V356 · A tela avisa quando a comissão come a margem

**Status:** 🧪 — 3 testes citam o UC e passam localmente; aguardando o manifesto.

- **Dado** a margem da venda,
- **Quando** a comissão passa de **metade** dela,
- **Então** é alerta — e margem **zero ou negativa** com qualquer comissão já é alerta.

É o número que transforma "vendi" em "vendi com prejuízo" antes de a venda fechar.

---

## Colunas do grid — onda 6 (`ColunasModal`)

> A preferência mora no `localStorage`, que é **entrada não confiável**: o usuário pode
> editar, uma versão futura pode remover uma coluna, um JSON pode truncar. Uma tela de venda
> que quebra porque o storage tem lixo é pior que uma tela sem preferência salva. Provado em
> [`tests/js/colunas-dominio.test.ts`](../../../../tests/js/colunas-dominio.test.ts) — **21/21**.

## UC-V360 · Coluna **fixa** não desliga e não sai do lugar

**Status:** 🧪 — 3 testes citam o UC e passam localmente; aguardando o manifesto.

- **Dado** as colunas fixas (produto, quantidade, valor, total),
- **Quando** se tenta desligá-las ou movê-las,
- **Então** nada acontece — e coluna comum também não é solta em cima de posição de fixa.

A linha não existe sem elas, e **um grid de venda sem total não é um grid de venda**.

## UC-V361 · `localStorage` podre nunca derruba a tela

**Status:** 🧪 — 4 testes citam o UC e passam localmente; aguardando o manifesto.

- **Dado** storage vazio, JSON inválido, storage **bloqueado** (modo anônimo) ou **cota cheia**,
- **Quando** a preferência é carregada ou salva,
- **Então** **nada lança**: cai no padrão e segue.

Modo anônimo e cota cheia lançam de verdade no browser — não são hipóteses. Preferência de
coluna não pode derrubar uma venda em andamento.

## UC-V362 · Chave de coluna que **não existe mais** é descartada

**Status:** 🧪 — 1 teste cita o UC e passa localmente; aguardando o manifesto.

- **Dado** uma preferência salva numa versão anterior,
- **Quando** uma coluna foi removida no meio-tempo,
- **Então** a chave órfã é descartada **sem quebrar o resto** da preferência.

É o custo de manter preferência versionada em cliente: o schema muda, o dado salvo não.

## UC-V363 · Duplicata e lixo não viram grid quebrado

**Status:** 🧪 — 3 testes citam o UC e passam localmente; aguardando o manifesto.

- **Dado** uma preferência com chave **repetida**, com um valor que não é lista, ou só com lixo,
- **Quando** é saneada,
- **Então** a repetida mantém **só a primeira**, e não-lista ou lixo total caem no **padrão** — nunca em grid **vazio**.

Cair em lista vazia seria pior que ignorar a preferência: a tela abriria sem coluna nenhuma.

## UC-V364 · Coluna fixa **ausente** da preferência é reinserida

**Status:** 🧪 — 1 teste cita o UC e passa localmente; aguardando o manifesto.

- **Dado** uma preferência salva sem uma das fixas,
- **Quando** é carregada,
- **Então** a fixa é **reinserida**.

É o par de UC-V360 pelo outro lado: não basta impedir desligar pela UI se um storage editado
à mão consegue o mesmo resultado.

## UC-V365 · O catálogo é íntegro e o padrão é utilizável

**Status:** 🧪 — 3 testes citam o UC e passam localmente; aguardando o manifesto.

- **Dado** o catálogo de colunas,
- **Quando** é inspecionado,
- **Então** as chaves são **únicas**, o padrão **inclui todas as fixas** e toda coluna pertence a um **grupo conhecido**.

Duas colunas com a mesma chave se sobrescreveriam silenciosamente — este UC é a defesa contra
o catálogo crescer torto, e é o único que falha no dia em que alguém adicionar uma coluna
duplicada.

## UC-V366 · Operação válida funciona; fora-do-catálogo é ignorado

**Status:** 🧪 — 6 testes citam o UC e passam localmente; aguardando o manifesto.

- **Dado** a preferência de colunas,
- **Quando** se move uma coluna comum, liga uma que estava fora ou desliga uma comum,
- **Então** funciona; **índice fora da lista** e **chave desconhecida** são **ignorados**, em vez de corromper a ordem.

É o controle positivo do resto da onda: sem estes casos, "nada quebra" seria satisfeito por
uma implementação que simplesmente **não faz nada**.

---

## UC-V367 · A preferência de colunas CHEGA no grid

**Status:** 🧪 — 6 testes citam o UC e passam localmente (`tests/js/colunas-grid.test.tsx`).

- **Dado** uma preferência de colunas salva,
- **Quando** a tela de venda renderiza o grid de itens,
- **Então** o cabeçalho e as células são **exatamente as colunas escolhidas, na ordem escolhida** — e o grid herda o saneamento (coluna fixa omitida volta na frente, UC-V364).

Este é o UC que faltava, e a ausência dele custou caro: os 7 casos de UC-V360..V366 provam o
**domínio** — saneamento, ordem, persistência — e passavam **todos** enquanto o grid renderizava
seis colunas literais e ignorava a preferência inteira. Domínio perfeito, tela surda. Por isso a
prova aqui é de **render** (RTL + jsdom, mesmo padrão de `tests/js/backup-index.test.tsx`), não de
domínio: só o render distingue "a preferência está correta" de "a preferência é usada".

**Controle negativo executado:** reintroduzindo o defeito (`visiveis` fixo no padrão, ignorando
`colunas`), **6 dos 8 testes falham**; os 2 que sobrevivem são justamente os que não dependem da
preferência (o caso do padrão e o da célula editável). O teste morde a regressão que o motivou.

---

## UC-V368 · Coluna sem fonte na venda mostra travessão, não vazio

**Status:** 🧪 — 1 teste cita o UC e passa localmente (`tests/js/colunas-grid.test.tsx`).

- **Dado** uma coluna do catálogo cujo dado a linha da venda ainda não carrega (NCM, CFOP, medidas, produção),
- **Quando** o operador liga essa coluna no modal,
- **Então** a coluna aparece com **travessão** — não em branco, não omitida.

A ausência é **distinguível no domínio**: `textoDaColuna` devolve `null` (sem fonte), nunca string
vazia — quem renderiza é que decide o símbolo. Esconder a coluna que o operador acabou de escolher
seria pior: pareceria que o modal não funciona.

⚠️ **Dívida declarada, e é grande — medida, não estimada:** **18 das 30** colunas do catálogo caem
neste caso (12 têm fonte: `produto, qtd, preco, total, desc, acr` pela Page + `sku, un, ean,
fabrica, categoria, estoque` por `textoDaColuna`). As 18 sem fonte: medidas
(`altura, largura, esp, area, pecas`), fiscal (`ncm, cfop, cst, aliq, origem`), produção
(`acabamento, aplicacao, impressao, executante, prazo`) e estoque (`saldoApos, lote, deposito`).
Parte delas o lançamento **coleta e a Page descarta** (`executante`, `local`, `impressao` em
`ItemLancado`); parte só existe no state local do drawer de detalhe. Ligar cada fonte é trabalho
próprio, fora deste PR. _(Atualizado em 2026-11-26: `impressao` e `executante` ganharam fonte pelo
UC-V416, e o lançamento não descarta mais os três; as colunas sem fonte passaram de 18 para 16.)_

---

## UC-V369 · Gerar parcelas APARECE no fechamento

**Status:** 🧪 — 3 testes citam o UC e passam ([`tests/js/resumo-parcelas.test.tsx`](../../../../tests/js/resumo-parcelas.test.tsx)); sem entrada no manifesto até a lane rodar em `main`.

- **Dado** que o operador dividiu o total no drawer de parcelas,
- **Quando** o drawer fecha,
- **Então** o fechamento mostra **quantas** (`{n}x`), **de que tipo**, e cada parcela com **número/total, vencimento e valor** — mais um atalho `Editar parcelas` que devolve o controle ao drawer.

Derivado da âncora de design [`sells-create.jsx:429-445`](https://github.com/wagnerra23/oimpresso.com/blob/bdf6d07e3/prototipo-ui/cowork/Felipe/venda-v3/sells-create.jsx),
declarada em `related_prototype` — não do `.tsx` (§5 tautológico).

**O defeito que este UC fecha, relatado por [W] com print em 2026-08-26:** gerar parcelas
personalizadas não mudava **nada** na tela principal. O único vestígio era o rótulo do botão
virar `Parcelas (2)…`; quem gerou precisava **reabrir o drawer** pra conferir o que tinha
gerado. É o mesmo vão do grid de colunas (UC-V367): domínio provado em 15 casos
(`ratear` não perde centavo) e tela surda — teste de domínio verde não prova que a tela
**consome** o domínio.

**Ausente é ausente:** sem parcela nenhuma o bloco **não renderiza**, em vez de virar caixa
vazia — o primeiro dos 3 testes prova isso.

---

## UC-V370 · Baixa e excedente são DECLARADOS, nunca escondidos

**Status:** 🧪 — 3 testes citam o UC e passam ([`tests/js/resumo-parcelas.test.tsx`](../../../../tests/js/resumo-parcelas.test.tsx)).

- **Dado** um conjunto de parcelas maior que o corte de exibição (**4**, o mesmo da âncora),
- **Quando** o fechamento as resume,
- **Então** as que não couberam são **contadas** (`+N parcelas`, no singular quando é uma só), e a parcela com `lanc = RECEBIDA` vem **marcada**, enquanto a que não entrou não vem.

Mostrar 4 de 6 sem dizer que há mais é a mesma cegueira que o UC-V369 fecha, só que menor.

⚠️ **O `✓` REPORTA, não calcula.** O `pago`/`saldo` do fechamento continua ignorando parcela
com baixa (`CreateV3.tsx` — `pago` soma só `pags`), então "Falta receber" segue mostrando o
total cheio depois de dar baixa. Isso é território **Tier 0 de VALOR** e sai em PR próprio,
com prova por dois caminhos e tabela antes→depois — a REGRA MESTRE de
[`proibicoes.md`](../../../../memory/proibicoes.md) não admite embutir num PR de exibição.

### Achado colhido junto: o vencimento aparecia UM DIA ANTES

Escrever o resumo expôs um defeito que já estava em produção e ninguém via, porque a data
circula por `<input type="date">` (que o browser resolve sozinho) e só as exibições
**derivadas** o revelavam. `diaZero` fazia `new Date('2026-08-27')` — e a ES manda parsear
data-only como **UTC**, então em `America/Sao_Paulo` isso vira `2026-08-26 21:00` e o
`setHours(0,0,0,0)` seguinte grampeia no dia **26**.

Medido, com controle por mutação:

| `venc` (ISO) | antes | depois |
|---|---|---|
| `2026-08-27` | 26/08/2026 | **27/08/2026** |
| `2026-09-26` | 25/09/2026 | **26/09/2026** |
| `2026-01-01` | **31/12/2025** | **01/01/2026** |

A terceira linha é a que dói: vencimento de 1º de janeiro caía no dia 31 de dezembro — mês
errado **e ano fiscal errado**. Raio contado (`git grep`, 9 linhas): os consumidores reais
são 3, todos no `ParcelasDrawer` — a pill **"vencida"** (`:358`) podia acender um dia antes,
e `recebida <data>` (`:368`) exibia um dia antes. O `dataBR` do `Arquivos/Index.tsx` é
função **local homônima** e não é afetado. O CI, que roda em **UTC**, nunca veria nenhum dos
três.

---

## UC-V371 · O valor do imposto por item é CALCULADO e mostrado

**Status:** 🧪 — 5 testes citam o UC e passam ([`tests/js/item-fiscal-calculo.test.ts`](../../../../tests/js/item-fiscal-calculo.test.ts)).

- **Dado** um item com base de cálculo e uma alíquota,
- **Quando** a aba Tributação lista os impostos,
- **Então** cada linha mostra **base, alíquota e VALOR**, e o rodapé traz o **total de impostos do item**.

⚠️ **Território Tier 0 — VALOR.** A REGRA MESTRE de [`proibicoes.md`](../../../../memory/proibicoes.md)
nomeia **imposto** explicitamente, e exige prova por dois caminhos independentes. O segundo
caminho aqui é **aritmética à mão em centavos inteiros**, nunca a mesma expressão em float — que
provaria só que a função é igual a si mesma. A matriz compara **8 bases × 7 alíquotas = 56 pares**,
com contador para o laço não passar por não-execução (LC-13).

**CST que não tributa zera o valor**, e a regra tem **um dono só**: `cstNaoTributa` foi extraída de
`erroDeCoerencia` quando o cálculo passou a precisar da mesma pergunta. Duas cópias divergiriam no
dia em que alguém acrescentasse um CST — e a tela acusaria incoerência num campo enquanto mostrava
imposto no outro. A sutileza que viajou junto: `'102'` (Simples) tem 3 dígitos e **não** é o CST `'10'`.

O que a produção dizia antes: *"os valores por imposto são calculados no servidor na emissão"* — e
a âncora **mostra** os valores. A frase saiu.

---

## UC-V372 · DIFAL — a diferença vai 100% para o destino (EC 87/2015)

**Status:** 🧪 — 4 testes citam o UC e passam.

- **Dado** venda interestadual para **não contribuinte**,
- **Quando** o DIFAL é ligado com alíquota interestadual, interna do destino e FCP,
- **Então** a tela mostra **ICMS UF remetente**, **ICMS UF destino**, **FCP UF destino** e o total — e o destino leva a **diferença inteira**, não metade.

A partilha progressiva acabou em **2019**. Um dos testes existe só para travar isso: se alguém
"corrigir" o destino para metade, o número cai. Sai na NF-e como `vICMSUFDest`, `vICMSUFRemet` e
`vFCPUFDest`.

**Interna do destino MENOR que a interestadual:** não há diferença a recolher. O valor tem **piso em
zero** (nunca negativo) e a tela sinaliza o preenchimento como erro — sobra só o FCP.

---

## UC-V373 · A aba Tributação tem os campos da âncora

**Status:** 🧪 — 5 testes citam o UC e passam ([`tests/js/item-tributacao.test.tsx`](../../../../tests/js/item-tributacao.test.tsx)).

- **Dado** o drawer de detalhe do item aberto na aba Tributação,
- **Quando** o operador olha a tela,
- **Então** encontra os **8 campos** de classificação fiscal (grupo · NCM · CEST · CFOP · origem · cód. de fábrica · GTIN · cBenef), o acordeão com a coluna **Valor**, o **total do item**, os **9 impostos** (incluindo IBS e CBS da reforma) e as seções **Importação** e **Descrição na NF-e**.

Derivado da âncora [`sells-item-detail.jsx`](https://github.com/wagnerra23/oimpresso.com/blob/bdf6d07e3/prototipo-ui/cowork/Felipe/venda-v3/sells-item-detail.jsx),
não do `.tsx` (§5 tautológico). O gap foi medido campo a campo antes de escrever: produção tinha
**5 campos** de classificação e uma tabela **estática de 3 colunas**, sem valor, sem total e sem
expandir.

---

## UC-V374 · Abrir um imposto revela os campos DELE

**Status:** 🧪 — 3 testes citam o UC e passam.

- **Dado** o acordeão de impostos fechado,
- **Quando** o operador abre uma linha,
- **Então** vê os campos **daquele imposto** — e fechado eles **não estão na tela**.

Cada imposto tem contrato próprio, e é por isso que a tabela estática não dava conta:
**ICMS** → redução de base, MVA/ST, base ST, ICMS ST, e o bloco **DIFAL** ·
**IBS/CBS** → `cClassTrib`, alíquota efetiva, crédito presumido, monofasia ·
**ISSQN** → código do serviço (LC 116), município de incidência, ISS retido, base reduzida.

O CST também é por imposto: o ICMS tem lista própria (`CST_ICMS`), os demais compartilham
`CST_GENERICO` — o ICMS **não empresta o seu** aos outros, e um dos testes trava isso.

---

## Backlog de contrato

- ~~**[BACKLOG]** O lançamento **para de descartar** `executante`, `local` e `impressao` ao virar linha da venda.~~ _(Fechado em 2026-11-26 pelo UC-V416: `adicionarLancado` copia os três para a linha, e `textoDaColuna` lê `impressao` e `executante`.)_

- **[BACKLOG]** A rota `/sells/create-v3` responde **403** a usuário autenticado sem `sell.create` e sem `superadmin` — mesma alçada da tela de venda real, o preview não afrouxa permissão.
- **[BACKLOG]** A rota responde **302** (login) a usuário não autenticado.
- **[BACKLOG]** A resposta Inertia renderiza o componente `Sells/CreateV3` e traz a prop `cena` com as chaves `cliente`, `itens`, `catalogo`, `tabelas`, `fsm` e `papeisDoUsuario`.
- **[BACKLOG]** A tela renderiza a **faixa de preview** — quem abre por engano precisa saber em 1 segundo que não é produção.
- **[BACKLOG]** O finalizador exibe a **ação nomeada do estágio atual** (não um select de estágio), e fica **desabilitado** quando o papel exigido falta — mostrando **qual** papel falta.
- **[BACKLOG]** A cena omite `sell.approve` de `papeisDoUsuario` de propósito: o preview precisa exercitar o caminho negado, não só o feliz.
- **[BACKLOG]** Os efeitos colaterais de uma transição (`ReservarEstoque`, `ConsumirEstoque`…) são exibidos **antes** de executá-la.
- **[BACKLOG]** `parseBR('204.99605')` devolve `204.99605` e **não** `20499605` — o guard do incidente `num_uf` (separador de milhar tem sempre 3 dígitos), e `submitSafe` arredonda a 2 casas antes de qualquer submit.

### Lançamento do item (onda 1 — modal `LancarItem`)

- **[BACKLOG]** A **unidade do cadastro** decide se a quantidade é derivada ou digitada — não um checkbox: `m²` pede peças+altura+largura, `m³` acrescenta espessura, `m` usa só a largura, e qualquer outra unidade pede a quantidade direto.
- **[BACKLOG]** Quantidade faturada de item dimensional é `peças × área da peça`, **nunca digitada** — o campo não existe nesse modo.
- **[BACKLOG]** Desconto e acréscimo incidem sobre o **preço unitário**, nunca sobre o total — aplicar sobre o total daria outro número quando a quantidade é fracionada, que é o caso normal em item dimensional.
- **[BACKLOG]** Preço abaixo de **85% da tabela** sai da alçada do vendedor e é sinalizado; no empate exato o erro é pedir liberação a mais, nunca deixar passar preço baixo demais.
- **[BACKLOG]** Peças negativas contam como **0** — quantidade negativa viraria total negativo e, no dia em que isto gravar, estoque somando em vez de baixar.
- **[BACKLOG]** Quantidade acima do estoque **bloqueia** o lançamento, a não ser que a empresa permita vender sem estoque (`allow_overselling`); com a permissão, só avisa que vai gerar saldo negativo. _(Corrigido em 2026-10-30: dizia que nunca bloqueia, mas a Blade limita a quantidade ao estoque sem `allow_overselling` — `sale_pos/product_row.blade.php`, revisão adversarial da V3.)_

### Consulta de clientes (extra — `ConsultaCliente`)

> ⚠️ **O que esta onda garante sobre VALOR, e como cada metade foi estabelecida.**
> Trocar de cliente **não reprecifica a venda**. Isso vale por duas razões, e elas têm
> forças diferentes — declarar as duas como "provado" seria inflar:
> **(a) MEDIDO** (`grep` em `CreateV3.tsx`, 2026-08-11): `tabelaCadastro`/`tabelaAtiva`/
> `tabelaTrocada` aparecem só no cartão "Tabela de preço", nunca em `linhaTotal`,
> `subtotal` ou `total`; o preço unitário mora em `itens`, que a seleção não toca.
> **(b) PROVADO** em [`tests/js/cliente-consulta-dominio.test.ts`](../../../../tests/js/cliente-consulta-dominio.test.ts) — **23/23**,
> com mutação confirmando que os guards mordem: cliente novo nasce com `tabela: null`,
> e `ClienteConsulta` não carrega campo de preço nenhum (a ausência é a defesa).
> É deliberadamente o caminho oposto ao da lápide de 2026-07-15, em que o
> `CustomerSearchAutocomplete` **entrega** `selling_price_group_id` no `onSelect` e o parent
> `Sells/Create.tsx:500 (verificado@70c36b4)` reaplica via `handlePriceGroupChange`. A distinção importa: quem
> reprecifica é o **consumidor**, não o componente — medido em 2026-08-12, quando a leitura
> abreviada ("o componente reaplica") fabricou um Tier-0 fantasma no import do `Repair`,
> que consome o mesmo componente e **ignora** esse campo.

- **[BACKLOG]** A consulta abre em modal de **880px** e lista os cadastros do business atual com código, nome/razão social, CNPJ/CPF, situação de ICMS, cidade/UF e grupo de preço.
- **[BACKLOG]** Clicar na linha **traz o cadastro inteiro** (documento, IE, regime, endereço, grupo, prazo) e abre os **detalhes do destinatário** — quem troca de cliente precisa conferir o que veio junto, não descobrir na NF-e.
- **[BACKLOG]** A troca de cliente entra no **desfazer**, como qualquer outra ação destrutiva da tela.
- **[BACKLOG]** Situação de ICMS aparece em **três** estados visualmente distintos (contribuinte · isento · não contribuinte) — isento exibido como contribuinte é erro fiscal, não estético.
- **[BACKLOG]** A linha do cliente **já selecionado** é destacada na consulta; a seleção marca, não filtra.
- **[BACKLOG]** Busca sem resultado mostra **estado vazio nomeando o termo**, nunca uma tabela em branco.
- **[BACKLOG]** A linha inteira é clicável, mas quem recebe o clique é um `<button>` real — alcançável por teclado (`a11y:check`).
- **[BACKLOG]** **Cadastro mínimo** (só o nome é obrigatório) cria o cliente **em memória** e o devolve já selecionado; o que não foi perguntado entra como `—`, nunca inventado — e o cliente novo **não nasce com tabela de preço**, então cai no padrão do balcão.
- **[BACKLOG]** O código do cliente novo continua a sequência **preservando a largura** (`0288` → `0289`) e não colide com código existente.

> **Duas divergências CONSCIENTES do protótipo, e as duas fazem a busca cumprir a
> própria copy.** A fonte compara `(cod + nome + doc + cidade).toLowerCase().includes(termo)`
> literal, então o placeholder promete *"Buscar por nome, CNPJ/CPF, cidade ou código…"*
> e mesmo assim **não acha** `29417508` (o operador digita o documento sem máscara, que é
> como ele vem do papel) nem `itajai` (sem acento). Aqui o documento casa por **dígito** e
> o texto casa **sem acento**. O que **não** muda: continua `includes` e não fuzzy, termo
> vazio devolve a lista inteira, e a ordem é preservada. Há controle negativo provando que
> o eixo numérico não vaza — sem ele, `soDigitos('atacado')` daria `''` e `''.includes('')`
> casaria toda linha, devolvendo a lista inteira para qualquer termo textual.

> **Os dados de cena divergem do protótipo, e o motivo é Tier 0.** O CNPJ que a fonte usa
> no cliente Governo foi **medido VÁLIDO** — é documento real, e a allowlist do `pii-scan`
> é explícita que *"CPF/CNPJ real JAMAIS entra"*. Ele não entrou (nem em comentário, para
> não deixar o número identificável em prosa), o nome do órgão
> não é o de uma prefeitura existente, e "Rota Livre" saiu da cena por ser o cliente-piloto de
> verdade (biz=4), não personagem. Os documentos que ficaram têm DV **medido inválido**, com
> controle positivo e negativo no validador.

---

### Colunas do grid (onda 6) — o que a promoção NÃO cobriu

> Os 7 casos desta onda viraram **UC-V360..UC-V366** acima. Sobrou o item de **acessibilidade**,
> que é decisão de técnica de UI e não de lógica — o teste de domínio prova que `mover`
> reordena, nunca **como** o usuário dispara o movimento.

- **[BACKLOG]** Reordenar é por **botão** (‹ ›), não por arrastar: drag-and-drop sem alternativa de teclado é inacessível. A fonte descreve a **intenção** ("arrastar e ordenar"), não a técnica.

> ⚠️ **Errata 2026-08-26 — o que esta nota NÃO viu, e ficou 15 dias em produção.**
> A onda 6 entregou o domínio e o modal, e os 7 UCs provavam os dois. O que ninguém provou é que
> **o grid usa a preferência** — e ele não usava: `colunas` só alimentava o rótulo do botão e o
> modal; o `<thead>`/`<tbody>` renderizavam seis colunas literais. O operador escolhia e nada
> mudava na tela. Fechado por **UC-V367** e **UC-V368** acima, com prova de render (RTL) e
> controle negativo. A lição que fica: **teste de domínio verde não prova que a tela consome o
> domínio** — quando a onda entrega "preferência", o UC de fronteira é o do render.

---

### Comissão (onda 5) — o que a promoção NÃO cobriu

> Os 7 casos de cálculo desta onda viraram **UC-V350..UC-V356** acima. Sobrou o item de
> **mensagem** — o teste de domínio prova o número, nunca o texto que a tela mostra.

- **[BACKLOG]** Sem beneficiário, a tela **diz** que a venda não gera comissão, em vez de mostrar zero sem explicação (UC-V350 prova que o total é zero, não a mensagem).

---

### Detalhe do item (onda 4) — o que a promoção NÃO cobriu

> As 7 regras de validação desta onda viraram **UC-V340..UC-V346** acima. Sobrou o que o
> teste de domínio **não** alcança: fiação de UI (`disabled`, contagem no rótulo) e um item
> de produção que não tem prova nenhuma.

- **[BACKLOG]** A aba **Tributação exibe a contagem** de erros no rótulo (UC-V346 prova a lista, não o rótulo).
- **[BACKLOG]** **Confirmar item** fica **desabilitado** enquanto houver pendência fiscal — salvar incoerência seria empurrar à SEFAZ uma rejeição que o sistema já sabia prever. (A lista de pendências é UC-V346; a fiação ao botão, não.)
- **[BACKLOG]** No fluxo de produção, **responsável é PESSOA e setor é ONDE** — a fonte registra que misturar os dois numa coluna só foi o defeito apontado na revisão do desenho.

> **O que esta onda NÃO faz:** não apura tributo. A tabela de impostos mostra base e
> alíquota (incluindo **IBS** e **CBS**, os da reforma), mas o valor por imposto é
> calculado no servidor na emissão. A tela confere **preenchimento**, não valor — e
> segue sem gravar. Upload de anexo também fica fora: preview não grava arquivo.

---

### Parcelas (onda 3) — o que a promoção NÃO cobriu

> Os 8 casos desta onda viraram **UC-V330..UC-V337** acima. Sobrou aqui só o que os testes de
> domínio genuinamente **não** provam: os dois itens abaixo são de **fiação com a UI**, e o
> teste é de lógica pura (sem render). Separá-los é o ponto — promover a metade não provada
> junto teria feito o UC afirmar mais do que a prova sustenta.

- **[BACKLOG]** O predicado de UC-V334 está de fato ligado ao atributo `disabled` do botão **Confirmar parcelas** (a lógica está provada; a fiação, não).
- **[BACKLOG]** A tela oferece **jogar a diferença na última parcela** quando falta ou sobra (UC-V335 prova o sinal da diferença, não a ação).

---

### Entrega e frete (onda 2 — `EntregaFrete` · CU-SELL-11)

> ⚠️ **Leia isto antes de mexer nesta onda.** Ela é a dívida **D-6** do
> [`SDD-tela-venda-v1.0.md`](../../../../memory/requisitos/Sells/SDD-tela-venda-v1.0.md):
> `CU-SELL-11` está `[must]` e 🟡 **parcial** porque a tentativa anterior — **PR #2104** —
> foi **revertida** (#2107) por regressão reportada por cliente ~30 min após o merge
> ([incidente](../../../../memory/sessions/2026-06-02-incidente-revert-pr2-sells-endereco.md)).
>
> As três causas-raiz suspeitas daquele incidente **não alcançam o preview**, e a razão é
> estrutural, não otimismo: (1) o `ContactController@getCustomers` quebrou porque passou a
> fazer `->with(['addresses'])` num endpoint **compartilhado com o Blade** — aqui a cena é
> estática e não há fetch; (2) o `shipping_address` não persistia — aqui **não há
> persistência**; (3) o cliente não achava o frete na tela viva — esta **não é** a tela viva.
> A lição registrada foi *"refazer só após smoke real"*, e um preview que não grava é
> exatamente onde esse ensaio cabe.

- **[BACKLOG]** `9 — Sem ocorrência de transporte` **apaga o grupo inteiro** de transporte: sem transportadora, sem veículo, sem volumes. É o `modFrete` da NF-e, não uma escolha de UI.
- **[BACKLOG]** Escolher a transportadora na consulta **traz placa, ANTT, UF e modalidade** do cadastro — e os campos seguem ajustáveis nesta venda.
- **[BACKLOG]** O peso bruto é **somado dos itens** (peso cadastrado × quantidade) e **item sem peso entra como zero** — somar zero é honesto; inventar massa, não.
- **[BACKLOG]** Ligar "informar peso manualmente" faz o digitado **ignorar** o somado; desligar volta a somar. O texto de ajuda diz qual dos dois está valendo.
- **[BACKLOG]** Peso **não é valor nem estoque**: mudar peso não move subtotal, imposto, frete nem total.
- **[BACKLOG]** O valor do frete continua entrando no total pela cadeia da Page (`vFrete`) — a onda 2 **não altera** a aritmética do fechamento.
- **[BACKLOG]** Sem "entregar em outro endereço", vale o **endereço do cadastro** do cliente, e a tela diz de onde veio.
- **[BACKLOG]** A consulta de transportadoras filtra por **código, razão social, CNPJ ou cidade**, e a linha inteira é alcançável por **teclado** (é `<button>`, não `<div onClick>`).

> **Divergência consciente do handoff, e é de arquitetura.** A fonte declara as
> transportadoras **dentro** do `sells-entrega.jsx`, contradizendo a própria regra do bundle
> (*"nenhuma lista de domínio nasce em arquivo de UI"* — README do `venda-v3`). Aqui a lista
> volta pro lugar certo: `SellsV3Controller`, como **dado de cena**. Isso não é preciosismo —
> é a distinção que separa esta onda do #2104, que quebrou justamente ao transformar uma
> lista de UI em consulta a banco num endpoint compartilhado.
>
> **Fora do escopo desta onda, de propósito:** o bloco *"Fiscal do pedido"* (natureza da
> operação, esquema de numeração, nº da fatura, imposto do pedido, informações complementares
> da NF-e) existe no `sells-entrega.jsx`, mas é **`CU-SELL-10`**, que o SDD já marca ✅.
> Portá-lo aqui misturaria dois CUs num PR só.

---

> **Duas divergências CONSCIENTES do handoff, e as duas são de arredondamento.**
> O handoff aplica `submitSafe` (2 casas — o guard de **dinheiro**) na área da peça
> e na quantidade faturada. Medido no harness: uma tira de `0,50 × 0,004 m` dá
> `0,002 m²`, que com 2 casas vira **zero** — quantidade zero, total zerado, e o
> botão "Adicionar à venda" desabilitado, isto é, **o item não entra na venda**.
> Medida não é dinheiro: a área não arredonda e a quantidade arredonda a 4 casas
> (`CASAS_DE_MEDIDA`). O guard do `num_uf` continua **intacto** onde é dele — preço
> unitário e total do item seguem em `submitSafe`.
> Provado por dois caminhos antes de aplicar (REGRA MESTRE valor/estoque): função
> real × aritmética à mão (19/19) e tabela antes→depois, com controle de que o caso
> normal não se move — `lona 5× 0,50×5,00m` dá `12,5000` nos dois.

> ⚠️ **Item retirado em 2026-08-10, e a razão importa mais que o item.**
> Havia aqui um `[BACKLOG]` dizendo *"nenhum número exibido é calculado no front
> nem no controller: os valores de `fechamento` são strings já formatadas"*. Ele
> descrevia o scaffold ([#5356](https://github.com/wagnerra23/oimpresso.com/pull/5356)),
> e o porte do handoff o tornou **falso**: a tela calcula, e a chave `fechamento`
> nem existe mais na cena. Contrato que afirma o contrário do código é instrução
> ativa pra regressão — então ele sai daqui e o conflito fica registrado **onde a
> decisão mora**: o Non-Goal *"não calcula"* do [`CreateV3.charter.md`](CreateV3.charter.md),
> que é declaração literal de [L] e **só [L] reescreve**.

---

## O que o protótipo ganhou em 2026-10-30 (#10206 a #10210)

Decisão [W] 2026-10-30, textual: *"Sim, absorve as duas"* — a V3 vai substituir `Sells/Create` e
`Sells/Edit`. Antes do código, o protótipo [`venda-v3.jsx`](../../../../prototipo-ui/cowork/Wagner/venda-v3.jsx)
ganhou o que segue. Tudo aqui é `[BACKLOG]`: nenhum teste cita ainda, e cada item vira `UC-V3xx` no
PR que trouxer o teste.

### Pipeline FSM real (#10206)

Fonte: `database/seeders/FsmProcessoVendaComProducaoSeeder.php` (11 etapas, 23 ações) e
`app/Domain/Fsm/Services/InitialStageResolver.php`.

- A venda nasce na etapa que o `InitialStageResolver` escolhe: cotação → `quote_sent`; venda paga → `paid`; venda a prazo ou parcial → `invoiced` → **UC-V400** e **UC-V401**. **[BACKLOG]** rascunho e proforma → `quote_draft` (a V3 ainda não grava rascunho nem proforma).
- **[BACKLOG]** A situação da venda mostra **todas** as ações que saem da etapa atual, cada uma com o papel exigido e os efeitos que vai disparar — não só "a próxima".
- **[BACKLOG]** Ação com papel que o perfil não tem aparece **negada**, com o nome do papel que falta (CU-SELL-21).
- **[BACKLOG]** "Emitir NF-e" não muda a etapa: grava o documento e a venda continua Faturada.
- **[BACKLOG]** O único reabrir do processo é `reabrir_para_revisao`, de "Aprovado pelo cliente" para "Orçamento enviado", e ele roda `LiberarReserva`.
- **[BACKLOG]** Pausar e retomar a produção leva a "Produção em espera" e volta para "Em produção" sem perder o histórico.
- **[BACKLOG]** Cancelar descreve a cascata antes de rodar e é **recusado** quando a venda já recebeu dinheiro (`CancelarVendaCascade`, [W] 2026-10-26). `[V0]`
- **[BACKLOG]** A edição trava durante a produção (`in_production`, `on_hold`, `ready_for_invoice`) e em concluída ou cancelada; faturada, paga e entregue seguem editáveis pelas travas da Edit.

### Dados da venda (#10207)

Fonte: `resources/views/sell/create.blade.php`.

- **[BACKLOG]** A venda tem **local** (`location_id`), e o estoque sai desse local. `[E0]`
- **[BACKLOG]** A **data da venda** (`transaction_date`) é editável; data diferente de hoje fica no histórico.
- **[BACKLOG]** **Pedido de venda vinculado** (`sales_order_ids`) lista só pedidos em aberto do cliente da venda e zera ao trocar de cliente. `[T0]`
- **[BACKLOG]** **Campos personalizados** da venda (`custom_field_1..4`) aparecem com o rótulo da configuração do business; campo sem rótulo não aparece.
- **[BACKLOG]** **Venda para exportação** (`is_export`) pede país de destino, UF e local de embarque.

### Itens: variação, lote, garantia e kit (#10208)

Fonte: `resources/views/sale_pos/product_row.blade.php`.

- **[BACKLOG]** Produto com **variação** (tamanho × cor) só entra na venda depois de escolhida a variação; preço, SKU e estoque vêm da variação. É o caso do vestuário. `[V0]` `[E0]`
- **[BACKLOG]** Produto com **lote** vem com o lote que vence antes já escolhido; o estoque conferido é o saldo do lote. `[E0]`
- **[BACKLOG]** **Garantia** por item, vinda do cadastro do produto; serviço não tem garantia.
- **[BACKLOG]** **Kit** mostra os componentes, a quantidade de cada um e quantos kits dá para montar; a venda baixa o estoque de cada componente, não do kit. `[E0]`

### Fechamento (#10209)

Fonte: `resources/views/sell/create.blade.php`.

- **[BACKLOG]** Cliente com **adiantamento** (`advance_balance`) usa o saldo como pagamento, até o que falta receber e nunca mais que o saldo. `[V0]`
- **[BACKLOG]** **Despesas da venda** (`additional_expense_key/value_1..4`): até 4, somadas no total depois do imposto. Conferido no protótipo: 1.115,40 + 25,00 = 1.140,40. `[V0]`
- **Entregador** (`delivery_person`) na entrega: feito, UC-V435.
- **[BACKLOG]** **Documentos da venda** (`sell_document`) anexados ficam com a venda e não saem no documento.

### Edição (#10210)

Fonte: `Edit.casos.md` (US-SELL-059).

- **[BACKLOG]** "Adicionar venda" e "Editar venda" abrem a V3.
- **[BACKLOG]** Venda com devolução abre travada, com o motivo na tela (UC-SEDIT-03).
- **[BACKLOG]** Passado o prazo de edição do business (`transaction_edit_days`), a venda abre travada (UC-SEDIT-04).

## Paridade para substituir Create e Edit — o que a V3 ainda não tem

A V3 só substitui as duas telas quando cumprir o contrato delas. Comparando `Create.casos.md` e
`Edit.casos.md` (lidos em `main @ 9874a36972`) com o protótipo depois do #10210, faltam os itens
abaixo. Cada um cita o UC de origem: é ele que diz o que "pronto" significa.

> **Atualização 2026-10-30, mesmo dia:** os itens de **Valor e estoque**, **Travas da edição** e
> **Venda de reparo** abaixo entraram no **protótipo** nos PRs #10212 (travas por nota, pagamento e
> cliente vencido), #10213 (ICMS ST, bonificação, sinal), #10214 (maquininha, duplicar) e #10215
> (venda de reparo). Continuam `[BACKLOG]` porque **o código da V3 ainda não faz** e nenhum teste
> cita — o protótipo mostra a forma e a regra, não prova o comportamento gravado.

### Valor e estoque — entram com dupla prova `[V0]`

- **[BACKLOG]** O total da venda inclui o **ICMS ST** do carrinho pela mesma conta da NF-e; total, vNF e título batem (UC-VST-01 a 06). Hoje o protótipo mostra ST por item, mas não soma no total.
- **[BACKLOG]** **Maquininha (TEF)**: o valor vai para a máquina, a aprovação traz bandeira, NSU e autorização, e o mesmo clique reenviado não cobra duas vezes (UC-TEF-01 a 07).
- **[BACKLOG]** **Sinal** da venda: vem do cliente, o vendedor pode trocar e ele vale para as OS da venda; acima de 100% é recusado (UC-SCOND-01 a 03).

### Travas da edição que vêm da Edit

- **[BACKLOG]** Com **NF-e autorizada**, itens, valores e cliente não mudam; a observação ainda se edita (UC-SEDIT-13, 14).
- **[BACKLOG]** NF-e **cancelada** não trava a venda; nota de outro business também não (UC-SEDIT-15, 17). `[T0]`
- **[BACKLOG]** Com **pagamento**, só os valores travam (UC-SEDIT-16).
- **[BACKLOG]** Alerta de **cliente vencido** mostra a dívida no valor certo (UC-SEDIT-10). `[V0]`

### Venda de reparo

- **[BACKLOG]** Venda aberta como reparo grava como reparo, com aparelho, atendimento, checklist pré-reparo e senha ou padrão do aparelho, e pode nascer de uma OS (UC-S03, S05, S06, S07).
- **[BACKLOG]** Editar venda de reparo mostra e salva a seção Reparo sem apagar as datas (UC-SEDIT-11, 12).

### O PDV rápido continua tela própria — decisão [W] 2026-10-30

[W], textual: *"acho que pode ter um POS dentro do sistema como era antes, ficava muito bom"*. A V3
substitui o cadastro (`Sells/Create`) e a edição (`Sells/Edit`); o PDV de balcão segue como tela
própria (NG-03). Por isso ficam **fora** da lista da V3, e com o PDV:

> **Decisão [W] 2026-12-17 — "A V2 vira o PDV".** O PDV de balcão é a própria `Sells/Create.tsx` (V2),
> servida só em `/pos/create`. Não nasce tela de PDV nova. No cutover (US-SELL-009), `/sells/create`
> passa a abrir esta tela (V3), e a edição sai de `Sells/Edit.tsx` para cá. Até lá, o item "Nova venda
> (V3)" do menu aparece só na biz=1 ([W]: *"Só biz=1"*).

- **Venda offline** (UC-VOFF-01 a 04): reenviar a mesma venda grava uma vez e baixa o estoque uma vez.
- Suspender venda, venda expressa, cédulas do caixa e vendas recentes do balcão (`disable_suspend`, `disable_express_checkout`, `cash_denominations`, `hide_recent_trans`).

## Permissões e configurações do business — o que a V3 precisa obedecer

Medido em `main @ 9874a36972`, nas views `sell/create`, `sale_pos/create` e parciais (`pos_form`,
`pos_form_totals`, `pos_form_actions`, `payment_modal`, `payment_row_form`, `product_row`) e nos
métodos `create/store/edit/update` de `SellController` e `SellPosController`. O protótipo hoje só
tem a permissão de editar preço, e a alçada de desconto (10%) e o piso de preço (85% da tabela)
estão **fixos**, quando deveriam vir da configuração. Cada linha abaixo vira caso com teste quando
a V3 passar a obedecer.

### Permissões (Spatie, por usuário ou papel)

- **[BACKLOG]** Abrir a tela exige `sell.create`, `direct_sell.access` ou `superadmin`; pedido de venda exige `so.create`. _(o preview já exige `sell.create` ou `superadmin`)_
- "Novo cliente" só aparece com `customer.create` → **UC-V394**.
- **[BACKLOG]** Preço do item só é editável com `edit_product_price_from_sale_screen` (`..._from_pos_screen` no PDV). _(o protótipo tem a chave, sem o nome real)_
- **[BACKLOG]** Desconto da linha só é editável com `edit_product_discount_from_sale_screen`.
- **[BACKLOG]** Número da fatura manual só com `edit_invoice_number`.
- Registrar pagamento na venda exige `sell.payments` → **UC-V396**. **[BACKLOG]** editar pagamento do PDV, `edit_pos_payment` (edição ainda não existe na V3).
- **[BACKLOG]** Imprimir exige `print_invoice`.
- Só aparecem as **tabelas de preço** que o usuário pode usar (`selling_price_group.{id}`) e o preço padrão só com `access_default_selling_price` → **UC-V397** `[V0]`.
- **[BACKLOG]** O **local da venda** lista só os locais permitidos ao usuário (`permitted_locations`). `[T0]` `[E0]`
- **[BACKLOG]** Editar exige `direct_sell.update`, `sell.update` ou `so.update` (UC-SEDIT-02).
- **[BACKLOG]** Venda de reparo exige `repair.create` / `repair.update` e o módulo Repair no pacote.

### Configurações do business (`pos_settings`, `common_settings`, cadastro)

- **[BACKLOG]** **Data da venda** editável só com `enable_transaction_date`.
- **Desconto da venda** some com `disable_discount` → **UC-V389**; o teto vem de `max_sales_discount_percent` → UC-V384. `[V0]`
- **[BACKLOG]** **Imposto do pedido** some com `disable_order_tax`; o padrão vem de `default_sales_tax` (a V3 gravando ainda não tem imposto do pedido). O desconto padrão de `default_sales_discount` → **UC-V389**. `[V0]`
- **Preço mínimo** (`enable_msp`) define o piso de preço, no lugar dos 85% fixos → **UC-V390**. `[V0]`
- **Vender sem estoque** só com `allow_overselling`; sem ele a quantidade acima do estoque bloqueia → **UC-V391**. `[E0]`
- **Comissionado** obrigatório com `is_commission_agent_required` → **UC-V387** (bloqueia a gravação). Escolher o comissionado na tela, pelo tipo de `sales_cmsn_agnt` → **UC-V395**.
- **Prazo de pagamento** obrigatório com `is_pay_term_required` → **UC-V387**.
- **[BACKLOG]** **Profissional por item** obrigatório com `is_service_staff_required`, e na própria linha com `inline_service_staff`.
- **[BACKLOG]** **Esquema e layout da fatura** visíveis só com `show_invoice_scheme` / `show_invoice_layout`.
- **[BACKLOG]** **Pedido de venda vinculado** só com `enable_sales_order`.
- **[BACKLOG]** **Rascunho**, **venda a prazo** e **venda recorrente** somem com `disable_draft`, `disable_credit_sale_button`, `disable_recurring_invoice`.
- **Arredondamento** do total segue `amount_rounding_method` → **UC-V392**. `[V0]`
- **[BACKLOG]** **Pontos**: só com `enable_rp`; nome, valor por ponto e pedido mínimo vêm de `rp_name`, `redeem_amount_per_unit_rp`, `min_order_total_for_redeem`. `[V0]`
- **[BACKLOG]** **Garantia** só com `enable_product_warranty`; **exportação** só com `is_enabled_export`.
- Lançar o mesmo produto de novo soma na linha ou abre linha nova, conforme `item_addition_method` → **UC-V388**.
- **[BACKLOG]** **Campos personalizados** usam os rótulos de `custom_labels`. _(o protótipo já faz)_

### Módulos ligados no pacote

- **[BACKLOG]** Tipos de serviço (`types_of_service`), profissional (`service_staff`), contas de pagamento (`account`), Repair (`repair_module`) e Oficina (`oficina_auto_module`) aparecem só com o módulo ligado. Mesas, cozinha e modificadores (`tables`, `kitchen`, `modifiers`) também entram na V3, por decisão [W] em 2026-11-03.
- **[BACKLOG]** **Restaurante na V3** (decisão [W] 2026-11-03, *"Sim, V3 cobre"*): com `tables` ligado a venda escolhe a mesa (`res_table_id`); com `service_staff`, o atendente (`res_waiter_id`); com `kitchen`, marca o pedido de cozinha (`is_kitchen_order`). Medido em 2026-11-03: a venda React de `/pos/create` não manda nenhum dos três (`grep res_table_id\|is_kitchen_order\|res_waiter_id` em `resources/js/Pages/Sells/` = 0), e por isso nenhum pedido da empresa 1 chega às telas React de Cozinha e Pedidos. Paridade com o PDV de restaurante.

## Fronteira que os testes desta tela devem preservar

Não é caso de uso desta tela, mas é o contrato que a existência dela serve — e o teste que o provar
pertence a `Sells/Create`, não aqui:

- `/pos/create` continua servido por `SellPosController@create` renderizando `Sells/Create`, **sem alteração de comportamento**, com esta tela existindo ao lado.

---

## Pendências declaradas

- **Revalidação de 2026-10-30 (G-6):** desde o `last_run` anterior (2026-08-27), `CreateV3.tsx` mudou só no comentário que aponta a âncora de design (#7224 e #7620). Nenhum comportamento da tela mudou, então os UCs acima seguem valendo como estavam.
- **Revalidação de 2026-11-03 (G-6):** desde 2026-10-30, `CreateV3.tsx` mudou só em quando os dois avisos "Preview de design — não grava" aparecem: agora somem quando a tela recebe `gravacao` (flag `useV3SellsGravar`, ligada para a empresa 1 em 2026-11-03), porque ali a tela grava pelos stores de produção. Sem `gravacao` os avisos seguem iguais. Nenhum UC acima cita os avisos; UC-V302 (nenhuma rota de escrita no controller do preview) segue valendo, pois a gravação usa os stores de produção, não rota do `SellsV3Controller`.
- **Revalidação de 2026-11-03, segunda (G-6):** com a gravação ligada, "Salvar como orçamento" passou a gravar e a venda e o orçamento da V3 passaram a nascer no pipeline (UC-V400 a UC-V402, novos). Sem `gravacao` o botão segue avançando o estágio em memória e nenhum UC anterior mudou; o payload da fixture ganhou `origem_tela`, e o vitest e o Pest do UC-V380 seguem comparando o mesmo total e o mesmo estoque.
- **Revalidação de 2026-11-21 (G-6):** `CreateV3.tsx` passou a guardar as duas notas da gaveta "Observações e produção" e a mandá-las na gravação (UC-V403, novo), e a passar quantas parcelas e quantos beneficiários de comissão a venda tem, para a gravação recusar com motivo (UC-V381, dois casos novos). Sem `gravacao` nada muda. Os demais UCs seguem valendo: o payload sem nota é o mesmo da fixture do UC-V380.
- **Revalidação de 2026-11-23 (G-6):** com `gravacao`, a tela deixou de mostrar dados de demonstração (UC-V404 a UC-V407, novos): o cliente padrão vem do cadastro, a entrega mostra só o valor do frete, a situação diz "Não gravada" e o detalhe do item não traz tributação fixa. O botão "Salvar como orçamento" passou a gravar sem conferir o papel de demonstração (UC-V401 segue igual: o payload e o estágio não mudam). Sem `gravacao` nada muda, e os controles de cada caso novo provam isso.
- **Revalidação de 2026-11-23, segunda (G-6):** com `gravacao`, a comissão deixou de usar a margem de 30% fixos, as parcelas deixaram de vir numeradas como "VD-2026" e o lançamento do item deixou de oferecer as informações adicionais de demonstração (UC-V408, novo). A gaveta de parcelas também deixou de mostrar conta de destino e plano de contas, que eram de demonstração (`CONTAS`, `PLANOS` em `parcelas-dominio.ts`) e que nenhum cadastro da empresa alimenta. Sem `gravacao` nada muda, e os controles provam isso.
- **Revalidação de 2026-11-24 (G-6):** o fechamento deixou de mostrar a nota de bastidor do pagamento (`payment_status=due`) e o parágrafo sobre o "porte da comissão"; o resumo da comissão passou a ser o da âncora, com as mesmas funções e bases da gaveta (`totaisComissao` é a mesma conta que a gaveta já recebia), e a condição de pagamento passou a mostrar código e nome (UC-V409, novo). Nenhum valor mudou: a gravação, o total e o payload são os mesmos, e o botão do resumo passou de "Configurar…" para "Configurar comissão" (o teste do UC-V408 acompanha).
- **Revalidação de 2026-11-24, segunda (G-6):** o topo passou a ser o `PageHeader` da âncora (sem o selo "V3"), os passos numerados passaram a ser 1 Cliente · 2 Itens · 3 Fechamento, com as gavetas sem número, e "Gravar venda" passou a se chamar "Finalizar venda" (UC-V410, novo). Só forma: a ação do botão, o payload e o total são os mesmos.
- **Revalidação de 2026-11-24, terceira (G-6):** a gaveta de comissão ganhou a forma da âncora: título "Comissão desta venda", faixa Bruto · Líquido · Margem no topo, um botão por tipo de beneficiário e rodapé só com "Fechar" (UC-V411, novo). Os testes do UC-V408 e do UC-V409 acompanham o título e o botão novos. Nenhum valor muda: as contas são as mesmas funções do domínio.
- **Revalidação de 2026-11-24, quarta (G-6):** o passo Itens ganhou "Consultar produto… F3" e o atalho F3, que abrem a busca do passo 2 em tabela e lançam o item escolhido pelo mesmo lançamento (UC-V412, novo). Nenhum valor muda: o preço exibido é o que a busca já trazia e o lançamento calcula como antes.
- **Revalidação de 2026-11-24, quinta (G-6):** gravando, a Situação passou a listar as etapas do processo `venda_com_producao` desta empresa, que o servidor manda em `gravacao.etapas` (UC-V414, novo). Antes mostrava só o texto. Nenhum valor muda.
- **Revalidação de 2026-11-24, sexta (G-6):** as colunas que existem nos dois catálogos ganharam o nome e o grupo da âncora, com as chaves mantidas (UC-V415, novo). O teste do UC-V367 acompanha "R$ valor" e "R$ total". Nenhum valor muda.

- Testes: **5 arquivos**, em **duas lanes**.
  - `tests/Feature/Sells/SellsCreateV3ContratoTest.php` (UC-V301/302/303), na allowlist da lane `Pest (Sells · MySQL)`. **Executado e verde** no [run 31203571574](https://github.com/wagnerra23/oimpresso.com/actions/runs/31203571574) (CI; a lane nunca roda local · [ADR 0062](../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md)), com veredito no manifesto do G-7.
  - `tests/js/{parcelas,item-fiscal,comissao,colunas}-dominio.test.ts` (UC-V330..V366 — 29 UCs, **70 testes**), na lane [`sells-v3-dominio-gate.yml`](../../../../.github/workflows/sells-v3-dominio-gate.yml). **Verde local (70/70); sem run de CI ainda** — a lane nasceu junto com esta promoção.
- ⚠️ **Os 29 UCs de domínio estão 🧪, não ✅, e isso é literal:** o veredito deles ainda **não** existe no manifesto do G-7. Ele chega quando a lane rodar em `main` e o [`casos-results-publish.yml`](../../../../.github/workflows/casos-results-publish.yml) (cron 07:30 BRT) colher o JUnit. Só **depois** disso alguém pode flipar para ✅ — e o flip é edição consciente deste arquivo, porque o publisher escreve o manifesto, nunca o `casos.md`. Declarar ✅ antes vira `status:unverified` e **derruba o casos-gate (required)**.
- ⚠️ **Antes desta promoção os 4 specs rodavam em ZERO lanes** (medido 2026-08-11: `rg --hidden` pelos 4 nomes no repo inteiro não devolve nenhum `.github/workflows`). Eram 70 testes verdes que o CI nunca executou — verde-por-não-execução (LC-13). A lane foi criada no mesmo PR justamente porque promover UC apoiado em teste que ninguém roda fabrica cobertura com o gate verde.
- O que os 32 UCs **não** cobrem: nada de auth, permissão, render, persistência ou fiação de UI (`disabled`, rótulo, mensagem). São contrato de **roteamento/fronteira** (V301..V303) e de **lógica de domínio pura** (V330..V366) — os itens de `[BACKLOG]` acima seguem sem prova, e os resíduos por onda dizem exatamente qual metade ficou de fora.
- Smoke real de tela: pendente. O RUNBOOK ([`RUNBOOK-create-v3.md`](../../../../memory/requisitos/Sells/RUNBOOK-create-v3.md) §F4) prevê smoke em staging; nada disso rodou.
- Tenant de teste é o fictício **98** ([ADR 0358](../../../../memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)) — `biz=4` é proibido em teste, fixture ou smoke.

---

## Núcleo da gráfica V3 — F1: orçamento com medidas, reaberto na V3 (US-SELL-081)

Resultado esperado: com a flag `useV3SellsGravar` ligada, a gráfica grava o orçamento (ex.: 2 peças de 3 × 2 m), reabre na V3 (`/sells/{id}/edit-v3`, sem flag desde [W] 2026-12-13), transforma em venda, e as medidas e os dados de produção continuam em cada linha. Estoque e Financeiro não mudam de código: a gravação e a conversão passam pelos caminhos que já existem (`POST /pos`, `PUT /pos/{id}`).

## UC-V417 · A gravação da V3 leva as medidas e a produção de cada linha

**Status:** 🧪 — `tests/Feature/Sells/SellsEditV3MedidasContratoTest.php` (2 testes, lane `Pest (Sells · MySQL)`) e `tests/js/medidas-linha-dominio.test.ts` (3 testes, lane `sells-v3-dominio-gate`); sem veredito no manifesto ainda.

- **Dado** a gravação ligada e um item lançado com medidas (peças, altura, largura → área) e com tipo de impressão, local da aplicação ou funcionário,
- **Quando** o operador grava a venda ou o orçamento,
- **Então** o payload leva `producao_linhas[]` alinhado com `products[]` (nulo na linha comum), e o store grava em `sell_line_producao` uma linha por linha da venda, com `business_id` e `transaction_id`.
- **E** funcionário de outra empresa não entra (fica nulo, com aviso no log).
- **E** só o ramo `origem_tela` do `SellPosController@store` grava medidas: sem a marca da V3 (Create, Blade, PDV) nada muda.
- **E** venda sem medida nenhuma sai com o payload de sempre, sem a chave (a fixture do UC-V380 segue igual).
- **E** item com medidas nunca soma em linha já existente: cada lançamento é uma linha.

Valor: a quantidade continua a área que o lançamento calculou; as medidas vão à parte e não entram em preço, desconto nem total.

## UC-V418 · A leitura das medidas é por empresa

**Status:** 🧪 — `tests/Feature/Sells/SellsEditV3MedidasContratoTest.php` (1 teste, lane `Pest (Sells · MySQL)`); sem veredito no manifesto ainda.

- **Dado** medidas gravadas na empresa A,
- **Quando** alguém lê com `MedidasDaLinhaV3::daLinha($businessId, $sellLineId)` ou `daVenda($businessId, $transactionId)`,
- **Então** só recebe as medidas se o `business_id` for o da linha; com outra empresa recebe nulo ou lista vazia.

É a leitura que a frente seguinte (ordem de produção) usa.

## UC-V419 · O orçamento reabre na V3 com as medidas e grava pelo update que já existe

**Status:** 🧪 — `tests/Feature/Sells/SellsEditV3MedidasContratoTest.php` (4 testes, lane `Pest (Sells · MySQL)`) e `tests/js/medidas-linha-dominio.test.ts` (1 teste, lane `sells-v3-dominio-gate`); sem veredito no manifesto ainda.

- **Dado** um orçamento gravado com medidas (sem flag: ligado para todas as empresas em 2026-12-13),
- **Quando** o operador abre `/sells/{id}/edit-v3`,
- **Então** a V3 abre com cliente, local, itens, medidas, funcionário, local da aplicação, tipo de impressão, notas, desconto e frete da venda.
- **E** ao salvar, a tela manda `PUT /pos/{id}` com `origem_tela`, o id de cada linha gravada e números em texto pt-BR; o update regrava as medidas (muda a linha alterada, apaga a da linha removida, cria a da linha nova).
- **E** a rota abre sem flag nenhuma ligada; orçamento de outra empresa ou inexistente, 404; sem `direct_sell.update`/`so.update`, 403; local que o usuário não alcança, 403.
- **E** venda que não é rascunho (salvo a fechada por medida, UC-V467), ou com linha que a V3 ainda não edita (combo, modificador, sub-unidade, desconto com valor e sem tipo gravado), vai para o editor atual (`SellController@edit`). Desconto da linha em R$ abre na V3 desde o UC-V441.

## UC-V420 · Transformar o orçamento reaberto em venda mantém as medidas em cada linha

**Status:** 🧪 — `tests/Feature/Sells/SellsEditV3MedidasContratoTest.php` (2 testes, lane `Pest (Sells · MySQL)`) e `tests/js/medidas-linha-dominio.test.ts` (2 testes, lane `sells-v3-dominio-gate`); sem veredito no manifesto ainda.

- **Dado** o orçamento reaberto na V3 e o usuário com permissão de vender,
- **Quando** clica "Transformar em venda",
- **Então** o mesmo `PUT /pos/{id}` muda o status para `final`, pede número de venda novo (`invoice_no` vazio), baixa o estoque pelo caminho de sempre e as medidas ficam em cada linha.
- **E** sem pagamento na tela a conversão é venda a prazo. Com pagamento, a conversão o lança desde o UC-V440 (antes recusava com motivo); salvar o orçamento não lança pagamento.
- **E** sem a marca da V3, o update (Edit, Blade) não mexe nas medidas gravadas.

## UC-V421 · Gráfica virtual: a jornada inteira, do orçamento ao recebimento, medida passo a passo

**Status:** 🧪 — `tests/Feature/Sells/GraficaVirtualJornadaTest.php` (1 teste, lane `Pest (Sells · MySQL)`): verde na run de 2026-12-13 (commit 272c76f7), média 8,70 de 10, com 3 lacunas medidas (área, preço e desconto de 3 casas; venda final que fica em Orçamento; baixa que não marca a venda paga). As três foram fechadas no mesmo PR (sem run nova ainda): área, preço e desconto de 3 casas pelo UC-V423 (o passo 2b vira obrigatório); a venda final em Orçamento pelo UC-V422 (o passo 4 exige Aprovado com 1 OS por item e o 5 confere que não há como aprovar de novo nem duplicar OS); a baixa pelo UC-SH-19 (Sells/Index.casos.md; o passo 8 confere `payment_status = paid`). Sem veredito no manifesto ainda.

Pedido do [W] (2026-12-13): "criar uma gráfica virtual, fazer as operações esperadas, testar todas e medir tudo".

- **Dado** a gráfica virtual no tenant fictício 98 (nunca 4 nem 1), com o modelo de fluxo `grafica` aplicado pela tela de Fluxos, a Produção no pacote, lona e adesivo com estoque, um roteiro ligado à lona e o roteiro padrão marcado pela tela da Produção,
- **Quando** ela faz, pelas rotas que a tela chama: orçamento na V3 com medidas → gaveta "Abrir na V3" → transforma em venda, o que aprova no processo do modelo (UC-V422) → painel da produção e cartões do gerente → pronto para faturar → baixa do título no Financeiro,
- **Então** cada passo confere o resultado (valor à mão 141,60; estoque da lona 50 → 48,08; 1 OS por item com roteiro e medidas; "1 OS por produto" não duplica; checklist diz o que falta e onde; a receber zera com a baixa).
- **E** nada sai para fora: nenhum WhatsApp, e-mail, notificação, chamada HTTP, NF-e ou NFS-e (a nota continua manual).
- **E** cada passo é medido (tempo em ms, consultas SQL, nota de 0 a 10 pela regra do docblock do teste) e a tabela sai no log do CI com o prefixo `GRAFICA-VIRTUAL`.
- **E** o que o sistema ainda não faz entra na tabela como lacuna, com nota baixa e a causa; nunca como verde fingido. O teste só fica vermelho por passo obrigatório que falhou.

### Revalidação de 2026-12-13 (G-6)

`CreateV3.tsx` passou a mandar `producao_linhas` quando algum item tem medidas ou produção (UC-V417), a oferecer os funcionários da empresa no lançamento gravando (`gravacao.funcionarios`) e a abrir em modo edição quando recebe `edicao` (UC-V419/V420). Sem `edicao` e sem medidas, o payload e os UCs anteriores seguem iguais; o UC-V416 ganhou a nota de que os três campos agora vão à parte.

## UC-V422 · Transformar o orçamento em venda aprova no processo do modelo

**Status:** 🧪 — `tests/Feature/Sells/SellsEditV3ConverterAprovaContratoTest.php` (3 testes, lane `Pest (Sells · MySQL)`) e passos 4 e 5 do `GraficaVirtualJornadaTest.php` (UC-V421). NASCE SEM RUN: sem veredito no manifesto ainda.

Âncora: a lacuna medida no passo 4 da gráfica virtual (UC-V421) — "Transformar em venda não avança o processo do modelo: a venda final fica na etapa Orçamento até alguém aprovar".

- **Dado** um orçamento da V3 (rascunho marcado como cotação) de empresa com modelo de fluxo que produz por OS e vai direto de Orçamento a Aprovado (cv-pequena, grafica), na etapa "Orçamento" do processo de venda do modelo, e o usuário com o papel que aprova,
- **Quando** clica "Transformar em venda" (`PUT /pos/{id}` com `origem_tela=venda_v3` e status `final`),
- **Então** a mesma gravação roda a ação da etapa atual com destino "Aprovado" — a que `GET /api/sells/{id}/fsm-actions` lista e o botão de aprovar executa — pelo mesmo motor (`ExecuteStageActionService`): a venda fica em Aprovado, o histórico (`sale_stage_history`) registra a ação e o usuário, e depois do commit nasce 1 OS do PCP por item (gancho do ProducaoServiceProvider), como no botão.
- **E** venda final editada de novo não roda a ação outra vez: só age quando a venda era orçamento antes desta gravação e está em "Orçamento"; aprovação e OS não duplicam.
- **E** quem não pode aprovar (a `StageActionPolicy` do botão diz não) converte a venda normalmente e a etapa fica em Orçamento; editar essa venda final depois não aprova.
- **E** empresa sem processo (processo desativado, `current_stage_id` nulo) ou no `venda_com_producao` (etapas quote_*, sem "Orçamento"), e modelo sem ação direta de Orçamento para Aprovado (o cv-pcp passa por Enviado), convertem como antes, sem mudar a etapa.
- **E** sem a marca da V3 (Edit, Blade, PDV) nada muda. Sem flag (decisão [W]: sem flags).

Valor: nada muda em valor, estoque ou pagamento; a conversão continua a do UC-V420.

## UC-V423 · Número de 3 casas da V3 grava como digitado, não como milhar

**Status:** 🧪 — `tests/Unit/Utils/NumUfHeuristicPtBRTest.php` (casos novos + varredura float × texto pt-BR) e o passo 2b do `GraficaVirtualJornadaTest.php` (UC-V421), agora obrigatório. NASCE SEM RUN: sem veredito no manifesto ainda.

Âncora: a lacuna medida no passo 2b da gráfica virtual — a V3 posta quantidade, preço e desconto como número JSON, e o `num_uf` do store lia "ponto + 3 dígitos" como milhar: 1,125 m² gravava 1125, preço 12,345 gravava 12345 e desconto 3,333% gravava 3333%. O total da venda ficava certo, então as linhas não batiam com ele. Conserto com o sim do [W] (13/12/2026), REGRA MESTRE.

- **Dado** um orçamento ou venda da V3 com área 0,75 × 1,50 m = 1,125 m², preço 12,345 ou desconto de linha 3,333%,
- **Quando** a V3 grava (`POST /pos` com os valores como número JSON),
- **Então** a linha grava 1,125 / 12,345 / 3,333 — o `num_uf` devolve número nativo (int/float) como veio, sem passar pela heurística de texto.
- **E** texto continua pela heurística pt-BR de sempre: "1.125" é milhar (1125), "1,125" é 1,125, "80.00" é 80.
- **E** o mesmo número dá o mesmo valor venha como float ou como texto pt-BR com vírgula (segunda prova).
- **E** a soma das linhas (quantidade × preço com desconto) bate com o total gravado.

Valor: muda só o que número nativo grava: antes 1.125 → 1125, 12.345 → 12345, 3.333 → 3333, 1234.567 → 1234567; depois igual ao enviado. Número com 1, 2 ou 4+ casas já gravava certo e não muda. Dado já gravado não é corrigido aqui: a lista das linhas suspeitas vem antes, para o [W] ver.

## UC-V424 · Preço unitário guarda até 10 casas, como a NF-e

**Status:** 🧪 — passo 2c do `GraficaVirtualJornadaTest.php` (UC-V421), obrigatório: grava 1,1234 × 12,3456789012 pela V3 e confere as 10 casas no banco e a escala das colunas de preço da venda e da compra. NASCE SEM RUN: sem veredito no manifesto ainda.

Âncora: pergunta do [W] (13/12/2026) — "até quantas casas decimais? Isso é importante na nota de importação". O leiaute da NF-e aceita 4 casas em qCom/qTrib e 10 em vUnCom/vUnTrib; o banco guardava o preço unitário da venda e da compra com 4 (decimal(22,4)) e a NF-e de entrada própria saía com o unitário em 2 casas.

- **Dado** uma linha com quantidade de 4 casas e preço unitário de 10 casas (unitário convertido de moeda estrangeira, como numa nota de importação),
- **Quando** a V3 grava (`POST /pos`) ou a compra grava a linha,
- **Então** o preço unitário fica com as 10 casas (`transaction_sell_lines.unit_price_before_discount/unit_price/unit_price_inc_tax` e `purchase_lines.pp_without_discount/purchase_price/purchase_price_inc_tax` em decimal(28,10)).
- **E** a quantidade continua com 4 casas, o limite da NF-e.
- **E** a NF-e de entrada própria (`NFeEntradaService`) leva o unitário com 10 casas em vUnCom e vUnTrib; vProd continua com 2.

Valor: nenhum valor gravado muda — as colunas só ganham casas à direita (as 18 casas inteiras de antes ficam). Linhas novas com mais de 4 casas no unitário deixam de ser arredondadas. Não cobre a NF-e de importação com DI e adições, que o oimpresso ainda não emite.

## UC-V425 · Casas decimais da quantidade e do preço unitário por empresa

**Status:** 🧪 — `tests/Feature/Sells/CasasDecimaisPorEmpresaTest.php` (ajuste salvo em Configurações > Empresa, config da venda e casas da nota) e `tests/js/casas-decimais-empresa.test.ts` (formatação e envio). NASCE SEM RUN: sem veredito no manifesto ainda.

Âncora: pedido do [W] (14/12/2026) — "isso deve ser configurável por empresa", aprovado com "Pode seguir". Leiaute NF-e 4.00 (`tiposBasico_v4.00.xsd`): qCom/qTrib de 0 a 4 casas, vUnCom/vUnTrib de 0 a 10, vProd e totais com 2 exatas. Rejeição 629 (NT 2011.004): round(qCom × vUnCom, 2) tem de dar vProd, com folga de um centavo.

- **Dado** a empresa com "Casas decimais da quantidade" (0 a 4, ajuste que já existia) e "Casas decimais do preço unitário" (2 a 10, novo) em Configurações > Empresa,
- **Quando** o operador lança ou edita um item na Venda V3,
- **Então** a quantidade e o unitário ficam nas casas da empresa ao lançar e ao sair da célula; o que a tela mostra é o que grava, e a edição não corta o unitário em 4 casas.
- **E** os totais (linha, venda, pagamentos) seguem com 2 casas.
- **E** a NF-e e a NF-e de entrada própria saem com qCom/qTrib e vUnCom/vUnTrib nas casas da empresa, subindo até 4 e 10 só quando o valor gravado tem mais casas (nunca corta, contra a 629).
- **E** empresa que nunca escolheu o unitário fica como antes: a V3 mostra 2 casas e a nota sai com até 10. A quantidade passa a seguir o ajuste que a empresa já tinha (padrão 2).

Valor: nenhum valor gravado muda. Na tela, a quantidade e o unitário passam a ser arredondados nas casas da empresa ao lançar (antes, sempre 2). Na nota, só muda o número de casas escrito (ex.: qCom "2.0000" vira "2.00" numa empresa de 2 casas); o valor e os totais são os mesmos.

## UC-V426 · "Consultar produto… F3" mostra a categoria do cadastro, gravando

**Status:** 🧪 — `tests/js/sells-v3-consulta-produto.test.tsx` (render, verde local em 2026-12-17) e `tests/Feature/Sells/SellsCreateV3CategoriasContratoTest.php` (lane `Pest (Sells · MySQL)`, sem run ainda). Sem veredito no manifesto ainda.

Âncora: decisão do [L] (17/12/2026) — "completar o F3 (dados reais nessas colunas e um filtro por categoria) e depois tirar o Procurar na lista". Coluna "Categoria" da `ConsultaProduto` de `prototipo-ui/cowork/Wagner/venda-v3.jsx`.

- **Dado** a venda gravando e uma busca de produto com 2 letras ou mais,
- **Quando** a busca do `/products/list` devolve os produtos,
- **Então** a tela pede a categoria desses produtos a `GET /sells/create-v3/categorias-de-produtos` (só leitura, só do business da sessão) e a coluna "Categoria" do F3 mostra o nome do cadastro.
- **E** produto sem categoria, ou de outra empresa, fica com travessão; a rota não devolve nada de outro business (Tier 0).
- **E** o EAN é o UC-V453; o código de fábrica, que vem na mesma resposta, o UC-V454; o filtro, o UC-V455.

Valor: nenhum. Preço, estoque e variação continuam os do `/products/list`.

## UC-V427 · O prazo de pagamento começa no do cliente e o vendedor troca só nesta venda

**Status:** 🧪 — `tests/js/sells-v3-prazo-editavel.test.tsx` (domínio e tela, verde local em 2026-12-17). Sem veredito no manifesto ainda.

Âncora: decisão do [L] (17/12/2026) — "seguir a tela atual": número + dias/meses, como a `Sells/Create.tsx` (`pay_term_number`/`pay_term_type`), em vez da lista do protótipo, porque "30/60" são duas datas e o prazo guarda uma só (duas datas é o "Parcelar…").

- **Dado** a venda gravando e o cliente com prazo no cadastro (ou a venda reaberta com prazo),
- **Quando** o operador abre "Observações e produção",
- **Então** "Prazo de pagamento" mostra o número e "dias"/"meses" desse prazo, e diz qual é o prazo do cadastro.
- **Quando** troca o número ou a unidade,
- **Então** "Finalizar venda" e "Salvar como orçamento" mandam o prazo trocado em `pay_term_number`/`pay_term_type`; o cadastro do cliente não muda. Vazio é à vista. Trocar de cliente volta a seguir o prazo do cliente novo.
- **E** sem gravar, o prazo segue só como texto do cadastro.

Valor: nenhum valor muda. O prazo define o vencimento do que ficar a receber, pelo mesmo campo da tela de venda atual.

## UC-V428 · O detalhe do destinatário mostra os dados fiscais do cadastro

**Status:** 🧪 — `tests/js/sells-v3-cliente-dados.test.tsx` (tela, verde local em 2026-12-17) e `tests/Feature/Sells/SellsCreateV3ClienteDadosContratoTest.php` (lane `Pest (Sells · MySQL)`, sem run ainda). Sem veredito no manifesto ainda.

Âncora: decisão do [L] (17/12/2026) — "dados de leitura do cliente: pode seguir". Grade de "Detalhes do destinatário" da `VendaV3Create` de `prototipo-ui/cowork/Wagner/venda-v3.jsx` (inscrição municipal, marcadores fiscais, "Abrir cadastro completo").

- **Dado** a venda gravando, com o cliente padrão ou um cliente escolhido na consulta,
- **Quando** o cliente da venda é definido,
- **Então** a tela lê `GET /sells/create-v3/clientes/{id}/dados` (só leitura, só do business da sessão) e "Detalhes do destinatário" mostra CNPJ/CPF, inscrição estadual, inscrição municipal, situação de ICMS, e-mail, e-mail da NF-e e o marcador do ISS ("ISS retido" / "ISS não retido").
- **E** "Abrir cadastro completo" abre o cadastro do cliente numa aba nova.
- **E** campo vazio no cadastro, ou leitura que falha, fica com travessão; cliente de outra empresa, ou contato que é só fornecedor, é 404 (Tier 0).
- **E** sem gravar, nada é buscado.

Valor: nenhum. Só leitura do cadastro.

## UC-V429 · Salvar o orçamento reaberto mantém o transporte

**Status:** 🧪 — `tests/js/sells-v3-entrega-reaberta.test.tsx` (gaveta, verde local em 2026-12-18) e `tests/Feature/Sells/SellsEditV3TransporteContratoTest.php` (lane `Pest (Sells · MySQL)`, sem run ainda). Sem veredito no manifesto ainda.

Âncora: decisão do [L] (18/12/2026) — "segue com o conserto do transporte na edição". O defeito: a V3 gravava frete por conta, placa, UF, volumes, espécie e pesos ao criar a venda, mas ao salvar o orçamento reaberto o `PUT /pos/{id}` não gravava essas colunas, e a gaveta reabria no padrão.

- **Dado** um orçamento da V3 gravado com transporte (frete por conta, transportadora, placa, UF, volumes, espécie, numeração, pesos, status da remessa, rastreio, endereço e recebedor),
- **Quando** ele é reaberto em `/sells/{id}/edit-v3`,
- **Então** a gaveta "Entrega e frete" abre com o que foi gravado, não com o padrão.
- **E** salvar o orçamento grava o transporte que mudou na tela.
- **E** quem salva sem mandar o transporte (a tela atual, a API, o WooCommerce) não apaga o que estava gravado.
- **E** venda sem transporte reabre como "sem ocorrência de transporte".

Valor: nenhum. O frete (dinheiro) segue em `shipping_charges`, pela cadeia de sempre.

## UC-V430 · Renavam, modalidade, UF de destino e coleta são gravados na venda

**Status:** 🧪 — `tests/js/sells-v3-entrega-reaberta.test.tsx` (gaveta, verde local em 2026-12-18) e `tests/Feature/Sells/SellsEditV3TransporteContratoTest.php` (lane `Pest (Sells · MySQL)`, sem run ainda). Sem veredito no manifesto ainda.

Âncora: decisão do [L] (18/12/2026) — "mantém as colunas Renavam, modalidade, UF de destino, código e data da coleta. Não é padrão da NF-e, mas algumas empresas podem precisar dessas informações." Campos da gaveta "Entrega e frete" da âncora `sells-entrega.jsx`, que com a gravação ligada ficavam escondidos por não terem onde gravar.

- **Dado** a venda gravando, com transporte (frete por conta diferente de "sem ocorrência"),
- **Quando** o operador preenche Renavam, modalidade, UF de destino, código e data da coleta,
- **Então** os cinco campos são gravados na venda (colunas próprias em `transactions`, criadas pela migration `2026_12_18_000001`) ao criar e ao salvar o orçamento reaberto, e voltam à gaveta ao reabrir.
- **E** o Renavam guarda só os dígitos (até 11); a UF de destino é opcional ("Não informada").
- **E** data da coleta que não existe (ex.: 31/02) não é gravada, e a gaveta avisa "Data da coleta inválida".
- **E** com "sem ocorrência de transporte" os cinco campos vão vazios.

Valor: nenhum. Não são campos da NF-e e não entram em total nem em estoque.

## UC-V431 · A gaveta de entrega oferece as 27 UFs

**Status:** 🧪 — `tests/js/sells-v3-entrega-reaberta.test.tsx` (verde local em 2026-12-18). Sem veredito no manifesto ainda.

Âncora: pedido do [L] (18/12/2026) — "completa a lista de UF com os 27 estados". A lista vinha da âncora com 9 UFs (SC, PR, RS, SP, RJ, MG, BA, GO, DF), e uma venda para outro estado não tinha como escolher a UF.

- **Dado** a gaveta "Entrega e frete",
- **Quando** o operador abre a UF do veículo, a UF de destino do transporte ou a UF do endereço de entrega,
- **Então** as três listas trazem as 27 UFs, em ordem alfabética.
- **E** venda nova continua sugerindo SC no veículo e no endereço, como antes.
- **E** orçamento gravado com UF fora das 9 antigas (ex.: AM, TO) reabre com ela.

Valor: nenhum.

## UC-V432 · A UF de destino do DIFAL oferece as 27 UFs

**Status:** 🧪 — `tests/js/item-tributacao.test.tsx` (verde local em 2026-12-18). Sem veredito no manifesto ainda.

Âncora: pedido do [L] (18/12/2026) — "completa também a lista de UF do DIFAL". A lista vinha da âncora com 9 UFs (PR, SP, RJ, MG, RS, BA, PE, GO, DF), e um item vendido para outro estado não tinha como escolher a UF de destino.

- **Dado** o detalhe do item, aba Tributação, com o ICMS aberto,
- **Quando** o operador liga o DIFAL e abre "UF de destino",
- **Então** a lista traz as 27 UFs, em ordem alfabética.
- **E** ao ligar o DIFAL, a UF sugerida continua sendo PR, como antes.

Valor: nenhum. A UF de destino não entra no cálculo do DIFAL (que usa só as alíquotas) e não é gravada na venda.

## UC-V433 · Gravando, o detalhe do item tem as abas cujo dado a venda grava

**Status:** 🧪 — `tests/js/sells-v3-item-gravando.test.tsx` (tela, 6 testes, verde local em 2026-12-18) e `tests/Feature/Sells/SellsEditV3MedidasContratoTest.php` (lane `Pest (Sells · MySQL)`, sem run ainda). Sem veredito no manifesto ainda.

Âncora: decisão do [L] (18/12/2026) — "segue com as abas do Detalhes do item", sobre a recomendação de liberar as abas cujo dado grava e esconder as outras. Abas do drawer `sells-item-detail.jsx` em `prototipo-ui/cowork/Wagner/venda-v3.jsx`.

- **Dado** a venda gravando e um item na venda,
- **Quando** o operador abre o detalhe do item (pela lupa ou por "Impostos"),
- **Então** as abas são **Geral**, **Produção** e **Observação**, com o aviso do UC-V407; "Impostos" abre em Geral.
- **E** Geral mostra código, descrição, unidade, as medidas do lançamento (peças, altura, largura, área) e os valores da linha, só para leitura. Espessura, tipo de preço e a comissão por item não aparecem: não têm onde gravar.
- **E** em Produção o operador escolhe o tipo de impressão e o local de aplicação ("Não informado" limpa), e a escolha vai para a linha e daí para `producao_linhas` (UC-V417). O funcionário vinculado aparece só para leitura: ele vem do lançamento. Os demais campos de produção são o UC-V449.
- **E** em Observação, a observação do item (a que sai no documento do cliente) vai em `products[].sell_line_note`, sem espaços nas pontas; vazia, a chave não vai. A observação interna é o UC-V450.
- **E** reaberto o orçamento (UC-V419), a observação volta na linha (`nota`); salvo sem ela, o `sell_line_note` fica vazio.
- **E** sem a gravação, o detalhe segue com as 7 abas da cena.

Valor: nenhum. Medidas, quantidade e preço ficam só para leitura no detalhe, e o teste confere que quantidade e preço enviados não mudam; o total do orçamento reaberto segue 130,00 no Pest.

Gravando, o lançamento não oferece local nem impressão (UC-V408), então o detalhe do item é onde o operador os informa.

## UC-V434 · ANTT, marca dos volumes e previsão de entrega são gravados na venda

**Status:** 🧪 — `tests/js/sells-v3-entrega-nfe.test.tsx` (gaveta, verde local em 2026-12-18) e `tests/Feature/Sells/SellsEditV3TransporteContratoTest.php` (lane `Pest (Sells · MySQL)`, sem run ainda). Sem veredito no manifesto ainda.

Âncora: pedido do [L] (18/12/2026) — "segue com os campos de entrega", sobre a proposta de gravar ANTT/RNTRC e marca (do grupo de transporte da NF-e) e a previsão de entrega (coluna padrão `delivery_date`). Campos da gaveta "Entrega e frete" da âncora `sells-entrega.jsx`, que com a gravação ligada ficavam escondidos, com o aviso "ainda não são gravados pela nova venda".

- **Dado** a venda gravando, com transporte (frete por conta diferente de "sem ocorrência"),
- **Quando** o operador preenche ANTT/RNTRC, marca dos volumes e previsão de entrega,
- **Então** a venda grava `rntc` (até 20 caracteres) e `marca_volumes` (até 60), colunas criadas pela migration `2026_12_18_000002`, e a previsão em `delivery_date`, ao criar e ao salvar o orçamento reaberto; os três voltam à gaveta ao reabrir.
- **E** o cadastro de transportadoras não tem ANTT, então ele se digita na venda; transportadora que traga ANTT preenche o campo.
- **E** previsão de entrega que não existe (ex.: 31/02) não é gravada, e a gaveta avisa "Previsão de entrega inválida".
- **E** com "sem ocorrência de transporte" os três vão vazios.
- **E** edição que não manda as chaves novas (ex.: a tela antiga) não apaga o que estava gravado.
- O aviso de campos não gravados saiu da gaveta.

Valor: nenhum. Não entram em total nem em estoque.

## UC-V435 · O entregador escolhido na gaveta de entrega é gravado na venda

**Status:** 🧪 — `tests/js/sells-v3-entregador.test.tsx` (gaveta) e `tests/Feature/Sells/SellsEditV3TransporteContratoTest.php` (lane `Pest (Sells · MySQL)`, sem run ainda). Sem veredito no manifesto ainda.

Âncora: pedido do [L] (21/12/2026) — "Entregador", da fila de ligações da V3. Campo "Entregador" da gaveta "Entrega e frete" em `prototipo-ui/cowork/Wagner/venda-v3.jsx`, e `delivery_person` de `resources/views/sell/edit.blade.php`.

- **Dado** a venda gravando, com transporte (frete por conta diferente de "sem ocorrência"),
- **Quando** o operador escolhe o entregador, entre "Status da remessa" e "Previsão de entrega",
- **Então** a lista traz os usuários da empresa (a mesma da tela de Remessas) e a venda grava o escolhido em `delivery_person`, ao criar e ao salvar o orçamento reaberto; ele volta à gaveta ao reabrir, e "—" limpa.
- **E** `[T0]` o servidor só aceita usuário da própria empresa; de outra, grava vazio.
- **E** entregador excluído do cadastro continua aparecendo com o nome no orçamento reaberto, e salvar não o apaga.
- **E** trocar para "sem ocorrência de transporte" tira o entregador; venda que já veio assim mantém o que outra tela gravou.
- **E** edição que não manda a chave nova (ex.: a tela antiga) não mexe no gravado.

Valor: nenhum. Não entra em total, comissão nem estoque.

## UC-V436 · Gravando, o plano de parcelas vira um título a receber por parcela, com forma e conta de destino

**Status:** 🧪 — `tests/js/sells-v3-plano-parcelas.test.ts` (montagem do envio) e `tests/Feature/Sells/SellsPlanoDeParcelasContratoTest.php` (lane `Pest (Sells · MySQL)`, sem run ainda) e, para a conta em que o dinheiro entra, `tests/Feature/Sells/SellsRecebeNaContaDaParcelaContratoTest.php` (mesma lane). Sem veredito no manifesto ainda.

Âncora: pedido do [L] (21/12/2026) — "conta de destino e tipo de pagamento das parcelas", da fila de ligações da V3; escopo "gravar o plano" escolhido pelo [W] no mesmo dia. Gerador e tabela de parcelas de `prototipo-ui/cowork/Wagner/venda-v3.jsx` (seção `sells-parcelas.jsx`), e a dependência descrita no `RUNBOOK-create-v3.md` §Preparação do fechamento ("gravação atômica do plano no Financeiro, com idempotência, datas/contas reais e dupla prova").

- **Dado** a venda gravando e as contas do Financeiro da empresa na tela,
- **Quando** o operador gera as parcelas,
- **Então** a gaveta mostra "Caixa / conta de destino" com as contas da empresa e "Sem conta de destino"; a tabela e a edição da parcela mostram a conta; o plano de contas segue fora (UC-V408).
- **Quando** grava uma venda cujo plano fecha no total, em centavos (pagamentos à vista + parcelas recebidas + parcelas a receber = total),
- **Então** a parcela RECEBIDA vai como pagamento da venda (Dinheiro ou Cartão de crédito, com a conta do núcleo) e cada parcela A RECEBER vira um título a receber no Financeiro, com valor, vencimento, forma (`Titulo::FORMAS_PAGAMENTO`) e conta: o título da venda leva o pago + a 1ª parcela, e as demais são títulos filhos `n/N`.
- **E** `[T0]` o servidor confere de novo, em centavos: se não fechar, a venda inteira volta com o motivo; conta de outra empresa recusa; valor com vírgula recusa (incidente `num_uf` de 2026-06-05).
- **E** pagamento que chega depois (pela tela da venda, ou baixa no título da venda) quita o título da venda e o que passar dele abate as parcelas seguintes, na ordem, sem perder os vencimentos; o estorno devolve o plano. Parcela que já recebeu baixa no Financeiro fica como está. Na venda de 156,23 em 52,08 · 52,08 · 52,07: a 2ª baixada no Financeiro e depois a 1ª paga pela venda deixam aberto só 52,07 (revisão do [L] no #12891).
- **E** esse dinheiro entra na conta combinada na parcela que ele quita, pelos dois botões da gaveta ("Adicionar" e "Receber"): com a 1ª já paga, vale a conta da 2ª. A conta escolhida na hora vale mais; sem conta combinada, ou com ela excluída, segue a primeira da empresa. O que o banco avisou não muda de conta, o troco sai de onde o pagamento entrou, e conta reservada a outra pessoa recusa o "Receber" em vez de lançar em outra. Achado do smoke de 28/12/2026: os dois botões ignoravam a conta da parcela.
- **E** se o total da venda mudar depois (edição), o plano deixa de valer: o Financeiro volta ao título único, com o total menos o que as parcelas com baixa já levam, e cancela as parcelas sem baixa — a soma dos títulos vivos é sempre o total da venda.
- **E** cancelar ou excluir a venda cancela as parcelas junto com o título da venda.
- **Quando** é orçamento, reabertura de orçamento, parcela recebida em PIX/Boleto, ou à vista somado ao plano passa do total,
- **Então** a tela não grava e diz o motivo, como no UC-V381.
- Sem as contas na tela (servidor de versão anterior), o plano segue recusado como no UC-V381.

Valor: **sim — Tier 0.** Divide o recebível da venda em títulos. Venda sem parcelas segue byte a byte como antes.

## UC-V440 · Transformar o rascunho em venda lança o pagamento da tela `[V0]` `[must]`

**Status:** 🧪 — `tests/js/medidas-linha-dominio.test.ts` (3 testes `UC-V440 …`, lane `sells-v3-dominio-gate`) e `tests/Feature/Sells/SellsEditV3RascunhoCondicionalTest.php` (lane `Pest (Sells · MySQL)`). NASCE SEM RUN: sem veredito no manifesto ainda.

Âncora: reclamação da ROTA LIVRE no suporte (21/12/2026) — *"não consigo editar o desconto no condicional e finalizar a venda e colocar o pagamento"*. A loja usa o rascunho como venda condicional (P-076, `Drafts.casos.md`): reabre, ajusta o desconto e finaliza pagando. Desde 17/12 o rascunho abria na edição React sem bloco de pagamento. O editor Blade (`sell/edit.blade.php`, "Adicionar pagamento") fazia isso num gesto só, pelo mesmo `PUT /pos/{id}`. Pedido do [W] (21/12/2026): *"Fazer os dois na V3"*.

- **Dado** um rascunho reaberto na V3, com pagamento lançado na tela (Dinheiro, Cartão ou Adiantamento do cliente),
- **Quando** clica "Transformar em venda",
- **Então** o `PUT /pos/{id}` leva os pagamentos no formato do store (`payment[]`, valores de 2 casas) e sem `is_credit_sale`; a venda fica `final`, com as linhas de `transaction_payments` e `payment_status` pela soma (pago, parcial).
- **E** as regras são as da criação: forma que o store não grava (PIX, boleto) recusa com o nome dela; Adiantamento acima do crédito do cliente recusa.
- **E** sem pagamento na tela, a conversão segue a prazo, como antes (`is_credit_sale = 1`); "Salvar rascunho" não lança pagamento (rascunho não guarda pagamento: `createOrUpdatePaymentLines` sai antes).
- **E** rascunho feito no PDV (`is_direct_sale = 0`) reaberto na V3 recebe o redirect da venda direta em vez do JSON do PDV, que a tela Inertia não lê. O resto do caminho do PDV segue: exige caixa aberto e lança os pagamentos no caixa (`updateSellPayments`).

Valor (REGRA MESTRE), conta à mão: Camisa 3 × 50,00 com desconto de 5,00 por unidade (em reais) = 135,00 · Calça 2 × 80,00 com 10% = 144,00 · subtotal 279,00 − desconto da venda 9,00 = 270,00; pago 270,00 em dinheiro → `paid`. Pago 100,00 + 70,00 → `partial`.

## UC-V441 · Desconto da linha em R$ por unidade `[V0]` `[must]`

**Status:** 🧪 — `tests/js/desconto-linha-reais-dominio.test.ts` (lane `sells-v3-dominio-gate`) e `tests/Feature/Sells/SellsEditV3RascunhoCondicionalTest.php` (lane `Pest (Sells · MySQL)`). NASCE SEM RUN: sem veredito no manifesto ainda.

Âncora: a mesma reclamação do UC-V440, e o editor Blade, que deixa escolher desconto fixo ou % em cada linha (`products[][line_discount_type]`). A V3 só gravava %, e a linha com desconto em R$ mandava o rascunho para o editor sem pagamento.

- **Dado** a venda gravando (nova ou reaberta),
- **Quando** o operador clica no botão "%" da célula de desconto da linha,
- **Então** ele vira "R$" e o desconto passa a ser em reais por unidade, como o PDV e o servidor (`TransactionUtil`: `unit_price` = preço antes do desconto − valor); a linha mostra quantidade × (preço − desconto).
- **E** trocar entre % e R$ zera o desconto da linha (o mesmo número não quer dizer o mesmo nas duas unidades).
- **E** a gravação manda `line_discount_type = fixed` e o valor por unidade; reaberta, a linha volta em R$ com 2 casas.
- **E** desconto maior que o preço (R$) ou que 100% recusa com o nome do item; igual ao preço passa (brinde).
- **E** a linha em % segue igual: o payload da fixture do UC-V380 não muda.
- **E** somar na mesma linha (`item_addition_method`) só soma quando o tipo do desconto também é o mesmo.

Valor: a conta do UC-V440. A camisa com 5% em vez de 5,00 em reais daria 142,50 na linha (277,50 na venda): o tipo muda o número, e o teste confere os dois.

## UC-V442 · O rascunho abre na V3 `[must]`

**Status:** 🧪 — `tests/Feature/Sells/SellsEditV3RascunhoCondicionalTest.php` e `SellsEditV3MedidasContratoTest.php` (`UC-SH-18 …`), lane `Pest (Sells · MySQL)`. NASCE SEM RUN: sem veredito no manifesto ainda.

- **Dado** um rascunho (não orçamento) e quem pode alterar venda,
- **Quando** clica "Continuar venda" na lista de Rascunhos, ou "Abrir na V3" na gaveta da venda,
- **Então** abre `/sells/{id}/edit-v3`, com o título "Rascunho {número}" e o botão "Salvar rascunho"; o orçamento continua com "Orçamento {número}" e "Salvar orçamento".
- **E** o que a V3 ainda não edita (combo, subunidade, modificador) a própria rota manda para o editor atual, como no UC-V419.

Valor: nenhum além do UC-V440 e do UC-V441.

## UC-V443 · Lançar item pelo cadastro de materiais e acabamentos `[V0]` `[T0]` `[must]`

**Status:** 🧪 — `tests/js/sells-v3-linha-da-grafica.test.tsx` (lane `sells-v3-dominio-gate`) e `tests/Feature/Sells/OrcamentoPorM2JornadaTest.php` (lane `Pest (Sells · MySQL)`). NASCE SEM RUN: sem veredito no manifesto ainda.

Âncora: pedido do [W] em 2026-12-21: *"A V3 deve usar esse cadastro no preço da linha."* O cadastro já existia (`/comunicacao-visual/materiais`, US-COMVIS-002); a V3 multiplicava peças × medida × preço do produto e ignorava mínimo, perda, emenda e acabamento.

- **Dado** um produto em m² ligado a um material ativo da empresa (campo "Produto da venda" do material, UC-CVMAT-06),
- **Quando** o vendedor lança o item com peças, altura e largura e marca os acabamentos,
- **Então** o preço por m² sugerido é o do material e a conta vem do servidor (`POST /comunicacao-visual/api/venda/preco-da-linha`), pela mesma `OrcamentoCalculator` do orçamento da Comunicação Visual: área cobrada (perda e mínimo por peça), emenda, acabamentos e total.
- **E** a janela mostra a conta em português, com área em 3 casas; "Lançar" espera a conta terminar e recusa acabamento sem quantidade.
- **E** a tabela de preço do cliente, quando tem o produto, vence o preço do material.
- **E** produto sem material ligado, ou empresa sem o pacote da Comunicação Visual, segue como antes (UC-V417).
- **E** produto, material e acabamento da empresa 99 não aparecem na 98 nem entram na conta (404 e 422).

Valor (REGRA MESTRE), conta à mão com números fictícios: 2 peças de 1,250 × 1,000 m a 50,00/m² com perda de 5% = 2,625 m² → 131,25; 8 ilhoses a 1,50 = 12,00; linha 143,25; unitário 54,5714 (2,625 × 54,5714 = 143,25).

## UC-V444 · O servidor refaz a conta da linha ao gravar `[V0]` `[must]`

**Status:** 🧪 — `tests/Feature/Sells/OrcamentoPorM2JornadaTest.php` (lane `Pest (Sells · MySQL)`) e `tests/js/sells-v3-linha-da-grafica.test.tsx` (lane `sells-v3-dominio-gate`). NASCE SEM RUN: sem veredito no manifesto ainda.

- **Dado** uma linha montada pelo cadastro,
- **Quando** a venda é gravada (`POST /pos` ou `PUT /pos/{id}`, os caminhos de sempre),
- **Então** o servidor recalcula com a medida, o preço por m² e os acabamentos enviados e confere com a quantidade e o unitário gravados; se não fechar no centavo, a venda inteira volta atrás com o nome do item e o motivo.
- **E** a linha guarda o retrato da conta (`sell_line_producao.composicao`), o que o servidor calculou, não o que a tela mandou.
- **E** o piso de preço mínimo compara o preço por m², não o unitário com perda e acabamento.

Estoque: a baixa segue a quantidade da linha, que é a área cobrada (já era a regra da V3 em m²).

## UC-V445 · O orçamento reaberto mantém o preço do dia `[V0]` `[must]`

**Status:** 🧪 — `tests/Feature/Sells/OrcamentoPorM2JornadaTest.php` (lane `Pest (Sells · MySQL)`) e `tests/js/sells-v3-linha-da-grafica.test.tsx` (lane `sells-v3-dominio-gate`). NASCE SEM RUN: sem veredito no manifesto ainda.

- **Dado** um orçamento gravado e o preço do material alterado depois,
- **Quando** ele é reaberto em `/sells/{id}/edit-v3` ou vira venda sem mexer na linha,
- **Então** a linha mantém o preço do dia; só o que é lançado de novo usa o cadastro atual.
- **E** quantidade e unitário da linha ficam travados, com o motivo no campo (mudar um deles desfaria a conta); o desconto continua livre. Para mudar medida ou acabamento, remove e lança de novo.
- **E** o detalhe do item mostra a conta (material, área cobrada, acabamentos).

## UC-V446 · PDF do orçamento da venda `[T0]` `[must]`

**Status:** 🧪 — `tests/Feature/Sells/OrcamentoPorM2JornadaTest.php` (lane `Pest (Sells · MySQL)`); o link na tela, em `tests/js/sells-v3-linha-da-grafica.test.tsx` (lane `sells-v3-dominio-gate`). NASCE SEM RUN: sem veredito no manifesto ainda.

- **Dado** um orçamento (ou rascunho) gravado e reaberto na V3,
- **Quando** o vendedor clica "PDF do orçamento salvo",
- **Então** abre `GET /sells/{id}/orcamento.pdf` com cliente, itens, peças, medida e área em 3 casas, acabamentos pelo nome e quantidade, desconto, frete e total, só com valores gravados.
- **E** o papel não mostra preço por m², perda, mínimo, custo nem a nota interna.
- **E** venda já fechada, orçamento de outra empresa ou fora do alcance de quem pede dão 404. Nada é enviado ao cliente.

## UC-V447 · Do cadastro à OS, o valor é um só `[V0]` `[must]`

**Status:** 🧪 — `tests/Feature/Sells/OrcamentoPorM2JornadaTest.php` (lane `Pest (Sells · MySQL)`). NASCE SEM RUN: sem veredito no manifesto ainda.

- **Dado** a empresa de teste 98 no modelo de fluxo "gráfica", com dois materiais, dois acabamentos e um roteiro padrão,
- **Quando** o orçamento é gravado, impresso, reaberto e vira venda,
- **Então** a conta à mão fecha em todas as etapas: linha 1 = 143,25; linha 2 (3 peças de 0,777 × 0,333 m com mínimo de 0,500 m²) = 1,500 m² × 40,00 + bainha de 6,660 m × 2,00 = 73,32; venda 216,57.
- **E** o estoque baixa 2,625 e 1,500 m² só quando vira venda; nasce uma OS por item, com medida e acabamentos (UC-PCROT-15).
- **E** nenhuma nota nasce e nada sai para fora (HTTP, e-mail e notificação conferidos em zero).

## UC-V448 · Orçamento salvo fica na tela, com PDF e envio `[T0]` `[must]`

**Status:** 🧪 — `tests/Feature/Sells/OrcamentoPorM2JornadaTest.php` (lane `Pest (Sells · MySQL)`), `tests/js/sells-v3-linha-da-grafica.test.tsx` (lane `sells-v3-dominio-gate`) e a T21 da régua. NASCE SEM RUN: sem veredito no manifesto ainda.

- **Dado** a V3 com um orçamento montado,
- **Quando** o vendedor clica "Salvar como orçamento",
- **Então** a tela passa a ser a do orçamento gravado (`/sells/{id}/edit-v3`), com "Orçamento salvo", o PDF, "Enviar por WhatsApp", "Copiar link", "Transformar em venda" e "Nova venda".
- **E** o WhatsApp abre com o texto pronto (cliente, número, empresa, total gravado e o link); quem envia é o vendedor, o sistema não manda nada. Cliente sem celular: ele escolhe o contato. Cliente que não autorizou mensagem: o botão some e a tela diz por quê.
- **E** o cliente abre `GET /quote/{token}/orcamento.pdf` sem login: o mesmo papel do UC-V446, contado no termômetro da proposta (US-SELL-070). O link vale enquanto for orçamento, como o `/quote/{token}`; depois de virar venda, leva à página da venda.
- **E** quem não altera venda (`direct_sell.update`), as outras telas de venda e o orçamento que a V3 não reabre voltam à lista de Cotações, como antes. O aviso vale só para o orçamento que acabou de ser gravado: outra venda aberta em seguida vai para o editor dela.
- **E** token de outro orçamento não existe por id: quem não tem o link recebe 404.

## UC-V449 · Gravando, a aba Produção do item grava as instruções de produção

**Status:** 🧪 — `tests/js/sells-v3-item-gravando.test.tsx` (tela, verde local em 2026-12-22) e `tests/Feature/Sells/SellsEditV3MedidasContratoTest.php` (lane `Pest (Sells · MySQL)`). NASCE SEM RUN: sem veredito no manifesto ainda.

Âncora: pedido de 2026-12-22, *"agora faça os campos de produção"*, sobre os campos da aba Produção do drawer `sells-item-detail.jsx` (`prototipo-ui/cowork/Wagner/venda-v3.jsx`) que o UC-V433 deixou de fora.

- **Dado** a venda gravando e um item na venda,
- **Quando** o operador abre a aba **Produção** do detalhe do item,
- **Então** além do tipo de impressão, do local de aplicação e do funcionário (UC-V433) ele preenche: **Acabamento** (lista da venda; na linha montada pelo cadastro de materiais aparece "Do cadastro de materiais", só para leitura), **Equipamento / setor** (os postos ativos da Produção desta empresa; sem o módulo, o campo não aparece), **Prioridade** (Normal, Urgente, Programada), **Requisitar do estoque** (os locais da empresa, ou "Não requisita (serviço)"), **Prazo da equipe** e **Prazo da etapa** (dd/mm/aaaa), **Observação de produção** e o **caminho do arquivo de arte** na rede.
- **E** tudo vai para a linha e daí em `producao_linhas[]`, e o servidor guarda em `sell_line_producao` (`MedidasDaLinhaV3`). Reaberto o orçamento (UC-V419), os campos voltam como foram gravados.
- **E** posto ou local de outra empresa não grava (Tier 0); prioridade fora da lista e data inválida também não, e a tela avisa a data inválida antes de enviar.
- **E** "Requisitar do estoque" é só instrução para a produção: **não reserva nem baixa estoque**. Nada disto sai no documento do cliente.
- Não estão aqui: "Em produção" (a situação vem das etapas da venda) e "Anexar arquivo" (a venda ainda não guarda arquivo; só o caminho). Na empresa com Produção, a OS que nasce da venda aprovada copia estas instruções, menos a observação interna (UC-PCROT-16, em `ProducaoOsDaVendaV3ContratoTest`).

Valor: nenhum. O teste confere que quantidade e preço enviados não mudam, e o Pest, que o total do orçamento segue 130,00.

## UC-V450 · Gravando, a observação interna do item grava e não sai no documento

**Status:** 🧪 — `tests/js/sells-v3-item-gravando.test.tsx` (tela, verde local em 2026-12-22) e `tests/Feature/Sells/SellsEditV3MedidasContratoTest.php` (lane `Pest (Sells · MySQL)`). NASCE SEM RUN: sem veredito no manifesto ainda.

Âncora: o mesmo pedido de 2026-12-22, *"e a observação interna"*; o protótipo separa as duas observações de propósito (CU-SELL-12: a nota interna vazava no documento do cliente).

- **Dado** a venda gravando e um item na venda,
- **Quando** o operador escreve a **Observação interna** na aba Observação,
- **Então** ela vai em `producao_linhas[].obs_interna` e fica em `sell_line_producao`, **nunca** em `sell_line_note` (que é a observação que sai no documento do cliente, UC-V433).
- **E** item sem medida e sem nada preenchido não manda linha de produção; com a observação interna, manda.
- **E** reaberto o orçamento, a observação interna volta na linha.

- 2026-12-28 · [W+C] o ICMS-ST entra no total da V3, depois do arredondamento da empresa: a base da NF-e é o total já arredondado (US-SELL-078, casos UC-VST-08 a 11 em `Create.casos.md`).

## UC-V451 · Gravando, a peça reservada para outra venda ou OS aparece no lançamento e na linha

**Status:** 🧪 — `tests/js/sells-v3-consulta-produto.test.tsx` (tela, verde local em 2026-12-28) e `tests/Feature/Estoque/VendaDePecaReservadaTest.php` (servidor, UC-SRES-01 a 09, lane do Estoque). NASCE SEM RUN: sem veredito no manifesto ainda.

Âncora: pedido do [W] em 2026-12-28, *"mostrar e avisar no PDV, sem bloquear. Isso deve ser configurado o default deve deixar passar"* (US-SELL-088). Não há desenho deste aviso no protótipo: ele segue o texto de aviso que a venda já usa.

- **Dado** a venda gravando e uma peça com 10 na filial e 3 reservadas para outra OS,
- **Quando** o operador abre o lançamento ou a peça já está na venda,
- **Então** aparece "7 disponíveis, 3 reservadas", e o aviso quando a soma das linhas da peça passa de 7.
- **E** a tela não trava: a venda grava no padrão, e só é recusada, pelo servidor, na empresa que desligou "Vender peça reservada".
- **E** o orçamento reaberto não conta a reserva dele mesmo; sem reserva, ou sem a gravação, nada aparece.

Valor: nenhum.

## UC-V452 · Com o cliente da venda, a prévia do item é a da NF-e para ele

**Status:** 🧪 — `tests/Feature/Sells/SellsCreateV3ImpostosDoItemTest.php` (lane `sells-pest`).

- **Dado** cliente contribuinte de outro estado, com alíquota interna do destino cadastrada, e produto com MVA,
- **Quando** o operador abre a aba Tributação do item,
- **Então** a prévia usa a UF, o tipo de contribuinte e o regime do local, e mostra o ICMS-ST (e o DIFAL, quando há), com o mesmo valor que a venda cobra.
- Cliente de outra empresa não entra na conta. A alíquota aparece certa: 12%, e não 1.200%.

- 2026-12-29 · [W+C] `last_run` 2026-12-28 → 2026-12-29 (G-6): revisão, não run novo. A data é a do merge do main nesta tela; contra o main, o `CreateV3.tsx` só acrescenta o que está descrito acima. Nenhum UC foi reexecutado à mão.

## UC-V453 · "Consultar produto… F3" mostra e acha pelo EAN do cadastro, gravando `[T0]`

**Status:** 🧪 — `tests/js/sells-v3-consulta-produto.test.tsx` (tela, verde local em 2026-12-28) e `tests/Feature/Produto/CadastroProdutoEanTest.php` (a busca no servidor, lane `PHP / Pest (Estoque · MySQL)`). NASCE SEM RUN: sem veredito no manifesto ainda.

Âncora: decisão do [L] em 28/12/2026 — "Resolver definitivo. Não vamos usar paliativos"; coluna "Cód. EAN" da `ConsultaProduto` de `prototipo-ui/cowork/Wagner/venda-v3.jsx`.

- **Dado** a venda gravando e um produto com o EAN preenchido no [cadastro](../Produto/Create.casos.md),
- **Quando** o operador digita ou bipa o EAN na busca,
- **Então** a busca acha o produto, só da empresa da sessão (Tier 0), e a coluna "Cód. EAN" mostra o código.
- **E** com o EAN em branco, a coluna mostra o SKU quando ele já é um EAN, como a nota fiscal faz; SKU interno mostra travessão.

Valor: nenhum. Preço e estoque continuam os que a busca já trazia.

## UC-V454 · "Consultar produto… F3" mostra e acha pelo código de fábrica, gravando `[T0]`

**Status:** 🧪 — `tests/js/sells-v3-consulta-produto.test.tsx` (tela, verde local em 2026-12-29) e `tests/Feature/Sells/SellsCreateV3CategoriasContratoTest.php` (servidor, lane `Pest (Sells · MySQL)`). NASCE SEM RUN: sem veredito no manifesto ainda.

Âncora: decisão do [L] (17/12/2026) — "completar o F3 (dados reais nessas colunas e um filtro por categoria) e depois tirar o Procurar na lista"; coluna "Cód. fábrica" da `ConsultaProduto` de `prototipo-ui/cowork/Wagner/venda-v3.jsx`.

- **Dado** a venda gravando e um produto que já entrou por nota de compra,
- **Quando** o operador digita o código que o fornecedor usa, na busca do passo 2 ou no F3,
- **Então** a busca acha o produto, só da empresa da sessão (Tier 0), e a coluna "Cód. fábrica" mostra o código.
- **E** o produto com mais de um fornecedor mostra o código que casa com a busca (sem casar, o mais recente) e "+N"; a dica da célula lista todos.
- **E** o código da peça inteira vale para todos os tamanhos dela; o código de um tamanho, só para ele.
- **E** as outras telas que usam o `/products/list` não pedem este campo, e a busca delas não muda.

O código é o do item no fornecedor (`compras_produto_fornecedor`), que a entrada por XML e a importação do sistema antigo gravam. O núcleo lê pelo contrato `App\Contracts\Compras\CodigosDeFabrica`. Produto que nunca entrou por nota mostra travessão: não há campo para digitar o código no cadastro.

Valor: nenhum. Preço e estoque continuam os que a busca já trazia.

## UC-V455 · "Consultar produto… F3" filtra por categoria `[T0]`

**Status:** 🧪 — `tests/js/sells-v3-consulta-produto.test.tsx` (tela, verde local em 2026-12-29), `tests/Feature/Sells/SellsCreateV3CategoriasContratoTest.php` e `tests/Feature/Sells/SellsCreateV3GravarContratoTest.php` (servidor, lane `Pest (Sells · MySQL)`). NASCE SEM RUN: sem veredito no manifesto ainda.

Âncora: a mesma decisão do [L] de 17/12/2026, "um filtro por categoria".

- **Dado** a consulta aberta e a empresa com categorias de produto,
- **Quando** o operador escolhe uma categoria,
- **Então** a lista mostra os produtos dela, com ou sem texto digitado. Gravando, quem filtra é o servidor (`categoria_id`), só com as categorias principais da empresa da sessão (Tier 0); sem gravar, o catálogo da cena.
- **E** a consulta mostra até 50 produtos e avisa quando o cadastro tem mais. A lista do passo 2 continua com 12.
- **Quando** a consulta fecha, com ou sem produto escolhido,
- **Então** o filtro volta para "Todas as categorias": ele não afeta a busca do passo 2.
- **E** empresa sem categoria não vê o filtro.

Valor: nenhum. O teste do servidor confere que a linha filtrada é igual à da busca sem filtro, com o mesmo preço e estoque.

## UC-V456 · O botão "Fechar" do F3 fica sempre visível

**Status:** 🧪 — `tests/js/sells-v3-consulta-produto.test.tsx` (estrutura da janela) e medição no preview local. Sem veredito no manifesto ainda.

Âncora: defeito achado no smoke em produção de 28/12/2026: com lista longa, o rodapé saía da janela e só a rolagem da página o alcançava.

- **Dado** a consulta com mais produtos do que cabem na janela,
- **Então** só a tabela rola, com o cabeçalho das colunas parado; a busca, o filtro e o rodapé com "Fechar" continuam à vista.

Medido em 2026-12-29 no preview local, com 50 linhas na lista: a 1280 × 720 a janela vai de 72 a 648 px e o "Fechar" de 591 a 623 px, igual antes e depois de rolar a tabela até o fim, nos temas claro e escuro; a 375 × 700, janela de 70 a 630 px e "Fechar" de 531 a 563 px.

Valor: nenhum.

## UC-V457 · O orçamento da tela antiga reaberto não perde o que a venda nova não mostra `[V0]` `[must]`

**Status:** 🧪 — `tests/js/sells-v3-valores-gravados.test.tsx` (tela, verde local em 2026-12-28) e `tests/Feature/Sells/SellsEditV3ValoresGravadosTest.php` (lane `Pest (Sells · MySQL)`, verde local em 2026-12-28).

Âncora: o teste "salvar sem mexer" de 2026-12-28 achou no ar o orçamento de 77,51 salvo por 60,00. A conta é a da tela antiga (`pos.js::calculate_billing_details`): itens + imposto do pedido − desconto − pontos + frete + embalagem + despesas, e o arredondamento no fim.

- **Dado** um orçamento da tela antiga com embalagem, despesa extra, imposto do pedido, ICMS ST, pontos ou arredondamento,
- **Quando** alguém o abre na venda nova e salva sem mexer,
- **Então** nenhuma coluna da venda nem dos itens muda, inclusive o total, a garantia, o atendente e a segunda unidade de cada item.
- **E** o fechamento mostra cada um desses valores numa linha, com o nome que a despesa tem.
- **E** mudando quantidade, preço, desconto ou frete, o total é refeito com tudo dentro; "Transformar em venda" leva o total inteiro.
- **E** o desconto da venda já gravado fica, mesmo com o desconto da venda desligado na empresa.
- **E** orçamento que já tinha perdido o valor não muda sozinho: a diferença aparece como "Outros valores já gravados".
- **E** orçamento com imposto por item, ou com a taxa do pedido excluída do cadastro, abre no editor atual, que mantém o gravado.
- **E** o ICMS ST gravado entra no total uma vez só, com ou sem alíquota interna cadastrada na empresa: 80,00 + 132,00 = 212,00, nunca 344,00.

Conta à mão: 3 × 20,00 + 5,00 + 12,50 + 0,01 = 77,51. Com 10% de desconto, 10% de imposto, 2,00 de pontos, 7,25 de frete, 5% de embalagem e 12,50 de despesa: 60 − 6 − 2 + 5,20 + 7,25 + 3 + 12,50 = 79,95, arredondado para 80,00.

## UC-V458 · A consulta aponta o que já perdeu valor, sem mudar nada `[must]`

**Status:** 🧪 — `tests/Feature/Sells/SellsEditV3ValoresGravadosTest.php` (lane `Pest (Sells · MySQL)`, verde local em 2026-12-28).

- **Dado** orçamentos e vendas salvos na venda nova antes do UC-V457,
- **Quando** alguém roda `php artisan sells:valor-perdido` no servidor,
- **Então** saem, por empresa, quantos têm embalagem, despesa, imposto, ST ou pontos gravados e fora do total.
- **E** "confirmada" é a que o histórico mostra caindo exatamente nesse valor; o resto é "a conferir", porque pode ter nascido assim.
- **E** `--detalhe` lista número e diferença, sem o cliente; nada é gravado e não há modo de correção.
- **Limite:** não acha o imposto por item, que a venda nova zerava na própria linha.

## UC-V459 · O operador escolhe em quais campos a busca de produto procura `[must]`

**Status:** 🧪 — `tests/js/campos-da-busca.test.tsx` (tela, verde local em 2026-12-29) e `tests/Feature/Produto/CadastroProdutoEanTest.php` (servidor, lane `PHP / Pest (Estoque · MySQL)`). NASCE SEM RUN: sem veredito no manifesto ainda.

Âncora: pedido do [W] em 29/12/2026 — *"na versão antiga eu podia escolher quais campos eu queria consultar na venda"*; modal "Configurar busca" do Blade (`resources/views/sale_pos/partials/configure_search_modal.blade.php`).

- **Dado** a venda gravando,
- **Quando** o operador abre "Configurar campos de busca", ao lado da busca,
- **Então** marca ou desmarca nome, SKU, EAN, lote e os quatro campos personalizados, com o nome que a empresa deu a cada um, e a busca seguinte procura só nos marcados, mais o código de fábrica (UC-V454), que entra sempre.
- **E** a escolha fica guardada naquele navegador e vale também na busca das outras telas de venda. Desmarcar o último campo volta para o nome.
- **E** quem já tinha escolhido campos antes de o EAN ser uma opção à parte continua achando pelo EAN, se procurava pelo SKU.
- **E** trocar a tabela de preço não depende da escolha: procura nos campos de sempre.

Valor: nenhum. Preço e estoque continuam os que a busca já trazia; a troca de tabela não usa a escolha.

## UC-V460 · A venda recebe na hora por Pix e pelas outras formas da empresa `[V0]` `[must]`

**Status:** 🧪 — `tests/js/gravacao-dominio.test.ts` (a venda montada) e `tests/Feature/Sells/GraficaVendaComMedidaTest.php` (servidor, lane `Pest (Sells · MySQL)`). NASCE SEM RUN: sem veredito no manifesto ainda

- **Dado** a gravação ligada,
- **Quando** o operador recebe,
- **Então** os atalhos são Dinheiro, Cartão de crédito, PIX, Transferência e as formas a que a empresa deu nome, com o código que a tela de venda de sempre grava; a venda fica paga, e só o dinheiro entra na gaveta do turno.
- **E** boleto e crediário não aparecem ali, porque são a prazo e marcariam a venda como paga: entram por "Parcelar". Cheque e "outro" pedem dados que esta tela ainda não tem.
- **E** a parcela RECEBIDA aceita as mesmas formas. Nome que não é forma da empresa segue recusado com o motivo (UC-V381).
- **E** com a chave `pix_confirmado_no_caixa`, quem decide segue sendo o servidor (UC-VLOJ-372).

## UC-V461 · A venda sai só com o teclado, e a medida nasce em branco `[must]`

**Status:** 🧪 — `tests/js/sells-v3-balcao-sem-mouse.test.tsx`. NASCE SEM RUN: sem veredito no manifesto ainda

- **Dado** a busca do passo 2,
- **Quando** o operador digita, desce com a seta e aperta Enter,
- **Então** o lançamento abre com o cursor em Peças; Enter leva a Altura e a Largura e, com as três, adiciona. O cursor volta para a busca, limpa. `/` leva à busca, Esc a limpa e Ctrl/⌘+Enter finaliza, como na venda de sempre.
- **E** o Enter que chega antes da resposta (leitor de código de barras) só abre sozinho o produto de código igual ao lido, ou o único achado. Com vários, a lista aparece e quem escolhe é a pessoa.
- **E** no item que depende da conta do servidor, o Enter adiantado espera a conta; mexer em qualquer campo cancela a espera.
- **E** altura, largura e espessura nascem em branco e o item não entra sem elas: antes vinham 0,50 × 0,10 m, que entravam na venda se ninguém trocasse. Medida com milímetro aparece com três casas.
- **E** a lista de achados fica dentro do cartão, inteira; antes era cortada pela borda dele.
- **E** a recusa do limite de crédito aparece sem marca de HTML e some quando o cliente muda.

Valor: nenhum. A conta, o preço e o que é gravado são os mesmos do clique.

## UC-V462 · A ordem de entrega leva as peças, o caixa e as parcelas num papel só `[V0]` `[T0]` `[should]`

**Status:** 🧪 — `tests/Feature/Sells/GraficaVendaComMedidaTest.php` (lane `Pest (Sells · MySQL)`). NASCE SEM RUN: sem veredito no manifesto ainda

- **Dado** uma venda fechada e a função `ordem_de_entrega` ligada na empresa (nasce desligada em todas, UC-CVMUD-30),
- **Quando** alguém escolhe "Ordem de entrega" no menu Imprimir da venda,
- **Então** abre um PDF com as peças e as medidas, o que já entrou (data, forma e valor), as parcelas que faltam e o lugar da assinatura. Recebido + falta = total da venda, e tudo vem do que está gravado.
- **E** parcela já paga não entra nas que faltam, e a paga em parte mostra só o resto: de 259,50 em 3 vezes com a primeira paga, saem duas de 86,50 e faltam 173,00.
- **E** bonificação sai como "Entrega sem cobrança", sem parcela nem falta; o que o cliente devolveu aparece para descontar (UC-VSHOW-49, em `Show.casos.md`).
- **E** sem plano de parcelas, a falta sai numa linha, no vencimento do prazo da venda; quitada, o papel diz "Venda quitada".
- **E** custo, perda, preço por m² e nota interna nunca saem. Função desligada, venda de outra empresa, orçamento ou venda fora do alcance da pessoa: 404. Com "Valores só para quem tem a permissão" ligada, quem não tem tela de venda recebe a mesma recusa dos outros papéis (UC-SEGU-41).
- **E** a gaveta da venda mostra a medida da linha ("3 peças de 0,73 × 2,37 m"), em qualquer empresa que tenha vendido por medida.
- **E** se a edição de sempre trocar a quantidade, a medida antiga deixa de aparecer no papel, na gaveta e no orçamento em PDF.

## UC-V463 · Gravou a venda, a próxima começa ali mesmo, com o papel da que saiu à mão `[T0]` `[should]`

**Status:** 🧪 — `tests/js/sells-v3-balcao-sem-mouse.test.tsx` e `tests/Feature/Sells/GraficaVendaComMedidaTest.php`. NASCE SEM RUN: sem veredito no manifesto ainda

- **Dado** a gravação ligada e quem pode criar venda,
- **Quando** a venda grava,
- **Então** a tela volta limpa e mostra "Venda 0034 gravada, R$ 339,52", com "Ordem de entrega" (se a empresa usa, UC-V462) e "Abrir a venda". A faixa some no primeiro item da venda seguinte.
- **E** antes a tela ia para a lista, e o "Nova venda" de lá abria a tela de venda de sempre.
- **E** venda de outra empresa nunca aparece ali. Orçamento segue o caminho dele (UC-V448), e a tela de venda de sempre continua indo à lista.

## UC-V464 · A mesma medida custa o mesmo no orçamento e na venda `[V0]` `[must]`

**Status:** 🧪 — `tests/js/sells-v3-centavo-e-tres-casas.test.tsx` (tela) e `tests/Feature/Sells/GraficaVendaComMedidaTest.php` (motor do orçamento). NASCE SEM RUN: sem veredito no manifesto ainda

- **Dado** um produto em m² vendido pela medida, sem material ligado,
- **Quando** o operador digita 3 peças de 0,73 × 2,37 m a R$ 50,00,
- **Então** a quantidade é 5,190 m² e a linha R$ 259,50, como no orçamento da gráfica: área em 3 casas, meio para cima. Antes a venda usava 4 casas e dava R$ 259,52.
- **E** a terceira casa não se perde na empresa que mostra 2 (UC-V425): 1,234 m² entra como 1,234, também depois de o cursor passar pela célula. Quantidade digitada, sem medida, segue nas casas da empresa.
- **E** peça que não chega a 0,001 m² avisa e não entra, porque sairia de graça. Tira de 0,50 × 0,004 m (0,002 m²) entra.
- **E** m³ e metro linear seguem com 4 casas: o orçamento não os calcula.

Valor, por dois caminhos: a conta da tela e a do orçamento batem com a mesma conta em números inteiros, em 20 mil medidas na tela e 300 no motor.

## UC-V465 · A soma das linhas é o total da venda, do papel, do título e da nota `[V0]` `[must]`

**Status:** 🧪 — `tests/js/sells-v3-centavo-e-tres-casas.test.tsx` e `tests/Feature/Sells/GraficaVendaComMedidaTest.php`. NASCE SEM RUN: sem veredito no manifesto ainda

- **Dado** três linhas de 0,155 m² a R$ 45,00 (6,975 cada),
- **Quando** a venda grava,
- **Então** cada linha mostra 6,98 e o total é 20,94, o mesmo no papel, no título a receber e na nota, que arredonda item a item. Antes o total era 20,93 e a nota levava 0,01 de desconto que ninguém deu.
- **E** o desconto da venda em % também fecha em centavos antes de sair do total.
- **E** a janela do item, a tabela e a gravação usam uma conta só (`totalDaLinha`). Antes a janela arredondava o unitário no meio.
- **E** o orçamento em PDF e a ordem de entrega mostram a linha já com o desconto dela. Antes mostravam o preço cheio e jogavam a diferença em "Outros valores".
- **E** a venda gravada antes disto não muda sozinha: reaberta sem mudança, mantém o total e mostra "Arredondamento das linhas"; mudou, vale a soma das linhas.

## UC-V466 · A venda por medida que já nasce fechada abre a OS de cada item `[T0]` `[must]`

**Status:** 🧪 — `tests/Feature/Sells/SellsEditV3ConverterAprovaContratoTest.php` e `tests/js/sells-v3-venda-fechada.test.tsx`. NASCE SEM RUN: sem veredito no manifesto ainda

- **Dado** a empresa com o fluxo da gráfica e um roteiro de produção, e quem pode aprovar venda,
- **Quando** a venda grava já fechada, paga ou a prazo,
- **Então** ela passa para "Aprovado" pela mesma ação do botão e nasce uma OS por item, com as medidas. Antes ela ficava em "Orçamento" até alguém aprovar.
- **E** a faixa da venda gravada diz "Os itens foram para a produção." Quem não pode aprovar vende do mesmo jeito e lê "Falta aprovar a venda para a produção começar."
- **E** o botão "1 OS por produto" depois não duplica. Orçamento salvo não abre OS, e empresa sem produção por OS segue como estava.

## UC-V467 · Editar a venda por medida já fechada `[V0]` `[T0]` `[must]`

**Status:** 🧪 — `tests/Feature/Sells/GraficaVendaComMedidaTest.php`, `tests/Feature/Sells/SellsEditV3ConverterAprovaContratoTest.php` e `tests/js/sells-v3-venda-fechada.test.tsx`. NASCE SEM RUN: sem veredito no manifesto ainda

- **Dado** uma venda fechada com medidas, numa empresa em que a V3 grava venda,
- **Quando** a pessoa clica Editar, na lista ou na gaveta,
- **Então** a venda abre na V3 com as medidas e um botão só, "Salvar alterações". Salvar mantém o número, a data e o que já entrou; estoque, total, conta a receber e nota acompanham. Antes ela ia ao editor de sempre, que não conhece as medidas.
- **E** as travas são as do editor de sempre (UC-SEDIT-03, 04 e 13 a 17), com o motivo na tela: com recebimento, itens e valores travam; com nota autorizada, só os textos mudam, e mudar outra coisa avisa em vez de salvar calado; com devolução, fora do prazo ou cancelada, não abre.
- **E** a OS acompanha: medida nova vai para a OS que ninguém começou, item tirado cancela a dele, item novo abre a sua. OS já começada recusa mudar ou tirar o item, e nada grava; a instrução de produção segue livre.
- **E** venda em parcelas com total novo pede para refazê-las, com ou sem a função de crediário. Antes, sem ela, três parcelas viravam uma conta só, sem aviso.
- **E** a recusa do servidor aparece na tela e o que foi digitado continua lá. Outra pessoa gravou no meio: a segunda é avisada.
- **E** a gaveta tem um caminho só: o "Editar" de sempre. O segundo botão, "Editar com medidas", ia ao mesmo lugar e saiu.
- **E** venda sem medida, ou empresa sem a V3 gravando, segue no editor de sempre. Venda de outra empresa, 404.

Valor, à mão: 3 × 1,7301 = 5,190 m² × 50,00 = 259,50; com 2 peças, 3,460 × 50,00 = 173,00; em 3 parcelas, 57,66 + 57,66 + 57,68.

## UC-V468 · Desconto, pagamento e finalizar cabem na tela sem rolar `[should]`

**Status:** 🧪 — `tests/js/sells-v3-venda-fechada.test.tsx` (ordem e conteúdo). NASCE SEM RUN: sem veredito no manifesto ainda

- **Dado** uma tela de 1280 ou 1440 de largura,
- **Quando** a venda tem itens,
- **Então** a coluna da direita começa por fechamento, pagamento e finalizar, nessa ordem. Tabela de preço, comissão e situação vêm depois.
- **E** linha zerada não aparece no fechamento, o total aparece uma vez, junto do botão, e desconto e frete ficam numa linha só. Um toque troca o desconto entre % e R$.
- **E** gravando, o campo Acréscimo não aparece, porque a venda não o grava (UC-V381).

## UC-V469 · Material por m² sem estoque é produto, não serviço `[should]`

**Status:** 🧪 — `tests/js/sells-v3-venda-fechada.test.tsx`. NASCE SEM RUN: sem veredito no manifesto ainda

- **Dado** um produto ligado a um material da gráfica e sem controle de estoque,
- **Quando** aparece na busca e no lançamento,
- **Então** lê-se "sem controle de estoque" e "produto". Antes dizia "serviço" e pedia um funcionário.
- **E** o que não é material e não controla estoque segue "serviço".

## UC-V470 · Quem vende em mais de uma loja escolhe a loja da venda `[must]` `[V0]` `[T0]`

**Status:** 🧪 — `tests/Feature/Sells/GraficaVendaComMedidaTest.php`, `tests/js/sells-v3-loja-numero-bonificacao.test.tsx`. NASCE SEM RUN: sem veredito no manifesto ainda

- **Dado** uma pessoa com duas lojas e 50 m² de lona em cada,
- **Quando** troca a loja e vende 5,19 m²,
- **Então** a venda é da loja escolhida e a baixa sai dela (44,81); a outra segue com 50, e a próxima venda começa na mesma loja.
- **E** trocar a loja não perde cliente nem itens: o saldo passa a ser o dela e o preço só muda se a tabela mudar.
- **E** com uma loja só a tela não pergunta; loja sem permissão ou de outra empresa não abre; na venda gravada a loja só aparece.

## UC-V471 · Número da venda digitado por quem pode `[must]` `[T0]`

**Status:** 🧪 — `tests/Feature/Sells/GraficaVendaComMedidaTest.php`, `tests/js/sells-v3-loja-numero-bonificacao.test.tsx`. NASCE SEM RUN: sem veredito no manifesto ainda

- **Dado** uma pessoa com a permissão de incluir e editar o número,
- **Quando** digita um número, **Então** a venda grava com ele; vazio, o sistema numera.
- **E** número que já existe na empresa é recusado, ao criar e ao editar; na empresa vizinha não atrapalha.
- **E** sem a permissão o campo não aparece e o servidor recusa. Preço e desconto já seguiam a permissão de cada um (UC-V384).

## UC-V472 · Bonificação por medida `[must]` `[V0]`

**Status:** 🧪 — `tests/Feature/Sells/GraficaVendaComMedidaTest.php`, `tests/js/sells-v3-loja-numero-bonificacao.test.tsx`. NASCE SEM RUN: sem veredito no manifesto ainda

- **Dado** 5,19 m² a 50,00, **Quando** marca Bonificação e finaliza,
- **Então** grava 259,50 como bonificação, baixa 5,19 m² e não cria conta a receber; a mesma venda, a prazo, cria 259,50.
- **E** a tela não pede prazo nem recebimento; ao editar a medida, continua bonificação e sem conta a receber.

## UC-V473 · Duplicar a venda por medida `[must]` `[V0]` `[T0]`

**Status:** 🧪 — `tests/Feature/Sells/GraficaVendaComMedidaTest.php`, `tests/js/sells-v3-loja-numero-bonificacao.test.tsx`. NASCE SEM RUN: sem veredito no manifesto ainda

- **Dado** uma venda por medida, **Quando** escolhe Duplicar,
- **Então** a cópia abre nesta tela como rascunho, com medidas, preços e arte, e diz de qual venda veio; estoque e dinheiro não mudam.
- **E** ao virar venda, ganha número próprio e só então sai do estoque.
- **E** venda sem medida, ou empresa sem esta tela gravando, segue no editor de sempre.

## UC-V474 · O item por medida leva a natureza até a nota `[must]` `[V0]` `[T0]`

**Status:** 🧪 — `tests/Feature/Sells/GraficaVendaComMedidaTest.php`, `tests/js/sells-v3-item-gravando.test.tsx`. NASCE SEM RUN: sem veredito no manifesto ainda

- **Dado** placa sob encomenda cadastrada como serviço (24.01) e etiqueta para revenda como mercadoria, na mesma venda por medida,
- **Quando** a venda é gravada, editada ou duplicada,
- **Então** a NFS-e recebe só a placa e a NF-e só a etiqueta; as duas partes somam o total da venda, com o desconto na proporção.
- **E** a aba Tributação do item de serviço diz que ele sai na NFS-e, com o item da lista, sem ICMS nem NCM.
- A natureza é do produto e quem decide é o Fiscal: a mesma peça vendida para uso e para revenda pede dois produtos. Sem decisão, é mercadoria.

## UC-V475 · Em tela de 720 px, quem vende vê os itens e o botão da vez `[must]`

**Status:** 🧪 — `tests/js/sells-v3-tela-baixa.test.tsx`; a foto em 1280 × 720 e 1440 × 900 confere a altura. NASCE SEM RUN: sem veredito no manifesto ainda

- **Dado** a gravação ligada, **Quando** troca o cliente,
- **Então** os detalhes do destinatário continuam recolhidos, com documento e cidade na linha, e os itens ficam à vista; um clique abre.
- **Quando** lança um item, **Então** "Adicionar à venda" fica preso à base da janela, e o aviso com Desfazer não passa por cima dela.
- **Quando** marca Bonificação, **Então** o total não diz "Falta receber".
- **Dado** a empresa que grava e um usuário sem loja liberada, **Então** a tela diz o que pedir ao administrador, e não "Preview de design" (UC-V385).

## UC-V476 · O papel sai sozinho ao gravar, se a pessoa quiser `[should]`

**Status:** 🧪 — `tests/js/sells-v3-acrescimo-e-papel.test.tsx` e `tests/Feature/Sells/GraficaVendaComMedidaTest.php` (UC-V463). NASCE SEM RUN: sem veredito no manifesto ainda

- **Dado** a faixa "Venda 0034 gravada" (UC-V463),
- **Então** ela tem "Imprimir" e a caixa "Imprimir sozinho nas próximas", desligada. A escolha é daquele computador, não da empresa.
- **Quando** a caixa está ligada e a próxima venda grava,
- **Então** a janela de impressão abre com a ordem de entrega (UC-V462) ou, sem ela, com o recibo da empresa.
- **E** sai uma vez por venda: voltar no navegador não repete. Se o navegador não deixar, a tela diz e o papel continua à mão.
- **Limite:** quem confirma a impressora é a pessoa, na janela do navegador.

## UC-V477 · O acréscimo da venda entra no total, na conta a receber, no papel e na nota `[V0]` `[must]`

**Status:** 🧪 — `tests/js/sells-v3-acrescimo-e-papel.test.tsx` e `tests/Feature/Sells/GraficaVendaComMedidaTest.php`. NASCE SEM RUN: sem veredito no manifesto ainda

- **Dado** uma venda de 339,50 (259,50 de serviço e 80,00 de mercadoria),
- **Quando** a pessoa usa "+ Acréscimo" no Fechamento, põe 20,00 e escreve "Urgência",
- **Então** a venda e a conta a receber ficam em 359,50, o papel mostra "Urgência 20,00" e a nota distribui: 274,79 no serviço e 84,71 na mercadoria.
- **E** a venda reaberta deixa mudar ou tirar; sem mexer, volta como estava. Os outros valores à parte não mudam.
- **E** valor que veio da OS (mão de obra, serviço de terceiro, peça sem cadastro) só aparece, porque a nota o separa pelo nome.
- **E** na linha e no lançamento do item o campo de acréscimo não aparece, porque lá ele era recusado ao gravar (UC-V381).
- **E** acréscimo negativo não grava: para baixar o valor existe o desconto.
- **Fora, de propósito:** imposto do pedido em venda nova. A tela de venda de sempre também não tem; na nota ele entraria como outras despesas, em cima do preço. O já gravado segue no total (UC-V457).

## UC-V478 · A tela diz cada número uma vez, e a venda vazia não cobra nada `[should]`

**Status:** 🧪 — `tests/js/sells-v3-tela-baixa.test.tsx`, `tests/js/sells-v3-balcao-sem-mouse.test.tsx`, `tests/js/sells-v3-linha-da-grafica.test.tsx` e `tests/Feature/Sells/GraficaVendaComMedidaTest.php`. NASCE SEM RUN: sem veredito no manifesto ainda

- **Dado** a venda sem item, **Então** o Fechamento diz "Sem itens": nem "A receber", nem "Pagamento exato 0,00".
- **Dado** 3 peças de 0,73 × 2,37 m, **Então** a linha diz "3 peças de 0,73 × 2,37 m" embaixo do código, ao lançar e ao reabrir, com a terceira casa só quando ela não é zero.
- **Quando** lança por medida, **Então** a área aparece ao lado das medidas e o total no rodapé, uma vez cada; a área das peças só se repete quando a cobrada é outra (perda, mínimo ou emenda).
- **E** no celular o aviso com Desfazer aparece no alto, e não em cima do total e do "Finalizar venda"; o nome do item fica inteiro à vista, e a quantidade não some embaixo das ações.
- **E** no computador o "Falta receber" fica na faixa do recebimento; em coluna única, também junto do botão.
- **Quando** a venda grava, **Então** só a faixa verde com o número avisa: o aviso solto "Venda adicionada com sucesso" não repete. Aviso com outra informação continua aparecendo.
- **E** o cliente padrão que nasceu "Walk-In Customer" aparece como "Consumidor final". O cadastro não muda.

## UC-V479 · O que a tela promete, ela faz `[must]`

**Status:** 🧪 — `tests/js/sells-v3-tela-baixa.test.tsx` e `tests/Feature/Cliente/BuscaClienteVariasPalavrasTest.php`. NASCE SEM RUN: sem veredito no manifesto ainda

- **Quando** aperta F2, **Então** abre a consulta de clientes, como o botão diz. Com uma janela aberta, a tecla é da janela.
- **Quando** busca um cliente, **Então** lê "Buscando…" até a resposta chegar, e só depois "Nenhum cliente encontrado".
- **E** a consulta mostra o CPF ou CNPJ do cadastro e procura por ele e pela cidade, só para quem pode vender; no celular, o documento e a cidade ficam embaixo do nome; as outras buscas de cliente seguem iguais, sem o documento. Onde a empresa esconde o documento de uma função (UC-SEGU-38), ela não o lê nem busca por ele.
- **Quando** a venda grava, **Então** a faixa verde vem para a vista e, com mouse, o cursor volta à busca para a próxima venda.
- **E** abaixo de 1536 px "Impostos" é só o ícone e o total do item fica à vista; no celular a página não rola para o lado.
- **E** com desconto no lançamento, "Sai a R$ …" só aparece quando a conta chegou.

## UC-V480 · Bonificação não passa pelo limite de crédito `[V0]` `[must]`

**Status:** 🧪 — `tests/Feature/Sells/GraficaVendaComMedidaTest.php`. NASCE SEM RUN: sem veredito no manifesto ainda

- **Dado** um cliente com limite de crédito zero, **Quando** grava ou edita uma bonificação, **Então** ela entra: não vira conta a receber. A venda a prazo segue barrada.
- **E** a bonificação já dada não conta como dívida no limite da próxima venda.
- **E** ao editar, vale o tipo gravado na venda, e não o que a tela manda.

## UC-V481 · A venda repetida vai para a produção `[V0]` `[must]`

**Status:** 🧪 — `tests/Feature/Sells/GraficaVendaComMedidaTest.php`. NASCE SEM RUN: sem veredito no manifesto ainda

- **Dado** uma venda por medida duplicada, numa empresa que produz por OS,
- **Quando** a cópia vira venda nesta tela,
- **Então** ela entra nas etapas e é aprovada como a venda nova, e as OS abrem. Antes ficava sem etapa e a produção não começava.
- **E** salva antes como rascunho, ela espera na etapa de orçamento e é aprovada ao virar venda.
- **E** editar depois não repete a etapa.
- **Limite:** cópia que já virou venda antes disto continua sem etapa.

## UC-V482 · A recusa fica até a venda ser corrigida `[must]`

**Status:** 🧪 — `tests/js/sells-v3-balcao-sem-mouse.test.tsx`. NASCE SEM RUN: sem veredito no manifesto ainda

- **Dado** uma venda recusada (prazo, desconto, limite de crédito), **Quando** só saio do campo, sem mudar o valor, **Então** o aviso continua.
- **Quando** corrijo, seja o item, o desconto, o pagamento, o prazo ou o cliente, **Então** ele some.
- **E** o Ctrl+Enter grava também com o foco numa caixa de marcar ou numa lista.

