---
id: resources-js-pages-financeiro-unificado-index-casos
casos: Financeiro Unificado · /financeiro/unificado
irmaos: Index.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso E material de treino.
owner: wagner
last_run: "2027-01-02"
last_run_ci: "0 UC executado — UC-FUNI-01..04 nascem neste PR; veredito pendente da lane PHP / Pest (Financeiro · MySQL)"
sdd: memory/requisitos/Financeiro/SDD-tela-financeiro-v1.0.md
---

<!-- REVALIDAÇÃO 2027-01-01 (G-6): a gaveta de baixa avisa quando o valor passa do aberto ou quando faltaram os centavos (UC-FUNI-24, texto ampliado). A máscara e o valor enviado não mudam. No celular a gaveta ocupa a largura da tela, sem cortar o valor nem o aviso. -->
> ℹ️ **2026-12-31 (G-6): link da ficha da Jana.** O título que vence em outro mês, ou está cancelado, abria uma lista vazia ao lado da conversa (UC-FUNI-18/19). O teste nunca tinha passado: esperava o número na linha, e a linha mostra o nome.

<!-- REVALIDAÇÃO 2026-12-31 (G-6, ADR 0511): a mudança na tela é só o recuo do título e dos blocos, para alinhar com o menu por ramo. Nenhum caso muda. -->

> ℹ️ **2026-12-29 (G-6): plano de contas em lote e na baixa.** A gaveta "Plano de contas em lote" mostra a recusa do servidor (UC-FUNI-43). Os demais UCs não mudam de texto nem foram reexecutados.

> ℹ️ **2026-12-24 (G-6): multa e juros, desfazer recebimento e renegociar.** A gaveta de recebimento propõe multa e juros da parcela vencida (chave `juros_no_crediario`, UC-VLOJ-139 a 144); o recebimento se desfaz com motivo, para quem já tinha a permissão no celular (UC-VLOJ-150 a 153); parcelas da mesma cliente viram um acordo novo (chave `crediario`, UC-VLOJ-154 a 158). Casos em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md`; nenhum UC desta tela muda de texto nem foi reexecutado.

> ℹ️ **Também em 2026-12-22 (G-6): barra do total e janelas.** A barra "N lançamentos · Total entrada · Total saída" encosta no fim da lista, sem flutuar por cima das contas, e os dois totais ganham a cor de entrada e saída.
> As janelas Resolver, Fechamento, Resumo do mês e Editar deixam o fundo branco fixo. Zero handler, prop, rota, cálculo ou copy alterado. **Nenhum UC foi reexecutado.**

> ℹ️ **Também em 2026-12-22 (G-6): só COR.** Selos, setas de entrada e saída, avisos, valor do drawer e tipos do plano de contas passam a tokens do DS com par escuro.
> Zero handler, prop, rota, cálculo ou copy alterado. **Nenhum UC foi reexecutado**: registra *trio reconciliado com a tela nesta data*.

> ℹ️ **`last_run` 2026-12-21 → 2026-12-22 (G-6) — drawer no tema escuro: só COR e um rótulo.**
> O [#12948](https://github.com/wagnerra23/oimpresso.com/pull/12948) troca cores fixas do drawer por tokens (Conferir, Comentários, rodapé, selos "em atraso" e "Pendente aprovação", Anexos) e o rótulo "Per-user audit" por "Registra quem conferiu". Zero handler, prop, rota ou cálculo alterado; nenhum UC cita esse rótulo.
> A lane PHP / Pest (Financeiro · MySQL) passou no PR. O texto dos UCs não muda.

<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-FUNI-20; os demais UCs não mudam. -->

> ℹ️ **`last_run` 2026-12-14 → 2026-12-17 (G-6) — rascunho da Jana na "Nova conta a pagar".**
> O [#12700](https://github.com/wagnerra23/oimpresso.com/pull/12700) faz a tela aceitar `?rascunho={id}`: a "Nova conta a pagar" abre preenchida com o que a Jana leu da foto da nota (fornecedor, valor, vencimento, observação), e o Salvar de sempre grava e fecha o rascunho da própria pessoa. Sem `?rascunho` a tela é a mesma de antes. O comportamento é coberto pelo UC-JUNICA-65 (`Modules/Financeiro/Tests/Feature/ContaPagarDaNotaTest.php`), no casos da Tela única da Jana.
> **Nenhum UC desta tela foi reexecutado**: o bump registra *trio reconciliado com a tela nesta data*.

> ℹ️ **`last_run` 2026-09-25 → 2026-10-14 (G-6) — tema escuro, thread 03 do playbook `cowork-inbox/tema-escuro`: só COR.**
> O [#9319](https://github.com/wagnerra23/oimpresso.com/pull/9319) passou as cores da pílula de direção (Receber/Pagar) de `style` inline para classes com par `dark:`, e a borda e a sombra para `currentColor`. No modo claro as cores são as mesmas oklch de antes. Zero handler, prop, rota, cálculo ou copy alterado.
> **Nenhum UC foi reexecutado**: o bump registra *trio reconciliado com a tela nesta data*.

<!-- REVALIDAÇÃO 2026-12-14 (G-6, devolução onda 5 · PR #12171): a tela mudou na main depois de
     2026-12-11 (#12278, #12302 lista sem informação inventada e baixa com confirmação; #12316 cartão
     do motor). Conferido contra a tela de hoje o trecho do agrupamento: o "Agrupar" da seleção e o
     FinAgruparSheet seguem iguais, nenhuma dessas PRs mexe nele. Esta PR só acrescenta UC-FAGR-02
     (quem dá baixa em contas a receber também agrupa) e a ressalva no aceite do UC-FAGR-01; os demais
     UCs ficam como as PRs da main os deixaram. -->
<!-- REVALIDAÇÃO 2026-12-09 (G-6, decisão do Luiz no PR #12132 · agrupamento): com duas ou mais
     linhas selecionadas, a barra de lote ganha "Agrupar (n)", que abre a confirmação com a conta
     (+ a receber − a pagar = saldo) e o vencimento da parcela nova; grava pela ação `agrupar` do
     POST /financeiro/unificado/bulk (permissão financeiro.titulo.agrupar). O drawer ganha o bloco
     "Agrupamento": o grupo, a composição, "Desfazer agrupamento" (POST
     /financeiro/unificado/agrupamentos/{id}/desfazer) e o selo "Parcela a pagar da devolução DV-…".
     Novos: UC-FSELO-03 e UC-FAGR-01. -->
<!-- REVALIDAÇÃO 2026-12-09 (G-6, onda 4 da Devolução · pontos do Wagner): o drawer do título ganha o
     bloco "Baixa por devolução" (FinSeloDevolucao): a ocorrência (DV-…, link para a gaveta), o motivo
     e o valor abatido. A baixa feita pela devolução passa a gravar `devolucao_ocorrencia_id` e uma
     observação legível; baixas antigas não mudam. Nenhum handler de baixa mudou na tela.
     UC-FUNI-01..04 intactos. Novos: UC-FSELO-01 e 02. -->

# Casos de Uso & Aceite — Financeiro Unificado

> Tela P0 do fio **venda → faturamento → caixa** (mandato ONDAS-QUALIDADE Q2). Os UCs
> abaixo espelham o ENCADEAMENTO que sustenta esta tela: a venda gera o título a receber,
> o recebimento baixa o título e registra entrada no caixa — provado ponta-a-ponta contra
> DB real (canon: não-mocka-DB) por `tests/Feature/TravaSegunda/RetencaoLoopE2ETest.php`,
> que roda no CI (`financeiro-pest.yml`, check required) e alimenta o manifesto G-7 via
> JUnit. `Status: ✅` só com veredito `pass` no manifesto.
>
> **Status:** ✅ passa (com prova no manifesto) · 🧪 em teste/prova parcial · ⬜ não verificado · ❌ quebrou.

---

> ℹ️ **`last_run` 2026-09-06 → 2026-09-23 (G-6) — FIN-8, só FORMA.** Quatro toques em `Index.tsx`, nenhum de comportamento: `uppercase` no botão do cabeçalho ordenável (o preflight do Tailwind zerava o text-transform herdado do `th`); a busca volta à linha dos filtros (encolhe 240→160px antes de quebrar); placeholder "Buscar lançamento…" → "Filtrar nesta lista…"; rótulo da paleta "Novo lançamento" → "Novo título". Zero handler, zero prop, zero query. **Nenhum UC foi reexecutado**; o bump reconcilia o trio com a tela nesta data.
>
> ℹ️ **`last_run` 2026-08-08 → 2026-09-06 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.tsx` (+ 5 `_components/*`) foi o atributo **`data-contract="<id>"`** no elemento raiz de
> região (header-acoes · kpis · filter-pills-toolbar · tabela-linhas · aprovacao-de-pagamento · drawer-detalhe, mais periodbar-personalizado · dialogo-de-baixa · anexos-no-drawer · ocr-boleto · combobox-contraparte-no-novo-titulo nos componentes) — a âncora estável que o `<tela>.map.json` declara em `vivo.ancora`
> (`scripts/governance/design-code-map-check.mjs`). Atributo inerte: nenhum CSS o seleciona
> nestas telas (`grep -rn 'data-contract' resources/css/` → só `.arq-page [data-contract=abas|cabecalho]`)
> e nenhum JS de runtime o lê. Zero JSX estrutural, zero handler, zero prop, zero copy alterada.
> **Nenhum UC desta tela foi reexecutado nem revalidado**; o bump é o que o campo significa na
> prática (*trio reconciliado com a tela nesta data*), não afirmação de re-run.
## UC-F01 · Venda a prazo gera título a receber (CU-3→CU-5)
- **Persona:** Kamila (financeiro) — confiança de que NENHUMA venda a prazo fica sem cobrança.
- **Aceite:** Dado venda final a prazo 30 dias · Então nasce `fin_titulos` tipo `receber`, status `aberto`, valor total = valor da venda, vencimento +30d da data da venda.
- **Exceção — bonificação (P-154, decisão [W] 2026-10-30):** a venda com `sub_type = 'bonificacao'` não é cobrada e não gera título, mesmo a prazo. Contrato: UC-FBON-01..05 abaixo.
- **Teste:** `RetencaoLoopE2ETest` ("UC-F01 · CU-3→CU-5") — Observer da venda, DB MySQL real.
- **Status: 🧪** (o teste existe e é real, mas **pulou** na captura do manifesto — `verdict: skip`. Vira ✅ quando o manifesto trouxer `pass`.)

## UC-F02 · Recebimento baixa o título e entra no caixa (CU-5)
- **Persona:** Kamila — o "recebi" do balcão tem que virar baixa + caixa sem digitação dupla.
- **Aceite:** Dado título aberto · Quando o pagamento total entra (`TransactionPayment`) · Então o título quita (`valor_aberto = 0`), nasce a `fin_titulo_baixas` ligada ao pagamento e o `fin_caixa_movimentos` registra `entrada` ligada à baixa.
- **Teste:** `RetencaoLoopE2ETest` ("UC-F02 · CU-5") — TransactionPaymentObserver no DB real.
- **Status: 🧪** (o teste existe e é real, mas **pulou** na captura do manifesto — `verdict: skip`. Vira ✅ quando o manifesto trouxer `pass`.)

## UC-F03 · Wire fiscal da venda existe (CU-4)
- **Persona:** Larissa — o botão "Emitir NF-e" da venda não pode apontar pro vazio.
- **Aceite:** Dado a rota da tela de venda · Então os endpoints fiscais que ela dispara (NF-e emitir) existem e respondem (a emissão SEFAZ em si é coberta com stub pelas suítes NfeBrasil/NFSe — não reduplicado aqui).
- **Teste:** `RetencaoLoopE2ETest` ("UC-F03 · CU-4").
- **Status: 🧪** (o teste existe e é real, mas **pulou** na captura do manifesto — `verdict: skip`. Vira ✅ quando o manifesto trouxer `pass`.)

## UC-F04 · Ações em lote respeitam o tenant e a contabilidade (US-FIN-031)
- **Persona:** Eliana [E] — fechamento do mês com 200+ títulos sem 200 cliques; e NUNCA um lote pode vazar pra outro negócio nem apagar registro contábil.
- **Aceite:** Dado títulos selecionados na Visão Unificada · Quando uma ação em lote roda (`POST /financeiro/unificado/bulk` — baixar/categoria/plano/cancelar/exportar) · Então (a) 1 id de outro business no lote = 422 e NADA aplica; (b) baixar em lote quita com a soma exata provada por 2 caminhos (baixas criadas × total do audit trail — REGRA MESTRE valor); (c) cancelar é `status='cancelado'` append-only, pula quitado, e o modal apresenta "N títulos totalizando R$ X" ANTES de aplicar; (d) limite 500 por chamada; (e) audit trail grava user+ids+count+total.
- **Teste:** `UnificadoBulkGuardTest` ("UC-F04 GUARD G1..G3" + G4/G5/G6) — DB MySQL real, lane `financeiro-pest.yml`.
- **Status: 🧪** (vira ✅ com veredito `pass` no manifesto G-7)

## UC-F05 · Pagamento sem vinculação bancária sinaliza "Conta indefinida" (US-FIN-038)
- **Persona:** Eliana [E] — precisa VER quais recebimentos/pagamentos foram baixados sem conta bancária (ADR 0175 permite), pra organizar o caixa depois — sem caçar linha a linha.
- **Aceite:** Dado um título com baixa cuja `conta_bancaria_id` é NULL · Quando a linha/drawer renderiza na Visão Unificada · Então a coluna Conta mostra o pill **"Conta indefinida"** (warning leve, CTA pra cadastro de conta) em vez de "—"; título com baixa vinculada ou sem baixa NÃO mostra o pill. Não altera valor/estoque.
- **Teste:** `UnificadoContaIndefinidaGuardTest` ("GUARD G1..G3") — DB MySQL real, lane `financeiro-pest.yml`.
- **Status: 🧪** (vira ✅ com veredito `pass` no manifesto G-7)

## Jornada venda a prazo → recebimento, pelo caminho real (2026-12-09)

> **Âncora:** `CU-FIN-08` + `US-FIN-003` e a regra D2 da [ADR 0482](../../../../../memory/decisions/0482-regras-contabeis-dos-relatorios-nenhum-valor-se-perde.md)
> ("pagar não desfaz a venda"), ligada **por empresa**. Ao registrar o pagamento na venda, o
> `TransactionPaymentController@store` faz dois passos: cria o pagamento e chama
> `TransactionUtil::updatePaymentStatus()`, que grava a venda como paga. O teste do UC-F02 para
> no primeiro passo, um estado que o usuário nunca vê. Estes casos leem o título **depois dos dois
> passos**, que é o que a Visão Unificada mostra. Achado do roteiro de usabilidade do Financeiro.
> Prova: `Modules/Financeiro/Tests/Feature/JornadaVendaRecebimentoContratoTest.php` (tenant 98, 2099-06).
> VALOR: cada aberto confere por dois caminhos (`valor_aberto` gravado × bruto − Σ baixas).

## UC-FJV-01 · Chave D2 desligada: venda a prazo recebida termina com título cancelado `[V0]` `[must]`
**Dado** uma venda final a prazo de 800,00 com título aberto, numa empresa com a D2 desligada **Quando** o
pagamento de 800,00 entra pela venda (pagamento + venda gravada como paga) **Então** o título termina
**cancelado**, e a baixa de 800,00 e a entrada no caixa continuam gravadas. É o comportamento antigo que a
D2 corrige; enquanto a chave estiver desligada, quem procura o título recebido não o acha como "quitado".

Status: 🧪

## UC-FJV-02 · Chave D2 ligada: venda a prazo recebida termina com título quitado `[V0]` `[must]`
**Dado** a mesma venda numa empresa com a D2 ligada **Quando** o pagamento de 800,00 entra pela venda
**Então** o título termina **quitado**, com aberto 0,00 (e bruto − Σ baixas = 0,00) e a entrada no caixa.

Status: 🧪

## UC-FJV-03 · Pagamento parcial deixa o título parcial com o aberto certo, nas duas chaves `[V0]` `[must]`
**Dado** uma venda a prazo de 1.000,00 **Quando** entram 400,00 pela venda **Então** a venda fica `partial` e o
título fica **parcial** com 600,00 em aberto (e bruto − Σ baixas = 600,00), com a D2 desligada ou ligada.

Status: 🧪

## UC-FJV-04 · Venda gravada já com uma parte paga: o pago da hora vira baixa `[V0]` `[must]`
**Dado** uma venda de 156,23 gravada pela tela com 50,00 recebidos na hora (o core cria a venda sem
`payment_status`, grava o pagamento e só então marca `partial`) **Quando** o título nasce **Então** o
pagamento vira baixa, o título fica **parcial** com 106,23 em aberto (e bruto − Σ baixas = 106,23), a
entrada vai para o caixa, e re-sincronizar não baixa o mesmo pagamento de novo, com a D2 desligada ou ligada.

Status: 🧪

## UC-FJV-05 · Pagamento que não cabe no aberto não é baixado por cima `[V0]` `[must]`
**Dado** uma venda a prazo de 100,00 cujo título já foi baixado em 70,00 por outro caminho, sem vínculo com
pagamento (compensação de devolução, baixa manual), e um pagamento de 60,00 da venda sem baixa **Quando** o
título é re-sincronizado **Então** o pagamento **não** é baixado (não cabe nos 30,00 em aberto): Σ baixas
continua 70,00, o aberto continua 30,00 e não entra nada no caixa. O caso fica registrado para conferência. Pagamento zerado também não vira baixa.

Status: 🧪

## UC-FJV-06 · Comando regulariza as vendas antigas com pagamento sem baixa `[V0]` `[must]`
**Dado** uma venda antiga a receber de 300,00 com um pagamento de 120,00 sem baixa (gravada antes do UC-FJV-04)
**Quando** roda `financeiro:baixar-pagamentos-sem-baixa --business=N` **Então** sem `--apply` ele só mostra o
aberto antes → depois e não grava nada; com `--apply` o pagamento vira baixa, o título fica **parcial** com
180,00 em aberto (bruto − Σ baixas = 180,00) e a entrada vai para o caixa; rodar de novo não duplica; a outra
empresa não é tocada; sem `--business` ele recusa. A regra de quais pagamentos baixar é a do UC-FJV-05.

Status: 🧪

## UC-FDC-01 · A sobra de centavos de venda paga vira desconto concedido `[V0]` `[must]`
**Dado** uma venda de 230,71 paga com 230,70 (o desconto em % deu centavos quebrados), com 0,01 em aberto no
título **Quando** roda `financeiro:abater-sobra-como-desconto --business=N --transacao=ID` **Então** sem
`--apply` nada é gravado; com `--apply` nasce uma baixa `desconto` de 0,01 na data do último pagamento, sem
conta bancária, o título fica **quitado** (bruto − Σ baixas = 0), a venda fica **paga**, e rodar de novo não
duplica. Sobra acima de `--ate` (0,05) não é tocada.

Status: 🧪

## UC-FDC-02 · Desconto concedido não é dinheiro recebido `[V0]` `[must]`
**Dado** um título de 100,00 quitado por pix 60,00 e desconto 40,00 **Quando** se lê o recebido da Visão
Unificada, o Dashboard, o fluxo realizado e a receita do DAS **Então** todos andam 60,00, não 100,00.

Status: 🧪

## UC-FDC-03 · Desconto concedido aparece na DRE como dedução `[V0]` `[must]`
**Dado** o mesmo título **Quando** se abre a DRE do mês da baixa **Então** a linha "Descontos concedidos" em
(−) Deduções mostra −40,00 só com o desconto da própria empresa, e o cabeçalho (−) Deduções anda o mesmo
tanto. A exportação contábil não lança o desconto nem pede conta bancária para ele.

Status: 🧪

## UC-FDC-04 · O comando de desconto recusa sem empresa ou sem vendas `[V0]` `[must]`
**Dado** a chamada sem `--business` ou sem `--transacao` **Então** o comando recusa e não varre a empresa.

Status: 🧪

---

## Rastreabilidade UC → CU → US

> **Âncora:** `CU-FIN-01` · `CU-FIN-02` · `CU-FIN-03` · `CU-FIN-04` · `CU-FIN-05` · `CU-FIN-06` · `CU-FIN-07` · `CU-FIN-08` ([SDD do Financeiro](../../../../../memory/requisitos/Financeiro/SDD-tela-financeiro-v1.0.md) §6.1)
>
> **Cobre:** `US-FIN-003` (baixa) · `US-FIN-013` (visão unificada) · `US-FIN-031` (lote, via UC-F04) · `US-FIN-038` (conta indefinida, via UC-F05)

