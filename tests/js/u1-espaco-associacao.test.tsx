// @covers-us US-ASSOC-028
/**
 * PR U1 (ADR 0475) — espaço da associação no sidebar e telas vazias do Início.
 *
 * U1-01 · com o menu do espaço (`group: 'espaco'`), o sidebar mostra o grupo ASSOCIAÇÃO na ordem que o
 *         servidor mandou e esconde o item que só carrega as abas (`group: 'oculto'`).
 * U1-07 · Início sem ninguém: cada bloco vazio diz o próximo passo e traz o botão; os 4 passos
 *         mostram o progresso e o botão do próximo passo.
 *
 * Medido no RENDER. Rótulos escritos à mão de propósito (§5 2026-06-05).
 */
import { describe, expect, it, vi, beforeEach } from 'vitest';
import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';

vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: { shell: { sidebar_counts: null, shortcuts: { ia: false, tarefas: false, atendimento: false }, espaco: 'associacao' } }, url: '/associacoes/inicio' }),
  router: { reload: vi.fn(), get: vi.fn(), visit: vi.fn(), post: vi.fn() },
  Link: ({ href, children, ...resto }: { href: string; children: ReactNode }) => <a href={href} {...resto}>{children}</a>,
  Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

import { SidebarMenu } from '@/Components/cockpit/Sidebar';
import type { ShellMenuItem } from '@/Components/cockpit/shared';
import Inicio, { type Blocos } from '../../Modules/Associacoes/Resources/js/Pages/Associacoes/Inicio';

/** O que o ShellMenuBuilder entrega no espaço da associação (config/espacos.php). */
const MENU_DO_ESPACO: ShellMenuItem[] = [
  { label: 'Início', href: '/associacoes/inicio', group: 'landing' },
  { label: 'Associados', href: '/associacoes/associadas', group: 'espaco' },
  { label: 'Saúde', href: '/linha-cuidado', group: 'espaco' },
  { label: 'Direitos', href: '/meus-direitos', group: 'espaco' },
  { label: 'Captação', href: '/captacao/projetos', group: 'espaco' },
  { label: 'Documentos', href: '/associacoes/documentos', group: 'espaco' },
  { label: 'Financeiro', href: '/associacoes/mensalidades', group: 'espaco' },
  { label: 'Associação', href: '/associacoes', group: 'oculto', ghosts: [{ key: 'painel', label: 'Painel', href: '/associacoes' }] } as ShellMenuItem,
];

const cabecalhos = (): string[] =>
  Array.from(document.querySelectorAll('.sb-group-h .sb-group-l')).map((el) => el.textContent?.trim() ?? '');

beforeEach(() => {
  localStorage.clear();
});

