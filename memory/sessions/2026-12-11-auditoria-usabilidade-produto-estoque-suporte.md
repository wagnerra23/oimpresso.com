---
date: "2026-12-11"
topic: "Auditoria de usabilidade de Produto e Estoque pelo ângulo 'o que gera pergunta ao suporte'"
authors: ["W", "C"]
outcomes:
  - "~120 conversas reais de suporte sobre produto/estoque classificadas em 12 temas (12 meses, biz=1)"
  - "Telas de Produto, Estoque, Ajuste, Transferência e Catálogo auditadas: 17 achados A, ~35 M, ~20 B, com arquivo:linha"
  - "Contagem de inventário não existe no produto; ajuste de estoque só tira, nunca soma"
  - "8 riscos de VALOR/ESTOQUE (Tier 0) — não corrigidos, aguardam dupla prova + antes→depois + [W]"
  - "Seção própria de particularidades brasileiras (NCM/CEST/CFOP, GTIN, grade, markup, negativo, Bloco H)"
---

# Auditoria de usabilidade de Produto e Estoque — "não gerar pergunta ao suporte" — 2026-12-11

Pedido do [W]: auditoria de usabilidade dos 8 módulos do núcleo, uma sessão por módulo, foco em
*não gerar pergunta ao suporte*. Este é o módulo **Produto e Estoque**. Modelo seguido: a auditoria do
Financeiro do mesmo dia. Lente extra pedida pelo [W] no meio do caminho: **particularidades brasileiras** (§6).

Código auditado: `origin/main` em `bb76769ab9`, **só leitura — nada foi editado**.

## TL;DR

- **Telas:** 17 achados graves, todos conferidos no código.
- **Os mais graves:**
  - negativo aparece como "Suficiente";
  - o filtro de loja não muda o número de estoque;
  - abrir o relatório antigo regrava o saldo;
  - a aba Estoque do produto mostra sempre "—";
  - o ajuste só tira estoque, e a contagem de inventário não existe;
  - a grade não monta tamanho × cor.
- **Valor e estoque:** 8 riscos (§4), sem correção, aguardando o [W].
- **Particularidades brasileiras:** §6.
- **Robô de usabilidade:** 7 tarefas propostas (§10).

## 1. Método

| Lado | Fonte | Como |
|---|---|---|
| Chamados | `messages` + `conversations` do WhatsApp de suporte (biz=1), inbound, últimos 12 meses | filtro por palavra (produto, estoque, inventário, grade, tamanho, cor, preço, código de barras, etiqueta, negativo, ajuste, transferência) → 658 mensagens / 219 conversas → ~100 descartes → ~120 válidas, classificadas à mão por conversa |
| Telas | `resources/js/Pages/Produto/**`, `Estoque/**`, `StockAdjustment/**`, `StockTransfer/**`, `ProductCatalogue/**` + `ProductController`, `OpeningStockController`, `StockAdjustmentController`, `StockTransferController`, `ProductUtil` e `lang/pt` | 4 revisores em paralelo (cadastro/preço · lista/consulta · ajuste/transferência/inventário · particularidades BR), rubrica: rótulo ambíguo, erro sem instrução, número de estoque sem explicação, preço/estoque que muda sem aviso, ação sem confirmação, só visual, informação inventada, formato BR |

Persona: Larissa (`memory/clientes/rota-livre/personas/larissa.yml`) — vestuário, não técnica, pressa,
1280px, medo de quebrar o sistema. Responsável interno pelo estoque: [L].

**Todos os achados A foram conferidos pessoalmente no código** (linhas abaixo). Os M/B vêm dos revisores.

**Limitação que muda a leitura:** das ~120 conversas válidas, só **1** é web com certeza (varejo com
grade, "sistema online") e 2 sugerem web; 3 são Delphi explícito; ~95% são indeterminadas, com
vocabulário de comunicação visual (composição, m², OS) que aponta para o legado. Como no Financeiro, os
chamados dizem **quais dúvidas as telas novas precisam evitar**, não medem defeito das telas web.
O dado bruto (com PII e 1 par login/senha em texto aberto enviado por cliente) ficou só no scratchpad
temporário da sessão, nunca no git.

## 2. O que gera chamado hoje (12 temas, ~120 conversas)

