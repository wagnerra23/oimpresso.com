// SaleReciboPrint80mm — Recibo térmico 80mm imprimível.
// Refs: Cowork KB-9.75 bundle 2026-05-26 P2 gap #8 (recibo térmico).
//        prototipo-ui/cowork/Wagner/vendas-flow.jsx:899 VdReceiptThermal (canon visual)
//        prototipo-ui project/vendas.css:2666-2930 (.vd-receipt-* + .vd-rcp-* + @page 80mm)
//        memory/requisitos/Sells/Sells-r4-cowork-kb975-2026-05-26-visual-comparison.md
//
// Na tela é a prévia; o que vai para o papel é a cópia da FolhaParaImprimir (UC-VSHOW-42).
// Os dados da empresa são os do cadastro dela; o que não está cadastrado não sai (UC-VSHOW-43).

import { useEffect } from 'react';
import FolhaParaImprimir from './FolhaParaImprimir';
import { contaDoPapel, faltaDaVenda, ficaAPagar, pagamentosDoPapel, type CobrancaDaVenda, type EmpresaNoPapel, type LinhaDoPapel } from './papel-da-venda';

interface SalePayment {
  id: number;
  amount: number;
  method: string;
  forma?: string | null;
  paid_on: string | null;
  note: string | null;
  troco?: boolean;
}

interface Customer {
  id: number;
  name: string;
  mobile: string | null;
  email: string | null;
}

interface Headline extends CobrancaDaVenda {
  id: number;
  invoice_no: string;
  transaction_date: string;
  final_total: number;
  total_paid: number;
  payment_status: 'paid' | 'due' | 'partial' | string;
  customer: Customer | null;
  location: { id: number; name: string } | null;
}

interface Detail {
  linhas: LinhaDoPapel[];
  payments: SalePayment[];
  frete: number;
}

interface Props {
  headline: Headline;
  detail: Detail;
  empresa: EmpresaNoPapel;
  /** Callback acionado quando o usuário clica em Fechar ou pressiona Esc */
  onClose: () => void;
}

