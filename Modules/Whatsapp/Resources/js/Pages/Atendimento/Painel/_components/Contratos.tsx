// Contratos de suporte: prazo próprio, horas do mês e o extrato do cliente (UC-CXU-59).
import { useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Escolher } from '../../CaixaUnificada/_components/Escolher';
import ConfirmarAcao, { type PedidoConfirmacao } from '@/Components/shared/ConfirmarAcao';
import { imprimir } from '../../CaixaUnificada/_components/imprimir';
import { duracao, horaCurta, pedir } from '../../CaixaUnificada/_components/pedir';

export interface Contrato { id: number; contact_id: number; cliente: string; nome: string | null; fim: string | null; usados: number; a_parte: number; saldo: number | null; minutos_por_mes: number | null; prazo_minutos: number | null }
interface Mes {
  cliente: string; mes: string;
  numeros: { abertos: number; resolvidos: number; primeira_resposta_s: number | null; prazo_cumprido_pct: number | null };
  contrato: { nome: string | null; usados: number; a_parte: number; saldo: number | null };
  atendimentos: { id: number; aberto_em: string; assunto: string | null; solucao: string | null }[];
  horas: { dia: string; minutos: number; a_parte: number; descricao: string | null }[];
}
const VAZIO = { contact_id: '', nome: '', horas_por_mes: '', prazo_minutos: '', inicio: '', fim: '' };

