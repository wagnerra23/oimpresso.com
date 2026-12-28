/**
 * Aprovar o orçamento e a lista de orçamentos salvos, na tela da gráfica.
 *   UC-CVOS-12 · o botão diz o que falta (cliente, aprovação interna) antes do clique;
 *   UC-CVOS-13 · a OS criada vira link, e a versão nova diz que muda a OS que existe;
 *   UC-CVSAL-11 · a lista mostra o cliente e busca no servidor;
 *   UC-CVARQ-08 · cada arquivo vai num envio, e o grande demais nem sai da tela.
 * O que NÃO prova: as regras no servidor (Pest VersoesDoOrcamento, CombinadoMediaEGrande, OrcamentoSalvarReabrir e OrcamentoArquivos).
 */
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';

const router = vi.hoisted(() => ({ reload: vi.fn(), get: vi.fn(), visit: vi.fn(), replace: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children?: ReactNode }) => children,
  Link: ({ children, href }: { children?: ReactNode; href?: string }) => <a href={href}>{children}</a>,
  router,
  usePage: () => ({ props: { shell: { menu: [] }, errors: {} }, url: '/' }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children?: ReactNode }) => <div>{children}</div> }));
vi.mock('@/Pages/Sells/_components/CustomerSearchAutocomplete', () => ({ default: () => null }));
vi.mock('../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/CartoesNoTrabalho', () => ({ default: () => null }));

import Index from '@/Pages/ComunicacaoVisual/Index';
import { ListaDeOrcamentos } from '@/Pages/ComunicacaoVisual/_components/ListaDeOrcamentos';
import type { OrcamentoResumo } from '@/Pages/ComunicacaoVisual/_components/orcamentoSalvo';

const contrato = (id: string) => document.querySelector(`[data-contract="${id}"]`);
const responde = (corpo: unknown, status = 200) => { const f = vi.fn(async () => ({ ok: status < 300, status, json: async () => corpo })); vi.stubGlobal('fetch', f); return f as unknown as ReturnType<typeof vi.fn>; };
afterEach(() => { cleanup(); vi.unstubAllGlobals(); router.reload.mockClear(); });

const orcamento = (x: object = {}) => ({
  id: 9, numero: 'ORC-9', status: 'rascunho', desconto: 0, extras: 0, custo_instalacao: 0, custo_entrega: 0, subtotal: 120, total_acabamentos: 0, total: 120, os: null, arquivos: [], cliente: { id: 1, nome: 'Padaria', celular: null },
  itens: [{ material_id: null, descricao: 'Adesivo', largura_m: 2, altura_m: 1, quantidade: 1, preco_unitario_m2: 60 }], ...x,
}) as never;
const linha = (x: Partial<OrcamentoResumo> = {}): OrcamentoResumo => ({ id: 9, numero: 'ORC-9', status: 'rascunho', total: 120, data_emissao: '2026-12-24', itens: 1, os: null, ...x });
const botao = (nome: RegExp | string) => screen.getByRole('button', { name: nome }) as HTMLButtonElement;

