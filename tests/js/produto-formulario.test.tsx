// Formulário de produto (Novo e Editar) com as listas que o servidor manda de verdade.
//
// O servidor acrescenta a chave '' às listas de unidades ("Selecionar") e de impostos ("nenhum")
// para os selects do Blade. O Select do Radix não aceita item com valor vazio: em 2026-10-16 a
// tela Novo produto aberta pela lista /products/unificado ficava EM BRANCO em produção, com
// "A <Select.Item /> must have a value prop that is not an empty string" no console.
// Este teste usa as listas com a chave vazia e prova que as duas telas renderizam.
import { render, screen, fireEvent } from '@testing-library/react'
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
import ProdutoEdit from '@/Pages/Produto/Edit'
import { opcoesDe } from '@/Pages/Produto/_components/formulario/tipos'
import { digitoVerificadorGtin } from '@/Lib/gtin'
import { avisoCodigoBarras } from '@/Pages/Produto/_components/formulario/ean'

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

// As seções na forma do protótipo (produto-blade-forms.jsx, FormProduto), desde 2026-11-04.
const secoes = ['Dados do produto', 'Configurações', 'Fiscal', 'Preços']

describe('opcoesDe', () => {
  it('tira a chave vazia e mantém as outras na ordem', () => {
    expect(opcoesDe({ '': 'Selecionar', 4: 'Unidade (UN)', 5: 'Metro (M)' })).toEqual([
      ['4', 'Unidade (UN)'],
      ['5', 'Metro (M)'],
    ])
    expect(opcoesDe({ C128: 'Code 128' })).toEqual([['C128', 'Code 128']])
  })
})

describe('Novo produto com as listas do servidor', () => {
  it('renderiza as 4 seções em vez de quebrar', () => {
    render(
      <ProdutoCreate
        {...(listasDoServidor as never)}
        barcodeDefault="C128"
        defaultProfitPercent={25}
        duplicateProduct={null}
        sellingPriceGroupCount={0}
        commonSettings={{}}
        enableExpiry={false}
        enableLot={false}
        enableRacks={false}
      />,
    )
    for (const s of secoes) expect(screen.getByText(s)).toBeTruthy()
  })

  it('UC-PCAD-43 · produto novo não mostra o imposto antigo', () => {
    render(
      <ProdutoCreate
        {...(listasDoServidor as never)}
        barcodeDefault="C128"
        defaultProfitPercent={25}
        duplicateProduct={null}
        sellingPriceGroupCount={0}
        commonSettings={{}}
        enableExpiry={false}
        enableLot={false}
        enableRacks={false}
      />,
    )
    expect(document.querySelector('#tax')).toBeNull()
    // O título da seção só cita os campos que ela tem: sem CFOP, e sem natureza no Novo.
    expect(screen.getByText('NCM · CEST · origem')).toBeTruthy()
  })
})

// UC-PCAD-12 — a validade do Novo produto. O ProductController@store só grava a validade quando
// vêm o número E o período (`expiry_period_type`). A tela mandava o período sempre vazio: a
// validade digitada era descartada. Agora segue o Blade: meses por padrão; com a validade lançada
// na compra (`add_expiry`), o campo fica escondido e vai como 12 meses.
describe('UC-PCAD-12 · Novo produto — validade', () => {
  const novo = (enableExpiry: boolean, expiryType?: string) =>
    render(
      <ProdutoCreate
        {...(listasDoServidor as never)}
        barcodeDefault="C128"
        defaultProfitPercent={25}
        duplicateProduct={null}
        sellingPriceGroupCount={0}
        commonSettings={{}}
        enableExpiry={enableExpiry}
        expiryType={expiryType}
        enableLot={false}
        enableRacks={false}
      />,
    )
  const salvar = (container: HTMLElement) => {
    enviado.payload = null
    fireEvent.submit(container.querySelector('form#produto-create-form') as HTMLFormElement)
    return enviado.payload as Record<string, unknown>
  }

  it('validade pela fabricação: "Expira em" em meses, e o envio leva o número com o período', () => {
    const { container } = novo(true, 'add_manufacturing')

    expect(screen.getByText('Expira em')).toBeTruthy()
    expect(document.querySelector('#expiry_period_type')?.textContent).toContain('meses')
    fireEvent.change(document.querySelector('#expiry_period') as HTMLInputElement, { target: { value: '6' } })

    const envio = salvar(container)
    expect(envio.expiry_period).toBe('6')
    expect(envio.expiry_period_type).toBe('months')
  })

  it('validade lançada na compra: campo escondido e o envio leva 12 meses, como o Blade', () => {
    const { container } = novo(true, 'add_expiry')

    expect(document.querySelector('#expiry_period')).toBeNull()
    const envio = salvar(container)
    expect(envio.expiry_period).toBe('12')
    expect(envio.expiry_period_type).toBe('months')
  })

  it('empresa sem validade: o campo não aparece', () => {
    novo(false)
    expect(document.querySelector('#expiry_period')).toBeNull()
  })
})

