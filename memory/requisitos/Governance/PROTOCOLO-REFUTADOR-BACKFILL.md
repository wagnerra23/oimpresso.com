---
id: requisitos-governance-protocolo-refutador-backfill
status: active
owner: "[W] Wagner"
module: Governance
updated_at: "2026-12-03"
---

# PROTOCOLO-REFUTADOR-BACKFILL — verificação adversarial de lotes IA (GT-G5)

> **Regra de ouro do backfill** ([plano-mãe SDD §1](../../sessions/2026-06-12-plano-reestruturacao-sdd-ondas-paralelas.md)): todo lote gerado por IA passa por refutação adversarial **ANTES** do merge. Sem entry no ledger, merge proibido.
> **REVOGADO em 2026-12-03 (owner [W]) — ver §1 e §2.7.** O resto deste protocolo (como fazer uma refutação, schema da entry, workflow `refutador-gt-g5`) fica como referência para quando o gerente/revisor decidir refutar.
> **Por quê:** com lotes IA preenchendo memória canônica em massa (anchors `Implementado em` nos 57 SPECs, BRIEFINGs destilados, filas de triage), um gerador que alucina envenena a fonte de verdade que todas as sessões futuras leem. O refutador é a vacina; o ledger é o registro auditável de que ela foi aplicada.

## 1. Escopo — o que é "PR-de-lote"

PR que **adiciona/modifica >10 arquivos em `memory/requisitos/**`** e cujo conteúdo foi gerado por IA em batch. Cobre os lotes das ondas SA-A5 (anchor-backfill), KL-E3 (BRIEFINGs destilados) e qualquer fila/triage gerada em massa. PRs pequenos (≤10 arquivos) ou 100% humanos não exigem entry — mas o scan PII (§4 item 5) é recomendado sempre.

> **Revogado pelo dono (2026-12-03 · owner [W]):** a regra de >10 arquivos deixou de valer porque cada regra agora fica em arquivo próprio; a refutação adversarial passa a ser decisão do gerente/revisor, não trava automática do CI. O passo `ledger-check … --enforce` saiu do Governance Gate; nenhum PR é barrado pela contagem de arquivos em `memory/requisitos/**`. O texto acima fica como registro histórico.

## 2. Protocolo (passo a passo, na ordem)

1. **Gerador** (Haiku/Sonnet) produz o lote e abre PR **draft**.
2. **Refutador** sobe em **sessão FRESCA** — zero contexto do gerador (outra sessão/worktree; NUNCA a mesma conversa, nem "continuar de onde parou"). Contexto compartilhado = refutador contaminado = refutação inválida.
3. **Modelo do refutador de TIER SUPERIOR ao do gerador** (ordem: haiku < sonnet < opus < fable/mythos). Ex.: gerador Opus 4.8 → refutador Fable 5. Igualdade de tier só é aceita quando o gerador já é o tier máximo disponível (não existe superior). _Endurecido 2026-07-01 (antes: ≥) — achado da [avaliação adversarial SDD 2026-07-01](../../sessions/2026-07-01-sdd-avaliacao-adversarial.md): refutação por modelo idêntico tem correlação de erros — gerador e refutador alucinam igual._
4. **Prompt adversarial canônico:** "Prove que este anchor/claim/BRIEFING está **ERRADO**. Busque evidência no código real em origin/main (paths, git log, testes) — não no texto do PR. Para cada item: CONFIRMADO ou REFUTADO + evidência (path/linha/commit)."
5. **Amostragem:** anchors (paths, `Implementado em`, US-ids) = **100%** dos itens; prosa destilada (BRIEFINGs, resumos) = **≥30%** dos arquivos do lote, seleção aleatória com seed declarada na evidência.
6. **Critério de aceite:** `backfill_error_rate = erros_confirmados / itens_verificados < 2%`. Se ≥2% → lote **REPROVADO inteiro**: volta pro gerador, corrige, e o refutador re-verifica o lote todo de novo (não só os itens errados — erro sistemático de prompt costuma estar espalhado).
7. **Entry no ledger** `governance/sdd-verification-ledger.json` adicionada no MESMO PR do lote, antes do merge. Ledger é **append-only** (corrigir = nova entry, nunca editar a antiga).
   > **Revogado pelo dono (2026-12-03 · owner [W]):** a regra de >10 arquivos deixou de valer porque cada regra agora fica em arquivo próprio; a refutação adversarial passa a ser decisão do gerente/revisor, não trava automática do CI. A entry deixa de ser exigida para o merge; quando a refutação for feita, registrá-la continua sendo o caminho (append-only, nenhuma entry existente é apagada), e `node scripts/governance/ledger-check.mjs --pr <N>` valida o formato dela.

