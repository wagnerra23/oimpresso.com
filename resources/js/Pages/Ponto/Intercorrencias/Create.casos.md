---
id: resources-js-pages-ponto-intercorrencias-create-casos
casos: Registrar intercorrência (atestado/abono/ajuste) · /ponto/intercorrencias/create
irmaos: Create.charter.md (lei) · SDD-espelho-e-jornada-v1.0.md §5.3 F4 + §6.2 (contrato)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: é a porta pela qual o mundo real entra na apuração — atestado, esquecimento de marcação, HE autorizada.
owner: wagner
last_run: "2026-12-22"
last_run_ci: "69 de 69 UC do Ponto com veredito pass no manifesto scripts/casos-test-results.json (fonte: test-results/pest-ponto-junit.xml). Lane PHP / Pest (Ponto - MySQL) run 34215745965 em main (sha dced5fd3d8, 2026-09-08T10:32Z): 302 passed - 1 skipped - 1009 assertions, coherent=true, provou_algo=true. Li ASSERTIONS, nao a conclusion: 1009 > 0 prova que a suite rodou e nao caiu no skip-as-pass da lane (LC-13). O unico skipped da run nao e UC (o coletor trata skip como nao-pass, e os 69 vieram pass). A lane e ADVISORY: reprova e visivel, nao bloqueia merge."
---

