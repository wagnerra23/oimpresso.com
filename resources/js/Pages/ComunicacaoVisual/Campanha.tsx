/**
 * Pages/ComunicacaoVisual/Campanha — uma campanha e as lojas dela (US-COMVIS-073, 074 e 077).
 *
 * Marque as lojas e escolha o que fazer: cada uma responde por si, e a que não deu aparece com o motivo. Uma loja com
 * problema não segura as outras.
 *
 * @see Campanha.charter.md · Campanha.casos.md · Modules/ComunicacaoVisual/Http/Controllers/RedeController.php
 */
import { useState, type ReactNode } from 'react';
import { Head } from '@inertiajs/react';
import { Store } from 'lucide-react';

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Grid, Inline, Stack } from '@/Components/layout';
import { BotaoDeFoto, Recusa } from './_components/campo';
import { API, ate3Casas, chamar, ddmm, dataDoIso, hora, medidaDigitada, useAcao } from './_lib/campo';
import { EscolherEquipe, EscolherUm, LinkPronto, Painelzinho, Texto, type Opcao } from './_components/Formulario';
import { PlanilhaDeLojas } from './_components/PlanilhaDeLojas';
import { comPrefixo } from './_components/rotulos';

interface Item { descricao: string; material_id: number; largura_m: number; altura_m: number; quantidade: number }
export interface Loja {
  id: number; codigo: string | null; nome: string; cidade: string | null; uf: string | null; regiao: string | null; endereco: string | null; modelo: string | null; itens: Item[]; onda: number | null; dia: string | null; etapa: string; problema: string | null;
  loja_instala: boolean; arte_versao: number | null; os_id: number | null; os: string | null; visita_id: number | null; instala_em: string | null; instalada_em: string | null; retira_em?: string | null; retirada_em?: string | null; confirmada_por: string | null; ia_parecer: string | null; fotos: { origem: string; id: number }[];
}
export interface DadosDaCampanha {
  id: number; nome: string; cliente: string | null; prazo: string | null; arte_versao: number; piloto_id: number | null; piloto_aprovado_por: string | null; modelos: Record<string, Item[]>; resumo: Record<string, number>;
  previsao: { termina: string | null; por_dia: number; atrasa: boolean }; lojas: Loja[];
}
interface Props { campanha: DadosDaCampanha; podeMudar: boolean; podeOrcar: boolean; /** UC-CVRED-12: cobrar por loja é função da empresa: nasce ligada (US-COMVIS-088) e só o administrador desliga. */ cobraPorLoja?: boolean; campos: Record<string, string>; tipos: Record<string, string>; materiais: Opcao[]; equipe: Opcao[]; ia?: boolean; padrao?: { id: number; url: string }[]; /** Arquivo da arte que está valendo. */ arte?: { url: string; nome: string } | null }

const ETAPAS: Record<string, [string, 'neutral' | 'info' | 'warning' | 'success' | 'destructive']> = {
  aberta: ['Sem medida', 'neutral'], a_liberar: ['Falta liberar', 'info'], a_medir: ['Visita marcada', 'info'], medida: ['Medida', 'info'], liberada: ['Na fila', 'info'], em_producao: ['Em produção', 'warning'], pronta: ['Pronta', 'success'], instalada: ['Instalada', 'success'],
  problema: ['Com problema', 'destructive'], cancelada: ['Cancelada', 'neutral'],
};
interface Resposta { feitas?: number[]; recusadas?: { id: number; loja: string; motivo: string }[]; mudadas?: number; versao?: number }
type Aba = 'loja' | 'arte' | 'medir' | 'onda' | 'agendar' | 'cancelar' | 'sequencia' | 'modelo' | null;

