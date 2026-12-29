// Editar e Novo produto: o que a tela manda dos campos que só a tela antiga tinha — UC-PEDIT-40 e
// UC-PCAD-42 (resources/js/Pages/Produto/Edit.casos.md e Create.casos.md).
//
// A lista de chaves do envio sem mexer é a MESMA que o Pest EditarProdutoNadaMudaTest usa para provar que
// nenhuma coluna muda (tests/fixtures/produto-editar-envio.json).
import { render, fireEvent, cleanup, screen } from '@testing-library/react'
import { afterEach, describe, it, expect, vi } from 'vitest'
import chaves from '../fixtures/produto-editar-envio.json'
import { quantidadeParaEnvio, soOQueMudou } from '@/Pages/Produto/_components/formulario/envio'

const enviado: { payload: Record<string, unknown> | null } = { payload: null }

vi.mock('@inertiajs/react', async () => {
  const React = await import('react')
  return {
    Head: () => null,
    router: { reload: vi.fn() },
    Deferred: ({ children }: { children: React.ReactNode }) => children,
    Link: ({ href, children, ...resto }: { href: string; children: React.ReactNode }) => React.createElement('a', { href, ...resto }, children),
    useForm: (inicial: Record<string, unknown>) => {
      const [data, setData] = React.useState(inicial)
      const [errors, setErrors] = React.useState<Record<string, string>>({})
      const transformar = React.useRef((d: Record<string, unknown>) => d)
      const enviar = () => {
        enviado.payload = transformar.current(data)
      }
      return {
        data,
        setData: (k: string, v: unknown) => setData((d) => ({ ...d, [k]: v })),
        setError: (k: string, v: string) => setErrors((e) => ({ ...e, [k]: v })),
        transform: (fn: (d: Record<string, unknown>) => Record<string, unknown>) => {
          transformar.current = fn
        },
        put: enviar,
        post: enviar,
        processing: false,
        errors,
      }
    },
  }
})
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: unknown }) => children }))

import ProdutoEdit from '@/Pages/Produto/Edit'
import type { ProdutoEditPageProps } from '@/Pages/Produto/Edit'
import ProdutoCreate from '@/Pages/Produto/Create'
import type { ProdutoCreatePageProps } from '@/Pages/Produto/Create'

const comuns = {
  categories: { 1: 'Placas' }, brands: { 2: 'Marca' }, units: { 4: 'Unidade (UN)', 5: 'Chapa (CH)' }, taxes: { '': 'Nenhum' }, taxAttributes: {},
  barcodeTypes: { C128: 'Code 128' }, subCategories: {}, businessLocations: { 3: 'Loja' }, productTypes: { single: 'Simples', combo: 'Combo' },
  warranties: { 6: '12 meses' }, enderecoNoEstoque: { prateleira: true, fileira: true, posicao: true },
  segundaUnidade: true, lojaVirtual: true, modelosDeAparelho: { 8: 'Moto G' }, enableExpiry: true, expiryType: 'add_manufacturing',
}
const editar = (produto: Partial<ProdutoEditPageProps['product']> = {}, props: Partial<ProdutoEditPageProps> = {}) => {
  const p: ProdutoEditPageProps = {
    ...comuns, subUnits: {}, rackDetails: { 3: { rack: 'A1', row: '2', position: '3', location_id: 3 } } as never, saldoPorLocal: { 3: 7 },
    permissions: { opening_stock: true, delete: false },
    product: {
      id: 9, name: 'Placa ACM', sku: 'PLA-01', type: 'single', brandId: 2, unitId: 4, subUnitIds: null, categoryId: 1, subCategoryId: null, tax: null,
      taxType: 'exclusive', barcodeType: 'C128', enableStock: true, alertQuantity: 1.1255, weight: null, productDescription: '<p>Placa <b>ACM</b></p>',
      productLocations: [3], image: null, warrantyId: 6, camposPersonalizados: {}, expiryPeriod: 6.5, expiryPeriodType: 'months', localPadraoId: 3,
      notForSelling: true, secondaryUnitId: 5, preparationTime: 45, woocommerceDisableSync: true, repairModelId: 8,
      precoSimples: { variacaoId: 1, compra: 10.1234, margem: 25.4321, venda: 12.6987 },
      ...produto,
    },
    ...props,
  }
  const { container } = render(<ProdutoEdit {...p} />)
  return () => {
    enviado.payload = null
    fireEvent.submit(container.querySelector('form#produto-edit-form') as HTMLFormElement)
    return enviado.payload as Record<string, unknown>
  }
}
const criar = (props: Partial<ProdutoCreatePageProps> = {}) => {
  const p: ProdutoCreatePageProps = {
    ...comuns, barcodeDefault: 'C128', defaultProfitPercent: 25, duplicateProduct: null, rackDetails: null, sellingPriceGroupCount: 0, commonSettings: {},
    enableLot: false, enableRacks: false, enableExpiry: true, ...props,
  }
  const { container } = render(<ProdutoCreate {...p} />)
  return () => {
    enviado.payload = null
    fireEvent.submit(container.querySelector('form#produto-create-form') as HTMLFormElement)
    return enviado.payload as Record<string, unknown> | null
  }
}

