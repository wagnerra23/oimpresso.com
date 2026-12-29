/**
 * Planilhas — o editor carrega o Luckysheet do CDN com versão exata e SRI em todos os arquivos.
 *
 * Auditoria Spreadsheet 2026-12-22, lote 4 (PR 4.2). Antes, `plugin.js` vinha de `luckysheet@latest`
 * e o CSS e o `luckyexcel` não tinham versão: o CDN podia trocar o código que roda dentro da tela
 * sem nenhum commit nosso. Com `integrity`, o navegador recusa um arquivo diferente do que foi
 * conferido, e a tela mostra o erro "O editor de planilhas não carregou".
 *
 * @covers-us US-SHEET-008
 */
import { afterEach, describe, expect, it } from 'vitest'
import { CSS, JS, carregarCss, carregarJs } from '@/Pages/Spreadsheet/_components/luckysheetCdn'

const VERSAO_EXATA = /\/npm\/[a-z]+@\d+\.\d+\.\d+\/dist\//
const SHA384 = /^sha384-[A-Za-z0-9+/]{64}$/

afterEach(() => {
  document.head.innerHTML = ''
})

describe('lista de arquivos do Luckysheet', () => {
  it.each([...CSS, ...JS].map((r) => [r.url, r]))('%s tem versão exata e hash sha384', (_url, r) => {
    expect(r.url).toMatch(VERSAO_EXATA)
    expect(r.url).not.toContain('@latest')
    expect(r.sri).toMatch(SHA384)
  })

  it('não repete hash (cada arquivo tem o seu)', () => {
    const hashes = [...CSS, ...JS].map((r) => r.sri)
    expect(new Set(hashes).size).toBe(hashes.length)
  })
})

describe('o que vai para o <head>', () => {
  it('o CSS entra com integrity e crossorigin anonymous', () => {
    carregarCss(CSS[0])
    const l = document.head.querySelector<HTMLLinkElement>('link[rel="stylesheet"]')
    expect(l?.href).toBe(CSS[0].url)
    expect(l?.getAttribute('integrity')).toBe(CSS[0].sri)
    expect(l?.getAttribute('crossorigin')).toBe('anonymous')
  })

  it('o CSS não entra duas vezes', () => {
    carregarCss(CSS[0])
    carregarCss(CSS[0])
    expect(document.head.querySelectorAll('link').length).toBe(1)
  })

  it('o script entra com integrity e crossorigin anonymous e resolve no load', async () => {
    const p = carregarJs(JS[0])
    const s = document.head.querySelector<HTMLScriptElement>('script')
    expect(s?.src).toBe(JS[0].url)
    expect(s?.getAttribute('integrity')).toBe(JS[0].sri)
    expect(s?.getAttribute('crossorigin')).toBe('anonymous')
    s?.dispatchEvent(new Event('load'))
    await expect(p).resolves.toBeUndefined()
  })

  it('script recusado (hash diferente ou rede) rejeita, e a tela mostra o erro', async () => {
    const p = carregarJs(JS[1])
    document.head.querySelector('script')?.dispatchEvent(new Event('error'))
    await expect(p).rejects.toThrow('não carregou')
  })
})
