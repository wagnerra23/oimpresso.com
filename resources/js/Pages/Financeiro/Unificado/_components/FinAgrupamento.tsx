// Agrupamento de parcelas (decisão do Luiz em 2026-12-09, PR #12132). A devolução não abate mais a
// parcela da venda: a nota de entrada gera uma parcela A PAGAR ao cliente, e o Financeiro junta as
// duas numa parcela nova pelo saldo (+300,00 − 50,00 = +250,00). As originais não mudam de valor.
//
// - FinAgruparSheet: confirma o agrupamento das parcelas selecionadas (mostra a conta antes).
// - FinAgrupamentoDoTitulo: no drawer, o grupo em que o título está (composição + desfazer) e o
//   selo "parcela a pagar da devolução DV-0012".
//
// REGRA MESTRE: a tela só mostra a conta; quem decide e grava é AgrupamentoDeTitulos no servidor
// (mesmo cliente, parcelas em aberto, Tier 0).

import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Layers, Undo2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Sheet, SheetContent, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Inline, Stack } from '@/Components/layout';

export interface AgrupamentoDoTitulo {
  id: number;
  numero: string;
  saldo: number;
  papel: 'origem' | 'resultado';
  titulo_id: number | null;
  titulo_numero: string | null;
  itens: { titulo_id: number; numero: string; tipo: 'receber' | 'pagar'; valor: number }[];
  /** Só na renegociação (chave `crediario`): os termos do acordo. */
  acordo?: { saldo_antigo: number; acrescimo: number; desconto: number; entrada: number; parcelas: number };
}

export interface ParcelaDeDevolucao {
  ocorrencia_id: number;
  numero: string;
  link: string;
}

export interface ParcelaParaAgrupar {
  id: number;
  numero: string | null;
  kind: 'receivable' | 'payable';
  contraparte: string;
  /** Cadastro da pessoa: o nome vem com a venda junto e mudaria de uma parcela para outra. */
  cliente_id?: number | null;
  valor_aberto: number;
}

const brl = (n: number) => n.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export function FinAgruparSheet({
  open,
  onClose,
  selecionadas,
  onConfirmar,
}: {
  open: boolean;
  onClose: () => void;
  selecionadas: ParcelaParaAgrupar[];
  onConfirmar: (vencimento: string | null) => void;
}) {
  const [vencimento, setVencimento] = useState('');
  const receber = selecionadas.filter((p) => p.kind === 'receivable').reduce((s, p) => s + p.valor_aberto, 0);
  const pagar = selecionadas.filter((p) => p.kind === 'payable').reduce((s, p) => s + p.valor_aberto, 0);
  const saldo = receber - pagar;
  const clientes = new Set(selecionadas.map((p) => p.cliente_id ?? p.contraparte));
  const aviso = selecionadas.length < 2
    ? 'Escolha duas parcelas ou mais.'
    : clientes.size > 1
      ? 'As parcelas são de clientes diferentes: só dá para agrupar parcelas do mesmo cliente.'
      : selecionadas.some((p) => p.valor_aberto <= 0.005)
        ? 'Há parcela sem valor em aberto na seleção.'
        : null;

  return (
    <Sheet open={open} onOpenChange={(o) => !o && onClose()}>
      <SheetContent side="right" className="fin-cowork w-[440px] sm:max-w-[440px]">
        <SheetHeader>
          <SheetTitle>Agrupar parcelas</SheetTitle>
        </SheetHeader>
        <Stack gap={3} className="px-1 py-4 text-sm" data-contract="agrupar-sheet">
          <p className="text-[12px] text-muted-foreground">
            As parcelas abaixo ficam agrupadas (sem mudar de valor) e nasce uma parcela nova pelo saldo, com a data de hoje.
          </p>
          <ul className="divide-y divide-border">
            {selecionadas.map((p) => (
              <li key={p.id} className="py-1.5">
                <Inline justify="between" gap={2}>
                  <span className="font-mono text-[12px]">{p.numero ?? `#${p.id}`} · {p.kind === 'receivable' ? 'a receber' : 'a pagar'}</span>
                  <span className={`font-mono ${p.kind === 'receivable' ? 'text-success' : 'text-destructive'}`}>
                    {p.kind === 'receivable' ? '+' : '−'}{brl(p.valor_aberto)}
                  </span>
                </Inline>
              </li>
            ))}
          </ul>
          <Inline justify="between" gap={2} className="border-t border-border pt-2 font-semibold" data-contract="agrupar-saldo">
            <span>{Math.abs(saldo) <= 0.005 ? 'Saldo zero: nenhuma parcela nova' : saldo > 0 ? 'Parcela nova a receber' : 'Parcela nova a pagar'}</span>
            <span className="font-mono">{brl(Math.abs(saldo))}</span>
          </Inline>
          <Stack gap={1}>
            <label htmlFor="agrupar-vencimento" className="text-[12px] text-muted-foreground">
              Vencimento da parcela nova (vazio = o da parcela original mais próxima)
            </label>
            <Input id="agrupar-vencimento" type="date" value={vencimento} onChange={(e) => setVencimento(e.target.value)} className="h-8" />
          </Stack>
          {aviso && <p className="text-[12px] text-destructive">{aviso}</p>}
          <Inline gap={2} className="border-t border-border pt-2">
            <Button size="sm" disabled={aviso !== null} onClick={() => onConfirmar(vencimento || null)}>
              Agrupar {selecionadas.length} parcelas
            </Button>
            <Button size="sm" variant="outline" onClick={onClose}>
              Voltar
            </Button>
          </Inline>
        </Stack>
      </SheetContent>
    </Sheet>
  );
}

