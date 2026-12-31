// ─────────────────────────────────────────────────────────────────────────────
// Veredito de UMA rota do smoke — lógica pura, sem browser, testada em veredito.test.mjs.
//
// Separa o que antes saía tudo como QUEBRADO:
//   • SEM-SESSAO — a rota auth redirecionou para /login: o robô não estava logado ali.
//                  Não é a tela quebrada, é a medição que não aconteceu (continua falhando o job).
//   • QUEBRADO   — a tela não renderizou: HTTP ≥ 500, navegação falhou, tela branca, erro de
//                  console que NÃO está na lista de ruído, ou o juiz visual disse "quebrado"
//                  por outra causa que não a falta de registros (lerJuizo).
//   • LIMITADO   — o servidor respondeu 429 (limite de taxa) mesmo depois das tentativas. A tela
//                  não foi medida; não é tela quebrada. Sai em amarelo (warning), visível no resumo.
//   • MANUTENCAO — um deploy pôs produção em manutenção durante o smoke e ela não acabou no teto de
//                  espera. A tela não foi medida; não é tela quebrada, e o job não fica verde.
//   • SEM-PACOTE — a rota declara em routes.json que a empresa do smoke não tem o pacote do módulo, e
//                  respondeu exatamente a recusa declarada. A trava funcionou; a tela não foi medida.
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

/** true se o erro de console é um recurso recusado com HTTP 429 (limite de taxa). */
export function ehErro429(erro) {
  return /status of 429\b/.test(String(erro?.texto ?? ''));
}

/**
 * Segundos a esperar antes de tentar de novo depois de um 429. Usa `Retry-After` (segundos ou
 * data HTTP) quando vem; senão backoff 20 s, 40 s, 80 s… Teto `max` para não estourar o job.
 */
export function segundosDeEspera(retryAfter, tentativa, { base = 20, max = 120, agora = Date.now() } = {}) {
  const bruto = String(retryAfter ?? '').trim();
  let s = null;
  if (/^\d+$/.test(bruto)) s = Number(bruto);
  else if (bruto) {
    const t = Date.parse(bruto);
    if (!Number.isNaN(t)) s = Math.ceil((t - agora) / 1000);
  }
  if (s == null || s < 1) s = base * 2 ** Math.max(0, tentativa - 1);
  return Math.min(s, max);
}

/**
 * true se a resposta é o `artisan down` de um deploy, e não outro 503. A prova são os cabeçalhos
 * `Refresh` e `Retry-After` juntos, que saem do `--refresh` e do `--retry` do deploy.yml. O corpo não
 * serve: `abort(503)` da aplicação mostra a mesma página (errors/503.blade.php).
 * @param {number|null|undefined} status
 * @param {Record<string,string>} [cabecalhos] nomes em minúsculas, como o Playwright devolve
 */
export function ehManutencao(status, cabecalhos) {
  const numero = (nome) => /^\d+$/.test(String(cabecalhos?.[nome] ?? '').trim());
  return status === 503 && numero('refresh') && numero('retry-after');
}

/**
 * true se a rota declarou `sem_pacote` e o documento respondeu exatamente a recusa declarada, no
 * próprio endereço. Outro status (500, 404 no lugar de 403…) não é a recusa esperada.
 */
export function ehRecusaEsperada({ semPacote, httpStatus, finalUrl, rotaPath }) {
  if (!semPacote || httpStatus == null || httpStatus !== semPacote.http) return false;
  try { return new URL(finalUrl).pathname === new URL(rotaPath, finalUrl).pathname; } catch { return false; }
}

/**
 * Códigos com que a OpenAI diz "conta sem crédito". Esperar e tentar de novo não resolve. A lista
 * canônica é HealthCheckCommand::QUOTA_CODIGOS_SEM_CREDITO; veredito.test.mjs reprova se divergir.
 */
export const CODIGOS_SEM_CREDITO = ['insufficient_quota', 'credit_balance_exhausted'];

/**
 * Lê o motivo de uma resposta de erro da OpenAI. Só devolve o CÓDIGO (enum): a mensagem livre pode
 * ecoar pedaço da chave e este texto vai para log, resumo e review.md.
 */
export function motivoDaVisao(status, corpo) {
  let erro = null;
  try { erro = JSON.parse(corpo)?.error; } catch { /* corpo não é JSON */ }
  const codigo = [erro?.code, erro?.type].find((c) => /^[a-z][a-z_]{2,60}$/.test(String(c ?? ''))) || null;
  return { texto: `OpenAI HTTP ${status} erro=${codigo || 'sem-codigo'}`, codigo, semCredito: CODIGOS_SEM_CREDITO.includes(codigo) };
}

/** O que o juiz visual pode apontar como causa. Só `sem_dados` não é defeito da tela. */
export const CAUSAS_DO_JUIZ = ['nenhuma', 'tela_branca', 'erro_visivel', 'layout', 'componente', 'sem_dados'];

/** O que se pergunta ao juiz visual. A empresa do smoke é fictícia e quase vazia (RUNBOOK §4e). */
export function perguntaDoJuiz(label) {
  return `Esta é a tela "${label}" de um ERP em produção logo após um deploy, aberta numa empresa de teste quase sem cadastro. Ela renderizou CORRETAMENTE ou está QUEBRADA (tela branca, mensagem de erro visível, layout destruído, pedaço da tela faltando)? Lista, tabela ou gráfico vazio e totais zerados são esperados nessa empresa e NÃO são defeito, desde que o resto da tela (título, menu, filtros, cabeçalho da tabela) esteja inteiro. Responda SÓ com JSON, sem texto fora dele: {"ok": true|false, "severidade": "ok"|"aviso"|"quebrado", "causa": "nenhuma"|"tela_branca"|"erro_visivel"|"layout"|"componente"|"sem_dados", "problemas": ["..."], "resumo": "uma frase curta em pt-BR"}. Use "sem_dados" só quando a ÚNICA observação for falta de registros; havendo qualquer outro problema, use a causa dele.`;
}

