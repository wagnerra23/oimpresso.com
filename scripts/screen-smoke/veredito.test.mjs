// Bite-test do veredito por rota (scripts/screen-smoke/veredito.mjs). Roda no job smoke-clientes.
import assert from 'node:assert/strict';
import { readFileSync, readdirSync, existsSync } from 'node:fs';
import { vereditoDaRota, ehRuido, RUIDO_CONSOLE, ehErro429, segundosDeEspera, motivoDaVisao, CODIGOS_SEM_CREDITO, CAUSAS_DO_JUIZ, perguntaDoJuiz, lerJuizo } from './veredito.mjs';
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

// ── SEM-PACOTE (run 52805404333: 16 rotas recusadas saíam QUEBRADO) ──────────────────────
const urlJur = 'https://oimpresso.com/juridico';
const recusa403 = { texto: 'Failed to load resource: the server responded with a status of 403 ()', origem: urlJur };
const recusada = { ...base, rotaPath: '/juridico', finalUrl: urlJur, httpStatus: 403, consoleErros: [recusa403], vision: { severidade: 'nao-medido' }, semPacote: { pacotes: ['juridico_module'], http: 403 } };
v = vereditoDaRota(recusada);
assert.equal(v.verdict, 'SEM-PACOTE');
assert.ok(v.motivos.some((m) => /juridico_module/.test(m)));
// A recusa do Laravel é curta e não "renderiza" (texto < 40): continua sendo a recusa esperada.
assert.equal(vereditoDaRota({ ...recusada, renderizou: false, det: { titulo: true, conteudo: false } }).verdict, 'SEM-PACOTE');
// CONTROLES: sem declaração, o mesmo 403 é QUEBRADO; status diferente do declarado também.
assert.equal(vereditoDaRota({ ...recusada, semPacote: undefined }).verdict, 'QUEBRADO');
assert.equal(vereditoDaRota({ ...recusada, semPacote: { pacotes: ['x_module'], http: 404 } }).verdict, 'QUEBRADO');
assert.equal(vereditoDaRota({ ...recusada, httpStatus: 500 }).verdict, 'QUEBRADO');
// A recusa não esconde outro erro, nem vale para outro endereço, nem para sessão perdida.
assert.equal(vereditoDaRota({ ...recusada, consoleErros: [recusa403, erroReal] }).verdict, 'QUEBRADO');
assert.equal(vereditoDaRota({ ...recusada, consoleErros: [{ ...recusa403, origem: 'https://oimpresso.com/api/x' }] }).verdict, 'QUEBRADO');
assert.equal(vereditoDaRota({ ...recusada, loadErr: 'net::ERR_ABORTED' }).verdict, 'QUEBRADO');
assert.equal(vereditoDaRota({ ...recusada, finalUrl: 'https://oimpresso.com/outra' }).verdict, 'QUEBRADO');
assert.equal(vereditoDaRota({ ...recusada, finalUrl: 'https://oimpresso.com/login' }).verdict, 'SEM-SESSAO');
// Pacote liberado: a rota abre e volta a ser medida como qualquer outra, com a declaração esquecida.
const aberta = { ...recusada, httpStatus: 200, consoleErros: [], vision: { severidade: 'ok' } };
assert.equal(vereditoDaRota(aberta).verdict, 'OK');
assert.equal(vereditoDaRota({ ...aberta, renderizou: false }).verdict, 'QUEBRADO');

// routes.json real: declaração bem formada, nunca em rota de cliente vivo, e pacote que existe no código.
const raiz = new URL('../../', import.meta.url);
const rotas = JSON.parse(readFileSync(new URL('./routes.json', import.meta.url), 'utf8')).routes;
// A chave do pacote mora no DataController ou na constante PACOTE do Services/*Acesso.php.
const donos = readdirSync(new URL('Modules/', raiz)).flatMap((m) => {
  const servicos = new URL(`Modules/${m}/Services/`, raiz);
  const acesso = existsSync(servicos) ? readdirSync(servicos).filter((a) => a.endsWith('Acesso.php')).map((a) => new URL(a, servicos)) : [];
  return [new URL(`Modules/${m}/Http/Controllers/DataController.php`, raiz), ...acesso].filter((u) => existsSync(u));
});
assert.ok(donos.length > 10, 'donos dos pacotes não encontrados — a checagem ficaria vazia');
const codigo = donos.map((u) => readFileSync(u, 'utf8')).join('\n');
for (const r of rotas.filter((x) => 'sem_pacote' in x)) {
  assert.ok(r.auth === true && !r.clientes && !r.nav_critical, `${r.label}: sem_pacote não cabe em rota pública, de cliente ou de navegação`);
  assert.ok([403, 404].includes(r.sem_pacote.http), `${r.label}: http deve ser 403 ou 404`);
  assert.ok(Array.isArray(r.sem_pacote.pacotes) && r.sem_pacote.pacotes.length, `${r.label}: pacotes vazio`);
  for (const p of r.sem_pacote.pacotes) assert.ok(codigo.includes(`'${p}'`), `${r.label}: pacote ${p} não existe em nenhum módulo`);
}

