#!/usr/bin/env node
/**
 * aguardar-bundle-live.test — bite-test da sonda de bundle e do passo do workflow que a chama.
 *
 * O QUE DEFENDE (medido em 2026-12-30, nos logs do Actions):
 *  1. Produção servindo OUTRO bundle porque um deploy mais novo já concluiu não é "bundle
 *     antigo". Nos runs de 28 a 30/12 o passo falhou 26 vezes e nas 26 era esse o caso.
 *  2. `run:` sem `shell:` roda em `bash -e`. O passo fazia `node ...; RC=$?; case "$RC"`: com
 *     o node saindo com erro o bash abortava antes do `case`, e a anotação "Bundle antigo em
 *     produção" nunca foi emitida (0 em 26 logs). Só acrescentar um ramo ao `case` seria
 *     conserto inerte, então a camada B roda o passo como o runner roda.
 *  3. Deploy mais novo que estava em andamento na primeira pergunta e conclui durante a espera
 *     é visto na tentativa seguinte à conclusão, e não só no fim. No run 52823598714 ele
 *     concluiu 1 min 11 s depois da primeira pergunta e a sonda seguiu até a tentativa 20: o
 *     job levou 5 min 29 s, segurando a fila do smoke. O outro sentido também é caso: reler
 *     não pode tirar o vermelho de "bundle antigo" nem dar por concluído o que está em
 *     andamento.
 *
 * DUAS CAMADAS, as duas pela porta de fora, contra um servidor HTTP local que faz de produção
 * (/login) e de API do GitHub (listagem do workflow, compare, runs por commit):
 *  A. o CLI de verdade (`node aguardar-bundle-live.mjs ...`);
 *  B. o `run:` do passo "Aguardar produção servir o build deste deploy", extraído do YAML dos
 *     DOIS jobs e executado com `bash -e <arquivo>`. Só o intervalo entre tentativas é trocado.
 * Sem js-yaml: a lane governance-script-tests não instala dependência (parsing por indentação).
 *
 * NUNCA SAI DA MÁQUINA. Em 2026-12-30 rodei este teste contra a sonda anterior ao conserto (URL
 * de produção fixa no código) e ela leu https://oimpresso.com/login em vez do servidor local.
 * Três defesas, da mais forte para a mais fraca:
 *  1. guarda de rede: todo processo filho carrega um módulo (NODE_OPTIONS --import) que troca o
 *     fetch por um que só deixa passar pedido a 127.0.0.1 ou localhost. Ela decide pela URL que
 *     o fetch de verdade pediria (texto, objeto URL, Request ou outro objeto) e confere cada
 *     redirect antes de seguir. O resto é recusado e registrado. Pedidos de controle provam
 *     cada um desses caminhos, e o teste falha no fim se algum outro pedido tentou sair;
 *  2. a camada A passa --url; a B depende de SMOKE_BASE_URL, porque o passo não passa --url, e
 *     por isso não executa contra uma sonda cujo fonte não lê a variável;
 *  3. depois da primeira execução do passo, o servidor local tem de ter recebido pedido.
 * O QUE A GUARDA NÃO VÊ (medido em 2026-12-30 no Node 22, com um servidor "de fora" em
 * 127.0.0.2): pedido que não passa por fetch (node:http, WebSocket global), worker criado com
 * `eval: true` e processo neto que limpa NODE_OPTIONS. Worker de arquivo e processo neto com o
 * env herdado carregam a guarda. A defesa 3 não cobre o que a guarda não vê: ela prova que o
 * servidor local foi consultado, não que ninguém mais foi.
 *
 * Uso: node scripts/screen-smoke/aguardar-bundle-live.test.mjs
 */

