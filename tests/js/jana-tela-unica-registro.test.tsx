// UC-JUNICA-58 — Ajustes › Registro da tela única da Jana (resources/js/Pages/Jana/TelaUnica.casos.md).
import { afterEach, describe, expect, it } from 'vitest';
import { cleanup, render, screen, within } from '@testing-library/react';
import RegistroDaJana from '@/Pages/Jana/_components/unica/RegistroDaJana';
import { quandoFoi } from '@/Pages/Jana/_components/unica/quandoFoi';

afterEach(cleanup);

const registro = [
  { id: 3, quando: '2026-12-16T12:12:00Z', tipo: 'Cobrança', oque: 'Oi, tudo bem?', quem: 'Você', onde: 'pelo celular', desfeita: false },
  { id: 2, quando: '2026-12-14T13:40:00Z', tipo: 'Recado', oque: 'Avisar o fornecedor', quem: 'Maria', onde: 'pelo WhatsApp', desfeita: true },
];

describe('UC-JUNICA-58 · Ajustes › Registro', () => {
  it('UC-JUNICA-58 · mostra o que foi aprovado, com quem, por onde e quando; a desfeita leva o aviso', () => {
    render(<RegistroDaJana itens={registro} />);
    const card = document.querySelector('[data-contract="jana-registro"]') as HTMLElement;
    expect(card.textContent).toContain('2 aprovações nos últimos 30 dias');
    expect(card.textContent).toContain('Nada se apaga.');
    const linhas = Array.from(within(card).getByRole('list', { name: 'O que foi aprovado' }).querySelectorAll('li')).map((l) => l.textContent ?? '');
    expect(linhas[0]).toContain('Cobrança');
    expect(linhas[0]).toContain('Oi, tudo bem?');
    expect(linhas[0]).toContain(`Você aprovou pelo celular · ${quandoFoi(registro[0]!.quando)}`);
    expect(linhas[0]).not.toContain('Desfeita');
    expect(linhas[1]).toContain('Maria aprovou pelo WhatsApp');
    expect(linhas[1]).toContain('Desfeita');
  });

  it('UC-JUNICA-58 · sem aprovações, diz que não há nada e não mostra lista', () => {
    render(<RegistroDaJana itens={[]} />);
    expect(screen.getByText('Nada aprovado nos últimos 30 dias')).toBeTruthy();
    expect(screen.queryByRole('list', { name: 'O que foi aprovado' })).toBeNull();
  });

  it('UC-JUNICA-58 · a hora sai como dia/mês às hora:minuto', () => {
    expect(quandoFoi('2026-12-16T12:12:00Z')).toMatch(/^\d{2}\/\d{2} às \d{2}:\d{2}$/);
    expect(quandoFoi('não é data')).toBe('');
  });
});
