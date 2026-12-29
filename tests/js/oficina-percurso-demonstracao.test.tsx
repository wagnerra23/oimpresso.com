// O que apareceu ao percorrer uma OS inteira na empresa de demonstração (24/12/2026). Nomes, placas e valores fictícios.
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { ReactNode } from 'react';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href }: { children: ReactNode; href: string }) => <a href={href}>{children}</a>,
  router: { reload: vi.fn(), post: vi.fn(), on: () => () => undefined },
  usePage: () => ({ url: '/oficina-auto/gestao', props: {} }),
}));
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn(), info: vi.fn(), warning: vi.fn() } }));
vi.mock('@/Pages/Sells/_components/QuickAddCustomerSheet', () => ({
  default: ({ open, onCreated }: { open: boolean; onCreated: (c: { id: number; text: string }) => void }) =>
    (open ? <button type="button" onClick={() => onCreated({ id: 88, text: 'Cliente Novo' })}>gravar cliente</button> : null),
}));

import ServicosProntos from '@/Pages/OficinaAuto/_components/gestao/ServicosProntos';
import ApprovalGateCard from '@/Pages/OficinaAuto/ServiceOrders/_components/ApprovalGateCard';
import CampoCliente from '@/Pages/OficinaAuto/ServiceOrders/_components/CampoCliente';
import PecasEServicos from '@/Pages/OficinaAuto/ServiceOrders/_components/detalhe/PecasEServicos';
import FatosDaOs from '@/Pages/OficinaAuto/ServiceOrders/_components/detalhe/FatosDaOs';
import type { DetalheOs } from '@/Pages/OficinaAuto/ServiceOrders/_components/detalhe/tipos';
import { rotuloDaAcao } from '@/Pages/OficinaAuto/ServiceOrders/_components/avisoDaCobranca';
import ServiceOrderItemFormSheet from '@/Pages/OficinaAuto/ServiceOrders/_components/ServiceOrderItemFormSheet';
import DviInlineEditor, { type ApprovalInfo, type DviInlineItem } from '@/Pages/OficinaAuto/ProducaoOficina/_components/DviInlineEditor';
import AbaAprovacao from '@/Pages/OficinaAuto/ServiceOrders/_components/detalhe/AbaAprovacao';

const pedidos: Array<{ url: string; corpo: Record<string, unknown> | null }> = [];
const opcoes = [{ id: 9, nome: 'Pastilha dianteira', detalhe: 'PST-1 · 4 em estoque', preco: 150 }, { id: 10, nome: 'Pastilha traseira', detalhe: 'PST-2 · 0 em estoque', preco: 90 }];
beforeEach(() => {
  pedidos.length = 0;
  vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
  Element.prototype.scrollIntoView = vi.fn();
  Element.prototype.hasPointerCapture = vi.fn();
  vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
    const corpo = init?.body ? JSON.parse(String(init.body)) : null;
    pedidos.push({ url, corpo });
    return { ok: true, status: 200, json: async () => (url.includes('opcoes') || url.includes('pecas-do-estoque') ? { opcoes } : url.includes('servicos') ? { servicos: [] } : { id: 1, ...corpo }) };
  }));
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

const campo = (id: string) => document.getElementById(id) as HTMLInputElement;
const gravado = () => pedidos.find((p) => p.corpo)?.corpo;
const form = (item: Parameters<typeof ServiceOrderItemFormSheet>[0]['item'] = null) =>
  render(<ServiceOrderItemFormSheet serviceOrderId={7} item={item} open onOpenChange={vi.fn()} onSaved={vi.fn()} />);
const escolher = async (nome: string) => {
  fireEvent.click(campo('item-peca'));
  fireEvent.click(await screen.findByText(nome));
};

