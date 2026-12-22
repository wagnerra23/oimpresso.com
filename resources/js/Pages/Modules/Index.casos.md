---
id: resources-js-pages-modules-index-casos
casos: Gerenciador de Módulos · /modulos
irmaos: Index.charter.md (lei) · Index.tsx (código)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: o comportamento é durável — quem-pode, o que a linha afirma e o que a ação preserva não mudam quando a tela ganhar coluna nova.
owner: wagner
last_run: "2026-12-22"
---

> ℹ️ **`last_run` 2026-09-11 → 2026-10-13 (G-6).** O [#9270](https://github.com/wagnerra23/oimpresso.com/pull/9270) mudou só o padding do campo de busca
> (`pl-9 pr-9` → `cw-input-icon-left cw-input-icon-right`, `Index.tsx:248`). Nenhum UC desta tela fala de espaçamento,
> e a copy e o `data-contract="modulos.busca"` ficaram iguais. **Nenhum UC foi reexecutado**: o bump registra que o trio foi revisto, não que rodou de novo.

> ℹ️ **`last_run` 2026-08-20 → 2026-09-11 (G-6), e a tela NÃO mudou neste PR.**
> `Index.tsx` não foi tocado pelo [#7224](https://github.com/wagnerra23/oimpresso.com/pull/7224) — o último commit dele é o squash do #6008 (2026-08-26), que
> já revalidou estes casos no MESMO PR (last_run 08-19 → 08-20; o squash reescreveu a data do `.tsx`, caso catalogado no próprio `casos-coverage-guard.mjs`).
> Isso ficava coberto pela isenção *mesmo-sha* do G-6; o #7224 tocou este `casos.md` (path do protótipo → `prototipo-ui/cowork/Wagner/…`, ADR 0397)
> e a isenção caiu. **Nenhum UC desta tela foi reexecutado agora**; o bump é *trio reconciliado com a tela nesta data*, não afirmação de re-run.

> ℹ️ **`last_run` 2026-10-13 → 2026-12-02 (G-6).** A tela mudou: a instalação de módulo passou a acontecer
> **só aqui** (achado de produção [W] 2026-12-02 — "Reinstalar" não gravava `<key>_version` e o módulo sumia
> do menu; o GET `/<modulo>/install` ainda era página Blade). Novo **UC-MOD-21**; UC-MOD-01 passou de 11 para
> 14 chaves; UC-MOD-17 ganhou o "não instalado". Os UCs tocados foram reescritos junto com os testes que os citam.

> ℹ️ **`last_run` 2026-12-02 → 2026-12-22 (G-6).** A tela ganhou o cabeçalho canon e as abas do Superadmin, e a
> aba que levava ao instalador passou a abrir a lista (pedido [W]). Novo **UC-MOD-22**; os outros UCs não mudaram.

# Casos de Uso & Aceite — Gerenciador de Módulos (`/modulos`)

> Contrato escrito por **[CC] 2026-08-19** a partir do `Index.charter.md`, do `ModuleManagementController`,
> do `ModuleManagerService` e das rotas `web.php:911-929` — **não do `Index.tsx`** (caso derivado do
> código é tautológico). Ancorado em **US-SUPER-006** ([SPEC Superadmin](../../../../memory/requisitos/Superadmin/SPEC.md)),
> hoje `Implementado em: _parcial_`.
>
> **[CL] 2026-08-19** ajustou para o gate: `last_run` com data real, `Status:` por UC (G-5), e os quatro
> casos que só o contrato de tela cobriria (filtros, busca, vazio, drawer) desceram para `[BACKLOG]`
> — sem id, porque UC sem teste que o cite é órfão e reprova o G-2. Eles voltam a ser UC quando a
> MOD-O5 landar `governance/design/contracts/modulos.contract.json` com check no CI.
>
> ⚠️ Rota **cross-tenant intencional** (ADR 0093 §exceções superadmin): `/modulos` gerencia estado
> app-wide. UC-MOD-15 existe justamente para travar essa exceção contra "consertos" bem-intencionados.
>
> ⚖️ **Onde rodam:** lane Pest MySQL (CI + CT 100). Os testes de serviço rodam em **sandbox**
> (diretório temporário próprio) e nunca tocam o `Modules/` nem o `modules_statuses.json` reais —
> diferença deliberada em relação ao rascunho [CC], que fazia backup/restore do arquivo de verdade.
> Tenant: biz=1 — **nunca biz=4** (ADR 0358).
>
> **Run real (recibo):** CT 100, container `oimpresso-staging`, 2026-08-19.
> Rodada 1 (manhã, MySQL com schema completo): `ModuleManagerServiceTest` **10 passed (22 assertions)**
> · `ModuleManagementTest` **8 passed (36 assertions)**, zero skip.
> Rodada 2 (tarde, após P1/P2): `ModuleManagerServiceTest` **14 passed (28 assertions)**.
> ⚠️ Na rodada 2 as 7 suítes HTTP **não puderam rodar**: o banco de staging foi zerado por outra
> sessão entre as duas rodadas (377 → 13 tabelas, `users` inexistente). É ambiente, não código — e
> o veredito HTTP fica com a lane de CI, que sobe banco limpo. Ler *assertions*, não "0 failed":
> skip também sai exit 0 (LC-13). O `modules_statuses.json` do container ficou com o **mesmo md5**
> antes e depois nas duas rodadas — os testes de mutação rodam no sandbox, não no arquivo real.
>
> **Status:** ✅ passa **e** com prova no manifesto G-7 · 🧪 passa no CT 100, ainda **sem** manifesto
> (o ✅ só vem quando a lane de CI rodar + `npm run casos:results` regravar) · ⬜ não verificado ·
> ❌ o teste prova um comportamento indesejado (achado, não conserto silencioso).

## Rastreabilidade

| UC | Caso de uso | Prio | Teste | Status |
|----|-------------|------|-------|--------|
| UC-MOD-01 | Superadmin abre a tela e vê o inventário com o contrato de 11 chaves | must | `ModuleManagementTest` | 🧪 |
| UC-MOD-02 | Usuário comum do negócio é barrado | must `[sec]` | `ModuleManagementTest` | 🧪 |
| UC-MOD-03 | Visitante sem sessão é barrado nas quatro rotas | must `[sec]` | `ModuleManagementTest` | 🧪 |
| UC-MOD-04 | Só quem tem `manage_modules` entra — papel de negócio não basta | must `[sec]` | `ModuleManagementTest` | 🧪 |
| UC-MOD-05 | Ordem das linhas: ativos → área → nome | should | `ModuleManagerServiceTest` | 🧪 |
| UC-MOD-06 | Toda chave do statuses tem pasta, e toda pasta vira linha | must | `ModuleManagementTest` | 🧪 |
| UC-MOD-07 | Pasta sem chave no JSON aparece como "Não registrado" | must | `ModuleManagerServiceTest` | 🧪 |
| UC-MOD-11 | Toggle grava o JSON sem corromper as outras chaves | must `[T0]` | `ModuleManagerServiceTest` | 🧪 |
| UC-MOD-12 | Instalar exige módulo existente e não altera o JSON quando recusa | must | `ModuleManagerServiceTest` | 🧪 |
| UC-MOD-13 | Instalar que falha não deixa a linha mentindo "Ativo" | must `[bug]` | `ModuleManagerServiceTest` | 🧪 |
| UC-MOD-14 | Desativar preserva as tabelas do banco | must `[T0]` | `ModuleManagerServiceTest` | 🧪 |
| UC-MOD-15 | Trocar de negócio não muda o que a tela mostra | must `[T0]` | `ModuleManagementTest` | 🧪 |
| UC-MOD-17 | A versão exibida é a declarada, não um default | should | `ModuleManagerServiceTest` | 🧪 |
| UC-MOD-18 | Módulo sem DataController é identificável (não monta menu) | should | `ModuleManagerServiceTest` | 🧪 |
| UC-MOD-19 | A contagem de migrations da linha é real | should | `ModuleManagerServiceTest` | 🧪 |
| UC-MOD-20 | Módulo quebrado aparece "Com erro" em vez de silenciosamente OK | should | `ModuleManagerServiceTest` | 🧪 |
| UC-MOD-21 | Instalar pelo /modulos grava a versão (módulo aparece no menu) — e só por aqui | must `[bug]` | `ModuleManagerServiceTest` · `ModuleManagementTest` · `InstalacaoSoPorPostTest` | 🧪 |
| UC-MOD-22 | Entrar em Módulos pelo Superadmin mostra a lista, com as abas e sem diálogo | must `[bug]` | `modulos-abas.test.tsx` · `SuperadminDashboardContratoTest` | 🧪 |

> Os ids 10 e 16 seguem **reservados** para os `[BACKLOG]` do fim deste arquivo — não reutilizar.
> (08 e 09 saíram do backlog em 2026-08-19, com a MOD-O5.)

---

## UC-MOD-01 · Superadmin vê o inventário · `must`

- **Persona:** Wagner (superadmin, 1440px).
- **Aceite:** Dado sessão com `is_admin` · Quando pede `GET /modulos` · Então 200 renderizando
  `Modules/Index` com `modules[]`, cada item com as 14 chaves do contrato do Service
  (`name·alias·version·description·area·active·registered·has_migrations·migration_count·has_datacontroller·installed_version·has_installer·install_warning·error`).
- **Regressão que defende:** a prop é montada por varredura de filesystem; campo que some do contrato
  vira célula vazia sem ninguém perceber.
- **Teste:** `tests/Feature/Modules/ModuleManagementTest.php`
- **Status: 🧪**

---

## UC-MOD-02 · Usuário comum é barrado · `must` `[sec]`

- **Aceite:** Dado usuário autenticado sem `is_admin` na sessão e sem papel `Admin#<biz>` · Quando pede
  `GET /modulos` · Então **403**, e o corpo não traz prop de módulo.
- **Teste:** `tests/Feature/Modules/ModuleManagementTest.php`
- **Status: 🧪**

---

## UC-MOD-03 · Sem sessão, e as quatro rotas existem · `must` `[sec]`

- **Aceite:** Dado requisição sem usuário · Quando pede qualquer rota `/modulos*` · Então é barrado
  (401 ou redirect de auth) · E as quatro rotas do gerenciador existem no roteador
  (`modulos`, `modulos/{name}/toggle`, `modulos/{name}/install`, `modulos/{name}/uninstall`).
- **Regressão que defende:** a tela substitui `/manage-modules`; rota que some num refactor vira botão `#`.
- **Teste:** `tests/Feature/Modules/ModuleManagementTest.php`
- **Status: 🧪**

---

## UC-MOD-04 · Só quem tem `manage_modules` entra · `must` `[sec]`

- **Aceite:** Dado um usuário com o papel `Admin#<biz>` e **sem** `manage_modules` · Quando pede
  `GET /modulos` · Então **403** — papel é admin **de um negócio**, e esta tela desliga módulo do app
  inteiro · E dado um usuário **com** `manage_modules` · Então 200.
- **Era ACHADO até 2026-08-19.** O construtor aceitava `session('is_admin')` **OU** `Admin#<biz>`,
  enquanto o item de menu ([AdminSidebarMenu:809](../../../../app/Http/Middleware/AdminSidebarMenu.php))
  e o legado ([Install/ModulesController](../../../../app/Http/Controllers/Install/ModulesController.php),
  4 usos) autorizavam por `manage_modules`. Duas leis para a mesma capacidade: dava para ver o item no
  menu e tomar 403 na tela. O furo do papel foi **medido** (um `200` observado), não suposto.
- **Decisão D2 [W] 2026-08-19 — unificar em `manage_modules`** (patch P5). O `Gate::before` do
  `AuthServiceProvider` já trata essa ability como de superadmin: o atalho por papel do `else`
  **não** se aplica a ela; só a allowlist `ADMINISTRATOR_USERNAMES` (verificada presente em
  produção antes de trocar o portão) ou concessão Spatie explícita.
- **Dois casos, porque um não bastava:** o 403 sozinho seria compatível com "ninguém entra" — a tela
  quebrada, não consertada. O controle positivo prova que quem deve, entra.
- **Teste:** `tests/Feature/Modules/ModuleManagementTest.php`
- **Status: 🧪**

---

## UC-MOD-05 · Ordem canônica · `should`

- **Aceite:** Dado módulos com áreas e estados diferentes · Quando `list()` responde · Então a ordem é
  ativos primeiro, depois área (alfabética), depois nome.
- **Teste:** `tests/Feature/Modules/ModuleManagerServiceTest.php`
- **Status: 🧪**

---

## UC-MOD-06 · Toda chave do statuses tem pasta, e toda pasta vira linha · `must`

- **Aceite (dois sentidos):** Dado o `modules_statuses.json` · Então **nenhuma** chave é órfã (sem
  pasta em `Modules/`) · E **toda** pasta aparece como linha na tela — nenhuma some do inventário.
- **Era ACHADO até 2026-08-19 (P8).** Havia **6 chaves órfãs** — Accounting, CustomDashboard,
  Ecommerce, FieldForce, Hms, InboxReport — e **5 delas marcadas `true`**: módulo inexistente
  "habilitado". Ruído de merge que a tela não mostrava e ninguém via.
- **Removidas.** Verificado antes que a remoção é **inerte** para os 4 consumidores do arquivo: o
  file activator do nWidart (`config/modules.php:269 (verificado@70c36b4)`) consulta por módulo descoberto no disco; o
  `LegacyMenuAdapter` pula com `if (!file_exists($path)) continue`; o `ModuleSpecGenerator` busca por
  nome; e o `ModuleManagerService` lista pastas, não chaves.
- **Efeito colateral desejável:** se algum desses módulos voltar a existir, ele nasce **Não
  registrado** em vez de já-ativo — que é o estado honesto para pasta sem decisão registrada.
- **Teste:** `tests/Feature/Modules/ModuleManagementTest.php` — a asserção inverteu junto: antes
  exigia que houvesse órfãs (caracterização), agora exige que não haja (invariante).
- **Status: 🧪**

---

## UC-MOD-07 · Pasta sem chave = "Não registrado" · `must`

- **Aceite:** Dado uma pasta em `Modules/` ausente do JSON · Então `registered = false` e `active = false`,
  e o status derivado é **Não registrado** — não "Inativo". São estados diferentes: um é decisão, o
  outro é lacuna de registro.
- **Teste:** `tests/Feature/Modules/ModuleManagerServiceTest.php`
- **Status: 🧪**

---

## UC-MOD-08 · Filtro e busca se combinam · `should`

- **Aceite:** Dado filtros e termo aplicados juntos · Então a lista é a **interseção**, nunca a união ·
  E o contador diz o recorte (`1 de 3 módulos`), não o total.
- **Saiu do `[BACKLOG]` em 2026-08-19 (MOD-O5).** Estava lá porque nenhum teste citava o id — o
  contrato de tela trava a **copy** do bloco, não o comportamento. O teste jsdom é a perna que faltava.
- **Teste:** `tests/modulos-filtros-busca.test.tsx`
- **Status: 🧪**

---

## UC-MOD-09 · Busca casa nome, alias, descrição e área · `should`

- **Aceite:** Dado o termo `oficina-auto` · Então casa pelo **alias**, que difere do nome
  (`OficinaAuto`) · E `ordens de serviço` casa pela **descrição** · E `operações` casa pela **área**,
  trazendo os dois módulos dela. Debounce de 300 ms.
- **Controle negativo incluído:** termo que não casa nada deixa a lista vazia — sem ele, um filtro
  que não filtrasse passaria em todos os casos acima.
- **Teste:** `tests/modulos-filtros-busca.test.tsx`
- **Status: 🧪**

---

## UC-MOD-11 · Toggle grava sem corromper · `must` `[T0]`

- **Aceite:** Dado o toggle de um módulo · Então o JSON tem a chave com o valor novo e **todas** as
  outras intactas · E alternar módulo que não existe em `Modules/` é recusado **antes** de qualquer
  escrita · E o endpoint recusa payload sem `active` com **422**.
- **Regressão que defende:** o arquivo é fonte de verdade do app inteiro; escrita parcial desliga
  módulo sem ninguém pedir.
- **Nota:** o rascunho [CC] também exigia `ksort` + `\n` final. **Não** virou aceite aqui porque o
  arquivo em `main` **não** está ordenado hoje (`Forja` aparece depois de `ProductCatalogue`), então
  seria teste vermelho de comportamento não-decidido. Vira UC quando [W] aprovar a ordenação.
- **Teste:** `tests/Feature/Modules/ModuleManagerServiceTest.php`
- **Status: 🧪**

---

## UC-MOD-12 · Instalar exige módulo existente · `must`

- **Aceite:** Dado um nome que não existe em `Modules/` · Quando chamo o install · Então é recusado e o
  JSON **não** é alterado.
- **Teste:** `tests/Feature/Modules/ModuleManagerServiceTest.php`
- **Status: 🧪**

---

## UC-MOD-13 · Install que falha não deixa a linha mentindo "Ativo" · `must` `[bug]`

- **Aceite:** Dado que `module:migrate` lança · Então o resultado é `success = false` **e** o estado
  do módulo volta ao que era antes da tentativa — a linha nunca afirma "Ativo" com schema incompleto.
  Em "Reinstalar" (módulo já ativo), o estado preservado é **ativo**: um migrate que falhou não pode
  derrubar módulo que estava funcionando.
- **Corrigido em 2026-08-19 (P1).** Antes, `setActive(true)` rodava antes do migrate e o `catch` só
  devolvia a mensagem. O patch [CC] propunha `setActive($name, false)` — isso conserta o "instalar" e
  **quebra o "reinstalar"**; a correção guarda o estado anterior e restaura ele.
- ⚠️ **Ressalva que a UI precisa dizer:** migrations já aplicadas antes da exceção **não** são
  revertidas. O toast do Controller avisa; o Service só restaura a flag.
- **Teste:** `tests/Feature/Modules/ModuleManagerServiceTest.php` — dois casos (instalar e reinstalar).
- **Status: 🧪**

---

## UC-MOD-14 · Desativar preserva as tabelas · `must` `[T0]`

- **Aceite:** Dado módulo ativo com migrations · Quando desativo · Então a flag vai a `false` e **nada**
  é removido do disco nem do banco. Nunca existe caminho de drop nesta tela.
- **Teste:** `tests/Feature/Modules/ModuleManagerServiceTest.php`
- **Status: 🧪**

---

## UC-MOD-15 · Cross-tenant é lei, não drift · `must` `[T0]`

- **Aceite:** Dado dois negócios distintos · Quando cada admin abre `/modulos` · Então a lista é
  **idêntica** — o estado é app-wide. Este UC existe para que ninguém "conserte" adicionando
  `business_id` scope (ADR 0093 §exceções). Habilitar por negócio é pacote no superadmin, não aqui.
- **Teste:** `tests/Feature/Modules/ModuleManagementTest.php`
- **Status: 🧪**

---

## UC-MOD-17 · A versão exibida é real, ou é "não instalado" · `should`

- **Aceite (cadeia de fonte, da mais específica pra mais geral):** `module.json` `version` →
  `system.<nome>_version` (o que o install gravou) → `system.<alias>_version` (o que salva módulo
  **renomeado**) → `null`.
- **Desde 2026-12-02 (UC-MOD-21):** a tela decide pelo `installed_version` (só `system.<nome|alias>_version`).
  Sem ele a linha diz **"não instalado"** — não "—" — e a ação principal vira **Instalar**: é a mesma chave
  que `ModuleUtil::isModuleInstalled()` lê, então "Ativo" sem ela é módulo fora do menu.
- **Decisão D1 [W] 2026-08-20 — opção (a), ler a versão instalada.** Antes as 32 linhas diziam
  `v0.0`: nenhum `module.json` declara `version` e o Service caía num fallback fixo. Número falso
  ensina o operador a ignorar a coluna, então **o fallback `'0.0'` saiu**.
- **Medido em produção (2026-08-20):** a tabela `system` tem versão instalada para **30 dos 32**
  módulos — `superadmin` 4.0, `repair` 2.0, `essentials` 4.0, `manufacturing` 3.1, `jana` 0.7… O dado
  existia; a tela é que olhava para o lugar errado.
- **O passo do alias não é enfeite.** O `Forja` não tem `forja_version`, mas tem
  `projectmgmt_version` = 0.1 — e o `module.json` dele documenta essa row como *"legacy por compat"*
  desde o rename de 2026-07-30. Sem esse passo ele apareceria sem versão tendo uma, e o comando de
  carimbo o rebaixaria para 1.0.
- ⚠️ **Não confundir com `system.project_version` = 2.1**: é do módulo "Project" original do
  UltimatePOS, outro módulo. A busca por alias evita exatamente esse tipo de atribuição errada.
- **Os 2 sem versão em lugar nenhum** (`compras`, `vozdocliente`) recebem `1.0` pelo comando
  idempotente `modulos:versao-inicial` — nunca por escrita ad-hoc no banco. Simulado contra produção:
  criaria exatamente esses 2.
- **Teste:** `tests/Feature/Modules/ModuleManagerServiceTest.php` — 4 casos: declarada · ausente
  (devolve `null`, não `'0.0'`) · instalada · **renomeada via alias**.
- **Status: 🧪**

---

## UC-MOD-21 · Instalar pelo /modulos grava a versão — e só por aqui · `must` `[bug]`

- **Persona:** Wagner (superadmin) instalando os 12 módulos da linha de cuidado.
- **Achado de produção [W] 2026-12-02:** "Reinstalar" rodava `module:migrate` + `<alias>:install` mas **não**
  gravava `system.<key>_version`. O módulo ficava "Ativo" com "versão —" e sumia do menu. Para instalar os 12
  foi preciso abrir `/<modulo>/install` (página Blade AdminLTE) um a um.
- **Aceite:**
  - Dado módulo cujo `InstallController` estende `BaseModuleInstallController` · Quando confirmo **Instalar** /
    **Reinstalar** no diálogo do `/modulos` · Então o Service **delega** à rotina do módulo
    (`executarInstalacao()`: migrate + publish + `postMigrationSteps` + `<key>_version` + `postInstallCommand`)
    — a **mesma** do `POST /<modulo>/install`, sem lógica duplicada — e a linha passa a mostrar a versão.
  - Se a rotina falha, nenhuma versão é gravada e o módulo volta ao estado anterior (herda UC-MOD-13).
  - `GET /<modulo>/install` (e `/update`) **não** renderiza Blade: redireciona para `/modulos?instalar=<Nome>`,
    que destaca a linha e abre o diálogo. `GET …/uninstall` redireciona para `/modulos?modulo=<Nome>`. Nada roda
    no GET; o POST segue só com CSRF.
  - A confirmação é o `AlertDialog` do DS (sem `window.confirm`) e mostra o aviso do módulo quando houver
    (Connector: `passport:install --force` regera as chaves OAuth). O resultado vem em toast (flash global).
  - `POST /modulos/{name}/install` continua exigindo `manage_modules` — sem ela, 403 e nada roda.
- ⚠️ **Fora do alcance (conhecido):** os 4 InstallController **próprios** (Compras, Essentials, Superadmin,
  Woocommerce) não estendem o base — no `/modulos` eles seguem o caminho antigo (migrate + `<alias>:install`).
- **Teste:** `ModuleManagerServiceTest` (grava a versão · falha não grava · resolve o instalador real) ·
  `ModuleManagementTest` (403 sem `manage_modules`) · `tests/Feature/Install/InstalacaoSoPorPostTest.php`
  (GET redireciona, sem Blade).
- **Status: 🧪**

## UC-MOD-22 · Entrar em Módulos mostra a lista, com as abas do Superadmin · `must` `[bug]`

- **Persona:** Wagner (superadmin).
- **Achado [W] 2026-12-22:** a aba "Instalação" do Superadmin apontava para `/superadmin/install`, que redireciona
  para `/modulos?instalar=Superadmin`. A tela abria com o diálogo "Reinstalar Superadmin?" e sem as abas.
- **Aceite:**
  - Dado o Superadmin aberto · Quando clico na aba **Módulos** · Então abre `/modulos` com a lista inteira, sem diálogo.
  - A tela mostra as mesmas abas das irmãs, com **Módulos** marcada.
  - `?instalar=<Nome>` continua abrindo o diálogo: é o destino do `GET /<modulo>/install` (UC-MOD-21).
- **Teste:** `tests/modulos-abas.test.tsx` (tela) · `SuperadminDashboardContratoTest` (destino da aba no menu).
- **Status: 🧪**

---

## UC-MOD-18 · Módulo ativo sem DataController é sinalizado na tela · `should`

- **Aceite:** Dado um módulo com `Http/Controllers/DataController.php` e outro sem · Então
  `has_datacontroller` distingue os dois **e a linha do que não tem exibe "sem menu"**, com título
  explicando a consequência. Módulo **inativo** sem DataController **não** é marcado — inativo já não
  monta menu, o aviso seria ruído. **O marcador é badge tokenizado**, não texto solto: reusa
  `STATUS_STYLE.unregistered` (mesmos tokens do badge "Não registrado"), porque o charter é
  explícito — *"estado de cada módulo legível por badge tokenizado, nunca por texto solto"*.
- **Por que importa:** o `DataController` é quem monta o item na sidebar — "instalei e não apareceu no
  menu" é o sintoma clássico, documentado na skill `criar-modulo`. O campo chegava na prop e a tela o
  ignorava (corrigido pelo P3 em 2026-08-19).
- **Duas provas, porque uma não bastava:** o Pest de serviço prova que o campo é **computado** certo;
  ele não alcança o que a tela **renderiza** — e o defeito era exatamente esse. O caso do render vive
  em jsdom.
- ⚠️ **Sem smoke visual possível:** medido 2026-08-19, **32 de 32** módulos têm DataController, então o
  marcador nasce escuro em produção. Não há linha real para fotografar; o caso só existe em fixture.
  Isso é dado, não desculpa — quando algum módulo quebrar, a tela passa a dizer.
- ⚠️ **Divergência deliberada do protótipo:** `prototipo-ui/cowork/Wagner/modulos-page.jsx` **não** tem este
  marcador. Produção fica à frente do desenho aqui. O espelho é build-only (não se edita deste lado —
  ADR 0374), então incorporar isso ao protótipo é ação no Cowork vivo, decisão [W].
- **Testes:** `tests/Feature/Modules/ModuleManagerServiceTest.php` (campo computado) ·
  `tests/modulos-sem-menu.test.tsx` (render, 3 casos + 2 controles negativos; bite-test feito —
  removendo o marcador, 3 falham e os 2 controles seguem verdes).
- **Status: 🧪**

---

## UC-MOD-19 · A contagem de migrations é real · `should`

- **Aceite:** Dado um módulo com N arquivos em `Database/Migrations` · Então `migration_count = N` e
  `has_migrations` reflete N > 0.
- **Por que importa:** a confirmação de install promete "rodar N migration(s)"; N precisa ser verdade.
- **Teste:** `tests/Feature/Modules/ModuleManagerServiceTest.php`
- **Status: 🧪**

---

## UC-MOD-20 · Módulo quebrado aparece "Com erro", não silenciosamente OK · `should`

- **Aceite:** Dado um módulo cujo `module.json` está **ausente**, **malformado** ou **sem
  `providers[]`** · Quando a lista é montada · Então a linha traz `error` preenchido e o status
  derivado é **Com erro** — e módulo íntegro continua com `error = null`.
- **Por que importa:** o KPI "Com erro" e o badge existiam mas eram inalcançáveis na prática: `error`
  só era preenchido por `Throwable` na leitura, e `json_decode` de JSON malformado devolve `null` sem
  lançar. O status existia na UI e nunca podia acender.
- **FP medido antes de instalar o detector (2026-08-19):** **0 dos 32** módulos acende hoje — todos
  têm `module.json` válido com `providers[]`. Nasce escuro e só fala de módulo de fato quebrado.
- **Teste:** `tests/Feature/Modules/ModuleManagerServiceTest.php` — três casos (ausente · malformado ·
  sem providers, com controle positivo de módulo íntegro).
- **Status: 🧪**

---

## [BACKLOG] — contrato de tela, ainda sem teste que os cite

> Prosa honesta pré-teste (o canon permite bullet `[BACKLOG]` sem id). Viram UC-MOD-08/09/10/16 quando
> produção alcançar o desenho — os ids seguem reservados. Texto preservado do contrato [CC].
> (08 e 09 saíram daqui na MOD-O5, quando ganharam teste que os cita.)

- **[BACKLOG] Vazio com motivo (reservado UC-MOD-10):** filtro sem resultado diz **o motivo** (termo +
  filtros ativos) e oferece "Limpar busca e filtros" — nunca uma linha muda de tabela.
- **[BACKLOG] Detalhe em drawer (reservado UC-MOD-16):** clique na linha abre painel lateral (PT-02) com
  descrição completa, pasta, alias, migrations, registro e a nota de escopo app-wide; `Esc` e scrim
  fecham; switch e kebab **não** abrem o drawer. Depende da decisão **D3** [W].
