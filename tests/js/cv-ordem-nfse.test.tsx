/**
 * Da OS entregue à prévia da NFS-e (T26 da régua de usabilidade).
 *   UC-CVOSF-10 · a ficha entregue leva à emissão da venda dela, só com a parte de serviço;
 *   UC-NFSEM-08 · a emissão mostra a parte de serviço ou diz por que não pode, e trava o envio.
 * O que NÃO prova: a separação no servidor (Pest NfseEmitirParteServicoTest). Nada é emitido aqui.
 */
import { cleanup, render, screen } from '@testing-library/react';
import { useState, type ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href }: { children?: ReactNode; href?: string }) => <a href={href}>{children}</a>,
  router: { reload: vi.fn(), get: vi.fn(), visit: vi.fn() },
  usePage: () => ({ props: { shell: { menu: [] } }, url: '/nfse/emitir' }),
  useForm: (inicial: Record<string, unknown>) => {
    const [data, set] = useState(inicial);
    return { data, setData: (k: string, v: unknown) => set((d) => ({ ...d, [k]: v })), post: vi.fn(), processing: false, errors: {} };
  },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children?: ReactNode }) => <div>{children}</div> }));

import Ordem from '@/Pages/ComunicacaoVisual/Ordem';
import NfseEmitir from '@/Pages/Nfse/Emitir';

afterEach(cleanup);

const ficha = (etapa: string, venda: { id: number; numero: string } | null, pode: boolean) => (
  <Ordem
    os={{ id: 7, numero: 'OS-7', etapa, proximas: [], inicio: null, prazo: null, concluida_em: null, observacoes: null, cliente: 'Ótica' }}
    orcamento={null} venda={venda} itens={[]} arquivos={[]} instalacoes={[]} apontamentos={[]} meuApontamento={null} podeEmitirNfse={pode}
  />
);

describe('UC-CVOSF-10 · da ficha da OS à NFS-e', () => {
  const venda = { id: 40, numero: 'V-40' };
  it('entregue e com venda: o link leva a venda e pede só o serviço', () => {
    render(ficha('concluida', venda, true));
    expect(screen.getByRole('link', { name: 'Emitir NFS-e' }).getAttribute('href')).toBe('/nfse/emitir?transaction_id=40&separada=1');
  });

  it('CONTROLE: sem permissão, antes de entregar ou sem venda não há link; sem venda a tela explica', () => {
    render(ficha('concluida', venda, false));
    render(ficha('entrega', venda, true));
    expect(document.querySelector('[data-contract="nfse"]')).toBeNull();
    render(ficha('concluida', null, true));
    expect(screen.getByText('A NFS-e sai depois que a OS virar venda.')).toBeTruthy();
    expect(screen.queryByRole('link', { name: 'Emitir NFS-e' })).toBeNull();
  });
});

const CONFIG = { lc116_codigo_default: '1.05', aliquota_iss: 0.03, ambiente: 'homologacao', cert_valido: true, cert_expira: null };
const VENDA = { transaction_id: 40, invoice_no: 'V-40', transaction_date: '2026-12', contact_nome: 'Ótica', contact_cnpj: null, contact_cpf: null, contact_email: null, final_total: 1000 };
const valor = () => (document.getElementById('valor_servicos') as HTMLInputElement).value;
const emitir = () => screen.getByRole('button', { name: /Emitir NFSe/ }) as HTMLButtonElement;

describe('UC-NFSEM-08 · a prévia com a parte de serviço', () => {
  it('traz valor, descrição e código do serviço, não o total da venda', () => {
    render(<NfseEmitir config={CONFIG} venda={{ ...VENDA, servico: { total: 350, descricao: 'Serviços da venda: Instalação (1)', lc116: '24.01' } }} />);
    expect(valor()).toBe('350');
    expect((document.getElementById('descricao') as HTMLTextAreaElement).value).toContain('Instalação');
    expect((document.getElementById('lc116_codigo') as HTMLInputElement).value).toBe('24.01');
    expect(emitir().disabled).toBe(false);
  });

  it('recusa: aviso, valor em branco e envio travado', () => {
    render(<NfseEmitir config={CONFIG} venda={{ ...VENDA, servico: { recusa: 'A venda não tem parte serviço — emita só a NF-e.' } }} />);
    expect(screen.getByRole('alert').textContent).toContain('A venda não tem parte serviço');
    expect(valor()).toBe('');
    expect(emitir().disabled).toBe(true);
  });

  it('UC-NFSEM-17 · códigos diferentes: diz que esta é uma das notas e quantas faltam; o ISS é o do serviço', () => {
    const servico = { total: 600, descricao: 'Serviços da venda: Placa (1)', lc116: '24.01', aliquota_iss: null, restam: 1 };
    render(<NfseEmitir config={CONFIG} venda={{ ...VENDA, servico }} />);
    expect(screen.getByRole('status').textContent).toContain('Esta é do código 24.01; depois dela falta mais uma');
    expect((document.getElementById('aliquota_iss') as HTMLInputElement).value).toBe('');
  });

  it('CONTROLE: sem a parte de serviço vinda do servidor, segue o total da venda', () => {
    render(<NfseEmitir config={CONFIG} venda={VENDA} />);
    expect(valor()).toBe('1000');
    expect(emitir().disabled).toBe(false);
  });
});
