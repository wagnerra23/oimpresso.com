---
id: resources-js-pages-produto-create-casos
casos: Cadastro de produto · /products/create
irmaos: Create.charter.md (lei)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — o produto que NASCE do cadastro não muda quando a tela vira aba.
owner: wagner
last_run: "2026-12-29"
last_run_ci: "PR de 2026-12-28 (o EAN ganha campo próprio, UC-PCAD-44 e UC-PEDIT-45; o Bipar fica no SKU e entra também no EAN, UC-PCAD-28 e UC-PEDIT-28): local, sobre o main de 2026-12-29, passaram os 305 testes de 37 arquivos (os do formulário de produto e os do Consultar produto da Venda V3); o CadastroProdutoEanTest (Pest) aguarda a lane Estoque · MySQL. O CI deste PR é a prova que vale. Antes: PR de 2026-12-25 (campos que faltavam no Novo, UC-PCAD-42): local, EditarProdutoNadaMudaTest (Pest) e os Vitest de produto passaram. O CI deste PR é a prova que vale. Antes: PR de 2026-12-24 (coleção, grade cor × tamanho e foto na cor, UC-VLOJ-160, 170 e 171, atrás das chaves de loja): local, os 520 testes dos 68 arquivos tests/js/produto-* passaram; nenhum UC-PCAD mudou de comportamento. Antes: Revalidação de 2026-12-23: o #13241 mudou só o SKU da cópia na Create.tsx (começa em branco, UC-PCAD-38); a regra do UC-PCAD-35 e a recusa de vínculo ficam no servidor e não mudaram. Medido em 2026-12-23 no commit d45256b0bd, que já tem o #13241: no CT 100, no tenant 98, passaram os 284 testes de servidor do cadastro, dos vínculos, dos limites, da origem e da edição em massa, sem nenhum pulado; na tela passaram os 173 testes dos 19 arquivos que citam UC-PCAD, com produto-duplicar-sku e produto-grade entre eles. O CI deste PR é a prova que vale. Antes: PR de 2026-12-22 (modelo de variação de outra empresa, UC-PCAD-32, que o Novo já recusava): no CT 100, os 24 testes do ProdutoVinculoDeOutraEmpresaTest passaram, 5 deles vermelhos antes da correção. O CI deste PR é a prova que vale. Antes: PR de 2026-12-22 (valores e limites, UC-PCAD-36): no CT 100, os 32 testes do ProdutoValoresELimitesTest passaram, 29 deles vermelhos antes da correção. O CI deste PR é a prova que vale. Antes: PR de 2026-12-22 (vínculo de outra empresa, UC-PCAD-35): no CT 100, os 17 testes do ProdutoVinculoDeOutraEmpresaTest passaram, 16 deles vermelhos antes da correção; local, os Vitest de produto passaram. O CI deste PR é a prova que vale. Antes: PR de 2026-11-25 (cabeçalho fixo com o fundo da página, bg-page-cream/85 no lugar de bg-background/85; só cor, nenhum comportamento): local, sobre o main de 2026-11-25, os 427 testes dos 53 arquivos tests/js/produto-* passaram; nenhum UC fala do cabeçalho. Antes: 2026-11-25, PR só de documentação (backlog de Locais de armazenagem marcado como UC-PCAD-22; versão do charter nas Refs): revalidado contra o CI do main. Pest: lane PHP / Pest (Estoque · MySQL), run 45507444487 job 138846192196 em d718aced (depois do #11265, último commit da Create.tsx), 684 passed (3411 assertions). React: run 45601136039 em 870849b77e, job Frontend / Vite build 139160041356 verde, 63 arquivos e 423 testes no step dos produto-*, incluindo os 37 do produto-formulario. Nenhum comportamento mudou. Antes: PR de 2026-11-17 (texto do UC-PCAD-28 e do UC-PCAD-30 alinhado ao conserto do #10998, em que a caixa de seleção ignora o valor vazio que chega antes de a lista ter a opção): no CI do main (run 44139643561, commit daf3d29161), os 12 testes do produto-rascunho-aviso, os 5 do produto-bipar-cadastro-rapido e os 2 do select-valor-vazio passaram; só o texto mudou, nenhum comportamento. Antes: PR de 2026-11-16 (rascunho e aviso ao sair, UC-PCAD-30): local, os 11 testes do produto-rascunho-aviso e os 351 dos 45 arquivos tests/js/produto-* passaram; os UCs anteriores não mudaram de comportamento; o Pest aguarda a lane Estoque · MySQL. Antes: PR de 2026-11-16 (imagem e folheto, UC-PCAD-29): local, os 5 testes do produto-imagem-folheto passaram; os UCs anteriores não mudaram de comportamento; o Pest aguarda a lane Estoque · MySQL. Antes: PR de 2026-11-16 (Bipar e o botão + de unidade e marca, UC-PCAD-28): local, os 5 testes do produto-bipar-cadastro-rapido passaram; os UCs anteriores não mudaram de comportamento; o Pest aguarda a lane Estoque · MySQL. Antes: PR de 2026-11-16 (subcategoria, sub-unidades e IMEI, UC-PCAD-25 a UC-PCAD-27): local, os 8 testes do produto-subcampos passaram; os UCs anteriores não mudaram de comportamento; o Pest aguarda a lane Estoque · MySQL. Antes: PR de 2026-11-16 (campos personalizados com o nome da empresa, UC-PCAD-24): local, os 6 testes do produto-campos-personalizados, os 3 do produto-editar-preserva e os 37 do produto-formulario passaram; os UCs anteriores não mudaram de comportamento; o Pest do UC-PCAD-24 aguarda a lane Estoque · MySQL. Antes: PR de 2026-11-10 (política de preço no Novo, UC-PCAD-23, CU-PROD-21): local, 301 testes passaram nos 37 arquivos tests/js/produto-*, incluindo os 8 do produto-politica-preco; os UCs anteriores não mudaram de comportamento; o Pest do UC-PCAD-23 aguarda a lane Estoque · MySQL. Antes: PR de 2026-11-09 (bloco Locais de armazenagem no Novo, UC-PCAD-22, CU-PROD-20): local, 284 testes passaram nos 35 arquivos tests/js/produto-*, mais os 9 do produto-armazenagem; os UCs anteriores não mudaram de comportamento; o Pest do UC-PCAD-22 aguarda a lane Estoque · MySQL. Antes: PR de 2026-11-06 (Salvar e adicionar estoque inicial, UC-PCAD-21): local, 51 testes passaram em 4 arquivos do formulário, incluindo os 3 novos do produto-acoes.test.tsx; o Pest do UC-PCAD-21 aguarda a lane Estoque · MySQL. Antes: PR de 2026-11-06 (aviso de margem mínima, UC-PCAD-20): local, 65 testes passaram em 6 arquivos do formulário, incluindo produto-margem-minima.test.tsx (4); o Pest do UC-PCAD-20 aguarda a lane Estoque · MySQL. Antes: PR de 2026-11-05 (método de custo na tela React, UC-PCAD-19): local, 69 testes passaram em 8 arquivos do formulário de produto, incluindo produto-cadastro-metodo-custo.test.tsx (7). Antes: PR de 2026-11-05 (tema escuro da página e linhas de Configurações como no protótipo, sem mudança de comportamento): local, 62 testes passaram em 7 arquivos do formulário de produto (produto-formulario, acoes, tipo, locais, preco, editar-preserva, editar-preco); medição no navegador com o CSS real nos temas claro e escuro, em 1280, 1440 e 1920. Antes: PR #10380 (forma do protótipo nas seções e rodapé de ações, UC-PCAD-18), 2026-11-04, head 0bf76f7f: job Frontend / Vite build 126886233167 verde, 22 arquivos, 37 testes em produto-formulario.test.tsx e 3 em produto-tipo.test.tsx; lane PHP / Pest (Estoque · MySQL) job 126886234038 verde. O produto-acoes.test.tsx (UC-PCAD-18) entra na lista do job neste PR; naquele head rodou só local: 5 passaram. Antes: PR #9736 (peso e dimensões, UC-PCAD-16), 2026-10-24, head f58ef91a com o CEST e o NCM já no main: lane PHP / Pest (Estoque · MySQL) job 121018350150 verde (conclusion success); job Frontend / Vite build 121018349478: 105 testes passaram em 14 arquivos, 28 deles em produto-formulario.test.tsx. Antes: PR #9736 (peso e dimensões, UC-PCAD-16), 2026-10-21: lane PHP / Pest (Estoque · MySQL), job 119380189319: 529 passed (2487 assertions), com os casos UC-PCAD-15 e UC-PCAD-16 verdes; job Frontend / Vite build 119380541571: 96 testes passaram em 12 arquivos, 28 deles em produto-formulario.test.tsx. Antes: PR #9670 (NCM no Novo produto, UC-PCAD-13/14), 2026-10-20: lane PHP / Pest (Estoque · MySQL), job 118746611325: 497 passed (2401 assertions), 0 skipped, com os 7 casos do UC-PCAD-13; step Comportamento React do job Frontend / Vite build: 80 testes passaram em 12 arquivos, incluindo produto-formulario.test.tsx. Antes: PR #9482, job 116997588268, 485 passed (2356 assertions)."
---

# Casos de Uso & Aceite — Cadastro de produto

