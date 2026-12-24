# App — Financeiro (tela 06) — só leitura

> Parte do contrato da API do app ([API-CONTRATO-v1.md](../API-CONTRATO-v1.md): regras gerais §0, Início §6).

`GET /api/app/financeiro?aba=receber|pagar|extrato&pagina=N` →
`{ resumo:{mes, recebido, pago, saldo, a_receber, vencido, a_pagar}, contas:[{id, nome, detalhe, saldo}],
itens:[{id, tipo, descricao, parte, vencimento, pago_em, valor, status}], contadores:{receber, pagar, extrato},
pagina, tem_mais }`, 20 por página. `resumo` e `contas` não mudam com a aba.

- Acesso: módulo Financeiro no plano + `financeiro.access` (ou superadmin) — a mesma regra do bloco
  `financeiro` do Início. Sem ela, `403 sem_permissao`. A área `financeiro` entra em `areas` (§6) com essa
  regra e conta para o perfil `erp`.
- `resumo.a_receber` / `a_pagar`: `Financeiro\UnificadoService::kpis` — o mesmo número do Início e do
  cockpit web. `vencido` = parte vencida do a receber (já contida nele: aberto/parcial, vencimento < hoje).
- `recebido` / `pago`: baixas do mês corrente (`mes` = `YYYY-MM`) dos títulos a receber / a pagar, sem as
  de estorno (regra do `FluxoRealizadoService`); `saldo` = recebido − pago.
- Abas `receber` e `pagar`: títulos aberto/parcial do tipo, por vencimento (mais antigo primeiro);
  `valor` = o que falta (`valor_aberto`); `status` = `vencido` se o vencimento passou, senão `aberto`.
- Aba `extrato`: títulos quitados cuja última baixa caiu no mês, por `pago_em` (mais recente primeiro);
  `valor` = soma das baixas do título; `status` = `liquidado`. Cancelados não aparecem em aba nenhuma.
- `descricao` = "Título <número>" (+ " · parcela N/M" quando parcelado); `parte` = cliente/fornecedor
  do título (`null` sem). Valor sempre positivo: o sinal vem de `tipo`.
- `contas`: contas bancárias do Financeiro; `detalhe` = banco · agência; `saldo` = saldo em cache, `null`
  quando o ERP não tem.
- Tier 0: todas as tabelas filtradas pelo business do token (os models do Financeiro filtram pela sessão,
  que a API não tem).

## Filtro avançado e caixas (chave `FILTRO_FINANCEIRO` do app)

Parâmetros opcionais, os que o app monta em `paramsFiltros` (`src/financeiro-filtros.ts`); a regra é a de
`filtrarLancamentos` do mesmo arquivo. Parâmetro malformado é ignorado. O filtro muda `itens`, `contadores`
e `contadores_situacao`; **`resumo` e `contas` nunca**.

- `situacao=a_receber,a_pagar,recebidas,pagas` — caixas no lugar da aba (vale sobre `aba`). Em aberto primeiro,
  por vencimento; depois os liquidados, do pagamento mais recente. Valor desconhecido é ignorado; nenhuma
  caixa válida = lista vazia. `aba` segue funcionando: receber = `a_receber`, pagar = `a_pagar`, extrato =
  `recebidas,pagas`.
- `data_campo=vencimento|pagamento|emissao|competencia|venda` + `de` / `ate` (AAAA-MM-DD). Competência
  compara pelo mês. Título sem a data escolhida fica fora (em aberto não tem pagamento). Sem período, os
  liquidados são os do mês (o extrato de sempre); com período, o período manda.
- `busca` — número do título, cliente/fornecedor. `documento` — nº do título (sem pontuação).
- `forma_pagamento` — rótulo de `formas_pagamento` ("Pix") ou a chave do ERP ("pix"); desconhecida não casa
  nada. Vale a forma **realizada** (última baixa sem estorno); sem baixa, a prevista no título.
- `conta_id` — conta de `contas`; mesma regra (a da última baixa, senão a prevista).
- `nf` — dígitos contidos no nº da NF-e (`metadata.nfe_numero`/`nfe_chave`). `nosso_numero` — dígitos contidos
  no nosso número de um boleto do título.
