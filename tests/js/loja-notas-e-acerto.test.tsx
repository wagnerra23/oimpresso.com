/** Nota da condicional, notas de transferência, notas a transmitir e acerto entre lojas: o que é da tela. Servidor: UC-VLOJ-650 a 679. */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const reload = vi.fn();
const visit = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null, Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
  router: { reload: (...a: unknown[]) => reload(...a), get: (...a: unknown[]) => visit(...a) }, usePage: () => ({ props: {}, url: '/vendas/condicionais' }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/Pages/Fiscal/_components/FxShell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));

import Rascunhos, { type NotaAberta } from '@/Pages/Fiscal/Rascunhos';
import AcertoEntreLojas, { type AcertoProps } from '@/Pages/Loja/AcertoEntreLojas/Index';
import NotasDeTransferencia, { type Transferencia } from '@/Pages/Loja/NotasDeTransferencia/Index';
import Recebimento from '@/Pages/Loja/Recebimento/Index';
import type { Nota } from '@/Pages/Loja/_shared/nota';
import ConsignacaoIndex from '@/Pages/Sells/Consignacao/Index';

const responde = (...corpos: unknown[]) => {
  let n = 0;
  const f = vi.fn((_u: string, _o?: RequestInit) => { const c = corpos[Math.min(n++, corpos.length - 1)] as { status?: number }; const status = typeof c?.status === 'number' ? c.status : 200; return Promise.resolve({ ok: status < 400, status, json: () => Promise.resolve(c) }); });
  vi.stubGlobal('fetch', f);
  return f;
};
const corpo = (f: ReturnType<typeof responde>, i: number) => JSON.parse(f.mock.calls[i]![1]?.body as string);
const botao = (nome: string | RegExp) => screen.getByRole('button', { name: nome }) as HTMLButtonElement;
afterEach(() => { cleanup(); vi.unstubAllGlobals(); reload.mockReset(); visit.mockReset(); });

const nota = (m: Partial<Nota> = {}): Nota => ({ situacao: 'pronta', texto: 'Pronta para você transmitir no Fiscal.', numero: null, emitida_em: null, valor: 65, cfop: '5152', pendencias: [], avisos: [], conferencia: null, ...m });

describe('Notas de transferência', () => {
  const t = (m: Partial<Transferencia>): Transferencia => ({ id: 1, ref: 'TR-1', data: '2026-12-20', chegou: false, origem: 'Loja A', cnpj_origem: '11.222.333/0002-62', destino: 'Loja B', cnpj_destino: '11.222.333/0003-43', nota: nota(), ...m }); // pii-allowlist (documento fictício)

  it('UC-NTRAN-01 · mostra a nota de cada uma, o que falta e por que não tem; só oferece preparar onde adianta', async () => {
    const f = responde({ nota: nota() });
    render(<NotasDeTransferencia filtros={{ de: '2026-11-25', ate: '2026-12-25' }} podePreparar verCusto abrirFiscal transferencias={[
      t({}), t({ id: 2, ref: 'TR-2', nota: null }), t({ id: 3, ref: 'TR-3', nota: nota({ situacao: 'fora', texto: 'As lojas são de empresas diferentes', valor: null, cfop: null }) }),
      t({ id: 4, ref: 'TR-4', chegou: true, nota: nota({ situacao: 'emitida', conferencia: { na_nota: 6, chegou: 5, contada: true, diferencas: [{ peca: 'Blusa P', na_nota: 4, chegou: 3 }] } }) }),
      t({ id: 5, ref: 'TR-5', nota: nota({ situacao: 'incompleta', pendencias: ['Blusa P está sem NCM.'] }) })]} />);
    expect(screen.getAllByRole('button').map((b) => b.getAttribute('aria-label')).filter(Boolean)).toEqual(['Preparar a nota de TR-2', 'Preparar a nota de TR-5']);
    expect(document.body.textContent).toContain('Não confere com a nota: Blusa P, 4 na nota e 3 na contagem.');
    expect(screen.getAllByText(/CFOP 5\.152, R\$\s65,00/).length).toBeGreaterThan(0);
    expect(screen.getByText('Blusa P está sem NCM.')).toBeTruthy();
    fireEvent.click(botao('Preparar a nota de TR-2'));
    await waitFor(() => expect(reload).toHaveBeenCalled());
    expect(f.mock.calls[0]![0]).toBe('/loja/notas-de-transferencia/2');
  });

  it('UC-NTRAN-02 · quem não vê custo não vê o valor da nota; sem a permissão do Fiscal, sem o atalho', () => {
    render(<NotasDeTransferencia filtros={{ de: '2026-11-25', ate: '2026-12-25' }} podePreparar={false} verCusto={false} abrirFiscal={false} transferencias={[t({ nota: null }), t({ id: 2 })]} />);
    expect(document.body.textContent).not.toContain('65,00');
    expect(screen.queryByText('Notas a transmitir')).toBeNull();
    expect(screen.queryByRole('button', { name: /Preparar/ })).toBeNull();
  });

  it('UC-RECEL-02 · quem conta vê a nota, e o resultado da conferência fica na tela', async () => {
    responde({ recebidas: 3, faltas: 1, nota: 'Não confere com a nota: Blusa P: a nota diz 4 e chegaram 3.' });
    render(<Recebimento faltas={[]} motivos={{}} podeDecidir={false} chegando={[{ id: 9, ref: 'TR-9', data: '2026-12-20', origem: 'Loja A', destino: 'Loja B', nota: nota(),
      linhas: [{ linha: 5, produto: 'Blusa', grade: 'P', sku: 'BL-P', enviada: 4 }] as never }]} />);
    fireEvent.click(botao('Contar TR-9'));
    expect(screen.getByText('Nota desta transferência')).toBeTruthy();
    fireEvent.change(screen.getByLabelText(/Blusa P/), { target: { value: '3' } });
    fireEvent.click(botao('Receber'));
    expect(await screen.findByText(/a nota diz 4 e chegaram 3/)).toBeTruthy();
  });
});

