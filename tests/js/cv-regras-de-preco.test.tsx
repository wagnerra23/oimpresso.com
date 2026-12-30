/**
 * Regras de preço na calculadora e o dia a dia da OS, nas telas da gráfica pequena.
 *   UC-CVREG-01 · função desligada: nada novo na tela e o pedido ao servidor é o de sempre;
 *   UC-CVREG-14 · ligada: a tela confere sozinha e mostra a conta do servidor, sem refazer a regra aqui;
 *   UC-CVREG-23 · ligada: "Salvar orçamento" clicado antes da conferência automática grava, numa conferência só;
 *   UC-CVFAC-13 · letra caixa sem preço por m²: calcula pela altura e deixa conferir;
 *   UC-CVDIA-01, 05, 07 · os blocos da ficha aparecem só com a função ligada.
 * O que NÃO prova: a conta (Pest RegrasDePrecoContratoTest) e a regra da OS (DiaADiaDaOsContratoTest).
 */
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children?: ReactNode }) => children,
  Link: ({ children }: { children?: ReactNode }) => <a href="/">{children}</a>,
  router: { reload: vi.fn(), get: vi.fn(), visit: vi.fn(), replace: vi.fn() },
  usePage: () => ({ props: { shell: { menu: [] }, errors: {} }, url: '/' }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children?: ReactNode }) => <div>{children}</div> }));
vi.mock('@/Pages/Sells/_components/CustomerSearchAutocomplete', () => ({ default: () => null }));

import Index from '@/Pages/ComunicacaoVisual/Index';
import Ordem from '@/Pages/ComunicacaoVisual/Ordem';
import { RegrasDePrecoCard } from '@/Pages/ComunicacaoVisual/_components/RegrasDePrecoCard';
import type { Mudancas } from '@/Pages/ComunicacaoVisual/_components/MudancasDaOs';
import type { Regra } from '@/Pages/ComunicacaoVisual/_components/RegrasNaCalculadora';

const contrato = (id: string) => document.querySelector(`[data-contract="${id}"]`);
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

const regra = (id: number, tipo: string, nome: string, modo: string, valor: number): Regra => ({ id, tipo, nome, modo, valor, a_partir_de: 0, material_id: null, contato_id: null, cliente: null, vale_de: null, vale_ate: null, ativo: true });
const REGRAS = { tipos: {}, modelos: [], regras: [regra(1, 'dificuldade', 'Corte difícil', 'percentual', 20), regra(2, 'urgencia', 'Para amanhã', 'percentual', 25), regra(3, 'instalacao_km', 'Km', 'unidade', 2)] };
const MATERIAIS = [{ id: 9, nome: 'Lona', categoria: 'lona', unidade: 'm2', preco_venda_m2: 50 }];
const servidor = () => {
  const f = vi.fn().mockResolvedValue({ ok: true, status: 200, json: () => Promise.resolve({ subtotal: 45, acabamentos: 205, total: 250, itens: [{ area_m2: 1, subtotal: 45, preco_unitario_m2: 45, preco_origem: 'faixa', regra_do_preco: 'Acima de 20 m²', chapas: 2, sobra_m2: 1.5 }], avisos: ['A medida não era em centímetros?'] }) });
  vi.stubGlobal('fetch', f);
  return f;
};

