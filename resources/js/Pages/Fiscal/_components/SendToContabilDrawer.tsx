// SendToContabilDrawer.tsx — gaveta "Enviar p/ contabilidade" (UC-FNFE-94), na forma do protótipo
// (`prototipo-ui/cowork/Wagner/fiscal-page.jsx` §FxContabilDrawer): pré-checagem do pacote,
// conteúdo, histórico de envios e, no rodapé, "Enviar por e-mail" e "Baixar pacote (ZIP)", cada
// um com a confirmação que diz o que sai do sistema.
//
// Os dados vêm de GET /fiscal/contabilidade/resumo quando a gaveta abre (não com a página): o
// pacote é o mensal de XML ao contador (PacoteXmlContadorService, US-NFE-073), o mesmo que o
// comando agendado envia. Serve à lista de NF-e e ao Cockpit. Até 2026-12-18 era um fluxo de
// exemplo, com números fixos no controller e o botão de enviar desligado.

import { Button } from '@/Components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { router } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { btnProps } from '../_lib/botao-fiscal';
import DrawerBase from './_shared/DrawerBase';

export interface ContabilValidacao {
  ok: boolean | 'warn';
  label: string;
  action?: string;
  goto?: string;
}

export interface ContabilEnvio {
  competencia: string;
  periodo: string;
  email: string;
  qtd: number;
  bytes: number;
  status: string;
  em: string | null;
}

export interface ContabilResumo {
  competencia: string;
  competencias: { valor: string; rotulo: string }[];
  contador: { nome: string; email: string } | null;
  validacoes: ContabilValidacao[];
  conteudo: { nfe: number; nfce: number; canceladas: number; fora: number; teste: number };
  historico: ContabilEnvio[];
  jaEnviadoEm: string | null;
  podeEnviar: boolean;
}

type Estado = { fase: 'carregando' } | { fase: 'erro' } | { fase: 'pronto'; dados: ContabilResumo };
type Confirma = 'email' | 'zip';

function formatBytes(b: number): string {
  if (b < 1024) return `${b} B`;
  if (b < 1024 * 1024) return `${(b / 1024).toFixed(1).replace('.', ',')} KB`;
  return `${(b / (1024 * 1024)).toFixed(1).replace('.', ',')} MB`;
}

const csrf = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';

