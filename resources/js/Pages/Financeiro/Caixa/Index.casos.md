---
id: resources-js-pages-financeiro-caixa-index-casos
casos: Caixa do turno · /financeiro/caixa
irmaos: Index.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "0 UC executado — trio nasce neste PR; veredito pendente da lane PHP / Pest (Financeiro · MySQL)"
sdd: memory/requisitos/Financeiro/SDD-tela-financeiro-v1.0.md
---

# Casos de Uso & Aceite — Caixa do turno

> Tela de **leitura** sobre o núcleo UltimatePOS: lê `cash_registers` (não `fin_*`) e costura cada
> turno ao `fin_titulo` correspondente. Persona: **Larissa** (opera o balcão) e **Eliana [E]**
> (confere o turno no fechamento).
>
> Os UC derivam do **SDD `§6.3 CU-FIN-20..22`**
> (`memory/requisitos/Financeiro/SDD-tela-financeiro-v1.0.md`) + do `Index.charter.md` — **não** do
> `.tsx` nem do corpo do teste.
>
> **Lane:** `PHP / Pest (Financeiro · MySQL)` — **required** (`governance/required-checks-baseline.json`):
> reprovar aqui **bloqueia merge**. O `CaixaControllerTest` entrou na allowlist nesta onda.
>
> **Status:** ✅ passa (prova no manifesto) · 🧪 em teste/prova parcial · ⬜ não verificado · ❌ quebrou.

---

## Rastreabilidade UC → CU

> **Âncora:** `CU-FIN-20` · `CU-FIN-21` · `CU-FIN-22` do
> [SDD do Financeiro](../../../../../memory/requisitos/Financeiro/SDD-tela-financeiro-v1.0.md) §6.3.
> **Sem US no SPEC** — o Caixa nunca ganhou US própria (gap declarado, não inventado: o docblock
> antigo do teste citava um "US-FIN-CAIXA" inexistente).

| UC | Comportamento | Força | Âncora de contrato | Teste | Status |
|---|---|---|---|---|---|
| UC-FCX-01 | Lista turnos com o shape que a tela consome | must | `CU-FIN-20` | `CaixaControllerTest` | 🧪 |
| UC-FCX-02 | Filtro por turno aberto/fechado | should | `CU-FIN-20` | `CaixaControllerTest` | 🧪 |
| UC-FCX-03 | `?limit` é clampado (10..200), não recusado | should | `CU-FIN-20` | `CaixaControllerTest` | 🧪 |
| UC-FCX-04 | Turno de outro negócio nunca aparece | must `[T0]` | `CU-FIN-21` + ADR 0093 | `CaixaControllerTest` | 🧪 |
| UC-FCX-05 | Sem `view_cash_register` a tela é 403 | must | `CU-FIN-22` | `CaixaControllerTest` | 🧪 |
| UC-FCX-06 | Lançar título do caixa fechado: permissão, empresa e sem duplicar | must `[T0]` `[V0]` | ADR 0183 PR C | `CaixaLancarRetroativoContratoTest` | 🧪 |
| UC-FCX-07 | "Lançar agora" pede confirmação no diálogo do DS e só posta ao confirmar | should | ADR 0183 PR C | `tests/js/financeiro-ux-caixa-extrato-categorias.test.tsx` | 🧪 |
| UC-FCX-08 | O título do caixa não repete venda que já tem conta própria nem a abertura | must `[V0]` | ADR 0183 PR C | `TurnoDoCaixaTest` | 🧪 |

---

## UC-FCX-01 · Listar os turnos de caixa com o shape que a tela consome `[must]`
- **Persona:** Eliana [E] — abre a tela e vê os turnos do negócio sem depender do POS legado.
- **Aceite:** Dado usuário com `view_cash_register` · Quando abre `/financeiro/caixa` · Então recebe 200 renderizando o componente `Financeiro/Caixa/Index` com as props que a tela usa (lista de caixas, estatísticas, filtros e links) — **não** uma página vazia nem um redirect.
- **Teste:** `CaixaControllerTest` ("UC-FCX-01 · renderiza Inertia component Financeiro/Caixa/Index com shape esperado").
- **Regressão que defende:** refactor do controller que troca o nome do componente Inertia ou some com uma prop e deixa a tela em branco.
- **Status: 🧪**

