/**
 * Documentação da API: procurar acha pelo caminho, pela explicação e pelo campo, com ou sem acento.
 *
 * @covers-us US-CONN-013
 *
 * Contrato: Modules/Connector/Resources/js/Pages/Api/Documentacao.casos.md. Backend: DocumentacaoDaApiContratoTest.php.
 */
import * as React from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
  Deferred: ({ children }: { children: React.ReactNode }) => <>{children}</>,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <>{children}</> }));

const { default: Documentacao, Chamadas } = await import('../../Modules/Connector/Resources/js/Pages/Api/Documentacao');
const campo = (nome: string, obrigatorio = false) => ({ onde: 'corpo', nome, tipo: 'texto', obrigatorio, significa: `Explica ${nome}.`, exemplo: null });
const chamadas = [
  { assunto: 'Vendas', chave: 'POST sell', metodo: 'POST', caminho: 'sell', faz: 'Cria uma venda.', campos: [campo('contact_id', true)], resposta: '{"id": 1}' },
  { assunto: 'Pessoas', chave: 'GET user', metodo: 'GET', caminho: 'user', faz: 'As pessoas com permissão.', campos: [], resposta: null },
];
afterEach(cleanup);

describe('UC-CONN-51 · documentação da API', () => {
  it('mostra cada chamada com campo, obrigatório e resposta', () => {
    render(<Chamadas chamadas={chamadas} />);
    expect(screen.getByText('Cria uma venda.')).toBeTruthy();
    expect(screen.getByText('Explica contact_id.')).toBeTruthy();
    expect(screen.getByText('obrigatório')).toBeTruthy();
    expect(screen.getByText('{"id": 1}')).toBeTruthy();
    expect(screen.getByRole('status').textContent).toBe('2 chamadas');
  });

  it('procura pelo campo e sem acento, e oferece limpar', () => {
    render(<Chamadas chamadas={chamadas} />);
    const busca = screen.getByLabelText('Procurar chamada');
    fireEvent.change(busca, { target: { value: 'contact_id' } });
    expect(screen.getByRole('status').textContent).toBe('1 de 2');
    fireEvent.change(busca, { target: { value: 'permissao' } });
    expect(screen.queryByText('Cria uma venda.')).toBeNull();
    expect(screen.getByText('As pessoas com permissão.')).toBeTruthy();
    fireEvent.change(busca, { target: { value: 'zzz' } });
    fireEvent.click(screen.getByText('Limpar busca'));
    expect(screen.getByRole('status').textContent).toBe('2 chamadas');
  });

  it('diz o limite da empresa só quando há um, e entrega o arquivo', () => {
    const { rerender } = render(<Documentacao endereco="https://exemplo.test" por_minuto_empresa={0} avisos={[]} chamadas={chamadas} />);
    expect(screen.queryByText(/A empresa toda pode fazer/)).toBeNull();
    expect(screen.getByText('Baixar para o Postman').getAttribute('href')).toBe('/connector/documentacao/openapi.json');
    rerender(<Documentacao endereco="https://exemplo.test" por_minuto_empresa={300} avisos={[]} chamadas={chamadas} />);
    expect(screen.getByText(/A empresa toda pode fazer 300 por minuto/)).toBeTruthy();
  });
});
