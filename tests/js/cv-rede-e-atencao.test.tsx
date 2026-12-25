// @covers-us US-COMVIS-073
// @covers-us US-COMVIS-075
// @covers-us US-COMVIS-076
// @covers-us US-COMVIS-077
// @covers-us US-COMVIS-078
// @covers-us US-COMVIS-081
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const props = vi.hoisted(() => ({ atual: { errors: {}, jana: { uso: { respostas: 4, franquia: 10, parada: false } } } as Record<string, unknown>, enviados: [] as [string, unknown][] }));
vi.mock('@inertiajs/react', () => ({
  Head: () => null, Link: ({ children, href, ...x }: { children: React.ReactNode; href: string }) => <a href={href} {...x}>{children}</a>,
  router: { reload: vi.fn(), visit: vi.fn(), get: vi.fn() }, usePage: () => ({ props: props.atual }),
  useForm: () => { let d: unknown = {}; return { processing: false, transform: (f: () => unknown) => { d = f(); }, post: (u: string) => props.enviados.push([u, d]) }; },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <>{children}</> }));
vi.mock('@/Components/shared/ModuleTabs', () => ({ default: () => null }));
vi.mock('@/Components/PageHeader', () => ({ PageHeader: ({ title, subtitle }: { title: string; subtitle?: string }) => <header><h1>{title}</h1><p>{subtitle}</p></header> }));

import Atencao, { type PropsAtencao } from '@/Pages/ComunicacaoVisual/Atencao';
import Campanha, { type DadosDaCampanha, type Loja } from '@/Pages/ComunicacaoVisual/Campanha';
import Frota from '@/Pages/ComunicacaoVisual/Frota';
import LinkPublico from '@/Pages/ComunicacaoVisual/LinkPublico';
import { tipoPelaDescricao } from '@/Pages/ComunicacaoVisual/_lib/campo';
import Terceirizados from '@/Pages/ComunicacaoVisual/Terceirizados';
import { LerPedido } from '@/Pages/ComunicacaoVisual/_components/Automacao';
import { SaldoDaOs } from '@/Pages/ComunicacaoVisual/_components/NaOrdem';
import { SimularNaFoto } from '@/Pages/ComunicacaoVisual/_components/SimularNaFoto';
import { LerEdital, MedirPelaFoto } from '@/Pages/ComunicacaoVisual/_components/LeiturasComIa';
import { projetar, type Canto } from '@/Pages/ComunicacaoVisual/_lib/perspectiva';

const responde = (corpo: unknown, status = 200) => vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify(corpo), { status, headers: { 'Content-Type': 'application/json' } })));
const chamadas = () => (fetch as unknown as { mock: { calls: [string, RequestInit][] } }).mock.calls;
const loja = (id: number, x: Partial<Loja> = {}): Loja => ({ id, codigo: `0${id}`, nome: `Loja ${id}`, cidade: 'Cidade A', uf: 'SC', regiao: 'Sul', endereco: 'Rua T, 1', modelo: null, itens: [{ descricao: 'Faixa', material_id: 1, largura_m: 3, altura_m: 1, quantidade: 1 }], onda: null, dia: null, etapa: 'aberta', problema: null,
  loja_instala: false, arte_versao: 1, os_id: null, os: null, visita_id: null, instala_em: null, instalada_em: null, confirmada_por: null, ia_parecer: null, fotos: [], ...x });
const campanha = (lojas: Loja[], x: Partial<DadosDaCampanha> = {}): DadosDaCampanha => ({ id: 7, nome: 'Verão', cliente: 'Rede T', prazo: '2026-11-30', arte_versao: 1, piloto_id: null, piloto_aprovado_por: null, modelos: {}, resumo: { aberta: 1, problema: 1 }, previsao: { termina: '2026-12-04', por_dia: 2, atrasa: true }, lojas, ...x });

