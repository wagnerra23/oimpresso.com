/**
 * Gateways — o assistente de novo gateway não deixa criar credencial incompleta
 * e explica as consequências sem jargão.
 *
 * @covers-us UC-PGSET-12
 *
 * Achado no QA de tela em produção (2026-12-16): dava para avançar com tudo vazio,
 * salvar "sem vínculo" sem aviso (e aí o boleto pago não dá baixa), o card "Configurar"
 * abria o assistente sem o banco escolhido, a tela mostrava FK/tabela/comando e as
 * tarifas tinham virado "R$ [redacted…]".
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'

const post = vi.fn()
vi.mock('@inertiajs/react', () => ({ router: { post: (...a: unknown[]) => post(...a) } }))

import SheetNovoGateway from '../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/SheetNovoGateway'
import { DRIVERS } from '../../resources/js/Pages/Financeiro/Cobranca/_lib/cobranca-shared'

afterEach(() => { cleanup(); post.mockReset() })

function campo(rotulo: string): HTMLInputElement {
  return screen.getByText(rotulo).closest('label')!.querySelector('input')!
}

function avancar(): HTMLButtonElement {
  return screen.getByText('Avançar').closest('button') as HTMLButtonElement
}

const JARGAO = /FK accounts|payment_gateway_credentials|business_id|onda futura|register-webhook|Onda 4e/

describe('UC-PGSET-12 — assistente de gateway completo e sem jargão', () => {
  it('o card "Configurar" de um banco abre direto nas credenciais dele', () => {
    render(<SheetNovoGateway accounts={[]} initialDriver="cora" onClose={() => {}} />)

    expect(screen.getByText('passo 2 de 3')).toBeTruthy()
    expect(screen.getByText('Certificado .pem')).toBeTruthy()
  })

  it('não avança com a credencial vazia e diz o que falta; avança quando está completa', () => {
    render(<SheetNovoGateway accounts={[]} initialDriver="c6" onClose={() => {}} />)

    expect(avancar().disabled).toBe(true)
    expect(screen.getByText('Falta: Client ID, Client Secret, certificado, chave')).toBeTruthy()

    fireEvent.change(campo('Client ID'), { target: { value: 'cid' } })
    fireEvent.change(campo('Client Secret'), { target: { value: 'sec' } })
    fireEvent.change(campo('Certificado .crt'), { target: { files: [new File(['c'], 'c6.crt')] } })
    expect(screen.getByText('Falta: chave')).toBeTruthy()

    fireEvent.change(campo('Chave .key'), { target: { files: [new File(['k'], 'c6.key')] } })
    expect(avancar().disabled).toBe(false)
    expect(screen.queryByText(/^Falta:/)).toBeNull()
  })

  it('cobra o tamanho dos códigos do Sicredi', () => {
    render(<SheetNovoGateway accounts={[]} initialDriver="sicredi_api" onClose={() => {}} />)
    fireEvent.change(campo('X-API-Key'), { target: { value: 'k' } })
    fireEvent.change(campo('Código de acesso'), { target: { value: 'c' } })
    fireEvent.change(campo('Cooperativa'), { target: { value: '010' } })
    fireEvent.change(campo('Posto'), { target: { value: '02' } })
    fireEvent.change(campo('Código do beneficiário'), { target: { value: '12345' } })

    expect(avancar().disabled).toBe(true)
    expect(screen.getByText('Falta: cooperativa (4 dígitos)')).toBeTruthy()

    fireEvent.change(campo('Cooperativa'), { target: { value: '0100' } })
    expect(avancar().disabled).toBe(false)
  })

  it('sem conta vinculada avisa que o boleto pago não dá baixa, e aponta onde cadastrar a conta', () => {
    render(<SheetNovoGateway accounts={[]} initialDriver="asaas" onClose={() => {}} />)
    fireEvent.change(campo('API Key'), { target: { value: 'k' } })
    fireEvent.click(screen.getByText('Avançar'))

    expect(screen.getByText(/o boleto pago não dá baixa no título nem aparece na conciliação/)).toBeTruthy()
    expect(screen.getByRole('link', { name: 'Contas bancárias' }).getAttribute('href')).toBe('/account/account')
    expect(screen.getByText('Conta bancária que recebe')).toBeTruthy()
  })

  it('com contas cadastradas pede para escolher a conta onde o banco deposita', () => {
    render(<SheetNovoGateway accounts={[{ id: 7, name: 'Conta teste' } as never]} initialDriver="asaas" onClose={() => {}} />)
    fireEvent.change(campo('API Key'), { target: { value: 'k' } })
    fireEvent.click(screen.getByText('Avançar'))

    expect(screen.getByText(/Escolha acima a conta onde o Asaas deposita o dinheiro/)).toBeTruthy()
  })

  it('nenhum passo mostra jargão técnico', () => {
    for (const driver of ['c6', 'cora', 'sicredi_api'] as const) {
      const { unmount } = render(<SheetNovoGateway accounts={[]} initialDriver={driver} onClose={() => {}} />)
      expect(document.body.textContent).not.toMatch(JARGAO)
      unmount()
    }
    render(<SheetNovoGateway accounts={[]} initialDriver="asaas" onClose={() => {}} />)
    fireEvent.change(campo('API Key'), { target: { value: 'k' } })
    fireEvent.click(screen.getByText('Avançar'))
    expect(document.body.textContent).not.toMatch(JARGAO)
  })

  it('o aviso de pagamento do C6, da Cora e do Sicredi não manda colar URL no banco', () => {
    render(<SheetNovoGateway accounts={[]} initialDriver="cora" onClose={() => {}} />)
    fireEvent.change(campo('Client ID'), { target: { value: 'cid' } })
    fireEvent.change(campo('Certificado .pem'), { target: { files: [new File(['c'], 'c.pem')] } })
    fireEvent.change(campo('Chave .key'), { target: { files: [new File(['k'], 'k.key')] } })
    fireEvent.click(screen.getByText('Avançar'))

    expect(screen.getByText(/aviso automático de pagamento do Cora é ativado pelo suporte/)).toBeTruthy()
    expect(document.body.textContent).not.toMatch(/cole no painel do Cora/)
  })

  it('nenhuma tarifa aparece apagada, e o Sicredi API não divide o selo com o Sicredi CNAB', () => {
    expect(JSON.stringify(DRIVERS)).not.toMatch(/redacted/)

    render(<SheetNovoGateway accounts={[]} onClose={() => {}} />)
    expect(document.body.textContent).not.toMatch(/redacted/)

    const siglas = Object.values(DRIVERS).map(d => d.sigla)
    expect(new Set(siglas).size).toBe(siglas.length)
  })
})
