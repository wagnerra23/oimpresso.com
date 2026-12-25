// UC-NFSEM-14: o cartão de INSS, imposto de renda e obra, e a conta do líquido igual à do servidor.
import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import RetencoesEObra from '@/Pages/Nfse/_components/RetencoesEObra';
import { retencoesDeclaradas } from '@/Pages/Nfse/_components/retencoesDeclaradas';

const vazio = { inss: '', irrf: '', material_inss: '', material_iss: '', obra: { cno: '', cep: '', endereco: '', numero: '', bairro: '' } };

describe('Retenções e obra na NFS-e', () => {
  it('UC-NFSEM-14 · a prévia faz a mesma conta do servidor, com o material e as dispensas', () => {
    expect(retencoesDeclaradas(10000, { inss: '11', irrf: '1.5', material_inss: '2000' })).toEqual({ inss: 880, irrf: 150 });
    expect(retencoesDeclaradas(90.9, { inss: '11', irrf: '', material_inss: '' }).inss).toBe(10);
    expect(retencoesDeclaradas(90, { inss: '11', irrf: '', material_inss: '' }).inss).toBe(0);
    expect(retencoesDeclaradas(1000, { inss: '', irrf: '1', material_inss: '' }).irrf).toBe(0);
    expect(retencoesDeclaradas(1001, { inss: '', irrf: '1', material_inss: '' }).irrf).toBe(10.01);
  });

  it('UC-NFSEM-14 · cada parte só aparece com a função dela, e o erro fica no campo', () => {
    const { rerender } = render(<RetencoesEObra funcoes={['nfse_inss_irrf']} data={vazio} setData={vi.fn()} errors={{}} />);
    expect(screen.getByText('INSS retido pelo cliente')).toBeTruthy();
    expect(screen.queryByLabelText('Número da obra no CNO')).toBeNull();
    rerender(<RetencoesEObra funcoes={['nfse_obra']} data={vazio} setData={vi.fn()} errors={{ 'obra.cno': 'Serviço de obra leva o número dela' }} />);
    expect(screen.queryByText('INSS retido pelo cliente')).toBeNull();
    expect(screen.getByRole('alert').textContent).toContain('Serviço de obra');
  });
});
