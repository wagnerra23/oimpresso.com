---
id: resources-js-pages-cliente-index-casos
casos: Lista de clientes + drawer 760 · /cliente
irmaos: Index.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — os KPIs reais, paginação/ordenação server-side e a aba "Outros" não mudam no refactor.
owner: wagner
last_run: "2027-01-01"
---

> ℹ️ **`last_run` 2026-12-31 → 2027-01-01 (G-6): o link com o campo.** A ficha aberta com `&campo=` põe esse campo do endereço em foco
> (UC-CIDX-57). Sem ele, nada mudou.

> ℹ️ **`last_run` 2026-12-28 → 2026-12-31 (G-6): a ficha sem valores.** Com a regra "Valores só para quem tem a
> permissão" ligada na empresa, quem não vende, não compra nem cobra abre a lista e a gaveta sem a coluna Saldo, sem o
> Extrato do menu, sem as abas Extrato, Vendas, Pagamentos, Assinaturas e Pontos e sem o botão IA. O caso é o UC-SEGU-41,
> em `Pages/Seguranca/Index.casos.md`. Com a regra desligada, ou para quem tem a permissão, a tela é a de antes; nenhum UC
> daqui muda de texto. Reexecutada a parte do servidor; a tela não foi aberta no navegador.

> ℹ️ **2026-12-24 (G-6): quem pode comprar.** Com a chave `crediario`, a ficha guarda quem pode comprar em nome da cliente: nome, parentesco e os 4 últimos dígitos do documento (UC-VLOJ-136 a 138). Desligada, a ficha é a de antes. Casos em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md`; nenhum UC desta tela muda de texto nem foi reexecutado.

> ℹ️ **`last_run` 2026-12-22 → 2026-12-23 (G-6): a gaveta abre pelo link.** `/cliente?contact_id={id}` passa a abrir
> a ficha pedida (UC-CIDX-54). Lista, filtros, abas e gravação não mudaram.

> ℹ️ **`last_run` 2026-12-20 → 2026-12-22 (G-6): nome em tela larga e um rótulo.** A partir de 1536px o nome do
> cliente ocupa até 460px antes de quebrar (eram 260px, com a coluna quase vazia ao lado); abaixo disso nada muda.
> O cartão "Sem compra 90d" diz "risco de perder" no lugar de "risco churn", aqui e no protótipo. Filtro, contagem
> e clique iguais; nenhum UC cita esses textos.


> ℹ️ **`last_run` 2026-12-08 → 2026-12-10 (G-6): linha acima das abas.** A faixa do título ganhou a linha de
> baixo (`border-b` com `var(--border)`), a mesma que a Fabricação tem entre o cabeçalho e as abas, como no
> `PageHeader` do protótipo. Nenhum UC cita a borda do cabeçalho; comportamento, abas e contagens não mudaram.

> ℹ️ **`last_run` 2026-12-02 → 2026-12-04 (G-6): duas correções de forma pedidas sobre o protótipo.** Na lista, a
> caixa da tabela ganha 14px de folga abaixo da linha da barra de filtros (`mt-[14px]`, o `padding-top` do
> `.os-table-wrap` do protótipo; antes ficava colada, decisão de 2026-05-25). Na gaveta, aba Endereço, o cartão
> "Endereço do cadastro" (o da nota fiscal) ganha o destaque do `.cli-addr-card.is-entrega`: borda com 35% de
> `--accent` e faixa roxa de 3px à esquerda. Nenhum handler, rota, prop de dado nem gravação mudou. UC-CIDX-29
> ganhou um assert (a faixa roxa no cartão) no teste que já o cita; os demais UCs não foram reexecutados.

> ℹ️ **2026-12-02 (mesmo `last_run`): topo da gaveta no desenho do protótipo (G-01/G-02).** Linha 1 com o nome, o selo do
> cadastro (Ativo/Inativo/Bloqueado, de `bloqueado` e `contact_status`) e VIP; linha 2 com PF/PJ, documento mascarado, cidade/UF e
> "cadastrado há"; Imprimir, Jana e o fechar à direita; atalhos placas · IA · anexos numa faixa própria com a dica "1–6 troca de
> aba". O selo deixou de mostrar a situação de OS ("Sem OS"). Nenhuma rota, prop de dado nem gravação mudou. Nenhum UC reexecutado.

> ℹ️ **`last_run` 2026-12-01 → 2026-12-02 (G-6): gaveta de 760px com a forma do protótipo, medida nos dois lados (tema claro).**
> O que mudou em `Index.tsx`: véu atrás da gaveta preto a 18% (antes 50%), sombra do `.cd-drawer` (antes nenhuma), nome
> no topo em 15px (antes 18px), abas em 12px com 30px de altura, ativa em texto escuro peso 600 com sublinhado roxo (antes
> 14px, 42px, texto roxo). `Components/ui/sheet.tsx` ganhou `overlayClassName` opcional (sem ele, nenhum painel muda).
> Nenhum handler, rota, prop de dado nem gravação mudou. **Nenhum UC foi reexecutado**.

> ℹ️ **`last_run` 2026-11-26 → 2026-12-01 (G-6): forma da lista igual ao protótipo, medida nos dois lados (tema claro).**
> O que mudou em `Index.tsx` e em `KpiStripClickable.tsx`: tabela com cantos de 8px; filtro inativo com borda cinza
> (`--border`) e texto `--text-dim`; busca com fundo `--bg-2`, 39px de altura e cantos de 6px; nome do cliente em 13px/600;
> cabeçalho da tabela em 10,5px com espaçamento 0,06em; folga das células de 16 para 12px; bloco do nome limitado a 296px,
> para a tabela caber em 1280px e as ações não saírem da tela; cartões de KPI com cantos de 10px e sombra leve.
> Nenhum handler, rota, prop, filtro nem gravação mudou. **Nenhum UC foi reexecutado**; o bump marca o trio reconciliado com a tela nesta data.

> ℹ️ **`last_run` 2026-11-21 → 2026-11-25 (G-6): pendências da medição de 2026-11-25, seção A (texto e forma).**
> O que mudou em `Index.tsx`: o cabeçalho da gaveta lê o tipo PF/PJ do contato e acompanha a troca na aba Identificação
> (A-01); "Novo cadastro" na aba Outros (A-05); "1 ativo" no singular (A-06); atalho "busca global do sistema" (A-07);
> cabeçalhos ordenáveis em caixa alta e "Última OS" sem quebrar (A-08/A-09); contato sem nome mostra a fantasia ou "Sem nome"
> (A-12). Nenhuma rota, prop, filtro nem gravação mudou. Conferido UC a UC: nenhum aceite cita esses textos ou o tipo
> do cabeçalho. **Nenhum UC foi reexecutado**; o bump marca o trio reconciliado com a tela nesta data.

> ℹ️ **`last_run` 2026-11-16 → 2026-11-21 (G-6): paridade de FORMA com o protótipo, onda 1 (linha, título e KPIs).**
> O que mudou em `Index.tsx` e nos `_components`: título com peso 600; rótulo e valor dos KPIs em mono, valor em 21px;
> avatar redondo de cor sólida (paleta do protótipo); Documento em mono; Cidade em cima e UF em mono embaixo, com a UF
> aparecendo sozinha quando falta a cidade (antes saía "—"); Frescor com bolinha; ★ e ⋮ centralizadas; `aria-sort` no `<th>`.
> Nenhum handler, rota, prop ou filtro mudou. **Nenhum UC foi reexecutado**; o bump marca o trio reconciliado com a tela nesta data.

> ℹ️ **`last_run` 2026-10-29 → 2026-11-16 (G-6): a tela ganhou o filtro "Excluídos" e o Restaurar (UC-CIDX-16).**
> O que mudou em `Index.tsx`: a opção "Excluídos" no filtro Status (recarrega do servidor com `excluidos=1`), a marca
> "Excluído em" na célula do nome, o botão Restaurar no lugar do menu ⋮ da linha excluída, a linha excluída não abre
> a gaveta e o texto do diálogo de excluir. Filtros, ordenação, KPIs e gaveta dos cadastros ativos não mudaram.
> **Nenhum outro UC foi reexecutado**; o bump marca o trio reconciliado com a tela nesta data.

> ℹ️ **`last_run` 2026-09-06 → 2026-09-11 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.tsx` no [#7224](https://github.com/wagnerra23/oimpresso.com/pull/7224) foi **2 linha(s) de COMENTÁRIO** —
> o path do protótipo (`prototipo-ui/cowork/…` → `prototipo-ui/cowork/Wagner/…`, topologia por dono da ADR 0397).
> Zero JSX estrutural, zero handler, zero prop, zero copy alterada (verificado: `git diff origin/main...HEAD -- resources/js/Pages/Cliente/Index.tsx`
> só tem linhas iniciadas por `//`, `*` ou `{/*`). **Nenhum UC desta tela foi reexecutado nem revalidado**; o bump é o que o campo
> significa na prática (*trio reconciliado com a tela nesta data*), não afirmação de re-run — mesmo tratamento do #6913.

> ℹ️ **`last_run` 2026-11-16 → 2026-11-21 (G-6): a gaveta de 760px passou a montar dentro do `.cockpit`.**
> O que mudou em `Index.tsx`: a prop `container` do `SheetContent` da gaveta (o portal deixa de montar no `<body>`),
> para a gaveta receber a fonte e os tokens do Design System. Nenhum handler, aba, campo ou endpoint mudou.
> **Nenhum UC foi reexecutado**; o bump marca o trio reconciliado com a tela nesta data.

# Casos de Uso & Aceite — Lista de clientes

> Fase 2 (lanes do Cliente). Tela principal do módulo. UCs ancorados em `ClienteTypeOtherRouteTest` (render HTTP real), `ClientePaginacaoServerSideTest`, `ClienteSortServerSideTest`, `ClienteKpisServerSideTest`. Onde o teste é guard estrutural do query (a semântica É a corretude), o **número real** vira ✅ só com smoke — por isso os status são 🧪.
>
> ⚖️ **Onde estes UC rodam, e com que força** (medido 2026-07-27): lane `PHP / Pest (Cliente · MySQL)` — [`.github/workflows/cliente-pest.yml`](../../../../.github/workflows/cliente-pest.yml), criada 2026-07-27, **advisory** (não está em [`required-checks-baseline.json`](../../../../governance/required-checks-baseline.json): reprova visível, **não bloqueia merge**). **Antes dela** estes testes rodavam só no full-suite nightly do CT 100 e em **nenhuma** lane de PR — o `anchor-lint` do SPEC acusava `15 US com teste-que-cobre fora das lanes de JUnit (verde impossível)`. Onde as linhas abaixo dizem "passa no CI", leia-se **passava no nightly**; agora passa a valer também no PR. Ver [SDD Cliente §8](../../../../memory/requisitos/Cliente/SDD-cadastro-cliente-v1.0.md).
>
> **Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC e passa (manifesto não regravado / prova de render = smoke) · ⬜ não verificado · ❌ quebrou.
>
> **Revalidação 2026-07-14 (consolidação DS):** a barra de abas migrou da versão inline hand-rolled pro componente canônico `PageHeaderTabs` em faixa própria (posição do protótipo + contadores). Os UCs abaixo são de **rota/query** (`?type=X`, paginação, ordenação, KPIs) — os `href` das abas são **idênticos**, então a navegação testada não muda. Status mantidos (🧪).

> ℹ️ **`last_run` 2026-07-15 → 2026-08-25 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.tsx` foi **comentário de ponteiro de design**: a linha citava um
> caminho de protótipo que não existe mais no repo, e passou a citar o vivo (ou a declarar a
> ausência com data). Zero JSX, zero handler, zero prop, zero copy alterada — `git diff --numstat`
> do PR não tem uma linha sequer fora de comentário. **Nenhum UC desta tela foi reexecutado nem
> revalidado**; o bump é o que o campo significa na prática (*trio reconciliado com a tela nesta
> data*), não afirmação de re-run.
---

> ℹ️ **`last_run` 2026-08-27 → 2026-09-06 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.tsx` (+ `_components/KpiStripClickable.tsx`) foi o atributo **`data-contract="<id>"`** no elemento raiz de
> região (header-identidade · kpis · filtros-busca · tabela-linhas · drawer-de-detalhe · perspectivas-fornecedor-funcionario-representante) — a âncora estável que o `<tela>.map.json` declara em `vivo.ancora`
> (`scripts/governance/design-code-map-check.mjs`). Atributo inerte: nenhum CSS o seleciona
> nestas telas (`grep -rn 'data-contract' resources/css/` → só `.arq-page [data-contract=abas|cabecalho]`)
> e nenhum JS de runtime o lê. Zero JSX estrutural, zero handler, zero prop, zero copy alterada.
> **Nenhum UC desta tela foi reexecutado nem revalidado**; o bump é o que o campo significa na
> prática (*trio reconciliado com a tela nesta data*), não afirmação de re-run.
## UC-CIDX-01 · A aba "Outros" abre sem cair em Clientes
- **Persona:** Larissa — clica na aba **Outros** (contatos que não são cliente/fornecedor/equipe/repr., ADR 0246) e vê a lista certa.
- **Aceite:** Dado a listagem · Quando faço `GET /cliente?type=other` · Então renderiza Inertia com `activeType=other` (não `customer`) — as 3 camadas (rota whitelist + `$types` + `$inertiaTypes`) aceitam `other`.
- **Teste:** `tests/Feature/Cliente/ClienteTypeOtherRouteTest.php` — `rota /cliente aceita type=other na whitelist` + `GET /cliente?type=other renderiza Inertia com activeType=other`.
- **Regressão que defende:** a aba "Outros" caía em Clientes por falta do `other` na whitelist (incidente #2297).
- **Status: 🧪** — render HTTP Inertia passa no CI; ✅ com o manifesto regravado.

---

## UC-CIDX-02 · Trocar de página busca no servidor (setas vivas)
- **Persona:** Larissa — com milhares de clientes, mudar a página / o tamanho tem que re-buscar de verdade, não travar na página 1.
- **Aceite:** Dado a lista paginada · Quando mudo a página · Então o front manda `page` + `per_page` no reload e o backend (`buildClienteIndexCustomers` via `paginate()`) devolve a fatia certa; mudar `per_page` reseta pra página 1.
- **Teste:** `tests/Feature/Cliente/ClientePaginacaoServerSideTest.php` — `onPageChange manda page + per_page pro servidor` + `onPerPageChange reseta page=1`.
- **Regressão que defende:** bug 2026-06-12 "paginação não funciona" — setas mortas (só state local, sem reload).
- **Status: 🧪** — teste de contrato passa; ✅ com o manifesto regravado.

---

## UC-CIDX-03 · Ordenar por coluna re-busca com whitelist (default: recentes)
- **Persona:** Larissa — quer os clientes recentes/relevantes no topo, não lixo alfabético (".COM", "@") enterrando os que importam.
- **Aceite:** Dado a lista · Quando clico num cabeçalho de coluna · Então o sort é server-side com **whitelist** (anti-injeção), default = recentes (`id desc`), colunas agregadas via `leftJoinSub` com NULLs por último.
- **Teste:** `tests/Feature/Cliente/ClienteSortServerSideTest.php` — `sort lido com whitelist + default RECENTES (id desc)` + `handleSort re-busca server-side`.
- **Status: 🧪** — guard de query passa; ordem real = smoke; ✅ com o manifesto regravado.

---

## UC-CIDX-04 · Os KPIs do topo vêm de query real, isolados por tenant
- **Persona:** Larissa — os cards (VIPs / sem compra 90d / novos do mês) têm que ser números de verdade do negócio dela, não estimativa da página.
- **Aceite:** Dado a lista carregada · Quando os KPIs são computados · Então `buildClienteIndexKpis` devolve os counts reais (VIPs = `vip=1`; novos = `created_at >= início do mês`; sem compra 90d = já comprou mas nada nos últimos 90d), **scoped por `business_id`** (Tier 0).
- **Teste:** `tests/Feature/Cliente/ClienteKpisServerSideTest.php` — `buildClienteIndexKpis devolve os 3 counts reais` + `Tier 0: subqueries do sem_compra_90d scoped por business_id`.
- **Regressão que defende:** KPIs estimados client-side sobre as 50 rows da página ("número sem prova") + risco de vazamento cross-tenant no count.
- **Status: 🧪** — guard de query + Tier 0 passam; número real = smoke; ✅ com o manifesto regravado.

## UC-CIDX-05 · A coluna "Última OS" mostra a venda mais recente do cliente, só da empresa dela
- **Persona:** Larissa — bate o olho na lista e quer saber qual foi o último pedido do cliente e abri-lo direto, sem entrar no drawer.
- **Aceite:** Dado um cliente com vendas · Quando a lista carrega · Então a coluna "Última OS" mostra o nº (`invoice_no`) da venda `type=sell` de **maior `transaction_date`** (desempate por id), com link para `/sells/{id}`; sem venda mostra "—". Venda do mesmo `contact_id` em **outra empresa** nunca entra (Tier 0).
- **Teste:** `tests/Feature/Cliente/ClienteUltimaOsTest.php` — maior data ≠ maior id · venda mais nova em outra empresa ignorada · sem venda = `null`.
- **Fonte:** protótipo `clientes-page.jsx` (coluna "Última OS", `.cli-lastos-link`) + decisão [W] 2026-10-14 (thread cliente/02). Não há CU no SDD para esta coluna.
- **Status: ✅** — passa no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-12-06).

## UC-CIDX-06 · A tabela própria do cliente vale no lugar da do grupo na venda `[V0]` `[must]`
- **Persona:** vendedor do Sabor Brasil — cada rede de supermercado tem o seu preço.
- **Aceite:** Dado a tabela "Atacado" no grupo do cliente e a tabela "Rede X" no próprio cliente · Quando escolho o cliente na venda · Então a busca de cliente devolve a "Rede X" e a venda reprecifica por ela; cliente só com grupo recebe "Atacado"; sem grupo e sem tabela, nenhuma (preço padrão).
- **Âncora de contrato:** pedido P-087 (`Sells/Create.casos.md`). Medido no Delphi do Sabor Brasil em 2026-10-29: 192 clientes ligados a 61 tabelas, 48 tabelas com 1 cliente só, e 87 dos 192 também com grupo (`PESSOAS.CODPESSOAS_GRUPO`) — o grupo sozinho não carrega os dois vínculos. **REGRA MESTRE valor**: muda qual preço a venda usa.
- **Teste:** `tests/Feature/Cliente/ClienteTabelaPropriaContratoTest.php` (lane `PHP / Pest (Cliente · MySQL)`) — `UC-CIDX-06 …`.
- **Status: ✅** — passa no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-12-06).

