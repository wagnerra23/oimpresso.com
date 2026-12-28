/** Link da vendedora, repasse do marketplace, RFID, entradas e facção: o que é da tela. Servidor: UC-VLOJ-560 a 576. */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const reload = vi.fn();
const visit = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null, Link: ({ children }: { children: React.ReactNode }) => <a>{children}</a>, router: { reload: (...a: unknown[]) => reload(...a), get: (...a: unknown[]) => visit(...a) }, usePage: () => ({ props: {} }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));

import LeituraRfid from '@/Pages/Estoque/Contagem/_components/LeituraRfid';
import { horasDoDia } from '@/Pages/Loja/Entradas/_components/horas';
import Entradas, { type EntradasProps } from '@/Pages/Loja/Entradas/Index';
import OrdemAberta from '@/Pages/Loja/Faccao/_components/OrdemAberta';
import { maoDeObra, type OrdemDetalhe } from '@/Pages/Loja/Faccao/_components/ordem';
import LinksDasVendedoras from '@/Pages/Loja/Pedidos/_components/LinksDasVendedoras';
import NovoPedido from '@/Pages/Loja/Pedidos/_components/NovoPedido';
import ImportarExtrato from '@/Pages/Loja/Repasses/_components/ImportarExtrato';
import { explicar } from '@/Pages/Loja/Repasses/_components/explicar';

/** Respostas do servidor, na ordem dos pedidos. */
const responde = (...corpos: unknown[]) => {
  let n = 0;
  const f = vi.fn((_u: string, _o?: RequestInit) => { const c = corpos[Math.min(n++, corpos.length - 1)] as { status?: number }; const status = c?.status ?? 200; return Promise.resolve({ ok: status < 400, status, json: () => Promise.resolve(c) }); });
  vi.stubGlobal('fetch', f);
  return f;
};
const corpo = (f: ReturnType<typeof responde>, i: number) => JSON.parse(f.mock.calls[i]![1]?.body as string);
const escreve = (rotulo: string | RegExp, valor: string) => { const c = screen.getByLabelText(rotulo); fireEvent.change(c, { target: { value: valor } }); fireEvent.blur(c); };
const botao = (nome: string | RegExp) => screen.getByRole('button', { name: nome }) as HTMLButtonElement;
afterEach(() => { cleanup(); vi.unstubAllGlobals(); reload.mockReset(); visit.mockReset(); });

describe('Link da vendedora', () => {
  it('UC-LPED-04 · cria e troca o link, e a mensagem colada já vem com a vendedora', async () => {
    const f = responde({ vendedoras: [{ id: 5, nome: 'Ana', codigo: null }], catalogos: [{ id: 2, nome: 'Centro', url: 'https://loja.test/catalogue/9/2' }], comissao: true }, { codigo: 'ABCD2345' });
    render(<LinksDasVendedoras onFechar={vi.fn()} />);
    fireEvent.click(await screen.findByRole('button', { name: 'Criar link de Ana' }));
    await waitFor(() => expect((screen.getByLabelText('Link de Ana') as HTMLInputElement).value).toBe('https://loja.test/catalogue/9/2?v=ABCD2345'));
    fireEvent.click(botao('Trocar link de Ana'));
    expect(f).toHaveBeenCalledTimes(2); // só troca depois de confirmar
    fireEvent.click(botao('Trocar mesmo assim'));
    await waitFor(() => expect(f.mock.calls[2]![0]).toBe('/loja/pedidos/links/5'));
    cleanup();

    const g = responde({ vendedora_id: 5, pecas: [{ variation_id: 31, nome: 'Blusa — P', quantidade: 2, preco: 80, estoque: 5 }] }, { id: 7, numero: 'RS-7' });
    render(<NovoPedido aberto origem="whatsapp" origens={{ whatsapp: 'WhatsApp', catalogo: 'Catálogo' }} formas={{ pix: 'Pix' }} formasDoSinal={{ pix: 'Pix' }} locais={[{ id: 2, nome: 'Centro' }]} vendedoras={[{ id: 5, nome: 'Ana' }]}
      prazoPadrao="2026-12-31" hoje="2026-12-24" cliente={{ id: 3, nome: 'Bia' }} onFechar={vi.fn()} onFeito={vi.fn()} />);
    escreve('Colar a mensagem do cliente', 'Atendimento: ABCD2345');
    fireEvent.click(botao('Achar as peças'));
    expect(await screen.findByText(/Pedido pelo link de Ana/)).toBeTruthy();
    fireEvent.click(botao('Criar pedido'));
    await waitFor(() => expect(g).toHaveBeenCalledTimes(2));
    expect(corpo(g, 1)).toMatchObject({ vendedora_id: 5, origem: 'catalogo' });
  });
});

