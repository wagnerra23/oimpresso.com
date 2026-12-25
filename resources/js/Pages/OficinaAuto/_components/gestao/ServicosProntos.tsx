// Serviços prontos: revisão, troca de óleo… com peças, mão de obra, tempo e garantia, lançados na OS de uma vez.
import { Plus, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { pedir } from '../recursos/api';
import EscolhaRemota, { type Opcao } from '../recursos/EscolhaRemota';
import { duracao, reais } from '../recursos/tipos';
import { ParteCarregando, Parte, Tabela } from './Lista';
import { useLeitura } from './useLeitura';

interface ItemPronto { tipo: string; descricao: string; quantidade: number | string; valor_unitario: number | string | null; product_id: number | null }
interface Servico { id: number; nome: string; minutos: number | null; garantia_dias: number | null; garantia_km: number | null; total: number | null; itens: ItemPronto[] }
interface Linha { chave: number; tipo: string; descricao: string; quantidade: number; valor: number; peca: Opcao | null }

const TIPOS = [['mao_obra', 'Mão de obra'], ['peca', 'Peça'], ['servico_terceiro', 'Serviço de fora']] as const;
let proxima = 1;
const linhaNova = (tipo = 'mao_obra'): Linha => ({ chave: proxima++, tipo, descricao: '', quantidade: 1, valor: 0, peca: null });

function Formulario({ s, onFechar, onSalvo }: { s: Servico | null; onFechar: () => void; onSalvo: () => void }) {
  const [nome, setNome] = useState(s?.nome ?? '');
  const [minutos, setMinutos] = useState(s?.minutos?.toString() ?? '');
  const [dias, setDias] = useState(s?.garantia_dias?.toString() ?? '');
  const [km, setKm] = useState(s?.garantia_km?.toString() ?? '');
  const [linhas, setLinhas] = useState<Linha[]>(() => s
    ? s.itens.map((i) => ({ chave: proxima++, tipo: i.tipo, descricao: i.descricao, quantidade: Number(i.quantidade), valor: Number(i.valor_unitario), peca: i.product_id ? { id: i.product_id, nome: i.descricao } : null }))
    : [linhaNova()]);
  const [erro, setErro] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);
  const mudar = (chave: number, x: Partial<Linha>) => setLinhas((a) => a.map((l) => (l.chave === chave ? { ...l, ...x } : l)));
  const total = linhas.reduce((soma, l) => soma + Math.round(l.quantidade * l.valor * 100) / 100, 0);
  const completo = nome.trim() !== '' && linhas.length > 0 && linhas.every((l) => l.descricao.trim() !== '' && l.quantidade > 0);

  const gravar = async (ativo: boolean) => {
    if (!completo || enviando) return;
    setEnviando(true);
    setErro(null);
    try {
      await pedir(s ? `servicos/${s.id}` : 'servicos', s ? 'PUT' : 'POST', {
        nome: nome.trim(), minutos: minutos === '' ? null : Number(minutos), garantia_dias: dias === '' ? null : Number(dias), garantia_km: km === '' ? null : Number(km), ativo,
        itens: linhas.map((l) => ({ tipo: l.tipo, descricao: l.descricao.trim(), quantidade: l.quantidade, valor_unitario: l.valor, product_id: l.tipo === 'peca' ? (l.peca?.id ?? null) : null })),
      });
      toast.success(ativo ? 'Serviço salvo.' : 'Serviço tirado da lista.');
      onSalvo();
    } catch (e) {
      setErro(e instanceof Error ? e.message : 'Não foi possível salvar.');
      setEnviando(false);
    }
  };

  return (
    <Stack asChild gap={5} className="px-4 pb-6">
      <form onSubmit={(e: FormEvent) => { e.preventDefault(); void gravar(true); }}>
        <Stack gap={1}><Label htmlFor="sp-nome">Nome</Label><Input id="sp-nome" required maxLength={150} value={nome} onChange={(e) => setNome(e.target.value)} placeholder="Troca de óleo e filtro" /></Stack>
        <Grid cols={3} gap={3}>
          <Stack gap={1}><Label htmlFor="sp-min">Tempo, min</Label><Input id="sp-min" type="number" min={1} value={minutos} onChange={(e) => setMinutos(e.target.value)} /></Stack>
          <Stack gap={1}><Label htmlFor="sp-dias">Garantia, dias</Label><Input id="sp-dias" type="number" min={0} value={dias} onChange={(e) => setDias(e.target.value)} /></Stack>
          <Stack gap={1}><Label htmlFor="sp-km">Garantia, km</Label><Input id="sp-km" type="number" min={0} value={km} onChange={(e) => setKm(e.target.value)} /></Stack>
        </Grid>
        <fieldset>
          <legend className="mb-2 text-sm font-medium">O que entra na OS</legend>
          <ul className="space-y-3">
            {linhas.map((l, i) => (
              <li key={l.chave} className="rounded-lg border border-border p-3">
                <Inline gap={2} className="mb-2">
                  {/* A largura fica no contêiner: o campo do design system ocupa 100% de onde está. */}
                  <div className="w-36 shrink-0 sm:w-44">
                    <Select value={l.tipo} onValueChange={(v) => mudar(l.chave, { tipo: v, peca: null })}>
                      <SelectTrigger aria-label={`Tipo do item ${i + 1}`}><SelectValue /></SelectTrigger>
                      <SelectContent>{TIPOS.map(([v, n]) => <SelectItem key={v} value={v}>{n}</SelectItem>)}</SelectContent>
                    </Select>
                  </div>
                  {l.tipo === 'peca' ? <div className="min-w-0 flex-1"><EscolhaRemota id={`sp-peca-${l.chave}`} tipo="peca" valor={l.peca} opcional onEscolher={(p) => mudar(l.chave, { peca: p, ...(p ? { descricao: p.nome, ...(l.valor === 0 && p.preco ? { valor: p.preco } : {}) } : {}) })} /></div> : <span className="flex-1" />}
                  <Button type="button" size="icon" variant="ghost" className="shrink-0" aria-label={`Tirar o item ${i + 1}`} disabled={linhas.length === 1} onClick={() => setLinhas((a) => a.filter((x) => x.chave !== l.chave))}><Trash2 className="size-4" aria-hidden /></Button>
                </Inline>
                <Grid gap={2} className="grid-cols-[minmax(0,1fr)_80px_112px]">
                  <Input aria-label={`Descrição do item ${i + 1}`} required maxLength={255} value={l.descricao} placeholder="Descrição" onChange={(e) => mudar(l.chave, { descricao: e.target.value })} />
                  <NumericInputPtBR aria-label={`Quantidade do item ${i + 1}`} precision={2} value={l.quantidade} onChange={(v) => mudar(l.chave, { quantidade: v })} className="tabular-nums" />
                  <NumericInputPtBR aria-label={`Valor do item ${i + 1}`} value={l.valor} onChange={(v) => mudar(l.chave, { valor: v })} className="tabular-nums" />
                </Grid>
              </li>
            ))}
          </ul>
          <Inline justify="between" className="mt-3">
            <Button type="button" size="sm" variant="outline" onClick={() => setLinhas((a) => [...a, linhaNova('peca')])}><Plus className="size-3.5" aria-hidden />Adicionar item</Button>
            <span className="text-sm text-muted-foreground">Total <b className="ml-1 font-semibold tabular-nums text-foreground">{reais(total)}</b></span>
          </Inline>
        </fieldset>
        {erro ? <p role="alert" className="text-sm text-destructive-fg">{erro}</p> : null}
        <Inline gap={2} justify="end" wrap>
          {s ? <Button type="button" variant="ghost" className="mr-auto" disabled={enviando} onClick={() => void gravar(false)}>Tirar da lista</Button> : null}
          <Button type="button" variant="ghost" onClick={onFechar}>Voltar</Button>
          <Button type="submit" disabled={!completo || enviando}>Salvar serviço</Button>
        </Inline>
      </form>
    </Stack>
  );
}

