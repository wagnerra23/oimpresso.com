// UC-PCAD-35 (Create.casos.md) e UC-PEDIT-38 (Edit.casos.md): a recusa do servidor que não tem campo
// próprio na tela (imposto, local, marca) aparece no aviso do topo; a que tem, só embaixo do campo.
import { render, screen } from '@testing-library/react'
import { describe, it, expect, vi } from 'vitest'

vi.mock('@inertiajs/react', () => ({ router: { reload: vi.fn() } }))

import { ProdutoFormulario } from '@/Pages/Produto/_components/formulario/ProdutoFormulario'
import type { CamposProduto, ErrosProduto, OpcoesProduto } from '@/Pages/Produto/_components/formulario/tipos'

const opcoes: OpcoesProduto = {
  units: { 4: 'Unidade (UN)' }, categories: {}, brands: {}, taxes: {}, barcodeTypes: { C128: 'Code 128' },
  warranties: {}, productTypes: { single: 'Simples' },
}
const data = { name: 'Banner', sku: '', barcode_type: 'C128', unit_id: 4, type: 'single', tax: '' } as unknown as CamposProduto

const abrir = (errors: Record<string, string>) =>
  render(<ProdutoFormulario id="f" onSubmit={() => {}} modo="editar" data={data} definir={() => {}} errors={errors as ErrosProduto} opcoes={opcoes} />)

describe('UC-PCAD-35 · UC-PEDIT-38 · recusa do servidor visível na tela', () => {
  it('mostra no topo o erro que nenhum campo mostra', () => {
    abrir({ tax: 'O imposto escolhido não é desta empresa.', brand_id: 'A marca escolhida não é desta empresa.' })
    expect(screen.getByRole('alert').textContent).toContain('O imposto escolhido não é desta empresa.')
    expect(screen.getByRole('alert').textContent).toContain('A marca escolhida não é desta empresa.')
  })

  it('não repete no topo o erro que o campo já mostra', () => {
    abrir({ name: 'Informe o nome do produto.' })
    expect(screen.getAllByText('Informe o nome do produto.')).toHaveLength(1)
    expect(screen.queryByRole('alert')).toBeNull()
  })

  it('sem erro, não há aviso', () => {
    abrir({})
    expect(screen.queryByRole('alert')).toBeNull()
  })
})
