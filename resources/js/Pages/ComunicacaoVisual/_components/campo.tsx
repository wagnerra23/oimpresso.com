/**
 * Peças visuais comuns das telas de rua da Comunicação Visual (US-COMVIS-062 a 065). O que não é peça fica em `_lib/campo.ts`.
 */
import type { ReactNode } from 'react';
import { Camera, MapPin, Phone } from 'lucide-react';

import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Inline, Stack } from '@/Components/layout';

/** A recusa acompanha a rolagem: em tela comprida, quem clicou lá embaixo vê o motivo sem subir. */
export function Recusa({ erro, contrato = 'recusa', titulo = 'Não gravado' }: { erro: string | null; contrato?: string; titulo?: string }) {
  return erro ? (
    <Alert variant="destructive" role="alert" data-contract={contrato} className="sticky top-2 z-30 bg-background shadow-md">
      <AlertTitle>{titulo}</AlertTitle><AlertDescription>{erro}</AlertDescription>
    </Alert>
  ) : null;
}

export function CampoRotulado({ id, rotulo, children }: { id: string; rotulo: string; children: ReactNode }) {
  return <Stack gap={1}><Label htmlFor={id}>{rotulo}</Label>{children}</Stack>;
}

/** Endereço com mapa e telefone com discagem. */
export function ComoChegar({ endereco, telefone }: { endereco: string | null; telefone: string | null }) {
  const link = 'inline-flex min-h-9 items-center gap-1 text-sm text-primary underline-offset-2 hover:underline';
  return (
    <Stack gap={0}>
      {endereco && <span className="text-sm text-muted-foreground">{endereco}</span>}
      {endereco && <a className={link} href={`https://maps.google.com/?q=${encodeURIComponent(endereco)}`} target="_blank" rel="noreferrer"><MapPin size={14} aria-hidden /> Abrir no mapa</a>}
      {telefone && <a className={link} href={`tel:${telefone.replace(/[^\d+]/g, '')}`}><Phone size={14} aria-hidden /> Ligar para {telefone}</a>}
    </Stack>
  );
}

export function BotaoDeFoto({ rotulo, onEscolher, ocupado }: { rotulo: string; onEscolher: (f: File) => void; ocupado: boolean }) {
  return (
    <label className="inline-flex h-10 w-fit cursor-pointer items-center gap-1.5 rounded-md border border-border px-3 text-sm has-[:disabled]:opacity-50">
      <Camera size={15} aria-hidden /> {rotulo}
      <input type="file" accept="image/*" capture="environment" className="sr-only" aria-label={rotulo} disabled={ocupado}
        onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) onEscolher(f); }} />
    </label>
  );
}

export function AvisoDaFila({ esperando, recusa, sessaoVenceu = false, onMandar }: { esperando: string[]; recusa: string | null; sessaoVenceu?: boolean; onMandar?: () => void }) {
  return (
    <>
      {esperando.length > 0 && (
        <Alert role="status" data-contract="fila"><AlertDescription>
          <Stack gap={2}>
            <span>Falta mandar: {esperando.length === 1 ? '1 item guardado' : `${esperando.length} itens guardados`} neste aparelho ({esperando.join(', ')}). {sessaoVenceu ? 'Sua sessão venceu: entre de novo e volte a esta tela, que sobe sozinho.' : 'Sobe sozinho quando a conexão voltar.'}</span>
            <Inline gap={2}>
              {sessaoVenceu ? <Button type="button" size="sm" onClick={() => window.location.reload()}>Entrar de novo</Button> : onMandar && <Button type="button" size="sm" variant="outline" onClick={onMandar}>Mandar agora</Button>}
            </Inline>
          </Stack>
        </AlertDescription></Alert>
      )}
      <Recusa erro={recusa} />
    </>
  );
}
