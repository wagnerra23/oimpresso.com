/**
 * Pages/ComunicacaoVisual/Dia — o dia da equipe de rua (US-COMVIS-064).
 *
 * O instalador vê só o que é dele, na ordem da hora, com o caminho do dia no mapa e o telefone do cliente. Quem coordena
 * vê o de todos, os treinamentos e o resumo do mês por instalador. Sem preço.
 *
 * @see Dia.charter.md · Dia.casos.md · Modules/ComunicacaoVisual/Http/Controllers/EquipeDeRuaController.php
 */
import { useState, type FormEvent, type ReactNode } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, MapPin, Route } from 'lucide-react';

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Grid, Inline, Stack } from '@/Components/layout';
import { CampoRotulado, ComoChegar, Recusa } from './_components/campo';
import { API, TREINO, chamar, dataDoIso as fmtDia, hora, ate3Casas, somaDias, useAcao } from './_lib/campo';

export interface ItemDoDia {
  tipo: string; id: number; titulo: string; inicio: string; fim: string; cliente: string | null; telefone: string | null; endereco: string | null; pessoas: string[]; veiculo: string | null;
  situacao: string; chegada: string | null; saida: string | null; href: string;
}
interface Treino { user_id: number; nome: string; tipo: string; validade: string; vencido: boolean }
export interface PropsDia { dia: string; itens: ItemDoDia[]; rota: string | null; coordena: boolean; soMeu: boolean; treinamentos: Treino[] | null; pessoas: { id: number; nome: string }[] }

const TIPO: Record<string, string> = { instalacao: 'Instalação', garantia: 'Garantia', manutencao: 'Manutenção', retirada: 'Retirada', visita: 'Visita' };
const SITUACAO: Record<string, [string, 'info' | 'warning' | 'success' | 'neutral']> = {
  agendada: ['A fazer', 'info'], em_execucao: ['No local', 'warning'], concluida: ['Feita', 'success'], feita: ['Feita', 'success'],
};

export default function Dia({ dia, itens, rota, coordena, soMeu, treinamentos, pessoas }: PropsDia) {
  const ir = (d: string, meu = soMeu) => router.get('/comunicacao-visual/dia', { dia: d, ...(coordena && meu ? { meu: 1 } : {}) }, { preserveScroll: true });
  const feitos = itens.filter((i) => ['concluida', 'feita'].includes(i.situacao)).length;
  return (
    <>
      <Head title="Comunicação Visual: dia da equipe" />
      <div data-contract="cabecalho">
        <PageHeader leading={<MapPin className="h-5 w-5 text-primary" aria-hidden="true" />} title={soMeu ? 'Meu dia' : 'Dia da equipe'} subtitle={itens.length === 0 ? 'Nada marcado.' : `${feitos} de ${itens.length} feitos.`} below={<ModuleTabs modulo="Comunicação Visual" active="meu-dia" />} />
      </div>
      <div className="mx-auto w-full max-w-3xl space-y-4 p-4">
        <Inline wrap gap={2} data-contract="dia">
          <Button type="button" variant="outline" size="sm" aria-label="Dia anterior" onClick={() => ir(somaDias(dia, -1))}><ChevronLeft className="h-4 w-4" aria-hidden="true" /></Button>
          <span className="text-sm font-medium">{fmtDia(dia)}</span>
          <Button type="button" variant="outline" size="sm" aria-label="Dia seguinte" onClick={() => ir(somaDias(dia, 1))}><ChevronRight className="h-4 w-4" aria-hidden="true" /></Button>
          {coordena && <Button type="button" variant="ghost" size="sm" onClick={() => ir(dia, !soMeu)}>{soMeu ? 'Ver a equipe toda' : 'Ver só o meu'}</Button>}
          {rota && <Button asChild size="sm" className="ml-auto"><a href={rota} target="_blank" rel="noreferrer"><Route className="h-4 w-4" aria-hidden="true" /> Caminho do dia</a></Button>}
        </Inline>
        {itens.length === 0 ? <p className="text-sm text-muted-foreground">Nenhuma instalação, visita ou manutenção neste dia.</p> : (
          <Stack asChild gap={3}><ol aria-label="Trabalhos do dia">{itens.map((i) => <Item key={`${i.tipo}-${i.id}`} i={i} dia={dia} />)}</ol></Stack>
        )}
        {coordena && !soMeu && <Desempenho dia={dia} />}
        {treinamentos && <Treinamentos lista={treinamentos} pessoas={pessoas} />}
      </div>
    </>
  );
}

function Item({ i, dia }: { i: ItemDoDia; dia: string }) {
  const [rotulo, tom] = SITUACAO[i.situacao] ?? [i.situacao, 'neutral'];
  const variosDias = i.inicio.slice(0, 10) !== i.fim.slice(0, 10);
  return (
    <li data-item={`${i.tipo}-${i.id}`}>
      <Card>
        <CardContent className="pt-4">
          <Stack gap={1}>
            <Inline wrap gap={2}>
              <span className="font-mono text-sm font-semibold">{variosDias ? `até ${fmtDia(i.fim).slice(0, 5)}` : `${hora(i.inicio)}–${hora(i.fim)}`}</span>
              <span className="text-sm text-muted-foreground">{TIPO[i.tipo] ?? i.tipo}{variosDias && i.inicio.slice(0, 10) !== dia ? ', continua' : ''}</span>
              <Badge variant={tom} className="ml-auto">{rotulo}</Badge>
            </Inline>
            <Link href={i.href} className="text-base font-semibold hover:underline">{i.cliente ?? i.titulo}</Link>
            <span className="text-xs text-muted-foreground">{[i.cliente && i.titulo, i.pessoas.join(' + '), i.veiculo].filter(Boolean).join(' · ')}</span>
            <ComoChegar endereco={i.endereco} telefone={i.telefone} />
            {i.chegada && <span className="text-xs text-muted-foreground">Chegou {hora(i.chegada)}{i.saida ? `, saiu ${hora(i.saida)}` : ''}</span>}
          </Stack>
        </CardContent>
      </Card>
    </li>
  );
}

