---
id: requisitos-payment-gateway-sdd-baixa-de-cobranca-v1-0
slug: payment-gateway-sdd-baixa
title: "SDD — Baixa de cobrança (domínio PaymentGateway)"
type: sdd
module: PaymentGateway
status: ativo
owner: W
version: 1.0.0
last_updated: "2026-12-22"
related_docs:
  - SPEC.md
  - BRIEFING.md
  - SCOPE.md
  - CONTRACTS.md
  - RUNBOOK-operacao-cobranca.md
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
  - 0170-paymentgateway-extracao-camada-cobranca
  - 0264-governanca-executavel-trio-dominio-e2e
  - 0351-sdd-from-source
  - 0358-doutrina-de-teste-tenant-98-supersede-0101
related_us:
  - US-PG-003
  - US-PG-005
  - US-PG-006
  - US-PG-008
---

# SDD — Baixa de cobrança (domínio PaymentGateway)

> Como uma cobrança emitida vira **paga** e o que acontece depois em cada módulo. Emissão, cadastro de
> credencial e TEF ficam fora deste documento. A recorrência tem o seu:
> [SDD de cobrança recorrente](../RecurringBilling/SDD-cobranca-recorrente-v1.0.md).

## 0. Base empírica 🖐 curado (2026-12-22)

- Fonte: leitura do código em `origin/main` no commit `dae526b21d` e a auditoria do módulo de 2026-11-19.
- A auditoria achou os caminhos de baixa sem descrição única, e o SPEC e o `SCOPE.md` discordam sobre
  qual deles baixa o Pix do Inter em produção (ver F2).
- **Não medido aqui:** volume por caminho em produção e o valor das variáveis de ambiente de produção.
  Os padrões citados são os dos arquivos de config.
- Não há fonte Delphi ou Blade equivalente: o módulo nasceu no Laravel (ADR 0170). A única herança do
  legado é o casamento de boletos migrados (F6).

## 1. Visão geral ⚙️ derivado

Existe **um evento de chegada**, `CobrancaPaga`, e vários caminhos até ele. Quem grava "paga" é quase
sempre `ReconciliarCobrancaService::marcarPaga`; o retorno CNAB tem gravação própria, com as mesmas travas.

| # | Caminho | Gatilho | Quem grava | Valor vem de | Ligado por padrão |
|---|---|---|---|---|---|
| F1 | Aviso genérico | webhook do banco | `ConferirCobrancaDoAvisoJob` → `marcarPaga` | consulta ao banco | sim |
| F2 | Pix do Inter | webhook em `/webhooks/inter/{credentialId}` | `ProcessarWebhookPixInterJob` → `marcarPaga` | aviso assinado | sim |
| F3 | Conferência agendada | cron | comandos `inter-*` → `marcarPaga` | consulta ao banco | Pix sim; boleto só com empresa na lista |
| F4 | Retorno CNAB | arquivo enviado na tela | `CnabRetornoProcessor` | arquivo do banco | sim |
| F5 | Aviso órfão | cron | `RetryOrphanWebhookJob` → `marcarPaga` | valor **da cobrança** | **não** |
| F6 | Recebimentos do Inter | cron diário | `InterImportarRecebimentosCommand` | consulta ao banco | sim, empresa por config |
| F7 | Pix Automático | webhook BCB | `ProcessarWebhookBcbPixJob` → `marcarPaga` | valor **da cobrança** | **não** |
| F8 | Consulta pelo app | usuário | `CobrancaDoAppGateway::consultar` → `marcarPaga` | consulta ao banco | sim |

O F6 é a exceção: não toca `cobrancas` nem dispara `CobrancaPaga`; ele cria ou baixa título no Financeiro.

## 2. Público-alvo ⚙️ derivado

Quem depende disto: quem cuida do financeiro da empresa (envia o retorno, confere pendências) e o
atendente que vê a venda virar paga. Personas não foram validadas pelo [W] neste documento: ⬜.

