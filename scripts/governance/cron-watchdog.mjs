#!/usr/bin/env node
// @ts-check
/**
 * cron-watchdog.mjs — G6: heartbeat dos crons de governança (generaliza o auto-canário
 * single-cron do memory-health, ADR 0317 §2 — "quem vigia o vigia").
 *
 * O GitHub DESABILITA workflow agendado após 60d sem atividade no repo — EM SILÊNCIO.
 * Sem vigia, o schedule morre, as sentinelas (memory-health, drift, ragas…) param de
 * rodar e o brief fica verde = regressão disfarçada de saúde. Este roda em PR (sempre
 * ativo) e checa a idade da última run AGENDADA de CADA workflow com `schedule:`,
 * descobertos DINAMICAMENTE (não hardcode → cobre cron novo/removido automaticamente,
 * sem lista que drifta). Real-time DE PROPÓSITO (liveness ≠ conteúdo reproduzível, ao
 * contrário dos Checks de memory-health).
 *
 * 🔴 cron morto (última run agendada > limite por cadência) · 🟡 bootstrap (perguntei e
 * não houve run) · ⛔ NÃO MEDIDO (não consegui perguntar — `gh` ausente/sem auth/sem
 * `actions:read`/API fora). Os dois últimos eram a MESMA coisa até 2026-07-29, e o
 * colapso fazia o relatório afirmar "✓ todos os N crons com heartbeat < limite" tendo
 * medido ZERO: sem `gh`, os 24 saíam 🟡 e o exit era 0 — enquanto `system-map.yml`, um
 * deles, tinha 16 runs agendadas reais. Ausência de medição não é estado do cron.
 * Limite: semanal 10d · mensal 35d · diário/frequente 3d.
 *
 * ── EIXO 2 (2026-07-26): ENTREGA — "roda" ≠ "entrega" ───────────────────────
 * O eixo 1 acima só enxerga `.github/workflows` — 24 workflows agendados. Mas o app
 * tem 76 schedules Laravel (`php artisan schedule:list`), e pra ESSES não existe API
 * de liveness: o scheduler roda no servidor, não no GitHub. Copiar o mecanismo é
 * impossível; e seria medir a coisa errada de qualquer jeito.
 *
 * O incidente que originou este eixo mostra por quê: `governance:scorecard-snapshot
 * --alert` roda TODO DIA às 07:00 e os 5 scorecards do Governance v4 estavam com
 * `last_grade_at: 2026-05-16` — 71 dias parados. Liveness teria dado verde.
 *
 * ⚠️ ERRATA (2026-07-26, auditoria do próprio eixo): a 1ª redação dizia que o cron
 * "deveria atualizar" esses 5 e não entregava. FALSO, e a correção importa porque o
 * texto errado manda a próxima sessão caçar um culpado que não existe. Medido:
 * varredura contada de escritores (php/mjs/js em Modules/·scripts/·app/·.claude/)
 * achou ZERO que escrevam `memory/governance/scorecards/*.yaml` — os dois crons são
 * LEITORES (o de 07:00 grava `mcp_scorecard_runs`; o de 06:05, `mcp_module_grades_history`).
 * ⚠️ O de 06:05 (`module:grade-snapshot`) foi REMOVIDO em 2026-09-15 com a rubrica
 * module-grade (ADR 0399); o parágrafo acima descreve o que era verdade em 2026-07-26.
 * Os YAMLs são INPUT curado à mão; `last_grade_at` é carimbo de curadoria humana.
 * Ver o cabeçalho de `memory/governance/scorecards/_template.yaml` (dono da regra).
 *
 * Ou seja: este eixo mede IDADE de artefato, e idade não revela autoria. Ele acerta o
 * FATO (parou) e não pode concluir a CAUSA — quem investiga é que decide entre cron
 * quebrado, curadoria envelhecida ou mecanismo morto. Desfecho do caso dos 5 (decisão
 * [W], #4822): eram CURADORIA ENVELHECIDA — os YAMLs foram revisados e o alarme apagou
 * por conserto. O cron seguiu vivo e entregando (grava no DB); quem nunca aconteceu foi
 * a revisão humana.
 *
 * Então este eixo mede a CONSEQUÊNCIA, não a declaração: varre os artefatos de estado
 * versionados que carregam data interna própria e acusa os que envelheceram além do
 * limite. Não precisa de `gh`, não precisa de rede, não precisa saber QUEM deveria
 * ter escrito — mas TAMBÉM NÃO CONCLUI que existe um escritor (ver errata acima): o
 * que ele entrega é "este artefato de estado parou há Nd", e a causa é da investigação.
 * ⚠️ Ele PRECISA de `git` (a enumeração é `git ls-files`) — e desde 2026-09-03 essa
 * dependência se DECLARA: enumeração falha = ⛔ NÃO MEDIDA + exit != 0, nunca "✓ nada
 * parado". Antes o `catch` devolvia `[]` e o eixo 2 reencenava, calado, o mesmo colapso
 * que o eixo 1 já tinha consertado em 2026-07-29.
 *
 * Cobertura honesta: dos 290 arquivos de estado em `governance/` + `memory/governance/`,
 * só 13 declaram data interna — os outros 277 são baselines sem carimbo e ficam FORA
 * deste eixo (não dá pra medir idade do que não se data). Medição de 2026-07-26:
 * 5 parados (os scorecards, 71d) · próximo mais velho 44d → limite 60d com FP=0.
 *
 * ── EIXO 4 (2026-12-14): AGENDADOR DE PRODUÇÃO — "a rotina começou?" ─────────
 * O parágrafo do eixo 2 dizia que para os schedules Laravel não existe API de liveness.
 * Era verdade até `agenda_execucoes`: o app passou a anotar cada início, e
 * `php artisan agenda:vigia --json` diz quais rotinas de hora fixa não começaram.
 * Origem: de 18 a 28/11/2026 não houve backup e ninguém foi avisado (`backup:run` nunca
 * começava, e rotina que não começa não falha). Quem coleta é o `agenda-vigia.yml`, por
 * SSH, uma vez por dia; aqui fica só o julgamento. O vermelho desse workflow aparece
 * nos PRs pelo eixo 3, e a morte dele pelo eixo 1.
 *
 * Advisory ao nascer (ADR 0275). Sai != 0 pra ficar VERMELHO e visível — job advisory
 * pode e deve falhar; advisory = não bloqueia merge, nunca = não pode ficar vermelho.
 *
 * Uso: node scripts/governance/cron-watchdog.mjs            (os 2 eixos; eixo 1 precisa de `gh`)
 *      node scripts/governance/cron-watchdog.mjs --entrega  (só eixo 2 — sem rede)
 *      node scripts/governance/cron-watchdog.mjs --json     (só eixo 2, JSON pro Daily Brief)
 *      node scripts/governance/cron-watchdog.mjs --agenda <arquivo.json>  (só eixo 4 — ver abaixo)
 *      node scripts/governance/cron-watchdog.mjs --selftest (núcleo puro morde e libera)
 * Refs: ADR 0317 §2 (auto-canário) · 0256 (sentinela). Molde: memory-health.yml job cron-liveness.
 */
import { readdirSync, readFileSync, mkdtempSync, rmSync, mkdirSync, writeFileSync } from 'node:fs';
import { execSync, spawnSync } from 'node:child_process';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { pathToFileURL, fileURLToPath } from 'node:url';

const ROOT = process.cwd();
const WF_DIR = '.github/workflows';

const ARGS = new Set(process.argv.slice(2));

/**
 * Só executa quando chamado como script. Sem esta guarda, um `.test.mjs` (ou
 * qualquer import de `dataInterna`/`paradosEntre`) dispararia o watchdog inteiro,
 * incluindo as chamadas `gh` do eixo 1 — importar não pode ter efeito colateral.
 */
const EH_MAIN = process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href;

