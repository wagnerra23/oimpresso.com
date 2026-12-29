/**
 * Repair/JobSheet/Index — achar a OS sem rolar e recuperar quando a busca falha.
 *
 * @covers-us UC-JSIDX-09 UC-JSIDX-10 UC-JSIDX-11
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'

vi.mock('@inertiajs/react', () => ({
  Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a>,
  router: { visit: vi.fn(), get: vi.fn() },
  usePage: () => ({ props: {}, url: '/repair/job-sheet' }),
}))
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}))
vi.mock('@/Components/shared/ModuleTabs', () => ({ default: () => null }))
vi.mock('@/Components/shared/PageHeaderTabs', () => ({ default: () => null }))

import JobSheetIndex from '@/Pages/Repair/JobSheet/Index'

const props = {
  filters: { business_locations: {}, customers: {}, status_dropdown: {}, service_staffs: {} },
  flags: { is_user_service_staff: false, show_serial_no: false, enable_brand_in_job_sheet: false },
  datatable_url: '/repair/job-sheet',
}

const linha = (id: number, no: string, customer: string, device: string) => ({
  id,
  job_sheet_no: no,
  customer,
  device,
  device_model: null,
  brand: null,
  // O endpoint é o mesmo do Blade: `status` é HTML; a tela usa o nome puro.
  status: '<span class="label">Em reparo</span>',
  status_nome: 'Em reparo',
  status_color: '#336699',
  technecian: null,
  location: null,
  created_at: null,
})

afterEach(() => {
  cleanup()
  vi.unstubAllGlobals()
})

describe('Repair/JobSheet/Index', () => {
  it('UC-JSIDX-09 · a busca filtra por nº, cliente ou aparelho e "/" leva até ela', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue({
        ok: true,
        json: async () => ({ data: [linha(1, 'JS0001', 'Ana Teste', 'Celular A'), linha(2, 'JS0002', 'Bruno Teste', 'Tablet B')] }),
      }),
    )
    render(<JobSheetIndex {...(props as never)} />)
    await waitFor(() => expect(screen.getByText('JS0001')).toBeTruthy())
    const busca = screen.getByLabelText('Buscar OS por número, cliente ou aparelho')
    fireEvent.keyDown(window, { key: '/' })
    expect(document.activeElement).toBe(busca)
    fireEvent.change(busca, { target: { value: 'tablet' } })
    expect(screen.queryByText('JS0001')).toBeNull()
    expect(screen.getByText('JS0002')).toBeTruthy()
    expect(screen.getByText(/1 de 2 OS/)).toBeTruthy()
  })

  it('UC-JSIDX-11 · a linha leva à OS pelo id e mostra o status sem HTML', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: true, json: async () => ({ data: [linha(7, 'JS0007', 'Ana Teste', 'Celular A')] }) }))
    render(<JobSheetIndex {...(props as never)} />)
    await waitFor(() => expect(screen.getByText('JS0007')).toBeTruthy())
    expect(screen.getByText('JS0007').closest('a')?.getAttribute('href')).toBe('/repair/job-sheet/7')
    expect(screen.getByText('Em reparo')).toBeTruthy()
    expect(document.body.textContent).not.toContain('<span')
  })

  it('UC-JSIDX-10 · falha ao carregar oferece "Tentar de novo", que refaz a busca', async () => {
    const fetchSpy = vi
      .fn()
      .mockRejectedValueOnce(new Error('rede'))
      .mockResolvedValueOnce({ ok: true, json: async () => ({ data: [linha(1, 'JS0001', 'Ana Teste', 'Celular A')] }) })
    vi.stubGlobal('fetch', fetchSpy)
    render(<JobSheetIndex {...(props as never)} />)
    const botao = await screen.findByRole('button', { name: 'Tentar de novo' })
    fireEvent.click(botao)
    await waitFor(() => expect(screen.getByText('JS0001')).toBeTruthy())
    expect(fetchSpy).toHaveBeenCalledTimes(2)
  })
})