describe('Editar produto com as listas do servidor', () => {
  it('renderiza as 4 seções e mostra o imposto do produto', () => {
    render(
      <ProdutoEdit
        {...(listasDoServidor as never)}
        product={{
          id: 9, name: 'Lona 440g', sku: 'LON-440', type: 'single', brandId: 3, unitId: 5,
          subUnitIds: null, categoryId: 1, subCategoryId: null, tax: 1, taxType: 'exclusive',
          origemMercadoria: 0, barcodeType: 'C128', enableStock: true, alertQuantity: null,
          weight: null, productDescription: null, productLocations: [1], image: null,
          warrantyId: null, camposPersonalizados: {}, expiryPeriod: null, expiryPeriodType: null,
        }}
        subUnits={{}}
        permissions={{ opening_stock: false, delete: false }}
      />,
    )
    for (const s of [...secoes.slice(0, 3), 'Impostos e preços']) expect(screen.getByText(s)).toBeTruthy()
    expect(document.querySelector('#tax')?.textContent).toContain('ICMS 18%')
  })
})

// UC-PCAD-13 e UC-PCAD-14 — o NCM no Novo produto (CU-PROD-16 e CU-PROD-18 do SDD). Decisão [M]
// 2026-10-20: o NCM entra no cadastro, mas não é obrigatório, porque produto de serviço não tem
// NCM. Sem NCM a tela só avisa; o envio segue.
describe('UC-PCAD-13 · UC-PCAD-14 · NCM no Novo produto', () => {
  const novo = (duplicateProduct: Record<string, unknown> | null = null) =>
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
  const campoNcm = () => document.querySelector('#ncm') as HTMLInputElement
  const aviso = () => screen.queryByTestId('ncm-aviso')
  const salvar = (container: HTMLElement) => {
    enviado.payload = null
    fireEvent.submit(container.querySelector('form#produto-create-form') as HTMLFormElement)
    return enviado.payload as Record<string, unknown> | null
  }
  const produtoOriginal = (ncm: string) => ({
    id: 21, name: 'Lona 440g', brand_id: null, unit_id: 4, category_id: null, sub_category_id: null,
    tax: null, tax_type: 'exclusive', origem_mercadoria: 0, ncm, barcode_type: 'C128', sku: 'LON-440',
    alert_quantity: null, weight: null, product_description: null, type: 'single',
  })

  it('UC-PCAD-14 · sem NCM a tela avisa, e o produto é enviado assim mesmo', () => {
    const { container } = novo()

    expect(campoNcm().value).toBe('')
    expect(aviso()?.textContent).toContain('Sem NCM a nota fiscal de mercadoria não sai')

    const envio = salvar(container)
    expect(envio).not.toBeNull()
    expect(envio?.ncm).toBe('')
  })

  it('UC-PCAD-14 · NCM incompleto avisa que são 8 dígitos', () => {
    novo()
    fireEvent.change(campoNcm(), { target: { value: '4911' } })

    expect(aviso()?.textContent).toBe('O NCM tem 8 dígitos.')
  })

  it('UC-PCAD-36 · NCM 0000.00.00 avisa que não vale', () => {
    novo()
    fireEvent.change(campoNcm(), { target: { value: '0000.00.00' } })

    expect(aviso()?.textContent).toBe('O NCM tem 8 dígitos e não pode ser 0000.00.00.')
  })

  it('UC-PCAD-13 · NCM digitado com pontos vai só com os 8 dígitos, e o aviso some', () => {
    const { container } = novo()
    fireEvent.change(campoNcm(), { target: { value: '4911.10.90' } })

    expect(campoNcm().value).toBe('49111090')
    expect(aviso()).toBeNull()
    expect(salvar(container)?.ncm).toBe('49111090')
  })

  it('UC-PCAD-13 · duplicar traz o NCM do original, e o "0" do banco aparece vazio', () => {
    const comNcm = novo(produtoOriginal('4911.10.90'))
    expect(campoNcm().value).toBe('49111090')
    comNcm.unmount()

    novo(produtoOriginal('0'))
    expect(campoNcm().value).toBe('')
    expect(aviso()).not.toBeNull()
  })
})

