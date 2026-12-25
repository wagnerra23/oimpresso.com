// A semana do dono e os números do trabalho: quanto demora, quanto sai, o que deu problema e o que parou.
import { useState } from 'react';
import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import { Box, Grid, Inline, Stack, Text } from '@/Components/layout';
import { Chart } from '@/Components/shared/Chart';
import KpiCard from '@/Components/shared/KpiCard';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Segmented } from '@/Components/ui/segmented';
import { falar } from '@/Lib/chamados';
import { GRAVIDADES, dia, diaEHora, horas, nomeDe, numero, plural, type Empresa, type Pode } from './comum';
import { BuscarEmpresas, Cartao, Escolher, Escrever, LinkDaTarefa, Miudo } from './pecas';
import type { Filtros } from '../Index';

interface Curta { id: string; titulo: string; quem: string | null; prazo?: string | null }
interface Dados {
  periodo: {
    entregas: number; entregas_por_semana: number; dias_ate_entregar: number | null; no_prazo_pct: number | null; versoes: number; versoes_por_semana: number; versoes_com_problema_pct: number | null;
    horas_ate_normalizar: number | null; nota_dos_clientes: number | null; notas: number; por_semana: Array<{ semana: string; entregas: number }>;
  };
  semana: { frase: string; saiu: Curta[]; atrasou: Curta[]; espera: Curta[]; paradas: Array<Curta & { situacao: string; dias: number }>; versoes: string[] };
  equipes: Array<{ id: number; nome: string }>; sem_dono: Curta[]; resultados: Array<{ id: string; titulo: string; esperado: string; obtido: string | null }>; empresas: Empresa[];
}
interface Relatorio {
  cliente: string; pedidos: number; atendidos: number; entregas: number; no_prazo: number; fora_do_prazo: number; cumprido_pct: number | null; minutos_cobra: number; minutos_nao_cobra: number;
  chamados: Array<{ id: number; texto?: string; gravidade: number; aberto_em: string; fechado_em: string | null; horas_uteis: number; limite: number; no_prazo: boolean }>;
}
const pct = (n: number | null) => (n === null ? '—' : `${n}%`);

function Lista({ titulo, itens, extra }: { titulo: string; itens: Curta[]; extra?: (t: never) => string }) {
  const [tudo, setTudo] = useState(false);
  return itens.length > 0 && (
    <Cartao titulo={`${titulo} (${itens.length})`}>
      <Stack gap={1}>
        {(tudo ? itens : itens.slice(0, 8)).map((t) => <Inline key={t.id} gap={2} wrap><LinkDaTarefa id={t.id}>{t.titulo}</LinkDaTarefa><Miudo>{[t.quem ?? 'sem ninguém', extra?.(t as never)].filter(Boolean).join(' · ')}</Miudo></Inline>)}
        {itens.length > 8 && <Button size="sm" variant="ghost" className="self-start" onClick={() => setTudo(!tudo)}>{tudo ? 'Mostrar menos' : `Mostrar as ${itens.length}`}</Button>}
      </Stack>
    </Cartao>
  );
}

