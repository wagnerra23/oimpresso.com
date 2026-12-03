---
page: /vendas/devolucoes
component: resources/js/Pages/SellReturn/Ocorrencias/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-03"
parent_module: Sells
related_prototype: prototipo-ui/cowork/Wagner/devolucao-v3-2.html
alcance:
  rota: /vendas/devolucoes
  rota_nome: vendas.devolucoes.index
  permission: access_sell_return · access_own_sell_return (só as que criou)
  menu_hook: n/a (o item de menu chega no passo 4 da onda 1; hoje abre pela lista de devoluções)
tier: B
charter_version: 1
related_us: [US-SELL-066]
---

# Charter — Ocorrências de devolução de venda · lista (`/vendas/devolucoes`)

> ADR 0465 (`memory/decisions/0465-devolucao-varias-ocorrencias-por-venda-acumulado-unico.md`), onda 1,
> passo 3: cada devolução de venda é uma **ocorrência** (DV-0001…), e o acumulado continua no
> `quantity_returned` e no `sell_return` da venda. Toda gravação passa pelo serviço
> `App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda` (REGRA MESTRE).

**Permissão:** access_sell_return · access_own_sell_return (só as que criou) · **Casos:** [Index.casos.md](Index.casos.md)

## Mission

Ver as devoluções de venda por estado e agir em cada uma sem sair da lista.

## Goals — Features (faz)

- G1 Abas "Todas" + os estados com registro (rascunho, aguardando recebimento, nota autorizada, financeiro pendente, em produção, concluída, cancelada), com contador.
- G2 KPIs informativos: registradas no mês, em andamento, valor devolvido no mês (só o efetivado).
- G3 Busca por número da ocorrência, número da venda ou cliente; paginação no servidor.
- G4 A linha inteira abre a gaveta (`?ver=`): itens com motivo → destino, valores e linha do tempo.
- G5 Ações da gaveta conforme o estado: continuar/excluir rascunho, receber mercadoria, cancelar (com motivo).
- G6 "Motivo → depósito" (com business_settings.access) e "Nova devolução de venda".
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Não calcula valor nem mexe em estoque: o servidor faz tudo.
- ❌ Não emite NF-e de devolução por ocorrência (onda 2).
- ❌ Não substitui ainda a lista `/sell-return` nem o item de menu (passo 4).

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Protótipo: `prototipo-ui/cowork/Wagner/devolucao-v3-2.html` (modo venda)
- ADR 0465 (ocorrências) · ADR 0093 (multi-tenant)
