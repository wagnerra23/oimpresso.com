#!/usr/bin/env node
/**
 * usabilidade-historico.mjs — nota de usabilidade por tarefa: cálculo, série histórica,
 * catraca e resumo. Fonte ÚNICA da régua da nota (o medidor do Playwright importa daqui).
 *
 * Dono do tema: memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md (§3 explica a régua;
 * a seção "Série histórica (gerada)" é escrita por `--write-doc`, nunca à mão).
 * Medições: e2e/usabilidade-tarefas/tarefas.spec.ts + medidor.ts (um JSON por tarefa).
 *
 * Régua (§3 do doc — começa em 10 e perde):
 *   - 0,25 por clique acima da meta (máx. 3);
 *   - 1,0 por contorno (navegação que a tela não oferece);
 *   - 0,5 por erro de console (máx. 1,5);
 *   - 0,5 por defeito de atrito (o medidor separa `defeitos` de `achados` informativos);
 *   - tarefa não concluída: nota máxima 4,0.
 *
 * Modos:
 *   --nota <arquivo.json>               imprime a nota de uma medição
 *   --append  --dir D --historico H --sha S --data ISO --run R --evento E
 *                                       acrescenta UMA execução à série (idempotente por run)
 *   --check   --dir D --historico H     catraca (advisory no CI): exit 0 nenhuma queda > 0,25 ·
 *                                       1 alguma tarefa caiu · 2 não consegui medir
 *   --resumo  --historico H [--dir D]   tabela markdown (tarefa × nota × meta 9,75 × tendência)
 *   --write-doc --historico H [--doc P] reescreve a seção gerada do doc dono
 *   --promessas <arquivo.md> --historico H [--piso 8.5]
 *                                       cada promessa do texto de venda (memory/requisitos/Cms/
 *                                       TEXTOS-DE-VENDA.md, regra 7) cita uma tarefa [Tn] medida:
 *                                       exit 0 todas provadas · 1 promessa sem tarefa, tarefa fora
 *                                       da série, nota abaixo do piso, não concluiu ou cliques
 *                                       escritos menores que o medido · 2 não consegui medir
 *   --selftest                          bite-test (fixture ruim morde, boa passa)
 *
 * Exit 2 é "não medi" (pasta vazia, JSON ilegível, tarefa ausente): nunca vira verde nem queda.
 */
