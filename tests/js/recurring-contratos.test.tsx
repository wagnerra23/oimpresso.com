// UC-RBCTR-31 · UC-RBCTR-35 · UC-RBPOR-04 — telas do contrato da mensalidade (US-RB-072, US-RB-074).
//
// Dados fictícios (tenant 98). Comando: npx vitest run tests/js/recurring-contratos.test.tsx

import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, screen, fireEvent, waitFor, within, cleanup } from '@testing-library/react';
import type { ReactNode } from 'react';

const reload = vi.fn();
const post = vi.fn();
let pagina: Record<string, unknown> = {};
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href }: { children: ReactNode; href: string }) => <a href={href}>{children}</a>,
  Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
  usePage: () => ({ props: pagina }),
  router: { reload: (...a: unknown[]) => reload(...a), post: (...a: unknown[]) => post(...a), on: () => () => undefined },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));
vi.mock('@/Components/shared/DeferredComErro', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));
const ok = vi.fn();
const ruim = vi.fn();
vi.mock('sonner', () => ({ toast: { success: (...a: unknown[]) => ok(...a), error: (...a: unknown[]) => ruim(...a) } }));

import ContratoBloco from '@/Pages/RecurringBilling/_components/ContratoBloco';
import Contratos from '@/Pages/RecurringBilling/Contratos/Index';
import Portal from '@/Pages/RecurringBilling/Portal/Index';

type Resposta = [number, unknown];
function servidor(respostas: Record<string, Resposta | Resposta[]>) {
  const f = vi.fn((url: string, init?: RequestInit) => {
    const chave = Object.keys(respostas).find((k) => `${init?.method ?? 'GET'} ${url}`.endsWith(k))!;
    const r = respostas[chave]!;
    const [status, corpo] = Array.isArray(r[0]) ? ((r as Resposta[]).length > 1 ? (r as Resposta[]).shift()! : (r as Resposta[])[0]!) : (r as Resposta);
    return Promise.resolve(new Response(JSON.stringify(corpo), { status, headers: { 'Content-Type': 'application/json' } }));
  });
  vi.stubGlobal('fetch', f);
  return f;
}
const corpo = (f: ReturnType<typeof servidor>, i: number) => JSON.parse(String((f.mock.calls[i]![1] as RequestInit).body));

const contrato = {
  funcoes: { proporcional: true, itens: true, vigencia: false }, mensalidade: 10000, status: 'active', proxima: '2031-01-20', licencas: 3, teste_ate: null, vigencia_fim: null, renovacao: null,
  vigencia_meses: null, fidelidade_ate: null, multa_fidelidade: 0, multa_fidelidade_percentual: null, cancelar_em: null, reajuste_indice: null, reajuste_em: null, pedido_do_cliente: null,
  reajuste_percentual: null, reajuste_teto: null, preco_por_licenca_centavos: null, pagador_contact_id: null, revenda_contact_id: null, revenda: null,
  repasse_percentual: null, vendedor_id: null, comissao_percentual: null, vendedores: [], nivel_atendimento: null, valores_futuros: [], ofertas: [], arquivo: null, pagador: null, principal: null, link_do_cliente: null,
  lancamentos: [{ id: 5, tipo: 'desconto', descricao: 'Boas-vindas', centavos: 0, percentual: 10, restam: 2, espera: false }], planos: [{ id: 9, nome: 'Plano Ficticio', centavos: 19300, ciclo: 'monthly' }],
};
const funcoes = { lista: [{ nome: 'acordo', texto: 'Faturas vencidas viram um acordo parcelado.', ligada: true }], parametros: { dias_para_bloquear: 15 } };

