// @covers-us UC-PGSET-16
// Gateways de pagamento · aba Webhook do drawer.
//
// Antes: o endereço mostrava o texto literal `{businessId}`, "Copiar" não tinha onClick e
// "Rotacionar" só trocava o tipo de um campo solto, que não ia para o servidor.

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'

const { post, toast } = vi.hoisted(() => ({
  post: vi.fn(),
  toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() },
}))
vi.mock('@inertiajs/react', () => ({ router: { post, delete: vi.fn() } }))
vi.mock('sonner', () => ({ toast }))

import DrawerGateway from '../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/DrawerGateway'
import type { WebhookDoGateway } from '../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_lib/gateway-shared'

const URL_PAGARME = 'https://erp.exemplo.test/paymentgateway/webhooks/pagarme/98'
const writeText = vi.fn()

const montar = (driver: string, webhook: WebhookDoGateway | null) => render(
  <DrawerGateway
    gateway={{
      id: 7, driver, nome: 'Gateway teste', ambiente: 'sandbox', ativo: true, account_id: null,
      last_check: null, health: 'ok', latencia: null, created_at: null, warn: null, webhook,
    }}
    accounts={[]}
    onClose={vi.fn()}
    onToggle={vi.fn()}
    initialTab="webhook"
  />,
)

beforeEach(() => {
  writeText.mockResolvedValue(undefined)
  Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true })
  vi.stubGlobal('fetch', vi.fn(() => Promise.resolve({ ok: true, json: () => Promise.resolve({ events: [] }) })))
})
afterEach(() => {
  cleanup()
  vi.unstubAllGlobals()
  Reflect.deleteProperty(navigator, 'clipboard')
  vi.resetAllMocks()
})

describe('UC-PGSET-16 — aba Webhook do gateway', () => {
  it('mostra o endereço que veio do servidor, e "Copiar" copia e confirma', async () => {
    montar('pagarme', { url: URL_PAGARME, campo_segredo: 'webhook_secret', ativado_pelo_suporte: false })
    expect(screen.getByText(URL_PAGARME)).toBeTruthy()
    expect(document.body.textContent).not.toContain('{businessId}')

    fireEvent.click(screen.getByRole('button', { name: 'Copiar' }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Endereço copiado'))
    expect(writeText).toHaveBeenCalledWith(URL_PAGARME)
  })

  it('avisa quando a cópia falha', async () => {
    writeText.mockRejectedValue(new Error('negado'))
    montar('pagarme', { url: URL_PAGARME, campo_segredo: 'webhook_secret', ativado_pelo_suporte: false })
    fireEvent.click(screen.getByRole('button', { name: 'Copiar' }))
    await waitFor(() => expect(toast.error).toHaveBeenCalled())
    expect(toast.success).not.toHaveBeenCalled()
  })

  it.each([
    ['pagarme', 'webhook_secret', 'Segredo do webhook (atualizar)'],
    ['asaas', 'webhook_token', 'Token de autenticação do webhook (atualizar)'],
  ] as const)('%s: o segredo digitado vai em config_json.%s ao salvar', (driver, campo, rotulo) => {
    montar(driver, { url: URL_PAGARME, campo_segredo: campo, ativado_pelo_suporte: false })
    expect(screen.queryByRole('button', { name: 'Rotacionar' })).toBeNull()

    const entrada = screen.getByLabelText(rotulo) as HTMLInputElement
    expect(entrada.type).toBe('password')
    fireEvent.change(entrada, { target: { value: 'segredo-ficticio' } })
    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }))

    expect(post).toHaveBeenCalledTimes(1)
    const [url, dados] = post.mock.calls[0] as [string, FormData]
    expect(url).toBe('/settings/payment-gateways/7')
    expect(dados.get('_method')).toBe('PUT')
    expect(dados.get(`config_json[${campo}]`)).toBe('segredo-ficticio')
  })

  it('banco ativado pelo suporte não pede segredo nem manda colar o endereço', () => {
    montar('cora', { url: 'https://erp.exemplo.test/paymentgateway/webhooks/cora/98', campo_segredo: null, ativado_pelo_suporte: true })
    expect(document.querySelector('input[type="password"]')).toBeNull()
    expect(screen.getByText(/O suporte do oimpresso ativa este aviso/)).toBeTruthy()
    expect(screen.queryByText(/Cole este endereço/)).toBeNull()
  })

  it('banco sem aviso diz que não envia e não oferece copiar', () => {
    montar('bradesco_cnab', null)
    expect(screen.getByText(/não envia aviso de pagamento/)).toBeTruthy()
    expect(screen.queryByRole('button', { name: 'Copiar' })).toBeNull()
  })
})
