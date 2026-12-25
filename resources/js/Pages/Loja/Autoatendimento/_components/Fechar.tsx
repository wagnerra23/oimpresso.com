// Antes de pagar: quer sacola? quer CPF na nota? Os dois são opcionais e nenhum trava a compra.
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Inline, Stack } from '@/Components/layout';
import { brl } from '../../_shared/texto';
import { totalComSacolas, type Estado } from './terminal';

const MAXIMO = 5;

export default function Fechar({ estado, ocupado, onVoltar, onConfirmar }: { estado: Estado; ocupado: boolean; onVoltar: () => void; onConfirmar: (d: { total: number; sacolas: number; cpf: string }) => void }) {
  const [sacolas, setSacolas] = useState(0);
  const [cpf, setCpf] = useState('');
  const total = totalComSacolas(estado, sacolas);
  return (
    <form onSubmit={(e) => { e.preventDefault(); onConfirmar({ total, sacolas, cpf }); }}>
      <Stack gap={6} align="stretch">
        {estado.sacola && (
          <Stack gap={2} align="start">
            <span className="text-xl" id="auto-sacolas">Quer sacola? {brl(estado.sacola.preco)} cada.</span>
            <Inline gap={3} role="group" aria-labelledby="auto-sacolas">
              <Button type="button" variant="outline" className="size-14 text-2xl" aria-label="Uma sacola a menos" disabled={sacolas === 0} onClick={() => setSacolas(sacolas - 1)}>−</Button>
              <span className="w-10 text-center text-2xl tabular-nums" role="status">{sacolas}</span>
              <Button type="button" variant="outline" className="size-14 text-2xl" aria-label="Mais uma sacola" disabled={sacolas === MAXIMO} onClick={() => setSacolas(sacolas + 1)}>+</Button>
            </Inline>
          </Stack>
        )}
        <Stack gap={2} align="stretch">
          <Label htmlFor="auto-cpf" className="text-xl">CPF na nota (se quiser)</Label>
          {/* type=password não: a pessoa precisa conferir. Some da tela assim que a compra fecha. */}
          <Input id="auto-cpf" className="h-14 text-xl" inputMode="numeric" autoComplete="off" maxLength={14} value={cpf} onChange={(e) => setCpf(e.target.value.replace(/[^\d.-]/g, ''))} />
        </Stack>
        <p className="text-3xl font-semibold tabular-nums">Total {brl(total)}</p>
        <Inline gap={2} wrap>
          <Button type="submit" className="h-14 px-8 text-lg" disabled={ocupado}>Ir para o pagamento</Button>
          <Button type="button" variant="ghost" className="h-14 text-lg" onClick={onVoltar}>Voltar às peças</Button>
        </Inline>
      </Stack>
    </form>
  );
}
