// Coletor de USO REAL das tarefas principais (venda de balcão, cliente novo,
// receber título, OS da oficina). Alimenta as dimensões de uso real da nota de
// usabilidade (screen-grade), que sem medição ficam fora da nota.
//
// ZERO dado pessoal: o coletor NUNCA lê valor de campo, texto digitado, nome,
// documento nem valor em R$. Conta cliques, campos distintos em que houve
// digitação (por referência de elemento, não por conteúdo), erros de validação
// (só a QUANTIDADE de chaves de erro), erros de console (só a quantidade) e tempo.
// Papel, hash de sessão e empresa são postos pelo SERVIDOR.
//
// Leve e sem travar a tela: listeners passivos em captura, fila em memória,
// envio em lote por navigator.sendBeacon (fetch keepalive de reserva). Flush ao
// concluir, ao trocar de página, ao sair da aba e a cada INTERVALO_MS. Toda
// falha é engolida — medição nunca afeta a tela.
//
// Só é carregado (import dinâmico em app.tsx) quando o servidor diz
// `usabilidade.ligada` (config usabilidade.telemetria.ligada).

import { ehAdiantamento } from '@/Lib/navegar-no-shell';
import { REGRAS_DAS_TAREFAS, type RegraTarefa } from './tarefas';

export const VERSAO_COLETOR = 1;
export const ENDPOINT = '/usabilidade/eventos';
export const INTERVALO_MS = 30_000;
export const MAX_FILA = 50;

export type Resultado = 'concluiu' | 'abandonou';

export type EventoUsabilidade = {
  tarefa: string;
  tela: string;
  resultado: Resultado;
  duracao_ms: number;
  cliques: number;
  campos: number;
  erros_validacao: number;
  erros_console: number;
  v: number;
};

type Tentativa = {
  tarefa: string;
  regra: RegraTarefa;
  tela: string;
  inicio: number;
  cliques: number;
  campos: WeakSet<EventTarget>;
  nCampos: number;
  errosValidacao: number;
  errosConsole: number;
  interagiu: boolean;
  dialogo: Element | null;
};

type Desligar = () => void;

type VisitaDoEvento = { method?: string; url?: unknown; prefetch?: boolean; async?: boolean; showProgress?: boolean; only?: string[] };

/** Subconjunto do router do Inertia que o coletor usa (injetável no teste). */
export type RouterLike = {
  on: (evento: string, cb: (e: CustomEvent) => void) => Desligar;
};

export type Dependencias = {
  router: RouterLike;
  tarefas: Record<string, string[]>;
  telaInicial: string;
  agora?: () => number;
  enviar?: (corpo: URLSearchParams) => void;
  janela?: Window;
  documento?: Document;
  token?: () => string;
  console?: Console;
};

function enviarPadrao(corpo: URLSearchParams): void {
  try {
    if (typeof navigator !== 'undefined' && typeof navigator.sendBeacon === 'function') {
      // URLSearchParams = form-urlencoded (tipo "simples"): o Laravel lê `_token`
      // e `lote` como input normal, sem header de CSRF.
      if (navigator.sendBeacon(ENDPOINT, corpo)) return;
    }
    void fetch(ENDPOINT, { method: 'POST', body: corpo, keepalive: true, credentials: 'same-origin' }).catch(() => {});
  } catch {
    // medição nunca afeta a tela
  }
}

