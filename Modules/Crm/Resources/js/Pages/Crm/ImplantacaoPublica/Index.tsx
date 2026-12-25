// Rota PÚBLICA sem login: o cliente acompanha a implantação e marca as tarefas dele (US-CRM-110).
// Charter: ./Index.charter.md · Casos: ./Index.casos.md
// Tier 0: a empresa vem do token, nunca da URL (ADR 0093). Não mostra horas, valor, risco nem anotação da equipe.

import { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { AlertTriangle, Check, CheckCircle2, Clock, Rocket } from 'lucide-react';
import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Inline, Stack } from '@/Components/layout';
import { Aulas, type Trilhas } from '../_components/Aulas';

interface Tarefa { id: number; fase: string; titulo: string; de_quem: 'equipe' | 'cliente'; prazo: string | null; feita: boolean; liberada: boolean }
interface Props { token: string; feito: string | null; implantacao: { empresa: string; titulo: string; situacao: string; inicio: string; prazo: string | null; feitas: number; total: number; aulas?: Trilhas; tarefas: Tarefa[] } }

const SITUACAO: Record<string, string> = { andamento: 'Em andamento', pausada: 'Pausada', concluida: 'Concluída', cancelada: 'Cancelada' };

export default function ImplantacaoPublica({ token, implantacao: i, feito }: Props) {
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const [nome, setNome] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const fases = [...new Set(i.tarefas.map((t) => t.fase))];
  const viva = i.situacao === 'andamento';
  const suas = i.tarefas.filter((t) => t.de_quem === 'cliente' && !t.feita && t.liberada);
  const tudoFeito = i.total > 0 && i.feitas === i.total;
  const semNome = nome.trim().length < 3;
  const mandar = (caminho: string) => router.post(`/implantacao/${token}/${caminho}`, { nome }, { preserveScroll: true, onStart: () => setOcupado(true), onFinish: () => setOcupado(false) });
  const pct = i.total ? Math.round((i.feitas * 100) / i.total) : 0;

  return (
    <div className="min-h-screen bg-muted/30 px-4 py-8 text-foreground">
      <Head title={`Implantação · ${i.empresa}`} />
      <main className="mx-auto w-full max-w-2xl" data-contract="implantacao-publica">
        <Stack gap={4}>
          <header className="text-center">
            <span className="mb-3 inline-flex size-12 items-center justify-center rounded-full bg-primary/10 text-primary"><Rocket className="size-6" aria-hidden /></span>
            <p className="m-0 text-sm text-muted-foreground">{i.empresa}</p>
            <h1 className="m-0 text-2xl font-bold [text-wrap:balance]">{i.titulo}</h1>
            <p className="m-0 mt-1 text-sm text-muted-foreground">{SITUACAO[i.situacao] ?? i.situacao} · começou em {i.inicio}{i.prazo ? ` · termina em ${i.prazo}` : ''}</p>
          </header>
          {feito && <Alert><CheckCircle2 /><AlertDescription>{feito}</AlertDescription></Alert>}
          {(errors.geral ?? errors.nome) && <Alert variant="destructive"><AlertTriangle /><AlertDescription>{errors.geral ?? errors.nome}</AlertDescription></Alert>}

          <section className="rounded-lg border bg-card p-5 shadow-sm" data-contract="andamento" aria-label="Andamento">
            <Inline justify="between"><span className="text-sm font-medium">{i.feitas} de {i.total} tarefas feitas</span><span className="text-sm tabular-nums text-muted-foreground">{pct}%</span></Inline>
            <div role="progressbar" aria-label="Andamento" aria-valuemin={0} aria-valuemax={100} aria-valuenow={pct} className="mt-2 h-2 overflow-hidden rounded-full bg-muted"><div className="h-full rounded-full bg-primary" style={{ width: `${pct}%` }} /></div>
          </section>

          {viva && (suas.length > 0 || tudoFeito) && (
            <section className="rounded-lg border border-primary/40 bg-card p-5 shadow-sm" data-contract="sua-vez">
              <Stack gap={4}>
                <h2 className="m-0 text-base font-semibold">{tudoFeito ? 'Tudo feito. Podemos encerrar?' : suas.length === 1 ? 'Uma tarefa espera por você' : `${suas.length} tarefas esperam por você`}</h2>
                <Stack gap={1}><Label htmlFor="nome">Seu nome</Label><Input id="nome" autoComplete="name" maxLength={120} value={nome} onChange={(e) => setNome(e.target.value)} aria-describedby="nome-ajuda" /><p id="nome-ajuda" className="m-0 text-xs text-muted-foreground">Fica registrado quem marcou.</p></Stack>
                {tudoFeito ? <Button size="lg" disabled={ocupado || semNome} onClick={() => mandar('aceitar')}>{ocupado ? 'Enviando…' : 'Está tudo certo, encerrar'}</Button> : (
                  <ul className="m-0 list-none divide-y divide-border p-0">
                    {suas.map((t) => (
                      <Inline asChild key={t.id} justify="between" gap={3} wrap className="py-3"><li>
                        <span className="min-w-0 flex-1"><span className="block text-sm font-medium">{t.titulo}</span>{t.prazo && <span className="text-xs text-muted-foreground">até {t.prazo}</span>}</span>
                        <Button size="sm" className="min-h-11 sm:min-h-0" disabled={ocupado || semNome} aria-label={`Já fiz: ${t.titulo}`} onClick={() => mandar(`tarefas/${t.id}`)}><Check aria-hidden /> Já fiz</Button>
                      </li></Inline>
                    ))}
                  </ul>
                )}
              </Stack>
            </section>
          )}

          <section className="rounded-lg border bg-card p-5 shadow-sm" data-contract="etapas" aria-label="Etapas">
            <Stack gap={5}>
              {fases.map((f) => (
                <div key={f}>
                  <h2 className="m-0 mb-1 text-sm font-semibold">{f}</h2>
                  <ul className="m-0 list-none p-0 text-sm">
                    {i.tarefas.filter((t) => t.fase === f).map((t) => (
                      <Inline asChild key={t.id} align="start" gap={2} className="py-1.5"><li>
                        {t.feita ? <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-success" aria-label="Feita" /> : <Clock className="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-label="A fazer" />}
                        <span className={t.feita ? 'text-muted-foreground' : undefined}>{t.titulo}<span className="block text-xs text-muted-foreground">{t.de_quem === 'cliente' ? 'Você' : i.empresa}{!t.feita && t.prazo ? ` · até ${t.prazo}` : ''}</span></span>
                      </li></Inline>
                    ))}
                  </ul>
                </div>
              ))}
            </Stack>
          </section>

          {(i.aulas ?? []).length > 0 && (
            <section className="rounded-lg border bg-card p-5 shadow-sm" data-contract="aulas-do-cliente" aria-labelledby="aulas-titulo">
              <h2 id="aulas-titulo" className="m-0 mb-3 text-base font-semibold">Aulas e perguntas comuns</h2>
              <Aulas trilhas={i.aulas ?? []} />
            </section>
          )}
        </Stack>
      </main>
    </div>
  );
}
