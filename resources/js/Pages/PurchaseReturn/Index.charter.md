---
id: resources-js-pages-purchasereturn-index-charter
page: /purchase-return
component: resources/js/Pages/PurchaseReturn/Index.tsx
related_prototype: prototipo-ui/cowork/Wagner/compras-extras.jsx
related_us: [US-MWART-008]
owner: wagner
status: draft
last_validated: "2026-12-10"
parent_module: Compras
related_adrs: [66, 93, 104, 358, 465]
tier: A
charter_version: 2
mwart_pattern_reuse:
  blueprint_cowork: "prototipo-ui/cowork/Wagner/compras-extras.jsx"
  blueprint_screenshot_approval: "pendente [W]"
  derived_screens: [DevolucoesCompra]
  divergence_from_blueprint: "sem total devolvido nem total devido (somar valor é decisão [W]); aviso sem 'nunca avulsa' (a devolução combinada existe); editar, pagar e excluir na tela clássica"
related_runbook: memory/requisitos/Compras/_telas/RUNBOOK-purchase-return-index.md
---

# Page Charter — /purchase-return (DRAFT)

> **Status:** draft. Thread `compras/playbook/08` (Devoluções de compra). `GET /purchase-return` responde Inertia só com
> a flag `useV2ComprasDevolucoes` ligada para o negócio; desligada, ou com `?legacy=1`, a Blade `purchase_return/index`
> segue. Vira `live` no cutover, decisão [W]. Casos: [`Index.casos.md`](./Index.casos.md).
> Âncora de design: `compras-extras.jsx` → `telaDevs()` (rota `cmp-devolucoes`), alvo medido em
> `governance/design/targets/compras--devolucoes--index.alvo.json` (thread A2).
> **Tela de valor** (regra mestre): os números vêm do servidor, já formatados; a tela não calcula nem soma.

> **Onda 5 (2026-12-10, roteiro Devolução V3.2):** cada devolução ao fornecedor é uma **ocorrência DC-xxxx**
> (ADR 0465 item 11), com estado (rascunho → concluída → cancelada), várias parciais por compra até o saldo. A tela
> abre nas ocorrências (abas por estado, KPIs, busca, gaveta) e a lista de antes ficou na aba **"Por compra"**, sem
> mudança. Registrar é a tela irmã [`Registrar.tsx`](./Registrar.tsx) ([charter](./Registrar.charter.md)).

## Mission

Mostrar ao comprador as devoluções de compra do negócio — de qual compra vieram, de quem, quanto valem e quanto ainda é
devido — com os mesmos números que a Blade mostra.

## Goals

- Lista das devoluções (data, nº de referência, compra de origem, local, fornecedor, status do pagamento, total, devido)
  com o filtro de local da Blade.
- O mesmo SQL da Blade (`PurchaseReturnController::consultaDevolucoes`) e o devido pela mesma conta da coluna
  `payment_due` (`final_total − pago`), formatados pelo `num_f`.
- Contagem das devoluções por status de pagamento (contagem, não soma).

## Non-Goals

- ❌ Calcular, somar ou formatar valor no navegador (regra mestre). Total devolvido e total devido (rodapé da Blade e
  KPIs do protótipo) só com dupla prova e aprovação [W].
- ❌ Editar, registrar pagamento, ver pagamentos ou excluir nesta tela antes de PR próprio — seguem na tela clássica.
- ❌ Dizer que a devolução "nunca é avulsa": a devolução combinada (sem compra de origem) existe no sistema.

## Regras

| # | Regra | Onde |
|---|---|---|
| R1 | Só devoluções do negócio da sessão | `PurchaseReturnController::consultaDevolucoes` |
| R2 | Com a flag desligada, ou com `?legacy=1`, a rota devolve a Blade | `PurchaseReturnController::index` (`FLAG_V2`) |
| R3 | Sem `access_all_locations`, só devoluções dos locais permitidos | `consultaDevolucoes` (`permitted_locations`) |
| R4 | Devido = `final_total − SUM(pagamentos)`, pago nulo vale zero — a mesma conta da DataTable | `devolucoesDaTela` |
| R5 | Valor chega formatado pelo `num_f`; o navegador só mostra | `devolucoesDaTela` |
| R6 | Ocorrências DC só do negócio e dos locais permitidos; `?ver=` de outra empresa é null | `ConsultaDevolucoesCompra::base` |
| R7 | Cancelar devolve ao estoque do local da compra e recalcula a devolução da compra; precisa de motivo e de `purchase.delete` | `OcorrenciaDevolucaoCompra::cancelar` |
| R8 | Empresa sem ocorrência abre em "Por compra"; `estado=todas` fica em "Todas" | `PurchaseReturnController::index` |
| R9 | A tela antiga não grava nem exclui devolução de compra com ocorrência | `PurchaseReturnController::store`/`destroy` |
| R10 | Onda 7: "Expedida" = o estoque saiu. Com a NF-e, sai na autorização e volta no cancelamento; abrir a gaveta acerta o estoque pela nota | `ExpedicaoDaDevolucaoCompra::sincronizar` |
| R11 | Onda 7: cancelar desfaz o acerto antes (parcela a receber cancelada, crédito retirado) e recusa se a parcela foi agrupada ou recebida, ou se o crédito já foi usado; o estoque volta ao local de onde saiu, só se saiu | `OcorrenciaDevolucaoCompra::cancelar` · `FinanceiroDaDevolucaoCompra::desfazer` |
| R12 | Saída por local diferente do da compra = transferência de estoque até o local da compra e saída de lá; sem saldo no local, recusa ao concluir e antes de emitir a NF-e | `TransferenciaDaExpedicao` · `ExpedicaoDaDevolucaoCompra::conferirSaida` |
| R13 | A NF-e de devolução com valor diferente do da devolução é avisada na prévia, na emissão e na gaveta | `NfeDaDevolucaoCompra::diferencaDoAcerto` |
| R14 | "Registrar saída": devolução a expedir, sem NF-e valendo, sai à mão com a chave da nota emitida fora daqui (dígito conferido, nunca a da entrada nem uma já usada) ou sem nota, com o motivo; depois disso não emite NF-e por aqui | `ExpedicaoDaDevolucaoCompra::registrarSaida` |
| R15 | Compra com NF-e: o acerto só entra no Financeiro quando a mercadoria sai, e é desfeito se a nota for cancelada. Se ele já andou (agrupado, recebido, crédito usado), a NF-e não é cancelada por aqui | `FinanceiroDaDevolucaoCompra::aplicarNaSaida`/`suspender`/`bloqueioParaDesfazer` |

## Refs

RUNBOOK: [`RUNBOOK-purchase-return-index.md`](../../../../memory/requisitos/Compras/_telas/RUNBOOK-purchase-return-index.md) · paridade: [`purchase-return-parity.md`](../../../../memory/requisitos/Compras/_telas/purchase-return-parity.md) · ADR 0066 · ADR 0093 · ADR 0104 · ADR 0358.