| UC | Comportamento | Força | Âncora de contrato | Teste | Status |
|---|---|---|---|---|---|
| UC-FUNI-01 | Baixa parcial faz SPLIT e conserva o valor | must `[V0]` | `CU-FIN-02` + `US-FIN-003` | `BaixaConservacaoValorContratoTest` | 🧪 |
| UC-FUNI-02 | Baixa acima do aberto quita exatamente o aberto | must `[V0]` | `CU-FIN-03` + `US-FIN-003` | `BaixaConservacaoValorContratoTest` | 🧪 |
| UC-FUNI-03 | Quitado/cancelado recusa baixa | must | `CU-FIN-04` + `US-FIN-003` | `BaixaConservacaoValorContratoTest` | 🧪 |
| UC-FUNI-04 | Conta de outro business recusada | must `[T0]` | `CU-FIN-05` + ADR 0093 | `BaixaConservacaoValorContratoTest` | 🧪 |
| UC-FUNI-05 | Quem só vê contas a receber fica preso na aba A receber | must `[T0]` | pedido [W] 2026-12-10 | `UnificadoLentePermissaoContratoTest` | 🧪 |
| UC-FUNI-06 | Quem só vê contas a pagar não lê nem baixa título a receber | must `[T0]` | pedido [W] 2026-12-10 | `UnificadoLentePermissaoContratoTest` | 🧪 |
| UC-FUNI-07 | Quem vê os dois tipos tem as três abas, como antes | must | pedido [W] 2026-12-10 | `UnificadoLentePermissaoContratoTest` | 🧪 |
| UC-FUNI-08 | /financeiro/contas-pagar abre a aba A pagar | must | pedido [W] 2026-12-10 | `UnificadoLentePermissaoContratoTest` | 🧪 |
| UC-FUNI-09 | Título a receber com retenção da NFS-e mostra bruto, retido e líquido | must | US-FIN-072 · pedido [W] 2026-12-10 | `UnificadoReceberContratoTest` | 🧪 |
| UC-FUNI-10 | Lembretes de cobrança na aba A receber, só da empresa | must `[T0]` | US-FIN-071 · pedido [W] 2026-12-10 | `UnificadoReceberContratoTest` | 🧪 |
| UC-FUNI-11 | Gavetas de título (criar, editar, baixar, ler boleto) acessíveis por teclado e leitor de tela | must | QA de tela 2026-12-10 · PT-02 R4/R6/R9 | `financeiro-unificado-gavetas.test.tsx` | 🧪 |
| UC-FUNI-12 | Espaço abre a gaveta de baixa, não baixa direto | must `[V0]` | usabilidade 2026-12-11 · `US-FIN-003` | `financeiro-unificado-usabilidade.test.tsx` | 🧪 |
| UC-FUNI-13 | Baixa em lote pede confirmação com quantos e como grava | must `[V0]` | usabilidade 2026-12-11 · `US-FIN-031` | `financeiro-unificado-usabilidade.test.tsx` | 🧪 |
| UC-FUNI-14 | Histórico do título vem do servidor, nunca inventado | must | usabilidade 2026-12-11 | `financeiro-unificado-usabilidade.test.tsx` | 🧪 |
| UC-FUNI-15 | Comentários gravados no servidor, com o nome de quem escreveu | must | usabilidade 2026-12-11 | `financeiro-unificado-usabilidade.test.tsx` | 🧪 |
| UC-FUNI-16 | Gaveta sem conciliação nem imposto inventados | must | usabilidade 2026-12-11 | `financeiro-unificado-usabilidade.test.tsx` | 🧪 |
| UC-PAGBAN-01 | Desligado, nada vai ao banco | must | `US-FIN-079` | `PagamentoBancoContratoTest` | ⬜ |
| UC-PAGBAN-02 | Valor confirmado diferente do aberto não envia | must `[V0]` | `US-FIN-079` | `PagamentoBancoContratoTest` | ⬜ |
| UC-PAGBAN-03 | Pedir não baixa; a trilha guarda quem, quanto e para onde | must `[V0]` | `US-FIN-079` | `PagamentoBancoContratoTest` | ⬜ |
| UC-PAGBAN-04 | Um pedido em aberto por título | must `[V0]` | `US-FIN-079` | `PagamentoBancoContratoTest` | ⬜ |
| UC-PAGBAN-05 | Banco confirma → baixa uma vez e quita | must `[V0]` | `US-FIN-079` | `PagamentoBancoContratoTest` | ⬜ |
| UC-PAGBAN-06 | Banco recusa → sem baixa, pode pedir de novo | must | `US-FIN-079` | `PagamentoBancoContratoTest` | ⬜ |
| UC-PAGBAN-07 | Título quitado por outro caminho não recebe 2ª baixa | must `[V0]` | `US-FIN-079` | `PagamentoBancoContratoTest` | ⬜ |
| UC-PAGBAN-08 | Outra empresa não paga o título nem usa a conta de outra | must `[T0]` | `US-FIN-079` | `PagamentoBancoContratoTest` | ⬜ |
| UC-PAGBAN-09 | Envio ao Inter nunca devolve pago | must `[V0]` | `US-FIN-079` | `InterPagadorBancoTest` | ⬜ |
| UC-PAGBAN-10 | Só status conhecido de débito vira pago | must `[V0]` | `US-FIN-079` | `InterPagadorBancoTest` | ⬜ |
| UC-PAGBAN-11 | Sync só consulta, e só com a flag | must | `US-FIN-079` | `PagamentoBancoContratoTest` | ⬜ |
| UC-F01 (legado) | Venda a prazo gera título a receber | must `[V0]` | `CU-FIN-01` + `US-FIN-013` | `RetencaoLoopE2ETest` | ✅ |
| UC-F02 (legado) | Recebimento baixa o título e entra no caixa | must `[V0]` | `CU-FIN-08` + `US-FIN-003` | `RetencaoLoopE2ETest` | ✅ |
| UC-F04 (legado) | Ações em lote respeitam tenant/limite/contabilidade | must `[V0][T0]` | `CU-FIN-07` + `US-FIN-031` | `UnificadoBulkGuardTest` | 🧪 |
| UC-F05 (legado) | Pill "Conta indefinida" na baixa sem conta | should | `CU-FIN-06` + `US-FIN-038` | `UnificadoContaIndefinidaGuardTest` | 🧪 |
| UC-DDA-01 | Fornecedor casado pelo CNPJ da própria empresa | must `[T0]` | `US-FIN-078` | `DdaContasPagarSugeridasTest` | ⬜ |
| UC-DDA-02 | Mesmo boleto vira uma sugestão só | must | `US-FIN-078` | `DdaContasPagarSugeridasTest` | ⬜ |
| UC-DDA-03 | Sugestão não cria conta a pagar | must `[V0]` | `US-FIN-078` | `DdaContasPagarSugeridasTest` | ⬜ |
| UC-DDA-04 | Aceitar cria o título a pagar com valor e vencimento do boleto | must `[V0]` | `US-FIN-078` | `DdaContasPagarSugeridasTest` | ⬜ |
| UC-DDA-05 | Outra empresa não decide a sugestão | must `[T0]` | `US-FIN-078` | `DdaContasPagarSugeridasTest` | ⬜ |
| UC-DDA-06 | Descartar encerra sem título | must | `US-FIN-078` | `DdaContasPagarSugeridasTest` | ⬜ |
| UC-DDA-07 | Sync falha visível sem flag ou sem fonte | must | `US-FIN-078` | `DdaContasPagarSugeridasTest` | ⬜ |
| UC-FJV-01 | D2 desligada: venda a prazo recebida termina com título cancelado | must `[V0]` | `CU-FIN-08` + ADR 0482 D2 | `JornadaVendaRecebimentoContratoTest` | 🧪 |
| UC-FJV-02 | D2 ligada: venda a prazo recebida termina com título quitado | must `[V0]` | `CU-FIN-08` + ADR 0482 D2 | `JornadaVendaRecebimentoContratoTest` | 🧪 |
| UC-FJV-03 | Pagamento parcial deixa o título parcial com o aberto certo | must `[V0]` | `CU-FIN-08` + `US-FIN-003` | `JornadaVendaRecebimentoContratoTest` | 🧪 |
| UC-FJV-04 | Venda gravada já com uma parte paga: o pago da hora vira baixa | must `[V0]` | `CU-FIN-08` + `US-FIN-003` | `JornadaVendaRecebimentoContratoTest` | 🧪 |
| UC-FJV-05 | Pagamento que não cabe no aberto não é baixado por cima | must `[V0]` | `CU-FIN-08` + `US-FIN-003` | `JornadaVendaRecebimentoContratoTest` | 🧪 |
| UC-FJV-06 | Comando regulariza as vendas antigas com pagamento sem baixa | must `[V0]` | `CU-FIN-08` + `US-FIN-003` | `JornadaVendaRecebimentoContratoTest` | 🧪 |
| UC-FDC-01 | A sobra de centavos de venda paga vira desconto concedido | must `[V0]` | `CU-FIN-08` + `US-FIN-003` | `BaixaPorDescontoTest` | 🧪 |
| UC-FDC-02 | Desconto concedido não é dinheiro recebido | must `[V0]` | `CU-FIN-08` + `US-FIN-003` | `BaixaPorDescontoTest` | 🧪 |
| UC-FDC-03 | Desconto concedido aparece na DRE como dedução | must `[V0]` | `CU-FIN-08` + `US-FIN-003` | `BaixaPorDescontoTest` | 🧪 |
| UC-FDC-04 | O comando de desconto recusa sem empresa ou sem vendas | must `[V0]` | `CU-FIN-08` + `US-FIN-003` | `BaixaPorDescontoTest` | 🧪 |
| UC-FCAN-01 | Título sem pagamento cancela | must | `CU-FIN-07` + `US-FIN-031` | `CancelarTituloComBaixaContratoTest` | 🧪 |
| UC-FCAN-02 | Título com pagamento ativo não cancela | must `[V0]` | `CU-FIN-07` + `US-FIN-031` · decisão [W] 2026-12-10 | `CancelarTituloComBaixaContratoTest` | 🧪 |
| UC-FCAN-03 | Pagamento estornado libera o cancelamento | must | `CU-FIN-07` + `US-FIN-031` | `CancelarTituloComBaixaContratoTest` | 🧪 |
| UC-FCAN-04 | Lote misto cancela só os livres e diz quantos pulou e por quê | must `[V0]` | `CU-FIN-07` + `US-FIN-031` | `CancelarTituloComBaixaContratoTest` | 🧪 |
| UC-FCAN-05 | Na tela, Cancelar desabilitado com a explicação | must | `US-FIN-031` · decisão [W] 2026-12-10 | `financeiro-cancelar-com-pagamento.test.tsx` | 🧪 |
| UC-FCAN-06 | A trava lê só a empresa do usuário | must `[T0]` | `CU-FIN-07` + ADR 0093 | `CancelarTituloComBaixaContratoTest` | 🧪 |

> ⚠️ Os ids legados `UC-F0N` **não casam** com a régua estrita do `requisitos-status.mjs`
> (`UC-[A-Z0-9]{2,10}-\d{2,3}` exige o 2º hífen). Por isso esta tabela os cita **nominalmente**
> e a linha `> **Âncora:**` acima é o que liga os CU — renomeá-los exigiria editar
> `tests/Feature/TravaSegunda/RetencaoLoopE2ETest.php`, fora da área deste chip.

---

## Contrato do pagamento pelo banco (US-FIN-079)

> Derivam da **US-FIN-079** (`memory/requisitos/Financeiro/SPEC.md`): saída de dinheiro, então nunca
> automático — cada pedido exige o valor confirmado pelo usuário, e a baixa só vem da confirmação do
> banco. Banco simulado nos testes (o adaptador do Inter usa HTTP simulado). O botão na gaveta do título a pagar entra na próxima onda, só com
> a flag e a permissão `financeiro.contas_pagar.pagar_banco`.
> **Lane:** `PHP / Pest (Financeiro · MySQL)` (roda a árvore do módulo menos a quarentena). **Veredito:** ⬜ até o primeiro run do CI — quem dá é a lane (G-7).

## UC-PAGBAN-01 · Desligado, nada vai ao banco `[must]`
- **Persona:** Wagner [W] — pagamento pelo banco só existe quando ele ligar a flag.
- **Aceite:** Dado FINANCEIRO_PAGAMENTO_BANCO_ENABLED desligado · Quando o usuário pede o pagamento de um título · Então é recusado e o banco não é chamado.
- **Teste:** `Modules/Financeiro/Tests/Feature/PagamentoBancoContratoTest.php`, it("UC-PAGBAN-01 · …").
- **Regressão que defende:** dinheiro saindo da conta antes de a integração ser liberada.
- **Status: ⬜** — não verificado: teste escrito, ainda sem run do CI.

## UC-PAGBAN-02 · Valor confirmado diferente do aberto não envia `[V0]` `[must]`
- **Persona:** Eliana [E] — aprova cada pagamento conferindo o valor; um centavo errado não pode passar.
- **Aceite:** Dado título a pagar com aberto de 1234.56 · Quando o valor confirmado é 1234.55, 1234,56, 1234.5 ou 1234.560 · Então nada é enviado ao banco e nenhum pedido é gravado.
- **Teste:** `Modules/Financeiro/Tests/Feature/PagamentoBancoContratoTest.php`, it("UC-PAGBAN-02 · …").
- **Regressão que defende:** pagamento sem aprovação explícita ou com valor diferente do título.
- **Status: ⬜** — não verificado: teste escrito, ainda sem run do CI.

## UC-PAGBAN-03 · Pedir não baixa; a trilha guarda quem, quanto e para onde `[V0]` `[must]`
- **Persona:** Eliana [E] — precisa provar depois quem pagou, quanto e para onde.
- **Aceite:** Dado título a pagar aberto · Quando o pedido vai ao banco · Então fin_pagamentos_banco guarda solicitante, valor, destino normalizado e código do banco, e o título segue aberto, sem baixa.
- **Teste:** `Modules/Financeiro/Tests/Feature/PagamentoBancoContratoTest.php`, it("UC-PAGBAN-03 · …").
- **Regressão que defende:** título quitado antes de o banco pagar, e saída de dinheiro sem trilha.
- **Status: ⬜** — não verificado: teste escrito, ainda sem run do CI.

## UC-PAGBAN-04 · Um pedido em aberto por título `[V0]` `[must]`
- **Persona:** Eliana [E] — clicou duas vezes ou outra pessoa pediu ao mesmo tempo.
- **Aceite:** Dado um pedido do título aguardando o banco · Quando alguém pede de novo · Então é recusado e o banco recebeu um envio só.
- **Teste:** `Modules/Financeiro/Tests/Feature/PagamentoBancoContratoTest.php`, it("UC-PAGBAN-04 · …").
- **Regressão que defende:** o mesmo boleto pago duas vezes.
- **Status: ⬜** — não verificado: teste escrito, ainda sem run do CI.

## UC-PAGBAN-05 · Banco confirma → baixa uma vez e quita `[V0]` `[must]`
- **Persona:** Eliana [E] — quer o título quitado sozinho quando o banco confirma, sem baixa manual.
- **Aceite:** Dado pedido aguardando o banco · Quando a consulta devolve pago, duas vezes · Então existe UMA baixa de 1234.56 com o meio do pedido e a mesma chave de idempotência, e o título fica quitado com aberto 0.00.
- **Teste:** `Modules/Financeiro/Tests/Feature/PagamentoBancoContratoTest.php`, it("UC-PAGBAN-05 · …").
- **Regressão que defende:** baixa em dobro ou com valor diferente do que saiu da conta.
- **Status: ⬜** — não verificado: teste escrito, ainda sem run do CI.

## UC-PAGBAN-06 · Banco recusa → sem baixa, pode pedir de novo `[must]`
- **Persona:** Eliana [E] — o banco recusou (saldo, boleto vencido); ela vai tentar de novo.
- **Aceite:** Dado título a pagar aberto · Quando o banco recusa o pedido · Então não há baixa, o título segue aberto e um novo pedido é aceito.
- **Teste:** `Modules/Financeiro/Tests/Feature/PagamentoBancoContratoTest.php`, it("UC-PAGBAN-06 · …").
- **Regressão que defende:** título dado como pago sem débito, ou travado para nova tentativa.
- **Status: ⬜** — não verificado: teste escrito, ainda sem run do CI.

## UC-PAGBAN-07 · Título quitado por outro caminho não recebe 2ª baixa `[V0]` `[must]`
- **Persona:** Eliana [E] — alguém deu baixa manual enquanto o banco processava.
- **Aceite:** Dado pedido aguardando e o título quitado à mão no meio · Quando o banco confirma · Então nenhuma baixa nova; o pedido fica pago com o motivo conferir duplicidade.
- **Teste:** `Modules/Financeiro/Tests/Feature/PagamentoBancoContratoTest.php`, it("UC-PAGBAN-07 · …").
- **Regressão que defende:** segunda baixa no mesmo título, inflando o pago do mês.
- **Status: ⬜** — não verificado: teste escrito, ainda sem run do CI.

## UC-PAGBAN-08 · Outra empresa não paga o título nem usa a conta de outra `[T0]` `[must]`
- **Persona:** Qualquer usuário — invariante de plataforma (ADR 0093).
- **Aceite:** Dado título e conta da empresa 98 · Quando a empresa 99 tenta pagar o título de 98, ou debitar a conta de 98; e quando alguém tenta pagar um título a receber · Então tudo é recusado e o banco não é chamado.
- **Teste:** `Modules/Financeiro/Tests/Feature/PagamentoBancoContratoTest.php`, it("UC-PAGBAN-08 · …").
- **Regressão que defende:** uma empresa pagando com a conta de outra, ou dinheiro saindo para título a receber.
- **Status: ⬜** — não verificado: teste escrito, ainda sem run do CI.

## UC-PAGBAN-09 · Envio ao Inter nunca devolve pago `[V0]` `[must]`
- **Persona:** Eliana [E] — só quer ver pago o que o banco de fato debitou.
- **Aceite:** Dado o Inter respondendo realizado logo no envio do boleto · Quando o pedido é enviado · Então o status fica aguardando o banco; a chave de idempotência vai no cabeçalho x-id-idempotente e o valor sai em 2 casas (1234.56).
- **Teste:** `Modules/Financeiro/Tests/Feature/InterPagadorBancoTest.php`, it("UC-PAGBAN-09 · …").
- **Regressão que defende:** título quitado na hora do envio, antes da confirmação, e reenvio que o banco não reconhece como o mesmo pedido.
- **Status: ⬜** — não verificado: teste escrito, ainda sem run do CI.

## UC-PAGBAN-10 · Só status conhecido de débito vira pago `[V0]` `[must]`
- **Persona:** Eliana [E] — o banco devolve status que o sistema não conhece; ela não pode ver isso como pago.
- **Aceite:** Dado consultas do Pix que devolvem EM_PROCESSAMENTO, PAGO e REJEITADO, e uma conta sem credencial Inter ativa · Quando o sistema consulta ou tenta enviar · Então desconhecido fica aguardando, PAGO vira pago, REJEITADO vira recusado, e a conta sem credencial não chama o banco.
- **Teste:** `Modules/Financeiro/Tests/Feature/InterPagadorBancoTest.php`, it("UC-PAGBAN-10 · …").
- **Regressão que defende:** status novo do banco lido como pago, ou chamada ao banco com conta não habilitada.
- **Status: ⬜** — não verificado: teste escrito, ainda sem run do CI.

## UC-PAGBAN-11 · Sync só consulta, e só com a flag `[must]`
- **Persona:** Wagner [W] — a rotina agendada não pode mover dinheiro, só confirmar.
- **Aceite:** Dado um pedido aguardando o banco · Quando roda financeiro:pagamentos-banco-sync com a flag desligada e depois ligada · Então desligada não toca nada; ligada, baixa o confirmado e o banco recebeu um envio só (o do usuário).
- **Teste:** `Modules/Financeiro/Tests/Feature/PagamentoBancoContratoTest.php`, it("UC-PAGBAN-11 · …").
- **Regressão que defende:** rotina agendada enviando pagamento sozinha, ou deixando título pago sem baixa.
- **Status: ⬜** — não verificado: teste escrito, ainda sem run do CI.

---

## Contrato da BAIXA (SDD §6.1 · onda `sdd-from-source` 2026-07-27)

