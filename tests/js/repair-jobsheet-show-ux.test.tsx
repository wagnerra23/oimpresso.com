/**
 * Repair/JobSheet/Show — listas deferidas desenhadas e confirmação de etapa no Dialog do DS.
 *
 * @covers-us UC-JSS-06 UC-JSS-07
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'

vi.mock('@inertiajs/react', () => ({
  Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a>,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
  router: { reload: vi.fn(), visit: vi.fn() },
}))
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}))
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }))

import JobSheetShow from '@/Pages/Repair/JobSheet/Show'

const job_sheet = {
  id: 12, job_sheet_no: 'JS0012', contact_id: null, contact_name: 'Cliente Teste', service_type: null,
  brand_name: null, device_name: null, device_model_name: null, serial_no: null, security_pwd: null,
  security_pattern: null, delivery_date: null, estimated_cost: null, estimated_cost_formatted: null,
  defects: null, product_condition: null, product_configuration: null,
  status: { id: 1, name: 'Em reparo', color: 'blue' }, technician: { id: null, name: null },
  business_location: { id: null, name: null }, comment_by_ss: null, checklist: [], current_stage_id: null,
  created_at: null, updated_at: null,
}
const fsm = { in_pipeline: true, endpoints: { actions: '/a', execute: '/e', start_pipeline: '/s' } }
const permissions = { edit: true, delete: false, print: true }

const acoes = {
  job_sheet_id: 12,
  current_stage: { key: 'reparo', name: 'Em reparo', color: 'blue' },
  in_pipeline: true,
  actions: [{
    key: 'concluir', label: 'Concluir reparo', target_stage: { key: 'pronto', name: 'Pronto', color: 'green' },
    is_critical: true, requires_confirmation: true, has_side_effect: false, can_execute: true,
  }],
}

afterEach(() => {
  cleanup()
  vi.unstubAllGlobals()
})

describe('Repair/JobSheet/Show', () => {
  it('UC-JSS-06 · peças, anexos e timeline que chegam do servidor aparecem na tela', () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: true, json: async () => acoes }))
    render(
      <JobSheetShow
        {...({
          job_sheet, fsm, permissions,
          parts: [{ id: 1, variation_name: 'Tela LCD', quantity: 1, unit: 'un' }],
          anexos: [{ id: 2, url: '/f/a.jpg', name: 'foto-entrada.jpg', mime: 'image/jpeg' }],
          activities: [{ id: 3, description: 'OS criada', causer: 'Ana', created_at: null }],
        } as never)}
      />,
    )
    expect(screen.getByTestId('jobsheet-pecas').textContent).toContain('Tela LCD')
    expect(screen.getByTestId('jobsheet-anexos').querySelector('a')?.getAttribute('href')).toBe('/f/a.jpg')
    expect(screen.getByTestId('jobsheet-timeline').textContent).toContain('OS criada')
  })

  it('UC-JSS-07 · ação crítica pede confirmação num dialog acessível, e Cancelar não executa', async () => {
    const fetchSpy = vi.fn().mockResolvedValue({ ok: true, json: async () => acoes })
    vi.stubGlobal('fetch', fetchSpy)
    render(<JobSheetShow {...({ job_sheet, fsm, permissions } as never)} />)
    fireEvent.click(await screen.findByRole('button', { name: /Concluir reparo/ }))
    const dialogo = screen.getByRole('dialog')
    expect(dialogo.textContent).toContain('Confirmar: Concluir reparo')
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }))
    expect(screen.queryByRole('dialog')).toBeNull()
    expect(fetchSpy.mock.calls.some(([url]) => url === '/e')).toBe(false)
  })
})
