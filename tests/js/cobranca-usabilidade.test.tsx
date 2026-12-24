// Financeiro/Cobranca — usabilidade: nada de tela de mentira nem jargão (UC-COB-16, 17, 18, 23).
//
// Auditoria de usabilidade de 2026-12-11: a gaveta Remessa/Retorno listava arquivos inventados e
// tinha botões que não faziam nada; o KPI "Próx. janela remessa · hoje 18:30" era fixo para toda
// empresa; o QR do Pix era um desenho; o Revisar da "Nova cobrança" falava de função interna; o
// "Cartão" era oferecido e o servidor sempre recusava; "Copiar identificador" copiava o nosso
// número, que não serve para pagar; e o erro do banco aparecia cru, sem próximo passo.
//
// Mede os componentes REAIS. Os mocks cobrem só a casca (Inertia, toast, Radix Select).
//
// Comando local: npx vitest run tests/js/cobranca-usabilidade.test.tsx
// @see resources/js/Pages/Financeiro/Cobranca/Index.casos.md (UC-COB-16, UC-COB-17, UC-COB-18, UC-COB-23)

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent } from '@testing-library/react';
import { router } from '@inertiajs/react';

vi.mock('@inertiajs/react', () => ({ router: { post: vi.fn(), visit: vi.fn() } }));
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));
vi.mock('@/Components/ui/select', () => ({
  Select: ({ children }: any) => <div>{children}</div>,
  SelectContent: ({ children }: any) => <div>{children}</div>,
  SelectItem: ({ children }: any) => <div>{children}</div>,
  SelectTrigger: ({ children }: any) => <div>{children}</div>,
  SelectValue: () => null,
}));

import SheetRemessaRetorno from '@/Pages/Financeiro/Cobranca/_components/SheetRemessaRetorno';
import SheetNovaCobranca from '@/Pages/Financeiro/Cobranca/_components/SheetNovaCobranca';
import { contaUnicaDoInter, textoAoConfirmar } from '@/Pages/Financeiro/Cobranca/_lib/cobranca-textos';
import HojeNoInter from '@/Pages/Financeiro/Cobranca/_components/HojeNoInter';
import type { ArquivosInter } from '@/Pages/Financeiro/Cobranca/_lib/arquivos-inter-hoje';
import DrawerCobranca from '@/Pages/Financeiro/Cobranca/_components/DrawerCobranca';
import { acaoCopiar, type Cobranca } from '@/Pages/Financeiro/Cobranca/_lib/cobranca-shared';

afterEach(cleanup);

const BASE: Cobranca = {
  id: 42, tipo: 'boleto', status: 'emitida', gateway: 'inter', account_id: null,
  contato: 'Pagador teste', contato_doc: null, valor: 150, vencimento: '2026-12-20',
  emitida_em: '2026-12-01T10:00:00-03:00', paga_em: null, cancelada_em: null,
  origem_type: null, origem_id: null, origem_label: null, nosso_numero: '0001234',
  linha_digitavel: '00190000090123456789012345678901234567890123', codigo_barras: null,
  pix_emv: null, pix_qr_code_path: null, mandato_ciclo: null, mandato_inicio: null,
  mandato_proximo: null, card_brand: null, card_last4: null, card_3ds: null,
  erro_msg: null, cancelamento_motivo: null,
} as Cobranca;

const PIX = '00020126580014br.gov.bcb.pix0136123e4567-e12b-12d1-a456-4266554400005204000053039865802BR5913Loja Teste6008BRASILIA62070503***6304ABCD';

const drawer = (cob: Partial<Cobranca>) =>
  render(<DrawerCobranca cob={{ ...BASE, ...cob } as Cobranca} accounts={[]} today="2026-12-11" onClose={() => {}} />);

