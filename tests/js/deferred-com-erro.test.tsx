// `DeferredComErro` — o padrão do DS para prop adiada (`Inertia::defer`) que não chega.
//
// O QUE MEDE: quando a visita que PEDIU a prop adiada termina e a prop não veio (500, 503, rede),
// o esqueleto dá lugar ao `Alert` do DS com "Tentar de novo"; o botão recarrega SÓ aquelas props,
// sem o diálogo de erro do Inertia; enquanto tenta, volta o esqueleto; quando a prop chega, o erro
// some e o conteúdo aparece; se a nova tentativa também falhar, o foco volta ao botão.
//
// CONTROLES, para o caso não passar por um harness que nunca renderiza o erro:
//   · antes de a visita terminar: só o esqueleto, sem alerta (conexão lenta não é erro);
//   · a visita terminando COM a prop: conteúdo, sem alerta;
//   · visita que pediu OUTRA prop: sem alerta;
//   · visita cancelada/interrompida: sem alerta.
//
// O `router` é falso mas fiel ao que o componente usa do real: `on(nome, cb)` devolve o
// desinscritor, e `start`/`finish` chegam com `detail.visit`. O `<Deferred>` falso mostra o
// fallback enquanto alguma prop está `undefined` — o mesmo critério do componente real.

import { describe, it, expect, afterEach, beforeEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent, act } from '@testing-library/react';

type Visita = { only?: string[]; cancelled?: boolean; interrupted?: boolean };
type Ouvinte = (e: { detail: { visit: Visita } }) => boolean | void;
const ouvintes: Record<string, Set<Ouvinte>> = {};
const reload = vi.fn();
const pagina: { props: Record<string, unknown> } = { props: {} };

vi.mock('@inertiajs/react', () => ({
  Deferred: ({ children, data, fallback }: any) => {
    const chaves: string[] = Array.isArray(data) ? data : [data];
    return chaves.every((k) => pagina.props[k] !== undefined) ? <>{children}</> : <>{fallback}</>;
  },
  usePage: () => ({ props: pagina.props }),
  router: {
    on: (nome: string, cb: Ouvinte) => {
      (ouvintes[nome] ??= new Set()).add(cb);
      return () => ouvintes[nome].delete(cb);
    },
    reload: (...a: unknown[]) => reload(...a),
  },
}));

import DeferredComErro from '@/Components/shared/DeferredComErro';

const emitir = (nome: 'start' | 'finish', visit: Visita) =>
  act(() => {
    ouvintes[nome]?.forEach((cb) => cb({ detail: { visit } }));
  });

// O core abre o modal de erro se NENHUM ouvinte devolver `false`. `true` = o modal abriria.
const modalAbriria = (nome: 'httpException' | 'networkError') =>
  ![...(ouvintes[nome] ?? [])].some((cb) => cb({ detail: { visit: {} } }) === false);

function Tela({ data = 'dre' as string | string[] }) {
  return (
    <DeferredComErro data={data} fallback={<div data-testid="esqueleto" />}>
      <p>Conteúdo da DRE</p>
    </DeferredComErro>
  );
}

const alerta = () => screen.queryByRole('alert');
const botao = () => screen.queryByRole('button', { name: 'Tentar de novo' });
const esqueleto = () => screen.queryByTestId('esqueleto');

beforeEach(() => {
  pagina.props = {};
  reload.mockReset();
  for (const k of Object.keys(ouvintes)) delete ouvintes[k];
});
afterEach(cleanup);