| # | Tema | Conv. | Tela web correspondente |
|---|---|---|---|
| 1 | Cadastro de produto, campos (NCM, grupo de imposto, imagem, peso) e composição | ~45 | Produto › Novo/Editar |
| 2 | Preço, tabela de preço por cliente/atacado, arredondamento | ~15 | Preços por grupo · Atualizar preço · Edição em massa |
| 3 | Relatórios e listas de produtos (Excel, curva ABC) | ~12 | Lista de produtos · Relatório de estoque |
| 4 | Estoque negativo, divergente ou venda barrada por estoque | ~11 | Lista · Painel · Histórico de estoque |
| 5 | Permissão para editar produto/preço/estoque | ~10 | (permissões) |
| 6 | NF de entrada / XML vinculou item errado | ~8 | (Compras) |
| 7 | Busca/consulta de produto | ~8 | Lista de produtos |
| 8 | Ajuste manual, inventário e contagem | ~7 | Ajuste de estoque · (contagem inexistente) |
| 9 | Estoque numa data com valor (31/12, Bloco H) | ~7 | (inexistente) |
| 10 | Etiqueta e código de barras | 4 | Etiquetas |
| 11 | Transferência entre lojas/filiais | 4 | Transferências |
| 12 | Grade tamanho × cor | 2 | Produto › grade |

