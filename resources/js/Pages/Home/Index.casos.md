---
id: resources-js-pages-home-index-casos
casos: Dashboard · Visão geral · /home
irmaos: Index.charter.md (lei) · Index.tsx (tela) · _components/GradesPainel.tsx
tecnica: Caso de uso = narrativa + critério de aceite verificável
owner: wagner
last_run: "2026-12-31"
---

> ℹ️ **`last_run` 2026-09-04 → 2026-09-11 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.tsx` no [#7224](https://github.com/wagnerra23/oimpresso.com/pull/7224) foi **2 linha(s) de COMENTÁRIO** —
> o path do protótipo (`prototipo-ui/cowork/…` → `prototipo-ui/cowork/Wagner/…`, topologia por dono da ADR 0397).
> Zero JSX estrutural, zero handler, zero prop, zero copy alterada (verificado: `git diff origin/main...HEAD -- resources/js/Pages/Home/Index.tsx`
> só tem linhas iniciadas por `//`, `*` ou `{/*`). **Nenhum UC desta tela foi reexecutado nem revalidado**; o bump é o que o campo
> significa na prática (*trio reconciliado com a tela nesta data*), não afirmação de re-run — mesmo tratamento do #6913.

# Casos de uso — /home (Visão geral)

> **Status:** ✅ passa (provado por teste) · 🧪 em teste (Pest escrito, aguarda run verde) · ⬜ não verificado · ❌ quebrou.

> Trio nascendo **forward-only** sobre tela já viva (`status: live`, charter v5). Os UC abaixo derivam do **contrato** — [`Index.charter.md`](Index.charter.md) (lei, §Goals + §Non-Goals + §Test plan) + [`memory/requisitos/Dashboard/SPEC.md`](../../../../memory/requisitos/Dashboard/SPEC.md) (US-DASH-001..006) + [`RUNBOOK-home-index.md`](../../../../memory/requisitos/Dashboard/RUNBOOK-home-index.md) — **nunca** do `.tsx`. Persona: **Larissa [L]** (dona PME vestuário ROTA LIVRE) + qualquer user logado UPOS. Desktop ≥1024px.

> **Por que todos nascem 🧪 e não ✅:** os 18 testes existem e rodam na lane `dashboard-pest.yml`, mas o `✅` é **derivado**, não declarado — vem do manifesto [`scripts/casos-test-results.json`](../../../../scripts/casos-test-results.json) que o `casos:results` gera a partir do JUnit do CI (gate G-7). Até a primeira run publicar o veredito por-UC, escrever `✅` aqui seria afirmar sem recibo. O estado honesto é 🧪.

> **Cobertura:** 29 UC-DASH. UC-DASH-19 é defendido por **três** (concordância, gate e casca). Dois UC são defendidos por um **par** de testes (positivo + controle negativo), e isso é proposital: UC-DASH-10 e UC-DASH-15 protegem uma allowlist, e allowlist só está provada quando se mostra que ela **deixa passar o certo E barra o errado**. Um teste só de cada lado passaria com a allowlist desligada.

---

## UC-DASH-01 — A tela responde "como foi o período" numa carga só
Status: 🧪 (1 teste em `HomeIndexInertiaTest` cita este UC — o componente Inertia e as 5 chaves de payload que o charter promete.)
Missão do charter: o usuário abre `/home` e a janela escolhida responde sem segunda navegação. O controller devolve o componente `Home/Index` com `user_name`, `is_admin`, `can_dashboard_data`, `totals` e `endpoints`.
**Pronto quando:** a rota renderiza o componente `Home/Index` com as 5 chaves presentes, sem 500 e sem tela branca.

## UC-DASH-02 — Cliente final não entra no painel interno
Status: 🧪 (1 teste em `HomeIndexInertiaTest` cita este UC.)
Goal do charter: *customer redirect preservado*. Usuário com `user_type=user_customer` não vê o painel do lojista — é redirecionado pro dashboard de cliente (`Modules/Crm/Http/Controllers/DashboardController`). É separação de audiência, não permissão: o cliente **tem** login válido.
**Pronto quando:** `user_type=user_customer` recebe 302 pro dashboard de cliente, e nenhum dado do painel interno é serializado na resposta.