<!-- REVALIDAÇÃO 2026-12-22 (G-6): a tela mudou em 22/12 (data de hoje local, #12934). Reli os casos contra a tela de hoje e nenhum muda. Sem rodar teste novo. -->

<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-INTCRE-05; os demais UCs não mudam. -->

# Casos de Uso & Aceite — Registrar intercorrência

> **Cobre:** US-PONTO-013 (UC-INTCRE-01 — o `store()` que não gravava).

> **Âncora:** `CU-PONTO-05` (§6.2) e `CU-PONTO-12` (§6.5) do
> [SDD](../../../../memory/requisitos/Ponto/SDD-espelho-e-jornada-v1.0.md) + **US-PONTO-003**
> (estados canon) · fluxo **F4** (§5.3). Fonte 4 (Delphi) **ausente** — SDD §0.1.
>
> ⚖️ **Força do veredito:** lane `PHP / Pest (Ponto · MySQL)` — **advisory**: fica vermelha
> visível, não bloqueia merge (SDD §8.1).
>
> **Status:** ✅ verde na lane · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ vermelho.

## Rastreabilidade

| UC | Caso de uso | Prio | Âncora | Teste | Status |
|----|-------------|------|--------|-------|--------|
| UC-INTCRE-01 | Registrar uma intercorrência cria o rascunho | must | `CU-PONTO-05` + US-PONTO-003 | `IntercorrenciaContratoTest` | ✅ verde na lane (predição de vermelho caducou) |
| UC-INTCRE-02 | A lista de colaboradores traz só os do meu empregador | must `[T0]` | `CU-PONTO-12` + ADR 0093 | `IntercorrenciaContratoTest` | ✅ verde na lane |
| UC-INTCRE-03 | A tela não promete enviar ao RH ao salvar | should | charter Anti-hooks + US-PONTO-003 | `IntercorrenciaContratoTest` | 🧪 sem veredito |
| UC-INTCRE-04 | O comprovante anexado vai para disco privado, só quem aprova baixa, e nada dele vai a log | must `[T0]` | `D-INTERC-ANEXO` ([W] 2026-09-14) + charter Non-Goals + LGPD Art. 11 + ADR 0093 | `IntercorrenciaContratoTest` | 🧪 sem veredito |
| UC-INTCRE-06 | Registrar ou editar intercorrência com colaborador de outro empregador é recusado | must `[T0]` | `CU-PONTO-12` + ADR 0093 | `IntercorrenciaContratoTest` | ⬜ contrato nasce no PR do lote 0.1 |

**[BACKLOG]:**

- ~~`[BACKLOG]` Anexar comprovante a uma intercorrência~~ — **RESOLVIDO 2026-09-29**, virou
  `UC-INTCRE-04`, com teste. O campo de arquivo entrou no `Create.tsx` e o download, no detalhe.
  Anexar a uma intercorrência **já criada** (no `Edit`) segue fora — o `update` ignora o arquivo.
- `[BACKLOG]` A classificação por IA (`POST /ponto/intercorrencias-ai/classify`) **sugere, nunca
  decide** — o estado só muda por ação humana (SDD §5.3 F4). Vira UC quando houver um contrato
  escrito sobre o que a sugestão pode e não pode fazer; hoje afirmar isso em teste seria derivar
  do código.
- ~~`[BACKLOG]` **Validação sem escopo de tenant**~~ — **RESOLVIDO 2026-12-22**, virou
  `UC-INTCRE-06`, com teste. O `UC-INTCRE-01` ficou verde, o caminho passou a ser observável, e a
  auditoria do Ponto mediu o defeito: `exists:ponto_colaborador_config,id` sem `business_id`.
---

## UC-INTCRE-01 · Registrar uma intercorrência cria o rascunho · `must`

- **Persona:** RH lançando o atestado que o colaborador entregou hoje. É a entrada do fluxo de
  aprovação — sem ela, a justificativa nunca chega à apuração e o dia vira falta.
- **Aceite:** Dado um colaborador do meu business · Quando envio o formulário com tipo, data e
  justificativa válidos · Então a intercorrência **fica gravada** no estado `RASCUNHO`.
- **Teste:** `Modules/Ponto/Tests/Feature/IntercorrenciaContratoTest.php` — `UC-INTCRE-01`.
- **Contrato:** `CU-PONTO-05` (SDD §6.2, *"a intercorrência nasce `RASCUNHO`"*) · US-PONTO-003
  (estados canon) · F4 (§5.3).
- **Achado que motiva (medido 2026-08-02 — cadeia completa, varredura contada):**
  o `business_id` **nunca é atribuído** no caminho de criação:

  | elo | o que faz com `business_id` |
  |---|---|
  | `IntercorrenciaRequest::rules()` | não declara a chave → `validated()` não a devolve |
  | `IntercorrenciaController@store` | passa `$request->validated()` cru |
  | `IntercorrenciaService::criar()` | seta `codigo`, `solicitante_id`, `estado` — **não** `business_id` |
  | `Intercorrencia::boot()::creating` | só gera o UUID |
  | trait `HasBusinessScope` | só adiciona o **scope de leitura**; não injeta no `creating` |
  | `observe()` no módulo | **0 ocorrências** (exit 1) |
  | migration | `business_id` **NOT NULL** + FK para `business`, **sem default** |

  O próprio Service **denuncia** que sabia: a linha do span usa `(int) ($dados['business_id'] ?? 0)`
  — o `?? 0` só existe porque a chave pode não vir.
- **Regressão que defende:** este é o `[must]` mais direto do módulo — **a feature não funciona**.
  E o SDD §5.3 F4 descreve o fluxo como se funcionasse, o SPEC marca US-PONTO-003 como
  implementada: a documentação e o código discordam, e **nenhum teste exercitava o `store()` por
  HTTP** para desempatar. É exatamente o buraco que o trio existe para fechar.
- **Nota de escrita:** o assert lê o **estado persistido** (a intercorrência existe, no estado
  `RASCUNHO`), não um status HTTP — assim vale para qualquer correção (injetar no Service,
  no `creating`, ou adicionar a chave ao FormRequest).
- **PREDIÇÃO: vermelho.** O veredito real vem da lane, não desta leitura (G-7).
- **Status: 🧪 vermelho ESPERADO.**

---

## UC-INTCRE-02 · A lista de colaboradores traz só os do meu empregador · `must` `[T0]`

- **Persona:** plataforma multi-tenant. O seletor de colaborador é onde nome e matrícula de
  pessoas aparecem — é a superfície mais direta de vazamento de PII do módulo.
- **Aceite:** Dado um colaborador ativo em **outro** business · Quando abro
  `/ponto/intercorrencias/create` · Então ele **não** aparece entre os selecionáveis; os do meu,
  sim.
- **Teste:** `IntercorrenciaContratoTest.php` — `UC-INTCRE-02`.
- **Contrato:** `CU-PONTO-12` (SDD §6.5) · US-PONTO-007 ·
  [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) · LGPD Art. 7º.
- **Regressão que defende:** o filtro do `create()` é triplo — `business_id`, `controla_ponto` e
  `desligamento IS NULL`. Os dois últimos são regra de negócio (só quem bate ponto pode ter
  intercorrência); o primeiro é Tier 0. Um refactor que "simplifique" a query mexendo nos três
  juntos derruba o isolamento sem sintoma visível na tela do próprio business.
- **Nota de teste:** biz=1 vs stub biz=99 — **nunca biz=4**
  ([ADR 0101](../../../../memory/decisions/0101-tests-business-id-1-nunca-cliente.md)). O stub
  precisa existir: sem ele o INSERT morre na FK e o caso não exerce isolamento (medido na run
  30778424885).
- **Status: 🧪 sem veredito.**

---

## UC-INTCRE-03 · A tela não promete enviar ao RH ao salvar · `should`

- **Persona:** RH lançando a intercorrência. Se a tela diz que o registro "será submetido ao RH",
  quem salva acha que já enviou — e a intercorrência fica parada em rascunho sem ninguém saber.
- **Aceite:** Dado o formulário de registro · Quando leio a descrição do card "Dados da
  ocorrência" · Então ela diz que salvar cria um **rascunho** e que submeter é feito depois, no
  detalhe — e **não** diz que os campos serão submetidos ao RH.
- **Teste:** `IntercorrenciaContratoTest.php` — `UC-INTCRE-03`.
- **Contrato:** [`Create.charter.md`](Create.charter.md) Anti-hooks — *"Salvar não dispara
  aprovação nem notifica o RH (submeter é ação separada no `Show`)"* · US-PONTO-003 (estados
  canon). Redação a partir do protótipo `prototipo-ui/cowork/Wagner/ponto-telas.jsx`
  (`FormIntercorrencia`).
