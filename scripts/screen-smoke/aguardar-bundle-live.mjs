#!/usr/bin/env node
// aguardar-bundle-live.mjs — fecha o residual #7 do screen-smoke-after-merge:
// "deploy concluiu" não é o mesmo que "produção serve o código novo".
//
// O deploy publica o bundle Inertia e só então termina, mas entre o fim do job e a
// primeira resposta com o bundle novo há cache (LSCache, CDN, navegador do runner não,
// este é curl). O smoke antigo esperava com `sleep 10` cego e podia fotografar a tela
// VELHA e chamar de verde.
//
// O que este script mede: o arquivo de entrada `resources/js/app.tsx` que o PRÓPRIO
// build do deploy gerou (lido do manifest.json do artefato `vite-build`) aparece no HTML
// de /login em produção. Hash do Vite muda a cada conteúdo, então o nome do arquivo é a
// assinatura do build.
//
// O que ele NÃO mede, e fica declarado: o PHP. O bundle vivo prova que o git reset e a
// publicação dos assets aconteceram (o deploy faz os dois antes), mas não prova que o
// opcache recarregou o código PHP (§5 2026-09-18). O smoke é de render, e render sai do
// bundle; o residual de PHP segue fora do alcance deste passo.
//
// DEPLOY MAIS NOVO (2026-12-30). Produção servir OUTRO bundle tem duas leituras opostas:
// ficou para trás (cache, publicação que não pegou) ou já foi adiante (um deploy mais novo
// concluiu enquanto este run esperava runner). Medido nos runs de 28 a 30/12: o passo falhou
// 26 vezes, em 19 runs, e nas 26 o bundle no ar era o de um deploy de número maior (linha
// ESPERADO do log de cada deploy); em 25 havia um já concluído antes da primeira tentativa.
// Por isso, antes de acusar, o script pergunta ao GitHub se existe run de deploy.yml com
// número maior que o deste deploy e `success`. Pergunta na primeira resposta com outro
// bundle (sai na hora se já foi substituído) e de novo quando as tentativas acabam. Entre
// uma e outra, relê a listagem do workflow a cada tentativa com outro bundle no ar e sai
// assim que um deploy mais novo aparece concluído (ENTRE AS TENTATIVAS, abaixo). Página
// SEM bundle (503 de manutenção de outro deploy) não adianta a pergunta: deploys seguidos
// que não mexem no front têm o mesmo bundle, e o deste deploy pode voltar ao ar e ser medido.
// A pergunta vai por DUAS vias, porque a API de Actions serve retrato atrasado (§5
// 2026-08-13 e 2026-10-01): a listagem do workflow e a consulta por commit (compare +
// actions/runs?head_sha=, paginada). Retrato atrasado só erra para menos, então deploy mais
// novo visto por QUALQUER via vale. "Nenhum" só vale com as DUAS vias completas, e cada uma
// prova que está em dia mostrando o próprio deploy deste run (âncora).
// Não conferido aqui: que o bundle no ar é o do deploy mais novo. O deploy completo confere o
// dele ao publicar (scripts/deploy/smoke-bundle.mjs, ESPERADO × SERVIDO), mas o sync leve
// termina `success` sem publicar bundle, e a sonda não separa um do outro. Por isso a saída 3
// diz NÃO MEDIDO, e não "produção está à frente". Também não conferido: que o smoke do deploy
// mais novo roda. A fila do workflow (`concurrency: screen-smoke`) troca o run pendente pelo
// seguinte: de 28 a 30/12, 115 dos 184 runs foram cancelados assim, sem job nenhum. Por isso o
// resumo diz que a medição FICA PARA o smoke do deploy mais novo, e não que ele mede. Se
// produção estiver mesmo para trás, quem pode acusar é o smoke do último deploy da fila, que
// não tem sucessor e cai na saída 1. E o resumo manda conferir no run mais recente EM QUE O
// PASSO DE SMOKE EXECUTOU: o run mais recente do workflow pode ser um cancelado sem job ou um
// pulado (disparado por deploy que não concluiu), e nenhum dos dois mediu.
//
// ENTRE AS TENTATIVAS (2026-12-30). Com a pergunta só nas duas pontas, um deploy mais novo
// que estava em andamento na primeira e concluía logo depois só era visto no fim. No run
// 52823598714 (log do job e API): a primeira pergunta, às 19:39:26Z, viu o deploy seguinte em
// andamento; ele concluiu às 19:40:37Z e o passo seguiu até a tentativa 20, saindo com 3 às
// 19:44:29Z. A tentativa 6, de 19:40:46Z, já era posterior à conclusão: 3 min 42 s de espera
// sem pergunta, com o job segurando a fila do smoke.
// A leitura do meio é só a 1ª página da listagem do workflow: uma chamada por tentativa, no
// máximo tentativas - 2 por execução. Basta para ver o deploy concluir, e retrato atrasado só
// erra para menos (a sonda espera mais, nunca sai antes da hora). Ela só adianta a saída 3:
// "nenhum", "em andamento" e a acusação continuam saindo da conferência final, com as duas
// vias. Leitura do meio que falha encerra as leituras do meio e a decisão fica para o fim,
// como era antes: com a API fora do ar, a espera cresce no máximo o limite de uma chamada
// (20 s). A que responde soma à espera o tempo da própria chamada.
// Cada leitura do meio pede a listagem com um per_page diferente. Repetir a MESMA URL contra
// uma fonte que serve retrato velho é uma amostra lida N vezes: §5 2026-10-01 mediu três
// leituras seguidas pela mesma URL voltando velhas e iguais, com outras formas da mesma
// pergunta em dia. Com a forma fixa, um retrato preso deixaria a releitura sem efeito.
// A regra da saída é a mesma da primeira pergunta: outro bundle no ar E deploy mais novo
// concluído com sucesso. O que muda é só quando ela é conferida.
//
// Saídas: 0 = bundle do deploy está no ar · 1 = esgotou as tentativas servindo outro bundle
// E nenhum deploy mais novo concluiu com sucesso ("bundle antigo") · 2 = não consegui medir
// (manifest ausente/ilegível, produção sem resposta, consulta de deploys falhou ou incompleta,
// deploy mais novo ainda em andamento) · 3 = substituído por deploy mais novo: NÃO MEDIDO,
// sem acusação. O workflow não reprova o passo no 3, mas também não roda o smoke.
// 2 e 3 são separados do 1 de propósito: "não medi" não vira acusação nem verde. O 1 só sai
// com a conferência feita; sem --deploy-run-number/--deploy-sha, outro bundle no ar sai 2.
// O próprio script emite a anotação (::warning::/::error::) e o bloco do resumo do job.
//
// Uso:  node aguardar-bundle-live.mjs --manifest-dir <dir> [--url URL] [--tentativas N] [--intervalo S]
//                                     [--deploy-run-number N --deploy-sha SHA]
//       node aguardar-bundle-live.mjs --selftest
// Ambiente (o runner já define): GITHUB_REPOSITORY, GITHUB_API_URL, GITHUB_STEP_SUMMARY;
// GH_TOKEN ou GITHUB_TOKEN para a API; SMOKE_BASE_URL troca o host de produção.