describe('calculadora', () => {
  it('UC-CVREG-01 · desligada: nenhuma escolha nova e o pedido não ganha campo', async () => {
    const f = servidor();
    render(<Index podeCriar materiais={MATERIAIS} recentes={[]} />);
    fireEvent.change(screen.getByLabelText('Material'), { target: { value: '9' } });
    expect(['regras-item', 'regras-orcamento', 'montar-modelo'].filter((b) => contrato(b))).toEqual([]);
    await new Promise((r) => setTimeout(r, 700));
    expect(f).not.toHaveBeenCalled(); // sem a função, só confere quando a pessoa pede
    fireEvent.click(screen.getByRole('button', { name: /^Conferir$/ }));
    await waitFor(() => expect(f).toHaveBeenCalledTimes(1));
    const p = JSON.parse(f.mock.calls[0]![1].body);
    expect(Object.keys(p)).not.toContain('regra_urgencia_id');
    expect(Object.keys(p.itens[0])).not.toContain('preco_automatico');
    expect(p.itens[0].preco_unitario_m2).toBe(50);
  });

  it('UC-CVREG-14 · ligada: confere sozinha e o total da tela é o do servidor', async () => {
    const f = servidor();
    render(<Index podeCriar materiais={MATERIAIS} recentes={[]} regrasDePreco={REGRAS} />);
    fireEvent.change(screen.getByLabelText('Material'), { target: { value: '9' } });
    fireEvent.click(screen.getByLabelText(/Corte difícil/));
    fireEvent.change(screen.getByLabelText('Km, ida e volta'), { target: { value: '40' } });
    await waitFor(() => expect(f).toHaveBeenCalledTimes(1), { timeout: 2000 });
    const p = JSON.parse(f.mock.calls[0]![1].body);
    expect(p.itens[0]).toMatchObject({ preco_automatico: true, regras: [1] });
    expect(p.itens[0].preco_unitario_m2).toBeUndefined();
    expect(p.instalacao).toMatchObject({ km: 40 });
    await waitFor(() => expect(contrato('total')?.textContent).toMatch(/Total estimado\s*R\$\s250,00/));
    expect(contrato('regras-item')?.textContent).toMatch(/Acima de 20 m².*2 chapas inteiras, sobra de 1,5 m²/);
    expect(screen.getByRole('status').textContent).toContain('centímetros');

    // Digitar o preço desliga a regra naquela peça.
    fireEvent.change(screen.getByLabelText('Preço por metro quadrado'), { target: { value: '60' } });
    await waitFor(() => expect(f).toHaveBeenCalledTimes(2), { timeout: 2000 });
    expect(JSON.parse(f.mock.calls[1]![1].body).itens[0]).toMatchObject({ preco_automatico: false, preco_unitario_m2: 60 });
  });

  it('UC-CVREG-23 · ligada: salvar logo depois de mudar grava, com uma conferência só', async () => {
    // O servidor leva mais que o meio segundo da conferência automática: era quando ela passava na frente da conferência
    // do "Salvar", a resposta do Salvar era jogada fora e o orçamento não era gravado, sem aviso na tela.
    const conta = { subtotal: 45, acabamentos: 0, total: 45, itens: [{ area_m2: 1, subtotal: 45, preco_unitario_m2: 45 }], avisos: [] };
    const responde = (status: number, corpo: unknown, ms: number) => new Promise((ok) => setTimeout(() => ok({ ok: true, status, json: () => Promise.resolve(corpo) }), ms));
    const f = vi.fn((url: string) => (String(url).endsWith('/calcular') ? responde(200, conta, 700) : responde(201, { id: 7, numero: 'ORC-7', status: 'rascunho' }, 0)));
    vi.stubGlobal('fetch', f);
    render(<Index podeCriar materiais={MATERIAIS} recentes={[]} regrasDePreco={REGRAS} />);
    fireEvent.change(screen.getByLabelText('Material'), { target: { value: '9' } });
    fireEvent.click(screen.getByRole('button', { name: /Salvar orçamento/ })); // antes do meio segundo
    const para = (fim: string) => f.mock.calls.filter(([url]) => String(url).endsWith(fim));
    await waitFor(() => expect(para('/orcamentos')).toHaveLength(1), { timeout: 3000 });
    expect(para('/calcular')).toHaveLength(1);
    expect(JSON.parse((para('/orcamentos')[0]![1] as { body: string }).body)).toEqual(JSON.parse((para('/calcular')[0]![1] as { body: string }).body));
    await waitFor(() => expect(screen.getByRole('button', { name: /Aprovar e criar OS/ })).toBeTruthy());
    await new Promise((r) => setTimeout(r, 700));
    expect(para('/calcular')).toHaveLength(1); // gravado e igual à tela: não confere de novo
  });

  it('UC-CVFAC-13 · letra caixa: sem preço por m², a tela calcula pela altura e deixa conferir', async () => {
    const f = servidor();
    const letra = (id: number, de: number, valor: number): Regra => ({ ...regra(id, 'letra', 'Letra caixa', 'unidade', valor), a_partir_de: de });
    const orcamento = { id: 5, numero: 'ORC-5', status: 'rascunho', data_validade: null, desconto: 0, extras: 0, custo_instalacao: 0, custo_entrega: 0, observacoes: null, total: 0,
      itens: [{ material_id: null, descricao: 'Letras', largura_m: 0.3, altura_m: 0.3, quantidade: 9, preco_unitario_m2: 0, regra_peca_id: 11, acabamentos: [] }] };
    render(<Index podeCriar materiais={MATERIAIS} recentes={[]} regrasDePreco={{ ...REGRAS, regras: [letra(11, 10, 50), letra(12, 40, 90)] }} orcamento={orcamento as never} />);
    expect(screen.getByRole('button', { name: /^Conferir$/ }).hasAttribute('disabled')).toBe(false); // antes ficava preso
    expect(contrato('total')?.textContent).toMatch(/R\$\s450,00/); // 9 letras de 30 cm × 50
    expect(screen.getByText('por peça')).toBeTruthy();
    expect(screen.getByLabelText('Preço por metro quadrado').hasAttribute('disabled')).toBe(true);
    fireEvent.change(screen.getByLabelText('Altura em metros'), { target: { value: '0.45' } }); // passa de 40 cm: vale a outra faixa
    expect(contrato('total')?.textContent).toMatch(/R\$\s810,00/);
    const conta = () => f.mock.calls.find(([url]) => String(url).endsWith('/calcular'));
    await waitFor(() => expect(conta()).toBeTruthy(), { timeout: 2000 });
    const peca = JSON.parse(conta()![1].body).itens[0];
    expect(peca).toMatchObject({ regra_peca_id: 11, quantidade: 9 });
    expect(peca.preco_unitario_m2).toBeUndefined();
  });
});