export default function Campanha({ campanha: c, podeMudar, podeOrcar, cobraPorLoja = false, campos, tipos, materiais, equipe, ia = false, padrao = [], arte = null }: Props) {
  const [marcadas, setMarcadas] = useState<number[]>([]);
  const [filtro, setFiltro] = useState('');
  const [aba, setAba] = useState<Aba>(null);
  const [resposta, setResposta] = useState<Resposta | null>(null);
  const [link, setLink] = useState<[string, string] | null>(null);
  const { ocupado, erro, agir } = useAcao(['campanha', 'arte']);
  const vivas = c.lojas.length - (c.resumo.cancelada ?? 0);
  const lojas = filtro ? c.lojas.filter((l) => l.etapa === filtro) : c.lojas;
  const url = `${API}/campanhas/${c.id}`;
  const mandar = (acao: string, corpo: Record<string, unknown> = {}) => agir(async () => { setResposta(await chamar<Resposta>('POST', `${url}/${acao}`, { lojas: marcadas, ...corpo })); setAba(null); });
  const pegarLink = (loja?: Loja) => void agir(async () => setLink([(await chamar<{ link: string }>('POST', `${url}/link`, { loja_id: loja?.id ?? null })).link, loja ? `a loja ${loja.nome}` : 'o cliente acompanhar']));
  return (
    <>
      <Head title={`Campanha ${c.nome}`} />
      <div data-contract="cabecalho">
        <PageHeader leading={<Store className="h-5 w-5 text-primary" aria-hidden="true" />} title={c.nome} subtitle={[c.cliente, `${c.resumo.instalada ?? 0} de ${vivas} lojas instaladas`, c.prazo && `até ${dataDoIso(c.prazo)}`].filter(Boolean).join(' · ')} below={<ModuleTabs modulo="Comunicação Visual" active="rede" />} />
      </div>
      <Stack gap={4} className="p-6">
        <Inline wrap gap={2} data-contract="andamento">
          {Object.entries(ETAPAS).filter(([k]) => c.resumo[k]).map(([k, [nome]]) => <Button key={k} type="button" size="sm" variant={filtro === k ? 'default' : 'outline'} aria-pressed={filtro === k} onClick={() => setFiltro(filtro === k ? '' : k)}>{nome}: {c.resumo[k]}</Button>)}
          {c.previsao.termina && <span className={`text-sm ${c.previsao.atrasa ? 'font-medium text-destructive' : 'text-muted-foreground'}`}>{c.previsao.atrasa ? 'No ritmo de hoje passa do prazo: termina' : 'No ritmo de hoje termina'} em {dataDoIso(c.previsao.termina)}{c.previsao.por_dia > 0 ? `, ${ate3Casas(c.previsao.por_dia)} por dia` : ''}</span>}
          {c.lojas.length > 0 && <Inline wrap gap={2} className="ml-auto">
            {podeMudar && <Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={() => pegarLink()}>Link do cliente</Button>}
            <Button asChild size="sm" variant="outline"><a href={`/comunicacao-visual/rede/${c.id}/etiquetas${marcadas.length ? `?lojas=${marcadas.join(',')}` : ''}`} target="_blank" rel="noreferrer">Etiquetas</a></Button>
            <Button asChild size="sm" variant="outline"><a href={`/comunicacao-visual/rede/${c.id}/relatorio`} target="_blank" rel="noreferrer">Relatório com fotos</a></Button>
          </Inline>}
        </Inline>
        <Recusa erro={erro} />
        {link && <LinkPronto link={link[0]} para={link[1]} />}
        {resposta && <RespostaDasLojas r={resposta} fechar={() => setResposta(null)} />}
        {podeMudar && <Card data-contract="trazer"><CardContent className="pt-6"><Stack gap={3}><Inline wrap gap={2}><Button type="button" size="sm" onClick={() => setAba('loja')}>Nova loja</Button><span className="text-sm text-muted-foreground">uma por uma, ou várias de uma vez pela planilha:</span></Inline><PlanilhaDeLojas campanhaId={c.id} campos={campos} comIa={ia} />{ia && <PadraoDaCampanha id={c.id} fotos={padrao} />}<Inline wrap gap={2}><Button type="button" size="sm" variant="ghost" onClick={() => setAba('modelo')}>Modelos de loja ({Object.keys(c.modelos).length})</Button><Button type="button" size="sm" variant="ghost" onClick={() => setAba('sequencia')}>Sugerir as ondas</Button><Button type="button" size="sm" variant="ghost" disabled={ocupado} onClick={() => setAba('arte')}>Trocar a arte (versão {c.arte_versao})</Button>{arte && <Button asChild size="sm" variant="ghost"><a href={arte.url} target="_blank" rel="noreferrer">Abrir a arte atual</a></Button>}</Inline></Stack></CardContent></Card>}
        {aba === 'loja' && <NovaLoja c={c} materiais={materiais} fechar={() => setAba(null)} />}
        {aba === 'arte' && <TrocarArte c={c} ocupado={ocupado} fechar={() => setAba(null)} trocar={(arquivo) => void agir(async () => {
          if (arquivo) { const d = new FormData(); d.append('dono', 'arte'); d.append('dono_id', String(c.id)); d.append('legenda', `Arte, versão ${c.arte_versao + 1}`); d.append('arquivo', arquivo); await chamar('POST', `${API}/fotos`, d); }
          setResposta(await chamar<Resposta>('POST', `${url}/arte`, { lojas: [] })); setAba(null);
        })} />}
        {aba === 'modelo' && <ModeloDeLoja c={c} materiais={materiais} fechar={() => setAba(null)} />}
        {aba === 'sequencia' && <Sequencia c={c} fechar={() => setAba(null)} />}
        <Piloto c={c} pode={podeMudar} />
        <Card data-contract="lojas">
          <CardHeader>
            <Inline wrap gap={2}>
              <CardTitle>Lojas ({lojas.length})</CardTitle>
              {podeMudar && marcadas.length > 0 && (
                <Inline wrap gap={2} className="ml-auto" data-contract="acoes">
                  <span className="text-sm">{marcadas.length} marcadas</span>
                  {podeOrcar && <Button type="button" size="sm" disabled={ocupado} onClick={() => void mandar('liberar')}>Liberar para produção</Button>}
                  <Button type="button" size="sm" variant="outline" onClick={() => setAba('medir')}>Marcar visitas</Button>
                  <Button type="button" size="sm" variant="outline" onClick={() => setAba('onda')}>Pôr na onda</Button>
                  <Button type="button" size="sm" variant="outline" onClick={() => setAba('agendar')}>Agendar onda</Button>
                  {podeOrcar && cobraPorLoja && <Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={() => void mandar('faturar')}>Faturar</Button>}
                  <Button type="button" size="sm" variant="ghost" onClick={() => setAba('cancelar')}>Cancelar</Button>
                </Inline>
              )}
            </Inline>
          </CardHeader>
          <CardContent>
            <Acoes aba={aba} fechar={() => setAba(null)} ocupado={ocupado} mandar={mandar} tipos={tipos} equipe={equipe} />
            {c.lojas.length === 0 ? <p className="text-sm text-muted-foreground">Nenhuma loja ainda. Cadastre uma por uma em Nova loja ou traga a planilha do cliente. O link, as etiquetas e o relatório aparecem depois da primeira.</p> : (
              <Stack gap={0}>
                {podeMudar && <Inline gap={2} className="border-b border-border py-2 text-sm"><Checkbox aria-label="Marcar todas" checked={lojas.length > 0 && lojas.every((l) => marcadas.includes(l.id))} onCheckedChange={(x) => setMarcadas(x === true ? lojas.map((l) => l.id) : [])} /> Marcar todas</Inline>}
                <ul className="divide-y divide-border">{lojas.map((l) => <LinhaLoja key={l.id} l={l} campanhaId={c.id} piloto={c.piloto_id === l.id} arte={c.arte_versao} pode={podeMudar} marcada={marcadas.includes(l.id)} marcar={(x) => setMarcadas((m) => (x ? [...m, l.id] : m.filter((i) => i !== l.id)))} pegarLink={() => pegarLink(l)} comIa={ia} />)}</ul>
              </Stack>
            )}
          </CardContent>
        </Card>
      </Stack>
    </>
  );
}

