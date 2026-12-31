// @covers-us US-FIN-118
// UC-FUNI-12..16 · Financeiro/Unificado — a gaveta do título só mostra o que é verdade, e dar
// baixa sempre passa por uma confirmação.
//
// ── POR QUE ESTE ARQUIVO EXISTE ──────────────────────────────────────────────
// Usabilidade 2026-12-11: a gaveta gerava pergunta de suporte porque mostrava coisa inventada —
// um "Histórico" montado a partir do id da linha (edições de valor que nunca aconteceram),
// comentários que só existiam no navegador e saíam com o nome de outra pessoa,
// "Conciliado com extrato · 100% match" em todo título pago e um quadro Fiscal com ISS/DAS
// fixos. E o Espaço dava baixa direto, sem confirmar; o "Marcar pago (N)" também.
//
// ── A MORDIDA ────────────────────────────────────────────────────────────────
//   - UC-FUNI-13: voltar o botão do lote para `submitBulk('baixar')` direto, ou tirar a
//     confirmação, derruba o caso "abre a confirmação" (fonte) e o componente some.
//   - UC-FUNI-14: voltar ao histórico derivado do row (sem fetch) derruba os três casos —
//     nenhum pedido a `/audit` e eventos aparecem sem o servidor ter mandado.
//   - UC-FUNI-15: voltar ao localStorage derruba os casos — nenhum GET/POST a `/comments`.
//   - UC-FUNI-12/16: voltar `onBaixar(selectedId)` no Espaço, ou o texto "100% match"/ISS 5%,
//     derruba as checagens de fonte.
//
// ── O QUE **NÃO** PROVA (resíduo declarado) ──────────────────────────────────
//   - UC-FUNI-12 e UC-FUNI-16 são lidos na FONTE do Index.tsx (a página inteira não monta em
//     jsdom sem o Inertia real). Provam que o handler e o texto mudaram, não o clique no browser.
//   - Nada sobre VALOR: nenhum assert calcula dinheiro; o payload do lote (`action: baixar`,
//     `payload: {}`) é o mesmo de antes e é defendido no Pest (`UnificadoBulkGuardTest`).
//   - Nada sobre o servidor: as rotas `/audit` e `/comments` são do `UnificadoController`; aqui o
//     fetch é simulado.
//
// Comando local: npx vitest run tests/js/financeiro-unificado-usabilidade.test.tsx

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent, waitFor } from '@testing-library/react';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

import { avisoVencimento } from '@/Pages/Financeiro/Unificado/_lib/aviso-vencimento';
import { finFrescorInfo } from '@/Pages/Financeiro/Unificado/_components/FinPillFrescor';
import { FinAuditTrail, descreverMudanca } from '@/Pages/Financeiro/Unificado/_components/FinAuditTrail';
import { FinCommentsThread } from '@/Pages/Financeiro/Unificado/_components/FinCommentsThread';
import { FinBaixaLoteConfirm } from '@/Pages/Financeiro/Unificado/_components/FinBaixaLoteConfirm';

const BASE = resolve(__dirname, '../../resources/js/Pages/Financeiro/Unificado');
const fonteIndex = () => readFileSync(resolve(BASE, 'Index.tsx'), 'utf8');

