// UC-PCOS-06 e UC-PCOS-07 · a Page da lista geral de Ordens de Serviço (/producao/ordens).
// Fonte: Modules/Producao/Resources/js/Pages/Producao/Ordens/Index.casos.md e prototipo-ui/cowork/Wagner/os-page.jsx.
// O que mede: a `Lista` montada com linhas como o backend entrega (abas, filtros, total, valor) e o `Stepper`
// com os passos do processo da própria OS. CONTROLE: quem não vê venda não vê coluna nem total de valor;
// com uma fonte só, o filtro de tipo não aparece. O que NÃO prova: o servidor (Pest ProducaoOrdensContratoTest,
// UC-PCOS-01..05) nem a tela com o `<Deferred>` (smoke pós-deploy).
import { fireEvent, render, screen, within } from '@testing-library/react';
import { Children, isValidElement, type ReactElement, type ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
  router: { reload: vi.fn() },
  usePage: () => ({ props: { auth: { user: null } }, url: '/producao/ordens' }),
  Link: ({ children, href, ...resto }: { children?: ReactNode; href: string }) => <a href={href} {...resto}>{children}</a>,
  Deferred: ({ children }: { children?: ReactNode }) => <>{children}</>,
}));

// O Select do DS (Radix) não abre no jsdom: aqui ele vira um <select> nativo com o MESMO contrato
// (value + onValueChange, rótulo do trigger, itens do conteúdo). O que se mede é a lista, não o Radix.
vi.mock('@/Components/ui/select', () => {
  type P = { children?: ReactNode; value?: string; 'aria-label'?: string; onValueChange?: (v: string) => void };
  const SelectTrigger = (_: P) => null;
  const SelectContent = (_: P) => null;
  const SelectItem = (_: P) => null;
  const SelectValue = () => null;
  const varre = (n: ReactNode, achou: (e: ReactElement<P>) => void) => Children.forEach(n, (c) => {
    if (!isValidElement<P>(c)) return;
    achou(c);
    varre(c.props.children, achou);
  });
  const Select = ({ value, onValueChange, children }: P) => {
    let rotulo: string | undefined;
    const itens: { v: string; t: ReactNode }[] = [];
    varre(children, (e) => {
      if (e.type === SelectTrigger) rotulo = e.props['aria-label'];
      if (e.type === SelectItem) itens.push({ v: e.props.value ?? '', t: e.props.children });
    });
    return (
      <select aria-label={rotulo} value={value} onChange={(e) => onValueChange?.(e.target.value)}>
        {itens.map((i) => <option key={i.v} value={i.v}>{i.t}</option>)}
      </select>
    );
  };
  return { Select, SelectContent, SelectItem, SelectTrigger, SelectValue };
});

import { Lista, Stepper, type Ordem } from '../../Modules/Producao/Resources/js/Pages/Producao/Ordens/Index';

const base: Ordem = {
  tipo: 'oficina', id: 1, numero: 'OS 1', href: '/oficina-auto/ordens-servico/1', cliente: 'Cliente A', contato: '48 9999',
  descricao: 'ABC1D23', etapa: 'Em execução', passos: ['Recepção', 'Em execução', 'Entregue'], atual: 1, situacao: null,
  aberta: true, cancelada: false, atrasada: false, responsavel_id: 10, responsavel: 'Ana Souza', prazo: '2026-12-22', valor: 150,
};
const ORDENS: Ordem[] = [
  base,
  { ...base, tipo: 'cv', id: 2, numero: 'OS-0002', cliente: 'Cliente B', descricao: 'Lona 440 g', etapa: 'Acabamento',
    passos: ['Orçamento', 'Arte', 'Produção', 'Acabamento', 'Instalação'], atual: 3, atrasada: true, prazo: '2026-12-20',
    responsavel_id: 11, responsavel: 'Bruno Lima', valor: 480 },
  { ...base, tipo: 'producao', id: 3, numero: 'OP 3', cliente: 'Cliente C', aberta: false, etapa: 'Concluída', valor: 360 },
];
const TIPOS = [{ chave: 'oficina', rotulo: 'Oficina' }, { chave: 'cv', rotulo: 'Comunicação Visual' }, { chave: 'producao', rotulo: 'Produção' }];

const linhas = () => screen.getAllByRole('link').filter((l) => l.tagName === 'TR');

