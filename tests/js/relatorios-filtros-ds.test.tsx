/**
 * Filtros dos relatórios no desenho do Design System (2026-12-03, Wagner: vale o DS; altura do
 * campo mantida em 30 px). Âncoras: prototipo-ui/design-system/components/PeriodBar/PeriodBar.jsx
 * (atalhos Dia/Semana/Mês rolantes + De/Até) e o rótulo do fieldShell em Input/Input.jsx.
 */
import { describe, it, expect, vi, afterEach } from 'vitest';
import { render, screen, cleanup, fireEvent } from '@testing-library/react';
import { PeriodoRelatorio } from '@/Pages/Relatorios/_shared/PeriodoRelatorio';
import { CampoFiltro } from '@/Pages/Relatorios/_shared/CampoFiltro';
import { ajustarIntervalo, atalhoAtivo, janelaDoAtalho, paraISO } from '@/Pages/Relatorios/_shared/periodo';

afterEach(() => { cleanup(); vi.clearAllMocks(); vi.useRealTimers(); });

const HOJE = new Date(2026, 11, 3); // 03/12/2026, data local

describe('Período dos relatórios · regras do PeriodBar do DS', () => {
  it('as janelas são rolantes: dia = hoje, semana = 7 dias, mês = 30 dias', () => {
    expect(janelaDoAtalho('dia', HOJE)).toEqual({ inicio: '2026-12-03', fim: '2026-12-03' });
    expect(janelaDoAtalho('semana', HOJE)).toEqual({ inicio: '2026-11-27', fim: '2026-12-03' });
    expect(janelaDoAtalho('mes', HOJE)).toEqual({ inicio: '2026-11-04', fim: '2026-12-03' });
  });

  it('reconhece o atalho ativo pelo intervalo, e personalizado não marca nenhum', () => {
    expect(atalhoAtivo('2026-11-27', '2026-12-03', HOJE)).toBe('semana');
    expect(atalhoAtivo('2026-11-01', '2026-12-03', HOJE)).toBeNull();
  });

  it('intervalo invertido: a outra ponta acompanha a que mudou', () => {
    expect(ajustarIntervalo('2026-12-10', '2026-12-03', 'inicio')).toEqual({ inicio: '2026-12-10', fim: '2026-12-10' });
    expect(ajustarIntervalo('2026-12-10', '2026-12-03', 'fim')).toEqual({ inicio: '2026-12-03', fim: '2026-12-03' });
    expect(ajustarIntervalo('2026-12-01', '2026-12-03', 'fim')).toEqual({ inicio: '2026-12-01', fim: '2026-12-03' });
  });

  it('paraISO usa a data local, não UTC', () => {
    expect(paraISO(new Date(2026, 0, 5, 23, 30))).toBe('2026-01-05');
  });
});

describe('PeriodoRelatorio', () => {
  it('clicar Semana manda as duas datas da janela de 7 dias', () => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date(2026, 11, 3, 10, 0));
    const onChange = vi.fn();
    render(<PeriodoRelatorio inicio="2026-11-01" fim="2026-11-30" onChange={onChange} />);
    fireEvent.click(screen.getByRole('button', { name: 'Semana' }));
    expect(onChange).toHaveBeenCalledWith('2026-11-27', '2026-12-03');
  });

  it('marca o atalho ativo com aria-pressed', () => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date(2026, 11, 3, 10, 0));
    render(<PeriodoRelatorio inicio="2026-12-03" fim="2026-12-03" onChange={vi.fn()} />);
    expect(screen.getByRole('button', { name: 'Dia' }).getAttribute('aria-pressed')).toBe('true');
    expect(screen.getByRole('button', { name: 'Mês' }).getAttribute('aria-pressed')).toBe('false');
  });

  it('mudar o Início manda o intervalo; apagar só passa quando aceitaVazio', () => {
    const onChange = vi.fn();
    const { rerender } = render(<PeriodoRelatorio inicio="2026-11-01" fim="2026-11-30" onChange={onChange} />);
    fireEvent.change(screen.getByLabelText('Início'), { target: { value: '2026-11-10' } });
    expect(onChange).toHaveBeenLastCalledWith('2026-11-10', '2026-11-30');
    fireEvent.change(screen.getByLabelText('Início'), { target: { value: '' } });
    expect(onChange).toHaveBeenCalledTimes(1);
    rerender(<PeriodoRelatorio inicio="2026-11-01" fim="2026-11-30" onChange={onChange} aceitaVazio />);
    fireEvent.change(screen.getByLabelText('Início'), { target: { value: '' } });
    expect(onChange).toHaveBeenLastCalledWith('', '2026-11-30');
  });

  it('o atalho ativo não carrega fundo transparente junto do fundo de destaque', () => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date(2026, 11, 3, 10, 0));
    render(<PeriodoRelatorio inicio="2026-12-03" fim="2026-12-03" onChange={vi.fn()} />);
    const classes = screen.getByRole('button', { name: 'Dia' }).className.split(/\s+/);
    expect(classes).toContain('bg-[var(--surface)]');
    expect(classes).not.toContain('bg-transparent');
  });
});

describe('CampoFiltro', () => {
  it('mostra o rótulo em cima do controle', () => {
    render(<CampoFiltro rotulo="Local"><button type="button">Todos os locais</button></CampoFiltro>);
    const rotulo = screen.getByText('Local');
    expect(rotulo.className).toContain('uppercase');
    expect(rotulo.nextElementSibling?.textContent).toBe('Todos os locais');
  });
});
