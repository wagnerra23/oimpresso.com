/**
 * Venda V3 — ANTT/RNTRC, marca dos volumes e previsão de entrega são gravados na venda.
 *
 * @covers-us UC-V434
 *
 * Antes, com a gravação ligada, os três ficavam escondidos e a gaveta dizia que não eram gravados.
 * Agora a gaveta os sobe para a gravação (`rntc`, `marca_volumes`, `previsao_entrega`) e o
 * orçamento reaberto volta com eles (`SellsV3Controller::transporteGravado`).
 */
import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';

import EntregaFrete from '@/Pages/Sells/_components/v3/EntregaFrete';
import { camposDoTransporte, type TransporteDaVenda } from '@/Pages/Sells/_components/v3/entrega-dominio';

const gravado: TransporteDaVenda = {
  modFrete: 1,
  transportadoraId: 7,
  placa: 'ABC1D23',
  uf: 'PR',
  qtdVolumes: 3,
  numeracao: '1 a 3',
  especie: 'Palete',
  pesoBruto: 12.5,
  pesoLiquido: 11.25,
  statusRemessa: 'packed',
  rastreio: '',
  enderecoEntrega: '',
  recebedor: '',
  rntc: '41120487',
  marca: 'Gráfica Teste',
  previsaoEntrega: '22/12/2026',
};
const transportadoras = [
  { cod: '7', nome: 'Transportadora de Teste', doc: '—', uf: 'SC', modal: 'Rodoviário', placa: '', antt: '' },
  { cod: '8', nome: 'Transportadora com ANTT', doc: '—', uf: 'SC', modal: 'Rodoviário', placa: '', antt: '58412330' },
] as never[];

function montar(inicial?: TransporteDaVenda) {
  const subir = vi.fn();
  render(
    <EntregaFrete
      itens={[]}
      clienteNome="Cliente de teste"
      enderecoDoCadastro="—"
      frete="0,00"
      onFreteChange={() => {}}
      transportadoras={transportadoras}
      gravando
      onTransporteChange={subir}
      inicial={inicial}
    />,
  );
  return subir;
}

const enviado = (subir: ReturnType<typeof vi.fn>) =>
  camposDoTransporte(subir.mock.calls.at(-1)?.[0] as TransporteDaVenda);

describe('UC-V434 · ANTT, marca e previsão de entrega na gaveta gravando', () => {
  it('o orçamento reaberto volta com os três e os sobe para a gravação', async () => {
    const subir = montar(gravado);
    expect(screen.getByRole('textbox', { name: 'ANTT / RNTRC' })).toHaveProperty('value', '41120487');
    expect(screen.getByRole('textbox', { name: 'Marca' })).toHaveProperty('value', 'Gráfica Teste');
    expect(screen.getByRole('textbox', { name: 'Previsão de entrega' })).toHaveProperty('value', '22/12/2026');
    await waitFor(() => expect(subir).toHaveBeenCalled());
    expect(enviado(subir)).toMatchObject({
      rntc: '41120487', marca_volumes: 'Gráfica Teste', previsao_entrega: '2026-12-22',
    });
  });

  it('o que o operador digita vai para a gravação', async () => {
    const subir = montar();
    fireEvent.change(screen.getByRole('textbox', { name: 'ANTT / RNTRC' }), { target: { value: ' 30299814 ' } });
    fireEvent.change(screen.getByRole('textbox', { name: 'Marca' }), { target: { value: 'Loja Centro' } });
    fireEvent.change(screen.getByRole('textbox', { name: 'Previsão de entrega' }), { target: { value: '05/01/2027' } });
    await waitFor(() =>
      expect(enviado(subir)).toMatchObject({
        rntc: '30299814', marca_volumes: 'Loja Centro', previsao_entrega: '2027-01-05',
      }),
    );
  });

  it('previsão de entrega que não existe não é gravada e a gaveta avisa', async () => {
    const subir = montar({ ...gravado, previsaoEntrega: '31/02/2027' });
    expect(screen.getByRole('alert').textContent).toContain('Previsão de entrega inválida');
    await waitFor(() => expect(subir).toHaveBeenCalled());
    expect(enviado(subir).previsao_entrega).toBe('');
  });

  it('transportadora com ANTT no cadastro preenche o campo', async () => {
    const subir = montar();
    fireEvent.change(screen.getByRole('textbox', { name: 'Código' }), { target: { value: '8' } });
    expect(screen.getByRole('textbox', { name: 'ANTT / RNTRC' })).toHaveProperty('value', '58412330');
    await waitFor(() => expect(enviado(subir).rntc).toBe('58412330'));
  });

  it('com "sem ocorrência de transporte" os três vão vazios (controle)', () => {
    expect(camposDoTransporte({ ...gravado, modFrete: 9 })).toMatchObject({
      rntc: '', marca_volumes: '', previsao_entrega: '',
    });
    expect(camposDoTransporte(gravado)).toMatchObject({
      rntc: '41120487', marca_volumes: 'Gráfica Teste', previsao_entrega: '2026-12-22',
    });
  });
});
