---
id: requisitos-restaurante-briefing
module: Restaurante
status: em-construcao
status_nota: "Modules/Restaurante liberado pelo pacote restaurante_module (ADR 0503); telas no módulo, Blades saem em seguida"
updated_at: "2026-12-28"
owner: W
related_adrs:
  - '0104-processo-mwart-canonico-unico-caminho'
  - '0093-multi-tenant-isolation-tier-0'
  - '0503-restaurante-vira-modulo-emenda-0277'
---

# BRIEFING — `Restaurante`

> **Função única:** resumo executivo e índice. O BRIEFING aponta para os donos; não recopia RUNBOOK, charter, casos ou contratos de tela.
> **Contrato:** `scripts/memory-schemas/briefing.schema.json`.

## O que é

As telas de operação de restaurante: mesas, modificadores, reservas, cozinha e pedidos do atendente. Desde
2026-12-17 é o `Modules/Restaurante`, liberado por empresa pelo pacote `restaurante_module` e pela permissão
`restaurante.access` ([ADR 0503](../../decisions/0503-restaurante-vira-modulo-emenda-0277.md), decisão [W]
*"restaurante eu gostaria de deixar como um modulo"*, que substitui o "erradicar" da ADR 0277 §4).

## Estado atual

- **Pronto:** esqueleto do módulo (pacote, permissão, instalação, conexão com a Jana) — [US-REST-001](SPEC.md).
- **Pronto:** as 5 telas e os controllers moram no módulo, com as URLs de hoje, atrás do pacote; o menu tem o
  grupo RESTAURANTE (2026-12-22) com as telas ligadas em "Recursos do negócio", e as reservas no calendário da home vêm do
  módulo (US-REST-002). Sem o pacote, as telas respondem 403 e somem do menu.
- **Pronto (2026-12-28):** cada opção de adicional pode ter um insumo ligado, que a venda baixa do estoque
  (US-REST-004). Sem insumo ligado, nada muda. Cada empresa escolhe se o rascunho antigo
  baixa a quantidade do dia (padrão) ou a do cadastro atual, e a margem mínima conta venda e custo do adicional. O lucro bruto ainda não desconta o custo desse insumo.
- **Próximo:** as Blades saem e a versão React vira a única (US-REST-003). Tabelas e dados não mudam.
- **Estoque da cozinha** (2026-12-28, cada um com a sua chave por empresa, desligada): validade e etiqueta do preparo
  (US-ESTOQUE-050) e consumo real contra o da receita (US-ESTOQUE-051), em [`../Estoque/SPEC.md`](../Estoque/SPEC.md).
- **Uso medido em 2026-12-17 (90 dias, produção, só contagem):** zero reservas, zero vendas com mesa, garçom
  ou situação de cozinha, zero itens com modificador. Chaves de restaurante ligadas nas empresas 1, 2, 5 e 43;
  a 4 só com a de atendente, que o PDV e o relatório de atendentes usam.

## Portas canônicas

- **Herança geral:** [`../_Geral/BRIEFING.md`](../_Geral/BRIEFING.md)
- **Módulo:** [`SCOPE.md`](SCOPE.md) · [`SPEC.md`](SPEC.md)
- **Runbooks por tela:** [`RUNBOOK-mesas.md`](RUNBOOK-mesas.md) · [`RUNBOOK-reservas.md`](RUNBOOK-reservas.md) · [`RUNBOOK-cozinha.md`](RUNBOOK-cozinha.md) · [`RUNBOOK-pedidos.md`](RUNBOOK-pedidos.md)
- **Telas:** `Modules/Restaurante/Resources/js/Pages/Restaurante/` + charters/casos ao lado das Pages
- **Playbook de migração:** `prototipo-ui/cowork/Wagner/cowork-inbox/restaurante/playbook/00-INDICE.md`

## Decisões e riscos que exigem atenção

- `markLineOrderAsServed` não filtra o negócio da sessão (Tier 0) — ver [`RUNBOOK-pedidos.md`](RUNBOOK-pedidos.md) §10.
- Divergências de comportamento entre protótipo e Blade, pendentes de [W], ficam no §10 de cada RUNBOOK.

## Próxima ação verificável

- Smoke F4 de cada tela em biz=1 com a flag ligada (`flag:set useV2Restaurante<Tela> --biz=1`) — dono [W]; evidência: screenshot no PR da tela.

## Regra de manutenção

1. Mudou comportamento de uma tela: atualize o RUNBOOK, o charter e os casos dela; aqui só o ponteiro.
2. Tela nova do restaurante: acrescente o RUNBOOK na lista de portas.
