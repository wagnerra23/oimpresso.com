/**
 * Blocos do painel para a gráfica grande (US-COMVIS-051..053): meta da equipe com a comissão do supervisor, empenho do
 * governo com saldo por material e o link do pedido pela internet. Cada um só existe com a função ligada.
 */
import { useState, type FormEvent, type ReactNode } from 'react';
import { Globe, Landmark, Plus, Target } from 'lucide-react';

import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Grid, Inline, Stack } from '@/Components/layout';
import { chamar, type AgirNoPainel } from './chamarDaGrafica';
import { parseDecimalPtBR } from '@/Lib/numberPtBR';

interface Nome { id: number; nome: string }
export interface DadosDaEquipe {
  lista: {
    id: number; nome: string; supervisor_id: number; supervisor: string | null; vendedores: number[]; pessoas: { nome: string; vendido: number }[]; vendido: number; meta: number;
    atingido_pct: number | null; bateu: boolean; pct: number; pct_supervisor: number; pct_com_meta: number | null; comissao: number;
  }[];
  pessoas: Nome[];
}
export interface DadosDoEmpenho {
  lista: { id: number; numero: string; orgao: string; vale_ate: string; vencido: boolean; itens: { material_id: number; material: string; m2: number; usado: number; saldo: number; preco_m2: number }[] }[];
  clientes: Nome[];
  materiais: Nome[];
}
export interface DadosDaInternet { url: string | null; escolhidos: number[]; materiais: Nome[] }
interface Bloco { ocupado: boolean; agir: AgirNoPainel }

const brl = (n: number) => n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const num = (n: number) => n.toLocaleString('pt-BR', { maximumFractionDigits: 3 });
const valor = (v: string) => parseDecimalPtBR(v);
const dia = (iso: string) => `${iso.slice(8, 10)}/${iso.slice(5, 7)}/${iso.slice(0, 4)}`;

function Cartao({ contrato, icone, titulo, acao, children }: { contrato: string; icone: ReactNode; titulo: string; acao?: ReactNode; children: ReactNode }) {
  return (
    <Card data-contract={contrato}>
      <CardHeader><CardTitle className="text-sm font-medium"><Inline wrap gap={2}>{icone} {titulo}{acao && <span className="ml-auto">{acao}</span>}</Inline></CardTitle></CardHeader>
      <CardContent><Stack gap={3}>{children}</Stack></CardContent>
    </Card>
  );
}

function Escolha({ id, rotulo, v, aoMudar, opcoes }: { id: string; rotulo: string; v: string; aoMudar: (v: string) => void; opcoes: Nome[] }) {
  return (
    <Stack gap={1}>
      <Label htmlFor={id}>{rotulo}</Label>
      <Select value={v} onValueChange={aoMudar}>
        <SelectTrigger id={id}><SelectValue placeholder="Escolha" /></SelectTrigger>
        <SelectContent>{opcoes.map((o) => <SelectItem key={o.id} value={String(o.id)}>{o.nome}</SelectItem>)}</SelectContent>
      </Select>
    </Stack>
  );
}

