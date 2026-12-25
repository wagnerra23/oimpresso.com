/**
 * OficinaAuto/ServiceOrders/{Edit,Show} — excluir item da OS pede confirmação no diálogo do DS.
 *
 * @covers-us UC-OED-11 UC-OED-12 UC-OED-21 UC-OSH-07 UC-OSH-24 UC-OSH-25 UC-OSH-26 UC-OSH-30
 *
 * Antes era `window.confirm()` nativo: fora do tema, sem dizer o que acontece e sem o nome do
 * botão. O que importa provar é o comportamento: nada é apagado antes de confirmar.
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'

let formState: { isDirty: boolean; errors: Record<string, string> } = { isDirty: false, errors: {} }
const visit = vi.fn()
const transform = vi.fn()

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a>,
  router: { visit: (...a: unknown[]) => visit(...a), reload: vi.fn(), post: vi.fn(), on: () => () => undefined },
  usePage: () => ({ props: { shell: { menu: [] } }, url: '/oficina-auto/ordens-servico/77' }),
  useForm: (inicial: Record<string, unknown>) => ({
    data: inicial,
    setData: vi.fn(),
    put: vi.fn(),
    transform,
    processing: false,
    errors: formState.errors,
    isDirty: formState.isDirty,
  }),
}))
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}))
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() } }))
// Pedaços do detalhe que buscam dados por conta própria — cada um tem o seu teste.
vi.mock('@/Pages/OficinaAuto/ServiceOrders/_components/ServiceOrderStageGate', () => ({
  default: ({ serviceOrderId, outrasAcoes }: { serviceOrderId: number; outrasAcoes?: (p: string | null) => React.ReactNode }) => (
    <div data-testid="os-proximo-passo">próximo {serviceOrderId}{outrasAcoes?.('iniciar_diagnostico')}</div>
  ),
}))
vi.mock('@/Pages/OficinaAuto/ServiceOrders/_components/ServiceOrderItemFormSheet', () => ({ default: () => null }))
vi.mock('@/Pages/OficinaAuto/ServiceOrders/_components/ServiceOrderFsmActionPanel', () => ({
  default: ({ serviceOrderId, omitir }: { serviceOrderId: number; omitir?: string | null }) => (
    <div data-testid="os-fsm-panel">painel {serviceOrderId} sem {omitir}</div>
  ),
}))

import ServiceOrdersEdit from '@/Pages/OficinaAuto/ServiceOrders/Edit'
import ServiceOrdersShow from '@/Pages/OficinaAuto/ServiceOrders/Show'
import ServiceOrderRichSheet from '@/Pages/OficinaAuto/ProducaoOficina/_components/ServiceOrderRichSheet'

const item = {
  id: 9,
  tipo: 'mao_obra',
  descricao: 'Troca de lona de freio',
  quantidade: 1,
  valor_unitario: 10,
  valor_total: 10,
}

const order = {
  id: 77,
  vehicle_id: 1,
  transaction_id: null,
  status: 'aberta',
  mileage_at_service: null,
  fuel_level_at_entry: null,
  entry_damages: [],
  entered_at: null,
  expected_completion: null,
  completed_at: null,
  delivered_at: null,
  notes: null,
  vehicle: { id: 1, plate: 'TST1A23', secondary_plate: null, vehicle_type: 'caminhao', nome: 'Caminhão' },
  contact: { id: 5, name: 'Cliente Teste', mobile: '48999990000' },
  current_stage: { key: 'em_diagnostico', name: 'Em diagnóstico', final: false },
  etapas: [
    { key: 'recepcao', name: 'Recepção', situacao: 'feita' },
    { key: 'em_diagnostico', name: 'Em diagnóstico', situacao: 'atual' },
    { key: 'aguardando_aprovacao', name: 'Aguardando aprovação', situacao: 'pendente' },
  ],
  items: [item],
  items_total: 10,
  dvi_items: [],
}

const fetchSpy = vi.fn()

afterEach(() => {
  cleanup()
  formState = { isDirty: false, errors: {} }
  fetchSpy.mockReset()
  visit.mockReset()
  vi.unstubAllGlobals()
})

describe('OS · excluir item', () => {
  it('UC-OED-11 · no Edit, excluir abre o diálogo com o nome do item e não apaga antes de confirmar', () => {
    vi.stubGlobal('fetch', fetchSpy)
    render(
      <ServiceOrdersEdit
        {...({ order, vehicles: [order.vehicle], statuses: { aberta: 'Aberta' } } as never)}
      />,
    )
    fireEvent.click(screen.getByRole('button', { name: 'Excluir item' }))
    const dialogo = screen.getByRole('alertdialog')
    expect(dialogo.textContent).toContain('Troca de lona de freio')
    expect(fetchSpy).not.toHaveBeenCalled()
    fireEvent.click(screen.getByRole('button', { name: 'Voltar' }))
    expect(fetchSpy).not.toHaveBeenCalled()
  })

  it('UC-OED-11 · confirmar no diálogo dispara a exclusão do item', () => {
    fetchSpy.mockResolvedValue({ ok: true, json: async () => ({}) })
    vi.stubGlobal('fetch', fetchSpy)
    render(
      <ServiceOrdersEdit
        {...({ order, vehicles: [order.vehicle], statuses: { aberta: 'Aberta' } } as never)}
      />,
    )
    fireEvent.click(screen.getByRole('button', { name: 'Excluir item' }))
    fireEvent.click(screen.getByRole('button', { name: 'Excluir item' }))
    expect(fetchSpy).toHaveBeenCalledWith(
      '/oficina-auto/ordens-servico/77/items/9',
      expect.objectContaining({ method: 'DELETE' }),
    )
  })

  it('UC-OED-12 · no Edit, sair com alteração não salva pede confirmação', () => {
    formState = { isDirty: true, errors: {} }
    render(
      <ServiceOrdersEdit
        {...({ order, vehicles: [order.vehicle], statuses: { aberta: 'Aberta' } } as never)}
      />,
    )
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }))
    expect(screen.getByText('Sair sem salvar?')).toBeTruthy()
    expect(visit).not.toHaveBeenCalled()
  })

  it('UC-OSH-24 · no detalhe, excluir abre o diálogo e só apaga depois de confirmar', async () => {
    fetchSpy.mockResolvedValue({ ok: true, json: async () => ({ ...order, items: [], items_total: 0 }) })
    vi.stubGlobal('fetch', fetchSpy)
    render(<ServiceOrdersShow {...({ order } as never)} />)
    fireEvent.click(screen.getByRole('button', { name: 'Excluir item' }))
    expect(screen.getByRole('alertdialog').textContent).toContain('Troca de lona de freio')
    expect(fetchSpy).not.toHaveBeenCalled()
    fireEvent.click(screen.getByRole('button', { name: 'Excluir item' }))
    expect(fetchSpy).toHaveBeenCalledWith(
      '/oficina-auto/ordens-servico/77/items/9',
      expect.objectContaining({ method: 'DELETE' }),
    )
    // O total vem do servidor: a tela relê a OS em vez de somar por conta própria.
    await waitFor(() => expect(screen.queryByText('Troca de lona de freio')).toBeNull())
    expect(screen.getByText('A orçar')).toBeTruthy()
  })

  it('UC-OSH-25 · o topo mostra placa, veículo, cliente e as ações Conversar, Imprimir e Editar', () => {
    vi.stubGlobal('fetch', fetchSpy)
    render(<ServiceOrdersShow {...({ order } as never)} />)
    expect(screen.getAllByText('TST1A23').length).toBeGreaterThan(0)
    expect(screen.getByRole('heading', { name: 'Caminhão' })).toBeTruthy()
    expect(screen.getByText('Cliente Teste')).toBeTruthy()
    expect(screen.getByRole('link', { name: /Conversar/ }).getAttribute('href')).toBe('https://wa.me/48999990000')
    expect(screen.getByRole('button', { name: /Imprimir/ })).toBeTruthy()
    expect(screen.getByRole('link', { name: /Editar/ }).getAttribute('href')).toBe('/oficina-auto/ordens-servico/77/edit')
    expect(screen.getByRole('link', { name: /Ordens de serviço/ }).getAttribute('href')).toBe('/oficina-auto/ordens-servico')
    // A página já trouxe a OS: nada de segunda leitura ao abrir.
    expect(fetchSpy).not.toHaveBeenCalled()
  })

  it('UC-OSH-26 · a tela da OS diz onde ela está e traz o próximo passo, sem repetir a ação principal', () => {
    vi.stubGlobal('fetch', fetchSpy)
    render(<ServiceOrdersShow {...({ order } as never)} />)
    const passos = screen.getByRole('list', { name: 'Etapas da OS' })
    expect(passos.querySelector('[aria-current="step"]')?.textContent).toBe('Diagnóstico')
    expect(screen.getByTestId('os-proximo-passo').textContent).toContain('próximo 77')
    expect(screen.getByTestId('os-fsm-panel').textContent).toBe('painel 77 sem iniciar_diagnostico')
  })

  it('UC-OSH-30 · as quatro partes da OS ficam em abas, e a gaveta mostra o mesmo detalhe', async () => {
    fetchSpy.mockResolvedValue({ ok: true, json: async () => ({ ...order, notes: 'Barulho no freio' }) })
    vi.stubGlobal('fetch', fetchSpy)
    render(<ServiceOrderRichSheet serviceOrderId={77} open onOpenChange={vi.fn()} />)
    expect(await screen.findByText('Barulho no freio')).toBeTruthy()
    expect(screen.getByRole('link', { name: /Tela cheia/ }).getAttribute('href')).toBe('/oficina-auto/ordens-servico/77')
    fireEvent.click(screen.getByRole('tab', { name: /Vistoria e fotos/ }))
    expect(screen.getByRole('button', { name: 'Adicionar primeiro item' })).toBeTruthy()
    fireEvent.click(screen.getByRole('tab', { name: /Aprovação/ }))
    expect(screen.getByText(/orçamento ainda não foi enviado/)).toBeTruthy()
    // O cliente aprova os itens da OS: com item lançado dá para pedir, mesmo sem vistoria (UC-OSH-38).
    expect((screen.getByRole('button', { name: 'Pedir aprovação' }) as HTMLButtonElement).disabled).toBe(false)
    expect(screen.queryByText('Barulho no freio')).toBeNull()
  })

  it('UC-OSH-07 · item em atenção na vistoria vai ao orçamento uma vez só', async () => {
    const dvi = { id: 3, categoria: 'freios', descricao: 'Lona traseira', severity: 'atencao', recomendacao: null, valor_recomendado: 80, budget_item_id: null }
    fetchSpy.mockResolvedValue({ ok: false, status: 409, json: async () => ({ message: 'Item da vistoria já está no orçamento.' }) })
    vi.stubGlobal('fetch', fetchSpy)
    render(<ServiceOrdersShow {...({ order: { ...order, dvi_items: [dvi] } } as never)} />)
    fireEvent.click(screen.getByRole('tab', { name: /Vistoria e fotos/ }))
    fireEvent.click(screen.getByRole('button', { name: 'Levar Lona traseira ao orçamento' }))
    expect(fetchSpy).toHaveBeenCalledWith(
      '/oficina-auto/ordens-servico/77/dvi/3/to-orcamento',
      expect.objectContaining({ method: 'POST' }),
    )
    expect(await screen.findByText('No orçamento')).toBeTruthy()
    expect(screen.queryByRole('button', { name: /ao orçamento/ })).toBeNull()
  })

  it('UC-OED-21 · com a função ligada, salvar leva a versão que esta tela abriu; desligada, nada muda', () => {
    render(<ServiceOrdersEdit {...({ order, vehicles: [], statuses: {} } as never)} />)
    expect(transform).not.toHaveBeenCalled()
    cleanup()
    render(<ServiceOrdersEdit {...({ order, vehicles: [], statuses: {}, versao: 'v1' } as never)} />)
    expect((transform.mock.calls.at(-1)?.[0] as (d: object) => object)({ notes: 'x' })).toEqual({ notes: 'x', versao: 'v1' })
  })
})
