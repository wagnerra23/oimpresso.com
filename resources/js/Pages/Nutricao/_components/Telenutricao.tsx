// Termo de telenutrição (Res. CFN 760/2023) e prescrição de suplementos (Res. CFN 656/2020) —
// US-NUT-006 · UC-NUTP-09. O aceite vale para a versão atual do texto; mudou o texto, aceita de novo.
// A prescrição assina com ICP-Brasil pela rota única da Linha de cuidado.
import { useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { FileSignature, Plus } from 'lucide-react';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { dataBR } from './tipos';

export interface TermoTelenutricao { versao: string; texto: string; aceite: { aceito_em: string; forma: string } | null }
type Item = { suplemento: string; composicao: string; forma: string; dose: string; frequencia: string; duracao: string };
export interface PrescricaoSuplemento {
  id: number; prescrito_em: string; itens: Item[]; orientacao: string | null; crn: string; meu: boolean;
  assinatura: { situacao: 'sem_assinatura' | 'valida' | 'invalidada'; versao: number | null };
}
const CAMPOS: [keyof Item, string][] = [['suplemento', 'Suplemento'], ['composicao', 'Composição'], ['forma', 'Forma'], ['dose', 'Dose'], ['frequencia', 'Frequência'], ['duracao', 'Duração']];
const novoItem = (): Item => ({ suplemento: '', composicao: '', forma: '', dose: '', frequencia: '', duracao: '' });
const hoje = () => new Date().toISOString().slice(0, 10);

function arquivoEmBase64(arquivo: File): Promise<string> {
  return arquivo.arrayBuffer().then((b) => btoa(String.fromCharCode(...new Uint8Array(b))));
}

function AssinarPrescricao({ id }: { id: number }) {
  const form = useForm({ assinatura: '' });
  const url = `/assinaturas/nutricao-suplemento/${id}`;
  const enviar = (e: FormEvent) => { e.preventDefault(); form.post(url, { preserveScroll: true }); };
  return (
    <Inline gap={2} wrap align="center" asChild>
      <form onSubmit={enviar} aria-label={`Assinar prescrição nº ${id}`}>
        <a className="text-xs text-primary underline" href={`${url}/documento`} download>Baixar para assinar</a>
        <Input type="file" className="w-56" accept=".p7s,application/pkcs7-signature" aria-label="Assinatura .p7s"
          onChange={(e) => { const f = e.target.files?.[0]; if (f) void arquivoEmBase64(f).then((b) => form.setData('assinatura', b)); }} />
        <Button type="submit" size="sm" variant="outline" disabled={form.processing || form.data.assinatura === ''}><FileSignature className="size-4" aria-hidden="true" /> Assinar</Button>
        {form.errors.assinatura && <span className="text-xs text-destructive">{form.errors.assinatura}</span>}
      </form>
    </Inline>
  );
}

export function TelenutricaoNutricao({ planoId, termo, prescricoes, podeEscrever }: { planoId: number; termo: TermoTelenutricao; prescricoes: PrescricaoSuplemento[]; podeEscrever: boolean }) {
  const ft = useForm({ aceito_em: hoje(), forma: 'papel', confirmo: false });
  const [itens, setItens] = useState<Item[]>([novoItem()]);
  const fp = useForm({ prescrito_em: hoje(), orientacao: '' });
  const termoSubmit = (e: FormEvent) => { e.preventDefault(); ft.post(`/nutricao/planos/${planoId}/telenutricao/termo`, { preserveScroll: true }); };
  const prescrever = (e: FormEvent) => {
    e.preventDefault();
    fp.transform((d) => ({ ...d, itens }));
    fp.post(`/nutricao/planos/${planoId}/suplementos`, { preserveScroll: true, onSuccess: () => setItens([novoItem()]) });
  };
  const erros = { ...ft.errors, ...fp.errors } as Record<string, string>;

  return (
    <Stack gap={3}>
      <Stack gap={1} data-contract="nut-termo-telenutricao">
        <Inline gap={2} align="center">
          <span className="text-sm font-medium">Termo de telenutrição · versão {termo.versao}</span>
          {termo.aceite ? <Badge variant="success">aceito em {dataBR(termo.aceite.aceito_em)}</Badge> : <Badge variant="warning">sem aceite: não atenda a distância</Badge>}
        </Inline>
        <p className="text-xs text-muted-foreground">{termo.texto}</p>
        {podeEscrever && !termo.aceite && (
          <Inline gap={2} wrap align="center" asChild>
            <form onSubmit={termoSubmit} aria-label="Registrar aceite do termo">
              <Input type="date" aria-label="Aceito em" className="w-40" value={ft.data.aceito_em} onChange={(e) => ft.setData('aceito_em', e.target.value)} />
              <Select value={ft.data.forma} onValueChange={(v) => ft.setData('forma', v)}>
                <SelectTrigger aria-label="Forma do aceite" className="w-40"><SelectValue /></SelectTrigger>
                <SelectContent><SelectItem value="papel">Assinado em papel</SelectItem><SelectItem value="eletronica">Aceite eletrônico</SelectItem></SelectContent>
              </Select>
              <Inline asChild gap={2} align="center" className="text-xs"><label htmlFor="nut-termo-confirmo"><Checkbox id="nut-termo-confirmo" checked={ft.data.confirmo} onCheckedChange={(v) => ft.setData('confirmo', v === true)} /> O paciente leu e aceitou este texto</label></Inline>
              <Button type="submit" size="sm" variant="outline" disabled={ft.processing}>Registrar aceite</Button>
            </form>
          </Inline>
        )}
      </Stack>
      <span className="text-sm font-medium">Prescrição de suplementos (Res. CFN 656/2020)</span>
      {prescricoes.map((p) => (
        <Stack key={p.id} gap={1}>
          <Inline gap={2} align="center" wrap className="text-xs text-muted-foreground">
            <span className="font-mono tabular-nums">{dataBR(p.prescrito_em)}</span><span>{p.crn}</span>
            {p.assinatura.situacao === 'valida' && <Badge variant="success">assinado ICP-Brasil · v{p.assinatura.versao}</Badge>}
            {p.assinatura.situacao === 'invalidada' && <Badge variant="danger">assinatura invalidada</Badge>}
          </Inline>
          {p.itens.map((it, i) => <p key={i} className="text-sm">{it.suplemento} ({it.composicao}) · {it.forma} · {it.dose} · {it.frequencia} · {it.duracao}</p>)}
          {p.meu && p.assinatura.situacao !== 'valida' && <AssinarPrescricao id={p.id} />}
        </Stack>
      ))}
      {podeEscrever && (
        <Stack gap={2} asChild>
          <form onSubmit={prescrever} aria-label="Prescrever suplementos">
            <Input type="date" aria-label="Prescrito em" className="w-40" value={fp.data.prescrito_em} onChange={(e) => fp.setData('prescrito_em', e.target.value)} />
            {itens.map((it, i) => (
              <Inline key={i} gap={1} wrap>
                {CAMPOS.map(([k, r]) => <Input key={k} aria-label={r} placeholder={r} className="w-32" value={it[k]} onChange={(e) => setItens(itens.map((x, j) => (j === i ? { ...x, [k]: e.target.value } : x)))} />)}
              </Inline>
            ))}
            <Button type="button" size="sm" variant="ghost" className="self-start" onClick={() => setItens([...itens, novoItem()])}><Plus className="size-4" aria-hidden="true" /> Suplemento</Button>
            <Input aria-label="Orientação" placeholder="Orientação (opcional)" value={fp.data.orientacao} onChange={(e) => fp.setData('orientacao', e.target.value)} />
            <Button type="submit" size="sm" disabled={fp.processing} className="self-start">Prescrever</Button>
          </form>
        </Stack>
      )}
      {Object.entries(erros).map(([k, m]) => <p key={k} className="text-xs text-destructive">{m}</p>)}
    </Stack>
  );
}
