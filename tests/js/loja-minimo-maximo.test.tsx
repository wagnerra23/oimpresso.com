// Mínimo e máximo por loja (/loja/minimo-maximo): o que a grade envia e os dois botões da reposição. Casos UC-VLOJ-175 a 177.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'

const { get, reload } = vi.hoisted(() => ({ get: vi.fn(), reload: vi.fn() }))
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
  Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
  usePage: () => ({ props: {}, url: '/loja/minimo-maximo' }),
  router: { get, reload, on: () => () => undefined },
}))
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }))
import MinimoMaximo from '@/Pages/Loja/MinimoMaximo/Index'

const fetchMock = vi.fn()
beforeEach(() => {
  get.mockReset()
  reload.mockReset()
  fetchMock.mockReset()
  fetchMock.mockImplementation(async () => ({ ok: true, status: 200, json: async () => ({ success: 1, ref_no: 'REQ-3' }) }))
  vi.stubGlobal('fetch', fetchMock)
})
afterEach(() => vi.unstubAllGlobals())

const celula = (minimo: number | null, maximo: number | null) => ({ minimo, maximo, saldo: 2, vendeu: 1 })
const base = { de: 'sobra', busca: '', agora: '2026-12-24 15:00', lojas: [{ id: 1, nome: 'Centro' }, { id: 2, nome: 'Shopping' }], podeRequisitar: true, produtos: [{ id: 9, nome: 'Polo', sku: 'PO', definidos: 1 }], grade: null }
const grade = { produto: { id: 9, nome: 'Polo' }, linhas: [{ variation_id: 5, grade: 'P/Preto', lojas: { 1: celula(1, 4), 2: celula(null, null) } }, { variation_id: 6, grade: 'M/Preto', lojas: { 1: celula(null, null), 2: celula(null, null) } }] }
const escrever = (rotulo: string, v: string) => fireEvent.change(screen.getByLabelText(rotulo), { target: { value: v } })
const corpo = () => JSON.parse(fetchMock.mock.calls[0][1].body as string)

describe('UC-VLOJ-175 · definir em grade', () => {
  it('manda só o que mudou, e vazio nos dois apaga a regra da loja', async () => {
    render(<MinimoMaximo {...base} aba="definir" grade={grade} />)
    expect((screen.getByRole('button', { name: 'Salvar' }) as HTMLButtonElement).disabled).toBe(true)
    escrever('Mínimo de P/Preto em Centro', '')
    escrever('Máximo de P/Preto em Centro', '')
    escrever('Mínimo de M/Preto em Shopping', '2')
    escrever('Máximo de M/Preto em Shopping', '6,5')
    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }))
    await waitFor(() => expect(screen.getByRole('status').textContent).toContain('gravados'))
    expect(fetchMock.mock.calls[0][0]).toBe('/loja/minimo-maximo')
    expect(corpo()).toEqual({ celulas: [{ location_id: 1, variation_id: 5, minimo: null, maximo: null }, { location_id: 2, variation_id: 6, minimo: 2, maximo: 6.5 }] })
  })

  it('máximo menor que o mínimo, ou só um dos dois, avisa e não envia', () => {
    render(<MinimoMaximo {...base} aba="definir" grade={grade} />)
    escrever('Mínimo de M/Preto em Centro', '5')
    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }))
    expect(screen.getByRole('alert').textContent).toContain('M/Preto: preencha')
    escrever('Máximo de M/Preto em Centro', '4')
    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }))
    expect(screen.getByRole('alert').textContent).toContain('não pode ser menor')
    expect(fetchMock).not.toHaveBeenCalled()
  })

  it('repetir em todos copia a linha para os outros tamanhos', async () => {
    render(<MinimoMaximo {...base} aba="definir" grade={grade} />)
    fireEvent.click(screen.getByRole('button', { name: 'Repetir P/Preto em todos' }))
    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }))
    await waitFor(() => expect(fetchMock).toHaveBeenCalled())
    expect(corpo()).toEqual({ celulas: [{ location_id: 1, variation_id: 6, minimo: 1, maximo: 4 }] })
  })
})

describe('UC-VLOJ-177 · gerar a requisição de compra', () => {
  const compras = [{ loja: { id: 1, nome: 'Centro' }, pecas: 4, linhas: [{ variation_id: 5, product_id: 9, produto: 'Polo', grade: 'P/Preto', sku: 'PO-1', quantidade: 4, posicao: 1, minimo: 2, maximo: 5 }] }]

  it('manda a loja e as peças pela rota das requisições', async () => {
    render(<MinimoMaximo {...base} aba="repor" reposicao={{ transferencias: [], compras }} />)
    fireEvent.click(screen.getByRole('button', { name: 'Gerar requisição de compra para Centro' }))
    await waitFor(() => expect(screen.getByRole('status').textContent).toContain('REQ-3'))
    expect(fetchMock.mock.calls[0][0]).toBe('/purchase-requisition')
    expect(corpo()).toEqual({ location_id: 1, delivery_date: '', purchases: [{ product_id: 9, variation_id: 5, quantity: '4' }] })
    expect(reload).toHaveBeenCalledWith({ only: ['reposicao'] })
  })

  it('quem não cria requisição não vê o botão', () => {
    render(<MinimoMaximo {...base} podeRequisitar={false} aba="repor" reposicao={{ transferencias: [], compras }} />)
    expect(screen.queryByRole('button', { name: /requisição de compra/ })).toBeNull()
    expect(screen.getByText(/seu usuário não cria requisição/)).toBeTruthy()
  })
})
