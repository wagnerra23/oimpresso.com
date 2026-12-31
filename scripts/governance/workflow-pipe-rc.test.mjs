#!/usr/bin/env node
// @ts-check
// SELF-TEST PERSISTENTE — o rc que decide um alarme NÃO pode vir de um pipe.
//
// POR QUE EXISTE (incidente 2026-08-14, auditoria do ciclo pedida por [W]):
// `protection-drift.yml` fazia
//
//     node scripts/governance/protection-drift.mjs | tee /tmp/drift.txt
//     rc=$?                       # <- rc do TEE, não do node
//     if [ $rc -ne 0 ]; then echo "::warning::..." ; fi
//     exit $rc
//
// `tee` sai 0 quase sempre → rc era SEMPRE 0 → o `::warning::` NUNCA disparava e o
// `exit $rc` sempre saía 0. O detector achava o 🔴 (e havia um real: o required
// `PHP / Pest (KB · MySQL)` sumido do vivo) e ninguém era avisado. Gate mudo com cara
// de cobertura — §5 2026-08-13 ("num pipeline o rc é do ÚLTIMO comando").
//
// O conserto sem este teste seria "escrito+lembrado" (ADR 0256): nada impede a próxima
// sessão de reintroduzir `rc=$?` depois de um pipe. Este arquivo é a defesa persistente.
//
// CASOS (o "caso de uso" desta máquina — cada um tem controle-negativo pareado):
//   UC-1 RUIM  pipe + `rc=$?` cru                    → DEVE detectar
//   UC-2 BOM   pipe + `rc=${PIPESTATUS[0]}`          → NÃO detecta (o conserto canônico)
//   UC-3 BOM   `set -o pipefail` antes do pipe       → NÃO detecta (o outro conserto válido)
//   UC-4 BOM   REDIRECT (`> f 2>&1`) + `rc=$?`       → NÃO detecta  ← evita o FP real:
//              o step "Ratchet" do sdd-scorecard.yml usa redirect e está CORRETO.
//   UC-5 BOM   `a || b` (não é pipe)                 → NÃO detecta
//   UC-6 CORPUS o repo inteiro                       → 0 ocorrências (senão falha)
//
// FP MEDIDO ANTES DE ARMAR (regra canon "ligue a máquina" §4): no corpus real havia
// 1 única ocorrência de `rc=$?` e 0 falso-positivo — o detector não acusa nenhum step
// legítimo. Por isso ele pode ser HARD (falha o job) em vez de advisory.
//
// ── 2ª FORMA (2026-12-30, emenda do #13725): captura que nunca roda ─────────
// `run:` sem `shell:` roda em `bash -e {0}` (com `shell: bash`, `-eo pipefail`). Nele
//
//     comando            |   comando; rc=$?   |   set -o pipefail
//     rc=$?              |                    |   comando | tee x; rc=${PIPESTATUS[0]}
//
// aborta no `comando` quando ele falha: o `rc=` e tudo que vem depois (case, ::error::,
// resumo) é código morto. Recibo real: run de 2026-12-15 do jana-aviso-dono-liga-biz1
// terminou em "exit code 3" sem nenhuma das mensagens que o passo escreve para esse caso.
// Conserto: `rc=0; comando || rc=$?`.
//   UC-7  fixtures da forma, CADA UMA conferida contra o bash de verdade (o detector só vale
//         se concordar com o que `bash -e` faz)
//   UC-8  CORPUS o repo inteiro → 0 ocorrências
//   UC-9  os passos consertados, extraídos do YAML e executados com `bash -e` contra comando
//         falso; o mutante com a forma antiga tem de perder o tratamento do erro
//   UC-10 os jana-*-biz1 consertados não disparam por push (gravam na empresa 1 em produção)
// FP MEDIDO ANTES DE ARMAR: ver o número no PR e em memory/LICOES_CODE.md (LC-30).
//
// Rodar: node scripts/governance/workflow-pipe-rc.test.mjs — exit 0 = passa.
//        --medir lista toda captura do corpus com a decisão do detector (não julga).

