/**
 * A pílula SEFAZ da lista de NF-e informa — nunca renderiza "Status" nu.
 *
 * @covers-us UC-FNFE-03
 *
 * POR QUE ESTE TESTE É DE RENDER: o defeito de 2026-09-04 não estava no dicionário — estava no
 * `??` da linha 286 do `Nfe.tsx`, que trocava o código desconhecido por `label: 'Status'`. Um
 * assert sobre o mapa provaria que o backend traduz; só o render prova que a CONTADORA vê algo.
 * Presença de chave não é comportamento (LC-11).
 *
 * AS DUAS CENAS SÃO O PRINT DE PRODUÇÃO, não hipótese. Medido em biz=1 em 2026-09-04
 * (`SELECT cstat, status FROM nfe_emissoes WHERE business_id=1`): das 9 emissões, 2 são modelo 55
 * e são exatamente estas — id=18 com `cstat=781` e id=235 com `cstat` NULL e `status='inutilizada'`.
 * Na tela apareciam como "781 Status" e "— Status".
 *
 * LIMITE HONESTO: aqui o mapa `sefazCodes` é montado à mão com os textos oficiais. Que o BACKEND
 * de fato os produza a partir da tabela da SEFAZ é contrato de outro arquivo —
 * `NfeCockpitMultiTenantTest::UC-FNFE-03`, com bite-test próprio. Este prova o consumo; aquele, a
 * origem. Nenhum dos dois sozinho fecha o UC.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  // O FxShell lê o menu (`shell.menu`) para decidir a aba do DAS; sem menu, ela não aparece.
  usePage: () => ({ props: {} }),
  Head: () => null,
  Link: ({ children }: { children: React.ReactNode }) => <a href="#">{children}</a>,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
  router: { visit: vi.fn(), get: vi.fn(), post: vi.fn() },
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));

import Nfe from '@/Pages/Fiscal/Nfe';
import { sefazPill } from '@/Pages/Fiscal/_lib/fiscal-helpers';

// Só o 781 — de propósito. O 709/716 do mesmo business e o `cstat` nulo NÃO estão aqui, para que
// o teste exercite os dois caminhos de fallback com o mapa realista que o backend serviria.
const sefazCodes = {
  781: { tone: 'bad' as const, label: 'Emissor não habilitado para emissão da NFC-e', hint: '' },
};

const nota = (over: Record<string, unknown>) => ({
  id: 1, num: 1, serie: 1, modelo: 55, key: null,
  status: 'rejeitada', cstat: 781, motivo: null, value: 0,
  emittedAtIso: null, when: null, transactionId: null,
  dest: '—', cnpj: null, cpf: null, uf: null, items: null, cancelavel: false,
  ...over,
});

const cena = (data: ReturnType<typeof nota>[]) => ({
  filters: { search: '', status: 'todas' as const, tab: 'saida_nfe' as const },
  counts: {
    total: 9, nfe: 2, nfce: 7, autorizadas: 0,
    rejeitadas: 6, processando: 0, canceladas: 0, cancelaveis: 0,
  },
  sefazCodes,
  rows: { data, meta: { current_page: 1, last_page: 1, total: data.length, per_page: 50 } },
});

const pilulas = () =>
  Array.from(document.querySelectorAll<HTMLElement>('.fx-table tbody .fx-sefaz'));

/**
 * O RÓTULO, isolado do código — e é aqui que mora a mordida.
 *
 * Ler `textContent` da pílula inteira NÃO serve: os dois `<span>` são adjacentes, então a
 * regressão renderiza a string colada `"—Status"`, e um regex com fronteira de palavra
 * (`/\sStatus\s/`) passa verde sobre o defeito. Foi o que aconteceu na 1ª versão deste arquivo:
 * 4 de 7 casos passavam com a regressão reintroduzida. Medir o `.lbl` é medir o que o código
 * escolheu como rótulo.
 */
const rotulos = () =>
  Array.from(document.querySelectorAll<HTMLElement>('.fx-table tbody .fx-sefaz .lbl'))
    .map((el) => (el.textContent ?? '').trim());

