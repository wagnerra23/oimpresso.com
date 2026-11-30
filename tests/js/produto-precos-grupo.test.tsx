// Preços por grupo (Pages/Produto/SellingPrices.tsx) na forma do protótipo do Felipe
// (prototipo-ui/cowork/Felipe/produto-blade-forms.jsx, função Precos), decisão [M] 2026-11-30.
// Cobre UC-PTAB-05 (SellingPrices.casos.md): o rodapé manda o `submit_type` do botão equivalente do
// add-selling-prices.blade.php; o Salvar não manda nenhum e volta à lista.
import { render, screen, fireEvent, within } from '@testing-library/react'
import { describe, it, expect, vi } from 'vitest'

const enviado: { payload: Record<string, unknown> | null } = { payload: null }

vi.mock('@inertiajs/react', async () => {
  const React = await import('react')
  return {
    Head: () => null,
    Link: ({ href, children, ...resto }: { href: string; children: React.ReactNode }) =>
      React.createElement('a', { href, ...resto }, children),
    useForm: (inicial: Record<string, unknown>) => {
      const [data, setData] = React.useState(inicial)
      const transformar = React.useRef((d: Record<string, unknown>) => d)
      return {
        data,
        setData: (k: string, v: unknown) => setData((d) => ({ ...d, [k]: v })),
        transform: (fn: (d: Record<string, unknown>) => Record<string, unknown>) => {
          transformar.current = fn
        },
        post: () => {
          enviado.payload = transformar.current(data)
        },
        processing: false,
        errors: {},
        isDirty: JSON.stringify(data) !== JSON.stringify(inicial),
      }
    },
  }
})
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: unknown }) => children }))
vi.mock('sonner', () => ({ toast: { success: () => {}, error: () => {} } }))

import ProdutoSellingPrices from '@/Pages/Produto/SellingPrices'

const base = {
  product: { id: 7, name: 'Camiseta', sku: 'CAM-1', type: 'variable' as const, enableStock: true },
  variations: [
    { id: 71, name: 'P', subSku: 'CAM-1-P', defaultSellPrice: 50 },
    { id: 72, name: 'M', subSku: 'CAM-1-M', defaultSellPrice: 55 },
  ],
  priceGroups: [{ id: 3, name: 'ATACADO', description: 'Atacado' }],
  variationPrices: {},
  permissions: { save: true },
  contexto: { empresa: 'Gráfica Teste', papel: 'Admin' },
}

function alterarPrimeiraCelula() {
  fireEvent.change(screen.getByLabelText('Preço ATACADO para variação P'), { target: { value: '40' } })
}

function clicar(rotulo: string) {
  enviado.payload = null
  fireEvent.click(screen.getByRole('button', { name: rotulo }))
  return enviado.payload as Record<string, unknown> | null
}

describe('Preços por grupo — forma do protótipo', () => {
  it('cartão "Preços por grupo de venda" com o nome e o SKU do produto, e a ajuda em cima da tabela', () => {
    render(<ProdutoSellingPrices {...base} />)
    expect(document.querySelector('[data-contract="produto-precos"] h3')?.textContent).toContain('Preços por grupo de venda')
    expect(screen.getByText('Camiseta (CAM-1)')).toBeTruthy()
    const ajuda = screen.getByText(/sobre o preço de venda padrão/)
    const tabela = screen.getByRole('table')
    expect(ajuda.compareDocumentPosition(tabela) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
  })

  it('SKU embaixo do nome da variação, sem coluna SKU separada, e o título do preço padrão', () => {
    render(<ProdutoSellingPrices {...base} />)
    const cabecalhos = screen.getAllByRole('columnheader').map((th) => th.textContent)
    expect(cabecalhos).toEqual(['Variação', 'Preço de venda padrão (com imposto)', 'ATACADO'])
    const linha = screen.getAllByRole('row')[1]
    expect(within(linha).getByText('CAM-1-P').tagName).toBe('SMALL')
  })

  it('o nome do grupo aparece uma vez só', () => {
    render(<ProdutoSellingPrices {...base} />)
    expect(screen.getAllByText('ATACADO')).toHaveLength(1)
    expect(screen.queryByText('Atacado')).toBeNull()
  })

  it('produto simples não mostra a coluna Variação, como o protótipo', () => {
    render(
      <ProdutoSellingPrices
        {...base}
        product={{ ...base.product, type: 'single' }}
        variations={[{ id: 71, name: 'DUMMY', subSku: 'CAM-1', defaultSellPrice: 50 }]}
      />,
    )
    const cabecalhos = screen.getAllByRole('columnheader').map((th) => th.textContent)
    expect(cabecalhos).toEqual(['Preço de venda padrão (com imposto)', 'ATACADO'])
  })
})

describe('UC-PTAB-05 · Preços por grupo — rodapé de ações', () => {
  it('sem alteração, os botões de salvar ficam desligados (a matriz intacta não é enviada)', () => {
    render(<ProdutoSellingPrices {...base} />)
    for (const rotulo of ['Salvar', 'Salvar e adicionar outro', 'Salvar e adicionar estoque inicial']) {
      expect((screen.getByRole('button', { name: rotulo }) as HTMLButtonElement).disabled).toBe(true)
    }
  })

  it('Salvar envia sem submit_type: o servidor volta para a lista', () => {
    render(<ProdutoSellingPrices {...base} />)
    alterarPrimeiraCelula()
    const payload = clicar('Salvar')
    expect(payload).not.toBeNull()
    expect(payload).not.toHaveProperty('submit_type')
  })

  it('"Salvar e adicionar outro" envia submit_type=save_n_add_another, como o Blade', () => {
    render(<ProdutoSellingPrices {...base} />)
    alterarPrimeiraCelula()
    expect(clicar('Salvar e adicionar outro')).toMatchObject({ submit_type: 'save_n_add_another' })
  })

  it('"Salvar e adicionar estoque inicial" envia submit_type=submit_n_add_opening_stock', () => {
    render(<ProdutoSellingPrices {...base} />)
    alterarPrimeiraCelula()
    expect(clicar('Salvar e adicionar estoque inicial')).toMatchObject({
      submit_type: 'submit_n_add_opening_stock',
    })
  })

  it('a matriz enviada é a mesma de antes: o preço digitado vai em group_prices', () => {
    render(<ProdutoSellingPrices {...base} />)
    alterarPrimeiraCelula()
    expect(clicar('Salvar')).toMatchObject({
      product_id: 7,
      group_prices: { 3: { 71: { price: 40, price_type: 'fixed' }, 72: { price: 0, price_type: 'fixed' } } },
    })
  })

  it('produto que não controla estoque deixa "Salvar e adicionar estoque inicial" desligado', () => {
    render(<ProdutoSellingPrices {...base} product={{ ...base.product, enableStock: false }} />)
    alterarPrimeiraCelula()
    const botao = screen.getByRole('button', { name: 'Salvar e adicionar estoque inicial' }) as HTMLButtonElement
    expect(botao.disabled).toBe(true)
  })

  it('Cancelar volta para a lista de produtos', () => {
    render(<ProdutoSellingPrices {...base} />)
    expect(screen.getByRole('link', { name: 'Cancelar' }).getAttribute('href')).toBe('/products')
  })
})
