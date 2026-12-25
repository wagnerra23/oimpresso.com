/**
 * Pages/ComunicacaoVisual/Visita — a visita técnica no celular, no local (US-COMVIS-062 e 063).
 *
 * Na ordem do trabalho: chegar, responder o roteiro, medir, fotografar com cotas, concluir e levar ao orçamento. Medida
 * corrigida fica no histórico. Antes de mudar o orçamento a tela mostra o valor de antes e o de depois.
 *
 * @see Visita.charter.md · Visita.casos.md · Modules/ComunicacaoVisual/Http/Controllers/VisitaController.php
 */
import { useCallback, useMemo, useState, type FormEvent, type ReactNode } from 'react';
import { Head, router } from '@inertiajs/react';

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import { Grid, Inline, Stack } from '@/Components/layout';
import { AvisoDaFila, BotaoDeFoto, CampoRotulado, ComoChegar, Recusa } from './_components/campo';
import { API, ESTADO, brl, chamar, ddmm, depositoDoNavegador, dataDoIso, hora, medidaDigitada, ate3Casas, useAcao, useFila } from './_lib/campo';
import { FotoComCotas, type Foto } from './_components/FotoComCotas';
import { RelatorioFalado } from './_components/LeiturasComIa';
import { SimularNaFoto } from './_components/SimularNaFoto';

interface Pergunta { chave: string; pergunta: string; opcoes: 'texto' | 'numero' | 'sim_nao' | string[] }
interface Medida { id: number; descricao: string; largura_m: number; altura_m: number; quantidade: number; observacoes: string | null; material_id: number | null; orcamento_item_id: number | null; substituida_por: number | null; quem: string | null; quando: string | null }
interface Peca { id: number; descricao: string; largura_m: number; altura_m: number; quantidade: number }
type Resposta = string | number | boolean | null;
export interface PropsVisita {
  visita: { id: number; tipo: string; tipo_nome: string; status: string; inicio: string; fim: string; endereco: string | null; contato: string | null; telefone: string | null; tecnico: string | null; relatorio: string | null; cliente: string | null; taxa: { valor: number; paga: boolean; abatida: boolean } | null };
  perguntas: Pergunta[];
  respostas: Record<string, Resposta>;
  medidas: Medida[];
  fotos: Foto[];
  historico: { o_que: string; motivo: string; em: string; quem: string | null }[];
  materiais: { id: number; nome: string }[];
  pecas: Peca[];
  orcamento: { id: number; numero: string } | null;
  podeOrcar: boolean;
  podeCoordenar: boolean;
  /** US-COMVIS-078: leituras com IA e simulação da arte ligadas na empresa. */
  ia?: boolean;
  simular?: boolean;
}
interface Previa { antes: string | null; depois: string; taxa_abatida: string; situacao: 'novo' | 'aberto' | 'aceito' }

const HISTORICO: Record<string, string> = { remarcada: 'Remarcada', ausente: 'Cliente ausente', cancelada: 'Cancelada' };

