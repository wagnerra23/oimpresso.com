---
id: requisitos-financeiro-spec
slug: financeiro
title: "Especificação funcional — Financeiro"
type: spec
module: Financeiro
project: COPI
status: ativo
related_adrs:
  - 0154-rubrica-module-grade-v2
  - 0155-rubrica-module-grade-v3
  - 0156-rubrica-module-grade-v3-detail
na_justified_v3:
  D1.c: "Job `CriarTituloDeVendaJob` é `@deprecated` órfão (Onda 2, 2026-04-25) e nunca foi dispatched em produção; sincronização canônica de títulos a partir de transactions ocorre via `TituloAutoService::sincronizarDeTransacao` chamado diretamente pelo `TransactionObserver`. O constructor do Job recebe apenas `$transactionId` e extrai `business_id` da Eloquent (pattern legítimo de Job-por-ID), portanto a checagem `$businessId` no constructor não se aplica ao módulo."
pii: false
updated_at: 2026-05-16
last_updated: '2026-05-27'
version: '1.2'
owner: wagner
---

# Especificação funcional — Financeiro

> Convenção do ID: `US-FIN-NNN` para user stories, `R-FIN-NNN` para regras Gherkin.
> Campo `Implementado em` linka com a página React (`resources/js/Pages/...`) que atende a story.

## 1. Glossário rápido

- **Título** — direito a receber (`tipo=receber`) ou obrigação a pagar (`tipo=pagar`)
- **Baixa** — registro de pagamento parcial ou total de um título
- **Aging** — bucket de inadimplência (`<30 / 30-60 / 60-90 / >90 / >180 dias`)
- **OFX** — Open Financial Exchange, formato padrão de extrato bancário BR
- **CNAB 240/400** — formato remessa/retorno bancário brasileiro

(Vocabulário completo: [GLOSSARY.md](GLOSSARY.md))

## User stories

### US-FIN-001 · Listar Contas a Receber em aberto

> **Área:** ContasReceber
> **Rota:** `GET /financeiro/contas-receber`
> **Controller/ação:** `ContaReceberController@index`
> **Permissão Spatie:** `financeiro.contas_receber.view`

**Como** Larissa-financeiro
**Quero** ver todos os títulos a receber em aberto, com filtro por aging e por cliente
**Para** decidir quem ligar primeiro pra cobrar e quanto entra esta semana

**Implementado em:** `resources/js/Pages/Financeiro/Unificado/Index.tsx` · `Modules/Financeiro/Http/Controllers/UnificadoController.php` — aba A receber (a tela Contas a Receber virou redirect para ela em 2026-12-10)

**Definition of Done:**
- [ ] Rota acessível apenas com `financeiro.contas_receber.view` (`403` caso contrário)
- [ ] Scope `business_id = session('user.business_id')` em toda query
- [ ] Filtros via FormRequest: `aging`, `cliente_id`, `vence_de`, `vence_ate`, `valor_min`, `valor_max`
- [ ] Shape JSON via `->transform()` (sem Model inteiro, só `id`, `numero`, `cliente_nome`, `vencimento`, `valor_aberto`, `aging_bucket`, `origem_label`)
- [ ] Total agregado no header (somatório do filtro corrente, não da página)
- [ ] Test Feature `ContaReceberIndexTest` com auth + permissão + isolamento + filtros + paginação
- [ ] Dark mode + responsivo (`grid cols-1 md:cols-3 lg:cols-5`)
- [ ] Toast `sonner` em ações de baixa rápida

### US-FIN-002 · Lançar título a receber manual

> **Área:** ContasReceber
> **Rota:** `POST /financeiro/contas-receber`
> **Controller/ação:** `ContaReceberController@store`
> **Permissão Spatie:** `financeiro.contas_receber.create`

**Como** Larissa-financeiro
**Quero** cadastrar título a receber sem venda associada (ex: aluguel sublocação, comissão extra)
**Para** ter visão integral do que entra, mesmo o que não passa pelo POS

**Implementado em:** _pendente_ — tela planejada (`resources/js/Pages/Financeiro/ContasReceber/Create.tsx` não construída)

**Definition of Done:**
- [ ] FormRequest valida: `cliente_id` ou `cliente_descricao` (livre); `valor>0`; `vencimento >= hoje` (ou flag `retroativo` true); `categoria_id` opcional; `plano_conta_id` opcional; `parcelas[]` se `parcelado=true`
- [ ] Geração automática de `numero` sequencial business-isolado (com `lockForUpdate`)
- [ ] `origem='manual'`, `origem_id=null`
- [ ] Suporta parcelamento: 1 título com N parcelas linkadas via `titulo_pai_id`
- [ ] Test Feature cobre: validação, sequência, parcelamento (3x), permissão, isolamento
- [ ] Toast `sonner` "Título R$X criado para [cliente]"

### US-FIN-003 · Baixar título (parcial ou total)

> **Área:** ContasReceber
> **Rota:** `POST /financeiro/contas-receber/{titulo}/baixar`
> **Controller/ação:** `ContaReceberController@baixar`
> **Permissão Spatie:** `financeiro.contas_receber.baixar`

**Como** Larissa-financeiro
**Quero** baixar título quando recebo o pagamento (parcial ou total) com data, valor, conta bancária e meio
**Para** atualizar saldo da conta + status do título sem dupla digitação

**Implementado em:** `Modules/Financeiro/Http/Controllers/UnificadoController.php` · `UnificadoController::baixar` · `resources/js/Pages/Financeiro/Unificado/_components/FinBaixaSheet.tsx` · verificado@6f8f1cc (2026-07-27)

**Testado em:** `Modules/Financeiro/Tests/Feature/BaixaConservacaoValorContratoTest.php` (UC-FUNI-01..04, lane `financeiro-pest`) · `Modules/Financeiro/Tests/Feature/UnificadoBaixaDialogGuardTest.php`

**Detalhamento executável:** [recebimento parcial de parcela de cliente](features/recebimento-parcial-parcela/requirements.md) — trio SDD gerado por máquina em 2026-08-03; arquitetura proposta, ainda sem alteração de runtime.

