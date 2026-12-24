import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';
import SiteLayout from '@/Layouts/SiteLayout';

const estado = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href }: React.PropsWithChildren<{ href: string }>) => <a href={href}>{children}</a>,
  usePage: () => ({ props: estado.props, url: '/' }),
  router: { reload: vi.fn() },
}));

const consent = (needs_banner: boolean, analytics_accepted = false, marketing_accepted = false) =>
  ({ needs_banner, analytics_accepted, marketing_accepted });
const tela = <SiteLayout><p>conteúdo</p></SiteLayout>;
const recarregar = vi.fn();

// UC-SHOME-06 — aviso de cookies no site público.
describe('UC-SHOME-06 · aviso de cookies do site', () => {
  beforeEach(() => {
    recarregar.mockReset();
    vi.stubGlobal('location', { ...window.location, reload: recarregar });
  });
  afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

  it('não aparece sem rastreio configurado (vale para login, cadastro e preços)', () => {
    estado.props = { consent: consent(true) };
    render(tela);
    expect(screen.queryByRole('region', { name: 'Aviso de cookies' })).toBeNull();
  });

  it('aparece quando há rastreio e o visitante ainda não respondeu', () => {
    estado.props = { rastreio: true, consent: consent(true) };
    render(tela);
    expect(screen.getByRole('region', { name: 'Aviso de cookies' })).toBeTruthy();
  });

  it.each([
    ['aceitou análise', consent(false, true), 1],
    ['aceitou marketing', consent(false, false, true), 1],
    ['recusou', consent(false), 0],
  ])('%s: recarrega só se houver o que receber', (_nome, resposta, vezes) => {
    estado.props = { rastreio: true, consent: consent(true) };
    const { rerender } = render(tela);
    estado.props = { rastreio: true, consent: resposta };
    rerender(<SiteLayout><p>conteúdo</p></SiteLayout>);
    expect(recarregar).toHaveBeenCalledTimes(vezes);
    expect(screen.queryByRole('region', { name: 'Aviso de cookies' })).toBeNull();
  });

  it('quem já tinha aceitado não recarrega ao abrir', () => {
    estado.props = { rastreio: true, consent: consent(false, true, true) };
    render(tela);
    expect(recarregar).not.toHaveBeenCalled();
  });
});
