// UC-JUNICA-60 — Artefatos › Corrigir e versões, na tela única da Jana (resources/js/Pages/Jana/TelaUnica.casos.md).
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { router } from '@inertiajs/react';
import ArtefatosDaJana, { type ArtefatoDaJana } from '@/Pages/Jana/_components/unica/ArtefatosDaJana';

vi.mock('@inertiajs/react', () => ({ router: { post: vi.fn() } }));

afterEach(cleanup);
beforeEach(() => vi.mocked(router.post).mockClear());

const rel = (frase: string, dias: string) => ({
  frase,
  tabelas: [{ titulo: 'OS atrasadas', colunas: ['OS', 'Dias'], linhas: [['OS 10', '3'], ['OS 11', dias]] }],
  origens: [],
  numeros: [],
  redigido_por: 'regra',
  barrado: false,
  parcial: false,
  propostas: null,
});

const semVersoes: ArtefatoDaJana = { id: 5, titulo: 'OS atrasadas', terminado_em: '2026-12-15T16:40:00Z', novo: false, relatorio: rel('São 2 OS atrasadas.', '5') };
const comVersoes: ArtefatoDaJana = {
  ...semVersoes,
  relatorio: rel('A pior tem 6 dias.', '6'),
  versoes: [
    { numero: 1, origem: 'jana', em: '2026-12-15T16:40:00Z', relatorio: rel('São 2 OS atrasadas.', '5') },
    { numero: 2, origem: 'correcao', em: '2026-12-16T10:00:00Z', relatorio: rel('A pior tem 6 dias.', '6') },
  ],
};

const abrir = (a: ArtefatoDaJana) => {
  render(<ArtefatosDaJana artefatos={[a]} />);
  fireEvent.click(screen.getByRole('button', { name: /OS atrasadas/ }));
};

describe('UC-JUNICA-60 · Artefatos › Corrigir e versões', () => {
  it('UC-JUNICA-60 · sem a chave (o servidor não manda versões), não há Corrigir nem Versões', () => {
    abrir(semVersoes);
    expect(screen.queryByRole('button', { name: 'Corrigir' })).toBeNull();
    expect(screen.queryByRole('list', { name: 'Versões' })).toBeNull();
  });

  it('UC-JUNICA-60 · Corrigir edita a frase e as células ali mesmo e manda tudo para salvar como versão nova', () => {
    abrir(comVersoes);
    fireEvent.click(screen.getByRole('button', { name: 'Corrigir' }));
    fireEvent.change(screen.getByRole('textbox', { name: 'Frase' }), { target: { value: 'A pior tem 7 dias.' } });
    fireEvent.change(screen.getByRole('textbox', { name: 'Dias, linha 2' }), { target: { value: '7' } });
    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }));
    expect(router.post).toHaveBeenCalledWith(
      '/forja/motor/artefatos/5/corrigir',
      { frase: 'A pior tem 7 dias.', tabelas: [[['OS 10', '3'], ['OS 11', '7']]] },
      expect.objectContaining({ preserveState: true }),
    );
    // Erro do servidor aparece ali, e a edição continua aberta.
    act(() => vi.mocked(router.post).mock.calls[0]![2]!.onError!({ artefato: 'A tabela mudou desde que você abriu.' } as never));
    expect(screen.getByRole('alert').textContent).toBe('A tabela mudou desde que você abriu.');
    act(() => vi.mocked(router.post).mock.calls[0]![2]!.onSuccess!({} as never));
    expect(screen.queryByRole('textbox', { name: 'Frase' })).toBeNull();
  });

  it('UC-JUNICA-60 · Versões lista a mais nova primeiro; Ver abre a anterior sem Corrigir, e Voltar à atual volta', () => {
    abrir(comVersoes);
    const lista = screen.getByRole('list', { name: 'Versões' });
    const linhas = within(lista).getAllByRole('listitem').map((l) => l.textContent ?? '');
    expect(linhas[0]).toMatch(/^Versão 2 · corrigida em .*Atual$/);
    expect(linhas[1]).toMatch(/^Versão 1 · da Jana em .*Ver$/);
    expect(screen.getByTestId('trabalho-longo-frase').textContent).toBe('A pior tem 6 dias.');

    fireEvent.click(within(lista).getByRole('button', { name: 'Ver' }));
    expect(screen.getByTestId('trabalho-longo-frase').textContent).toBe('São 2 OS atrasadas.');
    expect(screen.getByRole('status').textContent).toBe('Vendo a versão 1. A atual é a 2.');
    expect(screen.queryByRole('button', { name: 'Corrigir' })).toBeNull();

    fireEvent.click(screen.getByRole('button', { name: 'Voltar à atual' }));
    expect(screen.getByTestId('trabalho-longo-frase').textContent).toBe('A pior tem 6 dias.');
    expect(screen.getByRole('button', { name: 'Corrigir' })).toBeTruthy();
  });
});
