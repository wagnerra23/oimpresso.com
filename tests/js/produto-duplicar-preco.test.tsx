// UC-PCAD-41 (Create.casos.md): duplicar um produto simples traz os preços do original, como o Blade
// (`getProductVariationFormPart` com `action=duplicate` → `edit_single_product_form_part.blade.php`:
// compra, % de lucro e venda gravados). Antes a cópia abria com compra e venda 0,00 e a % padrão da
// empresa. Mordida: com `precoInicial(...)` de volta no `Create.tsx`, os dois casos da cópia ficam vermelhos.
import { render, fireEvent } from '@testing-library/react'
import { describe, it, expect, vi } from 'vitest'

const enviado: { payload: Record<string, unknown> | null } = { payload: null }

vi.mock('@inertiajs/react', async () => {
  const React = await import('react')
  return {
    Head: () => null,
    // O Editar embrulha o card Produção (prop deferida) em <Deferred>: aqui a prop já vem pronta.
    Deferred: ({ children }: { children: React.ReactNode }) => children,
    Link: ({ href, children, ...resto }: { href: string; children: React.ReactNode }) =>
      React.createElement('a', { href, ...resto }, children),
    useForm: (inicial: Record<string, unknown>) => {
      const [data, setData] = React.useState(inicial)
      const transformar = React.useRef((d: Record<string, unknown>) => d)
      return {
        data,
        setData: (k: string, v: unknown) => setData((d) => ({ ...d, [k]: v })),
        transform: (fn: (d: Record<string, unknown>) => Record<string, unknown>) => {
          transformar.current = fn
        },
        post: () => {
          enviado.payload = transformar.current(data)
        },
        put: () => {
          enviado.payload = transformar.current(data)
        },
        processing: false,
        errors: {},
      }
    },
  }
})
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: unknown }) => children }))

import ProdutoCreate from '@/Pages/Produto/Create'

// As listas como o ProductController@create/@edit as manda (forDropdown com "show none").
const listasDoServidor = {
  categories: { 1: 'Banner' },
  brands: { 3: 'Marca A' },
  units: { '': 'Selecionar', 4: 'Unidade (UN)', 5: 'Metro (M)' },
  taxes: { 1: 'ICMS 18%', 2: 'ISS 5%', '': 'nenhum' },
  taxAttributes: {},
  barcodeTypes: { C128: 'Code 128', EAN13: 'EAN-13' },
  subCategories: {},
  businessLocations: { 1: 'Matriz' },
  rackDetails: null,
  productTypes: { single: 'Simples', variable: 'Variável', combo: 'Combo' },
  warranties: { 7: '90 dias' },
}


const original = {
  id: 21, name: 'Lona 440g (copy)', brand_id: null, unit_id: 4, category_id: null, sub_category_id: null,
  tax: null, tax_type: 'exclusive', origem_mercadoria: 0, ncm: '', barcode_type: 'C128', sku: 'LON-440',
  alert_quantity: null, weight: null, product_description: null, type: 'single',
}

const novo = (duplicateProduct: Record<string, unknown> | null) =>
  render(
    <ProdutoCreate
      {...(listasDoServidor as never)}
      barcodeDefault="C128"
      defaultProfitPercent={25}
      duplicateProduct={duplicateProduct as never}
      sellingPriceGroupCount={0}
      commonSettings={{}}
      enableExpiry={false}
      enableLot={false}
      enableRacks={false}
    />,
  )
const salvar = (container: HTMLElement) => {
  enviado.payload = null
  fireEvent.submit(container.querySelector('form#produto-create-form') as HTMLFormElement)
  return enviado.payload as Record<string, unknown> | null
}
const precosEnviados = (p: Record<string, unknown> | null) => [p?.single_dpp, p?.single_dpp_inc_tax, p?.profit_percent, p?.single_dsp, p?.single_dsp_inc_tax]

describe('UC-PCAD-41 · duplicar produto simples e os preços', () => {
  // A venda 37,40 não é 20 + 87,3% (37,46): prova que a cópia leva o gravado, sem refazer a conta.
  const comPreco = { ...original, preco: { variacaoId: 9, compra: 20, margem: 87.3, venda: 37.4 } }

  it('UC-PCAD-41 · a cópia envia a compra, o lucro e a venda gravados no original', () => {
    const { container } = novo(comPreco)
    expect(precosEnviados(salvar(container))).toEqual(['20', '20', '87,3', '37,4', '37,4'])
  })

  it('UC-PCAD-41 · a cópia mostra os preços do original nos campos', () => {
    const { container } = novo(comPreco)
    const valores = [...container.querySelectorAll('input')].map((i) => i.value)
    expect(valores).toEqual(expect.arrayContaining(['20,00', '87,30', '37,40']))
  })

  it('UC-PCAD-41 · controle: sem duplicar, compra e venda zeradas e a % padrão da empresa', () => {
    const { container } = novo(null)
    expect(precosEnviados(salvar(container))).toEqual(['0', '0', '25', '0', '0'])
  })

  it('UC-PCAD-41 · controle: original sem preço (kit ou variável) começa como o Novo', () => {
    const { container } = novo({ ...original, preco: null })
    expect(precosEnviados(salvar(container))).toEqual(['0', '0', '25', '0', '0'])
  })
})
