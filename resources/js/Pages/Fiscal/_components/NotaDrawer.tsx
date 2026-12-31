// NotaDrawer.tsx — slide-in lateral com detalhe da nota + mapa SEFAZ guiado
// Port do design fiscal-page.jsx §5 (NotaDrawer + SefazActionCard)
// "Jana sugere": receita por cstat da tabela oficial da SEFAZ, em JanaSugere (UC-FNFE-95)
// PR #5 Wave: CCe modal (tpEvento 110110) habilitada.
// PR #6 Wave: Retransmitir modal habilitado (status rejeitada/denegada/erro_envio).
//
// Refactor onda 1 (2026-05-26): shell migrado pra <DrawerBase> compartilhado.
// ESC stack preservado: closeOnEsc={acoes.livre} delega pro DrawerBase quando
// nenhum modal nested aberto; useEffect local lida com ESC quando modal aberto.

import { Link } from '@inertiajs/react';
import { btnProps } from '../_lib/botao-fiscal';
import { Button } from '@/Components/ui/button';
import { FileText, RefreshCw } from 'lucide-react';
import { useEffect, useState } from 'react';


import {
  brl,
  formatDoc,
  motivoAlemDoSelo,
  notaRecusada,
  prazoCancel,
  prazoCCe,
  sefazPill,
  situacaoFinal,
  type SefazCodesMap,
} from '../_lib/fiscal-helpers';

import DrawerBase from './_shared/DrawerBase';
import { useAcoesNota } from './AcoesNota';
import CorrigirRecusa from './CorrigirRecusa';
import JanaSugere from './JanaSugere';
import { enviarLote } from '../_lib/lote-saida';
import { useNotaDetalhe } from '../_lib/nota-detalhe';
import NotaDrawerDetalhe from './NotaDrawerDetalhe';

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
  prazoMinutos?: number | null;
  /** Só na `inutilizada`: false = trocada por outra nota, sem inutilização registrada na SEFAZ. */
  inutilizadaNaSefaz?: boolean | null;
}

interface NotaDrawerProps {
  nota: NotaRow | null;
  sefazCodes: SefazCodesMap;
  onClose: () => void;
}

export default function NotaDrawer({ nota, sefazCodes, onClose }: NotaDrawerProps) {
  // Carta de correção, Cancelar e Retransmitir: o mesmo código da gaveta da aba Notas fiscais.
  const acoes = useAcoesNota(
    nota ? { id: nota.id, num: nota.num, modelo: nota.modelo, statusLabel: nota.status, motivo: nota.motivo } : null,
    onClose,
  );
  // Uma busca por nota aberta, repartida entre as seções de detalhe e a sugestão da Jana.
  const detalhe = useNotaDetalhe(nota ? nota.id : null);

  // Recusa do download (sem permissão, sem arquivo): a frase do servidor, na própria gaveta.
  const [avisoXml, setAvisoXml] = useState<string | null>(null);
  useEffect(() => setAvisoXml(null), [nota?.id]);

  if (!nota) return null;

  const cancel = prazoCancel(nota);
  const cce = prazoCCe(nota);
  const recusada = notaRecusada(nota.status);
  // O mesmo selo da lista (UC-FNFE-03). Cancelada e inutilizada dispensam o cstat, que é de antes delas.
  const final = situacaoFinal(nota.status);
  const sefaz = sefazPill(nota, sefazCodes);
  const oficial = sefazCodes[nota.cstat];

  return (
    <>
      <DrawerBase
        open={!!nota}
        onClose={onClose}
        ariaLabel={`Detalhe ${nota.modelo === 65 ? 'NFC-e' : 'NF-e'} ${nota.num}`}
        closeOnEsc={acoes.livre}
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
            {/* Os mesmos downloads da linha da lista (UC-FNFE-96). Eram dois botões desligados com a
                dica "em breve", embora o arquivo já saísse pela lista. */}
            {nota.status === 'autorizada' ? (
              <>
                <Button
                  type="button"
                  {...btnProps('ghost')}
                  onClick={() => { void enviarLote('zip', [nota.id]).then(setAvisoXml); }}
                >
                  Baixar XML
                </Button>
                <Button asChild {...btnProps('ghost')}>
                  <a href={`/nfe-brasil/emissoes/${nota.id}/danfe-pdf`} target="_blank" rel="noopener">Baixar DANFE</a>
                </Button>
                {avisoXml && <span role="status" className="fx-drawer-hint">{avisoXml}</span>}
              </>
            ) : (
              <span className="fx-drawer-hint">XML e DANFE: só em nota autorizada.</span>
            )}
            {nota.status === 'autorizada' && cce && (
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
            {nota.status === 'autorizada' && cancel && (
              <Button
                type="button"
                {...btnProps('ghost')}
                // `style`, não `className`: a variante cowork-ghost mora fora de @layer e venceria
                // a utilitária de cor (botao-fiscal.ts). Mesmos tokens do `.fx-btn.danger`.
                style={{ color: 'var(--bad)', borderColor: 'color-mix(in oklch, var(--bad) 35%, var(--fx-border))' }}
                onClick={acoes.abrirCancelar}
                disabled={acoes.busy}
                title="Cancela NFe — FSM cascade ADR 0143"
              >
                Cancelar nota
              </Button>
            )}
            {/* Sem venda ligada o servidor recusa a retransmissão: o botão não aparece. */}
            {recusada && nota.transactionId && (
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
        <section className="fx-drawer-sec">
          <div className="fx-drawer-status-row">
            {/* Forma do `FxNotaDrawer` do protótipo: um texto só, situação primeiro e o código depois
                ("Autorizada · cstat 100"). O texto segue o oficial da SEFAZ, não o apelido do
                protótipo (UC-FNFE-03). Até 2026-12-15 era código em destaque + rótulo. */}
            <span className={`fx-sefaz ${sefaz.tone}`} title={sefaz.hint}>
              {sefaz.label}{oficial && !final ? ` · cstat ${nota.cstat}` : ''}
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
          <p className="fx-drawer-hint">{final ? sefaz.hint : oficial?.hint}</p>
          {/* Caixa vermelha só para nota recusada, como o `n.rejMsg` do protótipo. Na autorizada o
              `motivo` é o "Autorizado o uso da NF-e" da SEFAZ, e aparecia em vermelho como erro. */}
          {recusada && motivoAlemDoSelo(sefaz.label, nota.motivo) && (
            <div className="fx-drawer-rej">↳ {nota.motivo}</div>
          )}
        </section>

        {/* "Jana sugere": o que fazer quando a SEFAZ não aceitou a nota (UC-FNFE-95). */}
        {recusada && (
          <JanaSugere
            cstat={nota.cstat}
            motivo={nota.motivo}
            modelo={nota.modelo}
            transactionId={nota.transactionId}
            detalhe={detalhe}
            onRetransmitir={acoes.abrirRetransmitir}
            ocupado={acoes.busy}
            numero={`${nota.num}, série ${nota.serie}`}
          />
        )}

        {recusada && <CorrigirRecusa key={nota.id} emissaoId={nota.id} cstat={nota.cstat} />}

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

        {/* Itens, Eventos SEFAZ e Auditoria, na ordem do protótipo (UC-FNFE-88). `key` refaz a
            busca ao trocar de nota com a gaveta aberta. */}
        <NotaDrawerDetalhe estado={detalhe}/>
      </DrawerBase>

      {acoes.modais}
    </>
  );
}
