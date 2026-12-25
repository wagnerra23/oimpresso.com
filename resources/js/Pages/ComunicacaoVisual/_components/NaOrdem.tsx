/** O que a ficha da OS ganhou com a comunicação visual: garantia por parte, obra com várias equipes, sugestão de agenda, portfólio e quem mudou o quê. */
import { useCallback, useEffect, useState } from 'react';
import { Link, router } from '@inertiajs/react';

import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Skeleton } from '@/Components/ui/skeleton';
import { Inline, Stack } from '@/Components/layout';
import { Recusa } from './campo';
import { API, brl, chamar, ddmm, dataDoIso, hora, medidaDigitada } from '../_lib/campo';
import { EscolherUm, LinkPronto, Painelzinho, Texto, type Opcao } from './Formulario';

/** Lê ao abrir a ficha e de novo quando `versao` muda (a ficha gravou algo). O número antigo fica até o novo chegar. Sem resposta, o bloco não aparece. */
function useDados<T>(url: string, versao = 0): [T | null, () => Promise<void>, boolean] {
  const [d, setD] = useState<T | null>(null);
  const [lendo, setLendo] = useState(true);
  const ler = useCallback(() => chamar<{ data: T }>('GET', url).then((r) => r.data).catch(() => null), [url]);
  useEffect(() => { let vivo = true; void ler().then((x) => { if (!vivo) return; if (x !== null) setD(x); setLendo(false); }); return () => { vivo = false; }; }, [ler, versao]);
  return [d, async () => { const x = await ler(); if (x !== null) setD(x); }, lendo];
}
function useEnvio() {
  const [ocupado, setOcupado] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const enviar = async (f: () => Promise<void>) => { setOcupado(true); setErro(null); try { await f(); } catch (e) { setErro(e instanceof Error ? e.message : 'Não deu certo.'); } finally { setOcupado(false); } };
  return { ocupado, erro, enviar };
}

export function GarantiaPorParte({ osId, versao }: { osId: number; versao?: number }) {
  const [partes] = useDados<{ parte: string; vale_ate: string; vencida: boolean }[]>(`${API}/os/${osId}/garantias`, versao);
  if (!partes?.length) return null;
  return (
    <Card data-contract="garantia-por-parte"><CardHeader><CardTitle className="text-sm font-medium">Garantia de cada parte</CardTitle></CardHeader><CardContent>
      <ul className="text-sm">{partes.map((p) => <li key={p.parte}><Inline gap={2}><span>{p.parte}</span><Badge variant={p.vencida ? 'neutral' : 'success'}>{p.vencida ? 'Venceu em' : 'Até'} {dataDoIso(p.vale_ate)}</Badge></Inline></li>)}</ul>
    </CardContent></Card>
  );
}