## 3. Checklist do refutador (copiar pro artefato de evidência)

- [ ] Sessão fresca (sem nenhum contexto do gerador)
- [ ] Modelo de tier SUPERIOR ao gerador (haiku < sonnet < opus < fable/mythos; igualdade só no tier máximo)
- [ ] Amostra: 100% anchors / ≥30% prosa (seed da seleção aleatória declarada)
- [ ] Cada item verificado contra o código real em origin/main, não contra o diff
- [ ] Cada REFUTADO anotado com evidência (path + linha/commit + porquê)
- [ ] **Scan PII no diff** — repo é PÚBLICO: CPF (`\d{3}\.\d{3}\.\d{3}-\d{2}` e 11 dígitos crus), CNPJ (`\d{2}\.\d{3}\.\d{3}/\d{4}-\d{2}`), nomes de cliente do CRM, telefones, e-mails de cliente. O gitleaks do umbrella (`governance-gate-umbrella.yml` job `secret-scan`) cobre tokens/segredos, **NÃO cobre PII brasileira** — este item é grep manual obrigatório. Hits = 0 ou lote reprovado.
- [ ] `error_rate_pct` calculado e < 2
- [ ] Entry no ledger no mesmo PR, veredito + evidência preenchidos

## 4. Ledger — schema da entry

| Campo | Tipo | Regra |
|---|---|---|
| `pr` | integer | número do PR do lote |
| `lote_id` | string | ex.: `SA-A5-financeiro-01`, `KL-E3-briefings-02` |
| `data` | string | `"YYYY-MM-DD"` da refutação |
| `tipo` | enum | `anchors` \| `prosa` |
| `gerador` / `refutador` | string | contém `haiku`/`sonnet`/`opus`/`fable`/`mythos`; refutador de tier SUPERIOR ao gerador (igualdade só no tier máximo). **Gerador não-Anthropic:** ver §4.1 |
| `sessao_fresca` | boolean | tem que ser `true` |
| `amostra_pct` | number | `anchors` → 100; `prosa` → ≥30 |
| `itens_verificados` / `erros_confirmados` | integer | base do error_rate |
| `error_rate_pct` | number | aceite < 2 |
| `pii_scan` / `pii_hits` | boolean / integer | `true` / `0` obrigatórios |
| `evidencia` | string | path do artefato de refutação (session log ou comment do PR) |
| `veredito` | enum | `aprovado` \| `reprovado` |

### 4.1 Gerador NÃO-Anthropic (emenda 2026-07-30)

A escala de tiers do §2.3 só conhece modelos Anthropic. Um lote gerado por modelo de outro
vendor (Codex/GPT, Gemini, Llama…) caía em `rank(gerador) === 0` e era **reprovado
independentemente do veredito** — gate sem caminho honesto de abertura, cujo único "jeito
prático" era falsear o campo `gerador`. Regra que fabrica incentivo pra mentir no registro
é pior que regra ausente.

**O que a regra de tier protege é DECORRELAÇÃO**, não hierarquia por si: gerador e
refutador do mesmo modelo alucinam igual (avaliação 2026-07-01). **Vendor cruzado satisfaz
isso por construção** — treinos, tokenizadores e modos de falha distintos decorrelacionam
mais que `opus`-refuta-`opus`, que a regra já aceita no tier máximo.

Portanto:

| Gerador | Refutador exigido |
|---|---|
| Anthropic | tier SUPERIOR (igualdade só no tier máximo) — §2.3, inalterado |
| **Não-Anthropic reconhecido** (`codex`/`gpt-N`/`gemini`/`llama`/`mistral`/`grok`/`deepseek`/`qwen`) | **Anthropic de tier ALTO (≥ `opus`)** |
| String não reconhecida (nem Anthropic, nem vendor externo) | **reprova** — o campo não é terra de ninguém |

O refutador continua tendo que ser Anthropic de tier conhecido: não sabemos ranquear um
refutador externo, e afrouxar os dois lados de uma vez esvaziaria o campo.

