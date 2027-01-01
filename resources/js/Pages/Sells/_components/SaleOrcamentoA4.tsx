// SaleOrcamentoA4 — Proposta comercial A4 imprimível.
// Refs: Cowork KB-9.75 bundle 2026-05-26 P2 gap #9 (orçamento A4 formal).
//        prototipo-ui/cowork/Wagner/vendas-flow.jsx:1228 VdOrcamentoPrint (canon visual)
//        prototipo-ui project/vendas.css:3016-3347 (.vd-orc-* + @page A4)
//        memory/requisitos/Sells/Sells-r4-cowork-kb975-2026-05-26-visual-comparison.md
//
// Diferente do recibo térmico (80mm) e da NF-e fiscal — é a proposta comercial enviada ao
// cliente ANTES da venda virar pedido. Layout A4 (210mm × 297mm).
// Número Q-XXXX deriva do invoice_no da venda.
//
// Na tela é a prévia; o que vai para o papel é a cópia da FolhaParaImprimir (UC-VSHOW-42).
// Só sai o que está gravado: empresa do cadastro dela, condições da observação da venda. Prazo, revisão, imposto,
// cancelamento e validade escritos aqui eram promessa que a empresa nunca fez (UC-VSHOW-43).

import { useEffect } from 'react';
import FolhaParaImprimir from './FolhaParaImprimir';
import { contaDoPapel, type EmpresaNoPapel, type LinhaDoPapel } from './papel-da-venda';

interface Customer {
  id: number;
  name: string;
  mobile: string | null;
  email: string | null;
}

interface Headline {
  id: number;
  invoice_no: string;
  transaction_date: string;
  final_total: number;
  total_paid: number;
  customer: Customer | null;
  location: { id: number; name: string } | null;
}

