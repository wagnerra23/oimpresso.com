/**
 * Orçamento da fachada, opções na proposta e veículo (UC-CVFAC-10..12, UC-CVENV-07 e 08 · US-COMVIS-066 a 068).
 * A conta é da API (OrcamentoDaFachadaContratoTest, EnvelopamentoContratoTest); aqui, o que a TELA oferece e manda.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';

const post = vi.fn();
let enviado: unknown = null;
vi.mock('@inertiajs/react', () => ({
  router: { reload: vi.fn(), visit: vi.fn() }, Head: () => null, usePage: () => ({ props: { errors: {} }, url: '/' }),
  useForm: () => ({ processing: false, data: { comentario: '' }, setData: vi.fn(), errors: {}, transform: (f: () => unknown) => { enviado = f(); }, post }),
}));
vi.mock('@/Components/shared/QuadroAssinatura', () => ({ QuadroAssinatura: ({ onChange }: { onChange: (p: string) => void }) => <button type="button" onClick={() => onChange('data:image/png;base64,AAAA')}>assinar no quadro</button> }));
vi.mock('@/Components/ui/select', () => ({ // o Select do DS abre em portal com ponteiro, que o jsdom não tem
  Select: ({ value, onValueChange, children }: { value: string; onValueChange: (v: string) => void; children: React.ReactNode }) => <select aria-label="escolha" value={value} onChange={(e) => onValueChange(e.target.value)}>{children}</select>,
  SelectTrigger: () => null, SelectValue: () => null, SelectContent: ({ children }: { children: React.ReactNode }) => <>{children}</>,
  SelectItem: ({ value, children }: { value: string; children: React.ReactNode }) => <option value={value}>{children}</option>,
}));

import AceitePublico from '@/Pages/ComunicacaoVisual/AceitePublico';
import { RegrasDoOrcamento, RegrasNaPeca, type Regra, type RegrasDePreco } from '@/Pages/ComunicacaoVisual/_components/RegrasNaCalculadora';
import { MapaDePaineis, Veiculo } from '@/Pages/ComunicacaoVisual/_components/Veiculo';

const regra = (x: Partial<Regra>): Regra => ({ id: 1, tipo: 'letra', nome: 'Letra ACM', modo: 'unidade', valor: 60, a_partir_de: 10, material_id: null, contato_id: null, cliente: null, vale_de: null, vale_ate: null, ativo: true, ...x });
const R: RegrasDePreco = { tipos: {}, modelos: [], regras: [regra({}), regra({ id: 2, valor: 95, a_partir_de: 40 }), regra({ id: 3, tipo: 'veiculo', nome: 'Hatch · capô', valor: 280 }), regra({ id: 4, tipo: 'estrutura', nome: 'Metalon', modo: 'barra', valor: 90 }), regra({ id: 5, tipo: 'instalacao_horario', nome: 'Noite', modo: 'percentual', valor: 50 }), regra({ id: 6, tipo: 'instalacao_diaria', nome: 'Diária', valor: 90 })] };
const doc = { empresa: 'Empresa Teste', numero: 'ORC-1', data_emissao: null, data_validade: null, subtotal: 200, desconto: 0, extras: 0, custo_instalacao: 0, custo_entrega: 0, total: 200, situacao: 'aberto' as const, decisao: null,
  itens: [{ descricao: 'PADARIA', largura_m: 0.3, altura_m: 0.45, quantidade: 8, subtotal: 200, por_peca: true }] };

afterEach(() => { vi.restoreAllMocks(); post.mockReset(); });

describe('Orçamento da fachada', () => {
  it('UC-CVFAC-10 · a peça oferece uma letra por família, o veículo e a estrutura', () => {
    const mudar = vi.fn();
    render(<RegrasNaPeca id="a" peca={{}} temMaterial={false} regras={R} editavel mudar={mudar} />);
    expect(screen.getAllByRole('option').map((o) => o.textContent)).toEqual(['Cobra por m²', 'Letra ACM, por letra', expect.stringContaining('Hatch · capô')]);
    fireEvent.change(screen.getByLabelText('escolha'), { target: { value: '3' } });
    expect(mudar).toHaveBeenCalledWith({ regra_peca_id: 3 });
    fireEvent.click(screen.getByLabelText(/Metalon/));
    expect(mudar).toHaveBeenLastCalledWith({ regras: [4] });
  });

  it('UC-CVFAC-11 · noite e diárias só aparecem com regra cadastrada', () => {
    const set = vi.fn();
    const base = { km: 0, pessoas: 2, horas: 8, altura_m: 0, equipamentos: [] };
    const { unmount } = render(<RegrasDoOrcamento regras={R} urgencia={null} setUrgencia={vi.fn()} instalacao={base} setInstalacao={set} linhas={[]} editavel />);
    fireEvent.click(screen.getByLabelText(/^Noite \+/));
    expect(set).toHaveBeenCalledWith({ ...base, horarios: [5] });
    fireEvent.change(screen.getByLabelText('Diárias por pessoa'), { target: { value: '2' } });
    expect(set).toHaveBeenLastCalledWith({ ...base, diarias: 2 });
    unmount();
    render(<RegrasDoOrcamento regras={{ ...R, regras: [regra({ id: 9, tipo: 'instalacao_km' })] }} urgencia={null} setUrgencia={vi.fn()} instalacao={base} setInstalacao={set} linhas={[]} editavel />);
    expect(screen.queryByLabelText('Diárias por pessoa')).toBeNull();
  });

  it('UC-CVFAC-12 · o cliente compara as opções no mesmo link e vê o que fica por conta dele', () => {
    const { unmount } = render(<AceitePublico token="t" feito={null} orcamento={{ ...doc, por_conta_cliente: 'Ponto de energia', opcao_id: 1, opcoes: [{ id: 1, nome: 'Opção 1', total: 200 }, { id: 2, nome: 'Com luz', total: 500 }] }} />);
    expect(screen.getByText('Ponto de energia')).not.toBeNull();
    expect(document.querySelector('[data-contract="itens"]')?.textContent).not.toContain('0,3 ×');
    fireEvent.click(screen.getByRole('button', { name: /Opção 1/ }));
    expect(post).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: /Com luz/ }));
    expect([enviado, post.mock.calls[0]?.[0]]).toEqual([{ opcao: 2 }, '/orcamento-cv/t/opcao']);
    unmount();
    render(<AceitePublico token="t" feito={null} orcamento={doc} />);
    expect(document.querySelector('[data-contract="opcoes"]')).toBeNull();
  });
});

describe('Veículo na ficha da OS', () => {
  const agir = (f: () => Promise<void>) => { void f(); };
  const responde = (corpo: unknown) => { globalThis.fetch = vi.fn().mockResolvedValue({ status: 200, json: () => Promise.resolve(corpo) }) as unknown as typeof fetch; };
  const corpo = (n: number) => { const [u, i] = (globalThis.fetch as unknown as ReturnType<typeof vi.fn>).mock.calls[n]; return [i.method, u, i.body ? JSON.parse(i.body) : null]; };

  it('UC-CVENV-07 · a vistoria só salva com km, desenho, nome e aceite; a devolução, com tudo conferido', async () => {
    responde({});
    render(<Veiculo v={{ id: 4, placa: 'ABC1D23', devolvida_em: null, atrasado: true, devolver_em: '2026-10-22T17:00:00-03:00' }} conferir={{ a: 'Sem bolhas', b: 'Limpo' }} cuidados="Não lave" pode ocupado={false} agir={agir} />);
    expect(screen.getByText(/Atrasado: era 22\/10 17:00/)).not.toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Fazer vistoria' }));
    const salvar = screen.getByRole('button', { name: 'Salvar vistoria' });
    fireEvent.change(screen.getByLabelText('Quilometragem'), { target: { value: '84.210' } });
    fireEvent.click(screen.getByRole('button', { name: 'assinar no quadro' }));
    fireEvent.change(screen.getByLabelText('Nome de quem assinou'), { target: { value: 'Cliente E' } });
    expect(salvar).toHaveProperty('disabled', true);
    fireEvent.click(screen.getByRole('checkbox'));
    fireEvent.click(salvar);
    await waitFor(() => expect((globalThis.fetch as unknown as ReturnType<typeof vi.fn>).mock.calls).toHaveLength(2));
    expect(corpo(0)).toEqual(['PUT', '/comunicacao-visual/api/veiculos/4', { km: 84210 }]);
    expect(corpo(1)).toEqual(['POST', '/comunicacao-visual/api/veiculos/4/vistoria', { nome: 'Cliente E', png: 'data:image/png;base64,AAAA', aceite: true }]);
    fireEvent.click(await screen.findByRole('button', { name: 'Conferir e devolver' }));
    const devolver = screen.getByRole('button', { name: 'Devolver veículo' });
    fireEvent.change(screen.getByLabelText('Quem levou'), { target: { value: 'Cliente E' } });
    fireEvent.click(screen.getByText('Sem bolhas'));
    expect(devolver).toHaveProperty('disabled', true);
    fireEvent.click(screen.getByText('Limpo'));
    expect(devolver).toHaveProperty('disabled', true); // o cliente não assinou a vistoria: só devolve ciente (UC-CVFIC-12)
    fireEvent.click(screen.getByText(/Devolver mesmo assim/));
    fireEvent.click(devolver);
    await waitFor(() => expect(corpo(2)[2]).toEqual({ devolvida_a: 'Cliente E', conferido: ['a', 'b'], cuidados: 'Não lave', sem_vistoria: true }));
  });

  it('UC-CVENV-08 · o mapa mostra os painéis numerados e onde cada um começa', async () => {
    responde({ paineis: [{ numero: 1, de_m: 0, ate_m: 1.37, largura_m: 1.37, altura_m: 1.5, sobrepoe_m: 0 }, { numero: 2, de_m: 1.35, ate_m: 2, largura_m: 0.65, altura_m: 1.5, sobrepoe_m: 0.02 }] });
    render(<MapaDePaineis pecas={[{ id: 1, descricao: 'Lateral', largura_m: 2, altura_m: 1.5 }]} />);
    fireEvent.click(screen.getByRole('button', { name: 'Painéis de Lateral' }));
    expect(await screen.findByText('Painel 2: 0,65 × 1,5 m, começa em 1,35 m, 2 cm por cima do 1')).not.toBeNull();
    expect(corpo(0)[1]).toBe('/comunicacao-visual/api/paineis?largura=2&altura=1.5&bobina=1.37&sobreposicao=0.02');
  });
});
