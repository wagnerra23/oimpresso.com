---
date: "2026-12-11"
topic: "Auditoria de integridade, rastreabilidade e segurança das pontes entre módulos (venda, financeiro, cobrança, recorrente, NF-e, estoque)"
authors: ["W", "C"]
outcomes:
  - "Tabela das pontes com mecanismo, idempotência, UNIQUE, transação, rastro e business_id"
  - "12 lacunas ranqueadas; nenhum vazamento entre empresas achado no código"
  - "Reconciliação só-leitura P1-P12; no staging volta zero porque a base está vazia"
  - "2 testes de contrato (98 x 99) provados por 8 mutantes"
---

# Auditoria das pontes entre módulos — 2026-12-11

Pedido do [W]: *"Quem cuida da integridade das informações geradas entre módulos? transações??
como devo pedir auditoria no sistema sobre isso rastreabilidade e segurança nas transações com
testes específicos?"*

## TL;DR

**Hoje ninguém é dono da integridade entre módulos.** Cada módulo cuida da própria escrita e a
ponte vive no módulo que escuta (Observer ou listener). As defesas existem, mas são locais: chave
de idempotência e UNIQUE em algumas pontes, trava de linha em outras, e nenhuma visão de
conjunto. Os detectores que existem (`financeiro:health`, `financeiro:resync-from-core`, agent
`financeiro-bridge-auditor`, `fsm:scan-drift`, `jana:health-check`, `Modules/Auditoria`) olham um
pedaço cada um, e só `fsm:scan-drift` e `jana:health-check` rodam sozinhos.

Para pedir de novo, use o modelo do fim deste documento ("Como pedir esta auditoria").

## Como foi feito

- Leitura do código das 7 pontes pedidas, com evidência `arquivo:linha` (três mapeadores em
  paralelo; os achados marcados **[conferido]** eu abri e li; os marcados **[mapeador]** vieram da
  leitura do agente e não foram reabertos).
- Reconciliação só-leitura: [`2026-12-11-integridade-pontes-reconciliacao.sql`](2026-12-11-integridade-pontes-reconciliacao.sql)
  (12 consultas, só contagens por empresa, nenhum valor em R$).
- Testes de contrato novos, rodados no CT 100 (`/tmp/wt-integ`, a partir do `main` c98cdd051c),
  tenant 98 × 99, transação desfeita, e provados por mutação.

## Tabela das pontes