export function FinAgrupamentoDoTitulo({
  agrupamento,
  parcelaDevolucao,
}: {
  agrupamento: AgrupamentoDoTitulo | null | undefined;
  parcelaDevolucao: ParcelaDeDevolucao | null | undefined;
}) {
  const [motivo, setMotivo] = useState('');
  const [desfazendo, setDesfazendo] = useState(false);
  if (!agrupamento && !parcelaDevolucao) return null;

  const desfazer = () => {
    if (!agrupamento || motivo.trim().length < 3) return;
    router.post(`/financeiro/unificado/agrupamentos/${agrupamento.id}/desfazer`, { motivo: motivo.trim() }, {
      preserveScroll: true,
      onSuccess: () => {
        setDesfazendo(false);
        setMotivo('');
      },
    });
  };

  return (
    <Stack gap={2} className="text-xs" data-contract="agrupamento-do-titulo">
      {parcelaDevolucao && (
        <Inline gap={1} className="items-start" data-contract="parcela-da-devolucao">
          <Undo2 className="mt-0.5 h-3.5 w-3.5 shrink-0 text-muted-foreground" aria-hidden />
          <span>
            Parcela a pagar da devolução{' '}
            <Link href={parcelaDevolucao.link} className="font-mono font-semibold underline-offset-2 hover:underline" title="Abrir a ocorrência de devolução">
              {parcelaDevolucao.numero}
            </Link>
            {!agrupamento && <span className="text-muted-foreground"> · selecione com a parcela da venda e use Agrupar</span>}
          </span>
        </Inline>
      )}
      {agrupamento && (
        <Stack gap={1}>
          <Inline gap={1} className="items-start">
            <Layers className="mt-0.5 h-3.5 w-3.5 shrink-0 text-muted-foreground" aria-hidden />
            <span>
              {agrupamento.acordo
                ? agrupamento.papel === 'origem' ? 'Trocada pelo acordo ' : 'Parcela do acordo '
                : agrupamento.papel === 'origem' ? 'Agrupada em ' : 'Parcela do agrupamento '}
              <span className="font-mono font-semibold">{agrupamento.numero}</span>
              {agrupamento.acordo
                ? ` · ${brl(agrupamento.acordo.saldo_antigo)} + ${brl(agrupamento.acordo.acrescimo)} de juros − ${brl(agrupamento.acordo.desconto)} de desconto − ${brl(agrupamento.acordo.entrada)} de entrada, em ${agrupamento.acordo.parcelas}x`
                : agrupamento.titulo_numero
                ? ` · parcela ${agrupamento.titulo_numero} de ${brl(Math.abs(agrupamento.saldo))} ${agrupamento.saldo >= 0 ? 'a receber' : 'a pagar'}`
                : ' · saldo zero'}
            </span>
          </Inline>
          <ul className="ml-5">
            {agrupamento.itens.map((i) => (
              <li key={i.titulo_id}>
                <Inline justify="between" gap={2}>
                  <span className="font-mono">{i.numero}</span>
                  <span className="font-mono">{i.tipo === 'receber' ? '+' : '−'}{brl(i.valor)}</span>
                </Inline>
              </li>
            ))}
          </ul>
          {agrupamento.acordo && (
            <Inline gap={2} className="ml-5">
              <a className="underline underline-offset-2" href={`/financeiro/unificado/acordos/${agrupamento.id}/carne`} target="_blank" rel="noreferrer">
                Carnê
              </a>
              <a className="underline underline-offset-2" href={`/financeiro/unificado/acordos/${agrupamento.id}/promissoria`} target="_blank" rel="noreferrer">
                Nota promissória
              </a>
            </Inline>
          )}
          {desfazendo ? (
            <Inline gap={1} className="ml-5">
              <Input value={motivo} onChange={(e) => setMotivo(e.target.value)} placeholder="Motivo" className="h-7 text-xs" />
              <Button size="sm" variant="outline" className="h-7 px-2 text-[12px]" disabled={motivo.trim().length < 3} onClick={desfazer}>
                Desfazer
              </Button>
            </Inline>
          ) : (
            <Button size="sm" variant="ghost" className="ml-5 h-7 w-fit px-2 text-[12px]" onClick={() => setDesfazendo(true)}>
              {agrupamento.acordo ? 'Desfazer acordo' : 'Desfazer agrupamento'}
            </Button>
          )}
        </Stack>
      )}
    </Stack>
  );
}
