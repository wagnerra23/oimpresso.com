#!/usr/bin/env node
// @ts-check
/**
 * gerente-usabilidade.mjs — a RODADA do gerente de usabilidade do SISTEMA INTEIRO.
 *
 * Por quê: as levas de usabilidade (2026-12-06/07) despacharam agentes por módulo escolhido à
 * mão — 3, depois 8 — e o resto das 458 telas ficou sem dono. Este script lê o sistema todo e
 * devolve o plano em LOTES, para o gerente (skill `gerente-usabilidade`) despachar em ondas
 * até todas as telas passarem do alvo.
 *
 * NÃO é um segundo juiz e NÃO duplica medição (LC-19 / §5 2026-07-09): o universo de telas
 * vem do `screen-coverage-map.mjs --emit-snapshot` e a nota vem do `screen-grade-report.mjs
 * --all --json` — os donos de cada eixo, rodados como processo. Aqui só se cruza e agrupa.
 * READ-ONLY, não é gate. Exit 2 = NÃO MEDI (um dos donos falhou) — nunca ler como "tudo ok".
 *
 * Uso:
 *   npm run -s gerente:ux                       # placar + lotes + próxima onda
 *   npm run -s gerente:ux -- --alvo 90          # alvo de nota (default 98 = régua 9,75 do [W])
 *   npm run -s gerente:ux -- --paralelo 6       # agentes por onda (default 4)
 *   npm run -s gerente:ux -- --prompt Ponto     # telas do módulo, pronto para colar no agente
 *   npm run -s gerente:ux -- --json             # saída para máquina
 */