// Descobre workflows com trigger `schedule:` real (bloco com `- cron:`, não a palavra
// solta num comentário) e extrai o primeiro cron. Robusto a cron novo/removido.
function scheduledWorkflows() {
  const out = [];
  for (const f of readdirSync(join(ROOT, WF_DIR)).filter((x) => /\.ya?ml$/.test(x)).sort()) {
    let txt;
    try { txt = readFileSync(join(ROOT, WF_DIR, f), 'utf8'); } catch { continue; }
    const sched = txt.match(/^\s*schedule:\s*\n((?:\s*#.*\n|\s*-\s*cron:.*\n)+)/mi);
    if (!sched) continue;
    const crons = [...sched[1].matchAll(/cron:\s*['"]([^'"]+)['"]/g)].map((m) => m[1]);
    if (crons.length) out.push({ file: f, cron: crons[0] });
  }
  return out;
}

// Limite (dias) por cadência: DOW setado → semanal (10) · DOM setado → mensal (35) ·
// senão diário/frequente (3). Generoso o bastante p/ não dar falso-positivo, apertado
// o bastante p/ pegar morte de vários dias (o GitHub só desabilita aos 60d).
function thresholdDays(cron) {
  const parts = cron.trim().split(/\s+/);
  const dom = parts[2], dow = parts[4];
  if (dow && dow !== '*' && dow !== '?') return 10;
  if (dom && dom !== '*' && dom !== '?') return 35;
  return 3;
}

// `ok` separa "perguntei" de "não consegui perguntar". Sem essa distinção, `gh` ausente,
// sem auth, sem escopo `actions:read` ou API fora devolvia `''` — indistinguível de "zero
// runs" (ver classificarLiveness).
function gh(args) {
  try {
    return { ok: true, out: execSync(`gh ${args}`, { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).trim() };
  } catch {
    return { ok: false, out: '' };
  }
}

/**
 * Interpreta a resposta do `gh` preservando as TRÊS respostas possíveis:
 *   { ok:true,  at:'2026-07-28…' } → perguntei e HOUVE run agendada
 *   { ok:true,  at:'' }            → perguntei e NÃO houve run (bootstrap de verdade)
 *   { ok:false }                   → NÃO consegui perguntar (cego)
 * Resposta ilegível conta como CEGO, nunca como ausência: JSON quebrado é falha de
 * consulta, e tratá-lo como "sem run" inventaria um estado do cron a partir de um
 * defeito do consultante.
 */
export function interpretarResposta(r) {
  if (!r || r.ok !== true) return { ok: false };
  if (!r.out) return { ok: true, at: '' };
  try {
    const row = JSON.parse(r.out)[0] || {};
    return { ok: true, at: row.createdAt || '', conclusion: row.conclusion || '' };
  } catch { return { ok: false }; }
}

// Última run AGENDADA (event=schedule, qualquer conclusão — liveness ≠ sucesso).
// Filtra o JSON em JS (sem `--jq`): evita o quoting de aspas simples que o cmd.exe do
// Windows quebra (execSync usa cmd no Win, sh no CI) — cross-platform + testável local.
// `conclusion` vem na MESMA chamada (custo zero de API) e alimenta o eixo 3.
//
// `tentativa` escolhe a FORMA da URL (ver `argsConsulta` e o bloco CONFIRMAÇÃO): a 1ª
// leitura é a de sempre; as re-consultas perguntam por outra chave, porque o retrato
// velho medido em 2026-09-30 era servido pela MESMA URL nas 3 leituras seguidas.
function lastScheduledRun(file, tentativa = 0) {
  const { args, formato } = argsConsulta(file, tentativa);
  const r = gh(args);
  return formato === 'api' ? interpretarRespostaApi(r) : interpretarResposta(r);
}

/**
 * As formas de perguntar "qual a última run agendada?". A 0 é a histórica
 * (`gh run list`, que vira `…/runs?per_page=1&exclude_pull_requests=true&status=completed
 * &event=schedule`). As outras mudam `per_page` e tiram `exclude_pull_requests` — chaves
 * de cache diferentes para a MESMA pergunta. Ver o bloco CONFIRMAÇÃO para a medição.
 *
 * EMENDA 2026-12-11 — a forma 2 NÃO passa `status=completed` na URL; o filtro de
 * "completa" é aplicado em JS (`interpretarRespostaApi`). Medido: o índice do filtro
 * `status=completed` da API ficou 4 dias atrás para `route-hits-export.yml` — a run
 * agendada 47859427772 (2026-12-07, status=completed, success) NÃO aparecia em NENHUMA
 * das 3 formas (todas com o filtro), em 3 rodadas seguidas; sem o filtro ela vinha em
 * 1º lugar. Variar `per_page`/`exclude_pull_requests` não muda o índice consultado, e
 * o watchdog acusou o cron "MORTO há 11d" em todo PR. A pergunta é a MESMA (última run
 * agendada e completa); muda só qual índice do GitHub responde.
 */
export function argsConsulta(file, tentativa = 0) {
  const raiz = `api "repos/{owner}/{repo}/actions/workflows/${file}/runs?event=schedule`;
  const base = `${raiz}&status=completed`;
  const formas = [
    { args: `run list --workflow ${file} --event schedule --status completed --limit 1 --json createdAt,conclusion`, formato: 'run-list' },
    { args: `${base}&per_page=3"`, formato: 'api' },
    { args: `${raiz}&per_page=10&exclude_pull_requests=false"`, formato: 'api' },
  ];
  return formas[Math.min(Math.max(tentativa, 0), formas.length - 1)];
}

/**
 * Mesmo contrato de `interpretarResposta`, para a resposta crua da REST API
 * (`{ total_count, workflow_runs: [...] }`). Fica com a run de `created_at` MAIS
 * RECENTE da página em vez de confiar na ordem — custo zero e não depende de a API
 * ordenar como hoje ordena.
 */
export function interpretarRespostaApi(r) {
  if (!r || r.ok !== true) return { ok: false };
  try {
    const todas = JSON.parse(r.out || '{}').workflow_runs;
    if (!Array.isArray(todas)) return { ok: false };
    // Só runs COMPLETAS contam: a forma 2 não filtra na URL (emenda 2026-12-11). Run
    // sem campo `status` passa — o filtro de URL das outras formas já respondeu por ela.
    const runs = todas.filter((x) => x && (x.status === undefined || x.status === 'completed'));
    if (!runs.length) return { ok: true, at: '' };
    const top = runs.reduce((a, b) => ((b.created_at || '') > (a.created_at || '') ? b : a));
    return { ok: true, at: top.created_at || '', conclusion: top.conclusion || '' };
  } catch { return { ok: false }; }
}

/**
 * Classifica UMA porta de liveness. O estado `cego` existe porque ele NÃO é um estado
 * do cron — é a ausência de medição. Colapsá-lo em `bootstrap` (🟡 benigno) fazia o
 * watchdog imprimir "✓ todos os N crons com heartbeat < limite" tendo medido ZERO.
 * Medido 2026-07-29 sem `gh` no host: 8 workflows saíram como "sem run agendada ainda",
 * e `system-map.yml` — um deles — tem 16 runs agendadas de verdade.
 */
export function classificarLiveness(cron, consulta, nowMs) {
  const limite = thresholdDays(cron);
  if (!consulta || consulta.ok !== true) return { estado: 'cego', limite };
  if (!consulta.at) return { estado: 'bootstrap', limite };
  const dias = Math.floor((nowMs - new Date(consulta.at).getTime()) / 86400000);
  return { estado: dias > limite ? 'morto' : 'vivo', dias, limite, at: consulta.at };
}

/**
 * Agrega os estados e decide o que o relatório PODE afirmar.
 *  · `afirmaVerde` só quando houve medição de todos e nenhum morreu — a frase "todos com
 *    heartbeat < limite" é sobre os crons, e não pode ser dita sobre os não medidos.
 *  · `exit=1` quando há morto (alarme original) OU quando a cegueira é TOTAL: um watchdog
 *    que não mediu NADA não pode sair verde. Cegueira PARCIAL fica visível sem derrubar —
 *    falha transitória de API num único workflow não vale um vermelho (e o job é advisory).
 */
export function resumoLiveness(estados) {
  const cont = { vivo: 0, bootstrap: 0, cego: 0, morto: 0 };
  for (const e of estados) if (e in cont) cont[e]++;
  const total = estados.length;
  const cegoTotal = total > 0 && cont.cego === total;
  return { ...cont, total, medidos: total - cont.cego, cegoTotal,
    afirmaVerde: cont.morto === 0 && cont.cego === 0, exit: (cont.morto > 0 || cegoTotal) ? 1 : 0 };
}

// ─────────────────────────────────────────────────────────────────────────────
// EIXO 3 — SUCESSO ("rodou" ≠ "deu certo")
// ─────────────────────────────────────────────────────────────────────────────
/**
 * O eixo 1 pergunta `--status completed`, e `completed` INCLUI `failure`. Um cron que
 * dispara todo dia e falha todo dia era indistinguível de um saudável: heartbeat fresco,
 * verde. Foi o vão que escondeu, ao mesmo tempo:
 *   · `system-map.yml`      — 4 runs agendadas seguidas falhando (30/07→02/08 de 2026),
 *                             o PAINEL-SISTEMA congelado, ninguém avisado;
 *   · `governance-drift.yml`— 52 runs agendadas falhando em sequência; último sucesso
 *                             em 2026-06-11, streak desde 12/06.
 *
 * ERRATA (2026-08-03, revisão adversarial). A redação original afirmava "40 de 40, ZERO
 * sucesso desde 24/06" e "FP medido = 0, nenhum vermelho por desenho". As DUAS estavam
 * erradas, e o modo de errar é o que vale registrar:
 *   · "40 de 40 desde 24/06" saiu de um `gh run list --limit 40`. 40 runs diárias
 *     contadas pra trás de 02/08 caem exatamente em ~24/06 — a BORDA DA JANELA foi lida
 *     como início do fenômeno. Com a janela inteira (65 retidas): 52 failure + 13
 *     success, último sucesso 11/06. A dívida é 13 dias mais velha que o registrado.
 *   · "FP = 0" mediu a taxa de `failure` e concluiu sobre o SIGNIFICADO dela sem ler o
 *     código de cada um. Lido: `governance-drift` sai 1 POR DESENHO (`SecretsAuditCommand`
 *     → `return self::FAILURE; // drift detectado (CI-friendly)`, drift permanente à
 *     espera de rotação [W]) e `exposicao-tier0-sentinel` também (piso Tier-0 violado →
 *     comenta a issue #4567 → exit 1). Só `system-map` era defeito de mecanismo.
 *
 * ERRATA DA ERRATA (2026-08-03, mesmo dia, algumas horas depois — #5242). A segunda
 * bola acima está ERRADA na metade que importa, e o modo de errar se repete: ler o
 * MECANISMO (`return self::FAILURE`) e concluir sobre o SIGNIFICADO (`drift permanente
 * à espera de rotação [W]`) sem rodar o comando nem ler QUAIS eram os 2 drifts.
 * Rodado: os dois eram FALSO-POSITIVO, nenhum era dívida de segredo —
 *   (a) NÃO-MEDIÇÃO lida como mudança (`validateHostingerApi` lê `memory/claude/…`,
 *       diretório purgado em 2026-06-07, e devolve `⏸ pending` todo dia);
 *   (b) ANOTAÇÃO HUMANA (`✅ active (verificado …)` × `✅ active`, string-exata).
 * O mecanismo segue verdadeiro (drift>0 ⇒ exit 1); a CARACTERIZAÇÃO era falsa, e é
 * ela que fazia o leitor concluir "vermelho esperado, nada a consertar" — foi assim
 * que o vermelho sobreviveu 52 runs. Consertado em #5242 (`estadoDe`/`ehDrift`);
 * `governance-drift` voltou a verde. Não repita a inferência mecanismo→significado:
 * pra saber o que um cron está acusando, RODE o comando e leia os itens.
 *
 * E a janela ≤14 runs NÃO é comparável entre crons: cobre 0,9 dia no `mcp-drift-sentinel`
 * (roda de 30 em 30 minutos) e 77 dias no `jana-ragas-gate` (semanal) — 86x de diferença.
 * Somar os dois num "21 dos 24 com 0% de falha" é média de coisas incomensuráveis, e o
 * número já virou 20 quando o `mcp-drift-sentinel` acumulou 1 falha na janela de ~21h.
 *
 * O QUE SOBREVIVEU: o vão é real, e quem prova é o próprio relatório de CI, que imprime
 * as duas linhas juntas — `✓ governance-drift.yml 1d/3d` (eixo 1: vivo) ao lado de
 * `🔴 governance-drift.yml — última run agendada CONCLUIU 'failure'` (eixo 3).
 *
 * Eixo SEPARADO do liveness de propósito: vivo-e-falhando é um estado real (é o caso
 * dos dois acima), e colapsar os dois num só faria o relatório perder justo esse.
 */
// `completed` NÃO é só success/failure: o GitHub fecha run com 9 conclusões distintas.
// Tratar "tudo != success" como FALHA é falso-positivo medido, não hipotético —
// 20 dos 24 workflows agendados usam `cancel-in-progress: true`, e já existe run
// agendada cancelada de verdade (`mcp-drift-sentinel.yml`, run 29219824034, 13/07),
// que o filtro `--status completed` DEVOLVE. O pior caso é o próprio
// `mcp-drift-sentinel`: roda `*/30 * * * *` com `group:` sem `${{ github.ref }}`, então
// qualquer dispatch cancela a agendada em curso — e um cancelamento benigno viraria
// 🔴 + exit 1. Achado da revisão adversarial de 2026-08-03: a medição que precedeu o
// eixo 3 olhou a TAXA de `failure` e nunca o ESPAÇO de `conclusion`.
const CONCLUSOES_DE_FALHA = new Set(['failure', 'timed_out', 'startup_failure']);
// Não afirmam sucesso NEM defeito: a run não chegou ao fim por conta própria. Estado
// próprio de propósito — some no relatório sem derrubar, e proíbe afirmar verde.
const CONCLUSOES_INCONCLUSIVAS = new Set(['cancelled', 'skipped', 'neutral', 'stale', 'action_required']);

export function classificarSucesso(consulta) {
  if (!consulta || consulta.ok !== true) return { estado: 'cego' };
  if (!consulta.at) return { estado: 'bootstrap' };
  // conclusion ausente numa run já `completed` = resposta incompleta, não é "deu certo":
  // afirmar sucesso a partir de campo que não veio é o fail-open que a ADR 0317 §2 pune.
  if (!consulta.conclusion) return { estado: 'cego' };
  const c = consulta.conclusion;
  if (c === 'success') return { estado: 'ok', conclusion: c };
  if (CONCLUSOES_DE_FALHA.has(c)) return { estado: 'falhou', conclusion: c, at: consulta.at };
  if (CONCLUSOES_INCONCLUSIVAS.has(c)) return { estado: 'inconclusivo', conclusion: c, at: consulta.at };
  // Conclusão DESCONHECIDA (o GitHub pode acrescentar valores): inconclusivo, nunca
  // sucesso e nunca falha — inventar veredito a partir de string não prevista é o
  // mesmo fail-open, só que com cara de exaustividade.
  return { estado: 'inconclusivo', conclusion: c, at: consulta.at };
}

// ─────────────────────────────────────────────────────────────────────────────
// EIXO 3 — a SAÍDA declarada: "registre por que o vermelho é esperado"
//
// Até 2026-08-13 a mensagem de falha do eixo 3 oferecia essa saída e o código NÃO
// a implementava: zero allowlist, zero arquivo de ack, e o único `process.env` era
// `OBRA_PARADA_DIAS` (limiar do eixo 2). Afordância anunciada e não honrada — LC-15,
// e a 3ª da classe a viver em `main`. Pior que as irmãs porque o alvo é um VIGIA:
// quem "registrava" acreditava ter silenciado um alarme que seguia soando.
//
// A saída existe agora, e o desenho é o que impede ela de virar máscara:
//   · expiração OBRIGATÓRIA  → sem fim, silêncio vira allowlist-que-só-cresce (§5 08-02)
//   · expirado NÃO suprime   → o vermelho volta sozinho, sem ninguém lembrar
//   · inválido DERRUBA       → fail-closed; entrada malformada nunca vira "nada a fazer"
//   · silenciado ≠ verde     → a frase "todos concluíram com sucesso" fica PROIBIDA
// ─────────────────────────────────────────────────────────────────────────────

/** Teto de silêncio futuro, checado a cada leitura. Silêncio sem fim é máscara. */
export const JANELA_MAXIMA_DIAS = 30;
const RAZAO_MINIMA_CHARS = 12; // "-" e "ok" não são razão; força uma frase.

/**
 * Classifica as entradas de `governance/cron-vermelho-esperado.json`. PURA: recebe o
 * doc já parseado e o instante, para o selftest ser determinístico (mesmo padrão do
 * `nowMs` injetado no resto do arquivo).
 *
 * Devolve as três populações SEPARADAS de propósito — colapsar "expirado" e "inválido"
 * em "não ativo" faria o relatório mentir por omissão, que é o defeito que este bloco
 * inteiro existe para não repetir.
 */
export function carregarSilencios(doc, hojeMs) {
  const ativos = new Map(), expirados = [], invalidos = [];
  const lista = doc && Array.isArray(doc.silencios) ? doc.silencios : [];
  for (const [i, e] of lista.entries()) {
    const onde = `silencios[${i}]`;
    if (!e || typeof e !== 'object') { invalidos.push(`${onde} — não é um objeto`); continue; }
    const { workflow, razao, expira_em: exp, declarado_por: por } = e;
    if (typeof workflow !== 'string' || !workflow.trim()) { invalidos.push(`${onde} — 'workflow' ausente/vazio`); continue; }
    if (typeof razao !== 'string' || razao.trim().length < RAZAO_MINIMA_CHARS) {
      invalidos.push(`${onde} (${workflow}) — 'razao' ausente ou curta demais (mín. ${RAZAO_MINIMA_CHARS} chars): registrar exige DIZER o porquê`); continue;
    }
    if (typeof por !== 'string' || !por.trim()) { invalidos.push(`${onde} (${workflow}) — 'declarado_por' ausente: silêncio sem dono não é registro`); continue; }
    if (typeof exp !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(exp)) {
      invalidos.push(`${onde} (${workflow}) — 'expira_em' ausente ou fora de YYYY-MM-DD: silêncio sem fim vira máscara permanente`); continue;
    }
    const fimMs = Date.parse(`${exp}T23:59:59Z`);
    if (Number.isNaN(fimMs)) { invalidos.push(`${onde} (${workflow}) — 'expira_em' não é data real: ${exp}`); continue; }
    const diasRestantes = Math.ceil((fimMs - hojeMs) / 86400000);
    if (fimMs < hojeMs) { expirados.push(`${workflow} — silêncio EXPIROU em ${exp} (${-diasRestantes}d atrás); o vermelho volta. Conserte a origem ou renove com razão nova.`); continue; }
    if (diasRestantes > JANELA_MAXIMA_DIAS) {
      invalidos.push(`${onde} (${workflow}) — janela de ${diasRestantes}d excede o teto de ${JANELA_MAXIMA_DIAS}d: silêncio longo é dívida escondida, não exceção`); continue;
    }
    ativos.set(workflow, { razao: razao.trim(), expira_em: exp, declarado_por: por.trim(), diasRestantes });
  }
  return { ativos, expirados, invalidos };
}

export const REGISTRO_SILENCIOS = 'governance/cron-vermelho-esperado.json';

/**
 * Lê o registry do disco. AUSENTE = zero silêncios (é o estado padrão e legítimo).
 * ILEGÍVEL = erro duro: JSON corrompido virando "sem silêncios" seria transformar
 * falha-de-leitura em ausência-no-medido — §5 2026-07-29, e o modo exato pelo qual
 * um vigia passa a afirmar verde sobre o que não conseguiu ler.
 */
function lerRegistroSilencios() {
  let txt;
  try { txt = readFileSync(join(ROOT, REGISTRO_SILENCIOS), 'utf8'); }
  catch { return { doc: null, erro: null }; }
  try { return { doc: JSON.parse(txt), erro: null }; }
  catch (e) { return { doc: null, erro: `${REGISTRO_SILENCIOS} ILEGÍVEL (${e.message}) — registro de silêncio corrompido NÃO vira "sem silêncios"` }; }
}

// ─────────────────────────────────────────────────────────────────────────────
// CONFIRMAÇÃO — uma amostra só não decide (falso-alarme MEDIDO em 2026-08-13)
// ─────────────────────────────────────────────────────────────────────────────
/**
 * O eixo 1 acusou 2 crons MORTOS na run 31705264590 (13:30:36Z) com datas de ~4 semanas
 * atrás. Das 14 runs mais recentes deste mesmo job, 11 tinham log legível (3 ainda em
 * curso) e **10 delas disseram `24 vivos · 0 mortos`** — todas na MESMA janela de 1h25
 * (12:18:01 → 13:43:06 do mesmo dia). Mesmo código, mesma query, mesmo token, mesmo
 * runner: o que variou foi a RESPOSTA da API.
 *
 * Medido local no mesmo dia, na mesma sequência de comandos:
 *   `…/actions/workflows/299755607/runs?event=schedule&status=completed&per_page=1`
 *       → total_count=6 · topo = run#6 (2026-07-27)   ← RETRATO VELHO
 *   a MESMA rota com `per_page=3`, ~1 segundo depois
 *       → total_count=8 · topo = run#8 (2026-08-10)   ← fresco
 * O `total_count` errado (6 onde são 8) é o que fecha o diagnóstico: não é ordenação
 * nem paginação — a resposta INTEIRA era um retrato antigo. Em seguida, uma sonda de
 * 144 consultas (12 repetições × 4 formas de URL × 3 workflows) voltou 0 stale.
 * Intermitente (1 em 11 runs de CI legíveis), e duas respostas a ~1s de distância
 * podem discordar — que é justo o que torna a re-consulta imediata útil.
 *
 * ⚠️ O que NÃO ficou provado: o MECANISMO dentro do GitHub. A resposta velha foi pega
 * UMA vez (n=1) e não reproduziu sob demanda. O FATO está medido; chamar a causa de
 * "réplica com lag" seria inferir mecanismo a partir de sintoma (§5 2026-08-03).
 *
 * REFUTADAS por medição — não re-propor sem re-medir:
 *   · rename/move do arquivo → `git log --diff-filter=R -- .github/workflows/` não
 *     lista nenhum dos dois (só teammcp→forja, design-memory-gates, jana-bitemporal);
 *   · ID de workflow antigo/duplicado → 130 registros na API, ZERO path duplicado;
 *   · token/escopo/paginação/ordenação → 10 das 11 runs legíveis do dia acertaram com
 *     a query idêntica; defeito dessas classes seria determinístico, não 1 em 11.
 *
 * O conserto explora que o erro é UNIDIRECIONAL: índice atrasado só SUBESTIMA a data
 * da última run — nunca inventa uma que ainda não existe. Logo `max(createdAt)` sobre
 * N amostras é sempre ≥ correto que qualquer amostra isolada, e re-amostrar NUNCA
 * silencia cron de verdade morto (todas as amostras dele são velhas — é o que os
 * asserts `PERSISTENTE` provam). Custo zero no caso saudável: só re-consulta quem ia
 * virar 🔴/⛔.
 *
 * Ortogonal ao SILÊNCIO acima: aquele é decisão humana registrada de não derrubar por
 * um vermelho VERDADEIRO; este é o instrumento não afirmar vermelho FALSO. Suprimir
 * alarme errado com silêncio seria esconder defeito de medição atrás de bookkeeping.
 */
/*
 * EMENDA 2026-09-30 — as N amostras NÃO eram independentes.
 *
 * Três vezes em 3 dias o eixo 1 acusou MORTO DEPOIS de "↻ 2 re-consulta(s)" — as 3
 * leituras saíram velhas e iguais, e o `max()` não tinha com que comparar:
 *   · run 36582588705 (09-29 14:37Z) · governance-drift.yml · leu 2026-08-28T20:57:52Z
 *   · run 36733387496 tentativa 1 (09-30 15:02Z, PR #8264) · mcp-drift-sentinel.yml ·
 *     leu 2026-08-29T08:11:30Z — re-executado sem investigar, a tentativa 2 passou
 *   · run 36737056880 (09-30 15:30Z, PR #8275) · mcp-drift-sentinel.yml · leu o MESMO
 *     2026-08-29T08:11:30Z, 28 min depois
 * A cron tinha run agendada horas antes nos três. Denominador: 687 runs do umbrella em
 * 09-28→10-01 (contando a tentativa 1 dos 3 re-executados); o eixo 1 só derrubou nesses 3.
 *
 * O que a medição local mostrou (2026-10-01, ~10:55Z):
 *   · a forma de `gh run list` (`per_page=1&exclude_pull_requests=true`) voltou velha
 *     4 vezes — 2 via `gh run list` e 2 de 30 via `gh api` na URL idêntica, com
 *     `total_count` 427 e 1415 onde o verdadeiro é 1532 (retrato inteiro, como em 08-13);
 *   · as outras 3 formas (`per_page=1` sem o filtro, `per_page=3` com e sem) voltaram
 *     0 velhas em 90;
 *   · todas as datas velhas vistas caem em ~08-28/29 ou 09-13 — retratos antigos
 *     PERSISTENTES, não atraso de minutos.
 * Uma rajada de 25×3 leituras na forma velha, logo depois, voltou 0 velhas: a
 * correlação dentro da rajada NÃO foi reproduzida sob demanda. O que está provado é o
 * desfecho no CI (3 leituras, 3 velhas, 2 vezes em 3 dias) e que a forma importa.
 * Chamar o mecanismo de "cache por chave de URL" seria inferir causa de sintoma.
 *
 * Conserto: cada re-consulta pergunta por OUTRA forma (`argsConsulta`). Continua seguro
 * pelo mesmo argumento: toda forma só pode SUBESTIMAR a última run, então o `max()`
 * segue incapaz de silenciar cron morto de verdade.
 */
const CONFIRMACOES = 3;

/**
 * Melhor amostra = a de `createdAt` MAIS RECENTE entre as que foram MEDIDAS. Amostra
 * cega não é evidência de nada e não entra na disputa; se TODAS forem cegas, o
 * resultado é cego (a lápide 2026-07-29 continua valendo — não medir ≠ estado do cron).
 */
export function melhorAmostra(amostras) {
  const medidas = (amostras || []).filter((a) => a && a.ok === true);
  if (!medidas.length) return { ok: false };
  return medidas.reduce((a, b) => ((b.at || '') > (a.at || '') ? b : a));
}

/**
 * Vale gastar consulta extra? Só quando a amostra produziria 🔴 (morto/falhou) ou ⛔
 * (cego) — os estados que ALARMAM. `bootstrap` e `inconclusivo` não alarmam e não
 * pagam re-consulta: o teto de chamadas extras é o número de crons realmente doentes,
 * não 24 (o job roda em todo PR e o GITHUB_TOKEN tem 1000 req/h por repo).
 */
export function precisaConfirmar(cron, consulta, nowMs) {
  const l = classificarLiveness(cron, consulta, nowMs).estado;
  const s = classificarSucesso(consulta).estado;
  return l === 'morto' || l === 'cego' || s === 'falhou' || s === 'cego';
}

/**
 * PORTA DE HEARTBEAT DE **UM** CRON — para o auto-canário single-cron que este arquivo
 * generaliza (`memory-health.yml`, ADR 0317 §2).
 *
 * Por que existe (2026-09-21): o canário fazia a MESMA pergunta, com a MESMA query
 * (`run list --workflow X --event schedule --status completed --limit 1`), mas decidia
 * com UMA amostra — e portanto nunca recebeu o conserto de 2026-08-13 descrito acima.
 * Em 21/09, na run 35611023564, ele leu `2026-08-28T20:57:39Z` e acusou "cron MORTO há
 * 23 dias" com a cron viva (última agendada 1d antes, 20/09).
 *
 * Medido no dia: 6 falsos-positivos em 4394 runs de PR desde 01/07 (nascimento do
 * canário, 786f75f6cee) — 21/09 leu 28/08 · 26/08 leu 16/07 · 20/08 leu 27/07 · 18/08
 * leu 26/07 (os outros 2, de 20/07, falharam antes de imprimir). Denominador:
 *   gh api "repos/{owner}/{repo}/actions/workflows/290947446/runs?per_page=1\
 *     &event=pull_request&created=>=2026-07-01" --jq .total_count
 * Nos 4, a data lida ocupa a posição `dias+1` na lista filtrada —
 * e como a cron é diária, isso é CONSEQUÊNCIA da cadência, não evidência de paginação:
 * a resposta inteira era um retrato velho, igual ao caso de 08-13. Refutadas por
 * medição no mesmo dia: registro de workflow duplicado (a API lista 1 só), ordenação
 * (`per_page=100` vem monotônica), re-run (attempt=1), e token/escopo (defeito dessas
 * classes seria determinístico — não 6 em milhares com o mesmo `GITHUB_TOKEN`).
 *
 * ⚠️ Difere do laço principal em UM ponto, de propósito: aqui `bootstrap` TAMBÉM paga
 * re-consulta. No watchdog ele é 🟡 informativo; no canário ele sai VERDE (exit 0),
 * então um retrato velho o bastante para preceder a 1ª run agendada viraria fail-open —
 * a doença da lápide 2026-07-29. O custo no caso saudável segue ZERO: quem tem run
 * fresca não re-consulta.
 *
 * `limiteDias` é do CHAMADOR (o canário usa 8), e não a cadência: quem define política
 * é quem alarma. Aqui só se decide se vale gastar leitura extra antes de responder.
 */
export function confirmarHeartbeat(consultar, file, limiteDias, nowMs, tentativas = CONFIRMACOES) {
  const fresca = (a) => a && a.ok === true && a.at
    && Math.floor((nowMs - new Date(a.at).getTime()) / 86400000) <= limiteDias;
  const amostras = [consultar(file)];
  while (amostras.length < tentativas && !fresca(melhorAmostra(amostras))) amostras.push(consultar(file, amostras.length));
  return { ...melhorAmostra(amostras), leituras: amostras.length };
}

/**
 * FIAÇÃO dos eixos 1 e 3 — pura de propósito, recebendo `consultar` por parâmetro.
 *
 * Antes, este laço vivia solto no corpo do script e NENHUM assert o alcançava: a
 * revisão adversarial de 2026-08-03 provou com mutantes que desligar o eixo 3 inteiro
 * — trocar `if (s.estado === 'falhou')` por `if (false)`, ou tirar `rs.exit` do
 * `process.exit` — deixava o selftest VERDE. Os asserts provavam as funções puras e
 * nada da invocação: a classe "correção-do-mecanismo ≠ invocação" (§5 2026-07-09),
 * justamente o defeito que o eixo 2 deste arquivo se gaba de ter consertado.
 *
 * Residual honesto que permanece: a linha `process.exit(decidirExit(...))` no corpo do
 * script segue fora de teste — para cobri-la seria preciso E2E com `gh` stubado. O que
 * este refactor faz é reduzir a superfície não-testada de um laço inteiro para uma
 * linha, não zerá-la. Declarar isso é parte do conserto.
 */
export function avaliarCrons(wfs, consultar, nowMs, ativos = new Map(), tentativas = CONFIRMACOES) {
  const dead = [], boot = [], alive = [], cego = [], estados = [];
  const falhando = [], inconclusivos = [], silenciados = [], estadosSucesso = [];
  let reconsultas = 0;
  for (const { file, cron } of wfs) {
    const amostras = [consultar(file)]; // UMA consulta alimenta os eixos 1 e 3
    // Só quem ia alarmar paga confirmação; para assim que uma amostra desmentir o alarme.
    while (amostras.length < tentativas && precisaConfirmar(cron, melhorAmostra(amostras), nowMs)) {
      amostras.push(consultar(file, amostras.length)); // outra FORMA de URL (emenda 09-30)
      reconsultas++;
    }
    const consulta = melhorAmostra(amostras);
    const c = classificarLiveness(cron, consulta, nowMs);
    const s = classificarSucesso(consulta);
    // O silêncio só alcança o eixo 3, e só quando ele de fato FALHOU: silenciar um cron
    // verde é no-op, e o eixo 1 (morto) e o 2 (entrega) seguem intocados de propósito —
    // "vermelho esperado" é sobre a run falhar, nunca sobre o cron parar de existir.
    const sil = s.estado === 'falhou' ? ativos.get(file) : undefined;
    estadosSucesso.push(sil ? 'silenciado' : s.estado);
    if (sil) silenciados.push(`${file} — CONCLUIU '${s.conclusion}' (${s.at}) · silenciado até ${sil.expira_em} (${sil.diasRestantes}d restantes) por [${sil.declarado_por}]: ${sil.razao}`);
    else if (s.estado === 'falhou') falhando.push(`${file} — última run agendada CONCLUIU '${s.conclusion}' (${s.at})`);
    else if (s.estado === 'inconclusivo') inconclusivos.push(`${file} — última run agendada CONCLUIU '${s.conclusion}' (${s.at}) — não afirma sucesso nem defeito`);
    estados.push(c.estado);
    if (c.estado === 'cego') cego.push(`${file} (cron '${cron}') — NÃO CONSULTÁVEL (gh ausente/sem auth/sem 'actions:read'/API fora): este cron NÃO foi medido`);
    else if (c.estado === 'bootstrap') boot.push(`${file} (cron '${cron}') — sem run agendada ainda (bootstrap; arma na 1ª execução)`);
    else if (c.estado === 'morto') dead.push(`${file} (cron '${cron}') MORTO há ${c.dias}d (limite ${c.limite}d) — última agendada: ${c.at}`);
    else alive.push(`${file} ${c.dias}d/${c.limite}d`);
  }
  return { dead, boot, alive, cego, estados, falhando, inconclusivos, silenciados, estadosSucesso, reconsultas };
}

/**
 * Decisão de saída dos 3 eixos, num só lugar testável.
 * `silencioInvalido` entra como 4ª causa independente: registro malformado é defeito
 * DO REGISTRO, não do cron — e tratá-lo como "nenhum silêncio" deixaria uma entrada
 * quebrada passar por ausência (fail-open), que é a doença que este arquivo cataloga.
 */
export function decidirExit(rLiveness, rSucesso, falhouEntrega, silencioInvalido = false) {
  return (rLiveness.exit || rSucesso.exit || falhouEntrega || silencioInvalido) ? 1 : 0;
}

/**
 * Agrega o eixo 3. `afirmaVerde` exige medição de todos E que ninguém esteja
 * inconclusivo — mesma regra do eixo 1: não se afirma sobre o que não se mediu.
 * `exit` só conta falha REAL: cancelamento não derruba o job.
 */
export function resumoSucesso(estados) {
  const cont = { ok: 0, bootstrap: 0, cego: 0, falhou: 0, inconclusivo: 0, silenciado: 0 };
  for (const e of estados) if (e in cont) cont[e]++;
  const total = estados.length;
  return { ...cont, total, medidos: total - cont.cego,
    // `silenciado` NÃO derruba o exit — é exatamente para isso que o silêncio serve.
    // Mas PROÍBE `afirmaVerde`: suprimir um vermelho é decisão registrada, não sucesso,
    // e deixar a frase "todos concluíram com sucesso" sair com um silêncio ativo seria
    // o relatório mentindo por omissão — o defeito que este eixo já corrigiu uma vez.
    afirmaVerde: cont.falhou === 0 && cont.cego === 0 && cont.inconclusivo === 0 && cont.silenciado === 0,
    exit: cont.falhou > 0 ? 1 : 0 };
}

// ─────────────────────────────────────────────────────────────────────────────
// EIXO 2 — ENTREGA (artefato de estado que envelheceu)
// ─────────────────────────────────────────────────────────────────────────────

/** Dias sem atualizar antes de acusar. 60d: os 5 verdadeiros tinham 71d, o mais velho legítimo 44d. */
const ENTREGA_LIMITE_DIAS = Number(process.env.OBRA_PARADA_DIAS || 60);

/**
 * Chaves de data interna que os artefatos de estado do projeto usam de fato
 * (levantadas varrendo os 290 arquivos, não supostas). Inclui as PT-BR: o projeto
 * escreve em PT-BR e `governance/jana-ragas-real-baseline.json` usa `gerado_em` —
 * sem elas o eixo teria ponto cego justo nos artefatos mais "da casa".
 */
const CHAVES_DATA = ['generated_at', 'updated_at', 'last_grade_at', 'last_updated',
  'snapshot_at', 'computed_at', 'reconciled_at', 'distilled_at',
  'gerado_em', 'atualizado_em', 'gerado_por_em', 'ultima_data'];

/** Artefatos de estado versionados (JSON/YAML sob governance/ e memory/governance/). */
/**
 * ⛔ CEGO ≠ "nada parado". Até 2026-09-03 este `catch` devolvia `[]`, e o relatório
 * então imprimia "✓ nenhum artefato de estado além do limite" com exit 0 — tendo
 * enumerado ZERO. É o MESMO colapso que o eixo 1 sofria até 2026-07-29 (ver cabeçalho:
 * "o colapso fazia o relatório afirmar '✓ todos os N crons' tendo medido ZERO"),
 * reencenado no eixo 2 porque a correção de lá não atravessou pra cá. Ausência de
 * medição não é estado do artefato — nos dois eixos.
 *
 * O eixo 2 se anuncia como "não precisa de `gh`, não precisa de rede" (verdade), mas
 * ele PRECISA de `git`: a enumeração é `git ls-files`. Essa dependência era muda —
 * fora de um repo (ou sem o binário) o gate virava carimbo. Agora ela se declara.
 */
function arquivosDeEstado() {
  try {
    const arquivos = execSync('git ls-files', { encoding: 'utf8', maxBuffer: 32 * 1024 * 1024 })
      .split('\n')
      .filter((p) => /^(memory\/)?governance\/.*\.(json|ya?ml)$/.test(p));
    return { arquivos, erro: null };
  } catch (e) {
    return { arquivos: [], erro: `git ls-files falhou (${String(e?.message ?? e).split('\n')[0]})` };
  }
}

/**
 * Extrai a data interna MAIS RECENTE do texto (o artefato pode ter várias).
 * Retorna 'YYYY-MM-DD' ou null quando o arquivo não se data — e não-datado NUNCA
 * é acusado: medir idade do que não declara data seria inventar o número.
 */
export function dataInterna(txt) {
  // O lookbehind exige a chave INTEIRA. Sem ele, `oldest_distilled_at` (métrica do
  // sdd-scorecard: o BRIEFING mais antigo, que não anda quando o artefato é publicado)
  // casava como `distilled_at`. O scorecard era commitado todo dia e saía "parado 64d".
  const re = new RegExp(`(?<![A-Za-z0-9_])(${CHAVES_DATA.join('|')})["']?\\s*[:=]\\s*["']?(\\d{4}-\\d{2}-\\d{2})`, 'g');
  const achadas = [...txt.matchAll(re)].map((m) => m[2]).sort();
  return achadas.length ? achadas[achadas.length - 1] : null;
}

/**
 * Modelo de frescor DECLARADO pelo próprio artefato (2026-10-13). Caso (c) da mensagem
 * do eixo: há artefato cuja data interna NÃO mede frescor, porque ele só muda num
 * EVENTO (colisão nova de ADR, arquivo novo importando Modules/), não por cadência.
 * Medido no dia: `dependency-direction-baseline.json` teve 2 commits em 2026-10-02
 * (allowlist revisada) e seguiu com `generated_at: 2026-08-12`; o `adr-alias-map.json`
 * batia 13/13 com o oráculo dele (`adr-index-generate`) e mesmo assim saía 🔴 62d. A
 * idade dos dois media "nenhum evento em 62d", que é boa notícia, não obra parada.
 *
 * A saída NÃO é silêncio: o artefato declara, em JSON, `_frescor` com
 *   { "modelo": "por-evento", "oraculo": "<comando que prova o frescor sem data>",
 *     "razao": "<por que a data não mede frescor aqui>" }
 * e passa a ser LISTADO (📌) no relatório em vez de medido por idade. Declaração
 * incompleta é dita e NÃO isenta — o artefato segue medido. Só JSON: YAML de estado
 * aqui é curadoria (scorecards), exatamente o caso (b) que deve continuar alarmando.
 * Retorna { valido, oraculo, razao, erro } ou null quando não há declaração.
 */
export function frescorDeclarado(txt) {
  let doc;
  try { doc = JSON.parse(txt); } catch { return null; }
  const f = doc && typeof doc === 'object' ? doc._frescor : undefined;
  if (f === undefined) return null;
  if (!f || typeof f !== 'object') return { valido: false, erro: "'_frescor' tem que ser objeto" };
  if (f.modelo !== 'por-evento') return { valido: false, erro: `'_frescor.modelo' desconhecido (${JSON.stringify(f.modelo)}) — só 'por-evento' existe` };
  if (typeof f.oraculo !== 'string' || f.oraculo.trim().length < RAZAO_MINIMA_CHARS) return { valido: false, erro: "'_frescor.oraculo' ausente — sem comando que prove o frescor, a declaração é só silêncio" };
  if (typeof f.razao !== 'string' || f.razao.trim().length < RAZAO_MINIMA_CHARS) return { valido: false, erro: "'_frescor.razao' ausente ou curta demais" };
  return { valido: true, oraculo: f.oraculo.trim(), razao: f.razao.trim(), erro: null };
}

/**
 * NÚCLEO PURO (testável, sem I/O): recebe [{arquivo, data}] e devolve os parados.
 * `nowMs` injetado — determinístico no selftest, real na execução.
 */
export function paradosEntre(entradas, nowMs, limiteDias) {
  const out = [];
  for (const { arquivo, data } of entradas) {
    if (!data) continue;
    const dias = Math.floor((nowMs - Date.parse(`${data}T00:00:00Z`)) / 86400000);
    if (dias > limiteDias) out.push({ arquivo, data, dias });
  }
  return out.sort((a, b) => b.dias - a.dias);
}

function checarEntrega(nowMs) {
  const { arquivos, erro } = arquivosDeEstado();
  const entradas = [];
  const porEvento = [];
  const declaracoesInvalidas = [];
  for (const arquivo of arquivos) {
    let txt;
    try { txt = readFileSync(join(ROOT, arquivo), 'utf8'); } catch { continue; }
    const data = dataInterna(txt);
    const fr = data ? frescorDeclarado(txt) : null;
    if (fr && fr.valido) { porEvento.push({ arquivo, data, oraculo: fr.oraculo, razao: fr.razao }); continue; }
    if (fr) declaracoesInvalidas.push({ arquivo, erro: fr.erro });
    entradas.push({ arquivo, data });
  }
  const datados = entradas.filter((e) => e.data);
  return {
    gate: 'obra-parada',
    limite_dias: ENTREGA_LIMITE_DIAS,
    // `cego` é ADITIVO no shape do --json (consumidor: ObraParadaBriefLineService).
    // Quem só lê {gate,limite_dias,parados} segue funcionando; quem quiser distinguir
    // "não medi" de "nada parado" agora TEM como — antes os dois eram `parados: []`.
    cego: Boolean(erro),
    erro_enumeracao: erro,
    total_estado: entradas.length + porEvento.length,
    total_datados: datados.length + porEvento.length,
    parados: paradosEntre(datados, nowMs, ENTREGA_LIMITE_DIAS),
    // Aditivos no shape do --json (ver `cego` acima): declarados fora da medida de idade.
    por_evento: porEvento,
    declaracoes_invalidas: declaracoesInvalidas,
  };
}

function reportarEntrega(r) {
  // Cego vem ANTES de qualquer contagem: com a enumeração falha, `total_estado: 0` e
  // `parados: []` não são medição, são o buraco. Sai != 0 pelo mesmo motivo do eixo 1.
  if (r.cego) {
    console.error(`\n⛔ entrega NÃO MEDIDA: ${r.erro_enumeracao} — a enumeração dos artefatos de estado usa 'git ls-files', e ela falhou. NADA pode ser afirmado sobre obra parada (nem que há, nem que não há). Rode dentro do checkout do repo, com 'git' no PATH.`);
    return 1;
  }
  console.log(`\n📦 entrega — ${r.total_datados} artefato(s) de estado com data interna (de ${r.total_estado}) · limite ${r.limite_dias}d · ${r.parados.length} 🔴 parado(s)`);
  for (const e of r.por_evento) console.log(`📌 ${e.arquivo} — frescor POR EVENTO (data interna ${e.data} não mede frescor) · oráculo: ${e.oraculo}`);
  for (const d of r.declaracoes_invalidas) console.error(`⚠️ ${d.arquivo} — declaração '_frescor' inválida, segue medido por idade: ${d.erro}`);
  for (const p of r.parados) console.error(`🔴 ${p.arquivo} — parado há ${p.dias}d (última data interna: ${p.data})`);
  if (!r.parados.length) { console.log(`✓ nenhum artefato de estado além do limite.`); return 0; }
  console.error(`\n✗ ${r.parados.length} artefato(s) de estado parado(s) além do limite. Este eixo mede IDADE, não autoria — ele não sabe se o artefato tem escritor automático. Ao investigar, o achado cai num dos 3 casos: (a) cron que rodava e parou de ENTREGAR → conserta a entrega; (b) artefato CURADO À MÃO cuja revisão envelheceu → re-cura, ou aposenta quem o consome; (c) mecanismo inteiro parado → aposenta com lápide; ou a data interna NÃO mede frescor (artefato que só muda por EVENTO) → declare no próprio JSON '_frescor': {modelo:'por-evento', oraculo, razao} e ele sai da medida de idade, listado como 📌. Como distinguir: varra os escritores do path (quem faz write nele) — sem escritor, não é (a). Precedente 2026-07-26 (os 5 scorecards do Governance v4): varredura contada achou ZERO escritores — os crons de 06:05/07:00 apenas LEEM —, então NÃO era (a). [W] decidiu (b): revisar os 5 (#4822). Conferir "quem escreve neste path" é o passo que separa os 3 casos.`);
  return 1;
}

// ── heartbeat de UM cron: porta do auto-canário do memory-health (2026-09-21) ─
// Imprime em stdout a data ISO da última run agendada CONFIRMADA (vazio = bootstrap
// real). A política (quantos dias são demais) é do chamador. Sai != 0 quando não
// conseguiu medir, para o chamador falhar fechado em vez de ler vazio como "sem run"
// — o colapso que a lápide 2026-07-29 catalogou.
if (EH_MAIN && ARGS.has('--heartbeat')) {
  const argv = process.argv.slice(2);
  const file = argv[argv.indexOf('--heartbeat') + 1] || '';
  const iLim = argv.indexOf('--limite-dias');
  const limite = iLim >= 0 ? Number(argv[iLim + 1]) : NaN;
  if (!file || file.startsWith('--') || !Number.isFinite(limite) || limite <= 0) {
    console.error('uso: cron-watchdog.mjs --heartbeat <workflow.yml> --limite-dias <N>');
    process.exit(2);
  }
  const r = confirmarHeartbeat(lastScheduledRun, file, limite, Date.now());
  if (r.ok !== true) {
    console.error(`⛔ NÃO MEDIDO: não consegui perguntar pela última run agendada de ${file} `
      + "(gh ausente/sem auth/sem 'actions:read'/API fora). Ausência de medição não é estado do cron.");
    process.exit(3);
  }
  if (r.leituras > 1) {
    console.error(`   ↻ ${r.leituras - 1} re-consulta(s): 1ª amostra suspeita — o índice do GitHub `
      + 'pode servir retrato velho (ver cabeçalho deste arquivo).');
  }
  console.log(r.at || '');
  process.exit(0);
}

// ── EIXO 4: o agendador de produção começou o que devia? ────────────────────
/**
 * Julga a saída de `php artisan agenda:vigia --json`. Texto que não é a medida esperada
 * é NÃO MEDIDO (exit 2), nunca "nada faltou": SSH que falhou, comando ausente e zero
 * rotinas acompanhadas chegam aqui como texto ruim.
 */
export function avaliarAgenda(texto) {
  const linha = String(texto || '').split(/\r?\n/).find((l) => l.includes('"agenda-vigia/v1"'));
  let j;
  try { j = JSON.parse(linha); } catch { j = null; }
  if (!j || !Array.isArray(j.nao_comecaram) || !(j.acompanhadas > 0)) {
    return { exit: 2, linhas: ['⛔ NÃO MEDIDO: sem a saída de agenda:vigia. Nada se afirma sobre o agendador.'] };
  }
  if (!j.nao_comecaram.length) {
    return { exit: 0, linhas: [`✓ agendador — ${j.acompanhadas} rotinas de hora fixa, todas começaram (medido em ${j.medido_em}).`] };
  }
  return {
    exit: 1,
    linhas: [
      ...j.nao_comecaram.map((f) => `🔴 ${f.devido_em} ${f.comando} — ${f.motivo}`),
      `✗ ${j.nao_comecaram.length} de ${j.acompanhadas} rotina(s) não começaram. Receita: memory/reference/deploy-recovery-patterns.md §13.`,
    ],
  };
}

if (EH_MAIN && ARGS.has('--agenda')) {
  const arquivo = process.argv[process.argv.indexOf('--agenda') + 1];
  let texto = '';
  try { texto = readFileSync(arquivo, 'utf8'); } catch { /* vira NÃO MEDIDO */ }
  const r = avaliarAgenda(texto);
  for (const l of r.linhas) (r.exit ? console.error : console.log)(l);
  process.exit(r.exit);
}

// ── selftest: o núcleo morde e libera (fixture ruim + fixture boa) ───────────
if (EH_MAIN && ARGS.has('--selftest')) {
  const NOW = Date.parse('2026-07-26T00:00:00Z');
  let falhas = 0;
  const ok = (cond, msg) => { console.log((cond ? '  PASS ' : '  FAIL ') + msg); if (!cond) falhas++; };

  const ruim = paradosEntre([{ arquivo: 'x.yaml', data: '2026-05-16' }], NOW, 60);
  ok(ruim.length === 1 && ruim[0].dias === 71, 'MORDE: artefato de 71d acusado (limite 60)');

  const boa = paradosEntre([{ arquivo: 'y.json', data: '2026-07-24' }], NOW, 60);
  ok(boa.length === 0, 'LIBERA: artefato de 2d passa');

  const borda = paradosEntre([{ arquivo: 'z.json', data: '2026-06-12' }], NOW, 60);
  ok(borda.length === 0, 'LIBERA: 44d (o mais velho legítimo medido) passa — sem FP');

  ok(paradosEntre([{ arquivo: 'n.json', data: null }], NOW, 60).length === 0,
    'LIBERA: artefato sem data interna nunca é acusado');

  ok(dataInterna('"generated_at": "2026-01-01"\n"updated_at": "2026-07-01"') === '2026-07-01',
    'dataInterna: pega a MAIS RECENTE quando há várias');
  ok(dataInterna('{"foo": 1}') === null, 'dataInterna: sem chave de data → null');
  ok(dataInterna('"oldest_distilled_at": "2026-09-06"') === null,
    'dataInterna: sufixo de outra chave NÃO conta (oldest_distilled_at não é distilled_at)');
  ok(dataInterna('"distilled_at": "2026-09-06"') === '2026-09-06',
    'dataInterna: a chave inteira segue contando (controle do lookbehind)');
  ok(dataInterna('"gerado_em": "2026-07-01"') === '2026-07-01',
    'dataInterna: reconhece chave PT-BR (gerado_em) — o projeto escreve em PT-BR');
  // Regressão: `governance/route-hits.json` usa `ultima_data` e alimenta DOIS gates
  // required (charter-live-signal + anchor-lint). Sem esta chave ele era varrido e
  // classificado como não-datado → invisível pra sempre. Achado da auditoria 07-26.
  ok(dataInterna('"ultima_data": "2026-07-11"') === '2026-07-11',
    'dataInterna: reconhece ultima_data (route-hits.json → 2 gates required)');

  // ── frescor declarado por evento (2026-10-13) ────────────────────────────────
  const decl = (o) => JSON.stringify({ generated_at: '2026-01-01', _frescor: { modelo: 'por-evento', oraculo: 'node x.mjs --check', razao: 'só muda quando colide um ADR novo', ...o } });
  ok(frescorDeclarado(decl({}))?.valido === true, 'LIBERA: _frescor completo é válido');
  ok(frescorDeclarado(decl({ oraculo: '' }))?.valido === false, 'MORDE: _frescor sem oráculo NÃO isenta (silêncio sem prova)');
  ok(frescorDeclarado(decl({ razao: 'ok' }))?.valido === false, 'MORDE: _frescor com razão curta NÃO isenta');
  ok(frescorDeclarado(decl({ modelo: 'nunca-alarma' }))?.valido === false, 'MORDE: modelo desconhecido NÃO isenta');
  ok(frescorDeclarado('{"generated_at":"2026-01-01"}') === null, 'sem _frescor → null (medido por idade, como antes)');
  ok(frescorDeclarado('generated_at: 2026-01-01') === null, 'YAML não declara frescor (curadoria segue alarmando)');

  const ordem = paradosEntre([{ arquivo: 'novo', data: '2026-05-20' }, { arquivo: 'velho', data: '2026-01-01' }], NOW, 60);
  ok(ordem[0].arquivo === 'velho', 'ordena do mais parado pro menos');

  // ── BITE-TEST do eixo 2 CEGO: exercita o CLI DE FORA, não um helper puro ──────
  // Por que subprocesso e não assert em função pura: o colapso morava no caminho
  // enumerar→reportar→exit, e assert sobre satélite exportado não prova contrato de
  // pipeline (§5 2026-07-30). Rodar `--entrega` com cwd fora de qualquer repo faz
  // `git ls-files` falhar de verdade — a MESMA falha do mundo real, não simulada.
  {
    const tmp = mkdtempSync(join(tmpdir(), 'cw-cego-'));
    const r = spawnSync(process.execPath, [fileURLToPath(import.meta.url), '--entrega'],
      { cwd: tmp, encoding: 'utf8' });
    const saida = `${r.stdout ?? ''}${r.stderr ?? ''}`;
    ok(r.status !== 0, `MORDE: fora de repo git, --entrega sai != 0 (rc=${r.status})`);
    ok(/NÃO MEDIDA/.test(saida), 'MORDE: diz "NÃO MEDIDA" em vez de afirmar verde');
    // Controle negativo — a frase falsa que existia antes NÃO pode voltar a aparecer
    // no caminho cego. Sem este assert, reintroduzir o `catch { return [] }` deixaria
    // o selftest verde (foi assim que o defeito sobreviveu no eixo 2).
    ok(!/nenhum artefato de estado além do limite/.test(saida),
      'NÃO AFIRMA: o "✓ nenhum ... além do limite" não aparece quando nada foi enumerado');
    rmSync(tmp, { recursive: true, force: true });
  }

  // LIBERA: dentro do repo a enumeração funciona e o eixo NÃO se declara cego —
  // controle positivo, senão "morde sempre" passaria por "morde certo".
  ok(checarEntrega(Date.now()).cego === false,
    'LIBERA: dentro do checkout, cego=false (a enumeração de fato mediu)');

  // PIPELINE (não helper): num repo git descartável, um JSON de estado com _frescor
  // válido sai de `parados` e entra em `por_evento` pelo CLI --json; o mesmo arquivo
  // com o oráculo apagado volta a ser acusado. Mutação no caminho enumerar→ler→
  // classificar que o relatório usa, não num satélite (§5 2026-07-30).
  {
    const tmp = mkdtempSync(join(tmpdir(), 'cw-frescor-'));
    const g = (...a) => spawnSync('git', a, { cwd: tmp, encoding: 'utf8' });
    g('init', '-q');
    mkdirSync(join(tmp, 'governance'), { recursive: true });
    const alvo = join(tmp, 'governance', 'x.json');
    const roda = () => {
      const r = spawnSync(process.execPath, [fileURLToPath(import.meta.url), '--json'], { cwd: tmp, encoding: 'utf8' });
      try { return JSON.parse(r.stdout); } catch { return {}; }
    };
    writeFileSync(alvo, decl({}));
    g('add', '.');
    const a = roda();
    ok(a.cego === false && a.parados?.length === 0 && a.por_evento?.[0]?.arquivo === 'governance/x.json',
      'PIPELINE LIBERA: _frescor válido → por_evento, não parado');
    writeFileSync(alvo, decl({ oraculo: '' }));
    const b = roda();
    ok(b.parados?.[0]?.arquivo === 'governance/x.json' && b.declaracoes_invalidas?.length === 1,
      'PIPELINE MORDE: oráculo apagado → volta a parado + declaração inválida dita');
    rmSync(tmp, { recursive: true, force: true });
  }

  // ── EIXO 1: "não consegui perguntar" ≠ "nunca rodou" (defeito medido 2026-07-29) ──
  // Sem `gh` no host, os 8 workflows saíam como 🟡 bootstrap e o relatório terminava em
  // "✓ todos os 24 crons com heartbeat < limite" — tendo medido ZERO. `system-map.yml`,
  // um dos 8, tem 16 runs agendadas reais. Falso por construção, não por dado velho.
  ok(interpretarResposta({ ok: false }).ok === false,
    'consulta que FALHOU → ok:false (não vira ausência de run)');
  ok(interpretarResposta({ ok: true, out: '[]' }).at === '',
    'consulta OK com zero runs → bootstrap de verdade (at vazio)');
  ok(interpretarResposta({ ok: true, out: '[{"createdAt":"2026-07-28T12:19:54Z"}]' }).at === '2026-07-28T12:19:54Z',
    'consulta OK com run → devolve o timestamp');
  ok(interpretarResposta({ ok: true, out: 'nao é json' }).ok === false,
    'resposta ILEGÍVEL → cego, nunca ausência (defeito do consultante ≠ estado do cron)');

  ok(classificarLiveness('30 10 * * *', { ok: false }, NOW).estado === 'cego',
    'BITE: consulta falhou → estado CEGO (antes virava bootstrap benigno)');
  ok(classificarLiveness('30 10 * * *', { ok: true, at: '' }, NOW).estado === 'bootstrap',
    'LIBERA: bootstrap legítimo continua bootstrap (não virou cego ao contrário)');
  ok(classificarLiveness('30 10 * * *', { ok: true, at: '2026-07-25T10:00:00Z' }, NOW).estado === 'vivo',
    'LIBERA: run de 1d no cron diário segue viva');
  ok(classificarLiveness('30 10 * * *', { ok: true, at: '2026-07-01T10:00:00Z' }, NOW).estado === 'morto',
    'MORDE: run de 25d no cron diário (limite 3d) segue MORTA — alarme original intacto');

  const cegoTotal = resumoLiveness(['cego', 'cego', 'cego']);
  ok(cegoTotal.exit === 1 && cegoTotal.afirmaVerde === false,
    'BITE: cegueira TOTAL → exit 1 e proibido afirmar verde (antes: exit 0 + "✓ todos")');
  const cegoParcial = resumoLiveness(['vivo', 'vivo', 'cego']);
  ok(cegoParcial.exit === 0 && cegoParcial.afirmaVerde === false && cegoParcial.medidos === 2,
    'cegueira PARCIAL → não derruba (transitório), mas também não afirma verde');
  ok(resumoLiveness(['vivo', 'vivo', 'bootstrap']).afirmaVerde === true,
    'LIBERA: tudo medido e ninguém morto → pode afirmar verde (não virou carimbo ao contrário)');
  ok(resumoLiveness(['vivo', 'morto']).exit === 1,
    'MORDE: um morto entre medidos → exit 1 (o alarme que já existia)');

  // ── EIXO 3: "rodou" ≠ "deu certo" — o caso REAL, com os dados reais ──────────
  // system-map: 4 falhas seguidas (30/07→02/08) com heartbeat fresco; governance-drift:
  // 40/40 falhas desde 24/06. Os dois VIVOS o tempo todo — logo o eixo 1 os dava verdes.
  const runFalha = { ok: true, out: '[{"createdAt":"2026-08-02T11:40:32Z","conclusion":"failure"}]' };
  const runOk = { ok: true, out: '[{"createdAt":"2026-08-02T11:40:32Z","conclusion":"success"}]' };

  ok(interpretarResposta(runFalha).conclusion === 'failure',
    'a conclusão vem na MESMA consulta (sem chamada extra de API)');
  ok(classificarSucesso(interpretarResposta(runFalha)).estado === 'falhou',
    'MORDE: última agendada = failure → FALHOU (o caso system-map/governance-drift)');
  ok(classificarLiveness('30 10 * * *', interpretarResposta(runFalha), Date.parse('2026-08-03T12:00:00Z')).estado === 'vivo',
    'e ela segue VIVA no eixo 1 — é exatamente o vão: vivo E falhando ao mesmo tempo');
  ok(classificarSucesso(interpretarResposta(runOk)).estado === 'ok',
    'LIBERA: última agendada = success → ok (21 dos 24 medidos caem aqui)');
  ok(classificarSucesso({ ok: false }).estado === 'cego',
    'consulta falhou → CEGO, nunca "deu certo" (fail-open é o que a ADR 0317 §2 pune)');
  ok(classificarSucesso({ ok: true, at: '' }).estado === 'bootstrap',
    'LIBERA: sem run agendada ainda → bootstrap, não falha');
  ok(classificarSucesso({ ok: true, at: '2026-08-02T11:40:32Z', conclusion: '' }).estado === 'cego',
    'BITE: run completed SEM conclusion → cego, não sucesso (campo ausente ≠ verde)');
  ok(resumoSucesso(['ok', 'ok', 'falhou']).exit === 1 && resumoSucesso(['ok', 'ok', 'falhou']).afirmaVerde === false,
    'MORDE: um falhando entre medidos → exit 1 e proibido afirmar verde');
  ok(resumoSucesso(['ok', 'ok', 'bootstrap']).exit === 0 && resumoSucesso(['ok', 'ok', 'bootstrap']).afirmaVerde === true,
    'LIBERA: todos medidos com sucesso → verde (não virou alarme permanente)');
  ok(resumoSucesso(['ok', 'cego']).afirmaVerde === false && resumoSucesso(['ok', 'cego']).exit === 0,
    'cegueira parcial no eixo 3 → não derruba, mas também não afirma verde');

  // ── FP MEDIDO: `completed` tem 9 conclusões, não 2 (revisão adversarial 2026-08-03) ──
  // 20 dos 24 workflows agendados usam `cancel-in-progress: true`, e a run 29219824034
  // (`mcp-drift-sentinel`, 13/07) é um cancelamento REAL que o `--status completed` devolve.
  const runCancel = { ok: true, at: '2026-07-13T02:35:14Z', conclusion: 'cancelled' };
  ok(classificarSucesso(runCancel).estado === 'inconclusivo',
    'BITE: cancelled → INCONCLUSIVO, não "falhou" (o FP real do caso 29219824034)');
  ok(resumoSucesso(['ok', 'inconclusivo']).exit === 0,
    'LIBERA: cancelamento benigno NÃO derruba o job');
  ok(resumoSucesso(['ok', 'inconclusivo']).afirmaVerde === false,
    'mas também não deixa afirmar verde — não se afirma sobre o que não se mediu');
  for (const c of ['skipped', 'neutral', 'stale', 'action_required']) {
    ok(classificarSucesso({ ok: true, at: 'x', conclusion: c }).estado === 'inconclusivo',
      `LIBERA: '${c}' → inconclusivo (não é defeito do cron)`);
  }
  for (const c of ['failure', 'timed_out', 'startup_failure']) {
    ok(classificarSucesso({ ok: true, at: 'x', conclusion: c }).estado === 'falhou',
      `MORDE: '${c}' → falhou (falha real continua mordendo)`);
  }
  ok(classificarSucesso({ ok: true, at: 'x', conclusion: 'conclusao_futura_do_github' }).estado === 'inconclusivo',
    'conclusão DESCONHECIDA → inconclusivo, nunca sucesso (fail-open com cara de exaustividade)');

  // ── FIAÇÃO: os mutantes que passavam verde antes (mut1/mut2 da revisão adversarial) ──
  const wfsFake = [{ file: 'a.yml', cron: '30 10 * * *' }, { file: 'b.yml', cron: '30 10 * * *' }];
  const NOW3 = Date.parse('2026-08-03T12:00:00Z');
  const consultaFake = (f) => (f === 'a.yml'
    ? { ok: true, at: '2026-08-03T10:30:00Z', conclusion: 'failure' }
    : { ok: true, at: '2026-08-03T10:30:00Z', conclusion: 'success' });
  const av = avaliarCrons(wfsFake, consultaFake, NOW3);
  ok(av.falhando.length === 1 && av.falhando[0].includes('a.yml'),
    'FIAÇÃO: o laço REPORTA o cron falhando (mata o mutante `if (false) falhando.push`)');
  ok(av.estados.every((e) => e === 'vivo'),
    'FIAÇÃO: e os dois seguem VIVOS no eixo 1 — o vão, medido pela fiação inteira');
  ok(decidirExit(resumoLiveness(av.estados), resumoSucesso(av.estadosSucesso), 0) === 1,
    'FIAÇÃO: eixo 3 sozinho derruba o exit (mata o mutante que tira `rs.exit`)');
  ok(decidirExit({ exit: 0 }, { exit: 0 }, 0) === 0 && decidirExit({ exit: 0 }, { exit: 0 }, 1) === 1,
    'FIAÇÃO: sem falha → 0; entrega parada sozinha → 1 (os outros eixos seguem ligados)');
  const avCancel = avaliarCrons([{ file: 'c.yml', cron: '30 10 * * *' }],
    () => ({ ok: true, at: '2026-08-03T10:30:00Z', conclusion: 'cancelled' }), NOW3);
  ok(avCancel.falhando.length === 0 && avCancel.inconclusivos.length === 1
     && decidirExit(resumoLiveness(avCancel.estados), resumoSucesso(avCancel.estadosSucesso), 0) === 0,
    'FIAÇÃO: cron só-cancelado atravessa o caminho inteiro sem derrubar nada');

  // ── SILÊNCIO ("registre por que o vermelho é esperado") — a saída que era falsa ──
  // Cada perna tem controle negativo: um silêncio que NÃO deveria valer não pode valer.
  const HOJE = Date.parse('2026-08-13T12:00:00Z');
  const sil = (o) => ({ silencios: [{ workflow: 'a.yml', razao: 'fix mergeado, aguardando run agendada', expira_em: '2026-08-20', declarado_por: 'W', ...o }] });

  ok(carregarSilencios(sil({}), HOJE).ativos.has('a.yml'),
    'SILÊNCIO: entrada completa e dentro do prazo → ATIVA (a saída anunciada existe de fato)');
  ok(carregarSilencios(null, HOJE).ativos.size === 0 && carregarSilencios({}, HOJE).invalidos.length === 0,
    'LIBERA: registry ausente/vazio → zero silêncios, zero erro (o estado padrão é legítimo)');

  // expirado NÃO suprime — é o que impede a lista de virar allowlist permanente
  const expd = carregarSilencios(sil({ expira_em: '2026-08-01' }), HOJE);
  ok(expd.ativos.size === 0 && expd.expirados.length === 1 && expd.expirados[0].includes('EXPIROU'),
    'MORDE: silêncio EXPIRADO não suprime e é DITO — o vermelho volta sozinho');

  // fail-closed: entrada quebrada nunca vira "sem silêncio"
  for (const [campo, val, rot] of [['razao', 'x', 'razão curta'], ['expira_em', 'ontem', 'data malformada'],
    ['declarado_por', '', 'sem dono'], ['workflow', '', 'sem workflow']]) {
    const bad = carregarSilencios(sil({ [campo]: val }), HOJE);
    ok(bad.invalidos.length === 1 && bad.ativos.size === 0,
      `MORDE: ${rot} → INVÁLIDA (fail-closed), não "sem silêncio"`);
  }
  ok(carregarSilencios(sil({ expira_em: '2027-08-20' }), HOJE).invalidos.length === 1,
    `MORDE: janela > ${JANELA_MAXIMA_DIAS}d → INVÁLIDA (silêncio longo é dívida escondida)`);
  ok(decidirExit({ exit: 0 }, { exit: 0 }, 0, true) === 1,
    'FIAÇÃO: registro inválido sozinho derruba o exit (mata o mutante que o ignora)');

  // FIAÇÃO do silêncio: suprime o exit, NUNCA o relatório nem o eixo 1
  const avSil = avaliarCrons(wfsFake, consultaFake, NOW3, carregarSilencios(sil({}), HOJE).ativos);
  const rsSil = resumoSucesso(avSil.estadosSucesso);
  ok(avSil.falhando.length === 0 && avSil.silenciados.length === 1 && avSil.silenciados[0].includes('a.yml'),
    'FIAÇÃO: cron silenciado sai de `falhando` mas SEGUE no relatório (silêncio tira do exit, não da vista)');
  ok(rsSil.exit === 0 && rsSil.afirmaVerde === false,
    'FIAÇÃO: silenciado não derruba o exit E PROÍBE afirmaVerde (suprimir ≠ estar verde)');
  ok(decidirExit(resumoLiveness(avSil.estados), rsSil, 0) === 0,
    'FIAÇÃO: com o silêncio ativo o caminho inteiro sai 0 — a saída funciona ponta a ponta');

  // controle negativo do ALVO: silenciar não pode alcançar outro cron nem outro eixo
  const avOutro = avaliarCrons(wfsFake, consultaFake, NOW3, carregarSilencios(sil({ workflow: 'zzz.yml' }), HOJE).ativos);
  ok(avOutro.falhando.length === 1 && avOutro.silenciados.length === 0,
    'CONTROLE: silêncio de OUTRO workflow não suprime o a.yml (não é allowlist global)');
  const NOW_MORTO = Date.parse('2026-10-03T12:00:00Z'); // 61d depois → eixo 1 acusa morto
  const avMorto = avaliarCrons([{ file: 'a.yml', cron: '30 10 * * *' }],
    () => ({ ok: true, at: '2026-08-03T10:30:00Z', conclusion: 'failure' }),
    NOW_MORTO, carregarSilencios(sil({ expira_em: '2026-10-10' }), Date.parse('2026-10-03T12:00:00Z')).ativos);
  ok(avMorto.dead.length === 1 && resumoLiveness(avMorto.estados).exit === 1,
    'CONTROLE: silêncio do eixo 3 NÃO alcança o eixo 1 — cron MORTO segue derrubando');

  // ── CONFIRMAÇÃO: amostra única de índice atrasado ≠ estado do cron (2026-08-13) ──
  // Dados REAIS do caso: run 31705264590 (13:30:36Z) contra as 10 runs sãs vizinhas.
  // Ortogonal ao silêncio acima: lá se suprime vermelho VERDADEIRO por decisão humana
  // registrada; aqui se impede o instrumento de AFIRMAR vermelho falso.
  const NOW_CASO = Date.parse('2026-08-13T13:32:05Z');
  const GL_STALE = { ok: true, at: '2026-07-20T11:35:33Z', conclusion: 'success' }; // o que o CI leu
  const GL_FRESCO = { ok: true, at: '2026-08-10T10:07:38Z', conclusion: 'success' }; // a verdade
  const GD_STALE = { ok: true, at: '2026-07-16T11:17:37Z', conclusion: 'failure' };
  const GD_FRESCO = { ok: true, at: '2026-08-13T10:35:50Z', conclusion: 'success' };

  ok(melhorAmostra([GL_STALE, GL_FRESCO]).at === GL_FRESCO.at,
    'melhorAmostra: fica com a MAIS RECENTE (erro do índice é unidirecional: só subestima)');
  ok(melhorAmostra([GL_FRESCO, GL_STALE]).at === GL_FRESCO.at,
    'melhorAmostra: e a ordem de chegada não muda o resultado');
  ok(melhorAmostra([{ ok: false }, GL_STALE]).at === GL_STALE.at,
    'melhorAmostra: amostra CEGA não disputa (não medir ≠ estado do cron — lápide 07-29)');
  ok(melhorAmostra([{ ok: false }, { ok: false }]).ok === false,
    'melhorAmostra: todas cegas → CEGO (não vira bootstrap nem verde)');
  ok(melhorAmostra([]).ok === false, 'melhorAmostra: sem amostra → cego');

  ok(precisaConfirmar('0 9 * * 1', GL_FRESCO, NOW_CASO) === false,
    'CUSTO: cron vivo-e-ok NÃO paga re-consulta');
  ok(precisaConfirmar('0 9 * * 1', GL_STALE, NOW_CASO) === true,
    'CUSTO: 🔴 morto paga re-consulta');
  ok(precisaConfirmar('35 9 * * *', { ok: true, at: '2026-08-13T10:00:00Z', conclusion: 'failure' }, NOW_CASO) === true,
    'CUSTO: 🔴 vivo-mas-falhando paga re-consulta');
  ok(precisaConfirmar('35 9 * * *', { ok: false }, NOW_CASO) === true, 'CUSTO: ⛔ cego paga re-consulta');
  ok(precisaConfirmar('35 9 * * *', { ok: true, at: '' }, NOW_CASO) === false,
    'CUSTO: bootstrap NÃO paga (é 🟡, não alarma)');
  ok(precisaConfirmar('35 9 * * *', { ok: true, at: '2026-08-13T10:00:00Z', conclusion: 'cancelled' }, NOW_CASO) === false,
    'CUSTO: inconclusivo NÃO paga (cancelamento benigno não alarma)');

  // O falso-alarme REAL, reproduzido: 1ª leitura velha, 2ª fresca.
  const wfsCaso = [{ file: 'gitleaks-history.yml', cron: '0 9 * * 1' },
    { file: 'governance-drift.yml', cron: '35 9 * * *' }];
  let nChamadas = 0;
  const consultaFlapa = (f) => {
    nChamadas++;
    const primeira = nChamadas <= 2; // 1ª leitura de cada um vem do índice velho
    if (f === 'gitleaks-history.yml') return primeira ? GL_STALE : GL_FRESCO;
    return primeira ? GD_STALE : GD_FRESCO;
  };
  const avFlapa = avaliarCrons(wfsCaso, consultaFlapa, NOW_CASO);
  ok(avFlapa.dead.length === 0 && avFlapa.falhando.length === 0,
    'MORDE O FALSO-ALARME: 1ª amostra velha desmentida pela 2ª → 0 mortos, 0 falhando (era 2+2)');
  ok(avFlapa.estados.every((e) => e === 'vivo') && avFlapa.reconsultas === 2,
    'e gastou exatamente 1 re-consulta por cron suspeito (parou assim que foi desmentido)');

  // E o alarme REAL segue mordendo: índice consistentemente velho = cron morto de fato.
  let nPersistente = 0;
  const avPersistente = avaliarCrons([wfsCaso[1]], () => { nPersistente++; return GD_STALE; }, NOW_CASO);
  ok(avPersistente.dead.length === 1 && avPersistente.falhando.length === 1,
    'LIBERA O ALARME REAL: todas as amostras velhas → MORTO + FALHANDO (confirmação não silencia)');
  ok(nPersistente === CONFIRMACOES && avPersistente.reconsultas === CONFIRMACOES - 1,
    `alarme real custa ${CONFIRMACOES} leituras — teto por cron doente, não por cron`);

  let nSaudavel = 0;
  avaliarCrons([wfsCaso[1]], () => { nSaudavel++; return GD_FRESCO; }, NOW_CASO);
  ok(nSaudavel === 1, 'CUSTO ZERO no caso saudável: 1 chamada por cron, como antes (10 das 11 runs)');

  let nCego = 0;
  const avCego = avaliarCrons([wfsCaso[1]], () => { nCego++; return { ok: false }; }, NOW_CASO);
  ok(nCego === CONFIRMACOES && avCego.cego.length === 1 && resumoLiveness(avCego.estados).exit === 1,
    'cegueira persistente segue ⛔ + exit 1 (a lápide 2026-07-29 continua de pé)');

  // ── HEARTBEAT DE UM CRON: o falso-positivo do canário, com os dados REAIS ──────
  // run 35611023564 (2026-09-21T14:23:13Z) leu 28/08 e acusou "MORTO há 23 dias"
  // enquanto a última run agendada de verdade era 20/09 (1 dia antes).
  const NOW_CAN = Date.parse('2026-09-21T14:23:13Z');
  const CAN_STALE = { ok: true, at: '2026-08-28T20:57:39Z', conclusion: 'success' }; // o que o CI leu
  const CAN_FRESCO = { ok: true, at: '2026-09-20T13:38:29Z', conclusion: 'success' }; // a verdade
  const LIM_CAN = 8; // o limiar do canário — política do chamador, não da cadência

  let nCan = 0;
  const hbFlapa = confirmarHeartbeat(() => (++nCan === 1 ? CAN_STALE : CAN_FRESCO), 'memory-health.yml', LIM_CAN, NOW_CAN);
  ok(hbFlapa.at === CAN_FRESCO.at && hbFlapa.leituras === 2,
    'MORDE O FALSO-POSITIVO: 1ª amostra de 23d desmentida pela 2ª → devolve 20/09 (canário fica VERDE)');

  let nCanPers = 0;
  const hbMorto = confirmarHeartbeat(() => { nCanPers++; return CAN_STALE; }, 'memory-health.yml', LIM_CAN, NOW_CAN);
  ok(hbMorto.at === CAN_STALE.at && nCanPers === CONFIRMACOES,
    'LIBERA O ALARME REAL: todas as amostras velhas → devolve a velha (cron morto de fato segue derrubando)');

  let nCanOk = 0;
  confirmarHeartbeat(() => { nCanOk++; return CAN_FRESCO; }, 'memory-health.yml', LIM_CAN, NOW_CAN);
  ok(nCanOk === 1, 'CUSTO ZERO: amostra fresca não paga re-consulta (o caso de 4388 das 4394 runs)');

  ok(confirmarHeartbeat(() => ({ ok: false }), 'memory-health.yml', LIM_CAN, NOW_CAN).ok === false,
    'CEGO: não medir devolve ok=false → o canário falha fechado, nunca lê vazio como "sem run"');

  // ── EMENDA 2026-09-30: as 3 leituras velhas e IGUAIS (amostras correlacionadas) ──
  // Dados REAIS: run 36737056880 (09-30 15:30Z) leu 2026-08-29T08:11:30Z nas 3
  // leituras; a última run agendada de verdade era de horas antes. O falso decide pela
  // STRING da consulta — se `argsConsulta` voltar a perguntar sempre igual, o assert cai.
  const NOW_0930 = Date.parse('2026-09-30T15:30:12Z');
  const MDS_STALE = { ok: true, at: '2026-08-29T08:11:30Z', conclusion: 'success' };
  const MDS_FRESCO = { ok: true, at: '2026-09-30T08:51:00Z', conclusion: 'success' };
  // Velho = a forma 0 DAQUELE arquivo. (1ª versão comparava contra a forma 0 de um
  // arquivo fixo e o assert do canário, chamado com outro arquivo, passava em vácuo —
  // pego por mutante antes do commit.)
  const porForma = (f, i = 0) => (argsConsulta(f, i).args === argsConsulta(f, 0).args ? MDS_STALE : MDS_FRESCO);

  const formas = [0, 1, 2].map((i) => argsConsulta('x.yml', i).args);
  ok(new Set(formas).size === CONFIRMACOES,
    `as ${CONFIRMACOES} leituras perguntam por ${CONFIRMACOES} FORMAS distintas (chaves diferentes p/ a mesma pergunta)`);
  ok(formas.every((a) => /event[= ]schedule/.test(a) && a.includes('x.yml'))
    && formas.slice(0, 2).every((a) => /status[= ]completed/.test(a)),
    'e todas seguem perguntando a MESMA coisa: última run AGENDADA daquele workflow (0 e 1 filtram COMPLETA na URL)');
  ok(!/status=completed/.test(formas[2]),
    'emenda 12-11: a forma 2 NÃO usa o índice `status=completed` (ele serviu retrato 4d atrasado) — filtra em JS');
  ok(interpretarRespostaApi({ ok: true, out: '{"workflow_runs":[{"created_at":"2026-12-11T10:00:00Z","status":"in_progress","conclusion":null},{"created_at":"2026-12-07T15:52:39Z","status":"completed","conclusion":"success"}]}' }).at === '2026-12-07T15:52:39Z',
    'interpretarRespostaApi: run em andamento NÃO conta — fica com a COMPLETA mais recente (o filtro saiu da URL, não da pergunta)');
  ok(interpretarRespostaApi({ ok: true, out: '{"workflow_runs":[{"created_at":"2026-12-11T10:00:00Z","status":"queued"}]}' }).at === '',
    'interpretarRespostaApi: só runs não-completas → nenhuma completa (bootstrap), não "viva"');

  const avCorr = avaliarCrons([{ file: 'mcp-drift-sentinel.yml', cron: '*/30 * * * *' }], porForma, NOW_0930);
  ok(avCorr.dead.length === 0 && avCorr.estados[0] === 'vivo' && avCorr.reconsultas === 1,
    'MORDE O FALSO-ALARME de 09-30: forma 0 SEMPRE velha (correlação total) → a 2ª forma desmente → vivo');
  ok(confirmarHeartbeat(porForma, 'memory-health.yml', LIM_CAN, NOW_0930).at === MDS_FRESCO.at,
    'e o canário single-cron recebe o MESMO conserto (fresca vem da 2ª forma)');
  const avCorrMorto = avaliarCrons([{ file: 'mcp-drift-sentinel.yml', cron: '*/30 * * * *' }], () => MDS_STALE, NOW_0930);
  ok(avCorrMorto.dead.length === 1,
    'LIBERA O ALARME REAL: velho em TODAS as formas → segue MORTO (variar a forma não silencia)');

  // Parser da forma `gh api` (resposta crua da REST): mesmo contrato do de `gh run list`.
  ok(interpretarRespostaApi({ ok: true, out: '{"total_count":2,"workflow_runs":[{"created_at":"2026-09-29T23:25:00Z","conclusion":"success"},{"created_at":"2026-09-30T08:51:00Z","conclusion":"failure"}]}' }).at === '2026-09-30T08:51:00Z',
    'interpretarRespostaApi: fica com a MAIS RECENTE da página (não confia na ordem) e leva a conclusion dela');
  ok(interpretarRespostaApi({ ok: true, out: '{"total_count":0,"workflow_runs":[]}' }).at === '',
    'interpretarRespostaApi: página vazia → perguntei e NÃO houve run (bootstrap)');
  ok(interpretarRespostaApi({ ok: true, out: '{"message":"Not Found"}' }).ok === false
    && interpretarRespostaApi({ ok: true, out: '<html>' }).ok === false
    && interpretarRespostaApi({ ok: false }).ok === false,
    'interpretarRespostaApi: erro da API / JSON quebrado / gh falhou → CEGO, nunca "sem run" (lápide 07-29)');

  let nBoot = 0;
  const hbBoot =confirmarHeartbeat(() => (++nBoot === 1 ? { ok: true, at: '' } : CAN_FRESCO), 'memory-health.yml', LIM_CAN, NOW_CAN);
  ok(hbBoot.at === CAN_FRESCO.at,
    'BOOTSTRAP paga re-consulta (divergência deliberada do laço principal: no canário ele sai VERDE)');

  // ── EIXO 4: agendador de produção ──────────────────────────────────────────
  const AG = { schema: 'agenda-vigia/v1', medido_em: '2026-12-14T10:00:00-03:00', acompanhadas: 60, nao_comecaram: [] };
  ok(avaliarAgenda(JSON.stringify(AG)).exit === 0, 'agenda: todas começaram → verde');
  const agFalta = avaliarAgenda('aviso do php\n' + JSON.stringify({ ...AG, nao_comecaram: [{ comando: 'backup:run', devido_em: '2026-12-14 01:30', motivo: 'não começou' }] }));
  ok(agFalta.exit === 1 && agFalta.linhas[0].includes('backup:run'), 'MORDE: backup que não começou é acusado pelo nome');
  ok([undefined, '', 'ssh: timeout', '{"schema":"agenda-vigia/v1"', JSON.stringify({ ...AG, acompanhadas: 0 })]
    .every((t) => avaliarAgenda(t).exit === 2), 'agenda: sem medida → NÃO MEDIDO, nunca verde');

  console.log(falhas ? `\n✗ selftest: ${falhas} falha(s)` : '\n✓ selftest: núcleo morde e libera certo');
  process.exit(falhas ? 1 : 0);
}

// ── JSON pro Daily Brief (só eixo 2 — sem rede, roda em qualquer host) ──────
if (EH_MAIN && ARGS.has('--json')) {
  console.log(JSON.stringify(checarEntrega(Date.now())));
  process.exit(0);
}

// ── só o eixo 2 (sem `gh`) ──────────────────────────────────────────────────
if (EH_MAIN && ARGS.has('--entrega')) {
  process.exit(reportarEntrega(checarEntrega(Date.now())));
}

// Importado (por um .test.mjs, por exemplo): exporta o núcleo e não roda nada.
if (!EH_MAIN) { /* no-op — ver EH_MAIN */ }
else {

const wfs = scheduledWorkflows();
if (!wfs.length) {
  console.log('cron-watchdog: nenhum workflow agendado encontrado (nada a vigiar).');
  process.exit(reportarEntrega(checarEntrega(Date.now())));
}

const nowMs = Date.now(); // liveness real (não determinístico de propósito)

const reg = lerRegistroSilencios();
if (reg.erro) { console.error(`⛔ ${reg.erro}`); process.exit(1); }
const { ativos, expirados, invalidos } = carregarSilencios(reg.doc, nowMs);
// Silêncio apontando pra workflow que não é agendado = bookkeeping podre. Não derruba
// (não é falha de cron), mas é dito: entrada que não alcança nada some do radar calada.
const orfaos = [...ativos.keys()].filter((w) => !wfs.some((x) => x.file === w));

const { dead, boot, alive, cego, estados, falhando, inconclusivos, silenciados, estadosSucesso, reconsultas } =
  avaliarCrons(wfs, lastScheduledRun, nowMs, ativos);
const r = resumoLiveness(estados);

console.log(`🩺 cron-watchdog — ${wfs.length} crons agendados · ${alive.length} vivos · ${boot.length} bootstrap · ${cego.length} ⛔ não medidos · ${dead.length} 🔴 mortos`);
// Diz o que fez: re-consulta > 0 significa que alguma amostra veio doente e foi
// confirmada (ou desmentida) por outra. Silenciar isso esconderia justo o caso de
// 2026-08-13, em que a 1ª amostra estava ~4 semanas atrasada.
if (reconsultas) console.log(`   ↻ ${reconsultas} re-consulta(s): amostra suspeita confirmada com até ${CONFIRMACOES} leituras (índice do GitHub pode servir retrato velho — ver cabeçalho).`);
for (const c of cego) console.error(`⛔ ${c}`);
for (const b of boot) console.log(`🟡 ${b}`);
for (const a of alive) console.log(`   ✓ ${a}`);
for (const d of dead) console.error(`🔴 ${d}`);
if (dead.length) {
  console.error(`\n✗ ${dead.length} cron(s) de governança MORTO(s) — o GitHub desabilitou o schedule (60d sem atividade) ou o workflow quebra na origem. Um push no repo re-ativa; confirme run agendada nova. (ADR 0317 §2 — o heartbeat que vigia os heartbeats).`);
} else if (r.cegoTotal) {
  // Um watchdog que não mediu NADA não pode sair verde — seria o "gate mudo" que parece
  // cobertura. Fora do CI (host sem `gh`), o caminho honesto é `--entrega`, que não usa rede.
  console.error(`\n⛔ cron-watchdog CEGO: nenhum dos ${wfs.length} crons pôde ser consultado — nada foi medido, então NADA pode ser afirmado sobre heartbeat. Em CI: confira 'gh' + GH_TOKEN + permissions.actions=read. Fora do CI: use --entrega (eixo 2, sem rede).`);
} else if (cego.length) {
  console.log(`✓ os ${r.medidos} cron(s) MEDIDOS estão com heartbeat < limite — ⚠️ ${cego.length} não foi(ram) medido(s) (acima): sobre esse(s) o watchdog não afirma nada.`);
} else {
  console.log(`✓ todos os ${wfs.length} crons de governança com heartbeat < limite.`);
}

// ── EIXO 3 — SUCESSO. Sempre roda, pela mesma razão do eixo 2: vivo-e-falhando é
// estado independente de morto, e o caso real (system-map, governance-drift) estava
// justamente vivo. Esconder atrás do eixo 1 faria o relatório mentir por omissão.
const rs = resumoSucesso(estadosSucesso);
console.log(`\n🎯 sucesso — ${rs.medidos} medido(s) de ${rs.total} · ${rs.ok} ok · ${rs.bootstrap} bootstrap · ${rs.cego} ⛔ não medidos · ${rs.inconclusivo} 🟠 inconclusivos · ${rs.silenciado} 🔇 silenciados · ${falhando.length} 🔴 falhando`);
for (const f of falhando) console.error(`🔴 ${f}`);
for (const i of inconclusivos) console.log(`🟠 ${i}`);
// Silenciado NUNCA some do relatório — o silêncio tira do exit, não da vista.
for (const s of silenciados) console.log(`🔇 ${s}`);
for (const x of expirados) console.error(`⌛ ${x}`);
for (const o of orfaos) console.log(`🧹 silêncio órfão: '${o}' não é um workflow agendado — entrada podre em ${REGISTRO_SILENCIOS}, remova.`);
if (invalidos.length) {
  console.error(`\n✗ ${REGISTRO_SILENCIOS} tem ${invalidos.length} entrada(s) INVÁLIDA(s) — registro malformado não vira "sem silêncio":`);
  for (const v of invalidos) console.error(`   ✗ ${v}`);
  console.error(`   Contrato: workflow + razao (≥${RAZAO_MINIMA_CHARS} chars) + expira_em (YYYY-MM-DD, ≤${JANELA_MAXIMA_DIAS}d) + declarado_por.`);
}
if (falhando.length) {
  console.error(`\n✗ ${falhando.length} cron(s) DISPARAM mas FALHAM — heartbeat fresco não é entrega. Abra o log com 'gh run list --workflow <file> --event schedule' e conserte a origem. Se o vermelho for mesmo esperado, registre em ${REGISTRO_SILENCIOS} (exige razão + validade ≤${JANELA_MAXIMA_DIAS}d + quem declarou; merge de [W] é o ato que aprova).`);
} else if (rs.silenciado) {
  console.log(`\n⚠️ nenhum cron falhando SEM registro — mas ${rs.silenciado} vermelho(s) estão SILENCIADOS (acima). Isso não é "tudo verde": é dívida com prazo. Quando o silêncio expirar, o vermelho volta sozinho.`);
} else if (rs.cego || rs.inconclusivo) {
  console.log(`✓ nenhum cron MEDIDO falhou — ⚠️ ${rs.cego} não medido(s) e ${rs.inconclusivo} inconclusivo(s) (cancelled/skipped/...): sobre esse(s) nada se afirma.`);
} else {
  console.log(`✓ a última run agendada de todos os ${rs.total} concluiu com sucesso.`);
}

// Eixo 2 sempre roda — inclusive quando o eixo 1 já achou cron morto: são falhas
// independentes (um cron pode estar vivo e não entregar, e vice-versa) e esconder
// a segunda atrás da primeira faria o relatório mentir por omissão.
const falhouEntrega = reportarEntrega(checarEntrega(nowMs));
process.exit(decidirExit(r, rs, falhouEntrega, invalidos.length > 0));

}
