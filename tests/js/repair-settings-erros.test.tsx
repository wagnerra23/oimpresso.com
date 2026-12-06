/**
 * Repair/Settings — recusa do servidor aparece na tela, e salvar confirma.
 *
 * @covers-us UC-RSET-10
 *
 * Os dois `useForm` expunham `errors` e nenhum os desenhava: a validação recusada voltava muda,
 * igual a sucesso. Aqui o resumo do topo prova que o erro é lido.
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, render, screen } from '@testing-library/react'

let erros: Record<string, string> = {}
let salvou = false

vi.mock('@inertiajs/react', () => ({
  Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a>,
  useForm: (inicial: Record<string, unknown>) => ({
    data: inicial,
    setData: vi.fn(),
    post: vi.fn(),
    processing: false,
    errors: 'job_sheet_prefix' in inicial ? erros : {},
    recentlySuccessful: salvou,
  }),
}))
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}))
vi.mock('@/Components/shared/ModuleTabs', () => ({ default: () => null }))

import RepairSettingsIndex from '@/Pages/Repair/Settings/Index'

const props = {
  barcodeSettings: {},
  repairSettings: {},
  defaultProductName: '',
  barcodeTypes: {},
  repairStatuses: {},
  jobsheetPdfSettings: {},
  contactCustomFields: [],
  customLabels: {},
  consultaOsLink: null,
}

afterEach(() => {
  cleanup()
  erros = {}
  salvou = false
})

describe('Repair/Settings · retorno do servidor', () => {
  it('UC-RSET-10 · erro de validação aparece no topo do form com o nome do campo', () => {
    erros = { job_sheet_prefix: 'O prefixo deve ter no máximo 10 caracteres.' }
    render(<RepairSettingsIndex {...(props as never)} />)
    const resumo = screen.getByTestId('resumo-de-erros')
    expect(resumo.getAttribute('role')).toBe('alert')
    expect(resumo.textContent).toContain('Prefixo da folha: O prefixo deve ter no máximo 10 caracteres.')
  })

  it('UC-RSET-10 · depois de salvar, a tela diz que salvou', () => {
    salvou = true
    render(<RepairSettingsIndex {...(props as never)} />)
    expect(screen.getByText('Configurações salvas.')).toBeTruthy()
    expect(screen.queryByTestId('resumo-de-erros')).toBeNull()
  })

  it('UC-RSET-10 · o índice leva a cada bloco da página', () => {
    render(<RepairSettingsIndex {...(props as never)} />)
    const nav = screen.getByRole('navigation', { name: 'Seções desta página' })
    expect(nav.querySelector('a[href="#secao-impressao"]')).toBeTruthy()
    expect(document.getElementById('secao-impressao')).toBeTruthy()
  })
})
