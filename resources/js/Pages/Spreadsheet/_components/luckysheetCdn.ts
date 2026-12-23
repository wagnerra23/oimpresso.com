/**
 * Carregador do Luckysheet para `Spreadsheet/Editor` — versão exata e SRI em todos os arquivos.
 *
 * Fica fora da Page para o teste `tests/js/spreadsheet-luckysheet-sri.test.ts` exercitar o que vai
 * para o `<head>`. Trocar a biblioteca ou trazê-la para o bundle precisa de ADR (auditoria
 * Spreadsheet 2026-12-22, decisão 5).
 */

type Lucky = {
  create: (opts: Record<string, unknown>) => void
  destroy: () => void
  getAllSheets: () => unknown[]
}
type LuckyExcelApi = {
  transformExcelToLucky: (f: File, cb: (json: { sheets?: unknown[]; info?: { name?: string } }) => void) => void
}
export type Janela = { luckysheet?: Lucky; LuckyExcel?: LuckyExcelApi }

// Versão exata + SRI em todos os arquivos (auditoria 2026-12-22, lote 4). As versões são as que o
// CDN servia antes do pin, sem mudar o que carrega: o CSS e o `plugin.js` sem versão resolviam para
// 2.1.13, o `luckysheet.umd` já era 2.1.12 e o `luckyexcel` resolvia para 1.0.1. Para trocar de
// versão, recalcule o hash: `curl -s <url> | openssl dgst -sha384 -binary | openssl base64 -A`.
export type Recurso = { url: string; sri: string }
const CDN = 'https://cdn.jsdelivr.net/npm'
export const CSS: Recurso[] = [
  { url: `${CDN}/luckysheet@2.1.13/dist/plugins/css/pluginsCss.css`, sri: 'sha384-eMwCi+OlPxMQXKj01kz7DYeJB7EF/OLduAJ44k3bxW8f4AUpu5VwH3AJLV0qzCh3' },
  { url: `${CDN}/luckysheet@2.1.13/dist/plugins/plugins.css`, sri: 'sha384-TWyeTR0YJTfpe+kKQcknsiYabxa14qQeVQ8JTOpkMRyiuSeeUcN/JezwKvjUtB3E' },
  { url: `${CDN}/luckysheet@2.1.13/dist/css/luckysheet.css`, sri: 'sha384-CkP5uvzaNo1z4Fcl1K2fWwV+pX0yZyUrznxZ4FUdaWAaYCOmDy9yIAsiDYg7zZML' },
  { url: `${CDN}/luckysheet@2.1.13/dist/assets/iconfont/iconfont.css`, sri: 'sha384-7nRTBDZdGCH/cgMjINY6ESaTDqz4ABqctLcJpq/pd3nGxbtu+cGcoP77gIiLwo5b' },
]
export const JS: Recurso[] = [
  { url: `${CDN}/luckysheet@2.1.13/dist/plugins/js/plugin.js`, sri: 'sha384-wi7gwaesOYaQ70oYzcNqVuls5Q33xZGAMwmbdDChrI3DWPz/glj9vt5Apgd5sulm' },
  { url: `${CDN}/luckysheet@2.1.12/dist/luckysheet.umd.min.js`, sri: 'sha384-wiIMuLqbxwWKpddQedvNnuEcxQizJ2DTG/mTjT6GkAFgsFJBQ/vAnG3mmM2PazB3' },
  { url: `${CDN}/luckyexcel@1.0.1/dist/luckyexcel.umd.js`, sri: 'sha384-rJiMYdr6k3xKWMc9U/cQ+pC8RBZ8Rrnk5V6eCrKRp6ka4eX2CpAnIzN2cuoRuRC4' },
]

export function carregarCss({ url: href, sri }: Recurso) {
  if (document.querySelector(`link[href="${href}"]`)) return
  const l = document.createElement('link')
  l.rel = 'stylesheet'
  l.setAttribute('integrity', sri)
  l.setAttribute('crossorigin', 'anonymous')
  l.href = href
  document.head.appendChild(l)
}

export function carregarJs({ url: src, sri }: Recurso): Promise<void> {
  const ja = document.querySelector<HTMLScriptElement>(`script[src="${src}"]`)
  if (ja?.dataset.pronto === '1') return Promise.resolve()
  return new Promise((resolve, reject) => {
    const s = ja ?? document.createElement('script')
    s.addEventListener('load', () => { s.dataset.pronto = '1'; resolve() })
    s.addEventListener('error', () => reject(new Error(`não carregou: ${src}`)))
    if (!ja) {
      s.setAttribute('integrity', sri)
      s.setAttribute('crossorigin', 'anonymous')
      s.src = src
      document.head.appendChild(s)
    }
  })
}

/** Carrega o Luckysheet uma vez por página, na ordem da Blade (plugin → luckysheet → luckyexcel). */
export async function carregarEditor(): Promise<Janela> {
  CSS.forEach(carregarCss)
  for (const r of JS) await carregarJs(r)
  return window as unknown as Janela
}