function respostaJson(body: unknown, status = 200) {
  return Promise.resolve({ ok: status >= 200 && status < 300, status, json: () => Promise.resolve(body) } as Response);
}

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('UC-FUNI-12 · Espaço abre a gaveta de baixa, não baixa direto', () => {
  it('o atalho de Espaço chama openBaixa e não há mais POST direto de /baixar no Index', () => {
    const src = fonteIndex();
    const inicio = src.indexOf("if (!inEditable && e.key === ' ' && selectedId !== null)");
    expect(inicio).toBeGreaterThan(-1);
    const bloco = src.slice(inicio, src.indexOf('return;', inicio));
    expect(bloco.includes('openBaixa(selectedId)')).toBe(true);
    expect(bloco.includes('onBaixar(selectedId)')).toBe(false);
    expect(/router\.post\(`\/financeiro\/unificado\/\$\{id\}\/baixar`/.test(src)).toBe(false);
  });
});

describe('UC-FUNI-13 · Baixa em lote pede confirmação', () => {
  it('o botão do lote abre a confirmação em vez de baixar', () => {
    const src = fonteIndex();
    expect(src.includes('onClick={() => setBulkBaixaOpen(true)}')).toBe(true);
    expect(src.includes('<FinBaixaLoteConfirm')).toBe(true);
    expect(src.includes("onClick={() => submitBulk('baixar')}")).toBe(false);
  });

  it('a confirmação diz quantos títulos e como a baixa é registrada; liquidado fica de fora', () => {
    const onConfirmar = vi.fn();
    render(
      <FinBaixaLoteConfirm
        open
        onClose={() => {}}
        selecionados={[{ id: 1, status: 'aberto' }, { id: 2, status: 'atrasado' }, { id: 3, status: 'pago' }]}
        onConfirmar={onConfirmar}
      />,
    );
    expect(screen.getByText('Dar baixa em 2 títulos?')).toBeTruthy();
    expect(screen.getByText(/forma de pagamento Transferência/)).toBeTruthy();
    expect(screen.getByTestId('fin-baixa-lote-liquidados').textContent).toContain('1 selecionado já está pago');
    expect(onConfirmar).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Dar baixa em 2 títulos' }));
    expect(onConfirmar).toHaveBeenCalledTimes(1);
  });

  it('UC-FUNI-22: pagamento rejeitado ou pendente fica de fora do lote, e a tela diz', () => {
    render(
      <FinBaixaLoteConfirm
        open onClose={() => {}} onConfirmar={vi.fn()}
        selecionados={[
          { id: 1, status: 'aberto', kind: 'payable', aprovacao_status: 'aprovado' },
          { id: 2, status: 'aberto', kind: 'payable', aprovacao_status: 'rejeitado' },
          { id: 3, status: 'aberto', kind: 'payable', aprovacao_status: 'pendente' },
        ]}
      />,
    );
    expect(screen.getByText('Dar baixa em 1 título?')).toBeTruthy();
    expect(screen.getByTestId('fin-baixa-lote-sem-aprovacao').textContent).toContain('2 pagamentos sem aprovação ficam');
  });

  it('só títulos já pagos: não há botão de confirmar', () => {
    render(<FinBaixaLoteConfirm open onClose={() => {}} selecionados={[{ id: 3, status: 'recebido' }]} onConfirmar={vi.fn()} />);
    expect(screen.getByText('Nenhum título para dar baixa')).toBeTruthy();
    expect(screen.queryByRole('button', { name: /^Dar baixa/ })).toBeNull();
  });
});

describe('UC-FUNI-14 · Histórico do título vem do servidor', () => {
  it('pede /audit do título e mostra só o que veio, com o campo em português', async () => {
    const fetchMock = vi.fn(() => respostaJson({
      entries: [
        { id: 9, when: '10/12 14:05', who: 'Ana Souza', action: 'editou', event: 'updated', diff: { field: 'status', from: 'aberto', to: 'quitado' } },
      ],
      total: 1,
    }));
    vi.stubGlobal('fetch', fetchMock);
    render(<FinAuditTrail tituloId={42} />);
    expect(screen.getByText('Carregando histórico…')).toBeTruthy();
    await screen.findByText('Ana Souza');
    expect(fetchMock).toHaveBeenCalledWith('/financeiro/unificado/42/audit', expect.anything());
    expect(screen.getByText('Situação: em aberto → quitado')).toBeTruthy();
    expect(screen.getByText('1 alteração')).toBeTruthy();
  });

  it('UC-FUNI-48 · o desfeito mostra a frase com o motivo, e a conta mudar de situação lê o histórico de novo', async () => {
    const fetchMock = vi.fn(() => respostaJson({ entries: [{ id: 3, when: '30/12 10:00', who: 'Ana', action: 'alterou', event: null, texto: 'Recebimento desfeito. Motivo: conta errada' }], total: 1 }));
    vi.stubGlobal('fetch', fetchMock);
    const { rerender } = render(<FinAuditTrail tituloId={5} versao="recebido" />);
    await screen.findByText('Recebimento desfeito. Motivo: conta errada');
    expect(screen.queryByText('alterou')).toBeNull();
    rerender(<FinAuditTrail tituloId={5} versao="aberto" />);
    await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(2));
  });

  it('UC-FUNI-49 · a tecla R não abre o pagamento de conta que espera aprovação', () => {
    const src = fonteIndex();
    const i = src.indexOf("if (e.key === 'r' && !inEditable && selectedId !== null)");
    expect(src.slice(i, i + 700)).toContain('if (!semAprovacaoParaPagar(row)) openBaixa(selectedId);');
  });

  it('sem registro: "Nenhuma alteração registrada" e nenhum evento inventado', async () => {
    vi.stubGlobal('fetch', vi.fn(() => respostaJson({ entries: [], total: 0 })));
    const { container } = render(<FinAuditTrail tituloId={7} />);
    await screen.findByText('Nenhuma alteração registrada.');
    expect(container.querySelectorAll('.fin-audit-row').length).toBe(0);
  });

  it('erro do servidor: avisa, sem lista', async () => {
    vi.stubGlobal('fetch', vi.fn(() => respostaJson({}, 500)));
    const { container } = render(<FinAuditTrail tituloId={7} />);
    await screen.findByRole('alert');
    expect(container.querySelectorAll('.fin-audit-row').length).toBe(0);
  });

  it('campo que não é do título não vira texto técnico', () => {
    expect(descreverMudanca({ field: 'metadata', from: 1, to: 2 })).toBeNull();
    expect(descreverMudanca({ field: 'cliente_id', from: 1, to: 2 })).toBe('Cliente alterado');
  });
});

