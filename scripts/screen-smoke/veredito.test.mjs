// Bite-test do veredito por rota (scripts/screen-smoke/veredito.mjs). Roda no job smoke-clientes.
import assert from 'node:assert/strict';
import { vereditoDaRota, ehRuido, RUIDO_CONSOLE, ehErro429, segundosDeEspera } from './veredito.mjs';
import { alertasPorCliente } from './select-routes.mjs';

const base = {
  rotaPath: '/sells', auth: true, finalUrl: 'https://oimpresso.com/sells', httpStatus: 200,
  loadErr: null, renderizou: true, det: { titulo: true, conteudo: true }, consoleErros: [], vision: { severidade: 'ok' },
};

// Tela normal → OK.
assert.equal(vereditoDaRota(base).verdict, 'OK');

// CONTROLE NEGATIVO: tela que não renderizou continua QUEBRADO, mesmo com juiz visual ok.
let v = vereditoDaRota({ ...base, renderizou: false, det: { titulo: true, conteudo: false } });
assert.equal(v.verdict, 'QUEBRADO');
assert.ok(v.motivos.some((m) => /não renderizou/.test(m)));

// HTTP 500 → QUEBRADO.
assert.equal(vereditoDaRota({ ...base, httpStatus: 500 }).verdict, 'QUEBRADO');

// Erro de console que NÃO está na lista de ruído continua derrubando a tela.
v = vereditoDaRota({ ...base, consoleErros: [{ texto: 'Failed to load resource: the server responded with a status of 500 ()', origem: 'https://oimpresso.com/sells/data' }] });
assert.equal(v.verdict, 'QUEBRADO');
assert.equal(v.reais.length, 1);

// Juiz visual "quebrado" sozinho derruba.
assert.equal(vereditoDaRota({ ...base, vision: { severidade: 'quebrado' } }).verdict, 'QUEBRADO');

// Redirecionou para /login numa rota auth → SEM-SESSAO, não QUEBRADO.
v = vereditoDaRota({ ...base, finalUrl: 'https://oimpresso.com/login', renderizou: true });
assert.equal(v.verdict, 'SEM-SESSAO');
// A própria rota /login não é SEM-SESSAO.
assert.equal(vereditoDaRota({ ...base, rotaPath: '/login', auth: false, finalUrl: 'https://oimpresso.com/login' }).verdict, 'OK');

// Cada entrada de ruído exige ORIGEM e TEXTO; nenhuma casa um 500 do próprio domínio.
for (const r of RUIDO_CONSOLE) {
  assert.ok(r.origem instanceof RegExp && r.texto instanceof RegExp && typeof r.motivo === 'string' && r.motivo.length > 10);
}
assert.equal(ehRuido({ texto: 'Failed to load resource: the server responded with a status of 500 ()', origem: 'https://oimpresso.com/sells' }), false);
assert.equal(ehRuido({ texto: 'pageerror: Cannot read properties of undefined', origem: '' }), false);

// ALERT por cliente distingue SEM-SESSAO de QUEBRADO.
assert.deepEqual(
  alertasPorCliente([{ label: 'venda', clientes: ['rota-livre'], verdict: 'SEM-SESSAO' }], 7),
  ['[smoke] ::error::ALERT smoke-clientes cliente=rota-livre run=7 venda=SEM-SESSAO'],
);

// ── Classificador × 429 (run 47897395977: toda tela http=429 saía QUEBRADO) ──────────────
const recusa429 = { texto: 'Failed to load resource: the server responded with a status of 429 ()', origem: 'https://oimpresso.com/sells' };
// Exatamente o que a run 47897395977 viu: doc 429, sem render, juiz "quebrado", console 429.
const limitado = { ...base, httpStatus: 429, renderizou: false, det: { titulo: false, conteudo: false }, consoleErros: [recusa429], vision: { severidade: 'quebrado' }, tentativas: 3 };
v = vereditoDaRota(limitado);
assert.equal(v.verdict, 'LIMITADO');
assert.ok(v.motivos.some((m) => /429/.test(m) && /3 tentativa/.test(m)));
assert.equal(v.reais.length, 0, 'o 429 não conta como erro de console da tela');

// 200 → OK; 500 → QUEBRADO (o limite não mudou isso).
assert.equal(vereditoDaRota({ ...base, httpStatus: 200 }).verdict, 'OK');
assert.equal(vereditoDaRota({ ...base, httpStatus: 500, renderizou: false }).verdict, 'QUEBRADO');

// CONTROLE: console com erro real continua QUEBRADO, com ou sem 429 junto.
const erroReal = { texto: 'pageerror: Cannot read properties of undefined', origem: '' };
assert.equal(vereditoDaRota({ ...base, consoleErros: [erroReal] }).verdict, 'QUEBRADO');
v = vereditoDaRota({ ...limitado, consoleErros: [recusa429, erroReal] });
assert.equal(v.verdict, 'QUEBRADO', '429 não pode esconder erro real de console');
assert.equal(v.reais.length, 1);
// Subrecurso 500 junto de um 429 continua QUEBRADO.
v = vereditoDaRota({ ...base, httpStatus: 200, consoleErros: [recusa429, { texto: 'Failed to load resource: the server responded with a status of 500 ()', origem: 'https://oimpresso.com/sells/data' }] });
assert.equal(v.verdict, 'QUEBRADO');
// Navegação que falhou junto de 429 continua QUEBRADO.
assert.equal(vereditoDaRota({ ...limitado, loadErr: 'net::ERR_CONNECTION_RESET' }).verdict, 'QUEBRADO');

// 429 só num subrecurso, tela renderizou e juiz ok → AVISO (visível, não quebrado).
v = vereditoDaRota({ ...base, consoleErros: [recusa429] });
assert.equal(v.verdict, 'AVISO');
// 429 num subrecurso e a tela não renderizou → LIMITADO (não medida).
assert.equal(vereditoDaRota({ ...base, renderizou: false, consoleErros: [recusa429] }).verdict, 'LIMITADO');

assert.equal(ehErro429(recusa429), true);
assert.equal(ehErro429({ texto: 'Failed to load resource: the server responded with a status of 4290 ()' }), false);

// Espera: Retry-After em segundos, em data HTTP, e backoff sem header; teto 120 s.
assert.equal(segundosDeEspera('7', 1), 7);
assert.equal(segundosDeEspera('600', 1), 120);
assert.equal(segundosDeEspera(undefined, 1), 20);
assert.equal(segundosDeEspera('', 2), 40);
assert.equal(segundosDeEspera(new Date(1_000_000 + 30_000).toUTCString(), 1, { agora: 1_000_000 }), 30);

// ALERT: LIMITADO sai como warning, separado do error.
assert.deepEqual(
  alertasPorCliente([
    { label: 'venda', clientes: ['rota-livre'], verdict: 'LIMITADO' },
    { label: 'ponto', clientes: ['wr2'], verdict: 'QUEBRADO' },
  ], 9),
  ['[smoke] ::error::ALERT smoke-clientes cliente=wr2 run=9 ponto=QUEBRADO',
   '[smoke] ::warning::ALERT smoke-clientes cliente=rota-livre run=9 venda=LIMITADO'],
);

console.log('veredito.test.mjs: OK');
