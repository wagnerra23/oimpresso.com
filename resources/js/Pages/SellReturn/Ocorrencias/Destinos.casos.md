---
casos: Destinos — motivo → depósito · /vendas/devolucoes/configuracao
irmaos: Destinos.charter.md (lei) · Destinos.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: valor e estoque da devolução passam por aqui; o saldo por item e o isolamento por empresa não mudam num refactor visual.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "criado em 2026-12-03 (ADR 0465, onda 1, passo 3). Veredito dos UCs segue o da lane Domain · Pest (MySQL)"
---

# Casos de Uso & Aceite — Destinos — motivo → depósito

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

