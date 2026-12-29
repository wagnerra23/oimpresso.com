// Telas das funções da oficina ligadas por empresa: ações, notas do item, Gestão e páginas do cliente.
// Nomes, placas e valores fictícios.
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { ReactNode } from 'react';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href }: { children: ReactNode; href: string }) => <a href={href}>{children}</a>,
  router: { reload: vi.fn(), post: vi.fn(), on: () => () => undefined },
  usePage: () => ({ url: '/oficina-auto/gestao', props: {} }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <div>{children}</div> }));
vi.mock('@/Components/shared/ModuleTabs', () => ({ default: () => null }));

import AcompanhamentoPublico from '@/Pages/OficinaAuto/AcompanhamentoPublico';
import FrotaPublica from '@/Pages/OficinaAuto/FrotaPublica';
import Gestao from '@/Pages/OficinaAuto/Gestao';
import AcaoDialog from '@/Pages/OficinaAuto/_components/recursos/AcaoDialog';
import { acoesDaOs, acoesDoItem } from '@/Pages/OficinaAuto/_components/recursos/acoesDaOs';
import AvisosDaAbertura from '@/Pages/OficinaAuto/_components/recursos/AvisosDaAbertura';
import { paraEnviar } from '@/Pages/OficinaAuto/_components/recursos/campos';
import { AcoesDasPecas, SecoesDaCobranca, SecoesDoServico } from '@/Pages/OficinaAuto/_components/recursos/RecursosDaOs';
import { eventoEmPalavras, notasDoItem } from '@/Pages/OficinaAuto/_components/recursos/textos';
import type { FichaDoItem, RecursosDaOs } from '@/Pages/OficinaAuto/_components/recursos/tipos';
import { mesesAte } from '@/Pages/OficinaAuto/_components/gestao/meses';
import type { DetalheOs } from '@/Pages/OficinaAuto/ServiceOrders/_components/detalhe/tipos';

const ficha: FichaDoItem = {
  origem: null, condicao: null, seguranca: false, fornecedor_id: null, custo_previsto: null, custo: null, previsto_para: null, recebido_em: null, mecanico_id: null, minutos_previstos: null,
  garantia_dias: null, garantia_km: null, casco_valor: null, casco_devolvido_em: null, peca_velha: null, retirada_por: null, retirada_em: null, posicao: null, numero_serie: null, reservado_qtd: 0, cobrado_em: null, defeito_em: null,
};
const peca = { id: 1, tipo: 'peca' as const, descricao: 'Pastilha', quantidade: 2, valor_unitario: 50, valor_total: 100, product_id: 9, notes: null };
const mao = { id: 2, tipo: 'mao_obra' as const, descricao: 'Troca', quantidade: 1, valor_unitario: 80, valor_total: 80, product_id: null, notes: null };
const os = (x: Partial<DetalheOs> = {}): DetalheOs => ({ id: 7, number: 'OS-00007', status: 'aberta', expected_completion: null, entered_at: null, completed_at: null, notes: null, vehicle: null, contact: { id: 3, name: 'Cliente Teste' }, items: [peca, mao], items_total: 180, ...x });
const d = (x: Partial<RecursosDaOs> = {}): RecursosDaOs => ({
  recursos: ['controle', 'orcamento', 'pecas', 'entrega', 'garantia', 'equipe', 'cobranca', 'frota', 'unidades', 'acompanhamento'], gerente: true, fechada: false, eu: 5, ve_valores: true, cliente_id: 3, versao: 'abc', padrao_garantia_dias: 90,
  ficha: { location_id: null, consultor_id: null, objetos_deixados: null, horimetro: null, pedido_cliente: null, deixado_por: null, retirado_por: null, retirada_autorizada_por: null, desconto_valor: null, desconto_motivo: null, seguradora_id: null, franquia: null, taxa_cartao_pct: null, qualidade_por: null, qualidade_em: null, pronto_avisado_em: null, socorro_local: null, socorro_km: null, socorro_saida: null, socorro_chegada: null },
  itens: [{ id: 1, ficha }, { id: 2, ficha }], eventos: [], andamento: [], nomes: { pessoas: { 5: 'Ana', 6: 'Rui' }, contatos: {}, unidade: null }, ...x,
});

