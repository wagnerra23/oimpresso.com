// Coletor de uso real (resources/js/Lib/usabilidade/coletor.ts): fila em memória,
// início/fim de tarefa pelos eventos do Inertia, contagens sem ler conteúdo e
// isolamento de falha. Router falso = emissor de eventos com a forma do Inertia.

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
  iniciarColetaUsabilidade,
  INTERVALO_MS,
  type EventoUsabilidade,
  type RouterLike,
} from '@/Lib/usabilidade/coletor';

const TAREFAS = {
  venda_balcao: ['Sells/Create', 'Sells/CreateV3'],
  cliente_novo: ['Cliente/Create'],
  receber_titulo: ['Financeiro/Unificado/Index'],
  os_oficina: ['OficinaAuto/ServiceOrders/Create'],
};

function routerFalso() {
  const ouvintes: Record<string, Array<(e: CustomEvent) => void>> = {};
  const router: RouterLike = {
    on(evento, cb) {
      (ouvintes[evento] ??= []).push(cb);
      return () => {
        ouvintes[evento] = (ouvintes[evento] ?? []).filter((x) => x !== cb);
      };
    },
  };
  const emitir = (evento: string, detail: unknown) => {
    for (const cb of ouvintes[evento] ?? []) cb(new CustomEvent(evento, { detail }));
  };
  return { router, emitir };
}

/** Simula uma visita Inertia não-GET: start → (navigate) → success|error → finish. */
function submeter(
  emitir: (e: string, d: unknown) => void,
  url: string,
  destino: string,
  erros: Record<string, string> = {},
) {
  emitir('start', { visit: { method: 'post', url: new URL(url, 'http://x') } });
  if (Object.keys(erros).length > 0) {
    emitir('error', { errors: erros });
  } else {
    emitir('navigate', { page: { component: destino, props: { errors: {} } } });
    emitir('success', { page: { component: destino, props: { errors: {} } } });
  }
  emitir('finish', { visit: {} });
}

function lotes(enviar: ReturnType<typeof vi.fn>): EventoUsabilidade[] {
  return enviar.mock.calls.flatMap(([corpo]) => JSON.parse((corpo as URLSearchParams).get('lote') ?? '[]'));
}

let agora = 0;
let parar: () => void = () => {};

beforeEach(() => {
  vi.useFakeTimers();
  agora = 1_000;
  document.body.innerHTML = '<input id="a" /><input id="b" /><button id="ok">ok</button>';
});

afterEach(() => {
  parar();
  vi.useRealTimers();
  document.body.innerHTML = '';
});

function ligar(telaInicial: string, extra: Partial<Parameters<typeof iniciarColetaUsabilidade>[0]> = {}) {
  const { router, emitir } = routerFalso();
  const enviar = vi.fn();
  parar = iniciarColetaUsabilidade({
    router,
    tarefas: TAREFAS,
    telaInicial,
    agora: () => agora,
    enviar,
    token: () => 'tok',
    ...extra,
  });
  return { emitir, enviar };
}