export default function Visita(p: PropsVisita) {
  const v = p.visita;
  const api = `${API}/visitas/${v.id}`;
  const { ocupado, erro, agir, setErro } = useAcao();
  const recarregar = useCallback(() => router.reload({ only: ['fotos'] }), []);
  const deposito = useMemo(() => depositoDoNavegador(), []);
  const fila = useFila(deposito, recarregar);
  const [rotulo, tom] = ESTADO[v.status] ?? [v.status, 'neutral'];
  const aberta = v.status === 'agendada';
  const mede = aberta || v.status === 'feita';

  return (
    <>
      <Head title={`Visita: ${v.cliente ?? v.tipo_nome}`} />
      <PageHeader title="Visita técnica" subtitle={v.tipo_nome} />
      <div className="mx-auto w-full max-w-md space-y-4 p-4">
        <Recusa erro={erro} />
        <AvisoDaFila esperando={fila.esperando} recusa={fila.recusa} sessaoVenceu={fila.sessaoVenceu} onMandar={() => void fila.esvaziar()} />
        <Card data-contract="visita">
          <CardContent className="pt-4">
            <Stack gap={1}>
              <Inline gap={2} justify="between"><span className="text-xs text-muted-foreground">{ddmm(v.inicio)} às {hora(v.inicio)}–{hora(v.fim)}</span><Badge variant={tom}>{rotulo}</Badge></Inline>
              <b className="text-base">{v.cliente ?? v.contato ?? 'Cliente não informado'}</b>
              <ComoChegar endereco={v.endereco} telefone={v.telefone} />
              <span className="text-xs text-muted-foreground">{[v.contato, v.tecnico && `vai: ${v.tecnico}`].filter(Boolean).join(' · ')}</span>
              {v.taxa && (
                <Inline wrap gap={2} className="text-sm">
                  <span>Taxa da visita: {brl(v.taxa.valor)}{v.taxa.abatida ? ', já abatida' : v.taxa.paga ? ', paga' : ''}</span>
                  {p.podeCoordenar && !v.taxa.paga && <Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={() => agir(() => chamar('POST', `${api}/taxa-paga`, {}))}>Marcar como paga</Button>}
                </Inline>
              )}
            </Stack>
          </CardContent>
        </Card>

        {aberta && <Roteiro perguntas={p.perguntas} respostas={p.respostas} ocupado={ocupado} onSalvar={(r) => agir(() => chamar('PUT', `${api}/respostas`, { respostas: r }))} />}
        <Medidas p={p} pode={mede} ocupado={ocupado} onErro={setErro} onMedir={(d) => agir(() => chamar('POST', `${api}/medidas`, d))} />

        <Card data-contract="fotos">
          <CardHeader><CardTitle>Fotos do local</CardTitle></CardHeader>
          <CardContent>
            <Stack gap={4}>
              {p.fotos.map((f) => <FotoComCotas key={f.id} foto={f} podeMarcar={mede} ocupado={ocupado} onSalvar={(c) => void agir(() => chamar('PUT', `${API}/fotos/${f.id}`, { marcacoes: c }))} />)}
              {mede && <BotaoDeFoto rotulo="Tirar foto" ocupado={ocupado} onEscolher={(a) => void fila.enviar(`${API}/fotos`, [['dono', 'visita'], ['dono_id', String(v.id)], ['arquivo', a]], 'foto do local').catch((e: Error) => setErro(e.message))} />}
              {!mede && p.fotos.length === 0 && <span className="text-sm text-muted-foreground">Nenhuma foto.</span>}
            </Stack>
          </CardContent>
        </Card>

        {p.simular && p.podeCoordenar && <Card data-contract="simulacao"><CardHeader><CardTitle>Simular a arte na foto</CardTitle></CardHeader><CardContent><SimularNaFoto /></CardContent></Card>}
        {v.relatorio && <Card><CardHeader><CardTitle>Relatório</CardTitle></CardHeader><CardContent className="whitespace-pre-wrap text-sm">{v.relatorio}</CardContent></Card>}
        {aberta && <Encerrar p={p} ocupado={ocupado} agir={agir} api={api} />}
        {v.status === 'ausente' && p.podeCoordenar && <Remarcar ocupado={ocupado} agir={agir} api={api} />}
        {v.status === 'feita' && <Orcar p={p} api={api} />}
        {p.historico.length > 0 && (
          <Card data-contract="historico"><CardHeader><CardTitle>Histórico</CardTitle></CardHeader><CardContent>
            <ul className="space-y-1 text-sm">{p.historico.map((h, i) => <li key={i}><b>{HISTORICO[h.o_que] ?? h.o_que}</b> em {dataDoIso(h.em)}{h.quem ? `, por ${h.quem}` : ''}: {h.motivo}</li>)}</ul>
          </CardContent></Card>
        )}
      </div>
    </>
  );
}

