// US-NFE-MANUAL · Section Fiscal do drawer SaleSheet.
// Mostra emissões NFC-e (65) + NFe (55) com badges + ações (emitir/reenviar/PDF).
// Cancelar fica em PR separado (US-NFE-CANCEL).

import { useEffect, useRef, useState } from 'react';
import {
  AlertTriangle,
  CheckCircle2,
  Download,
  ExternalLink,
  FileText,
  Files,
  Loader2,
  Mail,
  Receipt,
  Send,
} from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Grid, Inline, Stack } from '@/Components/layout';
import { FiscalStatusBadge } from '@/Components/NfeBrasil/FiscalStatusBadge';
import { useEmissoesPorTransaction, type Emissao } from '@/Hooks/useEmissoesPorTransaction';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';
import AcaoDaRecusa, { type Acao } from '@/Components/NfeBrasil/AcaoDaRecusa';
import { emitirNfe, emitirNfse } from './notaDaVenda';
import NaturezaLancamentoSelect from './NaturezaLancamentoSelect';
import { NATUREZA_PADRAO, operacaoIdDaEscolha, useNaturezasLancamento } from './naturezaLancamento';

interface Props {
  saleId: number;
  enabled?: boolean;
  /** Todos os itens são serviço (`ServicoNaVenda`): a nota é a NFS-e, e NF-e e NFC-e saem da frente (UC-VSHOW-35). */
  soServico?: boolean;
  notaEmitida?: boolean;
  total?: number;
}

// US-NFE-069 · UC-FLX-27 — as duas partes da venda, calculadas pelo servidor (SeparacaoNotasDaVenda).
// A tela só mostra: nenhum valor é recalculado aqui (regra mestre de valor).
interface ParteNota {
  itens: { descricao: string; quantidade: number; bruto: number; codigo_servico: string | null }[];
  bruto: number;
  desconto: number;
  acrescimo: number;
  frete: number;
  total: number;
}
interface Separacao {
  separavel: boolean;
  final_total?: number;
  mercadoria?: ParteNota;
  servico?: ParteNota;
  pendentes?: number[];
  aviso_pendentes?: { texto: string; acao: Acao } | null;
}

// UC-VSHOW-46: a mesma prévia da ficha da venda, dita em palavras pelo servidor (`ResumoDaPrevia`). Nada é calculado aqui.
interface Previa {
  xml: string | null;
  avisos: string[];
  message?: string;
  acao?: Acao | null;
  resumo?: {
    teste?: boolean;
    cliente: string;
    total: number;
    troco: number;
    pagamentos: { nome: string; valor: number }[];
    duplicatas: { vencimento: string; valor: number }[];
  } | null;
}
const NOME: Record<'55' | '65', string> = { '55': 'NF-e', '65': 'NFC-e' };
/** No celular o botão tem altura de dedo (44 px); no computador segue como era. */
const TOQUE = 'max-sm:min-h-11';
const dia = (iso: string) => iso.split('-').reverse().join('/');

const brl = (v: number) => `R$ ${formatDecimalPtBR(v, 2)}`;

