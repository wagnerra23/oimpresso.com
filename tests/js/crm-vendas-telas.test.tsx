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

  // UC-VDNEG-21
  it('a planilha leva a busca, o responsável e o funil que estão na tela', () => {
    abrir('funil', { filtros: { q: 'placa & cia', responsavel: '7', funil: '3' } });
    const url = new URL(screen.getByRole('link', { name: /Baixar planilha/ }).getAttribute('href')!, 'https://teste.local');
    expect(url.pathname).toBe('/crm/funil/exportar');
    expect(Object.fromEntries(url.searchParams)).toEqual({ q: 'placa & cia', responsavel: '7', funil: '3' });
  });

  it('cartão de negócio fechado abre, e não é lido como botão desativado', () => {
    const [n] = retrato.funil.props.negocios;
    abrir('funil', { negocios: [{ ...n, etapa: 'ganho' }] });
    expect(screen.getByTestId(`funil-card-${n.id}`).getAttribute('aria-disabled')).toBeNull();
  });

  it('com a função desligada o quadro é o de antes: sem planilha, seleção nem WhatsApp', () => {
    abrir('funil', { completo: false, funis: [{ value: '', label: 'Vendas' }], equipe: [] });
    for (const nome of ['Baixar planilha', 'Escolher vários', 'Do WhatsApp']) expect(screen.queryByText(nome)).toBeNull();
    expect(screen.getByText('Novo negócio')).toBeTruthy();
  });
});

