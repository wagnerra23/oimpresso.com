// @memcofre
//   tela: /crm/migracao
//   module: Crm
//   stories: US-CRM-112 (MigracaoController)
//   permissao: crm.implantacao.editar, na empresa que opera o sistema, com acesso às licenças
//
// Fila de quem sai do programa instalado para o sistema online (PT-01 Lista). Charter: ./Index.charter.md · Casos: ./Index.casos.md
// A tela organiza e confere. Quem copia os dados é a ferramenta de importação, e nada aqui avisa o cliente.

import AppShellV2 from '@/Layouts/AppShellV2';
import { useMemo, useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import EmptyState from '@/Components/shared/EmptyState';
import KpiCard from '@/Components/shared/KpiCard';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { AlertTriangle } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Skeleton } from '@/Components/ui/skeleton';
import { Grid, Inline, Stack } from '@/Components/layout';
import CrmCabecalho from '../_components/CrmCabecalho';
import { CrmCartao, CrmGaveta, CrmMini, CrmPilula, CrmSecao, type TomPilula } from '../_components/CrmBlocos';
import { crmJson } from '../_components/crmJson';
import { Campo, CrmCorpo, Escolha } from '../_components/vendas';
import { dataHora, inteiro, opcoesDe, useEnviar, type Opcao } from '../_components/vendasUtil';

interface Total { antigo: number; novo: number }
interface Cliente {
  id: number; empresa_id: number; empresa: string; situacao: string; proximos: string[]; onda: number | null; prioridade: number; maquinas: number; ultimo_uso: string | null; versao: string | null; virada_em: string | null; juntos_ate: string | null; responsavel: string | null; responsavel_id: string | null;
  conferencia: { totais: Record<string, Total>; em: string } | null; historico: Array<{ em: string; de: string; para: string; nota: string | null; quem: string | null }>;
}
interface Conferencia { pendencias: string[]; feitas_antes: number; vindas_depois: number; vindas_juntos?: number; em_dobro: Array<{ data: string; aqui: number; antigo: string }> }
interface Props { painel: { por_situacao: Record<string, number>; total: number; faltam: number; parada: boolean; motivo: string | null; por_semana: number }; fila?: Cliente[]; situacoes: Record<string, string>; equipe: Opcao[] }

const TOM: Record<string, TomPilula> = { fila: 'mute', preparando: 'info', simulada: 'info', marcada: 'warn', virada: 'warn', confirmada: 'ok', voltou: 'neg', desistiu: 'mute' };
const BOTAO: Record<string, string> = { fila: 'Voltar para a fila', preparando: 'Começar a preparar', simulada: 'Simulação conferida', marcada: 'Marcar a virada', virada: 'Virou', confirmada: 'Confirmar', voltou: 'Voltar ao programa antigo', desistiu: 'Desistiu' };
const dia = (d: string | null) => (d ? dataHora(d).slice(0, 10) : null);

