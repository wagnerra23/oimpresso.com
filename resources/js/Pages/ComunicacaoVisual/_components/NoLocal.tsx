/**
 * O que acontece no local da instalação (US-COMVIS-064 e 065): chegada e saída, análise de risco, diário, dano, material
 * gasto e serviço a mais. Só aparece com a função ligada; quem decide é a API.
 */
import { useState, type FormEvent } from 'react';

import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import { Grid, Inline, Stack } from '@/Components/layout';
import { BotaoDeFoto, CampoRotulado, Recusa } from './campo';
import { LinkPronto } from './Formulario';
import { API, ate3Casas, brl, chamar, ddmm, hora, medidaDigitada, useAcao } from '../_lib/campo';

interface Ocorrencia { id: number; tipo: string; descricao: string; responsavel: string | null; acerto: string | null; custo: number | null; resolvida: boolean; quando: string; dados: Record<string, unknown> | null; fotos: { id: number; url: string }[] }
interface Extra { id: number; descricao: string; valor: number | null; situacao: string; decidido_por: string | null }
/** Segurança e carga da OS: quem está no local confere aqui (UC-CVRUA-25). */
interface Conferir { id: number; tipo: string; descricao: string; resolvida: boolean; por: string | null; em: string | null }
export interface CampoProps { equipe_de_rua: boolean; extras_no_local: boolean; ida: string; chegada_em: string | null; saida_em: string | null; minutos_no_local: number; pede_risco: boolean; risco_hoje?: boolean; pendencias?: Conferir[]; pode_acertar?: boolean; ocorrencias: Ocorrencia[]; extras: Extra[] }

const NOME: Record<string, string> = { dano: 'Dano', diario: 'Diário', risco: 'Análise de risco', material: 'Material gasto' };
const DE_QUEM: Record<string, string> = { cliente: 'já estava assim ou foi o cliente', grafica: 'foi a nossa equipe', terceiro: 'foi outra empresa' };
const EXTRA: Record<string, [string, 'info' | 'success' | 'neutral' | 'warning']> = { esperando: ['Esperando o cliente', 'info'], aceito: ['Aceito', 'success'], recusado: ['Recusado', 'neutral'], vencido: ['Link vencido', 'warning'], cancelado: ['Cancelado', 'neutral'] };
const RISCOS = ['Área embaixo isolada', 'Cinto e capacete em uso', 'Longe da rede elétrica', 'Andaime ou escada firme', 'Tempo sem chuva nem vento forte'];
const horas = (m: number) => `${Math.floor(m / 60)} h ${String(m % 60).padStart(2, '0')}`;

