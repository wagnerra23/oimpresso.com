/**
 * Gateways — cadastrar o Sicredi pede o que a API Cobrança exige.
 *
 * @covers-us UC-PGSET-11
 *
 * O Sicredi autentica com a chave da API (x-api-key) e o código de acesso do Internet Banking,
 * e identifica a conta por cooperativa, posto e código do beneficiário. Não há certificado:
 * o formulário não pode pedir arquivo, e os três códigos precisam chegar só com dígitos,
 * porque o driver recusa máscara.
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'

const post = vi.fn()
vi.mock('@inertiajs/react', () => ({ router: { post: (...a: unknown[]) => post(...a) } }))

import SheetNovoGateway from '../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/SheetNovoGateway'

afterEach(() => { cleanup(); post.mockReset() })

function abrirSicredi() {
  render(<SheetNovoGateway accounts={[]} onClose={() => {}} />)
  fireEvent.click(screen.getByText('Sicredi API'))
  fireEvent.click(screen.getByText('Avançar'))
}

function campo(rotulo: string): HTMLInputElement {
  return screen.getByText(rotulo).closest('label')!.querySelector('input')!
}

describe('UC-PGSET-11 — credencial do Sicredi', () => {
  it('pede chave da API, código de acesso e os três códigos da conta; não pede certificado', () => {
    abrirSicredi()

    for (const r of ['X-API-Key', 'Código de acesso', 'Cooperativa', 'Posto', 'Código do beneficiário']) {
      expect(screen.getByText(r)).toBeTruthy()
    }
    expect(campo('X-API-Key').type).toBe('password')
    expect(campo('Código de acesso').type).toBe('password')
    expect(screen.queryByText(/Certificado/)).toBeNull()
    expect(screen.queryByText('Chave .key')).toBeNull()
  })

  it('envia os cinco campos ao criar, com gateway_key sicredi_api, só dígitos e sem arquivo', () => {
    abrirSicredi()
    fireEvent.change(campo('X-API-Key'), { target: { value: 'chave-teste' } })
    fireEvent.change(campo('Código de acesso'), { target: { value: 'codigo-teste' } })
    fireEvent.change(campo('Cooperativa'), { target: { value: '01.00' } })
    fireEvent.change(campo('Posto'), { target: { value: '0-2' } })
    fireEvent.change(campo('Código do beneficiário'), { target: { value: '123.45' } })
    fireEvent.click(screen.getByText('Avançar'))
    fireEvent.click(screen.getByText('Criar gateway'))

    expect(post).toHaveBeenCalledTimes(1)
    const [url, fd] = post.mock.calls[0] as [string, FormData]
    expect(url).toBe('/settings/payment-gateways')
    expect(fd.get('gateway_key')).toBe('sicredi_api')
    expect(fd.get('config_json[x_api_key]')).toBe('chave-teste')
    expect(fd.get('config_json[codigo_acesso]')).toBe('codigo-teste')
    expect(fd.get('config_json[cooperativa]')).toBe('0100')
    expect(fd.get('config_json[posto]')).toBe('02')
    expect(fd.get('config_json[codigo_beneficiario]')).toBe('12345')
    expect(fd.get('cert_file')).toBeNull()
    expect(fd.get('key_file')).toBeNull()
  })
})