| # | Ponte | Mecanismo | Idempotência | UNIQUE que barra duplicar | Transação / trava | Rastro (volta à origem · quem · quando) | `business_id` |
|---|---|---|---|---|---|---|---|
| A | venda → `fin_titulos` | Observer síncrono `TransactionObserver` → `TituloAutoService.php:60` (`updateOrCreate` :173) | busca por (biz, origem, origem_id, parcela NULL) :123 | `uk_titulo_origem` **inerte**: inclui `parcela_numero`, sempre NULL, e NULL não conta no UNIQUE do MySQL **[conferido** — a própria migration `2026_12_01_100100` diz isso**]** | `DB::transaction` :120, mas a busca roda **sem trava**; falha da ponte é engolida (`report()`), venda fica salva sem título | `origem`/`origem_id`, `metadata.cross_link`; `created_by` da venda; `LogsActivity` só em status/valores | da venda (com `// SUPERADMIN`) |
| A′ | pagamento da venda → `fin_titulo_baixas` | Observer `TransactionPaymentObserver` → `TituloAutoService.php:343` | `tp_<id>` / `tp_<id>_v<N>`, estorno `estorno_baixa_<id>` | `uk_baixa_idempotency (business_id, idempotency_key)` | trava a linha do título :375; falha engolida | `transaction_payment_id`, `estorno_de_id`; `created_by` cai em 1 sem autor | do pagamento |
| B | título → cobrança | chamada direta `UnificadoController.php:968` (o evento `CobrancaEmitida` **nunca é disparado**) | `fintitulo-<id>` | `cobrancas_biz_idem_unique` | — | `origem_type='fin_titulo'`, `origem_id` | da sessão (HTTP) |
| B′ | aviso/consulta do banco → cobrança paga → baixa + pagamento na venda | `ReconciliarCobrancaService::marcarPaga` → `CobrancaPaga` **dentro** da transação → `LancarPagamentoDaCobrancaNaVenda` + `OnCobrancaPagaCreateFinanceiroTitulo` | cobrança já paga = no-op; venda: `PG-COB-<id>`; baixa: md5 da cobrança | baixa: `uk_baixa_idempotency`; venda: **nenhum** (só a trava da venda) | `lockForUpdate` na cobrança e na venda; falha de listener que **lança** desfaz tudo **[conferido + teste]**; o listener da venda **engole** a própria falha **[conferido]** | `cobranca_id` na baixa, `transaction_no` na venda | do evento / da rota do webhook |
| B″ | retorno CNAB → cobrança paga → baixa | `CnabRetornoProcessor.php:288` marca e dispara `CobrancaPaga` **depois** do commit :316 **[conferido]** | `jaPaga` | idem B′ | listener do Financeiro sem try/catch **[mapeador]** | idem | da cobrança |
| C | compra → título a pagar | igual a A (`origem='compra'`) | igual a A | igual a A (inerte) | igual a A | `#PC-<id>` | da compra |
| D | fechamento de caixa → título | `CashRegisterObserver` → `CashRegisterClosed` → listener síncrono → `TituloAutoService.php:813` | busca sem trava :841 | **nenhum** efetivo | falha engolida, caixa fechado sem título | `origem='caixa'`, `metadata.caixa_id` | do caixa |
| E | fatura recorrente → título (US-RB-058) | chamada direta na transação da fatura `InvoiceGeneratorService.php:207/230` → `LancamentoDeTitulo::criarAReceber` | `recurring:<fatura>` | `uk_fin_titulos_origem_chave` ✅ | mesma transação; corrida tratada :129-138 | `origem_chave`, `metadata.rb_invoice_id` | da fatura. Flag `titulo_no_financeiro` OFF |
| E′ | fatura → cobrança | só Pix Automático `CobradorPixAutomatico.php:146` | `rb-cobr-<fatura>-<n>` | `cobrancas_biz_idem_unique` | `gateway_ref` gravado fora da transação :168 | `rb_invoices.gateway_ref` | da fatura |
| F | fatura paga → NF-e (US-RB-044) | `InvoicePaid` → listener em fila `EmitirNFeAoReceberPagamento` → `NfeService::emitirParaInvoice` | trava de cache + busca por `transaction_id` | `nfe_emissoes_biz_tx_unique (business_id, transaction_id)` — **mas grava o id da FATURA na coluna da VENDA** `NfeService.php:167` **[conferido]** | fila sem `after_commit` `config/queue.php:42-71` **[conferido]** | `cprod INV-<id>`; sem autor | do evento. Flag `auto_emission_on_invoice_paid` OFF |
| G | estoque pela FSM (reserva/consumo/liberação) | side-effects dentro de `ExecuteStageActionService` :116 | `exists()` antes de inserir; consumo lê só `active` | **nenhum** em `stock_reservations` | transação ✅ **[conferido + teste]**; etapa lida fora da transação :55 e salva sem comparar | `sale_stage_history` (empresa, ação, de→para, usuário, payload) | da venda; o processo de outra empresa é recusado ✅ |
| H | cancelamento da venda (`CancelarVendaCascade`) | passo 0 síncrono `CancelamentoDaVenda::aplicar`; NF-e/NFS-e/boleto/aviso em fila | venda já cancelada = no-op | nenhum | jobs enfileirados dentro da transação da FSM | `sale_stage_history`; sem `cancelled_by` | da venda, passada no construtor dos jobs ✅ |
| H′ | devolução → título | Observer → `DevolucaoVendaTituloService::sincronizar` | `dv_<id>` / `dv_est_<id>` | `uk_baixa_idempotency` | trava o título; falha engolida | `created_by ?? 1` (usuário 1 fixo pode ser de outra empresa) | da devolução |

## Lacunas, da mais grave para a menos