- `valor_min` / `valor_max` — sobre o `valor` mostrado (em aberto = o que falta; liquidado = o baixado).
- `plano_conta` — código; um grupo ("2.1") pega as contas de baixo ("2.1.01").
- `registro=ativos|excluidos|todos` — excluído = título **cancelado** no ERP (o Financeiro não apaga título;
  em dado antigo, também o soft delete), que segue no histórico. Aparece na caixa dos em aberto.
- `contrato` — nº do contrato da Cobrança Recorrente (id da assinatura) que gerou o título.

Na resposta, a mais: `contadores_situacao: {a_receber, a_pagar, recebidas, pagas}` (sempre, já com o
filtro), `planos_conta: [{codigo, nome, tipo?}]` (ativos do business, na ordem natural do código; `tipo` =
`receita` ou `despesa`, custo conta como despesa) e `formas_pagamento: [rótulo]` (as do ERP). Cada item ganha
`emissao`, `competencia` (AAAA-MM), `venda_em`, `forma_pagamento` (rótulo), `conta_id`, `nf_numero`,
`nosso_numero`, `plano_codigo`, `plano_nome`, `documento` (= nº do título), `excluido` e `contrato`.

## Hoje (aba que abre o Financeiro no app)

`GET /api/app/financeiro/hoje` → `PainelDia` do app (`src/api.ts`): o que pede ação agora. Só leitura.
`{ hoje, pagar:{hoje:{qtd,total}, atrasado:{qtd,total}, itens, pode_baixar}, receber:{…}, clientes_em_atraso:[{parte_id,
parte, qtd, total, desde, itens:[{id, descricao, vencimento, valor}]}], clientes_total, proximos:[{data, entra, sai}] }`

- Acesso: o da lista. Lados: `Titulo::tiposVisiveisPara` (a regra da Visão Unificada); lado que a pessoa não vê vem
  `null`, e sem o a receber `clientes_em_atraso` vem vazio. Só `financeiro.access`, sem permissão por lado = os dois.
- Totais = soma de `valor_aberto` dos títulos aberto/parcial. `pagar.itens`: os de hoje, depois os atrasados do mais
  recente para o mais antigo, até 10. `receber.itens`: só os de hoje, até 10. Item = o da lista.
- `clientes_em_atraso`: até 8, maior valor primeiro, com os 5 títulos mais antigos de cada um; `clientes_total` conta todos.
- `proximos`: de amanhã até 7 dias, só os dias com alguma conta.
- `pode_baixar`: a permissão que o `POST .../baixar` confere.

## Aprovação e comprovantes

- Todo item ganha `aprovacao: pendente|aprovado|rejeitado|null` (só a pagar); o detalhe ganha `aprovacao_motivo` e
  `meio_de_pagar: {pix_copia_cola, linha_digitavel, boleto_url}|null` (título a receber em aberto com cobrança pagável,
  `MeioDePagarDoTitulo`). Copiar é no aparelho: nada é enviado ao cliente. Cobrança com valor antigo (título alterado
  ou recebido em parte depois da emissão) vem `null`, e o `historico` diz que ela segue aberta no banco.
- `POST .../{id}/pedir-aprovacao` (Idempotency-Key) → o detalhe. Só a pagar em aberto; pendente devolve como está,
  rejeitado volta a pendente, aprovado `409 estado`. Aprovar segue na Visão Unificada e na conversa com a Jana.
- `GET .../{id}/anexos` → `{itens, pode_enviar}` e `POST .../{id}/anexos` (multipart `arquivo`, Idempotency-Key; jpg, png
  ou pdf até 10 MB) → `201` com o item, no formato dos [anexos da OS](tela-03-anexos.md) (`legenda` e `etapa` null). São os
  mesmos anexos do título na web (`fin_titulo_anexos`). `url` assinada, 10 min. Apagar fica no computador.

## Recorrências (chave `RECORRENCIAS` do app)

`GET /api/app/financeiro/recorrencias[?contato_id=N][&vigentes=1]` → `{ itens: Recorrencia[] }` no formato da
`interface Recorrencia` do app (`src/api.ts`): `{id, tipo, descricao, parte, parte_id, plano_nome, valor, frequencia,
dia_geracao, dia_vencimento, inicio, termino, proxima_geracao, proximo_vencimento, gerados, status, interrompida_em,
contrato}`. Ativas primeiro, depois por descrição. Mesmo acesso da lista do Financeiro.