export function Equipes({ d, ocupado, agir }: Bloco & { d: DadosDaEquipe }) {
  const [f, setF] = useState<{ id: number | null; nome: string; supervisor: string; meta: string; pct: string; pctMeta: string; vendedores: number[] } | null>(null);
  function salvar(e: FormEvent) {
    e.preventDefault();
    if (!f) return;
    const corpo = { nome: f.nome, supervisor_id: Number(f.supervisor), vendedores: f.vendedores, meta_mes: valor(f.meta), pct_supervisor: valor(f.pct), pct_com_meta: f.pctMeta.trim() === '' ? null : valor(f.pctMeta) };
    agir(async () => { await chamar(f.id ? 'PUT' : 'POST', f.id ? `equipes/${f.id}` : 'equipes', corpo); setF(null); }, ['equipes']);
  }
  return (
    <Cartao contrato="equipes" icone={<Target className="h-4 w-4 text-primary" aria-hidden="true" />} titulo="Meta das equipes"
      acao={<Button type="button" size="sm" variant="outline" onClick={() => setF({ id: null, nome: '', supervisor: '', meta: '', pct: '', pctMeta: '', vendedores: [] })}><Plus className="mr-1 h-4 w-4" aria-hidden="true" /> Equipe</Button>}>
      {d.lista.length === 0 && !f && <p className="text-sm text-muted-foreground">Monte a primeira equipe para acompanhar a meta do mês.</p>}
      <ul className="divide-y divide-border">
        {d.lista.map((e) => (
          <li key={e.id} className="py-3 text-sm">
            <Stack gap={1}>
              <Inline wrap gap={2}>
                <span className="font-medium">{e.nome}</span>
                <span className="text-muted-foreground">supervisor {e.supervisor}</span>
                <Badge variant={e.bateu ? 'success' : 'neutral'}>{e.bateu ? 'Meta batida' : `${num(e.atingido_pct ?? 0)}% da meta`}</Badge>
                <span className="ml-auto tabular-nums">{brl(e.vendido)} de {brl(e.meta)}</span>
                <Button type="button" size="sm" variant="ghost" onClick={() => setF({ id: e.id, nome: e.nome, supervisor: String(e.supervisor_id), meta: String(e.meta), pct: String(e.pct_supervisor), pctMeta: e.pct_com_meta === null ? '' : String(e.pct_com_meta), vendedores: e.vendedores })}>Editar</Button>
              </Inline>
              <span className="text-muted-foreground">{e.pessoas.map((p) => `${p.nome} ${brl(p.vendido)}`).join(' · ')}</span>
              <span>Comissão do supervisor: <span className="tabular-nums">{brl(e.comissao)}</span> ({num(e.pct)}%)</span>
            </Stack>
          </li>
        ))}
      </ul>
      {f && (
        <Stack asChild gap={3}>
          <form onSubmit={salvar} className="rounded-lg border bg-muted/30 p-4">
            <Grid fit="xs" gap={3}>
              <Stack gap={1}><Label htmlFor="eq-nome">Nome da equipe</Label><Input id="eq-nome" maxLength={80} value={f.nome} onChange={(e) => setF({ ...f, nome: e.target.value })} required /></Stack>
              <Escolha id="eq-sup" rotulo="Supervisor" v={f.supervisor} aoMudar={(supervisor) => setF({ ...f, supervisor })} opcoes={d.pessoas} />
              <Stack gap={1}><Label htmlFor="eq-meta">Meta do mês (R$)</Label><Input id="eq-meta" inputMode="decimal" value={f.meta} onChange={(e) => setF({ ...f, meta: e.target.value })} required /></Stack>
              <Stack gap={1}><Label htmlFor="eq-pct">Comissão (%)</Label><Input id="eq-pct" inputMode="decimal" value={f.pct} onChange={(e) => setF({ ...f, pct: e.target.value })} required /></Stack>
              <Stack gap={1}><Label htmlFor="eq-pctm">Comissão ao bater a meta (%)</Label><Input id="eq-pctm" inputMode="decimal" value={f.pctMeta} onChange={(e) => setF({ ...f, pctMeta: e.target.value })} /></Stack>
            </Grid>
            <fieldset>
              <legend className="mb-1 text-sm font-medium">Quem é da equipe</legend>
              <Inline wrap gap={3}>
                {d.pessoas.map((p) => (
                  <Inline key={p.id} gap={2}>
                    <Checkbox id={`eq-p${p.id}`} checked={f.vendedores.includes(p.id)} onCheckedChange={(v) => setF({ ...f, vendedores: v === true ? [...f.vendedores, p.id] : f.vendedores.filter((x) => x !== p.id) })} />
                    <Label htmlFor={`eq-p${p.id}`}>{p.nome}</Label>
                  </Inline>
                ))}
              </Inline>
            </fieldset>
            <Inline gap={2}>
              <Button type="submit" size="sm" disabled={ocupado || f.supervisor === '' || f.vendedores.length === 0}>Salvar</Button>
              <Button type="button" size="sm" variant="ghost" onClick={() => setF(null)}>Voltar</Button>
            </Inline>
          </form>
        </Stack>
      )}
    </Cartao>
  );
}