- **Achado que motiva (medido 2026-09-28, `origin/main` @ e4289e688):** a descrição dizia
  *"Confirme/ajuste os campos. Eles serão submetidos ao RH para aprovação."* — o oposto do
  charter. Registro em `memory/requisitos/Ponto/intercorrencias-create-gap.md`.
- **Nota de escrita:** a copy vive no `.tsx` (não é prop Inertia), então o teste lê o fonte da
  página com as quebras de linha normalizadas. Controle positivo feito antes: o mesmo regex
  acusa a versão antiga e aceita a nova.
- **Status: 🧪 sem veredito.**

---

## UC-INTCRE-04 · O comprovante anexado vai para disco privado, só quem aprova baixa, e nada dele vai a log · `must` `[T0]`

- **Persona:** RH lançando o atestado que o colaborador entregou; depois, o aprovador que precisa ver
  a prova antes de abonar o dia. [W]: *"Atestado sem anexo é intercorrência sem prova."*
- **Aceite:** Dado um atestado em PDF/JPG/PNG · Quando o anexo ao registrar a intercorrência · Então
  o arquivo fica gravado em disco **fora do webroot**, sob o meu empregador, com nome aleatório, e
  vinculado à intercorrência; **quem aprova** baixa o arquivo íntegro; quem só acessa o Ponto vê que
  há comprovante mas recebe **403** ao tentar baixar; o comprovante de intercorrência de **outro**
  empregador responde **404**; e nem o caminho nem o nome do arquivo aparecem em log.
- **Teste:** `Modules/Ponto/Tests/Feature/IntercorrenciaContratoTest.php` — os dois `UC-INTCRE-04`
  (fluxo completo · outro empregador).
- **Contrato:** `D-INTERC-ANEXO` ([W] 2026-09-14, ATA bloco 4 linha 43: *"Trata como PII desde o
  primeiro commit"*) · charter Non-Goals (*"O anexo NÃO é público e NÃO entra em log"*) · LGPD Art. 11
  (dado de saúde) · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) ·
  `CU-PONTO-12` (404, não 403, para id alheio).
- **Regressão que defende — e as armadilhas medidas:**
  - **O disco `local` deste app é público:** `config/filesystems.php` aponta `local` para
    `public_path('uploads')`, servido pelo webserver. `Storage::put` sem disco, ou com `local`,
    publicaria o atestado por URL, sem login. O caso lê a raiz do disco configurado **antes** do
    `Storage::fake` e exige que ela esteja fora do `public_path()`. Default: `arquivos`
    (`storage/app/arquivos`), configurável em `pontowr2.intercorrencias.anexo_disk`.
  - **403 que parece permissão mas é middleware** (§5 2026-09-27): o usuário sem aprovação **abre o
    detalhe** (200) antes de tentar baixar — prova que o 403 vem da regra do comprovante.
  - **404 que parece isolamento mas é arquivo ausente:** no caso de outro empregador o arquivo existe
    e está vinculado; o admin tem a permissão de aprovação. Sobra só o isolamento.
  - **"Nada em log" por vácuo:** o caso exige que o registro emita log antes de afirmar que o
    caminho não aparece nele.
