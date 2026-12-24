// Peças comuns das telas de venda e implantação (US-CRM-099 a US-CRM-113): campo rotulado com erro e escolha com lista vazia.
// Envio, formatação e cópia moram em ./vendasUtil.ts.

import type { ReactNode } from 'react';
import { Stack } from '@/Components/layout';
import { Label } from '@/Components/ui/label';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { useCockpit } from '@/Hooks/useCockpit';
import type { Opcao } from './vendasUtil';

export function Campo({ id, rotulo, erro, ajuda, children }: { id: string; rotulo: string; erro?: string; ajuda?: ReactNode; children: ReactNode }) {
  return (
    <Stack gap={1}>
      <Label htmlFor={id} className="text-[12.5px]">{rotulo}</Label>
      {children}
      {ajuda && !erro && <p className="m-0 text-xs text-muted-foreground">{ajuda}</p>}
      {erro && <p id={`${id}-erro`} role="alert" className="m-0 text-xs text-destructive">{erro}</p>}
    </Stack>
  );
}

const NADA = '__nada';

/** `Select` do Design System com opção vazia segura (o Radix não aceita value ""). */
export function Escolha({ id, valor, aoMudar, opcoes, vazio, rotulo, className, disabled }: {
  id?: string; valor: string; aoMudar: (v: string) => void; opcoes: Opcao[];
  /** Texto da opção "nenhum". Sem ele, a lista não oferece vazio. */
  vazio?: string;
  /** Nome para o leitor de tela quando não há `Label` ao lado. */
  rotulo?: string; className?: string; disabled?: boolean;
}) {
  const cockpit = useCockpit();
  return (
    <Select value={valor || (vazio ? NADA : undefined)} onValueChange={(v) => aoMudar(v === NADA ? '' : v)} disabled={disabled}>
      <SelectTrigger id={id} aria-label={rotulo} className={className ?? 'w-full'}><SelectValue placeholder="Escolha" /></SelectTrigger>
      <SelectContent container={cockpit}>
        {vazio && <SelectItem value={NADA}>{vazio}</SelectItem>}
        {opcoes.map((o) => <SafeSelectItem key={o.value} value={o.value}>{o.label}</SafeSelectItem>)}
      </SelectContent>
    </Select>
  );
}
