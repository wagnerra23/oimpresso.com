---
date: "2026-12-23"
time: "12:08 BRT"
slug: financeiro-baixas-parcial-desconto-concedido
tldr: "Pagamento parcial ao salvar a venda agora gera baixa no Financeiro (#12904); as 13 vendas da ROTA LIVRE sem baixa foram corrigidas com --apply aprovado pelo [W] em 2026-12-22. O tipo de baixa 'desconto concedido' e o comando que abate a sobra de centavos estão no main e em produção (#13299). A simulação das 7 vendas com centavos em aberto saiu e espera a aprovação do [W] no issue #13315; nada foi gravado."
decided_by: [M]
cycle: null
prs: [12904, 13299, 13241]
us: []                    # casos: UC-FDC-01..04 (Financeiro/Unificado), UC-PCAD-38 (Produto/Create)
next_steps:
  - "Issue #13315: esperar o [W] aprovar ou recusar o abatimento como desconto nas 7 vendas da empresa 4. A [M] não autorizou. Só gravar (--apply) com o OK do [W], e conferir por SQL: 7 títulos 'quitado' e 7 vendas 'paid'"
  - "Vendas 81958 e 82042 seguem fora da correção das baixas (decisão já registrada); não incluir no abatimento"
  - "Token do MCP oimpresso nesta máquina foi rejeitado (401): atualizar, senão nenhuma tarefa nova entra por aqui"
  - "Checks advisory vermelhos herdados do main: watchdog de cron (agenda-vigia de 2026-12-22 falhou) e CSS size ratchet (fiscal-cockpit.css +6, cowork-compras-bundle.css +3); são dos donos desses arquivos"
related_adrs: ["0130-handoff-append-only-mcp-first", "0093-multi-tenant-isolation-tier-0", "0358-doutrina-de-teste-tenant-98-supersede-0101"]
---

# Handoff 2026-12-23 12:08 BRT — Financeiro: baixas de pagamento parcial e desconto concedido

## TL;DR

- **#12904 (no main, 2026-12-21):** o pagamento parcial informado ao salvar a venda passou a gerar baixa no Financeiro. Comando `financeiro:baixar-pagamentos-sem-baixa` para o passivo.
- **13 vendas da ROTA LIVRE corrigidas** em 2026-12-22, com simulação mostrada e `--apply` aprovado pelo [W]; conferido por SQL.
- **#13299 (no main e em produção, 2026-12-23):** meio de baixa `desconto` (não entra em caixa, conta como recebido para a situação da venda, linha "Descontos concedidos" nas deduções do DRE, fora da exportação contábil) e o comando `financeiro:abater-sobra-como-desconto` (simula por padrão, exige `--business` e `--transacao`, limite padrão de 5 centavos, idempotente).
- **Simulação das 7 vendas** (82530, 82550, 87088, 87158, 87198, 87350, 87417) feita em produção e confirmada por SQL: 1 a 4 centavos em cada, 11 no total, todas iriam de parcial para paga. **Nada gravado.** A decisão está com o [W] no issue #13315.
- **#13241 (Produto, duplicar sem SKU, UC-PCAD-38):** mergeado; resolvi 3 conflitos com o main sem trocar de branch e ajustei o teste `produto-grade.test.tsx`.

## Pegadinhas desta sessão

- O merge pela conta SupportWR foi recusado pelo GitHub ("a política do branch proíbe") com os 47 checks obrigatórios verdes; o [W] mergeou pela conta dele. Não usar `--admin`.
- Conflito do `_STATUS-GENERATED.md` do Produto: quando os dois lados têm o mesmo total, o git junta sem conflito e o total sai errado. Somar à mão os casos dos dois lados.
- Comando de valor em produção: sempre simular, conferir por SQL (total da venda × pagamentos × baixas sem estorno) e mostrar antes→depois antes de qualquer `--apply`.

## Estado MCP no momento do fechamento

> As tools MCP do oimpresso **não responderam nesta sessão**: o servidor recusou a credencial desta máquina (HTTP 401, "Header Authorization ausente ou inválido"). Não há saída de `cycles-active`, `my-work` nem `decisions-search` para colar. O que segue é o que foi medido por outro caminho.

### cycles-active
```
indisponível (MCP 401). Pelo brief diário (#963) carregado no início da sessão:
CYCLE-2026-W52 "Fila limpa + receita (21–27/12)", 4 dias restantes.
```

### my-work
```
indisponível (MCP 401). Nenhuma task MCP foi criada nem atualizada nesta sessão.
A pendência para o [W] foi registrada como issue no GitHub: #13315.
```

### Estado medido no git e no GitHub
```
#12904 MERGED 2026-12-21 · #13241 MERGED 2026-12-23 11:30 UTC · #13299 MERGED 2026-12-23 11:33 UTC
Produção em b0dee0afe4 após o deploy; comando financeiro:abater-sobra-como-desconto listado;
migração 2026_12_22_120000_add_desconto_to_fin_titulo_baixas_meio_pagamento: Ran.
Issue #13315 aberto, atribuído a wagnerra23.
```
