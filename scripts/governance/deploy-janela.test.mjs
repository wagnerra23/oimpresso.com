#!/usr/bin/env node
// Contrato da troca com o site fechado: scripts/deploy/{autoload-prepara-remoto,janela-remota,janela}.sh.
// Monta um "origin" e um "servidor" em git de verdade e um site HTTP que responde conforme o que
// está nesse servidor, e roda os scripts como o deploy.yml roda. De mentira só o `php artisan`, o
// caches.php e o `composer`; o verify-classmap.php roda no PHP real.
// Roda: node scripts/governance/deploy-janela.test.mjs
import { execFileSync, spawn } from 'node:child_process';
import { chmodSync, existsSync, mkdirSync, mkdtempSync, readFileSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';

const DEPLOY = resolve('scripts/deploy');
const git = (cwd, ...a) => execFileSync('git', a, { cwd, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
const PHP = execFileSync('bash', ['-c', 'command -v php'], { encoding: 'utf8' }).trim();
let falhas = 0;
const check = (nome, ok, extra = '') => { console.log(`${ok ? '✓' : '✗'} ${nome}`); if (!ok) { falhas++; if (extra) console.log(extra); } };
const grava = (base, arq, txt) => { mkdirSync(join(base, arq, '..'), { recursive: true }); writeFileSync(join(base, arq), txt); };
const mapa = (classes) => `<?php return [${classes.map((c) => `'${c}' => 'x',`).join('')}];`;

// A Hostinger não tem /dev/fd: `<(...)` e `>(...)` morrem lá e passam no runner (run 53067991425).
const semComentario = (arq) => readFileSync(join(DEPLOY, arq), 'utf8').split('\n').filter((l) => !l.trim().startsWith('#')).join('\n');
const usaDevFd = (txt) => /[<>]\(|\/dev\/fd/.test(txt);
for (const arq of ['autoload-prepara-remoto.sh', 'janela-remota.sh', 'bundles-remoto.sh']) check(`${arq}: não usa /dev/fd, que o servidor não tem`, !usaDevFd(semComentario(arq)));
check('MUTANTE: um `< <(...)` seria pego', usaDevFd('done < <(php x)'));

async function cenario({ kernel = 'App\\\\Velha', lockMuda, mutante } = {}) {
  const raiz = mkdtempSync(join(tmpdir(), 'janela-'));
  const origem = join(raiz, 'origem.git'); const dev = join(raiz, 'dev'); const srv = join(raiz, 'servidor'); const casa = join(raiz, 'home');
  mkdirSync(casa);
  execFileSync('git', ['init', '-q', '--bare', '-b', 'main', origem]);
  execFileSync('git', ['clone', '-q', origem, dev], { stdio: 'ignore' });
  for (const [k, v] of [['user.email', 't@t'], ['user.name', 't'], ['commit.gpgsign', 'false'], ['core.autocrlf', 'false']]) git(dev, 'config', k, v);
  const commit = (m) => { git(dev, 'add', '-A'); git(dev, 'commit', '-q', '-m', m); git(dev, 'push', '-q', 'origin', 'HEAD:main'); return git(dev, 'rev-parse', 'HEAD'); };
  grava(dev, '.gitignore', '/public/build-inertia\n/public/css\n/public/.deploy_incoming\n/storage\n/vendor\n/bootstrap/cache\n');
  grava(dev, 'composer.json', JSON.stringify({ autoload: { 'psr-4': { 'App\\': 'app/', 'Some\\': 'nao-existe/' }, files: ['app/helpers.php'] }, 'autoload-dev': { 'psr-4': { 'Tests\\': 'tests/' } } }));
  grava(dev, 'composer.lock', 'lock-A'); grava(dev, 'app/helpers.php', '<?php'); grava(dev, 'app/Velha.php', '<?php'); grava(dev, 'tests/T.php', '<?php');
  grava(dev, 'bootstrap/app.php', '<?php');
  for (const f of ['verify-classmap.php', 'bundles-remoto.sh']) grava(dev, `scripts/deploy/${f}`, readFileSync(join(DEPLOY, f), 'utf8'));
  grava(dev, 'scripts/deploy/caches.php', '<?php // de mentira');
  const A = commit('A');
  execFileSync('git', ['clone', '-q', '-c', 'core.autocrlf=false', origem, srv], { stdio: 'ignore' });
  grava(srv, 'vendor/autoload.php', 'auto-A'); grava(srv, 'vendor/acme/pacote/P.php', 'P');
  grava(srv, 'vendor/composer/installed.json', 'instalado-A'); grava(srv, 'vendor/composer/installed.php', 'inst');
  grava(srv, 'vendor/composer/autoload_classmap.php', mapa(['App\\\\Velha'])); grava(srv, 'vendor/composer/include_paths.php', 'sobra');
  grava(srv, 'public/build-inertia/manifest.json', '{"v":"A"}'); grava(srv, 'public/css/t.css', 'A');
  grava(srv, 'storage/oauth-private.key', 'k'); chmodSync(join(srv, 'storage/oauth-private.key'), 0o660);
  grava(srv, 'storage/app/opcache_reset_token', 'tok-secreto'); grava(srv, 'bootstrap/cache/x', '');
  grava(srv, 'public/.deploy_incoming/build-inertia/manifest.json', '{"v":"B"}');
  grava(srv, 'public/.deploy_incoming/ASSETS_OK', ''); grava(srv, 'public/.deploy_incoming/css/t.css', 'B');

  grava(dev, 'app/Nova.php', '<?php'); grava(dev, 'app/Http/Kernel.php', `<?php $m = [\\${kernel.replaceAll('\\\\', '\\')}::class];`);
  if (lockMuda) grava(dev, 'composer.lock', 'lock-B');
  const B = commit('B');

  // O composer de mentira mapeia app/*.php do diretório em que roda, e diz se o site estava aberto.
  const bin = join(raiz, 'bin'); const log = join(raiz, 'log');
  writeFileSync(log, '');
  grava(bin, 'composer', `#!/usr/bin/env bash
if [ -f ${srv}/storage/framework/down ]; then E=fechado; else E=aberto; fi
echo "composer $1 $E" >> ${log}
[ -f ${raiz}/COMPOSER_FALHA ] && exit 1
if [ "$1" = install ]; then echo "instalado-$(cat composer.lock)" > vendor/composer/installed.json; fi
{ printf '<?php return ['; for f in app/*.php; do b=$(basename "$f" .php); printf "'App\\\\\\\\%s' => 'x'," "$b"; done; printf '];'; [ -f ${raiz}/VAZA ] && printf '// %s' "$PWD"; } > vendor/composer/autoload_classmap.php
rm -f vendor/composer/include_paths.php
echo "auto-$(ls app/*.php | wc -l)" > vendor/autoload.php
exit 0
`);
  grava(bin, 'php', `#!/usr/bin/env bash
case "$1" in
  artisan) ;;
  scripts/deploy/caches.php) echo "caches" >> ${log}; [ -f ${raiz}/CAI_caches ] && exit 1; exit 0 ;;
  *) exec ${PHP} "$@" ;;
esac
echo "artisan $2 $(git rev-parse --short HEAD)" >> ${log}
[ -f ${raiz}/MORRE_$2 ] && kill -9 $PPID
[ -f ${raiz}/CAI_$2 ] && exit 1
case "$2" in
  down) mkdir -p storage/framework; for a in "$@"; do case "$a" in --secret=*) printf '%s' "\${a#--secret=}" > storage/framework/down ;; esac; done ;;
  up) rm -f storage/framework/down ;;
esac
exit 0
`);
  const ssh = join(raiz, 'ssh_exec.sh');
  writeFileSync(ssh, `#!/usr/bin/env bash\n[ -f ${raiz}/SEM_ROTA ] && exit 255\nHOME=${casa} PATH=${bin}:$PATH exec bash -c "$*"\n`);
  for (const f of [join(bin, 'php'), join(bin, 'composer'), ssh]) chmodSync(f, 0o755);

  const estado = { web500: false, global500: false, fora: false };
  const site = createServer((q, r) => {
    const manda = (c, b = '', h = {}) => { r.writeHead(c, h); r.end(b); };
    if (q.url.startsWith('/_ops_opcache')) { writeFileSync(log, `opcache ${q.url.endsWith('token=tok-secreto') ? 'ok' : 'token errado'}\n`, { flag: 'a' }); return manda(200, 'OPCACHE_RESET_OK\n'); }
    if (estado.fora) return manda(503);
    const down = join(srv, 'storage/framework/down');
    const novo = existsSync(join(srv, 'app/Nova.php'));
    const segredo = existsSync(down) ? readFileSync(down, 'utf8') : null;
    if (segredo && q.url === `/${segredo}` && estado.global500 && novo) return manda(500);
    if (segredo && q.url === `/${segredo}`) return manda(302, '', { 'set-cookie': `laravel_maintenance=${segredo}; path=/`, location: '/' });
    if (segredo && !(q.headers.cookie || '').includes(`laravel_maintenance=${segredo}`)) return manda(503);
    if (q.url === '/login' && segredo) writeFileSync(log, 'login pelo bypass\n', { flag: 'a' });
    manda((estado.web500 || estado.global500) && novo ? 500 : 200);
  });
  await new Promise((ok) => site.listen(0, '127.0.0.1', ok));
  const SITE = `http://127.0.0.1:${site.address().port}`;
  const roda = (cmd, env = {}, entrada) => new Promise((ok) => {
    const p = spawn('bash', ['-c', cmd], { env: { ...process.env, ...env } }); let out = '';
    p.stdout.on('data', (d) => { out += d; }); p.stderr.on('data', (d) => { out += d; });
    p.stdin.on('error', () => {}); if (entrada) p.stdin.write(readFileSync(entrada)); p.stdin.end();
    p.on('close', (rc) => ok({ rc, out }));
  });
  // Mutante: os mesmos scripts, com um trecho trocado. Trecho que não existe mais é erro do teste.
  let pasta = DEPLOY;
  if (mutante) {
    pasta = join(raiz, 'mutante'); mkdirSync(pasta);
    for (const f of ['autoload-prepara-remoto.sh', 'janela-remota.sh', 'janela.sh']) {
      let t = readFileSync(join(DEPLOY, f), 'utf8');
      if (f === mutante[0]) { if (!t.includes(mutante[1])) throw new Error(`mutante sem alvo: ${mutante[1]}`); t = t.replace(mutante[1], mutante[2]); }
      writeFileSync(join(pasta, f), t);
    }
  }
  const prepara = () => roda(`${ssh} "cd ${srv} && git fetch -q origin && bash -s -- ${B}"`, {}, join(pasta, 'autoload-prepara-remoto.sh'));
  const janela = async (env = {}) => {
    const saida = join(raiz, 'output'); writeFileSync(saida, '');
    const r = await roda(`bash ${pasta}/janela.sh`, { SSH_EXEC: ssh, RDIR: srv, SITE, SHA: B, SEGREDO: 'segredo123', MIGRA: 'sim', INSTALA: 'nao', EXTRA: '', GITHUB_OUTPUT: saida, GITHUB_STEP_SUMMARY: '/dev/null', ...env });
    return { ...r, ...Object.fromEntries(readFileSync(saida, 'utf8').trim().split('\n').map((l) => l.split('='))) };
  };
  return { raiz, srv, casa, A, B, estado, prepara, janela, le: (f) => readFileSync(join(srv, f), 'utf8'), log: () => readFileSync(log, 'utf8'),
    liga: (f) => writeFileSync(join(raiz, f), ''), head: () => git(srv, 'rev-parse', 'HEAD'), fechado: () => existsSync(join(srv, 'storage/framework/down')),
    fecha: () => new Promise((ok) => { site.closeAllConnections(); site.close(ok); }) };
}

{ // 1. caminho normal
  const c = await cenario({ kernel: 'App\\\\Nova' });
  const p = await c.prepara();
  check('RELEASE: preparo termina com o site aberto e sem mexer no que está no ar', p.rc === 0 && c.head() === c.A && c.le('vendor/autoload.php') === 'auto-A' && !c.le('vendor/composer/autoload_classmap.php').includes('Nova') && existsSync(join(c.srv, 'vendor/composer/include_paths.php')), p.out);
  const r = await c.janela(); const l = c.log();
  check('RELEASE: a troca publica o commit e abre o site', r.rc === 0 && c.head() === c.B && !c.fechado() && r.subiu === 'sim' && r.entrou === 'sim' && r.parou === '', r.out);
  check('RELEASE: nenhum composer roda com o site fechado', /composer dump-autoload aberto/.test(l) && !/composer .* fechado/.test(l), l);
  check('RELEASE: o autoload no ar é o do commit novo, e o arquivo que sobrou sai', c.le('vendor/composer/autoload_classmap.php').includes('Nova') && !existsSync(join(c.srv, 'vendor/composer/include_paths.php')) && c.le('vendor/acme/pacote/P.php') === 'P');
  const ordem = ['artisan down', 'artisan about', 'artisan migrate', 'caches', 'opcache ok', 'login pelo bypass', 'artisan up'].map((x) => l.indexOf(x));
  check('RELEASE: fecha → boot → migrate → caches → OPcache → /login pelo bypass → abre', ordem.every((v, i) => v >= 0 && (i === 0 || v > ordem[i - 1])), l);
  check('RELEASE: bundles do build novo e chave do Passport em 660', c.le('public/build-inertia/manifest.json').includes('B') && c.le('public/css/t.css') === 'B' && execFileSync('stat', ['-c', '%a', join(c.srv, 'storage/oauth-private.key')], { encoding: 'utf8' }).trim() === '660');
  check('RELEASE: o log diz quanto tempo o site ficou fechado e não traz segredo', /site fechado por \d+ s/.test(r.out) && !/tok-secreto|segredo123/.test(r.out), r.out);
  await c.fecha();
}
{ // 2. o preparo não serve: gera com o site fechado, como antes
  for (const [nome, estraga] of [
    ['sem preparo', async () => {}],
    ['preparo de outro commit', async (c) => { await c.prepara(); writeFileSync(join(c.casa, 'deploy-autoload/PRONTO'), `${c.A} x`); }],
    ['vendor trocado depois do preparo', async (c) => { await c.prepara(); writeFileSync(join(c.srv, 'vendor/composer/installed.json'), 'outro'); }],
  ]) {
    const c = await cenario({ kernel: 'App\\\\Nova' }); await estraga(c); const r = await c.janela();
    check(`RELEASE: ${nome} → autoload gerado com o site fechado, e publica`, r.rc === 0 && /composer dump-autoload fechado/.test(c.log()) && c.le('vendor/composer/autoload_classmap.php').includes('Nova'), r.out);
    await c.fecha();
  }
  const c = await cenario(); c.liga('VAZA'); const p = await c.prepara();
  check('BITE: autoload que aponta para o diretório ao lado não fica PRONTO', p.rc !== 0 && !existsSync(join(c.casa, 'deploy-autoload/PRONTO')), p.out);
  await c.fecha();
}
{ // 3. composer.lock mudou
  const c = await cenario({ lockMuda: true }); const p = await c.prepara();
  check('BITE: com o composer.lock mudado o preparo se recusa', p.rc !== 0 && !existsSync(join(c.casa, 'deploy-autoload/PRONTO')), p.out);
  const r = await c.janela({ INSTALA: 'sim' });
  check('RELEASE: composer.lock mudado → composer install com o site fechado', r.rc === 0 && /composer install fechado/.test(c.log()) && c.le('vendor/composer/installed.json').includes('lock-B'), r.out);
  await c.fecha();
}
{ // 4. cada conferência segura o site fechado e diz onde parou
  for (const [nome, prepara, etapa, migrou] of [
    ['classe do boot fora do mapa', { kernel: 'App\\\\NaoExiste' }, 'classmap', 'nao'],
    ['artisan não boota', 'CAI_about', 'console', 'nao'],
    ['migrate falha', 'CAI_migrate', 'migrate', 'sim'],
    ['caches falham', 'CAI_caches', 'caches', 'sim'],
    ['/login dá 500 no PHP web', 'web500', 'web', 'sim'],
    ['middleware global estoura e o bypass dá 500', 'global500', 'web', 'sim'],
  ]) {
    const c = await cenario(typeof prepara === 'object' ? prepara : {});
    if (typeof prepara === 'string' && prepara in c.estado) c.estado[prepara] = true; else if (typeof prepara === 'string') c.liga(prepara);
    await c.prepara(); const r = await c.janela();
    check(`BITE: ${nome} → para em "${etapa}", site fechado, migrou=${migrou}`, r.rc !== 0 && r.parou === etapa && r.migrou === migrou && r.subiu === 'nao' && r.entrou === 'sim' && c.fechado(), r.out);
    await c.fecha();
  }
}
{ // 5. a conexão cai
  const c = await cenario(); c.liga('SEM_ROTA'); const r = await c.janela();
  check('BITE: sem rota até o servidor → nada foi tocado (entrou=nao)', r.rc !== 0 && r.entrou === 'nao' && c.head() === c.A, r.out);
  c.estado.fora = true; const r2 = await c.janela();
  check('BITE: sem rota e o site em 503 → entrou=sim, para a volta e o Failsafe agirem', r2.rc !== 0 && r2.entrou === 'sim', r2.out);
  await c.fecha();
  const d = await cenario(); d.liga('MORRE_about'); const r3 = await d.janela();
  check('BITE: caiu no meio, sem o FIM do servidor → migrou=sim na dúvida, e diz a etapa', r3.rc !== 0 && r3.entrou === 'sim' && r3.migrou === 'sim' && r3.parou === 'console', r3.out);
  await d.fecha();
}
{ // 6. opções do disparo manual
  const c = await cenario(); await c.prepara();
  const r = await c.janela({ MIGRA: 'nao', EXTRA: 'db:seed --class=X' });
  check('RELEASE: pular o migrate e rodar o artisan extra', r.rc === 0 && !/artisan migrate/.test(c.log()) && /artisan db:seed/.test(c.log()) && r.migrou === 'nao', r.out);
  await c.fecha();
}
{ // 7. mutantes: desfazer a proteção aparece
  const P = '[ "$(cat "$AO_LADO/PRONTO" 2>/dev/null)" = "$SHA $(md5sum < vendor/composer/installed.json | cut -d\' \' -f1)" ] || return 1';
  let c = await cenario({ kernel: 'App\\\\Nova', mutante: ['janela-remota.sh', P, 'true'] });
  await c.prepara(); writeFileSync(join(c.srv, 'vendor/composer/installed.json'), 'outro'); await c.janela();
  check('MUTANTE: sem conferir o PRONTO, usaria o mapa de outro vendor', !/composer dump-autoload fechado/.test(c.log())); await c.fecha();
  c = await cenario({ mutante: ['janela-remota.sh', '  gate_web\n', '  true\n'] }); c.estado.web500 = true; await c.prepara(); let r = await c.janela();
  check('MUTANTE: sem o gate web, o 500 iria ao ar', r.rc === 0 && !c.fechado()); await c.fecha();
  c = await cenario({ kernel: 'App\\\\NaoExiste', mutante: ['janela-remota.sh', '  php scripts/deploy/verify-classmap.php ||', '  true ||'] }); await c.prepara(); r = await c.janela();
  check('MUTANTE: sem o verify-classmap, a classe que falta passaria', r.rc === 0); await c.fecha();
}

if (falhas) { console.error(`\n${falhas} falha(s)`); process.exit(1); }
console.log('\nOK: a troca publica com o composer fora da janela, e cada conferência ainda segura o site.');