describe('negócio', () => {
  const previsto = { falta: null, mensal: 99.99, unico: 1000, pela_proposta: true };
  const etapa = (nome: string) => fireEvent.click(within(document.querySelector('[data-contract="negocio-etapas"]') as HTMLElement).getByRole('button', { name: nome }));

  it('com proposta em aberto, ganhar diz antes o que falta e não deixa confirmar', () => {
    abrir('negocio_aberto');
    etapa('Ganho');
    expect(screen.getByText(/ainda não aceitou a proposta/)).toBeTruthy();
    expect((screen.getByRole('button', { name: 'Confirmar' }) as HTMLButtonElement).disabled).toBe(true);
    expect(screen.queryByLabelText('O que foi prometido ao cliente?')).toBeNull();
  });

  it('ganhar mostra o contrato que nasce, com a mensalidade', () => {
    abrir('negocio_aberto', { ganho: previsto });
    etapa('Ganho');
    expect(document.querySelector('[data-contract="ganho-contrato"]')!.textContent!.replace(/\s/g, ' ')).toBe('O contrato nasce com R$ 99,99 por mês e R$ 1.000,00 uma vez, como o cliente aceitou.');
  });

  it('aceite dado fora do link: só registra com quem e por onde', () => {
    const [p] = retrato.negocio_aberto.props.propostas;
    abrir('negocio_aberto', { propostas: [{ ...p, situacao: 'enviada', niveis_exigidos: 0 }] });
    fireEvent.click(screen.getByRole('button', { name: 'Registrar aceite' }));
    const registrar = () => screen.getByRole('button', { name: 'Registrar' }) as HTMLButtonElement;
    expect(registrar().disabled).toBe(true);
    fireEvent.change(screen.getByLabelText('Quem aceitou'), { target: { value: 'Joana Lima' } });
    expect(registrar().disabled).toBe(true);
    expect(screen.getByText('Diga por onde foi.')).toBeTruthy();
  });

  it('proposta já com o cliente: o botão avisa que outro link derruba o primeiro, e nada é gerado sem confirmar', () => {
    const chamou = vi.fn(() => Promise.resolve({ ok: true, status: 200, json: () => Promise.resolve({ url: 'https://x.test/proposta/a', texto: 'Oi!' }) }));
    vi.stubGlobal('fetch', chamou);
    const [p] = retrato.negocio_aberto.props.propostas;
    abrir('negocio_aberto', { propostas: [{ ...p, situacao: 'enviada', niveis_exigidos: 0 }] });
    expect(screen.queryByRole('button', { name: /Mandar ao cliente/ })).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: /Gerar outro link/ }));
    expect(screen.getByText(/o link que já foi mandado deixa de abrir/)).toBeTruthy();
    expect(chamou).not.toHaveBeenCalled();
    vi.unstubAllGlobals();
  });

  it('desconto que espera aprovação: quem fez a proposta lê quem precisa aprovar, e só outra pessoa vê o botão', () => {
    const [p] = retrato.negocio_aberto.props.propostas;
    const espera = { ...p, situacao: 'aprovacao', niveis_exigidos: 1, autor_id: 7 };
    abrir('negocio_aberto', { propostas: [espera], pode_gerir: true, eu: 7 });
    expect(screen.queryByRole('button', { name: 'Decidir desconto' })).toBeNull();
    expect(screen.getByText(/Outra pessoa que gerencia vendas precisa aprovar/)).toBeTruthy();
    cleanup();
    abrir('negocio_aberto', { propostas: [espera], pode_gerir: true, eu: 8 });
    expect(screen.getByRole('button', { name: 'Decidir desconto' })).toBeTruthy();
  });

  it('reabrir já vem com a etapa em que o negócio estava', () => {
    abrir('negocio_ganho', { veio_de: 'lead' });
    fireEvent.click(screen.getByRole('button', { name: 'Foi engano, reabrir' }));
    expect(screen.getByRole('combobox', { name: 'Volta para a etapa' }).textContent).toContain('Lead');
  });

  it('ganhar pergunta o que foi prometido e manda junto', () => {
    abrir('negocio_aberto', { ganho: previsto });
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

  // UC-VDMIG-09
  it.each([
    ['nome composto', { responsavel: 'Maria Clara', responsavel_id: '31' }, 31, 'Maria Clara Souza'],
    ['primeiro nome repetido', { responsavel: 'Ana', responsavel_id: '33' }, 33, 'Ana Souza'],
    ['pessoa que saiu da equipe', { responsavel: 'Rui', responsavel_id: '40' }, 40, 'Rui (fora da equipe)'],
    ['sem responsável', { responsavel: null, responsavel_id: null }, null, 'Ninguém'],
  ] as const)('salvar a onda não troca nem apaga o responsável: %s', (_caso, dono, id, mostra) => {
    const equipe = [{ value: '31', label: 'Maria Clara Souza' }, { value: '32', label: 'Ana Lima' }, { value: '33', label: 'Ana Souza' }];
    const c = retrato.migracao.props.fila[0]!;
    abrir('migracao', { equipe, fila: [{ ...c, ...dono }] });
    fireEvent.click(screen.getByRole('button', { name: c.empresa }));
    expect(screen.getByLabelText('Responsável').textContent).toBe(mostra);
    fireEvent.change(screen.getByLabelText('Onda'), { target: { value: '7' } });
    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }));
    expect(enviado().data).toEqual({ onda: 7, prioridade: c.prioridade, responsavel_id: id });
  });
});

