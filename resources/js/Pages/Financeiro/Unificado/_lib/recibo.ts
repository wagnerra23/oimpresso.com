import { brl } from '../../Cobranca/_lib/cobranca-shared';

/** O que o recibo usa do lançamento. As datas vêm como AAAA-MM-DD; `liquidacao` é rótulo de tela ("09 fev") e não serve aqui. */
export interface TituloDoRecibo {
  id: number;
  numero: string | null;
  kind: string;
  status: string;
  valor: number | null;
  descricao: string | null;
  contraparte: string | null;
  categoria: string | null;
  canal?: string | null;
  vencimento: string | null;
  data_pagamento: string | null;
  nfe_numero?: string | null;
  /** Multa e juros recebidos ou pagos junto, fora do valor do título. */
  acrescimo_recebido?: number | null;
}

const MES = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

const porExtenso = (iso: string | null | undefined): string => {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso ?? '');
  return m ? `${Number(m[3])} de ${MES[Number(m[2]) - 1] ?? ''} de ${m[1]}` : '—';
};

const esc = (s: string | null | undefined): string =>
  String(s ?? '—').replace(/[<>&"]/g, (c) => ({ '<': '&lt;', '>': '&gt;', '&': '&amp;', '"': '&quot;' })[c] as string);

/** Recibo com o nome da empresa que recebeu, seja qual for o ramo. Documento sem valor fiscal. */
export function reciboHtml(t: TituloDoRecibo, empresa: string | null | undefined): string {
  const entra = t.kind === 'receivable';
  const pago = t.status === 'recebido' || t.status === 'pago';
  const ident = esc(t.numero || String(t.id));
  const titulo = pago ? 'Recibo' : entra ? 'Cobrança' : 'Aviso de pagamento';
  const sinal = (t.valor ?? 0) === 0 ? '' : entra ? '+ ' : '− ';
  return (
    `<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8"><title>Recibo ${ident}</title>` +
    `<style>body{font:12pt/1.5 Georgia,serif;color:#111;margin:48px}` +
    `.brand{border-bottom:2px solid #111;padding-bottom:12px}` +
    `.brand b{font-size:16pt}` +
    `h1{font-size:13pt;margin:24px 0 4px;text-transform:uppercase;letter-spacing:.08em}` +
    `.valor{font-size:24pt;font-family:ui-monospace,monospace;margin:8px 0 20px}` +
    `table{width:100%;border-collapse:collapse;font-size:11pt}` +
    `td{padding:6px 0;border-bottom:1px solid #ddd;vertical-align:top}td:first-child{color:#555;width:170px}` +
    `.foot{margin-top:36px;font-size:9pt;color:#777}</style></head><body>` +
    `<div class="brand"><b>${esc(empresa || 'Recibo')}</b></div>` +
    `<h1>${titulo} · ${ident}</h1>` +
    `<div class="valor">${sinal}${esc(brl(t.valor ?? 0))}</div>` +
    `<table>` +
    `<tr><td>Descrição</td><td>${esc(t.descricao)}</td></tr>` +
    `<tr><td>${entra ? 'Recebido de' : 'Pago a'}</td><td>${esc(t.contraparte)}</td></tr>` +
    `<tr><td>Categoria</td><td>${esc(t.categoria)}${t.canal ? ' · ' + esc(t.canal) : ''}</td></tr>` +
    `<tr><td>${pago ? (entra ? 'Recebido em' : 'Pago em') : 'Vencimento'}</td><td>${porExtenso(pago ? t.data_pagamento : t.vencimento)}</td></tr>` +
    (pago && t.acrescimo_recebido ? `<tr><td>Multa e juros</td><td>${esc(brl(t.acrescimo_recebido))} (total ${entra ? 'recebido' : 'pago'} ${esc(brl((t.valor ?? 0) + t.acrescimo_recebido))})</td></tr>` : '') +
    (t.nfe_numero ? `<tr><td>Nota fiscal</td><td>${esc(t.nfe_numero)}</td></tr>` : '') +
    `</table>` +
    `<div class="foot">Emitido pelo Oimpresso ERP · documento sem valor fiscal.</div>` +
    `</body></html>`
  );
}

/** Abre a impressão do navegador com o recibo, num quadro escondido. */
export function imprimirRecibo(t: TituloDoRecibo, empresa: string | null | undefined): void {
  const f = document.createElement('iframe');
  f.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;';
  document.body.appendChild(f);
  const d = f.contentDocument;
  if (!d) { f.remove(); return; }
  d.open();
  d.write(reciboHtml(t, empresa));
  d.close();
  window.setTimeout(() => {
    try { f.contentWindow?.focus(); f.contentWindow?.print(); } catch { /* print bloqueado */ }
    window.setTimeout(() => f.remove(), 800);
  }, 60);
}
