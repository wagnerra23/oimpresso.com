// Nota que não é venda: remessa, retorno, consignação, filial, complemento e estorno (UC-FNFE-120).
// Aparece só com a função "operacoes" ligada na empresa. Primeiro confere (prévia), depois emite.
import { router } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';

import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';

import { brl } from '../_lib/fiscal-helpers';
import { Inline, Stack } from '@/Components/layout';

export interface OperacoesDaTela {
  /** `campos` e `campos_item`: o que a operação pede a mais (país, declaração, SUFRAMA). `fabrica`: o CFOP muda para quem fabrica. */
  lista: { chave: string; nome: string; origem: boolean; filial: boolean; fabrica: boolean; campos: Record<string, string>; campos_item: Record<string, string> }[];
  filiais: { id: number; nome: string }[];
}
interface Achado { id: number; nome: string; detalhe: string; valor?: number; itens?: ItemDaNota[] }
interface ItemDaNota { n_item: number; nome: string; quantidade: number; valor: number; icms: number }
interface Linha { n_item?: number; product_id?: number; nome: string; quantidade: string; valor: string; extra?: Record<string, string> }
interface Previa { natureza: string; tipo: string; para: string; cfops: string[]; total: number; icms: number; cobra: boolean }

// "1.234,56" e "1234.56" valem o mesmo.
const num = (v: string) => Number(v.includes(',') ? v.replace(/\./g, '').replace(',', '.') : v) || 0;

