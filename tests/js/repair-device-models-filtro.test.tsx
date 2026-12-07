/**
 * Repair/DeviceModels/Index — escolher a marca já filtra (sem o botão "Filtrar").
 *
 * @covers-us UC-DMIDX-09
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'

const get = vi.fn()

vi.mock('@inertiajs/react', () => ({
  Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a>,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
  router: { get: (...a: unknown[]) => get(...a) },
}))
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}))
vi.mock('@/Components/shared/ModuleTabs', () => ({ default: () => null }))
// Select do DS trocado por <select> nativo só no teste: o que se prova é a reação da TELA à
// escolha, não o comportamento do Radix (que tem o próprio teste).
vi.mock('@/Components/ui/select', () => ({
  Select: ({ value, onValueChange, children }: any) => (
    <select data-testid="sel" value={value} onChange={(e) => onValueChange(e.target.value)}>
      {children}
    </select>
  ),
  SelectTrigger: () => null,
  SelectValue: () => null,
  SelectContent: ({ children }: any) => <>{children}</>,
  SelectItem: ({ value, children }: any) => <option value={value}>{children}</option>,
}))

import DeviceModelsIndex from '@/Pages/Repair/DeviceModels/Index'

afterEach(() => {
  cleanup()
  get.mockReset()
  localStorage.clear()
})

describe('Repair/DeviceModels/Index · filtro', () => {
  it('UC-DMIDX-09 · escolher a marca recarrega a lista filtrada na hora', () => {
    render(
      <DeviceModelsIndex
        {...({ filters: {}, models: [], kpis: { total: 0, brands: 0, categories: 0 }, brands: { '7': 'Marca X' }, devices: {} } as never)}
      />,
    )
    expect(screen.queryByRole('button', { name: /Filtrar/ })).toBeNull()
    fireEvent.change(screen.getAllByTestId('sel')[0], { target: { value: '7' } })
    expect(get).toHaveBeenCalledWith(
      '/repair/device-models',
      { brand_id: '7', device_id: undefined },
      expect.objectContaining({ only: ['models', 'filters'] }),
    )
  })
})
