/**
 * Pages/ComunicacaoVisual/Painel — painel da gráfica média e grande (US-COMVIS-039..043, 047).
 *
 * O que imprimir primeiro, o que comprar, aonde ir hoje, como foi o mês, quando a máquina para e o que ficou combinado
 * com cada cliente. Cada bloco só existe com a função ligada na empresa.
 *
 * A tela não calcula nada: ordem, previsão, compra e porcentagem vêm do servidor, e a recusa dele aparece no alerta.
 *
 * @see resources/js/Pages/ComunicacaoVisual/Painel.charter.md
 * @see resources/js/Pages/ComunicacaoVisual/Painel.casos.md
 * @see Modules/ComunicacaoVisual/Http/Controllers/PainelController.php
 */
import { useState, type FormEvent, type ReactNode } from 'react';
import { Deferred, Head, Link, router } from '@inertiajs/react';
import { BarChart3, Gauge, Handshake, ListOrdered, MapPin, ShoppingCart, Trash2, Wrench } from 'lucide-react';

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Recusa } from './_components/campo';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Skeleton } from '@/Components/ui/skeleton';
import { Grid, Inline, Stack } from '@/Components/layout';
import { PrecisaDeAtencao, type DadosDaAutomacao } from './_components/Automacao';
import { CARTAO_NO_CELULAR, Empenhos, Equipes, PedidosPelaInternet, type DadosDaEquipe, type DadosDaInternet, type DadosDoEmpenho } from './_components/GraficaGrande';
import { chamar, type AgirNoPainel as Agir } from './_components/chamarDaGrafica';
import { parseDecimalPtBR } from '@/Lib/numberPtBR';

export interface PecaDaFila {
  item_id: number; os_id: number; numero: string; cliente: string | null; descricao: string; material: string | null; falta_m2: number;
  prazo: string | null; prazo_da_peca: boolean; urgente: boolean; parada: boolean; previsao: string | null; atrasa: boolean;
}
interface LinhaDeNumero { nome: string; m2: number; refugo_m2: number; m2_por_hora: number | null; refugo_pct: number | null; curtos?: number }
export interface Numeros {
  mes: string;
  pontualidade: { no_prazo: number; atrasadas: number; fora_da_conta: number; pct: number | null };
  maquinas: LinhaDeNumero[];
  motivos: { nome: string; refugo_m2: number }[];
  pessoas: LinhaDeNumero[] | null;
  lotes_misturados: { os_id: number; numero: string; lotes: string }[];
}
interface Compra { material_id: number; material: string; precisa_m2: number; tem_m2: number | null; minimo_m2: number; comprar_m2: number | null; os: string[] }
interface Parada { tipo: string; os_id: number; numero: string; hora: string | null; veiculo: string | null; quem: string | null; endereco: string | null; prateleira?: string | null; vencida?: boolean }
interface Combinado {
  autorizados: { id: number; contato_id: number; cliente: string; nome: string }[];
  padroes: { id: number; contato_id: number; cliente: string; nome: string; referencia: string; prova_aprovada_por: string | null; prova_aprovada_em: string | null; vale_ate: string | null }[];
  clientes: { id: number; nome: string }[];
}
interface LinhaDeLucro { nome?: string; valor: number; custo: number; lucro: number; pct: number | null }
export interface Lucro { total: LinhaDeLucro; os: number; com_real?: number; sem_custo: number; cliente: LinhaDeLucro[]; vendedor: LinhaDeLucro[]; tipo: LinhaDeLucro[] }
export interface PropsDoPainel {
  bizName?: string;
  ligado: Record<string, boolean>;
  dia: string;
  mes: string;
  m2PorDia: number | null;
  /** Nenhum feriado cadastrado no RH: a previsão da fila conta todos como dia de trabalho (UC-CVPNL-19). */
  semFeriado?: boolean;
  /** A empresa tem o RH no pacote e a pessoa pode cadastrar feriado: sem isso o link daria acesso negado. */
  abreFeriados?: boolean;
  podeMudar?: boolean;
  podeCadastrar?: boolean;
  fila?: PecaDaFila[];
  numeros?: Numeros | null;
  compra?: Compra[];
  rota?: { dia: string; paradas: Parada[]; sem_endereco: number } | null;
  combinado?: Combinado | null;
  lucro?: Lucro | null;
  unidades?: { id: number; nome: string }[];
  unidade?: number | null;
  equipes?: DadosDaEquipe | null;
  empenhos?: DadosDoEmpenho | null;
  internet?: DadosDaInternet | null;
  automacao?: DadosDaAutomacao | null;
  manutencao?: { maquinas: { id: number; nome: string }[]; paradas: { id: number; maquina: string; inicio: string; fim: string; motivo: string }[] } | null;
}