function Busca({ tipo, rotulo, aoEscolher }: { tipo: 'contato' | 'produto' | 'nota'; rotulo: string; aoEscolher: (a: Achado) => void }) {
  const [q, setQ] = useState('');
  const [achados, setAchados] = useState<Achado[] | null>(null);
  const buscar = async () => {
    const r = await fetch(`/fiscal/nfe/operacoes?tipo=${tipo}&q=${encodeURIComponent(q)}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    setAchados(r.ok ? await r.json() : []);
  };
  return (
    <Stack gap={2}>
      <Label htmlFor={`op-${tipo}`}>{rotulo}</Label>
      <Inline gap={2} align="stretch">
        <Input
          id={`op-${tipo}`}
          value={q}
          onChange={(e) => setQ(e.target.value)}
          onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); void buscar(); } }}
        />
        <Button type="button" variant="outline" onClick={() => void buscar()}>Buscar</Button>
      </Inline>
      {achados?.length === 0 && <p className="text-sm text-muted-foreground">Nada encontrado.</p>}
      {achados?.map((a) => (
        <Button key={a.id} type="button" variant="ghost" className="h-auto w-full justify-start whitespace-normal text-left" onClick={() => { aoEscolher(a); setAchados(null); setQ(''); }}>
          {a.nome} <span className="text-muted-foreground">{a.detalhe}</span>
        </Button>
      ))}
    </Stack>
  );
}

export default function NotaDeOperacaoModal({ operacoes, onClose }: { operacoes: OperacoesDaTela; onClose: () => void }) {
  const [pedido] = useState(() => crypto.randomUUID()); // o mesmo pedido nunca vira duas notas
  const [chave, setChave] = useState('');
  const [para, setPara] = useState<Achado | null>(null);
  const [filial, setFilial] = useState('');
  const [origem, setOrigem] = useState<Achado | null>(null);
  const [linhas, setLinhas] = useState<Linha[]>([]);
  const [extra, setExtra] = useState<Record<string, string>>({});
  const [fabricado, setFabricado] = useState(false);
  const [obs, setObs] = useState('');
  const [previa, setPrevia] = useState<Previa | null>(null);
  const [busy, setBusy] = useState(false);

  const op = operacoes.lista.find((o) => o.chave === chave);
  const complemento = chave.startsWith('complemento_');
  const estorno = chave === 'estorno';
  const mudar = (fn: () => void) => { setPrevia(null); fn(); };
  const linha = (i: number, campo: 'quantidade' | 'valor', v: string) =>
    mudar(() => setLinhas((ls) => ls.map((l, j) => (j === i ? { ...l, [campo]: v } : l))));

  const corpo = () => ({
    operacao: chave,
    pedido,
    contact_id: para?.id ?? null,
    local_destino: filial ? Number(filial) : null,
    origem_id: origem?.id ?? null,
    observacao: obs || null,
    fabricado,
    extra,
    itens: estorno
      ? []
      : linhas
          .filter((l) => (complemento ? num(l.valor) : num(l.quantidade)) > 0)
          .map((l) => ({ n_item: l.n_item ?? null, product_id: l.product_id ?? null, quantidade: complemento ? 0 : num(l.quantidade), valor: num(l.valor), extra: l.extra ?? {} })),
  });

  const conferir = async () => {
    setBusy(true);
    try {
      const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
      const r = await fetch('/fiscal/acoes/operacoes/previa', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify(corpo()),
      });
      const d = await r.json().catch(() => ({}));
      if (r.ok) setPrevia(d);
      else toast.error(d.erro ?? d.message ?? 'Não foi possível conferir a nota.');
    } finally {
      setBusy(false);
    }
  };
  const emitir = () => {
    setBusy(true);
    router.post('/fiscal/acoes/operacoes', corpo(), { preserveScroll: true, onSuccess: onClose, onFinish: () => setBusy(false) });
  };

  return (
    <Dialog open onOpenChange={(v) => { if (!v && !busy) onClose(); }}>
      <DialogContent className="max-h-[85vh] max-w-2xl overflow-y-auto" data-contract="fiscal-nota-operacao">
        <DialogHeader>
          <DialogTitle>Nota sem venda</DialogTitle>
          <DialogDescription>Sai só a nota. O estoque e o financeiro não mudam: lance neles, se for o caso.</DialogDescription>
        </DialogHeader>

        <Stack gap={4}>
          <Stack gap={2}>
            <Label htmlFor="op-chave">O que você vai fazer</Label>
            <Select value={chave} onValueChange={(v) => mudar(() => { setChave(v); setPara(null); setOrigem(null); setFilial(''); setLinhas([]); setExtra({}); setFabricado(false); })}>
              <SelectTrigger id="op-chave"><SelectValue placeholder="Escolha" /></SelectTrigger>
              <SelectContent>
                {operacoes.lista.map((o) => <SelectItem key={o.chave} value={o.chave}>{o.nome}</SelectItem>)}
              </SelectContent>
            </Select>
          </Stack>

          {op?.origem && (origem ? (
            <p className="text-sm">Nota de origem: <b>{origem.nome}</b> <Button type="button" variant="link" onClick={() => mudar(() => { setOrigem(null); setLinhas([]); })}>Trocar</Button></p>
          ) : (
            <Busca
              tipo="nota"
              rotulo="Número da nota de origem"
              aoEscolher={(a) => mudar(() => {
                if (!a.itens?.length) { toast.error('Esta nota não tem o XML guardado.'); return; }
                setOrigem(a);
                setLinhas(a.itens.map((i) => ({ n_item: i.n_item, nome: i.nome, quantidade: String(i.quantidade), valor: complemento ? '' : String(i.valor) })));
              })}
            />
          ))}

          {op && !op.origem && op.filial && (
            <Stack gap={2}>
              <Label htmlFor="op-filial">Filial que recebe</Label>
              <Select value={filial} onValueChange={(v) => mudar(() => setFilial(v))}>
                <SelectTrigger id="op-filial"><SelectValue placeholder="Escolha" /></SelectTrigger>
                <SelectContent>{operacoes.filiais.map((f) => <SelectItem key={f.id} value={String(f.id)}>{f.nome}</SelectItem>)}</SelectContent>
              </Select>
            </Stack>
          )}

          {op && !op.origem && !op.filial && (para ? (
            <p className="text-sm">Para: <b>{para.nome}</b> <Button type="button" variant="link" onClick={() => mudar(() => setPara(null))}>Trocar</Button></p>
          ) : (
            <Busca tipo="contato" rotulo="Para quem vai" aoEscolher={(a) => mudar(() => setPara(a))} />
          ))}

          {Object.entries(op?.campos ?? {}).map(([campo, rotulo]) => (
            <Stack key={campo} gap={1}>
              <Label htmlFor={`op-x-${campo}`}>{rotulo}</Label>
              <Input id={`op-x-${campo}`} maxLength={60} value={extra[campo] ?? ''} onChange={(e) => mudar(() => setExtra((x) => ({ ...x, [campo]: e.target.value })))} />
            </Stack>
          ))}
          {op?.fabrica && (
            <Inline gap={2} align="center">
              <Checkbox id="op-fabricado" checked={fabricado} onCheckedChange={(v) => mudar(() => setFabricado(v === true))} />
              <Label htmlFor="op-fabricado">A empresa fabrica este produto ou usa na produção</Label>
            </Inline>
          )}

          {op && !op.origem && (
            <Busca tipo="produto" rotulo="Adicionar produto" aoEscolher={(a) => mudar(() => setLinhas((ls) => [...ls, { product_id: a.id, nome: a.nome, quantidade: '1', valor: String(a.valor ?? '') }]))} />
          )}

          {!estorno && linhas.map((l, i) => (
            <Inline key={`${l.n_item ?? 'p'}-${l.product_id ?? i}-${i}`} gap={2} align="end" wrap>
              <span className="min-w-0 flex-1 text-sm">
                {l.nome}
                {!op?.origem && (
                  <Button type="button" variant="link" aria-label={`Tirar ${l.nome}`} onClick={() => mudar(() => setLinhas((ls) => ls.filter((_, j) => j !== i)))}>Tirar</Button>
                )}
              </span>
              {!complemento && (
                <div className="w-24">
                  <Label htmlFor={`op-q-${i}`}>Quantidade</Label>
                  <Input id={`op-q-${i}`} inputMode="decimal" value={l.quantidade} onChange={(e) => linha(i, 'quantidade', e.target.value)} />
                </div>
              )}
              {(complemento || !op?.origem) && (
                <div className="w-32">
                  <Label htmlFor={`op-v-${i}`}>{chave === 'complemento_icms' ? 'Base que faltou' : complemento ? 'Valor que faltou' : 'Valor unitário'}</Label>
                  <Input id={`op-v-${i}`} inputMode="decimal" value={l.valor} onChange={(e) => linha(i, 'valor', e.target.value)} />
                </div>
              )}
              {Object.entries(op?.campos_item ?? {}).map(([campo, rotulo]) => (
                <div key={campo} className="w-32">
                  <Label htmlFor={`op-i-${i}-${campo}`}>{rotulo}</Label>
                  <Input
                    id={`op-i-${i}-${campo}`}
                    maxLength={60}
                    value={l.extra?.[campo] ?? ''}
                    onChange={(e) => mudar(() => setLinhas((ls) => ls.map((x, j) => (j === i ? { ...x, extra: { ...x.extra, [campo]: e.target.value } } : x))))}
                  />
                </div>
              ))}
            </Inline>
          ))}

          {op && (
            <Stack gap={2}>
              <Label htmlFor="op-obs">Observação na nota (opcional)</Label>
              <Input id="op-obs" maxLength={500} value={obs} onChange={(e) => mudar(() => setObs(e.target.value))} />
            </Stack>
          )}

          {previa && (
            <p role="status" className="rounded-md border p-3 text-sm" data-contract="fiscal-nota-operacao-previa">
              {previa.tipo} para <b>{previa.para}</b>, CFOP {previa.cfops.join(', ')}. Total {brl(previa.total)}, ICMS {brl(previa.icms)},{' '}
              {previa.cobra ? 'com valor a cobrar' : 'sem cobrança'}. A nota vai para a SEFAZ quando você emitir.
            </p>
          )}
        </Stack>

        <DialogFooter>
          <Button type="button" variant="outline" onClick={onClose} disabled={busy}>Voltar</Button>
          {previa
            ? <Button type="button" onClick={emitir} disabled={busy}>{busy ? 'Emitindo…' : 'Emitir nota'}</Button>
            : <Button type="button" onClick={() => void conferir()} disabled={busy || !op}>{busy ? 'Conferindo…' : 'Conferir'}</Button>}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
