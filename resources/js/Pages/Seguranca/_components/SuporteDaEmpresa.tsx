// Quando a equipe do sistema entrou na conta e, se a empresa quiser, o sim antes de cada entrada.
import { fmtDataHoraBr } from '@/Lib/datetime-br';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Label } from '@/Components/ui/label';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { type Regras, type Suporte } from './tipos';

const PRAZOS = [[1, '1 hora'], [4, '4 horas'], [24, '1 dia'], [72, '3 dias']] as const;

interface Props { regras: Regras; suporte: Suporte; agir: (url: string, metodo: 'POST' | 'PUT', corpo: unknown, so: string[]) => Promise<void> }

export function SuporteDaEmpresa({ regras, suporte, agir }: Props) {
  const muda = ['regras', 'suporte'];
  const aberto = regras.suporte_pede_sim && !suporte.fechado;

  return (
    <Stack gap={5} data-contract="seguranca-suporte">
      <Stack gap={2}>
        <Inline gap={2}>
          <Checkbox id="sup-sim" checked={regras.suporte_pede_sim} onCheckedChange={(v) => void agir('/seguranca/regras', 'PUT', { suporte_pede_sim: v === true }, muda)} />
          <Label htmlFor="sup-sim">O suporte só entra depois que eu autorizar</Label>
        </Inline>
        <p className="text-sm text-muted-foreground">
          {regras.suporte_pede_sim
            ? (aberto ? `Liberado até ${fmtDataHoraBr(regras.suporte_liberado_ate)}.` : 'Fechado. Quando pedir ajuda, libere aqui para a equipe conseguir ver o problema.')
            : 'Hoje a equipe de suporte entra quando precisa atender, e cada entrada fica registrada abaixo.'}
        </p>
        {regras.suporte_pede_sim ? (
          <Inline wrap gap={2}>
            {aberto
              ? <Button size="sm" variant="outline" onClick={() => void agir('/seguranca/suporte', 'POST', { horas: 0 }, muda)}>Encerrar agora</Button>
              : PRAZOS.map(([h, t]) => <Button key={h} size="sm" variant="outline" onClick={() => void agir('/seguranca/suporte', 'POST', { horas: h }, muda)}>Liberar por {t}</Button>)}
          </Inline>
        ) : null}
      </Stack>
      {suporte.entradas.length ? (
        <ul className="divide-y divide-border" aria-label="Entradas do suporte">
          {suporte.entradas.map((x) => (
            <Inline asChild key={x.id} wrap justify="between" align="stretch" className="gap-x-4 gap-y-1 py-2.5 text-sm"><li>
              <span><span className="font-medium">{x.quem}</span> {x.o_que.toLowerCase()}{x.como ? ` como ${x.como}` : ''}{x.motivo ? <span className="block text-muted-foreground">{x.motivo}</span> : null}</span>
              <span className="text-muted-foreground">{fmtDataHoraBr(x.quando)}</span>
            </li></Inline>
          ))}
        </ul>
      ) : <EmptyState title="O suporte nunca entrou" description="Quando a equipe entrar na conta, aparece aqui quem foi, quando e por quê." />}
    </Stack>
  );
}
