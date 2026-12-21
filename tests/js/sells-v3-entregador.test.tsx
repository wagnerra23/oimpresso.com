/**
 * Venda V3 — o entregador escolhido na gaveta de entrega é gravado na venda.
 *
 * @covers-us UC-V435
 *
 * O campo é o "Entregador" do protótipo (`sells-entrega.jsx`), com os usuários da empresa. Vai como
 * `entregador_id`; o servidor confere a empresa e grava na coluna padrão `delivery_person`.
 */
import { beforeAll, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';

import EntregaFrete from '@/Pages/Sells/_components/v3/EntregaFrete';
import { camposDoTransporte, type TransporteDaVenda } from '@/Pages/Sells/_components/v3/entrega-dominio';

const gravado: TransporteDaVenda = {
  modFrete: 1,
  transportadoraId: null,
  placa: '',
  uf: 'SC',
  qtdVolumes: 1,
  numeracao: '1',
  especie: 'Caixa',
  pesoBruto: 0,
  pesoLiquido: 0,
  statusRemessa: 'packed',
  rastreio: '',
  enderecoEntrega: '',
  recebedor: '',
  entregadorId: '12',
};
/* Dois com o mesmo nome: quem separa é o id. */
const usuarios = [
  { id: '11', nome: 'Pessoa Um' },
  { id: '12', nome: 'Pessoa Dois' },
  { id: '13', nome: 'Pessoa Dois' },
];

beforeAll(() => {
  Element.prototype.scrollIntoView = vi.fn();
  Element.prototype.hasPointerCapture = vi.fn(() => false);
});

function montar(inicial?: TransporteDaVenda) {
  const subir = vi.fn();
  render(
    <EntregaFrete
      itens={[]}
      clienteNome="Cliente de teste"
      enderecoDoCadastro="—"
      frete="0,00"
      onFreteChange={() => {}}
      transportadoras={[]}
      entregadores={usuarios}
      gravando
      onTransporteChange={subir}
      inicial={inicial}
    />,
  );
  return subir;
}

const enviado = (subir: ReturnType<typeof vi.fn>) =>
  camposDoTransporte(subir.mock.calls.at(-1)?.[0] as TransporteDaVenda);
const campo = (nome: string) => screen.getByRole('combobox', { name: nome });
const abrir = (nome: string) => {
  fireEvent.keyDown(campo(nome), { key: 'ArrowDown' });
  return within(screen.getByRole('listbox')).getAllByRole('option');
};

describe('UC-V435 · entregador na gaveta gravando', () => {
  it('a lista traz os usuários da empresa e o escolhido vai pelo id', async () => {
    const subir = montar();
    expect(campo('Entregador').textContent).toBe('—');
    const opcoes = abrir('Entregador');
    expect(opcoes.map((o) => o.textContent)).toEqual(['—', 'Pessoa Um', 'Pessoa Dois', 'Pessoa Dois']);
    fireEvent.keyDown(opcoes[3]!, { key: 'Enter' });
    await waitFor(() => expect(enviado(subir).entregador_id).toBe('13'));
  });

  it('o orçamento reaberto volta com o entregador, e "—" limpa', async () => {
    const subir = montar(gravado);
    expect(campo('Entregador').textContent).toBe('Pessoa Dois');
    await waitFor(() => expect(enviado(subir).entregador_id).toBe('12'));
    fireEvent.keyDown(abrir('Entregador')[0]!, { key: 'Enter' });
    await waitFor(() => expect(enviado(subir).entregador_id).toBe(''));
  });

  it('entregador que saiu da lista continua aparecendo e não se perde ao salvar', async () => {
    const subir = montar({ ...gravado, entregadorId: '99', entregadorNome: 'Pessoa Antiga' });
    expect(campo('Entregador').textContent).toBe('Pessoa Antiga');
    await waitFor(() => expect(enviado(subir).entregador_id).toBe('99'));
  });

  it('trocar para "sem ocorrência de transporte" tira o entregador', async () => {
    const subir = montar(gravado);
    const sem = abrir('Frete por conta').find((o) => o.textContent?.startsWith('9'));
    fireEvent.keyDown(sem!, { key: 'Enter' });
    expect(screen.queryByRole('combobox', { name: 'Entregador' })).toBeNull();
    await waitFor(() => expect(enviado(subir)).toMatchObject({ mod_frete: 9, entregador_id: '' }));
  });

  it('venda que já veio "sem ocorrência" mantém o entregador gravado por outra tela (controle)', async () => {
    const subir = montar({ ...gravado, modFrete: 9 });
    await waitFor(() => expect(enviado(subir)).toMatchObject({ mod_frete: 9, entregador_id: '12' }));
  });
});