describe('Nota da condicional', () => {
  const tela = (fiscal: unknown, extra: Record<string, unknown> = {}) => ({
    filtros: { estado: 'aberta', q: '' }, abas: [], kpis: { abertas: 1, revendedores: 1, unidades_em_poder: 4, valor_em_poder: 320, acertado_mes: 0 }, tipo: 'condicional' as const,
    remessas: { data: [], current_page: 1, last_page: 1, per_page: 25, total: 0, from: null, to: null, links: [] } as never, locais: [], permissions: { criar: true, cancelar: true },
    detalhe: { remessa: { id: 7, numero: 'CD-0007', estado: 'aberta', revendedor: 'Ana Fictícia', contact_id: 3, rota: null, com_nota: false, local: 'Loja A', location_id: 1, saida_em: '2026-12-20', observacao: null, encerrada_em: null, pode_cancelar: true },
      itens: [], acertos: [], ...(fiscal ? { fiscal } : {}) }, ...extra,
  } as never);

  it('UC-CONS-05 · a gaveta mostra a nota da saída e a do acerto; a que falta se prepara ali; sem a chave, nada muda', async () => {
    const f = responde({ notas: [] });
    const { rerender } = render(<ConsignacaoIndex {...tela({ prazo: { ate: '2027-02-18', dias: 55, texto: 'O ICMS fica suspenso até 18/02/2027 (55 dias).' }, abrir: true,
      notas: [{ nome: 'Nota da saída', ...nota({ cfop: '5912', valor: 320 }) }, { nome: 'Nota do que voltou (AC-1)', ...nota({ situacao: 'incompleta', cfop: '1913', pendencias: ['Transmita antes a nota da saída: a de volta cita a chave dela.'] }) }] })} />);
    expect(screen.getByText('O ICMS fica suspenso até 18/02/2027 (55 dias).')).toBeTruthy();
    expect(screen.getByText(/CFOP 5\.912/)).toBeTruthy();
    expect(screen.getByText('Transmita antes a nota da saída: a de volta cita a chave dela.')).toBeTruthy();
    fireEvent.click(botao('Preparar nota'));
    await waitFor(() => expect(reload).toHaveBeenCalled());
    expect(f.mock.calls[0]![0]).toBe('/vendas/condicionais/7/nota');
    rerender(<ConsignacaoIndex {...tela(null)} />);
    expect(screen.queryByText('Nota fiscal')).toBeNull();
  });

  it('UC-CONS-06 · a lista avisa a condicional perto dos 60 dias, e abre ela', () => {
    render(<ConsignacaoIndex {...tela(null, { detalhe: null, notasVencendo: [{ id: 7, numero: 'CD-0007', cliente: 'Ana Fictícia', ate: '2026-12-28', dias: 3, texto: 'O ICMS fica suspenso até 28/12/2026 (3 dias).' }] })} />);
    fireEvent.click(botao('Abrir CD-0007'));
    expect(visit.mock.calls[0]![1]).toMatchObject({ ver: 7 });
  });
});

