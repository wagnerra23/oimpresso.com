// @memcofre
//   tela: /estoque/consultas
//   module: Estoque (US-ESTOQUE-011)
//   tipo: LIST, só leitura, cinco visões na mesma tela
//   rules: nada aqui grava · custo e valor só com permissão, decidido no servidor · Tier 0 e filial no servidor
//   adrs: 0093, 0104
//
// O servidor devolve só a visão aberta; trocar de visão ou filtrar é uma visita nova, então o endereço pode ser salvo.

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Icon } from '@/Components/Icon';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Segmented } from '@/Components/ui/segmented';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState, type ReactNode } from 'react';

type Visao = 'situacao' | 'data' | 'lote' | 'estranhos' | 'fornecedores';
type Situacao = 'ruptura' | 'vai_faltar' | 'parado' | 'excesso' | 'normal';

interface Filtros {
  ver: Visao;
  local: number | null;
  busca: string;
  dia: string;
  lote: string;
  situacao: Situacao | null;
}

interface Linha {
  variation_id: number;
  location_id: number;
  produto: string;
  sku: string;
  unidade: string;
  local: string;
  saldo: number;
  custo?: number | null;
  valor?: number | null;
  prometido?: number;
  a_chegar?: number;
  /** parte do saldo em endereço bloqueado, já fora do previsto */
  bloqueado?: number;
  previsto?: number;
  cobertura?: number | null;
  dias_parado?: number | null;
  situacao?: Situacao;
  esperado?: number;
  motivo?: 'negativo' | 'extrato' | 'custo';
}

interface Lista {
  total: number;
  valor: number | null;
  linhas: Linha[];
}

interface Painel extends Lista {
  resumo: { valor: number | null; giro: number | null; situacoes: Record<Situacao, { itens: number; valor: number | null }> };
  pedidos_atrasados: number;
}

interface Rastreio {
  nada?: boolean;
  origens: {
    tipo: string; referencia: string; data: string; fornecedor: string | null; produto: string; quantidade: number; unidade: string; local: string; validade: string | null;
    insumos: { produto: string; lote: string | null; fornecedor: string | null; referencia: string; quantidade: number; unidade: string }[];
  }[];
  ordens: { referencia: string; data: string; produto: string; lote: string | null; quantidade: number; unidade: string }[];
  vendas: { id: number; numero: string; data: string; cliente: string; produto: string; quantidade: number; unidade: string }[];
  em_estoque: { produto: string; lote: string | null; local: string; quantidade: number; unidade: string }[];
}

interface Fornecedor {
  id: number;
  nome: string;
  compras: number;
  no_prazo: number | null;
  atraso_medio: number | null;
  devolvido: number | null;
  variacao_preco: number | null;
  nota: number | null;
}

export interface ConsultasPageProps {
  filtros: Filtros;
  filiais: { id: number; nome: string }[];
  ver_custo: boolean;
  dados: Lista | Painel | Rastreio | { linhas: Fornecedor[] } | null;
}

const VISOES: { value: Visao; label: string }[] = [
  { value: 'situacao', label: 'Hoje' },
  { value: 'data', label: 'Numa data' },
  { value: 'lote', label: 'Rastrear lote' },
  { value: 'estranhos', label: 'Conferir' },
  { value: 'fornecedores', label: 'Fornecedores' },
];

const SITUACAO: Record<Situacao, { texto: string; tom: 'danger' | 'warning' | 'info' | 'neutral' | 'success' }> = {
  ruptura: { texto: 'Acabou', tom: 'danger' },
  vai_faltar: { texto: 'Vai faltar', tom: 'warning' },
  parado: { texto: 'Parado', tom: 'info' },
  excesso: { texto: 'Sobrando', tom: 'neutral' },
  normal: { texto: 'Em dia', tom: 'success' },
};

const ORIGEM: Record<string, string> = { purchase: 'Compra', production_purchase: 'Fabricado aqui', opening_stock: 'Estoque inicial', purchase_transfer: 'Veio de outra filial' };

const n = (v: number | null | undefined) => (v == null ? '' : v.toLocaleString('pt-BR', { maximumFractionDigits: 4 }));
const reais = (v: number | null | undefined) => (v == null ? '' : v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }));
const data = (iso: string) => iso.split('-').reverse().join('/');