afterEach(cleanup)

describe('UC-PEDIT-40 · o envio do Editar', () => {
  it('sem mexer, manda exatamente as chaves que o Pest prova que não mudam nada', () => {
    const envio = editar()()
    expect(Object.keys(envio).sort()).toEqual([...chaves.sempre, ...chaves.com_estoque_e_endereco].sort())
    expect(envio.alert_quantity).toBe('1,1255')
    expect(envio.product_description).toBe('<p>Placa <b>ACM</b></p>')
  })

  it('cada caixa mexida vai no envio, e só ela', () => {
    const salvar = editar()
    fireEvent.click(screen.getByLabelText('Não para venda'))
    fireEvent.click(screen.getByLabelText('Não enviar para a loja virtual'))
    fireEvent.change(screen.getByLabelText('Tempo de preparo (minutos)'), { target: { value: '30' } })
    const envio = salvar()
    expect(envio).toMatchObject({ not_for_selling: 0, woocommerce_disable_sync: 0, preparation_time_in_minutes: '30' })
    expect(envio).not.toHaveProperty('enable_stock')
    expect(envio).not.toHaveProperty('secondary_unit_id')
    expect(envio).not.toHaveProperty('has_module_data')
  })

  it('dá para ligar o controle de estoque de quem não tem, e o botão do estoque inicial acende', () => {
    const salvar = editar({ enableStock: false }, { saldoPorLocal: {} })
    expect((screen.getByRole('button', { name: 'Salvar e adicionar estoque inicial' }) as HTMLButtonElement).disabled).toBe(true)
    fireEvent.click(screen.getByLabelText('Gerenciar estoque'))
    expect((screen.getByRole('button', { name: 'Salvar e adicionar estoque inicial' }) as HTMLButtonElement).disabled).toBe(false)
    expect(salvar().enable_stock).toBe(1)
  })

  it('desligar o estoque de quem tem saldo avisa e não manda os locais', () => {
    const salvar = editar()
    fireEvent.click(screen.getByLabelText('Gerenciar estoque'))
    expect(screen.getByText('Este produto tem saldo. Desligado, a venda deixa de baixar dele.')).toBeTruthy()
    const envio = salvar()
    expect(envio.enable_stock).toBe(0)
    expect(envio).not.toHaveProperty('product_racks_update')
  })

  it('a validade aparece para mudar, e o estoque mínimo gravado aparece na caixa', () => {
    const salvar = editar()
    expect((screen.getByLabelText('Estoque mínimo') as HTMLInputElement).value).toBe('1.1255')
    fireEvent.change(screen.getByLabelText('Expira em'), { target: { value: '3' } })
    expect(salvar().expiry_period).toBe('3')
  })

  it('o composto diz que os itens e o preço ficam no formulário antigo, com o caminho', () => {
    editar({ type: 'combo', precoSimples: null })
    expect((screen.getByRole('link', { name: 'formulário antigo' }) as HTMLAnchorElement).getAttribute('href')).toBe('?classico=1')
  })
})

