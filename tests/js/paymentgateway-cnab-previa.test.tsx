// UC-PGCNAB-12 — a prévia do retorno CNAB mostra o antes→depois e só aplica quando a pessoa confirma.
// Caso em Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/CnabRetorno.casos.md.
// O cálculo é do servidor (UC-PGCNAB-11); aqui se mede o que a tela mostra e o que o botão envia.

import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'
import axe from 'axe-core'

const { post, visit } = vi.hoisted(() => ({ post: vi.fn(), visit: vi.fn() }))
vi.mock('@inertiajs/react', () => ({ router: { post, visit } }))

import PreviaRetornoCnab, { type Previa } from '../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/PreviaRetornoCnab'

const linha = {
  nosso_numero: '000000000011', cobranca_id: 5, pagador: 'Pagador Ficticio', acao: 'paga' as const,
  status_antes: 'emitida', status_depois: 'paga', valor_cobranca_centavos: 4321, valor_arquivo_centavos: 10000,
  valor_divergente: true, vencida: false, erro: null,
}
const previa = (extra: Partial<Previa> = {}): Previa => ({
  erro_leitura: null,
  totais: {
    paga: 1, cancelada: 0, registrada: 0, vencida: 0, sem_mudanca: 0, sem_match: 1, erro: 0,
    valor_divergente: 1, valor_cobranca_centavos: 4321, valor_arquivo_centavos: 10000,
  },
  linhas: [linha, { ...linha, nosso_numero: '99', cobranca_id: null, pagador: null, acao: 'sem_match', status_antes: null, status_depois: null, valor_cobranca_centavos: null, valor_arquivo_centavos: null, valor_divergente: false }],
  linhas_total: 2,
  ...extra,
})
const montar = (p: Previa) =>
  render(<main><PreviaRetornoCnab credentialId={7} upload={{ id: 31, arquivo_nome_original: 'banco.ret' }} previa={p} /></main>)
const botao = () => screen.getByRole('button', { name: 'Confirmar e aplicar' }) as HTMLButtonElement
const texto = () => (document.body.textContent ?? '').replace(/\u00a0/g, ' ')

afterEach(() => { cleanup(); vi.clearAllMocks() })

describe('UC-PGCNAB-12 · prévia do retorno CNAB', () => {
  it('UC-PGCNAB-12 · mostra antes→depois, os dois valores e a divergência, sem violação axe', async () => {
    montar(previa())
    expect(texto()).toContain('Emitida → Paga')
    expect(texto()).toContain('43,21')
    expect(texto()).toContain('100,00')
    expect(texto()).toContain('diferente do cobrado')
    expect(texto()).toContain('Cobrança não encontrada nesta empresa')
    const r = await axe.run(document.body, { resultTypes: ['violations'], rules: { 'color-contrast': { enabled: false } } })
    expect(r.violations.map(v => v.id)).toEqual([])
  })

  it('UC-PGCNAB-12 · só o botão de confirmar envia, para a rota do upload', () => {
    montar(previa())
    expect(post).not.toHaveBeenCalled()
    fireEvent.click(botao())
    expect(post).toHaveBeenCalledTimes(1)
    expect(post.mock.calls[0][0]).toBe('/settings/payment-gateways/7/cnab-retorno/31/confirmar')
  })

  it('UC-PGCNAB-12 · arquivo ilegível ou que não muda nada deixa o botão desligado', () => {
    montar(previa({ erro_leitura: 'layout desconhecido', linhas: [], linhas_total: 0 }))
    expect(screen.getByRole('alert').textContent).toContain('layout desconhecido')
    expect(botao().disabled).toBe(true)
    cleanup()
    montar(previa({ totais: { ...previa().totais, paga: 0 } }))
    expect(botao().disabled).toBe(true)
  })
})