function Roteiro({ perguntas, respostas, ocupado, onSalvar }: { perguntas: Pergunta[]; respostas: Record<string, Resposta>; ocupado: boolean; onSalvar: (r: Record<string, Resposta>) => Promise<boolean> }) {
  const [r, setR] = useState<Record<string, Resposta>>(respostas);
  const muda = (c: string, v: Resposta) => setR((a) => ({ ...a, [c]: v }));
  const faltam = perguntas.filter((q) => r[q.chave] === undefined || r[q.chave] === null || r[q.chave] === '').length;
  return (
    <Card data-contract="roteiro">
      <CardHeader><CardTitle>O que olhar no local{faltam > 0 ? ` (faltam ${faltam})` : ''}</CardTitle></CardHeader>
      <CardContent>
        <Stack asChild gap={3}>
          <form onSubmit={(e) => { e.preventDefault(); const c = { ...r }; perguntas.forEach((q) => { if (q.opcoes === 'numero' && typeof c[q.chave] === 'string' && c[q.chave] !== '') c[q.chave] = medidaDigitada(String(c[q.chave])); }); void onSalvar(c); }}>
            {perguntas.map((q) => (
              <CampoRotulado key={q.chave} id={`rot-${q.chave}`} rotulo={q.pergunta}>
                {q.opcoes === 'texto' || q.opcoes === 'numero' ? (
                  <Input id={`rot-${q.chave}`} inputMode={q.opcoes === 'numero' ? 'decimal' : 'text'} maxLength={255} value={String(r[q.chave] ?? '')} onChange={(e) => muda(q.chave, e.target.value)} />
                ) : (
                  <Select value={typeof r[q.chave] === 'boolean' ? (r[q.chave] ? 'sim' : 'nao') : String(r[q.chave] ?? '')} onValueChange={(x) => muda(q.chave, q.opcoes === 'sim_nao' ? x === 'sim' : x)}>
                    <SelectTrigger id={`rot-${q.chave}`} className="w-full"><SelectValue placeholder="Escolha" /></SelectTrigger>
                    <SelectContent>{(q.opcoes === 'sim_nao' ? [['sim', 'Sim'], ['nao', 'Não']] : q.opcoes.map((o) => [o, o])).map(([k, n]) => <SelectItem key={k} value={k!}>{n}</SelectItem>)}</SelectContent>
                  </Select>
                )}
              </CampoRotulado>
            ))}
            <Button type="submit" variant="outline" disabled={ocupado}>Salvar respostas</Button>
          </form>
        </Stack>
      </CardContent>
    </Card>
  );
}