describe('UC-PEDIT-44 · como o kit sai na nota', () => {
  const kit = { type: 'combo' as const, precoSimples: null, kitNaNotaDaEmpresa: 'pecas' as const }
  const escolher = (nome: string) => {
    fireEvent.keyDown(screen.getByLabelText('Kit na nota'), { key: 'Enter' })
    fireEvent.click(screen.getByRole('option', { name: nome }))
  }

  it('mostra a escolha da empresa e, sem mexer, não manda o campo', () => {
    const salvar = editar(kit)
    expect(screen.getByLabelText('Kit na nota').textContent).toContain('Como a empresa (as peças do kit)')
    expect(salvar()).not.toHaveProperty('kit_na_nota')
  })

  it('escolher manda o modo; voltar a seguir a empresa manda vazio', () => {
    const salvar = editar(kit)
    escolher('Só o kit')
    expect(salvar().kit_na_nota).toBe('kit')
    cleanup()
    const salvarDeNovo = editar({ ...kit, kitNaNota: 'pecas' })
    escolher('Como a empresa (as peças do kit)')
    expect(salvarDeNovo().kit_na_nota).toBe('')
  })

  it('produto que não é kit não tem o campo', () => {
    editar()
    expect(screen.queryByLabelText('Kit na nota')).toBeNull()
  })
})

describe('UC-PEDIT-40 · as contas do envio', () => {
  it('quantidade com três casas vai com vírgula, para o servidor não ler como milhar', () => {
    expect(quantidadeParaEnvio('1.125')).toBe('1,125')
    expect(quantidadeParaEnvio(1500)).toBe('1500')
    expect(quantidadeParaEnvio('')).toBe('')
    expect(quantidadeParaEnvio('10,00')).toBe('10,00')
  })

  it('só o que mudou: número e texto iguais não contam', () => {
    expect(soOQueMudou({ a: '5', b: '', c: 0 }, { a: 5, b: null, c: 1 }, ['a', 'b', 'c'])).toEqual({ c: 0 })
  })
})

describe('UC-PCAD-42 · o Novo tem o que o formulário antigo tem', () => {
  it('começa na unidade padrão da empresa e manda o estoque mínimo com vírgula', () => {
    const salvar = criar({ unidadePadrao: 5 })
    fireEvent.change(screen.getByLabelText('Estoque mínimo'), { target: { value: '1.125' } })
    expect(salvar()).toMatchObject({ unit_id: 5, alert_quantity: '1,125', woocommerce_disable_sync: 0 })
  })

  it('a empresa que exige imagem não salva sem ela, e a tela diz por quê', () => {
    const salvar = criar({ imagemObrigatoria: true })
    expect(salvar()).toBeNull()
    expect(screen.getByText('Escolha a imagem do produto. A empresa exige imagem no cadastro.')).toBeTruthy()
  })

  it('a cópia leva estoque, venda, validade, segunda unidade, preparo, loja e campos próprios', () => {
    const salvar = criar({
      duplicateProduct: {
        id: 9, name: 'Placa (copy)', brand_id: null, unit_id: 4, category_id: null, sub_category_id: null, tax: null, tax_type: 'exclusive', barcode_type: 'C128',
        sku: 'PLA-01', alert_quantity: null, weight: null, product_description: null, type: 'single', enable_stock: 0, not_for_selling: 1, secondary_unit_id: 5,
        preparation_time_in_minutes: 45, woocommerce_disable_sync: 1, expiry_period: 6.5, expiry_period_type: 'days', campos_personalizados: { 7: 'fosco' },
      },
    })
    expect(salvar()).toMatchObject({
      enable_stock: 0, not_for_selling: 1, secondary_unit_id: 5, preparation_time_in_minutes: 45, woocommerce_disable_sync: 1,
      expiry_period: '6.5', expiry_period_type: 'days', product_custom_field7: 'fosco',
    })
  })
})
