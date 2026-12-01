/**
 * Questionário pedido pela clínica, no portal (UC-FPP-66 · Portal.casos.md; protótipo
 * PacienteQuestionario.dc.html).
 *
 * Âncora: a rota `fisio.portal.questionarios.store` e a pontuação no servidor já provadas em Pest
 * (FisioQuestionarioPedidoTest). Aqui só a tela: uma frase por vez, voltar à anterior, envia as
 * respostas pela rota certa e não mostra número nenhum ao paciente. Os textos são marcadores.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({ router: { reload: vi.fn() } }));

import { TelaQuestionario, type QuestionarioDoPortal } from '../../Modules/Fisio/Resources/js/Pages/Fisio/Public/_components/Questionario';

const simNao: QuestionarioDoPortal = {
  pedido_id: 5,
  codigo: 'rmdq',
  nome: 'Questionário de teste',
  tipo: 'sim_nao',
  instrucao: '[instrução de teste]',
  itens: [1, 2, 3].map((n) => ({ numero: n, texto: `[frase de teste ${n}]` })),
  faixa_item: [0, 1],
  inteiro: true,
  max_atividades: null,
  opcoes: null,
  ancoras: null,
  referencia: '[referência de teste]',
};

const responder = (status: number, corpo: unknown) =>
  vi.fn().mockResolvedValue({ status, ok: status < 400, json: () => Promise.resolve(corpo) } as unknown as Response);

let fetchMock: ReturnType<typeof responder>;
beforeEach(() => {
  window.localStorage.clear();
  fetchMock = responder(201, { ok: true });
  vi.stubGlobal('fetch', fetchMock);
});
afterEach(() => vi.unstubAllGlobals());

const tocar = (nome: string) => fireEvent.click(screen.getByRole('button', { name: nome }));

describe('Questionário no portal', () => {
  it('UC-FPP-66 · uma frase por vez, volta à anterior e envia as respostas pela rota do pedido', async () => {
    render(<TelaQuestionario token="tok" clinica="Clínica Teste" q={simNao} onVoltar={() => {}} />);
    expect(screen.getByText('frase 1 de 3')).toBeTruthy();
    expect(screen.getByText('[frase de teste 1]')).toBeTruthy();

    tocar('Sim');
    expect(screen.getByText('frase 2 de 3')).toBeTruthy();
    fireEvent.click(screen.getByText('Voltar à frase anterior'));
    expect(screen.getByText('[frase de teste 1]')).toBeTruthy();
    tocar('Não'); // muda a resposta da frase 1
    tocar('Não');
    tocar('Sim');

    expect(await screen.findByText('Respostas enviadas')).toBeTruthy();
    expect(fetchMock).toHaveBeenCalledWith('/fisio/p/tok/questionarios/5', expect.objectContaining({ method: 'POST' }));
    const corpo = JSON.parse((fetchMock.mock.calls[0][1] as RequestInit).body as string);
    expect(corpo).toEqual({ respostas: { itens: { 1: 0, 2: 0, 3: 1 } } });
  });

  it('UC-FPP-66 · o paciente não vê pontuação: a tela final não traz número', async () => {
    render(<TelaQuestionario token="tok" clinica="Clínica Teste" q={simNao} onVoltar={() => {}} />);
    tocar('Sim');
    tocar('Sim');
    tocar('Sim');
    const fim = await screen.findByText('Respostas enviadas');
    expect(fim.parentElement?.textContent ?? '').not.toMatch(/\d/);
  });

  it('UC-FPP-66 · resposta recusada (422) avisa e não finge que enviou', async () => {
    vi.stubGlobal('fetch', responder(422, { errors: { 'respostas.itens.3': ['x'] } }));
    render(<TelaQuestionario token="tok" clinica={null} q={simNao} onVoltar={() => {}} />);
    tocar('Sim');
    tocar('Sim');
    tocar('Sim');
    expect((await screen.findByRole('alert')).textContent).toContain('Falta responder');
    expect(screen.queryByText('Respostas enviadas')).toBeNull();
  });

  it('UC-FPP-66 · escala numa tela só: o envio só libera depois de escolher', async () => {
    const escala: QuestionarioDoPortal = { ...simNao, tipo: 'escala', itens: [{ numero: 1, texto: '[pergunta de teste]' }], faixa_item: [0, 10], ancoras: ['[mínimo]', '[máximo]'] };
    render(<TelaQuestionario token="tok" clinica="Clínica Teste" q={escala} onVoltar={() => {}} />);
    const enviarBtn = screen.getByRole('button', { name: 'Enviar para Clínica Teste' }) as HTMLButtonElement;
    expect(enviarBtn.disabled).toBe(true);
    tocar('7');
    expect(enviarBtn.disabled).toBe(false);
    fireEvent.click(enviarBtn);
    await screen.findByText('Respostas enviadas');
    expect(JSON.parse((fetchMock.mock.calls[0][1] as RequestInit).body as string)).toEqual({ respostas: { valor: 7 } });
  });
});
