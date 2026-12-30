/**
 * Quando o combinado muda, nas telas da gráfica.
 *   UC-CVMUD-01 · sem função ligada, a ficha não mostra nenhum bloco novo;
 *   UC-CVMUD-15 · com a função ligada, o bloco aparece e o valor só quando veio do servidor;
 *   UC-CVACEP-09 · o cliente desmarca uma peça e vê o mesmo total que o servidor confere;
 *   UC-CVVER-01 · repetir mostra o antes e o preço de hoje.
 * O que NÃO prova: a regra no servidor (Pest MudancasDoCombinadoContratoTest e VersoesDoOrcamentoContratoTest).
 */
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';

const postar = vi.fn();
let transformar: (d: unknown) => unknown = (d) => d;
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href }: { children?: ReactNode; href?: string }) => <a href={href}>{children}</a>,
  router: { reload: vi.fn(), get: vi.fn(), visit: vi.fn() },
  usePage: () => ({ props: { shell: { menu: [] }, errors: {} }, url: '/' }),
  useForm: (inicial: Record<string, unknown>) => ({
    data: inicial, setData: vi.fn(), processing: false, errors: {},
    transform: (f: (d: unknown) => unknown) => { transformar = f; },
    post: (url: string) => postar(url, transformar(inicial)),
  }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children?: ReactNode }) => <div>{children}</div> }));

import AceitePublico from '@/Pages/ComunicacaoVisual/AceitePublico';
import Ordem from '@/Pages/ComunicacaoVisual/Ordem';
import { AcoesDoOrcamento } from '@/Pages/ComunicacaoVisual/_components/AcoesDoOrcamento';
import { Entregas, Terceiros, type Mudancas } from '@/Pages/ComunicacaoVisual/_components/MudancasDaOs';
import { totaisDaParte } from '@/Pages/ComunicacaoVisual/_components/parteDoOrcamento';

afterEach(() => { cleanup(); postar.mockClear(); vi.unstubAllGlobals(); });

const DESLIGADO = { mudar_instalacao: false, cancelar_os: false, mudar_aceito: false, terceiros: false, entregas: false, pendencias: false };
const mudancas = (m: Partial<Mudancas> = {}): Mudancas => ({
  ligado: DESLIGADO, historico: [], versao_aberta: null, terceiros: [], fornecedores: [], saldo: [], entregas: [], prateleira: null, pendencias: [], ...m,
});
const ficha = (m: Mudancas, proximas: string[] = []) => (
  <Ordem
    os={{ id: 7, numero: 'OS-7', etapa: 'instalacao', proximas, inicio: null, prazo: null, concluida_em: null, observacoes: null, cliente: 'Ótica' }}
    orcamento={null} venda={null} arquivos={[]} apontamentos={[]} meuApontamento={null} podeAvancar podeAgendar podeVerOrcamento podeMudarPedido mudancas={m}
    itens={[{ id: 1, orcamento_item_id: 1, descricao: 'Faixa', material: null, largura_m: 3, altura_m: 1, quantidade: 2, area_m2: 6, observacoes: null, acabamentos: [] }]}
    instalacoes={[{ id: 3, inicio: '2026-10-21T09:00:00-03:00', fim: '2026-10-21T11:00:00-03:00', veiculo: null, status: 'agendada' }]}
  />
);
const contrato = (id: string) => document.querySelector(`[data-contract="${id}"]`);
const BLOCOS = ['terceiros', 'entregas', 'pendencias', 'historico', 'mudar-ou-cancelar', 'mudar-instalacao'];