// UC-PEDIT-11 — o NCM na tela Editar. A tela mostra o NCM gravado, só com dígitos, e só o manda
// quando a pessoa mexeu nele: um NCM antigo fora do formato não pode barrar a edição de outro campo.
describe('UC-PEDIT-11 · NCM no Editar produto', () => {
  const editar = (ncm: string | null) =>
    render(
      <ProdutoEdit
        {...(listasDoServidor as never)}
        product={{
          id: 9, name: 'Lona 440g', sku: 'LON-440', type: 'single', brandId: 3, unitId: 5,
          subUnitIds: null, categoryId: 1, subCategoryId: null, tax: 1, taxType: 'exclusive',
          origemMercadoria: 0, ncm, barcodeType: 'C128', enableStock: true, alertQuantity: null,
          weight: null, productDescription: null, productLocations: [1], image: null,
          warrantyId: null, camposPersonalizados: {}, expiryPeriod: null, expiryPeriodType: null,
        }}
        subUnits={{}}
        permissions={{ opening_stock: false, delete: false }}
      />,
    )
  const campoNcm = () => document.querySelector('#ncm') as HTMLInputElement
  const aviso = () => screen.queryByTestId('ncm-aviso')
  const salvar = (container: HTMLElement) => {
    enviado.payload = null
    fireEvent.submit(container.querySelector('form#produto-edit-form') as HTMLFormElement)
    return enviado.payload as Record<string, unknown> | null
  }

  it('mostra o NCM gravado só com dígitos', () => {
    editar('4911.10.90')
    expect(campoNcm().value).toBe('49111090')
    expect(aviso()).toBeNull()
  })

  it('sem mexer no NCM, o envio não leva o campo', () => {
    const { container } = editar('49111090')
    fireEvent.change(document.querySelector('#name') as HTMLInputElement, { target: { value: 'Lona 440g fosca' } })

    const envio = salvar(container)
    expect(envio?.name).toBe('Lona 440g fosca')
    expect(envio && 'ncm' in envio).toBe(false)
  })

  it('NCM antigo fora do formato avisa, mas não vai no envio se a pessoa não mexer nele', () => {
    const { container } = editar('4911')
    expect(aviso()?.textContent).toBe('O NCM tem 8 dígitos.')

    const envio = salvar(container)
    expect(envio).not.toBeNull()
    expect(envio && 'ncm' in envio).toBe(false)
  })

  it('NCM alterado vai no envio', () => {
    const { container } = editar('49111090')
    fireEvent.change(campoNcm(), { target: { value: '3926.90.90' } })

    expect(salvar(container)?.ncm).toBe('39269090')
  })

  it('NCM apagado vai vazio no envio, e a tela avisa', () => {
    const { container } = editar('49111090')
    fireEvent.change(campoNcm(), { target: { value: '' } })

    expect(aviso()?.textContent).toContain('Sem NCM a nota fiscal de mercadoria não sai')
    expect(salvar(container)?.ncm).toBe('')
  })
})