describe('Notas a transmitir', () => {
  const lista = [{ id: 3, titulo: 'Transferência TR-1', tipo: 'transferencia', cfop: '6152', valor: 65, pendencias: [], criado_em: '2026-12-20' }];
  const aberta: NotaAberta = { id: 3, titulo: 'Transferência TR-1', natureza: 'TRANSFERENCIA', cfop: '6152', destinatario: 'Loja B', valor: 65, icms: 0, texto: 'LC 87/1996', pendencias: [], avisos: ['Confira com o contador.'],
    podeLevarCredito: true, levarCredito: false, itens: [{ nome: 'Blusa P', sku: 'BL-P', ncm: '61091000', quantidade: 4, unitario: 10, total: 40, icms: 0 }] };

  it('UC-FRASC-01 · abrir e conferir não transmite; só o segundo clique manda', async () => {
    const f = responde(aberta, { numero: 91, status: 'autorizada' });
    render(<Rascunhos rascunhos={lista} podeTransmitir />);
    fireEvent.click(botao('Conferir Transferência TR-1'));
    fireEvent.click(await screen.findByRole('button', { name: 'Transmitir' }));
    expect(screen.getByText(/com valor fiscal/)).toBeTruthy();
    expect(f).toHaveBeenCalledTimes(1);
    fireEvent.click(botao('Confirmar e transmitir'));
    expect(await screen.findByText('Nota 91 autorizada.')).toBeTruthy();
    expect(f.mock.calls[1]![0]).toBe('/fiscal/rascunhos/3/transmitir');
  });

  it('UC-FRASC-02 · com pendência não transmite; quem só vê não tem os botões; o crédito do ICMS é escolha', async () => {
    const f = responde({ ...aberta, pendencias: ['Falta a inscrição estadual.'] }, { ...aberta, levarCredito: true, icms: 7.8 });
    render(<Rascunhos rascunhos={lista} podeTransmitir />);
    fireEvent.click(botao('Conferir Transferência TR-1'));
    expect(((await screen.findByRole('button', { name: 'Transmitir' })) as HTMLButtonElement).disabled).toBe(true);
    fireEvent.click(screen.getByLabelText('Levar o crédito do ICMS para a outra loja'));
    expect(await screen.findByText(/R\$\s7,80/)).toBeTruthy();
    expect(corpo(f, 1)).toEqual({ levar: true });
    cleanup();
    responde(aberta);
    render(<Rascunhos rascunhos={lista} podeTransmitir={false} />);
    fireEvent.click(botao('Conferir Transferência TR-1'));
    await screen.findByText('Confira com o contador.');
    expect(screen.queryByRole('button', { name: /Transmitir|Descartar/ })).toBeNull();
  });
});