export default function ServicosProntos({ podeMexer }: { podeMexer: boolean }) {
  const [vez, setVez] = useState(0);
  const [aberto, setAberto] = useState<Servico | 'novo' | null>(null);
  const { dados, erro, reler } = useLeitura<{ servicos: Servico[] }>(`servicos?v=${vez}`);
  return (
    <Parte titulo="Serviços prontos" nota="Na OS, o botão Serviço pronto lança tudo de uma vez." acao={podeMexer ? <Button type="button" size="sm" variant="outline" onClick={() => setAberto('novo')}><Plus className="size-3.5" aria-hidden />Novo serviço</Button> : undefined}>
      {dados === null || erro ? <ParteCarregando erro={erro} reler={reler} /> : (
        <Tabela rotulo="Serviços prontos" linhas={dados.servicos} chave={(l) => l.id} vazio="Nenhum serviço pronto. Comece pela troca de óleo."
          colunas={[{ titulo: 'Serviço', valor: (l) => <><span className="font-medium">{l.nome}</span><span className="block text-xs text-muted-foreground">{l.itens.map((i) => i.descricao).join(', ')}</span></> },
            { titulo: 'Tempo', numero: true, valor: (l) => (l.minutos ? duracao(l.minutos) : '') },
            { titulo: 'Garantia', numero: true, valor: (l) => [l.garantia_dias ? `${l.garantia_dias} dias` : '', l.garantia_km ? `${l.garantia_km.toLocaleString('pt-BR')} km` : ''].filter(Boolean).join(' ou ') },
            { titulo: 'Total', numero: true, valor: (l) => (l.total === null ? '' : reais(l.total)) }]}
          acoes={podeMexer ? (l) => <Button size="sm" variant="outline" onClick={() => setAberto(l)}>Mudar</Button> : undefined} />
      )}
      <Sheet open={aberto !== null} onOpenChange={(o) => !o && setAberto(null)}>
        <SheetContent className="w-full overflow-y-auto sm:max-w-[620px]">
          <SheetHeader><SheetTitle>{aberto === 'novo' ? 'Novo serviço pronto' : 'Mudar serviço pronto'}</SheetTitle><SheetDescription>As OS que já usaram este serviço não mudam.</SheetDescription></SheetHeader>
          {aberto !== null ? <Formulario s={aberto === 'novo' ? null : aberto} onFechar={() => setAberto(null)} onSalvo={() => { setAberto(null); setVez((n) => n + 1); }} /> : null}
        </SheetContent>
      </Sheet>
    </Parte>
  );
}
