---
casos: Ajustes de estoque · /stock-adjustments
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a lista é onde se confere perda e quebra; se ela mistura empresa ou não filtra, o inventário é conferido errado.
owner: wagner
last_run: "2026-12-31"
last_run_ci: "0 UC executado — trio nasce neste PR; veredito pendente da lane PHP / Pest (Estoque · MySQL)"
---

> ℹ️ **2026-10-13 — o que mudou na tela NÃO foi comportamento.** O playbook estoque (thread 02) acrescenta 3 atributos
> `data-contract` (`est-aj-cabecalho` num div em volta do `PageHeader`, `est-aj-toolbar` no card de filtros, `est-aj-tabela` no card
> da tabela) para o contrato `governance/design/contracts/estoque-ajustes.contract.json`. Zero handler, zero dado, zero copy.
> Nenhum UC afirma âncora; nenhum UC foi reexecutado.

# Casos de Uso & Aceite — Ajustes de estoque (lista)

> **Fonte:** [DOC-RAIZ-ESTOQUE](../../../../memory/requisitos/Estoque/DOC-RAIZ-ESTOQUE.md) §3/§6/§7 + RUNBOOK da tela (`memory/requisitos/Estoque/_telas/`); o controller só confirma. Nada aqui deriva do `.tsx`.
> Ajuste e transferência gravam quantidade: conserto de qualquer item do Backlog segue a REGRA MESTRE e o merge é do [W].
> **Teste:** `tests/Feature/Stock/MovimentacoesTelasContratoTest.php` (só leitura · tenants 98 × 99 · lane `PHP / Pest (Estoque · MySQL)`).
> **Status:** ✅ passa (G-7) · 🧪 cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## UC-AJIDX-01 · A lista só mostra ajustes do próprio business `[T0]` `[must]`
- **Aceite:** Dado um ajuste no meu business e outro no business 99 · Quando abro `/stock-adjustments?v=2` · Então vejo o meu e não vejo o do 99.
- **Teste:** `MovimentacoesTelasContratoTest` — `UC-AJIDX-01 [T0] a lista de ajustes só mostra ajustes do próprio business`.
- **Regressão que defende:** consulta da lista sem `transactions.business_id` (ADR 0093). O caso exige o próprio ajuste na lista, para não passar com lista vazia.
- **Status: ⬜**

## UC-AJIDX-02 · Sem permissão de compra, não abre `[must]`
- **Aceite:** Dado um usuário sem `purchase.view`, `purchase.create` e `view_own_purchase` · Quando abre a lista · Então recebe 403.
- **Teste:** `MovimentacoesTelasContratoTest` — `UC-AJIDX-02 e UC-TRIDX-02 sem permissão de compra as duas listas respondem 403`.
- **Status: ⬜**

## UC-AJIDX-03 · O "Ver" mostra o detalhe do ajuste, só do próprio business `[T0]` `[must]`
- **Aceite:** Dado um ajuste no meu business e outro no 99 · Quando clico em "Ver" na lista (o diálogo pede `GET /stock-adjustments/{id}` com `Accept: application/json`) · Então recebo o detalhe do meu (referência, linhas, totais; valores só com `view_purchase_price`) e 404 no do 99.
- **Teste:** `MovimentacoesTelasContratoTest` — `UC-AJIDX-03 [T0] o Ver da lista de ajustes devolve o detalhe em JSON, só do próprio business`.
- **Regressão que defende:** o botão fazia `router.visit` e o `show()` devolvia o fragmento de modal da tela Blade, que não é resposta Inertia (achado 2026-10-13, depois do cutover #9096). E id de outro business caía em 500 em vez de 404.
- **Status: ⬜**

## UC-AJIDX-04 · Filtro ligado tem saída visível; "/" leva à busca `[should]`
- **Persona:** quem confere ajustes do dia e precisa voltar à lista inteira sem caçar cada filtro.
- **Aceite:** Dado um filtro ligado (filial, datas ou busca) · Quando a lista aparece · Então há o botão "Limpar filtros" na barra (e no estado vazio), que zera os filtros do servidor num só pedido e limpa a busca local; sem filtro ligado o botão não aparece. Teclar "/" fora de um campo põe o foco na busca; dentro de um campo a tecla é digitada.
- **Fonte:** padrão PT-01 Lista (filtros encontráveis, estado vazio com saída) + atalho do protótipo de Estoque (`aria-label="Buscar na lista"`, `estoque-page.jsx`).
- **Teste:** `tests/js/estoque-compras-usabilidade.test.tsx` (vitest, job Frontend / Vite build) — `describe('UC-AJIDX-04 · …')`.
- **Status: 🧪**

## UC-AJIDX-05 · A lista, o detalhe e o relatório dizem o motivo
- **Persona:** gerente que confere perda
- **Aceite:** Dado um ajuste com motivo · Quando abre a lista, o "Ver" ou o relatório de ajuste · Então lê "Furto: o que aconteceu", e o relatório soma ajustes, peças e valor por motivo; sem motivo, só a observação, como antes
- **Teste:** `tests/Feature/Domain/Loja/MotivoDoAjusteTest.php`
- **Regressão que defende:** motivo gravado que ninguém vê
- **Status: ⬜** (contrato nasce neste PR)

## UC-AJIDX-06 · Excluir o ajuste volta para a lista com o aviso, e o estoque volta uma vez `[V0]` `[must]`
- **Persona:** quem lançou o ajuste errado e o desfaz.
- **Aceite:** Dado um produto com 10 peças e um ajuste de 3 (saldo 7) · Quando excluo o ajuste pela lista · Então volto para a mesma lista com o aviso e o saldo é 10 · E pedir a exclusão de novo responde 404 e o saldo continua 10 · E a tela antiga segue recebendo o JSON, com os mesmos números.
- **Teste:** `tests/Feature/Estoque/ExcluirPelaTelaReactTest.php` — `UC-AJIDX-06`.
- **Regressão que defende:** a resposta era o JSON da tela antiga: o ajuste sumia, abria a janela de erro do sistema e a linha continuava na lista.
- **Status: 🧪**

## Backlog
- [BACKLOG] O filtro de filial/período não volta a página: `index()` testa `request()->ajax()` antes de `X-Inertia`, e o Inertia 3.6.1 manda `X-Requested-With` em toda visita XHR — o `router.get(..., { only: ['rows','filters'] })` recebe o JSON do DataTables. Achado por leitura em 2026-10-06; conserto é só de leitura, fora desta thread. **Consertado em 2026-10-09** no cutover pelo menu · thread 04: a decisão React/Blade passou pra antes do ramo `ajax()`; a visita Inertia com `X-Requested-With` recebe a Page (`tests/Feature/CutoverMenu/EstoqueSemXInertiaTest.php`). Vira UC quando um caso citar o filtro.
- [BACKLOG] `[T0]` `destroy()` busca o ajuste por `id` + `type`, sem `business_id`: quem tem `purchase.delete` num business exclui ajuste de outro e devolve a quantidade ao estoque dele (`updateProductQuantity`). Achado por leitura em 2026-10-06; grava quantidade, decisão [W].
- [BACKLOG] A lista corta em 200 linhas (`limit(200)`) sem paginação nem aviso.
