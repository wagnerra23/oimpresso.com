#!/usr/bin/env node
// Contrato de scripts/deploy/bundles-remoto.sh: publica os bundles sem fechar o site para copiar.
// Monta um "servidor" em disco com assets de vários deploys, serve por HTTP como o site serve, e
// roda as fases como o deploy.yml roda, inclusive mortas no meio.
// Roda: node scripts/governance/deploy-bundles.test.mjs
import { execFileSync, spawn } from 'node:child_process';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, readdirSync, rmSync, utimesSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';

const SCRIPT = resolve('scripts/deploy/bundles-remoto.sh');
const deploy = readFileSync(resolve('.github/workflows/deploy.yml'), 'utf8');
let falhas = 0;
const check = (nome, ok, extra = '') => { console.log(`${ok ? '✓' : '✗'} ${nome}`); if (!ok) { falhas++; if (extra) console.log(extra); } };
const N = 1200; // assets por build, como no build real
const COMUM = 900; // com o mesmo hash nos dois builds
const nome = (b, i) => (i < COMUM ? `c${i}-igual.js` : `t${i}-${b}.js`);
const corpo = (n) => `/* ${n} */`.padEnd(2048, n);

function build(dir, b) {
  mkdirSync(join(dir, 'build-inertia/assets'), { recursive: true }); mkdirSync(join(dir, 'css'), { recursive: true });
  const m = {};
  for (let i = 0; i < N; i++) { const n = nome(b, i); writeFileSync(join(dir, 'build-inertia/assets', n), corpo(n)); m[`p${i}.tsx`] = { file: `assets/${n}` }; }
  writeFileSync(join(dir, 'build-inertia/manifest.json'), JSON.stringify(m)); writeFileSync(join(dir, 'css/tailwind.css'), `css-${b}`);
}
function servidor() {
  const srv = mkdtempSync(join(tmpdir(), 'bundles-')); build(join(srv, 'public'), 'A');
  writeFileSync(join(srv, 'public/build-inertia/assets/morto.js'), 'x'); const t = Date.now() / 1000 - 5 * 86400; utimesSync(join(srv, 'public/build-inertia/assets/morto.js'), t, t);
  return srv;
}
const chega = (srv) => { rmSync(join(srv, 'public/.deploy_incoming'), { recursive: true, force: true }); build(join(srv, 'public/.deploy_incoming'), 'B'); };
const roda = (srv, fase, mataEm) => new Promise((ok) => {
  const p = spawn('bash', ['-s', '--', fase], { cwd: srv, detached: true }); let out = '';
  p.stdout.on('data', (d) => { out += d; }); p.stderr.on('data', (d) => { out += d; });
  p.stdin.on('error', () => {}); p.stdin.write(readFileSync(SCRIPT)); p.stdin.end();
  const t = mataEm === undefined ? null : setTimeout(() => { try { process.kill(-p.pid, 'SIGKILL'); } catch { /* já terminou */ } }, mataEm);
  p.on('close', (rc, sinal) => { clearTimeout(t); ok({ rc, sinal, out }); });
});
const indice = (srv) => JSON.parse(readFileSync(join(srv, 'public/build-inertia/manifest.json'), 'utf8'));
/** Tudo o que o índice no ar pede existe e está inteiro? Devolve os que não. */
const faltam = (srv) => Object.values(indice(srv)).map((x) => x.file.slice(7)).filter((n) => { const f = join(srv, 'public/build-inertia/assets', n); return !existsSync(f) || readFileSync(f, 'utf8') !== corpo(n); });
const qual = (srv) => (indice(srv)['p1199.tsx'].file.includes('-A') ? 'A' : 'B');

{ // 1. caminho normal
  const s = servidor(); chega(s);
  const a = await roda(s, 'acrescenta');
  check('RELEASE: acrescenta termina e o índice no ar ainda é o anterior', a.rc === 0 && qual(s) === 'A' && faltam(s).length === 0 && readFileSync(join(s, 'public/css/tailwind.css'), 'utf8') === 'css-A', a.out);
  const t = await roda(s, 'troca');
  check('RELEASE: troca põe índice e css novos, com todos os assets no lugar', t.rc === 0 && qual(s) === 'B' && faltam(s).length === 0 && readFileSync(join(s, 'public/css/tailwind.css'), 'utf8') === 'css-B' && !existsSync(join(s, 'public/.deploy_incoming')), t.out);
  check('RELEASE: quem abriu a tela antes ainda recebe o asset antigo', existsSync(join(s, 'public/build-inertia/assets', nome('A', 1199))));
  const p = await roda(s, 'poda');
  check('RELEASE: poda leva só o que tem mais de 3 dias', p.rc === 0 && !existsSync(join(s, 'public/build-inertia/assets/morto.js')) && existsSync(join(s, 'public/build-inertia/assets', nome('A', 1199))) && faltam(s).length === 0, p.out);
  rmSync(s, { recursive: true });
}

