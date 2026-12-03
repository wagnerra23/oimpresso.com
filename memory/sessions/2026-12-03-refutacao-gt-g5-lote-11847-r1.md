---
date: "2026-12-03"
topic: "Refutação GT-G5 rodada r1 do lote do PR 11847 (C4 Clínica) — 5 de 15 arquivos de memory/requisitos amostrados, 202 itens, 16 refutados, lote reprovado"
authors: ["C"]
prs: [11847]
outcomes:
  - "Lote REPROVADO na r1 — 16 erros em 202 itens (7,92%), acima do teto de 2% do protocolo; scan PII com 0 hits e 7 de 7 controles positivos"
  - "5 causas-raiz — C2 dado como ainda em PR com o C2 já no main; 8 US done listadas como todo no backlog gerado; prefixo público do SCOPE não lido pelo catalog-graph; fronteira 'lê só por LeituraCompartilhada' contradita por DB::table; pendência de conta existente contradita pela validação"
  - "Fora da amostra (não contado) — as 8 âncoras novas citam verificado@4db4c39, sha que não existe no repo local nem na API do GitHub"
---

# Session log 2026-12-03 — Refutação GT-G5 · lote do PR #11847 · rodada r1

## TL;DR

Veredito **reprovado**. 202 itens verificados na amostra (5 de 15 arquivos, seed `99cf2da9`), **16 refutados** → `error_rate` **7,92%** (teto do protocolo: < 2%). PII: 0 hits, 7/7 controles positivos. Os 16 erros saem de 5 causas-raiz; a maior (12 itens) é o backlog gerado listar como `todo` as 8 US que o SPEC do próprio lote declara `done`.

## Cabeçalho

| Campo | Valor |
|---|---|
| PR | #11847 (branch `gf/vivafibro-c4-clinica`) |
| HEAD | `99cf2da98b7546c5c9cdf7992b636dfdd7d7b175` |
| Base | `origin/main` = `64556a0b44aee7f4adae02ef06853d68fb98a551` |
| Repo raso | `false` (`git rev-parse --is-shallow-repository`) |
| Sessão | fresca — sem contexto do gerador nem de rodada anterior; nenhum `memory/sessions/*refutacao*` e nenhum `memory/handoffs/` de hoje foi aberto; corpo do PR e mensagens de commit não foram usados como prova |
| Refutador | Fable 5.2 (`claude-fable-5-2`) |
| Gerador | não informado a esta sessão |
| Tipo do lote | prosa |
| Evidência pré-existente | o arquivo desta evidência não existia antes desta rodada |

## §3 Checklist do refutador

- [x] Sessão fresca (sem nenhum contexto do gerador)
- [x] Modelo de tier SUPERIOR ao gerador — refutador no tier `fable`, o mais alto da escala; o gerador não foi informado a esta sessão, o orquestrador confere no ledger
- [x] Amostra: ≥30% prosa — 5 de 15 arquivos (33,3%), seed `99cf2da9`, ordem por `sha1(seed + path)`
- [x] Cada item verificado contra o código real, não contra o diff — ver a ressalva de método abaixo
- [x] Cada REFUTADO anotado com evidência (path + linha/commit + porquê)
- [x] Scan PII no diff — 7 padrões, 7 controles positivos casando, 0 hits
- [ ] `error_rate_pct` calculado e < 2 — calculado: **7,92** (não passa)
- [ ] Entry no ledger — não escrita por esta sessão (instrução da rodada: o refutador não escreve no ledger)

**Ressalva de método (origin/main × HEAD).** O PR cria o módulo `Modules/Clinica` inteiro, então nenhuma âncora dele existe em `origin/main` por construção (`git ls-tree origin/main -- Modules/Clinica/...` vazio para as 50 âncoras do `Clinica/SUPERFICIE.md`). Para esses paths a existência foi medida na árvore do HEAD (`git ls-tree HEAD`), e está declarado item a item na tabela. Tudo o que o lote afirma sobre o que **já estava** no main (C2, C3, `ConferenciaDoConselho`, ADR 0472, módulos vizinhos) foi medido em `origin/main`.

## Escopo medido

`git diff --name-status origin/main...HEAD -- memory/requisitos` devolve 15 arquivos (5 `A` em Clinica/Associacoes, 10 `M`), igual à lista do enunciado.