describe('Repasse do marketplace', () => {
  it('UC-LREPA-01 · sem as colunas obrigatórias não importa; com elas, envia a escolha', async () => {
    const lido = { linha: 3, titulos: ['Pedido', 'Venda', 'Líquido'], exemplos: [['1', '10', '8']], colunas: { pedido: 'Pedido', bruto: 'Venda', liquido: 'Líquido' } };
    const f = responde(lido, { novas: 6, repetidas: 0, recusadas: [{ linha: 10, motivo: 'Sem número do pedido.' }] });
    const feito = vi.fn();
    render(<ImportarExtrato canal="mercado_livre" nomeDoCanal="Mercado Livre" campos={{ pedido: 'Número do pedido', bruto: 'Valor da venda', liquido: 'Valor repassado', frete: 'Frete' }} obrigatorios={['pedido', 'bruto', 'liquido']} onFechar={vi.fn()} onFeito={feito} />);
    fireEvent.change(screen.getByLabelText('Arquivo do extrato'), { target: { files: [new File(['x'], 'e.csv')] } });
    fireEvent.click(await screen.findByRole('button', { name: 'Importar' }));
    await waitFor(() => expect(feito).toHaveBeenCalled());
    const enviado = f.mock.calls[1]![1]!.body as unknown as FormData;
    expect([enviado.get('linha'), enviado.get('colunas[bruto]'), enviado.get('colunas[frete]')]).toEqual(['3', 'Venda', null]);
    expect(screen.getByText('6 linhas entraram.')).toBeTruthy();
    cleanup();

    responde({ ...lido, colunas: { pedido: 'Pedido' } });
    render(<ImportarExtrato canal="shopee" nomeDoCanal="Shopee" campos={{ pedido: 'Pedido', bruto: 'Venda' }} obrigatorios={['pedido', 'bruto']} onFechar={vi.fn()} onFeito={vi.fn()} />);
    fireEvent.change(screen.getByLabelText('Arquivo do extrato'), { target: { files: [new File(['x'], 'e.csv')] } });
    expect(((await screen.findByRole('button', { name: 'Importar' })) as HTMLButtonElement).disabled).toBe(true);
  });

  it('UC-LREPA-02 · cada situação vira uma frase', () => {
    const l = { pedido: '1', venda_id: 1, numero: 'V1', dia: '2026-11-01', vendido: 100, devolvido: 0, bruto: 100, comissao: 21, comissao_certa: 18, comissao_dif: 3, frete: 0, liquido: 79, outros: 0, pago_em: null, situacao: 'comissao', diferenca: 3 };
    const limpa = (s: string) => s.replace(/\u00a0/g, ' ');
    expect(limpa(explicar(l))).toBe('Cobraram R$ 21,00 e o combinado dá R$ 18,00: R$ 3,00 a mais.');
    expect(explicar({ ...l, situacao: 'nao_pago' })).toBe('Vendido em 01/11/2026 e sem repasse no extrato.');
    expect(limpa(explicar({ ...l, situacao: 'devolvido', liquido: 73.2 }))).toContain('o canal deixou R$ 73,20');
  });
});

describe('Leitora de RFID', () => {
  it('UC-VLOJ-566 · mostra o que contou e o que já tinha lido, e liga as desconhecidas contando em seguida', async () => {
    const vazio = { contadas: 0, repetidas: 0, pecas: [], fora_do_setor: [], desconhecidas: [] };
    const f = responde({ leitura: { ...vazio, contadas: 2, repetidas: 1, desconhecidas: ['AAAA0000AAAA0000'] } }, { status: 422, mensagem: '1 destas etiquetas já é de outra peça.' }, { ligadas: 1, nome: 'Blusa P' }, { leitura: { ...vazio, contadas: 1 } });
    const contou = vi.fn();
    render(<LeituraRfid url="/estoque/contagens/4" onContou={contou} />);
    escreve('Etiquetas lidas', 'x');
    fireEvent.click(botao('Contar etiquetas'));
    expect(await screen.findByText('2 peças contadas, 1 etiqueta já tinha sido lida.')).toBeTruthy();
    escreve('São todas da mesma peça? Código dela', 'BL-P');
    fireEvent.click(botao('Ligar e contar'));
    fireEvent.click(await screen.findByRole('button', { name: 'Passar para esta peça mesmo assim' }));
    await waitFor(() => expect(contou).toHaveBeenCalledTimes(2));
    expect([corpo(f, 1).trocar, corpo(f, 2)]).toEqual([false, { texto: 'AAAA0000AAAA0000', codigo: 'BL-P', trocar: true }]);
    expect(f.mock.calls[3]![0]).toBe('/estoque/contagens/4/rfid');
  });
});