## UC-CIDX-07 · O drawer grava a tabela própria; "Usar a tabela do grupo" a apaga
- **Persona:** quem cadastra o cliente.
- **Aceite:** Dado um cliente · Quando escolho "Rede X" em "Tabela própria do cliente" na aba Comercial · Então ela é gravada e devolvida no autosave; voltando para "Usar a tabela do grupo", o campo fica vazio.
- **Âncora de contrato:** pedido P-087 · `ClienteAutosaveController::comercial`.
- **Teste:** `tests/Feature/Cliente/ClienteTabelaPropriaContratoTest.php` — `UC-CIDX-07 …`.
- **Status: ✅** — passa no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-12-06).

## UC-CIDX-08 · Tabela de outra empresa não entra `[must]`
- **Persona:** dono da empresa — preço de outro tenant nunca vale aqui.
- **Aceite:** Dado uma tabela de outra empresa · Quando tento gravá-la no cliente · Então 422 e nada gravado; e se o id chegar ao banco por fora (import, SQL), a busca da venda não devolve tabela.
- **Âncora de contrato:** [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Teste:** `tests/Feature/Cliente/ClienteTabelaPropriaContratoTest.php` — `UC-CIDX-08 …`.
- **Status: ✅** — passa no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-12-06).

## UC-CIDX-09 · O sinal do cliente vale no lugar do da empresa para liberar a produção `[V0]` `[must]`
- **Persona:** dono da gráfica com cliente fixo de sinal diferente (NewPrint, ArtLaser); PCP que libera a OS.
- **Aceite:** Dado a empresa com sinal mínimo de 30% · Quando o cliente tem 50% na aba Comercial · Então a OS da venda dele (1.000,00) exige 500,00 para liberar; cliente sem condição própria exige o da empresa (300,00); cliente com 0 não exige sinal; com a regra da empresa desligada, o cliente com sinal ainda exige o dele.
- **Âncora de contrato:** pedido P-025 · `UC-FLX-28` · `SinalDaOrdem::minimo` (lido pelo Liberar e pela liberação automática da US-PCP-025). **REGRA MESTRE valor**: muda quanto precisa estar pago — dupla prova no teste (500,00 à mão e pelo MySQL).
- **Teste:** `tests/Feature/Cliente/ClienteSinalPrazoContratoTest.php` (lane `PHP / Pest (Cliente · MySQL)`) — `UC-CIDX-09 …`.
- **Status: ✅** — passa no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-12-06).

## UC-CIDX-10 · O drawer grava o sinal e o prazo do cliente; a venda recebe o prazo
- **Persona:** quem cadastra o cliente.
- **Aceite:** Dado um cliente · Quando gravo sinal 50% e prazo 28 dias na aba Comercial · Então os dois ficam gravados, a busca de cliente da venda devolve o prazo 28, sinal acima de 100% é recusado (422) e o sinal vazio volta a seguir a empresa.
- **Âncora de contrato:** pedido P-025 · `ClienteAutosaveController::comercial` · `ContactController::getCustomers`.
- **Teste:** `tests/Feature/Cliente/ClienteSinalPrazoContratoTest.php` — `UC-CIDX-10 …`.
- **Status: ✅** — passa no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-12-06).

## UC-CIDX-11 · A condição do cliente não atravessa empresa `[must]`
- **Aceite:** Dado uma venda de outra empresa cujo cliente tem 90% · Quando a empresa da sessão pede o sinal dessa venda · Então não lê a condição dele (vale a regra da própria empresa).
- **Âncora de contrato:** [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Teste:** `tests/Feature/Cliente/ClienteSinalPrazoContratoTest.php` — `UC-CIDX-11 …`.
- **Status: ✅** — passa no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-12-06).

---

## UC-CIDX-12 · Enviar o extrato por e-mail sai de verdade, com o modelo da empresa `[must]`
- **Persona:** quem atende o cliente e manda o extrato pela página cheia do extrato (`/contacts/ledger`, aberta pelo "Abrir extrato completo" da gaveta) ou pela aba Extrato da ficha antiga.
- **Como usa:** **Enviar por e-mail** → digita o e-mail (a página cheia já traz o e-mail do cadastro) → Enviar. Desde 2026-12-16 o modal é um só (`_components/EnviarExtratoEmail.tsx`), usado pelas duas telas.
- **Aceite:** Dado o modelo "Enviar razão" da empresa com assunto e texto · Quando envio só com o e-mail e o formato · Então sai um e-mail para o endereço digitado com o assunto do modelo · E sem e-mail nada sai e a resposta diz por quê · E quando o servidor recusa (200 com `success: 0`) a tela mostra "Falha: …", nunca "Extrato enviado".
- **Âncora de contrato:** `ContactController::sendLedger` lê `to_email`, `ledger_format`, `subject`, `email_body` (os nomes do modal Blade `notification/show_template`); modelo via `NotificationTemplate::getTemplate(…, 'send_ledger')`, o mesmo que o modal Blade abre. Antes de 2026-11-12 a aba mandava `email`/`format`, o método caía no erro e a tela dizia "Extrato enviado".
- **Teste:** `tests/Feature/Cliente/ClienteExtratoEmailTest.php` (Pest, lane `PHP / Pest (Cliente · MySQL)`) e `tests/js/cliente-extrato-email.test.tsx` (Vitest, `Frontend / Vite build`) — `UC-CIDX-12 …`.
- **Status: ✅** — passa no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-12-06).

## UC-CIDX-13 · Desconto no extrato: recusa do servidor aparece, o modal não fecha `[must]`
- **Persona:** quem lança desconto no extrato do cliente (permissão `discount.manage`).
- **Aceite:** Dado o servidor respondendo 200 com `{success: 0, msg}` · Quando aplico o desconto · Então a mensagem aparece no modal e ele não fecha · Controle: com `{success: true}` o modal fecha.
- **Âncora de contrato:** `LedgerDiscountController::store` (responde `success: 0` em vez de erro HTTP). Só a tela: não muda o que o servidor grava.
- **Teste:** `tests/js/cliente-ficha-recusa-servidor.test.tsx` — `UC-CIDX-13 …` (Vitest, `Frontend / Vite build`).
- **Status: 🧪** — o teste (Vitest) passa no job Frontend do `ci.yml`, que não grava no manifesto; ✅ quando esse job emitir JUnit.

## UC-CIDX-14 · A anotação da aba Documentos é uma só, e a recusa aparece `[must]`
- **Persona:** quem escreve anotações internas sobre o cliente na aba Documentos.
- **Aceite:** Dado uma anotação nova · Quando o primeiro salvamento automático cria a nota · Então a resposta traz o id dela e o salvamento seguinte atualiza a mesma nota (uma nota só no banco, da empresa da sessão) · E quando o servidor recusa (200 com `success: false`) a tela mostra "Erro ao salvar", nunca "Salvo".
- **Âncora de contrato:** `DocumentAndNoteController::store` passa a devolver `note.id`; a tela (`DocumentsTab`) já usava esse id para o PUT seguinte. Antes de 2026-11-12, sem o id, cada pausa na digitação criava uma nota nova. O teste deste caso achou mais dois, consertados junto: o `update` lia `heading` sem conferir se veio (a tela só mandava o título preenchido), e dava 500 ao editar anotação sem título; e o controller não importava `Exception`, então nenhum dos 4 `catch` pegava erro.
- **Teste:** `tests/Feature/Cliente/ClienteAnotacaoTest.php` (Pest) e `tests/js/cliente-ficha-recusa-servidor.test.tsx` (Vitest) — `UC-CIDX-14 …`.
- **Status: ✅** — passa no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-12-06).

## UC-CIDX-15 · Excluir só cadastro sem vínculo, só com "Remover cliente", e a recusa aparece `[T0]` `[must]`
- **Persona:** gerente da loja que limpa cadastros duplicados ou feitos por engano; vendedor que não deveria excluir.
- **Como usa:** lista de clientes, menu ⋮ → **Excluir**; ou a ficha completa, menu Ações → **Excluir cliente**.
- **Aceite:** Dado um cadastro sem nenhum registro ligado · Quando quem tem "Remover cliente" exclui · Então ele é marcado como excluído (`deleted_at`) e a linha continua no banco · E quem só tem "Ver os próprios clientes" recebe 403, mesmo no cadastro que criou · E cadastro com veículo (sem venda nenhuma) é recusado com mensagem que diz "veículos" · E o cliente padrão é recusado com mensagem · E cadastro de outra empresa responde 404 · E na ficha completa a recusa aparece e a ficha não sai como se tivesse excluído.
- **Âncora de contrato:** pedido do Felipe em 2026-11-16 (excluir marca o registro como excluído para consulta; o vendedor não exclui) · charter v9 (soft delete, cliente padrão protegido, permissão `customer.delete`/`supplier.delete`) e v10 · padrão de mercado: Omie só exclui cadastro sem pedido, OS, contas a receber/pagar ou nota e orienta inativar · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Teste:** `tests/Feature/Cliente/ClienteExcluirRegrasTest.php` (Pest, lane `PHP / Pest (Cliente · MySQL)`) e `tests/js/cliente-ficha-recusa-servidor.test.tsx` (Vitest) — `UC-CIDX-15 …`.
- **Status: ✅** — passa no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-12-06).

