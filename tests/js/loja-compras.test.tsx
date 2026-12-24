// Telas de compra da loja: packs, consignado, divisão, qualidade, alçada e markup. O que a tela mostra e o que ela manda.
// As contas do servidor estão em tests/Feature/Domain/Loja/{PackNaCompra,ConsignadoDoFornecedor,DistribuirCompra,QualidadeNoRecebimento,AlcadaDaCompra,MarkupNaCompra}Test.php.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'

const { get, reload, post } = vi.hoisted(() => ({ get: vi.fn(), reload: vi.fn(), post: vi.fn() }))
vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { get, reload, post }, usePage: () => ({ props: {} }) }))
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }))
vi.mock('@/Components/PageHeader', () => ({ PageHeader: ({ title, actions }: { title: string; actions?: React.ReactNode }) => <header><h1>{title}</h1>{actions}</header> }))

import Packs from '@/Pages/Loja/Packs/Index'
import Consignado from '@/Pages/Loja/Consignado/Index'
import { juntar } from '@/Pages/Loja/_shared/pecasEscolhidas'
import Distribuir from '@/Pages/Loja/DistribuirCompra/Index'
import Qualidade from '@/Pages/Loja/Qualidade/Index'
import { problema, reprovaOLote } from '@/Pages/Loja/Qualidade/_components/resultado'
import Alcada from '@/Pages/Loja/AlcadaDaCompra/Index'
import PrecosPropostos from '@/Pages/Purchase/_components/PrecosPropostos'

const fetchMock = vi.fn()
const responder = (corpo: unknown) => fetchMock.mockResolvedValue({ ok: true, status: 200, json: async () => corpo })
const enviado = (i = 0) => [fetchMock.mock.calls[i]?.[0], JSON.parse((fetchMock.mock.calls[i]?.[1]?.body as string) ?? '{}')]
const digitar = (rotulo: string, valor: string) => { const c = screen.getByLabelText(rotulo); fireEvent.focus(c); fireEvent.change(c, { target: { value: valor } }); fireEvent.blur(c) }
beforeEach(() => { [get, reload, post, fetchMock].forEach((f) => f.mockReset()); vi.stubGlobal('fetch', fetchMock) })
afterEach(() => vi.unstubAllGlobals())

describe('UC-PACKS-01 · cadastrar a caixa', () => {
  it('soma as peças, ignora tamanho zerado e manda a composição', async () => {
    responder({ ok: true })
    render(<Packs packs={[]} grades={[]} />)
    fireEvent.click(screen.getByRole('button', { name: 'Novo pack' }))
    fireEvent.change(screen.getByLabelText('Nome'), { target: { value: 'Caixa 6' } })
    fireEvent.change(screen.getByLabelText('Tamanho 1'), { target: { value: 'P' } })
    fireEvent.click(screen.getByRole('button', { name: 'Mais um tamanho' }))
    fireEvent.change(screen.getByLabelText('Tamanho 2'), { target: { value: 'M' } })
    fireEvent.change(screen.getByLabelText('Peças do tamanho 2'), { target: { value: '2' } })
    fireEvent.click(screen.getByRole('button', { name: 'Mais um tamanho' }))
    fireEvent.change(screen.getByLabelText('Tamanho 3'), { target: { value: 'G' } })
    fireEvent.change(screen.getByLabelText('Peças do tamanho 3'), { target: { value: '0' } })
    expect(screen.getByRole('status').textContent).toBe('3 peças na caixa')
    fireEvent.click(screen.getByRole('button', { name: 'Gravar pack' }))
    await waitFor(() => expect(reload).toHaveBeenCalled())
    expect(enviado()).toEqual(['/loja/packs', { nome: 'Caixa 6', composicao: [{ tamanho: 'P', pecas: 1 }, { tamanho: 'M', pecas: 2 }] }])
  })
})