interface Detail {
  linhas: LinhaDoPapel[];
  frete: number;
  notes: string | null;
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

function fmtDt(d: Date): string {
  return d.toLocaleDateString('pt-BR');
}

export default function SaleOrcamentoA4({ headline, detail, empresa, onClose }: Props) {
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
  const today = new Date();

  // V-XXXX → Q-XXXX; sem prefixo V- usa invoice_no direto
  const orcNum = headline.invoice_no.startsWith('V-')
    ? headline.invoice_no.replace(/^V-/, 'Q-')
    : `Q-${headline.invoice_no}`;

  const clientName = headline.customer?.name ?? 'Consumidor Final';
  const clientPhone = headline.customer?.mobile || '—';
  const clientEmail = headline.customer?.email || '—';

  // Brand initials (2 letras) do nome da empresa pra logo
  const brandInitials = empresa.nome.slice(0, 2).toLocaleUpperCase('pt-BR');

  const folha = (
    <div className="vd-orc-page">
      {/* HEADER */}
      <header className="vd-orc-h">
        <div className="vd-orc-brand-block">
          <div className="vd-orc-logo">{brandInitials}</div>
          <div>
            <div className="vd-orc-brand">{empresa.nome}</div>
            <div className="vd-orc-brand-meta">
              {[
                [empresa.cnpj && `CNPJ ${empresa.cnpj}`, empresa.ie && `IE ${empresa.ie}`],
                [empresa.endereco],
                [empresa.telefone, empresa.email],
              ].map((partes) => partes.filter(Boolean).join(' · ')).filter(Boolean).map((linha) => (
                <div key={linha}>{linha}</div>
              ))}
            </div>
          </div>
        </div>
        <div className="vd-orc-num-block">
          <div className="vd-orc-num-label">ORÇAMENTO</div>
          <div className="vd-orc-num">{orcNum}</div>
          <dl className="vd-orc-num-meta">
            <dt>Data emissão</dt>
            <dd>{fmtDt(today)}</dd>
            {headline.location && (
              <>
                <dt>Loja</dt>
                <dd>{headline.location.name}</dd>
              </>
            )}
          </dl>
        </div>
      </header>

      {/* DESTINATÁRIO */}
      <section className="vd-orc-dest">
        <h3>PROPOSTA PARA</h3>
        <div className="vd-orc-dest-grid">
          <div>
            <span className="vd-orc-dest-lbl">Cliente</span>
            <b>{clientName}</b>
          </div>
          <div>
            <span className="vd-orc-dest-lbl">Telefone</span>
            <b>{clientPhone}</b>
          </div>
          <div>
            <span className="vd-orc-dest-lbl">E-mail</span>
            <b>{clientEmail}</b>
          </div>
          <div>
            <span className="vd-orc-dest-lbl">Venda ref.</span>
            <b>#{headline.invoice_no}</b>
          </div>
        </div>
      </section>

      {/* ITENS */}
      <section className="vd-orc-itens">
        <h3>ITENS DA PROPOSTA</h3>
        <table className="vd-orc-tbl">
          <thead>
            <tr>
              <th style={{ width: 32 }}>#</th>
              <th>Descrição</th>
              <th style={{ width: 60, textAlign: 'right' }}>Qtd</th>
              <th style={{ width: 90, textAlign: 'right' }}>Vl. unit.</th>
              <th style={{ width: 110, textAlign: 'right' }}>Total</th>
            </tr>
          </thead>
          <tbody>
            {detail.linhas.map((l, i) => (
              <tr key={l.id}>
                <td className="vd-orc-tbl-n">{String(i + 1).padStart(2, '0')}</td>
                <td>
                  <b>{l.nome}</b>
                  {l.medida && <small className="vd-orc-tbl-sku">{l.medida}</small>}
                  {l.codigo && <small className="vd-orc-tbl-sku">Código {l.codigo}</small>}
                </td>
                <td style={{ textAlign: 'right' }}>
                  {l.quantidade.toLocaleString('pt-BR')} {l.unidade ?? ''}
                </td>
                <td style={{ textAlign: 'right' }}>{fmtBRL(l.unitario)}</td>
                <td style={{ textAlign: 'right' }} className="vd-orc-tbl-tot">
                  {fmtBRL(l.total)}
                </td>
              </tr>
            ))}
          </tbody>
          <tfoot>
            {conta.map((c) => (
              <tr key={c.nome}>
                <td colSpan={4} className="vd-orc-tbl-foot-lbl">{c.nome}</td>
                <td style={{ textAlign: 'right' }}>{fmtBRL(c.valor)}</td>
              </tr>
            ))}
            <tr className="vd-orc-tbl-total-row">
              <td colSpan={4} className="vd-orc-tbl-foot-lbl">
                TOTAL
              </td>
              <td style={{ textAlign: 'right' }}>{fmtBRL(headline.final_total)}</td>
            </tr>
          </tfoot>
        </table>
      </section>

      {/* CONDIÇÕES — as que a empresa escreveu na observação da venda */}
      {detail.notes && (
        <section className="vd-orc-cond">
          <h3>CONDIÇÕES E OBSERVAÇÕES</h3>
          <p className="vd-orc-cond-txt">{detail.notes}</p>
        </section>
      )}

      {/* ASSINATURAS */}
      <section className="vd-orc-sign">
        <div className="vd-orc-sign-col">
          <div className="vd-orc-sign-line" />
          <div className="vd-orc-sign-lbl">
            <b>Aprovação do cliente</b>
            <small>{clientName}</small>
            <small>Data: ____ / ____ / ________</small>
          </div>
        </div>
        <div className="vd-orc-sign-col">
          <div className="vd-orc-sign-line" />
          <div className="vd-orc-sign-lbl">
            <b>{empresa.nome}</b>
            <small>Vendedor</small>
            <small>Data: {fmtDt(today)}</small>
          </div>
        </div>
      </section>

      {/* FOOTER */}
      <footer className="vd-orc-ft">
        <span>
          Orçamento {orcNum} · Emitido em {fmtDt(today)}
        </span>
        {empresa.site && <span>{empresa.site}</span>}
      </footer>
    </div>
  );

  return (
    <div className="vd-orc-bd" onClick={(e) => e.target === e.currentTarget && onClose()}>
      <div className="vd-orc-toolbar">
        <button type="button" className="os-btn ghost" onClick={onClose}>
          ← Fechar
        </button>
        <span className="vd-orc-tag">
          Orçamento {orcNum} · {clientName}
        </span>
        <button type="button" className="os-btn primary" onClick={() => window.print()}>
          ⎙ Imprimir / Salvar PDF
        </button>
      </div>

      {folha}
      <FolhaParaImprimir papel="a4">{folha}</FolhaParaImprimir>
    </div>
  );
}