- **Contratos a receber** = assinaturas da Cobrança Recorrente. `valor`/`descricao` do plano; `frequencia` do ciclo
  (custom vai para a mais próxima pelos dias); `proxima_geracao` = `proximo_vencimento` = `next_due_date`, só
  quando a assinatura está `active` (é o que o `rb:generate-invoices` gera, no dia do vencimento); `gerados` =
  faturas criadas; cancelada ou pausada = `interrompida`; `contrato` = id da assinatura (o mesmo nº do filtro
  `contrato` da lista).
- **Contas fixas a pagar** = despesas recorrentes do ERP (`transactions` expense com `is_recurring`). `id` =
  1.000.000.000 + id da despesa (as duas fontes não colidem); `plano_nome` = categoria da despesa; próxima
  geração pela regra do `pos:generateRecurringExpense` (última gerada + intervalo, no "repetir no dia");
  `termino` pelas repetições; `gerados` = a despesa de origem + as geradas; `contrato` = ref. da despesa.
- `vigentes=1`: ativa e sem término vencido. `contato_id`: só as da pessoa.

`POST /api/app/financeiro/recorrencias/{id}/interromper` → a `Recorrencia` atualizada. Para só a geração futura —
nenhum lançamento já criado muda. Contrato: cancela a assinatura (`AssinaturaService::cancelar`, permissão
`cancel` da `SubscriptionPolicy`); conta fixa: marca `recur_stopped_on` (permissão `expense.edit`). Já
interrompida devolve como está (200). Sem permissão `403 sem_permissao`; de outro business ou inexistente
`404 nao_encontrado`.

## Novo lançamento (chave `NOVO_LANCAMENTO` do app) — REGRA MESTRE (valor)

`POST /api/app/financeiro/lancamentos`, header `Idempotency-Key` obrigatório, corpo `NovoLancamento` do app
(`src/lancamento-regras.ts`): `{tipo, descricao, contato_id, valor, vencimento, emissao, competencia,
forma_pagamento, conta_id, plano_codigo, documento, nf_numero, observacao, parcelas, recorrencia}` →
`201 { id, ids, recorrencia_id: null }` (`id` = o primeiro; `ids` = todos, um por parcela).

- Acesso: o do Financeiro + `financeiro.lancamentos.create` ou `financeiro.contas_receber.create` /
  `financeiro.contas_pagar.create` conforme o tipo (ou superadmin). Sem ela, `403 sem_permissao`.
- O ERP revalida tudo e conta em **centavos inteiros**: `valor` com mais de 2 casas é recusado. O título nasce
  `aberto` com `valor_aberto = valor_total`, origem `manual`, número `R-00000`/`P-00000` do business (o mesmo
  sequencial da Visão Unificada web). `descricao`, `documento` e `nf_numero` vão no `metadata`
  (`descricao`/`documento`/`nfe_numero`, as chaves que o cockpit web e a lista do app leem).
- `plano_codigo`: conta ativa do business, analítica (sem filhas) e do tipo (receber = receita; pagar =
  despesa ou custo). `contato_id` e `conta_id`: do business. `forma_pagamento`: rótulo ou chave do ERP.
- `parcelas` (2 a 60): `valor` é o TOTAL, dividido em centavos com a diferença na 1ª (a regra
  `dividirParcelas` do app: 100,00 em 3 = 33,34 + 33,33 + 33,33); uma parcela por mês a partir do
  vencimento, sem estourar o dia (31/01 → 28/02 → 31/03); descrição "X (i/n)", documento "D/i".
- `recorrencia` preenchida → `422 campos.recorrencia`: o Financeiro não tem gerador de título recorrente.
- Erros: `422 {erro:"validacao", mensagem, campos}`. Idempotência na tabela `app_idempotencia` (rota
  `financeiro.lancamentos`), na mesma transação dos títulos: mesma chave e corpo → `200` com a mesma
  resposta; corpo diferente → `422 idempotencia_conflito`; ainda gravando → `409 em_andamento`.

