/**
 * Gateways — cadastrar o C6 pede o que a API do C6 exige.
 *
 * @covers-us UC-PGSET-09 UC-PGSET-19
 *
 * O formulário pedia agência, conta e código do cliente (CNAB); o driver novo autentica com
 * client_id/client_secret e certificado em toda chamada. Sem esses campos a credencial não
 * podia ser cadastrada.
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react'

const post = vi.fn()
vi.mock('@inertiajs/react', () => ({ router: { post: (...a: unknown[]) => post(...a) } }))

import SheetNovoGateway from '../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/SheetNovoGateway'

afterEach(() => { cleanup(); post.mockReset() })

function abrirC6() {
  render(<SheetNovoGateway accounts={[]} onClose={() => {}} />)
  fireEvent.click(screen.getByText('C6 Bank'))
  fireEvent.click(screen.getByText('Avançar'))
}

function campo(rotulo: string): HTMLInputElement {
  return screen.getByText(rotulo).closest('label')!.querySelector('input')!
}

describe('UC-PGSET-09 — credencial do C6', () => {
  it('pede client_id, client_secret, certificado, chave e Pix; não pede agência/conta/código', () => {
    abrirC6()

    for (const r of ['Client ID', 'Client Secret', 'Certificado .crt', 'Chave .key', 'Chave Pix aleatória (opcional)']) {
      expect(screen.getByText(r)).toBeTruthy()
    }
    expect(campo('Client Secret').type).toBe('password')
    expect(screen.queryByText('Agência')).toBeNull()
    expect(screen.queryByText('Código cliente')).toBeNull()
  })

  it('envia os campos e os arquivos do certificado ao criar', () => {
    abrirC6()
    fireEvent.change(campo('Client ID'), { target: { value: 'cid' } })
    fireEvent.change(campo('Client Secret'), { target: { value: 'sec' } })
    fireEvent.change(campo('Certificado .crt'), { target: { files: [new File(['c'], 'c6.crt')] } })
    fireEvent.change(campo('Chave .key'), { target: { files: [new File(['k'], 'c6.key')] } })
    fireEvent.click(screen.getByText('Avançar'))
    fireEvent.click(screen.getByText('Criar gateway'))

    expect(post).toHaveBeenCalledTimes(1)
    const [url, fd, opts] = post.mock.calls[0] as [string, FormData, { forceFormData: boolean }]
    expect(url).toBe('/settings/payment-gateways')
    expect(fd.get('gateway_key')).toBe('c6')
    expect(fd.get('ambiente')).toBe('sandbox')
    expect(fd.get('config_json[client_id]')).toBe('cid')
    expect(fd.get('config_json[client_secret]')).toBe('sec')
    expect((fd.get('cert_file') as File).name).toBe('c6.crt')
    expect((fd.get('key_file') as File).name).toBe('c6.key')
    expect(opts.forceFormData).toBe(true)
  })
})

describe('UC-PGSET-19 — o cadastro do C6 não trava', () => {
  it('UC-PGSET-19 site em atualização: o botão sai de "Criando…" e dá para tentar de novo', () => {
    abrirC6()
    expect(campo('Client Secret').getAttribute('autocomplete')).toBe('new-password')
    fireEvent.change(campo('Client ID'), { target: { value: 'cid' } })
    fireEvent.change(campo('Client Secret'), { target: { value: 'sec' } })
    fireEvent.change(campo('Certificado .crt'), { target: { files: [new File(['c'], 'c6.crt')] } })
    fireEvent.change(campo('Chave .key'), { target: { files: [new File(['k'], 'c6.key')] } })
    fireEvent.click(screen.getByText('Avançar'))
    fireEvent.click(screen.getByText('Criar gateway'))
    expect(screen.getByText('Criando…')).toBeTruthy()

    // A resposta 503 não chama onSuccess nem onError, só onFinish.
    const [, , opts] = post.mock.calls[0] as [string, FormData, { onFinish: () => void }]
    act(() => opts.onFinish())

    fireEvent.click(screen.getByText('Criar gateway'))
    expect(post).toHaveBeenCalledTimes(2)
  })
})
