// @covers-us US-COMVIS-082
// @covers-us US-COMVIS-083
// @covers-us US-COMVIS-084
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const router = vi.hoisted(() => ({ reload: vi.fn(), visit: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router, Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a> }));

import { AcoesDoOrcamento } from '@/Pages/ComunicacaoVisual/_components/AcoesDoOrcamento';
import { EsperaDoCliente, MaterialDoEstoque, VendaNaoNasceu, ParaProduzir } from '@/Pages/ComunicacaoVisual/_components/DiaADiaDaOs';
import { FuncoesDaGraficaCard } from '@/Pages/ComunicacaoVisual/_components/FuncoesDaGraficaCard';
import type { Mudancas } from '@/Pages/ComunicacaoVisual/_components/MudancasDaOs';
import { SaldoDaOs } from '@/Pages/ComunicacaoVisual/_components/NaOrdem';

const responde = (corpo: unknown, status = 200) => vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify(corpo), { status, headers: { 'Content-Type': 'application/json' } })));
const chamadas = () => (fetch as unknown as { mock: { calls: [string, RequestInit][] } }).mock.calls;
const m = (x: Partial<Mudancas>): Mudancas => ({ ligado: {}, historico: [], versao_aberta: null, terceiros: [], fornecedores: [], saldo: [], entregas: [], prateleira: null, pendencias: [], ...x });
const enviar = vi.fn(async () => ({}));
const base = { osId: 5, podeMudar: true, ocupado: false, agir: (f: () => Promise<unknown>) => void f(), enviar };

afterEach(() => { cleanup(); vi.unstubAllGlobals(); enviar.mockClear(); router.reload.mockClear(); });

describe('para começar a produzir', () => {
  const falta = { arte: null, sinal: { pct: 40, exigido: '360.00', pago: '100.00' }, falta: ['arte', 'sinal'] };

  it('UC-CVLIB-01 mostra o que falta, registra quem aprovou e não oferece voltar enquanto falta', () => {
    const parada = m({ liberacao: falta, parada: { desde: '2026-10-20', dias: 3, motivo: 'Arte do cliente', passou_do_limite: false }, motivos_de_parada: { arte: 'Arte do cliente' } });
    render(<><ParaProduzir {...base} etapa="arte" m={parada} /><EsperaDoCliente {...base} m={parada} /></>);
    expect(screen.getByText('Falta o cliente aprovar')).toBeTruthy();
    expect(screen.getByText(/100,00 de R\$\s360,00/)).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Voltar a produzir' })).toBeNull();
    expect(screen.getByRole('button', { name: 'Registrar aprovação' }).hasAttribute('disabled')).toBe(true);
    fireEvent.change(screen.getByLabelText('Quem do cliente aprovou a arte'), { target: { value: 'Cliente T' } });
    fireEvent.click(screen.getByRole('button', { name: 'Registrar aprovação' }));
    expect(enviar).toHaveBeenCalledWith('/comunicacao-visual/api/os/5/arte-aprovada', { quem: 'Cliente T' });
  });

  it('UC-CVLIB-06 a arte mudou com a OS em produção: a ficha pede a nova aprovação; a que nunca foi aprovada segue sem cobrança', () => {
    const sem = { arte: null, sinal: null, falta: ['arte'] };
    const { container } = render(<ParaProduzir {...base} etapa="producao" m={m({ liberacao: { ...sem, de_novo: true } })} />);
    expect(container.textContent).toContain('A arte mudou: aprovar de novo');
    fireEvent.change(screen.getByLabelText('Quem do cliente aprovou a arte'), { target: { value: 'Cliente T' } });
    fireEvent.click(screen.getByRole('button', { name: 'Registrar aprovação' }));
    expect(enviar).toHaveBeenCalledWith('/comunicacao-visual/api/os/5/arte-aprovada', { quem: 'Cliente T' });
    cleanup();
    expect(render(<ParaProduzir {...base} etapa="producao" m={m({ liberacao: { ...sem, de_novo: false } })} />).container.textContent).toBe('');
  });

  it('UC-CVLIB-03 aprovada: diz por quem, deixa pedir de novo, e desligada não aparece', () => {
    render(<ParaProduzir {...base} etapa="arte" m={m({ liberacao: { arte: { em: '2026-10-20', por: 'Cliente T' }, sinal: { pct: 40, exigido: null, pago: null }, falta: [] } })} />);
    expect(screen.getByText('por Cliente T em 20/10/2026')).toBeTruthy();
    expect(screen.getByText('Pago')).toBeTruthy(); // quem não vê preço sabe que pagou, sem o valor
    expect(screen.queryByText(/R\$/)).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Pedir nova aprovação' }));
    expect(enviar).toHaveBeenCalledWith('/comunicacao-visual/api/os/5/arte-aprovada', {}, 'DELETE');
    cleanup();
    const { container } = render(<><ParaProduzir {...base} etapa="arte" m={m({ liberacao: null })} /><MaterialDoEstoque m={m({ consumo: null })} /></>);
    expect(container.textContent).toBe('');
  });
});