## UC-CIDX-16 · Consultar os excluídos e restaurar `[T0]` `[must]`
- **Persona:** gerente da loja que precisa achar um cadastro excluído por engano ou consultar um antigo.
- **Como usa:** filtro **Status › Excluídos** na lista de clientes; na linha excluída, **Restaurar**.
- **Aceite:** Dado um cadastro ativo e um excluído da mesma empresa · Quando abro a lista sem filtro · Então só o ativo aparece · E com o filtro Excluídos só o excluído aparece, com a data da exclusão · E Restaurar (com "Remover cliente") devolve o cadastro à lista normal · E sem "Remover cliente" Restaurar responde 403 e o cadastro segue excluído · E o excluído de outra empresa não aparece no filtro e Restaurar responde 404.
- **Âncora de contrato:** pedido do Felipe em 2026-11-16 (*"Excluir aplica o status de excluído no registro para eventuais consultas"*; "faz os quatro, com restaurar") · charter v9 (soft delete; o Restaurar era Non-Goal "se a demanda aparecer") e v11 · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Teste:** `tests/Feature/Cliente/ClienteExcluidosTest.php` (Pest, lane `PHP / Pest (Cliente · MySQL)`) — `UC-CIDX-16 …`.
- **Status: ✅** — passa no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-12-06).

## UC-CIDX-17 · Anexos, extrato por e-mail e ativar/desativar conferem permissão e estado no servidor `[T0]` `[must]`
- **Persona:** dono que limita o que cada funcionário mexe no cadastro; atendente que desativa um cliente que outra pessoa pode ter mexido.
- **Como usa:** gaveta da lista de clientes, aba Operações › Documentos e Extrato; ficha, menu Ações → **Desativar cliente** / **Reativar cliente**.
- **Aceite:** Dado um usuário sem permissão de ver clientes · Quando ele lista, envia ou apaga anexo de um cadastro, ou manda o extrato por e-mail · Então recebe 403 e nada é enviado · E com "Ver clientes" a lista de anexos abre · E Dado um cadastro já inativo · Quando alguém confirma "Desativar" · Então ele segue inativo (não reativa) · E "Reativar" aplica ativo · E o botão da lista Blade, que não manda estado, segue invertendo · E cadastro de outra empresa responde 404 sem mudar nada.
- **Âncora de contrato:** pedido do Felipe em 2026-11-16 ("corrige o 1, o 3 e o 4") · regra de permissão do `getLedger` e das abas JSON da ficha (ver cliente ou fornecedor, todos ou os próprios) · legado `DocumentAndNoteController::__getPermission` (anexos de `App\Contact` seguem quem vê o contato, decisão Wagner 2026-06-01 no `Index.tsx`) · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Teste:** `tests/Feature/Cliente/ClienteAcoesPermissaoTest.php` (Pest, lane `PHP / Pest (Cliente · MySQL)`) e `tests/js/cliente-ficha-recusa-servidor.test.tsx` (Vitest) — `UC-CIDX-17 …`.
- **Status: ✅** — passa no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-12-06).

## UC-CIDX-18 · O desconto no extrato grava de verdade, e só com "Gerenciar descontos" `[T0]` `[must]`
- **Persona:** quem lança desconto no extrato do cliente (permissão `discount.manage`); funcionário que não deveria mexer no saldo.
- **Como usa:** ficha do cliente, botão **Aplicar desconto** (data, valor e observação).
- **Aceite:** Dado quem tem `discount.manage` · Quando aplica 25,00 com data 17/11/2026 · Então a tela manda `2026-11-17 HH:MM` e `25.00` · E o servidor grava 25,00 nessa data, para a empresa da sessão · E a soma de descontos que o extrato usa lê 25,00 · E "25.000" digitado vai como 25,00, nunca como vinte e cinco mil · E valor zero não grava · E a tela antiga (data no formato da empresa, valor `10,50`) segue gravando · E sem `discount.manage` lançar ou editar desconto responde 403 e nada muda · E cliente de outra empresa não recebe desconto.
- **Âncora de contrato:** pedido do Felipe em 2026-11-17 ("corrige o 2 também") · `permissions.add_discount` da ficha (`ContactController`) já era `discount.manage` (D1 [W] 2026-10-02) · regra mestre de valor ([proibicoes.md](../../../../memory/proibicoes.md) §CÁLCULO DE VALOR): frontend nunca manda número com ponto ambíguo · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md). Até 2026-11-17 a ficha mandava só a data, o `uf_date` lançava exceção e o desconto nunca gravava.
- **Teste:** `tests/Feature/Cliente/ClienteDescontoExtratoTest.php` (Pest, lane `PHP / Pest (Cliente · MySQL)`) e `tests/js/cliente-ficha-recusa-servidor.test.tsx` (Vitest) — `UC-CIDX-18 …`.
- **Status: ✅** — passa no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-12-06).

## UC-CIDX-19 · "Só os próprios clientes" vale também ao abrir o cliente pelo número `[T0]` `[must]`
- **Persona:** vendedor com permissão de ver só os próprios clientes (`customer.view_own` sem `customer.view`).
- **Como usa:** abre a ficha do cliente; a ficha chama um endereço por aba (vendas, pagamentos, pontos, assinaturas, documentos, IA, auditoria, cadastro, endereços de entrega, extrato por e-mail).
- **Aceite:** Dado um vendedor só-próprios · Quando pede qualquer desses endereços com o número de um cliente que outro vendedor cadastrou · Então recebe 403 e nada é alterado · E o próprio cliente abre normalmente · E o cliente compartilhado com ele (`user_contact_access`) abre · E quem tem `customer.view` abre o cliente de qualquer vendedor · E as 8 rotas `GET /cliente/{id}/{ledger,sales,payments,documents,activities,persons,subscriptions,rewards}`, que não conferiam permissão e nenhuma tela usava, respondem 404.
- **Âncora de contrato:** pedido do Felipe em 2026-11-17 ("corrige o 1, o 2 e o 3") · a regra da lista (`PessoaEscopo::viewOwn`, `tests/Feature/Roles/ContatosViewOwnTest.php`) · `ContactController::show()` antigo já recusava o cliente de outro vendedor com 403 · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Teste:** `tests/Feature/Cliente/ClienteSoPropriosPorNumeroTest.php` (Pest, lane `PHP / Pest (Cliente · MySQL)`) — `UC-CIDX-19 …`.
- **Status: ✅** — passa no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-12-06).

## UC-CIDX-20 · Endereços de entrega mostram quando o servidor recusa `[T1]` `[must]`
- **Persona:** quem cuida do cadastro do cliente na gaveta (aba Endereço → endereços de entrega).
- **Como usa:** clica em **Remover** ou em **Marcar como endereço de entrega** num endereço da lista.
- **Aceite:** Dado que o servidor recusa (403 sem permissão de editar, 404, 422 com motivo) · Quando clica · Então aparece o aviso com o motivo e o endereço continua na lista como estava · E quando o servidor aceita, a lista se atualiza sem aviso.
- **Âncora de contrato:** pedido do Felipe em 2026-11-17 ("corrige o 1, o 2 e o 3") · mesmo defeito corrigido no desconto do extrato e na anotação de documentos (UC-CIDX-13/14): até 2026-11-17 os dois botões não faziam nada quando o servidor recusava.
- **Teste:** `tests/js/cliente-ficha-recusa-servidor.test.tsx` (Vitest) — `UC-CIDX-20 …`.
- **Status: 🧪** — o teste (Vitest) passa no job Frontend do `ci.yml`, que não grava no manifesto; ✅ quando esse job emitir JUnit.

## UC-CIDX-21 · Estoque comprado de um fornecedor só da própria empresa e com permissão `[T0]` `[must]`
- **Persona:** quem abre a aba de estoque na ficha antiga do fornecedor.
- **Como usa:** a aba pede `GET /contacts/stock-report/{fornecedor}`.
- **Aceite:** Dado um fornecedor de outra empresa · Quando o pedido chega com o número dele · Então responde 404 · E sem permissão de ver contatos responde 403 · E quem só vê os próprios contatos não abre o fornecedor de outro · E o fornecedor da própria empresa, com permissão, responde 200.
- **Âncora de contrato:** pedido do Felipe em 2026-11-18 ("corrige o 1, o 2, o 3 e o 4") · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md). Até 2026-11-18 a consulta não filtrava empresa nem conferia permissão.
- **Teste:** `tests/Feature/Cliente/ClienteRotasAntigasPermissaoTest.php` (Pest, lane `PHP / Pest (Cliente · MySQL)`) — `UC-CIDX-21 …`.
- **Status: ✅** — passa no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-12-06).

## UC-CIDX-22 · Pagamentos na ficha antiga: com permissão e conta mascarada `[T0]` `[must]`
- **Persona:** quem abre a aba Pagamentos da ficha antiga do contato.
- **Como usa:** a aba pede `GET /contacts/payments/{contato}`.
- **Aceite:** Dado um usuário sem permissão de ver contatos · Quando pede os pagamentos · Então responde 403 · E contato de outra empresa responde 404 · E com permissão o número de conta aparece como `****` + 4 últimos dígitos, nunca inteiro, como na aba nova (`/cliente/{id}/payments-json`, UC-CSHW-03).
- **Âncora de contrato:** pedido do Felipe em 2026-11-18 · LGPD: número de conta nunca em claro (`ContactController::paymentsJson`).
- **Teste:** `tests/Feature/Cliente/ClienteRotasAntigasPermissaoTest.php` — `UC-CIDX-22 …`.
- **Status: ✅** — passa no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-12-06).

## UC-CIDX-23 · Anotações e documentos conferem permissão e respeitam anotação privada `[T0]` `[must]`
- **Persona:** quem anota no cliente (aba Documentos da ficha, ficha antiga, lead do Crm) ou no cadastro de um usuário.
- **Como usa:** listar, criar, abrir, editar e apagar anotações em `/note-documents`.
- **Aceite:** Dado quem não pode ver o registro dono · Quando pede qualquer dessas ações · Então responde 403 e nada é gravado · E cliente/fornecedor exige permissão de ver contatos, com "só os próprios" respeitado · E lead do Crm segue a regra da tela do lead (todos os leads, ou os que ele criou ou atende) · E usuário exige `user.view` · E tipo de registro fora de App\\Contact e App\\User responde 404 · E anotação privada de outro usuário não abre, não salva e não apaga pelo número (404), enquanto o autor segue editando a sua.
- **Âncora de contrato:** pedido do Felipe em 2026-11-18 ("corrige o 1, o 2, o 3 e o 4") · `LeadController::show` + `CrmContact::scopeOnlyOwnLeads` (regra do lead) · `PessoaEscopo` (regra do contato) · a lista de anotações já escondia a privada de outro usuário. Até 2026-11-18 nenhuma ação de `DocumentAndNoteController` conferia permissão.
- **Teste:** `tests/Feature/Cliente/ClienteAnotacaoPermissaoTest.php` (Pest, lane `PHP / Pest (Cliente · MySQL)`) — `UC-CIDX-23 …`.
- **Status: ✅** — passa no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-12-06).

## UC-CIDX-24 · Menus da lista só oferecem o que o usuário pode abrir `[must]`
- **Persona:** atendente que só vê os próprios clientes; quem administra o cadastro (ativa e desativa clientes).
- **Como usa:** lista de clientes, botão **Mais ações** (Grupos de clientes, Mapa de clientes) e o **⋮** da linha (Desativar cadastro / Ativar cadastro, com "Desfazer" no aviso).
- **Aceite:** Dado quem só tem "ver os próprios clientes" · Quando abre a lista · Então não recebe Grupos de clientes, Mapa de clientes nem Ativar/Desativar (antes via Grupos e recebia 403 ao clicar) · E com "ver todos os clientes" e "alterar cliente" os três aparecem · E "alterar fornecedor" também libera Ativar/Desativar, como no `updateStatus`.
- **Âncora de contrato:** protótipo `prototipo-ui/cowork/Wagner/clientes-page.jsx` (menus "Mais ações" e ⋮ da linha) · `CustomerGroupController::index` e `ContactController::contactMap` exigem `customer.view` · `ContactController::updateStatus` exige `customer.update` ou `supplier.update` · verificação de 2026-11-21 (403 em Grupos com `customer.view_own`).
- **Teste:** `tests/Feature/Cliente/ClienteMenusListaPermissaoTest.php` (Pest, lane `PHP / Pest (Cliente · MySQL)`) — `UC-CIDX-24 …`.
- **Status: ✅** — passa no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-12-06).

## UC-CIDX-25 · Operações › Pessoas da gaveta carrega as pessoas de contato `[T0]` `[must]`
- **Persona:** quem abre a gaveta do cliente e vai em Operações › Pessoas.
- **Como usa:** a sub-aba pede `GET /cliente/{id}/pessoas-json`.
- **Aceite:** Dado um cliente com pessoas de contato (usuários CRM com `crm_contact_id`) · Quando a sub-aba abre · Então lista só as pessoas daquele cliente e daquela empresa · E cliente sem pessoa cai no estado vazio "Nenhuma pessoa de contato registrada." · E cliente de outra empresa responde 404 · E quem só vê os próprios clientes recebe 403 no cliente de outro vendedor.
- **Âncora de contrato:** medição de 2026-11-25 (`memory/requisitos/Crm/cliente-index-visual-comparison.md`, A-02): a sub-aba ficava em "Carregando pessoas de contato…" para sempre, sem requisição · protótipo `cliente-drawer760.jsx` (tabela Nome · Usuário · E-mail · Departamento · Cargo) · o defer `contact_persons` do `ContactController::show()` · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Teste:** `tests/Feature/Cliente/ClientePessoasJsonTest.php` (Pest, lane `PHP / Pest (Cliente · MySQL)`) e `tests/js/cliente-gaveta-pendencias.test.tsx` (Vitest) — `UC-CIDX-25 …`.
- **Status: ✅** — passa no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-12-06).