beforeEach(() => { [reload, post, ok, ruim].forEach((m) => m.mockReset()); pagina = {}; });
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('UC-RBCTR-31 — o bloco Contrato da assinatura', () => {
  it('sem nenhuma função ligada, não aparece', async () => {
    const f = servidor({ '/7/contrato': [200, { ...contrato, funcoes: { proporcional: false } }] });
    const { container } = render(<ContratoBloco subId={7} />);
    await waitFor(() => expect(f).toHaveBeenCalled());
    expect(container.innerHTML).toBe('');
  });

  it('a troca mostra a prévia do servidor antes de aplicar, e mudar o campo pede outra prévia', async () => {
    const f = servidor({ 'GET /recurring-billing/7/contrato': [200, contrato], '/contrato/dia': [[200, { previa: ['Passa para 31/01/2031.'] }], [200, { previa: ['Passa para 05/02/2031.'] }], [200, { msg: 'Trocado.' }]] });
    render(<ContratoBloco subId={7} />);
    fireEvent.click(await screen.findByRole('button', { name: 'Trocar o dia de vencimento' }));
    const d = within(await screen.findByRole('dialog'));
    expect((d.getByRole('button', { name: 'Ver como fica' }) as HTMLButtonElement).disabled).toBe(true);
    fireEvent.change(d.getByLabelText(/Dia do mês/), { target: { value: '31' } });
    fireEvent.click(d.getByRole('button', { name: 'Ver como fica' }));
    expect(await d.findByText('Passa para 31/01/2031.')).toBeTruthy();
    expect(corpo(f, 1)).toEqual({ dia: 31, simular: true });
    fireEvent.change(d.getByLabelText(/Dia do mês/), { target: { value: '5' } });
    expect(d.queryByText('Passa para 31/01/2031.')).toBeNull();
    fireEvent.click(d.getByRole('button', { name: 'Ver como fica' }));
    await d.findByText('Passa para 05/02/2031.');
    fireEvent.click(d.getByRole('button', { name: 'Trocar o dia' }));
    await waitFor(() => expect(ok).toHaveBeenCalledWith('Trocado.'));
    expect(corpo(f, 3)).toEqual({ dia: 5 });
  });

  it('a recusa fica escrita no diálogo, e ação de função desligada não aparece', async () => {
    const f = servidor({ 'GET /recurring-billing/7/contrato': [200, contrato], '/contrato/lancar': [422, { ok: false, msg: 'Informe um valor maior que zero.' }] });
    render(<ContratoBloco subId={7} />);
    expect(await screen.findByText('Boas-vindas')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Cancelar no fim do período' })).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Lançar item, desconto ou crédito' }));
    const d = within(await screen.findByRole('dialog'));
    fireEvent.keyDown(d.getByRole('combobox', { name: /O que é/ }), { key: 'ArrowDown' });
    fireEvent.keyDown(screen.getByRole('option', { name: 'Desconto' }), { key: 'Enter' });
    fireEvent.change(d.getByLabelText(/Descrição/), { target: { value: 'Teste' } });
    fireEvent.click(d.getByRole('button', { name: 'Lançar' }));
    expect((await d.findByRole('alert')).textContent).toBe('Informe um valor maior que zero.');
    expect(ok).not.toHaveBeenCalled();
    // UC-RBCTR-55: tentar de novo no mesmo formulário manda a mesma chave, e o servidor lança uma vez só.
    fireEvent.click(d.getByRole('button', { name: 'Lançar' }));
    await waitFor(() => expect(f.mock.calls.length).toBe(3));
    expect(corpo(f, 1).envio).toMatch(/^[0-9a-f-]{36}$/);
    expect(corpo(f, 2).envio).toBe(corpo(f, 1).envio);
  });
});

