/**
 * Usabilidade do Fisio, onda 3 (2026-12-24) — medido no RENDER.
 *
 * Âncora: charters e casos de Fisio/Agenda, Pesquisa, Onboarding, Questionarios, Painel e
 * Public/EnvioHistorico. Rótulos escritos à mão de propósito (§5 2026-06-05). Dados fictícios.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { useState, type ReactNode } from 'react';

const { put, visit, reload } = vi.hoisted(() => ({ put: vi.fn(), visit: vi.fn(), reload: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: { errors: {} }, url: '/fisio' }),
  router: { post: vi.fn(), get: vi.fn(), delete: vi.fn(), reload, visit },
  // Formulário com estado de verdade: `isDirty` e `reset` são o que a troca de passo usa.
  useForm: (inicial: Record<string, unknown>) => {
    const [data, setTudo] = useState(inicial);
    return {
      data, processing: false, errors: {}, put, post: vi.fn(),
      setData: (k: string, v: unknown) => setTudo((d) => ({ ...d, [k]: v })),
      isDirty: JSON.stringify(data) !== JSON.stringify(inicial),
      setDefaults: vi.fn(), clearErrors: vi.fn(), reset: () => setTudo(inicial),
    };
  },
  Link: ({ href, children, ...r }: { href: string; children: ReactNode }) => <a href={href} {...r}>{children}</a>,
  Head: () => null,
  Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/Hooks/useTheme', () => ({ useTheme: () => ({ effective: 'light' }) }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));
vi.mock('../../Modules/Fisio/Resources/js/Pages/Fisio/_components/FisioAreaHeader', () => ({ default: ({ actions }: { actions?: ReactNode }) => <>{actions}</> }));

import EscolhaPaciente from '../../Modules/Fisio/Resources/js/Pages/Fisio/_components/EscolhaPaciente';
import Pesquisa from '../../Modules/Fisio/Resources/js/Pages/Fisio/Pesquisa/Index';
import Onboarding from '../../Modules/Fisio/Resources/js/Pages/Fisio/Onboarding';
import Questionarios, { type InstrumentoCatalogo } from '../../Modules/Fisio/Resources/js/Pages/Fisio/Questionarios/Index';
import Painel from '../../Modules/Fisio/Resources/js/Pages/Fisio/Painel';
import EnvioHistorico from '../../Modules/Fisio/Resources/js/Pages/Fisio/Public/EnvioHistorico';

beforeEach(() => { put.mockReset(); visit.mockReset(); reload.mockReset(); });
afterEach(() => cleanup());

const fetchResponde = (status: number, json: unknown = {}) => {
  const f = vi.fn().mockResolvedValue({ status, ok: status < 300, json: () => Promise.resolve(json) });
  globalThis.fetch = f as unknown as typeof fetch;
  return f;
};

describe('escolha do paciente com busca', () => {
  const pacientes = [{ id: 1, nome: 'João Exemplo' }, { id: 2, nome: 'Maria Teste' }];

  it('UC-FAG-09 · acha pelo nome sem acento e devolve o id escolhido', () => {
    const escolher = vi.fn();
    render(<EscolhaPaciente id="x" pacientes={pacientes} valor="" onEscolher={escolher} />);
    fireEvent.click(screen.getByRole('combobox'));
    fireEvent.change(screen.getByLabelText('Buscar paciente'), { target: { value: 'exemplo joao' } });
    expect(screen.queryByRole('option', { name: 'Maria Teste' })).toBeNull();
    fireEvent.click(screen.getByRole('option', { name: 'João Exemplo' }));
    expect(escolher).toHaveBeenCalledWith('1');
  });

  it('UC-FAG-09 · lista que não chegou diz isso e deixa carregar de novo', () => {
    render(<EscolhaPaciente id="x" valor="" onEscolher={vi.fn()} />);
    fireEvent.click(screen.getByRole('combobox'));
    expect(screen.queryByText('Nenhum paciente para escolher.')).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Carregar de novo' }));
    expect(reload).toHaveBeenCalledWith({ only: ['pacientes'] });
  });
});

describe('área do estudo em tabela', () => {
  const estudo = { id: 4, title: 'Estudo fictício', status: 'ativo', cep_opinion_number: '1', protocol_version: '1', tcle_version: '1', starts_on: '2026-11-01', ends_on: null, locked_at: null, lock_reason: null, momentos: [] };
  const base = { estudos: [estudo], estudo, instrumentos: [], rotulos: {}, assistente_ligado: false };
  const participantes = [
    { id: 1, code: 'P-AAA111', nome: null, entered_on: '2026-11-01', exited_on: null, exit_type: null, exit_reason: null },
    { id: 2, code: 'P-BBB222', nome: null, entered_on: '2026-11-02', exited_on: '2026-11-20', exit_type: 'conclusao', exit_reason: 'terminou' },
  ];

  it('UC-FES-23 · participantes têm colunas nomeadas; sem permissão de nome não há coluna Nome; quem saiu não tem ação', () => {
    render(<Pesquisa {...base} ve_nome={false} participantes={participantes} />);
    const tabela = screen.getByRole('table', { name: 'Participantes do estudo' });
    expect(within(tabela).getAllByRole('columnheader').map((c) => c.textContent)).toEqual(['Código', 'Entrada', 'Situação', 'Ação']);
    expect(within(tabela).getByRole('button', { name: 'Registrar saída de P-AAA111' })).toBeTruthy();
    expect(within(tabela).queryByRole('button', { name: 'Registrar saída de P-BBB222' })).toBeNull();
    expect(within(tabela).getByText('terminou')).toBeTruthy();
  });

  it('UC-FES-23 · com permissão de nome a coluna Nome aparece', () => {
    render(<Pesquisa {...base} ve_nome participantes={[{ ...participantes[0]!, nome: 'Pessoa Fictícia' }]} />);
    expect(screen.getByRole('columnheader', { name: 'Nome' })).toBeTruthy();
    expect(screen.getByText('Pessoa Fictícia')).toBeTruthy();
  });
});

describe('primeira configuração', () => {
  const props = { perfil: { nome_exibicao: 'Fulano', crefito: '' }, atendimento: null, canal: null, aceite_qr: false, protocolos: [], favoritos: [], concluido: false, pode_editar: true };
  const nome = () => screen.getByLabelText('Nome como o paciente vê') as HTMLInputElement;

  it('UC-FOB-07 · sem mudança, trocar de passo não pergunta nada', () => {
    render(<Onboarding {...props} />);
    fireEvent.click(screen.getByRole('button', { name: /Como você atende/ }));
    expect(screen.queryByRole('alertdialog')).toBeNull();
    expect(screen.getByRole('heading', { level: 2 }).textContent).toBe('Como você atende?');
  });

  it('UC-FOB-07 · com mudança pergunta; cancelar fica no passo com o texto, sair volta ao gravado, e nada é enviado', () => {
    render(<Onboarding {...props} />);
    fireEvent.change(nome(), { target: { value: 'Fulano de Tal' } });
    fireEvent.click(screen.getByRole('button', { name: /Como você atende/ }));
    expect(screen.getByRole('alertdialog').textContent).toContain('Sair deste passo sem gravar?');
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }));
    expect(nome().value).toBe('Fulano de Tal');

    fireEvent.click(screen.getByRole('button', { name: /Como você atende/ }));
    fireEvent.click(screen.getByRole('button', { name: 'Sair sem gravar' }));
    expect(screen.getByRole('heading', { level: 2 }).textContent).toBe('Como você atende?');
    fireEvent.click(screen.getByRole('button', { name: 'Voltar' }));
    expect(nome().value).toBe('Fulano');
    expect(put).not.toHaveBeenCalled();
  });
});

describe('texto do questionário', () => {
  const inst: InstrumentoCatalogo = {
    codigo: 'eva', nome: 'EVA — dor', regiao: 'geral', tipo: 'escala', n_itens: 0, faixa_item: [0, 10], origem: 'paciente', pontuacao: 'x',
    faixa_escore: null, direcao: null, versao: null, texto_pendente: false, pronto_para_paciente: true, grupo: 'livre', liberado: true, ativo: true,
    licenca: null, conferido: null, texto: { instrucao: 'texto fictício', itens: {}, opcoes: null, ancoras: null }, referencias: [],
  };
  const abrir = () => {
    render(<Questionarios instrumentos={[inst]} bloqueados={[]} pode_editar />);
    fireEvent.click(screen.getByRole('button', { name: 'Ver ou trocar o texto para o paciente' }));
  };

  it('UC-FQC-06 · tirar o texto pede confirmação; se o servidor recusa, o editor fica aberto com o motivo', async () => {
    const f = fetchResponde(403, { message: 'Sem permissão.' });
    abrir();
    fireEvent.click(screen.getByRole('button', { name: 'Tirar o texto' }));
    expect(f).not.toHaveBeenCalled();
    fireEvent.click(within(screen.getByRole('alertdialog')).getByRole('button', { name: 'Tirar o texto' }));
    await waitFor(() => expect(screen.getByRole('alert').textContent).toContain('Sem permissão.'));
    expect(f.mock.calls[0]![0]).toBe('/fisio/questionarios/eva/texto');
    expect(f.mock.calls[0]![1].method).toBe('DELETE');
    expect(screen.getByRole('button', { name: 'Salvar texto' })).toBeTruthy();
    expect(reload).not.toHaveBeenCalled();
  });

  it('UC-FQC-06 · sem conexão, salvar avisa, destrava o botão e mantém o que foi digitado', async () => {
    globalThis.fetch = vi.fn().mockRejectedValue(new Error('rede')) as unknown as typeof fetch;
    abrir();
    fireEvent.click(screen.getByRole('checkbox', { name: /Confirmo que é o texto/ }));
    fireEvent.click(screen.getByRole('button', { name: 'Salvar texto' }));
    await waitFor(() => expect(screen.getByRole('alert').textContent).toContain('Sem conexão'));
    expect((screen.getByRole('button', { name: 'Salvar texto' }) as HTMLButtonElement).disabled).toBe(false);
    expect(screen.getByDisplayValue('texto fictício')).toBeTruthy();
  });
});

describe('painel', () => {
  const item = (id: number, nome: string) => ({ patient_id: id, nome, motivos: ['dor_alta' as const], clinico: ['dor_alta' as const], abandono: [], ultima_dor: 8, ultimo_registro: '2026-12-01' });
  const linha = { id: 1, nome: 'Pessoa Um', sessions_per_week: 3, programa_ativo: true, adesao_7d: 60, ultima_dor: 4, ultimo_registro: '2026-12-01', nivel: 2, sequencia: 1, em_pausa: false };
  const regras = { subida_minima_dor: 2, limiar_dor_padrao: 7, dias_sem_registro: 4 };

  it('UC-FPN-13 · J e K levam o foco ao paciente marcado; E abre a ficha dele', () => {
    render(<Painel regras={regras} atencao={[item(1, 'Pessoa Um'), item(2, 'Pessoa Dois')]} pacientes={[]} />);
    fireEvent.keyDown(document.body, { key: 'j' });
    expect(document.activeElement?.textContent).toBe('Pessoa Dois');
    fireEvent.keyDown(document.activeElement!, { key: 'e' });
    expect(visit).toHaveBeenCalledWith('/fisio/pacientes/2');
    fireEvent.keyDown(document.activeElement!, { key: 'k' });
    expect(document.activeElement?.textContent).toBe('Pessoa Um');
  });

  it('UC-FPN-15 · o cartão da tela estreita traz os mesmos dados da linha da tabela', () => {
    const { container } = render(<Painel regras={regras} atencao={[]} pacientes={[linha]} />);
    const cartoes = container.querySelector('[data-contract="fisio-painel-cartoes"]')!;
    expect(cartoes.textContent).toContain('Pessoa Um');
    expect(cartoes.textContent).toContain('60%');
    expect(cartoes.textContent).toContain('Avulso');
    expect(cartoes.querySelectorAll('dt')).toHaveLength(5);
    expect(container.querySelector('[data-contract="fisio-painel-tabela"]')).toBeTruthy();
  });
});

describe('enviar meu histórico em passos', () => {
  const props = { token: 'tok', texto: 'Texto fictício da autorização.', texto_versao: 'v0', tipos: ['Encounter', 'Observation'], finalidades: ['cuidado'], autorizacoes: [] };
  const continuar = () => fireEvent.click(screen.getByRole('button', { name: 'Continuar' }));
  const ateOFim = () => {
    fireEvent.change(screen.getByLabelText('Código que a clínica de destino lhe deu'), { target: { value: 'abc123' } });
    continuar();
    fireEvent.click(screen.getByRole('checkbox', { name: 'Dor registrada' }));
    continuar();
  };

  it('UC-FEH-11 · não avança sem código, mostra o resumo e só então autoriza com o mesmo corpo', async () => {
    const f = fetchResponde(201);
    render(<EnvioHistorico {...props} />);
    expect((screen.getByRole('button', { name: 'Continuar' }) as HTMLButtonElement).disabled).toBe(true);
    ateOFim();
    const resumo = document.querySelector('[data-contract="fisio-envio-resumo"]')!;
    expect(resumo.textContent).toContain('ABC123');
    expect(resumo.textContent).toContain('Atendimentos');
    expect(resumo.textContent).not.toContain('Dor registrada');
    expect(screen.getByText('Texto fictício da autorização.')).toBeTruthy();
    const autorizar = screen.getByRole('button', { name: 'Autorizar o envio' }) as HTMLButtonElement;
    expect(autorizar.disabled).toBe(true);
    expect(f).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('checkbox', { name: /Li e autorizo/ }));
    fireEvent.click(autorizar);
    await waitFor(() => expect(screen.getByRole('status').textContent).toContain('Autorização registrada'));
    expect(f.mock.calls[0]![0]).toBe('/fisio/p/tok/envio');
    expect(JSON.parse(f.mock.calls[0]![1].body)).toEqual({
      codigo: 'abc123', finalidade: 'cuidado', tipos: ['Encounter'], periodo_inicio: null, periodo_fim: null, validade: 'uma_vez', valido_ate: null, aceito: true,
    });
  });

  it('UC-FEH-11 · código recusado leva de volta ao passo do código, com a mensagem e o que já foi preenchido', async () => {
    fetchResponde(422, { errors: { codigo: ['Código inválido.'] } });
    render(<EnvioHistorico {...props} />);
    ateOFim();
    fireEvent.click(screen.getByRole('checkbox', { name: /Li e autorizo/ }));
    fireEvent.click(screen.getByRole('button', { name: 'Autorizar o envio' }));
    await waitFor(() => expect(screen.getByRole('alert').textContent).toContain('Código inválido.'));
    expect((screen.getByLabelText('Código que a clínica de destino lhe deu') as HTMLInputElement).value).toBe('abc123');
    continuar();
    expect(screen.getByRole('checkbox', { name: 'Dor registrada' }).getAttribute('aria-checked')).toBe('false');
  });
});