const ficha = (m: Partial<Mudancas>) => (
  <Ordem
    os={{ id: 7, numero: 'OS-7', etapa: 'arte', proximas: [], inicio: null, prazo: null, concluida_em: null, observacoes: null, cliente: 'Ótica' }}
    orcamento={null} venda={null} arquivos={[{ id: 4, nome: 'arte.jpg', url: '#' }]} apontamentos={[]} meuApontamento={null} podeAvancar podeAgendar podeVerOrcamento podeMudarPedido itens={[]} instalacoes={[]}
    mudancas={{ ligado: {}, historico: [], versao_aberta: null, terceiros: [], fornecedores: [], saldo: [], entregas: [], prateleira: null, pendencias: [], ...m }}
  />
);

describe('ficha da OS', () => {
  it('UC-CVDIA-01 · desligado: nenhum bloco do dia a dia', () => {
    render(ficha({}));
    expect(['espera', 'retalhos', 'pecas-do-cliente', 'garantia'].filter((b) => contrato(b))).toEqual([]);
  });

  it('UC-CVDIA-01, 05 e 07 · ligado: parada, peça do cliente e conferência da arte à vista', async () => {
    const f = servidor();
    render(ficha({
      ligado: { pecas_do_cliente: true, retalhos: true },
      parada: { desde: '2026-10-20', dias: 31, motivo: 'Falta aprovar a arte', passou_do_limite: true }, motivos_de_parada: { arte: 'Falta aprovar a arte' },
      pecas_do_cliente: [{ id: 1, descricao: 'Fiorino', placa: 'ABC1D23', estado: 'Risco na porta', conferido_com: 'Ana', dano: null, devolvida_em: null, devolvida_a: null, recebida_em: '2026-10-20' }],
      arquivos_conferidos: { '4': { situacao: 'aviso', avisos: ['Qualidade baixa para "Banner".'] } },
      garantia: [{ descricao: 'Banner', vale_ate: '2027-10-20', vencida: false }],
    }));
    expect(contrato('espera')?.textContent).toMatch(/31 dias.*rever o preço/);
    expect(contrato('pecas-do-cliente')?.textContent).toContain('Risco na porta');
    expect(contrato('arquivos')?.textContent).toContain('Qualidade baixa');
    expect(contrato('garantia')?.textContent).toContain('20/10/2027');
    fireEvent.click(screen.getByRole('button', { name: 'Voltar a produzir' }));
    await waitFor(() => expect(f).toHaveBeenCalled());
    expect(f.mock.calls[0]![0]).toBe('/comunicacao-visual/api/os/7/retomar');
  });
});

