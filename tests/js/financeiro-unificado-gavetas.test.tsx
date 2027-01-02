// UC-FUNI-11 · Financeiro/Unificado — as gavetas de título (criar, editar, baixar, ler boleto)
// são operáveis por teclado e leitor de tela.
//
// ── POR QUE ESTE ARQUIVO EXISTE ──────────────────────────────────────────────
// QA de tela 2026-12-10: as quatro gavetas tinham `<label htmlFor>` mas o erro do servidor
// era um `<p>` mudo (sem role=alert, sem aria-invalid/aria-describedby no controle), o
// cabeçalho usava uma classe escopada em `.fin-cowork` que não alcança o portal da gaveta,
// e a de boleto tinha rótulos soltos (sem `htmlFor`) e emoji no título. Este spec monta os
// componentes REAIS (nenhuma lógica reimplementada — §5 2026-06-05) e mede o contrato de
// acessibilidade que a correção prometeu.
//
// ── A MORDIDA ────────────────────────────────────────────────────────────────
// Cada caso tem a condição que o derruba escrita ao lado: tirar o `FinCampo` (voltar ao
// `<p>` solto) zera o `role="alert"` e o `aria-invalid`; tirar o `SheetDescription` deixa o
// diálogo sem `aria-describedby`; trocar o `<h2>` do título da baixa quebra o coletor de
// usabilidade (`Lib/usabilidade/tarefas.ts`).
//
// ── O QUE **NÃO** PROVA (resíduo declarado) ──────────────────────────────────
//   - Nada sobre VALOR. Nenhum assert lê ou compara dinheiro; o payload de cada gaveta é
//     o mesmo de antes e é defendido no Pest (`UnificadoStoreTest`, `UnificadoBaixaDialogGuardTest`,
//     `BaixaConservacaoValorContratoTest`). REGRA MESTRE (memory/proibicoes.md).
//   - Nada sobre leitor de tela real (NVDA) nem sobre o render a 1280 — jsdom não pinta.
//
// Comando local: npx vitest run tests/js/financeiro-unificado-gavetas.test.tsx

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent, within } from '@testing-library/react';
import { useState } from 'react';

// useForm mínimo: estado local + `errors`/`processing` controláveis pelo teste.
const formEstado: { errors: Record<string, string>; processing: boolean } = { errors: {}, processing: false };
vi.mock('@inertiajs/react', () => ({
  useForm: (inicial: Record<string, unknown>) => {
    // eslint-disable-next-line react-hooks/rules-of-hooks
    const [data, setDataState] = useState(inicial);
    return {
      data,
      setData: (k: string | Record<string, unknown>, v?: unknown) =>
        setDataState((d) => (typeof k === 'string' ? { ...d, [k]: v } : k)),
      errors: formEstado.errors,
      processing: formEstado.processing,
      post: vi.fn(),
      put: vi.fn(),
    };
  },
  router: { post: vi.fn() },
  Link: ({ href, children, ...rest }: any) => <a href={href} {...rest}>{children}</a>,
}));

import { TituloCreateSheet } from '@/Pages/Financeiro/Unificado/_components/TituloCreateSheet';
import { TituloEditSheet } from '@/Pages/Financeiro/Unificado/_components/TituloEditSheet';
import { FinBaixaSheet } from '@/Pages/Financeiro/Unificado/_components/FinBaixaSheet';
import { FinOcrBoletoSheet } from '@/Pages/Financeiro/Unificado/_components/FinOcrBoletoSheet';

afterEach(() => {
  cleanup();
  formEstado.errors = {};
  formEstado.processing = false;
});

const lancamento = {
  id: 42, kind: 'receivable' as const, descricao: 'x', contraparte: 'Cliente Teste', categoria: '—',
  categoria_id: null, plano_conta_id: null, plano_conta_codigo: null, plano_conta_nome: null,
  vencimento: '2026-12-20', valor: 100, observacao: null, valor_mutavel: true, status: 'aberto',
  forma_pagamento: null, forma_pagamento_realizada: false, conta_bancaria_id: null,
};

/** O diálogo tem nome e descrição que apontam para elementos que existem. */
function nomeEDescricao(): { nome: string; descricao: string } {
  const dialogo = screen.getByRole('dialog');
  const nomeId = dialogo.getAttribute('aria-labelledby');
  const descId = dialogo.getAttribute('aria-describedby');
  return {
    nome: (nomeId && document.getElementById(nomeId)?.textContent) || '',
    descricao: (descId && document.getElementById(descId)?.textContent) || '',
  };
}

