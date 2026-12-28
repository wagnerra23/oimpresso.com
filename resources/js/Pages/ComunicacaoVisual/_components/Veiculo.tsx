/**
 * Vistoria, vaga, devolução e histórico do veículo na ficha da OS (US-COMVIS-068), com a função "envelopamento" ligada.
 * Quem decide é a API; aqui a pessoa preenche na ordem do trabalho.
 */
import { useState } from 'react';

import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { QuadroAssinatura } from '@/Components/shared/QuadroAssinatura';
import { Grid, Inline, Stack } from '@/Components/layout';
import { BotaoDeFoto, CampoRotulado, Recusa } from './campo';
import { API, chamar, ddmm, dataDoIso, hora, medidaDigitada, ate3Casas } from '../_lib/campo';
import { comPrefixo } from './rotulos';

export interface VeiculoNaOs {
  id: number; placa: string | null; devolvida_em: string | null;
  km?: number | null; vistoria_por?: string | null; vistoria_em?: string | null; devolver_em?: string | null; atrasado?: boolean; vaga?: string | null; vaga_de?: string | null; vaga_ate?: string | null;
  cuidados?: string | null; fotos?: { id: number; url: string; legenda: string | null }[];
}
interface Props { v: VeiculoNaOs; conferir: Record<string, string>; cuidados: string; pode: boolean; ocupado: boolean; agir: (f: () => Promise<void>) => void }
interface Antes { os_id: number; os: string; veiculo: string; km: number | null; entrou: string; saiu: string | null; dano: string | null; feito: string[] }

const local = (iso: string | null | undefined) => (iso ? iso.slice(0, 16) : '');

