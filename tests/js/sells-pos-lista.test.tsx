// Lista do POS em React (UC-POS-09..13 · resources/js/Pages/Sells/Pos/Index.casos.md): filtros, colunas e rodapé.
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@inertiajs/react', () => ({ Head: () => null, Link: ({ children, href }: { children?: unknown; href?: string }) => <a href={href}>{children as never}</a> }))
vi.mock('@/Layouts/AppShellV2', () => ({ default: () => null }))
vi.mock('@/Pages/Sells/_components/AbasVendas', () => ({ default: () => null }))
vi.mock('@/Pages/Sells/_components/SaleSheet', () => ({ default: () => null }))
vi.mock('@/Components/ui/select', () => ({
  Select: ({ value, onValueChange, children }: { value: string; onValueChange: (v: string) => void; children?: unknown }) => (
    <select value={value} onChange={(e) => onValueChange(e.target.value)}>{children as never}</select>
  ),
  SelectTrigger: () => null, SelectValue: () => null,
  SelectContent: ({ children }: { children?: unknown }) => children,
  SelectItem: ({ value, children }: { value: string; children?: unknown }) => <option value={value}>{children as never}</option>,
}))
vi.mock('@/Components/ui/SafeSelectItem', () => ({ SafeSelectItem: ({ value, children }: { value: string; children?: unknown }) => <option value={value}>{children as never}</option> }))

import SellsPosIndex, { type SellsPosIndexProps } from '@/Pages/Sells/Pos/Index'
import { periodoPronto } from '@/Pages/Sells/_components/periodoDaLista'

const linha = {
  id: 7, transaction_date: '2026-12-24 21:40:00', invoice_no: 'BAL-7', customer_name: 'Padaria Sol', location_name: 'Matriz', payment_status: 'partial', is_overdue: true,
  payment_method_label: 'PIX', final_total: 200, total_paid: 50, shipping_status: 'packed', items_count: 2, seller_name: 'Ana', has_return: true,
  pos: { contato: '48 99999-0000', forma: 'Várias formas', devolucao_a_acertar: 12.5, tipo_servico: 'Entrega', campo_servico: null, mesa: null, garcom: null,
    nota_venda: 'Entregar pela lateral', nota_equipe: null, entrega: null, documento: null, marcas: ['Assinatura'] },
}
const props: SellsPosIndexProps = {
  permissions: { create: true, update: true, delete: false, payments: true, print: true, editPayment: false, shipping: true, return: true, export: true, list: true },
  urls: { list: '/sells-list-json', create: '/pos/create', clientes: '/sells/pos-clientes' },
  filtros: { locais: [{ id: '3', nome: 'Matriz' }], vendedores: [{ id: '5', nome: 'Ana' }], comissionados: [], garcons: [], tipos_servico: [{ id: '8', nome: 'Entrega' }], envios: [{ id: 'packed', nome: 'Embalado' }] },
  colunas: { tipo_servico: true, mesa: false, garcom: false, campo_servico: null }, remessa: { customLabels: {}, camposObrigatorios: [] }, hoje: '2026-12-25',
}
const reais = (n: number) => `R$ ${n.toFixed(2).replace('.', ',')}`
let pedidos: URL[] = []
beforeEach(() => {
  pedidos = []
  vi.stubGlobal('fetch', vi.fn(async (url: string) => {
    pedidos.push(new URL(url, 'http://x'))
    return new Response(JSON.stringify({ data: [linha], meta: { current_page: 1, last_page: 1, total: 1 },
      totals: { count: 1, sum_final_total: 200, sum_total_paid: 50, sum_due: 150, devolucao_a_acertar: 12.5,
        por_situacao: [{ chave: 'partial-overdue', qtd: 1 }], por_forma: [{ chave: 'varias', rotulo: 'Várias formas', qtd: 1 }], por_servico: [{ chave: '8', rotulo: 'Entrega', qtd: 1 }] } }))
  }))
})
afterEach(() => { cleanup(); vi.unstubAllGlobals() })

const abrir = async (extra: Partial<SellsPosIndexProps> = {}) => {
  render(<SellsPosIndex {...props} {...extra} />)
  if (extra.permissions?.list !== false) await screen.findByRole('table')
}
const escolher = async (opcao: string) => {
  const option = screen.getByRole('option', { name: opcao }) as HTMLOptionElement
  await act(async () => { fireEvent.change(option.closest('select')!, { target: { value: option.value } }) })
}
const ultimo = () => Object.fromEntries(pedidos.at(-1)!.searchParams)