// ── Juiz visual × lista vazia (run 53052094341: /sells da empresa 225, sem venda, saía QUEBRADO) ──
const semVendas = { ok: false, severidade: 'quebrado', causa: 'sem_dados', problemas: ['Tabela de vendas vazia'], resumo: 'x' };
assert.equal(vereditoDaRota({ ...base, vision: lerJuizo(semVendas) }).verdict, 'AVISO', 'lista vazia fica visível, sem derrubar');
assert.ok(lerJuizo(semVendas).problemas.some((p) => /lista vazia/.test(p)));
// CONTROLES: toda outra causa, causa ausente ou inventada continua derrubando.
for (const causa of [...CAUSAS_DO_JUIZ.filter((c) => c !== 'sem_dados'), undefined, 'outra']) {
  assert.equal(vereditoDaRota({ ...base, vision: lerJuizo({ ...semVendas, causa }) }).verdict, 'QUEBRADO', `causa ${causa}`);
}
// A lista vazia não esconde o que os outros sinais viram: consulta que falhou, tela que não veio, 500.
const vazia = { ...base, vision: lerJuizo(semVendas) };
assert.equal(vereditoDaRota({ ...vazia, consoleErros: [{ texto: 'Failed to load resource: the server responded with a status of 500 ()', origem: 'https://oimpresso.com/sells' }] }).verdict, 'QUEBRADO');
assert.equal(vereditoDaRota({ ...vazia, renderizou: false }).verdict, 'QUEBRADO');
assert.equal(vereditoDaRota({ ...vazia, httpStatus: 500 }).verdict, 'QUEBRADO');
// Resposta normal passa como veio; resposta sem forma vira aviso, como antes.
assert.equal(lerJuizo({ ok: true, severidade: 'ok', causa: 'nenhuma' }).severidade, 'ok');
assert.equal(lerJuizo({}).severidade, 'aviso');
// A pergunta oferece exatamente as causas que o código sabe ler.
for (const c of CAUSAS_DO_JUIZ) assert.ok(perguntaDoJuiz('sells-index').includes(`"${c}"`), `pergunta sem a causa ${c}`);

// ── Visão: o código do erro separa conta sem crédito de limite de taxa ───────────────────
const corpo = (code, message = 'x') => JSON.stringify({ error: { code, type: 'erro', message } });
assert.deepEqual(motivoDaVisao(429, corpo('credit_balance_exhausted')), { texto: 'OpenAI HTTP 429 erro=credit_balance_exhausted', codigo: 'credit_balance_exhausted', semCredito: true });
assert.equal(motivoDaVisao(429, corpo('insufficient_quota')).semCredito, true);
assert.equal(motivoDaVisao(429, corpo('rate_limit_exceeded')).semCredito, false);
assert.equal(motivoDaVisao(502, '<html>').texto, 'OpenAI HTTP 502 erro=sem-codigo');
// A mensagem livre pode ecoar pedaço da chave: nunca vai para o log.
assert.ok(!motivoDaVisao(401, corpo('invalid_api_key', 'Incorrect API key provided: sk-FALSA')).texto.includes('sk-'));
// Paridade com a lista canônica do PHP.
const php = readFileSync(new URL('Modules/Jana/Console/Commands/HealthCheckCommand.php', raiz), 'utf8').match(/QUOTA_CODIGOS_SEM_CREDITO = \[([^\]]+)\]/);
assert.ok(php, 'lista canônica não encontrada em HealthCheckCommand');
assert.deepEqual([...CODIGOS_SEM_CREDITO].sort(), [...php[1].matchAll(/'([^']+)'/g)].map((m) => m[1]).sort());

console.log('veredito.test.mjs: OK');
