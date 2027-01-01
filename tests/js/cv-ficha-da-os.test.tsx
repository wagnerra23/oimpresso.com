// @covers-us US-COMVIS-020
// @covers-us US-COMVIS-081
// @covers-us US-COMVIS-082
/**
 * A ficha e a lista de OS depois do percurso da gráfica (24/12/2026). Contrato: Ordem.casos.md UC-CVFIC-01..16. O que NÃO prova:
 * as regras do servidor (OsDaCalculadoraContratoTest, SaldoDaOsContratoTest).
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import type { ReactNode } from 'react';

const recarga = vi.hoisted(() => ({ segura: null as null | (() => void), vezes: 0, espera: false }));
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: ReactNode }) => children,
  Link: ({ children, href }: { children?: ReactNode; href?: string }) => <a href={href}>{children}</a>,
  router: { get: vi.fn(), visit: vi.fn(), reload: (o?: { onFinish?: () => void }) => { recarga.vezes++; if (recarga.espera) recarga.segura = () => o?.onFinish?.(); else o?.onFinish?.(); } },
  usePage: () => ({ props: { shell: { menu: [] } }, url: '/comunicacao-visual/ordens/7' }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children?: ReactNode }) => <div>{children}</div> }));

import Ordem, { Producao } from '@/Pages/ComunicacaoVisual/Ordem';
import Ordens from '@/Pages/ComunicacaoVisual/Ordens';
import type { Mudancas } from '@/Pages/ComunicacaoVisual/_components/MudancasDaOs';
import { SaldoDaOs } from '@/Pages/ComunicacaoVisual/_components/NaOrdem';
import { Veiculo } from '@/Pages/ComunicacaoVisual/_components/Veiculo';

type Resposta = { status?: number; corpo: unknown };
const servidor = (f: (url: string, init: RequestInit) => Resposta) => {
  const g = vi.fn(async (url: string, init: RequestInit = {}) => { const r = f(url, init); return new Response(JSON.stringify(r.corpo), { status: r.status ?? 200, headers: { 'Content-Type': 'application/json' } }); });
  vi.stubGlobal('fetch', g);
  return g;
};
const corpo = (g: ReturnType<typeof servidor>, n: number) => JSON.parse(String(g.mock.calls[n]![1]!.body));
const contrato = (id: string) => document.querySelector(`[data-contract="${id}"]`) as HTMLElement | null;
const saldo = (x: object = {}) => ({ total: '332.00', a_mais: '0.00', recebido: '166.00', saldo: '166.00', devolver: '0.00', cancelada: false, faturada: false, vira_venda: false, sugerido: '166.00', formas: { cash: 'Dinheiro' }, recebimentos: [], ...x });

const m = (x: Partial<Mudancas> = {}, ligado: Record<string, boolean> = {}): Mudancas => ({ ligado, historico: [], versao_aberta: null, terceiros: [], fornecedores: [], saldo: [], entregas: [], prateleira: null, pendencias: [], ...x });
const os = { id: 7, numero: 'OS-7', etapa: 'arte', proximas: ['producao'], inicio: null, prazo: null, concluida_em: null, observacoes: null, cliente: 'Ótica' };
const peca = (x: object = {}) => ({ id: 1, orcamento_item_id: 1, descricao: 'Faixa', material: 'Lona', largura_m: 3, altura_m: 1, quantidade: 2, area_m2: 6, observacoes: null, acabamentos: [], ...x });
const abrir = (mud: Mudancas | undefined, x: Partial<Parameters<typeof Ordem>[0]> = {}) => render(
  <Ordem os={os} orcamento={null} venda={null} itens={[peca()]} arquivos={[]} instalacoes={[]} apontamentos={[]} meuApontamento={null} podeAvancar podeAgendar podeApontar podeAnexar podeMudarPedido mudancas={mud} {...x} />,
);

afterEach(() => { cleanup(); vi.unstubAllGlobals(); vi.restoreAllMocks(); Object.assign(recarga, { segura: null, vezes: 0, espera: false }); });

it('UC-CVBXA-11 a peça diz o material previsto e o motivo, com o número do servidor', () => {
  abrir(m({ consumo: { saiu: [], pecas: [{ id: 1, m2: 5.954, motivo: '2 chapas inteiras' }], sem_estoque: [] } }));
  expect(contrato('pecas')!.textContent).toContain('Material previsto do estoque: 5,954 m² (2 chapas inteiras)');
  cleanup();
  abrir(m());
  expect(contrato('pecas')!.textContent).not.toContain('Material previsto');
});

describe('arte na ficha', () => {
  const falta = { arte: null, sinal: null, falta: ['arte'] };

  it('UC-CVFIC-01 anexa, troca e pergunta antes de remover; encerrada não oferece', async () => {
    const g = servidor(() => ({ status: 201, corpo: [] }));
    const { unmount } = abrir(m(), { arquivos: [{ id: 4, nome: 'arte.pdf', url: '/a' }] });
    const pdf = new File(['x'], 'nova.pdf', { type: 'application/pdf' });
    fireEvent.change(screen.getByLabelText('Anexar arquivo'), { target: { files: [pdf] } });
    await waitFor(() => expect(g).toHaveBeenCalledTimes(1));
    expect([g.mock.calls[0]![0], (g.mock.calls[0]![1]!.body as FormData).get('troca')]).toEqual(['/comunicacao-visual/api/os/7/arquivos', null]);
    await waitFor(() => expect((screen.getByLabelText('Trocar arte.pdf') as HTMLInputElement).disabled).toBe(false));
    fireEvent.change(screen.getByLabelText('Trocar arte.pdf'), { target: { files: [pdf] } });
    await waitFor(() => expect((g.mock.calls[1]?.[1]?.body as FormData | undefined)?.get('troca')).toBe('4'));
    await waitFor(() => expect((screen.getByRole('button', { name: 'Remover arte.pdf' }) as HTMLButtonElement).disabled).toBe(false));
    fireEvent.click(screen.getByRole('button', { name: 'Remover arte.pdf' }));
    expect(g).toHaveBeenCalledTimes(2);
    fireEvent.click(within(await screen.findByRole('alertdialog')).getByRole('button', { name: 'Remover' }));
    await waitFor(() => expect([g.mock.calls[2]![0], g.mock.calls[2]![1]!.method]).toEqual(['/comunicacao-visual/api/os/7/arquivos/4', 'DELETE']));
    unmount();
    abrir(m(), { os: { ...os, etapa: 'concluida', proximas: [] }, arquivos: [{ id: 4, nome: 'arte.pdf', url: '/a' }] });
    expect(screen.queryByLabelText('Anexar arquivo')).toBeNull();
    expect(screen.queryByRole('button', { name: /Remover/ })).toBeNull();
  });

  it('UC-CVFIC-02 sem arquivo pede como foi aprovada; com aviso grave lista os avisos antes', async () => {
    const g = servidor(() => ({ corpo: {} }));
    const { unmount } = abrir(m({ liberacao: falta }));
    fireEvent.change(screen.getByLabelText('Quem do cliente aprovou a arte'), { target: { value: 'Ana' } });
    const registrar = () => screen.getByRole('button', { name: 'Registrar aprovação' }) as HTMLButtonElement;
    expect(registrar().disabled).toBe(true);
    fireEvent.change(screen.getByLabelText('Como a arte foi aprovada fora do sistema'), { target: { value: 'Impressa na loja' } });
    fireEvent.click(registrar());
    await waitFor(() => expect(corpo(g, 0)).toEqual({ quem: 'Ana', fora: 'Impressa na loja' }));
    unmount();
    abrir(m({ liberacao: falta, arquivos_conferidos: { 4: { situacao: 'aviso', avisos: ['Fora de proporção.', 'Cor RGB.'], graves: ['Fora de proporção.'] } } }), { arquivos: [{ id: 4, nome: 'arte.jpg', url: '/a' }] });
    fireEvent.change(screen.getByLabelText('Quem do cliente aprovou a arte'), { target: { value: 'Ana' } });
    fireEvent.click(registrar());
    const d = await screen.findByRole('alertdialog');
    expect(d.textContent).toContain('A arte tem 1 aviso');
    expect(d.textContent).toContain('arte.jpg: Fora de proporção.');
    expect(g).toHaveBeenCalledTimes(1);
    fireEvent.click(within(d).getByRole('button', { name: 'Aprovar assim mesmo' }));
    await waitFor(() => expect(corpo(g, 1)).toEqual({ quem: 'Ana', ciente: true }));
  });

  it('UC-CVFIC-03 serviço de chamado não mostra a arte como pendência', () => {
    abrir(m({ liberacao: { arte: null, sem_arte: true, sinal: null, falta: [] } }));
    expect(contrato('para-produzir')).toBeNull();
  });
});

describe('seguir com pendência', () => {
  const pergunta = { status: 422, corpo: { message: 'Faltam R$ ' + '166,00 desta OS. Entregar assim mesmo?', confirmar: true } };

  it('UC-CVFIC-04 na ficha: diz quanto falta, e só entrega depois do sim', async () => {
    const g = servidor((_, i) => (JSON.parse(String(i.body)).mesmo_assim ? { corpo: {} } : pergunta));
    abrir(m(), { os: { ...os, etapa: 'entrega', proximas: ['instalacao', 'concluida'] } });
    fireEvent.click(screen.getByRole('button', { name: 'Marcar entregue' }));
    const d = await screen.findByRole('alertdialog');
    expect(d.textContent).toContain('Faltam R$ ' + '166,00 desta OS.');
    expect(contrato('erro')).toBeNull();
    expect(recarga.vezes).toBe(0);
    fireEvent.click(within(d).getByRole('button', { name: 'Entregar assim mesmo' }));
    await waitFor(() => expect(corpo(g, 1)).toEqual({ etapa: 'concluida', mesmo_assim: true }));
    await waitFor(() => expect(recarga.vezes).toBe(1));
  });

  it('UC-CVFIC-04 na lista: a mesma pergunta', async () => {
    const g = servidor((_, i) => (JSON.parse(String(i.body)).mesmo_assim ? { corpo: {} } : pergunta));
    render(<Ordens podeAvancar ordens={[{ ...os, etapa: 'entrega', proximas: ['concluida'], orcamento: null }]} />);
    fireEvent.click(screen.getByRole('button', { name: 'Marcar entregue' }));
    fireEvent.click(within(await screen.findByRole('alertdialog')).getByRole('button', { name: 'Entregar assim mesmo' }));
    await waitFor(() => expect(corpo(g, 1)).toEqual({ etapa: 'concluida', mesmo_assim: true }));
  });

  it('UC-CVFIC-14 a etapa que seria recusada fica travada com o motivo; com instalação vendida o destaque é instalar', () => {
    abrir(m(), { os: { ...os, etapa: 'entrega', proximas: ['instalacao', 'concluida'], vai_instalar: true }, travas: { concluida: 'A OS-7 tem instalação em aberto.' } });
    const entregar = screen.getByRole('button', { name: 'Marcar entregue' }) as HTMLButtonElement;
    expect([entregar.disabled, entregar.dataset.variant, screen.getByRole('button', { name: 'Mandar para Instalação' }).dataset.variant]).toEqual([true, 'outline', 'default']);
    expect(screen.getByText('A OS-7 tem instalação em aberto.')).toBeTruthy();
  });

  it('UC-CVFIC-17 na etapa Instalação sem ninguém marcado o destaque é agendar; com ida marcada, some', () => {
    const naRua = { ...os, etapa: 'instalacao', proximas: ['concluida'], vai_instalar: true };
    const variante = (n: string) => screen.getByRole('button', { name: n }).dataset.variant;
    const { unmount } = abrir(m(), { os: naRua });
    const agendar = screen.getAllByRole('link', { name: 'Agendar instalação' })[0]!;
    expect([agendar.dataset.variant ?? 'default', agendar.getAttribute('href'), variante('Marcar entregue')]).toEqual(['default', '/comunicacao-visual/agenda?os=7', 'outline']);
    unmount();
    abrir(m(), { os: naRua, instalacoes: [{ id: 1, inicio: '2026-12-28T09:00:00-03:00', fim: null, status: 'agendada', veiculo: null, quem: null, faltou: null }] as never });
    expect([screen.getAllByRole('link', { name: 'Agendar instalação' }).length, variante('Marcar entregue')]).toEqual([1, 'default']);
  });

  it('UC-CVENV-11 começar o trabalho avisa que o veículo ainda espera a vistoria; assinada, não', () => {
    const v = (x: object) => m({ pecas_do_cliente: [{ id: 1, descricao: 'Fiorino', placa: 'ABC1D23', estado: 'ok', conferido_com: 'Ana', dano: null, devolvida_em: null, devolvida_a: null, recebida_em: '2026-12-25', vistoria_em: null, fotos: [], ...x }] as never }, { envelopamento: true, pecas_do_cliente: true });
    const { unmount } = abrir(v({}));
    expect(contrato('sem-vistoria')!.textContent).toContain('ABC1D23');
    unmount();
    abrir(v({ vistoria_em: '2026-12-25T09:00:00-03:00' }));
    expect(contrato('sem-vistoria')).toBeNull();
  });
});

describe('sinal e saldo', () => {
  it('UC-CVFIC-06 [V0] cancelar atualiza o cartão sem recarregar a página; o valor vem sugerido e o texto diz para onde o dinheiro vai', async () => {
    let atual = saldo();
    servidor((u) => (u.endsWith('/saldo') ? { corpo: { data: atual } } : u.endsWith('/cancelamento') ? { corpo: { valor_os: '332.00', recebido: '166.00', m2_vendido: '6', m2_impresso: '0', gasto: '35.90', gasto_completo: true, feito: '0.00', sugestao: '0.00', instalacoes: 1,
      rua: { idas: 1, mao_de_obra: '0.00', material: '0.00', danos: '35.90', sem_custo_da_hora: true }, avisar: ['Instala T, 26/10 09:00'] } } : { corpo: {} }));
    abrir(m({}, { saldo_da_os: true, cancelar_os: true }), { os: { ...os, etapa: 'producao', proximas: [] } });
    expect((await screen.findByText(/^Falta R/)).textContent).toContain('166,00');
    fireEvent.click(screen.getByRole('button', { name: 'Registrar pagamento' }));
    expect(screen.getByLabelText('Quanto pagou (R$)')).toHaveProperty('value', '166,00');
    expect(contrato('saldo-da-os')!.textContent).toContain('não entra no caixa nem no Financeiro');

    fireEvent.click(screen.getByRole('button', { name: 'Cancelar a OS' }));
    const d = await screen.findByRole('dialog');
    expect(d.textContent).toContain('a equipe já foi à obra');
    expect(d.textContent).toContain('Danos por conta da gráfica');
    expect(d.textContent).toContain('Avise quem não vai mais: Instala T, 26/10 09:00');
    // Conta à mão: cobrou 66, tinha pago 166, sobram 100.
    atual = saldo({ total: '66.00', saldo: '-100.00', devolver: '100.00', cancelada: true, sugerido: '0.00' });
    fireEvent.change(within(d).getByLabelText('Por que foi cancelada'), { target: { value: 'Desistiu' } });
    fireEvent.click(within(d).getByRole('button', { name: 'Cancelar a OS' }));
    await waitFor(() => expect(contrato('saldo-da-os')!.textContent).toMatch(/Devolver R\$\s100,00/));
  });

  it('UC-CVSDO-16 [V0] a resposta se perde e a pessoa manda de novo: vai o mesmo número de envio; mudou o valor, é outro pagamento', async () => {
    const chaves: string[] = [];
    const responder = vi.fn(async (u: string, init?: RequestInit) => {
      if (!String(u).endsWith('/recebimentos')) return new Response(JSON.stringify({ data: saldo() }), { status: 200 });
      chaves.push(JSON.parse(String(init?.body)).chave);
      return new Response('{}', { status: 500 });
    });
    vi.stubGlobal('fetch', responder);
    render(<SaldoDaOs osId={7} />);
    fireEvent.click(await screen.findByRole('button', { name: 'Registrar pagamento' }));
    fireEvent.keyDown(screen.getByLabelText('Como pagou'), { key: 'Enter' });
    fireEvent.click(await screen.findByRole('option', { name: 'Dinheiro' }));
    const mandar = async (n: number) => { fireEvent.click(screen.getByRole('button', { name: 'Registrar' })); await waitFor(() => expect(chaves).toHaveLength(n)); await waitFor(() => expect(screen.getByRole('button', { name: 'Registrar' })).toHaveProperty('disabled', false)); };
    await mandar(1);
    await mandar(2);
    fireEvent.change(screen.getByLabelText('Quanto pagou (R$)'), { target: { value: '50,00' } });
    await mandar(3);
    expect(chaves[0]).toMatch(/^[0-9a-f-]{36}$/);
    expect(chaves[1]).toBe(chaves[0]);
    expect(chaves[2]).not.toBe(chaves[0]);
  });

  it('UC-CVFIC-06 com a venda ligada, avisa para não lançar de novo; enquanto lê, guarda o lugar', async () => {
    servidor(() => ({ corpo: { data: saldo({ vira_venda: true }) } }));
    render(<SaldoDaOs osId={7} />);
    expect(contrato('saldo-da-os')).toBeTruthy(); // já ocupa o lugar antes de o servidor responder
    fireEvent.click(await screen.findByRole('button', { name: 'Registrar pagamento' }));
    expect(screen.getByText(/entra nela como pagamento: não lance de novo/)).toBeTruthy();
  });
});

describe('a ficha inteira', () => {
  it('UC-CVFIC-15 o que a OS não usa vira botão; com registro, o cartão volta; encerrada não mostra vazio', () => {
    servidor(() => ({ corpo: { data: [] } }));
    const ligado = { terceiros: true, retalhos: true, pecas_do_cliente: true, pendencias: true };
    const { unmount } = abrir(m({ materiais_da_os: [{ id: 1, nome: 'Lona' }] }, ligado));
    expect(within(contrato('se-precisar')!).getAllByRole('button').map((b) => b.textContent)).toEqual(['Peça ou veículo do cliente', 'Guardar a sobra', 'Terceiros e aluguel', 'Antes de instalar']);
    expect(screen.queryByRole('button', { name: 'Mandar para terceiro' })).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Terceiros e aluguel' }));
    expect(screen.getByRole('button', { name: 'Mandar para terceiro' })).toBeTruthy();
    unmount();
    const { unmount: fechar } = abrir(m({ terceiros: [{ id: 1, tipo: 'servico', descricao: 'Corte', fornecedor: null, custo: null, prometido_para: null, situacao: 'enviado', motivo: null, atrasado: false, refaz_id: null }] }, { terceiros: true }), { os: { ...os, vai_instalar: true } });
    expect(contrato('se-precisar')).toBeNull();
    expect(screen.getByRole('button', { name: 'Voltou certo' })).toBeTruthy();
    fechar();
    abrir(m({ saldo: [{ id: 1, descricao: 'Faixa', quantidade: 2, entregue: 0, falta: 2 }] }, { ...ligado, entregas: true }), { os: { ...os, etapa: 'cancelada', proximas: [] } });
    expect([contrato('se-precisar'), contrato('entregas'), contrato('terceiros')]).toEqual([null, null, null]);
  });

  it('UC-CVFIC-15 enquanto grava avisa, e o formulário só fecha com a ficha nova', async () => {
    servidor(() => ({ corpo: {} }));
    recarga.espera = true;
    abrir(m({ laudos: { feitos: [], sugeridas: ['Cor'] } }), { os: { ...os, etapa: 'producao', proximas: [] } });
    fireEvent.click(screen.getByRole('button', { name: 'Laudo de qualidade' }));
    fireEvent.click(screen.getByRole('button', { name: 'Conferir a OS' }));
    fireEvent.change(screen.getByLabelText('Quem conferiu'), { target: { value: 'Ana' } });
    fireEvent.click(screen.getByRole('button', { name: 'Reprovar o lote' }));
    await waitFor(() => expect(recarga.segura).not.toBeNull());
    expect(contrato('gravando')).toBeTruthy();
    expect(screen.getByLabelText('Quem conferiu')).toBeTruthy(); // ainda não voltou ao "Nenhuma conferência"
    recarga.segura!();
    await waitFor(() => expect(contrato('gravando')).toBeNull());
    expect(screen.queryByLabelText('Quem conferiu')).toBeNull();
  });

  it('UC-CVFIC-14 parcelas e o que fica por conta do cliente aparecem; a venda à mão abre com o cliente', () => {
    abrir(m({ por_conta_cliente: ['Ponto de energia'], combinado: { entregar_a: null, entregar_endereco: null, pedido_cliente: null, parcelas: [30, 60], padroes: [], multa: null } }), { os: { ...os, etapa: 'concluida', proximas: [], cliente_id: 42 }, viraVenda: false });
    expect(contrato('combinado-da-os')!.textContent).toContain('Saldo combinado em 2 vezes, 30 e 60 dias depois da venda');
    expect(contrato('por-conta-do-cliente')!.textContent).toContain('Ponto de energia');
    expect(screen.getByRole('link', { name: 'Lançar a venda' }).getAttribute('href')).toBe('/sells/create?contact_id=42');
  });

  it('UC-CVFIC-05 o que ficou para reimprimir se resolve também depois da entrega; cobrar entrega só com a venda ligada', () => {
    const x = { dados_variaveis: [{ id: 3, descricao: 'Crachá', total: 5, falhou: [{ linha: 2, valor: 'Ana' }] }], faturado: [], cobra_entrega: false,
      entregas: [{ id: 5, tipo: 'entrega', recebido_por: 'Ana', volumes: 1, observacoes: null, quando: '2026-10-20T10:00:00-03:00' }], saldo: [{ id: 1, descricao: 'Faixa', quantidade: 1, entregue: 1, falta: 0 }] };
    const { unmount } = abrir(m(x, { entregas: true }), { os: { ...os, etapa: 'concluida', proximas: [] } });
    expect(screen.getByRole('button', { name: 'Já reimprimi' })).toBeTruthy();
    unmount();
    const { unmount: fechar } = abrir(m(x, { entregas: true }), { os: { ...os, etapa: 'entrega', proximas: [] } });
    expect(screen.queryByRole('button', { name: 'Cobrar esta entrega' })).toBeNull();
    fechar();
    abrir(m({ ...x, cobra_entrega: true }, { entregas: true }), { os: { ...os, etapa: 'entrega', proximas: [] } });
    expect(screen.getByRole('button', { name: 'Cobrar esta entrega' })).toBeTruthy();
  });
});

describe('m² muito acima da OS', () => {
  it('UC-CVAPT-06 pergunta antes de gravar 300 no lugar de 3, e só grava com o sim', async () => {
    const pergunta = { status: 422, corpo: { message: 'Você escreveu 300 m², e esta OS pede 3 m². Este número sai do estoque.', confirmar: true } };
    const g = servidor((_, i) => (JSON.parse(String(i.body)).mesmo_assim ? { corpo: {} } : pergunta));
    abrir(m(), { os: { ...os, etapa: 'producao' }, podeApontar: true, meuApontamento: { id: 9, os_id: os.id, os_numero: os.numero, maquina: null, iniciado_em: null, m2_falta: 3 } });
    fireEvent.change(screen.getByLabelText('m² produzidos'), { target: { value: '300' } });
    fireEvent.submit(screen.getByLabelText('m² produzidos').closest('form')!);
    const d = await screen.findByRole('alertdialog');
    expect(d.textContent).toContain('Você escreveu 300 m², e esta OS pede 3 m².');
    expect(contrato('erro')).toBeNull();
    expect(g).toHaveBeenCalledTimes(1);
    fireEvent.click(within(d).getByRole('button', { name: 'Está certo, gravar' }));
    await waitFor(() => expect(corpo(g, 1)).toMatchObject({ m2_produzido: '300', mesmo_assim: true }));
  });
});

describe('produção', () => {
  const base = { os: { ...os, etapa: 'producao' }, podeApontar: true, ocupado: false, agir: (f: () => Promise<unknown>) => void f() };

  it('UC-CVFIC-10 sugere os m² que faltam, mostra perda, motivo, lote e peça, e avisa quando o estoque só baixa na entrega', () => {
    const feito = { id: 1, operador: 'Beto', maquina: 'Plotter', iniciado_em: '2026-10-20T09:00:00-03:00', finalizado_em: '2026-10-20T09:02:00-03:00', duracao_segundos: 120, m2_produzido: 6, m2_orcado: 6, m2_refugo: 0.5, refugo_motivo: 'Cor errada', lote: 'L-9', peca: 'Faixa', situacao: 'finalizado' as const, observacoes: null };
    const { rerender } = render(<Producao {...base} itens={[peca()]} apontamentos={[feito]} meu={{ id: 9, os_id: 7, os_numero: 'OS-7', maquina: null, iniciado_em: null, m2_falta: 6 }} />);
    fireEvent.click(screen.getByRole('button', { name: 'Usar os 6 m² que faltam' }));
    expect(screen.getByLabelText('m² produzidos')).toHaveProperty('value', '6');
    const linha = contrato('apontamentos')!.textContent;
    expect(linha).toContain('Faixa');
    expect(linha).toContain('mais 0,5 m² perdidos (cor errada)');
    expect(linha).toContain('Lote L-9');
    rerender(<Producao {...base} baixaNaHora itens={[peca(), peca({ id: 2, orcamento_item_id: 2, material: 'Vinil' })]} apontamentos={[]} meu={null} />);
    expect(screen.getByText(/o estoque só baixa na entrega/)).toBeTruthy();
    rerender(<Producao {...base} baixaNaHora itens={[peca()]} apontamentos={[]} meu={null} />);
    expect(screen.queryByText(/o estoque só baixa na entrega/)).toBeNull();
  });

  it('UC-CVFIC-10 com máquinas cadastradas a pessoa escolhe; sem cadastro, escreve', () => {
    const { rerender } = render(<Producao {...base} itens={[]} apontamentos={[]} meu={null} maquinas={[{ id: 1, nome: 'Plotter Látex' }]} />);
    expect(screen.getByLabelText('Máquina (opcional)').getAttribute('role')).toBe('combobox');
    rerender(<Producao {...base} itens={[]} apontamentos={[]} meu={null} />);
    expect(screen.getByLabelText('Máquina (opcional)').tagName).toBe('INPUT');
  });
});

it('UC-CVFIC-12 o veículo devolvido não mostra vaga, e a saída antes da entrada trava com o motivo', () => {
  const v = { id: 4, placa: 'ABC1D23', devolvida_em: null, vaga: 'Box 1', vaga_de: '2026-10-28T08:00:00-03:00', vaga_ate: '2026-10-28T18:00:00-03:00' };
  const { rerender } = render(<Veiculo v={v} conferir={{}} cuidados="" pode ocupado={false} agir={vi.fn()} />);
  expect(screen.getByText(/Box 1: 28\/10/)).toBeTruthy();
  fireEvent.click(screen.getByRole('button', { name: 'Vaga e prazo' }));
  fireEvent.change(screen.getByLabelText('Sai da vaga'), { target: { value: '2026-10-27T18:00' } });
  expect(screen.getByRole('alert').textContent).toBe('A saída da vaga tem de ser depois da entrada.');
  expect(screen.getByRole('button', { name: 'Salvar' })).toHaveProperty('disabled', true);
  fireEvent.change(screen.getByLabelText('Sai da vaga'), { target: { value: '2026-10-28T18:00' } });
  fireEvent.change(screen.getByLabelText('Devolver ao cliente'), { target: { value: '2026-10-28T17:00' } });
  expect(screen.getByRole('alert').textContent).toContain('depois da hora de devolver');
  rerender(<Veiculo v={{ ...v, devolvida_em: '2026-10-29' }} conferir={{}} cuidados="" pode ocupado={false} agir={vi.fn()} />);
  expect(screen.queryByText(/Box 1: 28\/10/)).toBeNull();
  expect(screen.getByText('Devolvido sem vistoria assinada')).toBeTruthy();
});

describe('lista de OS', () => {
  const linha = { ...os, orcamento: 'ORC-1', prazo: '2026-10-30' };

  it('UC-CVFIC-14 a parada diz o motivo e leva à ficha; no primeiro dia é "desde hoje"', () => {
    render(<Ordens podeAvancar ordens={[{ ...linha, parada_ha_dias: 0, segura: 'Falta aprovar a arte' }]} />);
    expect(screen.queryByRole('button', { name: 'Mandar para Produção' })).toBeNull();
    expect(screen.getByRole('link', { name: 'Resolver' }).getAttribute('href')).toBe('/comunicacao-visual/ordens/7');
    expect(screen.getByText('Parada pelo cliente desde hoje')).toBeTruthy();
  });

  it('UC-CVFIC-19 na Instalação, sem ida o destaque é agendar; com ida por concluir, é vê-la; concluída, entregar', () => {
    const naRua = { ...linha, etapa: 'instalacao', proximas: ['concluida'], vai_instalar: true };
    const { rerender } = render(<Ordens podeAvancar ordens={[{ ...naRua, instalacao: 'agendar' }]} />);
    expect(screen.getByRole('link', { name: 'Agendar instalação' }).getAttribute('href')).toBe('/comunicacao-visual/agenda?os=7');
    expect(screen.getByRole('button', { name: 'Marcar entregue' }).dataset.variant).toBe('outline');
    rerender(<Ordens podeAvancar ordens={[{ ...naRua, instalacao: 'aberta' }]} />);
    expect(screen.getByRole('link', { name: 'Ver a instalação' }).getAttribute('href')).toBe('/comunicacao-visual/ordens/7');
    expect(screen.queryByRole('button', { name: 'Marcar entregue' })).toBeNull();
    rerender(<Ordens podeAvancar ordens={[{ ...naRua, instalacao: null }]} />);
    expect(screen.getByRole('button', { name: 'Marcar entregue' }).dataset.variant).toBe('default');
  });

  it('UC-CVFIC-16 no celular cada OS é um cartão com prazo e botão, sem tabela', () => {
    vi.spyOn(window, 'matchMedia').mockImplementation((q: string) => ({ matches: q.includes('767'), media: q, addEventListener: vi.fn(), removeEventListener: vi.fn() }) as unknown as MediaQueryList);
    render(<Ordens podeAvancar hoje="2026-10-20" ordens={[linha]} />);
    expect(screen.queryByRole('table')).toBeNull();
    const cartao = within(screen.getByRole('list', { name: 'Ordens de serviço da gráfica' })).getByRole('listitem');
    expect(cartao.textContent).toContain('30/10/2026');
    expect(within(cartao).getByRole('button', { name: 'Mandar para Produção' })).toBeTruthy();
  });
});
