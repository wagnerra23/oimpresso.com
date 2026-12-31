#!/usr/bin/env node
// pacote-auditoria.test.mjs — bite-test do pacote de auditoria: o que não foi medido não vira zero nem vira pacote
// @covers-us US-GOV-064
// Uso: node scripts/governance/pacote-auditoria.test.mjs   (exit 1 se algum caso falhar)
import { execFileSync, spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, readdirSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { ColheitaVazia, derivarFrentes, montar, tipoDoCriterio } from './pacote-auditoria.mjs';

const RAIZ = dirname(dirname(dirname(fileURLToPath(import.meta.url))));
let fails = 0;
const check = (nome, ok, detalhe = '') => { console.log(`${ok ? '[OK]' : '[FAIL]'} ${nome}${ok ? '' : ` — ${detalhe}`}`); if (!ok) fails++; };
const git = (args) => execFileSync('git', args, { cwd: RAIZ, encoding: 'utf8' }).trim();
const SHA = git(['rev-parse', 'HEAD']);
const REPO = 'exemplo/repositorio';
const FALHA = 'TEXTO-DE-FALHA-QUE-NAO-PODE-SAIR';
const caso = (nome, extra = '/') => `      <testcase name="${nome}" file="tests/Feature/ExemploTest.php" assertions="${nome === 'pula' ? 0 : 2}" time="0.1"${extra === '/' ? '/>' : `>${extra}</testcase>`}`;
const xml = (casos, falhas = 0, pulados = 0) => `<?xml version="1.0" encoding="UTF-8"?>
<testsuites>
  <testsuite name="" tests="${casos.length}" assertions="9" errors="0" failures="${falhas}" skipped="${pulados}" time="0.3">
    <testsuite name="ExemploTest" file="tests/Feature/ExemploTest.php" tests="${casos.length}" assertions="9" errors="0" failures="${falhas}" skipped="${pulados}" time="0.3">
${casos.join('\n')}
    </testsuite>
  </testsuite>
</testsuites>
`;
const TRES = xml([caso('passa'), caso('falha', `<failure type="x">${FALHA}</failure>`), caso('pula', '<skipped/>')], 1, 1);
const UM = xml([caso('passa')]);
const frente = (workflow, artifact, arquivo = `${artifact}.xml`) => ({ workflow, artifact, via: 'junit', junit: `test-results/${arquivo}` });
// a-pest publica dois artifacts na MESMA execução, e um deles traz dois XML; b veio vazio; c não foi baixada.
const FRENTES = [frente('a-pest.yml', 'pest-a-junit'), frente('a-pest.yml', 'pest-a-junit', 'pest-a-junit-extra.xml'), frente('a-pest.yml', 'vitest-a-junit'),
  frente('b-pest.yml', 'pest-b-junit'), frente('c-pest.yml', 'pest-c-junit')];
const TSV = 'a-pest.yml\tpest-a-junit\t11\tsuccess\na-pest.yml\tvitest-a-junit\t11\tsuccess\nb-pest.yml\tpest-b-junit\t22\tfailure\n';
const XMLS = { 'pest-a-junit.xml': TRES, 'pest-a-junit-extra.xml': UM, 'vitest-a-junit.xml': UM, 'pest-b-junit.xml': '' };
const verificacoes = [
  { nome: 'Pest A', estado: 'completed', conclusao: 'success', url: 'u1', inicio: 'i', fim: 'f' },
  { nome: 'Smoke', estado: 'in_progress', conclusao: null, url: 'u2', inicio: 'i', fim: null },
];
const artifact = (nome, commit) => ({ nome, digest: `sha256:${nome}`, bytes: 10, expira_em: '2099-01-01T00:00:00Z', commit });
const ARTIFACTS = { 11: [artifact('pest-a-junit', SHA), artifact('vitest-a-junit', SHA)], 22: [artifact('pest-b-junit', 'outro-commit')] };
const apiBoa = (caminho) => (caminho.includes('/check-runs') ? [2, ...verificacoes] : ARTIFACTS[caminho.match(/runs\/(\d+)\/artifacts/)[1]]);

const pastas = [];
function cenario(tsv = TSV, xmls = XMLS) {
  const tmp = mkdtempSync(join(tmpdir(), 'pacote-auditoria-test-'));
  pastas.push(tmp);
  mkdirSync(join(tmp, 'test-results'));
  for (const [nome, texto] of Object.entries(xmls)) writeFileSync(join(tmp, 'test-results', nome), texto);
  writeFileSync(join(tmp, 'colheita.tsv'), tsv);
  return { junitDir: join(tmp, 'test-results'), colheita: join(tmp, 'colheita.tsv'), outDir: join(tmp, 'pacote') };
}
const tenta = (c, extra = {}) => {
  try { return { indice: montar({ ...c, repo: REPO, sha: SHA, frentes: FRENTES, api: apiBoa, agora: new Date('2026-12-30T12:00:00Z'), ...extra }) }; } catch (erro) { return { erro }; }
};
const semPacote = (c, r) => Boolean(r.erro) && !existsSync(c.outDir);

try {
  // ── colheita boa: o pacote sai, e cada número tem origem ─────────────────────────────
  const c = cenario();
  const r = tenta(c);
  check('colheita boa grava o pacote', Boolean(r.indice) && existsSync(join(c.outDir, 'pacote.json')), r.erro?.message);
  const ler = (nome) => readFileSync(join(c.outDir, nome), 'utf8');
  const [a, extra, vitest, b, naoColhida] = JSON.parse(ler('frentes.json'));
  const dono = JSON.parse(spawnSync(process.execPath, ['scripts/tests/junit-summary.mjs', join(c.junitDir, 'pest-a-junit.xml')], { cwd: RAIZ, encoding: 'utf8', env: { ...process.env, GITHUB_STEP_SUMMARY: '' } }).stdout);
  check('os totais da frente são os do dono do parse (junit-summary), por dois caminhos',
    a.testes.total === dono.n_testcases && a.testes.total === 3 && a.testes.passaram === 1 && a.testes.falharam === 1 && a.testes.pulados === 1 && a.testes.assercoes === dono.totals.assertions, JSON.stringify(a.testes));
  check('a frente traz execução, commit e digest do artifact de origem',
    a.execucao.id === 11 && a.execucao.commit === SHA && a.origem.digest === 'sha256:pest-a-junit' && a.execucao.url.endsWith('/actions/runs/11'));
  check('dois XML do mesmo artifact têm cada um o seu resumo, sem um gravar por cima do outro',
    extra.origem.digest === a.origem.digest && extra.resumo !== a.resumo && extra.testes.total === 1 && JSON.parse(ler(a.resumo)).n_testcases === 3 && JSON.parse(ler(extra.resumo)).n_testcases === 1);
  check('dois artifacts da mesma execução não trocam de digest', vitest.execucao.id === 11 && vitest.origem.digest === 'sha256:vitest-a-junit');
  check('XML vazio vira resumo ilegível, nunca "zero testes"', b.colhida === true && b.testes === null && Boolean(b.resumo_invalido), JSON.stringify(b));
  check('frente derivada e não baixada aparece como não colhida', naoColhida.colhida === false && r.indice.frentes.nao_colhidas.join() === 'c-pest.yml:pest-c-junit.xml');
  check('conta as frentes colhidas e quantas têm resultado do commit do pacote',
    r.indice.frentes.derivadas === 5 && r.indice.frentes.colhidas === 4 && r.indice.frentes.do_mesmo_commit === 3 && r.indice.frentes.resumo_invalido.join() === 'b-pest.yml:pest-b-junit.xml');
  const v = JSON.parse(ler('verificacoes.json'));
  check('verificação em andamento não é contada como sucesso', v.total === 2 && v.por_estado.success === 1 && v.por_estado.in_progress === 1, JSON.stringify(v.por_estado));
  const todos = readdirSync(c.outDir, { recursive: true }).map(String).filter((p) => statSync(join(c.outDir, p)).isFile());
  check('nenhum arquivo do pacote leva a mensagem de falha do teste', todos.length === 8 && todos.every((p) => !ler(p).includes(FALHA)), todos.join());
  check('o sha256 de cada arquivo no índice é o do arquivo gravado',
    Object.keys(r.indice.arquivos).length === 6 && Object.entries(r.indice.arquivos).every(([nome, soma]) => createHash('sha256').update(ler(nome)).digest('hex') === soma));
  const alvo = '.github/workflows/casos-results-publish.yml';
  check('a lista de critérios traz o identificador de conteúdo que o git dá', ler('criterios.txt').includes(`${git(['rev-parse', `HEAD:${alvo}`])} ${alvo}\n`));
  // um caminho por pedaço da regra: tirar qualquer pedaço deixa este caso vermelho
  const tipos = { 'resources/js/Pages/Sells/Create.casos.md': 'casos', 'tests/Feature/XTest.php': 'testes', 'Modules/Financeiro/Tests/Feature/XTest.php': 'testes',
    'e2e/support/auth.setup.ts': 'testes', 'resources/js/Lib/__tests__/ajuda.ts': 'testes', 'resources/js/Lib/money.test.ts': 'testes', 'scripts/governance/pacote-auditoria.test.mjs': 'testes',
    [alvo]: 'ci', '.github/actions/pest-mysql-setup/action.yml': 'ci', '.github/financeiro-pest-quarantine.list': 'ci', '.github/CODEOWNERS': 'ci',
    'governance/required-checks-baseline.json': 'tolerancias', 'scripts/casos-coverage-baseline.json': 'tolerancias', 'scripts/tests/pest-quarantine.txt': 'tolerancias', 'scripts/governance/gates-registry.json': 'tolerancias', 'scripts/casos-test-results.json': 'tolerancias',
    'phpunit.xml': 'configuracao', 'playwright.config.ts': 'configuracao', 'mobile/vitest.config.ts': 'configuracao',
    'scripts/governance/pacote-auditoria.mjs': 'regua', 'scripts/governance/junit-lanes.mjs': 'regua', 'scripts/tests/junit-summary.mjs': 'regua',
    'app/Utils/TransactionUtil.php': null, 'Modules/Financeiro/Services/Baixa.php': null, 'resources/js/Pages/Sells/Create.charter.md': null };
  const errados = Object.entries(tipos).filter(([caminho, tipo]) => tipoDoCriterio(caminho) !== tipo).map(([caminho]) => `${caminho}→${tipoDoCriterio(caminho)}`);
  check('a regra de critério pega caso, teste, CI, tolerância e a própria régua, e não pega código de negócio', errados.length === 0, errados.join(' '));

  // ── o que não foi medido não vira pacote ─────────────────────────────────────────────
  let d = cenario('');
  let t = tenta(d);
  check('colheita vazia não grava nada e se declara vazia', semPacote(d, t) && t.erro instanceof ColheitaVazia);
  d = cenario(); t = tenta(d, { api: (p) => (p.includes('/check-runs') ? [3, ...verificacoes] : apiBoa(p)) });
  check('paginação incompleta das verificações derruba o pacote inteiro', semPacote(d, t) && /declara 3 e vieram 2/.test(t.erro.message), t.erro?.message);
  d = cenario(); t = tenta(d, { api: (p) => (p.includes('/check-runs') ? [2, ...verificacoes] : []) });
  check('artifact que a API não lista derruba o pacote inteiro', semPacote(d, t) && /não está entre/.test(t.erro.message), t.erro?.message);
  d = cenario('a-pest.yml\tpest-a-junit\tnao-e-numero\tsuccess\n'); t = tenta(d);
  check('linha de colheita ilegível não é ignorada', semPacote(d, t) && /ilegível/.test(t.erro.message));
  d = cenario('z-pest.yml\tpest-z-junit\t33\tsuccess\n'); t = tenta(d);
  check('frente que a derivação não conhece não entra calada', semPacote(d, t) && /não conhece/.test(t.erro.message));
  d = cenario(); t = tenta(d, { frentes: [...FRENTES, frente('d-pest.yml', 'pest-d-junit', 'pest-a-junit.xml')] });
  check('duas frentes que gravam o mesmo arquivo são recusadas', semPacote(d, t) && /mesmo arquivo: pest-a-junit\.xml/.test(t.erro.message), t.erro?.message);
  d = cenario(); mkdirSync(d.outDir); writeFileSync(join(d.outDir, 'velho.txt'), 'x'); t = tenta(d);
  check('pasta de saída com arquivo antigo é recusada', Boolean(t.erro) && readdirSync(d.outDir).join() === 'velho.txt');

  // ── linha de comando e ligação com os donos ──────────────────────────────────────────
  d = cenario('');
  const cli = spawnSync(process.execPath, ['scripts/governance/pacote-auditoria.mjs', '--junit', d.junitDir, '--colheita', d.colheita, '--out', d.outDir, '--repo', REPO], { cwd: RAIZ, encoding: 'utf8' });
  check('linha de comando: colheita vazia sai 2 e diz que NÃO gerou', cli.status === 2 && /NÃO gerado/.test(cli.stdout) && !existsSync(d.outDir), `status ${cli.status}`);
  const frentes = derivarFrentes();
  check('a derivação do dono (junit-lanes --json) entrega o formato que o pacote lê',
    frentes.length > 0 && frentes.every((f) => f.workflow && f.artifact && f.via && f.junit));
  const colheitaYml = readFileSync(join(RAIZ, '.github', 'workflows', 'casos-results-publish.yml'), 'utf8');
  check('o workflow da colheita grava a origem de cada download e chama o pacote',
    colheitaYml.includes(`printf '%s\\t%s\\t%s\\t%s\\n' "$wf" "$art" "$rid" "$concl" >> "$RUNNER_TEMP/colheita.tsv"`)
      && colheitaYml.includes('node scripts/governance/pacote-auditoria.mjs') && colheitaYml.includes('checks: read'));
  check('o artifact só sobe quando o pacote foi gerado', colheitaYml.includes("steps.pacote.outputs.gerado == 'true'"));
  check('este teste está ligado no CI',
    readFileSync(join(RAIZ, '.github', 'workflows', 'governance-script-tests.yml'), 'utf8').includes('node scripts/governance/pacote-auditoria.test.mjs'));
} finally {
  for (const p of pastas) rmSync(p, { recursive: true, force: true });
}

console.log(fails === 0 ? '\n✅ pacote-auditoria: todos os casos passaram' : `\n❌ pacote-auditoria: ${fails} caso(s) falharam`);
process.exit(fails === 0 ? 0 : 1);