interface Resumo { user_id: number; nome: string; instalacoes: number; refacoes: number; no_prazo: number; remarcadas: number; horas: number; a_pagar: string }

/** Só carrega quando pedem: é o mês inteiro. */
function Desempenho({ dia }: { dia: string }) {
  const [linhas, setLinhas] = useState<Resumo[] | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const de = `${dia.slice(0, 8)}01`;
  async function ver() {
    try { setErro(null); setLinhas((await chamar<{ data: Resumo[] }>('GET', `${API}/equipe-de-rua/desempenho?de=${de}&ate=${dia}`)).data); } catch (e) { setErro(e instanceof Error ? e.message : 'Não deu certo.'); }
  }
  return (
    <Card data-contract="desempenho">
      <CardHeader><CardTitle>Por instalador, de {fmtDia(de).slice(0, 5)} a {fmtDia(dia).slice(0, 5)}</CardTitle></CardHeader>
      <CardContent>
        <Recusa erro={erro} />
        {linhas === null ? <Button type="button" size="sm" variant="outline" onClick={ver}>Ver o mês</Button> : linhas.length === 0 ? <p className="text-sm text-muted-foreground">Nenhuma instalação concluída no período.</p> : (
          <div className="overflow-x-auto"><table className="w-full text-sm"><thead><tr className="text-left text-xs text-muted-foreground">{['Pessoa', 'Feitas', 'No prazo', 'Remarcadas', 'Retornos', 'Horas', 'A pagar'].map((h) => <th key={h} scope="col" className="py-1 pr-3 font-medium">{h}</th>)}</tr></thead>
            <tbody>{linhas.map((l) => <tr key={l.user_id} className="border-t border-border tabular-nums"><th scope="row" className="py-1.5 pr-3 text-left font-medium">{l.nome}</th><td>{l.instalacoes}</td><td>{l.no_prazo}</td><td>{l.remarcadas}</td><td>{l.refacoes}</td><td>{ate3Casas(l.horas)}</td><td>{Number(l.a_pagar).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })}</td></tr>)}</tbody></table></div>
        )}
      </CardContent>
    </Card>
  );
}

function Treinamentos({ lista, pessoas }: { lista: Treino[]; pessoas: { id: number; nome: string }[] }) {
  const { ocupado, erro, agir } = useAcao(['treinamentos']);
  const [f, setF] = useState({ quem: '', tipo: 'altura', validade: '' });
  function salvar(e: FormEvent) {
    e.preventDefault();
    void agir(() => chamar('PUT', `${API}/treinamentos`, { user_id: Number(f.quem), tipo: f.tipo, validade: f.validade }));
  }
  return (
    <Card id="treinamentos" className="scroll-mt-4" data-contract="treinamentos">
      <CardHeader><CardTitle>Treinamentos</CardTitle></CardHeader>
      <CardContent>
        <Stack gap={3}>
          <Recusa erro={erro} />
          {lista.length === 0 && <p className="text-sm text-muted-foreground">Nenhum cadastrado. Quem não tiver não entra em instalação que exige altura ou elétrica.</p>}
          <ul className="divide-y divide-border text-sm">{lista.map((t) => <Inline asChild gap={2} key={`${t.user_id}-${t.tipo}`}><li className="py-1.5"><span className="font-medium">{t.nome}</span><span className="text-muted-foreground">{TREINO[t.tipo] ?? t.tipo}</span><Badge variant={t.vencido ? 'destructive' : 'neutral'} className="ml-auto">{t.vencido ? 'Venceu' : 'Vale até'} {fmtDia(t.validade)}</Badge></li></Inline>)}</ul>
          <Stack asChild gap={2}>
            <form onSubmit={salvar}>
              <Grid cols={1} gap={2} className="sm:grid-cols-3">
                <CampoRotulado id="tr-quem" rotulo="Pessoa"><Select value={f.quem} onValueChange={(quem) => setF({ ...f, quem })}><SelectTrigger id="tr-quem"><SelectValue placeholder="Escolha" /></SelectTrigger><SelectContent>{pessoas.map((p) => <SelectItem key={p.id} value={String(p.id)}>{p.nome || `Pessoa ${p.id}`}</SelectItem>)}</SelectContent></Select></CampoRotulado>
                <CampoRotulado id="tr-tipo" rotulo="Treinamento"><Select value={f.tipo} onValueChange={(tipo) => setF({ ...f, tipo })}><SelectTrigger id="tr-tipo"><SelectValue /></SelectTrigger><SelectContent>{Object.entries(TREINO).map(([k, n]) => <SelectItem key={k} value={k}>{n}</SelectItem>)}</SelectContent></Select></CampoRotulado>
                <CampoRotulado id="tr-val" rotulo="Vale até"><Input id="tr-val" type="date" required value={f.validade} onChange={(e) => setF({ ...f, validade: e.target.value })} /></CampoRotulado>
              </Grid>
              <Button type="submit" size="sm" variant="outline" className="w-fit" disabled={ocupado || f.quem === '' || f.validade === ''}>Salvar treinamento</Button>
            </form>
          </Stack>
        </Stack>
      </CardContent>
    </Card>
  );
}

Dia.layout = (page: ReactNode) => (
  <AppShellV2 title="Comunicação Visual" breadcrumbItems={[{ label: 'Comunicação Visual', href: '/comunicacao-visual' }, { label: 'Dia da equipe' }]}>{page}</AppShellV2>
);
