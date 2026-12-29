/**
 * Repair/JobSheet/AddParts — a linha sem produto não barra o salvar.
 * A tela abre com uma linha vazia; quem clica "Adicionar peça" e preenche só a nova
 * (ou salva sem peça nenhuma, UC-JSP-02) não pode ficar preso em "Selecione um produto".
 *
 * @covers-us UC-JSP-07
 * @covers-us UC-JSP-14
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'

const post = vi.fn()
vi.mock('@inertiajs/react', () => ({
  Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a>,
  router: { post: (...a: unknown[]) => post(...a) },
  useForm: (inicial: Record<string, unknown>) => ({ data: inicial, setData: vi.fn(), processing: false }),
}))
vi.mock('@tanstack/react-query', () => ({
  useQuery: () => ({ data: [], isFetching: false, isLoading: false }),
}))
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}))

import JobSheetAddParts from '@/Pages/Repair/JobSheet/AddParts'

const job_sheet = { id: 5, job_sheet_no: '2026/0005', contact_name: 'Cliente UX' }

afterEach(() => {
  cleanup()
  post.mockReset()
})

describe('Repair/JobSheet/AddParts', () => {
  it('UC-JSP-07 · linhas sem produto são ignoradas e não barram o salvar', () => {
    render(<JobSheetAddParts {...({ job_sheet, parts: [], status_update_data: null, status_dropdown: {} } as never)} />)
    fireEvent.click(screen.getByRole('button', { name: 'Adicionar peça' }))
    fireEvent.click(screen.getByRole('button', { name: /Salvar peças/ }))

    expect(screen.queryByText('Selecione um produto.')).toBeNull()
    expect(post).toHaveBeenCalledTimes(1)
    expect(post.mock.calls[0][0]).toBe('/repair/job-sheet/save-parts/5')
    expect((post.mock.calls[0][1] as { parts: unknown[] }).parts).toEqual([])
  })

  const peca = { variation_id: 9, variation_name: 'Tela', quantity: 3, unit: 'un', unit_price: 100 }

  it('UC-JSP-14 · OS com venda valendo mostra o motivo e não deixa mexer nas peças', () => {
    const trava = 'Esta OS já gerou a venda, por isso as peças não mudam mais.'
    render(<JobSheetAddParts {...({ job_sheet, parts: [peca], trava_pecas: trava, status_update_data: null, status_dropdown: {} } as never)} />)
    expect(screen.getByRole('alert').textContent).toBe(trava)
    for (const nome of ['Adicionar peça', /Salvar peças/, 'Remover linha 1', 'Trocar produto']) {
      expect((screen.getByRole('button', { name: nome }) as HTMLButtonElement).disabled).toBe(true)
    }
    expect((screen.getByLabelText('Quantidade da linha 1') as HTMLInputElement).disabled).toBe(true)
  })

  it('UC-JSP-14 · página aberta antes da conclusão: recusada, volta a mostrar o que está gravado', () => {
    const props = { job_sheet, trava_pecas: null, status_update_data: null, status_dropdown: {} }
    const { rerender } = render(<JobSheetAddParts {...({ ...props, parts: [peca] } as never)} />)
    const qtd = () => (screen.getByLabelText('Quantidade da linha 1') as HTMLInputElement).value
    fireEvent.change(screen.getByLabelText('Quantidade da linha 1'), { target: { value: '4' } })
    expect(qtd()).toBe('4')

    rerender(<JobSheetAddParts {...({ ...props, parts: [{ ...peca }], trava_pecas: 'Esta OS já gerou a venda.' } as never)} />)
    expect(qtd()).toBe('3')
    expect(document.body.textContent).toMatch(/Total estimado das peças\s*R\$\s300,00/)
  })

  it('UC-JSP-14 · clique duplo em Salvar manda uma vez, e a peça salva volta com preço e total', () => {
    render(<JobSheetAddParts {...({ job_sheet, parts: [peca], trava_pecas: null, status_update_data: null, status_dropdown: {} } as never)} />)
    expect(document.body.textContent).toMatch(/Total estimado das peças\s*R\$\s300,00/)
    const salvar = screen.getByRole('button', { name: /Salvar peças/ })
    fireEvent.click(salvar)
    fireEvent.click(salvar)
    expect(post).toHaveBeenCalledTimes(1)
  })
})
