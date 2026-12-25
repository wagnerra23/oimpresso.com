// Fiscal/Rascunhos — Notas a transmitir (/fiscal/rascunhos), UC-VLOJ-658, 659 e 666.
// A condicional e a transferência entre lojas preparam; aqui a pessoa confere e transmite, uma por uma. Nada sai sozinho.
import { Inline, Stack } from '@/Components/layout';
import EmptyState from '@/Components/shared/EmptyState';
import StatusBadge from '@/Components/shared/StatusBadge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Label } from '@/Components/ui/label';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import AppShellV2 from '@/Layouts/AppShellV2';
import { enviarJson } from '@/Lib/enviarJson';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';

import FxShell from './_components/FxShell';
import { btnProps } from './_lib/botao-fiscal';
import '../../../css/fiscal-cockpit.css';

export interface Rascunho { id: number; titulo: string; tipo: string; cfop: string | null; valor: number; pendencias: string[]; criado_em: string }
export interface NotaAberta {
  id: number; titulo: string; natureza: string; cfop: string | null; destinatario: string; valor: number; icms: number; texto: string; pendencias: string[]; avisos: string[];
  podeLevarCredito: boolean; levarCredito: boolean; itens: { nome: string; sku: string; ncm: string; quantidade: number; unitario: number; total: number; icms: number }[];
}
interface Props { rascunhos: Rascunho[]; podeTransmitir: boolean }

const TIPO: Record<string, string> = {
  demonstracao: 'Remessa para demonstração', retorno_demonstracao: 'Retorno de demonstração', retorno_simbolico: 'Entrada simbólica de demonstração', transferencia: 'Transferência entre lojas',
};
const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const qtd = (v: number) => v.toLocaleString('pt-BR', { maximumFractionDigits: 4 });
const dia = (iso: string) => iso.split('-').reverse().join('/');
const cfop = (c: string | null) => (c ?? '—').replace(/^(\d)(\d{3})$/, '$1.$2');