describe('aprovar', () => {
  it('UC-CVFAC-18 · serviço do contrato, sem material e sem medida, sai por unidade; com medida, em m²', () => {
    const { container, unmount } = render(<Index podeCriar recentes={[]} orcamento={orcamento({ itens: [{ material_id: null, descricao: 'Limpeza', largura_m: 1, altura_m: 1, quantidade: 2, preco_unitario_m2: 60 }] })} />);
    expect(contrato('sem-medida')?.textContent).toContain('60,00');
    expect(container.textContent).toContain('por unidade');
    expect(container.textContent).not.toContain('R$/m²'); // UC-CVFAC-19
    unmount();
    render(<Index podeCriar recentes={[]} orcamento={orcamento()} />);
    expect(contrato('sem-medida')).toBeNull();
    expect(document.body.textContent).toContain('R$/m²');
  });

  it('UC-CVOS-12 · sem cliente, o botão fica travado e diz por quê; o link para o cliente continua', () => {
    render(<Index podeCriar recentes={[]} orcamento={orcamento({ cliente: null })} />);
    expect(botao('Aprovar e criar OS').disabled).toBe(true);
    expect(contrato('segura-aprovar')?.textContent).toContain('Escolha o cliente e salve antes de criar a OS.');
    expect(botao('Link para o cliente').disabled).toBe(false);
    cleanup();
    render(<Index podeCriar recentes={[]} orcamento={orcamento()} />);
    expect(botao('Aprovar e criar OS').disabled).toBe(false);
    expect(contrato('segura-aprovar')).toBeNull();
  });

  it('UC-CVOS-12 · faltando aprovação interna, trava os dois botões e diz quem já deu; vale o estado da lista', () => {
    const feitas = [{ papel: 'comercial', nome: 'Bia', eu: false }];
    const { rerender } = render(<Index podeCriar recentes={[]} orcamento={orcamento({ aprovacoes: { faltam: ['financeiro'], feitas } })} />);
    expect([botao('Aprovar e criar OS').disabled, botao('Link para o cliente').disabled]).toEqual([true, true]);
    expect(contrato('segura-aprovar')?.textContent).toBe('Comercial: aprovado por Bia. Falta a aprovação do financeiro, de outra pessoa.');
    rerender(<Index podeCriar recentes={[linha({ faltam_aprovar: [], aprovaram: feitas })]} orcamento={orcamento({ aprovacoes: { faltam: ['financeiro'], feitas } })} />);
    expect(botao('Aprovar e criar OS').disabled).toBe(false); // a segunda chegou e a lista recarregou
  });

  it('UC-CVPNL-24 · cliente com empenho e nenhum escolhido: avisa ao lado de aprovar e grava a escolha', async () => {
    const funcoes = { repetir: false, perder: null, empenhos: [{ id: 4, numero: '2026NE4', contato_id: 1, saldo: 17 }] };
    const { rerender } = render(<Index podeCriar funcoes={funcoes} recentes={[linha({ contato_id: 1, empenho_id: null })]} orcamento={orcamento()} />);
    expect(contrato('empenho-ao-aprovar')?.textContent).toContain('Este cliente tem o empenho 2026NE4, saldo 17 m². Escolha qual vale, ou aprove sem empenho.');
    rerender(<Index podeCriar funcoes={funcoes} recentes={[linha({ contato_id: 1, empenho_id: 4 })]} orcamento={orcamento()} />);
    expect(contrato('empenho-ao-aprovar')?.textContent).toBe('Empenho 2026NE4, saldo 17 m²');
    rerender(<Index podeCriar funcoes={funcoes} recentes={[linha({ contato_id: 2 })]} orcamento={orcamento()} />);
    expect(contrato('empenho-ao-aprovar')).toBeNull();
  });

  it('UC-CVSAL-12 · reaberto, a peça diz a área cobrada e o motivo; com o preço mudado, não inventa', () => {
    const acm = { id: 5, nome: 'ACM', categoria: 'acm', unidade: 'm2', preco_venda_m2: 180, minimo_m2: null, perda_pct: 10 } as never;
    const item = { material_id: 5, descricao: 'Testeira', largura_m: 3.5, altura_m: 1.2, quantidade: 1, preco_unitario_m2: 180 };
    render(<Index podeCriar materiais={[acm]} recentes={[]} orcamento={orcamento({ subtotal: 831.6, total: 831.6, itens: [{ ...item, subtotal: 831.6 }] })} />);
    expect(contrato('cobranca-previa')?.textContent).toBe('Cobrado por 4,62 m² (10% de perda do material)');
    cleanup();
    render(<Index podeCriar materiais={[acm]} recentes={[]} orcamento={orcamento({ subtotal: 756, total: 756, itens: [{ ...item, subtotal: 756 }] })} />);
    expect(contrato('cobranca-previa')).toBeNull();
  });

  it('UC-CVOS-13 · aprovou: a OS vira link e a lista recarrega', async () => {
    const f = responde({ id: 31, numero: 'OS-2026-00031' }, 201);
    render(<Index podeCriar recentes={[]} orcamento={orcamento()} />);
    fireEvent.click(botao('Aprovar e criar OS'));
    fireEvent.click(botao('Confirmar: aprovar ORC-9'));
    await waitFor(() => expect(contrato('os-criada')?.textContent).toContain('OS-2026-00031 criada'));
    expect(f.mock.calls[0]![0]).toBe('/comunicacao-visual/api/orcamentos/9/aprovar');
    expect(screen.getByRole('link', { name: 'Abrir a OS-2026-00031' }).getAttribute('href')).toBe('/comunicacao-visual/ordens/31');
    expect(router.reload).toHaveBeenCalledWith({ only: ['recentes'] });
  });

  it('UC-CVOS-13 · versão nova: o texto e o botão dizem que ela muda a OS que já existe', async () => {
    responde({ id: 31, numero: 'OS-2026-00031' });
    render(<Index podeCriar recentes={[]} orcamento={orcamento({ versao: 2, altera_os: { numero: 'OS-2026-00031', versao: 2 } })} />);
    expect(screen.queryByRole('button', { name: 'Aprovar e criar OS' })).toBeNull();
    expect(screen.getByText(/Aprovar muda a OS-2026-00031, que já existe/)).toBeTruthy();
    fireEvent.click(botao('Aprovar e mudar a OS'));
    fireEvent.click(botao('Confirmar: aprovar ORC-9'));
    await waitFor(() => expect(contrato('os-criada')?.textContent).toContain('OS-2026-00031 atualizada com a versão 2'));
    cleanup();
    render(<Index podeCriar recentes={[]} orcamento={orcamento({ status: 'aprovado', versao: 2, os: { id: 31, numero: 'OS-2026-00031' }, aceite: { por: 'Bia', em: '2026-12-24' } })} />);
    expect(contrato('os-criada')?.textContent).toContain('atualizada com a versão 2');
    expect(contrato('aceite')?.textContent).toBe('Aceito pelo link por Bia em 24/12/2026.');
  });
});

