// Onda 3 · bloco "Financeiro" da gaveta da ocorrência: o que a escolha gravou (crédito, parcela a
// pagar, estorno, abatimento…), as parcelas da venda com "boleto a reemitir" e o reembolso em
// dinheiro/pix ao cliente (substitui o modal antigo "Pagar devolução" da tela de contatos).
//
// REGRA MESTRE: a tela só mostra e pede. Quem calcula o "a pagar ao cliente", grava o reembolso
// e reemite o boleto é o servidor (FinanceiroDaDevolucao / ReemissaoBoletoDoTitulo).

import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Grid, Inline, Stack } from '@/Components/layout';
import { fmtDataBr as fmtData, hojeLocal } from '@/Lib/datetime-br';
import { enviar, fmtBRL } from './ocorrencia';
import type { OpcaoFinanceira, ParcelaDaVenda } from './EscolhaFinanceira';

/** DevolucaoVendaController@detalhe → `financeiro` (financeiroDaGaveta). */
export interface FinanceiroGaveta {
  escolha: {
    opcao: OpcaoFinanceira;
    rotulo: string;
    aplicada: boolean;
    desfeita: boolean;
    valor: number;
    abatido: number | null;
    sobra: number | null;
    sobra_virou: string | null;
    forma: string | null;
    vencimento: string | null;
    autorizacao: string | null;
    no_caixa?: boolean | null;
    credito: { valor: number; usado: number; vencido: number; vence_em: string; vencido_em: string | null; cancelado: boolean } | null;
    titulo: { id: number; numero: string; vencimento: string; valor: number; aberto: number; status: string } | null;
    /** 2026-12-09: "abater" pelo modelo novo — parcela a pagar para o Financeiro agrupar. */
    modelo?: 'agrupar' | null;
    agrupar_com?: string[];
    agrupamento?: { numero: string; saldo: number; titulo_numero: string | null } | null;
  } | null;
  parcelas: ParcelaDaVenda[];
  a_pagar_ao_cliente: number;
  formas_reembolso: { valor: string; rotulo: string }[];
  contas: { id: number; nome: string }[];
}

const SEM_CONTA = 'nenhuma';

function DetalheDaEscolha({ e }: { e: NonNullable<FinanceiroGaveta['escolha']> }) {
  if (e.desfeita) return <span className="text-xs text-muted-foreground">Desfeita no cancelamento da devolução.</span>;
  if (!e.aplicada) return <span className="text-xs text-muted-foreground">Vale quando a mercadoria for recebida.</span>;
  switch (e.opcao) {
    case 'abater':
      if (e.modelo === 'agrupar') {
        if (!e.titulo) return <span className="text-xs text-muted-foreground">Parcela a pagar ainda não lançada no Financeiro.</span>;
        return (
          <span className="text-xs text-muted-foreground" data-contract="parcela-para-agrupar">
            Parcela a pagar <span className="font-mono">{e.titulo.numero}</span> de {fmtBRL(e.titulo.valor)}
            {e.titulo.status === 'cancelado'
              ? ' (cancelada).'
              : e.agrupamento
                ? ` · agrupada em ${e.agrupamento.numero}: ${e.agrupamento.titulo_numero ? `parcela ${e.agrupamento.titulo_numero} de ${fmtBRL(Math.abs(e.agrupamento.saldo))} ${e.agrupamento.saldo >= 0 ? 'a receber' : 'a pagar'}` : 'saldo zero'}.`
                : ` · aguardando o agrupamento no Financeiro${e.agrupar_com && e.agrupar_com.length > 0 ? ` com ${e.agrupar_com.join(', ')}` : ''}.`}
          </span>
        );
      }
      return (
        <span className="text-xs text-muted-foreground">
          Abatido das parcelas: {fmtBRL(e.abatido ?? 0)}
          {(e.sobra ?? 0) > 0.005 && ` · sobra de ${fmtBRL(e.sobra ?? 0)} ${e.sobra_virou === 'credito' ? 'virou crédito do cliente' : 'fica a pagar ao cliente'}`}.
        </span>
      );
    case 'parcela':
      return e.titulo ? (
        <span className="text-xs text-muted-foreground" data-contract="titulo-a-pagar">
          Conta a pagar <span className="font-mono">{e.titulo.numero}</span>, vence em {fmtData(e.titulo.vencimento)} · {e.forma} · em aberto {fmtBRL(e.titulo.aberto)}
          {e.titulo.status === 'cancelado' ? ' (cancelada)' : ''}.
        </span>
      ) : (
        <span className="text-xs text-muted-foreground">Conta a pagar ainda não lançada no Financeiro.</span>
      );
    case 'estorno':
      return <span className="text-xs text-muted-foreground">Estornado na adquirente · autorização <span className="font-mono">{e.autorizacao}</span>.</span>;
    case 'vale':
      return <span className="text-xs text-muted-foreground">Vale-troca no saldo do cliente (Adiantamento, não vence).</span>;
    case 'devolver':
      return <span className="text-xs text-muted-foreground">Devolvido na hora, em {e.forma}{e.no_caixa ? ', e saiu do caixa de quem recebeu' : ', com o caixa fechado: não entrou em turno nenhum'}.</span>;
    case 'cobrar':
      return <span className="text-xs text-muted-foreground">Nada mudou no contas a receber.</span>;
    default:
      return null;
  }
}

