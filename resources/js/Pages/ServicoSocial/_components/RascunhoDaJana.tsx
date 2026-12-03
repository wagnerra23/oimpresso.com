// Rascunho da Jana numa seção do laudo conjunto (E1-04 · ADR 0478). A IA escreve com o que já foi
// registrado; o profissional da seção lê, usa, ajusta e só assina depois de "Revisei e concordo".
// O texto da IA aparece marcado como rascunho até a revisão. A IA nunca assina nem conclui.
import { router } from '@inertiajs/react';
import { Check, Sparkles, X } from 'lucide-react';
import { useState } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import type { RascunhoTela } from './tipos';

const OPCOES = { preserveScroll: true };

export default function RascunhoDaJana({ laudoId, secaoId, rascunho, autorizado }: { laudoId: number; secaoId: number; rascunho: RascunhoTela | null; autorizado: boolean }) {
  const [concordo, setConcordo] = useState(false);
  const [ocupado, setOcupado] = useState(false);
  const base = `/servico-social/laudos/${laudoId}/secoes/${secaoId}/jana`;
  const post = (url: string, dados: Record<string, string> = {}) => {
    setOcupado(true);
    router.post(url, dados, { ...OPCOES, onFinish: () => setOcupado(false) });
  };

  if (!rascunho || rascunho.situacao === 'revisado') {
    return (
      <Inline wrap gap={2} align="center" className="rounded-md border border-dashed border-border p-3 text-sm" data-contract="jana-pedir">
        <Sparkles className="size-4 text-muted-foreground" aria-hidden="true" />
        {autorizado ? (
          <>
            <span className="flex-1 text-muted-foreground">A Jana pode escrever um rascunho com o que já foi registrado. Você revisa e assina.</span>
            <Button type="button" variant="outline" size="sm" disabled={ocupado} onClick={() => post(base)}>{ocupado ? 'Escrevendo…' : 'Pedir rascunho à Jana'}</Button>
          </>
        ) : (
          <span className="flex-1 text-muted-foreground">Rascunho pela Jana desligado: o paciente não autorizou o uso de IA no app dele.</span>
        )}
        {rascunho?.situacao === 'revisado' && <Badge variant="success">texto da Jana revisado</Badge>}
      </Inline>
    );
  }

  return (
    <Stack gap={2} className="rounded-md border border-warning/40 bg-warning-soft p-3" data-contract="jana-rascunho" data-situacao={rascunho.situacao}>
      <Inline wrap gap={2} align="center">
        <Sparkles className="size-4" aria-hidden="true" />
        <span className="text-sm font-medium">{rascunho.situacao === 'pendente' ? 'Rascunho da Jana' : 'Texto da Jana na seção — revise antes de assinar'}</span>
        <Badge variant="warning">rascunho · não é laudo</Badge>
      </Inline>
      {rascunho.situacao === 'pendente' && <p className="whitespace-pre-wrap rounded border border-border bg-card p-3 text-sm">{rascunho.texto}</p>}
      <p className="text-xs text-muted-foreground">Feito com: {rascunho.fontes.join(' · ')}. A IA não avalia nem conclui; quem decide e assina é você.</p>
      <Inline wrap gap={2} align="center">
        {rascunho.situacao === 'pendente' ? (
          <Button type="button" size="sm" disabled={ocupado} onClick={() => post(`${base}/${rascunho.id}/usar`)}><Check className="size-4" aria-hidden="true" /> Usar na seção</Button>
        ) : (
          <>
            <Inline asChild gap={2} align="center" className="min-h-11 text-sm">
              <label htmlFor={`jana-concordo-${secaoId}`}>
                <Checkbox id={`jana-concordo-${secaoId}`} checked={concordo} onCheckedChange={(v) => setConcordo(v === true)} />
                Li o texto da seção e concordo com ele
              </label>
            </Inline>
            <Button type="button" size="sm" disabled={!concordo || ocupado} onClick={() => post(`${base}/${rascunho.id}/revisei`, { confirmo: '1' })}>Revisei</Button>
          </>
        )}
        <Button type="button" variant="ghost" size="sm" disabled={ocupado} onClick={() => post(`${base}/${rascunho.id}/descartar`)}><X className="size-4" aria-hidden="true" /> Descartar</Button>
      </Inline>
    </Stack>
  );
}