describe('UC-PCOS-06 · abas, filtros e totais da lista', () => {
  it('abre em Abertas; Atrasadas e Todas trocam a lista; o total soma só o que está na tela', () => {
    render(<Lista ordens={ORDENS} tipos={TIPOS} podeVerValor />);
    expect(linhas().map((l) => l.getAttribute('aria-label'))).toEqual(['Abrir OS 1', 'Abrir OS-0002']);
    expect(screen.getByText(/em aberto/).textContent).toContain('R$ 630,00');   // 150,00 + 480,00 (a fechada fica fora)
    fireEvent.click(screen.getByText('Atrasadas'));
    expect(linhas().map((l) => l.getAttribute('aria-label'))).toEqual(['Abrir OS-0002']);
    fireEvent.click(screen.getByText('Todas'));
    expect(linhas()).toHaveLength(3);
    expect(screen.getByText(/Total · 3 OS/)).toBeTruthy();
    expect(screen.getAllByText('R$ 990,00').length).toBeGreaterThan(0);    // 150 + 480 + 360
  });

  it('filtra por tipo, por responsável e pela busca', () => {
    render(<Lista ordens={ORDENS} tipos={TIPOS} podeVerValor />);
    fireEvent.change(screen.getByLabelText('Tipo de OS'), { target: { value: 'cv' } });
    expect(linhas().map((l) => l.getAttribute('aria-label'))).toEqual(['Abrir OS-0002']);
    fireEvent.change(screen.getByLabelText('Tipo de OS'), { target: { value: 'todos' } });
    fireEvent.change(screen.getByLabelText('Responsável'), { target: { value: '10' } });
    expect(linhas().map((l) => l.getAttribute('aria-label'))).toEqual(['Abrir OS 1']);
    fireEvent.change(screen.getByLabelText('Responsável'), { target: { value: 'todos' } });
    fireEvent.change(screen.getByLabelText('Buscar'), { target: { value: 'lona' } });
    expect(linhas().map((l) => l.getAttribute('aria-label'))).toEqual(['Abrir OS-0002']);
    fireEvent.change(screen.getByLabelText('Buscar'), { target: { value: 'nada disso' } });
    expect(screen.getByText('Nenhuma OS bate com esses filtros.')).toBeTruthy();
  });

  it('CONTROLE: sem sell.view não há coluna nem total de valor; com uma fonte só, não há filtro de tipo', () => {
    render(<Lista ordens={ORDENS.map((o) => ({ ...o, tipo: 'oficina', valor: null }))} tipos={[TIPOS[0]]} podeVerValor={false} />);
    expect(screen.queryByText('Valor')).toBeNull();
    expect(screen.queryByText(/em aberto/)).toBeNull();
    expect(screen.queryByText(/R\$/)).toBeNull();
    expect(screen.queryByLabelText('Tipo de OS')).toBeNull();
  });
});

describe('UC-PCOS-07 · o stepper mostra os passos do processo da própria OS', () => {
  it('uma bolinha por passo, o atual marcado, os anteriores feitos, e o rótulo da etapa', () => {
    const { container } = render(<Stepper o={ORDENS[1]} />);
    const dots = container.querySelectorAll('.fsm-dot');
    expect(dots).toHaveLength(5);
    expect([...dots].map((d) => d.className.replace('fsm-dot', '').trim())).toEqual(['done', 'done', 'done', 'current', '']);
    expect(within(container as HTMLElement).getByText('Acabamento')).toBeTruthy();
  });

  it('outra OS, outro processo: três passos; cancelada vira terminal; sem passos mostra só a etapa', () => {
    const { container: a } = render(<Stepper o={base} />);
    expect(a.querySelectorAll('.fsm-dot')).toHaveLength(3);
    const { container: c } = render(<Stepper o={{ ...base, cancelada: true, aberta: false, etapa: 'Cancelado' }} />);
    expect(c.querySelector('.fsm-stepper')?.className).toContain('fsm-terminal');
    expect([...c.querySelectorAll('.fsm-dot')].every((d) => d.className.includes('term'))).toBe(true);
    const { container: s } = render(<Stepper o={{ ...base, passos: [], atual: null, etapa: 'Aberta' }} />);
    expect(s.querySelectorAll('.fsm-dot')).toHaveLength(0);
    expect(s.textContent).toBe('Aberta');
  });
});
