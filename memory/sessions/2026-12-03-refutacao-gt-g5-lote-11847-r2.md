---
date: "2026-12-03"
topic: "Refutação adversarial GT-G5 rodada r2 do lote do PR #11847 (C4 clínica): 6 de 20 arquivos de memory/requisitos amostrados por seed, 177 itens, 2 refutados, scan PII zerado"
authors: ["C"]
prs: [11847]
outcomes:
  - "Amostra determinística (seed b8f54e4d, 6 de 20 arquivos, 30%) verificada item a item contra o código: 177 itens, 175 confirmados, 2 refutados (error_rate 1,13%)."
  - "Refutados: o DoD da US-CLIN-006 afirma números 'por semana' que o serviço só entrega para convites e aceites; o SCOPE de Associacoes registra as peças do C4 sem declarar a fronteira nova Associacoes → NucleoPaciente, que a catraca de acoplamento acusa como par novo."
  - "Scan PII nas 606 linhas adicionadas: 0 hits em 7 padrões, com os 7 controles positivos casando; árvore limpa depois da sondagem."
---

# Refutação GT-G5 · lote do PR #11847 · rodada r2

## TL;DR

Veredito pelo critério do protocolo: **aprovado** (error_rate 1,13% < 2% e PII 0), com **2 refutados** que voltam ao gerador. Foram 177 itens verificados em 6 arquivos amostrados; os dois erros estão em `memory/requisitos/Clinica/SPEC.md` (DoD da US-CLIN-006) e em `memory/requisitos/Associacoes/SCOPE.md` (fronteira nova não declarada). O workflow recalcula o veredito.

## Cabeçalho

| Campo | Valor |
|---|---|
| PR | #11847 (branch `gf/vivafibro-c4-clinica`) |
| HEAD | `b8f54e4d94` |
| Base | `origin/main` = `e6899fd65f` |
| Repo raso | `false` (`git rev-parse --is-shallow-repository`) |
| Sessão | fresca: instância nova, sem contexto do gerador nem de rodada anterior |
| Refutador | Claude Fable 5.2 (tier fable) |
| Evidência anterior aberta | não. O nome `memory/sessions/2026-12-03-refutacao-gt-g5-lote-11847-r1.md` apareceu na listagem `git diff --name-status` do PR; o arquivo não foi aberto. Nenhum handoff de hoje foi aberto. Corpo do PR e mensagens de commit não foram lidos. |
| Protocolo | `memory/requisitos/Governance/PROTOCOLO-REFUTADOR-BACKFILL.md` §1 a §6 (o §7 não foi lido) |

## Checklist do §3

- [x] Sessão fresca (sem nenhum contexto do gerador)
- [x] Modelo de tier superior ou igual no tier máximo (refutador fable; o gerador não é declarado no enunciado)
- [x] Amostra: prosa ≥ 30% dos arquivos, seed declarada (`b8f54e4d`); dentro de cada arquivo, 100% das afirmações do lote
- [x] Cada item verificado contra o código real, não contra o diff
- [x] Cada REFUTADO anotado com evidência (path + linha + porquê)
- [x] Scan PII no diff: 0 hits, 7 de 7 controles positivos
- [x] `error_rate_pct` calculado: 1,13 (< 2)
- [ ] Entry no ledger no mesmo PR: fora do mandato desta rodada (o enunciado proíbe escrever no ledger; `ledger-check.mjs --pr 11847` acusa a ausência, como esperado antes da entry)

## Escopo medido

`git diff --name-status origin/main...HEAD -- memory/requisitos` devolve 20 arquivos (5 `A`, 15 `M`), 606 linhas adicionadas. O PR inteiro tem 116 arquivos; o módulo `Modules/Clinica` e as peças novas de `Modules/NucleoPaciente` e `Modules/Associacoes` nascem neste mesmo PR.

**Regra de leitura das âncoras.** Os paths de `Modules/Clinica/**`, as peças novas do NucleoPaciente e do Associacoes e a ADR 0474 não existem em `origin/main` porque o PR é quem os cria (`git ls-tree origin/main` devolve vazio; `git ls-tree HEAD` devolve blob; status `A` no diff). Para esses, a âncora foi conferida na árvore do HEAD e no sha citado (`99cf2da`), e o conteúdo foi lido no código do HEAD. Tudo que o PR não cria foi medido em `origin/main` (serviço do C3, UCs de Sells e Fiscal, ADRs antigas, regeneração dos derivados numa worktree de `origin/main`). Controle negativo: `git ls-tree origin/main -- Modules/Clinica/NaoExiste.php` e o mesmo no HEAD devolvem 0 linhas.