/** A foto que diz como a loja tem de ficar: é com ela que a IA compara a foto de cada loja. */
function PadraoDaCampanha({ id, fotos }: { id: number; fotos: { id: number; url: string }[] }) {
  const { ocupado, erro, agir } = useAcao(['padrao']);
  const atual = fotos.at(-1);
  const enviar = (f: File) => { const d = new FormData(); d.append('dono', 'campanha'); d.append('dono_id', String(id)); d.append('arquivo', f); void agir(() => chamar('POST', `${API}/fotos`, d)); };
  return <Inline wrap gap={2}>{atual && <a href={atual.url} target="_blank" rel="noreferrer"><img src={atual.url} alt="Foto padrão da campanha" className="h-16 w-16 rounded object-cover" /></a>}<BotaoDeFoto rotulo={atual ? 'Trocar a foto padrão' : 'Pôr a foto padrão da campanha'} ocupado={ocupado} onEscolher={enviar} /><Recusa erro={erro} /></Inline>;
}

export function RespostaDasLojas({ r, fechar }: { r: Resposta; fechar: () => void }) {
  const n = r.feitas?.length ?? r.mudadas ?? 0;
  return (
    <Stack gap={2} role="status" className="rounded-lg border border-border bg-muted/30 p-4" data-contract="resposta">
      <Inline justify="between"><span className="text-sm font-medium">{r.versao ? `A arte agora é a versão ${r.versao}. ${n === 0 ? 'Nenhuma loja esperava impressão: as próximas já saem com ela.' : n === 1 ? '1 loja trocou.' : `${n} lojas trocaram.`}` : n === 0 ? 'Nenhuma loja mudou.' : n === 1 ? '1 loja foi.' : `${n} lojas foram.`}{r.recusadas?.length ? ` ${r.recusadas.length} não:` : ''}</span><Button type="button" size="sm" variant="ghost" onClick={fechar}>Fechar</Button></Inline>
      {!!r.recusadas?.length && <ul className="text-sm">{r.recusadas.map((x) => <li key={x.id}><span className="font-medium">{x.loja}:</span> {x.motivo}</li>)}</ul>}
    </Stack>
  );
}

