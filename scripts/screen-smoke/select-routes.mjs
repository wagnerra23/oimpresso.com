/**
 * Seleciona as rotas do smoke pós-deploy e mantém explícito o que não foi medido.
 *
 * Antes, qualquer Page fora de routes.json caía silenciosamente nas três rotas
 * nav_critical. O job podia ficar verde tendo aberto dashboard/vendas, sem visitar a
 * tela que disparou o workflow. `unmatched` é o canário desse falso verde.
 *
 * `doDiff` = quantas rotas selecionadas têm o `source` no diff. Com `unmatched` e `doDiff` > 0,
 * o smoke abre as que têm rota e AINDA reprova por NÃO MEDIDO: uma tela sem rota não esconde
 * mais o veredito das outras. Com `doDiff` = 0 não há o que medir e nada é aberto.
 */
export function selectSmokeRoutes(routes, screens) {
  const value = String(screens || '__NAV__');
  const changed = value.split(',').map((item) => item.trim()).filter(Boolean);
  const manual = value === '__MANUAL__';
  const navOnly = value === '__NAV__';

  // __CLIENTES__ → só as rotas que um cliente vivo usa (campo `clientes` em routes.json).
  // Roda em TODO deploy, mexa ou não em tela: a pergunta é "o que a Larissa e a WR2 abrem
  // amanhã ainda abre?", não "a tela deste diff abre?". Nada fica unmatched aqui porque o
  // conjunto não depende do diff; o NÃO MEDIDO do diff segue com o job `smoke`.
  if (value === '__CLIENTES__') {
    return { routes: routes.filter((route) => clientesDa(route).length > 0), unmatched: [], doDiff: 0 };
  }
  if (manual) return { routes: [...routes], unmatched: [], doDiff: 0 };
  if (navOnly) return { routes: routes.filter((route) => route.nav_critical), unmatched: [], doDiff: 0 };

  const declaredSources = new Set(routes.map((route) => route.source).filter(Boolean));
  const unmatched = changed.filter((source) => !declaredSources.has(source));
  const noDiff = (route) => Boolean(route.source) && changed.includes(route.source);
  const selected = routes.filter((route) => route.nav_critical || noDiff(route));
  return { routes: selected, unmatched, doDiff: routes.filter(noDiff).length };
}

/** Clientes vivos que usam a rota (`clientes: ["rota-livre"]`). Ausente ou inválido = nenhum. */
export function clientesDa(route) {
  return Array.isArray(route?.clientes) ? route.clientes.filter((c) => typeof c === 'string' && c) : [];
}

/**
 * Linhas `ALERT smoke-clientes cliente=<x> ...`. Rota quebrada ou não exercida sai como
 * `::error::`; rota LIMITADO (429 depois das tentativas) sai como `::warning::` numa linha
 * própria — continua visível e grep-ável, mas não acusa a tela de quebrada.
 */
export function alertasPorCliente(results, runId = 'local') {
  const erros = new Map();
  const avisos = new Map();
  const juntar = (mapa, c, item) => { if (!mapa.has(c)) mapa.set(c, []); mapa.get(c).push(item); };
  for (const r of results) {
    const ruim = r.skipped ? 'NAO-EXERCIDA'
      : ['QUEBRADO', 'SEM-SESSAO', 'MANUTENCAO'].includes(r.verdict) ? r.verdict : null;
    const limitado = !r.skipped && r.verdict === 'LIMITADO';
    for (const c of clientesDa(r)) {
      if (ruim) juntar(erros, c, `${r.label}=${ruim}`);
      else if (limitado) juntar(avisos, c, `${r.label}=LIMITADO`);
    }
  }
  return [
    ...[...erros].map(([c, itens]) => `[smoke] ::error::ALERT smoke-clientes cliente=${c} run=${runId} ${itens.join(' ')}`),
    ...[...avisos].map(([c, itens]) => `[smoke] ::warning::ALERT smoke-clientes cliente=${c} run=${runId} ${itens.join(' ')}`),
  ];
}
