// UC-PCAD-38 e UC-PCAD-40 (Create.casos.md): duplicar produto começa com o SKU em branco, como no Blade.
//
// Defeito I-9 da revisão de QA (2026-12-22): a tela React preenchia o SKU do original
// (`sku: dup?.sku`) e o servidor recusava o salvar por SKU repetido (UC-PCAD-34,
// `CadastroProdutoSkuDuplicadoTest`). O formulário antigo (`create.blade.php`,
// `Form::text('sku', null)` num `Form::open` sem modelo) abre a cópia com o SKU em branco, e o
// servidor gera um novo (UC-PCAD-01). Mordida: com `sku: dup?.sku ?? ''` de volta, o caso da cópia
// fica vermelho.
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
const campoSku = () => document.querySelector('#sku') as HTMLInputElement
const salvar = (container: HTMLElement) => {
  enviado.payload = null
  fireEvent.submit(container.querySelector('form#produto-create-form') as HTMLFormElement)
  return enviado.payload as Record<string, unknown> | null
}

describe('UC-PCAD-38 · duplicar produto e o SKU', () => {
  it('UC-PCAD-38 · controle: o Novo sem duplicar começa com o SKU vazio e envia vazio', () => {
    const { container } = novo(null)
    expect(campoSku().value).toBe('')
    expect(salvar(container)?.sku).toBe('')
  })

  it('UC-PCAD-38 · a cópia começa com o SKU vazio e envia vazio, para o servidor gerar um novo', () => {
    const { container } = novo(original)
    expect(campoSku().value).toBe('')
    expect(salvar(container)?.sku).toBe('')
  })
})

// UC-PCAD-40 (Create.casos.md): duplicar um produto variável traz a grade do original, como o Blade
// (`getProductVariationFormPart` com `action=duplicate`, `edit_product_variation_row.blade.php`): o
// mesmo modelo, os valores e os preços sem imposto, e o sub-SKU em branco (`$action == 'edit' ?
// $variation->sub_sku : null`). Antes a cópia abria com uma linha vazia e preços 0,00. Mordida: com
// `gradeInicial(...)` de volta no `Create.tsx`, os dois casos da cópia ficam vermelhos.
describe('UC-PCAD-40 · duplicar produto variável e a grade', () => {
  const modelos = [{ id: 7, nome: 'Tamanho', valores: [{ id: 70, nome: 'P' }, { id: 71, nome: 'M' }] }]
  const variavel = {
    ...original, name: 'Camiseta (copy)', type: 'variable',
    // Preços como o servidor grava: P 10 + 100% = 20; M 15 + 150% = 37,5.
    grade: { modeloId: 7, valores: [{ nome: 'P', compra: 10, margem: 100, venda: 20 }, { nome: 'M', compra: 15, margem: 150, venda: 37.5 }] },
  }
  const abrir = (duplicateProduct: Record<string, unknown>) =>
    render(
      <ProdutoCreate
        {...(listasDoServidor as never)}
        barcodeDefault="C128"
        defaultProfitPercent={25}
        duplicateProduct={duplicateProduct as never}
        modelosVariacao={modelos}
        sellingPriceGroupCount={0}
        commonSettings={{}}
        enableExpiry={false}
        enableLot={false}
        enableRacks={false}
      />,
    )
  const campo = (rotulo: string) => (document.querySelector(`[aria-label="${rotulo}"]`) as HTMLInputElement | null)?.value

  it('UC-PCAD-40 · a cópia abre com os valores e os preços do original e o sub-SKU em branco', () => {
    abrir(variavel)
    expect([campo('Valor 1'), campo('Valor 2')]).toEqual(['P', 'M'])
    expect([campo('Compra sem imposto 1'), campo('% de lucro 1'), campo('Venda sem imposto 1')]).toEqual(['10,00', '100,00', '20,00'])
    expect([campo('Compra sem imposto 2'), campo('% de lucro 2'), campo('Venda sem imposto 2')]).toEqual(['15,00', '150,00', '37,50'])
    expect([campo('Sub-SKU 1'), campo('Sub-SKU 2')]).toEqual(['', ''])
  })

  // O envio usa o formato do `paraNumUf` (vírgula, sem zeros à direita), que o `num_uf` lê certo.
  it('UC-PCAD-40 · ao salvar a cópia envia o modelo, os valores e os preços, com o sub-SKU vazio', () => {
    const { container } = abrir(variavel)
    const enviadoAgora = salvar(container) as { product_variation?: Array<{ variation_template_id: unknown; variations: Array<Record<string, unknown>> }> } | null
    const linha = enviadoAgora?.product_variation?.[0]
    expect(linha?.variation_template_id).toBe(7)
    expect(linha?.variations.map((v) => [v.value, v.variation_value_id, v.sub_sku, v.default_purchase_price, v.profit_percent, v.default_sell_price])).toEqual([
      ['P', 70, '', '10', '100', '20'],
      ['M', 71, '', '15', '150', '37,5'],
    ])
  })

  it('UC-PCAD-40 · controle: sem grade no original, a grade nova de sempre (uma linha vazia)', () => {
    abrir({ ...variavel, grade: null })
    expect(campo('Valor 1')).toBe('')
    expect(campo('Valor 2')).toBeUndefined()
  })
})