## UC-FCX-02 · Filtrar por turno aberto/fechado `[should]`
- **Persona:** Larissa — no fim do dia quer só o que está **aberto** para fechar.
- **Aceite:** Dado turnos em estados diferentes · Quando aplica `?status=open` · Então só turnos abertos voltam na listagem.
- **Teste:** `CaixaControllerTest` ("UC-FCX-02 · aplica filtro ?status=open na query").
- **Regressão que defende:** filtro virar decorativo (o `<select>` muda a URL e a query ignora).
- **Status: 🧪**

## UC-FCX-03 · Limite de página é **clampado**, não recusado `[should]`
- **Persona:** qualquer — deep-link/URL editada à mão não pode derrubar a tela.
- **Aceite:** Dado `?limit` fora da faixa aceita · Quando a tela carrega · Então o valor é **ajustado para a borda** (teto 200 · piso 10) e a página responde normalmente — nunca 500, nunca "carrega tudo".
- **Teste:** `CaixaControllerTest` ("UC-FCX-03 · clamp ?limit acima de 200 vira 200" e "UC-FCX-03 · clamp ?limit abaixo de 10 vira 10").
- **Regressão que defende:** `?limit=999999` virando full-table-scan em produção.
- **Status: 🧪**

## UC-FCX-04 · Turno de outro negócio nunca aparece `[T0]` `[must]`
- **Persona:** invariante de plataforma ([ADR 0093] — Tier 0 IRREVOGÁVEL).
- **Aceite:** Dado dois negócios com turnos · Quando o usuário do negócio A abre a tela · Então **nenhum** turno do negócio B aparece na listagem nem nas estatísticas.
- **Teste:** `CaixaControllerTest` ("UC-FCX-04 · Tier 0 multi-tenant — não vaza caixa de outro business").
- **Regressão que defende:** query montada em `DB::table('cash_registers')` cru esquecer o `business_id` — risco real, porque esta tela **não** usa Eloquent com global scope.
- **Status: 🧪**

## UC-FCX-05 · Sem permissão, a tela é negada `[must]`
- **Persona:** operador sem alçada de caixa.
- **Aceite:** Dado usuário **sem** a permissão `view_cash_register` · Quando tenta abrir `/financeiro/caixa` · Então recebe **403** (negado), não a tela vazia.
- **Teste:** `CaixaControllerTest` ("UC-FCX-05 · bloqueia user sem permission view_cash_register (403)").
- **Regressão que defende:** middleware de permissão removido num refactor de rota, expondo o caixa a todo mundo do negócio.
- **Status: 🧪**

---

## UC-FCX-06 · Lançar o título do caixa fechado `[T0]` `[V0]` `[must]`
- **Âncora:** ADR 0183 PR C (`POST /financeiro/caixa/{id}/lancar`).
- **Aceite:** Dado caixa fechado da empresa da sessão · Quando quem tem `financeiro.lancamentos.create` lança · Então nasce 1 título quitado com o valor das movimentações do caixa, e lançar de novo não duplica. Sem a permissão, 403. Caixa de outra empresa ou ainda aberto, 404.
- **Teste:** `CaixaLancarRetroativoContratoTest` (4 casos, valor por dois caminhos).
- **Regressão que defende:** a ponte voltar a quebrar em silêncio, ou um caixa alheio gerar título.
- **Status: 🧪**

## UC-FCX-07 · Lançar pede confirmação antes de gravar `[should]`
- **Âncora:** ADR 0183 PR C (a mesma rota do UC-FCX-06) + gap Error-recovery do scorecard (`confirm()` nativo).
- **Aceite:** Dado um turno fechado ainda sem título · Quando clica em "Lançar agora" · Então abre o diálogo "Lançar o caixa #N no Financeiro?" e nada é gravado; Cancelar fecha sem gravar; "Lançar no Financeiro" posta uma vez em `/financeiro/caixa/{id}/lancar`, e só aquela linha mostra "Lançando…".
- **Teste:** `tests/js/financeiro-ux-caixa-extrato-categorias.test.tsx` (3 casos `UC-FCX-07 · …`, eixo cliente — vitest não alimenta o manifesto G-7, por isso 🧪).
- **Regressão que defende:** voltar o `confirm()` nativo, ou o clique gravar sem confirmação.
- **Status: 🧪**

