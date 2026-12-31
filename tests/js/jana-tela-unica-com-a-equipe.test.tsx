// UC-JUNICA-86 — a Jana mostra ao dono só o que é dele (resources/js/Pages/Jana/TelaUnica.casos.md, ADR 0516).
import { cleanup, render, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ url: '/ia/unica', props: { errors: {} } }),
  router: { post: vi.fn(), reload: vi.fn(), get: vi.fn() },
  Link: ({ href, children }: { href: string; children?: React.ReactNode }) => <a href={href}>{children}</a>,
}));

import TarefasDaJana from '@/Pages/Jana/_components/unica/TarefasDaJana';
import DecisaoNaConversa from '@/Pages/Jana/_components/unica/DecisaoNaConversa';
import type { PartesDoDono } from '@/Pages/Jana/_components/unica/partesDoDono';

const cartao = (id: number, comQuem: { nome: string; voltou: boolean } | null = null) => ({
  id, titulo: `Cobrar cliente ${id}`, objetivo: 'caixa', acao: 'cobrar_cliente', cliente: 'Cliente', cliente_id: 5,
  rs_em_jogo: 100, chance: 0.5, aviso: 'imediato', status: 'proposta', conta: null, estado: null, codigo: null, tela: null,
  detalhe: { quantidade: 1, maior_atraso_dias: 3, faixa: null, fonte_chance: null, historico: null },
  mensagem: { status: 'pronto', texto: 'Olá', hash: `h${id}`, canal: 'WhatsApp', destinatario: { nome: 'Ana', celular: null }, na_lista: true },
  comQuem,
});
const dono = (propostas: object[]) =>
  ({ propostas, decididas: [], objetivos: [{ chave: 'caixa', rotulo: 'Caixa', total: propostas.length, rs_em_jogo: 0 }], envioLigado: true, emPausa: false, motivosRecusa: [], trabalhos: [], rotinas: [] }) as unknown as PartesDoDono;

describe('UC-JUNICA-86 · a Jana mostra ao dono só o que é dele', () => {
  afterEach(cleanup);

  it('UC-JUNICA-86 · Tarefas tem "Com você" e "Com a Jana", sem a lista da equipe nem "Decidir eu mesmo"', () => {
    render(<TarefasDaJana dono={dono([cartao(1), cartao(3, { nome: 'Rafael', voltou: true })])} onAbrirFicha={() => undefined} />);
    expect(screen.getAllByRole('region').map((r) => r.getAttribute('aria-label'))).toEqual(['Com você', 'Com a Jana']);
    const comVoce = screen.getByRole('region', { name: 'Com você' });
    expect(within(comVoce).getByText('Cobrar cliente 1')).toBeTruthy();
    expect(within(comVoce).getByText('Cobrar cliente 3')).toBeTruthy();
    expect(screen.queryByText('Decidir eu mesmo')).toBeNull();
    expect(screen.queryByText(/decisões? entra/)).toBeNull();
  });

  it('UC-JUNICA-86 · o cartão na conversa diz com quem estava e por que chegou ao dono', () => {
    const ver = (c: object) =>
      render(<DecisaoNaConversa dono={dono([c])} enviadas={0} pedidos={{ vez: 0, ids: [] }} onVerMetas={() => undefined} onAbrirFicha={() => undefined} />);
    ver(cartao(3, { nome: 'Rafael', voltou: true }));
    expect(screen.getByText('Estava com Rafael, que não respondeu desde ontem. Voltou para você.')).toBeTruthy();
    cleanup();
    ver(cartao(2, { nome: 'Eliana', voltou: false }));
    expect(screen.getByText('Estava com Eliana. Você pegou para decidir.')).toBeTruthy();
    cleanup();
    ver(cartao(1));
    expect(screen.queryByText(/Estava com/)).toBeNull();
  });
});
