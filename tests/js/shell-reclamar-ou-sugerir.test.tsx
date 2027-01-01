// Botão "Reclamar ou sugerir", janela "Novo / Meus chamados" e aviso de resposta (ADR 0495, ADR 0507).
// Casos: resources/js/Layouts/AppShellV2.casos.md (UC-SHELL-05, UC-SHELL-06, UC-SHELL-08, UC-SHELL-14 a UC-SHELL-17).
// O que NÃO prova: gravação, isolamento e permissão — isso é do Pest (tests/Feature/VozDoCliente/).
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';

const props = {
  shell: { voz_do_cliente: true, voz_novidades: 0, menu: [
    { label: 'Fisioterapia', href: '/fisio', ghosts: [{ href: '/fisio/pacientes' }] },
    { label: 'Vendas', href: '/sells' },
  ] },
  csrf_token: 'tok',
};
vi.mock('@inertiajs/react', () => ({ usePage: () => ({ url: '/x', props }), Link: 'a' }));

import ReclamarOuSugerir from '@/Components/shared/ReclamarOuSugerir';
import RelatarChamado from '@/Components/shared/RelatarChamado';
import { moduloDaTela } from '@/Lib/chamados';

const meu = (id: number, extra = {}) => ({
  id, texto: `relato ${id}`, tipo: 'problema', tela: 'Venda', quando: '2026-12-22T10:00:00Z', situacao: 'recebido',
  fim: null, bom: false, resposta: null, nova: false, pode_voltar: false, conversa: [], fotos: [], ...extra,
});
const respondido = (id: number, extra = {}) => meu(id, { situacao: 'fim', fim: 'Resolvido', bom: true, resposta: 'Ficou pronto.', nova: true, pode_voltar: true, ...extra });

let lista: ReturnType<typeof meu>[] = [];
/** Resposta do próximo envio; `null` = sem conexão. */
let envio: { status: number; corpo: unknown } | null = { status: 201, corpo: { ok: true, msg: 'Recebido. É o chamado 9. A resposta aparece aqui.' } };
const pedidos: Array<{ url: string; init: RequestInit }> = [];
const envios = () => pedidos.filter((p) => p.init.method === 'POST');

beforeEach(() => {
  Object.assign(props.shell, { voz_do_cliente: true, voz_novidades: 0 });
  lista = [];
  envio = { status: 201, corpo: { ok: true, msg: 'Recebido. É o chamado 9. A resposta aparece aqui.' } };
  pedidos.length = 0;
  sessionStorage.clear();
  URL.createObjectURL = vi.fn(() => `blob:${Math.random()}`);
  URL.revokeObjectURL = vi.fn();
  globalThis.fetch = vi.fn(async (url: string, init: RequestInit) => {
    pedidos.push({ url, init });
    if (init.method === 'GET') return { ok: true, status: 200, json: async () => ({ chamados: lista }) };
    if (!envio) throw new TypeError('rede');
    const { status, corpo } = envio;
    return { ok: status < 400, status, json: async () => corpo };
  }) as unknown as typeof fetch;
  window.history.pushState({}, '', '/fisio/pacientes/12?aba=documentos');
});
afterEach(cleanup);

const montar = () => render(
  <div data-screen-label="Fisio · Ficha do paciente"><ReclamarOuSugerir /><RelatarChamado /></div>,
);
const abrir = () => {
  montar();
  fireEvent.click(screen.getByRole('button', { name: 'Reclamar ou sugerir' }));
  return within(screen.getByRole('dialog', { name: 'Reclamar ou sugerir' }));
};
const escrever = (rotulo: string, valor: string) => fireEvent.change(screen.getByLabelText(rotulo), { target: { value: valor } });
const png = (nome: string, tamanho = 10, tipo = 'image/png') => {
  const f = new File(['x'], nome, { type: tipo });
  Object.defineProperty(f, 'size', { value: tamanho });
  return f;
};

describe('UC-SHELL-05 · o botão', () => {
  it('sem o VozDoCliente ativo para a empresa o botão não aparece', () => {
    props.shell.voz_do_cliente = false;
    montar();
    expect(screen.queryByRole('button', { name: 'Reclamar ou sugerir' })).toBeNull();
  });

  it('fica fixo na barra lateral, sem flutuar sobre a tela (ROTA LIVRE: cobria as opções da venda)', () => {
    render(<ReclamarOuSugerir />);
    const btn = screen.getByRole('button', { name: 'Reclamar ou sugerir' });
    expect(btn.dataset.variante).toBe('sidebar');
    expect(btn.style.position).not.toBe('fixed');
    // Só o megafone: o nome fica na dica e para o leitor de tela.
    expect(btn.textContent).toBe('');
    expect(btn.title).toBe('Reclamar ou sugerir');
  });

  it('com a barra lateral escondida, vira ícone no canto inferior ESQUERDO, longe das ações à direita', () => {
    render(<ReclamarOuSugerir variante="flutuante" />);
    const btn = screen.getByRole('button', { name: 'Reclamar ou sugerir' });
    expect(btn.style.position).toBe('fixed');
    expect(btn.style.left).toBe('16px');
    expect(btn.style.right).toBe('');
  });
});