const num = (n: number, casas = 2) => n.toLocaleString('pt-BR', { maximumFractionDigits: casas });
const dia = (iso: string | null) => (iso ? `${iso.slice(8, 10)}/${iso.slice(5, 7)}/${iso.slice(0, 4)}` : 'sem prazo');
const pct = (n: number | null) => (n == null ? 'sem dado' : `${num(n, 1)}%`);

export default function Painel({ bizName = 'oimpresso', ligado, dia: hoje, mes, m2PorDia, semFeriado = false, abreFeriados = false, podeMudar = false, podeCadastrar = false, fila, numeros, compra, rota, combinado, manutencao, lucro, unidades = [], unidade = null, equipes, empenhos, internet, automacao }: PropsDoPainel) {
  const [erro, setErro] = useState<string | null>(null);
  const [ocupado, setOcupado] = useState(false);
  // `ocupado` só solta quando os dados novos chegaram: antes disso a lista ainda é a velha.
  const agir: Agir = (fn, recarregar) => {
    setOcupado(true);
    setErro(null);
    void fn()
      .then(() => (recarregar ? new Promise<void>((pronto) => { router.reload({ only: recarregar, onFinish: () => pronto() }); }) : undefined))
      .catch((e: unknown) => setErro(e instanceof Error ? e.message : 'Não deu certo agora.'))
      .finally(() => setOcupado(false));
  };
  const ir = (query: Record<string, string>) => router.get('/comunicacao-visual/painel', { dia: hoje, mes, ...(unidade ? { unidade: String(unidade) } : {}), ...query }, { preserveScroll: true });

  return (
    <>
      <Head title="Comunicação Visual: painel" />
      <div data-contract="cabecalho">
        <PageHeader leading={<Gauge className="h-5 w-5 text-primary" aria-hidden="true" />} title="Painel da gráfica" subtitle={`O que vem primeiro hoje em ${bizName}.`} below={<ModuleTabs modulo="Comunicação Visual" active="painel" />} />
      </div>
      <Stack gap={4} className="p-4 sm:p-6">
        <Recusa erro={erro} contrato="erro" />
        {ligado.automacao && (
          <Deferred data="automacao" fallback={<Skeleton className="h-24 w-full" />}>
            {automacao && <PrecisaDeAtencao d={automacao} m2PorDia={m2PorDia} podeCadastrar={podeCadastrar && !!ligado.painel_producao} ocupado={ocupado} agir={agir} />}
          </Deferred>
        )}
        {ligado.painel_producao && (
          <Bloco contrato="fila" icone={<ListOrdered className="h-4 w-4 text-primary" aria-hidden="true" />} titulo="Fila de impressão" acao={(
            <Inline wrap gap={3}>
              {unidades.length > 1 && (
                <Select value={unidade ? String(unidade) : 'todas'} onValueChange={(v) => ir({ unidade: v === 'todas' ? '' : v })}>
                  <SelectTrigger aria-label="Unidade que produz" className="h-8 w-44"><SelectValue /></SelectTrigger>
                  <SelectContent><SelectItem value="todas">Todas as unidades</SelectItem>{unidades.map((u) => <SelectItem key={u.id} value={String(u.id)}>{u.nome}</SelectItem>)}</SelectContent>
                </Select>
              )}
              {podeCadastrar && <Ritmo atual={m2PorDia} ocupado={ocupado} agir={agir} />}
            </Inline>
          )}>
            <Deferred data="fila" fallback={<Skeleton className="h-24 w-full" />}>
              {semFeriado && m2PorDia !== null && (
                <p className="mb-2 text-sm text-muted-foreground" data-contract="sem-feriado">
                  A previsão já pula os feriados nacionais.{abreFeriados && <> Os da sua cidade, <Link href="/hrm/holiday" className="font-medium text-primary underline underline-offset-2">cadastre no RH</Link>.</>}
                </p>
              )}
              <Fila pecas={fila ?? []} temRitmo={m2PorDia !== null} podeMudar={podeMudar} ocupado={ocupado} agir={agir} />
            </Deferred>
          </Bloco>
        )}
        {ligado.compra_das_os && (
          <Bloco contrato="compra" icone={<ShoppingCart className="h-4 w-4 text-primary" aria-hidden="true" />} titulo="O que comprar">
            <Deferred data="compra" fallback={<Skeleton className="h-16 w-full" />}><OQueComprar itens={compra ?? []} podeLigar={podeCadastrar} /></Deferred>
          </Bloco>
        )}
        {ligado.rota_do_dia && (
          <Bloco contrato="rota" icone={<MapPin className="h-4 w-4 text-primary" aria-hidden="true" />} titulo="Rota do dia"
            acao={<Input aria-label="Dia da rota" type="date" className="h-8 w-40!" value={hoje} onChange={(e) => { if (e.target.value) ir({ dia: e.target.value }); }} />}>
            <Deferred data="rota" fallback={<Skeleton className="h-16 w-full" />}><Rota rota={rota ?? null} /></Deferred>
          </Bloco>
        )}
        {ligado.painel_producao && (
          <Bloco contrato="numeros" icone={<BarChart3 className="h-4 w-4 text-primary" aria-hidden="true" />} titulo="Como foi o mês"
            acao={<Input aria-label="Mês" type="month" className="h-8 w-40!" value={mes} onChange={(e) => { if (e.target.value) ir({ mes: e.target.value }); }} />}>
            <Deferred data="numeros" fallback={<Skeleton className="h-24 w-full" />}><Stack gap={6}>{numeros ? <DoMes n={numeros} /> : <Vazio>Sem produção neste mês.</Vazio>}{lucro && <DoLucro l={lucro} />}</Stack></Deferred>
          </Bloco>
        )}
        {equipes && <Equipes d={equipes} ocupado={ocupado} agir={agir} />}
        {empenhos && <Empenhos d={empenhos} ocupado={ocupado} agir={agir} />}
        {internet && <PedidosPelaInternet d={internet} ocupado={ocupado} agir={agir} />}
        {manutencao && <Manutencao m={manutencao} podeCadastrar={podeCadastrar} ocupado={ocupado} agir={agir} />}
        {combinado && <CombinadoComClientes c={combinado} ocupado={ocupado} agir={agir} />}
      </Stack>
    </>
  );
}

