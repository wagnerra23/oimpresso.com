// Entrada pelo XML da nota: o que a tela confere e o que ela manda. UC-ENTXML-01 a 03 e UC-VLOJ-318 (pack).
// A conta do servidor está em tests/Feature/Domain/Loja/EntradaXmlTest.php.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'

const { get } = vi.hoisted(() => ({ get: vi.fn() }))
vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { get } }))
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }))
vi.mock('@/Components/PageHeader', () => ({ PageHeader: ({ title, actions }: { title: string; actions?: React.ReactNode }) => <header><h1>{title}</h1>{actions}</header> }))

import EntradaXml from '@/Pages/Loja/EntradaXml/Index'
import { corpo, estadoInicial, falta, nomesDaGrade } from '@/Pages/Loja/EntradaXml/_components/conferencia'
import { precoPeloMarkup } from '@/Pages/Loja/_shared/markup'
import { abrirPack, custoPorPeca } from '@/Pages/Purchase/_components/packs'

const fetchMock = vi.fn()
beforeEach(() => { get.mockReset(); fetchMock.mockReset(); vi.stubGlobal('fetch', fetchMock); vi.stubGlobal('scrollTo', vi.fn()) })
afterEach(() => vi.unstubAllGlobals())

const cinto = { item_id: 1, codigo: 'CT-9', ean: '789', descricao: 'CINTO COURO', ncm: '1', unidade: 'UN', quantidade: 4, valor: 100, sugestao: { motivo: 'ean' as const, product_id: 3, produto: 'Cinto', variation_id: 30, grade: '' } }
const vestido = { item_id: 2, codigo: 'VF-1', ean: null, descricao: 'VESTIDO MIDI', ncm: '1', unidade: 'UN', quantidade: 12, valor: 600, sugestao: null }
const conferencia = {
  id: 7, numero: '501', emissao: '2026-12-10', valor: 700, fornecedor: { nome: 'Confecções Modelo', cnpj: '1', cadastrado: null },
  conta: { produtos: 700, desconto: 0, frete: 0, outras: 0, parcelas: [], erro: null }, linhas: [cinto, vestido],
}
const base = {
  notas: [], conferencia, lojas: [{ id: 5, nome: 'Centro' }], categorias: [], grades: [], packs: [], markup: 0, usaParcelas: false, pode: { criarPeca: true, criarFornecedor: true },
}

describe('UC-ENTXML-01 · a linha só fica pronta quando a soma bate com a nota', () => {
  it('diz quanto falta ou passa, e a peça casada pelo código já vem pronta', () => {
    expect(falta(cinto, estadoInicial(cinto))).toBeNull()
    const aberta = (quantidades: Record<string, number>) => ({ ...estadoInicial(vestido), quantidades, nova: { nome: 'Vestido', categoria: 'sem', preco: 0, tamanhos: 'P, M', cores: 'Preto' } })
    expect(falta(vestido, estadoInicial(vestido))).toContain('Escolha a peça')
    expect(falta(vestido, aberta({ 'P/Preto': 5, 'M/Preto': 6 }))).toBe('Faltam 1 de 12 peças.')
    expect(falta(vestido, aberta({ 'P/Preto': 7, 'M/Preto': 6 }))).toBe('Passou 1 das 12 peças da nota.')
    expect(falta(vestido, aberta({ 'P/Preto': 5, 'M/Preto': 7, 'G/Preto': 9 }))).toBeNull() // G saiu da grade: não conta
  })

  it('monta a grade por tamanho e cor, só tamanho, só cor ou peça única', () => {
    expect(nomesDaGrade({ tamanhos: 'P, M; p', cores: 'Preto,Vinho' })).toEqual([['p/Preto', 'p/Vinho'], ['M/Preto', 'M/Vinho']])
    expect(nomesDaGrade({ tamanhos: '36,38', cores: '' })).toEqual([['36'], ['38']])
    expect(nomesDaGrade({ tamanhos: '', cores: 'Preto' })).toEqual([['Preto']])
    expect(nomesDaGrade({ tamanhos: '', cores: '' })).toEqual([['']])
  })

  it('caixa de 6: duas caixas pedem 12 peças, e o corpo leva a conversão', () => {
    const meia = { ...cinto, item_id: 9, unidade: 'CX', quantidade: 2, valor: 60 }
    const e = { ...estadoInicial(meia), porUnidade: 6 }
    expect(corpo([meia], { 9: e }, { location_id: 5, chegou: true, parcelas: false }).linhas).toEqual([{ item_id: 9, por_unidade: 6, pecas: [{ variation_id: 30, quantidade: 12 }] }])
  })
})

