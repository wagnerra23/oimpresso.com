// Ações da linha em /compras (UC-CMP-20 e UC-CMP-21): três botões de ícone à vista e o resto no menu "⋮".
// Defende: 1. o menu oferecia Editar e Excluir a quem não tem a permissão (o Index não repassava o que o back manda);
//          2. o menu abria dentro da caixa da tabela, que corta o que passa da borda: nas últimas linhas ele sumia;
//          3. excluir sem confirmar.
// O que NÃO prova: que a rota recusa quem não pode (isso é do back) nem o contraste na tela.
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';

const { router } = vi.hoisted(() => ({ router: { visit: vi.fn(), delete: vi.fn(), reload: vi.fn() } }));
vi.mock('@inertiajs/react', () => ({ router }));

import AcoesDropdown from '@/Pages/Compras/components/AcoesDropdown';

beforeAll(() => {
  Element.prototype.hasPointerCapture = vi.fn(() => false) as never;
  Element.prototype.scrollIntoView = vi.fn() as never;
  vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
});

afterEach(() => {
  cleanup();
  vi.clearAllMocks();
});

const TUDO = { canEdit: true, canDelete: true };
const NADA = { canEdit: false, canDelete: false };

function montar(props: Partial<Parameters<typeof AcoesDropdown>[0]> = {}) {
  const onOpenDrawer = vi.fn();
  render(
    <div className="cockpit">
      <div data-testid="tabela">
        <AcoesDropdown compraId={98} visibility={TUDO} onOpenDrawer={onOpenDrawer} {...props} />
      </div>
    </div>,
  );
  return onOpenDrawer;
}

const abrirMenu = () => {
  fireEvent.keyDown(screen.getByRole('button', { name: 'Mais ações — compra #98' }), { key: 'Enter' });
  return screen.getByRole('menu');
};
const itens = () => within(abrirMenu()).getAllByRole('menuitem').map((i) => i.textContent);

describe('Compras · ações da linha', () => {
  it('UC-CMP-20 · Ver, Imprimir e Imprimir etiquetas ficam à vista', () => {
    const abrirGaveta = montar();
    const abrirAba = vi.spyOn(window, 'open').mockReturnValue(null);

    fireEvent.click(screen.getByRole('button', { name: 'Ver — compra #98' }));
    fireEvent.click(screen.getByRole('button', { name: 'Imprimir — compra #98' }));
    fireEvent.click(screen.getByRole('button', { name: 'Imprimir etiquetas — compra #98' }));

    expect(abrirGaveta).toHaveBeenCalledWith(98, 'resumo');
    expect(abrirAba.mock.calls.map((c) => c[0])).toEqual(['/purchases/print/98', '/labels/show?purchase_id=98']);
  });

  it('UC-CMP-20 · o menu traz as demais ações, com Excluir por último', () => {
    montar({ podeDevolver: true });
    expect(itens()).toEqual([
      'Editar',
      'Atualizar status',
      'Elementos pendentes de notificação',
      'Ver pagamentos',
      'Devolver ao fornecedor',
      'Excluir',
    ]);
  });

  it('UC-CMP-20 · sem permissão, o menu não oferece editar nem excluir, e não sobra traço solto', () => {
    montar({ visibility: NADA });
    expect(itens()).toEqual(['Ver pagamentos']);
    expect(screen.queryByRole('separator')).toBeNull();
  });

  const MOTIVO = 'Não dá mais para editar: passou do prazo de 150 dias.';

  it('UC-CMP-21 · compra que não pode ser editada: as três ações de edição apagadas, com o motivo escrito', () => {
    montar({ edicaoBloqueada: MOTIVO, podeDevolver: true });
    const menu = within(abrirMenu());
    const apagadas = menu.getAllByRole('menuitem').filter((i) => i.getAttribute('aria-disabled') === 'true');

    expect(apagadas.map((i) => i.textContent)).toEqual(['Editar', 'Atualizar status', 'Elementos pendentes de notificação']);
    expect(menu.getByText(MOTIVO)).toBeTruthy();
    fireEvent.click(menu.getByRole('menuitem', { name: 'Editar' }));
    expect(router.visit).not.toHaveBeenCalled();
  });

  it('UC-CMP-21 · compra que pode ser editada: nada apagado, e Editar abre a edição', () => {
    montar({ edicaoBloqueada: null });
    const menu = within(abrirMenu());
    expect(menu.getAllByRole('menuitem').some((i) => i.hasAttribute('data-disabled'))).toBe(false);
    fireEvent.click(menu.getByRole('menuitem', { name: 'Editar' }));
    expect(router.visit).toHaveBeenCalledWith('/purchases/98/edit');
  });

  it('UC-CMP-21 · quem não edita não vê o motivo', () => {
    montar({ visibility: NADA, edicaoBloqueada: MOTIVO });
    expect(within(abrirMenu()).queryByText(MOTIVO)).toBeNull();
  });

  it('UC-CMP-20 · o menu abre fora da caixa da tabela, que cortaria as últimas linhas', () => {
    montar();
    const menu = abrirMenu();
    expect(screen.getByTestId('tabela').contains(menu)).toBe(false);
    expect(document.querySelector('.cockpit')?.contains(menu)).toBe(true);
  });

  it('UC-CMP-20 · Excluir só apaga depois da confirmação, e uma vez', () => {
    montar();
    const pedirExclusao = () => {
      fireEvent.click(within(abrirMenu()).getByRole('menuitem', { name: 'Excluir' }));
      return within(screen.getByRole('alertdialog'));
    };

    fireEvent.click(pedirExclusao().getByRole('button', { name: 'Cancelar' }));
    expect(router.delete).not.toHaveBeenCalled();

    fireEvent.click(pedirExclusao().getByRole('button', { name: 'Excluir' }));
    expect(screen.queryByRole('alertdialog')).toBeNull();
    expect(router.delete).toHaveBeenCalledTimes(1);
    expect(router.delete.mock.calls[0][0]).toBe('/purchases/98');
  });
});
