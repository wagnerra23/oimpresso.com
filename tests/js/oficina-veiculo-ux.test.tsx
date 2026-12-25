/**
 * OficinaAuto/Vehicles/Edit — consulta de placa. A lista e a ficha estão em oficina-veiculos.test.tsx.
 *
 * @covers-us UC-OVE-04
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