describe('arquivos', () => {
  it('UC-CVARQ-08 · manda um arquivo por vez e avisa o que passa de 50 MB sem enviar', async () => {
    const f = responde([{ id: 1, nome: 'a.tif', url: '#' }], 201);
    render(<Index podeCriar recentes={[]} orcamento={orcamento()} />);
    const campo = contrato('arquivos')!.querySelector('input[type=file]') as HTMLInputElement;
    fireEvent.change(campo, { target: { files: [new File(['a'], 'a.tif'), new File(['b'], 'b.psd')] } });
    await waitFor(() => expect(f).toHaveBeenCalledTimes(2));
    expect(f.mock.calls.map(([, i]) => (i.body as FormData).getAll('arquivos[]').length)).toEqual([1, 1]);
    const grande = new File(['c'], 'grande.pdf');
    Object.defineProperty(grande, 'size', { value: 50 * 1024 * 1024 + 1 });
    fireEvent.change(campo, { target: { files: [grande] } });
    await waitFor(() => expect(screen.getByText(/grande\.pdf tem mais de 50 MB/)).toBeTruthy());
    expect(f).toHaveBeenCalledTimes(2);
  });
});

describe('orçamentos salvos', () => {
  it('UC-CVSAL-11 · cada cartão diz o cliente, a opção, a OS e o motivo da perda em português', () => {
    render(<ListaDeOrcamentos abertoId={null} itens={[linha({ cliente: 'Padaria Sol', opcao: 'Com luz', os: 'OS-2026-00031', os_id: 31 }), linha({ id: 8, numero: 'ORC-8', cliente: null, motivo_perda: 'O cliente ficou com outra opção' })]} />);
    const [a, b] = screen.getAllByRole('listitem');
    expect(a!.textContent).toMatch(/Padaria Sol.*ORC-9.*Opção: Com luz/);
    expect(within(a!).getByRole('link', { name: 'Ver a OS-2026-00031' }).getAttribute('href')).toBe('/comunicacao-visual/ordens/31');
    expect(b!.textContent).toMatch(/Sem cliente.*Perdido: o cliente ficou com outra opção/);
  });

  it('UC-CVSAL-11 · a busca vai ao servidor, e apagar volta aos mais novos', async () => {
    const f = responde([linha({ id: 2, numero: 'ORC-2', cliente: 'Padaria antiga' })]);
    render(<ListaDeOrcamentos abertoId={null} itens={[linha({ cliente: 'Ótica' })]} />);
    const busca = screen.getByLabelText('Buscar orçamento por cliente ou número');
    fireEvent.change(busca, { target: { value: 'padaria & cia' } });
    await waitFor(() => expect(screen.getByText('Padaria antiga')).toBeTruthy(), { timeout: 2000 });
    expect(f.mock.calls[0]![0]).toBe('/comunicacao-visual/api/orcamentos?busca=padaria%20%26%20cia');
    expect(screen.queryByText('Ótica')).toBeNull();
    fireEvent.change(busca, { target: { value: '' } });
    expect(screen.getByText('Ótica')).toBeTruthy();
    responde([]);
    fireEvent.change(busca, { target: { value: 'nada' } });
    await waitFor(() => expect(screen.getByRole('status').textContent).toContain('Nenhum orçamento com “nada”.'), { timeout: 2000 });
  });
});
