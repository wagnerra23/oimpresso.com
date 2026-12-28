/**
 * Agenda de instalação da CV — o bloqueio sem janela fica visível (UC-CVAG-04 · US-COMVIS-007 · UC-FLX-21).
 *
 * Âncora: SPEC US-COMVIS-007 DoD "Bloqueia sem janela … 422 dizendo com quem e quando" + charter da Agenda
 * ("o alerta 'Horário ocupado: não agendado' mostra com quem e quando"). A mensagem abaixo é a forma que
 * AgendaInstalacao::agendar devolve (InstalacaoAgendaContratoTest UC-CVINST-02), escrita à mão.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';

const reload = vi.fn();
const ir = vi.fn();
vi.mock('@inertiajs/react', () => ({
  router: { reload: (...a: unknown[]) => reload(...a), get: (...a: unknown[]) => ir(...a) },
  Deferred: ({ children }: { children: unknown }) => children,
  Head: () => null,
  usePage: () => ({ props: { shell: { menu: [] } }, url: '/comunicacao-visual/agenda' }),
  Link: ({ href, children, ...resto }: { href: string; children: unknown }) => <a href={href} {...resto}>{children as never}</a>,
}));

import Agenda, { BlocoInstalacao, FormAgendar, GradeSemana, type InstalacaoAgenda } from '@/Pages/ComunicacaoVisual/Agenda';
import { folga, ocupaNoDia } from '@/Pages/ComunicacaoVisual/_lib/semana';

const EQUIPE = [{ id: 7, nome: 'Instalador Alfa' }];
const OS = [{ id: 41, numero: 'OS-41', etapa: 'instalacao' }];
const MSG = 'Horário ocupado: Instalador Alfa já está na instalação #12 (OS-40), de 21/10/2026 09:00 a 11:00.';

function responde(status: number, corpo: unknown) {
  globalThis.fetch = vi.fn().mockResolvedValue({ status, json: () => Promise.resolve(corpo) }) as unknown as typeof fetch;
}

function preencherEEnviar() {
  render(<FormAgendar equipe={EQUIPE} os={OS} diaPadrao="2026-10-21" osInicial="41" />);
  fireEvent.click(screen.getByRole('checkbox'));
  fireEvent.click(screen.getByRole('button', { name: 'Agendar' }));
}

afterEach(() => {
  vi.restoreAllMocks();
  reload.mockReset();
  ir.mockReset();
});

describe('Agenda CV · bloqueio sem janela', () => {
  it('UC-CVAG-04 · 422 "Horário ocupado" vira o alerta com quem e quando, e a agenda não recarrega', async () => {
    responde(422, { message: MSG });
    preencherEEnviar();

    const alerta = await screen.findByText(/Horário ocupado: não agendado/);
    const caixa = alerta.closest('[data-contract="bloqueio"]');
    expect(caixa).not.toBeNull();
    expect(caixa?.textContent).toContain('Instalador Alfa');
    expect(caixa?.textContent).toContain('21/10/2026 09:00 a 11:00');
    expect(reload).not.toHaveBeenCalled();

    const [url, init] = (globalThis.fetch as unknown as ReturnType<typeof vi.fn>).mock.calls[0];
    expect(url).toBe('/comunicacao-visual/api/os/41/instalacao');
    expect(JSON.parse(init.body)).toMatchObject({ inicio: '2026-10-21 08:00', fim: '2026-10-21 10:00', equipe: [7] });
  });

  it('UC-CVAG-04 · controle: 422 de dado inválido não se passa por falta de janela', async () => {
    responde(422, { message: 'O campo fim deve ser posterior a inicio.' });
    preencherEEnviar();

    await screen.findByText('O campo fim deve ser posterior a inicio.');
    expect(document.querySelector('[data-contract="bloqueio"]')).toBeNull();
  });

  it('UC-CVAG-04 · controle: 201 agenda, recarrega só a agenda e não mostra bloqueio', async () => {
    responde(201, { id: 99 });
    preencherEEnviar();

    await screen.findByText('Instalação agendada para 21/10, das 08:00 às 10:00.');
    expect(document.querySelector('[data-contract="bloqueio"]')).toBeNull();
    await waitFor(() => expect(reload).toHaveBeenCalledWith({ only: ['instalacoes', 'visitas'] }));
  });

  it.each([
    ['a semana de hoje', '2026-12-21', '2026-12-24'],
    ['uma semana que passou', '2026-12-14', '2026-12-24'],
    ['uma semana à frente', '2026-12-28', '2026-12-28'],
  ])('UC-CVAG-06 · com %s aberta, o dia sugerido nunca é um que já passou', (_caso, semana, esperado) => {
    vi.useFakeTimers({ toFake: ['Date'], now: new Date(2026, 11, 24, 9, 0) });
    try {
      render(<Agenda semana={semana} equipe={EQUIPE} os={OS} instalacoes={[]} podeAgendar />);
      const dia = document.getElementById('ag-dia') as HTMLInputElement;
      expect(dia.value).toBe(esperado);
      expect(dia.min).toBe('2026-12-24');
    } finally {
      vi.useRealTimers();
    }
  });

  it('UC-CVAG-09 · a semana mostra, por pessoa e dia, quem está cheio, quem está livre e por quantas horas', () => {
    const i = (id: number, inicio: string, fim: string, quem: number[], status = 'agendada'): InstalacaoAgenda => ({ id, os_id: id, os_numero: `OS-${id}`, inicio: `${inicio}:00-03:00`, fim: `${fim}:00-03:00`, equipe: quem.map((p) => ({ id: p, nome: null })), veiculo: null, status });
    const dias = ['2026-10-19', '2026-10-20', '2026-10-21', '2026-10-22'].map((iso) => ({ rotulo: iso.slice(8), iso }));
    render(<GradeSemana dias={dias} hoje="2026-10-19" equipe={[{ id: 7, nome: 'Alfa' }, { id: 8, nome: 'Beta' }]}
      visitas={[{ id: 3, inicio: '2026-10-21T14:00:00-03:00', fim: '2026-10-21T15:30:00-03:00', pessoa: 8 }]}
      instalacoes={[i(1, '2026-10-19T08:00', '2026-10-19T12:00', [7, 8]), i(2, '2026-10-19T13:00', '2026-10-19T17:00', [7]), i(4, '2026-10-20T14:00', '2026-10-22T10:00', [7]), i(5, '2026-10-22T08:00', '2026-10-22T18:00', [8], 'aguardando_reagendamento')]} />);
    const celula = (p: number, dia: string) => document.querySelector(`[data-celula="${p}:${dia}"]`)!;
    const estado = (p: number) => dias.map((d) => celula(p, d.iso).querySelector('[data-folga]')?.getAttribute('data-folga'));
    // Alfa: 4 h + 4 h; das 14h às 18h; o dia inteiro; das 8h às 10h. Beta: 4 h; nada; visita de 1h30; a que espera data não segura.
    expect(estado(7)).toEqual(['Cheio', 'Livre por 4h', 'Cheio', 'Livre por 6h']);
    expect(estado(8)).toEqual(['Livre por 4h', 'Livre', 'Livre por 6h30', 'Livre']);
    expect(celula(8, '2026-10-21').querySelector('a')?.getAttribute('href')).toBe('/comunicacao-visual/visitas/3');
    expect(celula(7, '2026-10-19').querySelectorAll('a')).toHaveLength(2);
    expect([ocupaNoDia({ inicio: '2026-10-19T08:00', fim: '2026-10-19T09:00' }, '2026-10-20'), folga(600)[0]]).toEqual([0, 'Cheio']);
  });

  it('UC-CVAG-13 · marcar para outra semana leva a grade até ela e mantém o formulário; na mesma, só recarrega', async () => {
    responde(201, { id: 99 });
    const { unmount } = render(<FormAgendar equipe={EQUIPE} os={OS} diaPadrao="2026-10-21" osInicial="41" semana="2026-10-12" />);
    fireEvent.click(screen.getByRole('checkbox'));
    fireEvent.click(screen.getByRole('button', { name: 'Agendar' }));
    await screen.findByText('Instalação agendada para 21/10, das 08:00 às 10:00.');
    expect(ir).toHaveBeenCalledWith('/comunicacao-visual/agenda', { semana: '2026-10-21' }, { preserveScroll: true, preserveState: true, only: ['semana', 'instalacoes', 'visitas'] });
    expect(reload).not.toHaveBeenCalled();
    unmount();
    ir.mockReset();
    render(<FormAgendar equipe={EQUIPE} os={OS} diaPadrao="2026-10-25" osInicial="41" semana="2026-10-19" />); // domingo ainda é da semana
    fireEvent.click(screen.getByRole('checkbox'));
    fireEvent.click(screen.getByRole('button', { name: 'Agendar' }));
    await waitFor(() => expect(reload).toHaveBeenCalledTimes(1));
    expect(ir).not.toHaveBeenCalled();
  });

  it('UC-CVAG-08 · o endereço da obra vai no agendamento só quando é outro', async () => {
    responde(201, { id: 99 });
    render(<FormAgendar equipe={EQUIPE} os={OS} diaPadrao="2026-10-21" osInicial="41" />);
    fireEvent.click(screen.getByRole('checkbox'));
    fireEvent.change(screen.getByLabelText('Endereço da obra'), { target: { value: ' Shopping T, loja 22 ' } });
    fireEvent.click(screen.getByRole('button', { name: 'Agendar' }));
    await screen.findByText('Instalação agendada para 21/10, das 08:00 às 10:00.');
    const corpo = JSON.parse((globalThis.fetch as unknown as ReturnType<typeof vi.fn>).mock.calls[0]![1].body);
    expect(corpo.endereco).toBe('Shopping T, loja 22');
  });

  it('UC-CVAG-05 · cada instalação da grade abre a tela da instalação', () => {
    render(<BlocoInstalacao instalacao={{ id: 12, os_id: 40, os_numero: 'OS-40', inicio: '2026-10-21T09:00:00-03:00', fim: '2026-10-21T11:00:00-03:00', equipe: [], veiculo: null, status: 'agendada' }} />);
    expect(screen.getByRole('link', { name: /OS-40/ }).getAttribute('href')).toBe('/comunicacao-visual/instalacoes/12');
  });
});
