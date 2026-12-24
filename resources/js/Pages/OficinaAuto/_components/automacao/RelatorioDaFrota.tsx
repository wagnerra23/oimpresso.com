// Resumo do mês da frota, escrito a partir dos gastos reais. A pessoa lê, ajusta e copia.
import { useState } from 'react';
import { Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
<<<<<<< HEAD
import { mesesAte } from '../gestao/meses';
import { pedir } from '../recursos/api';
=======
import useLimiteDaIa from '@/Hooks/useLimiteDaIa';
import { mesesAte } from '../gestao/meses';
import { pedir } from '../recursos/api';
import { avisoDoLimite } from './avisoDoLimite';
>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
import TextoSugerido, { type Sugestao } from './TextoSugerido';

export default function RelatorioDaFrota({ contato, cliente, hoje }: { contato: number; cliente: string; hoje: string }) {
  const [aberto, setAberto] = useState(false);
  const [mes, setMes] = useState(hoje.slice(0, 7));
  const [s, setS] = useState<Sugestao | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const [ocupado, setOcupado] = useState(false);
<<<<<<< HEAD
=======
  const parada = avisoDoLimite(useLimiteDaIa());
>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
  const escrever = async () => {
    setOcupado(true); setErro(null); setS(null);
    try { setS(await pedir<Sugestao>(`frotas/${contato}/relatorio`, 'POST', { mes })); } catch (e) { setErro(e instanceof Error ? e.message : 'A IA não respondeu.'); } finally { setOcupado(false); }
  };
  return (
    <>
      <Button size="sm" variant="ghost" onClick={() => setAberto(true)}>Resumo do mês</Button>
      <Dialog open={aberto} onOpenChange={setAberto}>
        <DialogContent>
          <DialogHeader><DialogTitle>Resumo do mês de {cliente}</DialogTitle><DialogDescription>A IA escreve a partir das OS concluídas. Você confere e copia.</DialogDescription></DialogHeader>
          <Stack gap={3}>
            <Stack gap={1}>
              <Label htmlFor="rf-mes">Mês</Label>
              <Select value={mes} onValueChange={(v) => { setMes(v); setS(null); }}>
                <SelectTrigger id="rf-mes"><SelectValue /></SelectTrigger>
                <SelectContent>{mesesAte(hoje).map((m) => <SelectItem key={m.valor} value={m.valor}>{m.nome}</SelectItem>)}</SelectContent>
              </Select>
            </Stack>
            {erro ? <p role="alert" className="text-sm text-destructive-fg">{erro}</p> : null}
<<<<<<< HEAD
            {s ? <TextoSugerido s={s} rotulo="Resumo do mês" /> : <Button type="button" disabled={ocupado} onClick={() => void escrever()}>{ocupado ? 'Escrevendo' : 'Escrever resumo'}</Button>}
=======
            {s ? <TextoSugerido s={s} rotulo="Resumo do mês" /> : parada !== null ? <p className="text-sm text-muted-foreground">{parada}</p> : <Button type="button" disabled={ocupado} onClick={() => void escrever()}>{ocupado ? 'Escrevendo' : 'Escrever resumo'}</Button>}
>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
          </Stack>
        </DialogContent>
      </Dialog>
    </>
  );
}