function Piloto({ c, pode }: { c: DadosDaCampanha; pode: boolean }) {
  const { ocupado, erro, agir } = useAcao(['campanha']);
  const [quem, setQuem] = useState('');
  const loja = c.lojas.find((l) => l.id === c.piloto_id);
  if (!loja) return null;
  return (
    <Card data-contract="piloto"><CardContent className="pt-6">
      <Inline wrap align="end" gap={3}>
        <p className="text-sm">Loja piloto: <span className="font-medium">{loja.nome}</span>. {c.piloto_aprovado_por ? `Aprovada por ${c.piloto_aprovado_por}: as outras podem seguir.` : 'As outras esperam a aprovação dela.'}</p>
        {pode && !c.piloto_aprovado_por && loja.os_id !== null && <Painelzinho nome="Aprovar piloto" enviar="Aprovar a piloto" ocupado={ocupado} pronto={quem.trim() !== ''} onEnviar={() => void agir(() => chamar('POST', `${API}/campanhas/${c.id}/piloto`, { aprovado_por: quem }))}><Texto id="pi-quem" rotulo="Quem aprovou" valor={quem} onMudar={setQuem} maxLength={120} /></Painelzinho>}
      </Inline>
      <Recusa erro={erro} />
    </CardContent></Card>
  );
}

function LinhaLoja({ l, campanhaId, piloto, arte, pode, marcada, marcar, pegarLink, comIa }: { l: Loja; campanhaId: number; piloto: boolean; arte: number; pode: boolean; marcada: boolean; marcar: (x: boolean) => void; pegarLink: () => void; comIa: boolean }) {
  const { ocupado, erro, agir } = useAcao(['campanha']);
  const [aberta, setAberta] = useState(false);
  const [problema, setProblema] = useState(l.problema ?? '');
  const [rotulo, tom] = ETAPAS[l.etapa] ?? [l.etapa, 'neutral'];
  const url = `${API}/campanha-lojas/${l.id}`;
  return (
    <li className="py-2" data-loja={l.id}>
      <Inline wrap gap={2}>
        {pode && <Checkbox aria-label={`Marcar ${l.nome}`} checked={marcada} onCheckedChange={(x) => marcar(x === true)} />}
        <button type="button" className="text-left text-sm font-medium hover:underline" aria-expanded={aberta} onClick={() => setAberta(!aberta)}>{[l.codigo, l.nome].filter(Boolean).join(' · ')}</button>
        <span className="text-sm text-muted-foreground">{[l.cidade && `${l.cidade}${l.uf ? `/${l.uf}` : ''}`, l.regiao, l.itens.length === 1 ? '1 item' : `${l.itens.length} itens`, l.onda && `onda ${l.onda}${l.dia ? `, ${ddmm(l.dia)}` : ''}`].filter(Boolean).join(' · ')}</span>
        <Inline gap={2} className="ml-auto">
          {piloto && <Badge variant="info">Piloto</Badge>}
          {l.arte_versao !== null && l.arte_versao < arte && l.etapa !== 'instalada' && <Badge variant="warning">Arte {l.arte_versao}, a nova é a {arte}</Badge>}
          {l.instala_em && l.etapa !== 'instalada' && <span className="text-xs">Instala {ddmm(l.instala_em)} {hora(l.instala_em)}</span>}
          {l.retira_em && <span className="text-xs">Retira {ddmm(l.retira_em)} {hora(l.retira_em)}</span>}
          <Badge variant={l.retirada_em ? 'neutral' : tom}>{l.retirada_em ? `Retirada em ${ddmm(l.retirada_em)}` : rotulo}</Badge>
        </Inline>
      </Inline>
      {l.problema && <p className="text-sm text-destructive">{l.problema}</p>}
      {aberta && (
        <Stack gap={3} className="mt-2 rounded-lg border bg-muted/30 p-4">
          <p className="text-sm">{l.endereco ?? 'Sem endereço'}{l.os_id ? <> · <a className="text-primary hover:underline" href={`/comunicacao-visual/ordens/${l.os_id}`}>{comPrefixo(l.os)}</a></> : null}{l.visita_id ? <> · <a className="text-primary hover:underline" href={`/comunicacao-visual/visitas/${l.visita_id}`}>Visita</a></> : null}</p>
          <ul className="text-sm">{l.itens.map((i, n) => <li key={n}>{i.quantidade} × {i.descricao}: {ate3Casas(i.largura_m)} × {ate3Casas(i.altura_m)} m</li>)}</ul>
          {pode && l.os_id && l.etapa === 'liberada' && <p className="text-sm text-muted-foreground">Arte diferente só nesta loja: troque o arquivo na OS dela.</p>}
          {l.confirmada_por && <p className="text-sm">Confirmada por {l.confirmada_por}</p>}
          {l.ia_parecer && <p className="text-sm text-muted-foreground">Leitura da IA, para conferir: {l.ia_parecer}</p>}
          <Recusa erro={erro} />
          {pode && (
            <>
              <Inline wrap gap={2}>
                {l.etapa === 'medida' && <Button type="button" size="sm" disabled={ocupado} onClick={() => void agir(() => chamar('POST', `${url}/medidas`))}>Usar as medidas da visita</Button>}
                {!piloto && l.etapa !== 'cancelada' && l.etapa !== 'instalada' && <Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={() => void agir(() => chamar('POST', `${API}/campanhas/${campanhaId}/piloto`, { loja_id: l.id }))}>Usar como piloto</Button>}
                <Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={() => void agir(() => chamar('PUT', url, { loja_instala: !l.loja_instala }))}>{l.loja_instala ? 'A equipe instala' : 'A loja instala'}</Button>
                {l.loja_instala && <Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={pegarLink}>Link para a loja confirmar</Button>}
                {comIa && l.fotos.length > 0 && <Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={() => void agir(() => chamar('POST', `${API}/ia/conferir-loja/${l.id}`))}>Conferir a foto com IA</Button>}
              </Inline>
              <Painelzinho nome={`Problema de ${l.nome}`} enviar={problema.trim() ? 'Guardar o problema' : 'Sem problema'} ocupado={ocupado} pronto={problema.trim() !== (l.problema ?? '')} onEnviar={() => void agir(() => chamar('PUT', url, { problema }))}><Texto id={`pb-${l.id}`} rotulo="Problema nesta loja" valor={problema} onMudar={setProblema} maxLength={500} placeholder="Loja em reforma até dia 20" /></Painelzinho>
            </>
          )}
        </Stack>
      )}
    </li>
  );
}