describe('UC-ENTXML-02 · conferir e gerar a compra', () => {
  it('não deixa gerar com linha pendente; cadastra a peça nova na grade e manda tudo de uma vez', async () => {
    fetchMock.mockResolvedValue({ ok: true, status: 200, json: async () => ({ compra_id: 88, ref: '2026/0009' }) })
    render(<EntradaXml {...base} />)
    const gerar = () => screen.getByRole('button', { name: 'Gerar compra' }) as HTMLButtonElement
    expect(gerar().disabled).toBe(true)
    expect(screen.getByText('Falta conferir 1 linha.')).toBeTruthy()

    fireEvent.click(screen.getByRole('button', { name: 'Cadastrar peça nova' }))
    fireEvent.change(screen.getByLabelText('Tamanhos, separados por vírgula'), { target: { value: 'P, M' } })
    fireEvent.change(screen.getByLabelText('Quantidade tamanho P'), { target: { value: '5' } })
    fireEvent.change(screen.getByLabelText('Quantidade tamanho M'), { target: { value: '7' } })
    await waitFor(() => expect(gerar().disabled).toBe(false))
    fireEvent.click(gerar())
    await waitFor(() => expect(get).toHaveBeenCalled())
    expect(fetchMock.mock.calls[0]?.[0]).toBe('/loja/entrada-xml/7/compra')
    expect(JSON.parse(fetchMock.mock.calls[0]?.[1].body as string)).toEqual({
      location_id: 5, chegou: true, parcelas: false,
      linhas: [
        { item_id: 1, por_unidade: 1, pecas: [{ variation_id: 30, quantidade: 4 }] },
        { item_id: 2, por_unidade: 1, nova: { nome: 'VESTIDO MIDI', category_id: null, preco: 0, grade: [{ nome: 'P', quantidade: 5 }, { nome: 'M', quantidade: 7 }] } },
      ],
    })
    expect(screen.getByText('Nota 501 lançada na compra 2026/0009.')).toBeTruthy()
  })
})

describe('UC-ENTXML-03 · nota que não pode entrar', () => {
  it('mostra o motivo e trava o botão; sem permissão, não oferece peça nova', () => {
    render(<EntradaXml {...base} pode={{ criarPeca: false, criarFornecedor: false }} conferencia={{ ...conferencia, conta: { ...conferencia.conta, erro: 'As partes desta nota não somam o total dela.' } }} />)
    expect(screen.getByRole('alert').textContent).toContain('não somam')
    expect((screen.getByRole('button', { name: 'Gerar compra' }) as HTMLButtonElement).disabled).toBe(true)
    expect(screen.queryByRole('button', { name: 'Cadastrar peça nova' })).toBeNull()
  })
})

describe('UC-ENTXML-04 · número que já está em outra compra', () => {
  it('avisa, não grava, e só manda de novo com a confirmação da pessoa', async () => {
    fetchMock.mockResolvedValueOnce({ ok: false, status: 422, json: async () => ({ errors: { repetida: ['A nota 501 já está na compra C-1.'] } }) })
      .mockResolvedValueOnce({ ok: true, status: 200, json: async () => ({ compra_id: 88, ref: '2026/0009' }) })
    render(<EntradaXml {...base} conferencia={{ ...conferencia, linhas: [cinto] }} />)
    fireEvent.click(screen.getByRole('button', { name: 'Gerar compra' }))
    expect((await screen.findByRole('alert')).textContent).toContain('A nota 501 já está na compra C-1. Nada foi gravado.')
    expect(get).not.toHaveBeenCalled()
    fireEvent.click(screen.getByRole('button', { name: 'É outra nota: lançar mesmo assim' }))
    await waitFor(() => expect(get).toHaveBeenCalled())
    const [antes, depois] = fetchMock.mock.calls.map((c) => JSON.parse(c[1].body as string))
    expect(antes.confirmar_repetida).toBeUndefined()
    expect(depois).toEqual({ ...antes, confirmar_repetida: true })
  })
})

describe('UC-VLOJ-310 · preço sugerido termina em ,90', () => {
  it('a mesma conta do servidor', () => {
    expect([[50, 120], [54.5, 120], [49.95, 100], [10, 0], [0, 120]].map(([c, m]) => precoPeloMarkup(c!, m!))).toEqual([110.9, 119.9, 99.9, 10.9, 0])
    expect(precoPeloMarkup(50, 120, false)).toBe(110)
  })
})

describe('UC-VLOJ-318 · o pack abre em peças na grade', () => {
  const rows = ['P', 'M', 'G', 'GG'].map((t) => ({ id: t, label: t }))
  const cols = [{ id: 'Preto', label: 'Preto' }, { id: 'Vinho', label: 'Vinho' }]
  const mapa = Object.fromEntries(rows.flatMap((r, i) => cols.map((c, j) => [`${r.id}__${c.id}`, i * 2 + j + 1])))
  const caixa = { id: 1, nome: 'Caixa 6', pecas: 6, composicao: [{ tamanho: 'p', pecas: 1 }, { tamanho: 'M', pecas: 2 }, { tamanho: 'G', pecas: 2 }, { tamanho: 'GG', pecas: 1 }] }

  it('2 caixas pretas e depois 1 vinho somam 18 peças; tamanho que a peça não tem recusa a caixa inteira', () => {
    const pretas = abrirPack(caixa, 2, 'Preto', rows, cols, mapa, [])
    if (!pretas.ok) throw new Error(pretas.erro)
    expect(pretas.sugestao.cells.map((c) => [c.rowId, c.qty])).toEqual([['P', 2], ['M', 4], ['G', 4], ['GG', 2]])
    const mais = abrirPack(caixa, 1, 'Vinho', rows, cols, mapa, pretas.sugestao.cells)
    if (!mais.ok) throw new Error(mais.erro)
    expect(mais.sugestao.cells.reduce((s, c) => s + c.qty, 0)).toBe(18)
    const semGG = abrirPack(caixa, 1, 'Preto', rows.slice(0, 3), cols, Object.fromEntries(Object.entries(mapa).filter(([k]) => !k.startsWith('GG'))), [])
    expect(semGG).toEqual({ ok: false, erro: 'Esta peça não tem o tamanho GG do pack. Cadastre antes ou preencha à mão.' })
    expect(custoPorPeca(240, caixa)).toBe(40)
  })
})
