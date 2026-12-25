// Rota PÚBLICA sem login: o cliente lê, aceita ou recusa a proposta (US-CRM-105).
// Charter: ./Index.charter.md · Casos: ./Index.casos.md
// Tier 0: a empresa vem do token (só o sha256 fica no banco), nunca da URL (ADR 0093). Sem o casco do sistema de propósito.

import { useState } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Download, FileText } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Segmented } from '@/Components/ui/segmented';
import { Textarea } from '@/Components/ui/textarea';
import { Grid, Inline, Stack } from '@/Components/layout';
import { brl, inteiro } from '../_components/vendasUtil';

interface Item { descricao: string; tipo: 'mensal' | 'unico'; loja: string | null; quantidade: number; preco: number; desconto_pct: number; total: number; horas: number | null }
interface OpcaoDaProposta { opcao: number; nome: string; mensal: number; unico: number; desconto: number; itens: Item[] }
interface Props {
  token: string; aviso: string | null; feito: string | null;
  proposta: { empresa: string; cliente: string; numero: number; versao: number; titulo: string; texto: string | null; valida_ate: string; situacao: string; opcao_aceita: number | null; decidida_por: string | null; decidida_em: string | null;
    comparativo: Array<{ item: string; hoje: string | null; depois: string | null }>; opcoes: OpcaoDaProposta[] };
}

function Itens({ titulo, itens, total, sufixo }: { titulo: string; itens: Item[]; total: number; sufixo: string }) {
  if (itens.length === 0) return null;
  return (
    <section aria-label={titulo}>
      <h3 className="m-0 mb-1 text-sm font-semibold">{titulo}</h3>
      <ul className="m-0 list-none divide-y divide-border p-0 text-sm">
        {itens.map((i, k) => (
          <Inline asChild key={k} align="start" justify="between" gap={4} className="py-2">
            <li>
              <span className="min-w-0"><span className="block break-words font-medium">{i.descricao}</span>
                <span className="text-muted-foreground tabular-nums">{[i.loja, `${inteiro(i.quantidade)} × ${brl(i.preco)}`, i.desconto_pct > 0 ? `menos ${i.desconto_pct.toLocaleString('pt-BR')}%` : null, i.horas ? `${i.horas} horas` : null].filter(Boolean).join(' · ')}</span></span>
              <span className="shrink-0 tabular-nums">{brl(i.total)}</span>
            </li>
          </Inline>
        ))}
      </ul>
      <Inline justify="between" gap={4} className="border-t pt-2"><span className="text-sm">Total {sufixo}</span><strong className="text-lg tabular-nums">{brl(total)}</strong></Inline>
    </section>
  );
}

