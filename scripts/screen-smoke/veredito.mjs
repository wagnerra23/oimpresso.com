// ─────────────────────────────────────────────────────────────────────────────
// Veredito de UMA rota do smoke — lógica pura, sem browser, testada em veredito.test.mjs.
//
// Separa o que antes saía tudo como QUEBRADO:
//   • SEM-SESSAO — a rota auth redirecionou para /login: o robô não estava logado ali.
//                  Não é a tela quebrada, é a medição que não aconteceu (continua falhando o job).
//   • QUEBRADO   — a tela não renderizou: HTTP ≥ 500, navegação falhou, tela branca, erro de
//                  console que NÃO está na lista de ruído, ou o juiz visual disse "quebrado".
//   • AVISO / OK — renderizou.
//
// Ruído de console: SÓ entra aqui o que foi medido e explicado, com o motivo ao lado. Padrão
// genérico ("Failed to load resource", "error") é proibido: esconderia 500 de verdade.
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Erros de console sabidamente inofensivos para o smoke. Cada entrada casa por ORIGEM (URL do
 * recurso que falhou) e por TEXTO juntos — nunca só pelo texto.
 */
export const RUIDO_CONSOLE = [
  // (vazio até a medição do log dizer o que é — ver PR que criou este arquivo)
];

/** true se o erro de console está na lista explícita de ruído. */
export function ehRuido(erro, lista = RUIDO_CONSOLE) {
  const texto = String(erro?.texto ?? '');
  const origem = String(erro?.origem ?? '');
  return lista.some((r) => r.origem.test(origem) && r.texto.test(texto));
}

/**
 * @param {object} m
 * @param {string} m.rotaPath        caminho pedido (ex.: /sells)
 * @param {boolean} m.auth           a rota exige login
 * @param {string|null} m.finalUrl   URL depois dos redirects
 * @param {number|null} m.httpStatus status do documento principal
 * @param {string|null} m.loadErr    erro de navegação
 * @param {boolean} m.renderizou     a espera de render terminou com conteúdo
 * @param {{titulo:boolean,conteudo:boolean}|null} m.det
 * @param {{texto:string,origem:string}[]} m.consoleErros
 * @param {{severidade:string}} m.vision
 */
export function vereditoDaRota(m) {
  const motivos = [];
  const erros = m.consoleErros || [];
  const reais = erros.filter((e) => !ehRuido(e));
  const ignorados = erros.length - reais.length;

  let finalPath = '';
  try { finalPath = m.finalUrl ? new URL(m.finalUrl).pathname : ''; } catch { finalPath = ''; }
  if (m.auth && !String(m.rotaPath).startsWith('/login') && finalPath.startsWith('/login')) {
    return { verdict: 'SEM-SESSAO', motivos: [`redirecionou para ${finalPath} — o robô não estava logado nesta rota`], reais, ignorados };
  }

  if (m.loadErr) motivos.push(`navegação falhou: ${m.loadErr}`);
  if (m.httpStatus != null && m.httpStatus >= 500) motivos.push(`HTTP ${m.httpStatus}`);
  if (m.httpStatus != null && m.httpStatus >= 400 && m.httpStatus < 500) motivos.push(`HTTP ${m.httpStatus}`);
  if (!m.renderizou) motivos.push('a Page não renderizou conteúdo dentro do teto de espera');
  if (!m.det || !m.det.conteudo || !m.det.titulo) motivos.push('tela branca/sem título (sinais determinísticos)');
  if (reais.length) motivos.push(`${reais.length} erro(s) de console`);
  if (m.vision?.severidade === 'quebrado') motivos.push('juiz visual: quebrado');

  if (motivos.length) return { verdict: 'QUEBRADO', motivos, reais, ignorados };
  return { verdict: m.vision?.severidade === 'aviso' ? 'AVISO' : 'OK', motivos, reais, ignorados };
}
