/**
 * Contagem de estoque na tela: leitor, falha de rede, diferenças e aprovação.
 *
 * Cobre UC-VLOJ-129 e UC-SUPRI-54. O servidor está em tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php (UC-VLOJ-116 a 128).
 * @covers-us US-ESTOQUE-008
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const reload = vi.fn();
const visit = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
    <a href={href} {...rest}>
      {children}
    </a>
  ),
  router: { visit: (...a: unknown[]) => visit(...a), reload: (...a: unknown[]) => reload(...a) },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() } }));

const enviar = vi.fn();
vi.mock('@/Pages/SellReturn/Ocorrencias/_components/ocorrencia', async (original) => ({
  ...(await original<typeof import('@/Pages/SellReturn/Ocorrencias/_components/ocorrencia')>()),
  enviar: (...a: unknown[]) => enviar(...a),
}));

import ContagemIndex from '@/Pages/Estoque/Contagem/Index';
import ContagemShow from '@/Pages/Estoque/Contagem/Show';

afterEach(() => {
  cleanup();
  [reload, visit, enviar].forEach((f) => f.mockReset());
});

const contagem = { id: 4, loja: 'Loja A', descricao: null, setor: 'Blusas', status: 'aberta' as const, aberta_em: '2026-12-24 09:00:00', fechada_em: null, ajustada_em: null, quem_abriu: 'Bia' };
const blusa = { variation_id: 21, produto: 'Blusa', grade: 'P', sku: 'BL-P' };
const aberta = { contagem, contados: [], totais: { itens: 0, pecas: 0, faltam: 1 }, faltantes: [blusa], diferencas: null, recusa_aprovar: null, permissions: { contar: true, aprovar: false } };
const lida = (qtd: number) => ({ ok: true, status: 200, mensagem: '', dados: { item: { ...blusa, qtd_contada: qtd, contado_por: 'Bia' }, totais: { itens: 1, pecas: qtd, faltam: 0 } } });
const ler = (codigo: string) => {
  fireEvent.change(screen.getByLabelText('Código da etiqueta'), { target: { value: codigo } });
  fireEvent.click(screen.getByRole('button', { name: 'Somar' }));
};

describe('UC-VLOJ-129 · a contagem na tela', () => {
  it('cada leitura soma, limpa o campo e volta o foco; não mostra o saldo do sistema', async () => {
    enviar.mockResolvedValueOnce(lida(1)).mockResolvedValueOnce(lida(2));
    render(<ContagemShow {...aberta} />);
    ler('BL-P');
    ler('BL-P');
    await waitFor(() => expect(screen.getByRole('status').textContent).toContain('Blusa · P: 2'));
    expect(enviar.mock.calls.map((c) => [c[0], c[2].codigo, c[2].quantidade])).toEqual([['/estoque/contagens/4/leituras', 'BL-P', 1], ['/estoque/contagens/4/leituras', 'BL-P', 1]]);
    expect(enviar.mock.calls[0]![2].chave).not.toBe(enviar.mock.calls[1]![2].chave);
    expect((screen.getByLabelText('Código da etiqueta') as HTMLInputElement).value).toBe('');
    expect(document.activeElement).toBe(screen.getByLabelText('Código da etiqueta'));
    expect(screen.queryByText('Sistema')).toBeNull();
    expect(screen.getByText('Tudo o que tem saldo foi contado.')).toBeTruthy();
  });

  it('sem rede a leitura fica guardada e o reenvio leva a mesma chave; fechar espera', async () => {
    enviar.mockResolvedValueOnce({ ok: false, status: 0, mensagem: 'Erro de rede', dados: null }).mockResolvedValueOnce(lida(1));
    render(<ContagemShow {...aberta} totais={{ itens: 1, pecas: 1, faltam: 0 }} />);
    ler('BL-P');
    const botao = await screen.findByRole('button', { name: 'Reenviar 1 leitura' });
    expect((screen.getByRole('button', { name: 'Fechar contagem' }) as HTMLButtonElement).disabled).toBe(true);
    fireEvent.click(botao);
    await waitFor(() => expect(enviar).toHaveBeenCalledTimes(2));
    expect(enviar.mock.calls[1]![2]).toEqual(enviar.mock.calls[0]![2]);
    await waitFor(() => expect((screen.getByRole('button', { name: 'Fechar contagem' }) as HTMLButtonElement).disabled).toBe(false));
  });

  it('código desconhecido aparece como erro e nada é contado', async () => {
    enviar.mockResolvedValue({ ok: false, status: 422, mensagem: 'Código X1 não encontrado. Confira a etiqueta.', dados: null });
    render(<ContagemShow {...aberta} />);
    ler('X1');
    await waitFor(() => expect(screen.getByRole('status').textContent).toContain('Código X1 não encontrado'));
    expect(screen.getByText('Nada contado ainda.')).toBeTruthy();
  });

  const fechada = {
    ...aberta, contagem: { ...contagem, status: 'fechada' as const }, faltantes: [], totais: { itens: 2, pecas: 9, faltam: 0 }, permissions: { contar: true, aprovar: true },
    diferencas: [{ ...blusa, saldo: 5, contado: 3, diferenca: -2, valor: -20 }, { ...blusa, variation_id: 22, grade: 'M', sku: 'BL-M', saldo: 5, contado: 6, diferenca: 1, valor: 10 }],
  };

  it('quem aprova vê falta e sobra, manda contar de novo só o marcado e aprova depois de confirmar', async () => {
    enviar.mockResolvedValue({ ok: true, status: 200, mensagem: '', dados: {} });
    render(<ContagemShow {...fechada} />);
    expect(screen.getByText('−2')).toBeTruthy();
    expect(screen.getByText('+1')).toBeTruthy();
    fireEvent.click(screen.getByLabelText('Contar Blusa · P de novo'));
    fireEvent.click(screen.getByRole('button', { name: 'Mandar contar de novo (1)' }));
    await waitFor(() => expect(enviar).toHaveBeenCalledWith('/estoque/contagens/4/reabrir', 'POST', { variacoes: [21] }));

    await waitFor(() => expect((screen.getByRole('button', { name: 'Aprovar e ajustar o estoque' }) as HTMLButtonElement).disabled).toBe(false));
    fireEvent.click(screen.getByRole('button', { name: 'Aprovar e ajustar o estoque' }));
    expect(enviar).toHaveBeenCalledTimes(1); // só depois de confirmar
    fireEvent.click(await screen.findByRole('button', { name: 'Aprovar' }));
    await waitFor(() => expect(enviar).toHaveBeenCalledWith('/estoque/contagens/4/aprovar', 'POST', undefined));
  });

  it('quem contou vê o motivo e o botão desligado; quem só conta vê que espera aprovação', () => {
    render(<ContagemShow {...fechada} recusa_aprovar="Quem contou não aprova a própria contagem." />);
    expect(screen.getByText('Quem contou não aprova a própria contagem.')).toBeTruthy();
    expect((screen.getByRole('button', { name: 'Aprovar e ajustar o estoque' }) as HTMLButtonElement).disabled).toBe(true);
    cleanup();
    render(<ContagemShow {...fechada} diferencas={null} />);
    expect(screen.getByText(/Agora é com quem aprova/)).toBeTruthy();
  });

  it('a sugestão do dia abre a contagem dos mais vendidos da loja', async () => {
    enviar.mockResolvedValue({ ok: true, status: 200, mensagem: '', dados: { contagem: { id: 8 } } });
    render(<ContagemIndex contagens={[]} lojas={[{ id: 1, nome: 'Loja A' }]} categorias={[]} marcas={[]} colecoes={[]} permissions={{ contar: true, aprovar: false }} />);
    fireEvent.click(screen.getByRole('button', { name: 'Sugestão do dia' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Começar a contar' }));
    await waitFor(() => expect(visit).toHaveBeenCalledWith('/estoque/contagens/8'));
    expect(enviar.mock.calls[0]![2]).toMatchObject({ location_id: 1, sugestao: true, category_id: null });
  });
});

describe('Contagem rotativa (UC-VLOJ-468)', () => {
  it('mostra quanto de cada classe está em dia e quantas faltam; sem a chave, a tela é a de antes', () => {
    const base = { contagens: [], lojas: [{ id: 1, nome: 'Centro' }], categorias: [], marcas: [], colecoes: [], permissions: { contar: true, aprovar: false } };
    const classe = (c: string, em_dia: number, para_contar: number) => ({ classe: c, prazo: 30, total: em_dia + para_contar, em_dia, para_contar });
    const { unmount } = render(<ContagemIndex {...base} rotativa={[{ loja: { id: 1, nome: 'Centro' }, itens: [5, 6], classes: [classe('A', 3, 2), classe('B', 4, 0), classe('C', 9, 1)] }]} />);
    expect(screen.getByText('3 de 5')).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Contar a lista do dia' })).toBeTruthy();
    unmount();
    render(<ContagemIndex {...base} />);
    expect(screen.queryByText(/Contagem rotativa/)).toBeNull();
    expect(screen.getByRole('button', { name: 'Sugestão do dia' })).toBeTruthy();
  });
});

describe('UC-SUPRI-54 · a câmera do celular lê o código', () => {
  it('o código visto soma uma peça; sem leitor no navegador, a tela diz e o campo continua valendo', async () => {
    const janela = window as unknown as { BarcodeDetector?: unknown };
    const parar = vi.fn();
    janela.BarcodeDetector = class { detect = async () => [{ rawValue: 'BL-P' }]; };
    vi.stubGlobal('navigator', { ...navigator, mediaDevices: { getUserMedia: async () => ({ getTracks: () => [{ stop: parar }] }) } });
    const tocar = vi.spyOn(HTMLMediaElement.prototype, 'play').mockResolvedValue(undefined);
    enviar.mockResolvedValue(lida(1));
    render(<ContagemShow {...aberta} />);
    fireEvent.click(screen.getByRole('button', { name: 'Usar a câmera' }));
    await waitFor(() => expect(enviar).toHaveBeenCalled(), { timeout: 2000 });
    expect(enviar.mock.calls[0]![2]).toMatchObject({ codigo: 'BL-P', quantidade: 1 });
    await new Promise((r) => setTimeout(r, 700));
    expect(enviar).toHaveBeenCalledTimes(1); // a mesma etiqueta parada na frente da câmera não soma de novo
    fireEvent.click(screen.getByRole('button', { name: 'Fechar câmera' }));
    expect(parar).toHaveBeenCalled();
    delete janela.BarcodeDetector;
    fireEvent.click(screen.getByRole('button', { name: 'Usar a câmera' }));
    expect((await screen.findByRole('alert')).textContent).toContain('não lê código pela câmera');
    tocar.mockRestore();
    vi.unstubAllGlobals();
  });
});
