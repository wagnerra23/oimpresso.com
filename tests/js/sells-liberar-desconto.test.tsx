// A gerente libera a venda no aviso. Quem pode, tentativas e log: tests/Feature/Domain/Loja/LiberacaoDaGerenteTest.php.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import LiberarDesconto from '@/Pages/Sells/_components/LiberarDesconto';

const motivo = 'Desconto acima do seu limite de 10%.';
const servidor = (ok: boolean, corpo: unknown) => {
  const f = vi.fn().mockResolvedValue({ ok, status: ok ? 200 : 422, json: () => Promise.resolve(corpo) });
  vi.stubGlobal('fetch', f);
  return f;
};
const digitar = (usuario: string, senha: string) => {
  fireEvent.change(screen.getByLabelText('Usuário da gerente'), { target: { value: usuario } });
  fireEvent.change(screen.getByLabelText('Senha da gerente'), { target: { value: senha } });
  fireEvent.click(screen.getByRole('button', { name: 'Liberar e salvar' }));
};
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('Liberação da gerente na venda', () => {
  it('UC-SDLJ-06 · liberada, a venda é salva de novo sozinha; sem pedido do servidor, nada aparece', async () => {
    const f = servidor(true, { gerente: 'Marta' });
    const salvar = vi.fn();
    const { rerender } = render(<LiberarDesconto salvarDeNovo={salvar} />);
    expect(screen.queryByRole('dialog')).toBeNull();
    rerender(<LiberarDesconto pedido="p1" motivo={motivo} salvarDeNovo={salvar} />);
    expect(screen.getByText(/limite de 10%/)).toBeTruthy();
    digitar(' marta ', 'segredo');
    await waitFor(() => expect(salvar).toHaveBeenCalledTimes(1));
    expect(f.mock.calls[0]![0]).toBe('/sells/liberar-desconto');
    expect(JSON.parse(f.mock.calls[0]![1].body)).toEqual({ pedido: 'p1', username: 'marta', password: 'segredo' });
    expect(screen.queryByRole('dialog')).toBeNull();
    // Recusada outra vez (pedido novo), abre de novo, sem a senha anterior.
    rerender(<LiberarDesconto pedido="p2" motivo={motivo} salvarDeNovo={salvar} />);
    expect((screen.getByLabelText('Senha da gerente') as HTMLInputElement).value).toBe('');
  });

  it('UC-SDLJ-07 · senha errada: diz o motivo, apaga a senha e não salva; o navegador não guarda a senha dela', async () => {
    servidor(false, { message: 'Usuário ou senha não conferem.' });
    const salvar = vi.fn();
    render(<LiberarDesconto pedido="p1" motivo={motivo} salvarDeNovo={salvar} />);
    digitar('marta', 'errada');
    await waitFor(() => expect(screen.getByRole('alert').textContent).toBe('Usuário ou senha não conferem.'));
    const senha = screen.getByLabelText('Senha da gerente') as HTMLInputElement;
    expect([senha.value, senha.type, senha.autocomplete]).toEqual(['', 'password', 'new-password']);
    expect(salvar).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Voltar e ajustar' }));
    expect(screen.queryByRole('dialog')).toBeNull();
  });
});