Enforcement: `ledger-check.mjs` (`isExternal` + `MIN_RANK_VS_EXTERNAL`), com bite-test
pareado em [`ledger-check-external.test.mjs`](../../../scripts/governance/ledger-check-external.test.mjs)
— 10 casos, incluindo os controles negativos de que a regra Anthropic×Anthropic **não** foi
afrouxada e de que veredito/`error_rate` seguem barrando. Rodado no CI por
`governance-script-tests.yml`.

Origem: refutação GT-G5 rodada 2 do PR #5069 — o lote do Codex ficou preso por este defeito
de mecanismo, não por defeito do lote. A emenda **não** aprova aquele lote (ele segue
`reprovado` por 3 erros próprios); só devolve ao gate um caminho honesto de abertura.

### 4.2 Teto de política — "máximo disponível" é o que o projeto USA (emenda 2026-08-12)

O §2.3 sempre disse *"igualdade só quando o gerador já é o tier máximo **disponível**"*. O
`ledger-check` lia "disponível" como o `Math.max` da tabela — **fable**. Só que fable não
está disponível na prática: [W] o vetou por custo (2026-08-12, PR #5680). Com quase todo
lote nascendo de opus (23 das 87 entries deste ledger), a regra virava **insatisfazível**.

É o mesmo defeito de mecanismo que a §4.1 consertou pro gerador externo — gate sem
caminho honesto de abertura, cujo único "jeito prático" é falsear o campo `gerador`. E
vale repetir o que aquela emenda cravou: **regra que fabrica incentivo pra mentir no
registro é pior que regra ausente.**

Portanto o teto passa a ser **`opus`**: gerador opus + refutador opus é aceito.

**O que isto NÃO afrouxa** — e há controle negativo pra cada um em
[`ledger-check-external.test.mjs`](../../../scripts/governance/ledger-check-external.test.mjs)
(17 casos, todos verdes):

| caso | veredito |
|---|---|
| opus gera + opus refuta | **passa** (teto de política) |
| sonnet gera + sonnet refuta | reprova — igualdade abaixo do teto não vale |
| haiku gera + haiku refuta | reprova |
| opus gera + sonnet refuta | reprova — refutador abaixo do gerador |
| `sessao_fresca: false` | reprova — vale para opus×opus também |
| `veredito: reprovado` / `error_rate >= 2` | reprovam, como antes |

A linha que sustenta a emenda é a da própria §4.1: **o que a regra protege é
DECORRELAÇÃO, não hierarquia por si.** O tier é uma das metades; a outra é
`sessao_fresca` — refutador em contexto próprio, sem herdar nada do gerador — e essa
continua exigida e enforçada. Quando fable voltar a ser viável para uso rotineiro, o teto
sobe de volta com uma linha (`MAX_RANK`).

**Origem:** PR #5680. A refutação opus×opus rodada lá **encontrou defeito real** — 6
fósseis de `memory/modulos/` que o `guardaPerdaDeBranch()` protege e que um script de
remoção havia apagado. O lote foi reprovado, corrigido, e reaprovado numa segunda rodada
que ainda achou um conflito de merge em índice derivado. Ou seja: a decorrelação por
sessão fresca **funcionou na prática** no exato caso que motivou a emenda.

## 5. Enforcement — ledger-check.mjs

`node scripts/governance/ledger-check.mjs --pr <N> [--ledger <path>] [--json]`

- **Desde 2026-12-03 (revogação [W], §1):** não há gatilho por contagem nem modo `--enforce`, e o script não roda no CI. Ele só valida a entry registrada voluntariamente para o PR: sem entry → nada a validar (exit 0); entry válida → exit 0; entry com problema → exit 1.
- Valida TODAS as regras do §4 (modelo, amostra, error_rate, PII, sessão fresca, veredito).
- `--ledger <path>` existe pra simulação/selftest (GT-G6) sem tocar o ledger canônico; `--juiz-report` segue como medição (exit 0 sempre).
- _Histórico:_ nasceu advisory, foi promovido a `--enforce` no job umbrella em 2026-07-04 e removido em 2026-12-03.

## 6. Anti-gaming

- Refutador na mesma sessão do gerador = entry inválida (auto-atestado não vale).
- Amostra "aleatória" sem seed declarada = refazer.
- Editar entry antiga pra mudar veredito = violação append-only (diff do ledger é revisado como qualquer código).
- O ledger registra REPROVADOS também — taxa de reprovação é insumo da métrica `backfill_error_rate` do scorecard SDD (GT-G2).

## 7. Caminho executável do §2 — workflow `refutador-gt-g5` (2026-09-06)

O §2 acima é o protocolo; o que o **executa** é o workflow versionado
[`.claude/workflows/refutador-gt-g5.js`](../../../.claude/workflows/refutador-gt-g5.js)
(mesmo padrão dos irmãos `sdd-avaliador-processo.js` e `reguas-do-sistema.js`). Nasceu das
9 rodadas manuais do PR #6897 — evidências `memory/sessions/2026-09-06-refutacao-gt-g5-lote-6897*.md`;
a entry daquele PR no ledger (campo `trajetoria`) é o formato-alvo. Este parágrafo não
reescreve o §2: só diz **onde ele virou máquina** e o que a máquina faz por conta própria.

```
Workflow({ scriptPath: ".claude/workflows/refutador-gt-g5.js",
           args: { pr: <N>, base: "origin/main", tipo: "anchors", maxRodadas: 5,
                   gerador: "<modelo real do gerador> (Anthropic) — ...", resume: false } })
```

| Passo do §2 | O que o workflow faz por invocação (= UMA rodada) |
|---|---|
| §2.1 lote | agente mecânico lista `git diff --name-only <base>...HEAD -- memory/requisitos`; ≤10 arquivos → sai sem gastar refutador (piso de custo do workflow, não trava do CI; `args.forcar` roda mesmo assim) |
| §2.2 sessão fresca | **um** agente refutador por rodada, **sempre instância nova**, proibido de abrir `memory/sessions/*refutacao*`; se declarar que abriu, a rodada é descartada |
| §2.3 tier | modelo do refutador = o máximo disponível (`fable` por default — o `ledger-check` aceita igualdade gerador/refutador só no tier máximo) |
| §2.4 prompt | prompt adversarial canônico, itens 1–6: âncora existe em main · âncora não revogada no charter e lida pelo leitor real · Ação × veredito da prosa + afirmação sobre código com linha · célula íntegra · máquina derivada (`--check` com rc literal) · scan PII com controle positivo 7/7 |
| §2.5 amostra | `anchors` = 100%; `prosa` = ≥30% com seed determinística declarada (8 chars do HEAD sha) |
| §2.6 aceite | **calculado pela máquina** (`erros/itens`, < 2%, `pii_hits = 0`, controles 7/7) — o adjetivo do agente não vence a conta. Reprovado → devolve `refutados[{arquivo, item, evidencia}]` ao chamador e **PARA**: o conserto é do gerador/humano, o workflow **não edita o lote**; só repete quando reinvocado com `args.resume: true` (lê as rodadas já gravadas pelas caudas das evidências e roda a próxima; `maxRodadas` é o teto acumulado) |
| §2.7 ledger | aprovado → monta a entry no formato da do PR #6897 (`gerador`/`refutador` com modelo real, `sessao_fresca: true`, `trajetoria` com todas as rodadas), um agente mecânico faz o **append** e roda `node scripts/governance/ledger-check.mjs --pr <N>` (valida a entry; sem `--enforce` desde a revogação de 2026-12-03); a saída volta colada no resultado e a entry gravada é conferida campo a campo contra a montada |

Evidência de cada rodada: `memory/sessions/<data>-refutacao-gt-g5-lote-<pr>-r<N>.md`
(schema `session.schema.json`, sem valor em reais, termina num bloco `json` com o recibo).

**Custo (medido 2026-09-06):** ~330–400k tokens por rodada do refutador. Compensa só para
lote > 10 arquivos (piso de custo; desde 2026-12-03 nenhum PR é barrado pela contagem — refutar é decisão do gerente/revisor).

**Selftest hermético:** `node scripts/governance/refutador-gt-g5-workflow.test.mjs` embrulha o
arquivo vivo com um dublê de `agent()` (zero agentes/rede/git) e trava as partes puras (parse do
JSON do refutador, montagem da entry, `error_rate`) e o controle de fluxo (reprovado para sem
escrivão; aprovado registra; resume; teto). Roda em `governance-script-tests.yml`.
