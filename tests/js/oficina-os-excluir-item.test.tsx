/**
 * OficinaAuto/ServiceOrders/{Edit,Show} — excluir item da OS pede confirmação no diálogo do DS.
 *
 * @covers-us UC-OED-11 UC-OED-12 UC-OSH-24 UC-OSH-25 UC-OSH-26
 *
 * Antes era `window.confirm()` nativo: fora do tema, sem dizer o que acontece e sem o nome do
 * botão. O que importa provar é o comportamento: nada é apagado antes de confirmar.
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'

let formState: { isDirty: boolean; errors: Record<string, string> } = { isDirty: false, errors: {} }
const visit = vi.fn()

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a>,
  router: { visit: (...a: unknown[]) => visit(...a), reload: vi.fn() },
  useForm: (inicial: Record<string, unknown>) => ({
    data: inicial,
    setData: vi.fn(),
    put: vi.fn(),
    processing: false,
    errors: formState.errors,
    isDirty: formState.isDirty,
  }),
}))
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}))
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }))
// Cards do Show que buscam dados por conta própria — fora do escopo deste caso.
vi.mock('@/Pages/OficinaAuto/ServiceOrders/_components/ApprovalGateCard', () => ({ default: () => null }))
vi.mock('@/Pages/OficinaAuto/ServiceOrders/_components/ServiceOrderStagePipeline', () => ({ default: () => null }))
vi.mock('@/Pages/OficinaAuto/ServiceOrders/_components/DviBudgetSection', () => ({ default: () => null }))
vi.mock('@/Pages/OficinaAuto/ServiceOrders/_components/FiscalSplitCard', () => ({ default: () => null }))
vi.mock('@/Pages/OficinaAuto/ServiceOrders/_components/ServiceOrderItemFormSheet', () => ({ default: () => null }))
vi.mock('@/Pages/OficinaAuto/ServiceOrders/_components/ServiceOrderFsmActionPanel', () => ({
  default: ({ serviceOrderId }: { serviceOrderId: number }) => <div data-testid="os-fsm-panel">painel {serviceOrderId}</div>,
}))

import ServiceOrdersEdit from '@/Pages/OficinaAuto/ServiceOrders/Edit'
import ServiceOrdersShow from '@/Pages/OficinaAuto/ServiceOrders/Show'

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
  vehicle: { id: 1, plate: 'TST1A23', secondary_plate: null, vehicle_type: 'caminhao' },
  items: [item],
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

  it('UC-OSH-24 · no Show, excluir abre o diálogo e o status sai como badge com rótulo', () => {
    vi.stubGlobal('fetch', fetchSpy)
    render(<ServiceOrdersShow {...({ order } as never)} />)
    expect(screen.getByText('Aberta')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: 'Excluir item' }))
    expect(screen.getByRole('alertdialog').textContent).toContain('Troca de lona de freio')
    expect(fetchSpy).not.toHaveBeenCalled()
  })

  it('UC-OSH-25 · o cabeçalho da OS mostra placa, Voltar, Imprimir OS e Editar', () => {
    vi.stubGlobal('fetch', fetchSpy)
    render(<ServiceOrdersShow {...({ order } as never)} />)
    expect(screen.getByText('TST1A23 (caminhao)')).toBeTruthy()
    expect(screen.getByRole('button', { name: /Imprimir OS/ })).toBeTruthy()
    expect(screen.getByText('Editar').closest('a')?.getAttribute('href')).toBe('/oficina-auto/ordens-servico/77/edit')
    expect(screen.getByText('Voltar').closest('a')?.getAttribute('href')).toBe('/oficina-auto/ordens-servico')
  })


  it('UC-OSH-26 · a tela da OS traz as ações de etapa (mesmo painel do quadro)', () => {
    vi.stubGlobal('fetch', fetchSpy)
    render(<ServiceOrdersShow {...({ order } as never)} />)
    expect(screen.getByRole('heading', { name: 'Avançar etapa' })).toBeTruthy()
    expect(screen.getByTestId('os-fsm-panel').textContent).toBe('painel 77')
  })
})