Amostra — `ceil(15 × 0,30) = 5`, primeiros por `sha1("99cf2da9" + path)`:

| # | sha1 (prefixo) | Arquivo | Como foi contado |
|---|---|---|---|
| 1 | `0b368744` | `memory/requisitos/Clinica/BRIEFING.md` | arquivo inteiro (novo) |
| 2 | `1d08944a` | `memory/requisitos/Clinica/SUPERFICIE.md` | arquivo inteiro (novo) |
| 3 | `4e17d50b` | `memory/requisitos/_BACKLOG-GENERATED.md` | só o delta do lote (linhas novas/alteradas; blocos apenas reordenados não contam) |
| 4 | `56c9861e` | `memory/requisitos/Clinica/SCOPE.md` | arquivo inteiro (novo) |
| 5 | `62ca5218` | `memory/requisitos/Associacoes/SUPERFICIE.md` | só o delta do lote |

Os 10 arquivos fora da amostra não entram na conta. O que apareceu neles de passagem está em "Observações não contadas".

## Itens por grupo

| Grupo | Itens | Confirmados | Refutados | Como mediu |
|---|---:|---:|---:|---|
| 1 · Âncora existe | 96 | 96 | 0 | `git ls-tree origin/main` e `git ls-tree HEAD` por path (script que resolve cada link relativo); controle negativo com path inexistente devolveu vazio. 7 no BRIEFING, 50 no SUPERFICIE da Clinica, 33 no SCOPE, 6 no delta do SUPERFICIE de Associacoes |
| 2 · Lida pelo leitor real | 16 | 15 | 1 | `scripts/memory-schemas/validate.mjs` no BRIEFING; `catalog-graph.mjs` (`memory/governance/catalog.json`) chave a chave contra o frontmatter do SCOPE: `module`, 8 `contains`, 3 cross-refs de `not_contains`, 3 `url_prefixes`. Charters das 6 telas declaram `related_prototype: n/a` (`ancora.mjs Clinica/Hoje` confirma "declaração legítima") — não há protótipo a conferir |
| 3 · Prosa × código | 78 | 63 | 15 | leitura de rotas, controllers, services, config e testes do módulo; `git log origin/main --grep` para C2/C3; recontagem independente da árvore para os totais dos dois SUPERFICIE; leitura do parser do `tasks-index-generate.mjs` |
| 4 · Célula íntegra | 8 | 8 | 0 | título e prioridade das 8 US novas do backlog iguais ao heading do SPEC; sem pipe cortando célula |
| 5 · Máquina derivada | 4 | 4 | 0 | `module-surface.mjs Clinica --check` rc=0 · `module-surface.mjs Associacoes --check` rc=0 · `tasks-index-generate.mjs --check` rc=0 · `catalog-graph.mjs --check` rc=0 |
| **Total** | **202** | **186** | **16** | |

Outros `--check` rodados (informativos, fora da conta): `module-surface --all --check` rc=0 · `requisitos-status Associacoes --check` rc=0 · `requisitos-status Clinica --check` rc=1 e `NucleoPaciente --check` rc=1 (o `_STATUS-GENERATED.md` não existe nesses dois; o arquivo é opt-in, 20 de 78 módulos no main) · `plans-index --check` rc=0 · `doc-id-index --check-collisions` rc=0 · `doc-id-index --check` rc=1 e `anchor-lint --check` rc=1 **também em `origin/main`** (medido num worktree temporário; a lista de dead/zombie é idêntica nas duas árvores) · `memory-health` rc=0 (0 fail) · `validate-memory-schema.sh spec` nos 3 SPECs rc=0.

## REFUTADOS

### E01 — `Clinica/BRIEFING.md` · `status_nota` diz que o C2 segue em PR

- **Afirmação (linha 5):** "O C3 (#11838) já está no main; o C2 (#11836) segue em PR."
- **O que origin/main diz:** o tip de `origin/main` é o próprio merge do C2 — `64556a0b44 feat(associacoes): portal do associado … (C2 · US-ASSOC-027) (#11836)`, committer date 2026-12-03 02:34Z. `git log origin/main --grep='#11836'` devolve esse commit (controle: a mesma sonda acha o `#11838` em `20a8e2bd06`).
- **Por que é erro do lote:** o BRIEFING foi editado pela última vez em `424ecf2a75` (02:19Z), o C2 entrou no main às 02:34Z e a branch mergeou o main às 02:52Z (`99cf2da98b`) sem atualizar a frase. O arquivo carimba `updated_at: 2026-12-03` com um fato que já era falso no HEAD.