## UC-FCX-08 · O título do caixa leva só o que o Financeiro ainda não tem `[V0]` `[must]`
- **Âncora:** ADR 0183 PR C + decisão de [W] em 24/12/2026 (a venda da tela passou a entrar no turno).
- **Aceite:** Dado um turno com abertura de 100,00, uma venda paga de 80,00 e outra com 30,00 pagos e o resto a receber · Quando lanço o caixa fechado · Então o título nasce com 80,00: a abertura é troco e os 30,00 já têm baixa no título da própria venda.
- **Teste:** `tests/Feature/Sells/TurnoDoCaixaTest.php` — `UC-FCX-08`.
- **Regressão que defende:** o mesmo dinheiro contado duas vezes no Financeiro.
- **Status: 🧪**

## UC-FCX-09 · Sobra e falta do fechamento, por forma, e o "conferi" de outra pessoa
- **Aceite:** Dado a função ligada · Quando o turno é fechado com diferença · Então a lista mostra a sobra ou falta de cada forma e a justificativa · E quem fechou não confere o próprio fechamento.
- **Teste:** `Modules/Financeiro/Tests/Feature/FuncoesDoFinanceiroContratoTest.php` — `UC-FCX-09`.
- **Regressão que defende:** diferença de caixa sem registro.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

> Regra G-2: UC declarado sem teste citando o id = órfão. Itens SEM token de UC até existir teste real.

- **[BACKLOG] Abrir turno de caixa pela tela React** — hoje **não existe**: o React linka
  `links.cash_register_legacy` (Blade `resources/views/cash_register/index.blade.php`, botão "add").
  **É paridade pendente, e a decisão de virar Non-Goal ou US é do [W]** (SDD §5.4/§6.3 CU-FIN-23).
- **[BACKLOG] Fechar turno pela tela React** — idem; a Blade tem `close_register_modal.blade.php`.
- **[BACKLOG] Detalhe do turno (vendas/produtos/pagamentos do período)** — Blade tem
  `register_details` + `register_product_details` + `payment_details`; o React só lista.

## Como rodar a suíte
1. **Pest (MySQL real):** lane `financeiro-pest.yml` (check **required** `PHP / Pest (Financeiro · MySQL)`).
2. **Cadência:** rodar ao fim de toda mexida na tela. UC ❌ = regressão → lição + conserto.

## Trilha do tempo

- 2026-12-24 · [CC] US-FIN-099: funções novas, desligadas por empresa. Com elas desligadas a tela não muda.
- 2026-07-27 · [CC] **criado** na onda `sdd-from-source` (passo 5 · Onda 2), junto com o primeiro SDD
  do módulo. Os 5 UC derivam do SDD §6.3; o `CaixaControllerTest` (que já existia e **não rodava em
  lane nenhuma**) passa a citar os UC no título e entra na allowlist da `financeiro-pest.yml` —
  antes disso era cobertura que nunca produzia veredito ("verde impossível"). Nenhum corpo de teste
  foi alterado; nenhum status nasceu ✅ (o veredito é da lane — G-7). Achado de paridade registrado
  no backlog: **abrir/fechar turno não existe no React**, vive na Blade do core.

- 2026-12-06 · [CC] lote de usabilidade do Financeiro: status do turno com o `Badge` do DS, filtro com `Segmented`, banner e coluna Financeiro sem emoji, diálogo de confirmação no lugar do `confirm()` (UC-FCX-07), carregando por linha, estado vazio com ação e tabela com legenda e cabeçalhos para leitor de tela. Nenhum valor foi recalculado.

- 2026-12-09 · [W+C] revalidado (bump `last_run`): a barra de abas do Financeiro saiu da linha do título
  para uma linha própria (`FinanceiroAbas` no `below` do PageHeader, PR #12170), com as abas que cabem
  no espaço e o resto no `⋯`. Só o chrome do header mudou — botões, filtros, dados e cálculo intocados;
  nenhum UC desta tela fala da barra de abas, então nenhum muda de status.

[ADR 0093]: ../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md
