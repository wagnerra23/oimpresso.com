// Cadastro do franqueado: quem é, quais lojas são dele e o contrato.
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Grid, Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import EscolherCliente, { type ClienteEscolhido } from '../../_shared/EscolherCliente';
import { EscolhaDoFiltro } from '../../_shared/Filtros';
import { primeiroErro } from '../../_shared/texto';
import type { Franqueado } from './franquia';

interface Props { franqueado: Franqueado | null; todos: Franqueado[]; lojas: Record<string, string>; tabelas: Record<string, string>; hoje: string; onFechar: () => void; onGravou: () => void }

export default function Contrato({ franqueado: f, todos, lojas, tabelas, hoje, onFechar, onGravou }: Props) {
  const [quem, setQuem] = useState<ClienteEscolhido | null>(f?.contact_id ? { id: f.contact_id, nome: f.nome } : null);
  const [dele, setDele] = useState<number[]>(f?.lojas.map((l) => l.id) ?? []);
  const [deFora, setDeFora] = useState(f?.de_fora ?? false);
  const [royalties, setRoyalties] = useState(f?.royalties_pct ?? 5);
  const [fundo, setFundo] = useState(f?.fundo_pct ?? 2);
  const [minimo, setMinimo] = useState(f?.minimo ?? 0);
  const [dia, setDia] = useState(f?.dia_vencimento ?? 10);
  const [tabela, setTabela] = useState<string | null>(f?.tabela ? String(f.tabela) : null);
  const [inicio, setInicio] = useState(f?.inicio ?? hoje);
  const [fim, setFim] = useState(f?.fim ?? '');
  const [erro, setErro] = useState('');
  const deOutro = new Set(todos.filter((x) => x.id !== f?.id).flatMap((x) => x.lojas.map((l) => l.id)));

  async function gravar() {
    const r = await enviarJson(`/loja/franquias${f ? `/${f.id}` : ''}`, { contact_id: quem?.id ?? null, lojas: dele, de_fora: deFora, royalties_pct: royalties, fundo_pct: fundo, minimo, dia_vencimento: dia, tabela: tabela ? Number(tabela) : null, inicio, fim: fim || null });
    if (r.ok) onGravou(); else setErro(primeiroErro(r.erros));
  }
  return (
    <Dialog open onOpenChange={(a) => !a && onFechar()}>
      <DialogContent className="max-h-[90dvh] overflow-y-auto sm:max-w-2xl">
        <DialogHeader><DialogTitle>{f ? `Contrato de ${f.nome}` : 'Novo franqueado'}</DialogTitle><DialogDescription>Mudar o contrato vale para os meses ainda não fechados.</DialogDescription></DialogHeader>
        <Stack gap={4} align="stretch">
          <EscolherCliente url="/loja/franquias/clientes" valor={quem} onChange={setQuem} rotulo="Franqueado (do cadastro de clientes)" />
          <fieldset>
            <legend className="text-sm font-medium">Lojas dele</legend>
            <Stack gap={2} align="start" className="mt-2">
              {Object.entries(lojas).filter(([id]) => !deOutro.has(Number(id))).map(([id, nome]) => (
                <Label key={id}><Checkbox checked={dele.includes(Number(id))} onCheckedChange={(c) => setDele(c === true ? [...dele, Number(id)] : dele.filter((x) => x !== Number(id)))} /> {nome}</Label>
              ))}
              <Label><Checkbox checked={deFora} onCheckedChange={(c) => setDeFora(c === true)} /> Tem loja que não usa este sistema (a venda dela vem por relatório)</Label>
            </Stack>
          </fieldset>
          <Grid fit="xs" gap={3}>
            <Stack gap={1} align="stretch"><Label htmlFor="fr-roy">Royalties (%)</Label><NumericInputPtBR id="fr-roy" precision={2} value={royalties} onChange={setRoyalties} /></Stack>
            <Stack gap={1} align="stretch"><Label htmlFor="fr-fun">Fundo de propaganda (%)</Label><NumericInputPtBR id="fr-fun" precision={2} value={fundo} onChange={setFundo} /></Stack>
            <Stack gap={1} align="stretch"><Label htmlFor="fr-min">Mínimo de royalties por mês (R$)</Label><NumericInputPtBR id="fr-min" precision={2} value={minimo} onChange={setMinimo} /></Stack>
            <Stack gap={1} align="stretch"><Label htmlFor="fr-dia">Vence no dia</Label><NumericInputPtBR id="fr-dia" precision={0} value={dia} onChange={setDia} /></Stack>
          </Grid>
          <Inline gap={3} wrap align="end">
            <Stack gap={1}><Label htmlFor="fr-ini">Contrato começa</Label><Input id="fr-ini" type="date" value={inicio} onChange={(e) => setInicio(e.target.value)} /></Stack>
            <Stack gap={1}><Label htmlFor="fr-fim">Acaba (se tiver data)</Label><Input id="fr-fim" type="date" value={fim} onChange={(e) => setFim(e.target.value)} /></Stack>
            <EscolhaDoFiltro rotulo="Preço da mercadoria para ele" valor={tabela} opcoes={tabelas} todas="Preço de loja" mudar={setTabela} />
          </Inline>
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        </Stack>
        <DialogFooter><Button variant="outline" onClick={onFechar}>Cancelar</Button><Button disabled={!quem} onClick={() => void gravar()}>Gravar o contrato</Button></DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