**Seleção.** Ordenação por `sha1("b8f54e4d" + path)`, primeiros `ceil(0,30 × 20) = 6`:

| # | sha1 (prefixo) | Arquivo |
|---|---|---|
| 1 | `039facd7` | `memory/requisitos/Clinica/SPEC.md` |
| 2 | `05e4ec1e` | `memory/requisitos/NucleoPaciente/SUPERFICIE.md` |
| 3 | `0a574d18` | `memory/requisitos/NucleoPaciente/SPEC.md` |
| 4 | `0d10c0e8` | `memory/requisitos/Sells/_STATUS-GENERATED.md` |
| 5 | `161aab93` | `memory/requisitos/Fiscal/_STATUS-GENERATED.md` |
| 6 | `1988fa75` | `memory/requisitos/Associacoes/SCOPE.md` |

## Resultado por grupo

| Grupo | Itens | Confirmados | Refutados | Como mediu |
|---|---:|---:|---:|---|
| 1 · Âncora existe | 70 | 70 | 0 | `git ls-tree` em `origin/main` e no HEAD por path; `git cat-file -t 99cf2da` + `merge-base --is-ancestor`; `git diff --name-only 99cf2da HEAD -- <path>` (0 mudanças desde o carimbo); `git grep` dos UC-ids em `origin/main`; `git log origin/main --grep` do #11838 |
| 2 · Âncora não revogada e lida pelo leitor real | 7 | 6 | 1 | `validate.mjs` nos SPECs; `us_count` × `us_list` × cabeçalhos; `catalog-graph.mjs --check` e `--acoplamento --catraca` em HEAD e numa worktree de `origin/main`; `ancora.mjs` nas 6 telas da Clinica (todas declaram `n/a`; a amostra não cita protótipo, map.json nem `tela_viva`) |
| 3 · Prosa × código | 74 | 73 | 1 | leitura do controller, serviço, entidade, migration, config e teste de cada afirmação de DoD, no HEAD; serviço do C3 lido em `origin/main` |
| 4 · Célula íntegra | 16 | 16 | 0 | gramática `**Implementado em:**` pelo `anchor-lint`; `_STATUS-GENERATED` de Sells e Fiscal regenerados a partir de `origin/main` e comparados byte a byte com o arquivo do lote; contagens do SUPERFICIE somadas e conferidas com `git ls-tree -r` |
| 5 · Máquina derivada | 10 | 10 | 0 | `--check` de cada gerador, rc literal na seção de comandos |
| **Total** | **177** | **175** | **2** | |

Itens por arquivo: Clinica/SPEC 90 · NucleoPaciente/SPEC 35 · NucleoPaciente/SUPERFICIE 13 · Sells/_STATUS-GENERATED 9 · Fiscal/_STATUS-GENERATED 4 · Associacoes/SCOPE 16 · máquinas 10.

### O que foi confirmado, em resumo