describe('DeferredComErro · sucesso (controles)', () => {
  it('antes de a visita terminar mostra só o esqueleto — conexão lenta não vira erro', () => {
    render(<Tela />);
    emitir('start', { only: ['dre'] });

    expect(esqueleto()).not.toBeNull();
    expect(alerta()).toBeNull();
  });

  it('a visita termina COM a prop: mostra o conteúdo, sem mensagem de erro', () => {
    const { rerender } = render(<Tela />);
    emitir('start', { only: ['dre'] });
    pagina.props = { dre: [] };
    rerender(<Tela />);
    emitir('finish', { only: ['dre'] });

    expect(screen.getByText('Conteúdo da DRE')).toBeTruthy();
    expect(alerta()).toBeNull();
    expect(screen.queryByText('Não foi possível carregar esta parte.')).toBeNull();
  });

  it('visita que pediu OUTRA prop não acende o erro deste bloco', () => {
    render(<Tela />);
    emitir('start', { only: ['fluxo'] });
    emitir('finish', { only: ['fluxo'] });

    expect(alerta()).toBeNull();
    expect(esqueleto()).not.toBeNull();
  });

  it('visita cancelada ou interrompida não é falha', () => {
    render(<Tela />);
    emitir('start', { only: ['dre'] });
    emitir('finish', { only: ['dre'], cancelled: true });
    emitir('start', { only: ['dre'] });
    emitir('finish', { only: ['dre'], interrupted: true });

    expect(alerta()).toBeNull();
    expect(esqueleto()).not.toBeNull();
  });
});

describe('DeferredComErro · falha', () => {
  it('a visita termina SEM a prop: troca o esqueleto pela mensagem e pelo botão', () => {
    render(<Tela />);
    emitir('start', { only: ['dre'] });
    emitir('finish', { only: ['dre'] });

    expect(alerta()).not.toBeNull();
    expect(screen.getByText('Não foi possível carregar esta parte.')).toBeTruthy();
    expect(botao()).not.toBeNull();
    expect(esqueleto()).toBeNull();
  });

  it('no primeiro erro o foco NÃO é movido para o botão', () => {
    render(<Tela />);
    emitir('start', { only: ['dre'] });
    emitir('finish', { only: ['dre'] });

    expect(document.activeElement).not.toBe(botao());
  });

  it('"Tentar de novo" recarrega SÓ estas props, sem o diálogo de erro, e volta o esqueleto', () => {
    render(<Tela data={['dre', 'comparativo']} />);
    emitir('start', { only: ['dre', 'comparativo'] });
    emitir('finish', { only: ['dre', 'comparativo'] });

    fireEvent.click(botao()!);

    expect(reload).toHaveBeenCalledTimes(1);
    const opcoes = reload.mock.calls[0][0] as {
      only: string[];
      onHttpException: () => unknown;
      onNetworkError: () => unknown;
    };
    expect(opcoes.only).toEqual(['dre', 'comparativo']);
    expect(opcoes.onHttpException()).toBe(false);
    expect(opcoes.onNetworkError()).toBe(false);
    expect(alerta()).toBeNull();
    expect(esqueleto()).not.toBeNull();
    expect(document.querySelector('[data-estado="tentando"][aria-busy="true"]')).not.toBeNull();
  });

  it('a nova tentativa traz a prop: o erro some e o conteúdo aparece', () => {
    const { rerender } = render(<Tela />);
    emitir('start', { only: ['dre'] });
    emitir('finish', { only: ['dre'] });
    fireEvent.click(botao()!);

    emitir('start', { only: ['dre'] });
    pagina.props = { dre: [] };
    rerender(<Tela />);
    emitir('finish', { only: ['dre'] });

    expect(alerta()).toBeNull();
    expect(screen.getByText('Conteúdo da DRE')).toBeTruthy();
  });

  it('a nova tentativa também falha: a mensagem volta e o foco volta ao botão', () => {
    render(<Tela />);
    emitir('start', { only: ['dre'] });
    emitir('finish', { only: ['dre'] });
    botao()!.focus();
    fireEvent.click(botao()!);

    emitir('start', { only: ['dre'] });
    emitir('finish', { only: ['dre'] });

    expect(alerta()).not.toBeNull();
    expect(document.activeElement).toBe(botao());
  });

  it('o modal de erro do Inertia é calado só enquanto a carga deste bloco está em voo', () => {
    render(<Tela />);
    // Antes da carga: o comportamento padrão segue.
    expect(modalAbriria('httpException')).toBe(true);

    emitir('start', { only: ['dre'] });
    expect(modalAbriria('httpException')).toBe(false);
    expect(modalAbriria('networkError')).toBe(false);

    emitir('finish', { only: ['dre'] });
    expect(modalAbriria('httpException')).toBe(true);
    expect(modalAbriria('networkError')).toBe(true);
  });
});
