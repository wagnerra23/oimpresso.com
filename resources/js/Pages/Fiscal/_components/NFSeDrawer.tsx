// NFSeDrawer.tsx — Slide-in 480px versão leve pra NFS-e (serviço).
//
// Port do fiscal-page.jsx §NFSeDrawer. NFS-e tem campos diferentes de NF-e
// (cód serviço LC 116, ISS%, tomador município, sem chave 44 dígitos).
//
// Drawer mais simples — NFS-e geralmente tem menos eventos vinculados e
// ciclo de vida mais curto.
//
// Refactor onda 1 (2026-05-26): shell migrado pra <DrawerBase> compartilhado.
//
// 2026-12-11: forma do `FxNotaDrawer` do protótipo (fiscal-page.jsx), que a NFS-e usa com o
// ramo `kind === "nfse"`: título "NFS-e {número}" com tomador e data embaixo, pílula de situação,
// seção "Tomador e serviço" e rodapé Baixar XML · Baixar PDF. Saíram "Reconsultar prefeitura" e
// "Cancelar", que eram botões desabilitados ("Em breve") e não existem no protótipo da NFS-e.
// Os downloads são os mesmos da linha da lista (UC-FCKP-26 / aba NFS-e).

import AcaoDaRecusa, { type Acao } from '@/Components/NfeBrasil/AcaoDaRecusa';

import { brl, formatDoc, percentual } from '../_lib/fiscal-helpers';
import { btnProps } from '../_lib/botao-fiscal';
import { Button } from '@/Components/ui/button';
import { Inline } from '@/Components/layout';

import DrawerBase from './_shared/DrawerBase';

/** Alto o bastante para o dedo no celular. */
const LINK = 'inline-block py-3.5 font-semibold underline';

/** O que fazer com a nota recusada (UC-FNFSE-22): vem pronto do servidor, `SaidaDaNfseRecusada`. */
export interface RecusaDaNfse {
  texto: string;
  acao: Acao | null;
  /** Onde emitir de novo; null na nota que não veio de uma venda. */
  deNovo: { label: string; url: string } | null;
}

export type NFSeStatus = 'autorizada' | 'processando' | 'rejeitada' | 'cancelada';

export interface NFSeDrawerData {
  id: string | number;
  num: string;
  competencia?: string | null; // ex "05/2026"
  tomador: string;
  cnpj?: string | null;
  cpf?: string | null;
  municipio: string; // ex "São Paulo/SP"
  iss: number; // alíquota %
  codServ: string; // código LC 116 (ex "14.05")
  ref?: string | null; // ex "OS #4807"
  when: string;
  status: NFSeStatus;
  rejMsg?: string | null;
  recusa?: RecusaDaNfse | null;
  value: number;
  /** Download do XML da nota; null quando não há XML ou sem `nfse.view`. */
  xmlUrl?: string | null;
  /** PDF da nota (link do provedor); null quando o provedor não devolveu PDF. */
  pdfUrl?: string | null;
}

interface NFSeDrawerProps {
  nota: NFSeDrawerData | null;
  onClose: () => void;
}

const STATUS_TONE: Record<NFSeStatus, 'ok' | 'warn' | 'bad'> = {
  autorizada: 'ok',
  processando: 'warn',
  rejeitada: 'bad',
  cancelada: 'bad',
};

const STATUS_LABEL: Record<NFSeStatus, string> = {
  autorizada: 'Autorizada',
  processando: 'Processando',
  rejeitada: 'Rejeitada',
  cancelada: 'Cancelada',
};

export default function NFSeDrawer({ nota, onClose }: NFSeDrawerProps) {
  if (!nota) return null;

  const tone = STATUS_TONE[nota.status];

  return (
    <DrawerBase
      open={!!nota}
      onClose={onClose}
      ariaLabel={`Detalhe NFS-e ${nota.num}`}
      header={
        <div className="fx-drawer-titulo">
          <h2>NFS-e {nota.num}</h2>
          <p>{nota.tomador} · {nota.when}</p>
        </div>
      }
      footer={
        <>
          {nota.xmlUrl ? (
            <Button asChild {...btnProps('ghost')}>
              <a href={nota.xmlUrl}>Baixar XML</a>
            </Button>
          ) : (
            <Button type="button" {...btnProps('ghost')} disabled title="Sem XML desta nota, ou sem permissão para baixar">Baixar XML</Button>
          )}
          {nota.pdfUrl ? (
            <Button asChild {...btnProps('ghost')}>
              <a href={nota.pdfUrl} target="_blank" rel="noopener noreferrer">Baixar PDF</a>
            </Button>
          ) : (
            <Button type="button" {...btnProps('ghost')} disabled title="O provedor não devolveu o PDF desta nota">Baixar PDF</Button>
          )}
        </>
      }
    >
      <section className="fx-drawer-sec">
        <div className="fx-drawer-status-row">
          <span className={`fx-sefaz ${tone}`}>
            <span className="lbl">{STATUS_LABEL[nota.status]}</span>
          </span>
        </div>
        {nota.recusa ? (
          <div className="fx-drawer-rej" data-contract="nfse-recusa">
            ↳ {nota.recusa.texto}
            <Inline gap={4} wrap>
              <AcaoDaRecusa acao={nota.recusa.acao} className={LINK} />
              {nota.recusa.deNovo && <a href={nota.recusa.deNovo.url} className={LINK}>{nota.recusa.deNovo.label}</a>}
            </Inline>
          </div>
        ) : (
          nota.rejMsg && <div className="fx-drawer-rej">↳ {nota.rejMsg}</div>
        )}
      </section>

      <section className="fx-drawer-sec">
        <h4>Tomador e serviço</h4>
        <dl className="fx-kv">
          <dt>Tomador</dt><dd>{nota.tomador}</dd>
          <dt>Documento</dt><dd className="fx-mono">{formatDoc(nota.cnpj, nota.cpf)}</dd>
          <dt>Município</dt><dd>{nota.municipio || '—'}</dd>
          {nota.ref && (
            <>
              <dt>Origem</dt><dd>{nota.ref}</dd>
            </>
          )}
          <dt>Cód. serviço</dt><dd>{nota.codServ ? `${nota.codServ} · LC 116` : '—'}</dd>
          <dt>ISS</dt><dd>{percentual(nota.iss)}</dd>
          {nota.competencia && (
            <>
              <dt>Competência</dt><dd>{nota.competencia}</dd>
            </>
          )}
          <dt>Valor total</dt><dd className="fx-strong">{brl(nota.value)}</dd>
        </dl>
      </section>
    </DrawerBase>
  );
}