// UC-PCAD-15 e UC-PEDIT-12 — o CEST no cadastro. 7 dígitos (Convênio ICMS 142/2018). Só a mercadoria
// com substituição tributária precisa dele: vazio não avisa; só o CEST incompleto avisa.
describe('UC-PCAD-15 · UC-PEDIT-12 · CEST no cadastro', () => {
  const novo = (duplicateProduct: Record<string, unknown> | null = null) =>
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
  const editar = (cest: string | null) =>
    render(
      <ProdutoEdit
        {...(listasDoServidor as never)}
        product={{
          id: 9, name: 'Lona 440g', sku: 'LON-440', type: 'single', brandId: 3, unitId: 5,
          subUnitIds: null, categoryId: 1, subCategoryId: null, tax: 1, taxType: 'exclusive',
          origemMercadoria: 0, ncm: '49111090', cest, barcodeType: 'C128', enableStock: true,
          alertQuantity: null, weight: null, productDescription: null, productLocations: [1],
          image: null, warrantyId: null, camposPersonalizados: {}, expiryPeriod: null,
          expiryPeriodType: null,
        }}
        subUnits={{}}
        permissions={{ opening_stock: false, delete: false }}
      />,
    )
  const campoCest = () => document.querySelector('#cest') as HTMLInputElement
  const aviso = () => screen.queryByTestId('cest-aviso')
  const salvar = (container: HTMLElement, form: string) => {
    enviado.payload = null
    fireEvent.submit(container.querySelector(`form#${form}`) as HTMLFormElement)
    return enviado.payload as Record<string, unknown> | null
  }

  it('UC-PCAD-15 · sem CEST não avisa, e o envio leva o campo vazio', () => {
    const { container } = novo()

    expect(campoCest().value).toBe('')
    expect(aviso()).toBeNull()
    expect(salvar(container, 'produto-create-form')?.cest).toBe('')
  })

  it('UC-PCAD-15 · CEST com pontos vai só com os 7 dígitos', () => {
    const { container } = novo()
    fireEvent.change(campoCest(), { target: { value: '28.038.00' } })

    expect(campoCest().value).toBe('2803800')
    expect(aviso()).toBeNull()
    expect(salvar(container, 'produto-create-form')?.cest).toBe('2803800')
  })

  it('UC-PCAD-15 · CEST incompleto avisa que são 7 dígitos', () => {
    novo()
    fireEvent.change(campoCest(), { target: { value: '28038' } })

    expect(aviso()?.textContent).toBe('O CEST tem 7 dígitos.')
  })

  it('UC-PCAD-15 · duplicar traz o CEST do original', () => {
    novo({
      id: 21, name: 'Lona 440g', brand_id: null, unit_id: 4, category_id: null, sub_category_id: null,
      tax: null, tax_type: 'exclusive', origem_mercadoria: 0, ncm: '49111090', cest: '28.038.00',
      barcode_type: 'C128', sku: 'LON-440', alert_quantity: null, weight: null,
      product_description: null, type: 'single',
    })
    expect(campoCest().value).toBe('2803800')
  })

  it('UC-PEDIT-12 · mostra o CEST gravado e, sem mexer nele, o envio não leva o campo', () => {
    const { container } = editar('28.038.00')
    expect(campoCest().value).toBe('2803800')

    const envio = salvar(container, 'produto-edit-form')
    expect(envio).not.toBeNull()
    expect(envio && 'cest' in envio).toBe(false)
  })

  it('UC-PEDIT-12 · CEST alterado vai no envio', () => {
    const { container } = editar('2803800')
    fireEvent.change(campoCest(), { target: { value: '1700100' } })

    expect(salvar(container, 'produto-edit-form')?.cest).toBe('1700100')
  })

  it('UC-PEDIT-12 · CEST apagado vai vazio no envio', () => {
    const { container } = editar('2803800')
    fireEvent.change(campoCest(), { target: { value: '' } })

    expect(salvar(container, 'produto-edit-form')?.cest).toBe('')
  })
})