{ // 2. asset que não mudou e está no ar há 5 dias: publicar renova a data, e a poda não o leva
  const s = servidor(); const velho = Date.now() / 1000 - 5 * 86400;
  for (const f of readdirSync(join(s, 'public/build-inertia/assets'))) utimesSync(join(s, 'public/build-inertia/assets', f), velho, velho);
  chega(s); await roda(s, 'acrescenta'); await roda(s, 'troca'); await roda(s, 'poda');
  check('RELEASE: asset em uso com data velha sobrevive à poda', faltam(s).length === 0, faltam(s).slice(0, 3).join());
  rmSync(s, { recursive: true });
}

{ // 3. gente usando o site enquanto os assets chegam
  const s = servidor(); chega(s); let pedidos = 0; const ruins = []; let vai = true;
  const site = createServer((q, r) => { const f = join(s, 'public/build-inertia', q.url); if (existsSync(f)) { r.end(readFileSync(f)); } else { r.statusCode = 404; r.end(); } });
  await new Promise((ok) => site.listen(0, '127.0.0.1', ok)); const url = `http://127.0.0.1:${site.address().port}`;
  const abertas = Object.values(indice(s)).map((x) => x.file); // a tela aberta antes do deploy
  const pessoa = async (k) => { for (let i = k; vai; i = (i + 7) % abertas.length) { const r = await fetch(`${url}/${abertas[i]}`); const b = await r.text(); pedidos++; if (r.status !== 200 || b !== corpo(abertas[i].slice(7))) ruins.push(`${r.status} ${abertas[i]}`); } };
  const gente = [0, 1, 2, 3, 4, 5].map(pessoa);
  for (let i = 0; i < 5; i++) { await roda(s, 'acrescenta'); if (i < 4) chega(s); }
  const meio = qual(s); await roda(s, 'troca'); await roda(s, 'poda'); await new Promise((ok) => setTimeout(ok, 200)); vai = false; await Promise.all(gente);
  check(`RELEASE: ${pedidos} pedidos de telas abertas durante a cópia, nenhum quebrado`, pedidos > 200 && ruins.length === 0 && meio === 'A', ruins.slice(0, 5).join('\n'));
  site.closeAllConnections(); await new Promise((ok) => site.close(ok)); rmSync(s, { recursive: true });
}

{ // 4. morta no meio: em qualquer ponto o site no ar fica inteiro
  const mede = servidor(); chega(mede); const t0 = Date.now(); await roda(mede, 'acrescenta'); const dura = Date.now() - t0; rmSync(mede, { recursive: true });
  let mortas = 0; let meio = 0; const ruins = [];
  for (let k = 1; k <= 24; k++) {
    const s = servidor(); chega(s); const r = await roda(s, 'acrescenta', Math.round((dura * k) / 25));
    if (r.sinal) mortas++;
    const novos = readdirSync(join(s, 'public/build-inertia/assets')).filter((n) => n.endsWith('-B.js')).length;
    if (r.sinal && novos > 0) meio++;
    if (qual(s) !== 'A' || faltam(s).length) ruins.push(`k=${k}: ${faltam(s).length} assets faltando`);
    if (r.sinal && !existsSync(join(s, 'public/.deploy_incoming/ASSETS_OK'))) { const t = await roda(s, 'troca'); if (t.rc === 0 || qual(s) !== 'A') ruins.push(`k=${k}: trocou o índice com a cópia incompleta`); }
    chega(s); const de = await roda(s, 'acrescenta'); const tr = await roda(s, 'troca');
    if (de.rc || tr.rc || qual(s) !== 'B' || faltam(s).length) ruins.push(`k=${k}: o deploy seguinte não consertou`);
    rmSync(s, { recursive: true });
  }
  check(`RELEASE: morta em ${mortas} pontos (${meio} com parte dos assets copiada), o site no ar fica inteiro e o próximo deploy publica`, mortas >= 10 && meio >= 1 && ruins.length === 0, ruins.join('\n'));
}