export default function Contratos({ lista }: { lista: Contrato[] }) {
  const [novo, setNovo] = useState<typeof VAZIO | null>(null);
  const [busca, setBusca] = useState('');
  const [achados, setAchados] = useState<{ id: number; name: string }[]>([]);
  const [mes, setMes] = useState<Mes | null>(null);
  const folha = useRef<HTMLDivElement>(null);
  const [pedido, setPedido] = useState<PedidoConfirmacao | null>(null);

  const procurar = () => pedir<{ contacts?: { id: number; name: string | null }[] }>(`${route('atendimento.inbox.contacts.search')}?q=${encodeURIComponent(busca)}`).then(r => setAchados((r.contacts ?? []).map(c => ({ id: c.id, name: c.name ?? 'Cliente encontrado' })))).catch((e: Error) => { toast.error(e.message); });
  const verMes = (c: Contrato) => pedir<Mes>(route('atendimento.painel.do_cliente', c.contact_id)).then(setMes).catch((e: Error) => { toast.error(e.message); });
  const salvar = () => novo && router.post(route('atendimento.painel.guardar_contrato'), { ...novo, horas_por_mes: novo.horas_por_mes || null, prazo_minutos: novo.prazo_minutos || null, fim: novo.fim || null },
    { preserveScroll: true, onSuccess: () => { setNovo(null); toast.success('Contrato salvo.'); }, onError: e => { toast.error(Object.values(e)[0] ?? 'Confira os campos.'); } });

  return (
    <Stack gap={3}>
      {lista.length > 0 && (
        <div className="overflow-x-auto"><table className="w-full text-sm max-sm:block sm:min-w-[40rem] [&_td]:pr-3 [&_th]:pr-3" data-testid="painel-contratos">
          <thead className="max-sm:sr-only"><tr className="text-left text-xs text-muted-foreground"><th className="py-1 font-medium">Cliente</th><th className="font-medium">Contrato</th><th className="font-medium">Usado no mês</th><th className="font-medium">Restam</th><th className="font-medium">À parte</th><th /></tr></thead>
          <tbody className="max-sm:block">{lista.map(c => (
            <tr key={c.id} className="border-t max-sm:grid max-sm:grid-cols-2 max-sm:gap-y-1 max-sm:py-2">
              <td className="max-sm:col-span-2 max-sm:font-medium sm:py-1.5">{c.cliente}</td><td className="max-sm:col-span-2 max-sm:text-muted-foreground">{c.nome}{c.prazo_minutos ? ` · responde em ${duracao(c.prazo_minutos * 60)}` : ''}</td><td className="max-sm:before:content-['Usado:_']">{duracao(c.usados * 60)}</td>
              <td className={`max-sm:before:content-['Saldo:_'] ${c.saldo !== null && c.saldo < 0 ? 'font-semibold text-destructive' : ''}`}>{c.saldo === null ? 'Sem limite' : c.saldo < 0 ? `Passou ${duracao(-c.saldo * 60)}` : duracao(c.saldo * 60)}</td><td className={c.a_parte ? "max-sm:col-span-2 max-sm:before:content-['À_parte:_']" : 'max-sm:hidden'}>{c.a_parte ? duracao(c.a_parte * 60) : '—'}</td>
              <td className="max-sm:col-span-2 sm:text-right"><Button size="sm" variant="ghost" className="max-sm:-ml-3" onClick={() => verMes(c)}>Ver o mês</Button><Button size="sm" variant="ghost" onClick={() => setPedido({ titulo: `Encerrar o contrato de ${c.cliente}?`, descricao: 'As horas já anotadas ficam no histórico. O prazo próprio deixa de valer.', rotuloConfirmar: 'Encerrar contrato', perigo: true, onConfirmar: () => router.delete(route('atendimento.painel.encerrar_contrato', c.id), { preserveScroll: true }) })}>Encerrar</Button></td>
            </tr>
          ))}</tbody>
        </table></div>
      )}
      {mes && (
        <div ref={folha} className="rounded-md border p-3 text-sm" data-testid="painel-mes-do-cliente">
          <Inline justify="between" align="center"><b className="font-semibold">{mes.cliente} · {mes.mes}</b><Inline gap={2}><Button size="sm" variant="outline" onClick={() => imprimir(folha.current, `${mes.cliente} · ${mes.mes}`)}>Imprimir</Button><Button size="sm" variant="ghost" onClick={() => setMes(null)}>Fechar</Button></Inline></Inline>
          <p>{mes.numeros.abertos} atendimentos, {mes.numeros.resolvidos} resolvidos. Primeira resposta em {duracao(mes.numeros.primeira_resposta_s)}{mes.numeros.prazo_cumprido_pct !== null ? `, ${mes.numeros.prazo_cumprido_pct.toLocaleString('pt-BR')}% no prazo` : ''}. Horas: {duracao(mes.contrato.usados * 60)} no contrato e {duracao(mes.contrato.a_parte * 60)} à parte.</p>
          <ul className="mt-2">{mes.atendimentos.map(a => <li key={a.id} className="border-t py-1">{horaCurta(a.aberto_em)} · {a.assunto ?? 'Sem assunto'}{a.solucao ? `: ${a.solucao}` : ''}</li>)}</ul>
          {mes.horas.length > 0 && <ul className="mt-2 text-muted-foreground">{mes.horas.map((h, i) => <li key={i}>{h.dia.split('-').reverse().join('/')} · {duracao(h.minutos * 60)}{h.a_parte ? ' à parte' : ''}{h.descricao ? ` · ${h.descricao}` : ''}</li>)}</ul>}
        </div>
      )}
      {novo === null ? <Button variant="outline" className="self-start" onClick={() => setNovo(VAZIO)}>Novo contrato</Button> : (
        <Stack gap={2} className="rounded-md border p-3">
          <Inline gap={2} wrap>
            <div className="w-full sm:w-64"><Input value={busca} onChange={e => setBusca(e.target.value)} onKeyDown={e => { if (e.key === 'Enter') { e.preventDefault(); procurar(); } }} placeholder="Nome do cliente e Enter" aria-label="Procurar cliente" /></div>
            {achados.length > 0 && <Escolher className="w-full sm:w-64" valor={novo.contact_id} onMudar={v => setNovo({ ...novo, contact_id: v })} vazio="Escolha o cliente" rotulo="Cliente" opcoes={achados.map(a => ({ id: a.id, nome: a.name }))} />}
          </Inline>
          <Inline gap={2} wrap align="end">
            <div className="w-44"><Input value={novo.nome} onChange={e => setNovo({ ...novo, nome: e.target.value })} placeholder="Nome do contrato" aria-label="Nome do contrato" /></div>
            <div className="w-32"><Input type="number" min={0} value={novo.horas_por_mes} onChange={e => setNovo({ ...novo, horas_por_mes: e.target.value })} placeholder="Horas por mês" aria-label="Horas por mês" /></div>
            <div className="w-40"><Input type="number" min={1} value={novo.prazo_minutos} onChange={e => setNovo({ ...novo, prazo_minutos: e.target.value })} placeholder="Responder em (min)" aria-label="Responder em minutos" /></div>
            <Stack gap={1}><Label htmlFor="contrato-inicio" className="text-xs text-muted-foreground">Início</Label><Input id="contrato-inicio" type="date" value={novo.inicio} onChange={e => setNovo({ ...novo, inicio: e.target.value })} /></Stack>
            <Stack gap={1}><Label htmlFor="contrato-fim" className="text-xs text-muted-foreground">Fim, se tiver</Label><Input id="contrato-fim" type="date" value={novo.fim} onChange={e => setNovo({ ...novo, fim: e.target.value })} /></Stack>
          </Inline>
          <Inline gap={2}><Button onClick={salvar} disabled={!novo.contact_id || !novo.nome || !novo.inicio}>Salvar</Button><Button variant="ghost" onClick={() => setNovo(null)}>Cancelar</Button></Inline>
        </Stack>
      )}
      <ConfirmarAcao pedido={pedido} onFechar={() => setPedido(null)} />
    </Stack>
  );
}
