---
date: "2026-12-10"
topic: "Diagnóstico medido do contexto de boot de uma sessão Claude Code no oimpresso: de onde vêm os tokens e como reduzir"
authors: ["C"]
outcomes:
  - "Tabela ranqueada fonte × tokens × % medida em origin/main 2362438e7d (chars/4, recibo por comando)"
  - "12 propostas com economia estimada; nenhuma aplicada (diagnóstico primeiro, implementação só com aprovação [W])"
related_adrs:
  - "0492-proibicoes-boot-sem-limites-das-lapides"
  - "0376-sec5-derivado-limite-no-contexto-arqueologia-na-fonte"
  - "0256-knowledge-survival-meia-vida-catraca-sentinela"
---

# Diagnóstico do contexto de boot

## TL;DR

Medi o que entra no início de uma sessão neste repo. O que o repo e a conta controlam soma **~65 mil tokens**, e **57% disso vem de duas fontes**: o `proibicoes-essencial.md` (25,3k tok) e a listagem de agents com `<example>` longos (11,8k tok). O resto é o próprio prompt do app (ferramentas do navegador, Artifact etc.), que o repo não controla e não medi.

Juntas, as propostas P1 a P6 cortam **~28 mil tokens por sessão** (~43% da parte controlável) sem tirar nenhuma regra Tier 0 do boot. A maior delas (P1, índice de lápides, 9,4k) reabre uma decisão da ADR 0492 e é decisão do [W].

Base: worktree em `origin/main` = `2362438e7d` (0 commits atrás, medido com `git rev-list --count HEAD..origin/main`). Tokens = chars/4 (PT-BR com acento tokeniza um pouco pior, então os números são piso).

## 1. Tabela medida (ranqueada)

| # | Fonte | Chars | ~Tokens | % do controlável | Como medi |
|---|---|---:|---:|---:|---|
| 1 | `@memory/proibicoes-essencial.md` | 101.101 | 25.275 | 39% | `readFileSync().length` |
| 1a | ↳ índice das 263 lápides | 37.658 | 9.415 | 14% | linhas `^- 20\d\d-` |
| 1b | ↳ seção "Ambiente" (o bullet CT 100 sozinho tem 6.593) | 12.285 | 3.071 | 5% | split por `## ` |
| 1c | ↳ "Sempre fazer" (inclui a emenda `gh pr checks`) | 8.358 | 2.090 | 3% | idem |
| 1d | ↳ demais seções | 42.800 | 10.700 | 17% | idem |
| 2 | Listagem de **agents** (28 descriptions, 19 com `<example>`) | 47.103 | 11.776 | 18% | frontmatter `description` de `.claude/agents/*.md` |
| 3 | Listagem de **skills** (77 do repo + plugins) | ~24.000 | ~6.000 | 9% | **estimado**: o app corta a listagem por orçamento; o repo tem 49.167 chars de description, e só ~20 skills aparecem com description no prompt |
| 4 | MCP: nomes de tools deferidas + instruções de servidor | ~20.000 | ~5.000 | 8% | **estimado** contando o próprio prompt (~270 nomes; instruções do computer-use ~4,5k chars; instruções do oimpresso aparecem 2×) |
| 5 | `@memory/how-trabalhar.md` | 16.701 | 4.175 | 6% | `length` |
| 6 | `CLAUDE.md` (corpo) | 14.128 | 3.532 | 5% | `length` |
| 7 | Hooks SessionStart (soma) | 17.654 | ~3.000 | 5% | stdout de cada hook rodado com payload `SessionStart` (detalhe abaixo) |
| 8 | Auto-mem `~/.claude/projects/D--oimpresso-com/memory/MEMORY.md` | 7.743 | 1.936 | 3% | `length` (só lido) |
| 9 | `@memory/what-oimpresso.md` | 7.400 | 1.850 | 3% | `length` |
| 10 | `@memory/regras-time.md` | 3.456 | 864 | 1% | `length` |
| 11 | `@memory/why-oimpresso.md` | 3.384 | 846 | 1% | `length` |
| 12 | `.claude/rules/README.md` (carrega sempre: **não tem `paths:`**) | 2.983 | 746 | 1% | `head -6 \| grep -c '^paths:'` = 0 |
| | **Total controlável** | | **~65.000** | 100% | |

