// A agenda da Fisio mostra a hora DA CLÍNICA, não a do computador de quem olha.
//
// Cobre UC-FAG-10 (Fisio/Agenda) e UC-FPS-56 (Fisio/Pacientes/Show). Quem abria a agenda num
// computador em outro fuso via a sessão das 14h às 17h: o navegador convertia a hora do servidor.
//
// Comando: npx vitest run tests/js/fisio-relogio-da-clinica.test.tsx

import { afterAll, afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { campo, envios, ultimoEnvio } from './apoio/noite-em-brasilia';

vi.mock('@inertiajs/react', async () => (await import('./apoio/noite-em-brasilia')).inertiaFalso());

import { relogioDaEmpresa } from '@/Lib/datetime-br';
import SemanaHoras from '../../Modules/Fisio/Resources/js/Pages/Fisio/Agenda/_components/SemanaHoras';
import { topo } from '../../Modules/Fisio/Resources/js/Pages/Fisio/Agenda/_components/semana';
import { quando } from '../../Modules/Fisio/Resources/js/Pages/Fisio/Public/_components/agendaPortal';
import { LinhaDoTempo, NovoRegistro, Perfil } from '../../Modules/Fisio/Resources/js/Pages/Fisio/Pacientes/Show';

const INICIO = '2026-12-25T14:00:00-03:00';
const NOITE = '2026-12-25T22:30:00-03:00';
const sessao = { id: 7, patient_id: 1, paciente: 'Paciente Exemplo', tipo: 'Sessão', teleconsulta: false, encaixe: false, status: 'confirmado' as const };

afterEach(cleanup);

describe.each(['America/Sao_Paulo', 'America/Manaus', 'Europe/Lisbon', 'Asia/Tokyo'])('UC-FAG-10 · computador em %s', (fuso) => {
  const antes = process.env.TZ;
  beforeAll(() => { process.env.TZ = fuso; });
  afterAll(() => { if (antes === undefined) delete process.env.TZ; else process.env.TZ = antes; });

  it('UC-FAG-10 a sessão das 14h aparece às 14h, no dia dela', () => {
    expect(relogioDaEmpresa(INICIO).getHours()).toBe(14);
    expect(topo(INICIO)).toBe((14 - 8) * 52);
    expect(quando(INICIO)).toBe('sex, 25/12 · 14:00');
    const { container } = render(
      <SemanaHoras segunda="2026-12-21" hoje="2026-12-25" bloqueios={[]} abrir={() => {}}
        atendimentos={[{ ...sessao, inicio: INICIO, fim: '2026-12-25T14:50:00-03:00' }, { ...sessao, id: 8, inicio: NOITE, fim: '2026-12-25T23:20:00-03:00' }]} />,
    );
    expect(container.querySelector('[data-dia="2026-12-25"] [data-atendimento="7"]')).not.toBeNull();
    // A das 22h30 não pula para o dia seguinte.
    expect(container.querySelector('[data-dia="2026-12-25"] [data-atendimento="8"]')).not.toBeNull();
  });

  it('UC-FAG-10 controle: hora em UTC não diz o fuso da clínica e segue o instante', () => {
    expect(relogioDaEmpresa('2026-12-25T17:00:00.000000Z').getTime()).toBe(Date.parse(INICIO));
  });
});

describe('UC-FPS-56 · o que a ficha já sabe entra escrito', () => {
  const base = { pacienteId: 3, corrigindo: null, onPronto: vi.fn(), cif: [], ficha: { queixa: 'Dor no joelho', objetivos: ['Subir escada', 'Caminhar'] } };

  it('UC-FPS-56 a avaliação abre com a queixa e os objetivos, e mostra o CREFITO do cadastro', () => {
    render(<NovoRegistro {...base} crefito="CREFITO-10/000000-F" />);
    fireEvent.click(screen.getByRole('radio', { name: 'Avaliação' }));
    expect(campo('av-queixa').value).toBe('Dor no joelho');
    expect(campo('av-objetivo').value).toBe('Subir escada\nCaminhar');
    expect(screen.getByText('CREFITO-10/000000-F')).toBeTruthy();
    expect(screen.queryByLabelText(/CREFITO de quem assina/)).toBeNull();
  });

  it('UC-FPS-56 sem CREFITO no cadastro, a tela leva a cadastrar', () => {
    render(<NovoRegistro {...base} crefito={null} />);
    expect(screen.getByText('Cadastrar meu CREFITO').getAttribute('href')).toBe('/fisio/onboarding');
  });

  describe('UC-FPS-56 · editar a ficha depois que ela mudou com a tela aberta', () => {
    const ficha = { id: 9, nome: 'Paciente Exemplo', telefone: null, main_complaint: null, goals: [] as string[], sessions_per_week: 3, condition_flags: [], bloqueado: false, responsavel: null };
    const depois = { ...ficha, main_complaint: 'Dor no joelho', goals: ['Subir escada'] };
    const abrir = () => {
      envios.length = 0;
      const tela = (p: typeof ficha) => <Perfil paciente={p as never} condicoes={[]} podeEditar variante="compacto" />;
      const { rerender } = render(tela(ficha));
      rerender(tela(depois as never)); // assinou a avaliação: o servidor completou a ficha
      fireEvent.click(screen.getByRole('button', { name: 'Editar' }));
    };

    it('UC-FPS-56 "Editar" abre com o que está na ficha agora, e salvar sem mexer não manda queixa nem objetivos', () => {
      abrir();
      expect(campo('fisio-queixa').value).toBe('Dor no joelho');
      fireEvent.click(screen.getByRole('button', { name: 'Salvar perfil' }));
      expect(ultimoEnvio()).toEqual({ metodo: 'put', url: '/fisio/pacientes/9', dados: { sessions_per_week: 3 } });
    });

    it('UC-FPS-56 vai só o campo que a pessoa mudou, também quando ela apaga de propósito', () => {
      abrir();
      fireEvent.change(campo('fisio-queixa'), { target: { value: '' } });
      fireEvent.click(screen.getByRole('button', { name: 'Salvar perfil' }));
      expect(ultimoEnvio()?.dados).toEqual({ main_complaint: '', sessions_per_week: 3 });
    });
  });
});

describe('UC-FPS-57 · a avaliação assinada mostra cada parte na sua linha', () => {
  it('UC-FPS-57 a quebra de linha gravada aparece na leitura', () => {
    const r = { id: 1, kind: 'avaliacao', body: { historia_doenca: 'Piora à noite.\nDor agora (0–10): 6' }, signed_at: '2026-12-25T14:00:00Z', assinado_por: 'Profissional Ficticio', signed_crefito: '1-F', amends_id: null };
    render(<LinhaDoTempo registros={[r] as never} podeEditar={false} onCorrigir={vi.fn()} />);
    const dd = screen.getByText(/Dor agora/);
    expect(dd.textContent).toContain('noite.\nDor agora');
    expect(dd.className).toContain('whitespace-pre-line');
  });
});
