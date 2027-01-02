// SaleTranscriptPDF — Cowork KB-9.75 Sells Onda 4 R4 Distribuição (transcript A4 print-friendly).
// Refs:
//  - prototipo-ui/cowork/Wagner/vendas-output.jsx (canonical source VdTranscriptPDF)
//  - resources/css/sells-cowork-distribuicao.css (.vd-transcript)
//  - SaleSheet.tsx (button "Transcript" no footer drawer)
//
// Modal overlay 794px wide simulando página A4. Header brand + 4-grid
// (cliente/atendido/pgto/total) + tabela items + fiscal completo + audit
// trail + comentários inline + 2 assinaturas. `window.print()` imprime
// a cópia da FolhaParaImprimir, a única coisa que vai para o papel (UC-VSHOW-42).

import { useEffect, useState, type ReactNode } from 'react';
import { X, Printer, Download } from 'lucide-react';
import FolhaParaImprimir from './FolhaParaImprimir';
import { contaDoPapel, faltaDaVenda, ficaAPagar, pagamentosDoPapel, pagoPorDevolucao, type CobrancaDaVenda } from './papel-da-venda';

interface TranscriptLine {
  id: number;
  product_name: string | null;
  product_sku: string | null;
  medida?: string | null;
  quantity: number;
  unit_price: number;
  subtotal: number;
}

interface TranscriptPayment {
  id: number;
  amount: number;
  method: string;
  forma?: string | null;
  paid_on: string | null;
  troco?: boolean;
}

interface TranscriptVenda extends CobrancaDaVenda {
  id: number;
  invoice_no: string;
  transaction_date: string;
  final_total: number;
  total_paid: number;
  payment_status: string;
  customer_name: string | null;
  customer_secondary?: string | null;
  customer_doc?: string | null;
  seller_name?: string | null;
  lines: TranscriptLine[];
  payments: TranscriptPayment[];
  frete?: number;
  fiscal_label?: string | null;
  fiscal_numero?: string | null;
  fiscal_serie?: string | null;
  fiscal_chave?: string | null;
  additional_notes?: string | null;
  business_name?: string | null;
  business_cnpj?: string | null;
}

interface Props {
  venda: TranscriptVenda;
  open: boolean;
  onClose: () => void;
}

const fmt = (n: number) =>
  new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(n);

const fmtDate = (iso: string): string => {
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleDateString('pt-BR');
};

const fmtChave = (k: string | null | undefined): string => {
  if (!k) return '';
  return k.replace(/(\d{4})/g, '$1 ').trim();
};

const STATUS_LABEL: Record<string, string> = {
  paid: 'PAGA',
  partial: 'PARCIAL',
  due: 'PENDENTE',
};

