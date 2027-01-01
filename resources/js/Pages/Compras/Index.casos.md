---
id: resources-js-pages-compras-index-casos
casos: Cockpit de Compras · /compras
irmaos: Index.charter.md (lei) · Index.tsx (código)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: o comportamento é durável — o escopo de quem-vê-o-quê e o contrato de filtro não mudam quando o cockpit ganhar abas novas.
owner: wagner
last_run: "2027-01-01"
last_run_ci: "Revalidado em 2026-11-06 sem reexecucao: o lote 2.6 da auditoria de Compras (#10580) trocou so o comentario da linha 3 do Index.tsx (fato datado no lugar de Waves 6+); nenhum UC nem teste cita esse comentario, nenhum UC muda. Antes: revalidado em 2026-11-04 sem reexecucao: o #10355 (FORJA-138) trocou so a borda inline #c9d6e8 do chip N / M da paginacao por color-mix(in oklch, var(--accent) 25%, transparent), valor do prototipo (.cmp-pager-cur); nenhum UC nem teste cita essa borda, nenhum UC muda. Antes: revalidado em 2026-10-14 sem reexecucao: o #9321 (tema escuro) trocou so as cores inline #fff/#fbf9f3 da barra e do rodape por var(--cmp-paper)/var(--cmp-bg-2), nenhum UC muda. Antes: revalidado em 2026-10-13 pela lane PHP / Pest (Compras · MySQL) — run 38328490401, 47 passed, 134 assertions, 0 skipped, no commit 0d8350c91 que mudou o endereço do Exportar (UC-CMP-11, 5 assertions). Bump exigido pelo G-6 (a tela mudou). Historico: em 2026-09-05 o run 33941351234 (125 assertions) revalidou as ancoras data-contract; UC-CMP-06/07 reconciliados em 2026-08-11."
---

<!-- REVALIDAÇÃO 2027-01-01 (G-6), segunda do dia: nasce o UC-CMP-21. A linha traz o motivo de a compra não poder ser
     editada, e o menu apaga as ações de edição. Consulta, filtro e valores não mudam; os UC-CMP-01..20 não mudam. -->

<!-- REVALIDAÇÃO 2027-01-01 (G-6): nasce o UC-CMP-20. As ações da linha seguem o protótipo (três ícones à vista e o
     menu "⋮") e passam a obedecer às permissões que o servidor já mandava. Os UC-CMP-01..19 não mudam. -->

<!-- REVALIDAÇÃO 2026-12-31 (G-6, ADR 0511): a mudança na tela é só o recuo do título e dos blocos, para alinhar com o menu por ramo. Nenhum caso muda. -->

<!-- REVALIDAÇÃO 2026-12-29 (G-6), segunda do dia: nasce o UC-CMP-18. O Index.tsx troca as 4 abas pelos filtros do
     protótipo, resolvidos no servidor. O UC-CMP-06 segue valendo com o filtro Etapa, que emite o status core; os
     demais não mudam. -->

<!-- REVALIDAÇÃO 2026-12-29 (G-6): nasce o UC-CMP-17. O filtro do ComprasService passa a ser um só para a
     lista e o rodapé, e a busca acha a nota. O Index.tsx não muda; os UC-CMP-01..16 não mudam. -->

<!-- REVALIDAÇÃO 2026-12-22 (G-6): o Index.tsx passa a cumprir os atalhos que o rodapé já anunciava,
     "/" e Esc (UC-CMP-16). Consulta, filtro e valores não mudam; os UC-CMP-01..15 não mudam. -->

<!-- REVALIDAÇÃO 2026-12-14 (onda E parte 3): o Index.tsx mostra no topo os cartões do gerente das
     compras (pedido atrasado e estoque mínimo, UC-CMP-14) e perdeu o selo morto "filtros · Em breve",
     que nenhum UC, teste ou charter citava. O Drawer troca o jargão "Wave 6" por onde a NF-e do
     fornecedor é tratada (Fiscal, Notas recebidas). Os UC-CMP-01..13 não mudam. -->

<!-- REVALIDAÇÃO 2026-12-10 (G-6, onda 5 do roteiro Devolução V3.2): o Index.tsx passa ao
     AcoesDropdown o `podeDevolver` (permissions.update + compra recebida + linhas_com_saldo > 0, um
     subselect novo do ComprasService). O item "Reembolso de compra" virou "Devolver ao fornecedor":
     some sem permissão e sem saldo, e não some mais só porque a compra já teve uma devolução (várias
     parciais por compra). Nenhum UC desta tela cita esse item; a regra é o UC-DCREG-09 de
     PurchaseReturn/Registrar.casos.md. -->

# Casos de Uso & Aceite — Cockpit de Compras (`/compras`)

