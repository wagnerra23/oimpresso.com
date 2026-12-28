// @covers-us US-FISIO-007b US-NP-015
/** Consentimento no app do paciente (UC-FPP-05 · UC-NPA-03): dado de saúde nunca vem marcado (LGPD, art. 11, I). */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';

const reload = vi.fn();
vi.mock('@inertiajs/react', () => ({ router: { reload: () => reload() } }));

import { EtapaConsentimento } from '@/Components/shared/AppPacienteEntrada';

const fetchSpy = vi.fn();
const montar = () => render(<EtapaConsentimento base="/fisio/p/tok" clinica="Clínica Fixture" versao="v1" telefone="(48) 3000-0098" opcionais={[{ purpose: 'whatsapp', version: 'v1' }]} />); // pii-allowlist

beforeEach(() => {
  reload.mockReset();
  fetchSpy.mockReset();
  fetchSpy.mockResolvedValue({ status: 201, json: async () => ({}) });
  vi.stubGlobal('fetch', fetchSpy);
});
afterEach(() => vi.unstubAllGlobals());

describe('autorizações do app do paciente', () => {
  it('nada vem marcado, e sem marcar não dá para concordar', () => {
    montar();
    for (const s of screen.getAllByRole('switch')) expect(s.getAttribute('aria-checked')).toBe('false');
    const b = screen.getByRole('button', { name: 'Concordo e começar' }) as HTMLButtonElement;
    expect(b.disabled).toBe(true);
    fireEvent.submit(b.closest('form')!);
    expect(fetchSpy).not.toHaveBeenCalled();
  });

  it('quem marca grava só o que marcou', async () => {
    montar();
    fireEvent.click(screen.getByRole('switch', { name: /Meu tratamento/ }));
    fireEvent.click(screen.getByRole('button', { name: 'Concordo e começar' }));
    await waitFor(() => expect(reload).toHaveBeenCalledTimes(1));
    expect(fetchSpy.mock.calls.map((c) => JSON.parse((c[1] as { body: string }).body))).toEqual([{ purpose: 'teleatendimento', aceito: true }]);
  });

  it('sem autorizar, a pessoa vê o que continua valendo, o telefone e o caminho de volta; nada é gravado', () => {
    montar();
    fireEvent.click(screen.getByRole('button', { name: 'Continuar sem autorizar' }));
    expect(screen.getByRole('link', { name: /Ligar para/ }).getAttribute('href')).toBe('tel:4830000098'); // pii-allowlist
    expect(fetchSpy).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Ver as autorizações' }));
    expect(screen.getByRole('switch', { name: /Meu tratamento/ }).getAttribute('aria-checked')).toBe('false');
  });
});