beforeEach(() => { props.enviados = []; props.atual = { errors: {}, jana: { uso: { respostas: 4, franquia: 10, parada: false } } }; });
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('Rede de lojas', () => {
  const abrir = (c: DadosDaCampanha) => render(<Campanha campanha={c} podeMudar podeOrcar campos={{ loja: 'Loja', item: 'Item' }} tipos={{ fachada: 'Fachada' }} materiais={[]} equipe={[{ id: 3, nome: 'Zé' }]} />);

  it('UC-CVRED-04 libera só as marcadas e mostra a que não foi, com o motivo', async () => {
    abrir(campanha([loja(1), loja(2, { etapa: 'problema', problema: 'Em reforma' })]));
    expect(screen.getByText(/passa do prazo: termina em 04\/12\/2026/)).toBeTruthy();
    responde({ feitas: [1], recusadas: [{ id: 2, loja: 'Loja 2', motivo: 'Em reforma' }] });
    fireEvent.click(screen.getByLabelText('Marcar todas'));
    fireEvent.click(screen.getByRole('button', { name: 'Liberar para produção' }));
    await waitFor(() => expect(screen.getByText('1 loja foi. 1 não:')).toBeTruthy());
    expect(chamadas()[0]![0]).toBe('/comunicacao-visual/api/campanhas/7/liberar');
    expect(JSON.parse(String(chamadas()[0]![1].body))).toEqual({ lojas: [1, 2] });
  });

  it('UC-CVRED-12 cobrar por loja só aparece com a chave própria', () => {
    abrir(campanha([loja(1)]));
    fireEvent.click(screen.getByLabelText('Marcar todas'));
    expect(screen.queryByRole('button', { name: 'Faturar' })).toBeNull();
    cleanup();
    render(<Campanha campanha={campanha([loja(1)])} podeMudar podeOrcar cobraPorLoja campos={{ loja: 'Loja' }} tipos={{}} materiais={[]} equipe={[]} />);
    fireEvent.click(screen.getByLabelText('Marcar todas'));
    expect(screen.getByRole('button', { name: 'Faturar' })).toBeTruthy();
  });

  it('UC-CVRED-02 a planilha mostra os erros por linha e só grava depois da pessoa', async () => {
    abrir(campanha([]));
    responde({ titulos: ['Loja', 'Peça'], linhas: [['A', 'Faixa']], mapa: { loja: 0, item: 1 } });
    fireEvent.change(screen.getByLabelText('Trazer a planilha das lojas'), { target: { files: [new File(['x'], 'lojas.csv')] } });
    await waitFor(() => expect(screen.getByText(/nada foi gravado/)).toBeTruthy());
    responde({ lojas: [{ nome: 'A', codigo: null, itens: [] }], erros: [{ linha: 3, motivo: 'Falta o material.' }] });
    fireEvent.click(screen.getByRole('button', { name: 'Conferir as linhas' }));
    await waitFor(() => expect(screen.getByText('Linha 3: Falta o material.')).toBeTruthy());
    responde({ novas: 1, mudadas: 0, ignoradas: [] });
    fireEvent.click(screen.getByRole('button', { name: 'Gravar sem as linhas com erro' }));
    await waitFor(() => expect(screen.getByText('Lojas novas: 1. Atualizadas: 0.')).toBeTruthy());
    expect(JSON.parse(String(chamadas()[0]![1].body))).toMatchObject({ gravar: true, pular_erros: true });
  });
});