import { appendFileSync, readFileSync, readdirSync, statSync } from 'node:fs';
import { join } from 'node:path';

const ENTRADA = 'resources/js/app.tsx';
const WORKFLOW_DEPLOY = 'deploy.yml';
const BRANCH = 'main';
// Página das consultas ao GitHub. Com 30, o run de deploy ficou fora da 1ª página num commit
// com 34 runs (medido 2026-12-30), então a consulta por commit pagina até o total_count.
const POR_PAGINA = 50;
const MAX_PAGINAS = 10;
// Formas da releitura entre as tentativas: cada uma pede a listagem com um per_page diferente
// (49, 48, ... 30), nunca o 50 da pergunta completa. Ver ENTRE AS TENTATIVAS no cabeçalho.
const FORMAS_DE_RELEITURA = 20;

/** Acha manifest.json (ou .vite/manifest.json) em qualquer profundidade sob `dir`. */
export function acharManifest(dir) {
  const pilha = [dir];
  while (pilha.length) {
    const atual = pilha.pop();
    let nomes;
    try { nomes = readdirSync(atual); } catch { continue; }
    for (const nome of nomes) {
      const p = join(atual, nome);
      let st;
      try { st = statSync(p); } catch { continue; }
      if (st.isDirectory()) { if (nome !== 'assets') pilha.push(p); }
      else if (nome === 'manifest.json') return p;
    }
  }
  return null;
}