export default function FiscalSection({ saleId, enabled = true, soServico = false, notaEmitida = false, total = 0 }: Props) {
  const { emissoes, loading, error, isPolling, refetch } = useEmissoesPorTransaction(saleId, { enabled });
  const [emitting, setEmitting] = useState<'55' | '65' | 'duas' | null>(null);
  const [separacao, setSeparacao] = useState<Separacao | null>(null);
  const [confirmarDuas, setConfirmarDuas] = useState(false);
  const naturezas = useNaturezasLancamento(enabled);
  const [natureza, setNatureza] = useState(NATUREZA_PADRAO);
  // O primeiro toque só mostra o que vai sair; quem emite é o "Confirmar e emitir".
  const [conferir, setConferir] = useState<'55' | '65' | null>(null);
  const [previa, setPrevia] = useState<Previa | null>(null);
  // No celular o quadro abre no pé da gaveta: quando a prévia chega, ele sobe até o "Confirmar e emitir" caber.
  const quadro = useRef<HTMLDivElement>(null);
  useEffect(() => {
    if (conferir) quadro.current?.scrollIntoView?.({ block: 'nearest' });
  }, [conferir, previa]);

  // Só pergunta a separação; sem permissão de NFS-e (403) ou venda de uma natureza só, o botão não aparece.
  useEffect(() => {
    if (!enabled) return;
    let vivo = true;
    fetch(`/nfe-brasil/api/transactions/${saleId}/separacao`, {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
    })
      .then((r) => (r.ok ? r.json() : null))
      .then((j) => vivo && setSeparacao(j))
      .catch(() => vivo && setSeparacao(null));
    return () => {
      vivo = false;
    };
  }, [saleId, enabled]);
  // `acao`: saída de 1 clique que o servidor devolve com o bloqueio (R-NFE-022 · NCM padrão ausente).
  const [actionMsg, setActionMsg] = useState<{
    tone: 'success' | 'error';
    text: string;
    acao?: Acao | null;
  } | null>(null);

  const hasNfce = emissoes.some((e) => e.modelo === '65' && e.status === 'autorizada');
  const hasNfe = emissoes.some((e) => e.modelo === '55' && e.status === 'autorizada');

  async function abrirPrevia(modelo: '55' | '65') {
    setConfirmarDuas(false);
    setActionMsg(null);
    setPrevia(null);
    setConferir(modelo);
    const op = modelo === '55' ? operacaoIdDaEscolha(natureza) : null;
    try {
      const res = await fetch(`/nfe-brasil/api/transactions/${saleId}/previa?modelo=${modelo}${op !== null ? `&operacao_id=${op}` : ''}`, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
      });
      const json = await res.json();
      setPrevia({ xml: json.xml ?? null, avisos: json.avisos ?? [], message: json.message, acao: json.acao ?? null, resumo: json.resumo ?? null });
    } catch {
      setPrevia({ xml: null, avisos: [], message: 'Não foi possível montar a prévia. Nada foi enviado.' });
    }
  }

  async function emitir(modelo: '55' | '65') {
    setEmitting(modelo);
    setActionMsg(null);
    try {
      const res = await fetch(`/nfe-brasil/transactions/${saleId}/emitir`, {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content ?? '',
        },
        credentials: 'same-origin',
        // A natureza escolhida só vale para a NF-e (modelo 55); padrão = sem operacao_id.
        body: JSON.stringify(
          modelo === '55' && operacaoIdDaEscolha(natureza) !== null
            ? { modelo, operacao_id: operacaoIdDaEscolha(natureza) }
            : { modelo },
        ),
      });
      const json = await res.json();
      if (!res.ok && json?.acao) {
        setActionMsg({ tone: 'error', text: json.message, acao: json.acao });
        return;
      }
      if (!res.ok) throw new Error(json?.message || json?.error || 'Falha ao emitir');
      if (json?.emissao?.explicacao) {
        const { titulo, passo, acao } = json.emissao.explicacao;
        setActionMsg({ tone: 'error', text: `${titulo}. ${passo}`, acao });
        refetch();
        return;
      }
      setActionMsg({
        tone: 'success',
        text: modelo === '65' ? 'NFC-e emitida. Aguarde a resposta da SEFAZ.' : 'NF-e emitida. Aguarde a resposta da SEFAZ.',
      });
      refetch();
    } catch (e) {
      setActionMsg({ tone: 'error', text: String((e as Error).message || e) });
    } finally {
      setConferir(null);
      setEmitting(null);
    }
  }

  // NF-e da parte mercadoria primeiro (síncrona, SEFAZ); só com ela aceita, a NFS-e da parte serviço.
  async function emitirDuas() {
    setEmitting('duas');
    setActionMsg(null);
    const nfe = await emitirNfe(saleId, { separada: true });
    if (nfe.situacao === 'recusada' || (nfe.situacao === 'sem_resposta' && !nfe.texto.startsWith('Enviada'))) {
      setActionMsg({ tone: 'error', text: `${nfe.texto} A NFS-e não foi enviada.`, acao: nfe.acao });
    } else {
      const nfse = await emitirNfse(saleId, { separada: true });
      if (nfse.situacao === 'enviada') {
        setConfirmarDuas(false);
        setActionMsg({ tone: 'success', text: `NF-e emitida. ${nfse.texto} para processamento.` });
      } else {
        setActionMsg({ tone: 'error', text: `NF-e emitida, mas falta a NFS-e: ${nfse.texto}`, acao: nfse.acao });
      }
    }
    refetch();
    setEmitting(null);
  }

  async function reenviarEmail(emissaoId: number) {
    setActionMsg(null);
    try {
      const res = await fetch(`/nfe-brasil/emissoes/${emissaoId}/reenviar-email`, {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content ?? '',
        },
        credentials: 'same-origin',
      });
      const json = await res.json();
      if (!res.ok) throw new Error(json?.message || json?.error || 'Falha ao reenviar');
      setActionMsg({ tone: 'success', text: 'DANFE reenviada por email.' });
    } catch (e) {
      setActionMsg({ tone: 'error', text: String((e as Error).message || e) });
    }
  }

  return (
    <section>
      <h3 className="text-[10px] font-semibold uppercase tracking-widest text-muted-foreground mb-2 flex items-center gap-1.5">
        <Receipt size={11} />
        Fiscal
        {isPolling && <Loader2 size={10} className="animate-spin text-muted-foreground" />}
      </h3>

      {error && (
        <div className="rounded-md border border-destructive/20 bg-destructive-soft px-3 py-2 text-xs text-destructive-fg mb-2">
          <AlertTriangle size={11} className="inline mr-1" />
          {error}
        </div>
      )}

      {actionMsg && (
        <div
          className={
            'rounded-md border px-3 py-2 text-xs mb-2 ' +
            (actionMsg.tone === 'success'
              ? 'border-success/20 bg-success-soft text-success-fg'
              : 'border-destructive/20 bg-destructive-soft text-destructive-fg')
          }
        >
          {actionMsg.tone === 'success' ? <CheckCircle2 size={11} className="inline mr-1" /> : <AlertTriangle size={11} className="inline mr-1" />}
          {actionMsg.text}
          {actionMsg.acao && <> <AcaoDaRecusa acao={actionMsg.acao} /></>}
        </div>
      )}

      {/* Lista emissões existentes */}
      {emissoes.length > 0 && (
        <ul className="space-y-2 mb-3" data-contract="drawer-fiscal">
          {emissoes.map((em) => (
            <EmissaoRow
                saleId={saleId} key={em.id} emissao={em} onReenviarEmail={reenviarEmail} />
          ))}
        </ul>
      )}

      {/* Botões emitir manual — só mostra se ainda não tem emissão autorizada do modelo */}
      {!loading && !hasNfe && !soServico && (
        <div className="mb-2">
          <NaturezaLancamentoSelect
            naturezas={naturezas}
            value={natureza}
            onChange={setNatureza}
            disabled={emitting !== null || conferir !== null}
          />
        </div>
      )}

      {soServico && <NotaDeServico saleId={saleId} total={total} emitida={notaEmitida} />}

      {!loading && !soServico && (
        <div className="flex flex-wrap gap-2">
          {!hasNfce && (
            <Button
              variant="outline"
              size="sm"
              className={TOQUE}
              onClick={() => void abrirPrevia('65')}
              disabled={emitting !== null || conferir !== null}
            >
              {emitting === '65' ? (
                <Loader2 size={13} className="mr-1.5 animate-spin" />
              ) : (
                <FileText size={13} className="mr-1.5" />
              )}
              Emitir NFC-e
            </Button>
          )}
          {!hasNfe && (
            <Button
              variant="outline"
              size="sm"
              className={TOQUE}
              onClick={() => void abrirPrevia('55')}
              disabled={emitting !== null || conferir !== null}
            >
              {emitting === '55' ? (
                <Loader2 size={13} className="mr-1.5 animate-spin" />
              ) : (
                <Send size={13} className="mr-1.5" />
              )}
              Emitir NF-e
            </Button>
          )}
          {!hasNfe && separacao?.separavel && (
            <Button
              variant="outline"
              size="sm"
              className={TOQUE}
              onClick={() => setConfirmarDuas(true)}
              disabled={emitting !== null || confirmarDuas || conferir !== null}
              data-acao="emitir-nfe-nfse"
            >
              <Files size={13} className="mr-1.5" />
              Emitir NF-e + NFS-e
            </Button>
          )}
        </div>
      )}

      {conferir && (
        <div ref={quadro} className="mt-3 rounded-md border border-border bg-background p-3 text-xs" data-contract="fiscal-previa" role="group" aria-label={`Conferir a ${NOME[conferir]}`}>
          <p className="font-medium text-foreground mb-2">Confira a {NOME[conferir]} antes de enviar</p>
          {previa === null && <p className="text-muted-foreground" role="status">Montando a prévia…</p>}
          {previa?.resumo && (
            <>
              <p className="text-foreground">
                Para {previa.resumo.cliente}, total de <strong className="tabular-nums">{brl(previa.resumo.total)}</strong>
              </p>
              {previa.resumo.teste && <p className="mt-1 text-muted-foreground">Nota de teste, sem valor fiscal.</p>}
              <Stack gap={1} className="mt-2 text-muted-foreground tabular-nums">
                {previa.resumo.pagamentos.map((p, i) => <LinhaDaPrevia key={i} nome={p.nome} valor={p.valor} />)}
                {previa.resumo.troco > 0 && <LinhaDaPrevia nome="Troco" valor={previa.resumo.troco} />}
                {previa.resumo.duplicatas.map((d, i) => <LinhaDaPrevia key={`d${i}`} nome={`Vence em ${dia(d.vencimento)}`} valor={d.valor} />)}
              </Stack>
            </>
          )}
          {previa?.avisos.map((a) => (
            <p key={a} className="mt-2 text-warning-fg"><AlertTriangle size={11} className="inline mr-1" />{a}</p>
          ))}
          {previa?.message && (
            <p className="mt-2 text-destructive-fg" role="alert"><AlertTriangle size={11} className="inline mr-1" />{previa.message} <AcaoDaRecusa acao={previa.acao} /></p>
          )}
          <Inline gap={2} className="mt-3">
            <Button size="sm" className={TOQUE} onClick={() => emitir(conferir)} disabled={emitting !== null || !previa?.xml || !!previa.message}>
              {emitting === conferir && <Loader2 size={13} className="mr-1.5 animate-spin" />}
              Confirmar e emitir
            </Button>
            <Button variant="ghost" size="sm" className={TOQUE} onClick={() => setConferir(null)} disabled={emitting !== null}>
              Cancelar
            </Button>
          </Inline>
        </div>
      )}

      {confirmarDuas && separacao?.mercadoria && separacao?.servico && (
        <div className="mt-3 rounded-md border border-border bg-background p-3 text-xs" data-contract="fiscal-duas-notas">
          <p className="font-medium text-foreground mb-2">A venda sai em duas notas:</p>
          <Grid cols={2} gap={3}>
            <ParteResumo titulo="NF-e · mercadoria" parte={separacao.mercadoria} />
            <ParteResumo titulo="NFS-e · serviço" parte={separacao.servico} />
          </Grid>
          <p className="mt-2 text-muted-foreground tabular-nums">
            Soma das duas: <strong className="text-foreground">{brl(separacao.final_total ?? 0)}</strong> (total da venda).
            Desconto e acréscimo divididos pelo valor de cada parte; frete na NF-e.
          </p>
          {(separacao.pendentes?.length ?? 0) > 0 && (
            <p className="mt-2 text-destructive-fg">
              <AlertTriangle size={11} className="inline mr-1" />
              {separacao.aviso_pendentes?.texto ?? 'Falta dizer se um produto é mercadoria ou serviço.'}{' '}
              <AcaoDaRecusa acao={separacao.aviso_pendentes?.acao} />
            </p>
          )}
          <Inline gap={2} className="mt-3">
            <Button
              size="sm"
              className={TOQUE}
              onClick={emitirDuas}
              disabled={emitting !== null || (separacao.pendentes?.length ?? 0) > 0}
            >
              {emitting === 'duas' && <Loader2 size={13} className="mr-1.5 animate-spin" />}
              Confirmar e emitir
            </Button>
            <Button variant="ghost" size="sm" className={TOQUE} onClick={() => setConfirmarDuas(false)} disabled={emitting !== null}>
              Cancelar
            </Button>
          </Inline>
        </div>
      )}

      {emissoes.length === 0 && !loading && !soServico && !conferir && !confirmarDuas && (
        <p className="text-xs text-muted-foreground mt-2">
          Nenhuma emissão fiscal nessa venda. Clique em <strong className="text-foreground">Emitir NFC-e</strong> ou <strong className="text-foreground">Emitir NF-e</strong> acima.
        </p>
      )}
    </section>
  );
}

