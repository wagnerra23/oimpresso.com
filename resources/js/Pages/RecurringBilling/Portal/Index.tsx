// A página do cliente da mensalidade (US-RB-074): pública, por link assinado, sem login e sem a casca do sistema.
// Charter: ./Index.charter.md · Casos: ./Index.casos.md
// Mostra só o que é do cliente. A única coisa que ele muda é a forma de pagamento das próximas faturas.

import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Container, Inline, Stack } from '@/Components/layout';
import { dia, centavosEmReais } from '../_components/contrato';

interface Contrato { id: number; plano: string; centavos: number; ciclo: string | null; proxima: string | null; licencas: number | null; forma: string; pausado: boolean; ate: string | null }
interface Fatura { id: number; numero: string; vencimento: string; centavos: number; situacao: 'aberta' | 'vencida' | 'paga'; linhas: Array<{ descricao: string; centavos: number }>; boleto: { pdf: string | null; linha: string | null } | null; nota: { numero: string | null; pdf: string | null } | null }
type Props = { valido: false } | { valido: true; empresa: string; cliente: string; formas: Record<string, string>; acao: string; contratos: Contrato[]; faturas: Fatura[] };

const COR = { aberta: 'border-primary/25 bg-primary/10 text-primary', vencida: 'border-destructive/25 bg-destructive-soft text-destructive-fg', paga: 'border-border bg-muted text-muted-foreground' } as const;
const ROTULO = { aberta: 'a vencer', vencida: 'vencida', paga: 'paga' } as const;

function Forma({ c, formas, acao }: { c: Contrato; formas: Record<string, string>; acao: string }) {
  const [forma, setForma] = useState(c.forma);
  const [busy, setBusy] = useState(false);
  return (
    <Inline gap={2} align="end" className="flex-wrap">
      <div className="w-40">
        <Label htmlFor={`forma-${c.id}`} className="text-xs">Forma de pagamento</Label>
        <Select value={forma} onValueChange={setForma} disabled={busy}>
          <SelectTrigger variant="shadcn" id={`forma-${c.id}`} className="w-full"><SelectValue /></SelectTrigger>
          <SelectContent>{Object.entries(formas).map(([v, r]) => <SelectItem key={v} value={v}>{r}</SelectItem>)}</SelectContent>
        </Select>
      </div>
      {forma !== c.forma && (
        <Button disabled={busy} onClick={() => router.post(acao, { contrato: c.id, forma }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>
          {busy ? 'Trocando…' : 'Trocar'}
        </Button>
      )}
    </Inline>
  );
}

function Boleto({ b }: { b: NonNullable<Fatura['boleto']> }) {
  const [copiado, setCopiado] = useState(false);
  return (
    <Inline gap={3} className="flex-wrap text-sm">
      {b.pdf && <a href={b.pdf} target="_blank" rel="noopener noreferrer" className="text-primary underline">Abrir boleto</a>}
      {b.linha && (
        <button type="button" className="text-primary underline" onClick={() => { void navigator.clipboard?.writeText(b.linha!).then(() => setCopiado(true), () => setCopiado(false)); }}>
          {copiado ? 'Código copiado' : 'Copiar código do boleto'}
        </button>
      )}
    </Inline>
  );
}

export default function PortalDaMensalidade(props: Props) {
  const { flash, errors } = usePage<{ flash?: { success?: string | null }; errors?: Record<string, string> }>().props;

  if (!props.valido) {
    return (
      <main className="min-h-screen bg-muted p-4">
        <Head title="Mensalidade" />
        <Container size="sm">
          <div className="mt-10 rounded-lg bg-card p-6 text-center shadow-sm ring-1 ring-border">
            <h1 className="text-lg font-semibold text-foreground">Este link não vale mais</h1>
            <p className="mt-2 text-sm text-muted-foreground">Peça um link novo para a empresa que te atende.</p>
          </div>
        </Container>
      </main>
    );
  }

  return (
    <main className="min-h-screen bg-muted p-4">
      <Head title={`Mensalidade · ${props.empresa}`} />
      <Container size="sm">
        <Stack gap={4}>
          <header className="pt-4">
            <p className="text-sm text-muted-foreground">{props.empresa}</p>
            <h1 className="text-xl font-semibold text-foreground">{props.cliente}</h1>
          </header>
          {flash?.success && <p role="status" className="rounded-md bg-success-soft px-3 py-2 text-sm text-success-fg">{flash.success}</p>}
          {errors?.forma && <p role="alert" className="rounded-md bg-destructive-soft px-3 py-2 text-sm text-destructive-fg">{errors.forma}</p>}

          {props.contratos.map((c) => (
            <section key={c.id} aria-label={c.plano} className="rounded-lg bg-card p-4 shadow-sm ring-1 ring-border">
              <Stack gap={3}>
                <div>
                  <h2 className="font-semibold text-foreground">{c.plano}</h2>
                  <p className="text-sm text-muted-foreground">
                    {centavosEmReais(c.centavos)}{c.ciclo ? `, ${c.ciclo}` : ''}{c.licencas ? `, ${c.licencas} ${c.licencas === 1 ? 'licença' : 'licenças'}` : ''}
                    {c.ate ? `. Termina em ${dia(c.ate)}.` : c.pausado ? '. Pausado.' : c.proxima ? `. Próxima cobrança em ${dia(c.proxima)}.` : ''}
                  </p>
                </div>
                <Forma key={c.forma} c={c} formas={props.formas} acao={props.acao} />
              </Stack>
            </section>
          ))}

          <section aria-label="Faturas" className="rounded-lg bg-card p-4 shadow-sm ring-1 ring-border">
            <h2 className="mb-2 font-semibold text-foreground">Faturas</h2>
            {props.faturas.length === 0 && <p className="text-sm text-muted-foreground">Nenhuma fatura ainda.</p>}
            <ul className="divide-y divide-border">
              {props.faturas.map((f) => (
                <li key={f.id} className="py-3">
                  <Inline gap={3} className="justify-between">
                    <div>
                      <div className="text-sm text-foreground">Vence em {dia(f.vencimento)}</div>
                      <div className="text-xs text-muted-foreground">{f.numero}</div>
                    </div>
                    <div className="text-right">
                      <div className="font-mono text-sm tabular-nums text-foreground">{centavosEmReais(f.centavos)}</div>
                      <span className={`inline-block rounded-full border px-2 py-0.5 text-[11px] font-medium ${COR[f.situacao]}`}>{ROTULO[f.situacao]}</span>
                    </div>
                  </Inline>
                  {f.linhas.length > 0 && (
                    <ul className="mt-1 text-xs text-muted-foreground">
                      {f.linhas.map((l, i) => <li key={i}>{l.descricao}: {centavosEmReais(l.centavos)}</li>)}
                    </ul>
                  )}
                  {f.nota && (
                    <p className="mt-1 text-sm text-muted-foreground">
                      {f.nota.pdf ? <a href={f.nota.pdf} target="_blank" rel="noopener noreferrer" className="text-primary underline">Nota fiscal {f.nota.numero}</a> : `Nota fiscal ${f.nota.numero ?? 'emitida'}`}
                    </p>
                  )}
                  {f.situacao !== 'paga' && f.boleto && <div className="mt-2"><Boleto b={f.boleto} /></div>}
                </li>
              ))}
            </ul>
          </section>
        </Stack>
      </Container>
    </main>
  );
}