function tokenPadrao(doc: Document): string {
  return (doc.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
}

function caminho(url: unknown): string {
  try {
    if (url instanceof URL) return url.pathname;
    return new URL(String(url), 'http://x').pathname;
  } catch {
    return '';
  }
}

/** Liga o coletor. Devolve a função que desliga tudo (usada no teste). */
export function iniciarColetaUsabilidade(dep: Dependencias): Desligar {
  const agora = dep.agora ?? (() => Date.now());
  const janela = dep.janela ?? window;
  const doc = dep.documento ?? document;
  const enviar = dep.enviar ?? enviarPadrao;
  const token = dep.token ?? (() => tokenPadrao(doc));

  let fila: EventoUsabilidade[] = [];
  let tela = dep.telaInicial;
  let tentativa: Tentativa | null = null;
  let emVoo = false;
  let submitPendente = false;
  const desligar: Desligar[] = [];

  const seguro = <A extends unknown[]>(fn: (...a: A) => void) => (...a: A) => {
    try {
      fn(...a);
    } catch {
      // medição nunca afeta a tela
    }
  };

  const tarefaDaTela = (t: string, inicio: RegraTarefa['inicio']): string | null => {
    for (const [id, telas] of Object.entries(dep.tarefas)) {
      const regra = REGRAS_DAS_TAREFAS[id];
      if (regra && regra.inicio === inicio && telas.includes(t)) return id;
    }
    return null;
  };

  const nova = (tarefa: string, regra: RegraTarefa, dialogo: Element | null = null): Tentativa => ({
    tarefa,
    regra,
    tela,
    inicio: agora(),
    cliques: 0,
    campos: new WeakSet(),
    nCampos: 0,
    errosValidacao: 0,
    errosConsole: 0,
    interagiu: false,
    dialogo,
  });

  const flush = () => {
    if (fila.length === 0) return;
    const lote = fila.slice(0, MAX_FILA);
    fila = fila.slice(MAX_FILA);
    const corpo = new URLSearchParams();
    corpo.set('_token', token());
    corpo.set('lote', JSON.stringify(lote));
    enviar(corpo);
  };

  const finalizar = (resultado: Resultado) => {
    const t = tentativa;
    tentativa = null;
    if (!t) return;
    // Entrou e saiu sem tocar em nada: visita, não tentativa.
    if (resultado === 'abandonou' && !t.interagiu) return;
    fila.push({
      tarefa: t.tarefa,
      tela: t.tela,
      resultado,
      duracao_ms: Math.max(0, Math.round(agora() - t.inicio)),
      cliques: t.cliques,
      campos: t.nCampos,
      erros_validacao: t.errosValidacao,
      erros_console: t.errosConsole,
      v: VERSAO_COLETOR,
    });
    if (fila.length > MAX_FILA) fila = fila.slice(-MAX_FILA);
    if (resultado === 'concluiu') flush();
  };

  const avaliarTela = () => {
    if (tentativa) {
      const telas = dep.tarefas[tentativa.tarefa] ?? [];
      const saiu = !telas.includes(tela);
      const dialogoFechou = tentativa.regra.inicio === 'dialogo' && tentativa.dialogo !== null && !tentativa.dialogo.isConnected;
      if (saiu || dialogoFechou) finalizar('abandonou');
    }
    if (!tentativa) {
      const id = tarefaDaTela(tela, 'tela');
      const regra = id ? REGRAS_DAS_TAREFAS[id] : undefined;
      if (id && regra) tentativa = nova(id, regra);
    }
  };

  /** Clique/digitação: conta e, pra tarefa de diálogo, pode iniciar a tentativa. */
  const interacao = (alvo: EventTarget | null, tipo: 'clique' | 'campo') => {
    if (tentativa && tentativa.regra.inicio === 'dialogo' && tentativa.dialogo && !tentativa.dialogo.isConnected) {
      finalizar('abandonou');
    }
    if (!tentativa && alvo instanceof Element) {
      const id = tarefaDaTela(tela, 'dialogo');
      const regra = id ? REGRAS_DAS_TAREFAS[id] : null;
      if (id && regra?.noDialogo?.(alvo)) {
        tentativa = nova(id, regra, alvo.closest('[role="dialog"], [data-contract]'));
      }
    }
    if (!tentativa) return;
    if (tentativa.regra.inicio === 'dialogo' && (!(alvo instanceof Element) || !tentativa.regra.noDialogo?.(alvo))) {
      return; // clique fora do diálogo não é desta tarefa
    }
    tentativa.interagiu = true;
    if (tipo === 'clique') {
      tentativa.cliques += 1;
    } else if (alvo && !tentativa.campos.has(alvo)) {
      tentativa.campos.add(alvo);
      tentativa.nCampos += 1;
    }
  };

  // ── DOM ────────────────────────────────────────────────────────────────
  const aoClicar = seguro((e: Event) => interacao(e.target, 'clique'));
  const aoDigitar = seguro((e: Event) => interacao(e.target, 'campo'));
  doc.addEventListener('click', aoClicar, { capture: true, passive: true });
  doc.addEventListener('input', aoDigitar, { capture: true, passive: true });
  desligar.push(() => doc.removeEventListener('click', aoClicar, { capture: true }));
  desligar.push(() => doc.removeEventListener('input', aoDigitar, { capture: true }));

  // Erros de console: só a contagem, nunca a mensagem.
  const contarErro = () => {
    if (tentativa) tentativa.errosConsole += 1;
  };
  const con = dep.console ?? console;
  const consoleErrorOriginal = con.error;
  con.error = function (...args: unknown[]) {
    try {
      contarErro();
    } catch {
      // nada
    }
    return consoleErrorOriginal.apply(this, args as []);
  };
  desligar.push(() => {
    con.error = consoleErrorOriginal;
  });
  const aoErroJanela = seguro(() => contarErro());
  janela.addEventListener('error', aoErroJanela);
  janela.addEventListener('unhandledrejection', aoErroJanela);
  desligar.push(() => janela.removeEventListener('error', aoErroJanela));
  desligar.push(() => janela.removeEventListener('unhandledrejection', aoErroJanela));

  // Saída da aba: abandona a tentativa em curso e envia o que houver.
  const aoSair = seguro(() => {
    if (tentativa) finalizar('abandonou');
    flush();
  });
  const aoOcultar = seguro(() => {
    if (doc.visibilityState === 'hidden') flush();
  });
  janela.addEventListener('pagehide', aoSair);
  doc.addEventListener('visibilitychange', aoOcultar);
  desligar.push(() => janela.removeEventListener('pagehide', aoSair));
  desligar.push(() => doc.removeEventListener('visibilitychange', aoOcultar));

  const relogio = janela.setInterval(seguro(flush), INTERVALO_MS);
  desligar.push(() => janela.clearInterval(relogio));

  // ── Inertia ────────────────────────────────────────────────────────────
  desligar.push(
    dep.router.on('start', seguro((e: CustomEvent) => {
      const visita = (e.detail as { visit?: VisitaDoEvento })?.visit;
      if (ehAdiantamento(visita)) return; // o mouse parou no menu: não é uma visita da pessoa
      emVoo = true;
      const metodo = String(visita?.method ?? 'get').toLowerCase();
      if (tentativa && metodo !== 'get' && tentativa.regra.conclui.test(caminho(visita?.url))) {
        submitPendente = true;
      }
    })),
  );
  desligar.push(
    dep.router.on('error', seguro((e: CustomEvent) => {
      const erros = (e.detail as { errors?: Record<string, unknown> })?.errors ?? {};
      if (tentativa) tentativa.errosValidacao += Object.keys(erros).length;
      submitPendente = false;
    })),
  );
  desligar.push(
    dep.router.on('success', seguro((e: CustomEvent) => {
      const pagina = (e.detail as { page?: { component?: string; props?: { errors?: object } } })?.page;
      if (pagina?.component) tela = pagina.component;
      const semErros = Object.keys(pagina?.props?.errors ?? {}).length === 0;
      if (submitPendente && semErros) finalizar('concluiu');
      submitPendente = false;
    })),
  );
  desligar.push(
    dep.router.on('navigate', seguro((e: CustomEvent) => {
      const pagina = (e.detail as { page?: { component?: string } })?.page;
      const anterior = tela;
      if (pagina?.component) tela = pagina.component;
      if (!emVoo) avaliarTela(); // visita em voo: espera o desfecho (success/finish)
      if (tela !== anterior && !emVoo) flush(); // "ao trocar de página"
    })),
  );
  desligar.push(
    dep.router.on('finish', seguro((e: CustomEvent) => {
      if (ehAdiantamento((e?.detail as { visit?: VisitaDoEvento } | undefined)?.visit)) return;
      emVoo = false;
      submitPendente = false;
      avaliarTela();
      flush(); // fim de visita = troca de página (no-op com fila vazia)
    })),
  );

  avaliarTela();

  return () => {
    for (const d of desligar.splice(0)) {
      try {
        d();
      } catch {
        // nada
      }
    }
  };
}
