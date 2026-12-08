// Trilha educativa de neurociência da dor (US-LC-009 · ADR 0461 D2). Conteúdo educativo, sem
// promessa de tratamento; a equipe vê o progresso e o profissional marca a lição vista com o paciente.
import { router } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { dataBR } from './tipos';

export interface LicaoTrilha {
  codigo: string;
  titulo: string;
  texto: string;
  concluida_em: string | null;
  origem: string | null;
}

export interface TrilhaPlano {
  pode_marcar: boolean;
  licoes: LicaoTrilha[];
}

const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';

export default function Trilha({ planoId, dados }: { planoId: number; dados: TrilhaPlano }) {
  const feitas = dados.licoes.filter((l) => l.concluida_em !== null).length;
  return (
    <Stack gap={3} className={CARTAO} data-contract="lc-trilha" aria-labelledby="lc-trilha-titulo" asChild>
      <section>
        <Inline gap={2} align="center" justify="between">
          <h2 id="lc-trilha-titulo" className={ROTULO}>Trilha de educação em dor</h2>
          <span className="font-mono text-xs tabular-nums text-muted-foreground">{feitas} de {dados.licoes.length} lições</span>
        </Inline>
        <p className="text-xs text-muted-foreground">Conteúdo educativo para o paciente. Não substitui a orientação da equipe.</p>
        <Stack gap={0} divider asChild>
          <ol>
            {dados.licoes.map((l) => (
              <Inline key={l.codigo} gap={2} align="start" justify="between" className="py-2" asChild>
                <li>
                  <Stack gap={0}>
                    <span className="text-sm font-medium">{l.titulo}</span>
                    <span className="text-xs text-muted-foreground">{l.texto}</span>
                  </Stack>
                  {l.concluida_em ? (
                    <Badge variant="success">vista em {dataBR(l.concluida_em.slice(0, 10))}</Badge>
                  ) : dados.pode_marcar ? (
                    <Button size="sm" variant="ghost" onClick={() => router.post(`/linha-cuidado/planos/${planoId}/trilha`, { licao: l.codigo }, { preserveScroll: true, preserveState: true })}>
                      <Check className="size-4" aria-hidden="true" /> Vista
                    </Button>
                  ) : (
                    <Badge variant="neutral">a ver</Badge>
                  )}
                </li>
              </Inline>
            ))}
          </ol>
        </Stack>
      </section>
    </Stack>
  );
}