describe('ficha da OS', () => {
  it('UC-CVMUD-01 · tudo desligado: nenhum bloco novo', () => {
    render(ficha(mudancas()));
    expect(BLOCOS.filter((b) => contrato(b))).toEqual([]);
  });

  it('UC-CVSDO-09 · cancelar com sinal pago mostra quanto sobra para devolver, conforme o valor a cobrar', async () => {
    const previa = { valor_os: '1000.00', recebido: '500.00', m2_vendido: '10.000', m2_impresso: '0.000', gasto: '0.00', gasto_completo: true, feito: '0.00', sugestao: '0.00', instalacoes: 0 };
    vi.stubGlobal('fetch', vi.fn(async () => ({ ok: true, status: 200, json: async () => previa })));
    render(ficha(mudancas({ ligado: { ...DESLIGADO, cancelar_os: true } })));
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar a OS' }));
    expect((await screen.findByRole('status')).textContent).toContain('500,00');
    fireEvent.change(screen.getByLabelText('Cobrar do cliente (R$)'), { target: { value: '120,50' } });
    expect(screen.getByRole('status').textContent).toContain('379,50');
    fireEvent.change(screen.getByLabelText('Cobrar do cliente (R$)'), { target: { value: '600' } });
    expect(screen.queryByRole('status')).toBeNull();
  });

  it('UC-CVMUD-15 · ligado: os blocos aparecem, com o que falta entregar e o valor a cobrar', () => {
    render(ficha(mudancas({
      ligado: Object.fromEntries(Object.keys(DESLIGADO).map((k) => [k, true])),
      saldo: [{ id: 1, descricao: 'Faixa', quantidade: 2, entregue: 1, falta: 1 }],
      terceiros: [{ id: 1, tipo: 'servico', descricao: 'Laser', fornecedor: null, custo: null, prometido_para: '2026-10-19', situacao: 'enviado', motivo: null, atrasado: true, refaz_id: null }],
      historico: [{ id: 1, tipo: 'visita_improdutiva', rotulo: 'A equipe foi e não instalou', motivo: 'Fechado', responsavel: 'cliente', valor_cobrar: 80, quando: '2026-10-20T10:00:00-03:00', quem: 'Ana' }],
    })));
    expect(BLOCOS.filter((b) => !contrato(b))).toEqual([]);
    expect(screen.getByText('Falta 1')).toBeTruthy();
    expect(screen.getByText('Atrasado')).toBeTruthy();
    expect(contrato('terceiros')?.textContent).not.toContain('R$');
    expect(contrato('historico')?.textContent).toMatch(/A cobrar R\$\s?80,00/);
  });

  it('UC-CVDIA-09 · OS parada: selo no topo e nenhum botão de etapa', () => {
    const parada = { desde: '2026-10-20', dias: 2, motivo: 'Falta pagar o sinal', passou_do_limite: false };
    const { rerender } = render(ficha(mudancas({ ligado: { ...DESLIGADO, espera_cliente: true }, parada }), ['concluida']));
    expect(contrato('parada')?.textContent).toBe('Parada: falta pagar o sinal');
    expect(contrato('avancar')).toBeNull();
    rerender(ficha(mudancas({ ligado: { ...DESLIGADO, espera_cliente: true }, parada: null }), ['concluida']));
    expect(contrato('avancar')).toBeTruthy();
  });

  it('UC-CVMUD-02 · remarcar só avisa o cliente quando a pessoa marca', async () => {
    const fetch = vi.fn().mockResolvedValue({ ok: true, status: 200, json: async () => ({}) });
    vi.stubGlobal('fetch', fetch);
    render(ficha(mudancas({ ligado: { ...DESLIGADO, mudar_instalacao: true } })));
    fireEvent.click(screen.getByRole('button', { name: 'Remarcar' }));
    expect((screen.getByLabelText(/WhatsApp do cliente/) as HTMLButtonElement).getAttribute('aria-checked')).toBe('false');
  });

  it('UC-CVMUD-17 · a entrega diz o que saiu e a mudança pede confirmação', async () => {
    const fetch = vi.fn().mockResolvedValue({ ok: true, status: 200, json: async () => ({ id: 9 }) });
    vi.stubGlobal('fetch', fetch);
    render(ficha(mudancas({
      ligado: { ...DESLIGADO, entregas: true, mudar_aceito: true }, saldo: [{ id: 1, descricao: 'Faixa', quantidade: 2, entregue: 1, falta: 1 }],
      entregas: [{ id: 5, tipo: 'entrega', recebido_por: 'Ana', volumes: 1, observacoes: null, quando: '2026-10-20T10:00:00-03:00', pecas: [{ descricao: 'Faixa', quantidade: 1 }] }],
    })));
    expect(contrato('entregas')?.textContent).toContain('1 × Faixa · recebido por Ana');
    fireEvent.click(screen.getByRole('button', { name: 'Mudar o pedido' }));
    expect(fetch).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Abrir a versão nova' }));
    await waitFor(() => expect(fetch.mock.calls[0]![0]).toBe('/comunicacao-visual/api/os/7/mudar-pedido'));
  });

  it('UC-CVMUD-19 · a resposta se perdeu: gravar de novo leva a mesma chave, e outra entrega leva outra', async () => {
    const enviar = vi.fn().mockRejectedValueOnce(new Error('a internet caiu')).mockResolvedValue({});
    render(<Entregas osId={7} m={mudancas({ saldo: [{ id: 9, descricao: 'Caixa', quantidade: 3, entregue: 0, falta: 3 }] })} podeMudar ocupado={false} agir={(f) => { void f().catch(() => {}); }} enviar={enviar} />);
    const corpo = (n: number) => enviar.mock.calls[n]![1] as { chave: string; itens: unknown };
    const preencher = () => {
      fireEvent.click(screen.getByRole('button', { name: 'Registrar entrega' }));
      fireEvent.change(screen.getByLabelText('Caixa'), { target: { value: '1' } });
      fireEvent.change(screen.getByLabelText('Quem recebeu'), { target: { value: 'Portaria' } });
    };
    preencher();
    fireEvent.click(screen.getByRole('button', { name: 'Gravar' }));
    await waitFor(() => expect(enviar).toHaveBeenCalledTimes(1));
    fireEvent.click(screen.getByRole('button', { name: 'Gravar' }));
    await waitFor(() => expect(screen.queryByRole('button', { name: 'Gravar' })).toBeNull());
    expect(corpo(1)).toEqual(corpo(0));
    expect(corpo(0).chave).toMatch(/^[0-9a-f-]{36}$/);
    preencher();
    fireEvent.click(screen.getByRole('button', { name: 'Gravar' }));
    await waitFor(() => expect(enviar).toHaveBeenCalledTimes(3));
    expect(corpo(2).chave).not.toBe(corpo(0).chave);
  });

  it('UC-CVMUD-04 · só oferece cobrar a visita quando a causa foi do cliente', () => {
    render(ficha(mudancas({ ligado: { ...DESLIGADO, mudar_instalacao: true } })));
    fireEvent.click(screen.getByRole('button', { name: 'Não deu' }));
    expect(screen.queryByLabelText(/Cobrar a visita/)).toBeNull();
    expect((screen.getByRole('button', { name: 'Gravar' }) as HTMLButtonElement).disabled).toBe(true);
  });
});

