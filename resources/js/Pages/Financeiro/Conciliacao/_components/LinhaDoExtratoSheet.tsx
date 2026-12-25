// LinhaDoExtratoSheet — US-FIN-099: o que fazer com uma linha do extrato, nas empresas que ligaram a função.
//   contas  = escolher uma ou mais contas em aberto que esta linha paga; o servidor dá a baixa em todas.
//   lancar  = criar o lançamento que faltava (tarifa, juros do banco, rendimento), já pago.
// A soma na tela é só conferência, em centavos inteiros: quem valida e grava é o servidor.

import { router, useForm } from '@inertiajs/react';
import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Inline, Stack } from '@/Components/layout';
import { brl } from '@/Pages/Financeiro/Cobranca/_lib/cobranca-shared';
import { somar } from '@/Pages/Financeiro/Unificado/_lib/moeda';
import { CampoMoeda } from '@/Pages/Financeiro/Unificado/_components/CampoMoeda';
import { FinCampo } from '@/Pages/Financeiro/Unificado/_components/FinCampo';
import { PlanoContaCombobox, type PlanoConta } from '@/Pages/Financeiro/Unificado/_components/PlanoContaCombobox';

export interface ContaAberta { id: number; numero: string | null; descricao: string | null; aberto: number; vencimento: string | null }

interface Linha { id: number; origem: 'ofx' | 'api'; descricao: string; valor: number; data_movimento: string; titulo_id: number | null }

const dia = (iso: string | null) => (iso ? iso.slice(0, 10).split('-').reverse().join('/') : 'sem data');

export function LinhaDoExtratoSheet({ linha, modo, abertos, planos, onClose }: {
  linha: Linha; modo: 'contas' | 'lancar'; abertos?: ContaAberta[]; planos?: PlanoConta[]; onClose: () => void;
}) {
  const entrou = linha.valor > 0;
  const total = Math.abs(linha.valor);

  useEffect(() => {
    router.reload({ only: [modo === 'contas' ? 'abertos' : 'planosConta'], data: { lado: entrou ? 'receber' : 'pagar' } });
  }, [linha.id, modo, entrou]);

  return (
    <Sheet open onOpenChange={(o) => !o && onClose()}>
      <SheetContent side="right" className="w-[500px] sm:max-w-[500px] gap-0 p-0">
        <SheetHeader className="border-b border-border px-5 pt-5 pb-3 pr-12">
          <SheetTitle>{modo === 'contas' ? 'Escolher as contas desta linha' : 'Lançar esta linha'}</SheetTitle>
          <SheetDescription>{dia(linha.data_movimento)} · {linha.descricao} · {entrou ? 'entrou' : 'saiu'} {brl(total)}</SheetDescription>
        </SheetHeader>
        {modo === 'contas'
          ? <EscolherContas linha={linha} total={total} abertos={abertos} onClose={onClose} />
          : <Lancar linha={linha} entrou={entrou} planos={planos ?? []} onClose={onClose} />}
      </SheetContent>
    </Sheet>
  );
}

