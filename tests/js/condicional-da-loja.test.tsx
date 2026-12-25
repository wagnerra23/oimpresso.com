/**
 * Condicional na tela (tipo novo da consignação): o que a vendedora vê e clica.
 *
 * Cobre UC-VLOJ-115. O servidor está em tests/Feature/Domain/Loja/CondicionalTest.php (UC-VLOJ-100 a 114).
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';

const get = vi.fn();
const visit = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
    <a href={href} {...rest}>
      {children}
    </a>
  ),
  router: { visit: (...a: unknown[]) => visit(...a), reload: vi.fn(), get: (...a: unknown[]) => get(...a), post: vi.fn() },
  usePage: () => ({ props: {}, url: '/vendas/condicionais' }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() } }));

const enviar = vi.fn();
const buscar = vi.fn();
vi.mock('@/Pages/SellReturn/Ocorrencias/_components/ocorrencia', async (original) => ({
  ...(await original<typeof import('@/Pages/SellReturn/Ocorrencias/_components/ocorrencia')>()),
  enviar: (...a: unknown[]) => enviar(...a),
  buscar: (...a: unknown[]) => buscar(...a),
}));

import ConsignacaoAcerto from '@/Pages/Sells/Consignacao/Acerto';
import ConsignacaoIndex from '@/Pages/Sells/Consignacao/Index';

afterEach(() => {
  cleanup();
  [get, visit, enviar, buscar].forEach((f) => f.mockReset());
});

const remessa = {
  id: 7, numero: 'CD-0007', estado: 'aberta', revendedor: 'Ana Fictícia', contact_id: 3, rota: null, com_nota: false, local: 'Loja A', location_id: 1,
  saida_em: '2026-12-20', observacao: null, encerrada_em: null, pode_cancelar: true,
};
// Levou 3 P e 1 M a 80,00.
const itens = [
  { id: 11, produto: 'Blusa — P', sku: 'BL-P', unidade: 'UN', saiu: 3, vendido: 0, devolvido: 0, em_poder: 3, preco: 80 },
  { id: 12, produto: 'Blusa — M', sku: 'BL-M', unidade: 'UN', saiu: 1, vendido: 0, devolvido: 0, em_poder: 1, preco: 80 },
];
const acerto = (tipo?: 'condicional') => ({
  remessa: tipo ? { ...remessa, devolver_ate: '2026-12-23' } : { ...remessa, numero: 'CS-0007' }, itens, acertos: [], depositos: [{ id: 1, nome: 'Loja A' }], credito: 0,
  formas: [{ value: 'dinheiro', label: 'Dinheiro' }], hoje: '2026-12-24', vencimento_padrao: '2027-01-23', ...(tipo ? { tipo } : {}),
});
const lista = (extra: Record<string, unknown> = {}) => ({
  filtros: { estado: 'aberta', q: '' }, abas: [{ estado: 'aberta', rotulo: 'Abertas', n: 1 }, { estado: 'vencidas', rotulo: 'Vencidas', n: 1 }],
  kpis: { abertas: 1, revendedores: 1, unidades_em_poder: 4, valor_em_poder: 320, acertado_mes: 0 },
  remessas: { data: [], current_page: 1, last_page: 1, per_page: 25, total: 0, from: null, to: null, links: [] } as never,
  detalhe: null, locais: [{ id: 1, nome: 'Loja A' }], permissions: { criar: true, cancelar: true }, ...extra,
});
const daCondicional = { tipo: 'condicional' as const, vencidas: 1, vendedoras: [{ id: 5, nome: 'Bia' }], prazo_padrao: '2026-12-27', hoje: '2026-12-24' };

describe('UC-VLOJ-115 · a condicional na tela', () => {
  it('marca o que voltou, e "O que não voltou vira venda" preenche o resto; o envio leva cada peça e a chave', async () => {
    enviar.mockResolvedValue({ ok: true, status: 200, mensagem: '', dados: { ocorrencia: { numero: 'AC-0001' }, remessa: { estado: 'encerrada' } } });
    render(<ConsignacaoAcerto {...acerto('condicional')} />);
    expect(document.body.textContent).not.toMatch(/revendedor|consigna/i);

    fireEvent.change(screen.getByLabelText('Quantas voltaram de Blusa — P'), { target: { value: '1' } });
    // Peça que ninguém marcou não vira venda sozinha.
    expect((screen.getByLabelText('Quantas ficaram de Blusa — P') as HTMLInputElement).value).toBe('0');
    fireEvent.change(screen.getByLabelText('Quantas voltaram de Blusa — M'), { target: { value: '1' } });
    fireEvent.click(screen.getByRole('button', { name: 'O que não voltou vira venda' }));
    expect((screen.getByLabelText('Quantas ficaram de Blusa — P') as HTMLInputElement).value).toBe('2');
    expect((screen.getByLabelText('Quantas ficaram de Blusa — M') as HTMLInputElement).value).toBe('0');

    fireEvent.click(screen.getByRole('button', { name: 'Fechar acerto' }));
    await waitFor(() => expect(visit).toHaveBeenCalled());
    const [url, , corpo] = enviar.mock.calls[0]!;
    // 3 − 1 = 2 P a 80,00 = 160,00.
    expect(url).toBe('/vendas/condicionais/7/acerto');
    expect(corpo).toMatchObject({ itens: [{ item_id: 11, vendeu: 2, volta: 1 }, { item_id: 12, vendeu: 0, volta: 1 }], forma: 'dinheiro' });
    expect(corpo.chave).toBeTruthy();
    expect(screen.getAllByText(/R\$\s*160,00/).length).toBeGreaterThan(0);
  });

  it('se a rede cai, o reenvio leva a mesma chave; depois da resposta, a chave muda', async () => {
    enviar.mockResolvedValueOnce({ ok: false, status: 0, mensagem: 'Erro de rede', dados: null }).mockResolvedValue({ ok: false, status: 422, mensagem: 'Recusado', dados: null });
    render(<ConsignacaoAcerto {...acerto('condicional')} />);
    fireEvent.click(screen.getByRole('button', { name: 'O que não voltou vira venda' }));
    for (const n of [1, 2, 3]) {
      fireEvent.click(screen.getByRole('button', { name: 'Fechar acerto' }));
      await waitFor(() => expect(enviar).toHaveBeenCalledTimes(n));
      await waitFor(() => expect((screen.getByRole('button', { name: 'Fechar acerto' }) as HTMLButtonElement).disabled).toBe(false));
    }
    const chaves = enviar.mock.calls.map((c) => c[2].chave);
    expect(chaves[1]).toBe(chaves[0]);
    expect(chaves[2]).not.toBe(chaves[1]);
  });

  it('a saída pede cliente, prazo e vendedora; o leitor inclui a peça e soma a segunda leitura', async () => {
    buscar.mockImplementation(async (url: string) => ({ ok: true, status: 200, mensagem: '', dados: url.includes('/clientes')
      ? { revendedores: [{ id: 3, nome: 'Ana Fictícia', cidade: null }] }
      : { produtos: [{ variation_id: 21, nome: 'Blusa — P', sku: 'BL-P', unidade: 'UN', estoque: 5, preco: 80 }, { variation_id: 22, nome: 'Blusa — PP', sku: 'BL-PP', unidade: 'UN', estoque: 5, preco: 80 }] } }));
    enviar.mockResolvedValue({ ok: true, status: 200, mensagem: '', dados: { remessa: { id: 9, numero: 'CD-0009' } } });
    render(<ConsignacaoIndex {...lista(daCondicional)} />);
    fireEvent.click(screen.getByRole('button', { name: 'Nova condicional' }));
    const painel = within(await screen.findByRole('dialog'));
    fireEvent.click(await painel.findByRole('option', { name: 'Ana Fictícia' }));
    expect((painel.getByLabelText('Devolver até') as HTMLInputElement).value).toBe('2026-12-27');
    expect(painel.getByLabelText('Vendedora que atendeu')).toBeTruthy();
    expect(painel.queryByText(/NF-e|Rota/)).toBeNull();

    const leitor = painel.getByLabelText('Peças');
    for (const n of ['1', '2']) {
      fireEvent.change(leitor, { target: { value: 'BL-P' } });
      fireEvent.keyDown(leitor, { key: 'Enter' });
      await waitFor(() => expect((painel.getByLabelText('Quantidade de Blusa — P') as HTMLInputElement).value).toBe(n));
    }
    fireEvent.click(painel.getByRole('button', { name: 'Registrar saída' }));
    await waitFor(() => expect(enviar).toHaveBeenCalled());
    expect(enviar.mock.calls[0]![0]).toBe('/vendas/condicionais');
    expect(enviar.mock.calls[0]![2]).toMatchObject({ contact_id: 3, location_id: 1, devolver_ate: '2026-12-27', vendedora_id: null,
      itens: [{ variation_id: 21, quantidade: 2, preco_unitario: 80 }] });
  });

  it('a gaveta mostra vencida, comprovantes e o lembrete para copiar ou abrir no WhatsApp, sem enviar nada', () => {
    const texto = 'Oi, Ana! Passando para lembrar das peças';
    render(<ConsignacaoIndex {...lista({ ...daCondicional, detalhe: { remessa: { ...remessa, devolver_ate: '2026-12-23', vencida: true, vendedora: 'Bia', celular: '(48) 90000-0000', lembrete: texto }, itens, acertos: [] } })} />);
    expect(screen.getByText('Vencida')).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Abrir no WhatsApp' }).getAttribute('href')).toBe(`https://wa.me/5548900000000?text=${encodeURIComponent(texto)}`);
    expect(screen.getByRole('link', { name: 'Comprovante 80 mm' }).getAttribute('href')).toBe('/vendas/condicionais/7/comprovante?papel=80');
    expect(screen.getByRole('link', { name: 'Comprovante A4' }).getAttribute('href')).toBe('/vendas/condicionais/7/comprovante');
    expect(enviar).not.toHaveBeenCalled();
  });

  it('sem o tipo, a consignação fica com os textos, os campos e o preenchimento de antes', () => {
    render(<ConsignacaoAcerto {...acerto()} />);
    expect(screen.getByText('A cobrar do revendedor')).toBeTruthy();
    fireEvent.change(screen.getByLabelText('Quantidade vendida de Blusa — P'), { target: { value: '1' } });
    expect((screen.getByLabelText('Quantidade que volta de Blusa — P') as HTMLInputElement).value).toBe('2');
    expect(screen.queryByText('O que não voltou vira venda')).toBeNull();
    cleanup();
    render(<ConsignacaoIndex {...lista()} />);
    expect(screen.getByRole('button', { name: 'Nova remessa' })).toBeTruthy();
    expect(screen.getByText('Acertado no mês')).toBeTruthy();
    expect(document.body.textContent).not.toMatch(/condiciona/i);
  });
});
