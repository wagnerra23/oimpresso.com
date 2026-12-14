---
casos: Acerto da consignação · /vendas/consignacoes/{remessa}/acerto
irmaos: Acerto.charter.md (lei) · Acerto.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: o acerto mexe em estoque, cria venda, recebe no caixa e usa crédito do cliente; valor e estoque precisam de conta à mão.
owner: wagner
last_run: "2026-12-14"
last_run_ci: "criado em 2026-12-14 (roteiro Devolução V3.2, onda 8). Veredito dos UCs segue o da lane Domain · Pest (MySQL)"
---

# Casos de Uso & Aceite — Acerto da consignação

> **Fonte:** protótipo `prototipo-ui/cowork/Wagner/devolucao-v3-2.html` (`renderAcerto`, `fecharAc`) + decisões do Luiz de 2026-12-14.
>
> **Teste:** `tests/Feature/Domain/Devolucao/ConsignacaoOnda8Test.php` — tenant 98 × vítima 99, conta à mão no cabeçalho.
> **Lane:** `Domain · Pest (MySQL)` — `.github/workflows/domain-pest.yml`.
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## UC-CONSAC-01 · Acerto em dinheiro: vendeu 12, voltam 5 `[must]`
- **Aceite:** Dado a remessa de 20 un a 35,00 e o caixa aberto · Quando fecha vendeu 12 e volta 5 · Então a loja vai de 30 a 35, em poder 20 → 3, nasce a venda de 420,00 paga, em nome do revendedor e com o preço da remessa, o caixa recebe 420,00, o acerto AC-x fica concluído e a remessa continua aberta.
- **Teste:** `ConsignacaoOnda8Test` — `UC-CONSAC-01`.
- **Status: 🧪**

## UC-CONSAC-02 · Acerto a prazo encerra a remessa; cancelar volta ao antes `[must]`
- **Aceite:** Quando o segundo acerto vende as 3 que sobraram a prazo, 30 dias · Então 105,00 a receber, acerto "financeiro pendente", remessa encerrada · Quando cancela · Então em poder 3, a venda some e a remessa reabre.
- **Teste:** `ConsignacaoOnda8Test` — `UC-CONSAC-02`.
- **Status: 🧪**

## UC-CONSAC-03 · Cancelar o acerto em dinheiro tira do caixa aberto `[must]`
- **Aceite:** Com acerto valendo a remessa não cancela · Cancelado o acerto, o caixa perde os 420,00 e as 17 un voltam a ficar com o revendedor · Então a remessa cancela e a loja volta a 50.
- **Teste:** `ConsignacaoOnda8Test` — `UC-CONSAC-03`.
- **Status: 🧪**

## UC-CONSAC-04 · O que volta vai para outro depósito `[must]`
- **Aceite:** Quando tudo volta para o depósito D · Então D 0 → 20, a loja fica com 30, sem venda e a remessa encerra · Cancelar tira de D.
- **Teste:** `ConsignacaoOnda8Test` — `UC-CONSAC-04`.
- **Status: 🧪**

## UC-CONSAC-05 · Crédito do revendedor que não cobre `[must]`
- **Aceite:** Dado saldo de crédito 100,00 · Quando acerta 4 × 35 = 140,00 no crédito · Então 100,00 saem do crédito e 40,00 ficam a receber · Cancelar devolve o crédito.
- **Teste:** `ConsignacaoOnda8Test` — `UC-CONSAC-05`.
- **Status: 🧪**

## UC-CONSAC-06 · Caixa fechado não se altera `[must]`
- **Aceite:** Dado o acerto em dinheiro num caixa que já fechou · Quando cancela · Então 422 e nada muda · O acerto a prazo (fora do caixa) cancela.
- **Teste:** `ConsignacaoOnda8Test` — `UC-CONSAC-06`.
- **Status: 🧪**

## UC-CONSAC-07 · Recusas `[must]`
- **Aceite:** Vendeu + Volta acima do que está em poder, nada informado, a prazo sem vencimento, remessa acima do estoque e consumidor final como revendedor → 422 e nada muda.
- **Teste:** `ConsignacaoOnda8Test` — `UC-CONSAC-07`.
- **Status: 🧪**