export default function SendToContabilDrawer({ open, onClose }: { open: boolean; onClose: () => void }) {
  // '' = a competência padrão do servidor (o mês anterior, o fechamento que o contador espera).
  const [competencia, setCompetencia] = useState('');
  const [recarga, setRecarga] = useState(0);
  const [estado, setEstado] = useState<Estado>({ fase: 'carregando' });
  const [confirma, setConfirma] = useState<Confirma | null>(null);
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<{ tom: 'ok' | 'erro'; texto: string } | null>(null);

  useEffect(() => {
    if (!open) {
      setCompetencia('');
      setConfirma(null);
      setMsg(null);
      return;
    }
    const ctrl = new AbortController();
    setEstado({ fase: 'carregando' });
    const q = competencia ? `?competencia=${encodeURIComponent(competencia)}` : '';
    fetch(`/fiscal/contabilidade/resumo${q}`, {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
      signal: ctrl.signal,
    })
      .then((r) => (r.ok ? r.json() : Promise.reject(new Error(String(r.status)))))
      .then((dados: ContabilResumo) => setEstado({ fase: 'pronto', dados }))
      .catch(() => {
        if (!ctrl.signal.aborted) setEstado({ fase: 'erro' });
      });
    return () => ctrl.abort();
  }, [open, competencia, recarga]);

  if (!open) return null;

  const dados = estado.fase === 'pronto' ? estado.dados : null;
  const c = dados?.conteudo;
  const periodo = dados?.competencias.find((x) => x.valor === dados.competencia)?.rotulo ?? '';
  const semNada = !c || c.nfe + c.nfce + c.canceladas === 0;
  const motivoZip = !dados ? '' : !dados.podeEnviar ? 'Sem permissão para tirar o pacote do sistema'
    : semNada ? (c?.teste ? 'Nenhuma nota com valor fiscal no período' : 'Nenhuma nota autorizada ou cancelada no período') : '';
  const motivoEmail = motivoZip || (dados && !dados.contador ? 'Cadastre o contador em Fiscal › Configurações' : '');

  const confirmar = async () => {
    if (!dados || !confirma) return;
    setBusy(true);
    setMsg(null);
    try {
      if (confirma === 'zip') {
        const res = await fetch(`/fiscal/contabilidade/pacote?competencia=${dados.competencia}`, {
          credentials: 'same-origin',
          headers: { Accept: 'application/zip, application/json' },
        });
        if (!res.ok || (res.headers.get('Content-Type') ?? '').includes('json')) {
          const corpo = await res.json().catch(() => ({}));
          setMsg({ tom: 'erro', texto: corpo.message ?? 'Não foi possível montar o pacote.' });
        } else {
          const url = URL.createObjectURL(await res.blob());
          const a = document.createElement('a');
          a.href = url;
          a.download = `xml-contador-${dados.competencia}.zip`;
          a.click();
          URL.revokeObjectURL(url);
          setMsg({ tom: 'ok', texto: `Pacote de ${periodo} gerado para download.` });
        }
      } else {
        const res = await fetch('/fiscal/contabilidade/enviar', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
          body: JSON.stringify({ competencia: dados.competencia, reenviar: dados.jaEnviadoEm !== null }),
        });
        const corpo = await res.json().catch(() => ({}));
        setMsg({ tom: res.ok ? 'ok' : 'erro', texto: corpo.message ?? 'Não foi possível enviar o pacote.' });
        setRecarga((n) => n + 1);
      }
    } catch {
      setMsg({ tom: 'erro', texto: 'Não foi possível concluir. Verifique a conexão e tente de novo.' });
    } finally {
      setBusy(false);
      setConfirma(null);
    }
  };

  const irPara = (goto: string) => {
    onClose();
    router.visit(goto);
  };

  return (
    <>
      <DrawerBase
        open={open}
        onClose={onClose}
        ariaLabel="Enviar para contabilidade"
        width={520}
        closeOnEsc={!confirma}
        header={
          <div data-contract="contabil-drawer">
            <h2>Enviar p/ contabilidade</h2>
            {dados && (
              <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginTop: 4 }}>
                <small style={{ color: 'var(--fx-text-mute)' }}>Competência</small>
                <Select value={dados.competencia} onValueChange={setCompetencia}>
                  <SelectTrigger size="sm" aria-label="Competência do pacote" style={{ width: 170 }}>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {dados.competencias.map((o) => <SelectItem key={o.valor} value={o.valor}>{o.rotulo}</SelectItem>)}
                  </SelectContent>
                </Select>
                <small style={{ color: 'var(--fx-text-mute)' }}>
                  · {dados.contador ? dados.contador.email : 'sem contador cadastrado'}
                </small>
              </div>
            )}
          </div>
        }
        footer={
          <>
            {msg && (
              <small role="status" data-contract="contabil-msg" style={{ color: msg.tom === 'ok' ? 'var(--fx-text-dim)' : 'var(--bad)' }}>
                {msg.texto}
              </small>
            )}
            <div className="fx-drawer-f-r">
              <Button
                type="button"
                {...btnProps('primary')}
                disabled={!dados || !!motivoEmail}
                title={motivoEmail || undefined}
                onClick={() => setConfirma('email')}
                data-acao="contabil-email"
              >
                Enviar por e-mail
              </Button>
              <Button
                type="button"
                {...btnProps('ghost')}
                disabled={!dados || !!motivoZip}
                title={motivoZip || undefined}
                onClick={() => setConfirma('zip')}
                data-acao="contabil-zip"
              >
                Baixar pacote (ZIP)
              </Button>
              {dados && !motivoZip && (
                <Button asChild {...btnProps('ghost')} data-acao="contabil-relatorio">
                  <a href={`/fiscal/contabilidade/relatorio?competencia=${dados.competencia}`}>Relatório com impostos (CSV)</a>
                </Button>
              )}
            </div>
          </>
        }
      >
        {estado.fase === 'carregando' && <p className="fx-drawer-hint" role="status">Carregando o pacote do mês…</p>}
        {estado.fase === 'erro' && <p className="fx-drawer-hint" role="alert">Não foi possível carregar o pacote da contabilidade.</p>}
        {dados && c && (
          <>
            <section className="fx-drawer-sec">
              <h4>Pré-checagem do pacote</h4>
              <div className="fx-list">
                {dados.validacoes.map((v, i) => (
                  <div className="fx-list-i" key={i}>
                    <span style={{ color: v.ok === true ? 'var(--fx-text-dim)' : v.ok === 'warn' ? 'var(--warn)' : 'var(--bad)' }}>
                      {v.ok === true ? '✓ ' : v.ok === 'warn' ? '⚠ ' : '✕ '}{v.label}
                    </span>
                    {v.action && v.goto && (
                      <Button type="button" variant="cowork-ghost" onClick={() => irPara(v.goto as string)}>{v.action}</Button>
                    )}
                  </div>
                ))}
              </div>
            </section>

            <section className="fx-drawer-sec">
              <h4>Conteúdo</h4>
              <dl className="fx-kv" data-contract="contabil-conteudo">
                <dt>NF-e autorizadas</dt><dd>{c.nfe}</dd>
                <dt>NFC-e autorizadas</dt><dd>{c.nfce}</dd>
                <dt>Canceladas</dt><dd>{c.canceladas}</dd>
              </dl>
            </section>

            <section className="fx-drawer-sec">
              <h4>Histórico de envios</h4>
              {dados.historico.length === 0 ? (
                <p className="fx-drawer-hint">Nenhum pacote enviado por e-mail ainda.</p>
              ) : (
                <div className="fx-list">
                  {dados.historico.map((h) => (
                    <div className="fx-list-i" key={h.competencia}>
                      <span><b>{h.periodo}</b><br />e-mail · {h.email}</span>
                      <span style={h.status === 'enviado' ? undefined : { color: 'var(--bad)' }}>
                        {h.status === 'enviado' ? `${h.em ?? ''} · ${h.qtd} XML · ${formatBytes(h.bytes)}` : `falhou ${h.em ?? ''}`}
                      </span>
                    </div>
                  ))}
                </div>
              )}
            </section>
          </>
        )}
      </DrawerBase>

      {confirma && dados && c && (
        <ConfirmaSaida
          titulo={confirma === 'email' ? `Enviar pacote de ${periodo} para ${dados.contador?.email ?? ''}` : `Baixar pacote de ${periodo}`}
          botao={confirma === 'email' ? 'Enviar' : 'Baixar ZIP'}
          leva={[
            `XML de ${c.nfe} NF-e e ${c.nfce} NFC-e autorizadas${c.canceladas ? ` e ${c.canceladas} canceladas` : ''}`,
            'Nome ou razão social, CPF/CNPJ e endereço do destinatário de cada nota',
          ]}
          jaEnviado={confirma === 'email' ? dados.jaEnviadoEm : null}
          aviso={confirma === 'email'
            ? 'Confira o destinatário: o pacote vai para fora da empresa.'
            : 'O arquivo sai do sistema: guarde e compartilhe só com quem precisa.'}
          busy={busy}
          onConfirm={confirmar}
          onClose={() => setConfirma(null)}
        />
      )}
    </>
  );
}