### E02 — `Clinica/BRIEFING.md` · pendência "hoje cria conta nova na clínica"

- **Afirmação (linha 29):** "Profissional que já tem conta (C3) aceitando convite: hoje cria conta nova na clínica."
- **O que o código diz:** `Modules/Clinica/Http/Controllers/CadastroProfissionalController.php:65-66` valida `unique:users,email` e `unique:users,username`; a mensagem da linha 74 é "Este e-mail já tem cadastro. Use \"Esqueci a senha\" na tela de entrada." A rota do convite está sob o middleware `guest` (`Modules/Clinica/Routes/web.php:26-29`), então quem entra na conta que já tem não abre o link.
- **Por que é erro do lote:** o profissional com conta, usando o e-mail dele, é **recusado** — o sistema não cria conta nova. Só nasce outra conta se ele informar outro e-mail e outro usuário, o que a frase não diz. O SPEC do mesmo lote (US-CLIN-001, DoD) registra "e-mail ou usuário repetido … são recusados".

### E03 — `Clinica/SCOPE.md` · `url_prefixes` com dois prefixos num item

- **Afirmação (linha 23):** `- /cadastro/profissional e /convite/profissional/{token} (públicas)`
- **O que o leitor real faz:** `scripts/governance/catalog-graph.mjs` (`apiPrefixFrom`, linhas 169-173) fica só com o 1º token de cada item. `memory/governance/catalog.json` tem `api:/cadastro/profissional`, `api:/clinica` e `api:/clinica-plataforma/indicacoes` para o módulo, e **zero** nó `api:/convite…` (`grep -c '"api:/convite'` = 0).
- **Por que é erro do lote:** a rota pública do convite (`Modules/Clinica/Routes/web.php:28`) está declarada no SCOPE numa forma que o consumidor não lê; o grafo derivado, que o PR regenerou, não a conhece.

### E04 — `Clinica/SCOPE.md` · Fronteira "a clínica lê só por `LeituraCompartilhada`"

- **Afirmação (linhas 38-39):** "O que é do paciente (convite, autorização, o que ele liberou) é do NucleoPaciente; a clínica lê só por `LeituraCompartilhada` …"
- **O que o código diz:** `Modules/Clinica/Services/IndicacoesDaPlataforma.php:25` lê `np_convites_profissional` e as linhas 51-52 leem `np_compartilhamentos`, as três por `DB::table`, sem passar por serviço do NucleoPaciente. Além disso `ClinicaController.php:41` lê as autorizações por `Compartilhamentos::daClinica` e `CadastroProfissionalController.php:38` lê o convite por `ConvitesProfissionais::resolver` — nenhum dos dois é `LeituraCompartilhada`.
- **Confirmação por máquina:** `catalog-graph.mjs --acoplamento --catraca` (rc=1) lista `Clinica>NucleoPaciente` no eixo tabela ("3 toques · runtime=3 · np_compartilhamentos, np_convites_profissional"). O par **não** aparece na mesma catraca rodada em `origin/main` — é novo deste PR.
- **Por que é erro do lote:** o "só" é falso para convite e autorização. O `not_contains[0]` do mesmo arquivo ("porta única entre empresas") carrega a mesma afirmação; contado uma vez.

### E05 — `_BACKLOG-GENERATED.md` · cabeçalho "1236 tarefas abertas em 73 módulos"

- **Afirmação (linha 5):** 1236 abertas em 73 módulos (antes: 1228 em 72).
- **O que a prosa do lote diz:** as 8 US que compõem o delta (US-CLIN-001 a 006, US-ASSOC-029, US-NP-011) têm `status: done` na linha de metadados do SPEC (`Clinica/SPEC.md:43,57,68,81,92,103`; diffs de `Associacoes/SPEC.md` e `NucleoPaciente/SPEC.md`).
- **Mecanismo:** `scripts/governance/tasks-index-generate.mjs:68-73` lê a linha `> …` só se ela for a **primeira linha não-vazia** depois do heading ("primeira não-vazia decide"). Nas 8 US novas a primeira linha é `**Implementado em:**`; a linha `>` vem depois e não é lida → `status` cai no default `todo`, `owner` em `—`, prioridade vazia.
- **Por que é erro do lote:** o derivado inverte o veredito da prosa. Com a meta lida, o número ficaria em 1228 e Clinica não entraria no índice. A forma que o leitor entende está no mesmo arquivo, 10 linhas acima da US nova: `US-ASSOC-027` tem a linha `>` logo abaixo do heading e sai como `review`.