## UC-CIDX-26 · E-mail legado com dois endereços não acusa erro ao abrir a aba Contato `[must]`
- **Persona:** quem abre a gaveta de um cliente migrado do sistema antigo.
- **Como usa:** aba Contato, campos E-mail, E-mail comercial e E-mail NF-e.
- **Aceite:** Dado um cadastro cujo e-mail veio da migração como "a@x.com.br; b@x.com.br" · Quando a aba abre · Então nenhum campo mostra "Formato de e-mail inválido" · E quando a pessoa digita num desses campos, a validação volta a valer e o aviso aparece para valor inválido · E valor inválido continua sem ser gravado.
- **Âncora de contrato:** medição de 2026-11-25 (`memory/requisitos/Crm/cliente-index-visual-comparison.md`, A-14): a aba abria com o aviso sem ninguém digitar · o dado em si é de migração (F-04) e não é alterado aqui.
- **Teste:** `tests/js/cliente-gaveta-pendencias.test.tsx` (Vitest) — `UC-CIDX-26 …`. O lado da tela do UC-CIDX-25 está no mesmo arquivo.
- **Status: 🧪** — o teste (Vitest) passa no job Frontend do `ci.yml`, que não grava no manifesto; ✅ quando esse job emitir JUnit.

## UC-CIDX-27 · A lista de clientes não mostra nem conta cadastro de outra empresa `[T0]` `[must]`
- **Persona:** qualquer pessoa que abre Contatos (`/cliente`), em qualquer aba.
- **Como usa:** a lista carrega em parcial as props deferidas `kpis`, `tab_counts` e `customers`.
- **Aceite:** Dado um cadastro na empresa do usuário e outro numa segunda empresa · Quando a lista abre (aba Clientes e aba Todos) · Então só o cadastro da própria empresa aparece · E os KPIs (total, novos no mês, VIPs) e os contadores das abas não mudam quando a outra empresa ganha cadastro · E mudam em 1 quando a própria empresa ganha · E no sentido inverso a segunda empresa também não vê nem conta o cadastro da primeira.
- **Âncora de contrato:** US-CRM-080 (`memory/requisitos/Crm/SPEC.md`) · `App\Contact` não tem global scope (SDD §5.4.2), então o isolamento é o `where('contacts.business_id')` manual de `ContactController::buildClienteIndexKpis`, `buildClienteIndexTabCounts` e `buildClienteIndexCustomers` · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Teste:** `tests/Feature/Cliente/ClienteIndexIsolamentoEmpresaTest.php` (Pest, lane `PHP / Pest (Cliente · MySQL)`) — `UC-CIDX-27 …`. Tenant de teste 98 × 99.
- **Status: ✅** — passa no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-12-06).

## UC-CIDX-28 · "Com saldo" conta quem tem saldo a receber, vencido ou não `[T0]` `[must]`
- **Persona:** Larissa — o subtítulo "N com saldo" e o card "Com saldo" dizem quantos clientes devem algo a ela.
- **Como usa:** cabeçalho da lista (subtítulo) e o card "Com saldo", que liga o filtro "Em débito".
- **Aceite:** Dado um cliente com venda a receber ainda não vencida e outro com venda vencida · Quando os KPIs são computados · Então `com_saldo` conta os dois e `com_atraso` conta só o vencido · E cliente com venda paga ou só com bonificação não entra · E venda gravada em outra empresa não põe o cliente em "Com saldo" (Tier 0) · E nenhum valor muda: é contagem de contatos.
- **Âncora de contrato:** medição de 2026-11-25 (`memory/requisitos/Crm/cliente-index-visual-comparison.md`, A-15): o subtítulo dizia "com saldo" mas lia `kpis.com_atraso` (só vencidos) · protótipo `prototipo-ui/cowork/Wagner/clientes-page.jsx` (`comSaldo` = clientes com `saldo > 0`, card "Com saldo · inadimplência") · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Teste:** `tests/Feature/Cliente/ClienteKpiComSaldoTest.php` (Pest, lane `PHP / Pest (Cliente · MySQL)`) — `UC-CIDX-28 …`.
- **Status: ✅** — passa no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-12-06).

## UC-CIDX-29 · Endereço da nota fiscal é o cartão "Principal" da aba Endereço `[should]`
- **Persona:** quem cadastra ou confere o endereço do cliente na gaveta (balcão, financeiro).
- **Como usa:** aba Endereço da gaveta do cliente.
- **Aceite:** Dado um cliente com endereço no cadastro · Quando a aba abre · Então o primeiro cartão da lista é "Endereço do cadastro", com os selos "Principal" e "Nota fiscal", mostrando rua, número, bairro, cidade/UF e CEP · E o lápis abre os mesmos campos de antes (CEP com Buscar CEP, número, endereço, complemento, bairro, cidade, UF), que gravam do mesmo jeito · E "Concluir" fecha o cartão · E cliente sem endereço vê o cartão já aberto · E um endereço da lista marcado `is_default` não leva mais o selo "Principal": só o cartão do cadastro o tem.
- **Âncora de contrato:** protótipo `prototipo-ui/cowork/Wagner/clientes-page.jsx` (`CliEnderecoSection`, cartão "Principal") · decisão do dono em 2026-11-30: o "Principal" é o endereço que vai na nota (`contacts`), não o `is_default` de `contact_addresses` · o `is_default` editado pela lista ainda é copiado pro cadastro (`ContactAddressController::syncInlineMirror`); juntar as duas fontes fica para trabalho à parte.
- **Teste:** `tests/js/cliente-endereco-principal-cartao.test.tsx` (Vitest, job Frontend) — `UC-CIDX-29 …`.
- **Status: 🧪** — o teste (Vitest) passa no job Frontend do `ci.yml`, que não grava no manifesto; ✅ quando esse job emitir JUnit.

## UC-CIDX-30 · Aba Identificação no desenho do protótipo, com Inscrição municipal `[should]`
- **Persona:** quem cadastra ou confere a identificação do cliente na gaveta (balcão, financeiro).
- **Como usa:** aba Identificação da gaveta do cliente.
- **Aceite:** Dado a aba aberta · Então o seletor mostra "Pessoa jurídica" e depois "Pessoa física", ocupando a largura toda · E na pessoa física aparecem "Como é conhecido", "Contato principal" e "Cargo do contato" (antes só na jurídica) · E na pessoa jurídica aparece "Inscrição municipal", com o valor do cadastro, que grava ao sair do campo · E o rótulo vem em caixa alta, sem "(opcional)": a dica fica embaixo do campo.
- **Âncora de contrato:** protótipo `prototipo-ui/cowork/Wagner/cliente-drawer760.jsx` (`CdIdentificacao`) · itens G-06 a G-09 da medição de 2026-11-25 em `memory/requisitos/Crm/cliente-index-visual-comparison.md` · coluna `contacts.inscricao_municipal` (migration 2026_05_21_140000) · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Teste:** `tests/js/cliente-identificacao-prototipo.test.tsx` (Vitest, job Frontend) e `tests/Feature/Cliente/ClienteDrawerCadastroAutosaveTest.php` — `UC-CIDX-30 …`.
- **Status: 🧪** — o teste (Vitest) passa no job Frontend do `ci.yml`, que não grava no manifesto; ✅ quando esse job emitir JUnit.

## UC-CIDX-31 · Aba Contato no desenho do protótipo `[should]`
- **Persona:** quem cadastra ou confere telefones e e-mails do cliente na gaveta (balcão, financeiro).
- **Como usa:** aba Contato da gaveta do cliente.
- **Aceite:** Dado a aba aberta · Então os campos vêm nesta ordem: Telefone principal, Telefone alternativo, Telefone 3, Canal preferido, Cobrança por (UC-CIDX-47), E-mail, E-mail comercial, E-mail NF-e, Site · E "Canal preferido" é uma lista (WhatsApp, E-mail, Telefone, Presencial), não mais botões, e mostra o canal gravado · E o rótulo vem em caixa alta, sem "(opcional)": a dica fica embaixo do campo. Nada muda no que é gravado nem em como.
- **Âncora de contrato:** protótipo `prototipo-ui/cowork/Wagner/cliente-drawer760.jsx` (`CdContato`) · itens G-07 e G-11 da medição de 2026-11-25 em `memory/requisitos/Crm/cliente-index-visual-comparison.md`. O campo WhatsApp do protótipo (G-10) fica de fora: não há coluna própria, decisão do [W].
- **Teste:** `tests/js/cliente-contato-prototipo.test.tsx` (Vitest, job Frontend) — `UC-CIDX-31 …`.
- **Status: 🧪** — o teste (Vitest) passa no job Frontend do `ci.yml`, que não grava no manifesto; ✅ quando esse job emitir JUnit.

