---
casos: Nova devolução · origem · /sell-return/create
irmaos: Create.charter.md (lei) · Create.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela decide QUAIS vendas a pessoa pode devolver — isso não muda num refactor visual.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "revalidado em 2026-12-03 (passo 4 da ADR 0465: a escolha leva sempre ao registro das ocorrências, sem o parâmetro `para`; nenhum UC muda). Veredito dos UCs segue o da lane PHP / Pest (Sells · MySQL)"
---

# Casos de Uso & Aceite — Nova devolução · origem

<!-- REVALIDAÇÃO 2026-12-03 (G-6, passo 4): o registro antigo (`/sell-return/add`, SellReturn/Add) saiu. "Usar
esta venda" e a fila levam sempre a `/vendas/devolucoes/venda/{id}`, e a venda que já tem devolução também
pode ser escolhida. O parâmetro `para` deixou de existir. UC-SRCRE-01..09 intactos. -->
<!-- REVALIDAÇÃO 2026-12-03 (G-6): `?para=ocorrencia` (ADR 0465, onda 1, passo 3) — "Usar esta venda" e a
fila levam a `/vendas/devolucoes/venda/{id}`, e a venda que já tem devolução também pode ser escolhida
(o registro das ocorrências aceita várias por venda). Sem o parâmetro, a tela segue igual; UC-SRCRE-01..08
intactos. O parâmetro volta em `filtros.para` e é coberto por UC-DVREG-* (registro das ocorrências). -->

> **Fonte:** etapa 1 "Origem da devolução" do protótipo `prototipo-ui/cowork/Wagner/devolucao-v3-2.html`
> (modo venda) + o escopo do caminho Blade que acha a venda pelo número
> (`SellReturnController@validateInvoiceToReturn`).
>
> **Teste:** `tests/Feature/Sells/SellReturnCreateContratoTest.php` — tenant 98 × adversário 99,
> `DatabaseTransactions`. **Lane:** `PHP / Pest (Sells · MySQL)` — `.github/workflows/sells-pest.yml`.
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## UC-SRCRE-01 · "+ Nova devolução" abre a escolha da venda `[must]`
- **Persona:** Larissa — está na lista de devoluções e precisa registrar uma nova.
- **Aceite:** Dado uma visita Inertia a `/sell-return/create` · Quando a pessoa tem `access_sell_return` · Então recebe o componente `SellReturn/Create`, com as vendas carregadas em seguida (prop deferida). O botão da lista aponta para essa rota.
- **Teste:** `SellReturnCreateContratoTest` — `UC-SRCRE-01`.
- **Regressão que defende:** o botão voltar a levar para `/sells` e a pessoa sair da área de devoluções (o defeito reportado em 2026-11-24).
- **Status: 🧪**

## UC-SRCRE-02 · Venda de outro business não aparece `[T0]` `[must]`
- **Aceite:** Dado uma venda final no tenant 99 · Quando o usuário do tenant 98 abre a tela · Então ela não está na lista, nem pela busca do número.
- **Teste:** `SellReturnCreateContratoTest` — `UC-SRCRE-02`.
- **Status: 🧪**

## UC-SRCRE-03 · Só vendas finalizadas `[must]`
- **Aceite:** Dado um rascunho e uma devolução na mesma empresa · Quando a tela lista · Então nenhum dos dois aparece; só `type=sell` com `status=final`.
- **Teste:** `SellReturnCreateContratoTest` — `UC-SRCRE-03`.
- **Status: 🧪**

## UC-SRCRE-04 · Filtro Com NF-e × Sem nota `[must]`
- **Aceite:** Dado uma venda com NF-e autorizada e outra sem nota · Quando filtra "Com NF-e" · Então só a primeira aparece, com o número da nota · Quando filtra "Sem nota" · Então só a segunda.
- **Teste:** `SellReturnCreateContratoTest` — `UC-SRCRE-04`.
- **Status: 🧪**

## UC-SRCRE-05 · Busca por número da venda `[must]`
- **Aceite:** Dado várias vendas · Quando busca pelo número de uma delas · Então só ela aparece.
- **Teste:** `SellReturnCreateContratoTest` — `UC-SRCRE-05`.
- **Status: 🧪**

## UC-SRCRE-06 · Sem permissão de devolução, 403 `[must]`
- **Aceite:** Dado usuário sem `access_sell_return` nem `access_own_sell_return` · Quando abre a tela · Então recebe 403.
- **Teste:** `SellReturnCreateContratoTest` — `UC-SRCRE-06`.
- **Status: 🧪**

## UC-SRCRE-07 · Venda já devolvida avisa "Abrir devolução" `[should]`
- **Aceite:** Dado uma venda que já tem devolução · Quando aparece na lista · Então a linha traz o número da devolução, e o botão abre o mesmo registro na edição.
- **Teste:** `SellReturnCreateContratoTest` — `UC-SRCRE-07`.
- **Status: 🧪**

## UC-SRCRE-08 · Cada venda traz o cliente dela `[must]`
- **Aceite:** Dado uma venda finalizada com cliente · Quando aparece na lista · Então traz o `contato_id` do cliente, que a tela usa para só juntar na mesma devolução vendas do mesmo cliente (pedido [W] 2026-11-24).
- **Teste:** `SellReturnCreateContratoTest` — `UC-SRCRE-08`.
- **Status: 🧪**

## UC-SRCRE-09 · Várias vendas do mesmo cliente viram uma fila de devoluções `[must]`
- **Aceite:** Dado duas ou mais vendas do mesmo cliente escolhidas com um clique · Quando o usuário continua · Então o registro abre a primeira e, a cada devolução salva, abre a próxima na ordem escolhida; cada venda vira a sua própria devolução, pelo mesmo `store()` (pedido [W] 2026-11-24).
- **Teste:** `tests/js/sell-return-fila.test.ts` — `UC-SRCRE-09`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Consignação: filtro e "Fazer acerto" do protótipo, quando a remessa em consignação existir.
- **[BACKLOG]** "Não é devolução?": garantia com troca de peça e conserto/comodato, quando houver fluxo de destino.

## Trilha do tempo
- 2026-11-24 · [CC] tela nasce por criar-tela.mjs (PT-01) e é preenchida com a etapa 1 do protótipo Devolução V3. Refs: UI-0013 · ADR 0264 G-1/G-2 · ADR 0093.
- 2026-11-24 · [CC] pedido [W] por print: um clique na linha escolhe a venda e soma no totalizador; várias vendas do mesmo cliente entram juntas (UC-SRCRE-08/09).
