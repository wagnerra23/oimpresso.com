---
id: resources-js-pages-produto-create-charter
page: /products/create
component: resources/js/Pages/Produto/Create.tsx
related_prototype: prototipo-ui/cowork/Wagner/produto-blade-forms.jsx
owner: wagner
status: draft
last_validated: "2026-07-17"
parent_module: Produto
related_adrs: [104, 149, 93, 107, 358, 264]
related_us: [US-PROD-020, US-PROD-023]
related_runbook: memory/requisitos/Produto/_telas/RUNBOOK-produto-create.md
related_visual_comparison: memory/requisitos/Produto/_telas/produto-create-visual-comparison.md
tier: A
charter_version: 4
mwart_pattern_reuse:
  blueprint_cowork: "prototipo-ui/cowork/Wagner/produto-blade-forms.jsx"
  blueprint_screenshot_approval: "SYNC_LOG (pendente — Wave 2 B4 Produto 2026-05-15)"
  derived_screens: [Create]
  divergence_from_blueprint: "none — o bloco FormProduto do blueprint é a tradução do PRÓPRIO create.blade.php desta tela. A divergência antiga ('form full-width, não Cockpit 3-col') descrevia a distância até o blueprint ERRADO (produtos-page.jsx, que é o Index); contra o blueprint certo ela não existe"
---

# Page Charter — /products/create (DRAFT)

> **v2 (2026-07-17).** A v1 nasceu em Wave 2 B4 (2026-05-15, Agent W2-C paralelo) e **nunca foi
> confrontada com a execução**. Esta v2 não redesenha nada — ela **corrige o que o CI provou falso**
> (US-PROD-020, o trio do Create). Três coisas que a v1 afirmava e não eram verdade estão marcadas
> `⚠️ REVOGADO` abaixo. Deriva de Index/produto-cockpit blueprint via ADR 0149.
>
> **Contrato executável da tela:** [`Create.casos.md`](Create.casos.md) — `UC-PCAD-01..06`
> (`tests/Feature/Produto/CadastroProdutoContratoTest.php`, lane `Estoque · MySQL`).
>
> **Precedência** (`proibicoes.md` §REGRA DE PRECEDÊNCIA): *teste verde citando o UC > `casos.md` >
> este charter > SPEC*. **Onde este charter discordar do teste, o teste ganha** — é o que esta v2 faz.

## Mission

