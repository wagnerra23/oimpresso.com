/** Repetir e marcar como perdido na lista de orçamentos salvos (US-COMVIS-030), com a função ligada na empresa. */
import { useState } from 'react';
import { router } from '@inertiajs/react';

import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Badge } from '@/Components/ui/badge';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Inline, Stack } from '@/Components/layout';
import { quemAprovou, type Aprovacao } from './orcamentoSalvo';

export interface FuncoesDoOrcamento { repetir: boolean; opcoes?: boolean; perder: Record<string, string> | null; combinado?: boolean; aprovar?: string[]; empenhos?: { id: number; numero: string; contato_id: number; vale_ate?: string; saldo?: number }[]; preco_parecido?: boolean; ler_pedido?: boolean }
export interface CombinadoDoOrcamento { entregar_a: string | null; entregar_endereco: string | null; pedido_cliente: string | null; parcelas_dias?: string | null }
interface Repetido { id: number; numero: string; antes: string; depois: string }

/** "Empenho 2026NE001, saldo 5 m², até 31/03/2027": o que recusaria a aprovação aparece antes. */
const rotuloDoEmpenho = (e: NonNullable<FuncoesDoOrcamento['empenhos']>[number]) =>
  [`Empenho ${e.numero}`, e.saldo === undefined ? '' : `saldo ${e.saldo.toLocaleString('pt-BR', { maximumFractionDigits: 3 })} m²`, e.vale_ate ? `até ${e.vale_ate.split('-').reverse().join('/')}` : ''].filter(Boolean).join(', ');
const brl = (v: string) => Number(v).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

async function enviar(url: string, corpo: unknown, metodo = 'POST'): Promise<unknown> {
  const csrf = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
  const res = await fetch(url, {
    method: metodo,
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
    body: JSON.stringify(corpo),
  });
  const data = await res.json().catch(() => null);
  if (!res.ok) throw new Error(data?.message || `Não deu certo agora (erro ${res.status}).`);
  return data;
}

/** Qual empenho este orçamento gasta. Ao lado de "Aprovar" (`avisa`), diz que o cliente tem saldo quando nenhum foi escolhido: aprovado não volta atrás. */
export function EmpenhoDoCliente({ id, numero, empenhos = [], clienteId, empenho, avisa = false }: { id: number; numero: string; empenhos?: FuncoesDoOrcamento['empenhos']; clienteId: number | null; empenho: number | null; avisa?: boolean }) {
  const [ocupado, setOcupado] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const doCliente = empenhos.filter((e) => e.contato_id === clienteId);
  if (doCliente.length === 0) return null;
  const mudar = async (v: string) => {
    setOcupado(true);
    setErro(null);
    try {
      await enviar(`/comunicacao-visual/api/orcamentos/${id}/empenho`, { empenho_id: v === 'nenhum' ? null : Number(v) }, 'PUT');
      router.reload({ only: ['recentes'] });
    } catch (e) { setErro(e instanceof Error ? e.message : 'Não deu certo agora.'); } finally { setOcupado(false); }
  };
  return (
    <Inline wrap gap={2} data-contract={avisa ? 'empenho-ao-aprovar' : undefined} className={avisa ? 'basis-full sm:justify-end' : undefined}>
      {avisa && empenho === null && <span className="text-xs text-warning-fg">{doCliente.length > 2 ? `Este cliente tem ${doCliente.length} empenhos.` : `Este cliente tem o ${doCliente.map((e) => rotuloDoEmpenho(e).replace(/^E/, 'e')).join(' e o ')}.`} Escolha qual vale, ou aprove sem empenho.</span>}
      <Select value={empenho === null ? 'nenhum' : String(empenho)} disabled={ocupado} onValueChange={(v) => void mudar(v)}>
        <SelectTrigger aria-label={`Empenho do ${numero}${avisa ? ', para aprovar' : ''}`} className="w-auto! max-w-full"><SelectValue /></SelectTrigger>
        <SelectContent><SelectItem value="nenhum">Sem empenho</SelectItem>{doCliente.map((e) => <SelectItem key={e.id} value={String(e.id)}>{rotuloDoEmpenho(e)}</SelectItem>)}</SelectContent>
      </Select>
      {erro && <span role="alert" className="basis-full text-xs text-destructive">{erro}</span>}
    </Inline>
  );
}

