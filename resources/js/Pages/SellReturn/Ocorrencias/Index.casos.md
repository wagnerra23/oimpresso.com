---
casos: Index — ocorrências de devolução de venda · /vendas/devolucoes
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: valor e estoque da devolução passam por aqui; o saldo por item e o isolamento por empresa não mudam num refactor visual.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "criado em 2026-12-03 (ADR 0465, onda 1, passo 3). Veredito dos UCs segue o da lane Domain · Pest (MySQL)"
---

# Casos de Uso & Aceite — Index — ocorrências de devolução de venda

> **Fonte:** protótipo `prototipo-ui/cowork/Wagner/devolucao-v3-2.html` (modo venda) + ADR 0465.
>
> **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoVendaTelasContratoTest.php` — tenant 98 × vítima 99, `DatabaseTransactions`, conta à mão no cabeçalho.
> **Lane:** `Domain · Pest (MySQL)` — `.github/workflows/domain-pest.yml`.
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## UC-DVOC-01 · Lista com abas por estado, KPIs e a ocorrência `[must]`
- **Aceite:** Dado uma devolução de 2 un × 10,00 concluída · Quando a visita Inertia abre `/vendas/devolucoes` · Então recebe `SellReturn/Ocorrencias/Index`, a aba "Concluída" conta 1, o KPI de valor do mês é 20,00 e a linha traz DV-xxxx, o motivo e 20,00.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-01`.
- **Status: 🧪**

## UC-DVOC-02 · Ocorrência de outra empresa não aparece nem aceita ação `[T0]` `[must]`
- **Aceite:** Dado uma ocorrência em rascunho no tenant 99 · Quando o usuário do 98 lista, abre `?ver=` e chama confirmar, receber, cancelar e excluir · Então não aparece, a gaveta vem vazia, cada ação responde 404 e nada muda no 99.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-02`.
- **Status: 🧪**

## UC-DVOC-03 · Sem permissão, 403 `[must]`
- **Aceite:** Dado usuário sem `access_sell_return` nem `access_own_sell_return` · Quando abre a lista, o registro, a configuração ou posta concluir · Então 403 e nada muda.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-03`.
- **Status: 🧪**

## UC-DVOC-04 · Aba filtra pelo estado e a busca pelo número `[must]`
- **Aceite:** Dado um rascunho e uma concluída · Quando escolhe a aba Rascunho · Então só rascunhos · Quando busca o número da concluída · Então só ela.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-04`.
- **Status: 🧪**

## UC-DVOC-05 · Gaveta com itens, motivo → destino e ações do estado `[must]`
- **Aceite:** Dado uma ocorrência aguardando o recebimento, motivo defeito, destino Avarias · Quando abre a gaveta · Então traz o item (2 un, "Defeito de fabricação", estoque) e as ações receber e cancelar, sem continuar/excluir.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-05`.
- **Status: 🧪**

## UC-DVOC-06 · Receber pela gaveta efetiva a ocorrência `[V0]` `[E0]` `[must]`
- **Aceite:** Dado uma ocorrência de 2 un aguardando · Quando recebe · Então estado concluída, estoque 5 → 7, devolvido 2, sell_return 20,00, R2/R3 sem divergência.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-06`.
- **Status: 🧪**

## UC-DVOC-07 · Cancelar exige motivo e desfaz tudo `[V0]` `[E0]` `[must]`
- **Aceite:** Dado uma ocorrência concluída de 2 un · Quando cancela sem motivo · Então 422 · Quando cancela com motivo · Então estado cancelada e estoque, devolvido e sell_return voltam exatamente ao antes.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-07`.
- **Status: 🧪**

## UC-DVOC-08 · Só rascunho se exclui `[must]`
- **Aceite:** Dado um rascunho · Quando exclui · Então ele e os itens somem · Dado uma concluída · Quando tenta excluir · Então 422 e ela fica.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-08`.
- **Status: 🧪**

## UC-DVOC-09 · "Só as minhas" para access_own_sell_return `[must]`
- **Aceite:** Dado uma ocorrência criada por outro usuário da empresa · Quando quem só tem `access_own_sell_return` lista ou exclui · Então não vê e recebe 404; vê só a que criou.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-09`.
- **Status: 🧪**