describe('UC-CONSIG-01 · acertar e devolver', () => {
  const linha = { id: 11, nome: 'Bolsa', custo: 40, recebeu: 10, vendeu: 3, devolveu: 0, acertado: 0, a_acertar: 3, saiu: 1, em_loja: 6 }
  const c = { id: 5, ref: '2026/0004', fornecedor: 'Bolsas Sul', loja: 'Centro', data: '2026-12-01', acertar_ate: null, recebeu: 10, vendeu: 3, em_loja: 6, a_pagar: 120, encerrado: false }
  it('propõe pagar só o vendido, avisa do que saiu sem venda e pede confirmação', async () => {
    responder({ ref: '2026/0009', valor: 120 })
    render(<Consignado consignados={[c]} aberto={{ ...c, linhas: [linha], acertos: [] }} lojas={[{ id: 1, nome: 'Centro' }]} packs={[]} podeDevolver />)
    expect(screen.getByText(/O sistema não cobra sozinho/)).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: /Fechar acerto de R\$\s120,00/ }))
    expect(fetchMock).not.toHaveBeenCalled()
    fireEvent.click(await screen.findByRole('button', { name: 'Fechar acerto' }))
    await waitFor(() => expect(reload).toHaveBeenCalled())
    expect(enviado()).toEqual(['/loja/consignados/5/acertar', { linhas: [{ id: 11, quantidade: 3 }] }])
  })
  it('marcar tudo devolve o que está na loja; sem permissão, não há coluna de devolver', async () => {
    responder({ devolvidas: 6 })
    const { unmount } = render(<Consignado consignados={[c]} aberto={{ ...c, linhas: [linha], acertos: [] }} lojas={[]} packs={[]} podeDevolver />)
    fireEvent.click(screen.getByRole('button', { name: 'Marcar tudo o que está na loja' }))
    fireEvent.click(screen.getByRole('button', { name: 'Devolver 6 peças' }))
    fireEvent.click(await screen.findByRole('button', { name: 'Devolver' }))
    await waitFor(() => expect(enviado()).toEqual(['/loja/consignados/5/devolver', { linhas: [{ id: 11, quantidade: 6 }] }]))
    unmount()
    render(<Consignado consignados={[c]} aberto={{ ...c, linhas: [linha], acertos: [] }} lojas={[]} packs={[]} podeDevolver={false} />)
    expect(screen.queryByText('Devolver')).toBeNull()
  })
  it('a mesma peça escolhida duas vezes soma', () => {
    const p = { variation_id: 1, nome: 'Bolsa', quantidade: 2, custo: 40 }
    expect(juntar([p], [{ ...p, quantidade: 3, custo: 38 }, { ...p, variation_id: 2 }])).toEqual([{ ...p, quantidade: 5, custo: 38 }, { ...p, variation_id: 2 }])
  })
})

describe('UC-DIVCOM-01 · dividir a compra', () => {
  const linhas = [{ variation_id: 1, produto: 'Polo', grade: 'M', sku: 's', chegou: 10, para_dividir: 10, lojas: { 2: { tem: 0, vem: 0, vendeu: 3 }, 3: { tem: 1, vem: 0, vendeu: 1 } }, vendas: { 2: 8, 3: 2 }, minimo: { 3: 5 } }]
  const props = { compras: [], lojas: [{ id: 1, nome: 'Centro' }, { id: 2, nome: 'Shopping' }, { id: 3, nome: 'Bairro' }], aberta: { id: 9, ref: '2026/0007', origem: { id: 1, nome: 'Centro' }, temMinimo: false, linhas } }
  it('abre com a sugestão, mostra o que fica e não deixa passar do que chegou', async () => {
    responder({ transferencias: ['T1', 'T2'] })
    render(<Distribuir {...props} />)
    const gerar = () => screen.getByRole('button', { name: 'Gerar as transferências' }) as HTMLButtonElement
    digitar('Polo M para Shopping', '9')
    expect(screen.getByRole('alert').textContent).toContain('passou do que há')
    expect(gerar().disabled).toBe(true)
    digitar('Polo M para Shopping', '6')
    fireEvent.click(gerar())
    await waitFor(() => expect(reload).toHaveBeenCalled())
    expect(enviado()).toEqual(['/loja/distribuir-compra/9', { celulas: [{ location_id: 2, variation_id: 1, quantidade: 6 }, { location_id: 3, variation_id: 1, quantidade: 2 }] }])
    expect(screen.getByRole('status').textContent).toContain('2 transferências geradas')
  })
  it('com uma loja só, explica por que não há o que dividir', () => {
    render(<Distribuir {...props} aberta={null} lojas={[{ id: 1, nome: 'Centro' }]} />)
    expect(screen.getByText('Só há uma loja')).toBeTruthy()
  })
})