import { spawnSync } from 'node:child_process';
import { chmodSync, existsSync, mkdirSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = dirname(fileURLToPath(import.meta.url));
const ROOT = resolve(HERE, '..', '..');
const WF_DIR = join(ROOT, '.github', 'workflows');

// ── LÓGICA PURA (testável com fixtures, sem tocar o disco) ───────────────────
/**
 * Acha `rc=$?` cuja linha anterior significativa é um PIPE, sem pipefail no bloco.
 * Devolve [{linha, anterior}] — vazio = nenhum rc mascarado.
 * @param {string} texto conteúdo de um workflow (ou fixture)
 */
export function acharRcMascarado(texto) {
  const L = String(texto).split(/\r?\n/);
  const achados = [];
  for (let i = 0; i < L.length; i++) {
    if (!/^\s*rc=\$\?\s*$/.test(L[i])) continue;
    // 1ª linha anterior que não seja vazia nem comentário
    let j = i - 1;
    while (j >= 0 && (!L[j].trim() || /^\s*#/.test(L[j]))) j--;
    const ant = L[j] || '';
    // pipe REAL: `|` seguido de comando — exclui `||` (OR) e `|` de bloco YAML
    const ehPipe = /\|\s*[a-zA-Z_./$]/.test(ant) && !/\|\|/.test(ant);
    if (!ehPipe) continue; // redirect (`> f 2>&1`) e `a || b` saem aqui — os FPs conhecidos
    // pipefail declarado no bloco acima neutraliza o problema
    const janela = L.slice(Math.max(0, i - 20), i).join('\n');
    if (/set\s+-o\s+pipefail|set\s+-eo\s+pipefail|set\s+-euo\s+pipefail/.test(janela)) continue;
    achados.push({ linha: i + 1, anterior: ant.trim() });
  }
  return achados;
}

/**
 * Blocos `run:` de um workflow, por indentação (sem js-yaml: a lane não instala dependência).
 * @param {string} texto
 * @returns {{nome: string, shell: string, linha: number, corpo: string}[]} linha = 1ª do corpo
 */
export function blocosRun(texto) {
  const L = String(texto).split(/\r?\n/);
  const recuo = (l) => l.length - l.trimStart().length;
  const blocos = [];
  // `defaults: run: shell:` de workflow (recuo 4) ou de job (recuo 8). O de job vale só no job;
  // aqui basta o do workflow, e o do job é lido na busca para trás.
  const padrao = { wf: '', job: '' };
  for (let i = 0; i < L.length; i++) {
    if (/^ {2}[\w-]+:\s*$/.test(L[i])) padrao.job = '';
    if (/^\s*defaults:\s*$/.test(L[i])) {
      const sh = L.slice(i + 1, i + 5).map((l) => l.match(/^\s+shell:\s*(.+?)\s*$/)).find(Boolean);
      if (sh) padrao[recuo(L[i]) === 0 ? 'wf' : 'job'] = sh[1];
    }
    const m = L[i].match(/^(\s*)(- )?run:\s*(.*)$/);
    if (!m) continue;
    const col = m[1].length + (m[2] ? 2 : 0); // coluna das chaves do passo
    let corpo, fim = i;
    if (/^[|>][+-]?\d*\s*(#.*)?$/.test(m[3])) {
      const linhas = [];
      for (let j = i + 1; j < L.length && (!L[j].trim() || recuo(L[j]) > col); j++) { linhas.push(L[j]); fim = j; }
      const base = Math.min(...linhas.filter((l) => l.trim()).map(recuo));
      corpo = linhas.map((l) => l.slice(base)).join('\n');
    } else if (m[3]) corpo = m[3];
    else continue; // `defaults: run:` e afins
    // shell/name do mesmo passo: chaves na coluna `col`, antes e depois do run
    const irmas = [];
    if (!m[2]) for (let j = i - 1; j >= 0; j--) {
      if (!L[j].trim() || recuo(L[j]) > col) continue;
      if (recuo(L[j]) === col) { irmas.push(L[j].trim()); continue; }
      if (recuo(L[j]) === col - 2 && L[j].trimStart().startsWith('- ')) irmas.push(L[j].trim().slice(2));
      break;
    }
    for (let j = fim + 1; j < L.length; j++) {
      if (!L[j].trim() || recuo(L[j]) > col) continue;
      if (recuo(L[j]) !== col) break;
      irmas.push(L[j].trim());
    }
    const campo = (k) => (irmas.find((l) => l.startsWith(`${k}:`)) || '').slice(k.length + 1).trim();
    const nome = campo('name').replace(/^(['"])(.*)\1$/, '$2');
    blocos.push({ nome, shell: campo('shell') || padrao.job || padrao.wf, linha: fim === i ? i + 1 : i + 2, corpo });
  }
  return blocos;
}

/**
 * Comandos simples do bloco, na ordem, com o operador que veio ANTES de cada um. Aspas,
 * `$(...)`, comentário, continuação de linha e heredoc não viram comando.
 * @param {string} corpo
 */
function comandos(corpo) {
  const L = corpo.split('\n');
  const saida = [];
  let txt = '', op = '\n', ini = 0, aspa = '', prof = 0, heredocs = [];
  const fecha = (novoOp) => {
    if (txt.trim()) { saida.push({ op, txt: txt.trim(), linha: ini }); op = novoOp; } else if (novoOp !== '\n') op = novoOp;
    txt = '';
  };
  for (let n = 0; n < L.length; n++) {
    const l = L[n];
    for (let k = 0; k < l.length; k++) {
      const c = l[k];
      if (!txt.trim()) ini = n;
      if (aspa) { txt += c; if (c === '\\' && aspa === '"') txt += l[++k] ?? ''; else if (c === aspa) aspa = ''; continue; }
      if (c === '\\') { if (k < l.length - 1) txt += c + l[++k]; else txt += '\\'; continue; }
      if (c === '"' || c === "'") { aspa = c; txt += c; continue; }
      if (c === '#' && (k === 0 || /[\s;]/.test(l[k - 1]))) break;
      if (c === '(' && /[$<>]$/.test(txt)) { prof++; txt += c; continue; }
      if (prof) { if (c === '(') prof++; if (c === ')') prof--; txt += c; continue; }
      const hd = l.slice(k).match(/^<<(-?)\s*(['"]?)([A-Za-z_]\w*)\2/);
      if (hd && l[k - 1] !== '<') { heredocs.push(hd[3]); txt += hd[0]; k += hd[0].length - 1; continue; }
      const dois = l.slice(k, k + 2);
      if (dois === '&&' || dois === '||' || dois === ';;') { fecha(dois); k++; continue; }
      if (c === ';') { fecha(';'); continue; }
      if (c === '|') { fecha('|'); if (l[k + 1] === '&') k++; continue; }
      if (c === '&' && !/[<>]$/.test(txt) && l[k + 1] !== '>') { fecha('&'); continue; }
      txt += c;
    }
    if (aspa || prof) { txt += '\n'; continue; }
    if (/(^|[^\\])\\$/.test(l) && !/^\s*#/.test(l)) { txt = txt.replace(/\\$/, ' '); continue; }
    if (heredocs.length) {
      for (const fimDoc of heredocs) { do n++; while (n < L.length && L[n].trim() !== fimDoc); }
      heredocs = [];
    }
    fecha('\n');
  }
  fecha('\n');
  return saida;
}

const CAPTURA = /^(?:local\s+|export\s+)?[A-Za-z_]\w*=(["']?)(?:\$\?|\$\{\?\}|\$\{PIPESTATUS\[\d+\]\})\1$/;
const ABRE = /^(?:then|else|do|\{|\()\s+/; // `then rc=$?`: palavra que abre bloco colada no comando

/**
 * Capturas de rc de um bloco, com a decisão. `morta` = com errexit ligado, o comando de antes
 * derruba o bloco quando falha, então a captura só roda com 0.
 * @param {{shell: string, corpo: string}} bloco
 */
export function capturas({ shell, corpo }) {
  if (shell && !/^(bash|sh)\b/.test(shell)) return []; // pwsh, python, node
  let e = !shell || /^(bash|sh)$/.test(shell) || /\s-\w*e/.test(shell);
  let pf = shell === 'bash' || /pipefail/.test(shell || '');
  const cs = comandos(corpo);
  const achados = [];
  cs.forEach((c, i) => {
    const set = c.txt.match(/^set\s+(.+)$/);
    if (set) {
      const args = set[1].split(/\s+/);
      args.forEach((a, k) => {
        if (/^-\w*e/.test(a)) e = true;
        if (/^\+\w*e/.test(a)) e = false;
        const nomeOpt = /^[-+]\w*o$/.test(a) ? args[k + 1] : '';
        if (nomeOpt === 'pipefail') pf = a[0] === '-';
        if (nomeOpt === 'errexit') e = a[0] === '-';
      });
      return;
    }
    if (!CAPTURA.test(c.txt.replace(ABRE, ''))) return;
    const ant = cs[i - 1];
    let motivo = '';
    if (!e) motivo = 'set +e';
    else if (c.op === '||' || c.op === '&&') motivo = `captura depois de ${c.op}`;
    else if (!ant || ABRE.test(c.txt) || /(^|\s)(then|else|do|\{|\()$/.test(ant.txt) || c.op === ';;' || /\)$/.test(ant.txt) && !/\(/.test(ant.txt)) motivo = 'primeira do bloco (rc da condição)';
    else if (/^(if|while|until|elif|!)\s/.test(ant.txt)) motivo = 'rc de condição ou negação';
    else if (ant.op === '&&') motivo = 'lista && (só o último derruba)';
    else if (ant.op === '|' && !pf && /PIPESTATUS/.test(c.txt)) motivo = 'pipe sem pipefail';
    achados.push({ linha: c.linha, captura: c.txt, anterior: ant?.txt || '', morta: !motivo, motivo });
  });
  return achados;
}

/** @param {string} texto @returns {{linha: number, captura: string, anterior: string}[]} */
export function acharCapturaMorta(texto) {
  return blocosRun(texto).flatMap((b) => capturas(b).filter((c) => c.morta).map((c) => ({ ...c, linha: b.linha + c.linha })));
}

const arquivosDeRun = () => {
  const acoes = join(ROOT, '.github', 'actions');
  return [
    ...readdirSync(WF_DIR).filter((f) => /\.ya?ml$/.test(f)).map((f) => join(WF_DIR, f)),
    ...(existsSync(acoes) ? readdirSync(acoes).map((d) => join(acoes, d, 'action.yml')).filter((f) => existsSync(f)) : []),
  ];
};
const curto = (f) => f.slice(ROOT.length + 1).replace(/\\/g, '/').replace('.github/workflows/', '');

if (process.argv.includes('--medir')) {
  let nb = 0;
  for (const f of arquivosDeRun()) {
    for (const b of blocosRun(readFileSync(f, 'utf8'))) {
      nb++;
      for (const c of capturas(b)) console.log(`${c.morta ? 'MORTA' : 'viva '} ${curto(f)}:${b.linha + c.linha}  ${c.captura}  ${c.morta ? `<- ${c.anterior.slice(0, 70)}` : `(${c.motivo})`}`);
    }
  }
  console.log(`${arquivosDeRun().length} arquivos, ${nb} blocos run:`);
  process.exit(0);
}

// ── fixtures herméticas ──────────────────────────────────────────────────────
const FIX = {
  'UC-1 RUIM  pipe + rc=$? cru': {
    yml: '        run: |\n          node script.mjs | tee /tmp/x.txt\n          rc=$?\n          exit $rc\n',
    esperado: 1,
  },
  'UC-2 BOM   pipe + ${PIPESTATUS[0]}': {
    yml: '        run: |\n          node script.mjs | tee /tmp/x.txt\n          rc=${PIPESTATUS[0]}\n          exit $rc\n',
    esperado: 0,
  },
  'UC-3 BOM   set -o pipefail antes do pipe': {
    yml: '        run: |\n          set -o pipefail\n          node script.mjs | tee /tmp/x.txt\n          rc=$?\n',
    esperado: 0,
  },
  'UC-4 BOM   REDIRECT + rc=$? (o step Ratchet real do sdd-scorecard)': {
    yml: '        run: |\n          set +e\n          node scripts/governance/sdd-scorecard.mjs --ratchet > /tmp/r.txt 2>&1\n          rc=$?\n          cat /tmp/r.txt\n',
    esperado: 0,
  },
  'UC-5 BOM   `a || b` não é pipe': {
    yml: '        run: |\n          node script.mjs || echo "falhou"\n          rc=$?\n',
    esperado: 0,
  },
  'UC-1b RUIM comentário entre o pipe e o rc não esconde': {
    yml: '        run: |\n          node script.mjs | tee /tmp/x.txt\n          # comentário no meio\n          rc=$?\n',
    esperado: 1,
  },
};

let fails = 0;
const check = (nome, cond, extra = '') => {
  console.log(`${cond ? '[OK]' : '[FAIL]'} ${nome}${extra ? ' — ' + extra : ''}`);
  if (!cond) fails++;
};

console.log('workflow-pipe-rc — o rc que decide alarme não pode vir de pipe (§5 2026-08-13)\n');

for (const [nome, { yml, esperado }] of Object.entries(FIX)) {
  const got = acharRcMascarado(yml).length;
  check(nome, got === esperado, `detectou ${got}, esperado ${esperado}`);
}

// ── UC-6: o corpus real ──────────────────────────────────────────────────────
if (!existsSync(WF_DIR)) {
  check('UC-6 corpus: .github/workflows existe', false, 'diretório ausente — teste não pode medir');
} else {
  const arquivos = readdirSync(WF_DIR).filter((f) => /\.ya?ml$/.test(f));
  check('UC-6 corpus: há workflows pra varrer', arquivos.length > 0, `${arquivos.length} arquivo(s)`);
  const ofensores = [];
  for (const f of arquivos) {
    for (const a of acharRcMascarado(readFileSync(join(WF_DIR, f), 'utf8'))) {
      ofensores.push(`${f}:${a.linha} <- ${a.anterior.slice(0, 70)}`);
    }
  }
  check('UC-6 corpus: nenhum rc mascarado por pipe', ofensores.length === 0,
    ofensores.length ? `\n     ${ofensores.join('\n     ')}` : `${arquivos.length} workflows limpos`);
}

// ── UC-7: fixtures da captura morta, conferidas contra o bash de verdade ─────
// `F` é uma função que devolve 7. O bash decide a verdade: a captura é morta se o valor 7 nunca
// chega à variável. O detector tem de dizer o mesmo. `esperado` existe para a fixture não poder
// mudar de lado sem ninguém ver.
const sandbox = mkdtempSync(join(tmpdir(), 'pipe-rc-'));
const emBash = (corpo, flags, env = {}) => {
  const arq = join(sandbox, 'passo.sh');
  writeFileSync(arq, corpo);
  const r = spawnSync('bash', [...flags, 'passo.sh'], { cwd: sandbox, encoding: 'utf8', timeout: 30000, env: { ...process.env, ...env } });
  return { rc: r.status, saida: `${r.stdout || ''}${r.stderr || ''}`, erro: r.error };
};
const MORTA = [
  ['linha própria', 'F\nrc=$?'],
  ['depois de ;', 'F; rc=$?'],
  ['set -uo pipefail não desliga o -e', 'set -uo pipefail\nF > /dev/null 2>&1\nrc=$?'],
  ['comentário e linha vazia no meio', 'F\n\n# nota\nrc=$?'],
  ['nome qualquer e entre aspas', 'F\nCODIGO="$?"'],
  ['comando em várias linhas', 'F a \\\n  b\nrc=$?'],
  ['set +e e depois set -e', 'set +e\ntrue\nset -e\nF\nrc=$?'],
  ['pipefail + PIPESTATUS', 'set -o pipefail\nF | cat; rc=${PIPESTATUS[0]}'],
  ['atribuição por $(...)', 'x="$(F)"\nrc=$?'],
  ['aspas com quebra de linha', 'F "a\nb"\nrc=$?'],
  ['shell: bash explícito', 'F | cat\nrc=${PIPESTATUS[0]}', 'bash'],
];
const VIVA = [
  ['|| rc=$?', 'rc=0; F || rc=$?'],
  ['|| rc=$? com pipe e pipefail', 'set -o pipefail\nrc=0\nF | cat || rc=$?'],
  ['set +e antes', 'set +e\nF\nrc=$?'],
  ['set +e; ... set -e', 'set -euo pipefail\nset +e\nF\nrc=$?\nset -e'],
  ['PIPESTATUS sem pipefail', 'F | cat\nrc=${PIPESTATUS[0]}'],
  ['no else', 'if F; then\n  true\nelse\n  rc=$?\nfi'],
  ['em || { ... }', 'F || {\n  rc=$?\n}'],
  ['lista &&', 'F && true\nrc=$?'],
  ['shell sem -e', 'F\nrc=$?', 'bash {0}'],
];
console.log('');
for (const [grupo, morta] of /** @type {const} */ ([[MORTA, true], [VIVA, false]])) {
  for (const [nome, corpo, shell = ''] of grupo) {
    const variavel = (corpo.match(/([A-Za-z_]\w*)="?\$(?:\?|\{PIPE)/) || [])[1];
    const flags = shell === 'bash' ? ['--noprofile', '--norc', '-eo', 'pipefail'] : shell ? [] : ['-e'];
    const real = emBash(`F() { return 7; }\n${corpo}\necho "CHEGOU=$${variavel}"\n`, flags);
    const yml = `    steps:\n      - name: x\n${shell ? `        shell: ${shell}\n` : ''}        run: |\n${corpo.split('\n').map((l) => (l ? `          ${l}` : '')).join('\n')}\n      - uses: y\n`;
    const detectou = acharCapturaMorta(yml).length > 0;
    const bashDiz = !real.saida.includes('CHEGOU=7');
    check(`UC-7 ${morta ? 'RUIM' : 'BOM '}  ${nome}`, !real.erro && real.rc !== null && bashDiz === morta && detectou === morta,
      `bash: ${bashDiz ? 'não chega' : 'chega'} (rc ${real.rc}${real.erro ? `, ${real.erro.message}` : ''}) · detector: ${detectou ? 'morta' : 'viva'}`);
  }
}
check('UC-7 heredoc não é código do bloco', acharCapturaMorta("      - run: |\n          cat > x.sh <<'SH'\n          F\n          rc=$?\n          SH\n").length === 0);
check('UC-7 número da linha é o do arquivo', acharCapturaMorta('a: 1\n      - run: |\n          F\n          rc=$?\n')[0]?.linha === 4);

// ── UC-8: o corpus real ──────────────────────────────────────────────────────
{
  const arquivos = arquivosDeRun();
  const blocos = arquivos.flatMap((f) => blocosRun(readFileSync(f, 'utf8')));
  const vistas = blocos.flatMap(capturas).length;
  // Corpus vazio ou parser cego não vira verde.
  check('UC-8 corpus: o parser lê blocos e capturas', blocos.length > 500 && vistas > 10, `${arquivos.length} arquivos, ${blocos.length} blocos run:, ${vistas} capturas`);
  const mortas = arquivos.flatMap((f) => acharCapturaMorta(readFileSync(f, 'utf8')).map((a) => `${curto(f)}:${a.linha} ${a.captura} <- ${a.anterior.slice(0, 70)}`));
  check('UC-8 corpus: nenhuma captura de rc morta por bash -e', mortas.length === 0, mortas.length ? `\n     ${mortas.join('\n     ')}` : 'limpo');
}

// ── UC-9: os passos consertados, como o runner roda ──────────────────────────
// Tudo falso e local: `ssh_exec.sh`, `pest` e a sonda são stubs no sandbox. Um passo que chame
// ssh/curl/gh direto ou use `${{ }}` não é executado.
const stub = (rel, corpo) => { const p = join(sandbox, rel); mkdirSync(dirname(p), { recursive: true }); writeFileSync(p, corpo); chmodSync(p, 0o755); };
const passoReal = (wf, nome) => blocosRun(readFileSync(join(WF_DIR, wf), 'utf8')).find((b) => b.nome === nome);
const RESUMO = join(sandbox, 'resumo.md');
const rodar = (corpo, env) => {
  writeFileSync(RESUMO, '');
  const r = emBash(corpo, ['-e'], { RUNNER_TEMP: '.', RDIR: '/nao/existe', GITHUB_STEP_SUMMARY: 'resumo.md', ...env });
  return { ...r, resumo: readFileSync(RESUMO, 'utf8') };
};
stub('ssh_exec.sh', '#!/usr/bin/env bash\nprintf "%s\\n" "$FALSO_SAIDA"\nexit "$FALSO_RC"\n');
stub('vendor/bin/pest', '#!/usr/bin/env bash\necho pest-falso\nexit "$PEST_RC"\n');
stub('scripts/design/tema-escuro-probe.mjs', "console.log('sonda-falsa'); process.exitCode = Number(process.env.SONDA_RC);\n");

/** Desfaz o conserto: `v=0` some e `cmd || v=$?` volta a ser `cmd` + `v=$?`. */
const formaAntiga = (corpo) => corpo.replace(/^( *)(.+?) \|\| (\w+)=\$\?$/gm, '$1$2\n$1$3=$?');

const aviso = (d1) => JSON.stringify({ antes: {}, gravou: d1, depois: { 1: d1, 4: false, 98: false, 99: false } });
const envio = (d1) => JSON.stringify({ antes: {}, gravou: d1, depois: Object.fromEntries([[1, d1], [4, false], [98, false], [99, false]].map(([b, v]) => [b, { empresa: v }])) });
const PASSOS = [
  ...[['jana-aviso-dono-liga-biz1.yml', aviso], ['jana-envio-cliente-liga-biz1.yml', envio]].map(([wf, json]) => ({
    wf, nome: 'Liga na empresa 1 e confere',
    casos: [
      { nome: 'comando cai sem JSON', env: { FALSO_RC: '3', FALSO_SAIDA: 'conexao recusada' }, rc: 2, saida: '::error::saída sem JSON (rc=3)' },
      { nome: 'comando recusa com JSON', env: { FALSO_RC: '3', FALSO_SAIDA: json(false) }, rc: 1, saida: '::error::', resumo: '- gravou: false' },
      { nome: 'JSON bom com rc≠0 não vira verde', env: { FALSO_RC: '5', FALSO_SAIDA: json(true) }, rc: 1, saida: '::error::', resumo: '- gravou: true' },
      { nome: 'sucesso', env: { FALSO_RC: '0', FALSO_SAIDA: json(true) }, rc: 0, resumo: '- gravou: true', sucesso: true },
    ],
  })),
  {
    wf: 'jana-dono-troca-biz1.yml', nome: 'Troca o owner_id da empresa 1 (1 → 635) e confere',
    casos: [
      { nome: 'script recusa', env: { FALSO_RC: '3', FALSO_SAIDA: '{"parou":"motivo"}' }, rc: 3, resumo: '"parou":"motivo"' },
      { nome: 'sucesso', env: { FALSO_RC: '0', FALSO_SAIDA: '{"gravou":true}' }, rc: 0, resumo: '"gravou":true', sucesso: true },
    ],
  },
  {
    wf: 'visual-regression.yml', nome: 'Tema escuro · Pages de produção vs baseline',
    casos: [
      { nome: 'pest vermelho', env: { PEST_RC: '2', SONDA_RC: '0' }, rc: 1, resumo: 'pest_rc=2 · sonda_rc=0' },
      { nome: 'sonda vermelha', env: { PEST_RC: '0', SONDA_RC: '1' }, rc: 1, resumo: 'pest_rc=0 · sonda_rc=1' },
      { nome: 'sonda não mediu', env: { PEST_RC: '0', SONDA_RC: '2' }, rc: 1, resumo: 'pest_rc=0 · sonda_rc=2' },
      { nome: 'os dois vermelhos', env: { PEST_RC: '1', SONDA_RC: '2' }, rc: 1, resumo: 'pest_rc=1 · sonda_rc=2' },
      { nome: 'sucesso', env: { PEST_RC: '0', SONDA_RC: '0' }, rc: 0, resumo: 'pest_rc=0 · sonda_rc=0', sucesso: true },
    ],
  },
];
console.log('');
for (const p of PASSOS) {
  const b = passoReal(p.wf, p.nome);
  const seguro = !!b && !b.shell && !/\$\{\{|(^|[\s;|&(])(ssh|scp|curl|gh)\s/m.test(b.corpo);
  check(`UC-9 ${p.wf}: achei o passo "${p.nome}" e ele só chama o que é falso aqui`, seguro);
  if (!seguro) continue;
  const corpo = b.corpo.replaceAll('/tmp/', './');
  const antigo = formaAntiga(corpo);
  check(`UC-9 ${p.wf}: o passo usa \`|| rc=$?\` (o mutante muda algo)`, antigo !== corpo);
  const bate = (r, c) => r.rc === c.rc && r.saida.includes(c.saida || '') && r.resumo.includes(c.resumo || '');
  for (const c of p.casos) {
    const r = rodar(corpo, c.env);
    check(`UC-9 ${p.wf}: ${c.nome}`, bate(r, c), `rc ${r.rc}${bate(r, c) ? '' : ` (esperado ${c.rc})\n${r.saida.slice(0, 600)}\nresumo: ${r.resumo.slice(0, 300) || '(vazio)'}`}`);
    if (c.sucesso || antigo === corpo) continue;
    const m = rodar(antigo, c.env);
    check(`UC-9 ${p.wf}: ${c.nome} — mutante com a forma antiga perde o tratamento`, !bate(m, c) && m.resumo === '', `rc ${m.rc}, resumo vazio`);
  }
}

// ── UC-10: mergear o conserto não pode executar a gravação em produção ───────
for (const wf of ['jana-aviso-dono-liga-biz1.yml', 'jana-envio-cliente-liga-biz1.yml', 'jana-dono-troca-biz1.yml']) {
  const t = readFileSync(join(WF_DIR, wf), 'utf8').split(/\r?\n/);
  const i = t.indexOf('on:');
  const on = t.slice(i + 1).slice(0, t.slice(i + 1).findIndex((l) => /^\S/.test(l))).map((l) => l.trim()).filter((l) => l && !l.startsWith('#'));
  check(`UC-10 ${wf}: só dispara à mão`, i >= 0 && on.join() === 'workflow_dispatch:', on.join(' '));
}
rmSync(sandbox, { recursive: true, force: true });

console.log(fails
  ? `\nFALHOU (${fails}) — use \${PIPESTATUS[0]} ou 'set -o pipefail' antes do pipe; sob bash -e, capture com 'rc=0; comando || rc=$?'.`
  : '\nOK — fixtures boa/ruim discriminam e o corpus está limpo.');
process.exit(fails ? 1 : 0);
