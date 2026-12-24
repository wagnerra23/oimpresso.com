// Regras da loja (/loja/regras). A gravação e a permissão são do servidor: tests/Feature/Domain/Loja/RegrasNaTelaTest.php.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const reload = vi.fn();
vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { reload: (...a: unknown[]) => reload(...a), get: vi.fn() }, usePage: () => ({ props: {} }), Link: 'a' }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: 'div' }));

import Regras, { type RegrasProps } from '@/Pages/Loja/Regras/Index';

const PROPS: RegrasProps = {
  empresa: { id: 98, nome: 'Loja Fictícia' }, empresas: null,
  grupos: [{ nome: 'Venda e caixa', regras: [
    { chave: 'promocao_no_caixa', nome: 'Promoção no caixa', texto: 'A promoção vale no caixa.', ligada: false, valor: null, numero: null, avisos: [{ texto: 'Cadastre a promoção em Descontos.', url: '/discount' }] },
    { chave: 'bloqueio_por_atraso', nome: 'Bloquear quem está em atraso', texto: 'Recusa a venda.', ligada: true, valor: 30, numero: { rotulo: 'Dias de atraso permitidos', sufixo: 'dias', casas: 0, maximo: 365, obrigatorio: true }, avisos: [] },
  ] }],
  historico: [
    { id: 7, nome: 'Bloquear quem está em atraso', quando: '2026-12-24 15:30', quem: 'Ana', antes: '20 dias', depois: '30 dias', desfaz: true },
    { id: 6, nome: 'Cupom de desconto', quando: '2026-12-23 10:00', quem: 'Pelo computador', antes: 'desligada', depois: 'ligada', desfaz: false },
  ],
};
const responde = (status: number, corpo: unknown) => vi.fn((_url: string, _o?: RequestInit) => Promise.resolve({ ok: status < 300, status, json: () => Promise.resolve(corpo) }));
afterEach(() => { cleanup(); vi.unstubAllGlobals(); reload.mockReset(); });

describe('Regras da loja', () => {
  it('UC-REGRAL-01 · liga a regra na empresa mostrada e diz antes o que falta', async () => {
    const fetch = responde(200, { ok: true });
    vi.stubGlobal('fetch', fetch);
    render(<Regras {...PROPS} />);
    expect(screen.getByText(/Antes de ligar:/)).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Abrir' }).getAttribute('href')).toBe('/discount');
    fireEvent.click(screen.getByRole('switch', { name: 'Promoção no caixa' }));
    await waitFor(() => expect(reload).toHaveBeenCalled());
    expect(JSON.parse(fetch.mock.calls[0]![1]!.body as string)).toEqual({ empresa: 98, regra: 'promocao_no_caixa', ligar: true, numero: null });
  });

  it('UC-REGRAL-02 · grava o número da regra e mostra a recusa do servidor nela', async () => {
    const fetch = responde(422, { errors: { numero: ['Dias de atraso permitidos: use de 1 a 365, sem casas.'] } });
    vi.stubGlobal('fetch', fetch);
    render(<Regras {...PROPS} />);
    const campo = screen.getByLabelText('Dias de atraso permitidos (dias)');
    fireEvent.change(campo, { target: { value: '400' } });
    fireEvent.blur(campo);
    fireEvent.click(screen.getByRole('button', { name: 'Salvar número' }));
    await waitFor(() => expect(screen.getByRole('alert').textContent).toContain('use de 1 a 365'));
    expect(JSON.parse(fetch.mock.calls[0]![1]!.body as string)).toMatchObject({ regra: 'bloqueio_por_atraso', ligar: true, numero: 400 });
    expect(reload).not.toHaveBeenCalled();
  });

  it('UC-REGRAL-05 · desligar com trabalho aberto mostra a recusa na regra, e ela segue ligada', async () => {
    vi.stubGlobal('fetch', responde(422, { errors: { regra: ['Não dá para desligar: há 2 contagens abertas ou esperando aprovação. Termine ou cancele antes.'] } }));
    render(<Regras {...PROPS} />);
    fireEvent.click(screen.getByRole('switch', { name: 'Bloquear quem está em atraso' }));
    expect((await screen.findByRole('alert')).textContent).toContain('há 2 contagens abertas');
    expect(screen.getByRole('switch', { name: 'Bloquear quem está em atraso' }).getAttribute('aria-checked')).toBe('true');
    expect(reload).not.toHaveBeenCalled();
  });

  it('UC-REGRAL-03 · só a última mudança de cada regra tem o botão de desfazer', async () => {
    const fetch = responde(200, { ok: true });
    vi.stubGlobal('fetch', fetch);
    render(<Regras {...PROPS} />);
    expect(screen.getAllByRole('button', { name: /^Desfazer/ })).toHaveLength(1);
    expect(screen.getByText('Ana, 24/12/2026 15:30')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Desfazer Bloquear quem está em atraso' }));
    await waitFor(() => expect(reload).toHaveBeenCalled());
    expect(fetch.mock.calls[0]![0]).toBe('/loja/regras/desfazer');
    expect(JSON.parse(fetch.mock.calls[0]![1]!.body as string)).toEqual({ empresa: 98, id: 7 });
  });

  it('UC-REGRAL-04 · a lista de empresas só aparece para o superadmin, com o aviso de em qual está', () => {
    const { unmount } = render(<Regras {...PROPS} />);
    expect(screen.queryByLabelText('Empresa')).toBeNull();
    unmount();
    render(<Regras {...PROPS} empresas={[{ id: 98, nome: 'Loja Fictícia' }, { id: 99, nome: 'Vizinha' }]} />);
    expect(screen.getByLabelText('Empresa')).toBeTruthy();
    expect(screen.getByText(/Você está mexendo na empresa Loja Fictícia/)).toBeTruthy();
  });
});
