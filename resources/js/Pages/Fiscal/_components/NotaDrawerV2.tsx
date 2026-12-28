// NotaDrawerV2.tsx — Slide-in 480px com detalhe completo da NF-e/NFC-e.
//
// Port do fiscal-page.jsx §NotaDrawer. Determinístico, sem IA.
// Substitui NotaDrawer.tsx anterior (que era stub). V2 traz:
//  - Status SEFAZ + prazoCancel + prazoCCe pills
//  - SefazActionCard (receita guiada por cstat — dicionário sefaz-actions)
//  - Seções: Operação · Eventos vinculados · Itens · Boleto · Arquivos · E-mails · Auditoria
//  - Atalhos R (reconsultar) / X (cancelar) / C (CC-e) com flash feedback
//  - Header is-scrolled (compactify ao rolar)
//
// Refactor onda 1 (2026-05-26): shell migrado pra <DrawerBase> compartilhado.
// ESC delegado pro DrawerBase via closeOnEsc=true; atalhos R/X/C ficam local.

import { useEffect, useRef, useState } from 'react';
import { btnProps } from '../_lib/botao-fiscal';
import { Button } from '@/Components/ui/button';
import { RefreshCw } from 'lucide-react';

import { brl, formatDoc, prazoCancel, prazoCCe, type Urgency } from '../_lib/fiscal-helpers';
import { sefazHint, sefazLabel, sefazTone } from '../_lib/sefaz-codes';
import { getRecipe, type SefazActionRecipe } from '../_lib/sefaz-actions';

import DrawerBase from './_shared/DrawerBase';
import { useAcoesNota } from './AcoesNota';

export interface NotaDrawerItem {
  nome: string;
  codigo: string;
  qtd: number;
  vl: number;
}

export interface NotaDrawerBoleto {
  id: string;
  venc: string;
  valor: number;
  status: 'pago' | 'pendente' | 'vencido';
}

export interface NotaDrawerArquivo {
  tipo: string;
  nome: string;
  tamanho: string;
  status: 'gerado' | 'enviado' | 'erro' | string;
}

export interface NotaDrawerEmail {
  tipo: string;
  para: string;
  quando: string;
  status: 'entregue' | 'bouncing' | 'pendente' | string;
}

export interface NotaDrawerAuditoria {
  quando: string;
  autor: string;
  acao: string;
}

export interface NotaDrawerEvento {
  id: string | number;
  tipo: 'Cancelamento' | 'Carta de Correção' | 'Inutilização' | 'EPEC' | 'Manifestação' | string;
  sequencia?: number;
  descricao: string;
  emit: string;
  autor: string;
  sefaz: number;
}

export interface NotaDrawerData {
  id: string | number;
  num: string;
  serie: string | number;
  modelo: 55 | 65;
  key?: string | null;
  status: number; // cstat
  rejMsg?: string | null;
  dest: string;
  cnpj?: string | null;
  cpf?: string | null;
  uf: string;
  venda?: string | null;
  when: string;
  emittedAtIso?: string | null;
  prazoMinutos?: number | null;
  value: number;
  itens?: NotaDrawerItem[];
  boleto?: NotaDrawerBoleto | null;
  arquivos?: NotaDrawerArquivo[];
  emails?: NotaDrawerEmail[];
  auditoria?: NotaDrawerAuditoria[];
  eventos?: NotaDrawerEvento[];
}

interface NotaDrawerProps {
  nota: NotaDrawerData | null;
  onClose: () => void;
  onQuickFilterCliente?: (cliente: string) => void;
  /**
   * Downloads da nota, os MESMOS da linha da lista (UC-FCKP-26): o servidor só manda quando o
   * arquivo existe e a pessoa passa no gate da rota. Ausente = botão desabilitado.
   */
  downloads?: { baixarXml?: () => void; danfeUrl?: string | null };
}

const REJECTED_CODES = [110, 204, 217, 220, 301, 539, 691, 778];