| # | Lacuna | Evidência | Efeito | Status |
|---|---|---|---|---|
| 1 | **Boleto não é cancelado no banco quando a venda é cancelada.** O cancelamento cancela o título, mas nada cancela a cobrança no PaymentGateway: a cascata só procura boleto em `transaction_documents`, e nenhum código de produção grava documento `boleto_*` ali (só o NfeBrasil registra documentos, e só fiscais). O hub `EstornarBoletoJob` ainda tem a ordem errada (marca `cancelled` antes do job do banco rodar, que então não faz nada), mas é caminho morto hoje | `CancelarVendaCascade.php:179-194`; `CancelamentoDaVenda.php:120-122` (só o título); `TituloAutoService.php:238`; `git grep boleto_asaas` sem escritor fora de testes; hub `EstornarBoletoJob.php:114/122` × `CancelarCobrancaAsaasJob.php:97` **[conferido]** | o cliente pode pagar boleto de venda cancelada; o dinheiro entra num título cancelado | correção em espera de decisão [W]: quem pode cancelar boleto |
| 1b | **Cancelar boleto avulso usa a permissão de VER.** `POST /api/app/pagamentos/{id}/cancelar` exige só `podeVerPagamentos` (= pode ver o Financeiro); quem vê, cancela no banco. Não grava motivo nem quem cancelou | `PagamentosEscritaController.php:193-207`; `PagamentosController.php:32-35`; `CobrancaDoAppGateway.php:118-131` **[conferido]** | qualquer usuário com acesso de leitura ao Financeiro cancela boleto de cliente | correção em espera de decisão [W] |
| 2 | **NF-e da fatura recorrente usa a coluna da venda.** `transaction_id = invoice.id`; fatura N e venda N da mesma empresa colidem no UNIQUE e na busca de idempotência | `NfeService.php:167` e :1311 **[conferido]** | fatura sem nota (devolve a nota da venda) ou nota da venda tratada como da fatura | latente: flag `auto_emission_on_invoice_paid` OFF |
| 3 | **Título duplicado em corrida.** O UNIQUE da origem não vale (parcela NULL) e a busca antes do insert não trava | `create_fin_titulos_table.php:55`; `TituloAutoService.php:123` e :841 **[conferido]** | dois títulos da mesma venda/compra/caixa; recebível em dobro | consulta P1 detecta; sem teste de corrida |
| 4 | **Cobrança paga sem pagamento na venda.** O listener da venda captura qualquer erro e só loga; a cobrança fica paga e nada reprocessa | `LancarPagamentoDaCobrancaNaVenda.php:52-58` **[conferido]** | venda "a receber" com o dinheiro já no banco | consulta para incluir (ver "Próximos passos") |
| 5 | **Baixa perdida no retorno CNAB.** `CobrancaPaga` sai depois do commit; se o Financeiro falhar, a cobrança já está paga e `jaPaga` impede nova tentativa | `CnabRetornoProcessor.php:316` **[conferido]**; listener sem try/catch **[mapeador]** | título aberto com boleto pago | consulta P6 detecta |
| 6 | **Dupla contagem possível.** Boleto num título de venda baixa pelo `cobranca_id` sem criar pagamento na venda; um pagamento manual depois baixa de novo; o aberto só é limitado a zero | `TituloAutoService.php:600` **[mapeador]** | recebido em dobro no Financeiro | consulta P5 detecta |
| 7 | **FSM sem comparar a etapa ao salvar.** Dois cliques simultâneos (ou retry depois de timeout) passam pela checagem de etapa e rodam o side-effect duas vezes | `ExecuteStageActionService.php:55` (lê fora da transação) e :129 (`save()` simples) **[conferido]** | consumo de estoque em dobro; histórico duplicado | sequencial está coberto pelo teste novo; concorrente não |
| 8 | **Reserva de estoque.** Sem UNIQUE (corrida duplica); a dedupe ignora quantidade (duas linhas da mesma variação → a segunda não é reservada); consumo sem trava e com corte silencioso em zero; `ExpireStaleReservationsJob` não é agendado | `ReservarEstoque.php:82-95`, `ConsumirEstoque.php:50-92`, migration `2026_05_11_130001:40-42` **[mapeador]** | reserva a menos/em dobro; reservas presas para sempre | consultas P8 e P9 detectam |
| 9 | **Título da fatura nunca é baixado nem cancelado** quando a fatura é paga/cancelada; `marcarTitulosQuitados` quita sem criar baixa | `AssinaturaCobrancaService.php:89,120`; `ReconciliarCobrancaService.php:116` **[mapeador]** | aberto do Financeiro sem lastro | latente (flag OFF); já listado em US-RB-058 |
| 10 | **Fila sem `after_commit`.** Jobs de NF-e e do cancelamento saem antes do commit; rollback pode deixar nota emitida de pagamento desfeito | `config/queue.php:42-71` **[conferido]** | efeito fiscal sem origem | — |
| 11 | **Detectores não agendados.** `financeiro:health`, `financeiro:resync-from-core --aberto`, `auditoria:health` só rodam à mão; `fsm:scan-drift` aplica `LIMIT 1000` antes de filtrar o drift | `FsmDriftDetector` **[mapeador]** | o defeito é achado pelo cliente | — |
| 12 | **Testes de ponte em empresa real.** `EstornarBoletoJobTest` e `EmitirNFeAoReceberPagamentoTest` usam biz=1 (ADR 0358) | **[mapeador]** | — | — |

