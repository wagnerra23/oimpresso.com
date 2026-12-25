// Fiscal/Transporte — MDF-e · CT-e (US-FISCAL-029 · ADR 0444).
// Forma do protótipo prototipo-ui/cowork/Wagner/fiscal-transporte.jsx. Rascunho para todos; transmitir
// e o frete contratado só com a função ligada na empresa. As divergências de propósito em relação
// ao protótipo estão em memory/requisitos/Fiscal/fiscal-transporte-visual-comparison.md.
import { Inline } from '@/Components/layout';
import EmptyState from '@/Components/shared/EmptyState';
import StatusBadge from '@/Components/shared/StatusBadge';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Head, router } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import { useState, type ReactNode } from 'react';

import FxShell from './_components/FxShell';
import TransporteAcoes from './_components/TransporteAcoes';
import TransporteDrawer, { type CadastroDoTransporte, type NotaSemMdfe } from './_components/TransporteDrawer';
import { btnProps } from './_lib/botao-fiscal';
import { chipCount, chipProps } from './_lib/chip-filtro';
import '../../../css/fiscal-cockpit.css';

interface Mdfe {
  id: number; serie: string; numero: number | null; status: string;
  uf_ini: string; uf_fim: string; municipio: string; placa: string; condutor: string;
  notas: number; peso: number; criado_em: string | null; para_encerrar: boolean;
  motivo?: string | null; arquivo?: boolean; cidade_fim?: string | null;
}
interface Cte {
  id: number; serie: string; numero: number | null; status: string; tomador: string;
  remetente: string; destinatario: string; percurso: string; criado_em: string | null;
  valor?: number | null; motivo?: string | null; arquivo?: boolean;
}
interface Frete {
  id: number; numero: number | null; transportadora: string; percurso: string | null; valor: number; nosso: boolean;
  notas: number; emitido_em: string | null; cancelado: boolean;
}
type Funcao = 'mdfe' | 'cte' | 'cte_do_frete';
interface Props {
  mdfes?: Mdfe[]; ctes?: Cte[]; semMdfe?: NotaSemMdfe[]; fretes?: Frete[]; podeCriar: boolean;
  funcoes?: Funcao[]; producao?: boolean; cadastro?: CadastroDoTransporte;
}

const SITUACAO: Record<string, { label: string; tone: 'neutral' | 'success' | 'warning' | 'danger' | 'info' }> = {
  rascunho: { label: 'Rascunho', tone: 'neutral' },
  autorizado: { label: 'Autorizado', tone: 'info' },
  encerrado: { label: 'Encerrado', tone: 'success' },
  cancelado: { label: 'Cancelado', tone: 'neutral' },
  rejeitado: { label: 'Rejeitado', tone: 'danger' },
};
const TOMADOR: Record<string, string> = { remetente: 'Remetente', expedidor: 'Expedidor', recebedor: 'Recebedor', destinatario: 'Destinatário' };

const numSerie = (n: number | null, s: string) => `${n ? String(n).padStart(6, '0') : 'sem número'} · ${s}`;
const dia = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' }) : '—');
const reais = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const kg = (v: number) => `${v.toLocaleString('pt-BR', { maximumFractionDigits: 3 })} kg`;
const noMes = (iso: string | null) => !!iso && iso.slice(0, 7) === new Date().toISOString().slice(0, 7);

function Situacao({ status }: { status: string }) {
  const s = SITUACAO[status] ?? { label: status, tone: 'neutral' as const };
  return <StatusBadge kind="fiscal-transporte" value={status} label={s.label} tone={s.tone} />;
}

function Fretes({ fretes, podeBuscar, buscando, onBuscar }: { fretes: Frete[]; podeBuscar: boolean; buscando: boolean; onBuscar: () => void }) {
  const pagos = fretes.filter((f) => f.nosso && !f.cancelado);

  return (
    <>
      <Inline gap={3} className="mb-2">
        <span>Pago pela empresa nesta lista: <b className="fx-mono">{reais(pagos.reduce((s, f) => s + Math.round(f.valor * 100), 0) / 100)}</b> em {pagos.length} CT-e</span>
        {podeBuscar && <Button type="button" {...btnProps()} disabled={buscando} onClick={onBuscar}>{buscando ? 'Buscando…' : 'Buscar na SEFAZ'}</Button>}
      </Inline>
      {fretes.length === 0 ? (
        <EmptyState title="Nenhum CT-e de frete ainda" description="Os CT-e em que a empresa aparece chegam da SEFAZ junto com as notas recebidas, uma vez por dia, ou na hora pelo botão." />
      ) : (
        <div className="fx-table" data-contract="lista-frete"><table>
          <thead><tr><th>CT-e</th><th>Transportadora</th><th>Percurso</th><th>Notas</th><th>Quem paga</th><th>Frete</th><th>XML</th></tr></thead>
          <tbody>{fretes.map((f) => (
            <tr key={f.id}>
              <td><b>{f.numero ?? '—'}</b><div><small>{f.cancelado ? 'cancelado pela transportadora' : dia(f.emitido_em)}</small></div></td>
              <td>{f.transportadora}</td>
              <td>{f.percurso ?? '—'}</td>
              <td className="fx-mono">{f.notas}</td>
              <td>{f.nosso ? 'A empresa' : 'Outro'}</td>
              <td className="fx-mono">{reais(f.valor)}</td>
              <td><a href={`/fiscal/transporte/frete/${f.id}/xml`}>Baixar</a></td>
            </tr>))}</tbody>
        </table></div>
      )}
    </>
  );
}

