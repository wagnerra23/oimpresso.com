// Nova campanha: quem entra (segmento) e a mensagem. "Ver quantas" conta no servidor antes de gravar.
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Textarea } from '@/Components/ui/textarea';
import { Grid, Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { EscolhaDoFiltro } from '../../_shared/Filtros';
import { primeiroErro, semVazios } from '../../_shared/texto';

export interface OpcoesDoSegmento { lojas: Record<string, string>; categorias: Record<string, string>; colecoes: string[] }
interface Contagem { entram: number; sem_resposta: number; recusaram: number; sem_celular: number }

const VAZIO = { comprou_dias: 0, sem_comprar_dias: 0, gastou: 0, tamanho: '', categoria: null as string | null, colecao: null as string | null, loja: null as string | null, sem_resposta: false };

/** Só o que foi preenchido vai para o servidor. */
const filtroDe = (f: typeof VAZIO) => semVazios(Object.fromEntries(Object.entries(f).filter(([, v]) => v !== 0 && v !== false)));
const contou = (c: Contagem) => [
  c.entram === 1 ? '1 cliente entra.' : `${c.entram} clientes entram.`,
  c.sem_resposta > 0 ? `${c.sem_resposta} de fora sem dizer se aceita mensagem.` : '', c.recusaram > 0 ? `${c.recusaram} de fora porque não aceitam mensagem.` : '', c.sem_celular > 0 ? `${c.sem_celular} sem celular.` : '',
].filter(Boolean).join(' ');

export default function NovaCampanha({ opcoes, onCriada }: { opcoes: OpcoesDoSegmento; onCriada: (id: number) => void }) {
  const [aberta, setAberta] = useState(false);
  const [f, setF] = useState(VAZIO);
  const [nome, setNome] = useState('');
  const [texto, setTexto] = useState('Oi, {nome}! ');
  const [quantas, setQuantas] = useState<Contagem | null>(null);
  const [erro, setErro] = useState('');
  const muda = (m: Partial<typeof VAZIO>) => { setQuantas(null); setF({ ...f, ...m }); };

  async function contar() {
    setErro('');
    const r = await enviarJson<Contagem>('/loja/campanhas/previa', { filtro: filtroDe(f) });
    if (r.ok) setQuantas(r.dados); else setErro(primeiroErro(r.erros));
  }
  async function gravar() {
    setErro('');
    const r = await enviarJson<{ id: number }>('/loja/campanhas', { nome: nome.trim(), texto: texto.trim(), filtro: filtroDe(f) });
    if (!r.ok) { setErro(primeiroErro(r.erros)); return; }
    setAberta(false); setF(VAZIO); setNome(''); setTexto('Oi, {nome}! '); setQuantas(null);
    onCriada(r.dados.id);
  }

  if (!aberta) return <Inline><Button size="sm" onClick={() => setAberta(true)}>Nova campanha</Button></Inline>;
  const dias = (id: string, rotulo: string, campo: 'comprou_dias' | 'sem_comprar_dias') => (
    <Stack gap={1} align="start"><Label htmlFor={id}>{rotulo}</Label><NumericInputPtBR id={id} className="w-28!" precision={0} value={f[campo]} onChange={(n) => muda({ [campo]: n })} /></Stack>
  );
  return (
    <Stack gap={3} align="stretch" className="rounded-md border border-border p-4">
      <p className="text-sm font-medium">Quem entra</p>
      <p className="text-xs text-muted-foreground">Preencha só o que importa. Quem entra atende a tudo o que foi preenchido.</p>
      <Grid fit="sm" gap={3}>
        {dias('camp-comprou', 'Comprou nos últimos (dias)', 'comprou_dias')}
        {dias('camp-parou', 'Não compra há (dias)', 'sem_comprar_dias')}
        <Stack gap={1} align="start"><Label htmlFor="camp-gastou">Gastou pelo menos (R$)</Label><NumericInputPtBR id="camp-gastou" className="w-32!" precision={2} value={f.gastou} onChange={(n) => muda({ gastou: n })} /></Stack>
        <Stack gap={1} align="start"><Label htmlFor="camp-tamanho">Veste</Label><Input id="camp-tamanho" className="w-28!" maxLength={20} placeholder="M, 42…" value={f.tamanho} onChange={(e) => muda({ tamanho: e.target.value })} /></Stack>
        <EscolhaDoFiltro rotulo="Comprou da categoria" valor={f.categoria} opcoes={opcoes.categorias} todas="Qualquer uma" mudar={(v) => muda({ categoria: v })} />
        {opcoes.colecoes.length > 0 && <EscolhaDoFiltro rotulo="Comprou da coleção" valor={f.colecao} opcoes={opcoes.colecoes.map((c) => ({ id: c, nome: c }))} todas="Qualquer uma" mudar={(v) => muda({ colecao: v })} />}
        {Object.keys(opcoes.lojas).length > 1 && <EscolhaDoFiltro rotulo="Comprou na loja" valor={f.loja} opcoes={opcoes.lojas} todas="Qualquer uma" mudar={(v) => muda({ loja: v })} />}
      </Grid>
      <Inline gap={2}>
        <Checkbox id="camp-sem-resposta" checked={f.sem_resposta} onCheckedChange={(v) => muda({ sem_resposta: v === true })} />
        <Label htmlFor="camp-sem-resposta" className="text-sm font-normal">Incluir quem ainda não disse se aceita mensagem</Label>
      </Inline>
      <Inline gap={2} wrap><Button type="button" size="sm" variant="outline" onClick={() => void contar()}>Ver quantas</Button>{quantas && <span role="status" className="text-sm">{contou(quantas)}</span>}</Inline>
      <Stack gap={1} align="stretch"><Label htmlFor="camp-nome">Nome da campanha</Label><Input id="camp-nome" maxLength={80} placeholder="Ex.: Jeans novos, tamanho 42" value={nome} onChange={(e) => setNome(e.target.value)} /></Stack>
      <Stack gap={1} align="stretch"><Label htmlFor="camp-texto">Mensagem ({'{nome}'} vira o primeiro nome)</Label><Textarea id="camp-texto" rows={4} maxLength={1000} value={texto} onChange={(e) => setTexto(e.target.value)} /></Stack>
      {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
      <Inline gap={2}><Button type="button" size="sm" disabled={nome.trim() === '' || texto.trim() === ''} onClick={() => void gravar()}>Montar a lista</Button><Button type="button" size="sm" variant="ghost" onClick={() => setAberta(false)}>Cancelar</Button></Inline>
    </Stack>
  );
}