- **Clinica/SPEC.md.** 25 paths (20 de implementação, 5 de teste) existem no HEAD e no sha `99cf2da`, sem mudança desde o carimbo; 5 ADRs relacionadas existem (a 0474 nasce no PR); `ConferenciaDoConselho` está em `origin/main` com os três métodos que `RegistroPeloConselho` chama. Os 18 `it()` de `Modules/Clinica/Tests/Feature/` e o teste de `e2e/c4-clinica-indicada.spec.ts` citam um id C4-01..C4-13, e os 13 ids estão cobertos. As fixtures usam `seededTenant()` e criam cada clínica por `POST /cadastro/profissional`. Dos DoD: empresa por `NovaEmpresa` com pacote de preço zero (`CriarClinica.php`), ficha com origem, plano e aceite, dono como Responsável técnico, mesmo aviso para convite inválido, recusas por `unique` e `accepted`; Hoje com indicados e atendidos, pendentes e plano; escrita exige permissão e conselho (`Atendimentos::bloqueioDeEscrita`); supervisionado nasce pendente; nota privada só do autor; `evolucao` e `nota_privada` com cast `encrypted`; 5 níveis em `clinica.niveis`; supervisor da mesma clínica (422); interesse com `firstOrCreate` e índice único por clínica e plano; painel só para `superadmin` e sem coluna de nome.
- **NucleoPaciente/SPEC.md.** `TAMANHO = 48`, `hash('sha256')`, `vivo()` + `lockForUpdate` no aceite, `convite_profissional_dias => 7`, `mascarar()`, contrato `EnviaConviteWhatsapp` ou e-mail; trigger `trg_np_compartilhamentos_guarda_UPDATE` (destino fixo e revogado não volta); 4 permissões; `LeituraCompartilhada::ler` relê `vigenteParaProfissional` a cada leitura e audita nas duas pontas; `FonteDoAssociado` devolve `Task` e `DocumentReference` sem binário; `np_contribuicoes` só com `escrever_plano`, com triggers de UPDATE e DELETE e `booted()` no model.
- **NucleoPaciente/SUPERFICIE.md.** Os 9 links novos existem no HEAD; 4 + 9 + 1 + 2 + 1 + 7 + 1 + 1 + 1 + 1 + 9 + 18 = 55 em 12 papéis; a árvore tem 54 arquivos nas raízes do módulo e o gerador soma o `SCOPE.md` (o mesmo +1 já existe em `origin/main`: 45 arquivos, 46 declarados).
- **Sells e Fiscal `_STATUS-GENERATED.md`.** O PR não toca Sells nem Fiscal; o arquivo do lote é idêntico ao que o gerador produz a partir de `origin/main`. `UC-SPRE-01..06` estão em `resources/js/Pages/Sells/Create.casos.md` e em 3 arquivos de teste de `origin/main`; `UC-FNFSE-16` e `-17` estão em `Fiscal/Nfse.casos.md` e em `NfseCockpitControllerTest.php`; o SPEC de Sells tem 74 cabeçalhos de US.
- **Associacoes/SCOPE.md.** As três linhas novas de `contains` descrevem o que o código faz: `convidar`, `alterar` (4 permissões), `revogar` e `acessos` no portal; a ficha devolve só `doPaciente` e `contribuicoes`; `FonteDoAssociado` está ligado ao contrato `FonteDoPaciente` no provider. `US-ASSOC-029` existe no SPEC do HEAD e não colide com id de `origin/main`.

## REFUTADOS

### R1 · `memory/requisitos/Clinica/SPEC.md` · US-CLIN-006, DoD (linhas 105 e 106)

- **Afirmação do lote:** "convites (enviados, aceitos, em aberto, vencidos), clínicas (total, ativas em 30 dias, por origem), autorizações e interesse, por semana".
- **O que o código diz:** `Modules/Clinica/Services/IndicacoesDaPlataforma.php` (linhas 25 a 56 no HEAD) devolve **totais** para convites, clínicas, compartilhamentos e interesse, e uma série `semanas` de 8 posições com **só duas chaves**: `convites` e `aceites`. `Indicacoes.tsx` (linhas 46 a 51) mostra a tabela "Últimas 8 semanas" com as colunas Convites e Aceites. O charter da tela separa as duas coisas: "Autorizações vigentes e interesse no plano de gestão; série das últimas 8 semanas" (`Indicacoes.charter.md` linha 26). O teste C4-13 só afirma `semanas` com 8 itens.
- **Por que é erro do lote:** como escrito, o DoD diz que clínicas, autorizações, interesse e os convites em aberto e vencidos saem por semana. Nenhum deles existe por semana no serviço. Quem derivar teste ou tela desse DoD vai cobrar um recorte que o código não tem. A leitura generosa ("e mais uma série semanal") exige palavras que a frase não traz.
- **Conserto sugerido:** dizer que os números são totais e que a série das últimas 8 semanas é de convites e aceites.

### R2 · `memory/requisitos/Associacoes/SCOPE.md` · frontmatter (`contains` linhas 8 a 10 × `not_contains` e `depends_on` linhas 35 a 44)

