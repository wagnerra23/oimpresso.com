// Consentimento do paciente e evoluções publicadas para a equipe (US-LC-006 · ADR 0461 D4).
// Aqui só aparece o resumo que o profissional decidiu publicar; o prontuário fica no módulo dele.
import { router, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import EmptyState from '@/Components/shared/EmptyState';
import { quandoBR } from './tipos';

export interface EvolucaoPublicada {
  id: number;
  origem: string;
  titulo: string;
  resumo: string;
  escores: Record<string, number>;
  autor: string;
  papel: string;
  quando: string;
}

export interface CompartilharPlano {
  consentido_em: string | null;
  pode_consentir: boolean;
  pode_publicar: boolean;
  evolucoes: EvolucaoPublicada[];
}

const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';
const OPCOES = { preserveScroll: true, preserveState: true };

function Publicar({ planoId }: { planoId: number }) {
  const form = useForm({ titulo: '', resumo: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/linha-cuidado/planos/${planoId}/evolucoes`, { preserveScroll: true, onSuccess: () => form.reset() });
  };
  return (
    <Stack gap={2} asChild>
      <form onSubmit={enviar}>
        <Label htmlFor="lc-evol-titulo">Publicar para a equipe</Label>
        <Input id="lc-evol-titulo" placeholder="Título" value={form.data.titulo} onChange={(e) => form.setData('titulo', e.target.value)} />
        <textarea
          aria-label="Resumo para a equipe"
          className="min-h-20 rounded-md border border-border bg-background p-2 text-sm"
          placeholder="Só o que a equipe precisa saber. Não copie o registro sigiloso."
          value={form.data.resumo}
          onChange={(e) => form.setData('resumo', e.target.value)}
        />
        {form.errors.resumo && <p className="text-xs text-destructive">{form.errors.resumo}</p>}
        <Button type="submit" size="sm" disabled={form.processing}>Publicar</Button>
      </form>
    </Stack>
  );
}

export default function Compartilhar({ planoId, dados }: { planoId: number; dados: CompartilharPlano }) {
  const base = `/linha-cuidado/planos/${planoId}/consentimento`;
  return (
    <Stack gap={3} className={CARTAO} data-contract="lc-evolucoes" aria-labelledby="lc-evolucoes-titulo" asChild>
      <section>
        <Inline gap={2} align="center" justify="between" wrap>
          <h2 id="lc-evolucoes-titulo" className={ROTULO}>Linha do tempo da equipe</h2>
          {dados.consentido_em ? (
            <Inline gap={2} align="center">
              <Badge variant="success">consentimento desde {quandoBR(dados.consentido_em)}</Badge>
              {dados.pode_consentir && <Button size="sm" variant="ghost" onClick={() => router.post(`${base}/revogacao`, {}, OPCOES)}>Revogar</Button>}
            </Inline>
          ) : dados.pode_consentir ? (
            <Button size="sm" variant="outline" onClick={() => router.post(base, { confirmo: true }, OPCOES)}>Registrar consentimento do paciente</Button>
          ) : (
            <Badge variant="warning">sem consentimento</Badge>
          )}
        </Inline>
        {!dados.consentido_em && <p className="text-xs text-muted-foreground">Sem o consentimento do paciente nada é compartilhado com a equipe (LGPD).</p>}
        {dados.pode_publicar && <Publicar planoId={planoId} />}
        {dados.evolucoes.length === 0 ? (
          <EmptyState icon="clipboard-list" title="Nada publicado ainda" description="Cada profissional publica aqui o resumo que a equipe deve ver." />
        ) : (
          <Stack gap={3} asChild>
            <ol>
              {dados.evolucoes.map((e) => (
                <Stack key={e.id} gap={1} className="border-l-2 border-border pl-3" asChild>
                  <li>
                    <span className="text-sm font-medium">{e.titulo}</span>
                    <span className="text-xs text-muted-foreground">{e.autor} · {e.papel} · <span className="font-mono tabular-nums">{quandoBR(e.quando)}</span></span>
                    <p className="whitespace-pre-line text-sm">{e.resumo}</p>
                    {Object.keys(e.escores).length > 0 && (
                      <Inline gap={2} wrap>
                        {Object.entries(e.escores).map(([n, v]) => <Badge key={n} variant="neutral">{n}: <span className="font-mono tabular-nums">{v}</span></Badge>)}
                      </Inline>
                    )}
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