function Medidas({ p, pode, ocupado, onMedir, onErro }: { p: PropsVisita; pode: boolean; ocupado: boolean; onMedir: (d: Record<string, unknown>) => Promise<boolean>; onErro: (m: string) => void }) {
  const vazio = { corrige: null as number | null, peca: '', descricao: '', l: '', a: '', q: '1', material: '', obs: '' };
  const [f, setF] = useState<typeof vazio | null>(null);
  const atuais = p.medidas.filter((m) => m.substituida_por === null);
  const semMedir = p.pecas.filter((x) => !atuais.some((m) => m.orcamento_item_id === x.id));
  const antes = (m: Medida) => p.medidas.filter((x) => x.substituida_por === m.id);
  const nome = (id: number | null) => p.materiais.find((m) => m.id === id)?.nome;
  async function salvar(e: FormEvent) {
    e.preventDefault();
    if (!f) return;
    const [l, a] = [medidaDigitada(f.l), medidaDigitada(f.a)];
    if (!(l > 0) || !(a > 0)) { onErro('Informe largura e altura em metros.'); return; }
    if (await onMedir({ corrige: f.corrige, orcamento_item_id: f.peca ? Number(f.peca) : null, descricao: f.descricao.trim() || null, largura_m: l, altura_m: a, quantidade: Number(f.q) || 1, material_id: f.material ? Number(f.material) : null, observacoes: f.obs.trim() || null })) setF(null);
  }
  return (
    <Card data-contract="medidas">
      <CardHeader><CardTitle>Medidas</CardTitle></CardHeader>
      <CardContent>
        <Stack gap={3}>
          {atuais.length === 0 && <p className="text-sm text-muted-foreground">Nada medido ainda.</p>}
          <ul className="divide-y divide-border">
            {atuais.map((m) => (
              <li key={m.id} className="py-2 text-sm">
                <Inline wrap gap={2}>
                  <span className="font-medium">{m.descricao}</span>
                  <span className="tabular-nums">{ate3Casas(m.largura_m)} × {ate3Casas(m.altura_m)} m{m.quantidade > 1 ? ` × ${m.quantidade}` : ''}</span>
                  {pode && <Button type="button" size="sm" variant="ghost" className="ml-auto" onClick={() => setF({ ...vazio, corrige: m.id, descricao: m.descricao, l: ate3Casas(m.largura_m), a: ate3Casas(m.altura_m), q: String(m.quantidade), material: m.material_id ? String(m.material_id) : '', obs: m.observacoes ?? '' })}>Corrigir</Button>}
                </Inline>
                <span className="text-xs text-muted-foreground">{[nome(m.material_id), m.quem && `por ${m.quem}`, m.quando && `${ddmm(m.quando)} ${hora(m.quando)}`, m.observacoes].filter(Boolean).join(' · ')}</span>
                {antes(m).map((x) => <span key={x.id} className="block text-xs text-muted-foreground">Antes: {ate3Casas(x.largura_m)} × {ate3Casas(x.altura_m)} m{x.quem ? `, por ${x.quem}` : ''}{x.quando ? `, ${ddmm(x.quando)} ${hora(x.quando)}` : ''}</span>)}
              </li>
            ))}
          </ul>
          {pode && !f && (
            <Stack gap={2}>
              {semMedir.map((x) => <Button key={x.id} type="button" variant="outline" size="sm" className="h-auto min-h-9 justify-start whitespace-normal text-left" onClick={() => setF({ ...vazio, peca: String(x.id), descricao: x.descricao, l: ate3Casas(x.largura_m), a: ate3Casas(x.altura_m), q: String(x.quantidade) })}>Conferir {x.descricao} (orçada com {ate3Casas(x.largura_m)} × {ate3Casas(x.altura_m)} m)</Button>)}
              <Button type="button" variant="outline" size="sm" onClick={() => setF(vazio)}>Medir outra peça</Button>
            </Stack>
          )}
          {f && (
            <Stack asChild gap={3}>
              <form onSubmit={salvar}>
                <CampoRotulado id="med-desc" rotulo="Peça"><Input id="med-desc" maxLength={255} required value={f.descricao} onChange={(e) => setF({ ...f, descricao: e.target.value })} /></CampoRotulado>
                <Grid cols={3} gap={2}>
                  <CampoRotulado id="med-l" rotulo="Largura (m)"><Input id="med-l" inputMode="decimal" value={f.l} onChange={(e) => setF({ ...f, l: e.target.value })} /></CampoRotulado>
                  <CampoRotulado id="med-a" rotulo="Altura (m)"><Input id="med-a" inputMode="decimal" value={f.a} onChange={(e) => setF({ ...f, a: e.target.value })} /></CampoRotulado>
                  <CampoRotulado id="med-q" rotulo="Peças"><Input id="med-q" inputMode="numeric" value={f.q} onChange={(e) => setF({ ...f, q: e.target.value })} /></CampoRotulado>
                </Grid>
                {!f.peca && (
                  <CampoRotulado id="med-mat" rotulo="Material">
                    <Select value={f.material} onValueChange={(x) => setF({ ...f, material: x })}><SelectTrigger id="med-mat" className="w-full"><SelectValue placeholder="Escolha depois, se não souber" /></SelectTrigger><SelectContent>{p.materiais.map((m) => <SelectItem key={m.id} value={String(m.id)}>{m.nome}</SelectItem>)}</SelectContent></Select>
                  </CampoRotulado>
                )}
                <CampoRotulado id="med-obs" rotulo="Observação"><Input id="med-obs" maxLength={500} value={f.obs} onChange={(e) => setF({ ...f, obs: e.target.value })} /></CampoRotulado>
                <Inline gap={2}><Button type="submit" disabled={ocupado}>Salvar medida</Button><Button type="button" variant="ghost" onClick={() => setF(null)}>Desistir</Button></Inline>
              </form>
            </Stack>
          )}
        </Stack>
      </CardContent>
    </Card>
  );
}

