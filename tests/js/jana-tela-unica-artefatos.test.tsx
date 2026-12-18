// UC-JUNICA-60, 61 e 63 — Artefatos (Corrigir e versões, Pedir uma mudança, o que vem da conversa), na tela única da Jana (resources/js/Pages/Jana/TelaUnica.casos.md).
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { router } from '@inertiajs/react';
import ArtefatosDaJana, { GuardadoNaConversa, type ArtefatoDaJana } from '@/Pages/Jana/_components/unica/ArtefatosDaJana';

vi.mock('@inertiajs/react', () => ({ router: { post: vi.fn() } }));

afterEach(cleanup);
beforeEach(() => vi.mocked(router.post).mockClear());

const rel = (frase: string, dias: string) => ({
  frase,
  tabelas: [{ titulo: 'OS atrasadas', colunas: ['OS', 'Dias'], linhas: [['OS 10', '3'], ['OS 11', dias]] }],
  origens: [],
  numeros: [],
  redigido_por: 'regra',
  barrado: false,
  parcial: false,
  propostas: null,
});

const semVersoes: ArtefatoDaJana = { id: 5, titulo: 'OS atrasadas', terminado_em: '2026-12-15T16:40:00Z', novo: false, relatorio: rel('São 2 OS atrasadas.', '5') };
const comVersoes: ArtefatoDaJana = {
  ...semVersoes,
  relatorio: rel('A pior tem 6 dias.', '6'),
  versoes: [
    { numero: 1, origem: 'jana', em: '2026-12-15T16:40:00Z', relatorio: rel('São 2 OS atrasadas.', '5') },
    { numero: 2, origem: 'correcao', em: '2026-12-16T10:00:00Z', relatorio: rel('A pior tem 6 dias.', '6') },
  ],
};

const abrir = (a: ArtefatoDaJana) => {
  render(<ArtefatosDaJana artefatos={[a]} />);
  fireEvent.click(screen.getByRole('button', { name: /OS atrasadas/ }));
};

describe('UC-JUNICA-60 · Artefatos › Corrigir e versões', () => {
  it('UC-JUNICA-60 · quando o servidor não manda versões, não há Corrigir nem Versões', () => {
    abrir(semVersoes);
    expect(screen.queryByRole('button', { name: 'Corrigir' })).toBeNull();
    expect(screen.queryByRole('list', { name: 'Versões' })).toBeNull();
  });

  it('UC-JUNICA-60 · Corrigir edita a frase e as células ali mesmo e manda tudo para salvar como versão nova', () => {
    abrir(comVersoes);
    fireEvent.click(screen.getByRole('button', { name: 'Corrigir' }));
    fireEvent.change(screen.getByRole('textbox', { name: 'Frase' }), { target: { value: 'A pior tem 7 dias.' } });
    fireEvent.change(screen.getByRole('textbox', { name: 'Dias, linha 2' }), { target: { value: '7' } });
    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }));
    expect(router.post).toHaveBeenCalledWith(
      '/forja/motor/artefatos/5/corrigir',
      { frase: 'A pior tem 7 dias.', tabelas: [[['OS 10', '3'], ['OS 11', '7']]] },
      expect.objectContaining({ preserveState: true }),
    );
    // Erro do servidor aparece ali, e a edição continua aberta.
    act(() => vi.mocked(router.post).mock.calls[0]![2]!.onError!({ artefato: 'A tabela mudou desde que você abriu.' } as never));
    expect(screen.getByRole('alert').textContent).toBe('A tabela mudou desde que você abriu.');
    act(() => vi.mocked(router.post).mock.calls[0]![2]!.onSuccess!({} as never));
    expect(screen.queryByRole('textbox', { name: 'Frase' })).toBeNull();
  });

  it('UC-JUNICA-60 · Versões lista a mais nova primeiro; Ver abre a anterior sem Corrigir, e Voltar à atual volta', () => {
    abrir(comVersoes);
    const lista = screen.getByRole('list', { name: 'Versões' });
    const linhas = within(lista).getAllByRole('listitem').map((l) => l.textContent ?? '');
    expect(linhas[0]).toMatch(/^Versão 2 · corrigida em .*Atual$/);
    expect(linhas[1]).toMatch(/^Versão 1 · da Jana em .*Ver$/);
    expect(screen.getByTestId('trabalho-longo-frase').textContent).toBe('A pior tem 6 dias.');

    fireEvent.click(within(lista).getByRole('button', { name: 'Ver' }));
    expect(screen.getByTestId('trabalho-longo-frase').textContent).toBe('São 2 OS atrasadas.');
    expect(screen.getByRole('status').textContent).toBe('Vendo a versão 1. A atual é a 2.');
    expect(screen.queryByRole('button', { name: 'Corrigir' })).toBeNull();

    fireEvent.click(screen.getByRole('button', { name: 'Voltar à atual' }));
    expect(screen.getByTestId('trabalho-longo-frase').textContent).toBe('A pior tem 6 dias.');
    expect(screen.getByRole('button', { name: 'Corrigir' })).toBeTruthy();
  });
});