const orcamento = {
  empresa: 'Gráfica Teste', numero: 'ORC-1', data_emissao: null, data_validade: null, desconto: 17, acabamentos: 10, extras: 0, custo_instalacao: 60, custo_entrega: 0,
  subtotal: 330, total: 383, situacao: 'aberto' as const, decisao: null, aceita_parte: true,
  itens: [
    { id: 11, descricao: 'Faixa', largura_m: 3, altura_m: 1, quantidade: 2, subtotal: 240, valor_acabamentos: 10 },
    { id: 12, descricao: 'Adesivo', largura_m: 1, altura_m: 1, quantidade: 1, subtotal: 90, valor_acabamentos: 0 },
  ],
};

describe('valor digitado na ficha', () => {
  it.each([
    ['150.50', '150.5'],
    ['150,50', '150.5'],
    ['1.500,50', '1500.5'],
  ])('UC-CVMUD-09 [V0] · custo do terceiro digitado "%s" vai como %s', async (digitado, esperado) => {
    const enviar = vi.fn(async () => ({}));
    const m = { terceiros: [], fornecedores: [], ligado: {} } as unknown as Mudancas;
    render(<Terceiros osId={7} m={m} podeMudar ocupado={false} agir={(fn) => void fn()} enviar={enviar} />);
    fireEvent.click(screen.getByRole('button', { name: /terceiro|registrar|mandar/i }));
    fireEvent.change(screen.getByLabelText('Descrição'), { target: { value: 'Corte a laser' } });
    fireEvent.change(screen.getByLabelText('Custo (R$)'), { target: { value: digitado } });
    fireEvent.submit(screen.getByLabelText('Descrição').closest('form') as HTMLFormElement);
    await waitFor(() => expect(enviar).toHaveBeenCalledTimes(1));
    expect(enviar).toHaveBeenCalledWith('/comunicacao-visual/api/os/7/terceiros', expect.objectContaining({ custo: esperado }));
  });
});

