// EFD-Contribuições do Lucro Presumido: mostra os totais e o que falta com o contador antes de baixar. Função por empresa.
import { FileText } from 'lucide-react';
import { useState } from 'react';

import { Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/Components/ui/dialog';

import { brl } from '../_lib/fiscal-helpers';

interface Resumo { receita: number; pis: number; cofins: number; pendencias: string[] }

export default function SpedContribuicoes({ mesIso, rotulo }: { mesIso: string; rotulo: string }) {
  const [estado, setEstado] = useState<'parado' | 'lendo' | { erro: string } | Resumo>('parado');
  const [ano, mes] = mesIso.split('-');
  const url = `/fiscal/sped/contribuicoes/${ano}/${Number(mes)}`;

  const abrir = async () => {
    setEstado('lendo');
    try {
      const r = await fetch(`${url}?resumo=1`, { headers: { Accept: 'application/json' } });
      const corpo = await r.json();
      setEstado(r.ok ? corpo : { erro: corpo.message || `O sistema respondeu ${r.status}.` });
    } catch {
      setEstado({ erro: 'Sem resposta do sistema. Tente de novo.' });
    }
  };

  return (
    <>
      <Button type="button" variant="cowork-ghost" onClick={() => void abrir()} disabled={estado === 'lendo'}>
        <FileText size={13} /> {estado === 'lendo' ? 'Lendo…' : 'SPED Contribuições'}
      </Button>
      <Dialog open={typeof estado === 'object'} onOpenChange={(v) => { if (!v) setEstado('parado'); }}>
        <DialogContent aria-describedby={undefined}>
          <DialogHeader><DialogTitle>SPED Contribuições de {rotulo}</DialogTitle></DialogHeader>
          {typeof estado === 'object' && ('erro' in estado
            ? <p role="alert">{estado.erro}</p>
            : (
              <Stack gap={3}>
                <p>Receita {brl(estado.receita)}, PIS {brl(estado.pis)} e Cofins {brl(estado.cofins)}.</p>
                {estado.pendencias.length > 0 && (
                  <Stack gap={2}>
                    <p><b>Antes de entregar, com o seu contador</b></p>
                    <Stack asChild gap={1} className="max-h-60 overflow-y-auto"><ul>
                      {estado.pendencias.map((p) => <li key={p} className="text-sm">{p}</li>)}
                    </ul></Stack>
                  </Stack>
                )}
                <Button asChild><a href={url}>Baixar o arquivo</a></Button>
              </Stack>
            ))}
        </DialogContent>
      </Dialog>
    </>
  );
}
