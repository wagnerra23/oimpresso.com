// Regressão — pickFinanceiroEntry escolhe a entry CERTA do grupo FINANÇAS por `active`.
//
// Bug (detectado em prod 2026-06-16, WR2 Sistemas): pós-ADR 0180 (26/mai) o grupo FINANÇAS
// virou 4 entries flat. O FinanceiroSubNav fazia `.find(group === 'financas')` → pegava
// SEMPRE a 1ª (Caixa). Resultado: /financeiro/unificado (e Fluxo/DRE/Impostos/Plano de
// Contas/Contas a Pagar/Cobrança) mostrava as abas do CAIXA e não destacava nada. Só as
// 4 telas do próprio Caixa funcionavam, por sorte de ser a 1ª. O fix seleciona a entry
// DONA do `active` (keys são únicas por entry). Este teste FALHA se a regressão voltar.
//
// Fixture = shell.menu real lido ao vivo de prod (window.history.state.page.props.shell.menu).

import { describe, it, expect } from 'vitest';
import { pickFinanceiroEntry, FINANCEIRO_SUBNAV_GHOSTS, type FinMenuEntry } from '@/Pages/Financeiro/_shared/financeiroMenu';

const MENU: FinMenuEntry[] = [
  {
    label: 'Caixa',
    group: 'financas',
    ghosts: [
      { key: 'caixa', label: 'Caixa', href: '/financeiro/caixa' },
      { key: 'conciliacao', label: 'Conciliação', href: '/financeiro/conciliacao' },
      { key: 'contas-bancarias', label: 'Contas Bancárias', href: '/financeiro/contas-bancarias' },
      { key: 'extrato', label: 'Extrato', href: '/financeiro/extrato' },
    ],
  },
  {
    label: 'Cobrança',
    group: 'financas',
    ghosts: [
      { key: 'cobranca', label: 'Cobrança', href: '/financeiro/cobranca' },
      { key: 'contas-receber', label: 'Contas a Receber', href: '/financeiro/contas-receber' },
      { key: 'gateway', label: 'Gateway', href: '/settings/payment-gateways' },
    ],
  },
  {
    label: 'Financeiro',
    group: 'financas',
    ghosts: [
      { key: 'unificado', label: 'Lançamentos', href: '/financeiro/unificado' },
      { key: 'contas-pagar', label: 'Contas a Pagar', href: '/financeiro/contas-pagar' },
      { key: 'fluxo', label: 'Fluxo de Caixa', href: '/financeiro/fluxo' },
      { key: 'dre', label: 'DRE', href: '/financeiro/dre' },
      { key: 'impostos', label: 'Impostos', href: '/financeiro/impostos' },
      { key: 'plano-contas', label: 'Plano de Contas', href: '/financeiro/plano-contas' },
    ],
  },
  {
    label: 'Cobrança Recorrente',
    group: 'financas',
    ghosts: [{ key: 'recurring-billing', label: 'Assinaturas', href: '/recurring-billing' }],
  },
];

