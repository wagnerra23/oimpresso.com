---
dominio: Financeiro — títulos, baixas, caixa, conciliação (Modules/Financeiro + contas core)
fonte_unica: este arquivo é a fonte canônica do vocabulário FINANCEIRO (ADR 0264 G-4, Onda Q3)
gate: dominio:check (scripts/domain-dict-guard.mjs) — enum ⇔ bloco `json` abaixo
owner: wagner
related_adrs: [0264-governanca-executavel-trio-dominio-e2e, 0175-conta-bancaria-opcional]
---

# Dicionário de domínio — Financeiro

> **Fonte única do vocabulário financeiro** (Onda Q3). Grounded nas migrations REAIS de
> `Modules/Financeiro` + tabelas de conta do core. O fio canônico (provado por
> `RetencaoLoopE2ETest`, UC-F01..03): **venda → título a receber → baixa → caixa**.

## Conceitos-chave (PT-BR canônico)

- **Título** = `fin_titulos` (`tipo ∈ {receber, pagar}`) — TODA obrigação tem título; venda a
  prazo GERA título (`origem=venda`) via Observer, nunca por digitação manual duplicada.
- **Baixa** = `fin_titulo_baixas` — o "recebi/paguei". Baixa total quita
  (`status=quitado`, `valor_aberto=0`); parcial deixa `status=parcial`.
- **Caixa** = `fin_caixa_movimentos` (`tipo ∈ {entrada, saida, ajuste, transferencia}`) —
  a baixa REGISTRA o movimento (`origem_tipo=titulo_baixa`); caixa não se edita direto.
- **Conciliação** = casar `fin_extrato_lancamentos`/`fin_bank_statement_lines`
  (`pendente → sugerido → conciliado`, ou `ignorado`) com títulos/baixas.
- **Retenção** (`meio_pagamento=retencao`) = baixa do ISS/PIS/COFINS/CSLL que o tomador reteve
  na NFS-e (US-FIN-072, decisão [W] 2026-10-20): o título mantém o bruto e a retenção o quita em
  parte, sem movimento de caixa. Nasce de um pagamento `retencao` na venda (transaction_payments).
- **Perda** (`meio_pagamento=perda`) = baixa do título a receber que nunca será pago (decisão [W]
  2026-12-18): quita o título sem conta bancária e sem dinheiro; vai para a DRE como despesa
  "Perdas com clientes" no mês da baixa. Fica fora de recebido/pago por `TituloBaixa::semPerda` (onde a compensação contava) ou `MEIOS_SEM_CAIXA` (onde ela já ficava fora); a regra da compensação não mudou.
- **Desconto concedido** (`meio_pagamento=desconto`) = a parte do título a receber que o cliente não
  pagou por desconto dado no recebimento (decisão [W] 2026-12-22; ex.: a sobra de centavos do desconto
  em % da venda). Quita o título e conta para a situação da venda, mas não é dinheiro: fica fora do
  caixa (`MEIOS_FORA_DO_CAIXA`), do recebido/pago (`MEIOS_NAO_RECEBIDOS`, via `semPerda`), do DAS e da
  exportação contábil. Vai para a DRE como dedução "Descontos concedidos" no mês da baixa. Não confundir
  com a coluna `fin_titulo_baixas.desconto`, que só a importação do legado preenche.
- **Vale da troca** (`meio_pagamento=vale`) = o crédito da devolução usado para pagar outra venda. Quita o
  título, mas o dinheiro já entrou na primeira venda: fica fora do caixa, do recebido e do DAS. Nasce do
  pagamento com vale na venda; ninguém escolhe essa forma ao criar um lançamento.
- **Classe de custo** = `fin_planos_conta.classe_custo` (`fixa` | `variavel` | nula = fora) — usada
  só no custeio RKW e no ponto de equilíbrio (US-FIN-070); não confundir com `natureza`
  (débito/crédito) nem com `dre_linha` (agrupamento da DRE).
