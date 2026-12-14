/**
 * Onda E — telas do Fiscal prontas para a gráfica: o que muda no cliente.
 *
 * @covers-us UC-FNFE-86 UC-FNFE-87 UC-FCFG-21 UC-NFSD-07
 *
 * - UC-FNFE-86: `/fiscal/nfe?nota={id}` (destino do cartão "nota rejeitada" do gerente) chega com a
 *   linha da nota em `notaFoco`; a gaveta abre nela sem clique, mesmo que a nota não esteja na lista.
 * - UC-FNFE-87: inutilizar não tem volta — o 1º clique só mostra o resumo (quantos números, série,
 *   modelo); o envio exige marcar "Entendi que não tem volta" e um 2º clique.
 * - UC-FCFG-21: o certificado que vence hoje não é "EXPIRADO", nem o que o servidor não leu.
 * - UC-NFSD-07: NFS-e parada em processamento mostra a mensagem gravada (DPS duplicada, tempo esgotado).
 *
 * Render real das telas (não de cópias da regra) — LC-11.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a>,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
  router: { visit: vi.fn(), get: vi.fn(), post: (...a: unknown[]) => post(...a), reload: vi.fn() },
  usePage: () => ({ props: {}, url: '/fiscal/nfe' }),
  useForm: () => ({ data: { motivo: '' }, setData: vi.fn(), post: vi.fn(), processing: false, errors: {}, reset: vi.fn() }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));

import Nfe from '@/Pages/Fiscal/Nfe';
import InutilizacaoModal from '@/Pages/Fiscal/_components/InutilizacaoModal';
import NfseShow from '@/Pages/Nfse/Show';
import { situacaoValidade } from '@/Pages/Fiscal/_lib/validade-certificado';

afterEach(() => {
  cleanup();
  post.mockReset();
});

const nota = (over: Record<string, unknown>) => ({
  id: 1, num: 8425, serie: 1, modelo: 55, key: '3526' + '0'.repeat(40),
  status: 'autorizada', cstat: 100, motivo: null, value: 10,
  emittedAtIso: '2026-12-10T10:00:00-03:00', when: '10/12 10:00',
  transactionId: null, dest: 'Cliente ficticio', cnpj: null,
  cpf: null, uf: 'SC', items: 1, cancelavel: true,
  ...over,
});

const cenaNfe = {
  filters: { search: '', status: 'rejeitadas' as const, tab: 'todos' as const },
  counts: { total: 1, nfe: 1, nfce: 0, autorizadas: 1, rejeitadas: 1, processando: 0, canceladas: 0, cancelaveis: 1 },
  sefazCodes: {},
  rows: { data: [nota({ id: 1 })], meta: { current_page: 1, last_page: 1, total: 1, per_page: 50 } },
};

describe('UC-FNFE-86 · ?nota= abre a gaveta da nota pedida', () => {
  it('UC-FNFE-86 · com notaFoco a gaveta já abre naquela nota, mesmo fora da lista', () => {
    const rejeitada = nota({ id: 77, num: 9911, status: 'erro_envio', cstat: 0, cancelavel: false });
    render(<Nfe {...cenaNfe} notaFoco={rejeitada} />);
    // a nota 9911 não está nas linhas da lista; só a gaveta pode mostrá-la
    expect(document.querySelector('.fx-table tbody')?.textContent ?? '').not.toContain('9911');
    expect(document.body.textContent).toContain('9911');
  });

  it('UC-FNFE-86 · controle: sem notaFoco nenhuma gaveta abre sozinha', () => {
    render(<Nfe {...cenaNfe} />);
    expect(document.body.textContent).not.toContain('9911');
  });
});

describe('UC-FNFE-87 · inutilizar pede resumo e confirmação', () => {
  const preencher = () => {
    const inputs = document.querySelectorAll<HTMLInputElement>('input[type="number"]');
    fireEvent.change(inputs[0], { target: { value: '120' } });
    fireEvent.change(inputs[1], { target: { value: '125' } });
    fireEvent.change(document.querySelector('textarea')!, { target: { value: 'Números pulados por falha de envio à SEFAZ' } });
  };
  const botao = (texto: string) =>
    Array.from(document.querySelectorAll('button')).find((b) => b.textContent?.trim() === texto);

  it('UC-FNFE-87 · o 1º clique mostra quantos números vão e não envia nada', () => {
    render(<InutilizacaoModal open onClose={() => {}} />);
    preencher();
    fireEvent.click(botao('Revisar e inutilizar')!);
    const resumo = document.querySelector('[data-contract="inutilizar-resumo"]');
    expect(resumo?.textContent).toContain('6 números, do 120 ao 125');
    expect(resumo?.textContent).toContain('série 1');
    expect(post).not.toHaveBeenCalled();
  });

  it('UC-FNFE-87 · sem marcar "Entendi" o envio fica travado; marcando, vai uma vez', () => {
    render(<InutilizacaoModal open onClose={() => {}} />);
    preencher();
    fireEvent.click(botao('Revisar e inutilizar')!);
    const enviar = botao('Inutilizar 6 números')!;
    expect(enviar.hasAttribute('disabled')).toBe(true);
    fireEvent.click(enviar);
    expect(post).not.toHaveBeenCalled();

    fireEvent.click(screen.getByLabelText('Entendi que não tem volta'));
    fireEvent.click(botao('Inutilizar 6 números')!);
    expect(post).toHaveBeenCalledTimes(1);
    expect(post.mock.calls[0][0]).toBe('/fiscal/acoes/nfe/inutilizar');
    expect(post.mock.calls[0][1]).toMatchObject({ numero_de: 120, numero_ate: 125, serie: '1', modelo: '55' });
  });
});

describe('UC-FCFG-21 · validade do certificado em palavras', () => {
  it('UC-FCFG-21 · vence hoje não é expirado; validade não lida também não', () => {
    expect(situacaoValidade(0)).toEqual({ restam: 'vence hoje', expirado: false, resumo: 'vence hoje' });
    expect(situacaoValidade(null).expirado).toBe(false);
    expect(situacaoValidade(null).restam).toBe('validade não lida');
    expect(situacaoValidade(-1).expirado).toBe(true);
    expect(situacaoValidade(-1).restam).toBe('EXPIRADO');
    expect(situacaoValidade(12).restam).toBe('12d');
  });
});

describe('UC-NFSD-07 · NFS-e parada em processamento mostra a mensagem gravada', () => {
  const nfse = (over: Record<string, unknown>) => ({
    id: 5, numero: null, status: 'processando', tomador_nome: 'Tomador ficticio', tomador_cnpj: null,
    tomador_cpf: null, tomador_email: null, valor_servicos: 10, valor_iss: null, competencia: '12/2026',
    lc116_codigo: '13.05', descricao: 'Serviço gráfico', pdf_url: null, erro_mensagem: null,
    created_at: '10/12/2026 10:00', cancelada_em: null, transaction_id: null,
    ...over,
  });

  it('UC-NFSD-07 · com mensagem gravada, a mensagem aparece em processamento', () => {
    render(<NfseShow nfse={nfse({ erro_mensagem: 'DPS já enviada anteriormente' })} />);
    expect(document.querySelector('[data-contract="nfse-processando-mensagem"]')?.textContent).toContain('DPS já enviada anteriormente');
  });

  it('UC-NFSD-07 · controle: sem mensagem, segue o "atualize em instantes"', () => {
    render(<NfseShow nfse={nfse({})} />);
    expect(document.querySelector('[data-contract="nfse-processando-mensagem"]')).toBeNull();
    expect(document.body.textContent).toContain('atualize a página em instantes');
  });
});
