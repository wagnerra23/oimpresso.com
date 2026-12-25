// Gestao/PainelDoDono — o que espera a pessoa, o ritmo do mês, o dinheiro e a equipe. O servidor só manda os
// cartões que ela pode ver, na ordem que ela escolheu.
import { useState, type ReactNode } from 'react';
import { Link, router } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Grid, Inline, Stack } from '@/Components/layout';
import { brl, comparado, deQuem, diaMesAno, enviar, numeroBr, porcento } from './_components/formatos';
import { Bloco, CorpoDaGestao, KpiCardDaGestao, KpiGridDaGestao, TabelaDaGestao, type Opcao } from './_components/gestao';

interface Cartoes {
  espera?: { o_que: string; quantos: number; desde: string | null; onde: string }[];
  vendas?: { vendido: number; mesmos_dias_antes: number; mes_anterior: number | null; variacao_pct: number | null; previsao: number | null; dia: number; dias: number };
  metas?: { id: number; titulo: string; de: string; pct: number; no_ritmo: boolean; batida: boolean }[];
  dinheiro?: { receber: number; receber_atrasado: number; mensalidade: number; pagar: number; pagar_atrasado: number };
  mudou?: { tipo: string; nome: string; agora: number; antes: number; diferenca: number; lancamentos: { id: number; numero: string; valor: number }[] }[];
  producao?: { abertos: number; atrasados: number; por_area: { area: string; abertos: number; atrasados: number }[] };
  equipe?: { pessoas: number; fora_hoje: number; fora: { user_id: number; pessoa: string; tipo: string; de: string; ate: string; hoje: boolean }[]; aniversarios: { nome: string; dia: string }[]; marcacao_faltando: { user_id: number; pessoa: string; dia: string; falta: string | null; hora: string | null }[] };
}
interface Props {
  cartoes: Cartoes; ordem: (keyof Cartoes)[]; disponiveis: { chave: keyof Cartoes; nome: string; area: string }[]; loja: number | null; lojas: Opcao[]; periodo: { de: string; ate: string } | null;
  resumos: { tipo: string; de: string; ate: string; texto: string[] }[];
}