describe('coletor de uso real', () => {
  it('venda concluída: tempo, cliques e campos distintos, enviado no ato de concluir', () => {
    const { emitir, enviar } = ligar('Sells/Create');
    const a = document.getElementById('a')!;
    const b = document.getElementById('b')!;
    a.dispatchEvent(new Event('input', { bubbles: true }));
    a.dispatchEvent(new Event('input', { bubbles: true })); // mesmo campo: conta 1
    b.dispatchEvent(new Event('input', { bubbles: true }));
    document.getElementById('ok')!.click();
    document.getElementById('ok')!.click();
    agora += 12_345;
    submeter(emitir, '/pos', 'Sells/Show');

    expect(enviar).toHaveBeenCalledTimes(1);
    const [evento] = lotes(enviar);
    expect(evento).toEqual({
      tarefa: 'venda_balcao',
      tela: 'Sells/Create',
      resultado: 'concluiu',
      duracao_ms: 12_345,
      cliques: 2,
      campos: 2,
      erros_validacao: 0,
      erros_console: 0,
      v: 1,
    });
    expect((enviar.mock.calls[0][0] as URLSearchParams).get('_token')).toBe('tok');
  });

  it('nunca envia o texto digitado: o lote só tem as chaves do contrato', () => {
    const { emitir, enviar } = ligar('Cliente/Create');
    const a = document.getElementById('a') as HTMLInputElement;
    a.value = 'Maria Teste doc 98765';
    a.dispatchEvent(new Event('input', { bubbles: true }));
    submeter(emitir, '/contacts', 'Cliente/Show');

    const corpo = (enviar.mock.calls[0][0] as URLSearchParams).toString();
    expect(corpo).not.toContain('Maria');
    expect(corpo).not.toContain('98765');
    expect(Object.keys(lotes(enviar)[0]).sort()).toEqual(
      ['campos', 'cliques', 'duracao_ms', 'erros_console', 'erros_validacao', 'resultado', 'tarefa', 'tela', 'v'],
    );
  });

  it('erro de validação conta as chaves e não conclui; o reenvio sem erro conclui', () => {
    const { emitir, enviar } = ligar('OficinaAuto/ServiceOrders/Create');
    document.getElementById('ok')!.click();
    submeter(emitir, '/oficina-auto/ordens-servico', '', { placa: 'x', km: 'y' });
    expect(enviar).not.toHaveBeenCalled();
    submeter(emitir, '/oficina-auto/ordens-servico', 'OficinaAuto/ServiceOrders/Show');
    const [evento] = lotes(enviar);
    expect(evento.resultado).toBe('concluiu');
    expect(evento.erros_validacao).toBe(2);
    expect(evento.cliques).toBe(1);
  });

  it('sair da tela depois de interagir = abandonou, enviado na troca de página', () => {
    const { emitir, enviar } = ligar('Sells/CreateV3');
    document.getElementById('ok')!.click();
    agora += 4_000;
    emitir('navigate', { page: { component: 'Sells/Index' } });

    // Sem esperar o relógio: a troca de página já envia.
    const eventos = lotes(enviar);
    expect(eventos).toHaveLength(1);
    expect(eventos[0]).toMatchObject({ tarefa: 'venda_balcao', tela: 'Sells/CreateV3', resultado: 'abandonou', duracao_ms: 4_000 });
  });

  it('entrar e sair sem tocar em nada não vira tentativa', () => {
    const { emitir, enviar } = ligar('Sells/Create');
    emitir('navigate', { page: { component: 'Sells/Index' } });
    vi.advanceTimersByTime(INTERVALO_MS);
    expect(enviar).not.toHaveBeenCalled();
  });

  it('tela fora das tarefas não coleta nada', () => {
    const { emitir, enviar } = ligar('Produto/Index');
    document.getElementById('ok')!.click();
    submeter(emitir, '/pos', 'Sells/Show');
    vi.advanceTimersByTime(INTERVALO_MS);
    expect(enviar).not.toHaveBeenCalled();
  });

  it('erro de console durante a tarefa é contado, sem a mensagem', () => {
    const falso = { error: vi.fn() } as unknown as Console;
    const { emitir, enviar } = ligar('Sells/Create', { console: falso });
    document.getElementById('ok')!.click();
    falso.error('segredo do erro');
    submeter(emitir, '/pos', 'Sells/Show');
    expect(lotes(enviar)[0].erros_console).toBe(1);
    expect((enviar.mock.calls[0][0] as URLSearchParams).toString()).not.toContain('segredo');
  });

  it('receber título: só conta a partir do diálogo de Receber e conclui na baixa', () => {
    document.body.innerHTML = `
      <button id="fora">filtro</button>
      <div role="dialog" data-contract="dialogo-de-baixa"><h2>Receber lançamento</h2><button id="confirma">Confirmar</button></div>`;
    const { emitir, enviar } = ligar('Financeiro/Unificado/Index');
    document.getElementById('fora')!.click(); // fora do diálogo: não inicia
    agora += 9_000;
    document.getElementById('confirma')!.click();
    agora += 2_000;
    submeter(emitir, '/financeiro/unificado/77/baixar', 'Financeiro/Unificado/Index');
    const [evento] = lotes(enviar);
    expect(evento).toMatchObject({ tarefa: 'receber_titulo', resultado: 'concluiu', cliques: 1, duracao_ms: 2_000 });
  });

  it('diálogo de PAGAR não é a tarefa receber_titulo', () => {
    document.body.innerHTML =
      '<div role="dialog" data-contract="dialogo-de-baixa"><h2>Pagar lançamento</h2><button id="confirma">Confirmar</button></div>';
    const { emitir, enviar } = ligar('Financeiro/Unificado/Index');
    document.getElementById('confirma')!.click();
    submeter(emitir, '/financeiro/unificado/77/baixar', 'Financeiro/Unificado/Index');
    vi.advanceTimersByTime(INTERVALO_MS);
    expect(enviar).not.toHaveBeenCalled();
  });

  it('falha no envio nunca propaga para a tela', () => {
    const { emitir } = ligar('Sells/Create', {
      enviar: () => {
        throw new Error('rede caiu');
      },
    });
    document.getElementById('ok')!.click();
    expect(() => submeter(emitir, '/pos', 'Sells/Show')).not.toThrow();
  });

  it('pagehide abandona a tentativa e envia', () => {
    const { enviar } = ligar('Cliente/Create');
    document.getElementById('ok')!.click();
    window.dispatchEvent(new Event('pagehide'));
    expect(lotes(enviar)[0]).toMatchObject({ tarefa: 'cliente_novo', resultado: 'abandonou' });
  });

  it('desligar restaura o console e remove os ouvintes', () => {
    const falso = { error: vi.fn() } as unknown as Console;
    const original = falso.error;
    const { enviar } = ligar('Sells/Create', { console: falso });
    expect(falso.error).not.toBe(original);
    parar();
    expect(falso.error).toBe(original);
    document.getElementById('ok')!.click();
    window.dispatchEvent(new Event('pagehide'));
    expect(enviar).not.toHaveBeenCalled();
  });
});
