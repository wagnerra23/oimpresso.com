// Nota que não é venda: remessa, retorno, consignação, filial, complemento e estorno (UC-FNFE-120).
// Aparece só com a função "operacoes" ligada na empresa. Primeiro confere (prévia), depois emite.
import { router } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';

import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';

import { brl } from '../_lib/fiscal-helpers';

export interface OperacoesDaTela {
  lista: { chave: string; nome: string; origem: boolean; filial: boolean }[];
  filiais: { id: number; nome: string }[];
}
interface Achado { id: number; nome: string; detalhe: string; valor?: number; itens?: ItemDaNota[] }
interface ItemDaNota { n_item: number; nome: string; quantidade: number; valor: number; icms: number }
interface Linha { n_item?: number; product_id?: number; nome: string; quantidade: string; valor: string }
interface Previa { natureza: string; tipo: string; para: string; cfops: string[]; total: number; icms: number; cobra: boolean }

// "1.234,56" e "1234.56" valem o mesmo.
const num = (v: string) => Number(v.includes(',') ? v.replace(/\./g, '').replace(',', '.') : v) || 0;

function Busca({ tipo, rotulo, aoEscolher }: { tipo: 'contato' | 'produto' | 'nota'; rotulo: string; aoEscolher: (a: Achado) => void }) {
  const [q, setQ] = useState('');
  const [achados, setAchados] = useState<Achado[] | null>(null);
  const buscar = async () => {
    if (!q.trim()) return;
    const r = await fetch(`/fiscal/nfe/operacoes?tipo=${tipo}&q=${encodeURIComponent(q)}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    setAchados(r.ok ? await r.json() : []);
  };
  return (
    <div className="grid gap-2">
      <Label htmlFor={`op-${tipo}`}>{rotulo}</Label>
      <div className="flex gap-2">
        <Input
          id={`op-${tipo}`}
          value={q}
          onChange={(e) => setQ(e.target.value)}
          onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); void buscar(); } }}
        />
        <Button type="button" variant="outline" onClick={() => void buscar()}>Buscar</Button>
      </div>
      {achados?.length === 0 && <p className="text-sm text-muted-foreground">Nada encontrado.</p>}
      {achados?.map((a) => (
        <Button key={a.id} type="button" variant="ghost" className="justify-start" onClick={() => { aoEscolher(a); setAchados(null); setQ(''); }}>
          {a.nome} <span className="text-muted-foreground">{a.detalhe}</span>
        </Button>
      ))}
    </div>
  );
}

export default function NotaDeOperacaoModal({ operacoes, onClose }: { operacoes: OperacoesDaTela; onClose: () => void }) {
  const [pedido] = useState(() => crypto.randomUUID()); // o mesmo pedido nunca vira duas notas
  const [chave, setChave] = useState('');
  const [para, setPara] = useState<Achado | null>(null);
  const [filial, setFilial] = useState('');
  const [origem, setOrigem] = useState<Achado | null>(null);
  const [linhas, setLinhas] = useState<Linha[]>([]);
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
    itens: estorno
      ? []
      : linhas
          .filter((l) => (complemento ? num(l.valor) : num(l.quantidade)) > 0)
          .map((l) => ({ n_item: l.n_item ?? null, product_id: l.product_id ?? null, quantidade: complemento ? 0 : num(l.quantidade), valor: num(l.valor) })),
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

        <div className="grid gap-4">
          <div className="grid gap-2">
            <Label htmlFor="op-chave">O que você vai fazer</Label>
            <Select value={chave} onValueChange={(v) => mudar(() => { setChave(v); setPara(null); setOrigem(null); setFilial(''); setLinhas([]); })}>
              <SelectTrigger id="op-chave"><SelectValue placeholder="Escolha" /></SelectTrigger>
              <SelectContent>
                {operacoes.lista.map((o) => <SelectItem key={o.chave} value={o.chave}>{o.nome}</SelectItem>)}
              </SelectContent>
            </Select>
          </div>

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
            <div className="grid gap-2">
              <Label htmlFor="op-filial">Filial que recebe</Label>
              <Select value={filial} onValueChange={(v) => mudar(() => setFilial(v))}>
                <SelectTrigger id="op-filial"><SelectValue placeholder="Escolha" /></SelectTrigger>
                <SelectContent>{operacoes.filiais.map((f) => <SelectItem key={f.id} value={String(f.id)}>{f.nome}</SelectItem>)}</SelectContent>
              </Select>
            </div>
          )}

          {op && !op.origem && !op.filial && (para ? (
            <p className="text-sm">Para: <b>{para.nome}</b> <Button type="button" variant="link" onClick={() => mudar(() => setPara(null))}>Trocar</Button></p>
          ) : (
            <Busca tipo="contato" rotulo="Para quem vai" aoEscolher={(a) => mudar(() => setPara(a))} />
          ))}

          {op && !op.origem && (
            <Busca tipo="produto" rotulo="Adicionar produto" aoEscolher={(a) => mudar(() => setLinhas((ls) => [...ls, { product_id: a.id, nome: a.nome, quantidade: '1', valor: String(a.valor ?? '') }]))} />
          )}

          {!estorno && linhas.map((l, i) => (
            <div key={`${l.n_item ?? 'p'}-${l.product_id ?? i}-${i}`} className="flex items-end gap-2">
              <span className="flex-1 text-sm">{l.nome}</span>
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
            </div>
          ))}

          {op && (
            <div className="grid gap-2">
              <Label htmlFor="op-obs">Observação na nota (opcional)</Label>
              <Input id="op-obs" maxLength={500} value={obs} onChange={(e) => mudar(() => setObs(e.target.value))} />
            </div>
          )}

          {previa && (
            <p role="status" className="rounded-md border p-3 text-sm" data-contract="fiscal-nota-operacao-previa">
              {previa.tipo} para <b>{previa.para}</b>, CFOP {previa.cfops.join(', ')}. Total {brl(previa.total)}, ICMS {brl(previa.icms)},{' '}
              {previa.cobra ? 'com valor a cobrar' : 'sem cobrança'}. A nota vai para a SEFAZ quando você emitir.
            </p>
          )}
        </div>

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
