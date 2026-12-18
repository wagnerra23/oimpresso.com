/**
 * Venda V3 — a gaveta de entrega do orçamento reaberto abre com o transporte gravado.
 *
 * @covers-us UC-V429
 * @covers-us UC-V430
 * @covers-us UC-V431
 *
 * Antes, a gaveta abria no padrão (CIF, SC, 1 volume) e salvar o orçamento trocava o gravado pelo
 * padrão. Agora o `inicial` (o que `SellsV3Controller::transporteGravado` devolve) vira o estado da
 * gaveta, e o transporte que ela sobe para a gravação é o mesmo que estava no banco.
 */
import { describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';

import EntregaFrete from '@/Pages/Sells/_components/v3/EntregaFrete';
import { UFS, camposDoTransporte, type TransporteDaVenda } from '@/Pages/Sells/_components/v3/entrega-dominio';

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
  renavam: '12345678901',
  modalidade: 'Motoboy',
  ufDestino: 'RS',
  codigoColeta: 'COL-77',
  dataColeta: '20/12/2026',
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

  it('UC-V430 · Renavam, modalidade, UF de destino e coleta aparecem gravando e voltam do gravado', async () => {
    const subir = montar(gravado);
    expect(screen.getByDisplayValue('12345678901')).toBeTruthy();
    expect(screen.getByDisplayValue('COL-77')).toBeTruthy();
    expect(screen.getByDisplayValue('20/12/2026')).toBeTruthy();
    await waitFor(() => expect(subir).toHaveBeenCalled());
    expect(camposDoTransporte(subir.mock.calls.at(-1)?.[0] as TransporteDaVenda)).toMatchObject({
      renavam: '12345678901', modalidade_transporte: 'Motoboy', uf_destino_transporte: 'RS',
      codigo_coleta: 'COL-77', data_coleta: '2026-12-20',
    });
  });

  it('UC-V430 · data da coleta inválida não é gravada e a gaveta avisa', async () => {
    const subir = montar({ ...gravado, dataColeta: '31/02/2026' });
    expect(screen.getByRole('alert').textContent).toContain('Data da coleta inválida');
    await waitFor(() => expect(subir).toHaveBeenCalled());
    expect(camposDoTransporte(subir.mock.calls.at(-1)?.[0] as TransporteDaVenda).data_coleta).toBe('');
  });

  it('UC-V431 · a lista de UF tem os 27 estados, sem repetir', () => {
    expect(UFS).toHaveLength(27);
    expect(new Set(UFS).size).toBe(27);
    expect(UFS).toEqual(expect.arrayContaining(['AC', 'AM', 'CE', 'MT', 'PA', 'PE', 'RN', 'TO']));
  });

  it('UC-V431 · orçamento gravado com UF fora das 9 antigas reabre com ela (AM, CE, TO)', async () => {
    const subir = montar({ ...gravado, uf: 'AM', ufDestino: 'TO' });
    await waitFor(() => expect(subir).toHaveBeenCalled());
    expect(camposDoTransporte(subir.mock.calls.at(-1)?.[0] as TransporteDaVenda)).toMatchObject({
      uf: 'AM', uf_destino_transporte: 'TO',
    });
    expect(screen.getAllByText('AM').length).toBeGreaterThan(0);
    expect(screen.getAllByText('TO').length).toBeGreaterThan(0);
  });

  it('venda nova (sem inicial) segue abrindo no padrão (controle)', async () => {
    const subir = montar();
    await waitFor(() => expect(subir).toHaveBeenCalled());
    expect(subir.mock.calls.at(-1)?.[0]).toMatchObject({ modFrete: 0, uf: 'SC', qtdVolumes: 1, placa: '' });
  });
});