function Cartao({ chave, titulo, c }: { chave: keyof Cartoes; titulo: string; c: Cartoes }) {
  let corpo: ReactNode = null;
  if (chave === 'espera' && c.espera) {
    corpo = <TabelaDaGestao linhas={c.espera} chave={(e) => e.o_que} vazio="Nada esperando você." colunas={[
      { titulo: 'O quê', valor: (e) => <Link href={e.onde} className="underline-offset-2 hover:underline">{e.o_que}</Link> }, { titulo: 'Quantos', direita: true, valor: (e) => e.quantos }, { titulo: 'Data', direita: true, valor: (e) => diaMesAno(e.desde) }]} />;
  } else if (chave === 'vendas' && c.vendas) {
    const v = c.vendas;
    corpo = (
      <Stack gap={1} className="text-sm tabular-nums">
        <strong className="text-2xl">{brl(v.vendido)}</strong>
        <span>{v.variacao_pct === null ? `Sem venda ${v.previsao === null ? 'no período anterior' : 'nos mesmos dias do mês anterior'}.` : `${comparado(v.variacao_pct, v.previsao === null ? `dos ${v.dias} dias anteriores` : `dos mesmos ${v.dia} dias do mês anterior`)} (${brl(v.mesmos_dias_antes)}).`}</span>
        {v.previsao !== null && <span className="text-muted-foreground">Neste ritmo, o mês fecha em {brl(v.previsao)}. O anterior fechou em {brl(v.mes_anterior)}.</span>}
      </Stack>
    );
  } else if (chave === 'metas' && c.metas) {
    corpo = <TabelaDaGestao linhas={c.metas} chave={(m) => m.id} destaque={(m) => !m.no_ritmo} vazio="Nenhuma meta neste mês." colunas={[
      { titulo: 'Meta', valor: (m) => (deQuem(m.titulo, m.de) ? `${m.titulo} (${m.de})` : m.titulo) }, { titulo: 'Feito', direita: true, valor: (m) => porcento(m.pct) }, { titulo: 'Situação', direita: true, valor: (m) => (m.batida ? 'Batida' : m.no_ritmo ? 'No ritmo' : 'Fora do ritmo') }]} />;
  } else if (chave === 'dinheiro' && c.dinheiro) {
    corpo = (
      <KpiGridDaGestao cols={2}>
        <KpiCardDaGestao label="A receber" value={brl(c.dinheiro.receber)} description={`${brl(c.dinheiro.receber_atrasado)} em atraso${c.dinheiro.mensalidade ? `, ${brl(c.dinheiro.mensalidade)} de mensalidade` : ''}`} />
        <KpiCardDaGestao label="A pagar" value={brl(c.dinheiro.pagar)} description={`${brl(c.dinheiro.pagar_atrasado)} em atraso`} />
      </KpiGridDaGestao>
    );
  } else if (chave === 'mudou' && c.mudou) {
    corpo = <TabelaDaGestao linhas={c.mudou} chave={(m) => `${m.tipo}-${m.nome}`} vazio="Nada mudou contra o período anterior." colunas={[
      { titulo: 'O que', valor: (m) => `${m.tipo === 'despesa' ? 'Despesa' : 'Venda'}: ${m.nome}` }, { titulo: 'Diferença', direita: true, valor: (m) => `${m.diferenca > 0 ? '+' : ''}${brl(m.diferenca)}` },
      { titulo: 'Lançamentos', valor: (m) => m.lancamentos.map((l) => `${l.numero} (${brl(l.valor)})`).join(', ') }]} />;
  } else if (chave === 'producao' && c.producao) {
    corpo = (
      <Stack gap={1} className="text-sm">
        {c.producao.abertos === 0 ? <p className="m-0 text-muted-foreground">Nenhum serviço em aberto.</p>
          : <p className="m-0"><strong className="text-2xl tabular-nums">{numeroBr(c.producao.abertos)}</strong> em aberto, {c.producao.atrasados === 0 ? 'nenhum' : numeroBr(c.producao.atrasados)} com a entrega atrasada.</p>}
        {c.producao.por_area.length > 1 && c.producao.por_area.map((a) => <span key={a.area}>{a.area}: {numeroBr(a.abertos)} em aberto, {numeroBr(a.atrasados)} em atraso.</span>)}
      </Stack>
    );
  } else if (chave === 'equipe' && c.equipe) {
    const e = c.equipe;
    corpo = (
      <Stack gap={3}>
        <p className="text-sm">{e.pessoas - e.fora_hoje} de {e.pessoas} trabalham hoje.</p>
        <TabelaDaGestao linhas={e.fora} chave={(f, i) => `${f.user_id}-${i}`} vazio="Ninguém fora nos próximos sete dias." colunas={[{ titulo: 'Fora', valor: (f) => f.pessoa }, { titulo: 'Motivo', valor: (f) => f.tipo }, { titulo: 'Período', direita: true, valor: (f) => `${diaMesAno(f.de)} a ${diaMesAno(f.ate)}` }]} />
        {e.marcacao_faltando.length > 0 && <TabelaDaGestao linhas={e.marcacao_faltando} chave={(m) => `${m.user_id}-${m.dia}`} vazio="" colunas={[{ titulo: 'Ponto incompleto', valor: (m) => m.pessoa }, { titulo: 'Dia', valor: (m) => diaMesAno(m.dia) }, { titulo: 'Parece faltar', valor: (m) => (m.falta ? `${m.falta}, de costume às ${m.hora}` : 'uma marcação') }]} />}
        {e.aniversarios.length > 0 && <p className="text-sm text-muted-foreground">Aniversários do mês: {e.aniversarios.map((a) => `${a.nome} (dia ${a.dia})`).join(', ')}.</p>}
      </Stack>
    );
  }
  return <Bloco titulo={titulo}>{corpo}</Bloco>;
}