{ // 5. a troca morta no meio nunca deixa índice pela metade
  const ruins = []; let mortas = 0; const m = servidor(); chega(m); await roda(m, 'acrescenta'); const t0 = Date.now(); await roda(m, 'troca'); const dura = Date.now() - t0; rmSync(m, { recursive: true });
  for (let k = 1; k <= 24; k++) { const s = servidor(); chega(s); await roda(s, 'acrescenta'); const r = await roda(s, 'troca', Math.round((dura * k) / 25)); if (r.sinal) mortas++; try { if (faltam(s).length) ruins.push(`k=${k}`); } catch (e) { ruins.push(`k=${k}: ${e.message}`); } rmSync(s, { recursive: true }); }
  check(`RELEASE: troca morta em ${mortas} pontos, o índice é o anterior ou o novo, sempre inteiro`, mortas >= 10 && ruins.length === 0, ruins.join('\n'));
}

{ // 6. bundle incompleto
  const s = servidor(); chega(s); rmSync(join(s, 'public/.deploy_incoming/build-inertia/manifest.json'));
  const r = await roda(s, 'acrescenta'); check('BITE: bundle sem manifest para antes de fechar o site', r.rc !== 0 && qual(s) === 'A', r.out);
  const t = await roda(s, 'troca'); check('BITE: troca sem a cópia terminada é recusada', t.rc !== 0 && qual(s) === 'A', t.out); rmSync(s, { recursive: true });
}

// 7. a ordem no workflow
// A fase `troca` roda no servidor, dentro do janela-remota.sh, que o passo "Troca com o site fechado" chama.
const remoto = readFileSync(resolve('scripts/deploy/janela-remota.sh'), 'utf8');
const naJanela = (() => { const l = ['\n  etapa fecha\n', 'bundles-remoto.sh troca', '\n  etapa abre\n'].map((x) => remoto.indexOf(x)); return l[0] > 0 && l[1] > l[0] && l[2] > l[1]; })();
const ordem = (txt) => { const p = (x) => txt.indexOf(x); const l = [p('bash -s -- acrescenta'), p('name: Troca com o site fechado'), p('scripts/deploy/janela.sh\n'), p('bash -s -- poda')]; return l.every((x, i) => x > 0 && (i === 0 || x > l[i - 1])); };
check('RELEASE: deploy.yml acrescenta com o site aberto, troca com ele fechado e poda depois de abrir', naJanela && ordem(deploy));
const passo = deploy.match(/ {6}- name: Acrescenta os assets novos[\s\S]*?(?=\n {6}- name: )/)[0];
check('BITE: copiar com o site fechado é detectado', !ordem(deploy.replace(passo, '').replace('      - name: Reset OPcache via HTTP', `${passo}\n      - name: Reset OPcache via HTTP`)));

{ // 8. a cópia de segurança sem os assets: roda o tar do próprio deploy.yml
  const s = servidor(); const casa = mkdtempSync(join(tmpdir(), 'casa-')); mkdirSync(join(s, 'app')); writeFileSync(join(s, 'app/X.php'), 'x');
  const cmd = deploy.match(/tar czf ~\/backup-predeploy-\$\{TS\}\.tar\.gz[\s\S]*?\n {14}\. /)[0];
  execFileSync('bash', ['-c', cmd], { cwd: s, env: { ...process.env, HOME: casa, TS: 'x' } });
  const l = execFileSync('tar', ['tzf', join(casa, 'backup-predeploy-x.tar.gz')], { encoding: 'utf8' }).split('\n');
  check('RELEASE: a cópia de segurança leva código e índice, e não os assets gerados', l.includes('./app/X.php') && l.includes('./public/build-inertia/manifest.json') && !l.some((x) => x.includes('build-inertia/assets')), l.slice(0, 10).join());
  rmSync(s, { recursive: true }); rmSync(casa, { recursive: true });
}

if (falhas) { console.error(`\n${falhas} falha(s).`); process.exit(1); }
console.log('\nOK: os bundles entram com o site aberto e só o índice troca com ele fechado.');
