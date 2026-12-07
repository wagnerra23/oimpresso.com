// Bite-test do veredito por rota (scripts/screen-smoke/veredito.mjs). Roda no job smoke-clientes.
import assert from 'node:assert/strict';
import { vereditoDaRota, ehRuido, RUIDO_CONSOLE } from './veredito.mjs';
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

console.log('veredito.test.mjs: OK');