function SefazActionCard({ recipe, status }: { recipe: SefazActionRecipe; status: number }) {
  return (
    <section className="fx-action-card" role="region" aria-label={`Como corrigir SEFAZ ${status}`}>
      <div className="fx-action-h">
        <span className="fx-action-spark" aria-hidden="true">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5">
            <path d="M12 2v6m0 8v6M2 12h6m8 0h6" />
          </svg>
        </span>
        <div>
          <b>Como corrigir · SEFAZ {status}</b>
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
      {/* Sem botões aqui: no protótipo o "O que fazer" (`fx-recipe`) só lista os passos, e a ação
          (Retransmitir) fica no rodapé da gaveta. Os botões desabilitados ("Em breve") repetiam o
          Retransmitir do rodapé, que agora funciona. */}
      <small className="fx-action-foot">
        Receita determinística (dicionário canônico). Revisar com contador antes de aplicar.
      </small>
    </section>
  );
}

function TimePill({
  kind, value, urgency,
}: { kind: 'cancel' | 'cce'; value: string; urgency: Urgency }) {
  const label = kind === 'cancel' ? 'cancelar em' : 'CC-e em';
  return (
    <span className={`fx-timepill u-${urgency}`}>
      {kind === 'cancel' && <RefreshCw size={10} />} {label} <b>{value}</b>
    </span>
  );
}

