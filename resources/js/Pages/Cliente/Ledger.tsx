// W1-B3 Cliente/Ledger — extrato financeiro Inertia/React (MWART F3).
// Divergence ADR 0149: tabela financeira densa diferente do Index card layout.
// Backend: ContactController::getLedger() — Inertia::render dual via config('mwart.cliente_ledger.enabled')

import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { ArrowLeft, Download, Filter, Mail, Printer } from 'lucide-react';
import { Grid, Inline, Stack } from '@/Components/layout';
import { PageHeader } from '@/Components/PageHeader';
import EmptyState from '@/Components/shared/EmptyState';
import KpiCard from '@/Components/shared/KpiCard';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { baixarPlanilha } from '@/Lib/planilha';
import EnviarExtratoEmail from './_components/EnviarExtratoEmail';

interface LedgerLine {
  date: string | null;
  ref_no: string;
  description: string;
  debit: number;
  credit: number;
  /** Saldo depois da linha (no Resumido, o que falta no documento): positivo = em aberto (UC-CLED-08). */
  balance: number;
  location: string;
  payment_method: string | null;
  doc_type: string;
}

interface ContactSummary {
  id: number;
  name: string;
  tax_number_masked: string | null;
  mobile: string | null;
  email: string | null;
  type: string;
  opening_balance: number;
  current_balance: number;
}

interface ClienteLedgerPageProps {
  contact: ContactSummary;
  ledger: {
    lines: LedgerLine[];
    total_debit: number;
    total_credit: number;
    balance: number;
  };
  filters: {
    start_date: string | null;
    end_date: string | null;
    format: string | null;
    location_id: number | null;
  };
  locations: Array<{ id: number; name: string }>;
}

const formatBRL = (value: number) =>
  new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(value);

const formatDate = (iso: string | null) => {
  if (!iso) return '—';
  // Data sem hora vira meia-noite daqui; sem isto o fuso mostrava o dia anterior.
  const d = new Date(/^\d{4}-\d{2}-\d{2}$/.test(iso) ? `${iso}T00:00:00` : iso);
  if (Number.isNaN(d.getTime())) return iso;
  return new Intl.DateTimeFormat('pt-BR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
  }).format(d);
};

const decimal = (v: number) => v.toFixed(2).replace('.', ',');

function situacaoDoSaldo(saldo: number, fornecedor: boolean): string {
  if (saldo === 0) return 'Conta zerada';
  if (fornecedor) return saldo > 0 ? 'A pagar ao fornecedor' : 'Crédito com o fornecedor';
  return saldo > 0 ? 'O cliente deve' : 'Crédito a favor do cliente';
}

