// O ciclo de trabalho: a meta, o que cabe na equipe, o que falta por dia e quanto a equipe costuma entregar.
import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Box, Grid, Inline, Stack, Text } from '@/Components/layout';
import { Chart } from '@/Components/shared/Chart';
import EmptyState from '@/Components/shared/EmptyState';
import KpiCard from '@/Components/shared/KpiCard';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { dia, numero, plural, useAcao, type Pode } from './comum';
import { Buscar, Cartao, Escolher, Escrever, Janela, LinkDaTarefa, Miudo, Situacao } from './pecas';

interface Tarefa { id: string; titulo: string; situacao: string; quem: string | null; horas: number | null; meta: number | null }
interface Meta { id: number; texto: string; situacao: 'open' | 'done' | 'missed'; resultado: string | null; tarefas: number; prontas: number }
interface Ciclo {
  id: number; nome: string; meta: string; situacao: string; de: string; ate: string; cabe: number; previsto: number; sem_previsao: number; passa: boolean;
  manutencao: { reservado: number; usado: number }; tarefas: Tarefa[]; metas: Meta[]; dias: Array<{ dia: string; faltam: number | null; horas: number | null; ideal: number }>;
  /** só no ciclo fechado */ fim?: { entregues: number; sobraram: number; proximo: string | null; bom: string | null; ruim: string | null } | null;
}
interface Dados {
  lista: Array<{ id: number; nome: string; situacao: string; projeto: string }>; ciclo: Ciclo | null;
  ritmo: { ciclos: Array<{ nome: string; tarefas: number; horas: number }>; tarefas: number; horas: number };
  planos: Plano[]; equipes: Array<{ id: number; nome: string; projetos: string[] }>; soltas: Array<{ id: string; titulo: string; horas: number | null; prioridade: string }>;
}
interface Plano { id: number; nome: string; equipe: string; situacao: string; de: string; ate: string; meta: string | null; tarefas: number; prontas: number; espera: Array<{ id: string; titulo: string; de: string; de_titulo: string; de_equipe: string; de_situacao: string }> }
const NOVO = { nome: '', de: '', ate: '', meta: '', metas: '', projeto: '' };
const DO_CICLO: Record<string, string> = { active: 'Andando', planning: 'Planejado', closed: 'Fechado' };
const DA_META = { open: 'Aberta', done: 'Alcançada', missed: 'Não alcançada' };

