// @memcofre tela=/pedir-horario/{token} module=OficinaAuto
// Página pública: o cliente pede um horário. A agenda só muda quando a oficina aceita.
// Contrato em HorarioPublico.charter.md + .casos.md. RUNBOOK: memory/requisitos/OficinaAuto/RUNBOOK-horario-publico.md
import { Head } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Box, Grid, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Segmented } from '@/Components/ui/segmented';
import { Textarea } from '@/Components/ui/textarea';
import { pedir } from './_components/recursos/api';

export interface OficinaDoPedido { oficina: string; de: string; ate: string }

const Campo = ({ id, rotulo, children }: { id: string; rotulo: string; children: React.ReactNode }) => <Stack gap={1}><Label htmlFor={id}>{rotulo}</Label>{children}</Stack>;

export default function HorarioPublico({ pedido }: { pedido: OficinaDoPedido | null }) {
  const [v, setV] = useState({ nome: '', celular: '', placa: '', dia: '', periodo: 'manha', motivo: '' });
  const [erro, setErro] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);
  const [feito, setFeito] = useState(false);
  const mudar = (c: keyof typeof v) => (e: { target: { value: string } }) => setV((a) => ({ ...a, [c]: e.target.value }));

  if (pedido === null || feito) {
    return (
      <Stack align="center" justify="center" className="min-h-screen bg-muted/30 px-4 py-8 text-center">
        <Head title={feito ? 'Pedido enviado' : 'Link inválido · Pedir horário'} />
        <Box role={feito ? 'status' : undefined} className="w-full max-w-md rounded-lg border border-border bg-card p-6">
          <h1 className="text-lg font-semibold text-foreground">{feito ? 'Pedido enviado' : 'Este link não vale mais'}</h1>
          <p className="mt-2 text-sm text-muted-foreground">{feito ? `${pedido?.oficina} vai falar com você para confirmar o horário.` : 'Fale com a oficina para marcar.'}</p>
        </Box>
      </Stack>
    );
  }

  const enviar = async (e: FormEvent) => {
    e.preventDefault();
    if (enviando) return;
    setEnviando(true); setErro(null);
    try { await pedir(window.location.pathname, 'POST', v); setFeito(true); } catch (x) { setErro(x instanceof Error ? x.message : 'Não foi possível enviar.'); } finally { setEnviando(false); }
  };

  return (
    <main className="min-h-screen bg-muted/30 px-4 py-8">
      <Head title={`Pedir horário · ${pedido.oficina}`} />
      <Stack gap={5} className="mx-auto w-full max-w-md">
        <header className="text-center">
          <p className="text-sm text-muted-foreground">{pedido.oficina}</p>
          <h1 className="mt-1 text-2xl font-semibold tracking-tight text-foreground">Pedir um horário</h1>
        </header>
        <Stack asChild gap={4} className="rounded-lg border border-border bg-card p-5">
          <form onSubmit={(e) => void enviar(e)}>
            <Campo id="h-nome" rotulo="Seu nome"><Input id="h-nome" required maxLength={120} autoComplete="name" value={v.nome} onChange={mudar('nome')} /></Campo>
            <Grid cols={2} gap={3}>
              <Campo id="h-cel" rotulo="Celular"><Input id="h-cel" type="tel" required minLength={10} maxLength={20} autoComplete="tel" value={v.celular} onChange={mudar('celular')} /></Campo>
              <Campo id="h-placa" rotulo="Placa"><Input id="h-placa" required maxLength={8} autoCapitalize="characters" className="uppercase" value={v.placa} onChange={mudar('placa')} /></Campo>
            </Grid>
            <Campo id="h-dia" rotulo="Melhor dia"><Input id="h-dia" type="date" required min={pedido.de} max={pedido.ate} value={v.dia} onChange={mudar('dia')} /></Campo>
            <Stack gap={1}>
              <span id="h-periodo" className="text-sm font-medium">Período</span>
              <Segmented aria-labelledby="h-periodo" value={v.periodo} onValueChange={(periodo) => setV((a) => ({ ...a, periodo }))} options={[{ value: 'manha', label: 'Manhã' }, { value: 'tarde', label: 'Tarde' }]} />
            </Stack>
            <Campo id="h-motivo" rotulo="O que o carro precisa"><Textarea id="h-motivo" required rows={3} maxLength={300} value={v.motivo} onChange={mudar('motivo')} placeholder="Revisão, barulho no freio" /></Campo>
            {erro ? <p role="alert" className="text-sm text-destructive-fg">{erro}</p> : null}
            <Button type="submit" size="lg" disabled={enviando}>{enviando ? 'Enviando' : 'Pedir horário'}</Button>
            <p className="text-center text-xs text-muted-foreground">O horário só vale depois que a oficina confirmar.</p>
          </form>
        </Stack>
      </Stack>
    </main>
  );
}
