// FinRenegociarSheet — trocar parcelas em aberto de uma cliente por parcelas novas (chave `crediario`).
//
// REGRA MESTRE — VALOR: a tela mostra a conta em centavos; quem decide e grava é RenegociacaoDeTitulos no servidor:
//   parcelas novas = saldo antigo + juros − desconto − entrada
import { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { hojeLocal } from '@/Lib/datetime-br';
import { dividirComSobraNaUltima, centavosParaCampo, somarMeses } from '@/Pages/Sells/_components/crediario';
import { FORMA_PAGAMENTO_OPCOES } from '../_lib/forma-pagamento';
import { calcularAcrescimo, centavos, type RegraDeAcrescimo } from '../_lib/acrescimo';

export interface ParcelaParaRenegociar {
  id: number;
  numero: string | null;
  kind: 'receivable' | 'payable';
  contraparte: string;
  cliente_id?: number | null;
  valor_aberto: number;
  vencimento: string;
  acrescimo_pago_ate?: string | null;
}

interface Props {
  open: boolean;
  onClose: () => void;
  onFeito: () => void;
  selecionadas: ParcelaParaRenegociar[];
  contas: { id: number; nome: string }[];
  podeDarDesconto: boolean;
  acrescimo?: RegraDeAcrescimo | null;
}

const brl = (c: number) => (c / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

export function FinRenegociarSheet({ open, onClose, onFeito, selecionadas, contas, podeDarDesconto, acrescimo = null }: Props) {
  const hoje = hojeLocal();
  const saldo = selecionadas.reduce((s, p) => s + centavos(p.valor_aberto), 0);
  // Multa e juros da loja até hoje entram como sugestão; a pessoa muda.
  const sugerido = acrescimo
    ? selecionadas.reduce((s, p) => {
        const a = calcularAcrescimo(centavos(p.valor_aberto), p.vencimento, hoje, acrescimo, p.acrescimo_pago_ate);
        return s + a.multa + a.juros;
      }, 0)
    : 0;

  const vazio = { juros: sugerido / 100, desconto: 0, entrada: 0, parcelas: 3, primeiro: somarMeses(hoje, 1), conta: String(contas[0]?.id ?? ''), meio: 'dinheiro' };
  const [f, setF] = useState(vazio);
  const [erro, setErro] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);
  useEffect(() => {
    if (open) {
      setF(vazio);
      setErro(null);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps -- recomeça a cada abertura
  }, [open]);

  const aParcelar = saldo + centavos(f.juros) - centavos(f.desconto) - centavos(f.entrada);
  const n = Math.min(48, Math.max(1, Math.floor(f.parcelas) || 1));
  const novas = aParcelar >= n ? dividirComSobraNaUltima(aParcelar, n) : [];
  const aviso =
    selecionadas.length === 0 || selecionadas.some((p) => p.kind !== 'receivable' || p.valor_aberto <= 0.005)
      ? 'Escolha só contas a receber em aberto.'
      : new Set(selecionadas.map((p) => p.cliente_id ?? p.contraparte)).size > 1
        ? 'As parcelas são de clientes diferentes.'
        : novas.length === 0
          ? 'Com esses valores não sobra o que parcelar.'
          : null;

  const confirmar = () => {
    setErro(null);
    router.post(
      '/financeiro/unificado/renegociar',
      {
        ids: selecionadas.map((p) => p.id),
        acrescimo: centavosParaCampo(centavos(f.juros)),
        desconto: centavosParaCampo(centavos(f.desconto)),
        entrada: centavosParaCampo(centavos(f.entrada)),
        parcelas: n,
        primeiro: f.primeiro,
        conta_bancaria_id: f.conta ? Number(f.conta) : null,
        meio_pagamento: f.meio,
      },
      {
        preserveScroll: true,
        onStart: () => setEnviando(true),
        onFinish: () => setEnviando(false),
        onSuccess: onFeito,
        onError: (e) => setErro(Object.values(e)[0] ?? 'Não foi possível renegociar. Tente de novo.'),
      },
    );
  };

  return (
    <Sheet open={open} onOpenChange={(o) => !o && onClose()}>
      <SheetContent side="right" className="w-[460px] gap-0 overflow-y-auto sm:max-w-[460px]" data-contract="renegociar-sheet">
        <SheetHeader>
          <SheetTitle>Renegociar parcelas</SheetTitle>
          <SheetDescription>
            {(selecionadas[0]?.contraparte ?? '').replace(/ · #V-\d+$/, '')} · {selecionadas.length} {selecionadas.length === 1 ? 'parcela' : 'parcelas'}, saldo {brl(saldo)}
          </SheetDescription>
        </SheetHeader>
        <Stack gap={4} className="p-4 text-sm">
          <Grid fit="xs" gap={3}>
            <Stack gap={1}>
              <Label htmlFor="rn-juros">Juros</Label>
              <NumericInputPtBR id="rn-juros" value={f.juros} onChange={(v) => setF({ ...f, juros: Math.max(0, v) })} />
            </Stack>
            {podeDarDesconto && (
              <Stack gap={1}>
                <Label htmlFor="rn-desconto">Desconto</Label>
                <NumericInputPtBR id="rn-desconto" value={f.desconto} onChange={(v) => setF({ ...f, desconto: Math.max(0, v) })} />
              </Stack>
            )}
            <Stack gap={1}>
              <Label htmlFor="rn-entrada">Entrada recebida hoje</Label>
              <NumericInputPtBR id="rn-entrada" value={f.entrada} onChange={(v) => setF({ ...f, entrada: Math.max(0, v) })} />
            </Stack>
          </Grid>
          {f.entrada > 0 && (
            <Grid fit="sm" gap={3}>
              <Stack gap={1}>
                <Label htmlFor="rn-conta">Conta que recebeu a entrada</Label>
                <Select value={f.conta} onValueChange={(v) => setF({ ...f, conta: v })}>
                  <SelectTrigger id="rn-conta">
                    <SelectValue placeholder="Escolha a conta" />
                  </SelectTrigger>
                  <SelectContent>
                    {contas.map((c) => (
                      <SelectItem key={c.id} value={String(c.id)}>
                        {c.nome}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="rn-meio">Forma da entrada</Label>
                <Select value={f.meio} onValueChange={(v) => setF({ ...f, meio: v })}>
                  <SelectTrigger id="rn-meio">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {FORMA_PAGAMENTO_OPCOES.map((o) => (
                      <SelectItem key={o.value} value={o.value}>
                        {o.label}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </Stack>
            </Grid>
          )}
          <Grid fit="sm" gap={3}>
            <Stack gap={1}>
              <Label htmlFor="rn-parcelas">Número de parcelas</Label>
              <Input id="rn-parcelas" type="number" min={1} max={48} value={f.parcelas || ''} onChange={(e) => setF({ ...f, parcelas: Number(e.target.value) || 0 })} />
            </Stack>
            <Stack gap={1}>
              <Label htmlFor="rn-primeiro">Primeiro vencimento</Label>
              <Input id="rn-primeiro" type="date" min={hoje} value={f.primeiro} onChange={(e) => setF({ ...f, primeiro: e.target.value })} />
            </Stack>
          </Grid>
          <p data-contract="renegociar-conta" className="text-muted-foreground">
            {brl(saldo)} + {brl(centavos(f.juros))} de juros − {brl(centavos(f.desconto))} de desconto − {brl(centavos(f.entrada))} de entrada ={' '}
            <strong className="text-foreground">{brl(aParcelar)}</strong>
          </p>
          {f.primeiro && novas.length > 0 && (
            <ul aria-label="Parcelas novas">
              {novas.map((c, i) => (
                <li key={i}>
                  <Inline justify="between" gap={3} className="border-b border-border py-1">
                    <span>
                      {i + 1} de {n} · {somarMeses(f.primeiro, i).split('-').reverse().join('/')}
                    </span>
                    <span className="tabular-nums">{brl(c)}</span>
                  </Inline>
                </li>
              ))}
            </ul>
          )}
          {(aviso ?? erro) && (
            <p role="alert" className="text-destructive-fg">
              {aviso ?? erro}
            </p>
          )}
          <Inline gap={2}>
            <Button disabled={aviso !== null || !f.primeiro || enviando} onClick={confirmar}>
              {enviando ? 'Salvando…' : 'Fazer o acordo'}
            </Button>
            <Button variant="outline" onClick={onClose}>
              Voltar
            </Button>
          </Inline>
        </Stack>
      </SheetContent>
    </Sheet>
  );
}
