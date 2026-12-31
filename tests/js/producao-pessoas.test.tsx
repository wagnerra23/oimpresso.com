// @covers-us US-PCP-036
// Aba Pessoas da Produção · "Distribuir a semana" (US-PCP-036). Fonte: UC-PCPES-01 a 06 de
// Modules/Producao/Resources/js/Pages/Producao/Pessoas/Index.casos.md.
//
// O que mede: o que a tela manda ao servidor a cada escolha, o clique duplo em Confirmar, o aviso com o que foi recusado, o
// Desfazer, e o que aparece para quem não coordena. O que NÃO prova: a conta e a gravação (ProducaoDistribuirSemanaContratoTest).
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { json, reload } = vi.hoisted(() => ({ json: vi.fn(), reload: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ Deferred: ({ children }: { children: ReactNode }) => children, router: { reload, get: vi.fn(), put: vi.fn(), on: () => () => {} } }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => children }));
vi.mock('@/Components/PageHeader', () => ({ PageHeader: () => null }));
vi.mock('../../Modules/Producao/Resources/js/Pages/Producao/_components/ProducaoAbas', () => ({ default: () => null }));
vi.mock('../../Modules/Producao/Resources/js/Pages/Producao/Quadro/_lib/json', () => ({ json }));

import PessoasIndex from '../../Modules/Producao/Resources/js/Pages/Producao/Pessoas/Index';
import { carga, somaDias, type Linha } from '../../Modules/Producao/Resources/js/Pages/Producao/Pessoas/_components/tipos';

const H = '2026-10-15';
const pessoa = (extra: Partial<Linha> = {}): Linha => ({ id: 1, nome: 'Diego', setor: 'Impressão', propria: false, inicio: '08:00', fim: '18:00', postos: ['Roland'], ausente: [], ocupado: {}, itens: [], ...extra });
const semana = { dias: ['12', '13', '14', '15', '16', '17', '18'].map((d, i) => ({ dia: `2026-10-${d}`, util: i < 5 })), pessoas: [pessoa(), pessoa({ id: 2, nome: 'Paula' })] };
const proposta = { id: 7, chave: 'pcp_ordem:3', numero: 'OP 3', cliente: 'Mercado Sol', etapa: 'Imprimir', user_id: 1, gente: [1, 2], inicio: `${H} 13:00`, fim: `${H} 15:00`, motivo: 'Primeiro horário livre', passa_do_prazo: null };
const previa = { plano: [proposta], fora: [{ id: 9, chave: 'pcp_ordem:4', numero: 'OP 4', cliente: null, etapa: 'Recorte', motivo: 'Arte esperando o cliente aprovar', volta: false }], ate: '2026-10-21',
  pessoas: [{ id: 1, nome: 'Diego', setor: 'Impressão' }, { id: 2, nome: 'Paula', setor: null }] };
// eslint-disable-next-line @typescript-eslint/no-explicit-any
const abrir = (extra: object = {}) => render(<PessoasIndex {...({ hoje: H, segunda: '2026-10-12', coordena: true, semana, sem_dia: 2, setores: ['Impressão'], ...extra } as any)} />);
const distribuir = async () => { fireEvent.click(screen.getByRole('button', { name: 'Distribuir a semana' })); await screen.findByText(/Prévia: 1 etapa/); };

beforeEach(() => { json.mockReset(); reload.mockReset(); });

describe('UC-PCPES-01/02 · prévia', () => {
  it('mostra quem, quando e por quê, e o que fica sem dia com o motivo; nada foi confirmado', async () => {
    json.mockResolvedValue(previa);
    abrir();
    await distribuir();
    const s = within(screen.getByRole('region', { name: 'Prévia da distribuição' }));
    expect(s.getByText('13:00–15:00')).toBeTruthy();
    expect(s.getByText('Primeiro horário livre')).toBeTruthy();
    expect(s.getByText('Arte esperando o cliente aprovar')).toBeTruthy();
    expect(json.mock.calls.map((c) => c[1])).toEqual(['/producao/pessoas/distribuicao/previa']);
  });

  it('tirar e pôr de volta refazem a conta com a escolha', async () => {
    json.mockResolvedValue(previa);
    abrir();
    await distribuir();
    json.mockResolvedValue({ ...previa, plano: [], fora: [{ ...previa.fora[0], id: 7, etapa: 'Imprimir', numero: 'OP 3', motivo: 'Você tirou da prévia', volta: true }] });
    fireEvent.click(screen.getByRole('button', { name: 'Tirar Imprimir da OP 3' }));
    await screen.findByText('Nenhuma etapa pode ser distribuída agora');
    expect(json).toHaveBeenLastCalledWith('POST', '/producao/pessoas/distribuicao/previa', { fixos: [], tirados: [7] });
    expect(screen.queryByRole('button', { name: /Confirmar/ })).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Pôr de volta Imprimir da OP 3' }));
    await waitFor(() => expect(json).toHaveBeenLastCalledWith('POST', '/producao/pessoas/distribuicao/previa', { fixos: [], tirados: [] }));
  });
});