describe('UC-FNFE-03 · a pílula SEFAZ na lista', () => {
  it('a palavra "Status" nunca chega sozinha à tela — nas duas linhas reais de biz=1', () => {
    render(
      <Nfe {...cena([
        nota({ id: 18, num: 1, cstat: 781, status: 'rejeitada' }),
        nota({ id: 235, num: 2, cstat: 0, status: 'inutilizada' }),
      ])} />,
    );

    const labels = rotulos();
    expect(labels).toHaveLength(2);

    // A regressão exata: o fallback `{ label: 'Status' }` vazando como se fosse rótulo.
    for (const l of labels) {
      expect(l).not.toBe('Status');
      expect(l).not.toBe('');
    }
    expect(labels[0]).toContain('Emissor não habilitado');
    expect(labels[1]).toBe('Inutilizada');
  });

  it('cStat conhecido mostra o texto oficial da SEFAZ, não um apelido', () => {
    render(<Nfe {...cena([nota({ id: 18, cstat: 781, status: 'rejeitada' })])} />);

    expect(rotulos()[0]).toBe('Emissor não habilitado para emissão da NFC-e');
    expect(pilulas()[0]?.className).toContain('bad');
  });

  it('sem cStat, a pílula cai no status de domínio — "Inutilizada", não "—"', () => {
    render(<Nfe {...cena([nota({ id: 235, cstat: 0, status: 'inutilizada' })])} />);

    expect(rotulos()[0]).toBe('Inutilizada');
  });

  it('cStat presente mas fora da tabela mantém o número visível e não finge saber o que é', () => {
    render(<Nfe {...cena([nota({ id: 99, cstat: 424242, status: 'rejeitada' })])} />);

    expect(rotulos()[0]).toBe('Rejeitada · código 424242 não catalogado');
  });

  it('o tooltip traz o motivo que a SEFAZ gravou naquela nota, com o item citado', () => {
    // O `[nItem:1]` é o que separa "algum NCM está errado" de "o NCM do item 1 está errado" —
    // e é exatamente o texto que a SEFAZ gravou na nota id=8 de biz=1.
    render(
      <Nfe {...cena([
        nota({ id: 8, cstat: 781, motivo: 'Rejeicao: Informado NCM inexistente [nItem:1]' }),
      ])} />,
    );

    expect(pilulas()[0]?.getAttribute('title')).toBe('Rejeicao: Informado NCM inexistente [nItem:1]');
  });
});

