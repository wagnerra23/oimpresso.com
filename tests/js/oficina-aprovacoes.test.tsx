// Aba Aprovações da oficina (Aprovacoes.casos.md). Nomes, placas e valores fictícios.
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { ComponentProps, ReactNode } from 'react';

const { post, reload, ok, erro } = vi.hoisted(() => ({ post: vi.fn(), reload: vi.fn(), ok: vi.fn(), erro: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href }: { children: ReactNode; href: string }) => <a href={href}>{children}</a>,
  router: { reload, visit: vi.fn(), on: () => () => undefined },
  usePage: () => ({ url: '/oficina-auto/aprovacoes', props: {} }),
}));
vi.mock('@/Pages/OficinaAuto/_components/recursos/api', () => ({ pedir: post }));
vi.mock('sonner', () => ({ toast: { success: ok, error: erro, warning: vi.fn() } }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <div>{children}</div> }));
vi.mock('@/Components/shared/ModuleTabs', () => ({ default: () => null }));
vi.mock('@/Components/shared/DeferredComErro', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));
vi.mock('@/Pages/OficinaAuto/ProducaoOficina/_components/ServiceOrderRichSheet', () => ({
  default: ({ serviceOrderId, open }: { serviceOrderId: number | null; open: boolean }) => (open ? <div role="dialog">OS aberta {serviceOrderId}</div> : null),
}));

import Aprovacoes from '@/Pages/OficinaAuto/Aprovacoes';

type Lista = NonNullable<ComponentProps<typeof Aprovacoes>['aprovacoes']>;
type Os = Lista['esperando'][number];

const haDias = (n: number) => { const d = new Date(); d.setDate(d.getDate() - n); return d.toISOString(); };
const os = (x: Partial<Os> = {}): Os => ({
  id: 201, placa: 'TST1A23', veiculo: 'Volvo FMX 460', servico: 'Freio traseiro', cliente: 'Cliente Teste', etapa: 'aguardando_aprovacao',
  resposta: 'pending', pedido_em: haDias(0), enviado_em: haDias(0), link_vencido: false, sem_telefone: false, falta: [], total: 100, ...x,
});
const tela = (l: Partial<Lista> = {}, pode_agir = true) => render(<Aprovacoes pode_agir={pode_agir} aprovacoes={{ esperando: [], a_enviar: [], parado: 0, ...l }} />);
const linha = (id: number) => within(screen.getByTestId(`aprovacao-${id}`));
const servidorResponde = (r: Record<string, unknown>) => post.mockResolvedValue({ ok: true, msg: 'na fila', em_maos: null, ...r });