function fmtBRL(n: number): string {
  return (n || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

function fmtCompact(n: number): string {
  return (n || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function fmtDateBR(input: string): string {
  if (!input) return '—';
  const d = new Date(input);
  if (Number.isNaN(d.getTime())) return input;
  const dd = String(d.getDate()).padStart(2, '0');
  const mm = String(d.getMonth() + 1).padStart(2, '0');
  const yy = d.getFullYear();
  const hh = String(d.getHours()).padStart(2, '0');
  const mi = String(d.getMinutes()).padStart(2, '0');
  return `${dd}/${mm}/${yy} ${hh}:${mi}`;
}

export default function SaleReciboPrint80mm({ headline, detail, empresa, onClose }: Props) {
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        e.preventDefault();
        onClose();
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [onClose]);

  const conta = contaDoPapel(detail.linhas, headline.final_total, detail.frete);
  const pagamentos = pagamentosDoPapel(detail.payments);
  const falta = faltaDaVenda(headline);

  const folha = (
    <div className="vd-receipt-paper">
      {/* HEADER */}
      <div className="vd-rcp-h">
        <div className="vd-rcp-brand">{empresa.nome}</div>
        <div className="vd-rcp-meta">
          {[empresa.cnpj && `CNPJ ${empresa.cnpj}`, empresa.endereco, empresa.telefone].filter(Boolean).map((linha) => (
            <div key={linha as string}>{linha}</div>
          ))}
        </div>
      </div>

      <div className="vd-rcp-sep" />

      {/* INFO VENDA */}
      <div className="vd-rcp-info">
        <div className="vd-rcp-row">
          <span>VENDA</span>
          <b>#{headline.invoice_no}</b>
        </div>
        <div className="vd-rcp-row">
          <span>DATA</span>
          <b>{fmtDateBR(headline.transaction_date)}</b>
        </div>
        {headline.location && (
          <div className="vd-rcp-row">
            <span>LOJA</span>
            <b>{headline.location.name}</b>
          </div>
        )}
        {headline.customer && (
          <div className="vd-rcp-row">
            <span>CLIENTE</span>
            <b>{headline.customer.name}</b>
          </div>
        )}
      </div>

      <div className="vd-rcp-sep" />

      {/* ITENS */}
      <div className="vd-rcp-itens">
        <div className="vd-rcp-itens-h">
          <span>ITEM</span>
          <span>VL.UNIT</span>
          <span>TOTAL</span>
        </div>
        {detail.linhas.map((l) => (
          <div key={l.id} className="vd-rcp-item">
            <div className="vd-rcp-item-name">{l.nome}</div>
            {l.medida && <div>{l.medida}</div>}
            <div className="vd-rcp-item-row">
              <span className="vd-rcp-item-qty">
                {l.quantidade.toLocaleString('pt-BR')}× {fmtCompact(l.unitario)}
              </span>
              <span className="vd-rcp-item-tot">{fmtCompact(l.total)}</span>
            </div>
          </div>
        ))}
      </div>

      <div className="vd-rcp-sep" />

      {/* TOTAIS */}
      <div className="vd-rcp-totais">
        {conta.map((c) => (
          <div key={c.nome} className="vd-rcp-row">
            <span>{c.nome.toLocaleUpperCase('pt-BR')}</span>
            <b>{fmtBRL(c.valor)}</b>
          </div>
        ))}
        <div className="vd-rcp-row vd-rcp-row-total">
          <span>TOTAL</span>
          <b>{fmtBRL(headline.final_total)}</b>
        </div>
      </div>

      <div className="vd-rcp-sep" />

      {/* PAGAMENTO */}
      <div className="vd-rcp-pgto">
        {pagamentos.map((p) => (
          <div key={p.forma} className="vd-rcp-row">
            <span>{p.forma.toLocaleUpperCase('pt-BR')}</span>
            <b>{fmtBRL(p.valor)}</b>
          </div>
        ))}
        {headline.sem_cobranca ? (
          <div className="vd-rcp-row">
            <span>BONIFICAÇÃO</span>
            <b>SEM COBRANÇA</b>
          </div>
        ) : (
          <div className="vd-rcp-row">
            <span>PAGO</span>
            <b>{fmtBRL(headline.total_paid)}</b>
          </div>
        )}
        {!headline.sem_cobranca && (headline.por_devolucao ?? 0) > 0 && (
          <div className="vd-rcp-row">
            <span>SENDO DEVOLUÇÃO ABATIDA</span>
            <b>{fmtBRL(Math.min(headline.por_devolucao ?? 0, headline.total_paid))}</b>
          </div>
        )}
        {falta >= 0.005 && (
          <div className="vd-rcp-row">
            <span>FALTA PAGAR</span>
            <b>{fmtBRL(falta)}</b>
          </div>
        )}
        {(headline.a_descontar ?? 0) > 0 && (
          <>
            <div className="vd-rcp-row">
              <span>DEVOLUÇÃO A DESCONTAR</span>
              <b>{fmtBRL(headline.a_descontar ?? 0)}</b>
            </div>
            <div className="vd-rcp-row">
              <span>FICA A PAGAR</span>
              <b>{fmtBRL(ficaAPagar(headline))}</b>
            </div>
          </>
        )}
      </div>

      <div className="vd-rcp-sep" />

      {/* FOOTER */}
      <div className="vd-rcp-foot">
        <div className="vd-rcp-thanks">Obrigado pela preferência!</div>
        <small className="vd-rcp-disclaimer">
          Este documento NÃO é um documento fiscal.
        </small>
        <div className="vd-rcp-stamp">
          Impresso em{' '}
          {new Date().toLocaleDateString('pt-BR')}{' '}
          {new Date().toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}
        </div>
      </div>
    </div>
  );

  return (
    <div className="vd-receipt-bd" onClick={(e) => e.target === e.currentTarget && onClose()}>
      <div className="vd-receipt-toolbar">
        <button type="button" className="os-btn ghost" onClick={onClose}>
          ← Fechar
        </button>
        <span className="vd-receipt-tag">Recibo térmico · #{headline.invoice_no}</span>
        <button type="button" className="os-btn primary" onClick={() => window.print()}>
          ⎙ Imprimir
        </button>
      </div>

      {folha}
      <FolhaParaImprimir papel="bobina">{folha}</FolhaParaImprimir>
    </div>
  );
}
