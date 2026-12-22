// US-PCP-021 · UC-FLX-18: material consumido na etapa, com o rolo (lote) de onde saiu. Sem rolo, a baixa
// segue o método da empresa. Quem confere material, rolo e saldo é o servidor; a tela só oferece o que ele aceitaria.
// UC-PCAPA-08 (UC-JUNICA-36): com rascunho da Jana para a OP, o formulário abre preenchido com o material e a
// quantidade pedidos na conversa; o operador confere e baixa, e o rascunho vai junto para o servidor fechá-lo.
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { quantidadeBr as br, quantidadeParaEnvio } from '../_lib/quantidade';

export interface Lote { id: number; lote: string | null; saldo: string; recebido_em: string }
export interface Material { variation_id: number; nome: string; unidade: string | null; previsto: string | null; apontado: string; lotes: Lote[] }
export interface RascunhoDaJana { id: number; variation_id: number; quantidade: string; motivo: string | null }

export default function FormMaterial({ materiais, rascunho, onEnviar }: { materiais: Material[]; rascunho?: RascunhoDaJana; onEnviar: (corpo: Record<string, unknown>) => void }) {
  // Só usa o rascunho se o material dele ainda está entre os da etapa (o servidor recusaria outro).
  const doRascunho = rascunho && materiais.some((m) => m.variation_id === rascunho.variation_id) ? rascunho : undefined;
  // UC-PCAPA-09: com um material só, ele já vem escolhido; a quantidade é sempre de quem gastou.
  const unico = materiais.length === 1 ? materiais[0] : undefined;
  const [vid, setVid] = useState(doRascunho ? String(doRascunho.variation_id) : unico?.variation_id ? String(unico.variation_id) : '');
  const [qtd, setQtd] = useState(doRascunho ? br(doRascunho.quantidade) : '');
  const [lote, setLote] = useState('auto');
  const material = materiais.find((m) => String(m.variation_id) === vid);
  const quantidade = quantidadeParaEnvio(qtd);
  if (!materiais.length) return <p className="pcv-help">Nenhum material previsto para esta OS.</p>;
  return (
    <>
      {doRascunho && (
        <p className="pcv-help" role="status">
          A Jana preencheu pelo pedido na conversa{doRascunho.motivo ? ` (${doRascunho.motivo})` : ''}. Confira antes de baixar: o material sai do estoque e não volta pela tela.
        </p>
      )}
      <form className="pcv-bar" aria-label="Apontar material"
        onSubmit={(e) => { e.preventDefault(); if (!material || !quantidade) return; onEnviar({ variation_id: material.variation_id, quantidade, ...(lote !== 'auto' ? { lote_id: Number(lote) } : {}), ...(doRascunho ? { rascunho: doRascunho.id } : {}) }); }}>
        <Select value={vid || undefined} onValueChange={(v) => { setVid(v); setLote('auto'); }}>
          <SelectTrigger aria-label="Material" className="min-h-11 min-w-48"><SelectValue placeholder="Material" /></SelectTrigger>
          <SelectContent>
            {materiais.filter((m) => m.variation_id).map((m) => (
              <SelectItem key={m.variation_id} value={String(m.variation_id)}>{m.nome}{m.previsto ? ` · previsto ${br(m.previsto)}` : ''}</SelectItem>
            ))}
          </SelectContent>
        </Select>
        <Input aria-label="Quantidade" inputMode="decimal" placeholder={`Quantidade${material?.unidade ? ` (${material.unidade})` : ''}`} value={qtd}
          onChange={(e) => setQtd(e.target.value)} className="min-h-11 w-32" />
        <Select value={lote} onValueChange={setLote} disabled={!material}>
          <SelectTrigger aria-label="Rolo" className="min-h-11 min-w-48"><SelectValue placeholder="Rolo" /></SelectTrigger>
          <SelectContent>
            <SelectItem value="auto">Rolo mais antigo (automático)</SelectItem>
            {(material?.lotes ?? []).filter((l) => l.id).map((l) => (
              <SelectItem key={l.id} value={String(l.id)}>{l.lote ?? `Rolo ${l.id}`} · saldo {br(l.saldo)} · {l.recebido_em.split('-').reverse().join('/')}</SelectItem>
            ))}
          </SelectContent>
        </Select>
        <Button type="submit" className="min-h-11" disabled={!material || !quantidade}>{quantidade && material ? `Baixar ${br(quantidade)}${material.unidade ? ` ${material.unidade}` : ''}` : 'Baixar'}</Button>
      </form>
    </>
  );
}