describe('Lista do POS', () => {
  it('UC-POS-09 · cada filtro vai para o servidor, e o período sai do hoje da empresa', async () => {
    await abrir()
    await escolher('Últimos 7 dias')
    await escolher('Ana')
    await escolher('Entrega')
    await escolher('Vencido')
    await waitFor(() => expect(ultimo()).toMatchObject({ is_direct_sale: '0', date_from: '2026-12-19', date_to: '2026-12-25 23:59:59', created_by: '5', types_of_service_id: '8', payment_status: 'overdue' }))
    await act(async () => { fireEvent.click(screen.getByRole('button', { name: 'Limpar filtros' })) })
    await waitFor(() => expect(ultimo()).toEqual({ is_direct_sale: '0', page: '1', per_page: '25', sort: 'transaction_date', dir: 'desc' }))
  })

  it('UC-POS-10 · o rodapé mostra os totais e as contagens do servidor', async () => {
    await abrir()
    const texto = (nome: string) => screen.getByRole('group', { name: nome }).textContent
    expect(texto('Por situação')).toBe('Por situação:Parcial vencido 1')
    expect(texto('Por forma de pagamento')).toContain('Várias formas 1')
    expect(texto('Por tipo de serviço')).toContain('Entrega 1')
    expect(document.querySelector('[data-contract="rodape"]')!.textContent!.replace(/\u00a0/g, ' ')).toContain(`Total: ${reais(200)} · pago ${reais(50)} · em aberto ${reais(150)} · devolução a acertar ${reais(12.5)}`)
  })

  it('UC-POS-11 · a tabela tem as colunas da antiga e só mostra as dos módulos ligados', async () => {
    await abrir()
    const cabecalhos = within(screen.getByRole('table')).getAllByRole('columnheader').map((c) => c.textContent)
    expect(cabecalhos).toEqual(['Ação', 'Data', 'Nº da fatura', 'Cliente', 'Contato', 'Local', 'Status do pagamento', 'Forma de pagamento', 'Valor total', 'Total pago', 'Saldo devedor',
      'Devolução a acertar', 'Status de envio', 'Itens', 'Tipo de serviço', 'Adicionado por', 'Observação da venda', 'Observação da equipe', 'Detalhes de envio'])
    const linhaDaTela = within(screen.getByRole('table')).getAllByRole('row')[1].textContent!.replace(/\u00a0/g, ' ')
    for (const trecho of ['24/12/2026 21:40', 'Com devolução', 'Assinatura', '48 99999-0000', 'Parcial vencido', reais(150), 'Embalado', 'Entregar pela lateral']) expect(linhaDaTela).toContain(trecho)
  })

  it('UC-POS-13 · quem só abre o POS vê o motivo no lugar da lista, e nada é buscado', async () => {
    await abrir({ permissions: { ...props.permissions, list: false } })
    expect(screen.getByText('Seu papel abre o POS, mas não vê a lista')).toBeTruthy()
    expect(pedidos).toEqual([])
  })
})

describe('períodos prontos das listas de Vendas', () => {
  it('UC-POS-05 · conta a partir do hoje da empresa, com os dois extremos dentro', () => {
    const p = (chave: string, hoje = '2026-03-01') => { const { de, ate } = periodoPronto(chave, hoje); return [de, ate] }
    expect(p('hoje')).toEqual(['2026-03-01', '2026-03-01'])
    expect(p('ontem')).toEqual(['2026-02-28', '2026-02-28'])
    expect(p('7')).toEqual(['2026-02-23', '2026-03-01'])
    expect(p('30')).toEqual(['2026-01-31', '2026-03-01'])
    expect(p('mes')).toEqual(['2026-03-01', '2026-03-31'])
    expect(p('mes_passado')).toEqual(['2026-02-01', '2026-02-28'])
    expect(p('mes_passado', '2026-01-10')).toEqual(['2025-12-01', '2025-12-31'])
    expect(p('ano')).toEqual(['2026-01-01', '2026-12-31'])
    expect(p('')).toEqual(['', ''])
  })
})
