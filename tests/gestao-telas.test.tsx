// @covers-us US-ESS-016
// Telas de Gestão: cada uma abre com dado e vazia, o formulário manda só o que foi preenchido, e os
// botões de gerente não aparecem para quem não gerencia. UC-COMI-02 · UC-META-05 · UC-PES-01 · UC-PDON-03 · UC-LCLI-02 · UC-FOLC-06.
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ComponentType, ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';

const { visit, post } = vi.hoisted(() => ({ visit: vi.fn(), post: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
  router: { visit, post, get: vi.fn(), delete: vi.fn() },
  usePage: () => ({ props: { shell: { menu: [] } }, url: '/gestao' }),
  Link: ({ children, href }: { children: ReactNode; href: string }) => <a href={href}>{children}</a>,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

import Comissao from '@/Pages/Gestao/Comissao';
import Folha from '@/Pages/Gestao/Folha';
import Funcoes from '@/Pages/Gestao/Funcoes';
import Horas from '@/Pages/Gestao/Horas';
import LucroCliente from '@/Pages/Gestao/LucroCliente';
import Metas from '@/Pages/Gestao/Metas';
import Painel from '@/Pages/Gestao/PainelDoDono';
import Pessoas from '@/Pages/Gestao/Pessoas';

afterEach(() => { cleanup(); visit.mockReset(); post.mockReset(); });

const abre = (Tela: unknown, props: object) => { const T = Tela as ComponentType<object>; return render(<T {...props} />); };

const comissao = (gerencia: boolean) => ({
  comissao: { mes: '2026-11', base: 'vendido', fechado: false, total: 12.5, pessoas: [{ user_id: 7, nome: 'Ana Teste', base: 125, total: 12.5, fechado: false, conta_id: null, linhas: [{ venda_id: 1, numero: 'V-1', data: '2026-11-05', tipo: 'venda', descricao: null, base: 125, percentual: 10, comissao: 12.5 }] }] },
  mes: '2026-11', pode: { ver_todos: gerencia, gerenciar: gerencia, fechar: gerencia }, contestacoes: [],
  regras: gerencia ? { regras: [], faixas: [], pessoas: [{ id: 7, nome: 'Ana Teste' }], categorias: [] } : null,
});
const metas = { mes: '2026-11', metas: [], historico: [], indicadores: { venda: 'Venda líquida' }, pode: { definir: false, tudo: false, eu: 7 }, opcoes: null };
const pessoas = (gestor: boolean) => ({
  aba: 'minha', pessoa: 7, ano: 2026, pode: { rh: gestor, gestor, editar: gestor, apagar: gestor, salario: gestor, eu: 7 }, lista: [{ id: 7, nome: 'Ana Teste', setor: null, cargo: null, admissao: null, tempo_de_casa: null, aniversario: null }],
  registros: [{ id: 3, tipo: 'leitura', titulo: 'Regras da casa', data: '2026-11-01', vence_em: null, situacao: 'aberto', tem_arquivo: false, dados: {} }], periodos: [], pedidos: [], da_equipe: gestor ? [{ id: 'ab-1', tipo: 'ponto', pessoa: 'Ana Teste', o_que: 'Ajuste de ponto', de: '2026-11-09', ate: '2026-11-09', motivo: 'Médico' }] : [], vencendo: [], ferias: [], ferias_vencendo: [], organograma: [], setores: [], cargos: [], motivos_saida: [], vagas: [], pesquisas: [], rotatividade: null, leituras: [],
});
const lucro = { de: '2026-11-01', ate: '2026-11-30', cliente: null, serie: null, contratos: [], custos: [], vendedores: [], resultado: { receita: 100, lucro: -10, maiores: { quantos: 1, pct: 100 }, oitenta_pct: 0, minutos_sem_custo: 90, custo_das_horas: true, so_vendas: false,
  clientes: [{ id: 1, nome: 'Cliente A', receita: 100, mensalidade: 0, custo_vendido: 0, minutos: 180, custo_horas: 60, custos_diretos: 50, lucro: -10, margem_pct: -10, prejuizo: true, participacao_pct: 100, acumulado_pct: 0, nos_80: false }] } };
const folha = { mes: '2026-11', campos: { salario: ['Salário', 'valor'], trabalhado: ['Trabalhado', 'min'] }, rubricas: {}, resumo: { fechado_em: '2026-12-01 09:00:00', fechado_por: 'Rita', mudou: ['Ana Teste'], pessoas: [{ user_id: 7, nome: 'Ana Teste', matricula: '1', setor: null, salario: 3000, trabalhado: 545 }] },
  custo: { total: 0, provisao: 0, pct_receita: null, pessoas: [], setores: [] }, config: { encargos_pct: 0, provisao: false, horas_mes: 220 }, ausencias: [], simulacao: null, pode_fechar: true };
const painel = { ordem: ['espera', 'vendas'], disponiveis: [{ chave: 'espera', nome: 'Espera você', area: 'geral' }, { chave: 'vendas', nome: 'Vendas do mês', area: 'vendas' }], loja: null, lojas: [], periodo: null, resumos: [], cartoes: { espera: [], vendas: { vendido: 1000, mesmos_dias_antes: 800, mes_anterior: 1200, variacao_pct: 25, previsao: 3000, dia: 10, dias: 30 } } };

describe('telas de gestão', () => {
  it('comissão: quem vende não vê fechar nem regras; quem gerencia vê', () => {
    abre(Comissao, comissao(false));
    expect(screen.getAllByText(/12,50/).length).toBeGreaterThan(0);
    expect(screen.queryByText('Fechar o mês')).toBeNull();
    expect(screen.queryByText('Nova regra')).toBeNull();
    cleanup();
    abre(Comissao, comissao(true));
    expect(screen.getByText('Fechar o mês')).toBeTruthy();
    expect(screen.getByText('Nova regra')).toBeTruthy();
  });

  it('comissão: a contestação só envia com o motivo escrito', () => {
    abre(Comissao, comissao(false));
    fireEvent.click(screen.getByText('Contestar'));
    const botao = screen.getByRole('button', { name: 'Enviar' });
    expect(botao).toHaveProperty('disabled', true);
    fireEvent.change(screen.getByLabelText('O que está errado'), { target: { value: 'Faltou uma venda' } });
    fireEvent.click(botao);
    expect(visit).toHaveBeenCalledWith('/gestao/comissao/contestar', expect.objectContaining({ method: 'post', data: { motivo: 'Faltou uma venda', mes: '2026-11' } }));
  });

  it('metas, pessoas e painel abrem vazios, com o texto que explica', () => {
    abre(Metas, metas);
    expect(screen.getByText('Nenhuma meta neste mês.')).toBeTruthy();
    expect(screen.queryByText('Nova meta')).toBeNull();
    cleanup();
    abre(Painel, painel);
    expect(screen.getByText('Nada esperando você.')).toBeTruthy();
    expect(screen.getByText(/25,0% acima dos mesmos 10 dias/)).toBeTruthy();
  });

  it('pessoas: a própria pessoa confirma a leitura e não vê abas nem ações de gestor', () => {
    abre(Pessoas, pessoas(false));
    expect(screen.queryByText('Vagas')).toBeNull();
    expect(screen.queryByText('Cargo ou salário')).toBeNull();
    fireEvent.click(screen.getByText('Li e entendi'));
    expect(post).toHaveBeenCalledWith('/gestao/pessoas/registros/3/concluir', {}, expect.anything());
    cleanup();
    abre(Pessoas, pessoas(true));
    for (const aba of ['Equipe', 'Pedidos', 'Férias', 'Vencendo', 'Setores', 'Vagas', 'Pesquisas', 'Ano']) fireEvent.click(screen.getByRole('radio', { name: aba }));
  });

  it('pessoas: o responsável aprova o pedido da equipe sem sair da tela (UC-PES-25)', () => {
    abre(Pessoas, { ...pessoas(true), aba: 'pedidos' });
    fireEvent.click(screen.getByRole('button', { name: 'Aprovar' }));
    expect(post).toHaveBeenCalledWith('/gestao/pessoas/equipe/ponto/ab-1', { aprova: true }, expect.anything());
  });

  it('horas: soma por pessoa e cliente, e só os próprios lançamentos têm Apagar (UC-LCLI-12)', () => {
    abre(Horas, { de: '2026-11-01', ate: '2026-11-30', eu: 7, linhas: [{ user_id: 7, pessoa: 'Ana Teste', contact_id: 1, cliente: 'Cliente A', minutos: 90 }, { user_id: 8, pessoa: 'Beto Teste', contact_id: 1, cliente: 'Cliente A', minutos: 30 }], minhas: [{ id: 5, data: '2026-11-09', minutos: 90, descricao: null, cliente: 'Cliente A' }] });
    expect(screen.getByText('02:00')).toBeTruthy();
    expect(screen.getAllByRole('button', { name: /Apagar/ })).toHaveLength(1);
  });

  it('lucro: quem não vê a folha é avisado e não recebe o custo das horas (UC-LCLI-10)', () => {
    abre(LucroCliente, { ...lucro, resultado: { ...lucro.resultado, custo_das_horas: false, minutos_sem_custo: 0 } });
    expect(screen.getByText(/sem o custo das horas/)).toBeTruthy();
    expect(screen.queryByText(/60,00/)).toBeNull();
  });

  it('painel: com período escolhido, compara com os dias anteriores e não mostra previsão (UC-PDON-16)', () => {
    abre(Painel, { ...painel, periodo: { de: '2026-09-11', ate: '2026-09-20' }, cartoes: { espera: [], vendas: { ...painel.cartoes.vendas, mes_anterior: null, previsao: null, dias: 10 } } });
    expect(screen.getByText(/acima dos 10 dias anteriores/)).toBeTruthy();
    expect(screen.getByText('Voltar ao mês')).toBeTruthy();
  });

  it('painel: valor comprido leva a conta da letra que o faz caber, e período igual é dito como igual (UC-PDON-20)', () => {
    abre(Painel, { ...painel, ordem: ['vendas', 'dinheiro', 'producao'], cartoes: { vendas: { ...painel.cartoes.vendas, mesmos_dias_antes: 1000, variacao_pct: 0 }, dinheiro: { receber: 1150006.4, receber_atrasado: 0, mensalidade: 0, pagar: 0, pagar_atrasado: 0 }, producao: { abertos: 0, atrasados: 0, por_area: [] } } });
    expect(screen.getByText(/Igual ao dos mesmos 10 dias do mês anterior/)).toBeTruthy();
    expect(screen.queryByText(/0,0%/)).toBeNull();
    const valor = screen.getByText(/1\.150\.006,40/);
    expect(valor.closest<HTMLElement>('[class~="@container"]')?.style.getPropertyValue('--letras')).toBe(String(valor.textContent?.length));
    expect(screen.getByText('Nenhum serviço em aberto.')).toBeTruthy();
  });

  it('metas: o nome da pessoa não se repete, e o responsável só aparece quando é outro (UC-META-05)', () => {
    const meta = { id: 1, pai_id: null, titulo: 'Meta da Carla', indicador: 'venda', escopo: 'pessoa', escopo_id: 3, alvo: 100, prazo: null, responsavel_id: 3, realizado: 100, falta: 0, pct: 100, batida: true, previsao: null, no_ritmo: true, por_dia: 0, encerrada: false, de: 'Carla', responsavel: 'Carla', soma_abaixo: null };
    abre(Metas, { ...metas, metas: [meta, { ...meta, id: 2, titulo: 'Vender mais', de: 'Empresa', responsavel: 'Gil', soma_abaixo: { quantas: 1, alvo: 100, realizado: 50 } }] });
    const linhas = screen.getAllByRole('listitem').map((l) => l.textContent ?? '');
    expect(linhas[0]?.match(/Carla/g)).toHaveLength(1);
    expect(linhas[1]).toContain('Vender mais · Empresa · responsável: Gil');
    expect(linhas[1]).toContain('1 meta abaixo soma');
  });

  it('pessoas: tabela larga vira ficha no celular, com o nome da coluna em cada valor e sem o que está em branco (UC-PES-01)', () => {
    abre(Pessoas, { ...pessoas(true), aba: 'equipe', lista: [{ id: 7, nome: 'Ana Teste', setor: 'Suporte', cargo: null, admissao: '2024-02-05', tempo_de_casa: '1 ano', aniversario: null }] });
    const setor = screen.getByRole('cell', { name: 'Suporte' });
    expect(setor.getAttribute('data-rotulo')).toBe('Setor');
    expect(setor.className).toContain('max-md:flow-root');
    for (const vazia of screen.getAllByRole('cell', { name: '—' })) expect(vazia.className).toContain('max-md:hidden');
    expect(screen.getByText('1 pessoa')).toBeTruthy();
  });

  it('pessoas: férias já vencidas não aparecem como perto de vencer (UC-PDON-21)', () => {
    abre(Pessoas, { ...pessoas(true), aba: 'ferias', ferias_vencendo: [{ user_id: 7, vence: '2026-02-04', dias: null }, { user_id: 7, vence: '2027-01-10', dias: 16 }] });
    expect(screen.getByText(/Já vencidas, devidas em dobro: Ana Teste \(04\/02\/2026\)\./)).toBeTruthy();
    expect(screen.getByText(/Perto de vencer em dobro: Ana Teste \(10\/01\/2027\)\./)).toBeTruthy();
  });

  it('lucro: cliente no prejuízo e horas sem custo ficam à vista', () => {
    abre(LucroCliente, lucro);
    expect(screen.getByText(/Cliente A \(prejuízo\)/)).toBeTruthy();
    expect(screen.getByText(/01:30 de trabalho/)).toBeTruthy();
  });

  it('folha: mês fechado aponta quem mudou e não oferece fechar de novo', () => {
    abre(Folha, folha);
    expect(screen.getByText(/Mudou depois do fechamento: Ana Teste/)).toBeTruthy();
    expect(screen.getByText('09:05')).toBeTruthy();
    expect(screen.queryByText('Fechar o mês')).toBeNull();
  });

  it('funções: ligar manda a chave e o novo estado', () => {
    abre(Funcoes, { funcoes: [{ chave: 'metas', nome: 'Metas', ajuda: 'x', ligada: false }] });
    fireEvent.click(screen.getByRole('switch', { name: 'Metas' }));
    expect(post).toHaveBeenCalledWith('/gestao/funcoes', { chave: 'metas', ligada: true }, expect.anything());
  });

  it('funções: o acesso para BI manda só os conjuntos marcados, e a chave nova aparece uma vez', () => {
    abre(Funcoes, { funcoes: [], tem_pessoas: true, limite: 500, conjuntos: { vendas: 'Vendas por dia', metas: 'Metas' }, chave_nova: 'abc123', acessos: [{ id: 1, nome: 'Planilha', conjuntos: ['vendas'], expira_em: '2027-01-10', usado_em: null }] });
    expect(screen.getByText('abc123')).toBeTruthy();
    expect(screen.getByText('Nunca')).toBeTruthy();
    fireEvent.click(screen.getByText('Novo acesso'));
    fireEvent.change(screen.getByLabelText('Quem vai usar'), { target: { value: 'BI' } });
    fireEvent.click(screen.getByLabelText(/Vendas por dia/));
    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }));
    expect(visit).toHaveBeenCalledWith('/gestao/acessos', expect.objectContaining({ data: { nome: 'BI', dias: '90', conjuntos: ['vendas'] } }));
  });
});
