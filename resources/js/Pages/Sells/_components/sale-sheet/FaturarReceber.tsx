// Pronto para faturar e receber, na gaveta da venda (US-SELL-084 · UC-SH-10..17).
// Lê GET /sells/{id}/faturar-receber: o checklist do que falta para a nota (cada linha diz onde arrumar)
// e o a receber da venda lido dos títulos do Financeiro. "Receber" chama a baixa que já existe no
// Financeiro (POST /financeiro/unificado/{id}/baixar), com a permissão de lá; nada de baixa aqui.
// O que "falta" é o que o Emitir da mesma aba recusaria; o resto é aviso e não conta (UC-SH-35).
// A nota continua manual: nenhum botão deste bloco emite nota. Sem a flag da venda V3 (`ligado`), não aparece.
// `parte` escolhe o que mostrar, para a gaveta pôr cada metade na aba dela (2026-12-18, [L]): o checklist da
// nota vai na aba Fiscal (`faturar`) e o a receber, com o "Receber", na aba Pagamento (`receber`).
// `onRecebido` avisa a gaveta quando a baixa entrou, para o resumo do pagamento ao lado se atualizar.
// O `receber` vive DENTRO do cartão "Pagamento" da gaveta, embaixo do resumo Total/Pago/Saldo (2026-12-18,
// [L]): não repete os valores do resumo; mostra o que é do título (vencimento, situação), o "Receber" e,
// só quando o Financeiro discorda da venda (`venda`), o recebido e o em aberto de lá.
// Na venda em parcelas o botão recebe uma de cada vez (UC-SH-30 e 31): o campo vem com o valor da parcela, e o que
// passar dela trava o "Receber" com a explicação, porque o Financeiro gravaria só o valor da parcela, sem avisar.
import { useCallback, useEffect, useRef, useState } from 'react';
import { CheckCircle2, Info, Receipt, XCircle } from 'lucide-react';

import { Grid, Inline } from '@/Components/layout';
import AcaoDaRecusa, { type Acao } from '@/Components/NfeBrasil/AcaoDaRecusa';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { NumericInputPtBR } from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { novaChaveDeEnvio } from '@/Lib/chave-de-envio';

interface ItemProntidao {
  chave: string;
  ok: boolean;
  informativo: boolean;
  texto: string;
  onde: string | null;
  link: string | null;
  /** O botão que a recusa do Emitir traz, quando a linha veio dela. */
  acao?: Acao | null;
}

interface Recebivel {
  situacao: 'a_receber' | 'vencido' | 'recebido' | 'sem_titulo';
  texto: string;
  valor_total: number;
  valor_recebido: number;
  valor_aberto: number;
  /** Só quando difere do aberto da venda: a parcela da vez, com multa e juros se vencida. */
  valor_a_cobrar?: number;
  /** Só na venda em parcelas: a que o botão recebe agora. */
  parcela?: { numero: number; total: number; ha_outras: boolean };
  vencimento: string | null;
  recebido_em: string | null;
  titulo_id: number | null;
  conta_bancaria: boolean;
}

interface Dados {
  ligado: boolean;
  venda: { id: number; numero: string; valor: number; status: string };
  prontidao: { pronto: boolean; faltam: number; resumo: string; itens: ItemProntidao[] } | null;
  recebivel: Recebivel | null;
  pode: { receber: boolean };
}

type Msg = { tipo: 'ok' | 'erro'; texto: string } | null;

const BRL = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

// Os meios que a baixa do Financeiro aceita (Titulo::FORMAS_PAGAMENTO); os de balcão primeiro.
const MEIOS: { valor: string; rotulo: string }[] = [
  { valor: 'pix', rotulo: 'Pix' },
  { valor: 'dinheiro', rotulo: 'Dinheiro' },
  { valor: 'transferencia', rotulo: 'Transferência' },
  { valor: 'boleto', rotulo: 'Boleto' },
  { valor: 'cartao_credito', rotulo: 'Cartão de crédito' },
  { valor: 'cartao_debito', rotulo: 'Cartão de débito' },
];

