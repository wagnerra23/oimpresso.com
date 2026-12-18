# 2026-12-18 07:45 BRT — Gestão da fila de merges (lotes 1–3 das sessões)

Pedido [W]: *"gerencie até o merge de todos"*, depois *"Todos sim"* e *"Pode ligar e pode Merge"*.

## Estado MCP no momento do fechamento

`brief-fetch` (Brief #934): cycle ativo **CYCLE-2026-W52** "Fila limpa + receita (21–27/12)", 3 dias restantes, 5 HITL pendentes do [W]. As 20 tasks das sessões dos lotes estão ligadas a esse cycle (`cycles-active` conferido durante a gerência). Fila medida por `npm run -s gerente:fila` (REST).

## Placar

| | Antes | Depois |
|---|---|---|
| PRs das sessões dos lotes 1–3 abertos | 33 | 0 |
| Mergeados por esta sessão | 0 | 33 |

Fila medida por `npm run -s gerente:fila`. Zero force-push, zero revert.

## Mergeados

#12665 #12670 #12673 #12674 #12675 #12676 #12678 #12679 #12681 #12682 #12683 #12684
#12687 #12689 #12690 #12691 #12692 #12693 #12694 #12696 #12698 #12699 #12701 #12702
#12703 #12705 #12706 #12707 #12708 #12714 #12715 #12716 #12718

Destaques:
- **#12693** KB v2 + fechamento do vazamento de documento restrito; no deploy `9fd2e8e0e0` (sucesso).
- **#12682** Blades de nova venda apagadas; **#12675** Blades da /documentacao apagadas.
- **#12701 #12703 #12705 #12706 #12708 #12707** Restaurante vira módulo (decisão [W]): esqueleto, telas, Cozinha/Pedidos só React, Mesas, Reservas, Modificadores. `module-surface --module Restaurante --check` OK no main.
- **#12707** mexe em preço de modificador: entrou com aprovação [W] explícita (regra de valor); antes→depois no corpo do PR, UC-MODIF-06.
- **#12715** comando `flag:default`; **#12716** consertou o main vermelho no Casos-coverage (vinha do #12666, fora das sessões).
- **#12702** RB: fatura cancelada cancela o título; flag `RB_TITULO_NO_FINANCEIRO` OFF.

## Feito fora do git (pelas sessões)

- `useV2VendasPedidoVenda` ligada nas 102 empresas (conferido com `isOn`); smoke biz=1: `/sales-order` em React, `?classico=1` abre as telas antigas.
- 20 tasks ligadas ao CYCLE-2026-W52.
- Padrão das 26 chaves (sem `useV2ProdutoCadastro`): **ainda desligado**. [W] escreveu "Pode ligar e pode Merge" na sessão coordenadora; a sessão das duplicadas recusou o repasse (OK de produção tem de vir escrito lá) e espera o [W]. O comando `flag:default` (#12715) já está no main.

## Pendências [W]

- Escrever "Pode ligar" na sessão das duplicadas para ligar o padrão das 26 chaves.

- Produtos nas biz 4, 199 e 235: só ligar depois que [W] avisar os clientes.

## Em voo / sem dono

- #12721: links dos charters do Restaurante com um `../` a menos (check `charter_refs_broken` vermelho no main).

- Smoke logado na biz=1 da `/kb` (redirecionamentos da v2, documento restrito escondido), /documentacao e rotas do Restaurante. Curl sem login só prova o 302 para `/login`.
- Cron `mv-metabolismo.yml` falhou no main em 17/12 15:57 UTC: deixa o check "crons de governança vivos?" vermelho em todo PR (não é required).
- Catraca de usabilidade acusa T6 em `/sells` (1→3 cliques) em PRs sem relação com Vendas: provável origem no main.
- `tests/js/cv-aceite-link.test.tsx` (UC-CVACE-04) instável no Vite build.
- Comparação do protótipo da KB precisa ser refeita contra a v2.