export default function Ciclos({ dados, pode }: { dados: Dados; pode: Pode }) {
  const { agir, indo } = useAcao();
  const c = dados.ciclo;
  const aberto = !!c && c.situacao !== 'closed';
  const [janela, setJanela] = useState<'abrir' | 'escolher' | 'fechar' | null>(null);
  const [novo, setNovo] = useState(NOVO);
  const [ids, setIds] = useState<string[]>([]);
  const [fim, setFim] = useState({ proximo: '', bom: '', ruim: '' });
  const proximos = dados.lista.filter((x) => x.id !== c?.id && x.situacao !== 'closed');
  const passados = c?.dias.filter((d) => d.faltam !== null) ?? [];

  return (
    <Stack gap={4}>
      <Inline justify="between" align="end" gap={3} wrap>
        <Box className="w-72 max-w-full">
          {dados.lista.length > 0 && <Escolher rotulo="Ciclo" valor={String(c?.id ?? '')} opcoes={dados.lista.map((x) => ({ value: String(x.id), label: `${x.nome} · ${DO_CICLO[x.situacao] ?? x.situacao}` }))}
            mudar={(ciclo) => router.get('/forja/desenvolvimento/ciclos', { ciclo }, { preserveScroll: true })} />}
        </Box>
        {pode.decidir && <Button size="sm" onClick={() => { setNovo(NOVO); setJanela('abrir'); }}>Abrir ciclo</Button>}
      </Inline>

      {!c && <EmptyState icon="calendar-range" title="Nenhum ciclo ainda" description="Um ciclo é um prazo curto, com uma meta e o trabalho que cabe nele." />}
      {c && (
        <>
          <Cartao titulo={c.nome} acao={aberto && pode.decidir && (
            <>
              <Button size="sm" variant="outline" onClick={() => { setIds([]); setJanela('escolher'); }}>Pôr tarefas</Button>
              <Button size="sm" variant="outline" onClick={() => { setFim({ proximo: '', bom: '', ruim: '' }); setJanela('fechar'); }}>Fechar ciclo</Button>
            </>
          )}>
            <Text size="sm">{c.meta}</Text>
            <Miudo>{DO_CICLO[c.situacao] ?? c.situacao} · de {dia(c.de)} a {dia(c.ate)}</Miudo>
            {c.fim && <Text size="sm">{plural(c.fim.entregues, 'tarefa entregue', 'tarefas entregues')}{c.fim.sobraram > 0 && `; ${plural(c.fim.sobraram, 'passou', 'passaram')} ${c.fim.proximo ? `para “${c.fim.proximo}”` : 'do prazo, sem outro ciclo'}`}.</Text>}
            {c.fim?.bom && <Text size="sm" className="whitespace-pre-line"><b>Foi bem:</b> {c.fim.bom}</Text>}
            {c.fim?.ruim && <Text size="sm" className="whitespace-pre-line"><b>Dá para melhorar:</b> {c.fim.ruim}</Text>}
          </Cartao>
          <Grid gap={3} className="grid-cols-2 lg:grid-cols-4">
            <KpiCard label="Cabe na equipe" value={`${numero(c.cabe)} h`} description={c.cabe ? undefined : 'Diga as horas de cada pessoa em Ajustes'} />
            <KpiCard label="Previsto" value={`${numero(c.previsto)} h`} tone={c.passa ? 'warning' : 'default'}
              description={c.passa ? `Passa ${numero(c.previsto - c.cabe)} h do que cabe` : c.sem_previsao ? `${plural(c.sem_previsao, 'tarefa', 'tarefas')} sem horas previstas` : undefined} />
            <KpiCard label="Para manutenção" value={`${numero(c.manutencao.usado)} de ${numero(c.manutencao.reservado)} h`} tone={c.manutencao.usado > c.manutencao.reservado ? 'warning' : 'default'} />
            <KpiCard label="A equipe entrega" value={dados.ritmo.ciclos.length ? `${numero(dados.ritmo.tarefas)} por ciclo` : '—'}
              description={dados.ritmo.ciclos.length ? `média dos últimos ${dados.ritmo.ciclos.length}, ${numero(dados.ritmo.horas)} h` : 'Aparece quando o primeiro ciclo fechar'} />
          </Grid>
          {passados.length > 1 && (
            <Cartao titulo="Quantas faltam, dia a dia">
              <Chart type="line" height={160} keyboard axis grid ariaLabel="Tarefas que faltam por dia" data={passados.map((d) => ({ label: dia(d.dia).slice(0, 5), value: d.faltam ?? 0 }))} formatValue={(v) => numero(v)}
                summary={`Faltam ${passados.at(-1)?.faltam} tarefas; no ritmo certo faltariam ${numero(passados.at(-1)?.ideal)}.`} />
              <Miudo>Faltam {passados.at(-1)?.faltam}. No ritmo certo, hoje faltariam {numero(passados.at(-1)?.ideal)}.</Miudo>
            </Cartao>
          )}
          {c.metas.length > 0 && (
            <Cartao titulo="Metas">
              <Stack gap={2} divider>
                {c.metas.map((m) => (
                  <Inline key={m.id} justify="between" gap={3} wrap className="pb-2 last:pb-0">
                    <Stack gap={0}><Text size="sm">{m.texto}</Text><Miudo>{plural(m.prontas, 'pronta', 'prontas')} de {m.tarefas}{m.resultado ? ` · ${m.resultado}` : ''}</Miudo></Stack>
                    <Inline gap={2}>
                      <Badge variant={m.situacao === 'done' ? 'success' : m.situacao === 'missed' ? 'warning' : 'neutral'} dot>{DA_META[m.situacao]}</Badge>
                      {aberto && pode.decidir && (m.situacao === 'open'
                        ? <>
                          <Button size="sm" variant="ghost" disabled={indo} onClick={() => void agir(`/forja/desenvolvimento/metas/${m.id}`, { situacao: 'done' })}>Alcançada</Button>
                          <Button size="sm" variant="ghost" disabled={indo} onClick={() => void agir(`/forja/desenvolvimento/metas/${m.id}`, { situacao: 'missed' })}>Não deu</Button>
                        </>
                        : <Button size="sm" variant="ghost" disabled={indo} onClick={() => void agir(`/forja/desenvolvimento/metas/${m.id}`, { situacao: 'open' })}>Reabrir</Button>)}
                    </Inline>
                  </Inline>
                ))}
              </Stack>
            </Cartao>
          )}
          <Cartao titulo={plural(c.tarefas.length, 'tarefa', 'tarefas')}>
            {c.tarefas.length === 0 && <Text size="sm" tone="muted">{c.fim ? 'Nenhuma ficou neste ciclo.' : 'Nada escolhido ainda.'}</Text>}
            <Stack gap={2} divider>
              {c.tarefas.map((t) => (
                <Inline key={t.id} justify="between" gap={3} wrap className="pb-2 last:pb-0">
                  <Inline gap={2} wrap><Situacao s={t.situacao} /><LinkDaTarefa id={t.id}>{t.titulo}</LinkDaTarefa><Miudo>{[t.quem ?? 'sem ninguém', t.horas === null ? 'sem horas previstas' : `${numero(t.horas)} h`].join(' · ')}</Miudo></Inline>
                  {aberto && pode.decidir && (
                    <Inline gap={2}>
                      {c.metas.length > 0 && <Box className="w-48"><Escolher rotulo="Ajuda na meta" valor={String(t.meta ?? '')} vazio="Nenhuma" opcoes={c.metas.map((m) => ({ value: String(m.id), label: m.texto }))}
                        mudar={(meta) => void agir('/forja/desenvolvimento/metas/ligar', { tarefa: t.id, meta: meta ? Number(meta) : null })} /></Box>}
                      <Button size="sm" variant="ghost" disabled={indo} aria-label={`Tirar ${t.titulo} do ciclo`} onClick={() => void agir(`/forja/desenvolvimento/ciclos/${c.id}/tarefas`, { ids: [t.id], entra: false })}>Tirar</Button>
                    </Inline>
                  )}
                </Inline>
              ))}
            </Stack>
          </Cartao>
        </>
      )}

      {dados.planos.length > 1 && (
        <Cartao titulo="Todas as equipes" id="planos">
          <Stack gap={3} divider>
            {dados.planos.map((p) => (
              <Stack key={p.id} gap={1} className="pb-3 last:pb-0">
                <Inline gap={2} wrap><Text size="sm" weight="medium">{p.equipe}: {p.nome}</Text><Badge variant={p.situacao === 'active' ? 'info' : 'neutral'} dot>{DO_CICLO[p.situacao] ?? p.situacao}</Badge><Miudo>de {dia(p.de)} a {dia(p.ate)} · {plural(p.prontas, 'pronta', 'prontas')} de {p.tarefas}</Miudo></Inline>
                {p.espera.map((e) => <Text key={`${e.id}-${e.de}`} size="sm"><LinkDaTarefa id={e.id}>{e.titulo}</LinkDaTarefa> espera {e.de_equipe}: <LinkDaTarefa id={e.de}>{e.de_titulo}</LinkDaTarefa> <Situacao s={e.de_situacao} /></Text>)}
              </Stack>
            ))}
          </Stack>
        </Cartao>
      )}

      {janela === 'abrir' && (
        <Janela titulo="Abrir ciclo" explica="Com um ciclo andando, o novo fica planejado e começa quando este fechar." botao="Abrir ciclo" fechar={() => setJanela(null)}
          salvar={async () => {
            const r = await agir<{ id: number }>('/forja/desenvolvimento/ciclos', { ...novo, projeto: novo.projeto || null, metas: novo.metas.split('\n').map((m) => m.trim()).filter(Boolean) }, true);
            if (r.dados) router.get('/forja/desenvolvimento/ciclos', { ciclo: r.dados.id });
            return r.erro;
          }}>
          <Escrever rotulo="Nome" valor={novo.nome} mudar={(nome) => setNovo({ ...novo, nome })} limite={100} />
          <Grid cols={2} gap={3}>
            <Escrever rotulo="Começa" tipo="date" valor={novo.de} mudar={(de) => setNovo({ ...novo, de })} />
            <Escrever rotulo="Termina" tipo="date" valor={novo.ate} mudar={(ate) => setNovo({ ...novo, ate })} />
          </Grid>
          <Escrever rotulo="Meta do ciclo" valor={novo.meta} mudar={(meta) => setNovo({ ...novo, meta })} limite={500} />
          <Escrever rotulo="Metas menores (opcional)" ajuda="Uma por linha." linhas={3} valor={novo.metas} mudar={(metas) => setNovo({ ...novo, metas })} />
          {dados.equipes.length > 1 && <Escolher rotulo="Equipe" valor={novo.projeto} vazio="Todas" mudar={(projeto) => setNovo({ ...novo, projeto })} opcoes={dados.equipes.flatMap((e) => (e.projetos[0] ? [{ value: e.projetos[0], label: e.nome }] : []))} />}
        </Janela>
      )}
      {janela === 'escolher' && c && (
        <Janela titulo="Pôr tarefas no ciclo" botao="Pôr no ciclo" fechar={() => setJanela(null)}
          salvar={async () => (ids.length ? (await agir(`/forja/desenvolvimento/ciclos/${c.id}/tarefas`, { ids, entra: true }, true)).erro : 'Escolha ao menos uma tarefa.')}>
          <Buscar rotulo="Tarefas" dica="Escreva parte do título" todos={dados.soltas.map((t) => ({ id: t.id, nome: `${t.titulo}${t.horas === null ? '' : ` · ${numero(t.horas)} h`}` }))} escolhidos={ids} mudar={setIds} />
          {c.cabe > 0 && <Miudo>{`Com estas: ${numero(c.previsto + ids.reduce((s, id) => s + (dados.soltas.find((t) => t.id === id)?.horas ?? 0), 0))} h de ${numero(c.cabe)} h que cabem.`}</Miudo>}
        </Janela>
      )}
      {janela === 'fechar' && c && (
        <Janela titulo={`Fechar ${c.nome}`} explica={`${plural(c.tarefas.filter((t) => t.situacao === 'done').length, 'pronta', 'prontas')}. ${plural(c.tarefas.filter((t) => t.situacao !== 'done').length, 'sobrou', 'sobraram')}.`} botao="Fechar ciclo" fechar={() => setJanela(null)}
          salvar={async () => (await agir(`/forja/desenvolvimento/ciclos/${c.id}/fechar`, { proximo: fim.proximo ? Number(fim.proximo) : null, bom: fim.bom || null, ruim: fim.ruim || null }, true)).erro}>
          <Escolher rotulo="O que sobrou vai para" valor={fim.proximo} mudar={(proximo) => setFim({ ...fim, proximo })} vazio="Fica sem ciclo" opcoes={proximos.map((x) => ({ value: String(x.id), label: x.nome }))} />
          <Escrever rotulo="O que foi bem (opcional)" linhas={2} limite={1000} valor={fim.bom} mudar={(bom) => setFim({ ...fim, bom })} />
          <Escrever rotulo="O que dá para melhorar (opcional)" linhas={2} limite={1000} valor={fim.ruim} mudar={(ruim) => setFim({ ...fim, ruim })} />
        </Janela>
      )}
    </Stack>
  );
}