### Hooks SessionStart (10 declarados em `.claude/settings.json`)

| Hook | stdout | ~Tok | ms | Observação |
|---|---:|---:|---:|---|
| `handoff-inline` | 8.027 B (11.386 B no checkout principal) | 2.007 | 152 | No boot da sessão-mãe passou do limite do app: virou **preview de 2 KB + caminho de arquivo**. O que entra é ~600 tok e o resto **não chega ao modelo** |
| `licoes-code-two-strikes` | 2.971 B | 743 | 164 | 16 classes listadas a cada sessão |
| `brief-fetch-curl` | 2.403 B | 601 | **4.672** | o mais lento do boot |
| `loop-fechar-check --manifest regime` | 2.034 B | 509 | 142 | |
| `tier-a-banner` | 1.521 B | 380 | 142 | repete o que o `CLAUDE.md` já lista |
| `loop-fechar-check` | 698 B | 175 | 143 | |
| `git-base-freshness-guard` | 0 B aqui; ~1,1 KB em checkout atrasado | 0–280 | 1.153 | |
| `check-skills-fresh` · `ds-preview-materialize` · `hook-bites --heartbeat` | 0 B | 0 | ~150 cada | `check-skills-fresh` escreve 428 B em stderr |

Por prompt (não só no boot): dos 5 hooks `UserPromptSubmit`, só o `design-agente-ativa` imprime (1.057 B). Ele **disparou no prompt desta tarefa**, que não é de design.

### MCP

| Servidor | Tools | Observação |
|---|---:|---|
| `oimpresso` (`.mcp.json`) | 47 | |
| `Oimpresso MCP — Wagner` (conector claude.ai) | 15 | **mesmo servidor, duplicado**: os 15 nomes e as instruções aparecem duas vezes |
| `laravel-boost` | 0 | falha em worktree (`CONNECTION_CLOSED`): `BOOST_ARTISAN` não está definido, conforme o próprio `.mcp.json` documenta |
| computer-use · Windows-MCP · claude-in-chrome · navegador do app | 25 · 19 · 21 · ~20 | quatro pilhas de automação de desktop e navegador sobrepostas; só o computer-use traz ~4,5k chars de instruções |
| Google (Sheets, Docs, Drive, Slides) · Claude Docs | ~35 | sem uso neste repo |

## 2. Propostas (cada uma vira um PR com uma única intenção)

