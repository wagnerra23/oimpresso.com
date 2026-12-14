// Recordatório 24h e plano alimentar por porções (US-NUT-003 · UC-NUTP-08). Sem cálculo de nutrientes:
// a TACO só entra com os termos de reuso conferidos (`taco_liberada`), e até lá tudo é texto e porção.
import { useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Plus } from 'lucide-react';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Textarea } from '@/Components/ui/textarea';
import { dataBR } from './tipos';

export interface ItemRecordatorio { refeicao: string; horario: string | null; alimento: string; quantidade: string }
export interface Recordatorio { id: number; dia: string; itens: ItemRecordatorio[] }
export interface RefeicaoPlano { refeicao: string; horario: string | null; itens: { alimento: string; porcao: string }[] }
export interface PlanoAlimentarVigente { id: number; vigente_desde: string; refeicoes: RefeicaoPlano[]; orientacao: string | null; crn: string }

type Linha = { refeicao: string; horario: string; alimento: string; qtd: string };
const vazia = (): Linha => ({ refeicao: '', horario: '', alimento: '', qtd: '' });
const hoje = () => new Date().toISOString().slice(0, 10);

function Linhas({ linhas, onChange, rotuloQtd }: { linhas: Linha[]; onChange: (l: Linha[]) => void; rotuloQtd: string }) {
  const mudar = (i: number, k: keyof Linha, v: string) => onChange(linhas.map((l, j) => (j === i ? { ...l, [k]: v } : l)));
  return (
    <Stack gap={1}>
      {linhas.map((l, i) => (
        <Inline key={i} gap={1} wrap>
          <Input aria-label="Refeição" placeholder="Refeição" className="w-32" value={l.refeicao} onChange={(e) => mudar(i, 'refeicao', e.target.value)} />
          <Input aria-label="Horário" type="time" className="w-28" value={l.horario} onChange={(e) => mudar(i, 'horario', e.target.value)} />
          <Input aria-label="Alimento" placeholder="Alimento" className="w-48" value={l.alimento} onChange={(e) => mudar(i, 'alimento', e.target.value)} />
          <Input aria-label={rotuloQtd} placeholder={rotuloQtd} className="w-32" value={l.qtd} onChange={(e) => mudar(i, 'qtd', e.target.value)} />
        </Inline>
      ))}
      <Button type="button" size="sm" variant="ghost" className="self-start" onClick={() => onChange([...linhas, vazia()])}><Plus className="size-4" aria-hidden="true" /> Linha</Button>
    </Stack>
  );
}

export function PlanoAlimentarNutricao({ planoId, plano, recordatorios, podeEscrever, tacoLiberada }: { planoId: number; plano: PlanoAlimentarVigente | null; recordatorios: Recordatorio[]; podeEscrever: boolean; tacoLiberada: boolean }) {
  const [rec, setRec] = useState<Linha[]>([vazia()]);
  const [pres, setPres] = useState<Linha[]>([vazia()]);
  const fr = useForm({ dia: hoje() });
  const fp = useForm({ vigente_desde: hoje(), orientacao: '' });
  const usadas = (ls: Linha[]) => ls.filter((l) => l.alimento.trim() !== '');
  const gravarRec = (e: FormEvent) => {
    e.preventDefault();
    fr.transform((d) => ({ ...d, itens: usadas(rec).map((l) => ({ refeicao: l.refeicao, horario: l.horario || null, alimento: l.alimento, quantidade: l.qtd })) }));
    fr.post(`/nutricao/planos/${planoId}/recordatorios`, { preserveScroll: true, onSuccess: () => setRec([vazia()]) });
  };
  const prescrever = (e: FormEvent) => {
    e.preventDefault();
    const grupos = new Map<string, RefeicaoPlano>();
    usadas(pres).forEach((l) => {
      const g = grupos.get(l.refeicao) ?? { refeicao: l.refeicao, horario: l.horario || null, itens: [] };
      g.itens.push({ alimento: l.alimento, porcao: l.qtd });
      grupos.set(l.refeicao, g);
    });
    fp.transform((d) => ({ ...d, refeicoes: [...grupos.values()] }));
    fp.post(`/nutricao/planos/${planoId}/planos-alimentares`, { preserveScroll: true, onSuccess: () => setPres([vazia()]) });
  };
  const erros = { ...fr.errors, ...fp.errors } as Record<string, string>;

  return (
    <Stack gap={3}>
      {!tacoLiberada && <p className="text-xs text-muted-foreground">Plano por alimento e porção. O cálculo de nutrientes pela TACO fica desligado até os termos de reuso serem conferidos.</p>}
      {plano === null ? (
        <EmptyState icon="utensils" title="Sem plano alimentar" description="O plano prescrito aparece aqui e no app do paciente." />
      ) : (
        <Stack gap={1} data-contract="nut-plano-vigente">
          <span className="text-xs text-muted-foreground">Vigente desde {dataBR(plano.vigente_desde)} · {plano.crn}</span>
          {plano.refeicoes.map((r, i) => (
            <p key={i} className="text-sm"><strong>{r.refeicao}{r.horario ? ` · ${r.horario}` : ''}:</strong> {r.itens.map((it) => `${it.alimento} (${it.porcao})`).join('; ')}</p>
          ))}
          {plano.orientacao && <p className="whitespace-pre-wrap text-sm text-muted-foreground">{plano.orientacao}</p>}
        </Stack>
      )}
      {podeEscrever && (
        <Stack gap={2} asChild>
          <form onSubmit={prescrever} aria-label="Prescrever plano alimentar">
            <span className="text-sm font-medium">Prescrever plano (vigente desde)</span>
            <Input type="date" aria-label="Vigente desde" className="w-40" value={fp.data.vigente_desde} onChange={(e) => fp.setData('vigente_desde', e.target.value)} />
            <Linhas linhas={pres} onChange={setPres} rotuloQtd="Porção" />
            <Textarea aria-label="Orientação" placeholder="Orientação geral (opcional)" rows={2} value={fp.data.orientacao} onChange={(e) => fp.setData('orientacao', e.target.value)} />
            <Button type="submit" size="sm" disabled={fp.processing} className="self-start">Prescrever</Button>
          </form>
        </Stack>
      )}
      <span className="text-sm font-medium">Recordatório 24h</span>
      {recordatorios.map((r) => (
        <p key={r.id} className="text-sm"><span className="font-mono tabular-nums">{dataBR(r.dia)}</span> · {r.itens.map((it) => `${it.refeicao}: ${it.alimento} (${it.quantidade})`).join('; ')}</p>
      ))}
      {podeEscrever && (
        <Stack gap={2} asChild>
          <form onSubmit={gravarRec} aria-label="Gravar recordatório 24h">
            <Input type="date" aria-label="Dia lembrado" className="w-40" value={fr.data.dia} onChange={(e) => fr.setData('dia', e.target.value)} />
            <Linhas linhas={rec} onChange={setRec} rotuloQtd="Quantidade" />
            <Button type="submit" size="sm" variant="outline" disabled={fr.processing} className="self-start">Gravar recordatório</Button>
          </form>
        </Stack>
      )}
      {Object.entries(erros).map(([k, m]) => <p key={k} className="text-xs text-destructive">{m}</p>)}
    </Stack>
  );
}