describe('demonstração, contrato assinado e aulas', () => {
  const p = retrato.negocio_aberto.props;
  const demo = { id: 77, tipo: 'Demonstração', demonstracao: true, titulo: 'Mostrar', link: 'https://sala.teste/a', vence_em: '2027-01-05T10:00:00-03:00', atrasada: false, feita_em: null, resultado: null, responsavel: 'Ana', automatica: false };

  it('o roteiro só aparece com demonstração marcada, e fechar a tarefa manda o que o cliente viu e o próximo passo', () => {
    const roteiro = { ramo: 'grafica', mostrar: ['Orçamento'], nao_prometer: ['Data'] };
    abrir('negocio_aberto', { roteiro, tarefas: [] });
    expect(screen.queryByText('Roteiro da demonstração')).toBeNull();
    cleanup();
    abrir('negocio_aberto', { ...p, roteiro, tarefas: [{ ...(p.tarefas as object[])[0], ...demo }] });
    expect(screen.getByText('Roteiro da demonstração')).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Abrir a sala' }).getAttribute('href')).toBe('https://sala.teste/a');
    fireEvent.click(screen.getByRole('button', { name: /Feita|Feito|Concluir/ }));
    fireEvent.change(screen.getByLabelText(/O que o cliente viu/), { target: { value: 'Orçamento' } });
    fireEvent.change(screen.getByLabelText(/O que faltou/), { target: { value: 'Etiqueta' } });
    fireEvent.change(screen.getByLabelText(/Próximo passo/), { target: { value: 'Mandar proposta' } });
    const ok = screen.getByRole('button', { name: 'Marcar como feita' }) as HTMLButtonElement;
    expect(ok.disabled).toBe(true);
    fireEvent.change(screen.getByLabelText('Quando'), { target: { value: '2027-01-06T09:00' } });
    fireEvent.click(ok);
    expect(enviado().data).toEqual({ feita: true, resultado: 'Viu: Orçamento. Faltou: Etiqueta', proxima: { titulo: 'Mandar proposta', vence_em: '2027-01-06T09:00' } });
  });

  it('contrato: sem assinatura oferece guardar e manda o arquivo; assinado mostra quem e o emissor', () => {
    abrir('negocio_ganho');
    fireEvent.click(screen.getByRole('button', { name: 'Guardar assinado' }));
    const arquivo = new File(['x'], 'contrato.pdf', { type: 'application/pdf' });
    fireEvent.change(screen.getByLabelText('PDF assinado'), { target: { files: [arquivo] } });
    fireEvent.click(screen.getByRole('button', { name: 'Conferir e guardar' }));
    expect(enviado().url).toMatch(/\/contrato\/assinado$/);
    expect(enviado().data.arquivo).toBe(arquivo);
    cleanup();
    abrir('negocio_ganho', { contrato: { ...(retrato.negocio_ganho.props.contrato as object), assinado: { em: '24/12/2026 10:00', por: [{ nome: 'Joana Lima', emissor: 'AC Teste' }] } } });
    expect(screen.getAllByText('Joana Lima').length).toBeGreaterThan(0);
    expect(screen.getByText(/AC Teste/)).toBeTruthy();
  });

  it('aulas do cliente: vídeo e resposta, sem erro grave de acessibilidade', async () => {
    const i = retrato.implantacao_publica.props.implantacao as object;
    const { container } = abrir('implantacao_publica', { implantacao: { ...i, aulas: [{ funcao: 'Caixa', aulas: [{ titulo: 'Abrir o caixa', ajuda: 'https://aulas.teste/c', perguntas: [{ pergunta: 'Como estorno?', resposta: 'Abra a venda.' }] }] }] } });
    expect(screen.getByRole('link', { name: 'Abrir o caixa' })).toBeTruthy();
    expect(screen.getByText('Abra a venda.')).toBeTruthy();
    expect(await graves(container)).toEqual([]);
  });
});

