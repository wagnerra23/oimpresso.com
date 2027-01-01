#!/usr/bin/env node
// Prova da sonda de rota (scripts/deploy/sonda-rota.sh), da reprise (scripts/deploy/reprise-deploy.mjs)
// e da ligação das duas no deploy.yml. A sonda roda DE VERDADE contra portas locais, abertas e fechadas.
import { spawn } from 'node:child_process';
import { readFileSync } from 'node:fs';
import http from 'node:http';
import net from 'node:net';
import { resolve } from 'node:path';
import { decidir, MAX_TENTATIVAS, PASSO_SONDA } from '../deploy/reprise-deploy.mjs';

let fails = 0;
const check = (nome, ok, det = '') => { console.log(`${ok ? '✓' : '✗'} ${nome}${!ok && det ? ` [${det}]` : ''}`); if (!ok) fails++; };

// ── Sonda contra rede real ───────────────────────────────────────────────────
const ouvir = (srv) => new Promise((r) => srv.listen(0, '127.0.0.1', () => r(srv.address().port)));
const portaFechada = async () => { const s = net.createServer(); const p = await ouvir(s); await new Promise((r) => s.close(r)); return p; };
const sonda = (env) => new Promise((r) => {
  const p = spawn('bash', [resolve('scripts/deploy/sonda-rota.sh')], { env: { ...process.env, NO_PROXY: '*', no_proxy: '*', SONDA_TENTATIVAS: '2', SONDA_TIMEOUT: '2', ...env } });
  let saida = ''; p.stdout.on('data', (d) => { saida += d; }); p.stderr.on('data', (d) => { saida += d; });
  p.on('close', (code) => r({ code, saida }));
});

let status = 200;
const web = http.createServer((_, res) => { res.statusCode = status; res.end(); });
const tcp = net.createServer((c) => c.end());
const [pWeb, pTcp, pMorta] = [await ouvir(web), await ouvir(tcp), await portaFechada()];
const VIVO = `http://127.0.0.1:${pWeb}/login`; const MORTO = `http://127.0.0.1:${pMorta}/login`;

check('RELEASE: site respondendo 200 passa', (await sonda({ SONDA_URL: VIVO, SSH_HOST: '127.0.0.1', SSH_PORT: String(pMorta) })).code === 0);
status = 503;
check('RELEASE: 503 é rota viva (manutenção não é bloqueio)', (await sonda({ SONDA_URL: VIVO, SSH_HOST: '127.0.0.1', SSH_PORT: String(pMorta) })).code === 0);
check('RELEASE: HTTPS mudo com SSH aberto segue com o deploy', (await sonda({ SONDA_URL: MORTO, SSH_HOST: '127.0.0.1', SSH_PORT: String(pTcp) })).code === 0);
const bloq = await sonda({ SONDA_URL: MORTO, SSH_HOST: '127.0.0.1', SSH_PORT: String(pMorta) });
check('BITE: sem HTTPS e sem SSH, para com ROTA BLOQUEADA', bloq.code === 1 && /ROTA BLOQUEADA/.test(bloq.saida), `rc=${bloq.code}`);
check('BITE: sem SSH_HOST não finge que mediu', ![0].includes((await sonda({ SONDA_URL: VIVO, SSH_HOST: '', SSH_PORT: '1' })).code));
web.close(); tcp.close();

// ── Decisão da reprise ───────────────────────────────────────────────────────
const run = { id: 10, conclusion: 'failure', run_attempt: 1 };
const job = (...passos) => [{ name: 'Deploy L13', conclusion: 'failure', steps: [{ name: 'Checkout', conclusion: 'success' }, ...passos.map((name) => ({ name, conclusion: 'failure' }))] }];
const NOME = `${PASSO_SONDA} (texto livre)`;
const d = (x) => decidir({ run, jobs: job(NOME), maisNovos: [], ...x }).refazer;

