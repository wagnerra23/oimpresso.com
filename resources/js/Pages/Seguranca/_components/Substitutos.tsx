// Quem cobre as férias de quem: a pessoa pode também o que o titular pode, até a data.
import { useState } from 'react';
import { fmtDataBr } from '@/Lib/datetime-br';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Inline, Stack } from '@/Components/layout';
import { type Agir, type Pessoa, type Substituto } from './tipos';

function Quem({ id, rotulo, valor, pessoas, aoMudar }: { id: string; rotulo: string; valor: string; pessoas: Pessoa[]; aoMudar: (v: string) => void }) {
  return (
    <div className="space-y-1"><Label htmlFor={id}>{rotulo}</Label>
      <Select value={valor} onValueChange={aoMudar}>
        <SelectTrigger id={id} className="w-56"><SelectValue placeholder="Escolha a pessoa" /></SelectTrigger>
        <SelectContent>{pessoas.map((x) => <SelectItem key={x.id} value={String(x.id)}>{x.nome || x.usuario}</SelectItem>)}</SelectContent>
      </Select></div>
  );
}

export function Substitutos({ pessoas, substitutos, agir }: { pessoas: Pessoa[]; substitutos: Substituto[]; agir: Agir }) {
  const [titular, setTitular] = useState('');
  const [quem, setQuem] = useState('');
  const [ate, setAte] = useState('');
  const ativas = pessoas.filter((x) => x.ativo);

  return (
    <Stack gap={3} className="border-t border-border pt-5" data-contract="seguranca-substitutos">
      <div><h2 className="text-sm font-semibold text-foreground">Substituto temporário</h2>
        <p className="text-xs text-muted-foreground">Nas férias de alguém, outra pessoa passa a poder também o que ela pode, nas lojas dela. Acaba sozinho na data.</p></div>
      {substitutos.length ? (
        <ul className="divide-y divide-border">
          {substitutos.map((s) => (
            <Inline asChild key={s.id} wrap justify="between" gap={3} className="py-2 text-sm"><li>
              <span><b>{s.pessoa}</b> no lugar de {s.titular}, até {fmtDataBr(s.ate)}
                {s.sem?.length ? <small className="block text-xs text-muted-foreground">Não recebe o que juntaria tarefas separadas: {s.sem.join('; ').toLowerCase()}.</small> : null}</span>
              <Button size="sm" variant="outline" onClick={() => void agir(`/seguranca/pessoas/${s.id}/substituicao`, 'PUT', { titular_id: null, ate: null }, ['substitutos'])}>Encerrar</Button>
            </li></Inline>
          ))}
        </ul>
      ) : null}
      <Inline asChild wrap align="end" gap={3}>
        <form onSubmit={(e) => { e.preventDefault(); void agir(`/seguranca/pessoas/${quem}/substituicao`, 'PUT', { titular_id: Number(titular), ate }, ['substitutos']); }}>
          <Quem id="sub-titular" rotulo="Quem sai" valor={titular} pessoas={ativas} aoMudar={setTitular} />
          <Quem id="sub-quem" rotulo="Quem cobre" valor={quem} pessoas={ativas.filter((x) => String(x.id) !== titular)} aoMudar={setQuem} />
          <div className="space-y-1"><Label htmlFor="sub-ate">Até</Label><Input id="sub-ate" type="date" className="w-40" value={ate} onChange={(e) => setAte(e.target.value)} /></div>
          <Button type="submit" disabled={!titular || !quem || !ate}>Definir</Button>
        </form>
      </Inline>
    </Stack>
  );
}
