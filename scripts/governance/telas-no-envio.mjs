#!/usr/bin/env node
/**
 * telas-no-envio — este envio precisa repetir os testes de tela?
 *
 * Por quê (medido em 2026-12-24): os testes de tela (visual-regression.yml e e2e-gate.yml) não
 * são obrigatórios e repetiam inteiros a cada reenvio de PR. Eram um terço dos minutos de
 * máquina da fila. A maioria dos reenvios só traz o main ou mexe em arquivo sem tela.
 *
 * Regra:
 *   1. PR que abre, reabre, sai do rascunho ou recebe a etiqueta `testar-telas` → roda.
 *   2. Reenvio → compara com o último envio deste PR em que a mesma suíte PASSOU. Roda se
 *      algum arquivo de tela DO PR mudou desde lá; senão pula.
 *   3. Nunca passou (foi cancelada, reprovou, nem começou) → roda. Pular um vermelho o
 *      esconderia, porque o envio novo ficaria verde sem ter medido.
 *   4. Qualquer erro ao decidir → roda.
 *
 * "Arquivo de tela" é o que o `ui-impact.mjs` classifica como impacto visual (dono da
 * semântica) mais o que só o E2E usa. O que entra pelo main não conta: quem cobre a soma é a
 * execução diária das duas suítes no main.
 *
 * "Passou em tal envio" é um artifact chamado `telas-ok-<suite>-pr-<n>`, gravado no fim da
 * suíte verde. A API devolve o `head_sha` do run que o subiu.
 *
 * Uso: node scripts/governance/telas-no-envio.mjs --suite=<nome>   (dentro do GitHub Actions)
 * Teste: node scripts/governance/telas-no-envio.test.mjs
 */