export function NoLocal({ id, campo, pode, telefone = null }: { id: number; campo: CampoProps; pode: boolean; telefone?: string | null }) {
  const { ocupado, erro, agir } = useAcao(['campo', 'instalacao', 'comprovante']);
  const [abrir, setAbrir] = useState<'dano' | 'diario' | 'risco' | 'material' | 'extra' | null>(null);
  const api = `${API}/instalacoes/${id}`;
  const noLocal = campo.chegada_em !== null && campo.saida_em === null;
  const feito = async (f: () => Promise<unknown>) => { if (await agir(f)) setAbrir(null); };
  const esquecida = noLocal && Date.now() - Date.parse(campo.chegada_em!) > 16 * 3_600_000;
  const [saiu, setSaiu] = useState((campo.chegada_em ?? '').slice(0, 16));
  const riscoHoje = campo.risco_hoje ?? campo.ocorrencias.some((o) => o.tipo === 'risco');
  const conferir = campo.pendencias ?? [];
  const abertas = conferir.filter((p) => !p.resolvida).length;
  const faltaRisco = campo.pede_risco && !riscoHoje;
  const [acerto, setAcerto] = useState<{ id: number; texto: string } | null>(null);
  const [link, setLink] = useState<{ extra: Extra | null; url: string } | null>(null);
  const riscoAqui = pode && campo.equipe_de_rua && !noLocal && faltaRisco;
  const formDeRisco = <Risco ocupado={ocupado} onDesistir={() => setAbrir(null)} onSalvar={(d) => feito(() => chamar('POST', `${api}/ocorrencias`, d))} />;
  const doisPassos = !noLocal && (abertas > 0 || (campo.equipe_de_rua && faltaRisco));
  const novoLink = (e: Extra) => void agir(async () => setLink({ extra: e, url: (await chamar<{ link: string }>('POST', `${API}/extras/${e.id}/link`, {})).link }));

  return (
    <Card data-contract="no-local">
      <CardHeader><CardTitle>No local</CardTitle></CardHeader>
      <CardContent>
        <Stack gap={3}>
          <Recusa erro={erro} />
          {conferir.length > 0 && (
            <Stack gap={1} data-contract="conferir">
              <p className="text-sm font-medium">{abertas > 0 ? `Confira antes de começar (${abertas === 1 ? 'falta 1' : `faltam ${abertas}`})` : 'Segurança e carga conferidas'}</p>
              <ul className="divide-y divide-border">
                {conferir.map((p) => (
                  <Inline asChild gap={2} key={p.id}><li className="min-h-11 py-1.5 text-sm">
                    <Checkbox id={`cf-${p.id}`} className="size-5" checked={p.resolvida} disabled={!pode || ocupado} onCheckedChange={(v) => void agir(() => chamar('PUT', `${api}/pendencias/${p.id}`, { resolvida: v === true }))} />
                    <Label htmlFor={`cf-${p.id}`} className="min-w-0 flex-1 break-words py-2 font-normal leading-snug">{p.descricao}{p.resolvida && p.por && <span className="block text-xs text-muted-foreground">{p.por}{p.em ? `, ${ddmm(p.em)} às ${hora(p.em)}` : ''}</span>}</Label>
                    <Badge variant="outline">{p.tipo === 'carga' ? 'Carga' : 'Segurança'}</Badge>
                  </li></Inline>
                ))}
              </ul>
            </Stack>
          )}
          {riscoAqui && abrir === 'risco' && formDeRisco}
          {riscoAqui && abrir !== 'risco' && (
            <Stack gap={1} data-contract="risco-primeiro">
              <p className="text-sm font-medium">Primeiro, a análise de risco de hoje.</p>
              <Button type="button" className="h-11 w-full" onClick={() => setAbrir('risco')}>Fazer a análise de risco</Button>
            </Stack>
          )}
          {campo.equipe_de_rua && (
            <>
              <Inline wrap gap={2} className="text-sm">
                <span>{noLocal ? `Chegou às ${hora(campo.chegada_em)}.` : campo.saida_em ? `Saiu às ${hora(campo.saida_em)}.` : 'Ainda não chegou.'}</span>
                {campo.minutos_no_local > 0 && <span className="text-muted-foreground">{horas(campo.minutos_no_local)} no local até aqui.</span>}
              </Inline>
              {pode && esquecida && (
                <Stack gap={1}>
                  <p className="text-sm">A saída não foi registrada no dia {ddmm(campo.chegada_em!)}. Diga a que horas a equipe saiu.</p>
                  <CampoRotulado id="nl-saiu" rotulo="Saiu em"><Input id="nl-saiu" type="datetime-local" value={saiu} onChange={(e) => setSaiu(e.target.value)} /></CampoRotulado>
                </Stack>
              )}
              {pode && <Button type="button" className="h-11 w-full" variant={noLocal || doisPassos ? 'outline' : 'default'} disabled={ocupado || doisPassos} onClick={() => agir(() => chamar('POST', `${api}/${noLocal ? 'sair' : 'chegar'}`, esquecida ? { quando: saiu.replace('T', ' ') } : {}))}>{noLocal ? 'Registrar saída' : 'Registrar chegada'}</Button>}
              {pode && doisPassos && <p className="text-xs text-muted-foreground">Libera depois {[abertas > 0 && 'de conferir a lista', faltaRisco && 'da análise de risco'].filter(Boolean).join(' e ')}.</p>}
            </>
          )}
          {campo.ocorrencias.length > 0 && (
            <ul className="divide-y divide-border text-sm">
              {campo.ocorrencias.map((o) => (
                <li key={o.id} className="py-2">
                  <Inline wrap gap={2}><b>{NOME[o.tipo] ?? o.tipo}</b><span className="text-xs text-muted-foreground">{ddmm(o.quando)} {hora(o.quando)}</span>{o.tipo === 'dano' && <Badge variant={o.resolvida ? 'success' : 'warning'} className="ml-auto">{o.resolvida ? 'Acertado' : 'Em aberto'}</Badge>}{o.dados?.desfeito_em != null && <Badge variant="neutral" className="ml-auto">Desfeito, voltou ao estoque</Badge>}{pode && o.tipo === 'material' && o.dados?.desfeito_em == null && <Button type="button" size="sm" variant="ghost" className="ml-auto" disabled={ocupado} onClick={() => void agir(() => chamar('POST', `${api}/material/${o.id}/desfazer`, {}))}>Foi engano, devolver</Button>}</Inline>
                  <span>{o.descricao}</span>
                  <span className="block text-xs text-muted-foreground">{[o.responsavel && DE_QUEM[o.responsavel], o.custo ? brl(o.custo) : null, o.acerto, ...Object.entries(o.dados ?? {}).filter(([k]) => ['clima', 'assinado_por'].includes(k)).map(([, v]) => String(v)), o.dados?.quantidade != null ? [ate3Casas(Number(o.dados.quantidade)), o.dados.unidade].filter(Boolean).join(' ') : null, o.dados?.local ? `saiu de ${String(o.dados.local)}` : null, o.dados?.avanco_pct != null ? `${String(o.dados.avanco_pct)}% pronto` : null].filter(Boolean).join(' · ')}</span>
                  {o.fotos.length > 0 && <Inline wrap gap={2} className="mt-1">{o.fotos.map((f) => <a key={f.id} href={f.url} target="_blank" rel="noreferrer"><img src={f.url} alt={`Foto: ${o.descricao}`} className="h-16 w-16 rounded object-cover" loading="lazy" /></a>)}</Inline>}
                  {o.tipo === 'dano' && !o.resolvida && campo.pode_acertar && acerto?.id !== o.id && <Button type="button" size="sm" variant="outline" className="mt-1 mr-2 h-10" onClick={() => setAcerto({ id: o.id, texto: o.acerto ?? '' })}>Marcar como acertado</Button>}
                  {acerto?.id === o.id && (
                    <Stack asChild gap={2} className="my-2"><form aria-label="Acertar o dano" onSubmit={(e) => { e.preventDefault(); void agir(() => chamar('POST', `${API}/ocorrencias/${o.id}/acerto`, { acerto: acerto.texto })).then((ok) => { if (ok) setAcerto(null); }); }}>
                      <CampoRotulado id="ac-texto" rotulo="O que foi combinado"><Input id="ac-texto" required maxLength={500} placeholder="Trocamos o vidro, cliente de acordo" value={acerto.texto} onChange={(e) => setAcerto({ ...acerto, texto: e.target.value })} /></CampoRotulado>
                      <Botoes ocupado={ocupado || acerto.texto.trim() === ''} onDesistir={() => setAcerto(null)} rotulo="Dano acertado" />
                    </form></Stack>
                  )}
                  {pode && (o.tipo === 'dano' || o.tipo === 'diario') && <BotaoDeFoto rotulo="Juntar foto" ocupado={ocupado} onEscolher={(a) => { const f = new FormData(); f.append('dono', 'ocorrencia'); f.append('dono_id', String(o.id)); f.append('arquivo', a); void agir(() => chamar('POST', `${API}/fotos`, f)); }} />}
                </li>
              ))}
            </ul>
          )}
          {campo.extras.length > 0 && (
            <ul className="divide-y divide-border text-sm" aria-label="Serviços a mais">
              {campo.extras.map((e) => { const [r, t] = EXTRA[e.situacao] ?? [e.situacao, 'neutral']; return <Inline asChild wrap gap={2} key={e.id}><li className="py-2"><span className="font-medium">{e.descricao}</span>{e.valor !== null && <span className="tabular-nums">{brl(e.valor)}</span>}<Badge variant={t} className="ml-auto">{r}{e.decidido_por ? ` por ${e.decidido_por}` : ''}</Badge>
                {pode && (e.situacao === 'esperando' || e.situacao === 'vencido') && <Inline wrap gap={2} className="basis-full"><Button type="button" size="sm" variant="outline" className="min-h-9" disabled={ocupado} onClick={() => novoLink(e)}>Gerar o link de novo</Button><Button type="button" size="sm" variant="ghost" className="min-h-9" disabled={ocupado} onClick={() => void agir(() => chamar('POST', `${API}/extras/${e.id}/cancelar`, {})).then((ok) => { if (ok && link?.extra?.id === e.id) setLink(null); })}>Cancelar o pedido</Button></Inline>}
              </li></Inline>; })}
            </ul>
          )}
          {link && (
            <Stack gap={1} data-contract="link-do-extra">
              <p className="text-sm">Mande ao cliente: a equipe só começa depois do sim dele. Vale 48 horas.{link.extra ? ' O link anterior não abre mais.' : ''}</p>
              <LinkPronto link={link.url} para="o cliente aceitar" whatsapp={{ telefone, texto: 'Olá! Este é o serviço a mais que você pediu na instalação. Confira o valor e responda por aqui:' }}><Button type="button" size="sm" variant="ghost" className="min-h-9" onClick={() => setLink(null)}>Pronto</Button></LinkPronto>
            </Stack>
          )}
          {pode && abrir === null && (
            <Inline wrap gap={2}>
              {campo.equipe_de_rua && (['risco', 'diario', 'dano', 'material'] as const).filter((t) => t !== 'risco' || !riscoAqui).map((t) => <Button key={t} type="button" size="sm" variant="outline" onClick={() => setAbrir(t)}>{NOME[t]}</Button>)}
              {campo.extras_no_local && <Button type="button" size="sm" variant="outline" onClick={() => setAbrir('extra')}>Serviço a mais</Button>}
            </Inline>
          )}
          {(abrir === 'dano' || abrir === 'diario') && <Conto tipo={abrir} ocupado={ocupado} onDesistir={() => setAbrir(null)} onSalvar={(d) => feito(() => chamar('POST', `${api}/ocorrencias`, d))} />}
          {!riscoAqui && abrir === 'risco' && formDeRisco}
          {abrir === 'material' && <Material instalacao={id} ocupado={ocupado} onDesistir={() => setAbrir(null)} onSalvar={(d) => feito(() => chamar('POST', `${api}/material`, d))} />}
          {abrir === 'extra' && <PedirExtra ocupado={ocupado} onDesistir={() => setAbrir(null)} onSalvar={(d) => feito(async () => setLink({ extra: null, url: (await chamar<{ link: string }>('POST', `${api}/extras`, d)).link }))} />}
        </Stack>
      </CardContent>
    </Card>
  );
}

