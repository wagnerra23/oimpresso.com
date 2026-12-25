// Confere as notas do mês contra o SPED antes de entregar (ConferenciaSpedService). Só lê.
import { ListChecks } from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/Components/ui/dialog';

import { brl } from '../_lib/fiscal-helpers';
import { Stack } from '@/Components/layout';

interface Diferenca {
  nota: string;
  chave: string;
  problema: string;
  campos: Array<{ campo: string; nota: number; sped: number }>;
}
interface Resultado {
  notas: number;
  no_sped: number;
  diferencas: Diferenca[];
  /** O que falta decidir ou completar no arquivo lido das notas. */
  pendencias?: string[];
}

export default function ConferirSped({ mesIso, rotulo }: { mesIso: string; rotulo: string }) {
  const [estado, setEstado] = useState<'parado' | 'lendo' | { erro: string } | Resultado>('parado');

  const conferir = async () => {
    setEstado('lendo');
    const [ano, mes] = mesIso.split('-');
    try {
      const r = await fetch(`/fiscal/sped/conferir/${ano}/${Number(mes)}`, { headers: { Accept: 'application/json' } });
      const corpo = await r.json();
      setEstado(r.ok ? corpo : { erro: corpo.message || `O sistema respondeu ${r.status}.` });
    } catch {
      setEstado({ erro: 'Sem resposta do sistema. Tente de novo.' });
    }
  };

  const aberto = estado !== 'parado' && estado !== 'lendo';

  return (
    <>
      <Button type="button" variant="cowork-ghost" onClick={() => void conferir()} disabled={estado === 'lendo'}>
        <ListChecks size={13} /> {estado === 'lendo' ? 'Conferindo…' : 'Conferir com as notas'}
      </Button>
      <Dialog open={aberto} onOpenChange={(v) => { if (!v) setEstado('parado'); }}>
        <DialogContent aria-describedby={undefined}>
          <DialogHeader><DialogTitle>Notas contra o SPED de {rotulo}</DialogTitle></DialogHeader>
          {typeof estado === 'object' && ('erro' in estado
            ? <p role="alert">{estado.erro}</p>
            : (
              <>
                <p>
                  {estado.notas} {estado.notas === 1 ? 'nota' : 'notas'} no mês, {estado.no_sped} no SPED.{' '}
                  {estado.diferencas.length === 0 ? 'Tudo bate.' : `${estado.diferencas.length} com diferença. Resolva antes de entregar.`}
                </p>
                <Stack asChild gap={2} className="max-h-80 overflow-y-auto"><ul>
                  {estado.diferencas.map((d) => (
                    <li key={d.chave} className="text-sm">
                      <b>{d.nota}</b>: {d.problema}
                      {d.campos.map((c) => (
                        <div key={c.campo} className="text-muted-foreground">{c.campo}: nota {brl(c.nota)}, SPED {brl(c.sped)}</div>
                      ))}
                    </li>
                  ))}
                </ul></Stack>
                {(estado.pendencias?.length ?? 0) > 0 && (
                  <Stack gap={2}>
                    <p><b>Antes de entregar, com o seu contador</b></p>
                    <Stack asChild gap={1} className="max-h-60 overflow-y-auto"><ul>
                      {estado.pendencias?.map((p) => <li key={p} className="text-sm">{p}</li>)}
                    </ul></Stack>
                  </Stack>
                )}
              </>
            ))}
        </DialogContent>
      </Dialog>
    </>
  );
}