import { appendFileSync, readFileSync, realpathSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { classifyFile } from './ui-impact.mjs';

export const nomeMarca = (suite, pr) => `telas-ok-${suite}-pr-${pr}`;

const SO_E2E = /^(?:e2e\/|playwright\.config\.|database\/seeders\/Visreg|\.github\/workflows\/e2e-gate\.yml$)/;

/** `conteudo` só é lido para PHP: controller e rota contam quando renderizam tela. */
export function ehArquivoDeTela(path, conteudo = () => '') {
  if (SO_E2E.test(path)) return true;
  return classifyFile(path, /\.php$/i.test(path) ? conteudo(path) : '') !== null;
}

/** Do que a API devolve, o envio mais recente deste ramo em que a suíte passou. */
export function ultimoTestado(artifacts, ramo) {
  const validos = (artifacts ?? []).filter((a) => !a.expired
    && a.workflow_run?.head_sha && a.workflow_run.head_branch === ramo);
  validos.sort((a, b) => String(b.created_at).localeCompare(String(a.created_at)));
  return validos[0] ? { sha: validos[0].workflow_run.head_sha, run: validos[0].workflow_run.id } : null;
}

/**
 * Decisão pura. `buscarTestado` e `arquivosMudados` são injetados; se lançarem, roda.
 * `arquivosMudados(sha)` = arquivos do PR cujo conteúdo é outro desde `sha`.
 */
export function decidir({ evento, acao }, { buscarTestado, arquivosMudados, conteudo }) {
  if (evento !== 'pull_request') return { rodar: true, motivo: `evento ${evento}: roda sempre` };
  if (acao !== 'synchronize') return { rodar: true, motivo: `PR em "${acao}": roda a suíte inteira` };
  try {
    const testado = buscarTestado();
    if (!testado) return { rodar: true, motivo: 'esta suíte ainda não passou em nenhum envio deste PR' };
    const mudados = arquivosMudados(testado.sha);
    const telas = mudados.filter((f) => ehArquivoDeTela(f, conteudo));
    if (telas.length) {
      const lista = telas.slice(0, 5).join(', ') + (telas.length > 5 ? ` e mais ${telas.length - 5}` : '');
      return { rodar: true, motivo: `arquivo de tela mudou desde ${testado.sha.slice(0, 9)}: ${lista}`, testado };
    }
    return { rodar: false, motivo: `nenhum arquivo de tela deste PR mudou desde ${testado.sha.slice(0, 9)}, onde a suíte passou`, testado };
  } catch (e) {
    return { rodar: true, motivo: `não consegui comparar com o envio anterior (${String(e.message).split('\n')[0]}); na dúvida, roda` };
  }
}

const git = (args, cwd) => execFileSync('git', args, { cwd, encoding: 'utf8', maxBuffer: 256 * 1024 * 1024, stdio: ['ignore', 'pipe', 'pipe'] });
const linhas = (s) => s.split('\0').filter(Boolean);

/**
 * HEAD é o merge que o GitHub monta (1º pai = main, 2º = envio do PR). O que é do PR é
 * HEAD^1..HEAD; o que mudou desde o envio testado é testado..HEAD^2. Vale a interseção.
 */
export function mudadosDoPr(sha, cwd = process.cwd()) {
  if (!/^[0-9a-f]{40}$/.test(sha)) throw new Error('sha do envio testado inválido');
  const pais = git(['rev-list', '--parents', '-n1', 'HEAD'], cwd).trim().split(/\s+/).length - 1;
  if (pais !== 2) throw new Error('HEAD não é o merge do PR');
  try { git(['cat-file', '-e', `${sha}^{commit}`], cwd); } catch { git(['fetch', '--no-tags', '--depth=1', 'origin', sha], cwd); }
  const nomes = (a, b) => linhas(git(['diff', '--no-renames', '--name-only', '-z', a, b], cwd));
  const doPr = new Set(nomes('HEAD^1', 'HEAD'));
  return nomes(sha, 'HEAD^2').filter((f) => doPr.has(f));
}

/** Conteúdo no merge; arquivo apagado cai no main, para um controller removido ainda contar. */
function conteudoNoGit(path) {
  for (const ref of ['HEAD', 'HEAD^1']) {
    try { return git(['show', `${ref}:${path}`]); } catch { /* tenta o próximo */ }
  }
  return '';
}

function main() {
  const suite = process.argv.find((a) => a.startsWith('--suite='))?.slice(8);
  if (!/^[a-z0-9-]+$/.test(suite ?? '')) { console.error('uso: --suite=<nome>'); process.exit(2); }
  const evento = process.env.GITHUB_EVENT_NAME ?? '';
  const payload = JSON.parse(readFileSync(process.env.GITHUB_EVENT_PATH, 'utf8'));
  const pr = payload.pull_request;
  const marca = pr ? nomeMarca(suite, pr.number) : '';
  const repo = process.env.GITHUB_REPOSITORY;
  const r = decidir({ evento, acao: payload.action }, {
    buscarTestado: () => ultimoTestado(JSON.parse(execFileSync('gh',
      ['api', `repos/${repo}/actions/artifacts?name=${marca}&per_page=100`], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 })).artifacts, pr.head.ref),
    arquivosMudados: mudadosDoPr,
    conteudo: conteudoNoGit,
  });
  const anterior = r.testado ? `${process.env.GITHUB_SERVER_URL}/${repo}/actions/runs/${r.testado.run}` : '';
  const texto = `${r.rodar ? 'Roda' : 'Pula (não mediu neste envio)'}: ${r.motivo}.`
    + (r.rodar ? '' : ` Resultado e fotos: ${anterior}. Para repetir agora, ponha a etiqueta testar-telas no PR.`);
  console.log(texto);
  if (process.env.GITHUB_OUTPUT) appendFileSync(process.env.GITHUB_OUTPUT, `rodar=${r.rodar}\nmarca=${marca}\n`);
  if (process.env.GITHUB_STEP_SUMMARY) appendFileSync(process.env.GITHUB_STEP_SUMMARY, `${texto}\n`);
}

if (process.argv[1] && realpathSync(process.argv[1]) === realpathSync(fileURLToPath(import.meta.url))) main();
