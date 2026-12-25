// Uma ordem: mandar o tecido, registrar o que voltou (com perda) e ver a mão de obra a pagar. As contas são do servidor.
import { useState } from 'react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { novaChave } from '@/Pages/Sells/Consignacao/_components/consignacao';
import { brl, dia, primeiroErro, qtd } from '../../_shared/texto';
import { maoDeObra, type OrdemDetalhe, type Volta } from './ordem';

export default function OrdemAberta({ ordem, titulo, faccao, situacoes, onFechar, onMudou }: {
  ordem: OrdemDetalhe; titulo: string; faccao: string; situacoes: Record<string, string>; onFechar: () => void; onMudou: () => void;
}) {
  const [real, setReal] = useState<Record<number, number>>(Object.fromEntries(ordem.materiais.map((m) => [m.variation_id, m.quantidade])));
  const [volta, setVolta] = useState<Volta>({});
  const [vence, setVence] = useState('');
  const [chave, setChave] = useState(novaChave);
  const [desistindo, setDesistindo] = useState(false);
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const rascunho = ordem.situacao === 'rascunho';
  const naFaccao = ordem.situacao === 'na_faccao';
  const falta = rascunho ? ordem.materiais.filter((m) => m.saldo !== null && (real[m.variation_id] ?? 0) > m.saldo) : [];
  const passou = ordem.itens.some((i) => (volta[i.id]?.boas ?? 0) + (volta[i.id]?.perdidas ?? 0) > i.resta);
  const alguma = Object.values(volta).some((v) => v.boas > 0 || v.perdidas > 0);
  const boas = Object.values(volta).reduce((s, v) => s + v.boas, 0);

  async function mandar(acao: string, corpo: Record<string, unknown>) {
    setOcupado(true); setErro('');
    const r = await enviarJson(`/loja/faccao/${ordem.id}/${acao}`, corpo);
    setOcupado(false);
    if (!r.ok) { setErro(primeiroErro(r.erros)); return; }
    setVolta({}); setChave(novaChave()); setDesistindo(false); onMudou();
  }
  const marcar = (id: number, m: Partial<{ boas: number; perdidas: number }>) => setVolta((v) => ({ ...v, [id]: { boas: 0, perdidas: 0, ...v[id], ...m } }));

  return (
    <Sheet open onOpenChange={(a) => !a && onFechar()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-2xl">
        <SheetHeader><SheetTitle>{titulo}</SheetTitle><SheetDescription>Ordem {ordem.id}, facção {faccao}</SheetDescription></SheetHeader>
        <Stack gap={5} align="stretch" className="px-4">
          <Inline gap={2} wrap><Badge variant="neutral">{situacoes[ordem.situacao]}</Badge>{ordem.observacao && <span className="text-sm text-muted-foreground">{ordem.observacao}</span>}</Inline>
          <Stack gap={2} align="stretch">
            <h3 className="font-medium">{rascunho ? 'Material que vai' : 'Material'}</h3>
            {ordem.materiais.map((m) => (
              <Inline key={m.variation_id} gap={3} justify="between" wrap className="border-b border-border pb-2">
                <Stack gap={0} align="start"><span className="text-sm font-medium">{m.nome}</span>
                  <span className="text-xs text-muted-foreground">{rascunho ? `A ficha pede ${qtd(m.quantidade)} ${m.unidade}${m.saldo !== null ? `, você tem ${qtd(m.saldo)}` : ''}` : `Foram ${qtd(m.quantidade)} ${m.unidade}${m.custo !== null ? ` (${brl(m.custo)})` : ''}`}</span></Stack>
                {rascunho ? <NumericInputPtBR className="w-28! text-right" aria-label={`Quanto de ${m.nome} vai`} value={real[m.variation_id] ?? 0} onChange={(n) => setReal((r) => ({ ...r, [m.variation_id]: n }))} /> : naFaccao && <span className="text-sm">{qtd(m.com_a_faccao)} {m.unidade} ainda com ela</span>}
              </Inline>
            ))}
            {ordem.materiais.length === 0 && <p className="text-sm text-muted-foreground">Sem ficha técnica: nenhum tecido sai do estoque por esta ordem.</p>}
            {falta.length > 0 && <p role="alert" className="text-sm text-destructive">Falta no estoque: {falta.map((m) => m.nome).join(', ')}.</p>}
          </Stack>
          <Stack gap={2} align="stretch">
            <h3 className="font-medium">{naFaccao ? 'O que voltou agora' : 'Peças'}</h3>
            {ordem.itens.map((i) => (
              <Inline key={i.id} gap={3} justify="between" wrap className="border-b border-border pb-2">
                <Stack gap={0} align="start"><span className="text-sm font-medium">{i.nome}</span><span className="text-xs text-muted-foreground">{qtd(i.quantidade)} pedidas{i.voltou > 0 ? `, ${qtd(i.voltou)} voltaram` : ''}{i.perdida > 0 ? `, ${qtd(i.perdida)} perdidas` : ''}</span></Stack>
                {naFaccao && (i.resta > 0 ? (
                  <Inline gap={2}>
                    <Stack gap={1}><Label htmlFor={`boas-${i.id}`} className="text-xs">Boas</Label><NumericInputPtBR id={`boas-${i.id}`} className="w-20! text-right" precision={0} value={volta[i.id]?.boas ?? 0} onChange={(n) => marcar(i.id, { boas: n })} /></Stack>
                    <Stack gap={1}><Label htmlFor={`perd-${i.id}`} className="text-xs">Perdidas</Label><NumericInputPtBR id={`perd-${i.id}`} className="w-20! text-right" precision={0} value={volta[i.id]?.perdidas ?? 0} onChange={(n) => marcar(i.id, { perdidas: n })} /></Stack>
                  </Inline>
                ) : <span className="text-sm text-muted-foreground">Completo</span>)}
              </Inline>
            ))}
            {passou && <p role="alert" className="text-sm text-destructive">Tem tamanho com mais peças do que falta voltar.</p>}
            {naFaccao && (
              <Inline gap={3} wrap align="end">
                <Stack gap={1}><Label htmlFor="fac-vence">Pagar a facção em</Label><Input id="fac-vence" type="date" value={vence} onChange={(e) => setVence(e.target.value)} /></Stack>
                {alguma && <p className="text-sm">Entram {qtd(boas)} {boas === 1 ? 'peça' : 'peças'} no estoque e {brl(maoDeObra(ordem.itens, volta))} a pagar. Não dá para desfazer pela tela.</p>}
              </Inline>
            )}
          </Stack>
          {ordem.retornos.length > 0 && (
            <Stack gap={1} align="stretch"><h3 className="font-medium">Retornos</h3>
              <ul className="text-sm">{ordem.retornos.map((r) => <li key={r.id}>{dia(r.dia)}: {qtd(r.boas)} boas{r.perdidas > 0 ? `, ${qtd(r.perdidas)} perdidas` : ''}{r.conta ? `. Mão de obra ${brl(r.valor)} (conta ${r.conta})` : ''}</li>)}</ul>
            </Stack>
          )}
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        </Stack>
        <SheetFooter className="mt-6">
          {(rascunho || (naFaccao && ordem.retornos.length === 0)) && (desistindo
            ? <><span className="text-sm">{rascunho ? 'Cancelar esta ordem?' : 'O tecido volta para o estoque.'}</span><Button variant="ghost" onClick={() => setDesistindo(false)}>Não</Button><Button variant="outline" disabled={ocupado} onClick={() => void mandar('cancelar', {})}>Sim, cancelar</Button></>
            : <Button variant="ghost" onClick={() => setDesistindo(true)}>Cancelar a ordem</Button>)}
          {rascunho && <Button disabled={ocupado || falta.length > 0} onClick={() => void mandar('enviar', { materiais: ordem.materiais.map((m) => ({ variation_id: m.variation_id, quantidade: real[m.variation_id] ?? 0 })) })}>Mandar para a facção</Button>}
          {naFaccao && <Button disabled={ocupado || !alguma || passou} onClick={() => void mandar('retorno', { chave, vencimento: vence || null, pecas: ordem.itens.filter((i) => volta[i.id] && (volta[i.id]!.boas > 0 || volta[i.id]!.perdidas > 0)).map((i) => ({ item_id: i.id, ...volta[i.id] })) })}>Gravar o retorno</Button>}
        </SheetFooter>
      </SheetContent>
    </Sheet>
  );
}
