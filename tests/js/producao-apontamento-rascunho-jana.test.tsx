// UC-PCAPA-08 (UC-JUNICA-36) · o formulário de material do Apontamento abre preenchido com o rascunho da Jana.
// Fonte: Modules/Producao/Resources/js/Pages/Producao/Apontamento/Index.casos.md (UC-PCAPA-08) e o UC-JUNICA-36 da
// Tela Única. Mexe em ESTOQUE: o corpo enviado é o que o servidor baixa (Regra Mestre).
// O que mede: o `FormMaterial` montado com e sem rascunho, e o corpo que ele entrega ao envio.
// CONTROLE: sem rascunho o formulário nasce vazio e não manda `rascunho`; rascunho de material que já não está na
// etapa não preenche nada. O que NÃO prova: a tela inteira com o `<Deferred>` (smoke pós-deploy) nem o servidor
// (Pest `ProducaoMaterialContratoTest`, UC-JUNICA-36).
import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import FormMaterial, { type Material } from '../../Modules/Producao/Resources/js/Pages/Producao/Apontamento/_components/FormMaterial';

const MATERIAIS: Material[] = [
  { variation_id: 11, nome: 'Lona 440g', unidade: 'm²', previsto: '4.0000', apontado: '0.0000', lotes: [] },
  { variation_id: 12, nome: 'Vinil branco', unidade: 'm²', previsto: null, apontado: '0.0000', lotes: [] },
];

describe('UC-PCAPA-08 · rascunho da Jana no material', () => {
  it('abre com o material e a quantidade da conversa, avisa, e baixa levando o rascunho', () => {
    const onEnviar = vi.fn();
    render(<FormMaterial materiais={MATERIAIS} rascunho={{ id: 77, variation_id: 12, quantidade: '2.5', motivo: 'Pedido na conversa' }} onEnviar={onEnviar} />);
    expect(screen.getByRole('status').textContent).toContain('A Jana preencheu pelo pedido na conversa (Pedido na conversa)');
    expect(screen.getByRole('status').textContent).toContain('sai do estoque e não volta pela tela');
    expect(screen.getByRole('combobox', { name: 'Material' }).textContent).toContain('Vinil branco');
    expect((screen.getByLabelText('Quantidade') as HTMLInputElement).value).toBe('2,5');
    fireEvent.click(screen.getByRole('button', { name: 'Baixar 2,5 m²' }));
    expect(onEnviar).toHaveBeenCalledWith({ variation_id: 12, quantidade: '2.5', rascunho: 77 });
  });

  it('o operador pode corrigir a quantidade antes de baixar', () => {
    const onEnviar = vi.fn();
    render(<FormMaterial materiais={MATERIAIS} rascunho={{ id: 77, variation_id: 11, quantidade: '3', motivo: null }} onEnviar={onEnviar} />);
    fireEvent.change(screen.getByLabelText('Quantidade'), { target: { value: '1,25' } });
    fireEvent.click(screen.getByRole('button', { name: 'Baixar 1,25 m²' }));
    expect(onEnviar).toHaveBeenCalledWith({ variation_id: 11, quantidade: '1.25', rascunho: 77 });
  });

  it('CONTROLE: sem rascunho nasce vazio, sem aviso, e não envia', () => {
    const onEnviar = vi.fn();
    render(<FormMaterial materiais={MATERIAIS} onEnviar={onEnviar} />);
    expect(screen.queryByRole('status')).toBeNull();
    expect((screen.getByLabelText('Quantidade') as HTMLInputElement).value).toBe('');
    const baixar = screen.getByRole('button', { name: 'Baixar' }) as HTMLButtonElement;
    expect(baixar.disabled).toBe(true);
    fireEvent.submit(screen.getByRole('form', { name: 'Apontar material' }));
    expect(onEnviar).not.toHaveBeenCalled();
  });

  it('CONTROLE: rascunho de material que não está mais na etapa não preenche nem vai junto', () => {
    const onEnviar = vi.fn();
    render(<FormMaterial materiais={MATERIAIS} rascunho={{ id: 77, variation_id: 99, quantidade: '3', motivo: null }} onEnviar={onEnviar} />);
    expect(screen.queryByRole('status')).toBeNull();
    expect((screen.getByLabelText('Quantidade') as HTMLInputElement).value).toBe('');
  });
});