export default function Transporte({ mdfes, ctes, semMdfe, fretes, podeCriar, funcoes = [], producao = false, cadastro }: Props) {
  const [doc, setDoc] = useState<'mdfe' | 'cte' | 'frete'>('mdfe');
  const [buscando, setBuscando] = useState(false);
  const transmite = funcoes.includes('mdfe') || funcoes.includes('cte');
  const buscar = () => router.post('/fiscal/transporte/frete/buscar', {}, { preserveScroll: true, onStart: () => setBuscando(true), onFinish: () => setBuscando(false) });
  const [drawer, setDrawer] = useState<'mdfe' | 'cte' | null>(null);
  const abertos = (mdfes ?? []).filter((m) => m.status === 'rascunho' || m.status === 'autorizado');

  return (
    <>
      <Head title="Fiscal · MDF-e e CT-e" />
      <FxShell
        route="transporte"
        title="MDF-e e CT-e"
        crumb={`Manifesto da carga que sai para entrega e conhecimento de transporte${transmite ? '' : ' · rascunho'}`}
        env={transmite ? (producao ? 'produção' : 'ambiente de teste da SEFAZ') : 'rascunho — nada vai à SEFAZ'}
        envTone={transmite && producao ? 'ok' : 'warn'}
        actions={podeCriar ? (
          <>
            <Button type="button" {...btnProps()} onClick={() => setDrawer('cte')}>Novo CT-e</Button>
            <Button type="button" {...btnProps('primary')} onClick={() => setDrawer('mdfe')}>Novo MDF-e</Button>
          </>
        ) : undefined}
      >
        {!(transmite && producao) && (
          <Alert role="status" className="mb-3" data-contract="aviso-rascunho">
            <AlertTriangle size={16} />
            <AlertTitle>{transmite ? 'Só no ambiente de teste da SEFAZ' : 'MDF-e e CT-e só em rascunho'}</AlertTitle>
            <AlertDescription>
              {transmite
                ? 'O documento é numerado, assinado e autorizado de teste, numa série separada. Nada sai com validade fiscal nem pode acompanhar carga.'
                : 'Aqui você monta e guarda o documento. A transmissão está desligada nesta empresa: nada sai com validade fiscal.'}
            </AlertDescription>
          </Alert>
        )}

        <Deferred data={['mdfes', 'ctes', 'semMdfe', 'fretes']} fallback={<p className="text-[var(--fx-text-dim)]">Carregando…</p>}>
          <>
            <div className="fx-ribbon mb-3" role="region" aria-label="Resumo do mês" data-contract="resumo">
              <span className="fx-ribbon-item"><small>MDF-e abertos</small><b>{abertos.length}</b><em>rascunho ou autorizado</em></span>
              <span className="fx-ribbon-item"><small>Para encerrar</small><b>{(mdfes ?? []).filter((m) => m.para_encerrar).length}</b><em>autorizados há mais de 25 dias</em></span>
              <span className="fx-ribbon-item"><small>MDF-e no mês</small><b>{(mdfes ?? []).filter((m) => noMes(m.criado_em)).length}</b><em>criados</em></span>
              <span className="fx-ribbon-item"><small>CT-e no mês</small><b>{(ctes ?? []).filter((c) => noMes(c.criado_em)).length}</b><em>criados</em></span>
            </div>

            {(semMdfe?.length ?? 0) > 0 && (
              <Alert className="mb-3" data-contract="notas-sem-mdfe">
                <AlertTriangle size={16} />
                <AlertTitle>{semMdfe!.length} nota{semMdfe!.length > 1 ? 's' : ''} com entrega fora do município sem MDF-e</AlertTitle>
                <AlertDescription>
                  <Inline gap={2} align="center" wrap>
                    <span>NF-e {semMdfe!.slice(0, 8).map((n) => n.numero).join(', ')}{semMdfe!.length > 8 ? '…' : ''}</span>
                    {podeCriar && <Button type="button" {...btnProps()} onClick={() => setDrawer('mdfe')}>Montar MDF-e com elas</Button>}
                  </Inline>
                </AlertDescription>
              </Alert>
            )}

            <Inline gap={2} className="mb-3" role="group" aria-label="Documento">
              <Button type="button" {...chipProps(doc === 'mdfe')} aria-pressed={doc === 'mdfe'} onClick={() => setDoc('mdfe')}>
                MDF-e <span className={chipCount(doc === 'mdfe')}>{mdfes?.length ?? 0}</span>
              </Button>
              <Button type="button" {...chipProps(doc === 'cte')} aria-pressed={doc === 'cte'} onClick={() => setDoc('cte')}>
                CT-e <span className={chipCount(doc === 'cte')}>{ctes?.length ?? 0}</span>
              </Button>
              {funcoes.includes('cte_do_frete') && (
                <Button type="button" {...chipProps(doc === 'frete')} aria-pressed={doc === 'frete'} onClick={() => setDoc('frete')}>
                  Frete contratado <span className={chipCount(doc === 'frete')}>{fretes?.length ?? 0}</span>
                </Button>
              )}
            </Inline>

            {doc === 'frete' ? (
              <Fretes fretes={fretes ?? []} podeBuscar={podeCriar} buscando={buscando} onBuscar={buscar} />
            ) : doc === 'mdfe' ? (
              (mdfes?.length ?? 0) === 0 ? (
                <EmptyState title="Nenhum MDF-e ainda" description="Monte o manifesto com as NF-e da carga que sai para fora do município." />
              ) : (
                <div className="fx-table" data-contract="lista-mdfe"><table>
                  <thead><tr><th>Nº · série</th><th>Percurso</th><th>Veículo · condutor</th><th>Notas</th><th>Peso bruto</th><th>Situação</th>{funcoes.includes('mdfe') && <th>Ações</th>}</tr></thead>
                  <tbody>{mdfes!.map((m) => (
                    <tr key={m.id}>
                      <td><b>{numSerie(m.numero, m.serie)}</b><div><small>criado {dia(m.criado_em)}</small></div></td>
                      <td><b>{m.uf_ini} → {m.uf_fim}</b><div>sai de {m.municipio}</div></td>
                      <td><b className="fx-mono">{m.placa}</b><div>{m.condutor}</div></td>
                      <td className="fx-mono">{m.notas}</td>
                      <td className="fx-mono">{kg(m.peso)}</td>
                      <td><Situacao status={m.status} />{m.motivo && <div><small>{m.motivo}</small></div>}</td>
                      {funcoes.includes('mdfe') && (
                        <td><TransporteAcoes podeAgir={podeCriar} producao={producao}
                          doc={{ id: m.id, tipo: 'mdfe', nome: `MDF-e ${m.numero ?? 'sem número'}`, status: m.status, arquivo: !!m.arquivo, cidadeFim: m.cidade_fim, ufFim: m.uf_fim }} /></td>
                      )}
                    </tr>))}</tbody>
                </table></div>
              )
            ) : (
              <>
                {(ctes?.length ?? 0) === 0 ? (
                  <EmptyState title="Nenhum CT-e ainda" description="CT-e é para quem presta o transporte para terceiros." />
                ) : (
                  <div className="fx-table" data-contract="lista-cte"><table>
                    <thead><tr><th>Nº · série</th><th>Tomador</th><th>Remetente → destinatário</th><th>Frete</th><th>Situação</th>{funcoes.includes('cte') && <th>Ações</th>}</tr></thead>
                    <tbody>{ctes!.map((c) => (
                      <tr key={c.id}>
                        <td><b>{numSerie(c.numero, c.serie)}</b><div><small>criado {dia(c.criado_em)}</small></div></td>
                        <td>{TOMADOR[c.tomador] ?? c.tomador}</td>
                        <td><b>{c.remetente} → {c.destinatario}</b><div>{c.percurso}</div></td>
                        <td className="fx-mono">{c.valor == null ? '—' : reais(c.valor)}</td>
                        <td><Situacao status={c.status} />{c.motivo && <div><small>{c.motivo}</small></div>}</td>
                        {funcoes.includes('cte') && (
                          <td><TransporteAcoes podeAgir={podeCriar} producao={producao}
                            doc={{ id: c.id, tipo: 'cte', nome: `CT-e ${c.numero ?? 'sem número'}`, status: c.status, arquivo: !!c.arquivo }} /></td>
                        )}
                      </tr>))}</tbody>
                  </table></div>
                )}
                <p className="mt-2 text-[length:var(--fs-2)] text-[var(--fx-text-dim)]">
                  CT-e é para quem presta o transporte. {funcoes.includes('cte_do_frete') ? 'O frete que a empresa paga está em Frete contratado.' : 'O frete que a empresa paga chega como XML na aba Manifesto DF-e.'}
                </p>
              </>
            )}
          </>
        </Deferred>

        {drawer && <TransporteDrawer tipo={drawer} notas={semMdfe ?? []} cadastro={cadastro} onClose={() => setDrawer(null)} />}
      </FxShell>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
Transporte.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
