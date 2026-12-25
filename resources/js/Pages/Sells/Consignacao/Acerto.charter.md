---
page: /vendas/consignacoes/{remessa}/acerto
component: resources/js/Pages/Sells/Consignacao/Acerto.tsx
owner: wagner
status: draft
last_validated: "2026-12-14"
parent_module: Sells
related_prototype: prototipo-ui/cowork/Wagner/devolucao-v3-2.html
alcance:
  rota: /vendas/consignacoes/{remessa}/acerto
  rota_nome: vendas.consignacoes.acerto
  permission: sell.create
  menu_hook: n/a (abre pela gaveta da remessa e pelo filtro Consignação de Nova devolução)
tier: B
charter_version: 1
related_us: [US-SELL-066]
---

# Charter — Acerto da consignação (`/vendas/consignacoes/{remessa}/acerto`)

> Roteiro Devolução V3.2, onda 8. Protótipo `renderAcerto`/`fecharAc`. O acerto é uma ocorrência
> (ADR 0465) `area = consig` (AC-0001…). Toda gravação passa pelo `ConsignacaoDaVenda` (REGRA MESTRE).

**Permissão:** sell.create · **Casos:** [Acerto.casos.md](Acerto.casos.md)

## Mission

Fechar a conta com o revendedor: o que ele vendeu vira venda e é cobrado; o que sobrou volta ao estoque.

## Goals — Features (faz)

- G1 Por item: Saiu, Já acertado, Em poder, Vendeu, Volta, Fica com ele, A cobrar; "Tudo volta" e "Tudo vendido"; Vendeu + Volta ≤ Em poder.
- G2 Depósito de entrada do que sobrou e observação ("Não vendido na rota", "Fim da rota", "Produto avariado na rota").
- G3 Conferência: nada informado, remessa continua aberta ou será encerrada, com ou sem NF-e de venda.
- G4 O vendido vira venda normal em nome do revendedor, com o preço da remessa; "Emitir NF-e de venda (5.102)" marca a venda para a nota sair pelo caminho de sempre.
- G5 Financeiro: dinheiro e PIX (recebido; entra no caixa aberto), a prazo (conta a receber com vencimento) ou crédito do revendedor (crédito do cliente; o que faltar fica a receber).
- G6 Condicional (`/vendas/condicionais/{remessa}/acerto`): a pessoa marca o que voltou e "O que não voltou vira venda" preenche o resto; a venda a prazo passa pelo limite de crédito e pelo bloqueio por atraso.
- G7 O envio leva uma chave: repetido por clique duplo ou falha de rede, o servidor devolve o acerto que já existe (vale nos dois tipos).
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Não emite a NF-e sozinho: a venda do acerto fica marcada "NF-e de venda (a emitir)".
- ❌ Não emite o retorno de consignação 1.918/1.919 (etapa seguinte, com o contador).
- ❌ A venda e a transferência do acerto não são excluídas nem alteradas pelas telas delas (`TravaDaConsignacao`): o caminho é cancelar o acerto.
- ❌ A venda do acerto não entra na FSM: nasce finalizada, sem etapa e sem OS.

## UX Targets

- Cabe em 1280px sem scroll horizontal (a tabela de itens rola dentro do cartão)

## Refs

- Decisões do Luiz (2026-12-14): handoff `HANDOFF-devolucao-v32-2026-12-02.md`, seção 24.
- Testes: `tests/Feature/Domain/Devolucao/ConsignacaoOnda8Test.php` · condicional: `tests/Feature/Domain/Loja/CondicionalTest.php` e `tests/js/condicional-da-loja.test.tsx`.
