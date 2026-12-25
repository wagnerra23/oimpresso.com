// Peças do formulário da OS: grupo com título, campo com rótulo e atalho de um toque.
// Forma: prototipo-ui/cowork/Wagner/oficina-forms.jsx (Grupo, Campo) e oficina-page.css (.ofv-*).
import type { ComponentProps, ReactNode } from 'react';
import { Grid, Stack } from '@/Components/layout';
import { Label } from '@/Components/ui/label';
import { cn } from '@/Lib/utils';

/** Campo do protótipo: 36px de altura e letra 13,5px; o padrão do DS é mais baixo. */
export const ALTURA = 'h-9! px-2.5! text-[13.5px]! pointer-coarse:h-11!';

export function Grupo({ titulo, sub, children }: { titulo: string; sub?: string; children: ReactNode }) {
  return (
    <fieldset className="min-w-0 border-b border-border/60 py-[18px]">
      <legend className="float-left w-full text-[15px] font-semibold text-foreground">{titulo}</legend>
      {sub ? <p className="clear-both pt-[3px] text-[12.5px] text-muted-foreground">{sub}</p> : null}
      <Grid className="clear-both grid-cols-1 gap-3.5 pt-3 md:grid-cols-3">{children}</Grid>
    </fieldset>
  );
}

export function Campo({ id, rotulo, obrigatorio, dica, erro, cheio, children }: {
  /** Nome do campo no servidor: é o `id` do controle e o destino do resumo de erros. */
  id: string;
  rotulo: string;
  obrigatorio?: boolean;
  dica?: ReactNode;
  erro?: string;
  cheio?: boolean;
  children: ReactNode;
}) {
  return (
    <Stack gap={1} data-field={id} className={cn('min-w-0 gap-[5px]', cheio && 'col-span-full')}>
      <Label htmlFor={id} variant="shadcn" className="gap-1 text-[12.5px]">
        {rotulo}{' '}
        {obrigatorio ? <span className="font-normal text-muted-foreground">obrigatório</span> : null}
      </Label>
      {children}
      {erro ? <p className="text-xs text-destructive-fg">{erro}</p> : dica ? <p className="text-xs text-muted-foreground">{dica}</p> : null}
    </Stack>
  );
}

export function Atalho({ className, ...props }: ComponentProps<'button'>) {
  return (
    <button
      type="button"
      className={cn(
        'min-h-8 rounded-md border border-border px-[11px] text-[12.5px] text-muted-foreground hover:bg-muted hover:text-foreground pointer-coarse:min-h-11',
        'aria-pressed:border-primary aria-pressed:bg-primary/10 aria-pressed:text-foreground',
        className,
      )}
      {...props}
    />
  );
}