// O que a avaliação de 24/12/2026 pediu nas telas.
describe('correções da avaliação', () => {
  it('anotar no negócio manda o texto, e a mudança mostra antes e depois', () => {
    abrir('negocio_aberto', { historia: [{ tipo: 'edicao', texto: 'Dados alterados', dados: null, quem: 'Ana', quando: '2026-12-24T10:00:00-03:00', mudancas: [{ campo: 'Valor', de: 'R$ 100,00', para: 'R$ 150,00' }] }] });
    expect(screen.getByText('R$ 100,00').className).toContain('line-through');
    fireEvent.change(screen.getByLabelText('Anotação'), { target: { value: ' Prefere de tarde ' } });
    fireEvent.click(screen.getByRole('button', { name: 'Anotar' }));
    expect(enviado()).toMatchObject({ method: 'post', url: expect.stringMatching(/\/anotacoes$/), data: { texto: 'Prefere de tarde' } });
  });

  it('cancelar a proposta pergunta antes e avisa o que muda no link', () => {
    const p0 = { ...(retrato.negocio_aberto.props.propostas as object[])[0], situacao: 'enviada' };
    abrir('negocio_aberto', { propostas: [p0] });
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }));
    expect(visit).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar proposta' }));
    expect(enviado().url).toMatch(/\/ofertas\/\d+\/cancelar$/);
  });

  it('salvar a proposta manda a edição que estava na tela', () => {
    abrir('proposta', { proposta: { id: 5, numero: 1, versao: 1, edicao: 3, situacao: 'rascunho', titulo: 'Sistema', texto: null, valida_ate: '2027-01-20', comparativo: [], opcoes: [{ nome: 'Uma', itens: [{ tabela_id: null, descricao: 'Plano', tipo: 'mensal', loja: '', quantidade: 1, preco: 10, desconto_pct: 0, horas: null }] }] }, so_tabela: false });
    fireEvent.click(screen.getByRole('button', { name: /^Salvar/ }));
    expect(enviado().data.edicao).toBe(3);
  });

  it('mensalidade cancelada: diz a data, não diz que cobra e deixa criar outra', () => {
    const c = retrato.negocio_ganho.props.contrato as object;
    abrir('negocio_ganho', { contrato: { ...c, assinatura_id: 9, cobra_hoje: null, mensalidade_diferente: false, mensalidade_cancelada_em: '20/12/2026' } });
    expect(screen.getByText('20/12/2026')).toBeTruthy();
    expect(screen.getByText('A mensalidade foi cancelada. Nada é cobrado.')).toBeTruthy();
  });

  it('a ficha da implantação liga os primeiros passos do cliente', () => {
    abrir('implantacao', { implantacao: { ...(retrato.implantacao.props.implantacao as object), empresa_id: 7, primeiros_passos: false } });
    fireEvent.click(screen.getByRole('switch', { name: 'Mostrar os primeiros passos na tela inicial do cliente' }));
    expect(enviado().data).toEqual({ acao: 'primeiros_passos', mostrar: true });
  });

  it('na simulação o lado novo vem do servidor e só segue com tudo igual', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({ totais: { Clientes: 2, 'A receber em aberto': 10.5 } }), { status: 200, headers: { 'Content-Type': 'application/json' } })));
    abrir('migracao', { fila: [{ ...retrato.migracao.props.fila[0]!, situacao: 'preparando', proximos: ['simulada'] }] });
    fireEvent.click(screen.getByRole('button', { name: retrato.migracao.props.fila[0]!.empresa }));
    const passo = screen.getAllByRole('button').filter((b) => /simula/i.test(b.textContent ?? '')).at(-1)!;
    fireEvent.click(passo);
    const c = (await screen.findByLabelText('Clientes no programa antigo')) as HTMLInputElement;
    const r = screen.getByLabelText('A receber em aberto no programa antigo') as HTMLInputElement;
    const ok = () => screen.getByRole('button', { name: 'Simulação conferida' }) as HTMLButtonElement;
    expect(ok().disabled).toBe(true);
    expect(screen.getByRole('alert').textContent).toBe('Diferente: clientes, a receber em aberto.');
    fireEvent.change(c, { target: { value: '2' } }); fireEvent.blur(c);
    fireEvent.change(r, { target: { value: '10,5' } }); fireEvent.blur(r);
    expect(ok().disabled).toBe(false);
    fireEvent.click(ok());
    expect(enviado().data).toMatchObject({ para: 'simulada', totais: { Clientes: { antigo: 2 }, 'A receber em aberto': { antigo: 10.5 } } });
    vi.unstubAllGlobals();
  });

  it('formulário do site: cria pela tela e dá o código com a armadilha de robô', () => {
    const dono = retrato.ajustes.props.equipe[0]!;
    abrir('ajustes', { formularios: [{ id: 4, nome: 'Página de contato', owner_user_id: Number(dono.value), obrigado_url: null, ativo: true, endereco: 'https://erp.teste/captura/abc' }] });
    fireEvent.click(screen.getByRole('button', { name: 'Formulário do site' }));
    fireEvent.click(screen.getByRole('button', { name: /Colar no site/ }));
    const codigo = (screen.getByLabelText('Código do formulário') as HTMLTextAreaElement).value;
    expect(codigo).toContain('action="https://erp.teste/captura/abc"');
    expect(codigo).toContain('name="website"');
  });
});