- **Afirmação do lote:** o SCOPE passa a registrar `PortalProfissionaisController`, `ProfissionaisDoAssociadoController` e `FonteDoAssociado` como peças do módulo, e mantém `depends_on: Arquivos, RecurringBilling, Financeiro` e o `not_contains` de antes.
- **O que o leitor real diz:** `node scripts/governance/catalog-graph.mjs --acoplamento` no HEAD imprime `⚠️ Associacoes → NucleoPaciente (7 imports · dado) Compartilhamento, Compartilhamentos, ConviteProfissional` entre os pares **não declarados**. `--acoplamento --catraca` lista `Associacoes>NucleoPaciente` como par **novo** no eixo import; o mesmo comando numa worktree de `origin/main` não lista esse par (lá a string `NucleoPaciente` aparece 0 vezes no SCOPE e o módulo não importa o núcleo). O par não está em `governance/module-coupling-baseline.json`, e o PR não toca `governance/`.
- **Por que é erro do lote:** o lote editou este SCOPE para registrar o C4 e deixou fora justamente a relação estruturada que o C4 cria. A única menção ao NucleoPaciente ficou dentro de uma linha de `contains`, campo que o `catalog-graph` não lê como declaração de fronteira. O mesmo lote declarou a delegação certa no SCOPE novo da Clinica (`not_contains`, "→ Modules/NucleoPaciente (porta única entre empresas, ADR 0474 D3..D5)"), então a convenção era conhecida. A própria mensagem da catraca dá o conserto neste arquivo: "declarar a delegação no `not_contains` do SCOPE.md do módulo de ORIGEM".
- **Ressalva:** a catraca é advisory e já sai com rc=1 em `origin/main` por 6 pares de import herdados (3 deles de Associacoes). O que se refuta aqui é só o par que este PR cria.

## Observações não contadas

1. **`NucleoPaciente/SPEC.md`, `status_nota` (linha 8).** O lote subiu a versão para 0.8.0 e o `us_count` para 11, mas a nota continua "US-NP-001 a 005 e 007 a 010 construídas (...); 006 a fazer", sem a US-NP-011. A frase segue verdadeira e nenhuma máquina lê esse campo no SPEC, por isso não contou; fica incompleta como resumo.
2. **`Clinica/SPEC.md`, US-CLIN-001 (linha 45).** "o link do convite abre enquanto vale e uma vez só": o `GET /convite/profissional/{token}` abre quantas vezes for pedido enquanto o convite está vivo; o que é único é o aceite (`Compartilhamentos::aceitar`). O verbo é frouxo, a propriedade existe.
3. **`Clinica/SPEC.md`, US-CLIN-005.** O cabeçalho cita C4-07 e C4-12, mas o "Testado em" lista só `ClinicaComercialContratoTest.php`; o teste C4-12 mora em `ClinicaConviteContratoTest.php`, que declara `@covers-us` só para a US-CLIN-001.
4. **"Lista fechada C4-01..C4-13 (aba Comercialização do plano)".** A lista não está no repositório (`git grep` de `C4-0x` em `origin/main -- memory` devolve 0 arquivos). Só a relação teste → id foi verificável.
5. **Fora da amostra, visto de passagem.** (a) A catraca também acusa `Clinica>NucleoPaciente` como par novo no eixo tabela (`DB::table('np_convites_profissional')` e `np_compartilhamentos` em `IndicacoesDaPlataforma.php`); o SCOPE da Clinica admite a dívida no corpo, e a mensagem da catraca diz que declarar no SCOPE não isenta esse eixo. (b) `Associacoes/SPEC.md` pula de US-ASSOC-027 para 029; `US-ASSOC-028` não existe no HEAD nem em `origin/main`. (c) `Clinica` e `NucleoPaciente` não têm `_STATUS-GENERATED.md` (`requisitos-status <Mod> --check` sai 1, "não existe"); em `origin/main` o NucleoPaciente também não tinha, então não é regressão. (d) `RegistroPeloConselho.php` ainda comenta "Enquanto o C3 não está no main", o que já não vale; é comentário de código, fora do lote.
6. **`anchor-lint` no SPEC do NucleoPaciente.** As 6 linhas fora da gramática (L96, L114, L146, L164, L184, L204) já existem em `origin/main` (L94 a L202); a linha nova da US-NP-011 casa a gramática.
7. **Corpo do PR não lido.** Por isso não foi possível conferir "arquivo que o PR diz ter regenerado mas não está no diff".

## Scan PII

Sobre as 606 linhas `+` de `git diff origin/main...HEAD -- memory/requisitos` (cabeçalhos `+++` excluídos). Cada padrão foi rodado também contra uma linha sintética que casa.

