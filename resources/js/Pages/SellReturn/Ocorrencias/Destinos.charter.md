---
page: /vendas/devolucoes/configuracao
component: resources/js/Pages/SellReturn/Ocorrencias/Destinos.tsx
owner: wagner
status: draft
last_validated: "2026-12-08"
parent_module: Sells
related_prototype: prototipo-ui/cowork/Wagner/devolucao-v3-2.html
alcance:
  rota: /vendas/devolucoes/configuracao
  rota_nome: vendas.devolucoes.configuracao
  permission: access_sell_return
  menu_hook: n/a (o item de menu chega no passo 4 da onda 1; hoje abre pela lista de devoluções)
tier: B
charter_version: 1
related_us: [US-SELL-066]
---

# Charter — Motivo → depósito (`/vendas/devolucoes/configuracao`)

> ADR 0465 (`memory/decisions/0465-devolucao-varias-ocorrencias-por-venda-acumulado-unico.md`), onda 1,
> passo 3: cada devolução de venda é uma **ocorrência** (DV-0001…), e o acumulado continua no
> `quantity_returned` e no `sell_return` da venda. Toda gravação passa pelo serviço
> `App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda` (REGRA MESTRE).

**Permissão:** access_sell_return + business_settings.access · **Casos:** [Destinos.casos.md](Destinos.casos.md)

## Mission

Escolher, por empresa, para qual depósito vai o item devolvido conforme o motivo.

## Goals — Features (faz)

- G1 Os 6 motivos com o padrão de cada um (personalizado → Perdas; os demais → local da venda).
- G2 Para cada motivo: local da venda, outro local da empresa ou Perdas.
- G3 Salva tudo numa transação; local de outra empresa é recusado e nada fica gravado.
- G4 Validade do crédito do cliente dado na devolução, em meses (1 a 60, padrão 6; onda 3). Vale para os créditos dados daqui em diante.
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Não muda devoluções já gravadas: cada item guarda o próprio destino.
- ❌ Não cria motivos novos (o código vem de `DevolucaoOcorrenciaItem::MOTIVOS`).

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Protótipo: `prototipo-ui/cowork/Wagner/devolucao-v3-2.html` (modo venda)
- ADR 0465 (ocorrências) · ADR 0093 (multi-tenant)

## Alcance — notas

- Permissão: o DevolucaoDestinoController exige access_sell_return E business_settings.access.
