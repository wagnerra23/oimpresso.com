// @covers-us US-COMVIS-080
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const props = vi.hoisted(() => ({ atual: { errors: {}, jana: { uso: { respostas: 4, franquia: 10, parada: false } } } as Record<string, unknown> }));
vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { reload: vi.fn(), visit: vi.fn() }, usePage: () => ({ props: props.atual }) }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <>{children}</> }));
vi.mock('@/Components/shared/ModuleTabs', () => ({ default: () => null }));
vi.mock('@/Components/PageHeader', () => ({ PageHeader: ({ title }: { title: string }) => <h1>{title}</h1> }));

import Robo, { type PropsRobo, type Resposta } from '@/Pages/ComunicacaoVisual/Robo';

const responde = (corpo: unknown, status = 200) => vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify(corpo), { status, headers: { 'Content-Type': 'application/json' } })));
const enviado = (i = 0) => { const c = (fetch as unknown as { mock: { calls: [string, RequestInit][] } }).mock.calls[i]!; return [c[0], c[1].method, JSON.parse(String(c[1].body))]; };
const abrir = (x: Partial<PropsRobo> = {}) => render(<Robo ligadoNoSistema={false} canais={[{ id: 5, nome: 'Vendas' }]} materiais={[{ id: 1, nome: 'Lona T' }, { id: 2, nome: 'Adesivo T' }]} ajuste={{ canais: [], materiais: [1] }} apresentacao="Sou o assistente virtual." ultimas={[]} {...x} />);
const falar = (t: string) => { fireEvent.change(screen.getByLabelText('Mensagem do cliente'), { target: { value: t } }); fireEvent.click(screen.getByRole('button', { name: 'Mandar' })); };
const r = (x: Partial<Resposta>): Resposta => ({ texto: 'Ok', desfecho: 'conversa', motivo: null, ...x });

afterEach(() => { cleanup(); vi.unstubAllGlobals(); props.atual = { errors: {}, jana: { uso: { respostas: 4, franquia: 10, parada: false } } }; });

describe('Assistente virtual', () => {
  it('UC-CVROB-10 salva só o canal e os materiais marcados', async () => {
    abrir();
    expect(screen.getByRole('button', { name: 'Salvar' })).toHaveProperty('disabled', true);
    fireEvent.click(screen.getByLabelText('Vendas'));
    fireEvent.click(screen.getByLabelText('Adesivo T'));
    responde({ canais: [5], materiais: [1, 2] });
    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }));
    await waitFor(() => expect(enviado()).toEqual(['/comunicacao-visual/api/robo', 'PUT', { canais: [5], materiais: [1, 2] }]));
  });

  it('UC-CVROB-11 avisa que ainda não fala com clientes; a conversa de teste mostra a resposta como o cliente leria', async () => {
    abrir();
    expect(screen.getByRole('status').textContent).toContain('ainda não fala com clientes');
    responde(r({ texto: 'Fica em cem.', desfecho: 'preco' }));
    falar('lona 2x1');
    await waitFor(() => expect(screen.getByText(/Sou o assistente virtual\.[\s\S]*Fica em cem\./)).toBeTruthy());
    expect(screen.getByText('Passou o preço')).toBeTruthy();
    responde(r({ texto: 'Vou chamar uma pessoa.', desfecho: 'pessoa', motivo: 'desconto' }));
    falar('faz por menos?');
    await waitFor(() => expect(screen.getByText('Chamou uma pessoa')).toBeTruthy());
    expect(enviado()[2].conversa).toHaveLength(3);
    fireEvent.click(screen.getByRole('button', { name: 'Começar outra conversa' }));
    expect(screen.getByLabelText('Mensagem do cliente')).toBeTruthy();
  });

  it('UC-CVROB-12 sem limite de IA o teste não deixa mandar; as últimas respostas dizem por que chamou uma pessoa', () => {
    props.atual = { errors: {}, jana: { uso: { respostas: 10, franquia: 10, parada: true } } };
    abrir({ ligadoNoSistema: true, ultimas: [{ quando: '2026-10-20T09:00:00-03:00', contato: 'Fulano', desfecho: 'pessoa', motivo: 'reclamacao', conversa_id: 3 }] });
    expect(screen.queryByRole('status')).toBeNull();
    fireEvent.change(screen.getByLabelText('Mensagem do cliente'), { target: { value: 'oi' } });
    expect(screen.getByRole('button', { name: 'Mandar' })).toHaveProperty('disabled', true);
    expect(screen.getByText('reclamação')).toBeTruthy();
  });
});
