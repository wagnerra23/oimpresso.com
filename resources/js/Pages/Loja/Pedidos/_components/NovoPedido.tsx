// Nova reserva (balcão, com sinal) ou novo pedido (WhatsApp, Instagram, catálogo): cliente, peças, prazo, sinal e entrega.
import { useEffect, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Textarea } from '@/Components/ui/textarea';
import { Grid, Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { novaChave } from '@/Pages/Sells/Consignacao/_components/consignacao';
import EscolherCliente, { type ClienteEscolhido } from '../../_shared/EscolherCliente';
import { brl, contaDoPedido, passaDoEstoque, primeiro, somarPecas, type PecaDoPedido } from './pedido';

interface Opcao { id: number; nome: string }
interface Props {
  aberto: boolean; origens: Record<string, string>; origem: string; formas: Record<string, string>; formasDoSinal: Record<string, string>; locais: Opcao[]; vendedoras: Opcao[];
  prazoPadrao: string; hoje: string; cliente: ClienteEscolhido | null; onFechar: () => void; onFeito: (id: number, numero: string) => void;
}
const NINGUEM = 'NINGUEM';

export default function NovoPedido(p: Props) {
  const vazio = {
    origem: p.origem, location_id: String(p.locais[0]?.id ?? ''), devolver_ate: p.prazoPadrao, vendedora: NINGUEM, entrega: 'retirada', endereco: '', frete: 0,
    forma_combinada: NINGUEM, sinal: 0, sinal_forma: Object.keys(p.formasDoSinal)[0] ?? 'pix', observacao: '',
  };
  const [f, setF] = useState(vazio);
  const [cliente, setCliente] = useState<ClienteEscolhido | null>(p.cliente);
  const [novo, setNovo] = useState<{ nome: string; celular: string } | null>(null);
  const [pecas, setPecas] = useState<PecaDoPedido[]>([]);
  const [busca, setBusca] = useState('');
  const [achadas, setAchadas] = useState<{ variation_id: number; nome: string; preco: number; estoque: number | null; sku: string }[]>([]);
  const [texto, setTexto] = useState('');
  const [aviso, setAviso] = useState('');
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);
  // Uma chave por envio: se a rede caiu, o reenvio leva a mesma e não cobra o sinal duas vezes.
  const [chave, setChave] = useState(novaChave);
  const mudar = (m: Partial<typeof vazio>) => setF((a) => ({ ...a, ...m }));
  const conta = contaDoPedido(pecas, f.entrega === 'entrega' ? f.frete : 0, f.sinal);
  const semEstoque = pecas.some(passaDoEstoque);
  const pronto = (cliente || (novo?.nome.trim() && novo.celular.trim())) && pecas.length > 0 && !semEstoque && !conta.sinalPassa && f.devolver_ate;

  useEffect(() => {
    if (busca.trim().length < 2) { setAchadas([]); return; }
    let vale = true;
    const t = setTimeout(() => {
      fetch(`/loja/pedidos/produtos?local=${f.location_id}&q=${encodeURIComponent(busca.trim())}${cliente ? `&cliente=${cliente.id}` : ''}`,
        { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
        .then((r) => (r.ok ? r.json() : { produtos: [] })).then((j) => { if (vale) setAchadas(j.produtos); }).catch(() => undefined);
    }, 250);
    return () => { vale = false; clearTimeout(t); };
  }, [busca, f.location_id, cliente]);

  const incluir = (a: (typeof achadas)[number]) => { setPecas((l) => somarPecas(l, [{ variation_id: a.variation_id, nome: a.nome, quantidade: 1, preco: a.preco, estoque: a.estoque }])); setBusca(''); };
  // Leitor de código: Enter inclui a peça lida.
  const lida = () => { const a = achadas.find((x) => x.sku.toLowerCase() === busca.trim().toLowerCase()) ?? (achadas.length === 1 ? achadas[0] : undefined); if (a) incluir(a); };

  async function lerMensagem() {
    const r = await enviarJson<{ pecas: PecaDoPedido[]; vendedora_id?: number | null }>('/loja/pedidos/ler-mensagem', { texto, location_id: Number(f.location_id) });
    if (!r.ok) { setAviso(primeiro(r.erros)); return; }
    setPecas((l) => somarPecas(l, r.dados.pecas));
    // Veio pelo link de uma vendedora: o pedido já é dela.
    const dela = p.vendedoras.find((v) => v.id === r.dados.vendedora_id);
    if (dela) mudar({ vendedora: String(dela.id), ...('catalogo' in p.origens ? { origem: 'catalogo' } : {}) });
    setAviso(r.dados.pecas.length ? `${r.dados.pecas.length} ${r.dados.pecas.length === 1 ? 'peça encontrada' : 'peças encontradas'} pelo código.${dela ? ` Pedido pelo link de ${dela.nome}.` : ''}` : 'Nenhum código de peça nesta mensagem. Busque a peça pelo nome.');
    if (r.dados.pecas.length) setTexto('');
  }

  async function salvar() {
    if (!pronto || ocupado) return;
    setOcupado(true);
    const r = await enviarJson<{ id: number; numero: string }>('/loja/pedidos', {
      contact_id: cliente?.id ?? null, cliente: cliente ? null : novo, location_id: Number(f.location_id), origem: f.origem, devolver_ate: f.devolver_ate,
      vendedora_id: f.vendedora === NINGUEM ? null : Number(f.vendedora), entrega: f.entrega, endereco: f.endereco || null, frete: f.entrega === 'entrega' ? f.frete : 0,
      forma_combinada: f.forma_combinada === NINGUEM ? null : f.forma_combinada, sinal: f.sinal, sinal_forma: f.sinal > 0 ? f.sinal_forma : null, observacao: f.observacao || null, chave,
      itens: pecas.map((x) => ({ variation_id: x.variation_id, quantidade: x.quantidade, preco_unitario: x.preco })),
    });
    setOcupado(false);
    if (!r.ok) { setErro(primeiro(r.erros)); return; }
    setErro(''); setChave(novaChave()); setPecas([]); setCliente(null); setNovo(null); setF(vazio);
    p.onFeito(r.dados.id, r.dados.numero);
  }

  const escolha = (id: string, rotulo: string, valor: string, set: (v: string) => void, itens: [string, string][]) => (
    <Stack gap={1} align="stretch">
      <Label htmlFor={id}>{rotulo}</Label>
      <Select value={valor} onValueChange={set}>
        <SelectTrigger id={id}><SelectValue /></SelectTrigger>
        <SelectContent>{itens.map(([k, nome]) => <SelectItem key={k} value={k}>{nome}</SelectItem>)}</SelectContent>
      </Select>
    </Stack>
  );
  const doBalcao = f.origem === 'balcao';

  return (
    <Sheet open={p.aberto} onOpenChange={(a) => !a && p.onFechar()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-2xl">
        <SheetHeader>
          <SheetTitle>{doBalcao ? 'Nova reserva' : 'Novo pedido'}</SheetTitle>
          <SheetDescription>As peças saem do saldo de venda até o cliente buscar, receber ou desistir.</SheetDescription>
        </SheetHeader>
        <Stack gap={4} align="stretch" className="px-4 pb-6">
          <Grid fit="sm" gap={3}>
            {escolha('ped-origem', 'De onde veio', f.origem, (v) => mudar({ origem: v }), Object.entries(p.origens))}
            {p.locais.length > 1 && escolha('ped-loja', 'Loja', f.location_id, (v) => { mudar({ location_id: v }); setPecas([]); }, p.locais.map((l) => [String(l.id), l.nome]))}
            {escolha('ped-vend', 'Vendedora', f.vendedora, (v) => mudar({ vendedora: v }), [[NINGUEM, 'Não informar'], ...p.vendedoras.map((v): [string, string] => [String(v.id), v.nome])])}
          </Grid>

          {novo ? (
            <Grid fit="sm" gap={3}>
              <Stack gap={1} align="stretch"><Label htmlFor="ped-nome">Nome do cliente</Label><Input id="ped-nome" value={novo.nome} onChange={(e) => setNovo({ ...novo, nome: e.target.value })} /></Stack>
              <Stack gap={1} align="stretch"><Label htmlFor="ped-cel">Celular com DDD</Label><Input id="ped-cel" inputMode="tel" value={novo.celular} onChange={(e) => setNovo({ ...novo, celular: e.target.value })} /></Stack>
              <Button type="button" variant="ghost" size="sm" onClick={() => setNovo(null)}>Escolher cliente cadastrado</Button>
            </Grid>
          ) : (
            <Stack gap={1} align="stretch">
              <EscolherCliente url="/loja/pedidos/clientes" valor={cliente} onChange={setCliente} />
              {!cliente && <Button type="button" variant="ghost" size="sm" className="self-start" onClick={() => setNovo({ nome: '', celular: '' })}>Cliente novo: só nome e celular</Button>}
            </Stack>
          )}

          {!doBalcao && (
            <Stack gap={1} align="stretch">
              <Label htmlFor="ped-texto">Colar a mensagem do cliente</Label>
              <Textarea id="ped-texto" rows={3} value={texto} placeholder="O pedido do catálogo já vem com o código de cada peça" onChange={(e) => setTexto(e.target.value)} />
              <Inline gap={2} wrap>
                <Button type="button" variant="outline" size="sm" disabled={!texto.trim()} onClick={() => void lerMensagem()}>Achar as peças</Button>
                {aviso && <p role="status" className="text-sm text-muted-foreground">{aviso}</p>}
              </Inline>
            </Stack>
          )}

          <Stack gap={2} align="stretch">
            <Label htmlFor="ped-peca">Peças</Label>
            <Input id="ped-peca" type="search" autoComplete="off" placeholder="Leia a etiqueta ou digite o nome" value={busca} onChange={(e) => setBusca(e.target.value)}
              onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); lida(); } }} />
            {achadas.length > 0 && (
              <ul className="max-h-40 overflow-y-auto rounded-md border border-border" aria-label="Peças encontradas">
                {achadas.map((a) => (
                  <li key={a.variation_id}><button type="button" className="w-full px-3 py-2 text-left text-sm hover:bg-muted" onClick={() => incluir(a)}>
                    {a.nome} · {brl(a.preco)} <span className="text-muted-foreground">{a.estoque === null ? '' : `· ${a.estoque} na loja`}</span></button></li>
                ))}
              </ul>
            )}
            {pecas.map((x, n) => (
              <Inline key={x.variation_id} gap={2} wrap justify="between" className="border-b border-border pb-2">
                <Stack gap={0} align="start" className="min-w-0">
                  <span className="text-sm font-medium">{x.nome}</span>
                  <span className={`text-xs ${passaDoEstoque(x) ? 'text-destructive' : 'text-muted-foreground'}`}>{brl(x.preco)}{x.estoque !== null ? ` · ${x.estoque} na loja` : ''}</span>
                </Stack>
                <Inline gap={2}>
                  <NumericInputPtBR className="w-20! text-right" precision={0} aria-label={`Quantidade de ${x.nome}`} value={x.quantidade} onChange={(q) => setPecas((l) => l.map((y, k) => (k === n ? { ...y, quantidade: q } : y)))} />
                  <NumericInputPtBR className="w-28! text-right" aria-label={`Preço de ${x.nome}`} value={x.preco} onChange={(q) => setPecas((l) => l.map((y, k) => (k === n ? { ...y, preco: q } : y)))} />
                  <Button type="button" variant="ghost" size="sm" aria-label={`Tirar ${x.nome}`} onClick={() => setPecas((l) => l.filter((_, k) => k !== n))}>Tirar</Button>
                </Inline>
              </Inline>
            ))}
          </Stack>

          <Grid fit="sm" gap={3}>
            <Stack gap={1} align="stretch"><Label htmlFor="ped-ate">Guardar até</Label><Input id="ped-ate" type="date" min={p.hoje} value={f.devolver_ate} onChange={(e) => mudar({ devolver_ate: e.target.value })} /></Stack>
            <Stack gap={1} align="stretch"><Label htmlFor="ped-sinal">Sinal recebido agora</Label><NumericInputPtBR id="ped-sinal" value={f.sinal} onChange={(v) => mudar({ sinal: v })} /></Stack>
            {f.sinal > 0 && escolha('ped-sforma', 'Sinal pago em', f.sinal_forma, (v) => mudar({ sinal_forma: v }), Object.entries(p.formasDoSinal))}
          </Grid>
          <Grid fit="sm" gap={3}>
            {escolha('ped-entrega', 'Como o cliente recebe', f.entrega, (v) => mudar({ entrega: v }), [['retirada', 'Retira na loja'], ['entrega', 'Entrega']])}
            {escolha('ped-forma', 'Vai pagar o resto em', f.forma_combinada, (v) => mudar({ forma_combinada: v }), [[NINGUEM, 'Não combinado'], ...Object.entries(p.formas)])}
            {f.entrega === 'entrega' && <Stack gap={1} align="stretch"><Label htmlFor="ped-frete">Valor da entrega</Label><NumericInputPtBR id="ped-frete" value={f.frete} onChange={(v) => mudar({ frete: v })} /></Stack>}
          </Grid>
          {f.entrega === 'entrega' && <Stack gap={1} align="stretch"><Label htmlFor="ped-end">Endereço da entrega</Label><Input id="ped-end" value={f.endereco} onChange={(e) => mudar({ endereco: e.target.value })} /></Stack>}
          <Stack gap={1} align="stretch"><Label htmlFor="ped-obs">Observação</Label><Input id="ped-obs" value={f.observacao} onChange={(e) => mudar({ observacao: e.target.value })} /></Stack>
          {conta.sinalPassa && <p role="alert" className="text-sm text-destructive">O sinal passa do total.</p>}
          {semEstoque && <p role="alert" className="text-sm text-destructive">Tem peça com quantidade maior do que a loja tem.</p>}
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        </Stack>
        <SheetFooter className="mt-6">
          <p className="text-sm" data-testid="conta-do-pedido">Total {brl(conta.total)}{f.sinal > 0 ? ` · sinal ${brl(f.sinal)} · falta ${brl(conta.falta)}` : ''}</p>
          <Button type="button" disabled={!pronto || ocupado} onClick={() => void salvar()}>{doBalcao ? 'Reservar' : 'Criar pedido'}</Button>
        </SheetFooter>
      </SheetContent>
    </Sheet>
  );
}