describe('UC-COB-16 · Remessa/Retorno leva às páginas reais', () => {
  it('UC-COB-16 · sem arquivos inventados: não lista nome de arquivo nem botão de "remessa do dia"', () => {
    render(<SheetRemessaRetorno gateways={[]} onClose={() => {}} />);
    expect(screen.queryByText(/REM_C6|RET_C6/)).toBeNull();
    expect(screen.queryByRole('button', { name: /Gerar remessa/ })).toBeNull();
    expect(screen.queryByRole('button', { name: /Importar arquivo retorno/ })).toBeNull();
    expect(screen.getByText(/Nenhuma conta por arquivo está configurada/)).toBeTruthy();
    expect(screen.getByRole('link', { name: /Abrir Gateways/ }).getAttribute('href')).toBe('/settings/payment-gateways');
  });

  it('UC-COB-16 · cada conta por arquivo (CNAB) leva à página de retorno dela; banco por API não entra', () => {
    render(<SheetRemessaRetorno
      gateways={[
        { id: 5, key: 'bb_cnab', nome: 'BB cobrança', ativo: true },
        { id: 6, key: 'inter', nome: 'Inter PJ', ativo: true },
      ]}
      onClose={() => {}}
    />);
    const links = screen.getAllByRole('link', { name: /Enviar retorno/ });
    expect(links).toHaveLength(1);
    expect(links[0].getAttribute('href')).toBe('/settings/payment-gateways/5/cnab-retorno');
    expect(screen.queryByText(/Nenhuma conta por arquivo/)).toBeNull();
  });
});

describe('UC-COB-17 · Nova cobrança só oferece o que o servidor emite, em linguagem simples', () => {
  it('UC-COB-17 · Cartão aparece desligado, com o motivo', () => {
    render(<SheetNovaCobranca accounts={[{ id: 7, name: 'Conta teste', driver: 'inter' }] as any} onClose={() => {}} />);
    const cartao = screen.getByText('Cartão').closest('button') as HTMLButtonElement;
    expect(cartao.disabled).toBe(true);
    expect(screen.getByText(/Ainda não dá para cobrar cartão por esta tela/)).toBeTruthy();
    fireEvent.click(cartao);
    expect((screen.getByRole('button', { name: /Avançar/ }) as HTMLButtonElement).disabled).toBe(true);
  });

  it('UC-COB-17 · o Revisar diz o que acontece, sem nome de função nem jargão', () => {
    for (const tipo of ['boleto', 'pix_cob', 'pix_recv'] as const) {
      const t = textoAoConfirmar(tipo);
      expect(t).toMatch(/^Ao confirmar/);
      expect(t).not.toMatch(/PaymentGateway|Idempotency|Onda|::|\(\)/);
    }
    expect(textoAoConfirmar('boleto')).toMatch(/boleto é emitido no banco da conta destino/);
    expect(textoAoConfirmar('pix_recv')).toMatch(/autorizar no app do banco/);
  });
});

describe('UC-COB-18 · o detalhe dá ao cliente o que serve para pagar', () => {
  it('UC-COB-18 · Pix com código mostra QR gerado do próprio copia e cola', () => {
    drawer({ tipo: 'pix_cob', pix_emv: PIX, linha_digitavel: null });
    const qr = document.querySelector('[data-contract="cob-pix-qr"] svg');
    expect(qr).not.toBeNull();
    // QR de verdade tem dezenas de módulos desenhados (o desenho antigo era uma grade de <div>).
    expect(qr!.querySelectorAll('path').length).toBeGreaterThan(0);
    expect(screen.getAllByRole('button', { name: /Copiar Pix copia e cola/ }).length).toBeGreaterThan(0);
  });

  it('UC-COB-18 · Pix sem código não desenha QR', () => {
    drawer({ tipo: 'pix_cob', pix_emv: null, linha_digitavel: null });
    expect(document.querySelector('[data-contract="cob-pix-qr"]')).toBeNull();
    expect(screen.getByText(/ainda não devolveu o código/)).toBeTruthy();
  });

  it('UC-COB-18 · erro do banco vem com o próximo passo e o link para conferir a conta', () => {
    drawer({ status: 'erro', erro_msg: 'convenio invalido' });
    expect(screen.getByText(/O banco não aceitou esta cobrança/)).toBeTruthy();
    expect(screen.getByText(/Confira os dados da conta destino/)).toBeTruthy();
    expect(screen.getByRole('link', { name: /Conferir a conta em Gateways/ }).getAttribute('href')).toBe('/settings/payment-gateways');
    expect(screen.getByText('convenio invalido')).toBeTruthy();
  });

  it('UC-COB-18 · copiar na lista: linha digitável no boleto, Pix copia e cola no Pix, nada sem código', () => {
    expect(acaoCopiar(BASE)).toEqual({ rotulo: 'Copiar linha digitável', aviso: 'Linha digitável copiada', valor: BASE.linha_digitavel });
    expect(acaoCopiar({ tipo: 'pix_cob', linha_digitavel: null, pix_emv: PIX })?.rotulo).toBe('Copiar Pix copia e cola');
    // Só o nosso número não basta: ele não serve para pagar.
    expect(acaoCopiar({ tipo: 'boleto', linha_digitavel: null, pix_emv: null })).toBeNull();
    expect(acaoCopiar({ tipo: 'pix_recv', linha_digitavel: null, pix_emv: PIX })).toBeNull();
  });
});

