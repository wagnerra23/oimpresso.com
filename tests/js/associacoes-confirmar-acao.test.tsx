// UC-ASSOCM-09 — confirmação e erro de ação nas telas da Associação.
//
// Âncora: Mensalidades.casos.md (UC-ASSOCM-09). O `window.confirm` saiu das telas da Associação
// (Mensalidades, Paciente, Assembleias, Entidade, Minha aposentadoria): a confirmação passou a
// ser o AlertDialog do DS via `useConfirmar`, e o erro de validação que antes ficava mudo
// (o toast global só lê `flash.error`) aparece em `ErroDaAcao`. Este arquivo prova o contrato
// das duas peças; o envio de verdade segue nos testes PHP de cada UC.

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent } from '@testing-library/react';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { primeiroErro, useConfirmar } from '../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/ConfirmarAcao';
import { ErroDaAcao } from '../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/ErroDaAcao';

afterEach(cleanup);

function Harness({ aoConfirmar }: { aoConfirmar: () => void }) {
  const [pedir, dialogo] = useConfirmar();
  return (
    <div>
      <button type="button" onClick={() => pedir({
        titulo: 'Suspender a mensalidade de 2 associadas?',
        descricao: 'A Cobrança Recorrente para de gerar as próximas mensalidades.',
        rotulo: 'Suspender mensalidade',
        destrutiva: true,
        aoConfirmar,
      })}>Suspender</button>
      {dialogo}
    </div>
  );
}

describe('UC-ASSOCM-09 · confirmação e erro de ação na Associação', () => {
  it('UC-ASSOCM-09 · suspender abre o diálogo do DS com o que acontece; Voltar não envia nada', () => {
    const enviar = vi.fn();
    render(<Harness aoConfirmar={enviar} />);
    expect(screen.queryByRole('alertdialog')).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Suspender' }));
    const dialogo = screen.getByRole('alertdialog', { name: 'Suspender a mensalidade de 2 associadas?' });
    expect(dialogo.textContent).toContain('A Cobrança Recorrente para de gerar');
    fireEvent.click(screen.getByRole('button', { name: 'Voltar' }));
    expect(enviar).not.toHaveBeenCalled();
    expect(screen.queryByRole('alertdialog')).toBeNull();
  });

  it('UC-ASSOCM-09 · confirmar envia uma vez só e fecha o diálogo', () => {
    const enviar = vi.fn();
    render(<Harness aoConfirmar={enviar} />);
    fireEvent.click(screen.getByRole('button', { name: 'Suspender' }));
    fireEvent.click(screen.getByRole('button', { name: 'Suspender mensalidade' }));
    expect(enviar).toHaveBeenCalledTimes(1);
    expect(screen.queryByRole('alertdialog')).toBeNull();
  });

  it('UC-ASSOCM-09 · erro recusado pelo servidor aparece como alerta com a mensagem dele', () => {
    const fechar = vi.fn();
    const msg = primeiroErro({ mensalidade: 'Nenhuma conta ativa para dar baixa.' });
    render(<ErroDaAcao mensagem={msg} onFechar={fechar} />);
    const alerta = screen.getByRole('alert');
    expect(alerta.textContent).toContain('Não deu certo');
    expect(alerta.textContent).toContain('Nenhuma conta ativa para dar baixa.');
    fireEvent.click(screen.getByRole('button', { name: 'Fechar aviso' }));
    expect(fechar).toHaveBeenCalledTimes(1);
  });

  it('UC-ASSOCM-09 · sem mensagem não desenha nada; erro sem texto tem frase de saída', () => {
    const { container } = render(<ErroDaAcao mensagem={null} />);
    expect(container.innerHTML).toBe('');
    expect(primeiroErro({ associadas: ['Selecione ao menos uma associada.'] })).toBe('Selecione ao menos uma associada.');
    expect(primeiroErro({})).toBe('Não deu certo. Confira os dados e tente de novo.');
  });

  it('UC-ASSOCM-09 · nenhuma tela da Associação volta a usar window.confirm', () => {
    const base = resolve(__dirname, '../../Modules/Associacoes/Resources/js/Pages/Associacoes');
    for (const tela of ['Mensalidades.tsx', 'Paciente.tsx', 'Assembleias.tsx', 'Entidade.tsx', 'Public/MinhaAposentadoria.tsx']) {
      const fonte = readFileSync(resolve(base, tela), 'utf8');
      expect(fonte, tela).not.toMatch(/window\.confirm\(/);
      expect(fonte, tela).toMatch(/useConfirmar\(\)/);
    }
  });
});
