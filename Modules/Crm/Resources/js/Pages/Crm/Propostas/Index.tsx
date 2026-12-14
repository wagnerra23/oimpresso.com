// @memcofre
//   tela: /crm/proposals
//   module: Crm
//   stories: thread Crm/14 (ProposalController@index · Blade → Inertia, detalhe em drawer)
//   permissao: crm_module (assinatura); Mandar exige crm.access_proposal
//
// Lista de propostas enviadas. Charter: ./Index.charter.md · Casos: ./Index.casos.md
// Âncora de design: prototipo-ui/cowork/Wagner/crm-blade-telas.jsx → Propostas()
// Contrato: governance/design/contracts/crm-propostas.contract.json
//
// Atrás da flag useV2CrmPropostas (default OFF). "Mandar" e "Modelo de proposta" levam às telas
// Blade do ProposalTemplateController; `?classico=1` devolve a lista Blade.
//
// Onda F de usabilidade (2026-12-14): molde de Leads (CrmCartao com contador, busca de 190px na barra,
// Confortável/Compacto no Segmented), gaveta CrmGaveta do CRM, "Cópia / Cópia
// oculta" no lugar de Cc/Bcc, estado vazio que diz o próximo passo e carga adiada com "Tentar de novo".
//
// Onda F-backend (2026-12-14, UC-CRMPRO-09): "Reenviar proposta" na gaveta, para quem tem crm.access_proposal.

import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { useState, type ReactNode } from 'react';
import { Send } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import { Segmented } from '@/Components/ui/segmented';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import CrmCabecalho from '../_components/CrmCabecalho';
import { CRM_BOTAO, CrmBusca, CrmCartao, CrmGaveta, CrmLimparFiltros, CrmMini, CrmSecao } from '../_components/CrmBlocos';
import DataTable, { type PaginatorShape } from '@/Components/shared/DataTable';
import { crmJson } from '../_components/crmJson';

const ROTA = '/crm/proposals';
const MODELO = '/crm/proposal-template';
const MANDAR = '/crm/send-proposal';

interface Proposta {
  id: number; contato: string | null; assunto: string | null; enviado_por: string | null;
  data: string | null; anexos: number;
}
interface Detalhe extends Proposta {
  cc: string | null; bcc: string | null; corpo: string; arquivos: { nome: string; url: string }[];
}
type Filtros = Record<string, string | undefined>;
interface Props {
  filtros: Filtros;
  pode_enviar: boolean;
  pode_reenviar?: boolean;
  propostas?: PaginatorShape<Proposta>;
  proposta?: Detalhe | null;
}

function verProposta(filtros: Filtros, id: number | null) {
  router.get(ROTA, id ? { ...filtros, proposta: String(id) } : filtros, {
    only: ['proposta'], preserveState: true, preserveScroll: true, replace: true,
  });
}

