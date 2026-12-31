/**
 * NFS-e da venda: só a parte de serviço, e o ISS de cada serviço na configuração.
 *
 * @covers-us UC-NFSEM-20 UC-FCFG-40
 */
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import VdNfseEmitModal from '../../resources/js/Pages/Sells/_components/VdNfseEmitModal';
import { IssDosOutrosServicos } from '../../resources/js/Pages/Fiscal/_components/ServicoDaNfse';
import { avisoErroNfse } from '../../resources/js/Pages/Fiscal/_lib/nfse-config';

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

const venda = {
  id: 71, invoice_no: 'V-71', customer_name: 'Cliente Fictício', total: 1000,
  itemsList: [
    { id: 1, servico: 'Placa instalada', qtd: 1, unit: 600, subtotal: 600 },
    { id: 2, servico: 'Caixa', qtd: 1, unit: 400, subtotal: 400 },
  ],
};

const separacao = (corpo: unknown) => vi.stubGlobal('fetch', vi.fn(async () => ({ ok: true, status: 200, json: async () => corpo })));

describe('UC-NFSEM-20 · a janela mostra o que a NFS-e leva', () => {
  it('UC-NFSEM-20 · em venda com mercadoria, mostra só o serviço e o valor dele', async () => {
    separacao({ separavel: true, servico: { total: 600, itens: [{ descricao: 'Placa instalada', quantidade: 1, bruto: 600, codigo_servico: '24.01' }] } });
    render(<VdNfseEmitModal open venda={venda} onClose={() => {}} />);
    await screen.findByText(/Esta venda também tem mercadoria/);
    expect(screen.queryByText('Caixa')).toBeNull();
    expect(screen.getByText('24.01')).toBeTruthy();
    fireEvent.click(document.querySelector('.vd-emit-btn') as HTMLElement);
    expect(document.querySelector('.vd-emit-xml')?.textContent).toContain('<ValorServicos>600.00<');
  });

  it('UC-NFSEM-20 · em venda só de serviço, a janela fica como era', async () => {
    separacao({ separavel: false, servico: { total: 1000, itens: [] } });
    render(<VdNfseEmitModal open venda={venda} onClose={() => {}} />);
    await waitFor(() => expect(fetch).toHaveBeenCalled());
    expect(screen.queryByText(/também tem mercadoria/)).toBeNull();
    expect(screen.getByText('Caixa')).toBeTruthy();
  });
});

describe('UC-FCFG-40 · ISS de cada serviço', () => {
  it('UC-FCFG-40 · um campo por serviço, com o nome, e o erro no campo certo', () => {
    const onIss = vi.fn();
    render(<IssDosOutrosServicos servicos={[{ codigo: '13.05', descricao: 'Composição gráfica', aliquota: null }]} onIss={onIss} erros={{ 'iss_por_servico.0.aliquota': 'O ISS é de no máximo 5% (LC 116/2003).' }} />);
    fireEvent.change(screen.getByLabelText(/13\.05/), { target: { value: '2,5' } });
    expect(onIss).toHaveBeenCalledWith('13.05', '2.5');
    expect(screen.getByText(/no máximo 5%/)).toBeTruthy();
    expect(avisoErroNfse({ 'iss_por_servico.0.aliquota': 'x', 'iss_por_servico.1.aliquota': 'x' })).toBe('Nada foi salvo. Corrija o campo: ISS dos outros serviços.');
  });

  it('UC-FCFG-40 · sem outro serviço, não há quadro', () => {
    const { container } = render(<IssDosOutrosServicos servicos={[]} onIss={() => {}} erros={{}} />);
    expect(container.innerHTML).toBe('');
  });
});
