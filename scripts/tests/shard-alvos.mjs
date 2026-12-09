#!/usr/bin/env node
/**
 * shard-alvos.mjs — escolhe os alvos de teste de UM shard, mantendo cada módulo
 * inteiro no mesmo shard.
 *
 * Uso: printf '%s\n' "${ALVOS[@]}" | node scripts/tests/shard-alvos.mjs <shard> <total>
 *      node scripts/tests/shard-alvos.mjs --selftest
 *
 * Por que por módulo e não por arquivo: as lanes MySQL rodam todos os arquivos
 * contra o MESMO banco, e há teste que depende de dado gravado por outro arquivo
 * do mesmo módulo. Medido no 1º run sharded da lane Verticais (run 48246655781):
 * repartindo por arquivo, 4 UCs do RepairDashboardContratoTest (incl. o UC-RDSH-04,
 * Tier 0) passaram de "passed" para "skipped". Manter o módulo junto preserva o
 * que a lane fazia num job só.
 *
 * Módulo = `Modules/<X>` ou `tests/<Tipo>/<X>`. Os grupos vão, do maior para o
 * menor, para o shard com menos arquivos. A ordem original dos alvos é mantida.
 * Zero deps (node >=18).
 */
import { readFileSync } from 'node:fs';

export function chave(path) {
  const p = path.split('/');
  return p[0] === 'Modules' ? p.slice(0, 2).join('/') : p.slice(0, 3).join('/');
}

export function escolher(alvos, shard, total) {
  const grupos = new Map();
  for (const a of alvos) {
    const k = chave(a);
    if (!grupos.has(k)) grupos.set(k, []);
    grupos.get(k).push(a);
  }
  const carga = Array(total).fill(0);
  const dono = new Map();
  const ordem = [...grupos.entries()].sort((x, y) => y[1].length - x[1].length || x[0].localeCompare(y[0]));
  for (const [k, fs] of ordem) {
    const i = carga.indexOf(Math.min(...carga));
    dono.set(k, i);
    carga[i] += fs.length;
  }
  return alvos.filter((a) => dono.get(chave(a)) === shard - 1);
}

function selftest() {
  const alvos = [
    'Modules/A/Tests/Feature/x1.php', 'Modules/A/Tests/Feature/x2.php', 'Modules/A/Tests/Feature/x3.php',
    'Modules/B/Tests/Feature/y1.php', 'Modules/B/Tests/Feature/y2.php',
    'tests/Feature/C/z1.php', 'tests/Feature/D/w1.php',
  ];
  const partes = [1, 2, 3].map((s) => escolher(alvos, s, 3));
  const todos = partes.flat().sort();
  if (JSON.stringify(todos) !== JSON.stringify([...alvos].sort())) throw new Error('perdeu ou duplicou alvo');
  for (const k of ['Modules/A', 'Modules/B']) {
    const donos = partes.map((p, i) => (p.some((a) => chave(a) === k) ? i : -1)).filter((i) => i >= 0);
    if (donos.length !== 1) throw new Error(`${k} partido entre shards`);
  }
  console.log('shard-alvos selftest: ok (nada perdido, nada duplicado, módulo inteiro num shard)');
}

const args = process.argv.slice(2);
if (args.includes('--selftest')) {
  try { selftest(); } catch (e) { console.error(`selftest: ${e.message}`); process.exit(1); }
  process.exit(0);
}
const shard = Number(args[0]);
const total = Number(args[1]);
if (!Number.isInteger(shard) || !Number.isInteger(total) || shard < 1 || shard > total) {
  console.error('uso: ... | node scripts/tests/shard-alvos.mjs <shard> <total>');
  process.exit(1);
}
const alvos = readFileSync(0, 'utf8').split('\n').map((l) => l.trim()).filter(Boolean);
for (const a of escolher(alvos, shard, total)) console.log(a);
