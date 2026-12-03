// PR U2 · U2-04 · UC-CLICON-05 — a hora sugerida ao marcar consulta. Depois das 23:30 a próxima meia hora
// cheia é 00:00 do dia SEGUINTE: o dia sugerido acompanha (antes ficava "hoje 00:00", já passado).
import { describe, expect, it } from 'vitest';
import { diaIso, proximoHorario } from '../../Modules/Clinica/Resources/js/Pages/Clinica/_components/celular';

describe('U2-04 · UC-CLICON-05 · hora sugerida ao marcar', () => {
  it('antes da meia hora sugere :30 do mesmo dia', () => {
    expect(proximoHorario(new Date(2026, 11, 3, 14, 10, 45))).toEqual({ dia: '2026-12-03', hora: '14:30' });
  });

  it('depois da meia hora sugere a hora cheia seguinte', () => {
    expect(proximoHorario(new Date(2026, 11, 3, 14, 30, 0))).toEqual({ dia: '2026-12-03', hora: '15:00' });
  });

  it('depois das 23:30 vai para 00:00 do dia seguinte', () => {
    expect(proximoHorario(new Date(2026, 11, 3, 23, 40))).toEqual({ dia: '2026-12-04', hora: '00:00' });
  });

  it('na virada do ano também', () => {
    expect(proximoHorario(new Date(2026, 11, 31, 23, 31))).toEqual({ dia: '2027-01-01', hora: '00:00' });
  });

  it('diaIso usa o fuso local', () => {
    expect(diaIso(new Date(2026, 0, 5, 23, 59))).toBe('2026-01-05');
  });
});