export function Veiculo({ v, conferir, cuidados, pode, ocupado, agir }: Props) {
  const [aba, setAba] = useState<'vistoria' | 'vaga' | 'devolver' | null>(null);
  const [f, setF] = useState({ km: v.km != null ? String(v.km) : '', nome: '', png: null as string | null, aceite: false, vaga: v.vaga ?? '', de: local(v.vaga_de), ate: local(v.vaga_ate), prazo: local(v.devolver_em), quem: '', itens: [] as string[], cuidados, semVistoria: false });
  const [antes, setAntes] = useState<Antes[] | null>(null);
  const erroDaVaga = f.vaga.trim() !== '' && f.de !== '' && f.ate !== '' && f.ate <= f.de ? 'A saída da vaga tem de ser depois da entrada.'
    : f.vaga.trim() !== '' && f.ate !== '' && f.prazo !== '' && f.prazo < f.ate ? 'O veículo sai da vaga depois da hora de devolver. Acerte uma das duas.' : null;
  const url = `${API}/veiculos/${v.id}`;
  const fazer = (g: () => Promise<unknown>) => agir(async () => { await g(); setAba(null); });
  return (
    <Stack gap={2} data-contract="veiculo">
      <Inline wrap gap={2} className="text-xs text-muted-foreground">
        {v.km != null && <span>{v.km.toLocaleString('pt-BR')} km</span>}
        <Badge variant={v.vistoria_em ? 'success' : v.devolvida_em ? 'neutral' : 'warning'}>{v.vistoria_em ? `Vistoria assinada por ${v.vistoria_por}` : v.devolvida_em ? 'Devolvido sem vistoria assinada' : 'Falta a vistoria assinada'}</Badge>
        {v.vaga && !v.devolvida_em && <span>{v.vaga}: {ddmm(v.vaga_de!)} {hora(v.vaga_de!)} a {ddmm(v.vaga_ate!)} {hora(v.vaga_ate!)}</span>}
        {v.devolver_em && !v.devolvida_em && <Badge variant={v.atrasado ? 'destructive' : 'info'}>{v.atrasado ? 'Atrasado: era' : 'Devolver'} {ddmm(v.devolver_em)} {hora(v.devolver_em)}</Badge>}
      </Inline>
      {(v.fotos ?? []).length > 0 && <Inline wrap gap={2}>{v.fotos!.map((x) => <a key={x.id} href={x.url} target="_blank" rel="noreferrer"><img src={x.url} alt={x.legenda ?? 'Foto do veículo'} className="h-16 w-16 rounded object-cover" loading="lazy" /></a>)}</Inline>}
      {v.cuidados && <p className="text-xs text-muted-foreground">Cuidados passados: {v.cuidados}</p>}
      <Inline wrap gap={2}>
        {pode && !v.devolvida_em && !v.vistoria_em && <Button type="button" size="sm" onClick={() => setAba('vistoria')}>Fazer vistoria</Button>}
        {pode && !v.devolvida_em && <Button type="button" size="sm" variant="outline" onClick={() => setAba('vaga')}>Vaga e prazo</Button>}
        {pode && !v.devolvida_em && <Button type="button" size="sm" variant="outline" onClick={() => setAba('devolver')}>Conferir e devolver</Button>}
        {v.placa && antes !== null && <Button type="button" size="sm" variant="ghost" onClick={() => setAntes(null)}>Esconder o histórico</Button>}
        {v.placa && antes === null && <Button type="button" size="sm" variant="ghost" onClick={() => void chamar<{ data: Antes[] }>('GET', `${API}/veiculos?placa=${v.placa}`).then((r) => setAntes(r.data)).catch(() => setAntes([]))}>Histórico da placa</Button>}
      </Inline>
      {antes && (
        <Stack gap={1}>
        <p className="text-sm font-medium">Histórico da placa {v.placa}</p>
        {antes.length === 0 && <p className="text-sm text-muted-foreground">Nenhum serviço anterior nesta placa.</p>}
        <ul className="divide-y divide-border text-sm" aria-label={`Histórico de ${v.placa}`}>
          {antes.map((a) => <li key={a.os_id} className="py-1"><a className="font-medium hover:underline" href={`/comunicacao-visual/ordens/${a.os_id}`}>{comPrefixo(a.os)}</a> <span className="text-muted-foreground">{[dataDoIso(a.entrou), a.km != null && `${a.km.toLocaleString('pt-BR')} km`, a.feito.join(', '), a.dano && `dano: ${a.dano}`].filter(Boolean).join(' · ')}</span></li>)}
        </ul>
        </Stack>
      )}
      {aba === 'vistoria' && (
        <Stack asChild gap={3} className="rounded-lg border bg-muted/30 p-4">
          <form aria-label="Vistoria" onSubmit={(e) => { e.preventDefault(); fazer(async () => { await chamar('PUT', url, { km: Math.round(medidaDigitada(f.km)) }); await chamar('POST', `${url}/vistoria`, { nome: f.nome, png: f.png, aceite: f.aceite }); }); }}>
            <CampoRotulado id={`km-${v.id}`} rotulo="Quilometragem"><Input id={`km-${v.id}`} inputMode="numeric" required value={f.km} onChange={(e) => setF({ ...f, km: e.target.value })} /></CampoRotulado>
            <BotaoDeFoto rotulo="Foto de avaria" ocupado={ocupado} onEscolher={(a) => { const d = new FormData(); d.append('dono', 'peca'); d.append('dono_id', String(v.id)); d.append('momento', 'avaria'); d.append('arquivo', a); agir(async () => { await chamar('POST', `${API}/fotos`, d); }); }} />
            <QuadroAssinatura onChange={(png) => setF((x) => ({ ...x, png }))} disabled={ocupado} rotulo="Assinatura do cliente na vistoria" />
            <CampoRotulado id={`vn-${v.id}`} rotulo="Nome de quem assinou"><Input id={`vn-${v.id}`} required maxLength={120} value={f.nome} onChange={(e) => setF({ ...f, nome: e.target.value })} /></CampoRotulado>
            <Inline asChild gap={2} align="start" className="text-sm"><Label className="font-normal"><Checkbox checked={f.aceite} onCheckedChange={(x) => setF({ ...f, aceite: x === true })} />O cliente concorda com o estado anotado e que a assinatura fique guardada.</Label></Inline>
            <Inline gap={2}><Button type="submit" size="sm" disabled={ocupado || !f.png || !f.aceite || f.nome.trim() === '' || f.km.trim() === ''}>Salvar vistoria</Button><Button type="button" size="sm" variant="ghost" onClick={() => setAba(null)}>Voltar</Button></Inline>
          </form>
        </Stack>
      )}
      {aba === 'vaga' && (
        <Stack asChild gap={3} className="rounded-lg border bg-muted/30 p-4">
          <form aria-label="Vaga e prazo" onSubmit={(e) => { e.preventDefault(); fazer(async () => { if (f.vaga.trim()) await chamar('POST', `${url}/vaga`, { vaga: f.vaga, de: f.de, ate: f.ate }); if (f.prazo) await chamar('PUT', url, { devolver_em: f.prazo }); }); }}>
            <Grid cols={2} gap={3}>
              <CampoRotulado id={`vg-${v.id}`} rotulo="Vaga"><Input id={`vg-${v.id}`} maxLength={40} placeholder="Box 1" value={f.vaga} onChange={(e) => setF({ ...f, vaga: e.target.value })} /></CampoRotulado>
              <CampoRotulado id={`vp-${v.id}`} rotulo="Devolver ao cliente"><Input id={`vp-${v.id}`} type="datetime-local" value={f.prazo} onChange={(e) => setF({ ...f, prazo: e.target.value })} /></CampoRotulado>
              <CampoRotulado id={`vd-${v.id}`} rotulo="Entra na vaga"><Input id={`vd-${v.id}`} type="datetime-local" required={f.vaga.trim() !== ''} value={f.de} onChange={(e) => setF({ ...f, de: e.target.value })} /></CampoRotulado>
              <CampoRotulado id={`va-${v.id}`} rotulo="Sai da vaga"><Input id={`va-${v.id}`} type="datetime-local" required={f.vaga.trim() !== ''} value={f.ate} onChange={(e) => setF({ ...f, ate: e.target.value })} /></CampoRotulado>
            </Grid>
            {erroDaVaga && <p role="alert" className="text-sm text-destructive">{erroDaVaga}</p>}
            <Inline gap={2}><Button type="submit" size="sm" disabled={ocupado || erroDaVaga !== null}>Salvar</Button><Button type="button" size="sm" variant="ghost" onClick={() => setAba(null)}>Voltar</Button></Inline>
          </form>
        </Stack>
      )}
      {aba === 'devolver' && (
        <Stack asChild gap={3} className="rounded-lg border bg-muted/30 p-4">
          <form aria-label="Devolução" onSubmit={(e) => { e.preventDefault(); fazer(() => chamar('POST', `${url}/devolver`, { devolvida_a: f.quem, conferido: f.itens, cuidados: f.cuidados, ...(v.vistoria_em ? {} : { sem_vistoria: true }) })); }}>
            {Object.entries(conferir).map(([k, n]) => <Inline asChild key={k} gap={2} className="min-h-9 text-sm"><Label className="font-normal"><Checkbox checked={f.itens.includes(k)} onCheckedChange={(x) => setF({ ...f, itens: x === true ? [...f.itens, k] : f.itens.filter((i) => i !== k) })} />{n}</Label></Inline>)}
            <CampoRotulado id={`vc-${v.id}`} rotulo="Cuidados para o cliente"><Textarea id={`vc-${v.id}`} maxLength={1000} value={f.cuidados} onChange={(e) => setF({ ...f, cuidados: e.target.value })} /></CampoRotulado>
            <CampoRotulado id={`vq-${v.id}`} rotulo="Quem levou"><Input id={`vq-${v.id}`} required maxLength={120} value={f.quem} onChange={(e) => setF({ ...f, quem: e.target.value })} /></CampoRotulado>
            {!v.vistoria_em && (
              <Inline asChild gap={2} align="start" className="min-h-9 rounded-md border border-border bg-background p-3 text-sm"><Label className="font-normal"><Checkbox checked={f.semVistoria} onCheckedChange={(x) => setF({ ...f, semVistoria: x === true })} />O cliente não assinou a vistoria. Sem ela não dá para provar um risco antigo. Devolver mesmo assim.</Label></Inline>
            )}
            <Inline gap={2}><Button type="submit" size="sm" disabled={ocupado || f.itens.length < Object.keys(conferir).length || f.quem.trim() === '' || (!v.vistoria_em && !f.semVistoria)}>Devolver veículo</Button><Button type="button" size="sm" variant="ghost" onClick={() => setAba(null)}>Voltar</Button></Inline>
          </form>
        </Stack>
      )}
    </Stack>
  );
}

