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

// ── Abas por assunto ([W] 2026-12-10) ──
// A barra única do protótipo misturava operar, analisar, o banco e configurar. Agora a sidebar
// diz o assunto (Caixa · Financeiro · Banco), a barra mostra as abas do assunto da tela e a
// configuração fica no botão "Configurar".
import {
  ABAS_BANCO, ABAS_FINANCEIRO, CONFIGURAR_FINANCEIRO, abaDaTela, abasDaBarra, assuntoDe, configurarDaBarra,
  ehConfiguracao, telasDoGrupo,
  financeiroAbasQueCabem as abasVisiveis, larguraAba,
} from '@/Pages/Financeiro/_shared/financeiroMenu';

const g = (key: string) => ({ key, label: key, href: `/${key}` });
// O que o DataController manda pra quem tem todas as permissões (flag de Despesas desligada).
const TUDO: FinMenuEntry[] = [
  { label: 'Caixa', group: 'financas', ghosts: [g('caixa')] },
  { label: 'Financeiro', group: 'financas', ghosts: [
    'unificado', 'cobranca', 'fluxo', 'dre', 'relatorios', 'impostos', 'exportacao-contabil',
    'plano-contas', 'categorias', 'gateway', 'contador',
  ].map(g) },
  { label: 'Banco', group: 'financas', ghosts: ['extrato', 'conciliacao', 'contas-bancarias'].map(g) },
];
const keys = (l: { key: string }[]) => l.map((x) => x.key);

describe('catálogo — cada tela num assunto só', () => {
  it('nenhuma key repetida entre Financeiro, Banco e Configurar', () => {
    const todas = keys(FINANCEIRO_SUBNAV_GHOSTS);
    expect(new Set(todas).size).toBe(todas.length);
  });

  it('configuração e banco fora das abas do Financeiro', () => {
    const fin = keys(ABAS_FINANCEIRO);
    for (const k of [...keys(CONFIGURAR_FINANCEIRO), ...keys(ABAS_BANCO), 'caixa']) expect(fin).not.toContain(k);
  });

  it('sem telas de outro módulo com barra própria nem as telas de Contas a Pagar e a Receber', () => {
    const todas = keys(FINANCEIRO_SUBNAV_GHOSTS);
    expect(todas).not.toContain('recurring-billing');
    expect(todas).not.toContain('contas-pagar');
    expect(todas).not.toContain('contas-receber');
  });

  it('assunto de cada tela', () => {
    expect(assuntoDe('caixa')).toBe('caixa');
    expect(assuntoDe('extrato')).toBe('banco');
    expect(assuntoDe('conciliacao')).toBe('banco');
    expect(assuntoDe('dre')).toBe('financeiro');
    expect(assuntoDe('plano-contas')).toBe('financeiro');
    expect(assuntoDe('xpto')).toBe('financeiro');
  });
});

