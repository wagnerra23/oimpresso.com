// Onda F de usabilidade do CRM (2026-12-14) — só apresentação: cada caso abaixo é um UC novo do
// `.casos.md` da tela, e o título do `it()` cita o id (G-2 do casos-coverage-guard).
//
// O que prova: o estado vazio que diz o próximo passo e oferece "Limpar filtros", a confirmação de
// exclusão no diálogo do DS, a coluna "Ação" das campanhas, o prefixo desativado com motivo, as
// matrizes do relatório com total e "Ver todos", o vazio do modelo de proposta, o erro ligado ao campo
// no marketplace, os atalhos do portal como links, a comparação das senhas e o KPI que abre a lista.
// O que NÃO prova: px, cores e o portal do Radix (jsdom não resolve CSS) — medir no smoke pós-deploy.
// Tenant: nenhum (render puro, sem servidor). Roda no job Frontend / Vite build (.github/workflows/ci.yml).

import { useState, type ReactNode } from 'react';
import { describe, it, expect, vi, afterEach, beforeEach } from 'vitest';
import { render, screen, cleanup, fireEvent, within } from '@testing-library/react';

const h = vi.hoisted(() => ({
  get: vi.fn(),
  post: vi.fn(),
  reload: vi.fn(),
  props: { shell: { cockpit: {}, menu: [] } } as Record<string, unknown>,
  erros: {} as Record<string, string>,
}));

