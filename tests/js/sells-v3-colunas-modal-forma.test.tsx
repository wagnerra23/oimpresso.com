/**
 * Venda V3 — a janela de colunas tem a forma da âncora (`ColunasModal` de venda-v3.jsx).
 *
 * @covers-us UC-V367
 *
 * À esquerda as colunas que estão no grid, na ordem, com Subir · Descer · Tirar; à direita as
 * disponíveis, com "usar". A escolha vale na hora (cada botão chama `onAtivasChange`); o rodapé
 * tem "Restaurar padrão" e "Fechar". Coluna fixa não sai do lugar nem cede o lugar.
 */
import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';

import ColunasModal from '@/Pages/Sells/_components/v3/ColunasModal';
import { colunasPadraoDoGrid } from '@/Pages/Sells/_components/v3/colunas-dominio';

const PADRAO = ['produto', 'qtd', 'preco', 'desc', 'acr', 'total'];

function montar(ativas = PADRAO) {
  const onAtivasChange = vi.fn();
  const onFechar = vi.fn();
  render(<ColunasModal aberto ativas={ativas} onAtivasChange={onAtivasChange} onFechar={onFechar} />);
  return { onAtivasChange, onFechar };
}

describe('UC-V367 · a janela de colunas tem a forma da âncora', () => {
  it('título, as duas listas e o rodapé com "Restaurar padrão" e "Fechar"', () => {
    montar();
    expect(screen.getByText('Colunas do grid de itens')).toBeTruthy();
    expect(screen.getByText('No grid — de cima para baixo é a ordem das colunas')).toBeTruthy();
    expect(screen.getByText('Disponíveis')).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Restaurar padrão' })).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Fechar' })).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Aplicar' })).toBeNull();
  });

  it('subir e descer trocam a coluna de lugar com a vizinha', () => {
    const { onAtivasChange } = montar();
    fireEvent.click(screen.getByRole('button', { name: 'Descer Desc. %' }));
    expect(onAtivasChange).toHaveBeenLastCalledWith(['produto', 'qtd', 'preco', 'acr', 'desc', 'total']);
    fireEvent.click(screen.getByRole('button', { name: 'Subir Acrésc. %' }));
    expect(onAtivasChange).toHaveBeenLastCalledWith(['produto', 'qtd', 'preco', 'acr', 'desc', 'total']);
  });

  it('coluna fixa não tem "Tirar" e não troca de lugar com a vizinha', () => {
    montar();
    expect(screen.queryByRole('button', { name: 'Tirar Quant. do grid' })).toBeNull();
    expect((screen.getByRole('button', { name: 'Descer Quant.' }) as HTMLButtonElement).disabled).toBe(true);
    // Controle: a coluna livre ao lado da fixa sobe? Não — a vizinha de cima (R$ valor) é fixa.
    expect((screen.getByRole('button', { name: 'Subir Desc. %' }) as HTMLButtonElement).disabled).toBe(true);
    expect((screen.getByRole('button', { name: 'Descer Desc. %' }) as HTMLButtonElement).disabled).toBe(false);
  });

  it('"Tirar" tira a coluna livre e "usar" põe a disponível no fim', () => {
    const { onAtivasChange } = montar();
    fireEvent.click(screen.getByRole('button', { name: 'Tirar Desc. % do grid' }));
    expect(onAtivasChange).toHaveBeenLastCalledWith(['produto', 'qtd', 'preco', 'acr', 'total']);
    fireEvent.click(screen.getByRole('button', { name: 'Colocar Cód. produto no grid' }));
    expect(onAtivasChange).toHaveBeenLastCalledWith([...PADRAO, 'sku']);
  });

  it('"Restaurar padrão" volta ao padrão do grid e "Fechar" só fecha', () => {
    const { onAtivasChange, onFechar } = montar(['produto', 'qtd', 'preco', 'total', 'sku']);
    fireEvent.click(screen.getByRole('button', { name: 'Restaurar padrão' }));
    expect(onAtivasChange).toHaveBeenLastCalledWith(colunasPadraoDoGrid());
    const chamadas = onAtivasChange.mock.calls.length;
    fireEvent.click(screen.getByRole('button', { name: 'Fechar' }));
    expect(onFechar).toHaveBeenCalledTimes(1);
    expect(onAtivasChange.mock.calls.length).toBe(chamadas);
  });
});