export default function PropostasIndex({ filtros, pode_enviar, pode_reenviar = false, propostas, proposta }: Props) {
  const [compacta, setCompacta] = useState(false);
  const [reenviando, setReenviando] = useState(false);
  const [aviso, setAviso] = useState<{ ok: boolean; texto: string } | null>(null);

  // Reenviar da gaveta (onda F-backend, UC-CRMPRO-09): POST /crm/proposals/{id}/reenviar, mesmo canal do envio.
  async function reenviar(id: number) {
    setReenviando(true);
    setAviso(null);
    const r = await crmJson(`${ROTA}/${id}/reenviar`, 'POST');
    setReenviando(false);
    setAviso({ ok: r.ok, texto: r.msg ?? (r.ok ? 'Proposta reenviada.' : 'Não foi possível reenviar a proposta. Tente de novo.') });
  }

  const colunas: ColumnDef<Proposta>[] = [
    texto('Contato', (r) => r.contato, 220),
    texto('Assunto', (r) => r.assunto, 340),
    texto('Enviado por', (r) => r.enviado_por, 160),
    texto('Data', (r) => r.data, 160, true),
    { ...texto('Anexos', (r) => String(r.anexos), 100, true), meta: { width: 100, mono: true, align: 'right' } },
    {
      id: 'Ação', header: 'Ação', meta: { width: 120 },
      cell: ({ row }) => (
        <Button variant="outline" size="sm" className={CRM_BOTAO} aria-label={`Ver proposta ${row.original.assunto ?? ''}`.trim()}
          onClick={(e) => { e.stopPropagation(); verProposta(filtros, row.original.id); }}>
          Ver proposta
        </Button>
      ),
    },
  ];

  return (
    <div className="flex flex-col">
      <CrmCabecalho aba="Propostas" />

      {/* Corpo = `.pb-body` do protótipo, o mesmo de Leads e Acompanhamentos. */}
      <div className="flex flex-col gap-3.5 px-6 pt-4 pb-7" data-contract="crm-corpo">
        <CrmCartao
          data-contract="crm-propostas"
          titulo="Propostas"
          nota={propostas ? `${propostas.data.length} de ${propostas.total}` : null}
          semPadding
        >
          <div className="flex flex-col gap-3 p-3">
            <div className="flex flex-wrap items-center gap-2" data-contract="crm-toolbar">
              <CrmBusca rota={ROTA} filtros={filtros} placeholder="Buscar por contato ou assunto" />
              <div className="ml-auto flex flex-wrap items-center gap-2">
                {/* O contrato `crm-propostas` lê "Confortável/Compacto" no arquivo da tela (como em Leads). */}
                <Segmented
                  aria-label="Densidade da tabela"
                  value={compacta ? 'comp' : 'conf'}
                  onValueChange={(v) => v && setCompacta(v === 'comp')}
                  options={[{ value: 'conf', label: 'Confortável' }, { value: 'comp', label: 'Compacto' }]}
                />
                <Button asChild variant="outline" size="sm" className={CRM_BOTAO}><a href={MODELO}>Modelo de proposta</a></Button>
                {pode_enviar ? <Button asChild size="sm" className={CRM_BOTAO}><a href={MANDAR}><Send /> Mandar</a></Button> : null}
              </div>
            </div>

            <DeferredComErro data="propostas" titulo="Não foi possível carregar as propostas." fallback={<Skeleton className="h-64 w-full" />}>
              {propostas ? (
                <>
                  <DataTable<Proposta>
                    caption="Propostas"
                    columns={colunas}
                    data={propostas.data}
                    pagination={propostas}
                    endpoint={ROTA}
                    filters={filtros}
                    showSearch={false}
                    emptyMessage={filtros.q
                      ? 'Nenhuma proposta com essa busca'
                      : pode_enviar
                        ? 'Nenhuma proposta enviada. Use Mandar para enviar a primeira a partir do modelo.'
                        : 'Nenhuma proposta enviada ainda.'}
                    rowKey={(r) => r.id}
                    onRowClick={(r) => verProposta(filtros, r.id)}
                    density={compacta ? 'grid' : 'grid-relaxed'}
                    zebra={false}
                    tableWrapperClassName="overflow-hidden rounded-md border border-border"
                  />
                  {propostas.data.length === 0 ? <CrmLimparFiltros rota={ROTA} filtros={filtros} campos={['q']} /> : null}
                </>
              ) : null}
            </DeferredComErro>
          </div>
        </CrmCartao>
      </div>

      {proposta ? (
        <CrmGaveta
          onFechar={() => verProposta(filtros, null)}
          titulo={proposta.assunto || '—'}
          subtitulo={[proposta.contato, proposta.enviado_por, proposta.data].filter(Boolean).join(' · ') || '—'}
          rodape={<>
            <Button variant="outline" onClick={() => { setAviso(null); verProposta(filtros, null); }}>Fechar</Button>
            {pode_reenviar ? (
              <Button onClick={() => reenviar(proposta.id)} disabled={reenviando}>{reenviando ? 'Reenviando…' : 'Reenviar proposta'}</Button>
            ) : null}
          </>}
        >
          {aviso ? <p role={aviso.ok ? 'status' : 'alert'} className={`px-[18px] pb-2 text-xs ${aviso.ok ? 'text-success' : 'text-destructive'}`}>{aviso.texto}</p> : null}
          <CrmSecao titulo="Destinatários">
            <CrmMini linhas={[
              ['Enviado para', proposta.contato || '—'], ['Cópia', proposta.cc || '—'], ['Cópia oculta', proposta.bcc || '—'],
            ]} />
          </CrmSecao>
          <CrmSecao titulo="Corpo do e-mail">
            <p className="m-0 whitespace-pre-line">{proposta.corpo || '—'}</p>
          </CrmSecao>
          <CrmSecao titulo="Anexos">
            {proposta.arquivos.length ? (
              <ul className="m-0 flex list-none flex-col gap-1 p-0">
                {proposta.arquivos.map((a) => (
                  <li key={a.url}><a className="underline underline-offset-2" href={a.url} target="_blank" rel="noreferrer">{a.nome}</a></li>
                ))}
              </ul>
            ) : <p className="m-0" style={{ color: 'var(--text-mute)' }}>Sem anexos</p>}
          </CrmSecao>
        </CrmGaveta>
      ) : null}
    </div>
  );
}

const texto = (header: string, acc: (r: Proposta) => ReactNode, width = 150, mono = false): ColumnDef<Proposta> => ({
  id: header, header, cell: ({ row }) => acc(row.original) || '—', meta: { width, mono },
});

PropostasIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