function LinhaDaPrevia({ nome, valor }: { nome: string; valor: number }) {
  return (
    <Inline justify="between" gap={3}>
      <span>{nome}</span>
      <span>{brl(valor)}</span>
    </Inline>
  );
}

// ─── Subcomponente — a nota da venda só de serviço ───────────────────────────
// O mesmo envio do "Emitir NFS-e" da página da venda: o valor, o código do serviço e o ISS são do servidor.

function NotaDeServico({ saleId, total, emitida }: { saleId: number; total: number; emitida: boolean }) {
  const [confirmar, setConfirmar] = useState(false);
  const [enviando, setEnviando] = useState(false);
  const [msg, setMsg] = useState<{ ok: boolean; texto: string; acao?: Acao | null } | null>(null);

  if (emitida) {
    return (
      <p className="text-xs text-muted-foreground">
        A nota desta venda já foi emitida.{' '}
        <a href="/fiscal/nfse" className="text-primary underline-offset-4 hover:underline">Ver as NFS-e</a>
      </p>
    );
  }

  async function emitir() {
    setEnviando(true);
    setMsg(null);
    const r = await emitirNfse(saleId);
    setMsg(r.situacao === 'enviada'
      ? { ok: true, texto: `${r.texto} para a prefeitura. O resultado aparece em Fiscal, NFS-e.` }
      : { ok: false, texto: r.texto, acao: r.acao });
    if (r.situacao === 'enviada') setConfirmar(false);
    setEnviando(false);
  }

  return (
    <div className="text-xs" data-contract="fiscal-nota-de-servico">
      {msg && <p role="status" className={'mb-2 ' + (msg.ok ? 'text-success-fg' : 'text-destructive-fg')}>{msg.texto}</p>}
      {msg?.acao && <p><AcaoDaRecusa acao={msg.acao} className="inline-block py-3.5 font-semibold underline" /></p>}
      {!msg?.ok && !confirmar && (
        <>
          <Button variant="outline" size="sm" className={TOQUE} onClick={() => setConfirmar(true)}>
            <FileText size={13} className="mr-1.5" />
            Emitir NFS-e
          </Button>
          <p className="mt-2 text-muted-foreground">Esta venda só tem serviço: a nota é a NFS-e.</p>
        </>
      )}
      {confirmar && (
        <div className="rounded-md border border-border bg-background p-3">
          <p className="text-foreground">A NFS-e sai com o total da venda, <strong className="tabular-nums">{brl(total)}</strong>.</p>
          <Inline gap={2} className="mt-3">
            <Button size="sm" className={TOQUE} onClick={emitir} disabled={enviando}>
              {enviando && <Loader2 size={13} className="mr-1.5 animate-spin" />}
              Confirmar e emitir
            </Button>
            <Button variant="ghost" size="sm" className={TOQUE} onClick={() => setConfirmar(false)} disabled={enviando}>Cancelar</Button>
          </Inline>
        </div>
      )}
    </div>
  );
}