> **Âncora:** `CU-PROD-01` — "Cadastrar produto simples" `[must]` (+ `CU-PROD-07` duplicar) do
> [SDD §6.1](../../../../memory/requisitos/Produto/SDD-tela-cadastro-produto-v1.0.md).
> Os UCs derivam do **contrato** (CU-PROD-01), nunca da implementação — teste derivado do código é
> tautológico e trava o desvio em vez de pegá-lo (`proibicoes.md` §5, entrada 2026-06-05).
>
> **Por que este arquivo nasce agora:** a US-PROD-020 (`p0`) pede `casos.md` das telas críticas
> (Create · SellingPrices · StockHistory). O `SellingPrices` fechou o trio em
> [#4300](https://github.com/wagnerra23/oimpresso.com/pull/4300); este é o segundo.
>
> **O que ele NÃO faz:** não descreve a tela. `[F]` está reconstruindo o cadastro **em abas**
> (Custos · Preço especial — [#4403](https://github.com/wagnerra23/oimpresso.com/pull/4403)). Um
> caso de uso é contrato de **comportamento**, não de layout: "o produto nasce com o preço que o
> operador digitou" vale igual se a caixa mora no `Create.tsx`, numa aba nova ou num drawer.
> Estes UCs são o que a tela nova tem que satisfazer — não um retrato da velha.
>
> **Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC e passa (manifesto não
> regravado) · ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | Caso de uso | Prio | CU-PROD | Teste | Status |
|----|-------------|------|---------|-------|--------|
| UC-PCAD-01 | Cadastro mínimo persiste e o SKU nasce no servidor | must | `CU-PROD-01.2` | `CadastroProdutoContratoTest` | 🧪 passa |
| UC-PCAD-04 | Custo e preço de venda não inflam no parser pt-BR | must `[V0]` | `CU-PROD-01.4` | `CadastroProdutoContratoTest` | 🧪 passa |
| UC-PCAD-06 | Duplicar produto de outro business → 404 (não 500) | should `[T0]` | `CU-PROD-07.2` | `CadastroProdutoContratoTest` | 🧪 passa (fix no PR) |
| UC-PCAD-07 | Produto novo grava a origem da mercadoria escolhida (0–8) | should | `AR-PROD-128` | `ProdutoOrigemMercadoriaTest` | 🧪 passa no CT 100 |
| UC-PCAD-09 | Novo produto simples nasce com o preço digitado, com a conta do Blade | must `[V0]` | `CU-PROD-01.4` | `produto-preco.test.tsx` (Vitest) | 🧪 passa |
| UC-PCAD-10 | Novo produto nasce nos locais do negócio (um local só já vem marcado) | must | `CU-PROD-01` | `produto-locais.test.tsx` (Vitest) | 🧪 passa |
| UC-PCAD-11 | Composto não salva pela tela React: vai para o cadastro clássico (o variável tem a grade, UC-PCAD-32) | must | `CU-PROD-02` | `produto-tipo.test.tsx` (Vitest) | 🧪 passa |
| UC-PCAD-12 | Novo produto grava a validade digitada (com o período, como o Blade) | must | `CU-PROD-01` | `produto-formulario.test.tsx` (Vitest) | 🧪 passa |
| UC-PCAD-13 | Novo produto grava o NCM digitado (8 dígitos), sem exigir NCM | must | `CU-PROD-16` | `CadastroProdutoNcmTest` + `produto-formulario.test.tsx` (Vitest) | 🧪 escrito, sem veredito |
| UC-PCAD-14 | Sem NCM a tela avisa, e o produto é salvo assim mesmo | should | `CU-PROD-18` | `produto-formulario.test.tsx` (Vitest) | 🧪 escrito, sem veredito |
| UC-PCAD-15 | Novo produto grava o CEST digitado (7 dígitos), sem exigir CEST | should | `CU-PROD-16` | `CadastroProdutoCestTest` + `produto-formulario.test.tsx` (Vitest) | 🧪 escrito, sem veredito |
| UC-PCAD-16 | Novo produto grava peso líquido e dimensões da embalagem, opcionais; o peso de sempre é o peso bruto | should | `CU-PROD-17` | `CadastroProdutoPesoDimensoesTest` + `produto-formulario.test.tsx` (Vitest) | 🧪 escrito, sem veredito |
| UC-PCAD-17 | Com tipo EAN-13, EAN-8 ou UPC-A, SKU que não vira código de barras válido é avisado; o produto é salvo assim mesmo | should | `CU-PROD-18` | `produto-formulario.test.tsx` (Vitest) | 🧪 escrito, sem veredito |
| UC-PCAD-18 | O rodapé salva e leva à tela seguinte pelo mesmo `submit_type` do Blade: preços por grupo (só com grupo de preço) ou outro produto | should | paridade `create.blade.php` | `produto-acoes.test.tsx` (Vitest) | 🧪 escrito, sem veredito |
| UC-PCAD-19 | Escolher o método de custo do produto (médio, último ou não definido), como no Blade; sem o Compras no pacote o campo não aparece | should `[V0]` `[T0]` | `UC-FLX-38` · US-COM-024 | `produto-cadastro-metodo-custo.test.tsx` (Vitest) + `MetodoCustoNoCadastroDoProdutoTest` (Pest) | 🧪 escrito, sem veredito |
| UC-PCAD-20 | Com a % de lucro abaixo da margem mínima da empresa (Fluxos), o preço avisa; sem a regra, não avisa | should `[V0]` | `UC-FLX-35` + protótipo (`avisos.margem`) | `produto-margem-minima.test.tsx` (Vitest) + `CadastroProdutoChaveReactTest` (Pest) | 🧪 escrito, sem veredito |
| UC-PCAD-21 | "Salvar e adicionar estoque inicial" salva e abre a tela de estoque inicial; só com `product.opening_stock`, desligado sem controle de estoque | should | paridade `create.blade.php` + protótipo (`pb-formactions`) | `produto-acoes.test.tsx` (Vitest) + `CadastroProdutoEstoqueInicialTest` (Pest) | 🧪 escrito, sem veredito |
| UC-PCAD-22 | No bloco "Locais de armazenagem" (só com estoque controlado), escolher os locais, o endereço e o padrão; ao salvar, o servidor grava o local padrão de armazenagem e o endereço (prateleira, fileira, posição) de cada local, sem criar estoque; padrão fora dos locais de armazenagem ou local de outra empresa é recusado | should `[T0]` | `CU-PROD-20` (decisões [M] 2026-10-22 + #10544) · ADR 0093 · REGRA MESTRE de estoque | `CadastroProdutoLocalPadraoTest` (Pest) + `produto-armazenagem.test.tsx` (Vitest) | 🧪 escrito, sem veredito |
| UC-PCAD-23 | Em "Impostos e preços", escolher a política de preço (Preço fixo · Acompanha o custo · Margem alvo); produto novo começa com Preço fixo; "Margem alvo (%)" só aparece com Margem alvo; ao salvar, o servidor grava a política e a margem, sem mexer em preço; sem a política no envio (Blade) fica Preço fixo; Margem alvo sem margem, margem de 0 ou 100% e política desconhecida são recusadas | should | `CU-PROD-21` (decisão [M] 2026-10-22 · US-PROD-030 pergunta 1) · REGRA MESTRE de valor | `CadastroProdutoPoliticaPrecoTest` (Pest) + `produto-politica-preco.test.tsx` (Vitest) | 🧪 escrito, sem veredito |
| UC-PCAD-24 | Os campos personalizados aparecem com o nome que a empresa deu em Configurações → Rótulos, no tipo escolhido lá (texto, data ou lista com as opções); campo sem nome não aparece; lista sem opções vira texto; na lista, um valor gravado fora das opções continua aparecendo. | should | protótipo do [W] (`produto-blade-forms.jsx`, nota D7 de 2026-10-05) · pedido do [F] 2026-11-16 · paridade `create.blade.php`/`edit.blade.php` · `ProductController::camposPersonalizadosDaEmpresa` | `CadastroProdutoCamposPersonalizadosTest` (Pest) + `produto-campos-personalizados.test.tsx` (Vitest) | 🧪 escrito, sem veredito |
| UC-PCAD-25 | Escolher a subcategoria da categoria escolhida (só as dela); trocar a categoria limpa a subcategoria; o campo só aparece quando a empresa usa categoria e subcategoria; subcategoria de outra empresa não aparece | should `[T0]` | protótipo do [W] (`produto-blade-forms.jsx`) · pedido do [F] 2026-11-16 · paridade `create.blade.php`/`edit.blade.php` · `ProductController::subcategoriasPorCategoria` | `CadastroProdutoSubcamposTest` (Pest) + `produto-subcampos.test.tsx` (Vitest) | 🧪 escrito, sem veredito |
| UC-PCAD-26 | Marcar as sub-unidades relacionadas da unidade escolhida (a principal e as que derivam dela no cadastro de unidades, com o multiplicador de lá); trocar a unidade desmarca as da anterior; o campo só aparece quando a empresa usa sub-unidades; unidade de outra empresa não aparece. | should `[T0]` | protótipo do [W] (`produto-blade-forms.jsx`) · pedido do [F] 2026-11-16 · paridade `create.blade.php`/`edit.blade.php` · `ProductController::subUnidadesPorUnidade` · `Util::getSubUnits` | `CadastroProdutoSubcamposTest` (Pest) + `produto-subcampos.test.tsx` (Vitest) | 🧪 escrito, sem veredito |
| UC-PCAD-27 | Ligar ou desligar "Habilitar IMEI / nº de série" na seção Configurações. Duplicar leva o valor do original. | should | protótipo do [W] (`produto-blade-forms.jsx`) · pedido do [F] 2026-11-16 · paridade `create.blade.php`/`edit.blade.php` | `CadastroProdutoSubcamposTest` (Pest) + `produto-subcampos.test.tsx` (Vitest) | 🧪 escrito, sem veredito |
| UC-PCAD-28 | "Bipar" ao lado do SKU e, desde 2026-12-29, também do EAN: cada um põe o cursor no campo dele e avisa que o leitor está pronto; o "+" ao lado da Unidade e da Marca abre o cadastro rápido, grava pela rota de sempre (`/units`, `/brands`), recarrega só aquela lista e já escolhe o item novo no produto, e a escolha fica mesmo antes de a lista recarregar; sem `unit.create` / `brand.create` o "+" fica desabilitado; recusa do servidor aparece no diálogo e não troca nada | should | protótipo do [W] (`produto-blade-forms.jsx`) · pedido do [F] 2026-11-16 · paridade `create.blade.php` (botão "+" e permissões) | `CadastroProdutoCadastroAuxiliarTest` (Pest) + `produto-bipar-cadastro-rapido.test.tsx` (Vitest) | 🧪 escrito, sem veredito |
| UC-PCAD-29 | Em "Imagem e folheto", escolher a imagem (só imagem) e o folheto (PDF e os formatos do Blade), até 5 MB cada; os arquivos vão com o produto ao salvar (o envio vira multipart só quando há arquivo) e o produto nasce com a imagem e o folheto; arquivo acima de 5 MB é recusado na tela | should | protótipo do [W] (`produto-blade-forms.jsx`) · pedido do [F] 2026-11-16 · paridade `create.blade.php` (imagem, folheto, `document_size_limit`) | `ProdutoMidiaTest` (Pest) + `produto-imagem-folheto.test.tsx` (Vitest) | 🧪 escrito, sem veredito |
| UC-PCAD-30 | O Novo guarda um rascunho no navegador enquanto a pessoa preenche ("Rascunho salvo automaticamente às HH:MM"), numa chave por empresa e usuário que o servidor manda; reabrir o Novo recupera o rascunho com todos os campos, inclusive os de lista (unidade, sub-unidades, marca, categoria, garantia, origem), e avisa, com "Descartar rascunho"; duplicar produto não recupera; salvar com sucesso apaga; arquivos não entram. Com alteração não salva, sair por link do sistema pergunta e fechar ou recarregar a aba avisa; o próprio salvar e as recargas parciais não perguntam | should `[T0]` | protótipo do [W] (`produto-blade-forms.jsx`: rascunho, `beforeunload`) · pedido do [F] 2026-11-16 · ADR 0093 (a chave vem da sessão) | `CadastroProdutoRascunhoTest` (Pest) + `produto-rascunho-aviso.test.tsx` (Vitest) | 🧪 escrito, sem veredito |
| UC-PCAD-31 | Salvar sem unidade é recusado com "Escolha a unidade." embaixo do campo e nenhum produto nasce; sem nome é recusado com "Informe o nome do produto."; com nome e unidade o produto nasce com a unidade enviada | must | `CU-PROD-01` (nome e unidade são o mínimo) · paridade com o cadastro rápido (`cadastroRapido`) e com o `create.blade.php` · teste no navegador de 2026-11-16 (produto sem unidade sumia da lista: a consulta faz `join units`) | `CadastroProdutoObrigatoriosTest` (Pest) | 🧪 escrito, sem veredito |
| UC-PCAD-32 | Produto variável no Novo: a grade (modelo da empresa, formato do sub-SKU, um valor por linha com Enter abrindo a seguinte, os cinco preços de cada valor pela conta do produto simples); a tela recebe os modelos de variação da empresa (Cadastros → Variações) com os valores, e nenhum de outra empresa; ao salvar, o produto nasce com o modelo, os valores e os cinco preços de cada valor; valor digitado que não existe entra no modelo; modelo de outra empresa, valor de outro modelo, sem modelo ou sem valor é recusado e nada nasce (de quem é o modelo, a mesma conferência do Editar, UC-PEDIT-38) | should `[T0]` `[V0]` | decisão do [F] 2026-11-17 (SDD §10.6) · paridade `variable_product_form_part.blade.php` e `ProductUtil::createVariableProductVariations` · ADR 0093 | `CadastroProdutoVariacaoTest` (Pest) + `produto-grade.test.tsx` (Vitest: a grade na tela, o envio e os preços iguais aos do produto simples) | 🧪 escrito, sem veredito |
| UC-PCAD-33 | Grade do variável com o que o Blade tem: escolher o modelo traz as linhas com os valores dele (linhas já preenchidas ficam, sem repetir valor) e a pessoa tira o que o produto não tem; o sub-SKU de cada valor pode ser digitado (em branco o servidor gera pelo formato) e o servidor recusa o que se repete na grade ou já é SKU ou sub-SKU de outro produto da empresa, sem olhar outras empresas; a compra ou o lucro de uma linha vai para todas pelo botão "aplicar a todos", refazendo a venda de cada linha; cada valor leva fotos (só imagem, até 5 MB cada), enviadas no nome que o servidor lê pela posição do valor; as fotos não vão para o rascunho | should `[T0]` `[V0]` | pedido do [F] 2026-11-19 antes de ligar `useV2ProdutoCadastro` para todas as empresas · paridade `product.js` (`getVariationTemplate`, `.apply-all`, `validateVaritionSkus`), `product_variation_row.blade.php` e `ProductUtil::createVariableProductVariations` · ADR 0093 | `CadastroProdutoVariacaoTest` (Pest: sub-SKU gravado, repetido recusado, outra empresa não impede) + `produto-grade.test.tsx` (Vitest: valores do modelo, sub-SKU no envio, aplicar a todos com os números, fotos e o limite de 5 MB) | 🧪 escrito, sem veredito |
| UC-PCAD-34 | SKU digitado no produto (simples, combo ou o SKU do variável) que já é SKU ou sub-SKU de outro produto da empresa é recusado no salvar com "O SKU X já existe em outro produto." embaixo do SKU e nada nasce; o mesmo SKU num produto de outra empresa não impede; no Editar só o SKU que mudou é conferido, sem contar o próprio produto; ao sair do campo a tela avisa, pela mesma rota do Blade | must `[T0]` | `CU-PROD-01` item 2 ("SKU digitado → validado duplicado") · paridade `product.js` (`/products/check_product_sku` ao sair do campo) · ADR 0093 | `CadastroProdutoSkuDuplicadoTest` (Pest) + `produto-sku-duplicado.test.tsx` (Vitest) | 🧪 escrito, sem veredito |
| UC-PCAD-35 | O produto novo só se liga a cadastro da própria empresa: imposto, local do negócio, sub-unidade, item de kit ou unidade do item de kit de outra empresa é recusado com a mensagem dizendo o que trocar, e nada nasce; vale também no cadastro rápido. A recusa sem campo próprio na tela aparece no aviso do topo do formulário | must `[T0]` | ADR 0093 · `CU-PROD-10`.1 (complementa o UC-PCAD-05, que cobria categoria, marca, unidade e garantia) | `ProdutoVinculoDeOutraEmpresaTest` (Pest) + `produto-erros-do-servidor.test.tsx` (Vitest) | 🧪 passou no CT 100 em 2026-12-22; aguarda a lane |
| UC-PCAD-36 | O que fica gravado é o que foi digitado: preço de compra ou de venda negativo (simples, grade e kit), nome ou SKU com mais de 191 letras, validade fora de 0 a 99,99, margem alvo fora de 0,01 a 99,99 e NCM 0000.00.00 são recusados com a mensagem e nada nasce; preço zero e lucro negativo seguem aceitos; o SKU "0" digitado fica "0". Vale no Novo e no cadastro rápido | must `[V0]` | REGRA MESTRE de valor · `CU-PROD-01` · `CU-PROD-16` · `CU-PROD-21` (complementa os UC-PCAD-12, 13 e 23) | `ProdutoValoresELimitesTest` (Pest) + `produto-formulario.test.tsx` (Vitest, aviso do NCM) | 🧪 passou no CT 100 em 2026-12-22; aguarda a lane |
| UC-PCAD-38 | Duplicar produto abre a cópia com o SKU em branco, como no Blade; ao salvar, o servidor gera um SKU novo e a cópia nasce (antes vinha o SKU do original e o salvar era recusado por SKU repetido) | must | `CU-PROD-07` · paridade `create.blade.php` (`Form::text('sku', null)`) · `UC-PCAD-34` | `produto-duplicar-sku.test.tsx` (Vitest) | 🧪 escrito; Vitest verde local |
| UC-PCAD-41 | Duplicar produto simples abre a cópia com a compra, a % de lucro e a venda gravadas no original, como no Blade (antes abria com compra e venda 0,00 e a % padrão da empresa) | must | `CU-PROD-07` · REGRA MESTRE de valor · paridade `getProductVariationFormPart` (`action=duplicate`) e `edit_single_product_form_part.blade.php` · `UC-PCAD-38` | `CadastroProdutoDuplicarPrecoTest` (Pest, lane Estoque · MySQL) + `produto-duplicar-preco.test.tsx` (Vitest) | 🧪 escrito, sem veredito |
| UC-PCAD-42 | O Novo tem o que o formulário antigo tem e faltava: segunda unidade, tempo de preparo, "não enviar para a loja virtual" e modelo do aparelho, nas condições de lá; começa na unidade padrão da empresa; recusa salvar sem imagem quando a empresa a exige; e a cópia leva controle de estoque, "não para venda", validade, segunda unidade, preparo, loja virtual e campos personalizados. O estoque mínimo vai com vírgula: "1.125" do navegador virava 1125 | must `[V0]` | paridade `create.blade.php` · `CU-PROD-07` · REGRA MESTRE | `EditarProdutoNadaMudaTest` (Pest) + `produto-editar-nada-muda.test.tsx` (Vitest) | 🧪 passou local em 2026-12-25; aguarda a lane |
| UC-PCAD-43 | O imposto antigo não aparece no Novo produto nem no Editar; só aparece no produto que já tem imposto ao abrir, onde dá para tirar. O imposto da nota vem de Fiscal › Tributação | must `[V0]` | decisão [W] 2026-12-28 · ADR ARQ-0008 | `produto-imposto-pergunta.test.tsx` (Vitest) | 🧪 passa |
| UC-PCAD-44 | O EAN (código de barras de fábrica) tem campo próprio, separado do SKU; na grade do variável, um por valor. O servidor recusa o que não é EAN, o repetido na grade e o que já é código de outro produto da empresa. A nota fiscal leva o EAN, a busca e o leitor acham por ele; em branco, vale o SKU que já é um EAN, como antes | must `[T0]` | decisão do [L] em 2026-12-28 · `CU-PROD-18` · `AR-PROD-010` · ADR 0093 | `CadastroProdutoEanTest` (Pest) + `produto-ean.test.tsx` (Vitest) | 🧪 escrito; Vitest verde local |
| ~~UC-PCAD-02~~ | ~~Campo obrigatório validado server~~ | — | — | — | ⬛ **retirado** — gap de paridade, não bug |
| ~~UC-PCAD-03~~ | ~~Defaults conservadores server~~ | — | — | — | ⬛ **retirado** — gap de paridade, não bug |
| UC-PCAD-05 | Cadastro não aceita insumo de outro business (categoria, subcategoria, marca, unidade e garantia; o imposto e os demais no UC-PCAD-35) | must `[T0]` | `CU-PROD-01.5` | `CadastroProdutoContratoTest` + `ProdutoVinculoDeOutraEmpresaTest` | 🧪 o guarda já existia no `store()`; status corrigido em 2026-12-22 |
| UC-PCAD-37 | Preço com meio centavo exato arredonda para cima, como na conta à mão (0,67 + 50% = 1,005 → 1,01; antes 1,00, igual ao Blade) | must | `CU-PROD-01.4` · REGRA MESTRE de valor · `UC-PCAD-09` | `produto-preco.test.tsx` (Vitest) | 🧪 escrito; Vitest verde local |
| UC-PCAD-39 | Número mal formado no preço, no alerta de estoque ou no preço de uma variação ("12,3,4", "1,234.56") é recusado com mensagem no campo, em vez de gravado pela metade; os formatos que a tela e o Blade mandam seguem gravando o valor certo | must | `CU-PROD-01.4` · REGRA MESTRE de valor · `UC-PCAD-04` | `CadastroProdutoContratoTest` · `ProdutoEditContratoTest` · `CadastroProdutoVariacaoTest` (Pest, lane Estoque · MySQL) | 🧪 escrito; aguarda a lane |
| UC-PCAD-40 | Duplicar produto variável abre a cópia com a grade do original (o mesmo modelo, os valores e os preços sem imposto), com o sub-SKU de cada valor em branco para o servidor gerar um novo, como no Blade (antes a cópia abria com uma linha vazia e preços 0,00) | must | `CU-PROD-07` · paridade `getProductVariationFormPart` (`action=duplicate`) e `edit_product_variation_row.blade.php` · `UC-PCAD-33` · `UC-PCAD-38` | `CadastroProdutoDuplicarVariavelTest` (Pest, lane Estoque · MySQL) + `produto-duplicar-sku.test.tsx` (Vitest) | 🧪 escrito, sem veredito |

> ### ⚠️ Correção de rumo (2026-07-17, [F]) — eu tinha errado a âncora
>
> A v1 deste arquivo (2026-07-17 manhã) declarava **6 UCs** e chamava os 4 vermelhos de "achados de
> bug". **Estava errado**, e [F] pegou: reincidi na `proibicoes.md` §5 (2026-07-15) — analisei a
> **casca React `Create.tsx`** (draft) como se fosse o cadastro. **O cadastro real em produção é o
> Blade** `resources/views/product/create.blade.php` + `store()`. Reclassificado:
>
> - **`UC-PCAD-02` (validação) e `UC-PCAD-03` (defaults) — retirados.** Não são bugs. O UltimatePOS
>   valida **client-side** no Blade (`required` + jQuery validate) e os defaults moram no **form**
>   (Blade `tax_type='exclusive'` L320; o `useForm` do React tem `type='single'`). O `store()` nunca
>   validou/defaultou server-side, **por design**. Meu teste batia no endpoint cru, pulando a view —
>   testava contrato inexistente. O que sobra é o `CU-PROD-01.1` do SDD dizer *"client **+ server**"*
>   (impreciso) → registrado como paridade, não bug. **O que a casca React não migrou está na grade
>   de paridade do `Create.charter.md` §Paridade Blade→React.**
> - **`UC-PCAD-05` (cross-tenant) — achado Tier 0 REAL, movido pro backlog.** Rodou vermelho de
>   verdade (o `store()` grava `category_id` alheio; `$request->only()` sem `exists:` escopado). Mas
>   corrigi-lo mexe no `store()` legado (~6.4k chamadas) e exige Pest nos caminhos antigos no CT 100
>   (fora nesta sessão) → **US própria** (task MCP criada). Ver §Backlog.
> - **`UC-PCAD-06` (500→404) — corrigido no mesmo PR** (failing-first, padrão #4300): `create()` L539
>   `find()`→`findOrFail()`. O scope de business já estava lá.
>
> **Veredito atual: 3 UCs ativos, todos 🧪 passam** (`01`, `04`, `06`). O `06` fecha com o fix incluído.
> Não afirmei verde antes de rodar — o CI de `29588143635` foi quem separou verdade de narrativa; esta
> correção é a segunda volta desse mesmo mecanismo, agora com a âncora certa (Blade, não React).

---

## UC-PCAD-01 · Cadastro mínimo persiste e o SKU nasce no servidor · `must`
- **Persona:** Larissa / ROTA LIVRE — digita nome, unidade e imposto, deixa o SKU em branco e salva. Se o SKU não vier, o produto não entra em venda nem em etiqueta.
- **Aceite:** Dado nome + `unit_id` + `tax` válidos e SKU **vazio** · Quando envio `POST /products` · Então o produto persiste no meu business **com SKU gerado no servidor** (não-vazio), e o SKU **não** veio do cliente.
- **Teste:** `tests/Feature/Produto/CadastroProdutoContratoTest.php` — `UC-PCAD-01 · SKU vazio nasce gerado no servidor`.
- **Contrato:** `CU-PROD-01` item 2 — *"SKU vazio → gerado **server-side**; SKU digitado → validado duplicado"*.
- **Regressão que defende:** o `Create.charter.md` declara Non-Goal *"❌ NÃO gera SKU client-side (server-side em `store()`)"*. Hoje nada prova que o servidor cumpre a outra metade — se o `store()` passar a confiar num SKU do request, o Non-Goal cai calado.
- **Status: 🧪** — passou (run 29588143635, lane Estoque · MySQL).

---

## ~~UC-PCAD-02~~ · RETIRADO — gap de paridade, não bug

> ⬛ **Retirado 2026-07-17 ([F]).** A validação de obrigatório é **client-side no Blade** (`required` + jQuery validate), por design UltimatePOS — o `store()` nunca validou server. Meu teste batia no endpoint cru. O `CU-PROD-01.1` do SDD ("client + server") é impreciso. O que a casca React não migrou está na grade §Paridade Blade→React do charter.

<details><summary>texto original (v1, errado)</summary>

### UC-PCAD-02 · Campo obrigatório ausente não cria produto órfão · 
- **Persona:** qualquer operador — salvar sem unidade não pode deixar meio-produto no catálogo, que depois aparece na busca da venda sem conseguir ser vendido.
- **Aceite:** Dado um POST **sem** `unit_id` (ou sem `name`) · Quando envio `POST /products` · Então a validação barra, **nenhuma** linha nasce em `products`, e o erro volta na chave do campo.
- **Teste:** `tests/Feature/Produto/CadastroProdutoContratoTest.php` — `UC-PCAD-02 · POST sem campo obrigatório não persiste nada`.
- **Contrato:** `CU-PROD-01` item 1 — *"Campos obrigatórios (name, unit, tax) validados client + server"*.
- **Regressão que defende:** o CU diz "client **+** server". Os testes atuais (`Wave2CreateInertiaTest`) só provam o lado **client**, e provam por `str_contains` no fonte do `.tsx` — nunca fazem POST. O lado server não tem prova nenhuma.
- **Status: ⬛ retirado** (era ❌; reclassificado como paridade).
</details>

---

## ~~UC-PCAD-03~~ · RETIRADO — gap de paridade, não bug

> ⬛ **Retirado 2026-07-17 ([F]).** Os defaults moram no **form** (Blade `tax_type='exclusive'`; React `useForm type='single'`), não no `store()`. O caminho real não grava lixo. Gap de paridade, não bug.

<details><summary>texto original (v1, errado)</summary>

### UC-PCAD-03 · Defaults conservadores valem quando o operador não escolhe · 
- **Persona:** Larissa — não sabe o que é `tax_type`. O default errado muda o preço que o cliente paga.
- **Aceite:** Dado um POST mínimo **sem** `type`, `enable_stock` nem `tax_type` · Quando salvo · Então o produto nasce `type='single'`, `enable_stock=1` e `tax_type='exclusive'`.
- **Teste:** `tests/Feature/Produto/CadastroProdutoContratoTest.php` — `UC-PCAD-03 · defaults conservadores no produto criado`.
- **Contrato:** `CU-PROD-01` item 3 — *"Defaults: `type='single'`, `enable_stock=true`, `tax_type='exclusive'`"*.
- **Regressão que defende:** hoje o default existe **só no `useForm` do React** — `Wave2CreateInertiaTest` assere a **string** `"type: (dup?.type ?? 'single')"` no fonte. Renomear a variável `dup` deixa o teste vermelho sem mudar comportamento; trocar a lógica mantendo a string deixa verde com o comportamento quebrado. E `tax_type='exclusive'` **toca preço** (`[V0]`): se o servidor assumir outro default quando o campo não vem, o preço muda e nada avisa.
- **Status: ⬛ retirado** (era ❌; reclassificado como paridade).
</details>

---

## UC-PCAD-04 · Custo e preço de venda não inflam no parser pt-BR · `must` `[V0]`
- **Persona:** Larissa — digita `1.234,56` de custo e o sistema tem que gravar mil duzentos e trinta e quatro reais, não um milhão duzentos e trinta e quatro mil.
- **Aceite:** Dado um POST de produto simples com `single_dpp = '1.234,56'` e `single_dsp = '2.000,00'` · Quando salvo · Então a variação nasce com `default_purchase_price ≈ 1234.56` e `default_sell_price ≈ 2000.00` — e **nunca** um valor de ordem de grandeza maior.
- **Teste:** `tests/Feature/Produto/CadastroProdutoContratoTest.php` — `UC-PCAD-04 · custo pt-BR com milhar e decimal grava o valor certo` + `UC-PCAD-04 · custo fracionário com ponto NÃO infla ×100k`.
- **Contrato:** `CU-PROD-01` item 4 `[V0]` — *"Preço de custo e venda passam pelo parser pt-BR sem ×100 (`num_uf`); arredondar 2 casas"* + REGRA MESTRE valor/estoque (`proibicoes.md`).
- **Regressão que defende:** `ProductController@store` entrega `single_dpp`/`single_dsp` a `createSingleProductVariation`, e o caminho de update faz `num_uf($single_data['single_dpp'])` — **o mesmo parser** que no incidente 2026-06-05 leu o `.` de `204.99605` como separador de milhar e inflou 16 vendas ×100k na ROTA LIVRE. O Produto **alimenta** Sells: um custo inflado aqui contamina margem, tabela de preço e valor de estoque. Lição perene: separador de milhar tem SEMPRE 3 dígitos.
- **⚠️ O que este UC NÃO cobre — e é o achado:** ele prova o **endpoint**. Ele **não** prova que a tela manda o campo. Ver §Pendência de CONTRATO abaixo.
- **Status: 🧪** — passou os DOIS casos (run 29588143635): `1.234,56`→1234.56 e `204.99605` não estoura. O endpoint parseia pt-BR corretamente.

---

## UC-PCAD-05 · Cadastro não aceita insumo de outro business · `must` `[T0]`
- **Persona:** qualquer tenant. O pior bug possível neste projeto é o preço/catálogo de um business vazar pro outro.
- **Aceite:** Dado um `category_id` (ou `brand_id`/`unit_id`) que pertence a **outro** business · Quando envio `POST /products` · Então o produto **não** nasce carimbado com o insumo alheio — a operação não reporta sucesso **ou** o vínculo é recusado.
- **Teste:** `tests/Feature/Produto/CadastroProdutoContratoTest.php` — `UC-PCAD-05 · category_id de outro business não vincula`.
- **Contrato:** `CU-PROD-01` item 5 `[T0]` — *"Dropdowns (categoria/marca/unidade/imposto) só do business atual"* + [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Regressão que defende:** o CU fala dos **dropdowns** — que é a UI. O dropdown escopado impede o operador de *escolher*, não impede o *request* de mandar. É exatamente o buraco que o `UC-PTAB-04` achou vermelho na tabela de preço ([#4300](https://github.com/wagnerra23/oimpresso.com/pull/4300)): o `price_group_id` vinha cru da chave do array, sem `exists:` escopado, e **gravou** row cross-tenant. O `CU-PROD-10` também dizia `✅ (reusa guard)` lá — e era falso. **Este UC existe pra descobrir se a mesma família de furo vive no `store()`.** Pode nascer vermelho; se nascer, a correção entra no mesmo PR (failing-first).
- **Status: 🧪** (atualização de 2026-12-22) — o guarda já estava no `store()` e o teste da categoria já tinha voltado ao `CadastroProdutoContratoTest`; este arquivo seguia dizendo backlog. O imposto, que não era conferido, entrou com o `UC-PCAD-35`, no mesmo método que o Editar usa (`UC-PEDIT-38`).
- **Registro original (2026-07-17): 🔶 backlog (achado Tier 0 REAL).** Rodou vermelho de verdade — o `store()` grava `category_id` alheio (`$request->only()` sem `exists:` escopado; família do `UC-PTAB-04`/#4300). **Não corrigido neste PR:** o fix mexe no `store()` legado (~6.4k chamadas) e exige Pest nos caminhos antigos no CT 100 (fora nesta sessão). → **US própria** (task MCP criada 2026-07-17). Teste removido daqui pra não bloquear o merge; o achado fica registrado.

---

## UC-PCAD-06 · Duplicar produto de outro business não vaza · `should` `[T0]`
- **Persona:** qualquer tenant — `?d=N` pré-preenche o form lendo um produto. Se o N for de outro business, o duplicar vira leitor de catálogo alheio.
- **Aceite:** Dado `GET /products/create?d={id_de_outro_business}` · Quando abro · Então **404** — nenhum dado do produto alheio chega ao form.
- **Teste:** `tests/Feature/Produto/CadastroProdutoContratoTest.php` — `UC-PCAD-06 · duplicar produto de outro business retorna 404`.
- **Contrato:** `CU-PROD-07` item 2 `[T0]` — *"Só duplica produto do business atual (externo → 404)"*.
- **Regressão que defende:** o CU crava **404** explicitamente — diferente do `UC-PTAB-02`, onde o 404 era proxy inventado pelo charter. Aqui é o contrato falando. Se o `create()` devolver 200 com o produto alheio no form, é vazamento de leitura.
- **Status: 🧪 passa (fix no mesmo PR).** Era `Expected 404 but received 500`. **Corrigido** (failing-first, padrão #4300): `ProductController@create` L539 `find()`→`findOrFail()` — o scope de business já estava lá, agora o id alheio dá 404 limpo em vez de crashar em `->name` de null.

## UC-PCAD-07 · Produto novo grava a origem da mercadoria escolhida · `should`
- **Persona:** quem cadastra produto importado — a origem vai no XML de cada item da nota (`orig`) e, importado, muda a alíquota de ICMS entre estados (4%, Resolução do Senado 13/2012).
- **Aceite:** Dado o card "Fiscal" · Quando escolho a origem (tabela A da NF-e, códigos 0 a 8) e salvo · Então o produto nasce com aquela origem · E, sem o campo (o Blade não manda), nasce com `0`, a origem que toda nota usava antes.
- **Teste:** [`ProdutoOrigemMercadoriaTest`](../../../../tests/Feature/Produto/ProdutoOrigemMercadoriaTest.php) — `UC-PCAD-07` (os dois casos).
- **Contrato:** `AR-PROD-128` (o Office Comercial tinha "Origem da Mercadoria" no cadastro, `PRODUTO.ORIGEM_MERCADORIA`) + tabela A do MOC (`orig` só aceita 0 a 8).
- **Status: 🧪** — Recibo: CT 100 (`oimpresso-staging`, MySQL `oimpresso_staging`, worktree isolado do branch, sem tocar o checkout compartilhado), 2026-10-15 — **8 passed (19 assertions)**. Bite-test por mutação: emissão de volta a `0`, limite `0,9` no lugar de `0,8`, `update()` sem o guarda `filled` e `linhasDaVenda` sem a coluna — cada uma derruba 1 caso. Não vira ✅ enquanto a lane não publicar o veredito (G-7).

## UC-PCAD-08 · O "Novo produto" da /products abre o cadastro React quando a chave da empresa está ligada · `should`
- **Persona:** quem cadastra produto pela lista `/products`. A lista navega com página inteira (`Index.tsx`, `window.location.assign`), então quem decide qual cadastro abre é o `ProductController@create`.
- **Aceite:** Dado a chave `useV2ProdutoCadastro` **desligada** para a empresa (o default) · Quando abro `/products/create` com página inteira · Então abre o cadastro **Blade**, como antes · E, com a chave **ligada**, abre o cadastro **React** (`Produto/Create`) · E `?classico=1` devolve o Blade mesmo com a chave ligada · E uma visita Inertia abre o React com a chave desligada (a regra anterior).
- **Teste:** [`CadastroProdutoChaveReactTest`](../../../../tests/Feature/Produto/CadastroProdutoChaveReactTest.php) — `UC-PCAD-08` (os quatro casos).
- **Contrato:** decisão [F] 2026-10-16 — *"O Novo produto da /products deve abrir o cadastro novo (React), no lugar do Blade."* A chave existe porque o formulário React ainda não manda preço (§Pendência de CONTRATO abaixo): ligar para cliente vem depois do preço. _Atualização datada (2026-12-22): o preço entrou no Novo com o `UC-PCAD-09` (2026-10-16), então este motivo não vale mais. A chave continua, como liga-desliga por empresa._
- **Status: 🧪** — escrito junto do código, ainda sem veredito da lane `PHP / Pest (Estoque · MySQL)` (G-7).

## UC-PCAD-09 · Novo produto simples nasce com o preço digitado, com a conta do Blade · `must` `[V0]`
- **Persona:** Larissa — cadastra o produto e já define custo e venda. Sem os campos, o produto nascia sem preço e precisava de uma segunda tela para vender.
- **Aceite:** Dado o card "Impostos e preços" de um produto **simples** · Quando digito a compra sem imposto · Então a venda é preenchida pelo % de lucro padrão da empresa · E mudar o lucro refaz a venda, e mudar a venda refaz o lucro (compra 0 → lucro 0) · E os dois "com imposto" saem da alíquota do imposto escolhido · E o envio leva `single_dpp`, `single_dpp_inc_tax`, `profit_percent`, `single_dsp` e `single_dsp_inc_tax` com vírgula decimal e sem milhar, com os **mesmos valores que o cadastro Blade grava**.
- **Teste:** [`produto-preco.test.tsx`](../../../../tests/js/produto-preco.test.tsx) — `UC-PCAD-09` (a conta e o envio pela tela). Roda no step "Comportamento React" do job `Frontend / Vite build`.
- **Contrato:** `CU-PROD-01` item 4 `[V0]` + REGRA MESTRE de valor (`proibicoes.md`). A conta é a do Blade (`public/js/product.js` com `__add_percent`/`__get_rate` de `functions.js`): exata (Decimal.js) e arredondada como o `accounting.toFixed`.
- **Prova por dois caminhos (2026-10-16):** 545 casos (compra × lucro × alíquota, e compra × venda) gerados pelo `precos.ts` comparados com as **próprias funções do Blade** extraídas de `functions.js` e rodadas com `decimal.js`, os dois lados lidos pelo **`Util::num_uf` real** (corpo extraído do `Util.php`, PHP 8): **2.725 valores, 0 divergências**. Controle: com a conta em `number` saem 8 divergências (ex.: 123,45 + 10% → 135,80 contra 135,79 do Blade). Mordida: `Create.tsx` sem o preço derruba o caso da tela; a conta em `number` derruba o caso 135,79.
- **Limites provados por dois caminhos (2026-12-22):** [`produto-preco-limites.test.ts`](../../../../tests/js/produto-preco-limites.test.ts) (a tela) contra a conta à mão escrita em cada caso, e os mesmos textos gravados pelo servidor no `CadastroProdutoContratoTest` (`UC-PCAD-04`): compra 0 não vira NaN; 999.999.999,99 + 25% = 1.249.999.999,99; texto que não é número a tela recusa; 3ª casa arredonda para 2. Mordida: com `Math.floor` no lugar do arredondamento caem 2 casos.
- **Achados da prova (2026-12-22), já resolvidos à parte:** (1) **meio centavo exato:** 0,67 + 50% = 1,005 dava 1,00 na tela e no Blade, e a conta à mão dá 1,01; agora arredonda para cima pelo `UC-PCAD-37` (#13284). (2) **o servidor aceitava o que a tela recusa:** o preço negativo passou a ser recusado pelo `UC-PCAD-36` (#13242), e o número mal formado como `12,3,4` fica com o `UC-PCAD-39` (#13270).
- **Fora deste UC:** produto **variável** e **composto** (têm editor próprio de preço) e a tela **Editar** (o preço do produto existente segue no Blade). Sem preço digitado o produto nasce com zero, como no Blade.
- **Status: 🧪** — teste escrito junto do código, sem veredito publicado no manifesto (G-7).

## UC-PCAD-10 · Novo produto nasce nos locais do negócio · `must`
- **Persona:** quem cadastra e precisa vender o produto. Sem local, o produto nasce sem `product_locations` e não aparece para venda em local nenhum.
- **Aceite:** Dada a tela Novo produto · Quando a empresa tem **um** local · Então ele já vem marcado e vai no envio · E, com **mais de um**, nenhum vem marcado e vão os que a pessoa marcar.
- **Teste:** [`produto-locais.test.tsx`](../../../../tests/js/produto-locais.test.tsx) — `UC-PCAD-10` (os dois casos). Roda no step "Comportamento React" do job `Frontend / Vite build`.
- **Contrato:** paridade com o cadastro Blade — `create.blade.php` (`$default_location`: com um local só, `product_locations[]` já vem com ele) e `ProductController@store` (`product_locations()->sync(...)`). Como no Blade, o campo não é obrigatório.
- **Mordida (2026-10-16):** `product_locations` de volta a `[]` derruba o caso de um local; tirar o bloco da tela derruba os dois.
- **Status: 🧪** — teste escrito junto do código, sem veredito publicado no manifesto (G-7).

## UC-PCAD-11 · Composto não salva pela tela React · `must`
> **2026-11-17 — o variável saiu deste UC.** Decisão do [F] (SDD §10.6): o variável ganhou a grade no Novo (`UC-PCAD-32`); o composto segue aqui até a D2 (`product_bom` como fonte única da composição). O texto abaixo fica como estava, com os dois tipos, como registro.
- **Persona:** quem cadastra produto com grade (tamanho/cor) ou composto. Pela tela React o produto nascia quebrado.
- **Aceite:** Dado o tipo **Variável** ou **Composto** na tela Novo produto · Então a tela avisa que esse tipo ainda não tem editor aqui · E oferece o link "Cadastrar no formulário clássico" (`/products/create?classico=1`, página inteira) · E o botão Salvar fica desligado e o envio não acontece · E, com **Simples**, nada disso aparece e o envio segue.
- **Teste:** [`produto-tipo.test.tsx`](../../../../tests/js/produto-tipo.test.tsx) — `UC-PCAD-11` (variável, composto e o controle simples). Roda no step "Comportamento React" do job `Frontend / Vite build`.
- **Contrato:** `ProductController@store` — variável sem `product_variation` não cria variação nenhuma; composto sem `composition_variation_id` cria a variação sem itens e com preço zero (`item_level_purchase_price_total`/`selling_price` ausentes). Sem variação o produto não entra em venda, compra, OS nem fabricação, que trabalham por `variation_id`.
- **Mordida (2026-10-16):** sem a trava do envio caem os 2 casos de tipo; sem o aviso também.
- **Fora deste UC:** o editor de grade e de composição em React (trabalho próprio). Até ele existir, o clássico é o caminho.
- **Status: 🧪** — teste escrito junto do código, sem veredito publicado no manifesto (G-7).

## UC-PCAD-12 · Novo produto grava a validade digitada · `must`
- **Persona:** empresa que controla validade de produto (perecível, insumo com prazo). Pela tela React a validade digitada não era gravada.
- **Aceite:** Dada uma empresa que usa validade · Quando ela calcula a validade pela fabricação (`add_manufacturing`) · Então a tela mostra "Expira em" com o número e o período (meses por padrão, dias ou não aplicável) e o envio leva os dois · E, quando a validade é lançada na compra (`add_expiry`, o padrão da coluna), o campo fica escondido e o envio leva 12 meses · E, sem validade na empresa, o campo não aparece.
- **Teste:** [`produto-formulario.test.tsx`](../../../../tests/js/produto-formulario.test.tsx) — `UC-PCAD-12` (os três casos). Roda no step "Comportamento React" do job `Frontend / Vite build`.
- **Contrato:** paridade com o cadastro Blade — `create.blade.php` (`expiry_period_type` com `months` por padrão; com `business.expiry_type == 'add_expiry'` o bloco fica escondido e vai `expiry_period = 12`) e `ProductController@store`, que só grava a validade quando vêm o número **e** o período. A tela mandava o período sempre vazio.
- **Mordida (2026-10-19):** com o período de volta a vazio caem os 2 casos de validade (`expected '' to be 'months'`); com a tela do `main` também caem os 2. O terceiro (empresa sem validade) é guarda e passa nos dois.
- **Fora deste UC:** duplicar produto ainda não traz a validade do original (o Blade traz); a tela Editar ainda não mostra a validade (o envio dela é o `UC-PEDIT-10`).
- **Status: 🧪** — teste escrito junto do código, sem veredito publicado no manifesto (G-7).

## UC-PCAD-13 · Novo produto grava o NCM digitado, sem exigir NCM · `must`
- **Persona:** quem cadastra mercadoria que sai em nota fiscal. O NCM vai em cada item da nota, e sem ele a nota de mercadoria não sai. Antes deste caso, o cadastro não tinha o campo: o NCM só era editado na tela de Tributação do módulo fiscal, que nem toda empresa tem no pacote.
- **Aceite:** Dado o card "Fiscal" da tela Novo produto · Quando digito o NCM · Então o campo guarda só os dígitos, no máximo 8 (digitar `4911.10.90` fica `49111090`) · E o produto nasce com esse NCM · E, sem NCM (campo vazio, ou o Blade, que não manda o campo), o produto é **salvo** e nasce com o `'0'` que a coluna usa para "sem NCM" · E NCM fora do formato (curto, longo, com pontos) é recusado antes de gravar: nenhum produto nasce · E duplicar um produto traz o NCM dele, e o `'0'` do banco aparece vazio.
- **Teste:** [`CadastroProdutoNcmTest`](../../../../tests/Feature/Produto/CadastroProdutoNcmTest.php) — `UC-PCAD-13` (o servidor: grava, vazio, Blade, os três formatos recusados, duplicar) · [`produto-formulario.test.tsx`](../../../../tests/js/produto-formulario.test.tsx) — `UC-PCAD-13` (a tela: só dígitos e duplicar).
- **Contrato:** `CU-PROD-16` do [SDD](../../../../memory/requisitos/Produto/SDD-tela-cadastro-produto-v1.0.md) — decisão [M] 2026-10-20, *"o NCM entra no cadastro do produto"* (ratificação [W] no merge). O NCM não é obrigatório porque produto de **serviço** não tem NCM: pela Súmula 156 do STJ, o serviço gráfico sob encomenda paga ISS e sai em nota de serviço (`CU-PROD-19`). A validação de 8 dígitos é a mesma da tela de Tributação (`SugestaoFiscalService`, `digits:8`).
- **Fora deste UC:** o NCM na tela **Editar** é o `UC-PEDIT-11` do [`Edit.casos.md`](Edit.casos.md) (2026-10-20). _Até então o Editar não tinha o campo._
- **Status: 🧪** — escrito junto do código, sem veredito da lane `PHP / Pest (Estoque · MySQL)` nem do job `Frontend / Vite build` (G-7). Mordida por mutação ainda não rodada: não há PHP nem Node na máquina onde foi escrito.

## UC-PCAD-14 · Sem NCM a tela avisa, e o produto é salvo assim mesmo · `should`
- **Persona:** quem cadastra com pressa e deixa o NCM para depois. O produto sem NCM só trava na hora da nota, longe do cadastro.
- **Aceite:** Dada a tela Novo produto · Quando o NCM está vazio · Então aparece embaixo do campo *"Sem NCM a nota fiscal de mercadoria não sai. Dá para salvar e preencher depois."* · E o botão Salvar continua ligado e o envio acontece · E, com menos de 8 dígitos, o aviso diz *"O NCM tem 8 dígitos."* · E, com os 8 dígitos, o aviso some.
- **Teste:** [`produto-formulario.test.tsx`](../../../../tests/js/produto-formulario.test.tsx) — `UC-PCAD-14` (sem NCM envia, NCM incompleto). Roda no step "Comportamento React" do job `Frontend / Vite build`.
- **Contrato:** `CU-PROD-18` do SDD — o aviso não pode impedir o salvamento; o cadastro mínimo segue nome e SKU (`CU-PROD-01`). Referência de mercado: a Omie avisa NCM, EAN e origem faltando; o protótipo `Product Cadastro.html` (Cowork do [F]) desenha *"Faltam: nome, NCM"*.
- **Fora deste UC:** o aviso olha só o NCM. Produto **novo** ainda não tem natureza fiscal decidida (quem decide é o contador, depois, na Tributação — `UC-NFTR-32`), então a tela não sabe se ele é serviço. Avisar EAN inválido e mostrar a natureza ficam para quando o Editar e a ficha receberem o `CU-PROD-19` (o Editar recebeu em 2026-10-21: `UC-PEDIT-14`).
- **Status: 🧪** — escrito junto do código, sem veredito publicado (G-7).

## UC-PCAD-15 · Novo produto grava o CEST digitado, sem exigir CEST · `should`
- **Persona:** quem cadastra mercadoria com substituição tributária. O CEST vai na nota dessa mercadoria e, sem ele, a nota pode ser rejeitada.
- **Aceite:** Dado o card "Fiscal" da tela Novo produto · Quando digito o CEST · Então o campo guarda só os dígitos, no máximo 7 (digitar `28.038.00` fica `2803800`) · E o produto nasce com esse CEST · E, sem CEST (campo vazio, ou o Blade, que não manda o campo), o produto é **salvo** com o CEST nulo e **sem aviso**, porque só a mercadoria com substituição tributária precisa dele · E um CEST incompleto mostra *"O CEST tem 7 dígitos."* · E CEST fora do formato (curto, longo, com pontos) é recusado antes de gravar: nenhum produto nasce · E duplicar um produto traz o CEST dele.
- **Teste:** [`CadastroProdutoCestTest`](../../../../tests/Feature/Produto/CadastroProdutoCestTest.php) — `UC-PCAD-15` (o servidor: grava, vazio, Blade, os três formatos recusados, duplicar) · [`produto-formulario.test.tsx`](../../../../tests/js/produto-formulario.test.tsx) — `UC-PCAD-15` (a tela: sem CEST não avisa, só dígitos, incompleto avisa, duplicar).
- **Contrato:** `CU-PROD-16` do [SDD](../../../../memory/requisitos/Produto/SDD-tela-cadastro-produto-v1.0.md) (decisão [M] 2026-10-20: o CEST entra no cadastro junto com o NCM) + Convênio ICMS 142/2018, cláusula sexta (o CEST tem 7 dígitos).
- **Fora deste UC:** saber se o produto tem substituição tributária. A tela não sabe, então não avisa CEST vazio. O CEST na tela **Editar** é o `UC-PEDIT-12` do [`Edit.casos.md`](Edit.casos.md).
- **Status: 🧪** — escrito junto do código, sem veredito da lane `PHP / Pest (Estoque · MySQL)` nem do job `Frontend / Vite build` (G-7).

## UC-PCAD-16 · Novo produto grava peso líquido e dimensões da embalagem · `should`
- **Persona:** quem despacha o produto ou vende em marketplace. Frete e marketplace (Shopee, Amazon) pedem o peso e as medidas da embalagem.
- **Aceite:** Dado o card "Configurações" da tela Novo produto · Então o peso de sempre aparece como **"Peso bruto (kg)"**, com embalagem (é o que o WooCommerce usa no frete), e há os campos **"Peso líquido (kg)"**, **"Largura (cm)"**, **"Altura (cm)"** e **"Comprimento (cm)"** · Quando preencho e salvo · Então o produto nasce com esses valores · E, sem eles (vazios, ou o Blade, que não manda nenhum), o produto é salvo com os quatro nulos · E número negativo, texto ou acima de 99999 é recusado antes de gravar: nenhum produto nasce · E duplicar um produto traz os quatro valores dele.
- **Teste:** [`CadastroProdutoPesoDimensoesTest`](../../../../tests/Feature/Produto/CadastroProdutoPesoDimensoesTest.php) — `UC-PCAD-16` (o servidor: grava, vazios, Blade, três valores inválidos, duplicar) · [`produto-formulario.test.tsx`](../../../../tests/js/produto-formulario.test.tsx) — `UC-PCAD-16` (a tela: rótulo do peso bruto, campos novos, envio).
- **Contrato:** `CU-PROD-17` do [SDD](../../../../memory/requisitos/Produto/SDD-tela-cadastro-produto-v1.0.md) — pedido [M] 2026-10-21. O "Peso" que já existia virou o peso bruto, porque é ele que o WooCommerce manda como peso de frete; quem já tinha preenchido não perde nada.
- **Fora deste UC:** levar o peso e as dimensões para a nota (grupo de volumes do transporte) e para o WooCommerce (só o peso bruto vai hoje). O CEP e a cotação de frete também ficam fora.
- **Status: 🧪** — escrito junto do código, sem veredito da lane `PHP / Pest (Estoque · MySQL)` nem do job `Frontend / Vite build` (G-7).

---

## UC-PCAD-17 · SKU que não vira código EAN válido é avisado · `should`
- **Persona:** quem cadastra mercadoria com código de barras de fábrica e imprime etiqueta.
- **Aceite:** Dado o "Tipo de código de barras" EAN-13, EAN-8 ou UPC-A · Quando o SKU tem letra ou símbolo, tem dígitos demais, ou o último dígito não confere com os outros (regra GS1) · Então aparece um aviso embaixo do tipo de código de barras, dizendo o que está errado e, no dígito, qual devia ser · E o produto é salvo assim mesmo · E SKU vazio (gerado pelo servidor), SKU mais curto e os tipos Code 128, Code 39 e UPC-E não avisam.
- **Teste:** [`produto-formulario.test.tsx`](../../../../tests/js/produto-formulario.test.tsx) — `UC-PCAD-17` (a regra do dígito nos códigos de exemplo da GS1, os casos que avisam e os que não avisam, e o Novo produto com EAN-13: avisa, envia, e o aviso some com o código certo).
- **Contrato:** `CU-PROD-18` do [SDD](../../../../memory/requisitos/Produto/SDD-tela-cadastro-produto-v1.0.md). A etiqueta desenha o SKU. Com esses tipos, a biblioteca da etiqueta (milon/barcode v13.1) recusa SKU com letra ou com o último dígito errado, e a etiqueta não sai; código mais curto ela completa com zeros. O código que vai na nota fiscal é outro campo, o EAN (`UC-PCAD-44`).
- **Status: 🧪** — escrito junto do código, sem veredito do job `Frontend / Vite build` (G-7).


---

## UC-PCAD-18 · O rodapé salva e leva à tela seguinte · `should`
- **Persona:** quem cadastra vários produtos seguidos, ou cadastra e já define o preço por grupo.
- **Aceite:** Dado o rodapé da tela Novo produto · Quando clico **"Salvar"** · Então o produto é salvo e volto para a lista (o envio não leva `submit_type`) · Quando clico **"Salvar e adicionar outro"** · Então o envio leva `submit_type=save_n_add_another` e o servidor abre o Novo produto de novo · E, só se a empresa tem grupo de preço, aparece **"Salvar e adicionar preços por grupo"**, que leva `submit_type=submit_n_add_selling_prices` · E o preço do produto simples vai no envio por qualquer um dos botões · E, com composto escolhido, todos os botões que salvam ficam desligados (`UC-PCAD-11`; até 2026-11-17 também o variável).
- **Teste:** [`produto-acoes.test.tsx`](../../../../tests/js/produto-acoes.test.tsx) — `UC-PCAD-18` (Salvar sem `submit_type`, os dois "Salvar e …", o botão de preços só com grupo, o preço no envio) · [`produto-tipo.test.tsx`](../../../../tests/js/produto-tipo.test.tsx) (botões desligados para variável e composto).
- **Contrato:** paridade com os botões do [`create.blade.php`](../../../../resources/views/product/create.blade.php) (o mesmo `submit_type`, que o `ProductController@store` já trata) + a forma do protótipo ([`produto-blade-forms.jsx`](../../../../prototipo-ui/cowork/Wagner/produto-blade-forms.jsx), `pb-formactions`). O `store()` não muda.
- **Fora deste UC:** "Salvar e adicionar estoque inicial", que passou a ser o `UC-PCAD-21`.
- **Status: 🧪** — escrito junto do código, sem veredito do job `Frontend / Vite build` (G-7). Morde: com o leitor do botão devolvendo sempre vazio, 2 dos 5 casos caem.
## UC-PCAD-19 · Escolher o método de custo do produto · `should` `[V0]` `[T0]`
- **Persona:** quem cadastra insumo ou revenda numa empresa que escolheu "por insumo" em Fluxos → Compra.
- **Aceite:** Dada uma empresa com o módulo Compras no pacote · Quando abro o Novo produto · Então o card "Impostos e preços" mostra **Método de custo** (Não definido, Médio, Último custo) e a frase "Hoje a empresa usa: …" com a regra dela · Quando escolho um método e salvo · Então o envio leva `has_module_data=1` e `compras_metodo_custo`, e o Compras grava o método em todas as variações · Quando salvo sem mexer · Então o envio não leva o campo · E, sem `purchase.update`, o campo vem desabilitado e não vai no envio · E, sem o Compras no pacote, o campo não aparece.
- **Teste:** [`produto-cadastro-metodo-custo.test.tsx`](../../../../tests/js/produto-cadastro-metodo-custo.test.tsx) — `UC-PCAD-19` (sem a prop não aparece nem envia; escolher Médio envia os dois campos; sem mexer não envia; sem permissão desabilitado e fora do envio; regras do envio) · [`MetodoCustoNoCadastroDoProdutoTest`](../../../../Modules/Compras/Tests/Feature/MetodoCustoNoCadastroDoProdutoTest.php) — a gravação pelo gancho (`UC-INSMET-10..15`) e as props da tela (`UC-PEDIT-17`).
- **Contrato:** `UC-FLX-38` · US-COM-024. Paridade com o campo do formulário Blade ([`metodo_custo_produto.blade.php`](../../../../Modules/Compras/Resources/views/partials/metodo_custo_produto.blade.php)): os mesmos campos no envio, o mesmo gancho `after_product_saved` que grava. O `store()` não muda. Os rótulos das opções seguem o protótipo ([`produto-blade-forms.jsx`](../../../../prototipo-ui/cowork/Wagner/produto-blade-forms.jsx)); "Não definido" e "Variações com métodos diferentes (manter)" ficam porque o serviço os trata.
- **Valor:** o método muda o custo do insumo que a compra e a produção leem (`CustoDoInsumoService`). A conta não muda neste PR: é a do `UC-INSMET-10` (médio 14,6667 × último 16,0000 sobre as mesmas compras). Muda só por onde a escolha chega.
- **Status: 🧪** — escrito junto do código, sem veredito do job `Frontend / Vite build` (G-7). Morde: com o envio desligado, 2 dos 7 casos caem.
## UC-PCAD-20 · Aviso de margem mínima no preço · `should` `[V0]`
- **Persona:** quem cadastra o preço de um produto numa empresa que ligou a margem mínima em Fluxos.
- **Aceite:** Dada a empresa com margem mínima de 30% em Fluxos (UC-FLX-35) · Quando lanço o preço de compra e a % de lucro fica abaixo de 30% · Então, embaixo da % de lucro, aparece "Abaixo da margem mínima da empresa (30,00%, em Fluxos): orçamento com este produto só vira venda com aprovação." · E salvar continua liberado · E, na margem mínima ou acima, sem preço de compra, ou com a regra desligada (margem nula), não aparece nada. Vale igual no Editar.
- **Teste:** [`produto-margem-minima.test.tsx`](../../../../tests/js/produto-margem-minima.test.tsx) — `UC-PCAD-20` (abaixo avisa com o valor da regra; na margem não avisa; regra nula não avisa; sem compra não avisa) · [`CadastroProdutoChaveReactTest`](../../../../tests/Feature/Produto/CadastroProdutoChaveReactTest.php) — `UC-PCAD-20` (a tela recebe `margemMinima` da regra; com a regra desligada recebe `null`).
- **Contrato:** `UC-FLX-35` (margem mínima do orçamento, `RegrasDaEmpresa::margemMinima`, gravada em Fluxos) + o aviso do protótipo ([`produto-blade-forms.jsx`](../../../../prototipo-ui/cowork/Wagner/produto-blade-forms.jsx), `avisos.margem`). O protótipo usava 30% fixo como exemplo; aqui vale o número de cada empresa. Quem barra é a conversão do orçamento em venda (`MargemAbaixoDoMinimo`); o cadastro não barra nada.
- **Status: 🧪** — escrito junto do código, sem veredito do CI (G-7). Morde: com `<=` no lugar de `<`, 1 dos 4 casos do Vitest cai.
## UC-PCAD-21 · "Salvar e adicionar estoque inicial" · `should`
- **Persona:** quem cadastra um produto que já chega com estoque.
- **Aceite:** Dado quem tem `product.opening_stock` · Quando clico **"Salvar e adicionar estoque inicial"** · Então o produto é salvo e o navegador abre a tela de estoque inicial dele (`/opening-stock/add/{id}`, página inteira) · E sem a permissão o botão não aparece · E com "Controlar estoque" desmarcado o botão fica desligado · Pelo Blade, o mesmo botão segue com o redirect 302 de sempre.
- **Teste:** [`produto-acoes.test.tsx`](../../../../tests/js/produto-acoes.test.tsx) — `UC-PCAD-21` (sem permissão não aparece; com permissão envia `submit_type=submit_n_add_opening_stock`; sem controle de estoque fica desligado) · [`CadastroProdutoEstoqueInicialTest`](../../../../tests/Feature/Produto/CadastroProdutoEstoqueInicialTest.php) — `UC-PCAD-21` (envio Inertia: 409 com `X-Inertia-Location` para o estoque inicial do produto salvo; envio Blade: 302 para o mesmo destino).
- **Contrato:** paridade com o botão do [`create.blade.php`](../../../../resources/views/product/create.blade.php) (`@can('product.opening_stock')`, o mesmo `submit_type`) + a forma do protótipo ([`produto-blade-forms.jsx`](../../../../prototipo-ui/cowork/Wagner/produto-blade-forms.jsx), "Salvar e adicionar estoque inicial", desligado sem estoque). Exceção datada ao Non-Goal "NÃO modifica `store()`" no [`Create.charter.md`](Create.charter.md), aprovada pelo [W] no merge.
- **Status: 🧪** — escrito junto do código, sem veredito do CI (G-7). O leitor do botão (`envio.ts`) não reconhecia o valor novo; o Vitest pegou antes do push.
---

## Pendência de CONTRATO (achado sem caso de uso — não vira UC até `[F]` decidir)

> ✅ **Resolvida em 2026-10-16 — saída (b), decisão [W].** O preço entrou na tela Novo: `UC-PCAD-09`.
> O texto abaixo fica como estava (é o registro de por que a tela nasceu sem preço).

> ⚠️ **A tela não manda preço. O card se chama "Preço & Imposto" e não tem campo de preço.**
>
> **Recibo** (medição datada, sistema declarado — lei [#4411](https://github.com/wagnerra23/oimpresso.com/pull/4411)):
> em **2026-07-17**, contra `origin/main` `25b448019`, medindo o **fonte** (não o browser):
> ```
> git grep -cE 'single_dpp|single_dsp|profit_percent' -- resources/js/Pages/Produto/Create.tsx
> → 0
> ```
> O mesmo arquivo tem `<CardTitle>Preço & Imposto</CardTitle>` e recebe o prop `defaultProfitPercent`
> — que nunca é usado. O `store()` (`ProductController`) lê `single_dpp`/`single_dsp`/`profit_percent`
> do request pra montar a variação. **Nenhum dos três sai da tela React.**
>
> **Por que isto NÃO virou UC:** um caso de uso é um contrato que um teste defende (G-2). "A tela
> manda preço" não é testável por Pest — o teste bate no endpoint, e o endpoint está correto. Provar
> isto exige o smoke browser da US-PROD-023 (ou um teste de payload Inertia). E, principalmente:
> **não sei se é bug ou decisão.** `[F]` está reconstruindo o cadastro em abas, e a **aba Custos**
> ainda não existe em git (session `2026-07-16-produto-preco-especial-f1.md`: *"0 `.tsx`, 0 branch"*).
>
> **As duas saídas — decisão `[F]`:**
> - **(a) Non-Goal declarado** — preço não mora no `/products/create`; mora na aba Custos. Então o
>   `Create.charter.md` ganha o Non-Goal (hoje ele lista 6 e **nenhum** menciona preço) e o
>   `CU-PROD-01` item 4 muda de dono no SDD. **Provável, dado o rumo das abas.**
> - **(b) Bug** — o card promete preço e não entrega; produto nasce sem custo/venda/markup. Vira US
>   sob a REGRA MESTRE (`[V0]`).
>
> Enquanto não decide, o `UC-PCAD-04` defende o que **é** testável (o endpoint parseia pt-BR sem
> inflar) e este § guarda o que **não é**. Não é esquecimento; é a fila.

---

## UC-PCAD-37 · Meio centavo arredonda para cima · `must`
- **Persona:** quem cadastra o preço e confere a conta na calculadora. Com compra 0,67 e 50% de lucro, a tela mostrava venda 1,00; a conta à mão dá 1,01.
- **Aceite:** Dado um preço calculado que termina em meio centavo exato (1,005 · 0,145 · 135,795) · Quando a tela arredonda para mostrar e enviar · Então sobe para o centavo de cima (1,01 · 0,15 · 135,80) · E o negativo se afasta do zero (−1,005 → −1,01) · E fora do meio centavo nada muda.
- **Teste:** [`produto-preco.test.tsx`](../../../../tests/js/produto-preco.test.tsx) — `UC-PCAD-37` (4 casos). O caso antigo "123,45 + 10% = 135,79", que fixava o arredondamento do Blade, foi reescrito para 135,80 no mesmo PR.
- **Contrato:** `CU-PROD-01.4` e a REGRA MESTRE de valor. A causa era o `Math.round(v * 100) / 100` em `number` (o mesmo do `accounting.toFixed` do Blade): 1,005 em double é 1,00499…. A conta agora arredonda no decimal exato (`precos.ts`, `arredondar`).
- **Impacto medido (2026-12-22):** numa grade de 1.000.000 de pares compra (0,01 a 500,00) × 20 margens, 6.869 (0,69%) sobem 1 centavo; todos ficam iguais à conta à mão (Python `Decimal`, `ROUND_HALF_UP`), e nenhum outro muda. Produto já gravado não muda: vale para o que for salvo na tela React daqui em diante. O formulário antigo (Blade) segue arredondando para baixo nesses casos.
- **Mordida:** com o arredondamento antigo de volta, 4 casos ficam vermelhos.
- **Status: 🧪** — Vitest verde local (87 testes em 5 arquivos do formulário); aguarda o job `Frontend / Vite build`.

## UC-PCAD-38 · Duplicar produto abre a cópia com o SKU em branco · `must`
- **Persona:** quem duplica um produto parecido para cadastrar mais rápido. Antes, "Duplicar" e "Salvar" sem mexer dava "O SKU … já existe em outro produto." e a cópia não nascia.
- **Aceite:** Dado `GET /products/create?d={id}` de um produto da minha empresa · Quando a tela abre · Então o SKU vem **vazio** (os outros campos vêm do original) · E ao salvar o envio leva o SKU vazio e o servidor gera um novo (`UC-PCAD-01`) · E sem duplicar o SKU também começa vazio.
- **Teste:** [`produto-duplicar-sku.test.tsx`](../../../../tests/js/produto-duplicar-sku.test.tsx) — `UC-PCAD-38` (a cópia e o controle).
- **Contrato:** `CU-PROD-07` + paridade com o `create.blade.php` (`Form::text('sku', null)` num `Form::open` sem modelo: a cópia do Blade sempre abriu sem SKU). O `UC-PCAD-34` (SKU repetido é recusado) continua valendo; era ele que barrava a cópia.
- **Mordida (2026-12-22):** com `sku: dup?.sku ?? ''` de volta no `Create.tsx`, o caso da cópia fica vermelho.
- **Status: 🧪** — Vitest verde local (57 testes em 4 arquivos do formulário); aguarda o job `Frontend / Vite build`.

## UC-PCAD-41 · Duplicar produto simples traz os preços do original · `must`
- **Persona:** quem duplica um produto simples parecido para cadastrar mais rápido. Antes a cópia abria com compra e venda em 0,00, e quem salvasse sem reparar cadastrava um produto sem preço.
- **Aceite:** Dado `GET /products/create?d={id}` de um produto simples da minha empresa · Quando a tela abre · Então a compra, a % de lucro e a venda sem imposto vêm iguais às gravadas no original, sem refazer a conta (compra 20, lucro 87,3% e venda 37,40 continuam 37,40) · E ao salvar o envio leva esses valores, com 2 casas · E sem duplicar, ou duplicando variável ou kit, o preço do simples começa como no Novo · E produto de outra empresa responde 404 [T0].
- **Teste:** [`produto-duplicar-preco.test.tsx`](../../../../tests/js/produto-duplicar-preco.test.tsx) (a tela, o envio e os dois controles) e `CadastroProdutoDuplicarPrecoTest` (o que o servidor manda, o variável sem preço de simples e a outra empresa).
- **Contrato:** `CU-PROD-07` + paridade com o Blade ao duplicar, que mostra os preços gravados. O servidor usa a mesma leitura da tela Editar (`precoSimplesDoProduto`, `UC-PEDIT-16`); os preços com imposto saem da alíquota, como no Novo.
- **Mordida (2026-12-23):** com `precoDaCopia(null, …)` no `Create.tsx`, os dois casos da cópia ficam vermelhos.
- **Status: 🧪** — Vitest verde local (38 testes em 6 arquivos do formulário); aguarda o job `Frontend / Vite build` e a lane `PHP / Pest (Estoque · MySQL)`.

## UC-PCAD-39 · Número mal formado no preço é recusado · `must`
- **Persona:** quem digita ou cola o preço errado, como "12,3,4". Antes o servidor gravava 12 sem avisar; agora o campo volta com "O preço de venda não é um número válido. Use vírgula para os centavos, como 12,34."
- **Aceite:** Dado o Novo ou o Editar produto · Quando chega `single_dsp = "12,3,4"` (ou `single_dpp = "1,234.56"`) · Então o salvar é recusado com o erro no campo e nada é gravado · E "1.234,56", "1234,56", "50.0000", "204.99605", "R$ 2.500,80", ",5" e vazio continuam valendo como antes.
- **Aceite na variação (2026-12-23):** Dado o produto variável · Quando um dos cinco preços de uma linha da grade chega como "12,3,4" · Então o salvar é recusado com "Um preço da variação não é um número válido. Use vírgula para os centavos, como 12,34." e o produto não nasce · E "1.000,00" grava 1000 (conferido à mão).
- **Teste:** `CadastroProdutoContratoTest` (3 casos: dois recusados e o controle com valores conferidos à mão), `ProdutoEditContratoTest` (o preço gravado não muda) e `CadastroProdutoVariacaoTest` (os cinco preços da variação recusados, e o controle com milhar).
- **Contrato:** `CU-PROD-01.4` e a REGRA MESTRE de valor. A trava fica no `ProductController` (preços e alerta de estoque do produto e os preços da grade do variável, no Novo e no Editar). O `num_uf` não muda: ele serve o sistema todo, inclusive a Venda.
- **Já resolvidos à parte:** preço negativo é recusado pelo `UC-PCAD-36`, e o meio centavo arredonda para cima pelo `UC-PCAD-37`.
- **Status: 🧪** — aguarda a lane `PHP / Pest (Estoque · MySQL)`.

---

## UC-PCAD-40 · Duplicar produto variável traz a grade do original · `must`
- **Persona:** quem cadastra um produto com variações parecido com outro (outra cor, outro modelo) e usa "Duplicar" para não digitar a grade de novo. Antes a cópia abria como variável, mas com a grade vazia e os preços em 0,00.
- **Aceite:** Dado `GET /products/create?d={id}` de um produto variável da minha empresa · Quando a tela abre · Então a grade vem com o modelo, os valores e a compra, o % de lucro e a venda sem imposto de cada valor, iguais aos do original · E o sub-SKU de cada valor vem **vazio** · E ao salvar o envio leva esses valores e o sub-SKU vazio, e o servidor gera os sub-SKUs novos (`UC-PCAD-33`) · E duplicar um produto simples não traz grade.
- **Teste:** [`produto-duplicar-sku.test.tsx`](../../../../tests/js/produto-duplicar-sku.test.tsx) — `UC-PCAD-40` (a tela e o envio, mais o controle sem grade) e `CadastroProdutoDuplicarVariavelTest` (o servidor manda a grade do variável e nenhuma do simples).
- **Contrato:** `CU-PROD-07` + paridade com o Blade ao duplicar: `getProductVariationFormPart` com `action=duplicate` monta as linhas do original em `edit_product_variation_row.blade.php`, com o modelo (`variation_template_id`) e o sub-SKU `null` fora do editar. O imposto da cópia é o do original, então os preços com imposto saem da mesma conta da tela.
- **Mordida (2026-12-23):** com a grade vazia de antes (`gradeDaCopia(null, …)`) no `Create.tsx`, os dois casos da cópia ficam vermelhos.
- **Fora deste caso:** as fotos de cada valor não vêm na cópia (arquivo não vem do servidor para a tela). O preço do produto **simples** duplicado é o `UC-PCAD-41`.
- **Status: 🧪** — Vitest verde local (41 testes em 3 arquivos do formulário); aguarda o job `Frontend / Vite build` e a lane `PHP / Pest (Estoque · MySQL)`.

---

## UC-PCAD-44 · O EAN tem campo próprio, separado do SKU · `must` `[T0]`
- **Persona:** quem cadastra mercadoria que vem com código de barras de fábrica e também usa um código interno. Antes só havia o SKU, e era preciso escolher um dos dois.
- **Aceite:** Dado o Novo produto · Quando digito ou bipo o EAN e salvo · Então o produto nasce com o EAN e o SKU em campos separados · E o Enter que o leitor manda não salva o produto pela metade · E, com tamanho errado ou último número que não confere, a tela avisa e o servidor recusa com a mensagem embaixo do campo · E é recusado o EAN que já é EAN, SKU ou sub-SKU de outro produto da empresa, sem olhar outras empresas [T0] · E no variável o campo sai de cima e cada valor da grade tem o seu, sem repetir.
- **Onde o EAN vale:** na nota fiscal (`cEAN`), na busca de produto da venda, da compra e do estoque, no "Consultar produto" (F3) da Venda V3 (`UC-V453`) e no cadastro pela nota de compra, que passa a gravar o EAN do fornecedor nele.
- **Produto antigo:** nada é copiado na migração. Com o EAN em branco vale o SKU que já é um EAN, então a nota e a busca dele não mudam.
- **Teste:** `CadastroProdutoEanTest` (gravar, recusar, outra empresa, grade, busca e nota) e [`produto-ean.test.tsx`](../../../../tests/js/produto-ean.test.tsx) — `UC-PCAD-44` (o campo, os avisos, o Enter e o envio da grade).
- **Fora deste caso:** a cópia ("Duplicar") abre com o EAN em branco, porque ele é do outro produto; a etiqueta segue desenhando o SKU; a venda sem internet procura por nome e SKU.
- **Valor e estoque:** não mudam.
- **Status: 🧪** — aguarda o job `Frontend / Vite build` e a lane `PHP / Pest (Estoque · MySQL)`.

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

> Regra G-2: UC declarado sem teste citando o id = órfão = violação nova no `casos-gate`.

- ~~**SKU digitado é validado como duplicado**~~ — **virou o `UC-PCAD-34`** (2026-11-26) para o SKU
  do produto; o sub-SKU da grade é o `UC-PCAD-33`. _Texto original:_ `CU-PROD-01` item 2, segunda
  metade. O `UC-PCAD-01` cobre o SKU **vazio**; a validação de duplicado vive em `validateVaritionSkus`
  e é contrato do produto **variável** (`CU-PROD-02` item 2) — vira UC junto com o `casos.md` da grade/variação.
- ~~**Duplicar traz o SKU do original e o salvar falha (defeito, 2026-12-22)**~~ — **virou o `UC-PCAD-38`** no mesmo PR (#13241): a cópia começa com o SKU em branco, como no Blade.
- **Submit retorna `/products`** — `CU-PROD-01` item 6. É paridade de **navegação**, não de dado;
  o Pest vê o 302 mas o que importa (o operador chega na lista) é smoke da US-PROD-023.
- **Natureza fiscal (mercadoria × serviço) no cadastro** — `CU-PROD-19`. A natureza existe (`nfe_naturezas_produto`) e é decidida pelo contador na Tributação. Desde 2026-10-21 o Editar a mostra (`UC-PEDIT-14` em `Edit.casos.md`); no Novo produto não há o que mostrar, porque o produto ainda não existe para o contador decidir. Falta a ficha.
- **Casos de comunicação visual** — `CV-06` a `CV-11` do SDD. A maior parte do dado mora no módulo de Comunicação Visual; viram UC com sinal de cliente.
- ~~**Locais de armazenagem e endereço no estoque**~~ — **virou o `UC-PCAD-22`** (PR de 2026-11-09): o bloco está na tela (`BlocoArmazenagem.tsx`, dentro de Configurações, só com estoque controlado) e o `CadastroProdutoLocalPadraoTest` + o `produto-armazenagem.test.tsx` o citam. Fica fora do UC a coluna "Qtd. inicial" do protótipo: o bloco grava sem criar estoque, e o estoque inicial do Novo entra por "Salvar e adicionar estoque inicial" (`UC-PCAD-21`). _Texto original, de quando o bloco só existia no protótipo:_ `CU-PROD-20`, pedido da [M] em 2026-10-22, só no protótipo. No Novo: uma linha por local com Padrão, Local de estoque, Endereço no estoque e Qtd. inicial; "+ Adicionar local"; total. Vira UC quando a tela tiver o bloco e um teste que o cite. Decidido em 2026-10-22: endereço em prateleira, fileira e posição, e as duas seções de locais ficam. E o local padrão é o local sugerido na compra, na transferência e na separação; a venda continua baixando do local da venda.
- **Quick-add inline** — `CU-PROD-08`. Rota e contrato separados (`save_quick_product`); merece
  `casos.md` próprio quando a tela de origem (venda/compra) fechar o trio dela.

---

## Refs

- Charter (lei): [`Create.charter.md`](Create.charter.md) — `charter_version: 3`, `draft`, `last_validated: 2026-07-17` (medido em 2026-11-25; quando este arquivo nasceu, o charter estava na v1, `last_validated: 2026-05-15`)
- Irmão que fechou o trio primeiro: [`SellingPrices.casos.md`](SellingPrices.casos.md) ([#4300](https://github.com/wagnerra23/oimpresso.com/pull/4300))
- SDD (âncora dos CU): [`SDD-tela-cadastro-produto-v1.0.md`](../../../../memory/requisitos/Produto/SDD-tela-cadastro-produto-v1.0.md) §6.1
- SPEC (a US que pede este arquivo): [`SPEC.md`](../../../../memory/requisitos/Produto/SPEC.md) — US-PROD-020
- Anti-regressão legado: [`ANTI-REGRESSAO-cadastro-produto-legacy.md`](../../../../memory/requisitos/Produto/ANTI-REGRESSAO-cadastro-produto-legacy.md) §A/§I
- Gate: `scripts/casos-coverage-guard.mjs` (G-1/G-2/G-5/G-6/G-7 — ADR 0264) · lane `PHP / Pest (Estoque · MySQL)`

## Trilha da loja de roupa

- 2026-12-24 · [W+C] **UC-VLOJ-160, 170 e 171** ([casos da loja](../../../../memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md)): coleção e estação (chave `colecao`) e gerador de grade cor × tamanho (chave `grade_cruzada`) no Novo, e "Repetir na cor" nas fotos. Desligadas, a tela e o envio são os de antes (`produto-grade-cruzada.test.tsx`).

- 2026-12-25 · [W+C] defeitos do percurso da loja de roupa, casos UC-VLOJ em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md`. **UC-VLOJ-710 e 718**: com `grade_cruzada` ou `colecao` ligada, a página inteira também abre esta tela; "Gerar variações" vale no primeiro clique.
