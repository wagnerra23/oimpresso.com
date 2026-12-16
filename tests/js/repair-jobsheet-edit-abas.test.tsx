/**
 * Repair/JobSheet/Edit — seções no SubNav do DS (tablist) e resumo da recusa do servidor.
 * Só apresentação: payload e endpoint do `put` seguem os do controller (UC-JSE-01..06).
 *
 * @covers-us UC-JSE-07 UC-JSE-08
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'

let erros: Record<string, string> = {}
vi.mock('@inertiajs/react', () => ({
  Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a>,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
  usePage: () => ({ url: '/repair/job-sheet/7/edit' }),
  useForm: (inicial: Record<string, unknown>) => ({
    data: inicial, setData: vi.fn(), processing: false, errors: erros, put: vi.fn(),
  }),
}))
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}))

import JobSheetEdit from '@/Pages/Repair/JobSheet/Edit'

const job_sheet = {
  id: 7, job_sheet_no: 'JS0007', contact_id: 3, service_type: null, brand_id: null, device_id: null,
  device_model_id: null, security_pwd: null, security_pattern: null, serial_no: null, status_id: null,
  delivery_date: null, estimated_cost: null, product_configuration: null, defects: null,
  product_condition: null, service_staff: null, pick_up_on_site_addr: null, comment_by_ss: null,
  custom_field_1: null, custom_field_2: null, custom_field_3: null, custom_field_4: null,
  custom_field_5: null, checklist: ['Carregador'],
}
const options = {
  repair_statuses: {}, device_models: {}, brands: {}, devices: {}, technecians: {}, customer_groups: {},
  repair_settings: {},
}

afterEach(() => {
  cleanup()
  erros = {}
})

describe('Repair/JobSheet/Edit', () => {
  it('UC-JSE-07 · as seções são abas do DS, fora do form, e trocar de aba não envia a OS', () => {
    render(<JobSheetEdit {...({ job_sheet, options } as never)} />)
    expect(screen.getByRole('tablist', { name: 'Seções da OS' })).toBeTruthy()
    const abas = screen.getAllByRole('tab')
    expect(abas.map((a) => a.textContent)).toEqual(['Cliente', 'Aparelho', 'Defeitos', 'Checklist'])
    expect(abas[0].getAttribute('aria-selected')).toBe('true')
    // Os botões do SubNav não declaram type: fora do <form> eles nunca submetem.
    for (const a of abas) expect(a.closest('form')).toBeNull()

    fireEvent.click(screen.getByRole('tab', { name: 'Aparelho' }))
    expect(screen.getByRole('tab', { name: 'Aparelho' }).getAttribute('aria-selected')).toBe('true')
    expect(screen.getByRole('tabpanel', { name: 'Aparelho' })).toBeTruthy()
    expect(screen.getByLabelText('Prazo de entrega')).toBeTruthy()

    fireEvent.click(screen.getByRole('tab', { name: 'Checklist' }))
    expect(screen.getByRole('tabpanel').textContent).toContain('Carregador')
    // O botão Salvar do cabeçalho continua ligado ao formulário.
    expect(screen.getByRole('button', { name: 'Salvar' }).getAttribute('form')).toBe('jobsheet-edit-form')
  })

  it('UC-JSE-08 · recusa do servidor vira resumo com link ao campo e marca a aba com erro', () => {
    erros = { defects: 'Informe o defeito.' }
    render(<JobSheetEdit {...({ job_sheet, options } as never)} />)
    const alerta = screen.getByRole('alert')
    expect(alerta.textContent).toContain('Defeitos relatados: Informe o defeito.')
    expect(screen.getByRole('tab', { name: /Defeitos/ }).textContent).toContain('com erro')
    expect(screen.getByRole('tab', { name: 'Cliente' }).textContent).not.toContain('com erro')

    fireEvent.click(screen.getByRole('button', { name: /Defeitos relatados/ }))
    expect(screen.getByRole('tab', { name: /Defeitos/ }).getAttribute('aria-selected')).toBe('true')
    expect(screen.getByLabelText('Defeitos relatados')).toBeTruthy()
  })

  it('UC-JSE-08 · sem erro, não há resumo de recusa (controle negativo)', () => {
    render(<JobSheetEdit {...({ job_sheet, options } as never)} />)
    expect(screen.queryByRole('alert')).toBeNull()
  })
})