export default function MigracaoIndex({ painel, fila, situacoes, equipe }: Props) {
  const { ocupado, enviar } = useEnviar();
  const [busca, setBusca] = useState('');
  const [situacao, setSituacao] = useState('');
  const [aberto, setAberto] = useState<number | null>(null);
  const [quantos, setQuantos] = useState(50);
  const lista = useMemo(() => fila ?? [], [fila]);
  const vistos = lista.filter((c) => (!situacao || c.situacao === situacao) && `${c.empresa} ${c.empresa_id} onda ${c.onda ?? ''}`.toLowerCase().includes(busca.trim().toLowerCase()));
  const cliente = lista.find((c) => c.id === aberto) ?? null;
  const andando = ['preparando', 'simulada', 'marcada'].reduce((s, k) => s + (painel.por_situacao[k] ?? 0), 0);

  return (
    <Stack gap={0}>
      <CrmCabecalho aba="Migração" acoes={<Button variant="outline" size="sm" disabled={ocupado} onClick={() => enviar('post', '/crm/migracao/preencher')}>Trazer quem falta</Button>} />
      <CrmCorpo>
      {painel.parada && (
        <Alert variant="destructive" data-contract="migracao-parada"><AlertTriangle /><AlertTitle>Viradas paradas</AlertTitle>
          <AlertDescription><p className="m-0">{painel.motivo ?? 'Uma virada voltou atrás.'} Ninguém vira até a causa ser conferida.</p><Button size="sm" variant="outline" className="mt-2" disabled={ocupado} onClick={() => enviar('post', '/crm/migracao/liberar')}>Já conferi, liberar</Button></AlertDescription></Alert>
      )}
      <Grid cols={2} gap={3} className="lg:grid-cols-4" data-contract="migracao-numeros">
        <KpiCard label="Faltam" value={inteiro(painel.faltam)} description={`de ${inteiro(painel.total)} na lista`} onClick={() => setSituacao('')} selected={situacao === ''} />
        <KpiCard label="Preparando" value={inteiro(andando)} description="antes da virada" />
        <KpiCard label="Viraram" value={inteiro(painel.por_situacao.virada ?? 0)} description="esperando 30 dias para confirmar" onClick={() => setSituacao('virada')} selected={situacao === 'virada'} />
        <KpiCard label="Confirmadas" value={inteiro(painel.por_situacao.confirmada ?? 0)} description={`limite de ${painel.por_semana} viradas por semana`} onClick={() => setSituacao('confirmada')} selected={situacao === 'confirmada'} />
      </Grid>
      <DeferredComErro data="fila" titulo="Não foi possível carregar a fila." fallback={<Skeleton className="h-96 w-full" />}>
        <Stack gap={3}>
          <Inline gap={2} wrap data-contract="migracao-filtros">
            <div className="w-full sm:w-[260px]"><Input type="search" aria-label="Buscar cliente" placeholder="Buscar cliente, número ou onda" className="h-8" value={busca} onChange={(e) => setBusca(e.target.value)} /></div>
            <Escolha rotulo="Situação" className="h-8 w-[190px]" valor={situacao} vazio="Todas as situações" opcoes={opcoesDe(situacoes)} aoMudar={setSituacao} />
          </Inline>
          <CrmCartao data-contract="migracao-fila" semPadding>
            {vistos.length === 0 ? <EmptyState icon="inbox" title={lista.length === 0 ? 'A fila está vazia' : 'Ninguém neste filtro'} description={lista.length === 0 ? 'Use “Trazer quem falta” para listar os clientes que usam o programa instalado.' : 'Troque a busca ou a situação.'} /> : (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <thead><tr className="border-b bg-muted/40 text-xs text-muted-foreground">{['Cliente', 'Situação', 'Onda', 'Máquinas', 'Último uso', 'Virada', 'Responsável'].map((h) => <th key={h} scope="col" className="whitespace-nowrap px-3 py-2 font-medium">{h}</th>)}</tr></thead>
                  <tbody className="divide-y divide-border">
                    {vistos.slice(0, quantos).map((c) => (
                      <tr key={c.id} className="hover:bg-muted/40">
                        <td className="px-3 py-2"><button type="button" className="rounded-sm text-left font-medium text-primary underline-offset-4 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring" onClick={() => setAberto(c.id)}>{c.empresa}</button></td>
                        <td className="px-3 py-2"><CrmPilula tom={TOM[c.situacao]}>{situacoes[c.situacao]}</CrmPilula></td>
                        <td className="px-3 py-2 tabular-nums">{c.onda ?? '—'}</td><td className="px-3 py-2 tabular-nums">{c.maquinas}</td>
                        <td className="whitespace-nowrap px-3 py-2 tabular-nums">{c.ultimo_uso ?? 'Nunca'}</td><td className="whitespace-nowrap px-3 py-2 tabular-nums">{dia(c.virada_em) ?? '—'}</td><td className="px-3 py-2">{c.responsavel ?? '—'}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </CrmCartao>
          {vistos.length > quantos && <Button variant="outline" size="sm" className="self-center" onClick={() => setQuantos((q) => q + 100)}>Mostrar mais ({vistos.length - quantos})</Button>}
        </Stack>
      </DeferredComErro>
      {cliente && <Detalhe key={`${cliente.id}-${cliente.situacao}`} c={cliente} situacoes={situacoes} equipe={equipe} onFechar={() => setAberto(null)} />}
      </CrmCorpo>
    </Stack>
  );
}

function Detalhe({ c, situacoes, equipe, onFechar }: { c: Cliente; situacoes: Record<string, string>; equipe: Opcao[]; onFechar: () => void }) {
  const { ocupado, enviar } = useEnviar();
  const [para, setPara] = useState<string | null>(null);
  const [x, setX] = useState({ virada_em: c.virada_em?.slice(0, 10) ?? '', juntos_ate: c.juntos_ate?.slice(0, 10) ?? '', motivo: '' });
  const [aqui, setAqui] = useState<Record<string, number> | null>(null);
  const [antigos, setAntigos] = useState<Record<string, number>>({});
  const [o, setO] = useState({ onda: c.onda ?? '', prioridade: c.prioridade, responsavel_id: c.responsavel_id ?? '' });
  // Quem saiu da equipe continua aparecendo: sem isto, salvar a onda apagaria o responsável sem ninguém pedir.
  const responsaveis = c.responsavel_id && !equipe.some((e) => e.value === c.responsavel_id) ? [{ value: c.responsavel_id, label: `${c.responsavel ?? 'Sem nome'} (fora da equipe)` }, ...equipe] : equipe;
  const [conf, setConf] = useState<Conferencia | null>(null);
  const conferir = async () => {
    const r = await crmJson<Conferencia>(`/crm/migracao/${c.id}/conferir`);
    if (r.ok) setConf(r.dados);
    else toast.error(r.msg ?? 'Não foi possível conferir.');
  };
  const escolher = async (p: string) => {
    setPara(p);
    if (p !== 'simulada') return;
    const r = await crmJson<{ totais: Record<string, number> }>(`/crm/migracao/${c.id}/totais`);
    if (r.ok && r.dados) setAqui(r.dados.totais);
    else toast.error(r.msg ?? 'Não foi possível contar o que já está no sistema novo.');
  };
  const mudar = () => enviar('post', `/crm/migracao/${c.id}/situacao`, { para, virada_em: x.virada_em || null, juntos_ate: x.juntos_ate || null, motivo: x.motivo.trim() || null, ...(para === 'simulada' ? { totais: Object.fromEntries(Object.keys(aqui ?? {}).map((k) => [k, { antigo: antigos[k] ?? 0 }])) } : {}) }, () => setPara(null));
  const diferentes = Object.entries(aqui ?? {}).filter(([k, v]) => Math.abs((antigos[k] ?? 0) - v) >= 0.01).map(([k]) => k);
  const falta = (para === 'marcada' && !x.virada_em) || (['voltou', 'desistiu'].includes(para ?? '') && !x.motivo.trim()) || (para === 'simulada' && (aqui === null || diferentes.length > 0));
  return (
    <CrmGaveta selo={<CrmPilula tom={TOM[c.situacao]}>{situacoes[c.situacao]}</CrmPilula>} titulo={c.empresa} subtitulo={`Empresa ${c.empresa_id} · ${c.maquinas} máquinas${c.versao ? ` · versão ${c.versao}` : ''}`} onFechar={onFechar}
      rodape={para ? <><Button variant="outline" onClick={() => setPara(null)}>Voltar</Button><Button variant={para === 'voltou' ? 'destructive' : 'default'} disabled={ocupado || falta} onClick={mudar}>{ocupado ? 'Salvando…' : BOTAO[para]}</Button></> : undefined}>
      {para ? (
        <CrmSecao titulo={BOTAO[para]}>
          <Stack gap={4}>
            {para === 'marcada' && <><Campo id="mg-v" rotulo="Dia da virada" ajuda="Deste dia em diante, o cliente lança só no sistema novo."><Input id="mg-v" type="date" value={x.virada_em} onChange={(e) => setX({ ...x, virada_em: e.target.value })} /></Campo><Campo id="mg-j" rotulo="Os dois juntos até (opcional)" ajuda="Até este dia, a conferência aceita venda lançada no antigo. Só dá para confirmar depois dele."><Input id="mg-j" type="date" value={x.juntos_ate} onChange={(e) => setX({ ...x, juntos_ate: e.target.value })} /></Campo></>}
            {para === 'simulada' && (
              <Stack gap={3}>
                <p className="m-0 text-sm text-muted-foreground">O lado novo é contado no sistema. Copie o do programa antigo; só segue com todos iguais.</p>
                {aqui === null ? <Skeleton className="h-64 w-full" /> : (
                  <table className="w-full text-sm" data-contract="migracao-totais">
                    <thead><tr className="text-left text-xs text-muted-foreground"><th scope="col" className="pb-1 font-medium">O quê</th><th scope="col" className="w-36 pb-1 font-medium">Antigo</th><th scope="col" className="pb-1 text-right font-medium">Novo</th></tr></thead>
                    <tbody>
                      {Object.entries(aqui).map(([k, v]) => (
                        <tr key={k}>
                          <th scope="row" className="py-1 pr-2 text-left font-normal">{k}</th>
                          <td className="py-1"><NumericInputPtBR aria-label={`${k} no programa antigo`} value={antigos[k] ?? 0} aria-invalid={diferentes.includes(k) || undefined} onChange={(n) => setAntigos((l) => ({ ...l, [k]: n }))} /></td>
                          <td className="py-1 pl-2 text-right tabular-nums">{v.toLocaleString('pt-BR')}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                )}
                {diferentes.length > 0 && <p role="alert" className="m-0 text-sm text-destructive">Diferente: {diferentes.join(', ').toLowerCase()}.</p>}
              </Stack>
            )}
            {['voltou', 'desistiu', 'preparando', 'fila', 'simulada'].includes(para) && <Campo id="mg-m" rotulo={['voltou', 'desistiu'].includes(para) ? 'Motivo' : 'Anotação (opcional)'} ajuda={para === 'voltou' ? 'As outras viradas param até a causa ser conferida.' : undefined}><Input id="mg-m" maxLength={500} value={x.motivo} onChange={(e) => setX({ ...x, motivo: e.target.value })} /></Campo>}
            {(para === 'virada' || para === 'confirmada') && <p className="m-0 text-sm text-muted-foreground">{para === 'virada' ? 'Confirme que o cliente já está lançando no sistema novo.' : 'O cliente está há 30 dias só no sistema novo e não quer voltar.'}</p>}
          </Stack>
        </CrmSecao>
      ) : (
        <>
          {c.proximos.length > 0 && <CrmSecao titulo="Próximo passo"><Inline gap={2} wrap>{c.proximos.map((p, i) => <Button key={p} size="sm" variant={i === 0 ? 'default' : 'outline'} onClick={() => escolher(p)}>{BOTAO[p]}</Button>)}</Inline></CrmSecao>}
          <CrmSecao titulo="Organizar">
            <Stack gap={3}>
              <Grid cols={2} gap={3}><Campo id="mo-o" rotulo="Onda"><Input id="mo-o" type="number" min={1} max={999} value={o.onda} onChange={(e) => setO({ ...o, onda: e.target.value })} /></Campo><Campo id="mo-p" rotulo="Prioridade"><Input id="mo-p" type="number" min={-100} max={100} value={o.prioridade} onChange={(e) => setO({ ...o, prioridade: Number(e.target.value) })} /></Campo></Grid>
              <Campo id="mo-r" rotulo="Responsável"><Escolha id="mo-r" valor={o.responsavel_id} vazio="Ninguém" opcoes={responsaveis} aoMudar={(v) => setO({ ...o, responsavel_id: v })} /></Campo>
              <Button size="sm" variant="outline" className="self-start" disabled={ocupado} onClick={() => enviar('patch', `/crm/migracao/${c.id}`, { onda: o.onda === '' ? null : Number(o.onda), prioridade: o.prioridade, responsavel_id: o.responsavel_id ? Number(o.responsavel_id) : null })}>Salvar</Button>
            </Stack>
          </CrmSecao>
          {c.virada_em && (
            <CrmSecao titulo="Dois lados sem repetir">
              <Stack gap={3}>
                <p className="m-0">Virada em {dia(c.virada_em)}{c.juntos_ate ? `, os dois juntos até ${dia(c.juntos_ate)}` : ''}.</p>
                <Button size="sm" variant="outline" className="self-start" onClick={conferir}>Conferir lançamentos</Button>
                {conf && (conf.pendencias.length === 0 ? <CrmPilula tom="ok">Nenhum lançamento repetido ou fora do lado certo</CrmPilula> : <ul className="m-0 list-disc pl-5">{conf.pendencias.map((p) => <li key={p}>{p}</li>)}</ul>)}
                {conf && !!conf.vindas_juntos && <p className="m-0 text-sm text-muted-foreground">{inteiro(conf.vindas_juntos)} venda(s) vieram do antigo enquanto os dois rodavam juntos.</p>}
                {conf && conf.em_dobro.length > 0 && <CrmMini cabecalho={['Data', 'Aqui', 'Antigo']} linhas={conf.em_dobro.map((l) => [l.data, l.aqui, l.antigo])} />}
              </Stack>
            </CrmSecao>
          )}
          {c.conferencia && <CrmSecao titulo={`Totais da simulação de ${dia(c.conferencia.em)}`}><CrmMini cabecalho={['', 'Antigo', 'Novo']} linhas={Object.entries(c.conferencia.totais).map(([k, t]) => [k, t.antigo.toLocaleString('pt-BR'), t.novo.toLocaleString('pt-BR')])} /></CrmSecao>}
          {c.historico.length > 0 && <CrmSecao titulo="História"><ul className="m-0 list-none p-0 text-sm">{c.historico.map((h, i) => <li key={i} className="py-1">{situacoes[h.para] ?? h.para}{h.nota ? `: ${h.nota}` : ''} <span className="text-xs text-muted-foreground">{dataHora(h.em)}{h.quem ? ` · ${h.quem}` : ''}</span></li>)}</ul></CrmSecao>}
        </>
      )}
    </CrmGaveta>
  );
}

MigracaoIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
