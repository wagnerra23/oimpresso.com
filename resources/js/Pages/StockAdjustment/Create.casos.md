---
casos: Novo ajuste de estoque · /stock-adjustments/create
irmaos: Create.charter.md (lei) · Create.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: o ajuste baixa saldo; o formulário não pode oferecer filial de outra empresa nem abrir para quem não pode lançar.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "0 UC executado — trio nasce neste PR; veredito pendente da lane PHP / Pest (Estoque · MySQL)"
---

# Casos de Uso & Aceite — Novo ajuste de estoque

> **Fonte:** [DOC-RAIZ-ESTOQUE](../../../../memory/requisitos/Estoque/DOC-RAIZ-ESTOQUE.md) §3/§6/§7 + RUNBOOK da tela (`memory/requisitos/Estoque/_telas/`); o controller só confirma. Nada aqui deriva do `.tsx`.
> Ajuste e transferência gravam quantidade: conserto de qualquer item do Backlog segue a REGRA MESTRE e o merge é do [W].
> **Teste:** `tests/Feature/Stock/MovimentacoesTelasContratoTest.php` (só leitura · tenants 98 × 99 · lane `PHP / Pest (Estoque · MySQL)`).
> **Status:** ✅ passa (G-7) · 🧪 cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## UC-AJCRT-01 · Só abre para quem pode lançar `[must]`
- **Aceite:** Dado um usuário só com `purchase.view` · Quando abre `/stock-adjustments/create` · Então recebe 403.
- **Teste:** `MovimentacoesTelasContratoTest` — `UC-AJCRT-01 e UC-TRCRT-01 sem purchase.create os dois formulários respondem 403`.
- **Regressão que defende:** R-ADJ-004 do charter (`purchase.create` obrigatória).
- **Status: ⬜**

## UC-AJCRT-02 · Só oferece filiais do próprio business `[T0]` `[must]`
- **Aceite:** Dado filiais no business 98 e no 99 · Quando abro o formulário pelo browser · Então `business_locations` traz a minha filial e não a do 99.
- **Teste:** `MovimentacoesTelasContratoTest` — `UC-AJCRT-02 [T0] o formulário de ajuste só oferece filiais do próprio business`.
- **Regressão que defende:** baixa de saldo em filial alheia escolhida na tela (INV-6).
- **Status: ⬜**

## UC-AJCRT-03 · O ajuste baixa do local a quantidade ajustada, nos dois formatos de envio `[V0]` `[must]`
- **Persona:** quem cuida do estoque e dá baixa de perda, quebra ou correção de contagem.
- **Aceite:** Dado um produto com 10 no local · Quando salvo um ajuste de 3 unidades · Então o local fica com 7. O resultado é o mesmo quando o envio vem no formato da tela React (data ISO, vírgula decimal sem milhar) e no formato da Blade (data e números no formato da empresa). Preço com 3 casas (`12,125`), preço de milhar (`1500`) e valor recuperado (`1234,5`) são gravados sem inflar.
- **Teste:** [`EstoqueAjusteStoreTest`](../../../../tests/Feature/Estoque/EstoqueAjusteStoreTest.php) — os 3 casos `UC-AJCRT-03`.
- **Contrato:** DOC-RAIZ-ESTOQUE §3 (`stock_adjustment`: SAI do local pela quantidade ajustada).
- **Regressão que defende:** a tela React mandava a data em ISO e o `store()` só lia o formato da empresa; e número com ponto decimal é lido como milhar pelo `num_uf` (incidente de 2026-06-05).
- **Status: ⬜** — nasce neste PR; verde esperado. Só a lane decide.

## UC-AJCRT-04 · O ajuste baixa só o local escolhido `[must]`
- **Aceite:** Dado o mesmo produto com saldo em dois locais · Quando ajusto 2 unidades num deles · Então só aquele local baixa; o outro não muda.
- **Teste:** `EstoqueAjusteStoreTest` — `UC-AJCRT-04`.
- **Contrato:** DOC-RAIZ-ESTOQUE §2 (o saldo é por variação × local).
- **Status: ⬜**

## UC-AJCRT-05 · A tela escolhe o produto de verdade e manda o pedido no formato do `store()` `[V0]` `[must]`
- **Persona:** quem cuida do estoque e lança perda ou quebra.
- **Aceite:** Dado o local escolhido · Quando busco o produto (mesma busca `/products/list` da Blade, no local) e escolho a variação · Então a linha vem de `GET /stock-transfers/produto-linha` com o saldo daquele local e o último custo, e não aceita quantidade acima do saldo (ou do lote), zero, fração em unidade inteira nem a mesma variação duas vezes. Ao salvar, quantidade, custo e valor recuperado saem com vírgula decimal e sem milhar (`paraNumUf`), e `final_total` sai com ponto em 2 casas (entra cru). Trocar o local limpa as linhas.
- **Teste:** [`tests/js/estoque-linhas-dominio.test.ts`](../../../../tests/js/estoque-linhas-dominio.test.ts) — o caso `UC-AJCRT-05`. O segundo caminho é o `EstoqueAjusteStoreTest` (UC-AJCRT-03), que grava esse formato no MySQL e confere a baixa.
- **Regressão que defende:** até 2026-10-27 a tela, aberta por padrão pelo menu desde o #9096, criava linha de texto livre com `product_id` nulo: não havia como ajustar um produto real pelo React.
- **Status: 🧪**

## UC-AJCRT-06 · O porquê de não poder salvar aparece escrito `[should]`
- **Persona:** quem lança a perda e não entende por que o botão "Salvar ajuste" ficou cinza.
- **Aceite:** Dado o valor recuperado acima do total, ou uma linha com erro · Quando olho o formulário · Então leio "Para salvar: …" com o motivo, ligado ao botão por `aria-describedby`; Dado que o servidor recusou o envio · Então as mensagens dele aparecem num alerta "Não foi possível salvar". Sem motivo nem erro, nada aparece.
- **Fonte:** checklist de formulário (salvar bloqueado sem motivo escrito é defeito) do agente `screen-qa-specialist`. Só lê os booleanos que já desativam o botão — nenhuma regra nova, nenhum valor recalculado.
- **Teste:** `tests/js/estoque-compras-usabilidade.test.tsx` (vitest, job Frontend / Vite build) — `describe('UC-AJCRT-06 · UC-TRCRT-09 · …')` (exercita o componente `Pages/Estoque/_components/PendenciasDoFormulario`).
- **Status: 🧪**

## UC-AJCRT-07 · O motivo do ajuste, opcional
- **Persona:** quem dá baixa de perda
- **Aceite:** Dado o formulário · Quando escolhe perda, furto, avaria, uso interno ou outro, ou não escolhe · Então o ajuste grava com o motivo ou sem ele; estoque e valor não mudam por causa dele, e motivo fora da lista é recusado antes de baixar
- **Teste:** `tests/js/stock-adjustment-motivo.test.tsx` · `tests/Feature/Domain/Loja/MotivoDoAjusteTest.php`
- **Regressão que defende:** não saber quanto se perde por furto
- **Status: ⬜** (contrato nasce neste PR)

## Backlog
- [BACKLOG] `store()` não confere se `location_id` é do business da sessão; a filial chega do formulário e vai direto para `decreaseProductQuantity`. Grava quantidade: decisão [W].
- [BACKLOG] R-ADJ-003 (valor recuperado ≤ total) só é conferida no cliente; `store()` não valida.