Painel.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

function Bloco({ contrato, icone, titulo, acao, children }: { contrato: string; icone: ReactNode; titulo: string; acao?: ReactNode; children: ReactNode }) {
  return (
    <Card data-contract={contrato} className={CARTAO_NO_CELULAR}>
      <CardHeader className="px-4 sm:px-6">
        <CardTitle className="text-sm font-medium"><Inline wrap gap={2}>{icone} {titulo}{acao && <span className="ml-auto">{acao}</span>}</Inline></CardTitle>
      </CardHeader>
      <CardContent className="px-4 sm:px-6">{children}</CardContent>
    </Card>
  );
}

function Vazio({ children }: { children: ReactNode }) {
  return <p className="text-sm text-muted-foreground">{children}</p>;
}

function Ritmo({ atual, ocupado, agir }: { atual: number | null; ocupado: boolean; agir: Agir }) {
  const [m2, setM2] = useState(atual == null ? '' : String(atual));
  const valor = parseDecimalPtBR(m2);
  return (
    <Inline asChild gap={2}>
      <form onSubmit={(e) => { e.preventDefault(); agir(() => chamar('PUT', 'recursos/painel_producao/ajustes', { m2_por_dia: valor }), ['fila', 'm2PorDia']); }}>
        <Label htmlFor="ritmo" className="text-xs font-normal text-muted-foreground">m² por dia</Label>
        <Input id="ritmo" inputMode="decimal" className="h-8 w-20! text-right tabular-nums" value={m2} onChange={(e) => setM2(e.target.value)} />
        {valor > 0 && valor !== atual && <Button type="submit" size="sm" variant="outline" disabled={ocupado}>Salvar</Button>}
      </form>
    </Inline>
  );
}