describe('UC-COB-23 · o passo de hoje na troca de arquivos com o Inter', () => {
  const conta = (extra: Partial<ArquivosInter> = {}): ArquivosInter => ({
    conta_id: 3, passo: 'enviar', enviar: { boletos: 42, baixas: 0, vencidos: 0, total_centavos: 1264000 },
    confirmar: { boletos: 0, total_centavos: 0 }, pagamentos: { boletos: 0, total_centavos: 0 }, recusados: { total: 0 }, falta_retorno: false, ...extra,
  });
  const texto = () => (document.body.textContent ?? '').replace(/\u00a0/g, ' ');

  it('UC-COB-23 · diz o passo, quantos boletos e quanto, e o botão abre a tela guiada da conta', () => {
    render(<HojeNoInter contas={[conta()]} />);
    expect(texto()).toContain('Hoje no Inter: enviar os boletos ao banco');
    expect(texto()).toContain('passo 1 de 3');
    expect(texto()).toMatch(/42 boletos, \S+ 12\.640,00/);
    fireEvent.click(screen.getByRole('button', { name: 'Enviar ao banco' }));
    expect(vi.mocked(router.visit)).toHaveBeenCalledWith('/settings/payment-gateways/3/cnab-retorno');
  });

  it('UC-COB-23 · o retorno que falta vem antes do envio; em dia, a faixa some', () => {
    const { rerender } = render(<HojeNoInter contas={[conta({ falta_retorno: true, pagamentos: { boletos: 37, total_centavos: 1115000 } })]} />);
    expect(texto()).toContain('falta o retorno do dia');
    expect(texto()).not.toContain('enviar os boletos');
    rerender(<HojeNoInter contas={[conta({ passo: 'em_dia' }), conta({ conta_id: 4, passo: 'vazio' })]} />);
    expect(texto()).toBe('');
  });

  it('UC-COB-23 · com o Inter como única conta por arquivo em uso, o atalho é direto; com outra, a gaveta escolhe', () => {
    const inter = { id: 3, key: 'inter_cnab', nome: 'Inter por arquivo', ativo: true };
    const bb = { id: 5, key: 'bb_cnab', nome: 'BB cobrança', ativo: true };
    expect(contaUnicaDoInter([inter, { id: 6, key: 'inter', nome: 'Inter PJ', ativo: true }])).toBe(3);
    expect(contaUnicaDoInter([inter, { ...bb, ativo: false }])).toBe(3);
    expect(contaUnicaDoInter([inter, bb])).toBeNull();
    expect(contaUnicaDoInter([bb])).toBeNull();
    render(<SheetRemessaRetorno gateways={[inter, bb]} onClose={() => {}} />);
    expect(screen.getByRole('link', { name: /Arquivos do Inter/ }).getAttribute('href')).toBe('/settings/payment-gateways/3/cnab-retorno');
  });
});
