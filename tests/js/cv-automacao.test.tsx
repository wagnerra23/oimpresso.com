/**
 * Automação e IA da gráfica na tela.
 *   UC-CVAUT-01 · o ritmo aprendido só grava quando a pessoa aceita;
 *   UC-CVAUT-02 · o aviso leva à OS;            UC-CVAUT-04 · a sugestão mostra a ordem;
 *   UC-CVAUT-05 · o preço parecido só informa;  UC-CVAUT-06 · o texto de retorno é para copiar;
 *   UC-CVAUT-07 · a arte revisada mostra trecho e correção;  UC-CVAUT-08 · o pedido lido volta para a calculadora.
 * O que NÃO prova: as contas e o limite de IA (Pest AutomacaoDaGraficaContratoTest).
 */
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';

let uso: { respostas: number; franquia: number; parada: boolean } | null = { respostas: 1, franquia: 100, parada: false };
vi.mock('@inertiajs/react', () => ({ usePage: () => ({ props: { jana: { uso } } }), Link: ({ children, href }: { children?: ReactNode; href?: string }) => <a href={href}>{children}</a> }));

import { LerPedido, PrecisaDeAtencao, PrecoParecido, TextoDaArte, type DadosDaAutomacao } from '@/Pages/ComunicacaoVisual/_components/Automacao';

const contrato = (id: string) => document.querySelector(`[data-contract="${id}"]`);
const responde = (corpo: unknown, ok = true) => { const f = vi.fn().mockResolvedValue({ ok, status: ok ? 200 : 422, json: () => Promise.resolve(corpo) }); vi.stubGlobal('fetch', f); return f; };
const agir = (fn: () => Promise<unknown>) => { void fn(); };
afterEach(() => { cleanup(); vi.useRealTimers(); vi.unstubAllGlobals(); });

const DADOS: DadosDaAutomacao = {
  avisos: [{ tipo: 'atrasar', texto: 'OS-1 fica pronta em 27/10, e o prazo é 23/10.', os_id: 1 }, { tipo: 'material', texto: 'Lona dura mais 4 dias.', os_id: null }],
  aprendido: { m2_por_dia: 24, dias: 5 },
  juntar: { trocas_hoje: 3, trocas: 1, ordem: [{ item_id: 1, numero: 'OS-1', descricao: 'Banner', material: 'Lona' }] },
  retornos: [{ orcamento_id: 9, numero: 'ORC-9', cliente: 'Marina', dias: 5, total: 150, texto: 'Oi Marina, tudo bem?' }],
};

describe('painel', () => {
  it('UC-CVAUT-01/02/04 · avisos com link, ritmo que a pessoa aceita e a ordem sugerida', async () => {
    const f = responde({});
    render(<PrecisaDeAtencao d={DADOS} m2PorDia={10} podeCadastrar ocupado={false} agir={agir} />);
    expect(screen.getByRole('link', { name: /OS-1 fica pronta/ }).getAttribute('href')).toBe('/comunicacao-visual/ordens/1');
    expect(contrato('juntar')?.textContent).toContain('1 vez em vez de 3');
    fireEvent.click(screen.getByRole('button', { name: 'Ver a ordem' }));
    expect(contrato('juntar')?.textContent).toContain('OS-1, Banner, Lona');
    expect(f).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Usar 24 m²' }));
    await waitFor(() => expect(f.mock.calls[0]).toMatchObject(['/comunicacao-visual/api/recursos/painel_producao/ajustes', { method: 'PUT', body: '{"m2_por_dia":24}' }]));
  });

  it('UC-CVAUT-06 · copiar o texto não chama o servidor', async () => {
    const f = responde({});
    const escrever = vi.fn().mockResolvedValue(undefined);
    Object.defineProperty(navigator, 'clipboard', { value: { writeText: escrever }, configurable: true });
    render(<PrecisaDeAtencao d={{ ...DADOS, avisos: [], juntar: null }} m2PorDia={24} podeCadastrar ocupado={false} agir={agir} />);
    expect(contrato('avisos')?.textContent).toContain('Nada fora do normal hoje');
    expect(contrato('aprendido')).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Copiar o texto do ORC-9' }));
    await waitFor(() => expect(screen.getByRole('button', { name: 'Copiar o texto do ORC-9' }).textContent).toContain('Copiado'));
    expect(escrever).toHaveBeenCalledWith('Oi Marina, tudo bem?');
    expect(f).not.toHaveBeenCalled();
  });
});