> **Âncora:** os UC derivam dos CU do
> [SDD §6.1](../../../../memory/requisitos/Compras/SDD-tela-cockpit-compras-v1.0.md) — `CU-COM-01`,
> `CU-COM-02`, `CU-COM-03`, `CU-COM-04`, `CU-COM-05`, `CU-COM-06`, `CU-COM-07` e `CU-COM-08` —
> **nunca do `Index.tsx`**: teste derivado do código é tautológico e trava o desvio em vez de
> pegá-lo ([proibicoes §5](../../../../memory/proibicoes.md) 2026-06-05).
>
> **Por que este arquivo nasce agora:** completa o trio da tela (o charter existe desde 2026-05-21;
> `casos.md` faltava — `npm run screen:files -- Compras/Index` acusava `✗ .casos.md`). É o chip **S1**
> da Onda 1 do [passo 5](../../../../memory/requisitos/_Governanca/programa-ondas/passo-5-sdd-por-modulo.md),
> e fecha 4 das 5 lacunas que `node scripts/governance/requisitos-status.mjs Compras` nomeava
> (US-COM-006/007/009/011 marcadas `done` **sem contrato**).
>
> ⚖️ **FORÇA DO VEREDITO — leia antes de confiar no status.** A lane
> `PHP / Pest (Compras · MySQL)` (`.github/workflows/compras-pest.yml`) é **ADVISORY**: ela não está
> em [`governance/required-checks-baseline.json`](../../../../governance/required-checks-baseline.json)
> (as lanes Pest **required** são Financeiro, NfeBrasil e Unit). **Reprova visível, não bloqueia merge.**
> O que bloqueia merge aqui é o `Casos-coverage · ratchet` (G-1 trio + G-2 UC↔teste), que é required.
>
> **Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC, veredito pendente da lane ·
> ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | Caso de uso | Prio | Âncora (SDD §6) | Teste | Status |
|----|-------------|------|-----------------|-------|--------|
| UC-CMP-01 | Listagem não mostra compra de outro business | must `[T0]` | `CU-COM-02` item 1 | `MultiTenantTest` | 🧪 |
| UC-CMP-02 | Detalhe cross-tenant responde 404, não 403 | must `[T0]` | `CU-COM-02` item 2 · `CU-COM-03` item 3 | `MultiTenantTest` | 🧪 |
| UC-CMP-03 | KPIs agregam só o próprio business | must `[T0]` | `CU-COM-02` item 3 | `MultiTenantTest` | 🧪 |
| UC-CMP-04 | Busca `?q=` não casa fornecedor de outro business | must `[T0]` | `CU-COM-02` item 4 | `MultiTenantTest` · `MultiTenantSqlGuardTest` | 🧪 |
| UC-CMP-05 | Sem `compras.view` → 403; com ela, componente `Compras/Index` | must | `CU-COM-01` itens 1-2 · `CU-COM-07` item 2 | `ComprasIndexTest` | 🧪 |
| UC-CMP-06 | Estar numa aba de estágio não derruba a busca | must | `CU-COM-04` item 1 | `ComprasContratoFiltrosTest` | 🧪 **vermelho esperado** |
| UC-CMP-07 | Todo `sort` que o Service ordena é aceito pelo Request | must | `CU-COM-04` item 2 | `ComprasContratoFiltrosTest` | 🧪 **vermelho esperado** |
| UC-CMP-08 | Cockpit respeita as localizações permitidas | must `[reg]` | `CU-COM-05` item 1 | `ComprasContratoFiltrosTest` | 🧪 **vermelho esperado** |
| UC-CMP-09 | Entrada da compra grava valor e move estoque | must `[V0]` | `CU-COM-08` itens 1-3 | `PurchaseCalculoValorEstoqueE2ETest` | 🧪 (roda só no **nightly**, não no PR) |
| UC-CMP-10 | Itens conta as linhas e NF-e lê a **chave fiscal de entrada** | must | protótipo `compras-page.jsx:501,508` + charter §Goals | `ComprasContratoFiltrosTest` | 🧪 veredito na lane |
| UC-CMP-11 | O botão Exportar abre a tela que exporta | must `[reg]` | SDD §0.2 + F6 · `CU-COM-07` item 4 | `ComprasExportarContratoTest` | 🧪 veredito na lane |
| UC-CMP-12 | Detalhe de compra de loja não permitida responde 404 | must `[reg]` | `CU-COM-05` item 1 | `ComprasEscopoLocalDetalheKpisTest` | 🧪 veredito na lane |
| UC-CMP-13 | KPIs contam só as lojas permitidas | should `[reg]` | `CU-COM-05` item 2 | `ComprasEscopoLocalDetalheKpisTest` | 🧪 veredito na lane |
| UC-CMP-14 | O cockpit mostra o que o gerente aponta nas compras | should `[T0]` | onda E parte 3 (fontes da onda D) | `CartaoNasComprasTest` | 🧪 veredito na lane |
| UC-CMP-16 | Os atalhos do rodapé ("/" e Esc) funcionam | should `[reg]` | US-COM-020 | `compras-atalhos-do-rodape` | ⬜ |
| UC-CMP-17 | O rodapé soma as compras que a busca lista, e a busca acha a nota | must `[V0]` `[T0]` | `CU-COM-04` item 5 | `ComprasBuscaRodapeContratoTest` | 🧪 veredito na lane |
| UC-CMP-18 | Os filtros valem na lista inteira e no rodapé | must `[V0]` `[T0]` | `CU-COM-01` item 4 | `ComprasFiltrosDaListaContratoTest` · `compras-filtros-da-lista.test.tsx` | 🧪 veredito na lane |
| UC-CMP-19 | Excluir a compra pelo painel volta para o painel | must `[V0]` | menu de ações da linha (`AcoesDropdown`) | `ExcluirPelaTelaReactTest` | 🧪 veredito na lane |
| UC-CMP-20 | As ações da linha: o mais usado à vista, o resto no menu, conforme a permissão | should `[reg]` | `CU-COM-06` itens 2 e 3 | `compras-acoes-botao.test.tsx` | 🧪 veredito na lane |
| UC-CMP-21 | Compra que não pode ser editada: ações de edição apagadas, com o motivo | should `[reg]` | `CU-COM-06` item 3 · `PurchaseController@edit` | `ComprasEdicaoBloqueadaContratoTest` · `compras-acoes-botao.test.tsx` | 🧪 veredito na lane |

> 🧪 **Nenhum status aqui é afirmação de verde.** Este PR não executou teste algum (CT 100/CI —
> [ADR 0062](../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md)). "Vermelho
> esperado" é **predição declarada**, derivada de leitura de código; o veredito vem da lane
> ([proibicoes §5](../../../../memory/proibicoes.md) 2026-07-15).

---

## UC-CMP-01 · Listagem não mostra compra de outro business · `must` `[T0]`

- **Persona:** Wagner / WR2 SC (biz=1) — o cockpit **nunca** pode mostrar uma linha de outro tenant.
- **Aceite:** Dado uma compra criada no business 99 e uma no business 1 · Quando o usuário do
  business 1 pede `GET /compras` com partial reload `only:['rows']` · Então **nenhum** `ref_no`
  criado no business 99 aparece entre as linhas.
- **Teste:** [`MultiTenantTest`](../../../../Modules/Compras/Tests/Feature/MultiTenantTest.php) —
  *"cenario 1: GET /compras user biz=1 NAO vê compras criadas em biz=99"*.