interface Saldo { total: string; recebido: string; saldo: string; a_mais: string; devolver: string; estornado?: string; cancelada: boolean; faturada: boolean; vira_venda?: boolean; sugerido?: string; recebimentos: { id: number; valor: string; forma: string; dia: string; na_venda: string | null }[]; formas: Record<string, string> }
const novaChave = () => (typeof crypto !== 'undefined' && 'randomUUID' in crypto ? crypto.randomUUID() : null);
/** Quanto o cliente já pagou e quanto falta (US-COMVIS-081). Quem não vê valor recebe 403 e o bloco não aparece. */
export function SaldoDaOs({ osId, versao }: { osId: number; versao?: number }) {
  const [s, recarregar, lendo] = useDados<Saldo>(`${API}/os/${osId}/saldo`, versao);
  const { ocupado, erro, enviar } = useEnvio();
  const [f, setF] = useState({ valor: '', forma: '', dia: '' });
  const [aberto, setAberto] = useState(false);
  // Um número por registro: se a resposta se perder e a pessoa mandar o mesmo de novo, o servidor não grava duas vezes.
  const [chave, setChave] = useState(novaChave);
  const mudar = (x: Partial<typeof f>) => { setF({ ...f, ...x }); setChave(novaChave()); };
  const [engano, setEngano] = useState<number | null>(null);
  if (!s && lendo) { // guarda o lugar: o cartão não empurra a ficha quando chega
    return <Card data-contract="saldo-da-os" id="sinal-e-saldo"><CardHeader><CardTitle className="text-sm font-medium">Sinal e saldo</CardTitle></CardHeader><CardContent><Stack gap={3} aria-label="Lendo o saldo"><Skeleton className="h-5 w-2/3" /><Skeleton className="h-9 w-40" /></Stack></CardContent></Card>;
  }
  if (!s || (s.cancelada && Number(s.total) === 0 && s.recebimentos.length === 0)) return null;
  const falta = Number(s.saldo);
  const devolver = Number(s.devolver);
  const mandar = (url: string, corpo: Record<string, unknown>) => void enviar(async () => { await chamar('POST', url, corpo); await recarregar(); setAberto(false); setEngano(null); setF({ valor: '', forma: '', dia: '' }); setChave(novaChave()); router.reload({ only: ['os', 'mudancas', 'travas'] }); });
  return (
    <Card data-contract="saldo-da-os" id="sinal-e-saldo" className="scroll-mt-20"><CardHeader><Inline wrap gap={2}><CardTitle className="text-sm font-medium">Sinal e saldo</CardTitle><Badge variant={falta !== 0 ? 'warning' : 'success'}>{devolver > 0 ? `Devolver ${brl(devolver)}` : falta > 0 ? `Falta ${brl(falta)}` : 'Tudo certo'}</Badge></Inline></CardHeader><CardContent><Stack gap={3}>
      <p className="text-sm tabular-nums">{s.cancelada ? 'OS cancelada. A cobrar' : 'Total'} {brl(Number(s.total))}{Number(s.a_mais) > 0 && `, com ${brl(Number(s.a_mais))} combinados depois do orçamento`}. Recebido {brl(Number(s.recebido))}{Number(s.estornado) > 0 && `, já sem ${brl(Number(s.estornado))} estornados na venda`}.</p>
      {s.recebimentos.length > 0 && <ul className="divide-y divide-border text-sm">{s.recebimentos.map((r) => (
        <li key={r.id} className="py-2"><Inline wrap gap={2}><span>{dataDoIso(r.dia)}</span><span className="tabular-nums">{brl(Math.abs(Number(r.valor)))}</span><span className="text-muted-foreground">{Number(r.valor) < 0 ? `Devolvido, ${r.forma}` : r.forma}</span>
          {r.na_venda ? <Badge variant="neutral" className="ml-auto">{r.na_venda === r.valor ? 'Na venda' : `${brl(Number(r.na_venda))} na venda`}</Badge> : engano !== r.id && <Button type="button" size="sm" variant="ghost" className="ml-auto" disabled={ocupado} onClick={() => setEngano(r.id)}>Foi engano</Button>}</Inline>
          {engano === r.id && (
            <Inline wrap gap={2} role="group" aria-label="Desfazer o registro" className="mt-2 rounded-lg border bg-muted/30 p-3">
              <span className="flex-1">Desfazer {Number(r.valor) < 0 ? 'a devolução' : 'o recebimento'} de {brl(Math.abs(Number(r.valor)))}? Fica anotado quem desfez e quando.</span>
              <Button type="button" size="sm" variant="destructive" disabled={ocupado} onClick={() => mandar(`${API}/recebimentos/${r.id}/desfazer`, {})}>Desfazer</Button>
              <Button type="button" size="sm" variant="ghost" onClick={() => setEngano(null)}>Voltar</Button>
            </Inline>
          )}</li>
      ))}</ul>}
      {s.faturada && devolver <= 0 ? <p className="text-sm text-muted-foreground">A OS já virou venda: receba o saldo por ela.</p> : (falta > 0 || devolver > 0) && !aberto && <div><Button type="button" size="sm" variant="outline" onClick={() => { setF({ valor: (devolver > 0 ? s.devolver : s.sugerido ?? '').replace('.', ','), forma: '', dia: '' }); setAberto(true); }}>{devolver > 0 ? 'Registrar devolução' : 'Registrar pagamento'}</Button></div>}
      {aberto && devolver > 0 && (
        <Painelzinho nome="Registrar devolução" enviar="Registrar" ocupado={ocupado} pronto={f.valor.trim() !== '' && f.forma !== ''} onVoltar={() => setAberto(false)} onEnviar={() => mandar(`${API}/os/${osId}/devolucoes`, { valor: medidaDigitada(f.valor), forma: f.forma, chave })}>
          <Inline wrap align="end" gap={3}><Texto id="sd-volta" rotulo="Quanto devolveu (R$)" valor={f.valor} onMudar={(valor) => mudar({ valor })} inputMode="decimal" /><EscolherUm id="sd-como" rotulo="Como devolveu" valor={f.forma} onMudar={(forma) => mudar({ forma })} opcoes={s.formas} /></Inline>
          <p className="text-xs text-muted-foreground">Só registra o que você já devolveu ao cliente.</p>
        </Painelzinho>
      )}
      {aberto && devolver <= 0 && (
        <Painelzinho nome="Registrar pagamento" enviar="Registrar" ocupado={ocupado} pronto={f.valor.trim() !== '' && f.forma !== ''} onVoltar={() => setAberto(false)} onEnviar={() => mandar(`${API}/os/${osId}/recebimentos`, { valor: medidaDigitada(f.valor), forma: f.forma, dia: f.dia || null, chave })}>
          <Inline wrap align="end" gap={3}><Texto id="sd-valor" rotulo="Quanto pagou (R$)" valor={f.valor} onMudar={(valor) => mudar({ valor })} inputMode="decimal" /><EscolherUm id="sd-forma" rotulo="Como pagou" valor={f.forma} onMudar={(forma) => mudar({ forma })} opcoes={s.formas} /><Texto id="sd-dia" rotulo="Dia. Vazio: hoje" tipo="date" valor={f.dia} onMudar={(dia) => mudar({ dia })} /></Inline>
          <p className="text-xs text-muted-foreground">{s.vira_venda ? 'O valor já aparece no Financeiro, no dia do pagamento. Quando a OS virar venda, ele entra nela como pagamento: não lance de novo.' : 'Fica anotado só nesta OS: não entra no caixa nem no Financeiro. Lá, lance uma vez só, no pagamento da venda deste pedido.'}</p>
        </Painelzinho>
      )}
      <Recusa erro={erro} />
    </Stack></CardContent></Card>
  );
}