- **Decisão de técnica, registrada:** o comprovante **não** usa o backbone `Modules/Arquivos`
  (`HasArquivos`). Medido: o `ArquivosService::attach()` devolve o `Arquivo` **já existente** quando
  o MD5 repete no mesmo empregador (`dedupe()`), sem vinculá-lo ao novo dono — e o mesmo atestado
  cobrindo vários dias é caso comum. Usa a coluna `anexo_path`, que existe desde a migration de
  2026-04-18 para isso.
- **O que este caso NÃO cobre:** criptografia em repouso (o disco `arquivos` não cifra; o `vault` do
  `Modules/Arquivos` cifra) e anexar pelo `Edit`.
- **Status: 🧪 sem veredito.**

## UC-INTCRE-06 · Registrar ou editar intercorrência com colaborador de outro empregador é recusado · `must` `[T0]`

- **Persona:** o RH de uma empresa. O id do colaborador vem do corpo da requisição; quem monta o
  POST à mão escolhe qualquer número.
- **Aceite:** Dado um colaborador de **outro** empregador · Quando envio o registro (POST) ou a
  edição do meu rascunho (PUT) com o id dele · Então a validação recusa no campo
  `colaborador_config_id`, nada é gravado no colaborador alheio e o meu rascunho continua no meu
  colaborador. O mesmo corpo com o **meu** colaborador grava (controle no mesmo caso).
- **Teste:** `Modules/Ponto/Tests/Feature/IntercorrenciaContratoTest.php` — `UC-INTCRE-06`.
- **Contrato:** `CU-PONTO-12` + [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Regressão que defende:** a apuração busca intercorrência só pelo colaborador
  (`ApuracaoService`), e na fila o escopo por empresa não filtra. Uma intercorrência gravada no
  colaborador alheio entraria na apuração do outro empregador. Defesa em duas camadas:
  `Rule::exists(...)->where('business_id', <empresa da sessão>)` no `IntercorrenciaRequest`
  (vale para `store` e `update`) e conferência do par colaborador × empresa no
  `IntercorrenciaService::criar`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-INTCRE-05 · Depois das 21h, a intercorrência nasce com a data de hoje `[must]`
- **Persona:** quem registra a falta ou o atestado à noite.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando abro a tela · Então a data sugerida e a máxima são 20/12 (antes vinha 21/12, que o servidor recusa por ser futura).
- **Teste:** `tests/js/ponto-hoje-no-fuso-do-brasil.test.tsx` — `UC-INTCRE-05` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## Trilha do tempo
- 2026-09-28 · [CL] revalidado (bump `last_run`, thread 27): o #8076 mudou a copy do `Create.tsx`
  (tira a promessa de envio ao RH) e ampliou estes casos sem subir o `last_run`. Conferido contra o
  `Create.tsx` do `main`: 0 ocorrências de "submetido ao RH" e 1 de "Salvar cria um rascunho", que é
  o que o `UC-INTCRE-03` lê. Nesta data entra o `[BACKLOG]` do anexo (`D-INTERC-ANEXO`). O bump
  afirma "trio reconciliado com a tela nesta data", não "testes rodados na lane".
- 2026-09-29 · [CL] o anexo de comprovante foi construído e virou `UC-INTCRE-04` (campo no `Create`,
  download no `Show` só para quem aprova, rota `GET /ponto/intercorrencias/{id}/anexo`). O veredito
  vem da lane, não desta linha.

- 2026-12-22 · [W+C] lote 0.1 da auditoria do Ponto: nasce `UC-INTCRE-06` (isolamento na validação); o `[BACKLOG]` de validação sem tenant fecha.
- 2026-12-12 · revalidado na onda de usabilidade do Ponto (PR claude/ux-ponto): mudanças só de apresentação (header canon, rótulos acessíveis, confirmação no DS, feedback de erro no campo). Nenhum UC muda de aceite nem de status.