describe('UC-QUALI-01 · conferir por amostra', () => {
  const linha = { id: 21, nome: 'Polo M', entrou: 20, na_loja: 20, olhar: 2, feita: null }
  const compra = { id: 4, ref: '2026/0003', fornecedor: 'Malhas', loja: 'Centro', data: '2026-12-20', pecas: 20, faltam: 1, reprovadas: 0 }
  it('acima do aceito sugere devolver o lote, a pessoa pode mudar, e o defeito tem de ter nome', () => {
    const v = { amostra: 2, defeitos: 1, motivo: '', lote: null }
    expect([reprovaOLote(v, 0), reprovaOLote(v, 1), reprovaOLote({ ...v, lote: false }, 0), reprovaOLote({ ...v, defeitos: 0, lote: true }, 0)]).toEqual([true, false, false, false])
    expect(problema(linha, v)).toContain('qual foi o defeito')
    expect(problema(linha, { ...v, amostra: 21 })).toContain('de 1 a 20')
  })
  it('grava o lote reprovado só depois de confirmar', async () => {
    responder({ devolucao_id: 77 })
    render(<Qualidade compras={[compra]} aberta={{ ...compra, linhas: [linha] }} percentual={10} />)
    expect(screen.getByRole('button', { name: 'Gravar: tudo aprovado' })).toBeTruthy()
    digitar('Com defeito de Polo M', '1')
    fireEvent.change(screen.getByLabelText('Qual defeito de Polo M'), { target: { value: 'manchada' } })
    fireEvent.click(screen.getByRole('button', { name: 'Gravar e devolver 20 peças' }))
    expect(fetchMock).not.toHaveBeenCalled()
    fireEvent.click(await screen.findByRole('button', { name: 'Gravar e devolver' }))
    await waitFor(() => expect(enviado()).toEqual(['/loja/qualidade/4', { linhas: [{ id: 21, amostra: 2, defeitos: 1, lote: true, motivo: 'manchada' }] }]))
  })
})

describe('UC-ALCOM-01 · alçada', () => {
  const limites = { ativo: true, comprador_ate: 100, gerente_ate: 500 }
  const pedido = { id: 31, ref: 'PO-1', fornecedor: 'Malhas', loja: 'Centro', valor: 150, nivel: 'gerente' as const, quem: 'Ana', quando: '2026-12-23', meu: true }
  it('aprova o que é da alçada da pessoa e trava limite invertido', async () => {
    responder({ ok: true })
    render(<Alcada limites={limites} podeDefinir aprovadores={{ gerente: ['Bia'], diretoria: [] }} pedidos={[pedido, { ...pedido, id: 32, ref: 'PO-2', nivel: 'diretoria', meu: false }]} />)
    expect(screen.getByText('Acima da sua alçada.')).toBeTruthy()
    expect(screen.getByText(/Diretoria: ninguém ainda/)).toBeTruthy()
    digitar('O gerente aprova até (R$)', '50')
    expect((screen.getByRole('button', { name: 'Gravar limites' }) as HTMLButtonElement).disabled).toBe(true)
    fireEvent.click(screen.getByRole('button', { name: 'Aprovar o pedido PO-1' }))
    await waitFor(() => expect(enviado()).toEqual(['/loja/alcada-da-compra/31', { aprovar: true }]))
  })
})

describe('UC-VLOJ-314 · sugestão de preço no detalhe da compra', () => {
  const item = { id: 1, status: 'pendente' as const, produto: 'Polo', variacao: 'M', custo_antes: 10, custo_depois: 10, preco_antes: 20, preco_proposto: 22.9, preco_atual: 20, preco_mudou: false, decided_at: null }
  it('com a chave, sugere e aceita pelas rotas da loja; sem ela, segue a fila de antes', async () => {
    responder({ aceitas: 2, ficaram: 0 })
    const { unmount } = render(<PrecosPropostos dados={{ aprovacao: null, aviso: null, itens: [item, { ...item, id: 2 }] }} podeAprovar markup={{ compra: 8, padrao: 120 }} />)
    fireEvent.click(screen.getByRole('button', { name: 'Sugerir preço de venda' }))
    await waitFor(() => expect(enviado()).toEqual(['/loja/preco-da-compra/8/sugerir', { markup: 120, termina_em_90: true }]))
    await waitFor(() => expect((screen.getByRole('button', { name: 'Aceitar os 2' }) as HTMLButtonElement).disabled).toBe(false))
    fireEvent.click(screen.getByRole('button', { name: 'Aceitar os 2' }))
    await waitFor(() => expect(enviado(1)).toEqual(['/loja/preco-da-compra/8/aceitar', { ids: null }]))
    unmount()

    const { container } = render(<PrecosPropostos dados={{ aprovacao: null, aviso: null, itens: [] }} podeAprovar />)
    expect(container.textContent).toBe('')
    render(<PrecosPropostos dados={{ aprovacao: null, aviso: null, itens: [item] }} podeAprovar />)
    expect(screen.queryByRole('button', { name: 'Sugerir preço de venda' })).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: /Aprovar/ }))
    expect(post.mock.calls[0]?.[0]).toBe('/compras/propostas-preco/1/aprovar')
  })
})
