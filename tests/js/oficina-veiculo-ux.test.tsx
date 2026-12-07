/**
 * OficinaAuto/Vehicles/{Show,Edit} — atalhos e leitura do cadastro de veículo.
 *
 * @covers-us UC-OVS-03 UC-OVS-04 UC-OVE-04 UC-OVI-04
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'

let dados: Record<string, unknown> = {}
const setData = vi.fn((arg: unknown) => {
  if (typeof arg === 'function') dados = (arg as (d: Record<string, unknown>) => Record<string, unknown>)(dados)
})

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a>,
  useForm: (inicial: Record<string, unknown>) => {
    if (Object.keys(dados).length === 0) dados = { ...inicial }
    return { data: inicial, setData, put: vi.fn(), post: vi.fn(), processing: false, errors: {} }
  },
}))
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}))

import VehiclesShow from '@/Pages/OficinaAuto/Vehicles/Show'
import VehiclesEdit from '@/Pages/OficinaAuto/Vehicles/Edit'

const base = {
  id: 5,
  plate: 'TST1A23',
  secondary_plate: null,
  chassis: null,
  secondary_chassis: null,
  vehicle_type: 'caminhao',
  manufacture_year: null,
  model_year: null,
  renavam: null,
  engine: null,
  mileage_at_entry: null,
  next_service_km: null,
  next_service_date: null,
  fuel_type: null,
  color: null,
  current_status: null,
  notes: null,
  legacy_id: null,
}

afterEach(() => {
  cleanup()
  setData.mockClear()
  dados = {}
  vi.unstubAllGlobals()
})

describe('Veículo', () => {
  it('UC-OVS-03 · "Nova OS" da ficha abre a OS já com este veículo', () => {
    render(<VehiclesShow {...({ vehicle: { ...base, service_orders: [] } } as never)} />)
    const link = screen.getByText('Nova OS').closest('a')
    // O Create lê ?vehicle= para pré-selecionar; ?vehicle_id= nunca preenchia.
    expect(link?.getAttribute('href')).toBe('/oficina-auto/ordens-servico/create?vehicle=5')
  })

  it('UC-OVS-04 · histórico longo mostra as mais recentes e "Ver todas" abre o resto', () => {
    const service_orders = Array.from({ length: 12 }, (_, i) => ({
      id: i + 1,
      status: 'concluida',
      entered_at: `2026-0${(i % 9) + 1}-10T10:00:00`,
      notes: null,
    }))
    render(<VehiclesShow {...({ vehicle: { ...base, service_orders } } as never)} />)
    const lista = screen.getByTestId('historico-os')
    expect(lista.querySelectorAll('li').length).toBe(8)
    expect(screen.getByText('Histórico de OS (12)')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: 'Ver todas as 12 OS' }))
    expect(screen.getByTestId('historico-os').querySelectorAll('li').length).toBe(12)
  })

  it('UC-OVE-04 · no Edit, Buscar consulta a placa e anuncia o retorno', async () => {
    const fetchSpy = vi.fn().mockResolvedValue({
      ok: true,
      json: async () => ({ found: true, data: { fields: { color: 'BRANCO' }, brand_model_label: 'VOLVO FH' } }),
    })
    vi.stubGlobal('fetch', fetchSpy)
    render(<VehiclesEdit {...({ vehicle: base, vehicleTypes: { caminhao: 'Caminhão' } } as never)} />)
    fireEvent.click(screen.getByRole('button', { name: /Buscar/ }))
    await waitFor(() =>
      expect(screen.getByTestId('consulta-placa-retorno').textContent).toBe('Dados encontrados: VOLVO FH.'),
    )
    expect(fetchSpy).toHaveBeenCalledWith('/oficina-auto/veiculos/consulta-placa', expect.objectContaining({ method: 'POST' }))
    expect(dados.color).toBe('BRANCO')
    expect(screen.getByTestId('consulta-placa-retorno').getAttribute('aria-live')).toBe('polite')
  })
})

// ─── Lista de veículos ──────────────────────────────────────────────────────
vi.mock('@/Pages/OficinaAuto/ProducaoOficina/_components/ServiceOrderRichSheet', () => ({ default: () => null }))
vi.mock('@/Components/shared/ModuleTabs', () => ({ default: () => null }))

import VehiclesIndex from '@/Pages/OficinaAuto/Vehicles/Index'

describe('Lista de veículos', () => {
  const props = {
    vehicles: { data: [], current_page: 1, last_page: 1, per_page: 20, total: 0, from: null, to: null },
    kpis: { disponivel: 0, locada: 0, manutencao: 0, atrasada: 0, total: 0 },
    filters: { q: '', status: 'all' },
  }

  it('UC-OVI-04 · "/" leva o foco à busca, e não rouba a tecla de quem está digitando', () => {
    render(<VehiclesIndex {...(props as never)} />)
    const busca = screen.getByLabelText('Buscar veículo ou cliente')
    fireEvent.keyDown(window, { key: '/' })
    expect(document.activeElement).toBe(busca)
    expect(busca.getAttribute('aria-keyshortcuts')).toBe('/')
  })

  it('UC-OVI-04 · não há mais o seletor "Grade Avançada" que mostrava a mesma tabela', () => {
    render(<VehiclesIndex {...(props as never)} />)
    expect(screen.queryByRole('group', { name: 'Modo de visualização' })).toBeNull()
  })
})