/**
 * Lê a resposta do juiz. "Quebrado" só por falta de registros vira AVISO: continua visível, sem acusar a
 * tela (run 53052094341). Causa ausente ou fora da lista não absolve ninguém: segue "quebrado".
 */
export function lerJuizo(resposta) {
  const dita = ['ok', 'aviso', 'quebrado'].includes(resposta?.severidade) ? resposta.severidade : 'aviso';
  const causa = CAUSAS_DO_JUIZ.includes(resposta?.causa) ? resposta.causa : null;
  const soSemDados = dita === 'quebrado' && causa === 'sem_dados';
  return {
    ok: !!resposta?.ok,
    severidade: soSemDados ? 'aviso' : dita,
    causa,
    problemas: [...(Array.isArray(resposta?.problemas) ? resposta.problemas : []), ...(soSemDados ? ['lista vazia na empresa do smoke: não conta como tela quebrada'] : [])],
    resumo: String(resposta?.resumo || '').slice(0, 240),
  };
}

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
 * @param {{pacotes:string[],http:number}} [m.semPacote] recusa esperada, declarada em routes.json
 * @param {boolean} [m.docEmManutencao] o documento respondeu a página de manutenção até o teto
 * @param {string[]} [m.recursosEmManutencao] URLs de recursos que responderam manutenção
 * @param {number} [m.tentativas] quantas vezes a navegação foi tentada (429 → retry)
 */
export function vereditoDaRota(m) {
  const motivos = [];
  const erros = m.consoleErros || [];
  const reais = erros.filter((e) => !ehRuido(e));
  const ignorados = erros.length - reais.length;

  // O que está na tela é a página de manutenção: nada do que se mediu ali é da tela pedida.
  const naoMedida = ['produção em manutenção (deploy em curso)', 'tela não medida — não é tela quebrada'];
  if (m.docEmManutencao) return { verdict: 'MANUTENCAO', motivos: naoMedida, reais: [], ignorados };

  let finalPath = '';
  try { finalPath = m.finalUrl ? new URL(m.finalUrl).pathname : ''; } catch { finalPath = ''; }
  if (m.auth && !String(m.rotaPath).startsWith('/login') && finalPath.startsWith('/login')) {
    return { verdict: 'SEM-SESSAO', motivos: [`redirecionou para ${finalPath} — o robô não estava logado nesta rota`], reais, ignorados };
  }

  // A tela abriu, mas um recurso dela pegou a manutenção. Só vale se não houver outro erro de console,
  // de navegação ou de HTTP do documento: a manutenção não esconde falha.
  const urlsManutencao = m.recursosEmManutencao || [];
  if (urlsManutencao.length && !m.loadErr && !(m.httpStatus >= 400)) {
    const outros = reais.filter((e) => !(e.texto.includes('status of 503') && urlsManutencao.includes(e.origem)));
    if (!outros.length) return { verdict: 'MANUTENCAO', motivos: naoMedida, reais: [], ignorados };
  }

  // 429 = o servidor recusou por limite de taxa (LIMITADO). A tela NÃO foi medida: render,
  // sinais e juiz visual são consequência da recusa, não defeito da tela. Mas qualquer outro
  // problema real (5xx, 4xx que não seja 429, navegação, erro de console que não é 429) continua
  // derrubando para QUEBRADO: o limite não esconde falha.
  const errosLimite = reais.filter(ehErro429);
  const reaisSemLimite = reais.filter((e) => !ehErro429(e));
  const limitado = m.httpStatus === 429 || errosLimite.length > 0;
  if (limitado) {
    const outros = [];
    if (m.loadErr) outros.push(`navegação falhou: ${m.loadErr}`);
    if (m.httpStatus != null && m.httpStatus !== 429 && m.httpStatus >= 400) outros.push(`HTTP ${m.httpStatus}`);
    if (reaisSemLimite.length) outros.push(`${reaisSemLimite.length} erro(s) de console`);
    const limite = m.httpStatus === 429
      ? `HTTP 429 (limite de taxa${m.tentativas ? ` após ${m.tentativas} tentativa(s)` : ''})`
      : `${errosLimite.length} recurso(s) recusado(s) com 429`;
    if (outros.length) return { verdict: 'QUEBRADO', motivos: [...outros, limite], reais: reaisSemLimite, ignorados, limitados: errosLimite.length };
    const telaOk = m.httpStatus !== 429 && m.renderizou && m.det?.conteudo && m.det?.titulo && m.vision?.severidade !== 'quebrado';
    if (telaOk) return { verdict: 'AVISO', motivos: [limite], reais: reaisSemLimite, ignorados, limitados: errosLimite.length };
    return { verdict: 'LIMITADO', motivos: [limite, 'tela não medida — não é tela quebrada'], reais: reaisSemLimite, ignorados, limitados: errosLimite.length };
  }

  // Recusa por falta de pacote, declarada na lista. O único erro de console aceito é o do próprio
  // documento recusado; qualquer outro problema segue para QUEBRADO.
  if (ehRecusaEsperada(m) && !m.loadErr) {
    const daRecusa = (e) => e.origem === m.finalUrl && e.texto.includes(`status of ${m.httpStatus} `);
    const outros = reais.filter((e) => !daRecusa(e));
    if (!outros.length) {
      return { verdict: 'SEM-PACOTE', motivos: [`HTTP ${m.httpStatus} esperado: a empresa do smoke não tem ${m.semPacote.pacotes.join(' + ')}`, 'tela não medida — não é tela quebrada'], reais: [], ignorados };
    }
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
