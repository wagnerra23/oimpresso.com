/**
 * OficinaAuto — item da OS: valor e quantidade em pt-BR chegam ao servidor idênticos.
 *
 * @covers-us UC-OED-13 UC-OED-28
 *
 * REGRA MESTRE de valor (proibicoes.md): o número enviado tem de ser o digitado, arredondado a
 * 2 casas (valor) / 3 casas (quantidade), sem float locale-ambíguo. Dois caminhos de prova:
 * (a) o payload real do formulário; (b) `parseDecimalPtBR` + conta à mão no próprio teste.
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { parseDecimalPtBR } from '@/Lib/numberPtBR'

vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }))

import ServiceOrderItemFormSheet from '@/Pages/OficinaAuto/ServiceOrders/_components/ServiceOrderItemFormSheet'

let corpo: Record<string, unknown> | null = null
const fetchSpy = vi.fn(async (_url: string, init: RequestInit) => {
  corpo = JSON.parse(String(init.body))
  return { ok: true, status: 200, json: async () => ({ id: 1, ...corpo }) }
})

afterEach(() => {
  cleanup()
  corpo = null
  fetchSpy.mockClear()
  vi.unstubAllGlobals()
})

function digitar(id: string, texto: string) {
  const el = document.getElementById(id) as HTMLInputElement
  fireEvent.focus(el)
  fireEvent.change(el, { target: { value: texto } })
  fireEvent.blur(el)
}

async function enviar() {
  fireEvent.submit(document.querySelector('form') as HTMLFormElement)
  await waitFor(() => expect(fetchSpy).toHaveBeenCalled())
}

describe('Item da OS · valor pt-BR', () => {
  it.each([
    ['850,00', 850],
    ['1.234,56', 1234.56],
    ['0,1', 0.1],
  ])('UC-OED-13 · valor digitado "%s" chega como %s', async (texto, esperado) => {
    vi.stubGlobal('fetch', fetchSpy)
    render(<ServiceOrderItemFormSheet serviceOrderId={7} item={null} open onOpenChange={vi.fn()} onSaved={vi.fn()} />)
    fireEvent.change(document.getElementById('item-descricao') as HTMLInputElement, { target: { value: 'Peça teste' } })
    digitar('item-valor-unitario', texto)
    await enviar()
    // caminho (a): payload do formulário
    expect(corpo!.valor_unitario).toBe(esperado)
    // caminho (b): o parser canônico + arredondamento a 2 casas, independente do componente
    expect(Math.round(parseDecimalPtBR(texto) * 100) / 100).toBe(esperado)
  })

  it('UC-OED-13 · editar item vindo do servidor ("850.50" / "1.000") sem mexer não infla o valor', async () => {
    vi.stubGlobal('fetch', fetchSpy)
    const item = { id: 9, tipo: 'peca', descricao: 'Lona', quantidade: '1.000', valor_unitario: '850.50', valor_total: '850.50', notes: null }
    render(<ServiceOrderItemFormSheet serviceOrderId={7} item={item as never} open onOpenChange={vi.fn()} onSaved={vi.fn()} />)
    await enviar()
    expect(corpo!.valor_unitario).toBe(850.5)
    expect(corpo!.quantidade).toBe(1)
  })

  it('UC-OED-13 · quantidade decimal "1,5" chega como 1.5', async () => {
    vi.stubGlobal('fetch', fetchSpy)
    render(<ServiceOrderItemFormSheet serviceOrderId={7} item={null} open onOpenChange={vi.fn()} onSaved={vi.fn()} />)
    fireEvent.change(document.getElementById('item-descricao') as HTMLInputElement, { target: { value: 'Peça teste' } })
    digitar('item-quantidade', '1,5')
    digitar('item-valor-unitario', '10,00')
    await enviar()
    expect(corpo!.quantidade).toBe(1.5)
    expect(corpo!.valor_unitario).toBe(10)
  })

  it('UC-OED-28 · escolher a peça do estoque preenche nome e preço e manda o produto; mão de obra não leva produto', async () => {
    const busca = { opcoes: [{ id: 41, nome: 'Pastilha dianteira', preco: 150, saldo: 10 }] }
    vi.stubGlobal('fetch', vi.fn(async (url: string, init: RequestInit) =>
      url.includes('pecas-do-estoque') ? { ok: true, status: 200, json: async () => busca } : fetchSpy(url, init)))
    render(<ServiceOrderItemFormSheet serviceOrderId={7} item={null} open onOpenChange={vi.fn()} onSaved={vi.fn()} />)
    fireEvent.click(document.getElementById('item-peca') as HTMLButtonElement)
    const opcao = await screen.findByRole('option', { name: /Pastilha dianteira/ })
    expect(opcao.textContent).toContain('10 em estoque')
    fireEvent.click(opcao)
    digitar('item-quantidade', '2')
    await enviar()
    expect(corpo).toMatchObject({ tipo: 'peca', product_id: 41, descricao: 'Pastilha dianteira', valor_unitario: 150, quantidade: 2 })

    fetchSpy.mockClear()
    fireEvent.click(screen.getByRole('button', { name: /Mão de obra/ }))
    await enviar()
    expect(corpo).toMatchObject({ tipo: 'mao_obra', product_id: null })
  })
})
