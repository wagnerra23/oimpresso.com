/**
 * Venda V3 — a gaveta de entrega do orçamento reaberto abre com o transporte gravado.
 *
 * @covers-us UC-V429
 *
 * Antes, a gaveta abria no padrão (CIF, SC, 1 volume) e salvar o orçamento trocava o gravado pelo
 * padrão. Agora o `inicial` (o que `SellsV3Controller::transporteGravado` devolve) vira o estado da
 * gaveta, e o transporte que ela sobe para a gravação é o mesmo que estava no banco.
 */
import { describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';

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
  rastreio: 'RASTREIO-1',
  enderecoEntrega: 'Rua de Teste, 10 · Centro',
  recebedor: 'Recebedor de Teste',
};
const transportadoras = [
  { cod: '7', nome: 'Transportadora de Teste', doc: '—', uf: 'SC', modal: 'Rodoviário', placa: '', antt: '' },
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

describe('UC-V429 · gaveta de entrega do orçamento reaberto', () => {
  it('sobe para a gravação exatamente o transporte gravado', async () => {
    const subir = montar(gravado);
    await waitFor(() => expect(subir).toHaveBeenCalled());
    const enviado = subir.mock.calls.at(-1)?.[0] as TransporteDaVenda;
    expect(camposDoTransporte(enviado)).toEqual(camposDoTransporte(gravado));
  });

  it('mostra o gravado nos campos: placa, transportadora, recebedor', () => {
    montar(gravado);
    expect(screen.getByDisplayValue('ABC1D23')).toBeTruthy();
    expect(screen.getByDisplayValue('Transportadora de Teste')).toBeTruthy();
    expect(screen.getByDisplayValue('Recebedor de Teste')).toBeTruthy();
    expect(screen.getByDisplayValue('RASTREIO-1')).toBeTruthy();
  });

  it('sem nada gravado ("sem ocorrência"), não inventa transporte', async () => {
    const subir = montar({ ...gravado, modFrete: 9, transportadoraId: null, placa: '', uf: '', qtdVolumes: 0,
      numeracao: '', especie: '', pesoBruto: 0, pesoLiquido: 0, statusRemessa: '', rastreio: '', enderecoEntrega: '', recebedor: '' });
    await waitFor(() => expect(subir).toHaveBeenCalled());
    const campos = camposDoTransporte(subir.mock.calls.at(-1)?.[0] as TransporteDaVenda);
    expect(campos).toMatchObject({ mod_frete: 9, transportadora_id: null, placa: '', qtd_volumes: 0, shipping_address: '' });
  });

  it('venda nova (sem inicial) segue abrindo no padrão (controle)', async () => {
    const subir = montar();
    await waitFor(() => expect(subir).toHaveBeenCalled());
    expect(subir.mock.calls.at(-1)?.[0]).toMatchObject({ modFrete: 0, uf: 'SC', qtdVolumes: 1, placa: '' });
  });
});