/** Nome do arquivo de entrada (`assets/app-<hash>.js`) a partir do JSON do manifest. */
export function arquivoDeEntrada(manifest) {
  const e = manifest && manifest[ENTRADA];
  return e && typeof e.file === 'string' && e.file ? e.file : null;
}

/** Referências `build-inertia/assets/app-*.js` presentes no HTML. */
export function entradasNoHtml(html) {
  return [...new Set(String(html).match(/build-inertia\/assets\/app-[A-Za-z0-9_-]+\.js/g) || [])];
}

/** O HTML serve este build? `file` vem do manifest (`assets/app-X.js`). */
export function htmlServe(html, file) {
  return entradasNoHtml(html).some((r) => r.endsWith('/' + file));
}

/** É um run do workflow de deploy? A consulta por commit devolve os de todos os workflows. */
export function ehRunDeDeploy(run) {
  return !!run && String(run.path || '').split('@')[0].split('/').pop() === WORKFLOW_DEPLOY;
}

/**
 * Entre os runs lidos, o que há de deploy MAIS NOVO que o de número `numero`.
 * O mesmo run pode chegar por duas vias em estados diferentes: vale o mais adiantado.
 */
export function classificarMaisNovos(runs, numero) {
  const porId = new Map();
  for (const r of runs) {
    if (!ehRunDeDeploy(r) || !(Number(r.run_number) > numero)) continue;
    const antes = porId.get(r.id);
    if (!antes || (antes.status !== 'completed' && r.status === 'completed')) porId.set(r.id, r);
  }
  const novos = [...porId.values()].sort((a, b) => b.run_number - a.run_number);
  return {
    sucesso: novos.find((r) => r.status === 'completed' && r.conclusion === 'success') || null,
    andamento: novos.filter((r) => r.status !== 'completed'),
    semSucesso: novos.filter((r) => r.status === 'completed' && r.conclusion !== 'success'),
  };
}

/** Via 1: a listagem do workflow, do mais novo para trás, até passar pelo deploy #numero. */
async function viaListagem({ getJson, repo, numero }, paginas = MAX_PAGINAS, porPagina = POR_PAGINA) {
  const runs = [];
  for (let p = 1; p <= paginas; p++) {
    const j = await getJson(`/repos/${repo}/actions/workflows/${WORKFLOW_DEPLOY}/runs?per_page=${porPagina}&page=${p}`);
    if (!j || !Array.isArray(j.workflow_runs)) throw new Error('resposta sem workflow_runs');
    runs.push(...j.workflow_runs);
    if (classificarMaisNovos(runs, numero).sucesso) break;
    if (j.workflow_runs.length < porPagina || j.workflow_runs.some((r) => Number(r.run_number) <= numero)) break;
  }
  // Âncora: leitura que não mostra o próprio deploy #numero está atrasada ou cortada.
  const ancora = runs.some((r) => Number(r.run_number) === numero);
  return { runs, falta: ancora ? '' : `não mostrou o próprio deploy #${numero}` };
}

/** Todos os runs de um commit, de todos os workflows. Pagina até o total_count. */
async function runsDoCommit({ getJson, repo }, sha) {
  const runs = [];
  for (let p = 1; p <= MAX_PAGINAS; p++) {
    const j = await getJson(`/repos/${repo}/actions/runs?head_sha=${sha}&per_page=${POR_PAGINA}&page=${p}`);
    if (!j || !Array.isArray(j.workflow_runs)) throw new Error(`resposta sem workflow_runs no commit ${sha.slice(0, 8)}`);
    runs.push(...j.workflow_runs);
    if (!j.workflow_runs.length || runs.length >= Number(j.total_count)) return runs;
  }
  throw new Error(`paginação do commit ${sha.slice(0, 8)} não terminou em ${MAX_PAGINAS} páginas`);
}

/** Via 2: os commits do branch depois do commit deste deploy, do mais novo para trás. */
async function viaCommits(ctx) {
  const { getJson, repo, numero, sha } = ctx;
  const cmp = await getJson(`/repos/${repo}/compare/${sha}...${BRANCH}?per_page=100`);
  if (!cmp || !Array.isArray(cmp.commits)) throw new Error('compare sem a lista de commits');
  const total = Number(cmp.total_commits ?? cmp.ahead_by ?? cmp.commits.length);
  const runs = [];
  // O commit do próprio deploy vai por último: é a âncora, e pega redeploy manual dele.
  for (const s of [...cmp.commits.map((c) => c.sha).reverse(), sha]) {
    runs.push(...await runsDoCommit(ctx, s));
    if (classificarMaisNovos(runs, numero).sucesso) return { runs, falta: '' };
  }
  if (total > cmp.commits.length) return { runs, falta: `${total} commits depois deste deploy, só ${cmp.commits.length} lidos` };
  const ancora = runs.some((r) => ehRunDeDeploy(r) && Number(r.run_number) === numero);
  return { runs, falta: ancora ? '' : `não mostrou o próprio deploy #${numero}` };
}