function Tabela({ colunas, vazio, children }: { colunas: { titulo: string; direita?: boolean }[]; vazio: string | false; children: ReactNode }) {
  if (vazio) return <p className="py-10 text-center text-sm text-muted-foreground">{vazio}</p>;
  return (
    <div className="overflow-x-auto">
      <table className="w-full text-sm">
        <thead>
          <tr className="border-b border-border text-xs text-muted-foreground">
            {colunas.map((c) => (
              <th key={c.titulo} className={`px-3 py-2 font-medium ${c.direita ? 'text-right' : 'text-left'}`}>{c.titulo}</th>
            ))}
          </tr>
        </thead>
        <tbody className="divide-y divide-border">{children}</tbody>
      </table>
    </div>
  );
}

const Num = ({ children, forte }: { children: ReactNode; forte?: boolean }) => (
  <td className={`px-3 py-2 text-right tabular-nums ${forte ? 'font-medium' : ''}`}>{children}</td>
);

function Produto({ l }: { l: Linha }) {
  return (
    <td className="px-3 py-2">
      <span className="font-medium">{l.produto}</span>
      <span className="block text-xs text-muted-foreground">{l.sku} · {l.local}</span>
    </td>
  );
}

const Resto = ({ d }: { d: Lista }) => (d.total > d.linhas.length ? (
  <p className="px-3 py-3 text-sm text-muted-foreground">Mostrando {d.linhas.length} de {n(d.total)}. Busque pelo produto ou escolha a filial para ver os outros.</p>
) : null);

function Hoje({ d, atual, verCusto, onFiltrar }: { d: Painel; atual: Situacao | null; verCusto: boolean; onFiltrar: (s: Situacao | null) => void }) {
  return (
    <Stack>
      <Grid fit="xs" gap={3}>
        {(['ruptura', 'vai_faltar', 'parado', 'excesso'] as Situacao[]).map((s) => {
          const r = d.resumo.situacoes[s];
          return (
            <button key={s} type="button" aria-pressed={atual === s} onClick={() => onFiltrar(atual === s ? null : s)}
              className={`rounded-lg border bg-card p-3 text-left hover:bg-muted ${atual === s ? 'border-primary' : 'border-border'}`}>
              <span className="text-xs text-muted-foreground">{SITUACAO[s].texto}</span>
              <span className="block text-xl font-semibold tabular-nums">{n(r.itens)}</span>
              <span className="text-xs text-muted-foreground">{(s === 'parado' || s === 'excesso') && r.valor !== null ? reais(r.valor) : s === 'ruptura' ? 'teve saída e está sem saldo' : s === 'vai_faltar' ? 'prometido maior que o previsto' : ''}</span>
            </button>
          );
        })}
      </Grid>
      <p className="text-sm text-muted-foreground">
        {[
          d.resumo.valor !== null && `${reais(d.resumo.valor)} em estoque`,
          d.resumo.giro !== null && `gira ${n(d.resumo.giro)} ${d.resumo.giro === 1 ? 'vez' : 'vezes'} por ano`,
          d.pedidos_atrasados > 0 && `${d.pedidos_atrasados} ${d.pedidos_atrasados === 1 ? 'pedido de compra atrasado' : 'pedidos de compra atrasados'}`,
        ].filter(Boolean).join(' · ')}
      </p>
      <Card className="py-0">
        <CardContent className="p-0">
          <Tabela vazio={d.linhas.length === 0 && 'Nenhum produto aqui.'} colunas={[
            { titulo: 'Produto' }, { titulo: 'Saldo', direita: true }, { titulo: 'A chegar', direita: true }, { titulo: 'Prometido', direita: true }, { titulo: 'Previsto', direita: true },
            { titulo: 'Dá para', direita: true }, ...(verCusto ? [{ titulo: 'Valor', direita: true }] : []), { titulo: 'Situação' },
          ]}>
            {d.linhas.map((l) => (
              <tr key={`${l.variation_id}-${l.location_id}`}>
                <Produto l={l} />
                <Num forte>
                  {n(l.saldo)} {l.unidade}
                  {l.bloqueado ? <span className="block text-xs font-normal text-muted-foreground">{n(l.bloqueado)} em endereço bloqueado</span> : null}
                </Num>
                <Num>{l.a_chegar ? n(l.a_chegar) : ''}</Num>
                <Num>{l.prometido ? n(l.prometido) : ''}</Num>
                <Num>{n(l.previsto)}</Num>
                <Num>{l.cobertura == null ? '' : l.cobertura > 365 ? 'mais de 1 ano' : `${n(l.cobertura)} ${l.cobertura === 1 ? 'dia' : 'dias'}`}</Num>
                {verCusto && <Num>{reais(l.valor)}</Num>}
                <td className="px-3 py-2">
                  <Badge variant={SITUACAO[l.situacao!].tom} dot>{SITUACAO[l.situacao!].texto}{l.situacao === 'parado' && l.dias_parado ? ` há ${l.dias_parado} dias` : ''}</Badge>
                </td>
              </tr>
            ))}
          </Tabela>
          <Resto d={d} />
        </CardContent>
      </Card>
    </Stack>
  );
}

