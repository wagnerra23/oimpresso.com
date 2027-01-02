// Receber na frente de caixa: ocupa o lugar dos produtos, com a venda à vista. Uma forma por vez; total, CPF e conclusão no mesmo lugar.
import { Delete, QrCode, X } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { DocumentInput } from '@/Components/ui/document-input';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { cn } from '@/Lib/utils';
import { parseDecimalPtBR } from '@/Lib/numberPtBR';
import { dividirComSobraNaUltima, montarParcelas, type ParcelaDoCrediario } from '../../../_components/crediario';
import { campo, deCentavos, fecharDivisao, notasPara, type Cliente, type Forma, type Pagamento } from './carrinho';
import { CampoDaJanela, LinhaDeValor, Opcao } from './Janela';

export interface Recebimento { pagamentos: Pagamento[]; troco: number; texto: string; parcelas?: ParcelaDoCrediario[]; venceEmDias?: number }
interface Props {
  forma: Forma; /** Centavos que faltam, já sem o crédito. */ total: number; cliente: Cliente; /** Reais. */ divida: number; formas: Record<string, string>; pixMetodo: string | null;
  crediario: { maxParcelas: number } | null; pixConfirmado: boolean; cpf: string; erroCpf?: string; salvando: boolean;
  onCpf: (v: string) => void; onFechar: () => void; onConcluir: (r: Recebimento) => void;
}

const lerCentavos = (t: string) => { const n = parseDecimalPtBR(t); return Number.isFinite(n) && n > 0 ? Math.round(n * 100) : 0; };
const TITULO: Record<Forma, string> = { dinheiro: 'Receber em dinheiro', cartao: 'Receber no cartão', pix: 'Receber por Pix', prazo: 'Venda a prazo', dividir: 'Dividir o pagamento' };

export default function Receber(p: Props) {
  const titulo = useRef<HTMLHeadingElement>(null);
  // Quem tem campo de valor leva o foco para ele; as outras formas, para o título.
  useEffect(() => { if (p.forma !== 'dinheiro') titulo.current?.focus(); }, [p.forma]);
  return (
    <Stack gap={0} asChild><section aria-label={TITULO[p.forma]} className="min-h-0 min-w-0 flex-1">
      <Inline justify="between" className="py-3 pr-3 pl-6">
        <h2 ref={titulo} tabIndex={-1} className="text-xl font-semibold outline-none">{TITULO[p.forma]}</h2>
        <Button type="button" variant="ghost" size="icon" className="size-11" aria-label="Voltar aos produtos" onClick={p.onFechar} disabled={p.salvando}><X /></Button>
      </Inline>
      {p.forma === 'dinheiro' && <Dinheiro {...p} />}
      {p.forma === 'cartao' && <Cartao {...p} />}
      {p.forma === 'pix' && <Pix {...p} />}
      {p.forma === 'prazo' && <Prazo {...p} />}
      {p.forma === 'dividir' && <Dividir {...p} />}
    </section></Stack>
  );
}

