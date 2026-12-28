---
id: resources-js-pages-ponto-intercorrencias-edit-casos
casos: Editar rascunho de intercorrência · /ponto/intercorrencias/{id}/edit
irmaos: Edit.charter.md (lei) · SDD-espelho-e-jornada-v1.0.md §5.3 F4 + §5.4 item 1 (contrato)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: era a última tela Blade viva do módulo — e a que decide o que ainda pode ser reescrito.
owner: wagner
last_run: "2026-12-12"
last_run_ci: "69 de 69 UC do Ponto com veredito pass no manifesto scripts/casos-test-results.json (fonte: test-results/pest-ponto-junit.xml). Lane PHP / Pest (Ponto - MySQL) run 34215745965 em main (sha dced5fd3d8, 2026-09-08T10:32Z): 302 passed - 1 skipped - 1009 assertions, coherent=true, provou_algo=true. Li ASSERTIONS, nao a conclusion: 1009 > 0 prova que a suite rodou e nao caiu no skip-as-pass da lane (LC-13). O unico skipped da run nao e UC (o coletor trata skip como nao-pass, e os 69 vieram pass). A lane e ADVISORY: reprova e visivel, nao bloqueia merge."
---

# Casos de Uso & Aceite — Editar rascunho de intercorrência

> **Âncora:** `CU-PONTO-05` (§6.2, *"a intercorrência nasce RASCUNHO (…) e só rascunho é
> editável"*) e o fluxo **F4** (§5.3) do
> [SDD](../../../../memory/requisitos/Ponto/SDD-espelho-e-jornada-v1.0.md).
> Fonte de paridade: `Modules/Ponto/Resources/views/intercorrencias/_form.blade.php` +
> `IntercorrenciaRequest` (a validação que o submit encontra).
>
> 📌 **Por que esta tela ganhou trio agora.** Ela nasceu React em 2026-08-28, migrada da
> última Blade viva do módulo (SDD §5.4 item 1: 21 renders = 20 Inertia + **1** Blade).
> Tela nova nasce com o trio — é a regra forward-only; os `casos.md` que faltam nas telas
> **antigas** do módulo seguem fora de escopo por decisão registrada (atacar antes os UC
> órfãos).
>
> ⚖️ **Força do veredito:** lane `PHP / Pest (Ponto · MySQL)` — **required** desde 2026-08-05
> (ADR 0369). Até 2026-12-22 esta linha dizia advisory, citando o SDD §8.1 de 2026-07-27.
>
> **Status:** ✅ verde na lane · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ vermelho.

## Rastreabilidade

| UC | Caso de uso | Prio | Âncora | Teste | Status |
|----|-------------|------|--------|-------|--------|
| UC-INTEDT-01 | Só rascunho é editável | must | `CU-PONTO-05` + F4 | `IntercorrenciaEditContratoTest` | ✅ verde na lane |
| UC-INTEDT-02 | O form abre com os valores atuais do rascunho | must | paridade `_form.blade.php` | `IntercorrenciaEditContratoTest` | ✅ verde na lane |
| UC-INTEDT-03 | Rascunho de outro empregador não abre | must `[T0]` | `CU-PONTO-12` + ADR 0093 | `IntercorrenciaEditContratoTest` | ✅ verde na lane |
| UC-INTEDT-04 | Salvar (PUT) intercorrência fora de rascunho é recusado com 403 | must | `CU-PONTO-05` + `Edit.charter.md` Anti-hooks | `IntercorrenciaEditContratoTest` | ⬜ contrato nasce no PR do lote 0.2 |

**[BACKLOG]:**

- `[BACKLOG]` **Anexo (PDF/JPG/PNG, máx 5MB)** — existe no `_form.blade.php` legado e no
  `IntercorrenciaRequest`, mas **não foi migrado**: o `Create.tsx` também não o oferece hoje,
  então migrá-lo aqui criaria uma assimetria entre criar e editar. Não vira UC agora porque
  não há código que o exerça — UC sem teste é órfão, e o `casos-gate` G-2 pune.
- `[BACKLOG]` A Blade `intercorrencias/edit.blade.php` virou fóssil (a 26ª do módulo) e
  **segue no repo de propósito**, como contrato de paridade desta migração. Limpar os
  fósseis é escopo próprio, não carona.
- ~~`[BACKLOG]` **O guard de estado parece existir só no caminho de LEITURA.**~~ —
  **RESOLVIDO 2026-12-22** (lote 0.2 da auditoria do Ponto): confirmado e virou `UC-INTEDT-04`.
  O `update()` passa a ter o mesmo `abort_unless(RASCUNHO, 403)` do `edit()`, com teste do PUT.
  Vizinhos medidos na mesma varredura: `'estado'` está no `$fillable` (superfície armada se
  o FormRequest um dia validar o campo), e `Route::resource` registra
  `ponto.intercorrencias.destroy` sem método `destroy` no controller.

---

## UC-INTEDT-01 · Só rascunho é editável · `must`

- **Persona:** o colaborador (ou o DP por ele) que registrou uma ocorrência e quer corrigir
  um detalhe antes de mandar pro RH.
- **Aceite:** Dado uma intercorrência que **não** está em `RASCUNHO` · Quando tento abrir a
  edição dela · Então recebo **403** — nunca o formulário.
- **Teste:** `Modules/Ponto/Tests/Feature/IntercorrenciaEditContratoTest.php` — `UC-INTEDT-01`.
- **Contrato:** `CU-PONTO-05` (SDD §6.2) · `IntercorrenciaController@edit` (`abort_unless`).
- **Regressão que defende:** o ciclo `RASCUNHO → PENDENTE → APROVADA|REJEITADA → APLICADA`
  só significa alguma coisa se o passado parar de ser reescrevível. Uma intercorrência
  **aprovada** que volta a ser editável transforma a trilha de aprovação em ficção: o RH
  aprovou um texto e o registro guarda outro. O `abort_unless` é a única coisa entre as duas
  situações, e ele atravessou a migração de Blade para React sem mudar — este UC é o que
  garante que ele continue lá.
- **Nota de escrita:** o assert crava **403**, e não "não é sucesso". Aqui o código importa:
  403 é "existe, mas você não pode", que é exatamente a verdade — 404 esconderia um registro
  do próprio tenant e mandaria o operador procurar um bug que não existe.
- **Status: ✅ verde na lane** — `pass` no manifesto `scripts/casos-test-results.json` (gerado 2026-12-17). Até 2026-12-22 esta linha dizia "🧪 sem veredito" e contradizia a tabela.

---

## UC-INTEDT-02 · O form abre com os valores atuais do rascunho · `must`

- **Persona:** a mesma. Ela abriu para corrigir **um** campo — não para redigitar tudo.
- **Aceite:** Dado um rascunho meu · Quando abro a edição · Então os campos vêm preenchidos
  com o que está gravado (colaborador, tipo, data, justificativa, prioridade e flags).
- **Teste:** `IntercorrenciaEditContratoTest.php` — `UC-INTEDT-02`.
- **Contrato:** paridade com `_form.blade.php` (a Blade legada preenchia os mesmos campos) ·
  `IntercorrenciaRequest` (o vocabulário que o submit aceita).
- **Regressão que defende:** o modo de falha desta migração é **silencioso**: o backend
  monta um payload com chave que o `.tsx` não lê, ou o `.tsx` lê chave que o backend não
  manda, e o form abre **vazio**. O operador então "corrige um campo" e salva um registro
  esvaziado por cima do rascunho dele. Este módulo **já sofreu exatamente isso** duas vezes
  (US-PONTO-012: `entrada`/`saida` da escala e `linhas_criadas` da importação, ambos lidos
  de atributo inexistente, ambos exibindo vazio/zero em silêncio).
- **Nota de escrita:** o caso confere que o payload chega **com os valores**, não que a
  chave existe — chave presente com `null` é justamente o defeito que ele persegue.
- **Status: ✅ verde na lane** — `pass` no manifesto `scripts/casos-test-results.json` (gerado 2026-12-17). Até 2026-12-22 esta linha dizia "🧪 sem veredito" e contradizia a tabela.

---

## UC-INTEDT-03 · Rascunho de outro empregador não abre · `must` `[T0]`

- **Persona:** adversário — um id de intercorrência alheia na URL.
- **Aceite:** Dado um rascunho de **outro** empregador · Quando tento abrir a edição ·
  Então **não** recebo o formulário nem os dados dele.
- **Teste:** `IntercorrenciaEditContratoTest.php` — `UC-INTEDT-03`.
- **Contrato:** `CU-PONTO-12` (SDD §6.5) ·
  [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) · LGPD Art. 7º.
- **Regressão que defende:** o `edit()` usa `findOrFail($id)` **sem** `where('business_id')`
  — a defesa é o global scope `HasBusinessScope` na entity. Funciona, e é **defesa única**:
  se o trait sair da `Intercorrencia`, esta tela passa a abrir rascunho de outro empregador
  com todos os campos preenchidos. O SDD registra esse mesmo padrão no F5 (aprovações) e
  marca o CU como `[T0]` por isso.
- **Nota de escrita:** o assert é *"não devolve o formulário"* e não crava 404 — com o
  global scope ativo o registro simplesmente não existe para este tenant, e um `findOrFail`
  nessas condições responde 404; mas se um dia a defesa virar um `abort(403)` explícito, a
  proteção continua correta e o caso não pode reprovar por isso.
- **Status: ✅ verde na lane** — `pass` no manifesto `scripts/casos-test-results.json` (gerado 2026-12-17). Até 2026-12-22 esta linha dizia "🧪 sem veredito" e contradizia a tabela.

- 2026-12-12 · revalidado na onda de usabilidade do Ponto (PR claude/ux-ponto): mudanças só de apresentação (header canon, rótulos acessíveis, confirmação no DS, feedback de erro no campo). Nenhum UC muda de aceite nem de status.

## UC-INTEDT-04 · Salvar (PUT) intercorrência fora de rascunho é recusado com 403 · `must`

- **Persona:** quem tem acesso ao Ponto e monta o PUT à mão, ou uma aba antiga do formulário
  aberta antes de a intercorrência ser submetida.
- **Aceite:** Dado uma intercorrência `PENDENTE` ou `APROVADA` · Quando envio o PUT de edição com
  um corpo válido · Então recebo **403** e nada da intercorrência muda. O mesmo PUT num
  `RASCUNHO` grava (controle no mesmo caso).
- **Teste:** `Modules/Ponto/Tests/Feature/IntercorrenciaEditContratoTest.php` — `UC-INTEDT-04`.
- **Contrato:** `CU-PONTO-05` (SDD §6.2) · `Edit.charter.md` Anti-hooks (*"o backend responde 403"*).
- **Regressão que defende:** a mesma do `UC-INTEDT-01`, no caminho de escrita. O bloqueio só no
  GET deixava o PUT reescrever o que o RH já aprovou.
- **Armadilha medida:** o FormRequest roda antes do controller; com corpo inválido a resposta é
  302 de validação, não 403. O caso usa corpo válido para medir o estado.
- **Status: ⬜** — contrato nasce no PR do lote 0.2 (2026-12-22); veredito pendente da lane.
