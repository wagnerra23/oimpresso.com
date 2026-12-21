// UC-JUNICA-86 — o dono vê o que está com a equipe (resources/js/Pages/Jana/TelaUnica.casos.md, ADR 0506).
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ url: '/ia/unica', props: { errors: {} } }),
  router: { post: vi.fn(), reload: vi.fn(), get: vi.fn() },
  Link: ({ href, children }: { href: string; children?: React.ReactNode }) => <a href={href}>{children}</a>,
}));

import TarefasDaJana from '@/Pages/Jana/_components/unica/TarefasDaJana';
import DecisaoNaConversa from '@/Pages/Jana/_components/unica/DecisaoNaConversa';
import { comAEquipe, paraODono, type PartesDoDono } from '@/Pages/Jana/_components/unica/partesDoDono';

const cartao = (id: number, comQuem: { nome: string; voltou: boolean } | null = null) => ({
  id, titulo: `Cobrar cliente ${id}`, objetivo: 'caixa', acao: 'cobrar_cliente', cliente: 'Cliente', cliente_id: 5,
  rs_em_jogo: 100, chance: 0.5, aviso: 'imediato', status: 'proposta', conta: null, estado: null, codigo: null, tela: null,
  detalhe: { quantidade: 1, maior_atraso_dias: 3, faixa: null, fonte_chance: null, historico: null },
  mensagem: { status: 'pronto', texto: 'Olá', hash: `h${id}`, canal: 'WhatsApp', destinatario: { nome: 'Ana', celular: null }, na_lista: true },
  comQuem,
});
const dono = (propostas: object[]) =>
  ({ propostas, decididas: [], objetivos: [{ chave: 'caixa', rotulo: 'Caixa', total: propostas.length, rs_em_jogo: 0 }], envioLigado: true, emPausa: false, motivosRecusa: [], trabalhos: [], rotinas: [] }) as unknown as PartesDoDono;

const tres = () => dono([cartao(1), cartao(2, { nome: 'Eliana', voltou: false }), cartao(3, { nome: 'Rafael', voltou: true })]);

describe('UC-JUNICA-86 · o dono vê o que está com a equipe', () => {
  afterEach(cleanup);

  it('UC-JUNICA-86 · o que está com a equipe sai da conversa do dono; o que voltou e o que ele pegou ficam', () => {
    expect(comAEquipe(cartao(2, { nome: 'Eliana', voltou: false }) as never)).toBe(true);
    expect(comAEquipe(cartao(3, { nome: 'Rafael', voltou: true }) as never)).toBe(false);
    expect(paraODono(tres(), new Set()).propostas.map((c) => c.id)).toEqual([1, 3]);
    expect(paraODono(tres(), new Set([2])).propostas.map((c) => c.id)).toEqual([1, 2, 3]);
  });

  it('UC-JUNICA-86 · Tarefas tem "Com a equipe", e "Decidir eu mesmo" traz de volta para "Com você"', () => {
    function Tela() {
      const [pegadas, setPegadas] = useState<ReadonlySet<number>>(new Set());
      return <TarefasDaJana dono={tres()} onAbrirFicha={() => undefined} pegadas={pegadas} onPegar={(id) => setPegadas((s) => new Set(s).add(id))} />;
    }
    render(<Tela />);
    const equipe = screen.getByRole('region', { name: 'Com a equipe' });
    expect(within(equipe).getByText('Cobrar cliente 2')).toBeTruthy();
    expect(within(equipe).getByText('Com Eliana · volta para você se ficar um dia sem resposta')).toBeTruthy();
    const comVoce = screen.getByRole('region', { name: 'Com você' });
    expect(within(comVoce).queryByText('Cobrar cliente 2')).toBeNull();
    expect(within(comVoce).getByText('Cobrar cliente 3')).toBeTruthy();
    // O que está com a equipe não conta como "mais decisões que entram depois".
    expect(screen.queryByText(/decisões? entra/)).toBeNull();

    fireEvent.click(within(equipe).getByText('Cobrar cliente 2'));
    fireEvent.click(screen.getByRole('button', { name: 'Decidir eu mesmo' }));
    expect(screen.queryByRole('region', { name: 'Com a equipe' })).toBeNull();
    expect(within(screen.getByRole('region', { name: 'Com você' })).getByText('Cobrar cliente 2')).toBeTruthy();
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