### E06 — `_BACKLOG-GENERATED.md` · linha do índice `Associacoes | 19 | 0 | 6 | 0 | 3`

Mesmo mecanismo do E05. A US-ASSOC-029 (`done` no SPEC) conta como aberta; pela prosa a linha é 18 abertas e 2 em todo/backlog.

### E07 — `_BACKLOG-GENERATED.md` · linha do índice `NucleoPaciente | 11 | 0 | 0 | 0 | 11`

Mesmo mecanismo. A US-NP-011 (`done` no SPEC) soma 1 às abertas.

### E08 — `_BACKLOG-GENERATED.md` · linha do índice `Clinica | 6 | 0 | 0 | 0 | 6`

Mesmo mecanismo. As 6 US do módulo estão `done` no SPEC; a linha inteira não existiria.

### E09 — `_BACKLOG-GENERATED.md` · `US-ASSOC-029` sob `### todo`

SPEC: `> owner: wagner · priority: p0 · status: done`, e o Histórico do mesmo SPEC diz "US-ASSOC-029 done". A linha do backlog sai em `todo` e sem o sufixo `_(p0 · @wagner)_` que as vizinhas têm.

### E10 — `_BACKLOG-GENERATED.md` · `US-NP-011` sob `### todo`

SPEC: `status: done` (US-NP-011, linha de metadados após `**Testado em:**`).

### E11 — `_BACKLOG-GENERATED.md` · `US-CLIN-001` sob `### todo`

`Clinica/SPEC.md:43` — `status: done`.

### E12 — `_BACKLOG-GENERATED.md` · `US-CLIN-002` sob `### todo`

`Clinica/SPEC.md:57` — `status: done`.

### E13 — `_BACKLOG-GENERATED.md` · `US-CLIN-003` sob `### todo`

`Clinica/SPEC.md:68` — `status: done`.

### E14 — `_BACKLOG-GENERATED.md` · `US-CLIN-004` sob `### todo`

`Clinica/SPEC.md:81` — `status: done`.

### E15 — `_BACKLOG-GENERATED.md` · `US-CLIN-005` sob `### todo`

`Clinica/SPEC.md:92` — `status: done`.

### E16 — `_BACKLOG-GENERATED.md` · `US-CLIN-006` sob `### todo`

`Clinica/SPEC.md:103` — `status: done`.

## Observações não contadas

1. **O mecanismo do E05–E16 é pré-existente no main.** Em `origin/main` há 189 US em 10 módulos (Whatsapp 48, Fisio 35, Sells 23, Infra 22, Jana 22, DiagnosticoFibro 17, Producao 10, NucleoPaciente 9, Fiscal 2, NFSe 1) com `**Implementado em:**` antes da linha `>` e `status: done` nela — o backlog do main já as lista como abertas. O lote acrescenta 8 casos ao mesmo padrão; o `--check` do gerador fica verde porque confere gerado × commitado, não gerado × prosa. Contei como erro do lote porque o derivado contradiz o SPEC do próprio lote; se o dono preferir tratar como dívida do gerador, a conta sem essa causa-raiz é 4 em 190 (2,11%), ainda acima do teto.
2. **Contagem por causa-raiz:** 5 causas em 202 itens = 2,48%.
3. **`verificado@4db4c39` não existe** (fora da amostra — SPECs de Clinica, Associacoes e NucleoPaciente). As 8 âncoras `**Implementado em:**` novas citam esse sha. `git cat-file -t 4db4c39` → "Not a valid object name"; a API do GitHub responde 422 "No commit found for SHA"; controle positivo (`20a8e2bd06`) resolve nos dois. O `anchor-lint` não confere a existência do sha (dá `Clinica 100`).
4. **`NucleoPaciente/SPEC.md`** (fora da amostra): `version` subiu para 0.8.0 e o Histórico ganhou a entrada de 2026-12-03, mas `last_updated` continua `"2026-11-30"`.
5. **`Associacoes/SPEC.md`** (fora da amostra): a entrada nova do Histórico é "v1.10", depois de "v2.2"; o frontmatter segue `version: "2.2"` e `last_updated: "2026-12-02"`.
6. **Catraca de acoplamento, eixo import:** o par `Associacoes>NucleoPaciente` também é novo deste PR (ausente na catraca do main). O `Associacoes/SCOPE.md` está fora da amostra.
7. **`Clinica/SCOPE.md` não declara `db_tables_owned`** — a migration cria `clinica_clinicas`, `clinica_membros`, `clinica_atendimentos` e `clinica_interesses`. O catálogo deriva o dono pela migration, então não contei.
8. **ADR 0474 D3** ("Porta única: `Compartilhamentos`") é contradita pelo mesmo `DB::table` do E04. A ADR está em `memory/decisions/`, fora do lote.
9. **Comentários de código defasados** (fora do lote): `RegistroPeloConselho.php:11-12` e o comentário novo do `e2e-gate.yml` ainda falam do C3 "enquanto não está no main".
10. A sonda de nomes de cliente imprimiu o rc do `cut`, não do `grep`; a ausência de hits vale pela saída vazia somada ao controle positivo, que casou.