export default function PropostaPublica({ token, proposta: p, aviso, feito }: Props) {
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const [escolhida, setEscolhida] = useState(p.opcao_aceita ?? p.opcoes[0]?.opcao ?? 1);
  const [recusando, setRecusando] = useState(false);
  const aceite = useForm({ opcao: escolhida, nome: '', cargo: '', li: false });
  const recusa = useForm({ motivo: '', nome: '' });
  const aberta = p.situacao === 'aberta' && !feito;
  const o = p.opcoes.find((x) => x.opcao === escolhida) ?? p.opcoes[0]!;
  const ocupado = aceite.processing || recusa.processing;
  const falta = aceite.data.nome.trim().length < 3 ? 'Escreva o seu nome para aceitar.' : !aceite.data.li ? 'Marque que leu a proposta.' : null;

  return (
    <div className="min-h-screen bg-muted/30 px-4 py-8 text-foreground">
      <Head title={`Proposta ${p.numero} · ${p.empresa}`} />
      <main className="mx-auto w-full max-w-2xl" data-contract="proposta-publica">
        <Stack gap={4}>
          <header className="text-center">
            <span className="mb-3 inline-flex size-12 items-center justify-center rounded-full bg-primary/10 text-primary"><FileText className="size-6" aria-hidden /></span>
            <p className="m-0 text-sm text-muted-foreground">{p.empresa}</p>
            <h1 className="m-0 text-2xl font-bold [text-wrap:balance]">{p.titulo}</h1>
            <p className="m-0 mt-1 text-sm text-muted-foreground">{p.cliente ? `Para ${p.cliente} · ` : ''}proposta {p.numero}{p.versao > 1 ? `, versão ${p.versao}` : ''} · válida até {p.valida_ate}</p>
          </header>

          {feito && <Alert data-contract="feito"><CheckCircle2 /><AlertTitle>Resposta enviada</AlertTitle><AlertDescription>{feito}</AlertDescription></Alert>}
          {!feito && aviso && (
            <Alert variant={p.situacao === 'aceita' ? 'default' : 'destructive'} data-contract="indisponivel">{p.situacao === 'aceita' ? <CheckCircle2 /> : <AlertTriangle />}
              <AlertTitle>{p.situacao === 'aceita' ? 'Proposta aceita' : 'Não dá para responder por este link'}</AlertTitle>
              <AlertDescription>{aviso}{p.decidida_em ? ` Resposta de ${p.decidida_por ?? 'cliente'} em ${p.decidida_em}.` : ''}</AlertDescription></Alert>
          )}
          {errors.geral && <Alert variant="destructive"><AlertTriangle /><AlertDescription>{errors.geral}</AlertDescription></Alert>}

          {p.texto && <section className="whitespace-pre-line rounded-lg border bg-card p-5 text-sm leading-relaxed shadow-sm">{p.texto}</section>}

          <section className="rounded-lg border bg-card p-5 shadow-sm" data-contract="valores" aria-label="Itens e valores">
            <Stack gap={5}>
              {p.opcoes.length > 1 && (
                <Segmented aria-label="Escolha a opção" value={String(escolhida)} onValueChange={(v) => { setEscolhida(Number(v)); aceite.setData('opcao', Number(v)); }}
                  options={p.opcoes.map((x) => ({ value: String(x.opcao), label: x.nome, disabled: !aberta && p.opcao_aceita !== null && p.opcao_aceita !== x.opcao }))} />
              )}
              <Itens titulo="Todo mês" itens={o.itens.filter((i) => i.tipo === 'mensal')} total={o.mensal} sufixo="por mês" />
              <Itens titulo="Uma vez só" itens={o.itens.filter((i) => i.tipo === 'unico')} total={o.unico} sufixo="uma vez" />
              {o.desconto > 0 && <p className="m-0 text-sm text-muted-foreground">Desconto já incluído: {brl(o.desconto)}.</p>}
            </Stack>
          </section>

          {p.comparativo.length > 0 && (
            <section className="overflow-x-auto rounded-lg border bg-card p-5 shadow-sm" data-contract="comparativo">
              <h2 className="m-0 mb-2 text-sm font-semibold">O que muda</h2>
              <table className="w-full text-left text-sm">
                <thead><tr className="border-b text-muted-foreground"><th scope="col" className="py-2 pr-3 font-medium">O quê</th><th scope="col" className="py-2 pr-3 font-medium">Hoje</th><th scope="col" className="py-2 font-medium">Depois</th></tr></thead>
                <tbody className="divide-y divide-border">{p.comparativo.map((c, i) => <tr key={i} className="align-top"><th scope="row" className="py-2 pr-3 font-medium">{c.item}</th><td className="py-2 pr-3 text-muted-foreground">{c.hoje}</td><td className="py-2">{c.depois}</td></tr>)}</tbody>
              </table>
            </section>
          )}

          {aberta && !recusando && (
            <form className="rounded-lg border bg-card p-5 shadow-sm" data-contract="aceitar" onSubmit={(e) => { e.preventDefault(); aceite.post(`/proposta/${token}/aceitar`, { preserveScroll: true }); }}>
              <Stack gap={4}>
                <h2 className="m-0 text-base font-semibold">Aceitar{p.opcoes.length > 1 ? ` ${o.nome}` : ' a proposta'}</h2>
                <Grid fit="sm" gap={3}>
                  <Stack gap={1}><Label htmlFor="nome">Seu nome completo</Label><Input id="nome" autoComplete="name" maxLength={120} value={aceite.data.nome} onChange={(e) => aceite.setData('nome', e.target.value)} aria-invalid={errors.nome ? true : undefined} aria-describedby={errors.nome ? 'nome-erro' : undefined} />{errors.nome && <p id="nome-erro" role="alert" className="m-0 text-sm text-destructive">{errors.nome}</p>}</Stack>
                  <Stack gap={1}><Label htmlFor="cargo">Cargo (opcional)</Label><Input id="cargo" autoComplete="organization-title" maxLength={80} value={aceite.data.cargo} onChange={(e) => aceite.setData('cargo', e.target.value)} /></Stack>
                </Grid>
                <Inline gap={2} align="start"><Checkbox id="li" className="mt-0.5" checked={aceite.data.li} onCheckedChange={(v) => aceite.setData('li', v === true)} /><Label htmlFor="li" className="leading-snug">Li a proposta e aceito os itens e valores acima.</Label></Inline>
                {errors.li && <p role="alert" className="m-0 text-sm text-destructive">{errors.li}</p>}
                <Grid fit="sm" gap={2}>
                  <Button type="button" variant="outline" size="lg" disabled={ocupado} onClick={() => setRecusando(true)}>Não serve</Button>
                  <Button type="submit" size="lg" disabled={ocupado || falta !== null} aria-describedby={falta ? 'falta' : undefined}>{aceite.processing ? 'Enviando…' : 'Aceitar proposta'}</Button>
                </Grid>
                {falta && <p id="falta" className="m-0 text-center text-xs text-muted-foreground">{falta}</p>}
              </Stack>
            </form>
          )}
          {aberta && recusando && (
            <form className="rounded-lg border bg-card p-5 shadow-sm" data-contract="recusar" onSubmit={(e) => { e.preventDefault(); recusa.post(`/proposta/${token}/recusar`, { preserveScroll: true }); }}>
              <Stack gap={3}>
                <Label htmlFor="motivo">O que não serviu?</Label>
                <Textarea id="motivo" rows={4} maxLength={1000} value={recusa.data.motivo} onChange={(e) => recusa.setData('motivo', e.target.value)} aria-invalid={errors.motivo ? true : undefined} />
                {errors.motivo && <p role="alert" className="m-0 text-sm text-destructive">{errors.motivo}</p>}
                <Grid fit="sm" gap={2}><Button type="button" variant="outline" size="lg" disabled={ocupado} onClick={() => setRecusando(false)}>Voltar</Button><Button type="submit" size="lg" disabled={ocupado || recusa.data.motivo.trim().length < 3}>{recusa.processing ? 'Enviando…' : 'Enviar resposta'}</Button></Grid>
              </Stack>
            </form>
          )}

          <Inline justify="center"><Button asChild variant="link" size="sm" data-contract="baixar-pdf"><a href={`/proposta/${token}/pdf`} target="_blank" rel="noreferrer"><Download aria-hidden /> Baixar em PDF</a></Button></Inline>
        </Stack>
      </main>
    </div>
  );
}
