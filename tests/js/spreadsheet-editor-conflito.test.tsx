/**
 * Planilhas (editor) — duas pessoas na mesma planilha.
 *
 * @covers-us US-SHEET-002
 *
 * UC-PLED-23. O Luckysheet é um dublê; a recusa vem da rota (SpreadsheetAcessoEditorTest).
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'

const lucky = { create: vi.fn(), destroy: vi.fn(), getAllSheets: vi.fn(() => [{ name: 'Minha' }]) }

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  router: { post: vi.fn(), put: vi.fn() },
  usePage: () => ({ props: {}, url: '/spreadsheet/sheets/create' }),
}))
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}))
vi.mock('@/Pages/Spreadsheet/_components/luckysheetCdn', () => ({ carregarEditor: () => Promise.resolve(window) }))

import { router } from '@inertiajs/react'
import SpreadsheetEditor from '@/Pages/Spreadsheet/Editor'

const planilha = (versao: string) => ({ id: 5, nome: 'Vendas', dados: null, minha: true, versao })
const tela = (versao: string) => <SpreadsheetEditor planilha={planilha(versao)} pasta_id={null} pode_gravar voltar="/spreadsheet/sheets" />
const gravar = () => fireEvent.click(screen.getByRole('button', { name: 'Atualizar' }))
type Fim = { onError: (e: Record<string, string>) => void; onSuccess: (p: unknown) => void; onFinish: () => void }
const pedido = () => vi.mocked(router.put).mock.lastCall as unknown as [string, { versao: string }, Fim]

beforeEach(() => {
  vi.clearAllMocks()
  Object.assign(window, { luckysheet: lucky })
})
afterEach(() => cleanup())

describe('Spreadsheet/Editor · conflito de gravação', () => {
  it('UC-PLED-23 · recusada, avisa, mantém a grade e continua mandando a versão que eu abri', async () => {
    const { rerender } = render(tela('v1'))
    await waitFor(() => expect(screen.queryByTestId('editor-carregando')).toBeNull())
    fireEvent.change(screen.getByLabelText('Nome da planilha'), { target: { value: 'Vendas minha' } })
    lucky.create.mockClear()
    gravar()
    expect(pedido()[1].versao).toBe('v1')

    // A recusa volta com as props da versão nova.
    act(() => { pedido()[2].onError({ versao: 'Outra gravação mudou esta planilha.' }); pedido()[2].onFinish() })
    rerender(tela('v2'))
    expect(screen.getByRole('alert').textContent).toContain('Outra gravação mudou esta planilha.')
    expect(screen.getByRole('link', { name: 'Abrir a versão atual em outra aba' }).getAttribute('href')).toBe('/spreadsheet/sheets/5')
    expect((screen.getByLabelText('Nome da planilha') as HTMLInputElement).value).toBe('Vendas minha')
    expect(screen.getByText('alterações não salvas')).toBeTruthy()
    expect(lucky.create).not.toHaveBeenCalled()

    gravar()
    expect(pedido()[1].versao).toBe('v1')
  })

  it('UC-PLED-23 · gravada, a próxima gravação manda a versão nova', async () => {
    render(tela('v1'))
    await waitFor(() => expect(screen.queryByTestId('editor-carregando')).toBeNull())
    gravar()
    act(() => { pedido()[2].onSuccess({ props: { planilha: planilha('v2') } }); pedido()[2].onFinish() })
    expect(screen.queryByRole('alert')).toBeNull()
    gravar()
    expect(pedido()[1].versao).toBe('v2')
  })
})