Descartes (~100): "agradeço/agradecemos" casando *cor*/*grade*, transferência bancária/PIX, prospecção,
fiscal puro sem cadastro.

## 3. Cruzamento chamado × tela — onde a tela nova repete a dúvida antiga

| Tema | O que a tela web faz hoje | Sev. |
|---|---|---|
| 4 Estoque negativo (11) | Saldo negativo de produto **sem alerta cadastrado** aparece como **"Suficiente"**: `(bool)($r->enable_stock && $r->stock <= $r->alert_quantity)` com `alert_quantity` nulo dá falso para −5 (`app/Utils/ProductUtil.php:2477` → `Produto/_components/lista/PainelDetalhe.tsx:835`). Em nenhuma tela o negativo tem aviso, explicação ou atalho para o histórico (`lista/colunas.tsx:187-188`) | A |
| 4 Estoque divergente | Filtrar por loja **não muda o número de estoque**: o filtro só faz `whereHas('product_locations')`, o `SUM(vld.qty_available)` continua somando todos os locais permitidos (`ProductController.php:388-402`). "Filtrei a loja e diz 12, lá só tem 3" | A |
| 4 Estoque divergente | O link "relatório antigo" do Histórico (`Produto/StockHistory.tsx:276-285`) abre a tela Blade que, **ao consultar**, regrava `qty_available` quando diverge do histórico (`ProductController.php:5240-5246`). O número que ela investiga muda sozinho, sem aviso | A |
| 4 / 7 Consulta | Aba Estoque da página do produto mostra **sempre "—"**: a tela lê `rd.location_name`/`rd.current_stock` (`Produto/Show.tsx:321,326`), mas `getRackDetails(…, true)` só devolve rack/row/position/`BL.name` (`ProductUtil.php:1003-1007`) | A |
| 7 Busca (8) | Busca não olha o nome da variação ("Azul / M"): só nome, SKU, categoria, marca (`ProductController.php:632-651`). "Camiseta azul M" volta vazio. Placeholder "Buscar nome ou SKU…" não diz código de barras (`Produto/Index.tsx:614`) | A |
| 8 Ajuste / inventário (7) | **Ajuste só baixa estoque** — `store` sempre chama `decreaseProductQuantity` (`StockAdjustmentController.php:340`); a tela recusa produto com saldo zero e quantidade acima do saldo. Mas o subtítulo promete "perda, quebra, **inventário**" (`StockAdjustment/Create.tsx:122,267`). "Contei 3 peças a mais, como lanço?" não tem resposta | A |
| 8 Contagem | **Contagem de inventário não existe**: `app/Services/Estoque/ContagemInventarioService.php` não tem rota, controller nem tela que o use (conferido por grep); o desenho só existe no protótipo (`prototipo-ui/cowork/*/estoque-contagem.jsx`). Task em voo no brief | A |
| 8 / 11 Excluir ajuste/transferência | Excluir chama `router.delete` (`StockAdjustment/Index.tsx:128`, `StockTransfer/Index.tsx:173`), mas o servidor devolve array JSON (`StockAdjustmentController.php:557`, `StockTransferController.php:919`), não redirect — provável modal com JSON cru, inclusive nas recusas. "Excluiu ou não? O estoque voltou?" (a confirmar no navegador; o teste usa `deleteJson`) | A |
| 11 Transferência | Mudar status com erro mostra **caminho de arquivo e linha** ao usuário: `'msg' => 'File:'.$e->getFile().'Line:'…` (`StockTransferController.php:1427`) | A |
| 11 Transferência | Lista diz "Pendente e em trânsito só **reservam**" (`StockTransfer/Index.tsx:266`) — o código não reserva nada; o saldo segue vendável | M |
| 9 Estoque em 31/12 (7) | Não há relatório de estoque numa data com custo, nem exportação do Bloco H | A |
| 12 / 1 Grade | A grade guarda **um único modelo** (`Produto/_components/formulario/grade.ts:36`, um Select em `BlocoGrade.tsx:111`) — não monta tamanho × cor. E na edição, para acrescentar/tirar um tamanho: "use a tela antiga" (`BlocoGradeEditar.tsx:96-97`) | A |
| 2 Preço (15) | Edição em massa e preços por grupo usam `type="number"` + `Number(e.target.value)` (`BulkEdit.tsx:315-344`, `SellingPrices.tsx:306-315`) — ver §4 | A |
| 2 Preço | Venda recalcula sozinha ao mudar a compra (`formulario/precos.ts:100-110`), sem aviso | M |
| 10 Etiqueta | "Gerar código de barras" abre a impressão de etiquetas (`lista/AcoesProduto.tsx:141`); prévia corta em 500, envio manda o texto cru (`Etiquetas/Index.tsx:86,98`) | M |

## 4. Riscos de VALOR ou ESTOQUE (Tier 0 — regra mestre de cálculo)

Não corrigidos. Cada um exige dupla prova + tabela antes→depois + aprovação [W], um PR por item.

| # | Onde | O que acontece | Conferido |
|---|---|---|---|
| V1 | `Produto/BulkEdit.tsx:315-344` | Preço de compra/venda por variação em `type="number"` + `Number()`: campo vazio ou vírgula mal lida vira **0** e é gravado em massa, para N produtos. Campos sem rótulo visível ("SKU · compra · venda" embaixo, `:350`) — compra e venda podem ser invertidas | sim |
| V2 | `Produto/SellingPrices.tsx:306-315` | Mesmo padrão; como "vazio ou zero = usa o preço padrão", o preço de atacado **some em silêncio** | sim |
| V3 | `ProductController.php:5240-5246` | Abrir o relatório antigo de histórico **regrava o saldo** (`update qty_available`) sem avisar | sim |
| V4 | `ProductController.php:388-402` | Estoque da lista (e "Abaixo do alerta", `:1836`) soma todos os locais mesmo com loja filtrada | sim |
| V5 | `ProductUtil.php:2477` | Negativo sem alerta cadastrado classificado como "Suficiente" → não entra em reposição | sim |
| V6 | `OpeningStockController.php:460` / `lista/EstoqueInicial.tsx:124` | "Quantidade" do estoque inicial é o **restante** (lançou 10, vendeu 7, mostra 3); quem "corrige" para 10 lança 7 a mais | pelo revisor |
| V7 | `formulario/precos.ts:100-110` + `CamposPreco.tsx:49` | Venda sobrescrita ao mudar a compra; e "% de lucro" é markup sobre custo (custo 50 com "50%" dá venda 75, margem real 33%) | pelo revisor |
| V8 | `Etiquetas/Index.tsx:86,98` | Prévia limita a 500, envio usa o texto cru — quantidade impressa ≠ prévia | pelo revisor |

## 5. Informação inventada ou promessa falsa exibida como real

- `Produto/Show.tsx:321,326` — aba Estoque sempre "—" (dados que o backend nunca manda). (conferido)
- `StockAdjustment/Create.tsx:122,267` — "inventário" como uso do ajuste, que não lança sobra. (conferido)
- `StockTransfer/Index.tsx:266` — "reservam", sem reserva no código.
- `Produto/StockHistory.tsx:219` — "Saldo do período" sem filtro de período nenhum.
- `formulario/BlocoFiscal.tsx:24` — subtítulo promete "CFOP", que não existe no produto (`:3-4`).
- `lista/IndicadoresLista.tsx` — indicadores do topo valem para o catálogo inteiro mesmo com filtro, sem avisar.
- Jargão interno visível: "UC-EST-05" (`StockAdjustment/Index.tsx:209`), "R-XFER-005" (`StockTransfer/Index.tsx:266`), "(multi-tenant Tier 0)" e "audit trail" (`StockAdjustment/Create.tsx:122,140`).

## 6. Particularidades brasileiras (lente pedida pelo [W])

| Item | O que a tela faz | O que a lojista brasileira esperaria | Sev. |
|---|---|---|---|
| **NCM** | Caixa de texto, só dígitos, 8 posições, aviso "Sem NCM a nota fiscal de mercadoria não sai. Dá para salvar…" (`formulario/CampoNcm.tsx:22-35`, `ncm.ts:11-22`). Sem busca na tabela, sem dizer onde achar, não confere se existe | Buscar "camiseta" e ver sugestões do cap. 61/62; "copie da nota do fornecedor ou peça ao contador". Existe NCM em lote (`lista/NcmEmLote.tsx`) | A |
| **CEST** | "Só para mercadoria com substituição tributária" (`CampoCest.tsx:31`), 7 dígitos | "Na dúvida, deixe vazio e pergunte ao contador" | B |
| **CFOP / CST / CSOSN** | Não existem no produto (decididos na configuração fiscal), mas o subtítulo anuncia CFOP (`BlocoFiscal.tsx:24`) | "CFOP e CST são definidos pelo contador na configuração fiscal" | M |
| **Origem da mercadoria** | Lista 0–8 com código e nome (`OrigemMercadoriaField.tsx`) — bom | Dica "Fabricado no Brasil → 0" | B |
| **Unidade comercial × tributável** | Só "Unidade" + sub-unidades; sem unidade tributável nem fator | No vestuário UN=UN; impacto baixo aqui | M |
| **GTIN / EAN** | Confere dígito GS1 e avisa, sem bloquear (`ean.ts:22-47`); código de barras = SKU; sem gerar EAN interno; o emissor manda "SEM GTIN" mesmo com EAN de fábrica (`ean.ts:8`) e a tela não avisa | "Gerar código interno"; EAN de fábrica indo para a nota | M |
| **Etiqueta** | Preço formatado pelo servidor, escolha de qual preço imprimir (`Etiquetas/Index.tsx:201-209`) — bom | — | B |
| **Grade P/M/G/GG × cor** | Uma dimensão só (`grade.ts:36`); Sub-SKU por linha; sem GTIN por variação; edição manda para "a tela antiga" | Matriz cor × tamanho gerada sozinha, saldo por tamanho, EAN por variação — é o centro do varejo de moda BR | A |
| **Preço com vírgula** | Formulário principal usa `NumericInputPtBR` (bom); edição em massa e preços por grupo não (§4 V1–V2); peso/estoque mínimo em `type="number"` (`BlocoDados.tsx:276-282`, `BlocoConfiguracoes.tsx:122`) | Vírgula aceita em todo campo | A |
| **Margem × markup** | "% de lucro" calculado sobre o custo (markup) e chamado de "margem" em outros lugares (`CamposPreco.tsx:49,59`, `BlocoImpostosPrecos.tsx:220`) | "Markup (% sobre o custo)" com a margem real ao lado | M |
| **Negativo por venda sem nota de entrada** | Depende de `allow_overselling` (`VendaRapidaController.php:56,254-259`); compra posterior acerta (`PurchaseController.php:677`); nenhuma tela explica o negativo | Selo "negativo: vendido antes de dar entrada" com atalho para lançar a compra | A |
| **Inventário anual (31/12, Bloco H)** | Sem contagem, sem estoque valorizado numa data, sem exportação | "Inventário em [data]": quantidade × custo, total, arquivo para o contador | A |

## 7. Demais achados M/B (resumo)

- Ajuste: "Normal × Anormal" sem explicar que ambos baixam igual (`StockAdjustment/Create.tsx:53-56`); detalhe mostra **"Abnormal"** em inglês (chave pt é `anormal`, `lang/pt/stock_adjustment.php:12` × controller `:453`); "valor recuperado" sem explicação (`:221-255`); placeholder "local de origem" vazado da transferência (`Estoque/_components/LinhasDeEstoque.tsx:95,106`); erro genérico "Algo deu errado" (`StockAdjustmentController.php:369-371`); ajuste não pode ser editado e a tela não diz "exclua e lance de novo".
- Traduções: "transferência de **ações**" (`lang/pt/lang_v1.php:37`), "days days" (`lang/pt/messages.php:32`), "Ajustando estoque adicionado" (`lang/pt/stock_adjustment.php:16`).
- Transferência: criar já "Concluída" move o saldo sem o aviso que o Editar tem (`StockTransfer/Create.tsx:183-195` × `Edit.tsx:138-139`); `getMessage()` cru em store/update (`StockTransferController.php:673,1321`).
- Histórico: abre na 1ª variação e 1º local sem dizer; produto simples mostra a variação interna; quantidades sempre com 2 casas (`ProductController.php:5327-5328`).
- Inglês/jargão: "single/variable", "Rack/Row/Position" (`Show.tsx:208,314`), "WooCommerce Sync" (`Index.tsx:823`), "Sub-SKU", "Grupos de preço", "Fluxos".
- Preço por grupo: pré-requisitos sem atalho (`SellingPrices.tsx:249,256`), erro "Verifique os preços destacados" sem rolar até a célula (`:181`), Salvar desabilitado sem motivo (`:176`).
- Edição em massa: o "Confirmar" só troca a cor do botão, sem resumo antes→depois (`BulkEdit.tsx:132-139`).
- Grade: remover linha sem confirmação nem desfazer (`BlocoGrade.tsx:225-231`).
- Importação depende da ordem das colunas (`Importacao/Index.tsx:237-238`) — mitigado pela conferência obrigatória.
- Breadcrumb "Estoque" com `href: '#'` (`StockAdjustment/Create.tsx:283`, `Index.tsx:338`).

## 8. O que já está bem (não mexer)

- **Atualizar preço por planilha**: confere sem gravar, mostra antes→depois, só libera "Aplicar" depois (`AtualizarPreco/Index.tsx:67`). **Importação** com conferência obrigatória e tudo-ou-nada.
- **Ajuste e transferência** usam `NumericInputPtBR`/`paraNumUf`; o Salvar diz por que está bloqueado; erro de linha concreto ("Só há X un disponível").
- **Exclusões** (produto, ajuste, transferência) pedem confirmação em PT-BR dizendo o que acontece com o saldo; transferência concluída não move estoque duas vezes (`StockTransferController.php:1133,1370`).
- **Lista**: separado/livre sob o saldo, valores sem permissão como "—" com motivo, estado vazio com próxima ação e chips com "Limpar tudo".
- **Formulário de produto**: preço em formato BR com o mesmo arredondamento do legado; pergunta antes de sair sem salvar.

## 9. Ordem proposta de conserto (por chamados evitados)

1. **Valor/estoque** (V1–V8) — Tier 0, um PR por item com dupla prova. Começar por V1/V2 (zero gravado em massa) e V3 (leitura que escreve).
2. **Negativo explicado**: negativo nunca "Suficiente", selo + atalho para o histórico no local certo — tema 4.
3. **Estoque por loja de verdade** na lista e aba Estoque do produto funcionando — tema 4/7.
4. **Contagem de inventário + ajuste de sobra** (o serviço já existe sem tela) + **estoque valorizado em data** — temas 8 e 9.
5. **Excluir ajuste/transferência com retorno Inertia** e sem `File:/Line:` na tela.
6. **Grade tamanho × cor** com edição na tela nova — central para a Larissa.
7. **Busca** por nome da variação e código de barras, com placeholder claro — tema 7.
8. **NCM com busca e "onde achar"**; tirar CFOP do subtítulo — tema 1.
9. Traduções, jargão e mensagens (os M/B do §7).

## 10. Tarefas a medir no robô de usabilidade

Hoje nenhuma das 6 tarefas de `memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md` cobre
Produto/Estoque. Propostas (tenant 98, 1280×800, a partir da entrada do módulo):

| # proposto | Persona | Tarefa | Mede / trava |
|---|---|---|---|
| T7 | Larissa | cadastrar camiseta com grade 3 cores × 4 tamanhos, preço de venda com vírgula e NCM | grade cruzada, campo BR, aviso de NCM |
| T8 | Larissa | mudar o preço de venda de uma variação e conferir o novo preço na lista | preço não vira 0, nada recalcula sem aviso |
| T9 | Larissa | achar "camiseta azul M" pela busca e ver quanto tem na loja X | busca por variação, estoque por local |
| T10 | [L] | registrar perda de 2 peças e uma sobra de 1 peça | ajuste soma e tira; mensagem final legível |
| T11 | [L] | transferir 5 peças da loja A para a B e concluir | saldo muda quando diz, sem JSON/`File:` na tela |
| T12 | [L] | descobrir por que um produto está negativo | negativo com aviso e caminho até o histórico |
| T13 | [L] (quando a tela existir) | contar inventário e aprovar a diferença | contagem → ajuste |

Achados completos dos 4 revisores ficaram no transcript da sessão; todos os A estão acima.