import { execFileSync } from 'node:child_process';
import { readFileSync, mkdtempSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { tmpdir } from 'node:os';
import { fileURLToPath } from 'node:url';

const HERE = dirname(fileURLToPath(import.meta.url));
const args = process.argv.slice(2);
const opt = (k, d) => { const i = args.indexOf(k); return i >= 0 && args[i + 1] ? args[i + 1] : d; };
const ALVO = Number(opt('--alvo', '98'));
const PARALELO = Math.max(1, Number(opt('--paralelo', '4')));
const BLOCO_GRADUAR = 40; // telas por agente de nota: cabe numa sessão sem estourar contexto
const PROMPT = opt('--prompt', '');

// Módulos onde a tela toca VALOR, ESTOQUE, imposto ou marcação legal (Portaria 671):
// o PR sai SEM auto-merge e entra na janela controlada (REGRA MESTRE CÁLCULO DE VALOR + R10).
const TIER0 = new Set([
  'Sells', 'SellReturn', 'SalesOrder', 'ImportSales', 'Discount', 'Comissionados',
  'Purchase', 'PurchaseReturn', 'PurchaseOrder', 'PurchaseRequisition', 'Compras',
  'StockAdjustment', 'StockTransfer', 'Produto', 'Financeiro', 'TransactionPayment',
  'RecurringBilling', 'Fiscal', 'NfeBrasil', 'Nfse', 'Ponto',
]);

function medir() {
  const tmp = mkdtempSync(join(tmpdir(), 'gerente-ux-'));
  const snap = join(tmp, 'snap.json');
  execFileSync(process.execPath, [join(HERE, 'screen-coverage-map.mjs'), '--emit-snapshot', snap],
    { stdio: ['ignore', 'ignore', 'pipe'], maxBuffer: 64 << 20 });
  const universo = JSON.parse(readFileSync(snap, 'utf8')).screens;
  const rep = execFileSync(process.execPath, [join(HERE, 'screen-grade-report.mjs'), '--all', '--json'],
    { stdio: ['ignore', 'pipe', 'pipe'], maxBuffer: 64 << 20 }).toString();
  const rows = JSON.parse(rep).rows;
  if (!Array.isArray(universo) || universo.length === 0 || !Array.isArray(rows)) throw new Error('saída vazia');
  return { universo, rows };
}

let m;
try { m = medir(); } catch (e) {
  console.error(`NÃO MEDI — um dos donos falhou: ${e instanceof Error ? e.message.split('\n')[0] : e}`);
  process.exit(2);
}

const nota = new Map(m.rows.map((r) => [`${r.screen}.tsx`, r.nota]));
const mods = new Map();
for (const tela of m.universo) {
  const mod = tela.split('/')[0];
  if (!mods.has(mod)) mods.set(mod, { mod, tier0: TIER0.has(mod), telas: [] });
  mods.get(mod).telas.push({ tela: tela.replace(/\.tsx$/, ''), nota: nota.get(tela) ?? null });
}

const todas = [...mods.values()].flatMap((x) => x.telas);
const comNota = todas.filter((t) => t.nota !== null);
const media = comNota.reduce((a, t) => a + t.nota, 0) / (comNota.length || 1);
const ok = comNota.filter((t) => t.nota >= ALVO).length;

const lotes = { GRADUAR: [], CONSERTAR: [], JANELA: [], OK: [] };
for (const x of mods.values()) {
  const sem = x.telas.filter((t) => t.nota === null);
  const abaixo = x.telas.filter((t) => t.nota !== null && t.nota < ALVO);
  const g = x.telas.filter((t) => t.nota !== null);
  const linha = {
    mod: x.mod, total: x.telas.length, sem_nota: sem.length, abaixo: abaixo.length,
    media: g.length ? Math.round(g.reduce((a, t) => a + t.nota, 0) / g.length) : null,
    pior: abaixo.sort((a, b) => a.nota - b.nota)[0] ?? null,
    pontos: abaixo.reduce((a, t) => a + (ALVO - t.nota), 0),
  };
  if (sem.length) lotes.GRADUAR.push({ ...linha, telas: sem.map((t) => t.tela) });
  if (abaixo.length) (x.tier0 ? lotes.JANELA : lotes.CONSERTAR).push(linha);
  if (!sem.length && !abaixo.length) lotes.OK.push(linha);
}
lotes.GRADUAR.sort((a, b) => b.sem_nota - a.sem_nota);
lotes.CONSERTAR.sort((a, b) => b.pontos - a.pontos);
lotes.JANELA.sort((a, b) => b.pontos - a.pontos);

// Blocos de nota: agrupa módulos inteiros até ~40 telas (um módulo nunca é partido entre agentes).
const blocos = [];
for (const g of lotes.GRADUAR) {
  const ult = blocos[blocos.length - 1];
  if (ult && ult.n + g.sem_nota <= BLOCO_GRADUAR) { ult.mods.push(g.mod); ult.n += g.sem_nota; }
  else blocos.push({ mods: [g.mod], n: g.sem_nota });
}

// Próxima onda: 1 bloco de nota + 1 módulo da janela (serializa por causa do valor/estoque)
// + o resto em módulos de conserto com auto-merge, pelo maior ganho de pontos.
const onda = [];
if (blocos[0]) onda.push({ tipo: 'GRADUAR', alvo: blocos[0].mods.join(', '), telas: blocos[0].n });
if (lotes.JANELA[0] && onda.length < PARALELO) onda.push({ tipo: 'JANELA', alvo: lotes.JANELA[0].mod, telas: lotes.JANELA[0].abaixo });
for (const c of lotes.CONSERTAR) { if (onda.length >= PARALELO) break; onda.push({ tipo: 'CONSERTAR', alvo: c.mod, telas: c.abaixo }); }

if (PROMPT) {
  const x = mods.get(PROMPT);
  if (!x) { console.error(`módulo "${PROMPT}" não existe no universo de telas`); process.exit(1); }
  const fila = [...x.telas].sort((a, b) => (a.nota ?? -1) - (b.nota ?? -1));
  console.log(`MÓDULO ${PROMPT} · alvo ${ALVO} · ${x.tier0 ? 'TIER 0 — PR SEM auto-merge (janela [W])' : 'PR com auto-merge'}`);
  for (const t of fila) console.log(`  ${t.nota === null ? 'SEM NOTA' : String(t.nota).padStart(3)}  ${t.tela}${t.nota !== null && t.nota >= ALVO ? '  ✓' : ''}`);
  process.exit(0);
}

const resultado = {
  alvo: ALVO, telas: todas.length, com_nota: comNota.length, media: Math.round(media * 10) / 10,
  no_alvo: ok, lotes, blocos_graduar: blocos, proxima_onda: onda,
};
if (args.includes('--json')) { console.log(JSON.stringify(resultado, null, 2)); process.exit(0); }

const pct = (a, b) => `${Math.round((a / (b || 1)) * 100)}%`;
const fmt = (l) => `  ${l.mod.padEnd(22)} ${String(l.abaixo).padStart(3)} abaixo · média ${l.media ?? '—'} · ${l.pontos} pts a ganhar${l.pior ? ` · pior ${l.pior.tela} (${l.pior.nota})` : ''}`;
console.log(`GERENTE DE USABILIDADE — sistema inteiro · alvo ${ALVO}`);
console.log(`Placar: ${todas.length} telas · ${comNota.length} com nota (${pct(comNota.length, todas.length)}) · média ${resultado.media} · ${ok} no alvo (${pct(ok, todas.length)})\n`);
console.log(`GRADUAR — ${todas.length - comNota.length} telas sem nota em ${lotes.GRADUAR.length} módulos → ${blocos.length} agente(s) de nota`);
blocos.forEach((b, i) => console.log(`  bloco ${i + 1} (${b.n} telas): ${b.mods.join(', ')}`));
console.log(`\nCONSERTAR (auto-merge) — ${lotes.CONSERTAR.length} módulos`);
lotes.CONSERTAR.forEach((l) => console.log(fmt(l)));
console.log(`\nJANELA [W] (valor/estoque/fiscal/ponto, sem auto-merge) — ${lotes.JANELA.length} módulos`);
lotes.JANELA.forEach((l) => console.log(fmt(l)));
console.log(`\nOK (todas no alvo): ${lotes.OK.map((l) => l.mod).join(', ') || 'nenhum'}`);
console.log(`\nPRÓXIMA ONDA (${onda.length} agentes em paralelo):`);
onda.forEach((o) => console.log(`  ${o.tipo.padEnd(9)} ${o.alvo} (${o.telas} telas)`));
