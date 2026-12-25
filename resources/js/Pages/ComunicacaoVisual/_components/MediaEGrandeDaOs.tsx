/**
 * Na ficha da OS da gráfica média e grande (US-COMVIS-043, 045, 048, 049): combinado com o cliente, laudo de qualidade,
 * dado variável e link de andamento. Cada bloco só existe com a função ligada; quem decide é a API.
 */
import { useState, type ReactNode } from 'react';
import { ClipboardCheck, FileText, Handshake, Hash, Link2, Plus } from 'lucide-react';

import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import { Grid, Inline, Stack } from '@/Components/layout';
import { linhasDe } from './linhasDe';
import type { Agir, Enviar, Mudancas } from './MudancasDaOs';

const API = '/comunicacao-visual/api';
const brl = (n: number) => n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const dia = (iso: string | null) => (iso ? `${iso.slice(8, 10)}/${iso.slice(5, 7)}/${iso.slice(0, 4)}` : '');
interface Bloco { osId: number; m: Mudancas; podeMudar: boolean; ocupado: boolean; agir: Agir; enviar: Enviar }

function Cartao({ contrato, icone, titulo, children }: { contrato: string; icone: ReactNode; titulo: string; children: ReactNode }) {
  return (
    <Card data-contract={contrato}>
      <CardHeader><CardTitle className="text-sm font-medium"><Inline asChild gap={2}><span>{icone} {titulo}</span></Inline></CardTitle></CardHeader>
      <CardContent><Stack gap={3}>{children}</Stack></CardContent>
    </Card>
  );
}

const PROVA: Record<string, [string, 'success' | 'warning' | 'danger']> = { ok: ['Prova aprovada', 'success'], sem_prova: ['Sem prova aprovada', 'warning'], vencida: ['Prova vencida', 'danger'] };

/** O que quem produz e entrega precisa respeitar deste cliente. */
export function CombinadoDaOs({ m }: { m: Mudancas }) {
  const c = m.combinado ?? { entregar_a: null, entregar_endereco: null, pedido_cliente: null, padroes: [], multa: null };
  const parcelas = c.parcelas ?? [];
  const doCliente = m.por_conta_cliente ?? [];
  if (!c.entregar_a && !c.entregar_endereco && !c.pedido_cliente && c.padroes.length === 0 && !c.multa && parcelas.length === 0 && doCliente.length === 0) return null;
  return (
    <Cartao contrato="combinado-da-os" icone={<Handshake className="h-4 w-4 text-primary" aria-hidden="true" />} titulo="Combinado com o cliente">
      {c.multa && (
        <Alert variant="destructive">
          <AlertDescription>{c.multa.dias === 1 ? '1 dia' : `${c.multa.dias} dias`} de atraso. Pelo contrato, a multa é de {brl(c.multa.valor)}{c.multa.teto && ', que já é o teto'}.</AlertDescription>
        </Alert>
      )}
      {(c.entregar_a || c.entregar_endereco) && <p className="text-sm"><span className="text-muted-foreground">Entregar a </span>{[c.entregar_a, c.entregar_endereco].filter(Boolean).join(', ')}</p>}
      {c.pedido_cliente && <p className="text-sm"><span className="text-muted-foreground">Pedido de compra do cliente </span>{c.pedido_cliente}</p>}
      {parcelas.length > 0 && <p className="text-sm"><span className="text-muted-foreground">Saldo combinado em </span>{parcelas.length === 1 ? `1 vez, ${parcelas[0]} dias` : `${parcelas.length} vezes, ${parcelas.slice(0, -1).join(', ')} e ${parcelas[parcelas.length - 1]} dias`} depois da venda</p>}
      {doCliente.length > 0 && (
        <Stack gap={1} data-contract="por-conta-do-cliente">
          <p className="text-sm text-muted-foreground">Fica por conta do cliente</p>
          <ul className="list-disc pl-5 text-sm">{doCliente.map((x, i) => <li key={i}>{x}</li>)}</ul>
        </Stack>
      )}
      {c.padroes.length > 0 && (
        <ul className="divide-y divide-border">
          {c.padroes.map((p) => (
            <Inline asChild wrap gap={2} key={p.id}>
              <li className="py-2 text-sm">
                <span className="font-medium">{p.nome}</span><span>{p.referencia}</span>
                <Badge variant={PROVA[p.situacao]?.[1] ?? 'warning'} className="ml-auto">{PROVA[p.situacao]?.[0]}{p.vale_ate && ` até ${dia(p.vale_ate)}`}</Badge>
              </li>
            </Inline>
          ))}
        </ul>
      )}
    </Cartao>
  );
}

interface Conferencia { o_que: string; medido: string; ok: boolean }