describe('UC-JUNICA-61 · Artefatos › Pedir uma mudança', () => {
  it('UC-JUNICA-61 · com a IA fora (o servidor não marca), não há o campo', () => {
    abrir(comVersoes);
    expect(screen.queryByRole('textbox', { name: 'Pedir uma mudança' })).toBeNull();
  });

  it('UC-JUNICA-61 · o pedido vai ao servidor, o campo esvazia e a Jana diz que avisa quando ficar pronto', () => {
    abrir({ ...comVersoes, pedir_mudanca: true, mudando: null });
    const botao = screen.getByRole('button', { name: 'Pedir uma mudança' }) as HTMLButtonElement;
    expect(botao.disabled).toBe(true);
    const campo = screen.getByRole('textbox', { name: 'Pedir uma mudança' }) as HTMLInputElement;
    fireEvent.change(campo, { target: { value: '  só a pior  ' } });
    fireEvent.click(botao);
    expect(router.post).toHaveBeenCalledWith('/forja/motor/artefatos/5/mudanca', { pedido: 'só a pior' }, expect.objectContaining({ preserveState: true }));
    act(() => vi.mocked(router.post).mock.calls[0]![2]!.onSuccess!({} as never));
    expect(campo.value).toBe('');
    expect(screen.getByRole('status').textContent).toBe('Vou mudar o arquivo e aviso quando ficar pronto.');
  });

  it('UC-JUNICA-61 · com um pedido em andamento, mostra o pedido no lugar do campo; a versão mudada diz que foi a pedido', () => {
    abrir({
      ...comVersoes,
      pedir_mudanca: true,
      mudando: 'só a pior',
      versoes: [...comVersoes.versoes!, { numero: 3, origem: 'mudanca', em: '2026-12-17T10:00:00Z', relatorio: rel('A pior tem 6 dias.', '6') }],
    });
    expect(screen.queryByRole('textbox', { name: 'Pedir uma mudança' })).toBeNull();
    expect(screen.getByRole('status').textContent).toBe('A Jana está mudando este arquivo: “só a pior”. Ela avisa na conversa quando ficar pronto.');
    expect(within(screen.getByRole('list', { name: 'Versões' })).getAllByRole('listitem')[0]!.textContent).toMatch(/^Versão 3 · mudada a pedido em /);
  });
});

describe('UC-JUNICA-66 · Artefatos › o que a Jana monta pela conversa', () => {
  const daConversa: ArtefatoDaJana = {
    ...comVersoes,
    id: 9,
    titulo: 'Faça um relatório das vendas do mês',
    novo: true,
    limite_frase: 4000,
    relatorio: { ...rel('Vendas de dezembro até hoje.', '6'), redigido_por: 'conversa' },
  };

  it('UC-JUNICA-66 · abaixo da resposta, "Guardei em Artefatos." abre o arquivo e tira o Novo', () => {
    const onAbrir = vi.fn();
    render(<GuardadoNaConversa a={daConversa} onAbrir={onAbrir} />);
    fireEvent.click(screen.getByRole('button', { name: 'Abrir Faça um relatório das vendas do mês' }));
    expect(screen.getByText('Guardei em Artefatos.')).toBeTruthy();
    expect(onAbrir).toHaveBeenCalledWith(daConversa);
    expect(router.post).toHaveBeenCalledWith('/forja/motor/artefatos/9/aberto', {}, expect.anything());
  });

  it('UC-JUNICA-66 · o arquivo da conversa diz de onde veio e Corrigir aceita o texto longo', () => {
    render(<ArtefatosDaJana artefatos={[daConversa]} />);
    fireEvent.click(screen.getByRole('button', { name: /Faça um relatório/ }));
    expect(screen.getByText(/Montado pela Jana na conversa/)).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Corrigir' }));
    expect(screen.getByRole('textbox', { name: 'Frase' }).getAttribute('maxlength')).toBe('4000');
  });
});
