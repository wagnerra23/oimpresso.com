/**
 * O que a pessoa lê na nota recusada, e o botão que resolve, nas duas gavetas do Fiscal.
 *
 * @covers-us UC-FNFE-148
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: {} }),
  Link: ({ children }: { children: React.ReactNode }) => <a href="#">{children}</a>,
  router: { visit: vi.fn(), get: vi.fn(), post: vi.fn(), reload: vi.fn() },
}));

import NotaDrawerV2 from '@/Pages/Fiscal/_components/NotaDrawerV2';
import { sugestaoSefaz } from '@/Pages/Fiscal/_lib/jana-sugere';
import { sefazLabel } from '@/Pages/Fiscal/_lib/sefaz-codes';

import oficial from '../../vendor/nfephp-org/sped-nfe/storage/cstat.json';
import recusas from '../../resources/dados/recusas-da-nota.json';

const json = (corpo: unknown, status = 200) => new Response(JSON.stringify(corpo), { status, headers: { 'Content-Type': 'application/json' } });
const nota = (mudar: Record<string, unknown>) => ({
  id: 'nfe-42', num: '7', serie: 1, modelo: 55 as const, key: null, status: 100, rejMsg: null, dest: 'Cliente Fictício', cnpj: null, cpf: null, uf: 'SC',
  when: '30/12 10:00', emittedAtIso: '2026-12-30T10:00:00-03:00', prazoMinutos: 1440, value: 84.8, ...mudar,
});

afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('UC-FNFE-148 · a recusa diz o que fazer e traz o botão', () => {
  it('UC-FNFE-148 todo código da lista existe na tabela oficial, tem o que fazer e tem saída', () => {
    const oficiais = new Set((oficial as Array<{ cod: string }>).map((c) => c.cod));
    const codigos = Object.keys(recusas.sefaz).filter((c) => /^\d+$/.test(c));
    expect(codigos.length).toBeGreaterThan(60);
    expect(codigos.filter((c) => !oficiais.has(c))).toEqual([]);
    for (const c of codigos) {
      const s = sugestaoSefaz(Number(c), null, 65)!;
      expect(s.passos.length, c).toBeGreaterThan(0);
      // Sem botão só quando não há o que apertar: a nota já está na SEFAZ ou ainda está na fila dela.
      if (s.acoes.length === 0) expect(['204', '635'], c).toContain(c);
    }
  });

  it('UC-FNFE-148 a aba Notas fiscais mostra a mesma explicação da aba NF-e: 778 é NCM, com o link do produto', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => json({ itens: [{ nome: 'Banner', codigo: 'B1', qtd: 1, unidade: 'UN', valor: 84.8, produtoId: 501 }], itensOrigem: 'venda', eventos: [], auditoria: [], cliente: null })));
    render(<NotaDrawerV2 nota={nota({ status: 778, situacao: 'rejeitada', transactionId: 9, rejMsg: 'Rejeição: Informado NCM inexistente [nItem:1]' })} onClose={() => {}} />);
    expect(screen.getByText('O NCM de um produto não existe na tabela da Receita')).toBeTruthy();
    expect((await screen.findByRole('link', { name: /Abrir o produto Banner/ })).getAttribute('href')).toBe('/products/501/edit');
    expect(screen.queryByText(/XML não passou|schema PL_009/)).toBeNull();
    expect(sefazLabel(539)).toBe('Número duplicado');
  });

  it('UC-FNFE-148 certificado e dados da empresa levam à tela certa', () => {
    vi.stubGlobal('fetch', vi.fn(async () => json({ itens: [], itensOrigem: null, eventos: [], auditoria: [] })));
    render(<NotaDrawerV2 nota={nota({ status: 281, situacao: 'rejeitada', transactionId: 9 })} onClose={() => {}} />);
    expect(screen.getByRole('link', { name: 'Enviar o certificado' }).getAttribute('href')).toBe('/fiscal/config?tab=cert');
  });

  it('UC-FNFE-148 código fora da lista: mostra o motivo da SEFAZ e avisa a equipe com um toque', async () => {
    const f = vi.fn(async (url: string) => (url.includes('sinal') ? json({ ok: true, id: 5, msg: 'Recebido. É o chamado 5. A resposta aparece aqui.' }, 201) : json({ itens: [], itensOrigem: null, eventos: [], auditoria: [] })));
    vi.stubGlobal('fetch', f);
    render(<NotaDrawerV2 nota={nota({ status: 977, situacao: 'rejeitada', transactionId: 9, rejMsg: 'Rejeição: motivo novo' })} onClose={() => {}} />);
    fireEvent.click(screen.getByRole('button', { name: 'Avisar a equipe' }));
    expect(await screen.findByText(/É o chamado 5/)).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Ver meus chamados' }).getAttribute('href')).toBe('/voz-do-cliente/meus');
    const corpo = JSON.parse(String((f.mock.calls.find(([u]) => String(u).includes('sinal')) as unknown as [string, RequestInit])[1].body));
    expect(corpo.texto).toBe('A nota 7, série 1 foi recusada pela SEFAZ: 977 Rejeição: motivo novo');
  });

  it('UC-FNFE-148 nota autorizada não mostra quadro de recusa', () => {
    render(<NotaDrawerV2 nota={nota({ situacao: 'autorizada' })} onClose={() => {}} />);
    expect(screen.queryByText(/Jana sugere/)).toBeNull();
  });
});
