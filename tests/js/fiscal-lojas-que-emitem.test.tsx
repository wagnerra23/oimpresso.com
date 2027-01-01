// @covers UC-FCFG-39 — a empresa cadastra a loja que emite com o próprio CNPJ sem ninguém rodar comando no servidor.
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const envios = vi.hoisted(() => ({ post: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
  useForm: (inicial: Record<string, unknown>) => {
    const [data, setTudo] = useState(inicial);
    const manda = { mudar: (d: Record<string, unknown>) => d };
    return { data, transform: (f: typeof manda.mudar) => { manda.mudar = f; }, setData: (c: string, v: unknown) => setTudo((d) => ({ ...d, [c]: v })), post: (url: string) => envios.post(url, manda.mudar(data)), errors: {}, processing: false, reset: () => undefined };
  },
}));

import LojasQueEmitem from '@/Pages/Fiscal/_components/LojasQueEmitem';
import { oQueFalta, type Loja } from '@/Pages/Fiscal/_lib/loja-emissora';

const loja = (mudar: Partial<Loja> = {}): Loja => ({
  id: 5, nome: 'Loja Centro', cnpj: null, cidade: 'Vitória/ES', faltaNoCadastro: [], emissora: null, endereco: { logradouro: '', numero: '', bairro: '', cep: '29000000' }, outroTitular: true, certificado: null, ...mudar,
});
const emite = { serie_nfe: '2', serie_nfce: null, crt: 1, ambiente: 2, incompleta: null };
beforeEach(() => vi.clearAllMocks());
afterEach(cleanup);

describe('Lojas que emitem', () => {
  it('não aparece para quem tem uma loja só', () => {
    const { container } = render(<LojasQueEmitem dados={{ lojas: [loja()], serieSugerida: '2' }} podeMudar />);
    expect(container.innerHTML).toBe('');
  });

  it('cadastra com a série sugerida, em teste', () => {
    render(<LojasQueEmitem dados={{ lojas: [loja(), loja({ id: 6, nome: 'Loja Praia' })], serieSugerida: '4' }} podeMudar />);
    fireEvent.click(screen.getAllByRole('button', { name: 'Emitir com o CNPJ desta loja' })[0]!);
    expect((screen.getByLabelText('Série da NF-e') as HTMLInputElement).value).toBe('4');
    expect(screen.getByRole('radio', { name: 'em teste, sem valor fiscal' }).getAttribute('aria-checked')).toBe('true');
    expect(screen.queryByLabelText('Motivo da troca')).toBeNull();
    fireEvent.click(screen.getByRole('radio', { name: 'valendo' }));
    expect(screen.getByLabelText('Digite PRODUÇÃO para confirmar')).toBeTruthy();
    fireEvent.click(screen.getByRole('radio', { name: 'em teste, sem valor fiscal' }));
    fireEvent.submit(screen.getByRole('form', { name: 'Cadastro fiscal da loja Loja Centro' }));
    expect(envios.post).toHaveBeenCalledWith('/nfe-brasil/configuracao/lojas/5', expect.objectContaining({ serie_nfe: '4', ambiente: 2, crt: null, cep: '29000-000' }));
  });

  it('diz o que falta e dá o botão que resolve', () => {
    expect(oQueFalta(loja({ faltaNoCadastro: ['CNPJ', 'inscrição estadual'] }))).toBe('Falta no cadastro da loja: CNPJ, inscrição estadual.');
    expect(oQueFalta(loja({ emissora: emite }))).toContain('Falta o certificado digital');
    expect(oQueFalta(loja({ emissora: emite, certificado: { validoAte: '01/01/2026', vencido: true } }))).toContain('venceu');
    expect(oQueFalta(loja({ emissora: emite, outroTitular: false }))).toBeNull();
    render(<LojasQueEmitem dados={{ lojas: [loja({ faltaNoCadastro: ['CNPJ'] }), loja({ id: 6, emissora: emite })], serieSugerida: '4' }} podeMudar />);
    expect(screen.getByRole('link', { name: 'Completar o cadastro da loja' }).getAttribute('href')).toBe('/business-location');
    expect(screen.getByRole('button', { name: 'Enviar o certificado' })).toBeTruthy();
  });

  it('sem permissão, só mostra', () => {
    render(<LojasQueEmitem dados={{ lojas: [loja(), loja({ id: 6 })], serieSugerida: '4' }} podeMudar={false} />);
    expect(screen.queryByRole('button')).toBeNull();
    expect(screen.getByText(/Peça a quem administra/)).toBeTruthy();
  });
});