/**
 * Existe deploy mais novo que o #numero concluído com sucesso?
 * estado: 'substituido' (visto por qualquer via) · 'em-andamento' · 'nenhum' (só com as duas
 * vias completas) · 'nao-medido' (alguma via falhou ou veio incompleta, e nenhuma achou).
 */
export async function procurarDeployMaisNovo(ctx) {
  const lidos = [];
  const faltas = [];
  for (const [nome, via] of [['listagem do workflow', viaListagem], ['consulta por commit', viaCommits]]) {
    try {
      const r = await via(ctx);
      lidos.push(...r.runs);
      if (r.falta) faltas.push(`${nome}: ${r.falta}`);
    } catch (e) {
      faltas.push(`${nome}: ${e.message}`);
    }
    // Deploy mais novo visto por uma via já basta: a outra só é lida no estado que alarma.
    const { sucesso } = classificarMaisNovos(lidos, ctx.numero);
    if (sucesso) return { estado: 'substituido', run: sucesso, via: nome };
  }
  const c = classificarMaisNovos(lidos, ctx.numero);
  if (c.andamento.length) return { estado: 'em-andamento', runs: c.andamento };
  if (faltas.length) return { estado: 'nao-medido', motivo: faltas.join(' · ') };
  return { estado: 'nenhum', semSucesso: c.semSucesso };
}

/**
 * Leitura entre as tentativas: só a 1ª página da listagem do workflow, UMA chamada. Serve
 * para ver um deploy mais novo concluir sem esperar o fim das tentativas. Não decide "nenhum"
 * nem "em andamento" e não exige a âncora: isso segue pedindo as duas vias completas
 * (procurarDeployMaisNovo). Um deploy mais novo concluído com sucesso é achado, não ausência,
 * então vale mesmo com a página cortada.
 * `vez` (0, 1, 2...) escolhe a forma da URL: a mesma pergunta com outro per_page, para que as
 * releituras possam discordar entre si e da pergunta completa (§5 2026-10-01).
 * estado: 'substituido' · 'em-andamento' · 'sem-novidade' · 'nao-medido' (a leitura falhou).
 */
export async function espiarDeployMaisNovo(ctx, vez = 0) {
  const porPagina = POR_PAGINA - 1 - (vez % FORMAS_DE_RELEITURA);
  let runs;
  try { ({ runs } = await viaListagem(ctx, 1, porPagina)); } catch (e) { return { estado: 'nao-medido', motivo: `listagem do workflow: ${e.message}` }; }
  const c = classificarMaisNovos(runs, ctx.numero);
  if (c.sucesso) return { estado: 'substituido', run: c.sucesso, via: 'listagem do workflow' };
  return c.andamento.length ? { estado: 'em-andamento', runs: c.andamento } : { estado: 'sem-novidade' };
}

function getJsonHttp(api, token) {
  return async (caminho) => {
    const r = await fetch(api + caminho, {
      headers: { accept: 'application/vnd.github+json', 'user-agent': 'aguardar-bundle-live', ...(token ? { authorization: `Bearer ${token}` } : {}) },
      signal: AbortSignal.timeout(20000),
    });
    if (!r.ok) throw new Error(`HTTP ${r.status}`);
    return r.json();
  };
}

/** Anotação do GitHub Actions: tem de abrir a linha e caber em uma só. */
function anotar(tipo, titulo, msg) {
  console.log(`::${tipo} title=${titulo}::${String(msg).replace(/%/g, '%25').replace(/\r?\n/g, ' ')}`);
}

function resumo(linhas) {
  const alvo = process.env.GITHUB_STEP_SUMMARY;
  if (!alvo) return;
  try { appendFileSync(alvo, linhas.join('\n') + '\n'); } catch (e) { console.log(`(resumo do job não gravado: ${e.message})`); }
}