interface FormProps { ocupado: boolean; onDesistir: () => void; onSalvar: (d: Record<string, unknown>) => void }
const Botoes = ({ ocupado, onDesistir, rotulo = 'Salvar' }: { ocupado: boolean; onDesistir: () => void; rotulo?: string }) => <Inline gap={2}><Button type="submit" size="sm" disabled={ocupado}>{rotulo}</Button><Button type="button" size="sm" variant="ghost" onClick={onDesistir}>Desistir</Button></Inline>;

function Conto({ tipo, ocupado, onDesistir, onSalvar }: FormProps & { tipo: 'dano' | 'diario' }) {
  const [f, setF] = useState({ descricao: '', responsavel: '', custo: '', clima: '', avanco: '' });
  function salvar(e: FormEvent) {
    e.preventDefault();
    onSalvar(tipo === 'dano' ? { tipo, descricao: f.descricao, responsavel: f.responsavel || null, custo: f.custo.trim() ? medidaDigitada(f.custo) : null }
      : { tipo, descricao: f.descricao, dados: { clima: f.clima, avanco_pct: f.avanco.trim() ? Math.round(medidaDigitada(f.avanco)) : null } });
  }
  return (
    <Stack asChild gap={2}><form onSubmit={salvar} aria-label={NOME[tipo]}>
      <CampoRotulado id="oc-desc" rotulo={tipo === 'dano' ? 'O que estragou' : 'O que foi feito hoje'}><Textarea id="oc-desc" required maxLength={500} value={f.descricao} onChange={(e) => setF({ ...f, descricao: e.target.value })} /></CampoRotulado>
      {tipo === 'dano' ? (
        <Grid cols={2} gap={2}>
          <CampoRotulado id="oc-quem" rotulo="De quem foi"><Select value={f.responsavel} onValueChange={(responsavel) => setF({ ...f, responsavel })}><SelectTrigger id="oc-quem"><SelectValue placeholder="Escolha" /></SelectTrigger><SelectContent><SelectItem value="grafica">Nossa equipe</SelectItem><SelectItem value="cliente">Cliente</SelectItem><SelectItem value="terceiro">Outra empresa</SelectItem></SelectContent></Select></CampoRotulado>
          <CampoRotulado id="oc-custo" rotulo="Custo, se souber"><Input id="oc-custo" inputMode="decimal" value={f.custo} onChange={(e) => setF({ ...f, custo: e.target.value })} /></CampoRotulado>
        </Grid>
      ) : (
        <Grid cols={2} gap={2}>
          <CampoRotulado id="oc-clima" rotulo="Tempo"><Input id="oc-clima" maxLength={60} placeholder="Sol, chuva" value={f.clima} onChange={(e) => setF({ ...f, clima: e.target.value })} /></CampoRotulado>
          <CampoRotulado id="oc-avanco" rotulo="Quanto está pronto (%)"><Input id="oc-avanco" inputMode="numeric" value={f.avanco} onChange={(e) => setF({ ...f, avanco: e.target.value })} /></CampoRotulado>
        </Grid>
      )}
      <Botoes ocupado={ocupado} onDesistir={onDesistir} />
    </form></Stack>
  );
}