it('UC-CVBXA-02 a ficha diz o que saiu, o que saiu sem compra e o que está fora do estoque', () => {
  render(<MaterialDoEstoque m={m({ consumo: { saiu: [{ material: 'Lona', m2: 8, sem_compra: 5, custo: 30 }, { material: 'Vinil', m2: 2, sem_compra: 0, custo: null }], sem_estoque: ['Papel'] } })} />);
  expect(screen.getByText('5 m² sem compra lançada')).toBeTruthy();
  expect(screen.getAllByText(/R\$/)).toHaveLength(1);
  expect(screen.getByText(/Fora do estoque: Papel/)).toBeTruthy();
});

it('UC-CVBXA-11 antes da entrega a ficha diz quanto vai sair; entregue, não', () => {
  const consumo = { saiu: [], vai_sair: [{ material: 'Lona', m2: 5.954 }], sem_estoque: [] };
  const { container, rerender } = render(<MaterialDoEstoque m={m({ consumo })} />);
  expect(container.textContent).toContain('Vai sair na entrega: 5,954 m² de Lona');
  rerender(<MaterialDoEstoque m={m({ consumo: { ...consumo, vai_sair: [] } })} />);
  expect(container.textContent).toBe('');
});

it('UC-CVFEC-02 cancelada com pagamento a mais: a ficha manda devolver e não oferece receber', async () => {
  responde({ data: { total: '320.50', recebido: '450.00', saldo: '-129.50', a_mais: '0.00', devolver: '129.50', faturada: true, cancelada: true, recebimentos: [], formas: { cash: 'Dinheiro' } } });
  render(<SaldoDaOs osId={5} />);
  await waitFor(() => expect(screen.getByText(/Devolver R\$\s129,50/)).toBeTruthy());
  expect(screen.getByText(/OS cancelada. A cobrar/)).toBeTruthy();
  expect(screen.queryByRole('button', { name: 'Registrar pagamento' })).toBeNull();
  expect(screen.getByRole('button', { name: 'Registrar devolução' })).toBeTruthy(); // também depois da venda
});

it('UC-CVFEC-06 a ficha avisa que a venda não foi criada e deixa tentar; sem o aviso não aparece nada', () => {
  const { container, rerender } = render(<VendaNaoNasceu {...base} m={m({ venda_nao_nasceu: true })} />);
  expect(screen.getByText(/a venda dela não foi criada/)).toBeTruthy();
  fireEvent.click(screen.getByRole('button', { name: 'Criar a venda' }));
  expect(enviar).toHaveBeenCalledWith('/comunicacao-visual/api/os/5/venda', {});
  rerender(<VendaNaoNasceu {...base} m={m({ venda_nao_nasceu: false })} />);
  expect(container.textContent).toBe('');
});

it('UC-CVFEC-01 as parcelas combinadas vão com o pedido, e a função de venda avisa que só o administrador liga', async () => {
  responde({});
  render(<AcoesDoOrcamento id={9} numero="ORC-9" aberto funcoes={{ repetir: false, perder: null, combinado: true }} combinado={{ entregar_a: null, entregar_endereco: null, pedido_cliente: null, parcelas_dias: '30,60' }} />);
  fireEvent.click(screen.getByRole('button', { name: 'Entrega e pedido' }));
  const campo = screen.getByLabelText('Parcelas do saldo, em dias') as HTMLInputElement;
  expect(campo.value).toBe('30, 60');
  fireEvent.change(campo, { target: { value: '30, 60, 90' } });
  fireEvent.click(screen.getByRole('button', { name: 'Salvar' }));
  await waitFor(() => expect(chamadas()).toHaveLength(1));
  expect(JSON.parse(String(chamadas()[0]![1].body)).parcelas_dias).toBe('30, 60, 90');
  cleanup();

  responde({ sinal_pct: 40.5 });
  render(<FuncoesDaGraficaCard iniciais={[
    { recurso: 'faturar_os', nome: 'Venda da OS entregue', efeito: 'x', ligado: false, so_administrador: true, ajuste: null },
    { recurso: 'liberar_producao', nome: 'Só produzir com arte e sinal', efeito: 'y', ligado: true, ajuste: { campo: 'sinal_pct', rotulo: 'Sinal para produzir', valor: null } }]} />);
  expect(screen.getAllByText('Só o administrador liga')).toHaveLength(1);
  fireEvent.change(screen.getByLabelText('Sinal para produzir'), { target: { value: '40,5' } });
  fireEvent.click(screen.getByRole('button', { name: 'Salvar' }));
  await waitFor(() => expect(screen.getByRole('button', { name: 'Salvo' })).toBeTruthy());
  expect(chamadas()[0]![0]).toBe('/comunicacao-visual/api/recursos/liberar_producao/ajustes');
  expect(JSON.parse(String(chamadas()[0]![1].body))).toEqual({ sinal_pct: '40.5' });

  // Digitado com ponto continua o mesmo número: antes o ponto sumia e 40.5 virava 405.
  fireEvent.change(screen.getByLabelText('Sinal para produzir'), { target: { value: '40.5' } });
  fireEvent.click(screen.getByRole('button', { name: /Salv/ }));
  await waitFor(() => expect(chamadas()).toHaveLength(2));
  expect(JSON.parse(String(chamadas()[1]![1].body))).toEqual({ sinal_pct: '40.5' });
});