Cadastrar produto novo (single/variable/combo) com validação cliente-side TypeScript + server-side Laravel. Preserva pipeline UPOS legacy (geração SKU server-side, sync product_locations, Media upload). Todos os campos ficam visíveis nas 4 seções abertas do protótipo; nenhuma é recolhível. _(Até a v3 este parágrafo dizia "8 campos sempre visíveis + ~22 colapsáveis em `<details>` 'Avançado'". A seção recolhível, que no fim se chamava "Mais opções", saiu com o [#10380](https://github.com/wagnerra23/oimpresso.com/pull/10380), mergeado em 2026-11-05.)_

## Goals — Features (faz)

- AppShellV2 + PageHeader "Novo produto" + "Voltar à lista"
- 4 seções Card na forma do protótipo (`produto-blade-forms.jsx`, desde 2026-11-04): Dados do produto · Configurações · Fiscal · Impostos e preços
- Rodapé de ações: Cancelar · "Salvar e adicionar preços por grupo" (só com grupo de preço) · "Salvar e adicionar outro" · Salvar (`UC-PCAD-18`)
- Dados do produto: name · sku · barcode_type · unit · sub_units · category · sub_category · brand · enable_stock · alert_quantity · product_description, entre outros
- Configurações (aberta, não recolhível): weight e dimensões · enable_sr_no · expiry (se enabled) · Locais de armazenagem (se controla estoque) · custom_fields com o nome da empresa
- Impostos e preços: type (simples/variável/combo) · tax · preços
- _Até 2026-11-05 os campos de Configurações ficavam numa seção recolhível ("Avançado", depois "Mais opções"); a lista acima é a do código em 2026-11-25 (`_components/formulario/Bloco*.tsx`)._
- Defaults: type='single' · enable_stock=true · tax_type='exclusive'
- Suporte duplicate via `?d=N` (preenche form com produto+`(copy)`)
  - _Esclarecimento datado (2026-12-22, `UC-PCAD-38`): o SKU **não** é copiado. A cópia abre com o SKU em branco, como no Blade, e o servidor gera um novo._
- TypeScript estrito sem `any`
- Multi-tenant: dropdowns via business_id scope
- Cores semânticas tokens OKLCH Cowork

- Coleção e estação, só com a chave de loja `colecao` (`UC-VLOJ-160`) · gerador de grade cor × tamanho, só com `grade_cruzada` (`UC-VLOJ-170`) · "Repetir na cor" nas fotos da grade (`UC-VLOJ-171`)

## Non-Goals (NÃO faz)

> ⚠️ Anti-alucinação. Wagner aprova.

- ❌ Variation builder dinâmico inline (variable type — Wave 3)
  - _Revogado datado (2026-12-22): o variável ganhou a grade no Novo por decisão do [F] em 2026-11-17 (`UC-PCAD-32`, `UC-PCAD-33`). Segue Non-Goal só o **composto** (`UC-PCAD-11`), que espera a D2 (SDD §10.6)._
- ❌ Combo composition picker inline (combo type — Wave 3)
- ❌ Multi-image gallery upload (apenas 1 image — paridade legacy)
  - _Esclarecimento datado (2026-11-19, UC-PCAD-33): vale para a imagem do PRODUTO. As fotos de cada valor da grade do variável (`variation_images_0_<n>[]`, várias por valor) são paridade com o `product_variation_row.blade.php`, pedidas pelo [F]._
- ❌ NÃO gera SKU client-side (server-side em `store()`)
- ❌ NÃO modifica método `store()` PHP (out of scope)
  - _Exceção datada (2026-10-15, UC-PCAD-07): o `store()` passou a aceitar `origem_mercadoria` (0–8), gravado só quando o campo vem. Nada mais do método mudou._
  - _Exceção datada (2026-10-20, UC-PCAD-13): o `store()` passou a aceitar `ncm` (8 dígitos, só números), gravado só quando o campo vem cheio. Sem NCM o produto nasce com o `'0'` da coluna. Nada mais do método mudou._
  - _Exceção datada (2026-10-21, UC-PCAD-15): o `store()` passou a aceitar `cest` (7 dígitos, só números), gravado só quando o campo vem cheio. Sem CEST a coluna fica nula. Nada mais do método mudou._
  - _Exceção datada (2026-11-16, UC-PCAD-31): o `store()` passou a recusar nome vazio e unidade vazia, com as mesmas mensagens do cadastro rápido. Nada mais do método mudou._
  - _Exceção datada (2026-11-17, UC-PCAD-32): o `store()` passou a recusar, em produto variável, modelo de variação de outra empresa, valor de outro modelo, grade sem modelo e grade sem valor. Nada mais do método mudou._
  - _Exceção datada (2026-11-19, UC-PCAD-33): o `store()` passou a recusar, em produto variável, sub-SKU digitado que se repete na grade ou que já é SKU ou sub-SKU de outro produto da mesma empresa (o Blade conferia na tela, por `validateVaritionSkus`). Nada mais do método mudou._
  - _Exceção datada (2026-10-21, UC-PCAD-16): o `store()` passou a aceitar `peso_liquido`, `largura_cm`, `altura_cm` e `comprimento_cm` (números de 0 a 99999, colunas novas em `products`), gravados só quando vêm cheios. Nada mais do método mudou._
  - _Exceção datada (2026-11-06, UC-PCAD-21 · **pede a aprovação do [W]: o merge do PR é a aprovação**): no `submit_type=submit_n_add_opening_stock`, quando o envio vem da tela React (cabeçalho `X-Inertia`), o `store()` devolve `Inertia::location` para a tela de estoque inicial (Blade), em vez do redirect 302 que traria o HTML dela para dentro da página. O envio pelo Blade segue com o mesmo redirect. Nada mais do método mudou._
  - _Exceção datada (2026-12-24, UC-VLOJ-160 e 170): com as chaves de loja `colecao` e `grade_cruzada`, o `store()` aceita `colecao` e `estacao`, e a grade pode vir só com o nome do modelo "Tamanho e cor", que o cadastro acha ou cria. Desligadas, nada muda._
  - _Exceção datada (2026-12-28, UC-PCAD-44, decisão do [L]): o `store()` passou a aceitar `ean`, no simples, no composto e em cada valor da grade, gravado em `variations.ean`, e a recusar o que não é EAN ou já é código de outro produto da empresa. Sem o campo, o produto nasce com o EAN em branco. Preço e estoque não mudaram._
- ❌ NÃO valida SKU duplicate cliente-side (server confirma)
  - _Revogado datado (2026-12-22): desde o `UC-PCAD-34` a tela avisa o SKU repetido ao sair do campo, pela mesma rota do Blade (`/products/check_product_sku`), e o servidor recusa no salvar. Os dois lados conferem._

## UX Targets

- p95 first-paint < 800ms
- 0 erros JS console
- Cabe em 1280px sem scroll horizontal (Larissa)
- TypeScript build verde
- Submit retorna `/products` lista (paridade legacy)
  - _Esclarecimento datado (2026-12-22): vale para o botão **Salvar**. Os botões "Salvar e adicionar …" levam para preços por grupo, outro produto ou estoque inicial (`UC-PCAD-18`, `UC-PCAD-21`)._

## UX Anti-patterns

- ❌ `sessionStorage` (usar `localStorage` com prefixo `oimpresso.produto.`)
- ❌ Cor crua `bg-blue-500`
- ❌ `auth()->user()->business_id` (canon UPOS: `session('user.business_id')`)

## Automation Hooks

- POST `/products` (store legacy intacto)
- GET `/products/create?d=N` duplicate
- Multi-tenant: global scope `business_id`

## Automation Anti-hooks

- ❌ Não dispara emails
- ❌ Não dispara jobs
- ❌ Não escreve no banco em GET
- ❌ Não chama Brain B
- ❌ Não acessa produto de outro `business_id`

## Pest GUARD (F4)

> ⚠️ **REVOGADO na v2 — a lista da v1 era metade promessa.** Os 5 primeiros existem
> (`Wave2CreateInertiaTest`) mas são `file_get_contents` + `toContain` no fonte do `.tsx`: provam que
> uma **string** está no arquivo, não que a tela se comporta. Renomear a variável `dup` deixa vermelho
> sem mudar comportamento. O 6º — `it('Controller isola business_id em dropdowns')` — **nunca existiu**
> (verificado 2026-07-17: `grep -rl "isola business_id em dropdowns" tests/` → vazio). Mesma doença que
> o `SellingPrices.charter.md` carregava com o `it('Controller cross-tenant retorna 404')`, e que o
> [#4300](https://github.com/wagnerra23/oimpresso.com/pull/4300) derrubou.

O contrato de comportamento mora no [`Create.casos.md`](Create.casos.md) — `UC-PCAD-01..06`, defendidos
por `tests/Feature/Produto/CadastroProdutoContratoTest.php` (lane `Estoque · MySQL`, biz=1 + biz=2).
_Atualização datada (2026-12-22): o tenant canônico de teste é o **98** desde a [ADR 0358](../../../../memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md), que substituiu a 0101; o biz=1 + biz=2 acima é o retrato de 2026-07-17. Os UCs vivos vão até `UC-PCAD-34`, não `06`._
Os `Wave2Create*Test` ficam como higiene estrutural até alguém decidir se apagam ou viram teste de
verdade — **nenhum UC os cita de propósito**.

## 2 bugs reais no controller (independem da migração)

> Correção de rumo (2026-07-17, [F]): a v2 deste charter chamava **4 UCs de "bugs"**. **Estava errado**
> — 2 deles (`UC-PCAD-02` validação, `UC-PCAD-03` defaults) **não são bugs**, são **gaps de paridade**
> (ver grade abaixo): o UltimatePOS valida client-side no Blade e os defaults moram no form. Sobram
> **2 bugs reais**, que vivem no `store()`/`create()` e independem de qual front chama:

- **✅ `UC-PCAD-06` (500→404) — corrigido neste PR.** `ProductController@create` L539 `find()`→
  `findOrFail()`. Duplicar produto de outro business dava 500 (acesso a `->name` de `null`); o scope
  de business já estava lá, agora dá 404 limpo. Failing-first, padrão #4300.
- **🔶 `UC-PCAD-05` (cross-tenant Tier 0) — achado real, US própria.** O `store()` grava `category_id`
  de outro business (`$request->only()` sem `exists:` escopado; família do `UC-PTAB-04`/#4300).
  **Não corrigido aqui** — mexe no `store()` legado (~6.4k chamadas) e exige Pest nos caminhos antigos
  no CT 100 (fora nesta sessão). Task MCP criada. O §Automation Anti-hooks diz *"❌ Não acessa produto
  de outro `business_id`"* — verdadeiro pro **produto**, mas o **insumo** (FK) precisa do mesmo scope.
  - _Atualização datada (2026-12-22): o guarda entrou no `store()` depois desta nota (comentário `UC-PCAD-05` no `ProductController`, com teste no `CadastroProdutoContratoTest`). O Editar ganhou o mesmo guarda, com o imposto incluído, no [#13234](https://github.com/wagnerra23/oimpresso.com/pull/13234) (`UC-PEDIT-38`)._

## Paridade Blade → React (o que a casca draft ainda não migrou)

> O cadastro **real em produção** é o Blade `resources/views/product/create.blade.php` + `store()`.
> O `Create.tsx` é **draft** — cópia ~70% completa. A migração fecha esta lista. Ancorado no Blade
> lido por inteiro (395 linhas) + `useForm` do React (2026-07-17). Legenda: ✅ migrado · ⚠️ parcial · ❌ falta.

> _Coluna "Estado em 2026-12-22" acrescentada nesta data, conferida no código (`Create.tsx`, `_components/formulario/`, `ProductController`). As três primeiras colunas são o retrato de 2026-07-17._

| Falta no React | Blade (linha) | Crit. | Estado em 2026-12-22 |
|---|---|---|---|
| **Formação de preço** (`single_dpp`/`_inc_tax`, `profit_percent`, `single_dsp`/`_inc_tax`, todos `required`) | `single_product_form_part` L26-47 | **P0** `[V0]` | ✅ `UC-PCAD-09` |
| **Imagem** (upload) | L157 + form-part L52 | **P0** | ✅ `UC-PCAD-29` |
| **Validação client-side** (`required` + jQuery validate em ~8 campos) | todo o form | P1 | ⚠️ nome e unidade também no servidor (`UC-PCAD-31`); avisos de NCM, CEST e EAN (`UC-PCAD-14/15/17`) |
| **custom_field 5-20** (React só 1-4) | L272+ | P1 | ✅ os 20, com o nome da empresa (`UC-PCAD-24`) |
| **`product_racks`** (rack/row/position) | L240-249 | P1 | ✅ `UC-PCAD-22` |
| **`module_form_part` / `pos_module_data`** (campos de módulos) | L144, L303 | P1 | ❌ falta |
| **`type=variable`** (grade tam×cor) · **`type=combo`** (picker) | partials | P1 (já Non-Goal "Wave 3") | ⚠️ variável ✅ (`UC-PCAD-32/33`); composto ❌ (`UC-PCAD-11`, espera a D2) |
| `secondary_unit_id` · `product_brochure` · `preparation_time_in_minutes` · quick-add unidade/marca | L71/168/297/54 | P2 | ⚠️ folheto ✅ (`UC-PCAD-29`) e cadastro rápido de unidade e marca ✅ (`UC-PCAD-28`); unidade secundária e tempo de preparo ✅ (`UC-PCAD-42`) |

> **Nota sobre os defaults/validação:** o §Goals abaixo lista "Defaults: type='single'…" — correto
> **sobre o form** (Blade + `useForm`). O `store()` não default nem valida server-side, **por design**
> UltimatePOS (validação é client). Isso **não é bug** — é a arquitetura legada que a migração herda.
> O `CU-PROD-01.1` do SDD dizer *"validados client **+ server**"* é o único ponto impreciso (só client).
>
> _Atualização datada (2026-12-22): deixou de ser verdade. O `store()` recusa no servidor nome e unidade vazios (`UC-PCAD-31`), SKU repetido (`UC-PCAD-34`), NCM, CEST, origem, peso e dimensões fora do formato (`UC-PCAD-07/13/15/16`), grade do variável inválida (`UC-PCAD-32/33`), política de preço (`UC-PCAD-23`) e insumo de outra empresa (`UC-PCAD-05`). Os padrões (`type`, `tax_type`) continuam só no form. Cada exceção está datada em §Non-Goals._

## Refs

- Contrato executável: [`Create.casos.md`](Create.casos.md) · irmão que fechou o trio primeiro: [`SellingPrices.casos.md`](SellingPrices.casos.md)
- SDD (âncora dos CU): [`SDD-tela-cadastro-produto-v1.0.md`](../../../../memory/requisitos/Produto/SDD-tela-cadastro-produto-v1.0.md) §6.1 — `CU-PROD-01` · `CU-PROD-07`
- SPEC (a US que pediu este trio): [`SPEC.md`](../../../../memory/requisitos/Produto/SPEC.md) — US-PROD-020
- Blueprint: `produto-cockpit/produto-cockpit-page.jsx`
- RUNBOOK: [`memory/requisitos/Produto/_telas/RUNBOOK-produto-create.md`](../../../../memory/requisitos/Produto/_telas/RUNBOOK-produto-create.md)
- Visual comparison: [`memory/requisitos/Produto/_telas/produto-create-visual-comparison.md`](../../../../memory/requisitos/Produto/_telas/produto-create-visual-comparison.md)
  <br>_(a v1 apontava os dois pra `memory/requisitos/Inventory/…` — a pasta não tem mais esses arquivos; link-rot corrigido nesta v2, mesmo caso do `SellingPrices.charter.md` v2.)_
- ADR 0149 screen-pattern reuse · ADR 0264 (casos-gate G-1/G-2/G-5/G-6/G-7) · [ADR 0358](../../../../memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md) (teste no tenant 98, nunca biz=4; substituiu a 0101)

## Histórico

| Data | Autor | Mudança |
|---|---|---|
| 2026-05-15 | [W2-C] | Charter criado em Wave 2 B4 Produto (Agent paralelo W2-C). |
| 2026-07-17 | [F+CC] | **v2** — fecha o trio (US-PROD-020): + link pro `Create.casos.md`. **§Pest GUARD REVOGADO** (teste fantasma). + §Backlog com "4 vermelhos do CI" **(depois corrigido na v3)**. |
| 2026-07-17 | [F+CC] | **v3 — correção de rumo ([F] pegou meu erro).** A v2 chamou os 4 vermelhos de "bugs". Errado: analisei a **casca React `Create.tsx`** (draft) como se fosse o cadastro — o real é o **Blade** `create.blade.php` + `store()`. Reclassificado: **02/03 não são bugs** (validação client-side no Blade + defaults no form, por design UltimatePOS) → viraram **§Paridade Blade→React** (grade do que falta migrar). **05** (cross-tenant) = achado Tier 0 real → US própria. **06** (500→404) = corrigido neste PR. §Pendência do preço vira 1ª linha da grade de paridade (o Blade tem preço; a casca React não migrou). |
| 2026-10-20 | [M+C] | O cadastro ganha o campo NCM (`UC-PCAD-13`) e o aviso de NCM faltando (`UC-PCAD-14`), decisão [M] (`CU-PROD-16`/`CU-PROD-18` do SDD). §Non-Goals: segunda exceção datada ao *"NÃO modifica `store()`"*, no mesmo formato da primeira. O Non-Goal em si não muda: revê-lo é decisão [W]. |
| 2026-10-21 | [M+C] | O cadastro ganha o campo CEST (`UC-PCAD-15`), ao lado do NCM. §Non-Goals: terceira exceção datada ao *"NÃO modifica `store()`"*, no mesmo formato das anteriores. |
| 2026-10-21 | [M+C] | "Mais opções" ganha peso líquido e dimensões da embalagem (`UC-PCAD-16`), e o "Peso" de sempre passa a se chamar "Peso bruto (kg)". §Non-Goals: quarta exceção datada ao *"NÃO modifica `store()`"*. |
| 2026-11-25 | [W+C] | Mission e Goals deixam de descrever a seção recolhível "Avançado" (que saiu com o #10380, em 2026-11-05): os campos foram listados pelas seções que o código renderiza hoje. Sem mudança de comportamento. |
| 2026-12-28 | [L+C] | O EAN ganha campo próprio, separado do SKU (`UC-PCAD-44`), com "Bipar" próprio; o do SKU continua (decisão do [W] em 2026-12-29, `UC-PCAD-28`). §Non-Goals: exceção datada ao *"NÃO modifica `store()`"*. |
| 2026-12-22 | [M+C] | **v4** — alinha o charter aos casos, sem mudar comportamento: Non-Goals do variável e do SKU repetido revogados com data (`UC-PCAD-32/33/34`); nota "o `store()` não valida no servidor" atualizada; grade de paridade com a coluna do estado de hoje; Salvar × "Salvar e …"; ADR 0101 → 0358 (tenant 98); status do `UC-PCAD-05`. |