describe('Página do cliente', () => {
  it('UC-CVRED-09 a rede vê cada loja nas palavras dela, sem o que é interno', () => {
    render(<LinkPublico token="t" tipo="campanha" empresa="Gráfica T" respondido={false} dados={{ nome: 'Verão', cliente: null, prazo: null, resumo: { instalada: 1 }, lojas: [{ id: 1, codigo: null, nome: 'Centro', cidade: null, uf: null, etapa: 'instalada', problema: null, dia: null, instala_em: null, instalada_em: '2026-10-20', fotos: [] }, { id: 2, codigo: null, nome: 'Norte', cidade: null, uf: null, etapa: 'a_medir', problema: null, dia: null, instala_em: null, instalada_em: null, fotos: [] }] }} />);
    expect(screen.getByText('1 de 2 lojas instaladas')).toBeTruthy();
    expect(screen.getByText('Em preparação')).toBeTruthy();
  });

  it('UC-CVMAN-06 a lista do mês só é contestada com o que está diferente', () => {
    render(<LinkPublico token="t" tipo="medicao" empresa="Gráfica T" respondido={false} dados={{ mes: '2026-10', total: '150.00', situacao: 'aberta', itens: [{ dia: '2026-10-05', servico: 'Troca de lâmpada', feito: 'Feito', valor: '150.00' }] }} />);
    fireEvent.change(screen.getByLabelText('Seu nome'), { target: { value: 'Ana' } });
    expect((screen.getByRole('button', { name: 'Tem algo diferente' }) as HTMLButtonElement).disabled).toBe(true);
    fireEvent.click(screen.getByRole('button', { name: 'Está certo, pode faturar' }));
    expect(props.enviados).toEqual([['/cv/t', { nome: 'Ana', aceita: true }]]);
  });

  it('UC-CVTER-03 o terceirizado vê o que falta e só conclui com tudo', () => {
    render(<LinkPublico token="t" tipo="parceiro" empresa="Gráfica T" respondido={false} dados={{ cabecalho: { os_numero: '12', cliente: 'Loja', telefone: null, endereco: 'Rua T', inicio: '2026-10-22T09:00:00', fim: '2026-10-22T12:00:00', status: 'agendada' }, observacoes: null, itens: [], comprovante: { foto_antes: true, foto_depois: false, assinatura: { assinado_por: 'X' } } }} />);
    expect(screen.getByText('Falta: foto depois.')).toBeTruthy();
    fireEvent.change(screen.getByLabelText('Seu nome'), { target: { value: 'Zé' } });
    expect((screen.getByRole('button', { name: 'Concluir o serviço' }) as HTMLButtonElement).disabled).toBe(true);
  });

  it('UC-CVPTO-03 o QR da placa abre o pedido de manutenção, e a recusa aparece', () => {
    props.atual = { errors: { resposta: 'Muitos pedidos agora.' } };
    render(<LinkPublico token="cod" tipo="ponto" empresa="Gráfica T" respondido={false} dados={{ numero: 4, descricao: 'Hall', local: 'Prédio', instalado_em: null }} />);
    expect(screen.getByRole('alert').textContent).toContain('Muitos pedidos agora.');
    fireEvent.change(screen.getByLabelText('O que aconteceu'), { target: { value: 'Caiu' } });
    fireEvent.change(screen.getByLabelText('Seu nome'), { target: { value: 'Ana' } });
    fireEvent.change(screen.getByLabelText('Telefone'), { target: { value: '48' } });
    fireEvent.click(screen.getByRole('button', { name: 'Enviar o pedido' }));
    expect(props.enviados[0]).toEqual(['/ponto-cv/cod', { nome: 'Ana', telefone: '48', descricao: 'Caiu' }]);
  });
});

