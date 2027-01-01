// Horário e setor de quem não segue o turno da empresa (UC-PCPES-06). O que a pessoa opera fica em Postos e cadastros.
import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Grid, Stack } from '@/Components/layout';
import type { Linha } from './tipos';

const SEM = '__sem__';

export default function CadastroPessoa({ p, setores, aoFechar }: { p: Linha; setores: string[]; aoFechar: () => void }) {
  const [setor, setSetor] = useState(p.setor ?? SEM);
  const [inicio, setInicio] = useState(p.propria ? p.inicio : '');
  const [fim, setFim] = useState(p.propria ? p.fim : '');
  const [erros, setErros] = useState<Record<string, string>>({});
  const [salvando, setSalvando] = useState(false);
  const opcoes = p.setor && !setores.includes(p.setor) ? [p.setor, ...setores] : setores;
  const salvar = () => router.put(`/producao/pessoas/${p.id}`, { setor: setor === SEM ? null : setor, inicio: inicio || null, fim: fim || null }, {
    preserveScroll: true, preserveState: true, only: ['semana', 'errors', 'flash'],
    onStart: () => { setSalvando(true); setErros({}); },
    onError: (e) => setErros(e),
    onSuccess: aoFechar,
    onFinish: () => setSalvando(false),
  });
  const erro = (k: string) => erros[k] && <p className="text-xs text-destructive" role="alert">{erros[k]}</p>;
  return (
    <Dialog open onOpenChange={(v) => { if (!v) aoFechar(); }}>
      <DialogContent>
        <DialogHeader><DialogTitle>{p.nome}</DialogTitle>
          <DialogDescription>Em branco, vale o turno da empresa.</DialogDescription></DialogHeader>
        <form id="pessoa-producao" onSubmit={(e) => { e.preventDefault(); if (!salvando) salvar(); }}><Stack gap={4}>
          <Grid cols={2} gap={3}>
            <div><Label htmlFor="pp-inicio">Começa</Label><Input id="pp-inicio" type="time" value={inicio} aria-invalid={erros.inicio ? true : undefined} onChange={(e) => setInicio(e.target.value)} />{erro('inicio')}</div>
            <div><Label htmlFor="pp-fim">Termina</Label><Input id="pp-fim" type="time" value={fim} aria-invalid={erros.fim ? true : undefined} onChange={(e) => setFim(e.target.value)} />{erro('fim')}</div>
          </Grid>
          <div><Label htmlFor="pp-setor">Setor</Label>
            <Select value={setor} onValueChange={setSetor}>
              <SelectTrigger id="pp-setor" className="w-full"><SelectValue /></SelectTrigger>
              <SelectContent><SelectItem value={SEM}>Sem setor</SelectItem>{opcoes.map((s) => <SelectItem key={s} value={s}>{s}</SelectItem>)}</SelectContent>
            </Select>{erro('setor')}</div>
          <p className="pcv-help">{p.postos.length ? `Opera: ${p.postos.join(', ')}.` : 'Não está marcada em nenhum posto.'}{' '}
            <a className="pcv-link" href="/producao/postos">Mudar em Postos e cadastros</a></p>
        </Stack></form>
        <DialogFooter><Button variant="outline" onClick={aoFechar}>Cancelar</Button>
          <Button type="submit" form="pessoa-producao" disabled={salvando}>{salvando ? 'Salvando…' : 'Salvar'}</Button></DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
