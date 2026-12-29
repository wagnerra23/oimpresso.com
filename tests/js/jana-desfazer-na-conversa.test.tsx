/** "Desfazer" também na conversa: UC-JUNICA-38 em Pages/Jana/TelaUnica.casos.md. */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Link: ({ href, children }: { href: string; children?: React.ReactNode }) => <a href={href}>{children}</a>,
}));

import DesfazerNaConversa, { type OfertaDeDesfazer } from '@/Pages/Jana/_components/unica/DesfazerNaConversa';
import FichaAoLado from '@/Pages/Jana/_components/unica/FichaAoLado';

const daquiA = (min: number) => new Date(Date.now() + min * 60_000).toISOString();
const oferta = (ate = daquiA(5)): OfertaDeDesfazer => ({
  rascunho: 31,
  ate,
  rotulo: 'Desfazer: o prazo volta para 18/12/2026',
  tipo: 'orcamento_grafica',
  registro: 12,
  titulo: 'Orçamento 2026-00012',
});

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
  vi.useRealTimers();
});

describe('UC-JUNICA-38: o "Desfazer" aparece também na conversa', () => {
  it('mostra o botão com o texto do módulo e desfaz pelo servidor, com tipo, registro e rascunho', async () => {
    const f = vi.fn().mockResolvedValue({ ok: true, json: async () => ({ message: 'Desfeito: o prazo voltou para 18/12/2026.' }) });
    vi.stubGlobal('fetch', f);
    const desfeito = vi.fn();
    render(<DesfazerNaConversa conversaId={77} oferta={oferta()} onDesfeito={desfeito} />);

    expect(screen.getByText(/Salvo na tela ao lado: Orçamento 2026-00012\./)).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Desfazer: o prazo volta para 18/12/2026' }));

    expect(await screen.findByRole('status')).toHaveProperty('textContent', 'Desfeito: o prazo voltou para 18/12/2026.');
    expect(f.mock.calls[0][0]).toBe('/ia/unica/conversas/77/desfazer-ao-lado');
    expect(f.mock.calls[0][1].method).toBe('POST');
    expect(JSON.parse(f.mock.calls[0][1].body)).toEqual({ tipo: 'orcamento_grafica', registro: 12, rascunho: 31 });
    expect(desfeito).toHaveBeenCalledTimes(1);
    expect(screen.queryByRole('button')).toBeNull();
  });

  it('o servidor recusa (o prazo mudou depois): mostra o motivo, não relê nada e o botão some', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue({ ok: false, json: async () => ({ message: 'O prazo mudou depois que você salvou: está 22/12/2026. Nada foi desfeito.' }) }),
    );
    const desfeito = vi.fn();
    render(<DesfazerNaConversa conversaId={77} oferta={oferta()} onDesfeito={desfeito} />);
    fireEvent.click(screen.getByRole('button', { name: /Desfazer/ }));

    expect((await screen.findByRole('alert')).textContent).toBe('O prazo mudou depois que você salvou: está 22/12/2026. Nada foi desfeito.');
    expect(desfeito).not.toHaveBeenCalled();
    expect(screen.queryByRole('button')).toBeNull();
  });

  it('sem oferta não mostra nada; passado o tempo, o botão some', () => {
    vi.useFakeTimers();
    const { rerender } = render(<DesfazerNaConversa conversaId={77} oferta={null} onDesfeito={() => {}} />);
    expect(document.querySelector('[data-contract="desfazer-na-conversa"]')).toBeNull();

    rerender(<DesfazerNaConversa conversaId={77} oferta={oferta(daquiA(5))} onDesfeito={() => {}} />);
    expect(screen.getByRole('button', { name: /Desfazer/ })).toBeTruthy();
    act(() => {
      vi.advanceTimersByTime(5 * 60_000 + 1);
    });
    expect(screen.queryByRole('button')).toBeNull();
  });

  it('a ficha ao lado passa à conversa a oferta que o servidor deu depois do Salvar, com o registro de onde veio', async () => {
    const ficha = (prazo: string) => ({
      caminho: 'Comunicação visual › Orçamentos',
      titulo: 'Orçamento 2026-00012',
      campos: [{ chave: 'prazo', rotulo: 'Prazo de entrega', valor: prazo }],
      href: '/comunicacao-visual?orcamento=12',
      rotuloDoLink: 'Abrir na Comunicação visual',
    });
    const f = vi
      .fn()
      .mockResolvedValueOnce({ ok: true, json: async () => ficha('18/12/2026') })
      .mockResolvedValueOnce({
        ok: true,
        json: async () => ({
          linha: 'Salvo na tela ao lado, Orçamento 2026-00012: Prazo de entrega: 18/12/2026 → 20/12/2026.',
          ficha: ficha('20/12/2026'),
          desfazer: { rascunho: 31, ate: '2026-12-16T11:00:00-03:00', rotulo: 'Desfazer: o prazo volta para 18/12/2026' },
        }),
      });
    vi.stubGlobal('fetch', f);
    const desfazivel = vi.fn();
    render(
      <FichaAoLado registro={{ tipo: 'orcamento_grafica', id: 12, rotulo: 'Orçamento', valor: null, destaque: null, naTela: true }} onFechar={() => {}} comTela conversaId={77} onDesfazivel={desfazivel} />,
    );
    const quadro = (await screen.findByTitle('Tela de Orçamento 2026-00012')) as HTMLIFrameElement;
    window.dispatchEvent(new MessageEvent('message', { origin: window.location.origin, source: quadro.contentWindow, data: { tipo: 'oimpresso:tela-ao-lado:atualizou' } }));

    await screen.findByText(/A conversa já sabe/);
    expect(desfazivel).toHaveBeenCalledWith({
      rascunho: 31,
      ate: '2026-12-16T11:00:00-03:00',
      rotulo: 'Desfazer: o prazo volta para 18/12/2026',
      tipo: 'orcamento_grafica',
      registro: 12,
      titulo: 'Orçamento 2026-00012',
    });
  });
});
