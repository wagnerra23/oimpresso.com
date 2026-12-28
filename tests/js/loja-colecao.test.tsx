// Coleção nas lojas (/loja/colecao) e o filtro de coleção da remarcação: o que a tela mostra e o que ela envia.
// Casos UC-VLOJ-161, 163, 165, 166 e 168. A conta do servidor está em DesempenhoDaColecaoTest e RemanejamentoTest.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'

const { get, reload } = vi.hoisted(() => ({ get: vi.fn(), reload: vi.fn() }))
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
  Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
  usePage: () => ({ props: {}, url: '/loja/colecao' }),
  router: { get, reload, on: () => () => undefined },
}))
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }))

import LojaColecao from '@/Pages/Loja/Colecao/Index'
import RemarcacaoIndex from '@/Pages/Vestuario/Remarcacao/Index'

const fetchMock = vi.fn()
beforeEach(() => {
  get.mockReset()
  reload.mockReset()
  fetchMock.mockReset()
  vi.stubGlobal('fetch', fetchMock)
})
afterEach(() => vi.unstubAllGlobals())

const filtros = { colecao: '', loja: null, destino: null, dias: 45, giro: 40, periodo: 30 }
const base = {
  abas: ['desempenho', 'remanejar', 'recolher'] as ('desempenho' | 'remanejar' | 'recolher')[], filtros, colecoes: ['Verão 27'],
  lojas: [{ id: 1, nome: 'Centro' }, { id: 2, nome: 'Shopping' }], remarcarUrl: null, agora: '2026-12-24 15:00',
}
const resumo = { recebido: 30, vendido: 4, saldo: 26, giro: 13.3, receita: 71, custo: 40 as number | null, margem: 43.7 as number | null, dias: 60 }
const saia = { ...resumo, produto: 9, nome: 'Saia', colecao: 'Verão 27', com_saldo: 'P/Azul 5, M/Azul 5' }
const desempenho = {
  total: resumo,
  colecoes: [{ ...resumo, colecao: 'Verão 27', lojas: [{ ...resumo, loja: 1, nome: 'Centro' }] }],
  grade: { tamanho_cor: [{ ...resumo, rotulo: 'P / Azul' }], tamanho: [{ ...resumo, rotulo: 'P' }], cor: [{ ...resumo, rotulo: 'Azul' }] },
  mais_vendidos: [], encalhados: [saia, { ...saia, produto: 12, nome: 'Vestido' }], encalhados_total: 2,
}
const linha = { variation_id: 5, product_id: 3, produto: 'Moletom', grade: 'M/Preto', sku: 'MOL-1', unit_id: 8, custo: 10.5, quantidade: 3, saldo_origem: 8, vendeu_origem: 2, vendeu_destino: 3 }
const transferencia = {
  origem: { id: 1, nome: 'Centro' }, destino: { id: 2, nome: 'Shopping' }, pecas: 4,
  linhas: [linha, { ...linha, variation_id: 6, grade: 'P/Preto', custo: 10, quantidade: 1 }],
}

describe('UC-VLOJ-163 · a tela mostra os números como o servidor mandou', () => {
  it('mostra custo e margem só quando vieram, e abre por tamanho ou cor', () => {
    const { unmount } = render(<LojaColecao {...base} aba="desempenho" dados={desempenho} />)
    const loja = screen.getByRole('table', { name: 'Desempenho por coleção e loja' })
    expect(within(loja).getAllByRole('columnheader').map((c) => c.textContent)).toContain('Margem')
    expect(within(loja).getByRole('row', { name: /Total/ }).textContent).toBe('Total3042613,3%R$ 71,00R$ 40,0043,7%60')
    fireEvent.click(screen.getByText('Só cor'))
    expect(within(screen.getByRole('table', { name: 'Desempenho por tamanho e cor' })).getByText('Azul')).toBeTruthy()
    unmount()

    const semCusto = { ...resumo, custo: null, margem: null }
    render(<LojaColecao {...base} aba="desempenho" dados={{ ...desempenho, total: semCusto, colecoes: [{ ...semCusto, colecao: 'Verão 27', lojas: [] }] }} />)
    expect(screen.queryAllByText('Margem')).toHaveLength(0)
    expect(screen.queryAllByText('Custo')).toHaveLength(0)
  })

  it('clicar na coleção abre só ela, guardando os outros filtros', () => {
    render(<LojaColecao {...base} aba="desempenho" dados={desempenho} />)
    fireEvent.click(screen.getByRole('button', { name: 'Verão 27' }))
    expect(get.mock.calls[0][0]).toBe('/loja/colecao')
    expect(get.mock.calls[0][1]).toEqual({ aba: 'desempenho', colecao: 'Verão 27', dias: 45, giro: 40, periodo: 30 })
  })
})