function NaData({ d, f, verCusto }: { d: Lista; f: Filtros; verCusto: boolean }) {
  return (
    <Card className="py-0">
      <CardContent className="p-0">
        <Inline justify="between" wrap className="border-b border-border px-3 py-3">
          <p className="text-sm">
            {d.total === 1 ? '1 produto' : `${n(d.total)} produtos`} com saldo em {data(f.dia)}{d.valor !== null && <>, no valor de <strong>{reais(d.valor)}</strong></>}
          </p>
          <Button asChild size="sm" variant="outline">
            <a href={`/estoque/consultas?${endereco({ ...f, situacao: null })}&planilha=1`}><Download className="mr-1 h-4 w-4" /> Planilha para o contador</a>
          </Button>
        </Inline>
        <Tabela vazio={d.linhas.length === 0 && 'Nenhum saldo nesta data.'} colunas={[
          { titulo: 'Produto' }, { titulo: 'Saldo', direita: true }, ...(verCusto ? [{ titulo: 'Custo', direita: true }, { titulo: 'Valor', direita: true }] : []),
        ]}>
          {d.linhas.map((l) => (
            <tr key={`${l.variation_id}-${l.location_id}`}>
              <Produto l={l} />
              <Num forte>{n(l.saldo)} {l.unidade}</Num>
              {verCusto && <><Num>{reais(l.custo)}</Num><Num>{reais(l.valor)}</Num></>}
            </tr>
          ))}
        </Tabela>
        <Resto d={d} />
      </CardContent>
    </Card>
  );
}

function Conferir({ d }: { d: Lista }) {
  const explicar = (l: Linha) => l.motivo === 'custo'
    ? `O custo foi de ${reais(l.esperado)} para ${reais(l.saldo)} entre as duas últimas entradas.`
    : l.motivo === 'extrato'
      ? `O saldo é ${n(l.saldo)} e a soma das entradas e saídas dá ${n(l.esperado)}.`
      : `O saldo está negativo: ${n(l.saldo)}.`;
  return (
    <Card className="py-0">
      <CardContent className="p-0">
        <Tabela vazio={d.linhas.length === 0 && 'Nada estranho: os saldos fecham com o extrato.'} colunas={[{ titulo: 'Produto' }, { titulo: 'O que olhar' }]}>
          {d.linhas.map((l) => (
            <tr key={`${l.motivo}-${l.variation_id}-${l.location_id}`}>
              <Produto l={l} />
              <td className="px-3 py-2">{explicar(l)}</td>
            </tr>
          ))}
        </Tabela>
        <Resto d={d} />
      </CardContent>
    </Card>
  );
}