describe('UC-SHELL-06 · relatar', () => {
  it('manda tipo, texto, severidade, URL, tela e módulo, sem a pessoa digitar, e abre Meus chamados', async () => {
    const d = abrir();
    expect(d.getByText('Vão junto o seu primeiro nome e a tela em que você está: Fisio · Ficha do paciente.')).toBeTruthy();
    escrever('O que aconteceu?', 'A data da receita não veio.');
    escrever('Pedido, OS ou nota (opcional)', 'OS 412');
    lista = [meu(9)];
    fireEvent.click(d.getByRole('button', { name: 'Enviar' }));

    expect((await screen.findByText('Recebido. É o chamado 9. A resposta aparece aqui.')).getAttribute('role')).toBe('status');
    expect(await screen.findByText('relato 9')).toBeTruthy();
    const { url, init } = envios()[0]!;
    expect(url).toBe('/voz-do-cliente/sinal');
    expect((init.headers as Record<string, string>)['X-CSRF-TOKEN']).toBe('tok');
    expect(Object.fromEntries(init.body as FormData)).toEqual({
      tipo: 'problema', texto: 'A data da receita não veio.', severidade: '2', documento: 'OS 412',
      url_vista: '/fisio/pacientes/12', tela: 'Fisio · Ficha do paciente', modulo: 'Fisioterapia',
    });
  });

  it('texto curto não envia e explica o que falta', () => {
    const d = abrir();
    fireEvent.click(d.getByRole('button', { name: 'Enviar' }));
    expect(envios()).toHaveLength(0);
    expect(screen.getByRole('alert').textContent).toBe('Conte em uma frase o que aconteceu.');
  });

  it('elogio não pergunta quanto atrapalha nem o documento', async () => {
    const d = abrir();
    fireEvent.click(d.getByRole('radio', { name: 'Elogio' }));
    expect(screen.queryByText('Quanto atrapalha?')).toBeNull();
    expect(screen.queryByLabelText('Pedido, OS ou nota (opcional)')).toBeNull();
    escrever('O que funcionou bem?', 'A agenda nova ficou ótima.');
    fireEvent.click(d.getByRole('button', { name: 'Enviar' }));
    await waitFor(() => expect(envios()).toHaveLength(1));
    expect((envios()[0]!.init.body as FormData).get('severidade')).toBeNull();
    await screen.findByText(/É o chamado 9/);
  });

  it('o módulo é o item do menu com o endereço mais específico, e não casa pedaço de palavra', () => {
    expect(moduloDaTela(props.shell.menu, '/fisio/pacientes/12')).toBe('Fisioterapia');
    expect(moduloDaTela(props.shell.menu, '/sells/create')).toBe('Vendas');
    expect(moduloDaTela(props.shell.menu, '/sells-return')).toBeNull();
  });

  it('na tela de Clientes o módulo é Clientes, e não o atalho Fornecedores de Compras', () => {
    const compras = { label: 'Compras', href: '/purchases', ghosts: [{ href: '/cliente?type=supplier' }] };
    const clientes = { label: 'Clientes', href: '/contacts?type=all' };
    for (const menu of [[compras, clientes], [clientes, compras]]) {
      expect(moduloDaTela(menu, '/cliente')).toBe('Clientes');
      expect(moduloDaTela(menu, '/cliente', '?type=customer')).toBe('Clientes');
      expect(moduloDaTela(menu, '/cliente/12')).toBe('Clientes');
    }
    expect(moduloDaTela([compras, clientes], '/cliente', '?type=supplier')).toBe('Compras');
    // Quem não tem Clientes no menu continua com o único dono do endereço.
    expect(moduloDaTela([compras], '/cliente')).toBe('Compras');
  });
});

describe('UC-SHELL-08 · quem pode relatar', () => {
  it('UC-SHELL-08 · 403 é sessão sem empresa, e a mensagem diz isso, sem falar de permissão', async () => {
    const d = abrir();
    escrever('O que aconteceu?', 'A tela travou ao salvar.');
    envio = { status: 403, corpo: { message: 'Sessao sem business' } };
    fireEvent.click(d.getByRole('button', { name: 'Enviar' }));
    const alerta = await screen.findByRole('alert');
    expect(alerta.textContent).toBe('Sua sessão não está ligada a nenhuma empresa. Saia e entre de novo. O que você escreveu continua aqui.');
    expect(alerta.textContent).not.toMatch(/permiss/i);
    escrever('O que aconteceu?', '');
  });
});

