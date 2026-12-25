// Ligar um terminal novo ou mudar as regras de um que já existe. O código de ligar aparece uma vez, depois de gravar.
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import BuscaDePeca from '../../_shared/BuscaDePeca';
import { EscolhaDoFiltro } from '../../_shared/Filtros';
import { primeiroErro } from '../../_shared/texto';
import type { Terminal } from './painel';

export default function FormTerminal({ terminal, lojas, onFechar, onGravou }: { terminal: Terminal | null; lojas: Record<string, string>; onFechar: () => void; onGravou: (codigo: string | null) => void }) {
  const ids = Object.keys(lojas);
  const [nome, setNome] = useState(terminal?.nome ?? '');
  const [loja, setLoja] = useState<string | null>(ids.length === 1 ? ids[0]! : null);
  const [amostra, setAmostra] = useState(terminal?.conferir_a_cada ?? 10);
  const [minutos, setMinutos] = useState(terminal?.minutos ?? 20);
  const [sacola, setSacola] = useState<{ id: number; nome: string } | null>(terminal?.sacola_variation_id ? { id: terminal.sacola_variation_id, nome: terminal.sacola ?? 'Sacola' } : null);
  const [erro, setErro] = useState('');
  async function gravar() {
    const r = await enviarJson<{ codigo?: string }>(`/loja/autoatendimento/painel/terminais${terminal ? `/${terminal.id}` : ''}`,
      { nome, conferir_a_cada: amostra, minutos, sacola_variation_id: sacola?.id ?? null, ...(terminal ? {} : { location_id: loja ? Number(loja) : null }) });
    if (r.ok) onGravou(r.dados.codigo ?? null); else setErro(primeiroErro(r.erros));
  }
  return (
    <Dialog open onOpenChange={(a) => !a && onFechar()}>
      <DialogContent>
        <DialogHeader><DialogTitle>{terminal ? `Mudar ${terminal.nome}` : 'Ligar um terminal'}</DialogTitle><DialogDescription>O terminal não entra no sistema: só monta a compra de quem está na frente dele.</DialogDescription></DialogHeader>
        <Stack gap={3} align="stretch">
          <Stack gap={1} align="stretch"><Label htmlFor="term-nome">Nome</Label><Input id="term-nome" maxLength={60} placeholder="Terminal da entrada" value={nome} onChange={(e) => setNome(e.target.value)} /></Stack>
          {!terminal && ids.length > 1 && <EscolhaDoFiltro rotulo="Loja" valor={loja} opcoes={lojas} mudar={setLoja} />}
          <Stack gap={1} align="start"><Label htmlFor="term-amostra">Conferir 1 pedido a cada (0 = nenhum)</Label><NumericInputPtBR id="term-amostra" className="w-28!" precision={0} value={amostra} onChange={setAmostra} /></Stack>
          <Stack gap={1} align="start"><Label htmlFor="term-min">Minutos para pagar antes de soltar as peças</Label><NumericInputPtBR id="term-min" className="w-28!" precision={0} value={minutos} onChange={setMinutos} /></Stack>
          <Stack gap={1} align="stretch"><span className="text-sm font-medium">Sacola que o cliente pode comprar (se quiser)</span><BuscaDePeca url="/loja/autoatendimento/painel/sacolas" rotulo="Sacola" porTamanho escolhida={sacola?.nome ?? null} onEscolher={(p) => setSacola(p ? { id: p.variation_id, nome: p.nome } : null)} /></Stack>
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        </Stack>
        <DialogFooter><Button variant="outline" onClick={onFechar}>Cancelar</Button><Button disabled={nome.trim() === '' || (!terminal && !loja)} onClick={() => void gravar()}>{terminal ? 'Gravar' : 'Gerar o código'}</Button></DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
