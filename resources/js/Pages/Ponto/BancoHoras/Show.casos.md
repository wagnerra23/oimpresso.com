---
id: resources-js-pages-ponto-banco-horas-show-casos
casos: Extrato de banco de horas do colaborador · /ponto/banco-horas/{colaborador}
irmaos: Show.charter.md (lei) · SDD-espelho-e-jornada-v1.0.md §5.3 F6 + §6.3 (contrato)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: o extrato é o ledger que prova o saldo — e saldo de banco de horas vira dinheiro na rescisão.
owner: wagner
last_run: "2026-12-31"
last_run_ci: "2026-12-31 (ajuste só para quem gerencia colaboradores): UC-BHSHOW-01..06 verdes no CT 100 (BancoHorasImportacaoContratoTest) e a tela no vitest, 18 de 18. Registro anterior, preservado: 2026-09-29 (PR #8113, forma igual ao render do protótipo medida por sonda nos dois lados): vitest 15/15 local; os UC-BHSHOW-01..05 não mudaram de comportamento nesta rodada, e o veredito de lane vem do CI deste PR. Registro anterior, preservado: 2026-09-28 (PR #8077, revalidacao apos a navegacao de pagina entrar no Show.tsx): lane PHP / Pest (Ponto - MySQL) run 36474710700 no sha 7369f1e83 - UC-BHSHOW-01, 02 e 03 passaram; UC-BHSHOW-04 (novo) caiu com 403 por setup de autenticacao do proprio caso, corrigido no commit seguinte, e segue 🧪 ate a lane provar. Registro anterior, preservado: 69 de 69 UC do Ponto com veredito pass no manifesto scripts/casos-test-results.json (fonte: test-results/pest-ponto-junit.xml). Lane PHP / Pest (Ponto - MySQL) run 34215745965 em main (sha dced5fd3d8, 2026-09-08T10:32Z): 302 passed - 1 skipped - 1009 assertions, coherent=true, provou_algo=true. Li ASSERTIONS, nao a conclusion: 1009 > 0 prova que a suite rodou e nao caiu no skip-as-pass da lane (LC-13). O unico skipped da run nao e UC (o coletor trata skip como nao-pass, e os 69 vieram pass). A lane e ADVISORY: reprova e visivel, nao bloqueia merge."
---

# Casos de Uso & Aceite — Extrato de banco de horas

> **Cobre:** US-PONTO-011, camada do ORM (UC-BHSHOW-01); a camada do banco (trigger) ainda não tem UC.

> **Âncora:** `CU-PONTO-08`, `CU-PONTO-09` e `CU-PONTO-12` do
> [SDD §6.3/§6.5](../../../../memory/requisitos/Ponto/SDD-espelho-e-jornada-v1.0.md) + **US-PONTO-004**
> e **US-PONTO-008** (append-only) · **CLT Art. 59 §5º**. Fonte 4 (Delphi) **ausente** — SDD §0.1.
>
> 🔴 **`[V0]` — minuto de jornada é valor.** A REGRA MESTRE de
> [proibicoes.md](../../../../memory/proibicoes.md) vale aqui: mexer no cálculo de saldo exige dupla
> confirmação por 2 caminhos + tabela antes→depois + aprovação [W].
>
> ⚖️ **Força do veredito:** lane `PHP / Pest (Ponto · MySQL)` — **advisory**: não bloqueia merge.
>
> **Status:** ✅ verde na lane · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ vermelho.

## Rastreabilidade

