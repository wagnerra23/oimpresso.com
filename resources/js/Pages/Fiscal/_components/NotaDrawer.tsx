// NotaDrawer.tsx — slide-in lateral com detalhe da nota + mapa SEFAZ guiado
// Port do design fiscal-page.jsx §5 (NotaDrawer + SefazActionCard)
// "Jana sugere": receita determinística por cstat — substitui IA real (R#2 KB-9.75)
// PR #5 Wave: CCe modal (tpEvento 110110) habilitada.
// PR #6 Wave: Retransmitir modal habilitado (status rejeitada/denegada/erro_envio).
//
// Refactor onda 1 (2026-05-26): shell migrado pra <DrawerBase> compartilhado.
// ESC stack preservado: closeOnEsc={acoes.livre} delega pro DrawerBase quando
// nenhum modal nested aberto; useEffect local lida com ESC quando modal aberto.

import { Link } from '@inertiajs/react';
import { btnProps, type BotaoKind } from '../_lib/botao-fiscal';
import { Button } from '@/Components/ui/button';
import { Bot, FileText, RefreshCw } from 'lucide-react';


import {
  brl,
  formatDoc,
  prazoCancel,
  prazoCCe,
  type SefazCodesMap,
} from '../_lib/fiscal-helpers';

import DrawerBase from './_shared/DrawerBase';
import { useAcoesNota } from './AcoesNota';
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

/** Situações em que a SEFAZ não aceitou a nota: mostram o motivo em vermelho e oferecem Retransmitir. */
const NOTA_RECUSADA = ['rejeitada', 'denegada', 'erro_envio'];

export default function NotaDrawer({ nota, sefazCodes, onClose }: NotaDrawerProps) {
  // Carta de correção, Cancelar e Retransmitir: o mesmo código da gaveta da aba Notas fiscais.
  const acoes = useAcoesNota(
    nota ? { id: nota.id, num: nota.num, modelo: nota.modelo, statusLabel: nota.status, motivo: nota.motivo } : null,
    onClose,
  );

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
            <Button type="button" {...btnProps('ghost')} disabled title="Download XML — em breve">Baixar XML</Button>
            <Button type="button" {...btnProps('ghost')} disabled title="Download DANFE — em breve">Baixar DANFE</Button>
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
            {NOTA_RECUSADA.includes(nota.status) && (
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
              {sefaz.label}{nota.cstat ? ` · cstat ${nota.cstat}` : ''}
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
          {/* Caixa vermelha só para nota recusada, como o `n.rejMsg` do protótipo. Na autorizada o
              `motivo` é o "Autorizado o uso da NF-e" da SEFAZ, e aparecia em vermelho como erro. */}
          {nota.motivo && NOTA_RECUSADA.includes(nota.status) && (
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

        {/* Itens, Eventos SEFAZ e Auditoria, na ordem do protótipo (UC-FNFE-88). `key` refaz a
            busca ao trocar de nota com a gaveta aberta. */}
        <NotaDrawerDetalhe key={nota.id} notaId={nota.id}/>
      </DrawerBase>

      {acoes.modais}
    </>
  );
}
