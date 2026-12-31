// Criar tarefa, solta ou de uma OS (UC-PCTAR-02). A mesma `chave` vai em todo reenvio deste formulário: clique duplo ou queda
// de internet criam uma tarefa só.
import { useRef, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Grid, Inline, Stack } from '@/Components/layout';
import { novaChaveDeEnvio } from '@/Lib/chave-de-envio';
import OsDaTarefa, { type OsLigada } from '@/Pages/Essentials/_components/OsDaTarefa';
import { EscolherPessoa } from './Campos';
import type { Pessoa } from './tipos';

export interface Nova { titulo: string; prazo: string; responsavel_id: number | null; os: { tipo: string; id: number } | null; chave: string }
interface Props { hoje: string; atribui: boolean; responsavel: Pessoa | null; pessoas: Pessoa[]; ordens: OsLigada[]; ocupada: boolean; erro: string | null; aoCriar: (n: Nova) => void; aoFechar: () => void }

export default function NovaTarefa({ hoje, atribui, responsavel, pessoas, ordens, ocupada, erro, aoCriar, aoFechar }: Props) {
  const [titulo, setTitulo] = useState('');
  const [prazo, setPrazo] = useState(hoje);
  const [quem, setQuem] = useState<Pessoa | null>(responsavel);
  const [os, setOs] = useState<OsLigada | null>(null);
  const chave = useRef(novaChaveDeEnvio());
  // Mudou o pedido, é outro pedido: a chave antiga devolveria a tarefa que talvez já tenha sido criada.
  const novo = <T,>(f: (v: T) => void) => (v: T) => { chave.current = novaChaveDeEnvio(); f(v); };
  const pronto = titulo.trim().length >= 3 && prazo >= '2000-01-01';
  return (
    <form aria-label="Nova tarefa" onSubmit={(e) => { e.preventDefault(); if (pronto && !ocupada) aoCriar({ titulo: titulo.trim(), prazo, responsavel_id: quem?.id ?? null, os: os && { tipo: os.tipo, id: os.id }, chave: chave.current }); }}>
      <Card className="overflow-visible py-0"><CardContent className="p-4"><Stack gap={4}>
        <div><Label htmlFor="pt-titulo">O que precisa ser feito</Label>
          <Input id="pt-titulo" autoFocus maxLength={255} className="min-h-11 md:min-h-9" value={titulo} placeholder="Ex.: separar as chapas" onChange={(e) => novo(setTitulo)(e.target.value)} /></div>
        <Grid cols={1} gap={4} className="md:grid-cols-3">
          <OsDaTarefa ordens={ordens} escolhida={os} onChange={novo(setOs)} />
          {atribui && <div><Label>Responsável</Label><EscolherPessoa nome="Responsável" valor={quem} pessoas={pessoas} vazio="Sem responsável" comNinguem ocupada={ocupada}
            aoEscolher={(id) => novo(setQuem)(pessoas.find((p) => p.id === id) ?? null)} /></div>}
          <div><Label htmlFor="pt-prazo">Prazo</Label><Input id="pt-prazo" type="date" required className="min-h-11 md:min-h-9" value={prazo} onChange={(e) => novo(setPrazo)(e.target.value)} /></div>
        </Grid>
        {!atribui && <p className="pcv-help">A tarefa fica com você.</p>}
        {erro && <p role="alert" className="text-sm text-destructive-fg">{erro}</p>}
        <Inline gap={2} justify="end" wrap>
          <Button type="button" variant="outline" className="min-h-11 md:min-h-9" onClick={aoFechar}>Cancelar</Button>
          <Button type="submit" className="min-h-11 md:min-h-9" disabled={!pronto || ocupada}>{ocupada ? 'Criando…' : 'Criar tarefa'}</Button>
        </Inline>
      </Stack></CardContent></Card>
    </form>
  );
}