- **Estorno** é de PAGAMENTO/baixa (financeiro); **devolução** é de mercadoria (vendas.md).
- **Sinônimos proibidos**: "conta a receber/pagar" como TABELA (canônico: título; "contas a
  receber" só como NOME DE TELA/visão); "duplicata" (não existe no schema); "quitação
  parcial" (canônico: baixa parcial).

## Enums canônicos (machine-checked por `dominio:check`)

```json
{
  "module": "Financeiro",
  "migrations_paths": ["Modules/Financeiro/Database/Migrations", "database/migrations"],
  "tables_scope": ["fin_bank_statement_lines", "fin_boleto_remessas", "fin_caixa_movimentos", "fin_categorias", "fin_extrato_lancamentos", "fin_planos_conta", "fin_titulo_baixas", "fin_titulos", "accounts", "account_transactions"],
  "code_paths": ["Modules/Financeiro/Http", "Modules/Financeiro/Services", "Modules/Financeiro/Models", "Modules/Financeiro/Observers", "Modules/Financeiro/Jobs"],
  "vocab": {
    "fin_cobrancas.tipo": ["boleto", "pix_cob", "pix_cobv", "pix_recv", "card"],
    "transactions.type": ["sell", "purchase", "expense", "sell_return", "opening_balance", "payroll", "purchase_return", "expense_refund"],
    "products.type": ["single", "variable", "combo"],
    "transactions.status": ["received", "pending", "ordered", "draft", "final"],
    "transactions.sub_type": ["repair", "bonificacao"],
    "cobrancas.status": ["pending", "emitida", "paga", "vencida", "cancelada", "erro"],
    "cash_registers.status": ["open", "close"],
    "rb_subscriptions.status": ["trialing", "active", "past_due", "paused"]
  },
  "enums": {
    "fin_titulos.tipo": ["receber", "pagar"],
    "fin_titulos.status": ["aberto", "parcial", "quitado", "cancelado"],
    "fin_titulos.origem": ["manual", "venda", "compra", "despesa", "recurring", "folha", "caixa"],
    "fin_titulos.forma_pagamento": ["dinheiro", "pix", "boleto", "cartao_credito", "cartao_debito", "transferencia", "cheque", "compensacao", "outro"],
    "fin_titulos.aprovacao_status": ["pendente", "aprovado", "rejeitado"],
    "fin_titulo_baixas.meio_pagamento": ["dinheiro", "pix", "boleto", "cartao_credito", "cartao_debito", "transferencia", "cheque", "compensacao", "outro", "retencao", "perda", "desconto", "vale"],
    "fin_caixa_movimentos.tipo": ["entrada", "saida", "ajuste", "transferencia"],
    "fin_categorias.tipo": ["receita", "despesa", "ambos"],
    "fin_planos_conta.tipo": ["ativo", "passivo", "patrimonio", "receita", "despesa", "custo"],
    "fin_planos_conta.natureza": ["debito", "credito"],
    "fin_planos_conta.classe_custo": ["fixa", "variavel"],
    "fin_extrato_lancamentos.origem": ["api", "ofx", "manual"],
    "fin_extrato_lancamentos.status": ["pendente", "sugerido", "conciliado", "ignorado"],
    "fin_bank_statement_lines.tipo": ["credit", "debit", "fee", "transfer", "unknown"],
    "fin_bank_statement_lines.status": ["pendente", "sugerido", "conciliado", "ignorado"],
    "fin_boleto_remessas.status": ["gerado_mock", "gerado", "enviado", "registrado", "pago", "vencido", "cancelado"],
    "accounts.account_type": ["saving_current", "capital"],
    "account_transactions.type": ["debit", "credit"],
    "account_transactions.sub_type": ["opening_balance", "fund_transfer", "deposit"]
  }
}
```

### Nota de fronteira

`transactions.payment_status` (paid/due/partial) é da espinha de VENDAS ([vendas.md](vendas.md));
o Financeiro deriva o estado do TÍTULO a partir dele via Observer — drift entre os dois é bug
(classe auditada pelo `financeiro-bridge-auditor`).

`transactions.status`, `transactions.sub_type` e `cobrancas.status` são de VENDAS e do PaymentGateway;
estão no `vocab` porque a conferência do dinheiro (`ConferenciaDoDinheiro`) lê essas colunas, sem gravar.
`cash_registers.status` é da gaveta de Vendas e `rb_subscriptions.status` é de Assinaturas: as funções do Financeiro só leem.
