// O EAN do produto — UC-PCAD-44 (Create.casos.md) e UC-PEDIT-45 (Edit.casos.md).
//
// O EAN tem campo próprio, separado do SKU: o código de barras de fábrica vai na nota fiscal e é o que o
// leitor acha na venda. Decisão do [L] em 2026-12-28.
// Comando: npx vitest run tests/js/produto-ean.test.tsx
import { useState } from 'react'
import { render, screen, fireEvent } from '@testing-library/react'
import { describe, it, expect, vi } from 'vitest'

const enviado: { payload: Record<string, unknown> | null } = { payload: null }

vi.mock('@inertiajs/react', async () => {
  const React = await import('react')
  return {
    Head: () => null,
    router: { reload: vi.fn() },
    Deferred: ({ children }: { children: React.ReactNode }) => children,
    Link: ({ href, children, ...resto }: { href: string; children: React.ReactNode }) =>
      React.createElement('a', { href, ...resto }, children),
    useForm: (inicial: Record<string, unknown>) => {
      const [data, setData] = React.useState(inicial)
      const transformar = React.useRef((d: Record<string, unknown>) => d)
      const enviar = () => {
        enviado.payload = transformar.current(data)
      }
      return {
        data,
        setData: (k: string, v: unknown) => setData((d) => ({ ...d, [k]: v })),
        setError: () => {},
        transform: (fn: (d: Record<string, unknown>) => Record<string, unknown>) => {
          transformar.current = fn
        },
        put: enviar,
        post: enviar,
        processing: false,
        errors: {},
      }
    },
  }
})
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: unknown }) => children }))

import { ehGtin } from '@/Lib/gtin'
import ProdutoEdit from '@/Pages/Produto/Edit'
import type { ProdutoEditPageProps } from '@/Pages/Produto/Edit'
import { BlocoDados } from '@/Pages/Produto/_components/formulario/BlocoDados'
import { avisoDoEan, eanAoTrocarSku } from '@/Pages/Produto/_components/formulario/ean'
import { camposDaGrade } from '@/Pages/Produto/_components/formulario/grade'
import { camposDaGradeEditada } from '@/Pages/Produto/_components/formulario/gradeEditar'
import type { CamposProduto, ErrosProduto, OpcoesProduto } from '@/Pages/Produto/_components/formulario/tipos'

const EAN = '4006381333931'
const OUTRO_EAN = '96385074'
const preco = { compra: 10, margem: 50, venda: 15 }

const opcoes: OpcoesProduto = {
  units: { 4: 'Unidade (UN)' },
  categories: {},
  brands: {},
  taxes: {},
  barcodeTypes: { C128: 'Code 128' },
  warranties: {},
  productTypes: { single: 'Simples' },
}

let estado: CamposProduto
function Dados({ inicial = {}, errors = {}, variavel }: { inicial?: Partial<CamposProduto>; errors?: ErrosProduto; variavel?: boolean }) {
  const [data, setData] = useState({ name: '', sku: '', ean: '', barcode_type: 'C128', unit_id: 4, brand_id: '', ...inicial } as unknown as CamposProduto)
  estado = data
  return (
    <form onSubmit={() => enviou()}>
      <BlocoDados modo="novo" data={data} definir={(k, v) => setData((d) => ({ ...d, [k]: v }))} errors={errors} opcoes={opcoes} variavel={variavel} />
    </form>
  )
}
const enviou = vi.fn()
const campoEan = () => screen.getByLabelText('EAN (código de barras)') as HTMLInputElement

describe('UC-PCAD-44 · o que é um EAN', () => {
  it('aceita 8, 12, 13 e 14 números com o último conferindo, e só eles', () => {
    for (const certo of [EAN, OUTRO_EAN, '036000291452', '00012345600012', ` ${EAN} `]) expect(ehGtin(certo)).toBe(true)
    for (const errado of ['4006381333930', '123', 'BAN-01', '40063813339310', '', null, undefined]) expect(ehGtin(errado)).toBe(false)
  })

  it('avisa o tamanho errado e o último número que não confere; em branco e certo não avisam', () => {
    expect(avisoDoEan('')).toBeNull()
    expect(avisoDoEan(EAN)).toBeNull()
    expect(avisoDoEan('PLA-01')).toMatch(/8, 12, 13 ou 14 números/)
    expect(avisoDoEan('4006381333930')).toMatch(/devia ser 1/)
  })
})

