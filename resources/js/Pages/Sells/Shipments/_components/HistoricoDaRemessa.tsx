// O histórico da remessa no drawer: quem mudou, quando, de qual status para qual e com que observação.
// Mesma fonte da tabela "Atividades" do modal antigo (activity_log `shipping_edited`).
import { Stack } from '@/Components/layout';
import { fmtDataHoraBr } from '@/Lib/datetime-br';

export interface MudancaDaRemessa {
  id: number;
  quando: string;
  quem: string;
  de: string | null;
  para: string | null;
  nota: string | null;
}

export default function HistoricoDaRemessa({ mudancas }: { mudancas: MudancaDaRemessa[] }) {
  return (
    <Stack asChild gap={2} className="sm:col-span-2">
      <section aria-label="Histórico da remessa">
        <h3 className="text-xs font-medium text-muted-foreground">Histórico</h3>
        {mudancas.length === 0 ? (
          <p className="text-sm text-muted-foreground">Nenhuma mudança registrada.</p>
        ) : (
          <ol className="space-y-2">
            {mudancas.map((m) => (
              <li key={m.id} className="border-l-2 border-border pl-3 text-sm">
                <span className="text-xs text-muted-foreground tabular-nums">{fmtDataHoraBr(m.quando)}{m.quem && ` · ${m.quem}`}</span>
                <p className="break-words">{m.para ? (m.de ? `De ${m.de} para ${m.para}` : `Status: ${m.para}`) : 'Dados da entrega alterados'}{m.nota && `. ${m.nota}`}</p>
              </li>
            ))}
          </ol>
        )}
      </section>
    </Stack>
  );
}