## Detalhe e ações do lançamento (chave `LANCAMENTO_ACOES` do app) — REGRA MESTRE (valor)

Todas sob `/api/app/financeiro/lancamentos/{id}`; as de escrita exigem `Idempotency-Key` (repetir com o mesmo
corpo devolve o detalhe atual; corpo diferente `422 idempotencia_conflito`) e respondem o `LancamentoDetalhe`
atualizado. Título de outro business = `404 nao_encontrado`. Estado errado = `409 {erro:"estado", mensagem}`.

- `GET` → `LancamentoDetalhe`: o item da lista + `parte_id`, `observacao`, `recorrencia_id`, `parcela` ("n/m"),
  `conta_nome`, `motivo_exclusao`, `historico:[{quando, texto}]` (log `financeiro.app` do `activity_log`),
  `restante:{id, valor, vencimento}`, `origem_id` (no restante, de onde veio) e `valor_pedido` (valor novo à
  espera do dono, ou `null`).
- `PATCH` (`AlteracaoLancamento`; permissão de criar) — só lançamento em aberto, sem baixa e não excluído.
  Mesmas validações do novo. Registra no histórico cada campo com antes → depois. Lançamento gerado por
  venda/compra/despesa/contrato não muda de valor por aqui (`422 campos.valor`). **Valor mudado por quem não é o
  dono** (`Admin#{business}`) espera o dono, como na Visão Unificada (decisão [W] 2026-12-14): os outros campos
  gravam, `valor` continua o atual e `valor_pedido` traz o novo até ele confirmar.
- `POST .../baixar` (`BaixaLancamento`; `financeiro.contas_receber.baixar` / `financeiro.contas_pagar.pagar`) —
  `valor_pago` em centavos, de um centavo até o valor em aberto; `pago_em` até hoje. Igual ao aberto: o título fica
  quitado. **Menor (parcial)**: este fica liquidado com o valor pago (`valor_total` passa a ser o baixado) e o
  restante vira um lançamento NOVO em aberto vencendo em `vencimento_restante` (obrigatório), mesma pessoa/plano,
  descrição "X (restante)". A soma de `valor_total` não muda; `valor_aberto` cai exatamente o pago. O restante leva
  a aprovação de pagamento do original. Lançamento com `origem_chave` (mensalidade, agrupamento, devolução) só aceita
  o valor inteiro (`422 campos.valor`): quem o criou não enxerga a parte separada. Título de venda: a situação
  da venda (`payment_status`) é acertada depois da baixa e do retorno (UC-SH-19).
- `POST .../estornar` ("Retornar") — só liquidado. Cada baixa ativa ganha a linha de estorno (ledger: valor
  negativo com `estorno_de_id`; baixa nunca é apagada). Num parcial, o restante ainda em aberto volta para este
  (é cancelado com o motivo "Juntado de volta…" e não pode ser reativado); restante já pago → `409`. Se o restante
  mudou de valor ou perdeu a aprovação, o lançamento inteiro volta a esperar aprovação. Baixa que
  veio do pagamento da venda/compra (`transaction_payment_id`) não se retorna por aqui (`409`).
- `POST .../excluir {motivo}` — só em aberto, sem baixa e de origem manual; **cancela** o título (`Titulo::delete()`
  recusa apagar) guardando o motivo e o status de antes. `valor_aberto` não muda: sai das somas pelo status.
  `POST .../reativar` — volta o status de antes; só para o que foi excluído pelo app (cancelamento de venda,
  compra ou contrato é da origem → `409`).
- `GET .../recibo` → `ReciboDados` (só liquidado e ativo, senão `409`): `numero` = `REC-<ano do pagamento>-<id>`,
  valor = baixas ativas, data = última baixa, `empresa` = nome/CNPJ do business e cidade do 1º local, `parte` com
  o documento do cadastro, `restante` quando parcial.
- **Baixa ativa** = não é linha de estorno e não foi estornada. É a regra das somas desta API (lista, resumo
  `recebido`/`pago`, forma e conta do item) a partir desta versão. ⚠️ O `FluxoRealizadoService` e outros
  relatórios do Financeiro ainda ignoram só a linha de estorno — contam de novo a baixa estornada (decisão [W]).
