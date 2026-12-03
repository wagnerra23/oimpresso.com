---
page: /vendas/devolucoes/venda/{venda}
component: resources/js/Pages/SellReturn/Ocorrencias/Registrar.tsx
owner: wagner
status: draft
last_validated: "2026-12-03"
parent_module: Sells
related_prototype: prototipo-ui/cowork/Wagner/devolucao-v3-2.html
alcance:
  rota: /vendas/devolucoes/venda/{venda}
  rota_nome: vendas.devolucoes.registrar
  permission: access_sell_return · access_own_sell_return
  menu_hook: n/a (o item de menu chega no passo 4 da onda 1; hoje abre pela lista de devoluções)
tier: B
charter_version: 1
related_us: [US-SELL-066]
---

# Charter — Ocorrência de devolução de venda · registro (`/vendas/devolucoes/venda/{venda}`)

> ADR 0465 (`memory/decisions/0465-devolucao-varias-ocorrencias-por-venda-acumulado-unico.md`), onda 1,
> passo 3: cada devolução de venda é uma **ocorrência** (DV-0001…), e o acumulado continua no
> `quantity_returned` e no `sell_return` da venda. Toda gravação passa pelo serviço
> `App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda` (REGRA MESTRE).

**Permissão:** access_sell_return · access_own_sell_return · **Casos:** [Registrar.casos.md](Registrar.casos.md)

## Mission

Registrar o que volta de uma venda sem passar do saldo de cada item, com motivo e depósito por item.

## Goals — Features (faz)

- G1 Por linha: saldo (vendido − já voltou − reservado) e "já voltou N na DV-x" / "N reservado na DV-x".
- G2 Quantidade por item, até o saldo; fração só quando a unidade aceita.
- G3 Motivo por item (os 6 códigos de `DevolucaoOcorrenciaItem::MOTIVOS`) e depósito por item (locais permitidos ou Perdas); o motivo sugere o depósito da empresa.
- G4 Rascunho salvo no servidor, com o mesmo DV-xxxx a cada salvamento; `?rascunho=` retoma.
- G5 Concluir: com a mercadoria na mão confirma e recebe num passo; sem ela, fica aguardando o recebimento e reserva o saldo.
- G6 Prévia do total (itens − desconto + imposto da venda); o total que vale é o do servidor.
- G7 `?fila=` segue para a próxima venda escolhida na origem.
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Não decide valor: a conta e a conferência do saldo são do servidor, com as linhas da venda travadas.
- ❌ Resoluções refazer/abater/não entra (onda 4) e NF-e de devolução (onda 2) ficam fora.

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Protótipo: `prototipo-ui/cowork/Wagner/devolucao-v3-2.html` (modo venda)
- ADR 0465 (ocorrências) · ADR 0093 (multi-tenant)