/** Confirmação de saída do pacote — mesma forma do `LoteSaidaModal` (inline, sem portal). */
function ConfirmaSaida({ titulo, botao, leva, jaEnviado, aviso, busy, onConfirm, onClose }: {
  titulo: string;
  botao: string;
  leva: string[];
  jaEnviado: string | null;
  aviso: string;
  busy: boolean;
  onConfirm: () => void;
  onClose: () => void;
}) {
  useEffect(() => {
    const h = (e: KeyboardEvent) => {
      if (e.key === 'Escape' && !busy) onClose();
    };
    window.addEventListener('keydown', h);
    return () => window.removeEventListener('keydown', h);
  }, [busy, onClose]);

  return (
    <div className="fx-drawer-bg" style={{ zIndex: 60 }}>
      <div
        role="dialog"
        aria-modal="true"
        aria-label={titulo}
        data-contract="contabil-confirma"
        style={{
          background: 'var(--surface)', color: 'var(--text)', border: '1px solid var(--border)', borderRadius: 10,
          padding: '14px 16px', width: 460, maxWidth: '92vw', margin: '12vh auto',
          display: 'flex', flexDirection: 'column', gap: 12,
        }}
      >
        <header style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10 }}>
          <h3 style={{ margin: 0, fontSize: 'var(--fs-5, 15px)', fontWeight: 600 }}>{titulo}</h3>
          <button
            type="button"
            onClick={onClose}
            disabled={busy}
            aria-label="Fechar"
            style={{ background: 'transparent', border: 0, cursor: 'pointer', color: 'var(--text-mute)' }}
          >
            <X size={16} />
          </button>
        </header>
        <div>
          <p style={{ margin: '0 0 4px', fontSize: 'var(--fs-2, 12px)', color: 'var(--text-mute)' }}>Leva:</p>
          <ul style={{ margin: 0, paddingLeft: 18, display: 'flex', flexDirection: 'column', gap: 3, fontSize: 'var(--fs-3, 13px)', color: 'var(--text-dim)' }}>
            {leva.map((l) => <li key={l}>{l}</li>)}
          </ul>
        </div>
        {jaEnviado && (
          <p style={{ margin: 0, fontSize: 'var(--fs-3, 13px)', color: 'var(--warn)' }}>
            Este pacote já foi enviado em {jaEnviado}. Confirmar envia de novo.
          </p>
        )}
        <p style={{ margin: 0, fontSize: 'var(--fs-3, 13px)', color: 'var(--text-dim)' }}>{aviso}</p>
        <footer style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
          <Button type="button" variant="cowork-ghost" onClick={onClose} disabled={busy}>Cancelar</Button>
          <Button type="button" onClick={onConfirm} disabled={busy}>{busy ? 'Processando…' : botao}</Button>
        </footer>
      </div>
    </div>
  );
}
