// @covers UC-NFTR-111 UC-NFTR-113 UC-NFTR-114 UC-NFTR-115 UC-NFTR-116 UC-NFTR-117 — a IA propõe, a tela mostra, e só o contador aprova.
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));

import ImpostosPelaIa from '@/Pages/NfeBrasil/Tributacao/_components/ImpostosPelaIa';

const proposta = (mudar = {}) => ({
  id: 7, ncm: '77180001', confianca: 0.9, motivo: 'Revenda comum.', status: 'pendente', comentario: null, mudancas: { cfop: [null, '5102'], aliquota_icms: [0.12, 0.17] },
  situacoes: [{ caso: 'Empresa com inscrição estadual, SP', cfop: '6102', codigo: '00', icms: 0.12, difal: null, aviso: null }], perguntas: [], base_legal: 'Norma', produtos: 2, uf: 'SC', so_pergunta: false, ...mudar,
});
const painel = (mudar = {}) => ({
  pro: true, propostas: [], outras_notas: [{ nota: 'Devolução de venda (o cliente devolve)', sentido: 'entrada', cfop: 'o de devolução', imposto: 'Copiado da nota de venda.' }], faltam: 3, sem_ncm: 0, ...mudar,
});
const resposta = (corpo: unknown, status = 200) => ({ ok: status < 400, status, json: async () => corpo }) as Response;

let posts: string[];
function servidor(ver: unknown, gravar: () => Response) {
  posts = [];
  vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
    if (init?.method !== 'POST') return resposta(ver);
    posts.push(url);
    return gravar();
  }));
}
beforeEach(() => vi.clearAllMocks());
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('Impostos pela IA', () => {
  it('pede a proposta, mostra cada venda e manda ao contador, sem botão de aprovar', async () => {
    servidor(painel(), () => resposta(painel({ propostas: [proposta()], criadas: 1, faltam: 2 })));
    render(<ImpostosPelaIa />);
    fireEvent.click(await screen.findByRole('button', { name: 'Configurar com a IA' }));
    expect(await screen.findByText(/1 item espera o contador/)).toBeTruthy();
    expect(screen.getByText('6102')).toBeTruthy();
    expect(screen.getByText('17%')).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Enviar para o contador aprovar' }).getAttribute('href')).toBe('#contador');
    expect(screen.queryByRole('button', { name: /aprovar|aceitar/i })).toBeNull();
    expect(screen.getByText(/Nada muda nas suas notas até o contador aprovar/)).toBeTruthy();
    expect(screen.getByText('Copiado da nota de venda.')).toBeTruthy();
  });

  it('clique duplo pede uma vez só', async () => {
    let soltar: (r: Response) => void = () => {};
    servidor(painel(), () => new Promise<Response>((ok) => { soltar = ok; }) as unknown as Response);
    render(<ImpostosPelaIa />);
    const botao = await screen.findByRole('button', { name: 'Configurar com a IA' });
    fireEvent.click(botao);
    fireEvent.click(botao);
    expect(screen.getByRole('status').textContent).toContain('dois minutos');
    expect(posts).toHaveLength(1);
    soltar(resposta(painel()));
    await waitFor(() => expect(screen.queryByRole('status')).toBeNull());
  });

  it('sem Jana Pro mostra onde conhecer, e não o botão', async () => {
    servidor(painel({ pro: false }), () => resposta({}));
    render(<ImpostosPelaIa />);
    expect((await screen.findByRole('link', { name: 'Conhecer o Jana Pro' })).getAttribute('href')).toBe('/ia/pro');
    expect(screen.queryByRole('button', { name: 'Configurar com a IA' })).toBeNull();
  });

  it('mostra a recusa do servidor em português', async () => {
    servidor(painel(), () => resposta({ errors: { ia: ['Preencha antes a Configuração padrão.'] } }, 422));
    render(<ImpostosPelaIa />);
    fireEvent.click(await screen.findByRole('button', { name: 'Configurar com a IA' }));
    expect((await screen.findByRole('alert')).textContent).toBe('Preencha antes a Configuração padrão.');
  });

  it('pergunta aparece como pergunta, e a linha sai da proposta', async () => {
    servidor(painel({ propostas: [proposta({ so_pergunta: true, mudancas: {}, situacoes: [], perguntas: ['O produto é autopeça?'] })] }), () => resposta(painel()));
    render(<ImpostosPelaIa />);
    expect(await screen.findByText('O produto é autopeça?')).toBeTruthy();
    expect(screen.getByText(/pergunta para o contador/)).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Tirar o NCM 7718.00.01 da proposta' }));
    await waitFor(() => expect(screen.queryByText('O produto é autopeça?')).toBeNull());
    expect(posts).toEqual(['/nfe-brasil/tributacao/proposta-ia/7/tirar']);
  });

  it('NCM errado pede o cadastro, com o link do produto, e não conta como item do contador', async () => {
    const item = (mudar = {}) => ({ id: 9, ncm: '77180001', motivo: 'Não serve para martelo.', total: 6, produtos: [{ id: 41, nome: 'Martelo' }], ...mudar });
    servidor(painel({ corrigir: [item(), item({ id: null, ncm: '77180002', motivo: 'Fora da tabela.' })] }), () => resposta(painel({ corrigir: [] })));
    render(<ImpostosPelaIa />);
    expect(await screen.findByText(/Corrija no cadastro: 2 NCMs/)).toBeTruthy();
    expect(screen.getAllByRole('link', { name: 'Martelo' })[0]!.getAttribute('href')).toBe('/products/41/edit');
    expect(screen.getAllByText(/e mais 5/)).toHaveLength(2);
    expect(screen.queryByText(/o contador\.$/)).toBeNull();
    expect(screen.queryByRole('button', { name: 'O NCM 7718.00.02 está certo' })).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'O NCM 7718.00.01 está certo' }));
    await waitFor(() => expect(screen.queryByText(/Corrija no cadastro/)).toBeNull());
    expect(posts).toEqual(['/nfe-brasil/tributacao/proposta-ia/9/tirar']);
  });
});
