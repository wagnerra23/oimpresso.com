// Telas de venda e implantação (US-CRM-099 a US-CRM-113) desenhadas com o que o servidor manda de verdade.
// O retrato (`apoio/crm-vendas.json`) é gerado e conferido por Modules/Crm/Tests/Feature/Vendas/TelasTest.php (UC-VDAJU-05).
// Prova: a tela abre com dado real e com tudo vazio, sem erro grave de acessibilidade, e os botões mandam o pedido certo.
// NÃO prova: medida e cor (jsdom não resolve CSS).

import type { ComponentType, ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import axe from 'axe-core';

const { visit, post } = vi.hoisted(() => ({ visit: vi.fn(), post: vi.fn() }));
vi.mock('@inertiajs/react', async () => {
  const React = await import('react');
  return {
    router: { reload: vi.fn(), get: vi.fn(), patch: vi.fn(), post, visit, on: () => () => {} },
    usePage: () => ({ props: { shell: { cockpit: {}, menu: [] }, errors: {} }, url: '/crm/funil' }),
    Link: ({ children, href, ...r }: { children?: ReactNode; href: string }) => <a href={href} {...r}>{children}</a>,
    Head: () => null,
    Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
    useForm: (inicial: Record<string, unknown>) => {
      const [data, set] = React.useState(inicial);
      return { data, setData: (k: string, v: unknown) => set((d) => ({ ...d, [k]: v })), post: (url: string) => post(url, data), processing: false };
    },
  };
});
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

import retrato from './apoio/crm-vendas.json';
import Funil from '../../Modules/Crm/Resources/js/Pages/Crm/Funil/Index';
import Negocio from '../../Modules/Crm/Resources/js/Pages/Crm/Negocio/Index';
import Proposta from '../../Modules/Crm/Resources/js/Pages/Crm/Proposta/Index';
import PropostaPublica from '../../Modules/Crm/Resources/js/Pages/Crm/PropostaPublica/Index';
import Vendas from '../../Modules/Crm/Resources/js/Pages/Crm/Vendas/Index';
import Ajustes from '../../Modules/Crm/Resources/js/Pages/Crm/VendasAjustes/Index';
import Implantacoes from '../../Modules/Crm/Resources/js/Pages/Crm/Implantacoes/Index';
import Ficha from '../../Modules/Crm/Resources/js/Pages/Crm/Implantacoes/Ficha';
import ImplantacaoPublica from '../../Modules/Crm/Resources/js/Pages/Crm/ImplantacaoPublica/Index';
import Migracao from '../../Modules/Crm/Resources/js/Pages/Crm/Migracao/Index';
import { contaDaOpcao, type Item } from '../../Modules/Crm/Resources/js/Pages/Crm/Proposta/_components/conta';

type Nome = keyof typeof retrato;
// eslint-disable-next-line @typescript-eslint/no-explicit-any
const TELAS: Record<Nome, ComponentType<any>> = { funil: Funil, negocio_aberto: Negocio, negocio_ganho: Negocio, proposta: Proposta, proposta_publica: PropostaPublica, vendas: Vendas, ajustes: Ajustes, implantacoes: Implantacoes, implantacao: Ficha, implantacao_publica: ImplantacaoPublica, migracao: Migracao };

const abrir = (nome: Nome, x: Record<string, unknown> = {}) => {
  const Tela = TELAS[nome];
  return render(<QueryClientProvider client={new QueryClient()}><Tela {...(retrato[nome].props as object)} {...x} /></QueryClientProvider>);
};
const graves = async (el: Element) => (await axe.run(el, { resultTypes: ['violations'], rules: { 'color-contrast': { enabled: false }, region: { enabled: false } } })).violations
  .filter((v) => ['serious', 'critical'].includes(v.impact ?? '')).map((v) => `${v.id}: ${v.nodes.map((n) => n.html.slice(0, 160)).join(' | ')}`);
const enviado = () => { const [url, o] = visit.mock.calls.at(-1)!; return { url, method: o.method, data: o.data }; };

afterEach(() => { cleanup(); vi.clearAllMocks(); });

describe('toda tela abre com o que o servidor manda', () => {
  it.each(Object.keys(TELAS) as Nome[])('%s: abre, sem texto cru e sem erro grave de acessibilidade', async (nome) => {
    const { container } = abrir(nome);
    expect(container.textContent).not.toMatch(/undefined|NaN|\[object|Invalid Date/);
    expect(await graves(container)).toEqual([]);
  });

  it.each([
    ['funil', { negocios: [], colunas: {}, responsaveis: [] }, 'Nenhum negócio nesta etapa'],
    ['negocio_aberto', { tarefas: [], historia: [], pessoas: [], propostas: [], contrato: null }, 'Nenhuma tarefa marcada'],
    ['vendas', { hoje: { tarefas: [], parados: [], propostas: [] }, renovacoes: [] }, 'Nada para hoje'],
    ['implantacoes', { implantacoes: [], contatos_do_dia: [] }, 'Nenhuma implantação ainda'],
    ['implantacao', { tarefas: [], registros: [], rede: [] }, 'Nada registrado'],
    ['migracao', { fila: [] }, 'A fila está vazia'],
  ] as const)('%s vazia diz o próximo passo', (nome, x, texto) => {
    abrir(nome, x);
    expect(screen.getAllByText(new RegExp(texto)).length).toBeGreaterThan(0);
  });
});

describe('funil', () => {
  it('a coluna mostra a soma do banco e diz quantos cartões faltam', () => {
    abrir('funil', { colunas: { ...retrato.funil.props.colunas, lead: { quantos: 340, total: 98765 } } });
    const lead = screen.getByTestId('funil-coluna-lead');
    expect(within(lead).getByText('340')).toBeTruthy();
    expect(lead.textContent).toMatch(/98\.765/);
    expect(within(lead).getByText(/de 340/)).toBeTruthy();
  });

  it('com a função desligada o quadro é o de antes: sem planilha, seleção nem WhatsApp', () => {
    abrir('funil', { completo: false, funis: [{ value: '', label: 'Vendas' }], equipe: [] });
    for (const nome of ['Baixar planilha', 'Escolher vários', 'Do WhatsApp']) expect(screen.queryByText(nome)).toBeNull();
    expect(screen.getByText('Novo negócio')).toBeTruthy();
  });
});

describe('negócio', () => {
  it('ganhar pergunta o que foi prometido e manda junto', () => {
    abrir('negocio_aberto');
    fireEvent.click(within(document.querySelector('[data-contract="negocio-etapas"]') as HTMLElement).getByRole('button', { name: 'Ganho' }));
    fireEvent.change(screen.getByLabelText('O que foi prometido ao cliente?'), { target: { value: 'Treinar no sábado' } });
    fireEvent.click(screen.getByRole('button', { name: 'Confirmar' }));
    expect(enviado()).toMatchObject({ method: 'post', data: { etapa: 'ganho', prometido: 'Treinar no sábado' } });
  });

  it('perder não confirma sem motivo', () => {
    abrir('negocio_aberto');
    fireEvent.click(within(document.querySelector('[data-contract="negocio-etapas"]') as HTMLElement).getByRole('button', { name: 'Perdido' }));
    expect((screen.getByRole('button', { name: 'Confirmar' }) as HTMLButtonElement).disabled).toBe(true);
    expect(visit).not.toHaveBeenCalled();
  });

  it('negócio terminado só oferece reabrir, com motivo', () => {
    abrir('negocio_ganho');
    fireEvent.click(screen.getByRole('button', { name: 'Foi engano, reabrir' }));
    fireEvent.change(screen.getByLabelText('Por que reabrir?'), { target: { value: 'Cliquei errado' } });
    fireEvent.click(screen.getByRole('button', { name: 'Reabrir' }));
    expect(enviado()).toMatchObject({ method: 'post', data: { motivo: 'Cliquei errado' } });
  });
});

describe('proposta', () => {
  const item = (x: Partial<Item>): Item => ({ tabela_id: null, descricao: 'x', tipo: 'mensal', loja: '', quantidade: 1, preco: 0, desconto_pct: 0, horas: null, ...x });

  it('a conta da tela arredonda por linha, como o servidor', () => {
    const c = contaDaOpcao({ nome: 'A', itens: [item({ quantidade: 3, preco: 33.33, desconto_pct: 10 }), item({ tipo: 'unico', preco: 1000 })] });
    expect(c).toMatchObject({ mensal: 89.99, unico: 1000, desconto: 10, maior_linha: 10 });
  });

  it('desconto acima do limite avisa que espera aprovação', () => {
    abrir('proposta', { limite_desconto: 3 });
    expect(screen.getByText(/espera aprovação/)).toBeTruthy();
  });

  it('o cliente só aceita com nome e com a leitura marcada, na opção que escolheu', () => {
    abrir('proposta_publica');
    const aceitar = () => screen.getByRole('button', { name: 'Aceitar proposta' }) as HTMLButtonElement;
    expect(aceitar().disabled).toBe(true);
    fireEvent.click(screen.getByRole('radio', { name: 'Duas lojas' }));
    fireEvent.change(screen.getByLabelText('Seu nome completo'), { target: { value: 'Joana Lima' } });
    fireEvent.click(screen.getByRole('checkbox'));
    fireEvent.click(aceitar());
    expect(post).toHaveBeenCalledWith(expect.stringMatching(/\/aceitar$/), expect.objectContaining({ opcao: 2, nome: 'Joana Lima', li: true }));
  });
});

describe('implantação', () => {
  it('tarefa que depende de outra fica travada e diz de qual', () => {
    abrir('implantacao');
    const presa = retrato.implantacao.props.tarefas.find((t) => !t.feita && !t.liberada)!;
    expect((screen.getByRole('checkbox', { name: presa.titulo }) as HTMLButtonElement).disabled).toBe(true);
    expect(screen.getAllByText(/Depende de:/).length).toBeGreaterThan(0);
  });

  it('o cliente só marca a tarefa dele, com o nome', () => {
    abrir('implantacao_publica');
    const dele = retrato.implantacao_publica.props.implantacao.tarefas.find((t) => t.de_quem === 'cliente' && !t.feita && t.liberada)!;
    const botao = () => screen.getByRole('button', { name: `Já fiz: ${dele.titulo}` }) as HTMLButtonElement;
    expect(botao().disabled).toBe(true);
    fireEvent.change(screen.getByLabelText('Seu nome'), { target: { value: 'Joana Lima' } });
    fireEvent.click(botao());
    expect(post).toHaveBeenCalledWith(expect.stringContaining(`/tarefas/${dele.id}`), { nome: 'Joana Lima' }, expect.anything());
  });
});

describe('ajustes', () => {
  it('desligar uma função manda o pedido e o assunto dela some da lista', () => {
    const { rerender, container } = abrir('ajustes');
    fireEvent.click(screen.getByRole('switch', { name: 'Regras automáticas' }));
    expect(enviado()).toEqual({ url: '/crm/vendas/ajustes/funcao', method: 'post', data: { recurso: 'regras_automaticas', ligado: false } });
    const p = retrato.ajustes.props;
    rerender(<QueryClientProvider client={new QueryClient()}><Ajustes {...(p as never)} funcoes={p.funcoes.map((f) => ({ ...f, ligado: false }))} /></QueryClientProvider>);
    expect(container.querySelectorAll('nav[aria-label="Assuntos"] button')).toHaveLength(1);
  });

  it('todo assunto abre sem erro grave de acessibilidade', async () => {
    const { container } = abrir('ajustes');
    const nav = container.querySelector('nav[aria-label="Assuntos"]') as HTMLElement;
    for (const b of within(nav).getAllByRole('button')) {
      fireEvent.click(b);
      expect(container.textContent).not.toMatch(/undefined|NaN|\[object/);
      expect(await graves(container), b.textContent ?? '').toEqual([]);
    }
  }, 30000);
});

describe('migração', () => {
  it('abre o cliente e oferece só os passos que valem', () => {
    abrir('migracao');
    fireEvent.click(screen.getByRole('button', { name: retrato.migracao.props.fila[0]!.empresa }));
    expect(screen.getByRole('button', { name: 'Confirmar' })).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Voltar ao programa antigo' })).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Marcar a virada' })).toBeNull();
  });
});
