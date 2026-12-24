// @covers-us US-PG-016
// Inter por arquivo ([W] 2026-12-24): cadastro da conta e a tela guiada "Arquivos do Inter".
//
// @covers-us UC-PGSET-17 · UC-PGCNAB-21 · UC-PGCNAB-22 · UC-PGCNAB-23 · UC-PGCNAB-24
// Casos em Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/{Index,CnabRetorno}.casos.md.
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'
import axe from 'axe-core'

const { post, reload, visit, formPost, transform } = vi.hoisted(() => ({ post: vi.fn(), reload: vi.fn(), visit: vi.fn(), formPost: vi.fn(), transform: vi.fn() }))
vi.mock('@inertiajs/react', () => ({
  router: { post, reload, visit, on: () => () => {} },
  usePage: () => ({ url: '/', props: {} }), Head: () => null, Link: () => null, Deferred: () => null,
  useForm: () => ({ transform, post: formPost, processing: false, errors: {} }),
}))

import SheetNovoGateway from '../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/SheetNovoGateway'
import ArquivosDoInter from '../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/ArquivosDoInter'
import PreviaRetornoInter from '../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/PreviaRetornoInter'
import type { Previa } from '../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/PreviaRetornoCnab'
import type { PassosInter, RemessaInter } from '../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_lib/arquivos-inter'

afterEach(() => { cleanup(); vi.clearAllMocks() })

const campo = (rotulo: string) => screen.getByText(rotulo).closest('label')!.querySelector('input')!
const preencher = (rotulo: string, value: string) => fireEvent.change(campo(rotulo), { target: { value } })

describe('UC-PGSET-17 · conta do Inter por arquivo', () => {
  it('UC-PGSET-17 · pede só a conta e a empresa, sem certificado, e cria em produção', () => {
    render(<SheetNovoGateway accounts={[]} onClose={() => {}} />)
    fireEvent.click(screen.getByText('Inter por arquivo'))
    fireEvent.click(screen.getByText('Avançar'))
    expect(screen.queryByText(/Certificado/)).toBeNull()
    expect(screen.queryByText('Client ID')).toBeNull()

    preencher('Número da conta', '123.456-7')
    preencher('Dígito da conta', '89')
    preencher('Nome da empresa', 'Empresa Ficticia')
    preencher('CNPJ', '00.000.000/0001-91') // pii-allowlist — fixture
    fireEvent.click(screen.getByText('Avançar'))
    fireEvent.click(screen.getByText('Criar gateway'))

    const [, fd] = post.mock.calls[0] as [string, FormData]
    expect(fd.get('gateway_key')).toBe('inter_cnab')
    expect(fd.get('ambiente')).toBe('production') // o banco não tem sandbox por arquivo
    expect(fd.get('config_json[conta]')).toBe('1234567')
    expect(fd.get('config_json[conta_dv]')).toBe('8')
    expect(fd.get('config_json[cedente_documento]')).toBe('00000000000191') // pii-allowlist — fixture
  })
})

const PASSOS: PassosInter = {
  conta_id: 7, passo: 'enviar',
  enviar: { boletos: 42, baixas: 0, vencidos: 0, total_centavos: 1264000 },
  confirmar: { boletos: 0, total_centavos: 0 }, pagamentos: { boletos: 0, total_centavos: 0 },
  recusados: { total: 0, total_centavos: 0, itens: [] },
  falta_retorno: false, retorno_de_hoje: false, ultimo_retorno: null, aplicando: false, reemissao_automatica: true,
}
const ZERO = { boletos: 0, baixas: 0, vencidos: 0, total_centavos: 0 }
const REMESSA: RemessaInter = { ...PASSOS.enviar, arquivos: ['0000002', '0000001'].map((n) => ({ nome: `CI400_001_${n}.REM`, gerado_em: '2027-01-04T11:12:00-03:00' })) }
const tela = (p: Partial<PassosInter> = {}, extra: Partial<Parameters<typeof ArquivosDoInter>[0]> = {}) => (
  <main>
    <ArquivosDoInter credentialId={7} hoje="2027-01-05" passos={{ ...PASSOS, ...p }} remessa={REMESSA}
      limites={{ tamanho_max_kb: 8192, extensoes: ['txt', 'ret'] }} historico={<p>histórico</p>} {...extra} />
  </main>
)
const texto = () => (document.body.textContent ?? '').replace(/\u00a0/g, ' ')
const semAxe = async () => {
  const r = await axe.run(document.body, { resultTypes: ['violations'], rules: { 'color-contrast': { enabled: false } } })
  expect(r.violations.map((v) => v.id)).toEqual([])
}

