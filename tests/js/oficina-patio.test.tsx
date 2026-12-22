// Pátio da Oficina (Board.casos.md UC-02, UC-04, UC-12). Datas e valores fictícios.
import { fireEvent, render, screen } from '@testing-library/react';
import { DndContext } from '@dnd-kit/core';
import { describe, expect, it, vi } from 'vitest';
import ServiceOrderKanbanCard, { type ServiceOrderCardData } from '@/Pages/OficinaAuto/ServiceOrders/_components/board/ServiceOrderKanbanCard';
import { ATENCAO, avisoDoCartao, boxesEmUso, ordenarPorUrgencia, prazoDoCartao } from '@/Pages/OficinaAuto/ServiceOrders/_components/board/patio';
import { moveDoBotao, movePara } from '@/Pages/OficinaAuto/ServiceOrders/_components/board/etapas';

const os = (x: Partial<ServiceOrderCardData> = {}): ServiceOrderCardData => ({
  id: 101, number: 'OS #101', in_pipeline: true, plate: 'TST1A23', vehicle_type: 'caminhao', veiculo: 'Volvo FMX 460',
  cliente_nome: 'Cliente Teste', thumb_url: null, dvi_done: 0, dvi_total: 0, dvi_critico: 0, valor: 0, box: null,
  mechanic_id: null, mechanic_name: null, mechanic_initials: null, km: null, progress: null, entered_at: null,
  completed_at: null, expected_completion: null, is_overdue: false, last_activity: null, notes: null,
  conferencia: null, aprovacao: null, cobranca: null, urls: { show: '#', edit: '#' }, ...x,
});

const cartao = (card: ServiceOrderCardData, acao = vi.fn(), abrir = vi.fn()) => {
  render(
    <DndContext>
      <ServiceOrderKanbanCard card={card} stageKey="em_diagnostico" primaryActionLabel="Enviar orçamento" onPrimaryAction={acao} onClick={abrir} />
    </DndContext>,
  );
  return { acao, abrir };
};

describe('Pátio · prazo e aviso', () => {
  const agora = new Date(2026, 11, 22, 10, 0);

  it('fala em dias, hoje e amanhã', () => {
    const em = (d: number, h: number, is_overdue = false) =>
      prazoDoCartao(os({ expected_completion: new Date(2026, 11, d, h, 0).toISOString(), is_overdue }), agora);
    expect(em(20, 18, true)).toEqual({ txt: 'Atrasada 2 dias', tom: 'neg' });
    expect(em(21, 18, true).txt).toBe('Atrasada 1 dia');
    expect(em(22, 9, true).txt).toBe('Atrasada desde 09:00');
    expect(em(22, 17)).toEqual({ txt: 'Hoje 17:00', tom: 'warn' });
    expect(em(23, 8).txt).toBe('Amanhã 08:00');
    expect(em(30, 8).txt).toBe('30/12');
    expect(prazoDoCartao(os(), agora).txt).toBe('Sem prazo');
  });

  it('diz o que segura a OS, e não inventa pagamento quando o Financeiro não informa', () => {
    expect(avisoDoCartao(os({ in_pipeline: false }))?.txt).toBe('Ainda não entrou no fluxo');
    expect(avisoDoCartao(os({ aprovacao: 'pending' }))?.txt).toBe('Esperando o cliente');
    expect(avisoDoCartao(os({ aprovacao: 'none' }))?.txt).toBe('Link ainda não enviado');
    expect(avisoDoCartao(os({ cobranca: { situacao: 'paga', aberto: 0 } }))?.txt).toBe('Pago');
    expect(avisoDoCartao(os({ cobranca: { situacao: 'restrita', aberto: null } }))).toBeNull();
    expect(avisoDoCartao(os({ dvi_critico: 2 }))?.txt).toBe('2 itens críticos na vistoria');
  });

  it('UC-02 · a faixa conta pelo mesmo teste que filtra', () => {
    const cards = [os({ is_overdue: true }), os({ aprovacao: 'pending' }), os({ aprovacao: 'none' }), os({ cobranca: { situacao: 'aberta', aberto: 10 } })];
    expect(ATENCAO.map((a) => cards.filter(a.testa).length)).toEqual([1, 1, 1]);
  });
});

describe('Pátio · etapas', () => {
  it('não oferece volta nem salto, e o arraste nunca encontra coluna de entregue', () => {
    expect(movePara('recepcao', 'em_diagnostico')?.actionKey).toBe('iniciar_diagnostico');
    expect(movePara('em_diagnostico', 'recepcao')).toBeUndefined();
    expect(movePara('recepcao', 'pronto_retirada')).toBeUndefined();
  });

  it('a ocupação conta boxes, não OS', () => {
    const cards = [os({ box: 'Box 1' }), os({ box: 'Box 1' }), os({ box: 'Box 3' }), os({ box: 'Antigo' }), os()];
    expect(boxesEmUso(cards, ['Box 1', 'Box 2', 'Box 3'])).toBe(2);
  });

  it('com duas saídas, o botão não escolhe pela pessoa', () => {
    expect(moveDoBotao('aguardando_aprovacao')).toBeNull();
    expect(moveDoBotao('pronto_retirada')?.actionKey).toBe('entregar');
  });

  it('a fila começa pelas atrasadas e deixa sem prazo no fim', () => {
    const d = (n: number) => new Date(2026, 11, n).toISOString();
    const fila = ordenarPorUrgencia([
      os({ id: 1 }), os({ id: 2, expected_completion: d(25) }), os({ id: 3, expected_completion: d(20), is_overdue: true }), os({ id: 4, expected_completion: d(23) }), os({ id: 5 }),
    ]);
    expect(fila.map((c) => c.id)).toEqual([3, 4, 2, 1, 5]);
  });
});

describe('Pátio · cartão', () => {
  it('UC-12 · com pendência o botão fica discreto e o progresso diz o que falta', () => {
    cartao(os({ conferencia: { feitos: 1, total: 2, falta: ['Orçamento com item'] } }));
    expect(screen.queryByRole('img', { name: 'Falta: Orçamento com item' })).not.toBeNull();
    expect(screen.getByRole('button', { name: 'Enviar orçamento' }).getAttribute('data-variant')).toBe('ghost');
  });

  it('UC-12 · conferência completa destaca o botão, e o clique nele não abre a OS', () => {
    const { acao, abrir } = cartao(os({ conferencia: { feitos: 2, total: 2, falta: [] } }));
    const botao = screen.getByRole('button', { name: 'Enviar orçamento' });
    expect(botao.getAttribute('data-variant')).toBe('default');
    fireEvent.click(botao);
    fireEvent.keyDown(botao, { key: 'Enter' });
    expect(acao).toHaveBeenCalledTimes(1);
    expect(abrir).not.toHaveBeenCalled();
  });

  it('sem o sim do cliente o botão não se destaca, mesmo com a conferência completa', () => {
    const conferencia = { feitos: 1, total: 1, falta: [] };
    cartao(os({ aprovacao: 'pending', conferencia }));
    expect(screen.getByRole('button', { name: 'Enviar orçamento' }).getAttribute('data-variant')).toBe('ghost');
  });

  it('Enter no cartão abre a OS', () => {
    const { abrir } = cartao(os());
    fireEvent.keyDown(screen.getByTestId('so-card-101'), { key: 'Enter' });
    expect(abrir).toHaveBeenCalledTimes(1);
  });

  it('OS fora do fluxo não oferece avanço', () => {
    cartao(os({ in_pipeline: false }));
    expect(screen.queryByRole('button', { name: 'Enviar orçamento' })).toBeNull();
  });
});