describe('UC-PCPES-03/04 · confirmar e desfazer', () => {
  it('clique duplo confirma uma vez, diz o que foi recusado, e Desfazer manda o lote', async () => {
    json.mockResolvedValue(previa);
    abrir();
    await distribuir();
    json.mockResolvedValue({ lote: 'abc', programadas: 1, pessoas: ['Diego'], recusadas: [{ id: 8, etapa: 'Acabamento', numero: 'OP 5', cliente: null, motivo: 'Esta etapa já foi programada, começou ou terminou' }] });
    const b = screen.getByRole('button', { name: 'Confirmar 1 etapa' });
    fireEvent.click(b); fireEvent.click(b);
    await screen.findByText('1 etapa programada');
    const confirmadas = json.mock.calls.filter((c) => String(c[1]).endsWith('confirmar'));
    expect(confirmadas).toEqual([['POST', '/producao/pessoas/distribuicao/confirmar', { etapas: [{ id: 7, user_id: 1, inicio: `${H} 13:00` }] }]]);
    expect(screen.getByText('Diego recebeu o aviso no app.')).toBeTruthy();
    expect(screen.getByText(/OP 5: Esta etapa já foi programada/)).toBeTruthy();
    expect(reload).toHaveBeenCalledWith({ only: ['semana', 'sem_dia'] });

    json.mockResolvedValue({ desfeitas: 1, mantidas: [] });
    fireEvent.click(screen.getByRole('button', { name: 'Desfazer' }));
    await screen.findByText('Distribuição desfeita: 1 etapa de volta');
    expect(json).toHaveBeenLastCalledWith('POST', '/producao/pessoas/distribuicao/desfazer', { lote: 'abc' });
  });

  it('falha no servidor mantém a prévia aberta e mostra a mensagem', async () => {
    json.mockResolvedValue(previa);
    abrir();
    await distribuir();
    json.mockRejectedValue(new Error('Não foi possível concluir.'));
    fireEvent.click(screen.getByRole('button', { name: 'Confirmar 1 etapa' }));
    await screen.findByText('Não foi possível concluir.');
    expect(screen.getByText(/Prévia: 1 etapa/)).toBeTruthy();
  });
});

describe('UC-PCPES-05/06 · a semana', () => {
  it('quem não coordena não tem Distribuir nem Horário; CONTROLE: quem coordena tem os dois', () => {
    const { unmount } = abrir({ coordena: false, sem_dia: 0 });
    expect(screen.queryByRole('button', { name: 'Distribuir a semana' })).toBeNull();
    expect(screen.queryByRole('button', { name: /Horário e setor/ })).toBeNull();
    unmount();
    abrir();
    expect(screen.getByRole('button', { name: 'Distribuir a semana' })).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Horário e setor de Diego' })).toBeTruthy();
  });

  it('sem etapa sem dia, diz isso no lugar do botão', () => {
    abrir({ sem_dia: 0 });
    expect(screen.getByText('Todas as etapas têm dia.')).toBeTruthy();
  });

  it('a carga do dia usa o horário da própria pessoa', () => {
    const i = { chave: 'e1', tipo: 'etapa' as const, inicio: `${H} 08:00`, fim: `${H} 12:00`, titulo: 'x', numero: null, cliente: null, os_id: null, feito: false };
    expect(carga(pessoa(), H).texto).toBe('Livre');
    expect(carga(pessoa({ itens: [i], ocupado: { [H]: 240 } }), H).texto).toBe('6 h livres');
    expect(carga(pessoa({ itens: [i], ocupado: { [H]: 240 }, fim: '12:00' }), H).texto).toBe('Dia cheio');
    expect(carga(pessoa({ itens: [i], ocupado: { [H]: 240 }, fim: '11:00' }), H).texto).toBe('Passa do horário');
    expect(carga(pessoa({ ausente: [H] }), H).texto).toBe('Ausente');
    expect(somaDias('2026-12-28', 7)).toBe('2027-01-04');
  });
});