// UC-PCAD-16 e UC-PEDIT-13 — peso líquido e dimensões da embalagem (CU-PROD-17). O "Peso" de
// sempre passa a se chamar "Peso bruto (kg)"; os quatro campos novos são opcionais.
describe('UC-PCAD-16 · UC-PEDIT-13 · peso e dimensões no cadastro', () => {
  const novo = () =>
    render(
      <ProdutoCreate
        {...(listasDoServidor as never)}
        barcodeDefault="C128"
        defaultProfitPercent={25}
        duplicateProduct={null}
        sellingPriceGroupCount={0}
        commonSettings={{}}
        enableExpiry={false}
        enableLot={false}
        enableRacks={false}
      />,
    )
  const editar = () =>
    render(
      <ProdutoEdit
        {...(listasDoServidor as never)}
        product={{
          id: 9, name: 'Lona 440g', sku: 'LON-440', type: 'single', brandId: 3, unitId: 5,
          subUnitIds: null, categoryId: 1, subCategoryId: null, tax: 1, taxType: 'exclusive',
          origemMercadoria: 0, ncm: '49111090', cest: null, barcodeType: 'C128', enableStock: true,
          alertQuantity: null, weight: 1.6, pesoLiquido: '1.250', larguraCm: '30.00',
          alturaCm: '20.50', comprimentoCm: '10.00', productDescription: null, productLocations: [1],
          image: null, warrantyId: null, camposPersonalizados: {}, expiryPeriod: null,
          expiryPeriodType: null,
        }}
        subUnits={{}}
        permissions={{ opening_stock: false, delete: false }}
      />,
    )
  const campo = (id: string) => document.querySelector(`#${id}`) as HTMLInputElement
  const salvar = (container: HTMLElement, form: string) => {
    enviado.payload = null
    fireEvent.submit(container.querySelector(`form#${form}`) as HTMLFormElement)
    return enviado.payload as Record<string, unknown> | null
  }

  it('UC-PCAD-16 · o peso de sempre aparece como peso bruto, e os campos novos existem', () => {
    novo()
    expect(document.querySelector('label[for="weight"]')?.textContent).toBe('Peso bruto (kg)')
    for (const id of ['peso_liquido', 'largura_cm', 'altura_cm', 'comprimento_cm']) {
      expect(campo(id)).not.toBeNull()
    }
  })

  it('UC-PCAD-16 · o envio leva o peso líquido e as dimensões digitados', () => {
    const { container } = novo()
    fireEvent.change(campo('peso_liquido'), { target: { value: '1.25' } })
    fireEvent.change(campo('largura_cm'), { target: { value: '30' } })
    fireEvent.change(campo('altura_cm'), { target: { value: '20.5' } })
    fireEvent.change(campo('comprimento_cm'), { target: { value: '10' } })

    const envio = salvar(container, 'produto-create-form')
    expect(envio?.peso_liquido).toBe('1.25')
    expect(envio?.largura_cm).toBe('30')
    expect(envio?.altura_cm).toBe('20.5')
    expect(envio?.comprimento_cm).toBe('10')
  })

  it('UC-PCAD-16 · sem preencher, o envio leva os quatro vazios', () => {
    const { container } = novo()
    const envio = salvar(container, 'produto-create-form')
    for (const id of ['peso_liquido', 'largura_cm', 'altura_cm', 'comprimento_cm']) {
      expect(envio?.[id]).toBe('')
    }
  })

  it('UC-PEDIT-13 · o Editar mostra os valores gravados e os devolve no envio', () => {
    const { container } = editar()
    expect(campo('peso_liquido').value).toBe('1.250')
    expect(campo('largura_cm').value).toBe('30.00')

    const envio = salvar(container, 'produto-edit-form')
    expect(envio?.peso_liquido).toBe('1.250')
    expect(envio?.altura_cm).toBe('20.50')
  })

  it('UC-PEDIT-13 · campo apagado vai vazio no envio', () => {
    const { container } = editar()
    fireEvent.change(campo('altura_cm'), { target: { value: '' } })

    expect(salvar(container, 'produto-edit-form')?.altura_cm).toBe('')
  })
})