Segurança Tier 0 nas pontes lidas: **nenhum vazamento entre empresas encontrado no código.**
Todas as pontes tiram o `business_id` do registro de origem ou do evento, os jobs recebem a
empresa no construtor, e o processo FSM de uma empresa é recusado sobre a venda de outra (agora
com teste no MySQL). Os pontos fracos são de *quem fez* (`created_by` cai em 1 ou no primeiro
usuário da empresa; `activity_log` sem causador em webhook/fila), não de *de quem é*.

## Reconciliação (só leitura)

Arquivo: [`2026-12-11-integridade-pontes-reconciliacao.sql`](2026-12-11-integridade-pontes-reconciliacao.sql).
Consultas P1–P12: título duplicado, venda/compra sem título, valor divergente, pagamento sem baixa,
baixa dupla (cobrança + pagamento), cobrança paga sem baixa, `PG-COB` duplicado, reserva
duplicada, reserva presa, venda cancelada com título aberto, NF-e sem venda (incluindo as que
batem com id de fatura) e cruzamento de `business_id` entre os dois lados de cada ponte.

**Rodado no staging do CT 100 (`oimpresso_staging`) em 2026-12-11: todas as consultas voltaram
zero — e esse zero não prova nada.** A base tem 5 vendas, 20 títulos, 0 pagamentos, 0 cobranças,
0 reservas, 0 faturas e 1 NF-e. É um corpus vazio, não uma base limpa. A consulta P6 também
depende de `fin_pagamentos_sem_destino`, que não existe no staging (migration ainda não aplicada
lá). Para ter número real, as consultas precisam rodar contra produção numa conexão somente
leitura, com aprovação [W].

## Testes de contrato novos (CT 100, 98 × 99, transação desfeita)

| Arquivo | Ponte | Casos | Mutantes (vermelho com o defeito, verde sem) |
|---|---|---|---|
| `tests/Feature/PaymentGateway/CobrancaPagaPonteAtomicaContratoTest.php` | B′ | aviso repetido dispara uma vez; [T0] 98 não marca cobrança da 99; listener que falha desfaz cobrança e pagamento; valor por dois caminhos (`'300.50'` gravado × SUM em DECIMAL = centavos/100) | M1 sem guarda "já paga" → mata "repetido"; M2 falha do listener engolida (`rescue`) → mata "falha desfaz"; M3 sem filtro de empresa no `marcarPaga` → mata [T0]; M4 centavos perdidos no listener → mata "valor" |
| `tests/Feature/Estoque/ReservaPelaFsmPonteContratoTest.php` | G | reserva + etapa + histórico juntos, repetir é recusado; falha no meio desfaz reserva, etapa e histórico; [T0] processo da 98 recusado na venda da 99; quantidade = vendido − devolvido por dois caminhos e saldo intacto | M1 sem `DB::transaction` → mata "falha desfaz"; M2 sem guarda de empresa → mata [T0]; M3 etapa não avança → mata "repetir"; M4 ignora devolvida → mata "quantidade" |

Os 8 mutantes foram aplicados no worktree do CT 100, rodados, e o arquivo restaurado com
`git checkout` + `git diff --quiet`. Cada mutante derrubou exatamente o teste previsto e nenhum
outro. Uma primeira rodada de M1 e M4 do estoque ficou vermelha por erro de sintaxe do script de
mutação (escape de `$`); não contei essa rodada, consertei o script e refiz.

Os defeitos das lacunas 1–8 **não** ganharam teste neste lote: um teste que os pega fica
vermelho no `main`, e o conserto de cada um é um PR próprio (com o teste junto).

## Próximos passos (cada um vira PR próprio, com teste que fica vermelho antes do conserto)

1. Boleto no cancelamento (lacunas 1 e 1b): decidir com o [W] quem pode cancelar boleto; depois, cancelar a
   cobrança aberta da venda/título dentro do cancelamento da venda e exigir permissão própria no cancelamento avulso.
