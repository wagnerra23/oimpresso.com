// NotaDrawer.tsx — slide-in lateral com detalhe da nota + mapa SEFAZ guiado
// Port do design fiscal-page.jsx §5 (NotaDrawer + SefazActionCard)
// "Jana sugere": receita determinística por cstat — substitui IA real (R#2 KB-9.75)
// PR #5 Wave: CCe modal (tpEvento 110110) habilitada.
// PR #6 Wave: Retransmitir modal habilitado (status rejeitada/denegada/erro_envio).
//
// Refactor onda 1 (2026-05-26): shell migrado pra <DrawerBase> compartilhado.
// ESC stack preservado: closeOnEsc={noModalOpen} delega pro DrawerBase quando
// nenhum modal nested aberto; useEffect local lida com ESC quando modal aberto.

import { Link, router } from '@inertiajs/react';
import { btnProps, type BotaoKind } from '../_lib/botao-fiscal';
import { Button } from '@/Components/ui/button';
import { Bot, FileText, RefreshCw } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

import {
  brl,
  formatDoc,
  prazoCancel,
  prazoCCe,
  type SefazCodesMap,
} from '../_lib/fiscal-helpers';

import DrawerBase from './_shared/DrawerBase';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';

export interface NotaRow {
  id: number;
  num: number;
  serie: number;
  modelo: number;
  key: string | null;
  status: string;
  cstat: number;
  motivo: string | null;
  value: number;
  emittedAtIso: string | null;
  when: string | null;
  transactionId: number | null;
  dest: string;
  cnpj: string | null;
  cpf: string | null;
  uf: string | null;
  items: number | null;
  cancelavel: boolean;
}

interface NotaDrawerProps {
  nota: NotaRow | null;
  sefazCodes: SefazCodesMap;
  onClose: () => void;
}

// Receita guiada SEFAZ ("Jana sugere") — determinística por cstat de rejeição.
// Port do fiscal-data.jsx SEFAZ_ACTIONS R#1 KB-9.75.
// Não usa LLM — economia + previsibilidade pro contador (Eliana persona).
interface SefazActionRecipe {
  headline: string;
  steps: string[];
  primary?: { label: string; kind: 'danger' | 'warn' | 'primary' };
  secondary?: { label: string; kind: 'ghost' };
}

const SEFAZ_ACTIONS: Record<number, SefazActionRecipe> = {
  110: {
    headline: 'Operação irregular — NÃO retransmitir',
    steps: [
      'Confira o CNPJ do destinatário na Receita Federal.',
      'Se inscrição estiver baixada ou suspensa, contate o cliente.',
      'Esta nota não pode ser reemitida com este destinatário.',
    ],
    primary:   { label: 'Marcar como bloqueada',     kind: 'danger' },
    secondary: { label: 'Abrir cadastro do cliente', kind: 'ghost'  },
  },
  220: {
    headline: 'Numeração colidiu — inutilize e retransmita',
    steps: [
      'Inutilize a faixa atual no SEFAZ (mantém o histórico legal).',
      'Revise o gerador de cNF (8 dígitos aleatórios não-sequenciais).',
      'Retransmita usando o próximo número da série.',
    ],
    primary:   { label: 'Inutilizar e retransmitir', kind: 'warn'  },
    secondary: { label: 'Ver detalhes técnicos',     kind: 'ghost' },
  },
  539: {
    headline: 'Chave de acesso duplicada',
    steps: [
      'A combinação CNPJ + nº + cNF + modelo + série já existe.',
      'Inutilize esta faixa de numeração.',
      'Verifique se há reenvio paralelo (queue duplicada) — checar logs.',
      'Retransmita com cNF regenerado.',
    ],
    primary:   { label: 'Inutilizar faixa',         kind: 'warn'  },
    secondary: { label: 'Investigar fila SEFAZ',    kind: 'ghost' },
  },
  691: {
    headline: 'NCM divergente — revisar cadastro',
    steps: [
      'O NCM enviado não bate com o cadastro do produto.',
      'Abra o produto e confira o código NCM correto.',
      'Ajuste o item da nota e retransmita.',
    ],
    primary: { label: 'Abrir produto e corrigir', kind: 'primary' },
  },
  778: {
    headline: 'CST/CFOP inválido para a UF destino',
    steps: [
      'Confira a UF do destinatário (regra muda por estado).',
      'Verifique tabela CST × CFOP do regime tributário atual.',
      'Ajuste no cadastro do produto ou direto na nota e retransmita.',
    ],
    primary:   { label: 'Ajustar tributação',     kind: 'primary' },
    secondary: { label: 'Ver matriz CST/CFOP',    kind: 'ghost'   },
  },
};