describe('abasDaBarra — as abas do assunto da tela', () => {
  it('Financeiro: operar e analisar, na ordem, com Fluxo/DRE/Resumo numa aba só (ADR 0494)', () => {
    expect(keys(abasDaBarra(TUDO, 'unificado'))).toEqual([
      'unificado', 'cobranca', 'grupo-relatorios', 'impostos', 'exportacao-contabil',
    ]);
  });

  it('Banco: Extrato, Conciliação e Contas bancárias, e só elas', () => {
    expect(keys(abasDaBarra(TUDO, 'conciliacao'))).toEqual(['extrato', 'conciliacao', 'contas-bancarias']);
  });

  it('Caixa sozinho: sem barra', () => {
    expect(abasDaBarra(TUDO, 'caixa')).toEqual([]);
  });

  it('UC-VLOJ-794 · Caixa com o Fechamento do dia: duas abas para quem abre as duas telas, nenhuma para quem abre uma', () => {
    const comRede = TUDO.map((m) => (m.label === 'Caixa' ? { ...m, ghosts: [g('caixa'), g('fechamento')] } : m));
    expect(abasDaBarra(comRede, 'fechamento').map((a) => [a.label, a.href])).toEqual([['Caixa do turno', '/financeiro/caixa'], ['Fechamento do dia', '/loja/fechamento']]);
    expect(keys(abasDaBarra(comRede, 'caixa'))).toEqual(['caixa', 'fechamento']);
    expect(assuntoDe('fechamento')).toBe('caixa');
    const soFecha = TUDO.map((m) => (m.label === 'Caixa' ? { ...m, ghosts: [g('fechamento')] } : m));
    expect(abasDaBarra(soFecha, 'fechamento')).toEqual([]);
  });

  it('tela de configuração: barra do Financeiro com a tela aberta no fim', () => {
    const k = keys(abasDaBarra(TUDO, 'plano-contas'));
    expect(k[0]).toBe('unificado');
    expect(k.at(-1)).toBe('plano-contas');
    expect(k.filter((x) => ehConfiguracao(x))).toEqual(['plano-contas']);
  });

  it('Despesas só com a flag (o servidor manda a aba)', () => {
    expect(keys(abasDaBarra(TUDO, 'unificado'))).not.toContain('despesas');
    const comDespesas = [...TUDO, { label: 'Financeiro', group: 'financas', ghosts: [g('despesas')] }];
    expect(keys(abasDaBarra(comDespesas, 'unificado'))).toContain('despesas');
  });

  it('permissão: só as abas que o servidor mandou, mais a aberta', () => {
    const soRelatorios: FinMenuEntry[] = [{ label: 'Financeiro', group: 'financas', ghosts: ['dre', 'relatorios', 'exportacao-contabil'].map(g) }];
    expect(keys(abasDaBarra(soRelatorios, 'dre'))).toEqual(['grupo-relatorios', 'exportacao-contabil']);
    expect(keys(abasDaBarra([{ label: 'Financeiro', group: 'financas', ghosts: [] }], 'fluxo'))).toEqual(['grupo-relatorios']);
  });

  it('ghost de outro módulo com a mesma key não libera aba do Financeiro', () => {
    const outro: FinMenuEntry[] = [
      { label: 'Financeiro', group: 'financas', ghosts: [g('unificado')] },
      { label: 'Vendas', group: 'vendas', ghosts: [g('impostos')] },
    ];
    expect(keys(abasDaBarra(outro, 'unificado'))).toEqual(['unificado']);
  });
});

describe('configurarDaBarra — o botão "Configurar"', () => {
  it('no Financeiro: Plano de contas, Categorias (as duas num item só), Gateway e Contador', () => {
    expect(keys(configurarDaBarra(TUDO, 'fluxo'))).toEqual(['plano-contas', 'grupo-categorias', 'gateway', 'contador']);
  });

  it('no Banco e no Caixa: sem botão', () => {
    expect(configurarDaBarra(TUDO, 'extrato')).toEqual([]);
    expect(configurarDaBarra(TUDO, 'caixa')).toEqual([]);
  });

  it('só o que a pessoa abre (o servidor tira o resto)', () => {
    const semContador: FinMenuEntry[] = [{ label: 'Financeiro', group: 'financas', ghosts: ['unificado', 'plano-contas'].map(g) }];
    expect(keys(configurarDaBarra(semContador, 'unificado'))).toEqual(['plano-contas']);
  });
});