## 3. Governança aplicável ⚙️ derivado

- **Valor (regra mestre):** todo caminho mexe em dinheiro. Mudança aqui exige duas provas e tabela antes→depois.
- **Tier 0 ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)):** fila, cron e webhook não
  têm sessão. O `business_id` vai no construtor do job ou sai da credencial, e filtra toda consulta.
- **Trilha:** `gateway_webhook_events`, `inter_webhook_log` e `cnab_retorno_uploads` só crescem; update só
  nas colunas de processamento.
- **LGPD:** o payload vai ao log já redigido pelo `PiiRedactor`.

## 4. Design system ⚙️ derivado

Só há uma tela neste domínio, `Settings/PaymentGateways/CnabRetorno`. A lei dela é o charter ao lado do `.tsx`.

## 5. Arquitetura ⚙️ derivado

### 5.1 Visão em camadas

```
banco ── aviso ────────► controllers Webhooks/* ──► WebhookProcessor ──► gateway_webhook_events
      ── aviso Pix ────► InterPixWebhookController ───────────────────► inter_webhook_log
      ◄─ consulta ───── ConferirCobrancaDoAvisoJob · comandos inter-* · CobrancaDoAppGateway
      ── arquivo .ret ► tela CnabRetorno ──► cnab_retorno_uploads ──► CnabRetornoProcessor
                                    │
                                    ▼
              cobrancas.status = 'paga'  +  valor pago, data e forma
                                    │
                               CobrancaPaga
        ┌───────────────┬───────────┴──────────┬─────────────────────┐
   venda (PG)       Financeiro          RecurringBilling         Superadmin
```

Os jobs de webhook rodam na fila `paymentgateway`, drenada por um worker próprio agendado em
`app/Console/Kernel.php`. O `CnabRetornoProcessor` usa a fila padrão.

### 5.2 Modelo de dados (núcleo)

| Tabela | Papel | Trava contra repetição |
|---|---|---|
| `cobrancas` | a cobrança; `origem_type` + `origem_id` dizem de onde nasceu | linha travada com `lockForUpdate` antes de decidir |
| `gateway_webhook_events` | todo aviso genérico recebido | único por empresa, gateway e id do evento |
| `inter_webhook_log` | aviso de Pix do Inter | único por credencial e `txid` |
| `cnab_retorno_uploads` | cada arquivo enviado e seus contadores | — |

Todas têm `business_id`. Origens que os ouvintes tratam: `sale`, `fin_titulo`, `invoice`, `subscription_license`.

### 5.3 Fluxos críticos

**F1 — Aviso genérico (Inter, C6, Asaas, Cora, Sicredi, Sicoob, Pagar.me).**
1. O controller resolve a credencial da empresa e valida a origem; sem credencial ou sem prova → `401`.
2. `WebhookProcessor::handle` tenta ligar o aviso à cobrança (`CobrancaWebhookResolver`) e grava o evento.
   Falha ao ligar não impede a gravação.
3. Aviso repetido bate na chave única e responde `200` com `duplicate`, sem efeito.
4. Aviso novo e ligado enfileira `ConferirCobrancaDoAvisoJob`.
5. O job **pergunta ao banco** e só marca paga se o banco disser. O nome do evento não decide nada, então
   um aviso forjado causa no máximo uma consulta.
6. Banco fora do ar: três tentativas; o aviso segue sem `processed_at`.

O aviso de Pix Automático do BCB usa a mesma tabela, mas segue o F7.

**F2 — Pix do Inter.** `InterPixWebhookController` grava uma linha por Pix e enfileira
`ProcessarWebhookPixInterJob`, que acha a cobrança por credencial e `txid`. O valor é o do aviso; sem ele,
o da cobrança. Sem cobrança correspondente, a linha vira `titulo_nao_encontrado` e **não é tentada de
novo**: quem cobre esse caso é o F3.