const respostas: Record<string, unknown> = {};
const pedidos: Array<{ url: string; metodo: string; corpo: unknown }> = [];
let recusa: { status: number; json: unknown } | null = null;
beforeEach(() => {
  pedidos.length = 0; recusa = null;
  for (const k of Object.keys(respostas)) delete respostas[k];
  vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
  Element.prototype.scrollIntoView = vi.fn();
  Element.prototype.hasPointerCapture = vi.fn();
  vi.stubGlobal('fetch', vi.fn(async (url: string, o?: { method?: string; body?: string }) => {
    pedidos.push({ url, metodo: o?.method ?? 'GET', corpo: o?.body ? JSON.parse(o.body) : null });
    if (recusa) return { ok: false, status: recusa.status, json: async () => recusa?.json };
    const chave = Object.keys(respostas).find((k) => url.includes(k));
    return { ok: true, status: 200, json: async () => (chave ? respostas[chave] : { ok: true, msg: 'Feito.' }) };
  }));
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('UC-OSH-43 · a OS se explica sozinha', () => {
  const lucro = { receita: 440, pecas: 0, terceiros: 0, mao_de_obra: 0, cartao: 0, comissao: 0, recuperado: 0, lucro: 440, margem_pct: 100 };
  it('OS cancelada não mostra lucro, e o tempo parado diz o que esperava', () => {
    render(<SecoesDaCobranca os={os({ status: 'cancelada' })} d={d({ fechada: true, lucro: { ...lucro, sem_custo: [], falta_na_mao_de_obra: null } })} abrir={vi.fn()} />);
    expect(screen.queryByText('Lucro desta OS')).toBeNull();
    cleanup();
    render(<SecoesDoServico os={os()} d={d({ aprovacao: 'pendente', parada: { aprovacao: 5, peca: 0, box: 4 } })} abrir={vi.fn()} />);
    expect(screen.getByText('esperando aprovação 5 h, na recepção 4 h')).toBeTruthy();
  });

  it('faltando gasto, não chama de lucro nem mostra percentual, e não repete a peça', () => {
    const { rerender } = render(<SecoesDaCobranca os={os()} d={d({ lucro: { ...lucro, sem_custo: ['Lona', 'Lona', 'Filtro'], falta_na_mao_de_obra: null } })} abrir={vi.fn()} />);
    expect(screen.getByText('Sobra até aqui')).toBeTruthy();
    expect(document.body.textContent).not.toContain('100%');
    expect(document.body.textContent).toContain('Lona, Filtro.');
    rerender(<SecoesDaCobranca os={os()} d={d({ lucro: { ...lucro, sem_custo: [], falta_na_mao_de_obra: null } })} abrir={vi.fn()} />);
    expect(document.body.textContent).toContain('100%');
  });

  it('a entrega mostra o teste de rua, a garantia leva à OS do retorno e o contrato sem limite diz que sempre pede aprovação', () => {
    const evento = (id: number, tipo: string, dados: Record<string, unknown>) => ({ id, tipo, dados, user_id: 5, created_at: '2026-12-25 01:02:00' });
    render(<SecoesDoServico os={os({ status: 'concluida' })} abrir={vi.fn()} d={d({ fechada: true, aprovacao: 'sem_limite', eventos: [evento(1, 'teste_de_rua', { rodou: 5 }), evento(2, 'retorno', { os: 119, tipo: 'garantia' })] })} />);
    expect(screen.getByText('5 km em 25/12 às 01:02')).toBeTruthy();
    expect(screen.getByRole('link', { name: 'OS #119' }).getAttribute('href')).toBe('/oficina-auto/ordens-servico/119');
    expect(screen.getByText('Sempre pede aprovação')).toBeTruthy();
  });
});

describe('Diálogo das ações', () => {
  it('campo em branco vai nulo, escolha vai o id e campo escondido não vai', () => {
    expect(paraEnviar([
      { nome: 'a', rotulo: '', tipo: 'texto' }, { nome: 'b', rotulo: '', tipo: 'inteiro' }, { nome: 'c', rotulo: '', tipo: 'busca' }, { nome: 'i', rotulo: '', tipo: 'itens' }, { nome: 'x', rotulo: '', tipo: 'texto', se: () => false },
    ], { a: '', b: '12', c: { id: 4, nome: 'Ana' }, i: ['1', '2'], x: 'não' })).toEqual({ a: null, b: 12, c: 4, i: [1, 2] });
  });

  it('a recusa do servidor aparece no diálogo e o que foi digitado fica', async () => {
    const onFeito = vi.fn();
    render(<AcaoDialog acao={{ titulo: 'Desconto', confirmar: 'Aplicar', url: 'x', campos: [{ nome: 'motivo', rotulo: 'Motivo', tipo: 'texto', obrigatorio: true }] }} onFechar={vi.fn()} onFeito={onFeito} />);
    expect(screen.getByRole('button', { name: 'Aplicar' })).toHaveProperty('disabled', true);
    fireEvent.change(screen.getByLabelText('Motivo'), { target: { value: 'Cliente antigo' } });
    recusa = { status: 422, json: { message: 'Acima do limite: peça ao gerente.' } };
    fireEvent.click(screen.getByRole('button', { name: 'Aplicar' }));
    expect((await screen.findByRole('alert')).textContent).toBe('Acima do limite: peça ao gerente.');
    expect(screen.getByLabelText<HTMLInputElement>('Motivo').value).toBe('Cliente antigo');
    expect(onFeito).not.toHaveBeenCalled();
    recusa = null;
    fireEvent.click(screen.getByRole('button', { name: 'Aplicar' }));
    await waitFor(() => expect(onFeito).toHaveBeenCalledOnce());
    expect(pedidos.at(-1)).toEqual({ url: '/oficina-auto/x', metodo: 'POST', corpo: { motivo: 'Cliente antigo' } });
  });
});

describe('OS com as funções ligadas', () => {
  it('UC-OSH-33 · a nota do item põe primeiro o que pede atenção', () => {
    const x = d({ faltas: [{ item: 1, descricao: 'Pastilha', faltou: 2 }], tempos: [{ item: 2, previsto: 60, feito: 95, estourou: true, rodando: false }], andamento: [{ item: 2, user_id: 6, inicio: '' }] });
    expect(notasDoItem(peca, { ...ficha, condicao: 'original' }, x)).toEqual({ alerta: ['faltam 2 no estoque'], normal: ['original'] });
    expect(notasDoItem(mao, ficha, x)).toEqual({ alerta: ['1 h 35 min de 1 h'], normal: ['em andamento: Rui'] });
    const pedida = { ...ficha, origem: 'encomenda' as const, previsto_para: '2026-12-20' };
    expect(notasDoItem(peca, pedida, x, new Date(2026, 11, 24)).alerta).toEqual(['era para 20/12']);
    expect(notasDoItem(peca, pedida, x, new Date(2026, 11, 18)).normal).toEqual(['chega em 20/12']);
  });

  it('UC-OSH-50 · a nota diz quanto está separado, a falta da encomenda que já chegou e o custo acima do orçado', () => {
    const falta = d({ faltas: [{ item: 1, descricao: 'Pastilha', faltou: 1 }] });
    const chegou = { ...ficha, origem: 'encomenda' as const, recebido_em: '2026-12-20 10:00:00' };
    expect(notasDoItem(peca, { ...ficha, reservado_qtd: '2.0000' }, d()).normal).toEqual(['separada']);
    expect(notasDoItem(peca, { ...chegou, reservado_qtd: '1.0000' }, falta)).toEqual({ alerta: ['faltam 1 no estoque'], normal: ['chegou em 20/12', '1 de 2 separadas'] });
    expect(notasDoItem(peca, { ...chegou, recebido_em: null }, falta).alerta).toEqual([]); // ainda por chegar: a falta é esperada
    const caro = { ...chegou, custo_previsto: '60.0000', custo: '85.5000' };
    expect(notasDoItem(peca, caro, d()).alerta).toEqual(['custou acima do orçado']);
    expect(notasDoItem(peca, { ...caro, custo: '60.0000' }, d()).alerta).toEqual([]);
    expect(notasDoItem(peca, caro, d({ fechada: true })).alerta).toEqual([]);
  });

  it('UC-OSH-47 · OS cancelada pela etapa não oferece separar peças', () => {
    const { rerender } = render(<AcoesDasPecas os={os()} d={d()} abrir={vi.fn()} />);
    expect(screen.getByRole('button', { name: 'Separar peças' })).toBeTruthy();
    rerender(<AcoesDasPecas os={os({ current_stage: { key: 'cancelado', name: 'Cancelado', final: true } })} d={d()} abrir={vi.fn()} />);
    expect(screen.queryByRole('button', { name: 'Separar peças' })).toBeNull();
  });

  it('UC-OSH-33 · o menu do item segue o trabalho e a função ligada', () => {
    const nomes = (x: RecursosDaOs, i = mao, f = ficha) => acoesDoItem(7, i, f, x).map((a) => a.rotulo);
    expect(nomes(d({ gerente: false }))).toEqual(['Detalhes', 'Começar']);
    expect(nomes(d({ gerente: false, andamento: [{ item: 2, user_id: 5, inicio: '' }] }))).toEqual(['Detalhes', 'Pausar', 'Terminar']);
    expect(nomes(d({ fechada: true }))).toEqual(['Estornar comissão']);
    expect(nomes(d({ recursos: ['controle'] }), peca as never)).toEqual([]);
    expect(nomes(d(), peca as never, { ...ficha, origem: 'encomenda', casco_valor: 30 })).toEqual(['Detalhes', 'Peça chegou', 'Ligar à compra', 'Entregue ao mecânico', 'Casco devolvido', 'Veio com defeito']);
  });

  it('salvar os detalhes manda só o que mudou', () => {
    const detalhes = acoesDoItem(7, peca, ficha, d())[0]!.acao;
    const inicial = Object.fromEntries((detalhes.campos ?? []).map((c) => [c.nome, c.inicial ?? null]));
    expect(detalhes.corpo?.(inicial)).toEqual({});
    expect(detalhes.corpo?.({ ...inicial, garantia_dias: '180', condicao: 'original' })).toEqual({ garantia_dias: 180, condicao: 'original' });
  });

  it('UC-OSH-34 · aprovação de parte: item de segurança recusado pede quem está ciente', () => {
    const x = d({ itens: [{ id: 1, ficha: { ...ficha, seguranca: 1 } }, { id: 2, ficha }] });
    const a = acoesDaOs(os(), x).aprovar;
    const ciencia = a.campos.find((c) => c.nome === 'ciencia');
    expect(ciencia?.se?.({ itens: ['1', '2'] })).toBe(false);
    expect(ciencia?.se?.({ itens: ['2'] })).toBe(true);
    expect(a.corpo({ nome: 'Zé', meio: 'balcao', itens: ['1', '2'] })).toEqual({ nome: 'Zé', meio: 'balcao', contact_id: null, itens: null, ciencia: null });
    expect(a.corpo({ nome: 'Zé', meio: 'balcao', itens: ['2'], ciencia: 'Zé' })).toEqual({ nome: 'Zé', meio: 'balcao', contact_id: null, itens: [2], ciencia: 'Zé' });
  });

  it('UC-OSH-35 · cada seção só aparece com a função dela, e quem não é gerente não libera nem reabre', () => {
    const { rerender } = render(<SecoesDoServico os={os()} d={d({ recursos: ['controle'] })} abrir={vi.fn()} />);
    expect(screen.queryByRole('heading')).toBeNull();
    const pronta = os({ status: 'concluida' });
    rerender(<SecoesDoServico os={pronta} d={d({ fechada: true, falta_receber: 100, garantias: [] })} abrir={vi.fn()} />);
    expect(screen.getByRole('button', { name: 'Liberar sem receber' })).toBeTruthy();
    expect(screen.getByText(/100,00/)).toBeTruthy();
    rerender(<SecoesDoServico os={pronta} d={d({ fechada: true, falta_receber: 100, gerente: false, ve_valores: false })} abrir={vi.fn()} />);
    expect(screen.queryByRole('button', { name: 'Liberar sem receber' })).toBeNull();
    expect(screen.queryByText(/100,00/)).toBeNull();
    rerender(<SecoesDaCobranca os={pronta} d={d({ fechada: true, gerente: false })} abrir={vi.fn()} />);
    expect(screen.queryByRole('button', { name: 'Reabrir OS' })).toBeNull();
    rerender(<SecoesDaCobranca os={pronta} d={d({ fechada: true })} abrir={vi.fn()} />);
    expect(screen.getByRole('button', { name: 'Reabrir OS' })).toBeTruthy();
  });

  it('o histórico fala como gente e esconde valor de quem não pode ver', () => {
    const e = (tipo: string, dados: Record<string, unknown>) => ({ id: 1, tipo, dados, user_id: 5, created_at: '2026-12-24 10:00:00' });
    expect(eventoEmPalavras(e('teste_de_rua', { rodou: 12, obs: null }), true)).toEqual({ titulo: 'Teste de rua de 12 km', detalhe: undefined });
    expect(eventoEmPalavras(e('desconto', { valor: 20, motivo: 'Cliente antigo' }), false)).toEqual({ titulo: 'Desconto', detalhe: 'Cliente antigo' });
    expect(eventoEmPalavras(e('aprovacao', { nome: 'Zé', meio: 'telefone', total: 180 }), true).titulo).toBe('Zé aprovou por telefone');
  });
});

describe('Nova OS', () => {
  it('UC-OCR-10 · mostra os avisos do carro e do cliente escolhidos', async () => {
    respostas['avisos-da-abertura'] = { avisos: [{ tipo: 'divida', texto: 'Cliente com contas vencidas.' }] };
    render(<AvisosDaAbertura veiculo="4" cliente="" km="" />);
    expect(await screen.findByText('Cliente com contas vencidas.')).toBeTruthy();
    expect(pedidos[0]?.url).toBe('/oficina-auto/avisos-da-abertura?vehicle_id=4');
  });
});

describe('Gestão', () => {
  const abas = () => screen.queryAllByTestId(/^gestao-/).map((b) => b.textContent);
  const tela = (x: Partial<Parameters<typeof Gestao>[0]> = {}) => render(<Gestao recursos={['pecas', 'equipe']} gerente ve_valores ve_unidades hoje="2026-12-24" {...x} />);

  it('UC-OGE-02 · mostra só as partes das funções ligadas e do que a pessoa pode ver', async () => {
    Object.assign(respostas, { encomendas: { encomendas: [] }, 'fila?': { fila: [] }, tempos: { tempos: [] } });
    tela();
    expect(abas()).toEqual(['Hoje', 'Peças', 'Equipe', 'Números', 'Ajustes']);
    expect(await screen.findByText('Ninguém esperando.')).toBeTruthy();
    cleanup();
    tela({ gerente: false, ve_valores: false });
    expect(abas()).toEqual(['Hoje', 'Peças', 'Equipe']);
    cleanup();
    tela({ recursos: ['acompanhamento'], gerente: false });
    expect(screen.getByText(/aparecem dentro de cada OS/)).toBeTruthy();
  });

  it('UC-OGE-07 · a parte que não carrega diz por quê e deixa tentar de novo', async () => {
    recusa = { status: 500, json: {} };
    tela({ recursos: ['entrega'] });
    const alerta = await screen.findByRole('alert');
    expect(alerta.textContent).toContain('O servidor não respondeu');
    recusa = null;
    respostas['carros-parados'] = { parados: [{ os: 9, placa: 'TST1A23', cliente: 'Cliente Teste', mobile: null, completed_at: '2026-12-10', dias: 14 }] };
    fireEvent.click(within(alerta).getByRole('button', { name: 'Tentar de novo' }));
    expect(await screen.findByText('14 dias')).toBeTruthy();
  });

  it('UC-OGE-08 · serviço pronto: monta com peça e mão de obra e soma o total', async () => {
    respostas['servicos'] = { servicos: [] };
    tela({ recursos: ['orcamento'], gerente: false });
    expect(await screen.findByText(/Nenhum serviço pronto/)).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Novo serviço' }));
    fireEvent.change(screen.getByLabelText('Nome'), { target: { value: 'Troca de óleo' } });
    fireEvent.change(screen.getByLabelText('Descrição do item 1'), { target: { value: 'Mão de obra' } });
    const valor = screen.getByLabelText('Valor do item 1');
    fireEvent.focus(valor); fireEvent.change(valor, { target: { value: '80,50' } }); fireEvent.blur(valor);
    expect(screen.getByText(/80,50/)).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Salvar serviço' }));
    await waitFor(() => expect(pedidos.some((p) => p.metodo === 'POST')).toBe(true));
    expect(pedidos.find((p) => p.metodo === 'POST')?.corpo).toMatchObject({ nome: 'Troca de óleo', minutos: null, ativo: true, itens: [{ tipo: 'mao_obra', descricao: 'Mão de obra', quantidade: 1, valor_unitario: 80.5, product_id: null }] });
  });

  it('os meses da fatura atravessam o ano', () => {
    expect(mesesAte('2027-02-03').map((m) => m.valor)).toEqual(['2027-02', '2027-01', '2026-12', '2026-11', '2026-10', '2026-09']);
  });
});

describe('Páginas do cliente', () => {
  it('UC-OAC-02 · mostra a etapa atual e a previsão; pronto muda o recado', () => {
    const base = { numero: 'OS-00007', placa: 'TST1A23', oficina: 'Oficina Exemplo', etapa: 'Execução', etapas: [{ nome: 'Recepção', atual: false }, { nome: 'Execução', atual: true }, { nome: 'Pronto', atual: false }], previsao: '26/12/2026 17:00', pronto: false };
    const { rerender } = render(<AcompanhamentoPublico os={base} />);
    expect(screen.getByText('26/12/2026 17:00')).toBeTruthy();
    expect(screen.getAllByRole('listitem').map((l) => l.textContent)).toEqual(['Recepção, feita', 'Execução, agora', 'Pronto, ainda não']);
    rerender(<AcompanhamentoPublico os={{ ...base, pronto: true }} />);
    expect(screen.getByText('Pronto para retirar')).toBeTruthy();
    rerender(<AcompanhamentoPublico os={null} />);
    expect(screen.getByText('Este link não vale mais')).toBeTruthy();
  });

  it('UC-OFR-02 · o gestor filtra por carro e contesta uma OS', async () => {
    const o = { situacao: 'Concluída', concluida: '2026-12-10', documento: null, contestada: false };
    render(<FrotaPublica frota={{ cliente: 'Frota Exemplo', carros: [{ id: 1, placa: 'TST1A23', vencidos: ['Troca de óleo'] }, { id: 2, placa: 'TST4B56', vencidos: [] }], ordens: [{ ...o, os: 7, placa: 'TST1A23', valor: 180 }, { ...o, os: 8, placa: 'TST4B56', valor: 90, contestada: true }] }} />);
    expect(screen.getByText('Vencido: Troca de óleo')).toBeTruthy();
    expect(screen.getByText('Contestada')).toBeTruthy();
    fireEvent.click(screen.getAllByRole('button', { name: 'Ver OS' })[0]!);
    expect(screen.queryByText('OS 8')).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Contestar' }));
    fireEvent.change(screen.getByLabelText('Seu nome'), { target: { value: 'Gestor' } });
    fireEvent.change(screen.getByLabelText('Por que você não concorda'), { target: { value: 'Peça repetida' } });
    fireEvent.click(screen.getByRole('button', { name: 'Enviar contestação' }));
    await waitFor(() => expect(pedidos.at(-1)?.corpo).toEqual({ acao: 'contestar', id: 7, texto: 'Peça repetida', quem: 'Gestor' }));
  });
});
