// UC-SHELL-13 — telas cujo título ou trilha depende do dado aberto também mantêm o menu montado.
// O Inertia 3 chama `Tela.layout` com as props puras e depois com a tela montada: as duas precisam dar o mesmo shell.
import { describe, expect, it, vi } from 'vitest';
import { createElement, isValidElement, type ReactElement, type ReactNode } from 'react';

vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children?: ReactNode }) => children }));

import AppShellV2 from '@/Layouts/AppShellV2';
import AssociacoesPaciente from '../../Modules/Associacoes/Resources/js/Pages/Associacoes/Paciente';
import AssociacoesPainel from '@/Pages/Associacoes/Painel';
import Busca from '@/Pages/Documentacao/Busca';
import Doc from '@/Pages/Documentacao/Doc';
import Conferencia from '../../Modules/Forja/Resources/js/Pages/Forja/Motor/Conferencia';
import JanaChat from '@/Pages/Jana/Chat';
import JanaTelaUnica from '@/Pages/Jana/TelaUnica';
import NfseShow from '@/Pages/Nfse/Show';
import RegistrarDevolucao from '@/Pages/PurchaseReturn/Registrar';
import Acerto from '@/Pages/Sells/Consignacao/Acerto';
import EditorPlanilha from '@/Pages/Spreadsheet/Editor';

type Shell = {
  title?: string;
  breadcrumbItems?: Array<{ label: string; href?: string }>;
  activeConvId?: string;
  business?: { nome: string };
  user?: { nome: string };
  conversaFoco?: { id: string; titulo: string; mensagens: unknown[] };
};

/** Faz as duas chamadas do Inertia, exige o mesmo shell nas duas e devolve as props dele. */
function shellDe(tela: unknown, props: object): Shell {
  const Tela = tela as { (p: object): ReactNode; layout: (page: unknown) => ReactElement<Shell & { children: ReactNode }> };
  const montada = createElement(Tela, props);
  const [sonda, final] = [Tela.layout(props), Tela.layout(montada)];

  expect(isValidElement(sonda)).toBe(true);
  expect(final.type).toBe(AppShellV2);
  expect(final.props.children).toBe(montada);

  const { children: _sonda, ...daSonda } = sonda.props;
  const { children: _final, ...doFinal } = final.props;
  expect(doFinal).toEqual(daSonda);
  return doFinal;
}
const trilha = (s: Shell) => s.breadcrumbItems?.map((b) => b.label);

const daJana = {
  businessNome: 'Empresa 98', businesses: [], usuarioNome: 'Ana Teste', usuarioNomeCurto: 'Ana', usuarioEmail: 'ana@exemplo.test',
  usuarioCargo: 'Dona', usuarioIniciais: 'AT', conversas: { fixadas: [], rotinas: [], recentes: [] },
  conversa: { id: 7, titulo: 'Caixa da semana', status: 'ativa', iniciada_em: '2026-12-01' },
  mensagens: [{ id: 1, role: 'user', content: 'oi', created_at: '2026-12-01T10:00:00' }],
};

describe('UC-SHELL-13 · título e trilha que dependem do dado, com o menu montado', () => {
  it.each<[string, unknown, object, string | undefined, string[] | undefined]>([
    ['associado com nome', AssociacoesPaciente, { associada: { nome: 'Ana Teste' } }, undefined, ['Associados', 'Ana Teste']],
    ['associado sem nome', AssociacoesPaciente, { associada: { nome: '' } }, undefined, ['Associados', 'Associado']],
    ['painel da associação', AssociacoesPainel, { alcance: 'associacao' }, undefined, ['Associação', 'Painel']],
    ['painel da plataforma', AssociacoesPainel, { alcance: 'plataforma' }, undefined, undefined],
    ['busca com termo', Busca, { termo: 'boleto' }, 'Busca: boleto', ['Documentação', 'Busca']],
    ['busca vazia', Busca, { termo: '' }, 'Busca', ['Documentação', 'Busca']],
    ['documento', Doc, { doc: { title: 'Guia do sistema' } }, 'Guia do sistema', ['Documentação', 'Guia do sistema']],
    ['conferência sem papel informado', Conferencia, {}, 'Conferir cobranças', ['Jana', 'Decisões do dia', 'Conferir cobranças']],
    ['conferência do financeiro', Conferencia, { pode: { papel: 'financeiro' } }, 'Conferir cobranças', ['Financeiro', 'Conferir cobranças']],
    ['NFS-e com número', NfseShow, { nfse: { id: 5, numero: '123' } }, 'NFSe 123', undefined],
    ['NFS-e sem número', NfseShow, { nfse: { id: 5, numero: null } }, 'NFSe #5', undefined],
    ['devolução sem compra', RegistrarDevolucao, { compra: null, rascunho: null }, 'Nova devolução de compra', ['Compras', 'Devoluções', 'Registrar']],
    ['devolução sem rascunho', RegistrarDevolucao, { compra: { id: 1 }, rascunho: null }, 'Nova devolução de compra', ['Compras', 'Devoluções', 'Registrar']],
    ['devolução com rascunho', RegistrarDevolucao, { compra: { id: 1 }, rascunho: { numero: 'DC-9' } }, 'Devolução DC-9', ['Compras', 'Devoluções', 'Registrar']],
    ['acerto da consignação', Acerto, { remessa: { numero: 'RC-4' } }, 'Acerto RC-4', ['Vendas', 'Consignações', 'Acerto']],
    ['planilha salva', EditorPlanilha, { planilha: { nome: 'Custos' } }, 'Custos', ['Planilhas', 'Custos']],
    ['planilha nova', EditorPlanilha, { planilha: null }, 'Nova planilha', ['Planilhas', 'Nova planilha']],
  ])('%s', (_caso, tela, props, titulo, rotulos) => {
    const shell = shellDe(tela, props);
    expect(shell.title).toBe(titulo);
    expect(trilha(shell)).toEqual(rotulos);
  });

  it.each<[string, unknown, string]>([
    ['tela única', JanaTelaUnica, 'Jana'],
    ['conversa clássica', JanaChat, 'Jana — Chat'],
  ])('Jana, %s: empresa, pessoa e conversa aberta chegam ao menu', (_caso, tela, titulo) => {
    const shell = shellDe(tela, daJana);
    expect(shell.title).toBe(titulo);
    expect(shell.business?.nome).toBe('Empresa 98');
    expect(shell.user?.nome).toBe('Ana Teste');
    expect(shell.activeConvId).toBe('7');
  });

  it('Jana, conversa clássica: o painel ao lado recebe a conversa aberta', () => {
    const { conversaFoco } = shellDe(JanaChat, daJana);
    expect(conversaFoco).toMatchObject({ id: '7', titulo: 'Caixa da semana' });
    expect(conversaFoco?.mensagens).toHaveLength(1);
  });
});