export function Empenhos({ d, ocupado, agir }: Bloco & { d: DadosDoEmpenho }) {
  const linha = { material: '', m2: '', preco: '' };
  const [f, setF] = useState<{ cliente: string; numero: string; vale: string; itens: (typeof linha)[] } | null>(null);
  const mudar = (i: number, x: Partial<typeof linha>) => f && setF({ ...f, itens: f.itens.map((y, k) => (k === i ? { ...y, ...x } : y)) });
  return (
    <Cartao contrato="empenhos" icone={<Landmark className="h-4 w-4 text-primary" aria-hidden="true" />} titulo="Empenhos"
      acao={<Button type="button" size="sm" variant="outline" onClick={() => setF({ cliente: '', numero: '', vale: '', itens: [linha] })}><Plus className="mr-1 h-4 w-4" aria-hidden="true" /> Empenho</Button>}>
      {d.lista.length === 0 && !f && <p className="text-sm text-muted-foreground">Nenhum empenho cadastrado.</p>}
      <ul className="divide-y divide-border">
        {d.lista.map((e) => (
          <li key={e.id} className="py-3 text-sm">
            <Stack gap={1}>
              <Inline wrap gap={2}><span className="font-medium">{e.numero}</span><span>{e.orgao}</span><Badge variant={e.vencido ? 'danger' : 'outline'} className="ml-auto">{e.vencido ? 'Venceu em' : 'Vale até'} {dia(e.vale_ate)}</Badge></Inline>
              {e.itens.map((i) => (
                <Inline key={i.material_id} gap={2}><span className="flex-1 text-muted-foreground">{i.material}, {brl(i.preco_m2)} por m²</span><span className="tabular-nums">saldo {num(i.saldo)} de {num(i.m2)} m²</span></Inline>
              ))}
            </Stack>
          </li>
        ))}
      </ul>
      {f && (
        <Stack asChild gap={3}>
          <form className="rounded-lg border bg-muted/30 p-4" onSubmit={(e) => {
            e.preventDefault();
            agir(async () => { await chamar('POST', 'empenhos', { contato_id: Number(f.cliente), numero: f.numero, vale_ate: f.vale, itens: f.itens.map((i) => ({ material_id: Number(i.material), m2: valor(i.m2), preco_m2: valor(i.preco) })) }); setF(null); }, ['empenhos']);
          }}>
            <Grid cols={3} gap={3}>
              <Escolha id="em-cli" rotulo="Órgão" v={f.cliente} aoMudar={(cliente) => setF({ ...f, cliente })} opcoes={d.clientes} />
              <Stack gap={1}><Label htmlFor="em-num">Número do empenho</Label><Input id="em-num" maxLength={60} value={f.numero} onChange={(e) => setF({ ...f, numero: e.target.value })} required /></Stack>
              <Stack gap={1}><Label htmlFor="em-ate">Vale até</Label><Input id="em-ate" type="date" value={f.vale} onChange={(e) => setF({ ...f, vale: e.target.value })} required /></Stack>
            </Grid>
            {f.itens.map((i, k) => (
              <Grid key={k} cols={3} gap={3}>
                <Escolha id={`em-m${k}`} rotulo="Material" v={i.material} aoMudar={(material) => mudar(k, { material })} opcoes={d.materiais} />
                <Stack gap={1}><Label htmlFor={`em-q${k}`}>m² empenhados</Label><Input id={`em-q${k}`} inputMode="decimal" value={i.m2} onChange={(e) => mudar(k, { m2: e.target.value })} required /></Stack>
                <Stack gap={1}><Label htmlFor={`em-p${k}`}>Preço por m² (R$)</Label><Input id={`em-p${k}`} inputMode="decimal" value={i.preco} onChange={(e) => mudar(k, { preco: e.target.value })} required /></Stack>
              </Grid>
            ))}
            <Inline gap={2}>
              <Button type="submit" size="sm" disabled={ocupado || f.cliente === '' || f.itens.some((i) => i.material === '')}>Salvar</Button>
              <Button type="button" size="sm" variant="outline" onClick={() => setF({ ...f, itens: [...f.itens, linha] })}>Outro material</Button>
              <Button type="button" size="sm" variant="ghost" onClick={() => setF(null)}>Voltar</Button>
            </Inline>
          </form>
        </Stack>
      )}
    </Cartao>
  );
}

export function PedidosPelaInternet({ d, ocupado, agir }: Bloco & { d: DadosDaInternet }) {
  const [ids, setIds] = useState<number[]>(d.escolhidos);
  const mudou = ids.length !== d.escolhidos.length || ids.some((i) => !d.escolhidos.includes(i));
  return (
    <Cartao contrato="internet" icone={<Globe className="h-4 w-4 text-primary" aria-hidden="true" />} titulo="Pedido pela internet">
      {d.url && <Stack gap={1}><Label htmlFor="in-url">Link para o seu site ou para mandar ao cliente</Label><Input id="in-url" readOnly value={d.url} onFocus={(e) => e.target.select()} /></Stack>}
      <p className="text-sm text-muted-foreground">Marque o que o cliente pode pedir sozinho. O preço é o da calculadora, e o pedido entra como rascunho para você conferir.</p>
      <Inline wrap gap={3}>
        {d.materiais.map((m) => (
          <Inline key={m.id} gap={2}>
            <Checkbox id={`in-${m.id}`} checked={ids.includes(m.id)} onCheckedChange={(v) => setIds(v === true ? [...ids, m.id] : ids.filter((x) => x !== m.id))} />
            <Label htmlFor={`in-${m.id}`}>{m.nome}</Label>
          </Inline>
        ))}
      </Inline>
      {(mudou || !d.url) && <div><Button type="button" size="sm" disabled={ocupado || ids.length === 0} onClick={() => agir(() => chamar('PUT', 'pedido-internet', { materiais: ids }), ['internet'])}>{d.url ? 'Salvar' : 'Criar o link'}</Button></div>}
    </Cartao>
  );
}