describe('UC-PGCNAB-21 · arquivo de envio do Inter', () => {
  it('UC-PGCNAB-21 · diz o que espera ir ao banco, gera uma vez e baixa o arquivo novo, sem violação axe', async () => {
    const assign = vi.fn()
    vi.stubGlobal('location', { ...window.location, assign })
    render(tela({ enviar: { ...PASSOS.enviar, baixas: 1 } }))
    expect(texto()).toMatch(/\S+ 12\.640,00/)
    expect(texto()).toContain('42 boletos para enviar e 1 cancelamento')
    fireEvent.click(screen.getByRole('button', { name: 'Gerar e baixar' }))
    expect(post).toHaveBeenCalledTimes(1)
    expect(post.mock.calls[0][0]).toBe('/settings/payment-gateways/7/remessa')

    // Sem arquivo novo (o servidor recusou), nada é baixado; com ele, sim.
    const { onSuccess } = post.mock.calls[0][2]
    onSuccess({ props: { remessa: REMESSA } })
    expect(assign).not.toHaveBeenCalled()
    onSuccess({ props: { remessa: { ...REMESSA, arquivos: [{ nome: 'CI400_001_0000003.REM', gerado_em: '2027-01-05T08:12:00-03:00' }] } } })
    expect(assign).toHaveBeenCalledWith('/settings/payment-gateways/7/remessa/CI400_001_0000003.REM')
    await semAxe()
    vi.unstubAllGlobals()
  })

  it('UC-PGCNAB-21 · sem nada na fila não há o que gerar, e os anteriores seguem à mão', () => {
    render(tela({ passo: 'em_dia', enviar: ZERO }))
    fireEvent.click(screen.getByRole('button', { name: /Enviar ao banco/ }))
    expect(screen.getByText('Nada para enviar ao banco')).toBeTruthy()
    expect(screen.queryByRole('button', { name: 'Gerar e baixar' })).toBeNull()
    expect(screen.getByRole('link', { name: 'Baixar CI400_001_0000002.REM de novo' }).getAttribute('href')).toBe('/settings/payment-gateways/7/remessa/CI400_001_0000002.REM')
    fireEvent.click(screen.getByRole('button', { name: 'Ver anteriores' }))
    expect(screen.getAllByRole('link', { name: /^Baixar CI400_001_000000\d\.REM$/ })).toHaveLength(2)
    expect(screen.getByText('histórico')).toBeTruthy()
  })
})

describe('UC-PGCNAB-22 · a tela diz o passo de hoje', () => {
  const passoDeHoje = () => document.querySelector('[aria-current="step"]')?.textContent ?? ''
  const pagamentos = { boletos: 37, total_centavos: 1115000 }

  it('UC-PGCNAB-22 · abre no passo do dia e acompanha quando ele muda', () => {
    const { rerender } = render(tela())
    expect(passoDeHoje()).toContain('Enviar ao banco')
    rerender(tela({ passo: 'confirmar', enviar: ZERO, confirmar: { boletos: 42, total_centavos: 1264000 } }))
    expect(passoDeHoje()).toContain('Trazer a confirmação')
    expect(texto()).toContain('42 boletos esperando o banco')
    expect(screen.getByText('Traga a confirmação do banco')).toBeTruthy()
  })

  it('UC-PGCNAB-22 · avisa que falta o retorno do dia e que os lembretes esperam; com ele aplicado, libera', async () => {
    const { rerender } = render(tela({ passo: 'pagamentos', enviar: ZERO, pagamentos, falta_retorno: true }))
    expect(screen.getByText('Falta o retorno de hoje')).toBeTruthy()
    expect(texto()).toContain('Os lembretes de hoje esperam por ele')
    expect(screen.getByRole('button', { name: 'Escolher arquivo' })).toBeTruthy()
    await semAxe()
    rerender(tela({ passo: 'em_dia', enviar: ZERO, pagamentos, retorno_de_hoje: true, ultimo_retorno: { em: '2027-01-05T08:21:00-03:00', qtd_paga: 5, qtd_registrada: 0 } }))
    expect(screen.queryByText('Falta o retorno de hoje')).toBeNull()
    expect(texto()).toContain('5 pagamentos baixados')
  })

  it('UC-PGCNAB-22 · o recusado diz o motivo e leva ao cadastro', async () => {
    render(tela({ passo: 'corrigir', enviar: ZERO, retorno_de_hoje: true, recusados: { total: 1, total_centavos: 32000, itens: [
      { cobranca_id: 9, contato_id: 55, cliente: 'Papelaria Modelo', valor_centavos: 32000, motivo: 'CEP não existe' },
    ] } }))
    expect(screen.getByText('Falta corrigir 1 boleto')).toBeTruthy()
    expect(texto()).toContain('CEP não existe')
    expect(screen.getByRole('link', { name: 'Corrigir o cadastro de Papelaria Modelo' }).getAttribute('href')).toBe('/contacts/55')
    await semAxe()
  })

  it('UC-PGCNAB-22 · enquanto o retorno é aplicado, a tela relê sozinha e para', () => {
    vi.useFakeTimers()
    const { rerender } = render(tela({ aplicando: true }))
    vi.advanceTimersByTime(3000)
    expect(reload).toHaveBeenCalledTimes(1)
    vi.advanceTimersByTime(60_000)
    expect(reload).toHaveBeenCalledTimes(10)
    rerender(tela({ aplicando: false }))
    vi.advanceTimersByTime(60_000)
    expect(reload).toHaveBeenCalledTimes(10)
    vi.useRealTimers()
  })
})

