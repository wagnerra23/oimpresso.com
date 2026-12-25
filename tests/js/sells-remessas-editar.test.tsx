// Remessas em React (UC-REM-09, 10, 11, 13 e 15 · resources/js/Pages/Sells/Shipments/Index.casos.md).
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const { avisar } = vi.hoisted(() => ({ avisar: { success: vi.fn(), error: vi.fn() } }))
vi.mock('sonner', () => ({ toast: avisar }))
// O Link vira <a> de verdade: item de menu com asChild precisa do elemento para receber o foco.
vi.mock('@inertiajs/react', () => ({ Head: () => null, Link: ({ children, ...x }: React.ComponentProps<'a'>) => <a {...x}>{children}</a> }))
vi.mock('@/Layouts/AppShellV2', () => ({ default: () => null }))
vi.mock('@/Pages/Sells/_components/AbasVendas', () => ({ default: () => null }))
vi.mock('@/Components/ui/select', () => ({
  Select: ({ value, onValueChange, children }: { value: string; onValueChange: (v: string) => void; children?: unknown }) => (
    <select value={value} onChange={(e) => onValueChange(e.target.value)}>{children as never}</select>
  ),
  SelectTrigger: () => null, SelectValue: () => null,
  SelectContent: ({ children }: { children?: unknown }) => children,
  SelectItem: ({ value, children }: { value: string; children?: unknown }) => <option value={value}>{children as never}</option>,
}))
vi.mock('@/Components/ui/SafeSelectItem', () => ({ SafeSelectItem: ({ value, children }: { value: string; children?: unknown }) => <option value={value}>{children as never}</option> }))

import ShipmentsIndex, { type ShipmentsPageProps } from '@/Pages/Sells/Shipments/Index'
import EditarRemessaSheet from '@/Pages/Sells/Shipments/_components/EditarRemessaSheet'

const urls = { datatable: '/sells', edit: '/sells/edit-shipping/', update: '/sells/update-shipping/', clientes: '/shipments/clientes', anexar: '/attach-medias-to-model', excluirAnexo: '/delete-media/' }
const status = { ordered: 'Pedido', shipped: 'Enviado' }
const gravada = {
  shipping_status: 'ordered', delivery_person: 55, delivered_to: 'Portaria', shipping_details: 'Van', shipping_address: 'Rua A, 1', shipping_custom_field_1: 'BR123',
  shipping_statuses: status, users: { '': 'Nenhum', 4: 'Bia' }, pode_excluir_documento: false,
  documentos: [{ id: 1, nome: 'canhoto.jpg', url: '/uploads/media/canhoto.jpg', imagem: true, por: 'Ana' }],
  historico: [{ id: 9, quando: '2026-12-24 21:40', quem: 'Ana', de: 'Pedido', para: 'Enviado', nota: 'Saiu na van' }],
}
let pedidos: Array<{ url: string; metodo: string; corpo: unknown }> = []
let anexos = gravada.documentos
let daLinha: Record<string, string> = {}
beforeEach(() => {
  pedidos = []
  anexos = gravada.documentos
  daLinha = {}
  Object.values(avisar).forEach((f) => f.mockClear())
  vi.stubGlobal('fetch', vi.fn(async (url: string, o?: RequestInit) => {
    pedidos.push({ url: String(url), metodo: o?.method ?? 'GET', corpo: o?.body })
    const resposta = String(url).startsWith('/sells/edit-shipping') ? { ...gravada, documentos: anexos }
      : String(url).startsWith('/sells?') ? { recordsFiltered: 1, data: [{ DT_RowId: 31, data_hora: '2026-12-24 21:40:00', invoice_no_text: 'BAL-7', conatct_name: 'Padaria Sol', waiter: ' Rui  Lima ',
        payment_status: '<a data-orig-value="partial-overdue"><span>x</span></a>', shipping_status: '<span>Pedido</span>', documento: null, ...daLinha }] }
      : { success: 1 }
    return new Response(JSON.stringify(resposta))
  }))
})
afterEach(() => { cleanup(); vi.unstubAllGlobals() })

const abrirGaveta = async () => {
  render(<EditarRemessaSheet remessa={{ id: 31, fatura: 'BAL-7', cliente: 'Padaria Sol' }} urls={urls} customLabels={{ shipping_custom_field_1: 'Rastreio' }} camposObrigatorios={['shipping_custom_field_1']} onClose={vi.fn()} onSalvo={vi.fn()} />)
  await screen.findByLabelText('Endereço de entrega')
}

