// Associações — "hoje" é o dia de Brasília, também depois das 21h.
//
// Cobre UC-ASSOCG-14, UC-ASSOCA-10, UC-ENT-13 e UC-PARAAS-12. Edital, atividade, contato, pesquisa e avaliação nasciam com a data de amanhã.
// O relógio e o porquê estão em ./apoio/noite-em-brasilia.
//
// Comando: npx vitest run tests/js/associacoes-hoje-no-fuso-do-brasil.test.tsx

import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import { HOJE, campo, noiteEmBrasilia, ultimoEnvio } from './apoio/noite-em-brasilia';

vi.mock('@inertiajs/react', async () => (await import('./apoio/noite-em-brasilia')).inertiaFalso());
vi.mock('@/Layouts/AppShellV2', async () => (await import('./apoio/noite-em-brasilia')).shellFalso());

import Assembleias from '../../Modules/Associacoes/Resources/js/Pages/Associacoes/Assembleias';
import Atividades from '../../Modules/Associacoes/Resources/js/Pages/Associacoes/Atividades';
import Entidade from '../../Modules/Associacoes/Resources/js/Pages/Associacoes/Entidade';
import ParaOAssociado from '../../Modules/Associacoes/Resources/js/Pages/Associacoes/ParaOAssociado';

vi.setConfig({ testTimeout: 20_000 });

const associacao = { id: 1, nome: 'Associação Fictícia', sigla: null };
const pesquisa = {
  marcados: {}, utilidade_publica: 'nenhuma', cadastro_estadual: 'nao', recursos: null, quem_respondeu: null, data: null,
  resultado: { nivel: 0, feitos_nivel1: 0, total_nivel1: 1, faltam_para_proximo: 1, proximo: 1, niveis: [] },
};
const entidade = {
  id: 7, nome: 'Entidade Fictícia', sigla: null, uf: 'SC', cidade: 'Cidade', cnpj: null, abertura: null, status: null, tipo: null, verificacao: null,
  instagram: null, homens: false, lider: null, contato: null, ultimo_contato: null, decisao: null, cliente: false, nivel: null, alcance: null,
  sem_abertura: true, prioridade: { pontos: 0, itens: [], na_fila: false, motivo: null }, posicao: null,
  mrosc: { abertura: null, aproximada: false, anos: 0, ambitos: [], resumo: '' }, candidatas: 0, regiao: null, fonte: null, telefone: null, email: null,
  obs: '', contato_levantamento: null, proximo_passo: null, oportunidades: [], historico: [], documentos: [], pesquisa,
  ativacao: { associacao_id: null, ativada_em: null, empresa: null, compartilhar_diagnostico: false },
};
const abrirEntidade = (aba: string) => render(
  <Entidade
    {...({
      entidade, aba, niveis: { 1: { titulo: 'Nível 1', permite: '', itens: { ata: 'Ata' } } }, utilidadePublica: { nenhuma: 'Nenhuma' },
      cadastroEstadual: { nao: 'Não' }, canais: { whatsapp: 'WhatsApp' }, resultados: { enviada: 'Enviada' }, decisoes: {}, motivos: {},
      situacoesOportunidade: {}, oQueVai: [], dossieUrl: null, temPacote: null, podeEditar: true,
    } as never)}
  />,
);

describe('Associações · às 22h de Brasília, "hoje" ainda é hoje', () => {
  noiteEmBrasilia('UC-ASSOCG-14');

  it('UC-ASSOCG-14 a convocação sugere a publicação do edital hoje', () => {
    render(
      <Assembleias
        associacao={associacao} associacoes={[associacao]} pode_editar tipos={['ordinaria']} resultados={[]} ativas={10} com_whatsapp={0}
        assembleias={[]} aberta={null} resumo={{ convocadas: 0, realizadas_no_ano: 0, sem_ata: 0 }}
      />,
    );
    fireEvent.click(screen.getAllByRole('button', { name: /Convocar assembleia/ })[0]!);
    expect(campo('conv-edital').value).toBe(HOJE);
  });

  it('UC-ASSOCA-10 a atividade nova é enviada com a data de hoje', () => {
    render(
      <Atividades
        ano={2026} anos={[2026]} associacao={associacao} associacoes={[associacao]} pode_editar tipos={{ oficina: 'Oficina' }} projetos={[]}
        painel={{ resumo: { atividades: 0, participacoes: 0, media: null, minutos: 0, sem_lista: 0 }, por_projeto: [], atividades: [] }}
      />,
    );
    fireEvent.click(screen.getAllByRole('button', { name: /Registrar atividade/ })[0]!);
    fireEvent.submit(campo('ativ-titulo').closest('form')!);
    expect(ultimoEnvio()).toMatchObject({ url: '/associacoes/atividades', dados: { data: HOJE } });
  });

  it('UC-ASSOCA-10 no último dia do mês à noite, o relatório do mês ainda é o do mês corrente', () => {
    vi.setSystemTime(new Date('2026-11-30T22:00:00-03:00'));
    render(<Atividades ano={2026} anos={[2026]} associacao={associacao} associacoes={[associacao]} pode_editar={false} tipos={{}} projetos={[]}
      painel={{ resumo: { atividades: 0, participacoes: 0, media: null, minutos: 0, sem_lista: 0 }, por_projeto: [], atividades: [] }} />);
    expect(screen.getByRole('link', { name: /Relatório do mês/ }).getAttribute('href')).toContain('mes=2026-11');
  });

  it('UC-ENT-13 o contato é enviado com a data de hoje e não aceita amanhã', () => {
    abrirEntidade('contatos');
    expect(campo('ct-data').max).toBe(HOJE);
    fireEvent.submit(campo('ct-data').closest('form')!);
    expect(ultimoEnvio()).toMatchObject({ url: '/associacoes/mapa/7/contatos', dados: { data: HOJE } });
  });

  it('UC-ENT-13 a pesquisa de nível sem data é enviada com a de hoje', () => {
    const { container } = abrirEntidade('pesquisa');
    fireEvent.submit(container.querySelector('form')!);
    expect(ultimoEnvio()).toMatchObject({ url: '/associacoes/mapa/7/pesquisa', dados: { data: HOJE } });
  });

  it('UC-PARAAS-12 a avaliação do associado sugere a data de hoje', () => {
    render(
      <ParaOAssociado
        associacoes={[{ id: 1, nome: 'Associação Fictícia', premium: true }]} pode_editar premium max_vagas={10} aviso_descontos=""
        parceiros={[]} vouchers_pendentes={[]} aulas={[]} para_avaliar={[]}
      />,
    );
    expect((screen.getByLabelText('Data da avaliação') as HTMLInputElement).value).toBe(HOJE);
  });
});
