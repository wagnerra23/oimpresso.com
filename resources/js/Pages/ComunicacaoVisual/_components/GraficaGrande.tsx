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
export interface MovimentoDoEmpenho { tipo: string; motivo: string; mudancas: string[]; quem: string | null; quando: string }
export interface DadosDoEmpenho {
  lista: { id: number; numero: string; orgao: string; contato_id?: number; vale_ate: string; vencido: boolean; historico?: MovimentoDoEmpenho[]; itens: { material_id: number; material: string; m2: number; usado: number; saldo: number; preco_m2: number }[] }[];
  clientes: Nome[];
  materiais: Nome[];
}
export interface DadosDaInternet { url: string | null; escolhidos: number[]; materiais: Nome[] }
/** No celular o cartão aperta: com o espaço da mesa, cada um gastava quase metade da tela antes do conteúdo. */
export const CARTAO_NO_CELULAR = 'gap-3 py-4 sm:gap-6 sm:py-6';

interface Bloco { ocupado: boolean; agir: AgirNoPainel }

const brl = (n: number) => n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const num = (n: number) => n.toLocaleString('pt-BR', { maximumFractionDigits: 3 });
const valor = (v: string) => parseDecimalPtBR(v);
const dia = (iso: string) => `${iso.slice(8, 10)}/${iso.slice(5, 7)}/${iso.slice(0, 4)}`;