describe('UC-OSH-37 · peça do cadastro na OS', () => {
  it('escolher a peça preenche descrição e preço e liga o item ao estoque', async () => {
    form();
    await escolher('Pastilha dianteira');
    expect(campo('item-descricao').value).toBe('Pastilha dianteira');
    expect(campo('item-valor-unitario').value).toBe('150,00');
    // Trocou de peça: o que ela preencheu acompanha.
    await escolher('Pastilha traseira');
    expect(campo('item-valor-unitario').value).toBe('90,00');
    fireEvent.submit(document.querySelector('form') as HTMLFormElement);
    await waitFor(() => expect(gravado()).toMatchObject({ tipo: 'peca', product_id: 10, descricao: 'Pastilha traseira', valor_unitario: 90 }));
  });

  it('o que a pessoa escreveu não é trocado, e mão de obra não leva peça', async () => {
    form();
    fireEvent.change(campo('item-descricao'), { target: { value: 'Pastilha do lado direito' } });
    await escolher('Pastilha dianteira');
    expect(campo('item-descricao').value).toBe('Pastilha do lado direito');
    fireEvent.click(screen.getByRole('button', { name: /Mão de obra/ }));
    expect(document.getElementById('item-peca')).toBeNull();
    fireEvent.submit(document.querySelector('form') as HTMLFormElement);
    await waitFor(() => expect(gravado()).toMatchObject({ tipo: 'mao_obra', product_id: null }));
  });

  it('editar mostra a peça ligada e a mantém', async () => {
    form({ id: 3, tipo: 'peca', descricao: 'Pastilha dianteira', quantidade: 2, valor_unitario: 150, valor_total: 300, product_id: 9, produto_nome: 'Pastilha dianteira PST-1', notes: null });
    expect(campo('item-peca').textContent).toContain('Pastilha dianteira PST-1');
    fireEvent.submit(document.querySelector('form') as HTMLFormElement);
    await waitFor(() => expect(gravado()).toMatchObject({ product_id: 9, valor_unitario: 150 }));
  });
});

describe('UC-OSH-50 · o formulário do item explica o saldo', () => {
  const item = { id: 3, tipo: 'peca' as const, descricao: 'Pastilha dianteira', quantidade: 2, valor_unitario: 150, valor_total: 300, product_id: 9, produto_nome: 'Pastilha dianteira PST-1', notes: null };
  const comSaldo = (extra: Partial<Parameters<typeof ServiceOrderItemFormSheet>[0]>) => {
    vi.stubGlobal('fetch', vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ opcoes: [{ id: 9, nome: 'Pastilha dianteira', saldo: 8, preco: 150 }, { id: 10, nome: 'Pastilha traseira', saldo: 4, preco: 90 }] }) })));
    render(<ServiceOrderItemFormSheet serviceOrderId={7} item={item} open onOpenChange={vi.fn()} onSaved={vi.fn()} {...extra} />);
  };

  it('com a função peças, diz o que está livre e o que já é desta OS', async () => {
    comSaldo({ separaAntes: true, separado: 2 });
    expect(screen.getByText('2 separadas para esta OS. Sai do estoque quando é separada para a OS.')).toBeTruthy();
    fireEvent.click(campo('item-peca'));
    expect(await screen.findByText('8 livres, 2 separadas para esta OS')).toBeTruthy();
    expect(screen.getByText('4 em estoque')).toBeTruthy();
  });

  it('sem a função, o texto é o de sempre', async () => {
    comSaldo({});
    expect(screen.getByText('Sai do estoque quando o serviço for concluído.')).toBeTruthy();
    fireEvent.click(campo('item-peca'));
    expect(await screen.findByText('8 em estoque')).toBeTruthy();
  });
});