describe('cliente aceita parte', () => {
  it('UC-CVACEP-09 [V0] · a conta da página é a do servidor: 297,50 para a faixa e 146,00 − 60 para o resto', () => {
    // Mesmos números do teste Pest (à mão): 250 − 12,50 + 60 = 297,50; o desconto da outra parte é 4,50.
    expect(totaisDaParte(orcamento, new Set([11]))).toEqual({ subtotal: 240, acabamentos: 10, desconto: 12.5, total: 297.5 });
    expect(totaisDaParte(orcamento, new Set([12])).desconto).toBe(4.5);
    expect(totaisDaParte(orcamento, new Set([11, 12])).total).toBe(383);
  });

  it('UC-CVACEP-09 · desmarcar muda o total e o aceite leva as peças e o valor visto', () => {
    render(<AceitePublico token="t" orcamento={orcamento} feito={null} />);
    fireEvent.click(screen.getByRole('checkbox', { name: 'Quero: Adesivo' }));
    expect(screen.getAllByText(/297,50/).length).toBeGreaterThan(0);
    fireEvent.click(screen.getByRole('button', { name: 'Aceitar 1 de 2 peças' }));
    expect(contrato('quem-aprova')?.textContent).toMatch(/1 de 2 peças do orçamento ORC-1.*297,50/);
    fireEvent.change(screen.getByLabelText('Seu nome completo'), { target: { value: 'Ana' } });
    fireEvent.click(screen.getByRole('button', { name: 'Confirmar o aceite' }));
    expect(postar).toHaveBeenCalledWith('/orcamento-cv/t/aceitar', { itens: [11], total_visto: 297.5, quem: 'Ana' });
  });

  it('UC-CVACEP-15 · o aceite leva a versão que a página está mostrando', () => {
    render(<AceitePublico token="t" orcamento={{ ...orcamento, aceita_parte: false, versao: 'a'.repeat(64) }} feito={null} />);
    fireEvent.click(screen.getByRole('button', { name: 'Aceitar orçamento' }));
    fireEvent.change(screen.getByLabelText('Seu nome completo'), { target: { value: 'Ana' } });
    fireEvent.click(screen.getByRole('button', { name: 'Confirmar o aceite' }));
    expect(postar).toHaveBeenCalledWith('/orcamento-cv/t/aceitar', { quem: 'Ana', versao: 'a'.repeat(64) });
  });

  it('UC-CVACEP-10 · sem a função, a página é a de sempre e o aceite vai sem peças', () => {
    render(<AceitePublico token="t" orcamento={{ ...orcamento, aceita_parte: false }} feito={null} />);
    expect(screen.queryAllByRole('checkbox')).toHaveLength(0);
    fireEvent.click(screen.getByRole('button', { name: 'Aceitar orçamento' }));
    fireEvent.change(screen.getByLabelText('Seu nome completo'), { target: { value: 'Ana' } });
    fireEvent.click(screen.getByRole('button', { name: 'Confirmar o aceite' }));
    expect(postar).toHaveBeenCalledWith('/orcamento-cv/t/aceitar', { quem: 'Ana' });
  });
});

describe('orçamentos salvos', () => {
  it('UC-CVVER-01 · repetir mostra o antes e o preço de hoje', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => ({ ok: true, status: 201, json: async () => ({ id: 9, numero: 'ORC-9', antes: '383.00', depois: '432.00' }) })));
    render(<AcoesDoOrcamento id={1} numero="ORC-1" aberto funcoes={{ repetir: true, perder: null }} />);
    fireEvent.click(screen.getByRole('button', { name: 'Repetir' }));
    await waitFor(() => expect(screen.getByText('ORC-9 criado')).toBeTruthy());
    expect(document.body.textContent).toMatch(/383,00[\s\S]*432,00/);
    expect(screen.queryByRole('button', { name: 'Perdido' })).toBeNull();
  });
});