function Cartao({ contrato, icone, titulo, acao, children }: { contrato: string; icone: ReactNode; titulo: string; acao?: ReactNode; children: ReactNode }) {
  return (
    <Card data-contract={contrato} className={CARTAO_NO_CELULAR}>
      <CardHeader className="px-4 sm:px-6"><CardTitle className="text-sm font-medium"><Inline wrap gap={2}>{icone} {titulo}{acao && <span className="ml-auto">{acao}</span>}</Inline></CardTitle></CardHeader>
      <CardContent className="px-4 sm:px-6"><Stack gap={3}>{children}</Stack></CardContent>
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

const MOVIMENTO: Record<string, string> = { correcao: 'Correção', reforco: 'Reforço', anulacao: 'Anulação' };
type Empenho = DadosDoEmpenho['lista'][number];

/** Reforço soma m² ao empenho; anulação tira, até o saldo de cada material. O servidor confere e guarda o histórico. */
function MovimentoDeEmpenho({ e, tipo, ocupado, agir, fechar }: Bloco & { e: Empenho; tipo: 'reforco' | 'anulacao'; fechar: () => void }) {
  const [m2, setM2] = useState<Record<number, string>>({});
  const [motivo, setMotivo] = useState('');
  const itens = e.itens.map((i) => ({ material_id: i.material_id, m2: valor(m2[i.material_id] ?? '') })).filter((i) => i.m2 > 0);
  const anula = tipo === 'anulacao';
  return (
    <Stack asChild gap={3}>
      <form className="mt-2 rounded-lg border bg-muted/30 p-4" aria-label={`${anula ? 'Anular' : 'Reforçar'} o empenho ${e.numero}`} onSubmit={(ev) => {
        ev.preventDefault();
        agir(async () => { await chamar('POST', `empenhos/${e.id}/movimentos`, { tipo, motivo, itens }); fechar(); }, ['empenhos']);
      }}>
        <Grid fit="sm" gap={3}>
          {e.itens.map((i) => (
            <Stack gap={1} key={i.material_id}>
              <Label htmlFor={`mv-${i.material_id}`}>{i.material} (m²)</Label>
              <Input id={`mv-${i.material_id}`} inputMode="decimal" placeholder={anula ? `até ${num(Math.max(0, i.saldo))}` : 'quanto entrou a mais'} value={m2[i.material_id] ?? ''} onChange={(ev) => setM2({ ...m2, [i.material_id]: ev.target.value })} />
            </Stack>
          ))}
          <Stack gap={1}><Label htmlFor="mv-motivo">Documento ou motivo</Label><Input id="mv-motivo" maxLength={200} value={motivo} onChange={(ev) => setMotivo(ev.target.value)} required /></Stack>
        </Grid>
        <Inline wrap gap={2}>
          <Button type="submit" size="sm" disabled={ocupado || itens.length === 0}>{anula ? 'Anular' : 'Reforçar'}</Button>
          {anula && <Button type="button" size="sm" variant="outline" onClick={() => setM2(Object.fromEntries(e.itens.map((i) => [i.material_id, i.saldo > 0 ? num(i.saldo) : ''])))}>Todo o saldo</Button>}
          <Button type="button" size="sm" variant="ghost" onClick={fechar}>Voltar</Button>
        </Inline>
      </form>
    </Stack>
  );
}

export function Empenhos({ d, ocupado, agir }: Bloco & { d: DadosDoEmpenho }) {
  const linha = { material: '', m2: '', preco: '' };
  const [f, setF] = useState<{ id: number | null; cliente: string; numero: string; vale: string; motivo: string; itens: (typeof linha)[] } | null>(null);
  const [mov, setMov] = useState<{ id: number; tipo: 'reforco' | 'anulacao' } | null>(null);
  const mudar = (i: number, x: Partial<typeof linha>) => f && setF({ ...f, itens: f.itens.map((y, k) => (k === i ? { ...y, ...x } : y)) });
  const corrigir = (e: Empenho) => {
    setMov(null);
    setF({ id: e.id, cliente: String(e.contato_id ?? ''), numero: e.numero, vale: e.vale_ate, motivo: '', itens: e.itens.map((i) => ({ material: String(i.material_id), m2: num(i.m2), preco: i.preco_m2.toFixed(2).replace('.', ',') })) });
  };
  const movimentar = (id: number, tipo: 'reforco' | 'anulacao') => { setF(null); setMov({ id, tipo }); };
  // Órgão ou material que saiu do cadastro continua escolhido na correção.
  const clientes = [...d.clientes, ...d.lista.filter((e) => e.id === f?.id && !d.clientes.some((c) => c.id === e.contato_id)).map((e) => ({ id: e.contato_id ?? 0, nome: e.orgao }))];
  const materiais = [...d.materiais, ...d.lista.filter((e) => e.id === f?.id).flatMap((e) => e.itens).filter((i) => !d.materiais.some((m) => m.id === i.material_id)).map((i) => ({ id: i.material_id, nome: i.material }))];
  return (
    <Cartao contrato="empenhos" icone={<Landmark className="h-4 w-4 text-primary" aria-hidden="true" />} titulo="Empenhos"
      acao={<Button type="button" size="sm" variant="outline" onClick={() => { setMov(null); setF({ id: null, cliente: '', numero: '', vale: '', motivo: '', itens: [linha] }); }}><Plus className="mr-1 h-4 w-4" aria-hidden="true" /> Empenho</Button>}>
      {d.lista.length === 0 && !f && !ocupado && <p className="text-sm text-muted-foreground">Nenhum empenho cadastrado.</p>}
      <ul className="divide-y divide-border">
        {d.lista.map((e) => (
          <li key={e.id} className="py-3 text-sm">
            <Stack gap={1}>
              <Inline wrap gap={2}><span className="font-medium">{e.numero}</span><span>{e.orgao}</span><Badge variant={e.vencido ? 'danger' : 'outline'} className="ml-auto">{e.vencido ? 'Venceu em' : 'Vale até'} {dia(e.vale_ate)}</Badge></Inline>
              {e.itens.map((i) => (
                <Inline key={i.material_id} gap={2}><span className="flex-1 text-muted-foreground">{i.material}, {brl(i.preco_m2)} por m²</span><span className="tabular-nums">saldo {num(i.saldo)} de {num(i.m2)} m²</span></Inline>
              ))}
              <Inline wrap gap={1}>
                <Button type="button" variant="ghost" disabled={ocupado} aria-label={`Corrigir o empenho ${e.numero}`} onClick={() => corrigir(e)}>Corrigir</Button>
                <Button type="button" variant="ghost" disabled={ocupado} aria-label={`Reforçar o empenho ${e.numero}`} onClick={() => movimentar(e.id, 'reforco')}>Reforçar</Button>
                <Button type="button" variant="ghost" disabled={ocupado || e.itens.every((i) => i.saldo <= 0)} aria-label={`Anular o empenho ${e.numero}`} onClick={() => movimentar(e.id, 'anulacao')}>Anular</Button>
              </Inline>
              {mov?.id === e.id && <MovimentoDeEmpenho key={mov.tipo} e={e} tipo={mov.tipo} ocupado={ocupado} agir={agir} fechar={() => setMov(null)} />}
              {!!e.historico?.length && (
                <details>
                  <summary className="cursor-pointer py-2 text-muted-foreground">Histórico ({e.historico.length})</summary>
                  <ul className="divide-y divide-border">
                    {e.historico.map((h, k) => (
                      <li key={k} className="py-2"><span className="font-medium">{MOVIMENTO[h.tipo] ?? h.tipo}</span> em {h.quando}{h.quem && `, ${h.quem}`}: {h.motivo}<span className="block text-muted-foreground">{h.mudancas.join(' · ')}</span></li>
                    ))}
                  </ul>
                </details>
              )}
            </Stack>
          </li>
        ))}
      </ul>
      {f && (
        <Stack asChild gap={3}>
          <form className="rounded-lg border bg-muted/30 p-4" aria-label={f.id ? 'Corrigir empenho' : 'Novo empenho'} onSubmit={(e) => {
            e.preventDefault();
            const corpo = { contato_id: Number(f.cliente), numero: f.numero, vale_ate: f.vale, itens: f.itens.map((i) => ({ material_id: Number(i.material), m2: valor(i.m2), preco_m2: valor(i.preco) })), ...(f.id ? { motivo: f.motivo } : {}) };
            agir(async () => { await chamar(f.id ? 'PUT' : 'POST', f.id ? `empenhos/${f.id}` : 'empenhos', corpo); setF(null); }, ['empenhos']);
          }}>
            <Grid fit="sm" gap={3}>
              <Escolha id="em-cli" rotulo="Órgão" v={f.cliente} aoMudar={(cliente) => setF({ ...f, cliente })} opcoes={clientes} />
              <Stack gap={1}><Label htmlFor="em-num">Número do empenho</Label><Input id="em-num" maxLength={60} value={f.numero} onChange={(e) => setF({ ...f, numero: e.target.value })} required /></Stack>
              <Stack gap={1}><Label htmlFor="em-ate">Vale até</Label><Input id="em-ate" type="date" value={f.vale} onChange={(e) => setF({ ...f, vale: e.target.value })} required /></Stack>
            </Grid>
            {f.itens.map((i, k) => (
              <Grid key={k} fit="sm" gap={3} className="items-end">
                <Escolha id={`em-m${k}`} rotulo="Material" v={i.material} aoMudar={(material) => mudar(k, { material })} opcoes={materiais} />
                <Stack gap={1}><Label htmlFor={`em-q${k}`}>m² empenhados</Label><Input id={`em-q${k}`} inputMode="decimal" value={i.m2} onChange={(e) => mudar(k, { m2: e.target.value })} required /></Stack>
                <Stack gap={1}><Label htmlFor={`em-p${k}`}>Preço por m² (R$)</Label><Input id={`em-p${k}`} inputMode="decimal" value={i.preco} onChange={(e) => mudar(k, { preco: e.target.value })} required /></Stack>
                {f.itens.length > 1 && <Button type="button" variant="ghost" aria-label={`Tirar o material ${k + 1}`} onClick={() => setF({ ...f, itens: f.itens.filter((_, x) => x !== k) })}>Tirar</Button>}
              </Grid>
            ))}
            {f.id && <Stack gap={1}><Label htmlFor="em-mot">Motivo da correção</Label><Input id="em-mot" maxLength={200} value={f.motivo} onChange={(e) => setF({ ...f, motivo: e.target.value })} required /></Stack>}
            <Inline wrap gap={2}>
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