const cod = (s) => '`' + s + '`';
const rotulo = (run) => `#${run.run_number} (${String(run.head_sha).slice(0, 8)})`;

function naoMedido(msg) {
  anotar('error', 'NÃO MEDIDO', `${msg}. Isto não é verde nem regressão.`);
  resumo(['### ⚠️ Smoke NÃO MEDIDO', '', `**Isto não é verde nem regressão.** ${msg[0].toUpperCase()}${msg.slice(1)}.`, '']);
  return 2;
}

function substituido({ d, conf, file, servido, quando }) {
  anotar('warning', 'Smoke NÃO MEDIDO — substituído por deploy mais novo',
    `o deploy ${rotulo(d.run)} concluiu com sucesso depois do #${conf.numero}; produção serve ${servido}, não ${file}. O smoke deste deploy não roda. Isto não é verde nem regressão.`);
  resumo([
    '### ⚠️ Smoke NÃO MEDIDO: deploy substituído por um mais novo',
    '',
    '**Isto não é verde.** Nenhuma tela foi medida. Também não é acusação de regressão: produção não serve o bundle deste deploy e um deploy mais novo concluiu com sucesso depois deste. A medição de produção fica para o smoke do deploy mais novo.',
    '',
    `- Deploy deste run: #${conf.numero} (${cod(conf.sha.slice(0, 8))}), bundle ${cod(file)}`,
    `- Produção serve: ${cod(servido)}`,
    `- Deploy mais novo concluído com sucesso: ${d.run.html_url ? `[${rotulo(d.run)}](${d.run.html_url})` : rotulo(d.run)}, visto pela ${d.via} (${quando})`,
    '- Não conferido aqui: se o bundle no ar é o desse deploy mais novo, se ele publicou bundle (o deploy leve conclui com sucesso sem publicar), nem se o smoke do deploy mais novo rodou (a fila do workflow troca o run pendente pelo seguinte). Confira no run mais recente deste workflow em que o passo de smoke executou: run cancelado ou pulado não mediu.',
    '',
  ]);
  return 3;
}

function bundleAntigo({ d, conf, file, servido, tentativas }) {
  const outros = d.semSucesso.length ? ` (mais novos sem sucesso: ${d.semSucesso.map((r) => `#${r.run_number} ${r.conclusion}`).join(', ')})` : '';
  const msg = `após ${tentativas} tentativas produção serve ${servido}, não ${file}, e nenhum deploy mais novo que o #${conf.numero} concluiu com sucesso${outros}`;
  anotar('error', 'Bundle antigo em produção', `${msg}. O smoke fotografaria outra versão da tela, então não roda.`);
  resumo(['### ❌ Bundle antigo em produção', '', `${msg[0].toUpperCase()}${msg.slice(1)}.`, '']);
  return 1;
}

function args(argv) {
  const o = { url: `${process.env.SMOKE_BASE_URL || 'https://oimpresso.com'}/login`, tentativas: 20, intervalo: 15 };
  for (let i = 0; i < argv.length; i++) {
    const a = argv[i];
    if (a === '--manifest-dir') o.dir = argv[++i];
    else if (a === '--url') o.url = argv[++i];
    else if (a === '--tentativas') o.tentativas = Number(argv[++i]);
    else if (a === '--intervalo') o.intervalo = Number(argv[++i]);
    else if (a === '--deploy-run-number') o.deployRunNumber = Number(argv[++i]);
    else if (a === '--deploy-sha') o.deploySha = String(argv[++i] || '');
    else if (a === '--selftest') o.selftest = true;
  }
  return o;
}

/** Contexto da consulta de deploys, ou null quando falta dado para perguntar. */
function conferencia(o) {
  const e = process.env;
  const repo = e.GITHUB_REPOSITORY || '';
  if (!(Number.isInteger(o.deployRunNumber) && o.deployRunNumber > 0)) return null;
  if (!/^[0-9a-f]{7,40}$/i.test(o.deploySha || '') || !/^[\w.-]+\/[\w.-]+$/.test(repo)) return null;
  return { getJson: getJsonHttp(e.GITHUB_API_URL || 'https://api.github.com', e.GH_TOKEN || e.GITHUB_TOKEN), repo, numero: o.deployRunNumber, sha: o.deploySha };
}