// UC-PEDIT-14 — a natureza fiscal no Editar (CU-PROD-19). Quem decide se o produto é mercadoria ou
// serviço é o contador, na Tributação; o cadastro só mostra. Produto de serviço não leva NCM, então
// o aviso de "sem NCM" não aparece para ele.
describe('UC-PEDIT-14 · natureza fiscal no Editar produto', () => {
  const editar = (naturezaFiscal: Record<string, unknown> | null, ncm: string | null = null) =>
    render(
      <ProdutoEdit
        {...(listasDoServidor as never)}
        product={{
          id: 9, name: 'Arte de banner', sku: 'ART-01', type: 'single', brandId: 3, unitId: 5,
          subUnitIds: null, categoryId: 1, subCategoryId: null, tax: 2, taxType: 'exclusive',
          origemMercadoria: 0, ncm, barcodeType: 'C128', enableStock: false, alertQuantity: null,
          weight: null, productDescription: null, productLocations: [1], image: null,
          warrantyId: null, camposPersonalizados: {}, expiryPeriod: null, expiryPeriodType: null,
          naturezaFiscal,
        } as never}
        subUnits={{}}
        permissions={{ opening_stock: false, delete: false }}
      />,
    )
  const natureza = () => screen.queryByTestId('natureza-fiscal')
  const aviso = () => screen.queryByTestId('ncm-aviso')

  it('produto de serviço mostra a natureza e o item da LC 116, e não avisa a falta de NCM', () => {
    editar({ natureza: 'servico', codigoServico: '24.01', link: '/nfe-brasil/tributacao?produto=9' })

    expect(natureza()?.textContent).toContain('Serviço')
    expect(natureza()?.textContent).toContain('item 24.01 da LC 116')
    expect(natureza()?.querySelector('a')?.getAttribute('href')).toBe('/nfe-brasil/tributacao?produto=9')
    expect(aviso()).toBeNull()
  })

  it('produto de mercadoria sem NCM continua com o aviso', () => {
    editar({ natureza: 'mercadoria', codigoServico: null, link: null })

    expect(screen.getByText('natureza · NCM · CEST · origem')).toBeTruthy()
    expect(natureza()?.textContent).toContain('Mercadoria')
    expect(aviso()?.textContent).toContain('Sem NCM a nota fiscal de mercadoria não sai')
  })

  it('produto de serviço com NCM no formato errado ainda avisa o formato', () => {
    editar({ natureza: 'servico', codigoServico: '24.01', link: null }, '4911')

    expect(aviso()?.textContent).toBe('O NCM tem 8 dígitos.')
  })

  it('sem o módulo Fiscal (o servidor não manda natureza), não mostra a natureza', () => {
    editar(null)

    expect(natureza()).toBeNull()
    expect(aviso()?.textContent).toContain('Sem NCM a nota fiscal de mercadoria não sai')
  })

  it('produto sem decisão do contador mostra "Mercadoria · padrão" e mantém o aviso de NCM (decisão [W] 2026-11-25)', () => {
    editar({ natureza: 'mercadoria', codigoServico: null, padrao: true, link: '/nfe-brasil/tributacao?produto=9' })

    expect(natureza()?.textContent).toContain('Mercadoria · padrão')
    expect(natureza()?.textContent).toContain('O contador ainda não decidiu')
    expect(natureza()?.querySelector('a')?.getAttribute('href')).toBe('/nfe-brasil/tributacao?produto=9')
    expect(aviso()?.textContent).toContain('Sem NCM a nota fiscal de mercadoria não sai')
  })

  it('produto marcado pendente na Tributação continua "A decidir pelo contador"', () => {
    editar({ natureza: 'pendente', codigoServico: null, link: null })

    expect(natureza()?.textContent).toContain('A decidir pelo contador')
    expect(natureza()?.textContent).not.toContain('padrão')
  })
})

