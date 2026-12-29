/**
 * Planilhas (editor) — importar .xlsx.
 *
 * @covers-us US-SHEET-008
 *
 * UC-PLED-22. As bibliotecas do CDN são trocadas por dublês: aqui se prova o que a tela faz com o
 * arquivo e com o resultado do conversor, não o conversor.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'

const lucky = { create: vi.fn(), destroy: vi.fn(), getAllSheets: vi.fn(() => [{ name: 'Importada' }]) }
const converter = vi.fn()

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

const abrir = async (minha = true) => {
  render(<SpreadsheetEditor planilha={{ id: 5, nome: 'Original', dados: null, minha, versao: 'v1' }} pasta_id={null} pode_gravar voltar="/spreadsheet/sheets" />)
  await waitFor(() => expect(screen.queryByTestId('editor-carregando')).toBeNull())
}
const escolher = (nome: string) =>
  fireEvent.change(screen.getByLabelText('Arquivo .xlsx'), { target: { files: [new File(['x'], nome)] } })

beforeEach(() => {
  vi.clearAllMocks()
  Object.assign(window, { luckysheet: lucky, LuckyExcel: { transformExcelToLucky: converter } })
})
afterEach(() => cleanup())

describe('Spreadsheet/Editor · importar', () => {
  it('UC-PLED-22 · .xls é recusado com aviso e não chega ao conversor', async () => {
    await abrir()
    escolher('Vendas.xls')
    expect(screen.getByText(/Só arquivos \.xlsx/)).toBeTruthy()
    expect(converter).not.toHaveBeenCalled()
  })

  it('UC-PLED-22 · .xlsx troca o conteúdo e o nome, e só grava quando eu mando', async () => {
    const abas = [{ name: 'Importada' }]
    converter.mockImplementation((_f: File, pronto: (j: { sheets: unknown[] }) => void) => pronto({ sheets: abas }))
    await abrir()
    escolher('Vendas 2026.xlsx')
    expect(lucky.create.mock.lastCall?.[0]).toMatchObject({ data: abas })
    expect((screen.getByLabelText('Nome da planilha') as HTMLInputElement).value).toBe('Vendas 2026')
    expect(screen.getByText('alterações não salvas')).toBeTruthy()
    expect(router.put).not.toHaveBeenCalled()
    fireEvent.click(screen.getByRole('button', { name: 'Atualizar' }))
    expect(vi.mocked(router.put).mock.calls[0].slice(0, 2)).toEqual([
      '/spreadsheet/sheets/5', { name: 'Vendas 2026', sheet_data: JSON.stringify(abas), versao: 'v1' },
    ])
  })

  it('UC-PLED-22 · arquivo sem abas não apaga o que está na tela', async () => {
    converter.mockImplementation((_f: File, pronto: (j: { sheets: unknown[] }) => void) => pronto({ sheets: [] }))
    await abrir()
    lucky.destroy.mockClear()
    escolher('Vazio.xlsx')
    expect(screen.getByText(/Não deu para ler o conteúdo/)).toBeTruthy()
    expect(lucky.destroy).not.toHaveBeenCalled()
    expect((screen.getByLabelText('Nome da planilha') as HTMLInputElement).value).toBe('Original')
  })

  it('UC-PLED-22 · planilha recebida não oferece importar', async () => {
    await abrir(false)
    expect(screen.queryByRole('button', { name: 'Importar .xlsx' })).toBeNull()
  })
})