> Estes 4 UC derivam do **SDD `§6.1 CU-FIN-02..05`** (`memory/requisitos/Financeiro/SDD-tela-financeiro-v1.0.md`),
> que por sua vez deriva de `US-FIN-003` + charter v12 + a decisão [W] 2026-06-04 (*"baixa parcial
> vira SPLIT"*) — **não** da leitura do `.tsx` nem do corpo do teste.
>
> ⚠️ **Todos são `[V0]`/`[T0]`** (REGRA MESTRE valor · multi-tenant). O assert é da **invariante de
> conservação**, não do nome do campo: `Σ(filhos.valor_total) + pai.valor_aberto == valor original`.
> Um assert em `status == 'parcial'` — o que o contrato antigo pedia — **já estaria falso hoje**.
>
> **Lane:** `PHP / Pest (Financeiro · MySQL)` — **required** (consta em
> `governance/required-checks-baseline.json`): reprovar aqui **bloqueia merge**.
> **Veredito:** 🧪 em todos — o trio nasce neste PR e quem dá o veredito é a lane, não esta leitura (G-7).

## UC-FUNI-01 · Baixa parcial faz SPLIT e conserva o valor `[V0]` `[must]`
- **Persona:** Eliana [E] — recebeu metade hoje; o que falta tem que continuar cobrável, ao centavo.
- **Aceite:** Dado título aberto de R$ V · Quando entra baixa de R$ B < V · Então nasce um título **FILHO** quitado de B (`titulo_pai_id` = pai), o **pai reduz** para `V − B` e **segue aberto**; e o valor fecha por **DOIS caminhos independentes**: (a) `Σ(filhos.valor_total) + pai.valor_aberto == V` e (b) `Σ(fin_titulo_baixas.valor_baixa) == B`. Não existe mais `status='parcial'`.
- **Teste:** `BaixaConservacaoValorContratoTest` ("UC-FUNI-01 · baixa parcial conserva o valor no split") — MySQL real, com **pré-condição anti-vácuo** (`cvExigeQueTenhaBaixado`: sem linha de baixa gravada o caso FALHA em vez de passar no vácuo).
- **Regressão que defende:** baixa parcial que "some" com centavo no arredondamento do split, ou split que duplica o valor (pai não reduz).
- **Status: 🧪**

## UC-FUNI-02 · Baixa acima do aberto quita exatamente o aberto `[V0]` `[must]`
- **Persona:** Larissa — digitou o valor errado no balcão; o sistema não pode inventar crédito.
- **Aceite:** Dado título aberto de R$ V · Quando a baixa pedida é > V · Então o registrado é **exatamente V** (`clamp` superior), `valor_aberto = 0`, **nunca negativo**, e o excesso **não** vira título-filho de crédito.
- **Teste:** `BaixaConservacaoValorContratoTest` ("UC-FUNI-02 · baixa acima do aberto quita exatamente o aberto").
- **Regressão que defende:** excesso virando crédito fantasma ou `valor_aberto` negativo contaminando KPI/DRE.
- **Status: 🧪**

## UC-FUNI-03 · Título quitado/cancelado recusa baixa `[must]`
- **Persona:** Eliana [E] — o histórico contábil é append-only; título fechado não se reabre por baixa.
- **Aceite:** Dado título `cancelado` (idem `quitado`) · Quando chega POST de baixa · Então **nenhuma** `fin_titulo_baixas` é criada, o `status` permanece, o `valor_aberto` **não muda**, e o usuário recebe flash `error`.
- **Teste:** `BaixaConservacaoValorContratoTest` ("UC-FUNI-03 · título cancelado recusa baixa").
- **Regressão que defende:** dupla-baixa do mesmo título inflando o recebido do mês.
- **Status: 🧪**

## UC-FUNI-04 · Conta bancária de outro business é recusada `[T0]` `[must]`
- **Persona:** qualquer — é invariante de plataforma, não de usuário ([ADR 0093]).
- **Aceite:** Dado `conta_bancaria_id` que pertence a **outro** business · Quando a baixa é submetida · Então a operação é recusada **fail-closed**: zero `fin_titulo_baixas`, `valor_aberto` e `status` intactos.
- **Teste:** `BaixaConservacaoValorContratoTest` ("UC-FUNI-04 · Tier 0: conta bancária de outro business é recusada") — precisa de 2 businesses semeados (a lane semeia biz=1 + biz=2).
- **Regressão que defende:** dinheiro de um tenant caindo na conta de outro.
- **Status: 🧪**

---

## A aba vem da permissão (pedido [W] 2026-12-10)

> Contas a Pagar virou a aba **A pagar** desta tela (redirect), e a baixa própria dela saiu.
> [W]: *"não pode ter escolha para ver tudo"*, decidido **pela permissão**: ver contas a receber →
> aba A receber; ver contas a pagar → aba A pagar; **Caixa** (tudo) só para quem vê os dois. Quem
> tem o painel do Financeiro sem nenhuma das duas segue vendo tudo, como antes.
> Prova: `Modules/Financeiro/Tests/Feature/UnificadoLentePermissaoContratoTest.php` (lane Financeiro · MySQL).

## UC-FUNI-05 · Quem só vê contas a receber fica preso na aba A receber `[T0]` `[must]`
**Dado** uma pessoa com `financeiro.contas_receber.view` e sem `contas_pagar.view`, e um título de cada tipo
**Quando** ela abre a tela pedindo `?lente=pagar` (ou Caixa)
**Então** a lente volta para `receber`, a lista só traz o título a receber, os cartões de A pagar, Pago e
saldo previsto chegam zerados e as abas liberadas são só `['receber']`.
- **Status: 🧪**

## UC-FUNI-06 · Quem só vê contas a pagar não lê nem baixa título a receber `[T0]` `[must]`
**Dado** uma pessoa com `contas_pagar.view` + `contas_pagar.pagar`, sem o painel do Financeiro
**Quando** ela abre a tela, dá baixa no título a pagar, e tenta ler os comentários ou dar baixa no título a receber
**Então** a tela abre na aba A pagar, a baixa do título a pagar passa, e o título a receber devolve 403 sem
gravar baixa.
- **Status: 🧪**

## UC-FUNI-07 · Quem vê os dois tipos tem as três abas, como antes `[must]`
**Dado** uma pessoa com as duas permissões de ver
**Quando** ela abre a tela sem lente
**Então** a lente é `caixa`, a lista traz os dois tipos e as abas liberadas são Caixa, A receber e A pagar.
- **Status: 🧪**

## UC-FUNI-08 · /financeiro/contas-pagar abre a aba A pagar `[must]`
**Dado** a tela antiga de Contas a Pagar
**Quando** alguém abre `/financeiro/contas-pagar`
**Então** recebe redirect para `/financeiro/unificado?lente=pagar`.
- **Status: 🧪**

### Vindos da Contas a Receber (antes do redirect dela, [W] 2026-12-10)

> Prova: `Modules/Financeiro/Tests/Feature/UnificadoReceberContratoTest.php` (lane Financeiro · MySQL).

## UC-FUNI-09 · Título a receber com retenção da NFS-e mostra bruto, retido e líquido `[must]`
**Dado** um título a receber de 1.000,00 com retenção lançada de 150,00 na autorização da NFS-e, um sem
retenção e um com a retenção estornada
**Quando** a pessoa abre a aba A receber
**Então** o primeiro traz `retencao` = bruto 1.000,00 · retido 150,00 · líquido 850,00, e a gaveta mostra
as três linhas na seção Fiscal; os outros dois trazem `retencao` nulo e a gaveta não mostra estimativa de imposto (UC-FUNI-16).
O título não muda (só exibição, a conta é a de `RetencaoNfseTituloService::valoresDoTitulo`).
- **Status: 🧪**

## UC-FUNI-10 · Lembretes de cobrança na aba A receber, só da empresa `[T0]` `[must]`
**Dado** um lembrete da régua num título da empresa e outro num título de outra empresa
**Quando** quem vê contas a receber abre "Lembretes de cobrança" no `⋯` (recarrega só `lembretes`)
**Então** a carga normal não calcula o painel; o recarregar traz o estado da régua e o lembrete da empresa,
nunca o da outra; quem só vê contas a pagar recebe `lembretes` nulo.
- **Status: 🧪**

## UC-FUNI-11 · Gavetas de título acessíveis por teclado e leitor de tela `[must]`
**Dado** a gaveta de criar, editar, baixar ou ler boleto aberta
**Quando** a pessoa navega por teclado ou com leitor de tela, ou o servidor devolve erro num campo
**Então** o diálogo tem nome e descrição ligados; todo rótulo aponta para o seu campo; o erro aparece junto
do campo com `role="alert"` e o campo fica `aria-invalid`, ligado ao erro por `aria-describedby`; erro sem
campo na gaveta aparece num aviso; enquanto salva, o envio fica desligado e diz "Salvando…"; Esc fecha; a
baixa sem conta bancária desliga o envio e oferece o link para cadastrar; a leitura de boleto só aceita
imagem (o servidor recusa PDF). O título da baixa segue o `<h2>` "Receber/Pagar lançamento" que o coletor de
usabilidade lê.
- **Teste:** `tests/js/financeiro-unificado-gavetas.test.tsx` (componentes reais, vitest). Mordida medida em
  2026-12-10: com as quatro gavetas de antes, 8 dos 10 casos ficam vermelhos; os 2 que passam (Esc e
  "Salvando…") já funcionavam e ficam como guarda.
- **Não prova:** valor (os payloads não mudaram e são do Pest: `UnificadoStoreTest`,
  `UnificadoBaixaDialogGuardTest`, `BaixaConservacaoValorContratoTest`), leitor de tela real, render a 1280.
- **Status: 🧪**

### A gaveta só mostra o que é verdade, e dar baixa sempre confirma (usabilidade 2026-12-11)

> Prova: `tests/js/financeiro-unificado-usabilidade.test.tsx` (vitest, componentes reais + leitura da fonte do
> `Index.tsx`). Mordida medida em 2026-12-11: com os três arquivos de antes (`Index.tsx`, `FinAuditTrail.tsx`,
> `FinCommentsThread.tsx`), 9 dos 11 casos ficam vermelhos; os 2 verdes são do componente novo
> `FinBaixaLoteConfirm`, que não existia. **Não prova:** o clique no browser (UC-FUNI-12/16 leem a fonte), o
> servidor (as rotas `/audit` e `/comments` são simuladas) nem valor (o payload do lote é o mesmo; Pest
> `UnificadoBulkGuardTest`).

## UC-FUNI-12 · Espaço abre a gaveta de baixa, não baixa direto `[V0]` `[must]`
**Dado** um título em aberto selecionado na lista
**Quando** a pessoa aperta Espaço
**Então** abre a mesma gaveta de baixa do botão Recebi/Paguei (valor, conta, forma de pagamento) e nada é gravado
até ela confirmar ali. Antes o Espaço dava baixa na hora, com o valor cheio e a forma fixa.
- **Status: 🧪**

## UC-FUNI-13 · Baixa em lote pede confirmação com quantos e como grava `[V0]` `[must]`
**Dado** títulos selecionados na lista
**Quando** a pessoa clica em "Marcar pago/recebido (N)"
**Então** abre uma confirmação com quantos títulos vão ter baixa e como ela é gravada (valor que falta, data de
hoje, conta bancária padrão, forma Transferência); os já pagos ficam de fora e são contados; só "Dar baixa em N"
grava; só pagos = sem botão de confirmar. Não há seletor de forma de pagamento porque o lote do servidor não o
recebe — perguntar algo que não seria gravado seria enganar; para outra forma, conta ou valor, baixa título a título.
- **Status: 🧪**

## UC-FUNI-14 · Histórico do título vem do servidor, nunca inventado `[must]`
**Dado** a gaveta de um título aberta
**Quando** o histórico carrega (`GET /financeiro/unificado/{id}/audit`, só da empresa)
**Então** mostra quem fez, o quê e quando, com a mudança em português (Situação, Valor, Valor em aberto,
Vencimento, "Cliente alterado"); sem registro, "Nenhuma alteração registrada."; com erro, um aviso e nenhuma
lista. Campo interno não vira texto. Antes a lista era montada a partir do id da linha, com edições de valor que
não aconteceram.
- **Status: 🧪**

## UC-FUNI-15 · Comentários gravados no servidor, com o nome de quem escreveu `[must]`
**Dado** a gaveta de um título aberta
**Quando** a pessoa lê ou escreve um comentário (`GET`/`POST /financeiro/unificado/{id}/comments`)
**Então** a lista vem do servidor e o comentário novo é gravado lá com o nome de quem está logado; nada fica no
navegador; se não salvar, aparece o aviso e o texto continua no campo. Não há botão de excluir (não há rota).
- **Status: 🧪**

## UC-FUNI-16 · Gaveta sem conciliação nem imposto inventados `[must]`
**Dado** um título pago ou em aberto na gaveta
**Quando** a pessoa olha a gaveta
**Então** não aparece "Conciliado com extrato · 100% match" nem a etapa "Conciliado" (o título não traz essa
informação), e a seção Fiscal só aparece com o número da nota ou a retenção da NFS-e (UC-FUNI-09) — sem ISS,
DAS ou regime tributário fixos.
- **Status: 🧪**

### Quem me deve (2026-12-11)

> O período default é o mês corrente. O título a receber em aberto que venceu em mês anterior sumia
> da lista, do "Só atrasados", da busca e do cartão A receber — justo o devedor que a pessoa procura.

## UC-FUNI-17 · Atrasado em aberto de meses anteriores não some `[V0]` `[T0]` `[must]`
**Dado** um título a receber em aberto vencido há dois meses, um quitado da mesma data e um atrasado em
aberto de outra empresa, com o período default (mês corrente)
**Quando** a pessoa liga "Só atrasados" (ou uma faixa de atraso), ou busca por texto
**Então** o atrasado em aberto da empresa aparece, de qualquer período; o quitado antigo e o da outra
empresa não aparecem. Sem atraso nem busca, o período segue valendo e o antigo fica fora. O cartão
A receber continua sendo do período; os KPIs trazem à parte `receber_em_atraso` (valor + qtd, a receber
aberto/parcial vencido antes de hoje, de todos os períodos, só da empresa), zerado para quem não vê
contas a receber.
- **Teste:** `Modules/Financeiro/Tests/Feature/UnificadoQuemMeDeveContratoTest.php`, it("UC-FUNI-17 · …")
  (dois casos: lista e KPI; o KPI é provado pela diferença antes→depois na tela e por recomputo no banco).
- **Tela:** a dica do cartão A receber mostra "R$ X em atraso (todos os meses)" a partir de `receber_em_atraso`; sem a chave (payload antigo), cai no atraso da lista carregada.
- **Não prova:** a renderização da dica (o teste cobre o servidor).
- **Status: 🧪**

### Regras do contas a receber (vindas da tela Contas a Receber, aposentada em 2026-12-10)

> A tela `/financeiro/contas-receber` virou redirect para a aba A receber. Os casos abaixo são regra de
> negócio do título a receber (job, serviço, relatório), não da tela, e continuam provados pelos mesmos
> testes. Movidos sem mudar texto nem status; UC-CRISS-08 e UC-CRREG-08 passam a falar desta tela; saiu só
> UC-CRBX-01 (o link de lá para cá).

#### Retenção da NFS-e entra como baixa (US-FIN-072 · UC-FLX-30)

> **Âncora:** [US-FIN-072](../../../../../memory/requisitos/Financeiro/SPEC.md) e o UC-FLX-30 do
> catálogo de fluxos (estágio "NFS-e Autorizada"). **Decisão [W] 2026-10-20:** "venda parcial não
> deveria existir" — a retenção é **baixa**, não redução do título. Quando a NFS-e da venda é
> autorizada com retenção, a venda recebe um pagamento `retencao` no valor retido (ISS retido + PIS +
> COFINS + CSLL) e o título, que mantém o bruto, recebe a baixa `retencao` (sem movimento de caixa).
> ⚠️ REGRA MESTRE de valor: chave **por business, desligada por padrão**
> (`business.common_settings['financeiro_iss_retido_ajuste']`); só age na mudança de status da nota;
> a baixa vai só até o que falta pagar, a diferença fica como pendência. Para notas já autorizadas, só
> a prévia `financeiro:iss-retido-ajuste --dry-run --business=N`, que não grava. Desde 2026-10-21 a
> tela mostra Bruto · Retido · Líquido (hoje na gaveta da aba A receber, UC-FUNI-09); IR/INSS e o "aplicar" nas notas antigas seguem
> como follow-up da US.
> Prova: `Modules/Financeiro/Tests/Feature/IssRetidoAjusteTituloContratoTest.php`.
> Caso-base: venda 1.000,00 · ISS 5% retido 50,00 · PIS/COFINS/CSLL 46,50 → baixa 96,50 · aberto 903,50.

## UC-CRISS-01 · Chave desligada não lança retenção · `must`

**Dado** um business sem a chave (o padrão) e a venda V de 1.000,00 a receber **Quando** a NFS-e de V
com ISS retido é autorizada **Então** o título segue 1.000,00 em aberto, sem baixa nem pagamento de
retenção.

Status: 🧪

## UC-CRISS-02 · Chave ligada: baixa de retenção 96,50, uma vez só · `must` valor

**Dado** a chave ligada e a venda V de 1.000,00 com título aberto **Quando** a NFS-e de V é autorizada
com ISS 5% retido e PIS/COFINS/CSLL de 6,50/30,00/10,00 **Então** o título mantém 1.000,00 de total,
recebe uma baixa `retencao` de 96,50 (sem movimento de caixa) e fica com 903,50 em aberto; reprocessar
a autorização não lança outra.

Status: 🧪

## UC-CRISS-03 · Cliente paga o líquido e tudo fica pago · `must` valor

**Dado** o título de V com a baixa de retenção de 96,50 **Quando** o cliente paga 903,50 **Então** a
venda fica `paid` e o título `quitado` com 0,00 em aberto — nunca parcial.

Status: 🧪

## UC-CRISS-04 · Aberto menor que o retido: baixa até o aberto, diferença pendente · `must` valor

**Dado** a venda V já com 950,00 pagos (falta 50,00) **Quando** a NFS-e com 96,50 retidos é autorizada
**Então** a baixa de retenção é de 50,00, os 46,50 restantes ficam como pendência no registro do título,
a venda fica `paid` e o título quitado — nunca saldo negativo.

Status: 🧪

## UC-CRISS-05 · Cancelar a NFS-e estorna a baixa de retenção · `must` valor

**Dado** o título de V com a baixa de retenção de 96,50 **Quando** a NFS-e é cancelada **Então** o
pagamento de retenção sai da venda, o título ganha a baixa de estorno (−96,50, append-only), volta a
1.000,00 em aberto, a venda volta a `due` e o registro fica `estornado`.

Status: 🧪

## UC-CRISS-06 · Nota de um business não toca venda de outro · `must` Tier 0

**Dado** os businesses A (98) e B (99) com a chave ligada e uma nota de A apontando para a venda de B
**Quando** a nota de A é autorizada **Então** a venda e o título de B ficam sem pagamento e sem baixa de
retenção.

Status: 🧪

## UC-CRISS-07 · Prévia das notas já autorizadas não grava nada · `must` valor

**Dado** uma NFS-e autorizada com a chave desligada e a venda ainda com 1.000,00 em aberto **Quando**
rodo `financeiro:iss-retido-ajuste --dry-run --business=A` **Então** a saída mostra a baixa de 96,50 e o
aberto indo a 903,50 com ação `baixa`, nada é gravado, e sem `--dry-run` o comando recusa.

Status: 🧪


## UC-CRISS-08 · O serviço dá bruto, retido e líquido · `must` valor

**Dado** o título de V com a retenção de 96,50 lançada **Quando** a tela pede os valores (hoje a gaveta da aba A receber, UC-FUNI-09) **Então**
vêm Bruto 1.000,00 · Retido 96,50 · Líquido 903,50 (conta no servidor, em centavos, a partir de
`metadata.retencao_nfse.retido_total`). Sem retenção, ou com a chave desligada, Retido mostra "—" e o
Líquido é o bruto; cancelada a nota (retenção estornada), Retido volta a 0 e o Líquido a 1.000,00. Só
exibe: nada é gravado.

Status: 🧪

#### Aberto do título parcial (US-FIN-073)

> **Âncora:** SPEC US-FIN-073 (achado do PR #9638, decisão [W] 2026-10-20). O saldo que esta tela
> mostra na coluna "Em aberto" é o `valor_aberto` do título; ele não pode voltar ao bruto quando o core
> regrava o `payment_status` da venda. Prova: `Modules/Financeiro/Tests/Feature/AbertoVendaParcialContratoTest.php`.
> VALOR: regra mestre — cada número confere por dois caminhos (Σ baixas do título e
> `final_total − Σ transaction_payments`).

## UC-CRAB-01 · Venda parcial mantém o que já foi pago · `must` valor

**Dado** uma venda de 1.000,00 com um pagamento de 400,00 **Quando** o core grava `payment_status = partial`
(e qualquer re-sincronização depois, como mudar o vencimento) **Então** o título fica com 600,00 em aberto e
status "parcial", nunca de volta a 1.000,00 "aberto".

Status: 🧪

## UC-CRAB-02 · Compra parcial idem · `must` valor

**Dado** uma compra de 500,00 com 200,00 pago **Quando** o core grava `partial` **Então** o título a pagar fica
com 300,00 em aberto, status "parcial".

Status: 🧪

## UC-CRAB-03 · Relatório dos títulos já gravados é só leitura · `must`

**Dado** um título parcial gravado antes do conserto (aberto de volta no bruto) **Quando** rodo
`financeiro:resync-from-core --business=N --aberto` **Então** ele aparece com aberto atual → correto e o status
atual → correto, e nada é gravado; com `--apply` o comando recusa — corrigir os existentes é decisão [W].

Status: 🧪

## UC-CRAB-04 · Relatório não mostra título de outro business · `must` Tier 0

**Dado** um título parcial divergente no business B **Quando** rodo o relatório para o business A **Então** ele
não aparece; rodando para B, aparece.

Status: 🧪

---

#### Régua de cobrança do título vencido (US-FIN-071 · UC-FLX-29)

> **Âncora:** [US-FIN-071](../../../../../memory/requisitos/Financeiro/SPEC.md) e o UC-FLX-29 do
> catálogo de fluxos (transição "Vencido → Em cobrança": lembretes D+1, D+5 e D+15 e tarefa ao
> vendedor). Nesta entrega é o job diário por business (`ReguaCobrancaJob`, agendado via
> `financeiro:regua-cobranca`). O histórico aparece em "Lembretes de cobrança" na aba A receber (UC-FUNI-10) e a
> régua liga na aba Financeiro de `/business/settings`; WhatsApp e estado "em cobrança" no título são
> follow-up da US. Régua **desligada
> por padrão** (`business.common_settings['financeiro_regua_cobranca']`). Prova:
> `Modules/Financeiro/Tests/Feature/ReguaCobrancaContratoTest.php`. Não mexe em valor de título.

## UC-CRREG-01 · Lembrete em D+1, D+5 e D+15, não em D+2 · `must`

**Dado** régua ligada com os dias padrão e hoje = 20/03, quatro títulos a receber em aberto vencidos
em 19/03 (D+1), 18/03 (D+2), 15/03 (D+5) e 05/03 (D+15), cada um com cliente que tem e-mail
**Quando** o job do dia roda **Então** saem 3 e-mails e ficam 3 lembretes `enviado` (etapas 1, 5 e
15); o título de D+2 não recebe nada.

Status: 🧪

## UC-CRREG-02 · Rodar duas vezes no mesmo dia não duplica · `must`

**Dado** um título vencido há 5 dias **Quando** o job roda duas vezes no mesmo dia **Então** existe
1 lembrete para a etapa 5 e sai 1 e-mail só.

Status: 🧪

## UC-CRREG-03 · Opt-out de e-mail não recebe, e o motivo fica registrado · `must` LGPD

**Dado** um título vencido há 1 dia cujo cliente tem `email_consent = false` **Quando** o job roda
**Então** nenhum e-mail sai e o lembrete da etapa 1 fica `nao_enviado` com motivo `opt_out_email`.

Status: 🧪

## UC-CRREG-04 · Última etapa vira tarefa para o vendedor · `must`

**Dado** dois títulos vencidos há 15 dias — um de venda com vendedor comissionado V, outro manual — e
um vencido há 5 dias **Quando** o job roda **Então** o da venda gera tarefa no CRM (pelo contrato
`AgendaDeTarefas`) atribuída a V e ligada à venda, o manual gera tarefa para o dono do business, e o de 5 dias não gera tarefa.

Status: 🧪

## UC-CRREG-05 · Régua desligada não faz nada · `must`

**Dado** um business sem a chave da régua (o padrão) e um título vencido há 1 dia **Quando** o job
roda **Então** nenhum lembrete é registrado e nenhum e-mail sai.

Status: 🧪

## UC-CRREG-06 · Um business não toca títulos de outro · `must` Tier 0

**Dado** os businesses A (98) e B (99) com a régua ligada, cada um com 1 título vencido há 1 dia
**Quando** roda o job de A **Então** só o título de A tem lembrete e sai 1 e-mail; o de B fica sem
nada.

Status: 🧪

## UC-CRREG-07 · Sem o módulo Crm, o lembrete sai e não há tarefa · `must`

**Dado** a agenda de tarefas (contrato `App\Contracts\Crm\AgendaDeTarefas`) não ligada e um título
vencido há 15 dias **Quando** o job roda **Então** o e-mail sai, o lembrete da etapa 15 fica `enviado`
sem tarefa e nenhuma linha nova aparece em `crm_schedules`.

Status: 🧪

## UC-CRREG-08 · "Lembretes de cobrança" mostra o que saiu e o que não saiu · `must` Tier 0

**Dado** a régua ligada em A (98) e em B (99), um título de A vencido há 1 dia com cliente que tem
e-mail, outro de A vencido há 5 dias com cliente que recusou e-mail, e um título de B vencido há 1 dia,
e o job do dia rodou nos dois **Quando** abro a aba A receber de A **Então** a carga normal não traz os
lembretes (prop `Inertia::optional`) **E quando** abro "Lembretes de cobrança" no `⋯` (reload parcial `only:
['lembretes']`) **Então** vejo a régua ligada com D+1, D+5 e D+15, o título de D+1 como `enviado`, o
de D+5 como `nao_enviado` com motivo `opt_out_email`, e nada de B. A régua liga na aba Financeiro de
`/business/settings` (UC-EMP-15). A régua chega com `dias_antes` (vazio por padrão, US-FIN-033) e cada item com
`fase` (`antes`|`apos`); o painel mostra `D-3` para aviso antes do vencimento e `D+3` para o lembrete depois.

Status: 🧪

## UC-CRREG-09 · Aviso antes do vencimento só com `dias_antes`, sem tarefa · `must`

Fonte: SPEC US-FIN-033 (avisar o cliente X dias antes do vencimento).
**Dado** régua ligada sem `dias_antes` (o padrão) e um título que vence em 3 dias **Quando** o job roda
**Então** nada é registrado. **Dado** `dias_antes = [3]`, um título que vence em 3 dias e outro em 2
**Quando** o job roda **Então** o de 3 dias recebe 1 lembrete `fase = antes`, etapa 3, `enviado`, com
assunto "vence em 3 dia(s)" e **sem** tarefa no CRM; o de 2 dias não recebe nada.

Status: 🧪

## UC-CRREG-10 · Aviso D-3 e lembrete D+3 do mesmo título convivem · `must`

Fonte: SPEC US-FIN-033 (idempotência por título, tipo e etapa).
**Dado** `dias = [3]` e `dias_antes = [3]` e um título que vence em 3 dias **Quando** o job roda hoje e
de novo (duas vezes) 6 dias depois **Então** o título tem 2 lembretes — `antes:3` e `apos:3` — e saem 2
e-mails: rodar duas vezes no mesmo dia não duplica.

Status: 🧪

## UC-CRREG-11 · A mensagem leva o meio de pagar da cobrança aberta · `must` Tier 0

Fonte: lacuna P0 "régua com link de pagamento" (levantamento 2026-10-25) + SPEC US-FIN-033.
**Dado** um título com cobrança `emitida` dele (`origem_type = fin_titulo`) com Pix copia e cola, outro cuja única
cobrança está `paga` (e uma cobrança de OUTRO business aponta para o mesmo id), e um título de venda cuja venda tem
cobrança `vencida` com linha digitável **Quando** o job roda **Então** o primeiro e-mail traz o Pix copia e cola, o
segundo não traz meio de pagar nenhum, e o terceiro traz a linha digitável da cobrança da venda.

Status: 🧪

## UC-CRREG-12 · WhatsApp da régua desligado por padrão: só o e-mail sai · `must`

Fonte: SPEC US-FIN-033 (falta o WhatsApp) + US-RB-059 (pedido [W] 2026-12-11).
> Prova: `Modules/Financeiro/Tests/Feature/ReguaCobrancaWhatsappContratoTest.php` (lane Financeiro · MySQL).
**Dado** a régua ligada sem marcar "Também por WhatsApp" e um cliente que prefere WhatsApp **Quando** o job roda
**Então** só o e-mail sai e o lembrete tem uma linha, `email`: empresa com a régua já ligada não passa a mandar
WhatsApp por efeito de deploy.

Status: 🧪

## UC-CRREG-13 · Ligado e cliente sem preferência: e-mail e WhatsApp, um registro por canal · `must`

**Dado** "Também por WhatsApp" ligado e um cliente sem `canal_cobranca` **Quando** o job roda duas vezes no dia
**Então** o lembrete tem uma linha `email` e uma `whatsapp`, as duas `enviado`, e saem um e-mail e um WhatsApp só.
O WhatsApp vai pelo canal marcado "atende cobrança" (`AvisaClienteCobrancaWhatsapp`, evento `billing`).

Status: 🧪

## UC-CRREG-14 · Cliente que prefere e-mail não recebe WhatsApp · `must`

**Dado** WhatsApp ligado e cliente com `canal_cobranca = email` **Quando** o job roda **Então** só a linha `email`.

Status: 🧪

## UC-CRREG-15 · Quem prefere WhatsApp recebe por ele; se não sair, recebe o e-mail · `must`

Fonte: US-RB-061 (fallback de canal).
**Dado** WhatsApp ligado e cliente com `canal_cobranca = whatsapp` **Quando** o WhatsApp sai **Então** só a linha
`whatsapp`, sem e-mail **E quando** o WhatsApp não sai (ex.: `sem_celular`) **Então** a linha `whatsapp` fica
`nao_enviado` com o motivo e o e-mail sai, registrado com motivo `fallback_whatsapp`.

Status: 🧪

## UC-CRREG-16 · WhatsApp da régua só avisa clientes da própria empresa · `must` Tier 0

**Dado** WhatsApp ligado em A (98) e desligado em B (99), um título de A e um de B vencidos há 15 dias (última etapa)
**Quando** o job roda nas duas **Então** o WhatsApp só é chamado com a empresa A e o cliente de A, B recebe só e-mail,
e o título de A tem uma tarefa só (com o Crm ligado), não uma por canal.

Status: 🧪

## UC-CRREG-17 · Régua de atraso por etapas: D-3, D+1, D+7, D+15 ligar, D+30 caso do dono · `must`

Fonte: pedido [W] 2026-12-21 (régua de atraso de mensalidade) sobre US-FIN-071/US-FIN-033.
> Prova: `Modules/Financeiro/Tests/Feature/ReguaAtrasoEtapasContratoTest.php` (lane Financeiro · MySQL).
**Dado** a régua ligada com etapas declaradas em `common_settings.financeiro_regua_etapas` (D-3 WhatsApp+e-mail,
D+1 só WhatsApp, D+7 os dois com o texto que oferece conversar com o financeiro, D+15 `tarefa_ligar` para uma pessoa,
D+30 `caso_dono`) e um título em aberto **Quando** o job roda duas vezes por dia, de D-10 a D+35 **Então** saem 3
WhatsApp e 2 e-mails, só nos dias das etapas; em D+15 nasce uma tarefa para a pessoa escolhida e em D+30 uma tarefa
"Decidir: …" para o dono, nenhuma mensagem ao cliente nelas; nada se repete. Sem etapas declaradas, a régua é a de sempre.

Status: 🧪

## UC-CRREG-18 · Pagou no meio da régua: as etapas seguintes não acontecem · `must`

**Dado** a régua por etapas e o título quitado em D+5 **Quando** o job segue rodando **Então** só ficam D-3 e D+1;
D+7, D+15 e D+30 não mandam nada nem criam tarefa.

Status: 🧪

## UC-CRREG-19 · Cliente com a regra do dono "não cobrar" fica fora da régua · `must`

**Dado** a régua por etapas e um cliente com a regra do dono "não cobrar" (Forja, contrato `ClientesSemCobranca`)
**Quando** o job roda **Então** nenhuma mensagem sai, nenhuma tarefa nasce, e cada etapa deixa uma linha `regra_dono`
`nao_enviado` com motivo `nao_cobrar`, uma vez só.

Status: 🧪

## UC-CRREG-20 · Régua por etapas de uma empresa não toca a outra · `must` Tier 0

**Dado** a mesma régua e o mesmo vencimento na 98 e na 99 **Quando** o job roda só para uma delas **Então** os títulos
da outra ficam sem nenhuma linha e o WhatsApp só é chamado com a empresa que rodou.

Status: 🧪

## UC-CRREG-21 · `financeiro:regua-medir` mostra quanto segue em aberto em D+10 e D+30 · `must`

**Dado** títulos a receber com vencimento na janela, pagos em dias conhecidos (um estornado, um cancelado, um de outra
empresa) **Quando** roda `financeiro:regua-medir {business}` **Então** a saída dá, para D+10 e D+30, o número de títulos
e o % ainda não pagos até aquele dia (baixa estornada ou por perda não conta como pago), sem gravar nada e sem valor.

Status: 🧪

## UC-CRREG-22 · A mensalidade recebe o lembrete de D-3: a fatura nasce a tempo dele · `must`

Fonte: pedido [W] 2026-12-21 (régua de atraso de mensalidade), sobre US-FIN-071 e US-RB-003.
> Prova dos três: `Modules/Financeiro/Tests/Feature/ReguaDaMensalidadeContratoTest.php` (lane Financeiro · MySQL).
**Dado** a régua ligada com etapa D-3 e uma assinatura ativa que vence dia 10 **Quando** o `rb:generate-invoices` e a
régua rodam todo dia **Então** a fatura e o título nascem no dia 7, com vencimento no dia 10, o lembrete sai no dia 7, e
o ciclo tem uma fatura só.

Status: 🧪

## UC-CRREG-23 · Sem régua, a fatura sai no próprio vencimento, como sempre · `must` Tier 0

**Dado** a régua ligada na 98 e desligada na 99 **Quando** o gerador roda na 99 **Então** a fatura dela só sai no dia do
vencimento. Régua só com etapas depois do vencimento também não adianta nada, e a antecedência tem teto de 10 dias.

Status: 🧪

## UC-CRREG-24 · O lembrete da mensalidade leva o Pix ou o boleto da fatura · `must`

**Dado** a fatura da mensalidade com uma cobrança aberta, uma paga e uma de outra empresa com o mesmo número de fatura
**Quando** o lembrete sai **Então** a mensagem leva só o Pix da cobrança aberta da própria empresa.

Status: 🧪

## UC-CRREG-25 · Com boleto por arquivo, o lembrete espera o retorno do dia · `must` · `💰`

**Dado** a conta que troca arquivo com o banco, uma mensalidade paga e uma em aberto, e o retorno de hoje ainda não lido
**Quando** a régua roda **Então** nada sai, e o lembrete fica com o motivo "Esperando o retorno do banco de hoje"; o arquivo gravado ontem não serve.
**Quando** o retorno de hoje é lido e a régua roda de novo **Então** só quem deve recebe, uma vez.

Status: 🧪

## UC-CRREG-26 · A mensagem da mensalidade não sai sem linha digitável · `must`

**Dado** a empresa que cobra a mensalidade por boleto, com uma fatura sem boleto e outra com o boleto ainda no banco
**Quando** a régua roda **Então** nenhuma mensagem sai, e o motivo é "Boleto ainda sem linha digitável".
**Quando** o retorno do banco é lido entre 9h e 20h, com a régua ligada **Então** a régua roda de novo 10 minutos depois e a mensagem sai com a linha.

Status: 🧪

---

## Rastro da baixa automática (US-FIN-086, 2026-12-09)

> Prova: `Modules/Financeiro/Tests/Feature/BaixaRastroCobrancaContratoTest.php` (lane Financeiro · MySQL).

## UC-FBT-05 · A baixa automática guarda a cobrança que pagou `[V0]` `[must]`
**Dado** um título de 150,00 pago por boleto, ou uma cobrança avulsa paga na empresa dona **Quando** o banco avisa
**Então** a baixa de 150,00 grava o `cobranca_id`, e o log de atividade da baixa também. Baixa manual fica sem cobrança.

Status: 🧪

---

## Contrato do DDA (US-FIN-078)

> Derivam da **US-FIN-078** (`memory/requisitos/Financeiro/SPEC.md`): boleto emitido contra o CNPJ
> da empresa vira conta a pagar **sugerida**; título só nasce quando o usuário aceita. Backend nesta
> onda; a lista de sugestões nesta tela entra na próxima, só com `FINANCEIRO_DDA_ENABLED`.
> **Lane:** `PHP / Pest (Financeiro · MySQL)` (roda a árvore do módulo menos a quarentena). **Veredito:** ⬜ até o primeiro run do CI — quem dá é a lane (G-7).

## UC-DDA-01 · Fornecedor casado pelo CNPJ da própria empresa `[T0]` `[must]`
- **Persona:** Eliana [E] — cuida do contas a pagar; quer o boleto já com o fornecedor certo, sem procurar cadastro.
- **Aceite:** Dado um fornecedor da própria empresa com CNPJ formatado e outro de outra empresa com o mesmo CNPJ · Quando chega o boleto DDA desse CNPJ · Então a sugestão aponta o fornecedor da própria empresa; sem cadastro, fica sem fornecedor.
- **Teste:** `Modules/Financeiro/Tests/Feature/DdaContasPagarSugeridasTest.php`, it("UC-DDA-01 · …").
- **Regressão que defende:** boleto casado com fornecedor de outra empresa (vazamento entre tenants) ou casamento que falha por causa da pontuação do CNPJ.
- **Status: ⬜** — não verificado: teste escrito, ainda sem run do CI.

## UC-DDA-02 · Mesmo boleto vira uma sugestão só `[must]`
- **Persona:** Eliana [E] — o banco reenvia o mesmo boleto; ela não pode ver a conta duas vezes.
- **Aceite:** Dado o mesmo código de barras entregue duas vezes, com e sem pontuação · Quando a fonte registra os dois · Então existe uma sugestão só.
- **Teste:** `Modules/Financeiro/Tests/Feature/DdaContasPagarSugeridasTest.php`, it("UC-DDA-02 · …").
- **Regressão que defende:** conta a pagar duplicada e pagamento em dobro.
- **Status: ⬜** — não verificado: teste escrito, ainda sem run do CI.

## UC-DDA-03 · Sugestão não cria conta a pagar `[V0]` `[must]`
- **Persona:** Eliana [E] — decide o que entra no contas a pagar; o banco não decide por ela.
- **Aceite:** Dado um boleto DDA recebido · Quando ele é registrado como sugestão · Então o número de títulos da empresa não muda.
- **Teste:** `Modules/Financeiro/Tests/Feature/DdaContasPagarSugeridasTest.php`, it("UC-DDA-03 · …").
- **Regressão que defende:** boleto de terceiro (golpe ou engano) virando conta a pagar sem ninguém ver.
- **Status: ⬜** — não verificado: teste escrito, ainda sem run do CI.

## UC-DDA-04 · Aceitar cria o título a pagar do boleto `[V0]` `[must]`
- **Persona:** Eliana [E] — aceita o boleto e quer a conta com o valor e o vencimento certos, ao centavo.
- **Aceite:** Dado sugestão de 1234,56 com vencimento em 10/04 · Quando ela aceita · Então nasce título a pagar aberto com valor_total = valor_aberto = 1234.56, o vencimento e o fornecedor do boleto; a sugestão fica aceita e ligada a ele; aceitar de novo é recusado.
- **Teste:** `Modules/Financeiro/Tests/Feature/DdaContasPagarSugeridasTest.php`, it("UC-DDA-04 · …").
- **Regressão que defende:** valor ou vencimento divergente do boleto, ou dois títulos para a mesma sugestão.
- **Status: ⬜** — não verificado: teste escrito, ainda sem run do CI.

## UC-DDA-05 · Outra empresa não decide a sugestão `[T0]` `[must]`
- **Persona:** Qualquer usuário — invariante de plataforma (ADR 0093).
- **Aceite:** Dado uma sugestão da empresa 98 · Quando a empresa 99 tenta aceitar ou descartar · Então é recusado e a sugestão segue sugerida.
- **Teste:** `Modules/Financeiro/Tests/Feature/DdaContasPagarSugeridasTest.php`, it("UC-DDA-05 · …").
- **Regressão que defende:** uma empresa criando ou apagando conta a pagar de outra.
- **Status: ⬜** — não verificado: teste escrito, ainda sem run do CI.

## UC-DDA-06 · Descartar encerra sem título `[must]`
- **Persona:** Eliana [E] — o boleto não é da empresa; ela quer tirá-lo da fila.
- **Aceite:** Dado uma sugestão em aberto · Quando ela descarta · Então a sugestão fica descartada e nenhum título é criado.
- **Teste:** `Modules/Financeiro/Tests/Feature/DdaContasPagarSugeridasTest.php`, it("UC-DDA-06 · …").
- **Regressão que defende:** descarte que cria título ou que deixa a sugestão voltando.
- **Status: ⬜** — não verificado: teste escrito, ainda sem run do CI.

## UC-DDA-07 · Sync falha visível sem flag ou sem fonte `[must]`
- **Persona:** Wagner [W] — liga a rotina e precisa saber se ela de fato trouxe boletos.
- **Aceite:** Dado FINANCEIRO_DDA_ENABLED desligado, ou ligado sem fonte registrada · Quando roda financeiro:dda-sync · Então o comando sai com erro; com uma fonte registrada, grava a sugestão e sai com sucesso.
- **Teste:** `Modules/Financeiro/Tests/Feature/DdaContasPagarSugeridasTest.php`, it("UC-DDA-07 · …").
- **Regressão que defende:** rotina verde que não leu nada, parecendo que não havia boletos.
- **Status: ⬜** — não verificado: teste escrito, ainda sem run do CI.

---

## Contrato da bonificação (Pedido P-154)

> **Âncora:** Pedido P-154 (Sabor Brasil, `Sells/Create.casos.md`): a venda bonificada sai com nota de
> bonificação e baixa estoque, e não é cobrada. Contrato entre as partes: `transactions.sub_type = 'bonificacao'`.
> Nesta tela isso se vê pela ausência: a bonificação não aparece como título a receber.
> Prova: `Modules/Financeiro/Tests/Feature/BonificacaoSemTituloContratoTest.php`. VALOR: regra mestre —
> cada caso confere por dois caminhos (títulos da venda e total a receber do business, antes e depois).

## UC-FBON-01 · Bonificação não vira título a receber `[V0]` `[must]`
**Dado** uma venda bonificada de 1.000,00 e uma venda comum de 1.000,00 **Quando** as duas são gravadas
**Então** só a comum vira título a receber de 1.000,00, e o total a receber sobe 1.000,00, não 2.000,00.

Status: 🧪

## UC-FBON-02 · Venda que vira bonificação tem o título cancelado `[V0]` `[must]`
**Dado** uma venda de 640,00 com título aberto **Quando** ela passa a ser bonificação **Então** o mesmo título
fica cancelado (não é apagado) e sai do total a receber. Título que já recebeu baixa fica como está.

Status: 🧪

## UC-FBON-03 · Pagamento numa bonificação não gera baixa `[V0]` `[must]`
**Dado** uma bonificação de 300,00 **Quando** alguém lança um pagamento nela **Então** não nasce baixa, não
entra nada no caixa e continua sem título.

Status: 🧪

## UC-FBON-04 · Compra e venda de reparo seguem como antes `[must]`
**Dado** uma compra de 500,00 e uma venda de reparo de 250,00 **Quando** são gravadas **Então** nascem o título
a pagar de 500,00 e o título a receber de 250,00, como sempre.

Status: 🧪

## UC-FBON-05 · Bonificação de uma empresa não mexe no título de outra `[T0]` `[must]`
**Dado** uma venda de 410,00 com título aberto em outra empresa **Quando** uma venda desta empresa vira
bonificação **Então** só o título desta é cancelado; o da outra segue aberto, com o mesmo total a receber.

Status: 🧪

---

## De qual banco sai o boleto do título (US-FIN-087, 2026-12-09)

> **Âncora:** levantamento bb_api (#12130) × Financeiro: o "Gerar boleto" e a reemissão só aceitavam conta do
> Banco Inter (077). A conta que emite sai de `ContaBancaria::paraBoleto()`, o driver da credencial dela.
> Prova: `Modules/Financeiro/Tests/Feature/ContaParaBoletoContratoTest.php` (lane Financeiro · MySQL).

## UC-FBT-01 · O boleto sai da conta com credencial, em qualquer banco `[must]`
**Dado** uma empresa com conta Caixa sem credencial e conta BB com credencial `bb_api` **Quando** gera o boleto do título
**Então** sai pela conta BB, sem exigir Inter. Com duas contas com credencial, sai a de menor id (regra estável).

Status: 🧪

## UC-FBT-02 · Sem credencial ligada, a emissão avisa `[must]`
**Dado** contas ativas para boleto sem credencial **Quando** gera o boleto **Então** a 1ª conta é escolhida e a emissão
devolve "credencial do banco não configurada", sem emitir.

Status: 🧪

## UC-FBT-03 · Conta de outra empresa nunca é escolhida `[T0]` `[must]`
**Dado** só a empresa 99 com conta e credencial **Quando** a 98 gera o boleto **Então** nenhuma conta é escolhida.

Status: 🧪

---

## Boleto pago no banco baixa o título migrado (Sabor Brasil, 2026-11-04)

> **Âncora:** pedido [F] 2026-11-04 — *"o Ricardo esquece de baixar alguns boletos; o financeiro não pode
> ficar desorganizado"*. O título veio do Delphi com o nosso número (`metadata.boleto_nosso_numero` e
> `boleto_banco`, `import-financeiro.py`); o recebimento vem do Inter
> (`paymentgateway:inter-importar-recebimentos`). Casar = mesmo nosso número (ou código Delphi), mesmo banco
> e mesmo valor nominal; sem isso, mesmo pagador + vencimento + valor. VALOR: regra mestre — recebido =
> valor_baixa + juros − desconto, conferido à mão e pela soma gravada.
> Prova: `Modules/PaymentGateway/Tests/Feature/BaixaBoletoMigradoContratoTest.php` (lane PaymentGateway · MySQL).

## UC-FBOL-01 · Boleto pago no valor certo quita o título migrado, sem criar outro `[V0]` `[must]`
**Dado** um título migrado de 100,00 com nosso número 0052 do Inter **Quando** o Inter informa o boleto 52 pago
com 100,00 **Então** o mesmo título fica quitado com uma baixa de 100,00 na conta do Inter e nenhum título novo nasce.

Status: 🧪

## UC-FBOL-02 · Pago com juros `[V0]` `[must]`
**Dado** o título de 100,00 **Quando** o cliente pagou 103,50 **Então** a baixa é 100,00 de principal + 3,50 de juros.

Status: 🧪

## UC-FBOL-03 · Desconto até 10% baixa; acima disso vai para conferência `[V0]` `[must]`
**Dado** dois títulos de 100,00 **Quando** um foi pago com 95,00 e o outro com 85,00 **Então** o primeiro baixa com
desconto de 5,00 e o segundo fica aberto, sem baixa, na lista para conferir.

Status: 🧪

## UC-FBOL-04 · Nosso número de outro banco ou com outro valor não casa `[must]`
**Dado** o nosso número 56 do BB e o 57 do Inter de 250,00 **Quando** o Inter informa o 56 e o 57 pagos com 100,00
**Então** nenhum dos dois é baixado.

Status: 🧪

## UC-FBOL-05 · Dois títulos possíveis: ambíguo, não baixa nenhum `[must]`
**Dado** dois títulos abertos com o mesmo nosso número e valor **Quando** o recebimento chega **Então** nenhum é baixado.

Status: 🧪

## UC-FBOL-06 · Título de outra empresa não é baixado `[T0]` `[must]`
**Dado** o mesmo nosso número em outra empresa **Quando** o recebimento desta empresa chega **Então** só o título desta é baixado.

Status: 🧪

---

## Baixa por devolução (onda 4 da Devolução, 2026-12-09)

> Sem escolha financeira (API, tela antiga), o abatimento da devolução ainda é uma baixa no título da
> venda, e agora sabe de onde veio: `fin_titulo_baixas.devolucao_ocorrencia_id` + observação
> "DV-0012 · abatimento 10% banner · atraso (Comercial)". Com a escolha "abater", desde 2026-12-09
> (decisão do Luiz) a devolução não mexe na parcela: gera a parcela a pagar e o Financeiro agrupa
> (UC-FSELO-03). Só de hoje pra frente: nenhuma baixa antiga é alterada.

## UC-FSELO-01 · A baixa da devolução leva a ocorrência e o título mostra o selo `[V0]` `[must]`
- **Aceite:** Dado uma venda de 1.600,00 com o título aberto · Quando a ocorrência devolve 3 placas e abate 10% do banner (350,00) · Então o título cai para 1.250,00, a baixa tem `devolucao_ocorrencia_id` da ocorrência e a observação começa por "DV-" · E a lista do Financeiro traz no título `devolucoes` com o número, o link `/vendas/devolucoes?ver=…` e o valor abatido.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoRastroOnda4Test.php` — `UC-FSELO-01`.
- **Status: 🧪**

## UC-FSELO-02 · Baixa feita fora da devolução não ganha origem `[must]`
- **Aceite:** Dado uma baixa comum no mesmo título (recebimento no caixa) · Então ela fica sem `devolucao_ocorrencia_id` e o título sem selo · A origem só vale dentro do lote da devolução.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoRastroOnda4Test.php` — `UC-FSELO-02`.
- **Status: 🧪**

## Agrupamento de parcelas (decisão do Luiz, 2026-12-09)

> A devolução não abate a parcela original. A nota de entrada (NF-e de devolução ou comprovante não
> fiscal) gera uma parcela A PAGAR ao cliente; o Financeiro agrupa: +300,00 − 50,00 = +250,00 a
> receber. As originais não mudam de valor: cada uma recebe uma baixa de compensação (sem caixa) com
> a data de hoje, e a composição fica guardada (`fin_titulo_agrupamento_itens`). Desfazer estorna.

## UC-FSELO-03 · Parcela a pagar da devolução com selo, agrupada pelo saldo `[V0]` `[must]`
- **Aceite:** Dado uma venda de 1.600,00 com o título aberto · Quando a ocorrência de 350,00 escolhe "abater" · Então o título continua 1.600,00, sem baixa, e nasce a parcela a pagar de 350,00 com o selo "Parcela a pagar da devolução DV-…" · Quando o Financeiro agrupa as duas · Então nasce a parcela de 1.250,00 a receber, as originais ficam com aberto 0 (valor intacto) e o drawer mostra o grupo e a composição · Quando desfaz · Então voltam 1.600,00 e 350,00 e a parcela nova é cancelada · Empresa 99 não vê o grupo.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoRastroOnda4Test.php` — `UC-FSELO-03`.
- **Status: 🧪**

## UC-FAGR-01 · Agrupar pela tela: permissão, empresa e cliente `[T0]` `[must]`
- **Aceite:** Sem a permissão `financeiro.titulo.agrupar` (e sem a de baixar contas a receber, ver UC-FAGR-02) · Então 403 e nada muda · Com uma parcela de outra empresa no pedido · Então 422 e nada muda · Parcelas de clientes diferentes · Então 422 ("mesmo cliente") · Desfazer um agrupamento de outra empresa · Então 404 e o grupo segue ativo.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoRastroOnda4Test.php` — `UC-FAGR-01`.
- **Status: 🧪**

## UC-FAGR-02 · Quem dá baixa em contas a receber também agrupa `[T0]` `[must]`
> Decisão 6 do Luiz (2026-12-10): agrupar tem o mesmo risco de dar baixa a receber. A permissão
> própria segue valendo; não muda nenhum papel já cadastrado — a regra está na checagem.
- **Aceite:** Dado um usuário com `financeiro.contas_receber.baixar` e sem `financeiro.titulo.agrupar` · Quando agrupa a receber 1.600,00 com a pagar 350,00 do mesmo cliente · Então nasce a parcela de 1.250,00 a receber e ele também pode desfazer · Dado um usuário só com a visão do Financeiro · Então 403 nos dois e nada muda · Dado um usuário da empresa 99 com a baixa a receber · Quando pede as parcelas da empresa 98 · Então 422 e nada muda.
- **Teste:** `Modules/Financeiro/Tests/Feature/AgruparParcelasPermissaoContratoTest.php` — `UC-FAGR-02`.
- **Status: 🧪**

---

## Boleto gerado do título, pago no banco (US-FIN-088, 2026-12-09)

> **Âncora:** CU-FIN-09 do SDD ("boleto do título não duplica o recebível") + decisão [W] 2026-12-09,
> *"pode ligar para todos clientes"*: a baixa automática vale em qualquer empresa, não só na dona do
> SaaS nem só com link de pagamento. Escolha do banco que emite: US-FIN-087 (#12153). Rastro da baixa
> até a cobrança: US-FIN-086 (#12152). VALOR: regra mestre. Recebido = principal + juros − desconto,
> conferido à mão e pela soma gravada.
> Prova: `Modules/Financeiro/Tests/Feature/BoletoDoTituloPagoContratoTest.php` (lane Financeiro · MySQL).

## UC-FBT-04 · Boleto do título pago quita o mesmo título, em qualquer empresa `[V0]` `[must]`
**Dado** um título de 150,00 numa empresa que não é a dona, sem link de pagamento **Quando** o banco avisa o
boleto pago com 150,00 **Então** o título fica quitado com uma baixa de 150,00 na conta da credencial e nenhum título novo nasce.

Status: 🧪

## UC-FBT-06 · Aviso repetido do banco não gera segunda baixa `[V0]` `[must]`
**Dado** o boleto já baixado **Quando** o banco avisa de novo **Então** continua uma baixa só.

Status: 🧪

## UC-FBT-07 · Pago a menor baixa o que entrou `[V0]` `[must]`
**Dado** o título de 150,00 **Quando** o cliente pagou 50,00 **Então** a baixa é 50,00 e ficam 100,00 em aberto.

Status: 🧪

## UC-FBT-08 · Pago com juros `[V0]` `[must]`
**Dado** o título de 150,00 **Quando** o cliente pagou 153,50 depois do vencimento **Então** a baixa é 150,00 de
principal + 3,50 de juros, e o título quita. Antes, os 153,50 entravam inteiros como principal.

Status: 🧪

## UC-FBT-09 · Sem conta bancária, nada baixa e o aberto não muda `[V0]` `[must]`
**Dado** uma empresa sem conta ligada à credencial nem conta ativa para boleto **Quando** o banco avisa o pagamento
**Então** não sai baixa, o título segue com 150,00 em aberto e fica marcado para conferir. Antes, o aberto caía sem baixa.

Status: 🧪

## UC-FBT-10 · Cobrança de uma empresa não baixa título de outra `[T0]` `[must]`
**Dado** uma cobrança da empresa 99 apontando para um título da 98 **Quando** o aviso chega **Então** o título da 98 não muda.

Status: 🧪

## UC-FBT-11 · Título cancelado ou quitado não recebe baixa `[must]`
**Dado** um título cancelado e outro já quitado **Quando** chega o aviso de boleto pago **Então** nenhum recebe baixa.

Status: 🧪

## UC-FBT-16 · Baixar ou reimprimir o PDF do boleto do título (2ª via) `[T0]` `[must]`
Pedido [W] 2026-12-11 (*"Sim, coloque"*), depois do mesmo botão na Cobrança (UC-COB-12 em `Financeiro/Cobranca/Index.casos.md`).
**Dado** um título a receber cujo boleto foi gerado e tem PDF (do banco ou arquivo CNAB) **Quando** Eliana abre o
título **Então** vê **"PDF / 2ª via"** ao lado de "Copiar boleto", que abre o PDF em nova aba pela rota da Cobrança
(`GET /financeiro/cobranca/{id}/boleto`), quantas vezes quiser. Boleto sem PDF, PIX, ou `cobranca_id` de outra empresa
no metadata não ligam o botão. A tela recebe só o id da cobrança e `tem_pdf` — nunca a URL do banco nem o caminho do arquivo.
Só leitura. Prova: `Modules/Financeiro/Tests/Feature/BoletoPdfDosTitulosContratoTest.php` (lane Financeiro · MySQL);
o download e o 404 entre empresas são de `CobrancaBoletoPdfContratoTest`.

Status: 🧪

## UC-FBT-17 · Gerar boleto só para título de boleto; Recibo só com pagamento `[must]`
Pedido [W] 2026-12-11 (*"Sim, faça"*), depois de *"parece que está sempre visível"* sobre o botão de boleto.
**Dado** um título a receber em aberto **Quando** Eliana abre o título **Então** vê **"Gerar boleto"** só se a forma
prevista é boleto ou ainda não foi escolhida; previsto para Pix, dinheiro, cartão etc. não oferece boleto. Boleto já
emitido segue com **"Copiar boleto"** (e "PDF / 2ª via", UC-FBT-16) qualquer que seja a forma gravada. **"Recibo"**
(ícone de recibo, não de impressora) só aparece quando já entrou pagamento: quitado ou com baixa ativa.
Prova: `tests/js/financeiro-botoes-titulo.test.ts`.

Status: 🧪

---

## Boleto pago sem título aberto vira pendência (US-FIN-089, 2026-12-09)

> **Âncora:** CU-FIN-09 do SDD (o boleto do título não duplica o recebível) + o lado que ele deixava
> mudo: quando não há o que baixar, o dinheiro entrou e nada ficava gravado. A pendência fica em
> `fin_pagamentos_sem_destino`; não baixa, não cria título, não muda o aberto. Quem decide o destino
> (devolver, crédito, baixar em outro título) é o financeiro. VALOR: regra mestre.
> Prova: `Modules/Financeiro/Tests/Feature/PagamentoSemDestinoContratoTest.php` (lane Financeiro · MySQL).

## UC-FBT-12 · Segundo boleto pago de título já quitado vira pendência `[V0]` `[must]`
**Dado** um título de 150,00 com dois boletos (reemissão), o primeiro já pago e baixado **Quando** o banco avisa o
segundo pago com 150,00 **Então** não sai segunda baixa, nenhum título nasce, e fica uma pendência de 150,00
"título já quitado". O aviso repetido não duplica a pendência; o aviso repetido do primeiro boleto não cria pendência.

Status: 🧪

## UC-FBT-13 · Boleto pago de título cancelado vira pendência `[V0]` `[must]`
**Dado** um título cancelado cujo boleto seguiu vivo no banco **Quando** o cliente paga 150,00 **Então** o título
segue cancelado, sem baixa, e fica uma pendência de 150,00 "título cancelado".

Status: 🧪

## UC-FBT-14 · Sem conta bancária, o pagamento vira pendência `[V0]` `[must]`
**Dado** uma empresa sem conta resolvida para a baixa **Quando** o banco avisa 150,00 pago **Então** o título segue
com 150,00 em aberto e fica uma pendência de 150,00 "sem conta bancária". Antes, só uma marca no título que nenhuma tela lia.

Status: 🧪

## UC-FBT-15 · Pendência fica na empresa da cobrança, nunca na do título alheio `[T0]` `[must]`
**Dado** uma cobrança da empresa 99 apontando para um título da 98 **Quando** o aviso chega **Então** a pendência
nasce só na 99, sem título, "título não encontrado"; a 98 não ganha pendência nem baixa.

Status: 🧪

## UC-FBT-18 · Boleto cheio pago depois de uma parte recebida `[V0]` `[must]`
**Dado** uma dívida de 1.000,00 com boleto de 1.000,00 e 400,00 já recebidos **Quando** o banco avisa 1.000,00 pagos
**Então** entram os 600,00 que faltam, sem juros, e 400,00 ficam em "Pagamentos sem destino" (pago a mais). Com
1.020,00, os 20,00 acima do valor do boleto do título são juros. Vale para a parte recebida no celular (o restante é
outro título) e no computador, e para o boleto gerado pelo título ou pela venda. Boleto da venda que não cabe no saldo
dela continua sem ser lançado (UC-PCLIB-08), mas agora aparece nos pagamentos sem destino. Mensalidade só aceita o
valor inteiro, também a lançada antes de existir a chave de origem.
Prova: `Modules/Financeiro/Tests/Feature/CobrancaComValorAntigoContratoTest.php`.

Status: 🧪

## UC-FBT-19 · Uma dívida, uma cobrança `[V0]` `[must]`
**Dado** uma venda cujo título (ou o restante dele) já tem cobrança aberta **Quando** alguém cobra pela venda, no app ou
no computador **Então** recebe "já existe" e nada é emitido. **Quando** alguém clica em "Gerar boleto" no título já
cobrado pela venda ou pelo link **Então** vê o que existe. Se a cobrança aberta tem outro valor, a tela pede para
cancelar antes; depois de cancelada, a nova sai pelo que falta. Segue como estava: cobrança da venda já vencida não
impede outra.
Prova: `Modules/Financeiro/Tests/Feature/CobrancaComValorAntigoContratoTest.php`.

Status: 🧪

## UC-FBT-20 · O cliente nunca recebe Pix ou boleto com valor antigo `[V0]` `[must]`
**Dado** um título que mudou de valor, ou foi recebido em parte, depois da cobrança **Quando** o app, a régua, o link do
cliente, o e-mail da nota ou a Visão Unificada procuram como pagar **Então** a cobrança antiga não é oferecida, e o
histórico do título diz que ela segue aberta no banco. A da mensalidade sai pelo líquido e continua valendo.
Prova: `Modules/Financeiro/Tests/Feature/CobrancaComValorAntigoContratoTest.php`.

Status: 🧪

## UC-FBT-21 · Boleto recusado ou sem resposta não é boleto gerado `[V0]` `[must]`
**Dado** um boleto pedido ao banco **Quando** o banco recusa (CEP, por exemplo) **Então** a tela mostra o erro, e gerar
de novo fala com o banco outra vez. **Quando** o banco não responde **Então** nada novo sai na dúvida, nem pelo
Financeiro, nem pela venda, nem pelo app; depois de 15 minutos o sistema confere no banco: se o boleto saiu, usa ele;
se não saiu, emite um. Banco sem consulta por aqui: a tela pede para conferir no banco antes.
Prova: `Modules/Financeiro/Tests/Feature/QaBoletosCasosTest.php`.

Status: 🧪

## UC-FBT-22 · Quitado sem dinheiro não emite nota `[V0]` `[must]`
**Dado** uma mensalidade agrupada com outra parcela, ou dada como perda **Quando** o título dela fica quitado **Então**
o aviso de pagamento, que emite a nota, não sai. Na agrupada, ele sai quando a parcela do agrupamento é recebida, com o
valor da mensalidade e a data do recebimento. Se o crédito do cliente cobriu tudo e nada ficou a receber, sai na hora.
Segue como estava: a fatura aparece como paga desde o agrupamento.
Prova: `Modules/Financeiro/Tests/Feature/QaBoletosCasosTest.php`.

Status: 🧪

## UC-FBT-23 · O recibo leva o nome da empresa e o dia do pagamento `[must]`
**Dado** um título com pagamento **Quando** a pessoa imprime o recibo **Então** ele sai com o nome da empresa que recebeu, seja
qual for o ramo, com quem pagou, o valor e o dia do pagamento por extenso. Antes saía "Comunicação Visual" para todas e a data
vinha trocada. Prova: `tests/js/financeiro-recibo.test.ts`.

Status: 🧪

---

## Cancelar título com pagamento (decisão [W] 2026-12-10)

> **Âncora:** `CU-FIN-07` + `US-FIN-031` (cancelar em lote, UC-F04) e a decisão do [W] de 2026-12-10
> ("Sim, siga"): **título com pagamento registrado não se cancela; estorna o pagamento antes**. Antes,
> o cancelar em lote cancelava título `parcial` com a baixa valendo: o dinheiro que entrou ficava num
> título cancelado e o recebido/pago divergia entre telas (esta tela tira do KPI a baixa de título
> cancelado). "Pagamento ativo" é a mesma noção do resto do módulo: baixa que não é estorno e que
> nenhum estorno aponta (`Titulo::idsComBaixaAtiva`). O app já recusava excluir com pagamento
> (`FinanceiroLancamentoAcoesController::excluir`). VALOR: nenhum valor muda; só o status deixa de mudar.
> Prova: `Modules/Financeiro/Tests/Feature/CancelarTituloComBaixaContratoTest.php` (tenant 98 × 99,
> lane Financeiro · MySQL) e `tests/js/financeiro-cancelar-com-pagamento.test.tsx` (vitest).

## UC-FCAN-01 · Título sem pagamento cancela `[must]`
**Dado** um título aberto sem baixa **Quando** o cancelar em lote roda **Então** ele fica `cancelado` (append-only).

Status: 🧪

## UC-FCAN-02 · Título com pagamento ativo não cancela `[V0]` `[must]`
**Dado** um título parcial com uma baixa valendo **Quando** o cancelar em lote roda só com ele **Então** a resposta é
erro de validação "Este título tem pagamento registrado. Estorne o pagamento antes de cancelar." e o título segue
`parcial`, com o mesmo aberto.

Status: 🧪

## UC-FCAN-03 · Pagamento estornado libera o cancelamento `[must]`
**Dado** um título cuja baixa tem o estorno lançado **Quando** o cancelar em lote roda **Então** ele cancela.

Status: 🧪

## UC-FCAN-04 · Lote misto cancela só os livres e diz quantos pulou e por quê `[V0]` `[must]`
**Dado** um lote com um título livre, um com pagamento e um quitado **Quando** o cancelar em lote roda **Então** só o
livre cancela, a mensagem diz "1 pulado por ter pagamento registrado (estorne o pagamento antes de cancelar)" e
"1 pulados (já quitados/cancelados)", e a confirmação na tela já mostra "Cancelar 1 título" com a contagem dos
que têm pagamento. Nada cancela pela metade em silêncio.

Status: 🧪

## UC-FCAN-05 · Na tela, só títulos com pagamento → Cancelar desabilitado com a explicação `[must]`
**Dado** a seleção só com títulos que têm pagamento **Quando** a confirmação do cancelar em lote abre **Então** o
botão Cancelar fica desabilitado e a explicação aparece no texto e no `title` do botão.

Status: 🧪

## UC-FCAN-06 · A trava lê só a empresa do usuário `[T0]` `[must]`
**Dado** um título com pagamento na empresa 99 **Quando** a 98 consulta a trava ou manda esse id no lote **Então** a
98 não enxerga a baixa da 99, e o lote com o id alheio é recusado inteiro (422), sem mudar nenhum dos dois.

Status: 🧪

## UC-FMOT-01 · O financeiro decide a cobrança do motor sem sair do título `[T0]` `[must]`
**Dado** um título a receber que está numa proposta de cobrança do motor **Quando** o dono da empresa abre o drawer
dele **Então** vê o cartão com a mensagem exata, pode editar o texto, aprovar com o texto visto, parquear ou recusar
com motivo, e a decisão vai pelo mesmo `POST /forja/motor/{tarefa}/decidir` da tela do motor. Título suspeito na
conferência mostra "O motor não cobra este título" com o motivo e o link para a conferência. Título a pagar, título
sem tarefa e usuário que não é dono (403) não mostram nada. Título de outra empresa responde 404.

Status: 🧪 (`Modules/Forja/Tests/Feature/Motor/CartaoNoTituloTest.php`, UC-MOTOR-140..146; a exibição no navegador não tem teste)

---

## Riscos de dinheiro e autorização achados no QA de 2026-12-22

> Medidos no CT 100 em 2026-12-22 (tenant 98): os seis falhavam antes da correção e passam depois. Cada um
> tem um controle que passa nos dois lados, então a falha não era do cenário.
> Prova: `Modules/Financeiro/Tests/Feature/UnificadoRiscosQaContratoTest.php` (lane Financeiro · MySQL).

## UC-FUNI-22 · Título a pagar sem aprovação concluída não é pago `[V0]` `[must]`
- **Aceite:** Dado um título a pagar de 300,00 rejeitado ou pendente · Quando clico em Paguei · Então nada é gravado e ele segue aberto. Na baixa em lote, o rejeitado fica de fora e os livres são pagos. Aprovado, ou sem aprovação pedida, paga normalmente. Vale também no app, no pagamento pelo banco e no agrupamento. Decisão [W] 2026-12-22 ("Corrigir os seis").
- **Teste:** `UnificadoRiscosQaContratoTest.php` — `UC-FUNI-22`.
- **Status: 🧪** (verde no CT 100 em 2026-12-22; vira ✅ com o veredito no manifesto)

## UC-FUNI-23 · O mesmo envio de baixa não grava duas vezes `[V0]` `[must]`
- **Aceite:** Dado um título de 100,00 e um envio de 40,00 com a sua `idempotency_key` · Quando o envio chega duas vezes · Então há uma baixa de 40,00 e restam 60,00. Dois envios com chaves diferentes gravam duas baixas. A mesma chave em outro título é recusada. Fonte: Financeiro ADR tech/0001.
- **Teste:** `UnificadoRiscosQaContratoTest.php` — `UC-FUNI-23`.
- **Status: 🧪** (verde no CT 100 em 2026-12-22; vira ✅ com o veredito no manifesto)

## UC-FUNI-24 · Baixa com valor inválido é recusada `[V0]` `[must]`
- **Aceite:** Dado um título de 100,00 · Quando a baixa chega com zero, negativo ou texto · Então é recusada e nada é gravado. O menor valor aceito é 0,01.
- **E** acima do aberto, entra só o aberto, e a mensagem diz quanto ficou de fora. Antes de confirmar, a gaveta avisa que passou, e quem digita 45 querendo 45,00 lê que o campo conta centavos (2027-01-01). Com multa e juros da loja, o que passa do devido é recusado (UC-VLOJ-141), e o aviso diz isso.
- **Teste:** `UnificadoRiscosQaContratoTest.php` — `UC-FUNI-24`.
- **Status: 🧪** (verde no CT 100 em 2026-12-22; vira ✅ com o veredito no manifesto)

## UC-FUNI-25 · Recebimento estornado sai do cartão Recebido `[V0]` `[must]`
- **Aceite:** Dado um recebimento de 250,00 no período · Quando ele é estornado · Então o cartão Recebido volta ao valor e à quantidade de antes, filtrando por vencimento ou por pagamento.
- **Teste:** `UnificadoRiscosQaContratoTest.php` — `UC-FUNI-25`.
- **Status: 🧪** (verde no CT 100 em 2026-12-22; vira ✅ com o veredito no manifesto)

## UC-FUNI-26 · Mudou o valor, a aprovação cai `[V0]` `[must]`
- **Aceite:** Dado um título a pagar aprovado por 1.000,00 · Quando o dono muda para 5.000,00 · Então ele volta a pendente. Vale também quando o dono confirma o valor depois, no app e quando a compra muda. Mudar só a observação, ou pagar uma parte, mantém a aprovação. Decisão [W] 2026-12-22 ("Corrigir os seis").
- **Teste:** `UnificadoRiscosQaContratoTest.php` — `UC-FUNI-26`.
- **Status: 🧪** (verde no CT 100 em 2026-12-22; vira ✅ com o veredito no manifesto)

## UC-FUNI-27 · Quem só vê contas a receber não altera contas a pagar `[T0]` `[must]`
- **Aceite:** Dado um usuário com o painel e só "ver contas a receber" · Quando envia editar, conferir, cancelar em lote ou baixar em lote para um título a pagar · Então o título não muda. No título a receber, as mesmas ações funcionam. Completa a UC-FUNI-06, que cobre leitura e baixa individual.
- **Teste:** `UnificadoRiscosQaContratoTest.php` — `UC-FUNI-27`.
- **Status: 🧪** (verde no CT 100 em 2026-12-22; vira ✅ com o veredito no manifesto)

## UC-FUNI-29 · Título lançado por outro módulo só aceita o valor inteiro `[V0]` `[must]`
- **Aceite:** Dado um título de 200,00 com `origem_chave` (mensalidade, agrupamento ou devolução) · Quando recebo 120,00 · Então a tela explica que só aceita o valor inteiro e nada é gravado; com 200,00, recebe. Antes dava erro sem explicação. Separar a parte faria desfazer o agrupamento, refazer a devolução ou cobrar a mensalidade contarem o mesmo dinheiro de novo.
- **Teste:** `UnificadoRiscosQaContratoTest.php` — `UC-FUNI-29`.
- **Status: 🧪** (verde em MySQL local em 2026-12-23; vira ✅ com o veredito no manifesto)

## UC-FUNI-30 · Orçamento não é conta a receber `[V0]` `[must]`
- **Fonte:** revisão de QA de 24/12/2026, a pedido de [W] ("Consertar e provar").
- **Aceite:** Dado um orçamento de 1.000,00 · Quando salvo de novo sem aprovar · Então nenhuma conta a receber nasce; quando ele vira venda, nasce a de 1.000,00; se a venda voltar a rascunho sem recebimento, a conta sai.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` — `UC-FUNI-30`.
- **Regressão que defende:** orçamento que ninguém aprovou somando no a receber.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-FUNI-31 · "Não informar" a forma de pagamento não vira transferência `[should]`
- **Fonte:** ensaio em produção na empresa de demonstração, 2026-12-24.
- **Aceite:** Dado um título de 100,00 · Quando a baixa é confirmada com a forma em "Não informar" · Então a baixa grava `outro`, não `transferencia`. A baixa rápida, que não manda o campo, segue como antes; a forma escolhida é gravada como escolhida.
- **Teste:** `UnificadoRiscosQaContratoTest.php` — `UC-FUNI-31`.
- **Regressão que defende:** relatório por forma de pagamento com transferência que ninguém informou.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FUNI-18 · Título a receber aberto ao lado da conversa `[should]`
**Dado** um título a receber da empresa
**Quando** a Jana (ou a pessoa) abre o link da ficha do título, `/financeiro/unificado?lente=receber&busca={número}`,
(com o vencimento como intervalo quando o título vence em outro mês, e `arquivados=1` quando está cancelado),
com `lado=1`, no quadro de cerca de 576px ao lado da conversa
**Então** a lista abre sem o menu do sistema, na lente A receber, com o título encontrado pela busca; a página não
rola de lado e nada passa da largura (tabela que rola dentro do próprio contêiner não conta); sem erro de
JavaScript nem violação de acessibilidade.
- **Teste:** `tests/Browser/Financeiro/TituloAoLadoBrowserTest.php` (step advisory "E2E de render · título ao lado"
  em `visual-regression.yml`), it("UC-FUNI-18 · …").
- **Âncora:** `Modules/Financeiro/Services/Jana/TituloAoLado.php` (`href`) · `app/Support/Shell/MolduraAoLado.php` · RUNBOOK-tela-unica §8.
- **Status: 🧪** — passou em 2026-12-31, lido no log do job (run 52974119214).

## UC-FUNI-19 · Título a pagar aberto ao lado da conversa `[should]`
**Dado** um título a pagar da empresa
**Quando** a Jana (ou a pessoa) abre o link da ficha do título, `/financeiro/unificado?lente=pagar&busca={número}`,
(com o vencimento como intervalo quando o título vence em outro mês, e `arquivados=1` quando está cancelado),
com `lado=1`, no quadro de cerca de 576px ao lado da conversa
**Então** a lista abre sem o menu do sistema, na lente A pagar, com o título encontrado pela busca; a página não
rola de lado e nada passa da largura (tabela que rola dentro do próprio contêiner não conta); sem erro de
JavaScript nem violação de acessibilidade. Mesma tela e mesma medida do UC-FUNI-18, na outra lente.
- **Teste:** `tests/Browser/Financeiro/TituloAoLadoBrowserTest.php` (step advisory "E2E de render · título ao lado"
  em `visual-regression.yml`), it("UC-FUNI-19 · …").
- **Âncora:** `Modules/Financeiro/Services/Jana/TituloAoLado.php` (`href`) · `app/Support/Shell/MolduraAoLado.php` · RUNBOOK-tela-unica §8.
- **Status: ⬜** — medição na primeira rodada do CI.

## UC-FUNI-20 · Depois das 21h, a baixa e o título novo usam a data de hoje `[V0]` `[must]`
- **Persona:** quem fecha o caixa à noite e dá baixa sem mexer na data sugerida.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando abro a baixa ou crio um título · Então a data da baixa, a emissão e o vencimento sugeridos são 20/12.
- **Teste:** `tests/js/financeiro-hoje-no-fuso-do-brasil.test.tsx` — `UC-FUNI-20` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FUNI-21 · Janela "Resolver problemas comuns": Esc fecha, e funciona pela gaveta `[should]`
- **Persona:** quem consulta um guia no meio do trabalho e quer voltar à lista sem pegar o mouse.
- **Aceite:** Dado a janela Resolver aberta, na lista ou dentro de um guia · Quando aperto Esc · Então ela fecha. Se foi aberta pela gaveta de um título, o primeiro Esc fecha só a janela e a gaveta continua; o segundo fecha a gaveta. Aberta pela gaveta, a janela recebe clique (guias, Sim/Não e ×), e as teclas apertadas nela não acionam os atalhos da tela.
- **Teste:** `tests/js/financeiro-resolver-esc.test.tsx` — `UC-FUNI-21` (Vitest do `Frontend / Vite build`).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FUNI-28 · O aviso da gaveta fala a verdade sobre o vencimento `[must]`
- **Persona:** quem confere as contas do dia e decide o que pagar e o que cobrar.
- **Aceite:** Dado uma conta a pagar vencida há 20 dias · Quando abro a gaveta · Então o aviso diz "Vencida há 20 dias — pagar." (a receber: "— cobrar.") e o selo do valor diz "20d em atraso", o mesmo número · Dado uma conta que vence hoje · Então o selo diz "vence hoje", não "1d em atraso".
- **Origem:** produção em 2026-12-22, conta de energia vencida em 02/12: o aviso mandava cobrar o fornecedor, e a mesma gaveta mostrava 20 e 21 dias. O selo lia a data pura como meia-noite UTC, que no Brasil é o dia anterior.
- **Teste:** `tests/js/financeiro-unificado-usabilidade.test.tsx` — `UC-FUNI-28` (fuso fixo de São Paulo).
- **Status: 🧪**

## UC-FUNI-40 · Juros, multa e desconto entram separados na baixa
- **Aceite:** Dado a função ligada e uma conta de 100,00 · Quando recebo 100,00 com 3,50 de juros, 2,00 de multa e 1,25 de desconto · Então a conta zera e entram 104,25 · Com a função desligada os campos não aparecem e não valem.
- **Teste:** `Modules/Financeiro/Tests/Feature/FuncoesDoFinanceiroContratoTest.php` — `UC-FUNI-40`.
- **Regressão que defende:** juros virar valor da conta ou sumir.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FUNI-33 · Dar como perda a conta que não vai ser recebida
- **Aceite:** Dado a função ligada e uma conta a receber vencida · Quando dou como perda com o motivo · Então ela sai do que há a receber e não conta como recebida · E conta em dia, a pagar ou de outra empresa não passa.
- **Teste:** `Modules/Financeiro/Tests/Feature/FuncoesDoFinanceiroContratoTest.php` — `UC-FUNI-33`.
- **Regressão que defende:** perda virar dinheiro recebido.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FUNI-41 · O lançamento repetido avisa antes de gravar
- **Aceite:** Dado a função ligada e uma conta igual (pessoa, valor, vencimento perto) · Quando lanço outra · Então a tela avisa e só grava se eu confirmar.
- **Teste:** `Modules/Financeiro/Tests/Feature/FuncoesDoFinanceiroContratoTest.php` — `UC-FUNI-41`.
- **Regressão que defende:** a mesma conta paga duas vezes.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FUNI-32 · O total é o da lista filtrada
- **Aceite:** Dado uma busca ou filtro com mais de uma página · Quando olho o total da lista · Então ele soma todas as páginas do filtro, e só as contas da empresa.
- **Teste:** `Modules/Financeiro/Tests/Feature/ListaAvisoECorridaContratoTest.php` — `UC-FUNI-32`.
- **Regressão que defende:** o total de uma página lido como o total do cliente.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FUNI-34 · O valor digitado com vírgula é o que fica gravado
- **Aceite:** Dado "1.234,56" no lançamento ou na baixa · Quando salvo · Então fica 1234,56 · E "1.234", que pode ser duas coisas, é recusado com a explicação.
- **Teste:** `Modules/Financeiro/Tests/Feature/ListaAvisoECorridaContratoTest.php` — `UC-FUNI-34`.
- **Regressão que defende:** conta de mil reais gravada como um real.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FUNI-35 · Desfazer o recebimento ou o pagamento dado por engano
- **Aceite:** Dado a função ligada e uma conta recebida aqui · Quando desfaço com o motivo · Então ela volta a ficar em aberto, a venda volta a dever e as duas linhas ficam no histórico · E o que veio da venda, do banco, do extrato ou de um cheque é recusado, com o lugar certo para desfazer · Com a função desligada não há botão nem rota.
- **Teste:** `Modules/Financeiro/Tests/Feature/NumerosQueBatemContratoTest.php` e `tests/js/financeiro-desfazer-baixa.test.tsx` — `UC-FUNI-35`.
- **Regressão que defende:** conta marcada como paga por engano sem conserto pela tela; dinheiro do banco desfeito só de um lado.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FUNI-36 · Recebido e Pago são o dinheiro que andou
- **Aceite:** Dado a função ligada e duas contas, de 60,00 e 40,00, agrupadas · Quando recebo a parcela de 100,00 · Então o Recebido, o relatório e a base do DAS sobem 100,00, não 200,00 · E a despesa paga em Despesas entra no Pago.
- **Teste:** `Modules/Financeiro/Tests/Feature/NumerosQueBatemContratoTest.php` — `UC-FUNI-36`.
- **Regressão que defende:** agrupamento contado como recebimento; imposto calculado sobre o dobro.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FUNI-37 · Ler o boleto recebido e a conta a pagar nascer com os números certos
- **Aceite:** Dado o PDF de um boleto ou da conta de luz · Quando envio · Então o valor e o vencimento vêm da linha digitável, sem usar IA · E criar grava a conta a pagar com esse valor · E PDF sem texto ou com senha é recusado com o que fazer.
- **Teste:** `Modules/Financeiro/Tests/Feature/LerBoletoContratoTest.php` e `tests/js/financeiro-ler-boleto.test.tsx` — `UC-FUNI-37`.
- **Regressão que defende:** a gaveta mandava campos que o servidor recusava, e a conta lida nunca era criada.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FUNI-38 · A lista fala a língua de quem usa
- **Aceite:** Dado a venda 1001 recebida em parte · Quando abro a Visão unificada · Então leio "Venda 1001", e não o número interno · E a busca por 1001 acha a conta · E a linha diz "Parcial" e quanto falta · E a forma criada pela empresa sai com o nome dela · E o período "Tudo" se chama "Todo o período". · E a venda tem um número só em toda a tela: ao receber, editar, imprimir o recibo ou baixar a planilha leio "Venda 1001"; o número do título fica na ficha, com esse nome, e a edição, na tela ou no aplicativo, não perde o link para a venda nem a descrição da mensalidade.
- **Teste:** `Modules/Financeiro/Tests/Feature/NumerosQueBatemContratoTest.php`, `HistoricoEPlanilhaDoLancamentoContratoTest.php`, `tests/js/financeiro-nomes-da-lista.test.tsx`, `tests/js/financeiro-editar-mantem-a-origem.test.tsx`, `tests/js/financeiro-salvar-sem-mexer.test.tsx` e `tests/Feature/Sells/AppFinanceiroLancamentoAcoesApiContratoTest.php` — `UC-FUNI-38`.
- **Regressão que defende:** a mesma venda com três números (1001, "#V-5" e "R000003"); "#V-5" no recibo entregue ao cliente; "Janeiro 2000" no cabeçalho; conta recebida pela metade com cara de não recebida.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FUNI-42 · Contraparte mostra a pessoa
- **Aceite:** Dado uma conta a receber que veio de outro módulo, como a mensalidade · Quando abro a Visão unificada · Então Contraparte traz o nome do cadastro, e não a descrição repetida · E o recibo e o histórico também · E salvar sem mexer não muda o texto gravado.
- **Teste:** `Modules/Financeiro/Tests/Feature/NumerosQueBatemContratoTest.php`, `tests/js/financeiro-nomes-da-lista.test.tsx` e `tests/js/financeiro-editar-mantem-a-origem.test.tsx` — `UC-FUNI-42`.
- **Regressão que defende:** "Mensalidade Associação · Ana · RB-7" no lugar de "Ana".
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FUNI-52 · Recebimento em parte e agrupamento dizem a venda pelo número `[must]`
- **Persona:** quem cuida do dinheiro.
- **Aceite:** Dado a venda 2001 recebida em parte, ou agrupada com outra · Quando abro a lista · Então a linha diz "Venda 2001", e não o código interno · E marca de outra conta fica como foi escrita
- **Teste:** `Modules/Financeiro/Tests/Feature/NumerosQueBatemContratoTest.php` — `UC-FUNI-52`.
- **Status: ⬜** (contrato nasce neste PR)

## UC-FUNI-53 · "Entra na conta" não conta o troco `[valor]`
- **Persona:** quem cuida do dinheiro.
- **Aceite:** Dado uma conta de R$ 100,00 · Quando digito que recebi R$ 150,00 com R$ 3,50 de juros · Então a tela diz que entram R$ 103,50, que é o que grava
- **Teste:** `tests/js/financeiro-funcoes-pequena-empresa.test.tsx` — `UC-FUNI-53`.
- **Status: ⬜** (contrato nasce neste PR)

## UC-FUNI-51 · Recebimento ou pagamento com data de outro ano é perguntado `[must]`
- **Fonte:** percurso das telas com pessoas que erram, 01/01/2027, a pedido de [W].
- **Aceite:** Dado uma baixa com data longe de hoje (a mesma folga do UC-S23) · Quando confirmo · Então a gaveta pergunta antes de gravar, com a pergunta por cima dela · E o limite do servidor (até um ano à frente) não muda.
- **Teste:** `tests/js/data-distante.test.tsx` — `UC-FUNI-51`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FUNI-50 · Recebido e Pago mais rápidos, com o mesmo número `[valor]`
- **Aceite:** Dado contas de todas as situações, com recebimento desfeito, parcial, perda e prazo mudado · Quando abro a Visão unificada · Então Recebido e Pago são iguais, em valor e quantidade, à consulta de antes e à soma feita linha a linha · E isso vale nos quatro campos de data e para quem só vê o próprio centro de custo · E tipo, situação e vencimento vão na mesma condição, para o banco usar o índice.
- **Teste:** `Modules/Financeiro/Tests/Feature/ConsultaRapidaDoRecebidoContratoTest.php` — `UC-FUNI-50`.
- **Regressão que defende:** os cartões lendo todas as baixas da empresa a cada abertura; uma situação nova da conta ficar fora da soma sem ninguém decidir.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FUNI-49 · Achar pelo número da compra, e o cancelamento em lote sem somar os dois lados
- **Aceite:** Dado uma compra lançada com número próprio · Quando filtro a lista por esse número · Então a conta dela aparece, só a da empresa · E, cancelando em lote contas a receber e a pagar juntas, a confirmação diz quanto é de cada lado · E a tecla R não abre o pagamento de conta que espera aprovação.
- **Teste:** `Modules/Financeiro/Tests/Feature/HistoricoEAlcadaContratoTest.php` e `tests/js/financeiro-cancelar-com-pagamento.test.tsx` — `UC-FUNI-49`.
- **Regressão que defende:** "Nenhum lançamento" para uma conta que está na lista; um total que mistura entrada com saída.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FUNI-48 · O motivo de desfazer fica no histórico da conta
- **Aceite:** Dado um recebimento, inteiro ou em parte · Quando desfaço com um motivo · Então o motivo aparece no histórico da conta que voltou a ficar em aberto, com o valor que voltou · E o aviso cita essa conta, não o pedaço que sumiu · E o histórico aberto na gaveta se atualiza.
- **Teste:** `Modules/Financeiro/Tests/Feature/HistoricoEAlcadaContratoTest.php` e `tests/js/financeiro-unificado-usabilidade.test.tsx` — `UC-FUNI-48`.
- **Regressão que defende:** a tela prometer que o desfeito fica no histórico e mostrar só a mudança de situação.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FUNI-47 · Editar uma conta já paga
- **Aceite:** Dado uma conta paga · Quando abro Editar, escrevo uma observação e salvo · Então a observação fica · E valor, vencimento e conta bancária continuam travados, também por fora da tela · E a forma prevista e o nome continuam os mesmos · E mudar o nome guarda quem aprovou; se o pagamento for desfeito, pagar ao nome novo pede outro sim.
- **Teste:** `Modules/Financeiro/Tests/Feature/NumerosQueBatemContratoTest.php` e `tests/js/financeiro-editar-mantem-a-origem.test.tsx` — `UC-FUNI-47`.
- **Regressão que defende:** a gaveta mandava o valor travado, e o servidor recusava tudo; mudar o vencimento levava o recebido para outro mês.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FUNI-46 · Mudar o vencimento muda o prazo do que falta
- **Aceite:** Dado uma conta de 100,00 para abril com 40,00 recebidos · Quando passo o vencimento para maio · Então os 40,00 continuam no Recebido de abril e os 60,00 vão para o A receber de maio · E outra parte recebida depois conta em maio · E a conta a pagar faz o mesmo · E salvar a venda ou a compra não muda isso · E abril diz de que conta vêm os 40,00, que saiu da lista dele · E a entrada de uma venda ou compra em parcelas conta onde sempre contou, porque ninguém mudou o prazo.
- **Teste:** `Modules/Financeiro/Tests/Feature/NumerosQueBatemContratoTest.php`, `tests/Feature/Domain/Loja/CrediarioNoBalcaoTest.php`, `tests/Feature/Domain/Loja/CompraEmParcelasTest.php` e `tests/js/financeiro-nomes-da-lista.test.tsx` — `UC-FUNI-46`.
- **Regressão que defende:** o Recebido de um mês já conferido mudar porque o cliente pediu mais prazo para o resto.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FUNI-45 · A compra em parcelas e o limite de aprovação
- **Aceite:** Dado a aprovação com limite ligada e uma compra em três parcelas · Quando o total da compra passa do limite · Então cada parcela espera o sim · E salvar a compra com os mesmos valores mantém o sim e não anota ninguém como quem mudou o valor · E mudar o valor pede outro sim, que não pode ser de quem mudou · E a compra de antes do limite não muda ao salvar.
- **Teste:** `tests/Feature/Domain/Loja/CompraEmParcelasTest.php` — `UC-FUNI-45`.
- **Regressão que defende:** quem só corrigiu uma observação da compra ficar impedido de aprovar.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FUNI-39 · Receber não zera o saldo previsto
- **Aceite:** Dado a função ligada e nenhuma conta com saldo do banco · Quando recebo a conta de 100,00 · Então o Saldo previsto continua o mesmo · E com saldo do banco informado nada é somado duas vezes.
- **Teste:** `Modules/Financeiro/Tests/Feature/NumerosQueBatemContratoTest.php` — `UC-FUNI-39`.
- **Regressão que defende:** o cartão principal caindo a zero logo depois do recebimento.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FUNI-43 · Trocar o plano em lote ou na baixa não vira a conta de lado `[valor]`
- **Aceite:** Dado uma conta a receber de 1.000,00 e uma a pagar de 300,00 · Quando troco o plano das duas de uma vez para uma conta de despesa · Então o lote inteiro é recusado com o motivo, e a DRE não muda · E receber a conta escolhendo um plano de despesa também é recusado, sem registrar o recebimento · E a conta inativa ou de grupo é recusada · E a devolução a pagar, que já nasce em conta de dedução, continua podendo ser paga.
- **Teste:** `Modules/Financeiro/Tests/Feature/PlanoCombinaComLancamentoContratoTest.php` e `tests/js/financeiro-unificado-usabilidade.test.tsx` — `UC-FUNI-43`.
- **Regressão que defende:** 1.000,00 a receber movidos para despesa saíam da receita e entravam como gasto: 2.000,00 de diferença no resultado.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-FUNI-44 · A conta lançada depois pesa no mês a que pertence `[valor]`
- **Aceite:** Dado a conta de luz de março, de 1.200,00, lançada em abril · Quando escolho a competência 03 no lançamento · Então a DRE de março mostra a despesa e a de abril não · E sem mexer no campo a conta fica no mês de hoje, como antes · E com março fechado o lançamento é recusado, com o motivo, e nada é gravado · E mês inexistente ou ano fora do razoável é recusado.
- **Teste:** `Modules/Financeiro/Tests/Feature/CompetenciaNoLancamentoContratoTest.php` e `tests/js/financeiro-competencia-no-lancamento.test.tsx` — `UC-FUNI-44`.
- **Regressão que defende:** despesa de um mês contada no outro, e o mês fechado que a Visão Unificada nunca chegava a conferir.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

> Regra G-2: UC declarado sem teste citando o id = órfão. Itens SEM token de UC até existir teste real.

- **[BACKLOG] Lentes (caixa/competência/fiscal) refinam os KPIs** — coberto por `UnificadoLentesGuardTest` (Pest GUARD); vira UC com id quando os GUARDs ganharem UC-id no título.
- **[BACKLOG] Baixa manual pela tela (dialog)** — coberto por `UnificadoBaixaDialogGuardTest`; idem.
- **[BACKLOG] Conciliação bancária (extrato ↔ título)** — fluxo Pluggy/Inter; espelhar quando o harness tiver extrato fixture.
- **[BACKLOG]** Total do serviço, retido e recebido em colunas separadas (UC-FLX-30) `[V0]` — Dado o
  título de 1.000,00 com a baixa de retenção de 96,50 e o cliente pagando 903,50, Então o título mostra
  "Total do serviço 1.000,00 · retido 96,50 · recebido 903,50", e o relatório de recebimentos soma o
  recebido e o retido em colunas separadas (o retido não entra no caixa). Fonte: UC-CRISS-02 e 03. Veio da tela de Contas a receber, aposentada (2026-10-23).
- **[BACKLOG]** Título de venda agrupada (US-SELL-024) `[V0]` — Dado três vendas de um cliente (300,00,
  450,00 e 250,00), Quando as agrupo numa cobrança só, pela tela unificada, Então nasce um título de 1.000,00 que lista as
  três vendas; pagar o título paga as três; uma venda não entra em dois grupos; cancelar uma venda do
  grupo antes do pagamento tira o valor dela do título. Mexe em valor: Regra Mestre. Fonte: US-SELL-024
  e o Delphi (`CODFINANCEIRO_GRUPO`). Veio da tela de Contas a receber, aposentada (2026-10-23).
- **[BACKLOG]** Desagrupar parcelas já pagas não apaga o pagamento nem o histórico `[V0]` — pedido de
  Zoom, ArtLaser, Vargas e Max Comunicação (2026-10-28). Dado três parcelas agrupadas num título só, e esse
  título já pago, Quando outro usuário tenta desagrupar, Então o sistema recusa e diz que o grupo tem
  pagamento. Para desfazer, alguém com permissão primeiro estorna o pagamento, com motivo; o estorno entra
  como lançamento novo e o pagamento original fica registrado. Só então o grupo pode ser desfeito, e as
  parcelas voltam a A receber ou A pagar com o histórico completo: quem agrupou, quem pagou, quem estornou e
  quem desagrupou, com data e motivo. Grupo sem pagamento pode ser desfeito por quem tem permissão, também
  com registro. Hoje o agrupamento não existe nesta tela (bullet acima); segundo o suporte, no Delphi
  desagrupar devolve as parcelas e perde o histórico. O Financeiro já não apaga título e já estorna baixa
  como lançamento novo. Mexe em valor: Regra Mestre.
  - Pedido: P-115
  - Âncora: Casos 9 e 19 · fluxo de Cobrança do Wagner (renegociar com alçada do gerente) · estorno de baixa no Financeiro · Delphi `CODFINANCEIRO_GRUPO` · PR #10126
  - Fazer: Quando o agrupamento existir (caso 19): desagrupar só sem pagamento ativo; com pagamento, exigir o estorno antes, com permissão e motivo; nunca apagar título nem pagamento; gravar agrupar, estornar e desagrupar no histórico do título, com usuário, data e motivo.
  - Hoje: miss | Não tem | O agrupamento ainda não existe no oimpresso (caso 19). Segundo o suporte, no Delphi desagrupar devolve as parcelas e perde o histórico. No Financeiro novo, título não pode ser apagado e o estorno de pagamento já entra como lançamento novo, sem apagar o original
  - Comunicação visual: ok | Sim | cliente que paga várias parcelas de uma vez
  - Clientes: Zoom, ArtLaser, Vargas, Max Comunicação
  - Etiquetas: valor, miss, cv
- **[BACKLOG]** Desfazer ou corrigir o agrupamento de OS `[V0]` — pedido de Zoom, Techpress e Mhundo
  (2026-10-28), que desfazem agrupamentos por erro de cadastro ou de valor. Dado três OS de um cliente
  agrupadas numa cobrança só, com uma OS de valor errado ou o grupo feito no cliente errado, Quando desfaço
  o agrupamento, informando o motivo, Então, se o grupo não tem pagamento, as OS voltam a ficar soltas com
  os seus valores, o título do grupo é cancelado (não apagado) e o histórico mostra quem agrupou, quem
  desfez, quando e por quê. Se o erro é numa OS só, tiro só ela do grupo: o título antigo é cancelado e
  nasce um novo com as OS que ficaram, ligado ao antigo; o valor do título nunca é reescrito no lugar. Se o grupo já tem nota emitida, a nota é cancelada antes, dentro do prazo, ou o desagrupamento é
  recusado com o motivo. Se já tem pagamento, o pagamento é estornado antes, com motivo, como no caso de
  desagrupar parcelas já pagas. Hoje o agrupamento não existe nesta tela ("Título de venda agrupada", acima); o Financeiro já não
  apaga título, só cancela. Falta decisão [W]: quem pode desfazer um grupo, e se um valor errado numa OS
  agrupada pode ser corrigido sem desfazer o grupo, com um lançamento de ajuste. Mexe em valor: Regra Mestre.
  - Pedido: P-150
  - Âncora: Casos 9, 19, 115 e 135 · Delphi `CODFINANCEIRO_GRUPO` · título não pode ser apagado, só cancelado (`Titulo`) · cancelar a nota e emitir outra (caso 84) · PR #10145
  - Fazer: Duas ações no grupo: desfazer o grupo inteiro e tirar uma OS do grupo, com permissão e motivo. O título do grupo é cancelado, e ao tirar uma OS nasce um título novo ligado ao antigo; nunca se apaga nem se reescreve o valor. Com nota emitida, cancelar a nota antes; com pagamento, estornar antes (caso 115). Histórico no grupo e em cada OS.
  - Hoje: miss | Não tem | O agrupamento ainda não existe no oimpresso (caso 19). Segundo o suporte, no sistema antigo esses clientes desfazem agrupamentos com frequência por erro de cadastro ou de valor
  - Comunicação visual: ok | Sim | várias OS do mesmo cliente cobradas juntas
  - Clientes: Zoom, Techpress, Mhundo
  - Etiquetas: valor, miss, cv, decisao
- **[BACKLOG]** Título de cada parte faturada `[V0]` — Dado uma venda de 1.000,00 faturada em duas
  partes (400,00 e 600,00), Então cada parte tem o seu título; cancelar a nota de uma parte cancela o
  título dela se ainda não estiver pago. Mexe em valor: Regra Mestre. Fonte: Omie (pedido parcial). Veio da tela de Contas a receber, aposentada (2026-10-23).
- **[BACKLOG]** Recebimento no cartão desconta a taxa da operadora `[V0]` — pedido de NewPrint e ArtLaser
  (2026-10-28). Dado uma venda de 1.000,00 recebida no crédito à vista, com taxa de 3% para essa operadora,
  bandeira e modalidade, Quando o recebimento é lançado, Então o título do cliente fica quitado pelo valor
  cheio; a taxa de 30,00 vira despesa de tarifa de cartão; e nasce um valor a receber da operadora de 970,00,
  previsto para a data do repasse (D+30). Hoje a baixa registra só que foi cartão (`cartao_credito` ou
  `cartao_debito`), sem taxa, operadora nem data do repasse. Falta decisão [W]: a taxa entra como despesa
  separada ou como baixa que reduz o recebido, como a retenção (US-FIN-072), e quem cadastra as taxas por
  operadora, bandeira, modalidade e número de parcelas. Mexe em valor: Regra Mestre.
  - Pedido: P-117
  - Âncora: Meio de baixa `cartao_credito` e `cartao_debito` (`fin_titulo_baixas`) · baixa por retenção como precedente (US-FIN-072) · TEF da maquininha com bandeira e NSU (US-SELL-075) · PR #10144
  - Fazer: Cadastro de taxa por operadora, bandeira, modalidade (débito, crédito à vista, parcelado) e número de parcelas. No recebimento por cartão, calcular a taxa e a data do repasse, quitar o cliente pelo valor cheio e criar o valor a receber da operadora pelo líquido.
  - Hoje: miss | Não tem | A baixa registra que foi cartão e tem campos de juros, multa e desconto, mas não tem taxa, operadora nem data do repasse
  - Comunicação visual: ok | Sim | cartão é forma de pagamento comum no balcão
  - Clientes: NewPrint, ArtLaser
  - Etiquetas: valor, miss, cv, decisao
- **[BACKLOG]** Venda parcelada no cartão vira parcelas a receber da operadora `[V0]` — NewPrint e ArtLaser
  (2026-10-28). Dado uma venda de 1.000,00 em 3 vezes sem juros no cartão, com taxa de 4% no parcelado em 3,
  Quando o recebimento é lançado, Então o cliente fica quitado; a taxa de 40,00 vira despesa; e nascem três
  valores a receber da operadora, de 320,00 cada, previstos para D+30, D+60 e D+90 (3 × 320,00 + 40,00 =
  1.000,00). O título do cliente não fica parcelado, porque ele já pagou tudo. Falta decisão [W]: a mesma do
  caso acima, e se a antecipação dos recebíveis, com taxa própria, entra agora ou depois. Mexe em valor:
  Regra Mestre.
  - Pedido: P-118
  - Âncora: Caso 117 · parcelas do título (`fin_titulos`) · precedente de baixa por retenção (US-FIN-072) · PR #10144
  - Fazer: Gerar um valor a receber da operadora por parcela do cartão, com o líquido e a data de cada repasse; o título do cliente não fica parcelado, porque o cliente já pagou tudo.
  - Hoje: miss | Não tem | Não existe valor a receber da operadora; parcelar no cartão hoje só pode ser registrado como uma baixa única ou como parcelas do próprio cliente
  - Comunicação visual: ok | Sim | parcelar no cartão é comum em pedidos maiores
  - Clientes: NewPrint, ArtLaser
  - Etiquetas: valor, miss, cv, decisao
- **[BACKLOG]** Conferir o repasse da operadora com o extrato do banco `[V0]` — NewPrint e ArtLaser
  (2026-10-28). Dado um valor a receber da operadora de 970,00 previsto para o dia 15, Quando o extrato traz
  o depósito da operadora, Então o sistema propõe casar o depósito com o previsto, um a um ou somados num
  repasse. Se a operadora pagou 968,00 porque cobrou mais taxa, a diferença de 2,00 aparece como divergência
  para alguém conferir; o sistema não ajusta sozinho. Repasse previsto que não chegou na data aparece como
  atrasado. Hoje a conciliação de extrato existe, com regras e pontuação, mas não há valor a receber da
  operadora para casar. Falta decisão [W]: conferir só pelo extrato ou também pelo arquivo da operadora, e
  quem pode aceitar uma diferença de taxa.
  - Pedido: P-119
  - Âncora: Conciliação de extrato com regras e pontuação de casamento (`ConciliacaoController`, `RegrasConciliacaoService`) · fluxo de Cobrança do Wagner (Pago → Conciliado) · casos 117 e 118 · PR #10144
  - Fazer: Casar o depósito da operadora com os valores previstos, um a um ou somados num repasse; mostrar diferença de taxa e repasse atrasado como pendência de conferência, com quem aceitou e por quê.
  - Hoje: part | Em parte | A conciliação de extrato bancário existe, com regras e pontuação, mas não há valor a receber da operadora para casar, então o depósito do cartão não tem com o que bater
  - Comunicação visual: ok | Sim | conferir o repasse das maquininhas é tarefa mensal
  - Clientes: NewPrint, ArtLaser
  - Etiquetas: valor, part, cv, decisao
- **[BACKLOG]** Tarifa do boleto pago não deixa o cliente devendo `[V0]` (2026-10-28). Dado um boleto de
  500,00 pago pelo cliente e um banco que cobra 2,50 por boleto liquidado, Quando o pagamento chega, pelo
  retorno do banco ou pela consulta da cobrança, Então o título fica quitado pelos 500,00 que o cliente pagou
  e a tarifa de 2,50 vira despesa bancária ligada ao boleto; no extrato o banco credita 497,50, ou credita
  500,00 e debita 2,50 à parte. A conta fecha: creditado + tarifa = pago pelo cliente. Hoje a baixa
  automática não separa a tarifa. Risco lido no código, sem teste: com o Asaas, a consulta da cobrança usa o
  valor já sem a tarifa (`netValue`) como valor pago, e o título pode ficar com a tarifa em aberto. Falta
  decisão [W]: a mesma da taxa do cartão. Mexe em valor: Regra Mestre.
  - Pedido: P-120
  - Âncora: Cobrança por boleto do PaymentGateway (Inter, Sicoob, C6, Asaas, CNAB) · baixa automática do título quando a cobrança é paga · conta "Tarifas e Taxas" no plano de contas · precedente da retenção (US-FIN-072) · PR #10144
  - Fazer: Quitar o título pelo valor que o cliente pagou e lançar a tarifa como despesa da cobrança, com o banco e o boleto de origem. A conta fecha: valor creditado + tarifa = valor pago pelo cliente.
  - Hoje: miss | Não tem | A baixa automática não separa a tarifa. Risco lido no código, sem teste: com o Asaas, a consulta da cobrança usa o valor já sem a tarifa como valor pago, e o título pode ficar com a diferença em aberto
  - Comunicação visual: ok | Sim | boleto é a forma de cobrança mais comum entre empresas
  - Etiquetas: valor, miss, cv, decisao
- **[BACKLOG]** Tarifa de registro e de baixa do boleto que não foi pago `[V0]` (2026-10-28). Dado um boleto
  registrado com tarifa de 1,80, que venceu sem pagamento e foi baixado com tarifa de 1,00, Quando o banco
  cobra essas tarifas, Então elas viram despesa bancária ligada ao boleto e ao cliente, mesmo sem receita;
  um boleto novo para o mesmo título lança a nova tarifa de registro. O financeiro vê quanto custou cobrar
  cada cliente. Hoje essas tarifas só aparecem no extrato, sem vínculo com o boleto. Falta decisão [W]:
  repassar o custo ao cliente (o cadastro tem `cobrar_custo_boleto`, trazido do sistema antigo, e nenhuma
  regra o lê) ou deixá-lo só como despesa. Mexe em valor: Regra Mestre.
  - Pedido: P-121
  - Âncora: Caso 120 · cancelamento e reemissão de cobrança no PaymentGateway · conta "Tarifas e Taxas" no plano de contas · PR #10144
  - Fazer: Lançar cada tarifa cobrada pelo banco (registro, baixa, protesto, alteração de vencimento) como despesa ligada ao boleto e ao cliente, inclusive no boleto não pago.
  - Hoje: miss | Não tem | As tarifas de registro e de baixa não são lançadas; só aparecem no extrato do banco, sem vínculo com o boleto
  - Comunicação visual: ok | Sim | boleto reemitido por atraso é comum
  - Etiquetas: valor, miss, cv, decisao
- **[BACKLOG]** Conferir as tarifas cobradas pelo banco com as combinadas `[V0]` (2026-10-28). Dado um contrato
  com o banco de 2,50 por boleto liquidado, Quando o extrato ou o retorno do banco traz 3,50 por boleto,
  Então a diferença de 1,00 por boleto aparece como divergência para alguém conferir e cobrar do banco; o
  sistema não ajusta sozinho. No fim do mês o financeiro vê o total de tarifas por banco e por tipo. Hoje a
  conciliação já reconhece a linha de tarifa do OFX, mas não há tarifa combinada para comparar nem vínculo
  da tarifa com o boleto. Falta decisão [W]: quem cadastra as tarifas combinadas e quem aceita uma diferença.
  - Pedido: P-122
  - Âncora: Conciliação de extrato com regras e pontuação (`ConciliacaoController`, `RegrasConciliacaoService`) · linha de extrato do tipo tarifa (`fee`, do OFX) · caso 119 · PR #10144
  - Fazer: Cadastro da tarifa combinada por banco e por tipo (registro, liquidação, baixa, protesto); casar cada tarifa do extrato com o boleto e marcar a que veio acima do combinado.
  - Hoje: part | Em parte | A conciliação de extrato existe e já reconhece a linha de tarifa do OFX, e as regras podem sugerir a classificação; não há tarifa combinada por banco para comparar nem vínculo da tarifa com o boleto
  - Comunicação visual: ok | Sim | empresa com mais de um banco de cobrança
  - Etiquetas: valor, part, cv, decisao

## Decisões pendentes [W]

Perguntas do documento "Casos de uso por tela" que só o [W] responde. Cada uma diz quais pedidos ela destrava.

- **[DECISÃO] D-13 · Taxa do cartão e tarifa do boleto: despesa à parte ou recebido menor?**
  - Estado: Em aberto
  - Texto: Os casos 117, 118 e 120 quitam o cliente pelo valor cheio e lançam a taxa ou a tarifa como despesa. O precedente da retenção (US-FIN-072) faz o contrário: a baixa registra o valor recebido.
  - Opção: Despesa à parte — O cliente fica quitado pelo valor cheio, a taxa vira despesa ligada à venda ou ao boleto, e nasce o valor a receber da operadora pelo líquido. É a proposta dos casos.
  - Opção: Baixa pelo líquido — Como na retenção: a baixa registra o que entrou e a diferença como desconto da operadora ou do banco. Mais simples, mas a tarifa não aparece como despesa.
  - Destrava: P-117, P-118, P-120
- **[DECISÃO] D-14 · A antecipação dos recebíveis do cartão entra agora ou depois?**
  - Estado: Em aberto
  - Texto: O caso 118 gera um valor a receber da operadora por parcela. Antecipar esses valores tem taxa própria e muda a data e o líquido de cada parcela.
  - Opção: Depois — Entra primeiro o parcelado, com os repasses nas datas da operadora; a antecipação vira um caso próprio.
  - Opção: Agora — O recebimento já permite antecipar, com a taxa da antecipação lançada como despesa.
  - Destrava: P-118
- **[DECISÃO] D-15 · Quem cadastra as taxas e tarifas combinadas e quem aceita uma diferença?**
  - Estado: Em aberto
  - Texto: Os casos 117, 119 e 122 pedem o cadastro da taxa por operadora, bandeira, modalidade e parcelas, e da tarifa por banco e tipo. Quando a operadora ou o banco cobra diferente do combinado, a diferença fica pendente até alguém aceitar ou cobrar.
  - Opção: Permissão própria no Financeiro — Uma permissão para cadastrar e outra para aceitar diferença, dadas por empresa; o aceite grava quem aceitou e por quê.
  - Opção: Só o administrador — O cadastro e o aceite ficam com o administrador da empresa, sem permissão nova.
  - Destrava: P-117, P-119, P-122
- **[DECISÃO] D-16 · O repasse da operadora é conferido só pelo extrato ou também pelo arquivo da operadora?**
  - Estado: Em aberto
  - Texto: O caso 119 casa o depósito com o valor previsto. O extrato mostra o valor creditado; o arquivo da operadora mostra venda a venda, com taxa e parcela, mas cada operadora tem o seu formato.
  - Opção: Só pelo extrato — Usa a conciliação de extrato que já existe; a diferença aparece no total do repasse.
  - Opção: Extrato e arquivo da operadora — Lê também o arquivo de cada operadora e mostra a diferença venda a venda, com uma leitura para cada operadora.
  - Destrava: P-119
- **[DECISÃO] D-17 · A tarifa do boleto não pago é repassada ao cliente?**
  - Estado: Em aberto
  - Texto: O caso 121 lança as tarifas de registro e de baixa como despesa ligada ao boleto e ao cliente. O cadastro do cliente tem "cobrar custo do boleto", trazido do sistema antigo, e nenhuma regra o lê.
  - Opção: Só despesa — A tarifa fica como despesa ligada ao cliente, e o financeiro vê quanto custou cobrar cada um.
  - Opção: Repassar quando marcado — Para o cliente com "cobrar custo do boleto", a tarifa entra no próximo título dele; os outros ficam só com a despesa.
  - Destrava: P-121
- **[DECISÃO] D-18 · Quem desfaz um agrupamento de OS, e um valor errado se corrige com ajuste?**
  - Estado: Em aberto
  - Texto: O caso 150 desfaz o grupo ou tira uma OS dele, cancelando o título antigo e criando outro, sem reescrever o valor no lugar.
  - Opção: Tirar a OS e reagrupar — Para corrigir um valor, a OS sai do grupo, é corrigida e volta. Com permissão própria e motivo. É a proposta.
  - Opção: Ajuste no grupo — Um lançamento de ajuste corrige o valor sem desfazer o grupo, também com permissão e motivo. Mais rápido, mas o título passa a ter um crédito ou débito à parte.
  - Destrava: P-150

## Como rodar a suíte
1. **Pest (MySQL real):** lane `financeiro-pest.yml` (check required `PHP / Pest (Financeiro · MySQL)`) — JUnit vira manifesto via `npm run casos:results` (merge per-UC).
2. **Cadência:** rodar ao fim de toda mexida no Financeiro. UC ❌ = regressão → lição + conserto.

## Pedidos de clientes

> Pedidos de clientes registrados com `node scripts/casos-backlog/novo.mjs`. Cada um aparece na
> página "Casos de uso por tela"; quando ganhar teste, vira caso de uso com id e a linha `Pedido de origem`.

- `[BACKLOG]` **Parcela migrada vencida há mais de 30 dias entra marcada para revisão do dono** `[V0]` `[T0]` — Dado
  uma parcela a receber migrada do Delphi, em aberto e vencida há mais de 30 dias na data do corte da
  migração, Quando a migração grava o título, Então ele entra em aberto marcado "a revisar (migrado)", fora da
  régua de cobrança e do aviso de atraso ao cliente, e aparece num filtro próprio do Financeiro agrupado por
  cliente; Quando o dono baixa, cancela ou confirma que segue em aberto, Então a marca sai e fica o registro
  de quem decidiu e quando; E o boleto pago que chegar pelo banco baixa o título normalmente (UC-FBOL-01). No
  Delphi são 553 parcelas nessa situação, de 112 clientes, de 2019 a 2026 (estudo
  06-sabor-brasil/04-casos-de-uso.md §4). Pedido de Sabor Brasil. Corte de 30 dias vencida na data da migração:
  decisão [W] 2026-12-08. Mexe em valor ou estoque: Regra Mestre.
  - Pedido: P-259
  - Âncora: UC-FUNI-01 · UC-FBOL-01
  - Fazer: A marca nova substitui a metadata.is_write_off_candidate do import-financeiro.py (hoje ninguém a lê); a régua (ReguaCobrancaJob) passa a ignorar as marcadas; filtro e decisão com autor no Financeiro. Depende de os títulos migrados terem cliente_id. Testes: 31 dias vencida no corte é marcada, 30 e 29 não; título marcado com vencimento em data de etapa da régua não é cobrado e o controle sem marca na mesma data é; baixar tira a marca e grava o autor; tenant 98 não vê as de outra empresa.
  - Hoje: gray | Descartado | Decisão [W] 2026-12-08: as parcelas migram do jeito que estão, sem marca nem revisão; a implementação (#12115) foi fechada sem merge
  - Clientes: Sabor Brasil
  - Etiquetas: valor, miss

## Trilha do tempo

- 2027-01-02 · [W+C] +UC-FUNI-52 e 53. Revalidado (G-6), por leitura do diff: em `Index.tsx` só mudou a largura de três colunas, para o botão Recebi caber em 1440. Nenhum outro UC foi reexecutado; last_run 2027-01-01 → 2027-01-02.
- 2026-12-24 · [CC] US-FIN-099: funções novas, desligadas por empresa. Com elas desligadas a tela não muda.

- 2026-12-11 · [CC] UC-FUNI-12..16 (usabilidade, pergunta de suporte): Espaço abre a gaveta de baixa; o lote pede
  confirmação; histórico e comentários vêm do servidor; saem a conciliação "100% match", a etapa "Conciliado" e o
  quadro de impostos fixos. Guias "? Resolver" e trilha de fechamento sem nome do time nem marcador de valor; o
  cancelar em lote não pede mais "estorne" (não há estorno nesta tela) — UC-FCAN-05 segue (texto do aviso mudou,
  o teste lê a constante). Nenhum cálculo, parsing ou payload de valor mudou; UC-FUNI-01..11 intocados.
- 2026-12-12 · [CC] UC-FMOT-01: o drawer do título a receber mostra o cartão do motor (Forja) abaixo do veredito, com as ações de sempre do motor, ou o aviso de título suspeito na conferência. Ligação só no front, por HTTP; nenhum PHP do Financeiro mudou.
- 2026-12-11 · [W+C] UC-FBT-17: "Gerar boleto" some do título previsto para Pix, dinheiro ou cartão; "Recibo" só com pagamento e com ícone de recibo, para não parecer "imprimir boleto".
- 2026-12-11 · [CC] UC-FBT-16: botão "PDF / 2ª via" no drawer do título, ao lado de "Copiar boleto", reaproveitando a rota da Cobrança (UC-COB-12). Service `BoletoPdfDosTitulos` decide `tem_pdf` numa consulta por página.
- 2026-12-10 · [W+C] UC-FCAN-01..06: título com pagamento não se cancela (decisão [W] "Sim, siga"). O cancelar em lote
  pula o título com baixa ativa e diz quantos pulou e por quê; lote só com pagos vira erro de validação. A confirmação
  da tela desabilita o Cancelar com a explicação. UC-F04 segue valendo (o quitado continua pulado).
- 2026-12-10 · [CC] QA das gavetas (UC-FUNI-11): criar, editar, baixar e ler boleto passam a usar o cabeçalho
  do DS (o `os-drawer-head` era escopado em `.fin-cowork` e não alcançava o portal), rótulo + erro anunciado por
  campo (`FinCampo`), rodapé fixo com um botão primário e spinner, tokens no lugar de `oklch` e `stone-*`,
  texto sem jargão. A gaveta de editar põe valor e vencimento logo após a descrição, como a de criar. Nova
  entrada `?novo=receber|pagar` abre a gaveta de criar (destino do hub `/financeiro/unificado/novo`, UC-NOV-01).
  Na própria Index: o "!" de anomalia na aba IA ganha texto para leitor de tela (antes só `title`), o campo
  "Motivo da rejeição" ganha rótulo, e três cores cruas viram token (`--color-destructive-fg`,
  `--color-warning-fg`, `--color-info-fg`).
  Nenhum cálculo, máscara, parsing ou payload mudou; UC-FUNI-01..10 intocados.
- 2026-12-10 · [W+C] UC-FUNI-09/10: a aba A receber ganha "Lembretes de cobrança" no `⋯` e Bruto · Retido ·
  Líquido na gaveta (vindos da Contas a Receber). Os outros UCs não mudam: o resto da tela é o mesmo.
- 2026-10-30 · [W+C] Decisões pendentes D-13, D-14, D-15, D-16, D-17, D-18 do documento "Casos de uso por tela", para casos marcados como decisão do [W] que não tinham pergunta.
- 2026-10-30 · [W+C] UC-F01 ganha a exceção da bonificação (P-154): venda bonificada não gera título. O teste do UC-F01 não mudou.
- 2026-10-29 · [W+C] Pedido P-154: UC-FBON-01..05 (bonificação não vira título a receber), provados por `BonificacaoSemTituloContratoTest` na lane financeiro-pest.
- 2026-10-29 · [F+C] Caso 150 ligado ao documento "Casos de uso por tela" (Pedido P-150). Nenhum caso nem teste mudou.
- 2026-10-29 · [F+C] Casos 117 a 122 ligados ao documento "Casos de uso por tela" (Pedidos P-117 a P-122). Nenhum caso nem teste mudou.
- 2026-10-29 · [F+C] Caso 115 ligado ao documento "Casos de uso por tela" (Pedido P-115). Nenhum caso nem teste mudou.
- 2026-10-28 · [F+C] Backlog: desagrupar parcelas já pagas não apaga o pagamento nem o histórico (pedido de Zoom, ArtLaser, Vargas e Max Comunicação). Sem id.
- 2026-10-28 · [F+C] Backlog: taxa e conciliação do cartão (pedido de NewPrint e ArtLaser) e tarifas do boleto pago, do não pago e cobradas a mais. Sem id.
- 2026-10-28 · [F+C] Backlog: desfazer ou corrigir o agrupamento de OS (pedido de Zoom, Techpress e Mhundo). Sem id.
- 2026-10-23 · [M+C] Backlog vindo da tela de Contas a receber (aposentada): total do serviço, retido e recebido; título de venda agrupada; título de cada parte faturada. Sem id.
- 2026-07-27 · [CC] onda `sdd-from-source` (passo 5 · Onda 2): nasce o **SDD do módulo**
  (`memory/requisitos/Financeiro/SDD-tela-financeiro-v1.0.md` — o Financeiro tinha 0 CU) e os UC de
  contrato da baixa **UC-FUNI-01..04** (`[V0]`/`[T0]`), derivados de `§6.1 CU-FIN-02..05`, com teste novo
  `BaixaConservacaoValorContratoTest` na allowlist da lane. Nenhum status promovido a ✅ — o veredito é
  da lane (G-7). **2 drifts registrados, não escondidos:** (a) os `it()` dos UC legados usam id no formato
  `UC-F0N`, que a régua estrita do `requisitos-status.mjs` (`UC-[A-Z0-9]{2,10}-\d{2,3}`) **não enxerga** —
  por isso a porta imprimia *"casos.md existe mas não declara nenhum UC"* para esta tela e acusava
  US-FIN-031/038 como "entregue sem contrato"; **não renomeei** porque UC-F01..03 são citados por
  `tests/Feature/TravaSegunda/RetencaoLoopE2ETest.php`, fora da área deste chip. (b) o `it()` do
  `UnificadoBaixaDialogGuardTest` **G3** ainda se chama *"reduz valor_aberto e marca parcial"* embora o
  corpo asserte o SPLIT correto — descrição stale, corpo certo.
- 2026-07-13 · [Codex] revalidado (bump `last_run`): criação por empty state e por Cmd+K deixam de navegar para a rota legada e abrem o mesmo `TituloCreateSheet` do menu “Novo título”. Os UCs F01..F04 continuam sendo provas backend (venda→título→caixa e lote); a nova prova de intenção da tela é o contrato com cinco fluxos, validado pelos auditores estático e adversarial. Nenhum status ✅ foi promovido sem teste verde.
- 2026-06-11 · [CL] criado na Onda Q2 (mandato ONDAS-QUALIDADE): UC-F01..03 espelham o RetencaoLoopE2ETest (CU-3→CU-5) no manifesto G-7; RetencaoLoop entrou na allowlist do financeiro-pest + JUnit artifact.
- 2026-06-16 · [CL] revalidado (bump last_run) na onda "Financeiro adversário Wave 1": mudança é só de UI no hero/audit trail (% pt-BR + cor de saldo negativo); UC-F01..03 são do fluxo backend venda→título→caixa, intocados — seguem ✅ pelo mesmo RetencaoLoopE2ETest.
- 2026-06-18 · [CL] revalidado (bump last_run): migração do header pro `<PageHeader>` canon (#2947) — mudança só de chrome do header (Zona R preservada: 3 lentes + divisor + FinanceiroSubNav + dropdown "Novo título"); UC-F01..03 são do fluxo backend venda→título→caixa, intocados — seguem ✅ pelo mesmo RetencaoLoopE2ETest.
- 2026-07-06 · [CL] revalidado (bump last_run): fix de cor do primary "Novo título" (style inline roxo 295 canon, ADR 0190 — corrige botão ghost/magenta pego no diff prod×protótipo). Mudança puramente cosmética (1 `style` no botão do header); UC-F01..03 são do fluxo backend venda→título→caixa, intocados — seguem ✅ pelo mesmo RetencaoLoopE2ETest.
- 2026-07-06 · [CL] revalidado (bump last_run): filtro de campo de data `<select>` → segmentado (fidelidade protótipo [W] — "iguale o filtro de data ao segmented"). Contrato backend `data_campo` INTACTO (mesmo `aplicar({data_campo})`), só troca o controle visual; some 1 `<select>` nativo (ds/no-native-select). UC-F01..03 (fluxo backend) intocados — seguem ✅ pelo RetencaoLoopE2ETest. A cobertura do `data_campo` é o `UnificadoDataCampoTest` (Pest GUARD), inalterado.
- 2026-07-06 · [CL] revalidado (bump last_run): rótulo da ação de baixa "Receber/Pagar" → "✓ Recebi/Paguei" (1ª pessoa, fidelidade protótipo [W] — "sim eu quero o recebi/paguei"). 2 lugares (tabela por linha + footer do drawer), só o texto do botão; ação `onBaixar`/`openBaixa` inalterada (abre a FinBaixaSheet). UC-F01..03 (fluxo backend) intocados — seguem ✅ pelo RetencaoLoopE2ETest.
- 2026-07-06 · [CL] revalidado (bump last_run): pacote fidelidade+D-14 ([W] "arrume"): (a) `aplicar()` ganha `only:[kpis,lancamentos,pagination,filters,periodLabel]` + controller lazy-fica contas/categorias/planosConta/agingBreakdown em closures — PARTIAL reload de verdade, mata o "recarrega a página inteira" (anti-padrão do sistema); Pest full-request avalia closures normal (mesma resposta), `UnificadoDataCampoTest`/`UnificadoLentesGuardTest` inalterados. (b) setas do mês viram SVG lucide ChevronLeft/Right (proto). (c) barra de filtro em 2 LINHAS (linha 1 = Filtrar-por+PeriodBar; linha 2 = chips/contas/plano/busca — ordem do proto). Medido: título da linha (12.5px/500) e formato do footer JÁ eram idênticos ao proto (a diferença percebida era dado real em CAPS + valores reais). UC-F01..03 (fluxo backend) intocados — seguem ✅ pelo RetencaoLoopE2ETest.
- 2026-07-06 · [CC] US-FIN-031 bulk actions ENTREGUE: novo UC-F04 (ações em lote) com GUARD real `UnificadoBulkGuardTest` (entrou na allowlist do financeiro-pest). Endpoint genérico `POST /unificado/bulk` (baixar/categoria/plano_conta/cancelar/exportar_csv) — ownership Tier 0 de TODOS os ids (422 fail-closed), limite 500, audit trail Activity `bulk_*` com {action,ids,count,total}. Footer bulk ganha Plano lote + Cancelar lote (Sheet destrutivo com "N títulos totalizando R$ X" ANTES de aplicar — REGRA MESTRE valor) + Exportar CSV; "Marcar pago/recebido" migra do loop de N POSTs pro endpoint bulk (1 request). Categorizar lote migrado pro mesmo endpoint (rota antiga preservada back-compat). UC-F01..03 (fluxo backend venda→título→caixa) intocados — seguem ✅ pelo RetencaoLoopE2ETest.
- 2026-07-07 · [CC] revalidado (bump last_run): dark-mode legível — ~99 classes de tema-claro fixas (`text-stone-*`/`bg-stone-*`/`border-stone-*`/`bg-white`) → tokens shadcn dark-aware (`text-foreground`/`text-muted-foreground`/`border-border`/`bg-muted`/`bg-card`). SÓ cor (diff toca apenas strings de `className`; zero lógica/valor — REGRA MESTRE n/a). Prova ao vivo browser MCP: remap nas classes reais de 1312 elementos → tabela inteira legível no dark (antes: thead/colunas invisíveis, escuro-no-escuro). UC-F01..04 (fluxo backend + bulk) intocados — seguem ✅ por RetencaoLoopE2ETest + UnificadoBulkGuardTest.
- 2026-07-10 · [CC] revalidado (bump last_run): pacote fidelidade proto (mandato [W] "zerar diferenças", charter v19) — (a) rodapé/toggles dark theme-aware (`white`→`var(--surface)` em fin-cowork.css; emoji 🗄→lucide Archive); (b) ícones opt-in nas abas da subnav; (c) segmented 12.5px/500/600 + sombra do ativo; (d) IBM Plex Mono nos números (KPI/Valor/rodapé); (e) doc-chip inline NFe/Doc (dado do payload, zero backend). SÓ apresentação (className/CSS/ícone; zero lógica/valor/rota — REGRA MESTRE n/a). UC-F01..04 (fluxo backend + bulk) intocados — seguem ✅ por RetencaoLoopE2ETest + UnificadoBulkGuardTest.
- 2026-07-09 · [CC] revalidado (bump last_run): fix "duas cores" no header/footer da lista ([W] screenshot anotado) — remove o tint `bg-muted/30` do `<thead>` e `bg-muted/40` do rodapé de paginação, que no dark liam mais escuros que o card (2ª cor emoldurando topo/fim). Agora header/footer herdam a cor do card (1 cor), separados só pela régua `border-b`/`border-t`. SÓ cor/className (diff = 2 classes removidas; zero lógica/valor — REGRA MESTRE n/a). UC-F01..04 (fluxo backend + bulk) intocados — seguem ✅ por RetencaoLoopE2ETest + UnificadoBulkGuardTest.
- 2026-07-14 · [CC] US-FIN-038 PR1/3 (Visão Unificada): novo **UC-F05** — pill "Conta indefinida" na coluna Conta (linha + drawer) quando a baixa tem `conta_bancaria_id NULL` (ADR 0175), CTA pra cadastro de conta. Backend `shapeTitulo.conta_indefinida` (booleano de exibição; zero valor/estoque — REGRA MESTRE n/a). GUARD real `UnificadoContaIndefinidaGuardTest` (G1 null→pill · G2 vinculada→sem pill · G3 sem baixa→sem pill) na allowlist financeiro-pest. ContasReceber/Cobranca herdam o componente nas PRs 2/3 (US-FIN-038 segue `doing`). UC-F01..04 intocados.
- 2026-08-08 · [CC] revalidado (bump `last_run`): 1 palavra de COMENTÁRIO — a referência ao
  `FinanceiroPrimaryButton` (shim deletado neste PR) passou a apontar `PageHeaderPrimary`. O botão
  "Novo título" desta tela NÃO mudou (segue o fix inline de 2026-07-07). UC-F01..03 são do fluxo
  backend venda→título→caixa, intocados — seguem ✅ pelo mesmo RetencaoLoopE2ETest.
- 2026-09-25 · [CL] revalidado (bump `last_run`): thread 07 do playbook financeiro — só acabamento do drawer.
  Index.tsx: `.fin-ai-panel` ganha a classe `fin-curadoria` (pra fin-ia.css alcançar o portal) e o glifo ✦ da aba IA vira
  o ícone `Sparkles`. Nenhum UC cobre a aba IA nem o ícone; UC-F01..05 e UC-FUNI-01..04 são de fluxo/backend e seguem
  intocados (nenhum handler, prop ou texto de ação mudou).
- 2026-10-13 · [CL] revalidado (bump `last_run`): thread 11 do playbook financeiro — o vínculo `#BL-N` (linkify do
  título e chip "Boleto #N" da lente Vínculos, `Index.tsx:803` + `FinCrossLinkify.tsx:32`) passa a levar a
  `/financeiro/cobranca` em vez de `/financeiro/boletos/N`, que não tem rota. Só o destino do clique muda.
  Varredura dos UCs deste arquivo por `BL-`, vínculo, linkify, xlink, cobranca e boleto: nenhum UC cobre o
  vínculo (o único casamento é o nome de região "ocr-boleto", que é outra coisa). UC-F01..05 e UC-FUNI-01..04
  seguem intocados. O destino fica fixado por `Onda7OutputR3Test.php:47-48`.
- 2026-12-03 · [M+C] revalidado (bump `last_run`): decisão [W] de 2026-12-03 — no tema escuro o botão principal
  clareia para o `--accent` 0,70. `Index.tsx`: o "+ Novo título" troca a cor fixa 0,55 por `var(--accent)` (no claro
  segue 0,55); `fin-cowork.css`: o `--accent` da gaveta passa a ler `--color-primary`. Só cor; nenhum handler, prop,
  rota ou texto mudou. Nenhum UC deste arquivo cobre a cor do botão; UC-F01..05 e UC-FUNI-01..04 seguem intocados.
- 2026-12-08 · [W+C] Pedido P-259 "Parcela migrada vencida há mais de 30 dias entra marcada para revisão do dono" (Sabor Brasil), registrado com casos-backlog/novo.mjs. Sem id de UC.
- 2026-12-08 · [W+C] P-259: corte passa de 30 para 90 dias (decisão [W]); no Delphi, 514 parcelas de 110 clientes.
- 2026-12-08 · [W+C] P-259: corte volta a 30 dias, por decisão [W] no mesmo dia ("deixa como era antes").
- 2026-12-08 · [W+C] P-259 descartado pelo [W]: as parcelas migram do jeito que estão, sem alteração nossa; #12115 fechado sem merge.
- 2026-12-23 · [M+C] Revalidado contra a tela de 2026-12-23 (#13245: o botão de baixa da conta a pagar fica desligado sem aprovação, e a rejeitada ganha "Pedir aprovação de novo"). Não toca o desconto concedido nem a baixa a receber dos UC-FDC/FJV; `last_run` passa a 2026-12-23.
- 2026-12-22 · [M+C] UC-FDC-01..04: baixa por desconto concedido (decisão 2026-12-22). Quita o título e a venda, fica fora do caixa e do recebido, e entra na DRE como "Descontos concedidos" em Deduções. O comando `financeiro:abater-sobra-como-desconto` abate a sobra de centavos das vendas indicadas. Prova: `BaixaPorDescontoTest`.
- 2026-12-21 · [M+C] Revalidado contra a tela de 2026-12-18 (#12700, UC-JUNICA-65): a mudança só abre a conta a pagar preenchida pela Jana e não toca os casos de baixa, caixa e jornada da venda.
- 2026-12-21 · [M+C] UC-FJV-04: a venda gravada com uma parte paga deixava o pago fora do título (o pagamento entra antes de o título existir e o replay só valia para venda paga). Agora o título a receber recebe as baixas dos pagamentos que já existem. O replay só baixa pagamento que cabe no aberto (UC-FJV-05), para não contar em dobro o que já foi baixado por compensação de devolução. As vendas antigas se regularizam pelo comando `financeiro:baixar-pagamentos-sem-baixa` (UC-FJV-06, simula por padrão). Prova: `JornadaVendaRecebimentoContratoTest`.
- 2026-12-09 · [W+C] UC-FJV-01..03: jornada venda a prazo → recebimento pelo caminho real (pagamento + venda gravada como paga), com a D2 desligada e ligada. Achado do roteiro de usabilidade: com a D2 desligada, a venda recebida deixa o título cancelado, não quitado. Prova: `JornadaVendaRecebimentoContratoTest`. Nenhum comportamento mudou.
- 2026-12-14 · [W+C] Decisão [W]: valor de título mudado por quem não é o dono espera o dono confirmar no celular (tela do motor). A gaveta Editar mostra o aviso "Valor novo … espera o dono confirmar" e a lista traz `valor_pendente`; até a confirmação o título fica com o valor atual. Casos UC-MOTOR-410..412 em `Forja/Motor/Index.casos.md`, prova `ConferenciaFinanceiroSimulacaoTest`.
- 2026-12-24 · [W+C] UC-FBT-18..20: cobrança com valor antigo. O boleto cheio pago depois de uma parte recebida baixa só o que falta, a mesma dívida não ganha duas cobranças e o Pix ou boleto com outro valor não vai ao cliente. Prova: `CobrancaComValorAntigoContratoTest`.

## UC-FBTLIN-01 · Link para o cliente pagar a parcela
- **Persona:** financeiro da loja
- **Aceite:** Dado um título a receber em aberto e a chave ligada · Quando clica em "Link para pagar" · Então vê a mensagem com valor, vencimento e endereço, até quando vale, e copia ou abre no WhatsApp; recusado, lê o motivo
- **Teste:** `tests/js/fin-link-de-pagamento.test.tsx`
- **Regressão que defende:** link que existia no servidor sem ninguém conseguir gerar pela tela
- **Status: ⬜** (contrato nasce neste PR)