function Lote({ r, lote }: { r: Rastreio | null; lote: string }) {
  if (r === null) return <p className="py-10 text-center text-sm text-muted-foreground">Digite o número do lote para ver de onde veio e para onde foi.</p>;
  if (r.nada) return <p className="py-10 text-center text-sm text-muted-foreground">Nenhuma entrada com o lote {lote}.</p>;
  const quadro = (titulo: string, vazio: string, linhas: { chave: string; texto: ReactNode; lado: string }[]) => (
    <Card className="py-0">
      <CardContent className="p-4">
        <h2 className="text-sm font-semibold">{titulo}</h2>
        {linhas.length === 0 ? <p className="mt-2 text-sm text-muted-foreground">{vazio}</p> : (
          <ul className="mt-2 divide-y divide-border text-sm">
            {linhas.map((l) => (
              <Inline asChild key={l.chave} justify="between" align="start" gap={3}>
                <li className="py-2"><div>{l.texto}</div><span className="shrink-0 tabular-nums">{l.lado}</span></li>
              </Inline>
            ))}
          </ul>
        )}
      </CardContent>
    </Card>
  );
  const nota = (t: string) => <span className="block text-xs text-muted-foreground">{t}</span>;
  return (
    <Grid cols={1} gap={3} className="lg:grid-cols-2">
      {quadro('De onde veio', '', r.origens.map((o, i) => ({
        chave: `o${i}`, lado: `${n(o.quantidade)} ${o.unidade}`,
        texto: (
          <>
            {o.produto}
            {nota([ORIGEM[o.tipo] ?? 'Entrada', o.fornecedor, o.referencia, data(o.data), o.local, o.validade && `vence em ${data(o.validade)}`].filter(Boolean).join(' · '))}
            {o.insumos.map((x, k) => <span key={k} className="block text-xs">{n(x.quantidade)} {x.unidade} de {x.produto}{x.lote ? `, lote ${x.lote}` : ''}{x.fornecedor ? `, de ${x.fornecedor}` : ''}</span>)}
          </>
        ),
      })))}
      {quadro('Quem recebeu', 'Nenhuma venda saiu deste lote.', r.vendas.map((v, i) => ({
        chave: `v${i}`, lado: `${n(v.quantidade)} ${v.unidade}`, texto: <>{v.cliente || 'Sem cliente'}{nota(`Venda ${v.numero} · ${data(v.data)} · ${v.produto}`)}</>,
      })))}
      {quadro('O que foi feito com ele', 'Nenhuma ordem de fabricação usou este lote.', r.ordens.map((o, i) => ({
        chave: `f${i}`, lado: `${n(o.quantidade)} ${o.unidade}`, texto: <>{o.produto}{nota([`Ordem ${o.referencia}`, data(o.data), o.lote && `lote ${o.lote}`].filter(Boolean).join(' · '))}</>,
      })))}
      {quadro('Ainda no estoque', 'Não sobrou nada, nem do lote nem do que foi feito com ele.', r.em_estoque.map((e, i) => ({
        chave: `e${i}`, lado: `${n(e.quantidade)} ${e.unidade}`, texto: <>{e.produto}{nota([e.local, e.lote && `lote ${e.lote}`].filter(Boolean).join(' · '))}</>,
      })))}
    </Grid>
  );
}

function Fornecedores({ linhas }: { linhas: Fornecedor[] }) {
  const pct = (v: number | null) => (v === null ? '' : `${n(v)}%`);
  return (
    <Card className="py-0">
      <CardContent className="p-0">
        <Tabela vazio={linhas.length === 0 && 'Nenhuma compra nos últimos 12 meses.'} colunas={[
          { titulo: 'Fornecedor' }, { titulo: 'Compras', direita: true }, { titulo: 'No prazo', direita: true }, { titulo: 'Atraso médio', direita: true },
          { titulo: 'Devolvido', direita: true }, { titulo: 'Preço por compra', direita: true }, { titulo: 'Nota', direita: true },
        ]}>
          {linhas.map((f) => (
            <tr key={f.id}>
              <td className="px-3 py-2 font-medium">{f.nome}</td>
              <Num>{f.compras}</Num>
              <Num>{pct(f.no_prazo)}</Num>
              <Num>{f.atraso_medio === null ? '' : `${f.atraso_medio} ${f.atraso_medio === 1 ? 'dia' : 'dias'}`}</Num>
              <Num>{pct(f.devolvido)}</Num>
              <Num>{f.variacao_preco === null ? '' : `${f.variacao_preco > 0 ? '+' : ''}${pct(f.variacao_preco)}`}</Num>
              <Num forte>{f.nota === null ? '' : n(f.nota)}</Num>
            </tr>
          ))}
        </Tabela>
        {linhas.length > 0 && <p className="px-3 py-3 text-xs text-muted-foreground">Últimos 12 meses. Na nota, o prazo pesa 5, a devolução 3 e o preço 2; sem pedido com data prometida, não há nota.</p>}
      </CardContent>
    </Card>
  );
}

