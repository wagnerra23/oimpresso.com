#!/usr/bin/env node
/**
 * junit-merge.mjs — junta N JUnit XML (um por shard do Pest) num só, para o
 * junit-summary.mjs e os coletores (junit-lanes / casos-results-publish) lerem
 * a lane sharded como se fosse uma execução única.
 *
 * Uso: node scripts/tests/junit-merge.mjs <saida.xml> <entrada1.xml> [entrada2.xml ...]
 *      node scripts/tests/junit-merge.mjs --selftest
 *
 * Regra: cada <testsuite> de nível raiz de cada entrada vira filho direto do
 * <testsuites> da saída. O junit-summary soma exatamente esses filhos, então a
 * contagem declarada continua coerente com a contada.
 *
 * Sem entrada nenhuma → exit 1 (o shard não publicou nada: não fingir lane vazia).
 * Entrada ausente/0 bytes → exit 1 (mesmo tripwire do junit-summary).
 * Zero deps (node >=18).
 */
import { readFileSync, writeFileSync, existsSync, statSync } from 'node:fs';

export function suitesRaiz(xml) {
  const limpo = xml
    .replace(/<\?[\s\S]*?\?>/g, '')
    .replace(/<!--[\s\S]*?-->/g, '')
    .trim();
  const wrap = limpo.match(/^<testsuites\b[^>]*?(\/>|>([\s\S]*)<\/testsuites>)$/);
  if (wrap) return (wrap[2] ?? '').trim();
  if (/^<testsuite\b/.test(limpo)) return limpo;
  if (limpo === '') return '';
  throw new Error('raiz não é <testsuites> nem <testsuite>');
}

export function juntar(xmls) {
  const corpo = xmls.map(suitesRaiz).filter(Boolean).join('\n');
  return `<?xml version="1.0" encoding="UTF-8"?>\n<testsuites>\n${corpo}\n</testsuites>\n`;
}

function selftest() {
  const a = '<?xml version="1.0"?>\n<testsuites><testsuite name="A" tests="1"><testcase name="x"/></testsuite></testsuites>';
  const b = '<testsuites>\n  <testsuite name="B" tests="2"><testcase name="y"/><testcase name="z"/></testsuite>\n</testsuites>';
  const vazio = '<?xml version="1.0"?><testsuites/>';
  const out = juntar([a, b, vazio]);
  const raiz = (out.match(/<testsuite\b/g) || []).length;
  const casos = (out.match(/<testcase\b/g) || []).length;
  if (raiz !== 2 || casos !== 3) { console.error(`selftest: esperava 2 suites/3 casos, veio ${raiz}/${casos}`); process.exit(1); }
  let mordeu = false;
  try { suitesRaiz('<html></html>'); } catch { mordeu = true; }
  if (!mordeu) { console.error('selftest: raiz inválida deveria falhar'); process.exit(1); }
  console.log('junit-merge selftest: ok (junta, ignora vazio, morde raiz inválida)');
}

const args = process.argv.slice(2);
if (args.includes('--selftest')) { selftest(); process.exit(0); }
const [saida, ...entradas] = args;
if (!saida || entradas.length === 0) {
  console.error('uso: node scripts/tests/junit-merge.mjs <saida.xml> <entrada1.xml> [...]');
  process.exit(1);
}
const xmls = entradas.map((p) => {
  if (!existsSync(p) || statSync(p).size === 0) {
    console.error(`junit-merge: entrada ausente ou 0 bytes: ${p}`);
    process.exit(1);
  }
  return readFileSync(p, 'utf8');
});
try {
  writeFileSync(saida, juntar(xmls));
} catch (e) {
  console.error(`junit-merge: ${e.message}`);
  process.exit(2);
}
console.log(`junit-merge: ${entradas.length} arquivo(s) → ${saida}`);