describe('UC-PGCNAB-23 · trazer o retorno', () => {
  it('UC-PGCNAB-23 · escolher o arquivo já envia para conferência, uma vez', () => {
    render(tela({ passo: 'pagamentos', enviar: ZERO, falta_retorno: true, pagamentos: { boletos: 1, total_centavos: 500 } }))
    const arquivo = new File(['x'], 'CI400.RET')
    fireEvent.change(screen.getByLabelText('Arquivo de retorno do Inter'), { target: { files: [arquivo] } })
    expect(formPost).toHaveBeenCalledTimes(1)
    expect(formPost.mock.calls[0][0]).toBe('/settings/payment-gateways/7/cnab-retorno')
    expect(transform.mock.calls[0][0]()).toEqual({ arquivo })
  })
})

describe('UC-PGCNAB-24 · conferir antes de aplicar', () => {
  const base = { nosso_numero: '1', status_antes: 'emitida', status_depois: 'emitida', valor_arquivo_centavos: null, valor_divergente: false, vencida: false, erro: null }
  const linhas = [
    { ...base, cobranca_id: 1, pagador: 'Padaria Exemplo', acao: 'registrada' as const, valor_cobranca_centavos: 29000, contato_id: 11 },
    { ...base, cobranca_id: 2, pagador: 'Oficina Ficticia', acao: 'paga' as const, valor_cobranca_centavos: 28000, valor_arquivo_centavos: 28000, contato_id: 12 },
    { ...base, cobranca_id: 3, pagador: 'Papelaria Modelo', acao: 'recusada' as const, valor_cobranca_centavos: 32000, erro: 'CEP não existe', contato_id: 55 },
  ]
  const previa: Previa = {
    erro_leitura: null, linhas, linhas_total: 3,
    totais: { paga: 1, cancelada: 0, registrada: 1, vencida: 0, recusada: 1, sem_mudanca: 0, sem_match: 0, erro: 0, valor_divergente: 0, valor_cobranca_centavos: 28000, valor_arquivo_centavos: 28000 },
  }
  const montar = (p: Previa) => render(<main><PreviaRetornoInter credentialId={7} upload={{ id: 31, arquivo_nome_original: 'CI400.RET' }} previa={p} /></main>)

  it('UC-PGCNAB-24 · recusado primeiro, com o caminho do cadastro; o que veio certo fica junto até pedir', async () => {
    montar(previa)
    expect(screen.getByRole('heading').textContent).toBe('1 pagamento, 1 boleto confirmado e 1 recusado')
    const primeira = document.querySelector('tbody tr')!.textContent!
    expect(primeira).toContain('Papelaria Modelo')
    expect(primeira).toContain('Recusado: CEP não existe')
    expect(screen.getByRole('link', { name: 'Corrigir cadastro' }).getAttribute('href')).toBe('/contacts/55')
    expect(texto()).not.toContain('Padaria Exemplo')
    fireEvent.click(screen.getByRole('button', { name: 'Ver todos' }))
    expect(texto()).toContain('Padaria Exemplo')
    await semAxe()
  })

  it('UC-PGCNAB-24 · só a confirmação aplica; arquivo ilegível ou que não muda nada não deixa', () => {
    montar(previa)
    expect(post).not.toHaveBeenCalled()
    fireEvent.click(screen.getByRole('button', { name: 'Confirmar e dar baixa' }))
    expect(post.mock.calls[0][0]).toBe('/settings/payment-gateways/7/cnab-retorno/31/confirmar')
    cleanup()
    montar({ ...previa, erro_leitura: 'layout desconhecido', linhas: [], linhas_total: 0 })
    expect(screen.getByRole('alert').textContent).toContain('layout desconhecido')
    expect((screen.getByRole('button', { name: 'Confirmar e dar baixa' }) as HTMLButtonElement).disabled).toBe(true)
    cleanup()
    montar({ ...previa, linhas: [], linhas_total: 0, totais: { ...previa.totais, paga: 0, registrada: 0, recusada: 0 } })
    expect(screen.getByRole('heading').textContent).toBe('Este arquivo não muda nenhum boleto')
    expect((screen.getByRole('button', { name: 'Aplicar a confirmação' }) as HTMLButtonElement).disabled).toBe(true)
  })
})

describe('UC-PGCNAB-22 · a moldura da página', () => {
  // O Inertia 3 chama `layout` duas vezes: com as props cruas e com a tela montada. As duas formas têm de abrir.
  it('UC-PGCNAB-22 · o título e o caminho são os do Inter só quando há passos', async () => {
    const { default: Pagina } = await import('../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/CnabRetorno')
    const Tela = Pagina as unknown as (p: object) => null
    const titulo = (p: unknown) => (Pagina.layout(p as never).props as { title: string }).title
    expect(titulo({ passos: PASSOS })).toContain('Arquivos do Inter')
    expect(titulo(<Tela passos={PASSOS} />)).toContain('Arquivos do Inter')
    expect(titulo({ passos: null })).toContain('Retorno CNAB')
  })
})