describe('Atenção do dia', () => {
  const p: PropsAtencao = { dia: '2026-10-20', hoje: [], lembretes: [{ tipo: 'visita', id: 1, cliente: 'Ana', telefone: '48 99999-0000', inicio: '2026-10-21T09:00:00', texto: 'Olá, Ana.' }], gastos: null,
    avisos: [{ tipo: 'instalacao_ameacada', nivel: 'agora', titulo: 'A instalação da OS 1 é amanhã, mas a OS ainda está em produção.', acao: 'Remarque.', link: '/x', texto: null, telefone: null }] };

  it('UC-CVATE-01 abre com quantos avisos são urgentes, e vazio diz que está vazio', () => {
    render(<Atencao {...p} />);
    expect(screen.getByText('20/10/2026: nada marcado na rua, 1 aviso urgente.')).toBeTruthy();
    cleanup();
    render(<Atencao {...p} avisos={[]} lembretes={[]} />);
    expect(screen.getByText('Nada ameaçado, atrasado ou perto de vencer.')).toBeTruthy();
  });

  it('UC-CVATE-05 o lembrete abre a conversa com o texto; o sistema não envia', () => {
    responde({});
    render(<Atencao {...p} />);
    expect(screen.getByRole('link', { name: 'Abrir no WhatsApp' }).getAttribute('href')).toBe('https://wa.me/5548999990000?text=Ol%C3%A1%2C%20Ana.');
    expect(chamadas()).toHaveLength(0);
  });

  it('UC-CVATE-09 a frota mostra quantos veículos já saíram', () => {
    const v = { veiculo: 'Van', os_id: 1, os: '1', entra: null, devolve: null, saiu: null, servicos: 1, fotos: [] };
    render(<Frota clientes={[{ id: 1, nome: 'Rede', veiculos: 2 }]} cliente={1} veiculos={[{ ...v, placa: 'AAA1A11', situacao: 'devolvido' }, { ...v, placa: 'BBB2B22', situacao: 'atrasado' }]} />);
    expect(screen.getByText('1 de 2 devolvidos')).toBeTruthy();
    expect(screen.getByText('Atrasado')).toBeTruthy();
  });

  it('UC-CVTER-01 o documento vencido do terceirizado aparece em vermelho, e o serviço feito mostra o que falta pagar', () => {
    render(<Terceirizados os={[]} terceirizados={[{ id: 1, contato_id: null, nome: 'Instala T', cidade: null, telefone: null, valor_servico: '100.00', ativo: true, documentos: [{ nome: 'NR-35', validade: '2026-01-01', vencido: true }], a_pagar: '100.00', servicos: [{ id: 9, os: '1', dia: '2026-10-10T09:00:00', status: 'concluida', valor: '100.00' }] }]} />);
    expect(screen.getByText('NR-35 venceu em 01/01/2026')).toBeTruthy();
    expect(screen.getByText(/A pagar/)).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Já paguei' })).toBeTruthy();
  });
});

describe('Dinheiro da obra', () => {
  it('UC-CVTER-09 o serviço feito vai para o Financeiro pela unidade escolhida, e depois não se paga duas vezes', async () => {
    responde({ transacao_id: 9 }, 201);
    const t = { id: 5, contato_id: 2, nome: 'Instala T', cidade: null, telefone: null, valor_servico: '220.40', ativo: true, documentos: [{ nome: 'NR-35', validade: '2027-01-01', vencido: false }], a_pagar: '440.80' };
    const s = (id: number, no_financeiro: boolean) => ({ id, os: `OS-${id}`, dia: '2026-10-22T09:00:00-03:00', status: 'concluida', valor: '220.40', no_financeiro });
    const { rerender } = render(<Terceirizados terceirizados={[{ ...t, servicos: [s(1, false), s(2, true)] }]} os={[]} podeLancar unidades={[{ id: 4, nome: 'Matriz' }]} />);
    expect(screen.getByText('No Financeiro, a pagar')).toBeTruthy();
    expect(screen.getAllByRole('button', { name: 'Já paguei' })).toHaveLength(1);
    fireEvent.click(screen.getByRole('button', { name: 'Lançar no Financeiro' }));
    await waitFor(() => expect(chamadas()).toHaveLength(1));
    expect([chamadas()[0]![0], JSON.parse(String(chamadas()[0]![1].body))]).toEqual(['/comunicacao-visual/api/terceirizados/servicos/1/financeiro', { location_id: 4 }]);
    rerender(<Terceirizados terceirizados={[{ ...t, servicos: [s(1, false)] }]} os={[]} unidades={[{ id: 4, nome: 'Matriz' }]} />);
    expect(screen.queryByRole('button', { name: 'Lançar no Financeiro' })).toBeNull(); // sem a permissão de despesa
  });

  it('UC-CVSDO-06 a OS mostra total, recebido e quanto falta, e registra o pagamento digitado', async () => {
    const s = { total: '1120.35', a_mais: '120.35', recebido: '500.00', saldo: '620.35', devolver: '0.00', cancelada: false, faturada: false, formas: { cash: 'Dinheiro', card: 'Cartão' }, recebimentos: [{ id: 31, valor: '500.00', forma: 'Dinheiro', dia: '2026-10-12', na_venda: null as string | null }] };
    responde({ data: s });
    render(<SaldoDaOs osId={8} />);
    expect((await screen.findByText(/^Falta/)).textContent).toContain('620,35');
    expect(screen.getByText(/combinados depois do orçamento/)).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Registrar pagamento' }));
    const registrar = screen.getByRole('button', { name: 'Registrar' });
    fireEvent.change(screen.getByLabelText('Quanto pagou (R$)'), { target: { value: '620,35' } });
    expect(registrar).toHaveProperty('disabled', true); // falta dizer como pagou
    fireEvent.click(screen.getByRole('button', { name: 'Foi engano' }));
    expect(chamadas().some(([u]) => u.includes('desfazer'))).toBe(false); // pergunta antes (UC-CVFIC-06)
    fireEvent.click(screen.getByRole('button', { name: 'Desfazer' }));
    await waitFor(() => expect(chamadas().some(([u]) => u === '/comunicacao-visual/api/recebimentos/31/desfazer')).toBe(true));
    cleanup();
    responde({ data: { ...s, faturada: true, recebimentos: [{ ...s.recebimentos[0], na_venda: '500.00' }] } });
    render(<SaldoDaOs osId={8} />);
    expect(await screen.findByText(/já virou venda/)).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Foi engano' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Registrar pagamento' })).toBeNull();
  });

  it('UC-CVSDO-09 a OS cancelada com sinal diz quanto devolver e registra a devolução', async () => {
    responde({ data: { total: '120.00', a_mais: '0.00', recebido: '500.00', saldo: '-380.00', devolver: '380.00', cancelada: true, faturada: false, formas: { cash: 'Dinheiro' }, recebimentos: [{ id: 31, valor: '500.00', forma: 'Dinheiro', dia: '2026-10-12', na_venda: '350.00' }] } });
    render(<SaldoDaOs osId={8} />);
    expect((await screen.findByText(/^Devolver/)).textContent).toContain('380,00');
    expect(screen.getByText(/350,00 na venda/)).toBeTruthy();
    expect(screen.getByText(/OS cancelada/)).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Registrar pagamento' })).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Registrar devolução' }));
    expect(screen.getByLabelText('Quanto devolveu (R$)')).toHaveProperty('value', '380,00');
    expect(screen.getByRole('button', { name: 'Registrar' })).toHaveProperty('disabled', true); // falta dizer como
  });
});