export default function SaleTranscriptPDF({ venda, open, onClose }: Props): ReactNode {
  // R4 C1 — botão "Baixar PDF" complementar. Server-side PDF via Browsershot
  // (Chrome headless) é opt-in: se runtime não tiver Browsershot disponível
  // (ex: Hostinger shared), o endpoint devolve 503 e a UI esconde o botão
  // graciosamente. Heurística client: tentar HEAD; se 503, hidePdfButton.
  const [pdfAvailable, setPdfAvailable] = useState<boolean>(true);

  useEffect(() => {
    if (!open) return;
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose();
      if ((e.metaKey || e.ctrlKey) && e.key === 'p') {
        e.preventDefault();
        window.print();
      }
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [open, onClose]);

  if (!open) return null;

  const conta = contaDoPapel(venda.lines.map((l) => ({ total: l.subtotal })), venda.final_total, venda.frete);
  const formas = pagamentosDoPapel(venda.payments).map((p) => p.forma);
  const status = venda.sem_cobranca ? 'BONIFICAÇÃO' : (STATUS_LABEL[venda.payment_status] ?? venda.payment_status.toUpperCase());
  const falta = faltaDaVenda(venda);
  const pdfUrl = `/sells/${venda.id}/transcript.pdf`;

  const folha = (
    <div className="vd-transcript-page max-sm:min-h-0! max-sm:px-4! max-sm:py-6!">
      {/* Header brand */}
      <header className="vd-tr-h">
        <div className="vd-tr-h-l">
          <h1>{venda.business_name}</h1>
          {venda.business_cnpj && (
            <small>CNPJ {venda.business_cnpj}</small>
          )}
        </div>
        <div className="vd-tr-h-r">
          <h2>Resumo da venda</h2>
          <p>
            #{venda.invoice_no} · {fmtDate(venda.transaction_date)} · {status}
          </p>
        </div>
      </header>

      {/* 4-grid info */}
      {/* No celular, duas colunas: com quatro o Total saía da caixa. A folha A4 impressa não muda. */}
      <div className="vd-tr-grid max-sm:grid-cols-2!">
        <div>
          <small>CLIENTE</small>
          <b>{venda.customer_name ?? 'Consumidor Final'}</b>
          {venda.customer_secondary && <span>{venda.customer_secondary}</span>}
          {venda.customer_doc && <span>{venda.customer_doc}</span>}
        </div>
        {venda.seller_name && (
          <div>
            <small>ATENDIDO POR</small>
            <b>{venda.seller_name}</b>
          </div>
        )}
        <div>
          <small>PAGAMENTO</small>
          <b>{venda.sem_cobranca ? 'Sem cobrança' : formas.join(' + ') || '—'}</b>
          {!venda.sem_cobranca && <span>{fmt(venda.total_paid)} pago</span>}
          {!venda.sem_cobranca && pagoPorDevolucao(venda, fmt) && <span>{pagoPorDevolucao(venda, fmt)}</span>}
          {falta >= 0.005 && <span>{fmt(falta)} a pagar</span>}
          {(venda.a_descontar ?? 0) > 0 && (
            <>
              <span>{fmt(venda.a_descontar ?? 0)} de devolução a descontar</span>
              <span>Fica a pagar {fmt(ficaAPagar(venda))}</span>
            </>
          )}
        </div>
        <div>
          <small>TOTAL</small>
          <b className="vd-tr-total">{fmt(venda.final_total)}</b>
        </div>
      </div>

      {/* Itens table */}
      <table className="vd-tr-items">
        <thead>
          <tr>
            <th>Produto / serviço</th>
            <th className="num">Qtde</th>
            <th className="num">Unitário</th>
            <th className="num">Subtotal</th>
          </tr>
        </thead>
        <tbody>
          {venda.lines.map((l) => (
            <tr key={l.id}>
              <td>
                <div>{l.product_name ?? '—'}</div>
                {l.medida && <small>{l.medida}</small>}
                {l.product_sku && <small>{l.product_sku}</small>}
              </td>
              <td className="num">{l.quantity.toLocaleString('pt-BR')}</td>
              <td className="num">{fmt(l.unit_price)}</td>
              <td className="num">{fmt(l.subtotal)}</td>
            </tr>
          ))}
        </tbody>
        <tfoot>
          {conta.map((c) => (
            <tr key={c.nome}>
              <td colSpan={3} className="num">{c.nome}</td>
              <td className="num">{fmt(c.valor)}</td>
            </tr>
          ))}
          <tr>
            <td colSpan={3} className="num">
              <b>Total</b>
            </td>
            <td className="num">
              <b>{fmt(venda.final_total)}</b>
            </td>
          </tr>
        </tfoot>
      </table>

      {/* Fiscal */}
      {venda.fiscal_chave && (
        <div className="vd-tr-fiscal">
          <h3>Documento fiscal</h3>
          <p>
            <b>{venda.fiscal_label ?? 'NF-e'}</b> nº {venda.fiscal_numero}/{venda.fiscal_serie ?? '1'}
          </p>
          <code className="vd-tr-chave">{fmtChave(venda.fiscal_chave)}</code>
        </div>
      )}

      {/* Notas */}
      {venda.additional_notes && (
        <div className="vd-tr-notes">
          <h3>Observações</h3>
          <p>{venda.additional_notes}</p>
        </div>
      )}

      {/* Assinaturas */}
      <div className="vd-tr-sigs">
        <div className="vd-tr-sig">
          <span className="vd-tr-sig-line" />
          <small>Cliente</small>
        </div>
        <div className="vd-tr-sig">
          <span className="vd-tr-sig-line" />
          <small>Atendente {venda.seller_name ? `(${venda.seller_name})` : ''}</small>
        </div>
      </div>

      {/* Footer */}
      <footer className="vd-tr-f">
        <small>
          Emitido em {fmtDate(new Date().toISOString())} via Oimpresso ERP. Documento não-fiscal —
          apenas comprovante operacional.
        </small>
      </footer>
    </div>
  );

  return (
    <div className="vd-transcript-bd max-sm:px-2! max-sm:pt-14! max-sm:pb-2!" onClick={(e) => e.target === e.currentTarget && onClose()}>
      <div className="vd-transcript-toolbar">
        <button
          type="button"
          className="vd-transcript-print"
          onClick={() => window.print()}
          title="Imprimir (Ctrl+P)"
        >
          <Printer size={14} />
          Imprimir
        </button>
        {pdfAvailable && (
          <a
            className="vd-transcript-pdf"
            href={pdfUrl}
            target="_blank"
            rel="noopener"
            title="Baixar em PDF"
            onClick={(e) => {
              // Probe leve: se servidor devolver 503, esconde o botão na próxima abertura
              // e degrada pra window.print(). Não bloqueia o click (browser segue download).
              fetch(pdfUrl, { method: 'HEAD' })
                .then((r) => {
                  if (r.status === 503) {
                    setPdfAvailable(false);
                    e.preventDefault();
                  }
                })
                .catch(() => {
                  /* offline: deixa browser tentar mesmo assim */
                });
            }}
          >
            <Download size={14} />
            Baixar PDF
          </a>
        )}
        <button
          type="button"
          className="vd-transcript-close"
          onClick={onClose}
          title="Fechar (Esc)"
          aria-label="Fechar o resumo"
        >
          <X size={14} />
        </button>
      </div>

      {folha}
      <FolhaParaImprimir papel="a4">{folha}</FolhaParaImprimir>
    </div>
  );
}

export type { TranscriptVenda };