function endereco(f: Filtros): string {
  const q = new URLSearchParams({ ver: f.ver });
  if (f.local) q.set('local', String(f.local));
  if (f.ver === 'situacao' && f.situacao) q.set('situacao', f.situacao);
  if ((f.ver === 'situacao' || f.ver === 'data') && f.busca) q.set('busca', f.busca);
  if (f.ver === 'data') q.set('dia', f.dia);
  if (f.ver === 'lote' && f.lote) q.set('lote', f.lote);
  return q.toString();
}

function ConsultasIndex({ filtros: f, filiais, ver_custo, dados }: ConsultasPageProps) {
  const [texto, setTexto] = useState(f.ver === 'lote' ? f.lote : f.busca);
  const ir = (mudou: Partial<Filtros>) => router.visit(`/estoque/consultas?${endereco({ ...f, ...mudou })}`, { preserveScroll: true });
  const temBusca = f.ver === 'situacao' || f.ver === 'data' || f.ver === 'lote';

  return (
    <div>
      <PageHeader
        leading={<Icon name="search" size={18} className="mr-2 inline-block align-[-2px] text-primary" />}
        title="Consultas de estoque"
        subtitle="O que está acabando, o que está parado, o saldo de qualquer dia e o caminho de cada lote."
      />
      <Stack className="px-6 pb-8 pt-4">
        <Inline wrap gap={3} align="end">
          <div className="max-w-full overflow-x-auto"><Segmented aria-label="O que consultar" value={f.ver} options={VISOES} onValueChange={(v) => { setTexto(''); ir({ ver: v as Visao, situacao: null, busca: '', lote: '' }); }} /></div>
          {filiais.length > 1 && (
            <div className="w-48">
              <Select value={f.local ? String(f.local) : 'todas'} onValueChange={(v) => ir({ local: v === 'todas' ? null : Number(v) })}>
                <SelectTrigger aria-label="Filial"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectItem value="todas">Todas as filiais</SelectItem>
                  {filiais.map((x) => <SelectItem key={x.id} value={String(x.id)}>{x.nome}</SelectItem>)}
                </SelectContent>
              </Select>
            </div>
          )}
          {f.ver === 'data' && (
            <div>
              <Label htmlFor="ce-dia">Saldo no fim do dia</Label>
              <Input id="ce-dia" type="date" className="mt-1" value={f.dia} onChange={(e) => { if (/^[12]\d{3}-\d\d-\d\d$/.test(e.target.value)) ir({ dia: e.target.value }); }} />
            </div>
          )}
          {temBusca && (
            <form onSubmit={(e) => { e.preventDefault(); ir(f.ver === 'lote' ? { lote: texto.trim() } : { busca: texto.trim() }); }}>
              <Inline>
                <Input value={texto} onChange={(e) => setTexto(e.target.value)} aria-label={f.ver === 'lote' ? 'Número do lote' : 'Produto ou código'} placeholder={f.ver === 'lote' ? 'Número do lote' : 'Produto ou código'} />
                <Button type="submit" variant="outline">{f.ver === 'lote' ? 'Rastrear' : 'Buscar'}</Button>
              </Inline>
            </form>
          )}
        </Inline>
        {f.ver === 'situacao' && <Hoje d={dados as Painel} atual={f.situacao} verCusto={ver_custo} onFiltrar={(situacao) => ir({ situacao })} />}
        {f.ver === 'data' && <NaData d={dados as Lista} f={f} verCusto={ver_custo} />}
        {f.ver === 'lote' && <Lote r={dados as Rastreio | null} lote={f.lote} />}
        {f.ver === 'estranhos' && <Conferir d={dados as Lista} />}
        {f.ver === 'fornecedores' && <Fornecedores linhas={(dados as { linhas: Fornecedor[] }).linhas} />}
      </Stack>
    </div>
  );
}

ConsultasIndex.layout = (page: ReactNode) => (
  <AppShellV2 title="Consultas de estoque" breadcrumbItems={[{ label: 'Estoque', href: '/stock-adjustments' }, { label: 'Consultas' }]}>
    {page}
  </AppShellV2>
);

export default ConsultasIndex;
