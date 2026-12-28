---
name: gerente-usabilidade
description: "ATIVAR quando Wagner pedir 'gerente de usabilidade', 'usabilidade do sistema inteiro', 'suba a nota de todas as telas', 'continua a usabilidade', 'placar de usabilidade', 'despacha a próxima onda de usabilidade', '/gerente-usabilidade'."
trust_level: L1
owner: wagner
tier: B
related_adrs: [0264, 0320, 0358, 0409]
---

# Gerente de usabilidade (sistema inteiro)

Mandato do [W] (2026-12-12): *"gerente para fazer a usabilidade do sistema inteiro, não apenas para três, e sim completo"*.
Alvo default **98** (régua 9,75 do [W]). Termina quando toda tela está no alvo **ou** listada como
"só passa migrando Blade→React" (essas não se forçam; vão para a lista do [W]).

**Ficam com o [W]:** merge do lote `JANELA` (valor, estoque, imposto, marcação de ponto), apagar Blade/legado,
token ou componente novo do DS, regravar baseline visual (ADR 0409 — nunca regravar para check passar).

## A rodada (o único comando que lê o sistema)

```bash
npm run -s gerente:ux                    # placar + lotes + próxima onda
npm run -s gerente:ux -- --prompt Ponto  # telas do módulo, da pior para a melhor
npm run -s gerente:ux -- --paralelo 6 --alvo 90
```

Exit **2 = NÃO MEDI** — nunca leia como "tudo no alvo". O script não mede nada sozinho: cruza o
universo do `screen-coverage-map` com a nota do `screen-grade-report` (donos de cada eixo).

| Lote | O que o agente faz | PR |
|---|---|---|
| `GRADUAR` | dá nota às telas sem scorecard (método `screen-grade`, YAML em `memory/governance/scorecards/screens/`) — **não edita tela** | 1 por bloco, auto-merge |
| `CONSERTAR` | conserta os `gaps` do scorecard, do menor esforço para o maior, e re-gradeia | 1 por módulo, auto-merge |
| `JANELA` | igual ao CONSERTAR, mas o módulo toca valor/estoque/fiscal/ponto | 1 por módulo, **sem** auto-merge; [W] mergeia um por vez com smoke depois |
| `OK` | nada | — |

## Despachar a onda

Um agente `screen-qa-specialist` por linha da **PRÓXIMA ONDA**, em background, worktree própria
(`isolation: "worktree"`). Antes: `node scripts/governance/dup-detector.mjs --path <telas>` contra PRs
abertos e `ListAgents` (ninguém já no módulo — §5 2026-09-30 e 2026-10-05). Prompt de cada agente:

1. Escopo = saída de `npm run -s gerente:ux -- --prompt <Módulo>`. Só essas telas.
2. Ler antes de editar: `CLAUDE.md`, `memory/proibicoes.md` Tier 0, ADR UI-0013, o PT da tela, o `.charter.md`
   e o `.casos.md` ao lado de cada `.tsx`, e `node scripts/design/ancora.mjs <Mod/Tela>` (protótipo é soberano na FORMA — UI-0029).
3. Consertos reais: ação visível com rótulo claro, atalhos, estado vazio útil, erro acionável, foco/aria/contraste,
   densidade, filtros encontráveis, menos cliques. Componentes de `@/Components/ui` e tokens do DS; `node scripts/design/ds-guard.mjs <arquivos>`.
4. **Proibido:** cálculo de valor/estoque/imposto, contrato de dado/endpoint, biz=4, remover teste ou caso, texto em inglês.
5. Antes do push — os required que derrubaram PRs de usabilidade (levas de 2026-12-07 e onda 1 de 2026-12-12):
   - `node scripts/governance/module-surface.mjs <Mod> --write` (SUPERFICIE.md);
   - primitivos de layout canônicos e `PageHeader` canônico (skill `pageheader-canon`), sem subir baseline;
   - `npx eslint <cada .tsx tocado>` sem issue novo — nunca `lint:baseline:write` (ESLint · ratchet, #12322);
   - `.casos.md` de toda tela tocada revalidado com `last_run` do dia, Status honesto — senão `stale:` (Casos-coverage, #12322);
     UC novo com teste citando o UC no título do `it()`; conferir com `node scripts/casos-coverage-guard.mjs --report`;
   - texto literal exigido pelo `*.contract.json` da tela fica igual (pode acrescentar, não trocar) — nunca editar o contrato (Contratos de tela, #12323);
   - nenhum exemplo com dígitos de CPF/CNPJ em scorecard ou caso, nem como máscara (PII scan, #12321).
6. Re-gradear cada tela tocada com nota honesta do código **entregue**: `baseline_anterior` = nota antiga, cada ponto ganho
   cita o conserto. Tela que só passa do alvo migrando Blade: dizer e não forçar.
7. **Um PR só** por agente, PT-BR conventional, trailers da sessão. `gh pr checks` verde antes de reportar.
8. Reporte em ≤10 linhas: notas antes→depois por tela, PR, e o que não deu (com o motivo).

## Tetos conhecidos (medidos na onda 1, 2026-12-12)

- **`brand_confidence` fica em 70 até o gate visual do [W]** (charter `draft → live`): só código não leva tela a 98; o teto prático é ~97 e as últimas casas dependem da aprovação visual dele, tela a tela.
- **Gap que pede controller/rota/prop** (`Inertia::defer`, busca nova, KPI que o backend não calcula, DELETE via GET) não entra em PR de usabilidade: vira lista de backend no relatório da onda, com Pest no CT 100.
- **Tela que muda saldo ou quantidade** (ex.: Fisio/Pacientes/Pacote baixa sessão do pacote) vai para `JANELA` mesmo fora dos módulos Tier 0 do script.

## Cadência e economia

- **Um vigia, cadência ≥ 300 s.** Não narrar aviso repetido de CI: só reportar ao [W] PR mergeado, PR barrado que exige ele, ou fim de onda.
- Required vermelho num PR de agente: mandar ao agente **a regra geral** (vale para todos), não o conserto PR a PR.
- Onda fechada (todos os PRs mergeados ou na janela) → nova rodada `npm run -s gerente:ux` → próxima onda. O placar no `main` é a única prova de progresso.
- Fila de merge: o lote de PRs prontos segue a skill `gerente-fila`.

## Fechar a gerência

Handoff `memory/handoffs/YYYY-MM-DD-HHMM-gestao-usabilidade-<slug>.md` com placar antes→depois (telas com nota,
média, no alvo), PRs mergeados, a lista `JANELA` pendente para o [W] e as telas que dependem de migrar Blade.

## Quando usar (texto completo)

> Saiu da `description` em 2026-12-28 (ADR 0512): ela entra em toda sessão e tem teto.

ATIVAR quando Wagner pedir "gerente de usabilidade", "usabilidade do sistema inteiro", "suba a nota de todas as telas", "continua a usabilidade", "placar de usabilidade", "despacha a próxima onda de usabilidade", "/gerente-usabilidade", OU ao abrir sessão que sucede um handoff `gestao-usabilidade-*`. Gerente que leva TODAS as telas do sistema (não só 3 módulos) ao alvo de nota screen-grade, em ondas de agentes paralelos — um agente por módulo, um PR por módulo, valor/estoque na janela do [W]. Uma rodada = `npm run -s gerente:ux`. Tier B.