export function AcoesDoOrcamento({ id, numero, aberto, funcoes, combinado = null, faltam = [], aprovaram = [], clienteId = null, empenho = null, naTela = false }: {
  id: number; numero: string; aberto: boolean; funcoes: FuncoesDoOrcamento; combinado?: CombinadoDoOrcamento | null; faltam?: string[]; aprovaram?: Aprovacao[]; clienteId?: number | null; empenho?: number | null;
  /** É o orçamento aberto na calculadora: depois de perder, a tela reabre com o que ficou gravado. */
  naTela?: boolean;
}) {
  const [ocupado, setOcupado] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const [repetido, setRepetido] = useState<Repetido | null>(null);
  const [perdendo, setPerdendo] = useState(false);
  const [motivo, setMotivo] = useState('');
  const [opcao, setOpcao] = useState<string | null>(null);
  const [pedido, setPedido] = useState<{ entregar_a: string; entregar_endereco: string; pedido_cliente: string; parcelas_dias: string } | null>(null);

  const jaAprovei = aprovaram.some((a) => a.eu);

  async function agir(fn: () => Promise<void>) {
    setOcupado(true);
    setErro(null);
    try { await fn(); } catch (e) { setErro(e instanceof Error ? e.message : 'Não deu certo agora.'); } finally { setOcupado(false); }
  }

  return (
    <>
      {funcoes.repetir && (
        <Button type="button" variant="ghost" size="sm" disabled={ocupado}
          onClick={() => agir(async () => setRepetido((await enviar(`/comunicacao-visual/api/orcamentos/${id}/repetir`, {})) as Repetido))}>
          Repetir
        </Button>
      )}
      {aberto && funcoes.perder && <Button type="button" variant="ghost" size="sm" onClick={() => setPerdendo(true)}>Perdido</Button>}
      {aberto && funcoes.opcoes && opcao === null && <Button type="button" variant="ghost" size="sm" onClick={() => setOpcao('')}>Mais uma opção</Button>}
      {opcao !== null && (
        <Inline asChild wrap gap={2} className="basis-full">
          <form data-contract="nova-opcao" onSubmit={(e) => { e.preventDefault(); void agir(async () => { const r = (await enviar(`/comunicacao-visual/api/orcamentos/${id}/opcoes`, { nome: opcao })) as { id: number }; router.visit(`/comunicacao-visual?orcamento=${r.id}`); }); }}>
            <Input aria-label="Nome da opção" placeholder="Ex.: com iluminação" maxLength={60} className="w-56!" value={opcao} onChange={(e) => setOpcao(e.target.value)} />
            <Button type="submit" size="sm" disabled={ocupado || opcao.trim() === ''}>Criar opção</Button>
            <Button type="button" size="sm" variant="ghost" onClick={() => setOpcao(null)}>Voltar</Button>
            <span className="basis-full text-xs text-muted-foreground">Copia as peças com o preço de hoje. O valor da visita já paga vem descontado; outro desconto, não.</span>
          </form>
        </Inline>
      )}
      {faltam.length > 0 && (
        <Inline wrap gap={2} data-contract="aprovacoes" className="basis-full rounded-md bg-muted/40 px-3 py-1">
          <Badge variant="warning">Falta aprovar: {faltam.join(' e ')}</Badge>
          {aprovaram.length > 0 && <span className="text-xs text-muted-foreground">{quemAprovou(aprovaram)}</span>}
          {faltam.filter((p) => funcoes.aprovar?.includes(p)).map((papel) => (
            <Button key={papel} type="button" variant="outline" size="sm" disabled={ocupado || jaAprovei}
              onClick={() => agir(async () => { await enviar(`/comunicacao-visual/api/orcamentos/${id}/aprovacoes`, { papel }); router.reload({ only: ['recentes'] }); })}>
              Aprovar pelo {papel}
            </Button>
          ))}
          {jaAprovei && <span className="text-xs text-muted-foreground">A segunda aprovação é de outra pessoa.</span>}
        </Inline>
      )}
      {aberto && <EmpenhoDoCliente id={id} numero={numero} empenhos={funcoes.empenhos} clienteId={clienteId} empenho={empenho} />}
      {funcoes.combinado && combinado && (
        <Button type="button" variant="ghost" size="sm" onClick={() => setPedido({ entregar_a: combinado.entregar_a ?? '', entregar_endereco: combinado.entregar_endereco ?? '', pedido_cliente: combinado.pedido_cliente ?? '', parcelas_dias: (combinado.parcelas_dias ?? '').replace(/,/g, ', ') })}>Entrega e pedido</Button>
      )}
      {erro && !perdendo && !pedido && <span role="alert" className="basis-full text-xs text-destructive">{erro}</span>}

      <Dialog open={repetido !== null} onOpenChange={(v) => { if (!v) { setRepetido(null); router.reload({ only: ['recentes'] }); } }}>
        <DialogContent data-contract="orcamento-repetido">
          <DialogHeader>
            <DialogTitle>{repetido?.numero} criado</DialogTitle>
            <DialogDescription>Mesmas peças do {numero}, com o preço de hoje. O desconto antigo não veio.</DialogDescription>
          </DialogHeader>
          {repetido && (
            <dl className="space-y-1 rounded-lg border bg-muted/30 p-4 text-sm">
              <Inline justify="between"><dt className="text-muted-foreground">Antes</dt><dd className="tabular-nums">{brl(repetido.antes)}</dd></Inline>
              <Inline justify="between"><dt className="font-medium">Hoje</dt><dd className="font-medium tabular-nums">{brl(repetido.depois)}</dd></Inline>
            </dl>
          )}
          <DialogFooter>
            <Button type="button" onClick={() => repetido && router.visit(`/comunicacao-visual?orcamento=${repetido.id}`)}>Abrir para conferir</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog open={pedido !== null} onOpenChange={(v) => { if (!v) setPedido(null); }}>
        <DialogContent data-contract="orcamento-combinado">
          <DialogHeader>
            <DialogTitle>Entrega e pedido do {numero}</DialogTitle>
            <DialogDescription>Aparece no orçamento, na OS e na cobrança. O valor não muda; as parcelas dividem o que faltar pagar na entrega.</DialogDescription>
          </DialogHeader>
          {pedido && (
            <Stack asChild gap={3}>
              <form id={`cb-${id}`} onSubmit={(e) => { e.preventDefault(); void agir(async () => { await enviar(`/comunicacao-visual/api/orcamentos/${id}/combinado`, Object.fromEntries(Object.entries(pedido).map(([k, v]) => [k, v.trim() || null])), 'PUT'); setPedido(null); router.reload({ only: ['recentes'] }); }); }}>
                <Stack gap={1}><Label htmlFor={`ea-${id}`}>Entregar a (se não for quem compra)</Label><Input id={`ea-${id}`} maxLength={150} value={pedido.entregar_a} onChange={(e) => setPedido({ ...pedido, entregar_a: e.target.value })} /></Stack>
                <Stack gap={1}><Label htmlFor={`ee-${id}`}>Endereço da entrega</Label><Input id={`ee-${id}`} maxLength={255} value={pedido.entregar_endereco} onChange={(e) => setPedido({ ...pedido, entregar_endereco: e.target.value })} /></Stack>
                <Stack gap={1}><Label htmlFor={`pc-${id}`}>Número do pedido de compra do cliente</Label><Input id={`pc-${id}`} maxLength={60} value={pedido.pedido_cliente} onChange={(e) => setPedido({ ...pedido, pedido_cliente: e.target.value })} /></Stack>
                <Stack gap={1}><Label htmlFor={`pd-${id}`}>Parcelas do saldo, em dias</Label><Input id={`pd-${id}`} maxLength={60} placeholder="30, 60, 90" value={pedido.parcelas_dias} onChange={(e) => setPedido({ ...pedido, parcelas_dias: e.target.value })} /></Stack>
              </form>
            </Stack>
          )}
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setPedido(null)}>Voltar</Button>
            <Button type="submit" form={`cb-${id}`} disabled={ocupado}>Salvar</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog open={perdendo} onOpenChange={setPerdendo}>
        <DialogContent data-contract="orcamento-perdido">
          <DialogHeader>
            <DialogTitle>Por que o {numero} não fechou?</DialogTitle>
            <DialogDescription>O orçamento é encerrado e o link do cliente para de funcionar.</DialogDescription>
          </DialogHeader>
          <RadioGroup value={motivo} onValueChange={setMotivo}>
            <Stack gap={2}>
              {Object.entries(funcoes.perder ?? {}).map(([k, v]) => (
                <Inline key={k} gap={2}>
                  <RadioGroupItem id={`m-${id}-${k}`} value={k} />
                  <Label htmlFor={`m-${id}-${k}`}>{v}</Label>
                </Inline>
              ))}
            </Stack>
          </RadioGroup>
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setPerdendo(false)}>Voltar</Button>
            <Button type="button" disabled={ocupado || motivo === ''}
              onClick={() => agir(async () => { await enviar(`/comunicacao-visual/api/orcamentos/${id}/perder`, { motivo }); setPerdendo(false); if (naTela) router.visit(`/comunicacao-visual?orcamento=${id}`); else router.reload({ only: ['recentes'] }); })}>
              Marcar como perdido
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  );
}