## UC-CIDX-34 · Formulários da aba Endereço no desenho do protótipo `[should]`
- **Persona:** quem cadastra ou corrige endereços do cliente na gaveta (balcão, financeiro).
- **Como usa:** aba Endereço — lápis do cartão "Principal" e "Adicionar" da lista.
- **Aceite:** Dado o formulário do endereço do cadastro aberto · Então os campos vêm aos pares: CEP · Logradouro e Número · Complemento e Bairro · Cidade e UF · E no "Adicionar" da lista o Rótulo fica ao lado do CEP, seguido da mesma ordem · E os rótulos vêm em caixa alta, pequenos (9.5px/600). Mesmos campos e mesmo jeito de gravar de antes.
- **Âncora de contrato:** protótipo `prototipo-ui/cowork/Wagner/clientes-page.jsx` (`CliEnderecoSection`, `.cli-addr-form`) · itens G-07 e G-12 da medição de 2026-11-25 em `memory/requisitos/Crm/cliente-index-visual-comparison.md` (o cartão Principal já veio no #11644).
- **Teste:** `tests/js/cliente-endereco-prototipo.test.tsx` (Vitest, job Frontend) — `UC-CIDX-34 …`.
- **Status: 🧪** — o teste (Vitest) passa no job Frontend do `ci.yml`, que não grava no manifesto; ✅ quando esse job emitir JUnit.

## UC-CIDX-32 · Aba Classificação: Segmento em lista e rótulos como o protótipo `[should]`
- **Persona:** quem classifica o cliente na gaveta (balcão, gestor).
- **Como usa:** aba Classificação da gaveta do cliente.
- **Aceite:** Dado a aba aberta · Então a ordem é Papéis, Segmento, Status, Tags, VIP e Bloqueio comercial · E "Segmento" é uma lista de largura toda (não mais 6 botões), que mostra o segmento gravado e grava igual · E os rótulos vêm em caixa alta, com "clique pra alternar" sem parênteses.
- **Âncora de contrato:** protótipo `prototipo-ui/cowork/Wagner/cliente-drawer760.jsx` (`CdClassificacao`) · itens G-07, G-14 e G-15 da medição de 2026-11-25 em `memory/requisitos/Crm/cliente-index-visual-comparison.md` (a ordem, G-14, e o Status em lista já vieram no #11644).
- **Teste:** `tests/js/cliente-classificacao-prototipo.test.tsx` (Vitest, job Frontend) — `UC-CIDX-32 …`.
- **Status: 🧪** — o teste (Vitest) passa no job Frontend do `ci.yml`, que não grava no manifesto; ✅ quando esse job emitir JUnit.

## UC-CIDX-33 · Aba Comercial na ordem e na forma do protótipo `[should]`
- **Persona:** quem define condições comerciais do cliente na gaveta (balcão, financeiro).
- **Como usa:** aba Comercial da gaveta do cliente.
- **Aceite:** Dado a aba aberta · Então os campos vêm nesta ordem: Limite de crédito, Prazo padrão (dias), Tabela de preço, Forma de pagamento preferida, depois Tabela própria do cliente, Desconto no boleto e Sinal mínimo, e no fim Mensagem para a venda e Observações comerciais · E os rótulos vêm em caixa alta, com a dica embaixo do campo ("Em reais · vazio = sem limite", "Grupo de cliente do ERP", "Aparece como alerta ao vendedor no PDV…") · E sem tabela cadastrada a dica avisa "Nenhuma tabela de preço cadastrada neste negócio." Nada muda no que é gravado nem em como.
- **Âncora de contrato:** protótipo `prototipo-ui/cowork/Wagner/cliente-drawer760.jsx` (`CdComercial`) · item G-07 da medição de 2026-11-25 em `memory/requisitos/Crm/cliente-index-visual-comparison.md` (G-13, Tabela de preço em lista, já estava feito). Os três campos só da produção vêm de D-02 (produção à frente).
- **Teste:** `tests/js/cliente-comercial-prototipo.test.tsx` (Vitest, job Frontend) — `UC-CIDX-33 …`.
- **Status: 🧪** — o teste (Vitest) passa no job Frontend do `ci.yml`, que não grava no manifesto; ✅ quando esse job emitir JUnit.

## UC-CIDX-35 · Operações com sub-abas na horizontal, como o protótipo `[should]`
- **Persona:** quem consulta extrato, vendas, pagamentos e documentos do cliente na gaveta.
- **Como usa:** aba Operações da gaveta do cliente.
- **Aceite:** Dado a aba Operações aberta · Então as 8 sub-abas (Extrato, Vendas, Pagamentos, Documentos, Pessoas, Assinaturas, Pontos, Auditoria) ficam numa barra horizontal abaixo das abas do cadastro, sem ícone, e o conteúdo usa a largura toda da gaveta · E clicar numa sub-aba a marca como ativa e avisa o topo da gaveta (o atalho "anexos" continua caindo em Documentos).
- **Âncora de contrato:** protótipo `prototipo-ui/cowork/Wagner/cliente-drawer760.jsx` (`CdOperacoes`, `CliTabs size="sm" wrap`) · item G-16 da medição de 2026-11-25 em `memory/requisitos/Crm/cliente-index-visual-comparison.md`. O conteúdo de cada sub-aba (G-17 a G-20) fica para decisão do [W].
- **Teste:** `tests/js/cliente-operacoes-subabas-prototipo.test.tsx` (Vitest, job Frontend) — `UC-CIDX-35 …`.
- **Status: 🧪** — o teste (Vitest) passa no job Frontend do `ci.yml`, que não grava no manifesto; ✅ quando esse job emitir JUnit.

## UC-CIDX-36 · Cliente cadastrado pelo "Novo cliente" aparece na aba Clientes `[must]`
- **Persona:** balcão (Larissa, ROTA LIVRE) cadastrando cliente novo para a venda.
- **Como usa:** botão "Novo cliente" → gaveta → preenche → fecha a gaveta e procura o cliente na aba Clientes.
- **Aceite:** Dado um rascunho criado por `POST /cliente/draft` com `type=customer` · Então o contato nasce com `is_customer=1` (e `is_supplier=0`) · E o contador da aba Clientes sobe 1 · E com `type=supplier` o papel gravado é o de fornecedor, sem mexer no contador de Clientes.
- **Âncora de contrato:** teste de usabilidade por tarefa T5 (`memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md`, conserto 1) · ADR 0188 (papel por flag `is_X`, lido por `PessoaEscopo::papel`).
- **Teste:** `tests/Feature/Cliente/ClienteRascunhoNasceComPapelTest.php` (Pest, lane `PHP / Pest (Cliente · MySQL)`) — `UC-CIDX-36 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-CIDX-37 · Exportar entrega só os clientes que a pessoa pode ver `[T0]` `[must]`
- **Persona:** vendedor que vê só os próprios clientes.
- **Como usa:** botão Exportar da lista (`GET /cliente/export`).
- **Aceite:** Dado um vendedor com "Ver os próprios clientes" · Quando exporta · Então o CSV traz os clientes que ele cadastrou ou que foram compartilhados com ele, e nenhum outro · E quem tem "Ver clientes" continua exportando todos.
- **Âncora de contrato:** a mesma regra da lista e da ficha (UC-CIDX-19, `PessoaEscopo::viewOwn`). Antes o CSV trazia todos os clientes da empresa, com documento, e-mail e telefone (auditoria de 2026-12-06).
- **Teste:** `tests/Feature/Cliente/ClienteSegurancaPermissoesTest.php` (lane `PHP / Pest (Cliente · MySQL)`) — `UC-CIDX-37 …`.
- **Status: 🧪** — passou na lane `PHP / Pest (Cliente · MySQL)` (run 47727230281, 10 de 10); ✅ quando o manifesto for regravado.

## UC-CIDX-38 · Anexo do cliente só aceita documento e imagem `[T0]` `[must]`
- **Persona:** quem anexa documentos na aba Documentos.
- **Como usa:** enviar arquivo (`POST /cliente/{id}/anexos`).
- **Aceite:** Dado um arquivo `.html`, `.svg` ou terminado em `.html` · Quando é enviado · Então a resposta é 422 "Tipo de arquivo não aceito" e nada é gravado · E PDF, imagem, planilha, texto e documento do Office continuam aceitos.
- **Âncora de contrato:** o anexo fica em `public/uploads` e é servido sem login pela extensão do nome; HTML ou SVG ali abriria como página do próprio sistema e rodaria script com a sessão de quem clicasse no link. Mesma família da invasão de 2026-11-12 (`Media::nomeDeArquivoSeguro`), que só barrava extensões executadas no servidor.
- **Teste:** `tests/Feature/Cliente/ClienteSegurancaPermissoesTest.php` — `UC-CIDX-38 …`.
- **Status: 🧪** — passou na lane `PHP / Pest (Cliente · MySQL)` (run 47727230281, 10 de 10); ✅ quando o manifesto for regravado.

## UC-CIDX-39 · Permissão de fornecedor não abre a ficha de um cliente `[T0]` `[must]`
- **Persona:** usuário que só cuida de fornecedores.
- **Como usa:** abas da gaveta que buscam dados por número (`/cliente/{id}/sales-json`, `payments-json`, `anexos`, `auditoria`, `veiculos` e as rotas antigas que usam a mesma trava).
- **Aceite:** Dado um usuário só com "Ver fornecedores" · Quando pede os dados de um cliente pelo número · Então recebe 403 · E continua abrindo os fornecedores.
- **Âncora de contrato:** papel do contato decide a permissão (ADR 0188: fornecedor usa `supplier.*`, os demais papéis `customer.*`), a mesma regra que o cadastro e a IA já seguiam. Regra única em `PessoaEscopo::temPermissaoNoPapel`.
- **Teste:** `tests/Feature/Cliente/ClienteSegurancaPermissoesTest.php` — `UC-CIDX-39 …`.
- **Status: 🧪** — passou na lane `PHP / Pest (Cliente · MySQL)` (run 47727230281, 10 de 10); ✅ quando o manifesto for regravado.

## UC-CIDX-40 · Excluir, restaurar e ativar/desativar respeitam o papel e o "só os próprios" `[T0]` `[must]`
- **Persona:** vendedor com permissão de remover ou editar, mas que vê só os próprios clientes; usuário de fornecedores.
- **Como usa:** Excluir, Restaurar (filtro Excluídos) e Ativar/Desativar na lista e na ficha.
- **Aceite:** Dado um vendedor que vê só os próprios · Quando exclui ou restaura o cliente de outro vendedor pelo número · Então recebe 403 e o cadastro não muda · E o próprio cliente ele exclui e restaura · E "Editar fornecedor" não desativa cliente, enquanto "Editar cliente" desativa.
- **Âncora de contrato:** UC-CIDX-16 (excluir e restaurar) e UC-CIDX-19 (só os próprios ao abrir pelo número), aplicados às três ações que só conferiam se o usuário tinha a permissão para algum papel.
- **Teste:** `tests/Feature/Cliente/ClienteSegurancaPermissoesTest.php` — `UC-CIDX-40 …`.
- **Status: 🧪** — passou na lane `PHP / Pest (Cliente · MySQL)` (run 47727230281, 10 de 10); ✅ quando o manifesto for regravado.

## UC-CIDX-41 · "Novo cliente" abre no último tipo de pessoa escolhido `[should]`
- **Persona:** Larissa (ROTA LIVRE, loja de roupas) — quase todo cliente dela é pessoa física.
- **Como usa:** "Novo cliente" na lista, que abre a gaveta na aba Identificação.
- **Aceite:** Dado que a pessoa escolheu "Pessoa física" num cadastro · Quando clica em "Novo cliente" de novo, no mesmo navegador · Então a gaveta abre em "Pessoa física" e o tipo PF é gravado no cadastro novo (como se ela tivesse clicado) · E com "Pessoa jurídica" lembrada a gaveta abre em PJ e nada é gravado · E um cadastro existente sem tipo não muda pela lembrança (segue PJ) · E sem escolha anterior vale o UC-CIDX-48 (abre em PF).
- **Âncora de contrato:** pedido [W] 2026-12-07 para a ROTA LIVRE; desvio consciente do protótipo `prototipo-ui/cowork/Wagner/cliente-drawer760.jsx`, que abre sempre em PJ (o padrão sem histórico continua o do protótipo). Cadastro novo = o que `POST /cliente/draft` cria (`ClienteAutosaveController::draft`: nome vazio, sem tipo). A lembrança é por navegador (`localStorage`, chave `oimpresso.cliente.ultimoTipo`), não por usuário no servidor.
- **Teste:** `tests/js/cliente-novo-ultimo-tipo.test.tsx` (Vitest, job Frontend) — `UC-CIDX-41 …`. Falha no código anterior (o cadastro novo abria em PJ mesmo com PF escolhido).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-CIDX-48 · Cliente novo sem escolha anterior abre em Pessoa física `[should]`
- **Persona:** balcão de gráfica ou de loja: quem compra sem empresa é pessoa física, com CPF.
- **Como usa:** "Novo cliente" na lista, num navegador que ainda não escolheu tipo de pessoa.
- **Aceite:** Dado um navegador sem escolha guardada · Quando a pessoa clica em "Novo cliente" · Então a gaveta abre em "Pessoa física" e o tipo PF é gravado no cadastro novo · E se o navegador bloquear o armazenamento local, também abre em PF, sem erro · E fornecedor novo sem escolha guardada segue abrindo em PJ · E um cadastro existente sem tipo continua PJ.
- **Âncora de contrato:** atrito T5 da medição por tarefa (`memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md` §10, 2026-12-14: "o cadastro novo abre em Pessoa jurídica — cliente de balcão exige trocar") e pedido [W] 2026-12-14 para consertar. Desvio consciente do protótipo `prototipo-ui/cowork/Wagner/cliente-drawer760.jsx`, que abre em PJ. A lembrança do UC-CIDX-41 continua valendo por cima deste padrão.
- **Teste:** `tests/js/cliente-novo-ultimo-tipo.test.tsx` (Vitest, job Frontend) — `UC-CIDX-48 …`. Com o padrão antigo (PJ) os dois casos `UC-CIDX-48` ficam vermelhos (medido local em 2026-12-14).
- **Status: ⬜** — contrato nasce neste PR; local 2026-12-14: 5/5 verdes.

## UC-CIDX-42 · "Novo fornecedor" cria fornecedor, que aparece na compra `[must]`
- **Persona:** Larissa (ROTA LIVRE) dando entrada numa nota de compra de fornecedor novo.
- **Como usa:** aba Fornecedores → "Novo fornecedor" → preenche a gaveta → vai à compra e busca o fornecedor.
- **Aceite:** Dado a aba Fornecedores ativa · Quando clica em "Novo fornecedor" · Então o rascunho vai a `POST /cliente/draft` com `type=supplier` (nasce `is_supplier=1`) · E aparece na busca de fornecedor da compra (`/purchases/get_suppliers`) · E as demais abas seguem criando `customer`.
- **Âncora de contrato:** relato da ROTA LIVRE em 2026-12-08 · a aba ativa chega do servidor como `supplier` (`ContactController::index`, prop `activeType`); a tela comparava com `'fornecedor'` e todo rascunho nascia cliente.
- **Teste:** `tests/js/cliente-novo-fornecedor.test.ts` (Vitest, job Frontend) e `tests/Feature/Cliente/ClienteFornecedorNaCompraTest.php` (lane `PHP / Pest (Cliente · MySQL)`) — `UC-CIDX-42 …`. O teste JS falha com a comparação antiga.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-CIDX-43 · Marcar "Fornecedor" em Papéis põe o contato na compra `[must]`
- **Persona:** quem corrige um cadastro que nasceu como cliente e é fornecedor.
- **Como usa:** gaveta → Classificação → Papéis → marca ou desmarca Fornecedor.
- **Aceite:** Dado um contato cliente · Quando marca Fornecedor · Então o `type` passa a `both` e o contato aparece na busca de fornecedor da compra · E só fornecedor grava `supplier`, só cliente grava `customer` · E desmarcar Fornecedor tira o contato da compra · E sem papel de cliente nem de fornecedor o `type` fica como estava.
- **Âncora de contrato:** ADR 0188 ("`type` permanece authoritative" para Compras/UPOS) · `Contact::scopeOnlySuppliers` lê `type` (supplier|both), a aba Fornecedores lê `is_supplier` — os dois precisam concordar.
- **Teste:** `tests/Feature/Cliente/ClienteFornecedorNaCompraTest.php` (lane `PHP / Pest (Cliente · MySQL)`) — `UC-CIDX-43 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-CIDX-44 · Todo caminho de cadastro grava o papel junto com o tipo `[must]`
- **Persona:** Larissa (ROTA LIVRE) cadastrando fornecedor pelo "+" da tela de compra, ou trocando o tipo na edição antiga.
- **Como usa:** cadastro rápido da compra ou da venda · edição antiga do contato · cadastros que chegam do WooCommerce ou da importação de vendas.
- **Aceite:** Dado um cadastro criado só com `type` (`supplier`, `customer` ou `both`) · Então nasce com o papel correspondente e aparece na aba certa · E trocar o `type` na edição antiga leva os papéis de cliente/fornecedor junto · E papéis gravados de propósito (rascunho, Papéis, app) não são sobrescritos · E `lead` não ganha papel.
- **Âncora de contrato:** ADR 0188 · a compra/venda lê `type` (`scopeOnlySuppliers`/`scopeOnlyCustomers`), as abas leem `is_customer`/`is_supplier` (`PessoaEscopo::papel`); `ContactUtil::createNewContact`/`updateContact` e os `Contact::create` diretos gravavam só `type`. A regra fica no modelo (`Contact::booted`).
- **Teste:** `tests/Feature/Cliente/ClientePapeisEmTodoCadastroTest.php` (lane `PHP / Pest (Cliente · MySQL)`) — `UC-CIDX-44 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-CIDX-45 · "Novo" das abas Funcionários, Representantes e Outros cria no papel da aba `[must]`
- **Persona:** quem cadastra funcionário, representante ou contato avulso pela aba correspondente.
- **Como usa:** aba Funcionários → "Novo funcionário" (idem Representantes e Outros) → preenche a gaveta.
- **Aceite:** Dado a aba Funcionários, Representantes ou Outros ativa · Quando clica em "Novo" · Então o rascunho nasce com o papel da aba e sem papel de cliente · E Clientes e Fornecedores seguem como em UC-CIDX-36/42.
- **Âncora de contrato:** antes o rascunho dessas abas nascia `is_customer=1` e caía na aba Clientes, fora da aba onde foi criado. `type` segue `customer` (UPOS não tem tipo para esses papéis).
- **Teste:** `tests/Feature/Cliente/ClientePapeisEmTodoCadastroTest.php` (lane `PHP / Pest (Cliente · MySQL)`) — `UC-CIDX-45 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-CIDX-46 · Cadastros antigos com tipo e papel em desacordo são alinhados `[must]`
- **Persona:** Larissa (ROTA LIVRE) com fornecedores e clientes cadastrados antes de 2026-12-08.
- **Como usa:** não usa a tela — `php artisan contatos:alinhar-papeis` (simulação) e depois `--aplicar`.
- **Aceite:** Dado um cadastro com `type` e papéis em desacordo · Quando o comando roda com `--aplicar` · Então cadastro sem papel ganha o papel do tipo · E fornecedor da compra nunca some da compra · E o `type` passa a refletir os papéis de cliente/fornecedor · E só funcionário/representante/outros e `lead` não são tocados · E sem `--aplicar` nada é gravado · E rodar de novo não muda nada · E `--desfazer` volta ao antes · E `--business-id` não mexe em outra empresa.
- **Âncora de contrato:** UC-CIDX-43/44 corrigem dali para frente; este alinha o que já estava gravado. Antes guardado em `storage/logs/alinhar-papeis-*.json` (só ids e flags).
- **Teste:** `tests/Feature/Cliente/AlinharPapeisContatosCommandTest.php` (lane `PHP / Pest (Cliente · MySQL)`) — `UC-CIDX-46 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-CIDX-47 · "Cobrança por" na aba Contato `[must]`
- **Persona:** atendente ou financeiro que registra como o cliente quer receber boleto, Pix e lembretes.
- **Como usa:** aba Contato da gaveta do cliente, logo depois de "Canal preferido".
- **Aceite:** Dado a aba aberta · Então "Cobrança por" é uma lista com "WhatsApp e e-mail", "Só WhatsApp" e "Só e-mail", e sem valor gravado mostra "WhatsApp e e-mail" · Quando escolho "Só WhatsApp" · Então grava `contacts.canal_cobranca = whatsapp` e a régua e o envio ao emitir mandam só pelo WhatsApp, com o e-mail de reserva se ele não sair · E "Só e-mail" não manda WhatsApp · E valor fora da lista volta 422 sem gravar · E **[T0]** usuário de outra empresa recebe 404 e nada é gravado. Separado do "Canal preferido", que é o contato em geral.
- **Âncora de contrato:** US-RB-059 · `Modules/Crm/Http/Controllers/ClienteAutosaveController.php` (`contato`) · `Modules/Financeiro/Services/CanaisDeCobranca.php` · protótipo `prototipo-ui/cowork/Wagner/cliente-drawer760.jsx` (`CdContato`).
- **Teste:** `tests/Feature/Cliente/ClienteCanalCobrancaTest.php` (lane `PHP / Pest (Cliente · MySQL)`) e `tests/js/cliente-contato-prototipo.test.tsx` — `UC-CIDX-47 …`.
- **Status: 🧪** — 4 casos verdes no CT 100 em 2026-12-11; mutação (tirar o campo da validação) derruba 3.

## UC-CIDX-52 · Ficha do cliente aberta ao lado da conversa `[should]`
- **Persona:** quem conversa com a Jana e pede para ver o cliente sem sair do chat.
- **Como usa:** a Jana (ou a pessoa) abre `/cliente/{id}?lado=1` no quadro ao lado da conversa, com a moldura sem menu.
- **Aceite:** Quando abro `/cliente/{id}?lado=1` a 576 px · Então a tela abre sem o menu lateral, sem rolagem horizontal e sem elemento vazando da largura · E com a listagem nova ligada o redirecionamento para `/cliente?contact_id=…` mantém `lado=1` e a gaveta abre dentro da largura · E com a listagem nova desligada a tela antiga também abre sem menu · E a página não tem erro de JavaScript nem violação de acessibilidade.
- **Âncora de contrato:** `app/Support/Shell/MolduraAoLado.php` (`seguirNoQuadro`) · `routes/web.php` (`/cliente/{id}`) · RUNBOOK-tela-unica §8.
- **Teste:** `tests/Browser/Cliente/ClienteAoLadoBrowserTest.php` (step advisory "E2E de render · cliente ao lado" em `visual-regression.yml`) — `UC-CIDX-52 …`. Até 2026-12-20 este caso usava o id `UC-CIDX-48`, o mesmo do "cliente novo abre em PF": um teste creditava o outro.
- **Status: ⬜** — medição na primeira rodada do CI.

## UC-CIDX-49 · Extrato da gaveta na forma do protótipo: resumo e lançamentos `[must]`
- **Persona:** quem atende o cliente e quer ver, sem sair da lista, quanto ele comprou, o que está em aberto e o que tem a favor.
- **Como usa:** gaveta do cliente → Operações → Extrato.
- **Aceite:** Dado um cliente com OS, vendas e saldo a favor · Quando abro Operações › Extrato · Então aparecem 4 números (OS no total · Em aberto · Atrasadas, em vermelho quando há atraso · Valor total) · E o botão "Abrir extrato completo" leva a `/contacts/ledger?contact_id=…`, onde ficam período, formato, PDF e envio por e-mail · E a linha Frescor · Saldo em aberto · Crédito a favor, com o bloco "Créditos a favor" só quando há crédito · E a lista dos lançamentos (vendas: nº, referência ou filial, situação, data, valor), com "Nenhum lançamento no extrato." quando não há, e o aviso "Mostrando os N mais recentes de M" quando a lista é parcial.
- **Âncora de contrato:** protótipo `prototipo-ui/cowork/Wagner/cliente-drawer760.jsx` (`CdOperacoes`, `sub === "ledger"`) · item G-17 de `memory/requisitos/Crm/cliente-index-visual-comparison.md` (decisão [F] 2026-12-16) · `ContactController::buildClienteIndexCustomers` (`valor_total` = soma das vendas sem rascunho nem cancelada — o recorte da aba Vendas — e sem bonificação, como o saldo em aberto; `credito_a_favor` = `contacts.balance` > 0) · lista por `/cliente/{id}/sales-json`. Diferença declarada: a coluna "item" mostra a referência da venda ou a filial, porque uma venda tem vários produtos. Antes, a sub-aba mostrava os filtros do `_show/LedgerTab` sem dados e um carregando que não terminava.
- **Teste:** `tests/js/cliente-extrato-resumo-gaveta.test.tsx` (Vitest, job Frontend) e `tests/Feature/Cliente/ClienteExtratoResumoValoresTest.php` (Pest, lane `PHP / Pest (Cliente · MySQL)`, os números do servidor) — `UC-CIDX-49 …`.
- **Status: 🧪** — Vitest verde local; o Pest roda na lane MySQL do CI (nunca local).

## UC-CIDX-50 · Vendas na gaveta: consulta completa com o visual do protótipo `[should]`
- **Persona:** quem atende o cliente e consulta as vendas dele pela gaveta (inclusive o que ainda está pendente).
- **Como usa:** gaveta do cliente → Operações → Vendas.
- **Aceite:** Dado um cliente com vendas paga, em aberto e parcial · Quando abro Operações › Vendas · Então a situação aparece em pílula sem borda com a palavra do protótipo (paga · em aberto · parcial · vencida — a mesma do Extrato), o nº da fatura em fonte mono e a tabela sem moldura, com o cabeçalho pequeno do protótipo · E a consulta completa continua: filtros (período, situação, busca), colunas Pago e Pendente, totais e paginação · E sem venda aparece "Nenhuma venda registrada." na caixa tracejada (com filtro ativo: "Nenhuma venda com esses filtros.").
- **Âncora de contrato:** protótipo `prototipo-ui/cowork/Wagner/cliente-drawer760.jsx` (`CdOperacoes`, `sub === "sales"`; estilos `.cd-table`, `.cd-st`, `.cd-empty` em `cliente-drawer760.css`) · item G-18 de `memory/requisitos/Crm/cliente-index-visual-comparison.md` — decisão [F] 2026-12-16: **manter a consulta, ajustar só o visual**. Diferença declarada: o protótipo desenha só Nº · Item · Status · Valor, sem filtros, totais nem paginação; esses ficam. O `_show/SalesTab` também serve a ficha antiga (Show, `deprecated`), que ganha o mesmo visual.
- **Teste:** `tests/js/cliente-vendas-visual-prototipo.test.tsx` (Vitest, job Frontend) — `UC-CIDX-50 …`. Mordida: com o `SalesTab` anterior, os 2 casos falham.
- **Status: 🧪** — verde local (Vitest); o job Frontend do `ci.yml` não grava no manifesto.

## UC-CIDX-51 · Assinaturas na gaveta mostram a mensalidade da Cobrança Recorrente `[must]`
- **Persona:** a Eliana [E], que cobra a mensalidade dos clientes pela Recorrência com NFS-e e precisa ver, na ficha do cliente, se a mensalidade está paga e se a nota saiu.
- **Como usa:** gaveta do cliente → Operações → Assinaturas.
- **Aceite:** Dado um cliente com assinatura na Cobrança Recorrente · Quando abro Operações › Assinaturas · Então aparece um cartão por assinatura com o plano (ou "Valor negociado"), valor, ciclo, próxima cobrança, situação e a nota que vale (a da assinatura, senão a do plano) e o link "abrir" para a Recorrência · E as últimas 6 faturas com a situação (paga · em aberto · vencida · cancelada) e a NFS-e de cada uma (emitida com link para a nota · pendente quando a fatura está paga com NFS-e e a nota não saiu · erro) · E a recorrência antiga do UltimatePOS continua abaixo, rotulada "Vendas recorrentes (modelo antigo)" · E sem o pacote `recurringbilling_module` ou sem `recurringbilling.access` o bloco da Recorrência não aparece · E a empresa 99 recebe 404 no contato da 98, e linha da 99 apontando para o contato ou a fatura da 98 não entra.
- **Âncora de contrato:** protótipo `prototipo-ui/cowork/Wagner/cliente-drawer760.jsx` (`sub === "subscriptions"`, bloco `cd-assin`) · item G-24 de `memory/requisitos/Crm/cliente-index-visual-comparison.md` · `GET /cliente/{id}/mensalidades-json` (`ContactController::mensalidadesJson` → `Modules/RecurringBilling/Services/AssinaturasDoContato`). A nota que vale segue o contrato `metadata.nota.tipo` do #12785.
- **Teste:** `tests/Feature/Cliente/ClienteMensalidadesRecorrenciaTest.php` (Pest, lane `PHP / Pest (Cliente · MySQL)`, tenant 98 × 99) e `tests/js/cliente-mensalidades-recorrencia.test.tsx` (Vitest, job Frontend) — `UC-CIDX-51 …`.
- **Status: 🧪** — Pest no CT 100 e Vitest verdes; ✅ com o manifesto regravado.

## UC-CIDX-53 · Lista, filtros e busca rápida acessíveis, sem número inventado na gaveta `[must]`
- **Persona:** quem atende no balcão (monitor de 1280 px) ou no escritório (1440 px), inclusive com leitor de tela ou só no teclado.
- **Como usa:** abre `/cliente`, abre os filtros, aperta ⌘K/Ctrl+K e anda pelos resultados com as setas; abre a gaveta de um cliente.
- **Aceite:** Dado a lista com clientes · Então ela passa no axe sem violação (cabeçalhos das colunas ★ e ⋮ com nome para leitor de tela; o cabeçalho da página não se declara `banner` dentro do conteúdo) · Quando abro cada filtro · Então a lista de opções tem o nome do filtro, o de várias escolhas (Tags) se anuncia como tal e o "Limpar" fica fora da lista · Quando aperto ⌘K · Então o campo é uma caixa de combinação ligada à lista "Resultados da busca rápida", as setas mudam a opção ativa (`aria-activedescendant` + `aria-selected`) e o axe passa · E a situação de cada cliente usa as cores do DS (`info`/`muted`) e o avatar é o da lista · E a 1280 e a 1440 px não há rolagem lateral nem violação axe crítica ou séria · E o rodapé da gaveta não mostra "1 pendência" fixo para todo cliente.
- **Âncora de contrato:** WAI-ARIA APG (combobox com listbox) · charter `Index.charter.md` (Viewport 1280, atalhos KB-9.75 Slice A) · protótipo `prototipo-ui/cowork/Wagner/clientes-page.jsx` (avatar) e `cliente-drawer760.jsx` (`.cd-foot-pend`: o protótipo traz a contagem de pendências com dado fictício; a produção não tinha cálculo e mostrava o texto fixo, que sai até a contagem real existir — decisão [W] do que conta como pendência).
- **Teste:** `tests/js/cliente-index-a11y-forma.test.tsx` (Vitest, job Frontend; os 5 casos falhavam antes do conserto, medido local em 2026-12-20) e `tests/Browser/Cliente/ClienteIndexBrowserTest.php` (Pest Browser, step advisory "E2E de render · lista de clientes" em `visual-regression.yml`, tenant 98, todas as chaves desligadas) — `UC-CIDX-53 …`.
- **Status: 🧪** — Vitest 5/5 verde local; o Pest Browser roda só no CI (nunca local).

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG] Clicar num KPI aplica o filtro correspondente (toggle 2x desativa)** — exige spec e2e do `KpiStripClickable`.
- **[BACKLOG] Abrir o drawer 760 ao clicar na linha + autosave on blur** — spec Playwright (o cadastro em si é coberto por Edit.casos UC-CEDI-04).
- **[BACKLOG] 6 dropdowns de filtro (Tipo/Status/UF/Tags/Sem compra/Saldo) filtram** — e2e.
- ~~**[BACKLOG] A LISTAGEM não devolve cliente de outro tenant**~~ — virou **UC-CIDX-27** (2026-11-26), com teste próprio da lista, dos KPIs e dos contadores das abas.

**Casos pedidos em 2026-10-23 — saldo a favor e limite de crédito**

- **[BACKLOG] Saldo a favor do cliente no drawer** `[V0]` — o cliente pode ter dinheiro a favor, vindo
  de devolução, troca, pagamento a mais ou adiantamento. Aceite: Dado um cliente com 120,00 a favor
  (80,00 de uma devolução e 40,00 de pagamento a mais), Quando abro o drawer, Então o resumo financeiro
  mostra "Crédito a favor 120,00" e a lista de onde veio cada parte, com a data. Cliente sem saldo a
  favor não mostra o bloco. Fonte: protótipo `cliente-drawer760.jsx` ("Créditos a favor — abatidos na
  próxima venda; o vendedor pode recusar"); o adiantamento lançado no cliente já existe.
  - Pedido: P-015
  - Âncora: Protótipo `cliente-drawer760.jsx`
  - Fazer: Somar o saldo a favor só da empresa e listar a origem de cada parte.
  - Hoje: part | Em parte | O protótipo já desenha; a tela não mostra
  - Comunicação visual: gray | Pouco | veio do vestuário
  - Clientes: NewPrint
  - Etiquetas: valor, part
- **[BACKLOG] Limite de crédito: quanto o cliente ainda pode gastar** `[V0]` — o limite é o quanto o
  cliente pode comprar a prazo. Aceite: Dado um cliente com limite de 2.000,00 e 1.500,00 em aberto,
  Quando abro o drawer, Então a aba Comercial mostra "Limite 2.000,00 · em aberto 1.500,00 · disponível
  500,00"; com o em aberto acima do limite, o disponível fica 0,00 e aparece "acima do limite". Cliente
  sem limite mostra "sem limite". Fonte: US-CRM-081; o campo já existe na aba Comercial
  (`limite_credito`) e o limite padrão em Configurações › Empresa.
  - Pedido: P-016
  - Âncora: US-CRM-081
  - Fazer: Calcular o em aberto e o disponível; mostrar ao lado do campo de limite.
  - Hoje: part | Em parte | O campo do limite existe na aba Comercial
  - Comunicação visual: part | Cliente empresa | venda a prazo
  - Clientes: Madereira Spilere
  - Etiquetas: valor, part, cv
- **[BACKLOG] Condição de pagamento do cliente: sinal e prazo** `[V0]` — Aceite: Dado a empresa com
  sinal mínimo de 30%, Quando defino para o cliente sinal de 50% e prazo de 28 dias na aba Comercial,
  Então as vendas dele vêm com essa condição, e o vendedor pode trocar na venda; cliente sem condição
  própria usa a da empresa. Fonte: DecoNetwork (condições por cliente e por empresa cliente);
  UC-FLX-28.
  - Pedido: P-025
  - Âncora: `UC-FLX-28` · DecoNetwork
  - Fazer: Campos de sinal e prazo na aba Comercial, com a condição da empresa como padrão.
  - Hoje: part | Em parte | Sinal e prazo por cliente na aba Comercial; o sinal do cliente vale no Liberar da OS (UC-CIDX-09..11, 2026-10-29). Falta a venda mostrar e deixar trocar o sinal (P-026). No Sabor Brasil (Delphi, 2026-10-29) nenhum cliente usa sinal: as 14 condições têm `PERC_ENTRADA` vazio e "SINAL + 1" tem 0 clientes; 81 clientes têm prazo próprio (6 condições, 5 a 45 dias, 1 parcela)
  - Comunicação visual: ok | Sim | cliente fixo com sinal diferente
  - Clientes: NewPrint, Sabor Brasil, ArtLaser
  - Etiquetas: valor, part, cv, decisao
- **[BACKLOG] "Faltam dados para nota" no cliente** — Aceite: Dado um cliente sem CPF ou CNPJ, sem
  endereço com município ou sem a indicação de contribuinte do ICMS, Então a lista e o drawer mostram
  "Faltam dados para nota" e quais; com os dados completos, o aviso some. Fonte: grupo do destinatário
  da NF-e.
  - Pedido: P-049
  - Âncora: Grupo do destinatário da nf-e
  - Fazer: Selo na lista e no drawer do cliente.
  - Hoje: miss | Não tem | 
  - Comunicação visual: part | Cliente empresa | nota para empresa
  - Clientes: Techpress, PraMoto
  - Etiquetas: miss, cv
- **[BACKLOG] Ficha do cliente com OS, devoluções, vendas e orçamentos, cada um com o total**
  (pedido de 2026-10-23) — Aceite: Dado um cliente com 4 vendas, 2 orçamentos, 1 OS e 1 devolução,
  Quando abro a ficha dele, Então vejo uma lista por tipo, cada uma com a quantidade e o valor total
  (vendas, orçamentos, OS e devoluções separados), e cada linha abre o documento. Tipo sem registro
  mostra zero. Hoje a aba Operações tem Extrato, Vendas, Pagamentos, Documentos, Pessoas,
  Assinaturas, Pontos e Auditoria; não há OS, orçamentos nem devoluções separados, nem total por tipo.
  O protótipo `cliente-drawer760.jsx` traz os totais "OS no total" e "Valor total".
  - Pedido: P-064
  - Âncora: Aba Operações (`OssTab`) · protótipo `cliente-drawer760.jsx`
  - Fazer: Separar OS, orçamentos e devoluções na aba Operações e somar cada tipo.
  - Hoje: part | Em parte | Operações tem Extrato, Vendas e Pagamentos; sem OS, orçamentos, devoluções nem total por tipo
  - Comunicação visual: ok | Sim | histórico do cliente recorrente
  - Etiquetas: part, cv, decisao
- **[BACKLOG] Campos obrigatórios no cadastro para a cobrança** (pedido de 2026-10-23) — Aceite: Dado a
  empresa que define quais dados do cliente são obrigatórios para cobrar (por exemplo CPF ou CNPJ,
  endereço completo e e-mail de cobrança), Quando gero um boleto ou uma cobrança para um cliente sem um
  deles, Então a cobrança não sai e a tela lista o que falta, com link para o cadastro; ao salvar o
  cadastro, a tela avisa os campos de cobrança vazios. Hoje o cadastro não tem essa regra; o caso
  "Faltam dados para nota" acima trata só da nota fiscal.
  - Pedido: P-085
  - Âncora: `Cliente/Index.casos.md`
  - Fazer: Lista de campos obrigatórios para cobrança por empresa, conferida ao gerar a cobrança e ao salvar o cliente.
  - Hoje: miss | Não tem | O cadastro não tem essa regra
  - Comunicação visual: part | Cliente empresa | cobrança por boleto
  - Clientes: Zoom
  - Etiquetas: miss, cv
- **[BACKLOG] Desconto para boleto pago antes do vencimento** (pedido de 2026-10-23) `[V0]` — Aceite:
  Dado um cliente com 2% de desconto para pagamento até 5 dias antes do vencimento, Quando o boleto dele
  é gerado, Então o boleto já sai com o desconto e a data limite, e o título recebe o desconto só se o
  pagamento chegar dentro do prazo; cliente sem desconto não muda. Hoje o cadastro não tem o campo e os
  boletos saem sem desconto. Mexe em valor: Regra Mestre.
  - Pedido: P-086
  - Âncora: `Cliente/Index.casos.md`
  - Fazer: Campo de desconto e prazo no cadastro do cliente, levado ao boleto e à baixa do título.
  - Hoje: part | Em parte | Campo na aba Comercial; o boleto (BB por CNAB e Inter) leva o desconto e a baixa só o aceita até o vencimento (#10166). No `main` de 2026-10-29 a lane PaymentGateway (run 40956162015) passou 6 dos 7 casos do `DescontoPontualidadeBoletoTest`; o UC-DESC-02 (BB por CNAB) cai com `CredentialMisconfiguredException`. No Delphi, 52 clientes do Sabor Brasil têm o desconto (3%, 5% ou 7%)
  - Comunicação visual: part | Cliente empresa | cliente a prazo com boleto
  - Clientes: Sabor Brasil
  - Etiquetas: valor, miss, cv, decisao

## Rastreabilidade (UC → CU do SDD → US do SPEC)

| UC | CU (SDD §6) | US (SPEC) |
|---|---|---|
| UC-CIDX-01 | CU-CLI-05 | — |
| UC-CIDX-02 | CU-CLI-06 | — |
| UC-CIDX-03 | CU-CLI-06 | — |
| UC-CIDX-04 | CU-CLI-07 · CU-CLI-11 | — |
| UC-CIDX-05 | — (protótipo + [W] 2026-10-14) | — |
| UC-CIDX-06 | — (pedido P-087, Sabor Brasil) | — |
| UC-CIDX-07 | — (pedido P-087) | — |
| UC-CIDX-08 | — (pedido P-087 · ADR 0093) | — |
| UC-CIDX-09 | — (pedido P-025 · UC-FLX-28) | US-PCP-025 |
| UC-CIDX-10 | — (pedido P-025) | — |
| UC-CIDX-11 | — (pedido P-025 · ADR 0093) | — |

> Coluna US vazia de propósito: a US-CRM-071 (KB-9.75 Slice A no Index) declara `ClienteIndexDrawer760CharterTest` como `**Testado em:**`, não estes 4. Vínculo por tema não conta.

## Como rodar a suíte
1. **Pest:** `docker exec oimpresso-staging php artisan test --filter="ClienteTypeOtherRouteTest|ClientePaginacaoServerSideTest|ClienteSortServerSideTest|ClienteKpisServerSideTest"` no CT100.
2. **Manifesto:** `npm run casos:results` → 🧪 vira ✅.
3. **Cadência:** rodar ao fim de toda mexida em `Index.tsx` ou nos builders do `ContactController` (kpis/customers/sort).

## UC-CIDX-54 · Abrir um cliente pelo link abre a ficha dele `[T0]` `[must]`
- **Persona:** quem recebe o link de um cliente ou clica nele em outra tela (a conversa da Jana, por exemplo).
- **Como usa:** abre `/cliente/{id}`, que redireciona para `/cliente?contact_id={id}&tab=…`.
- **Aceite:** Dado um cliente que não está na página atual da lista · Quando abro o link dele · Então a gaveta abre com a ficha dele, na aba pedida · E fechada, não reabre quando a lista recarrega · E contato de outra empresa, de papel que não posso ver ou de colega (quando só vejo os meus) não vem.
- **Âncora de contrato:** charter `drawer_pattern.trigger` ("deeplink /cliente/{id} → /cliente?contact_id={id}&tab=identificacao") · `routes/web.php` (`/cliente/{id}`) · `PessoaEscopo` (UC-CIDX-39 e "só os próprios").
- **Teste:** `tests/js/cliente-abre-pelo-link.test.tsx` (Vitest, job Frontend) e `tests/Feature/Cliente/ClienteAbrePeloLinkTest.php` (lane `PHP / Pest (Cliente · MySQL)`) — `UC-CIDX-54 …`.
- **Status: 🧪** — roda na CI.

## UC-CIDX-56 · Depois de salvar na gaveta, a lista mostra o que foi gravado `[must]`
- **Persona:** quem cadastra no balcão e procura o cliente na lista logo depois.
- **Aceite:** Dado um cadastro novo ou uma ficha aberta · Quando gravo um campo e fecho a gaveta · Então a lista e as contagens recarregam uma vez, sem recarregar a página · E o campo que ainda estava gravando no clique em "Salvar" também aparece · E sem nada gravado, fechar não recarrega.
- **Teste:** `tests/js/cliente-lista-apos-salvar.test.tsx` (Vitest, job Frontend) — `UC-CIDX-56 …`.
- **Regressão que defende:** a linha do cliente novo ficava "Sem nome" até recarregar a página.
- **Status: 🧪** — roda na CI.

## UC-CIDX-57 · O botão da nota recusada abre no campo que falta `[must]`
- **Persona:** quem pediu a NF-e e leu "Falta o bairro no cadastro do cliente".
- **Aceite:** Dado a recusa por rua, número, bairro, cidade, estado ou CEP · Quando toco em "Abrir o cadastro do cliente" · Então a gaveta abre na aba Endereço, já editando, com o campo que falta em foco · E faltando mais de um, o foco vai ao primeiro · E sem o campo no link, a aba abre como antes · E no celular a gaveta ocupa a tela, sem passar dela (antes, com 760px fixos, a metade esquerda de toda ficha ficava fora da vista).
- **Teste:** `tests/Feature/Cliente/BairroDoClienteTest.php`, `tests/js/cliente-bairro-e-campo-que-falta.test.tsx` — `UC-CIDX-57` — e `EnderecoDoClienteTest` (o endereço do botão).
- **Regressão que defende:** o botão abria na Identificação, onde não há endereço.
- **Status: ⬜** — teste novo; vira 🧪 com o run verde das lanes.

## UC-CIDX-55 · Tamanhos que a cliente veste
- **Persona:** vendedora de loja de roupa
- **Aceite:** Dado a ficha de uma pessoa física · Quando preenche blusa, calça ou calçado · Então grava só o campo que mudou, ao sair dele; vazio, o bloco fica fechado; empresa não tem o bloco
- **Teste:** `tests/js/cliente-tamanhos.test.tsx` · `tests/Feature/Domain/Loja/TamanhosDaClienteTest.php`
- **Regressão que defende:** tamanho digitado que some ao reabrir a ficha
- **Status: ⬜** (contrato nasce neste PR)

## UC-DPESL-01 · Consentimento e pedido de apagar os dados
- **Persona:** gerente
- **Aceite:** Dado a chave `dados_do_cliente` · Quando abre Operações › Auditoria na gaveta · Então registra o que o cliente aceita receber; apagar só libera escrevendo APAGAR, e com conta em aberto a tela diz o motivo; desligada, nada aparece
- **Teste:** `tests/js/loja-atacado-e-clientes.test.tsx` (servidor: UC-VLOJ-379 a 382)
- **Regressão que defende:** apagar com um clique o que não tem volta
- **Status: ⬜** (contrato nasce neste PR)

## UC-DPESL-02 · O que o pedido não alcança
- **Persona:** gerente
- **Aceite:** Dado um cliente sem CPF no cadastro · Quando abre o pedido de apagar, e depois de apagar · Então lê que as conversas com a Jana não foram verificadas
- **Teste:** `tests/js/loja-atacado-e-clientes.test.tsx`
- **Regressão que defende:** dizer ao cliente que tudo foi apagado sem ter procurado
- **Status: ⬜** (contrato nasce neste PR)

## UC-DPESL-03 · A pessoa pede uma cópia dos dados dela
- **Persona:** gerente
- **Aceite:** Dado a chave `dados_do_cliente` e a permissão de alterar a ficha · Quando toca em "Baixar dados a pedido" · Então recebe um zip com uma planilha por assunto (cadastro, endereços, vendas, itens, pagamentos, contas, conversas, agendamentos, ordens de serviço, veículos, ligações, mensalidades, clínica e associação), só desta pessoa e só os assuntos que quem gera abre no sistema, com o que ficou de fora (e o que é do advogado e do prontuário) dito no LEIA-ME, sem anotação interna, e o pedido fica registrado
- **Teste:** `tests/Feature/Domain/Loja/DadosDoClienteTest.php` · `tests/Feature/Domain/Loja/PessoasNosModulosTest.php` · `tests/js/loja-atacado-e-clientes.test.tsx`
- **Regressão que defende:** entregar dado de outra pessoa junto, menos do que a empresa guarda sem avisar, ou um assunto que quem gera não abre
- **Status: ⬜** (contrato nasce neste PR)

## UC-JUROF-01 · A janela mostra a conta e envia uma vez
- **Persona:** operadora do caixa
- **Aceite:** Dado uma dívida em atraso · Quando abre a janela · Então vê principal, multa e juros, o valor proposto é o total, e o botão trava no envio
- **Teste:** `tests/js/loja-juros-na-ficha.test.tsx`
- **Regressão que defende:** receber 100,00 numa dívida de 112,67
- **Status: ⬜** (contrato nasce neste PR)

## UC-JUROF-02 · Dispensar e recusa
- **Persona:** gerente
- **Aceite:** Dado a permissão · Quando dispensa · Então o valor vira o principal; se o servidor recusa, o motivo aparece
- **Teste:** `tests/js/loja-juros-na-ficha.test.tsx`
- **Regressão que defende:** recusa sem explicação
- **Status: ⬜** (contrato nasce neste PR)

## UC-CIDX-56 · Marcar o que o cliente aceita receber `[must]`

"Campanhas e avisos", na aba Contato, mostra e grava se o cliente aceita WhatsApp, SMS e e-mail. Sem valor, vale tudo. A campanha deixa de fora quem disse não.

- **Teste:** `tests/js/cliente-contato-prototipo.test.tsx` — `UC-CIDX-56 · "Campanhas e avisos" mostra o que o cliente aceita receber`; gravação em `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-CRMCAM-13`.

Status: 🧪 — verde em 2026-12-24.

## Trilha do tempo
- 2026-12-25 · [W+C] Revalidado (G-6): junção com a loja de roupa; **UC-CIDX-56** fica com o que o cliente aceita receber. `Index.tsx` igual ao do main. Testes de tela da lista do CI verdes (1.353). `last_run` 2026-12-24 → 2026-12-25.
- 2026-12-24 · [CC] +UC-JUROF-01 e 02: receber a dívida numa janela da ficha, com multa e juros quando a chave está ligada.
- 2026-12-24 · [W+C] **UC-DPESL-02**: a ficha avisa o que o pedido de apagar não alcança quando falta o CPF.
- 2026-12-25 · [W+C] **UC-CIDX-56**: a lista recarrega ao fechar a gaveta quando algo foi gravado; achado na volta da demonstração. `Index.tsx` só ganhou o aviso de gravação; filtros, abas e gravação não mudam.
- 2026-12-24 · [W+C] **UC-DPESL-01**: consentimento e pedido de apagar os dados na aba Auditoria da gaveta (`_show/DadosPessoaisDoCliente`), só com a chave `dados_do_cliente`. `Index.tsx` não muda.
- 2026-12-24 · [W+C] **UC-CIDX-55**: tamanhos de blusa, calça e calçado na aba Identificação (`_drawer/TamanhosDaCliente.tsx`), só pessoa física e opcionais. `Index.tsx` só ganhou os três campos no tipo; lista, filtros e gravação dos outros campos não mudam. `last_run` 2026-12-23 → 2026-12-24.
- 2026-12-23 · [W+C] **UC-CIDX-54**: o link do cliente abre a gaveta. O redirecionamento já existia, mas a tela não lia o `contact_id`; achado no diagnóstico do teste "cliente ao lado" (UC-CIDX-52).
- 2026-12-20 · [C] screen-qa da lista: **UC-CIDX-53** (axe na lista, nos filtros e na busca rápida; tokens do DS na situação; rodapé da gaveta sem o "1 pendência" fixo) e o id duplicado `UC-CIDX-48` do "cliente ao lado" vira **UC-CIDX-52**. `last_run` 2026-12-16 → 2026-12-20: mudou ARIA, cor e o rodapé da gaveta em `Index.tsx`; nenhuma rota, prop, filtro nem gravação mudou. Saíram também 4 componentes mortos (`KpiCard`, `SheetKpi`, `DrawerTabPlaceholder`, avatar cinza) e as 3 cores oklch sem uso.
- 2026-12-18 · [W+C] **UC-CIDX-51** (G-24): a aba Assinaturas da gaveta mostra a mensalidade da Cobrança Recorrente (assinatura, faturas e NFS-e) acima da recorrência antiga, que fica rotulada. Não mexe em `Index.tsx`; `last_run` não muda.
- 2026-12-16 · [F+C] **UC-CIDX-50** (G-18): Vendas na gaveta mantém a consulta completa e ganha o visual do protótipo (pílula de situação, tabela sem moldura, vazio tracejado). Decisão [F]: não trocar pela tabela simples.
- 2026-12-16 · [F+C] **UC-CIDX-49** (G-17): o Extrato da gaveta passa à forma do protótipo — resumo com 4 números, "Abrir extrato completo", frescor, saldo e crédito, lista de lançamentos. O envio por e-mail (**UC-CIDX-12**) vai para a página cheia do extrato com o mesmo modal. `last_run` 2026-12-14 → 2026-12-16: o `Index.tsx` passa os números do resumo para a aba Operações; os outros UC não citam o Extrato.
- 2026-12-11 · [W+C] **UC-CIDX-47**: "Cobrança por" na aba Contato grava `contacts.canal_cobranca` (US-RB-059); a ordem do UC-CIDX-31 ganha o campo depois de "Canal preferido".
- 2026-12-08 · [W+C] **UC-CIDX-46**: comando `contatos:alinhar-papeis` alinha `type` e papéis dos cadastros já gravados (simulação por padrão, `--aplicar`, `--desfazer`).
- 2026-12-08 · [W+C] **UC-CIDX-44** e **UC-CIDX-45** (varredura de todos os cadastros após o relato da ROTA LIVRE): o modelo `Contact` grava o papel junto com o `type` em qualquer criação e acompanha a troca de tipo; os botões "Novo" de Funcionários, Representantes e Outros mandam `papel` ao `POST /cliente/draft`.
- 2026-12-08 · [W+C] **UC-CIDX-42** e **UC-CIDX-43** (relato ROTA LIVRE: fornecedor cadastrado não aparecia na compra nem na aba Fornecedores): "Novo fornecedor" passa a mandar `type=supplier` (`Index.tsx` + `_drawer/tipo-do-rascunho.ts`), e Papéis mantém o `type` de acordo com cliente/fornecedor (`ClienteAutosaveController::papeis`).
- 2026-12-07 · [W+C] **UC-CIDX-41**: "Novo cliente" abre no último tipo (PF/PJ) escolhido neste navegador; sem histórico segue PJ. Muda só `_drawer/IdentificacaoTab.tsx` (+ `_drawer/tipo-lembrado.ts`); `Index.tsx` não muda.
- 2026-12-07 · [W+C] Status reconciliado com o manifesto de 2026-12-06: 21 casos viram ✅ (estavam ⬜ "veredito pendente"); os 10 cobertos só por Vitest ficam 🧪, e os 8 arquivos de teste da gaveta que não rodavam em lane nenhuma passam a rodar no job Frontend do `ci.yml`.
- 2026-12-06 · [W+C] Auditoria de segurança da lista e da ficha: **UC-CIDX-37** (exportar respeita "só os próprios"), **UC-CIDX-38** (anexo só documento e imagem), **UC-CIDX-39** (permissão de fornecedor não abre cliente) e **UC-CIDX-40** (excluir, restaurar e ativar/desativar respeitam papel e "só os próprios"). Backend: `ContactController`, `PessoaEscopo` e as travas de Auditoria e Veículos do Crm; `Index.tsx` não muda.
- 2026-12-04 · [C] Folga de 14px entre a barra de filtros e a tabela, e destaque roxo do cartão de endereço da nota fiscal (UC-CIDX-29 ganha o assert). Só forma; `last_run` 2026-12-02 → 2026-12-04.
- 2026-11-21 · [F+C] **UC-CIDX-24**: "Mapa de clientes" no Mais ações e "Ativar/Desativar cadastro" no ⋮ da linha (protótipo); Grupos e Mapa só com `customer.view`, Ativar/Desativar só com `customer.update`/`supplier.update` (flags `permissions.view_all` e `permissions.update`).
- 2026-11-21 · [F+C] Barra de filtros no desenho do protótipo: busca primeiro com a dica de atalho, filtro Grupo (filtra a página, como os demais) e contador pelo total do servidor (antes "50 registros", o tamanho da página). Só a barra mudou; nenhum UC reexecutado. `last_run` já em 2026-11-21 (onda 1).
- 2026-11-16 · [F+C] **UC-CIDX-17**: anexos (listar/enviar/apagar) e extrato por e-mail passam a exigir permissão de ver clientes; ativar/desativar recebe o estado confirmado por POST (o GET do Blade segue invertendo) e id de outra empresa dá 404 em vez de 500. Não mexe em `Index.tsx`.
- 2026-11-16 · [F+C] **UC-CIDX-16**: filtro Status › Excluídos (servidor, `onlyTrashed`) e Restaurar (`POST /contacts/{id}/restore`, mesma permissão de excluir). Charter v11. `last_run` 2026-10-29 → 2026-11-16 (G-6).
- 2026-11-16 · [F+C] **UC-CIDX-15**: excluir exige "Remover cliente" no servidor, recusa cadastro com qualquer registro de negócio (não só lançamentos) e o cliente padrão com mensagem; a ficha completa mostra a recusa. Charter v10. Não mexe em `Index.tsx`.
- 2026-11-12 · [F+C] **UC-CIDX-12..14**: na gaveta (aba Operações, componentes `_show/*`), o envio do extrato por e-mail manda os campos que o servidor lê e usa o modelo da empresa; desconto e anotação mostram a recusa do servidor; a anotação não se duplica mais a cada salvamento. Não mexe em `Index.tsx`.
- 2026-10-29 · [W+C] **UC-CIDX-09..11** (P-025): sinal mínimo por cliente (`contacts.sinal_minimo_pct`), campo na aba Comercial, lido por `SinalDaOrdem::minimo` no Liberar da OS. O prazo do cliente já existia (`pay_term_number`).
- 2026-10-29 · [W+C] **UC-CIDX-06..08** (P-087): tabela de preço no próprio cliente (`contacts.selling_price_group_id`), que vale no lugar da do grupo na busca de cliente da venda. Comportamento novo na aba Comercial (campo "Tabela própria do cliente"); `last_run` sobe por isso.
- 2026-10-23 · [M+C] Backlog de saldo a favor e limite de crédito no drawer, sem id.
- 2026-10-23 · [M+C] Backlog: condição de pagamento do cliente (sinal e prazo), da comparação com concorrentes (DecoNetwork), sem id.
- 2026-10-23 · [M+C] Backlog: aviso de dados faltando para a nota, sem id.
- 2026-10-14 · [CL] thread cliente/02 — a tabela segue o protótipo: a foto entra na célula Cliente (sai a coluna própria) e nasce a coluna "Última OS" (UC-CIDX-05). Desta vez **é comportamento**: o `last_run` sobe por mudança real da tela. Os UCs 01–04 (rota/query) não mudam.
- 2026-07-27 · [CC] chip S-Cliente do passo 5 (agent `sdd-from-source`). **Nenhum UC reescrito** — os 4 seguem como estavam (o módulo já tinha contrato). Duas correções factuais no cabeçalho: (a) "lane ativa" era falso (não havia lane de PR pro Cliente; `ci-sqlite-pest.list` = 0 entradas), (b) a força do veredito agora está declarada (**advisory**, lida do `required-checks-baseline.json`, não deduzida). **+1 `[BACKLOG]`**: cross-tenant da listagem, a lacuna Tier 0 que sobra (US-CRM-080). Refs: [SDD Cliente](../../../../memory/requisitos/Cliente/SDD-cadastro-cliente-v1.0.md) §5.4.2/§8 · [ADR 0351](../../../../memory/decisions/0351-sdd-from-source.md).
- 2026-07-15 · [CC] revalidação (mudança cosmética DS) — troca de contorno/divisórias hardcoded (`oklch(0.93/0.9 0.004 90)`) por `var(--border)` dark-aware no header + KPI cards. Puramente visual (token de borda); NÃO altera rota/query/KPI backend — os 4 UCs (type=other, paginação, sort, KPIs) seguem válidos, status 🧪 mantidos. `last_run` bumpado (G-6). PR #4285.
- 2026-07-08 · [CC] criado — Fase 2 (lanes Cliente), tela principal. 4 UCs ancorados em `ClienteTypeOtherRouteTest` / `ClientePaginacaoServerSideTest` / `ClienteSortServerSideTest` / `ClienteKpisServerSideTest`. Refs: [ADR 0264](../../../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md) G-1/G-2 · [ADR 0246](../../../../memory/decisions/0246-tipo-outros-default-migracoes-legacy.md) · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
