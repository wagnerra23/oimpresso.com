---
casos: Index — ocorrências de devolução de venda · /vendas/devolucoes
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: valor e estoque da devolução passam por aqui; o saldo por item e o isolamento por empresa não mudam num refactor visual.
owner: wagner
last_run: "2026-12-04"
last_run_ci: "criado em 2026-12-03 (ADR 0465, onda 1, passo 3); passo 4 trouxe UC-DVOC-10..16 (situação do pagamento, vale-troca, impressão, NF-e de devolução e menu); 2026-12-04 trouxe UC-DVOC-18 (aba Anteriores, só leitura). Veredito dos UCs segue o da lane Domain · Pest (MySQL)"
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

## UC-DVOC-10 · NF-e de devolução só aparece com a flag da empresa e permissão fiscal `[must]`
- **Aceite:** Dado a devolução da venda na gaveta · Quando `NFEBRASIL_DEVOLUCAO_PELA_VENDA` está desligada, a empresa não está na lista `_BIZ` ou o usuário não tem `fiscal.nfe.acoes` · Então a seção "NF-e de devolução" não aparece · Com as duas · Então aparece. (Era o UC-SRADD-10 do registro antigo.)
- **Teste:** `DevolucaoVendaGavetaNfeTest` — `UC-DVOC-10`.
- **Status: 🧪**

## UC-DVOC-11 · Quando a emissão seria recusada, a gaveta diz o motivo e não oferece o botão `[must]`
- **Aceite:** Dado que a rota de emissão recusaria (ex.: tudo já está em NF-e de devolução) · Quando abre a gaveta · Então a seção mostra o motivo e não tem o botão "Emitir NF-e de devolução". (Era o UC-SRADD-11.)
- **Teste:** `DevolucaoVendaGavetaNfeTest` — `UC-DVOC-11`.
- **Status: 🧪**

## UC-DVOC-12 · Quando dá para emitir, a gaveta diz quantos itens a nota declara `[must]`
- **Aceite:** Dado um plano de NF-e com 2 itens · Quando abre a gaveta · Então a seção diz "Declara 2 itens" e oferece o botão, que chama `POST /fiscal/acoes/venda-devolucao/{id}/nfe`. (Era o UC-SRADD-12.)
- **Teste:** `DevolucaoVendaGavetaNfeTest` — `UC-DVOC-12`.
- **Status: 🧪**

## UC-DVOC-13 · Situação do pagamento ao cliente na lista, no KPI e na gaveta `[must]`
- **Aceite:** Dado uma ocorrência de 2 × 10,00 recebida e um rascunho · Quando abre a lista · Então a recebida mostra "A pagar" (`due`), o rascunho não mostra pagamento e o KPI "A pagar ao cliente" conta 1 · Quando abre a gaveta · Então a devolução da venda traz total 20,00, pago 0, a pagar 20,00. (Vinha da lista antiga `/sell-return`.)
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-13`.
- **Status: 🧪**

## UC-DVOC-14 · Vale-troca pela gaveta, uma vez só `[V0]` `[T0]` `[must]`
- **Aceite:** Dado uma ocorrência recebida de 20,00 numa venda com cliente cadastrado (saldo 0) · Quando dá o vale-troca · Então o saldo do cliente vai a 20,00, a devolução fica paga e o botão some · Quando tenta de novo · Então 422 e o saldo fica 20,00 · Dado uma ocorrência do tenant 99 · Então 404 · Dado um rascunho · Então 422. (US-VEST-021; vinha do registro antigo.)
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-14`.
- **Status: 🧪**

## UC-DVOC-15 · Impressão da devolução da venda `[T0]` `[must]`
- **Aceite:** Dado uma ocorrência recebida · Quando abre a gaveta · Então há "Imprimir devolução", que imprime a devolução da venda pela rota `/sell-return/print/{id}` · Dado a devolução de uma venda do tenant 99 · Então a rota responde sem recibo (`success: 0`). (Vinha da lista antiga.)
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-15`.
- **Status: 🧪**

## UC-DVOC-16 · O menu abre a lista sem recarregar `[must]`
- **Aceite:** Dado o item "Devoluções" do menu de Vendas · Então ele aponta para `/vendas/devolucoes`, que está nas rotas Inertia do `LegacyMenuAdapter` (abre sem recarregar) · Quando alguém abre `/sell-return` ou `/sell-return/add/{venda}` (favorito, link antigo) · Então é levado à lista ou ao registro das ocorrências. (ADR 0465, decisão 8: sem flag.)
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-16`.
- **Status: 🧪**

## UC-DVOC-17 · Cancelar a devolução tira o vale-troca do saldo do cliente `[V0]` `[must]`
- **Aceite:** Dado uma ocorrência recebida de 20,00 com vale-troca dado (saldo do cliente 20,00) · Quando cancela a ocorrência · Então a devolução da venda some, o pagamento do vale some e o saldo do cliente volta a 0,00 (não sobe para 40,00). (US-VEST-021; ROTA LIVRE 2026-12-04: cancelar depois do vale somava o vale de novo.)
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-17`.
- **Status: 🧪**

## UC-DVOC-18 · Aba "Anteriores": a devolução antiga aparece como está, só para consulta `[V0]` `[T0]` `[must]`
- **Aceite:** Dado uma devolução de venda gravada antes das ocorrências (sem ocorrência que a use), com o desconto fixo da venda inteira herdado (20,00 − 90,00 = −70,00, "Pago") · Quando abre a aba "Anteriores" · Então ela aparece com −70,00 e "Pago", exatamente como está gravada, com o botão "Imprimir" · E nada é gravado (a devolução fica igual e nenhuma ocorrência nasce) · "Todas" não conta a anterior · Quando a venda ganha uma ocorrência · Então a devolução sai de "Anteriores" · A devolução antiga de outra empresa não aparece · Quem só tem `access_own_sell_return` vê só as que gravou. (Decisão do [F] em 2026-12-04: dado real de cliente não ganha linha nem muda; o backfill não roda na empresa com histórico real.)
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-18`.
- **Status: 🧪**