export default function NotaDrawerV2({ nota, onClose, onQuickFilterCliente, downloads }: NotaDrawerProps) {
  const [actionFlash, setActionFlash] = useState<string | null>(null);
  const [scrolled, setScrolled] = useState(false);
  const bodyRef = useRef<HTMLDivElement | null>(null);

  // Carta de correção, Cancelar e Retransmitir: o MESMO código da gaveta da aba NF-e · NFC-e
  // (AcoesNota.tsx). O id da lista unificada vem como `nfe-{id da emissão}`.
  const idEmissao = nota ? Number(String(nota.id).replace(/^nfe-/, '')) : NaN;
  const acoes = useAcoesNota(
    nota && Number.isInteger(idEmissao) && idEmissao > 0
      ? {
          id: idEmissao,
          num: nota.num,
          modelo: nota.modelo,
          statusLabel: nota.status === 100 ? 'autorizada' : sefazLabel(nota.status),
          motivo: nota.rejMsg,
        }
      : null,
    onClose,
  );
  const temAcoes = Number.isInteger(idEmissao) && idEmissao > 0;

  // Atalhos R (reconsultar) / X (cancelar) / C (CC-e) com flash feedback.
  // ESC fica com DrawerBase (closeOnEsc=true default).
  useEffect(() => {
    if (!nota) return;
    const flash = (label: string) => {
      setActionFlash(label);
      window.setTimeout(() => setActionFlash(null), 1400);
    };
    const cancelW = prazoCancel({
      emittedAtIso: nota.emittedAtIso ?? undefined,
      prazoMinutos: nota.prazoMinutos,
      modelo: nota.modelo,
      status: nota.status === 100 ? 'autorizada' : '',
    });
    const cceW = prazoCCe({
      emittedAtIso: nota.emittedAtIso ?? undefined,
      modelo: nota.modelo,
      status: nota.status === 100 ? 'autorizada' : '',
    });

    const h = (e: KeyboardEvent) => {
      const t = e.target as HTMLElement | null;
      const typing = t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.isContentEditable);
      if (typing) return;
      // ESC delegado pro DrawerBase — não tratar aqui
      if ((e.key === 'r' || e.key === 'R') && !e.metaKey && !e.ctrlKey) {
        e.preventDefault();
        flash('Reconsultando SEFAZ…');
      } else if ((e.key === 'x' || e.key === 'X') && !e.metaKey && !e.ctrlKey) {
        if (nota.status === 100 && cancelW && temAcoes) {
          e.preventDefault();
          acoes.abrirCancelar();
        }
      } else if ((e.key === 'c' || e.key === 'C') && !e.metaKey && !e.ctrlKey) {
        if (nota.status === 100 && cceW && temAcoes) {
          e.preventDefault();
          acoes.abrirCce();
        }
      }
    };
    // Com uma janela de confirmação aberta, as letras vão para o texto dela, não para atalhos.
    if (!acoes.livre) return;
    window.addEventListener('keydown', h);
    return () => window.removeEventListener('keydown', h);
  }, [nota, acoes, temAcoes]);

  useEffect(() => {
    const el = bodyRef.current;
    if (!el) return;
    const onScroll = () => setScrolled(el.scrollTop > 20);
    el.addEventListener('scroll', onScroll);
    return () => el.removeEventListener('scroll', onScroll);
  }, [nota?.id]);

  if (!nota) return null;

  const fakeStatus = nota.status === 100 ? 'autorizada' : '';
  const cancelW = prazoCancel({
    emittedAtIso: nota.emittedAtIso ?? undefined,
    prazoMinutos: nota.prazoMinutos,
    modelo: nota.modelo,
    status: fakeStatus,
  });
  const cceW = prazoCCe({
    emittedAtIso: nota.emittedAtIso ?? undefined,
    modelo: nota.modelo,
    status: fakeStatus,
  });
  const rejected = REJECTED_CODES.includes(nota.status);
  const recipe = rejected ? getRecipe(nota.status) : null;
  // cStat fora do mapa não vira pílula sem cor: segue a mesma régua da lista e do protótipo
  // (`fxTone`) — rejeitada em vermelho, o resto em âmbar até a SEFAZ responder.
  const toneMapa = sefazTone(nota.status);
  const tone = toneMapa === 'neutral' ? (rejected ? 'bad' : 'warn') : toneMapa;

  const itens = nota.itens ?? [];
  const arquivos = nota.arquivos ?? [];
  const emails = nota.emails ?? [];
  const auditoria = nota.auditoria ?? [];
  const eventos = nota.eventos ?? [];

  return (
    <>
    <DrawerBase
      open={!!nota}
      onClose={onClose}
      ariaLabel={`Detalhe ${nota.modelo === 65 ? 'NFC-e' : 'NF-e'} ${nota.num}`}
      closeOnEsc={acoes.livre}
      bodyRef={bodyRef}
      extraAsideClassName={scrolled ? 'is-scrolled' : undefined}
      header={
        <div className="fx-drawer-titulo">
          {/* Cabeçalho na forma do `FxNotaDrawer` do protótipo: tipo, número e série no título,
              destinatário e data na linha de baixo. A chave foi para a lista de dados. */}
          <h2>
            {nota.modelo === 65 ? 'NFC-e ' : 'NF-e '}{nota.num} · série {nota.serie}
            {scrolled && (
              <span className={`fx-sefaz ${tone}`} style={{ marginLeft: 8 }}>
                <span className="code">{nota.status}</span>
              </span>
            )}
          </h2>
          <p>{nota.dest} · {nota.when}</p>
        </div>
      }
      footer={
        <>
          {/* Rótulos, ordem e tons do rodapé do protótipo (`FxNotaDrawer`, fiscal-page.jsx): Baixar XML ·
              Baixar DANFE · Carta de correção · Cancelar nota · Retransmitir. As três ações são as da
              aba NF-e (AcoesNota.tsx); os downloads são os da linha da lista (UC-FCKP-26). */}
          {downloads?.baixarXml ? (
            <Button type="button" {...btnProps('ghost')} onClick={downloads.baixarXml}>Baixar XML</Button>
          ) : (
            <Button type="button" {...btnProps('ghost')} disabled title="Sem XML desta nota, ou sem permissão para baixar">Baixar XML</Button>
          )}
          {downloads?.danfeUrl ? (
            <Button asChild {...btnProps('ghost')}>
              <a href={downloads.danfeUrl}>Baixar DANFE</a>
            </Button>
          ) : (
            <Button type="button" {...btnProps('ghost')} disabled title="Sem XML desta nota, ou sem permissão para baixar">Baixar DANFE</Button>
          )}
          {temAcoes && nota.status === 100 && cceW && (
            <Button
              type="button"
              {...btnProps('ghost')}
              onClick={acoes.abrirCce}
              disabled={acoes.busy}
              title="Carta de Correção Eletrônica (CONFAZ Art. 14 — janela 30d)"
            >
              Carta de correção
            </Button>
          )}
          {temAcoes && nota.status === 100 && cancelW && (
            <Button
              type="button"
              {...btnProps('ghost')}
              // Mesmo tom da gaveta da aba NF-e: texto vermelho em botão claro (`.fx-btn.danger` do protótipo).
              style={{ color: 'var(--bad)', borderColor: 'color-mix(in oklch, var(--bad) 35%, var(--fx-border))' }}
              onClick={acoes.abrirCancelar}
              disabled={acoes.busy}
              title="Cancela NFe — FSM cascade ADR 0143"
            >
              Cancelar nota
            </Button>
          )}
          {temAcoes && rejected && (
            <Button
              type="button"
              {...btnProps('primary')}
              onClick={acoes.abrirRetransmitir}
              disabled={acoes.busy}
              title="Retransmite NFe — gera novo número fiscal + nova chave de acesso"
            >
              Retransmitir
            </Button>
          )}
        </>
      }
    >
      {/* Status SEFAZ + prazos */}
      <section className="fx-drawer-sec">
        <div className="fx-drawer-status-row">
          <span className={`fx-sefaz ${tone}`}>
            <span className="code">{nota.status}</span>
            <span className="lbl">{sefazLabel(nota.status)}</span>
          </span>
          {cancelW && <TimePill kind="cancel" value={`${cancelW.h}h${cancelW.m.toString().padStart(2, '0')}`} urgency={cancelW.urgency} />}
          {cceW && <TimePill kind="cce" value={`${cceW.d}d`} urgency={cceW.urgency} />}
        </div>
        <p className="fx-drawer-hint">{sefazHint(nota.status)}</p>
        {nota.rejMsg && <div className="fx-drawer-rej">↳ {nota.rejMsg}</div>}
      </section>

      {/* Receita guiada (só se cstat tem receita mapeada) */}
      {recipe && <SefazActionCard recipe={recipe} status={nota.status} />}

      {/* Operação */}
      <section className="fx-drawer-sec">
        <h4>Destinatário e operação</h4>
        <dl className="fx-kv">
          <dt>Destinatário</dt>
          <dd>
            <a
              href="#"
              className="fx-link"
              onClick={(e) => {
                e.preventDefault();
                onQuickFilterCliente?.(nota.dest);
                onClose();
              }}
              title="Filtrar lista por este cliente"
            >
              <b>{nota.dest}</b>
            </a>
          </dd>
          <dt>Documento</dt>
          <dd className="fx-mono">{formatDoc(nota.cnpj, nota.cpf)}</dd>
          <dt>UF</dt>
          <dd>{nota.uf}</dd>
          <dt>Venda</dt>
          <dd>{nota.venda ?? '—'}</dd>
          <dt>Modelo</dt>
          <dd>{nota.modelo}</dd>
          <dt>Chave</dt>
          <dd className="fx-mono">{nota.key ?? '—'}</dd>
          <dt>Valor total</dt>
          <dd className="fx-strong">{brl(nota.value)}</dd>
        </dl>
      </section>

      {/* Eventos vinculados (timeline reversa) */}
      {eventos.length > 0 && (
        <section className="fx-drawer-sec">
          <h4>Eventos vinculados <span className="fx-sec-count">{eventos.length}</span></h4>
          <ul className="fx-tl-list">
            {eventos.map((e) => {
              const eTone = e.tipo === 'Cancelamento' ? 'bad'
                : e.tipo === 'Inutilização' ? 'warn'
                : e.tipo === 'Carta de Correção' ? 'ok' : 'neutral';
              return (
                <li key={e.id} className={`fx-tl-item-mini t-${eTone}`}>
                  <span className="fx-tl-dot" />
                  <div className="fx-tl-body">
                    <div className="fx-tl-head">
                      <span className={`fx-tl-badge ${eTone === 'bad' ? 'cancel' : eTone === 'warn' ? 'epec' : eTone === 'ok' ? 'cce' : 'manifest'}`}>
                        {e.tipo}{e.sequencia ? ` seq ${e.sequencia}` : ''}
                      </span>
                      <span className="when">{e.emit}</span>
                      <span className="when">· {e.autor}</span>
                    </div>
                    <div className="fx-tl-desc">{e.descricao}</div>
                    <span className={`fx-sefaz ${sefazTone(e.sefaz)} compact`} style={{ marginTop: 4 }}>
                      <span className="code">{e.sefaz}</span>
                      <span className="lbl">{sefazLabel(e.sefaz)}</span>
                    </span>
                  </div>
                </li>
              );
            })}
          </ul>
        </section>
      )}

      {/* Itens */}
      {itens.length > 0 && (
        <section className="fx-drawer-sec">
          <h4>Itens <span className="fx-sec-count">{itens.length}</span></h4>
          <ul className="fx-itens">
            {itens.map((it, i) => (
              <li key={i}>
                <div>
                  <b>{it.nome}</b>
                  <small>{it.codigo} · qtd {it.qtd}</small>
                </div>
                <span className="fx-itens-vl">{brl(it.vl)}</span>
              </li>
            ))}
          </ul>
        </section>
      )}

      {/* Boleto vinculado */}
      {nota.boleto && (
        <section className="fx-drawer-sec">
          <h4>Título financeiro</h4>
          <div className="fx-boleto">
            <div className="fx-boleto-body">
              <b>Boleto {nota.boleto.id}</b>
              <small>venc. {nota.boleto.venc} · {brl(nota.boleto.valor)}</small>
            </div>
            <span className={`fx-sefaz ${nota.boleto.status === 'pago' ? 'ok' : nota.boleto.status === 'vencido' ? 'bad' : 'warn'}`}>
              <span className="lbl">{nota.boleto.status}</span>
            </span>
          </div>
        </section>
      )}

      {/* Arquivos */}
      {arquivos.length > 0 && (
        <section className="fx-drawer-sec">
          <h4>Arquivos <span className="fx-sec-count">{arquivos.length}</span></h4>
          <ul className="fx-arqs">
            {arquivos.map((a, i) => (
              <li key={i}>
                <span className="fx-arq-tag">{a.tipo}</span>
                <div>
                  <b>{a.nome}</b>
                  <small>{a.tamanho}</small>
                </div>
                <span className={`fx-arq-st s-${a.status}`}>{a.status}</span>
              </li>
            ))}
          </ul>
        </section>
      )}

      {/* E-mails */}
      {emails.length > 0 && (
        <section className="fx-drawer-sec">
          <h4>E-mails enviados <span className="fx-sec-count">{emails.length}</span></h4>
          <ul className="fx-emails">
            {emails.map((e, i) => (
              <li key={i}>
                <div>
                  <b>{e.tipo}</b>
                  <small>para {e.para}</small>
                </div>
                <div className="fx-email-meta">
                  <span className="fx-mut">{e.quando}</span>
                  <span className={`fx-sefaz ${e.status === 'entregue' ? 'ok' : 'warn'} compact`}>
                    <span className="lbl">{e.status}</span>
                  </span>
                </div>
              </li>
            ))}
          </ul>
        </section>
      )}

      {/* Auditoria */}
      {auditoria.length > 0 && (
        <section className="fx-drawer-sec">
          <h4>Auditoria <span className="fx-sec-count">{auditoria.length}</span></h4>
          <ul className="fx-audit">
            {auditoria.map((a, i) => (
              <li key={i}>
                <span className="fx-audit-when">{a.quando}</span>
                <span className="fx-audit-author">{a.autor}</span>
                <span className="fx-audit-acao">{a.acao}</span>
              </li>
            ))}
          </ul>
        </section>
      )}

      {/* Flash feedback dos atalhos R/X/C */}
      {actionFlash && (
        <div className="fx-action-flash" role="status" aria-live="polite">
          <RefreshCw size={13} /> {actionFlash}
        </div>
      )}
    </DrawerBase>
    {acoes.modais}
    </>
  );
}