async function main() {
  const o = args(process.argv.slice(2));
  if (o.selftest) return selftest();
  if (!o.dir) { console.error('uso: --manifest-dir <dir>'); return 2; }

  const mp = acharManifest(o.dir);
  if (!mp) return naoMedido(`nenhum manifest.json sob ${o.dir} (artefato vite-build ausente?)`);
  let file;
  try { file = arquivoDeEntrada(JSON.parse(readFileSync(mp, 'utf8'))); } catch (e) {
    return naoMedido(`manifest ilegível (${mp}): ${e.message}`);
  }
  if (!file) return naoMedido(`manifest sem a entrada ${ENTRADA} (${mp})`);
  console.log(`build do deploy: ${file} (de ${mp})`);
  const conf = conferencia(o);
  console.log(conf
    ? `deploy deste run: #${conf.numero} (${conf.sha.slice(0, 8)}); conferência de deploy mais novo ligada.`
    : 'conferência de deploy mais novo DESLIGADA (falta --deploy-run-number, --deploy-sha ou GITHUB_REPOSITORY): outro bundle no ar sai como NÃO MEDIDO.');

  let respondeu = false;
  let servido = '';
  let perguntou = false;
  let relendo = true;
  let releituras = 0;
  let emAndamento = '';
  for (let i = 1; i <= o.tentativas; i++) {
    const u = `${o.url}${o.url.includes('?') ? '&' : '?'}_smoke_live=${Date.now()}`;
    let outro = false;
    try {
      const r = await fetch(u, { headers: { 'cache-control': 'no-cache', pragma: 'no-cache' } });
      const html = await r.text();
      respondeu = true;
      if (htmlServe(html, file)) { console.log(`tentativa ${i}: produção serve ${file} — código do deploy no ar.`); return 0; }
      const vistos = entradasNoHtml(html);
      servido = vistos.join(', ') || '(nenhuma entrada app-*.js)';
      outro = vistos.length > 0;
      console.log(`tentativa ${i}: HTTP ${r.status}, produção serve ${servido}`);
    } catch (e) {
      console.log(`tentativa ${i}: sem resposta (${e.message})`);
    }
    // Outro bundle no ar: este deploy já foi substituído? A primeira pergunta é a completa e
    // sai na hora se já foi. Nas tentativas seguintes a sonda relê só a listagem, para sair
    // assim que um deploy mais novo concluir. Na última não relê: a conferência final,
    // completa, vem logo depois do laço.
    if (outro && conf && (!perguntou || (relendo && i < o.tentativas))) {
      const d = perguntou ? await espiarDeployMaisNovo(conf, releituras++) : await procurarDeployMaisNovo(conf);
      if (d.estado === 'substituido') return substituido({ d, conf, file, servido, quando: `tentativa ${i}` });
      const andando = d.estado === 'em-andamento' ? d.runs.map(rotulo).join(', ') : '';
      if (!perguntou) {
        const visto = d.estado === 'nenhum' ? 'nenhum concluído com sucesso'
          : andando ? `${andando} em andamento`
            : `não consegui consultar (${d.motivo})`;
        console.log(`deploy mais novo: ${visto}. Sigo esperando o bundle deste deploy.`);
      } else if (d.estado === 'nao-medido') {
        relendo = false;
        console.log(`deploy mais novo: a releitura falhou (${d.motivo}). Não releio mais: a conferência do fim das tentativas decide.`);
      } else if (andando !== emAndamento) {
        console.log(`deploy mais novo: ${andando ? `${andando} em andamento` : 'nenhum em andamento na listagem'}. Sigo esperando o bundle deste deploy.`);
      }
      if (d.estado !== 'nao-medido') emAndamento = andando;
      perguntou = true;
    }
    if (i < o.tentativas) await new Promise((r) => setTimeout(r, o.intervalo * 1000));
  }
  if (!respondeu) return naoMedido('produção não respondeu em nenhuma tentativa');
  const outroNoAr = `após ${o.tentativas} tentativas produção serve ${servido}, não ${file}`;
  if (!conf) return naoMedido(`${outroNoAr}, e sem --deploy-run-number/--deploy-sha não dá para saber se um deploy mais novo substituiu este`);
  const d = await procurarDeployMaisNovo(conf);
  if (d.estado === 'substituido') return substituido({ d, conf, file, servido, quando: `fim das ${o.tentativas} tentativas` });
  if (d.estado === 'nenhum') return bundleAntigo({ d, conf, file, servido, tentativas: o.tentativas });
  if (d.estado === 'em-andamento') return naoMedido(`${outroNoAr}, e há deploy mais novo ainda em andamento (${d.runs.map(rotulo).join(', ')}): não dá para dizer de quem é o bundle no ar`);
  return naoMedido(`${outroNoAr}, e não consegui saber se há deploy mais novo (${d.motivo})`);
}