/** Conteúdo à esquerda, situação à direita, CPF e o botão embaixo. */
function Corpo({ p, children, lado, botao, desligado = false, onConcluir }: {
  p: Props; children: ReactNode; lado?: { rotulo: string; centavos: number; tom: 'neutro' | 'bom' | 'ruim' }; botao: string; desligado?: boolean; onConcluir: () => void;
}) {
  return (
    <Stack gap={0} asChild><form autoComplete="off" className="min-h-0 flex-1" onSubmit={(e) => { e.preventDefault(); if (!desligado && !p.salvando) onConcluir(); }}>
      <Inline gap={0} align="stretch" className="min-h-0 flex-1 flex-col-reverse justify-end overflow-y-auto sm:flex-row sm:justify-start">
        <Stack gap={4} align="stretch" className="min-w-0 flex-1 px-4 pt-2 pb-6 sm:px-6">{children}</Stack>
        {lado && (
          <div className="shrink-0 px-4 pt-2 pb-2 sm:w-[clamp(13rem,20vw,19rem)] sm:pt-8 sm:pr-6 sm:pl-0">
            <Inline gap={1} align="baseline" justify="between"
              role="status"
              className={cn('rounded-lg px-4 py-3 sm:min-h-34 sm:flex-col sm:items-start sm:justify-center', lado.tom === 'bom' ? 'bg-success-soft text-success-fg' : lado.tom === 'ruim' ? 'bg-destructive-soft text-destructive-fg' : 'bg-muted')}
            >
              <span className="font-medium">{lado.rotulo}</span>
              <strong className="text-2xl leading-tight font-bold tracking-tight whitespace-nowrap tabular-nums sm:text-3xl xl:text-4xl">{deCentavos(Math.abs(lado.centavos))}</strong>
            </Inline>
          </div>
        )}
      </Inline>
      <Grid gap={3} className="items-end border-t border-border bg-card px-4 pt-3 pb-3.5 sm:grid-cols-[minmax(10.5rem,16rem)_minmax(0,1fr)] sm:gap-4 sm:px-6">
        <Stack gap={2} align="stretch">
          <Label variant="shadcn" htmlFor="frente-cpf">CPF ou CNPJ na nota (opcional)</Label>
          <DocumentInput variant="shadcn" id="frente-cpf" value={p.cpf} onValueChange={(v) => p.onCpf(v.masked)} className="h-11 text-base md:text-base" aria-describedby={p.erroCpf ? 'frente-cpf-erro' : undefined} />
          {p.erroCpf && <p id="frente-cpf-erro" role="alert" className="text-sm text-destructive">{p.erroCpf}</p>}
        </Stack>
        <Button type="submit" className="h-14 text-lg sm:h-16" disabled={desligado || p.salvando}>{p.salvando ? 'Salvando…' : botao}</Button>
      </Grid>
    </form></Stack>
  );
}

const TECLAS = ['1', '2', '3', '4', '5', '6', '7', '8', '9', ',', '0'];

function Dinheiro(p: Props) {
  const [texto, setTexto] = useState(campo(p.total));
  // O primeiro toque no teclado troca o valor sugerido; os seguintes acrescentam.
  const novo = useRef(true);
  const falta = lerCentavos(texto) - p.total;
  const por = (v: number) => { setTexto(campo(v)); novo.current = true; };
  const tecla = (k: string) => {
    const v = novo.current ? '' : texto;
    novo.current = false;
    setTexto(k === 'apaga' ? v.slice(0, -1) : (k === ',' && v.includes(',')) || /,\d\d$/.test(v) ? v : v + k);
  };
  return (
    <Corpo
      p={p} botao="Concluir venda" desligado={falta < 0}
      lado={{ rotulo: falta < 0 ? 'Falta' : 'Troco', centavos: falta, tom: falta < 0 ? 'ruim' : falta > 0 ? 'bom' : 'neutro' }}
      onConcluir={() => p.onConcluir({ pagamentos: [{ metodo: 'cash', centavos: p.total }], troco: falta, texto: 'Dinheiro' })}
    >
      <CampoDaJanela rotulo="Cliente entregou" grande autoFocus inputMode="decimal" className="h-19 text-4xl md:text-4xl" value={texto} onChange={(e) => { novo.current = false; setTexto(e.target.value); }} />
      <Grid cols={2} gap={2} className="xl:grid-cols-4">
        <Opcao onClick={() => por(p.total)}>Valor exato</Opcao>
        {notasPara(p.total).map((v) => <Opcao key={v} onClick={() => por(v)}>{deCentavos(v)}</Opcao>)}
      </Grid>
      <Grid cols={3} gap={2} role="group" aria-label="Teclado" className="max-sm:hidden">
        {TECLAS.map((k) => <Button key={k} type="button" variant="outline" className="h-13 text-xl font-medium [@media(min-height:760px)]:h-14" onClick={() => tecla(k)}>{k}</Button>)}
        <Button type="button" variant="outline" className="h-13 [@media(min-height:760px)]:h-14" aria-label="Apagar" onClick={() => tecla('apaga')}><Delete className="size-5" /></Button>
      </Grid>
    </Corpo>
  );
}

