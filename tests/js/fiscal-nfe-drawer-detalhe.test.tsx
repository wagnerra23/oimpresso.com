/**
 * Gaveta da NF-e: Itens, Eventos SEFAZ e Auditoria, as três seções do `FxNotaDrawer` do protótipo
 * (`prototipo-ui/cowork/Wagner/fiscal-page.jsx`) que faltavam em produção (medido em 2026-12-17).
 *
 * @covers-us UC-FNFE-88
 * @covers-us UC-FNFE-96
 *
 * Os dados vêm de GET /fiscal/nfe/{id}/detalhe quando a gaveta abre. O lado servidor (escopo da
 * empresa, XML × venda, permissão) está em `Modules/Fiscal/Tests/Feature/NotaDetalheGavetaTest.php`.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  // O FxShell lê o menu (`shell.menu`) para decidir a aba do DAS; sem menu, ela não aparece.
  usePage: () => ({ props: {} }),
  Link: ({ children }: { children: React.ReactNode }) => <a href="#">{children}</a>,
  router: { visit: vi.fn(), get: vi.fn(), post: vi.fn() },
}));

import NotaDrawer from '@/Pages/Fiscal/_components/NotaDrawer';
import { brl } from '@/Pages/Fiscal/_lib/fiscal-helpers';

const nota = {
  id: 42, num: 7, serie: 1, modelo: 55, key: null, status: 'autorizada', cstat: 100,
  motivo: 'Autorizado o uso da NF-e', value: 84.8,
  emittedAtIso: new Date(Date.now() - 36e5).toISOString(), when: null, transactionId: 9,
  dest: 'CLIENTE', cnpj: null, cpf: null, uf: 'SC', items: 2, cancelavel: true,
};
const codes = { 100: { tone: 'ok', label: 'Autorizado o uso da NF-e', hint: '' } };

const detalhe = {
  itens: [
    { nome: 'Camiseta lisa', codigo: 'CAM-01', qtd: 2, unidade: 'UN', valor: 59.8 },
    { nome: 'Boné', codigo: 'BON-02', qtd: 1.5, unidade: 'PC', valor: 25 },
  ],
  itensOrigem: 'xml',
  eventos: [{ id: 5, tipo: 'Carta de correção', sequencia: 1, descricao: 'Correção do endereço', status: 'autorizado', cstat: 135, quando: '10/12 14:02' }],
  auditoria: [{ quando: '10/12 13:58', autor: 'Sistema', acao: 'situação pendente → autorizada · cstat 100' }],
};

const responde = (corpo: unknown, ok = true) => {
  const fetchMock = vi.fn().mockResolvedValue({ ok, status: ok ? 200 : 500, json: () => Promise.resolve(corpo) });
  vi.stubGlobal('fetch', fetchMock);
  return fetchMock;
};

const abrir = () => render(<NotaDrawer nota={nota} sefazCodes={codes as never} onClose={() => {}} />);

const linhas = (titulo: string) => {
  const sec = screen.getByRole('heading', { name: titulo }).closest('section');
  return [...(sec?.querySelectorAll('.fx-list-i') ?? [])].map((l) => (l.textContent ?? '').replace(/\u00a0/g, ' '));
};

afterEach(() => vi.unstubAllGlobals());

describe('UC-FNFE-88 · Itens, Eventos SEFAZ e Auditoria na gaveta', () => {
  it('pede o detalhe da nota aberta e mostra as três seções na ordem do protótipo', async () => {
    const fetchMock = responde(detalhe);
    abrir();

    await screen.findByRole('heading', { name: 'Itens' });
    expect(fetchMock).toHaveBeenCalledWith('/fiscal/nfe/42/detalhe', expect.objectContaining({ credentials: 'same-origin' }));

    const titulos = [...document.querySelectorAll('.fx-drawer-sec h4')].map((h) => h.textContent);
    expect(titulos).toEqual(['Destinatário e operação', 'Itens', 'Eventos SEFAZ', 'Auditoria']);

    expect(linhas('Itens')).toEqual(['Camiseta lisaCAM-01 · 2×R$ 59,80', 'BonéBON-02 · 1,5×R$ 25,00']);
    expect(linhas('Eventos SEFAZ')).toEqual(['Carta de correção #1Correção do endereço10/12 14:02 · cstat 135']);
    expect(linhas('Auditoria')).toEqual(['Sistema situação pendente → autorizada · cstat 10010/12 13:58']);
    expect(screen.queryByText(/ainda não tem XML/)).toBeNull();
  });

  it('itens vindos da venda avisam que a nota ainda não tem XML', async () => {
    responde({ ...detalhe, itensOrigem: 'venda', eventos: [], auditoria: [] });
    abrir();

    expect(await screen.findByText('Da venda: a nota ainda não tem XML autorizado.')).toBeTruthy();
    expect(screen.queryByRole('heading', { name: 'Eventos SEFAZ' })).toBeNull();
    expect(screen.queryByRole('heading', { name: 'Auditoria' })).toBeNull();
  });

  it('falha na busca avisa e não inventa seção', async () => {
    responde({}, false);
    abrir();

    expect((await screen.findByRole('alert')).textContent).toBe('Não foi possível carregar itens, eventos e auditoria desta nota.');
    expect(screen.queryByRole('heading', { name: 'Itens' })).toBeNull();
  });
});

describe('UC-FNFE-96 · Cobrança da venda na gaveta', () => {
  // Mesmo formato da tela, com o espaço comum que `linhas` usa no lugar do espaço fixo.
  const reais = (n: number) => brl(n).replace(/\u00a0/g, ' ');
  const cobranca = { situacao: 'aberta', titulo: 'R-0042', valor: 84.8, aberto: 84.8, vencimento: '15/01/2027', href: '/financeiro/unificado?lente=receber&busca=R-0042' };

  it('título em aberto: número com link para o Financeiro, vencimento e valor, entre Itens e Eventos', async () => {
    responde({ ...detalhe, cobranca });
    abrir();

    await screen.findByRole('heading', { name: 'Cobrança' });
    const titulos = [...document.querySelectorAll('.fx-drawer-sec h4')].map((h) => h.textContent);
    expect(titulos).toEqual(['Destinatário e operação', 'Itens', 'Cobrança', 'Eventos SEFAZ', 'Auditoria']);
    expect(linhas('Cobrança')).toEqual([`Título R-0042 · vence 15/01/2027 · a receber${reais(84.8)}`]);
    expect(screen.getByRole('link', { name: 'Título R-0042' }).getAttribute('href')).toBe(cobranca.href);
  });

  it('recebida em parte mostra o que falta; quitada diz "recebido"', async () => {
    responde({ ...detalhe, cobranca: { ...cobranca, aberto: 40 } });
    const { unmount } = abrir();
    await screen.findByRole('heading', { name: 'Cobrança' });
    expect(linhas('Cobrança')).toEqual([`Título R-0042 · vence 15/01/2027 · a receber ${reais(40)} de ${reais(84.8)}${reais(84.8)}`]);
    unmount();

    responde({ ...detalhe, cobranca: { ...cobranca, situacao: 'paga', aberto: 0 } });
    abrir();
    await screen.findByRole('heading', { name: 'Cobrança' });
    expect(linhas('Cobrança')).toEqual([`Título R-0042 · vence 15/01/2027 · recebido${reais(84.8)}`]);
  });

  it('quem não vê contas a receber lê só que a cobrança existe, sem número nem valor', async () => {
    responde({ ...detalhe, cobranca: { situacao: 'restrita' } });
    abrir();

    expect(await screen.findByText('A venda tem cobrança no Financeiro. Só quem vê contas a receber abre o título.')).toBeTruthy();
    expect(linhas('Cobrança')).toEqual([]);
  });

  it('sem título, sem venda ou de valor zero, a seção não aparece', async () => {
    for (const c of [null, { situacao: 'sem_titulo' }, { situacao: 'sem_valor', valor: 0, aberto: 0 }]) {
      responde({ ...detalhe, cobranca: c });
      const { unmount } = abrir();
      await screen.findByRole('heading', { name: 'Itens' });
      expect(screen.queryByRole('heading', { name: 'Cobrança' })).toBeNull();
      unmount();
    }
  });
});