export default function ClienteLedger(props: ClienteLedgerPageProps) {
  const { contact, ledger, filters } = props;
  const [startDate, setStartDate] = useState(filters.start_date ?? '');
  const [endDate, setEndDate] = useState(filters.end_date ?? '');
  const [format, setFormat] = useState(filters.format ?? 'format_1');
  const [locationId, setLocationId] = useState(filters.location_id ? String(filters.location_id) : '');
  // UC-CIDX-12 — o envio por e-mail mora aqui desde 2026-12-16 (o Extrato da gaveta virou resumo).
  const [emailModal, setEmailModal] = useState(false);

  const filtros = () => ({
    contact_id: String(contact.id),
    ...(startDate && { start_date: startDate }),
    ...(endDate && { end_date: endDate }),
    ...(format && { format }),
    ...(locationId && { location_id: locationId }),
  });

  const [aplicando, setAplicando] = useState(false);
  const applyFilters = () =>
    router.get('/contacts/ledger', filtros(), {
      only: ['ledger', 'contact', 'filters'],
      preserveState: true,
      preserveScroll: true,
      onStart: () => setAplicando(true),
      onFinish: () => setAplicando(false),
    });

  const printPdf = () =>
    window.open(`/contacts/ledger?${new URLSearchParams({ ...filtros(), action: 'pdf' }).toString()}`, '_blank');

  const baixar = () =>
    baixarPlanilha(`Extrato ${contact.name}`, [
      {
        titulo: `Extrato: ${contact.name}`,
        colunas: ['Data', 'Documento', 'Descrição', 'Local', 'Débito', 'Crédito', 'Saldo'],
        linhas: ledger.lines.map((l) => [
          formatDate(l.date), l.ref_no, l.description, l.location,
          l.debit > 0 ? decimal(l.debit) : '', l.credit > 0 ? decimal(l.credit) : '', decimal(l.balance),
        ]),
      },
    ]);

  return (
    <>
      <Head title={`Extrato de ${contact.name}`} />
      <PageHeader
        title={`Extrato — ${contact.name}`}
        subtitle={contact.tax_number_masked ?? 'Documento não informado'}
        actions={
          <Inline gap={2} wrap>
            <Button variant="outline" size="sm" asChild>
              <a href={`/contacts/${contact.id}`}>
                <ArrowLeft className="mr-1.5 h-4 w-4" />
                Voltar para detalhe
              </a>
            </Button>
            <Button variant="outline" size="sm" onClick={printPdf}>
              <Printer className="mr-1.5 h-4 w-4" />
              PDF
            </Button>
            <Button variant="outline" size="sm" onClick={baixar} disabled={ledger.lines.length === 0}>
              <Download className="mr-1.5 h-4 w-4" />
              Excel
            </Button>
            <Button size="sm" onClick={() => setEmailModal(true)} data-testid="ledger-page-email-btn">
              <Mail className="mr-1.5 h-4 w-4" />
              Enviar por e-mail
            </Button>
          </Inline>
        }
      />

      <Stack gap={4} className="max-w-7xl px-6 pb-16 pt-4">
        <Grid fit="sm" gap={3}>
          <KpiCard label="Total débitos" value={formatBRL(ledger.total_debit)} />
          <KpiCard label="Total créditos" value={formatBRL(ledger.total_credit)} />
          <KpiCard
            label="Saldo atual"
            value={formatBRL(Math.abs(ledger.balance))}
            description={situacaoDoSaldo(ledger.balance, contact.type === 'supplier')}
            tone={ledger.balance > 0 ? 'danger' : 'default'}
          />
        </Grid>

        <div className="rounded-lg border border-border bg-card p-4">
          <div className="flex flex-wrap items-end gap-3">
            <div className="flex-1 min-w-[140px]">
              <label htmlFor="extrato-de" className="text-xs font-medium text-muted-foreground mb-1.5 block">Data inicial</label>
              <Input id="extrato-de" type="date" value={startDate} onChange={(e) => setStartDate(e.target.value)} />
            </div>
            <div className="flex-1 min-w-[140px]">
              <label htmlFor="extrato-ate" className="text-xs font-medium text-muted-foreground mb-1.5 block">Data final</label>
              <Input id="extrato-ate" type="date" value={endDate} onChange={(e) => setEndDate(e.target.value)} />
            </div>
            <div className="flex-1 min-w-[160px]">
              <span className="text-xs font-medium text-muted-foreground mb-1.5 block">Formato</span>
              <Select value={format} onValueChange={setFormat}>
                <SelectTrigger className="w-full" aria-label="Formato">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="format_1">Padrão</SelectItem>
                  <SelectItem value="format_2">Resumido</SelectItem>
                  <SelectItem value="format_3">Detalhado por linha</SelectItem>
                </SelectContent>
              </Select>
            </div>
            {props.locations.length > 0 && (
              <div className="flex-1 min-w-[160px]">
                <span className="text-xs font-medium text-muted-foreground mb-1.5 block">Local</span>
                <Select value={locationId || '__none__'} onValueChange={(v) => setLocationId(v === '__none__' ? '' : v)}>
                  <SelectTrigger className="w-full" aria-label="Local">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="__none__">Todos</SelectItem>
                    {props.locations.map((l) => (
                      <SelectItem key={l.id} value={String(l.id)}>{l.name}</SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
            )}
            <Button variant="outline" onClick={applyFilters} disabled={aplicando}>
              <Filter className="mr-1.5 h-4 w-4" />
              {aplicando ? 'Aplicando…' : 'Aplicar'}
            </Button>
          </div>
        </div>

        {ledger.lines.length === 0 ? (
          <EmptyState
            icon="file-text"
            title="Nenhum lançamento no período selecionado"
            description="Mude as datas ou o local para ver outros lançamentos."
          />
        ) : (
          <div className="overflow-x-auto rounded-lg border border-border bg-card">
            <table className="w-full text-sm">
              <thead className="bg-muted/50">
                <tr className="border-b border-border">
                  <Th>Data</Th>
                  <Th>Documento</Th>
                  <Th>Descrição</Th>
                  <Th>Local</Th>
                  <Th className="text-right">Débito</Th>
                  <Th className="text-right">Crédito</Th>
                  <Th className="text-right">Saldo</Th>
                </tr>
              </thead>
              <tbody>
                {ledger.lines.map((line, i) => (
                  <tr key={i} className="border-b border-border hover:bg-muted/40">
                    <td className="px-4 py-2.5 whitespace-nowrap tabular-nums text-muted-foreground">{formatDate(line.date)}</td>
                    <td className="px-4 py-2.5 font-medium text-foreground">{line.ref_no || '—'}</td>
                    <td className="px-4 py-2.5 text-foreground">{line.description}</td>
                    <td className="px-4 py-2.5 text-muted-foreground">{line.location || '—'}</td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap tabular-nums text-destructive">
                      {line.debit > 0 ? formatBRL(line.debit) : '—'}
                    </td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap tabular-nums text-success">
                      {line.credit > 0 ? formatBRL(line.credit) : '—'}
                    </td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap tabular-nums font-medium text-foreground">
                      {formatBRL(line.balance)}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Stack>
      {emailModal && (
        <EnviarExtratoEmail
          contactId={contact.id}
          contactName={contact.name}
          emailInicial={contact.email}
          filtros={{ startDate, endDate, format, locationId }}
          onClose={() => setEmailModal(false)}
        />
      )}
    </>
  );
}

ClienteLedger.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

function Th({ children, className = '' }: { children: ReactNode; className?: string }) {
  return (
    <th
      className={
        'text-left px-4 py-2.5 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground ' +
        className
      }
    >
      {children}
    </th>
  );
}
