// @memcofre
//   tela: /fiscal/nfse
//   module: Fiscal
//   status: em-implementacao
//   stories: US-FISCAL-005 (NFS-e sub-página 3 do design KB-9.75)
//   rules: R-FIN-001 (multi-tenant), R-FISCAL-001 (HasBusinessScope)
//   adrs: 0093, 0094, 0101, 0104
//   tests: Modules/Fiscal/Tests/Feature/NfseCockpitMultiTenantTest
//
// Origem: design Cowork fiscal-page.jsx §10 FiscalNFSePage. NFS-e nacional NT 2024-001.

import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Head, router } from '@inertiajs/react';
import { FileText, Search } from 'lucide-react';
import { useState, type ReactNode } from 'react';

import DensidadeToggle from './_components/DensidadeToggle';
import NFSeDrawer, { type NFSeDrawerData, type RecusaDaNfse } from './_components/NFSeDrawer';
import FxShell from './_components/FxShell';
import { chipCount, chipProps } from './_lib/chip-filtro';
import { brl, formatDoc, percentual } from './_lib/fiscal-helpers';
import { useDensidadeFiscal } from './_lib/densidade-fiscal';

import '../../../css/fiscal-cockpit.css';

interface Filters {
  search: string;
  status: 'todas' | 'autorizadas' | 'rejeitadas' | 'processando' | 'canceladas';
  mes: string; // YYYY-MM
}

interface Counts {
  total: number;
  autorizadas: number;
  rejeitadas: number;
  processando: number;
  canceladas: number;
  faturamento: number;
}

interface NfseRow {
  id: number;
  num: string;
  codigoVerificacao: string | null;
  tomador: string;
  documentoTomador: string | null;
  municipio: string | null;
  codServico: string | null;
  aliquotaIss: number;
  valueServico: number;
  valueIss: number;
  status: string;
  errorMsg: string | null;
  /** Só na recusada: o texto e os botões que resolvem (UC-FNFSE-22). */
  recusa?: RecusaDaNfse | null;
  emittedAtIso: string | null;
  when: string | null;
  /** Download do XML da nota; null quando não há XML da nota ou sem `nfse.view`. */
  xmlUrl: string | null;
  /** PDF da nota (link do provedor); null quando o provedor não devolveu PDF. */
  pdfUrl: string | null;
}

interface RowsPayload {
  data: NfseRow[];
  meta: { current_page: number; last_page: number; total: number; per_page: number };
}

interface NfseProps {
  filters: Filters;
  /** O mês inteiro, sem a busca: é o que o cabeçalho resume. */
  counts: Counts;
  /** O que a busca acha em cada situação: é o número dos chips (UC-FNFSE-28). */
  chips?: Counts;
  /** Recusadas de meses anteriores que ainda pedem alguém, do mês mais novo para o mais antigo (UC-FNFSE-24). */
  recusadasAntes?: { mes: string; total: number }[];
  rows?: RowsPayload;
}

const STATUS_LABEL: Record<string, { label: string; tone: 'ok' | 'warn' | 'bad' }> = {
  authorized: { label: 'Autorizada', tone: 'ok' },
  rejected:   { label: 'Rejeitada', tone: 'bad' },
  pending:    { label: 'Pendente',  tone: 'warn' },
  sent:       { label: 'Enviada',   tone: 'warn' },
  cancelled:  { label: 'Cancelada', tone: 'bad' },
};

// Situação da NFS-e (nfse_emissoes.status) → a do drawer.
const DRAWER_STATUS: Record<string, NFSeDrawerData['status']> = {
  authorized: 'autorizada',
  rejected: 'rejeitada',
  pending: 'processando',
  sent: 'processando',
  cancelled: 'cancelada',
};

function paraDrawer(n: NfseRow): NFSeDrawerData {
  return {
    id: n.id,
    num: n.num,
    tomador: n.tomador,
    cnpj: n.documentoTomador,
    cpf: null,
    municipio: n.municipio ?? '',
    iss: n.aliquotaIss,
    codServ: n.codServico ?? '',
    when: n.when ?? '—',
    status: DRAWER_STATUS[n.status] ?? 'processando',
    rejMsg: n.errorMsg,
    recusa: n.recusa,
    value: n.valueServico,
    xmlUrl: n.xmlUrl,
    pdfUrl: n.pdfUrl,
  };
}

