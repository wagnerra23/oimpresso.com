#!/usr/bin/env node
// Contrato da volta automática do deploy: scripts/deploy/{ponto-de-volta-remoto,volta,volta-remota,rotas}.sh
// e migrations-aditivas.php. Monta um "origin" e um "servidor" em git de verdade, um site HTTP
// que responde conforme o que está nesse servidor, e roda os scripts como o deploy.yml roda.
// Só `php artisan` e `composer` são de mentira; o conferidor de migrations roda no PHP real.
// Roda: node scripts/governance/deploy-volta.test.mjs
import { execFileSync, spawn } from 'node:child_process';
import { chmodSync, existsSync, mkdirSync, mkdtempSync, readFileSync, readdirSync, rmSync, utimesSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';

const DEPLOY = resolve('scripts/deploy');
const git = (cwd, ...a) => execFileSync('git', a, { cwd, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
const PHP = execFileSync('bash', ['-c', 'command -v php'], { encoding: 'utf8' }).trim();
let falhas = 0;
const check = (nome, ok, extra = '') => { console.log(`${ok ? '✓' : '✗'} ${nome}`); if (!ok) { falhas++; if (extra) console.log(extra); } };
const grava = (base, arq, txt) => { mkdirSync(join(base, arq, '..'), { recursive: true }); writeFileSync(join(base, arq), txt); };
const manifest = (h) => JSON.stringify({ 'resources/js/app.tsx': { file: `assets/app-${h}.js`, isEntry: true } });

const COLUNA_NOVA = `<?php return new class { public function up(): void {
  Schema::table('vendas', function (Blueprint $t) { $t->string('obs')->nullable(); }); } };`;
const TIRA_COLUNA = `<?php return new class { public function up(): void {
  Schema::table('vendas', function (Blueprint $t) { $t->dropColumn('obs'); }); } };`;

async function cenario({ quebra, migration, lockMuda, rota500, passageira, recente } = {}) {
  const raiz = mkdtempSync(join(tmpdir(), 'volta-'));
  const origem = join(raiz, 'origem.git'); const dev = join(raiz, 'dev'); const srv = join(raiz, 'servidor'); const casa = join(raiz, 'home');
  mkdirSync(casa);
  execFileSync('git', ['init', '-q', '--bare', '-b', 'main', origem]);
  execFileSync('git', ['clone', '-q', origem, dev], { stdio: 'ignore' });
  for (const [k, v] of [['user.email', 't@t'], ['user.name', 't'], ['commit.gpgsign', 'false']]) git(dev, 'config', k, v);
  const commit = (msg) => { git(dev, 'add', '-A'); git(dev, 'commit', '-q', '-m', msg); git(dev, 'push', '-q', 'origin', 'HEAD:main'); return git(dev, 'rev-parse', 'HEAD'); };
  grava(dev, '.gitignore', '/public/build-inertia\n/public/css\n/storage\n/vendor\n/bootstrap/cache\n');
  grava(dev, 'app/Venda.php', '<?php // A'); grava(dev, 'composer.lock', 'lock-A');
  for (const f of ['migrations-aditivas.php']) grava(dev, `scripts/deploy/${f}`, readFileSync(join(DEPLOY, f), 'utf8'));
  const A = commit('A');
  execFileSync('git', ['clone', '-q', origem, srv], { stdio: 'ignore' });
  // o que o git não tem: bundles, vendor, chaves, sessão
  grava(srv, 'public/build-inertia/manifest.json', manifest('A')); grava(srv, 'public/build-inertia/assets/app-A.js', 'A');
  // build no ar com 5 dias, que a poda de 3 dias leva; e o resto de um deploy ainda mais velho
  grava(srv, 'public/build-inertia/assets/app-VELHO.js', 'V');
  const dias = (f, n) => { const t = Date.now() / 1000 - n * 86400; utimesSync(join(srv, 'public/build-inertia', f), t, t); };
  dias('assets/app-VELHO.js', 6);
  if (!recente) { dias('manifest.json', 5); dias('assets/app-A.js', 5); }
  grava(srv, 'public/css/tailwind.css', 'css-A'); grava(srv, 'vendor/autoload.php', 'lock-A');
  grava(srv, 'storage/oauth-private.key', 'chave'); chmodSync(join(srv, 'storage/oauth-private.key'), 0o660);
  grava(srv, 'storage/framework/sessions/abc', 'sessao'); grava(srv, 'storage/app/opcache_reset_token', 'tok');
  grava(srv, 'bootstrap/cache/packages.php', 'pacotes-A');

  const bin = join(raiz, 'bin');
  grava(bin, 'php', `#!/usr/bin/env bash
[ "$1" = artisan ] || exec ${PHP} "$@"
echo "$2" >> ${raiz}/artisan.log
[ -f app/QUEBRADO ] && { echo "Class not found"; exit 1; }
[ "$(cat vendor/autoload.php)" = "$(cat composer.lock)" ] || { echo "vendor de outro lock"; exit 1; }
case "$2" in down) mkdir -p storage/framework; echo '{}' > storage/framework/down ;; up) rm -f storage/framework/down ;; esac
`);
  grava(bin, 'composer', `#!/usr/bin/env bash
echo "composer $1" >> ${raiz}/artisan.log
if [ "$1" = install ]; then cat composer.lock > vendor/autoload.php; fi
`);
  const ssh = join(raiz, 'ssh_exec.sh');
  writeFileSync(ssh, `#!/usr/bin/env bash\nHOME=${casa} PATH=${bin}:$PATH exec bash -c "$*"\n`);
  for (const f of [join(bin, 'php'), join(bin, 'composer'), ssh]) chmodSync(f, 0o755);

  let falsas = passageira ? 1 : 0; // quantos /login o "site" ainda erra sem motivo
  const site = createServer((q, r) => {
    const manda = (c, b = '') => { r.statusCode = c; r.end(b); };
    if (q.url.startsWith('/_ops_opcache')) return manda(200, 'OPCACHE_RESET_OK');
    if (existsSync(join(srv, 'storage/framework/down'))) return manda(503);
    if (existsSync(join(srv, 'app/QUEBRADO'))) return manda(500);
    if (q.url === '/home') return manda(existsSync(join(srv, 'app/ROTA500')) ? 500 : 302);
    if (q.url !== '/login') return manda(200);
    if (falsas > 0 && existsSync(join(srv, 'app/NOVO'))) { falsas--; return manda(502); }
    const m = JSON.parse(readFileSync(join(srv, 'public/build-inertia/manifest.json'), 'utf8'));
    manda(200, `<script src="/build-inertia/${m['resources/js/app.tsx'].file}">`);
  });
  await new Promise((ok) => site.listen(0, '127.0.0.1', ok));
  const SITE = `http://127.0.0.1:${site.address().port}`;
  const roda = (cmd, env = {}, entrada) => new Promise((ok) => {
    const p = spawn('bash', ['-c', cmd], { env: { ...process.env, ...env } }); let out = '';
    p.stdout.on('data', (d) => { out += d; }); p.stderr.on('data', (d) => { out += d; });
    if (entrada) p.stdin.write(readFileSync(entrada)); p.stdin.end();
    p.on('close', (rc) => ok({ rc, out }));
  });

  // ── o deploy, na ordem do deploy.yml ──
  const antes = join(raiz, 'rotas_antes.txt');
  writeFileSync(antes, (await roda(`bash ${DEPLOY}/rotas.sh mede ${SITE}`)).out);
  const ponto = await roda(`${ssh} "cd ${srv} && bash -s"`, {}, join(DEPLOY, 'ponto-de-volta-remoto.sh'));
  grava(dev, 'app/Venda.php', '<?php // B'); grava(dev, 'app/NOVO', '1');
  if (quebra) grava(dev, 'app/QUEBRADO', '1');
  if (rota500) grava(dev, 'app/ROTA500', '1');
  if (migration) grava(dev, 'Modules/Vendas/Database/Migrations/2026_12_24_1_ação.php', migration);
  if (lockMuda) grava(dev, 'composer.lock', 'lock-B');
  const B = commit('B');
  // os bundles entram como no deploy: assets com o site aberto, índice e css com ele fechado
  const fase = async (f) => { const r = await roda(`${ssh} "cd ${srv} && bash -s -- ${f}"`, {}, join(DEPLOY, 'bundles-remoto.sh')); if (r.rc) throw new Error(`${f}: ${r.out}`); };
  grava(srv, 'public/.deploy_incoming/build-inertia/manifest.json', manifest('B')); grava(srv, 'public/.deploy_incoming/build-inertia/assets/app-B.js', 'B'); grava(srv, 'public/.deploy_incoming/css/tailwind.css', 'css-B');
  await fase('acrescenta');
  grava(srv, 'storage/framework/down', '{}');
  git(srv, 'fetch', '-q', 'origin'); git(srv, 'reset', '-q', '--hard', B);
  if (lockMuda) grava(srv, 'vendor/autoload.php', 'lock-B');
  const artefato = join(raiz, 'manifest-novo.json'); writeFileSync(artefato, manifest('B'));
  // a poda só roda depois do smoke; aqui roda antes da volta, que é o pior caso para ela
  await fase('troca'); await fase('poda');
  chmodSync(join(srv, 'storage/oauth-private.key'), 0o775);

  const volta = async (env = {}) => {
    const saida = join(raiz, 'output'); writeFileSync(saida, '');
    if (env.SUBIU === 'sim') rmSync(join(srv, 'storage/framework/down'));
    const r = await roda(`bash ${DEPLOY}/volta.sh`, {
      SSH_EXEC: ssh, RDIR: srv, SITE, ANTERIOR: ponto.out.trim(), NOVO: B, SADIO_ANTES: 'sim', MIGROU: migration ? 'sim' : 'nao',
      SUBIU: 'nao', MANIFEST_NOVO: artefato, ROTAS_ANTES: antes, LIGADA: '', ESPERA: '0', ESPERA_ROTA: '0', GITHUB_OUTPUT: saida, GITHUB_STEP_SUMMARY: '/dev/null', ...env,
    });
    return { ...r, volta: (readFileSync(saida, 'utf8').match(/volta=(\w+)/) || [])[1], head: git(srv, 'rev-parse', 'HEAD') };
  };
  const login = async () => { const r = await fetch(`${SITE}/login`); return { code: r.status, html: await r.text() }; };
  return { raiz, srv, A, B, ponto, volta, login, SITE, antes, roda, log: () => readFileSync(join(raiz, 'artisan.log'), 'utf8'), fecha: () => new Promise((ok) => { site.closeAllConnections(); site.close(ok); }) };
}
const le = (c, f) => readFileSync(join(c.srv, f), 'utf8');

{ // 1. código novo não boota: a volta devolve código, bundles e modo da chave, e não toca em sessão
  const c = await cenario({ quebra: true });
  check('ponto de volta devolve o commit no ar', c.ponto.out.trim() === c.A, c.ponto.out);
  const guardados = readdirSync(join(c.raiz, 'home/deploy-volta/build-inertia/assets'));
  check('ponto de volta guarda só os assets do build no ar', guardados.join() === 'app-A.js', guardados.join());
  const r = await c.volta(); const l = await c.login();
  check('RELEASE: código que não boota → volta feita e /login 200', r.volta === 'feita' && r.head === c.A && l.code === 200, r.out);
  check('RELEASE: o /login serve o bundle anterior, que a poda tinha apagado', l.html.includes('app-A.js') && existsSync(join(c.srv, 'public/build-inertia/assets/app-A.js')) && le(c, 'public/css/tailwind.css') === 'css-A');
  check('RELEASE: chunk do deploy que falhou continua servido a quem já abriu a tela', existsSync(join(c.srv, 'public/build-inertia/assets/app-B.js')));
  check('RELEASE: sessão e chave intactas, chave de volta em 660', le(c, 'storage/framework/sessions/abc') === 'sessao' && (execFileSync('stat', ['-c', '%a', join(c.srv, 'storage/oauth-private.key')], { encoding: 'utf8' }).trim() === '660'));
  check('RELEASE: o banco não é revertido e o composer não reinstala sem o lock mudar', !/migrate/.test(c.log()) && !/composer install/.test(c.log()));
  await c.fecha();
}
{ // 1b. build recente: a poda não alcança os assets, então nada é guardado e a volta serve igual
  const c = await cenario({ quebra: true, recente: true });
  const guardados = readdirSync(join(c.raiz, 'home/deploy-volta/build-inertia/assets'));
  const r = await c.volta(); const l = await c.login();
  check('RELEASE: build de menos de 2 dias → não copia asset, e a volta serve o bundle anterior', guardados.length === 0 && r.volta === 'feita' && l.html.includes('app-A.js') && existsSync(join(c.srv, 'public/build-inertia/assets/app-A.js')), r.out);
  await c.fecha();
}
{ // 2. lock mudou
  const c = await cenario({ quebra: true, lockMuda: true }); const r = await c.volta();
  check('RELEASE: composer.lock mudou → reinstala o vendor anterior', r.volta === 'feita' && le(c, 'vendor/autoload.php') === 'lock-A', r.out);
  await c.fecha();
}
{ // 3. migration só de adição
  const c = await cenario({ quebra: true, migration: COLUNA_NOVA }); const r = await c.volta();
  check('RELEASE: migration que só adiciona coluna nullable → volta o código', r.volta === 'feita' && r.head === c.A, r.out);
  await c.fecha();
}
{ // 4. migration que tira coluna
  const c = await cenario({ quebra: true, migration: TIRA_COLUNA }); const r = await c.volta();
  check('BITE: migration que tira coluna já começou → recusa e não mexe em nada', r.volta === 'recusada' && r.head === c.B && existsSync(join(c.srv, 'storage/framework/down')) && le(c, 'public/css/tailwind.css') === 'css-B', r.out);
  const r2 = await c.volta({ MIGROU: 'nao' });
  check('RELEASE: a mesma migration, mas o migrate nem começou → volta', r2.volta === 'feita' && r2.head === c.A, r2.out);
  await c.fecha();
}
{ // 5. site no ar com o código novo, uma resposta errada passageira
  const c = await cenario({ passageira: true }); const r = await c.volta({ SUBIU: 'sim' });
  check('RELEASE: falha passageira com o código novo bom → não volta', r.volta === 'desnecessaria' && r.head === c.B, r.out);
  await c.fecha();
}
{ // 6. /login bom, outra rota em 500
  const c = await cenario({ rota500: true });
  rmSync(join(c.srv, 'storage/framework/down'));
  const cmp = await c.roda(`ESPERA_ROTA=0 bash ${DEPLOY}/rotas.sh compara ${c.SITE} ${c.antes}`);
  check('BITE: rota que respondia e passou a 500 reprova a conferência', cmp.rc === 1 && /\/home: antes 302, depois 500/.test(cmp.out), cmp.out);
  grava(c.srv, 'storage/framework/down', '{}');
  const r = await c.volta({ SUBIU: 'sim' });
  check('RELEASE: rota quebrada com /login bom → volta', r.volta === 'feita' && r.head === c.A, r.out);
  const cmp2 = await c.roda(`ESPERA_ROTA=0 bash ${DEPLOY}/rotas.sh compara ${c.SITE} ${c.antes}`);
  check('RELEASE: depois da volta as rotas respondem como antes', cmp2.rc === 0, cmp2.out);
  await c.fecha();
}
{ // 7. quando não há para onde voltar
  const c = await cenario({ quebra: true });
  for (const [nome, env] of [['site já fora do ar antes', { SADIO_ANTES: 'nao' }], ['sem ponto guardado', { ANTERIOR: '' }], ['desligada pela variável', { LIGADA: 'nao' }], ['mesmo commit', { ANTERIOR: c.B }]]) {
    const r = await c.volta(env);
    check(`BITE: ${nome} → recusa sem mexer`, r.volta === 'recusada' && r.head === c.B, r.out);
  }
  writeFileSync(join(c.raiz, 'home/deploy-volta/sha'), 'x');
  const r = await c.volta();
  check('BITE: ponto guardado de outro commit → recusa sem mexer', r.volta === 'recusada' && r.head === c.B, r.out);
  await c.fecha();
}
{ // 8. volta que não termina não se declara feita
  const c = await cenario({ quebra: true });
  writeFileSync(join(c.raiz, 'bin/composer'), '#!/usr/bin/env bash\nexit 1\n');
  const r = await c.volta();
  check('BITE: composer falha no meio → "falhou", site segue em maintenance', r.volta === 'falhou' && existsSync(join(c.srv, 'storage/framework/down')), r.out);
  await c.fecha();
}

// ── conferidor de migrations ──
const dir = mkdtempSync(join(tmpdir(), 'mig-'));
const aditiva = (corpo) => {
  const f = join(dir, 'm.php'); writeFileSync(f, `<?php return new class { public function up(): void { ${corpo} } public function down(): void { Schema::drop('x'); } };`);
  try { execFileSync(PHP, [join(DEPLOY, 'migrations-aditivas.php'), f], { stdio: 'pipe' }); return true; } catch (e) { return e.status === 3 ? false : `rc ${e.status}`; }
};
const T = (x) => `Schema::table('t', function (Blueprint $t) { ${x} });`;
for (const [nome, corpo, esperado] of [
  ['tabela nova com FK e unique', `if (! Schema::hasTable('t')) { Schema::create('t', function (Blueprint $t) { $t->id(); $t->string('a'); $t->unique('a'); $t->foreign('b')->references('id')->on('c'); }); }`, true],
  ['coluna nullable, com default, timestamps e índice', T(`$t->string('a')->nullable()->after('b'); $t->boolean('c')->default(false); $t->softDeletes(); $t->index('a');`), true],
  ['nullable dentro de if hasColumn', T(`if (! Schema::hasColumn('t', 'a')) { $t->date('a')->nullable(); }`), true],
  ['coluna obrigatória sem default', T(`$t->string('a');`), false],
  ['change()', T(`$t->string('a')->nullable()->change();`), false],
  ['dropColumn', T(`$t->dropColumn('a');`), false],
  ['renameColumn', T(`$t->renameColumn('a', 'b');`), false],
  ['unique em tabela existente', T(`$t->unique('a');`), false],
  ['FK em tabela existente', T(`$t->foreign('a')->references('id')->on('b');`), false],
  ['Schema::drop', `Schema::dropIfExists('t');`, false],
  ['SQL cru', `DB::statement('ALTER TABLE t DROP a');`, false],
  ['grava dado', `DB::table('t')->update(['a' => 1]);`, false],
  ['método próprio', `$this->arruma();`, false],
  ['model', `Venda::query()->delete();`, false],
  ['drop escondido atrás de aditiva', T(`$t->string('a')->nullable();`) + `Schema::table('t', function ($t) { $t->dropIndex('x'); });`, false],
  ['closure guardada em variável', `$f = function ($t) { $t->dropColumn('a'); }; Schema::table('t', $f);`, false],
  ['arrow function', `Schema::table('t', fn ($t) => $t->dropColumn('a'));`, false],
  ['conexão própria', `Schema::connection('x')->table('t', function ($t) { $t->string('a')->nullable(); });`, false],
]) { const v = aditiva(corpo); check(`migration ${esperado ? 'aditiva' : 'NÃO aditiva'}: ${nome}`, v === esperado, String(v)); }

if (falhas) { console.error(`\n${falhas} falha(s)`); process.exit(1); }
console.log('\nOK: a volta automática volta quando deve e se recusa quando não deve.');
