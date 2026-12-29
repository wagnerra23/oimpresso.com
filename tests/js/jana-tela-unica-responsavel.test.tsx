// UC-JUNICA-85 — a Jana de quem responde por uma área (resources/js/Pages/Jana/TelaUnica.casos.md, ADR 0506).
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const pagina = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));
const post = vi.hoisted(() => vi.fn());
vi.mock('@inertiajs/react', () => ({
  usePage: () => pagina,
  router: { post, reload: vi.fn() },
  Link: ({ href, children }: { href: string; children?: React.ReactNode }) => <a href={href}>{children}</a>,
}));

import DecisoesDoResponsavel from '@/Pages/Jana/_components/unica/DecisoesDoResponsavel';
import { aberturaDoResponsavel, juntarAreas, type ParteDoResponsavel } from '@/Pages/Jana/_components/unica/parteDoResponsavel';

const cartao = (id: number) => ({
  id, titulo: `Cobrar cliente ${id}`, objetivo: 'caixa', acao: 'cobrar_cliente', cliente: 'Cliente', cliente_id: 5,
  rs_em_jogo: 100, chance: 0.5, aviso: 'imediato', status: 'proposta', conta: null, estado: null, codigo: null, tela: null,
  detalhe: { quantidade: 1, maior_atraso_dias: 3, faixa: null, fonte_chance: null, historico: null },
  mensagem: { status: 'pronto', texto: 'Olá', hash: `h${id}`, canal: 'WhatsApp', destinatario: { nome: 'Ana', celular: null }, na_lista: true },
});
const dados = (propostas: object[]): ParteDoResponsavel =>
  ({ areas: ['Financeiro', 'Fiscal'], propostas, motivosRecusa: [], envioLigado: true, emPausa: false }) as unknown as ParteDoResponsavel;

describe('UC-JUNICA-85 · a Jana de quem responde por uma área', () => {
  afterEach(cleanup);
  beforeEach(() => {
    pagina.props = { errors: {}, auth: { user: { name: 'Eliana Souza' } } };
    post.mockReset();
  });

  it('UC-JUNICA-85 · a abertura chama pelo nome e conta só as decisões das áreas dela', () => {
    const manha = new Date(2026, 11, 21, 9);
    expect(aberturaDoResponsavel('Eliana', 2, manha)).toBe('Bom dia, Eliana! 2 coisas precisam de você. Trago uma de cada vez.');
    expect(aberturaDoResponsavel('Eliana', 1, manha)).toBe('Bom dia, Eliana! Uma coisa precisa de você.');
    expect(aberturaDoResponsavel('', 0, new Date(2026, 11, 21, 15))).toBe('Boa tarde! Nada das suas áreas precisa de você agora.');
    expect(juntarAreas(['Financeiro'])).toBe('financeiro');
    expect(juntarAreas(['Financeiro', 'Fiscal', 'Produção'])).toBe('financeiro, fiscal e produção');
  });

  it('UC-JUNICA-85 · uma decisão por vez, e o sim vai pela mesma rota de decidir do motor', () => {
    render(<DecisoesDoResponsavel dados={dados([cartao(1), cartao(2)])} enviadas={0} onAbrirFicha={() => undefined} />);
    expect(screen.getByText(/, Eliana! 2 coisas precisam de você/)).toBeTruthy();
    expect(screen.getByText('Você responde por financeiro e fiscal. O resto fica com o dono da empresa.')).toBeTruthy();
    expect(screen.getByText('Cobrar cliente 1')).toBeTruthy();
    expect(screen.queryByText('Cobrar cliente 2')).toBeNull();
    expect(screen.getByText('Depois desta, falta 1.')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Sim, mandar' }));
    expect(post).toHaveBeenCalledWith('/forja/motor/1/decidir', expect.objectContaining({ decisao: 'aprovar', preparado_hash: 'h1' }), expect.anything());
  });

  it('UC-JUNICA-85 · sem nada para decidir, só a abertura; depois da primeira mensagem, ela some', () => {
    render(<DecisoesDoResponsavel dados={dados([])} enviadas={0} onAbrirFicha={() => undefined} />);
    expect(screen.getByText(/Nada das suas áreas precisa de você agora/)).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Sim, mandar' })).toBeNull();
    cleanup();
    render(<DecisoesDoResponsavel dados={dados([cartao(1)])} enviadas={1} onAbrirFicha={() => undefined} />);
    expect(screen.queryByText(/Você responde por/)).toBeNull();
    expect(screen.getByText('Cobrar cliente 1')).toBeTruthy();
  });
});