/** "2026-12" → "dezembro", ou "dezembro de 2025" quando o ano é outro. */
function nomeDoMes(mes: string, anoDaTela: string): string {
  const [ano, m] = mes.split('-').map(Number);
  const nome = new Date(ano ?? 0, (m ?? 1) - 1, 1).toLocaleDateString('pt-BR', { month: 'long' });
  return String(ano) === anoDaTela ? nome : `${nome} de ${ano}`;
}

export default function Nfse({ filters: initialFilters, counts, chips = counts, recusadasAntes = [], rows }: NfseProps) {
  const deAntes = recusadasAntes.reduce((soma, r) => soma + r.total, 0);
  const [anoDaTela = ''] = initialFilters.mes.split('-');
  const situacao = counts.rejeitadas > 0
    ? `${counts.rejeitadas} ${counts.rejeitadas === 1 ? 'rejeitada' : 'rejeitadas'}`
    : deAntes > 0
      ? `${deAntes} ${deAntes === 1 ? 'recusada' : 'recusadas'} de antes`
      : counts.total === 0 ? 'nenhuma nota no mês' : 'nenhuma recusada';
  const [aberta, setAberta] = useState<NfseRow | null>(null);
  const [filters, setFilters] = useState<Filters>(initialFilters);
  const [density, setDensity] = useDensidadeFiscal();
  const dataRows: NfseRow[] = rows?.data ?? [];

  const apply = (next: Partial<Filters>) => {
    const merged = { ...filters, ...next };
    setFilters(merged);
    router.visit('/fiscal/nfse', {
      data: merged as unknown as Record<string, string>,
      only: ['rows', 'counts', 'chips', 'filters', 'recusadasAntes'],
      preserveState: true,
      preserveScroll: true,
    });
  };

  // Só a lista volta, com os filtros já aplicados (os da URL): texto digitado na busca sem Enter não
  // entra na troca de página. Trocar filtro (`apply`) não manda `page` e volta para a primeira.
  const irParaPagina = (page: number) =>
    router.visit('/fiscal/nfse', {
      data: { ...initialFilters, page } as unknown as Record<string, string | number>,
      only: ['rows'],
      preserveState: true,
    });

  // Campo vazio vale na hora (apagar tudo ou o "x" do campo); texto novo espera o Enter.
  const mudarBusca = (search: string) => {
    if (search === '') apply({ search });
    else setFilters((f) => ({ ...f, search }));
  };

  return (
    <>
      <Head title="Fiscal · NFS-e" />

      <FxShell
        route="nfse"
        title="NFS-e"
        crumb={`Sistema Nacional NT 2024-001 · ${counts.total} no período · ${brl(counts.faturamento)} autorizado`}
        env={situacao}
        envTone={counts.rejeitadas + deAntes > 0 ? 'warn' : 'ok'}
        cheats={[
          { keys: ['1'], label: 'Cockpit' },
          { keys: ['2'], label: 'NF-e' },
        ]}
        actions={
          <Inline gap={2} align="center">
            <Input
              type="month"
              className="w-auto"
              value={filters.mes}
              onChange={(e) => apply({ mes: e.target.value })}
              aria-label="Filtrar competência"
            />
          </Inline>
        }
      >
        {deAntes > 0 && (
          <Inline role="status" gap={2} align="center" wrap data-contract="fiscal-nfse-recusadas-antes" className="mb-3 rounded-lg border border-warning/20 bg-warning-soft px-4 py-3 text-sm text-warning-fg">
            <span>{deAntes === 1 ? '1 nota de serviço recusada antes deste mês ainda não saiu.' : `${deAntes} notas de serviço recusadas antes deste mês ainda não saíram.`}</span>
            {recusadasAntes.map((r) => (
              <Button key={r.mes} type="button" variant="outline" size="sm" className="max-sm:min-h-11" onClick={() => apply({ mes: r.mes, status: 'rejeitadas' })}>
                Ver {r.total === 1 ? 'a' : 'as'} de {nomeDoMes(r.mes, anoDaTela)}
              </Button>
            ))}
          </Inline>
        )}

        {/* Busca numa linha própria e chips na seguinte, como no protótipo (FxNotasPage): antes a
            busca dividia a linha com os 8 controles e os chips quebravam em 2 linhas. */}
        <div className="relative mb-2 max-w-[520px]">
          {/* Espaço da lupa pela utilitária canon `.cw-input-icon-left`, NÃO `pl-*`:
              a Tailwind é layered e perde pro `.cw-input` unlayered (cowork-fields.css). */}
            <Search
              size={13}
              className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground"
            />
            <Input
              type="search"
              className="cw-input-icon-left"
              placeholder="Buscar nº NFS-e, código verificação, ou documento tomador…"
              aria-label="Buscar NFS-e por número, código de verificação ou documento do tomador"
              value={filters.search}
              onChange={(e) => mudarBusca(e.target.value)}
              onKeyDown={(e) => e.key === 'Enter' && apply({ search: filters.search })}
            />
        </div>
        <Inline gap={2} align="center" wrap className="mb-3" data-contract="fiscal-nfse-filters">
          <Button
            type="button"
            {...chipProps(filters.status === 'todas')}
            aria-pressed={filters.status === 'todas'}
            onClick={() => apply({ status: 'todas' })}
          >
            Todas <span className={chipCount(filters.status === 'todas')}>{chips.total}</span>
          </Button>
          <Button
            type="button"
            {...chipProps(filters.status === 'autorizadas')}
            aria-pressed={filters.status === 'autorizadas'}
            onClick={() => apply({ status: 'autorizadas' })}
          >
            Autorizadas <span className={chipCount(filters.status === 'autorizadas')}>{chips.autorizadas}</span>
          </Button>
          <Button
            type="button"
            {...chipProps(filters.status === 'rejeitadas', 'danger')}
            aria-pressed={filters.status === 'rejeitadas'}
            onClick={() => apply({ status: 'rejeitadas' })}
          >
            Rejeitadas <span className={chipCount(filters.status === 'rejeitadas')}>{chips.rejeitadas}</span>
          </Button>
          <Button
            type="button"
            {...chipProps(filters.status === 'processando', 'warn')}
            aria-pressed={filters.status === 'processando'}
            onClick={() => apply({ status: 'processando' })}
          >
            Processando <span className={chipCount(filters.status === 'processando')}>{chips.processando}</span>
          </Button>
          <Button
            type="button"
            {...chipProps(filters.status === 'canceladas')}
            aria-pressed={filters.status === 'canceladas'}
            onClick={() => apply({ status: 'canceladas' })}
          >
            Canceladas <span className={chipCount(filters.status === 'canceladas')}>{chips.canceladas}</span>
          </Button>

          <DensidadeToggle value={density} onChange={setDensity} />
        </Inline>

        {/* Tabela deferred */}
        <Deferred data="rows" fallback={
          <div className="fx-empty">
            <b>Carregando NFS-e…</b>
            <small>Buscando as notas emitidas</small>
          </div>
        }>
          {dataRows.length === 0 ? (
            <div className="fx-empty">
              <FileText size={20} />
              <b>Nenhuma NFS-e encontrada</b>
              <small>Ajuste os filtros ou aguarde primeira emissão deste mês.</small>
            </div>
          ) : (
            <div className={`fx-density-${density}`}>
            {/* Wrapper da densidade: o CSS e `.fx-density-<x> .fx-table tbody td`
                (DESCENDENTE), entao a classe precisa de um ancestral. Mesmo recuo do
                filho de proposito — reindentar o bloco seria diff de whitespace puro.
                Mesma forma do Nfe.tsx, que a mantem por causa de conflito medido. */}
            <div className="fx-table">
              <table>
                <thead>
                  <tr>
                    <th style={{ width: 96 }}>Número</th>
                    <th>Tomador</th>
                    <th style={{ width: 130 }}>Município</th>
                    <th style={{ width: 90 }}>Cód. serviço</th>
                    <th style={{ width: 140 }}>Status</th>
                    <th style={{ width: 120, textAlign: 'right' }}>Valor</th>
                    <th style={{ width: 96 }}>Emissão</th>
                  </tr>
                </thead>
                <tbody>
                  {dataRows.map((n) => {
                    const stMeta = STATUS_LABEL[n.status] ?? { label: n.status, tone: 'warn' as const };
                    return (
                      <tr
                        key={n.id}
                        title={n.recusa?.texto ?? n.errorMsg ?? undefined}
                        className={aberta?.id === n.id ? 'sel' : undefined}
                        tabIndex={0}
                        aria-label={`Abrir NFS-e ${n.num} · ${n.tomador || '—'}`}
                        onClick={() => setAberta(n)}
                        onKeyDown={(e) => {
                          if (e.key !== 'Enter' && e.key !== ' ') return;
                          e.preventDefault();
                          setAberta(n);
                        }}
                      >
                        <td className="fx-mono">
                          <b>{n.num}</b>
                          {n.codigoVerificacao && <small>{n.codigoVerificacao}</small>}
                        </td>
                        <td>
                          <div>{n.tomador}</div>
                          <small>{formatDoc(n.documentoTomador, null)}</small>
                        </td>
                        <td><small>{n.municipio ?? '—'}</small></td>
                        <td className="fx-mono"><small>{n.codServico ?? '—'}</small></td>
                        <td>
                          <span className={`fx-sefaz ${stMeta.tone}`}>
                            <span className="lbl">{stMeta.label}</span>
                          </span>
                          {n.aliquotaIss > 0 && (
                            <small style={{ display: 'block', color: 'var(--fx-text-mute)', marginTop: 2 }}>
                              ISS {percentual(n.aliquotaIss)}
                            </small>
                          )}
                        </td>
                        <td className="fx-mono fx-strong" style={{ textAlign: 'right' }}>
                          {(n.xmlUrl || n.pdfUrl) && (
                            <span className="fx-row-actions" style={{ marginRight: 8 }}>
                              {n.xmlUrl && <a className="fx-row-act" href={n.xmlUrl} title="Baixar XML" onClick={(e) => e.stopPropagation()} onKeyDown={(e) => e.stopPropagation()}>XML</a>}
                              {n.pdfUrl && <a className="fx-row-act" href={n.pdfUrl} target="_blank" rel="noopener noreferrer" title="Abrir PDF" onClick={(e) => e.stopPropagation()} onKeyDown={(e) => e.stopPropagation()}>PDF</a>}
                            </span>
                          )}
                          {brl(n.valueServico)}
                          {n.valueIss > 0 && (
                            <small style={{ display: 'block', color: 'var(--fx-text-mute)' }}>
                              ISS {brl(n.valueIss)}
                            </small>
                          )}
                        </td>
                        <td><small>{n.when ?? '—'}</small></td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
            {/* Mesmo rodapé e mesma copy da NF-e (Nfe.tsx), sem a escolha de tamanho: aqui são sempre 50. */}
            {rows && rows.meta.last_page > 1 && (
              <div className="fx-pager mt-3" data-contract="paginacao-nfse">
                <span>
                  {(rows.meta.current_page - 1) * rows.meta.per_page + 1}–{Math.min(rows.meta.current_page * rows.meta.per_page, rows.meta.total)}
                  {' de '}{rows.meta.total}
                </span>
                <Button
                  type="button"
                  variant="cowork-ghost"
                  disabled={rows.meta.current_page <= 1}
                  onClick={() => irParaPagina(rows.meta.current_page - 1)}
                >Anterior</Button>
                <span className="fx-pager-n">{rows.meta.current_page} / {rows.meta.last_page}</span>
                <Button
                  type="button"
                  variant="cowork-ghost"
                  disabled={rows.meta.current_page >= rows.meta.last_page}
                  onClick={() => irParaPagina(rows.meta.current_page + 1)}
                >Próxima</Button>
              </div>
            )}
            </div>
          )}
        </Deferred>
      </FxShell>
      <NFSeDrawer nota={aberta ? paraDrawer(aberta) : null} onClose={() => setAberta(null)} />
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
Nfse.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