describe('UC-PCAD-44 · o campo no cadastro', () => {
  it('fica separado do SKU: um não mexe no outro', () => {
    render(<Dados />)
    fireEvent.change(screen.getByLabelText('SKU'), { target: { value: 'PLA-01' } })
    fireEvent.change(campoEan(), { target: { value: `${EAN} ` } })
    expect(estado.sku).toBe('PLA-01')
    expect(estado.ean).toBe(EAN)
  })

  it('o Enter do leitor não salva o produto pela metade', () => {
    render(<Dados />)
    // fireEvent devolve false quando a tela cancela a ação padrão (aqui, enviar o formulário).
    expect(fireEvent.keyDown(campoEan(), { key: 'Enter' })).toBe(false)
    expect(fireEvent.keyDown(campoEan(), { key: 'Tab' })).toBe(true)
  })

  it('mostra o aviso do dígito e, se o servidor recusar, a mensagem dele no lugar', () => {
    const { rerender } = render(<Dados inicial={{ ean: '4006381333930' }} />)
    expect(screen.getByText(/devia ser 1/)).toBeTruthy()
    rerender(<Dados inicial={{ ean: '4006381333930' }} errors={{ ean: `O EAN ${EAN} já é o código de outro produto.` }} />)
    expect(screen.getByText(/já é o código de outro produto/)).toBeTruthy()
    expect(screen.queryByText(/devia ser 1/)).toBeNull()
  })

  it('em branco com o SKU sendo um EAN, diz que vale o SKU', () => {
    render(<Dados inicial={{ sku: EAN }} />)
    expect(screen.getByText(/Em branco, vale o SKU/)).toBeTruthy()
    fireEvent.change(campoEan(), { target: { value: OUTRO_EAN } })
    expect(screen.queryByText(/Em branco, vale o SKU/)).toBeNull()
  })

  it('no produto variável o campo não aparece: cada valor da grade tem o seu', () => {
    render(<Dados variavel />)
    expect(screen.queryByLabelText('EAN (código de barras)')).toBeNull()
    expect(screen.getByLabelText('SKU')).toBeTruthy()
  })

  it('trocar o SKU que era o EAN guarda o código antigo no campo EAN, à vista', () => {
    render(<Dados inicial={{ sku: EAN }} />)
    const sku = screen.getByLabelText('SKU')
    fireEvent.change(sku, { target: { value: 'PLA-01' } })
    fireEvent.blur(sku)
    expect(estado.ean).toBe(EAN)
    expect(campoEan().value).toBe(EAN)
  })

  it('não guarda nada quando o SKU antigo não era EAN, quando o novo também é EAN ou quando já há EAN', () => {
    expect(eanAoTrocarSku(EAN, 'PLA-01', '')).toBe(EAN)
    expect(eanAoTrocarSku('PLA-00', 'PLA-01', '')).toBeNull()
    expect(eanAoTrocarSku(EAN, OUTRO_EAN, '')).toBeNull()
    expect(eanAoTrocarSku(EAN, 'PLA-01', OUTRO_EAN)).toBeNull()
  })
})

describe('UC-PCAD-44 · o EAN em cada valor da grade', () => {
  it('manda o EAN só do valor preenchido', () => {
    const envio = camposDaGrade(
      { modeloId: 1, formato: 'with_out_variation', valores: [{ nome: 'P', ean: ` ${EAN} `, preco }, { nome: 'M', preco }] },
      undefined,
      0,
    )
    const [p, m] = envio.product_variation[0]!.variations as Array<Record<string, unknown>>
    expect(p!.ean).toBe(EAN)
    expect('ean' in m!).toBe(false)
  })
})

