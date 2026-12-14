---
page: /purchase-return/compra/{compra}
component: resources/js/Pages/PurchaseReturn/Registrar.tsx
owner: wagner
status: draft
last_validated: "2026-12-10"
parent_module: Compras
related_prototype: prototipo-ui/cowork/Wagner/devolucao-v3-2.html
alcance:
  rota: /purchase-return/nova · /purchase-return/compra/{compra}
  rota_nome: purchase-return.dc.nova · purchase-return.dc.registrar
  permission: purchase.update
  menu_hook: 'Nova devolução de compra na lista; Devolver ao fornecedor em /compras, /purchases e na compra (via /purchase-return/add/{id}, que redireciona com a flag ligada)'
tier: B
charter_version: 1
related_us: [US-COM-003]
related_runbook: memory/requisitos/Compras/_telas/RUNBOOK-purchase-return-index.md
---

# Charter — Devolução de compra · registro (`/purchase-return/nova` e `/purchase-return/compra/{compra}`)

> Onda 5 do roteiro "Devolução V3.2 em produção" ("Compras: achar a nota do fornecedor"). ADR 0465 item 11:
> cada devolução ao fornecedor é uma **ocorrência** (DC-0001…), e o acumulado continua no
> `purchase_lines.quantity_returned` e no `purchase_return` da compra. Toda gravação passa pelo serviço
> `App\Domain\Devolucao\Services\OcorrenciaDevolucaoCompra` (REGRA MESTRE); a nota, pelo `NotaDoFornecedor`.
> Atrás da flag `useV2ComprasDevolucoes` (a mesma da lista); desligada, as rotas voltam para a tela antiga.

**Permissão:** purchase.update · **Casos:** [Registrar.casos.md](Registrar.casos.md)

## Mission

Achar a NF-e de entrada do fornecedor e devolver parte (ou tudo) do que veio nela, sem passar do saldo de cada item.

## Goals — Features (faz)

- G1 Achar a nota pela chave de acesso (44 dígitos), pelo número (até 9 dígitos) ou pelo XML; "Entradas recentes"
  (notas recebidas e compras com chave dos últimos 120 dias).
- G2 Nota sem compra: lista as compras do mesmo fornecedor (mesmo CNPJ) sem nota e liga a nota à escolhida — a compra
  lançada à mão ganha o vínculo (grava `transactions.chave_entrada` e aponta `nfe_dfe_recebidos.transaction_id`).
- G3 Na compra sem nota, ligar a chave ali mesmo; recusa CNPJ de outro fornecedor e nota já ligada a outra compra.
- G4 Por linha: comprado, vendido/ajustado, já devolvido ("3 na DC-0001") e o SALDO; quantidade até o saldo.
- G5 Prévia do total pelo servidor (a mesma conta que grava); rascunho salvo no servidor com o mesmo DC; `?rascunho=` retoma.
- G6 Concluir: a mercadoria sai do estoque do local da compra e a devolução da compra soma o valor.
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Não decide valor nem estoque: conta e saldo são do servidor, com as linhas da compra travadas.
- ❌ NF-e de devolução de compra (onda 6), expedição/quando o estoque sai (onda 7, decisão 1) e conta a pagar
  (onda 7). Até a onda 7, a mercadoria sai do estoque ao concluir.
- ❌ Não guarda o XML quando a entrada por XML (`nfebrasil.entrada_xml_enabled`) está desligada: só lê para achar a compra.

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Protótipo: `prototipo-ui/cowork/Wagner/devolucao-v3-2.html` (modo compra: renderOrigem)
- ADR 0465 (ocorrências, item 11) · ADR 0093 (multi-tenant)