describe('Remessas · gaveta de edição', () => {
  it('UC-REM-09 · mudar só a situação manda só a situação', async () => {
    await abrirGaveta()
    expect((screen.getByRole('button', { name: 'Salvar remessa' }) as HTMLButtonElement).disabled).toBe(true)
    expect(screen.getByRole('option', { name: 'Entregador atual, fora da lista' })).toBeTruthy()
    fireEvent.change(screen.getByRole('option', { name: 'Enviado' }).closest('select')!, { target: { value: 'shipped' } })
    await act(async () => { fireEvent.click(screen.getByRole('button', { name: 'Salvar remessa' })) })
    const put = pedidos.find((p) => p.metodo === 'PUT')!
    expect(put.url).toBe('/sells/update-shipping/31')
    expect(JSON.parse(String(put.corpo))).toEqual({ shipping_status: 'shipped' })
  })

  it('UC-REM-09 · o campo próprio obrigatório da empresa é obrigatório aqui também', async () => {
    await abrirGaveta()
    expect((screen.getByLabelText('Rastreio *') as HTMLInputElement).required).toBe(true)
  })

  it('UC-REM-11 · mostra anexo e histórico, e anexar confere se o arquivo entrou', async () => {
    await abrirGaveta()
    expect(within(screen.getByRole('region', { name: 'Anexos da remessa' })).getByText('canhoto.jpg')).toBeTruthy()
    expect(screen.queryByRole('button', { name: /Excluir o anexo/ })).toBeNull()
    expect(screen.getByRole('region', { name: 'Histórico da remessa' }).textContent).toContain('24/12/2026 21:40 · AnaDe Pedido para Enviado. Saiu na van')

    const entrada = document.querySelector('input[type=file]')!
    await act(async () => { fireEvent.change(entrada, { target: { files: [new File(['x'], 'nota.pdf')] } }) })
    const envio = pedidos.find((p) => p.url === '/attach-medias-to-model')!.corpo as FormData
    expect([envio.get('model_id'), envio.get('model_type'), envio.get('model_media_type')]).toEqual(['31', 'App\\Transaction', 'shipping_document'])
    // O servidor disse "sucesso", mas o arquivo não apareceu na remessa: a pessoa precisa saber.
    await waitFor(() => expect(avisar.error).toHaveBeenCalledWith('Um dos arquivos não foi aceito. Envie foto, PDF ou documento.'))
  })
})

it('UC-REM-10 e UC-REM-13 · a linha tem o id da venda, a hora gravada, o parcial vencido e o atendente', async () => {
  const props: ShipmentsPageProps = {
    shippingStatuses: status, customLabels: {}, camposObrigatorios: [], colunaGarcom: true, hoje: '2026-12-25',
    filters: { businessLocations: {}, salesRepresentative: {}, deliveryPersons: {}, serviceStaffs: { 6: 'Rui Lima' } }, permissions: { print: true, view_sell: true }, urls,
  }
  render(<ShipmentsIndex {...props} />)
  const celulas = within(await screen.findByRole('table')).getAllByRole('cell').map((c) => c.textContent)
  expect(celulas).toContain('24/12/2026 21:40')
  expect(celulas).toContain('Parcial vencido')
  expect(celulas).toContain('Rui Lima')
  await act(async () => { fireEvent.change(screen.getByRole('option', { name: 'Rui Lima' }).closest('select')!, { target: { value: '6' } }) })
  await waitFor(() => expect(new URL(pedidos.at(-1)!.url, 'http://x').searchParams.get('service_staffs')).toBe('6'))
  fireEvent.keyDown(within(screen.getByRole('table')).getByRole('button', { name: 'Ações da remessa BAL-7' }), { key: 'Enter' })
  const editar = await screen.findByRole('menuitem', { name: 'Editar remessa e anexos' })
  await act(async () => { fireEvent.click(editar) })
  await waitFor(() => expect(pedidos.at(-1)!.url).toBe('/sells/edit-shipping/31'))
})

it('UC-REM-15 · nome com & ou apóstrofo aparece como foi escrito, e a situação com & é reconhecida', async () => {
  // O servidor escapa toda coluna de texto: é assim que o JSON chega.
  daLinha = {
    conatct_name: 'D&#039;Ávila &amp; Filhos', business_location: 'Loja &quot;Centro&quot;', delivery_person: 'João D&#039;Arc',
    shipping_details: 'Caixa &lt;frágil&gt; &amp; pesada', shipping_status: '<span>Corte &amp; Envio</span>',
  }
  render(<ShipmentsIndex shippingStatuses={{ ...status, corte: 'Corte & Envio' }} customLabels={{}} camposObrigatorios={[]} colunaGarcom hoje="2026-12-25" urls={urls}
    filters={{ businessLocations: {}, salesRepresentative: {}, deliveryPersons: {}, serviceStaffs: {} }} permissions={{ print: true, view_sell: true }} />)
  const lido = (await screen.findByRole('table')).textContent
  for (const certo of ["D'Ávila & Filhos", 'Loja "Centro"', "João D'Arc", 'Caixa <frágil> & pesada', 'Corte & Envio']) expect(lido).toContain(certo)
  expect(lido).not.toMatch(/&(amp|quot|lt|gt|#\d+);/)
})
