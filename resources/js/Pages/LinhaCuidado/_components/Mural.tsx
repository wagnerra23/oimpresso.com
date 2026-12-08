// Mural de discussão de caso (US-LC-007 · ADR 0461 D2/D4). A equipe conversa sobre o caso;
// registro sigiloso de profissão fica no módulo dela e não vem para cá.
import { useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';
import { TriangleAlert } from 'lucide-react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import EmptyState from '@/Components/shared/EmptyState';
import { quandoBR } from './tipos';

export interface MensagemMural {
  id: number;
  texto: string;
  autor: string;
  papel: string;
  quando: string;
}

export interface MuralPlano {
  pode_escrever: boolean;
  mensagens: MensagemMural[];
}

const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';

export default function Mural({ planoId, dados }: { planoId: number; dados: MuralPlano }) {
  const form = useForm({ texto: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/linha-cuidado/planos/${planoId}/mural`, { preserveScroll: true, onSuccess: () => form.reset() });
  };
  return (
    <Stack gap={3} className={CARTAO} data-contract="lc-mural" aria-labelledby="lc-mural-titulo" asChild>
      <section>
        <h2 id="lc-mural-titulo" className={ROTULO}>Mural do caso</h2>
        <Inline gap={2} align="start" className="rounded-md border border-warning/30 bg-warning-soft p-2 text-xs text-warning-fg" role="note">
          <TriangleAlert className="size-4 shrink-0" aria-hidden="true" />
          <span>Não copie aqui registro sigiloso (anotação do psicólogo, nota de psiquiatria, compartimento do serviço social). O mural é da equipe inteira.</span>
        </Inline>
        {dados.pode_escrever && (
          <Stack gap={2} asChild>
            <form onSubmit={enviar}>
              <textarea
                aria-label="Mensagem para a equipe"
                className="min-h-16 rounded-md border border-border bg-background p-2 text-sm"
                value={form.data.texto}
                onChange={(e) => form.setData('texto', e.target.value)}
              />
              {form.errors.texto && <p className="text-xs text-destructive">{form.errors.texto}</p>}
              <Button type="submit" size="sm" disabled={form.processing}>Enviar ao mural</Button>
            </form>
          </Stack>
        )}
        {dados.mensagens.length === 0 ? (
          <EmptyState icon="message-square" title="Mural vazio" description="A equipe discute o caso aqui." />
        ) : (
          <Stack gap={2} asChild>
            <ol>
              {dados.mensagens.map((m) => (
                <Stack key={m.id} gap={0} className="text-sm" asChild>
                  <li>
                    <span className="text-xs text-muted-foreground">{m.autor} · {m.papel} · <span className="font-mono tabular-nums">{quandoBR(m.quando)}</span></span>
                    <p className="whitespace-pre-line">{m.texto}</p>
                  </li>
                </Stack>
              ))}
            </ol>
          </Stack>
        )}
      </section>
    </Stack>
  );
}
