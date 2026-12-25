// De quem a pessoa também vê as vendas e de que centros de custo ela vê as contas. Sem nada marcado, vale só a função.
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Inline, Stack } from '@/Components/layout';
import type { Pessoa } from './tipos';

export interface Alcances { equipe: Record<string, number[]>; centro: Record<string, number[]>; centros: { id: number; nome: string }[] }
type Agir = (url: string, metodo: 'POST' | 'PUT' | 'DELETE', corpo: unknown, so: string[]) => Promise<void>;

function Lista({ titulo, ajuda, prefixo, itens, marcados, mudar }: { titulo: string; ajuda: string; prefixo: string; itens: { id: number; nome: string }[]; marcados: number[]; mudar: (v: number[]) => void }) {
  return (
    <fieldset className="space-y-2">
      <legend className="text-sm font-medium">{titulo}</legend>
      <p className="text-xs text-muted-foreground">{ajuda}</p>
      <Inline wrap align="stretch" className="gap-x-5 gap-y-2">
        {itens.map((i) => (
          <Inline gap={2} key={i.id}>
            <Checkbox id={`${prefixo}-${i.id}`} checked={marcados.includes(i.id)} onCheckedChange={(c) => mudar(c === true ? [...marcados, i.id] : marcados.filter((x) => x !== i.id))} />
            <Label htmlFor={`${prefixo}-${i.id}`} className="font-normal">{i.nome}</Label>
          </Inline>
        ))}
      </Inline>
    </fieldset>
  );
}

function Campos({ pessoa, pessoas, alcances, agir }: { pessoa: Pessoa; pessoas: Pessoa[]; alcances: Alcances; agir: Agir }) {
  const [equipe, setEquipe] = useState<number[]>(alcances.equipe[pessoa.id] ?? []);
  const [centros, setCentros] = useState<number[]>(alcances.centro[pessoa.id] ?? []);
  const [ocupado, setOcupado] = useState(false);
  const salvar = async () => {
    setOcupado(true);
    await agir(`/seguranca/pessoas/${pessoa.id}/alcance`, 'PUT', { equipe, centros }, ['alcances']);
    setOcupado(false);
  };

  return (
    <Stack gap={4}>
      <Lista titulo="Equipe" ajuda="Para quem só vê as próprias vendas: passa a ver também as destas pessoas." prefixo="eq"
        itens={pessoas.filter((x) => x.id !== pessoa.id).map((x) => ({ id: x.id, nome: x.nome || (x.usuario ?? '') }))} marcados={equipe} mudar={setEquipe} />
      {alcances.centros.length > 0 ? (
        <Lista titulo="Centros de custo" ajuda="No Financeiro, vê só as contas divididas para estes centros e as que lançou. Nenhum marcado vê todos." prefixo="cc" itens={alcances.centros} marcados={centros} mudar={setCentros} />
      ) : null}
      <div><Button type="button" size="sm" disabled={ocupado} onClick={() => void salvar()}>Salvar o que vê</Button></div>
    </Stack>
  );
}

export function OQueVe({ pessoas, alcances, agir }: { pessoas: Pessoa[]; alcances: Alcances; agir: Agir }) {
  const [id, setId] = useState('');
  const pessoa = pessoas.find((x) => String(x.id) === id);

  return (
    <section className="space-y-3" data-contract="o-que-ve">
      <div>
        <h3 className="text-sm font-semibold">O que cada pessoa vê</h3>
        <p className="text-xs text-muted-foreground">Além da função. Administrador vê tudo.</p>
      </div>
      <Select value={id} onValueChange={setId}>
        <SelectTrigger aria-label="Pessoa" className="w-64"><SelectValue placeholder="Escolha a pessoa" /></SelectTrigger>
        <SelectContent>{pessoas.map((x) => <SelectItem key={x.id} value={String(x.id)}>{x.nome || x.usuario}</SelectItem>)}</SelectContent>
      </Select>
      {pessoa ? <Campos key={pessoa.id} pessoa={pessoa} pessoas={pessoas} alcances={alcances} agir={agir} /> : null}
    </section>
  );
}
