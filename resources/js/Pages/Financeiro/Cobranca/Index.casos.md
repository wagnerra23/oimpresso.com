---
id: resources-js-pages-financeiro-cobranca-index-casos
casos: Cobrança · /financeiro/cobranca
irmaos: charter ao lado (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2026-12-31"
---

> ℹ️ **`last_run` segue 2026-12-31 (G-6): conserto do UC-COB-34; o `Index.tsx` não muda.** Conferidos na tela em produção, com um boleto do C6 de teste: UC-COB-32 (PDF), UC-COB-33 (em aberto) e UC-COB-36 (conta) funcionam; o UC-COB-34 falhou e é o conserto deste PR. Os demais foram relidos, não reexecutados.
> ℹ️ **`last_run` 2026-12-30 → 2026-12-31 (G-6): nascem UC-COB-38..40 (aviso de Pix junto e com falha).** A tela mudou no #13776; os 9 arquivos de teste de tela da Cobrança foram rodados de novo sobre ela (56 verdes). Os testes de servidor rodam na lane.
> ℹ️ **`last_run` segue 2026-12-30 (G-6): nascem UC-COB-26 e 37 (cancelar pelo detalhe e o Pix do Inter).** O detalhe tem um botão de cancelar só, em qualquer banco. Os demais UCs foram relidos, não reexecutados.
> ℹ️ **`last_run` segue 2026-12-30 (G-6): nascem UC-COB-32..36 (C6 no detalhe e conta certa).** No `Index.tsx` muda só a permissão de cancelar, que passa para o detalhe. Os demais UCs foram relidos, não reexecutados.
> ℹ️ **`last_run` 2026-12-29 → 2026-12-30 (G-6): nascem UC-COB-27..31 (cancelar).** O `Index.tsx` não muda; a regra é do servidor e vale também para o aplicativo. Os demais UCs foram relidos, não reexecutados.
> ℹ️ **`last_run` 2026-12-24 → 2026-12-29 (G-6): nasce UC-COB-25.** O `Index.tsx` mudou no #13426 (UC-COB-24). Os demais UCs foram relidos, não reexecutados.
> ℹ️ **`last_run` 2026-12-24 → 2026-12-29 (G-6): nasce UC-COBJ-08.** O `Index.tsx` mudou no #13426 (atalho e faixa dos arquivos do Inter, já no UC-COB-24); este PR não mexe na tela. Os demais UCs foram relidos, não reexecutados.

> ℹ️ **`last_run` 2026-12-22 → 2026-12-23 (G-6): nasce UC-COB-22.** O aviso de pagamento sem título ganha o motivo "Cobrança estava cancelada". Os demais UCs não mudam.

> ℹ️ **`last_run` segue 2026-12-22 (G-6): detalhe e "Nova cobrança" passam ao `Sheet` do DS.** No `Index.tsx` muda só o Esc (UC-COB-21). Rota, dado enviado e cálculo não mudam.

> ℹ️ **`last_run` 2026-12-21 → 2026-12-22 (G-6): só COR.** As cores fixas da tela, da gaveta e das folhas viram tokens do DS, com par escuro. Zero handler, prop, rota, cálculo ou copy alterado.

<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-COB-20; os demais UCs não mudam. -->

> ℹ️ **`last_run` 2026-09-23 → 2026-10-07 (G-6), e o que mudou NÃO foi comportamento.**
> O playbook telas-soltas (thread 01) acrescenta 7 atributos `data-contract` (`cob-*`) nos blocos que já existiam, mais um `div` embrulhando o `FinanceiroSubNav` para a âncora `cob-nav` para o contrato
> `governance/design/contracts/cobranca.contract.json`. Zero handler, zero dado, zero copy. Nenhum UC afirma âncora;
> **nenhum UC foi reexecutado** — o bump é o trio reconciliado com a tela nesta data.

> ℹ️ **`last_run` 2026-09-11 → 2026-09-23 (G-6) — FIN-5: o que mudou na tela foi só FORMA do cabeçalho e do funil.**
> Em `Index.tsx`: título "Cobrança" sem o sufixo " · Boletos e PIX"; o subtítulo passa a ser o contexto do protótipo
> ("Mês Ano · Empresa" + filtros ativos) no lugar de "N em aberto · gestão de remessa…"; "Resumir mês", "Gateways" e
> "Remessa/Retorno" saem do menu ⋯ e ficam visíveis ao lado de "Nova cobrança" — mesmos handlers. O título do funil
> nomeia o mês ("Funil de cobrança · setembro 2026"), derivado de `today`, a data do servidor. Zero cálculo, prop, rota
> ou handler alterado. O E2E `CobrancaIndexTest` (UC-COB-02) foi **reescrito** para o rótulo novo, não desligado.
> **Nenhum UC foi reexecutado**: o bump registra que o trio foi reconciliado contra o `.tsx` novo.

> ℹ️ **`last_run` 2026-08-17 → 2026-09-11 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.tsx` no [#7224](https://github.com/wagnerra23/oimpresso.com/pull/7224) foi **1 linha(s) de COMENTÁRIO** —
> o path do protótipo (`prototipo-ui/cowork/…` → `prototipo-ui/cowork/Wagner/…`, topologia por dono da ADR 0397).
> Zero JSX estrutural, zero handler, zero prop, zero copy alterada (verificado: `git diff origin/main...HEAD -- resources/js/Pages/Financeiro/Cobranca/Index.tsx`
> só tem linhas iniciadas por `//`, `*` ou `{/*`). **Nenhum UC desta tela foi reexecutado nem revalidado**; o bump é o que o campo
> significa na prática (*trio reconciliado com a tela nesta data*), não afirmação de re-run — mesmo tratamento do #6913.

# Casos de uso — /financeiro/cobranca

> **Status:** ✅ passa (prova no manifesto) · 🧪 prova existe mas o `it()` ainda **não cita o id** (G-2 — corrigir no mesmo PR) · ⬜ sem prova · ❌ quebrou.
>
> Redigido pelo [CC] em 2026-08-17 a partir do charter da tela + do protótipo Cowork. Regra G-2 ([ADR 0264]) respeitada: comportamento **sem teste** fica em **[BACKLOG] sem id** — `UC-*` órfão quebra o `casos-gate`.

Personas: **Eliana [E]** + **Larissa [Cliente Piloto]**. Tela de acompanhamento (read-only); emissão vive em POST dedicado.

## UC-COB-01 — "Quem pagou hoje? O que vence amanhã?"
Status: 🧪 (`CobrancaControllerTest` — shape `cobrancas/kpis/funil/contas/gateways/filtros` · em quarentena na lane financeiro-pest em 2026-09-03 — estado vivo em `.github/financeiro-pest-quarantine.list`; eixo RENDER em `CobrancaIndexTest` — Browser)
Quando Eliana abre a tela · Então vê o funil (1ª etapa "Em aberto" com quantidade e valor — o único lugar dela desde 2026-12-09, decisão [W]) e os KPIs (Pago no mês · Vencido · e o contextual só com filtro de PIX Automático ou SaaS — desde 2026-12-11, `UC-COB-16`) e a tabela densa por vencimento com pagador, chip composto gateway+tipo, conta destino, nosso nº, valor e status com ícone.

## UC-COB-02 — Funil de 5 etapas espelha o estado real
Status: 🧪 (`CobrancaControllerTest` — funil `aberto/lembrete/cobranca_ativa/vencido_5d/protesto` · em quarentena na lane financeiro-pest em 2026-09-03 — estado vivo em `.github/financeiro-pest-quarantine.list`; eixo RENDER + concordância funil×KPI em `CobrancaIndexTest` — Browser)
As 5 etapas somam as cobranças do período; "Protesto" é derivação de UI (sem job real — Non-Goal declarado).
Resíduo: nenhum dos dois prova a ARITMÉTICA da soma — o servidor prova o shape, o Browser prova que "Em aberto" aparece uma vez só, como 1ª etapa do funil, com quantidade.

## UC-COB-03 — O servidor filtra pela querystring; o cliente restaura a preferência salva
Status: 🧪 eixo CLIENTE (`tests/js/cobranca-filtros-deeplink.test.tsx` — 8 casos vitest, mordida provada por mutação; **não é ✅ por um motivo declarado, não por falta de prova:** o manifesto G-7 (`scripts/casos-test-results.json`) é alimentado por `casos-results-publish`, que colhe **JUnit das lanes Pest** — vitest não é colhido hoje, então nenhum spec JS consegue carimbar ✅. O `casos-gate` me barrou nisso e ele está certo: colar run id na prosa não conta) · 🧪 eixo SERVIDOR (`CobrancaControllerTest` — filtro por status/tipo/gateway/conta/origem via querystring · em quarentena na lane financeiro-pest em 2026-09-03 — estado vivo em `.github/financeiro-pest-quarantine.list`)
Dado que Eliana abre `/financeiro/cobranca?status=vencida` · Quando a tela monta · Então **o servidor** devolve só as vencidas, e **o cliente** aplica por cima a preferência salva em `localStorage` dos 5 filtros do charter (`tab` · `tipo` · `gateway` · `account` · `origem`) — que **vence a querystring**. `busca` é a exceção: não persiste e vem só da URL.

**Redigido a partir do desfecho da contestação de 2026-09-03 — a redação anterior ("Trocar tab/chip/dropdown reflete na URL e a volta pela URL reproduz a visão") era FALSA nas duas metades e foi substituída, não afrouxada:**

- **Metade 1 — "reflete na URL": não existe mecanismo.** Varredura contada nos **11 de 11** arquivos de `Pages/Financeiro/Cobranca/`: os únicos `router.*` são dois `router.visit('/settings/payment-gateways')` (navegação para outra tela) e um `router.post('/financeiro/cobranca/emitir')` (submit). Zero `router.get`/`reload`, zero `window.history`/`pushState`/`replaceState`, zero `URLSearchParams`, zero `location`. Trocar tab/chip/dropdown **nunca** escreveu na URL — não é bug sutil, é ausência.
- **Metade 2 — "a volta pela URL reproduz a visão": o `localStorage` vence.** `lsGet(key, def)` ([`_lib/cobranca-shared.ts:461`](_lib/cobranca-shared.ts)) só devolve o default quando a chave está **ausente**; havendo valor salvo, ele ignora `filtros.*` (que é a querystring lida pelo `CobrancaController`). Provado por execução, não por leitura.
- **Quem é o perdedor:** o UC, não o `.tsx`. O charter (lei) §Estado, linha 45, **exige** a persistência: *"Persistência localStorage: namespace `oimpresso.financeiro.cobranca.*` (tab, tipo, gateway, account, origem)"* — os cinco exatos que o código persiste. O código **cumpre a lei**; o UC anterior prometia um comportamento que o charter nunca pediu. Por isso nada foi mudado em `Index.tsx` (regra de precedência de `memory/proibicoes.md`: corrigir o perdedor).

**Recibo (execução, não leitura):** `npx vitest run tests/js/cobranca-filtros-deeplink.test.tsx` → **8 passed**. Mordida provada por mutação: dando precedência à querystring nos 5 `useState` do `Index.tsx:75-79`, os 2 casos do achado ficam **vermelhos** (a linha reaparece) e os 6 restantes seguem verdes; o `.tsx` foi restaurado byte-idêntico (`git status` limpo) e o verde reconfirmado. O controle positivo do próprio spec fecha o par: **sem** `localStorage`, o mesmo `?status=vencida` **mostra** a linha.

## UC-COB-04 — Cobrança paga cria o título no caixa
Status: 🧪 (`OnCobrancaPagaCreateFinanceiroTituloTest`)
Dado cobrança emitida · Quando o gateway confirma o pagamento · Então nasce/quita o título correspondente no Financeiro com a **forma realizada** (read-only na Unificada).

## UC-COB-05 — Boleto/PIX emitido tem artefato conferível no drawer
Status: 🧪 (`BBApiDriverTest` — o banco devolve linha digitável e código de barras, e o PDF só sai se o código de barras bate com o calculado)

> 2026-12-10: a prova era o `BoletoMockEmissaoTest`, que testava a emissão antiga do Financeiro (`CnabDirectStrategy`). Essa emissão não tinha chamador e foi removida; ele estava em quarentena, com 0 asserções. A prova passa a ser a emissão viva, do PaymentGateway.
Boleto mostra linha digitável + código de barras; PIX mostra BR Code; cartão mostra last4 — cada tipo com seu drawer condicional.

## UC-COB-06 — Webhook do banco é idempotente
Status: 🧪 (`Onda26InterWebhookIntegrationTest`, `ProcessAsaasPixWebhookListenerTest`)
Re-entrega do mesmo webhook não duplica baixa nem título.

## UC-COB-07 — Tier 0, read-only e sem side-effect no render
Status: 🧪 (`CobrancaControllerTest` — global scope + GET não muta · em quarentena na lane financeiro-pest em 2026-09-03 — estado vivo em `.github/financeiro-pest-quarantine.list`)
Abrir a tela não dispara e-mail/WhatsApp, não chama API de gateway e não enxerga outro business ([ADR 0093]). Redirect 301 de `/financeiro/boletos` preservado.

## UC-COB-08 — Boleto pago que não baixou nenhum título aparece para o financeiro decidir
Status: 🧪 (`CobrancaPagamentosSemDestinoTest` · US-FIN-089)
Dado um boleto pago cujo título já estava quitado ou cancelado, ou sem conta bancária para a baixa · Quando o financeiro abre a Cobrança · Então vê um aviso recolhido, de uma linha, "N boletos pagos que não baixaram nenhum título · R$ total" (desde 2026-12-09, decisão [W]); ao clicar em "Ver pagamentos" (`aria-expanded`), vê cada um com data, cliente, título, motivo e valor; o número do título abre o título na Visão Unificada (sem título, sem link). Só da própria empresa; os já resolvidos não entram; abrir a tela não muda nada. Sem pendência, o aviso não aparece.

## UC-COB-09 — Aplicar o pagamento sem título em outro título a receber
Status: 🧪 (`PagamentoSemDestinoAcoesContratoTest` · US-FIN-089)
Dado um boleto pago que não baixou nenhum título · Quando o financeiro escolhe "Baixar em outro título" e um título a receber aberto da própria empresa (o mesmo cliente aparece primeiro) · Então a baixa entra nesse título na conta bancária da cobrança (sem conta resolvida, ele escolhe uma conta da própria empresa), com principal = menor entre o aberto e o pago, sem juros; o que passar do aberto continua no aviso com o valor que falta. A baixa grava a cobrança de origem; a pendência registra quem decidiu, quando e o título/baixa de destino. Duplo clique não baixa duas vezes. Exige a permissão de baixa do contas a receber.

## UC-COB-10 — Devolver ao cliente o pagamento sem título
Status: 🧪 (`PagamentoSemDestinoAcoesContratoTest` · US-FIN-089)
Dado um boleto pago que não baixou nenhum título · Quando o financeiro escolhe "Devolver ao cliente" · Então o dinheiro que entrou fica registrado (título a receber quitado com baixa na conta da cobrança) e nasce um título a PAGAR ao cliente, aberto, no valor que faltava destinar. Nada sai do banco sozinho: a devolução é paga pelo contas a pagar. A pendência fecha com quem decidiu, quando e o título a pagar. Exige a permissão de baixa do contas a receber.

## UC-COB-11 — Cobrança emitida que venceu há mais de 5 dias conta como vencida
Status: 🧪 (`CobrancaVencidaPorDataContratoTest` · US-FIN-090)
Dado uma cobrança emitida cujo vencimento passou há mais de 5 dias e que o banco nunca marcou como vencida (cobrança importada, sem banco ligado) · Quando Eliana abre a tela · Então ela aparece com status Vencida, soma no KPI "Vencido" e em "Vencidos há mais de 5 dias" do funil, sai de "Em aberto", e os filtros Vencidas e Em aberto seguem a mesma regra. Até 5 dias de atraso ela segue em "Cobrança ativa". A regra é só de leitura: nada é gravado, e o status que o banco mandar continua valendo.

## UC-COB-12 — Baixar ou reimprimir o PDF do boleto (2ª via) pelo painel
Status: 🧪 (`CobrancaBoletoPdfContratoTest` — rota, 404 de outra empresa, 403, `tem_boleto_pdf` sem vazar URL/caminho · `tests/js/cobranca-drawer-boleto-pdf.test.tsx` — botão no painel)
Pedido [W] 2026-12-11: *"Consigo reimprimir boleto pelo financeiro?"* → *"Sim, faça o botão"*.
Dado um boleto emitido que tem PDF · Quando Eliana abre o painel da cobrança · Então vê **"Baixar PDF / 2ª via"**, que abre o PDF em nova aba quantas vezes ela quiser: boleto de gateway (Asaas, Inter) vai para o PDF que o banco devolveu; boleto por arquivo (CNAB/BB) baixa o PDF salvo da empresa. Boleto sem PDF e PIX não mostram o botão. Basta a permissão da tela (`financeiro.dashboard.view`), não a de configurações. Cobrança de outra empresa responde 404 sem dizer que existe; arquivo fora da pasta da empresa não é servido. Só leitura: não chama o banco nem grava nada.

## UC-COB-13 — O aviso do banco dá baixa sozinho, com o valor que o banco diz
Status: 🧪 (`Modules/PaymentGateway/Tests/Feature/AvisoDoBancoDaBaixaTest` — 6 casos, verdes no CT 100 em 2026-12-11)
Pedido [W] 2026-12-11: *"Sim, comece"* (baixa automática do boleto e do Pix) e *"deve criar os casos de uso e seus testes"*.
Dado uma cobrança emitida de 100,00 · Quando o banco manda o aviso (webhook assinado) · Então o sistema **pergunta ao banco** a situação da cobrança e, se o banco diz paga, a cobrança vira **paga** com o valor, a data e a forma **que o banco informou** (ex.: 103,50 com juros, não os 100,00 originais) e a baixa segue para o Financeiro e a venda pelo `CobrancaPaga`, uma vez só. O nome do evento não decide: se o banco diz que ainda não pagou, nada muda. Cobrança já paga não é consultada; a cancelada é, por causa do UC-COB-22. Banco fora do ar: nada muda e o aviso fica pendente para nova tentativa. O mesmo aviso reenviado pelo banco não consulta de novo; aviso com assinatura inválida não consulta. **[T0]** a conferência de uma empresa nunca toca a cobrança de outra.

## UC-COB-14 — Boleto do título da venda pago: a venda fica paga e o dinheiro entra uma vez
Status: 🧪 (`Modules/Financeiro/Tests/Feature/BoletoDoTituloPagaAVendaContratoTest` — 5 casos)
Pedido [W] 2026-12-11: *"Sim, siga"* (o boleto gerado pelo título chegar à venda).
Dado uma venda de 150,00 cujo título gerou o boleto ("Gerar boleto" do Financeiro ou parcela) · Quando o banco avisa que foi pago · Então o título recebe **uma** baixa (com o rastro da cobrança) e a venda recebe **um** pagamento marcado `PG-TIT-<cobrança>` e fica paga. A baixa vem **antes** do pagamento na venda (venda paga cancela o título dela; se a ordem fosse outra, o dinheiro viraria pendência sem destino), e o Financeiro não gera outra baixa para esse pagamento — o mesmo dinheiro nunca entra duas vezes, nem com o aviso repetido. Pago com juros (153,50): a venda recebe 150,00 e o título 150,00 + 3,50 de juros. Título que não é de venda: só a baixa. **[T0]** cobrança de outra empresa nunca paga a venda. Vale com `paymentgateway.lancar_pagamento_na_venda` ligada.

## UC-COB-15 — Cancelar cobrança no banco exige permissão própria e motivo `[T0]`
Status: ⬜ (`tests/Feature/Sells/AppCancelarCobrancaPermissaoContratoTest` — aguarda o run da lane `sells-pest`)
Decisão [W] 2026-12-11: *"Sim, faça"* — o cancelamento avulso fica com o Financeiro, com permissão própria, motivo e registro de quem cancelou (auditoria `memory/sessions/2026-12-11-auditoria-integridade-pontes-entre-modulos.md`, lacuna 1b).
Dado um usuário que vê o Financeiro mas não tem `financeiro.cobranca.cancelar` · Quando pede `POST /api/app/pagamentos/{id}/cancelar` · Então recebe 403 e o banco não é chamado. Com a permissão e sem motivo (ou com menos de 5 letras) · 422 `motivo_obrigatorio`, e o banco não é chamado. Com a permissão e o motivo · a cobrança é cancelada no banco com esse motivo, e o log da cobrança guarda **quem** cancelou, o motivo e a empresa. Cobrança paga continua recusada (409); já cancelada não chama o banco nem grava outro registro. **[T0]** cobrança de outra empresa → 404, nada muda e nada é registrado.

## UC-COB-16 — Remessa/Retorno explica e leva às páginas reais
Status: 🧪 (`tests/js/cobranca-usabilidade.test.tsx`)
Auditoria de usabilidade 2026-12-11: a gaveta listava arquivos inventados ("REM_C6_…") e os 3 botões não faziam nada; o 3º KPI dizia "Próx. janela remessa · hoje 18:30 · C6" para toda empresa.
Dado que Eliana clica em **Remessa/Retorno** · Então a gaveta explica em poucas linhas quem precisa disso (só banco por arquivo), que a remessa de cada boleto nasce na emissão, e oferece **"Enviar retorno · <conta>"** para cada conta por arquivo (CNAB), levando a `/settings/payment-gateways/{id}/cnab-retorno`; banco por API não aparece ali. Sem conta por arquivo, diz isso e oferece **Abrir Gateways**. Nenhum nome de arquivo, quantidade ou valor inventado. Sem filtro de tipo/origem, o 3º KPI não aparece (não há dado real para "próxima janela").

## UC-COB-17 — "Nova cobrança" só oferece o que o servidor emite, e o Revisar fala a língua do cliente
Status: 🧪 (`tests/js/cobranca-usabilidade.test.tsx`)
Dado o assistente "Nova cobrança" · Então **Cartão** aparece desligado com o motivo ("Ainda não dá para cobrar cartão por esta tela"), porque `POST /financeiro/cobranca/emitir` recusa `card` sempre (cartão exige o cartão tokenizado, que esta tela não coleta). No passo **Revisar**, uma frase diz o que acontece ao confirmar, por tipo (boleto emitido no banco da conta destino; Pix gerado com QR e copia e cola no detalhe; Pix Automático precisa da autorização do cliente no app do banco) — sem nome de função, chave técnica nem "onda".

## UC-COB-18 — O detalhe e a lista dão o que serve para pagar, e o erro do banco tem próximo passo
Status: 🧪 (`tests/js/cobranca-usabilidade.test.tsx`)
Dado um Pix com código · Quando Eliana abre o detalhe · Então o QR é gerado do próprio Pix copia e cola (o app do banco lê) e há **"Copiar Pix copia e cola"**; sem código, não há QR. Na lista, o botão da linha copia a **linha digitável** (boleto) ou o **Pix copia e cola** (Pix) com o nome do que copia; sem código de pagamento não há botão (o nosso número segue visível na coluna, mas não serve para pagar). Cobrança com erro mostra "O banco não aceitou esta cobrança", o que conferir (conta destino e banco em Gateways, nome e CPF/CNPJ do cliente), o link **Conferir a conta em Gateways** e a mensagem do banco recolhida.
Resíduo: hoje o servidor manda `erro_msg: null` sempre (`CobrancaQuery`), então a mensagem do banco não aparece; o próximo passo aparece pelo status `erro`.

## UC-COB-19 — O boleto registrado no banco leva o pagador do cadastro, nunca um inventado `[T0]`
Status: 🧪 (`Modules/PaymentGateway/Tests/Feature/PagadorDoBoletoContratoTest` — 6 casos)
Dado um boleto pelos bancos que registram o pagador (CNAB de qualquer banco, Inter, Sicoob API) · Quando a emissão chega ao `PaymentGatewayService` · Então o que faltar de CPF/CNPJ, endereço, bairro, CEP, cidade e UF vem do cadastro do cliente **da mesma empresa** (`contacts`; o que veio da tela não é trocado). Se ainda faltar CPF/CNPJ válido (11 ou 14 dígitos, não todo igual), endereço, CEP de 8 dígitos, cidade ou UF, o boleto **não sai**, nenhuma cobrança é gravada e a mensagem diz: "Para emitir o boleto, complete no cadastro do cliente: …". Cliente de outra empresa não preenche nada. Na "Nova cobrança", o pagador é escolhido na lista de clientes (`contact_id`); para boleto, a dica explica que o CPF/CNPJ e o endereço vêm do cadastro. Asaas, Pagar.me e C6 não passam por esta conferência (têm a própria).
Antes: sem endereço, o boleto saía no banco com documento zerado, "Não informado" e São Paulo/SP (auditoria de usabilidade 2026-12-11, item V2).
**Não prova:** a renderização do campo na tela (o teste cobre o servidor).

## UC-COBENV-01..10 — A cobrança emitida vai ao cliente (e-mail e WhatsApp)
Status: 🧪 (`Modules/Financeiro/Tests/Feature/CobrancaEmitidaAoClienteContratoTest` — 10 casos)
Pedido [W] 2026-12-11: *"emitir com boleto, e tem cliente que pede pelo whatzap (...) cliente que pede em pix, e mandar por email"* → *"pode fazer agora faça em lotes"*. US-RB-060/061.
- **UC-COBENV-01** · Emitir boleto ou Pix dispara `CobrancaEmitida` uma vez; emitir de novo com a mesma chave devolve a cobrança existente **sem** novo aviso.
- **UC-COBENV-02** · Com "Enviar a cobrança ao emitir" desligado (padrão, em Configuração da empresa › Financeiro) nada sai e nada é registrado.
- **UC-COBENV-03** · Ligado e cliente sem preferência: sai por e-mail e, com "Também por WhatsApp" ligado, pelo WhatsApp que atende cobrança. A mensagem leva o valor formatado em reais (com milhar e vírgula, sem float), vencimento, descrição e o meio de pagar da cobrança (linha digitável, Pix copia e cola, link do PDF quando o banco devolve um). Reprocessar não manda de novo: uma linha por canal em `fin_cobranca_envios`.
- **UC-COBENV-04** · Pix Automático e cartão não mandam mensagem: o débito é automático.
- **UC-COBENV-05** · **[T0]** O aviso com a empresa vizinha não envia a cobrança de outra empresa.
- **UC-COBENV-06** · Quem prefere WhatsApp recebe só por ele; se o WhatsApp não sai (sem canal, sem celular, opt-out), vai o e-mail, registrado como `fallback_whatsapp`.
- **UC-COBENV-07** · No drawer, "Enviar ao cliente" › **WhatsApp** ou **E-mail** manda a 2ª via pelo canal escolhido, com o mesmo texto do envio ao emitir. Vale com "Enviar a cobrança ao emitir" desligado e sem olhar a preferência do cliente: quem escolhe é o atendente. Pode mandar de novo quantas vezes o cliente pedir; cada envio fica em `fin_cobranca_envios` com `origem = manual` e quem mandou. US-RB-062.
- **UC-COBENV-08** · A 2ª via não desliga a trava do envio automático: o aviso repetido da emissão continua sem mandar de novo.
- **UC-COBENV-09** · O botão só aparece em boleto ou Pix em aberto (emitida ou vencida) com cliente cadastrado; paga ou cancelada volta 422 e nada sai. Quando não sai (ex.: cliente sem e-mail), o motivo volta para a tela em português.
- **UC-COBENV-10** · **[T0]** Usuário de outra empresa recebe 404; sem a permissão da tela (`financeiro.dashboard.view`), 403. Nos dois casos nada sai nem é registrado.
- **UC-COBENV-11** · Boleto por arquivo que o banco ainda não devolveu não vai ao cliente, nem ao emitir nem na 2ª via (que diz por quê); quando a linha digitável chega, vai uma vez. `CobrancaEmitidaAoClienteContratoTest` · 🧪

## UC-COBJ-01..06 — A jornada do boleto pela API do C6, da Cora e do Sicredi
Status: 🧪 (`Modules/PaymentGateway/Tests/Feature/JornadaDoBoletoNosBancosTest` — 6 casos × 3 bancos, 18 verdes no CT 100 em 2026-12-16; 5 defeitos plantados no código, todos pegos)
Pedido [W] 2026-12-16: *"Pode simular testes reais? Criar casos e os testes mais comuns completos?"*. Cada banco responde no formato do próprio manual (os mesmos dos testes de cada driver); nada é chamado de verdade. Números feitos à mão: título de 200,00, pago com multa e juros, o banco diz 203,50.
- **UC-COBJ-01** · Dado um título de 200,00 que gerou boleto no C6, na Cora ou no Sicredi · Quando o cliente paga 203,50 e o banco avisa · Então o sistema confere no banco, a cobrança fica **paga com 203,50** e data do banco, o título recebe **uma** baixa (200,00 + 3,50 de juros) e fica quitado na conta da credencial; no dia seguinte o extrato do banco traz **+203,50** para a Conciliação, o mesmo recebido da baixa, sem duplicar no re-sync.
- **UC-COBJ-02** · O banco reenvia o mesmo aviso: um aviso guardado, uma baixa, o dinheiro entra uma vez.
- **UC-COBJ-03** · O aviso chega antes de o banco confirmar (ou é forjado): a consulta diz "em aberto", nada é baixado e o aviso fica marcado `banco_diz_emitida`.
- **UC-COBJ-04** · Banco fora do ar (503) na conferência: a cobrança e o título não mudam e o aviso fica pendente; quando o banco volta, a nova tentativa da fila dá a baixa.
- **UC-COBJ-05** · Gerar o boleto duas vezes (duplo clique): volta o mesmo boleto e o banco recebe **uma** emissão.
- **UC-COBJ-06** · Cancelar o boleto em aberto pede a baixa ao banco (C6 `PUT …/cancel`, Cora `DELETE`, Sicredi `PATCH …/baixa`), a cobrança fica cancelada e o título segue em aberto; se o cliente pagar mesmo assim, o aviso não baixa o título e vira pendência (UC-COB-22).
**Não prova:** o certificado mTLS de produção nem a resposta real de cada banco — isso só a primeira chamada com a credencial cadastrada confirma.

## UC-COBJ-08 · A emissão repetida no C6 não vira falha nem segundo boleto `[must]`
- **Persona:** quem emite o boleto e perde a conexão antes da resposta do banco.
- **Aceite:** Dado um boleto que o C6 já registrou, mas cuja resposta se perdeu · Quando a emissão é repetida · Então o sistema consulta a nossa referência no C6 e usa o boleto que já existe, sem pedir outro. Se o boleto de lá tiver outro valor, vencimento ou pagador, já estiver pago, ou a consulta falhar, nada é emitido e a cobrança não vira "recusada". Só conta como recusa quando não há boleto no banco.
- **Teste:** `Modules/PaymentGateway/Tests/Feature/C6DriverTest.php` · `UC-COBJ-08`.
- **Medido no sandbox do C6 em 2026-12-29:** referência repetida deu 422 (o roteiro do banco dizia 201); dado recusado também deu 422 e deixou um registro `CREATED` sem boleto; referência inexistente deu 404.
- **Limite:** depois de uma recusa, corrigir o dado e reenviar com a **mesma** referência segue dando 422 no C6. É preciso gerar outra cobrança.
- **Status: ⬜** contrato nasce neste PR; veredito pendente da lane.

## UC-COB-20 · Depois das 21h, a cobrança nova vence 7 dias depois de hoje `[V0]` `[must]`
- **Persona:** quem emite boleto ou Pix à noite e aceita o vencimento sugerido.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando emito uma cobrança sem mexer no vencimento · Então o servidor recebe 27/12, e não 28/12.
- **Teste:** `tests/js/financeiro-hoje-no-fuso-do-brasil.test.tsx` — `UC-COB-20` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-COB-21 · O detalhe e a "Nova cobrança" fecham uma camada por vez e não mostram bloco vazio `[must]`
- **Persona:** quem confere cobranças no Financeiro, no computador ou no celular.
- **Aceite:** Dado a "Nova cobrança" com a lista de clientes aberta · Quando aperto Esc · Então fecha só a lista; o Esc seguinte fecha a gaveta e o foco volta a quem abriu. No detalhe, boleto sem linha digitável nem código de barras diz isso, em vez de só o título. Na linha do tempo, a data fica junto do evento, sem encostar no marcador.
- **Teste:** `tests/js/cobranca-gavetas.test.tsx` — `UC-COB-21` (Vitest do `Frontend / Vite build`).
- **Regressão que defende:** avaliação de gavetas em produção 2026-12-22.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-COB-22 · Cobrança cancelada que recebe pagamento vira pendência `[V0]` `[T0]` `[must]`
Decisão [W] 2026-12-23: *"Sim, as cinco"* (boleto cancelado que recebe pagamento vira pendência para o financeiro).
- **Persona:** quem confere cobranças no Financeiro.
- **Aceite:** Dado uma cobrança de 150,00 cancelada aqui · Quando o cliente paga mesmo assim e o banco avisa (aviso, consulta, Pix ou arquivo de retorno) · Então o título segue com 150,00 em aberto, a venda não fica paga, e aparece **uma** pendência de 150,00 "Cobrança estava cancelada" no aviso do UC-COB-08, com as mesmas saídas (UC-COB-09 e UC-COB-10). O aviso repetido não duplica. Se o banco confirma que ela só foi cancelada, nada muda. Se a pendência não puder ser gravada, a cobrança volta a cancelada. Cobrança **não** cancelada continua baixando sozinha. **[T0]** a pendência nasce só na empresa da cobrança e nunca aponta título de outra.
- **Teste:** `Modules/Financeiro/Tests/Feature/CobrancaCanceladaPagaContratoTest.php` (lane Financeiro · MySQL) · `Modules/PaymentGateway/Tests/Feature/AvisoDoBancoDaBaixaTest.php` (lane PaymentGateway · MySQL) · `Modules/PaymentGateway/Tests/Feature/CnabRetornoProcessorTest.php` (sqlite).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente das lanes.

## UC-COB-23 — O banco devolveu ao cliente um pagamento já baixado `[T0]`
- **Origem:** US-FIN-103 (2026-12-24). O aviso de estorno ou de contestação do cartão chegava e era ignorado: a conta seguia quitada e ninguém ficava sabendo.
- **Aceite:** Dado uma conta de 100,00 paga pelo Asaas ou pelo Pagar.me · Quando o banco avisa e, consultado, confirma que devolveu · Então a baixa antiga fica como está e aparece **uma** pendência "O banco devolveu ao cliente". Quem pode baixar decide: **Cobrar de novo** (saída de 100,00 na conta e conta nova a receber de 100,00), **Só registrar a saída**, ou **O dinheiro ficou com a empresa** (nada é lançado). Estorno pedido e ainda em análise não conta. Aviso repetido não duplica nem reabre. Dinheiro que ainda esperava destino e foi devolvido fecha a pendência antiga. Nada é enviado ao cliente. **[T0]** pendência e contas só da empresa da cobrança.
- **Teste:** `Modules/Financeiro/Tests/Feature/DinheiroQueNaoSePerdeContratoTest.php` · `tests/js/cobranca-sem-destino-recolhido.test.tsx`.
- **Não prova:** os outros bancos, em que a consulta não diz que houve devolução.
- **Status: 🧪**

## UC-COB-24 · A Cobrança diz o passo de hoje na troca de arquivos com o Inter `[T0]`
Pedido [W] 2026-12-24: a troca de arquivos fluida para quem usa ("Construir a tela").
- **Persona:** quem cuida da cobrança e troca arquivos com o banco.
- **Aceite:** Dado a conta do Inter por arquivo em uso · Quando abro a Cobrança · Então uma faixa diz o passo de hoje, quantos boletos e quanto, e o botão abre a tela no passo certo; o retorno que falta vem antes do envio; em dia, a faixa não aparece. Com o Inter como única conta por arquivo, "Arquivos do Inter" abre direto; com outra, a gaveta do UC-COB-16 deixa escolher. **[T0]** só a conta da própria empresa, e só para quem pode trocar arquivos.
- **Teste:** `Modules/Financeiro/Tests/Feature/CobrancaArquivosDoInterContratoTest.php` (MySQL) · `tests/js/cobranca-usabilidade.test.tsx`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente das lanes.

## UC-COB-25 · A "Nova cobrança" sai pela conta em que o banco foi ligado `[must]`
- **Origem:** QA do C6 em 2026-12-29. A tela comparava o id de `fin_contas_bancarias` com o de `accounts`, que é o que a credencial guarda: a conta podia sumir da lista, ou outra aparecer no lugar. E a primeira conta já vinha escolhida mesmo sem banco ligado.
- **Aceite:** Dado uma conta com banco ligado e outra sem · Quando abro a "Nova cobrança" · Então só a primeira aparece em "Conta destino" e já vem escolhida. Sem nenhuma conta com banco ligado, não dá para avançar.
- **Teste:** `Modules/Financeiro/Tests/Feature/ContaParaBoletoContratoTest.php` (MySQL) · `tests/js/cobranca-nova-valor-ptbr.test.tsx`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente das lanes.

## UC-COB-26 · Cancelar a cobrança pelo computador, e não ficar preso a uma que já não existe `[must]`
Status: 🧪 (`Modules/Financeiro/Tests/Feature/UmaDividaUmaCobrancaContratoTest` · `Modules/PaymentGateway/Tests/Feature/C6NoDetalheDaCobrancaContratoTest` · `tests/js/cobranca-cancelar.test.tsx`)
Dado uma cobrança em aberto, ou um cartão que ficou sem resposta do banco · Quando quem tem a permissão de cancelar abre o detalhe, escreve o motivo e confirma · Então ela é cancelada no banco e o log guarda quem, por quê e que foi pela tela. É um botão só, em qualquer banco; no C6 vale também o UC-COB-34. Sem a permissão o botão não aparece e o envio responde 403. Se o banco não confirmar, nada muda e a mensagem diz por quê. Cobrança já apagada no painel do Asaas é solta depois de ele confirmar que não existe; com a chave de outra conta, fora do ar, já paga ou com parcela viva, não. Boleto por arquivo não mostra o botão. Cobrança de outra empresa responde 404.

## UC-COB-27 · Cobrança que o cliente já pagou não é cancelada `[must]`
- **Origem:** US-FIN-116. O aviso do banco pode chegar depois do pagamento, e até lá a cobrança aparece em aberto aqui.
- **Aceite:** Dado uma cobrança em aberto aqui e paga no banco · Quando alguém ou uma rotina a cancela, por qualquer porta · Então o sistema pergunta ao banco antes, recusa e nada muda. Em aberto lá também, cancela.
- **Teste:** `Modules/PaymentGateway/Tests/Feature/CancelarCobrancaJaPagaContratoTest.php` (MySQL).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente das lanes.

## UC-COB-28 · Sem resposta do banco, não cancela `[must]`
- **Aceite:** Dado o banco fora do ar · Quando cancelo · Então nada é pedido nem gravado, e posso tentar de novo. Já cancelada no banco, só grava aqui. O banco por arquivo não responde na hora: o pedido entra no próximo arquivo.
- **Teste:** `Modules/PaymentGateway/Tests/Feature/CancelarCobrancaJaPagaContratoTest.php` (MySQL).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente das lanes.

## UC-COB-29 · O aviso de pagamento que chega durante o cancelamento vale `[must]`
- **Aceite:** Dado o pedido de cancelamento em curso · Quando o aviso de pagamento entra antes de gravar · Então a cobrança continua paga, com o valor recebido.
- **Teste:** `Modules/PaymentGateway/Tests/Feature/CancelarCobrancaJaPagaContratoTest.php` (MySQL).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente das lanes.

## UC-COB-30 · O aplicativo diz por que não cancelou `[must]`
- **Aceite:** Paga: "Cobrança já paga não pode ser cancelada." Recusada: "O banco recusou o cancelamento. A cobrança continua valendo." Sem resposta: "O banco não respondeu. Tente de novo em instantes."
- **Teste:** `Modules/PaymentGateway/Tests/Feature/CancelarCobrancaJaPagaContratoTest.php` (MySQL).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente das lanes.

## UC-COB-31 · Venda cancelada com cobrança já paga avisa a empresa `[must]`
- **Aceite:** Dado uma venda cancelada com uma cobrança paga e outra em aberto · Quando a rotina cancela as duas · Então a em aberto cai, a paga fica como está, e o alerta diz que o cliente já pagou. · Quando o aviso do banco chega · Então nada entra na venda cancelada: o valor aparece em "boletos pagos sem título" com o motivo "Venda cancelada", e a empresa recebe um alerta.
- **Teste:** `Modules/PaymentGateway/Tests/Feature/CancelarCobrancaJaPagaContratoTest.php` (MySQL).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente das lanes.

## UC-COB-32 · A 2ª via do boleto do C6 sai pelo detalhe `[must]`
- **Origem:** Eliana [E], 2026-12-30: *"termina o sistema então"*. O C6 não devolve endereço do PDF; o detalhe não tinha o botão.
- **Aceite:** Dado um boleto do C6 em aberto ou pago · Quando clico em "Baixar PDF / 2ª via" · Então o sistema pede o PDF ao banco e ele abre em outra aba. Boleto cancelado não tem 2ª via. Banco fora do ar: a aba diz para tentar de novo. De outra empresa, 404 sem chamar o banco.
- **Teste:** `Modules/PaymentGateway/Tests/Feature/C6NoDetalheDaCobrancaContratoTest.php` (MySQL) · `tests/js/cobranca-drawer-boleto-pdf.test.tsx`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente das lanes.

## UC-COB-33 · Consultar o boleto no banco, pelo detalhe `[V0]` `[must]`
- **Aceite:** Dado um boleto do C6 em aberto de 100,00, pago no banco por 103,50 · Quando clico em "Consultar" · Então a tela diz que foi pago. **Com `PAYMENTGATEWAY_C6_CONFERIR_BOLETOS` desligada (padrão), nada é baixado**; ligada pelo [W], a cobrança fica paga com 103,50 e a data do banco, e a conta é quitada uma vez. Em aberto lá, nada muda. Cancelado lá, fica cancelado aqui e a conta segue aberta. **Pago lá sem o valor informado: nada é baixado**, e a tela manda conferir no extrato. Sem resposta do banco, nada muda.
- **Teste:** `Modules/PaymentGateway/Tests/Feature/C6NoDetalheDaCobrancaContratoTest.php` (MySQL) · `tests/js/cobranca-no-banco.test.tsx`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente das lanes.

## UC-COB-34 · Cancelar o boleto no banco, pelo detalhe `[T0]` `[must]`
- **Aceite:** Dado quem tem `financeiro.cobranca.cancelar` · Quando cancela com motivo · Então o banco cancela, a conta segue aberta e o log guarda quem, por quê e que foi pela tela. Sem a permissão, o botão não aparece e a rota responde 403; sem motivo, 422; nos dois o banco não é chamado. Recusado pelo banco: a cobrança continua valendo e, se foi emitida hoje, a tela sugere tentar amanhã. Já paga no banco: 409. Pergunta ao banco antes, como o UC-COB-27.
- **Medido no sandbox do C6:** o boleto recusado no dia da emissão (29/12) foi cancelado no dia seguinte (204). O pedido vai **sem corpo**: com `[]` ou `{}` o banco responde 400 (31/12), e era assim que o sistema mandava; a tela mostrava "O banco recusou o cancelamento".
- **Teste:** `Modules/PaymentGateway/Tests/Feature/C6NoDetalheDaCobrancaContratoTest.php` (MySQL) · `tests/js/cobranca-no-banco.test.tsx`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente das lanes.

## UC-COB-35 · O C6 é conferido sozinho, se a empresa ligar `[V0]` `[T0]`
- **Aceite:** Dado boletos do C6 em aberto · Quando `paymentgateway:c6-conferir-boletos` roda · Então o pago vira pago uma vez, com o valor e a data do banco; o cancelado vira cancelado; o pago sem valor não é baixado e sai no resumo. `--dry-run` não grava. Uma empresa nunca toca a outra. Sem empresa indicada, a credencial de testes do banco fica de fora. **Nasce desligada** (`PAYMENTGATEWAY_C6_CONFERIR_BOLETOS`): dá baixa sozinha, então ligar é decisão [W].
- **Teste:** `Modules/PaymentGateway/Tests/Feature/C6NoDetalheDaCobrancaContratoTest.php` (MySQL).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente das lanes.

## UC-COB-36 · A lista e o detalhe mostram a conta destino certa `[must]`
- **Origem:** QA do C6 em 2026-12-29. A lista mandava o id de `accounts` e a tela procurava em `fin_contas_bancarias`: a conta sumia ou aparecia outra, e o filtro por conta errava junto.
- **Aceite:** Dado um boleto emitido por uma conta · Quando abro a Cobrança · Então a lista e o detalhe mostram essa conta, e o filtro por ela traz esse boleto. No "Revisar" da "Nova cobrança", o selo é o do banco da conta escolhida.
- **Teste:** `Modules/PaymentGateway/Tests/Feature/C6NoDetalheDaCobrancaContratoTest.php` (MySQL) · `tests/js/cobranca-no-banco.test.tsx`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente das lanes.

## UC-COB-37 · Pix do Inter se cancela como Pix
- **Aceite:** Dado uma cobrança Pix em aberto no Inter · Quando é cancelada · Então o pedido vai à API Pix, no endereço em que ela nasceu · E o boleto segue pelo dele.
- **Teste:** `Modules/PaymentGateway/Tests/Feature/InterDriverConsultarPixCobTest.php`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente das lanes.

## UC-COB-38 · O mesmo aviso de Pix repetido no mesmo instante paga uma vez `[V0]` `[must]`
- **Aceite:** Dado uma venda de 100,00 com cobrança Pix · Quando o banco manda o mesmo aviso quatro vezes juntas e mais uma depois · Então a venda e a conta a receber recebem 100,00 uma vez · E o banco ouve 200 em todas.
- **Teste:** `Modules/PaymentGateway/Tests/Feature/WebhookPixAoMesmoTempoTest.php` (MySQL e MariaDB).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente das lanes.

## UC-COB-39 · Duas cobranças da mesma venda pagas juntas não somam na venda `[V0]` `[must]`
- **Aceite:** Dado duas cobranças de 100,00 da mesma venda · Quando as duas são pagas no mesmo instante · Então a venda recebe 100,00 · E os outros 100,00 viram um pagamento sem destino, à espera de decisão.
- **Teste:** `Modules/PaymentGateway/Tests/Feature/WebhookPixAoMesmoTempoTest.php` (MySQL e MariaDB).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente das lanes.

## UC-COB-40 · Falha no meio da baixa não deixa nada pela metade `[V0]` `[must]`
- **Aceite:** Dado um aviso de Pix · Quando a baixa cai depois de gravar o pagamento · Então a cobrança e a venda voltam a como estavam · E a nova tentativa da fila paga uma vez só.
- **Teste:** `Modules/PaymentGateway/Tests/Feature/WebhookPixAoMesmoTempoTest.php` (MySQL e MariaDB).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente das lanes.

## Backlog de casos (sem id)
- **[BACKLOG] Export CSV/PDF** — botão existe na UI; backend é backlog (Onda 5). Hoje é botão sem contrato.
- **[BACKLOG] Wizard "Nova cobrança" 4 passos** — grava só no submit final; nenhum passo intermediário emite.
- **[BACKLOG] Baixar a remessa de um boleto por arquivo pelo detalhe** — a rota `/settings/payment-gateways/cobrancas/{id}/remessa` existe, mas o detalhe não sabe se o arquivo existe (falta um `tem_remessa` no payload, como o `tem_boleto_pdf`), e um link cego daria 404. A gaveta Remessa/Retorno saiu deste backlog em 2026-12-11 (`UC-COB-16`).
- **[BACKLOG] Atalhos KB-9.75** (`/` `J/K` `Enter` `Esc` `?`). A persistência em `localStorage` SAIU deste backlog em 2026-09-03: ela é exigida pelo charter (linha 45), está implementada nos 5 filtros e agora tem prova de execução no `UC-COB-03`.
- **[BACKLOG] Deep-link de verdade** — escrever os filtros na URL (`router.get` com `preserveState`, ou `history.replaceState`) para que um link compartilhado reproduza a visão. Hoje **não existe** (varredura contada 11/11 acima). Vira US se [W] quiser a capacidade; não é defeito, porque o charter nunca a pediu — e ela precisa de uma decisão de precedência: querystring explícita deve ganhar da preferência salva na 1ª carga?

## Trilha do tempo
- 2026-12-31 · [E+C] `UC-COB-34`: o cancelamento do C6 vai sem corpo. Achado na conferência em produção: o banco recusava todo cancelamento feito pelo sistema.
- 2026-12-31 · [W+C] `UC-COB-38..40`: aviso de Pix repetido, em dobro e com falha no meio. Só teste; a tela não muda.
- 2026-12-30 · [E+C] `UC-COB-32..36`: 2ª via, consultar e cancelar do C6 no detalhe; conferência automática do C6, desligada; conta destino certa na lista.
- 2026-12-30 · [W+C] `UC-COB-27..31` (US-FIN-116): cancelar pergunta ao banco antes e nunca grava por cima de cobrança paga; o pagamento que chega depois da venda cancelada vira pendência.
- 2026-12-29 · [W+C] `UC-COB-25`: a conta destino da "Nova cobrança" segue a conta em que o banco foi ligado, e só vem escolhida se tiver banco.
- 2026-12-24 · [W+C] `UC-COB-24`: faixa com o passo de hoje do Inter e atalho "Arquivos do Inter".
- 2026-12-24 · [W+C] `UC-COB-23` (US-FIN-103): pagamento devolvido pelo banco vira pendência, com três saídas.
- 2026-12-24 · [W+C] `UC-COBENV-11`: Inter por arquivo ([W]: a API do Inter está fechada por 6 meses). A gaveta Remessa/Retorno passa a dizer que nele um arquivo só leva o lote.
- 2026-12-22 · [W+C] `UC-COB-21`: detalhe e "Nova cobrança" no `Sheet` do DS; data da linha do tempo junto do evento; aviso no boleto sem dados.
- 2026-12-29 · [CC] `UC-COBJ-08`: reenvio da mesma emissão recusado pelo C6 com 422 passa a consultar e usar o boleto existente, se valor e vencimento forem iguais.
- 2026-12-16 · [CC] `UC-COBJ-01..06`: jornada do boleto pela API do C6, da Cora e do Sicredi (emitir → aviso → conferência → baixa do título → extrato na Conciliação), com banco fora do ar, aviso repetido, aviso antes da confirmação, duplo clique e cancelamento.
- 2026-12-14 · [CC] `UC-COB-19`: boleto sem CPF/CNPJ e endereço reais não sai mais com pagador inventado; a "Nova cobrança" escolhe o cliente do cadastro (V2 da auditoria de usabilidade).
- 2026-12-11 · [CC] `UC-COB-16..18` (auditoria de usabilidade): gaveta Remessa/Retorno sem arquivos inventados, com link para o retorno de cada conta por arquivo; KPI "Próx. janela remessa" fixo removido; QR do Pix gerado do copia e cola (antes desenho); "Cartão" desligado com motivo; Revisar sem jargão; "Copiar identificador" vira "Copiar linha digitável"/"Copiar Pix copia e cola"; erro do banco com próximo passo. `CobrancaIndexTest` (UC-COB-01) reescrito para não esperar mais o KPI removido.
- 2026-12-11 · [CC] `UC-COBENV-07..10`: "Enviar ao cliente" no drawer (US-RB-062). A trava de um envio por canal passou para `chave_auto`, preenchida só no envio automático, para a 2ª via poder repetir.
- 2026-12-11 · [CC] `UC-COB-15`: cancelar cobrança pelo app passa a exigir a permissão `financeiro.cobranca.cancelar` (antes bastava ver o Financeiro) e motivo; quem cancelou e o motivo ficam no log da cobrança.
- 2026-12-11 · [CC] `UC-COBENV-01..06`: o `PaymentGatewayService::emitir()` passa a disparar `CobrancaEmitida` (antes só declarado) e o Financeiro manda a cobrança ao cliente se a empresa ligou "Enviar a cobrança ao emitir". Boleto por arquivo (CNAB) ainda sai sem link do PDF: o arquivo fica na pasta da empresa e a rota da 2ª via pede login.
- 2026-12-11 · [CC] `UC-COB-14`: o boleto do título da venda passa a pagar a venda (`PG-TIT-<cobrança>`), e o `TituloAutoService` não gera baixa para esse pagamento — a do título já existe.
- 2026-12-11 · [CC] `UC-COB-13`: o aviso do banco passa a consultar o banco e dar baixa com o valor dele (`ConferirCobrancaDoAvisoJob`). Antes o aviso só era guardado. Em produção não chegou nenhum aviso até hoje (tabela vazia), então nada muda no que já existe.
- 2026-12-11 · [CC] `UC-COB-12`: botão "Baixar PDF / 2ª via" volta ao painel com a rota `GET /financeiro/cobranca/{id}/boleto` (gateway → redirect para o PDF do banco; CNAB → download do arquivo da empresa). Tinha saído em 2026-05-31 por falta de rota (B6 "botões honestos").
- 2026-12-09 · [CC] Redesenho de forma pelo Design System (meta [W] "premium"): `Button`/`Badge`/`KpiCard`/`EmptyState` no lugar dos átomos locais; layout responsivo com cartões abaixo de 768px; estados vazios com a próxima ação. Sem mudança de dado nem de cálculo. Os UCs não mudam; o texto do vazio com filtro passou de "Nenhuma cobrança encontrada" para "Nenhuma cobrança com esses filtros" e o `tests/js/cobranca-filtros-deeplink.test.tsx` foi reescrito junto (UI-0029). `UC-COB-01` ganhou o caso de 375px no `CobrancaIndexTest`.
- 2026-12-09 · [CC] `UC-COB-09`/`UC-COB-10` (US-FIN-089 PR 3): ações por linha no aviso — baixar em outro título e devolver ao cliente. A terceira saída (usar como crédito do cliente) espera decisão [W]: o saldo de Adiantamento (`contacts.balance`) existe, mas lançar nele pelo Financeiro mexe em tabela do núcleo.
- 2026-12-09 · [CC] `UC-COB-08` (US-FIN-089): aviso "boletos pagos sem título aberto" entre o funil e os KPIs, prop adiada `pagamentosSemDestino`. Só leitura; resolver (devolver, crédito, baixar em outro título) é o próximo PR.
- 2026-09-03 · [CC] **`UC-COB-03` reescrito — a contestação do #6632 fechou com PROVA, e o perdedor foi o contrato.** A hipótese ("o localStorage vence a querystring") **procede**, medida por execução em `tests/js/cobranca-filtros-deeplink.test.tsx` (8 casos, mordida por mutação). `Index.tsx` **não foi tocado**: ele cumpre a linha 45 do charter. **Achado colateral, reportado e não consertado aqui:** o `CobrancaIndexTest` (Browser) do próprio #6632 já executou uma vez — run `33762382505`, 03/09 13:52Z — e falhou **6 de 6** com `RuntimeException: "Nao estabilizou: as 3 linhas de fixture montarem — esperado '3', ultimo '0'"`. O step aparece `success` na API do GitHub porque tem `continue-on-error: true` (`visual-regression.yml:787`). Ou seja: hoje esta tela de DINHEIRO não tem **nenhuma** cobertura de execução verde — o servidor está em quarentena e o Browser está vermelho-mascarado. Consertar o E2E é outro intent.
- 2026-09-03 · [CC] E2E de render `tests/Browser/Financeiro/CobrancaIndexTest.php` (fecha o `e2e (Browser) ✗` do `screen-coverage-map`), wirado ADVISORY no `visual-regression.yml`. `UC-COB-02`/`UC-COB-07` saíram do docblock pro TÍTULO do `CobrancaControllerTest`. **Achado que reenquadra a tela:** o "7/7 UC citados por teste" é string-match — 5 dos 7 (`UC-COB-01/02/03/05/07`) apontam pra arquivo em `.github/financeiro-pest-quarantine.list`, e o manifesto G-7 (`scripts/casos-test-results.json`) só tem `UC-COB-04` e `UC-COB-06`: **2 de 7 com prova de execução**. Sair da quarentena exige consertar os 4 vermelhos anotados na lista — decisão [W].
- 2026-08-17 · [CC] criado no espelho Cowork (preparo da leva 2). Charter v1 rico, 0 `casos.md` — os `it()` do `CobrancaControllerTest` precisam citar os ids (G-2).

[ADR 0264]: ../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md
[ADR 0093]: ../../memory/decisions/0093-multi-tenant-isolation-tier-0.md
