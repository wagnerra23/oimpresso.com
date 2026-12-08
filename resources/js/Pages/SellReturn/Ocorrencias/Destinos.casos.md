---
casos: Destinos — motivo → depósito · /vendas/devolucoes/configuracao
irmaos: Destinos.charter.md (lei) · Destinos.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: valor e estoque da devolução passam por aqui; o saldo por item e o isolamento por empresa não mudam num refactor visual.
owner: wagner
last_run: "2026-12-08"
last_run_ci: "criado em 2026-12-03 (ADR 0465, onda 1, passo 3). Veredito dos UCs segue o da lane Domain · Pest (MySQL); onda 3 (2026-12-08) trouxe UC-DVDES-04 (validade do crédito do cliente, em meses), teste em DevolucaoFinanceiroOnda3Test"
---

# Casos de Uso & Aceite — Destinos — motivo → depósito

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