interface Obra { responsavel: { id: number; nome: string } | null; avanco: number | null; equipes: { id: number; inicio: string; fim: string | null; status: string; filial_id: number | null; filial: string | null; terceirizado: string | null; pessoas: string[] }[]; filiais: Opcao[]; pessoas: Opcao[] }
export function ObraDaOs({ osId, podeMudar, versao }: { osId: number; podeMudar: boolean; versao?: number }) {
  const [o, recarregar] = useDados<Obra>(`${API}/os/${osId}/obra`, versao);
  const { ocupado, erro, enviar } = useEnvio();
  if (!o || o.equipes.length === 0) return null;
  const mudar = (url: string, corpo: Record<string, unknown>) => void enviar(async () => { await chamar('PUT', url, corpo); await recarregar(); });
  const comFilial = o.filiais.length > 1;
  return (
    <Card data-contract="obra"><CardHeader><Inline wrap gap={2}><CardTitle className="text-sm font-medium">Equipes na obra</CardTitle>{o.avanco !== null && <Badge variant="info">{o.avanco}% feito</Badge>}<span className="text-sm text-muted-foreground">{o.responsavel ? `Responsável: ${o.responsavel.nome}` : 'Sem responsável'}</span></Inline></CardHeader><CardContent><Stack gap={3}>
      <ul className="divide-y divide-border text-sm">{o.equipes.map((e) => (
        <li key={e.id} className="py-2"><Inline wrap gap={2}><span>{ddmm(e.inicio)} {hora(e.inicio)}</span><span className="font-medium">{e.terceirizado ?? (e.pessoas.join(', ') || 'Sem equipe')}</span>{e.filial && <Badge variant="neutral">{e.filial}</Badge>}
          {podeMudar && comFilial && !['concluida', 'cancelada'].includes(e.status) && <div className="ml-auto"><EscolherUm id={`fi-${e.id}`} rotulo="Filial que faz" valor={e.filial_id ? String(e.filial_id) : ''} onMudar={(v) => mudar(`${API}/instalacoes/${e.id}/filial`, { filial_id: Number(v) })} opcoes={o.filiais} /></div>}</Inline></li>
      ))}</ul>
      {podeMudar && o.equipes.some((e) => !['concluida', 'cancelada'].includes(e.status)) && <EscolherUm id="ob-resp" rotulo="Responsável por todas as equipes" valor={o.responsavel ? String(o.responsavel.id) : ''} onMudar={(v) => mudar(`${API}/os/${osId}/obra`, { pessoa_id: Number(v) })} opcoes={o.pessoas} />}
      {ocupado && <span className="text-xs text-muted-foreground">Salvando</span>}
      <Recusa erro={erro} />
    </Stack></CardContent></Card>
  );
}

