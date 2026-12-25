import { describe, expect, it, vi, beforeEach } from 'vitest';
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';

let props: Record<string, unknown> = {};
vi.mock('@inertiajs/react', async (o) => ({ ...(await o<object>()), usePage: () => ({ props, url: '/' }) }));

import { RegrasForm } from '@/Pages/Seguranca/_components/RegrasForm';
import { estaEscondido, useCampoEscondido } from '@/Lib/campo-escondido';

const regras = { segundo_fator: 'livre', segundo_fator_funcoes: [], horario: null, redes: [], senha_minimo: 8, senha_validade_dias: 0, senha_sem_repetir: 0, sem_uso_dias: 0, campos_escondidos: [] } as never;
const funcoes = [{ id: 1, nome: 'Admin' }, { id: 2, nome: 'Balcão' }, { id: 3, nome: 'Financeiro' }];

function Limite() { return <p>{useCampoEscondido('limite') ? 'escondido' : 'aparece'}</p>; }

describe('UC-SEGU-38 · campos escondidos', () => {
  beforeEach(() => { props = {}; });

  it('a pessoa marca a função e a regra vai no salvar; Admin não aparece', async () => {
    const pedido = vi.fn(async (_u: string, _i?: RequestInit) => new Response(JSON.stringify({ success: true, msg: 'Regras salvas.' }), { headers: { 'Content-Type': 'application/json' } }));
    vi.stubGlobal('fetch', pedido);
    render(<RegrasForm regras={regras} funcoes={funcoes} meuIp="1.1.1.1" campos={{ documento: 'Documento (CPF, CNPJ, RG)', limite: 'Limite de crédito' }} />);
    const grupo = within(screen.getByRole('group', { name: 'Limite de crédito' }));
    expect(grupo.queryByLabelText('Admin')).toBeNull();
    fireEvent.click(grupo.getByLabelText('Balcão'));
    fireEvent.click(screen.getByText('Salvar regras'));
    await waitFor(() => expect(pedido).toHaveBeenCalled());
    expect(JSON.parse(String(pedido.mock.calls[0]?.[1]?.body)).campos_escondidos).toEqual({ limite: [2] });
  });

  it('sem função cadastrada ou sem a lista de campos, o bloco não aparece', () => {
    render(<RegrasForm regras={regras} funcoes={funcoes} meuIp="1.1.1.1" />);
    expect(screen.queryByText('Campos escondidos')).toBeNull();
  });

  it('a tela sabe quando o campo vazio está escondido', () => {
    const { rerender } = render(<Limite />);
    expect(screen.getByText('aparece')).toBeTruthy();
    props = { auth: { campos_escondidos: ['limite'] } };
    rerender(<Limite />);
    expect(screen.getByText('escondido')).toBeTruthy();
    expect(estaEscondido('•••••')).toBe(true);
    expect(estaEscondido(null)).toBe(false);
  });
});