describe('pickFinanceiroEntry — regressão ADR 0180 split (não cair sempre no Caixa)', () => {
  it('REGRESSÃO: active=unificado → entry "Financeiro" (hub), NÃO "Caixa"', () => {
    const e = pickFinanceiroEntry(MENU, 'unificado');
    expect(e?.label).toBe('Financeiro');
    expect(e?.label).not.toBe('Caixa'); // o bug pegava o Caixa (1ª do grupo)
    expect(e?.ghosts?.map((g) => g.key)).toEqual(
      expect.arrayContaining(['unificado', 'fluxo', 'dre', 'impostos', 'plano-contas']),
    );
  });

  it('cada página vai pra entry DONA do seu active key', () => {
    expect(pickFinanceiroEntry(MENU, 'caixa')?.label).toBe('Caixa');
    expect(pickFinanceiroEntry(MENU, 'conciliacao')?.label).toBe('Caixa');
    expect(pickFinanceiroEntry(MENU, 'extrato')?.label).toBe('Caixa');
    expect(pickFinanceiroEntry(MENU, 'cobranca')?.label).toBe('Cobrança');
    expect(pickFinanceiroEntry(MENU, 'contas-receber')?.label).toBe('Cobrança');
    expect(pickFinanceiroEntry(MENU, 'fluxo')?.label).toBe('Financeiro');
    expect(pickFinanceiroEntry(MENU, 'dre')?.label).toBe('Financeiro');
    expect(pickFinanceiroEntry(MENU, 'impostos')?.label).toBe('Financeiro');
    expect(pickFinanceiroEntry(MENU, 'plano-contas')?.label).toBe('Financeiro');
    expect(pickFinanceiroEntry(MENU, 'contas-pagar')?.label).toBe('Financeiro');
  });

  it('active desconhecido → fallback no hub "Financeiro"', () => {
    expect(pickFinanceiroEntry(MENU, 'xpto-inexistente')?.label).toBe('Financeiro');
  });

  it('ignora entries de OUTROS grupos (não vaza pra Vendas/etc)', () => {
    const noisy: FinMenuEntry[] = [
      { label: 'Vendas', group: 'comercial', ghosts: [{ key: 'unificado', label: 'x', href: '/x' }] },
      ...MENU,
    ];
    expect(pickFinanceiroEntry(noisy, 'unificado')?.label).toBe('Financeiro');
  });

  it('menu vazio/undefined → undefined (componente renderiza null)', () => {
    expect(pickFinanceiroEntry([], 'unificado')).toBeUndefined();
    expect(pickFinanceiroEntry(undefined, 'unificado')).toBeUndefined();
  });
});

describe('FINANCEIRO_SUBNAV_GHOSTS — barra unificada fiel ao protótipo (ADR 0313)', () => {
  it('7 abas fixas na ordem do protótipo; Assinaturas e Gateway fora da barra ([W] 2026-12-10)', () => {
    expect(FINANCEIRO_SUBNAV_GHOSTS.slice(0, 7).map((g) => g.key)).toEqual([
      'unificado', 'cobranca', 'fluxo',
      'conciliacao', 'dre', 'plano-contas', 'impostos',
    ]);
    expect(FINANCEIRO_SUBNAV_GHOSTS.map((g) => g.key)).not.toContain('recurring-billing');
    // Gateway abre /settings/payment-gateways (módulo PaymentGateway, sem a barra do Financeiro).
    expect(FINANCEIRO_SUBNAV_GHOSTS.map((g) => g.key)).not.toContain('gateway');
    expect(FINANCEIRO_SUBNAV_GHOSTS.map((g) => g.href)).not.toContain('/settings/payment-gateways');
    expect(FINANCEIRO_SUBNAV_GHOSTS[0]?.label).toBe('Financeiro');
    expect(FINANCEIRO_SUBNAV_GHOSTS.find((g) => g.key === 'dre')?.label).toBe('DRE / Relatórios');
  });

  it('Contas a Pagar saiu da barra: virou a aba A pagar da Lançamentos ([W] 2026-12-10)', () => {
    expect(FINANCEIRO_SUBNAV_GHOSTS.some((g) => g.key === 'contas-pagar')).toBe(false);
  });

  it('não perde destinos legacy — vão pro overflow ⋯ (nada some)', () => {
    const keys = FINANCEIRO_SUBNAV_GHOSTS.map((g) => g.key);
    expect(keys).toEqual(
      expect.arrayContaining(['contas-receber', 'categorias', 'extrato', 'contador', 'relatorios']),
    );
  });

  it('keys únicas (sem aba duplicada)', () => {
    const keys = FINANCEIRO_SUBNAV_GHOSTS.map((g) => g.key);
    expect(new Set(keys).size).toBe(keys.length);
  });
});

