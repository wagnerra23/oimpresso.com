---
page: /vendas/devolucoes/por-causa
component: resources/js/Pages/SellReturn/PorCausa/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-10"
last_run: "2026-12-10"
parent_module: Sells
runbook: memory/requisitos/Sells/RUNBOOK-devolucoes-por-causa.md
alcance:
  rota: /vendas/devolucoes/por-causa
  rota_nome: vendas.devolucoes.por_causa
  permission: access_sell_return | access_own_sell_return
  menu_hook: resources/js/Pages/SellReturn/Ocorrencias/Index.tsx (botão "Por causa" no cabeçalho)
tier: B
charter_version: 1
related_us: [US-SELL-066]
---

# Charter — Devoluções por causa (`/vendas/devolucoes/por-causa`)

> Relatório só de leitura das devoluções de venda por causa (setor responsável). Fecha o item
> "relatório geral por causa" da comparação com o mercado (2026-12-09). A causa é a mesma da aba
> Rastro (`RazaoDaDevolucao::partesPorOcorrencia`); as somas são do servidor
> (`App\Domain\Devolucao\Services\RelatorioDevolucaoPorCausa`).

**Permissão:** access_sell_return ou access_own_sell_return (esta só vê o que registrou) · **Casos:** [Index.casos.md](Index.casos.md) · **Runbook:** [RUNBOOK-devolucoes-por-causa.md](../../../../../memory/requisitos/Sells/RUNBOOK-devolucoes-por-causa.md)

## Mission

Mostrar, no período, quanto foi devolvido e abatido e por causa de quem, sem abrir ocorrência por ocorrência.

## Goals — Features (faz)

- G1 Filtro de período (De/Até, padrão o mês atual, "Este mês") e de local (só os permitidos ao usuário; aparece com mais de um).
- G2 Tabela "Efetivadas" (pela data em que a devolução foi efetivada): por causa, ocorrências, devolvido, abatido, valor (devolvido + abatido) e custo do retrabalho (OS), com linha de total.
- G3 Tabela "Aguardando recebimento" (pela data do registro): o valor previsto por causa, separado das efetivadas.
- G4 Canceladas e rascunhos fora. Ocorrência com itens de causas diferentes conta em cada causa; o total conta cada uma vez (nota na tela).
- G5 Com mais de um mês no período, "Mês a mês": valor e ocorrências de cada causa em cada mês (efetivadas).
- G6 Período invertido é desvirado; mais de 2 anos é cortado com aviso.
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Não grava nada: nenhuma escrita em banco, nenhum backfill.
- ❌ Não soma no navegador: os números vêm prontos do servidor.
- ❌ Não mostra devolução de compra nem as devoluções anteriores às ocorrências (aba "Anteriores", sem causa).
- ❌ Não exporta nem desenha gráfico (fica para depois).

## UX Targets

- Cabe em 1280px sem scroll horizontal (a tabela mês a mês rola dentro da própria caixa)

## Refs

- Comparação com o mercado (2026-12-09) · ADR 0465 (ocorrências) · ADR 0093 (multi-tenant)
- Serviço: `app/Domain/Devolucao/Services/RelatorioDevolucaoPorCausa.php` · Controller: `app/Http/Controllers/DevolucaoPorCausaController.php`
