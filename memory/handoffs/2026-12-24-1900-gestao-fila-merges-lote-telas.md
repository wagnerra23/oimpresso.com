# 2026-12-24 19:00 BRT — Gestão da fila de merges (oito aprovados + lote de telas)

Pedido [W]: *"Pode fazer lotes de telas com agentes para cobrir todo sistema ? Pesquise se outra sessão já está fazendo algo e merge tudo que estiver pronto"*, depois *"Pode de todos"* para oito PRs.

## Estado MCP no momento do fechamento

`brief-fetch` (Brief #966, lido na abertura desta janela): cycle ativo **CYCLE-2026-W52** "Fila limpa + receita (21–27/12)", 4 dias restantes, 6 HITL pendentes do [W]. Os PRs desta leva não têm `Refs: US`.

## Mergeados

- **Os oito que o [W] aprovou:** #13264 #13346 #13347 #13348 #13350 #13356 #13357 #13406.
- **Lote sem valor nem estoque:** #13349 #13353 #13359 #13401 #13403 #13404 #13405 #13407 #13408 #13409.

Destaques:
- **#13356** cobrança cancelada que recebe pagamento vira pendência, não baixa. Lanes PaymentGateway e Financeiro verdes no head que entrou.
- **#13406** número digitado com ponto deixa de ser multiplicado por cem em quatro telas.
- **#13408** Nova OS e Editar OS na forma aprovada; **#13353** Veículos e a ficha.
- **#13264** religa o lembrete de acompanhamento do Crm (só compromisso futuro, uma vez, na hora marcada).

#13406 e #13408 mudam o aceite de casos críticos (UC-RMA-04 e UC-OED-20). O [W] autorizou no chat em 2026-12-24; o rótulo `uc-critico-W` não foi aplicado, e a autorização está na mensagem do merge.

## Pendências [W]

- Repor o crédito da OpenAI: `jana-ragas-canary.yml` falha e deixa "crons de governança vivos?" vermelho em todo PR. O `pr-critic` também não roda (erro 429).
- Entrar no oimpresso pelo Chrome (empresa 1) para o smoke em produção, só leitura. **Nenhuma tela desta leva foi conferida no ar.**

## Em voo / sem dono

- Oficina: faltam **Revisões** (tela nova) e **cadastrar/editar veículo**.
- `ValoresDaOs::CAMPOS` não inclui `falta_receber`: com a função `equipe` ligada, o mecânico veria esse valor em `OsRecursosController::resumo`. Funções desligadas por padrão. Precisa de PR próprio.
- Achados dos agentes, por confirmar: Devoluções emite NF-e e vale-troca em um clique, sem confirmar (`SellReturn/Ocorrencias/Index.tsx`); Restaurante marca pedido por GET com a checagem de permissão comentada (`OrderController`, `KitchenController`).
- Não foi verificado se algum registro real de RMA, ficha ou tributação ficou com valor cem vezes maior antes do #13406.
- `memory/governance/scorecards/funcoes/app-utils-productutil.yaml` está velho desde o #13375 e deixa o reporter de BRIEFING vermelho no main.
- `gitlab.com` limitou downloads (429, uma hora) e derrubou o `composer install` de uma checagem obrigatória; bastou reexecutar.