- **Contrato:** `CU-COM-02` item 1 do SDD · `R-COM-002` do [SPEC](../../../../memory/requisitos/Compras/SPEC.md) ·
  [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Regressão que defende:** o cockpit deriva a lista de `TransactionUtil::getListPurchases`, um util
  de **6k+ linhas compartilhado com Sells e Expenses**. Qualquer refactor lá pode soltar o
  `WHERE transactions.business_id` sem que ninguém do Compras perceba.
- **Status: 🧪** — o teste existe e cita o UC; veredito pendente da lane `PHP / Pest (Compras · MySQL)` (advisory).

---

## UC-CMP-02 · Detalhe cross-tenant responde 404, não 403 · `must` `[T0]`

- **Persona:** Wagner / WR2 SC (biz=1) — responder 403 **confirma que o recurso existe**; 404 não conta nada.
- **Aceite:** Dado uma compra do business 99 · Quando o usuário do business 1 pede
  `GET /compras/{id}/detalhe` · Então recebe **404**. E, como controle positivo, o mesmo endpoint
  para uma compra **do próprio business** responde **200**.
- **Teste:** [`MultiTenantTest`](../../../../Modules/Compras/Tests/Feature/MultiTenantTest.php) —
  *"cenario 2"* + *"cenario 2b (sanity — controle positivo)"*.
- **Contrato:** `CU-COM-02` item 2 e `CU-COM-03` item 3 do SDD · aceite #2 de **US-COM-007**
  (*"`abort_if(...404)` em show/edit/update/destroy"*).
- **Regressão que defende:** o padrão natural do Laravel é 403 em falha de autorização. `ComprasController@show`
  escolhe 404 **de propósito** (comentário `Defense-in-depth: 404 (não 403)`). Sem o controle positivo,
  um `abort(404)` incondicional passaria — por isso o par 404/200 é o contrato, não o 404 sozinho.
- **Status: 🧪** — teste existe e cita o UC; veredito pendente da lane (advisory).

---

## UC-CMP-03 · KPIs agregam só o próprio business · `must` `[T0]`

- **Persona:** Wagner / WR2 SC (biz=1) — o KPI é um número agregado: um vazamento aqui é **silencioso**
  (não aparece linha estranha, só o total fica errado).
- **Aceite:** Dado compras nos businesses 1 e 99 · Quando o usuário do business 1 resolve a prop
  deferida `kpis` · Então os contadores (`aberto`, `transito`, `mes`, `fornec`) **não** contam
  nenhuma transação do business 99.
- **Teste:** [`MultiTenantTest`](../../../../Modules/Compras/Tests/Feature/MultiTenantTest.php) —
  *"cenario 3: props.kpis defer do user biz=1 NAO conta compras de biz=99"*.
- **Contrato:** `CU-COM-02` item 3 do SDD · `R-COM-003` do SPEC.
- **Regressão que defende:** `calcularKpis` monta 4 agregações independentes (`count`, `count`, `sum`,
  `distinct count`). Basta **uma** delas perder o `where('business_id')` — e a listagem continuaria
  correta, escondendo o defeito.
- **Status: 🧪** — teste existe e cita o UC; veredito pendente da lane (advisory).

---

## UC-CMP-04 · Busca `?q=` não casa fornecedor de outro business · `must` `[T0]`

- **Persona:** Wagner / WR2 SC (biz=1) — este é o **risco R1** do
  [`AUDIT-SENIOR-2026-05-25`](../../../../memory/requisitos/Compras/AUDIT-SENIOR-2026-05-25.md),
  classificado de blast radius máximo.
- **Aceite:** Dado um contato (fornecedor) que existe **só** no business 99 · Quando o usuário do
  business 1 busca por parte do nome dele (`?q=`) · Então nenhuma linha do business 99 volta — porque
  o `leftJoin('contacts')` carrega o escopo `contacts.business_id` **dentro da closure do join**, não
  só no `WHERE` externo.
- **Teste:** [`MultiTenantTest`](../../../../Modules/Compras/Tests/Feature/MultiTenantTest.php)
  *"cenario 4"* (comportamental, HTTP) + [`MultiTenantSqlGuardTest`](../../../../Modules/Compras/Tests/Feature/MultiTenantSqlGuardTest.php)
  *"US-COM-009 cenario 5"* (invariante de SQL, que cobre também Sells e Expenses).
- **Contrato:** `CU-COM-02` item 4 do SDD · **US-COM-009** (o hotfix que fechou o R1).
- **Regressão que defende:** o `WHERE transactions.business_id` **não protege o JOIN**. Antes do
  hotfix, um `?q=` malicioso casava `contacts.supplier_business_name` de outro tenant. O par
  comportamental+SQL existe porque o guard de SQL sozinho é estrutural e o HTTP sozinho pode passar
  por falta de dado.
- **Status: 🧪** — testes existem e citam o UC; veredito pendente da lane (advisory).

---

## UC-CMP-05 · Sem `compras.view` → 403; com ela, componente `Compras/Index` · `must`

- **Persona:** qualquer operador — a porta de entrada da tela.
- **Aceite:** Dado um usuário do business 1 · Quando ele **tem** `compras.view`, `GET /compras`
  responde **200** e o componente Inertia é `Compras/Index` (nunca Blade); quando **não tem**,
  responde **403**. E a prop `permissions.create` reflete `purchase.create` — **não** `compras.create`
  (convergência C1): quem não pode criar compra não vê o botão.
- **Teste:** [`ComprasIndexTest`](../../../../Modules/Compras/Tests/Feature/ComprasIndexTest.php) —
  `test_rota_compras_responde_200_com_permission`, `test_index_renderiza_inertia_component_compras_index`,
  `test_sem_permission_compras_view_retorna_403`, `test_c1_prop_permissions_create_resolve_via_purchase_create`,
  `test_c1_user_sem_purchase_create_recebe_permissions_create_false`.
- **Contrato:** `CU-COM-01` itens 1-2 e `CU-COM-07` item 2 do SDD · `R-COM-001` do SPEC ·
  ADR proposta [`compras-purchase-convergencia-c1`](../../../../memory/decisions/proposals/compras-purchase-convergencia-c1.md).
- **Regressão que defende:** a autorização mora no `authorize()` de um **FormRequest**, não no
  Controller — é fácil alguém trocar o type-hint por `Request` num refactor e a tela abrir pra todo mundo.
- **Status: 🧪** — testes existem e citam o UC; veredito pendente da lane (advisory).

---

## UC-CMP-06 · Estar numa aba de estágio não derruba a busca · `must`

- **Persona:** Larissa / ROTA LIVRE — clica na aba *"A pagar"*, digita o nome do fornecedor e dá Enter.
  É o gesto mais natural da tela.
- **Aceite:** Dado que o cockpit oferece as abas *Todas / A pagar / Rascunhos / Em trânsito* · Quando
  a tela navega com o `stage` correspondente à aba ativa · Então `/compras` **responde 200** — a
  listagem não pode ser derrubada pela validação do próprio módulo. **E a whitelist continua fechada:**
  um `stage` arbitrário (`'; DROP'`) segue rejeitado.
- **Teste:** [`ComprasContratoFiltrosTest`](../../../../Modules/Compras/Tests/Feature/ComprasContratoFiltrosTest.php) —
  *"UC-CMP-06 · aba de estágio emitida pela tela não pode derrubar a listagem"*.
- **Contrato:** `CU-COM-04` item 1 do SDD · **US-COM-008** (o `ListarComprasRequest` é o entregável
  dela) · `R-COM-004` do SPEC (*"Filtros: query string `?q=...&stage=...`"*) · §Goals do charter
  (*"Filtros locais: all / abertas / rascunhos / em trânsito"*).
- **Regressão que defende:** a whitelist do `ListarComprasRequest` (`all,received,ordered,pending,draft`)
  e os ids das abas (`all,abertas,rascunhos,transito`) são **dois vocabulários diferentes no mesmo
  módulo**. Hoje nada liga um ao outro — nem tipo, nem teste. Qualquer aba nova reabre o mesmo buraco.
- ⚠️ **O assert aceita as duas correções — de propósito.** O contrato é *"a UI não emite valor que o
  contrato rejeita"*, e congelar um dos caminhos no assert seria travar a implementação, não o
  comportamento ([ADR 0351](../../../../memory/decisions/0351-sdd-from-source.md) Fase 2.2).
- ✅ **Caminho decidido (técnico, ancorado — não é escolha de produto):** **a aba emite o status core**
  (`ordered`/`pending`/`draft`/`received`), *não* se alarga a whitelist. Razão: o
  [dicionário de domínio](../../../../memory/dominio/compras.md) define o ciclo canônico
  `ordered` → `pending` → `received`, e ele é a **fonte única** do gate `dominio:check` (required,
  [ADR 0264](../../../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md) G-4).
  Alargar a whitelist para `abertas|rascunhos|transito` **oficializaria um segundo vocabulário
  dentro do mesmo módulo** — exatamente a doença que o dicionário cura (a erradicação de `locacao`
  na OficinaAuto, [proibições §5](../../../../memory/proibicoes.md) 2026-06-09, é o precedente).
  O rótulo visível para a Larissa continua *"A pagar"*/*"Rascunhos"*/*"Em trânsito"*: muda o **valor
  emitido**, não a palavra na tela.
- 🔧 **Implementado em 2026-08-11** ([W]: *"pague a dívida, e deixe requerido"* — a correção passou a
  caber). **O caminho literal decidido acima não fecha, e isto foi MEDIDO, não julgado:**
  duas das quatro abas não têm status core equivalente —
  **"A pagar"** é `dueAmount = final_total − amount_paid` (grandeza de **pagamento**, calculada de
  duas colunas de dinheiro — não existe em `transactions.status`), e **"Em trânsito"** agrupa
  **dois** status (`transito` OU `pedido`) enquanto o Service filtra com `where` de valor único.
  Fazer a aba "emitir o status core" exigiria inventar semântica de domínio para "A pagar" —
  decisão de produto, não de implementação.
  **O que foi feito preserva o princípio que a decisão protegia** (um só vocabulário na fronteira):
  o defeito real era `Index.tsx:256 (verificado@70c36b4)`, onde a **busca** mandava `stage: localFilter` — rótulo de
  exibição no lugar do filtro de servidor. Passou a mandar `filters.stage`, alinhando com as outras
  três chamadas do arquivo (154/196/211). A fronteira carrega só o vocabulário CORE; as abas seguem
  filtrando client-side, e o rótulo visível para a Larissa não muda.
  **A whitelist NÃO foi alargada** — o controle-negativo anti-SQLi segue intacto.
- **2026-12-29:** as abas saíram (UC-CMP-18). O filtro **Etapa** emite o status core (`draft`, `ordered`, `pending`,
  `received`), o caminho decidido acima, e "A pagar" virou o filtro **Pagamento**.
- **Status: 🧪 vermelho esperado** — **predição**, derivada de leitura. Veredito vem da lane.

---

## UC-CMP-07 · Todo `sort` que o Service ordena é aceito pelo Request · `must`

- **Persona:** Larissa / ROTA LIVRE — clica no cabeçalho *"Estágio"* ou *"A pagar"* pra ordenar.
- **Aceite:** Dado que `ComprasService::SORT_MAP` declara o conjunto de colunas que o módulo **sabe**
  ordenar com segurança · Quando qualquer uma dessas colunas chega como `sort` em `/compras` · Então
  a listagem responde **200**. Os dois contratos do mesmo módulo não podem divergir: ou o Request
  aceita o que o Service mapeia, ou o Service para de mapear o que o Request rejeita.
- **Teste:** [`ComprasContratoFiltrosTest`](../../../../Modules/Compras/Tests/Feature/ComprasContratoFiltrosTest.php) —
  *"UC-CMP-07 · todo sort do SORT_MAP é aceito pelo ListarComprasRequest"* (o conjunto é lido do
  `SORT_MAP` por reflexão — **não** de uma lista copiada à mão, que drifaria) + o controle negativo
  *"sort fora do SORT_MAP continua rejeitado"*.
- **Contrato:** `CU-COM-04` itens 2-3 do SDD · **US-COM-008** (a whitelist anti-SQLi é o entregável).
- **Regressão que defende:** o `SORT_MAP` existe **justamente** como defesa anti-SQLi — é ele que
  decide qual coluna SQL real entra no `orderBy`. Manter uma segunda lista no FormRequest, escrita à
  mão e menor, transforma a defesa em bug de usabilidade e garante drift a cada coluna nova.
- ⚠️ **Não é "abrir a whitelist".** O controle negativo faz parte do UC: valor **fora** do `SORT_MAP`
  continua rejeitado. A superfície permitida não cresce — ela passa a ter **um** dono em vez de dois.
- **Status: 🧪 vermelho esperado** — **predição**. Veredito vem da lane.

---

## UC-CMP-08 · Cockpit respeita as localizações permitidas · `must` `[reg]`

- **Persona:** operador restrito a uma loja (P3 do SDD §2) — ⬜ **persona ainda não validada por [W]**;
  ver o aviso no SDD §2.
- **Aceite:** Dado um usuário **sem** `access_all_locations`, com permissão `location.{A}` mas **não**
  `location.{B}`, no mesmo business · Quando abre `/compras` · Então **nenhuma** compra da loja B
  aparece na listagem — exatamente como `/purchases` se comporta nos **dois** caminhos (Blade e React).
- **Teste:** [`ComprasContratoFiltrosTest`](../../../../Modules/Compras/Tests/Feature/ComprasContratoFiltrosTest.php) —
  *"UC-CMP-08 · compra de local não permitido não aparece no cockpit"*.
- **Contrato:** `CU-COM-05` item 1 do SDD. **Paridade contra a fonte 3** (Blade AdminLTE):
  `PurchaseController@index` aplica `whereIn('transactions.location_id', $permitted_locations)` **no
  ramo AJAX que a Blade consome** e **no ramo `indexInertia`**. O `ComprasService` não aplica escopo
  algum além do `business_id` — varredura contada em SDD §5.4.1 (4 chamadores de `getListPurchases`,
  3 escopam, 1 não).
- **Regressão que defende:** é **perda de escopo na migração**, o vetor que o
  [ADR 0351](../../../../memory/decisions/0351-sdd-from-source.md) existe pra pegar: documentar só o
  React atual carimbaria a ausência como se fosse o correto. Não é vazamento cross-tenant — o
  `business_id` segue escopado (UC-CMP-01 prova) — é vazamento **intra-tenant** entre lojas.
- ⚠️ **Se [W] decidir que Compras não tem escopo por localização**, isto vira **Non-Goal explícito no
  charter** (só [W] preenche) e o UC é retirado. O que não pode é a ausência ficar **silenciosa**.
- **Status: 🧪 vermelho esperado** — **predição**. Veredito vem da lane.

---

## UC-CMP-09 · Entrada da compra grava valor e move estoque · `must` `[V0]`

- **Persona:** Larissa / ROTA LIVRE — o KPI *"Volume do mês"* e a coluna *"Total"* do cockpit só
  valem se o `final_total` gravado estiver certo; e o estoque que ela vende depois vem desta entrada.
- **Aceite:** Dado uma compra com grade 2×2, frete, desconto percentual e imposto · Quando é
  submetida em `POST /purchases` (biz=1) · Então `final_total` confere **por dois caminhos**
  (recomputo à mão **e** soma das linhas), as `purchase_lines` batem `qty × custo` por `variation_id`,
  e `variation_location_details.qty_available` muda exatamente pelo delta comprado — com blindagem
  contra o `num_uf` ×100.
- **Teste:** [`PurchaseCalculoValorEstoqueE2ETest`](../../../../Modules/Compras/Tests/Feature/PurchaseCalculoValorEstoqueE2ETest.php) —
  *"POST /purchases (grade+frete+desconto%+imposto) persiste VALOR, LINHAS e ESTOQUE corretos"*.
- **Contrato:** `CU-COM-08` itens 1-3 do SDD · **US-COM-011** (o teste **é** o entregável da US) ·
  [REGRA MESTRE valor/estoque](../../../../memory/proibicoes.md) Tier 0 · [ADR 0101](../../../../memory/decisions/0101-tests-business-id-1-nunca-cliente.md) (biz=1).
- **Regressão que defende:** o incidente de 2026-06-05 — `Util::num_uf` interpretando o ponto
  decimal de um total fracionado como separador de milhar, inflando 16 vendas ×100k. A entrada de
  compra tem a mesma superfície (desconto %, frete, imposto) e **mexe em estoque** além de valor.
- ⚖️ **Força do veredito — três portas diferentes, três respostas** (a distinção que a classe LC-08
  exige que se declare; medido 2026-07-27):
  - **roda em algum lugar?** ✅ sim — `phpunit.xml:57` registra `./Modules/Compras/Tests/Feature`
    (o diretório inteiro) e `scripts/tests/shards-plan.mjs` enumera subdiretórios de `Modules` como
    shards ⇒ **cai no full-suite nightly do CT 100**.
  - **roda no PR?** ❌ **não** — o step `Run Pest` do [`compras-pest.yml`](../../../../.github/workflows/compras-pest.yml)
    é allowlist arquivo-a-arquivo e **este arquivo não está lá**; `git grep PurchaseCalculoValorEstoqueE2E -- .github/`
    devolve **zero**.
  - **bloqueia merge?** ❌ não (a própria lane é advisory).
  → **Gap pra [W]:** o entregável de uma US `[V0]` Tier 0 não é exercitado por PR nenhum. Adicioná-lo
  à allowlist é decisão dele — este chip **não** mexeu, porque adicionar um E2E pesado de status
  desconhecido junto com os failing-first do UC-CMP-06/07/08 misturaria dois sinais na mesma lane.
- **Status: 🧪** — teste existe e cita o UC; veredito vem do nightly, não deste PR.

---

## UC-CMP-11 · O botão Exportar abre a tela que exporta · `must` `[reg]`

- **Persona:** operador de compras que filtra o cockpit e quer a lista em CSV/Excel/PDF ou impressa.
- **Aceite:** Dado um usuário com `purchase.view` · Quando clica em qualquer um dos 4 botões de
  exportação do cockpit · Então a nova aba abre a **Blade** da lista de compras (`purchase.index`),
  que tem os botões de exportação do DataTables — não a Page React `Purchase/Index`, que não exporta.
- **Teste:** [`ComprasExportarContratoTest`](../../../../Modules/Compras/Tests/Feature/ComprasExportarContratoTest.php) —
  *"UC-CMP-11 · o endereço do Exportar abre a Blade da lista de compras, que exporta"*. Lê o endereço
  que o `Index.tsx` passa ao `window.open` e faz a mesma navegação da nova aba (GET sem `X-Inertia`).
- **Contrato:** SDD §0.2 e fluxo F6 (a Blade é o destino da exportação do cockpit) · `CU-COM-07` item 4
  (bridges Blade-only por `window.open`).
- **Regressão que defende:** o cutover pelo menu (#9095, D1 [W] 2026-10-07) fez GET comum em
  `/purchases` abrir a Page React. O botão abria `/purchases` sem `?classico=1` e passou a cair numa
  tela sem exportação. O conserto (2026-10-13) foi o endereço `/purchases?classico=1`.
- **Status: 🧪** — verde na lane `PHP / Pest (Compras · MySQL)` em 2026-10-13 (run 38328490401: 1 passed, 5 assertions, 0 skipped). Fica 🧪 até o manifesto de resultados do G-7 trazer o veredito.

---

## UC-CMP-12 · Detalhe de compra de loja não permitida responde 404 · `must` `[reg]`

- **Persona:** operador restrito a uma loja (P3 do SDD §2) — mesma ressalva de persona do UC-CMP-08.
- **Aceite:** Dado um usuário **sem** `access_all_locations`, com `location.{A}` e sem `location.{B}`,
  no mesmo business · Quando pede `GET /compras/{id}/detalhe` de uma compra da loja B · Então recebe
  **404**, como compra inexistente. A compra da loja A abre (200), e quem tem todas as lojas abre a da B.
- **Teste:** [`ComprasEscopoLocalDetalheKpisTest`](../../../../Modules/Compras/Tests/Feature/ComprasEscopoLocalDetalheKpisTest.php) —
  *"UC-CMP-12 · usuário restrito à Loja A não abre o detalhe da compra da Loja B"*.
- **Contrato:** `CU-COM-05` item 1 do SDD, estendido ao detalhe: a listagem já escondia a compra, e o
  detalhe por id abria. 404 e não 403, pelo mesmo motivo do UC-CMP-02 (não revelar que existe).
- **Status: 🧪** — veredito vem da lane `PHP / Pest (Compras · MySQL)`.

## UC-CMP-13 · KPIs contam só as lojas permitidas · `should` `[reg]`

- **Aceite:** Dado o mesmo usuário restrito à loja A · Quando o cockpit calcula os KPIs (aberto,
  em trânsito, total do mês) · Então os números são os da loja A, conferidos por consulta direta ao
  banco; para quem tem todas as lojas, são os do business inteiro.
- **Teste:** [`ComprasEscopoLocalDetalheKpisTest`](../../../../Modules/Compras/Tests/Feature/ComprasEscopoLocalDetalheKpisTest.php) —
  *"UC-CMP-13 · os KPIs do cockpit contam só as lojas que o usuário pode ver"*.
- **Contrato:** `CU-COM-05` item 2 do SDD. Até 2026-11-06 `calcularKpis` agregava o business inteiro.
  O cálculo de cada KPI não mudou; mudou o conjunto de compras que entra nele.
- **Status: 🧪** — veredito vem da lane.

## UC-CMP-14 · O cockpit mostra o que o gerente aponta nas compras · `should` `[T0]`

- **Persona:** o dono da gráfica que abre Compras de manhã para ver o que está travado.
- **Aceite:** Dado o gerente (onda D) com a proposta de repor o estoque e cartões de pedidos atrasados da empresa ·
  Quando o cockpit pede `GET /compras/cartoes-do-gerente` · Então recebe os dois tipos juntos, propostas antes das
  aprovadas, no máximo 5 · E sem `compras.view` responde 403.
- **Teste:** [`CartaoNasComprasTest`](../../../../Modules/Forja/Tests/Feature/Motor/CartaoNasComprasTest.php) (lane sqlite) —
  *"UC-CMP-14 · no cockpit de Compras o dono vê o estoque mínimo e os pedidos atrasados juntos, propostas antes das aprovadas"*.
- **Contrato:** o contrato do núcleo `App\Contracts\Motor\CartoesDoTrabalho` (origens `pedido_compra` e
  `estoque_minimo`); sem o Forja, o contrato nulo devolve lista vazia e a tela não mostra nada.
- **Status: 🧪** — veredito vem da lane.

## UC-CMP-15 · Da compra recebida à OS que usa o material · `should` `[T0]`

- **Persona:** quem recebe o material na gráfica e precisa avisar a produção que ele chegou.
- **Aceite:** Dado uma compra e uma OS aberta (aguardando material, na fila ou em execução) do mesmo local, cuja
  receita pede um dos materiais e que ainda não o baixou · Quando abre a gaveta da compra · Então o Resumo mostra
  "OS que usam este material", com a que espera material primeiro, e o número leva à Ficha dela
  (`/producao/quadro?os={id}`) · E a régua acende o estágio da compra e a "Data emissão" mostra a data.
  Sem `producao.access`, sem o pacote de Produção ou sem OS, o bloco não aparece; OS de outra empresa nunca entra.
- **Teste:** [`ComprasOrdensDoMaterialContratoTest`](../../../../Modules/Compras/Tests/Feature/ComprasOrdensDoMaterialContratoTest.php) (lane `compras-pest`)
  · `tests/js/producao-passagem-material.test.tsx` · `e2e/usabilidade-tarefas/tarefas2-producao.spec.ts` (T25).
- **Contrato:** o contrato do núcleo `App\Contracts\Producao\OrdensDoMaterial`; é a volta do UC-PCAGM-02, em que a OS
  já diz qual compra está a caminho. Só leitura: não reserva, não baixa e não muda a situação da OS.
- **Status: 🧪** — veredito vem da lane.

---

## UC-CMP-16 · Os atalhos do rodapé funcionam · `should` `[reg]`

- **Persona:** quem confere várias compras seguidas e usa o teclado.
- **Aceite:** Dado o detalhe de uma compra aberto · Quando aperta Esc · Então ele fecha, com a busca e o estágio
  mantidos · E, se há um menu ou janela por cima, o primeiro Esc fecha só o que está por cima · Dado o detalhe
  fechado · Então o Esc não faz nada · Quando aperta "/" fora de um campo · Então o cursor vai para a busca; dentro
  de um campo, "/" é texto.
- **Teste:** `tests/js/compras-atalhos-do-rodape.test.tsx` (Vitest do `Frontend / Vite build`).
- **Contrato:** o próprio rodapé da tela, que anunciava os dois atalhos sem que existissem (visto em produção em
  2026-12-22) · parte do aceite de **US-COM-020** (`Esc` fecha).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## UC-CMP-17 · O rodapé soma as compras que a busca lista, e a busca acha a nota · `must` `[V0]` `[T0]`

- **Persona:** quem cuida do contas a pagar e busca um fornecedor para saber quanto deve a ele.
- **Aceite:** Dado duas compras de um fornecedor, uma com pagamento em duas vezes · Quando busca pelo nome ou pela
  empresa do fornecedor · Então Total, Pago e A pagar do rodapé são os dessas duas compras, sem multiplicar o
  pagamento, e com um estágio escolhido, só os da que está nele · Quando busca pela chave de 44 dígitos (com ou sem
  espaços) ou pelo número da NF-e · Então vem só a compra daquela nota · E o nome de um contato de outra empresa não
  acha nada, na lista nem no rodapé.
- **Teste:** [`ComprasBuscaRodapeContratoTest`](../../../../Modules/Compras/Tests/Feature/ComprasBuscaRodapeContratoTest.php).
- **Contrato:** `CU-COM-04` item 5 do SDD · o campo da tela, que promete "NF-e, fornecedor, ref, chave" · a regra do
  número da nota é a de `NotaDoFornecedor` (devolução).
- **Regressão que defende:** até 2026-12-29 o rodapé só procurava na referência; buscar pelo fornecedor listava as
  compras dele com o rodapé zerado.
- **Status: 🧪** — veredito vem da lane `PHP / Pest (Compras · MySQL)`.

---

## UC-CMP-18 · Os filtros valem na lista inteira e no rodapé · `must` `[V0]` `[T0]`

- **Persona:** quem compra e quem paga, procurando "o que vence deste fornecedor" ou "o que chegou nesta filial".
- **Aceite:** Dado compras de duas filiais e dois fornecedores · Quando escolhe Loja, Fornecedor, Etapa, Pagamento, De
  ou Até, sozinhos ou juntos · Então a lista traz só as compras que batem, de todas as páginas, e Total, Pago e A pagar
  são os delas · E De e Até valem cada um sozinho, com o dia inteiro · E cada filtro ligado aparece num chip que o
  desliga, fica na URL e continua ao buscar, ordenar, abrir e fechar uma compra · E a filial escolhida não mostra a loja
  que o usuário não pode ver, e as opções são só as da empresa.
- **Teste:** [`ComprasFiltrosDaListaContratoTest`](../../../../Modules/Compras/Tests/Feature/ComprasFiltrosDaListaContratoTest.php)
  (a conta no servidor) · `tests/js/compras-filtros-da-lista.test.tsx` (a tela).
- **Contrato:** `CU-COM-01` item 4 do SDD (os 5 filtros de servidor da Blade) · `CmpFiltros` do protótipo
  (`related_prototype` do charter) · `R-COM-004` do SPEC (query string). Vencido é a regra de `/purchases`
  (`Transaction::scopeOverDue`): só vence a compra que tem prazo, e ela também aparece em "Em aberto" ou "Parcial".
- **Regressão que defende:** até 2026-12-29 as abas filtravam só as linhas da página aberta, e o rodapé somava a lista toda.
- **Status: 🧪** — veredito vem das lanes `PHP / Pest (Compras · MySQL)` e `Frontend / Vite build`.

---

## UC-CMP-19 · Excluir a compra pelo painel volta para o painel · `must` `[V0]`

- **Aceite:** Dado o painel com uma busca · Quando excluo uma compra pelo menu dela · Então continuo no painel, com a busca e o aviso, e o estoque sai uma vez.
- **Regressão que defende:** a resposta era o JSON da tela antiga: a compra sumia, abria a janela de erro do sistema e a lista não era relida.
- **Teste:** `tests/Feature/Estoque/ExcluirPelaTelaReactTest.php` — `UC-CMP-19`.
- **Status: 🧪** — veredito na lane.

## UC-CMP-20 · As ações da linha: o mais usado à vista, o resto no menu, conforme a permissão · `should` `[reg]`

- **Aceite:** Dado uma linha da lista · Quando olho a coluna Ações · Então Ver, Imprimir e Imprimir etiquetas estão à vista, e o "⋮" abre o resto por inteiro, também na última linha · E sem `purchase.update` ou `purchase.delete` o menu não oferece o que eu não posso fazer · E Excluir só apaga depois da confirmação.
- **Regressão que defende:** a caixa da tabela cortava o menu nas últimas linhas; Editar e Excluir apareciam para quem não tem a permissão.
- **Teste:** `tests/js/compras-acoes-botao.test.tsx` — `UC-CMP-20`. Não prova a recusa na rota, que é do servidor.
- **Status: 🧪** — veredito na lane.

## UC-CMP-21 · Compra que não pode ser editada: ações de edição apagadas, com o motivo · `should` `[reg]`

- **Aceite:** Dado uma compra fora do prazo de edição da empresa, com devolução ou consignada · Quando abro o "⋮" · Então Editar, Atualizar status e Elementos pendentes de notificação estão apagados, com o motivo escrito acima deles · E as outras ações seguem iguais · E no último dia do prazo ainda dá para editar.
- **Regressão que defende:** o menu oferecia as três, e a pessoa só descobria o bloqueio depois de clicar e voltar para a lista.
- **Teste:** `Modules/Compras/Tests/Feature/ComprasEdicaoBloqueadaContratoTest.php` compara o motivo da lista com a resposta da rota de edição; `tests/js/compras-acoes-botao.test.tsx` cobre o menu. Ambos citam `UC-CMP-21`.
- **Status: 🧪** — veredito na lane.

## Por que `CU-COM-06` (item 1) e `CU-COM-09` do SDD ficaram **sem UC**

Não é esquecimento — é o critério de parada ([ADR 0351](../../../../memory/decisions/0351-sdd-from-source.md) Fase 2.2):

- **`CU-COM-06` item 1 (paridade das ações com a Blade)** — os itens 2 e 3 viraram o UC-CMP-20 em 2027-01-01. O contrato existe em 2 fontes (a Blade e o `AcoesDropdown`), mas
  exercitá-lo exige **e2e de browser**, e o Compras **não tem spec Playwright** (`npm run screen:files -- Compras/Index`
  resolve o e2e só pelo `PixelBaselineTest`, que é regressão visual, não comportamento). UC com id sem
  teste que o cite é **órfão**, e o `casos-gate` G-2 (required) bloqueia o merge de quem for atendê-lo.
  Fica como `[BACKLOG]` até existir a casa de teste.
- **`CU-COM-09` (importar DF-e)** — **não há código**: o botão está `disabled` e o
  `ImportarDfeComoCompraService` não existe (US-COM-003). Caso sem implementação vira UC órfão, e
  *"UC não é canal de pedido"* ([proibicoes §5](../../../../memory/proibicoes.md) 2026-07-16). O
  contrato nasce **junto** com a implementação.

---

## `[BACKLOG]` — achados sem contrato em 2 fontes (não viram UC agora)

> Regra dura: comportamento com contrato em **≥2 fontes** vira UC com id; contrato em 1 fonte só, ou
> achado sem âncora, vira bullet sem id. UC com id sem teste é **órfão**, e o `casos-gate` G-2
> (required) **bloqueia o merge de quem for atendê-lo** — 7 UC ancorados valem mais que 30 órfãos
> ([proibicoes §5](../../../../memory/proibicoes.md) 2026-07-16).

- `[BACKLOG]` Cockpit ignora `view_own_purchase` (o legado restringe a `created_by = eu` quando o
  usuário tem `view_own_purchase` sem `purchase.view`). A premissa — alguém com `compras.view` **e**
  `view_own_purchase` **sem** `purchase.view` — não está estabelecida em documento nenhum do módulo.
  Precisa de [W] antes de virar UC. SDD §5.4.1 · D3.
- ~~`AcoesDropdown` mostra Editar/Excluir para quem não pode~~ — resolvido em 2027-01-01 (UC-CMP-20). SDD D4.
- `[BACKLOG]` Três ações da Blade não existem no cockpit: **baixar documento**, **ver documento
  (imagem)** e **adicionar pagamento**. SDD `CU-COM-06` item 1 · D5.
- `[BACKLOG]` Estágios `conferido` e `pago` são **inalcançáveis** — nenhum valor de
  `transactions.status` mapeia pra eles. É o sintoma da FSM não-persistida: **US-COM-014**. SDD §5.4.5 · D7.
- `[BACKLOG]` Os 4 botões de export (CSV/Excel/PDF/Imprimir) chamam o mesmo handler, que ignora o
  formato e **não propaga o filtro corrente** — exporta a lista inteira da Blade. SDD §5.4.6 · D8.
  (Que a Blade continue sendo o destino é o UC-CMP-11; o filtro e o formato seguem no backlog.)
- `[BACKLOG]` `throttle:60,1` está declarado na rota mas o **429 nunca foi provado comportamentalmente**
  (o teste atual é source-grep). **US-COM-008** admite o diferimento. SDD D11.
- `[BACKLOG]` Drawer sem `role="dialog"` e focus-trap — **US-COM-020**. SDD D12. (O `Esc` virou UC-CMP-16 em 2026-12-22.)
- `[BACKLOG]` A aba **Documentos** do drawer não tem UC. Ela exibia `transactions.document` — um
  nome de arquivo anexado — sob o rótulo *"chave de acesso"*, e passou a ler `chave_entrada` junto
  com a coluna NF-e (2026-09-07). O UC-CMP-10 prova o payload da **lista** (`listarCompras`), não o
  do **detalhe** (`buscarDetalhe`), então a correção do drawer segue sem teste que a cite. Vira UC
  quando ganhar um.
- `[BACKLOG]` A coluna NF-e nasce **honesta e quase sempre vazia**: o único escritor de
  `transactions.chave_entrada` é o `PurchaseXmlController`, que o canon do projeto registra como
  *"completo porém ÓRFÃO sem rota"* (`memory/reguas/INDICE-INVISIVEIS-2026-07.md`) — confirmado por
  varredura repo-inteiro: zero referência em `routes/`. Ela acende quando a bridge DF-e→compra
  (**US-COM-003**, Wave 6) ligar `nfe_dfe_recebidos.chave_44` à transação. `—` é verdadeiro; o
  `✓ XML` que vinha de `document` não era.

## ⚠️ Divergências que precisam de [W] (não corrigidas aqui — são INTENÇÃO)

- **Non-Goal do charter vs. drawer que existe:** o charter diz *"❌ NÃO renderiza DrawerView 5 tabs —
  backend `show()` ainda não existe"*, mas o `show()` existe (rota `compras.show`) e o `Drawer.tsx`
  renderiza as 5 abas. Non-Goal é intenção; o agente é **proibido** de editar. SDD §5.4.3 · D13.
- **Anti-hook do charter vs. bridges deliberados:** o charter proíbe `window.open`/`window.location.href`
  para `/purchases/*`; Impressão, Rótulos e Reembolso usam isso **de propósito** (são Blade-only, e o
  próprio cabeçalho do `AcoesDropdown` documenta a escolha). SDD `CU-COM-07` item 4 · D14.
- **Fonte 4 (Delphi) ausente:** Compras não tem `ANTI-REGRESSAO-*.md`. A paridade deste trio é medida
  contra a **Blade viva**, não contra o Office Comercial. Nada de contrato legado Delphi foi inventado.
  SDD §0.1 · D15.