beforeEach(() => { vi.clearAllMocks(); servidorResponde({}); });
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('Aprovações', () => {
  it('UC-OAS-01 · cada linha diz a resposta do cliente e há quanto tempo ele espera', () => {
    tela({ esperando: [
      os({ id: 1 }), os({ id: 2, enviado_em: haDias(1) }), os({ id: 3, enviado_em: haDias(5) }),
      os({ id: 4, resposta: 'approved' }), os({ id: 5, resposta: 'declined' }), os({ id: 6, resposta: 'none', enviado_em: null }),
    ] });
    const textos = ['Enviado hoje', 'Esperando há 1 dia', 'Esperando há 5 dias', 'Aprovado', 'Recusado', 'Link ainda não enviado'];
    textos.forEach((t, i) => expect(linha(i + 1).getByText(t)).toBeTruthy());
  });

  it('UC-OAS-01 · pedido feito não é link enviado', () => {
    tela({ esperando: [os({ id: 1, enviado_em: null }), os({ id: 2, enviado_em: null, sem_telefone: true })] });
    expect(linha(1).getByText('Envio do link não confirmado')).toBeTruthy();
    expect(linha(2).getByText('Link ainda não enviado')).toBeTruthy();
    expect(linha(2).getByText('Cliente sem telefone')).toBeTruthy();
  });

  it('UC-OAS-01 · carro com placa e sem modelo não aparece como "Sem veículo"', () => {
    tela({ esperando: [os({ veiculo: null }), os({ id: 202, veiculo: null, placa: null })] });
    expect(linha(201).getByText('Veículo')).toBeTruthy();
    expect(linha(202).getByText('Sem veículo')).toBeTruthy();
  });

  it('UC-OAS-02 · mostra a soma que veio do servidor; sem ninguém esperando, diz isso', () => {
    tela({ esperando: [os()], parado: 1234.5 });
    expect(screen.getByTestId('aprovacoes-parado').textContent).toMatch(/1\.234,50/);
    cleanup();
    tela({ esperando: [os({ resposta: 'approved' })] });
    expect(screen.getByText('Nenhum orçamento esperando resposta.')).toBeTruthy();
    expect(screen.queryByTestId('aprovacoes-parado')).toBeNull();
  });

  it('UC-OAS-04 · reenviar pede o link uma vez e trava o botão; link vencido e falta de telefone aparecem', async () => {
    tela({ esperando: [os({ link_vencido: true }), os({ id: 202, sem_telefone: true })] });
    expect(linha(201).getByText('O link venceu')).toBeTruthy();
    expect(linha(202).getByText('Cliente sem telefone')).toBeTruthy();
    fireEvent.click(linha(201).getByRole('button', { name: 'Reenviar link' }));
    expect(post).toHaveBeenCalledTimes(1);
    expect(post.mock.calls[0]?.[0]).toBe('ordens-servico/201/enviar-aprovacao');
    await waitFor(() => expect(reload).toHaveBeenCalledWith({ only: ['aprovacoes'] }));
    await waitFor(() => expect((linha(201).getByRole('button', { name: 'Pedido enviado' }) as HTMLButtonElement).disabled).toBe(true));
  });

  it('UC-OAS-04 · se o servidor diz que o link não saiu, a tela não diz que saiu', async () => {
    servidorResponde({ ok: false, msg: 'o cliente não tem celular cadastrado' });
    tela({ esperando: [os()] });
    await act(async () => { fireEvent.click(linha(201).getByRole('button', { name: 'Reenviar link' })); });
    expect((linha(201).getByRole('button', { name: 'Reenviar link' }) as HTMLButtonElement).disabled).toBe(false);
    expect(ok).not.toHaveBeenCalled();
  });

  it('UC-OAS-03 · com pendência abre a OS; pronto, confirma, muda a etapa e só então envia o link', async () => {
    const chamada = vi.fn().mockResolvedValue({ ok: true, json: async () => ({}) });
    vi.stubGlobal('fetch', chamada);
    tela({ a_enviar: [os({ id: 1, etapa: 'em_diagnostico', resposta: 'none', falta: ['a', 'b'], total: 0 }), os({ id: 2, etapa: 'em_diagnostico', resposta: 'none' }), os({ id: 3, etapa: 'em_diagnostico', resposta: 'none', total: 0, tem_itens: true })] });
    expect(linha(1).getByText('Faltam 2 itens')).toBeTruthy();
    expect(linha(1).getByText('a orçar')).toBeTruthy();
    expect(linha(3).queryByText('a orçar')).toBeNull(); // retorno em garantia

    fireEvent.click(linha(2).getByRole('button', { name: 'Enviar orçamento' }));
    expect(chamada).not.toHaveBeenCalled();
    expect(screen.getByText('Enviar o orçamento ao cliente?')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Confirmar' }));
    await waitFor(() => expect(post).toHaveBeenCalledTimes(1));
    expect(chamada.mock.calls[0]?.[0]).toBe('/oficina-auto/service-orders/2/fsm/execute');
    expect(JSON.parse(chamada.mock.calls[0]?.[1].body)).toEqual({ action_key: 'enviar_orcamento' });
    expect(chamada.mock.invocationCallOrder[0]!).toBeLessThan(post.mock.invocationCallOrder[0]!);
    await waitFor(() => expect(screen.queryByText('Enviar o orçamento ao cliente?')).toBeNull());

    fireEvent.click(linha(1).getByRole('button', { name: 'Completar diagnóstico' }));
    expect(screen.getByRole('dialog').textContent).toContain('OS aberta 1');
  });

  it('UC-OSH-39 · sem WhatsApp, a tela mostra o link e o código para a pessoa mandar', async () => {
    servidorResponde({ em_maos: { os: 201, link: 'https://exemplo.test/aprovar-os/abc', codigo: '0427', motivo: 'a empresa não tem número de WhatsApp', celular: '48 90000-0002' } });
    tela({ esperando: [os()] });
    await act(async () => { fireEvent.click(linha(201).getByRole('button', { name: 'Reenviar link' })); });
    const caixa = await screen.findByTestId('aprovacao-em-maos');
    expect(caixa.textContent).toContain('0427');
    const conversa = within(caixa).getByRole('link', { name: 'Abrir no WhatsApp' }).getAttribute('href') ?? '';
    expect(decodeURIComponent(conversa)).toContain('https://exemplo.test/aprovar-os/abc');
    expect(decodeURIComponent(conversa)).not.toContain('0427'); // o código vai em outra mensagem
  });

  it('UC-OAS-03 · etapa recusada pelo servidor não envia o link', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false, status: 422, json: async () => ({ error: 'Checklist incompleto' }) }));
    tela({ a_enviar: [os({ etapa: 'em_diagnostico', resposta: 'none' })] });
    fireEvent.click(linha(201).getByRole('button', { name: 'Enviar orçamento' }));
    fireEvent.click(screen.getByRole('button', { name: 'Confirmar' }));
    await waitFor(() => expect(erro).toHaveBeenCalledWith('Checklist incompleto'));
    expect(post).not.toHaveBeenCalled();
    expect(screen.getByText('Enviar o orçamento ao cliente?')).toBeTruthy();
  });

  it('UC-OAS-08 · aprovado segue para as peças; recusado e fora da etapa abrem a OS', async () => {
    const chamada = vi.fn().mockResolvedValue({ ok: true, json: async () => ({}) });
    vi.stubGlobal('fetch', chamada);
    tela({ esperando: [os({ id: 1, resposta: 'approved' }), os({ id: 2, resposta: 'declined' }), os({ id: 3, resposta: 'approved', etapa: null })] });
    expect(linha(3).getByRole('button', { name: 'Abrir OS' })).toBeTruthy();
    fireEvent.click(linha(1).getByRole('button', { name: 'Separar peças' }));
    fireEvent.click(screen.getByRole('button', { name: 'Confirmar' }));
    await waitFor(() => expect(reload).toHaveBeenCalledWith({ only: ['aprovacoes'] }));
    expect(JSON.parse(chamada.mock.calls[0]?.[1].body)).toEqual({ action_key: 'aprovar_pedir_pecas' });
    expect(post).not.toHaveBeenCalled();
    fireEvent.click(linha(2).getByRole('button', { name: 'Rever orçamento' }));
    expect(screen.getByRole('dialog').textContent).toContain('OS aberta 2');
  });

  it('UC-OAS-05 · quem só consulta não vê botão de ação, mas abre a OS', () => {
    tela({ esperando: [os()], a_enviar: [os({ id: 202, etapa: 'em_diagnostico', resposta: 'none' })] }, false);
    expect(linha(201).getAllByRole('button')).toHaveLength(1);
    expect(linha(202).getAllByRole('button')).toHaveLength(1);
    fireEvent.click(linha(201).getByRole('button'));
    expect(screen.getByRole('dialog').textContent).toContain('OS aberta 201');
  });
});