describe('Acerto entre lojas', () => {
  const props = (m: Partial<AcertoProps> = {}): AcertoProps => ({
    filtros: { de: '2026-12-01', ate: '2026-12-25', ver: null, mesmo_cnpj: false }, inicioFixo: false, hoje: '2026-12-25', aberto: true, podeAcertar: true, fechar: { operacoes: 2, movimentado: 130 },
    acertos: [{ id: 8, de: '2026-11-01', ate: '2026-11-30', quem: 'Bia', quando: '2026-12-01', operacoes: 4, desfaz: true }, { id: 7, de: '2026-10-01', ate: '2026-10-31', quem: null, quando: '2026-11-01', operacoes: 1, desfaz: false }],
    resumo: { pares: [{ id: 'x|y', deve: 'Loja A', recebe: 'Loja B', valor: 30, linhas: [{ tipo: 'troca', dia: '2026-12-20', documento: 'Crédito pela troca da venda 10', deve: 'Loja A', recebe: 'Loja B', valor: 80, depois: false },
      { tipo: 'credito', dia: '2026-12-21', documento: 'Crédito usado na venda 11', deve: 'Loja B', recebe: 'Loja A', valor: 50, depois: true }] }],
      lojas: [{ nome: 'Loja B', cnpj: '11.222.333/0003-43', saldo: 30 }, { nome: 'Loja A', cnpj: '11.222.333/0002-62', saldo: -30 }], soma: 0, escondidas: 1, umCnpjSo: false, tipos: { troca: 'Troca ou devolução', credito: 'Crédito de troca usado' } }, ...m }); // pii-allowlist (documento fictício)

  it('UC-ACELJ-01 · acertar mostra o que vai fechar, pede confirmação e manda os números que a pessoa viu', async () => {
    const f = responde({ id: 9 });
    render(<AcertoEntreLojas {...props()} />);
    expect(document.body.textContent).toContain('Loja A deve a Loja B');
    expect(screen.getByText('Chegou depois do acerto')).toBeTruthy();
    expect(screen.getByText(/1 operação entre lojas do mesmo CNPJ não aparece/)).toBeTruthy();
    fireEvent.click(botao('Acertar'));
    expect(screen.getByText(/Fecha 2 operações até 25\/12\/2026, de todas as lojas, R\$\s130,00 no total/)).toBeTruthy();
    expect(f).not.toHaveBeenCalled();
    fireEvent.click(botao('Confirmar acerto'));
    expect(await screen.findByText('Acertado até 25/12/2026.')).toBeTruthy();
    expect(corpo(f, 0)).toEqual({ de: '2026-12-01', ate: '2026-12-25', operacoes: 2, movimentado: 130 });
  });

  it('UC-ACELJ-02 · só o último se desfaz, com confirmação; quem não tem todas as lojas não fecha nem desfaz', async () => {
    const f = responde({ ok: true });
    render(<AcertoEntreLojas {...props()} />);
    expect(screen.getAllByRole('button', { name: /^Desfazer/ })).toHaveLength(1);
    fireEvent.click(botao('Desfazer o acerto até 30/11/2026'));
    fireEvent.click(botao('Confirmar'));
    expect(await screen.findByText(/Acerto desfeito/)).toBeTruthy();
    expect(f.mock.calls[0]![0]).toBe('/loja/acerto-entre-lojas/8/desfazer');
    expect(reload).toHaveBeenCalled();
    cleanup();
    // Vendo o próprio acerto: desfeito, a página dele não existe mais.
    render(<AcertoEntreLojas {...props({ aberto: false, fechar: null, filtros: { de: '2026-11-01', ate: '2026-11-30', ver: 8, mesmo_cnpj: false } })} />);
    fireEvent.click(botao('Desfazer o acerto até 30/11/2026'));
    fireEvent.click(botao('Confirmar'));
    await waitFor(() => expect(visit).toHaveBeenCalledWith('/loja/acerto-entre-lojas', {}, expect.anything()));
    cleanup();
    render(<AcertoEntreLojas {...props({ podeAcertar: false, fechar: null })} />);
    expect(screen.queryByRole('button', { name: /Acertar|Desfazer/ })).toBeNull();
    expect(screen.getByText(/Quem fecha o acerto/)).toBeTruthy();
  });

  it('UC-ACELJ-03 · recusa do servidor aparece; todas as lojas do mesmo CNPJ explicam a tela vazia', async () => {
    responde({ status: 422, message: 'Os números mudaram enquanto a tela estava aberta. Recarregue, confira e acerte de novo.' });
    render(<AcertoEntreLojas {...props()} />);
    fireEvent.click(botao('Acertar'));
    fireEvent.click(botao('Confirmar acerto'));
    expect((await screen.findByRole('alert')).textContent).toContain('números mudaram');
    cleanup();
    render(<AcertoEntreLojas {...props({ fechar: { operacoes: 0, movimentado: 0 }, resumo: { ...props().resumo, pares: [], lojas: [], umCnpjSo: true, escondidas: 0 } })} />);
    expect(screen.getByText(/Todas as lojas têm o mesmo CNPJ/)).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Acertar' })).toBeNull();
    fireEvent.click(screen.getByLabelText(/Mostrar cada loja/));
    expect(visit.mock.calls[0]![1]).toMatchObject({ mesmo_cnpj: 1 });
  });
});
