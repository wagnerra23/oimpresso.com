// Missões do dia, desafio semanal e medalhas do portal (US-FISIO-008 · T-08c · UC-FPP-33, UC-FPP-34;
// forma do protótipo PacienteJornada.dc.html na US-FISIO-074). Tudo vem do servidor
// (JogoService::constancia): o portal só mostra e envia a decisão do desafio.
// Sem ranking e sem moeda. Recusar o desafio não tira nada.
import { Award, Check, Target } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Button } from '@/Components/ui/button';
import { cn } from '@/Lib/utils';
import { enviar, type Constancia } from './portal';

export function CartaoConstancia({ token, inicial, meio }: { token: string; inicial: Constancia; /** Entre o desafio e as medalhas (a trilha, na Jornada). */ meio?: ReactNode }) {
  const [c, setC] = useState<Constancia>(inicial);
  const [enviando, setEnviando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const d = c.desafio;

  async function decidir(aceitar: boolean, meta?: number) {
    setEnviando(true);
    setErro(null);
    const r = await enviar('POST', `/fisio/p/${token}/desafio`, aceitar ? { aceitar, meta } : { aceitar });
    setEnviando(false);
    if (r.status === 200 && r.json.constancia) setC(r.json.constancia as Constancia);
    else setErro('Não deu para registrar sua escolha agora. Tente de novo mais tarde.');
  }

  return (
    <div className="flex flex-col gap-4" data-contract="fisio-portal-constancia">
      <section aria-labelledby="fisio-missoes" className="flex flex-col gap-2">
        <div className="flex items-baseline justify-between">
          <h2 id="fisio-missoes" className="font-semibold">Missões de hoje</h2>
          <span className="text-xs text-muted-foreground">renovam à meia-noite</span>
        </div>
        {c.missoes.length === 0 ? (
          <p className="rounded-lg border border-dashed border-border p-3 text-sm text-muted-foreground">Nenhuma missão hoje. Siga o seu programa no Hoje.</p>
        ) : (
          <ul className="flex flex-col gap-2">
            {c.missoes.map((m) => (
              <li key={m.chave} className="grid min-h-14 grid-cols-[36px_minmax(0,1fr)_auto] items-center gap-2.5 rounded-lg border border-border bg-card px-3 py-2.5">
                <span className={cn('grid size-9 place-items-center rounded-lg', m.cumprida ? 'bg-success-soft text-success-fg' : 'bg-primary/10 text-primary')}>
                  {m.cumprida ? <Check className="size-[18px]" aria-hidden="true" /> : <Target className="size-[18px]" aria-hidden="true" />}
                </span>
                <span className="flex min-w-0 flex-col gap-1">
                  <span className="text-sm font-medium">{m.texto}</span>
                  <span className="h-1.5 overflow-hidden rounded-full bg-muted" aria-hidden="true">
                    <span className={cn('block h-1.5 rounded-full', m.cumprida ? 'w-full bg-success' : 'w-0')} />
                  </span>
                </span>
                <span className={cn('font-mono text-xs font-medium', m.cumprida ? 'text-success-fg' : 'text-muted-foreground')}>
                  {m.cumprida ? 'feito' : 'a fazer'}
                </span>
              </li>
            ))}
          </ul>
        )}
      </section>

      {(d.oferecido || (d.decidido && d.aceito)) && (
        <section aria-label="Desafio da semana" className="flex flex-col gap-2 rounded-lg border border-primary/30 bg-primary/5 p-4" data-contract="fisio-portal-desafio">
          <h2 className="flex items-center gap-2 font-semibold"><Target className="size-4 text-primary" aria-hidden="true" />Desafio da semana</h2>
          {d.oferecido ? (
            <>
              <p className="text-sm text-muted-foreground">Quer combinar uma meta para esta semana? É opcional: não aceitar não tira nada.</p>
              <div className="flex flex-wrap gap-2">
                {d.opcoes.map((n) => (
                  <Button key={n} type="button" variant="outline" className="h-11 rounded-lg" disabled={enviando} onClick={() => decidir(true, n)}>
                    Cumprir <span className="font-mono tabular-nums">{n}</span> {n === 1 ? 'dia' : 'dias'}
                  </Button>
                ))}
                <Button type="button" variant="ghost" className="h-11 rounded-lg" disabled={enviando} onClick={() => decidir(false)}>Agora não</Button>
              </div>
            </>
          ) : (
            <>
              <p className="text-sm">
                {d.pago
                  ? <>Meta cumprida: <span className="font-mono tabular-nums">{d.meta}</span> dias nesta semana.</>
                  : <><span className="font-mono tabular-nums">{d.cumpridos} de {d.meta}</span> dias cumpridos nesta semana.</>}
              </p>
              <span className="h-2 overflow-hidden rounded-full bg-muted" aria-hidden="true">
                <span className="block h-2 rounded-full bg-primary" style={{ width: `${Math.min(100, Math.round((d.cumpridos / Math.max(1, d.meta ?? 1)) * 100))}%` }} />
              </span>
            </>
          )}
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        </section>
      )}

      {meio}

      <section aria-labelledby="fisio-medalhas" className="flex flex-col gap-2">
        <h2 id="fisio-medalhas" className="font-semibold">Medalhas</h2>
        {c.medalhas.length === 0 ? (
          <p className="rounded-lg border border-dashed border-border p-3 text-sm text-muted-foreground">Sua primeira medalha chega com os primeiros dias cumpridos.</p>
        ) : (
          <ul className="grid grid-cols-4 gap-2">
            {c.medalhas.map((m) => (
              <li key={m.codigo} className="flex flex-col items-center gap-1 text-center">
                <span className="grid size-14 place-items-center rounded-full bg-warning text-warning-foreground"><Award className="size-6" aria-hidden="true" /></span>
                <span className="text-xs leading-tight">{m.nome}</span>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}
