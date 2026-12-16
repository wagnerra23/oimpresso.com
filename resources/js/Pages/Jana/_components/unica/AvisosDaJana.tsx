// "Avisos da Jana" em Tarefas (UC-JUNICA-45; protótipo jana-tela-unica.html, `mais('avi', …)`). Os avisos são
// os desvios de meta que passaram do corte, na conta de /ia/alertas: a tela só escreve a frase. "Perguntar"
// leva o aviso para a conversa.

import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { formatValue } from '../metaFormat';

export type AvisoDaJana = {
  id: number;
  meta: string;
  unidade: string;
  projetado: number;
  realizado: number;
  desvio_pct: number;
  data_ref: string;
};

const pct = (n: number) => `${Math.abs(n).toFixed(0)}%`;
const dia = (iso: string) => {
  const [a, m, d] = iso.slice(0, 10).split('-');
  return d && m && a ? `${d}/${m}` : iso;
};

export function tituloDoAviso(a: AvisoDaJana): string {
  return `${a.meta} está ${pct(a.desvio_pct)} ${a.desvio_pct < 0 ? 'abaixo' : 'acima'} do previsto`;
}

export default function AvisosDaJana({ avisos, onPerguntar }: { avisos: AvisoDaJana[]; onPerguntar?: (texto: string) => void }) {
  return (
    <ul className="divide-y divide-border" aria-label="Avisos da Jana">
      {avisos.map((a) => {
        const titulo = tituloDoAviso(a);
        return (
          <li key={a.id} className="px-2 py-2 text-sm">
            <Inline justify="between" align="start" gap={3}>
              <span className="min-w-0">
                <strong className="block font-medium">{titulo}</strong>
                <span className="block text-xs text-muted-foreground">
                  Previsto até {dia(a.data_ref)}: {formatValue(a.projetado, a.unidade)} · realizado: {formatValue(a.realizado, a.unidade)}
                </span>
              </span>
              {onPerguntar && (
                <Button size="sm" variant="outline" className="shrink-0" onClick={() => onPerguntar(titulo)} aria-label={`Perguntar: ${titulo}`}>
                  Perguntar
                </Button>
              )}
            </Inline>
          </li>
        );
      })}
    </ul>
  );
}
