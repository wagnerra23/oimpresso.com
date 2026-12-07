// UC-SIDX-10 (resources/js/Pages/Sells/Index.casos.md) — a busca acha a venda que a visão salva
// esconde e a tela avisa, com a saída "Mostrar em Todas".
//
// Achado do teste de usabilidade por tarefa (Playwright, 1280px, 2026-12-06): a lista abre na
// visão "Hoje" para quem nunca escolheu outra, e a visão filtra no navegador depois da busca do
// servidor — a venda antiga buscada pelo número não aparecia e a tarefa "reimprimir" travou.

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent } from '@testing-library/react';
import { AvisoBuscaForaDaVisao } from '@/Pages/Sells/_components/AvisoBuscaForaDaVisao';
import { contarForaDaVisao } from '@/Pages/Sells/_components/buscaForaDaVisao';

afterEach(cleanup);

const hoje = '2026-12-06';
const linhas = [
  { id: 1, transaction_date: `${hoje} 09:00:00`, source: 'balcao' },
  { id: 2, transaction_date: '2026-11-20 10:00:00', source: 'balcao' },
  { id: 3, transaction_date: '2026-11-18 10:00:00', source: 'oficina' },
];
const visaoHoje = (l: { transaction_date: string }) => l.transaction_date.slice(0, 10) === hoje;

describe('Sells/Index · busca × visão salva', () => {
  it('UC-SIDX-10 · com busca ativa, conta as vendas que a visão "Hoje" esconde', () => {
    expect(contarForaDaVisao(linhas, visaoHoje, { buscando: true, visaoId: 'hoje', origem: '' })).toBe(2);
    // respeita o filtro de origem escolhido
    expect(contarForaDaVisao(linhas, visaoHoje, { buscando: true, visaoId: 'hoje', origem: 'oficina' })).toBe(1);
  });

  it('UC-SIDX-10 · sem busca, ou já em "Todas", não avisa', () => {
    expect(contarForaDaVisao(linhas, visaoHoje, { buscando: false, visaoId: 'hoje', origem: '' })).toBe(0);
    expect(contarForaDaVisao(linhas, () => true, { buscando: true, visaoId: 'todas', origem: '' })).toBe(0);
  });

  it('UC-SIDX-10 · o aviso diz quantas ficaram de fora e "Mostrar em Todas" troca a visão', () => {
    const mostrar = vi.fn();
    render(<AvisoBuscaForaDaVisao quantidade={2} rotuloVisao="Hoje" onMostrarTodas={mostrar} />);
    const aviso = screen.getByTestId('aviso-busca-fora-da-visao');
    expect(aviso.textContent).toContain('2 vendas encontradas estão fora da visão Hoje');
    fireEvent.click(screen.getByRole('button', { name: 'Mostrar em Todas' }));
    expect(mostrar).toHaveBeenCalledTimes(1);
  });

  it('UC-SIDX-10 · a tela de vendas liga o aviso antes da tabela', async () => {
    const { readFileSync } = await import('node:fs');
    const src = readFileSync('resources/js/Pages/Sells/Index.tsx', 'utf8');
    const aviso = src.indexOf('<AvisoBuscaForaDaVisao');
    expect(aviso).toBeGreaterThan(-1);
    expect(aviso).toBeLessThan(src.indexOf('<SellsTabelaUnificada'));
    expect(src).toContain("onMostrarTodas={() => setSavedViewId('todas')}");
  });
});