async function selftest() {
  let falhas = 0;
  const ok = (cond, nome) => { if (!cond) { falhas++; console.error(`FALHOU: ${nome}`); } else console.log(`ok: ${nome}`); };
  const m = { 'resources/js/app.tsx': { file: 'assets/app-Cbnnt7cw.js', isEntry: true }, 'resources/css/inertia.css': { file: 'assets/inertia-X.css' } };
  ok(arquivoDeEntrada(m) === 'assets/app-Cbnnt7cw.js', 'lê a entrada app.tsx do manifest');
  ok(arquivoDeEntrada({}) === null, 'manifest sem a entrada devolve null (vira NÃO MEDIDO, não verde)');
  const html = '<script type="module" src="https://oimpresso.com/build-inertia/assets/app-Cbnnt7cw.js"></script>';
  ok(htmlServe(html, 'assets/app-Cbnnt7cw.js'), 'HTML com o hash do deploy = no ar');
  // Controle: bundle anterior no HTML não pode passar por prefixo nem por outro hash.
  ok(!htmlServe(html, 'assets/app-OUTRO123.js'), 'HTML com outro hash = ainda não está no ar');
  ok(!htmlServe(html.replace('app-Cbnnt7cw', 'app-Cbnnt7cwXX'), 'assets/app-Cbnnt7cw.js'), 'hash que só começa igual não conta');
  ok(!htmlServe('<html>manutenção</html>', 'assets/app-Cbnnt7cw.js'), 'HTML sem entrada nenhuma não conta');

  // Deploy mais novo. API de mentira: `rotas` casa o caminho pedido e devolve o JSON.
  const run = (n, extra = {}) => ({ id: n, run_number: n, path: '.github/workflows/deploy.yml', status: 'completed', conclusion: 'success', head_sha: `c${n}`, ...extra });
  const api = (rotas) => {
    const pedidos = [];
    const getJson = async (c) => { pedidos.push(c); for (const [re, f] of rotas) if (re.test(c)) return f(c); throw new Error('HTTP 404'); };
    return { pedidos, ctx: { getJson, repo: 'dono/repo', numero: 10, sha: 'c10' } };
  };
  const lista = (runs) => [/workflows\/deploy\.yml\/runs/, () => ({ workflow_runs: runs })];
  const compare = (shas) => [/\/compare\//, () => ({ total_commits: shas.length, commits: shas.map((sha) => ({ sha })) })];
  const porCommit = (mapa) => [/actions\/runs\?head_sha=/, (c) => { const r = mapa[c.match(/head_sha=(\w+)/)[1]] || []; return { total_count: r.length, workflow_runs: r }; }];

  ok(classificarMaisNovos([run(11)], 10).sucesso?.run_number === 11, 'deploy de número maior e success = mais novo');
  ok(classificarMaisNovos([run(10), run(9)], 10).sucesso === null, 'o próprio deploy e os anteriores não contam');
  ok(classificarMaisNovos([run(11, { path: '.github/workflows/ci.yml' })], 10).sucesso === null, 'run de outro workflow não conta');
  ok(classificarMaisNovos([run(11, { status: 'in_progress', conclusion: null }), run(11)], 10).sucesso !== null, 'mesmo run em dois estados: vale o concluído');

  let a = api([lista([run(11), run(10)])]);
  let d = await procurarDeployMaisNovo(a.ctx);
  ok(d.estado === 'substituido' && a.pedidos.length === 1, 'listagem mostra deploy mais novo: substituído, sem segunda via');
  a = api([lista([run(10)]), compare(['c11']), porCommit({ c11: [run(11)], c10: [run(10)] })]);
  d = await procurarDeployMaisNovo(a.ctx);
  ok(d.estado === 'substituido' && d.via === 'consulta por commit', 'listagem atrasada, consulta por commit acha: substituído');
  a = api([lista([run(10)]), compare(['c11']), porCommit({ c11: [run(11, { conclusion: 'failure' })], c10: [run(10)] })]);
  ok((await procurarDeployMaisNovo(a.ctx)).estado === 'nenhum', 'as duas vias completas e nenhum success: nenhum');
  // Controles: "nenhum" não pode sair de leitura atrasada nem de via que falhou.
  a = api([lista([run(9)]), compare([]), porCommit({ c10: [run(10)] })]);
  ok((await procurarDeployMaisNovo(a.ctx)).estado === 'nao-medido', 'listagem sem o próprio deploy (retrato atrasado): não medido');
  a = api([lista([run(10)])]);
  ok((await procurarDeployMaisNovo(a.ctx)).estado === 'nao-medido', 'consulta por commit fora do ar: não medido');
  // A consulta por commit também tem âncora e também pode vir cortada: nos dois casos a
  // listagem está em dia e não mostra deploy mais novo, e mesmo assim "nenhum" não pode sair.
  a = api([lista([run(10)]), compare([]), porCommit({ c10: [] })]);
  d = await procurarDeployMaisNovo(a.ctx);
  ok(d.estado === 'nao-medido' && /consulta por commit: não mostrou o próprio deploy/.test(d.motivo || ''), 'consulta por commit sem o próprio deploy (retrato atrasado): não medido');
  a = api([lista([run(10)]), [/\/compare\//, () => ({ total_commits: 300, commits: [{ sha: 'c11' }] })], porCommit({ c11: [], c10: [run(10)] })]);
  d = await procurarDeployMaisNovo(a.ctx);
  ok(d.estado === 'nao-medido' && /300 commits depois deste deploy/.test(d.motivo || ''), 'compare cortado (300 commits, 1 lido): não medido');

  // Leitura entre as tentativas: só a listagem, e só adianta o "substituído".
  const andando = { status: 'in_progress', conclusion: null };
  a = api([lista([run(11, andando), run(10)])]);
  d = await espiarDeployMaisNovo(a.ctx);
  ok(d.estado === 'em-andamento' && a.pedidos.length === 1, 'releitura: deploy mais novo em andamento, com uma chamada só');
  a = api([lista([run(11), run(10)])]);
  ok((await espiarDeployMaisNovo(a.ctx)).estado === 'substituido', 'releitura: deploy mais novo concluído com sucesso = substituído');
  a = api([lista([run(11, { conclusion: 'cancelled' }), run(10)])]);
  ok((await espiarDeployMaisNovo(a.ctx)).estado === 'sem-novidade', 'releitura: o mais novo terminou sem sucesso = sem novidade (não decide "nenhum")');
  a = api([]);
  d = await espiarDeployMaisNovo(a.ctx);
  ok(d.estado === 'nao-medido' && /listagem do workflow/.test(d.motivo || ''), 'releitura: listagem fora do ar = não medido, sem exceção');
  // Página cheia de deploys mais novos e nenhum concluído: a via completa segue para a
  // página seguinte atrás do próprio deploy; a releitura fica na primeira.
  a = api([lista(Array.from({ length: POR_PAGINA }, (_, i) => run(10 + POR_PAGINA - i, andando)))]);
  d = await espiarDeployMaisNovo(a.ctx);
  ok(d.estado === 'em-andamento' && a.pedidos.length === 1, 'releitura: página cheia sem o próprio deploy = uma chamada, não pagina');
  // Cada releitura muda a forma da URL, e nenhuma usa a da pergunta completa (§5 2026-10-01).
  const formas = [];
  for (const vez of [0, 1, 2, FORMAS_DE_RELEITURA]) {
    a = api([lista([run(10)])]);
    await espiarDeployMaisNovo(a.ctx, vez);
    formas.push(Number((a.pedidos[0].match(/per_page=(\d+)/) || [])[1]));
  }
  ok(formas[0] === POR_PAGINA - 1 && new Set(formas.slice(0, 3)).size === 3 && formas[3] === formas[0] && !formas.includes(POR_PAGINA),
    `releitura: cada vez pede a listagem com outro per_page, nunca o da pergunta completa (${formas.join(', ')})`);
  return falhas ? 1 : 0;
}

// exitCode, não process.exit(): no Windows, sair à força com o socket keep-alive do fetch
// ainda fechando aborta o node (assert do libuv, rc 127) — medido no teste local deste script.
main().then((c) => { process.exitCode = c; }, (e) => { console.error(e.stack || e); process.exitCode = naoMedido(`erro inesperado na sonda de bundle: ${e.message || e}`); });