function Cartao(p: Props) {
  const [tipo, setTipo] = useState<'debit' | 'credit'>('credit');
  const [vezes, setVezes] = useState(1);
  const texto = tipo === 'debit' ? 'Cartão de débito' : vezes > 1 ? `Cartão de crédito em ${vezes}x` : 'Cartão de crédito';
  return (
    <Corpo p={p} botao="Cartão aprovado" onConcluir={() => p.onConcluir({ pagamentos: [{ metodo: 'card', centavos: p.total, cartao: tipo, nota: tipo === 'credit' && vezes > 1 ? `Crédito em ${vezes}x` : '' }], troco: 0, texto })}>
      <Grid cols={2} gap={2} role="group" aria-label="Tipo do cartão">
        <Opcao marcada={tipo === 'debit'} onClick={() => setTipo('debit')}>Débito</Opcao>
        <Opcao marcada={tipo === 'credit'} onClick={() => setTipo('credit')}>Crédito</Opcao>
      </Grid>
      {tipo === 'credit' && (
        <Stack gap={2} align="stretch" role="group" aria-label="Parcelas do cartão">
          <p className="font-medium">Parcelas</p>
          <Grid cols={3} gap={2}>
            {[1, 2, 3, 4, 5, 6, 8, 10, 12].map((n) => (
              <Opcao key={n} marcada={vezes === n} onClick={() => setVezes(n)}>{n === 1 ? 'À vista' : `${n}x`}<small className="text-xs font-normal text-muted-foreground">{deCentavos(dividirComSobraNaUltima(p.total, n)[0] ?? 0)}</small></Opcao>
            ))}
          </Grid>
        </Stack>
      )}
      <p className="text-sm text-muted-foreground">Passe na maquininha e confirme abaixo quando ela aprovar.</p>
    </Corpo>
  );
}

function Pix(p: Props) {
  return (
    <Corpo p={p} botao={p.pixConfirmado ? 'Mostrar o código Pix' : 'Pix recebido'} onConcluir={() => p.onConcluir({ pagamentos: [{ metodo: p.pixMetodo ?? 'custom_pay_1', centavos: p.total }], troco: 0, texto: 'Pix' })}>
      <Stack gap={3} align="center" className="py-8 text-center">
        <QrCode aria-hidden="true" className="size-24 text-muted-foreground" strokeWidth={1} />
        <strong className="text-3xl font-bold tabular-nums">{deCentavos(p.total)}</strong>
        <p className="max-w-sm text-muted-foreground">
          {p.pixConfirmado ? 'A tela mostra o código e a venda fecha sozinha quando o banco confirmar.' : 'Receba na maquininha ou no aplicativo do banco. Confirme abaixo só depois que o dinheiro cair.'}
        </p>
      </Stack>
    </Corpo>
  );
}

const hojeIso = () => new Date().toLocaleDateString('sv-SE');
const diaBr = (iso: string) => iso.split('-').reverse().join('/');

function Prazo(p: Props) {
  const max = p.crediario ? Math.min(12, p.crediario.maxParcelas) : 0;
  const [vezes, setVezes] = useState(Math.min(3, Math.max(1, max)));
  const [dias, setDias] = useState(30);
  const parcelas = p.crediario ? montarParcelas(p.total, { quantidade: vezes, primeiro: '' }, hojeIso(), p.crediario.maxParcelas) : [];
  return (
    <Corpo
      p={p} botao="Concluir venda"
      onConcluir={() => p.onConcluir({ pagamentos: [], troco: 0, texto: p.crediario ? `A prazo em ${parcelas.length}x` : `A prazo, ${dias} dias`, ...(p.crediario ? { parcelas } : { venceEmDias: dias }) })}
    >
      <Stack gap={1} align="stretch" className="rounded-lg bg-muted px-4 py-3">
        <LinhaDeValor rotulo="Cliente" valor={p.cliente.nome} />
        {p.divida > 0 && <LinhaDeValor rotulo="Já deve" valor={deCentavos(Math.round(p.divida * 100))} />}
        {p.divida > 0 && <LinhaDeValor rotulo="Com esta venda fica devendo" valor={deCentavos(Math.round(p.divida * 100) + p.total)} />}
      </Stack>
      <Stack gap={2} align="stretch" role="group" aria-label={p.crediario ? 'Parcelas' : 'Vencimento'}>
        <p className="font-medium">{p.crediario ? 'Parcelas' : 'Vence em'}</p>
        <Grid cols={4} gap={2} className={p.crediario ? 'xl:grid-cols-6' : undefined}>
          {p.crediario
            ? Array.from({ length: max }, (_, i) => i + 1).map((n) => <Opcao key={n} marcada={vezes === n} onClick={() => setVezes(n)}>{n}x</Opcao>)
            : [15, 30, 45, 60].map((n) => <Opcao key={n} marcada={dias === n} onClick={() => setDias(n)}>{n} dias</Opcao>)}
        </Grid>
      </Stack>
      {parcelas.length > 0 && (
        <ol className="divide-y divide-border">
          {parcelas.map((x, i) => <Inline key={x.vencimento} gap={3} align="stretch" justify="between" asChild><li className="py-2.5"><span>{i + 1}ª em {diaBr(x.vencimento)}</span><strong className="font-semibold tabular-nums">{deCentavos(Math.round(Number(x.valor) * 100))}</strong></li></Inline>)}
        </ol>
      )}
    </Corpo>
  );
}