// ADR 0494 ([W] 2026-12-10): grupos — uma aba (ou item do Configurar) que junta telas do mesmo tema.
describe('grupos — Relatórios e Categorias', () => {
  it('cada tela do grupo marca a aba do grupo; tela solta marca ela mesma', () => {
    for (const k of ['fluxo', 'dre', 'relatorios']) expect(abaDaTela(k)).toBe('grupo-relatorios');
    for (const k of ['categorias', 'categorias-despesa']) expect(abaDaTela(k)).toBe('grupo-categorias');
    expect(abaDaTela('unificado')).toBe('unificado');
  });

  it('a aba Relatórios leva à primeira tela que a pessoa abre', () => {
    const rel = (menu: FinMenuEntry[]) => abasDaBarra(menu, 'unificado').find((x) => x.key === 'grupo-relatorios');
    expect(rel(TUDO)?.href).toBe('/financeiro/fluxo'); // o href vem do catálogo, não do mock
    const semFluxo: FinMenuEntry[] = [{ label: 'Financeiro', group: 'financas', ghosts: ['unificado', 'dre', 'relatorios'].map(g) }];
    expect(rel(semFluxo)?.href).toBe('/financeiro/dre');
    const nenhuma: FinMenuEntry[] = [{ label: 'Financeiro', group: 'financas', ghosts: [g('unificado')] }];
    expect(rel(nenhuma)).toBeUndefined();
  });

  it('segunda linha: as telas do grupo que a pessoa abre', () => {
    expect(keys(telasDoGrupo(TUDO, 'dre'))).toEqual(['fluxo', 'dre', 'relatorios']);
    expect(telasDoGrupo(TUDO, 'unificado')).toEqual([]);
    const soDre: FinMenuEntry[] = [{ label: 'Financeiro', group: 'financas', ghosts: [g('dre')] }];
    expect(telasDoGrupo(soDre, 'dre')).toEqual([]); // uma tela só: nada a escolher
  });

  it('Categorias: as de despesa só com a flag (o servidor manda)', () => {
    expect(telasDoGrupo(TUDO, 'categorias')).toEqual([]);
    const comDespesa = [...TUDO, { label: 'Financeiro', group: 'financas', ghosts: [g('categorias-despesa')] }];
    expect(keys(telasDoGrupo(comDespesa, 'categorias'))).toEqual(['categorias', 'categorias-despesa']);
  });

  it('tela de categoria: o Configurar fica marcado e a barra mostra o item Categorias no fim', () => {
    expect(ehConfiguracao('categorias-despesa')).toBe(true);
    expect(keys(abasDaBarra(TUDO, 'categorias')).at(-1)).toBe('grupo-categorias');
  });
});

// Bug medido em prod 2026-12-09 a 1280px: a barra tinha 1082px num espaço de 965 e o `⋯` saía
// da tela. A conta decide quantas abas entram; ela FALHA se mandar mais do que cabem.
describe('financeiroAbasQueCabem — a barra cabe no espaço', () => {
  const abas = abasDaBarra(TUDO, 'unificado');
  const largura = (n: number, reservado: number) =>
    reservado + abas.slice(0, n).reduce((t, x) => t + larguraAba(x) + 2, 0) + (n < abas.length ? 34 : 0);

  it('a estimativa de largura bate com a medida em produção (±10px)', () => {
    expect(Math.abs(larguraAba({ label: 'Financeiro', icon: 'banknote' }) - 110)).toBeLessThanOrEqual(10);
    expect(Math.abs(larguraAba({ label: 'Impostos e obrigações', icon: 'receipt' }) - 180)).toBeLessThanOrEqual(10);
  });

  it('a 1280px (965px) com o Configurar: o que aparece cabe', () => {
    const n = abasVisiveis(965, abas, 'unificado', 120);
    expect(n).toBeGreaterThanOrEqual(5);
    expect(largura(n, 120)).toBeLessThanOrEqual(965);
  });

  it('tela larga: todas, sem `⋯`', () => {
    expect(abasVisiveis(2000, abas, 'unificado', 120)).toBe(abas.length);
  });

  it('Banco cabe inteiro a 1280px', () => {
    const banco = abasDaBarra(TUDO, 'extrato');
    expect(abasVisiveis(965, banco, 'extrato')).toBe(3);
  });

  it('nunca esconde a aba ativa, mesmo sem espaço', () => {
    expect(abasVisiveis(0, abas, 'unificado')).toBe(1);
  });
});