## UC-DASH-03 — Sem `dashboard.data` a tela abre em shell minimal
Status: 🧪 (1 teste em `HomeIndexInertiaTest` cita este UC.)
Goal do charter: *permission gate `dashboard.data` — sem permission, KPI cards somem*. A tela **não** dá 403: ela abre, mas `totals` vem `null` e os cards não pintam. Quem não pode ver número entra e navega; só não recebe o número.
**Pronto quando:** usuário logado sem `dashboard.data` recebe 200 com `can_dashboard_data=false` e `totals=null` — nunca um `totals` parcial ou zerado, que seria indistinguível de um período sem movimento.

## UC-DASH-04 — Não existe mais fallback Blade
Status: 🧪 (1 teste em `HomeIndexInertiaTest` cita este UC.)
Charter v5: o Blade legado saiu (`views/home/index.blade.php`, os 8 partials, `public/js/home.js`, `indexLegacy()` e o ramo `?legacy=1`). A query string sobrevive como **inerte** — quem tiver o link velho salvo cai na tela React em vez de num 404.
**Pronto quando:** `GET /home?legacy=1` devolve 200 renderizando o componente React `Home/Index`, e nenhuma view Blade de home é resolvida no caminho.

## UC-DASH-05 — Tier 0: o filtro de loja não vaza location de outro business
Status: 🧪 (1 teste em `HomeIndexInertiaTest` cita este UC.)
Invariante [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) (multi-tenant Tier 0, IRREVOGÁVEL). O seletor de loja é alimentado por `BusinessLocation::forDropdown` sob `session('user.business_id')`. Location é nome de unidade física — vazar a lista já entrega a topologia do concorrente, antes de qualquer número.
**Pronto quando:** o payload de um usuário do business A não contém **nenhuma** location pertencente ao business B.

## UC-DASH-06 — `totals` expõe os 8 campos canônicos, nem mais nem menos
Status: 🧪 (1 teste em `HomeIndexInertiaTest` cita este UC.)
Guard de contrato do charter: `total_sell`, `net`, `invoice_due`, `total_expense`, `total_purchase`, `purchase_due`, `total_sell_return`, `total_purchase_return`. São os 4 KPI mais as 4 contrapartidas. Campo a menos quebra card; campo a mais é capacidade entrando sem passar pelo charter.
**Pronto quando:** `totals` tem exatamente essas 8 chaves — o teste falha tanto na ausência quanto no excesso.

## UC-DASH-07 — Cada aba de grade tem o seu próprio gate
Status: 🧪 (1 teste em `GradesDoPainelTest` cita este UC.)
US-DASH-005. As 8 grades herdadas do Blade têm gates distintos (`sell.view`/`direct_sell.view`, `purchase.view`, `stock_report.view`, `so.view_*`, `purchase_order.view_*`, `purchase_requisition.view_*`, `access_shipping` e variantes). Sem permissão a aba **some** — não aparece desabilitada. Aba cinza anuncia a existência de um dado que a pessoa não pode ver.
**Pronto quando:** usuário sem a permissão de uma grade não recebe aquela aba no catálogo servido, e as demais continuam presentes.

## UC-DASH-08 — Sem `dashboard.data` não há aba nenhuma
Status: 🧪 (1 teste em `GradesDoPainelTest` cita este UC.)
O Blade tinha **duas camadas**: um `@if(can('dashboard.data'))` externo (linhas 369→1013) e, dentro dele, um `@can` por grade. As duas são reproduzidas. Este UC defende a externa: ela é a que um refactor "simplificador" apaga por parecer redundante.
**Pronto quando:** usuário **com** a permissão de uma grade específica mas **sem** `dashboard.data` não recebe aba alguma — a camada externa vence a interna.

## UC-DASH-09 — Aba condicional some quando o setting do business está desligado
Status: 🧪 (1 teste em `GradesDoPainelTest` cita este UC — usa "Lotes a vencer" / `enable_product_expiry` como a instância medida.)
Três das 8 grades dependem de setting do business, não só de permissão: `enable_product_expiry`, `enable_purchase_order`, `enable_purchase_requisition`. É por isso que uma sondagem de runtime vê 5 abas num business e 8 noutro — e por que "some uma aba" não é bug antes de checar o setting.
**Pronto quando:** com `enable_product_expiry` desligado a aba de validade não é servida, mesmo pra usuário que tem `stock_report.view`.