function Acoes({ aba, fechar, ocupado, mandar, tipos, equipe }: { aba: Aba; fechar: () => void; ocupado: boolean; mandar: (acao: string, corpo?: Record<string, unknown>) => Promise<boolean>; tipos: Record<string, string>; equipe: Opcao[] }) {
  const [f, setF] = useState({ tipo: 'fachada', tecnico: '', dia: '', hora: '08:00', minutos: '60', onda: '1', motivo: '', veiculo: '', ida: 'instalar', das: '08:00', ate: '18:00', entre: '30' });
  const [quem, setQuem] = useState<number[]>([]);
  const muda = (k: keyof typeof f) => (v: string) => setF((a) => ({ ...a, [k]: v }));
  const quando = <Inline wrap align="end" gap={2}><Texto id="ac-dia" rotulo="Dia" tipo="date" valor={f.dia} onMudar={muda('dia')} /><Texto id="ac-hora" rotulo="Começa às" tipo="time" valor={f.hora} onMudar={muda('hora')} /><Texto id="ac-min" rotulo="Minutos por loja" valor={f.minutos} onMudar={muda('minutos')} inputMode="numeric" className="w-32" /><Texto id="ac-entre" rotulo="Minutos entre lojas" valor={f.entre} onMudar={muda('entre')} inputMode="numeric" className="w-32" /><Texto id="ac-das" rotulo="Trabalha das" tipo="time" valor={f.das} onMudar={muda('das')} /><Texto id="ac-ate" rotulo="Até" tipo="time" valor={f.ate} onMudar={muda('ate')} /></Inline>;
  const inicio = { inicio: `${f.dia} ${f.hora}`, minutos: Number(f.minutos) || 60, das: f.das, ate: f.ate, entre_lojas: Math.max(0, Number(f.entre) || 0) };
  if (aba === 'medir') return <Painelzinho nome="Marcar visitas" enviar="Marcar uma depois da outra" ocupado={ocupado} pronto={f.tecnico !== '' && f.dia !== ''} onVoltar={fechar} onEnviar={() => void mandar('medir', { ...inicio, tipo: f.tipo, tecnico_id: Number(f.tecnico) })}><Inline wrap gap={3}><EscolherUm id="ac-tipo" rotulo="Roteiro" valor={f.tipo} onMudar={muda('tipo')} opcoes={tipos} /><EscolherUm id="ac-tec" rotulo="Quem mede" valor={f.tecnico} onMudar={muda('tecnico')} opcoes={equipe} /></Inline>{quando}</Painelzinho>;
  if (aba === 'onda') return <Painelzinho nome="Pôr na onda" enviar="Salvar a onda" ocupado={ocupado} pronto={Number(f.onda) > 0} onVoltar={fechar} onEnviar={() => void mandar('onda', { onda: Number(f.onda), dia: f.dia || null })}><Inline wrap gap={3}><Texto id="ac-onda" rotulo="Onda" valor={f.onda} onMudar={muda('onda')} inputMode="numeric" className="w-24" /><Texto id="ac-odia" rotulo="Dia" tipo="date" valor={f.dia} onMudar={muda('dia')} /></Inline></Painelzinho>;
  if (aba === 'agendar') return <Painelzinho nome="Agendar onda" enviar="Agendar as instalações" ocupado={ocupado} pronto={quem.length > 0 && f.dia !== ''} onVoltar={fechar} onEnviar={() => void mandar('agendar', { ...inicio, onda: Number(f.onda), equipe: quem, veiculo: f.veiculo || null, ...(f.ida === 'retirar' ? { retirar: true } : {}) })}><Inline wrap gap={3}><EscolherUm id="ac-ida" rotulo="O que fazer" valor={f.ida} onMudar={muda('ida')} opcoes={{ instalar: 'Instalar', retirar: 'Retirar no fim da campanha' }} /><Texto id="ac-aonda" rotulo="Onda" valor={f.onda} onMudar={muda('onda')} inputMode="numeric" className="w-24" /><Texto id="ac-vei" rotulo="Veículo" valor={f.veiculo} onMudar={muda('veiculo')} maxLength={60} /></Inline>{quando}<EscolherEquipe equipe={equipe} valor={quem} onMudar={setQuem} /></Painelzinho>;
  if (aba === 'cancelar') return <Painelzinho nome="Cancelar lojas" enviar="Cancelar as marcadas" ocupado={ocupado} pronto={f.motivo.trim() !== ''} onVoltar={fechar} onEnviar={() => void mandar('cancelar', { motivo: f.motivo })}><p className="text-sm">Loja que já foi para a impressão não é cancelada aqui: ela aparece na resposta.</p><Texto id="ac-mot" rotulo="Motivo" valor={f.motivo} onMudar={muda('motivo')} maxLength={500} /></Painelzinho>;
  return null;
}

