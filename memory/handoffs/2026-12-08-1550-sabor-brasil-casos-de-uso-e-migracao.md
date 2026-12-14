---
date: "2026-12-08"
time: "1550 BRT"
slug: "sabor-brasil-casos-de-uso-e-migracao"
tldr: "Sabor Brasil (empresa 199, apelido Camargo no Delphi): casos de uso medidos no banco e 2 pedidos (P-258 fiscal, P-259 parcelas) no main. P-259 DESCARTADO pelo [W]: as parcelas migram como estão. Conserto do cliente nos títulos migrados no main. Faltam: boleto BB pela API, respostas do Ricardo/contador, aplicar cargas na 199 com aprovação."
decided_by: [W]
cycle: null
prs: [12099, 12114, 12115, 12116, 12122]
us: ["US-PG-014"]
next_steps:
  - "Boleto do Banco do Brasil pela API (US-PG-014): o driver não existe; é a maior trava da virada e não depende de nada"
  - "Levar ao Ricardo/contador as perguntas 1, 3 e 4 do §5 do estudo (a 2 não se aplica mais)"
  - "Aplicar na 199, só com aprovação [W] e antes→depois: ajuste fiscal dos produtos (--so-fiscal) e tabelas de preço; o --so-cliente do import-financeiro para ligar cliente aos títulos já migrados"
  - "P-258 (aviso da tributação fora da regra) só depois da resposta 1 do Ricardo"
related_adrs: ["0130-handoff-append-only-mcp-first", "0358-doutrina-de-teste-tenant-98-supersede-0101"]
---

# Handoff 2026-12-08 15:50 BRT — Sabor Brasil: casos de uso e migração

## TL;DR

O estudo de casos de uso do Sabor Brasil está no main e mede, no banco do Delphi, o que a
empresa usa: produto, venda, NF-e, financeiro e boleto. São 26 casos, cada um com UC, teste e veredito do CI.
O [W] descartou a revisão das parcelas esquecidas: elas migram do jeito que estão. O importador
financeiro agora acha o cliente do título.

## Estado dos PRs

| PR | O quê | Estado |
|---|---|---|
| #12099 | estudo `06-sabor-brasil/04-casos-de-uso.md` + P-258 (Tributação) + P-259 (Financeiro) | mergeado |
| #12114 | `import-financeiro.py` acha o cliente pela mesma `chave_legada` do importador de contatos; modo `--so-cliente` só liga `cliente_id` em título já migrado | mergeado |
| #12115 | implementação do P-259 (marca, comando, régua, filtro) | **fechado sem merge** (descartado) |
| #12116 | corte 30→90 dias nos documentos | mergeado, desfeito pelo #12122 |
| #12122 | P-259 descartado; corte de volta a 30; trilha guarda a história | mergeado |

## Decisões do [W] nesta sessão

- Tributação: um cliente pede tributação que o contador não aprovou e o dono emite assim mesmo.
  Virou o P-258: avisar e permitir marcar "exceção do cliente". O desenho está no estudo §3.
- Parcelas esquecidas: primeiro "revisão do Camargo", depois corte de 90, depois "como era antes"
  (30) e por fim **descartado**: as parcelas migram sem alteração nossa.
- "Camargo" é o apelido da instalação no Delphi. Quem decide é o dono, Ricardo.

## Medições que a próxima sessão não precisa refazer

- Banco vivo: `servidor-crm:D:\DadosClientes\Sabor Brasil\Dados\BANCO.FDB`. Esta máquina não tem o
  apelido `Camargo` no registro, então os importadores precisam de `path_override`. Na sessão foi usado
  um wrapper no scratchpad que troca o `read_registry_alias` pelo caminho.
- Produtos: 106 ativos no Delphi (o plano fala em 141 no oimpresso). 93 têm NCM válido e **só 3 têm
  CEST**: o `--so-fiscal` não resolve o aviso "ICMS-ST sem CEST" do tempero.
- Tabelas de preço (dry-run): 77 tabelas, 785 preços fixos, 3 em %, 41 sem tabela e 1 com preço final
  zero (decisão [W]). Divergência Delphi × cálculo: 0.
- Financeiro: dos 975 a receber, 924 têm pessoa cliente/fornecedor resolvível pelo conserto do #12114.

## Bloqueios

- **Leitura do MySQL de produção negada** pelo classificador de permissões nesta sessão. O antes→depois
  das cargas (regra mestre de valor) depende dela ou de o [W] rodar a consulta.
- MCP `oimpresso` desconectado nesta sessão (401): `brief-fetch`, `my-work` e `cycles-active` não rodaram.

## Ruído de CI conhecido (não é deste trabalho)

`governance script tests (advisory)` reprova pares novos da catraca de tabela que vêm do main:
`ComunicacaoVisual>Producao` (#12022) e `Financeiro>PaymentGateway`. Não bloqueia merge.

## Estado MCP no momento do fechamento

Não consultado: o servidor MCP `oimpresso` respondeu 401 a sessão inteira. O estado acima vem de
`gh pr view` às 15:50 BRT.