describe('UC-VLOJ-165 · da peça encalhada para a remarcação já filtrada', () => {
  it('o atalho leva as marcadas; sem marcar, todas; sem permissão, não existe', () => {
    const { unmount } = render(<LojaColecao {...base} remarcarUrl="/vestuario/remarcacao" aba="desempenho" dados={desempenho} />)
    const destino = () => new URL((screen.getByRole('link', { name: /Remarcar/ }) as HTMLAnchorElement).href)
    expect([destino().pathname, destino().searchParams.get('colecao'), destino().searchParams.get('produtos')]).toEqual(['/vestuario/remarcacao', 'Verão 27', '9,12'])
    fireEvent.click(screen.getByRole('checkbox', { name: 'Marcar Saia' }))
    expect(destino().searchParams.get('produtos')).toBe('9')
    unmount()
    render(<LojaColecao {...base} aba="desempenho" dados={desempenho} />)
    expect(screen.queryByRole('link', { name: /Remarcar/ })).toBeNull()
  })

  it('UC-VLOJ-161 · a remarcação abre com a coleção e as peças, e manda os dois na prévia; tirar o filtro tira', async () => {
    fetchMock.mockImplementation(async () => ({ ok: true, status: 200, json: async () => ({ linhas: [], ignoradas: 0, assinatura: 'a', grupos: { fixos: 0, percentuais: 0 } }) }))
    const colecao = { colecoes: ['Verão 27'], estacoes: [{ valor: 'verao', nome: 'Verão' }], escolhida: 'Verão 27', produtos: [{ id: 9, name: 'Saia' }] }
    render(<RemarcacaoIndex categorias={[]} marcas={[]} lotes={[]} colecao={colecao} />)
    fireEvent.click(screen.getByRole('button', { name: 'Ver prévia' }))
    await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(1))
    const filtro = (n: number) => JSON.parse(fetchMock.mock.calls[n][1].body as string).filtro
    expect(filtro(0)).toMatchObject({ colecao: 'Verão 27', estacao: null, produtos: [9] })
    await waitFor(() => expect((screen.getByRole('button', { name: 'Ver prévia' }) as HTMLButtonElement).disabled).toBe(false))
    fireEvent.click(screen.getByRole('button', { name: 'Tirar este filtro' }))
    fireEvent.click(screen.getByRole('button', { name: 'Ver prévia' }))
    await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(2))
    expect(filtro(1).produtos).toEqual([])
  })

  it('UC-VLOJ-161 · sem a chave, a remarcação é a de antes: nem o campo nem o envio mudam', async () => {
    fetchMock.mockImplementation(async () => ({ ok: true, status: 200, json: async () => ({ linhas: [], ignoradas: 0, assinatura: 'a', grupos: { fixos: 0, percentuais: 0 } }) }))
    render(<RemarcacaoIndex categorias={[]} marcas={[]} lotes={[]} />)
    expect(screen.getByText('Coleção (nome contém)')).toBeTruthy()
    expect(screen.queryByLabelText('Estação')).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: 'Ver prévia' }))
    await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(1))
    expect(Object.keys(JSON.parse(fetchMock.mock.calls[0][1].body as string).filtro)).toEqual(['category_id', 'sub_category_id', 'brand_id', 'nome'])
  })
})

describe('UC-VLOJ-166 · gerar a transferência pendente pela rota de sempre', () => {
  it('manda o corpo que o servidor lê, sem a peça desmarcada, e recarrega a sugestão', async () => {
    fetchMock.mockImplementation(async () => ({ ok: true, status: 200, json: async () => ({ success: 1, ref_no: 'ST-7' }) }))
    render(<LojaColecao {...base} aba="remanejar" dados={{ transferencias: [transferencia] }} />)
    expect(screen.getByText('Centro → Shopping · 4 peças')).toBeTruthy()
    fireEvent.click(screen.getByRole('checkbox', { name: 'Incluir Moletom P/Preto' }))
    fireEvent.click(screen.getByRole('button', { name: /Gerar transferência/ }))
    await waitFor(() => expect(screen.getByRole('status').textContent).toContain('ST-7'))
    expect(fetchMock.mock.calls[0][0]).toBe('/stock-transfers')
    // 3 × 10,50 = 31,50: quantidade e custo com vírgula (num_uf), total como número (entra cru no banco).
    expect(JSON.parse(fetchMock.mock.calls[0][1].body as string)).toEqual({
      transaction_date: '2026-12-24 15:00', ref_no: '', status: 'pending', location_id: 1, transfer_location_id: 2,
      additional_notes: 'Remanejamento sugerido pelas vendas de 30 dias', shipping_charges: '0', final_total: 31.5,
      products: [{ product_id: 3, variation_id: 5, enable_stock: 1, quantity: '3', unit_price: '10,5', product_unit_id: 8, base_unit_multiplier: '1' }],
    })
    expect(reload).toHaveBeenCalledWith({ only: ['dados'] })
  })

  it('recusa do servidor aparece na tela e nada é recarregado', async () => {
    fetchMock.mockImplementation(async () => ({ ok: false, status: 403, json: async () => ({ message: 'Você não tem permissão para gravar nesta loja.' }) }))
    render(<LojaColecao {...base} aba="remanejar" dados={{ transferencias: [transferencia] }} />)
    fireEvent.click(screen.getByRole('button', { name: /Gerar transferência/ }))
    await waitFor(() => expect(screen.getByRole('alert').textContent).toContain('não tem permissão'))
    expect(reload).not.toHaveBeenCalled()
  })

  it('UC-VLOJ-168 · recolher pede a coleção e o destino antes de sugerir', () => {
    render(<LojaColecao {...base} aba="recolher" dados={{ transferencias: [] }} />)
    expect(screen.getByText('Escolha a coleção e a loja de destino.')).toBeTruthy()
  })
})