interface Onda { onda: number; dia: string; regiao: string; lojas: { id: number; nome: string; cidade: string | null }[] }
function Sequencia({ c, fechar }: { c: DadosDaCampanha; fechar: () => void }) {
  const { ocupado, erro, agir } = useAcao(['campanha']);
  const [f, setF] = useState({ inicio: '', dia: '6' });
  const [plano, setPlano] = useState<Onda[] | null>(null);
  return (
    <Card data-contract="sequencia"><CardHeader><CardTitle>Sugerir as ondas</CardTitle></CardHeader><CardContent>
      <Painelzinho nome="Sugerir as ondas" enviar="Ver a sugestão" ocupado={ocupado} pronto={f.inicio !== '' && Number(f.dia) > 0} onVoltar={fechar} onEnviar={() => void agir(async () => setPlano((await chamar<{ data: Onda[] }>('GET', `${API}/campanhas/${c.id}/ondas?inicio=${f.inicio}&por_dia=${Number(f.dia)}`)).data))}>
        <Inline wrap gap={3}><Texto id="sq-ini" rotulo="Começa em" tipo="date" valor={f.inicio} onMudar={(v) => setF({ ...f, inicio: v })} /><Texto id="sq-dia" rotulo="Lojas por dia" valor={f.dia} onMudar={(v) => setF({ ...f, dia: v })} inputMode="numeric" className="w-28" /></Inline>
        <Recusa erro={erro} />
        {plano && (
          <Stack gap={2}>
            <p className="text-sm">Junta as lojas da mesma região e cidade, só em dia de semana.</p>
            <ul className="text-sm">{plano.map((o) => <li key={o.onda}><span className="font-medium">Onda {o.onda}, {ddmm(o.dia)}, {o.regiao}:</span> {o.lojas.map((l) => l.nome).join(', ')}</li>)}</ul>
            <div><Button type="button" size="sm" disabled={ocupado || plano.length === 0} onClick={() => void agir(async () => { for (const o of plano) await chamar('POST', `${API}/campanhas/${c.id}/onda`, { lojas: o.lojas.map((l) => l.id), onda: o.onda, dia: o.dia }); fechar(); })}>Usar esta sequência</Button></div>
          </Stack>
        )}
      </Painelzinho>
    </CardContent></Card>
  );
}

type ItemDigitado = { descricao: string; material: string; largura: string; altura: string; quantidade: string };
const ITEM_VAZIO: ItemDigitado = { descricao: '', material: '', largura: '', altura: '', quantidade: '1' };
const itemPronto = (i: ItemDigitado) => i.descricao.trim() !== '' && i.material !== '' && medidaDigitada(i.largura) > 0 && medidaDigitada(i.altura) > 0;
const paraMandar = (i: ItemDigitado) => ({ descricao: i.descricao, material_id: Number(i.material), largura_m: medidaDigitada(i.largura), altura_m: medidaDigitada(i.altura), quantidade: Number(i.quantidade) || 1 });

