// Aba "Jornada" do portal (US-FISIO-008; forma do protótipo PacienteJornada.dc.html na US-FISIO-074):
// cabeçalho escuro do nível, missões de hoje, a trilha de níveis e as medalhas. Tudo derivado do
// estado do jogo que o servidor manda (JogoService); nada de ranking nem comparação com outro paciente.
import { cn } from '@/Lib/utils';
import { CartaoJogo } from './Hoje';
import { CartaoConstancia } from './Constancia';
import type { Constancia, Jogo } from './portal';

/** Cinco níveis em volta do atual (ou os primeiros cinco). Só número: os níveis não têm nome no servidor. */
function Trilha({ jogo }: { jogo: Jogo }) {
  const inicio = Math.max(1, jogo.nivel - 2);
  const niveis = Array.from({ length: 5 }, (_, i) => inicio + i);
  const idxAtual = niveis.indexOf(jogo.nivel);
  return (
    <section aria-labelledby="fisio-trilha" className="flex flex-col gap-2">
      <h2 id="fisio-trilha" className="font-semibold">Sua trilha</h2>
      <ol className="relative grid grid-cols-5 py-1" aria-label={`Você está no nível ${jogo.nivel}`}>
        <span className="absolute top-[25px] right-[10%] left-[10%] h-1 rounded-full bg-border" aria-hidden="true" />
        <span className="absolute top-[25px] left-[10%] h-1 rounded-full bg-primary" style={{ width: `${idxAtual * 20}%` }} aria-hidden="true" />
        {niveis.map((n) => {
          const estado = n < jogo.nivel ? 'feito' : n === jogo.nivel ? 'agora' : 'proximo';
          return (
            <li key={n} className="relative flex flex-col items-center gap-1 text-center" aria-current={estado === 'agora' ? 'step' : undefined}>
              <span className={cn(
                'grid place-items-center rounded-full font-mono text-sm font-semibold tabular-nums',
                estado === 'agora' ? 'size-[50px] border-[3px] border-primary bg-card text-primary' : 'mt-[5px] size-10',
                estado === 'feito' && 'bg-primary text-primary-foreground',
                estado === 'proximo' && 'border-2 border-dashed border-border bg-muted text-muted-foreground',
              )}>{n}</span>
              <span className={cn('text-xs leading-tight', estado === 'proximo' ? 'text-muted-foreground' : 'text-foreground')}>
                {estado === 'agora' ? 'Você' : `Nível ${n}`}
              </span>
            </li>
          );
        })}
      </ol>
    </section>
  );
}

export function TelaJornada({ token, jogo, constancia }: { token: string; jogo: Jogo; constancia?: Constancia | null }) {
  return (
    <div className="-mt-6 flex flex-col gap-5" data-contract="fisio-portal-jornada">
      <h1 className="sr-only">Sua jornada</h1>
      <CartaoJogo jogo={jogo} medalhas={constancia ? constancia.medalhas.length : undefined} />
      {constancia
        ? <CartaoConstancia token={token} inicial={constancia} meio={<Trilha jogo={jogo} />} />
        : (
          <>
            <p className="rounded-lg border border-dashed border-border p-3 text-sm text-muted-foreground">As missões e as medalhas aparecem quando seu programa começar.</p>
            <Trilha jogo={jogo} />
          </>
        )}
    </div>
  );
}