import { spawn } from 'node:child_process';
import { copyFileSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const SONDA = join(ROOT, 'scripts', 'screen-smoke', 'aguardar-bundle-live.mjs');
const WF = join(ROOT, '.github', 'workflows', 'screen-smoke-after-merge.yml');
const PASSO = 'Aguardar produção servir o build deste deploy';
const COND = "steps.bundle.outputs.medir == 'true'";

const REPO = 'dono/repo';
const N = 100; // número do deploy que disparou o smoke
const SHA = 'a'.repeat(40); // commit desse deploy
const C1 = 'c'.repeat(40); // commit mais novo no main
const MEU = 'assets/app-MEU00000.js'; // bundle do deploy deste run
const OUTRO = 'assets/app-OUTRO000.js';

let falhas = 0;
const ok = (cond, msg) => {
  console.log(`${cond ? '  ok  ' : '  FALHA'} ${msg}`);
  if (!cond) falhas++;
};
const abre = (texto, prefixo) => texto.split(/\r?\n/).some((l) => l.startsWith(prefixo));

const run = (numero, sha, extra = {}) => ({
  id: 9000 + numero, run_number: numero, head_sha: sha, path: '.github/workflows/deploy.yml',
  status: 'completed', conclusion: 'success', html_url: `https://example.test/runs/${9000 + numero}`, ...extra,
});

/**
 * Um cenário = o que "produção" serve a cada pedido e o que a "API" sabe.
 *   servido(n)  bundle no n-ésimo pedido a /login; null = página de manutenção (503, sem bundle)
 *   novos       runs de deploy além do #N e do #N-1 (lista, ou função dos pedidos já feitos)
 *   commits     commits do main depois do deploy deste run (antigo → novo)
 *   listagem    'em-dia' · 'sem-os-novos' (retrato de antes deles) · 'antiga' (de antes do #N)
 *   api         'ok' · 'fora' (500 em toda chamada), ou função dos pedidos já feitos
 *   velha       { porPagina, novos }: a listagem pedida com esse per_page devolve sempre esse
 *               retrato, e as outras formas seguem em dia (§5 2026-10-01)
 *   ruido       runs de OUTRO workflow por commit, na frente do de deploy, com número maior
 *   porCommit   'em-dia' · 'sem-o-proprio' (os runs do commit ainda não mostram o deploy #N)
 *   totalCommits  quantos commits o compare DIZ haver depois do deploy (padrão: os que lista)
 */
const cenario = (over = {}) => ({
  servido: () => OUTRO, novos: [], commits: [], listagem: 'em-dia', api: 'ok', ruido: 0,
  porCommit: 'em-dia', totalCommits: null, velha: null, pedidos: { login: 0, api: [] }, ...over,
});
let c = cenario();

const servidor = createServer((req, res) => {
  const u = new URL(req.url, 'http://local');
  const q = u.searchParams;
  const envia = (status, corpo, tipo = 'application/json') => {
    res.writeHead(status, { 'content-type': tipo, connection: 'close' });
    res.end(typeof corpo === 'string' ? corpo : JSON.stringify(corpo));
  };
  const pagina = (itens) => {
    const pp = Number(q.get('per_page') || 30);
    const p = Number(q.get('page') || 1);
    return itens.slice((p - 1) * pp, p * pp);
  };
  // Só para os pedidos de controle da guarda de rede: não contam como pedido do cenário.
  if (u.pathname === '/guarda/ok') return envia(200, 'local', 'text/plain');
  if (u.pathname === '/guarda/redirect') {
    res.writeHead(302, { location: 'https://redirect.invalid/x', connection: 'close' });
    return res.end();
  }
  if (u.pathname === '/login') {
    c.pedidos.login++;
    const bundle = c.servido(c.pedidos.login);
    if (!bundle) return envia(503, '<html><body>Atualizando o sistema</body></html>', 'text/html');
    return envia(200, `<script type="module" src="/build-inertia/${bundle}"></script>`, 'text/html');
  }
  c.pedidos.api.push(u.pathname + u.search);
  if ((typeof c.api === 'function' ? c.api(c.pedidos) : c.api) === 'fora') return envia(500, { message: 'erro' });
  const novos = typeof c.novos === 'function' ? c.novos(c.pedidos) : c.novos;
  const deploys = [...novos, run(N, SHA), run(N - 1, 'b'.repeat(40))].sort((a, b) => b.run_number - a.run_number);
  const base = `/api/repos/${REPO}`;
  if (u.pathname === `${base}/actions/workflows/deploy.yml/runs`) {
    const teto = c.listagem === 'antiga' ? N - 1 : c.listagem === 'sem-os-novos' ? N : Infinity;
    const presa = c.velha && Number(q.get('per_page')) === c.velha.porPagina;
    const lidos = presa ? [...c.velha.novos, run(N, SHA), run(N - 1, 'b'.repeat(40))].sort((a, b) => b.run_number - a.run_number) : deploys;
    const vis = lidos.filter((r) => r.run_number <= teto);
    return envia(200, { total_count: vis.length, workflow_runs: pagina(vis) });
  }
  if (u.pathname.startsWith(`${base}/compare/`)) {
    const total = c.totalCommits ?? c.commits.length;
    return envia(200, { status: 'ahead', ahead_by: total, total_commits: total, commits: c.commits.map((sha) => ({ sha })) });
  }
  if (u.pathname === `${base}/actions/runs`) {
    const sha = q.get('head_sha');
    const ruido = Array.from({ length: c.ruido }, (_, i) => ({ id: `${sha}-${i}`, run_number: 5000 + i, head_sha: sha, path: '.github/workflows/ci.yml', status: 'completed', conclusion: 'success' }));
    const doCommit = [...ruido, ...deploys.filter((r) => r.head_sha === sha && !(c.porCommit === 'sem-o-proprio' && r.run_number === N))];
    return envia(200, { total_count: doCommit.length, workflow_runs: pagina(doCommit) });
  }
  return envia(404, { message: 'Not Found' });
});
await new Promise((r) => servidor.listen(0, '127.0.0.1', r));
const ORIGEM = `http://127.0.0.1:${servidor.address().port}`;

// Sandbox com a forma do checkout do runner: a sonda no caminho relativo que o passo usa e o
// manifest do artefato vite-build em _deploy_build.
const sandbox = mkdtempSync(join(tmpdir(), 'bundle-live-'));
mkdirSync(join(sandbox, 'scripts', 'screen-smoke'), { recursive: true });
copyFileSync(SONDA, join(sandbox, 'scripts', 'screen-smoke', 'aguardar-bundle-live.mjs'));
mkdirSync(join(sandbox, '_deploy_build', 'public', 'build-inertia'), { recursive: true });
writeFileSync(join(sandbox, '_deploy_build', 'public', 'build-inertia', 'manifest.json'), JSON.stringify({ 'resources/js/app.tsx': { file: MEU, isEntry: true } }));
const RESUMO = join(sandbox, 'resumo.md');
const SAIDAS = join(sandbox, 'saidas.txt');

// Guarda de rede dos processos filhos. Sem barra invertida no fonte gerado, de propósito.
// `new Request(alvo, opcoes)` é o que o fetch de verdade faz com os argumentos, então a URL
// que a guarda confere é a que seria pedida, e não um campo que o objeto diga ter. Redirect é
// seguido aqui, salto a salto, para o destino passar pela mesma conferência.
const GUARDA = join(sandbox, 'guarda.mjs');
const RECUSADOS = join(sandbox, 'recusados.txt');
writeFileSync(RECUSADOS, '');
writeFileSync(GUARDA, `import { appendFileSync } from 'node:fs';
const real = globalThis.fetch;
const recusa = (host) => {
  appendFileSync(process.env.TESTE_RECUSADOS, host + String.fromCharCode(10));
  throw new Error('guarda do teste: pedido a ' + host + ' recusado');
};
globalThis.fetch = async function (alvo, opcoes) {
  let pedido;
  try { pedido = new Request(alvo, opcoes); } catch { recusa('(url ilegível)'); }
  for (let salto = 0; salto < 10; salto++) {
    const host = new URL(pedido.url).hostname;
    if (host !== '127.0.0.1' && host !== 'localhost') recusa(host);
    const resposta = await real(new Request(pedido, { redirect: 'manual' }));
    const destino = resposta.status > 300 && resposta.status < 400 ? resposta.headers.get('location') : null;
    if (!destino || pedido.redirect !== 'follow') return resposta;
    pedido = new Request(new URL(destino, pedido.url), { headers: pedido.headers, signal: pedido.signal });
  }
  recusa('(redirects demais)');
};
`);
const IMPORTA_GUARDA = `--import=${pathToFileURL(GUARDA).href}`;

// NODE_OPTIONS e TESTE_RECUSADOS vêm DEPOIS do env do caso: um caso que troque NODE_OPTIONS
// continua com a guarda carregada.
function executar(cmd, argv, env) {
  writeFileSync(RESUMO, '');
  writeFileSync(SAIDAS, '');
  return new Promise((resolve) => {
    const p = spawn(cmd, argv, {
      cwd: sandbox,
      env: { ...process.env, GH_TOKEN: 'token-de-teste', GITHUB_TOKEN: '', GITHUB_REPOSITORY: REPO, GITHUB_API_URL: `${ORIGEM}/api`, SMOKE_BASE_URL: ORIGEM, GITHUB_STEP_SUMMARY: RESUMO, GITHUB_OUTPUT: SAIDAS, ...env, NODE_OPTIONS: `${env.NODE_OPTIONS ?? process.env.NODE_OPTIONS ?? ''} ${IMPORTA_GUARDA}`.trim(), TESTE_RECUSADOS: RECUSADOS },
    });
    let saida = '';
    p.stdout.on('data', (d) => { saida += d; });
    p.stderr.on('data', (d) => { saida += d; });
    const relogio = setTimeout(() => p.kill('SIGKILL'), 60000);
    p.on('close', (rc) => { clearTimeout(relogio); resolve({ rc, saida, resumo: readFileSync(RESUMO, 'utf8'), saidas: readFileSync(SAIDAS, 'utf8') }); });
  });
}

const DEPLOY = ['--deploy-run-number', String(N), '--deploy-sha', SHA];
const sonda = (cen, extra = DEPLOY) => {
  c = cen;
  return executar(process.execPath, [SONDA, '--manifest-dir', '_deploy_build', '--url', `${ORIGEM}/login`, '--tentativas', '3', '--intervalo', '0', ...extra], {});
};
const comNovo = (over = {}) => cenario({ novos: [run(N + 1, C1)], commits: [C1], ...over });

// ── Guarda de rede: os controles ─────────────────────────────────────────────
// Sem pedidos que ela recuse, "nenhum recusado" no fim não separaria "nada tentou sair" de "a
// guarda não carregou". Há um controle por caminho que o fetch aceita, porque a primeira guarda
// deixava passar quatro deles (revisão de 2026-12-30). Host .invalid não resolve (RFC 2606),
// com ou sem guarda: se ela falhar, o pedido morre no DNS e o controle diz "erro" no lugar de
// "recusado".
console.log('Guarda de rede');
const CONTROLE = `(async () => {
  const base = process.argv[1];
  const tenta = (rotulo, alvo) => Promise.resolve().then(() => fetch(alvo)).then(
    (resposta) => rotulo + '=passou:' + resposta.status,
    (erro) => rotulo + '=' + (String(erro.message).includes('guarda do teste') ? 'recusado' : 'erro'));
  const mente = { url: base + '/guarda/ok', toString() { return 'https://objeto.invalid/x'; } };
  const casos = [
    ['texto', 'https://fora.invalid/login'],
    ['objeto-url', new URL('https://objeto-url.invalid/x')],
    ['request', new Request('https://request.invalid/x')],
    ['objeto-que-mente', mente],
    ['redirect', base + '/guarda/redirect'],
    ['local-texto', base + '/guarda/ok'],
    ['local-objeto-url', new URL(base + '/guarda/ok')],
  ];
  const linhas = [];
  for (const [rotulo, alvo] of casos) linhas.push(await tenta(rotulo, alvo));
  console.log(linhas.join(' '));
})();`;
const CONTROLES = ['fora.invalid', 'objeto-url.invalid', 'request.invalid', 'objeto.invalid', 'redirect.invalid', 'sem-guarda.invalid'];
const lerRecusados = () => readFileSync(RECUSADOS, 'utf8').split(/\r?\n/).filter(Boolean);
let r = await executar(process.execPath, ['-e', CONTROLE, ORIGEM], {});
const veredito = Object.fromEntries((r.saida.trim().split(/\r?\n/).pop() || '').split(' ').map((par) => par.split('=')));
ok(r.rc === 0 && ['texto', 'objeto-url', 'request'].every((k) => veredito[k] === 'recusado'), `a guarda morde: pedido a host de fora por texto, objeto URL e Request é recusado (${['texto', 'objeto-url', 'request'].map((k) => veredito[k]).join(', ')})`);
ok(veredito['objeto-que-mente'] === 'recusado', `a guarda decide pela URL que o fetch pediria: objeto com .url local e texto de fora é recusado (${veredito['objeto-que-mente']})`);
ok(veredito.redirect === 'recusado', `a guarda confere o redirect: servidor local que manda para fora é recusado antes do salto (${veredito.redirect})`);
ok(veredito['local-texto'] === 'passou:200' && veredito['local-objeto-url'] === 'passou:200', `a guarda deixa passar pedido local, por texto e por objeto URL (${veredito['local-texto']}, ${veredito['local-objeto-url']})`);
ok(lerRecusados().join() === CONTROLES.slice(0, 5).join(), `a guarda registra cada recusa, na ordem (${lerRecusados().join(', ') || 'nada'})`);
r = await executar(process.execPath, ['-e', "fetch('https://sem-guarda.invalid/x').then(() => console.log('passou'), (erro) => console.log(String(erro.message).includes('guarda do teste') ? 'recusado' : 'erro'))"], { NODE_OPTIONS: '' });
ok(r.saida.trim() === 'recusado' && lerRecusados().join() === CONTROLES.join(), `caso que troca NODE_OPTIONS continua com a guarda carregada (${r.saida.trim() || 'sem saída'})`);

// ── A. O CLI ─────────────────────────────────────────────────────────────────
console.log('A. sonda (CLI)');
r = await sonda(cenario({ servido: () => MEU }));
ok(r.rc === 0 && c.pedidos.api.length === 0 && r.resumo === '', 'bundle deste deploy no ar: sai 0 sem consultar deploys');

r = await sonda(comNovo());
ok(r.rc === 3, `deploy mais novo concluído com sucesso: sai 3, não 1 (saiu ${r.rc})`);
ok(c.pedidos.login === 1 && c.pedidos.api.length === 1, 'substituído: decide na 1ª tentativa, com uma chamada à API');
ok(abre(r.saida, '::warning title=Smoke NÃO MEDIDO') && !r.saida.includes('::error'), 'substituído: aviso no início da linha, nenhum ::error::');
ok(r.resumo.includes('NÃO MEDIDO') && r.resumo.includes('Isto não é verde') && r.resumo.includes(`#${N + 1}`), 'substituído: o resumo diz NÃO MEDIDO, "Isto não é verde" e qual deploy substituiu');
ok(r.resumo.includes('Não conferido aqui') && r.resumo.includes('se ele publicou bundle') && r.resumo.includes('nem se o smoke do deploy mais novo rodou') && !/à frente|deixou de ser|quem mede produção/.test(r.resumo), 'substituído: o resumo declara o que não conferiu (bundle no ar, deploy leve, smoke do mais novo) e não afirma o que a sonda não mede');
ok(r.resumo.includes('em que o passo de smoke executou') && r.resumo.includes('run cancelado ou pulado não mediu'), 'substituído: o resumo manda conferir no run em que o smoke executou, e não no mais recente qualquer');

// O outro sentido: sem deploy mais novo, bundle antigo continua vermelho. O ruído são runs de
// outro workflow com número maior e success; o #N-1 é deploy antigo com success. Nenhum conta.
r = await sonda(cenario({ ruido: 3 }));
ok(r.rc === 1, `sem deploy mais novo: sai 1, bundle antigo (saiu ${r.rc})`);
ok(c.pedidos.login === 3 && abre(r.saida, '::error title=Bundle antigo em produção'), 'bundle antigo: esgota as tentativas e emite o ::error:: no início da linha');
ok(r.resumo.includes('Bundle antigo') && !r.resumo.includes('NÃO MEDIDO'), 'bundle antigo: resumo acusa, sem falar em não medido');

r = await sonda(cenario({ novos: [run(N + 1, C1, { conclusion: 'failure' }), run(N + 2, C1, { conclusion: 'cancelled' })], commits: [C1] }));
ok(r.rc === 1 && r.saida.includes(`#${N + 1} failure`), 'deploy mais novo que falhou ou foi cancelado não substitui: sai 1 e diz quais');

r = await sonda(comNovo({ listagem: 'sem-os-novos' }));
ok(r.rc === 3 && r.resumo.includes('consulta por commit'), 'listagem atrasada: a consulta por commit acha o deploy mais novo, sai 3');
ok(c.pedidos.login === 1, `listagem atrasada: a primeira pergunta é a completa, com as duas vias, e decide na 1ª tentativa (decidiu na ${c.pedidos.login}ª)`);
r = await sonda(comNovo({ listagem: 'sem-os-novos', ruido: 60 }));
ok(r.rc === 3, 'run de deploy na 2ª página dos runs do commit: paginação acha, sai 3');

// Controles: não saber não vira acusação (1) nem substituição (3).
r = await sonda(cenario({ listagem: 'antiga' }));
ok(r.rc === 2 && abre(r.saida, '::error title=NÃO MEDIDO'), `listagem sem o próprio deploy: não acusa, sai 2 (saiu ${r.rc})`);
// A consulta por commit também prova que está em dia: sem o próprio deploy, ou com o compare
// cortado, a acusação não sai. Nos dois a listagem está em dia e não mostra deploy mais novo.
r = await sonda(cenario({ porCommit: 'sem-o-proprio' }));
ok(r.rc === 2 && abre(r.saida, '::error title=NÃO MEDIDO') && r.saida.includes('consulta por commit: não mostrou o próprio deploy') && !r.saida.includes('Bundle antigo'), `consulta por commit sem o próprio deploy: não acusa, sai 2 (saiu ${r.rc})`);
r = await sonda(cenario({ commits: [C1], totalCommits: 300 }));
ok(r.rc === 2 && abre(r.saida, '::error title=NÃO MEDIDO') && r.saida.includes('300 commits depois deste deploy') && !r.saida.includes('Bundle antigo'), `compare cortado (diz 300 commits, lista 1): não acusa, sai 2 (saiu ${r.rc})`);
r = await sonda(cenario({ api: 'fora' }));
ok(r.rc === 2 && r.resumo.includes('Isto não é verde nem regressão'), `API do GitHub fora: sai 2 (saiu ${r.rc})`);
r = await sonda(cenario(), []);
ok(r.rc === 2 && r.saida.includes('DESLIGADA'), `sem --deploy-run-number/--deploy-sha: não acusa sem conferir, sai 2 (saiu ${r.rc})`);
const andando = { status: 'in_progress', conclusion: null };
r = await sonda(cenario({ novos: [run(N + 1, C1, andando)], commits: [C1] }));
ok(r.rc === 2 && r.saida.includes('em andamento'), `deploy mais novo ainda em andamento no fim: sai 2 (saiu ${r.rc})`);

r = await sonda(cenario({ novos: (p) => [run(N + 1, C1, p.login < 3 ? andando : {})], commits: [C1] }));
ok(r.rc === 3 && c.pedidos.login === 3, 'em andamento na 1ª consulta e success no fim: sai 3 na conferência final');
r = await sonda(cenario({ servido: (n) => (n < 3 ? OUTRO : MEU) }));
ok(r.rc === 0 && c.pedidos.api.length > 0, 'cache alcança na 3ª tentativa: a espera continua valendo, sai 0');

// Entre as tentativas a sonda relê a listagem do workflow e sai assim que um deploy mais novo
// conclui. `p.login` é a tentativa em curso: a API é consultada depois do pedido a /login.
const SEIS = [...DEPLOY, '--tentativas', '6'];
const C2 = 'd'.repeat(40);
const LISTAGEM = '/actions/workflows/deploy.yml/runs';
const pedidosDe = (trecho) => c.pedidos.api.filter((x) => x.includes(trecho)).length;
r = await sonda(cenario({ novos: (p) => [run(N + 1, C1, p.login < 3 ? andando : {})], commits: [C1] }), SEIS);
ok(r.rc === 3 && c.pedidos.login === 3, `em andamento na 1ª pergunta e concluído na 3ª tentativa: sai 3 nela, sem esperar as 6 (saiu ${r.rc} na ${c.pedidos.login}ª)`);
ok(abre(r.saida, '::warning title=Smoke NÃO MEDIDO') && !r.saida.includes('::error') && r.resumo.includes('listagem do workflow (tentativa 3)'), 'saída antecipada: o mesmo aviso, sem ::error::, e o resumo diz em que tentativa viu');
ok(pedidosDe(LISTAGEM) === 3 && pedidosDe('/compare/') === 1, `a releitura é só a listagem: 3 listagens e 1 compare (${pedidosDe(LISTAGEM)} e ${pedidosDe('/compare/')})`);
r = await sonda(cenario({
  novos: (p) => (p.login < 2 ? [run(N + 1, C1, andando)] : [run(N + 1, C1, { conclusion: 'cancelled' }), run(N + 2, C2, p.login < 4 ? andando : {})]),
  commits: [C1, C2],
}), SEIS);
ok(r.rc === 3 && c.pedidos.login === 4 && r.resumo.includes(`#${N + 2}`), `o deploy em andamento é cancelado e outro mais novo conclui na 4ª tentativa: sai 3 nela (saiu ${r.rc} na ${c.pedidos.login}ª)`);
ok(r.saida.includes(`#${N + 2} (${C2.slice(0, 8)}) em andamento`), 'o log avisa quando muda o deploy que está em andamento');

// O outro sentido: reler não tira o vermelho, não dá por concluído o que está em andamento e
// custa uma chamada por tentativa do meio. A pergunta completa segue só na 1ª e no fim.
r = await sonda(cenario(), SEIS);
ok(r.rc === 1 && c.pedidos.login === 6 && abre(r.saida, '::error title=Bundle antigo em produção'), `sem deploy mais novo, relendo nas 6 tentativas: segue vermelho, bundle antigo (saiu ${r.rc})`);
ok(pedidosDe(LISTAGEM) === 6 && pedidosDe('/compare/') === 2, `custo da releitura: 6 listagens (1ª pergunta, 4 do meio e a final) e 2 compare (${pedidosDe(LISTAGEM)} e ${pedidosDe('/compare/')})`);
const formas = c.pedidos.api.filter((x) => x.includes(LISTAGEM)).map((x) => Number(new URLSearchParams(x.split('?')[1]).get('per_page')));
ok(formas[0] === 50 && formas[5] === 50 && new Set(formas.slice(1, 5)).size === 4 && !formas.slice(1, 5).includes(50), `cada releitura pede a listagem de outra forma, e nenhuma repete a da pergunta completa (per_page: ${formas.join(', ')})`);
// §5 2026-10-01: a mesma URL pode devolver o mesmo retrato velho em leituras seguidas. Aqui a
// forma da pergunta completa (per_page=50) ficou presa em "em andamento" e as outras estão em
// dia. Relendo pela forma presa, a sonda só sairia no fim, pela consulta por commit.
r = await sonda(cenario({ novos: (p) => [run(N + 1, C1, p.login < 3 ? andando : {})], velha: { porPagina: 50, novos: [run(N + 1, C1, andando)] }, commits: [C1] }), SEIS);
ok(r.rc === 3 && c.pedidos.login === 3 && r.resumo.includes('listagem do workflow (tentativa 3)'), `forma da pergunta completa presa num retrato velho: a releitura vai por outra forma, vê o deploy concluir e sai 3 na 3ª tentativa (saiu ${r.rc} na ${c.pedidos.login}ª)`);
r = await sonda(cenario({ novos: [run(N + 1, C1, andando)], commits: [C1] }), SEIS);
ok(r.rc === 2 && c.pedidos.login === 6 && r.saida.includes('em andamento'), `deploy mais novo em andamento do começo ao fim: a releitura não o dá por concluído, sai 2 (saiu ${r.rc})`);
ok(r.saida.split('Sigo esperando o bundle deste deploy').length - 1 === 1, `nada mudou entre as releituras: o log diz "sigo esperando" uma vez só (${r.saida.split('Sigo esperando o bundle deste deploy').length - 1})`);
// Página cheia: 50 deploys mais novos, todos em andamento, e o próprio deploy só na 2ª página.
// A pergunta completa lê as duas páginas (na 1ª tentativa e no fim); cada releitura lê só a 1ª.
r = await sonda(cenario({ novos: Array.from({ length: 50 }, (_, i) => run(N + 1 + i, C1, andando)), commits: [C1] }), SEIS);
ok(r.rc === 2 && pedidosDe(LISTAGEM) === 8, `página cheia sem o próprio deploy: a releitura não pagina, 8 listagens = 2 + 4 + 2 (saiu ${r.rc}, ${pedidosDe(LISTAGEM)} listagens)`);
r = await sonda(cenario({ servido: (n) => (n < 3 ? OUTRO : MEU), novos: [run(N + 1, C1, andando)], commits: [C1] }), SEIS);
ok(r.rc === 0 && c.pedidos.login === 3, `bundle deste deploy chega na 3ª tentativa, com deploy mais novo em andamento: mede, sai 0 (saiu ${r.rc})`);
// Releitura que falha não derruba a sonda nem decide: ela para de reler e a conferência do
// fim decide, como era antes. Aqui o deploy mais novo conclui na 3ª e só é visto na final.
r = await sonda(cenario({ novos: (p) => [run(N + 1, C1, p.login < 3 ? andando : {})], commits: [C1], api: (p) => (p.login === 2 ? 'fora' : 'ok') }), SEIS);
ok(r.rc === 3 && c.pedidos.login === 6 && r.resumo.includes('fim das 6 tentativas'), `API fora numa releitura: não cai nem decide, sai 3 na conferência final (saiu ${r.rc} na ${c.pedidos.login}ª)`);
ok(pedidosDe(LISTAGEM) === 3, `depois da releitura que falhou a sonda não relê mais: 3 listagens, a da 1ª pergunta, a que falhou e a final (${pedidosDe(LISTAGEM)})`);
// A primeira pergunta que falha não desliga a releitura: API que volta é lida na tentativa seguinte.
r = await sonda(comNovo({ api: (p) => (p.login === 1 ? 'fora' : 'ok') }), SEIS);
ok(r.rc === 3 && c.pedidos.login === 2 && r.saida.includes('não consegui consultar'), `API fora só na 1ª pergunta, com deploy mais novo concluído: a releitura acha, sai 3 na 2ª tentativa (saiu ${r.rc} na ${c.pedidos.login}ª)`);

// Página de manutenção (503, sem bundle) não é "outro bundle": com deploy mais novo já
// concluído a sonda segue esperando, porque o bundle deste deploy pode voltar e ser medido.
r = await sonda(comNovo({ servido: (n) => (n < 3 ? null : MEU) }));
ok(r.rc === 0 && c.pedidos.api.length === 0, `manutenção e depois o bundle deste deploy, com deploy mais novo: mede, sai 0 (saiu ${r.rc})`);
r = await sonda(comNovo({ servido: () => null }));
ok(r.rc === 3 && c.pedidos.login === 3, `manutenção até o fim, com deploy mais novo: sai 3 só na conferência final (saiu ${r.rc})`);
r = await sonda(comNovo({ servido: (n) => (n < 2 ? null : OUTRO) }));
ok(r.rc === 3 && c.pedidos.login === 2, `manutenção e depois outro bundle, com deploy mais novo: sai 3 nessa tentativa (saiu ${r.rc})`);
// O mesmo vale no meio da espera: em página sem bundle a sonda não relê nem decide, mesmo com
// o deploy mais novo já concluído.
r = await sonda(cenario({ servido: (n) => (n === 2 ? null : OUTRO), novos: (p) => [run(N + 1, C1, p.login < 2 ? andando : {})], commits: [C1] }), SEIS);
ok(r.rc === 3 && c.pedidos.login === 3 && pedidosDe(LISTAGEM) === 2, `manutenção na 2ª tentativa, com o deploy mais novo já concluído: não relê nela, sai 3 na 3ª (saiu ${r.rc} na ${c.pedidos.login}ª, ${pedidosDe(LISTAGEM)} listagens)`);

// ── B. O passo do workflow, como o runner roda ───────────────────────────────
function passosDoJob(texto, job) {
  const linhas = texto.split(/\r?\n/);
  const ini = linhas.indexOf(`  ${job}:`);
  if (ini < 0) return [];
  let fim = linhas.findIndex((l, i) => i > ini && /^ {2}[A-Za-z0-9_-]+:\s*$/.test(l));
  if (fim < 0) fim = linhas.length;
  const passos = [];
  for (const l of linhas.slice(ini, fim)) {
    if (l.startsWith('      - name: ')) passos.push({ nome: l.slice(14).trim(), linhas: [] });
    else if (passos.length) passos[passos.length - 1].linhas.push(l);
  }
  const campo = (ls, k) => (ls.find((x) => x.startsWith(`        ${k}: `)) || '').slice(10 + k.length).trim();
  const bloco = (ls, k) => {
    const i = ls.findIndex((x) => x === `        ${k}:` || x === `        ${k}: |`);
    const corpo = [];
    for (let j = i + 1; i >= 0 && j < ls.length; j++) {
      if (ls[j].trim() !== '' && !ls[j].startsWith('          ')) break;
      corpo.push(ls[j].slice(10));
    }
    return corpo.join('\n');
  };
  // `run:` pode ser bloco (`run: |`) ou uma linha só (`run: node ...`).
  return passos.map((p) => ({ nome: p.nome, id: campo(p.linhas, 'id'), se: campo(p.linhas, 'if'), env: bloco(p.linhas, 'env'), run: bloco(p.linhas, 'run') || campo(p.linhas, 'run') }));
}

const arquivoDoPasso = join(sandbox, 'passo.sh');
const passo = (corpo, cen, evento = 'workflow_run') => {
  c = cen;
  writeFileSync(arquivoDoPasso, corpo);
  return executar('bash', ['-e', arquivoDoPasso], { GITHUB_EVENT_NAME: evento, DEPLOY_RUN_NUMBER: String(N), DEPLOY_SHA: SHA });
};

const yaml = readFileSync(WF, 'utf8');
const sondaFicaLocal = /process\.env\.SMOKE_BASE_URL/.test(readFileSync(SONDA, 'utf8'));
for (const job of ['smoke', 'smoke-clientes']) {
  console.log(`B. passo do workflow, job ${job} (bash -e)`);
  const passos = passosDoJob(yaml, job);
  const i = passos.findIndex((p) => p.nome === PASSO);
  ok(i >= 0 && passos[i].run.includes('aguardar-bundle-live.mjs'), `achei o passo "${PASSO}" com o run: dele`);
  if (i < 0) continue;
  const p = passos[i];
  const corpo = p.run.replace(/--intervalo [0-9]+/, '--intervalo 0');
  ok(corpo !== p.run, 'o passo passa --intervalo à sonda (o teste troca só esse valor)');
  ok(p.id === 'bundle' && p.env.includes('github.event.workflow_run.run_number') && p.env.includes('github.event.workflow_run.head_sha') && p.env.includes('GH_TOKEN'), 'id: bundle, e o env entrega número e commit do deploy e o token');
  ok(sondaFicaLocal, 'a sonda lê SMOKE_BASE_URL (sem isso o passo consultaria a produção real: não executo)');
  if (!sondaFicaLocal) continue;

  r = await passo(corpo, comNovo());
  ok(c.pedidos.login > 0, 'o passo consultou o servidor local, não a produção');
  if (c.pedidos.login === 0) continue;
  ok(r.rc === 0, `com deploy mais novo: o passo NÃO fica vermelho (rc ${r.rc})`);
  ok(/^medir=false$/m.test(r.saidas) && !r.saida.includes('::error'), 'com deploy mais novo: medir=false, sem ::error::');
  ok(r.resumo.includes('NÃO MEDIDO') && r.resumo.includes('Isto não é verde') && /^- Telas /m.test(r.resumo), 'com deploy mais novo: resumo diz NÃO MEDIDO, "Isto não é verde" e quem mede as telas');

  r = await passo(corpo, cenario());
  ok(r.rc === 1 && abre(r.saida, '::error title=Bundle antigo em produção'), `sem deploy mais novo e com bundle antigo: o passo fica vermelho com a anotação (rc ${r.rc})`);
  ok(!r.saidas.includes('medir='), 'bundle antigo: nenhuma saída medir');

  r = await passo(corpo, cenario({ novos: (p) => [run(N + 1, C1, p.login < 4 ? andando : {})], commits: [C1] }));
  ok(r.rc === 0 && /^medir=false$/m.test(r.saidas) && c.pedidos.login === 4, `deploy mais novo conclui na 4ª tentativa: o passo sai nela, sem vermelho e sem esperar as do comando (rc ${r.rc}, ${c.pedidos.login} tentativas)`);

  r = await passo(corpo, cenario({ servido: () => MEU }));
  ok(r.rc === 0 && /^medir=true$/m.test(r.saidas), 'bundle deste deploy no ar: medir=true, o smoke roda');
  r = await passo(corpo, cenario(), 'workflow_dispatch');
  ok(r.rc === 0 && /^medir=true$/m.test(r.saidas) && c.pedidos.login === 0 && c.pedidos.api.length === 0, 'dispatch manual: medir=true, sem espera de bundle');

  const depois = passos.slice(i + 1);
  ok(depois.length > 0 && depois.every((x) => x.se === COND || x.se === 'always()'), `todo passo depois do bundle depende de medir (ou é always()): ${depois.filter((x) => x.se !== COND && x.se !== 'always()').map((x) => x.nome).join(', ') || 'ok'}`);
  ok(depois.some((x) => x.run.includes('smoke.mjs') && x.se === COND), 'o passo que roda o smoke.mjs só roda com medir=true');

  // Mutantes: desfazem o conserto e o passo volta a ficar vermelho com deploy mais novo.
  const semCaptura = corpo.replace(' || RC=$?', '\nRC=$?');
  r = await passo(semCaptura, comNovo());
  ok(semCaptura !== corpo && r.rc !== 0, `mutante sem "|| RC=$?" (forma antiga): bash -e aborta antes do case, passo vermelho (rc ${r.rc})`);
  const semRamo = corpo.replace('3) echo "medir=false"', '33) echo "medir=false"');
  r = await passo(semRamo, comNovo());
  ok(semRamo !== corpo && r.rc !== 0, `mutante sem o ramo 3) do case: passo vermelho (rc ${r.rc})`);
}

console.log('Guarda de rede, no fim');
const fora = lerRecusados().slice(CONTROLES.length);
ok(fora.length === 0, `nenhum pedido do teste tentou sair da máquina (recusados além dos controles: ${fora.join(', ') || 'nenhum'})`);

servidor.close();
rmSync(sandbox, { recursive: true, force: true });
console.log(falhas ? `aguardar-bundle-live.test.mjs: ${falhas} FALHA(S)` : 'aguardar-bundle-live.test.mjs: OK');
process.exitCode = falhas ? 1 : 0;