describe('UC-FNFE-03 · nota cancelada ou inutilizada mostra a própria situação, não o cstat de antes dela', () => {
  afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
  });

  const codigos = { ...sefazCodes, 100: { tone: 'ok' as const, label: 'Autorizado o uso da NF-e', hint: '' } };
  const RECUSA = 'Rejeicao: Emissor nao habilitado para emissao da NF-e/NFC-e';
  const inutilizada = nota({ id: 9, num: 9, cstat: 781, status: 'inutilizada', motivo: RECUSA });
  const cancelada = nota({ id: 10, num: 10, cstat: 100, status: 'cancelada', motivo: 'Autorizado o uso da NF-e' });
  const recusada = nota({ id: 11, num: 11, cstat: 781, status: 'rejeitada', motivo: RECUSA });
  const linhas = () => Array.from(document.querySelectorAll<HTMLElement>('.fx-table tbody tr'));

  it('inutilizada depois de recusada: "Inutilizada", sem a recusa em vermelho e sem "ação"', () => {
    render(<Nfe {...cena([inutilizada, recusada])} />);

    const [morta, viva] = linhas();
    expect(rotulos()).toEqual(['Inutilizada', 'Emissor não habilitado para emissão da NFC-e']);
    expect(morta!.querySelector('.fx-rej')).toBeNull();
    expect(morta!.querySelector('.fx-timepill')).toBeNull();
    // Controle: a recusada de verdade continua pedindo ação, com o motivo.
    expect(viva!.querySelector('.fx-rej')?.textContent).toContain(RECUSA);
    expect(viva!.querySelector('.fx-timepill')?.textContent).toBe('ação');
    // A recusa antiga não se perde: fica no tooltip.
    expect(pilulas()[0]?.getAttribute('title')).toContain(RECUSA);
  });

  it('trocada por outra nota, sem inutilização na SEFAZ: "Substituída", com o aviso; na SEFAZ: "Inutilizada"', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ itens: [], eventos: [], auditoria: [], cliente: null }) })));
    render(<Nfe {...cena([{ ...inutilizada, inutilizadaNaSefaz: false }, { ...inutilizada, id: 12, num: 12, inutilizadaNaSefaz: true }])} />);

    expect(rotulos()).toEqual(['Substituída', 'Inutilizada']);
    const [aberta, fechada] = pilulas().map((p) => p.getAttribute('title') ?? '');
    expect(aberta).toContain('não tem registro da inutilização deste número na SEFAZ');
    expect(aberta).toContain(RECUSA);
    expect(fechada).not.toContain('não tem registro');
    // Nenhuma das duas pede "ação" nem conta no topo: a nota já foi refeita.
    expect(linhas().map((l) => l.querySelector('.fx-timepill'))).toEqual([null, null]);

    fireEvent.click(linhas()[0]!);
    const gaveta = await screen.findByRole('dialog');
    expect(gaveta.querySelector('.fx-drawer-status-row .fx-sefaz')?.textContent).toBe('Substituída');
    expect(gaveta.querySelector('.fx-drawer-hint')?.textContent).toContain('confira com o contador');
  });

  it('o topo conta as notas da empresa inteira, sem dizer que são do mês', () => {
    render(<Nfe {...cena([inutilizada])} />);

    expect(document.body.textContent).toContain('Modelos 55 + 65 · 9 notas · 6 requerem ação');
    expect(document.body.textContent).not.toContain('no mês');
  });

  it('cancelada nunca aparece como autorizada (o cstat gravado continua 100)', () => {
    render(<Nfe {...{ ...cena([cancelada]), sefazCodes: codigos }} />);

    expect(rotulos()).toEqual(['Cancelada']);
    expect(pilulas()[0]?.className).toContain('bad');
    expect(pilulas()[0]?.getAttribute('title')).not.toContain('Autorizado');
    expect(linhas()[0]!.querySelector('.fx-timepill')).toBeNull();
  });

  it.each([
    ['inutilizada', inutilizada, 'Inutilizada'],
    ['cancelada', cancelada, 'Cancelada'],
  ])('a gaveta da %s mostra o mesmo selo da lista, sem o cstat', async (_nome, linha, rotulo) => {
    vi.stubGlobal('fetch', vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ itens: [], eventos: [], auditoria: [], cliente: null }) })));
    render(<Nfe {...{ ...cena([linha]), sefazCodes: codigos }} />);
    fireEvent.click(linhas()[0]!);

    const gaveta = await screen.findByRole('dialog');
    await waitFor(() => expect(gaveta.querySelector('.fx-drawer-status-row .fx-sefaz')?.textContent).toBe(rotulo));
    expect(gaveta.querySelector('.fx-drawer-rej')).toBeNull();
  });
});

describe('UC-FNFE-03 · sefazPill (unidade)', () => {
  it('prefere o motivo da nota ao hint genérico do mapa', () => {
    const mapa = { 100: { tone: 'ok' as const, label: 'Autorizado o uso da NF-e', hint: 'genérico' } };

    expect(sefazPill({ cstat: 100, status: 'autorizada', motivo: 'texto da SEFAZ' }, mapa).hint)
      .toBe('texto da SEFAZ');
    expect(sefazPill({ cstat: 100, status: 'autorizada', motivo: '   ' }, mapa).hint)
      .toBe('genérico');
  });

  it('status de domínio desconhecido não inventa rótulo nem estoura', () => {
    const r = sefazPill({ cstat: 0, status: 'estado_que_nao_existe', motivo: null }, {});

    expect(r.label).toBe('Status desconhecido');
    expect(r.tone).toBe('warn');
  });
});
