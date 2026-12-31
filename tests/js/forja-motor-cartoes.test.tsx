/** Os cartões de decisão fora da conversa: Tarefas, celular e telas do trabalho (UC-MOTOR-551 a 553, Forja/Motor/Index.casos.md). */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

const { post } = vi.hoisted(() => ({ post: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
  Link: ({ href, children }: { href: string; children?: React.ReactNode }) => <a href={href}>{children}</a>,
  usePage: () => ({ url: '/', props: { errors: {} } }),
  router: { post },
}));

import CartaoCelular from '../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/CartaoCelular';
import CartaoProposta from '../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/CartaoProposta';
import DecisaoDoCartao from '../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/DecisaoDoCartao';

const MSG = { status: 'pronto', texto: 'Olá! Texto do sistema.', hash: 'h1', canal: 'WhatsApp', destinatario: { nome: 'Fictício', celular: '(••) •••••-0000' }, na_lista: true };
const cartao = (p: object = {}) => ({
  id: 1, titulo: 'Cobrar Cliente Fictício', objetivo: 'caixa', acao: 'cobrar_cliente', cliente: 'Cliente Fictício', cliente_id: 5, rs_em_jogo: 210,
  chance: 0.5, minutos: 2, aviso: 'resumo', status: 'proposta', conta: 'conta da nota', codigo: null, mensagem: MSG,
  estado: { chave: 'para_decidir', rotulo: 'Para decidir', detalhe: null, proximo: 'Com o envio desligado, aprovar só registra.', valor: null },
  detalhe: { quantidade: 2, maior_atraso_dias: 12, faixa: null, fonte_chance: 'fonte', historico: null }, ...p,
});
type Opcoes = { ligado?: boolean };
const telas = {
  Tarefas: (c: object, { ligado = true }: Opcoes = {}) => render(<CartaoProposta c={c as never} envioLigado={ligado} motivos={[]} />),
  celular: (c: object, { ligado = true }: Opcoes = {}) =>
    render(<CartaoCelular c={c as never} envioLigado={ligado} motivos={[]} texto={(c as { mensagem?: { texto?: string } }).mensagem?.texto ?? ''} onTexto={() => undefined} />),
  trabalho: (c: object, { ligado = true }: Opcoes = {}) => render(<DecisaoDoCartao c={c as never} envioLigado={ligado} motivos={[]} onDecidido={() => undefined} />),
};
const nomes = Object.keys(telas) as (keyof typeof telas)[];
const botao = (nome: string | RegExp) => screen.getByRole('button', { name: nome }) as HTMLButtonElement;
const enviado = () => post.mock.calls.at(-1)![1] as { decisao: string; preparado_hash: string | null };

afterEach(() => {
  cleanup();
  post.mockClear();
});

describe('UC-MOTOR-551: o cartão mostra o que decide primeiro', () => {
  it.each(['Tarefas', 'celular'] as const)('%s: título, valor uma vez só, atraso no singular ou plural', (tela) => {
    const { container } = telas[tela](cartao());
    expect(container.textContent!.match(/R\$\s210,00/g)).toHaveLength(1);
    expect(container.textContent).toContain('12 dias de atraso');
    cleanup();
    expect(telas[tela](cartao({ detalhe: { ...cartao().detalhe, maior_atraso_dias: 1 } })).container.textContent).toContain('1 dia de atraso');
  });

  it.each(['Tarefas', 'celular'] as const)('%s: recado não tem dinheiro em jogo nem atraso', (tela) => {
    const { container } = telas[tela](cartao({ acao: 'mensagem_a_pessoa', rs_em_jogo: 0, mensagem: { ...MSG, para: 'funcionario', envio_ligado: true } }));
    expect(container.textContent).not.toContain('em jogo');
    expect(container.textContent).not.toContain('de atraso');
  });

  it.each(nomes)('%s: nome em caixa alta fica legível; a mensagem não muda', (tela) => {
    const { container } = telas[tela](cartao({ titulo: 'Cobrar PADARIA FICTÍCIA LTDA', mensagem: { ...MSG, texto: 'Olá, PADARIA FICTÍCIA!', destinatario: { nome: 'PADARIA FICTÍCIA', celular: null } } }));
    expect(container.textContent).toContain('Cobrar Padaria Fictícia Ltda');
    expect(container.textContent).toContain('WhatsApp para Padaria Fictícia');
    expect(container.textContent).toContain('Olá, PADARIA FICTÍCIA!');
  });

  it('Tarefas: chance, tempo e a conta da nota ficam em "Ver detalhes"; o próximo passo fica à vista', () => {
    const { container } = telas.Tarefas(cartao());
    const detalhes = container.querySelector('[data-contract="detalhes-do-cartao"]')!;
    expect((detalhes as HTMLDetailsElement).open).toBe(false);
    expect(detalhes.textContent).toContain('Chance de dar certo: 50%');
    expect(detalhes.textContent).toContain('conta da nota');
    expect(detalhes.contains(container.querySelector('[data-contract="proximo-passo"]'))).toBe(false);
  });
});

describe('UC-MOTOR-552: os botões dizem o que acontece, com as mesmas palavras em toda tela', () => {
  it.each(nomes)('%s: "Aprovar e mandar" só com o envio ligado', (tela) => {
    telas[tela](cartao());
    expect(botao('Aprovar e mandar')).toBeTruthy();
    cleanup();
    telas[tela](cartao(), { ligado: false });
    expect(botao('Aprovar')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Aprovar e mandar' })).toBeNull();
  });

  it.each(nomes)('%s: no recado a pessoa vale a chave da pessoa, não a do cliente', (tela) => {
    telas[tela](cartao({ acao: 'mensagem_a_pessoa', mensagem: { ...MSG, para: 'fornecedor', para_rotulo: 'Fornecedor', envio_ligado: false } }));
    expect(screen.queryByRole('button', { name: 'Aprovar e mandar' })).toBeNull();
  });

  it.each(nomes)('%s: deixar para depois manda "parquear", sem hash', (tela) => {
    telas[tela](cartao());
    expect(screen.queryByText('Parquear')).toBeNull();
    fireEvent.click(botao(/depois/i));
    expect(enviado()).toMatchObject({ decisao: 'parquear', preparado_hash: null });
  });
});

describe('UC-MOTOR-553: cada tela aprova o que mostrou e só o que dá para aprovar', () => {
  it.each(nomes)('%s: o rascunho interno vai com o hash do que foi visto', (tela) => {
    telas[tela](cartao({ mensagem: { status: 'rascunho', texto: 'Proposta de preço', hash: 'h2', canal: 'Rascunho interno' } }));
    fireEvent.click(botao(/^Aprovar e guardar/));
    expect(enviado()).toMatchObject({ decisao: 'aprovar', preparado_hash: 'h2' });
  });

  it.each(nomes)('%s: com mais de uma pessoa possível, não aprova antes da escolha', (tela) => {
    telas[tela](cartao({ acao: 'mensagem_a_pessoa', mensagem: { status: 'escolher_destinatario', motivo: 'Escolha', candidatos: [] } }));
    expect(botao('Aprovar').disabled).toBe(true);
  });
});