// ─── Subcomponente — uma das duas partes (NF-e ou NFS-e) ─────────────────────

function ParteResumo({ titulo, parte }: { titulo: string; parte: ParteNota }) {
  return (
    <div className="rounded border border-border/60 p-2 tabular-nums">
      <div className="font-medium text-foreground mb-1">{titulo}</div>
      <ul className="mb-1 text-muted-foreground">
        {parte.itens.map((it, i) => (
          <li key={i} className="truncate" title={it.descricao}>
            {it.descricao} · {brl(it.bruto)}
          </li>
        ))}
      </ul>
      <Inline justify="between"><span>Bruto</span><span>{brl(parte.bruto)}</span></Inline>
      {parte.desconto > 0 && <Inline justify="between"><span>Desconto</span><span>− {brl(parte.desconto)}</span></Inline>}
      {parte.acrescimo > 0 && <Inline justify="between"><span>Acréscimo</span><span>+ {brl(parte.acrescimo)}</span></Inline>}
      {parte.frete > 0 && <Inline justify="between"><span>Frete</span><span>+ {brl(parte.frete)}</span></Inline>}
      <Inline justify="between" className="font-semibold text-foreground border-t border-border/60 mt-1 pt-1">
        <span>Total</span><span>{brl(parte.total)}</span>
      </Inline>
    </div>
  );
}