## UC-DASH-10 — Aba inválida ou não-permitida na URL não estoura nem vaza
Status: 🧪 (2 testes em `GradesDoPainelTest` citam este UC — o par completo: aba **desconhecida** cai na primeira permitida, e aba **conhecida mas não-permitida** não é servida nem quando pedida explicitamente. Só o primeiro seria alarme sem controle: um servidor que aceitasse qualquer aba pedida passaria nele.)
Goal do charter: o estado da aba vive em **query string**, nunca em session. Query string é editável pelo usuário, então ela é superfície de entrada: `?aba=qualquer-coisa` degrada pra primeira aba permitida, e `?aba=<uma que ele não pode ver>` é recusada como se não tivesse sido pedida.
**Pronto quando:** aba desconhecida cai na primeira **permitida** sem exceção, e aba sem permissão não é servida nem sob pedido explícito na URL.

## UC-DASH-11 — Tier 0: a grade não devolve linha de outro business
Status: 🧪 (1 teste em `GradesDoPainelTest` cita este UC.)
Invariante [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) aplicada ao conteúdo, não só ao filtro (UC-DASH-05 cobre o filtro). O [`GradesDoPainelService`](../../../../app/Services/Dashboard/GradesDoPainelService.php) tem query própria — e query própria é exatamente onde o global scope costuma ser esquecido.
**Pronto quando:** a grade servida a um usuário do business A não contém nenhuma linha do business B, em nenhuma das abas.

## UC-DASH-12 — Paridade de critério com o endpoint legado
Status: 🧪 (1 teste em `GradesDoPainelTest` cita este UC.)
O Non-Goal dos endpoints AJAX cria uma duplicação deliberada: o React lê pelo `GradesDoPainelService` (query própria, porque os endpoints legados devolvem HTML dentro das células), enquanto `/home/sales-payment-dues` segue de pé. Duas implementações do mesmo critério **divergem em silêncio** — este UC é o que torna a divergência barulhenta.
**Pronto quando:** a aba `venc-venda` e o endpoint `/home/sales-payment-dues` reportam os mesmos títulos de venda vencendo, pro mesmo business e período, menos os que não têm nada a receber: esses só o endpoint legado lista (UC-DASH-26).

## UC-DASH-13 — Non-Goal GUARD: os 4 endpoints AJAX seguem respondendo
Status: 🧪 (1 teste em `GradesDoPainelTest` cita este UC.)
Non-Goal do charter: `/home/get-totals`, `/home/product-stock-alert`, `/home/purchase-payment-dues`, `/home/sales-payment-dues` ficam intactos. ⚠️ A **razão original caducou** — eles serviam o `home.js` do Blade, que saiu, e hoje são código sem chamador. O guard não afirma que são usados; afirma que **não foram removidos de carona**. Aposentá-los é decisão [W] e PR próprio.
**Pronto quando:** as 4 rotas respondem 200 pra usuário autorizado. Quando [W] decidir aposentá-las, este UC sai no **mesmo** PR que as remove — guard órfão defendendo código morto é pior que guard nenhum.

## UC-DASH-14 — O catálogo declara as 8 grades do Blade, e nenhuma inventada
Status: 🧪 (1 teste em `GradesDoPainelTest` cita este UC.)
Medição que definiu o escopo (charter v4): o Blade tem **8** grades — não 5, não 9. O protótipo desenha 9; a nona ("Fluxo de caixa") **não tem fonte no Blade** e por isso não existe aqui. Este UC trava os dois lados: grade que sumiu é capacidade perdida, grade a mais é capacidade **inventada**, que é o modo de falha mais caro porque parece feature.
**Pronto quando:** o catálogo tem exatamente as 8 chaves canônicas, e "Fluxo de caixa" não está entre elas.

## UC-DASH-15 — Ordenação só aceita coluna da allowlist
Status: 🧪 (2 testes em `GradesDoPainelTest` citam este UC — o par positivo/negativo: coluna **da** allowlist ordena de verdade, coluna **fora** dela não vira SQL. O positivo sozinho passaria com a ordenação inerte; o negativo sozinho passaria com a ordenação desligada. Só o par prova que ela funciona **e** é fechada.)
A coluna de ordenação chega por query string, então é entrada não-confiável interpolada perto de SQL. A allowlist é a fronteira. Contexto que o par cobre: a ordenação já esteve **inerte** em produção uma vez (corrigida em 2026-08-28) — um teste que só verificasse a recusa teria ficado verde o tempo todo.
**Pronto quando:** coluna da allowlist muda de fato a ordem das linhas, **e** coluna fora dela não altera a query nem estoura — degrada pro default.

