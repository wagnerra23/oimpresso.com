#!/usr/bin/env node
// reprise-deploy.mjs: refaz em OUTRA máquina o deploy que parou porque o runner não alcança a Hostinger.
//
// Uso (deploy-reprise.yml): node scripts/deploy/reprise-deploy.mjs <run-id>
//   Env: GH_TOKEN (actions: write), GITHUB_REPOSITORY. DRY_RUN=1 só imprime a decisão.
//
// Só refaz quando a falha é EXATAMENTE o passo da sonda (`Rota até a Hostinger`), que roda antes do
// maintenance: o site não foi tocado, então repetir é seguro. Qualquer outra falha continua vermelha
// esperando gente. Teto de 3 tentativas.
//
// Não refaz quando já existe deploy mais novo vivo ou concluído com sucesso: ele leva este código
// junto. E refazer o velho seria pior que inútil, porque a concurrency `deploy-production` guarda UM
// pendente e o que entra por último cancela o que esperava.

import { pathToFileURL } from 'node:url';

export const PASSO_SONDA = 'Rota até a Hostinger';
export const MAX_TENTATIVAS = 3;

/** Decide a reprise. Função pura, é o que o deploy-reprise.test.mjs trava. */
export function decidir({ run, jobs, maisNovos }) {
  if (run.conclusion !== 'failure') return { refazer: false, motivo: `run terminou ${run.conclusion}` };
  const vermelhos = jobs.filter((j) => j.conclusion === 'failure');
  if (vermelhos.length === 0) return { refazer: false, motivo: 'nenhum job com falha na resposta da API' };
  for (const j of vermelhos) {
    const passos = (j.steps || []).filter((s) => s.conclusion === 'failure').map((s) => s.name);
    if (passos.length !== 1 || !passos[0].startsWith(PASSO_SONDA)) {
      return { refazer: false, motivo: `falha fora da sonda de rota: ${j.name} > ${passos.join(', ') || '(sem passo)'}` };
    }
  }
  if (run.run_attempt >= MAX_TENTATIVAS) return { refazer: false, motivo: `teto de ${MAX_TENTATIVAS} tentativas` };
  const vivo = maisNovos.find((r) => r.status !== 'completed' || r.conclusion === 'success');
  if (vivo) return { refazer: false, motivo: `o deploy ${vivo.id} é mais novo e leva este código` };
  return { refazer: true, motivo: `rota bloqueada na tentativa ${run.run_attempt}` };
}

async function api(caminho, method = 'GET') {
  const r = await fetch(`https://api.github.com/repos/${process.env.GITHUB_REPOSITORY}/${caminho}`, {
    method,
    headers: { authorization: `Bearer ${process.env.GH_TOKEN}`, accept: 'application/vnd.github+json' },
  });
  if (!r.ok) throw new Error(`${method} ${caminho}: HTTP ${r.status}`);
  return method === 'GET' ? r.json() : null;
}

async function main() {
  const id = process.argv[2];
  if (!/^\d+$/.test(id || '')) { console.error('uso: reprise-deploy.mjs <run-id>'); process.exit(2); }
  const run = await api(`actions/runs/${id}`);
  const { jobs } = await api(`actions/runs/${id}/jobs?filter=latest&per_page=50`);

  // Deploys dos commits que o main ganhou DEPOIS deste. Busca por SHA: a listagem do workflow já
  // serviu retrato de semanas atrás (ver aguardar-deploy.mjs).
  const { commits } = await api(`compare/${run.head_sha}...main`);
  const maisNovos = [];
  for (const c of commits.slice(-30)) {
    const { workflow_runs: runs } = await api(`actions/runs?head_sha=${c.sha}&per_page=100`);
    maisNovos.push(...runs.filter((r) => r.path.endsWith('/deploy.yml') && r.id !== run.id));
  }

  const d = decidir({ run, jobs, maisNovos });
  console.log(`${d.refazer ? 'REFAZER' : 'NÃO REFAZER'}: ${d.motivo}`);
  if (d.refazer && !process.env.DRY_RUN) await api(`actions/runs/${id}/rerun-failed-jobs`, 'POST');
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  main().catch((e) => { console.error(`::error::${e.message}`); process.exit(1); });
}
