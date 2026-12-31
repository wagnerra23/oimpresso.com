#!/usr/bin/env node
/**
 * sonda-producao.test: bite-test do passo "Health gate" do screen-smoke-after-merge.
 * Executa o `run:` extraído do YAML dos DOIS jobs, com `bash -e` (como o runner), contra 127.0.0.1.
 * Uso: node scripts/screen-smoke/sonda-producao.test.mjs
 */
import { spawn } from 'node:child_process';
import { readFileSync } from 'node:fs';
import http from 'node:http';

let falhas = 0;
const ok = (c, nome, det = '') => { console.log(`${c ? '✓' : '✗'} ${nome}${c ? '' : `\n${det}`}`); if (!c) falhas++; };

const wf = readFileSync('.github/workflows/screen-smoke-after-merge.yml', 'utf8').replace(/\r\n/g, '\n');
function passo(job) {
  const bloco = (wf.match(new RegExp(`\\n  ${job}:\\n[\\s\\S]*?(?=\\n  [a-z-]+:\\n|$)`)) || [''])[0];
  const p = bloco.split(/\n(?=      - )/).find((s) => s.includes('name: Health gate')) || '';
  const env = Object.fromEntries([...p.matchAll(/^          (SONDA_\w+): '(.*)'$/gm)].map((m) => [m[1], m[2]]));
  return { run: (p.match(/\n        run: (.+)/) || [])[1], env };
}

// Cada cenário é a fila de respostas; a última se repete. 0 = aceita a conexão e nunca responde.
const servidor = async (respostas) => {
  const fila = [...respostas];
  const srv = http.createServer((_, res) => {
    const s = fila.length > 1 ? fila.shift() : fila[0];
    if (s === 0) return;
    res.writeHead(s, { server: 'hcdn', 'set-cookie': 'sessao=NAO-VAZAR' });
    res.end();
  });
  await new Promise((r) => srv.listen(0, '127.0.0.1', r));
  return srv;
};

const rodar = async (p, respostas, extra = {}) => {
  const srv = await servidor(respostas);
  const r = await new Promise((fim) => {
    const c = spawn('bash', ['-e', '-c', p.run], { env: { ...process.env, NO_PROXY: '*', no_proxy: '*', ...p.env,
      SONDA_URL: `http://127.0.0.1:${srv.address().port}/login`,
      SONDA_TENTATIVAS: '2', SONDA_PAUSA: '0.2', SONDA_TIMEOUT: '3', SONDA_ESPERA_503: '60', ...extra } });
    let out = ''; c.stdout.on('data', (d) => { out += d; }); c.stderr.on('data', (d) => { out += d; });
    c.on('close', (rc) => fim({ rc, out }));
  });
  srv.closeAllConnections(); srv.close();
  return r;
};

for (const job of ['smoke', 'smoke-clientes']) {
  const p = passo(job);
  ok(p.run, `${job}: o passo Health gate existe`);
  if (!p.run) continue;
  // Cenários independentes, cada um com o seu servidor: rodam juntos.
  const [vivo, manut, presa, mudo, negado, misto] = await Promise.all([
    rodar(p, [200]),
    rodar(p, [503, 503, 503, 503, 200]),
    rodar(p, [503], { SONDA_ESPERA_503: '1' }),
    rodar(p, [0]),
    rodar(p, [403]),
    rodar(p, [0, 500]),
  ]);
  ok(vivo.rc === 0, `${job}: 200 passa`, vivo.out);
  ok(manut.rc === 0, `${job}: manutenção mais longa que as tentativas espera e passa`, manut.out);
  ok(presa.rc === 1 && /503 persistente/.test(presa.out), `${job}: 503 que não acaba reprova`, presa.out);
  ok(mudo.rc === 2 && /title=NÃO MEDIDO/.test(mudo.out) && !/ALERT/.test(mudo.out), `${job}: sem resposta é NÃO MEDIDO, sem acusar produção`, mudo.out);
  ok(/curl: \(28\)/.test(mudo.out) && !/HTTP 000000/.test(mudo.out), `${job}: o erro do curl aparece no log`, mudo.out);
  ok(negado.rc === 1 && /title=HTTP 403/.test(negado.out) && /server: hcdn/i.test(negado.out), `${job}: 403 reprova e mostra quem respondeu`, negado.out);
  ok(!/NAO-VAZAR/.test(negado.out), `${job}: cookie não vai para o log`, negado.out);
  ok(/ALERT smoke-clientes cliente=todos/.test(negado.out) === (job === 'smoke-clientes'), `${job}: prefixo ALERT só no job dos clientes`, negado.out);
  ok(misto.rc === 1 && /title=HTTP 500/.test(misto.out), `${job}: silêncio misturado com 500 não vira NÃO MEDIDO`, misto.out);
}
console.log(falhas ? `sonda-producao.test.mjs: ${falhas} FALHA(S)` : 'sonda-producao.test.mjs: OK');
process.exit(falhas ? 1 : 0);
