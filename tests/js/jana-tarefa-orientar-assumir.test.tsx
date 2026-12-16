/** Ao vivo, orientar e assumir no detalhe da tarefa da Jana: UC-JUNICA-48 em Pages/Jana/TelaUnica.casos.md. */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, within } from '@testing-library/react';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Link: ({ href, children }: { href: string; children?: React.ReactNode }) => <a href={href}>{children}</a>,
  router: { post: (...a: unknown[]) => post(...a) },
  usePage: () => ({ props: { errors: {} } }),
}));

import TarefasDaJana from '@/Pages/Jana/_components/unica/TarefasDaJana';
import type { PartesDoDono } from '@/Pages/Jana/_components/unica/partesDoDono';
import type { TrabalhoDoGerente } from '@/Pages/Jana/_components/unica/motor';

const tarefa = (x: Partial<TrabalhoDoGerente> = {}): TrabalhoDoGerente => ({
  id: 41,
  tipo: 'repor_estoque',
  origem: 'cartao',
  titulo: 'Repor estoque: lona',
  pedido: null,
  estado: 'trabalhando',
  motivo: null,
  resultado: null,
  proxima_acao: 'O gerente vai criar o rascunho de compra.',
  passos: [
    { texto: 'Aprovar a reposição', quem: 'dono', estado: 'feito', detalhe: null, resultado: 'Você aprovou o cartão.', motivo: null, cartoes: [] },
    { texto: 'Criar o rascunho de compra', quem: 'gerente', estado: 'a_fazer', detalhe: null, resultado: null, motivo: null, cartoes: [] },
  ],
  pode_marcar_feito: false,
  pode_parar: true,
  pode_retomar: false,
  pode_orientar: true,
  pode_assumir: true,
  pode_devolver: false,
  criado_em: null,
  atualizado_em: null,
  ...x,
});

const dono = (t: TrabalhoDoGerente) =>
  ({ propostas: [], decididas: [], objetivos: [], trabalhos: [t], rotinas: [], desfazer: [], valoresParaConfirmar: [] }) as unknown as PartesDoDono;

function abrir(t: TrabalhoDoGerente) {
  render(<TarefasDaJana dono={dono(t)} onAbrirFicha={() => {}} />);
  fireEvent.click(screen.getByRole('button', { name: /Repor estoque: lona/ }));
}

afterEach(() => {
  cleanup();
  post.mockReset();
});

describe('UC-JUNICA-48: orientar e assumir a tarefa da Jana', () => {
  it('a orientação vai para a tarefa com o texto escrito, e o campo limpa quando o servidor anota', () => {
    abrir(tarefa());
    const campo = screen.getByRole('textbox', { name: 'Orientar a Jana' });
    expect(campo.getAttribute('placeholder')).toBe('Oriente: inclua, tire, mude…');
    const enviar = screen.getByRole('button', { name: 'Enviar orientação' });
    expect(enviar).toHaveProperty('disabled', true);

    fireEvent.change(campo, { target: { value: '  inclua a tinta azul ' } });
    fireEvent.click(enviar);

    expect(post).toHaveBeenCalledTimes(1);
    expect(post.mock.calls[0][0]).toBe('/forja/motor/gerente/trabalhos/41/orientar');
    expect(post.mock.calls[0][1]).toEqual({ texto: 'inclua a tinta azul' });
    act(() => post.mock.calls[0][2].onSuccess());
    expect((campo as HTMLInputElement).value).toBe('');
  });

  it('Assumir vai para a rota de assumir; assumida, mostra que está com você, troca para Devolver e esconde Parar', () => {
    abrir(tarefa());
    fireEvent.click(screen.getByRole('button', { name: 'Assumir' }));
    expect(post.mock.calls[0][0]).toBe('/forja/motor/gerente/trabalhos/41/assumir');
    expect(screen.getByRole('button', { name: 'Parar' })).toBeTruthy();
    cleanup();

    render(
      <TarefasDaJana
        dono={dono(tarefa({ estado: 'precisa_de_voce', pode_marcar_feito: true, pode_assumir: false, pode_devolver: true, proxima_acao: 'Criar o rascunho de compra' }))}
        onAbrirFicha={() => {}}
      />,
    );
    const lista = screen.getByRole('region', { name: 'Com você' });
    fireEvent.click(within(lista).getByRole('button', { name: /Repor estoque: lona/ }));
    expect(screen.getByText('Está com você. A Jana espera.')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Assumir' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Parar' })).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Devolver para a Jana' }));
    expect(post.mock.calls[1][0]).toBe('/forja/motor/gerente/trabalhos/41/devolver');
  });

  it('tarefa que não aceita (trabalho longo, feita) não mostra o campo nem o botão', () => {
    abrir(tarefa({ pode_orientar: false, pode_assumir: false }));
    expect(screen.queryByRole('textbox', { name: 'Orientar a Jana' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Assumir' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Devolver para a Jana' })).toBeNull();
  });
});

describe('UC-JUNICA-48: ao vivo, o que a Jana está lendo agora', () => {
  const longo = (lendo: boolean, estado: TrabalhoDoGerente['estado'] = 'trabalhando') =>
    tarefa({
      tipo: 'trabalho_longo',
      estado,
      pode_orientar: false,
      pode_assumir: false,
      trabalho_longo: {
        relatorio: null,
        cancelado: false,
        pode_cancelar: true,
        ao_vivo: { onde: 'Levantar os clientes sem comprar há mais de 90 dias', linhas: [['Farmácia Vida', '12/03/2026 · 4'], ['Pet Amigo', '03/05/2026 · 7']], lendo },
      },
    });

  it('mostra a etapa e as linhas lidas, com a última destacada enquanto ela trabalha', () => {
    abrir(longo(true));
    const janela = screen.getByRole('region', { name: 'Ao vivo' });
    expect(within(janela).getByText('Levantar os clientes sem comprar há mais de 90 dias')).toBeTruthy();
    const linhas = within(janela).getAllByRole('listitem');
    expect(linhas.map((l) => l.textContent)).toEqual(['Farmácia Vida12/03/2026 · 4', 'Pet Amigo03/05/2026 · 7 (lendo agora)']);
    expect(linhas[1].className).toContain('bg-primary/10');
    expect(linhas[0].className).not.toContain('bg-primary/10');
  });

  it('parada, a janela fica sem a linha de agora; sem leitura, não aparece', () => {
    abrir(longo(false, 'parado'));
    const linhas = within(screen.getByRole('region', { name: 'Ao vivo' })).getAllByRole('listitem');
    expect(linhas.some((l) => l.className.includes('bg-primary/10'))).toBe(false);
    expect(screen.queryByText(/lendo agora/)).toBeNull();
    cleanup();

    abrir(tarefa());
    expect(screen.queryByRole('region', { name: 'Ao vivo' })).toBeNull();
    cleanup();

    // A leitura não achou ninguém: não há o que mostrar ao vivo.
    abrir(tarefa({ tipo: 'trabalho_longo', trabalho_longo: { relatorio: null, cancelado: false, pode_cancelar: true, ao_vivo: { onde: 'Levantar', linhas: [], lendo: true } } }));
    expect(screen.queryByRole('region', { name: 'Ao vivo' })).toBeNull();
  });
});
