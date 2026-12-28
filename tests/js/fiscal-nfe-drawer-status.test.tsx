/**
 * Gaveta da NF-e: selo de status e linha do motivo na forma do `FxNotaDrawer` do protótipo
 * (`prototipo-ui/cowork/Wagner/fiscal-page.jsx`). Divergências medidas em produção em 2026-12-15.
 *
 * @covers-us UC-FNFE-03
 * @covers-us UC-FNFE-96
 *
 * - O selo é um texto só, situação primeiro e código depois ("… · cstat 100"). O texto é o oficial
 *   da SEFAZ (UC-FNFE-03), não o apelido do protótipo.
 * - A caixa vermelha do motivo só aparece em nota recusada. Na autorizada o `motivo` é o
 *   "Autorizado o uso da NF-e" da SEFAZ, e saía em vermelho como se fosse erro.
 */
import { readFileSync } from 'node:fs';
import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  // O FxShell lê o menu (`shell.menu`) para decidir a aba do DAS; sem menu, ela não aparece.
  usePage: () => ({ props: {} }),
  Link: ({ children }: { children: React.ReactNode }) => <a href="#">{children}</a>,
  router: { visit: vi.fn(), get: vi.fn(), post: vi.fn() },
}));

import NotaDrawer from '@/Pages/Fiscal/_components/NotaDrawer';
import InutilizacaoModal from '@/Pages/Fiscal/_components/InutilizacaoModal';
import { motivoAlemDoSelo } from '@/Pages/Fiscal/_lib/fiscal-helpers';

const base = {
  id: 42, num: 7, serie: 1, modelo: 55, key: null, status: 'autorizada', cstat: 100,
  motivo: 'Autorizado o uso da NF-e', value: 100,
  emittedAtIso: new Date(Date.now() - 36e5).toISOString(), when: null, transactionId: 9,
  dest: 'CLIENTE', cnpj: null, cpf: null, uf: 'SC', items: 1, cancelavel: true,
};

const codes = {
  100: { tone: 'ok', label: 'Autorizado o uso da NF-e', hint: '' },
  778: { tone: 'bad', label: 'Informado NCM inexistente', hint: '' },
};

const abrir = (over: Partial<typeof base>) =>
  render(<NotaDrawer nota={{ ...base, ...over }} sefazCodes={codes as never} onClose={() => {}} />);

const selo = () => document.querySelector('.fx-drawer-status-row .fx-sefaz')?.textContent;
const caixaMotivo = () => document.querySelector('.fx-drawer-rej');

describe('UC-FNFE-03 · gaveta da NF-e na forma do protótipo', () => {
  it('selo: texto oficial primeiro, código depois', () => {
    abrir({});
    expect(selo()).toBe('Autorizado o uso da NF-e · cstat 100');
  });

  it('nota autorizada com motivo não mostra a caixa vermelha', () => {
    abrir({});
    expect(caixaMotivo()).toBeNull();
  });

  it('nota rejeitada mostra o motivo na caixa vermelha', () => {
    abrir({ status: 'rejeitada', cstat: 778, motivo: 'Rejeicao: Informado NCM inexistente [nItem:1]' });
    expect(caixaMotivo()?.textContent).toBe('↳ Rejeicao: Informado NCM inexistente [nItem:1]');
    expect(selo()).toBe('Informado NCM inexistente · cstat 778');
  });
});

describe('UC-FNFE-96 · a gaveta não repete o selo nem mostra botão morto', () => {
  it('motivo igual ao selo não vira uma segunda frase; motivo com o item continua', () => {
    expect(motivoAlemDoSelo('NFC-e com formato de DANFE inválido', 'Rejeicao: NFC-e com formato de DANFE invalido')).toBeNull();
    expect(motivoAlemDoSelo('Informado NCM inexistente', 'Rejeicao: Informado NCM inexistente [nItem:1]')).toContain('[nItem:1]');
    expect(motivoAlemDoSelo('Rejeitada', null)).toBeNull();
    abrir({ status: 'rejeitada', cstat: 778, motivo: 'Rejeicao: Informado NCM inexistente' });
    expect(selo()).toBe('Informado NCM inexistente · cstat 778');
    expect(caixaMotivo()).toBeNull();
  });

  it('nota autorizada: Baixar XML pede o arquivo desta nota e Baixar DANFE abre o PDF dela', async () => {
    const pedido = vi.fn(() => Promise.resolve(new Response(JSON.stringify({ message: 'Sem permissão para baixar.' }), { status: 403, headers: { 'Content-Type': 'application/json' } })));
    vi.stubGlobal('fetch', pedido);
    abrir({});
    fireEvent.click(screen.getByRole('button', { name: 'Baixar XML' }));
    expect((await screen.findByText('Sem permissão para baixar.')).getAttribute('role')).toBe('status');
    const [url, init] = pedido.mock.calls.find(([u]) => String(u).includes('/lote/xml')) as unknown as [string, RequestInit];
    expect(url).toBe('/nfe-brasil/emissoes/lote/xml');
    expect(JSON.parse(String(init.body))).toEqual({ ids: [42] });
    expect(screen.getByRole('link', { name: 'Baixar DANFE' }).getAttribute('href')).toBe('/nfe-brasil/emissoes/42/danfe-pdf');
    vi.unstubAllGlobals();
  });

  it('nota sem autorização: nenhum botão de download desligado, e o motivo está escrito', () => {
    abrir({ status: 'rejeitada', cstat: 778, motivo: null as never });
    expect(screen.queryByText('Baixar XML')).toBeNull();
    expect(screen.queryByText('Baixar DANFE')).toBeNull();
    expect(screen.getByText('XML e DANFE: só em nota autorizada.')).toBeTruthy();
  });

  it('as janelas da nota usam o fundo do tema, não branco fixo', () => {
    abrir({});
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar nota' }));
    render(<InutilizacaoModal open onClose={() => {}} />);
    for (const nome of ['Confirmar cancelamento', 'Inutilizar faixa numérica']) {
      expect(screen.getByRole('dialog', { name: nome }).getAttribute('style')).toContain('var(--surface)');
    }
  });

  it('o topo da gaveta rolada usa o fundo do tema: branco fixo apagava o título no escuro', () => {
    const css = readFileSync('resources/css/fiscal-cockpit.css', 'utf8');
    const fundos = [...css.matchAll(/\.fx-drawer-h\s*\{([^}]*)\}/g)].map(([, regra]) => regra.match(/background:\s*([^;]+);/)?.[1]);
    expect(fundos).toHaveLength(2); // parada e rolada (.is-scrolled)
    for (const fundo of fundos) expect(fundo).toContain('var(--fx-');
  });
});
