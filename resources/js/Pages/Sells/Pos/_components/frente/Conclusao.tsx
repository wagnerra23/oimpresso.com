// A venda saiu: troco grande, situação da nota, imprimir e a próxima. Bipar a próxima peça já fecha esta tela.
import { Check } from 'lucide-react';
import { useState } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { useNfceStatus } from '@/Hooks/useNfceStatus';
import { printSaleReceipt } from '@/Lib/printSaleReceipt';
import { deCentavos } from './carrinho';
import { brl } from '../pos';

export interface VendaSalva { id: number; numero: string; total: number; orcamento: boolean; link: string }
export interface Concluida { venda: VendaSalva | null; /** Centavos. */ troco: number; texto: string; telefone: string; guardada?: boolean; total: number }

export default function Conclusao({ c, podeImprimir, onNova }: { c: Concluida; podeImprimir: boolean; onNova: () => void }) {
  const [erro, setErro] = useState('');
  const v = c.venda;
  const fone = c.telefone.replace(/\D/g, '');
  const nome = v?.orcamento ? 'Orçamento' : 'Venda';
  const zap = v && v.link ? `https://wa.me/${fone.length >= 10 ? (fone.length <= 11 ? `55${fone}` : fone) : ''}?text=${encodeURIComponent(`${v.orcamento ? 'Seu orçamento' : 'Sua compra'} ${v.numero}: ${v.link}`)}` : null;
  return (
    <Inline gap={0} align="stretch" asChild><section aria-label="Venda concluída" className="min-h-0 min-w-0 flex-1 overflow-y-auto">
      <Stack gap={4} align="stretch" justify="center" className="mx-auto w-full max-w-lg p-6 text-center">
        <span aria-hidden="true" className="mx-auto grid place-items-center size-18 rounded-full bg-success-soft text-success-fg"><Check className="size-9" strokeWidth={2.5} /></span>
        <h2 className="text-2xl font-semibold">{c.guardada ? 'Venda guardada neste computador' : v ? `${nome} ${v.numero} ${v.orcamento ? 'salvo' : 'concluída'}` : 'Venda concluída'}</h2>
        {c.troco > 0 && <div className="rounded-lg bg-success-soft p-5 text-success-fg"><span>Troco</span><strong data-testid="troco" className="block text-6xl leading-tight font-bold tracking-tight tabular-nums sm:text-7xl">{deCentavos(c.troco)}</strong></div>}
        <p className="text-muted-foreground">{brl.format(v?.total ?? c.total / 100)}{c.texto && ` · ${c.texto}`}</p>
        {c.guardada ? <p role="status">Ela é enviada sozinha quando a internet voltar.</p> : v && !v.orcamento && <SituacaoDaNota venda={v.id} />}
        {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        <Inline gap={2} align="stretch" wrap>
          {v && podeImprimir && <Button type="button" variant="outline" className="h-14 flex-1" onClick={() => { setErro(''); void printSaleReceipt({ printUrl: `/sells/${v.id}/print`, invoiceNo: v.numero }).catch(() => setErro('Não deu para imprimir. Tente de novo.')); }}>Imprimir</Button>}
          {zap && <Button asChild variant="outline" className="h-14 flex-1"><a href={zap} target="_blank" rel="noopener noreferrer">WhatsApp</a></Button>}
          <Button type="button" autoFocus className="h-14 flex-[2] basis-full text-base sm:basis-auto" onClick={onNova}>Nova venda</Button>
        </Inline>
        <p className="hidden text-sm text-muted-foreground lg:block">Ou bipe a próxima peça: a venda nova começa sozinha.</p>
      </Stack>
    </section></Inline>
  );
}

function SituacaoDaNota({ venda }: { venda: number }) {
  const { data, isPolling, hasGivenUp } = useNfceStatus(venda, { maxPolls: 15 });
  const s = data?.status ?? null;
  const texto = s === 'autorizada' ? 'NFC-e autorizada'
    : s === 'rejeitada' || s === 'denegada' ? `NFC-e recusada${data?.motivo ? `: ${data.motivo}` : ''}`
      : s === 'pendente' ? 'Emitindo a NFC-e…'
        : isPolling && !hasGivenUp ? 'Conferindo a nota…' : 'Nenhuma nota emitida ainda. Emita pela lista de vendas, se precisar.';
  return (
    <Inline justify="center" asChild><p role="status" className="font-medium">
      <span aria-hidden="true" className={`size-2 rounded-full ${s === 'autorizada' ? 'bg-success' : s === 'rejeitada' || s === 'denegada' ? 'bg-destructive' : 'bg-muted-foreground'}`} />{texto}
    </p></Inline>
  );
}
