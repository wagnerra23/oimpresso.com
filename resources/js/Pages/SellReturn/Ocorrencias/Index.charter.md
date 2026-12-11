---
page: /vendas/devolucoes
component: resources/js/Pages/SellReturn/Ocorrencias/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-08"
parent_module: Sells
runbook: memory/requisitos/Sells/RUNBOOK-devolucoes-ocorrencias.md
related_prototype: prototipo-ui/cowork/Wagner/devolucao-v3-2.html
alcance:
  rota: /vendas/devolucoes
  rota_nome: vendas.devolucoes.index
  permission: access_sell_return
  menu_hook: app/Http/Middleware/AdminSidebarMenu.php::handle
tier: B
charter_version: 3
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
- G2 KPIs informativos: registradas no mês, em andamento, valor devolvido no mês (só o efetivado) e vendas com devolução a pagar ao cliente.
- G3 Busca por número da ocorrência, número da venda ou cliente; paginação no servidor.
- G4 A linha inteira abre a gaveta (`?ver=`): itens com motivo → destino, valores e linha do tempo.
- G5 Ações da gaveta conforme o estado: continuar/excluir rascunho, receber mercadoria, cancelar (com motivo).
- G6 "Motivo → depósito" (com business_settings.access) e "Nova devolução de venda".
- G7 Situação do pagamento ao cliente (Pago, Parcial, A pagar) na linha e, na gaveta, a devolução da venda: total, já pago e a pagar (passo 4; vinha da lista antiga `/sell-return`).
- G8 Vale-troca pela gaveta (US-VEST-021): o que falta pagar vira saldo do cliente; não para o Cliente padrão (passo 4).
- G9 Imprimir a devolução da venda (`/sell-return/print/{id}`) e, quando a empresa tem `NFEBRASIL_DEVOLUCAO_PELA_VENDA` e o usuário `fiscal.nfe.acoes`, a NF-e de devolução DA OCORRÊNCIA: prévia (itens, totais, texto complementar, XML), emitir (`POST /vendas/devolucoes/{id}/nfe`), avisos (menos de 24 h: cancele; mais de 30 dias) e a nota emitida ou a última recusa (onda 2).
- G10 Aba "Anteriores": as devoluções gravadas antes das ocorrências (o `sell_return` sem ocorrência), lidas como estão no banco, sem recalcular, só para consulta e impressão. Não grava nada (decisão do [F], 2026-12-04).
- G11 Bloco "Financeiro" (onda 3, `FinanceiroDaGaveta`): o que a escolha da ocorrência gravou (crédito com validade e uso, parcela a pagar, estorno com a autorização, abatimento e sobra), as parcelas da venda com "Reemitir boleto" quando a devolução mudou o valor de uma parcela com boleto, e o reembolso ao cliente (valor até o que falta pagar, forma, data e conta; exige `sell.payments`). Substitui o modal antigo "Pagar devolução" do contato.
- G12 Bloco "Fabricante (RMA)" (onda 5, `RmaDaGaveta`): o que dos itens "Devolver" já foi ao fabricante e "Enviar ao fabricante" (fornecedor + quantidade até o disponível; só com access_sell_return). O RMA segue na tela `/vendas/devolucoes/rma` (link "RMA" no cabeçalho).
- G13 Botão "Por causa" no cabeçalho: leva ao relatório só de leitura `/vendas/devolucoes/por-causa` (período × causa, ocorrências e valor; charter próprio em `SellReturn/PorCausa/Index.charter.md`).
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Não calcula valor nem mexe em estoque: o servidor faz tudo.
- ❌ Não emite NF-e para ocorrência sem recebimento, nem uma segunda nota para a mesma ocorrência; não decide imposto: a nota é montada no servidor a partir do XML da origem.
- ❌ Não decide quanto pagar ao cliente: o "a pagar" (devido menos o abatido nas parcelas) e o reembolso são conferidos no servidor; não emite boleto sozinho (só pelo clique em "Reemitir boleto").

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Protótipo: `prototipo-ui/cowork/Wagner/devolucao-v3-2.html` (modo venda)
- ADR 0465 (ocorrências) · ADR 0093 (multi-tenant)

## Alcance — notas

- Permissão: access_sell_return vê todas; access_own_sell_return vê só as que criou (DevolucaoVendaController).
- Menu: Vendas › Devoluções no AdminSidebarMenu (route('vendas.devolucoes.index')), sem recarregar (LegacyMenuAdapter::isInertiaRoute).
