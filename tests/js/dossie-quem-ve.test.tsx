// Selo "quem vê" do dossiê (US-ASSOC-023 · protótipo saude/Dossie.dc.html, campo `tranca`).
//
// O texto do selo é uma promessa de sigilo ao profissional: tem de dizer o acesso que o
// backend aplica. Medicina, Psicologia e Serviço social leem para mais gente do que o
// protótipo dizia (conferido em 2026-12-08 nos *Acesso.php de cada módulo); por isso o
// texto dessas três difere do protótipo de propósito.

import { describe, it, expect, afterEach } from 'vitest';
import { render, cleanup } from '@testing-library/react';

import { DossieCabecalho, DossieQuemVe } from '@/Components/shared/Dossie';

afterEach(cleanup);

describe('DossieQuemVe', () => {
  it('mostra o texto com o cadeado no contrato dossie-quem-ve', () => {
    const { container } = render(<DossieQuemVe texto="Prontuário nutricional · nutricionistas da equipe" />);
    const selo = container.querySelector('[data-contract="dossie-quem-ve"]');
    expect(selo?.textContent).toBe('Prontuário nutricional · nutricionistas da equipe');
    expect(selo?.querySelector('svg[aria-hidden="true"]')).not.toBeNull();
  });

  it('o cabeçalho do dossiê usa o mesmo selo quando recebe tranca, e nenhum sem ela', () => {
    const com = render(<DossieCabecalho nome="Ana Souza" trilha="Pacientes" linha="Linha" etiquetas={[]} tranca="Dossiê da equipe · cada um abre só a sua parte" />);
    expect(com.container.querySelector('[data-contract="dossie-quem-ve"]')?.textContent).toBe('Dossiê da equipe · cada um abre só a sua parte');
    cleanup();
    const sem = render(<DossieCabecalho nome="Ana Souza" trilha="Pacientes" linha="Linha" etiquetas={[]} />);
    expect(sem.container.querySelector('[data-contract="dossie-quem-ve"]')).toBeNull();
  });
});