describe('UC-FUNI-11 · gavetas de título acessíveis', () => {
  it('UC-FUNI-11: criar — título, descrição e rótulos ligados aos campos', () => {
    render(<TituloCreateSheet open onClose={() => {}} tipo="receber" categorias={[]} planos={[]} />);
    const { nome, descricao } = nomeEDescricao();
    expect(nome).toContain('Nova conta a receber');
    expect(descricao).toMatch(/valor e vencimento/);
    // getByLabelText falha se o <label for> não achar o controle.
    expect(screen.getByLabelText(/Valor \(R\$\)/)).toBeTruthy();
    expect(screen.getByLabelText(/Vencimento/)).toBeTruthy();
    expect(screen.getByLabelText('Observações').tagName).toBe('TEXTAREA');
    // Um único botão primário de envio, com verbo claro.
    expect(screen.getByRole('button', { name: 'Criar conta a receber' }).getAttribute('type')).toBe('submit');
  });

  it('UC-FUNI-11: criar — erro do servidor é anunciado e marca o campo (mordida: <p> solto)', () => {
    formEstado.errors = { valor_total: 'Valor deve ser positivo.' };
    render(<TituloCreateSheet open onClose={() => {}} tipo="pagar" categorias={[]} planos={[]} />);
    const campo = screen.getByLabelText(/Valor \(R\$\)/);
    expect(campo.getAttribute('aria-invalid')).toBe('true');
    const erroId = (campo.getAttribute('aria-describedby') ?? '').split(' ').find((id) => id.endsWith('-erro'));
    expect(erroId).toBeTruthy();
    const erro = document.getElementById(erroId!);
    expect(erro?.getAttribute('role')).toBe('alert');
    expect(erro?.textContent).toContain('Valor deve ser positivo.');
  });

  it('UC-FUNI-11: criar — erro sem campo na gaveta aparece num aviso, não some', () => {
    formEstado.errors = { tipo: 'Tipo inválido (deve ser "receber" ou "pagar").' };
    render(<TituloCreateSheet open onClose={() => {}} tipo="pagar" categorias={[]} planos={[]} />);
    const alertas = screen.getAllByRole('alert').map((a) => a.textContent);
    expect(alertas.some((t) => t?.includes('Tipo inválido'))).toBe(true);
  });

  it('UC-FUNI-11: criar — enquanto salva, o envio fica desligado e diz "Salvando…"', () => {
    formEstado.processing = true;
    render(<TituloCreateSheet open onClose={() => {}} tipo="receber" categorias={[]} planos={[]} />);
    const enviar = screen.getByRole('button', { name: /Salvando/ });
    expect((enviar as HTMLButtonElement).disabled).toBe(true);
    expect(screen.getByRole('button', { name: 'Cancelar' }).hasAttribute('disabled')).toBe(true);
  });

  it('UC-FUNI-11: Esc fecha a gaveta (Radix) e chama onClose', () => {
    const onClose = vi.fn();
    render(<TituloCreateSheet open onClose={onClose} tipo="receber" categorias={[]} planos={[]} />);
    fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });
    expect(onClose).toHaveBeenCalled();
  });

  it('UC-FUNI-11: editar — mesma ordem da criação e valor travado explicado', () => {
    render(
      <TituloEditSheet
        open onClose={() => {}} categorias={[]} planos={[]} contas={[]}
        lancamento={{ ...lancamento, valor_mutavel: false, status: 'quitado' }}
      />,
    );
    expect(nomeEDescricao().descricao).toMatch(/valor fica travado/);
    const valor = screen.getByLabelText(/Valor/) as HTMLInputElement;
    expect(valor.disabled).toBe(true);
    const dicaId = (valor.getAttribute('aria-describedby') ?? '').split(' ').find((id) => id.endsWith('-dica'));
    expect(document.getElementById(dicaId!)?.textContent).toMatch(/cancele e crie outro/);
    // Valor e vencimento vêm logo depois da descrição, como na gaveta de criar.
    const ordem = Array.from(document.querySelectorAll('[data-campo]')).map((n) => n.getAttribute('data-campo'));
    expect(ordem.slice(0, 3)).toEqual(['ed-desc', 'ed-valor', 'ed-venc']);
    expect(screen.getByRole('button', { name: 'Salvar alterações' })).toBeTruthy();
  });

  it('UC-FUNI-11: baixar — o <h2> segue "Receber lançamento" (contrato do coletor de usabilidade)', () => {
    render(
      <FinBaixaSheet
        open onClose={() => {}} planos={[]} contas={[{ id: 1, nome: 'Caixa' }]}
        lancamento={{ id: 42, kind: 'receivable', contraparte: 'Cliente Teste', valor: 100, valor_aberto: 100, plano_conta_id: null }}
      />,
    );
    const dialogo = document.querySelector('[data-contract="dialogo-de-baixa"]')!;
    expect(dialogo.querySelector('h2')?.textContent?.trim().startsWith('Receber')).toBe(true);
    expect(screen.getByLabelText(/Valor recebido/)).toBeTruthy();
    expect(screen.getByLabelText(/Data do recebimento/)).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Confirmar recebimento' })).toBeTruthy();
  });

  it('UC-FUNI-24: o campo conta centavos, e quem digita 45 ou passa do aberto é avisado antes de confirmar', () => {
    render(
      <FinBaixaSheet
        open onClose={() => {}} planos={[]} contas={[{ id: 1, nome: 'Caixa' }]}
        lancamento={{ id: 42, kind: 'receivable', contraparte: 'Cliente Teste', valor: 45, valor_aberto: 45, plano_conta_id: null }}
      />,
    );
    const campo = screen.getByLabelText(/Valor recebido/);
    const dialogo = () => (document.querySelector('[data-contract="dialogo-de-baixa"]')!.textContent ?? '').replace(/\s/g, ' ');
    expect(dialogo()).not.toContain('centavos');

    fireEvent.change(campo, { target: { value: '45' } });
    expect(dialogo()).toContain('Aqui os dois últimos números são os centavos. Para R$ 45,00, digite 4500.');
    fireEvent.change(campo, { target: { value: '45000' } });
    expect(dialogo()).toContain('Passa do que está em aberto. Só R$ 45,00 serão lançados.');
    // Receber uma parte de verdade não ganha aviso nenhum além do de baixa parcial.
    fireEvent.change(campo, { target: { value: '2000' } });
    expect(dialogo()).toContain('Baixa parcial');
    expect(dialogo()).not.toMatch(/centavos|Passa do que/);
  });

  it('UC-FUNI-24: com multa e juros da loja o servidor recusa o que passa, e o aviso diz isso também na conta em dia', () => {
    const hoje = new Date().toLocaleDateString('en-CA');
    render(
      <FinBaixaSheet
        open onClose={() => {}} planos={[]} contas={[{ id: 1, nome: 'Caixa' }]} acrescimo={{ multa_pct: 2, juros_mes_pct: 8, pode_dispensar: false }}
        lancamento={{ id: 42, kind: 'receivable', contraparte: 'Cliente Teste', valor: 100, valor_aberto: 100, plano_conta_id: null, vencimento: hoje }}
      />,
    );
    fireEvent.change(screen.getByLabelText(/Valor recebido/), { target: { value: '11000' } });
    const dito = (document.querySelector('[data-contract="dialogo-de-baixa"]')!.textContent ?? '').replace(/\s/g, ' ');
    expect(dito).toContain('Passa do que falta receber. Acima de R$ 100,00 o sistema não grava.');
    expect(dito).not.toContain('serão lançados');
  });

  it('UC-FUNI-11: baixar sem conta — envio desligado e o caminho para cadastrar é um link', () => {
    render(
      <FinBaixaSheet
        open onClose={() => {}} planos={[]} contas={[]}
        lancamento={{ id: 42, kind: 'payable', contraparte: 'Fornecedor', valor: 100, valor_aberto: 100, plano_conta_id: null }}
      />,
    );
    expect((screen.getByRole('button', { name: 'Confirmar pagamento' }) as HTMLButtonElement).disabled).toBe(true);
    const aviso = screen.getAllByRole('alert').find((a) => a.textContent?.includes('Nenhuma conta bancária'))!;
    expect(within(aviso).getByRole('link', { name: 'Cadastrar conta bancária' }).getAttribute('href')).toBe('/financeiro/contas-bancarias');
  });

  it('UC-FUNI-11: ler boleto — título sem emoji, descrição ligada e campo de arquivo rotulado para foto ou PDF', () => {
    render(<FinOcrBoletoSheet open onClose={() => {}} />);
    const { nome, descricao } = nomeEDescricao();
    expect(nome.trim()).toBe('Ler boleto');
    expect(descricao).toMatch(/linha digitável/);
    const arquivo = screen.getByLabelText(/Foto ou PDF do boleto/) as HTMLInputElement;
    expect(arquivo.type).toBe('file');
    // O servidor lê o PDF com texto (UC-FUNI-37).
    expect(arquivo.accept).toMatch(/pdf/i);
  });

  it('UC-FUNI-11: nenhuma gaveta pinta cor crua inline (tokens do DS)', () => {
    render(<TituloCreateSheet open onClose={() => {}} tipo="pagar" categorias={[]} planos={[]} />);
    const comCorCrua = Array.from(document.querySelectorAll<HTMLElement>('[style]'))
      .filter((n) => /oklch\(|#[0-9a-f]{3,6}\b|rgb\(/i.test(n.getAttribute('style') ?? ''));
    expect(comCorCrua).toHaveLength(0);
  });
});
