/**
 * UC-FCKP-27 — A gaveta da nota na aba Notas fiscais tem Carta de correção, Cancelar nota e
 * Retransmitir, e elas chamam o MESMO caminho da aba NF-e · NFC-e. Baixar XML e Baixar DANFE usam
 * os mesmos downloads da linha da lista (UC-FCKP-26).
 *
 * Até 2026-12-11 a gaveta do Cockpit (NotaDrawerV2) mostrava "Cancelar nota" e "Retransmitir"
 * desabilitados ("Em breve") e não tinha Carta de correção, enquanto a aba NF-e (NotaDrawer)
 * já fazia as três. As duas usam agora o AcoesNota.tsx. O que se prova aqui é o que a tela MANDA
 * ao backend (rota e payload) — o que o backend faz é dos testes PHP das ações.
 *
 * O id da lista unificada vem como `nfe-{id da emissão}`; a rota usa só o número.
 */
import { describe, expect, it, vi, beforeEach, afterEach } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
  // O FxShell lê o menu (`shell.menu`) para decidir a aba do DAS; sem menu, ela não aparece.
  usePage: () => ({ props: {} }),
  Link: ({ children }: { children: React.ReactNode }) => <a href="#">{children}</a>,
  router: { visit: vi.fn(), get: vi.fn(), post: (...a: unknown[]) => post(...a) },
}));

import NotaDrawerV2, { type NotaDrawerData } from '@/Pages/Fiscal/_components/NotaDrawerV2';

const base: NotaDrawerData = {
  id: 'nfe-42', num: '7', serie: 1, modelo: 55, key: null, status: 100, rejMsg: null,
  dest: 'CLIENTE FICTÍCIO', cnpj: null, cpf: null, uf: 'SC', when: 'hoje',
  emittedAtIso: new Date(Date.now() - 36e5).toISOString(), value: 100,
};

const abrir = (n: Partial<NotaDrawerData> = {}) => render(<NotaDrawerV2 nota={{ ...base, ...n }} onClose={() => {}} />);

describe('UC-FCKP-27 · ações da nota na gaveta da aba Notas fiscais', () => {
  beforeEach(() => post.mockReset());
  afterEach(() => cleanup());

  it('nota autorizada no prazo: Carta de correção e Cancelar nota habilitados, na ordem do protótipo', () => {
    abrir();
    const rotulos = screen.getAllByRole('button').map((b) => b.textContent?.trim());
    const cce = screen.getByRole('button', { name: 'Carta de correção' }) as HTMLButtonElement;
    const cancelar = screen.getByRole('button', { name: 'Cancelar nota' }) as HTMLButtonElement;
    expect(cce.disabled).toBe(false);
    expect(cancelar.disabled).toBe(false);
    expect(rotulos.indexOf('Carta de correção')).toBeLessThan(rotulos.indexOf('Cancelar nota'));
    expect(screen.queryByRole('button', { name: 'Retransmitir' })).toBeNull();
  });

  it('Carta de correção manda o texto para a rota da emissão (sem o prefixo nfe-)', () => {
    abrir();
    fireEvent.click(screen.getByRole('button', { name: 'Carta de correção' }));
    fireEvent.change(screen.getByPlaceholderText(/Onde se lê/), { target: { value: 'Onde se lê Rua A 123, leia-se Rua A 1234.' } });
    fireEvent.click(screen.getByRole('button', { name: 'Enviar CC-e' }));

    expect(post).toHaveBeenCalledTimes(1);
    expect(post.mock.calls[0][0]).toBe('/fiscal/acoes/nfe/42/cce');
    // UC-FNFE-84: o número da carta vem do servidor; a tela manda só o texto.
    expect(post.mock.calls[0][1]).toEqual({ texto_correcao: 'Onde se lê Rua A 123, leia-se Rua A 1234.' });
  });

  it('Cancelar nota pergunta o escopo e manda o mesmo payload da aba NF-e', () => {
    abrir();
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar nota' }));
    fireEvent.change(screen.getByPlaceholderText(/cliente desistiu/i), { target: { value: 'Cliente desistiu da compra inteira' } });
    fireEvent.click(screen.getByRole('radio', { name: /a venda junto/i }));
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar nota e venda' }));

    expect(post.mock.calls[0][0]).toBe('/fiscal/acoes/nfe/42/cancelar');
    expect(post.mock.calls[0][1]).toEqual({ motivo: 'Cliente desistiu da compra inteira', escopo: 'venda' });
  });

  it('nota rejeitada: só Retransmitir, que chama a rota de retransmitir', () => {
    abrir({ status: 539, situacao: 'rejeitada', transactionId: 9, rejMsg: 'Duplicidade de NF-e' });
    expect(screen.queryByRole('button', { name: 'Carta de correção' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Cancelar nota' })).toBeNull();
    fireEvent.click(screen.getAllByRole('button', { name: 'Retransmitir' })[0]!); // no quadro e no rodapé
    fireEvent.click(screen.getByRole('button', { name: 'Confirmar retransmissão' }));

    expect(post.mock.calls[0][0]).toBe('/fiscal/acoes/nfe/42/retransmitir');
  });

  it('Baixar XML e Baixar DANFE usam os downloads da linha; sem eles, ficam desabilitados', () => {
    const baixarXml = vi.fn();
    const { unmount } = render(
      <NotaDrawerV2 nota={base} onClose={() => {}} downloads={{ baixarXml, danfeUrl: '/nfe-brasil/emissoes/42/danfe-pdf' }} />,
    );
    fireEvent.click(screen.getByRole('button', { name: 'Baixar XML' }));
    expect(baixarXml).toHaveBeenCalledTimes(1);
    expect(screen.getByRole('link', { name: 'Baixar DANFE' }).getAttribute('href')).toBe('/nfe-brasil/emissoes/42/danfe-pdf');
    unmount();

    abrir();
    expect((screen.getByRole('button', { name: 'Baixar XML' }) as HTMLButtonElement).disabled).toBe(true);
    expect((screen.getByRole('button', { name: 'Baixar DANFE' }) as HTMLButtonElement).disabled).toBe(true);
  });

  it('fora do prazo de cancelamento a nota não oferece Cancelar, mas ainda oferece Carta de correção', () => {
    abrir({ emittedAtIso: new Date(Date.now() - 10 * 24 * 36e5).toISOString() });
    expect(screen.queryByRole('button', { name: 'Cancelar nota' })).toBeNull();
    expect(screen.getByRole('button', { name: 'Carta de correção' })).toBeTruthy();
  });
});
