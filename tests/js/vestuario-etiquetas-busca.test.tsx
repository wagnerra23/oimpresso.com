/**
 * Vestuario/Etiquetas — o operador acha a peça pelo nome ou SKU, sem digitar id.
 *
 * @covers-us UC-VET-24 UC-VET-26
 *
 * O caso é de tela: o Pest prova o que o servidor devolve, só o render prova que a linha do lote
 * nasce com o sub_sku e o preço do cadastro, e que o digitado por cima é o que vai para a etiqueta.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'

vi.mock('@inertiajs/react', () => ({ Head: () => null }))
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}))
vi.mock('@/Components/PageHeader', () => ({ PageHeader: () => null }))

import EtiquetasIndex from '@/Pages/Vestuario/Etiquetas/Index'

const config = { width_dots: 400, height_dots: 240, dpi: 203, margin_dots: 10, qr_enabled: false }
const props = { config: { ...config, max_etiquetas: 500 } } as never
const achado = {
  product_id: 42, variation_id: 7, name: 'Camiseta Básica', type: 'variable', variation: 'M',
  sub_sku: 'CAMI-042-M-AZU', selling_price: 99.9,
}

const fetchMock = vi.fn()

beforeEach(() => {
  fetchMock.mockReset()
  fetchMock.mockImplementation(async (url: string) => {
    if (String(url).startsWith('/products/list')) {
      return new Response(JSON.stringify([achado]), { status: 200 })
    }
    return new Response('^XA^XZ', { status: 200 })
  })
  vi.stubGlobal('fetch', fetchMock)
  URL.createObjectURL = vi.fn(() => 'blob:x')
  URL.revokeObjectURL = vi.fn()
})

afterEach(() => vi.unstubAllGlobals())

async function buscarEEscolher() {
  render(<EtiquetasIndex {...props} />)
  fireEvent.change(screen.getByLabelText('Buscar produto'), { target: { value: 'cami' } })
  fireEvent.click(await screen.findByText(/CAMI-042-M-AZU/))
}

describe('UC-VET-24 · busca por nome ou SKU', () => {
  it('não pede mais o id do produto', () => {
    render(<EtiquetasIndex {...props} />)

    expect(screen.queryByText('Produto ID')).toBeNull()
    expect(screen.getByLabelText('Buscar produto')).toBeTruthy()
  })

  it('UC-VET-26 · escolher a variação preenche nome, tamanho, sub_sku e o preço do cadastro', async () => {
    await buscarEEscolher()

    expect((screen.getByLabelText('Nome') as HTMLInputElement).value).toBe('Camiseta Básica')
    expect((screen.getByLabelText('Tam') as HTMLInputElement).value).toBe('M')
    expect((screen.getByLabelText('SKU') as HTMLInputElement).value).toBe('CAMI-042-M-AZU')
    expect((screen.getByLabelText('Preço') as HTMLInputElement).value).toBe('99.9')
    expect(String(fetchMock.mock.calls[0][0])).toContain('term=cami')
  })

  it('a etiqueta pedida leva os ids e o sub_sku da variação escolhida', async () => {
    await buscarEEscolher()
    fireEvent.click(screen.getByRole('button', { name: /Arquivo da impressora/ }))

    await waitFor(() => expect(fetchMock.mock.calls.some(([u]) => String(u).includes('/lote/zpl'))).toBe(true))
    const [, init] = fetchMock.mock.calls.find(([u]) => String(u).includes('/lote/zpl'))!
    expect(JSON.parse(init.body).items[0]).toMatchObject({
      product_id: 42, variation_id: 7, sku: 'CAMI-042-M-AZU',
    })
  })

  it('UC-VET-26 · o preço digitado por cima é o que sai na etiqueta', async () => {
    await buscarEEscolher()
    fireEvent.change(screen.getByLabelText('Preço'), { target: { value: '89.9' } })
    fireEvent.click(screen.getByRole('button', { name: /Arquivo da impressora/ }))
    await waitFor(() => expect(fetchMock.mock.calls.some(([u]) => String(u).includes('/lote/zpl'))).toBe(true))
    const [, init] = fetchMock.mock.calls.find(([u]) => String(u).includes('/lote/zpl'))!
    expect(JSON.parse(init.body).items[0].preco).toBe(89.9)
  })

  it('UC-VET-26 · com tabela por loja, busca o preço da tabela da loja e usa o dela', async () => {
    fetchMock.mockImplementation(async (url: string) => new Response(JSON.stringify([
      { ...achado, selling_price: '80.0000', variation_group_price: String(url).includes('price_group=5') ? '95.0000' : null },
    ]), { status: 200 }))
    render(<EtiquetasIndex {...props} {...({ lojas: [{ id: 1, nome: 'Shopping', tabela: 5 }, { id: 2, nome: 'Matriz', tabela: null }] } as never)} />)
    expect(screen.getByLabelText('Preço da loja').textContent).toContain('Shopping')
    fireEvent.change(screen.getByLabelText('Buscar produto'), { target: { value: 'cami' } })
    fireEvent.click(await screen.findByText(/CAMI-042-M-AZU/))
    expect((screen.getByLabelText('Preço') as HTMLInputElement).value).toBe('95')
    expect((screen.getByLabelText('Preço da loja') as HTMLButtonElement).disabled).toBe(true)
  })

  it('UC-VET-24 · o campo de busca aponta para uma lista que existe, antes e depois de digitar', async () => {
    render(<EtiquetasIndex {...props} />)
    const campo = screen.getByLabelText('Buscar produto')
    const lista = () => document.getElementById(campo.getAttribute('aria-controls') as string)

    expect(lista()?.getAttribute('role')).toBe('listbox')
    expect(screen.queryByText('Nenhum produto encontrado.')).toBeNull()

    fireEvent.change(campo, { target: { value: 'cami' } })
    const opcao = await screen.findByText(/CAMI-042-M-AZU/)
    expect(lista()?.contains(opcao)).toBe(true)
  })

  it('UC-VET-24 · a tela fala português e não mostra nome de tabela', async () => {
    render(<EtiquetasIndex {...props} />)
    expect(screen.getByText('Lote (0 itens)')).toBeTruthy()
    expect(document.body.textContent).not.toContain('vestuario_settings')

    fireEvent.change(screen.getByLabelText('Buscar produto'), { target: { value: 'cami' } })
    fireEvent.click(await screen.findByText(/CAMI-042-M-AZU/))
    expect(screen.getByText('Lote (1 item)')).toBeTruthy()
  })

  it('a mesma variação não entra duas vezes', async () => {
    await buscarEEscolher()
    fireEvent.change(screen.getByLabelText('Buscar produto'), { target: { value: 'cami' } })
    fireEvent.click(await screen.findByText(/CAMI-042-M-AZU/))

    expect(screen.getAllByLabelText('SKU')).toHaveLength(1)
  })
})