const gravada = {
  modelo: 'Tamanho',
  linhas: [
    { variacaoId: 1, valor: 'P', subSku: 'CAM-1', ean: EAN, compra: 10, margem: 50, venda: 15 },
    { variacaoId: 2, valor: 'M', subSku: 'CAM-2', ean: '', compra: 10, margem: 50, venda: 15 },
  ],
}

describe('UC-PEDIT-45 · o EAN na grade do Editar', () => {
  it('manda só a linha em que o EAN mudou, e apagar manda vazio', () => {
    const linhas = [
      { variacaoId: 1, subSku: 'CAM-1', ean: '', preco },
      { variacaoId: 2, subSku: 'CAM-2', ean: OUTRO_EAN, preco },
    ]
    expect(camposDaGradeEditada(gravada, linhas, 0, false)).toEqual({
      variacoes_editadas: { 1: { ean: '' }, 2: { ean: OUTRO_EAN } },
    })
  })

  it('sem mexer não manda nada', () => {
    const linhas = [
      { variacaoId: 1, subSku: 'CAM-1', ean: EAN, preco },
      { variacaoId: 2, subSku: 'CAM-2', ean: '', preco },
    ]
    expect(camposDaGradeEditada(gravada, linhas, 0, false)).toEqual({})
  })
})

const editar = (produto: Record<string, unknown>) => {
  enviado.payload = null
  const props = {
    ...opcoes,
    subUnits: {}, subCategories: {}, taxAttributes: {}, businessLocations: { 3: 'Loja' }, rackDetails: {}, saldoPorLocal: {},
    enderecoNoEstoque: {}, permissions: { opening_stock: false, delete: false }, enableExpiry: false,
    product: {
      id: 9, name: 'Placa ACM', sku: 'PLA-01', ean: EAN, type: 'single', brandId: null, unitId: 4, subUnitIds: null, categoryId: null,
      subCategoryId: null, tax: null, taxType: 'exclusive', origemMercadoria: 0, barcodeType: 'C128', enableStock: true, alertQuantity: null,
      weight: null, productDescription: null, productLocations: [3], image: null, warrantyId: null, camposPersonalizados: {},
      expiryPeriod: null, expiryPeriodType: null, ...produto,
    },
  } as unknown as ProdutoEditPageProps
  const { container } = render(<ProdutoEdit {...props} />)
  return () => fireEvent.submit(container.querySelector('#produto-edit-form') as HTMLFormElement)
}

describe('UC-PEDIT-45 · o EAN no Editar', () => {
  it('mostra o EAN gravado e, sem mexer, não o manda', () => {
    const salvar = editar({})
    expect(campoEan().value).toBe(EAN)
    salvar()
    expect(enviado.payload).not.toBeNull()
    expect('ean' in enviado.payload!).toBe(false)
  })

  it('trocar manda o novo; apagar manda vazio, para tirar o código', () => {
    const salvar = editar({})
    fireEvent.change(campoEan(), { target: { value: OUTRO_EAN } })
    salvar()
    expect(enviado.payload!.ean).toBe(OUTRO_EAN)
    fireEvent.change(campoEan(), { target: { value: '' } })
    salvar()
    expect(enviado.payload!.ean).toBe('')
  })

  it('variável: o EAN aparece por linha da grade, e o Enter vai para a linha de baixo', () => {
    const salvar = editar({ type: 'variable', ean: '', gradeVariavel: gravada })
    expect(screen.queryByLabelText('EAN (código de barras)')).toBeNull()
    const [um, dois] = [screen.getByLabelText('EAN 1') as HTMLInputElement, screen.getByLabelText('EAN 2') as HTMLInputElement]
    expect(um.value).toBe(EAN)
    expect(fireEvent.keyDown(um, { key: 'Enter' })).toBe(false)
    expect(document.activeElement).toBe(dois)
    fireEvent.change(dois, { target: { value: OUTRO_EAN } })
    salvar()
    expect(enviado.payload!.variacoes_editadas).toEqual({ 2: { ean: OUTRO_EAN } })
  })
})