describe('ajudas', () => {
  it('UC-CVAUT-05 · preço parecido aparece depois da medida', async () => {
    vi.useFakeTimers();
    const f = responde({ parecido: { trabalhos: 3, meio: 45, menor: 40, maior: 60 } });
    render(<PrecoParecido materialId={3} area={2} />);
    await act(async () => { await vi.advanceTimersByTimeAsync(700); });
    expect(f.mock.calls[0]![0]).toBe('/comunicacao-visual/api/preco-parecido?material_id=3&area=2');
    expect(contrato('preco-parecido')?.textContent).toMatch(/Em 3 trabalhos parecidos você cobrou R\$\s45,00/);
  });

  it('UC-CVAUT-07 · revisa só arquivo que a IA lê, e a recusa aparece', async () => {
    const { container } = render(<TextoDaArte osId={1} arquivoId={2} nome="arte.cdr" podeMudar />);
    expect(container.textContent).toBe('');
    cleanup();
    responde({ message: 'A sua empresa chegou no limite de IA deste mês.' }, false);
    render(<TextoDaArte osId={1} arquivoId={2} nome="arte.PDF" podeMudar />);
    fireEvent.click(screen.getByRole('button', { name: /Revisar o texto com IA/ }));
    await waitFor(() => expect(screen.getByRole('alert').textContent).toContain('limite de IA'));
    responde({ legivel: true, erros: [{ trecho: 'Promossão', sugestao: 'Promoção', motivo: 'ortografia' }] });
    fireEvent.click(screen.getByRole('button', { name: /Revisar o texto com IA/ }));
    await waitFor(() => expect(contrato('texto-da-arte')?.textContent).toContain('“Promossão” deveria ser “Promoção” (ortografia)'));
  });

  it('UC-CVAUT-07/08 · sem IA disponível, os dois botões ficam apagados e dizem por quê', () => {
    uso = null;
    render(<><TextoDaArte osId={1} arquivoId={2} nome="arte.png" podeMudar /><LerPedido receber={vi.fn()} /></>);
    for (const b of screen.getAllByRole('button')) expect((b as HTMLButtonElement).disabled).toBe(true);
    expect(screen.getAllByText('Sem IA disponível neste mês.')).toHaveLength(2);
    uso = { respostas: 1, franquia: 100, parada: false };
  });

  it('UC-CVAUT-08 · o pedido colado volta como peças', async () => {
    const pecas = [{ descricao: 'Faixa', largura_m: 3, altura_m: 0.7, quantidade: 2, material_id: 3 }];
    const f = responde({ pecas, prazo: '2026-10-28' });
    const receber = vi.fn();
    render(<LerPedido receber={receber} />);
    fireEvent.click(screen.getByRole('button', { name: /Ler o pedido do cliente/ }));
    expect((screen.getByRole('button', { name: 'Preencher as peças' }) as HTMLButtonElement).disabled).toBe(true);
    fireEvent.change(screen.getByLabelText('Cole a mensagem do cliente'), { target: { value: '2 faixas 3m x 70cm' } });
    fireEvent.click(screen.getByRole('button', { name: 'Preencher as peças' }));
    await waitFor(() => expect(receber).toHaveBeenCalledWith(pecas, '2026-10-28'));
    const envio = f.mock.calls[0]![1];
    expect((envio.body as FormData).get('texto')).toBe('2 faixas 3m x 70cm');
    expect(envio.headers['Content-Type']).toBeUndefined();
  });
});