function Fila({ pecas, temRitmo, podeMudar, ocupado, agir }: { pecas: PecaDaFila[]; temRitmo: boolean; podeMudar: boolean; ocupado: boolean; agir: Agir }) {
  const [furar, setFurar] = useState<{ os: PecaDaFila; atrasam: { numero: string; cliente: string | null; previsao: string }[] } | null>(null);
  const [mudando, setMudando] = useState<{ item: number; prazo: string } | null>(null);
  if (pecas.length === 0) return <Vazio>Nada esperando impressão.</Vazio>;
  const urgente = (os: number, sim: boolean) => agir(async () => { await chamar('PUT', `os/${os}/urgente`, { urgente: sim }); setFurar(null); }, ['fila']);
  return (
    <Stack gap={3}>
      {!temRitmo && <Vazio>Diga quantos m² a gráfica imprime por dia para ver a previsão de cada peça.</Vazio>}
      {furar && (
        <Alert data-contract="quem-atrasa">
          <AlertTitle>Passar a {furar.os.numero} na frente?</AlertTitle>
          <AlertDescription>
            <Stack gap={2}>
              {!temRitmo ? <span>Sem o ritmo da gráfica, não dá para dizer quem atrasa.</span>
                : furar.atrasam.length === 0 ? <span>Ninguém passa a atrasar.</span>
                  : <ul>{furar.atrasam.map((a) => <li key={a.numero}>{[a.numero, a.cliente].filter(Boolean).join(', ')}: fica para {dia(a.previsao)}</li>)}</ul>}
              <Inline gap={2}>
                <Button type="button" size="sm" disabled={ocupado} onClick={() => urgente(furar.os.os_id, true)}>Passar na frente</Button>
                <Button type="button" size="sm" variant="ghost" onClick={() => setFurar(null)}>Voltar</Button>
              </Inline>
            </Stack>
          </AlertDescription>
        </Alert>
      )}
      <ol className="divide-y divide-border">
        {pecas.map((p, i) => (
          <Inline asChild wrap gap={2} key={p.item_id}>
            <li className="py-2 text-sm">
              <span className="w-6 text-right tabular-nums text-muted-foreground">{i + 1}</span>
              <Stack gap={0} className="min-w-48 flex-1">
                <Inline wrap gap={2}>
                  <Link href={`/comunicacao-visual/ordens/${p.os_id}`} className="font-medium text-primary underline-offset-2 hover:underline">{p.numero}</Link>
                  <span>{p.descricao}</span>
                  {p.urgente && <Badge variant="warning">Urgente</Badge>}
                  {p.parada && <Badge variant="neutral">Esperando o cliente</Badge>}
                  {p.atrasa && <Badge variant="danger">Vai atrasar</Badge>}
                </Inline>
                <span className="text-muted-foreground">{[p.cliente, p.material].filter(Boolean).join(' · ')}</span>
              </Stack>
              <span className="tabular-nums">{num(p.falta_m2)} m²</span>
              <Stack gap={0} className="w-40 text-right tabular-nums">
                <span>{p.prazo ? `${p.prazo_da_peca ? 'Peça para' : 'Prazo'} ${dia(p.prazo)}` : 'Sem prazo'}</span>
                {p.previsao && <span className={p.atrasa ? 'text-destructive' : 'text-muted-foreground'}>Fica pronta {dia(p.previsao)}</span>}
              </Stack>
              {podeMudar && (
                <Inline gap={1}>
                  <Button type="button" size="sm" variant="ghost" disabled={ocupado}
                    onClick={() => (p.urgente ? urgente(p.os_id, false) : agir(async () => { const r = (await chamar('GET', `os/${p.os_id}/se-for-urgente`)) as { atrasam: { numero: string; cliente: string | null; previsao: string }[] }; setFurar({ os: p, atrasam: r.atrasam }); }))}>
                    {p.urgente ? 'Tirar urgência' : 'Urgente'}
                  </Button>
                  <Button type="button" size="sm" variant="ghost" onClick={() => setMudando({ item: p.item_id, prazo: p.prazo_da_peca ? (p.prazo ?? '') : '' })}>Prazo da peça</Button>
                </Inline>
              )}
              {mudando?.item === p.item_id && (
                <Inline asChild gap={2} className="basis-full justify-end">
                  <form onSubmit={(e) => { e.preventDefault(); agir(async () => { await chamar('PUT', `pecas/${p.item_id}/prazo`, { prazo: mudando.prazo || null }); setMudando(null); }, ['fila']); }}>
                    <Input aria-label="Prazo só desta peça" type="date" className="h-8 w-40!" value={mudando.prazo} onChange={(e) => setMudando({ ...mudando, prazo: e.target.value })} />
                    <Button type="submit" size="sm" variant="outline" disabled={ocupado}>{mudando.prazo ? 'Salvar' : 'Usar o prazo da OS'}</Button>
                    <Button type="button" size="sm" variant="ghost" onClick={() => setMudando(null)}>Voltar</Button>
                  </form>
                </Inline>
              )}
            </li>
          </Inline>
        ))}
      </ol>
    </Stack>
  );
}