function Dividir(p: Props) {
  const opcoes = Object.entries(p.formas).filter(([k]) => k !== 'advance');
  const metade = Math.floor(p.total / 2);
  const proximo = useRef(2);
  const [linhas, setLinhas] = useState(() => [
    { id: 0, metodo: opcoes[0]?.[0] ?? 'cash', texto: campo(metade) },
    { id: 1, metodo: opcoes[1]?.[0] ?? opcoes[0]?.[0] ?? 'card', texto: campo(p.total - metade) },
  ]);
  const formas: Pagamento[] = linhas.map((l) => ({ metodo: l.metodo, centavos: lerCentavos(l.texto) }));
  const soma = formas.reduce((s, f) => s + f.centavos, 0);
  const fechou = fecharDivisao(formas, p.total);
  const diferenca = soma - p.total;
  const muda = (id: number, parte: Partial<{ metodo: string; texto: string }>) => setLinhas((a) => a.map((l) => (l.id === id ? { ...l, ...parte } : l)));
  return (
    <Corpo
      p={p} botao="Concluir venda" desligado={!fechou}
      lado={{ rotulo: diferenca < 0 ? 'Falta' : diferenca === 0 ? 'Valor certo' : fechou ? 'Troco' : 'Passou do total', centavos: diferenca, tom: fechou ? 'bom' : 'ruim' }}
      onConcluir={() => { if (fechou) p.onConcluir({ ...fechou, texto: [...new Set(fechou.pagamentos.map((x) => p.formas[x.metodo] ?? x.metodo))].join(' + ') }); }}
    >
      {linhas.map((l, i) => (
        <Grid key={l.id} gap={2} className="grid-cols-[minmax(0,1fr)_8rem_2.75rem]">
          <Select value={l.metodo} onValueChange={(v) => muda(l.id, { metodo: v })}>
            <SelectTrigger variant="shadcn" aria-label={`Forma ${i + 1}`} className="h-11 w-full text-base data-[size=default]:h-11"><SelectValue /></SelectTrigger>
            <SelectContent>{opcoes.map(([k, nome]) => <SelectItem key={k} value={k}>{nome}</SelectItem>)}</SelectContent>
          </Select>
          <Input variant="shadcn" aria-label={`Valor ${i + 1}`} inputMode="decimal" className="h-11 text-right text-base tabular-nums md:text-base" value={l.texto} onFocus={(e) => e.currentTarget.select()} onChange={(e) => muda(l.id, { texto: e.target.value })} />
          <Button type="button" variant="ghost" size="icon" className="size-11" aria-label={`Tirar forma ${i + 1}`} disabled={linhas.length < 2} onClick={() => setLinhas((a) => a.filter((x) => x.id !== l.id))}><X /></Button>
        </Grid>
      ))}
      <Opcao onClick={() => setLinhas((a) => [...a, { id: proximo.current++, metodo: opcoes.find(([k]) => !a.some((x) => x.metodo === k))?.[0] ?? 'cash', texto: campo(Math.max(0, -diferenca)) }])}>Adicionar forma</Opcao>
    </Corpo>
  );
}
