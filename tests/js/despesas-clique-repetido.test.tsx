import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';
import NovaDespesaSheet from '../../resources/js/Pages/Financeiro/Despesas/_components/NovaDespesaSheet';

// UC-DESPES-10 — a Nova despesa manda a mesma chave enquanto não grava, e outra depois que gravou. O que o servidor faz
// com a chave está em tests/Feature/Expense/DespesaUmaVezSoTest.php.

vi.mock('@/Components/ui/select', () => ({
  Select: ({ value, onValueChange, children }: { value: string; onValueChange: (v: string) => void; children: React.ReactNode }) => (
    <select value={value} onChange={(e) => onValueChange(e.target.value)}>{children}</select>
  ),
  SelectTrigger: () => null, SelectValue: () => null,
  SelectContent: ({ children }: { children: React.ReactNode }) => <>{children}</>,
  SelectItem: ({ value, children }: { value: string; children: React.ReactNode }) => <option value={value}>{children}</option>,
}));

afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

const opcoes = { locais: { 1: 'Loja' }, usuarios: {}, contatos: {}, categorias: {}, subcategorias: {}, subcategoria_pai: {}, impostos: {} };

it('UC-DESPES-10 · resposta perdida repete a chave; depois de gravar, a próxima despesa leva outra', async () => {
  const pedido = vi.fn()
    .mockRejectedValueOnce(new Error('rede'))
    .mockResolvedValue({ ok: true, json: async () => ({ success: 1, msg: 'ok' }) });
  vi.stubGlobal('fetch', pedido);
  const gravou = vi.fn();
  render(<NovaDespesaSheet aberta fechar={() => {}} opcoes={opcoes} gravou={gravou} />);

  const salvar = async (vezes: number) => {
    fireEvent.change(screen.getAllByRole('combobox')[0]!, { target: { value: '1' } });
    const total = screen.getByLabelText('Total *');
    fireEvent.change(total, { target: { value: '80,00' } });
    fireEvent.blur(total);
    await waitFor(() => expect((screen.getByText('Cadastrar') as HTMLButtonElement).disabled).toBe(false));
    fireEvent.click(screen.getByText('Cadastrar'));
    await waitFor(() => expect(pedido).toHaveBeenCalledTimes(vezes));
  };
  await salvar(1);
  await screen.findByRole('alert');
  await salvar(2);
  await waitFor(() => expect(gravou).toHaveBeenCalledTimes(1));
  await salvar(3);

  const [a, b, c] = pedido.mock.calls.map(([, o]) => (o.body as URLSearchParams).get('idempotency_key'));
  expect(a).toMatch(/^[0-9a-f-]{36}$/);
  expect(b).toBe(a);
  expect(c).not.toBe(a);
});