check('RELEASE: parou na sonda, sem deploy mais novo: refaz', d({}));
check('RELEASE: deploy mais novo que falhou ou foi cancelado não segura a reprise', d({ maisNovos: [{ id: 11, status: 'completed', conclusion: 'cancelled' }, { id: 12, status: 'completed', conclusion: 'failure' }] }));
check('BITE: migrate vermelho nunca é refeito sozinho', !d({ jobs: job('Artisan migrate (se necessário)') }));
check('BITE: sonda e outro passo vermelhos juntos: não refaz', !d({ jobs: job(NOME, 'Failsafe') }));
check('BITE: falha sem passo identificado: não refaz', !d({ jobs: job() }));
check('BITE: resposta sem job vermelho: não refaz', !d({ jobs: [] }));
check(`BITE: para na tentativa ${MAX_TENTATIVAS}`, !d({ run: { ...run, run_attempt: MAX_TENTATIVAS } }));
check('BITE: deploy mais novo na fila não é cancelado pela reprise', !d({ maisNovos: [{ id: 11, status: 'queued', conclusion: null }] }));
check('BITE: deploy mais novo já publicado: não volta ao código velho', !d({ maisNovos: [{ id: 11, status: 'completed', conclusion: 'success' }] }));
check('BITE: run verde não é refeito', !d({ run: { ...run, conclusion: 'success' } }));

// ── Ligação no deploy.yml ────────────────────────────────────────────────────
const wf = readFileSync(resolve('.github/workflows/deploy.yml'), 'utf8').replace(/\r\n/g, '\n');
export function lacunas(texto) {
  const bloco = (id) => (texto.match(new RegExp(`\\n  ${id}:\\n[\\s\\S]*?(?=\\n  [a-z-]+:\\n|$)`)) || [''])[0];
  const faltam = [];
  for (const id of ['sync-light', 'deploy']) {
    const b = bloco(id);
    const iSonda = b.indexOf(`- name: ${PASSO_SONDA}`); const iSsh = b.indexOf('/tmp/ssh_exec.sh "'); const iDown = b.indexOf('name: Troca com o site fechado');
    if (iSonda < 0) faltam.push(`${id}: sem sonda`);
    else if (iSonda > iSsh || (iDown >= 0 && iSonda > iDown)) faltam.push(`${id}: sonda depois de tocar o servidor`);
    if (!/name: Apaga a chave SSH[\s\S]{0,200}?if: always\(\)[\s\S]{0,60}?rm -f ~\/\.ssh\/id_ed25519/.test(b)) faltam.push(`${id}: chave SSH fica na máquina`);
  }
  for (const id of ['build', 'sync-light', 'deploy']) {
    if (!bloco(id).includes(`runs-on: \${{ fromJSON(github.run_attempt == 1 && vars.DEPLOY_RUNNER || '"ubuntu-latest"') }}`)) faltam.push(`${id}: runs-on`);
  }
  return faltam;
}
const reais = lacunas(wf);
check('RELEASE: deploy.yml sonda antes de tocar o servidor e limpa a chave', reais.length === 0, reais.join('; '));
check('BITE: sem a sonda no job deploy, acusa', lacunas(wf.replace(/(\n  deploy:\n[\s\S]*?)- name: Rota até a Hostinger/, '$1- name: Outra coisa')).includes('deploy: sem sonda'));
check('BITE: sem limpar a chave, acusa', lacunas(wf.replaceAll('rm -f ~/.ssh/id_ed25519', 'true')).length === 2);
const rep = readFileSync(resolve('.github/workflows/deploy-reprise.yml'), 'utf8');
check('RELEASE: a reprise escuta o deploy pelo nome real', rep.includes(`workflows: ['${wf.match(/^name: (.+)$/m)[1]}']`));

console.log(fails ? `\n${fails} falha(s)` : '\nOK: sonda, reprise e ligação no deploy.');
process.exit(fails ? 1 : 0);