const SITUACAO: Record<Recebivel['situacao'], { rotulo: string; variant: 'success' | 'danger' | 'warning' | 'neutral' }> = {
  recebido: { rotulo: 'Recebido', variant: 'success' },
  vencido: { rotulo: 'Vencido', variant: 'danger' },
  a_receber: { rotulo: 'A receber', variant: 'warning' },
  sem_titulo: { rotulo: 'Sem título', variant: 'neutral' },
};

function dataBr(iso: string | null): string {
  if (!iso) return '—';
  const [a, m, d] = iso.slice(0, 10).split('-');
  return d && m && a ? `${d}/${m}/${a}` : iso;
}

// Comparação em centavos; nada é calculado ou gravado.
const centavos = (n: number) => Math.round(n * 100);

/** O máximo que a baixa grava no título da vez, e o que o campo propõe. */
const aReceberAgora = (r: Recebivel | null): number => r?.valor_a_cobrar ?? r?.valor_aberto ?? 0;

function csrf(): string {
  return (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
}

export type ParteFaturarReceber = 'faturar' | 'receber';

export function FaturarReceber({
  transactionId,
  parte,
  onRecebido,
  venda,
}: {
  transactionId: number;
  parte: ParteFaturarReceber;
  onRecebido?: () => void;
  /** Pago e saldo que o resumo da gaveta mostra, para só repetir os do Financeiro quando discordam. */
  venda?: { pago: number; saldo: number };
}) {
  const [dados, setDados] = useState<Dados | null>(null);
  const [carregando, setCarregando] = useState(true);
  const [ocupado, setOcupado] = useState(false);
  const [msg, setMsg] = useState<Msg>(null);
  const [valor, setValor] = useState(0);
  const [meio, setMeio] = useState('pix');
  // Troca a cada leitura do a receber: reenviar depois de uma falha de rede não recebe duas vezes (UC-FUNI-23).
  const chave = useRef(novaChaveDeEnvio());

  const carregar = useCallback(async (): Promise<Dados | null> => {
    const res = await fetch(`/sells/${transactionId}/faturar-receber?parte=${parte}`, {
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    });
    const corpo = (await res.json().catch(() => null)) as { data?: Dados; message?: string } | null;
    if (!res.ok || !corpo?.data) {
      setMsg({ tipo: 'erro', texto: corpo?.message || `Não consegui carregar o faturamento agora (erro ${res.status}).` });
      return null;
    }
    setDados(corpo.data);
    chave.current = novaChaveDeEnvio();
    setValor(aReceberAgora(corpo.data.recebivel));
    return corpo.data;
  }, [transactionId, parte]);

  useEffect(() => {
    setCarregando(true);
    setMsg(null);
    carregar()
      .catch(() => setMsg({ tipo: 'erro', texto: 'Falha inesperada ao carregar o faturamento.' }))
      .finally(() => setCarregando(false));
  }, [carregar]);

  // A baixa do Financeiro responde com redirecionamento (é a da Visão Unificada); por isso o resultado é
  // conferido relendo o a receber, e não pelo corpo da resposta.
  async function receber(tituloId: number) {
    if (!dados?.recebivel) return;
    setOcupado(true);
    setMsg(null);
    const antes = dados.recebivel.valor_recebido;
    try {
      const res = await fetch(`/financeiro/unificado/${tituloId}/baixar`, {
        method: 'POST',
        credentials: 'same-origin',
        redirect: 'manual',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body: new URLSearchParams({ valor_baixa: valor.toFixed(2), meio_pagamento: meio, idempotency_key: chave.current }).toString(),
      });
      if (res.status === 403) {
        setMsg({ tipo: 'erro', texto: 'Seu usuário não pode registrar recebimento no Financeiro.' });
        return;
      }
      if (res.status === 419) {
        setMsg({ tipo: 'erro', texto: 'A sessão expirou. Recarregue a página e tente de novo.' });
        return;
      }
      const depois = await carregar();
      if (depois?.recebivel && depois.recebivel.valor_recebido > antes) {
        onRecebido?.();
        setMsg({
          tipo: 'ok',
          texto: depois.recebivel.situacao === 'recebido' ? 'Recebimento registrado. A venda está recebida.' : 'Recebimento registrado. Ainda há valor em aberto.',
        });
      } else {
        setMsg({ tipo: 'erro', texto: 'O Financeiro não registrou o recebimento. Abra o título no Financeiro para ver o motivo.' });
      }
    } catch {
      setMsg({ tipo: 'erro', texto: 'Falha inesperada ao registrar o recebimento.' });
    } finally {
      setOcupado(false);
    }
  }

  // A metade "receber", em linhas que continuam o resumo da gaveta (mesma grade de 2 colunas).
  function recebimentoNoCartao() {
    if (!dados) {
      if (carregando) return null;
      return (
        <div data-contract={contrato} className="border-t border-border px-4 py-3">
          <p role="status" className="text-xs text-destructive">
            {msg?.texto ?? 'Não foi possível carregar o título do Financeiro.'}
          </p>
        </div>
      );
    }
    const { recebivel, pode } = dados;
    if (!recebivel) return null;
    const situacao = SITUACAO[recebivel.situacao];
    const recebe = recebivel.titulo_id !== null && (recebivel.situacao === 'a_receber' || recebivel.situacao === 'vencido');
    const recebido = recebivel.situacao === 'recebido';
    // O texto do Financeiro só aparece quando diz mais que o selo ("A receber (recebido em parte).").
    const textoExtra = recebivel.texto.replace(/\.$/, '') !== situacao.rotulo ? recebivel.texto : null;
    const { parcela } = recebivel;
    const maximo = aReceberAgora(recebivel);
    const passou = centavos(valor) > centavos(maximo);
    const idAviso = `venda-${transactionId}-valor-receber-aviso`;
    const diverge =
      venda !== undefined &&
      recebivel.situacao !== 'sem_titulo' &&
      (centavos(recebivel.valor_recebido) !== centavos(venda.pago) || centavos(recebivel.valor_aberto) !== centavos(venda.saldo));

    return (
      <div data-contract={contrato} className="space-y-3 border-t border-border px-4 py-3">
        <Grid asChild gap={2} className="grid-cols-[110px_minmax(0,1fr)] gap-x-4">
          <dl>
            {recebe && parcela && (
              <>
                <dt className="text-muted-foreground">Parcela</dt>
                <dd className="text-foreground">
                  {parcela.numero} de {parcela.total}
                </dd>
              </>
            )}
            <dt className="text-muted-foreground">{recebido ? 'Recebido em' : 'Vencimento'}</dt>
            <dd>
              <Inline className="gap-2">
                <span className="font-mono tabular-nums text-foreground">
                  {dataBr(recebido ? recebivel.recebido_em : recebivel.vencimento)}
                </span>
                <Badge variant={situacao.variant}>{situacao.rotulo}</Badge>
              </Inline>
            </dd>
          </dl>
        </Grid>
        {textoExtra && <p className="text-xs text-muted-foreground">{textoExtra}</p>}
        {diverge && (
          <p className="text-xs text-warning-fg">
            No Financeiro o título está com {BRL.format(recebivel.valor_recebido)} recebido e{' '}
            {BRL.format(recebivel.valor_aberto)} em aberto.
          </p>
        )}
        {recebe && !pode.receber && <p className="text-xs text-muted-foreground">Quem tem acesso ao Financeiro registra o recebimento.</p>}
        {recebe && pode.receber && !recebivel.conta_bancaria && (
          <p className="text-xs text-muted-foreground">
            Para receber, cadastre uma conta bancária no Financeiro.{' '}
            <a href="/financeiro/contas-bancarias" className="text-primary underline-offset-4 hover:underline">
              Abrir
            </a>
          </p>
        )}
        {recebe && pode.receber && recebivel.conta_bancaria && recebivel.titulo_id !== null && (
          <Grid cols={2} gap={2} className="items-end">
            <div className="space-y-1">
              <Label htmlFor={`venda-${transactionId}-valor-receber`} className="text-xs">
                Valor
              </Label>
              <NumericInputPtBR
                id={`venda-${transactionId}-valor-receber`}
                value={valor}
                onChange={setValor}
                precision={2}
                aria-invalid={passou || undefined}
                aria-describedby={passou ? idAviso : undefined}
              />
            </div>
            <div className="space-y-1">
              <Label htmlFor={`venda-${transactionId}-forma-receber`} className="text-xs">
                Forma
              </Label>
              <Select value={meio} onValueChange={setMeio}>
                <SelectTrigger id={`venda-${transactionId}-forma-receber`}>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {MEIOS.map((m) => (
                    <SelectItem key={m.valor} value={m.valor}>
                      {m.rotulo}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            {passou && (
              <p id={idAviso} role="alert" className="col-span-2 text-xs text-destructive">
                Falta receber {BRL.format(maximo)} {parcela ? 'desta parcela' : 'nesta venda'}.{' '}
                {parcela?.ha_outras ? 'Receba esse valor primeiro; a próxima aparece aqui em seguida.' : 'Digite até esse valor.'}
              </p>
            )}
            <Button
              type="button"
              size="sm"
              className="col-span-2"
              onClick={() => receber(recebivel.titulo_id as number)}
              disabled={ocupado || valor <= 0 || passou}
            >
              {ocupado ? 'Registrando…' : 'Receber'}
            </Button>
          </Grid>
        )}
        {msg && (
          <p role="status" className={msg.tipo === 'erro' ? 'text-xs text-destructive' : 'text-xs text-muted-foreground'}>
            {msg.texto}
          </p>
        )}
      </div>
    );
  }

  // Sem a flag da venda V3 a gaveta fica como sempre foi.
  if (dados && !dados.ligado) return null;

  const faturar = parte === 'faturar';
  const contrato = faturar ? 'sale-faturar' : 'sale-receber';

  if (!faturar) return recebimentoNoCartao();

  const titulo = (
    <Inline asChild className="mb-2 gap-1.5 text-[10px] font-semibold uppercase tracking-widest text-muted-foreground">
      <h3>
        <Receipt size={11} aria-hidden="true" />
        Pronto para faturar
      </h3>
    </Inline>
  );

  if (!dados) {
    return (
      <section data-contract={contrato}>
        {titulo}
        {carregando ? (
          <p className="text-xs text-muted-foreground">Carregando o faturamento…</p>
        ) : (
          <p role="status" className="text-xs text-destructive">
            {msg?.texto ?? 'Não foi possível carregar o faturamento.'}
          </p>
        )}
      </section>
    );
  }

  const { prontidao } = dados;

  // Sem checklist, a seção some.
  if (!prontidao) return null;

  return (
    <section data-contract={contrato} className="space-y-3">
      {titulo}

      {prontidao && (
        <div className="space-y-2">
          <p className="text-xs font-medium">{prontidao.resumo}</p>
          <ul className="space-y-1.5" data-contract="sale-faturar-checklist">
            {prontidao.itens.map((i) => (
              <Inline asChild key={i.chave} align="stretch" className="text-xs">
                <li data-chave={i.chave} data-ok={i.ok ? '1' : '0'} data-falta={!i.ok && !i.informativo ? '1' : '0'}>
                  {i.informativo ? (
                    <Info className="mt-0.5 h-3.5 w-3.5 shrink-0 text-muted-foreground" aria-label="aviso" />
                  ) : i.ok ? (
                    <CheckCircle2 className="mt-0.5 h-3.5 w-3.5 shrink-0 text-success-fg" aria-label="pronto" />
                  ) : (
                    <XCircle className="mt-0.5 h-3.5 w-3.5 shrink-0 text-destructive" aria-label="falta" />
                  )}
                  <span>
                    {i.texto}
                    {!i.ok && i.acao && <> <AcaoDaRecusa acao={i.acao} className="text-primary underline-offset-4 hover:underline" /></>}
                    {!i.ok && !i.acao && i.onde && (
                      <span className="block text-muted-foreground">
                        {i.onde}
                        {i.link && (
                          <>
                            {' '}
                            <a href={i.link} className="text-primary underline-offset-4 hover:underline">
                              Abrir
                            </a>
                          </>
                        )}
                      </span>
                    )}
                  </span>
                </li>
              </Inline>
            ))}
          </ul>
        </div>
      )}

      {msg && (
        <p role="status" className={msg.tipo === 'erro' ? 'text-xs text-destructive' : 'text-xs text-muted-foreground'}>
          {msg.texto}
        </p>
      )}
    </section>
  );
}