## UC-DASH-16 — `ordenaveis()` espelha o `sortable` da âncora
Status: 🧪 (1 teste em `GradesDoPainelTest` cita este UC — "situação NÃO ordena" é a instância medida.)
O backend expõe quais colunas são ordenáveis e o frontend pinta o cabeçalho clicável a partir disso. Se as duas listas divergem, a UI oferece uma ordenação que o servidor recusa — e o usuário lê o silêncio como bug do sistema. `situacao` é derivada em PHP (não é coluna de banco) e por isso **não** ordena.
**Pronto quando:** o conjunto devolvido por `ordenaveis()` é idêntico ao `sortable` declarado na âncora da grade, com `situacao` fora dos dois.

## UC-DASH-17 — As âncoras do contrato chegam ao DOM, não só ao fonte
Status: 🧪 (1 teste em `VisaoGeralIndexTest` cita este UC, em 2 viewports — 1280 Larissa e 1440 Eliana.)
O gate `contrato-de-tela` lê as 5 âncoras `data-contract` na **ordem do fonte** — o próprio [`Index.tsx`](Index.tsx) diz isso no comentário da linha 287. Ler o fonte não prova que a âncora **chega ao DOM**, e a diferença já mordeu nesta tela: o [#6395](https://github.com/wagnerra23/oimpresso.com/pull/6395) (2026-08-28) corrigiu literalmente *"a âncora do cabeçalho nunca chegou ao DOM"*, com o gate verde o tempo todo. O risco não é histórico, é estrutural: 4 das 5 âncoras estão em **componentes React** (`<KpiGrid data-contract="kpis">`, `<Grid data-contract="graficos">`), e só chegam ao HTML porque esses componentes espalham `{...rest}`. Trocar um deles por um que não espalhe apaga a âncora sem mudar uma linha do `Index.tsx`.
**Pronto quando:** as 4 âncoras síncronas (`cabecalho`, `kpis`, `contrapartidas`, `grades`) existem no DOM renderizado, e a ordem observada é **subsequência** da canônica `cabecalho > kpis > contrapartidas > graficos > grades`. Subsequência e não igualdade porque `graficos` vive sob `<Deferred>` e some com série vazia — cobrá-lo cravaria a fixture do dia; o que não pode é vir **trocada**.

## UC-DASH-18 — A tela não tem violação crítica de a11y, e nenhum gráfico é desenho mudo
Status: 🧪 (2 testes em `VisaoGeralIndexTest` citam este UC — o axe e a concordância gráfico↔tabela.)
Duas metades do mesmo contrato. A primeira é o piso de a11y no browser real: `axe-core` nível 0 (CRITICAL only), o mesmo ratchet do `A11yAxeBrowserTest` — escolhido lá como baseline explícito em vez de allowlist de violações. A segunda defende o que o `Chart` do DS **não** entrega sozinho: ele desenha SVG puro, então quem não enxerga o desenho não recebe número nenhum. A alternativa textual (`SerieAcessivel`, tabela `sr-only` com total e pico) existe desde [`Index.tsx:352`](Index.tsx) e nenhum gate a defendia.
**Pronto quando:** `assertNoAccessibilityIssues(level: 0)` passa na tela autenticada, **e** o painel de gráficos tem tantas tabelas `sr-only` quanto SVGs desenhados.

> **Revalidado 2026-09-03** (a tela mudou: o hero ganhou o sparkline da âncora). O critério acima segue valendo **sem alteração** porque ele mede o painel `[data-contract="graficos"]`, e o sparkline vive no card do KPI, fora dele. Lá o SVG é **decorativo** e está `aria-hidden`: o valor do período e o delta já estão em TEXTO no mesmo card. Nos 2 gráficos do painel o dado não está escrito em lugar nenhum — por isso lá a tabela `sr-only` é obrigatória, e aqui seria ruído. A segunda metade é escrita como **concordância**, nunca presença: `0|0` (tenant sem venda) passa e `1|0` (alguém removeu o `SerieAcessivel`) falha — exigir a tabela sempre reprovaria o estado legítimo de série vazia.

## UC-DASH-19 — O atalho de Pendências não promete número que a aba não entrega
Status: 🧪 (3 testes em `GradesDoPainelTest` citam este UC.)
O charter v6 (§Goals) manda o painel listar "as abas que têm algo esperando agora — rótulo canônico da aba + total". O risco que o próprio charter nomeou ao manter isto em §Backlog por duas versões é o que este UC defende: *"ele repete o que as abas já dizem"*. Repetir **é** o contrato — o perigo é repetir **errado**. Se o painel contar por um predicado próprio, ele diverge da grade e o usuário clica em "3" e encontra 5 linhas; a partir daí o atalho é pior que a ausência dele, porque ensina a não confiar no número. Por isso o total sai do mesmo [`GradesDoPainelService::linhas()`](../../../../app/Services/Dashboard/GradesDoPainelService.php) que serve a aba, e não de uma contagem paralela.

A segunda metade é a fronteira do escopo: a âncora resume **5** das 8 abas, e as 3 de fora (`pedidos`, `compras-abertas`, `requisicoes`) são fluxo em andamento, não pendência. O teste concede as permissões dessas três de propósito — sem isso, o assert de que não aparecem passaria por falta de permissão em vez de por escolha da âncora, e seria verde sem defender nada.

A terceira é o gate de sempre: sem `dashboard.data` a prop nem é registrada, igual a `charts` e `totals` — a casca continua casca.

**Pronto quando:** o conjunto devolvido por `pendencias()` é **idêntico** — nos dois sentidos — ao derivado de `linhas(aba)->total()` sobre as 5 abas da âncora, mantendo só as de total > 0; nenhuma das 3 abas de fluxo aparece mesmo com permissão concedida; aba sem permissão não aparece; e sem `dashboard.data` a prop `pendencias` é `null`.

> ⚠️ **Este UC já nasceu com um verde que não valia, e o registro fica.** A primeira versão do teste de concordância fazia `markTestSkipped` quando o tenant não tinha nada pendente. Ela **pulou de fato** na primeira run do CI (`PHP / Pest (Dashboard · MySQL)`, 2026-09-04: `4 skipped, 17 passed`) — a invariante central do UC não executou, enquanto a lane reportava verde. Skip loud é melhor que verde silencioso, mas continua não sendo execução ([LC-13](../../../../memory/LICOES_CODE.md)).
>
> O conserto **não** foi fabricar dado no tenant: `seededTenant()` é o biz=98, criado pelo **seed** e compartilhado por 16 lanes — fabricar ali é o que a lápide de 2026-08-24 barra, e o dono seria o seed, em PR próprio. O conserto foi **reescrever o assert como igualdade nos dois sentidos**: `pendencias()` tem de ser idêntico ao derivado de `linhas()`. No tenant sem movimento isso afirma que o painel não inventa linha nem exibe zero; com movimento, afirma a concordância. Sem skip, sempre executa.

---

## UC-DASH-20 — A empresa cresce e a tela inicial não fica mais pesada
Status: 🧪 (`DesempenhoDaPlataformaTest`.)
- **Aceite:** Dado a empresa com pouco dado e depois com 150 clientes, vendas, compras e despesas a mais · Quando abro o início e as listas · Então o número de consultas ao banco não cresce e cada lista devolve só uma página.

## UC-DASH-21 — A versão de cada módulo é lida uma vez por pedido
Status: 🧪 (`DesempenhoDaPlataformaTest`.)
- **Aceite:** Dado as dezenas de módulos do sistema · Quando a tela pergunta quais estão instalados · Então o banco é consultado uma vez só · E instalar ou remover um módulo vale na hora.

## UC-DASH-22 — Cem pessoas usando ao mesmo tempo, sem erro
Status: 🧪 (`DesempenhoDaPlataformaTest`; medida: `php artisan desempenho:medir`.)
- **Aceite:** Dado um ambiente de teste · Quando cem pessoas, cada uma com a própria sessão, clicam em 10 segundos no início e nas listas · Então nenhum pedido falha e 95% respondem em até 3 segundos · E a medida se recusa a rodar em produção ou em outro endereço, e apaga o que criou.
- **Medido em 2026-12-25** (4 processadores, sem os caches de produção): nenhum erro; 95% entre 0,31 e 0,66 segundo. Todas no mesmo instante: nenhum erro, 95% em até 11 segundos.

## UC-DASH-23 — Relatório de um ano abre rápido com muito dado
Status: 🧪 (`DesempenhoDaPlataformaTest`; medida: `php artisan desempenho:medir --vendas=20000 --pessoas=1`.)
- **Aceite:** Dado um ano com 20 mil vendas, 2 mil compras e 2 mil despesas · Quando abro os dez relatórios principais do ano inteiro · Então cada um responde em até 3 segundos.
- **Medido em 2026-12-25:** o mais demorado, produtos vendidos, levou 1,3 segundo; os outros, entre 0,2 e 1,1.

## UC-DASH-24 — Os números do Painel da Jana ficam na Visão geral
Status: 🧪 (`NumerosDaVisaoGeralTest` e `visao-geral-analises.test.tsx`.)
- **Aceite:** Dado vendas pagas, pagas pela metade, vencidas e de outra empresa · Quando abro a Visão geral · Então vejo o ticket médio no cartão Vendas e os cartões Vencido, Melhores clientes, Formas de pagamento e Pararam de comprar · E ticket, clientes e formas seguem o período e a loja escolhidos, com a mesma soma do cartão Vendas · E o vencido conta só o que falta receber hoje, já sem o que entrou pelo Financeiro.
- **Diferença do Painel da Jana, de propósito:** lá, ticket, clientes e formas somam desde a primeira venda da empresa, e a venda paga pela metade entra inteira no vencido.

## UC-DASH-25 — Nome de cliente só para quem já podia ver no Painel
Status: 🧪 (`NumerosDaVisaoGeralTest` e `visao-geral-analises.test.tsx`.)
- **Aceite:** Dado uma pessoa sem acesso à Jana, ou uma empresa sem a Jana Pro · Quando abro a Visão geral · Então aparece só o Vencido, e os nomes não vão na resposta do servidor · E sem `dashboard.data` não vem número nenhum.

## UC-DASH-26 — Venda sem nada a receber não aparece como vencimento
Status: 🧪 (`NumerosDaVisaoGeralTest`.)
- **Aceite:** Dado uma venda marcada como parcial, mas com o total já pago ou pago a mais · Quando abro a Visão geral · Então ela não aparece em Vencimentos de venda nem na conta de Pendências · E a venda que ainda deve continua lá, com o troco descontado do que foi pago · E a grade e o cartão Vencido dizem o mesmo.

## UC-DASH-27 — Trocar a loja ou o período troca todos os números que dependem deles
Status: 🧪 (`visao-geral-recarga-por-loja.test.tsx`, com o roteador do Inertia de verdade, e `NumerosDaVisaoGeralTest`, do lado do servidor.)
- **Aceite:** Dado a Visão geral aberta numa loja e no atalho Mês · Quando troco a loja · Então totais, variação, gráficos, pendências, análises e grade passam a ser da loja nova, e o atalho Mês continua · Quando troco o período · Então totais, variação e análises passam a ser do período novo, e a loja escolhida continua · E enquanto a resposta não chega, os painéis que vão mudar dizem que estão carregando.
- **O que depende de quê:** a loja muda `totals`, `deltas`, `charts`, `analises`, `grade` e `pendencias`; o período muda só `totals`, `deltas` e `analises`. Os gráficos têm janela própria (30 dias e ano fiscal), e a grade e as pendências olham o estado de agora.

## UC-DASH-28 — O seletor de loja diz de qual loja são os números
Status: 🧪 (`visao-geral-recarga-por-loja.test.tsx`.)
- **Aceite:** Dado um endereço que já traz a loja · Quando abro a Visão geral, recarrego a página ou troco de aba · Então o seletor mostra aquela loja, e não "Todas as lojas" · E quando escolho "Todas as lojas", a loja sai do endereço e os números passam a ser de todas.

## UC-DASH-29 — As vendas do último dia do ano fiscal entram nos gráficos
Status: 🧪 (`NumerosDaVisaoGeralTest`.)
- **Aceite:** Dado vendas feitas a qualquer hora do último dia do ano fiscal · Quando abro a Visão geral nesse dia · Então elas aparecem em Vendas por dia e em Vendas por mês, com a mesma soma do cartão Vendas · E as vendas do ano anterior e do seguinte continuam fora do ano.

## Primeiros passos — onboarding guiado (US-SUPER-012)

> Derivados de [`memory/requisitos/Superadmin/SPEC.md`](../../../../memory/requisitos/Superadmin/SPEC.md) US-SUPER-012 e do protótipo `prototipo-ui/cowork/Wagner/primeiros-passos-page.jsx` (shell integrado), nunca do `.tsx`. Atrás da flag `onboardingPrimeirosPassos`, que nasce **desligada**. Testes: `tests/Feature/Home/PrimeirosPassosContratoTest.php`.

## UC-PPAS-01 — Flag desligada, nada muda na Visão geral
- **Persona:** dono de empresa nova abrindo a Visão geral com a flag `onboardingPrimeirosPassos` desligada.
- **Aceite:** Dado a flag desligada · Quando abro a Visão geral · Então a prop `primeiros_passos` vem `null`; e Quando chamo `POST /home/primeiros-passos` · Então a resposta é 404.
- **Teste:** `tests/Feature/Home/PrimeirosPassosContratoTest.php` — `UC-PPAS-01 flag desligada: a Visão geral não registra a prop e o endpoint responde 404`.
- **Regressão que defende:** feature nova nasce atrás de flag desligada (US-SUPER-012); ninguém vê o card antes da decisão de ligar.
- **Status: ⬜** — não verificado; o teste ainda não rodou no CI.

## UC-PPAS-02 — Quem configura a empresa vê os 6 passos, na ordem
- **Persona:** dono ou administrador com `business_settings.access`, flag ligada.
- **Aceite:** Dado a flag ligada e a permissão · Quando abro a Visão geral · Então `primeiros_passos` é prop **deferida** (fora do first-paint); e Quando o partial reload a pede · Então vêm 6 passos nesta ordem: dados da empresa, certificado e fiscal, primeiro produto, primeiro cliente, primeira venda, convite à equipe — cada um com o link da tela que já existe.
- **Teste:** `tests/Feature/Home/PrimeirosPassosContratoTest.php` — `UC-PPAS-02 flag ligada e quem configura a empresa: a prop é deferida e traz os 6 passos na ordem`.
- **Regressão que defende:** US-SUPER-012 (a ordem dos passos e o "cada passo leva à tela existente") e a regra `Inertia::defer` para prop com consulta.
- **Status: ⬜** — não verificado; o teste ainda não rodou no CI.

## UC-PPAS-03 — Funcionário sem permissão de configurar a empresa não vê o card
- **Persona:** funcionário sem `business_settings.access`, flag ligada.
- **Aceite:** Dado a flag ligada e o usuário sem a permissão · Quando abro a Visão geral · Então a prop vem `null`; e Quando chamo o endpoint · Então a resposta é 404.
- **Teste:** `tests/Feature/Home/PrimeirosPassosContratoTest.php` — `UC-PPAS-03 sem business_settings.access o card não existe e o endpoint responde 404`.
- **Regressão que defende:** o onboarding é da empresa, e só quem configura a empresa pode pular ou dispensar passos.
- **Status: ⬜** — não verificado; o teste ainda não rodou no CI.

## UC-PPAS-04 — O passo é FEITO pelo dado real da própria empresa
- **Persona:** dono da empresa 98, com a empresa 99 como outra empresa do mesmo sistema.
- **Aceite:** Dado que a empresa 99 tem CNPJ e a 98 não · Quando a 98 abre o card · Então "Dados da empresa" está aberto; e Quando a 98 preenche o CNPJ · Então o passo vira feito. Dado que a 98 não tem certificado ativo · Então "Certificado e fiscal" está aberto, tenha a 99 certificado ou não.
- **Teste:** `tests/Feature/Home/PrimeirosPassosContratoTest.php` — `UC-PPAS-04 o passo é FEITO pelo dado da própria empresa, e o dado de outra empresa não conta`.
- **Regressão que defende:** US-SUPER-012 ("clicar não marca nada; o passo vem do dado") e o isolamento por `business_id` (ADR 0093).
- **Status: ⬜** — não verificado; o teste ainda não rodou no CI.

## UC-PPAS-05 — Pular tira o passo da conta sem fingir que foi feito
- **Persona:** dono da empresa nova que ainda não tem certificado e quer seguir adiante.
- **Aceite:** Dado um passo aberto · Quando clico em Pular · Então o passo fica `pulado` (nunca `feito`) e a escolha fica gravada na empresa (`common_settings.primeiros_passos.pulados`); e Quando clico em Voltar a este passo · Então ele volta a `aberto`.
- **Teste:** `tests/Feature/Home/PrimeirosPassosContratoTest.php` — `UC-PPAS-05 pular tira o passo da conta sem marcar feito, e voltar desfaz — gravado na empresa`.
- **Regressão que defende:** US-SUPER-012 ("cada passo pode ser pulado e retomado; o progresso fica salvo").
- **Status: ⬜** — não verificado; o teste ainda não rodou no CI.

## UC-PPAS-06 — Dispensar esconde o card para a empresa; retomar devolve
- **Persona:** dono da empresa 98, com a empresa 99 como outra empresa do mesmo sistema.
- **Aceite:** Dado o card visível · Quando clico em Dispensar · Então `visivel` fica falso para a empresa; e Quando clico em Retomar · Então volta verdadeiro; em nenhum dos dois o `common_settings` da empresa 99 muda.
- **Teste:** `tests/Feature/Home/PrimeirosPassosContratoTest.php` — `UC-PPAS-06 dispensar esconde o card para a empresa e retomar devolve, sem tocar a outra empresa`.
- **Regressão que defende:** US-SUPER-012 (retomar depois) e o isolamento de escrita por empresa (ADR 0093, tenant 98 × 99).
- **Status: ⬜** — não verificado; o teste ainda não rodou no CI.

## UC-PPAS-07 — Ação ou passo desconhecido é recusado
- **Persona:** qualquer chamada ao endpoint com dados fora da lista.
- **Aceite:** Dado uma `acao` ou um `passo` que não existe · Quando chamo `POST /home/primeiros-passos` · Então volta erro de validação e nada é gravado na empresa.
- **Teste:** `tests/Feature/Home/PrimeirosPassosContratoTest.php` — `UC-PPAS-07 ação ou passo desconhecido é recusado e nada é gravado`.
- **Regressão que defende:** o estado gravado só aceita as 6 chaves e as 4 ações conhecidas.
- **Status: ⬜** — não verificado; o teste ainda não rodou no CI.

---

## UC-PPAS-08 · Quem implanta liga os primeiros passos · `must`

Quem implanta liga os primeiros passos na empresa do cliente pela ficha, e só nela.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-PPAS-08 · quem implanta liga os primeiros passos na empresa do cliente pela ficha, e só nela`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-PPAS-09 · Cada passo pelo dado gravado · `must`

Cada um dos seis passos fica feito pelo dado gravado, um de cada vez.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-PPAS-09 · cada um dos seis passos fica feito pelo dado gravado, um de cada vez`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## Refs

- Lei: [`Index.charter.md`](Index.charter.md) v5 — §Goals, §Non-Goals (cada um vira GUARD), §Test plan
- Tela: [`Index.tsx`](Index.tsx) + [`_components/GradesPainel.tsx`](_components/GradesPainel.tsx)
- SPEC: [`memory/requisitos/Dashboard/SPEC.md`](../../../../memory/requisitos/Dashboard/SPEC.md) — US-DASH-001..006
- RUNBOOK: [`RUNBOOK-home-index.md`](../../../../memory/requisitos/Dashboard/RUNBOOK-home-index.md)
- Testes: `tests/Feature/Home/PrimeirosPassosContratoTest.php` (7) · `tests/Feature/Home/HomeIndexInertiaTest.php` (6) · `tests/Feature/Home/GradesDoPainelTest.php` (15) · `tests/Browser/Home/VisaoGeralIndexTest.php` (3, eixo RENDER)
- Lane do eixo render: `.github/workflows/visual-regression.yml` (step `E2E de render · Home/Visao geral`, **advisory** no nascimento — ADR 0261/0275)
- Lane: `.github/workflows/dashboard-pest.yml` (MySQL real)
- Serviço das grades: [`GradesDoPainelService.php`](../../../../app/Services/Dashboard/GradesDoPainelService.php)
