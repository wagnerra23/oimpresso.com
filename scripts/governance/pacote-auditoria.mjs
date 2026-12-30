#!/usr/bin/env node
// pacote-auditoria.mjs — monta o pacote diário de auditoria com a colheita de JUnit que o casos-results-publish já faz
// (caminho: scripts/governance/pacote-auditoria.mjs · US-GOV-064)
//
// PARA QUE SERVE
// Quem audita o sistema de fora baixa o artifact `pacote-auditoria` do run e confere cada número
// na origem, sem depender do relatório de quem desenvolveu. O pacote diz, para cada frente de
// teste, de qual execução e de qual commit veio o resultado, qual digest o GitHub calculou para
// o artifact dela e o resumo por arquivo de teste. Traz também o estado das verificações do
// commit e a lista dos arquivos de critério com o identificador de conteúdo do git.
//
// O QUE NÃO FAZ
// Não julga nada e não tem parser próprio: as frentes vêm do junit-lanes.mjs e as contagens do
// scripts/tests/junit-summary.mjs. Não copia XML nem mensagem de falha (o repositório é público).
//
// PRIOR ART (§5 2026-08-12): a técnica tem nome, atestação in-toto com predicado de resultado de
// teste, e ferramenta madura, a Artifact Attestations do GitHub. Adotá-la é dependência nova e
// pede ADR; este script só organiza o que a plataforma já guarda (execução, artifact e digest).
//
// CONTRATO: exit 0 = pacote gravado · 2 = colheita vazia, nada gravado · 1 = não consegui medir
// (API, git ou saída ilegível), nada gravado. Não existe pacote pela metade (§5 2026-07-29).
//
// Uso:   node scripts/governance/pacote-auditoria.mjs --junit <pasta> --colheita <tsv> --out <pasta> [--sha <commit>]
// Teste: node scripts/governance/pacote-auditoria.test.mjs
import { execFileSync, spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { basename, dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const RAIZ = resolve(dirname(fileURLToPath(import.meta.url)), '..', '..');
const sha256 = (texto) => createHash('sha256').update(texto).digest('hex');
const J = (valor) => JSON.stringify(valor, null, 1) + '\n';
const git = (args, cwd) => execFileSync('git', args, { cwd, encoding: 'utf8', maxBuffer: 256 * 1024 * 1024 });

/**
 * Arquivos que decidem o que é aprovado: casos, testes, regras do CI, tolerâncias e a régua deste
 * pacote. Medido em 2026-12-30 no main (31.466 arquivos): a primeira versão da regra deixava de
 * fora 94 arquivos de e2e/ e __tests__/, 298 testes JS ao lado do código e 45 baselines fora de
 * governance/. Charter de tela não entra: é especificação, e o caso de uso é quem a cobra.
 */
export const CRITERIOS = {
  casos: /\.casos\.md$/,
  testes: /(^tests\/|^Modules\/[^/]+\/Tests\/|(^|\/)(e2e|__tests__)\/|\.(test|spec)\.m?[jt]sx?$)/,
  ci: /^\.github\/(workflows\/|actions\/|[^/]+\.list$|CODEOWNERS$)/,
  tolerancias: /(baseline[^/]*\.json$|quarantine[^/]*\.(list|txt|json)$|^scripts\/governance\/gates-registry\.json$|^scripts\/casos-test-results\.json$)/,
  configuracao: /(^phpunit\.xml|(^|\/)(vitest|playwright)[^/]*\.config\.[^/]+$)/,
  regua: /^scripts\/(governance\/(pacote-auditoria|junit-lanes)|tests\/junit-summary)\.mjs$/,
};
export const tipoDoCriterio = (caminho) => Object.keys(CRITERIOS).find((tipo) => CRITERIOS[tipo].test(caminho)) ?? null;

export class ColheitaVazia extends Error {}

/** Cada arquivo de critério do commit, com o identificador de conteúdo do git, em ordem de caminho. */
export function listarCriterios(sha, cwd = RAIZ) {
  return git(['ls-tree', '-r', '-z', sha], cwd).split('\0').filter(Boolean)
    .map((linha) => {
      const corte = linha.indexOf('\t');
      const [, objeto, blob] = linha.slice(0, corte).split(' ');
      const caminho = linha.slice(corte + 1);
      return { objeto, blob, caminho, tipo: tipoDoCriterio(caminho) };
    })
    .filter((e) => e.objeto === 'blob' && e.tipo)
    .sort((a, b) => (a.caminho < b.caminho ? -1 : 1));
}

/** Linhas `workflow<TAB>artifact<TAB>execução<TAB>conclusão` que o laço da colheita grava a cada download. */
export function lerColheita(arquivo) {
  if (!existsSync(arquivo)) return [];
  return readFileSync(arquivo, 'utf8').split(/\r?\n/).filter(Boolean).map((linha) => {
    const [workflow, artifact, run, conclusao] = linha.split('\t');
    if (!workflow || !artifact || !/^\d+$/.test(run ?? '')) throw new Error(`colheita ilegível: "${linha}"`);
    return { workflow, artifact, run: Number(run), conclusao: conclusao || '?' };
  });
}

/** Frentes que emitem JUnit, pelo dono da derivação. */
export function derivarFrentes(cwd = RAIZ) {
  return JSON.parse(execFileSync(process.execPath, ['scripts/governance/junit-lanes.mjs', '--json'], { cwd, encoding: 'utf8' }));
}

/** Resumo por arquivo de teste, pelo dono do parse. XML ausente ou incoerente vira motivo, nunca zero. */
export function resumirJunit(xml, cwd = RAIZ) {
  const tmp = mkdtempSync(join(tmpdir(), 'pacote-auditoria-'));
  const out = join(tmp, 'resumo.json');
  try {
    const env = { ...process.env };
    delete env.GITHUB_STEP_SUMMARY; // o resumo de cada XML não é assunto do resumo do job
    const r = spawnSync(process.execPath, ['scripts/tests/junit-summary.mjs', xml, '--out', out], { cwd, env, encoding: 'utf8' });
    if (r.status === 0 && existsSync(out)) {
      const texto = readFileSync(out, 'utf8');
      return { ok: true, texto, resumo: JSON.parse(texto) };
    }
    return { ok: false, motivo: (r.stderr || '').trim().split('\n').pop() || `junit-summary saiu ${r.status}` };
  } finally {
    rmSync(tmp, { recursive: true, force: true });
  }
}

/** Uma consulta à API do GitHub: um valor por linha da saída do filtro. Falha da chamada não vira lista vazia. */
export function apiGh(caminho, filtro) {
  const saida = execFileSync('gh', ['api', '--paginate', caminho, '--jq', filtro], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 });
  return saida.split('\n').filter(Boolean).map((linha) => JSON.parse(linha));
}

function lerVerificacoes(api, repo, sha, agora) {
  const linhas = api(`repos/${repo}/commits/${sha}/check-runs?per_page=100`,
    '.total_count, (.check_runs[] | {nome: .name, estado: .status, conclusao: .conclusion, url: .html_url, inicio: .started_at, fim: .completed_at})');
  const total = linhas.find((l) => typeof l === 'number');
  const lista = linhas.filter((l) => l && typeof l === 'object').sort((a, b) => (a.nome < b.nome ? -1 : 1));
  // §5 2026-08-13: listagem paginada só vale como inventário se bater com o total que a API declara.
  if (typeof total !== 'number' || lista.length !== total) {
    throw new Error(`verificações do commit: a API declara ${total} e vieram ${lista.length}`);
  }
  const por_estado = {};
  for (const v of lista) por_estado[v.conclusao ?? v.estado] = (por_estado[v.conclusao ?? v.estado] ?? 0) + 1;
  return { commit: sha, capturado_em: agora.toISOString(), total, por_estado, lista };
}

/** Uma execução pode publicar vários artifacts: a lista é lida uma vez por execução e o artifact é achado pelo nome. */
function origemDoArtifact(api, repo, linha, listas) {
  if (!listas.has(linha.run)) {
    listas.set(linha.run, api(`repos/${repo}/actions/runs/${linha.run}/artifacts?per_page=100`,
      '.artifacts[] | {nome: .name, digest, bytes: .size_in_bytes, expira_em: .expires_at, commit: .workflow_run.head_sha}'));
  }
  const lista = listas.get(linha.run);
  const achado = lista.find((a) => a.nome === linha.artifact);
  if (!achado) throw new Error(`execução ${linha.run}: o artifact "${linha.artifact}" não está entre os ${lista.length} que a API lista`);
  return achado;
}

/** Dois XML com o mesmo nome se sobrescrevem na pasta da colheita: o resultado de um passaria pelo do outro. */
function origensDuplicadas(frentes) {
  const vistos = new Set();
  return frentes.map((f) => basename(f.junit)).find((n) => vistos.size === vistos.add(n).size) ?? null;
}

function acharXml(pasta, nome) {
  const direto = join(pasta, nome);
  if (existsSync(direto) || !existsSync(pasta)) return direto;
  const fundo = readdirSync(pasta, { recursive: true }).find((p) => basename(String(p)) === nome);
  return fundo ? join(pasta, String(fundo)) : direto;
}

/** Mede tudo primeiro e só então grava. Qualquer medição que falhe lança, e nada vai para o disco. */
export function montar({ junitDir, colheita, outDir, repo, sha, cwd = RAIZ, api = apiGh, frentes = derivarFrentes(cwd), agora = new Date(), execucao = null }) {
  if (existsSync(outDir) && readdirSync(outDir).length > 0) throw new Error(`a pasta de saída não está vazia: ${outDir}`);
  const linhas = lerColheita(colheita);
  if (linhas.length === 0) throw new ColheitaVazia('colheita vazia: nenhuma frente foi baixada');
  const porChave = new Map(linhas.map((l) => [`${l.workflow}:${l.artifact}`, l]));
  if (origensDuplicadas(frentes)) throw new Error(`duas frentes derivadas gravam o mesmo arquivo: ${origensDuplicadas(frentes)}`);
  const estranha = [...porChave.keys()].find((k) => !frentes.some((f) => `${f.workflow}:${f.artifact}` === k));
  if (estranha) throw new Error(`a colheita traz uma frente que a derivação não conhece: ${estranha}`);

  // Uma linha por arquivo de resultado: um artifact pode trazer mais de um XML (verticais-pest traz dois).
  const arquivos = new Map();
  const listas = new Map();
  const tabela = frentes.map((f) => {
    const arquivo = basename(f.junit);
    const linha = porChave.get(`${f.workflow}:${f.artifact}`);
    if (!linha) return { workflow: f.workflow, artifact: f.artifact, arquivo, colhida: false };
    const origem = origemDoArtifact(api, repo, linha, listas);
    const registro = {
      workflow: f.workflow, artifact: f.artifact, arquivo, colhida: true,
      execucao: { id: linha.run, url: `https://github.com/${repo}/actions/runs/${linha.run}`, conclusao: linha.conclusao, commit: origem.commit },
      origem: { digest: origem.digest, bytes: origem.bytes, expira_em: origem.expira_em },
      testes: null,
    };
    if (f.via !== 'junit') return { ...registro, formato: f.via };
    const r = resumirJunit(resolve(acharXml(junitDir, arquivo)), cwd);
    if (!r.ok) return { ...registro, resumo_invalido: r.motivo };
    const resumo = `resumos/${arquivo.replace(/\.xml$/, '')}.json`;
    arquivos.set(resumo, r.texto);
    const t = r.resumo.totals;
    return { ...registro, resumo, testes: { total: r.resumo.n_testcases, passaram: t.passed, falharam: t.failed, erros: t.errors, pulados: t.skipped, assercoes: t.assertions, coerente: r.resumo.coherent } };
  });

  const verificacoes = lerVerificacoes(api, repo, sha, agora);
  const criterios = listarCriterios(sha, cwd);
  if (criterios.length === 0) throw new Error('nenhum arquivo de critério no commit: a regra de seleção não casou com nada');
  const por_tipo = {};
  for (const c of criterios) por_tipo[c.tipo] = (por_tipo[c.tipo] ?? 0) + 1;
  arquivos.set('frentes.json', J(tabela));
  arquivos.set('verificacoes.json', J(verificacoes));
  arquivos.set('criterios.txt', criterios.map((c) => `${c.blob} ${c.caminho}`).join('\n') + '\n');

  const nome = (f) => `${f.workflow}:${f.arquivo}`;
  const colhidas = tabela.filter((f) => f.colhida);
  const indice = {
    schema: 'pacote-auditoria/v1',
    repositorio: repo,
    commit: { sha, arvore: git(['rev-parse', `${sha}^{tree}`], cwd).trim(), data: git(['log', '-1', '--format=%cI', sha], cwd).trim() },
    gerado_em: agora.toISOString(),
    gerado_por: execucao,
    frentes: {
      derivadas: tabela.length,
      colhidas: colhidas.length,
      nao_colhidas: tabela.filter((f) => !f.colhida).map(nome),
      do_mesmo_commit: colhidas.filter((f) => f.execucao.commit === sha).length,
      resumo_invalido: colhidas.filter((f) => f.resumo_invalido).map(nome),
    },
    verificacoes: { total: verificacoes.total, por_estado: verificacoes.por_estado },
    criterios: { arquivos: criterios.length, por_tipo, sha256: sha256(arquivos.get('criterios.txt')) },
    arquivos: Object.fromEntries([...arquivos.keys()].sort().map((k) => [k, sha256(arquivos.get(k))])),
  };
  arquivos.set('pacote.json', J(indice));
  arquivos.set('LEIA-ME.md', leiaMe(indice));

  for (const [relativo, texto] of arquivos) {
    const destino = join(outDir, relativo);
    mkdirSync(dirname(destino), { recursive: true });
    writeFileSync(destino, texto);
  }
  return indice;
}

/** O que o pacote mediu e quanto. Não traz veredito: quem lê decide. */
export function relatorio(i) {
  const f = i.frentes;
  const estados = Object.entries(i.verificacoes.por_estado).sort().map(([k, n]) => `${k} ${n}`).join(' · ');
  return [
    `Pacote de auditoria · ${i.repositorio} @ ${i.commit.sha.slice(0, 12)}`,
    `Frentes: ${f.colhidas} colhidas de ${f.derivadas} derivadas · ${f.do_mesmo_commit} com resultado deste commit`,
    `Não colhidas (${f.nao_colhidas.length}): ${f.nao_colhidas.join(', ') || 'nenhuma'}`,
    `Resumo ilegível (${f.resumo_invalido.length}): ${f.resumo_invalido.join(', ') || 'nenhum'}`,
    `Verificações do commit: ${i.verificacoes.total} (${estados || 'nenhuma'})`,
    `Critérios: ${i.criterios.arquivos} arquivos · sha256 ${i.criterios.sha256}`,
  ].join('\n');
}

function leiaMe(i) {
  const origem = i.gerado_por ? `pela execução ${i.gerado_por.url}` : 'FORA do CI, numa execução local';
  return `# Pacote de auditoria · ${i.repositorio} @ ${i.commit.sha.slice(0, 12)}

Gerado em ${i.gerado_em} ${origem}.
Aqui só há contagem, caminho e identificador. Nenhum número precisa ser aceito: todos se conferem na origem.

| Arquivo | O que traz | Como conferir |
| --- | --- | --- |
| \`pacote.json\` | Índice e o sha256 de cada arquivo do pacote | \`sha256sum\` |
| \`frentes.json\` | Cada frente de teste: execução, commit, digest do artifact e totais | \`gh api repos/${i.repositorio}/actions/runs/<id>/artifacts\` devolve o mesmo digest |
| \`resumos/\` | Resumo por arquivo de teste, feito pelo \`junit-summary\` | Baixe o artifact da frente e rode \`node scripts/tests/junit-summary.mjs <xml>\` |
| \`verificacoes.json\` | Estado de cada verificação do commit na hora da captura | \`gh api repos/${i.repositorio}/commits/${i.commit.sha}/check-runs\` |
| \`criterios.txt\` | \`<blob> <caminho>\` de cada arquivo de critério no commit | \`git ls-tree -r ${i.commit.sha}\` |

${relatorio(i)}

Cada frente só publica resultado quando o commit toca a área dela. Por isso o commit de cada resultado está em \`frentes.json\` e nem sempre é o do pacote.
Frente não colhida não tem resultado aqui: não rodou nas últimas execuções ou o artifact expirou.
O XML bruto fica no artifact da frente, que expira na data do campo \`expira_em\`.
`;
}

function main() {
  const args = process.argv.slice(2);
  const opt = (nome) => (args.includes(nome) ? args[args.indexOf(nome) + 1] : null);
  const [junitDir, colheita, outDir] = [opt('--junit'), opt('--colheita'), opt('--out')];
  const repo = opt('--repo') || process.env.GITHUB_REPOSITORY;
  if (!junitDir || !colheita || !outDir || !repo) {
    console.log('pacote NÃO gerado: uso: --junit <pasta> --colheita <tsv> --out <pasta> [--sha <commit>] [--repo <dono/nome>]');
    process.exit(1);
  }
  const e = process.env;
  const execucao = e.GITHUB_RUN_ID
    ? { id: Number(e.GITHUB_RUN_ID), url: `${e.GITHUB_SERVER_URL}/${repo}/actions/runs/${e.GITHUB_RUN_ID}`, evento: e.GITHUB_EVENT_NAME, workflow: e.GITHUB_WORKFLOW }
    : null;
  try {
    const sha = git(['rev-parse', `${opt('--sha') || 'HEAD'}^{commit}`], RAIZ).trim();
    console.log(relatorio(montar({ junitDir, colheita, outDir: resolve(outDir), repo, sha, execucao })));
  } catch (erro) {
    if (erro instanceof ColheitaVazia) {
      console.log(`pacote NÃO gerado: ${erro.message}`);
      process.exit(2);
    }
    console.log(`pacote NÃO gerado: não consegui medir. ${String(erro.message).split('\n')[0]}`);
    process.exit(1);
  }
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) main();