vi.mock('sonner', () => ({ toast: { warning: vi.fn(), success: vi.fn(), error: vi.fn() } }));
vi.mock('@inertiajs/react', () => ({
  router: { get: h.get, post: h.post, reload: h.reload, visit: vi.fn(), patch: vi.fn() },
  usePage: () => ({ props: h.props, url: '/crm' }),
  Head: () => null,
  Link: ({ children, href, ...r }: { children?: ReactNode; href: string }) => <a href={href} {...r}>{children}</a>,
  Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
  // `useForm` mínimo: estado local + os erros que o caso injeta.
  useForm: <T extends Record<string, unknown>>(inicial: T) => {
    // eslint-disable-next-line react-hooks/rules-of-hooks
    const [data, setDados] = useState(inicial);
    return {
      data,
      setData: (k: keyof T, v: unknown) => setDados((d) => ({ ...d, [k]: v })),
      errors: h.erros,
      processing: false,
      recentlySuccessful: false,
      post: vi.fn(),
      reset: vi.fn(),
      transform: vi.fn(),
    };
  },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));
vi.mock('@/Hooks/useTheme', () => ({ useTheme: () => ({ theme: 'light', toggle: vi.fn() }) }));

import LoginsIndex from '../../Modules/Crm/Resources/js/Pages/Crm/Logins/Index';
import ChamadasIndex from '../../Modules/Crm/Resources/js/Pages/Crm/Chamadas/Index';
import CampanhasIndex from '../../Modules/Crm/Resources/js/Pages/Crm/Campanhas/Index';
import ConfiguracoesIndex from '../../Modules/Crm/Resources/js/Pages/Crm/Configuracoes/Index';
import RelatoriosIndex from '../../Modules/Crm/Resources/js/Pages/Crm/Relatorios/Index';
import ModeloPropostaIndex from '../../Modules/Crm/Resources/js/Pages/Crm/ModeloProposta/Index';
import MarketplaceIndex from '../../Modules/Crm/Resources/js/Pages/Crm/Marketplace/Index';
import PedidosIndex from '../../Modules/Crm/Resources/js/Pages/Crm/Pedidos/Index';
import PropostasIndex from '../../Modules/Crm/Resources/js/Pages/Crm/Propostas/Index';
import PainelIndex from '../../Modules/Crm/Resources/js/Pages/Crm/Painel/Index';
import LeadsIndex from '../../Modules/Crm/Resources/js/Pages/Crm/Leads/Index';
import PortalPainel from '../../Modules/Crm/Resources/js/Pages/Crm/Portal/Painel/Index';
import PortalPerfil from '../../Modules/Crm/Resources/js/Pages/Crm/Portal/Perfil/Index';

const pagina = <T,>(data: T[], total = data.length) => ({
  data, total, current_page: 1, last_page: 1, per_page: 25, from: data.length ? 1 : null, to: data.length || null, links: [],
});

beforeEach(() => {
  h.props = { shell: { cockpit: {}, menu: [] } };
  h.erros = {};
});
afterEach(() => { cleanup(); vi.clearAllMocks(); });

describe('CRM · onda F de usabilidade', () => {
  it('UC-CRMLOG-06 · vazio com filtro oferece "Limpar filtros"; sem filtro diz como criar o primeiro login', () => {
    render(<LoginsIndex filtros={{ contact_id: '5', q: 'ana' }} opcoes={{ contatos: [] }} logins={pagina([]) as never} />);
    expect(screen.getByText(/Há 2 filtros ligados/)).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: /Limpar filtros/ }));
    expect(h.get).toHaveBeenCalledWith('/crm/all-contacts-login', {}, expect.anything());
    cleanup();
    render(<LoginsIndex filtros={{}} opcoes={{ contatos: [] }} logins={pagina([]) as never} />);
    expect(screen.getByText(/Nenhum contato tem login no portal ainda/)).toBeTruthy();
    expect(screen.queryByRole('button', { name: /Limpar filtros/ })).toBeNull();
  });

  it('UC-CRMCHA-08 · excluir em massa confirma no diálogo do DS com a quantidade, nunca no window.confirm', () => {
    const confirmar = vi.spyOn(window, 'confirm');
    const chamada = { id: 7, inicio: '01/12/2026 10:00', fim: '01/12/2026 10:05', duracao: '5 min', tipo: 'missed', numero: '0000', nome_no_celular: null, contato: 'Contato fictício', usuario: null, criado_por: null };
    render(<ChamadasIndex filtros={{}} pode_excluir opcoes={{ contatos: [], usuarios: [] }} chamadas={pagina([chamada]) as never} />);
    fireEvent.click(screen.getByRole('checkbox', { name: /chamada de 01\/12\/2026 10:00/ }));
    fireEvent.click(screen.getByRole('button', { name: 'Excluir selecionados' }));
    const dialogo = screen.getByRole('alertdialog');
    expect(within(dialogo).getByText('Excluir 1 registro de chamada?')).toBeTruthy();
    fireEvent.click(within(dialogo).getByRole('button', { name: 'Excluir 1 registro de chamada' }));
    expect(h.post).toHaveBeenCalledWith('/crm/mass-delete-call-log', { selected_rows: '7' }, expect.anything());
    expect(confirmar).not.toHaveBeenCalled();
  });

  it('UC-CRMCAM-08 · cada campanha tem a coluna "Ação" do protótipo e o vazio diz como montar a primeira', () => {
    const campanha = { id: 3, nome: 'Aniversariantes', tipo: 'email', contatos: 4, criado_por: null, criado_em: null, enviada_em: null, assunto: null, corpo: '' };
    render(<CampanhasIndex filtros={{}} campanhas={pagina([campanha]) as never} />);
    expect(screen.getByRole('button', { name: 'Ações de Aniversariantes' })).toBeTruthy();
    cleanup();
    render(<CampanhasIndex filtros={{}} campanhas={pagina([]) as never} />);
    expect(screen.getByText(/Use Adicionar para montar a primeira/)).toBeTruthy();
  });

  it('UC-CRMCFG-06 · com a solicitação de pedido desligada o prefixo fica desativado e a tela diz por quê', () => {
    render(<ConfiguracoesIndex configuracoes={{ ativar_pedido: false, prefixo: 'SO-' }} />);
    const prefixo = screen.getByLabelText('Prefixo da solicitação de pedido') as HTMLInputElement;
    expect(prefixo.disabled).toBe(true);
    expect(screen.getByText('Ligue a solicitação de pedido para escolher o prefixo.')).toBeTruthy();
    expect(prefixo.getAttribute('aria-describedby')).toBe('prefixo-ajuda');
    expect(screen.getByRole('button', { name: 'Atualizar configurações' })).toBeTruthy();
  });

  it('UC-CRMREL-07 · a matriz por usuário fecha com a linha Total; por contato mostra dez e "Ver todos"', () => {
    const status = [{ value: 'open', label: 'Aberto' }];
    const usuarios = [{ id: 1, nome: 'Usuário A', open: 2, outros: 1, total: 3 }, { id: 2, nome: 'Usuário B', open: 4, outros: 0, total: 4 }];
    const contatos = Array.from({ length: 12 }, (_, i) => ({ nome: `Contato ${i + 1}`, open: 1, outros: 0, total: 1 }));
    render(<RelatoriosIndex filtros={{}} status={status} categorias={[]} por_usuario={usuarios as never} por_contato={contatos as never} conversao={[]} convertidos={null} />);
    const porUsuario = document.querySelector('[data-contract="crm-rel-usuario"]') as HTMLElement;
    const total = within(porUsuario).getByRole('rowheader', { name: 'Total' }).closest('tr') as HTMLElement;
    expect(within(total).getByText('6')).toBeTruthy();
    expect(within(total).getByText('7')).toBeTruthy();
    const porContato = document.querySelector('[data-contract="crm-rel-contato"]') as HTMLElement;
    expect(within(porContato).queryByText('Contato 11')).toBeNull();
    expect(within(porContato).getByText('Mostrando 10 de 12')).toBeTruthy();
    fireEvent.click(within(porContato).getByRole('button', { name: 'Ver todos' }));
    expect(within(porContato).getByText('Contato 11')).toBeTruthy();
  });

  it('UC-CRMMOD-06 · sem modelo, a tela explica para que serve e põe "Adicionar modelo" para quem pode', () => {
    render(<ModeloPropostaIndex modelo={null} pode_editar pode_mandar={false} />);
    expect(screen.getByText(/Sem ele, “Propostas” não consegue enviar/)).toBeTruthy();
    expect(screen.getByRole('link', { name: /Adicionar modelo/ }).getAttribute('href')).toBe('/crm/proposal-template/create');
    cleanup();
    render(<ModeloPropostaIndex modelo={null} pode_editar={false} pode_mandar={false} />);
    expect(screen.queryByRole('link', { name: /Adicionar modelo/ })).toBeNull();
    expect(screen.getByText(/Peça a quem administra o CRM/)).toBeTruthy();
  });

  it('UC-CRMMKT-06 · erro ligado ao campo e o motivo de "Importar leads" desativado escrito ao lado', () => {
    h.erros = { site_key: 'Informe a chave.' };
    render(<MarketplaceIndex config={null} usuarios={[{ value: '1', label: 'Usuário fictício' }]} fontes={[]} />);
    const chave = screen.getByLabelText('Chave *');
    expect(chave.getAttribute('aria-invalid')).toBe('true');
    expect(document.getElementById(chave.getAttribute('aria-describedby') as string)?.textContent).toBe('Informe a chave.');
    const importar = screen.getByRole('button', { name: 'Importar leads' }) as HTMLButtonElement;
    expect(importar.disabled).toBe(true);
    expect(document.getElementById(importar.getAttribute('aria-describedby') as string)?.textContent).toBe('Salve a configuração antes de importar.');
    expect(screen.getByRole('group', { name: 'Acompanhamento atribuído a *' })).toBeTruthy();
  });

  it('UC-CRMPED-06 · sem permissão diz a quem pedir; vazio com filtro oferece "Limpar filtros"', () => {
    render(<PedidosIndex filtros={{}} opcoes={{ locais: [], clientes: [], status: [] }} pedidos={{ pode_ver: false, lista: null, total: '0' }} />);
    expect(screen.getByText(/Peça ao administrador do negócio/)).toBeTruthy();
    cleanup();
    render(<PedidosIndex filtros={{ status: 'ordered' }} opcoes={{ locais: [], clientes: [], status: [] }} pedidos={{ pode_ver: true, lista: pagina([]) as never, total: '0' }} />);
    expect(screen.getByRole('button', { name: /Limpar filtros/ })).toBeTruthy();
  });

  it('UC-CRMPRO-08 · sem proposta enviada, o vazio diz o próximo passo para quem pode mandar', () => {
    render(<PropostasIndex filtros={{}} pode_enviar propostas={pagina([]) as never} proposta={null} />);
    expect(screen.getByText(/Use Mandar para enviar a primeira a partir do modelo/)).toBeTruthy();
  });

  it('UC-CRMPAI-07 · o KPI "Acompanhamentos de hoje" abre a lista filtrada pela data de hoje', () => {
    render(<PainelIndex permissoes={{ acompanhamentos: true, leads: true, chamadas: false, admin: false }}
      pessoal={{ hoje: 2, meus_leads: 5, convertidos: 1, chamadas: null, por_status: [] } as never} negocio={null} />);
    fireEvent.click(screen.getByRole('button', { name: /Acompanhamentos de hoje/ }));
    expect(h.get).toHaveBeenCalledWith('/crm/follow-ups', expect.objectContaining({ start_date_time: expect.stringMatching(/^\d{4}-\d{2}-\d{2}$/) }));
  });

  it('UC-CRMLD-18 · lista vazia com filtro de etapa oferece "Limpar filtros" e preserva a vista', () => {
    render(<LeadsIndex filtros={{ life_stage: '3', vista: undefined }} opcoes={{ fontes: [], estagios: [], usuarios: [] }} leads={pagina([]) as never} />);
    fireEvent.click(screen.getByRole('button', { name: /Limpar filtros/ }));
    expect(h.get).toHaveBeenCalledWith('/crm/leads', {}, expect.anything());
  });

  it('UC-CRMPO-19 · atalhos do portal são links com destino; conta sem movimento vê o que aparece ali', () => {
    const portal = { empresa: 'Empresa fictícia', contato: { nome: 'Contato fictício', pessoa: '', tipo: 'customer' }, menu: [{ chave: 'painel', href: '/contact/contact-dashboard' }, { chave: 'pedidos', href: '/contact/order-request' }], perfil: '/contact/contact-profile', novo_pedido: '/contact/order-request/create', agendar: '' };
    h.props = { shell: { portal } };
    render(<PortalPainel saudacao="Contato fictício" />);
    expect(screen.getByRole('link', { name: /Pedir de novo/ }).getAttribute('href')).toBe('/contact/order-request/create');
    expect(screen.getByRole('link', { name: /Acompanhar pedidos/ }).getAttribute('href')).toBe('/contact/order-request');
    cleanup();
    h.props = { shell: { portal: { ...portal, menu: [{ chave: 'painel', href: '/contact/contact-dashboard' }] } } };
    render(<PortalPainel saudacao="Contato fictício" />);
    expect(screen.getByText('Ainda não há movimento na sua conta.')).toBeTruthy();
  });

  it('UC-CRMPO-20 · as duas senhas são comparadas ao digitar, com o aviso ligado ao campo', () => {
    h.props = { shell: { portal: { empresa: 'Empresa fictícia', contato: { nome: 'Contato fictício', pessoa: '', tipo: 'customer' }, menu: [], perfil: '', novo_pedido: '', agendar: '' } } };
    render(<PortalPerfil contato={{ nome: 'Contato fictício', documento: '', contato: '', mobile: '', email: '', address_line_1: '' }} />);
    fireEvent.change(screen.getByLabelText('Nova senha'), { target: { value: 'abc12345' } });
    fireEvent.change(screen.getByLabelText('Confirmar nova senha'), { target: { value: 'abc1234' } });
    const confirma = screen.getByLabelText('Confirmar nova senha');
    expect(confirma.getAttribute('aria-invalid')).toBe('true');
    expect(screen.getByText('As duas senhas não conferem.')).toBeTruthy();
    expect((screen.getByRole('button', { name: 'Atualizar senha' }) as HTMLButtonElement).disabled).toBe(true);
  });
});
