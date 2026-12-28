// Coleção e grade cor × tamanho no Novo produto: UC-VLOJ-160 (campos de coleção), UC-VLOJ-170 (gerar os pares "M/Preto")
// e UC-VLOJ-171 (repetir a foto na cor). O que o servidor grava está em ColecaoDaPecaTest e GradeCruzadaTest.
import { fireEvent, render, screen, within } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import {
  camposDaGrade, corDoValor, cruzarGrade, erroDaGrade, erroDoCruzamento, gradeInicial, linhasDaMesmaCor, listaDeNomes, repetirFotoNaCor,
} from '@/Pages/Produto/_components/formulario/grade'
import { mudarCompra, precoInicial } from '@/Pages/Produto/_components/formulario/precos'

const enviado: { payload: Record<string, unknown> | null } = { payload: null }
vi.mock('@inertiajs/react', async () => {
  const React = await import('react')
  return {
    Head: () => null,
    Link: ({ href, children, ...resto }: { href: string; children: React.ReactNode }) => React.createElement('a', { href, ...resto }, children),
    useForm: (inicial: Record<string, unknown>) => {
      const [data, setData] = React.useState(inicial)
      const transformar = React.useRef((d: Record<string, unknown>) => d)
      return {
        data,
        setData: (k: string, v: unknown) => setData((d) => ({ ...d, [k]: v })),
        transform: (fn: (d: Record<string, unknown>) => Record<string, unknown>) => { transformar.current = fn },
        post: () => { enviado.payload = transformar.current(data) },
        processing: false,
        errors: {},
      }
    },
  }
})
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: unknown }) => children }))
import ProdutoCreate from '@/Pages/Produto/Create'

const CRUZADA = { modelo: 'Tamanho e cor', grades: [{ id: 'adulto_basico', nome: 'Adulto básico', tamanhos: ['PP', 'P', 'M', 'G', 'GG'] }], cores: ['Azul', 'Preto'] }
const abrir = (mais: Record<string, unknown> = {}) =>
  render(
    <ProdutoCreate
      {...({
        categories: {}, brands: {}, units: { 4: 'Unidade' }, taxes: {}, taxAttributes: {}, barcodeTypes: { C128: 'Code 128' }, subCategories: {}, businessLocations: { 1: 'Matriz' },
        rackDetails: null, productTypes: { single: 'Simples', variable: 'Variável' }, warranties: {}, barcodeDefault: 'C128', defaultProfitPercent: 25, sellingPriceGroupCount: 0,
        commonSettings: {}, enableExpiry: false, enableLot: false, enableRacks: false, modelosVariacao: [],
        duplicateProduct: { id: 1, name: 'Camiseta', brand_id: null, unit_id: 4, category_id: null, sub_category_id: null, tax: null, tax_type: 'exclusive', barcode_type: 'C128', sku: '', alert_quantity: null, weight: null, product_description: null, type: 'variable' },
        ...mais,
      } as never)}
    />,
  )
const salvar = (c: HTMLElement) => {
  enviado.payload = null
  fireEvent.submit(c.querySelector('form#produto-create-form') as HTMLFormElement)
  return enviado.payload as Record<string, unknown> | null
}
const escrever = (rotulo: string, texto: string) => {
  const campo = screen.getByLabelText(rotulo)
  fireEvent.change(campo, { target: { value: texto } })
  fireEvent.keyDown(campo, { key: 'Enter' })
}
const nomes = (p: Record<string, unknown> | null) => (p?.product_variation as { variations: { value: string }[] }[])[0].variations.map((v) => v.value)

describe('UC-VLOJ-170 · grade.ts: o cruzamento', () => {
  const g = { ...gradeInicial(25), valores: [{ nome: '', preco: mudarCompra(precoInicial(100), 40) }] }

  it('gera todos os pares com o preço da primeira linha, sem repetir o que já existe', () => {
    const uma = cruzarGrade(g, ['Preto', 'Azul'], ['P', 'M'], 25, 9, 'Tamanho e cor')
    expect(uma.valores.map((v) => v.nome)).toEqual(['P/Preto', 'M/Preto', 'P/Azul', 'M/Azul'])
    expect(uma.valores.every((v) => v.preco.compra === 40 && v.preco.venda === 80)).toBe(true)
    expect([uma.modeloId, uma.modeloPeloNome]).toEqual([9, undefined])

    const mexida = { ...uma, valores: uma.valores.map((v, i) => (i === 1 ? { ...v, subSku: 'FORN-1', preco: mudarCompra(v.preco, 50) } : v)) }
    const duas = cruzarGrade(mexida, ['preto', 'Verde'], ['M', 'G'], 25, 9, 'Tamanho e cor')
    expect(duas.valores.map((v) => v.nome)).toEqual(['P/Preto', 'M/Preto', 'P/Azul', 'M/Azul', 'G/preto', 'M/Verde', 'G/Verde'])
    expect(duas.valores[1]).toMatchObject({ subSku: 'FORN-1', preco: { compra: 50 } })
  })

  it('sem o modelo na empresa manda o nome dele, e escolher outro modelo desfaz isso', () => {
    const semModelo = cruzarGrade(g, ['Preto'], ['P'], 25, null, 'Tamanho e cor')
    expect(erroDaGrade(semModelo)).toBeNull()
    expect(camposDaGrade(semModelo, undefined, 0).product_variation[0]).toMatchObject({ variation_template_id: '', name: 'Tamanho e cor' })
    expect(camposDaGrade({ ...semModelo, modeloId: 3 }, undefined, 0).product_variation[0]).not.toHaveProperty('name')
  })

  it('recusa barra no nome, lista vazia e mais de 100 variações', () => {
    expect(erroDoCruzamento([], ['P'], g)).toContain('cor')
    expect(erroDoCruzamento(['Preto'], [], g)).toContain('tamanho')
    expect(erroDoCruzamento(['Preto/Branco'], ['P'], g)).toContain('Preto/Branco')
    const dez = Array.from({ length: 10 }, (_, i) => `x${i}`)
    expect(erroDoCruzamento(dez, dez, g)).toBeNull()
    expect(erroDoCruzamento([...dez, 'mais'], dez, g)).toContain('110')
    expect(listaDeNomes(' Preto, azul,, PRETO ;Verde', ['Rosa'])).toEqual(['Rosa', 'Preto', 'azul', 'Verde'])
  })
})