export function Laudos({ osId, m, podeMudar, ocupado, agir, enviar }: Bloco) {
  const l = m.laudos;
  const [f, setF] = useState<{ quem: string; obs: string; v: Conferencia[] } | null>(null);
  if (!l) return null;
  const mudar = (i: number, x: Partial<Conferencia>) => f && setF({ ...f, v: f.v.map((c, k) => (k === i ? { ...c, ...x } : c)) });
  return (
    <Cartao contrato="laudos" icone={<ClipboardCheck className="h-4 w-4 text-primary" aria-hidden="true" />} titulo="Laudo de qualidade">
      {l.feitos.length === 0 && !f && <p className="text-sm text-muted-foreground">Nenhuma conferência registrada.</p>}
      {l.feitos.length > 0 && (
        <ul className="divide-y divide-border">
          {l.feitos.map((x) => (
            <Inline asChild wrap gap={2} key={x.id}>
              <li className="py-2 text-sm">
                <Badge variant={x.aprovado ? 'success' : 'danger'}>{x.aprovado ? 'Aprovado' : 'Reprovado'}</Badge>
                <span className="text-muted-foreground">{dia(x.quando)}, por {x.responsavel}</span>
                <Button type="button" size="sm" variant="ghost" className="ml-auto" asChild>
                  <a href={`${API}/laudos/${x.id}/pdf`} target="_blank" rel="noreferrer"><FileText className="mr-1 h-4 w-4" aria-hidden="true" /> Abrir em PDF</a>
                </Button>
              </li>
            </Inline>
          ))}
        </ul>
      )}
      {podeMudar && !f && <div><Button type="button" size="sm" variant="outline" onClick={() => setF({ quem: '', obs: '', v: l.sugeridas.map((o_que) => ({ o_que, medido: '', ok: false })) })}>Conferir a OS</Button></div>}
      {f && (
        <Stack asChild gap={3}>
          <form className="rounded-lg border bg-muted/30 p-4" onSubmit={(e) => { e.preventDefault(); agir(async () => { await enviar(`${API}/os/${osId}/laudos`, { responsavel: f.quem, observacoes: f.obs || null, verificacoes: f.v.filter((c) => c.o_que.trim() !== '').map((c) => ({ ...c, medido: c.medido || null })) }); setF(null); }); }}>
            {f.v.map((c, i) => (
              <Inline key={i} wrap gap={2}>
                <Input aria-label={`O que conferir ${i + 1}`} className="min-w-40 flex-1 w-auto!" maxLength={120} value={c.o_que} onChange={(e) => mudar(i, { o_que: e.target.value })} />
                <Input aria-label={`Medido ${i + 1}`} placeholder="Medido (opcional)" className="w-40!" maxLength={120} value={c.medido} onChange={(e) => mudar(i, { medido: e.target.value })} />
                <Inline gap={2}><Checkbox id={`ld-${i}`} checked={c.ok} onCheckedChange={(v) => mudar(i, { ok: v === true })} /><Label htmlFor={`ld-${i}`}>Certo</Label></Inline>
              </Inline>
            ))}
            <div><Button type="button" size="sm" variant="ghost" onClick={() => setF({ ...f, v: [...f.v, { o_que: '', medido: '', ok: false }] })}><Plus className="mr-1 h-4 w-4" aria-hidden="true" /> Outra conferência</Button></div>
            <Grid cols={2} gap={3}>
              <Stack gap={1}><Label htmlFor="ld-quem">Quem conferiu</Label><Input id="ld-quem" maxLength={120} value={f.quem} onChange={(e) => setF({ ...f, quem: e.target.value })} required /></Stack>
              <Stack gap={1}><Label htmlFor="ld-obs">Observação (opcional)</Label><Input id="ld-obs" maxLength={500} value={f.obs} onChange={(e) => setF({ ...f, obs: e.target.value })} /></Stack>
            </Grid>
            <Inline gap={2}>
              <Button type="submit" size="sm" disabled={ocupado}>{f.v.every((c) => c.o_que.trim() === '' || c.ok) ? 'Aprovar o lote' : 'Reprovar o lote'}</Button>
              <Button type="button" size="sm" variant="ghost" onClick={() => setF(null)}>Voltar</Button>
            </Inline>
          </form>
        </Stack>
      )}
    </Cartao>
  );
}

