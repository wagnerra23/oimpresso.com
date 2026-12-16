---
casos: Destinos — motivo → depósito · /vendas/devolucoes/configuracao
irmaos: Destinos.charter.md (lei) · Destinos.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: valor e estoque da devolução passam por aqui; o saldo por item e o isolamento por empresa não mudam num refactor visual.
owner: wagner
last_run: "2026-12-09"
last_run_ci: "criado em 2026-12-03 (ADR 0465, onda 1, passo 3). Veredito dos UCs segue o da lane Domain · Pest (MySQL); onda 3 (2026-12-08) trouxe UC-DVDES-04 (validade do crédito do cliente, em meses), teste em DevolucaoFinanceiroOnda3Test; onda 4 (2026-12-09) trouxe UC-DVDES-05 (prazo da troca por desistência, em dias), teste em DevolucaoSetoresOnda4Test; onda 5 (2026-12-09) trouxe UC-DVDES-06 (limite da aprovação e inspeção obrigatória), teste em DevolucaoAlcadaInspecaoOnda5Test"
---

# Casos de Uso & Aceite — Destinos — motivo → depósito

<!-- REVALIDAÇÃO 2026-12-09 (G-6, onda 5): dois blocos novos — "Aprovação por valor" (campo "Pedir
     aprovação acima de", vazio = sem aprovação, zero é recusado) e "Inspeção no recebimento" (caixa
     "Inspeção obrigatória"). Os dois vão no mesmo PUT. Novo: UC-DVDES-06. -->

<!-- REVALIDAÇÃO 2026-12-09 (G-6, onda 4): a tela ganha a seção "Prazo da troca" (dias da venda, 1 a
365, vazio = sem prazo) para a troca por desistência; o PUT aceita `troca_dias`, opcional (null tira o
prazo). As seções de depósito e crédito não mudam: UC-DVDES-01..04 intactos. Novo: UC-DVDES-05. -->

<!-- REVALIDAÇÃO 2026-12-08 (G-6, onda 3): a tela ganha a seção "Crédito do cliente" com a validade em
meses (1 a 60, padrão 6) do crédito dado na devolução; o PUT aceita `credito_meses`, opcional. As regras de
motivo → depósito não mudam: UC-DVDES-01..03 intactos. Novo: UC-DVDES-04. -->

> **Fonte:** protótipo `prototipo-ui/cowork/Wagner/devolucao-v3-2.html` (modo venda) + ADR 0465.
>
> **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoVendaTelasContratoTest.php` — tenant 98 × vítima 99, `DatabaseTransactions`, conta à mão no cabeçalho.
> **Lane:** `Domain · Pest (MySQL)` — `.github/workflows/domain-pest.yml`.
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## UC-DVDES-01 · Lista os 6 motivos e exige business_settings.access `[must]`
- **Aceite:** Dado usuário só com `access_sell_return` · Quando abre ou salva a configuração · Então 403 · Dado também `business_settings.access` · Então recebe `SellReturn/Ocorrencias/Destinos` com os 6 motivos.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVDES-01`.
- **Status: 🧪**

## UC-DVDES-02 · Salvar a regra muda a sugestão e o destino gravado `[must]`
- **Aceite:** Quando salva "defeito → Avarias" · Então a regra fica gravada, o registro sugere Avarias e um item "defeito" sem destino no pedido vai para Avarias.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVDES-02`.
- **Status: 🧪**

## UC-DVDES-03 · Local de outra empresa é recusado, nada gravado `[T0]` `[must]`
- **Aceite:** Quando salva duas regras, uma com local do tenant 99 · Então 422 e nenhuma regra fica (transação inteira).
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVDES-03`.
- **Status: 🧪**

## UC-DVDES-04 · Validade do crédito do cliente, em meses `[must]`
- **Aceite:** Dado a empresa sem configuração · Então a tela mostra 6 meses · Quando salva 61 · Então 422 · Quando salva 12 · Então o crédito dado daqui em diante vence em hoje + 12 meses, e a outra empresa segue com 6.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoFinanceiroOnda3Test.php` — `UC-DVDES-04`.
- **Status: 🧪**

## UC-DVDES-05 · Prazo da troca por desistência, em dias `[must]`
- **Aceite:** Dado a empresa sem configuração · Então o campo vem vazio ("Sem prazo") e a troca não tem prazo · Quando salva 400 · Então 422 · Quando salva 7 · Então as devoluções por desistência concluídas daqui em diante respeitam 7 dias da venda (UC-DVREG-21) e a outra empresa segue sem prazo · Quando apaga o campo e salva · Então volta a não ter prazo · Exige a mesma permissão da tela (business_settings.access).
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoSetoresOnda4Test.php` — `UC-DVREG-21` (salva 7 e confere a outra empresa). · tela: `tests/js/devolucao-onda4-setores.test.tsx` (Vitest).
- **Status: 🧪**

## UC-DVDES-06 · Limite da aprovação por valor e inspeção obrigatória `[must]`
- **Aceite:** Dado a empresa sem configuração · Então o limite vem vazio ("Sem aprovação") e a inspeção é opcional · Quando digita 0 · Então "Informe um valor maior que zero" e "Salvar" desligado · Quando salva 150 e marca "Inspeção obrigatória" · Então o PUT leva `alcada_valor: 150` e `inspecao_obrigatoria: true`; as devoluções daqui em diante respeitam os dois (UC-DVREG-24 e 25) e a outra empresa segue sem limite e sem inspeção obrigatória · Exige a mesma permissão da tela (business_settings.access).
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoAlcadaInspecaoOnda5Test.php` — `UC-DVDES-06`. · tela: `tests/js/devolucao-onda5-alcada-inspecao.test.tsx` (Vitest).
- **Status: 🧪**
