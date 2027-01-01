// @covers UC-NFTR-106 UC-NFTR-107 UC-NFTR-108 UC-NFTR-110 — a empresa manda a lista ao contador dela, copia o link, vê a
// situação, e diz o que é mercadoria e o que é serviço, sem ligar para ninguém.
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));

import EnvioAoContador from '@/Pages/Fiscal/_components/EnvioAoContador';
import NaturezaDosProdutos from '@/Pages/NfeBrasil/Tributacao/_components/NaturezaDosProdutos';

const envio = (mudar = {}) => ({
  id: 1, nome: 'Contadora Teste', email: 'c@contador.test', situacao: 'enviado', enviado_em: '31/12/2026 10:00', aberto_em: null, vence_em: '14/01/2027',
  itens: 3, aprovados: 0, ajustes: [], url: 'https://exemplo.test/revisao/1', ...mudar,
});
const contador = { nome: 'Contadora Teste', email: 'c@contador.test', crc: null };
const resposta = (corpo: unknown, status = 200) => ({ ok: status < 400, status, json: async () => corpo }) as Response;

let pedidos: Array<{ url: string; corpo: Record<string, unknown> | null }>;
function servidor(responder: (url: string, post: boolean) => Response) {
  pedidos = [];
  vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
    pedidos.push({ url, corpo: init?.body ? JSON.parse(String(init.body)) : null });
    return responder(url, init?.method === 'POST');
  }));
}
beforeEach(() => vi.clearAllMocks());
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('Enviar para o contador aprovar', () => {
  it('traz o e-mail do cadastro, envia e mostra a situação', async () => {
    servidor((_u, post) => resposta(post ? { envios: [envio()] } : { contador, envios: [] }));
    render(<EnvioAoContador />);
    expect(await screen.findByDisplayValue('c@contador.test')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Enviar para o contador aprovar' }));
    expect((await screen.findByRole('status')).textContent).toContain('Ele ainda não abriu');
    expect(pedidos.at(-1)?.corpo).toEqual({ nome: 'Contadora Teste', email: 'c@contador.test', crc: null });
    expect(screen.getByRole('button', { name: 'Enviar de novo' })).toBeTruthy();
  });

  it('copia o link', async () => {
    const writeText = vi.fn().mockResolvedValue(undefined);
    Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
    servidor(() => resposta({ contador, envios: [envio()] }));
    render(<EnvioAoContador />);
    fireEvent.click(await screen.findByRole('button', { name: 'Copiar link' }));
    await waitFor(() => expect(writeText).toHaveBeenCalledWith('https://exemplo.test/revisao/1'));
  });

  it.each([
    [{ situacao: 'aberto', aberto_em: '31/12/2026 11:00', aprovados: 1 }, 'Aprovou 1 de 3'],
    [{ situacao: 'aprovado', aprovados: 3 }, 'Não falta nada'],
    [{ situacao: 'ajuste', ajustes: ['ICMS é 12%'] }, 'já chegou à nossa equipe'],
    [{ situacao: 'corrigido' }, 'Mande a lista de novo'],
    [{ situacao: 'vencido', url: null }, 'Mande de novo'],
    [{ situacao: 'bloqueado', url: null }, 'link novo'],
  ])('diz o que fazer em cada situação: %o', async (mudar, texto) => {
    servidor(() => resposta({ contador, envios: [envio(mudar)] }));
    render(<EnvioAoContador />);
    expect((await screen.findByRole('status')).textContent).toContain(texto);
    if (mudar.situacao === 'ajuste') {
      expect(screen.getByRole('status').textContent).toContain('ICMS é 12%');
      expect(screen.getByRole('link', { name: 'Ver meus chamados' }).getAttribute('href')).toBe('/voz-do-cliente/meus');
    }
    expect(screen.queryByRole('button', { name: /^aprovar$/i })).toBeNull();
  });

  it('erro do servidor aparece em português, e sem permissão o quadro some', async () => {
    servidor((_u, post) => (post ? resposta({ errors: { email: ['O e-mail não saiu.'] } }, 422) : resposta({ contador, envios: [] })));
    render(<EnvioAoContador />);
    await screen.findByDisplayValue('c@contador.test'); // o botão nasce desabilitado; clicar antes de carregar não envia
    fireEvent.click(screen.getByRole('button', { name: 'Enviar para o contador aprovar' }));
    expect((await screen.findByRole('alert')).textContent).toBe('O e-mail não saiu.');
    cleanup();
    servidor(() => resposta({}, 403));
    const { container } = render(<EnvioAoContador />);
    await waitFor(() => expect(container.innerHTML).toBe(''));
  });
});

describe('Mercadoria ou serviço', () => {
  const lista = {
    produtos: [
      { id: 7, nome: 'Placa', sku: 'P1', categoria: 'Placas', natureza: null, codigo: null },
      { id: 8, nome: 'Caixa', sku: 'P2', categoria: null, natureza: 'pendente', codigo: null },
    ],
    achados: 2, totais: { todos: 2, servico: 0, mercadoria: 0, pendente: 1, sem: 1 },
  };

  it('marca, escolhe o serviço pelo nome e salva', async () => {
    servidor((u, post) => resposta(u.startsWith('/nfse/servicos') ? { servicos: [{ codigo: '240102', lc116: '24.01', descricao: 'Confecção de placas' }] } : post ? { gravados: 1, message: 'Salvo.' } : lista));
    render(<NaturezaDosProdutos />);
    expect(await screen.findByText('Sem escolha: sai na NF-e')).toBeTruthy();
    expect(screen.getByText('A decidir: a venda espera')).toBeTruthy();
    fireEvent.click(screen.getByRole('checkbox', { name: 'Placa' }));
    fireEvent.click(screen.getAllByRole('button', { name: 'Serviço' }).at(-1)!);
    const salvar = screen.getByRole('button', { name: 'Salvar como serviço' }) as HTMLButtonElement;
    expect(salvar.disabled).toBe(true);
    fireEvent.change(screen.getByLabelText('Qual serviço?'), { target: { value: 'placa' } });
    fireEvent.click(await screen.findByRole('button', { name: /Confecção de placas/ }));
    fireEvent.click(salvar);
    await waitFor(() => expect(pedidos.find((p) => p.corpo)?.corpo).toEqual({ produtos: [7], natureza: 'servico', servico: '240102' }));
  });

  it('se o servidor recusa, diz por quê e mantém o que foi marcado', async () => {
    servidor((_u, post) => (post ? resposta({ message: 'Produto não encontrado.' }, 422) : resposta(lista)));
    render(<NaturezaDosProdutos />);
    fireEvent.click(await screen.findByRole('checkbox', { name: 'Placa' }));
    fireEvent.click(screen.getAllByRole('button', { name: 'Mercadoria' }).at(-1)!);
    expect((await screen.findByRole('alert')).textContent).toBe('Produto não encontrado.');
    expect(screen.getByText('produto marcado', { exact: false })).toBeTruthy();
  });
});