| UC | Caso de uso | Prio | Âncora | Teste | Status |
|----|-------------|------|--------|-------|--------|
| UC-BHSHOW-01 | Movimento gravado não pode ser alterado nem apagado | must `[V0]` `[T0]` | `CU-PONTO-09` + US-PONTO-008 | `BancoHorasImportacaoContratoTest` | ✅ verde na lane |
| UC-BHSHOW-02 | Ajuste manual exige justificativa e vira movimento novo | must `[V0]` | `CU-PONTO-09` + US-PONTO-004 | `BancoHorasImportacaoContratoTest` | ✅ verde na lane |
| UC-BHSHOW-03 | Extrato de colaborador de outro empregador → 404 | must `[T0]` | `CU-PONTO-12` + ADR 0093 | `BancoHorasImportacaoContratoTest` | ✅ verde na lane |
| UC-BHSHOW-04 | Com mais de 50 movimentos, a 2ª página do extrato é alcançável | must | charter §Goals ("Histórico paginado (50/pág)") | `BancoHorasImportacaoContratoTest` | 🧪 teste cita o UC, sem veredito |
| UC-BHSHOW-05 | Extrato mostra cargo, escala e o acordo do banco de horas; cargo de outro empregador não vaza | must `[T0]` | charter §Goals (`D-BH-KPI`) + ADR 0093 | `BancoHorasImportacaoContratoTest` | 🧪 teste cita o UC, sem veredito |
| UC-BHSHOW-06 | Só quem gerencia colaboradores lança ajuste no banco de horas | must `[V0]` `[T0]` | `CU-PONTO-09` + ADR 0093 | `BancoHorasImportacaoContratoTest` + `PermissoesRotasContratoTest` | 🧪 teste cita o UC, sem veredito |

**[BACKLOG]:**

- `[BACKLOG]` Saldo exibido é igual à soma dos movimentos do extrato (reconciliação ledger × saldo).
  É `[V0]` de cálculo: exige dupla confirmação por 2 caminhos antes de virar UC com teste — não se
  escreve assert de valor sem o protocolo da REGRA MESTRE.
- `[BACKLOG]` Expiração de crédito conforme validade acordada (CLT Art. 59 §5º, até 6 meses) — o tipo
  `EXPIRACAO` existe no SPEC, mas nenhuma tela do trio o exercita.
- `[BACKLOG]` **Lacuna Tier 0 conhecida:** `ponto_banco_horas_movimentos` tem override Eloquent mas
  **não tem trigger MySQL** (o SPEC registra a lacuna). SQL cru ainda edita o ledger. Fechar isso é
  migration + decisão [W], não caso de teste de tela (SDD §9 D-6).

---

## UC-BHSHOW-01 · Movimento gravado não pode ser alterado nem apagado · `must` `[V0]` `[T0]`

- **Persona:** auditor / perito em reclamatória. O extrato só vale como prova se for **acumulativo**:
  a possibilidade de reescrever uma linha antiga destrói o valor probatório do documento inteiro.
- **Aceite:** Dado um movimento já registrado no extrato · Quando tento **alterá-lo** ou **removê-lo** ·
  Então a operação **falha** e o movimento permanece exatamente como estava.