describe('Leituras com IA', () => {
  it('UC-CVIA-09 diz quanto usa antes de usar, e no limite o botão apaga', () => {
    render(<MedirPelaFoto onUsar={() => undefined} />);
    fireEvent.click(screen.getByRole('button', { name: /Estimar a medida pela foto/ }));
    expect(screen.getByText('Usa 1 resposta da IA. Restam 6 de 10 neste mês.')).toBeTruthy();
    cleanup();
    props.atual = { errors: {}, jana: { uso: { respostas: 10, franquia: 10, parada: true } } };
    render(<MedirPelaFoto onUsar={() => undefined} />);
    fireEvent.click(screen.getByRole('button', { name: /Estimar a medida pela foto/ }));
    expect(screen.getByText('O limite de IA deste mês acabou: 10 de 10.')).toBeTruthy();
    expect((screen.getByRole('button', { name: 'Estimar' }) as HTMLButtonElement).disabled).toBe(true);
  });

  it('UC-CVIA-01 a estimativa só vai para o orçamento quando a pessoa manda, com o aviso de medir no local', async () => {
    const usar = vi.fn();
    render(<MedirPelaFoto onUsar={usar} />);
    fireEvent.click(screen.getByRole('button', { name: /Estimar a medida pela foto/ }));
    fireEvent.change(screen.getByLabelText('Escolher a foto'), { target: { files: [new File(['x'], 'f.jpg', { type: 'image/jpeg' })] } });
    fireEvent.change(screen.getByLabelText('O que medir'), { target: { value: 'Testeira' } });
    responde({ largura_m: 4.2, altura_m: 1.1, area_m2: 4.62, confianca: 'media', como: 'Pela porta.' });
    fireEvent.click(screen.getByRole('button', { name: 'Estimar' }));
    await waitFor(() => expect(screen.getByText(/a produção só começa depois de medir no local/)).toBeTruthy());
    expect(usar).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Usar no orçamento' }));
    expect(usar).toHaveBeenCalledWith(expect.objectContaining({ largura_m: 4.2 }), 'Testeira');
    expect((chamadas()[0]![1].body as FormData).get('tamanho_m')).toBe('2.1');
  });

  it('UC-CVIA-08 a placa tirada da lista do edital não é guardada, e o tipo sai da descrição', async () => {
    const guardar = vi.fn(async () => true);
    render(<LerEdital onGuardar={guardar} />);
    fireEvent.click(screen.getByRole('button', { name: /Ler a lista de placas/ }));
    fireEvent.change(screen.getByLabelText('Escolher o PDF ou a imagem'), { target: { files: [new File(['x'], 'e.pdf')] } });
    const placa = { codigo: null, texto: null, largura_m: null, altura_m: null, material: null, onde: null };
    responde({ placas: [{ ...placa, descricao: 'Placa de porta', quantidade: 3 }, { ...placa, descricao: 'Rodapé', quantidade: 1 }] });
    fireEvent.click(screen.getByRole('button', { name: 'Ler o documento' }));
    await waitFor(() => expect(screen.getByRole('button', { name: 'Guardar 4 placas previstas' })).toBeTruthy());
    fireEvent.click(screen.getAllByRole('button', { name: 'Tirar' })[1]!);
    fireEvent.click(screen.getByRole('button', { name: 'Guardar 3 placas previstas' }));
    expect(guardar).toHaveBeenCalledWith([expect.objectContaining({ descricao: 'Placa de porta' })]);
    expect(['Placa de porta', 'Sanitário feminino', 'Saída de emergência', 'Seta'].map(tipoPelaDescricao)).toEqual(['porta', 'sanitario', 'rota_de_fuga', 'direcional']);
  });

  it('UC-CVIA-11 o pedido falado aparece escrito para conferir; sem a leitura ligada, não oferece', async () => {
    const { unmount } = render(<LerPedido receber={vi.fn()} />);
    fireEvent.click(screen.getByRole('button', { name: /Ler o pedido do cliente/ }));
    expect(screen.queryByLabelText('Ou fale o pedido')).toBeNull();
    unmount();
    responde({ texto: 'Duas faixas de 3 por 0,70' });
    render(<LerPedido receber={vi.fn()} ouvir />);
    fireEvent.click(screen.getByRole('button', { name: /Ler o pedido do cliente/ }));
    fireEvent.change(screen.getByLabelText('Ou fale o pedido'), { target: { files: [new File(['x'], 'p.mp3')] } });
    await waitFor(() => expect((screen.getByLabelText('Cole a mensagem do cliente') as HTMLTextAreaElement).value).toBe('Duas faixas de 3 por 0,70'));
    expect(chamadas()[0]![0]).toBe('/comunicacao-visual/api/ia/ouvir');
  });

  it('UC-CVSIM-01 a arte encosta nos quatro cantos, com perspectiva', () => {
    const cantos: Canto[] = [[0.1, 0.2], [0.9, 0.1], [0.8, 0.7], [0.2, 0.6]];
    ([[0, 0], [1, 0], [1, 1], [0, 1]] as Canto[]).forEach(([u, v], i) => { const [x, y] = projetar(cantos, u, v); expect(x).toBeCloseTo(cantos[i]![0], 6); expect(y).toBeCloseTo(cantos[i]![1], 6); });
    expect(projetar([[0, 0], [2, 0], [2, 1], [0, 1]], 0.5, 0.5)).toEqual([1, 0.5]);
  });

  it('UC-CVSIM-02 a pessoa escolhe foto e arte, puxa o canto, e a imagem salva sai com a arte e o aviso de simulação', async () => {
    const feito: { nome: string; a: unknown[] }[] = [];
    const ctx = new Proxy({} as Record<string, unknown>, { get: (o, k: string) => o[k] ?? ((...a: unknown[]) => { feito.push({ nome: k, a }); }), set: (o, k: string, v) => { o[k] = v; return true; } });
    vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue(ctx as never);
    const salva = vi.spyOn(HTMLCanvasElement.prototype, 'toBlob').mockImplementation((cb) => cb(new Blob(['x'])));
    const baixou = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) { feito.push({ nome: 'baixar', a: [this.download] }); });
    Object.assign(URL, { createObjectURL: (f: File | Blob) => `blob:${(f as File).name ?? 'saida'}`, revokeObjectURL: () => undefined });
    vi.stubGlobal('Image', class { onload?: () => void; onerror?: () => void; naturalWidth = 800; naturalHeight = 400; nome = ''; set src(v: string) { this.nome = v; queueMicrotask(() => (v.includes('ruim') ? this.onerror : this.onload)?.()); } });
    const { unmount } = render(<SimularNaFoto fotos={[{ id: 1, url: '/f/ruim' }, { id: 2, url: '/f/fachada' }]} />); // UC-CVSIM-03
    fireEvent.click(screen.getByRole('button', { name: 'Usar a foto 1 da visita' }));
    expect((await screen.findByRole('alert')).textContent).toContain('Esta foto não abriu');
    fireEvent.click(screen.getByRole('button', { name: 'Usar a foto 2 da visita' }));
    await screen.findByText('Agora escolha a imagem da arte.');
    expect(screen.queryByRole('button', { name: /Usar a foto/ })).toBeNull();
    unmount();
    render(<SimularNaFoto />);
    const arquivo = (rotulo: string, nome: string) => fireEvent.change(screen.getByLabelText(rotulo), { target: { files: [new File(['x'], nome, { type: 'image/png' })] } });
    arquivo('Foto da fachada', 'ruim.png');
    expect((await screen.findByRole('alert')).textContent).toContain('não abriu');
    arquivo('Foto da fachada', 'fachada.png');
    await screen.findByText('Agora escolha a imagem da arte.');
    expect(screen.queryByRole('button', { name: 'Baixar a simulação' })).toBeNull();
    arquivo('Imagem da arte', 'arte.png');
    const canto = await screen.findByRole('button', { name: 'Canto 1' });
    const artes = () => feito.filter((f) => f.nome === 'drawImage' && (f.a[0] as { nome: string }).nome === 'blob:arte.png');
    await waitFor(() => expect(artes().length).toBeGreaterThan(0)); // o desenho vem depois da tela
    expect(artes().length % (14 * 14 * 2)).toBe(0); // a arte inteira, em triângulos
    expect(feito.filter((f) => f.nome === 'fillText').at(-1)!.a[0]).toContain('Simulação');

    const quadro = canto.parentElement!;
    quadro.getBoundingClientRect = () => ({ left: 0, top: 0, width: 200, height: 100 }) as DOMRect;
    fireEvent(quadro, new MouseEvent('pointermove', { bubbles: true, clientX: 150, clientY: 90 }));
    expect(canto.style.left).toBe('25%'); // sem segurar o canto, nada mexe
    fireEvent(canto, new MouseEvent('pointerdown', { bubbles: true }));
    fireEvent(quadro, new MouseEvent('pointermove', { bubbles: true, clientX: 20, clientY: 10 }));
    expect([canto.style.left, canto.style.top]).toEqual(['10%', '10%']);
    fireEvent(quadro, new MouseEvent('pointermove', { bubbles: true, clientX: -50, clientY: 10 }));
    expect(canto.style.left).toBe('0%'); // não sai da foto
    fireEvent(quadro, new MouseEvent('pointerup', { bubbles: true }));
    fireEvent(quadro, new MouseEvent('pointermove', { bubbles: true, clientX: 100, clientY: 50 }));
    expect(canto.style.left).toBe('0%');
    fireEvent.keyDown(canto, { key: 'ArrowRight' }); // pelo teclado também
    expect(canto.style.left).toBe('1%');
    // O desenho seguiu o canto: o primeiro triângulo da arte começa em 1% × 10% da foto de 800 × 400.
    const pinturas = feito.filter((f) => f.nome === 'moveTo').slice(-14 * 14 * 2);
    expect((pinturas[0]!.a as number[]).map(Math.round)).toEqual([8, 40]);

    fireEvent.click(screen.getByRole('button', { name: 'Baixar a simulação' }));
    expect(salva).toHaveBeenCalledTimes(1);
    expect(feito.at(-1)).toEqual({ nome: 'baixar', a: ['simulacao.jpg'] });
    baixou.mockRestore();
    vi.restoreAllMocks();
  });
});
