/**
 * "Jana sugere" na gaveta da NF-e: o que fazer quando a SEFAZ não aceitou a nota.
 *
 * @covers-us UC-FNFE-95
 *
 * O texto segue a tabela oficial de códigos da SEFAZ (a mesma do selo). Até 2026-12-18 o 220 mandava
 * inutilizar e retransmitir, o 691 falava em NCM e o 778 em CST/CFOP, e todos os botões ficavam
 * desligados. O lado servidor (cliente da venda só em nota recusada, canal liberado, escopo da empresa)
 * está em `Modules/Fiscal/Tests/Feature/NotaDetalheGavetaTest.php`.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, within } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  // O FxShell lê o menu (`shell.menu`) para decidir a aba do DAS; sem menu, ela não aparece.
  usePage: () => ({ props: {} }),
  Link: ({ children }: { children: React.ReactNode }) => <a href="#">{children}</a>,
  router: { visit: vi.fn(), get: vi.fn(), post: vi.fn() },
}));

import NotaDrawer from '@/Pages/Fiscal/_components/NotaDrawer';
import { mensagemAoCliente, pendenciaDenegacao, sugestaoSefaz } from '@/Pages/Fiscal/_lib/jana-sugere';

const base = {
  id: 42, num: 7, serie: 1, modelo: 55, key: null, value: 84.8,
  emittedAtIso: new Date(Date.now() - 36e5).toISOString(), when: null, transactionId: 9,
  dest: 'CLIENTE', cnpj: null, cpf: null, uf: 'SC', items: 2, cancelavel: false,
};
const codes = {};
const cliente = { id: 31, nome: 'Gráfica Exemplo', telefone: '(48) 99999-0000', email: 'compras@exemplo.test' };
const detalhe = {
  itens: [
    { nome: 'Camiseta lisa', codigo: 'CAM-01', qtd: 2, unidade: 'UN', valor: 59.8, produtoId: 501 },
    { nome: 'Boné', codigo: 'BON-02', qtd: 1, unidade: 'PC', valor: 25, produtoId: 502 },
  ],
  itensOrigem: 'venda', eventos: [], auditoria: [], cliente,
};

const responde = (corpo: unknown) => vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: true, status: 200, json: () => Promise.resolve(corpo) }));

const abrir = (nota: Record<string, unknown>) =>
  render(<NotaDrawer nota={{ ...base, ...nota } as never} sefazCodes={codes as never} onClose={() => {}} />);

const quadro = () => screen.getByText(/^Jana sugere · SEFAZ/).closest('.fx-action-card') as HTMLElement;

afterEach(() => vi.unstubAllGlobals());

describe('UC-FNFE-95 · o texto segue a tabela oficial da SEFAZ', () => {
  it('778 é NCM inexistente, 539 é número duplicado e 691 é contingência EPEC', () => {
    expect(sugestaoSefaz(778, null)?.titulo).toMatch(/NCM/);
    expect(sugestaoSefaz(778, null)?.passos.join(' ')).not.toMatch(/CST|CFOP/);
    expect(sugestaoSefaz(539, null)?.titulo).toMatch(/mesmo número|este número/);
    expect(sugestaoSefaz(691, null)?.titulo).toMatch(/EPEC/);
    expect(sugestaoSefaz(691, null)?.passos.join(' ')).not.toMatch(/NCM/);
  });

  it('220 não tem sugestão: é recusa de cancelamento, fica no evento, e nunca manda inutilizar', () => {
    expect(sugestaoSefaz(220, null)).toBeNull();
  });

  it('709 e 716 são campos que o sistema preenche: manda retransmitir, não corrigir a venda', () => {
    for (const codigo of [709, 716]) {
      const s = sugestaoSefaz(codigo, null, 65);
      expect(s?.acoes).toEqual(['retransmitir']);
      expect(s?.passos.join(' ')).toMatch(/não há nada para corrigir na venda/);
    }
    expect(sugestaoSefaz(709, null, 65)?.titulo).toMatch(/formato de impressão/);
    expect(sugestaoSefaz(716, null, 65)?.titulo).toMatch(/consumidor final/);
  });

  it('781 na NFC-e é habilitação da empresa; na NF-e, que não depende dela, não manda pedir habilitação', () => {
    const nfce = sugestaoSefaz(781, null, 65);
    expect(nfce?.titulo).toMatch(/não está habilitada/);
    expect(nfce?.passos.join(' ')).toMatch(/contador/);
    expect(nfce?.passosComVenda?.join(' ')).toMatch(/Retransmita só depois de habilitada/);

    const nfe = sugestaoSefaz(781, null, 55);
    expect(nfe?.titulo).toMatch(/esta nota é NF-e/);
    expect(nfe?.passos.join(' ')).not.toMatch(/contador/);
  });

  it('denegada diz de quem é a pendência: 301 a empresa, 302 e 303 o cliente, 110 pelo texto', () => {
    expect(pendenciaDenegacao(301, null)).toBe('empresa');
    expect(pendenciaDenegacao(302, null)).toBe('cliente');
    expect(pendenciaDenegacao(303, null)).toBe('cliente');
    expect(pendenciaDenegacao(110, 'Uso Denegado: Irregularidade fiscal do destinatário')).toBe('cliente');
    expect(pendenciaDenegacao(110, 'Uso Denegado')).toBe('indefinida');
    expect(sugestaoSefaz(301, null)?.acoes).toEqual([]);
    expect(sugestaoSefaz(301, null)?.passos.join(' ')).toMatch(/contador/);
    expect(sugestaoSefaz(302, null)?.passos.join(' ')).toMatch(/número fica usado/);
  });

  it('a mensagem ao cliente diz o que houve e o que ele precisa fazer, sem jargão de código', () => {
    const texto = mensagemAoCliente('Gráfica Exemplo', 'Uso Denegado: Irregularidade fiscal do destinatário');
    expect(texto).toMatch(/^Olá, Gráfica Exemplo\./);
    expect(texto).toMatch(/negou a emissão por uma pendência no cadastro fiscal/);
    expect(texto).toMatch(/contador/);
    expect(texto).not.toMatch(/cstat|302/i);
  });
});

describe('UC-FNFE-95 · os botões fazem alguma coisa', () => {
  it('nenhum botão desligado nem "Marcar como bloqueada"; o texto antigo do 778 sumiu', async () => {
    responde(detalhe);
    abrir({ status: 'rejeitada', cstat: 778, motivo: 'Rejeição: Informado NCM inexistente [nItem:2]' });

    await screen.findByRole('link', { name: /Abrir o produto/ });
    const card = quadro();
    expect(within(card).queryByText(/Marcar como bloqueada|Ação em PR seguinte|CST\/CFOP/)).toBeNull();
    expect(card.querySelector('button[disabled]')).toBeNull();
  });

  it('778 abre o produto do item que a SEFAZ apontou e retransmite pela ação da gaveta', async () => {
    responde(detalhe);
    abrir({ status: 'rejeitada', cstat: 778, motivo: 'Rejeição: Informado NCM inexistente [nItem:2]' });

    const link = await screen.findByRole('link', { name: 'Abrir o produto Boné' });
    expect(link.getAttribute('href')).toBe('/products/502/edit');

    fireEvent.click(within(quadro()).getByRole('button', { name: 'Retransmitir' }));
    expect(await screen.findByRole('dialog', { name: 'Confirmar retransmissão' })).toBeTruthy();
  });

  it('302 avisa o cliente por WhatsApp e por e-mail com a mensagem pronta, e abre o cadastro dele', async () => {
    responde(detalhe);
    const motivo = 'Uso Denegado: Irregularidade fiscal do destinatário';
    abrir({ status: 'denegada', cstat: 302, motivo });

    const whats = await screen.findByRole('link', { name: 'Avisar por WhatsApp' });
    const esperado = mensagemAoCliente('Gráfica Exemplo', motivo);
    expect(whats.getAttribute('href')).toBe(`https://wa.me/5548999990000?text=${encodeURIComponent(esperado)}`);
    expect(whats.getAttribute('target')).toBe('_blank');

    const email = screen.getByRole('link', { name: 'Avisar por e-mail' }).getAttribute('href') ?? '';
    expect(email.startsWith('mailto:compras@exemplo.test?subject=')).toBe(true);
    expect(email).toContain(`body=${encodeURIComponent(esperado)}`);

    expect(screen.getByRole('link', { name: 'Abrir cadastro do cliente' }).getAttribute('href')).toBe('/contacts/31');
    expect(within(quadro()).queryByRole('button', { name: 'Retransmitir' })).toBeNull();
  });

  it('cliente sem celular nem e-mail liberado: sem link de aviso, e a gaveta diz por quê', async () => {
    responde({ ...detalhe, cliente: { ...cliente, telefone: null, email: null } });
    abrir({ status: 'denegada', cstat: 302, motivo: 'Uso Denegado: Irregularidade fiscal do destinatário' });

    expect(await screen.findByText('O cliente não tem celular nem e-mail liberado para aviso no cadastro.')).toBeTruthy();
    expect(screen.queryByRole('link', { name: /Avisar por/ })).toBeNull();
  });

  it('301 é da empresa: manda falar com o contador e não oferece aviso ao cliente', async () => {
    responde(detalhe);
    abrir({ status: 'denegada', cstat: 301, motivo: 'Uso Denegado: Irregularidade fiscal do emitente' });

    await screen.findByRole('heading', { name: 'Itens' });
    const card = quadro();
    expect(within(card).getByText(/Fale com o contador/)).toBeTruthy();
    expect(within(card).queryByRole('link')).toBeNull();
    expect(within(card).queryByRole('button')).toBeNull();
  });

  it('781 na NFC-e abre a venda na aba Fiscal, onde ficam os botões de emissão, e ainda deixa retransmitir', async () => {
    responde(detalhe);
    abrir({ status: 'rejeitada', cstat: 781, modelo: 65, motivo: 'Rejeição: Emissor não habilitado para emissão da NFC-e' });

    await screen.findByRole('heading', { name: 'Itens' });
    const card = quadro();
    expect(within(card).getByRole('link', { name: 'Abrir a venda' }).getAttribute('href')).toBe('/sells?open=9&aba=fiscal');
    expect(within(card).getByRole('button', { name: 'Retransmitir' })).toBeTruthy();
  });

  it('nota sem venda ligada: nenhum "Retransmitir" na gaveta, porque o servidor recusa, e o quadro diz por quê', async () => {
    responde({ ...detalhe, cliente: null });
    abrir({ status: 'rejeitada', cstat: 781, modelo: 55, transactionId: null, motivo: 'Rejeição: Emissor não habilitado para emissão da NFC-e' });

    expect(await screen.findByText(/não está ligada a uma venda/)).toBeTruthy();
    expect(within(quadro()).queryByText(/^Retransmita/)).toBeNull();
    expect(screen.queryByRole('button', { name: 'Retransmitir' })).toBeNull();
  });

  it('nota autorizada não mostra a sugestão', async () => {
    responde({ ...detalhe, cliente: null });
    abrir({ status: 'autorizada', cstat: 100, motivo: 'Autorizado o uso da NF-e' });

    await screen.findByRole('heading', { name: 'Itens' });
    expect(screen.queryByText(/^Jana sugere/)).toBeNull();
  });
});