type Agir = (f: () => Promise<unknown>) => Promise<boolean>;

function Encerrar({ p, ocupado, agir, api }: { p: PropsVisita; ocupado: boolean; agir: Agir; api: string }) {
  const [relatorio, setRelatorio] = useState('');
  const [acao, setAcao] = useState<'ausente' | 'cancelar' | 'remarcar' | null>(null);
  const [motivo, setMotivo] = useState('');
  return (
    <Card data-contract="encerrar">
      <CardContent className="pt-4">
        <Stack gap={3}>
          {p.ia && <RelatorioFalado onUsar={setRelatorio} onMedida={(m) => void agir(() => chamar('POST', `${api}/medidas`, { ...m }))} />}
          <CampoRotulado id="vis-relatorio" rotulo="Relatório, se precisar"><Textarea id="vis-relatorio" maxLength={5000} value={relatorio} onChange={(e) => setRelatorio(e.target.value)} /></CampoRotulado>
          <Button type="button" className="h-11 w-full" disabled={ocupado} onClick={() => agir(() => chamar('POST', `${api}/concluir`, { relatorio: relatorio.trim() || null }))}>Concluir visita</Button>
          <Inline wrap gap={2}>
            <Button type="button" size="sm" variant="ghost" onClick={() => setAcao('ausente')}>Cliente não estava</Button>
            {p.podeCoordenar && <Button type="button" size="sm" variant="ghost" onClick={() => setAcao('remarcar')}>Remarcar</Button>}
            {p.podeCoordenar && <Button type="button" size="sm" variant="ghost" onClick={() => setAcao('cancelar')}>Cancelar visita</Button>}
          </Inline>
          {(acao === 'ausente' || acao === 'cancelar') && (
            <Stack asChild gap={2}>
              <form onSubmit={(e) => { e.preventDefault(); void agir(() => chamar('POST', `${api}/${acao}`, { motivo })); }}>
                <CampoRotulado id="vis-motivo" rotulo={acao === 'ausente' ? 'O que aconteceu' : 'Por que cancelou'}><Input id="vis-motivo" required maxLength={500} value={motivo} onChange={(e) => setMotivo(e.target.value)} /></CampoRotulado>
                <Button type="submit" size="sm" variant="outline" disabled={ocupado || motivo.trim() === ''}>{acao === 'ausente' ? 'Registrar ausência' : 'Cancelar visita'}</Button>
              </form>
            </Stack>
          )}
          {acao === 'remarcar' && <Remarcar ocupado={ocupado} agir={agir} api={api} />}
        </Stack>
      </CardContent>
    </Card>
  );
}

