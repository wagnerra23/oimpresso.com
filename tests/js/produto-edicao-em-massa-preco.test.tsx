// UC-PBULK-09, 12, 13, 15, 17 e 18 (BulkEdit.casos.md): a edição em massa manda só o que a pessoa mexeu.
import { fireEvent, render, screen } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const { enviado, avisar } = vi.hoisted(() => ({ enviado: vi.fn(), avisar: { info: vi.fn(), error: vi.fn() } }))
vi.mock('sonner', () => ({ toast: avisar }))
vi.mock('@inertiajs/react', async () => {
  const { useState } = await import('react')
  return {
    Head: () => null,
    Link: ({ children }: { children?: unknown }) => children,
    router: { post: vi.fn() },
    useForm: (inicial: Record<string, unknown>) => {
      const [data, set] = useState(inicial)
      let noEnvio = (d: Record<string, unknown>) => d
      return { data, transform: (f: typeof noEnvio) => { noEnvio = f }, setData: (k: string, v: unknown) => set((d) => ({ ...d, [k]: v })), post: (url: string, opcoes: unknown) => enviado(url, noEnvio(data), opcoes), processing: false }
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
import type { ProdutoBulkEditPageProps } from '@/Pages/Produto/BulkEdit'

const variacao = (id: number, compra: number, venda: number, semImposto: number) => ({
  id, name: `V${id}`, subSku: `S${id}`, defaultPurchasePrice: compra, purchasePriceIncTax: Math.round(compra * 11_000) / 10_000,
  profitPercent: Math.round(((semImposto - compra) / compra) * 1_000_000) / 10_000, defaultSellPrice: venda, sellPriceExcTax: semImposto,
  groupPrices: id === 11 ? { 5: { valor: 13.5555, tipo: 'fixed' } } : {},
})
const tela = (extra: Partial<ProdutoBulkEditPageProps> = {}) => (
  <ProdutoBulkEdit
    products={[{ id: 1, name: 'Banner', sku: 'B', type: 'variable', categoryId: 1, subCategoryId: 2, brandId: 9, tax: 7, productLocations: [3, 99],
      variations: [variacao(11, 10, 22, 20), variacao(12, 18.1818, 36.6666, 33.3333)] }]}
    categories={{ 1: 'Placas', 4: 'Faixas' }} subCategories={{ 1: { 2: 'ACM' }, 4: { 6: 'Lona' } }} brands={{ 8: 'Outra' }} taxes={{ 7: 'Dez', 8: 'Vinte' }}
    taxAttributes={{ 7: { 'data-rate': 10 }, 8: { 'data-rate': 20 } }} priceGroups={{ 5: 'Revenda', 6: 'Atacado' }} businessLocations={{ 3: 'Matriz', 4: 'Filial' }}
    {...extra}
  />
)
const abrir = () => render(tela())
const campo = (nome: string) => screen.getByLabelText(nome) as HTMLInputElement
const digitar = (nome: string, valor: string) => fireEvent.change(campo(nome), { target: { value: valor } })
const trocarImposto = (id: string) => fireEvent.change(screen.getByRole('option', { name: 'Vinte' }).closest('select')!, { target: { value: id } })
const salvar = () => {
  const form = document.getElementById('bulk-edit-form')!
  fireEvent.submit(form) // pede a confirmação
  fireEvent.submit(form)
  return enviado.mock.calls[0][1].products[1] ?? {}
}

describe('UC-PBULK-09 · preço na edição em massa', () => {
  beforeEach(() => enviado.mockClear())

  it('salvar sem mexer não manda preço nenhum', () => {
    abrir()
    expect(campo('Preço de compra sem imposto V12').value).toBe('18,18')
    expect(campo('Preço de venda com imposto V12').value).toBe('36,67')
    expect(salvar()).toEqual({})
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
    digitar('Preço de venda com imposto V12', '36,67')
    expect(salvar()).toEqual({})
  })

  it('trocar o imposto mostra a venda refeita e não manda preço', () => {
    abrir()
    trocarImposto('8')
    expect(campo('Preço de venda com imposto V11').value).toBe('24,00')
    expect(salvar()).toEqual({ tax: 8 })
  })

  it('a venda digitada fica como foi digitada quando o imposto muda depois', () => {
    abrir()
    digitar('Preço de venda com imposto V11', '33')
    trocarImposto('8')
    expect(campo('Preço de venda com imposto V11').value).toBe('33,00')
    expect(salvar().variations[11]).toEqual({ sell_price_inc_tax: 33 })
  })
})

describe('UC-PBULK-13 · os cinco preços e a tabela de preço', () => {
  beforeEach(() => enviado.mockClear())
  const sair = (nome: string, valor: string) => { fireEvent.focus(campo(nome)); digitar(nome, valor); fireEvent.blur(campo(nome)) }

  // Conta à mão, imposto de 10%, compra 10,00, venda 20,00 (22,00 com imposto):
  //   lucro 150% → venda 10 × 2,5 = 25,00 → com imposto 25 × 1,1 = 27,50
  it('mexer no lucro refaz as duas vendas e manda só o lucro', () => {
    abrir()
    sair('Percentual de lucro V11', '150')
    expect(campo('Preço de venda sem imposto V11').value).toBe('25,00')
    expect(campo('Preço de venda com imposto V11').value).toBe('27,50')
    expect(campo('Preço de compra sem imposto V11').value).toBe('10,00')
    expect(salvar().variations[11]).toEqual({ profit_percent: 150 })
  })

  //   compra com imposto 13,20 → sem imposto 13,2 ÷ 1,1 = 12,00 → lucro (20 − 12) ÷ 12 = 66,67%; a venda fica
  it('mexer na compra com imposto refaz a sem imposto e o lucro, e não mexe na venda', () => {
    abrir()
    sair('Preço de compra com imposto V11', '13,20')
    expect(campo('Preço de compra sem imposto V11').value).toBe('12,00')
    expect(campo('Percentual de lucro V11').value).toBe('66,67')
    expect(campo('Preço de venda com imposto V11').value).toBe('22,00')
    expect(salvar().variations[11]).toEqual({ dpp_inc_tax: 13.2 })
  })

  it('o último preço de venda mexido é o que vale', () => {
    abrir()
    sair('Percentual de lucro V11', '150')
    sair('Preço de venda sem imposto V11', '30')
    expect(campo('Preço de venda com imposto V11').value).toBe('33,00')
    expect(campo('Percentual de lucro V11').value).toBe('200,00')
    expect(salvar().variations[11]).toEqual({ default_sell_price: 30 })
  })

  it('entrar e sair de um campo sem digitar não é mexer', () => {
    abrir()
    for (const nome of ['Preço de compra sem imposto V12', 'Percentual de lucro V12', 'Preço de venda com imposto V12', 'Tabela Revenda V11', 'Tabela Atacado V11']) {
      fireEvent.focus(campo(nome))
      fireEvent.blur(campo(nome))
    }
    expect(salvar()).toEqual({})
  })

  it('a tabela de preço mostra o gravado, fica vazia onde não tem e manda só a mexida', () => {
    abrir()
    expect(campo('Tabela Revenda V11').value).toBe('13,56')
    expect(campo('Tabela Atacado V11').value).toBe('')
    sair('Tabela Atacado V11', '17,90')
    expect(salvar().variations[11]).toEqual({ group_prices: { 6: 17.9 } })
  })
})

describe('UC-PBULK-12 · categoria, marca e locais', () => {
  beforeEach(() => enviado.mockClear())

  it('sem mexer, nada vai no envio, e o cadastro que saiu da lista aparece como está', () => {
    abrir()
    expect(salvar()).toEqual({})
    expect(screen.getByRole('option', { name: 'Cadastro atual, fora da lista' })).toBeTruthy()
  })

  it('trocar a categoria tira a subcategoria da outra; marcar um local manda só ele', () => {
    abrir()
    fireEvent.change(screen.getByRole('option', { name: 'Faixas' }).closest('select')!, { target: { value: '4' } })
    fireEvent.click(screen.getByRole('checkbox', { name: 'Filial' }))
    expect(salvar()).toEqual({ category_id: 4, sub_category_id: null, locais_novos: [4] })
  })
})

describe('UC-PBULK-18 · só o que a pessoa mexeu vai no envio', () => {
  beforeEach(() => enviado.mockClear())
  const segundo = { id: 2, name: 'Faixa', sku: 'F', type: 'single', categoryId: 4, subCategoryId: 6, brandId: 8, tax: 7, productLocations: [3], variations: [variacao(21, 10, 22, 20)] }
  const primeiro = tela().props.products[0]

  it('o produto em que ninguém mexeu não vai, e o lote diz quais estavam abertos', () => {
    render(tela({ products: [primeiro, segundo] }))
    digitar('Preço de compra sem imposto V21', '12')
    salvar()
    expect(enviado.mock.calls[0][1]).toEqual({ so_mexidos: true, lote: '1,2', products: { 2: { variations: { 21: { default_purchase_price: 12 } } } } })
  })

  it('desmarcar um local manda só o local desmarcado; trocar só a subcategoria leva a categoria dela', () => {
    abrir()
    fireEvent.click(screen.getByRole('checkbox', { name: 'Matriz' }))
    fireEvent.change(screen.getByRole('option', { name: 'ACM' }).closest('select')!, { target: { value: '' } })
    expect(salvar()).toEqual({ category_id: 1, sub_category_id: null, locais_tirados: [3] })
  })

  it('mexer e voltar atrás é não mexer', () => {
    abrir()
    fireEvent.click(screen.getByRole('checkbox', { name: 'Filial' }))
    fireEvent.click(screen.getByRole('checkbox', { name: 'Filial' }))
    trocarImposto('8')
    trocarImposto('7')
    expect(salvar()).toEqual({})
  })
})

it('UC-PBULK-15 · o lote recusado mostra o motivo e mantém o que foi digitado', () => {
  enviado.mockClear()
  const { rerender } = abrir()
  digitar('Preço de venda com imposto V11', '33')
  salvar()
  expect(enviado.mock.calls[0][2]).toMatchObject({ preserveState: true })
  rerender(tela({ recusa: 'Banner: O imposto não é desta empresa. Nada foi gravado.' }))
  expect(screen.getByRole('alert').textContent).toContain('O imposto não é desta empresa')
  expect(campo('Preço de venda com imposto V11').value).toBe('33,00')
})