/** Item, material, medida e quantidade: iguais no modelo e na loja avulsa. */
function ItensDaLoja({ id, itens, setItens, materiais }: { id: string; itens: ItemDigitado[]; setItens: (f: (l: ItemDigitado[]) => ItemDigitado[]) => void; materiais: Opcao[] }) {
  const muda = (i: number, k: keyof ItemDigitado) => (v: string) => setItens((l) => l.map((x, n) => (n === i ? { ...x, [k]: v } : x)));
  return (
    <>
      {itens.map((x, i) => (
        <Inline key={i} wrap align="end" gap={2}>
          <Texto id={`${id}-d${i}`} rotulo="Item" valor={x.descricao} onMudar={muda(i, 'descricao')} maxLength={200} /><EscolherUm id={`${id}-m${i}`} rotulo="Material" valor={x.material} onMudar={muda(i, 'material')} opcoes={materiais} />
          <Texto id={`${id}-l${i}`} rotulo="Largura (m)" valor={x.largura} onMudar={muda(i, 'largura')} inputMode="decimal" className="w-24" /><Texto id={`${id}-a${i}`} rotulo="Altura (m)" valor={x.altura} onMudar={muda(i, 'altura')} inputMode="decimal" className="w-24" /><Texto id={`${id}-q${i}`} rotulo="Qtd." valor={x.quantidade} onMudar={muda(i, 'quantidade')} inputMode="numeric" className="w-20" />
          {itens.length > 1 && <Button type="button" size="sm" variant="ghost" aria-label={`Tirar o item ${i + 1}`} onClick={() => setItens((l) => l.filter((_, n) => n !== i))}>Tirar</Button>}
        </Inline>
      ))}
      <Inline wrap gap={2}><Button type="button" size="sm" variant="ghost" onClick={() => setItens((l) => [...l, ITEM_VAZIO])}>Mais um item</Button>{!itens.every(itemPronto) && <span className="text-xs text-muted-foreground">Cada item precisa de nome, material, largura e altura.</span>}</Inline>
    </>
  );
}

/** Loja digitada, sem planilha: com os itens de um modelo, com itens próprios ou para medir depois. */
export function NovaLoja({ c, materiais, fechar }: { c: DadosDaCampanha; materiais: Opcao[]; fechar: () => void }) {
  const { ocupado, erro, agir } = useAcao(['campanha']);
  const vazia = { nome: '', codigo: '', cidade: '', uf: '', regiao: '', endereco: '', responsavel: '', telefone: '' };
  const modelos = Object.keys(c.modelos);
  const [f, setF] = useState(vazia);
  const [como, setComo] = useState(modelos.length > 0 ? `m:${modelos[0]}` : 'itens');
  const [itens, setItens] = useState([ITEM_VAZIO]);
  const [salva, setSalva] = useState<string | null>(null);
  const muda = (k: keyof typeof vazia) => (v: string) => setF((a) => ({ ...a, [k]: k === 'uf' ? v.toUpperCase() : v }));
  const campo = (k: keyof typeof vazia, rotulo: string, x: { maxLength: number; className?: string; placeholder?: string; inputMode?: 'tel' }) => <Texto id={`nl-${k}`} rotulo={rotulo} valor={f[k]} onMudar={muda(k)} {...x} />;
  const corpo = { ...Object.fromEntries(Object.entries(f).map(([k, v]) => [k, v.trim() || null])), ...(como === 'itens' ? { itens: itens.map(paraMandar) } : como.startsWith('m:') ? { modelo: como.slice(2) } : {}) };
  return (
    <Card data-contract="nova-loja"><CardHeader><CardTitle>Nova loja</CardTitle></CardHeader><CardContent>
      <Painelzinho nome="Nova loja" enviar="Salvar a loja" ocupado={ocupado} pronto={f.nome.trim() !== '' && (como !== 'itens' || itens.every(itemPronto))} onVoltar={fechar}
        onEnviar={() => void agir(() => chamar('POST', `${API}/campanhas/${c.id}/lojas`, corpo)).then((ok) => { if (ok) { setSalva(f.nome); setF({ ...vazia, cidade: f.cidade, uf: f.uf, regiao: f.regiao }); } })}>
        {salva && <p role="status" className="text-sm">{salva} entrou na campanha. Cadastre a próxima ou volte.</p>}
        <Grid cols={1} gap={3} className="sm:grid-cols-2 lg:grid-cols-4">
          {campo('nome', 'Nome da loja', { maxLength: 120, placeholder: 'Loja Centro' })}{campo('codigo', 'Código, se tiver', { maxLength: 40 })}{campo('cidade', 'Cidade', { maxLength: 80 })}{campo('uf', 'UF', { maxLength: 2 })}
          {campo('endereco', 'Endereço', { maxLength: 255, placeholder: 'Rua, número e bairro' })}{campo('regiao', 'Região', { maxLength: 60 })}{campo('responsavel', 'Responsável', { maxLength: 120 })}{campo('telefone', 'Telefone', { maxLength: 30, inputMode: 'tel' })}
        </Grid>
        <EscolherUm id="nl-como" rotulo="O que esta loja recebe" valor={como} onMudar={setComo} opcoes={{ ...Object.fromEntries(modelos.map((m) => [`m:${m}`, `O mesmo do modelo ${m}`])), itens: 'Itens só dela', depois: 'Medir primeiro, itens depois' }} />
        {como === 'itens' && <ItensDaLoja id="nl" itens={itens} setItens={setItens} materiais={materiais} />}
        <Recusa erro={erro} />
      </Painelzinho>
    </CardContent></Card>
  );
}

