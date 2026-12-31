// Sino do layout: número, lista, marcar como lidas (uma ou todas), mais antigas e atualização
// (AppShellV2.casos.md, UC-SHELL-27 a UC-SHELL-31 e UC-SHELL-35 a UC-SHELL-37).
// O que NÃO prova: de quem é cada notificação e a recusa sem sessão — isso é do Pest (tests/Feature/Shell/SinoContratoTest.php).
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const props: { shell: { sino?: number }; csrf_token: string } = { shell: { sino: 2 }, csrf_token: 'tok' };
vi.mock('@inertiajs/react', () => ({ usePage: () => ({ url: '/x', props }) }));

import Sino, { SINO_ATUALIZAR } from '@/Components/shared/Sino';

const aviso = (id: string, extra = {}) => ({ id, texto: `Aviso ${id}`, url: `/destino/${id}`, lida: false, quando: 'há 5 minutos', ...extra });

let resposta: { resumo: number; itens: ReturnType<typeof aviso>[]; temMais?: boolean } | null;
const pedidos: Array<{ url: string; init: RequestInit }> = [];

beforeEach(() => {
  props.shell = { sino: 2 };
  resposta = { resumo: 2, itens: [aviso('a'), aviso('b'), aviso('c', { lida: true, url: '' })] };
  pedidos.length = 0;
  globalThis.fetch = vi.fn(async (url: string, init: RequestInit) => {
    pedidos.push({ url, init });
    if (!resposta) throw new TypeError('rede');
    if (init.method === 'POST') {
      const umSo = init.body instanceof FormData && init.body.has('id');
      return { ok: true, status: 200, json: async () => ({ nao_lidas: umSo ? resposta!.resumo - 1 : 0 }) };
    }
    if (url.includes('pagina=2')) return { ok: true, status: 200, json: async () => ({ nao_lidas: resposta!.resumo, itens: [aviso('d')], tem_mais: false }) };
    if (url.includes('resumo=1')) return { ok: true, status: 200, json: async () => ({ nao_lidas: resposta!.resumo }) };
    return { ok: true, status: 200, json: async () => ({ nao_lidas: resposta!.resumo, itens: resposta!.itens, tem_mais: resposta!.temMais === true }) };
  }) as unknown as typeof fetch;
});
afterEach(() => {
  cleanup();
  vi.useRealTimers();
});

const botao = () => screen.getByRole('button', { name: /^Notificações/ });