function OQueComprar({ itens, podeLigar }: { itens: Compra[]; podeLigar: boolean }) {
  if (itens.length === 0) return <Vazio>Nenhuma OS aberta precisa de material.</Vazio>;
  return (
    <ul className="divide-y divide-border">
      {itens.map((c) => (
        <Inline asChild wrap gap={2} key={c.material_id}>
          <li className="py-2 text-sm">
            <Stack gap={0} className="min-w-48 flex-1">
              <span className="font-medium">{c.material}</span>
              <span className="text-muted-foreground">
                {c.os.join(', ')} · precisa de {num(c.precisa_m2)} m²{c.tem_m2 != null && `, tem ${num(c.tem_m2)}`}{c.minimo_m2 > 0 && `, mínimo ${num(c.minimo_m2)}`}
              </span>
            </Stack>
            {c.comprar_m2 == null ? (podeLigar ? <Button asChild size="sm" variant="outline"><Link href="/comunicacao-visual/materiais">Ligar ao estoque</Link></Button> : <Badge variant="neutral">Sem controle de estoque</Badge>) : c.comprar_m2 > 0 ? <Badge variant="warning">Comprar {num(c.comprar_m2)} m²</Badge> : <Badge variant="success">Tem</Badge>}
          </li>
        </Inline>
      ))}
    </ul>
  );
}

function Rota({ rota }: { rota: PropsDoPainel['rota'] }) {
  if (!rota || rota.paradas.length === 0) return <Vazio>Nenhuma entrega nem instalação neste dia.</Vazio>;
  return (
    <Stack gap={2}>
      {rota.sem_endereco > 0 && <Vazio>{rota.sem_endereco === 1 ? '1 parada está sem endereço.' : `${rota.sem_endereco} paradas estão sem endereço.`}</Vazio>}
      <ol className="divide-y divide-border">
        {rota.paradas.map((p, i) => (
          <Inline asChild wrap gap={3} key={`${p.tipo}-${p.os_id}-${i}`}>
            <li className="py-2 text-sm">
              <span className="w-12 tabular-nums text-muted-foreground">{p.hora ?? 'livre'}</span>
              <Badge variant={p.tipo === 'instalacao' ? 'info' : 'neutral'}>{p.tipo === 'instalacao' ? 'Instalar' : 'Entregar'}</Badge>
              <Stack gap={0} className="min-w-48 flex-1">
                <span><Link href={`/comunicacao-visual/ordens/${p.os_id}`} className="font-medium text-primary underline-offset-2 hover:underline">{p.numero}</Link>{p.quem && ` ${p.quem}`}</span>
                <span className="text-muted-foreground">{p.endereco ?? 'Sem endereço'}</span>
              </Stack>
              <span className="text-muted-foreground">{[p.veiculo, p.prateleira && `prateleira ${p.prateleira}`].filter(Boolean).join(' · ')}</span>
              {p.vencida && <Badge variant="danger">Prazo vencido</Badge>}
            </li>
          </Inline>
        ))}
      </ol>
    </Stack>
  );
}

/** Coluna de número: o espaço à esquerda impede que dois valores encostem na tela estreita, e o valor não quebra. */
const NUMERO = 'pl-4 text-right tabular-nums whitespace-nowrap';

function Tabela({ titulo, linhas }: { titulo: string; linhas: LinhaDeNumero[] }) {
  const curtos = linhas.reduce((s, l) => s + (l.curtos ?? 0), 0);
  return (
    <div className="overflow-x-auto">
      <table className="w-full text-sm">
        <thead className="text-xs text-muted-foreground">
          <tr><th className="py-1 text-left font-medium">{titulo}</th><th className={`${NUMERO} font-medium`}>m²</th><th className={`${NUMERO} font-medium`}>m² por hora</th><th className={`${NUMERO} font-medium`}>Perdido</th></tr>
        </thead>
        <tbody className="divide-y divide-border">
          {linhas.map((l) => (
            <tr key={l.nome}>
              <td className="py-1.5">{l.nome}</td>
              <td className={NUMERO}>{num(l.m2)}</td>
              <td className={NUMERO}>{l.m2_por_hora == null ? 'sem dado' : num(l.m2_por_hora)}</td>
              <td className={NUMERO}>{num(l.refugo_m2)} m² ({pct(l.refugo_pct)})</td>
            </tr>
          ))}
        </tbody>
      </table>
      {curtos > 0 && <p className="pt-1 text-xs text-muted-foreground">{curtos === 1 ? '1 apontamento de menos de 1 minuto ficou fora do m² por hora.' : `${curtos} apontamentos de menos de 1 minuto ficaram fora do m² por hora.`}</p>}
    </div>
  );
}