| P | O quê | Economia | Risco | Quem decide |
|---|---|---:|---|---|
| **P1** | Tirar do boot o **índice das 263 lápides** e deixá-lo só na rule path-scoped `licoes-rejeitadas.md` (que já carrega em `scripts/governance/`, `.claude/hooks/`, skills e workflows). Mudança no gerador `sec5-derive.mjs`, não no arquivo | **~9.400** (cresce ~1,3 lápide/dia: em 90 dias seriam ~12k) | Exatamente o que a 0376 temia e a 0492 manteve de propósito: sessão fora daqueles paths deixa de ver o título da ideia morta | **[W]**, com ADR nova que emenda a 0492 (append-only) |
| **P2** | Encurtar os 10 bullets mais longos do `proibicoes.md` fora do §5 (o do CT 100 tem 6,6k chars; os outros 9 somam 10,8k): deixar a regra e o comando, e mover o histórico datado para o `memory/reference/feedback-*.md` que cada um já cita. Regenerar com `sec5-derive --write` | **~3.500** | Perder fato datado. Mitigação: **mover, não apagar** (ponteiro no lugar) | eu executo; [W] aprova o PR |
| **P3** | **Agents**: tirar os blocos `<example>` do `description` (vão para o corpo do `.md`) e deixar 1 a 3 linhas de "quando usar / quando não usar" | **~8.500** | Roteamento automático pior. Mitigação: manter na description os gatilhos literais ("/capterra-senior", "faça o estado da arte de") | eu executo; [W] aprova |
| **P4** | **`how-trabalhar.md`** sai do `@import`. O `CLAUDE.md` fica com um resumo de ~10 linhas (tabela MCP + ponteiro). Tabela de agents (duplica a listagem), SSH, paralelização e "ao terminar sessão" passam a ser lidas sob demanda (a skill `encerrar-sessao` já carrega o fim de sessão) | **~3.300** | Sessão não ver a receita SSH sem abrir o arquivo | eu executo; [W] aprova |
| **P5** | **`handoff-inline`**: imprimir só as 8 entradas mais recentes, com o título cortado em ~140 chars, + ponteiro para `memory/08-handoff.md`. Hoje o conteúdo útil nem chega (vira preview) | **~1.600** e conserta a entrega | Nenhum relevante | eu executo; [W] aprova |
| **P6** | **Skills**: encurtar para ≤300 chars as 10 descriptions mais longas (`pageheader-canon` 1.371, `memory-schema-preflight` 1.205, `validador-modulo` 1.111…). Como o app corta a listagem por orçamento, hoje as descriptions longas **empurram as outras para fora**: a maioria das skills aparece só com o nome | **~1.500** + roteamento melhor | Mesmo do P3 | eu executo; [W] aprova |
| P7 | `.claude/rules/README.md`: acrescentar `paths: [".claude/rules/**"]` | 746 | Nenhum | eu executo |
| P8 | `tier-a-banner`: duplica a seção "Skills — Tier A" do `CLAUDE.md` e a REGRA ZERO. Reduzir a 1 linha + ponteiro (não é o caso da lápide 2026-07-20: aquela é sobre hooks de **aviso** com vetor próprio; este só repete texto) | ~330 | Nenhum | eu executo |
| P9 | `CLAUDE.md`: o rodapé "Última atualização" (changelog) e os dois bullets longos de design viram ponteiro para as ADRs 0438/0282 | ~800 | Nenhum | eu executo |
| P10 | MCP: desligar neste projeto o conector duplicado `Oimpresso MCP — Wagner` (o `.mcp.json` já traz o mesmo servidor), definir `BOOST_ARTISAN` ou desligar o laravel-boost, e desligar os conectores Google e Windows-MCP enquanto não forem usados aqui | ~2.000–3.000 | Perder uma ferramenta que o [W] usa em outro fluxo | **[W]** (configuração da conta e do app, não do repo) |
| P11 | Auto-mem `MEMORY.md`: o próprio arquivo diz que está descontinuado e ainda traz 7,7k chars. Mover as notas para `~/.claude/oimpresso-local/` ou para o git e deixar 5 linhas | ~1.500 | Nenhum | **[W]** (o hook `block-automem` impede o agente de escrever ali, e está certo) |
| P12 | `licoes-code-two-strikes` + `loop-fechar-check regime`: 1 linha de resumo + o comando para ver a lista | ~900 | É alarme de aprendizado proposital; encurtar pode reduzir a atenção | **[W]** |

**Soma P1–P6: ~27.800 tokens por sessão** (~43% do controlável). Com P7–P12: ~33 mil.

Ordem sugerida, do melhor custo-benefício e menor risco: **P5 → P7 → P3 → P2 → P4 → P6**, e P1 por último, se o [W] quiser reabrir a 0492.

## 3. O que já existe e foi respeitado

- O índice de lápides no boot é **decisão da ADR 0492** (2026-12-08), que já tirou ~85k tokens. P1 não é bug, é a próxima alavanca, e o gatilho de reversão da 0492 continua valendo.
- Nenhuma proposta cria gate, hook ou índice novo (lápide 2026-07-28: "a resposta não é índice novo"). Todas usam mecanismos que já existem: rule path-scoped, gerador `sec5-derive`, frontmatter.
- `proibicoes-essencial.md` é gerado: P1 e P2 mudam o `sec5-derive.mjs` ou o `proibicoes.md` e regeneram, nunca editam o derivado.

## 4. Achados colaterais (não são tamanho de contexto)

