---
page: /purchase-return/compra/{compra}
component: resources/js/Pages/PurchaseReturn/Registrar.tsx
owner: wagner
status: draft
last_validated: "2026-12-14"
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
- G5b O desconto do total da compra volta na proporção do que é devolvido, e a prévia mostra a linha do desconto.
- G5c (onda 7) O frete e as despesas da compra voltam na mesma proporção, depois do imposto: devolver tudo vale o total
  da compra. Compra com frete: "O fornecedor devolve o frete" (marcado); desmarcado, o frete fica fora do valor e as
  despesas continuam. IPI e ST entram se foram lançados na compra (despesa ou preço); o que só está na nota é avisado (R13).
- G6 Concluir: a mercadoria sai do estoque do local da compra e a devolução da compra soma o valor.
- G7 (onda 7, chave `COMPRAS_DEVOLUCAO_EXPEDICAO`) Coluna "Sai de": cada item sai do local escolhido (só locais
  permitidos ao usuário; padrão = o da compra). Compra sem nota: sai ao concluir e já nasce "Expedida". Compra com a
  NF-e de devolução de compra ligada: concluir separa, e o estoque sai quando a NF-e é autorizada
  (`ExpedicaoDaDevolucaoCompra`). Item de outro local passa por uma transferência até o local da compra; sem saldo
  no local escolhido, é recusado.
- G7b (onda 7) Compra já vendida: saindo de um local que não é o da compra, o vendido também conta no limite (a peça
  voltou do cliente e está na garantia). Vale só o que existe nesse local, e os lotes são acertados na transferência.
- G8 (onda 7) Bloco "Financeiro": mostra a parcela a pagar da compra e pede o acerto — abater (parcela a receber para
  o Financeiro agrupar), o fornecedor devolve o dinheiro (conta a receber com forma e vencimento) ou crédito com o
  fornecedor (`FinanceiroDaDevolucaoCompra`). Concluir só libera com o acerto escolhido. Compra sem nota: lançado ao
  concluir. Compra com NF-e: lançado quando a mercadoria sai (nota autorizada ou saída registrada à mão).
- G9 (onda 9, chave `DEVOLUCAO_DESVIOS`) "Não é devolução?" no pé da seção 1: garantia do fornecedor e as remessas e
  retornos com os CFOPs do lado da empresa, trocando o corpo da seção 1 e a lateral. Do lado da compra nenhum desses
  processos existe ainda: o "Abrir" vem cinza com o aviso (`DesviosDaDevolucao`).
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Não decide valor nem estoque: conta e saldo são do servidor, com as linhas da compra travadas.
- ❌ Não mexe na parcela a pagar da compra: o abatimento é uma parcela a receber, que o Financeiro agrupa.
- ❌ Não dá validade ao crédito com o fornecedor ("a regra é deles" — Luiz, 2026-12-11).
- ❌ Com a chave da onda 7 desligada, nada de G7/G8: a mercadoria sai do local da compra ao concluir, como antes.
- ❌ O painel "Não é devolução?" não grava, não emite nota e não mexe em estoque nem em valor: só explica.
- ❌ Não guarda o XML quando a entrada por XML (`nfebrasil.entrada_xml_enabled`) está desligada: só lê para achar a compra.

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Protótipo: `prototipo-ui/cowork/Wagner/devolucao-v3-2.html` (modo compra: renderOrigem)
- ADR 0465 (ocorrências, item 11) · ADR 0093 (multi-tenant)