describe('Sino do layout', () => {
  it('UC-SHELL-27 · mostra o número das não lidas e, ao abrir, a lista com texto, quando e link', async () => {
    render(<Sino />);
    expect(botao().getAttribute('aria-label')).toBe('Notificações, 2 não lidas');
    expect(pedidos).toHaveLength(0); // o número veio com a tela, sem pedido extra

    fireEvent.click(botao());

    expect(await screen.findByText('Aviso a')).toBeTruthy();
    expect(screen.getByText('Aviso a').closest('a')?.getAttribute('href')).toBe('/destino/a');
    expect(screen.getByText('Aviso c').closest('a')).toBeNull(); // sem link não vira link
    expect(screen.getAllByText(/não lida$/)).toHaveLength(2);
    expect(pedidos.map((p) => p.url)).toEqual(['/sino']);
  });

  it('UC-SHELL-27 · sem nenhuma não lida não mostra número; com uma, o nome fica no singular; sem a prop não aparece', () => {
    props.shell = { sino: 0 };
    const { unmount } = render(<Sino />);
    expect(botao().getAttribute('aria-label')).toBe('Notificações');
    expect(document.querySelector('[data-contract="shell-sino-numero"]')).toBeNull();
    unmount();

    props.shell = { sino: 1 };
    const um = render(<Sino />);
    expect(botao().getAttribute('aria-label')).toBe('Notificações, 1 não lida');
    um.unmount();

    props.shell = {};
    render(<Sino />);
    expect(screen.queryByRole('button', { name: /^Notificações/ })).toBeNull();
  });

  it('UC-SHELL-35 · é um ícone com o número, na barra lateral e na barra do celular', () => {
    const naBarra = render(<Sino />);
    expect(botao().getAttribute('data-onde')).toBe('barra');
    expect(botao().textContent).toBe('2'); // sem rótulo: só o número ao lado do ícone
    naBarra.unmount();

    render(<Sino onde="celular" />);
    expect(botao().getAttribute('data-onde')).toBe('celular');
    expect(document.querySelector('[data-contract="shell-sino-numero"]')?.textContent).toBe('2');
  });

  it('UC-SHELL-36 · clicar num aviso não lido marca só ele; num já lido não pede nada', async () => {
    render(<Sino />);
    fireEvent.click(botao());
    await screen.findByText('Aviso a');

    fireEvent.click(screen.getByText('Aviso c')); // já lido
    expect(pedidos.filter((p) => p.init.method === 'POST')).toHaveLength(0);

    fireEvent.click(screen.getByText('Aviso a'));
    await waitFor(() => expect(botao().getAttribute('aria-label')).toBe('Notificações, 1 não lida'));
    const envio = pedidos.find((p) => p.init.method === 'POST');
    expect(envio?.url).toBe('/sino/lidas');
    expect((envio?.init.body as FormData).get('id')).toBe('a');
    expect((envio?.init.headers as Record<string, string>)['X-CSRF-TOKEN']).toBe('tok');
    expect(screen.getAllByText(/não lida$/)).toHaveLength(1);
  });

  it('UC-SHELL-37 · "Ver mais antigas" busca a página seguinte, junta na lista e some quando acaba', async () => {
    resposta!.temMais = true;
    render(<Sino />);
    fireEvent.click(botao());
    await screen.findByText('Aviso a');

    fireEvent.click(screen.getByRole('button', { name: 'Ver mais antigas' }));

    expect(await screen.findByText('Aviso d')).toBeTruthy();
    expect(screen.getByText('Aviso a')).toBeTruthy();
    expect(pedidos.map((p) => p.url)).toEqual(['/sino', '/sino?pagina=2']);
    expect(screen.queryByRole('button', { name: 'Ver mais antigas' })).toBeNull();
  });

  it('UC-SHELL-28 · "Marcar todas como lidas" envia um POST com o token, zera o número e marca a lista', async () => {
    render(<Sino />);
    fireEvent.click(botao());
    await screen.findByText('Aviso a');

    fireEvent.click(screen.getByRole('button', { name: 'Marcar todas como lidas' }));

    await waitFor(() => expect(botao().getAttribute('aria-label')).toBe('Notificações'));
    const envio = pedidos.find((p) => p.init.method === 'POST');
    expect(envio?.url).toBe('/sino/lidas');
    expect((envio?.init.headers as Record<string, string>)['X-CSRF-TOKEN']).toBe('tok');
    expect(screen.queryByText(/não lida$/)).toBeNull();
    expect((screen.getByRole('button', { name: 'Marcar todas como lidas' }) as HTMLButtonElement).disabled).toBe(true);
  });

  it('UC-SHELL-30 · confere o número a cada minuto com a aba visível, não confere em segundo plano, e na hora pelo evento', async () => {
    vi.useFakeTimers();
    const visibilidade = vi.spyOn(document, 'visibilityState', 'get');
    visibilidade.mockReturnValue('visible');
    render(<Sino />);

    resposta!.resumo = 5;
    await act(async () => {
      await vi.advanceTimersByTimeAsync(60_000);
    });
    expect(botao().getAttribute('aria-label')).toBe('Notificações, 5 não lidas');
    expect(pedidos.map((p) => p.url)).toEqual(['/sino?resumo=1']);

    visibilidade.mockReturnValue('hidden');
    resposta!.resumo = 9;
    await act(async () => {
      await vi.advanceTimersByTimeAsync(180_000);
    });
    expect(pedidos).toHaveLength(1);
    expect(botao().getAttribute('aria-label')).toBe('Notificações, 5 não lidas');

    await act(async () => {
      window.dispatchEvent(new Event(SINO_ATUALIZAR));
      await vi.advanceTimersByTimeAsync(0);
    });
    expect(botao().getAttribute('aria-label')).toBe('Notificações, 9 não lidas');
    visibilidade.mockRestore();
  });

  it('UC-SHELL-31 · sem conexão avisa na lista e mantém o número', async () => {
    resposta = null;
    render(<Sino />);
    fireEvent.click(botao());

    expect((await screen.findByRole('alert')).textContent).toBe('Não foi possível carregar. Tente de novo.');
    expect(botao().getAttribute('aria-label')).toBe('Notificações, 2 não lidas');
  });
});