function DoMes({ n }: { n: Numeros }) {
  const p = n.pontualidade;
  return (
    <Stack gap={4}>
      <Inline wrap gap={6}>
        <Stack gap={0}>
          <span className="text-xs text-muted-foreground">Entregue no prazo</span>
          <span className="text-2xl font-semibold tabular-nums">{pct(p.pct)}</span>
          <span className="text-xs text-muted-foreground">
            {p.no_prazo} no prazo, {p.atrasadas} {p.atrasadas === 1 ? 'atrasada' : 'atrasadas'}{p.fora_da_conta > 0 && `, ${p.fora_da_conta} fora da conta por causa do cliente`}
          </span>
        </Stack>
        {n.motivos.length > 0 && (
          <Stack gap={1}>
            <span className="text-xs text-muted-foreground">Por que se perdeu material</span>
            <Inline wrap gap={2}>{n.motivos.map((m) => <Badge key={m.nome} variant="outline">{m.nome}: {num(m.refugo_m2)} m²</Badge>)}</Inline>
          </Stack>
        )}
      </Inline>
      {n.maquinas.length === 0 ? <Vazio>Nenhuma impressão apontada neste mês.</Vazio> : <Tabela titulo="Máquina" linhas={n.maquinas} />}
      {n.pessoas && n.pessoas.length > 0 && <Tabela titulo="Pessoa" linhas={n.pessoas} />}
      {n.lotes_misturados.length > 0 && (
        <Alert data-contract="lotes">
          <AlertTitle>Peça com mais de um lote de bobina</AlertTitle>
          <AlertDescription>
            <ul>{n.lotes_misturados.map((l, i) => <li key={i}><Link href={`/comunicacao-visual/ordens/${l.os_id}`} className="underline">{l.numero}</Link>: lotes {l.lotes}. Confira a cor antes de entregar.</li>)}</ul>
          </AlertDescription>
        </Alert>
      )}
    </Stack>
  );
}

const POR = [['cliente', 'Cliente'], ['vendedor', 'Vendedor'], ['tipo', 'Tipo de trabalho']] as const;
const brl = (n: number) => n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

