// Defeito I-9 da revisão de QA (2026-12-22): duplicar produto pela tela React traz o SKU do original.
//
// O formulário antigo (`create.blade.php`, `Form::text('sku', null)` num `Form::open` sem modelo)
// abre a cópia com o SKU em BRANCO, e o servidor gera um novo (UC-PCAD-01). A tela React preenche o
// SKU do original (`Create.tsx`, `sku: dup?.sku`), e o servidor recusa o salvar porque o SKU já existe
// em outro produto da empresa (UC-PCAD-34, `CadastroProdutoSkuDuplicadoTest`). Resultado para quem
// usa: "Duplicar" e "Salvar" sem mexer sempre dá erro no SKU.
//
// `it.fails` reproduz o defeito sem travar o CI: passa enquanto o defeito existe e fica VERMELHO
// quando ele for corrigido, o que obriga trocar `it.fails` por `it` no mesmo PR do conserto.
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

describe('I-9 · duplicar produto e o SKU', () => {
  it('controle: o Novo sem duplicar começa com o SKU vazio e envia vazio', () => {
    const { container } = novo(null)
    expect(campoSku().value).toBe('')
    expect(salvar(container)?.sku).toBe('')
  })

  it.fails('contrato do Blade: a cópia começa com o SKU vazio, para o servidor gerar um novo (hoje vem LON-440)', () => {
    const { container } = novo(original)
    expect(campoSku().value).toBe('')
    expect(salvar(container)?.sku).toBe('')
  })
})
