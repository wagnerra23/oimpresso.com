// Leva ao main SÓ os rounds que este run escreveu. O smoke testa o commit do deploy, que pode ser
// mais antigo que o main: copiar o `.review.md` inteiro do artifact apagava os rounds que entraram
// nesse meio tempo (PR #13843, 2026-12-31). Uso, na raiz do repo já no main:
//   node scripts/screen-smoke/acrescentar-revisao.mjs <pasta do artifact> <run_id>
// Imprime um caminho por linha para cada arquivo alterado. Zero deps.
import fs from 'node:fs';
import path from 'node:path';

const [raiz, run] = process.argv.slice(2);
if (!raiz || !/^\d+$/.test(run ?? '') || !fs.existsSync(raiz)) {
  console.error('uso: acrescentar-revisao.mjs <pasta do artifact> <run_id>');
  process.exit(2);
}
const ONDE = /^(resources\/js|Modules\/[^/]+\/[Rr]esources\/js)\/Pages\/.+\.review\.md$/;
/** [cabeçalho, round, round, …]; junto, dá o texto inteiro. */
const partes = (texto) => texto.split(/^(?=## Round )/m);
const doRun = (bloco) => bloco.startsWith('## Round ') && new RegExp(`^- \\*\\*run:\\*\\* ${run}(?!\\d)`, 'm').test(bloco);

for (const nome of fs.readdirSync(raiz, { recursive: true }).map((n) => String(n).replaceAll('\\', '/')).sort()) {
  if (!ONDE.test(nome)) continue;
  const [cabecalho, ...rounds] = partes(fs.readFileSync(path.join(raiz, nome), 'utf8'));
  const novos = rounds.filter(doRun);
  const atual = fs.existsSync(nome) ? fs.readFileSync(nome, 'utf8') : cabecalho;
  if (novos.length === 0 || partes(atual).some(doRun)) continue;
  let n = partes(atual).filter((b) => b.startsWith('## Round ')).length;
  const fim = novos.map((b) => b.trimEnd().replace(/^## Round \d+/, () => `## Round ${++n}`) + '\n').join('\n');
  fs.mkdirSync(path.dirname(nome), { recursive: true });
  fs.writeFileSync(nome, `${atual.trimEnd()}\n\n${fim}`);
  console.log(nome);
}