/** Troca de arte não tem volta: a tela diz quem muda e quem não muda, e guarda o arquivo novo. */
export function TrocarArte({ c, ocupado, fechar, trocar }: { c: DadosDaCampanha; ocupado: boolean; fechar: () => void; trocar: (arquivo: File | null) => void }) {
  const [arquivo, setArquivo] = useState<File | null>(null);
  const esperam = c.lojas.filter((l) => l.etapa === 'liberada').length;
  const passaram = c.lojas.filter((l) => ['em_producao', 'pronta', 'instalada'].includes(l.etapa)).length;
  return (
    <Card data-contract="trocar-arte"><CardHeader><CardTitle>Trocar a arte da campanha</CardTitle></CardHeader><CardContent>
      <Painelzinho nome="Trocar a arte" enviar={`Trocar para a versão ${c.arte_versao + 1}`} ocupado={ocupado} pronto={arquivo !== null} onVoltar={fechar} onEnviar={() => trocar(arquivo)}>
        <p className="text-sm">{esperam === 0 ? 'Nenhuma loja espera impressão agora.' : esperam === 1 ? '1 loja que ainda não imprimiu passa para a arte nova.' : `${esperam} lojas que ainda não imprimiram passam para a arte nova.`}{passaram > 0 ? ` ${passaram === 1 ? '1 loja já imprimiu e fica' : `${passaram} lojas já imprimiram e ficam`} com a arte de antes.` : ''} Não dá para desfazer.</p>
        <Stack gap={1}><Label htmlFor="ta-arquivo">Arquivo da arte nova (PDF ou imagem)</Label><Input id="ta-arquivo" type="file" accept="application/pdf,image/*" onChange={(e) => setArquivo(e.target.files?.[0] ?? null)} />{arquivo === null && <p className="text-xs text-muted-foreground">Escolha o arquivo para liberar a troca.</p>}</Stack>
      </Painelzinho>
    </CardContent></Card>
  );
}

function ModeloDeLoja({ c, materiais, fechar }: { c: DadosDaCampanha; materiais: Opcao[]; fechar: () => void }) {
  const { ocupado, erro, agir } = useAcao(['campanha']);
  const [nome, setNome] = useState('');
  const [itens, setItens] = useState([ITEM_VAZIO]);
  const abrir = (n: string) => { setNome(n); setItens((c.modelos[n] ?? []).map((i) => ({ descricao: i.descricao, material: String(i.material_id), largura: ate3Casas(i.largura_m), altura: ate3Casas(i.altura_m), quantidade: String(i.quantidade) }))); };
  return (
    <Card data-contract="modelo"><CardHeader><CardTitle>Modelo de loja</CardTitle></CardHeader><CardContent>
      <Painelzinho nome="Modelo de loja" enviar="Salvar o modelo" ocupado={ocupado} pronto={nome.trim() !== '' && itens.every(itemPronto)} onVoltar={fechar}
        onEnviar={() => void agir(() => chamar('POST', `${API}/campanhas/${c.id}/modelo`, { nome, itens: itens.map(paraMandar) })).then((ok) => { if (ok) fechar(); })}>
        <Inline wrap gap={2}>{Object.keys(c.modelos).map((n) => <Button key={n} type="button" size="sm" variant="outline" onClick={() => abrir(n)}>{n}</Button>)}</Inline>
        <Texto id="md-nome" rotulo="Nome, como vem na planilha" valor={nome} onMudar={setNome} maxLength={40} placeholder="Pequena" />
        <ItensDaLoja id="md" itens={itens} setItens={setItens} materiais={materiais} />
        <Recusa erro={erro} />
      </Painelzinho>
    </CardContent></Card>
  );
}

Campanha.layout = (page: ReactNode) => (
  <AppShellV2 title="Comunicação Visual" breadcrumbItems={[{ label: 'Comunicação Visual', href: '/comunicacao-visual' }, { label: 'Rede de lojas', href: '/comunicacao-visual/rede' }, { label: 'Campanha' }]}>{page}</AppShellV2>
);