describe('UC-RBCTR-35 — a tela Contratos', () => {
  const atrasados = { faixas: { '1 a 30': { clientes: 0, centavos: 0 }, 'mais de 90': { clientes: 1, centavos: 10000 } }, bloqueio: [], protesto: [{ contato: 3, falta: ['CEP'] }],
    clientes: [{ contato: 3, cliente: 'Devedor Ficticio', desde: '2030-10-01', dias: 101, faixa: 'mais de 90', centavos: 10000, encargos: 0, faturas: [{ id: 11, numero: 'F-1', vencimento: '2030-10-01', centavos: 10000 }] }] };

  it('acordo: vê as parcelas antes, fecha depois e recarrega a lista', async () => {
    const f = servidor({ 'contratos/acordo': [[200, { acordo: { divida: 10000, encargos: 0, desconto: 0, total: 10000, parcelas: [{ vencimento: '2031-01-31', centavos: 5000 }, { vencimento: '2031-02-28', centavos: 5000 }] } }], [200, { msg: 'Acordo 1 fechado em 2 parcelas.' }]] });
    render(<Contratos aba="atrasados" podeLigar podeMexer podeReajustar eu={1} funcoes={funcoes} atrasados={atrasados} />);
    expect(screen.getByText(/para protesto falta CEP/)).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Fazer acordo' }));
    fireEvent.change(screen.getByLabelText('Parcelas'), { target: { value: '2' } });
    fireEvent.change(screen.getByLabelText('Primeira em'), { target: { value: '2031-01-31' } });
    fireEvent.click(screen.getByRole('button', { name: 'Ver parcelas' }));
    expect(await screen.findByText(/28\/02\/2031/)).toBeTruthy();
    expect(corpo(f, 0)).toEqual({ faturas: [11], parcelas: 2, primeira: '2031-01-31', desconto: 0, simular: true });
    fireEvent.click(screen.getByRole('button', { name: 'Fechar acordo' }));
    await waitFor(() => expect(reload).toHaveBeenCalledWith({ only: ['atrasados'] }));
    expect(corpo(f, 1).simular).toBeUndefined();
  });

  const reajuste = { id: 7, cliente: 'Cliente Ficticio', em: '2031-01-15', centavos: 10000, indice: 'ipca', percentual: 6.17, periodo: ['2030-01', '2030-12'] as [string, string], motivo: null, sugerido: 10617 };
  const semValor = { ...reajuste, id: 8, cliente: 'Outro Ficticio', percentual: null, periodo: null, motivo: 'falta o índice do mês', sugerido: null };
  const lote = { lote: 'l1', quando: '2031-01-10', quem: 'Ana', quem_id: 1, aprovou: null, contratos: 1, antes: 10000, depois: 10617, situacao: 'aguarda' as const };
  const agenda = { reajustes: [reajuste, semValor], terminando: [], testes: [], cancelamentos: [], licencas: [], risco: [], lotes: [lote] };
  const comReajuste = { ...funcoes, lista: [{ nome: 'reajuste', texto: 'x', ligada: true }] };

  it('UC-RBCTR-36 reajuste: mostra antes e depois, manda a soma vista, e mudar a escolha pede outra prévia', async () => {
    const previa = { linhas: [{ id: 7, percentual: 6.17, do_indice: 6.17, antes: 10000, depois: 10617, motivo: null }] };
    const f = servidor({ 'contratos/reajuste': [[200, previa], [200, previa], [200, { msg: 'Reajuste de 1 contrato vale da próxima fatura.' }]] });
    render(<Contratos aba="agenda" podeLigar podeMexer podeReajustar eu={1} funcoes={comReajuste} agenda={agenda} />);
    // Quem não tem índice nasce desmarcado e diz o porquê.
    expect(screen.getByRole('checkbox', { name: 'Reajustar Outro Ficticio' }).getAttribute('aria-checked')).toBe('false');
    expect(screen.getByText('falta o índice do mês')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Ver antes e depois' }));
    expect(await screen.findByText(/1 contrato passa de/)).toBeTruthy();
    expect(corpo(f, 0)).toEqual({ contratos: [7], baixar: false });
    fireEvent.click(screen.getByRole('checkbox', { name: /Baixar o valor/ }));
    fireEvent.click(screen.getByRole('button', { name: 'Ver antes e depois' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Reajustar' }));
    await waitFor(() => expect(reload).toHaveBeenCalledWith({ only: ['agenda'] }));
    expect(corpo(f, 2)).toEqual({ contratos: [7], baixar: true, soma: 10617 });
  });

  it('UC-RBCTR-39 quem pediu o reajuste não vê o botão de aprovar; outra pessoa vê', () => {
    const { rerender } = render(<Contratos aba="agenda" podeLigar podeMexer podeReajustar eu={1} funcoes={comReajuste} agenda={agenda} />);
    expect(screen.queryByRole('button', { name: 'Aprovar' })).toBeNull();
    rerender(<Contratos key="o" aba="agenda" podeLigar podeMexer podeReajustar eu={2} funcoes={comReajuste} agenda={agenda} />);
    expect(screen.getByRole('button', { name: 'Aprovar' })).toBeTruthy();
  });

  it('UC-RBCTR-45 números: previsão separa o assinado do suposto, e o custo por cliente só sai com gasto', async () => {
    const f = servidor({ 'contratos/custo': [200, { custo: { novos: 2, gasto: 60000, custo: 30000, por_mes: 10000, meses_para_pagar: 3 } }] });
    const numeros = { previsao: { '2031-01': { contratado: 20000, suposto: 10000 } }, medias: { clientes: 2, por_cliente: 12500, meses_de_quem_esta: 3, meses_de_quem_saiu: null }, contas: [], motivos: [], entrada: [], competencia: {},
      permanencia: [{ mes: '2030-11', entraram: 4, ficaram: [4, 3] }], comissoes: { vendedores: [], revendas: [] },
      movimento: { inicio: 40000, nova: 6000, volta: 9000, ampliada: 5000, reduzida: 0, perdida: 20000, fim: 40000, clientes_inicio: 3, clientes_sairam: 1, perda_clientes: 33.3, perda_receita: 50 } };
    render(<Contratos aba="numeros" podeLigar podeMexer podeReajustar eu={1} funcoes={funcoes} numeros={numeros} />);
    expect(screen.getByText(/Saíram 1 de 3 clientes, 33,30%, e 50,00% da receita/)).toBeTruthy();
    expect(screen.getByText('75%')).toBeTruthy();
    expect(screen.getByText('sem dado')).toBeTruthy();
    const calcular = screen.getByRole('button', { name: 'Calcular' }) as HTMLButtonElement;
    fireEvent.change(screen.getByLabelText('De'), { target: { value: '2030-12' } });
    fireEvent.change(screen.getByLabelText('Até'), { target: { value: '2030-12' } });
    expect(calcular.disabled).toBe(true);
    const gasto = screen.getByLabelText('Gasto com vendas e anúncio');
    fireEvent.focus(gasto);
    fireEvent.change(gasto, { target: { value: '600,00' } });
    fireEvent.blur(gasto);
    fireEvent.click(calcular);
    expect(await screen.findByText(/se paga em 3 meses/)).toBeTruthy();
    expect(corpo(f, 0)).toEqual({ de: '2030-12', ate: '2030-12', gasto_centavos: 60000 });
  });

  it('UC-RBCTR-89 a janela rola por dentro: num formulário comprido, Salvar não fica fora da tela', async () => {
    servidor({ '/7/contrato': [200, { ...contrato, funcoes: { ...contrato.funcoes, vigencia: true } }] });
    render(<ContratoBloco subId={7} />);
    fireEvent.click(await screen.findByRole('button', { name: 'Dados do contrato' }));
    const janela = await screen.findByRole('dialog');
    expect(janela.className).toMatch(/max-h-\[calc\(100dvh/);
    expect(janela.className).toContain('overflow-y-auto');
    expect(within(janela).getByRole('button', { name: 'Salvar' })).toBeTruthy();
  });

  it('UC-RBCTR-89 valor combinado para frente diz "A partir de", e a página do cliente abre pela tela', async () => {
    servidor({ '/7/contrato': [200, { ...contrato, valores_futuros: [{ a_partir_de: '2031-03-10', centavos: 32000 }], link_do_cliente: 'https://exemplo.test/c/1' }] });
    const { container } = render(<ContratoBloco subId={7} />);
    expect((await screen.findByRole('link', { name: 'Ver a página do cliente' })).getAttribute('href')).toBe('https://exemplo.test/c/1');
    expect(container.textContent).toContain('A partir de 10/03/2031');
    expect(container.textContent).not.toContain('Desde 10/03/2031');
  });

  it('UC-RBCTR-89 números: a previsão soma num valor só, e "Ligue" só aparece com a foto do mês desligada', () => {
    const numeros = { previsao: { '2031-01': { contratado: 20000, suposto: 10000 } }, medias: { clientes: 2, por_cliente: 12500, meses_de_quem_esta: 3, meses_de_quem_saiu: null }, contas: [], motivos: [], entrada: [], competencia: {},
      permanencia: [], comissoes: { vendedores: [], revendas: [] }, movimento: null };
    const foto = (ligada: boolean) => ({ ...funcoes, lista: [{ nome: 'foto_do_mes', texto: 'Guarda o mês.', ligada }] });
    const { rerender, container } = render(<Contratos aba="numeros" podeLigar podeMexer podeReajustar eu={1} funcoes={foto(false)} numeros={numeros} />);
    expect(screen.getByText(/Ligue "Foto do mês" em Funções/)).toBeTruthy();
    expect(container.textContent).toMatch(/R\$\s300,00/);
    rerender(<Contratos aba="numeros" podeLigar podeMexer podeReajustar eu={1} funcoes={foto(true)} numeros={numeros} />);
    expect(screen.queryByText(/Ligue "Foto do mês"/)).toBeNull();
    expect(screen.getByText(/A foto sai sozinha/)).toBeTruthy();
  });

  it('UC-RBCTR-88 a lista de cupons mostra o uso, e Encerrar pede confirmação', async () => {
    const f = servidor({ 'contratos/cupons/3/encerrar': [200, { msg: 'Cupom FICTICIO5 encerrado.' }] });
    const comCupom = { ...funcoes, lista: [{ nome: 'cupom', texto: 'Cupom.', ligada: true }] };
    const cupons = [{ id: 3, codigo: 'FICTICIO5', percentual: 5, centavos: null, vezes: 2, usados: 1, limite: 10, valido_ate: null, vale: true },
      { id: 2, codigo: 'VELHO', percentual: null, centavos: 1000, vezes: null, usados: 4, limite: 4, valido_ate: '2030-12-31', vale: false }];
    const { rerender } = render(<Contratos aba="funcoes" podeLigar podeMexer podeReajustar={false} eu={1} funcoes={comCupom} cupons={cupons} />);
    expect(screen.getByText('5,00% em 2 faturas')).toBeTruthy();
    expect(screen.getByText('4 de 4')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Encerrar' })).toBeNull();
    rerender(<Contratos aba="funcoes" podeLigar podeMexer podeReajustar eu={1} funcoes={comCupom} cupons={cupons} />);
    fireEvent.click(screen.getByRole('button', { name: 'Encerrar' }));
    fireEvent.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Encerrar' }));
    await waitFor(() => expect(reload).toHaveBeenCalledWith({ only: ['cupons'] }));
    expect(f).toHaveBeenCalledTimes(1);
  });

  it('UC-RBCTR-48 a IA só entra no clique, com a função ligada, e a lista de sinais continua ali', async () => {
    const f = servidor({ 'contratos/risco/ia': [200, { clientes: [{ id: 7, por_que: 'Tem 2 faturas vencidas.', fazer: 'Ligue hoje.' }] }] });
    const comRisco = { ...agenda, reajustes: [], lotes: [], risco: [{ id: 7, cliente: 'Cliente Ficticio', motivos: ['2 faturas vencidas'], centavos: 10000 }] };
    const { rerender } = render(<Contratos aba="agenda" podeLigar podeMexer podeReajustar eu={1} funcoes={funcoes} agenda={comRisco} />);
    expect(screen.queryByRole('button', { name: /Pedir à IA/ })).toBeNull();
    rerender(<Contratos key="ia" aba="agenda" podeLigar podeMexer podeReajustar eu={1} funcoes={{ ...funcoes, lista: [{ nome: 'ia', texto: 'x', ligada: true }] }} agenda={comRisco} />);
    expect(f).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: /Pedir à IA/ }));
    expect(await screen.findByText('Tem 2 faturas vencidas. Ligue hoje.')).toBeTruthy();
    expect(screen.getByText('2 faturas vencidas')).toBeTruthy();
  });

  it('quem só consulta não vê acordo nem consegue ligar função', () => {
    const { rerender } = render(<Contratos aba="atrasados" podeLigar={false} podeMexer={false} podeReajustar={false} eu={1} funcoes={funcoes} atrasados={atrasados} />);
    expect(screen.queryByRole('button', { name: 'Fazer acordo' })).toBeNull();
    rerender(<Contratos key="f" aba="funcoes" podeLigar={false} podeMexer={false} podeReajustar={false} eu={1} funcoes={funcoes} />);
    expect((screen.getByRole('switch') as HTMLButtonElement).disabled).toBe(true);
  });

  it('UC-RBCTR-60 prazo apagado vai como vazio, e não como zero; texto não vai', async () => {
    const f = servidor({ 'contratos/funcoes': [200, { msg: 'Valores gravados.', funcoes }] });
    render(<Contratos aba="funcoes" podeLigar podeMexer podeReajustar eu={1} funcoes={funcoes} />);
    const campo = screen.getByLabelText('Dias de atraso até bloquear') as HTMLInputElement;
    fireEvent.change(campo, { target: { value: 'dez' } });
    fireEvent.click(screen.getByRole('button', { name: 'Gravar' }));
    expect(ruim).toHaveBeenCalled();
    expect(f).not.toHaveBeenCalled();
    fireEvent.change(campo, { target: { value: '' } });
    fireEvent.click(screen.getByRole('button', { name: 'Gravar' }));
    await waitFor(() => expect(campo.value).toBe('15'));
    expect(corpo(f, 0)).toEqual({ parametros: { dias_para_bloquear: null } });
  });

  it('UC-RBCTR-68 bloqueado por engano: libera e mostra o aviso para copiar', async () => {
    servidor({ 'contratos/desbloquear/3': [200, { msg: 'Desbloqueado.', texto: 'O acesso já está liberado.' }] });
    render(<Contratos aba="atrasados" podeLigar podeMexer podeReajustar eu={1} funcoes={funcoes} atrasados={{ ...atrasados, bloqueio: [{ contato: 3, situacao: 'bloqueado', bloqueia_em: null }] }} />);
    fireEvent.click(screen.getByRole('button', { name: 'Foi engano' }));
    expect(await screen.findByText('O acesso já está liberado.')).toBeTruthy();
    expect(screen.getByText(/Nada foi enviado/)).toBeTruthy();
  });

  it('UC-RBCTR-77 contrato parado: mostra o que venceu e só volta depois de confirmar', async () => {
    const f = servidor({ '7/contrato/voltar_a_cobrar': [200, { msg: 'Voltou a cobrar.' }] });
    const c = { contrato_parado: [{ id: 7, cliente: 'Cliente Ficticio', atrasados: ['2030-11-20', '2030-12-20'], volta_em: '2031-01-20' }], contrato_sem_fatura: [], fatura_sem_conta: [], paga_sem_nota: [] };
    const { rerender } = render(<Contratos aba="conferencia" podeLigar podeMexer={false} podeReajustar eu={1} funcoes={funcoes} conferencia={c} />);
    expect(screen.getByText('2 vencimentos parados: 20/11/2030, 20/12/2030')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Voltar a cobrar' })).toBeNull();
    rerender(<Contratos aba="conferencia" podeLigar podeMexer podeReajustar eu={1} funcoes={funcoes} conferencia={c} />);
    fireEvent.click(screen.getByRole('button', { name: 'Voltar a cobrar' }));
    expect(screen.getByText(/vence em 20\/01\/2031\. O que venceu parado não é cobrado/)).toBeTruthy();
    expect(f).not.toHaveBeenCalled();
    fireEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Voltar a cobrar' }));
    await waitFor(() => expect(f).toHaveBeenCalledTimes(1));
  });

  it('listas vazias dizem que está vazio, em vez de tela em branco', () => {
    const { rerender } = render(<Contratos aba="agenda" podeLigar podeMexer podeReajustar eu={1} funcoes={funcoes} agenda={{ reajustes: [], terminando: [], testes: [], cancelamentos: [], licencas: [], risco: [], lotes: [] }} />);
    expect(screen.getByText('Nada vencendo por agora')).toBeTruthy();
    rerender(<Contratos key="c" aba="conferencia" podeLigar podeMexer podeReajustar eu={1} funcoes={funcoes} conferencia={{ contrato_sem_fatura: [], fatura_sem_conta: [], paga_sem_nota: [] }} />);
    expect(screen.getByText('Tudo confere')).toBeTruthy();
  });
});

describe('UC-RBPOR-04 — a página do cliente', () => {
  const dados = { valido: true as const, empresa: 'Empresa Ficticia', cliente: 'Cliente Ficticio', formas: { boleto: 'Boleto', pix: 'Pix' }, acao: '/mensalidade/98/3/forma?signature=x',
    contratos: [{ id: 7, plano: 'Plano Ficticio', centavos: 10000, ciclo: 'mensal', proxima: '2031-01-20', licencas: 1, forma: 'boleto', pausado: false, ate: null }],
    faturas: [{ id: 1, numero: 'F-1', vencimento: '2030-12-20', centavos: 12500, situacao: 'vencida' as const, linhas: [{ descricao: 'Módulo extra', centavos: 2500 }], boleto: null, nota: { numero: '77', pdf: null } }] };

  it('troca a forma de pagamento só depois do botão, com o link assinado que veio do servidor', () => {
    render(<Portal {...dados} />);
    expect(screen.queryByRole('button', { name: 'Trocar' })).toBeNull();
    fireEvent.keyDown(screen.getByRole('combobox', { name: 'Forma de pagamento' }), { key: 'ArrowDown' });
    fireEvent.keyDown(screen.getByRole('option', { name: 'Pix' }), { key: 'Enter' });
    expect(post).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Trocar' }));
    expect(post).toHaveBeenCalledWith(dados.acao, { contrato: 7, forma: 'pix' }, expect.anything());
  });

  it('link vencido mostra o que fazer, sem dado nenhum', () => {
    render(<Portal valido={false} />);
    expect(screen.getByRole('heading').textContent).toBe('Este link não vale mais');
  });
});