export default function Painel({ cartoes, ordem, disponiveis, loja, lojas, periodo, resumos }: Props) {
  const [datas, setDatas] = useState(periodo ?? { de: '', ate: '' });
  const ver = (l: string, d: { de: string; ate: string } | null) => router.get('/gestao/painel', { ...(l === '0' ? {} : { loja: l }), ...(d ?? {}) }, { preserveScroll: true });
  const [escolhendo, setEscolhendo] = useState(false);
  const nome = (k: keyof Cartoes) => disponiveis.find((d) => d.chave === k)?.nome ?? '';
  const trocar = (k: keyof Cartoes) => enviar('/gestao/painel/cartoes', { cartoes: ordem.includes(k) ? ordem.filter((o) => o !== k) : [...ordem, k] });
  const subir = (k: keyof Cartoes) => { const i = ordem.indexOf(k); const n = [...ordem]; n.splice(i, 1); n.splice(i - 1, 0, k); enviar('/gestao/painel/cartoes', { cartoes: n }); };

  return (
    <>
      <div data-contract="cabecalho">
        <PageHeader title="Painel" subtitle="O que espera você e como vai o mês" below={<ModuleTabs modulo="Gestão" />} actions={
          <Inline gap={2} align="center">
            {lojas.length > 1 && (
              <Select value={String(loja ?? 0)} onValueChange={(v) => ver(v, periodo)}>
                <SelectTrigger aria-label="Loja"><SelectValue /></SelectTrigger>
                <SelectContent><SelectItem value="0">Todas as lojas</SelectItem>{lojas.map((l) => <SelectItem key={l.id} value={String(l.id)}>{l.nome}</SelectItem>)}</SelectContent>
              </Select>
            )}
            <Button type="button" size="sm" variant="outline" aria-expanded={escolhendo} onClick={() => setEscolhendo(!escolhendo)}>Escolher cartões</Button>
          </Inline>
        } />
      </div>
      <CorpoDaGestao>
        <Inline gap={3} align="end" wrap data-contract="periodo">
          <Stack gap={1}><Label htmlFor="p-de">De</Label><Input id="p-de" type="date" value={datas.de} onChange={(e) => setDatas({ ...datas, de: e.target.value })} /></Stack>
          <Stack gap={1}><Label htmlFor="p-ate">Até</Label><Input id="p-ate" type="date" value={datas.ate} onChange={(e) => setDatas({ ...datas, ate: e.target.value })} /></Stack>
          <Button type="button" size="sm" variant="outline" disabled={!datas.de || !datas.ate} onClick={() => ver(String(loja ?? 0), datas)}>Ver período</Button>
          {periodo && <Button type="button" size="sm" variant="ghost" onClick={() => ver(String(loja ?? 0), null)}>Voltar ao mês</Button>}
          <span className="w-full text-sm text-muted-foreground sm:w-auto">{periodo ? `Vendas e o que mudou: ${diaMesAno(periodo.de)} a ${diaMesAno(periodo.ate)}. O resto é a situação de agora.` : 'Vendas e o que mudou: este mês, até hoje.'}</span>
        </Inline>
        {escolhendo && (
          <Bloco titulo="Cartões do meu painel" ancora="escolha">
            <Stack gap={2}>
              {[...ordem, ...disponiveis.map((d) => d.chave).filter((k) => !ordem.includes(k))].map((k, i) => (
                <Inline key={k} gap={3} align="center">
                  <Checkbox id={`c-${k}`} checked={ordem.includes(k)} onCheckedChange={() => trocar(k)} />
                  <Label variant="shadcn" htmlFor={`c-${k}`} className="cursor-pointer">{nome(k)}</Label>
                  {ordem.includes(k) && i > 0 && <Button type="button" size="sm" variant="ghost" aria-label={`Subir ${nome(k)}`} onClick={() => subir(k)}>↑</Button>}
                </Inline>
              ))}
            </Stack>
          </Bloco>
        )}
        <Grid cols={1} gap={4} className="md:grid-cols-2 xl:grid-cols-3" data-contract="cartoes">
          {ordem.map((k) => <Cartao key={k} chave={k} titulo={nome(k)} c={cartoes} />)}
        </Grid>
        {ordem.length === 0 && <p className="text-sm text-muted-foreground">Nenhum cartão escolhido. Use Escolher cartões.</p>}
        {resumos.length > 0 && (
          <Bloco titulo="Resumos prontos" ancora="resumos">
            <Stack gap={4}>
              {resumos.map((r) => (
                <Stack key={`${r.tipo}-${r.de}`} gap={1}>
                  <strong className="text-sm">{r.tipo === 'mes' ? 'Mês' : 'Semana'} de {diaMesAno(r.de)} a {diaMesAno(r.ate)}</strong>
                  {r.texto.map((t) => <p key={t} className="text-sm">{t}</p>)}
                </Stack>
              ))}
            </Stack>
          </Bloco>
        )}
      </CorpoDaGestao>
    </>
  );
}

Painel.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