function DoLucro({ l }: { l: Lucro }) {
  const [por, setPor] = useState<'cliente' | 'vendedor' | 'tipo'>('cliente');
  return (
    <Stack gap={3} data-contract="lucro">
      <Inline wrap gap={3}>
        <Stack gap={0}>
          <span className="text-xs text-muted-foreground">Lucro do que foi entregue</span>
          <span className="text-2xl font-semibold tabular-nums">{brl(l.total.lucro)}</span>
          <span className="text-xs text-muted-foreground">{l.total.pct !== null && `Lucro de ${pct(l.total.pct)}: `}{brl(l.total.valor)} vendidos, {brl(l.total.custo)} de custo</span>
          {l.com_real !== undefined && l.os > 0 && <span className="text-xs text-muted-foreground">{l.com_real === l.os ? 'Custo do que foi gasto de verdade' : `Custo do que foi gasto em ${l.com_real} de ${l.os} OS; nas outras, o previsto`}</span>}
        </Stack>
        <Inline gap={1} className="ml-auto">
          {POR.map(([k, nome]) => <Button key={k} type="button" size="sm" variant={por === k ? 'default' : 'outline'} aria-pressed={por === k} onClick={() => setPor(k)}>{nome}</Button>)}
        </Inline>
      </Inline>
      {l.sem_custo > 0 && <Vazio>{l.sem_custo === 1 ? '1 OS ficou fora porque' : `${l.sem_custo} OS ficaram fora porque`} tem peça sem custo cadastrado.</Vazio>}
      {l[por].length > 0 && (
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead className="text-xs text-muted-foreground">
              <tr><th className="py-1 text-left font-medium">{POR.find(([k]) => k === por)![1]}</th><th className={`${NUMERO} font-medium`}>Vendido</th><th className={`${NUMERO} font-medium`}>Custo</th><th className={`${NUMERO} font-medium`}>Lucro</th></tr>
            </thead>
            <tbody className="divide-y divide-border">
              {l[por].map((x) => (
                <tr key={x.nome}><td className="py-1.5">{x.nome}</td><td className={NUMERO}>{brl(x.valor)}</td><td className={NUMERO}>{brl(x.custo)}</td><td className={NUMERO}>{brl(x.lucro)} ({pct(x.pct)})</td></tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </Stack>
  );
}

function Manutencao({ m, podeCadastrar, ocupado, agir }: { m: NonNullable<PropsDoPainel['manutencao']>; podeCadastrar: boolean; ocupado: boolean; agir: Agir }) {
  const vazio = { posto: '', inicio: '', fim: '', motivo: '' };
  const [f, setF] = useState(vazio);
  const quando = (t: string) => `${dia(t)} ${t.slice(11, 16)}`;
  return (
    <Bloco contrato="manutencao" icone={<Wrench className="h-4 w-4 text-primary" aria-hidden="true" />} titulo="Manutenção das máquinas">
      <Stack gap={3}>
        {m.paradas.length === 0 ? <Vazio>Nenhuma parada marcada.</Vazio> : (
          <ul className="divide-y divide-border">
            {m.paradas.map((p) => (
              <Inline asChild wrap gap={2} key={p.id}>
                <li className="py-2 text-sm">
                  <span className="font-medium">{p.maquina}</span>
                  <span className="flex-1 text-muted-foreground">{p.motivo}</span>
                  <span className="tabular-nums">{quando(p.inicio)} até {quando(p.fim)}</span>
                  {podeCadastrar && <Button type="button" size="icon" variant="ghost" aria-label={`Desmarcar a parada da ${p.maquina}`} disabled={ocupado} onClick={() => agir(() => chamar('DELETE', `paradas/${p.id}`), ['manutencao'])}><Trash2 className="h-4 w-4" /></Button>}
                </li>
              </Inline>
            ))}
          </ul>
        )}
        {podeCadastrar && (m.maquinas.length === 0 ? <Vazio>Cadastre as máquinas na Produção para marcar a manutenção.</Vazio> : (
          <form onSubmit={(e) => { e.preventDefault(); agir(async () => { await chamar('POST', 'paradas', { posto_id: Number(f.posto), inicio: f.inicio, fim: f.fim, motivo: f.motivo }); setF(vazio); }, ['manutencao']); }}>
            <Grid fit="sm" gap={3} className="items-end">
              <Stack gap={1}>
                <Label htmlFor="mt-maq">Máquina</Label>
                <Select value={f.posto} onValueChange={(posto) => setF({ ...f, posto })}>
                  <SelectTrigger id="mt-maq"><SelectValue placeholder="Escolha" /></SelectTrigger>
                  <SelectContent>{m.maquinas.map((x) => <SelectItem key={x.id} value={String(x.id)}>{x.nome}</SelectItem>)}</SelectContent>
                </Select>
              </Stack>
              <Stack gap={1}><Label htmlFor="mt-ini">Para em</Label><Input id="mt-ini" type="datetime-local" value={f.inicio} onChange={(e) => setF({ ...f, inicio: e.target.value })} required /></Stack>
              <Stack gap={1}><Label htmlFor="mt-fim">Volta em</Label><Input id="mt-fim" type="datetime-local" value={f.fim} onChange={(e) => setF({ ...f, fim: e.target.value })} required /></Stack>
              <Stack gap={1}><Label htmlFor="mt-mot">Motivo</Label><Input id="mt-mot" maxLength={150} value={f.motivo} onChange={(e) => setF({ ...f, motivo: e.target.value })} required /></Stack>
              <Button type="submit" variant="outline" disabled={ocupado || f.posto === ''}>Marcar parada</Button>
            </Grid>
          </form>
        ))}
      </Stack>
    </Bloco>
  );
}

function CombinadoComClientes({ c, ocupado, agir }: { c: Combinado; ocupado: boolean; agir: Agir }) {
  const [qual, setQual] = useState<'autorizados' | 'padroes' | null>(null);
  const vazio = { contato: '', nome: '', referencia: '', por: '', em: '', ate: '' };
  const [f, setF] = useState(vazio);
  const tirar = (de: 'autorizados' | 'padroes', x: { id: number; contato_id: number; nome: string; referencia?: string }) =>
    agir(() => chamar('PUT', `combinado/${de}/${x.id}`, { contato_id: x.contato_id, nome: x.nome, ativo: false, ...(x.referencia ? { referencia: x.referencia } : {}) }), ['combinado']);
  function salvar(e: FormEvent) {
    e.preventDefault();
    agir(async () => {
      await chamar('POST', `combinado/${qual}`, { contato_id: Number(f.contato), nome: f.nome, ...(qual === 'padroes' ? { referencia: f.referencia, prova_aprovada_por: f.por || null, prova_aprovada_em: f.em || null, vale_ate: f.ate || null } : {}) });
      setF(vazio);
      setQual(null);
    }, ['combinado']);
  }
  return (
    <Bloco contrato="combinado" icone={<Handshake className="h-4 w-4 text-primary" aria-hidden="true" />} titulo="Combinado com cada cliente"
      acao={(
        <Inline gap={2}>
          <Button type="button" size="sm" variant="outline" onClick={() => setQual('autorizados')}>Quem aprova</Button>
          <Button type="button" size="sm" variant="outline" onClick={() => setQual('padroes')}>Padrão de cor</Button>
        </Inline>
      )}>
      <Stack gap={3}>
        {qual && (
          <form onSubmit={salvar} className="rounded-lg border bg-muted/30 p-4">
            <Grid fit="xs" gap={3} className="items-end">
              <Stack gap={1}>
                <Label htmlFor="cb-cli">Cliente</Label>
                <Select value={f.contato} onValueChange={(contato) => setF({ ...f, contato })}>
                  <SelectTrigger id="cb-cli"><SelectValue placeholder="Escolha" /></SelectTrigger>
                  <SelectContent>{c.clientes.map((x) => <SelectItem key={x.id} value={String(x.id)}>{x.nome}</SelectItem>)}</SelectContent>
                </Select>
              </Stack>
              <Stack gap={1}><Label htmlFor="cb-nome">{qual === 'autorizados' ? 'Nome de quem aprova' : 'Marca ou cor'}</Label><Input id="cb-nome" maxLength={120} value={f.nome} onChange={(e) => setF({ ...f, nome: e.target.value })} required /></Stack>
              {qual === 'padroes' && (
                <>
                  <Stack gap={1}><Label htmlFor="cb-ref">Referência</Label><Input id="cb-ref" maxLength={120} placeholder="Pantone, CMYK ou amostra" value={f.referencia} onChange={(e) => setF({ ...f, referencia: e.target.value })} required /></Stack>
                  <Stack gap={1}><Label htmlFor="cb-por">Quem aprovou a prova</Label><Input id="cb-por" maxLength={120} value={f.por} onChange={(e) => setF({ ...f, por: e.target.value })} /></Stack>
                  <Stack gap={1}><Label htmlFor="cb-em">Aprovada em</Label><Input id="cb-em" type="date" value={f.em} onChange={(e) => setF({ ...f, em: e.target.value })} /></Stack>
                  <Stack gap={1}><Label htmlFor="cb-ate">Prova vale até</Label><Input id="cb-ate" type="date" value={f.ate} onChange={(e) => setF({ ...f, ate: e.target.value })} /></Stack>
                </>
              )}
              <Inline gap={2}>
                <Button type="submit" disabled={ocupado || f.contato === ''}>Salvar</Button>
                <Button type="button" variant="ghost" onClick={() => setQual(null)}>Voltar</Button>
              </Inline>
            </Grid>
          </form>
        )}
        {c.autorizados.length === 0 && c.padroes.length === 0 && !qual && <Vazio>Nada combinado ainda. Sem pessoa cadastrada, qualquer um com o link aprova.</Vazio>}
        <ul className="divide-y divide-border">
          {c.autorizados.map((a) => (
            <Inline asChild wrap gap={2} key={`a${a.id}`}>
              <li className="py-2 text-sm">
                <span className="font-medium">{a.cliente}</span><Badge variant="outline">Aprova</Badge><span className="flex-1">{a.nome}</span>
                <Button type="button" size="icon" variant="ghost" aria-label={`Tirar ${a.nome}`} disabled={ocupado} onClick={() => tirar('autorizados', a)}><Trash2 className="h-4 w-4" /></Button>
              </li>
            </Inline>
          ))}
          {c.padroes.map((x) => (
            <Inline asChild wrap gap={2} key={`p${x.id}`}>
              <li className="py-2 text-sm">
                <span className="font-medium">{x.cliente}</span><Badge variant="outline">Cor</Badge>
                <span className="flex-1">{x.nome}: {x.referencia}</span>
                <span className="text-muted-foreground">{x.prova_aprovada_em ? `Prova de ${dia(x.prova_aprovada_em)}, por ${x.prova_aprovada_por}${x.vale_ate ? `, vale até ${dia(x.vale_ate)}` : ''}` : 'Sem prova aprovada'}</span>
                <Button type="button" size="icon" variant="ghost" aria-label={`Tirar ${x.nome}`} disabled={ocupado} onClick={() => tirar('padroes', x)}><Trash2 className="h-4 w-4" /></Button>
              </li>
            </Inline>
          ))}
        </ul>
      </Stack>
    </Bloco>
  );
}
