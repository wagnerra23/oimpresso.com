/**
 * Gateways — cadastrar a Cora pede o que a Integração Direta exige.
 *
 * @covers-us UC-PGSET-10
 *
 * A Cora autentica só com client_id + certificado e chave (mTLS): não existe client secret.
 * O formulário não pode pedir secret (o dono não tem de onde tirar) e precisa mandar os dois
 * arquivos, sem os quais nenhuma chamada passa.
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'

const post = vi.fn()
vi.mock('@inertiajs/react', () => ({ router: { post: (...a: unknown[]) => post(...a) } }))

import SheetNovoGateway from '../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/SheetNovoGateway'

afterEach(() => { cleanup(); post.mockReset() })

function abrirCora() {
  render(<SheetNovoGateway accounts={[]} onClose={() => {}} />)
  fireEvent.click(screen.getByText('Cora'))
  fireEvent.click(screen.getByText('Avançar'))
}

function campo(rotulo: string): HTMLInputElement {
  return screen.getByText(rotulo).closest('label')!.querySelector('input')!
}

describe('UC-PGSET-10 — credencial da Cora', () => {
  it('pede client_id, certificado e chave; não pede client secret', () => {
    abrirCora()

    for (const r of ['Client ID', 'Certificado .pem', 'Chave .key']) {
      expect(screen.getByText(r)).toBeTruthy()
    }
    expect(screen.queryByText('Client Secret')).toBeNull()
  })

  it('envia o client_id e os dois arquivos ao criar, com gateway_key cora', () => {
    abrirCora()
    fireEvent.change(campo('Client ID'), { target: { value: 'int-cora-1' } })
    fireEvent.change(campo('Certificado .pem'), { target: { files: [new File(['c'], 'certificate.pem')] } })
    fireEvent.change(campo('Chave .key'), { target: { files: [new File(['k'], 'private-key.key')] } })
    fireEvent.click(screen.getByText('Avançar'))
    fireEvent.click(screen.getByText('Criar gateway'))

    expect(post).toHaveBeenCalledTimes(1)
    const [url, fd, opts] = post.mock.calls[0] as [string, FormData, { forceFormData: boolean }]
    expect(url).toBe('/settings/payment-gateways')
    expect(fd.get('gateway_key')).toBe('cora')
    expect(fd.get('config_json[client_id]')).toBe('int-cora-1')
    expect(fd.get('config_json[client_secret]')).toBeNull()
    expect((fd.get('cert_file') as File).name).toBe('certificate.pem')
    expect((fd.get('key_file') as File).name).toBe('private-key.key')
    expect(opts.forceFormData).toBe(true)
  })
})