import { existsSync, mkdirSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

export const TAREFAS = ['T1', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'T8', 'T9', 'T10', 'T11', 'T12', 'T13', 'T14', 'T15', 'T16', 'T17', 'T18', 'T19', 'T20', 'T21', 'T22'];
/** Menor caminho com fonte (doc §3): T1 = JTBD da Larissa; nas demais, o mínimo lógico.
 *  T8–T17 = semana da gráfica; a fonte de cada meta está na tabela "T8+" do doc dono.
 *  T18–T20 = jornadas entre telas (tabela "T18+" do doc dono; mapa na §11 do doc dono). */
export const META_CLIQUES = {
  T1: 5, T2: 2, T3: 16, T4: 4, T5: 3, T6: 1, T7: 1,
  // T11: 4 etapas + registrar quem aprovou a arte, desde que a OS nova espera a arte por padrão (US-COMVIS-089).
  T8: 8, T9: 2, T10: 2, T11: 5, T12: 5, T13: 8, T14: 1, T15: 1, T16: 5, T17: 4,
  T18: 4, T19: 17, T20: 7,
  T21: 6, T22: 2, // orçamento por m² na Venda V3 e catálogo pronto (e2e/usabilidade-tarefas/venda-m2-v3.spec.ts)
};
export const META_NOTA = 9.75;
export const QUEDA_MAX = 0.25;
export const DOC_PADRAO = 'memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md';
export const HISTORICO_PADRAO = 'governance/usabilidade-historico.json';
const MARCA_INI = '<!-- usabilidade-historico:inicio (seção GERADA por scripts/governance/usabilidade-historico.mjs --write-doc; não edite à mão) -->';
const MARCA_FIM = '<!-- usabilidade-historico:fim -->';
const MAX_EXECUCOES = 400;

/** T23–T28 = jornadas entre telas de Vendas, Produção e Serviços (tabela "T23+" na §11 do doc dono).
 *  Bloco à parte: a lista de cima é editada por mais de uma frente ao mesmo tempo. */
const JORNADAS_TELAS = { T23: 5, T24: 10, T25: 7, T26: 3, T27: 4, T28: 5 };
Object.assign(META_CLIQUES, JORNADAS_TELAS);
TAREFAS.push(...Object.keys(JORNADAS_TELAS));

const contar = (v) => (Array.isArray(v) ? v.length : Number(v) || 0);
const arred = (n) => Math.round(n * 100) / 100;

/** Nota 0–10 de uma medição (JSON do medidor). Devolve também os descontos, para explicar a nota. */
export function calcularNota(r) {
  const meta = META_CLIQUES[r.id] ?? Number(r.meta_cliques ?? 0);
  const cliques = Number(r.cliques) || 0;
  const descontos = {
    cliques: Math.min(3, Math.max(0, cliques - meta) * 0.25),
    contornos: contar(r.contornos) * 1.0,
    erros_console: Math.min(1.5, contar(r.erros_console) * 0.5),
    defeitos: contar(r.defeitos) * 0.5,
  };
  let nota = 10 - descontos.cliques - descontos.contornos - descontos.erros_console - descontos.defeitos;
  if (!r.concluiu) nota = Math.min(nota, 4);
  nota = Math.max(0, arred(nota));
  return { nota, meta_cliques: meta, descontos };
}

/** Linha da série para uma tarefa (o que a série guarda — sem caminho de telas nem amostras). */
export function resumirTarefa(r) {
  const { nota, meta_cliques } = calcularNota(r);
  return {
    nota,
    concluiu: !!r.concluiu,
    cliques: Number(r.cliques) || 0,
    meta_cliques,
    campos: Number(r.campos_digitados) || 0,
    telas: Number(r.telas) || 0,
    tempo_maquina_s: Number(r.tempo_maquina_s) || 0,
    tempo_humano_klm_s: Number(r.tempo_humano_estimado_klm_s) || 0,
    erros_console: contar(r.erros_console),
    contornos: contar(r.contornos),
    defeitos: contar(r.defeitos),
    travou_em: r.travou_em ?? null,
  };
}

/**
 * Lê os JSON do medidor de uma pasta. Devolve { tarefas, problemas }: `problemas` lista o que
 * NÃO foi medido (pasta ausente, JSON ilegível, tarefa faltando) — nunca vira medição vazia.
 */
export function lerMedicoes(dir) {
  const problemas = [];
  const tarefas = {};
  if (!dir || !existsSync(dir)) return { tarefas, problemas: [`pasta de medições ausente: ${dir}`] };
  for (const f of readdirSync(dir).filter((n) => /^T\d+\.json$/.test(n)).sort()) {
    try {
      const r = JSON.parse(readFileSync(join(dir, f), 'utf8'));
      if (!r || typeof r !== 'object' || !r.id) throw new Error('sem campo id');
      tarefas[r.id] = r;
    } catch (e) {
      problemas.push(`${f} ilegível: ${e.message}`);
    }
  }
  for (const t of TAREFAS) if (!tarefas[t]) problemas.push(`${t} não medida (sem ${t}.json)`);
  return { tarefas, problemas };
}

export function lerHistorico(p) {
  if (!existsSync(p)) return { _meta: {}, execucoes: [] };
  const h = JSON.parse(readFileSync(p, 'utf8'));
  if (!Array.isArray(h.execucoes)) throw new Error(`${p}: sem array "execucoes"`);
  return h;
}

/** Último valor registrado de cada tarefa (a execução mais recente que a mediu). */
export function ultimoPorTarefa(h) {
  const out = {};
  for (const e of h.execucoes) for (const [t, v] of Object.entries(e.tarefas ?? {})) out[t] = { ...v, sha: e.sha, data: e.data };
  return out;
}

/** Por que caiu: diferenças que a régua desconta. */
export function motivoQueda(antes, agora) {
  const m = [];
  if (antes.concluiu && !agora.concluiu) m.push(`não concluiu (travou em "${agora.travou_em ?? '?'}")`);
  if (agora.cliques > antes.cliques) m.push(`cliques ${antes.cliques}→${agora.cliques} (meta ${agora.meta_cliques})`);
  if (agora.contornos > antes.contornos) m.push(`contornos ${antes.contornos}→${agora.contornos}`);
  if (agora.erros_console > antes.erros_console) m.push(`erros de console ${antes.erros_console}→${agora.erros_console}`);
  if (agora.defeitos > antes.defeitos) m.push(`defeitos ${antes.defeitos}→${agora.defeitos}`);
  return m.length ? m.join(' · ') : 'régua mudou (nenhum contador piorou)';
}

/** Catraca: compara cada tarefa medida agora com o último valor da série. */
export function checar(tarefasAgora, h) {
  const ultimo = ultimoPorTarefa(h);
  const quedas = [];
  const linhas = [];
  for (const t of TAREFAS) {
    const r = tarefasAgora[t];
    if (!r) continue;
    const agora = resumirTarefa(r);
    const antes = ultimo[t];
    if (!antes) {
      linhas.push(`${t}: ${fmt(agora.nota)} (sem valor anterior na série)`);
      continue;
    }
    const delta = arred(agora.nota - antes.nota);
    linhas.push(`${t}: ${fmt(antes.nota)} → ${fmt(agora.nota)} (${delta >= 0 ? '+' : ''}${fmt(delta)})`);
    if (antes.nota - agora.nota > QUEDA_MAX + 1e-9) {
      quedas.push({ tarefa: t, antes: antes.nota, agora: agora.nota, motivo: motivoQueda(antes, agora), referencia: antes.sha });
    }
  }
  return { quedas, linhas };
}

export function acrescentar(h, tarefas, { sha, data, run, evento }) {
  if (run && h.execucoes.some((e) => String(e.run_id) === String(run))) return { h, novo: false };
  const ex = { data, sha, run_id: run ? Number(run) || run : null, evento: evento ?? null, tarefas: {} };
  for (const t of TAREFAS) if (tarefas[t]) ex.tarefas[t] = resumirTarefa(tarefas[t]);
  h.execucoes.push(ex);
  h.execucoes.sort((a, b) => String(a.data).localeCompare(String(b.data)));
  if (h.execucoes.length > MAX_EXECUCOES) h.execucoes = h.execucoes.slice(-MAX_EXECUCOES);
  return { h, novo: true };
}

export function fmt(n) {
  return n == null ? '—' : String(Math.round(n * 100) / 100).replace('.', ',');
}

function tendencia(serie) {
  if (serie.length < 2) return 'primeira medição';
  const ult = serie.slice(-5);
  const d = arred(ult[ult.length - 1] - ult[ult.length - 2]);
  const seta = d > 0 ? '↑' : d < 0 ? '↓' : '→';
  return `${seta} ${ult.map(fmt).join(' → ')}`;
}

/** Tabela markdown. `agora` (opcional) = medição desta execução, ainda fora da série. */
export function resumo(h, agora = null) {
  const series = {};
  for (const e of h.execucoes) for (const [t, v] of Object.entries(e.tarefas ?? {})) (series[t] ??= []).push(v);
  const ult = h.execucoes[h.execucoes.length - 1];
  const out = [];
  out.push('| Tarefa | Nota atual | Meta | Falta | Cliques (meta) | Tempo máquina | Tendência (últimas 5) |');
  out.push('|---|---|---|---|---|---|---|');
  let somaFalta = 0;
  for (const t of TAREFAS) {
    const s = [...(series[t] ?? [])];
    if (agora?.[t]) s.push(resumirTarefa(agora[t]));
    const v = s[s.length - 1];
    if (!v) {
      out.push(`| ${t} | não medida | ${fmt(META_NOTA)} | — | — | — | — |`);
      continue;
    }
    const falta = Math.max(0, arred(META_NOTA - v.nota));
    somaFalta += falta;
    const nota = v.concluiu ? `**${fmt(v.nota)}**` : `**${fmt(v.nota)}** (não concluiu)`;
    out.push(`| ${t} | ${nota} | ${fmt(META_NOTA)} | ${falta ? fmt(falta) : '✓'} | ${v.cliques} (${v.meta_cliques}) | ${fmt(v.tempo_maquina_s)} s | ${tendencia(s.map((x) => x.nota))} |`);
  }
  const fonte = agora
    ? 'Nota atual = esta execução; tendência = série histórica + esta execução.'
    : ult
      ? `Última execução registrada: ${ult.data} · \`${String(ult.sha ?? '').slice(0, 10)}\`${ult.run_id ? ` · run ${ult.run_id}` : ''} (${ult.evento ?? '?'}) · ${h.execucoes.length} execução(ões) na série.`
      : 'Série vazia.';
  return `${out.join('\n')}\n\n${fonte} Distância somada até ${fmt(META_NOTA)}: ${fmt(arred(somaFalta))}.\n`;
}

export function escreverDoc(docTxt, h) {
  const bloco = `${MARCA_INI}\n\n${resumo(h)}\nSérie completa: [\`governance/usabilidade-historico.json\`](../../../governance/usabilidade-historico.json). Atualizada todo dia pelo workflow \`usabilidade-historico-publish.yml\` com as execuções do \`e2e-gate\` no \`main\` (push e agendamento).\n\n${MARCA_FIM}`;
  const i = docTxt.indexOf(MARCA_INI);
  const f = docTxt.indexOf(MARCA_FIM);
  if (i >= 0 && f > i) return docTxt.slice(0, i) + bloco + docTxt.slice(f + MARCA_FIM.length);
  throw new Error('marcadores da seção gerada não encontrados no doc — crie-os uma vez à mão');
}

// ── CLI ─────────────────────────────────────────────────────────────────────────────────────
/** Piso da nota para uma tarefa provar promessa de venda (TEXTOS-DE-VENDA regra 7). */
export const PISO_PROMESSA = 8.5;

/**
 * Promessas do texto de venda (regra 7 do TEXTOS-DE-VENDA): entre "## 1." e "## 4.", cada linha da
 * tabela da §1, cada item das listas "Capacidades que o texto pode citar" e cada parte (` · `) das
 * linhas "Benefícios". Devolve null se o texto não tem essas seções (estrutura não reconhecida).
 */
export function extrairPromessas(md) {
  const L = md.split(/\r?\n/);
  const ini = L.findIndex((l) => /^## 1\./.test(l));
  const fim = L.findIndex((l) => /^## 4\./.test(l));
  if (ini < 0 || fim < ini) return null;
  const out = [];
  const add = (n, texto) => {
    const t = texto.trim();
    if (!t) return;
    const cl = t.match(/(\d+)\s+cliques?\b/);
    out.push({ linha: n + 1, texto: t, tarefas: [...t.matchAll(/\[(T\d+)\]/g)].map((m) => m[1]), cliques: cl ? Number(cl[1]) : null });
  };
  let secao1 = false;
  let emLista = false;
  for (let i = ini; i < fim; i++) {
    const l = L[i];
    if (/^## /.test(l)) secao1 = /^## 1\./.test(l);
    if (secao1 && /^\|/.test(l) && !/^\|\s*-/.test(l) && !/^\|\s*Frase\s*\|/.test(l)) add(i, l.split('|')[1] ?? '');
    if (/^\*\*Capacidades que o texto pode citar:\*\*/.test(l)) {
      emLista = true;
      continue;
    }
    if (emLista) {
      if (/^- /.test(l)) add(i, l.slice(2));
      else emLista = false;
    }
    const b = l.match(/\*\*Benefícios:\*\*(.*)$/);
    if (b) b[1].split(' · ').forEach((p) => add(i, p));
  }
  return out;
}

/** Cruza cada promessa com o último valor de cada tarefa na série. */
export function checarPromessas(promessas, h, piso = PISO_PROMESSA) {
  const ultimo = ultimoPorTarefa(h);
  const problemas = [];
  for (const p of promessas) {
    const onde = `linha ${p.linha}: "${p.texto.slice(0, 70)}"`;
    if (!p.tarefas.length) {
      problemas.push(`${onde} — promessa sem tarefa [Tn]`);
      continue;
    }
    for (const t of p.tarefas) {
      const u = ultimo[t];
      if (!u) problemas.push(`${onde} — ${t} não existe na série histórica`);
      else if (!u.concluiu) problemas.push(`${onde} — ${t} não concluiu na última execução (${String(u.data ?? '').slice(0, 10)})`);
      else if (u.nota < piso) problemas.push(`${onde} — ${t} com nota ${fmt(u.nota)}, abaixo do piso ${fmt(piso)}`);
      else if (p.cliques !== null && p.cliques < u.cliques) problemas.push(`${onde} — promete ${p.cliques} cliques, ${t} mede ${u.cliques}`);
    }
  }
  return problemas;
}

function arg(argv, nome, padrao = null) {
  const i = argv.indexOf(nome);
  return i >= 0 && argv[i + 1] !== undefined ? argv[i + 1] : padrao;
}

function selftest() {
  let falhas = 0;
  const ok = (cond, nome) => {
    console.log(`${cond ? 'ok  ' : 'FALHA'} ${nome}`);
    if (!cond) falhas++;
  };
  const base = (id, extra = {}) => ({ id, concluiu: true, cliques: META_CLIQUES[id], contornos: [], erros_console: 0, defeitos: [], tempo_maquina_s: 2, ...extra });

  // régua reproduz a tabela do doc (run 47699864526): T6 = 6 cliques, 2 erros, 2 defeitos → 6,75
  ok(calcularNota(base('T6', { cliques: 6, erros_console: 2, defeitos: ['a', 'b'] })).nota === 6.75, 'régua: T6 do doc = 6,75');
  ok(calcularNota(base('T3', { cliques: 22, contornos: ['x'], defeitos: [1, 2, 3] })).nota === 6, 'régua: T3 do doc = 6,0');
  ok(calcularNota(base('T1', { concluiu: false })).nota === 4, 'régua: não concluída limita a 4,0');
  ok(calcularNota(base('T1', { cliques: 50 })).nota === 7, 'régua: cliques limitados a −3');

  const tmp = mkdtempSync(join(tmpdir(), 'usab-'));
  try {
    const hist = join(tmp, 'h.json');
    const boa = join(tmp, 'boa');
    const ruim = join(tmp, 'ruim');
    const parcial = join(tmp, 'parcial');
    for (const d of [boa, ruim, parcial]) mkdirSync(d);
    for (const t of TAREFAS) {
      writeFileSync(join(boa, `${t}.json`), JSON.stringify(base(t)));
      // ruim: T2 ganha 2 cliques (−0,5) e um contorno (−1,0) → queda de 1,5
      writeFileSync(join(ruim, `${t}.json`), JSON.stringify(t === 'T2' ? base(t, { cliques: 4, contornos: ['url'] }) : base(t)));
      if (t !== 'T4') writeFileSync(join(parcial, `${t}.json`), JSON.stringify(base(t)));
    }
    writeFileSync(join(parcial, 'T4.json'), '{quebrado');
    const h0 = { _meta: {}, execucoes: [] };
    acrescentar(h0, lerMedicoes(boa).tarefas, { sha: 'aaa', data: '2026-12-07T00:00:00Z', run: 1, evento: 'schedule' });
    writeFileSync(hist, JSON.stringify(h0));

    const cli = (...a) => {
      try {
        execCli(a);
        return 0;
      } catch (e) {
        return e.code ?? 99;
      }
    };
    ok(cli('--check', '--dir', boa, '--historico', hist) === 0, 'catraca: fixture boa passa (exit 0)');
    ok(cli('--check', '--dir', ruim, '--historico', hist) === 1, 'catraca MORDE: T2 caiu 1,5 (exit 1)');
    ok(cli('--check', '--dir', parcial, '--historico', hist) === 2, 'catraca: JSON ilegível = não medido (exit 2), não verde');
    ok(cli('--check', '--dir', join(tmp, 'nao-existe'), '--historico', hist) === 2, 'catraca: pasta ausente = não medido (exit 2)');
    const q = checar(lerMedicoes(ruim).tarefas, h0).quedas;
    ok(q.length === 1 && q[0].tarefa === 'T2' && /cliques 2→4/.test(q[0].motivo) && /contornos 0→1/.test(q[0].motivo), 'catraca diz qual tarefa caiu e por quê');
    // queda de exatamente 0,25 (1 clique) NÃO morde
    const um = join(tmp, 'um');
    mkdirSync(um);
    for (const t of TAREFAS) writeFileSync(join(um, `${t}.json`), JSON.stringify(t === 'T5' ? base(t, { cliques: 4 }) : base(t)));
    ok(cli('--check', '--dir', um, '--historico', hist) === 0, 'catraca: queda de 0,25 não morde (limite é "mais de 0,25")');

    const h1 = lerHistorico(hist);
    ok(!acrescentar(h1, lerMedicoes(boa).tarefas, { sha: 'aaa', data: 'x', run: 1 }).novo, 'append idempotente por run_id');
    const doc = `antes\n${MARCA_INI}\nvelho\n${MARCA_FIM}\ndepois\n`;
    const novo = escreverDoc(doc, h0);
    ok(novo.startsWith('antes\n') && novo.endsWith('\ndepois\n') && novo.includes('| T6 |') && !novo.includes('velho'), 'doc: só a seção gerada muda');

    // --promessas: série com T2 boa (2 cliques) e T3 abaixo do piso
    const hp = join(tmp, 'hp.json');
    const serie = { _meta: {}, execucoes: [{ sha: 'b', data: '2026-12-10T00:00:00Z', run_id: 2, tarefas: {
      T2: { nota: 10, concluiu: true, cliques: 2 }, T3: { nota: 6.75, concluiu: true, cliques: 21 }, T4: { nota: 9, concluiu: false, cliques: 6 } } }] };
    writeFileSync(hp, JSON.stringify(serie));
    const texto = (s1, cap, ben) => `# t\n## 1. Base\n| Frase | Fonte |\n|---|---|\n${s1}\n## 2. x\n## 3. y\n**Capacidades que o texto pode citar:**\n${cap}\n\n- **Benefícios:** ${ben}\n## 4. z\n- fora da zona sem tarefa\n`;
    const mdBoa = join(tmp, 'boa.md');
    const mdRuim = join(tmp, 'ruim.md');
    writeFileSync(mdBoa, texto('| Dá baixa em 2 cliques. [T2] | f |', '- dá baixa no recebimento [T2]', 'Baixa rápida [T2] · Baixa em 3 cliques [T2]'));
    writeFileSync(mdRuim, texto('| Emite nota. | f |', '- abre OS [T3]\n- tarefa inventada [T99]', 'Baixa em 1 clique [T2] · Orçamento [T4]'));
    ok(cli('--promessas', mdBoa, '--historico', hp) === 0, 'promessas: texto com tarefas provadas passa (exit 0)');
    ok(cli('--promessas', mdRuim, '--historico', hp) === 1, 'promessas MORDEM: sem tarefa, T99, T3 abaixo do piso, T4 não concluiu, cliques menores (exit 1)');
    const pr = checarPromessas(extrairPromessas(readFileSync(mdRuim, 'utf8')), serie);
    ok(pr.length === 5 && pr.some((x) => /sem tarefa/.test(x)) && pr.some((x) => /T99 não existe/.test(x)) && pr.some((x) => /T3 com nota 6,75/.test(x))
      && pr.some((x) => /T4 não concluiu/.test(x)) && pr.some((x) => /promete 1 cliques, T2 mede 2/.test(x)), 'promessas: cada acusação diz linha e motivo');
    ok(cli('--promessas', mdBoa, '--historico', join(tmp, 'sem-serie.json')) === 2, 'promessas: série ausente = não medido (exit 2), não verde');
    writeFileSync(join(tmp, 'vazio.md'), '# sem seções\n');
    ok(cli('--promessas', join(tmp, 'vazio.md'), '--historico', hp) === 2, 'promessas: texto sem as seções = não medido (exit 2)');
  } finally {
    rmSync(tmp, { recursive: true, force: true });
  }
  console.log(falhas ? `\n${falhas} falha(s)` : '\nselftest ok');
  process.exit(falhas ? 1 : 0);
}

class Saida extends Error {
  constructor(code) {
    super(`exit ${code}`);
    this.code = code;
  }
}

/** Executa o CLI sem sair do processo (o selftest exercita o CLI de fora, pelos mesmos caminhos). */
function execCli(argv, log = () => {}) {
  const dir = arg(argv, '--dir');
  const historico = arg(argv, '--historico', HISTORICO_PADRAO);
  if (argv.includes('--nota')) {
    const r = JSON.parse(readFileSync(arg(argv, '--nota'), 'utf8'));
    log(JSON.stringify(calcularNota(r)));
    return;
  }
  if (argv.includes('--check')) {
    const { tarefas, problemas } = lerMedicoes(dir);
    let h;
    try {
      h = lerHistorico(historico);
    } catch (e) {
      log(`NÃO MEDIDO: histórico ilegível — ${e.message}`);
      throw new Saida(2);
    }
    const { quedas, linhas } = checar(tarefas, h);
    linhas.forEach((l) => log(l));
    if (quedas.length) {
      log(`\nQUEDA acima de ${fmt(QUEDA_MAX)} em ${quedas.length} tarefa(s):`);
      for (const q of quedas) log(`  ✗ ${q.tarefa}: ${fmt(q.antes)} → ${fmt(q.agora)} — ${q.motivo} (referência: ${String(q.referencia ?? '').slice(0, 10)})`);
      throw new Saida(1);
    }
    if (problemas.length) {
      log(`\nNÃO MEDIDO (${problemas.length}): ${problemas.join(' · ')}`);
      throw new Saida(2);
    }
    if (!h.execucoes.length) log('\nSérie vazia: nada a comparar (primeira medição).');
    else log(`\nNenhuma tarefa caiu mais de ${fmt(QUEDA_MAX)}.`);
    return;
  }
  if (argv.includes('--append')) {
    const { tarefas, problemas } = lerMedicoes(dir);
    if (Object.keys(tarefas).length === 0) {
      log(`NÃO MEDIDO: ${problemas.join(' · ')}`);
      throw new Saida(2);
    }
    if (problemas.length) log(`aviso: ${problemas.join(' · ')} (registrado só o que foi medido)`);
    const h = lerHistorico(historico);
    const { novo } = acrescentar(h, tarefas, {
      sha: arg(argv, '--sha'),
      data: arg(argv, '--data', new Date().toISOString()),
      run: arg(argv, '--run'),
      evento: arg(argv, '--evento'),
    });
    if (novo) writeFileSync(historico, `${JSON.stringify(h, null, 2)}\n`);
    log(novo ? `registrada: run ${arg(argv, '--run')} (${Object.keys(tarefas).length} tarefas)` : `já registrada: run ${arg(argv, '--run')}`);
    return;
  }
  if (argv.includes('--resumo')) {
    const agora = dir ? lerMedicoes(dir).tarefas : null;
    log(resumo(lerHistorico(historico), agora && Object.keys(agora).length ? agora : null));
    return;
  }
  if (argv.includes('--write-doc')) {
    const doc = arg(argv, '--doc', DOC_PADRAO);
    const atual = readFileSync(doc, 'utf8');
    const novo = escreverDoc(atual, lerHistorico(historico));
    if (novo !== atual) writeFileSync(doc, novo);
    log(novo !== atual ? `${doc}: seção gerada atualizada` : `${doc}: já em dia`);
    return;
  }
  if (argv.includes('--promessas')) {
    const arq = arg(argv, '--promessas');
    if (!arq || !existsSync(arq)) {
      log(`NÃO MEDIDO: texto de venda ausente (${arq ?? 'sem caminho'})`);
      throw new Saida(2);
    }
    if (!existsSync(historico)) {
      log(`NÃO MEDIDO: série histórica ausente (${historico}) — sem nota não há prova, e isso não é verde`);
      throw new Saida(2);
    }
    const promessas = extrairPromessas(readFileSync(arq, 'utf8'));
    if (!promessas || !promessas.length) {
      log(`NÃO MEDIDO: ${arq} não tem as seções "## 1." a "## 4." com promessas (estrutura da regra 7)`);
      throw new Saida(2);
    }
    const piso = Number(arg(argv, '--piso', PISO_PROMESSA));
    const problemas = checarPromessas(promessas, lerHistorico(historico), piso);
    log(`${promessas.length} promessa(s) lida(s) em ${arq}; piso ${fmt(piso)}.`);
    if (problemas.length) {
      log(`\n${problemas.length} promessa(s) sem prova:`);
      problemas.forEach((p) => log(`  ✗ ${p}`));
      log('\nMova a frase para a §5 ("Ainda NÃO prometer") ou ligue a uma tarefa medida acima do piso.');
      throw new Saida(1);
    }
    log('Toda promessa cita uma tarefa medida, concluída e acima do piso.');
    return;
  }
  log('uso: --nota F | --append | --check | --resumo | --write-doc | --promessas F | --selftest (ver cabeçalho)');
  throw new Saida(2);
}

const ehCli = process.argv[1] && import.meta.url === new URL(`file://${process.argv[1]}`).href;
if (ehCli) {
  const argv = process.argv.slice(2);
  if (argv.includes('--selftest')) selftest();
  try {
    execCli(argv, (l) => console.log(l));
  } catch (e) {
    if (e instanceof Saida) process.exit(e.code);
    console.error(e);
    process.exit(2);
  }
}