function Risco({ ocupado, onDesistir, onSalvar }: FormProps) {
  const [itens, setItens] = useState<string[]>([]);
  const [nome, setNome] = useState('');
  return (
    <Stack asChild gap={2}><form aria-label="Análise de risco" onSubmit={(e) => { e.preventDefault(); onSalvar({ tipo: 'risco', descricao: 'Análise de risco do dia', dados: { itens, assinado_por: nome } }); }}>
      {RISCOS.map((r) => <Inline asChild key={r} gap={2} className="min-h-9 text-sm"><Label><Checkbox checked={itens.includes(r)} onCheckedChange={(v) => setItens((a) => (v === true ? [...a, r] : a.filter((x) => x !== r)))} />{r}</Label></Inline>)}
      <CampoRotulado id="ri-nome" rotulo="Responsável que conferiu"><Input id="ri-nome" required maxLength={120} value={nome} onChange={(e) => setNome(e.target.value)} /></CampoRotulado>
      <Botoes ocupado={ocupado || itens.length === 0} onDesistir={onDesistir} rotulo="Assinar análise" />
    </form></Stack>
  );
}

interface MaterialAchado { id: number; nome: string; unidade?: string | null; local?: number | null; locais?: { id: number; nome: string; saldo: number }[] }

function Material({ instalacao, ocupado, onDesistir, onSalvar }: FormProps & { instalacao: number }) {
  const [busca, setBusca] = useState('');
  const [achados, setAchados] = useState<MaterialAchado[] | null>(null);
  const [procurado, setProcurado] = useState('');
  const [f, setF] = useState({ id: '', q: '', local: '' });
  const m = achados?.find((a) => String(a.id) === f.id);
  const locais = m?.locais ?? [];
  async function procurar() { setF({ ...f, id: '' }); setProcurado(busca.trim()); setAchados((await chamar<{ data: MaterialAchado[] }>('GET', `${API}/equipe-de-rua/materiais?q=${encodeURIComponent(busca)}&instalacao=${instalacao}`).catch(() => ({ data: [] }))).data); }
  return (
    <Stack asChild gap={2}><form aria-label="Material gasto" onSubmit={(e) => { e.preventDefault(); onSalvar({ variation_id: Number(f.id), quantidade: medidaDigitada(f.q), location_id: Number(f.local) || null }); }}>
      <Inline gap={2}><Input aria-label="Procurar material" placeholder="Parafuso, silicone, fita" value={busca} onChange={(e) => setBusca(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); void procurar(); } }} /><Button type="button" size="sm" variant="outline" onClick={procurar}>Procurar</Button></Inline>
      {achados?.length === 0 && <p role="status" className="text-sm">Não achei {procurado ? `“${procurado}”` : 'nenhum produto'} no estoque. Tente outra palavra, ou cadastre o produto com controle de estoque.</p>}
      {achados !== null && achados.length > 0 && <Select value={f.id} onValueChange={(id) => setF({ ...f, id, local: String(achados.find((a) => String(a.id) === id)?.local ?? '') })}><SelectTrigger aria-label="Material"><SelectValue placeholder="Escolha o material" /></SelectTrigger><SelectContent>{achados.map((a) => <SelectItem key={a.id} value={String(a.id)}>{a.nome}</SelectItem>)}</SelectContent></Select>}
      {locais.length > 1 && <CampoRotulado id="mt-local" rotulo="De onde saiu"><Select value={f.local} onValueChange={(local) => setF({ ...f, local })}><SelectTrigger id="mt-local"><SelectValue placeholder="Escolha" /></SelectTrigger><SelectContent>{locais.map((l) => <SelectItem key={l.id} value={String(l.id)}>{l.nome}: {l.saldo.toLocaleString('pt-BR')} {m?.unidade ?? ''}</SelectItem>)}</SelectContent></Select></CampoRotulado>}
      <CampoRotulado id="mt-q" rotulo={m?.unidade ? `Quanto gastou (${m.unidade})` : 'Quanto gastou'}><Input id="mt-q" inputMode="decimal" required value={f.q} onChange={(e) => setF({ ...f, q: e.target.value })} /></CampoRotulado>
      {f.id === '' && <p className="text-xs text-muted-foreground">Procure e escolha o material para dar baixa.</p>}
      <Botoes ocupado={ocupado || f.id === ''} onDesistir={onDesistir} rotulo="Dar baixa" />
    </form></Stack>
  );
}

function PedirExtra({ ocupado, onDesistir, onSalvar }: FormProps) {
  const [f, setF] = useState({ descricao: '', valor: '' });
  return (
    <Stack asChild gap={2}><form aria-label="Serviço a mais" onSubmit={(e) => { e.preventDefault(); onSalvar({ descricao: f.descricao, valor: medidaDigitada(f.valor) }); }}>
      <CampoRotulado id="ex-desc" rotulo="O que o cliente pediu"><Input id="ex-desc" required maxLength={255} value={f.descricao} onChange={(e) => setF({ ...f, descricao: e.target.value })} /></CampoRotulado>
      <CampoRotulado id="ex-valor" rotulo="Valor"><Input id="ex-valor" inputMode="decimal" required value={f.valor} onChange={(e) => setF({ ...f, valor: e.target.value })} /></CampoRotulado>
      <Botoes ocupado={ocupado} onDesistir={onDesistir} rotulo="Gerar link" />
    </form></Stack>
  );
}