function CreditoDaEscolha({ c }: { c: NonNullable<NonNullable<FinanceiroGaveta['escolha']>['credito']> }) {
  const tom = c.cancelado ? 'outline' : c.vencido > 0.005 ? 'danger' : c.usado >= c.valor - 0.005 ? 'success' : 'info';
  const rotulo = c.cancelado ? 'Cancelado' : c.vencido > 0.005 ? 'Vencido' : c.usado >= c.valor - 0.005 ? 'Usado' : c.usado > 0.005 ? 'Em uso' : 'Disponível';
  return (
    <Inline justify="between" gap={2} className="text-xs" data-contract="credito">
      <span>
        Crédito {fmtBRL(c.valor)} · usado {fmtBRL(c.usado)}
        {c.vencido > 0.005 ? ` · vencido ${fmtBRL(c.vencido)}` : ''} · vence em {fmtData(c.vence_em)}
      </span>
      <Badge variant={tom}>{rotulo}</Badge>
    </Inline>
  );
}

export function FinanceiroDaGaveta({
  ocorrenciaId,
  fin,
  podeReembolsar,
  onMudou,
}: {
  ocorrenciaId: number;
  fin: FinanceiroGaveta;
  podeReembolsar: boolean;
  onMudou: () => void;
}) {
  const [enviando, setEnviando] = useState(false);
  const [abrirReembolso, setAbrirReembolso] = useState(false);
  const [valor, setValor] = useState('');
  const [metodo, setMetodo] = useState('');
  const [data, setData] = useState(hojeLocal());
  const [conta, setConta] = useState(SEM_CONTA);

  useEffect(() => {
    setAbrirReembolso(false);
    setValor(fin.a_pagar_ao_cliente > 0 ? fin.a_pagar_ao_cliente.toFixed(2) : '');
    setMetodo(fin.formas_reembolso.find((f) => f.valor === 'cash')?.valor ?? fin.formas_reembolso[0]?.valor ?? '');
    setData(hojeLocal());
    setConta(SEM_CONTA);
  }, [ocorrenciaId, fin.a_pagar_ao_cliente, fin.formas_reembolso]);

  const valorNum = Number(valor.replace(',', '.'));
  const valorOk = Number.isFinite(valorNum) && valorNum > 0 && valorNum <= fin.a_pagar_ao_cliente + 0.005;

  const reemitir = async (tituloId: number) => {
    setEnviando(true);
    const r = await enviar<{ linha_digitavel: string | null }>(`/vendas/devolucoes/${ocorrenciaId}/boleto/${tituloId}`, 'POST');
    setEnviando(false);
    if (!r.ok) {
      toast.error(r.mensagem);
      return;
    }
    toast.success(r.mensagem);
    onMudou();
  };

  const reembolsar = async () => {
    if (!valorOk || metodo === '') return;
    setEnviando(true);
    const r = await enviar(`/vendas/devolucoes/${ocorrenciaId}/reembolso`, 'POST', {
      valor: valorNum,
      metodo,
      data,
      conta_id: conta === SEM_CONTA ? null : Number(conta),
    });
    setEnviando(false);
    if (!r.ok) {
      toast.error(r.mensagem);
      return;
    }
    toast.success(r.mensagem);
    onMudou();
  };

  const e = fin.escolha;
  return (
    <section aria-labelledby="gav-financeiro" data-contract="financeiro">
      <h3 id="gav-financeiro" className="mb-1 text-xs font-semibold uppercase text-muted-foreground">
        Financeiro
      </h3>
      <Stack gap={2}>
        {e ? (
          <Stack gap={1} data-contract="escolha">
            <Inline justify="between" gap={2}>
              <strong>{e.rotulo}</strong>
              <span className="font-mono">{fmtBRL(e.valor)}</span>
            </Inline>
            <DetalheDaEscolha e={e} />
            {e.credito && <CreditoDaEscolha c={e.credito} />}
          </Stack>
        ) : (
          <span className="text-xs text-muted-foreground" data-contract="escolha-antiga">
            Registrada antes da escolha no Financeiro: o valor abate da venda como antes.
          </span>
        )}

        {fin.parcelas.length > 0 && (
          <Stack gap={1} data-contract="parcelas">
            <span className="text-xs text-muted-foreground">Parcelas da venda</span>
            {fin.parcelas.map((p) => (
              <Inline key={p.titulo_id} justify="between" gap={2} className="text-xs">
                <span className="font-mono">{p.numero}</span>
                <span>{fmtData(p.vencimento)}</span>
                <span className="font-mono">{fmtBRL(p.aberto)}</span>
                {p.boleto_a_reemitir ? (
                  <Button size="sm" variant="outline" disabled={enviando} onClick={() => reemitir(p.titulo_id)} data-contract="reemitir-boleto">
                    Reemitir boleto
                  </Button>
                ) : (
                  <span className="text-muted-foreground">{p.agrupada_em ? `agrupada em ${p.agrupada_em}` : p.aberto <= 0.005 ? 'paga' : p.boleto ? 'boleto em dia' : 'em aberto'}</span>
                )}
              </Inline>
            ))}
            {fin.parcelas.some((p) => p.boleto_a_reemitir) && (
              <span className="text-xs text-warning-fg" data-contract="aviso-boleto">
                O boleto de uma parcela ficou com valor diferente do que está em aberto. Reemita antes de mandar ao cliente.
              </span>
            )}
          </Stack>
        )}

        <Grid asChild gap={1} className="grid-cols-[1fr_auto] gap-x-4">
          <dl data-contract="a-pagar-ao-cliente">
            <dt className="font-semibold">A pagar ao cliente</dt>
            <dd className="text-right font-mono font-semibold">{fmtBRL(fin.a_pagar_ao_cliente)}</dd>
          </dl>
        </Grid>

        {podeReembolsar && !abrirReembolso && (
          <Button size="sm" variant="outline" className="self-start" onClick={() => setAbrirReembolso(true)} data-contract="abrir-reembolso">
            Devolver o dinheiro ao cliente
          </Button>
        )}
        {podeReembolsar && abrirReembolso && (
          <Stack gap={2} className="rounded-md border border-[var(--border-2)] p-3" data-contract="reembolso">
            <Inline gap={2} className="flex-wrap">
              <Stack gap={1}>
                <Label htmlFor="reemb-valor" className="text-xs">
                  Valor
                </Label>
                <Input id="reemb-valor" inputMode="decimal" className="h-[35px] w-32 font-mono" value={valor} onChange={(ev) => setValor(ev.target.value)} />
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="reemb-data" className="text-xs">
                  Data
                </Label>
                <Input id="reemb-data" type="date" className="h-[35px]" max={hojeLocal()} value={data} onChange={(ev) => setData(ev.target.value)} />
              </Stack>
            </Inline>
            <Inline gap={2} className="flex-wrap">
              <Stack gap={1}>
                <Label className="text-xs">Forma</Label>
                <Select value={metodo} onValueChange={setMetodo}>
                  <SelectTrigger className="h-[35px] w-40" aria-label="Forma do reembolso">
                    <SelectValue placeholder="Escolha" />
                  </SelectTrigger>
                  <SelectContent>
                    {fin.formas_reembolso.map((f) => (
                      <SelectItem key={f.valor} value={f.valor}>
                        {f.rotulo}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </Stack>
              {fin.contas.length > 0 && (
                <Stack gap={1}>
                  <Label className="text-xs">Conta</Label>
                  <Select value={conta} onValueChange={setConta}>
                    <SelectTrigger className="h-[35px] w-48" aria-label="Conta de onde sai o dinheiro">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value={SEM_CONTA}>Sem conta</SelectItem>
                      {fin.contas.map((c) => (
                        <SelectItem key={c.id} value={String(c.id)}>
                          {c.nome}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </Stack>
              )}
            </Inline>
            {!valorOk && valor !== '' && (
              <span className="text-xs text-destructive">Informe um valor maior que zero e até {fmtBRL(fin.a_pagar_ao_cliente)}.</span>
            )}
            <Inline gap={2}>
              <Button size="sm" disabled={enviando || !valorOk || metodo === ''} onClick={reembolsar} data-contract="confirmar-reembolso">
                Registrar reembolso
              </Button>
              <Button size="sm" variant="ghost" onClick={() => setAbrirReembolso(false)}>
                Voltar
              </Button>
            </Inline>
          </Stack>
        )}
      </Stack>
    </section>
  );
}