// UC-PCAD-17 e UC-PEDIT-15 — aviso de código de barras EAN/UPC (CU-PROD-18). O código de barras é o
// SKU. Com EAN-13, EAN-8 ou UPC-A, SKU com letra ou com o último dígito errado não vira etiqueta
// (milon/barcode v13.1 recusa). O aviso não impede salvar.
describe('UC-PCAD-17 · UC-PEDIT-15 · aviso de código de barras EAN', () => {
  it('UC-PCAD-17 · o dígito verificador segue a regra GS1 nos códigos de exemplo', () => {
    expect(digitoVerificadorGtin('400638133393')).toBe(1) // EAN-13 4006381333931
    expect(digitoVerificadorGtin('9638507')).toBe(4) // EAN-8 96385074
    expect(digitoVerificadorGtin('03600029145')).toBe(2) // UPC-A 036000291452
  })

  it('UC-PCAD-17 · só avisa nos tipos EAN-13, EAN-8 e UPC-A, e nunca com SKU vazio', () => {
    expect(avisoCodigoBarras('4006381333931', 'EAN13')).toBeNull()
    expect(avisoCodigoBarras('96385074', 'EAN8')).toBeNull()
    expect(avisoCodigoBarras('036000291452', 'UPCA')).toBeNull()
    expect(avisoCodigoBarras('LON-440', 'C128')).toBeNull()
    expect(avisoCodigoBarras('', 'EAN13')).toBeNull()
    // Código mais curto: a etiqueta completa com zeros, então não avisa.
    expect(avisoCodigoBarras('1234', 'EAN13')).toBeNull()

    expect(avisoCodigoBarras('LON-440', 'EAN13')).toContain('só tem números')
    expect(avisoCodigoBarras('4006381333932', 'EAN13')).toContain('devia ser 1')
    expect(avisoCodigoBarras('40063813339310', 'EAN13')).toBe('O EAN-13 tem 13 dígitos, e este SKU tem 14.')
  })

  const novo = () =>
    render(
      <ProdutoCreate
        {...(listasDoServidor as never)}
        barcodeDefault="EAN13"
        defaultProfitPercent={25}
        duplicateProduct={null}
        sellingPriceGroupCount={0}
        commonSettings={{}}
        enableExpiry={false}
        enableLot={false}
        enableRacks={false}
      />,
    )
  const campoSku = () => document.querySelector('#sku') as HTMLInputElement
  const aviso = () => screen.queryByTestId('ean-aviso')

  it('UC-PCAD-17 · no Novo com EAN-13, SKU com dígito errado avisa e o produto é enviado assim mesmo', () => {
    const { container } = novo()
    expect(aviso()).toBeNull()

    fireEvent.change(campoSku(), { target: { value: '4006381333932' } })
    expect(aviso()?.textContent).toContain('O último dígito do EAN-13 não confere com os outros (devia ser 1)')

    enviado.payload = null
    fireEvent.submit(container.querySelector('form#produto-create-form') as HTMLFormElement)
    expect((enviado.payload as Record<string, unknown> | null)?.sku).toBe('4006381333932')

    fireEvent.change(campoSku(), { target: { value: '4006381333931' } })
    expect(aviso()).toBeNull()
  })

  const editar = (sku: string, barcodeType: string) =>
    render(
      <ProdutoEdit
        {...(listasDoServidor as never)}
        product={{
          id: 9, name: 'Lona 440g', sku, type: 'single', brandId: 3, unitId: 5,
          subUnitIds: null, categoryId: 1, subCategoryId: null, tax: 1, taxType: 'exclusive',
          origemMercadoria: 0, barcodeType, enableStock: true, alertQuantity: null,
          weight: null, productDescription: null, productLocations: [1], image: null,
          warrantyId: null, camposPersonalizados: {}, expiryPeriod: null, expiryPeriodType: null,
        }}
        subUnits={{}}
        permissions={{ opening_stock: false, delete: false }}
      />,
    )

  it('UC-PEDIT-15 · no Editar, SKU com letra num produto EAN-13 avisa', () => {
    editar('LON-440', 'EAN13')
    expect(aviso()?.textContent).toContain('O EAN-13 só tem números')
  })

  it('UC-PEDIT-15 · no Editar, o mesmo SKU com Code 128 não avisa', () => {
    editar('LON-440', 'C128')
    expect(aviso()).toBeNull()
  })
})