function EscolherContas({ linha, total, abertos, onClose }: { linha: Linha; total: number; abertos?: ContaAberta[]; onClose: () => void }) {
  const [busca, setBusca] = useState('');
  const [partes, setPartes] = useState<Record<number, number>>({});
  const [enviando, setEnviando] = useState(false);
  const escolhidas = Object.entries(partes).map(([id, valor]) => ({ titulo_id: Number(id), valor }));
  const falta = somar(total, ...escolhidas.map((p) => -p.valor));
  const lista = useMemo(() => {
    const t = busca.trim().toLowerCase();
    return (abertos ?? []).filter((c) => !t || `${c.numero ?? ''} ${c.descricao ?? ''}`.toLowerCase().includes(t));
  }, [abertos, busca]);

  const marcar = (c: ContaAberta) => setPartes((p) => {
    const { [c.id]: jaTinha, ...resto } = p;
    // Marcar sugere o que falta da linha, até o valor em aberto da conta; a pessoa pode mudar.
    return jaTinha !== undefined ? resto : { ...p, [c.id]: Math.min(c.aberto, Math.max(0, falta)) };
  });
  // Uma conta só: o servidor resolve o valor sozinho, inclusive juros quando entrou a mais.
  const uma = escolhidas.length === 1;
  const pronto = uma || (escolhidas.length > 1 && falta === 0 && escolhidas.every((p) => p.valor > 0));

  const enviar = (e: FormEvent) => {
    e.preventDefault();
    setEnviando(true);
    router.post(`/financeiro/conciliacao/${linha.id}/match`,
      { origem: linha.origem, titulos: uma ? [{ titulo_id: escolhidas[0]!.titulo_id }] : escolhidas },
      { preserveScroll: true, onSuccess: onClose, onFinish: () => setEnviando(false) });
  };

  return (
    <Stack asChild gap={0} className="min-h-0 flex-1">
      <form onSubmit={enviar}>
        <Stack gap={3} className="flex-1 overflow-y-auto p-5 text-[13px]">
          <Input value={busca} onChange={(e) => setBusca(e.target.value)} placeholder="Buscar por nome ou número" aria-label="Buscar conta em aberto" />
          {abertos === undefined && <p role="status" className="m-0 text-muted-foreground">Carregando as contas em aberto…</p>}
          {abertos !== undefined && lista.length === 0 && <p className="m-0 text-muted-foreground">Nenhuma conta em aberto encontrada.</p>}
          {lista.map((c) => (
            <Stack key={c.id} gap={2} className="border-b border-border pb-2">
              <Inline asChild gap={2} className="cursor-pointer">
              <label htmlFor={`cta-${c.id}`}>
                <Checkbox id={`cta-${c.id}`} checked={partes[c.id] !== undefined} onCheckedChange={() => marcar(c)} />
                <span className="flex-1">
                  {c.descricao ?? 'Sem nome'}
                  <span className="block text-[11px] text-muted-foreground">{c.numero} · vence {dia(c.vencimento)}</span>
                </span>
                <span className="tabular-nums">{brl(c.aberto)}</span>
              </label>
              </Inline>
              {partes[c.id] !== undefined && !uma && (
                <CampoMoeda id={`cta-valor-${c.id}`} label="Quanto desta linha paga esta conta" valor={partes[c.id]!} onChange={(v) => setPartes((p) => ({ ...p, [c.id]: v }))} />
              )}
            </Stack>
          ))}
        </Stack>
        <Inline gap={2} justify="between" className="border-t border-border px-5 py-3">
          <span role="status" className={`text-[12px] ${escolhidas.length > 1 && falta !== 0 ? 'text-warning-fg' : 'text-muted-foreground'}`}>
            {escolhidas.length === 0 ? 'Marque uma ou mais contas.' : uma ? '1 conta escolhida' : falta === 0 ? `${escolhidas.length} contas, soma certa` : falta > 0 ? `Faltam ${brl(falta)}` : `Passou ${brl(-falta)}`}
          </span>
          <Button type="submit" disabled={!pronto || enviando}>{enviando ? 'Salvando…' : 'Conciliar e dar baixa'}</Button>
        </Inline>
      </form>
    </Stack>
  );
}

function Lancar({ linha, entrou, planos, onClose }: { linha: Linha; entrou: boolean; planos: PlanoConta[]; onClose: () => void }) {
  const form = useForm({ origem: linha.origem, descricao: linha.descricao, plano_conta_id: null as number | null });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/financeiro/conciliacao/${linha.id}/lancar`, { preserveScroll: true, onSuccess: onClose });
  };

  return (
    <Stack asChild gap={4} className="p-5 text-[13px]">
      <form onSubmit={enviar}>
        <p className="m-0">Cria {entrou ? 'uma receita já recebida' : 'uma despesa já paga'} de {brl(Math.abs(linha.valor))}, no dia {dia(linha.data_movimento)}. Reabrir a linha desfaz.</p>
        <FinCampo id="lc-desc" label="Descrição" required error={form.errors.descricao}>
          <Input id="lc-desc" value={form.data.descricao} maxLength={255} onChange={(e) => form.setData('descricao', e.target.value)} />
        </FinCampo>
        <FinCampo id="lc-plano" label="Plano de contas" error={form.errors.plano_conta_id}>
          <PlanoContaCombobox id="lc-plano" planos={planos} kind={entrou ? 'receivable' : 'payable'} value={form.data.plano_conta_id}
            onChange={(id) => form.setData('plano_conta_id', id)} placeholder={entrou ? 'Receita' : 'Despesa ou custo'} />
        </FinCampo>
        <Inline gap={2} justify="end">
          <Button type="button" variant="outline" onClick={onClose}>Voltar</Button>
          <Button type="submit" disabled={form.processing || form.data.descricao.trim() === ''}>{form.processing ? 'Salvando…' : 'Lançar'}</Button>
        </Inline>
      </form>
    </Stack>
  );
}