export default function Rascunhos({ rascunhos, podeTransmitir }: Props) {
  const [nota, setNota] = useState<NotaAberta | null>(null);
  const [confirmando, setConfirmando] = useState(false);
  const [ocupado, setOcupado] = useState(false);
  const [erro, setErro] = useState('');
  const [aviso, setAviso] = useState('');

  async function abrir(id: number) {
    setErro(''); setAviso(''); setConfirmando(false);
    try {
      const r = await fetch(`/fiscal/rascunhos/${id}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
      if (!r.ok) throw new Error(String(r.status));
      setNota(await r.json() as NotaAberta);
    } catch {
      setErro('Não deu para abrir a nota. Recarregue a página e tente de novo.');
    }
  }

  async function agir<T>(acao: string, corpo: Record<string, unknown>, feito: (d: T) => void) {
    if (!nota) return;
    setOcupado(true); setErro('');
    const r = await enviarJson<T>(`/fiscal/rascunhos/${nota.id}/${acao}`, corpo);
    setOcupado(false); setConfirmando(false);
    if (!r.ok) { setErro(Object.values(r.erros)[0] ?? 'Não deu certo. Tente de novo.'); return; }
    feito(r.dados);
  }
  const sairDaLista = (texto: string) => { setNota(null); setAviso(texto); router.reload({ only: ['rascunhos'] }); };

  return (
    <>
      <Head title="Fiscal · Notas a transmitir" />
      <FxShell route="rascunhos" title="Notas a transmitir" crumb="Condicional e transferência entre lojas" env="rascunho: nada vai à SEFAZ sem o seu clique" envTone="warn">
        {aviso && <p role="status" className="mb-3">{aviso}</p>}
        {erro && !nota && <p role="alert" className="mb-3 text-destructive">{erro}</p>}
        {rascunhos.length === 0
          ? <EmptyState title="Nenhuma nota esperando" description="A condicional e a transferência entre CNPJs preparam a nota quando a peça sai." />
          : (
            <div className="fx-table" data-contract="lista-rascunhos"><table>
              <thead><tr><th>Nota</th><th>CFOP</th><th>Valor</th><th>Situação</th><th><span className="sr-only">Abrir</span></th></tr></thead>
              <tbody>{rascunhos.map((r) => (
                <tr key={r.id}>
                  <td><b>{r.titulo}</b><div><small>{TIPO[r.tipo] ?? r.tipo}, {dia(r.criado_em)}</small></div></td>
                  <td className="fx-mono">{cfop(r.cfop)}</td>
                  <td className="fx-mono">{brl(r.valor)}</td>
                  <td><StatusBadge kind="fiscal-rascunho" value={r.pendencias.length > 0 ? 'falta' : 'pronta'} label={r.pendencias.length > 0 ? 'Falta completar' : 'Pronta para conferir'} tone={r.pendencias.length > 0 ? 'warning' : 'info'} /></td>
                  <td><Button type="button" {...btnProps()} aria-label={`Conferir ${r.titulo}`} onClick={() => void abrir(r.id)}>Conferir</Button></td>
                </tr>))}</tbody>
            </table></div>
          )}
      </FxShell>

      <Sheet open={nota !== null} onOpenChange={(a) => { if (!a) setNota(null); }}>
        <SheetContent side="right" className="w-full overflow-y-auto sm:max-w-xl">
          {nota && (
            <>
              <SheetHeader><SheetTitle>{nota.titulo}</SheetTitle><SheetDescription>{nota.natureza || 'Nota ainda incompleta'}, CFOP {cfop(nota.cfop)}{nota.destinatario ? `, para ${nota.destinatario}` : ''}</SheetDescription></SheetHeader>
              <Stack gap={4} align="stretch" className="px-4">
                {nota.pendencias.length > 0 && (
                  <Stack gap={1} align="stretch" role="group" aria-label="Falta resolver">
                    <h3 className="text-sm font-semibold">Falta resolver</h3>
                    <ul className="list-disc pl-4 text-sm">{nota.pendencias.map((p) => <li key={p}>{p}</li>)}</ul>
                  </Stack>
                )}
                <div className="overflow-x-auto">
                  <table className="w-full text-sm">
                    <caption className="sr-only">Itens da nota</caption>
                    <thead className="text-xs text-muted-foreground"><tr><th className="py-1 text-left">Peça</th><th className="py-1 text-right">Qtd.</th><th className="py-1 text-right">Unitário</th><th className="py-1 text-right">Total</th></tr></thead>
                    <tbody>{nota.itens.map((i, n) => (
                      <tr key={n} className="border-t"><td className="py-1">{i.nome}<span className="block text-xs text-muted-foreground">{i.sku}, NCM {i.ncm}</span></td>
                        <td className="py-1 text-right font-mono">{qtd(i.quantidade)}</td><td className="py-1 text-right font-mono">{brl(i.unitario)}</td><td className="py-1 text-right font-mono">{brl(i.total)}</td></tr>))}</tbody>
                    <tfoot><tr className="border-t font-semibold"><td className="py-1" colSpan={3}>Total da nota</td><td className="py-1 text-right font-mono">{brl(nota.valor)}</td></tr>
                      <tr className="text-xs text-muted-foreground"><td colSpan={3}>ICMS destacado</td><td className="text-right font-mono">{brl(nota.icms)}</td></tr></tfoot>
                  </table>
                </div>
                {nota.podeLevarCredito && podeTransmitir && (
                  <Inline gap={2} align="center">
                    <Checkbox id="levar-credito" checked={nota.levarCredito} disabled={ocupado} onCheckedChange={(v) => void agir<NotaAberta>('credito', { levar: v === true }, setNota)} />
                    <Label htmlFor="levar-credito">Levar o crédito do ICMS para a outra loja</Label>
                  </Inline>
                )}
                {nota.texto && <p className="text-xs text-muted-foreground">{nota.texto}</p>}
                {nota.avisos.length > 0 && (
                  <Stack gap={1} align="stretch" role="group" aria-label="Para o contador">
                    <h3 className="text-sm font-semibold">Antes de transmitir</h3>
                    <ul className="list-disc pl-4 text-sm text-muted-foreground">{nota.avisos.map((a) => <li key={a}>{a}</li>)}</ul>
                  </Stack>
                )}
                {confirmando && <p className="text-sm">Vai para a SEFAZ agora, com valor fiscal. Depois, só cancelando a nota.</p>}
                {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
              </Stack>
              <SheetFooter>
                <Button type="button" variant="outline" onClick={() => (confirmando ? setConfirmando(false) : setNota(null))}>Voltar</Button>
                {podeTransmitir && !confirmando && <Button type="button" variant="ghost" disabled={ocupado} onClick={() => void agir('descartar', {}, () => sairDaLista('Rascunho descartado. Dá para preparar de novo na tela da loja.'))}>Descartar</Button>}
                {podeTransmitir && (confirmando
                  ? <Button type="button" disabled={ocupado} onClick={() => void agir<{ numero: number; status: string }>('transmitir', {}, (d) => sairDaLista(`Nota ${d.numero} ${d.status === 'contingencia' ? 'emitida em contingência' : 'autorizada'}.`))}>{ocupado ? 'Transmitindo…' : 'Confirmar e transmitir'}</Button>
                  : <Button type="button" disabled={ocupado || nota.pendencias.length > 0} onClick={() => { setErro(''); setConfirmando(true); }}>Transmitir</Button>)}
              </SheetFooter>
            </>
          )}
        </SheetContent>
      </Sheet>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
Rascunhos.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
