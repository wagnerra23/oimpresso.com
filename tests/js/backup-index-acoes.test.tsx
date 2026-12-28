/**
 * Backup/Index: o que a tela faz ao clicar, e o que ela NÃO pode afirmar.
 *
 * @covers-us UC-BKP-01 UC-BKP-03 UC-BKP-05 UC-BKP-09 UC-BKP-10
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react'

const router = vi.hoisted(() => ({ post: vi.fn(), delete: vi.fn() }))
vi.mock('@inertiajs/react', async () => {
  const { createElement, Fragment } = await import('react')
  return {
    Head: () => null,
    Link: (p: Record<string, unknown>) => createElement('a', p),
    router,
    usePage: () => ({ props: {}, url: '/backup' }),
    Deferred: ({ children }: { children: React.ReactNode }) => createElement(Fragment, null, children),
  }
})
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => children }))

import BackupIndex from '@/Pages/Backup/Index'

type P = Parameters<typeof BackupIndex>[0]
const MB = 1048576
const zip = (nome: string, horas: number, mb = 300) => ({
  file_name: nome,
  file_size: mb * MB,
  file_size_human: `${mb} MB`,
  last_modified: new Date(Date.now() - horas * 36e5).toISOString(),
  origem: 'agendado' as const,
})
const props = (zips: ReturnType<typeof zip>[] | undefined, extra: Partial<P> = {}): P => ({
  backups: zips && { data: zips, total: zips.length, current_page: 1, last_page: 1, from: 1, to: zips.length, links: [] } as P['backups'],
  destino: { disk: 'local', remoto: false, pasta: 'public/uploads/UltimatePOS' },
  retencao: { estrategia: 'KeepLatestBackups', manter: 5 },
  cron: '* * * * * php artisan schedule:run',
  agendado_ok: true,
  falhou_em: null,
  pode: { gerar: true, baixar: true, excluir: true },
  ...extra,
})
const botao = (nome: string, i = 0) => screen.getAllByRole('button', { name: nome })[i] as HTMLButtonElement
const confirma = (sim: boolean) => vi.spyOn(window, 'confirm').mockReturnValue(sim)

beforeEach(() => { router.post.mockClear(); router.delete.mockClear() })
afterEach(() => { cleanup(); vi.restoreAllMocks(); vi.useRealTimers() })

describe('Backup/Index: ações', () => {
  it('UC-BKP-03 · dois cliques seguidos em gerar fazem um pedido só, e o botão volta depois', () => {
    confirma(true)
    render(<BackupIndex {...props([zip('a.zip', 1)])} />)
    fireEvent.click(botao('Gerar backup agora'))
    fireEvent.click(botao('Gerar backup agora'))

    expect(router.post).toHaveBeenCalledTimes(1)
    expect(router.post.mock.calls[0]![0]).toBe('/backup')
    act(() => router.post.mock.calls[0]![2].onFinish())
    expect(botao('Gerar backup agora').disabled).toBe(false)
  })

  it('UC-BKP-03 · cancelar a confirmação não pede nem apaga nada', () => {
    confirma(false)
    render(<BackupIndex {...props([zip('a.zip', 1), zip('b.zip', 30)])} />)
    fireEvent.click(botao('Gerar backup agora'))
    fireEvent.click(botao('Excluir', 1))

    expect(router.post).not.toHaveBeenCalled()
    expect(router.delete).not.toHaveBeenCalled()
  })

  it('UC-BKP-05 · excluir apaga o arquivo da linha, por DELETE', () => {
    confirma(true)
    render(<BackupIndex {...props([zip('a.zip', 1), zip('b.zip', 30)])} />)
    fireEvent.click(botao('Excluir', 1))

    expect(router.delete.mock.calls.map((c) => c[0])).toEqual(['/backup/b.zip'])
  })

  it('UC-BKP-05 · com um backup só, excluir fica travado', () => {
    render(<BackupIndex {...props([zip('a.zip', 1)])} />)
    expect(botao('Excluir').disabled).toBe(true)
  })

  it('UC-BKP-10 · em demonstração tudo fica travado e a linha do cron some', () => {
    render(<BackupIndex {...props([zip('a.zip', 1), zip('b.zip', 30)], {
      cron: '', pode: { gerar: false, baixar: false, excluir: false, motivo: 'demo' },
    })} />)
    const botoes = screen.getAllByRole('button') as HTMLButtonElement[]
    expect(botoes).toHaveLength(5)
    expect(botoes.every((b) => b.disabled)).toBe(true)
    expect(screen.queryByText('Backup automático')).toBeNull()
  })

  it('UC-BKP-01 · copiar leva a linha do cron inteira, avisa e volta ao normal', () => {
    vi.useFakeTimers()
    const writeText = vi.fn()
    vi.stubGlobal('navigator', { ...navigator, clipboard: { writeText } })
    render(<BackupIndex {...props([zip('a.zip', 1)])} />)
    fireEvent.click(botao('Copiar'))

    expect(writeText).toHaveBeenCalledWith('* * * * * php artisan schedule:run')
    expect(botao('Copiado')).toBeTruthy()
    act(() => { vi.advanceTimersByTime(1600) })
    expect(botao('Copiar')).toBeTruthy()
    vi.unstubAllGlobals()
  })
})

describe('Backup/Index: o que a tela afirma', () => {
  it('UC-BKP-01 · enquanto lê o disco, não diz que falta backup', () => {
    const { container } = render(<BackupIndex {...props(undefined, { falhou_em: new Date().toISOString() })} />)
    expect(container.textContent).toContain('Lendo os backups do disco')
    expect(container.textContent).not.toMatch(/nada para restaurar|0 MB|pedido falhou/)
  })

  it('UC-BKP-01 · sem nenhum backup e com o agendamento parado, mostra os dois', () => {
    render(<BackupIndex {...props([], { agendado_ok: false })} />)
    expect(screen.getByText('Nenhum backup no disco.')).toBeTruthy()
    expect(screen.getByText('O agendado não rodou na janela recente')).toBeTruthy()
  })

  it.each([[0.2, '205 KB'], [1, '1 MB'], [1023, '1023 MB'], [1024, '1,00 GB']])('UC-BKP-01 · %s MB aparece como %s', (mb, texto) => {
    const { container } = render(<BackupIndex {...props([zip('a.zip', 1, mb)])} />)
    expect(container.textContent).toContain(`${texto} no disco`)
  })

  it.each([[0.3, 'agora'], [23, 'há 23 h'], [24, 'há 1 dia'], [48, 'há 2 dias']])('UC-BKP-01 · backup de %s h aparece como %s', (h, texto) => {
    const { container } = render(<BackupIndex {...props([zip('a.zip', h)])} />)
    expect(container.textContent).toContain(`último ${texto} ·`)
  })

  it('UC-BKP-09 · avisa que o pedido falhou só enquanto não há backup mais novo', () => {
    const falhou_em = new Date(Date.now() - 2 * 36e5).toISOString()
    const { rerender } = render(<BackupIndex {...props([zip('a.zip', 10)], { falhou_em })} />)
    expect(screen.getByText('O último backup pedido falhou')).toBeTruthy()

    rerender(<BackupIndex {...props([zip('novo.zip', 1), zip('a.zip', 10)], { falhou_em })} />)
    expect(screen.queryByText('O último backup pedido falhou')).toBeNull()
  })
})