export function DadosVariaveis({ m, podeMudar, podeFechar = podeMudar, ocupado, agir, enviar }: Bloco & { /** Refazer o que falhou vale também depois da entrega. */ podeFechar?: boolean }) {
  const [aberta, setAberta] = useState<{ id: number; modo: 'lista' | 'falhou'; texto: string } | null>(null);
  const pecas = m.dados_variaveis ?? [];
  if (pecas.length === 0) return null;
  return (
    <Cartao contrato="dados-variaveis" icone={<Hash className="h-4 w-4 text-primary" aria-hidden="true" />} titulo="Nomes, números e códigos">
      <ul className="divide-y divide-border">
        {pecas.map((p) => (
          <li key={p.id} className="py-2 text-sm">
            <Stack gap={2}>
              <Inline wrap gap={2}>
                <span className="font-medium">{p.descricao}</span>
                <span className="text-muted-foreground">{p.total === 0 ? 'sem lista' : p.total === 1 ? '1 item na lista' : `${p.total} itens na lista`}</span>
                {p.falhou.length > 0 && <Badge variant="danger">{p.falhou.length === 1 ? '1 para reimprimir' : `${p.falhou.length} para reimprimir`}</Badge>}
                {podeMudar && aberta?.id !== p.id && (
                  <Inline gap={1} className="ml-auto">
                    <Button type="button" size="sm" variant="ghost" onClick={() => setAberta({ id: p.id, modo: 'lista', texto: '' })}>{p.total === 0 ? 'Colar a lista' : 'Trocar a lista'}</Button>
                    {p.total > 0 && <Button type="button" size="sm" variant="ghost" onClick={() => setAberta({ id: p.id, modo: 'falhou', texto: '' })}>Marcar os que falharam</Button>}
                  </Inline>
                )}
              </Inline>
              {p.falhou.length > 0 && (
                <Inline wrap gap={2}>
                  <span className="flex-1 text-muted-foreground">{p.falhou.slice(0, 30).map((f) => `${f.linha}. ${f.valor}`).join(' · ')}{p.falhou.length > 30 && ` e mais ${p.falhou.length - 30}`}</span>
                  {podeFechar && <Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={() => agir(() => enviar(`${API}/pecas/${p.id}/dados-variaveis/marcar`, { linhas: p.falhou.map((f) => f.linha), situacao: 'reimpresso' }))}>Já reimprimi</Button>}
                </Inline>
              )}
              {aberta?.id === p.id && (
                <Stack asChild gap={2}>
                  <form onSubmit={(e) => {
                    e.preventDefault();
                    agir(async () => {
                      await (aberta.modo === 'lista' ? enviar(`${API}/pecas/${p.id}/dados-variaveis`, { texto: aberta.texto }) : enviar(`${API}/pecas/${p.id}/dados-variaveis/marcar`, { linhas: linhasDe(aberta.texto), situacao: 'falhou' }));
                      setAberta(null);
                    });
                  }}>
                    {aberta.modo === 'lista'
                      ? <Textarea aria-label="Lista, um por linha" rows={6} placeholder="Um por linha" value={aberta.texto} onChange={(e) => setAberta({ ...aberta, texto: e.target.value })} />
                      : <Input aria-label="Linhas que falharam" placeholder="Linhas que falharam. Ex.: 3, 7-9" value={aberta.texto} onChange={(e) => setAberta({ ...aberta, texto: e.target.value })} />}
                    <Inline gap={2}>
                      <Button type="submit" size="sm" disabled={ocupado || aberta.texto.trim() === '' || (aberta.modo === 'falhou' && linhasDe(aberta.texto).length === 0)}>{aberta.modo === 'lista' ? 'Conferir e guardar' : 'Marcar'}</Button>
                      <Button type="button" size="sm" variant="ghost" onClick={() => setAberta(null)}>Voltar</Button>
                    </Inline>
                  </form>
                </Stack>
              )}
            </Stack>
          </li>
        ))}
      </ul>
    </Cartao>
  );
}

/** Onde a OS é impressa (US-COMVIS-054): a venda continua na unidade que vendeu. */
export function OndeProduzir({ osId, m, podeMudar, ocupado, agir, enviar }: Bloco) {
  const u = m.unidades;
  if (!u || u.opcoes.length < 2) return null;
  return (
    <Inline gap={2} data-contract="unidade">
      <Label htmlFor="unidade" className="text-xs text-muted-foreground">Produzir em</Label>
      <Select value={u.atual === null ? 'vendeu' : String(u.atual)} disabled={!podeMudar || ocupado} onValueChange={(v) => agir(() => enviar(`${API}/os/${osId}/unidade`, { unidade: v === 'vendeu' ? null : Number(v) }, 'PUT'))}>
        <SelectTrigger id="unidade" className="h-8 w-56"><SelectValue /></SelectTrigger>
        <SelectContent><SelectItem value="vendeu">Unidade que vendeu</SelectItem>{u.opcoes.map((o) => <SelectItem key={o.id} value={String(o.id)}>{o.nome}</SelectItem>)}</SelectContent>
      </Select>
    </Inline>
  );
}

/** Copia o link de andamento. Não manda nada ao cliente: quem envia é a pessoa. */
export function LinkDeAndamento({ osId, ocupado, agir, enviar }: Pick<Bloco, 'osId' | 'ocupado' | 'agir' | 'enviar'>) {
  const [url, setUrl] = useState<string | null>(null);
  return (
    <Stack gap={1} data-contract="link-andamento">
      {url === null
        ? <div><Button type="button" size="sm" variant="ghost" disabled={ocupado} onClick={() => agir(async () => { const r = (await enviar(`${API}/os/${osId}/andamento`, {})) as { url: string }; setUrl(r.url); await navigator.clipboard?.writeText(r.url).catch(() => undefined); })}><Link2 className="mr-1 h-4 w-4" aria-hidden="true" /> Link de andamento para o cliente</Button></div>
        : <><Input aria-label="Link de andamento" readOnly value={url} onFocus={(e) => e.target.select()} /><span className="text-xs text-muted-foreground">Copiado. O cliente vê a etapa e o prazo, sem valor.</span></>}
    </Stack>
  );
}