export default function Medidas({ dados, filtros }: { dados: Dados; pode: Pode; filtros: Filtros }) {
  const [indo, setIndo] = useState(false);
  const [cliente, setCliente] = useState<number[]>([]);
  const [mes, setMes] = useState(filtros.mes);
  const [rel, setRel] = useState<Relatorio | null>(null);
  const { periodo: p, semana: s } = dados;
  const verRelatorio = async () => {
    setIndo(true);
    const r = await falar<{ relatorio: Relatorio }>(`/forja/desenvolvimento/clientes/${cliente[0]}/relatorio?mes=${mes}`);
    setIndo(false);
    setRel(r.dados?.relatorio ?? null);
    if (!r.ok) toast.error('Não foi possível montar o relatório. Tente de novo.');
  };

  const ver = (x: { dias?: string; equipe?: string }) => router.get('/forja/desenvolvimento/medidas', { dias: x.dias ?? String(filtros.dias), equipe: x.equipe ?? String(filtros.equipe ?? '') }, { preserveScroll: true });

  return (
    <Stack gap={4}>
      {dados.equipes.length > 1 && <Box className="w-60 max-w-full"><Escolher rotulo="Equipe" valor={String(filtros.equipe ?? '')} vazio="Todas" mudar={(equipe) => ver({ equipe })} opcoes={dados.equipes.map((e) => ({ value: String(e.id), label: e.nome }))} /></Box>}
      <Cartao titulo="A semana">
        <Text>{s.frase}</Text>
        {s.versoes.length > 0 && <Miudo>Versões que saíram: {s.versoes.join(', ')}</Miudo>}
      </Cartao>
      <Grid fit="md" gap={3}>
        <Lista titulo="Esperando você" itens={s.espera} />
        <Lista titulo="Atrasadas" itens={s.atrasou} extra={(t: Curta) => `era para ${dia(t.prazo)}`} />
        <Lista titulo="Paradas" itens={s.paradas} extra={(t: { dias: number }) => `há ${plural(t.dias, 'dia', 'dias')} sem mudança`} />
        <Lista titulo="De quem saiu da equipe" itens={dados.sem_dono} />
        <Lista titulo="Saíram" itens={s.saiu} />
      </Grid>

      <Inline justify="between" gap={3} wrap>
        <Text as="h2" weight="semibold">Os números</Text>
        <Segmented aria-label="Período" value={String(filtros.dias)} onValueChange={(dias) => ver({ dias })}
          options={[{ value: '30', label: '30 dias' }, { value: '90', label: '90 dias' }, { value: '365', label: '1 ano' }]} />
      </Inline>
      <Grid gap={3} className="grid-cols-2 lg:grid-cols-3">
        <KpiCard label="Dias até entregar" value={numero(p.dias_ate_entregar)} description="Metade sai antes disso, contando do pedido" />
        <KpiCard label="Entregas por semana" value={numero(p.entregas_por_semana)} description={plural(p.entregas, 'entrega', 'entregas')} />
        <KpiCard label="No prazo" value={pct(p.no_prazo_pct)} description="Das que tinham prazo" />
        <KpiCard label="Versões com problema" value={pct(p.versoes_com_problema_pct)} description={plural(p.versoes, 'versão', 'versões')} />
        <KpiCard label="Horas até voltar ao normal" value={numero(p.horas_ate_normalizar)} />
        <KpiCard label="Nota dos clientes" value={numero(p.nota_dos_clientes)} description={p.notas ? `de 5, ${plural(p.notas, 'resposta', 'respostas')}` : 'Ninguém respondeu ainda'} />
      </Grid>
      {p.por_semana.length > 1 && <Cartao titulo="Entregas por semana"><Chart type="bar" height={160} keyboard axis grid={Math.min(4, Math.max(1, ...p.por_semana.map((x) => x.entregas)))} ariaLabel="Entregas por semana" data={p.por_semana.map((x) => ({ label: dia(x.semana).slice(0, 5), value: x.entregas }))} formatValue={(v) => numero(v, 0)} />
        <Miudo>Cada barra é uma semana, de {dia(p.por_semana[0]!.semana).slice(0, 5)} até {dia(p.por_semana.at(-1)!.semana).slice(0, 5)}.</Miudo></Cartao>}

      <Cartao titulo="Relatório do cliente">
        <Grid fit="sm" gap={3}>
          <BuscarEmpresas um rotulo="Cliente" empresas={dados.empresas} escolhidas={cliente} mudar={(c) => { setCliente(c); setRel(null); }} />
          <Escrever rotulo="Mês" tipo="month" valor={mes} mudar={(m) => { setMes(m); setRel(null); }} />
        </Grid>
        <Button size="sm" className="self-start" disabled={!cliente.length || !mes || indo} onClick={() => void verRelatorio()}>Ver relatório</Button>
        {rel && (
          <Stack gap={3} data-contract="relatorio-do-cliente">
            <Text size="sm">
              {rel.cliente} fez {plural(rel.pedidos, 'pedido', 'pedidos')}; {plural(rel.atendidos, 'foi atendido', 'foram atendidos')}.{' '}
              {rel.cumprido_pct === null ? 'Nenhum chegou ao prazo ainda.' : `${rel.cumprido_pct}% no prazo combinado.`} {horas(rel.minutos_cobra)} de trabalho no pacote{rel.minutos_nao_cobra ? ` e ${horas(rel.minutos_nao_cobra)} por nossa conta` : ''}.
            </Text>
            <Stack gap={1}>
              {rel.chamados.map((c) => (
                <Inline key={c.id} gap={2} wrap>
                  <Badge variant={c.no_prazo ? 'success' : 'danger'} dot>{c.no_prazo ? 'No prazo' : 'Passou'}</Badge>
                  <Text as="span" size="sm">Chamado {c.id}</Text>
                  <Miudo>{nomeDe(GRAVIDADES, Math.max(1, c.gravidade))} · {numero(c.horas_uteis)} de {numero(c.limite)} horas úteis · aberto em {diaEHora(c.aberto_em)}{c.fechado_em ? '' : ', ainda aberto'}</Miudo>
                </Inline>
              ))}
            </Stack>
          </Stack>
        )}
      </Cartao>

      {dados.resultados.length > 0 && (
        <Cartao titulo="Deu o resultado que se esperava?">
          <Stack gap={2} divider>
            {dados.resultados.map((r) => <Stack key={r.id} gap={0} className="pb-2 last:pb-0"><LinkDaTarefa id={r.id}>{r.titulo}</LinkDaTarefa><Text size="sm">Esperado: {r.esperado}</Text><Text size="sm" tone={r.obtido ? 'default' : 'muted'}>{r.obtido ? `Aconteceu: ${r.obtido}` : 'Falta dizer o que aconteceu.'}</Text></Stack>)}
          </Stack>
        </Cartao>
      )}
    </Stack>
  );
}
