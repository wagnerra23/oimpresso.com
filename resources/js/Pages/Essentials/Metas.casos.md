---
casos: Essentials/Metas — Metas de venda (/hrm/sales-target)
irmaos: Metas.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — o contrato de teste nasce junto com a tela, não depois.
owner: wagner
last_run: "2026-12-28"
---

# Casos de Uso & Aceite — Essentials/Metas

> **Revalidação 2026-11-06 (barra de abas do módulo, `last_run`).** A tela ganhou a barra de abas do
> módulo no topo (`ModuleTabs`, a mesma lista do sidebar — pedido [W] 2026-11-06, PR #10561). Nada do
> comportamento coberto pelos UCs mudou. Lane `essentials-pest` disparada no branch, run
> [42256776945](https://github.com/wagnerra23/oimpresso.com/actions/runs/42256776945): `HrmMetasTest` 9 testes, 51 asserções, 0 pulados, 0 erros, no commit `7990c3a712`.

> **Revalidação 2026-12-28 (menu persistente, `last_run`).** Em 2026-12-23 (PR #13280) a tela passou a
> usar o layout persistente (`Metas.layout`); lista, faixas, busca e gravação não mudaram. UC-METAS-01 a 08
> relidos contra a tela e o controller, sem ajuste no aceite. Lane `essentials-pest`, run
> [52336877887](https://github.com/wagnerra23/oimpresso.com/actions/runs/52336877887), commit `5067034dbc`:
> os 11 testes do `HrmMetasTest` passaram (lane inteira: 549 testes, 2056 asserções). O UC-METAS-09 nasce
> no PR #13149: os 3 casos dele passaram no run [52348978681](https://github.com/wagnerra23/oimpresso.com/actions/runs/52348978681), commit `d518577456`.

> **Status:** ✅ passa · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.
> Regra G-2: UC declarado sem teste citando o id = órfão.
>
> Teste: [`Modules/Essentials/Tests/Feature/HrmMetasTest.php`](../../../../Modules/Essentials/Tests/Feature/HrmMetasTest.php)
> (lane `essentials-pest`, MySQL real, tenant 98 — ADR 0358).
> A regra das faixas em si é de [`SalesTargetFaixaValidacaoTest`](../../../../Modules/Essentials/Tests/Feature/SalesTargetFaixaValidacaoTest.php);
> o isolamento cross-tenant do POST é de [`SalesTargetShiftCrossTenantTest`](../../../../Modules/Essentials/Tests/Feature/SalesTargetShiftCrossTenantTest.php).

---

## UC-METAS-01 · Abro a tela e vejo a lista de colaboradores
- **Persona:** Wagner (admin) — quer saber quem tem meta de venda.
- **Aceite:** Dado usuário com `essentials.access_sales_target` · Quando abre `/hrm/sales-target` ·
  Então recebe 200 e a Page Inertia `Essentials/Metas`, com as props `filtros.q` e `sem_imposto`.
- **Teste:** `HrmMetasTest` — *"a rota renderiza a Page Inertia Essentials/Metas com as props da tela"*.
- **Regressão que defende:** a rota voltar a servir a Blade (ou trocar de nome de componente) e a
  tela sumir sem erro nenhum.
- **Status: 🧪**

---

## UC-METAS-02 · A lista mostra as faixas como estão gravadas
- **Persona:** Wagner — precisa ver a faixa sem abrir um colaborador por vez (a Blade legada só
  mostrava nome e um botão).
- **Aceite:** Dado um colaborador com faixa gravada · Quando a lista carrega · Então a linha dele
  traz `inicio`, `fim` e `percentual` **iguais ao banco** — nenhum número derivado.
- **Teste:** `HrmMetasTest` — *"a lista traz o colaborador com as faixas JA GRAVADAS, como estao no banco"*.
- **Regressão que defende:** a tela passar a calcular/arredondar o que devia só exibir.
- **Status: 🧪**

---

## UC-METAS-03 · Colaborador sem meta é ausência, não zero
- **Persona:** Wagner — "quem está sem meta?" é a pergunta que a tela existe para responder.
- **Aceite:** Dado colaborador sem nenhuma faixa · Quando a lista carrega · Então `faixas` vem
  **vazia** (e a tela mostra `sem meta` + travessão), nunca uma faixa de zeros.
- **Teste:** `HrmMetasTest` — *"colaborador sem faixa vem com a lista de faixas VAZIA"*.
- **Regressão que defende:** fabricar `R$ 0,00` onde o dado não existe — o que faria "sem meta" e
  "meta de zero" ficarem indistinguíveis.
- **Status: 🧪**

---

## UC-METAS-04 · A busca filtra, e a lista nunca vaza outro tenant
- **Persona:** Wagner num business com muitos colaboradores.
- **Aceite:** Dado `?q=` sem correspondência · Então a lista volta vazia. E dado a lista sem filtro ·
  Então **toda** linha pertence ao business da sessão.
- **Teste:** `HrmMetasTest` — *"a busca ?q= filtra server-side e nao vaza colaborador de outro tenant"*.
- **Regressão que defende:** multi-tenant Tier 0 (ADR 0093) na leitura da tela.
- **Status: 🧪**

---

## UC-METAS-05 · Salvar pela tela grava o mesmo valor que o caminho legado
- **Persona:** Wagner define a faixa e o valor tem de chegar íntegro — é dinheiro.
- **Aceite:** Dado o POST com **texto pt-BR** (`1.000,00` · `20.000,00` · `2,50`, a saída de
  `formatDecimalPtBR`) · Então grava `1000.0` / `20000.0` / `2.5` · E o POST com o número cru
  (`1000` / `20000` / `2.5`) grava **exatamente os mesmos** valores.
- **Teste:** `HrmMetasTest` — *"o texto pt-BR do front grava o MESMO valor que o numero cru"*.
- **Regressão que defende:** o incidente de 2026-06-05 — float locale-ambíguo entregue a um parser
  pt-BR inflou 16 vendas. Este UC é a segunda perna da dupla prova exigida pela regra mestre de
  valor; a primeira é `tests/numberPtBR.test.ts` (formatação + round-trip no JS).
- **Status: 🧪**

---

## UC-METAS-06 · O parser lê o texto do front sem ambiguidade
- **Persona:** — (contrato interno, defende o UC-METAS-05).
- **Aceite:** Dado as strings que `formatDecimalPtBR(n, 2)` produz · Então `num_uf` devolve o número
  esperado. E dado um float com **exatamente 3 decimais** (`'1.234'`, que é o `String(1.234)` do JS) ·
  Então `num_uf` devolve `1234.0` — mil vezes maior. É por isso que a tela manda texto, nunca float.
- **Teste:** `HrmMetasTest` — *"o texto pt-BR que o front envia e lido pelo num_uf sem ambiguidade"*
  + o controle negativo *"float com EXATAMENTE 3 decimais e lido como MILHAR"*.
- **Regressão que defende:** alguém trocar `formatDecimalPtBR(n, 2)` por `String(n)` no `.tsx`.
  O controle negativo é o que torna este UC capaz de ficar vermelho.
- **Status: 🧪**

  > ⚠️ **Errata (2026-09-05, pega pelo CI, não por revisão):** a 1ª versão deste UC usava
  > `204.99605` como controle negativo, afirmando que viraria `20499605`. O teste **falhou** e
  > estava certo: aquele caso já é tratado desde o fix que o próprio incidente de 2026-06-05
  > gerou (`1 ponto + ≥4 dígitos = decimal`). O perigo que **sobrou** é a faixa de 3 dígitos.
  > Classe LC-08 — afirmei sobre o parser tendo lido só metade dele.

---

## UC-METAS-07 · A tela tem um retorno só — a Page — e os números das faixas não mudam
- **Persona:** gestor de RH; e quem mantém a rota (que não pode ser desviada para JSON por um header).
- **Aceite:** Dado a requisição com `X-Requested-With: XMLHttpRequest` e **sem** `X-Inertia` · Quando bate em
  `/hrm/sales-target` · Então recebe a Page `Essentials/Metas` (HTML, não JSON; sem `recordsTotal`), com
  `paginator` ainda adiado (chega no partial reload, com skeleton). E, dado um colaborador com as faixas
  0–10.000 a 1,5% e 10.000,01–25.000 a 3% gravadas · Quando o `<Deferred>` pede `paginator` · Então as
  faixas chegam **idênticas** às gravadas.
- **Teste:** `HrmMetasTest` — *"X-Requested-With sem X-Inertia recebe a Page, nunca o JSON do DataTables"* e
  *"as faixas do partial reload saem identicas ao banco depois da remocao do ramo"*.
- **Regressão que defende:** o ramo DataTables morto voltar e desviar partial reload Inertia para JSON (skeleton
  eterno, medido no staging em 2026-09-23); e qualquer mudança de número ao mexer no `index`.
- **Histórico:** até 2026-12-14 este UC defendia o JSON do DataTables para a Blade legada
  `sales_targets/index.blade.php`, que saiu do repo em 2026-10-05 — o ramo foi removido na onda F-backend.
- **Status: 🧪**

---

## UC-METAS-08 · A tela tem porta no menu do shell
- **Persona:** gestor de RH que procura as metas pelo sidebar.
- **Aceite:** Dado a empresa com `essentials_module` no pacote · Quando o sidebar monta o item HRM ·
  Então a sub-tela "Metas de venda" aparece logo depois de "Feriados" e aponta para
  `/hrm/sales-target`, que responde 200.
- **Origem:** pedido [W] 2026-11-06 ("telas com rota e permissão sem item no menu"). Até aqui o
  único caminho era o topnav Blade `nav_hrm`, fora do AppShellV2. Ordem e rótulo do protótipo
  (`prototipo-ui/cowork/Wagner/data.jsx`, ghosts do HRM: `hrm-metas`).
- **Teste:** `HrmMetasTest` — *"o item HRM do menu tem a sub-tela Metas de venda"*.
- **Status: 🧪**


## UC-METAS-09 · [T0] Metas exigem a permissão, e só olham a própria empresa
- **Persona:** colaborador comum — não lê nem grava a faixa de comissão de um colega.
- **Aceite:** Dado um usuário do tenant 98 sem `essentials.access_sales_target` · Quando abre `/hrm/sales-target`, `/hrm/set-sales-target/{id}` ou envia `POST /hrm/save-sales-target` · Então 403 e nenhuma faixa é gravada. Com a permissão · Então a lista abre, e o `set-sales-target` de um colaborador do tenant 99 é 404. E o vendido do mês em `/essentials/user-sales-targets` soma só venda da empresa da sessão: uma venda do vendedor no tenant 99 não entra (conta à mão no banco = resposta do endpoint).
- **Teste:** `tests/Feature/Essentials/GuardPacotePermissaoTest.php` — `UC-METAS-09 · …` (3 casos).
- **Regressão que defende:** auditoria Essentials 2026-12-22 (A1 · D6). Guard invertido (com o pacote ativo o `abort` nunca rodava) e o `join` em `transactions` sem `t.business_id`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Apuração do realizado (`Mês anterior`, `Mês atual`, `Faixa atingida`,
  `Progresso na faixa`, `Comissão` em dinheiro): fora desta onda por decisão registrada no charter
  (Non-Goals) e no `RUNBOOK-metas.md` §5 — é caminho de valor e exige a dupla prova + o impacto
  antes→depois da regra mestre.
- **[BACKLOG]** Remover faixa até zerar o conjunto: o controller já deleta as faixas ausentes de
  `edit_target`, mas não há teste que fixe "zerar todas ⇒ comissão de meta zero".

## Trilha do tempo
- 2026-09-05 · [CC] carimbado por `criar-tela.mjs` e preenchido na Onda 9 do HRM (PR-9).
  Refs: UI-0013 · ADR 0264 G-1/G-2 · ADR 0104 (MWART, F1 = `RUNBOOK-metas.md`) · ADR 0358 (tenant 98).