| Padrão | Hits | Controle positivo |
|---|---:|---|
| CPF pontuado | 0 | casou |
| CPF cru (11 dígitos isolados) | 0 | casou |
| CNPJ | 0 | casou |
| Telefone BR formatado | 0 | casou |
| Telefone cru (10 ou 11 dígitos isolados) | 0 | casou |
| E-mail | 0 | casou |
| Valor em reais (o símbolo da moeda seguido de dígito) | 0 | casou |

Controles: 7 de 7. Busca por nome de cliente ou pessoa (clientes piloto, time, tratamentos "Dr." e "Dra.") nas mesmas linhas: 1 casamento, a palavra "cliente" no título de uma US de RecurringBilling, sem nome próprio. Controle positivo dessa busca casou. `pii_hits` = 0.

## Comandos reproduzíveis

```bash
# base e lote
git rev-parse HEAD origin/main; git rev-parse --is-shallow-repository
git diff --name-status origin/main...HEAD -- memory/requisitos

# amostra
git diff --name-only origin/main...HEAD -- memory/requisitos | while read p; do
  printf '%s  %s\n' "$(printf '%s%s' 'b8f54e4d' "$p" | sha1sum | cut -d' ' -f1)" "$p"; done | sort | head -6

# âncoras (por path citado)
git ls-tree origin/main -- <path>; git ls-tree HEAD -- <path>; git ls-tree 99cf2da -- <path>
git diff --name-only 99cf2da HEAD -- <path>
git ls-tree origin/main -- Modules/LinhaCuidado/Services/Profissional/ConferenciaDoConselho.php
git grep -l 'UC-SPRE-0[1-6]' origin/main -- tests Modules e2e

# derivados regenerados a partir de origin/main
git worktree add --detach <scratch>/wt-main origin/main
(cd <scratch>/wt-main && node scripts/governance/requisitos-status.mjs Sells --write \
  && diff memory/requisitos/Sells/_STATUS-GENERATED.md <repo>/memory/requisitos/Sells/_STATUS-GENERATED.md)
git worktree remove --force <scratch>/wt-main

# R2
node scripts/governance/catalog-graph.mjs --acoplamento | grep 'Associacoes → NucleoPaciente'
node scripts/governance/catalog-graph.mjs --acoplamento --catraca
```

rc literal de cada máquina, no HEAD:

| Comando | rc |
|---|---:|
| `requisitos-status.mjs Sells --check` | 0 |
| `requisitos-status.mjs Fiscal --check` | 0 |
| `requisitos-status.mjs` com `--check` em Associacoes, Cliente, Financeiro, Fisio, RecurringBilling (fora da amostra) | 0 cada |
| `module-surface.mjs NucleoPaciente --check` (55 arquivos, sem drift) | 0 |
| `module-surface.mjs` com `--check` em Associacoes, Clinica, Whatsapp (fora da amostra) | 0 cada |
| `anchor-lint.mjs --check` nos 3 SPECs tocados (diff-aware, como no CI) | 0 |
| `anchor-lint.mjs --check-entry --check-covers --baseline governance/anchor-entry-baseline.json` nos 3 SPECs | 0 |
| `.github/scripts/validate-memory-schema.sh spec` nos 3 SPECs (erros: 0) | 0 |
| `scripts/memory-schemas/validate.mjs` em Clinica/SPEC e NucleoPaciente/SPEC | 0 cada |
| `doc-id-index.mjs --check-collisions` (0 colisão em 3194 ids) | 0 |
| `plans-index.mjs --check` | 0 |
| `deadlink-gate.mjs --check` | 0 |
| `catalog-graph.mjs --check` | 0 |
| `catalog-graph.mjs --acoplamento --catraca` (advisory; rc=1 também em `origin/main`; diferença do HEAD: `Associacoes>NucleoPaciente` no eixo import e `Clinica>NucleoPaciente` no eixo tabela) | 1 |
| `anchor-lint.mjs --check` full-tree (4 âncoras mortas herdadas, nenhuma nos módulos do lote) | 1 |
| `requisitos-status.mjs Clinica --check` e `NucleoPaciente --check` (arquivo não existe) | 1 cada |
| `ledger-check.mjs --pr 11847` (advisory; sem entry ainda) | 0 |

Árvore depois da sondagem: `git status --short` vazio antes de gravar esta evidência; a worktree de `origin/main` foi removida.

```json
{"itens_verificados": 177, "erros_confirmados": 2, "error_rate_pct": 1.13, "pii_hits": 0, "veredito": "aprovado"}
```
