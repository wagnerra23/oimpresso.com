/**
 * DiagnosticoFibro · a conta inteira no componente regulado (US-DFIB-009 · ADR 0458 D2/D3/D9).
 *
 * @covers-us US-DFIB-009 UC-DFC-17 UC-DFC-18
 *
 * Render em jsdom do componente com a saída do núcleo para um caso de referência congelado
 * (`casos-referencia-acr2016.php`, "FPS-41 mandíbulas, tórax e abdome não abrem região"): áreas 1, 2,
 * 3, 5, 6, 15, 16, 18 e 19; SSS 3+3+3+1+1+1; 3 meses → WPI 9, SSS 12, regiões SE/SD/axial, limiar
 * atendido, dor generalizada não, critérios não. Prova o que o médico LÊ; o caminho servidor → núcleo
 * → prop é do Pest (UC-DFC-05). O E2E com o app inteiro fica para o smoke da tela.
 */
import { describe, expect, it, vi } from 'vitest'
import { render, screen, within } from '@testing-library/react'

vi.mock('@inertiajs/react', () => ({ router: { post: vi.fn() } }))

import ConfirmacaoItens, { type ContaInteira } from '../../Modules/DiagnosticoFibro/Resources/js/Regulado/ConfirmacaoItens'

const COM_DOR = [1, 2, 3, 5, 6, 15, 16, 18, 19]
const entrada: Record<string, number> = {}
for (let n = 1; n <= 19; n++) entrada[String(n)] = COM_DOR.includes(n) ? 1 : 0
Object.assign(entrada, { 20: 3, 21: 3, 22: 3, 23: 1, 24: 1, 25: 1, 26: 1 })

const conta: ContaInteira = {
  versao: '0.1.0', wpi: 9, sss: 12, regioes_com_dor: 3, regioes: ['superior_esquerda', 'superior_direita', 'axial'],
  criterio_wpi_sss: true, dor_generalizada: false, sintomas_3_meses: true, criterios_acr2016_atendidos: false, entrada,
}
const FRASE = 'Apoio à verificação dos critérios do ACR 2016; a decisão é do médico.'

const montar = (c: ContaInteira | null) => render(
  <ConfirmacaoItens avaliacaoId={1} itensPaciente={entrada} diferenciais={[]} conta={c} versao="0.1.0" fraseApoio={FRASE} erros={{}} />,
)

describe('US-DFIB-009 · conta inteira', () => {
  it('UC-DFC-17 · as 19 áreas do WPI com o valor confirmado e o item de origem; parcelas do SSS, limiares, duração e versão', () => {
    const { container } = montar(conta)
    const secao = container.querySelector('[data-dfib-conta]') as HTMLElement
    expect(secao).not.toBeNull()
    const linhas = secao.querySelectorAll('[data-dfib-wpi]')
    expect(linhas).toHaveLength(19)
    linhas.forEach((l, i) => {
      const celulas = l.querySelectorAll('td')
      expect(celulas[0]?.textContent).toBe(`item ${i + 1}`)
      expect(celulas[3]?.textContent).toBe(COM_DOR.includes(i + 1) ? '1' : '0')
    })
    // mandíbula, tórax e abdome contam no WPI e não abrem região
    for (const n of [1, 5, 18, 19]) expect(secao.querySelector(`[data-dfib-wpi="${n}"]`)?.textContent).toContain('não abre região')
    expect(secao.querySelector('[data-dfib-wpi="2"]')?.textContent).toContain('superior esquerda')
    expect(secao.querySelector('[data-dfib-total="wpi"]')?.textContent).toBe('WPI = 9 de 19 (soma dos itens 1–19)')
    expect(secao.querySelector('[data-dfib-total="sss"]')?.textContent).toBe(
      'SSS (gravidade dos sintomas) = fadiga (item 20) 3 + sono não reparador (item 21) 3 + sintomas cognitivos (item 22) 3 + cefaleia (item 23) 1 + dor ou cólica abdominal baixa (item 24) 1 + depressão (item 25) 1 = 12 de 12')
    expect(secao.querySelector('[data-dfib-limiar]')?.textContent).toBe(
      'Limiar WPI/SSS: 1º caminho WPI ≥ 7 e SSS ≥ 5, ou 2º caminho WPI 4 a 6 e SSS ≥ 9; com WPI 9 e SSS 12: atendido')
    expect(secao.querySelector('[data-dfib-generalizada]')?.textContent).toContain('regiões com dor 3 de 5 (superior esquerda, superior direita, axial): não atendida')
    expect(secao.querySelector('[data-dfib-duracao]')?.textContent).toBe('Duração: sintomas há 3 meses ou mais (item 26) 1: sim')
    expect(within(secao).getByText(/Verificação dos critérios ACR 2016/).textContent).toContain('não atendidos · versão do núcleo 0.1.0')
  })

  it('UC-DFC-17 · sem conta do núcleo (antes de calcular), nenhuma conta aparece', () => {
    const { container } = montar(null)
    expect(container.querySelector('[data-dfib-conta]')).toBeNull()
  })

  it('UC-DFC-18 · os limites do critério e a frase de apoio aparecem, mesmo antes de calcular', () => {
    const { container } = montar(null)
    const limites = container.querySelector('[data-dfib-limites]') as HTMLElement
    expect(limites).not.toBeNull()
    expect(within(limites).getAllByRole('listitem')).toHaveLength(4)
    expect(limites.textContent).toContain('sensibilidade 78% e especificidade 90,5%')
    expect(limites.textContent).toContain('21,1% dos pacientes com artrite reumatoide e 36,7% dos com lúpus')
    expect(screen.getByText(/Apoio à verificação dos critérios do ACR 2016; a decisão é do médico\./)).toBeTruthy()
  })
})
