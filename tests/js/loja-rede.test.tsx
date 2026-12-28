// Rede de lojas, canais e salão: o que é da tela. A conta e as permissões ficam nos testes PHP (UC-VLOJ-400 a 447).
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';

const reload = vi.fn();
const visit = vi.fn();
vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { reload: (...a: unknown[]) => reload(...a), get: vi.fn(), visit: (...a: unknown[]) => visit(...a) }, usePage: () => ({ props: {} }), Link: 'a' }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: 'div' }));

import Canais from '@/Pages/Loja/Canais/Index';
import DevolucaoPeloCorreio from '@/Pages/Loja/DevolucaoPeloCorreio/Index';
import Fechamento from '@/Pages/Loja/Fechamento/Index';
import ForaDoPadrao from '@/Pages/Loja/ForaDoPadrao/Index';
import Recebimento from '@/Pages/Loja/Recebimento/Index';
import { faltaNaContagem } from '@/Pages/Loja/Recebimento/_components/contagem';
import Salao from '@/Pages/Loja/Salao/Index';
import SeparacaoIndex, { type Pedido, type Separacao } from '@/Pages/Loja/Separacao/Index';
import TrocaDeOutraLoja from '@/Pages/Loja/TrocaDeOutraLoja/Index';
import VendaDividida from '@/Pages/Loja/VendaDividida/Index';
import { faltaNaDivisao } from '@/Pages/Loja/VendaDividida/_components/divisao';

const responde = (corpo: unknown, status = 200) => {
  const f = vi.fn((_u: string, _o?: RequestInit) => Promise.resolve({ ok: status < 400, status, json: () => Promise.resolve(corpo) }));
  vi.stubGlobal('fetch', f);
  return f;
};
const mandou = (f: ReturnType<typeof responde>, i = 0) => ({ url: f.mock.calls[i]![0], corpo: JSON.parse((f.mock.calls[i]![1]?.body as string) ?? 'null') });
const escreve = (rotulo: string | RegExp, valor: string) => { const c = screen.getByLabelText(rotulo); fireEvent.change(c, { target: { value: valor } }); fireEvent.blur(c); };
const botao = (nome: string | RegExp) => screen.getByRole('button', { name: nome }) as HTMLButtonElement;
afterEach(() => { cleanup(); vi.unstubAllGlobals(); reload.mockReset(); visit.mockReset(); });

