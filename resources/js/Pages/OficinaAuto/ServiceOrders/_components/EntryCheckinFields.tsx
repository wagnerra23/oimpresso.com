// EntryCheckinFields — combustível e avarias do grupo "Estado na chegada" (US-OFICINA-038/039),
// compartilhado pela Nova OS e pela edição. O relato do cliente fica no campo `notes`.
// Forma: prototipo-ui/cowork/Wagner/oficina-forms.jsx; a avaria escrita à mão é daqui, o protótipo não tem.
import { useState } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { niveisPara } from './formulario/combustivel';
import { ALTURA, Atalho, Campo } from './formulario/partes';

const COMUNS = ['Risco na lataria', 'Amassado', 'Vidro trincado', 'Farol ou lanterna quebrada', 'Pneu ruim'];
const NAO_ANOTADO = 'nao';
const igual = (a: string, b: string) => a.toLowerCase() === b.toLowerCase();

interface Props {
  fuelLevel: string;
  damages: string[];
  onFuelChange: (value: string) => void;
  onDamagesChange: (value: string[]) => void;
  fuelError?: string;
}

export default function EntryCheckinFields({ fuelLevel, damages, onFuelChange, onDamagesChange, fuelError }: Props) {
  const [outra, setOutra] = useState('');
  const marcada = (a: string) => damages.some((d) => igual(d, a));
  // As anotadas à mão (e as de antes, com outros nomes) aparecem marcadas ao lado das comuns.
  const avarias = [...COMUNS, ...damages.filter((d) => !COMUNS.some((c) => igual(c, d)))];

  const incluir = () => {
    const texto = outra.trim().slice(0, 80);
    if (texto && !marcada(texto)) onDamagesChange([...damages, texto]);
    setOutra('');
  };

  return (
    <>
      <Campo id="fuel_level_at_entry" rotulo="Combustível" erro={fuelError}>
        <Select value={fuelLevel || NAO_ANOTADO} onValueChange={(v) => onFuelChange(v === NAO_ANOTADO ? '' : v)}>
          <SelectTrigger id="fuel_level_at_entry" className={ALTURA} aria-invalid={!!fuelError}><SelectValue /></SelectTrigger>
          <SelectContent>
            <SelectItem value={NAO_ANOTADO}>Não anotado</SelectItem>
            {niveisPara(fuelLevel).map((n) => <SelectItem key={n.valor} value={n.valor}>{n.nome}</SelectItem>)}
          </SelectContent>
        </Select>
      </Campo>
      <Stack gap={2} className="col-span-full">
        <Inline wrap gap={2} role="group" aria-label="Avarias na chegada" className="gap-1.5">
          {avarias.map((a) => (
            <Atalho key={a} aria-pressed={marcada(a)} onClick={() => onDamagesChange(marcada(a) ? damages.filter((d) => !igual(d, a)) : [...damages, a])}>{a}</Atalho>
          ))}
        </Inline>
        <Inline gap={2} className="max-w-sm">
          <Input
            aria-label="Outra avaria"
            className={ALTURA}
            value={outra}
            maxLength={80}
            placeholder="Outra avaria"
            onChange={(e) => setOutra(e.target.value)}
            onKeyDown={(e) => {
              if (e.key !== 'Enter' || e.ctrlKey || e.metaKey) return;
              e.preventDefault();
              incluir();
            }}
          />
          <Button type="button" variant="outline" size="sm" className="pointer-coarse:min-h-11" disabled={!outra.trim()} onClick={incluir}>Incluir</Button>
        </Inline>
      </Stack>
    </>
  );
}