// Barra em linha própria (FinanceiroAbas): quantas abas cabem antes do `⋯ Mais`.
// Bug (medido em prod 2026-12-09 a 1280px): com 8 abas fixas a barra tinha 1082px num espaço
// de 965 — "Impostos e obrigações" e o `⋯` ficavam FORA da tela. A conta abaixo é a que
// decide quantas entram; ela FALHA se voltar a mandar mais abas do que cabem.
import { financeiroAbasQueCabem as abasVisiveis } from '@/Pages/Financeiro/_shared/financeiroMenu';

describe('abasVisiveis — barra do Financeiro cabe no espaço', () => {
  it('a 1280px (965px de barra): as 7 abas fixas cabem, com o ⋯', () => {
    expect(abasVisiveis(965, false)).toBe(7);
    expect(abasVisiveis(850, false)).toBe(6); // aperta: Impostos vai pro ⋯
  });

  it('tela larga: as 7 fixas', () => {
    expect(abasVisiveis(1400, false)).toBe(7);
  });

  it('tela secundária ganha um slot a mais no fim, sem empurrar as fixas que cabem', () => {
    expect(abasVisiveis(1400, true)).toBe(8); // 7 fixas + a secundária
    expect(abasVisiveis(965, true)).toBe(6); // 5 fixas + a secundária (Plano de contas e Impostos vão pro ⋯)
  });

  it('nunca esconde a aba ativa, mesmo sem espaço', () => {
    expect(abasVisiveis(0, false)).toBe(1);
    expect(abasVisiveis(0, true)).toBe(1);
  });
});

// Abas que dependem do menu do servidor (flag `useV2FinanceiroDespesas`) e Relatórios ao lado
// de "DRE / Relatórios". Bugs medidos em prod 2026-12-10 (biz=1, flag desligada): "Despesas"
// no ⋯ levava pra Unificada com a aba Financeiro marcada; e quem clicava em "DRE / Relatórios"
// caía na DRE, com os relatórios do período escondidos no ⋯.
import { abasDaBarra, financeiroAbaExtra } from '@/Pages/Financeiro/_shared/financeiroMenu';