describe('UC-FUNI-15 · Comentários gravados no servidor, com o nome de quem escreveu', () => {
  it('lista pelo GET e grava pelo POST; o autor vem do servidor', async () => {
    const fetchMock = vi.fn((url: string, init?: RequestInit) => {
      if (init?.method === 'POST') {
        return respostaJson({ comment: { id: 2, body: 'Conferi o valor', author: 'Bruno Lima', when: '11/12 09:00' } }, 201);
      }
      return respostaJson({ comments: [{ id: 1, body: 'Cliente pediu boleto', author: 'Ana Souza', when: '10/12 08:00' }], total: 1 });
    });
    vi.stubGlobal('fetch', fetchMock);
    render(<FinCommentsThread tituloId={42} />);
    await screen.findByText('Cliente pediu boleto');
    expect(fetchMock).toHaveBeenCalledWith('/financeiro/unificado/42/comments', expect.anything());

    fireEvent.change(screen.getByLabelText('Novo comentário'), { target: { value: 'Conferi o valor' } });
    fireEvent.click(screen.getByRole('button', { name: 'Comentar' }));
    await screen.findByText('Bruno Lima');
    const post = fetchMock.mock.calls.find(([, init]) => init?.method === 'POST');
    expect(post?.[0]).toBe('/financeiro/unificado/42/comments');
    expect(JSON.parse(String(post?.[1]?.body))).toEqual({ body: 'Conferi o valor' });
    // não grava no navegador
    expect(window.localStorage.getItem('oimpresso.financeiro.comments')).toBeNull();
  });

  it('falha ao salvar: avisa e mantém o texto', async () => {
    vi.stubGlobal('fetch', vi.fn((_u: string, init?: RequestInit) =>
      init?.method === 'POST' ? respostaJson({}, 500) : respostaJson({ comments: [], total: 0 })));
    render(<FinCommentsThread tituloId={5} />);
    await screen.findByText('nenhum ainda');
    const campo = screen.getByLabelText('Novo comentário') as HTMLTextAreaElement;
    fireEvent.change(campo, { target: { value: 'teste' } });
    fireEvent.click(screen.getByRole('button', { name: 'Comentar' }));
    await waitFor(() => expect(screen.getByRole('alert').textContent).toContain('Não foi possível salvar'));
    expect(campo.value).toBe('teste');
  });
});

describe('UC-FUNI-16 · Gaveta sem conciliação nem imposto inventados', () => {
  it('não há mais "100% match", nem ISS/DAS/regime fixos no Index', () => {
    const src = fonteIndex();
    const proibidos = ['100% match', 'Conciliado com extrato bancário', 'ISS retido · 5%', 'No DAS do mês', 'Simples Nacional', "'Conciliado'"];
    expect(proibidos.filter((t) => src.includes(t))).toEqual([]);
    // a retenção real da NFS-e (UC-FUNI-09) continua
    expect(src.includes('data-contract="retencao-nfse"')).toBe(true);
  });
});

describe('UC-FUNI-28 · O aviso da gaveta fala a verdade sobre o vencimento', () => {
  it('conta a receber se cobra, conta a pagar se paga', () => {
    expect(avisoVencimento('receivable', 'atrasado', -20, 'Cliente').head).toBe('Vencida há 20 dias — cobrar.');
    expect(avisoVencimento('payable', 'atrasado', -20, 'Fornecedor').head).toBe('Vencida há 20 dias — pagar.');
    expect(avisoVencimento('payable', 'atrasado', -1, null)).toMatchObject({ head: 'Vencida há 1 dia — pagar.', sub: 'Pagamento pendente.' });
    expect(avisoVencimento('payable', 'vencendo', 0, null)).toMatchObject({ head: 'Vence hoje — preparar pagamento.', sub: 'Prepare o pagamento.' });
    expect(avisoVencimento('receivable', 'vencendo', 3, null).head).toBe('Vence em 3 dias.');
  });

  it('o selo de dias conta pelo dia do Brasil: 02/12 visto em 22/12 são 20 dias, e hoje é hoje', () => {
    const fuso = process.env.TZ;
    process.env.TZ = 'America/Sao_Paulo';
    try {
      const hoje = new Date(2026, 11, 22, 9);
      expect(hoje.getTimezoneOffset()).toBe(180); // anti-vácuo: em UTC o erro não aparece
      expect(finFrescorInfo({ vencimento: '2026-12-02' }, hoje).label).toBe('20d em atraso');
      expect(finFrescorInfo({ vencimento: '2026-12-22' }, hoje).label).toBe('vence hoje');
    } finally {
      if (fuso === undefined) delete process.env.TZ;
      else process.env.TZ = fuso;
    }
  });
});

describe('UC-FUNI-43 · A recusa do plano em lote aparece na gaveta', () => {
  it('o motivo do servidor vira aviso, e trocar a escolha limpa o aviso', () => {
    const src = fonteIndex();
    expect(src.includes('onError: (errs) => onErro?.(errs as Record<string, string>)')).toBe(true);
    expect(src.includes('(errs) => setBulkPlanoErro(Object.values(errs)[0]')).toBe(true);
    expect(/bulkPlanoErro && <p role="alert"/.test(src)).toBe(true);
    expect(src.includes('useEffect(() => setBulkPlanoErro(null), [bulkPlanoOpen, bulkPlanoId])')).toBe(true);
  });
});