describe('UC-SHELL-14 · fotos', () => {
  const anexar = (...arquivos: File[]) => fireEvent.change(screen.getByLabelText('Anexar foto'), { target: { files: arquivos } });

  it('vão junto, dá para tirar uma, e o limite é 3', async () => {
    const d = abrir();
    escrever('O que aconteceu?', 'A cor saiu diferente.');
    anexar(png('1.png'), png('2.png'));
    anexar(png('3.png'), png('4.png'));
    expect(screen.getByRole('alert').textContent).toBe('São no máximo 3 fotos.');
    fireEvent.click(d.getByRole('button', { name: 'Tirar a foto 1' }));
    fireEvent.click(d.getByRole('button', { name: 'Enviar' }));
    await waitFor(() => expect(envios()).toHaveLength(1));
    expect(((envios()[0]!.init.body as FormData).getAll('fotos[]') as File[]).map((x) => x.name)).toEqual(['2.png']);
    await screen.findByText(/É o chamado 9/);
  });

  it('recusa o que não é imagem e a que passa de 5 MB', () => {
    abrir();
    anexar(png('nota.pdf', 10, 'application/pdf'));
    expect(screen.getByRole('alert').textContent).toBe('Só dá para anexar foto ou imagem da tela.');
    anexar(png('g.png', 6 * 1024 * 1024));
    expect(screen.getByRole('alert').textContent).toBe('A foto passa de 5 MB. Escolha uma menor.');
    expect(screen.queryByRole('img')).toBeNull();
  });

  it('colar a imagem da tela no texto anexa', () => {
    abrir();
    fireEvent.paste(screen.getByLabelText('O que aconteceu?'), { clipboardData: { files: [png('image.png')] } });
    expect(screen.getByRole('img', { name: 'Foto 1' })).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Tirar a foto 1' }));
  });
});

describe('UC-SHELL-15 · nada do que foi escrito se perde', () => {
  it('sem conexão, o texto fica e o botão vira Tentar de novo', async () => {
    const d = abrir();
    escrever('O que aconteceu?', 'O orçamento travou.');
    envio = null;
    fireEvent.click(d.getByRole('button', { name: 'Enviar' }));
    expect((await screen.findByRole('alert')).textContent).toBe('Sem conexão. O que você escreveu continua aqui.');
    expect((screen.getByLabelText('O que aconteceu?') as HTMLTextAreaElement).value).toBe('O orçamento travou.');
    envio = { status: 201, corpo: { ok: true, msg: 'Recebido.' } };
    fireEvent.click(d.getByRole('button', { name: 'Tentar de novo' }));
    await screen.findByText('Recebido.');
  });

  it('fechar sem enviar e trocar de tela guarda o rascunho', () => {
    abrir();
    escrever('O que aconteceu?', 'Comecei a escrever');
    fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });
    expect(screen.queryByRole('dialog')).toBeNull();
    cleanup();
    abrir();
    expect((screen.getByLabelText('O que aconteceu?') as HTMLTextAreaElement).value).toBe('Comecei a escrever');
    escrever('O que aconteceu?', '');
  });
});