describe('regras de preço em Materiais', () => {
  const TIPOS = { garantia_parte: { nome: 'Garantia de cada parte, em meses', modos: ['fixo'] }, letra: { nome: 'Letra caixa: preço por letra', modos: ['unidade'] }, led: { nome: 'Luminoso: módulo de LED', modos: ['unidade'] }, estrutura: { nome: 'Estrutura metálica', modos: ['barra', 'metro'] } };
  const regra = (x: object) => ({ id: 1, tipo: 'garantia_parte', nome: 'Garantia do LED', modo: 'fixo', valor: 12, a_partir_de: 0, fator: null, material_id: null, contato_id: null, cliente: null, vale_de: null, vale_ate: null, ativo: true, ...x }) as Regra;

  it('UC-CVREG-21 · a garantia aparece e é pedida em meses, não em dinheiro', () => {
    render(<RegrasDePrecoCard dados={{ tipos: TIPOS, modelos: [], regras: [regra({}), regra({ id: 2, nome: 'Garantia da pintura', valor: 1 })] }} materiais={[]} enviar={vi.fn()} />);
    const lista = document.querySelector('[data-contract="regras-de-preco"] ul')!.textContent;
    expect(lista).toContain('12 meses');
    expect(lista).toContain('1 mês');
    expect(lista).not.toContain('R$');
    fireEvent.click(screen.getByRole('button', { name: 'Editar Garantia do LED' }));
    expect((screen.getByLabelText('Garantia (meses)') as HTMLInputElement).value).toBe('12');
    expect(screen.queryByLabelText(/Valor \(R\$/)).toBeNull();
  });

  it('UC-CVFAC-17 · a letra caixa pede o custo de cada uma, e pode ficar sem ele', async () => {
    const enviar = vi.fn().mockResolvedValue({});
    render(<RegrasDePrecoCard dados={{ tipos: TIPOS, modelos: [], regras: [regra({ id: 5, tipo: 'letra', nome: 'Letra ACM', modo: 'unidade', valor: 95, a_partir_de: 40, fator: null })] }} materiais={[]} enviar={enviar} />);
    fireEvent.click(screen.getByRole('button', { name: 'Editar Letra ACM' }));
    fireEvent.change(screen.getByLabelText('Custo de cada letra (R$, opcional)'), { target: { value: '38,50' } });
    fireEvent.click(screen.getByRole('button', { name: 'Gravar regra' }));
    await waitFor(() => expect(enviar).toHaveBeenCalledTimes(1));
    expect(enviar.mock.calls[0]).toEqual(['PUT', '/comunicacao-visual/api/regras-de-preco/5', expect.objectContaining({ tipo: 'letra', valor: 95, fator: 38.5 })]);
  });

  it('UC-CVREG-22 · oferece as regras comuns que faltam, sem inventar preço, e quem informa é a pessoa', async () => {
    const enviar = vi.fn().mockResolvedValue({});
    render(<RegrasDePrecoCard dados={{ tipos: TIPOS, modelos: [], regras: [regra({ tipo: 'led', nome: 'LED', modo: 'unidade', valor: 2, a_partir_de: 40, fator: 1 })] }} materiais={[]} enviar={enviar} />);
    const comuns = [...document.querySelectorAll('[data-contract="regras-comuns"] button')].map((b) => b.textContent?.trim());
    expect(comuns).toEqual(['Letra caixa', 'Estrutura metálica']); // LED já tem preço
    fireEvent.click(screen.getByRole('button', { name: 'Estrutura metálica' }));
    const preco = screen.getByLabelText('Valor (R$ a barra inteira)') as HTMLInputElement;
    expect([(screen.getByLabelText('Nome') as HTMLInputElement).value, preco.value, preco.required]).toEqual(['Estrutura metálica', '', true]);
    fireEvent.change(preco, { target: { value: '90,50' } });
    fireEvent.change(screen.getByLabelText('Comprimento da barra (m)'), { target: { value: '6' } });
    fireEvent.click(screen.getByRole('button', { name: 'Gravar regra' }));
    await waitFor(() => expect(enviar).toHaveBeenCalledTimes(1));
    expect(enviar.mock.calls[0]!.slice(0, 2)).toEqual(['POST', '/comunicacao-visual/api/regras-de-preco']);
    expect(enviar.mock.calls[0]![2]).toMatchObject({ tipo: 'estrutura', nome: 'Estrutura metálica', modo: 'barra', valor: 90.5, a_partir_de: 6 });
  });
});