interface Sugestao { inicio: string; fim: string; equipe: { id: number; nome: string }[]; motivos: string[] }
export function SugerirAgenda({ osId }: { osId: number }) {
  const { ocupado, erro, enviar } = useEnvio();
  const [lista, setLista] = useState<Sugestao[] | null>(null);
  return (
    <Stack gap={2} data-contract="sugerir-agenda">
      <div><Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={() => void enviar(async () => setLista((await chamar<{ data: Sugestao[] }>('POST', `${API}/os/${osId}/sugerir-agenda`, {})).data))}>Sugerir dia e equipe</Button></div>
      <Recusa erro={erro} />
      {lista && <ol className="space-y-2 text-sm">{lista.map((s, i) => (
        <li key={i} className="rounded-lg border bg-muted/30 p-3"><Inline wrap gap={2}><span className="font-medium">{dataDoIso(s.inicio)}, das {hora(s.inicio)} às {hora(s.fim)}</span><span>{s.equipe.map((e) => e.nome).join(', ')}</span>
          <Button asChild size="sm" variant="ghost" className="ml-auto"><Link href={`/comunicacao-visual/agenda?${new URLSearchParams({ os: String(osId), semana: s.inicio.slice(0, 10) })}`}>Abrir na agenda</Link></Button></Inline><ul className="list-disc pl-5 text-muted-foreground">{s.motivos.map((m) => <li key={m}>{m}</li>)}</ul></li>
      ))}</ol>}
    </Stack>
  );
}

export function PedirPortfolio({ osId, sugestao }: { osId: number; sugestao: string }) {
  const { ocupado, erro, enviar } = useEnvio();
  const [titulo, setTitulo] = useState(sugestao);
  const [link, setLink] = useState<string | null>(null);
  return (
    <Card data-contract="portfolio"><CardHeader><CardTitle className="text-sm font-medium">Usar as fotos no portfólio</CardTitle></CardHeader><CardContent><Stack gap={3}>
      <Painelzinho nome="Pedir as fotos para o portfólio" enviar="Gerar o link do pedido" ocupado={ocupado} pronto={titulo.trim() !== ''} onEnviar={() => void enviar(async () => setLink((await chamar<{ link: string }>('POST', `${API}/os/${osId}/portfolio`, { titulo })).link))}><Texto id="pf-titulo" rotulo="Nome do trabalho" valor={titulo} onMudar={setTitulo} maxLength={120} /></Painelzinho>
      <p className="text-xs text-muted-foreground">A foto só entra depois que o cliente autoriza pelo link.</p>
      <Recusa erro={erro} />
      {link && <LinkPronto link={link} para="o cliente autorizar" />}
    </Stack></CardContent></Card>
  );
}

interface Mudou { quando: string; quem: string | null; o_que: string; antes: string | null; depois: string | null }
export function QuemMudou({ osId }: { osId: number }) {
  const { ocupado, erro, enviar } = useEnvio();
  const [lista, setLista] = useState<Mudou[] | null>(null);
  return (
    <Card data-contract="quem-mudou"><CardHeader><CardTitle className="text-sm font-medium">Quem mudou data, medida e situação</CardTitle></CardHeader><CardContent><Stack gap={2}>
      {lista === null && <div><Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={() => void enviar(async () => setLista((await chamar<{ data: Mudou[] }>('GET', `${API}/os/${osId}/historico`)).data))}>Ver as mudanças</Button></div>}
      <Recusa erro={erro} />
      {lista?.length === 0 && <p className="text-sm text-muted-foreground">Nada mudou nesta OS.</p>}
      {!!lista?.length && <ul className="divide-y divide-border text-sm">{lista.map((m, i) => <li key={i} className="py-1">{dataDoIso(m.quando)} {hora(m.quando)}, {m.quem ?? 'sistema'}: <b>{m.o_que}</b>{m.antes ? ` de ${m.antes}` : ''}{m.depois ? `${m.antes ? ' para' : ':'} ${m.depois}` : ''}</li>)}</ul>}
    </Stack></CardContent></Card>
  );
}