describe('UC-SHELL-16 · a resposta chega', () => {
  it('avisa com o número, abre em Meus chamados, e o número do menu some depois de lida', async () => {
    props.shell.voz_novidades = 1;
    lista = [respondido(7)];
    montar();
    expect(screen.getByRole('button', { name: 'Reclamar ou sugerir, 1 novidade' })).toBeTruthy();
    expect(await screen.findByText('Seu chamado 7 foi respondido.')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Ver resposta' }));
    expect(await screen.findByText('Ficou pronto.')).toBeTruthy();
    expect(screen.queryByText('Seu chamado 7 foi respondido.')).toBeNull();
    envio = { status: 200, corpo: { ok: true } };
    fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });
    await waitFor(() => expect(screen.getByRole('button', { name: 'Reclamar ou sugerir' })).toBeTruthy());
    expect(envios()[0]!.url).toBe('/voz-do-cliente/meus/lidos');
  });

  it('prazo novo diz que é o prazo, não que respondeu, e lido também some', async () => {
    props.shell.voz_novidades = 1;
    lista = [{ ...respondido(9), situacao: 'resolvendo', fim: null, resposta: null, prazo: '2027-01-20' } as never];
    montar();
    expect(await screen.findByText('O prazo do chamado 9 mudou.')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Ver prazo' }));
    expect(await screen.findByText('Previsto para 20/01/2027.')).toBeTruthy();
    expect(screen.getByText('Prazo novo')).toBeTruthy();
    envio = { status: 200, corpo: { ok: true } };
    fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });
    await waitFor(() => expect(envios().at(-1)?.url).toBe('/voz-do-cliente/meus/lidos'));
  });

  it('quem relatou igual vê o prazo do original', async () => {
    lista = [{ ...respondido(10), fim: 'Já estamos cuidando', prazo: '2027-01-21' } as never];
    montar();
    await act(async () => { window.dispatchEvent(new CustomEvent('oi:relatar', { detail: 'meus' })); });
    expect(await screen.findByText('Previsto para 21/01/2027.')).toBeTruthy();
  });

  it('aviso fechado não volta na próxima tela, mas o número continua', async () => {
    props.shell.voz_novidades = 1;
    lista = [respondido(7)];
    montar();
    fireEvent.click(await screen.findByRole('button', { name: 'Fechar aviso' }));
    cleanup();
    montar();
    await waitFor(() => expect(pedidos).toHaveLength(2));
    await act(async () => {});
    expect(screen.queryByText('Seu chamado 7 foi respondido.')).toBeNull();
    expect(screen.getByRole('button', { name: 'Reclamar ou sugerir, 1 novidade' })).toBeTruthy();
  });

  it('sem novidade nenhuma tela busca nada', () => {
    montar();
    expect(pedidos).toHaveLength(0);
  });
});

describe('UC-SHELL-17 · a conversa', () => {
  it('a pergunta vem antes da resposta no aviso, e responder manda o texto', async () => {
    props.shell.voz_novidades = 2;
    lista = [respondido(7), meu(8, { situacao: 'pergunta', nova: true, conversa: [{ equipe: true, texto: 'Em qual pedido?' }] })];
    montar();
    expect(await screen.findByText('A equipe tem uma pergunta sobre o chamado 8.')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Responder' }));
    expect(await screen.findByText('Precisamos de uma informação')).toBeTruthy();
    const d = within(screen.getByRole('dialog'));
    fireEvent.click(d.getByRole('button', { name: 'Responder' }));
    expect(screen.getByRole('alert').textContent).toBe('Escreva a resposta.');
    escrever('Sua resposta', 'No 1520.');
    envio = { status: 200, corpo: { ok: true, msg: 'Resposta enviada. O chamado 8 continua com a equipe.' } };
    lista = [meu(8)];
    fireEvent.click(d.getByRole('button', { name: 'Responder' }));
    expect(await screen.findByText('Resposta enviada. O chamado 8 continua com a equipe.')).toBeTruthy();
    expect(envios().at(-1)!.url).toBe('/voz-do-cliente/8/responder');
    expect(JSON.parse(String(envios().at(-1)!.init.body))).toEqual({ texto: 'No 1520.' });
  });

  it('"Ainda não resolveu" pede a explicação e devolve; o repetido e o elogio não têm o botão', async () => {
    lista = [respondido(7, { nova: false }), respondido(6, { nova: false, fim: 'Já estamos cuidando', pode_voltar: false })];
    const d = abrir();
    fireEvent.click(d.getByRole('tab', { name: /Meus chamados/ }));
    fireEvent.click(await screen.findByRole('button', { name: 'Ainda não resolveu' }));
    escrever('O que ainda acontece?', 'Com ilhós ainda erra.');
    envio = { status: 200, corpo: { ok: true, msg: 'O chamado 7 voltou para a equipe.' } };
    fireEvent.click(d.getByRole('button', { name: 'Enviar' }));
    expect(await screen.findByText('O chamado 7 voltou para a equipe.')).toBeTruthy();
    expect(envios()[0]!.url).toBe('/voz-do-cliente/7/voltou');
  });

  it('UC-VOZ-45: o chamado que saiu nas Novidades leva até elas; o outro não', async () => {
    lista = [respondido(7, { nova: false, na_novidade: true }), respondido(6, { nova: false })];
    const pediu = vi.fn();
    window.addEventListener('oi:relatar', pediu);
    const d = abrir();
    fireEvent.click(d.getByRole('tab', { name: /Meus chamados/ }));
    const links = await screen.findAllByRole('button', { name: 'Ver nas Novidades' });
    expect(links).toHaveLength(1);
    pediu.mockClear();
    fireEvent.click(links[0]!);
    expect((pediu.mock.calls[0]![0] as CustomEvent).detail).toBe('novidades');
    window.removeEventListener('oi:relatar', pediu);
  });
});