## Scan PII

Sobre as 608 linhas `+` de `git diff origin/main...HEAD -- memory/requisitos` (64.810 bytes; rc=0).

| Padrão | Hits | Controle positivo |
|---|---:|---|
| CPF pontuado | 0 | casa |
| CPF cru (11 dígitos isolados) | 0 | casa |
| CNPJ | 0 | casa |
| Telefone BR formatado | 0 | casa |
| Telefone cru (10–11 dígitos) | 0 | casa |
| E-mail | 0 | casa |
| Valor em reais (símbolo da moeda seguido de dígito) | 0 | casa |

Controles: 7 de 7. Cada padrão rodou também contra uma linha sintética que o contém; as linhas sintéticas ficaram no scratchpad da sessão, fora do repo. Nomes de cliente do CRM: 0 hits (lista de nomes conhecidos + varredura de pares de palavras capitalizadas, que só devolveu "ódulo Clinica" e "Site Home").

## Comandos reproduzíveis

```bash
# escopo e amostra
git diff --name-status origin/main...HEAD -- memory/requisitos
for f in $(git diff --name-only origin/main...HEAD -- memory/requisitos); do
  printf '%s  %s\n' "$(printf '%s' "99cf2da9$f" | sha1sum | cut -d' ' -f1)" "$f"; done | sort | head -5

# E01
git log origin/main --oneline --grep='#11836'
git log -1 --format='%H %cd' --date=iso origin/main
git log --format='%h %cd %s' --date=iso-strict -3 -- memory/requisitos/Clinica/BRIEFING.md

# E02
sed -n 60,79p Modules/Clinica/Http/Controllers/CadastroProfissionalController.php
sed -n 26,32p Modules/Clinica/Routes/web.php

# E03
sed -n 169,173p scripts/governance/catalog-graph.mjs
grep -c '"api:/convite' memory/governance/catalog.json

# E04
grep -n "DB::table('np_" Modules/Clinica/Services/IndicacoesDaPlataforma.php
node scripts/governance/catalog-graph.mjs --acoplamento --catraca   # rc=1; comparar com a mesma chamada num worktree de origin/main

# E05–E16
sed -n 60,75p scripts/governance/tasks-index-generate.mjs
grep -n -A6 '^### US-CLIN-00' memory/requisitos/Clinica/SPEC.md
git show origin/main:memory/requisitos/Associacoes/SPEC.md | grep -n -A3 '^### US-ASSOC-027'

# máquina derivada
node scripts/governance/module-surface.mjs Clinica --check
node scripts/governance/module-surface.mjs Associacoes --check
node scripts/governance/tasks-index-generate.mjs --check
node scripts/governance/catalog-graph.mjs --check

# observação 3
git cat-file -t 4db4c39
gh api repos/wagnerra23/oimpresso.com/commits/4db4c39
```

Árvore depois das sondagens: `git status --short` vazio antes de gravar esta evidência; o worktree temporário de `origin/main` foi removido.

```json
{"itens_verificados": 202, "erros_confirmados": 16, "error_rate_pct": 7.92, "pii_hits": 0, "veredito": "reprovado"}
```
