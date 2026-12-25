/** Tendências pelas fotos: o que é da tela. Servidor: UC-VLOJ-698 a 706. */
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

const reload = vi.fn();
const visit = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null, router: { reload: (...a: unknown[]) => reload(...a), get: (...a: unknown[]) => visit(...a) }, usePage: () => ({ props: { jana: { uso: { respostas: 0, franquia: 100 } } } }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));

import Tendencias, { type Aberta, type TendenciasProps } from '@/Pages/Loja/Tendencias/Index';

const responde = (...corpos: unknown[]) => {
  let n = 0;
  const f = vi.fn((_u: string, _o?: RequestInit) => { const c = corpos[Math.min(n++, corpos.length - 1)] as { status?: number }; const status = c?.status ?? 200; return Promise.resolve({ ok: status < 400, status, json: () => Promise.resolve(c) }); });
  vi.stubGlobal('fetch', f);
  return f;
};
const botao = (nome: string | RegExp) => screen.getByRole('button', { name: nome }) as HTMLButtonElement;
afterEach(() => { cleanup(); vi.unstubAllGlobals(); reload.mockReset(); visit.mockReset(); });

const foto = (id: number, lida = false) => ({ id, tem: true, lida, pecas: lida ? 1 : 0 });
const aberta: Aberta = { id: 4, nome: 'Inverno', apaga_em: '2027-03-25', fotos: [foto(1), foto(2), foto(3)], previa: { fotos: 3, restam: 100 }, tendencias: [] };
const props: TendenciasProps = { leituras: [], aberta, maximo: 20, dias: 90, orcamento: true, previsao: true };

describe('Tendências pelas fotos', () => {
  it('UC-LTEND-01 · diz quanto gasta antes, e lê uma por vez até acabar', async () => {
    const f = responde({ faltam: 2 }, { faltam: 1 }, { faltam: 0 });
    render(<Tendencias {...props} />);
    expect(screen.getByTestId('previa').textContent).toBe('Ler 3 fotos gasta 3 respostas da IA. Você ainda tem 100 neste mês.');
    expect(f).not.toHaveBeenCalled();
    fireEvent.click(botao('Ler as fotos'));
    await waitFor(() => expect(reload).toHaveBeenCalled());
    expect(f.mock.calls.map(([u]) => u)).toEqual(Array(3).fill('/loja/tendencias/4/ler'));
  });

  it('UC-LTEND-01 · para no limite com a mensagem do servidor; sem resposta sobrando não deixa ler', async () => {
    const f = responde({ faltam: 2 }, { status: 429, message: 'A sua empresa chegou no limite de IA deste mês.' });
    const { rerender } = render(<Tendencias {...props} />);
    fireEvent.click(botao('Ler as fotos'));
    expect((await screen.findByRole('alert')).textContent).toContain('chegou no limite');
    expect(f).toHaveBeenCalledTimes(2);
    rerender(<Tendencias {...props} aberta={{ ...aberta, previa: { fotos: 3, restam: 0 } }} />);
    expect(botao('Ler as fotos').disabled).toBe(true);
    expect(screen.getByTestId('previa').textContent).toContain('dá para ler 0');
  });

  it('UC-LTEND-01 · envia uma foto por vez e não passa de 20', async () => {
    const f = responde({ id: 1 });
    render(<Tendencias {...props} maximo={5} />);
    const arquivos = [1, 2, 3].map((n) => new File(['x'], `f${n}.jpg`, { type: 'image/jpeg' }));
    fireEvent.change(screen.getByLabelText(/cabem mais 2/), { target: { files: arquivos } });
    await waitFor(() => expect(reload).toHaveBeenCalled());
    expect(f.mock.calls.map(([u]) => u)).toEqual(Array(2).fill('/loja/tendencias/4/fotos'));
    expect(screen.getByRole('alert').textContent).toContain('Cabem mais 2 fotos');
  });

  it('UC-LTEND-02 · mostra as fotos de cada tendência, a situação e para onde levar', () => {
    const tendencias = [
      { nome: 'Vestido em verde', fotos: [1, 2], loja: { modelos: 1, exemplos: ['Vestido Aurora'], saldo: 2, vendeu: 6, situacao: 'vende_bem' as const, categoria_id: 8, colecao: 'Verão 27' } },
      { nome: 'Saia, comprimento midi', fotos: [2, 3], loja: { modelos: 0, exemplos: [], saldo: 0, vendeu: 0, situacao: 'falta' as const, categoria_id: null, colecao: null } },
      { nome: 'Estilo boho', fotos: [1, 3], loja: null },
    ];
    const lidas = { ...aberta, fotos: [foto(1, true), foto(2, true), { ...foto(3, true), tem: false }], previa: { fotos: 0, restam: 97 }, tendencias };
    const { rerender } = render(<Tendencias {...props} aberta={lidas} />);
    const linha = screen.getByText('Vestido em verde').closest('li')!;
    expect(within(linha).getAllByRole('img').map((i) => i.getAttribute('src'))).toEqual(['/loja/tendencias/fotos/1', '/loja/tendencias/fotos/2']);
    expect(within(linha).getByText('Tem e vende bem')).toBeTruthy();
    expect(within(linha).getByText(/2 em estoque, 6 vendidas em 90 dias/)).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Levar Vestido em verde ao orçamento de compra' }).getAttribute('href')).toBe('/loja/orcamento?colecao=Ver%C3%A3o+27');
    expect(screen.getByRole('link', { name: 'Ver a previsão de compra de Saia, comprimento midi' }).getAttribute('href')).toBe('/loja/previsao');
    expect(screen.getByText('Falta na loja')).toBeTruthy();
    expect(screen.queryByTestId('previa')).toBeNull();
    rerender(<Tendencias {...props} aberta={lidas} orcamento={false} previsao={false} />);
    expect(screen.queryAllByRole('link')).toHaveLength(0);
  });
});
