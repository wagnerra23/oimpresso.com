---
page: /vendas/devolucoes/rma
component: resources/js/Pages/SellReturn/Rma/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-09"
last_run: "2026-12-09"
parent_module: Sells
related_prototype: prototipo-ui/cowork/Wagner/devolucao-v3-2.html
alcance:
  rota: /vendas/devolucoes/rma
  rota_nome: vendas.devolucoes.rma.index
  permission: access_sell_return
  menu_hook: resources/js/Pages/SellReturn/Ocorrencias/Index.tsx (botão "RMA" no cabeçalho)
tier: B
charter_version: 1
related_us: [US-SELL-066]
---

# Charter — RMA, envio ao fabricante (`/vendas/devolucoes/rma`)

> Devolução V3.2 · onda 5 (2026-12-09, decisão do Luiz "rma OK"). Um RMA por fornecedor, com itens
> "Devolver" de devoluções efetivadas. Toda gravação passa pelo serviço
> `App\Domain\Devolucao\Services\RmaDaDevolucao` (REGRA MESTRE). O RMA nasce na gaveta da devolução
> (`Ocorrencias/_components/RmaDaGaveta`).

**Permissão:** access_sell_return (o RMA é da empresa; quem só tem access_own_sell_return não vê) · **Casos:** [Index.casos.md](Index.casos.md)

## Mission

Acompanhar o que foi ao fabricante e registrar a resposta dele sem perder estoque nem valor.

## Goals — Features (faz)

- G1 Abas "Todos" + os estados com registro (aberto, enviado, substituído, creditado, recusado, cancelado), com contador.
- G2 Busca por número do RMA ou fornecedor; paginação no servidor; linha com fornecedor, itens, custo e crédito.
- G3 A linha abre a gaveta (`?ver=`): itens com quantidade × custo, onde estavam (local ou Perdas) e a devolução de origem (link), o ajuste do envio, o título do crédito e a linha do tempo.
- G4 Enviar (aberto): a mercadoria sai do estoque do local num ajuste "anormal"; Perdas não mexe.
- G5 Resolver (enviado): substituído (o ajuste do envio é desfeito; desligado quando há item de Perdas), creditado (valor e vencimento → título a receber do fornecedor no Financeiro) ou recusado.
- G6 Cancelar (aberto ou enviado) com motivo; enviado desfaz o ajuste.
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Não calcula estoque nem valor: o servidor faz tudo e recusa o que não cabe (422 com a mensagem).
- ❌ Não abre RMA aqui: o RMA nasce na gaveta da devolução, com os itens dela.
- ❌ Não dá entrada na peça nova de item que estava em Perdas: ela entra pela compra.
- ❌ Não cancela RMA resolvido nem mexe no título do crédito depois de lançado (o Financeiro cuida).

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Decisão do Luiz 2026-12-09 ("rma OK") · ADR 0465 (ocorrências) · ADR 0093 (multi-tenant)
- Serviço: `app/Domain/Devolucao/Services/RmaDaDevolucao.php` · Controller: `app/Http/Controllers/DevolucaoRmaController.php`