// ─── Subcomponente — linha de emissão ────────────────────────────────────────

function EmissaoRow({
  saleId,
  emissao: em,
  onReenviarEmail,
}: {
  saleId: number;
  emissao: Emissao;
  onReenviarEmail: (emissaoId: number) => void;
}) {
  const isAuth = em.status === 'autorizada';
  return (
    <li className="rounded-md border border-border bg-background p-3">
      <div className="flex items-start justify-between gap-2">
        <div className="flex-1 min-w-0">
          <div className="flex items-center gap-2 flex-wrap mb-1">
            <span className="font-mono text-xs font-medium text-foreground">{em.modelo_label}</span>
            <span className="text-xs text-muted-foreground tabular-nums">
              {em.serie}-{em.numero}
            </span>
            <FiscalStatusBadge
              variant="pill"
              model={em.modelo}
              status={em.status}
              numero={em.numero}
              chave={em.chave_44}
              cstat={em.cstat}
              motivo={em.motivo}
            />
          </div>
          {em.chave_44 && (
            <div className="font-mono text-[10px] text-muted-foreground break-all leading-tight">
              {em.chave_44}
            </div>
          )}
          {em.motivo && em.status !== 'autorizada' && (
            <div className="text-xs text-destructive-fg mt-1">
              {em.explicacao ? `${em.explicacao.titulo}. ${em.explicacao.passo}` : em.motivo} <AcaoDaRecusa acao={em.explicacao?.acao} />
            </div>
          )}
        </div>
      </div>
      {isAuth && (
        <div className="flex flex-wrap gap-2 mt-2 pt-2 border-t border-border/60">
          <Button variant="ghost" size="sm" asChild className="h-7 px-2 text-xs">
            <a href={`/nfe-brasil/emissoes/${em.id}/danfe-pdf`} target="_blank" rel="noopener noreferrer">
              <Download size={11} className="mr-1" />
              DANFE PDF
            </a>
          </Button>
          <Button
            variant="ghost"
            size="sm"
            onClick={() => onReenviarEmail(em.id)}
            className="h-7 px-2 text-xs"
          >
            <Mail size={11} className="mr-1" />
            Reenviar email
          </Button>
          <Button variant="ghost" size="sm" asChild className="h-7 px-2 text-xs">
            <a href={`/nfe-brasil/transactions/${saleId}/status`} target="_blank" rel="noopener noreferrer">
              <ExternalLink size={11} className="mr-1" />
              Detalhes
            </a>
          </Button>
        </div>
      )}
    </li>
  );
}