describe('Rede de lojas', () => {
  it('UC-RECEL-01 · só recebe depois de contar tudo, e diz quanto falta', async () => {
    const linhas = [{ linha: 7, produto: 'Blusa', grade: 'P', sku: 'B-P', enviada: 4 }];
    expect([faltaNaContagem(linhas, {}), faltaNaContagem(linhas, { 7: '5' }), faltaNaContagem(linhas, { 7: '3' })]).toEqual([null, null, 1]);
    const f = responde({ recebidas: 3, faltas: 1 });
    render(<Recebimento chegando={[{ id: 9, ref: 'T-9', data: '2026-12-24', origem: 'A', destino: 'B', linhas }]} faltas={[]} motivos={{}} podeDecidir={false} />);
    fireEvent.click(botao('Contar T-9'));
    expect(botao('Receber').disabled).toBe(true);
    escreve(/Blusa P/, '3');
    expect(screen.getByText(/Faltam 1: ficam anotadas/)).toBeTruthy();
    fireEvent.click(botao('Receber'));
    expect(await screen.findByText('T-9: 3 peças entraram no estoque e 1 ficaram como falta.')).toBeTruthy();
    expect(mandou(f)).toEqual({ url: '/loja/receber-transferencias/9', corpo: { linhas: [{ linha: 7, chegou: '3' }] } });
  });

  it('UC-TROUL-01 · acha a venda pelo número e abre a devolução dela; número errado mostra o motivo', async () => {
    responde({ message: 'Nenhuma venda com esse número.' }, 422);
    render(<TrocaDeOutraLoja />);
    escreve(/Número da venda/, ' 123 ');
    fireEvent.click(botao('Procurar'));
    expect((await screen.findByRole('alert')).textContent).toBe('Nenhuma venda com esse número.');
    const f = responde({ vendas: [{ id: 55, numero: '123', data: '2026-12-20', loja: 'Centro' }] });
    fireEvent.click(botao('Procurar'));
    fireEvent.click(await screen.findByRole('button', { name: 'Receber a troca da venda 123 de Centro' }));
    expect(mandou(f).corpo).toEqual({ numero: '123' });
    expect(visit).toHaveBeenCalledWith('/vendas/devolucoes/venda/55');
  });

  const separacao = (m: Partial<Separacao>): Separacao => ({ id: 3, origem: 'venda', situacao: 'pronta', modo: 'retirada', venda: '88', cliente: 'Ana', celular: null, endereco: null, loja_sai: 'B', loja_vendeu: 'A', minha: true, prazo: null,
    vencida: false, problema: null, devolvida: false, criada_em: '2026-12-24', recebido_por: null, contact_id: 1, itens: [{ variation_id: 1, produto: 'Blusa', grade: 'P', sku: 'B-P', quantidade: 1 }], aviso: 'Pronta' , ...m });
  const props = { lojas: { 1: 'A', 2: 'B' }, minhasLojas: [2], reserva: true };

  it('UC-SEPAL-01 · o pedido do site vai para a loja sugerida, que tem tudo', async () => {
    const f = responde({ ok: true });
    const pedido: Pedido = { id: 40, numero: 'W-1', data: '2026-12-24', cliente: 'Bia', canal: 'Site', frete: null, endereco: null, modo: 'retirada', itens: separacao({}).itens, lojas: [{ id: 2, nome: 'B', tem_tudo: true, sobra: 4 }, { id: 1, nome: 'A', tem_tudo: false, sobra: 0 }] };
    const { unmount } = render(<SeparacaoIndex {...props} fila={[]} pedidos={[pedido]} />);
    fireEvent.click(botao('Mandar o pedido W-1 para a loja'));
    await waitFor(() => expect(reload).toHaveBeenCalled());
    expect(mandou(f)).toEqual({ url: '/loja/separacao/pedidos/40', corpo: { loja: 2, modo: 'retirada' } });
    unmount();
    render(<SeparacaoIndex {...props} fila={[]} pedidos={[{ ...pedido, lojas: [pedido.lojas[1]!] }]} />);
    expect(screen.getByRole('alert').textContent).toContain('Nenhuma loja tem todas as peças');
    expect(botao('Mandar o pedido W-1 para a loja').disabled).toBe(true);
  });

  it('UC-SEPAL-02 · entregar pede quem recebeu, já com o nome da cliente; peça devolvida não se entrega', async () => {
    const f = responde({ ok: true });
    const { unmount } = render(<SeparacaoIndex {...props} fila={[separacao({})]} pedidos={null} />);
    fireEvent.click(botao('Entregar'));
    expect((screen.getByLabelText(/Nome de quem recebeu/) as HTMLInputElement).value).toBe('Ana');
    fireEvent.click(botao('Gravar'));
    await waitFor(() => expect(reload).toHaveBeenCalled());
    expect(mandou(f)).toEqual({ url: '/loja/separacao/3/entregar', corpo: { recebido_por: 'Ana' } });
    unmount();
    render(<SeparacaoIndex {...props} fila={[separacao({ devolvida: true })]} pedidos={null} />);
    expect(screen.queryByRole('button', { name: 'Entregar' })).toBeNull();
  });

  it('UC-FECHL-01 · com pendência, só fecha com o motivo escrito', async () => {
    const f = responde({ ok: true });
    render(<Fechamento dia="2026-12-24" hoje="2026-12-24" lojas={[{ id: 1, loja: 'Centro', vendas: 2, total: 150, recebido: 120, pendencias: [{ tipo: 'caixa', texto: 'Caixa aberto', valor: null, link: null }], fechado: null }]} />);
    expect(botao('Fechar o dia de Centro').disabled).toBe(true);
    escreve('Por que fechar com pendência', 'Fecha amanhã');
    fireEvent.click(botao('Fechar o dia de Centro'));
    await waitFor(() => expect(reload).toHaveBeenCalled());
    expect(mandou(f).corpo).toEqual({ loja: 1, dia: '2026-12-24', observacao: 'Fecha amanhã' });
  });

  it('UC-VDIVL-01 · mudar uma parte acerta a outra, mostra o valor de cada uma e só grava em 100%', async () => {
    expect([faltaNaDivisao([{ id: '1', pct: 33.33 }, { id: '2', pct: 66.67 }]), faltaNaDivisao([{ id: '1', pct: 60 }])]).toEqual([0, 40]);
    const f = responde({ ok: true });
    render(<VendaDividida mes="2026-12" busca="" cortou={false} vendedoras={[]} pessoas={[{ id: 1, nome: 'Ana' }, { id: 2, nome: 'Bia' }]}
      vendas={[{ id: 77, numero: '77', data: '2026-12-10', total: 200, loja: 'A', cliente: null, dividida: true, vendedoras: [{ id: 1, nome: 'Ana', pct: 50 }, { id: 2, nome: 'Bia', pct: 50 }] }]} />);
    fireEvent.click(botao('Dividir a venda 77'));
    escreve('Parte 1 em %', '70');
    expect(screen.getByRole('status').textContent).toMatch(/140,00 \+ R\$\s60,00/);
    fireEvent.click(botao('Gravar divisão'));
    await waitFor(() => expect(reload).toHaveBeenCalled());
    expect(mandou(f)).toEqual({ url: '/loja/vendas-divididas/77', corpo: { partes: [{ id: 1, pct: 70 }, { id: 2, pct: 30 }] } });
  });

  it('UC-FPADL-01 · o alerta diz contra quem saiu do padrão e abre as vendas do caso', async () => {
    const calma = { pct: 0, rede: 0, antes: null, casos: 0, alerta: null };
    const f = responde({ vendas: [{ id: 5, numero: '5', data: '2026-12-01', loja: 'A', valor: 100, detalhe: 'desconto de 20%' }] });
    render(<ForaDoPadrao de="2026-12-01" ate="2026-12-10" vezes={2} anterior={{ de: '2026-11-21', ate: '2026-11-30' }} lojas={[]}
      vendedoras={[{ id: 8, nome: 'Ana', vendas: 4, vendido: 340, alertas: 1, medidas: { desconto: { pct: 15, rede: 3, antes: null, casos: 3, alerta: 'rede' }, cancelamento: calma, devolucao: calma } }]} />);
    expect(screen.getByText('Ana: desconto de 15%, contra 3% no resto da rede')).toBeTruthy();
    expect(botao('Ver cancelamento de Ana').disabled).toBe(true);
    fireEvent.click(botao('Ver desconto de Ana'));
    expect((await screen.findByRole('link', { name: 'Venda 5' })).getAttribute('href')).toBe('/sells/5');
    expect(f.mock.calls[0]![0]).toBe('/loja/fora-do-padrao/vendas?de=2026-12-01&ate=2026-12-10&tipo=desconto&quem=8');
  });

  it('UC-CANIL-01 · guardar peças mostra o que o canal passa a ver e grava só aquele canal', async () => {
    const f = responde({ produtos: 12 });
    render(<Canais anuncios={null} contas={[]} canais={[{ canal: 'woocommerce', nome: 'Loja virtual', local: 'Centro', guardar: 0, todas_as_lojas: false }]} />);
    escreve('Guardar de cada tamanho', '2');
    expect(screen.getByText(/Com 5 na loja, o canal vê 3/)).toBeTruthy();
    fireEvent.click(botao('Salvar Loja virtual'));
    expect(await screen.findByText(/saldo de 12 produtos/)).toBeTruthy();
    expect(mandou(f)).toEqual({ url: '/loja/canais/woocommerce', corpo: { guardar: 2, todas_as_lojas: false } });
  });

  it('UC-DCORL-01 · a contagem do pacote começa vazia e só entra com as peças contadas e o acerto escolhido', () => {
    responde({});
    render(<DevolucaoPeloCorreio lojas={{ 1: 'Centro' }} motivos={{ desistencia: 'Desistência' }} prazo="2027-01-10" lista={[{ id: 6, codigo: 'DC-6', venda: '90', cliente: 'Ana', celular: null, loja: 'Centro', situacao: 'postada', postar_ate: '2027-01-10',
      atrasada: false, rastreio: 'BR1', recebo: true, reembolso_pendente: false, valor: 40, aviso: 'x', pecas: [{ linha: 2, nome: 'Blusa P', quantidade: 2 }] }]} />);
    fireEvent.click(botao('Receber DC-6'));
    const painel = within(screen.getByRole('dialog'));
    expect((painel.getByLabelText(/Blusa P/) as HTMLInputElement).value).toBe('');
    escreve(/Blusa P/, '2');
    expect((painel.getByRole('button', { name: 'Receber no estoque' }) as HTMLButtonElement).disabled).toBe(true); // falta o acerto
  });

  it('UC-SALAL-01 · "Levei" grava na loja da tela, e contar só guarda o ideal que muda do padrão', async () => {
    const f = responde({ ok: true });
    render(<Salao loja={4} lojas={{ 4: 'Centro' }} busca="" todas={false} ideal={2} faltam={0} pecas={[{ variation_id: 31, nome: 'Blusa P', sku: 'B-P', vendeu: 3, saldo: 5, salao: 0, deposito: 5, ideal: 2, repor: 2 }]} />);
    fireEvent.click(botao('Levei 2 de Blusa P'));
    await waitFor(() => expect(reload).toHaveBeenCalledTimes(1));
    expect(mandou(f)).toEqual({ url: '/loja/salao/31/levar', corpo: { loja: 4, quantidade: 2 } });
    fireEvent.click(botao('Contar Blusa P no salão'));
    escreve('Quantas estão no salão agora', '1');
    fireEvent.click(botao('Gravar'));
    await waitFor(() => expect(reload).toHaveBeenCalledTimes(2));
    expect(mandou(f, 1)).toEqual({ url: '/loja/salao/31/contar', corpo: { loja: 4, no_salao: 1, ideal: null } });
  });
});
