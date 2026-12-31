/** O cartão da decisão na conversa: contrato em Pages/Jana/TelaUnica.casos.md (UC-JUNICA-101). */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen, within } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Link: ({ href, children }: { href: string; children?: React.ReactNode }) => <a href={href}>{children}</a>,
  usePage: () => ({ url: '/ia/unica', props: { errors: {} } }),
  router: { post: vi.fn() },
}));

import { Decisao } from '@/Pages/Jana/_components/unica/DecisaoNaConversa';

const cartao = (p: object = {}, atraso: number | null = 187) => ({
  id: 1, titulo: 'Cobrar Cliente Fictício Ltda', objetivo: 'caixa', acao: 'cobrar_cliente', rs_em_jogo: 210, chance: 0.5, aviso: 'resumo',
  status: 'proposta', conta: null, estado: null, codigo: null,
  mensagem: { status: 'pronto', texto: 'Olá!\n- Título 1: valor em aberto\n- Título 2: valor em aberto', hash: 'h', canal: 'WhatsApp', destinatario: { nome: 'Fictício', celular: null }, na_lista: true },
  ligadas: [{ tipo: 'cliente', id: 5, rotulo: 'Cliente: Fictício', valor: null, destaque: null }],
  detalhe: { quantidade: 2, maior_atraso_dias: atraso, faixa: null, fonte_chance: null, historico: null },
  ...p,
});
const montar = (c: object) =>
  render(<Decisao c={c as never} envioLigado emPausa={false} motivos={[]} resta="Depois desta, faltam 10 para hoje." onAbrirFicha={() => undefined} onAprovado={() => undefined} />);
const caixa = () => screen.getByTestId('jana-decisao-1');
const antes = (a: Element, b: Element) => (a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0;

describe('UC-JUNICA-101: o cartão da decisão', () => {
  afterEach(cleanup);

  it('traz título, valor uma vez só, atraso, mensagem inteira, registros e botões, nesta ordem', () => {
    montar(cartao());
    const texto = caixa().textContent ?? '';
    expect(texto.match(/R\$\s210,00/g)).toHaveLength(1);
    const partes = [
      within(caixa()).getByRole('heading', { name: 'Cobrar Cliente Fictício Ltda' }),
      within(caixa()).getByText('187 dias de atraso'),
      within(caixa()).getByText('em jogo'),
      caixa().querySelector('[data-contract="mensagem-exata"]')!,
      within(caixa()).getByRole('button', { name: 'Sim, mandar' }),
      caixa().querySelector('[data-contract="telas-ligadas"]')!,
      within(caixa()).getByText('Ver detalhes'),
    ];
    partes.slice(1).forEach((p, i) => expect(antes(partes[i]!, p)).toBe(true));
    expect(partes[3]!.textContent).toContain('- Título 1: valor em aberto\n- Título 2: valor em aberto');
  });

  it('o que falta para hoje é da fila, não da decisão: fica fora da caixa', () => {
    montar(cartao());
    const resta = screen.getByText('Depois desta, faltam 10 para hoje.');
    expect(caixa().contains(resta)).toBe(false);
  });

  it('um dia no singular; sem atraso, nenhuma linha de atraso', () => {
    montar(cartao({}, 1));
    expect(screen.getByText('1 dia de atraso')).toBeTruthy();
    cleanup();
    montar(cartao({}, null));
    expect(caixa().textContent).not.toContain('de atraso');
  });

  it('o cliente que já está no título não repete o nome; outro cliente aparece com o nome', () => {
    const cliente = (nome: string) => ({ ligadas: [{ tipo: 'cliente', id: 5, rotulo: `Cliente: ${nome}`, valor: null, destaque: null }] });
    montar(cartao(cliente('Cliente Fictício Ltda')));
    expect(screen.getByRole('button', { name: 'Ver o cliente' })).toBeTruthy();
    cleanup();
    montar(cartao(cliente('Outra Empresa')));
    expect(screen.getByRole('button', { name: 'Cliente: Outra Empresa' })).toBeTruthy();
  });

  it('nome em caixa alta fica legível no título e no destinatário; a mensagem não muda', () => {
    const base = cartao();
    montar({ ...base, titulo: 'Cobrar PADARIA FICTÍCIA LTDA', mensagem: { ...base.mensagem, texto: 'Olá, PADARIA FICTÍCIA!', destinatario: { nome: 'PADARIA FICTÍCIA', celular: null } } });
    expect(screen.getByRole('heading', { name: 'Cobrar Padaria Fictícia Ltda' })).toBeTruthy();
    expect(caixa().textContent).toContain('WhatsApp para Padaria Fictícia');
    expect(caixa().textContent).toContain('Olá, PADARIA FICTÍCIA!');
  });

  it('recado não tem dinheiro em jogo: sem valor e sem atraso', () => {
    montar(cartao({ acao: 'mensagem_a_pessoa', rs_em_jogo: 0 }));
    expect(caixa().textContent).not.toContain('em jogo');
    expect(caixa().textContent).not.toContain('de atraso');
  });
});