function Remarcar({ ocupado, agir, api }: { ocupado: boolean; agir: Agir; api: string }) {
  const [f, setF] = useState({ dia: '', de: '09:00', ate: '10:00', motivo: '' });
  return (
    <Stack asChild gap={2} data-contract="remarcar">
      <form onSubmit={(e) => { e.preventDefault(); void agir(() => chamar('POST', `${api}/remarcar`, { inicio: `${f.dia} ${f.de}`, fim: `${f.dia} ${f.ate}`, motivo: f.motivo })); }}>
        <CampoRotulado id="rem-dia" rotulo="Nova data"><Input id="rem-dia" type="date" required value={f.dia} onChange={(e) => setF({ ...f, dia: e.target.value })} /></CampoRotulado>
        <Grid cols={2} gap={2}>
          <CampoRotulado id="rem-de" rotulo="Início"><Input id="rem-de" type="time" required value={f.de} onChange={(e) => setF({ ...f, de: e.target.value })} /></CampoRotulado>
          <CampoRotulado id="rem-ate" rotulo="Fim"><Input id="rem-ate" type="time" required value={f.ate} onChange={(e) => setF({ ...f, ate: e.target.value })} /></CampoRotulado>
        </Grid>
        <CampoRotulado id="rem-motivo" rotulo="Motivo"><Input id="rem-motivo" required maxLength={500} value={f.motivo} onChange={(e) => setF({ ...f, motivo: e.target.value })} /></CampoRotulado>
        <Button type="submit" size="sm" disabled={ocupado}>Remarcar visita</Button>
      </form>
    </Stack>
  );
}

const SITUACAO = { novo: 'Cria um orçamento novo.', aberto: 'O link que o cliente tem fecha: ele precisa aceitar de novo.', aceito: 'O pedido já foi aceito: abre uma nova versão, e a OS só muda quando o cliente aceitar.' };

function Orcar({ p, api }: { p: PropsVisita; api: string }) {
  const [previa, setPrevia] = useState<Previa | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const [ocupado, setOcupado] = useState(false);
  async function fazer(f: () => Promise<void>) {
    setOcupado(true); setErro(null);
    try { await f(); } catch (e) { setErro(e instanceof Error ? e.message : 'Não deu certo.'); } finally { setOcupado(false); }
  }
  return (
    <Card data-contract="orcar">
      <CardHeader><CardTitle>{p.orcamento ? `Orçamento ${p.orcamento.numero}` : 'Orçamento'}</CardTitle></CardHeader>
      <CardContent>
        <Stack gap={3}>
          <Recusa erro={erro} />
          {p.orcamento && <a className="text-sm text-primary hover:underline" href={`/comunicacao-visual?orcamento=${p.orcamento.id}`}>Abrir o orçamento</a>}
          {p.podeOrcar && !previa && <Button type="button" disabled={ocupado} onClick={() => fazer(async () => setPrevia(await chamar<Previa>('GET', `${api}/orcamento`)))}>Levar medidas ao orçamento</Button>}
          {previa && (
            <Stack gap={2} data-contract="previa">
              <p className="text-sm">{previa.antes !== null && <>De {brl(Number(previa.antes))} para </>}<b>{brl(Number(previa.depois))}</b>{Number(previa.taxa_abatida) > 0 && `, já com ${brl(Number(previa.taxa_abatida))} da taxa da visita abatidos`}.</p>
              <p className="text-sm text-muted-foreground">{SITUACAO[previa.situacao]}</p>
              <Inline gap={2}>
                <Button type="button" disabled={ocupado} onClick={() => fazer(async () => { const r = await chamar<{ url: string }>('POST', `${api}/orcamento`, {}); router.visit(r.url); })}>Confirmar</Button>
                <Button type="button" variant="ghost" onClick={() => setPrevia(null)}>Voltar</Button>
              </Inline>
            </Stack>
          )}
        </Stack>
      </CardContent>
    </Card>
  );
}

Visita.layout = (page: ReactNode) => (
  <AppShellV2 title="Comunicação Visual" breadcrumbItems={[{ label: 'Comunicação Visual', href: '/comunicacao-visual' }, { label: 'Visitas técnicas', href: '/comunicacao-visual/visitas' }, { label: 'Visita' }]}>{page}</AppShellV2>
);