> ⚠️ **Reconciliação factual 2026-07-27 (onda `sdd-from-source`).** A âncora dizia *"`_pendente_` —
> tela planejada, `ContasReceber/Show.tsx` modal de baixa não construída"*: **estava stale**. A baixa
> (parcial e total) está **construída e viva desde 2026-06-03**, só que **noutra tela** — o
> `FinBaixaSheet` da Visão Unificada, não a `ContasReceber/Show` (que nunca existiu; a própria
> ContasReceber está `deprecated`, US-FIN-064). O DoD abaixo também descreve
> `status = parcial`, que **o código não usa desde 2026-06-04**: a baixa parcial faz **SPLIT**
> (filho quitado + pai reduzido, `titulo_pai_id`) — decisão [W], comentário literal em `baixar()`.
> O contrato vivo passou a ser `CU-FIN-02..05` do
> [SDD do Financeiro](SDD-tela-financeiro-v1.0.md#61-núcleo-do-dinheiro-cu-fin). Os checkboxes do DoD
> ficam como estão (append-only do registro histórico) — quem manda hoje é o SDD + `casos.md`.

**Definition of Done:**
- [ ] FormRequest valida: `valor_baixa > 0`, `valor_baixa <= titulo.valor_aberto`, `data_baixa <= hoje`, `conta_bancaria_id` exists business, `meio_pagamento` enum
- [ ] `BaixaService::registrar()` cria `titulo_baixas` row + `caixa_movimentos` row (entrada) com `idempotency_key` único
- [ ] Recalcula `titulo.valor_aberto` = `valor_total - sum(baixas.valor)`
- [ ] Atualiza `titulo.status`: `aberto` se `valor_aberto = valor_total`, `parcial` se `0 < valor_aberto < valor_total`, `quitado` se `valor_aberto = 0`
- [ ] Dispara evento `Modules\Financeiro\Events\TituloBaixado`
- [ ] Cria `transaction_payment` retro-vinculado se `titulo.origem='venda'` (atualiza UltimatePOS core)
- [ ] Test Feature: parcial + total + over-baixa rejeitada + idempotência (mesmo `idempotency_key` 2x = 1 baixa) + isolamento

### US-FIN-004 · Listar Contas a Pagar com vencimento próximo

> **Área:** ContasPagar
> **Rota:** `GET /financeiro/unificado?lente=pagar` (`/financeiro/contas-pagar` redireciona para cá desde 2026-12-10)
> **Controller/ação:** `UnificadoController@index`
> **Permissão Spatie:** `financeiro.contas_pagar.view`

**Como** Larissa-financeiro
**Quero** ver fornecedores a pagar com filtro "vence nos próximos 7 dias", "vencidos", "agendados"
**Para** evitar juros por esquecimento e priorizar pagamentos críticos (ex: fornecedor que corta material)

**Implementado em:** `resources/js/Pages/Financeiro/Unificado/Index.tsx` (aba A pagar) · a tela própria saiu em 2026-12-10 ([W]: redirecionar)

**Definition of Done:**
- [ ] Mesmo padrão US-FIN-001, ajustado para `tipo=pagar`
- [ ] Filtro especial "Próximos 7 dias" como tab default
- [ ] Indicador visual de "atrasado" (badge vermelho) e "vence hoje" (badge âmbar)
- [ ] Total agregado: "Total a pagar próximos 7 dias: R$ X"

### US-FIN-005 · Cadastrar título a pagar com upload de boleto OCR

> **Área:** ContasPagar
> **Rota:** `POST /financeiro/contas-pagar`
> **Controller/ação:** `ContaPagarController@store`
> **Permissão Spatie:** `financeiro.contas_pagar.create`

**Como** Larissa-financeiro
**Quero** anexar PDF/imagem do boleto e o sistema preencher fornecedor, valor, vencimento, linha digitável
**Para** lançar 10 boletos em 5 minutos em vez de 25

**Implementado em:** _pendente_ — tela planejada (`resources/js/Pages/Financeiro/ContasPagar/Create.tsx` não construída)

**Definition of Done:**
- [ ] Upload aceita `application/pdf`, `image/png`, `image/jpeg` até 5MB
- [ ] `BoletoOcrService::extract()` retorna shape `{linha_digitavel, valor, vencimento, beneficiario_nome, beneficiario_documento}` (Onda 4 — fallback manual em Onda 1-2)
- [ ] Storage privado em `storage/app/financeiro/{business_id}/boletos/{uuid}.pdf` (NÃO public)
- [ ] FormRequest valida: arquivo opcional; se sem arquivo, todos os campos manuais
- [ ] Detecta duplicidade por `linha_digitavel` (warn, não bloqueia)
- [ ] Test Feature: upload + extração mockada + duplicidade + isolamento

### US-FIN-006 · Pagar título (registrar saída do caixa)

> **Área:** ContasPagar
> **Rota:** `POST /financeiro/contas-pagar/{titulo}/pagar`
> **Controller/ação:** `ContaPagarController@pagar`
> **Permissão Spatie:** `financeiro.contas_pagar.pagar`

**Como** Larissa-financeiro
**Quero** marcar título como pago indicando data, valor, conta bancária debitada e meio
**Para** atualizar saldo + ter histórico auditável

**Implementado em:** _pendente_ — tela planejada (`resources/js/Pages/Financeiro/ContasPagar/Show.tsx` modal pagar não construída)

**Definition of Done:**
- [ ] Cria `caixa_movimentos` row (saída) com `idempotency_key`
- [ ] Mesmo padrão US-FIN-003 (status: aberto/parcial/quitado)
- [ ] Calcula automaticamente juros de mora se `data_pagamento > vencimento` (config tenant: 0,33% a.d. + 2% multa)
- [ ] Test Feature: pagamento atrasado calcula juros + multa corretamente

### US-FIN-078 · DDA — boletos contra o CNPJ da empresa viram contas a pagar sugeridas — **P1**

> owner: — · priority: p1 · estimate: 12h · status: doing · type: story
> blocked_by: fonte do DDA (decisão + credencial [W] — ver BRIEFING §Depende do [W])

**Como** quem cuida do contas a pagar
**Quero** que os boletos emitidos contra o CNPJ da empresa cheguem sozinhos como contas a pagar sugeridas, já casadas com o fornecedor
**Para** não digitar boleto nem esquecer conta que o fornecedor registrou

**Implementado em:** _pendente_ — backend pronto (`Modules/Financeiro/Services/DdaService.php`, `Modules/Financeiro/Console/Commands/DdaSyncCommand.php`, teste `Modules/Financeiro/Tests/Feature/DdaContasPagarSugeridasTest.php`); faltam a tela de sugestões e a fonte real

**Origem:** lacuna P1 do levantamento de concorrência de 2026-10-25 (Omie, Conta Azul e Nibo trazem DDA). Em 2026-10-27 a API pública do Inter só cobre emissão/consulta de cobrança, saldo e extrato no código (`InterDriver`, `InterBankingClient`); nenhuma fonte encontrada documenta consulta de DDA no Inter. Por isso a fonte é uma interface (`FonteDda`) sem implementação ligada.

⚠️ **REGRA MESTRE — VALOR**: o boleto vira título a pagar; valor conferido por dois caminhos no teste.

**Aceite:**
- [x] Boleto da fonte grava sugestão em `fin_dda_boletos`, idempotente por (`business_id`, código de barras), sem criar título.
- [x] Fornecedor casado pelo CNPJ/CPF do beneficiário (só `supplier`/`both` da própria empresa).
- [x] Aceitar cria o título a pagar aberto (valor, vencimento, fornecedor, `forma_pagamento=boleto`); descartar encerra sem título; decisão só uma vez.
- [x] `financeiro:dda-sync` atrás de `FINANCEIRO_DDA_ENABLED` (default `false`), e sai com erro quando falta flag ou fonte.
- [ ] Tela de sugestões com aceitar/descartar e permissão `financeiro.contas_pagar.create`.
- [ ] Fonte real ligada (depende do [W]).

### US-FIN-079 · Pagar o título a pagar pelo banco (boleto e Pix), com aprovação e baixa automática — **P1**

> owner: — · priority: p1 · estimate: 16h · status: todo · type: story
> blocked_by: escopos de pagamento na integração Inter (ação [W] — ver BRIEFING §Depende do [W])

**Como** quem cuida do contas a pagar
**Quero** pagar o título pelo banco, por boleto ou Pix, a partir do próprio título
**Para** não redigitar no internet banking e ter a baixa feita quando o banco confirmar

**Implementado em:** _pendente_

⚠️ **REGRA MESTRE — VALOR**: saída de dinheiro. Nunca automático: cada pagamento é aprovado pelo usuário, com permissão própria e trilha de auditoria.

**Aceite:**
- [ ] Permissão própria `financeiro.contas_pagar.pagar_banco`, separada de registrar baixa.
- [ ] Cada pagamento exige confirmação explícita do usuário com valor, beneficiário e conta debitada; não há lote nem agendamento automático.
- [ ] Pedido ao banco idempotente (uma chave por título + tentativa) e registrado em trilha de auditoria (quem, quando, valor, resposta do banco).
- [ ] Baixa no título só quando o banco confirmar o pagamento (consulta ou webhook), nunca na hora do pedido.
- [ ] Atrás de flag desligada; teste no tenant 98 com o banco simulado.

### US-FIN-007 · Visualizar fluxo de caixa projetado

> **Área:** Caixa
> **Rota:** `GET /financeiro/caixa/projetado`
> **Controller/ação:** `CaixaController@projetado`
> **Permissão Spatie:** `financeiro.caixa.view`

**Como** Gestor (Wagner ou dono do tenant)
**Quero** ver gráfico de barras com saldo projetado dia-a-dia nos próximos 30/60/90 dias
**Para** decidir antecipar recebível, pegar empréstimo, segurar pagamento, etc.

**Implementado em:** _pendente_ — tela planejada (`resources/js/Pages/Financeiro/Caixa/Projetado.tsx` não construída)

**Definition of Done:**
- [ ] Endpoint retorna shape `{dias: [{data, saldo_inicial, entradas, saidas, saldo_final, alertas[]}], saldo_atual, periodo}` (não Model)
- [ ] Considera todos títulos abertos com `vencimento <= hoje + periodo`
- [ ] Alerta automático em dias com `saldo_final < 0` (badge "DESCOBERTO" + valor)
- [ ] Filtro por conta bancária (default: todas consolidado)
- [ ] Cache `business_id:caixa_projetado:{periodo}` invalidado em `TituloBaixado`/`TituloCriado` (5 min TTL)
- [ ] Gráfico Recharts com fill negativo vermelho
- [ ] Test Feature: cenário com descoberto + sem descoberto + isolamento

### US-FIN-008 · Cadastrar conta bancária

> **Área:** ContaBancaria
> **Rota:** `POST /financeiro/contas-bancarias`
> **Controller/ação:** `ContaBancariaController@store`
> **Permissão Spatie:** `financeiro.contas_bancarias.manage`

**Como** Larissa-financeiro
**Quero** cadastrar contas bancárias do business com banco, agência, conta, saldo inicial
**Para** segregar fluxo por conta e conciliar OFX por conta

**Implementado em:** _pendente_ — tela planejada (`resources/js/Pages/Financeiro/ContasBancarias/Form.tsx` não construída)

**Definition of Done:**
- [ ] FormRequest valida: `banco_codigo` (FEBRABAN), `agencia`, `conta`, `digito`, `tipo` enum (cc/poup/inv/caixa), `saldo_inicial >= 0`, `saldo_data` (default hoje)
- [ ] Cria `caixa_movimentos` row "saldo inicial" (`tipo=ajuste`, `valor=saldo_inicial`)
- [ ] Soft delete: conta com movimento histórico não pode ser hard-deleted (apenas inativada)
- [ ] Test Feature: criação + dupla com mesmo banco/agência/conta proibida (regra) + soft delete

### US-FIN-009 · Importar extrato OFX e conciliar

> **Área:** Conciliacao
> **Rota:** `POST /financeiro/conciliacao`
> **Controller/ação:** `ConciliacaoController@importar`
> **Permissão Spatie:** `financeiro.conciliacao.manage`

**Como** Larissa-financeiro
**Quero** subir o OFX que baixei do internet banking e o sistema mostrar match automático com meus títulos abertos
**Para** dar baixa em lote sem digitar nada e fechar mês com saldo batendo

**Implementado em:** `resources/js/Pages/Financeiro/Conciliacao/Index.tsx` · verificado@09767fc (2026-06-13)

**Definition of Done:**
- [ ] Upload `.ofx` até 10MB
- [ ] `OfxParserService::parse()` retorna shape `{transactions: [{fitid, data, valor, tipo, descricao}]}`
- [ ] `ConciliacaoMatcher::match()` heurística: `valor_exato + tolerancia_3_dias + descricao_fuzzy >= 80%`
- [ ] Cada extrato gera `conciliacao_runs` row com hash do arquivo (idempotente: 2x mesmo OFX = sem dupla)
- [ ] UI: 3 colunas — extrato (esquerda), match sugerido (centro), título oimpresso (direita)
- [ ] Aceitar match em lote (checkbox + "Confirmar X matches")
- [ ] Item sem match vira título manual ou descarte (com motivo)
- [ ] Test Feature: parse OFX real (fixture) + match exato + tolerância + idempotência

### US-FIN-010 · Emitir boleto bancário (CNAB ou via gateway)

> **Área:** Boleto
> **Rota:** `POST /financeiro/contas-receber/{titulo}/boleto`
> **Controller/ação:** `BoletoController@emitir`
> **Permissão Spatie:** `financeiro.boletos.emitir`

> **2026-12-10:** a emissão antiga do Financeiro (`TituloService` → `CnabDirectStrategy`, tabela `fin_boleto_remessas` / model `BoletoRemessa`) foi removida (#12228 e a migration `2026_12_10_120000_drop_fin_boleto_remessas`): não tinha chamador e a tabela tinha 0 linhas em produção. Boleto, remessa/retorno CNAB e o histórico da cobrança moram no PaymentGateway (`cobrancas`, `cnab_retorno_uploads`; ADR 0456). Onde esta US cita `CnabDirectStrategy`, `TituloService` ou `BoletoRemessa`, leia o equivalente no PaymentGateway.

**Como** Larissa-financeiro
**Quero** gerar boleto pra título a receber em 1 clique e mandar pro cliente por e-mail/WhatsApp
**Para** não depender do sistema do banco

**Implementado em:** _pendente_ — tela planejada (`resources/js/Pages/Financeiro/ContasReceber/Show.tsx` botão "Emitir boleto" não construída)

**Definition of Done:**
- [ ] BoletoService strategy: `CnabDirectStrategy` (lib `eduardokum/laravel-boleto`) OU `GatewayStrategy` (Asaas/Iugu) baseado em config do business
- [ ] Gera PDF + linha digitável + QR PIX (boleto híbrido)
- [ ] Storage `storage/app/financeiro/{business_id}/boletos-emitidos/{numero}.pdf`
- [ ] Cria `boleto_remessa` row (status `gerado` → `enviado` → `pago`/`vencido`)
- [ ] Webhook do gateway atualiza status (`BoletoController@webhook` com idempotência por `event_id`)
- [ ] Test Feature: geração + idempotência por `titulo_id` (re-emitir não duplica) + webhook update

### US-FIN-011 · DRE (Demonstração de Resultado)

> **Área:** Relatorio
> **Rota:** `GET /financeiro/relatorios/dre`
> **Controller/ação:** `RelatorioController@dre`
> **Permissão Spatie:** `financeiro.relatorios.view`

**Como** Contador (terceiro com role limitada) ou Gestor
**Quero** DRE do período (mês/trimestre/ano) com receita, custo, despesa, lucro líquido
**Para** declarar imposto / tomar decisão estratégica sem ligar pra Larissa

**Implementado em:** _pendente_ — tela planejada (`resources/js/Pages/Financeiro/Relatorios/Dre.tsx` não construída)

**Definition of Done:**
- [ ] Considera regime do business (`caixa` ou `competência`)
- [ ] Estrutura DRE BR padrão: Receita Bruta → (-) Deduções → Receita Líquida → (-) CMV → Lucro Bruto → (-) Despesas → EBITDA → (-) D&A → (-) Impostos → Lucro Líquido
- [ ] Drill-down: clicar em conta abre lista de transações que somaram
- [ ] Export PDF + Excel (SheetJS server-side) com cabeçalho fiscal do business
- [ ] Token shareable read-only (`/financeiro/relatorios/dre/share/{token}`) válido 7 dias — gerado por demanda do contador
- [ ] Test Feature: cenário com vendas + compras + despesas + DRE bate com soma manual

### US-FIN-012 · Aging de inadimplência

> **Área:** Relatorio
> **Rota:** `GET /financeiro/relatorios/aging`
> **Controller/ação:** `RelatorioController@aging`
> **Permissão Spatie:** `financeiro.relatorios.view`

**Como** Larissa-financeiro / Gestor
**Quero** ver quem deve, agrupado por bucket (`<30 / 30-60 / 60-90 / >90 / >180`) com total e detalhe
**Para** atacar inadimplência da maior pra menor (régua manual ou via Dunning futuro)

**Implementado em:** _pendente_ — tela planejada (`resources/js/Pages/Financeiro/Relatorios/Aging.tsx` não construída)

**Definition of Done:**
- [ ] Buckets configuráveis por tenant (default: 30/60/90/180)
- [ ] Agrupamento por cliente, com expansão pro detalhe dos títulos
- [ ] CTA "Cobrar via WhatsApp" abre `wa.me/{telefone}?text=...` template
- [ ] Test Feature: 5 títulos em buckets diferentes + total bate

### US-FIN-013 · Dashboard unificado de títulos (4 estados na mesma tela)

> **Área:** Dashboard
> **Rota:** `GET /financeiro` (entry point do módulo)
> **Controller/ação:** `DashboardController@index`
> **Permissão Spatie:** `financeiro.dashboard.view`

**Como** Larissa-financeiro
**Quero** abrir o módulo e ver os 4 estados (a receber abertos, a pagar abertos, recebidos no mês, pagos no mês) **na mesma tela**, com drill-down por click
**Para** ter overview do caixa em 5 segundos sem navegar entre 4 telas separadas

**Implementado em:** _pendente_ — tela Dashboard standalone deprecada 2026-06-06 (dormente, 301→/financeiro/unificado); overview consolidado no workspace Unificado.

**Layout obrigatório (ADR ui/0002):**

```
┌─ KPI Grid (4 cards clicáveis, mobile: 2x2 / desktop: 1x4) ─────────────┐
│ [📥 A RECEBER]  [📤 A PAGAR]   [✓ RECEBIDOS]   [✓ PAGOS]              │
│ Abertos:        Abertos:       Este mês:       Este mês:               │
│ R$ [redacted Tier 0]       R$ [redacted Tier 0]       R$ [redacted Tier 0]       R$ [redacted Tier 0]               │
│ 14 títulos      9 títulos      32 baixas       21 baixas               │
│ ⚠ 3 vencidos    ⚠ 2 vencidos   ↑ +12% vs mês   ↑ +5% vs mês           │
└────────────────────────────────────────────────────────────────────────┘

┌─ Filtros (collapsible em mobile) ──────────────────────────────────────┐
│ Tipo: [Todos] [Receber] [Pagar]   Status: [Todos] [Aberto] [Parcial]  │
│ Período vencimento: [DateRangePicker]   Cliente/Fornecedor: [autocomplete] │
│ Aging: [<30] [30-60] [60-90] [>90]   Conta bancária: [select]         │
└────────────────────────────────────────────────────────────────────────┘

┌─ Tabela única (TanStack Table, server-side pagination) ────────────────┐
│ # | Cliente/Forn. | Tipo  | Status   | Venc.   | Valor   | Saldo  | … │
│   |               |  📥📤 | ●○◐      |         |         |        |   │
├──┼───────────────┼───────┼──────────┼─────────┼─────────┼────────┼───┤
│ 1234 | João Silva | 📥 R  | ● aberto | 28/04   | 1.500   | 1.500  | …│
│ 1238 | Petrobras  | 📤 P  | ● aberto | 30/04   | 850     | 850    | …│
│ 1230 | Maria S.   | 📥 R  | ✓ quita. | 22/04   | 500     | 0      | …│
└────────────────────────────────────────────────────────────────────────┘
```

**Interações-chave:**
- Click no KPI "A RECEBER" → filtra tabela `tipo=receber, status IN (aberto, parcial)`
- Click no KPI "RECEBIDOS" → filtra `tipo=receber, status=quitado, data_baixa>=início_mês`
- Click em ⚠ vencidos → filtra `vencimento < hoje, status != quitado`
- Click em row da tabela → abre detalhe (modal ou drawer com baixas/eventos)
- Botão flutuante `[+ Novo título]` em desktop; FAB em mobile

**Definition of Done:**
- [ ] Endpoint retorna shape `{kpis: {receber_aberto, pagar_aberto, recebido_mes, pago_mes}, titulos: PaginatedCollection}`
- [ ] KPIs são server-side aggregations (não calcula no front); cache 5 min, invalidado em `TituloCriado`/`TituloBaixado`/`TituloCancelado`
- [ ] Tabela usa server-side pagination + sort + filter (TanStack Query + URL state)
- [ ] Filtros refletem em URL (`?tipo=receber&status=aberto`) — bookmarkable
- [ ] Mobile: KPIs em 2x2 grid, filtros em accordion, tabela em cards
- [ ] Dark mode + responsivo (`md:grid-cols-4`)
- [ ] Test Feature: KPIs corretos com seed de 20 títulos misturados + isolamento + drill-down
- [ ] Test E2E (Playwright): click KPI → URL muda → tabela filtra
- [ ] Performance: < 500ms p95 em 5k títulos

**NÃO faz parte do MVP (mover pra US futura se sair do escopo):**
- Gráfico de fluxo de caixa projetado (US-FIN-007 separada)
- Gráficos de tendência mês-a-mês (Onda 4)
- Export PDF do dashboard

### US-FIN-014 · Imprimir 2ª via boleto Inter pelo título financeiro (botão na tela /boletos)

> owner: wagner · priority: p1 · estimate: 4h · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — botão "Imprimir 2ª via" (rota `boletos.pdf` + `BoletoController@imprimir`) nunca construído; a tela `/boletos` foi aposentada (301 → `/financeiro/cobranca`).

## Contexto

Pedido Wagner 2026-05-13 (sessão fin-4 esclarecida) — fatia A do epic "Financeiro OfficeImpresso base + Inter boleto + integrar venda". OfficeImpresso (legacy Delphi) imprime 2ª via boleto via PDF — paridade.

O `InterDriver` do RB (`Modules/RecurringBilling/Services/Boleto/Drivers/InterDriver.php:86`) tinha método `pdf(string $nossoNumero): string` retornando PDF base64 via `InterApi->getPdfNossoNumero()`. ⚠️ Esse driver foi removido em 2026-11-24 ([#11409](https://github.com/wagnerra23/oimpresso.com/pull/11409)); o [`InterDriver` do PaymentGateway](../../../Modules/PaymentGateway/Services/Drivers/InterDriver.php), dono dos drivers desde a decisão b1, não tem `pdf()`, então a base aqui precisa ser refeita lá. Falta só wiring: rota + controller + botão na UI já existente `/boletos` (Onda 1 MVP).

Pré-req: titulo precisa ter `nosso_numero` populado (emissão prévia manual via tinker OU via fatia C de auto-emissão). Smoke usa titulo manualmente criado com nosso_numero gravado direto no DB.

## Acceptance criteria

- [ ] Rota nomeada `financeiro.boletos.pdf` — `GET /financeiro/boletos/{titulo}/pdf` com middleware `['auth','business','permission:financeiro.boletos.view']`
- [ ] Controller `Modules\Financeiro\Http\Controllers\BoletoController@imprimir(Titulo $titulo)` com route-model-binding (escopo Tier 0 automático via global scope `business_id`)
- [ ] Retorna 422 PT-BR `"Boleto ainda não foi emitido neste banco"` se `$titulo->nosso_numero` IS NULL
- [ ] Resolve driver via `app(BoletoDriverFactoryContract::class)->resolve($titulo->business_id)` — se factory não existe, criar adapter inline `match($business->boleto_driver_active) { 'inter' => new InterDriver($config), default => throw }`
- [ ] Try/catch sobre `$driver->pdf()` — exception API Inter → 502 PT-BR `"Banco indisponível, tente em alguns segundos"` + log com `[REDACTED]` no cpf_cnpj pagador (skill commit-discipline)
- [ ] Response `application/pdf` inline: `response(base64_decode($pdf), 200)->header('Content-Type','application/pdf')->header('Content-Disposition','inline; filename="boleto-'.$titulo->numero.'.pdf"')`
- [ ] Botão `<Button variant="outline" onClick={() => window.open(route('financeiro.boletos.pdf', titulo.id), '_blank')}>Imprimir 2ª via</Button>` em `Pages/Financeiro/Boletos/Index.tsx` linha da tabela — só renderiza se `titulo.nosso_numero != null`
- [ ] Pest Feature `Modules/Financeiro/Tests/Feature/ImprimirBoletoInterTest.php` (5 cenários): (1) titulo com nosso_numero biz=1 retorna 200 + content-type pdf; (2) titulo sem nosso_numero retorna 422 PT-BR; (3) sem permission retorna 403; (4) biz=99 logado tenta titulo biz=1 → 404 (Tier 0 enforcement); (5) Inter API throw mock → 502 PT-BR + log redacted
- [ ] Zero migration, zero model novo, zero ADR (puro wiring dentro de contrato existente)

## Plano de implementação

1. **Localizar controller** — `grep -r "BoletoController" Modules/Financeiro/` — adicionar método `imprimir`; se controller não existe ainda, criar minimal `Modules/Financeiro/Http/Controllers/BoletoController.php` com apenas action `imprimir`
2. **Rota** — `Modules/Financeiro/Routes/web.php` add `Route::get('boletos/{titulo}/pdf', [BoletoController::class,'imprimir'])->name('boletos.pdf')` dentro do group existente
3. **Driver resolver** — checar se `BoletoDriverFactory` existe em `Modules/RecurringBilling/Services/Boleto/`; se não, criar service simples lendo `rb_boleto_credentials` da tabela (DTO `BoletoConfig`)
4. **Permission Spatie** — registrar `financeiro.boletos.view` no boot do FinanceiroServiceProvider se ainda não estiver (R-FIN-002)
5. **Frontend** — coluna nova ou ícone Print na DataTable existente — usar `lucide-react` Printer icon
6. **Test fixture** — usar `InterApi` mock via Laravel `$this->mock(InterApi::class)` retornando `'%PDF-1.4\n... fake binary ...'` ou intercept via Saloon mock se driver migrar
7. **Smoke local** — criar titulo manual via tinker biz=1 com `nosso_numero='000000123'` (não chama Inter de verdade), clica botão, verifica PDF abre. Smoke real biz=4 só com Inter homologação configurado (US-RB-045 desbloqueada)

## Pegadinhas

- ⚠️ **Cert temp file**: InterDriver linha 91-99 grava `.pem` em `sys_get_temp_dir()` — em CI sem dir escrita, fail. Test usa Storage::fake('local') OU mock direto do `InterApi`
- ⚠️ **Tier 0 enforcement**: route-model-binding usa global scope `business_id` automaticamente — confirmar `Titulo` model tem trait `HasBusinessScope` ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md))
- ⚠️ **PDF size**: boletos Inter ~80-300KB; `Content-Length` setado pelo Laravel auto. Timeout default 30s ok
- ⚠️ **window.open `_blank`** — bloqueio popup; se Wagner reclamar, trocar por `<a target="_blank" href=...>` direto
- ⚠️ **Idempotência GET**: chamada idempotente — Inter API `getPdfNossoNumero` é GET no lado deles, sem custo de chamar 2x

## Out of scope (NÃO fazer aqui — fatias separadas)

- ❌ Emissão de boleto novo (US-FIN-016 — auto-emite via Observer)
- ❌ Fix BUG-3 purchase→titulo_pagar (US-FIN-015)
- ❌ Suporte a outros bancos no botão (C6/Asaas — fatia futura quando driver wireado)
- ❌ Download em massa (vários boletos zip) — não pediu
- ❌ Print server-side (envio direto pra impressora) — apenas abre PDF, usuário usa Ctrl+P do browser

## Refs

- `Modules/RecurringBilling/Services/Boleto/Drivers/InterDriver.php#L86` — método `pdf()` base (removido em 2026-11-24, [#11409](https://github.com/wagnerra23/oimpresso.com/pull/11409); o driver do PaymentGateway não tem `pdf()`)
- US-FIN-010 ARQ-0003 Boleto via Strategy (acima)
- [memory/requisitos/RecurringBilling/RUNBOOK-inter-pj.md](../RecurringBilling/RUNBOOK-inter-pj.md) — config cert Inter
- [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) — Tier 0 multi-tenant
- Skill `multi-tenant-patterns` (Tier A) — Pest cross-tenant biz=1 vs biz=99 obrigatório

### US-FIN-015 · Fix BUG-3 — Listener cria titulo_pagar pra purchase com payment_status=due

> owner: wagner · priority: p0 · estimate: 3h · status: done · type: story
> blocked_by: —

**Implementado em:** `Modules/Financeiro/Services/TituloAutoService.php` · `Modules/Financeiro/Observers/TransactionObserver.php` · verificado@dd3ed7c (2026-07-01) — branch `purchase => 'pagar'` (due/partial) no `sincronizarDeTransacaoInternal`; `CriarTituloDeVendaJob` legado deprecado (frontmatter `na_justified_v3`).

## Contexto

Pedido Wagner 2026-05-13 — fatia B do epic Financeiro/integrar-venda. **BUG-3 documentado em [CHANGELOG.md:23](CHANGELOG.md#L23):** `sincronizarDeVenda` retorna null pra `type !== 'sell'` → compras com `payment_status=due` não geram `fin_titulo_pagar`. Resultado: tela `/contas-pagar` está vazia mesmo com compras a prazo no UltimatePOS core. Bloqueia desbloqueio das US-FIN-004/005/006 (Contas a Pagar UI integration).

Spec gherkin já existe em §R-FIN-004 abaixo — implementação do contrato documentado, não decisão arquitetural nova.

## Acceptance criteria

- [ ] `Modules\Financeiro\Listeners\CriarTituloDeVenda::handle()` deixa de retornar early pra `$event->transaction->type !== 'sell'`
- [ ] Refatorar pra dispatch interno via `match($transaction->type) { 'sell' => $this->criarReceber($transaction), 'purchase' => $this->criarPagar($transaction), default => null }`
- [ ] `criarPagar(Transaction $transaction)` cria `fin_titulo_pagar` quando `payment_status === 'due'` com:
  - `origem = 'compra'`, `origem_id = $transaction->id`
  - `fornecedor_id = $transaction->contact_id` (valida `$contact->type IN ['supplier','both']` — se customer puro, log warning + skip)
  - `valor_total = $transaction->final_total`
  - `vencimento = $transaction->transaction_date + ($business->prazo_padrao_dias_pagar ?? 30) dias`
  - `business_id = $transaction->business_id` (Tier 0)
  - `parcela_numero = 1` (single) OU N rows se `transaction->payment_lines` tem N lines com `is_advance=false` e `paid_on > today`
- [ ] **DRY** — extrai `criarParcelas(Titulo $base, Collection $paymentLines): Collection<Titulo>` reutilizado em criarReceber + criarPagar
- [ ] Idempotência preservada — unique index `(business_id, origem, origem_id, parcela_numero)` já existe; re-disparo de evento não duplica
- [ ] **Zero regressão** type=sell — suite gold `Modules/Financeiro/Tests/Feature/AutoCriacaoTituloVendaTest.php` continua 6/6 PASS
- [ ] Pest Feature novo `Modules/Financeiro/Tests/Feature/AutoCriacaoTituloCompraTest.php` (5 cenários):
  1. purchase due single → 1 titulo_pagar com vencimento = transaction_date+30d
  2. purchase paid → nenhum titulo (early return correto)
  3. purchase due 3 parcelas → 3 titulos sequenciais com `parcela_numero=1,2,3`
  4. idempotência: dispatch 2x mesmo evento → 1 titulo (unique constraint catch + log)
  5. Tier 0: purchase biz=1 NÃO cria titulo em biz=99 (smoke cross-tenant obrigatório skill `multi-tenant-patterns`)
- [ ] Atualizar [CHANGELOG.md](CHANGELOG.md) — mover BUG-3 de "🟡 BUG-3" pra "✅ BUG-3 fix (US-FIN-015)"

## Plano de implementação

1. **Repro** — abrir `audits/2026-04-25-bugs-integration-test.md` (referenciado no CHANGELOG) — confirmar stack trace + linha exata do early-return
2. **Job órfão** — varrer `Modules/Financeiro/Jobs/` por job dispatched mas que não faz nada quando type=purchase (CHANGELOG menciona "Job órfão") — deletar ou wirear
3. **Refactor** — `CriarTituloDeVenda::sincronizarDeVenda()` → renomear pra `sincronizar()` (descritivo); manter wrapper deprecated 1 release
4. **Contact validation** — `Contact::find($contact_id)->type` em UltimatePOS é coluna varchar com valores `customer|supplier|both`; usar Enum cast PHP 8.4 OU validation em FormRequest se houver
5. **payment_lines fonte** — UltimatePOS grava parcelamento em `transaction_payments` (linhas pagas) E `transaction_sell_lines_purchase_lines` (não relevante aqui). Pra DUE não-pago, usar `transactions.final_total` + business config; pra parcelado due, usar `transactions.additional_notes` JSON (campo legacy) ou criar coluna `parcelas` se faltar — investigar primeiro
6. **Test fixtures** — Pest factories `TransactionFactory::purchase()->due()->forBusiness(1)` (criar se faltar)

## Pegadinhas

- ⚠️ **Job órfão**: CHANGELOG menciona "Job órfão" — antes de tocar Listener, audit `grep -r "TransactionSaved" Modules/Financeiro/Jobs/` pra entender se existe job duplicado/morto que precisa morrer junto
- ⚠️ **`type` enum UltimatePOS**: além de sell/purchase tem `sell_return`, `purchase_return`, `expense`, `opening_stock`, `production_*`, `stock_adjustment`, `stock_transfer` — `match` precisa ter `default => null` explícito (não cair em criarReceber por acidente)
- ⚠️ **Contact `type=both`**: cliente que também é fornecedor (raro mas existe — Larissa tem alguns) — purchase com Contact type=both é válido, NÃO logar warning nesse caso
- ⚠️ **Idempotência via unique index**: insert duplicado lança `Illuminate\Database\QueryException` SQLSTATE[23000] — catch + log info "idempotência: titulo já existe" SEM rethrow (evento pode ser retried em fila)
- ⚠️ **payment_status='due'**: UltimatePOS também tem `partial` (pago parcial) — decidir: criar titulo_pagar com valor_aberto = final_total - paid? Manter simples nesta fatia: só FULL due cria titulo; partial fica out-of-scope (BUG separado)
- ⚠️ **Tier 0**: skill `multi-tenant-patterns` exige fixture biz=99 + assert query biz=1 não vaza — sem isso PR é rejeitado em review

## Out of scope (NÃO fazer)

- ❌ Fix BUG-1/BUG-2 (TituloBaixa/CaixaMovimento missing em transaction_payment) — fatia separada Onda 2
- ❌ Fix BUG-4 cosmético (due→paid marca cancelado) — fatia separada
- ❌ UI Contas a Pagar — telas existem (Onda 1); só precisa do backend gerar os títulos
- ❌ Cálculo juros/multa pra vencido — R-FIN-006 Onda 2 separado
- ❌ Suporte a `partial` payment_status — fica out-of-scope (criar BUG-5?)

## Refs

- §R-FIN-004 (abaixo) — gherkin oficial
- [CHANGELOG.md:23](CHANGELOG.md#L23) — BUG-3 catalogado
- `Modules/Financeiro/audits/2026-04-25-bugs-integration-test.md` — root cause + repro
- [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) — Tier 0
- Skill `multi-tenant-patterns` (Tier A always-on)
- `Modules/Financeiro/Tests/Feature/AutoCriacaoTituloVendaTest.php` — gold suite preservada
- `Modules/Financeiro/Tests/Feature/TransactionObserverIntegrationTest.php` — 3 SKIP relacionados (Onda 1 deixou)

### US-FIN-016 · Auto-emite boleto Inter ao criar titulo_receber (Observer + Job idempotente)

> owner: wagner · priority: p1 · estimate: 8h · status: todo · type: story
> blocked_by: US-RB-045

**Implementado em:** _pendente_ — `TituloObserver` + `EmitirBoletoJob` + migration de colunas boleto nunca construídos (bloqueado por US-RB-045); emissão hoje é síncrona sob demanda, não auto-emissão no create.

## Contexto

Pedido Wagner 2026-05-13 — fatia C do epic Financeiro/integrar-venda + paridade OfficeImpresso. **Esta é a peça que fecha o ciclo**: venda due → titulo_receber criado (Onda 1 funciona) → boleto Inter emitido automaticamente → linha digitável + PDF persistidos no titulo → tela `/boletos` lista pronto pra imprimir (US-FIN-014).

Bloqueado por **US-RB-045** (Inter PJ Banking API homologação biz=4) — sem cert válido + client_id/secret, smoke real impossível. Pode rodar dev/test isolado com mocks antes, mas merge production exige homolog SEFAZ-Inter passar.

`InterDriver::emitirBoleto()` do PaymentGateway ([Modules/PaymentGateway/Services/Drivers/InterDriver.php:59](../../../Modules/PaymentGateway/Services/Drivers/InterDriver.php#L59)) implementa cria-boleto via API e retorna `CobrancaEmitidaResult` (até 2026-11-24 a referência era o `InterDriver::emitir()` do RB, removido em [#11409](https://github.com/wagnerra23/oimpresso.com/pull/11409)). Falta wiring assíncrono via Observer + Job.

Trade-off arquitetural: persistir PDF base64 inline na coluna (`pdf_base64` longtext ~300KB/linha) OU storage externo (`pdf_path` apontando pra `storage/app/boletos/{biz}/{id}.pdf`). **Recomendação**: storage externo — tabela leve + backup separado + cleanup periódico. Decisão antes da migration.

## Acceptance criteria

### Schema
- [ ] Migration `2026_05_13_HHMMSS_add_boleto_columns_to_fin_titulos.php`:
  - `nosso_numero` VARCHAR(50) NULL + UNIQUE index `(business_id, nosso_numero)`
  - `linha_digitavel` VARCHAR(60) NULL
  - `codigo_barras` VARCHAR(60) NULL
  - `pix_qrcode` TEXT NULL
  - `pdf_path` VARCHAR(255) NULL (storage relativo: `boletos/{biz}/{id}.pdf`)
  - `boleto_status` ENUM('pendente','emitido','falha_emissao','cancelado') DEFAULT 'pendente'
  - `boleto_emitido_em` TIMESTAMP NULL
  - `boleto_falha_motivo` TEXT NULL
- [ ] Idempotente (Up: check `Schema::hasColumn` antes de add); Down reverso

### Observer
- [ ] `Modules\Financeiro\Observers\TituloObserver::created(Titulo $titulo)` dispatch `EmitirBoletoJob::dispatch($titulo->id, $titulo->business_id)` quando TODAS true:
  - `$titulo->tipo === 'receber'`
  - `$titulo->valor_aberto > 0`
  - `$business->boleto_driver_active === 'inter'` (coluna em businesses OU config `fin_boleto_config`)
  - `$business->hasBoletoCredentials()` (cert + client_id configurados em `rb_boleto_credentials`)
  - `$titulo->cliente->permite_boleto !== false` (opt-out por cliente — Larissa B2C raramente quer boleto)
- [ ] Registrado em `FinanceiroServiceProvider::boot()`: `Titulo::observe(TituloObserver::class)`

### Job
- [ ] `Modules\RecurringBilling\Jobs\EmitirBoletoJob` (criar se não existe) com:
  - Queue `financeiro-boleto` (dedicated — não bloqueia financeiro genérica)
  - `tries = 3`, `backoff = [60, 120, 240]` (segundos)
  - Constructor `(int $tituloId, int $businessId)` — NUNCA `Titulo $titulo` direto (skill multi-tenant: business_id explícito em fila)
  - `handle()`: `Titulo::withoutGlobalScopes()->where('business_id',$this->businessId)->findOrFail($this->tituloId)` (job já scopa explícito)
  - **Idempotência guard**: `if ($titulo->nosso_numero) return;` no início
  - **Lock**: `Cache::lock("emitir-boleto-{$tituloId}", 60)->block(5, function() { ... })` — evita race 2 jobs paralelos
  - Resolve `BoletoDriverFactory::resolve($businessId)` → `BoletoDriverContract`
  - Chama `$driver->emitir([pagador_nome, pagador_cpf_cnpj, pagador_*, valor, data_vencimento, numero_documento => "FIN-{$titulo->id}", instrucoes => $business->boleto_instrucoes])`
  - Persiste: `$titulo->update(['nosso_numero' => $r->nossoNumero, 'linha_digitavel' => $r->linhaDigitavel, 'codigo_barras' => $r->codigoBarras, 'pix_qrcode' => $r->pixQrCode, 'pdf_path' => $this->salvarPdf($r->pdfBase64, $titulo), 'boleto_status' => 'emitido', 'boleto_emitido_em' => now()])`
  - `salvarPdf()`: `Storage::disk('local')->put("boletos/{$titulo->business_id}/{$titulo->id}.pdf", base64_decode($r->pdfBase64))` → retorna path relativo
  - `failed(Throwable $e)`: `Titulo::find($this->tituloId)?->update(['boleto_status' => 'falha_emissao', 'boleto_falha_motivo' => substr($e->getMessage(), 0, 500)])` + Log alert PII redacted

### Factory + Config
- [ ] `Modules\RecurringBilling\Services\Boleto\BoletoDriverFactory::resolve(int $businessId): BoletoDriverContract` lê `rb_boleto_credentials` table (driver + config encrypted)
- [ ] Bindar em `RecurringBillingServiceProvider::register()` como singleton
- [ ] Coluna `businesses.boleto_driver_active` ENUM('inter','c6','asaas','cnab','none') DEFAULT 'none' (migration separada OU adicionar nesta)

### Tests Pest (`Modules/Financeiro/Tests/Feature/AutoEmissaoBoletoInterTest.php`)
- [ ] Cenário 1: biz sem `boleto_driver_active='inter'` → criar titulo NÃO dispatch (Bus::fake assertNotDispatched)
- [ ] Cenário 2: biz com inter + cert → criar titulo dispatch job, job executa mock InterApi → titulo recebe nosso_numero + linha_digitavel + pdf_path
- [ ] Cenário 3: idempotência: rodar handle() 2x mesmo titulo → 1 chamada Inter API (lock + guard)
- [ ] Cenário 4: Inter API throw → status=falha_emissao + motivo gravado + log PII redacted
- [ ] Cenário 5: Tier 0 cross-tenant: dispatch biz=1 não toca titulo biz=99 (skill multi-tenant-patterns)
- [ ] Cenário 6: cliente com `permite_boleto=false` → NÃO dispatch
- [ ] Cenário 7: titulo tipo='pagar' → NÃO dispatch (só receber emite boleto pra cobrar terceiro)

### Smoke real biz=4 (ROTA LIVRE)
- [ ] **Pré-flight**: US-RB-045 desbloqueada + cert Inter biz=4 carregado em `rb_boleto_credentials` (homologação)
- [ ] Criar titulo manual biz=4 valor R$ [redacted Tier 0] vencimento +5d via tinker
- [ ] Job processa → Inter homolog retorna boleto válido → linha_digitavel passa validação DV mod10 → PDF salvo em `storage/app/boletos/4/{id}.pdf` abre
- [ ] Cancelar boleto via tinker `$driver->cancelar($titulo->nosso_numero, 'ACERTOS')` — não deixar lixo Inter homolog
- [ ] Wagner aprova screenshot do boleto homolog antes de prosseguir prod

### Docs
- [ ] `memory/requisitos/Financeiro/RUNBOOK-emitir-boleto-inter.md` com: config cert, config business, troubleshooting 5 erros comuns Inter (401 cert inválido, 403 conta sem PJ, 422 CPF pagador inválido, 500 Inter outage, timeout)
- [ ] Atualizar [CHANGELOG.md](CHANGELOG.md) Onda 3 → mover boleto Strategy pra Entregue

## Plano de implementação ordenado

1. **Decisão arquitetural** (30min): pdf_path vs pdf_base64. Recomendação storage externo — confirmar com Wagner ou ADR mini se preferir base64
2. **Migration** (1h): colunas + índices + idempotente
3. **Factory + Config** (1h): BoletoDriverFactory + binding + `businesses.boleto_driver_active`
4. **Observer + boot wiring** (30min)
5. **Job** (2h): EmitirBoletoJob com lock + idempotência + failed handler + PII redact
6. **Tests Pest** (2h): 7 cenários — mocks InterApi via `$this->mock(InterApi::class)` ou Saloon Mock
7. **Smoke local** (30min): tinker biz=1 com mock cert + assert DB persistido
8. **Smoke real biz=4** (1h): só após US-RB-045 — Wagner participa
9. **Docs RUNBOOK** (30min)

## Pegadinhas críticas

- ⚠️ **Storage path Hostinger**: `storage/app/boletos/` precisa permission 755 + writable; smoke deploy primeiro
- ⚠️ **Cert mTLS arquivo físico**: `InterDriver::writeTempCert()` linha 91-99 grava em `sys_get_temp_dir()` — em CT 100 ok; em **Hostinger** investigar se tmp persiste entre requests (PHP-FPM pode limpar). Workaround: gravar em `storage/app/inter-cert-cache/{biz}/` permanente
- ⚠️ **Race condition**: 2 jobs paralelos mesmo titulo (retry sem idempotência) → 2 boletos Inter cobrando o cliente 2x. Lock pessimista OBRIGATÓRIO. Test cenário 3 verifica.
- ⚠️ **LGPD**: PDF contém CPF/CNPJ pagador embed binário. Retenção: enquanto titulo `valor_aberto > 0` mantém; após quitado +90d arquivar S3 cold storage (fora-de-escopo desta fatia mas anotar)
- ⚠️ **Inter rate limit**: ~10 boletos/seg conta PJ básica. Em criação massiva (importação 1000 vendas pendentes), job precisa `RateLimiter::for('inter-emissao')->limit(8)->everySeconds(1)` — anotar pra Onda 4 batch
- ⚠️ **business.boleto_driver_active='none'**: default. Não emitir nunca a menos que admin explícito ative — evita emissão inadvertida em biz que não pediu
- ⚠️ **ROTA LIVRE Modules/Vestuario (biz=4)**: 99% volume B2C balcão → boleto só faz sentido B2B/atacado. `cliente.permite_boleto` flag opt-in evita emitir pra todo CPF de varejo. **CONFIRMAR com Wagner**: default `null` (não-emite) ou `true` (emite e cliente desativa caso a caso)?
- ⚠️ **InterDriver retorna `pdfBase64`** no `BoletoResult` — converter pra path no Job, não persistir base64 no DB
- ⚠️ **Numero_documento Inter unique**: usar `"FIN-{$titulo->id}"` (8-12 chars); se titulo deletado e recriado com mesmo id (impossível em Eloquent normal), Inter rejeita 409 — sufixar `-RETRY-{n}` em retry após 409
- ⚠️ **`numero_documento` aceita apenas alfanumérico ≤30 chars** na Inter API — sanitizar

## Out of scope (NÃO fazer aqui)

- ❌ Boleto C6/Asaas auto-emissão — driver existe, mas wiring é fatia separada (Factory já abstrai)
- ❌ NFe55 automática pós-pagamento — US-RB-001 já existe separada
- ❌ Conciliação webhook Inter pagou → baixa titulo — `ProcessInterWebhookJob` já existe; integração com Titulo é fatia separada (na real é US-RB-041)
- ❌ PIX cob — `InterPixCobDriver` separado, fatia futura
- ❌ Régua cobrança quando boleto vence — US-RB-031 separado
- ❌ Storage S3 boletos — local agora; S3 depois (sem ADR mãe ainda)
- ❌ Batch backfill (emitir boleto pra TODOS titulos abertos existentes) — comando artisan separado se Wagner pedir

## Refs

- [Modules/PaymentGateway/Services/Drivers/InterDriver.php](../../../Modules/PaymentGateway/Services/Drivers/InterDriver.php) — base (antes o driver do RB, removido em 2026-11-24, [#11409](https://github.com/wagnerra23/oimpresso.com/pull/11409))
- [memory/requisitos/RecurringBilling/RUNBOOK-inter-pj.md](../RecurringBilling/RUNBOOK-inter-pj.md) — config homolog
- [memory/requisitos/RecurringBilling/SPEC.md](../RecurringBilling/SPEC.md) §US-RB-001 — peça seguinte (NFe55)
- [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) — Tier 0 IRREVOGÁVEL
- US-RB-045 — Inter PJ Banking API (bloqueador homolog)
- US-RB-040 — Cobertura Pest 3 drivers (relacionado, deve seguir junto)
- Skill `multi-tenant-patterns` (Tier A) — Pest cross-tenant
- Skill `commit-discipline` (Tier A) — PII redact + 1 PR ≤300 LOC (esta fatia talvez vire 2 PRs: migration+observer separado de job+tests)

## 3. Regras de negócio (Gherkin)

### R-FIN-001 · Isolamento multi-tenant por business_id

```gherkin
Dado que um usuário pertence ao business A
Quando ele acessa qualquer recurso do módulo Financeiro
Então só vê registros com `business_id = A`
E qualquer query manual que não inclua o scope é bloqueada por GlobalScope
```

**Implementação:** Trait `Modules\Financeiro\Models\Concerns\BusinessScope` com `addGlobalScope` em todo Model do módulo. Controllers fazem `where('business_id', session('user.business_id'))` defensivamente.
**Testado em:** `Modules/Financeiro/Tests/Feature/MultiTenantIsolationTest` — valida 12 rotas com 2 businesses + assert nenhum vazamento cross-business.

### R-FIN-002 · Permissão Spatie `financeiro.contas_receber.view`

```gherkin
Dado que um usuário não tem `financeiro.contas_receber.view`
Quando ele acessa GET /financeiro/contas-receber
Então recebe 403
```

**Implementação:** `Route::middleware('can:financeiro.contas_receber.view')` no group do módulo. Permissões registradas no `ServiceProvider::boot` via `Permission::create()` se não existir, gated por config flag.
**Testado em:** _lacuna_ — sem teste dedicado da matriz de permissões do Financeiro (reconciliação 2026-06-23; cobertura a criar).

### R-FIN-003 · Auto-criação de título a partir de venda `due`

```gherkin
Dado uma venda finalizada com `payment_status = due` e `final_total = 1000`
Quando o evento `Modules\Connector\Events\TransactionSaved` é disparado
Então o módulo Financeiro cria um `titulo_receber` com `valor_total = 1000`, `status = aberto`, `origem = venda`, `origem_id = transaction.id`, `vencimento = transaction.transaction_date + business.prazo_padrao_dias`
E o título tem `business_id = transaction.business_id`
E criar 2x não duplica (idempotência por `origem + origem_id`)
```

**Implementação:** `Modules\Financeiro\Listeners\CriarTituloDeVenda` escuta `TransactionSaved` (do core) e roda em queue `financeiro`. Idempotência: `unique index (business_id, origem, origem_id, parcela_numero)`.
**Testado em:** `Modules/Financeiro/Tests/Feature/TituloAutoServiceTest.php` — auto-criação de título de venda: idempotência (2× não duplica), business_id herdado, payment_status=paid não cria.

### R-FIN-004 · Auto-criação de título a partir de compra `due`

```gherkin
Dado uma compra (purchase) finalizada com `payment_status = due`
Quando o evento `TransactionSaved` é disparado com `type = purchase`
Então cria `titulo_pagar` análogo a R-FIN-003
```

**Implementação:** Mesmo listener, branch por `transaction.type`.
**Testado em:** `Modules/Financeiro/Tests/Feature/TituloAutoServiceExpenseTest.php` — auto-criação de título de compra (expense DUE/PAID/PARTIAL) + isolamento Tier 0 cross-business.

### R-FIN-005 · Idempotência de baixa por `idempotency_key`

```gherkin
Dado um título com valor_aberto = 500
Quando duas requests POST /baixar chegam com mesmo `idempotency_key`
Então apenas a primeira efetiva a baixa
E a segunda retorna 200 com o mesmo registro de baixa (sem efeito colateral)
E `caixa_movimentos` não é duplicado
```

**Implementação:** `BaixaService::registrar()` faz `firstOrCreate(['idempotency_key' => $key], [...])` em transação. Frontend gera `idempotency_key = uuid()` no submit.
**Testado em:** _lacuna_ — sem teste dedicado de idempotência de baixa por idempotency_key (reconciliação 2026-06-23; cobertura a criar).

### R-FIN-006 · Cálculo de juros de mora

```gherkin
Dado um título a pagar vencido há 10 dias
E o business tem config `juros_mora_diario = 0.0033`, `multa_atraso = 0.02`
E o valor original = 1000
Quando Larissa registra pagamento hoje
Então o sistema sugere `valor_total_pagar = 1000 * (1 + 0.02) + (1000 * 0.0033 * 10) = 1053`
E Larissa pode override (com motivo audit log)
```

**Implementação:** `JurosMoraService::calcular(Titulo, dataPagamento)` retorna `{principal, multa, juros, total}`. UI pre-fill no modal de pagamento.
**Testado em:** _lacuna_ — sem teste dedicado de cálculo de juros de mora (reconciliação 2026-06-23; cobertura a criar).

### R-FIN-007 · Conciliação OFX idempotente por hash do arquivo

```gherkin
Dado um arquivo OFX com hash SHA256 = X
Quando Larissa importa o mesmo arquivo 2x
Então a 2ª importação detecta duplicidade e retorna `conciliacao_run` existente
E nenhuma transação extra é criada
```

**Implementação:** `conciliacao_runs.file_hash` UNIQUE por `business_id`. Antes de parse, calcular hash + check.
**Testado em:** `Modules/Financeiro/Tests/Feature/ConciliacaoUploadDedupeTest.php` — dedupe/idempotência de upload de conciliação (mesmo arquivo não reimporta).

### R-FIN-008 · Soft delete preserva integridade contábil

```gherkin
Dado uma conta bancária com 50 movimentos históricos
Quando o usuário tenta deletar essa conta
Então a request é bloqueada com erro "Conta com histórico não pode ser removida"
E a conta pode ser inativada (`status = inativo`)
E continua aparecendo em relatórios históricos mas não em selects de novos lançamentos
```

**Implementação:** Trait `SoftDeletes` + override `delete()` que verifica `caixa_movimentos()->exists()`.
**Testado em:** _lacuna_ — sem teste dedicado de soft-delete de conta bancária (reconciliação 2026-06-23; cobertura a criar).

### R-FIN-009 · Plano de contas BR pré-seedado por business

```gherkin
Dado um novo business é criado
Quando o evento `BusinessCreated` (UltimatePOS core) dispara
Então 47 contas do plano padrão Receita Federal são seedadas com `business_id` correto
E o tenant pode editar (renomear/criar/inativar) mas códigos protegidos (`1.1.01.001` Caixa, `3.1.01.001` Receita Bruta) não podem ser deletados
```

**Implementação:** `Modules\Financeiro\Listeners\SeedPlanoContasPadrao` + array em `database/seed-data/plano_contas_br.php`.
**Testado em:** _lacuna_ — sem teste dedicado de seed do plano de contas (reconciliação 2026-06-23; cobertura a criar).

### R-FIN-010 · DRE respeita regime do business (caixa vs competência)

```gherkin
Dado business com `regime_contabil = competencia`
Quando uma venda é emitida em 2026-04-30 com vencimento 2026-05-15
Então a receita aparece no DRE de abril (data da venda)

Dado business com `regime_contabil = caixa`
Quando a mesma venda é baixada apenas em 2026-05-20
Então a receita aparece no DRE de maio (data da baixa)
```

**Implementação:** `RelatorioService::dreQuery(Business)` switch em regime, group by `transaction_date` ou `paid_at`.
**Testado em:** _lacuna_ — DreControllerTest cobre render/props do DRE, mas NÃO o switch de regime caixa×competência (reconciliação 2026-06-23; cobertura específica a criar).

### R-FIN-011 · Boleto remessa não duplica

```gherkin
Dado um título a receber sem boleto emitido
Quando Larissa clica "Emitir boleto" 2x rápido
Então apenas 1 PDF/linha-digitável é gerado
E a 2ª chamada retorna o boleto existente
```

**Implementação:** `boleto_remessa.titulo_id` UNIQUE WHERE status IN (gerado, enviado). Re-emitir só após cancelar anterior.
**Testado em:** _lacuna_ — sem teste dedicado de não-duplicação de remessa de boleto (reconciliação 2026-06-23; cobertura a criar).

### R-FIN-012 · Webhook gateway com `event_id` único

```gherkin
Dado um webhook do Asaas chega com `event_id = ASAAS-X-001`
Quando o mesmo `event_id` chega 2x (Asaas at-least-once)
Então a 2ª request retorna 200 sem reprocessar
E `boleto_remessa.status` não muda 2x
```

**Implementação:** Tabela `pg_webhook_events` (compartilhada com PaymentGateway de RecurringBilling) com `(provider, event_id) UNIQUE`.
**Testado em:** _lacuna_ — sem teste dedicado de idempotência de webhook por event_id (reconciliação 2026-06-23; cobertura a criar).

### R-FIN-013 · Permissão `financeiro.relatorios.share` para link público

```gherkin
Dado um usuário sem `financeiro.relatorios.share`
Quando ele tenta gerar um link compartilhável de DRE
Então recebe 403
```

**Implementação:** Permissão separada de `financeiro.relatorios.view`. Token assinado HMAC-SHA256 com payload `{business_id, periodo, exp}`. Validação no controller `share`.
**Testado em:** _lacuna_ — sem teste dedicado de permissão de share de relatório (reconciliação 2026-06-23; cobertura a criar).

### R-FIN-014 · Auditoria via `activity_log` Spatie

```gherkin
Dado uma baixa de R$ [redacted Tier 0] em 2026-04-24
Quando Wagner consulta `activity_log`
Então existe row com `causer_id = user`, `subject_type = TituloBaixa`, `subject_id`, `description = baixa.criada`, `properties.valor = 500`
```

**Implementação:** Trait `LogsActivity` em todo Model crítico (`Titulo`, `TituloBaixa`, `CaixaMovimento`).
**Testado em:** _lacuna_ — auditoria coberta parcialmente por FinanceiroAuditLoggerTest (redação PII/retention), sem teste da estrutura de row activity_log de R-FIN-014 (reconciliação 2026-06-23).

### R-FIN-015 · Pré-população de "agora" sem shift +3h

```gherkin
Dado o business tem `time_zone = America/Sao_Paulo`
Quando Larissa abre o form de baixa
Então o campo `data_baixa` vem pré-preenchido com `format_now_local()` (não `format_date(now())`)
E o valor refletido é o "agora" no fuso do business, sem shift histórico
```

**Implementação:** Helpers `format_now_local()` (já existe em `App\Util`) — ver auto-memória `feedback_format_now_local_e_default_datetime.md`.
**Testado em:** _lacuna_ — sem teste dedicado de pré-população de "agora" sem shift +3h (reconciliação 2026-06-23; cobertura a criar).

## 4. Decisões pendentes

- [ ] Gateway boleto/PIX MVP: Sicoob (banco da ROTA LIVRE) vs Asaas (multi-banco)?
- [ ] Plano free vs Pro: limite 50 títulos/mês ou só remover boleto/PIX/OFX do free?
- [ ] Take rate sobre boleto: oimpresso retém vs split com tenant?
- [ ] DRE básico já no MVP ou só na Onda 4?
- [ ] OCR de boleto: Tesseract local ou API (AWS Textract / Google Cloud Vision)?

## 5. Referências cruzadas

- **Auto-memória:** `reference_ultimatepos_integracao.md`, `reference_db_schema.md`, `feedback_format_now_local_e_default_datetime.md`, `cliente_rotalivre.md`
- **Origem da ideia:** `_Ideias/Financeiro/evidencias/conversa-claude-2026-04-mobile.md` (após import)
- **Design:** `memory/requisitos/_DesignSystem/adr/ui/0006-padrao-tela-operacional.md`
- **Módulos relacionados:** [NfeBrasil](../NfeBrasil/), [RecurringBilling](../RecurringBilling/)

### US-FIN-017 · Boletos — Sheet Emitir multi-título (bulk emission)

> owner: wagner · priority: p1 · estimate: 6h · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — `BoletoBatchService::emitirBatch` + Sheet multi-título nunca construídos; a tela `/boletos` foi aposentada (301 → `/financeiro/cobranca`).

Sheet lateral em `/financeiro/boletos` pra emitir N boletos de uma vez a partir de títulos a receber em aberto.

**Origem:** Q2 do amendment Q1-Q5 (sessão 2026-05-14) — cortado do F3 inicial #845 pra manter 1 PR = 1 intent. Pré-requisito de escala quando >10 boletos/dia.

**Acceptance criteria:**
- Botão "Emitir boleto" no header da tela `/financeiro/boletos` (orange primary)
- Click abre Sheet lateral 600px com header "a partir de títulos a receber"
- Filter row: dropdown "Conta emissora" + input "Vencimento padrão" (date)
- Lista checkbox Titulo (status=aberto, tipo=receber, sem boleto emitido ainda) — paginada
- Backend: `BoletoBatchService::emitirBatch(business_id, titulo_ids, conta_id, vencimento)` em transação — itera + delega `TituloService::emitirBoleto`
- Idempotência: `idempotency_key Str::uuid` (ADR tech/0001)
- Error handling parcial: se 1 falha, mostra `{ok: [...], failed: [...]}` e abre só os ok
- Pest GUARD: cross-tenant + idempotência + bulk transaction

**Refs:** F3 PR #845, `memory/requisitos/Financeiro/boletos-visual-comparison.md` §Q2, `prototipo-ui/prototipos/boletos/cowork-app.jsx` (removido em 2026-05-20, 1070e3759b7) §SheetEmitirBoleto
**Estimate:** 6h (IA-pair fator 10x)

### US-FIN-018 · Boletos — Sheet Remessa/Retorno CNAB upload + processing

> owner: wagner · priority: p2 · estimate: 16h · type: story
> blocked_by: —

> **2026-12-10:** a emissão antiga do Financeiro (`TituloService` → `CnabDirectStrategy`, tabela `fin_boleto_remessas` / model `BoletoRemessa`) foi removida (#12228 e a migration `2026_12_10_120000_drop_fin_boleto_remessas`): não tinha chamador e a tabela tinha 0 linhas em produção. Boleto, remessa/retorno CNAB e o histórico da cobrança moram no PaymentGateway (`cobrancas`, `cnab_retorno_uploads`; ADR 0456). Onde esta US cita `CnabDirectStrategy`, `TituloService` ou `BoletoRemessa`, leia o equivalente no PaymentGateway.

**Implementado em:** _parcial_ · `resources/js/Pages/Financeiro/Cobranca/_components/SheetRemessaRetorno.tsx` · verificado@dd3ed7c (2026-07-01) — Sheet UI existe mas roda com dados MOCK (F3 UI-only); backend CnabDirectStrategy (gerarRemessa e processarRetorno) + upload e parse do .RET ainda pendentes.

Sheet lateral pra upload de arquivo de Remessa CNAB (.REM) + processamento de arquivo de Retorno CNAB (.RET).

**Origem:** Q3 do amendment Q1-Q5 (sessão 2026-05-14) — cortado do F3 #845 porque `CnabDirectStrategy` hoje é MOCK. Onda 2 quando virar prod.

**Depende:** ADR `arq/0011-cnab-direct-strategy-prod.md` pendente + lib `eduardokum/laravel-boleto` fork.

**Acceptance criteria:**
- Botão "Remessa/Retorno" no header (outline, ao lado de "Emitir boleto")
- Sheet com 2 tabs: Remessa + Retorno
- Tab Remessa: dropdown conta + lista pendentes + botão "Gerar arquivo REM" (download CNAB 240/400)
- Tab Retorno: file upload .RET + parser → summary (liquidados/vencidos/rejeitados) + botão "Processar"
- Backend: `CnabDirectStrategy::gerarRemessa()` + `CnabDirectStrategy::processarRetorno()`
- Idempotency: `hash_sha256` no Arquivo do .RET; mesmo arquivo não processa 2×
- Pest GUARD: parser layout 240 + 400 + cross-tenant

**Estimate:** 16h (M-L)

### US-FIN-019 · Boletos — Drawer timeline cronológica rica via activity_log Spatie

> owner: wagner · priority: p2 · estimate: 4h · status: todo · type: story
> blocked_by: —

> **2026-12-10:** a emissão antiga do Financeiro (`TituloService` → `CnabDirectStrategy`, tabela `fin_boleto_remessas` / model `BoletoRemessa`) foi removida (#12228 e a migration `2026_12_10_120000_drop_fin_boleto_remessas`): não tinha chamador e a tabela tinha 0 linhas em produção. Boleto, remessa/retorno CNAB e o histórico da cobrança moram no PaymentGateway (`cobrancas`, `cnab_retorno_uploads`; ADR 0456). Onde esta US cita `CnabDirectStrategy`, `TituloService` ou `BoletoRemessa`, leia o equivalente no PaymentGateway.

**Implementado em:** _pendente_ — endpoint `GET /financeiro/boletos/{id}/timeline` + seção "Linha do tempo" no drawer nunca construídos.

Adicionar timeline cronológica no drawer detalhe do `/financeiro/boletos` mostrando todos os eventos do BoletoRemessa (criação → envio → pagamento → cancelamento).

**Origem:** Q5 do amendment Q1-Q5 (sessão 2026-05-14) — drawer F3 #845 é simplificado; timeline rica fica F2.

**Backbone:** `BoletoRemessa` JÁ usa `LogsActivity` trait Spatie. Falta expor frontend.

**Acceptance criteria:**
- Endpoint `GET /financeiro/boletos/{id}/timeline` retorna `[{ts, action, causer_name, properties_diff}]`
- Drawer renderiza seção "Linha do tempo" abaixo dos campos atuais
- Mapping `action → label PT-BR` (created → "Boleto criado", updated.status=enviado → "Enviado ao gateway", etc)
- Pest GUARD: timeline shape + Tier 0

**Estimate:** 4h

### US-FIN-020 · Boletos — Jobs automáticos cobrança (lembrete + ativa + protesto)

> owner: wagner · priority: p2 · estimate: 12h · status: todo · type: story
> blocked_by: US-FIN-017 + Modules/Whatsapp omnichannel canal preferido

> **2026-12-10:** a emissão antiga do Financeiro (`TituloService` → `CnabDirectStrategy`, tabela `fin_boleto_remessas` / model `BoletoRemessa`) foi removida (#12228 e a migration `2026_12_10_120000_drop_fin_boleto_remessas`): não tinha chamador e a tabela tinha 0 linhas em produção. Boleto, remessa/retorno CNAB e o histórico da cobrança moram no PaymentGateway (`cobrancas`, `cnab_retorno_uploads`; ADR 0456). Onde esta US cita `CnabDirectStrategy`, `TituloService` ou `BoletoRemessa`, leia o equivalente no PaymentGateway.

**Implementado em:** _pendente_ — jobs `SendLembreteCobrancaJob`/`EscalateCobrancaAtivaJob`/`ProtestoJob` + tabela `cobranca_eventos` nunca construídos; funil de cobrança segue UI-only derivado de status.

Substituir funil de cobrança UI-only por estado backend persistente. 3 jobs automatizam lembrete + escalação + protesto.

**Origem:** Q1 do amendment Q1-Q5 (sessão 2026-05-14) — funil F3 #845 derivava de regras `vencimento BETWEEN today±N`. Onda 2 traz jobs reais.

**Acceptance criteria:**
- `SendLembreteCobrancaJob` — daily 09:00, busca BoletoRemessa `vencimento BETWEEN today+3..today+5 AND status=registrado`, envia WhatsApp ou email
- `EscalateCobrancaAtivaJob` — daily 10:00, `vencimento BETWEEN today-5..today-1 AND status=registrado` → escala pra Eliana (tarefa em ProjectMgmt)
- `ProtestoJob` — weekly seg 08:00, `vencimento < today-30d AND status=vencido AND not_protested` → PDF + CSV pro cartório (manual review Wagner)
- Migration: `cobranca_eventos` table (boleto_id, tipo, data, payload JSON, idempotency_key UNIQUE)
- Funil tela vira backend-driven: counts vem de queries `cobranca_eventos`
- Pest GUARD: jobs idempotentes + Tier 0 + sem regressão UI

**Estimate:** 12h (3 jobs + migration + whatsapp integration + Pest)

### US-FIN-021 · Fluxo de caixa — Margem mínima configurável via business_settings

> owner: wagner · priority: p2 · estimate: 2h · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — `FluxoCaixaService::projetar` ainda usa hardcode `self::MARGEM_MINIMA_PADRAO`; coluna `business_settings.margem_minima_caixa` + UI config nunca construídos.

Substituir hardcode R$ [redacted Tier 0] da margem mínima do `/financeiro/fluxo` por config por tenant.

**Origem:** Q3 do amendment Q1-Q4 Fluxo (sessão 2026-05-14) — F3 PR #838 tem hardcode aceito no F1.

**Acceptance criteria:**
- Migration: `ALTER TABLE business_settings ADD COLUMN margem_minima_caixa DECIMAL(15,2) DEFAULT 5000`
- `FluxoCaixaService::projetar()` lê `BusinessSetting::where('business_id')->value('margem_minima_caixa')` fallback 5000
- Tela `/configuracoes/financeiro` — input "Margem mínima de caixa" tabular-nums BRL
- Pest GUARD: respeita business_setting + fallback default + multi-tenant scope

**Estimate:** 2h

### US-FIN-022 · Onda 4d.6.1 — Widget Asaas JS tokenização cartão (PCI-DSS)

> owner: wagner · priority: p2 · estimate: 6h · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — script `asaasTokenization.js` + tokenização client-side nunca construídos no wizard; só o backend `CobrancaController@storeCartao` (recebe CardToken) existe.

Integrar widget Asaas JS pra tokenização cartão PCI-DSS SAQ-A. Backend POST /financeiro/cobranca/cartao já pronto (Onda 4d.6 — PR #1140 merged 2026-05-19).

Frontend SheetNovaCobranca step 3 quando tipo=card precisa:
- script tag `<script src="https://www.asaas.com/checkout/asaasTokenization.js">` (sandbox + production URLs via env)
- Form Asaas tokeniza PAN → retorna card_token opaco
- Submit form com `{card_token, card_brand, card_last4, card_holder_name, card_exp_month, card_exp_year}` pra POST /financeiro/cobranca/cartao

**Acceptance:**
- [ ] Script tag carregado dinâmico só quando tipo=card no wizard
- [ ] Tokenização Asaas funciona em sandbox (sandbox.asaas.com)
- [ ] Backend recebe token + cobra cartão com sucesso
- [ ] Pest GUARD: endpoint nunca recebe PAN bruto
- [ ] PCI-DSS SAQ-A compliance documentado no charter

Refs: ADR 0144 + ADR 0170 + PR #1140

### US-FIN-023 · Onda 4d.6.2 — SheetNovaCobranca UI tipo=card (campos cartão)

> owner: wagner · priority: p2 · estimate: 4h · status: todo · type: story
> blocked_by: US-FIN-022

**Implementado em:** _pendente_ — step 3 do `SheetNovaCobranca.tsx` não tem campos de cartão (holder/número/mask/Luhn/brand); `card` só muda o rótulo do passo Revisar e o submit não usa o endpoint de cartão.

SheetNovaCobranca (`Pages/Financeiro/Cobranca/_components/SheetNovaCobranca.tsx`) hoje aceita tipo=card no step 1 mas step 3 (Valores) NÃO tem campos cartão. Estender UI.

**Mudanças:**
- Step 3 quando tipo=card mostra campos: holder name + número mask 4-4-4-4 + exp month + exp year + CVV
- Validation client-side básica (Luhn check) antes de tokenizar
- Brand auto-detect via prefix (visa/mastercard/amex/elo/hipercard/diners)
- Submit handler invoca widget Asaas (depende Onda 4d.6.1) → token → POST /financeiro/cobranca/cartao
- UI consistente (Field component, bundle CSS pg-shell-scope)

**Acceptance:**
- [ ] Step 3 mostra campos cartão SOMENTE quando tipo=card
- [ ] Mask número cartão (4-4-4-4) + Luhn validation client
- [ ] Brand auto-detect via prefix
- [ ] Submit handler invoca tokenização Asaas
- [ ] Pest GUARD: tela só renderiza campos cartão pra tipo=card

Refs: ADR 0170 + PR #1140

### US-FIN-024 · Onda 5 — Dogfooding Superadmin (Plan SaaS Oimpresso Premium biz=1)

> owner: wagner · priority: p2 · estimate: 24h · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — Onda 5 não executada: Plan "SaaS Oimpresso Premium" não seedado em biz=1, backfill Contact/tenants + projection de Subscription não feitos, PesaPal segue ativo (não deprecado).

ADR 0170 §Roadmap Onda 5 — Wagner cobra tenants do oimpresso usando o próprio ERP. Dogfooding stack canônica.

**Escopo:**
- Plan "SaaS Oimpresso Premium" criado em Modules/RecurringBilling em biz=1
- Tenants oimpresso (Modules/Superadmin) viram Contact em biz=1
- Superadmin::Subscription vira projection de Modules/RecurringBilling Subscription
- PesaPal driver deprecated (legacy UPOS pra cartão internacional → migrar pra Asaas BR nativo)
- Cobrança PIX Automático BCB pra mensalidade SaaS recorrente

**Acceptance:**
- [ ] Plan "SaaS Oimpresso Premium" seedado em biz=1 RB
- [ ] Cada tenant ativo do oimpresso vira Contact biz=1 (migration backfill)
- [ ] Subscription Superadmin sync com RB Subscription via projection (event listener)
- [ ] Cobrança recorrente PIX Aut. BCB ativa pra 1 tenant piloto (sandbox)
- [ ] PesaPal Controller redirect 301 → docs deprecated
- [ ] LGPD: Contact biz=1 tenants têm opt-in email/whatsapp configurável
- [ ] Pest cross-tenant: biz=99 não vê Contact biz=1 (Tier 0 ADR 0093)
- [ ] Audit append-only via Spatie ActivityLog em superadmin.subscription event

**Riscos:** Médio — afeta cobrança SaaS Wagner ↔ tenants reais. Mitigação: feature flag canary 7d + manter Subscription source-of-truth via fallback.

**Estimate:** ~2500 linhas · ~2-3 dias IA-pair · 24h

Refs: ADR 0170 §Roadmap Onda 5 + ADR 0093 + ADR 0144

### US-FIN-025 · Onda 6 — Cleanup colunas legacy + remover redirects 301

> owner: wagner · priority: p3 · estimate: 8h · status: todo · type: story
> blocked_by: US-FIN-024

**Implementado em:** _pendente_ — cleanup Onda 6 não executado: `PesaPalController` ainda existe, redirects 301 e colunas legacy `accounts.gateway_*` não removidos (bloqueado por US-FIN-024).

ADR 0170 §Roadmap Onda 6 — Cleanup final pós ondas 2-5 estáveis 90d em prod.

**Colunas legacy DDL:**
- Remover `accounts.rb_gateway_credential_id` (substituída por payment_gateway_credentials.conta_bancaria_id)
- Remover `accounts.gateway_*` (gateway_key, gateway_token — cobertos pela tabela nova)

**Controllers/rotas legacy:**
- Remover `Modules/RecurringBilling/Http/Controllers/PesaPalController` (deprecated Onda 5)
- Remover redirects 301 antigos após 90d:
  - /financeiro/boletos → /financeiro/cobranca (criado PR #1142)
  - /webhooks/inter → /paymentgateway/webhooks/inter (Onda 3)
  - /webhooks/c6 → /paymentgateway/webhooks/c6
  - /webhooks/asaas → /paymentgateway/webhooks/asaas

**Pré-requisitos:** Ondas 2-5 estáveis 90d em prod (monitorar Sentry/OTel zero erros) + BoletoRemessa legacy migrado pra Cobranca via cron backfill + PesaPal subscriptions ativas migradas (Onda 5).

**Acceptance:**
- [ ] Migration drop_legacy_columns_accounts testada em sandbox
- [ ] PesaPalController removido + Pest test deletado
- [ ] 4 redirects 301 removidos (rotas 404 retornam corretamente)
- [ ] Smoke prod biz=1 + biz=4 sem regressão (canary 7d)
- [ ] Documentação SCOPE.md PaymentGateway atualizada (sem refs legacy)

**Riscos:** Baixo se ondas 2-5 estáveis 90d. DDL apenas forward — backup DB pré-migrate obrigatório.

**Estimate:** ~500 linhas · ~1 dia IA-pair · 8h

Refs: ADR 0170 §Roadmap Onda 6

---

## Ondas 22-30 — backlog pós-Capterra-inventario 2026-05-19

> Origem: skill `/comparativo Financeiro` rodada 2026-05-19. Estado pós-Ondas 12-21: score 74/100, 87% cobertura funcional, 9.5/10 paridade canon. Wagner aprovou batch P0+P1+P2 (11 US) em sessão de aprovação. Detalhes em [CAPTERRA-INVENTARIO.md](CAPTERRA-INVENTARIO.md).

### US-FIN-026 · UI lista anexos GET no drawer Unificado + thumbnail PDF + delete

> owner: — · sprint: Onda 22 · priority: p0 · estimate: 3h · status: done · type: story
> blocked_by: —

**Implementado em:** `Modules/Financeiro/Http/Controllers/UnificadoController.php` · `resources/js/Pages/Financeiro/Unificado/_components/FinAnexosPanel.tsx` · verificado@dd3ed7c (2026-07-01) — `listarAnexos`/`baixarAnexo`/`removerAnexo` (GET lista + download + soft delete) + painel no drawer.

Fecha workflow Anexos NF da Onda 20 (atualmente só POST upload — GET lista + thumbnail + delete faltam).

**Acceptance criteria:**
- [ ] `GET /financeiro/unificado/{id}/anexos` retorna lista paginada (id, filename, mime, size, hash_sha256, uploaded_by, uploaded_at)
- [ ] `DELETE /financeiro/unificado/{id}/anexos/{anexoId}` soft delete + audit
- [ ] UI drawer mostra lista com thumbnail PDF (pdf-thumbnail-js OU primeira pagina via Spatie pdf-to-image) ou fallback ícone Lucide FileText
- [ ] Download via signed URL 5min TTL
- [ ] Pest cobre: business_id scope, soft delete, signed URL expiry, permission `financeiro.titulo.anexos.view`/`delete`
- [ ] biz=1 Pest (não biz=4 cliente — ADR 0101)

**Refs:** AUDIT-FUNCOES-2026-05-19.md pendência H · CAPTERRA-INVENTARIO bucket 🟡 P1
**LOC estimado:** ~80

### US-FIN-027 · Pill aprovacao_status na tabela Unificado + filtro workflow

> owner: — · sprint: Onda 22 · priority: p0 · estimate: 2h · status: done · type: story
> blocked_by: —

**Implementado em:** `Modules/Financeiro/Http/Controllers/UnificadoController.php` · `resources/js/Pages/Financeiro/Unificado/Index.tsx` · `Modules/Financeiro/Database/Migrations/2026_05_19_220002_add_aprovacao_to_fin_titulos.php` · verificado@dd3ed7c (2026-07-01) — coluna `aprovacao_status` + pill/filtro na tabela Unificado.

Pendência I do AUDIT-FUNCOES — coluna aprovacao_status existe em fin_titulos (Onda 21 ALTER) e drawer mostra, mas tabela Unificado linha não tem indicador visível.

**Acceptance criteria:**
- [ ] Coluna pill em `Pages/Financeiro/Unificado/Index.tsx` mostrando estado (`pendente` amarelo / `aprovado` verde / `rejeitado` vermelho / NULL invisível back-compat)
- [ ] Filtro novo "Aprovação" no header com chips multi-select (Todas / Pendentes / Aprovadas / Rejeitadas)
- [ ] UnificadoController.parseFilters aceita `aprovacao_status[]`
- [ ] Pest filtro retorna apenas títulos do status pedido + business_id scope
- [ ] biz=1 cross-tenant

**Refs:** AUDIT-FUNCOES-2026-05-19.md pendência I · CAPTERRA-INVENTARIO bucket 🟡 P2
**LOC estimado:** ~50

### US-FIN-028 · Spatie permission financeiro.titulo.aprovar + gate UI

> owner: — · sprint: Onda 22 · priority: p0 · estimate: 1.5h · status: done · type: story
> blocked_by: —

**Implementado em:** `Modules/Financeiro/Http/Controllers/UnificadoController.php` · verificado@dd3ed7c (2026-07-01) — `aprovar`/`rejeitar` fazem `abort_unless(can('financeiro.titulo.aprovar') || can('superadmin'))`; `solicitarAprovacao` segue aberto a qualquer user.

Endpoint POST /unificado/{id}/aprovar existe (Onda 21) mas sem permission Spatie registrada — qualquer user do biz aprova hoje. Pendência J do AUDIT.

**Acceptance criteria:**
- [ ] Permission `financeiro.titulo.aprovar` registrada em PermissionsSeeder ou DataController.user_permissions()
- [ ] Endpoint aprovar/rejeitar usa `$this->authorize('financeiro.titulo.aprovar')` ou Spatie middleware
- [ ] UI drawer botão Aprovar/Rejeitar usa `can('financeiro.titulo.aprovar')` — esconde se Eliana, mostra se Wagner
- [ ] Pest cobre: 403 sem permission, 200 com permission, solicitação NÃO precisa permission especial (qualquer user solicita)
- [ ] biz=1 cross-tenant

**Refs:** AUDIT-FUNCOES-2026-05-19.md pendência J · CAPTERRA-INVENTARIO bucket 🟡 P3 · Skill multi-tenant-patterns
**LOC estimado:** ~30

### US-FIN-029 · OCR boleto upload — OpenAI Vision API extrai linha digitável + valor + vencimento

> owner: — · sprint: Onda 23 · priority: p1 · estimate: 9h · status: done · type: story
> blocked_by: —

**Implementado em:** `Modules/Financeiro/Http/Controllers/UnificadoController.php` · `Modules/Financeiro/Services/BoletoOcrService.php` · `resources/js/Pages/Financeiro/Unificado/_components/FinOcrBoletoSheet.tsx` · verificado@dd3ed7c (2026-07-01) — endpoint `ocrBoleto` + Service Vision + validação linha digitável + Sheet de preview/confirmação.

**KILLER feature** Conta Azul — Eliana cola foto/PDF do boleto recebido → sistema extrai linha digitável (44 dígitos) + valor + vencimento + beneficiário CNPJ automaticamente, pré-preenche form Novo Título.

Mata #1 feedback Capterra Conta Azul ("OCR salva muito tempo"). Fecha gap mercado P0. +3pp no score.

**Acceptance criteria:**
- [ ] Endpoint POST `/financeiro/unificado/ocr-boleto` recebe upload PDF/JPG/PNG max 5MB
- [ ] Service `BoletoOcrService::extract(file)` chama OpenAI Vision API (gpt-4o) com prompt estruturado (`linha_digitavel`, `valor`, `vencimento`, `beneficiario_nome`, `beneficiario_cnpj`, `pagador_nome`) — retorna JSON
- [ ] Fallback AWS Textract se OpenAI quota exceeded (config switch)
- [ ] Idempotência: hash SHA-256 do arquivo evita re-processar mesmo boleto
- [ ] Validação linha digitável (módulo 11 dígito verificador) — rejeita lixo OCR
- [ ] UI Sheet "Importar boleto" em Unificado/Novo: upload + spinner OCR + preview campos extraídos editáveis + 1-click confirma cria titulo_pagar
- [ ] Custo audit: log `ai_usage_log` com cost_usd por chamada (ADR Jana token tracking)
- [ ] Pest cobre: extract sucesso fixture, falha rate-limit OpenAI fallback Textract, linha digitável inválida 422, business_id scope
- [ ] biz=1

**Refs:** CAPTERRA-INVENTARIO bucket ❌ A1 (KILLER) · COMPARATIVO_CONCORRENCIA matriz "OCR boleto upload P0"
**LOC estimado:** ~300

### US-FIN-030 · Aging buckets <30/30-60/60-90/90+ no header Unificado + filtro

> owner: — · sprint: Onda 24 · priority: p1 · estimate: 2h · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — DoD é a UI de aging (KPI cards no header + click filtra + drill-down); a UI foi REMOVIDA 2026-06-29 (decisão Wagner, chips de aging tirados em Unificado/Index.tsx:1568-1571) e o `FinAgeing.tsx` é sub-componente zombie (zero imports, removido em Index.tsx:60). Backend `agingBreakdown` segue computado em `UnificadoController.php` mas é inócuo, ignorado pela UI — sem entrega ao usuário.

Hoje só `FinPillFrescor` per-linha (6 estados visuais por título). Falta agregação header KPI somando R$ por bucket + filtro pra clicar e drill-down.

Charter v5 Non-Goal F1 — mover pra Goal pós-Ondas 12-21 (Eliana precisa pra cobrança priorizada).

**Acceptance criteria:**
- [ ] Service `AgingBucketService::compute(business_id, filters)` retorna `{'<30': R$, '30-60': R$, '60-90': R$, '90-180': R$, '>180': R$}`
- [ ] KPI cards no header Unificado mostram 4 buckets (a receber atrasado) com R$ + count badge
- [ ] Click no card filtra tabela por bucket
- [ ] UnificadoController.parseFilters aceita `aging_bucket` enum
- [ ] DRE Aging report endpoint `GET /relatorios/aging-detalhado` por contraparte (CSV export)
- [ ] Pest cobre buckets corretos com fixtures (5 títulos em datas controladas), business_id scope
- [ ] biz=1

**Refs:** CAPTERRA-INVENTARIO bucket 🟡 P4 · SPEC.md US-FIN-012 (já listada) · COMPARATIVO matriz "Aging visual P1"
**LOC estimado:** ~50

### US-FIN-031 · Bulk actions tabela Unificado — checkbox + select-all + ações em lote

> owner: — · sprint: Onda 25 · priority: p1 · estimate: 6h · status: done · type: story
> blocked_by: —

**Implementado em:** `resources/js/Pages/Financeiro/Unificado/Index.tsx` · `Modules/Financeiro/Http/Controllers/UnificadoController.php` (action `bulk`) · `Modules/Financeiro/Routes/web.php` (rota `financeiro.unificado.bulk`) · `Modules/Financeiro/Tests/Feature/UnificadoBulkGuardTest.php` · verificado@ec17185 (2026-07-06) — checkbox + select-all + footer (Onda 12/15) + endpoint bulk genérico com as 5 ações (baixar/categoria/plano_conta/cancelar/exportar_csv), Sheet destrutivo com total no cancelar, ownership Tier 0 fail-closed de cada id do lote, limite 500, audit trail `bulk_*`, 6 GUARDs UC-F04 na lane financeiro-pest. Nota: select-all cobre a página carregada (limit 200 do controller); seleção global via filtro fica pra quando a paginação explícita existir (Non-Goal atual do charter).

Crítico fechamento mês com 200+ títulos. Hoje precisa 1-clique por linha = 200 cliques. Conta Azul/Tiny/Bling têm bulk.

**Acceptance criteria:**
- [ ] Coluna checkbox primeira na tabela Unificado + checkbox header select-all (página atual ou TODOS via filtro)
- [ ] Footer sticky aparece com N selecionados quando >0
- [ ] Ações disponíveis: Baixar selecionadas / Alterar categoria em lote / Alterar plano de contas em lote / Cancelar lote / Exportar CSV seleção
- [ ] Modal confirma ação destructive (cancelar) com texto "Você está cancelando N títulos totalizando R$ X"
- [ ] Endpoint `POST /unificado/bulk` recebe `{action, ids: [], payload: {}}` valida ownership business_id de TODOS ids
- [ ] Limite 500 por chamada (UX warning se >500 — sugere refinar filtro)
- [ ] Audit trail registra ação bulk com user + ids + timestamp
- [ ] Pest cobre cross-tenant (200 do biz=1 + 1 do biz=99 → bulk rejeita 422), todas 5 ações
- [ ] biz=1

**Refs:** CAPTERRA-INVENTARIO bucket ❌ A3 · COMPARATIVO matriz "Bulk actions P1"
**LOC estimado:** ~200

### US-FIN-032 · Inter API webhook PIX recebido → titulo auto-pago (auto-conciliação)

> owner: — · sprint: Onda 26 · priority: p1 · estimate: 3h · status: done · type: story
> blocked_by: —

**Implementado em:** `Modules/PaymentGateway/Http/Controllers/Webhooks/InterPixWebhookController.php` · `Modules/PaymentGateway/Jobs/ProcessarWebhookPixInterJob.php` · `Modules/Financeiro/Listeners/OnCobrancaPagaCreateFinanceiroTitulo.php` · verificado@dd3ed7c (2026-07-01) — webhook PIX Inter → job idempotente marca Cobranca paga → listener cria/quita fin_titulo + baixa (cross-module PaymentGateway).

Fecha ciclo PaymentGateway Onda 5 dogfooding. InterDriver mTLS cert upload funciona, falta receber webhook quando cliente paga PIX → matar título automático.

**Acceptance criteria:**
- [ ] Endpoint POST `/webhooks/inter/{credentialId}` autentica via HMAC signature header `x-inter-signature` + Vaultwarden secret
- [ ] Job `ProcessarWebhookPixInterJob` (queue) recebe payload `{txid, valor, dataPagamento, pagador.cpfCnpj}` → busca PixCobranca por txid → marca status `pago` + cria `fin_titulo_baixa` automática
- [ ] FSM transition titulo `aberto→quitado` via ExecuteStageActionService (NÃO update direto — ADR 0143 trait GuardsFsmTransitions)
- [ ] Idempotência: txid unique constraint
- [ ] Notifica WhatsApp/email cliente "Recebemos seu pagamento R$ X" (opt-in via Contact.canReceive*Notification)
- [ ] Pest cobre: signature inválida 401, txid duplicado idempotente, business_id correto pelo credentialId
- [ ] Health-check entry `webhook_inter_lag_24h` (alerta se >5min latência)
- [ ] biz=1

**Refs:** CAPTERRA-INVENTARIO bucket 🟡 P7 · ADR 0143 FSM Pipeline · ADR 0170 PaymentGateway
**LOC estimado:** ~80

### US-FIN-033 · Notificações vencimento próximo (e-mail + WhatsApp X dias antes)

> owner: — · sprint: Onda 27 · priority: p0 · estimate: 4h · status: doing · type: story
> blocked_by: —

**Implementado em:** _pendente_ — parcial em 2026-10-26: o aviso por e-mail antes do vencimento entrou no job da régua que já existe (`ReguaCobrancaJob`, config `dias_antes`, coluna `fin_titulo_lembretes.fase`; UC-CRREG-09/10), em vez do comando, da config e da tabela paralelos que o desenho original abaixo previa — seriam um segundo dono do mesmo envio. Campo `dias_antes` na aba Financeiro de `/business/settings` (UC-EMP-15) e meio de pagar na mensagem — Pix copia e cola, linha digitável ou link do boleto da cobrança ainda pagável do título ou da venda de origem (`MeioDePagarDoTitulo`, UC-CRREG-11). WhatsApp em 2026-12-11: opção "Também por WhatsApp" na régua (desligada por padrão), pelo contrato `App\Contracts\Atendimento\AvisaClienteCobrancaWhatsapp` (canal marcado "atende cobrança"), com a preferência do cliente em `contacts.canal_cobranca` e um lembrete por canal (UC-CRREG-12..16, `Modules/Financeiro/Tests/Feature/ReguaCobrancaWhatsappContratoTest.php`). Falta a tela de configuração com permissão (gear em /financeiro) do desenho original. A âncora vira path quando a US fechar.

> **2026-10-26 — prioridade P0** pelo levantamento de concorrência de 2026-10-25 (régua só avisava depois do vencimento, e só por e-mail). `dias_antes` nasce **vazio**: negócio com a régua já ligada não passa a mandar aviso novo por efeito de deploy.

Schedule diário avisa cliente X dias antes vencimento (cobrar antes de atrasar) + lembra Eliana de pagar boletos PJ próprios.

**Acceptance criteria:**
- [ ] Comando artisan `financeiro:notificar-vencimentos` em Console/Kernel daily 08:00 BRT
- [ ] Config per-business `fin_settings.dias_aviso_antecipado` (default 3, configurável 1-30)
- [ ] Envia email pra Contact.email (LGPD opt-in via canReceiveEmailNotification — NULL=permite back-compat, FALSE=skip)
- [ ] Envia WhatsApp via Modules/Whatsapp Meta Cloud API direto (ADR 0096 emenda 4) com template "boleto-vencimento-proximo" aprovado WABA
- [ ] Template variáveis: {cliente_nome}, {valor}, {vencimento_dia}, {linha_digitavel_opcional}
- [ ] Idempotência: tabela `fin_notificacoes_enviadas` UNIQUE (titulo_id, tipo, data_envio) evita spam dupla
- [ ] UI config em /financeiro (gear icon) — toggles per-tipo (email/WA) + dias antecipados
- [ ] Pest cobre: notifica títulos venc=hoje+3, NÃO notifica quitados, respect opt-out, business_id scope
- [ ] biz=1

**Refs:** CAPTERRA-INVENTARIO bucket ❌ A4 · COMPARATIVO matriz "Notificações P1"
**LOC estimado:** ~100

### US-FIN-034 · Importação massiva CSV/Excel — mapping wizard + dry-run + commit

> owner: — · sprint: Onda 28 · priority: p2 · estimate: 5h · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — Sheet "Importar CSV" + wizard 3 steps (upload/mapping/dry-run/commit) nunca construídos.

Onboarding novo cliente: migra 500+ títulos da planilha legacy num upload. Hoje só digitação manual = friction adoption mortal pra clientes médios.

**Acceptance criteria:**
- [ ] Sheet "Importar CSV" no Unificado/Novo: upload .csv/.xlsx max 5MB
- [ ] Parser usa `maatwebsite/excel` (já no composer? checar) ou `league/csv` lightweight
- [ ] Wizard 3 steps: Upload → Mapping (preview 5 linhas, dropdown coluna CSV → campo título: cliente_nome, valor, vencimento, descricao, categoria_id opcional, plano_conta_id opcional) → Dry-run (mostra N válidos / N erros com linha+motivo) → Commit
- [ ] Erros não bloqueiam: import parcial commit válidos + retorna CSV erros download
- [ ] Idempotência: hash do arquivo + business_id evita re-import acidental (warning "Arquivo já importado em DD/MM HH:MM, deseja substituir?")
- [ ] Limite 10k linhas/upload (acima fragmenta)
- [ ] Pest cobre: CSV válido 100 linhas, header mapping, valor negativo rejeita, business_id scope, idempotência
- [ ] biz=1

**Refs:** CAPTERRA-INVENTARIO bucket ❌ A5 · COMPARATIVO matriz "Importação massiva P2"
**LOC estimado:** ~150

### US-FIN-075 · Centro de custo com rateio no título

> owner: — · priority: p2 · estimate: 16h · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — parcial em 2026-10-27: schema `fin_centros_custo` + `fin_titulo_rateios` e o `RateioService` (soma em centavos inteiros, maior resto no modo %; teste `RateioCentroCustoContratoTest`). Falta o cadastro na tela, o rateio no formulário do título e o filtro da DRE e do fluxo. A âncora vira path quando a US fechar.

**Origem:** lacuna P2 do levantamento de concorrência de 2026-10-25. `fin_titulos` não tem centro de custo nem rateio (o `CusteioRkwService` só custeia posto do PCP).

⚠️ **REGRA MESTRE — VALOR**: rateio reparte valor de título.

**Aceite:**
- [ ] Centros de custo por business (cadastro simples, `business_id` indexado).
- [ ] Título pode ser rateado em N centros, por % ou por valor; a soma fecha 100% / o valor do título, em centavos (prova por dois caminhos).
- [ ] DRE e fluxo de caixa filtram por centro de custo.
- [ ] Tela nasce de fonte de design (protótipo) antes do `.tsx`.

### US-FIN-076 · Orçado × realizado no fluxo de caixa

> owner: — · priority: p2 · estimate: 12h · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_

**Origem:** lacuna P2 do levantamento de 2026-10-25. `FluxoCaixaService::projetar` só projeta 35 dias pelos títulos em aberto; não há orçamento.

**Aceite:**
- [ ] Orçamento mensal por plano de contas, por business.
- [ ] Fluxo de caixa e DRE mostram orçado, realizado e diferença no mês (prova por dois caminhos).
- [ ] Tela nasce de fonte de design (protótipo) antes do `.tsx`.

### US-FIN-077 · Exportar lançamentos contábeis (Domínio, Alterdata, Questor)

> owner: — · priority: p2 · estimate: 16h · type: story
> blocked_by: —

**Implementado em:** _parcial_ · `Modules/Financeiro/Services/ExportacaoContabilService.php` · `Modules/Financeiro/Http/Controllers/ExportacaoContabilController.php` · `Modules/Financeiro/Tests/Feature/ExportacaoContabilContratoTest.php` · verificado@e80beef (2026-10-27) — fatia 1: Domínio e Alterdata saem por rota de download com de-para em `fin_contabil_contas`. Fatia 2 (2026-11-03): a tela `resources/js/Pages/Financeiro/Contabilidade.tsx` (`/financeiro/exportacao-contabil`, competência + sistema + de-para + gerar; UC-EXPC-06..09). Falta o Questor (sem leiaute fixo publicado, decisão [W]), o centro de custo (US-FIN-075) e a validação por contador-piloto.

**Testado em:** `Modules/Financeiro/Tests/Feature/ExportacaoContabilContratoTest.php` (UC-EXPC-01..05, lane `financeiro-pest`)

**Origem:** lacuna P2 do levantamento de 2026-10-25 (aparece também na lista da frente Plataforma). Só existe `DreExport`.

**Aceite:**
- [ ] Exporta as baixas/títulos do período como lançamentos contábeis (débito/crédito pelo plano de contas) no layout de importação de cada sistema: Domínio, Alterdata, Questor.
- [ ] Arquivo validado por um contador-piloto em cada layout antes de dar a US por feita.
- [ ] Sem valor de cliente em fixture versionada.

**Depende de:** especificação oficial de cada layout; coordenar com a frente Plataforma para um exportador só.

### US-FIN-081 · Link de pagamento do título a receber (Pix e boleto)

> owner: — · priority: p1 · estimate: 8h · status: review · type: story
> blocked_by: —

**Implementado em:** `Modules/Financeiro/Services/LinkDePagamentoDoTitulo.php`, `Modules/Financeiro/Http/Controllers/Public/PagamentoPublicoController.php`, `Modules/Financeiro/Listeners/OnCobrancaPagaCreateFinanceiroTitulo.php` (`baixarTituloComLink`), `resources/js/Pages/Financeiro/PagamentoPublico.tsx`, `Modules/Financeiro/Tests/Feature/LinkPagamentoTituloContratoTest.php`

**Origem:** lacuna P1 do levantamento de concorrência de 2026-10-25. O título a receber só tinha o "Gerar boleto" do drawer (Inter, operador logado) e a régua que repete uma cobrança já emitida; o cliente não tinha onde pagar sozinho.

⚠️ **REGRA MESTRE — VALOR**: cobra e baixa título.

**Aceite:**
- [x] O operador gera o link de um título a receber aberto/parcial (`POST /financeiro/unificado/{id}/link-pagamento`); token de 48 caracteres, só o sha256 no banco, válido 30 dias; gerar outro fecha o anterior.
- [x] `/pagar/{token}` (sem login) mostra empresa, número, vencimento e o `valor_aberto` gravado; sem documento nem e-mail do cliente; `noindex`, `no-referrer`, throttle 30/min.
- [x] Pix ou boleto pelo mesmo `PaymentGatewayContract` do drawer, `origem_type = fin_titulo`; cobrança ainda pagável é reaproveitada, não emitida de novo.
- [x] O webhook dá baixa pelo valor pago: fora da empresa dona do SaaS só para título com link (antes, nenhuma empresa cliente recebia essa baixa).
- [x] Tudo atrás de `FINANCEIRO_LINK_PAGAMENTO_ENABLED` (desligada: 404 e listener como antes).
- [ ] Botão no drawer do Unificado para gerar e copiar o link.
- [ ] Cartão: o contrato do gateway exige token de cartão gerado no navegador; fica para quando o checkout de cartão existir.
- [ ] Canary com uma empresa antes de ligar para todas (decisão [W]).

### US-FIN-082 · Portal do cliente: títulos em aberto, segunda via, histórico e pagamento

> owner: — · priority: p1 · estimate: 8h · status: todo · type: story
> blocked_by: US-FIN-081

**Implementado em:** _pendente_

**Origem:** lacuna P1 do levantamento de 2026-10-25. O cliente final não tem onde ver o que deve à empresa.

**Aceite:**
- [ ] Link assinado por cliente (token, sem conta) mostra só os títulos daquele cliente daquela empresa: em aberto, pagos (histórico) e a segunda via (Pix/boleto já emitidos).
- [ ] Pagar um título pelo portal usa o mesmo caminho da US-FIN-081.
- [ ] Token de um cliente não abre outro; o de uma empresa não abre outra; sem dado pessoal na URL; throttle.
- [ ] Atrás de flag desligada.

### US-FIN-084 · Extrato dos bancos além do Inter: OFX por conta e drivers de API — **P0**

> owner: — · priority: p0 · estimate: 12h · type: story
> blocked_by: credenciais de API de cada banco ([W])

**Implementado em:** _parcial_ · `Modules/RecurringBilling/Services/Banking/Drivers/OfxStatementDriver.php`, `Modules/RecurringBilling/Services/Banking/StatementPersister.php`, `Modules/Financeiro/Services/Extrato/ImportarExtratoOfxService.php`, `Modules/Financeiro/Console/Commands/ImportarExtratoOfxCommand.php`, `Modules/Financeiro/Tests/Feature/ExtratoOfxContaContratoTest.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/ExtratoOfxContaContratoTest.php`

**Origem:** resto da lacuna P0 "Extrato bancário automático" (levantamento de 2026-10-25); a decisão [W] de 2026-10-26 (US-FIN-074) é banco direto, sem agregador. Medido em produção em 2026-10-27, sem PII: além das 69 contas "caixa", há contas correntes de Bradesco (4), Caixa (3), Banco do Brasil (2), Inter (2), C6 (1), Cora (1) e mais uma instituição (1); **nenhuma credencial de API cadastrada** e **zero** linhas de extrato (nem API, nem OFX). Pesquisa de API de extrato: BB tem API de Extratos (v1 até 20/11/2026, OAuth + certificado A1); Bradesco tem API usada por integradores, sem documentação pública; Caixa e Cora sem API confirmada (OFX/CNAB pelo internet banking).

⚠️ **REGRA MESTRE — VALOR** ([proibicoes.md](../../proibicoes.md)): o sinal do lançamento do extrato é valor exibido e conciliado.

**Aceite:**

_PR 1 — OFX por conta + gravação comum:_
- [x] OFX (SGML ou XML, vírgula ou ponto decimal, Windows-1252) vira linha em `fin_extrato_lancamentos` da conta escolhida com valor positivo e tipo C/D pelo sinal do `TRNAMT`, no formato de chave do backfill da ADR 0236 (`ofx-<FITID>` / `ofx:<FITID>`); reimportar não duplica (UC-EXT-07). Provado por dois caminhos: o resumo do arquivo e a linha gravada lida pela Conciliação (`normalizeApi`).
- [x] Conta de outro business não recebe o arquivo (UC-EXT-07). Com `FINANCEIRO_EXTRATO_OFX_CONTA` desligada (padrão) o comando não grava.
- [x] O sync do Inter (`SyncBankStatementsJob`) grava pelo mesmo `StatementPersister`, agora com `origem=api` e `external_id=api:<id>` (UC-EXT-08).

_Próximos PRs:_
- [ ] Botão "Importar OFX" na tela do extrato da conta, com protótipo ancorado no DS antes do `.tsx`.
- [ ] Driver de extrato do Banco do Brasil no mesmo contrato, atrás de flag, à espera da credencial.

**Credenciais que faltam ([W]):** Banco do Brasil (Client ID, Client Secret, chave de aplicação e certificado A1 da conta); Bradesco (par de credenciais de extrato pelo gerente); C6 e Cora a confirmar se oferecem API de extrato. Caixa: OFX.

### US-FIN-085 · Porta pública para outro módulo lançar conta a receber (e fonte única da criação de título) — **P1**

> owner: — · priority: p1 · estimate: 6h · status: done · type: story
> blocked_by: —

**Implementado em:** `Modules/Financeiro/Contracts/CriaTituloAReceber.php` (porta pública, bind no `Modules/Financeiro/Providers/FinanceiroServiceProvider.php`) · `Modules/Financeiro/Services/LancamentoDeTitulo.php` (implementação e receita única de criação) · `Modules/Financeiro/Dto/NovoTituloAReceber.php` (pedido validado) · `Modules/Financeiro/Database/Migrations/2026_12_01_100100_add_origem_chave_to_fin_titulos.php` (`fin_titulos.origem_chave` + UNIQUE por empresa) · criadores migrados: `Modules/Financeiro/Http/Controllers/UnificadoController.php` (store), `Modules/Financeiro/Http/Controllers/ImpostosController.php` (lancar), `Modules/Financeiro/Services/DdaService.php` (aceitar), `Modules/Financeiro/Listeners/OnCobrancaPagaCreateFinanceiroTitulo.php`, `Modules/Financeiro/Services/TituloAutoService.php` (fechamento de caixa).

**Testado em:** `Modules/Financeiro/Tests/Feature/CriacaoDeTituloCaracterizacaoTest.php` (caracterização, escrita antes da migração) · `Modules/Financeiro/Tests/Feature/CriaTituloAReceberContratoTest.php` · `Modules/Financeiro/Tests/Unit/NovoTituloAReceberTest.php`

**Origem:** lacunas do núcleo levantadas pelo Fisio (`memory/requisitos/Fisio/SPEC.md`, "Lacunas do núcleo", itens 2 e 3); pré-requisito da US-FISIO-022 (renovar pacote gera conta a receber). Medido em 2026-11-30: a mesma receita de criação (número R-/P- com `lockForUpdate`, aberto, `valor_aberto = valor_total`, BRL, emissão hoje) estava repetida na Visão Unificada, em Impostos, no DDA e na API do app; cobrança paga e fechamento de caixa criavam com número fixo. Nenhum módulo de fora tinha como pedir um título sem escrever em `fin_titulos`.

⚠️ **REGRA MESTRE — VALOR** ([proibicoes.md](../../proibicoes.md)): cria conta a receber com valor.

**Aceite:**
- [x] Outro módulo pede o título pela interface `CriaTituloAReceber` com empresa, contato, valor, vencimento, descrição e origem (tipo + id, parcela opcional) e recebe o `Titulo` aberto, número `R-` da sequência da empresa.
- [x] Idempotência por origem: a mesma origem na mesma empresa devolve o título que já existe (`wasRecentlyCreated = false`); corrida entre dois pedidos é segurada pelo UNIQUE `(business_id, origem_chave)`. Parcelas da mesma origem são títulos distintos.
- [x] Tier 0: tudo no `business_id` do pedido (nunca o da sessão); a mesma origem em outra empresa é outro título; contato de outra empresa é recusado sem gravar nada (98 × 99).
- [x] Origens que o próprio Financeiro sincroniza (venda, compra, despesa, caixa, manual) são recusadas; `recurring` e `folha` ocupam o enum `origem` da tabela.
- [x] `TituloCriado` sai depois do commit, só quando o título nasce.
- [x] Os cinco criadores do Financeiro passam a criar pelo `LancamentoDeTitulo` sem mudar o que gravam (caracterização campo a campo antes da migração; os testes de cobrança paga e de caixa seguem iguais).

**Fora desta US (fora do escopo do Financeiro, ficam para o dono):** `app/Http/Controllers/Api/App/FinanceiroLancamentosController.php` (API do app, núcleo) e `Modules/PaymentGateway/Console/Commands/InterImportarRecebimentosCommand.php` repetem a receita e podem passar a usar `LancamentoDeTitulo::criar()`. `Modules/Financeiro/Console/Commands/BridgeExpenseToTitulosCommand.php` grava em lote por `insertOrIgnore` sem evento nem log de atividade; passar pelo serviço mudaria esse comportamento e fica como está. `TituloAutoService::sincronizarDeTransacao` é sincronização (`updateOrCreate`), não criação, e também fica.

### US-FIN-086 · Rastro da baixa automática até a cobrança que pagou — **P1**

> owner: — · priority: p1 · estimate: 2h · type: story
> blocked_by: —

**Implementado em:** `Modules/Financeiro/Database/Migrations/2026_12_09_100000_add_cobranca_id_to_fin_titulo_baixas.php` (`fin_titulo_baixas.cobranca_id`, NULL, índice com `business_id`) · `Modules/Financeiro/Models/TituloBaixa.php` (fillable + log de atividade) · `Modules/Financeiro/Listeners/OnCobrancaPagaCreateFinanceiroTitulo.php` (as duas baixas automáticas gravam o id)

**Testado em:** `Modules/Financeiro/Tests/Feature/BaixaRastroCobrancaContratoTest.php` (UC-FBT-05)

**Origem:** levantamento de 2026-12-09 para ligar o driver `bb_api` (US-PG-014, #12130) às parcelas. A baixa feita quando o banco avisa o pagamento guardava o vínculo com a cobrança só em texto (`observacoes` e uma `idempotency_key` derivada por md5). Não havia como ir da parcela até a cobrança e dela até o evento do banco (`gateway_webhook_events.cobranca_id`) sem ler texto.

**Aceite:**
- [x] A baixa do boleto do título (`origem_type = fin_titulo`) e a baixa do título `PG-` da empresa dona do SaaS gravam `cobranca_id`, com o mesmo valor de antes.
- [x] O log de atividade `financeiro.baixa` passa a trazer o `cobranca_id`.
- [x] Baixa lançada à mão e baixas já gravadas ficam com `cobranca_id` NULL: nenhuma linha existente muda (sem backfill; a tabela é append-only).

**Fora desta US:** mostrar a cobrança e a baixa no histórico do drawer do título (o endpoint `/audit` lê só o próprio título); retorno CNAB com um evento por boleto; autor da baixa automática (hoje o 1º usuário da empresa); `ReconciliarCobrancaService::marcarTitulosQuitados`, que quita sem criar baixa (mexe em valor, regra mestre).

### US-FIN-087 · Boleto do título em qualquer banco (fim do Inter fixo) — **P1**

> owner: — · priority: p1 · estimate: 2h · type: story
> blocked_by: —

**Implementado em:** `Modules/Financeiro/Models/ContaBancaria.php` (`paraBoleto()`, regra única da conta que emite) · `Modules/Financeiro/Http/Controllers/UnificadoController.php` (`emitirBoletoTitulo`) · `Modules/Financeiro/Services/ReemissaoBoletoDoTitulo.php` (`reemitir`)

**Testado em:** `Modules/Financeiro/Tests/Feature/ContaParaBoletoContratoTest.php` (UC-FBT-01..03) · `Modules/Financeiro/Tests/Feature/UnificadoGerarBoletoTest.php` (fiação)

**Origem:** levantamento de 2026-12-09 para ligar o driver `bb_api` (US-PG-014, #12130) às parcelas da Sabor Brasil. O "Gerar boleto" do título e a reemissão da devolução buscavam só conta `banco_codigo = 077`; empresa com Banco do Brasil recebia "sem conta Banco Inter". Medido em produção no mesmo dia, só leitura: nenhuma cobrança com origem `fin_titulo` em empresa nenhuma, e a única credencial de gateway (Inter, empresa dona) não está ligada a conta — nenhum boleto existente depende da regra antiga.

**Aceite:**
- [x] A conta que emite é a primeira conta ativa para boleto (menor id) com credencial de gateway ligada, em qualquer banco; o driver sai da credencial (`inter`, `bb_api`, `bb_cnab`…).
- [x] Sem credencial ligada, sai a primeira conta ativa para boleto e a emissão devolve a mensagem de credencial ausente, como antes.
- [x] Conta e credencial de outra empresa nunca são escolhidas (98 × 99).
- [x] `metadata.boleto.gateway` grava o driver da credencial, não `inter` fixo; as mensagens deixam de citar o Banco Inter.

**Fora desta US:** `padraoParaCobranca()` (venda, app e link de pagamento) já escolhe a conta por regra estável (menor id com credencial) e não fixa banco; `InterImportarRecebimentosCommand`, `CancelarCobrancaInterJob` e as listas de bancos do RecurringBilling continuam só Inter (outros donos).

### US-FIN-088 · Boleto do título pago baixa o título em qualquer empresa — **P1**

> owner: — · priority: p1 · estimate: 3h · type: story
> blocked_by: —

**Implementado em:** `Modules/Financeiro/Listeners/OnCobrancaPagaCreateFinanceiroTitulo.php` (`baixarTituloDoBoleto`, `baixarTituloExistente`)

**Testado em:** `Modules/Financeiro/Tests/Feature/BoletoDoTituloPagoContratoTest.php` (UC-FBT-04, 06..11) · `Modules/Financeiro/Tests/Feature/LinkPagamentoTituloContratoTest.php` (UC-FINPAG-05, reescrito)

**Origem:** decisão [W] 2026-12-09, *"pode ligar para todos clientes"*, no levantamento bb_api (#12130) × Financeiro. Até aqui, fora da empresa dona do SaaS, o boleto pago só baixava o título com link de pagamento e a flag `financeiro.link_pagamento.enabled` ligada; o botão "Gerar boleto" de qualquer outra empresa deixava o título aberto. Medido em produção no mesmo dia, só leitura: nenhuma cobrança com origem `fin_titulo` em empresa nenhuma — nada a reprocessar.

**Aceite:**
- [x] Cobrança paga com origem `fin_titulo` baixa o próprio título em qualquer empresa, sempre no `business_id` do evento, sem link e sem flag; nenhum título novo nasce (CU-FIN-09).
- [x] O principal nunca passa do valor em aberto; o pago a mais entra como juros (UC-FBOL-02 já fazia assim no título migrado).
- [x] Sem conta bancária resolvida não há baixa e o valor em aberto não muda; o título fica marcado `boleto_pago.sem_conta`. Antes o aberto caía sem baixa.
- [x] Aviso repetido não gera 2ª baixa; título cancelado ou quitado não recebe baixa; cobrança de outra empresa não toca o título (98 × 99).
- [x] A flag do link passa a governar só a página pública `/pagar/{token}`.

**Fora desta US:** o título PG- da empresa dona (cobrança sem título de origem) continua gravando o pago inteiro como principal; separar juros ali é o mesmo conserto, num PR próprio. Venda, avulsa e mensalidade de outras empresas seguem sem título no Financeiro.

### US-FIN-089 · Boleto pago sem título aberto vira pendência visível — **P1**

> owner: — · priority: p1 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** _parcial_ · `Modules/Financeiro/Listeners/OnCobrancaPagaCreateFinanceiroTitulo.php` (`registrarSemDestino`) · `Modules/Financeiro/Models/PagamentoSemDestino.php` · `Modules/Financeiro/Database/Migrations/2026_12_09_120000_create_fin_pagamentos_sem_destino_table.php` · `Modules/Financeiro/Services/PagamentosSemDestinoAbertos.php` · `Modules/Financeiro/Services/ResolverPagamentoSemDestino.php` · `Modules/Financeiro/Http/Controllers/PagamentoSemDestinoController.php` · `resources/js/Pages/Financeiro/Cobranca/_components/PagamentosSemDestino.tsx`

**Testado em:** `Modules/Financeiro/Tests/Feature/PagamentoSemDestinoContratoTest.php` (UC-FBT-12..15) · `Modules/Financeiro/Tests/Feature/CobrancaPagamentosSemDestinoTest.php` (UC-COB-08) · `Modules/Financeiro/Tests/Feature/PagamentoSemDestinoAcoesContratoTest.php` (UC-COB-09/10)

**Origem:** levantamento da US-FIN-088 (2026-12-09). O boleto pago de título já quitado (dois boletos do mesmo título, depois de uma reemissão), de título cancelado (o cancelamento em lote da Visão Unificada não cancela o boleto no banco) ou de empresa sem conta resolvida entrava no banco e não ficava gravado em lugar nenhum: o listener só fazia `return`. Em produção, no mesmo dia, zero cobranças com origem `fin_titulo`: nada a reprocessar.

⚠️ **REGRA MESTRE — VALOR** ([proibicoes.md](../../proibicoes.md)): registra dinheiro recebido; não baixa nem muda aberto.

**Aceite:**

_PR 1 — registrar:_
- [x] Boleto pago de título quitado, cancelado ou inexistente, ou sem conta resolvida, grava uma pendência em `fin_pagamentos_sem_destino` com o motivo, o valor pago e a data; nenhuma baixa, nenhum título novo, o aberto não muda (UC-FBT-12..14).
- [x] Aviso repetido não duplica a pendência; o aviso repetido de um boleto que já baixou o título não vira pendência (UC-FBT-12).
- [x] Tier 0: a pendência nasce no `business_id` da cobrança; título de outra empresa não é tocado (UC-FBT-15, 98 × 99).

_PR 2 — mostrar:_
- [x] A tela de Cobrança mostra as pendências abertas da empresa (quantidade, total e, ao abrir, data, cliente, título, motivo e valor) para o financeiro decidir; só leitura (UC-COB-08).

_PR 3 — decidir:_
- [x] Baixar em outro título a receber aberto da empresa: principal = min(aberto, pago), sem juros; a sobra fica na pendência; conta da cobrança (ou escolhida quando não há); grava `cobranca_id` (UC-COB-09).
- [x] Devolver ao cliente: entrada registrada (título a receber quitado + baixa na conta) e título a pagar aberto no valor; nada sai do banco sozinho (UC-COB-10).
- [x] Cada ação fecha a pendência com quem, quando e destino (`activity_log`), é idempotente e exige `financeiro.contas_receber.baixar`; Tier 0 98 × 99.

_PR 4 — cobrança cancelada (decisão [W] 2026-12-23):_
- [x] Cobrança cancelada que recebe pagamento, de qualquer origem e empresa, vira pendência `cobranca_cancelada` em vez de quitar título, venda, fatura ou licença (UC-COB-22 · `Modules/Financeiro/Listeners/OnCobrancaCanceladaPagaRegistraPendencia.php`).

_Próximos PRs:_
- [ ] Usar como crédito do cliente — espera decisão [W]: o saldo de Adiantamento (`contacts.balance`) é do núcleo UltimatePOS e o lançamento padrão dele (`TransactionUtil::payContact`) também abate vendas em aberto e cria pagamento na conta.
- [ ] Cancelar título cancela o boleto vivo no banco (`PaymentGatewayService::cancelar`, como a `ReemissaoBoletoDoTitulo`), por job depois do commit.

### US-FIN-035 · Repetir lançamento próximo mês + Combobox autocomplete contraparte

> owner: — · sprint: Onda 29 · priority: p2 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** _parcial_ · `Modules/Financeiro/Http/Controllers/UnificadoController.php` · `Modules/Financeiro/Routes/web.php` · verificado@dd3ed7c (2026-07-01) — endpoint `buscarCliente` + rota `unificado.buscar-cliente` vivos; falta o Combobox montado na UI (`ClienteCombobox.tsx` é órfão, zero imports, nunca montado; contraparte async ausente em Novo.tsx) + o "Duplicar para próximo mês" (recorrência via `titulo_pai_id`) não construído.

2 UX boosters pareados — recorrentes manuais e autocomplete contraparte.

**Acceptance criteria — Repetir:**
- [ ] Botão "Duplicar para próximo mês" no drawer Unificado (titulo existente) + dropdown "próximas 12 ocorrências mensais"
- [ ] Cria N títulos com vencimento + 1 mês, 2 meses... preserva valor/categoria/plano_conta/descricao
- [ ] Marker `titulo_pai_id` linka pra original
- [ ] Permite editar/cancelar individual sem afetar outros (não-FSM, soft delete cascade=false)
- [ ] Pest cobre duplicação 3x, edit isolado, business_id

**Acceptance criteria — Combobox:**
- [ ] Refatorar input "Cliente/Contraparte" em Novo/Edit Sheet pra usar `<Combobox>` shadcn com search async (debounce 250ms)
- [ ] Endpoint `GET /unificado/contrapartes/search?q=Ban` retorna top 20 matches por similaridade (Contact + ContaBancaria + Vendor) com type icon
- [ ] Suporta "criar novo" inline se nenhum match
- [ ] Charter v5 Non-Goal F1 → mover Goal
- [ ] Pest cobre fuzzy match, business_id scope, criar inline

**Refs:** CAPTERRA-INVENTARIO bucket ❌ A6+A7 · COMPARATIVO matriz "Repetir/Combobox P2"
**LOC estimado:** ~120 (60 + 60)

### US-FIN-036 · PWA básico Financeiro — manifest + service worker + offline cache + install prompt

> owner: — · sprint: Onda 30 · priority: p2 · estimate: 5h · type: story
> blocked_by: —

**Implementado em:** _parcial_ · `public/sw-financeiro.js` · `resources/js/app.tsx` · `public/manifest.webmanifest` · `public/img/pwa-icon-192.svg` · verificado@dd3ed7c (2026-07-01) — service worker stale-while-revalidate (GET only, LGPD-safe) registrado em app.tsx:115-122 + arquivo manifest scoped `/financeiro/` + ícones; falta o manifest ser linkado em algum blade (`<link rel="manifest">` ausente → PWA não instalável) + install prompt UI inexistente.

Mata gap mobile (score 4/10 vs Conta Azul 9/10) sem custo de app nativo. Wagner/Eliana fora do escritório acessa do celular via PWA install.

**Acceptance criteria:**
- [ ] `public/manifest.webmanifest` com name/icons (192+512+maskable)/theme_color #006/start_url /financeiro
- [ ] Service worker `public/sw-financeiro.js` registra GET cache pra rotas read (dashboard, unificado index defer skeletons funcionam offline)
- [ ] Strategy: stale-while-revalidate pra index, network-first pra detail (não cachear baixas/edits)
- [ ] Install prompt UI: banner no /financeiro top "Instalar app no celular" (suprime se já standalone)
- [ ] Funciona iOS (Add to Home Screen) + Android (Chrome install)
- [ ] Sem dados sensíveis em cache (sanitizar antes do put, ADR LGPD)
- [ ] Lighthouse PWA score ≥90
- [ ] Smoke real prod: instalar no celular Larissa biz=4 + abrir offline / online toggle
- [ ] Pest cobre manifest válido + sw registration

**Refs:** CAPTERRA-INVENTARIO bucket ❌ A2 · COMPARATIVO matriz "App mobile P2-P3"
**LOC estimado:** ~150

### US-FIN-037 · Customer service network — Portal Advisor Contadores parceiros (referral + acesso compartilhado)

> owner: — · sprint: Onda 31 · priority: p2 · estimate: 14h · status: done · type: story
> blocked_by: —

**Implementado em:** `Modules/Financeiro/Http/Controllers/AdvisorAccessController.php` · `Modules/Financeiro/Http/Controllers/Advisor/AdvisorPortalController.php` · `Modules/Financeiro/Http/Middleware/AdvisorViewScope.php` · `resources/js/Pages/Financeiro/Advisor/Dashboard.tsx` · `Modules/Financeiro/Database/Migrations/2026_05_20_140000_create_advisors_table.php` · verificado@dd3ed7c (2026-07-01) — Fase 1 MVP: portal advisor isolado (guard `web-advisor`) + grant/revoke acesso + middleware readonly + tabelas `advisors`/`advisor_business_access`.

Diferencial Conta Azul KILLER que ataca direto seu moat de mercado: network de contadores parceiros que recomendam o oimpresso ao cliente PJ. Wagner aprovou DC2 em 2026-05-19 — "pode fazer".

**Modelo conceitual:**
- Contador cadastra-se grátis no portal `/advisors/login` (separado do biz)
- Cliente PJ adiciona seu contador no Financeiro → grant read-only access a /relatorios + /unificado (zero credenciais compartilhadas)
- Contador vê N clientes seus num dashboard único (multi-business view limitado)
- oimpresso paga 15% recurring commission ao contador por cliente PJ ativo referenciado (campanha lançamento)
- Sistema referral code (contador.cnpj) que cliente cola no checkout signup

**Acceptance criteria — Fase 1 (MVP, este card):**
- [ ] Tabela `advisors` (cnpj_contador, nome, email, telefone, referral_code, criado_at, ativo)
- [ ] Tabela `advisor_business_access` (advisor_id, business_id, granted_at, revoked_at, scope JSON readonly_view)
- [ ] Tela `/financeiro/configuracoes/contador` no biz: admin grant acesso ao seu contador via email/cnpj
- [ ] Portal advisor `/advisor` separado com login isolado (não-business user) — dashboard com cards "Meus clientes" linkados a /relatorios?advisor_view=1&business_id=X
- [ ] Middleware `AdvisorViewScope` força readonly (POST/PUT/DELETE 403)
- [ ] Pest cobre: advisor login isolado, grant/revoke acesso, readonly enforce, business_id correto por grant
- [ ] LGPD: advisor consente termos antes de ver dados; biz pode revogar a qualquer momento
- [ ] biz=1 cross-tenant + isolamento entre advisors (advisor A não vê clientes do advisor B)

**Fase 2 (futuro, US separada):**
- Sistema referral code + comissão 15% recurring tracking
- Marketplace de contadores certificados (pesquisa por cidade/especialidade)
- White-label leve (contador adiciona logo no portal advisor)

**Refs:** Wagner aprovou DC2 em sessão 2026-05-19 · CAPTERRA-INVENTARIO bucket ❌ Customer service network · COMPARATIVO_CONCORRENCIA Pros líder (Conta Azul) #1 "Network de contadores é diferencial"
**LOC estimado Fase 1:** ~400 · estratégico, alto impacto comercial

---

## Follow-ups pos-sessao 2026-05-20 (Larissa biz=4 bridge recovery)

### US-FIN-038 · UI label 'Conta indefinida' + CTA 'vincular conta' nas linhas com conta_bancaria_id NULL

> owner: wagner · priority: p1 · estimate: 2h · status: done · type: story
> blocked_by: —

**Implementado em:** `resources/js/Pages/Financeiro/Unificado/Index.tsx` · `resources/js/Pages/Financeiro/Unificado/_components/FinPillContaIndefinida.tsx` · `Modules/Financeiro/Http/Controllers/UnificadoController.php` · `Modules/Financeiro/Tests/Feature/UnificadoContaIndefinidaGuardTest.php` · verificado@fd4e96b (2026-07-14) — pill "Conta indefinida" (baixa paga sem conta, ADR 0175) na Visão Unificada, com CTA pra `/financeiro/contas-bancarias`; GUARD UC-F05 na lane financeiro-pest.

**Testado em:** `Modules/Financeiro/Tests/Feature/UnificadoContaIndefinidaGuardTest.php`

Pós-ADR 0175 (baixa permite `fin_titulo_baixas.conta_bancaria_id NULL`), a linha/drawer com baixa paga SEM conta mostra o pill 'Conta indefinida' (warning leve, dark-aware) no lugar do "—" na coluna Conta — o pill é o CTA pra cadastro de conta. Backend `shapeTitulo.conta_indefinida` (booleano de exibição; zero valor/estoque).

**Escopo corrigido (2026-07-14, [W] aprovou fechar via PR1):** a acceptance original listava 3 telas (Unificado + ContasReceber + Cobranca), mas o conceito só existe na **Visão Unificada** — a única com coluna Conta + fluxo de caixa (baixa). **ContasReceber** é lista de recebíveis EM ABERTO (colunas Nº/Cliente/Vencimento/Valor aberto/Status/Boleto; sem coluna Conta, foco no não-pago) → **N/A**. **Cobranca** usa o model `PaymentGateway\Cobranca` (cobranças de gateway), não `fin_titulo_baixas` → **N/A**. Pôr o pill nelas seria código morto (proibicoes: não inventar onde não se aplica).

**Aceite:** (entregue na Visão Unificada — PR #4263)
- ✅ Tooltip: 'Pagamento registrado sem vinculação bancária. Cadastre conta pra organizar caixa.'
- ✅ Pill warning leve (tokens `warning-*` do DS, dark-aware — não vermelho de erro)
- ✅ CTA leva a `/financeiro/contas-bancarias` (a rota `/create` não existe; padrão canônico das outras telas)
- ✅ Pest GUARD `UnificadoContaIndefinidaGuardTest` (G1 null→pill · G2 vinculada→sem · G3 sem baixa→sem), biz=1
- ⏭️ Auto-vincular baixas órfãs (`financeiro:vincular-baixas-sem-conta`) → follow-up **US-FIN-039** (já no SPEC)

Refs ADR 0175, PR #4263, sessao 2026-05-20-financeiro-bridge-larissa-backfill-recovery.md.

### US-FIN-039 · Artisan command financeiro:vincular-baixas-sem-conta - reconciliacao posterior

> owner: — · priority: p2 · estimate: 1.5h · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — comando `financeiro:vincular-baixas-sem-conta` não existe entre os commands do módulo (só install/health/bridge/backfill/resync).

Comando Laravel que recebe `{biz_id}` + `{conta_bancaria_id}` e faz UPDATE em massa de `fin_titulo_baixas` + `fin_caixa_movimentos` onde `conta_bancaria_id IS NULL AND business_id = ?` setando o `conta_bancaria_id` fornecido.

Pareado com ADR 0175 - quando cliente cadastrar `fin_contas_bancarias` apos ja ter baixas com NULL, executa o vinculo retroativo.

Uso `php artisan financeiro:vincular-baixas-sem-conta 4 20`. Output esperado `15.412 fin_titulo_baixas + 15.412 fin_caixa_movimentos atualizados (biz=4 -> conta_bancaria_id=20)`.

Acceptance:
- Signature `financeiro:vincular-baixas-sem-conta {biz : Business ID} {conta_id : fin_contas_bancarias.id}`
- Pre-check: confirma `conta_id` pertence ao `biz_id` (Tier 0 ADR 0093)
- UPDATE idempotente: só atualiza onde conta_bancaria_id IS NULL
- Output: count antes + depois
- Pest GUARD: cria conta, gera 3 baixas sem conta, roda comando, asserta 3 baixas vinculadas
- Tag `metadata.reconciled_at` em cada row atualizado (auditoria)

Refs ADR 0175, RUNBOOK bridge-sells-titulos-backfill.md.

### US-FIN-040 · Artisan command financeiro:health-check cron daily 06:00 BRT - detecta gaps bridge

> owner: — · priority: p2 · estimate: 3h · type: story
> blocked_by: —

**Implementado em:** _parcial_ · `Modules/Financeiro/Console/Commands/FinanceiroHealthCommand.php` · verificado@dd3ed7c (2026-07-01) — existe `financeiro:health` (10 checks, incl. `checkOrphanBaixas` ≈ Gap A) com `--json`/`--alert`; faltam os Gaps B (transações sem fin_titulo) e C (cliente_descricao NULL >5%), flag `--biz=*` e webhook Slack.

Health-check que roda 5 queries canonicas detectando os 3 gaps documentados em RUNBOOK-bridge-sells-titulos-backfill.md cross-business. Alerta Slack/log quando gap > threshold.

Signature `financeiro:health-check [--biz=*] [--alert] [--json]`.

Gaps detectados:
- Gap A: business com `fin_titulo_baixas` mas zero `fin_contas_bancarias` (no-op residual pre-ADR 0175)
- Gap B: `transactions(type IN (sell,purchase), status=final)` sem `fin_titulos` correspondente (Observer nao retroativo)
- Gap C: `fin_titulos.cliente_descricao IS NULL` em > 5% titulos (campo desnormalizado nao populado)

Acceptance:
- Output formato tabela ou JSON com 5 metricas por biz
- Exit code 0 = zero gaps, 1 = pelo menos 1 gap encontrado (CI/cron usa)
- Flag `--alert` envia Slack webhook quando gap > 0 (env `SLACK_FIN_HEALTH_WEBHOOK_URL`)
- Schedule daily 06:00 BRT (espelha pattern `sells:smoke-daily`)
- Pest GUARD: cria biz com gap, roda command, asserta exit 1 + Slack message
- Tier 0 ADR 0093 respeitado em todas queries

Refs ADR 0175, agent financeiro-bridge-auditor.md.

### US-FIN-041 · Onda 6 Accounting DROP TABLE - 6 vazias + ARCHIVE 2 seed + DELETE permissions

> owner: — · priority: p2 · estimate: 2h · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — DROP das 8 tabelas accounting + DELETE das permissions + mysqldump de arquivo (Onda 6 da deprecação Accounting) não executados.

Onda 6 final da deprecacao Accounting (ADR 0172) - executar apos canary 30d (destrava 2026-06-19).

Pre-cond:
- 30d desde merge PR #1258 (drop Modules/Accounting) sem incidente
- Smoke prod confirma zero log error apontando `/accounting/*`
- Wagner aprovacao final

Acao SQL (ARCHIVE mysqldump LGPD 5y primeiro, depois DROP TABLE 8 + DELETE permissions accounting.* + UPDATE packages.custom_permissions JSON_REMOVE accounting_module).

Acceptance:
- 8 tabelas DROPed (`chart_of_accounts`, `journal_entries`, `budgets`, `transfers`, `payment_details`, `branch_capital`, `account_subtypes`, `account_detail_types`)
- 13 permissions accounting.* removidas
- mysqldump archive em governance/archive/accounting-YYYY-MM-DD.sql.gz (LGPD 5y)
- Pest GUARD existe: `Pest test schema accounting tables removidas`
- Smoke `gh pr view 1258 mergedAt + 30d >= today` validado

Refs ADR 0172/0174, DEPRECATION-PLAN.md Onda 6.

### US-FIN-042 · Backfill cliente_descricao biz=1 - 52 fin_titulos pre-Onda-Edit NULL

> owner: — · priority: p3 · estimate: 0.25h · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — backfill on-demand de `cliente_descricao` em biz=1 (UPDATE idempotente/artisan) não materializado; executar quando Wagner pedir ou via Gap C do health-check.

Aplica o mesmo backfill `cliente_descricao` do biz=4 (sessao 2026-05-20) em biz=1 Wagner WR2. Auditoria daquela sessao apontou 0% NULL em biz=1, mas tem casos isolados se aparecer drift futuro.

UPDATE idempotente (mesma logica do Observer TituloAutoService linha 19 Onda Edit 2026-05-18) — JOIN contacts c ON c.id = ft.cliente_id, SET cliente_descricao = CONCAT(nome, ' . #', V/PC, '-', origem_id), WHERE business_id=1 AND cliente_descricao IS NULL.

Acceptance:
- Pre-check conta `count(*) where cliente_descricao IS NULL business_id=1` (esperado: 0 ou poucos)
- Pos-check 100% titulos biz=1 tem cliente_descricao populado
- Tier 0 ADR 0093: WHERE business_id=1 explicito
- Idempotente (NOT NULL guard)

Pode ser executado sob demanda quando Wagner pedir, OU agendado via `financeiro:health-check` apos detectar Gap C.

Refs RUNBOOK-bridge-sells-titulos-backfill.md fase 2d.

### US-FIN-043 · Coleta pre-migracao Financeiro Delphi cliente piloto (Maiara)

> owner: maiara · priority: p1 · estimate: 5h · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — tarefa humana de coleta/discovery (Maiara preenche checklist + CSVs de mapping); sem entregável de código no repo.

## Contexto

Vamos migrar o Financeiro (FINANCEIRO + MENSALIDADE_FINANCEIRO + CONTRATO + BOLETOS + PESSOAS) de cada cliente legacy Delphi/Firebird pro oimpresso (`fin_titulos` + `fin_titulo_baixas` + `contacts` + `transaction_boletos`). Antes de codar o importer Python, Maiara coleta o que falta — regras de negocio que sao por cliente, nao estao no schema.

**LGPD: LIBERADO por Wagner 2026-05-21** — dados PII podem migrar.

## O que voce precisa fazer, Maiara

Segue passo-a-passo no guia: [MAIARA-GUIA-COLETA-CLIENTE.md](MAIARA-GUIA-COLETA-CLIENTE.md)

Resumo:

1. **Pre-flight (10min):** identifica cliente, business_id, conecta no Firebird, conta volume
2. **Extrai mappings automaticos (30min):** roda 4 queries SQL pra gerar 3 CSVs (planocontas, tipopagto, codbanco) + 3 samples (pessoas, financeiro, contrato)
3. **Call com cliente (60-90min):** roteiro com 14 perguntas nos 6 Blocos (A-F) — guia tem o texto pronto
4. **Preenche checklist (30min):** copia [MIGRATION-CHECKLIST-LEGACY.md](MIGRATION-CHECKLIST-LEGACY.md) e responde
5. **Entrega na task (status: review):** posta os 7 anexos + lista duvidas pendentes pra Wagner/Felipe

## Entregaveis (acceptance criteria)

- [ ] `MIGRATION-CHECKLIST-LEGACY-<cliente>.md` preenchido (Blocos A-F)
- [ ] `mapping-planocontas-<cliente>.csv` com coluna `oimpresso_codigo` preenchida
- [ ] `mapping-tipopagto-<cliente>.csv` com coluna `oimpresso_enum` (1 dos 9 valores)
- [ ] `mapping-codbanco-<cliente>.csv` com `febraban_codigo` preenchido
- [ ] Sample 20 registros PESSOAS/FINANCEIRO/CONTRATO (3 CSVs)
- [ ] Volume estimado anotado no cabecalho
- [ ] Data target cutover sugerida pelo cliente
- [ ] Status `review` na task MCP

## Cliente piloto

**Cliente piloto fixado: Martinho (biz=164)** — decisao Wagner 2026-05-21.

- Fases 1 + 2 (contacts + vehicles) ja migradas em 2026-05-13 (91 vehicles, placeholder `#EQ{codigo}` pros 4 sem placa)
- Falta APENAS Financeiro (esta task)
- Path Firebird: `servidor-crm:D:\DadosClientes\Martinho\Dados\BANCO.FDB`

Pre-flight Martinho:

```bash
# Confirmar nome biz=164
ssh hostinger 'cd /home/u613912490/domains/oimpresso.com/public_html && php artisan tinker --execute="echo App\Business::find(164)->name;"'

# Contar fin_titulos Martinho ja importado (esperado: 0)
ssh hostinger 'cd /home/u613912490/domains/oimpresso.com/public_html && php artisan tinker --execute="echo DB::table(\"fin_titulos\")->where(\"business_id\", 164)->count();"'
# Se != 0: PARAR + investigar (auditar quem importou antes via git log + audit JSON em scripts/legacy-migration/output/)
```

## Quando travar

- SQL Firebird nao conecta → @felipe
- Cliente nao responde 48h → comenta + @wagner
- Mapping ambiguo → comenta + @felipe
- Regra de negocio incerta → comenta + @wagner

## Cronograma sugerido

3-5h espalhadas em 2-3 dias (call cliente precisa janela 24-48h):

| Dia | Atividade |
|---|---|
| Dia 1 manha | Passo 1 + Passo 2 |
| Dia 1 tarde | Passo 3 (call cliente, agendar 24-48h antes) |
| Dia 2 | Passo 4 + Passo 5 |

## Depois desta task — owner: Wagner (decisao 2026-05-21)

Quando Maiara entregar `review`, Daily Brief avisa Wagner automatic. NAO criar task pro Felipe — Wagner roda pessoalmente:

1. Wagner valida coleta da Maiara (~30min)
2. Wagner cria/roda `scripts/legacy-migration/import-financeiro.py --dry-run` com mappings da Maiara (~2h)
3. Wagner valida tabela reconciliation side-by-side Firebird×MySQL (secao "Reconciliation pos-import" no [MIGRATION-CHECKLIST-LEGACY.md](MIGRATION-CHECKLIST-LEGACY.md))
4. Cutover live + audit JSON arquivado (~1h)
5. Wagner abre proxima task `tasks-create` pra Maiara — proximo cliente

## Refs

- Schema canon: [memory/requisitos/Officeimpresso/OFFICEIMPRESSO-FIREBIRD-SCHEMA.md](../Officeimpresso/OFFICEIMPRESSO-FIREBIRD-SCHEMA.md)
- Pattern migracao validado 3 clientes: [memory/reference/migracao-officeimpresso-pattern.md](../../reference/migracao-officeimpresso-pattern.md)
- ADR 0093 multi-tenant Tier 0 (business_id obrigatorio)
- ADR 0118 segregacao dominios externos (bridge table `accounts_legacy_map`)
- ADR 0120 PII redaction em audit JSON (legacy_metadata redacted)

---

### US-FIN-044 · SicoobApiDriver nativo (OAuth2 + mTLS + webhook real-time)

> owner: wagner · priority: p1 · estimate: 24h · type: story
> blocked_by: cliente (Kamila/Martinho biz=164 buscando credenciais sandbox Sicoob Developer Portal)

**Implementado em:** _parcial_ · `Modules/PaymentGateway/Services/Drivers/SicoobApiDriver.php` · `Modules/PaymentGateway/Http/Controllers/Webhooks/SicoobApiWebhookController.php` · `Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/SheetNovoGateway.tsx` · verificado@dd3ed7c (2026-07-01) — driver OAuth2+mTLS+webhook + wizard Sicoob prontos (cross-module PaymentGateway); falta apenas o smoke E2E real com credenciais sandbox do cliente (pré-req humano).

## Contexto

Sicoob é Top 5 mercado BR cooperativista. Antes desta US, oimpresso só tinha `SicoobCnabDriver` (CNAB 240 arquivo via `eduardokum/laravel-boleto`). Cliente real (Kamila — Admin#164 do Martinho Caçambas, biz=164, locação caçambas Tubarão/SC, competidor HiSoft) pediu API REST por OAuth2 + webhook real-time pra evitar import manual de arquivo retorno.

**Atenção:** Kamila é do Martinho Caçambas (biz=164), NÃO da ROTA LIVRE (biz=4 Larissa vestuário Gravatal/SC). Confundi os 2 clientes na sessão 2026-05-27 — consolidação canon em PR [#1734](https://github.com/wagnerra23/oimpresso.com/pull/1734).

## Acceptance criteria

Backend em prod (6 PRs mergeados via PR [#1730](https://github.com/wagnerra23/oimpresso.com/pull/1730) cherry-pick consolidation):

- [x] `Modules/PaymentGateway/Services/Drivers/SicoobApiDriver.php` implementando `PaymentDriverContract`
- [x] OAuth2 client_credentials flow (cache Laravel TTL 3500s, key por business_id + ambiente + hash client_id)
- [x] mTLS handshake — **reusa NfeCertificado canon** (US-FIN-046 fix, ver abaixo)
- [x] Endpoints: POST `/cobranca-bancaria/v3/boletos`, GET `/boletos` (consultar), PATCH `/boletos/baixa` (cancelar), webhook receiver
- [x] `Modules/PaymentGateway/Http/Controllers/Webhooks/SicoobApiWebhookController.php` validando HMAC `x-sicoob-signature` + idempotência
- [x] Registro `PaymentGatewayService::DRIVERS['sicoob_api']`
- [x] Wizard step Sicoob no `SheetNovoGateway.tsx` — client_id + secret + convênio + carteira + conta + webhook_secret + indicador cert A1 do Fiscal
- [x] Deep-link "Onde gerar credencial" → `https://developers.sicoob.com.br`
- [x] Pest contract test + cross-tenant ampliado
- [x] [RUNBOOK-sicoob-api.md](../PaymentGateway/RUNBOOK-sicoob-api.md) (11 seções)
- [x] Charter `Settings/PaymentGateways/Index.charter.md` atualizado
- [ ] Smoke E2E real com credenciais sandbox da Kamila (BLOQUEADO — pré-req humano)

## Pré-requisito humano

Checklist completo em [memory/sessions/2026-05-27-sicoob-api-credenciais-pedido.md](../../sessions/2026-05-27-sicoob-api-credenciais-pedido.md). Kamila pede pro gerente Sicoob libera Developer Portal + client_id/secret + convênio + webhook scopes.

**NÃO precisa upload .pfx do Sicoob** — cert A1 ICP-Brasil já cadastrado em Fiscal pra NFe SEFAZ serve (verdade canon: Sicoob exige A1 ICP-Brasil do CNPJ, mesmo que NfeBrasil gerencia). Fix arquitetural em US-FIN-046.

## Multi-tenant Tier 0

- Cache OAuth token key por `business_id` — nunca compartilhado entre tenants
- Webhook valida HMAC com `webhook_secret` da credential do `business_id` da rota
- mTLS reusa `NfeCertificado` filtrado por `business_id` (single source, encrypted-at-rest via Crypt)

## Refs

- 7 PRs: [#1718](https://github.com/wagnerra23/oimpresso.com/pull/1718) skeleton · [#1720](https://github.com/wagnerra23/oimpresso.com/pull/1720) OAuth+emissão · [#1722](https://github.com/wagnerra23/oimpresso.com/pull/1722) mTLS · [#1724](https://github.com/wagnerra23/oimpresso.com/pull/1724) webhook · [#1725](https://github.com/wagnerra23/oimpresso.com/pull/1725) UI · [#1728](https://github.com/wagnerra23/oimpresso.com/pull/1728) docs · [#1730](https://github.com/wagnerra23/oimpresso.com/pull/1730) cherry-pick stack
- US-FIN-046 fix arquitetural mTLS
- ADR 0105 cliente como sinal qualificado
- ADR 0170 §4f.sicoob_api bancos nativos top-5

---

### US-FIN-045 · Wizard bank-first 2-step (banco → modo conexão)

> owner: — · priority: p1 · estimate: 8h · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — refactor bank-first (estrutura `BANKS`/`MODES` + steps banco→modo) não construído; `SheetNovoGateway.tsx` ainda lista drivers misturados.

## Contexto

Wagner identificou 2026-05-27 (durante sessão US-FIN-044): wizard `SheetNovoGateway` step 1 lista 16+ drivers misturando bancos com modos de conexão (`sicoob_api` ao lado de `sicoob_cnab`, `inter` ao lado de `bradesco_cnab`...). Usuário pensa "quero Sicoob", não "quero `sicoob_api`".

## Acceptance criteria

- [ ] Wizard refatorado pra 4 steps:
  - **Step 1 — Banco**: 1 card por instituição (Sicoob, Inter, Bradesco, BB, Itaú, Santander, Caixa, BTG, Sicredi, Ailos, Cresol, Banrisul, C6 + grupo PSPs: Asaas, Pagar.me + grupo Regulador: BCB PIX)
  - **Step 2 — Modo conexão**: opções disponíveis pro banco (API REST / CNAB 240 / API PIX / outros) com trade-offs
  - **Step 3 — Credenciais**: form dinâmico baseado em (banco, modo)
  - **Step 4 — Vínculo**: conta destino + ambiente + ativo

- [ ] `gateway-shared.ts` ganha estrutura `BANKS` (top-level) + `MODES` (segundo nível) com mapping `(bank, mode) → GatewayKey`

- [ ] PSPs/Reguladores em grupo separado (Asaas, Pagar.me, BCB)

- [ ] Pest navega wizard 4 steps com casos Sicoob+API / Sicoob+CNAB / Inter+API

## Multi-tenant Tier 0

Sem mudança backend — apenas UI reorganizada. Backend continua recebendo `gateway_key` canon.

## Refs

- US-FIN-044 origem do feedback
- Não-blocker pra Sicoob funcionar — refactor reduz fricção quando 2º API driver (Bradesco/BB/Itaú) entrar

---

### US-FIN-046 · Sicoob mTLS reusa NfeCertificado (single source of truth)

> owner: wagner · priority: p0 · estimate: 4h · status: done · type: story
> blocked_by: —

**Implementado em:** `Modules/PaymentGateway/Services/Drivers/SicoobApiDriver.php` · `Modules/NfeBrasil/Services/CertificadoService.php` · verificado@dd3ed7c (2026-07-01) — `SicoobApiDriver::mtlsOptions()` reusa o cert A1 ICP-Brasil canon do NfeBrasil (single source); colunas `requires_mtls`/`mtls_pfx_path` revertidas.

## Contexto

Bug arquitetural US-FIN-044 (Wagner apontou 2026-05-27): `.pfx` Sicoob ficava em 2 lugares — `storage/app/nfe-brasil/{biz}/cert/{uuid}.pfx.enc` (encrypted canon NfeCertificado) + minha cópia `storage/app/private/sicoob/{biz}.pfx` (PLAIN, inseguro). Cliente teria que upload o MESMO cert A1 ICP-Brasil duas vezes.

**Verdade canon (pesquisa Wagner 2026-05-27 — TecnoSpeed/Soften/ACBr):** Sicoob API Cobrança v3 EXIGE cert ICP-Brasil A1 do CNPJ da empresa — EXATAMENTE o mesmo que NfeBrasil já gerencia pra SEFAZ.

## Acceptance criteria

- [x] `SicoobApiDriver::mtlsOptions()` chama `CertificadoService::carregarParaSefaz($cred->business_id)` canon NfeBrasil
- [x] Temp file `sys_get_temp_dir()/sicoob-pfx-*` com chmod 0600 + cleanup via `register_shutdown_function`
- [x] `CredentialMisconfigured` clara com link `/fiscal/configuracao/certificado` se business sem cert
- [x] Migration revert PR1: drop colunas `requires_mtls` + `mtls_pfx_path`
- [x] Wizard step 2 Sicoob: remove upload .pfx; adiciona indicador colorido (verde/âmbar/rose) cert A1 ativo OU warning + deep-link Fiscal
- [x] RUNBOOK + SCOPE.md atualizados
- [x] Pest reescrito: mock `CertificadoService` via `app->instance()`
- [ ] PR [#1737](https://github.com/wagnerra23/oimpresso.com/pull/1737) merged + deployed

## Débito anotado

Acoplamento cross-module `Modules/PaymentGateway → Modules/NfeBrasil` é débito aceitável até 2º banco API entrar (Bradesco/Inter/BB). Aí extrai `NfeCertificado` pra módulo neutro com campo `proposito` — vira **US-FIN-047** backlog.

## Refs

- US-FIN-044 origem do bug
- Modules/NfeBrasil/Services/CertificadoService.php canon a reusar
- Sicoob docs: TecnoSpeed/SoftenSistemas/ACBr confirmam ICP-Brasil A1 (busca Wagner 2026-05-27)

### US-FIN-053 · WR2 backfill recorrência 2026 biz=1 — assinaturas+invoices+cobranças+boletos Firebird COMPLETO

> owner: eliana · priority: p0 · estimate: 6h · status: done · type: story
> blocked_by: —

**Implementado em:** `app/Console/Commands/Wr2BackfillRecurring2026Command.php` · verificado@dd3ed7c (2026-07-01) — comando artisan idempotente 5-etapas (dry-run default, biz=1 hardcoded) que fecha a migração WR Comercial→oimpresso (subscriptions + rb_invoices + fin_titulos + cobrancas).

Sessão Eliana 2026-06-08 ~6h. Fecha o loop da migração WR Comercial→oimpresso biz=1 que estava no handoff de 07/jun (aquele trouxe 38k títulos históricos, deixou assinatura+cobrança vazias).

## Resultado prod biz=1

| Camada | Antes | Depois |
|---|---|---|
| Subscriptions ativas (billing_anchor=2025-12-30) | 0 | **108** |
| rb_invoices 2026 (jan-dez) | 663 | **1.311** |
| fin_titulos jul-dez/2026 | 0 | **648** |
| cobrancas biz=1 (1.311 invoice + 1.222 boletos Firebird avulsa) | 0 | **2.533** |
| Valor total cobranças | — | **[redacted Tier 0]** |
| MRR projetado | — | **[redacted Tier 0]** |
| biz=4 Larissa ROTA LIVRE (anti-regressão) | 0/0 | **0/0 ✅** |

## Comando entregue

`app/Console/Commands/Wr2BackfillRecurring2026Command.php` artisan idempotente com 5 etapas. Dry-run default. Hardcoded biz=1.

## PRs família (5 PRs --admin)

- #2416 base + script Firebird (CI verde 10/10)
- #2430 fix shell_exec Hostinger
- #2431 fix FK created_by
- #2432 fix origem_type ENUM (sale,invoice,subscription_license,avulsa)
- #2433 session+handoff docs

## Refs

- Session: memory/sessions/2026-06-08-wr2-backfill-recurring-2026.md
- Handoff: memory/handoffs/2026-06-08-1800-wr2-backfill-recurring-2026.md
- Parent: memory/handoffs/2026-06-07-0220-migracao-financeira-wr2-completa-fix-kpi-juros.md
- Backup defensivo Hostinger: storage/backups/wr2-backfill-2026/pre-execucao-20260608-134412.sql

## Pendente pra Wagner

- Ligar PaymentGatewayCredential Inter/Sicoob biz=1 pra emitir as 2.533 cobranças
- Cron rb:generate-invoices gera 2027 em jan/2027 (next_due=2026-07-XX dos 108 ativos)

## Pegadinhas catalogadas

1. cobrancas.origem_type ENUM estrito — rb_invoice/fin_titulo viram empty silenciosamente. Conferir COLUMN_TYPE antes de seed em massa.
2. fin_titulos.created_by FK NOT NULL users(id).
3. uk_titulo_origem UNIQUE impede fix em massa do bug 07/jun (3.372 fin_titulos origem_id=subscription_id em vez de invoice.id).
4. shell_exec disabled Hostinger shared (fopen/fgets nativo).

### US-FIN-055 · Purgar coluna-fantasma transactions.total_remaining_amount (resto Financeiro + TituloAutoService)

> owner: — · priority: p1 · estimate: 4h · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — fix não aplicado: `TituloAutoService.php:100` ainda deriva `valor_aberto` de `$tx->total_remaining_amount ?? final_total` (coluna-fantasma); a purga do resto do blast radius nos testes segue a fazer.

**Origem:** triagem SDD floor burn-down (nightly 20260614-020001). PR #2744 (commit e2bc74e8a) já corrigiu o `BridgeExpenseToTitulosCommand` + seu teste. Esta US cobre o RESTO do blast radius da mesma coluna-fantasma.

**Causa-raiz:** `transactions.total_remaining_amount` NUNCA existiu no UltimatePOS (ausente de `database/schema/mysql-schema.sql` + todas as migrations). O core deriva o restante como `final_total - total_paid` ([SellController.php:523], total_paid = Σ `transaction_payments.amount` não-estorno). DB de dev antigo tinha coluna avulsa que mascarava; nightly com MySQL limpo (SDD F2b) expõe o `Unknown column` (SQLSTATE 42S22).

**Acceptance criteria:**
- [ ] **Prod (mais importante):** `Modules/Financeiro/Services/TituloAutoService.php:100` deriva `valor_aberto` de `final_total − Σ transaction_payments(is_return=0)` em vez de `$tx->total_remaining_amount ?? final_total`. Hoje o atributo é SEMPRE null → `valor_aberto` de venda/compra `partial` nasce cheio (= final_total), só sendo corrigido depois por `recalcularTitulo`. Bug de correção latente.
- [ ] Remover insert/uso da coluna-fantasma em: `ResyncFromCoreCommandTest:53`, `BoletoMockEmissaoTest:107`, `TituloAutoServiceTest:79,232`, `TituloAutoServiceExpenseTest:80,183`, `tests/Feature/Modules/Financeiro/TransactionPaymentObserverTest:78`, `tests/Feature/TravaSegunda/RetencaoLoopE2ETest` (confirmar uso).
- [ ] Testes `partial` que dependiam da coluna passam a criar `transaction_payments` reais (mesmo padrão do caso partial adicionado no #2744).
- [ ] Suíte Pest Financeiro (MySQL) + Unit verdes no CI.

**Validação obrigatória:** toca lógica financeira de produção → confirmar regra de negócio do parcial (Opção 1: `final_total − Σ pagamentos`) com Wagner/Eliana + validar no CT100 antes do merge. 1 PR = 1 intent. Worktree limpo off origin/main (não na branch governance). Não fazer merge sem CT100.

**Refs:** PR #2744, SellController.php:523, chip CC task_6fb304ba.

### US-FIN-058 · Reparar 59 boletos órfãos + 3.372 fin_titulos com origem_id bug (Firebird)

> owner: — · priority: p1 · estimate: 8h · status: todo · type: story
> blocked_by: —
> parent_plan: migracao-firebird-boletos-contratos

**Implementado em:** _pendente_ — o comando que corrige os títulos existe e, por padrão, só simula: `Modules/Financeiro/Console/Commands/CorrigirLigacaoMensalidadeCommand.php` (2026-12-31). Nada foi gravado em produção.

**Iniciativa-plano perdida** recuperada pro backlog (triagem 2026-06-20 · run wf_1bfbefba).
labels: `plano-perdido`, `backlog-2026-06-20`

**Sinal (ADR 0105):** handoff 2026-06-08 — 59 boletos órfãos + 3.372 `fin_titulos` com `origem_id` incorreto (resíduo da migração Firebird).
**Dedup:** distinto de US-FIN-039 (vincular-baixas-sem-conta), US-FIN-040 (health-check) e US-FIN-042 (backfill cliente_descricao).

**Medido em produção em 2026-12-31, só leitura (empresa 1, a única com esses títulos):** 25.856 mensalidades importadas têm em `origem_id` a linha do arquivo da carga.
- 648 apontam para a própria fatura. Em 630 delas outro título, mais antigo, aponta para a mesma fatura, e a busca dos ouvintes pode achar o errado.
- 3.389 têm fatura própria e apontam para outra (243 em aberto). A prova está no número da fatura, `RB-{contrato}-{mês}-L{título}`, confirmada por cliente e vencimento.
- 21.819 não têm fatura (1.037 em aberto).
- Os números da carga passam do último id de fatura em 22.062 títulos: cada fatura nova da empresa pode cair em mais um.
- Efeito em cliente: nenhum. Não há baixa automática, cancelamento nem pendência em título importado.

**DoD:**
- [x] Comando `financeiro:corrigir-ligacao-mensalidade --business=N`: religa o título à própria fatura ou o solta; simula por padrão e, com `--apply`, desfaz tudo se a busca dos ouvintes ou a soma dos valores não bater. A `origem` segue `recurring`: virar `manual` somaria o título no resumo da empresa (`ContasDaEmpresa`). Teste: `CorrigirLigacaoMensalidadeContratoTest`.
- [ ] Simulação em produção aprovada pelo [W], depois `--apply`.
- [x] Boletos: as 1.311 cobranças de fatura da empresa 1 têm fatura existente e do mesmo cliente (2026-12-31). Nenhum órfão a reparar por essa ligação.
- [x] Multi-tenant Tier 0: filtro `business_id` (ADR 0093), com teste da empresa 99.

**Fonte:** memory/requisitos/_processo/BATCH-BACKLOG-34-2026-06-20.md (§Aprovação [W] 2026-06-20)

### US-FIN-059 · Observers Sells/Compras→Financeiro: try/catch + report() (nunca propagar) + idealmente Job afterCommit

> owner: — · priority: p1 · estimate: 3h · status: done · type: story · cycle: CYCLE-SAUDE
> blocked_by: —

**Implementado em:** `Modules/Financeiro/Observers/TransactionObserver.php` · `Modules/Financeiro/Observers/TransactionPaymentObserver.php` · `Modules/Financeiro/Tests/Feature/ObserverNaoDerrubaVendaContratoTest.php` (2026-11-05) — os dois observers rodam o trabalho num `DB::transaction` próprio (savepoint dentro da transação do core) e num try/catch com `report()`; a venda e o pagamento são gravados e o que o espelho gravou pela metade é desfeito. Acceptance 2 (Job `afterCommit`) não feito: mudaria o momento em que o título aparece para os testes e as telas que o leem logo depois da venda; fica o resíduo do deadlock do MySQL, que desfaz a transação inteira e não só o savepoint.

**Testado em:** `Modules/Financeiro/Tests/Feature/ObserverNaoDerrubaVendaContratoTest.php` (lane `PHP / Pest (Financeiro · MySQL)`).

**Origem:** auditoria de saúde/integridade 2026-06-21 (risco #5). Complementa `US-FIN-040` (health-check detecta gaps da bridge).

**Achado:** `TransactionObserver` e `TransactionPaymentObserver` chamam o `TituloAutoService` **síncrono, SEM try/catch** (grep confirmou zero). Uma exceção no espelho Financeiro (deadlock de numeração, constraint, contact malformado) propaga pro `App\Transaction::save()` e **estoura o commit do core UltimatePOS** — exatamente o BUG-2 que bloqueou pagamentos da Larissa. Só o caminho CashRegister tem o try/catch protetor. Financeiro é módulo OPCIONAL derrubando o fluxo de venda do core.

**Aceite:**
- Envolver as chamadas dos 2 Observers em try/catch que loga + `report()` e **nunca** propaga (espelhar o Listener do CashRegister).
- Idealmente mover a sincronização para Job em fila `afterCommit`.
- **Caveat antes de codar:** confirmar se o `save()` do core roda dentro de `DB::transaction` (se rodar, o rollback abrange o título e a severidade muda).

### US-FIN-060 · Reabilitar acesso OpenAI gpt-4o do BoletoOcrService (403 silencioso em prod)

> owner: — · priority: p1 · estimate: 2h · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — ação no dashboard/projeto OpenAI (não-código); o `BoletoOcrService` já existe, mas reabilitar o acesso ao gpt-4o Vision e validar com boleto real segue a fazer.

**Origem:** sweep de roadmap do mês 2026-06-21 (`memory/requisitos/_processo/BATCH-BACKLOG-34-2026-06-20.md:19`, batch #2 — passou o filtro ADR-0105 mas não foi materializado no #3090).

**Problema:** a chave/projeto OpenAI usada pelo `BoletoOcrService` não tem acesso ao modelo Vision (gpt-4o) → o OCR de boleto retorna **403 silencioso em prod**. Eliana usa o fluxo. A ação é no **dashboard OpenAI** (não-código), por isso escapou dos batches de PR.

**Acceptance:**
1. Confirmar que o 403 ainda ocorre em prod (smoke com 1 boleto real / Eliana) — pode ter sido resolvido fora do git.
2. Reabilitar acesso ao gpt-4o no dashboard/projeto OpenAI.
3. `BoletoOcrService::extract()` retorna JSON estruturado em prod, sem 403, validado com boleto real.

Refs: ROADMAP-SDD (sweep do mês) · handoff 2026-06-21-1250

### US-FIN-061 · Otimizar LCP das telas núcleo (Financeiro/Unificado + Sells) — verificar prod real + reduzir bundle JS

> owner: — · priority: p2 · estimate: 8h · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — task de perf não iniciada (gate L5 mede; otimização a fazer).

**Contexto:** O gate **L5 (perf budget Lighthouse)** — `lighthouserc.json` + `.github/workflows/visual-regression.yml`, ADR 0275 — mede LCP nas 2 telas núcleo autenticadas. Medianas observadas (desktop CI, Lighthouse 12.6.1, 3 runs estáveis): **Financeiro/Unificado 3448/3461/3469ms · Sells 3528/3543/3569ms** (faixa "needs improvement"; alvo "good" ≤2500ms). Teto armado anti-regressão = error@4000ms.

**⚠️ Nuance crítica — verificar ANTES de otimizar:** o gate mede via `php artisan serve` (servidor PHP dev, **sem gzip/brotli**). A maior "oportunidade" do Lighthouse é **"Enable text compression ~1,66s"** — mas é artefato do servidor de medição: em prod (FrankenPHP/Caddy no CT 100 + Hostinger) a compressão JÁ está ligada. Logo o LCP REAL de prod provavelmente é ~3,5 − 1,66 ≈ **~1,9s (já "good")**. "~162ms multiple redirects" também é só o auth-bridge do teste.

**Passo 0 (obrigatório):** medir o LCP real em produção/staging (com compressão) das 2 telas. Se já <2500ms, fechar como "prod OK — o L5 mede regressão relativa, não UX absoluta" e (opcional) registrar essa limitação do gate. Só investir em otimização se prod realmente >2500ms.

**Targets reais (transferíveis, valem independente do servidor):**
- Reduzir **unused JavaScript: ~503KB** não usado; **total da página ~2,5MB**. Code-splitting por rota (Inertia lazy pages / dynamic import) nas telas núcleo.
- Eliminar render-blocking (~200ms).
- LCP element atual = `<p class="text-sm text-foreground leading-relaxed max-w-3xl">` (texto) — confirmar e priorizar seu caminho de render.

**Acceptance:**
- [ ] LCP real de prod das 2 telas medido e documentado (não o número do dev server).
- [ ] Se prod >2500ms: bundle das telas núcleo reduzido (unused JS ↓, total ↓) e LCP <2500ms.
- [ ] Se prod já <2500ms: documentar + decidir se recalibra o teto do L5 (hoje 4000, dev-inflado).

**Refs:** ADR 0275 (gate L5); artifact `lighthouse-perf-budget` no workflow `visual-regression` (LHR detalhado com treemap/opportunities); `lighthouserc.json`. Afeta também Sells (Vendas) — causa compartilhada = bundle Inertia/Vite (`resources/js`).

### US-FIN-062 · Tela Impostos & obrigações (/financeiro/impostos) — estimativa a recolher + calendário [retro-US]

> owner: wagner · priority: p1 · estimate: — · status: done · type: story
> blocked_by: —

**Implementado em:** `resources/js/Pages/Financeiro/Impostos/Index.tsx` + `Modules/Financeiro/Http/Controllers/ImpostosController.php` · verificado@8a5e9b49c8 (2026-07-01)

**Testado em:** `Modules/Financeiro/Tests/Feature/ImpostosGuardTest.php` (5 GUARDs I1-I5)

**Retro-US (reconciliação código-sem-US, 2026-07-01):** tela F1 entregue no PACOTE-FINANCEIRO-F2 PR-2 e **aprovada [W] 2026-06-10**, mas nunca registrada no SPEC — o `charter-us-lint` (no-new-lie) expôs a tela como órfã quando o charter foi tocado pra declarar `related_prototype`. Esta US registra o entregue; não é escopo novo.

**Entregue (F1):** responder "quanto de imposto vou recolher e quando vence?" numa tela só — estimativa a recolher + calendário de obrigações. Persona: Eliana [E] (financeiro); secundária Larissa (dona). Origem: protótipo Cowork `TelaImpostos` (`prototipo-ui/cowork/Wagner/financeiro-telas-extras.jsx`); Censo Fiscal 2026-06-09 validou que "impostos a recolher + calendário" não existia em nenhum módulo.

**Aceite:** (retro — o que a tela entregue faz)
- [x] Tela `/financeiro/impostos` renderiza estimativa de impostos a recolher + calendário de obrigações (aprovado [W] 2026-06-10).
- [x] Multi-tenant Tier 0: dados scoped por `business_id` (ADR 0093).
- [x] Pest cobrindo a tela: `Modules/Financeiro/Tests/Feature/ImpostosGuardTest.php` (5 GUARDs I1-I5, existia desde a entrega) — anotação `@covers-us US-FIN-062` adicionada 2026-07-01.

**Refs:** charter `resources/js/Pages/Financeiro/Impostos/Index.charter.md` · ADR 0093 (Tier 0) · ADR 0094.

### US-FIN-063 · Tela Atualizar Cobrança de assinatura (/financeiro/assinatura/atualizar) [retro-US]

> owner: eliana · priority: p1 · estimate: — · status: done · type: story
> blocked_by: —

**Implementado em:** `resources/js/Pages/Financeiro/AssinaturaAtualizar.tsx` + `Modules/Financeiro/Http/Controllers/AssinaturaController.php` · verificado@8a5e9b49c8 (2026-07-01)

**Testado em:** `Modules/Financeiro/Tests/Feature/AssinaturaAtualizarGuardTest.php` (A1 render + A2 auth guard) + `Modules/Financeiro/Tests/Feature/AssinaturaPermissaoPatchContratoTest.php` (permissão, empresa e PATCH)

**Retro-US (reconciliação código-sem-US, 2026-07-01):** tela entregue (charter `draft` de 2026-05-31 aguardando [W] revisar Non-Goals/Anti-hooks) referenciando só a task MCP FIN-004 ("Atualizar cobrança ROTA LIVRE" — HITL pendente), que não é US de SPEC. O `charter-us-lint` expôs a órfã. Esta US registra o entregue; não é escopo novo.

**Entregue:** admin/operador altera com segurança **valor**, **ciclo** ou dados de cobrança de uma assinatura ativa. Pareia com o fluxo RecurringBilling (US-RB-043 models); o uso operacional em ROTA LIVRE segue gateado pela task FIN-004 (HITL Wagner).

**Aceite:** (retro — o que a tela entregue faz)
- [x] Tela `/financeiro/assinaturas/atualizar` (rota real; charter grafa singular — drift menor) permite alterar valor/ciclo/dados de cobrança de assinatura ativa.
- [x] Multi-tenant Tier 0: assinatura resolvida com scope `business_id` (ADR 0093).
- [x] Pest: `Modules/Financeiro/Tests/Feature/AssinaturaAtualizarGuardTest.php` (A1 render Inertia + A2 auth guard) `@covers-us US-FIN-063` — criado 2026-07-01.
- [ ] Charter promovido de `draft` a `live` ([W] revisa Non-Goals/Anti-hooks) — dívida herdada, não regressão.

**Refs:** charter `resources/js/Pages/Financeiro/AssinaturaAtualizar.charter.md` · ADR 0093 (Tier 0) · ADR UI-0013.

### US-FIN-064 · Redirect ContasReceber/ContasPagar → Unificado (deprecação)

> owner: — · priority: p2 · estimate: 4h · status: done · type: story
> blocked_by: —

**Implementado em:** `Modules/Financeiro/Routes/web.php` (redirects `contas-receber.index` e `contas-pagar.index` para a Unificada com a lente; telas removidas em 2026-12-10)

Follow-up das PRs #3712 (régua) + #3718 (deprecação charters). Decisão [W] 2026-07-03: as telas standalone /financeiro/contas-receber e /financeiro/contas-pagar são superadas pelo Unificado (lentes A receber/A pagar + FinBaixaSheet + emitirBoletoTitulo Banco Inter). Charters já em status: deprecated.

**Escopo (mudança de UX/rota — PR próprio com smoke, ADR 0271 subtração segura):**
- Redirect `GET /financeiro/contas-receber` → `/financeiro/unificado?lente=receber` (301/302).
- Redirect `GET /financeiro/contas-pagar` → `/financeiro/unificado?lente=pagar`.
- Ajustar `FinanceiroSubNav` (Modules/Financeiro/.../DataController + _shared/FinanceiroSubNav): remover/re-apontar as abas "Contas a Receber" / "Contas a Pagar" pro Unificado com a lente.
- Preservar os endpoints de ação legados enquanto houver link externo: `POST /contas-receber/{id}/boleto` e `POST /contas-pagar/{id}/pagar` já têm equivalentes no Unificado (emitirBoletoTitulo / baixar) — migrar ou manter alias curto.
- Quando o redirect landar: remover o trio (`.tsx`+`.charter`+`.casos`) das duas telas juntos (mantém G-1 consistente) + baixar o baseline casos-coverage.
- Atualizar os testes `test_contas_{receber,pagar}_legacy_*` (MultiTenantIsolationTest) pra asseverar o redirect 30x → /unificado.

**Cuidados Tier 0:** business_id scope intacto; smoke prod pós-deploy (R1); ROTA LIVRE biz=4 usa Unificado — validar que a lente deep-link funciona. NÃO tocar cálculo.

**Definition of Done:**
- [x] `GET /financeiro/contas-receber` redireciona para `/financeiro/unificado?lente=receber` e `GET /financeiro/contas-pagar` para `?lente=pagar` (`MultiTenantIsolationTest`)
- [x] A aba da Unificada fica travada pela permissão de quem só vê um lado (`UnificadoLentePermissaoContratoTest`)
- [x] O que só a Contas a Receber tinha (lembretes, bruto/retido/líquido) está na aba A receber antes do redirect (UC-FUNI-09/10)
- [x] Trio das duas telas removido; abas "Contas a Receber/Pagar" fora da barra e do topnav

### US-FIN-065 · Elevar tela Unificado/Novo a ≥70 (form unificado real de cobrança)

> owner: — · priority: p2 · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — US `todo`: `Unificado/Novo` segue stub picker; form unificado real nao construido.

Achado Onda 1 (re-grade telas stale). `Financeiro/Unificado/Novo` = **65 (Developing)**, é a única das 5 telas fracas no caminho de valor.

Gaps do scorecard (`memory/governance/scorecards/screens/financeiro-unificado-novo.yaml`):
- **Speed-to-task (alto):** hoje é stub picker (2 cards) que só redireciona pra contas-receber/pagar — entregar form unificado real (ref Bling: form único inline).
- **Pre-Flight (médio):** sem charter; usa `os-btn` cru, não `@/Components/ui`; sem estados loading/error.
- **Affordance (baixo):** cards `div role=button` com hover-cor crua → usar Card + Button DS.

DoD: nota ≥70 no re-grade + `screen-grades-ratchet` verde. ⚠️ Toca criação de cobrança (valor) → REGRA MESTRE se mexer em cálculo. Charter + gate visual antes de Editar a Page (R7).

### US-FIN-066 · Elevar tela AssinaturaAtualizar a ≥70 (PageHeader canon + preview de valor)

> owner: — · priority: p3 · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — US `todo`: `AssinaturaAtualizar` nao migrada pro PageHeader canon nem ganhou preview de valor.

Achado Onda 1 (re-grade telas stale). `Financeiro/AssinaturaAtualizar` = **64 (Developing)**.

Gaps (`financeiro-assinaturaatualizar.yaml`):
- **Pre-Flight (médio):** header usa `os-page-h/fin-page-h/fin-cowork/vendas-aplus` legacy em vez de `<PageHeader>`; sem charter (arquivo se declara "UI minimal HITL pending").
- **Discoverability (médio):** só um Select pra escolher assinatura; sem tabela das assinaturas ativas com estado visível.
- **Error-recovery (médio):** patch parcial sem confirmação/preview (biz=4 prod ROTA LIVRE); sem diff valor antigo→novo.

DoD: nota ≥70 + ratchet verde. ⚠️ Mexe em valor de assinatura → REGRA MESTRE (dupla confirmação + antes→depois) se tocar cálculo.

### US-FIN-067 · Elevar tela Advisor/Login a ≥70 (DS v4 roxo + @/ui + charter)

> owner: — · priority: p3 · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — US `todo`: `Advisor/Login` segue com input/os-btn crus, sem tokens v4 nem charter.

Achado Onda 1 (re-grade telas stale). `Financeiro/Advisor/Login` = **68 (Developing)**. Tela de login do portal contador (apoio, baixa urgência).

Gaps (`financeiro-advisor-login.yaml`):
- **Pre-Flight (médio):** `<input>` e `os-btn` crus (só Checkbox/Label do `@/ui`); cores slate/emerald/red hand-roll, zero token v4/roxo, sem charter.
- **Brand-confidence (médio):** gradiente slate genérico sem logo oimpresso roxo.
- **Error-recovery (médio):** sem "esqueci a senha", sem rate-limit hint.

DoD: nota ≥70 + ratchet verde. Backend-only na aparência (tela de auth) — charter + gate visual antes de Editar a Page.

### US-FIN-068 · BridgeExpenseToTitulosCommand filtra transactions.deleted_at — coluna inexistente em prod (SQLSTATE 42S22)

> owner: — · priority: p1 · estimate: 2h · status: done · type: story
> blocked_by: —

**Implementado em:** `Modules/Financeiro/Console/Commands/BridgeExpenseToTitulosCommand.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/BridgeExpenseToTitulosCommandTest.php` (`@covers-us US-FIN-068`, lane `financeiro-pest`) — saiu da quarentena neste PR, logo o veredito passa a vir da lane.

`BridgeExpenseToTitulosCommand.php:106` montava `DB::table('transactions as t')->whereNull('t.deleted_at')`. A coluna `transactions.deleted_at` NÃO EXISTE — medido em 3 fontes independentes (2026-08-05):

| Fonte | `transactions.deleted_at` |
|---|---|
| `database/schema/mysql-schema.sql` (bloco `CREATE TABLE transactions`, 161 colunas) | ausente |
| CT 100 `oimpresso_staging` (`Schema::hasColumn`) | `false` |
| **PRODUÇÃO Hostinger** (`Schema::hasColumn`) | `false` |

`App\Transaction` não usa o trait `SoftDeletes` e nenhuma migration cria a coluna. A query quebrava com `SQLSTATE[42S22] Unknown column 't.deleted_at' in 'WHERE'` em toda execução — **confirmado rodando o comando em produção** (`--dry`, leitura pura).

**Escopo do achado (varredura contada):** `git grep "t\.deleted_at"` devolveu 5 pontos; apenas ESTE era defeito. Os outros 4 usam alias para tabelas que TÊM soft delete (medido: `fin_titulos.deleted_at=true`, `mcp_tokens.deleted_at=true`) e estão CORRETOS: `FluxoRealizadoService.php:99`, `FinanceiroHealthCommand.php:307`, `ResyncFromCoreCommand.php:108` (`ft.` = fin_titulos), `Modules/Jana/.../HealthCheckCommand.php:1036` (`mcp_tokens`).

**Correção:** removido o `whereNull('t.deleted_at')`. NÃO foi adicionada a coluna — isso mudaria schema do core UltimatePOS e exigiria ADR.

**Evidência (CT 100, worktree limpo em `origin/main`):** `BridgeExpenseToTitulosCommandTest` saiu de `6 failed, 2 passed (2 assertions)` para **`8 passed (26 assertions)`**. As assertions subirem de 2→26 provam execução real, não verde por não-execução.

**Impacto medido em produção (Regra Mestre Tier 0 — valor):** o comando **não está agendado** (`schedule:list` em prod: 105 schedules, nenhum é este), logo o fix não dispara escrita automática. Quando rodado manualmente, passa a processar **11 despesas pendentes de bridge** em 5 businesses: biz=1 (6), biz=4 (2), biz=6 (1), biz=8 (1), biz=164 (1).

**Aceite:**
- [x] `whereNull('t.deleted_at')` removido de `BridgeExpenseToTitulosCommand.php:106`
- [x] `BridgeExpenseToTitulosCommandTest` deixa de emitir SQLSTATE 42S22
- [x] Teste sai da quarentena `.github/financeiro-pest-quarantine.list` (a lista encolhe 25 → 24)
- [ ] Rodado na lane `financeiro-pest` (CI) — o veredito final é da lane, não do CT 100

### US-FIN-069 · Baseline de pixel do DRE (#7767) não reproduz o render do CI — visual-regression vermelho em todo PR de escopo global

> owner: wagner · priority: p2 · estimate: 2h · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — US `todo`: a baseline `it_Financeiro_Dre_bate_com_a_baseline_de_pixel__núcleo_6_.snap` do #7767 segue divergindo do render do CI.

**Sintoma (medido 2026-09-23):** o step `Pixel-diff afetadas/núcleo-6` do `visual-regression` reprova `Financeiro/Dre` com **6,6251% > τ_alto 2%**, em PR que não toca Financeiro (#7780, run 35869233045, head `453f2d36d`). Todo PR que rodar o gate com escopo global cai nisso.

**Diagnóstico (medido, não deduzido):** baseline e render do CI decodificados com `scripts/tests/snap-diff.mjs` a partir do `financeiro-dre.html` do artefato `pixel-diff-views` — **29,65% dos pixels, Δmax=255** (conteúdo, não rasterização). A baseline commitada pelo **#7767** (FIN-1, `9282263e8`) foi fotografada em OUTRO ambiente:
- baseline: tenant **"Oimpresso Matriz"**, sidebar em inglês (Overview/Contacts/Products/Reports), **sem** banner;
- CI: tenant **"Tenant Visual Regression"**, sidebar em PT (Visão geral/Contatos/Vendas/Relatórios), **com** o banner *"Categorias não mapeadas hierarquicamente… DRE mostra valores zerados"*.

**Controles:** #7794, #7787 e #7765 aparecem verdes no gate, mas rodaram `SCOPE: none` — não executaram o DRE, não valem como controle. O `main` não teve run do `visual-regression` desde o #7767.

**Duas perguntas em aberto (decisão de quem fez o #7767 / [W]):**
1. O banner de categorias não mapeadas no tenant de teste é o comportamento esperado da tela, ou é defeito do seed do tenant de teste / da tela?
2. De onde a baseline do #7767 foi gerada (não foi o modo update do CI)?

**Não fazer:** regenerar a baseline só pra ficar verde — ADR 0409 (snapshot não decide sozinho) e §5 2026-09-21 (regeneração de baseline aposentada como conserto).

**Critério de pronto:** `Financeiro/Dre` passa no `Pixel-diff núcleo-6` numa run com escopo global, com a causa das duas perguntas acima respondida no PR que resolver. Obs.: em 2026-09-23 o `visual-regression` estava fora da lista de required — o dono dessa resposta é `governance/required-checks-baseline.json`; o vermelho aparece em todo PR afetado.

### US-FIN-070 · Custeio RKW e ponto de equilíbrio no fechamento do mês (UC-FLX-20) — **P2**

> owner: — · priority: p2 · estimate: 6h · status: doing · type: story
> blocked_by: —

**Implementado em:** _pendente_ — parcial (2026-10-20): o cálculo do fechamento existe só leitura em `Modules/Financeiro/Services/CusteioRkwService.php` (comando `financeiro:custeio-rkw` + `GET /financeiro/custeio-rkw`; aplicar o sugerido é `POST /financeiro/custeio-rkw/aplicar/{posto}`), com a classe fixa/variável em `fin_planos_conta.classe_custo` e as horas do PCP lidas pelo contrato `app/Contracts/Producao/HorasDosPostos.php`. Telas (2026-10-21): aba Custeio em `resources/js/Pages/Financeiro/Dre/_components/CusteioView.tsx`, classe fixa/variável editável em `resources/js/Pages/Financeiro/PlanoContas/Index.tsx` (`PATCH /financeiro/plano-contas/{id}/classe-custo`). Sem botão de aplicar em Postos: decisão [W] 2026-10-21 de guardar antes o custo-hora direto separado da parcela, porque o sugerido acumulava a parcela a cada aplicação. O direto fica em `pcp_postos.custo_hora_direto` (migration `Modules/Producao/Database/Migrations/2026_10_21_200000_add_custo_hora_direto_to_pcp_postos.php`) e o sugerido é direto + parcela (UC-PCCH-11); o botão volta em PR próprio. Centro de custo por setor (2026-10-21, decisão [W]: setor = `pcp_postos.setor`) em `CusteioRkwService::calcular()` (`setores`) e na aba Custeio. Casos UC-PCCH-03..08, 10 e 11 em `Modules/Producao/Resources/js/Pages/Producao/Postos/Index.casos.md`.

**Origem:** UC-FLX-20 da tela Fluxos (`app/Domain/Fsm/Modelos/CasosDoPrototipo.php:73`, estágio "Fechamento do mês", referências Holdprint e Zênite, porte média, marcado `sem`). Medido em 2026-10-20 — o que existe é só o **insumo**, não o processo:
- `Modules/Producao/Database/Migrations/2026_10_15_000001_create_pcp_fundo_tables.php:44` — `pcp_postos.custo_hora`, preenchido à mão em `Modules/Producao/Http/Controllers/PostosController.php:93`; `pcp_colaborador_custos.custo_hora` em `ColaboradorCustoController.php:26`.
- `Modules/Producao/Services/CustoRealService.php:12` — custo real da OS = horas × custo-hora + material + terceiros; usa o custo-hora copiado no apontamento (`ApontamentoService.php:63`), sem parcela de despesa fixa.
- `Modules/Financeiro/Database/Migrations/2026_04_24_140001_create_fin_planos_conta_table.php:24` — o plano de contas só distingue `natureza` débito/crédito; `dre_linha` (migration `2026_09_23_150000`) agrupa para o DRE. Não há marca de despesa fixa × variável.
- `git grep -iE "centro_custo|cost_center|ponto_equilibrio|rateio"` em `Modules/Financeiro` + `Modules/Producao` → zero ocorrências de código.

Falta: classificar conta como fixa/variável, cadastrar centro de custo (posto/setor), rodar o fechamento do mês que soma as despesas fixas pagas/competência e rateia por centro (base: horas apontadas), propor o custo-hora novo do posto e calcular o ponto de equilíbrio do mês.

**Aceite:**
- [ ] Conta do plano de contas aceita a classificação fixa/variável e o centro de custo; contas antigas ficam sem classificação até alguém marcar (sem backfill automático).
- [ ] Fechamento do mês (comando ou ação na tela, por `business_id`) rateia as despesas fixas do mês pelos centros de custo proporcional às horas apontadas e mostra antes→depois do custo-hora de cada posto; aplicar o novo custo-hora exige confirmação e não reescreve apontamentos já fechados.
- [ ] Ponto de equilíbrio do mês = despesas fixas ÷ margem de contribuição %, exibido no fechamento; sem margem positiva mostra aviso em vez de número.
- [ ] Multi-tenant: fechamento só lê `fin_titulos`/apontamentos do próprio `business_id`; fechamento de outro business → 404. Teste com dois tenants.
- [ ] Permissão: só quem tem `producao.desempenho.ver` (custo-hora) **e** acesso ao Financeiro roda/vê o fechamento; sem permissão → 403.

### US-FIN-071 · Régua de cobrança do título vencido D+1/D+5/D+15 (UC-FLX-29) — **P2**

> owner: — · priority: p2 · estimate: 6h · status: doing · type: story
> blocked_by: —

**Implementado em:** _pendente_ — parcial em 2026-10-20: o job diário da régua (ReguaCobrancaJob + comando financeiro:regua-cobranca, e-mail D+1/D+5/D+15, tarefa na última etapa, desligada por padrão) está no módulo; o WhatsApp entrou pela US-FIN-033 (UC-CRREG-12..16) e as etapas declaradas da régua de atraso (D-3/D+1/D+7, tarefa de ligar, caso do dono, cliente "não cobrar" de fora — UC-CRREG-17..21) em 2026-12-21; no mesmo dia a mensalidade da Recorrência passou a ter o lembrete de D-3 e o Pix/boleto da fatura na mensagem (UC-CRREG-22..24); falta o estado "em cobrança" no título e a tela de configuração com permissão. A âncora vira path quando a US fechar (ADR 0273 + doneness-lint: status aberto com âncora viva é conflito).

**Origem:** UC-FLX-29 da tela Fluxos (`app/Domain/Fsm/Modelos/CasosDoPrototipo.php:81`, transição "Vencido → Em cobrança", marcado `verificar`). Medido em 2026-10-20:
- `app/Console/Commands/AutoSendPaymentReminder.php:85-128` — só transações de venda, 1 envio, sem D+1/D+5/D+15; WhatsApp é TODO. Agendado em `app/Console/Kernel.php:39` só no ambiente live.
- `Modules/RecurringBilling/Http/Controllers/ConfiguracoesController.php:18,45-72` — +3/+7/+15 hardcoded, só exibição (`rb_dunning_rules` "para depois"). A régua de assinatura é US-RB-030/US-RB-031 (fatura recorrente que falha); esta US cobre o **título** vencido do Financeiro, qualquer origem.
- `Modules/Financeiro/Console/Commands/FinanceiroHealthCommand.php:181-218` — só detecta vencidos.
- Evento `CobrancaVencida` tem listener apenas no Superadmin (`Modules/Superadmin/Providers/SuperadminServiceProvider.php:158`); `app/Domain/Fsm/Modelos/CatalogoProcessos.php:104` marca `nao`.

**Aceite:**
- [ ] Título a receber vencido passa a "em cobrança" (estado no título, não só filtro de data) e sai dele ao ser quitado ou cancelado.
- [x] Job agendado diário sobre `fin_titulos` envia o lembrete em D+1, D+5 e D+15 (dias configuráveis por business, padrão 1/5/15), no máximo um envio por etapa — rodar duas vezes no mesmo dia não duplica. _(`ReguaCobrancaJob` + `financeiro:regua-cobranca` 09:00; idempotência pelo UNIQUE de `fin_titulo_lembretes`; dias em `business.common_settings['financeiro_regua_cobranca']`, régua **desligada por padrão** — UC-CRREG-01/02/05)_
- [ ] Envio por e-mail/WhatsApp respeita o opt-in LGPD (`Contact::canReceiveEmailNotification()` / `canReceiveWhatsappNotification()`): opt-out registra "não enviado" com motivo e não envia. _(e-mail — UC-CRREG-03; WhatsApp pelo contrato `AvisaClienteCobrancaWhatsapp`, opt-out conferido por quem implementa — UC-CRREG-12..16)_
- [x] Na etapa D+15 (ou a configurada como última) cria tarefa para o vendedor do título; sem vendedor, para o responsável financeiro do business. _(tarefa no follow-up do CRM pelo contrato `App\Contracts\Crm\AgendaDeTarefas` — sem o Crm ligado, sem tarefa, UC-CRREG-07; vendedor = comissionado da venda de origem, senão quem lançou; sem venda → dono do business — UC-CRREG-04)_
- [ ] Multi-tenant: job recebe `$businessId` no constructor e só toca títulos daquele business; regra/histórico de outro business → 404. Teste com dois tenants. _(job feito e testado com 98 × 99 — UC-CRREG-06; o 404 depende da tela de regra/histórico, follow-up)_
- [ ] Permissão: configurar a régua exige permissão do Financeiro (ex. `financeiro.contas_receber.*`); sem ela → 403.

### US-FIN-072 · ISS retido ajusta o título para o valor líquido na autorização da NFS-e (UC-FLX-30) — **P2**

> owner: — · priority: p2 · estimate: 6h · status: doing · type: story
> blocked_by: —

**Implementado em:** _pendente_ — parcial em 2026-10-20: a autorização da NFS-e lança a retenção (ISS retido + PIS/COFINS/CSLL) como **baixa** — pagamento `retencao` na venda, que o observer Sells→Financeiro vira baixa `meio_pagamento=retencao` no título (RetencaoNfseTituloService + observer da NfseEmissao, chave por business **desligada por padrão**); o cancelamento estorna; `nfse_emissoes.valor_iss_retido` passa a ser gravado; há a prévia `financeiro:iss-retido-ajuste --dry-run`. Falta IR/INSS, o "aplicar" nas notas já autorizadas (decisão [W]) e a tela com bruto/retenções/líquido. A âncora vira path quando a US fechar (ADR 0273 + doneness-lint).

**Origem:** UC-FLX-30 da tela Fluxos (`app/Domain/Fsm/Modelos/CasosDoPrototipo.php:82`, estágio "NFS-e Autorizada", marcado `verificar`). Medido em 2026-10-20:
- `Modules/NfeBrasil/Services/RetencoesNfseService.php:84` — calcula PIS/COFINS/CSLL retidos.
- `Modules/NFSe/Services/NfseEmissaoService.php:200-205` — grava `iss_retido` (só flag) + `valor_ret_*` em `nfse_emissoes`, com `transaction_id`.
- `app/Domain/Fsm/Modelos/CatalogoProcessos.php:94` — Financeiro não lê NFS-e.

Falta: listener na autorização que ache o título via `transaction_id` e o ajuste para o líquido; valor do ISS retido (hoje só flag); IR/INSS retidos; estorno no cancelamento; exibir bruto, retenções e líquido.

⚠️ **REGRA MESTRE — CÁLCULO DE VALOR** ([proibicoes.md](../../proibicoes.md)): esta US mexe em valor de título.

**Aceite:**
- [ ] NFS-e autorizada com retenção → **decisão [W] 2026-10-20 ("venda parcial não deveria existir"): a retenção entra como BAIXA, o título mantém o bruto** — a venda recebe um pagamento `retencao` de ISS + PIS + COFINS + CSLL + IR + INSS retidos e o título a baixa correspondente; cliente pagando o líquido deixa venda `paid` e título quitado. Aberto menor que o retido: a baixa vai só até o aberto (nunca saldo negativo) e a diferença fica como pendência registrada no título. _(substitui o desenho anterior "o título passa a cobrar bruto − retenções". Feito para ISS + PIS + COFINS + CSLL, sem movimento de caixa — UC-CRISS-02/03/04; **IR/INSS são follow-up**)_
- [ ] `nfse_emissoes` passa a guardar o **valor** do ISS retido (não só o flag) e de IR/INSS quando houver. _(ISS feito: coluna `valor_iss_retido`; IR/INSS follow-up)_
- [x] Cancelamento da NFS-e estorna o lançamento (baixa de estorno append-only, título volta ao bruto em aberto) e registra no histórico do título; reprocessar a mesma autorização não lança duas vezes. _(UC-CRISS-02/05)_
- [ ] Dupla confirmação do cálculo: o valor retido é provado por dois caminhos independentes (teste com números concretos + recálculo a partir de `nfse_emissoes`) e, para as vendas já existentes, um dry-run por business mostra a baixa que seria lançada em cada uma; só aplica após aprovação [W]. _(dois caminhos + dry-run feitos — UC-CRISS-02/07; o "aplicar" nas notas antigas espera [W])_
- [ ] Multi-tenant: listener só lança em venda/título do mesmo `business_id` da NFS-e; título/NFS-e de outro business → 404 e não é tocado. Teste com dois tenants. _(listener feito e testado com 98 × 99 — UC-CRISS-06; o 404 depende da tela do título, follow-up)_
- [ ] Tela do título mostra bruto, retenções e líquido para quem tem acesso ao Financeiro; sem permissão → 403.

### US-FIN-073 · Aberto do título de venda/compra parcial sobrevive à re-sincronização — **P1**

> owner: — · priority: p1 · estimate: 4h · status: done · type: bug
> blocked_by: —

**Implementado em:** `Modules/Financeiro/Services/TituloAutoService.php` (`sincronizarDeTransacao` + `abertoPorBaixas`), `Modules/Financeiro/Console/Commands/ResyncFromCoreCommand.php` (modo `--aberto`), `Modules/Financeiro/Tests/Feature/AbertoVendaParcialContratoTest.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/AbertoVendaParcialContratoTest.php`

**Origem:** achado no PR #9638 (US-FIN-072, ISS retido como baixa), que consertou só os títulos com retenção. Medido em 2026-10-20: `sincronizarDeTransacao` calculava o aberto de venda/compra como `$tx->total_remaining_amount ?? $tx->final_total`, e a coluna `transactions.total_remaining_amount` não existe (`BridgeExpenseToTitulosCommand.php:30`). O core grava o `payment_status` com `save()` depois de cada pagamento (`TransactionUtil::updatePaymentStatus`), o `TransactionObserver` re-sincroniza e o aberto volta ao bruto, com status "aberto" — os pagamentos já baixados no título somem do saldo. Venda paga no caixa continuar cancelando o título é o comportamento documentado e fica fora.

⚠️ **REGRA MESTRE — CÁLCULO DE VALOR** ([proibicoes.md](../../proibicoes.md)): esta US muda o valor em aberto de título.

**Aceite:**
- [x] Re-sincronização de título de venda/compra calcula o aberto como bruto − Σ baixas do próprio título (a mesma conta do `recalcularTitulo`, uma função só); venda de 1.000,00 com 400,00 pago fica 600,00 "parcial" (UC-CRAB-01), compra de 500,00 com 200,00 pago fica 300,00 (UC-CRAB-02). Provado por dois caminhos: soma das baixas e `final_total − Σ transaction_payments`.
- [x] Despesa (`expense`) mantém a regra da Fase 5.5 — fora deste conserto.
- [x] `financeiro:resync-from-core --business=N --aberto` lista, sem gravar, os títulos de venda/compra parcial com aberto atual → aberto correto, o aberto pelo core ao lado e o aviso "baixas ≠ core" onde os dois discordam; `--aberto --apply` é recusado (UC-CRAB-03). Escopo de um business (UC-CRAB-04).

**Fora desta US:** nenhum título existente muda no deploy — o fix vale nas próximas re-sincronizações. Corrigir os já gravados é decisão [W] depois de ver o `--aberto` rodado em produção, por business.


### US-FIN-074 · Extrato automático via Pluggy (Open Finance) entra na conciliação — **P0**

> owner: — · priority: p2 · estimate: 10h · status: done · type: story
> blocked_by: —

**Implementado em:** `Modules/Financeiro/Console/Commands/PluggySyncCommand.php` (`financeiro:pluggy-sync`), `Modules/Financeiro/Services/Integrations/PluggyBankSyncService.php` (`tipoCanonico`), `Modules/Financeiro/Services/Integrations/PluggyClient.php` (`listTransactions` paginado), `Modules/Financeiro/Tests/Feature/PluggySyncContratoTest.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/PluggySyncContratoTest.php`

**Origem:** lacuna P0 "Extrato bancário automático" do levantamento de concorrência de 2026-10-25. O cliente e o serviço do Pluggy existiam com `PLUGGY_ENABLED=false` e **nenhum invocador** (sem comando, job, rota ou tela). Medido em 2026-10-26 no `main`: o serviço gravava `tipo = 'credito'|'debito'` numa coluna `char(1)` que o sync Inter e a Conciliação (`ConciliacaoController::normalizeApi`) tratam como `C`/`D`; com `strict=false` o MySQL trunca para `c`/`d` e o débito chegaria à Conciliação com valor **positivo**. O `listTransactions` lia só a 1ª página de 200.

⚠️ **REGRA MESTRE — VALOR** ([proibicoes.md](../../proibicoes.md)): o sinal do lançamento do extrato é valor exibido e conciliado.

**Aceite:**

_PR 1 — sync:_
- [x] Lançamento Pluggy grava `tipo` `C`/`D`; o campo `type` (`CREDIT`/`DEBIT`) do Pluggy vale sobre o sinal do `amount` (UC-FCC-17). Provado por dois caminhos: a linha gravada e o valor com sinal que a Conciliação monta para ela.
- [x] `listTransactions` percorre todas as páginas; corte acima de 50 páginas é logado (UC-FCC-17).
- [x] `financeiro:pluggy-sync` sincroniza as contas com `metadata.pluggy.account_id`, cada uma no próprio business, idempotente; com a flag desligada não chama a API (UC-FCC-18). Agendado 07:15 só com `PLUGGY_ENABLED=true`.

**Decisão [W] 2026-10-26 — extrato pelo banco direto, sem agregador.** O Pluggy **não** é o caminho escolhido: nada de webhook, tela de vínculo nem contratação. O extrato automático segue pelas APIs dos próprios bancos, começando pelo Inter, que já existe (`SyncBankStatementsJob`, US-RB-045/046). O que este PR deixa (sinal do débito, paginação, comando atrás de `PLUGGY_ENABLED`, que segue **desligada**) fica como base inerte; o `tipoCanonico` vale para qualquer origem que grave em `fin_extrato_lancamentos`.

**Fechada nesta forma:** os itens de webhook e tela de vínculo saem do escopo por decisão [W].

### US-FIN-080 · Conciliação automática por regras — **P1**

> owner: — · priority: p1 · estimate: 12h · status: doing · type: story
> blocked_by: —

**Implementado em:** _pendente_ — tela de regras no PR 2. Motor e flag já no código: `Modules/Financeiro/Services/Conciliacao/RegrasConciliacaoService.php` (`aplicar`), `Modules/Financeiro/Models/ConciliacaoRegra.php` (`atende`), `Modules/Financeiro/Http/Controllers/ConciliacaoController.php` (`sugerirMatches`, `aplicarRegras`, `reabrir`), `Modules/Financeiro/Database/Migrations/2026_10_27_120000_create_fin_conciliacao_regras_table.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/ConciliacaoRegrasContratoTest.php`

**Origem:** lacuna P1 do levantamento de concorrência de 2026-10-25. A Conciliação só sugeria pelo valor e pela data (±3 dias); toda linha precisava de um clique, mesmo a mensalidade que entra todo mês com a mesma descrição.

**Como funciona:** o usuário cadastra regras ("descrição contém X, entrada ou saída, faixa de valor, conta → título do cliente / plano de contas / categoria Y"). O motor roda antes do casamento por valor e data, nas duas origens (OFX e API); a primeira regra, por prioridade, que deixa **um só** título aberto de mesmo valor (parcial: o valor em aberto) dentro da janela casa a linha. Zero ou dois+ candidatos: a regra não decide e a linha segue o caminho de sempre. Ação `sugerir` deixa para confirmar; `conciliar` já confirma. Casar só grava o vínculo (`titulo_id` + `regra_id`) — não baixa nem altera o título.

**Aceite:**

_PR 1 — motor + flag:_
- [x] Regra com alvo cliente casa a linha com o único título dele e o título fica igual (valor, aberto, status, nenhuma baixa) — prova por dois caminhos (UC-FCC-19).
- [x] Dois títulos possíveis: a regra não decide; ação `sugerir` deixa a linha sugerida; reabrir limpa a regra (UC-FCC-20).
- [x] Desligado por padrão (`FINANCEIRO_CONCILIACAO_REGRAS_ENABLED=false`): nenhuma regra roda (UC-FCC-21).
- [x] Regra e título de outro business nunca casam a linha (UC-FCC-22, `[T0]`).
- [x] `POST /financeiro/conciliacao/aplicar-regras` roda o motor sem upload (o extrato da API chega pelo sync).

_PR 2 — tela:_
- [ ] Cadastro de regras (criar, editar, desligar) e botão "Aplicar regras" na Conciliação, com a regra que casou visível na linha.

### US-FIN-090 · Cobrança emitida vencida há mais de 5 dias conta como vencida na tela — **P1**

> owner: — · priority: p1 · estimate: 2h · type: story
> blocked_by: —

**Implementado em:** `Modules/PaymentGateway/Repositories/CobrancaQuery.php` (`vencidas`, `abertas`, `shape`) · `Modules/Financeiro/Http/Controllers/CobrancaController.php`

**Testado em:** `Modules/PaymentGateway/Tests/Feature/CobrancaVencidaPorDataContratoTest.php` (UC-COB-11)

**Origem:** smoke em produção depois do #12162 (2026-12-09). Corrigido o status vazio, 1.968 cobranças importadas ficaram `emitida`, várias vencidas há meses, e o funil e o KPI "Vencido" só contavam as que o banco marcou. Decisão [W]: "Sim, calcular".

⚠️ **REGRA MESTRE — VALOR** ([proibicoes.md](../../proibicoes.md)): muda os totais exibidos de "Vencido" e "Em aberto"; nenhum valor gravado muda.

**Aceite:**
- [x] Emitida com vencimento há mais de 5 dias conta como vencida no KPI "Vencido", no funil "Vencidos há mais de 5 dias", no status da lista e no filtro Vencidas; sai de "Em aberto" (UC-COB-11).
- [x] Até 5 dias de atraso segue em "Cobrança ativa" e em "Em aberto" (UC-COB-11, borda de 5 dias exatos).
- [x] Só leitura: o status gravado não muda (UC-COB-11).
- [x] Tier 0: cobrança de outra empresa não entra (UC-COB-11, 98 × 99).

### US-FIN-091 · Ao emitir a nota, o boleto vai junto (DANFE + XML + boleto anexados) — **P1**

> owner: — · priority: p1 · estimate: 12h · type: story
> blocked_by: —

**Implementado em:** _pendente_

**Origem:** pedido [W] 2026-12-11, *"Na venda, PDV, faturamento, emissão de notas vai mandar o PDF junto. Crie os casos de uso de como deveria ser e confira"*, depois do botão de 2ª via (UC-COB-12 #12237, UC-FBT-16 #12239). A conferência abaixo foi feita no `main` de 2026-12-11, só leitura.

**Conferência — como está hoje (verificado no código):**

| Momento | Boleto nasce sozinho? | O que vai ao cliente | PDF do boleto junto? |
|---|---|---|---|
| Venda finalizada (Sells) | Não — só pelo botão do drawer (`POST /sells/{id}/emitir-cobranca`) | aviso `new_sale` (e-mail/SMS/WhatsApp pelo modelo de notificação); o WhatsApp pela API chama `NotificadorClienteWhatsapp::notificar` **sem anexo** (`app/Utils/NotificationUtil.php`, `enviarWhatsappPelaApi`) | **Não** |
| PDV | Não | o mesmo aviso `new_sale`; o recibo 80mm só escreve "Boleto" como forma | **Não** |
| Faturar (ação FSM) | Não | nada — a ação só muda a etapa (`app/Domain/Fsm/Modelos/CatalogoProcessos.php`, "Faturar") | **Não** |
| NF-e autorizada | Não | e-mail com DANFE + XML (`DanfeNotaFiscalMail::attachments`, ligado por padrão); WhatsApp do DANFE por link, flag desligada | **Não** — os listeners da nota não leem `cobrancas` |
| NFC-e | Não | e-mail do DANFE, desligado por padrão | **Não** |
| NFS-e emitida | Não | nada ("Não envia ao tomador", `CatalogoProcessos.php` › nfse) | **Não** |
| Régua de cobrança (09:00) | — | e-mail com Pix, linha digitável e **link** `Boleto: <url>` (`MeioDePagarDoTitulo::paragrafo`) | só link; boleto **CNAB fica sem link** (o PDF dele está em `payload_gateway.boleto_pdf_path`, que não é lido) |

Também conferido: o comentário do `NotificadorClienteWhatsapp` promete "anexos (boleto, DANFE, Pix)", mas nenhum chamador passa boleto; o `SendBoletoEmailJob` citado em US-RB-ESC2 e na US 003 do RecurringBilling (`RecurringBilling/SPEC.md:782`) não existe em PHP nenhum; o evento `CobrancaEmitida` não é disparado pelos caminhos de venda nem de título; os e-mails do DANFE e do `new_sale` não checam o opt-out LGPD (a régua e o WhatsApp checam).

**Decisões [W] 2026-12-11 (respostas ao levantamento):**
- **D1 · Sempre que a nota é enviada e a forma é boleto, o boleto vai junto — sem configuração.** [W], na sequência: *"sempre que envia a nota e for boleto vai junto"* (supera a ideia inicial de uma opção por empresa). O envio acontece quando a nota é **autorizada** (e em todo reenvio da nota), não quando a venda é salva. Se o boleto ainda não existe, ele nasce nesse momento.
- **D2 · Anexo.** O PDF do boleto vai **anexado**, não como link.
- **D3 · DANFE + XML + boleto anexados, sem link que expira.** O arquivo vai na mensagem; nada depende de um link com prazo. O boleto CNAB vai anexado a partir do arquivo salvo da empresa.
- **D4 · Proposta (orçamento) não leva nota, XML nem boleto.** Orçamento não é documento fiscal; a nota e o boleto só existem depois da venda.

**Como é no Brasil (pesquisa 2026-12-11):**
- O XML **tem de ir ao destinatário** logo depois da autorização: o emitente deve *"encaminhar ou disponibilizar download do arquivo da NF-e e seu respectivo Protocolo de Autorização ao destinatário"* (Ajuste SINIEF 07/2005, cláusula sétima, § 7º; em SP, Portaria CAT 162/2008, art. 13, § 6º). A forma (e-mail, download) é combinada entre as partes.
- Mandar o boleto **no mesmo e-mail** da nota é prática de mercado, ligada por configuração: Omie (no cliente, "gerar boleto ao emitir a NF-e" + enviar boleto junto com DANFE e XML), CIGAM (parâmetro "XML + NF + BOLETO"), Senior (eDocs, "enviar arquivos adicionais/boleto em anexo") e Alterdata NFeasy (escolha dos anexos, envio automático após a autorização).
- Orçamento/proposta não é documento fiscal: o fluxo é orçamento aprovado → pedido → nota → cobrança.

**Decisão [W] 2026-12-11 sobre o opt-out:**
- **D5 · O e-mail da nota vai sempre.** [W]: *"Sim, vai sempre"*. O XML é obrigação legal de entrega (Ajuste SINIEF 07/2005, cl. 7ª § 7º), não aviso: o e-mail da nota, com o boleto junto, vai ao e-mail de NF-e do cadastro **mesmo para quem recusou avisos**. O opt-out continua valendo para aviso de venda e régua de cobrança.

**Casos de uso — como deveria ser:**
- [ ] **CU-BJ-01 · Regra fixa, sem opção** — Não existe configuração para ligar ou desligar: venda (ou parcela) com forma **boleto** ⇒ todo envio da nota leva o boleto. Forma Pix, cartão, dinheiro ou à vista ⇒ a nota vai sem boleto. O **e-mail de NF-e** do cadastro do cliente define para onde a nota vai.
- [ ] **CU-BJ-02 · NF-e autorizada leva tudo anexado** — Dado uma venda com forma boleto e boleto em aberto · Quando a NF-e é autorizada · Então o cliente recebe **um e-mail** com três anexos — `DANFE.pdf`, `<chave>.xml` e o PDF de cada boleto em aberto da venda — e no corpo o número da nota, o valor e a linha digitável de cada boleto. *Hoje: só DANFE + XML.*
- [ ] **CU-BJ-03 · Venda no boleto ainda sem boleto** — Dado uma venda com forma boleto em 3 parcelas, sem boleto emitido · Quando a nota é autorizada · Então nascem os 3 boletos (um por parcela, no vencimento da parcela, na conta de boleto da empresa) e vão anexados no mesmo e-mail. Se a empresa não tem conta de boleto ou o banco recusa, a nota vai mesmo assim (DANFE + XML — a entrega do XML é obrigação) e o histórico da venda e o painel da nota mostram "nota enviada sem boleto: <motivo>", com "Reenviar nota e boleto" depois de resolver. Venda à vista, Pix ou cartão nunca gera boleto. *Hoje: o boleto só nasce no botão.*
- [x] **CU-BJ-04 · NFS-e** — Dado uma NFS-e emitida de uma venda com forma boleto · Quando é autorizada · Então o tomador recebe o PDF da NFS-e, o XML e o boleto anexados. *Implementado (2026-12-18):* o observer `NfseEmissaoEnvioObserver` despacha `EnviarNfseAoTomadorJob` na transição para `emitida`, para qualquer origem (venda, fatura da Recorrência, emissão manual). O tomador é o contato da venda (`transaction_id`) ou da fatura cuja `metadata.nfse_idempotency` é a `idempotency_key` da nota; o destino é o e-mail de NF-e do cadastro (`email_nfe`, senão `email`). Os boletos em aberto vêm de `BoletosDaVendaParaAnexo` (`daVenda`/`daFatura`, o mesmo resolvedor do CU-BJ-02). Vai mesmo com opt-out (D5); a falha de envio fica no `activity_log` (`nfse.envio`) e não mexe na nota. A chave `nfse.email_ao_tomador` nasce desligada: ligar é decisão [W]. Âncora: `Modules/NFSe/Jobs/EnviarNfseAoTomadorJob.php` · `Modules/NFSe/Observers/NfseEmissaoEnvioObserver.php` · teste `Modules/NFSe/Tests/Feature/NfseEnviadaAoTomadorTest.php` (UC-FNFSE-20).
- [ ] **CU-BJ-05 · Boleto CNAB anexado** — Dado um boleto do BB/CNAB, cujo PDF está salvo na pasta da empresa · Quando a nota é enviada · Então o PDF vai como anexo, lido do arquivo da própria empresa. *Hoje: o CNAB nem link tem.*
- [ ] **CU-BJ-06 · Nada expira** — Nenhum documento da nota ou do boleto vai como link com prazo: o cliente abre o anexo daqui a um ano e ele está lá. O WhatsApp só entra nesta US quando mandar **arquivo** (documento) de verdade (US-WA-032); até lá, o canal da nota com boleto é o e-mail. *Hoje: o DANFE por WhatsApp é um link de 7 dias.*
- [ ] **CU-BJ-07 · Proposta não leva nada fiscal** — Dado uma proposta/orçamento enviada ao cliente · Quando ela sai · Então não vai nota, XML nem boleto: só a proposta. *Hoje: confere — o envio manual (`NotificationController@send`) só pode anexar o PDF da própria proposta/venda (`attach_pdf`), nunca nota, XML ou boleto.*
- [ ] **CU-BJ-08 · PDV** — Dado uma venda no PDV com forma boleto · Quando é finalizada · Então o operador imprime o boleto junto do cupom, e o e-mail segue a regra da nota (CU-BJ-02). *Hoje: o recibo só escreve "Boleto".*
- [ ] **CU-BJ-09 · Faturar não envia sozinho** — A ação Faturar continua só mudando a etapa; quem dispara o envio é a **autorização da nota**. Faturar com emissão da nota no mesmo ato cai no CU-BJ-02.
- [ ] **CU-BJ-10 · Uma vez só e reenviar** — O envio automático acontece uma vez por nota autorizada; todo reenvio da nota também leva o boleto (D1). O reenvio é manual, por **"Reenviar nota e boleto"** no painel da nota e no drawer do título, ao lado do "PDF / 2ª via" (UC-COB-12, UC-FBT-16).
- [ ] **CU-BJ-11 · Boleto sem PDF** — Dado um boleto registrado sem PDF · Quando a nota é enviada · Então vão DANFE + XML, a linha digitável no corpo, e o histórico registra "boleto enviado sem PDF". Nunca vai e-mail sem a nota.
- [ ] **CU-BJ-12 · Tier 0** — Só anexa boleto e nota da empresa da venda (`business_id`); o arquivo CNAB só sai da pasta `biz-{id}` da própria empresa (98 × 99). O e-mail da nota ignora o opt-out de avisos (D5); aviso de venda e régua continuam respeitando.

- [x] **CU-BJ-13 · Recorrência: nota só se o plano estiver marcado** — A recorrência **não cria venda**: cada ciclo é uma **fatura** (`rb_invoices`). [W] 2026-12-11: *"se tiver marcado o envio de nota deveria tirar a nota e enviar"*. Dado a emissão automática ligada · Quando a fatura é paga · Então o campo **Nota fiscal** do plano decide: NF-e → emite a nota da fatura e manda DANFE + XML ao e-mail do cliente da fatura; "Sem nota" → nada; NFS-e → nenhuma NF-e de produto. Fatura avulsa segue emitindo. *Implementado:* `EmitirNFeAoReceberPagamento` (#12244) · teste `RecorrenciaNotaDoPlanoTest` (UC-FNFE-82). Como a nota sai **depois** do pagamento, a fatura recorrente não leva boleto junto (já está pago). *Backlog:* plano NFS-e fora do módulo Associações não tem quem emita a nota.

**Relaciona:** US-FIN-010 (gerar e mandar o boleto), US-FIN-016 (boleto automático ao criar título — bloqueada), US-FIN-033 (régua; WhatsApp pendente), US-WA-032/319/320/321 (WhatsApp de mídia, venda e DANFE), US-RB-ESC2 e a US 003 do RecurringBilling (`RecurringBilling/SPEC.md:782`) (citam `SendBoletoEmailJob`, que não existe).

**Fontes da pesquisa:** [Consulta SEFAZ-SP nº 3/2013](https://www.legisweb.com.br/legislacao/?id=469100) · [Inventti — XML ao destinatário](https://inventti.com.br/nf-e-ao-destinatario) · [Omie — boleto junto com a NF-e](https://ajuda.omie.com.br/pt-BR/articles/498839-como-envio-os-boletos-automaticamente-para-o-cliente-vendas-e-nf-e) · [CIGAM — XML + NF + BOLETO](https://www.cigam.com.br/wiki/index.php/Como_Enviar_o_DANFE_em_formato_PDF_para_o_e-mail_do_cliente%3F) · [Senior — boleto em anexo](https://documentacao.senior.com.br/documentoseletronicos/5.8.16/html_ajuda/documentacaoprocesso/envio-boleto.htm) · [Alterdata NFeasy — envio automático](https://ajuda.alterdata.com.br/nfeasybase/nf-easy/como-configurar-o-envio-automatico-de-e-mail-da-nf-e).

**Fora desta US:** boleto da mensalidade (RecurringBilling); envio de arquivo pelo WhatsApp em si (US-WA-032).

### US-FIN-092 · Título de venda importado do sistema antigo aponta para a venda errada — **P1**

> owner: — · priority: p1 · status: done · type: bug

**Implementado em:** `Modules/Financeiro/Console/Commands/SoltarTituloImportadoCommand.php` · `Modules/Financeiro/Services/CobrancaDasVendas.php` (a gaveta da nota e a folha da OS ignoram título importado)

**Testado em:** `Modules/Financeiro/Tests/Feature/SoltarTituloImportadoContratoTest.php`

**Sinal (ADR 0105):** smoke de produção de 2026-12-23 em `/fiscal/nfe`, empresa WR2: 2 das 4 notas com cobrança mostravam o título de outro cliente, uma delas com a venda já paga.

**Causa:** na importação de 2026-06-07 (handoff `2026-06-07-0220-migracao-financeira-wr2-completa-fix-kpi-juros.md`, etapa 5) os títulos entraram com `origem = 'venda'`, mas o `origem_id` recebeu a **linha do arquivo** (`raw_csv_line`), para não bater no `uk_titulo_origem`. Quando esse número coincide com o id de uma venda, a busca por `origem` + `origem_id` acha o título errado. O importado se reconhece pelo `legacy_id` preenchido.

**Dedup:** não é a US-FIN-058, que trata de títulos `origem = 'recurring'` com o id da assinatura.

**Outros leitores da mesma ligação, por conferir** (leitura de código, sem caso confirmado em produção):
- gravam: `TituloAutoService`, `DevolucaoVendaTituloService`, `RetencaoNfseTituloService` (Financeiro) · `CancelarCobrancasDaVendaJob`, `LancarPagamentoDaCobrancaNaVenda` (PaymentGateway) · `VendaDoAcerto` (Devolução);
- leem: `BoletosDaVendaParaAnexo` (boleto anexado ao e-mail da nota) · `PagamentoDaVendaPeloFinanceiro`, `RecebimentoDaVenda`, `SituacaoPagamentoVenda`, `ComissaoPorCliente` (Vendas) · `Api/App/FinanceiroController`.

**Aceite:**
- [x] A gaveta da nota e a folha da OS não mostram título importado (UC-FNFE-97).
- [x] Contagem, por empresa, medida em produção em 2026-12-31, só leitura: empresa 1, 109 títulos (24 de venda e 85 de despesa); empresa 164, 1 título do mesmo cliente da venda, que fica para conferir à mão; empresa 199, nenhum. Não há colisão nova pela frente: o maior número da carga já ficou abaixo do próximo id de venda.
- [x] Decisão [W] 2026-12-31: tirar a ligação falsa dos dados, com simulação antes. Só o `origem_id` fica nulo; a `origem` não muda, porque como `manual` o título em aberto entraria nos totais do painel do dono (`ContasDaEmpresa`).
- [x] Comando `financeiro:soltar-titulo-importado --business=N`: simula por padrão; com `--apply` grava, guarda a ligação antiga em `metadata.ligacao_desfeita` e desfaz tudo se a regra das telas não der o mesmo da simulação. Pega também a despesa importada: a regra das telas soma títulos de qualquer origem com o número da venda, e uma conta a pagar antiga aparecia como recebimento. Título do mesmo cliente da venda, ou com baixa de um pagamento dela, fica de fora para conferir à mão. Teste: `SoltarTituloImportadoContratoTest`.
- [x] Simulação em produção aprovada pelo [W] em 2026-12-31.
- [x] `--apply` na empresa 1 em 2026-12-31: 109 títulos, os mesmos números da simulação. Antes e depois, só a ligação mudou: quantidade, valor, saldo e situação dos títulos, baixas e vendas ficaram iguais, e as empresas 164 e 199 também. Rodar de novo diz que não há título ligado. OS00123 conferida na tela de produção.
- [x] A situação gravada (`payment_status`) diferente dos pagamentos: o comando lista e não altera. Na empresa 1 não havia nenhuma.
- [x] Multi-tenant Tier 0: `business_id` explícito (ADR 0093), com teste de outra empresa.

### US-FIN-095 · Recorrência uma vez por ciclo, conta da própria empresa e mês certo no dia 31 — **P0**

> owner: — · priority: p0 · status: done · type: bug

**Implementado em:** `app/Console/Commands/RecurringInvoice.php` · `app/Console/Commands/RecurringExpense.php` · `app/Account.php` (`exigirDaEmpresa`) · `app/Http/Controllers/AccountController.php` · `app/Http/Controllers/TransactionPaymentController.php` · `app/Utils/TransactionUtil.php` · `Modules/Financeiro/Services/DreService.php` · `Modules/Financeiro/Http/Controllers/UnificadoController.php` · `Modules/Financeiro/Http/Controllers/ConciliacaoController.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/RecorrenciaContaEMesContratoTest.php`

**Origem:** avaliação do Financeiro de 2026-12-24, pedida por [W].

⚠️ **REGRA MESTRE — VALOR** ([proibicoes.md](../../proibicoes.md)): nenhum valor gravado muda. Vendas e despesas recorrentes que já nasceram a mais pedem levantamento à parte.

**Aceite:**
- [x] Venda recorrente mensal de 100,00 feita em 10/01 gera a próxima em 10/02, e não em 11, 12 e 13/01. O mesmo para a anual e para a despesa fixa.
- [x] Transferência, depósito, recebimento, pagamento pela ficha do contato e extrato importado só aceitam conta da empresa da sessão (98 × 99).
- [x] Novembro escolhido num dia 31 mostra novembro na DRE, no balancete e em "mês anterior".

### US-FIN-096 · Receber e pagar uma vez só, na origem ou no Financeiro — **P0**

> owner: — · priority: p0 · status: done · type: bug

**Implementado em:** `app/Http/Controllers/TransactionPaymentController.php` · `app/Services/Sells/PagamentoDaVendaPeloFinanceiro.php` · `app/Services/Sells/ComissaoPorCliente.php` · `app/Services/Sells/RecebidoPeloFinanceiro.php` · `app/Support/EnvioUnico.php` · `app/Utils/TransactionUtil.php` · `app/Utils/CashRegisterUtil.php` · `app/Http/Controllers/CashRegisterController.php` · `app/Console/Commands/RecurringExpense.php` · `Modules/Financeiro/Services/TituloAutoService.php` · `Modules/Financeiro/Services/AgrupamentoDeTitulos.php` · `Modules/Financeiro/Services/RateioService.php` · `Modules/Financeiro/Http/Controllers/UnificadoController.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/ReceberNaOrigemContratoTest.php` · `Modules/Financeiro/Tests/Feature/CompraEDespesaPagasNoFinanceiroContratoTest.php` · `Modules/Financeiro/Tests/Feature/AgrupamentoEParcelasNaOrigemContratoTest.php` · `Modules/Financeiro/Tests/Feature/FichaDoContatoNoFinanceiroContratoTest.php` · `Modules/Financeiro/Tests/Feature/ComissaoSobreORecebidoContratoTest.php` · `Modules/Financeiro/Tests/Feature/TituloAjustesDaListaContratoTest.php` · `Modules/Financeiro/Tests/Feature/CaixaLimiteEDespesaFixaContratoTest.php`

⚠️ **REGRA MESTRE — VALOR** ([proibicoes.md](../../proibicoes.md)): nenhum valor gravado muda e nenhuma rotina reprocessa o passado. Muda a conta feita daqui para a frente:

| Situação (exemplo de 100,00, salvo indicação) | Antes | Depois |
|---|---|---|
| Venda, compra ou despesa, pagamento de 1.000,00, 0,00 ou −50,00 | gravava | recusado, com o valor que falta |
| Mesma tela enviada duas vezes, 60,00 | 120,00 recebidos | 60,00 |
| Um sinal de 100,00 em duas vendas ao mesmo tempo | duas pagas | uma paga |
| Compra paga no Financeiro e aberta em Compras | paga de novo, 200,00 | paga nas duas telas, 100,00 |
| Despesa de 300,00 com 100,00 pagos | 300,00 a pagar | 200,00 a pagar |
| Pagar 40,00 pela ficha do contato | título segue em 100,00 | título em 60,00 |
| Vendas agrupadas | contavam como pagas | pagas quando a parcela do grupo é recebida |
| Título de 100,00 com 40,00 baixados e mais 30,00 em partes | os 40,00 contavam duas vezes | 30,00 em aberto |

**Aceite:**
- [x] O servidor recusa valor zero, negativo ou acima do que falta, e o envio repetido.
- [x] Compra e despesa pagas no Financeiro ficam pagas na origem; em parte dos dois lados, a soma fecha.
- [x] Agrupar não é receber, nem libera comissão; desfazer devolve as contas.
- [x] A permissão de receber, corrigir e apagar pagamento é a do tipo da conta.
- [x] Um caixa aberto por pessoa, só para quem vende.
- [x] A despesa fixa nasce uma vez por ciclo, às 23h35, só nas empresas de `FIN_DESPESA_FIXA_BIZ` (vazio = nenhuma).
- [x] `financeiro:recorrencias-repetidas` conta, só lendo, as recorrentes que nasceram antes da hora até a US-FIN-095.
- [x] Multi-tenant Tier 0: 98 não mexe em conta, título nem comissão da 99.

### US-FIN-097 · Cobrança paga baixa a conta certa pelo valor certo, e a mensalidade volta ao dia do cliente — **P0**

> owner: — · priority: p0 · status: done · type: bug

**Implementado em:** `Modules/Financeiro/Listeners/OnCobrancaPagaCreateFinanceiroTitulo.php` · `Modules/Financeiro/Services/ResolverPagamentoSemDestino.php` · `Modules/PaymentGateway/Listeners/LancarPagamentoDaCobrancaNaVenda.php` · `Modules/PaymentGateway/Services/BaixaDeBoletoMigrado.php` · `Modules/PaymentGateway/Services/Drivers/AsaasDriver.php` · `Modules/PaymentGateway/Services/Drivers/InterDriver.php` · `Modules/PaymentGateway/Services/Drivers/PagarmeDriver.php` · `Modules/PaymentGateway/Console/Commands/InterReconcilePixCommand.php` · `Modules/RecurringBilling/Support/DiaDoVencimento.php` · `Modules/RecurringBilling/Services/AssinaturaService.php` · `Modules/RecurringBilling/Services/InvoiceGeneratorService.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/CobrancaPagaNaContaCertaContratoTest.php` · `Modules/PaymentGateway/Tests/Feature/ValorQueOBancoInformaContratoTest.php` · `Modules/RecurringBilling/Tests/Feature/DiaDoVencimentoEPausaContratoTest.php`

⚠️ **REGRA MESTRE — VALOR**: nenhum valor gravado muda. Daqui para a frente:

| Situação (cobrança de 100,00) | Antes | Depois |
|---|---|---|
| Asaas, taxa do serviço descontada | entrava o líquido, e a taxa ficava em aberto na conta do cliente | entra o que o cliente pagou |
| Pagar.me, pago a menor | nada entrava | entra o que foi pago; o resto segue em aberto |
| Boleto da venda pago com juros | a venda não ficava paga | venda paga; só o que passou do boleto espera destino |
| Pix e boleto da mesma conta pagos juntos | duas baixas | uma baixa e uma pendência |
| Boleto do sistema antigo, conta já recebida em parte | a sobra virava juros | a sobra vira pendência do cliente |
| Mensalidade do dia 31 depois de fevereiro | ficava no dia 28 para sempre | volta ao dia 31 |

**Aceite:**
- [x] O Pix do Inter é perguntado na API de Pix enquanto ainda pode ser pago; devolver inteiro pede o valor pago.
- [x] Assinatura "pausada até" volta na data só nas empresas de `RB_RETOMAR_PAUSADAS_BIZ` (vazio = nenhuma), sem cobrar os meses parados.
- [x] Multi-tenant Tier 0: cobrança de uma empresa não baixa conta de outra.

### US-FIN-098 · Extrato, resultado, caixa e impostos mostram o que aconteceu — **P1**

> owner: — · priority: p1 · status: done · type: bug

**Implementado em:** `Modules/Financeiro/Http/Controllers/ConciliacaoController.php` · `Modules/Financeiro/Services/Conciliacao/RegrasConciliacaoService.php` · `Modules/Financeiro/Services/DreService.php` · `Modules/Financeiro/Services/FluxoCaixaService.php` · `Modules/Financeiro/Services/SaldoDasContas.php` · `Modules/Financeiro/Services/ExportacaoContabilService.php` · `Modules/Financeiro/Services/BoletoOcrService.php` · `Modules/Financeiro/Http/Controllers/RelatoriosController.php` · `Modules/Financeiro/Http/Controllers/ImpostosController.php` · `Modules/Financeiro/Http/Controllers/ExtratoController.php` · `Modules/Jana/Services/BriefDiarioService.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/ConciliacaoExtratoFielContratoTest.php` · `Modules/Financeiro/Tests/Feature/DrePeriodoSemClassificacaoBalancoContratoTest.php` · `Modules/Financeiro/Tests/Feature/FluxoSaldoEVencidosContratoTest.php` · `Modules/Financeiro/Tests/Feature/RecebidoSemEstornoGuiaDasContratoTest.php` · `Modules/Financeiro/Tests/Feature/ExportacaoContabilSemContaContratoTest.php` · `Modules/Financeiro/Tests/Feature/ExtratoContaVisivelContratoTest.php` · `Modules/Financeiro/Tests/Feature/BoletoLidoConfereComALinhaContratoTest.php` · `Modules/Financeiro/Tests/Feature/HistoricoEPlanilhaDoLancamentoContratoTest.php` · `Modules/Financeiro/Tests/Feature/ContadorConviteEEmailContratoTest.php` · `Modules/Jana/Tests/Feature/InadimplenciaLeTitulosContratoTest.php`

⚠️ **REGRA MESTRE — VALOR**: nenhum valor gravado muda; muda o que a tela soma.

| Tela | Antes | Depois |
|---|---|---|
| Relatórios e base do DAS, recebimento estornado | somava | não soma |
| Relatório de dois anos | cortava depois de 53 semanas | soma inteiro |
| Extrato importado, mesma transação em duas contas | a segunda conta perdia a linha | entram as duas |
| Balanço de data passada | saldos de hoje | posição daquele dia |
| Fluxo de caixa | sem saldo inicial e sem os vencidos | parte do saldo e mostra os vencidos em aberto |
| DRE, lançamento sem classificação | sumia | aparece fora do resultado |

**Aceite:**
- [x] Sugestão e confirmação da conciliação respeitam o lado, o que falta do parcial e um título por linha.
- [x] Lançar o DAS duas vezes deixa uma guia só; só guia de imposto entra em "A recolher".
- [x] Baixa sem conta não tranca o arquivo do contador; compensação fica fora dele.
- [x] Valor e vencimento do boleto fotografado saem da linha digitável.
- [x] Multi-tenant Tier 0: extrato, conciliação e histórico de outra empresa não abrem.

### US-FIN-099 · Dez funções para a empresa pequena, desligadas por empresa — **P1**

> owner: — · priority: p1 · status: done · type: story

**Implementado em:** `Modules/Financeiro/Services/Recursos/RecursosDoFinanceiro.php` · `Modules/Financeiro/Services/Recursos/AcrescimoDoAtraso.php` · `Modules/Financeiro/Services/Recursos/AjudaNoLancamento.php` · `Modules/Financeiro/Services/Recursos/DividaPerdida.php` · `Modules/Financeiro/Services/BaixaManual.php` · `Modules/Financeiro/Services/Conciliacao/ConciliacaoComBaixa.php` · `Modules/Financeiro/Console/Commands/RecursosDoFinanceiroCommand.php` · `Modules/Financeiro/Console/Commands/ConciliarSozinhoCommand.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/FuncoesDoFinanceiroContratoTest.php`

**Ligar:** `php artisan financeiro:recursos {empresa} --ligar=chave`. Sem linha em `fin_recursos`, a tela não muda e a rota responde 404.

⚠️ **REGRA MESTRE — VALOR**: nenhum valor gravado muda. Com a função ligada, muda o que é gravado dali em diante:

| Função (chave) | Desligada (como é hoje) | Ligada |
|---|---|---|
| `acrescimos_na_baixa` | recebeu 104,25 por uma conta de 100,00: não há onde pôr o resto | 100,00 da conta + 3,50 juros + 2,00 multa − 1,25 desconto |
| `caixa_movimentos` | retirada de 30,00 aparece como falta | esperado cai 30,00, com motivo e conta de destino |
| `caixa_conferencia` | a diferença não fica gravada | sobra ou falta por forma, com quem conferiu |
| `conciliar_baixando` | conciliar não baixa a conta | baixa na conta e no dia do extrato; uma linha paga várias contas |
| `lancar_do_extrato` | tarifa é digitada à parte | nasce paga pela linha |
| `baixa_automatica` | só sugere | baixa quando há uma única conta possível para uma única linha |
| `acrescimos_na_segunda_via` | conta vencida de 100,00 sai por 100,00 | 30 dias depois sai por 103,00 (2% + 1% ao mês; a multa nunca passa de 2%) |
| `perda` | dívida velha fica em "a receber" | sai com motivo, sem contar como recebida |
| `sugerir_categoria` | categoria em branco | a da maioria dos últimos lançamentos da pessoa |
| `avisar_repetido` | grava a segunda conta igual | avisa antes |

**Aceite:**
- [x] Tudo nasce desligado, e a rota da função responde 404.
- [x] Desfazer a conciliação estorna a baixa uma vez só.
- [x] Estorno de baixa com juros devolve também os juros.
- [x] Multi-tenant Tier 0: conta, linha, plano de contas e caixa de outra empresa não abrem.

### US-FIN-100 · Rotinas com prévia para a empresa média, desligadas por empresa — **P1**

> owner: — · priority: p1 · status: done · type: story

**Implementado em:** `Modules/Financeiro/Http/Controllers/RotinasController.php` · `Modules/Financeiro/Services/Rotinas/Rotina.php` · `Modules/Financeiro/Services/Rotinas/RotinasDoFinanceiro.php` · `Modules/Financeiro/Services/Rotinas/MovimentoDeConta.php` · `Modules/Financeiro/Services/Recursos/MesFechado.php` · `Modules/Financeiro/Services/AgrupamentoDeTitulos.php` · `Modules/Financeiro/Services/DreService.php` · `Modules/RecurringBilling/Services/AssinaturaCobrancaService.php` · `Modules/RecurringBilling/Services/InvoiceGeneratorService.php` · `resources/js/Pages/Financeiro/Rotinas/Index.tsx`

**Testado em:** `Modules/Financeiro/Tests/Feature/RotinasDoFinanceiroContratoTest.php` · `tests/js/financeiro-rotinas.test.tsx`

**Como funciona:** uma tela só, em Financeiro › Rotinas. A pessoa preenche, vê a prévia e confirma. A gravação refaz a prévia: se os números mudaram, para. O mesmo envio repetido grava uma vez.

⚠️ **REGRA MESTRE — VALOR** ([proibicoes.md](../../proibicoes.md)): nenhum valor gravado muda sozinho. Com a função ligada e a pessoa confirmando:

| Função (chave) | Desligada (como é hoje) | Ligada (exemplo) |
|---|---|---|
| `renegociar` | agrupa numa conta só | 3 contas de 100,00 com 10,00 de acréscimo viram 4 parcelas que somam 310,00 |
| `importar_planilha` | digitar uma a uma | mostra os erros por linha antes; com erro, não grava nada |
| `reter_imposto` | não há | conta de 1.000,00 com 1,5% fica em 985,00 a pagar e nasce a guia de 15,00 |
| `reembolso` | não há | conta a pagar ao funcionário, presa até aprovar |
| `centros_de_custo` | não há tela | a soma das partes fecha com a conta |
| `cheques` | só forma de pagamento | cheque com data, depósito baixa a conta, devolução reabre |
| `promessas` | só comentário | promessa com data e aviso das que furaram |
| `reajuste` | uma a uma | percentual sobre as assinaturas, com antes e depois; vale da próxima fatura em diante |
| `comissao_do_mes` | não há | uma conta a pagar por vendedor, uma vez por mês |
| `orcamento` | não há | previsto contra realizado por conta |
| `fechar_mes` | nada impede lançamento antigo | grava, muda ou apaga com data do mês fechado: recusado. Aviso do banco passa |
| `emprestimos` | não há | entra o dinheiro sem virar receita; parcelas com principal e juros separados |
| `aplicacoes` | não há | aplica e resgata; só o rendimento é receita |
| `antecipar` | não há | baixa as contas e lança a taxa como despesa |

**Aceite:**
- [x] Tudo nasce desligado: a tela e cada rotina respondem 404.
- [x] A prévia não grava; o envio repetido grava uma vez; o que mudou depois da prévia para a gravação.
- [x] Multi-tenant Tier 0: conta, pessoa, plano e assinatura de outra empresa não aparecem nem são aceitos.

### US-FIN-101 · Rotinas e consultas para a empresa grande, desligadas por empresa — **P1**

> owner: — · priority: p1 · status: done · type: story

**Implementado em:** `Modules/Financeiro/Services/Rotinas/Consulta.php` · `Modules/Financeiro/Services/Rotinas/Regra.php` · `Modules/Financeiro/Services/Recursos/AlcadaDePagamento.php` · `Modules/Financeiro/Services/Recursos/Trilha.php` · `Modules/Financeiro/Jobs/PagarTituloNoBancoJob.php` · `app/Services/Loja/BloqueioPorAtraso.php` · `app/Services/Sells/AlcadaDaVenda.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/RotinasDaEmpresaGrandeContratoTest.php` · `tests/js/financeiro-rotinas.test.tsx`

⚠️ **REGRA MESTRE — VALOR**: nenhum valor gravado muda sozinho.

| Função (chave) | Desligada (como é hoje) | Ligada (exemplo) |
|---|---|---|
| `alcada` | qualquer valor é pago sem aprovação | conta a partir do limite nasce pendente; quem lançou não aprova; pagar pela compra ou despesa também pede |
| `dados_bancarios` | troca direta | a chave nova só vale depois de outra pessoa conferir |
| `lote_pagamentos` | uma conta por vez | um pedido por conta, só para chave conferida; a baixa sai quando o banco confirma |
| `boletos_em_lote` | um por vez | em fila, pela conta escolhida; dívida com cobrança aberta fica fora |
| `cartao` | não há | venda de 100,00 no débito a 1,5% deve cair 98,50, contra o extrato |
| `regras_extrato` | a linha espera a pessoa | tarifa com o texto escolhido nasce lançada e paga |
| `moeda` | só em reais | USD 100 a 5,00 e depois 5,50: a conta de 500,00 fica e nasce outra de 50,00 |
| `contratos` | não há | medição de 600,00 com 5% de garantia: 570,00 agora e 30,00 no fim |
| `protesto` | não há | separa e outra pessoa aprova; nada é enviado ao cartório |
| `bloqueio_por_atraso` (é a das Regras da loja, uma só) | vende a prazo para quem deve | recusa a venda a prazo; a paga na hora passa |
| `cobradores` · `devedores` | lista sem soma por pessoa | carteira, meta, dias de atraso e índice por pessoa, loja, vendedor ou cobrador |
| `grupo` | uma empresa por vez | soma só quem aceitou por código e tira o que uma cobra da outra |
| `saldo_diario` · `resultado_recebido` · `resultado_por_centro` · `provisao` · `cenarios` · `gasto_fora` · `indicios` · `dados_da_pessoa` · `trilha` | não há | só leitura, com planilha |

**Aceite:**
- [x] A consulta não tem gravação: confirmar responde 404.
- [x] Pagamento e boleto em lote só entram em fila depois de gravar; repetir não paga nem emite de novo.
- [x] A trilha acusa linha mudada ou apagada direto no banco de dados.
- [x] Multi-tenant Tier 0: a empresa do grupo é lida só com o aceite dela e a função ligada nela, e só o total do mês.

### US-FIN-102 · Integração, parceiro, loja e contador, desligados por empresa — **P1**

> owner: — · priority: p1 · status: done · type: story

**Implementado em:** `Modules/Financeiro/Services/NomesDaListaUnificada.php` · `Modules/Financeiro/Services/Rotinas/DevolverPix.php` · `Modules/Financeiro/Services/Recursos/ClientesPausados.php` · `Modules/Financeiro/Services/Recursos/ContasDaLoja.php` · `Modules/Financeiro/Services/Recursos/DivisaoDoRecebimento.php` · `Modules/Financeiro/Http/Controllers/Api/CobrancaPorIntegracaoController.php` · `Modules/Financeiro/Http/Middleware/ChaveDaEmpresa.php` · `Modules/Financeiro/Jobs/ExportarContasJob.php` · `Modules/Financeiro/Http/Controllers/ConciliacaoController.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/FiltroPorLojaTelasDaEmpresaTest.php` · `Modules/Financeiro/Tests/Feature/NumerosQueBatemContratoTest.php` · `tests/js/financeiro-nomes-da-lista.test.tsx` · `Modules/Financeiro/Tests/Feature/RotinasDeIntegracaoContratoTest.php` · `Modules/Financeiro/Tests/Feature/ListaAvisoECorridaContratoTest.php` · `tests/js/financeiro-portal-do-contador.test.tsx`

⚠️ **REGRA MESTRE — VALOR**: nenhum valor gravado muda sozinho.

| Função (chave) | Desligada (como é hoje) | Ligada (exemplo) |
|---|---|---|
| `pausar_lembretes` | o lembrete segue até pagar | parado até a data escolhida ou prometida; depois volta sozinho |
| `comissao_por_faixa` | um percentual por vendedor | faixa pelo vendido no mês, mais o percentual do gerente sobre a equipe |
| `devolver_pix` | só no site do banco | Pix de 200,00 com 50,00 devolvidos: a conta reabre em 50,00 depois do sim do banco |
| `boletos_recebidos` | digitar cada um | a lista do banco vira conta a pagar e avisa a parecida |
| `banco_reserva` | banco fora, sem boleto | se o banco recusa, sai pelo reserva; se ele não responde, não troca, para não sair boleto em dobro |
| `dividir_recebimento` | tudo cai na empresa | venda de 100,00 com 20% do parceiro: receita de 100,00 e despesa paga de 20,00 |
| `exportar_arquivo` | planilha pequena na hora | arquivo grande em fila, baixado só pela própria empresa |
| `chave_de_integracao` | não há | outro sistema cria e consulta cobrança com a chave da empresa; a chave aparece uma vez |
| `por_loja` | todos veem todas as lojas | quem é de uma loja vê só as contas dela |
| `aviso_do_dia` | ninguém é avisado | às 7h, no sino da pessoa escolhida: 1 a receber vence hoje (120,00); 1 a pagar em atraso (20,00) |
| `portal_do_contador` | o portal não abre o cliente | o contador convidado vê o mês e baixa as contas, só leitura |

**Aceite:**
- [x] Devolução, boleto e arquivo passam por fila depois de gravar; repetir não devolve nem emite de novo.
- [x] Para todos: o total da Visão Unificada é o da lista filtrada inteira, e a Jana responde o total em aberto a receber e a pagar.
- [x] A senha do contador só nasce pelo link enviado ao e-mail dele.
- [x] A conferência das cobranças, a trilha de auditoria e a área do financeiro nas Decisões do dia são de quem vê a empresa inteira. A fatura do mês da frota junta as contas que a pessoa vê. Na integração, o relatório de lucro e as listas de contratos e faturas também são de quem vê a empresa inteira.
- [x] Nas Ações e no Painel da Jana, no que vence da tela inicial e no relatório Clientes e fornecedores, a dívida é a que a pessoa vê.
- [x] Multi-tenant Tier 0: chave, arquivo e contador só enxergam a própria empresa.

### US-FIN-104 · Números que batem com o dinheiro, desligados por empresa — **P1**

> owner: — · priority: p1 · status: done · type: story

**Implementado em:** `Modules/Financeiro/Services/Recursos/DesfazerBaixa.php` · `Modules/Financeiro/Services/BoletoOcrService.php` · `Modules/Financeiro/Services/LinhaDigitavelValidator.php` · `Modules/Financeiro/Services/Recursos/SoDinheiro.php` · `Modules/Financeiro/Services/CreditoDeDevolucao.php` · `Modules/Financeiro/Services/Recursos/SaldoPelaBaixa.php` · `Modules/Financeiro/Services/DreService.php` · `app/Services/Sells/TurnoDoCaixa.php` · `app/Services/Sells/PagamentoDaVendaPeloFinanceiro.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/NumerosQueBatemContratoTest.php` · `Modules/Financeiro/Tests/Feature/LerBoletoContratoTest.php` · `tests/js/financeiro-desfazer-baixa.test.tsx` · `tests/js/financeiro-ler-boleto.test.tsx`

⚠️ **REGRA MESTRE — VALOR**: nenhum valor gravado muda sozinho. Os números abaixo só mudam na empresa que ligar a função.

| Função (chave) | Desligada (como é hoje) | Ligada (exemplo) |
|---|---|---|
| `estornar_na_tela` | recebida por engano, só o celular desfaz | botão com motivo: a conta de 100,00 volta a ficar em aberto e a venda volta a dever |
| `so_dinheiro` | agrupar 60,00 e 40,00 e receber os 100,00 soma 200,00 no Recebido e na base do DAS; a despesa de 300,00 paga em Despesas não aparece no Pago | Recebido 100,00; base do DAS 100,00; Pago 300,00 |
| `so_dinheiro`, venda de 100,00 trocada por compra de 30,00 | Recebido 170,00 | Recebido 70,00; base do DAS 100,00, porque os 30,00 trocados também são receita recebida |
| `saldo_da_conta` | receber 250,00 no Financeiro não muda o saldo da conta | soma 250,00; pagar 40,00 tira 40,00; desfazer devolve |
| `gaveta_completa` | caixa com 50,00, venda de ontem recebida em 100,00 e despesa de 30,00: esperado 50,00 | esperado 120,00 |
| `saldo_previsto_do_periodo`, nenhuma conta com saldo do banco | conta de 100,00 no mês: Saldo previsto 100,00; depois de receber, 0,00 | 100,00 antes e depois de receber |
| `juros_no_resultado` | 50,00 de juros e 8,00 de desconto na baixa ficam fora do resultado | resultado 42,00 maior no mês da baixa |

**Vale da troca, para todos, só dos próximos pagamentos em diante** (baixa já gravada não muda; `Modules/Financeiro/Services/CreditoDeDevolucao.php`):

| Situação | Antes | Depois |
|---|---|---|
| Venda de 80,00 paga com 72,00 de vale da troca e 8,00 em dinheiro | Recebido e conta sobem 80,00; os 72,00 já tinham entrado na venda devolvida | sobem 8,00; os 72,00 quitam a venda numa baixa `vale`, sem conta |
| Venda de 50,00 paga com 50,00 que o cliente adiantou | sobem 50,00 | igual, 50,00 |
| Saldo de 10,00 de vale e 50,00 adiantados; venda de 45,00 | sobem 45,00 | sobem 35,00: o vale é usado primeiro |
| Compra paga com crédito de devolução ao fornecedor | conta como Pago | quita a compra e não conta como Pago |

**Para todos, sem função a ligar:**
- Receber na venda e no Financeiro ao mesmo tempo: a segunda pessoa espera e vê o valor já recebido (antes, às vezes entrava duas vezes).
- Data que não existe na baixa é recusada com aviso.
- Ler o boleto recebido: PDF com texto é lido no servidor, sem IA; conta de luz, água, telefone e tributo também; o valor é o da linha digitável; e a conta passa a ser criada (antes a gaveta mandava campos que o servidor recusava).

**Aceite:**
- [x] O que veio da venda, do banco, do extrato ou de um cheque não se desfaz na tela do Financeiro.
- [x] O pagamento feito na venda não entra duas vezes no saldo da conta.
- [x] Multi-tenant Tier 0: conta de outra empresa responde 404.
### US-FIN-103 · Dinheiro que entrou não some nem volta a ser cobrado — **P0**

> owner: — · priority: p0 · status: done · type: story

**Implementado em:** `Modules/PaymentGateway/Jobs/CnabRetornoProcessor.php` · `Modules/PaymentGateway/Services/DescontoPontualidade.php` · `Modules/PaymentGateway/Services/CobrancaVivaDaDivida.php` · `Modules/Financeiro/Services/EsperaDoBanco.php` · `Modules/Financeiro/Services/CobrancaAbertaDoTitulo.php` · `Modules/Financeiro/Jobs/ReguaCobrancaJob.php` · `Modules/RecurringBilling/Services/AssinaturaCobrancaService.php` · `Modules/RecurringBilling/Listeners/MarcarFaturaPagaDaCobranca.php` · `Modules/RecurringBilling/Jobs/CancelarCobrancasDaFaturaPagaJob.php` · `Modules/Financeiro/Services/DinheiroDaMensalidadeSemDono.php` · `Modules/PaymentGateway/Services/PagamentoDevolvido.php` · `Modules/Financeiro/Listeners/OnCobrancaPagaDevolvidaRegistraPendencia.php` · `Modules/RecurringBilling/Jobs/ProcessInterWebhookJob.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/DinheiroQueNaoSePerdeContratoTest.php`

⚠️ **REGRA MESTRE — VALOR**: nada já gravado muda. Vale do próximo retorno, do próximo lembrete e do próximo cancelamento em diante.

| Situação | Antes | Depois |
|---|---|---|
| Boleto de 100,00 no retorno do banco e a baixa falha no meio | cobrança paga, conta com 100,00 em aberto; importar de novo pula | nada fica gravado, o envio mostra o erro, e importar de novo baixa os 100,00 |
| Boleto de 100,00 com 5,00 de desconto até o dia 10, pago no dia 10 e creditado no dia 12 | o cliente fica devendo 5,00 | a conta fecha; pago no dia 11, os 5,00 seguem em aberto |
| Cliente pagou, e o dinheiro espera em "Pagamentos sem destino" | recebe o lembrete de atraso | nenhum lembrete até alguém dar o destino; no painel o motivo aparece |
| Mensalidade de 100,00 paga por 90,00 | recebe o lembrete dos 100,00 | espera a decisão, já registrada como pendência |
| Fatura cancelada, com boleto gerado pela conta no Financeiro | o boleto segue pagável no banco | cancelado no banco antes; se o banco não cancelar, a fatura também não cai |
| Fatura cancelada e boleto pago antes da baixa no banco | a fatura volta como paga, o dinheiro fica sem dono | a fatura segue cancelada e os 100,00 viram pendência |
| Retorno de um banco com o mesmo nosso número de uma cobrança de 500,00 de outro banco | baixa a cobrança errada | nada é baixado, e a linha aparece nos erros do arquivo e na prévia |
| Confirmação de entrada que chega depois do cancelamento | a cobrança cancelada volta a "emitida" | segue cancelada |
| Cliente com "não cobrar", pausa ou promessa, na régua por dias | recebe o lembrete | não recebe; fica registrado o motivo |
| Pagamento de 100,00 já baixado que o Asaas ou o Pagar.me devolve (estorno, contestação) | o aviso é ignorado e a conta segue quitada | a baixa fica, e uma pendência pede decisão: saída de 100,00 e conta nova de 100,00, só a saída, ou nada |
| Pix da mensalidade avisado pelo Inter (ou boleto pelo Asaas) no webhook da mensalidade, com conta desse banco cadastrada | o crédito usa uma coluna que não existe, tudo é desfeito e a fatura segue em aberto | fatura paga e crédito na conta |
| Mensalidade de 100,00 recebida em dinheiro ou Pix, com boleto em aberto | o boleto segue valendo no banco, sem aviso | o boleto cai: pedido de baixa no próximo arquivo do Inter, ou cancelamento direto nos outros bancos |
| O cliente paga esse boleto mesmo assim | os 100,00 não aparecem em lugar nenhum | os 100,00 viram pendência em "Pagamentos sem destino" |
| Mensalidade de 100,00 paga por boleto, e a baixa dela falha por um instante | cobrança paga, conta com 100,00 em aberto, arquivo sem erro | nada fica gravado, o arquivo mostra o erro, o lembrete do dia espera, e importar de novo baixa os 100,00 |

**Aceite:**
- [x] Vale para o retorno do Bradesco e para o Inter por arquivo; repetir o arquivo não baixa em dobro.
- [x] No Inter por arquivo, cancelar a fatura pede a baixa no próximo arquivo de envio.
- [x] A conferência do dinheiro acusa a mensalidade paga no banco que não baixou nem virou pendência.
- [x] Resolvida a pendência, a conta que continua devendo volta a ser lembrada.
- [x] Multi-tenant Tier 0: cobrança, conta e pendência só da empresa do arquivo ou da fatura.


### US-FIN-111 · O que falta lançar para analisar a DRE do ramo da empresa — **P1**

> owner: — · priority: p1 · type: story

**Implementado em:** `Modules/Financeiro/Services/DadosParaAnalisarDre.php` · `Modules/Financeiro/Console/Commands/ConferirDreCommand.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/DadosParaAnalisarDreContratoTest.php`

⚠️ **REGRA MESTRE — VALOR**: nada muda. `financeiro:conferir-dre --dados` só conta registros e não grava nada.

| Precisa | Quem |
|---|---|
| Atividade escolhida, itens vendidos com custo, salários e impostos do mês | todas |
| OS de produção com custo | Comunicação visual, Gráfica rápida, Offset, Brindes, Têxtil, Fachadas |
| OS concluída que virou venda, e receita de produto separada da de serviço | Comunicação visual, Fachadas, Oficina |

**Aceite:**
- [ ] A lista sai da atividade escolhida em Fluxos e regras; sem atividade, mede tudo.
- [ ] Cada item diz pronto, em parte, falta ou nada a medir, com a contagem e o que fazer.
- [ ] O que não havia para medir não aparece como falta.
- [ ] Multi-tenant Tier 0: toda leitura filtra a empresa.

### US-FIN-109 · Conferir se cada venda, compra e despesa chegou à DRE — **P1**

> owner: — · priority: p1 · type: story

**Implementado em:** `Modules/Financeiro/Services/ConferenciaDaDre.php` · `Modules/Financeiro/Console/Commands/ConferirDreCommand.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/ConferenciaDaDreContratoTest.php`

⚠️ **REGRA MESTRE — VALOR**: nada muda. O comando `financeiro:conferir-dre` só lê e mostra no terminal (ADR 0482 D-G7). O agendamento diário não faz parte desta US.

**Aceite:**
- [ ] Por empresa e mês, mostra o lançado, o que está na DRE e a diferença de vendas, compras, despesas, devoluções, folha, descontos e perdas de estoque.
- [ ] Cada operação tem uma causa só: chegou, chegou pelo caixa, está em outro mês, valor diferente, linha errada, conta fora do resultado, paga com a conta cancelada ou sem conta.
- [ ] Acusa o que a DRE conta a mais: operação desfeita, compra não recebida, venda contada na conta dela e no fechamento do caixa.
- [ ] O que a conferência diz que está na DRE bate com o que a DRE mostra.
- [ ] Conta migrada do sistema antigo é ligada à venda pelo metadata, e não aparece como venda sem conta.
- [ ] Multi-tenant Tier 0: toda leitura filtra a empresa.

### US-FIN-108 · O que a sexta avaliação reprovou — **P0**

> owner: — · priority: p0 · status: done · type: story

**Implementado em:** `Modules/PaymentGateway/Services/PagamentoDevolvido.php` · `Modules/PaymentGateway/Services/PaymentGatewayService.php` · `Modules/PaymentGateway/Services/CobrancaVivaDaDivida.php` · `Modules/PaymentGateway/Services/Drivers/AsaasDriver.php` · `Modules/Financeiro/Services/CartaoParceladoDoTitulo.php` · `Modules/Financeiro/Services/Rotinas/Negativar.php` · `Modules/Financeiro/Jobs/NegativarNoAsaasJob.php` · `Modules/Financeiro/Services/Rotinas/Medicao.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/ReprovadosDaSextaAvaliacaoContratoTest.php`

⚠️ **REGRA MESTRE — VALOR**: nada já gravado muda. Tudo só vale na empresa que ligou a função.

| Situação | Antes | Depois |
|---|---|---|
| `cartao_parcelado`: 90,00 em 3 vezes, devolvida só a 2ª ou a 3ª parcela | nenhum aviso | pendência de 30,00 |
| `cartao_parcelado`: devolvida só a 1ª parcela | pendência de 90,00 | pendência de 30,00 |
| `cartao_parcelado`: outra parcela devolvida depois | nenhum aviso | soma na pendência aberta; se ela já foi decidida, abre outra vez só com a parcela nova |
| `cartao_parcelado`: o pedido em 2 vezes ficou sem resposta, e a pessoa pede em 3 | duas cobranças vivas de 90,00 | uma, em 3 vezes; se o cliente já aprovou a de 2, é ela que vale |
| `cartao_parcelado`: duas pessoas pedem ao mesmo tempo, ou uma pede cartão e a outra boleto | duas cobranças vivas | uma |
| `cartao_parcelado`: sem resposta, e o cliente paga a página | a conta de 90,00 seguia aberta | recebida, uma vez |
| `por_loja`: pedidos recentes da pessoa, no app | mostrava os das outras lojas | só os das lojas de quem olha |
| `contratos`: contrato de 1.000,00, medição de 600,00, 500,00 pagos, resto excluído e os 500,00 desfeitos | dava para medir mais 1.000,00 | falta medir 500,00 |

**Aceite:**
- [x] Pedido de cartão sem resposta: nenhum boleto ou Pix da mesma conta sai sem perguntar ao Asaas se a página existe.
- [x] O aviso do Asaas com a nossa referência só vale depois de confirmado com o próprio Asaas.
- [x] Negativação sem resposta conta como "pode estar lá": paga a conta, a retirada sai sozinha, e à mão também dá.
- [x] A retirada continua saindo depois de desligada a função.
- [x] Conta prorrogada não é negativada: a aprovada sai da lista de Protesto e a já negativada é retirada.
- [x] Aprovar em Protesto pede a permissão de aprovar contas, e o prazo só aceita número.
- [x] O valor de um pedaço de medição não se muda à mão, e o excluído só volta se couber no contrato.
- [x] Multi-tenant Tier 0: a empresa é sempre a da pessoa ou a do aviso.

### US-FIN-107 · O que a quinta avaliação reprovou — **P0**

> owner: — · priority: p0 · status: done · type: story

**Implementado em:** `app/Services/Pessoas/LojasDaPessoa.php` · `Modules/Financeiro/Services/Recursos/Trilha.php` · `Modules/Financeiro/Services/Recursos/ContasDaLoja.php` · `Modules/Financeiro/Services/Rotinas/Medicao.php` · `app/Services/Sells/TurnoDoCaixa.php` · `app/Services/Loja/RecebimentoDaDivida.php` · `Modules/Financeiro/Http/Controllers/UnificadoController.php` · `Modules/Financeiro/Http/Controllers/Api/FinanceiroLancamentoAcoesController.php` · `Modules/Financeiro/Services/TituloAutoService.php` · `Modules/Financeiro/Services/CartaoParceladoDoTitulo.php` · `Modules/Financeiro/Services/Rotinas/CobrarNoCartao.php` · `Modules/Financeiro/Jobs/CobrarNoCartaoJob.php` · `Modules/Financeiro/Services/Rotinas/Negativar.php` · `Modules/Financeiro/Services/Rotinas/CentrosDeCusto.php` · `Modules/Financeiro/Jobs/NegativarNoAsaasJob.php` · `Modules/PaymentGateway/Services/Drivers/AsaasDriver.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/ReprovadosDaQuintaAvaliacaoContratoTest.php`

⚠️ **REGRA MESTRE — VALOR**: nada já gravado muda.

| Situação | Antes | Depois |
|---|---|---|
| Com `crediario`: recebidos 40,00 de 100,00, desfeitos na Visão Unificada, e 100,00 recebidos na venda | venda paga e 40,00 ainda a cobrar | nada em aberto |
| Com `contratos`: contrato de 1.000,00, medição de 600,00, 500,00 pagos e o resto excluído | dava para medir mais 1.000,00 | falta medir 500,00 |
| Com `gaveta_completa` e `crediario`: 100,00 recebidos em dinheiro | o caixa espera 200,00 | 100,00 |
| Com `gaveta_completa` e multa da loja: 102,00 recebidos | o caixa espera 100,00 | 102,00 |
| Com `juros_no_crediario`: parcela vencida de 100,00 recebida no app | quitava por 100,00, sem multa e sem aviso | o app pede 102,00; dispensar exige a permissão |
| Com `trilha`: um aviso do banco no instante de um recebimento no caixa | um dos dois era recusado em parte das vezes | os dois entram |
| Com `por_loja`: cliente deve 100,00 na loja A e 7.777,77 na B, pessoa só da loja A | via e recebia 7.877,77 | vê e recebe 100,00; com o crediário da loja, a dívida inteira |

**Funções novas, desligadas por empresa:**

| Função | Quem usa | Regra |
|---|---|---|
| `cartao_parcelado` | cobra uma conta a receber no cartão, de 1 a 12 vezes | o cliente digita o cartão na página do Asaas; aqui não passa número de cartão. Parcela mínima de 5,00. O endereço da página fica na conta e na tela, e nada é enviado ao cliente. Aprovada a compra, a conta é recebida inteira, uma vez, pela soma das parcelas |
| `pessoa_da_origem` | trocar o fornecedor da compra, ou o cliente da venda, atualiza a conta dela | muda a pessoa e o nome que o sistema escreveu; o nome escrito à mão fica, e nenhum valor muda |
| `negativacao` | pede ao Asaas a negativação de um boleto vencido | só da conta separada por uma pessoa e aprovada por outra em `protesto`, depois do prazo dado ao cliente (10 dias, se não disser outro). Paga ou cancelada a conta, a retirada é pedida sozinha; dada como perda, não |

Nos dois, sem resposta do Asaas, pedir de novo procura antes o que já existe lá: não sai cobrança nem negativação em dobro. As taxas do Asaas, o prazo de repasse de cada parcela e a liberação da negativação na conta são do contrato da empresa com ele.

Nada desta história muda para quem não ligou função, da loja ou do Financeiro.

**Aceite:**
- [x] Só a garantia excluída volta sozinha; com a medição excluída, volta junto com ela.
- [x] Criar pelo app em mês fechado é recusado com o motivo.
- [x] O gráfico de saldo não aparece para quem só vê a própria loja.
- [x] Trilha: o registro entra no fim da transação; o que foi desfeito não vira registro.
- [x] Cartão: as três parcelas avisam, e a conta de 100,00 é recebida uma vez, por 100,00.
- [x] Centros de custo: criar, mudar o nome e tirar de uso pela tela; antes não havia onde cadastrar, e dividir uma conta entre centros ficava sem opção.
- [x] Negativação: ainda no prazo, sem aprovação, com cadastro incompleto ou já paga, não sai.
- [x] Multi-tenant Tier 0: a empresa é sempre a da pessoa.

### US-FIN-106 · O que a avaliação de 24/12/2026 reprovou — **P0**

> owner: — · priority: p0 · status: done · type: story

**Implementado em:** `Modules/Financeiro/Http/Middleware/SomaTodasAsLojas.php` · `Modules/Financeiro/Services/Recursos/Trilha.php` · `Modules/Financeiro/Services/Recursos/ContasDaLoja.php` · `app/Contracts/Financeiro/TitulosDaPessoa.php` · `app/Services/Sells/PagamentoDaVendaPeloFinanceiro.php` · `Modules/Financeiro/Services/BaixaManual.php` · `Modules/Financeiro/Services/RateioService.php` · `Modules/Financeiro/Listeners/LancarParteDoParceiro.php` · `Modules/Financeiro/Services/Rotinas/Medicao.php` · `Modules/Financeiro/Services/Rotinas/ResultadoRecebido.php` · `Modules/Financeiro/Services/Recursos/MesFechado.php` · `Modules/Financeiro/Services/Recursos/AlcadaDePagamento.php` · `Modules/Financeiro/Services/Conciliacao/CartaoNoExtrato.php` · `Modules/Financeiro/Services/Rotinas/ConciliarCartao.php` · `Modules/Financeiro/Services/Rotinas/ComissaoPorFaixa.php` · `app/Services/Loja/BloqueioPorAtraso.php` · `Modules/PaymentGateway/Services/ReconciliarCobrancaService.php` · `Modules/PaymentGateway/Jobs/CnabRetornoProcessor.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/ReprovadosDoAvaliadorContratoTest.php`

⚠️ **REGRA MESTRE — VALOR**: nada já gravado muda.

| Situação | Antes | Depois |
|---|---|---|
| Venda de 100,00, recebidos 40,00 no Financeiro, desfeito, 100,00 recebidos na venda | venda paga e 40,00 ainda a cobrar | nada em aberto: o pedaço desfeito volta para a conta de onde saiu |
| Conta de 90,00 dividida entre centros e editada para 120,00 | os centros somam 90,00 | somam 120,00, na mesma proporção |
| Mês com venda 1.000,00, compra 200,00 e despesa 300,00, tudo pago | resultado pelo recebido 800,00 | 500,00 |
| Boleto de 200,00 emitido antes de ligar a divisão com parceiro | despesa de 25,00 que não houve | nenhuma; o dividido usa o percentual da emissão |
| Medição de 600,00 cancelada num contrato de 1.000,00 | falta medir 400,00 | 1.000,00, e a garantia dela é cancelada junto |
| Compra de 1.000,00 com 50,00 de imposto retido e 950,00 pagos | parcial para sempre | paga |
| Oito pessoas recebem no mesmo instante com a trilha ligada | 7 erros, e as 8 vendas pagas com 7 contas abertas | 8 recebidas, trilha inteira |
| Desfazer 40,00 no instante em que o caixa recebe os outros 60,00 | erro por trava, ou venda "a receber" com 60,00 pagos | venda parcial, 60,00 pagos e 40,00 em aberto |
| Medição de 600,00 cancelada, outra de 1.000,00 feita e a primeira reativada, num contrato de 1.000,00 | 1.600,00 medidos | recusado |
| Medição de 600,00 com garantia de 30,00, cancelada e reativada | a garantia some | a garantia volta junto |
| Conta de mês fechado cancelada e reativada pelo app | o resultado do mês muda | recusado |
| Cartão de 140,00 no débito a 1,5%, depósito de 137,90 | a linha do extrato ficava esperando | conciliada, com 2,10 de taxa como despesa paga |

**Para todos, sem função a ligar:**
- Boleto da venda pago no mesmo instante em que alguém a recebe em dinheiro: a venda de 100,00 ficava com 200,00 e sem aviso. Agora fica com 100,00, e o segundo pagamento vai para "Pagamentos sem destino".
- Baixa com data antes de 2000 ou mais de um ano à frente é recusada com aviso.
- O pedaço de um recebimento em partes, desfeito na tela ou no app, volta para a conta de onde saiu.
- Desfazer e receber a mesma venda ao mesmo tempo: um espera o outro.
- Conta editada: a divisão entre centros acompanha o valor novo.
- No app, a recusa diz o motivo em vez de "algo deu errado".

**Aceite:**
- [x] Mês fechado: cancelar em lote, trocar plano em lote e mexer direto na conta bancária são recusados.
- [x] Alçada: subir um pagamento antigo, adiantar ao fornecedor sem conta e trocar o favorecido depois de aprovada pedem aprovação; quem pediu não aprova.
- [x] Com contas por loja, a pessoa de uma loja só vê e mexe nas dela também pelas rotinas; as que somam a empresa toda somem para ela.
- [x] Quem mudou o valor ou o favorecido de uma conta pendente não aprova a mesma conta; adiantamentos seguidos ao mesmo fornecedor somam.
- [x] Com contas por loja, o app, a Conciliação e as telas que somam a empresa seguem a loja da pessoa.
- [x] Trilha: apagar as últimas linhas, ou todas, é acusado, também depois de lançamentos novos.
- [x] Orçamento de cliente atrasado não vira venda a prazo.
- [x] Boletos em lote: a conta com cobrança sai da lista, e a próxima aparece.
- [x] Cobradores, vendedores e lojas de mesmo nome são linhas separadas.
- [x] Multi-tenant Tier 0: toda leitura nova filtra a empresa.

### US-FIN-105 · Resultado do mês para quem decide, desligado por empresa — **P1**

> owner: — · priority: p1 · status: done · type: story

**Implementado em:** `Modules/Financeiro/Services/Rotinas/ConsultaDoResultado.php` · `Modules/Financeiro/Services/Rotinas/ResultadoMesAMes.php` · `Modules/Financeiro/Services/Rotinas/AbrirLinhaDoResultado.php` · `Modules/Financeiro/Services/Rotinas/ConferirComContador.php` · `Modules/Financeiro/Services/Rotinas/MesFechadoContraAgora.php` · `Modules/Financeiro/Services/Rotinas/ReguaPorGrupo.php` · `Modules/Financeiro/Services/Rotinas/ReservarConta.php` · `Modules/Financeiro/Services/Recursos/ContasReservadas.php` · `app/Contracts/Financeiro/ContasDaPessoa.php` · `Modules/Financeiro/Services/Recursos/DiasDaReguaPorGrupo.php` · `Modules/Financeiro/Services/Rotinas/FecharMes.php` · `Modules/Financeiro/Services/Recursos/MesFechado.php` · `Modules/Financeiro/Services/DreService.php` · `app/Contracts/Financeiro/LinhasDoResultado.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/ResultadoParaDecidirContratoTest.php` · `Modules/Financeiro/Tests/Feature/DinheiroQueNaoSePerdeContratoTest.php` · `Modules/Financeiro/Tests/Feature/RotinasDeIntegracaoContratoTest.php`

⚠️ **REGRA MESTRE — VALOR**: nenhum valor gravado muda, e a tela do resultado mostra os mesmos números. As funções só leem.

| Função (chave) | Antes | Depois (exemplo) |
|---|---|---|
| `resultado_mes_a_mes` | um mês por vez, ou o ano somado | doze colunas e o total; cada coluna é a tela daquele mês |
| `abrir_linha_do_resultado` | a linha de 1.250,00 não se abre | os lançamentos de 1.000,00 e 250,00, com a soma conferida contra a tela |
| `conferir_com_contador` | conferência no papel | 120,00 aqui, 100,00 no contador, diferença de 20,00 |
| `fechar_mes` | o mês fechado não guardava os números | guarda as linhas do dia em que fechou; o que o banco avisar depois aparece marcado, e o guardado não muda |
| `regua_por_grupo` | os mesmos dias de lembrete para todos | revenda em 3 e 10 dias, órgão público sem lembrete, os outros na régua da empresa |
| `por_conta` | quem tem a permissão da tela usa qualquer conta bancária | só as pessoas marcadas veem a conta, recebem, pagam e conciliam por ela, no computador e no celular; o administrador sempre vê |

**Para todos:** outra área pode pôr uma linha no resultado pelo contrato `LinhasDoResultado` (a provisão de férias e 13º, por exemplo). Sem ninguém registrado, nada muda.

**Aceite:**
- [x] Devolução de 100,00 e desconto de 30,00 no mesmo mês tiram 130,00 da receita, uma vez cada.
- [x] Transferência entre contas da empresa não muda o resultado.
- [x] A coluna do mês anterior traz os valores daquele mês, na tela e na planilha.
- [x] A planilha traz as mesmas linhas e os mesmos valores da tela.
- [x] Só abre para quem vê relatório; desligada, responde 404.
- [x] Multi-tenant Tier 0: lançamento e provisão de outra empresa não entram.

### US-FIN-112 · Cada rotina do Financeiro pede a permissão da ação que faz — **P1**

> owner: — · priority: p1 · status: done · type: story

**Implementado em:** `Modules/Financeiro/Services/Rotinas/Rotina.php` · `Modules/Financeiro/Services/Rotinas/RotinasDoFinanceiro.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/RotinasPedemPermissaoContratoTest.php`

Além da permissão para abrir, a rotina que grava pede a da ação: lançar, receber, pagar, conciliar, aprovar ou configurar a empresa. A que só mostra pede só a de abrir. A regra vale no mesmo lugar para o menu, a tela, a prévia e o envio, e uma rotina nova não funciona sem dizer a dela.

**Vale para todas as empresas:** a rotina aparece para quem tem a permissão da ação dela. O administrador tem todas.

**Aceite:**
- [x] Quem só vê o painel não acha rotina que grava, na tela nem na rota.
- [x] Com a permissão da ação a rotina aparece; com todas as outras, e sem ela, não.
- [x] As consultas e a planilha de exportação pedem só a permissão de abrir.

### US-FIN-113 · A regra do extrato não lança de novo o que já está lançado — **P1**

> owner: — · priority: p1 · status: done · type: story

**Implementado em:** `Modules/Financeiro/Services/Conciliacao/ConciliacaoComBaixa.php` · `Modules/Financeiro/Services/Rotinas/RegraDoExtrato.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/DinheiroLancadoUmaVezContratoTest.php`

⚠️ **REGRA MESTRE — VALOR**: nenhum valor já gravado muda.

| Situação | Resultado |
|---|---|
| Aluguel de 1.500,00 já lançado; chega a linha do banco e há regra para o texto | uma despesa, 1.500,00; a linha espera na Conciliação |
| Aluguel de 1.500,00 já pago à mão, com ou sem multa e juros no total | uma despesa, 1.500,00; a linha espera na Conciliação |
| Duas tarifas de 12,50 no mesmo dia, que ninguém lançou | duas despesas, 25,00 |

**Vale para todas as empresas** que usam a regra do extrato.

**Fica de fora:** conta paga por valor diferente do que saiu no banco não é reconhecida, porque o valor é o que liga uma à outra.

**Aceite:**
- [x] A linha do mesmo valor, até cinco dias da conta, não entra sozinha, e a prévia diz quantas ficaram.
- [x] Conta de outro valor, outro lado, longe da data, paga em dinheiro, cancelada ou de outra empresa não segura a linha.
- [x] Com dezenas de milhares de linhas conciliadas a regra continua, e a linha que chega agora não perde a vez para as que esperam.
- [x] Multi-tenant Tier 0: conta de outra empresa não conta.

### US-FIN-115 · A venda paga conta no vendido e no recebido — **P1**

> owner: — · priority: p1 · status: done · type: story

**Implementado em:** `Modules/Financeiro/Services/Recursos/PagasSemConta.php` · `Modules/Financeiro/Services/Rotinas/ResultadoRecebido.php` · `Modules/Financeiro/Console/Commands/AplicarRegraD2Command.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/VendaPagaNoResultadoContratoTest.php` · `tests/Feature/Domain/Devolucao/DevolucaoFinanceiroOnda3Test.php` (o aviso, nas seis formas de acertar a devolução)

Com a regra D2 da [ADR 0482](../../decisions/0482-regras-contabeis-dos-relatorios-nenhum-valor-se-perde.md) desligada, que é como toda empresa nasce, pagar a venda em Vendas cancela a conta dela no Financeiro. A consulta "Resultado pelo que foi vendido e pelo que foi recebido" lê essa venda da própria venda, e ela conta nas duas colunas.

⚠️ **REGRA MESTRE — VALOR**: nada gravado muda. Muda o número mostrado nesta consulta, na empresa que a tem ligada.

| Venda de 100,00, com a D2 desligada ou ligada | Vendido e recebido |
|---|---|
| a prazo, paga em Vendas ou pela ficha do cliente | 100,00 e 100,00 |
| paga na hora | 100,00 e 100,00 |
| paga na hora, com o fechamento do caixa lançado | 100,00 e 100,00 |
| a prazo de março, paga em abril | março 100,00; abril 0,00 e 100,00 |
| compra de 80,00 paga em Compras | −80,00 e −80,00 |

Venda de 100,00 com 30,00 devolvidos, com a D2 desligada ou ligada. A consulta diz, num aviso, o devolvido que o vendido não desconta:

| O que virou a devolução | Vendido | Aviso |
|---|---|---|
| conta a pagar ("abater", "parcela" ou sem escolha) | 70,00 | não |
| reembolso pago, crédito, vale ou "cobrar normalmente" | 100,00 | 30,00 |
| reembolso pago em parte, 10,00 de 30,00 | 80,00 | 10,00 |

**Fora desta US, porque é a D2 que resolve e ela liga por empresa, com simulação aprovada (D-G6):** a DRE, a base do DAS, o cartão Recebido de Lançamentos, o resultado por centro, por loja e do grupo seguem sem a venda paga. A consulta diz, num aviso, quanto a DRE do mês não mostra.

`financeiro:aplicar-regra-d2 --apply` não dá conta própria à venda que um fechamento de caixa lançado já conta: a venda de 100,00 segue 100,00 na DRE daquele mês.

**Aceite:**
- [x] Venda a prazo paga em Vendas, pela ficha, na hora ou no Financeiro conta nas duas colunas, com a D2 desligada e ligada.
- [x] A venda fica no mês dela e o dinheiro, no mês do pagamento.
- [x] Lançar o fechamento do caixa não conta a venda de novo, aqui nem ao aplicar a D2.
- [x] Venda desfeita, rascunho, bonificada, compra não recebida e outra empresa (Tier 0) ficam de fora.

### US-FIN-117 · O dinheiro recebido ou pago no Financeiro passa pelo caixa aberto — **P1**

> owner: — · priority: p1 · status: done · type: story

**Implementado em:** `Modules/Financeiro/Services/Recursos/GavetaDaBaixa.php` · `app/Services/Sells/TurnoDoCaixa.php` · `database/migrations/2026_12_30_020000_add_fin_baixa_id_to_cash_register_transactions.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/GavetaDaBaixaContratoTest.php`

Só na empresa com `gaveta_completa` ligada. Vale para todo recebimento e pagamento em dinheiro do Financeiro: Lançamentos, aplicativo, acordo, mensalidade de associação, consulta, honorário e doação. O que veio de venda ou compra já passava pelo caixa e não passa duas vezes.

⚠️ **REGRA MESTRE — VALOR**: nada gravado muda; muda o esperado na gaveta a partir de ligar.

| Caixa aberto com 50,00 de troco | Esperado |
|---|---|
| recebe 100,00 em dinheiro no Financeiro | 150,00 |
| e paga 30,00 em dinheiro | 120,00 |
| recebe 70,00 no Pix | 50,00 |
| desfaz os 100,00 com o mesmo caixa aberto | 50,00 |
| função desligada | 50,00 |
| recebe 500,00 de sinal da OS, e ela vira venda no mesmo dia | 550,00 |
| caixa do dia seguinte, ou de outra pessoa, quando essa OS vira venda | 50,00 |

**Aceite:**
- [x] Entra no caixa aberto de quem recebeu, com nome próprio, fora das vendas; o fechamento não o lança como receita outra vez.
- [x] Caixa fechado não muda. Desfeito depois, sai do caixa aberto de quem desfaz, se houver.
- [x] Mais de um caixa aberto: com o caixa por loja, o da loja da venda; sem ele, o primeiro aberto.
- [x] O sinal que vira pagamento da venda não mexe em caixa nenhum; apagado na venda, sai só a parte dele.
- [x] Sem caixa aberto, recebe do mesmo jeito e o aviso diz. O caixa de outra pessoa e outra empresa (Tier 0) não mudam.

### US-FIN-118 · O motivo de desfazer no histórico, a alçada sem limite e a trilha em palavras — **P2**

> owner: — · priority: p2 · status: done · type: story

**Implementado em:** `Modules/Financeiro/Services/BaixaManual.php` · `Modules/Financeiro/Services/Recursos/DesfazerBaixa.php` · `Modules/Financeiro/Services/Rotinas/Alcada.php` · `Modules/Financeiro/Services/Rotinas/TrilhaFinanceira.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/HistoricoEAlcadaContratoTest.php` · `tests/js/financeiro-rotinas.test.tsx` · `tests/js/financeiro-unificado-usabilidade.test.tsx`

Do percurso das telas em 29/12/2026. Nenhum valor muda.

**Aceite:**
- [x] O motivo aparece no histórico da conta que voltou a ficar em aberto; desfeito um pedaço, com o valor que voltou, e o aviso cita essa conta a quem a vê (US-FIN-102).
- [x] "Tirar o limite" desfaz a alçada, com a permissão das regras da empresa; o que já esperava aprovação continua esperando, e a prévia avisa que quem lançou passa a poder aprovar.
- [x] A trilha guarda o motivo e a rotina feita, e mostra em palavras. O que já foi guardado não é regravado.
- [x] A busca de Lançamentos acha pelo número da compra; o cancelamento em lote separa receber de pagar; a tecla R respeita a aprovação.

### US-FIN-116 · Cobrança que o cliente já pagou não é cancelada — **P0**

> owner: — · priority: p0 · status: done · type: story

**Implementado em:** `Modules/PaymentGateway/Services/PaymentGatewayService.php` · `Modules/PaymentGateway/Exceptions/CobrancaJaPagaException.php` · `Modules/PaymentGateway/Services/CobrancaDoAppGateway.php` · `Modules/PaymentGateway/Listeners/LancarPagamentoDaCobrancaNaVenda.php` · `Modules/PaymentGateway/Jobs/CancelarCobrancasDaVendaJob.php`

**Testado em:** `Modules/PaymentGateway/Tests/Feature/CancelarCobrancaJaPagaContratoTest.php`

O aviso de pagamento pode chegar depois do pagamento. Antes de cancelar, o sistema pergunta ao banco. Vale em todas as empresas e em toda porta que cancela: aplicativo, Pix no caixa, venda cancelada, mensalidade, boleto reemitido e link de pagamento. Nenhum valor gravado muda.

| Situação no banco | Resultado |
|---|---|
| Em aberto | cancela no banco e aqui |
| Paga | recusa e nada muda; devolver o dinheiro é o estorno |
| Sem resposta | não cancela; dá para tentar de novo |
| Já cancelada | só grava aqui |
| Banco por arquivo | entra no próximo arquivo |

⚠️ **REGRA MESTRE — VALOR**: nenhum valor já gravado muda. Exemplo: venda de 100,00 cancelada, com a cobrança já paga no banco e o aviso chegando depois.

| O aviso chega | Resultado |
|---|---|
| Pagamentos da venda cancelada | nenhum |
| Situação da venda | cancelada, sem pagamento |
| Pagamentos sem destino, na Cobrança | 100,00, motivo "Venda cancelada" |
| Alerta da empresa | "Venda cancelada recebeu pagamento", um por venda |
| Venda que segue viva | 100,00, paga |

**Aceite:**
- [x] Paga no banco: nenhum pedido de cancelamento sai.
- [x] O aviso que entra durante o pedido vale: a cobrança continua paga.
- [x] Paga, recusada e sem resposta têm textos diferentes no aplicativo.
- [x] Na venda cancelada, a cobrança paga vira alerta e a outra é cancelada.
- [x] O pagamento que chega depois da venda cancelada vira pendência e alerta, uma vez só, também no boleto da conta e na cobrança já cancelada.
- [x] Dar como perda a mensalidade que o cliente já pagou é recusado com esse motivo.

### US-FIN-114 · A mesma dívida tem uma cobrança, e a que segura tem saída no computador — **P1**

> owner: — · priority: p1 · status: done · type: story

**Implementado em:** `Modules/Financeiro/Services/CobrancaAbertaDoTitulo.php` · `Modules/Financeiro/Services/CartaoParceladoDoTitulo.php` · `Modules/PaymentGateway/Services/CobrancaVivaDaDivida.php` · `Modules/PaymentGateway/Services/PaymentGatewayService.php` · `Modules/PaymentGateway/Services/CobrancaDoAppGateway.php` · `Modules/PaymentGateway/Services/Drivers/AsaasDriver.php` · `Modules/Financeiro/Http/Controllers/CobrancaNoBancoController.php` · `resources/js/Pages/Financeiro/Cobranca/_components/AcoesNoBanco.tsx`

**Testado em:** `Modules/Financeiro/Tests/Feature/UmaDividaUmaCobrancaContratoTest.php` · `tests/js/cobranca-cancelar.test.tsx`

⚠️ **REGRA MESTRE — VALOR**: nenhum valor já gravado muda. Uma dívida tem uma cobrança viva.

| Situação | Resultado |
|---|---|
| Conta de 90,00 com cartão sem resposta do Asaas, 40,00 recebidos e boleto pedido para os 50,00 | uma cobrança viva; o boleto só sai depois de cancelar o cartão |
| Conta de 90,00 com cartão vivo, juntada com outra de 10,00, e boleto pedido para o grupo | uma cobrança viva; o boleto do grupo só sai depois de cancelar o cartão |
| Cartão de 90,00 sem resposta do Asaas e boleto pedido no Inter ou na Cora | uma cobrança viva; quem recebeu o pedido é perguntado antes |
| Cobrança já apagada no painel do Asaas | cancela, depois de o Asaas confirmar que ela não existe |

**Muda para todas as empresas:** o botão de cancelar da Cobrança no computador, que o C6 já tem (UC-COB-34), vale em qualquer banco, para quem tem a permissão de cancelar no banco, a mesma do aplicativo. O resto só vale para quem pediu cartão em parcelas.

**Fica de fora:** boleto por arquivo não tem o botão, porque nele o cancelamento só vale quando o arquivo chega ao banco.

**Aceite:**
- [x] O restante de uma conta e o grupo que juntou contas respeitam o cartão que ficou na conta de antes.
- [x] O cartão sem resposta segura a cobrança de qualquer banco, e só o Asaas dizendo que ele não existe solta.
- [x] Cancelar pede permissão própria e motivo, e registra quem cancelou e por onde.
- [x] Chave de outra conta, Asaas fora do ar, já paga ou com parcela viva não soltam, e a mensagem diz por quê.
- [x] Multi-tenant Tier 0: cobrança de outra empresa responde 404 e o banco não é chamado.

### US-FIN-110 · ICMS-ST cobrado na venda não é receita na DRE, em todas as empresas — **P1**

> owner: — · priority: p1 · status: done · type: story

**Implementado em:** `Modules/Financeiro/Services/DreService.php` · `Modules/Financeiro/Services/RegrasDreDaEmpresa.php` · `Modules/Financeiro/Console/Commands/AplicarRegraD9Command.php`

**Testado em:** `Modules/Financeiro/Tests/Feature/IcmsStForaDaReceitaContratoTest.php`

ADR 0482 D9. ⚠️ **REGRA MESTRE — VALOR**: **ligada por padrão em todas as empresas, novas e antigas**, por decisão de [W] em 2026-12-29 ([ADR 0513](../../decisions/0513-icms-st-fora-da-receita-ligado-para-todas-emenda-0482.md)). Vale para todos os meses, porque a DRE é calculada na hora; nenhum título ou venda é alterado. `financeiro:aplicar-regra-d9 --business=N --de=AAAA-MM` mostra antes e depois; `--desligar` volta atrás numa empresa.

| Exemplo: produtos 1.000,00 + ST 132,00 | Desligada na empresa | Padrão |
|---|---|---|
| Receita bruta | 1.132,00 | 1.000,00 |
| Título a receber | 1.132,00 | 1.132,00 |

**Fora desta US:** o balancete e o plano de contas seguem somando o título cheio; a base do DAS; a venda paga no caixa com a D2 desligada (a receita dela vem do fechamento de caixa); as consultas por centro, por loja, do grupo e vendido × recebido, que somam o título direto e seguem com o ST. Mês fechado: a regra muda a DRE atual dele, e a consulta "guardado e agora" mostra a diferença.

**Aceite:**
- [x] Empresa que nunca escolheu já tem o ST fora da receita; o título continua cheio.
- [x] Desligada na empresa, a DRE volta a contar o ST; a regra de venda paga (D2) não muda de padrão.
- [x] Venda em parcelas abate o ST uma vez só.
- [x] A prévia não grava, confere a diferença por um segundo cálculo e avisa do ST que a regra não alcança.
- [x] Multi-tenant Tier 0: a chave e o ST de uma empresa não chegam à outra.