function SefazActionCard({ cstat }: { cstat: number }) {
  const recipe = SEFAZ_ACTIONS[cstat];
  if (!recipe) return null;

  return (
    <div className="fx-action-card">
      <div className="fx-action-h">
        <span className="fx-action-spark">
          <Bot size={14}/>
        </span>
        <div>
          <b>Jana sugere · SEFAZ {cstat}</b>
          <small>{recipe.headline}</small>
        </div>
      </div>
      <ol className="fx-action-steps">
        {recipe.steps.map((s, i) => (
          <li key={i}>
            <span className="fx-action-n">{i + 1}</span>
            <span>{s}</span>
          </li>
        ))}
      </ol>
      <div className="fx-action-btns">
        {recipe.primary && (
          <Button {...btnProps(recipe.primary.kind as BotaoKind)} disabled title="Ação em PR seguinte">
            {recipe.primary.label}
          </Button>
        )}
        {recipe.secondary && (
          <Button {...btnProps('ghost')} disabled title="Ação em PR seguinte">
            {recipe.secondary.label}
          </Button>
        )}
      </div>
      <small className="fx-action-foot">fonte: receita SEFAZ-SP · revisada por contadora</small>
    </div>
  );
}

export default function NotaDrawer({ nota, sefazCodes, onClose }: NotaDrawerProps) {
  const [cancelOpen, setCancelOpen] = useState(false);
  const [cceOpen, setCceOpen] = useState(false);
  const [retransmitOpen, setRetransmitOpen] = useState(false);
  const [motivo, setMotivo] = useState('');
  // R-NFE-044 · decisão [W] 2026-10-26: ao cancelar, perguntar se a venda vai junto.
  const [escopo, setEscopo] = useState<'nota' | 'venda'>('nota');
  const [textoCce, setTextoCce] = useState('');
  const [busy, setBusy] = useState(false);

  // ESC stack: quando algum modal nested aberto, DrawerBase NÃO escuta ESC
  // (closeOnEsc={noModalOpen}). Este useEffect só fecha o topo do stack
  // quando modal está aberto. Mantém comportamento pre-refactor.
  const noModalOpen = !cancelOpen && !cceOpen && !retransmitOpen;

  useEffect(() => {
    if (!nota || noModalOpen) return; // DrawerBase cuida do ESC quando livre
    const h = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        e.preventDefault();
        if (cancelOpen) setCancelOpen(false);
        else if (cceOpen) setCceOpen(false);
        else if (retransmitOpen) setRetransmitOpen(false);
      }
    };
    window.addEventListener('keydown', h);
    return () => window.removeEventListener('keydown', h);
  }, [nota, noModalOpen, cancelOpen, cceOpen, retransmitOpen]);

  // Reset modal state quando trocar de nota
  useEffect(() => {
    setCancelOpen(false);
    setCceOpen(false);
    setRetransmitOpen(false);
    setMotivo('');
    setEscopo('nota');
    setTextoCce('');
  }, [nota?.id]);

  const handleCancelar = () => {
    if (motivo.trim().length < 15) return;
    if (!nota) return;
    setBusy(true);
    router.post(`/fiscal/acoes/nfe/${nota.id}/cancelar`, { motivo, escopo }, {
      preserveScroll: true,
      onFinish: () => {
        setBusy(false);
        setCancelOpen(false);
        setMotivo('');
        setEscopo('nota');
        onClose();
      },
    });
  };

  // CCe — próxima sequência derivada da contagem local (server valida 1-20)
  const proximaSequenciaCCe = useMemo(() => 1, [nota?.id]);

  const handleCCe = () => {
    if (textoCce.trim().length < 15) return;
    if (!nota) return;
    setBusy(true);
    router.post(
      `/fiscal/acoes/nfe/${nota.id}/cce`,
      { texto_correcao: textoCce, n_seq_evento: proximaSequenciaCCe },
      {
        preserveScroll: true,
        onFinish: () => {
          setBusy(false);
          setCceOpen(false);
          setTextoCce('');
          onClose();
        },
      },
    );
  };

  // PR #6 Wave: Retransmitir rejeitada/denegada/erro_envio
  const handleRetransmitir = () => {
    if (!nota) return;
    setBusy(true);
    router.post(`/fiscal/acoes/nfe/${nota.id}/retransmitir`, {}, {
      preserveScroll: true,
      onFinish: () => {
        setBusy(false);
        setRetransmitOpen(false);
        onClose();
      },
    });
  };

  if (!nota) return null;

  const cancel = prazoCancel(nota);
  const cce = prazoCCe(nota);
  const sefaz = sefazCodes[nota.cstat] ?? { tone: 'warn', label: `Status ${nota.cstat}`, hint: '' };

  return (
    <>
      <DrawerBase
        open={!!nota}
        onClose={onClose}
        ariaLabel={`Detalhe ${nota.modelo === 65 ? 'NFC-e' : 'NF-e'} ${nota.num}`}
        closeOnEsc={noModalOpen}
        header={
          /* Cabeçalho na forma do `FxNotaDrawer` do protótipo (fiscal-page.jsx): tipo, número e
             série no título; destinatário e data embaixo. A chave foi para a lista de dados —
             o mesmo arranjo que a NotaDrawerV2 (Cockpit) recebeu no PR 11550. */
          <div className="fx-drawer-titulo">
            <h2>{nota.modelo === 65 ? 'NFC-e ' : 'NF-e '}{nota.num} · série {nota.serie}</h2>
            <p>{nota.dest} · {nota.when ?? '—'}</p>
          </div>
        }
        footer={
          /* Rótulos, ordem e tons do rodapé do protótipo: botões claros, "Cancelar nota" com
             texto vermelho e "Retransmitir" no roxo. As ações seguem as mesmas de antes. */
          <>
            <Button type="button" {...btnProps('ghost')} disabled title="Download XML — em breve">Baixar XML</Button>
            <Button type="button" {...btnProps('ghost')} disabled title="Download DANFE — em breve">Baixar DANFE</Button>
            {nota.status === 'autorizada' && cce && (
              <Button
                type="button"
                {...btnProps('ghost')}
                onClick={() => setCceOpen(true)}
                disabled={busy}
                title="Carta de Correção Eletrônica (CONFAZ Art. 14 — janela 30d)"
              >
                Carta de correção
              </Button>
            )}
            {nota.status === 'autorizada' && cancel && (
              <Button
                type="button"
                {...btnProps('ghost')}
                // `style`, não `className`: a variante cowork-ghost mora fora de @layer e venceria
                // a utilitária de cor (botao-fiscal.ts). Mesmos tokens do `.fx-btn.danger`.
                style={{ color: 'var(--bad)', borderColor: 'color-mix(in oklch, var(--bad) 35%, var(--fx-border))' }}
                onClick={() => setCancelOpen(true)}
                disabled={busy}
                title="Cancela NFe — FSM cascade ADR 0143"
              >
                Cancelar nota
              </Button>
            )}
            {['rejeitada', 'denegada', 'erro_envio'].includes(nota.status) && (
              <Button
                type="button"
                {...btnProps('primary')}
                onClick={() => setRetransmitOpen(true)}
                disabled={busy}
                title="Retransmite NFe — gera novo número fiscal + nova chave de acesso"
              >
                Retransmitir
              </Button>
            )}
          </>
        }
      >
        <section className="fx-drawer-sec">
          <div className="fx-drawer-status-row">
            <span className={`fx-sefaz ${sefaz.tone}`} title={sefaz.hint}>
              <span className="code">{nota.cstat || '—'}</span>
              <span className="lbl">{sefaz.label}</span>
            </span>
            {cancel && (
              <span className={`fx-timepill u-${cancel.urgency}`}>
                <RefreshCw size={10}/>
                <span className="lbl">cancelar em <b>{cancel.h}h{cancel.m.toString().padStart(2, '0')}</b></span>
              </span>
            )}
            {cce && (
              <span className={`fx-timepill u-${cce.urgency}`}>
                <FileText size={10}/>
                <span className="lbl">CC-e em <b>{cce.d}d</b></span>
              </span>
            )}
          </div>
          <p className="fx-drawer-hint">{sefaz.hint}</p>
          {nota.motivo && (
            <div className="fx-drawer-rej">↳ {nota.motivo}</div>
          )}
        </section>

        {/* Mapa SEFAZ guiado — só em rejeitadas com receita cadastrada */}
        <SefazActionCard cstat={nota.cstat}/>

        {/* Uma seção só, "Destinatário e operação", na ordem de campos do protótipo. */}
        <section className="fx-drawer-sec">
          <h4>Destinatário e operação</h4>
          <dl className="fx-kv">
            <dt>Destinatário</dt><dd>{nota.dest}</dd>
            <dt>Documento</dt><dd className="fx-mono">{formatDoc(nota.cnpj, nota.cpf)}</dd>
            <dt>UF</dt><dd>{nota.uf || '—'}</dd>
            <dt>Venda</dt>
            <dd>
              {nota.transactionId
                ? <Link className="fx-link" href={`/sells/${nota.transactionId}`}>V-{nota.transactionId}</Link>
                : '—'}
            </dd>
            <dt>Modelo</dt>
            <dd>{nota.modelo} · {nota.modelo === 65 ? 'consumidor' : 'B2B'}</dd>
            <dt>Chave</dt><dd className="fx-mono">{nota.key ?? '—'}</dd>
            <dt>Valor total</dt><dd className="fx-strong">{brl(nota.value)}</dd>
          </dl>
        </section>
      </DrawerBase>

      {/* Modal CCe — texto correção (PR #5 Wave) */}
      {cceOpen && (
        <div className="fx-drawer-bg" onClick={() => !busy && setCceOpen(false)}>
          <div
            role="dialog"
            aria-label="Carta de Correção Eletrônica"
            onClick={(e) => e.stopPropagation()}
            style={{
              background: 'white',
              borderRadius: 10,
              padding: 22,
              width: 480,
              maxWidth: '90vw',
              margin: '12vh auto',
              boxShadow: '0 12px 40px rgba(0,0,0,.2)',
            }}
          >
            <h3 style={{ margin: '0 0 8px', fontSize: 16, fontWeight: 700 }}>
              Carta de Correção · NF-e {nota.num}
            </h3>
            <p style={{ fontSize: 12.5, color: 'var(--fx-text-dim)', margin: '0 0 14px' }}>
              Descreva a correção (15-1000 chars · CONFAZ Art. 14 — janela 30d da autorização).
              Não pode alterar: valores, base cálculo, alíquota, emit/dest, data, número/série.
            </p>
            <textarea
              value={textoCce}
              onChange={(e) => setTextoCce(e.target.value.slice(0, 1000))}
              placeholder="Ex: Onde se lê 'Rua A, 123', leia-se 'Rua A, 1234'. Erro de digitação no endereço de entrega."
              rows={5}
              disabled={busy}
              autoFocus
              style={{
                width: '100%',
                padding: 10,
                fontSize: 12.5,
                border: '1px solid var(--fx-border)',
                borderRadius: 7,
                fontFamily: 'inherit',
                resize: 'vertical',
              }}
            />
            <div style={{ fontSize: 11, color: 'var(--fx-text-mute)', margin: '4px 0 14px' }}>
              {textoCce.length}/1000 · {textoCce.trim().length < 15 ? `faltam ${15 - textoCce.trim().length} chars` : '✅ ok'}
            </div>
            <div style={{ display: 'flex', gap: 8, justifyContent: 'flex-end' }}>
              <Button {...btnProps('ghost')} onClick={() => setCceOpen(false)} disabled={busy}>
                Voltar
              </Button>
              <Button
                {...btnProps('warn')}
                onClick={handleCCe}
                disabled={busy || textoCce.trim().length < 15}
              >
                {busy ? 'Enviando…' : 'Enviar CC-e'}
              </Button>
            </div>
          </div>
        </div>
      )}

      {/* Modal Retransmitir confirm (PR #6 Wave) */}
      {retransmitOpen && (
        <div className="fx-drawer-bg" onClick={() => !busy && setRetransmitOpen(false)}>
          <div
            role="dialog"
            aria-label="Confirmar retransmissão"
            onClick={(e) => e.stopPropagation()}
            style={{
              background: 'white',
              borderRadius: 10,
              padding: 22,
              width: 460,
              maxWidth: '90vw',
              margin: '15vh auto',
              boxShadow: '0 12px 40px rgba(0,0,0,.2)',
            }}
          >
            <h3 style={{ margin: '0 0 8px', fontSize: 16, fontWeight: 700 }}>
              Retransmitir {nota.modelo === 65 ? 'NFC-e' : 'NF-e'} {nota.num}
            </h3>
            <p style={{ fontSize: 12.5, color: 'var(--fx-text-dim)', margin: '0 0 10px' }}>
              Status atual: <b>{nota.status}</b>
              {nota.motivo && <> · {nota.motivo}</>}
            </p>
            <div style={{ background: 'var(--fx-bg-2, #fafafa)', borderRadius: 7, padding: 12, fontSize: 12.5, marginBottom: 14 }}>
              <b style={{ display: 'block', marginBottom: 4 }}>O que vai acontecer:</b>
              <ul style={{ margin: 0, paddingLeft: 18, lineHeight: 1.55 }}>
                <li>Novo número fiscal será reservado (sequência monotônica)</li>
                <li>cNF + chave de acesso 44 dígitos serão regenerados</li>
                <li>Payload re-derivado da Venda associada (cadastro atual)</li>
                <li>NFe antiga (nº {nota.num}) sai do registro — fica "buraco" no sequencial até inutilização SEFAZ formal</li>
              </ul>
            </div>
            <p style={{ fontSize: 11.5, color: 'var(--fx-text-mute)', margin: '0 0 14px' }}>
              ⚠️ Se a rejeição foi por cadastro (NCM/CST/CFOP/dest), corrija ANTES de retransmitir — caso contrário a SEFAZ vai rejeitar de novo com mesma causa.
            </p>
            <div style={{ display: 'flex', gap: 8, justifyContent: 'flex-end' }}>
              <Button {...btnProps('ghost')} onClick={() => setRetransmitOpen(false)} disabled={busy}>
                Voltar
              </Button>
              <Button {...btnProps('primary')} onClick={handleRetransmitir} disabled={busy}>
                {busy ? 'Retransmitindo…' : 'Confirmar retransmissão'}
              </Button>
            </div>
          </div>
        </div>
      )}

      {/* Modal cancel motivo */}
      {cancelOpen && (
        <div className="fx-drawer-bg" onClick={() => !busy && setCancelOpen(false)}>
          <div
            role="dialog"
            aria-label="Confirmar cancelamento"
            onClick={(e) => e.stopPropagation()}
            style={{
              background: 'white',
              borderRadius: 10,
              padding: 22,
              width: 440,
              maxWidth: '90vw',
              margin: '15vh auto',
              boxShadow: '0 12px 40px rgba(0,0,0,.2)',
            }}
          >
            <h3 style={{ margin: '0 0 8px', fontSize: 16, fontWeight: 700 }}>
              Cancelar {nota.modelo === 65 ? 'NFC-e' : 'NF-e'} {nota.num}
            </h3>
            <p style={{ fontSize: 12.5, color: 'var(--fx-text-dim)', margin: '0 0 14px' }}>
              Justificativa obrigatória (mín. 15 chars · regra CONFAZ).
            </p>
            <RadioGroup
              value={escopo}
              onValueChange={(v) => setEscopo(v === 'venda' ? 'venda' : 'nota')}
              disabled={busy}
              aria-label="O que cancelar"
              data-contract="cancelar-escopo"
              style={{ display: 'grid', gap: 8, margin: '0 0 14px' }}
            >
              <label htmlFor="cancelar-escopo-nota" style={{ display: 'flex', gap: 8, alignItems: 'flex-start', fontSize: 12.5 }}>
                <RadioGroupItem value="nota" id="cancelar-escopo-nota" />
                <span>
                  <strong>Só a nota</strong> — a venda continua, para reemitir a nota.
                </span>
              </label>
              <label htmlFor="cancelar-escopo-venda" style={{ display: 'flex', gap: 8, alignItems: 'flex-start', fontSize: 12.5 }}>
                <RadioGroupItem value="venda" id="cancelar-escopo-venda" />
                <span>
                  <strong>A venda junto</strong> — a venda é cancelada (sai dos relatórios), o estoque volta e o
                  título sem pagamento é cancelado. Venda com dinheiro recebido não cancela: devolva ou remova os
                  pagamentos na própria venda antes.
                </span>
              </label>
            </RadioGroup>
            <textarea
              value={motivo}
              onChange={(e) => setMotivo(e.target.value)}
              placeholder="Ex: cliente desistiu pós-emissão, refaturado em V-NNNN"
              rows={3}
              disabled={busy}
              autoFocus
              style={{
                width: '100%',
                padding: 10,
                fontSize: 12.5,
                border: '1px solid var(--fx-border)',
                borderRadius: 7,
                fontFamily: 'inherit',
                resize: 'vertical',
              }}
            />
            <div style={{ fontSize: 11, color: 'var(--fx-text-mute)', margin: '4px 0 14px' }}>
              {motivo.length}/255 · {motivo.trim().length < 15 ? `faltam ${15 - motivo.trim().length} chars` : '✅ ok'}
            </div>
            <div style={{ display: 'flex', gap: 8, justifyContent: 'flex-end' }}>
              <Button {...btnProps('ghost')} onClick={() => setCancelOpen(false)} disabled={busy}>
                Voltar
              </Button>
              <Button
                {...btnProps('danger')}
                onClick={handleCancelar}
                disabled={busy || motivo.trim().length < 15}
              >
                {busy ? 'Cancelando…' : escopo === 'venda' ? 'Cancelar nota e venda' : 'Cancelar só a nota'}
              </Button>
            </div>
          </div>
        </div>
      )}
    </>
  );
}