⚠️ Este caminho **pode não estar recebendo avisos**. O SPEC registra que a URL não está cadastrada no Inter
(US-PG-005) e que o Inter se autentica por mTLS, não pelo header que o código exige (US-PG-006): um aviso
real levaria `401`. O SPEC manda manter o F3 como caminho primário; o `SCOPE.md` diz que a quitação em
produção corre por aqui. Qual dos dois vale hoje só se confirma contando linhas de `inter_webhook_log` em
produção, o que não foi feito neste documento.

**F3 — Conferência agendada.**
- `paymentgateway:inter-reconcile-pix`, a cada 10 minutos: cobranças Pix `emitida` de credencial Inter ativa.
- `paymentgateway:inter-conferir-boletos`, de hora em hora: só para as empresas de
  `fiscal.boleto_fatura_recorrente_business_ids` (lista vazia = não roda). Completa linha digitável e Pix,
  marca os pagos e cancela os expirados.

**F4 — Retorno CNAB.** Em `dae526b21d`, enviar o arquivo já enfileira o processador. Com os PRs
[#13062](https://github.com/wagnerra23/oimpresso.com/pull/13062) e
[#13120](https://github.com/wagnerra23/oimpresso.com/pull/13120), enviar só guarda e mostra a prévia, e a
confirmação enfileira, uma vez por arquivo.

| Ocorrência | Efeito na cobrança | Evento |
|---|---|---|
| liquidada | `paga`, com o valor recebido; já paga → nada | `CobrancaPaga`; se estava cancelada, `CobrancaCanceladaPaga` |
| baixada sem pagamento | `cancelada`; paga ou cancelada → nada | `CobrancaCancelada` |
| entrada | `emitida`; já paga → nada | `CobrancaVencida`, se o vencimento passou |
| outras | nada | — |

**F5 — Aviso órfão.** Aviso que chegou antes de a cobrança ser gravada. O job religa eventos entre 1h e 24h
de idade, até 50 por rodada, e só trata como pago nome de evento com `paid`, `received`, `confirmed` ou
`pix_recebido` como palavra inteira. Depende de `PAYMENTGATEWAY_RETRY_ORPHAN_WEBHOOKS_ENABLED`.

**F6 — Recebimentos do Inter.** Boletos pagos no Inter que o oimpresso não emitiu. Pula os emitidos aqui,
baixa o título migrado do Delphi quando casa sem ambiguidade (`BaixaDeBoletoMigrado`) e, senão, cria título
quitado. Diferença acima de 10% fica para conferência humana.

**F7 — Pix Automático.** A notificação não traz valor: usa o da cobrança, que o pagador não pode alterar.
Depende de `RB_COBRAR_PIX_AUTOMATICO`; desligado, o evento fica gravado sem `processed_at`.

**F8 — Consulta pelo app.** Mesmo código que o job do F1 usa, acionado pela pessoa.

### 5.4 Depois do `CobrancaPaga`

| Ouvinte | Age quando | O que faz | Recusa |
|---|---|---|---|
| `LancarPagamentoDaCobrancaNaVenda` | `sale`, fora da empresa dona do SaaS | cria o pagamento na venda e atualiza o status | valor maior que o saldo em aberto; vai ao log |
| `OnCobrancaPagaCreateFinanceiroTitulo` | `fin_titulo`, qualquer empresa | baixa o título; excedente vira juros; depois lança na venda, se o título é de venda | título quitado, cancelado ou sem conta → pendência "pagamento sem destino" |
| idem | demais origens, só na empresa dona do SaaS | cria título quitado e baixa | sem conta: título fica aberto |
| `MarcarFaturaPagaDaCobranca` | `invoice`, com `RB_MARCAR_FATURA_PAGA_POR_COBRANCA` (padrão desligado) | fatura `paid` e `InvoicePaid` | pagou menos que a fatura |
| `OnCobrancaPagaUpdateSubscription` | `subscription_license` | aprova a assinatura e desbloqueia a empresa | valor diferente do cobrado |

**A ordem importa no `fin_titulo`:** a baixa do título vem antes do pagamento na venda, porque a venda paga
cancela o título. Por isso o Financeiro chama `depoisDaBaixaDoTitulo()` e o ouvinte da venda ignora essa
origem no evento.

`SalvarCartaoDaCobrancaPaga` também escuta o evento, mas só guarda o token do cartão.
`CobrancaVencida` tem um ouvinte, `OnCobrancaVencidaBloqueaSubscription`. `CobrancaCancelada` não tem nenhum.

### 5.5 Onde os caminhos divergem

1. **F4 não passa por `marcarPaga`.** O evento sai depois do commit; em `marcarPaga` sai dentro da transação.
   Se um ouvinte síncrono falha, no F4 a cobrança continua paga; nos outros, a marcação volta.
2. **F4 não quita o título de `origem = manual` ligado à cobrança**, que `marcarPaga` quita.
3. **Cobrança cancelada que recebe pagamento** — decidido pelo [W] em 2026-12-23: vira pendência no Financeiro.
   F1, F2, F4 e F7 gravam o valor na cobrança e disparam `CobrancaCanceladaPaga` no lugar do `CobrancaPaga`; nada é
   quitado sozinho. F3 e F8 não consultam cobrança cancelada, e F5 (desligado) não a marca.
4. **Valor pago diferente do cobrado:** cada ouvinte tem a sua regra (5.4). Não há política única.

## 6. Casos de uso ⚙️+🖐 — agente propõe, **[W] confere**

`✅` = há teste com este comportamento numa lane do CI. O teste cita o UC de origem, não o CU deste documento.

#### CU-PG-01 — Baixar pelo aviso do banco `[must]` `[V0]` `[T0]` ✅
*Dado* uma cobrança emitida; *quando* chega um aviso autêntico; *então* o sistema pergunta ao banco e baixa com o valor dele.
1. `[V0]` valor e data gravados são os do banco.
2. `[must]` o banco diz "não pagou" → nada muda.
3. `[must]` aviso repetido não gera segunda conferência.
4. `[must]` banco fora do ar → cobrança intacta e aviso pendente.
5. `[T0]` aviso de uma empresa não toca cobrança de outra.

Prova: `AvisoDoBancoDaBaixaTest` (UC-COB-13).

#### CU-PG-02 — Marcar paga uma vez só `[must]` `[V0]` `[T0]` ✅
*Dado* dois caminhos chegando juntos; *quando* ambos tentam marcar; *então* há um único `CobrancaPaga`.
1. `[V0]` a decisão sai da linha travada no banco, não da cópia em memória.
2. `[V0]` a venda recebe um pagamento, não dois.
3. `[V0]` ouvinte síncrono que falha desfaz a marcação (via `marcarPaga`).

Prova: `ReconciliarCobrancaServiceTest`, `CobrancaPagaPonteAtomicaContratoTest`.

#### CU-PG-03 — Conferir no banco sem aviso `[must]` `[V0]` `[T0]` ✅
*Dado* um Pix pago cujo aviso não chegou; *quando* o cron roda; *então* a cobrança é baixada com o valor do banco.
1. `[must]` simulação (`--dry-run`) não grava.
2. `[must]` credencial inativa é ignorada.
3. `[must]` erro do banco deixa a cobrança intacta e o comando falha.

Prova: `InterReconcilePixCommandTest`, `InterBoletoAssincronoContratoTest` (UC-RBFAT-25).

#### CU-PG-04 — Aplicar o retorno CNAB `[must]` `[V0]` `[T0]` 🟡
*Dado* um arquivo de retorno; *quando* ele é aplicado; *então* cada cobrança segue a tabela do F4.
1. `[V0]` o mesmo arquivo duas vezes gera um único `CobrancaPaga`.
2. `[must]` entrada depois da liquidação não reabre a cobrança.
3. `[T0]` nosso número de outra empresa não é tocado.
4. `[V0]` prévia e confirmação antes de aplicar: 🟡 nos PRs #13062 e #13120 (UC-PGCNAB-11 e 12).

Prova: `CnabRetornoProcessorTest` (UC-PGCNAB-01 a 07).

#### CU-PG-05 — Recuperar aviso órfão `[should]` `[V0]` `[T0]` ✅
1. `[V0]` estorno e "não pago" nunca viram baixa.
2. `[V0]` cobrança já paga não redispara; cancelada não volta.
3. `[must]` fora da janela de 1h a 24h, nada acontece.

Prova: `RetryOrphanWebhookJobTest`. O comportamento está provado; o agendamento está desligado.

#### CU-PG-06 — Pagamento chega à venda `[must]` `[V0]` `[T0]` ✅
1. `[V0]` o valor lançado é o recebido, uma vez.
2. `[V0]` valor maior que o saldo não é lançado; fica em "Pagamentos sem destino" (UC-FBT-18).
3. `[T0]` cobrança de outra empresa nunca paga a venda.

Prova: `RetornoDoBancoPagamentoNaVendaContratoTest` (UC-PCLIB-08).

#### CU-PG-07 — Pagamento chega ao título `[must]` `[V0]` `[T0]` ✅
1. `[V0]` boleto do título baixa esse título e não cria outro.
2. `[V0]` boleto de título de venda não conta o dinheiro duas vezes.
3. `[must]` pagamento sem destino vira pendência visível.

Prova, no Financeiro: `BoletoDoTituloPagoContratoTest`, `BoletoDoTituloPagaAVendaContratoTest` (UC-COB-14), `PagamentoSemDestinoContratoTest`.

### 6.4 Non-Goals

⬜ Só o [W] preenche.

## 7. Requisitos não-funcionais ⚙️ derivado

- O webhook responde `200` depois de gravar o aviso, sem esperar o banco: a conferência vai para a fila.
- Jobs de webhook e CNAB: 3 tentativas. Os crons usam `withoutOverlapping`.
- Limite de taxa nos webhooks: no PR [#13014](https://github.com/wagnerra23/oimpresso.com/pull/13014).

## 8. Qualidade e rollout ⚙️ derivado

- MySQL: `.github/workflows/paymentgateway-pest.yml`. SQLite: `.github/ci-sqlite-pest.list`, onde roda o `CnabRetornoProcessorTest`.
- Testes nas empresas fictícias 98 e 99 ([ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)).
- Operação, chaves e aviso órfão: [RUNBOOK-operacao-cobranca](RUNBOOK-operacao-cobranca.md).

## 9. Riscos e dívidas 🖐 curado (2026-12-22)

| Risco | Efeito | Situação |
|---|---|---|
| As quatro divergências do 5.5 | o mesmo pagamento tem efeito diferente conforme o caminho | aberto; item 3 resolvido em 2026-12-23, item 4 pede decisão do [W] |
| Autenticação do aviso Pix do Inter (US-PG-006) | o aviso pode não ser aceito; o F3 cobre | aberto |
| F5 usa o valor da cobrança | juros ou desconto se perderiam se fosse ligado | desligado |
| Fora do Inter não há conferência agendada | aviso perdido de outro banco só se resolve pela consulta manual | aberto |
| `CobrancaVencida` só sai do retorno CNAB | assinatura cobrada por API não é bloqueada por este evento | aberto |

## 10. Roadmap 🖐 curado

A prioridade é do [W]. As US pendentes vivem no [SPEC](SPEC.md); este documento não repete a lista.

## 11. Referências ⚙️ derivado

- [CONTRACTS](CONTRACTS.md) (contrato e eventos) · [SCOPE](SCOPE.md) · [BRIEFING](BRIEFING.md)
- Tela: `Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/CnabRetorno.charter.md` e `.casos.md`

## Changelog

- **1.0.0 (2026-12-22)** — primeira versão, derivada do código (auditoria PaymentGateway 2026-11-19, item 5.3).