describe('U1 · espaço da associação', () => {
  it('U1-01 · UC-INICIO-05 · o sidebar mostra só o grupo ASSOCIAÇÃO, na ordem do servidor, sem o item das abas', () => {
    render(<SidebarMenu items={MENU_DO_ESPACO} />);
    expect(cabecalhos()).toEqual(['ASSOCIAÇÃO']);
    const rotulos = Array.from(document.querySelectorAll<HTMLAnchorElement>('a[href]')).map((a) => a.textContent?.trim());
    for (const r of ['Associados', 'Saúde', 'Direitos', 'Captação', 'Documentos', 'Financeiro']) {
      expect(rotulos).toContain(r);
    }
    expect(rotulos.indexOf('Associados')).toBeLessThan(rotulos.indexOf('Financeiro'));
    // O item "Associação" só carrega as abas: não vira link no sidebar.
    expect(document.querySelector('a[href="/associacoes"]')).toBeNull();
  });

  it('U1-07 · UC-INICIO-03 · Início vazio: cada bloco diz o próximo passo e tem o botão; os passos mostram o progresso', () => {
    const vazio: Blocos = {
      associados: { ativos: 0, total: 0, aceite_pendente: 0, href: '/associacoes/associadas?situacao=ativa' },
      laudos: { em_andamento: 0, etapas: [{ n: 1, titulo: 'Pedido feito', total: 0, href: '/associacoes/associadas?carteirinha=1' }], href: '/associacoes/associadas?carteirinha=andamento' },
      prazos: { liberado: true, total: 0, itens: [], href: '/associacoes/associadas?prazo=semana' },
      pendencias: { total: 0, itens: [] },
      encontros: { total: 0, itens: [], href: '/associacoes/assembleias' },
    };
    const passos = [
      { chave: 'diretoria', titulo: 'Diretoria e estatuto', detalhe: '', feito: true, href: '/associacoes/documentos', acao: 'Enviar o estatuto' },
      { chave: 'associados', titulo: 'Trazer os associados', detalhe: '', feito: false, href: '/associacoes/associados/importar', acao: 'Importar associados' },
      { chave: 'profissionais', titulo: 'Convidar profissionais', detalhe: '', feito: false, href: '/users/create', acao: 'Convidar profissional' },
      { chave: 'portal', titulo: 'Enviar o link do portal', detalhe: '', feito: false, href: '/associacoes/associadas', acao: 'Enviar o primeiro link' },
    ];
    render(<Inicio associacao={{ nome: 'Associação Fictícia', sigla: null, cidade: 'X' }} usuario="Ana" pode_editar passos={passos} blocos={vazio} />);

    expect(screen.getByText('Primeiros passos · 1 de 4')).toBeTruthy();
    expect(screen.getByRole('progressbar', { name: 'Primeiros passos' }).getAttribute('aria-valuenow')).toBe('1');
    expect(document.querySelector('[data-passo="diretoria"]')?.getAttribute('data-feito')).toBe('sim');
    // Bloco de associados vazio → importar; encontros vazio → marcar; prazos vazio → ver pedidos.
    expect(screen.getByText(/Ninguém cadastrado ainda/)).toBeTruthy();
    const links = Array.from(document.querySelectorAll<HTMLAnchorElement>('a')).map((a) => [a.textContent?.trim(), a.getAttribute('href')]);
    expect(links).toContainEqual(['Importar associados', '/associacoes/associados/importar']);
    expect(links).toContainEqual(['Marcar um encontro', '/associacoes/assembleias']);
    expect(links).toContainEqual(['Ver os pedidos de direitos', '/meus-direitos']);
    expect(links).toContainEqual(['Ver documentos', '/associacoes/documentos']);
  });

  it('U1-02 · UC-INICIO-01 · Início com dado: o número é um link para a lista filtrada', () => {
    const blocos: Blocos = {
      associados: { ativos: 11, total: 12, aceite_pendente: 2, href: '/associacoes/associadas?situacao=ativa' },
      laudos: { em_andamento: 5, etapas: [{ n: 2, titulo: 'Documentos entregues', total: 2, href: '/associacoes/associadas?carteirinha=2' }], href: '/associacoes/associadas?carteirinha=andamento' },
      prazos: { liberado: false, total: 0, itens: [], href: null },
      pendencias: { total: 1, itens: [{ chave: 'aceite', titulo: '2 associados ainda não deram o aceite', detalhe: '', tom: 'info', href: '/associacoes/associadas?aceite=pendente' }] },
      encontros: { total: 1, itens: [{ id: 1, titulo: 'Assembleia ordinária', quando: '2026-12-13T14:00', local: 'Sede', href: '/associacoes/assembleias?ver=1' }], href: '/associacoes/assembleias' },
    };
    render(<Inicio associacao={{ nome: 'Associação Fictícia', sigla: null, cidade: 'X' }} usuario="" pode_editar passos={[]} blocos={blocos} />);
    expect(screen.getByRole('link', { name: '11 associados ativos — abrir a lista' }).getAttribute('href')).toBe('/associacoes/associadas?situacao=ativa');
    expect(screen.getByRole('link', { name: '5 pedidos de carteirinha — abrir a lista' }).getAttribute('href')).toBe('/associacoes/associadas?carteirinha=andamento');
    expect(screen.getByRole('link', { name: '1 encontro marcado — abrir a lista' }).getAttribute('href')).toBe('/associacoes/assembleias');
    expect(document.querySelector('a[href="/associacoes/associadas?aceite=pendente"]')).not.toBeNull();
  });
});
