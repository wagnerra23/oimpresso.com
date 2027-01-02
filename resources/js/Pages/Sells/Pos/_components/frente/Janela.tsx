// As peças comuns das janelas da frente de caixa: janela no meio, gaveta do lado, campo de valor e a dupla de botões.
import { useId, type ComponentProps, type ReactNode } from 'react';
import { Shirt } from 'lucide-react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/Components/ui/sheet';
import { cn } from '@/Lib/utils';

export function Janela({ titulo, descricao, lado = false, larga = false, onFechar, onEnviar, children }: {
  titulo: string; descricao?: string; lado?: boolean; larga?: boolean; onFechar: () => void; onEnviar?: () => void; children: ReactNode;
}) {
  const corpo = (
    <form autoComplete="off" onSubmit={(e) => { e.preventDefault(); e.stopPropagation(); onEnviar?.(); }}>
      <Stack gap={4} align="stretch">{children}</Stack>
    </form>
  );
  // Dentro do `.cockpit`, a janela recebe a fonte e as cores do sistema.
  const tema = document.querySelector<HTMLElement>('.cockpit');
  const muda = (aberta: boolean) => { if (!aberta) onFechar(); };
  if (lado) {
    return (
      <Sheet open onOpenChange={muda}>
        <SheetContent container={tema} className="w-full overflow-y-auto p-5 sm:max-w-md">
          <SheetTitle className="text-lg">{titulo}</SheetTitle>
          <SheetDescription className={descricao ? undefined : 'sr-only'}>{descricao ?? titulo}</SheetDescription>
          {corpo}
        </SheetContent>
      </Sheet>
    );
  }
  return (
    <Dialog open onOpenChange={muda}>
      <DialogContent container={tema} className={cn('max-h-[calc(100dvh-1.5rem)] overflow-y-auto p-5', larga ? 'sm:max-w-xl' : 'sm:max-w-md')}>
        <DialogTitle className="pr-8 text-lg">{titulo}</DialogTitle>
        <DialogDescription className={descricao ? undefined : 'sr-only'}>{descricao ?? titulo}</DialogDescription>
        {corpo}
      </DialogContent>
    </Dialog>
  );
}

export function CampoDaJanela({ rotulo, grande = false, className, erro, ...resto }: { rotulo: string; grande?: boolean; erro?: string } & ComponentProps<typeof Input>) {
  const id = useId();
  return (
    <Stack gap={2} align="stretch">
      <Label variant="shadcn" htmlFor={id}>{rotulo}</Label>
      <Input variant="shadcn"
        id={id} autoComplete="off" aria-invalid={erro ? true : undefined} aria-describedby={erro ? `${id}-erro` : undefined}
        className={cn('h-11 text-base md:text-base', grande && 'h-16 text-right text-3xl md:text-3xl font-semibold tabular-nums', className)}
        onFocus={(e) => { if (grande) e.currentTarget.select(); }} {...resto}
      />
      {erro && <p id={`${id}-erro`} role="alert" className="text-sm text-destructive">{erro}</p>}
    </Stack>
  );
}

export function Botoes({ voltar = 'Voltar', onVoltar, children }: { voltar?: string; onVoltar: () => void; children: ReactNode }) {
  return (
    <Inline gap={2} align="stretch">
      <Button type="button" variant="outline" className="h-12 flex-1" onClick={onVoltar}>{voltar}</Button>
      {children}
    </Inline>
  );
}

/** Escolha de um toque: fica marcada com fundo suave, sem virar o botão principal. */
export function Opcao({ marcada, className, ...resto }: { marcada?: boolean } & ComponentProps<typeof Button>) {
  return (
    <Button
      type="button" variant="outline" aria-pressed={marcada}
      className={cn('h-auto min-h-12 flex-col gap-0 px-2 leading-tight font-medium', marcada && 'border-primary bg-primary/10 font-semibold text-foreground', className)} {...resto}
    />
  );
}

export function Faixa({ rotulo, valor, tom = 'neutro', vivo = false }: { rotulo: string; valor: string; tom?: 'neutro' | 'bom' | 'ruim'; vivo?: boolean }) {
  return (
    <Inline
      justify="between" gap={3} role={vivo ? 'status' : undefined}
      className={cn('rounded-lg px-4 py-3', tom === 'bom' ? 'bg-success-soft text-success-fg' : tom === 'ruim' ? 'bg-destructive-soft text-destructive-fg' : 'bg-muted')}
    >
      <span className="font-medium">{rotulo}</span>
      <strong className="text-2xl font-semibold tabular-nums">{valor}</strong>
    </Inline>
  );
}

export function LinhaDeValor({ rotulo, valor }: { rotulo: string; valor: string }) {
  return (
    <Inline justify="between" gap={3}>
      <span className="text-muted-foreground">{rotulo}</span>
      <span className="font-medium tabular-nums">{valor}</span>
    </Inline>
  );
}

/** A foto do cadastro; sem foto, um desenho neutro. */
export function Foto({ src, className }: { src: string | null; className?: string }) {
  return src
    ? <img src={src} alt="" loading="lazy" className={cn('bg-muted object-contain', className)} />
    : <span aria-hidden="true" className={cn('grid place-items-center bg-muted text-muted-foreground', className)}><Shirt className="size-1/2" strokeWidth={1.25} /></span>;
}