describe('UC-OSH-38 · a OS só diz enviado quando o link saiu', () => {
  const base: ApprovalInfo = { state: 'pending', total: 0, requested_at: '2026-12-24T21:33:00-03:00', decided_at: null, decision: null };
  const cartao = (approval: ApprovalInfo | null, temItens = true) =>
    render(<ApprovalGateCard approval={approval} cliente="Cliente Teste" temItens={temItens} encerrada={false} enviando={false} onEnviar={vi.fn()} />);

  it('sem celular, diz que não foi enviado e por quê', () => {
    cartao({ ...base, link_enviado_em: null, link_nao_saiu: 'o cliente não tem celular cadastrado' });
    expect(screen.getByRole('status').textContent).toContain('O link ainda não foi enviado: o cliente não tem celular cadastrado');
    expect(screen.queryByText(/Link enviado/)).toBeNull();
    expect(screen.getByRole('button', { name: 'Pedir o link de novo' })).toBeTruthy();
  });

  it('na fila, diz que falta a confirmação; confirmado, diz enviado', () => {
    cartao({ ...base, link_enviado_em: null, link_nao_saiu: null });
    expect(screen.getByText(/ainda não confirmou o envio/)).toBeTruthy();
    cleanup();
    cartao({ ...base, link_enviado_em: '2026-12-24T21:34:00-03:00', link_nao_saiu: null });
    expect(screen.getByText(/^Link enviado em/)).toBeTruthy();
  });

  it('pedir aprovação depende dos itens da OS, não da vistoria', () => {
    cartao(null);
    expect((screen.getByRole('button', { name: 'Pedir aprovação' }) as HTMLButtonElement).disabled).toBe(false);
    cleanup();
    cartao(null, false);
    expect((screen.getByRole('button', { name: 'Pedir aprovação' }) as HTMLButtonElement).disabled).toBe(true);
    expect(screen.getByText(/ao menos uma peça ou mão de obra/)).toBeTruthy();
  });
});

describe('UC-OCR-20 · cliente novo sem sair da OS', () => {
  it('cadastra, entra na lista e já fica escolhido', () => {
    const novo = vi.fn();
    const escolhido = vi.fn();
    render(<CampoCliente clientes={[]} valor="" onEscolher={escolhido} onNovo={novo} />);
    fireEvent.click(screen.getByTestId('os-cadastrar-cliente'));
    fireEvent.click(screen.getByText('gravar cliente'));
    expect(novo).toHaveBeenCalledWith({ id: 88, name: 'Cliente Novo' });
    expect(escolhido).toHaveBeenCalledWith('88');
  });
});

describe('UC-OGE-15 · peça do serviço pronto', () => {
  it('a busca da peça tem o seu espaço ao lado do tipo e da lixeira, e traz o preço', async () => {
    render(<ServicosProntos podeMexer />);
    fireEvent.click(await screen.findByRole('button', { name: 'Novo serviço' }));
    fireEvent.click(screen.getByRole('button', { name: 'Adicionar item' }));
    const busca = document.querySelector<HTMLElement>('[id^="sp-peca-"]')!;
    const tipo = screen.getByRole('combobox', { name: 'Tipo do item 2' });
    // O campo do design system ocupa 100% do contêiner: quem limita a largura é o contêiner, não ele.
    expect(tipo.className).not.toMatch(/\bw-44\b/);
    expect(tipo.parentElement!.className).toMatch(/shrink-0/);
    expect(busca.parentElement!.className).toMatch(/min-w-0 flex-1/);
    fireEvent.click(busca);
    fireEvent.click(await screen.findByText('Pastilha dianteira'));
    expect((screen.getByRole('textbox', { name: 'Valor do item 2' }) as HTMLInputElement).value).toBe('150,00');
  });
});