describe('Entradas e conversão', () => {
  const props: EntradasProps = { loja: 4, lojas: { 4: 'Centro' }, de: '2026-12-23', ate: '2026-12-23', dia: '2026-12-23', digitar: { loja: 4, horas: { 10: 20, 23: 2 } },
    painel: { horas: [{ hora: 10, entradas: 20, vendas: 4, valor: 400, conversao: 20 }], lojas: [], total: { entradas: 20, vendas: 4, valor: 400, conversao: 20 }, vendas_sem_contagem: 1 } };

  it('UC-LENTR-01 · grava o dia: a hora vazia vai sem número', async () => {
    expect(horasDoDia({ 23: 2 }).slice(-2)).toEqual([21, 23]);
    const f = responde({ gravadas: 1 });
    render(<Entradas {...props} />);
    escreve('10h', '25');
    fireEvent.click(botao('Gravar o dia'));
    await waitFor(() => expect(reload).toHaveBeenCalled());
    const { horas, ...resto } = corpo(f, 0) as { horas: { hora: number; entradas: number | null }[]; loja: number; dia: string };
    expect(resto).toEqual({ loja: 4, dia: '2026-12-23' });
    expect([horas.find((h) => h.hora === 10), horas.find((h) => h.hora === 11)]).toEqual([{ hora: 10, entradas: 25 }, { hora: 11, entradas: null }]);
  });

  it('UC-LENTR-02 · mais venda do que entrada pede conferência', () => {
    render(<Entradas {...props} painel={{ ...props.painel, total: { entradas: 3, vendas: 4, valor: 400, conversao: 133.3 } }} />);
    expect(screen.getByRole('alert').textContent).toContain('mais venda do que gente entrando');
    expect(screen.getByText(/1 venda ficou fora da conta/)).toBeTruthy();
  });
});

describe('Confecção e facção', () => {
  const ordem: OrdemDetalhe = { id: 8, situacao: 'na_faccao', observacao: null, retornos: [],
    itens: [{ id: 1, nome: 'M', quantidade: 10, voltou: 0, perdida: 0, resta: 10, mao_de_obra: 8 }, { id: 2, nome: 'GG', quantidade: 5, voltou: 5, perdida: 0, resta: 0, mao_de_obra: 8 }],
    materiais: [{ variation_id: 90, nome: 'Malha', unidade: 'm', saldo: 15, quantidade: 25, com_a_faccao: 25, custo: 250 }] };
  const props = { titulo: 'Camiseta', faccao: 'Costura Fictícia', situacoes: { na_faccao: 'Na facção', rascunho: 'Ainda aqui' }, onFechar: vi.fn() };

  it('UC-LFACC-01 · diz quanto entra e quanto vai pagar, e a perdida não é paga', async () => {
    expect(maoDeObra(ordem.itens, { 1: { boas: 3, perdidas: 2 } })).toBe(24);
    const f = responde({ boas: 6, valor: 48, encerrada: false });
    const mudou = vi.fn();
    render(<OrdemAberta ordem={ordem} {...props} onMudou={mudou} />);
    escreve('Boas', '6');
    escreve('Perdidas', '1');
    expect(screen.getByText(/Entram 6 peças no estoque/).textContent).toMatch(/48,00 a pagar/);
    fireEvent.click(botao('Gravar o retorno'));
    await waitFor(() => expect(mudou).toHaveBeenCalled());
    expect(corpo(f, 0)).toMatchObject({ pecas: [{ item_id: 1, boas: 6, perdidas: 1 }] });
    expect(corpo(f, 0).chave).toBeTruthy();
  });

  it('UC-LFACC-02 · não grava mais do que falta voltar', () => {
    render(<OrdemAberta ordem={ordem} {...props} onMudou={vi.fn()} />);
    escreve('Boas', '11');
    expect(screen.getByRole('alert').textContent).toContain('mais peças do que falta voltar');
    expect(botao('Gravar o retorno').disabled).toBe(true);
  });

  it('UC-LFACC-03 · sem tecido em casa, diz o que falta e não manda', () => {
    render(<OrdemAberta ordem={{ ...ordem, situacao: 'rascunho' }} {...props} onMudou={vi.fn()} />);
    expect(screen.getByRole('alert').textContent).toBe('Falta no estoque: Malha.');
    expect(botao('Mandar para a facção').disabled).toBe(true);
    escreve('Quanto de Malha vai', '15');
    expect(botao('Mandar para a facção').disabled).toBe(false);
  });
});