- **Teste:** `Modules/Ponto/Tests/Feature/BancoHorasImportacaoContratoTest.php` — `UC-BHSHOW-01`.
- **Contrato:** `CU-PONTO-09` (SDD §6.3) · US-PONTO-008 (*"`BancoHorasMovimento::update()` e `delete()`
  idem — saldo deve ser auditável"*) · US-PONTO-004 (*"registra créditos/débitos — **append-only**"*) ·
  [proibicoes.md](../../../../memory/proibicoes.md) §append-only.
- **Regressão que defende:** a imutabilidade aqui é sustentada **só pelo override Eloquent** — diferente
  de `ponto_marcacoes`, que tem trigger MySQL também. Uma camada só, e nenhum teste apontando pra ela na
  lane de PR. Este UC transforma a única defesa em defesa **observada**.
- **Status: 🧪 sem veredito.**

---

## UC-BHSHOW-02 · Ajuste manual exige justificativa e vira movimento novo · `must` `[V0]`

- **Persona:** RH corrigindo um saldo após acordo com o colaborador. A correção é legítima — o que não
  pode é ser anônima ou silenciosa.
- **Aceite:** Dado um colaborador com saldo · Quando registro um ajuste manual **sem observação** · Então
  o ajuste é **recusado** — e também com observação de menos de 5 caracteres, no servidor e não só no
  front (auditoria 2026-12-22). E quando registro **com** observação · Então um **novo** movimento aparece no
  extrato, sem que nenhum movimento anterior mude.
- **Teste:** `BancoHorasImportacaoContratoTest.php` — `UC-BHSHOW-02`.
- **Contrato:** `CU-PONTO-09` · `BancoHorasController@ajustarManual`
  (`'minutos' => 'required|integer'`, `'observacao' => 'required|string|min:5|max:500'`) ·
  US-PONTO-004 (tipo `AJUSTE` entre os movimentos canon) · CLT Art. 59 §5º.
- **Regressão que defende:** "ajustar saldo" é o caminho natural para alguém implementar como **UPDATE no
  saldo** — o que apagaria a rastreabilidade e contornaria o ledger. O UC fixa que ajuste é **acréscimo**,
  e que a justificativa é parte do contrato, não cortesia.
- **Nota `[V0]`:** este UC prova a **forma** (movimento novo + justificativa obrigatória), **não** o valor
  resultante. Assert sobre o saldo calculado exige o protocolo da REGRA MESTRE (2 caminhos + antes→depois)
  e por isso está no `[BACKLOG]` acima, não aqui.
- **Status: 🧪 sem veredito.**

---

## UC-BHSHOW-03 · Extrato de colaborador de outro empregador → 404 · `must` `[T0]`

- **Persona:** plataforma multi-tenant. Saldo de banco de horas é informação salarial.
- **Aceite:** Dado o id de um colaborador de **outro** business · Quando acesso
  `/ponto/banco-horas/{id}` · Então recebo **404** — nunca o extrato alheio.
- **Teste:** `BancoHorasImportacaoContratoTest.php` — `UC-BHSHOW-03`.
- **Contrato:** `CU-PONTO-12` (SDD §6.5) · US-PONTO-007 ·
  [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Regressão que defende:** `BancoHorasController@show` usa
  `BancoHorasSaldo::where('colaborador_config_id', $id)->firstOrFail()` — **sem** `business_id` explícito.
  O comentário no fonte diz *"já materializado pra findOrFail validar acesso tenant"*, mas quem valida o
  tenant é o **global scope**, não o `firstOrFail`. Comentário que descreve errado a própria defesa é
  como a defesa some no refactor seguinte (SDD §9 D-5).
- **Nota de teste:** biz=1 vs id fictício — **nunca biz=4** ([ADR 0101]).
- **Status: 🧪 sem veredito.**

---

## UC-BHSHOW-04 · Com mais de 50 movimentos, a 2ª página do extrato é alcançável · `must`

- **Persona:** RH conferindo o extrato de um colaborador antigo, com anos de ledger. O extrato só serve
  como prova se **todo** movimento puder ser lido — o que não aparece na tela não é conferível.
- **Aceite:** Dado um colaborador com **51** movimentos · Quando abro o extrato · Então vejo
  "Página 1 de 2" com 50 linhas e um controle de página · E quando vou à página 2 · Então vejo o
  51º movimento · E as duas páginas juntas são o extrato inteiro, sem repetição nem buraco.
- **Teste:** `BancoHorasImportacaoContratoTest.php` — `UC-BHSHOW-04` (partial reload `movimentos`,
  o mesmo que o botão da tela faz; tenant 98, ADR 0358).
- **Contrato:** `Show.charter.md` §Goals — *"Histórico paginado (50/pág) de movimentos"* · §Automation
  hooks — *"`movimentos` vem via `Inertia::defer` (paginate 50 lazy)"*.
- **Regressão que defende:** até 2026-09-28 o servidor paginava em 50 mas a tela não tinha controle de
  página — declarava `last_page`/`links` na interface e não os usava. Quem tinha mais de 50 movimentos via
  só os 50 mais recentes, sem nenhum sinal de que havia mais (registro: `banco-horas-show-gap.md`,
  "Paginação do histórico").
- **Fora do alcance:** o controller ordena só por `created_at desc`, sem desempate por `id`. Com
  movimentos de mesmo instante (importação em lote) a fatia de cada página não é determinística no
  MySQL. O teste fixa `created_at` distinto para medir a paginação, não a ordenação — o desempate é
  achado à parte, não coberto aqui.
- **Status: 🧪 sem veredito.**

---

## UC-BHSHOW-05 · Extrato mostra cargo, escala e o acordo; cargo de outro empregador não vaza · `must` `[T0]`

- **Persona:** RH conferindo um extrato. Sem o teto e o prazo do acordo na tela, a regra que decide
  se o saldo vai expirar ou estourar fica invisível — e é ela que vira dinheiro na rescisão.
- **Aceite:** Dado um colaborador com escala e cargo do HRM · Quando abro o extrato · Então vejo
  "matrícula · cargo · escala" e os KPIs "Teto do acordo" (com o piso) e "Prazo de compensação" · E
  quando o cargo do usuário aponta para uma categoria de **outro** empregador · Então o nome dela
  **não** aparece.
- **Teste:** `BancoHorasImportacaoContratoTest.php` — `UC-BHSHOW-05` (tenant 98, ADR 0358;
  categoria alheia no business 99).
- **Contrato:** `Show.charter.md` §Goals (`D-BH-KPI`, [W] 2026-09-14) · ADR 0093 · forma do protótipo
  `ponto-telas.jsx:368-379`.
- **Regressão que defende:** o cargo vem de `categories`, tabela core **sem** o global scope do Ponto.
  Esquecer o `where('business_id', …)` no controller não quebra nada visível no tenant certo — só vaza
  nome de cargo de outro empregador. O caso monta exatamente essa armadilha.
- **Fora do alcance:** o **valor** do teto/prazo é o do config (`pontowr2.banco_horas`); a tela exibe,
  não aplica. Quem expira e limita é o `BancoHorasService` (Non-Goal "não recalcula o saldo").
- **Status: 🧪 sem veredito.**

---

## UC-BHSHOW-06 · Só quem gerencia colaboradores lança ajuste no banco de horas · `must` `[V0]` `[T0]`

- **Persona:** dono da empresa. Hora creditada vira dinheiro, e o lançamento não se apaga.
- **Aceite:** Dado um usuário só com o acesso ao Ponto · Quando envia o ajuste pela rota · Então recebe **403**,
  nada é lançado, e no extrato o formulário não aparece · E com `ponto.colaboradores.manage` o ajuste entra ·
  E colaborador de outro empregador é recusado · E administrador continua podendo.
- **Teste:** `BancoHorasImportacaoContratoTest.php` e `PermissoesRotasContratoTest.php` (rota) +
  `tests/js/ponto-bancohoras-show-paginacao.test.tsx` (formulário).
- **Regressão que defende:** a rota era a única gravação do módulo sem `can:`; qualquer usuário do Ponto
  creditava horas, inclusive para si.
- **Status: 🧪 sem veredito.**

- 2026-12-12 · revalidado na onda de usabilidade do Ponto (PR claude/ux-ponto): mudanças só de apresentação (header canon, rótulos acessíveis, confirmação no DS, feedback de erro no campo). Nenhum UC muda de aceite nem de status.

- 2026-12-14 · revalidado na onda F de usabilidade do Ponto (PR claude/admiring-brahmagupta-n35u12-ponto): só apresentação — erro de carga dos movimentos com "Tentar de novo". Nenhuma regra de marcação, banco de horas, apuração ou fechamento mudou; nenhum UC antigo muda de aceite nem de status.
