// US-FIN-089 — boleto pago que não baixou nenhum título.
// O dinheiro entrou no banco e nada foi baixado: o financeiro decide o destino de cada um.
// Fonte de design: prototipo-ui/cowork/Wagner/pg-cobranca-page.jsx (PagamentosSemDestino).
//
// Forma (DS): faixa warning-soft/warning-fg (tokens que já existem, sem variante nova de Alert),
// motivo como Badge neutro, ações à direita da linha. Cada ação abre um painel EMBAIXO da
// linha — sem diálogo, que mostraria o valor longe da linha que o usuário escolheu.
//
// Duas saídas: baixar em outro título (UC-COB-09) e devolver ao cliente (UC-COB-10).
// Usar como crédito do cliente espera decisão [W]; não vira botão morto.
// Não renderiza nada quando não há pendência.

import { Fragment, useEffect, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { brl, fmtDate } from '../_lib/cobranca-shared';

export interface PagamentoSemDestinoItem {
  id: number;
  cobranca_id: number | null;
  titulo_id: number | null;
  titulo_numero: string | null;
  titulo_href: string | null;
  cliente: string | null;
  motivo: 'titulo_quitado' | 'titulo_cancelado' | 'titulo_nao_encontrado' | 'sem_conta' | 'cobranca_cancelada' | string;
  valor_pago: number;
  /** Quanto ainda falta destinar (baixar em outro título pode deixar sobra). */
  valor_restante: number;
  /** Sem conta resolvida na hora do aviso: a ação pede a conta. */
  precisa_conta: boolean;
  paga_em: string;
}

export interface PagamentosSemDestinoProps {
  qtd: number;
  total: number;
  itens: PagamentoSemDestinoItem[];
}

interface Conta { id: number; name: string }

interface TituloAberto {
  id: number;
  numero: string;
  cliente: string | null;
  vencimento: string;
  valor_aberto: number;
  mesmo_cliente: boolean;
}

const MOTIVO: Record<string, string> = {
  titulo_quitado: 'Título já quitado',
  titulo_cancelado: 'Título cancelado',
  pago_a_menos: 'Pago a menos que a mensalidade',
  titulo_nao_encontrado: 'Título não encontrado',
  sem_conta: 'Sem conta bancária',
  cobranca_cancelada: 'Cobrança estava cancelada',
  venda_cancelada: 'Venda cancelada',
  pago_a_mais: 'Pago a mais que o que faltava',
  devolvido_pelo_banco: 'O banco devolveu ao cliente',
};

/** US-FIN-103: aqui o dinheiro já voltou para o cliente; as saídas são outras. */
const DEVOLVIDO = 'devolvido_pelo_banco';

type Acao = { id: number; tipo: 'baixar' | 'devolver' | 'devolvido' } | null;

export default function PagamentosSemDestino({ dados, contas = [] }: { dados?: PagamentosSemDestinoProps | null; contas?: Conta[] }) {
  // Recolhido por padrão (decisão [W] 2026-12-09): uma linha com quantidade e total; a lista abre ao clicar.
  const [aberto, setAberto] = useState(false);
  const [acao, setAcao] = useState<Acao>(null);
  if (!dados || dados.qtd === 0) return null;
  const temDevolvido = dados.itens.some(i => i.motivo === DEVOLVIDO);

  return (
    <section data-contract="cob-sem-destino" className="overflow-hidden rounded-lg border border-warning/30 bg-card">
      <Inline gap={3} align="start" className="bg-warning-soft px-4 py-3">
        <AlertTriangle className="mt-0.5 size-4 shrink-0 text-warning-fg" aria-hidden="true" />
        <div className="min-w-0 flex-1">
          <Inline wrap gap={2} align="baseline">
            <h3 className="text-[13.5px] font-semibold text-warning-fg">
              {temDevolvido
                ? (dados.qtd === 1 ? '1 pagamento devolvido pelo banco espera decisão' : `${dados.qtd} pagamentos esperam decisão`)
                : dados.qtd === 1 ? '1 boleto pago que não baixou nenhum título' : `${dados.qtd} boletos pagos que não baixaram nenhum título`}
            </h3>
            <span className="text-[15px] font-semibold tabular-nums text-warning-fg">{brl(dados.total)}</span>
          </Inline>
          {aberto && (
            <p className="mt-0.5 text-[12.5px] text-foreground/80">
              O dinheiro já entrou no banco. Escolha o destino de cada pagamento: baixar em outro título ou devolver ao cliente.
              {temDevolvido && ' No que o banco devolveu ao cliente, diga se ele será cobrado de novo.'}
            </p>
          )}
        </div>
        <Button variant="ghost" size="sm" className="text-[12.5px]" onClick={() => setAberto(v => !v)} aria-expanded={aberto} aria-controls="cob-sem-destino-lista">
          {aberto ? 'Esconder' : 'Ver pagamentos'}
        </Button>
      </Inline>

      {aberto && (
        <div id="cob-sem-destino-lista" className="overflow-x-auto">
          <table className="w-full text-[12.5px] max-md:block">
            <thead className="max-md:hidden">
              <tr className="border-b text-left text-[11px] uppercase tracking-wide text-muted-foreground">
                <th className="px-4 py-2 font-medium">Pago em</th>
                <th className="px-2 py-2 font-medium">Cliente</th>
                <th className="px-2 py-2 font-medium">Título de origem</th>
                <th className="px-2 py-2 font-medium">Motivo</th>
                <th className="px-2 py-2 text-right font-medium">Valor</th>
                <th className="px-4 py-2 text-right font-medium">Destino</th>
              </tr>
            </thead>
            <tbody className="max-md:block">
              {dados.itens.map(i => (
                <Fragment key={i.id}>
                  <tr className="border-b last:border-b-0 max-md:grid max-md:grid-cols-[minmax(0,1fr)_auto] max-md:gap-x-3 max-md:gap-y-1 max-md:px-4 max-md:py-3">
                    <td className="px-4 py-2 tabular-nums max-md:order-3 max-md:p-0 max-md:text-muted-foreground">{fmtDate(i.paga_em)}</td>
                    <td className="px-2 py-2 max-md:order-1 max-md:p-0 max-md:font-medium">{i.cliente ?? '—'}</td>
                    <td className="px-2 py-2 max-md:order-4 max-md:justify-self-end max-md:p-0">
                      {i.titulo_href && i.titulo_numero
                        ? <Link href={i.titulo_href} className="inline-block py-1 underline underline-offset-2">{i.titulo_numero}</Link>
                        : <span className="text-muted-foreground">{i.titulo_numero ?? '—'}</span>}
                    </td>
                    <td className="px-2 py-2 max-md:order-5 max-md:col-span-2 max-md:p-0"><Badge variant="outline">{MOTIVO[i.motivo] ?? i.motivo}</Badge></td>
                    <td className="whitespace-nowrap px-2 py-2 text-right font-medium tabular-nums max-md:order-2 max-md:p-0">
                      {brl(i.valor_restante)}
                      {i.valor_restante < i.valor_pago && (
                        <div className="text-[11px] font-normal text-muted-foreground">de {brl(i.valor_pago)} pagos</div>
                      )}
                    </td>
                    <td className="px-4 py-2 max-md:order-6 max-md:col-span-2 max-md:p-0 max-md:pt-1">
                      <Inline wrap gap={2} justify="end" className="max-md:justify-start">
                        {i.motivo === DEVOLVIDO ? (
                          <Button variant="outline" size="xs" onClick={() => setAcao({ id: i.id, tipo: 'devolvido' })}>Decidir</Button>
                        ) : (
                          <>
                            <Button variant="outline" size="xs" onClick={() => setAcao({ id: i.id, tipo: 'baixar' })}>Baixar em outro título</Button>
                            <Button variant="outline" size="xs" onClick={() => setAcao({ id: i.id, tipo: 'devolver' })}>Devolver ao cliente</Button>
                          </>
                        )}
                      </Inline>
                    </td>
                  </tr>
                  {acao?.id === i.id && (
                    <tr className="border-b bg-muted/40 max-md:block">
                      <td colSpan={6} className="px-4 py-3 max-md:block">
                        {acao.tipo === 'devolvido'
                          ? <PainelDevolvido item={i} contas={contas} onFechar={() => setAcao(null)} />
                          : acao.tipo === 'baixar'
                          ? <PainelBaixar item={i} contas={contas} onFechar={() => setAcao(null)} />
                          : <PainelDevolver item={i} contas={contas} onFechar={() => setAcao(null)} />}
                      </td>
                    </tr>
                  )}
                </Fragment>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </section>
  );
}

function SeletorConta({ contas, valor, onChange }: { contas: Conta[]; valor: string; onChange: (v: string) => void }) {
  return (
    <Stack gap={1}>
      <Label className="text-[11.5px] text-muted-foreground">Conta em que o dinheiro entrou</Label>
      <Select value={valor} onValueChange={onChange}>
        <SelectTrigger className="h-8 w-full sm:w-[240px]"><SelectValue placeholder="Escolha a conta" /></SelectTrigger>
        <SelectContent>
          {contas.map(c => <SelectItem key={c.id} value={String(c.id)}>{c.name}</SelectItem>)}
        </SelectContent>
      </Select>
    </Stack>
  );
}

function PainelBaixar({ item, contas, onFechar }: { item: PagamentoSemDestinoItem; contas: Conta[]; onFechar: () => void }) {
  const [busca, setBusca] = useState('');
  const [titulos, setTitulos] = useState<TituloAberto[]>([]);
  const [carregando, setCarregando] = useState(true);
  const [escolhido, setEscolhido] = useState<TituloAberto | null>(null);
  const [conta, setConta] = useState('');
  const [enviando, setEnviando] = useState(false);

  useEffect(() => {
    const ctrl = new AbortController();
    const t = setTimeout(() => {
      setCarregando(true);
      fetch(`/financeiro/cobranca/sem-destino/${item.id}/titulos?q=${encodeURIComponent(busca)}`, {
        headers: { Accept: 'application/json' }, signal: ctrl.signal, credentials: 'same-origin',
      })
        .then(r => (r.ok ? r.json() : { titulos: [] }))
        .then((j: { titulos: TituloAberto[] }) => setTitulos(j.titulos ?? []))
        .catch(() => undefined)
        .finally(() => setCarregando(false));
    }, 250);
    return () => { clearTimeout(t); ctrl.abort(); };
  }, [busca, item.id]);

  // Mesma conta do servidor (US-FIN-088): principal = menor entre o aberto e o que falta destinar.
  const principal = escolhido ? Math.min(escolhido.valor_aberto, item.valor_restante) : 0;
  const sobra = Math.round((item.valor_restante - principal) * 100) / 100;
  const restaNoTitulo = escolhido ? Math.round((escolhido.valor_aberto - principal) * 100) / 100 : 0;
  const pronto = !!escolhido && (!item.precisa_conta || conta !== '');

  const confirmar = () => {
    if (!escolhido || enviando) return;
    setEnviando(true);
    router.post(`/financeiro/cobranca/sem-destino/${item.id}/baixar-em-titulo`,
      { titulo_id: escolhido.id, conta_bancaria_id: conta === '' ? null : Number(conta) },
      { preserveScroll: true, only: ['pagamentosSemDestino', 'flash'], onFinish: () => setEnviando(false), onSuccess: onFechar });
  };

  return (
    <Stack gap={2} className="max-w-[760px]">
      <div className="text-[12.5px] font-medium">Baixar {brl(item.valor_restante)} em outro título a receber</div>
      <Inline wrap gap={3} align="end">
        <Stack gap={1} className="min-w-[300px]">
          <Label htmlFor={`busca-titulo-${item.id}`} className="text-[11.5px] text-muted-foreground">Título (o mesmo cliente aparece primeiro)</Label>
          <Input id={`busca-titulo-${item.id}`} value={busca} onChange={e => setBusca(e.target.value)} placeholder="Número ou cliente" className="h-8" />
        </Stack>
        {item.precisa_conta && <SeletorConta contas={contas} valor={conta} onChange={setConta} />}
      </Inline>
      <ul role="listbox" aria-label="Títulos a receber em aberto" className="max-h-44 overflow-y-auto rounded-md border bg-card">
        {carregando && <li className="px-3 py-2 text-[12px] text-muted-foreground">Buscando títulos…</li>}
        {!carregando && titulos.length === 0 && <li className="px-3 py-2 text-[12px] text-muted-foreground">Nenhum título a receber em aberto.</li>}
        {!carregando && titulos.map(t => (
          <li key={t.id}>
            <Inline asChild gap={3}>
            <button
              type="button" role="option" aria-selected={escolhido?.id === t.id}
              onClick={() => setEscolhido(t)}
              className={`w-full px-3 py-1.5 text-left text-[12.5px] hover:bg-accent ${escolhido?.id === t.id ? 'bg-accent font-medium' : ''}`}
            >
              <span className="w-20 tabular-nums">{t.numero}</span>
              <span className="min-w-0 flex-1 truncate">{t.cliente ?? '—'}{t.mesmo_cliente && <Badge variant="info" className="ml-2">mesmo cliente</Badge>}</span>
              <span className="tabular-nums text-muted-foreground">vence {fmtDate(t.vencimento)}</span>
              <span className="w-24 text-right tabular-nums">{brl(t.valor_aberto)}</span>
            </button>
            </Inline>
          </li>
        ))}
      </ul>
      {escolhido && (
        <p className="text-[12px] text-muted-foreground">
          Baixa <strong className="tabular-nums text-foreground">{brl(principal)}</strong> no {escolhido.numero}
          {restaNoTitulo > 0 ? `, que fica com ${brl(restaNoTitulo)} em aberto.` : ', que fica quitado.'}
          {sobra > 0 && <> Sobram <strong className="tabular-nums text-foreground">{brl(sobra)}</strong>, que continuam neste aviso.</>}
        </p>
      )}
      <Inline gap={2}>
        <Button size="sm" disabled={!pronto || enviando} onClick={confirmar}>{enviando ? 'Baixando…' : 'Confirmar baixa'}</Button>
        <Button variant="ghost" size="sm" onClick={onFechar}>Cancelar</Button>
      </Inline>
    </Stack>
  );
}

function PainelDevolvido({ item, contas, onFechar }: { item: PagamentoSemDestinoItem; contas: Conta[]; onFechar: () => void }) {
  const [conta, setConta] = useState('');
  const [enviando, setEnviando] = useState(false);
  const pronto = !item.precisa_conta || conta !== '';

  const decidir = (decisao: 'cobrar_de_novo' | 'so_devolvido' | 'dinheiro_ficou') => {
    if (enviando) return;
    setEnviando(true);
    router.post(`/financeiro/cobranca/sem-destino/${item.id}/devolvido-pelo-banco`,
      { decisao, conta_bancaria_id: conta === '' ? null : Number(conta) },
      { preserveScroll: true, only: ['pagamentosSemDestino', 'flash'], onFinish: () => setEnviando(false), onSuccess: onFechar });
  };

  return (
    <Stack gap={2} className="max-w-[760px]">
      <div className="text-[12.5px] font-medium">O banco devolveu {brl(item.valor_restante)} a {item.cliente ?? 'este cliente'}</div>
      <p className="text-[12px] text-muted-foreground">
        A baixa antiga fica como está. As duas primeiras escolhas registram a saída de{' '}
        <strong className="tabular-nums text-foreground">{brl(item.valor_restante)}</strong> da conta;{' '}
        <strong className="text-foreground">cobrar de novo</strong> cria também uma conta a receber, sem enviar nada ao cliente.
      </p>
      {item.precisa_conta && <SeletorConta contas={contas} valor={conta} onChange={setConta} />}
      <Inline wrap gap={2}>
        <Button size="sm" disabled={!pronto || enviando} onClick={() => decidir('cobrar_de_novo')}>Cobrar de novo</Button>
        <Button variant="outline" size="sm" disabled={!pronto || enviando} onClick={() => decidir('so_devolvido')}>Só registrar a saída</Button>
        <Button variant="outline" size="sm" disabled={enviando} onClick={() => decidir('dinheiro_ficou')}>O dinheiro ficou com a empresa</Button>
        <Button variant="ghost" size="sm" onClick={onFechar}>Cancelar</Button>
      </Inline>
    </Stack>
  );
}

function PainelDevolver({ item, contas, onFechar }: { item: PagamentoSemDestinoItem; contas: Conta[]; onFechar: () => void }) {
  const [conta, setConta] = useState('');
  const [enviando, setEnviando] = useState(false);
  const pronto = !item.precisa_conta || conta !== '';

  const confirmar = () => {
    if (enviando) return;
    setEnviando(true);
    router.post(`/financeiro/cobranca/sem-destino/${item.id}/devolver`,
      { conta_bancaria_id: conta === '' ? null : Number(conta) },
      { preserveScroll: true, only: ['pagamentosSemDestino', 'flash'], onFinish: () => setEnviando(false), onSuccess: onFechar });
  };

  return (
    <Stack gap={2} className="max-w-[760px]">
      <div className="text-[12.5px] font-medium">Devolver {brl(item.valor_restante)} ao cliente</div>
      <p className="text-[12px] text-muted-foreground">
        Registra a entrada do dinheiro na conta e cria um <strong className="text-foreground">título a pagar</strong> de{' '}
        <strong className="tabular-nums text-foreground">{brl(item.valor_restante)}</strong> para {item.cliente ?? 'o cliente'}.
        Nada sai do banco agora: pague a devolução pelo Contas a pagar.
      </p>
      {item.precisa_conta && <SeletorConta contas={contas} valor={conta} onChange={setConta} />}
      <Inline gap={2}>
        <Button size="sm" disabled={!pronto || enviando} onClick={confirmar}>{enviando ? 'Lançando…' : 'Lançar devolução'}</Button>
        <Button variant="ghost" size="sm" onClick={onFechar}>Cancelar</Button>
      </Inline>
    </Stack>
  );
}