interface Painel { numero: number; de_m: number; ate_m: number; largura_m: number; altura_m: number; sobrepoe_m: number }

/** Mapa de montagem: a peça larga demais para a bobina sai em painéis numerados, da esquerda para a direita. */
export function MapaDePaineis({ pecas }: { pecas: { id: number; descricao: string; largura_m: number | null; altura_m: number | null }[] }) {
  const [bobina, setBobina] = useState('1,37');
  const [sobra, setSobra] = useState('0,02');
  const [mapa, setMapa] = useState<{ id: number; paineis: Painel[] } | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const com = pecas.filter((p) => (p.largura_m ?? 0) > 0 && (p.altura_m ?? 0) > 0);
  if (com.length === 0) return null;
  async function ver(p: (typeof com)[number]) {
    try {
      setErro(null);
      setMapa({ id: p.id, paineis: (await chamar<{ paineis: Painel[] }>('GET', `${API}/paineis?largura=${p.largura_m}&altura=${p.altura_m}&bobina=${medidaDigitada(bobina)}&sobreposicao=${medidaDigitada(sobra)}`)).paineis });
    } catch (e) { setErro(e instanceof Error ? e.message : 'Não deu certo.'); }
  }
  const total = mapa ? mapa.paineis[mapa.paineis.length - 1]!.ate_m : 1;
  return (
    <Stack gap={2} data-contract="paineis">
      <Inline wrap align="end" gap={2}>
        <CampoRotulado id="pn-b" rotulo="Bobina (m)"><Input id="pn-b" inputMode="decimal" className="w-24!" value={bobina} onChange={(e) => setBobina(e.target.value)} /></CampoRotulado>
        <CampoRotulado id="pn-s" rotulo="Sobreposição (m)"><Input id="pn-s" inputMode="decimal" className="w-24!" value={sobra} onChange={(e) => setSobra(e.target.value)} /></CampoRotulado>
        {com.map((p) => <Button key={p.id} type="button" size="sm" variant="outline" onClick={() => void ver(p)}>Painéis de {p.descricao}</Button>)}
      </Inline>
      <Recusa erro={erro} />
      {mapa && (
        <Stack gap={1}>
          <div className="relative h-24 rounded border border-border" role="img" aria-label={`${mapa.paineis.length} painéis`}>
            {mapa.paineis.map((p) => <span key={p.numero} className="absolute inset-y-0 border-x border-primary bg-primary/10 text-center text-sm font-semibold" style={{ left: `${(p.de_m / total) * 100}%`, width: `${(p.largura_m / total) * 100}%` }}>{p.numero}</span>)}
          </div>
          <ol className="text-sm">{mapa.paineis.map((p) => <li key={p.numero}>Painel {p.numero}: {ate3Casas(p.largura_m)} × {ate3Casas(p.altura_m)} m, começa em {ate3Casas(p.de_m)} m{p.sobrepoe_m > 0 ? `, ${ate3Casas(p.sobrepoe_m * 100)} cm por cima do ${p.numero - 1}` : ''}</li>)}</ol>
        </Stack>
      )}
    </Stack>
  );
}