describe('abasDaBarra — o que a barra mostra pra este menu e esta tela', () => {
  // Menu de quem tem todas as permissões do Financeiro (o que o DataController manda hoje).
  const TUDO: FinMenuEntry[] = [
    ...MENU,
    { label: 'Financeiro', group: 'financas', ghosts: [
      { key: 'relatorios', label: 'Relatórios', href: '/financeiro/relatorios' },
      { key: 'categorias', label: 'Categorias', href: '/financeiro/categorias' },
      { key: 'contador', label: 'Contador', href: '/financeiro/configuracoes/contador' },
      { key: 'exportacao-contabil', label: 'Contabilidade', href: '/financeiro/exportacao-contabil' },
    ] },
  ];
  const comDespesas: FinMenuEntry[] = [
    ...TUDO,
    { label: 'Financeiro', group: 'financas', ghosts: [
      { key: 'despesas', label: 'Despesas', href: '/expenses' },
      { key: 'categorias-despesa', label: 'Categorias de despesa', href: '/expense-categories' },
    ] },
  ];

  it('flag desligada (servidor não manda): Despesas e Categorias de despesa saem', () => {
    const keys = abasDaBarra(TUDO, 'unificado').map((g) => g.key);
    expect(keys).not.toContain('despesas');
    expect(keys).not.toContain('categorias-despesa');
    expect(keys).toContain('categorias'); // o destino do redirect segue na barra
  });

  it('flag ligada (servidor manda): as duas entram', () => {
    const keys = abasDaBarra(comDespesas, 'unificado').map((g) => g.key);
    expect(keys).toEqual(expect.arrayContaining(['despesas', 'categorias-despesa']));
  });

  it('fora da DRE, as 7 fixas seguem na ordem do protótipo', () => {
    expect(abasDaBarra(TUDO, 'fluxo').slice(0, 7).map((g) => g.key)).toEqual([
      'unificado', 'cobranca', 'fluxo', 'conciliacao', 'dre', 'plano-contas', 'impostos',
    ]);
  });

  it('em DRE e em Relatórios, Relatórios vem logo depois de "DRE / Relatórios"', () => {
    for (const active of ['dre', 'relatorios']) {
      const keys = abasDaBarra(TUDO, active).map((g) => g.key);
      expect(keys.slice(4, 6)).toEqual(['dre', 'relatorios']);
      expect(keys.filter((k) => k === 'relatorios')).toHaveLength(1);
    }
  });

  it('DRE e Relatórios ganham o slot extra; as outras fixas não', () => {
    expect(financeiroAbaExtra('dre')).toBe(true);
    expect(financeiroAbaExtra('relatorios')).toBe(true);
    expect(financeiroAbaExtra('caixa')).toBe(true);
    expect(financeiroAbaExtra('fluxo')).toBe(false);
  });

  it('a 1280px na DRE: Relatórios aparece na barra', () => {
    const visiveis = abasVisiveis(965, financeiroAbaExtra('dre'));
    expect(abasDaBarra(TUDO, 'dre').slice(0, visiveis).map((g) => g.key)).toContain('relatorios');
  });

  // Permissão: o DataController só manda as abas que a pessoa abre (as outras dariam 403).
  // A barra mostrava as 19 pra todo mundo.
  it('só com relatórios: a barra mostra DRE, Relatórios e Contabilidade, sem as contas', () => {
    const soRelatorios: FinMenuEntry[] = [{ label: 'Financeiro', group: 'financas', ghosts: [
      { key: 'dre', label: 'DRE', href: '/financeiro/dre' },
      { key: 'relatorios', label: 'Relatórios', href: '/financeiro/relatorios' },
      { key: 'exportacao-contabil', label: 'Contabilidade', href: '/financeiro/exportacao-contabil' },
    ] }];
    expect(abasDaBarra(soRelatorios, 'dre').map((g) => g.key)).toEqual(['dre', 'relatorios', 'exportacao-contabil']);
  });

  it('a aba da tela aberta fica, mesmo se o menu não a mandou', () => {
    expect(abasDaBarra([{ label: 'Financeiro', group: 'financas', ghosts: [] }], 'caixa').map((g) => g.key)).toEqual(['caixa']);
  });

  it('ghost de outro módulo com a mesma key não libera aba do Financeiro', () => {
    const outro: FinMenuEntry[] = [
      { label: 'Financeiro', group: 'financas', ghosts: [{ key: 'unificado', label: 'Lançamentos', href: '/financeiro/unificado' }] },
      { label: 'Vendas', group: 'vendas', ghosts: [{ key: 'impostos', label: 'Impostos', href: '/x' }] },
    ];
    expect(abasDaBarra(outro, 'unificado').map((g) => g.key)).toEqual(['unificado']);
  });

  it('sem nenhuma entrada do Financeiro no menu, a barra fica inteira (não some)', () => {
    // Caso do tenant do E2E (sem o grupo Finanças na sidebar): o filtro tirava tudo e a
    // barra sumia — o T7 não achava a aba (CI do #12184, 2026-12-10).
    const vendas: FinMenuEntry[] = [{ label: 'Vendas', group: 'vendas', ghosts: [] }];
    expect(abasDaBarra(vendas, 'unificado')).toEqual(FINANCEIRO_SUBNAV_GHOSTS);
    expect(abasDaBarra(undefined, 'dre').map((g) => g.key)).toContain('relatorios');
  });

  it('conta de largura usa só as fixas que a pessoa tem', () => {
    // só DRE de fixa: cabe, e o slot da DRE (Relatórios) entra junto
    expect(abasVisiveis(965, true, ['dre'])).toBe(2);
    expect(abasVisiveis(965, false, ['unificado', 'fluxo'])).toBe(2);
  });
});
