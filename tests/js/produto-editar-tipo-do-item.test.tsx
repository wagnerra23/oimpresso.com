// UC-PEDIT-37 — o tipo do item no Editar (produto, serviço, matéria-prima, uso e consumo,
// patrimônio) e, só leitura, como o tipo veio do Delphi. Âncora: as regras do tipo em
// memory/decisions/proposals/2026-12-14-migracao-delphi-produtos-e-compras-decisao-w.md.
// O campo só vai no envio quando a pessoa o muda (a tela antiga não manda e não pode apagar).
import { render, screen, fireEvent, cleanup } from '@testing-library/react'
import { describe, it, expect, vi, afterEach } from 'vitest'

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
      // O Edit.tsx passa o envio por `transform` (UC-PEDIT-11: o NCM só vai quando a pessoa mexeu).
      const transformar = React.useRef((d: Record<string, unknown>) => d)
      return {
        data,
        setData: (k: string, v: unknown) => setData((d) => ({ ...d, [k]: v })),
        transform: (fn: (d: Record<string, unknown>) => Record<string, unknown>) => {
          transformar.current = fn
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

import ProdutoEdit from '@/Pages/Produto/Edit'

const produto = {
  id: 9,
  name: 'Banner lona',
  sku: 'BAN-01',
  type: 'single' as const,
  brandId: null,
  unitId: 4,
  subUnitIds: null,
  categoryId: 1,
  subCategoryId: null,
  tax: null,
  taxType: 'exclusive' as const,
  origemMercadoria: 0,
  barcodeType: 'C128',
  enableStock: true,
  alertQuantity: null,
  weight: null,
  productDescription: null,
  productLocations: [3],
  image: null,
  warrantyId: null,
  camposPersonalizados: {} as Record<number, string | null>,
  expiryPeriod: null as number | null,
  expiryPeriodType: null as string | null,
}

const props = {
  categories: { 1: 'Banner' },
  brands: {},
  units: { '': 'Selecionar', 4: 'Unidade (UN)' },
  subUnits: {},
  taxes: { '': 'Nenhum' },
  taxAttributes: {},
  barcodeTypes: { C128: 'Code 128' },
  subCategories: {},
  businessLocations: { 3: 'Loja' },
  rackDetails: null,
  productTypes: { single: 'Simples' },
  warranties: {},
  permissions: { opening_stock: false, delete: false },
}


function editar(produtoExtra: Record<string, unknown> = {}) {
  return render(<ProdutoEdit {...(props as never)} product={{ ...produto, ...produtoExtra } as never} />)
}

afterEach(() => {
  cleanup()
  enviado.payload = null
})

function salvar() {
  fireEvent.submit(document.getElementById('produto-edit-form') as HTMLFormElement)
  return enviado.payload as Record<string, unknown>
}

function escolherTipo(nome: string) {
  fireEvent.keyDown(document.querySelector('#tipo_item') as HTMLElement, { key: 'Enter' })
  fireEvent.click(screen.getByRole('option', { name: nome }))
}

describe('UC-PEDIT-37 · tipo do item no Editar', () => {
  it('mostra o tipo gravado', () => {
    editar({ tipoItem: 'materia_prima' })
    expect((document.querySelector('#tipo_item') as HTMLElement).textContent).toContain('Matéria-prima')
  })

  it('produto sem tipo mostra "Não informado"', () => {
    editar({ tipoItem: null })
    expect((document.querySelector('#tipo_item') as HTMLElement).textContent).toContain('Não informado')
  })

  it('salvar sem mexer no tipo não manda o campo', () => {
    editar({ tipoItem: 'servico' })
    expect(salvar()).not.toHaveProperty('tipo_item')
  })

  it('trocar o tipo manda o valor novo', () => {
    editar({ tipoItem: 'produto' })
    escolherTipo('Uso e consumo')
    expect(salvar().tipo_item).toBe('uso_consumo')
  })

  it('voltar para "Não informado" manda vazio', () => {
    editar({ tipoItem: 'patrimonio' })
    escolherTipo('Não informado')
    expect(salvar().tipo_item).toBe('')
  })

  it('mostra como o tipo veio do Delphi, só leitura', () => {
    editar({ tipoItem: 'produto', tipoOrigem: { nome: 'Serviço', modelo: 'PRODUTO' } })
    expect(screen.getByTestId('produto-tipo-origem').textContent).toContain('Veio do Delphi como Serviço (modelo PRODUTO)')
    expect(screen.queryByDisplayValue('Serviço (modelo PRODUTO)')).toBeNull()
  })

  it('produto que não veio do Delphi não mostra a linha', () => {
    editar({ tipoItem: null, tipoOrigem: null })
    expect(screen.queryByTestId('produto-tipo-origem')).toBeNull()
  })
})
