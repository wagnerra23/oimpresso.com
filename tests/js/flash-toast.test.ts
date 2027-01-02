// @covers-us US-JURIDICO-030
/** Mensagem do servidor na tela: o que pede atenção não sai em verde, e a mesma resposta, dada de novo, aparece de novo. */
import { beforeEach, describe, expect, it, vi } from 'vitest';

const toast = vi.hoisted(() => ({ error: vi.fn(), success: vi.fn(), info: vi.fn(), warning: vi.fn() }));
vi.mock('sonner', () => ({ toast }));

import { showFlashToast, type FlashBag } from '../../resources/js/Lib/flashToast';

const mostrar = (flash: FlashBag) => showFlashToast({ url: '/x', props: { flash } });
beforeEach(() => Object.values(toast).forEach((f) => f.mockReset()));

describe('showFlashToast', () => {
  it('aviso sai como atenção, nunca como certo', () => {
    mostrar({ success: null, warning: 'Possível conflito', id: 'a' });
    expect(toast.warning).toHaveBeenCalledTimes(1);
    expect(toast.success).not.toHaveBeenCalled();
  });

  it('a mensagem de certo e o aviso aparecem juntos', () => {
    mostrar({ success: 'Gerada para 4', warning: '1 ficou de fora' });
    expect(toast.success).toHaveBeenCalledWith('Gerada para 4', { id: 'Gerada para 4' });
    expect(toast.warning.mock.calls[0]?.[0]).toBe('1 ficou de fora');
  });

  it('recarregar a página não repete; gravar de novo repete', () => {
    mostrar({ warning: 'Igual', id: '1' });
    mostrar({ warning: 'Igual', id: '1' });
    expect(toast.warning).toHaveBeenCalledTimes(1);
    mostrar({ warning: 'Igual', id: '2' });
    expect(toast.warning).toHaveBeenCalledTimes(2);
  });

  it('mesma mensagem, endereço novo: filtrar a lista não traz o aviso de volta', () => {
    const lista = (url: string, id: string) => showFlashToast({ url, props: { flash: { success: 'Baixa registrada', id } } });
    lista('/financeiro/unificado', 'gravou-1');
    lista('/financeiro/unificado?status=aberto', 'gravou-1');
    lista('/financeiro/unificado?status=aberto&page=2', 'gravou-1');
    expect(toast.success).toHaveBeenCalledTimes(1);
    lista('/financeiro/unificado?status=aberto&page=2', 'gravou-2'); // outra baixa, com o mesmo texto
    expect(toast.success).toHaveBeenCalledTimes(2);
  });

  it('o certo leva o próprio texto como id, para a tela que também avisa não mostrar duas vezes', () => {
    mostrar({ success: 'Pedido salvo' });
    expect(toast.success).toHaveBeenCalledWith('Pedido salvo', { id: 'Pedido salvo' });
  });

  it('informação aparece como informação', () => {
    mostrar({ info: 'Nada mudou' });
    expect(toast.info).toHaveBeenCalledWith('Nada mudou');
    expect(toast.success).not.toHaveBeenCalled();
  });

  it('a marca <br> das telas antigas não aparece escrita', () => {
    mostrar({ error: 'Limite de crédito do cliente excedido. <br>Limite de crédito: R$ 0,00', id: 'br' });
    expect(toast.error.mock.calls[0]?.[0]).toBe('Limite de crédito do cliente excedido. Limite de crédito: R$ 0,00');
  });

  it('erro continua sendo erro', () => {
    mostrar({ error: 'Não gravou' });
    expect(toast.error).toHaveBeenCalledTimes(1);
  });
});