- `git-base-freshness-guard` disse "3421 commits atrás" no boot desta sessão. Medido depois do `fetch`: o worktree estava em `origin/main` (0 atrás). Quem está 3421 atrás é o checkout principal `D:/oimpresso.com` (`532ba51fbb`). Não investiguei a causa: o guard pode ter lido um `origin/main` local velho.
- O `design-agente-ativa` (UserPromptSubmit) disparou num pedido que não é de design: ~260 tokens por prompt nesses casos.
- O `brief-fetch-curl` leva 4,7 s, metade do tempo de boot dos hooks.

## 5. Recibos

```text
$ git rev-list --count HEAD..origin/main        → 0   (HEAD = origin/main = 2362438e7d)
$ wc -c / length (chars):
  CLAUDE.md 14128 · proibicoes-essencial 101101 · how-trabalhar 16701 · what 7400
  regras-time 3456 · why 3384 · rules/README 2983 · MEMORY.md (auto-mem) 7743
$ proibicoes-essencial por seção: §5-índice 40463 (263 linhas = 37658) · Ambiente 12285 · Sempre fazer 8358
$ hooks SessionStart (stdout bytes): brief-fetch-curl 2534 · handoff-inline 8314 · check-skills-fresh 0 (stderr 428)
  tier-a-banner 1521 · loop-fechar-check 700 · loop regime 2055 · licoes-two-strikes 2973
  git-base-freshness 0 · ds-preview-materialize 0 · hook-bites 0
$ descriptions: agents 28 itens 47103 chars (19 com <example>) · skills 77 itens 49167 chars
$ UserPromptSubmit: só design-agente-ativa imprime (1057 B num prompt de tela; 0 B num prompt neutro)
```

## 6. Aplicado (mesmo dia): medido antes → depois

[W] aprovou P5, P7, P3, P2, P4 e P6 ("Sim, itens 1 a 6"). P1 e P8–P12 ficaram de fora. Um PR por proposta (o P3 em duas partes, pelo teto de 300 linhas), cada um a partir de `origin/main`:

| P | PR | O que mudou | Antes → depois (chars) | ~Tokens/sessão |
|---|---|---|---:|---:|
| P5 | [#12177](https://github.com/wagnerra23/oimpresso.com/pull/12177) | `handoff-inline`: 8 entradas cortadas + ponteiro | 8.314 → 1.916 B | −1.600 |
| P7 | [#12178](https://github.com/wagnerra23/oimpresso.com/pull/12178) | `.claude/rules/README.md` ganha `paths:` | 2.983 → 0 | −745 |
| P3a | [#12179](https://github.com/wagnerra23/oimpresso.com/pull/12179) | `<example>` de 10 agents vão para o corpo | 22.004 → 11.319 | −2.670 |
| P3b | [#12180](https://github.com/wagnerra23/oimpresso.com/pull/12180) | idem, 9 agents | 19.682 → 11.474 | −2.050 |
| P2 | [#12181](https://github.com/wagnerra23/oimpresso.com/pull/12181) | 3 bullets longos de "Ambiente" encurtados, histórico movido | `essencial` 101.101 → 95.023 | −1.520 |
| P4 | [#12182](https://github.com/wagnerra23/oimpresso.com/pull/12182) | `how-trabalhar.md` sai do `@import`, vira resumo | 30.829 → 15.426 | −3.850 |
| P6 | [#12183](https://github.com/wagnerra23/oimpresso.com/pull/12183) | 10 descriptions de skill encurtadas | 10.611 → 4.690 | −1.480 (teto: o app aplica orçamento) |
| | | **Total** | | **~13.900** |

**Onde a estimativa errou:**
- **P3:** estimei ~8,5k e medi ~4,7k. Só os exemplos saíram; o resto da description ficou.
- **P2:** estimei ~3,5k e medi ~1,5k. Fiz só os 3 bullets com documento de destino claro. Os outros 7 (append-only, MWART, BRL, smoke de UI, `gh pr checks`, `Inertia::defer`, BOM) não têm `feedback-*.md` próprio para receber o histórico; ficam como follow-up.

**Resultado:** a parte controlável do boot cai de ~65k para ~51k tokens (−21%). P1 sozinho cortaria mais ~9,4k, mas reabre a ADR 0492 e ficou com o [W].