describe('UC-OSH-43 · a OS se explica sem conta de cabeça', () => {
  const item = { id: 3, tipo: 'peca' as const, descricao: 'Pastilha', quantidade: 2, valor_unitario: 150, valor_total: 270, product_id: null, notes: null };
  const os = (x: Partial<DetalheOs> = {}): DetalheOs => ({ id: 7, number: 'OS-00007', status: 'aberta', expected_completion: null, entered_at: null, completed_at: null, notes: null, vehicle: null, contact: null, items: [item], items_total: 270, ...x });

  it('o desconto do item aparece ao lado da conta, e item sem desconto fica como estava', () => {
    render(<PecasEServicos os={os({ items: [item, { ...item, id: 4, descricao: 'Filtro', valor_total: 300 }] })} onMudou={vi.fn()} />);
    expect(document.body.textContent).toMatch(/2 × R\$\s150,00 · desconto de R\$\s30,00/);
    expect(document.body.textContent?.match(/desconto de/g)).toHaveLength(1);
    expect(screen.getByRole('button', { name: /Adicionar item/ })).toBeTruthy();
  });

  it.each(['concluida', 'entregue', 'cancelada'])('OS %s não oferece mudar os itens', (status) => {
    render(<PecasEServicos os={os({ status })} onMudou={vi.fn()} />);
    expect(screen.queryByRole('button', { name: /Adicionar item|Editar item|Excluir item/ })).toBeNull();
    expect(screen.getByText('Pastilha')).toBeTruthy();
  });

  it('OS cancelada não fala de cobrança futura nem de nota a emitir; a aberta segue falando', () => {
    const cobranca = { situacao: 'sem_venda' as const, concluida: false, entregue: false, tem_cliente: true };
    const aba = (x: Partial<DetalheOs>) => render(<AbaAprovacao os={os({ cobranca, ...x })} enviando={false} onEnviar={vi.fn()} />);
    aba({});
    const aberta = document.body.textContent ?? '';
    expect(aberta).toContain('A cobrança nasce ao concluir o serviço.');
    expect(aberta).toMatch(/NF-e|NFS-e/);
    cleanup();
    aba({ status: 'cancelada' });
    expect(document.body.textContent).not.toMatch(/A cobrança nasce|NF-e|NFS-e/);
    cleanup();
    // Cancelada que chegou a cobrar continua mostrando a cobrança.
    aba({ status: 'cancelada', cobranca: { ...cobranca, situacao: 'aberta', titulo: 'R1', valor: 270, aberto: 270 } });
    expect(document.body.textContent).toMatch(/270,00/);
  });

  it('orçamento fechado não oferece levar o item da vistoria', () => {
    const itens: DviInlineItem[] = [{ id: 1, descricao: 'Freio dianteiro', categoria: 'freios', severity: 'critico' } as unknown as DviInlineItem];
    const { rerender } = render(<DviInlineEditor serviceOrderId={7} initialItems={itens} />);
    expect(screen.getByRole('button', { name: 'Levar Freio dianteiro ao orçamento' })).toBeTruthy();
    rerender(<DviInlineEditor serviceOrderId={7} initialItems={itens} orcamentoFechado />);
    expect(screen.queryByRole('button', { name: /ao orçamento/ })).toBeNull();
    expect(screen.getByDisplayValue('Freio dianteiro')).toBeTruthy();
  });

  it('retorno em garantia mostra total zero; só a OS sem item está a orçar', () => {
    render(<FatosDaOs os={os({ items_total: 0 })} modo="pagina" />);
    expect(document.body.textContent).toMatch(/R\$\s0,00/);
    cleanup();
    render(<FatosDaOs os={os({ items: [], items_total: 0 })} modo="pagina" />);
    expect(screen.getByText('A orçar')).toBeTruthy();
  });

  it('a quantidade inteira abre sem casas decimais', () => {
    form();
    expect(campo('item-quantidade').value).toBe('1');
    fireEvent.focus(campo('item-quantidade'));
    fireEvent.change(campo('item-quantidade'), { target: { value: '1,5' } });
    fireEvent.blur(campo('item-quantidade'));
    expect(campo('item-quantidade').value).toBe('1,500');
  });

  it('o rótulo gravado no fluxo sai em português de tela', () => {
    expect(rotuloDaAcao('Cliente aprovou — pedir peças')).toBe('Cliente aprovou: pedir peças');
    expect(rotuloDaAcao('Enviar orçamento pra aprovação')).toBe('Enviar orçamento para aprovação');
  });

  it('dois clientes de mesmo nome se distinguem pela cidade e pelo celular', () => {
    render(<CampoCliente clientes={[{ id: 1, name: 'Cliente Teste', detalhe: 'Tubarão · celular final 0001' }, { id: 2, name: 'Cliente Teste', detalhe: 'Laguna' }]} valor="1" onEscolher={vi.fn()} />);
    expect(campo('contact_id').textContent).toContain('Cliente Teste · Tubarão · celular final 0001');
    fireEvent.click(campo('contact_id'));
    expect(screen.getByText('Laguna')).toBeTruthy();
  });
});
