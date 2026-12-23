// UC-PBULK-09 (BulkEdit.casos.md): a edição em massa manda só o preço que a pessoa mexeu.
import { fireEvent, render, screen } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const { enviado } = vi.hoisted(() => ({ enviado: vi.fn() }))
vi.mock('@inertiajs/react', async () => {
  const { useState } = await import('react')
  return {
    Head: () => null,
    Link: ({ children }: { children?: unknown }) => children,
    useForm: (inicial: Record<string, unknown>) => {
      const [data, set] = useState(inicial)
      return { data, setData: (k: string, v: unknown) => set((d) => ({ ...d, [k]: v })), post: (url: string) => enviado(url, data), processing: false }
    },
  }
})
vi.mock('@/Layouts/AppShellV2', () => ({ default: () => null }))
// O select vira nativo para o teste poder escolher o imposto.
vi.mock('@/Components/ui/select', () => ({
  Select: ({ value, onValueChange, children }: { value: string; onValueChange: (v: string) => void; children?: unknown }) => (
    <select value={value} onChange={(e) => onValueChange(e.target.value)}><option value="" />{children as never}</select>
  ),
  SelectTrigger: () => null,
  SelectValue: () => null,
  SelectContent: ({ children }: { children?: unknown }) => children,
  SelectItem: ({ value, children }: { value: string; children?: unknown }) => <option value={value}>{children as never}</option>,
}))

import ProdutoBulkEdit from '@/Pages/Produto/BulkEdit'

const variacao = (id: number, compra: number, venda: number, semImposto: number) => ({
  id, name: `V${id}`, subSku: `S${id}`, defaultPurchasePrice: compra, defaultSellPrice: venda, sellPriceExcTax: semImposto,
})
const abrir = () =>
  render(
    <ProdutoBulkEdit
      products={[{ id: 1, name: 'Banner', sku: 'B', categoryId: null, subCategoryId: null, brandId: null, tax: 7, productLocations: [3],
        variations: [variacao(11, 10, 22, 20), variacao(12, 18.1818, 36.6666, 33.3333)] }]}
      categories={{}} subCategories={{}} brands={{}} taxes={{ 7: 'Dez', 8: 'Vinte' }}
      taxAttributes={{ 7: { 'data-rate': 10 }, 8: { 'data-rate': 20 } }} priceGroups={{}} businessLocations={{}}
    />,
  )
const campo = (nome: string) => screen.getByLabelText(nome) as HTMLInputElement
const digitar = (nome: string, valor: string) => fireEvent.change(campo(nome), { target: { value: valor } })
const trocarImposto = (id: string) => fireEvent.change(screen.getByRole('option', { name: 'Vinte' }).closest('select')!, { target: { value: id } })
const salvar = () => {
  const form = document.getElementById('bulk-edit-form')!
  fireEvent.submit(form) // pede a confirmação
  fireEvent.submit(form)
  return enviado.mock.calls[0][1].products[1]
}

describe('UC-PBULK-09 · preço na edição em massa', () => {
  beforeEach(() => enviado.mockClear())

  it('salvar sem mexer não manda preço nenhum', () => {
    abrir()
    expect(campo('Preço de compra sem imposto V12').value).toBe('18.18')
    expect(campo('Preço de venda com imposto V12').value).toBe('36.67')
    expect(salvar().variations).toEqual({ 11: {}, 12: {} })
    expect(enviado.mock.calls[0][0]).toBe('/products/bulk-update')
  })

  it('manda só o campo mexido, e a venda vai como preço com imposto', () => {
    abrir()
    digitar('Preço de venda com imposto V11', '33')
    digitar('Preço de compra sem imposto V12', '16')
    expect(salvar().variations).toEqual({ 11: { sell_price_inc_tax: 33 }, 12: { default_purchase_price: 16 } })
  })

  it('voltar ao preço que estava é não mexer', () => {
    abrir()
    digitar('Preço de venda com imposto V12', '40')
    digitar('Preço de venda com imposto V12', '36.67')
    expect(salvar().variations[12]).toEqual({})
  })

  it('trocar o imposto mostra a venda refeita e não manda preço', () => {
    abrir()
    trocarImposto('8')
    expect(campo('Preço de venda com imposto V11').value).toBe('24')
    const p = salvar()
    expect([p.tax, p.variations]).toEqual([8, { 11: {}, 12: {} }])
  })

  it('a venda digitada fica como foi digitada quando o imposto muda depois', () => {
    abrir()
    digitar('Preço de venda com imposto V11', '33')
    trocarImposto('8')
    expect(campo('Preço de venda com imposto V11').value).toBe('33')
    expect(salvar().variations[11]).toEqual({ sell_price_inc_tax: 33 })
  })
})