describe('UC-VLOJ-170 · na tela do Novo produto', () => {
  it('três cores e a grade pronta viram 15 linhas e vão ao servidor, sem modelo cadastrado', () => {
    const { container } = abrir({ gradeCruzada: CRUZADA })
    escrever('Cores', 'Preto, Azul')
    escrever('Cores', 'Verde')
    fireEvent.click(screen.getByRole('button', { name: 'Adulto básico' }))
    fireEvent.click(screen.getByRole('button', { name: 'Tirar GG' }))
    fireEvent.click(screen.getByRole('button', { name: 'Gerar 12 variações' }))
    expect(within(screen.getByRole('table', { name: 'Valores da variação' })).getAllByLabelText(/^Valor \d+$/)).toHaveLength(12)
    const envio = salvar(container)
    expect(nomes(envio)).toHaveLength(12)
    expect(nomes(envio).slice(0, 5)).toEqual(['PP/Preto', 'P/Preto', 'M/Preto', 'G/Preto', 'PP/Azul'])
  })

  it('desligada, o cadastro é o de antes: sem gerador, sem coleção e sem campo novo no envio', () => {
    const { container, unmount } = abrir({ modelosVariacao: [{ id: 3, nome: 'Cor', valores: [{ id: 7, nome: 'Azul' }] }] })
    expect(screen.queryByRole('group', { name: 'Gerar a grade de cor e tamanho' })).toBeNull()
    expect(container.querySelector('#colecao')).toBeNull()
    unmount()
    const simples = abrir({ duplicateProduct: null })
    const envio = salvar(simples.container)
    expect(envio).not.toHaveProperty('colecao')
    expect(envio).not.toHaveProperty('estacao')
  })
})

describe('UC-VLOJ-160 · coleção no cadastro', () => {
  it('sugere as já usadas e manda o que a pessoa escreveu', () => {
    const { container } = abrir({ duplicateProduct: null, colecaoDaPeca: { colecao: '', estacao: 'verao', colecoes: ['Verão 27'], estacoes: [{ valor: 'verao', nome: 'Verão' }] } })
    expect([...container.querySelectorAll('#colecoes_usadas option')].map((o) => o.getAttribute('value'))).toEqual(['Verão 27'])
    fireEvent.change(container.querySelector('#colecao') as HTMLInputElement, { target: { value: 'Inverno 28' } })
    expect(salvar(container)).toMatchObject({ colecao: 'Inverno 28', estacao: 'verao' })
  })
})

describe('UC-VLOJ-171 · repetir a foto na cor', () => {
  const foto = (nome: string, bytes = 10) => {
    const f = new File(['x'], nome, { type: 'image/png' })
    Object.defineProperty(f, 'size', { value: bytes })
    return f
  }
  const grade = cruzarGrade(gradeInicial(25), ['Preto', 'Azul'], ['P', 'M', 'G'], 25, 9, '')

  it('leva a foto só para os tamanhos da mesma cor', () => {
    const f = foto('preta.png')
    const nova = repetirFotoNaCor({ ...grade, valores: grade.valores.map((v, i) => (i === 1 ? { ...v, imagens: [f] } : v)) }, 1)
    expect(nova?.valores.map((v) => (v.imagens ?? []).map((x) => x.name).join())).toEqual(['preta.png', 'preta.png', 'preta.png', '', '', ''])
    expect(linhasDaMesmaCor(grade, 0)).toEqual([1, 2])
    expect([corDoValor('M/Preto'), corDoValor('M'), corDoValor('a/b/c')]).toEqual(['preto', '', ''])
  })

  it('recusa quando o envio passaria de 20 MB', () => {
    const pesada = { ...grade, valores: grade.valores.map((v, i) => (i === 0 ? { ...v, imagens: [foto('a.png', 5e6), foto('b.png', 5e6)] } : v)) }
    expect(repetirFotoNaCor(pesada, 0)).toBeNull()
  })

  it('na tela, o botão aparece com a foto escolhida e o envio leva uma por tamanho', () => {
    const { container } = abrir({ gradeCruzada: CRUZADA })
    escrever('Cores', 'Preto, Azul')
    escrever('Tamanhos', 'P, M')
    fireEvent.click(screen.getByRole('button', { name: 'Gerar 4 variações' }))
    expect(screen.queryByText('Repetir na cor')).toBeNull()
    fireEvent.change(screen.getByLabelText('Fotos do valor 1'), { target: { files: [foto('p.png')] } })
    fireEvent.click(screen.getByText('Repetir na cor'))
    const envio = salvar(container)
    expect(Object.keys(envio ?? {}).filter((k) => k.startsWith('variation_images'))).toEqual(['variation_images_0_0', 'variation_images_0_1'])
  })
})