2. NF-e da fatura: coluna/chave própria da origem em `nfe_emissoes` (lacuna 2) — mexe em
   documento fiscal; decisão [W] antes de ligar a flag.
3. Título: preencher `origem_chave` também em venda/compra/caixa e travar a busca (lacuna 3) —
   antes, rodar P1 em produção para saber se já há duplicados a limpar.
4. Pagamento da cobrança na venda: registrar a falha num lugar que alguém veja (como o
   `PagamentoSemDestino` do Financeiro) em vez de só logar (lacuna 4); incluir a consulta
   "cobrança paga de venda sem `PG-COB`" na reconciliação.
5. CNAB: disparar `CobrancaPaga` dentro da transação, como no caminho do aviso (lacuna 5).
6. FSM: `UPDATE ... WHERE current_stage_id = <etapa lida>` e recusar se 0 linhas (lacuna 7).
7. Agendar `financeiro:health` e a reconciliação P1–P12 como relatório diário só-leitura —
   mecanismo novo: medir o falso-positivo em produção antes, e nada de gate required sem [W].

## Como pedir esta auditoria

> Audite a ponte **<origem> → <destino>** (ex.: "cobrança paga → venda"). Quero: (1) a linha da
> tabela das pontes deste documento atualizada, com `arquivo:linha`; (2) as três perguntas —
> rastro, integridade (duplicado, órfão, valor, reprocesso, falha no meio) e segurança
> (`business_id` nas duas pontas, permissão, valor só muda com prova); (3) a consulta de
> reconciliação só-leitura correspondente no `.sql`; (4) teste de contrato no CT 100, 98 × 99,
> transação desfeita, provado por mutação. Nada escrito em produção.

## Arquivos

- Relatório: este documento.
- Consultas: [`2026-12-11-integridade-pontes-reconciliacao.sql`](2026-12-11-integridade-pontes-reconciliacao.sql)
- Testes: `tests/Feature/PaymentGateway/CobrancaPagaPonteAtomicaContratoTest.php`,
  `tests/Feature/Estoque/ReservaPelaFsmPonteContratoTest.php`

## Trava dos casos críticos: falso-positivo medido antes de instalar

Pedido do [W] (2026-12-11): os casos críticos não podem mudar sem a autorização dele. Proposta: reprovar o
PR que remova um caso marcado `[T0]`/`[V0]`/`[E0]`, tire a marca, mude o texto do Aceite, ou apague/pule
o teste que o cita, exceto com o rótulo `uc-critico-W` aplicado pelo próprio [W]. **Nada instalado ainda.**

Medição sobre os 4.655 commits do `main` em `--since=2026-09-11 --first-parent` (a janela pega alguns
mais antigos por causa da data de commit defasada):

| Regra | Disparos |
|---|---|
| R1 caso crítico sumiu do repo | 36 casos |
| R2 caso perdeu a marca crítica | 0 |
| R3 Aceite de caso crítico mudou | 35 casos |
| R4 teste que cita o caso sumiu ou foi pulado | 9 casos |
| **Commits que disparariam** | **33 de 4.655 (0,7%)** |

- **Erro do detector, a excluir:** 3 commits mexiam só em `prototipo-ui/` (protótipo, não contrato de tela).
  Sem eles, **30 commits em cerca de 13 semanas, uns 2 por semana.**
- **Erro do meu medidor, já corrigido:** o pathspec `Modules/*/Tests` não casa arquivos dentro da pasta;
  a primeira rodada acusou 55 testes sumidos, eram 9.
- **Nenhum dos 30 parece quebra acidental.** São telas aposentadas que levaram os casos junto
  (`SellReturn/Add`, `Produto/Unificado`, `Financeiro/ContasPagar`), Aceites ampliados ou reescritos, e
  pelo menos uma mudança real de segurança num caso `[T0]`: #12238 fez o superadmin ver a caixa de todas
  as empresas (UC-VOZ-13). Ou seja: a trava não teria pego bug nesta janela; o valor dela é você ver e
  autorizar a mudança antes, não pegar erro.
- **Ajuste antes de instalar:** comparar o Aceite com espaços normalizados (houve disparo por diferença
  só de espaço) e excluir `prototipo-ui/`.

Script da medição: `uc_critico_fp.py` (scratchpad desta sessão, não versionado). Próximo passo, se o [W]
quiser: instalar como aviso (comentário no PR, sem bloquear) e decidir depois se vira obrigatório.
