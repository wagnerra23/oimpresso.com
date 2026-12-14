// Checklist de direitos com encaminhamentos à rede (US-SS-004). As regras são do Modules/Direitos
// (ChecklistDireitos, versionadas) e chegam na prop `checklist`; aqui só se marca, se vê o que pode se
// aplicar e se encaminha. O servidor confere a regra de novo ao gravar. Layout só por primitivos (ADR 0253).
import { useForm } from '@inertiajs/react';
import { useMemo, useState, type FormEvent } from 'react';
import { Send } from 'lucide-react';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';

export interface ChecklistDireitos {
  versao: string;
  perguntas: { chave: string; texto: string }[];
  direitos: { chave: string; titulo: string; sim: string[]; nao: string[]; destino: string }[];
}

export interface EncaminhamentoTela {
  id: number;
  direito: string;
  titulo: string;
  regra_versao: string;
  destino: string;
  situacao: string;
  situacao_rotulo: string;
  seguintes: { situacao: string; rotulo: string }[];
  retorno: string | null;
  retorno_em: string | null;
  em: string | null;
}

const OPCOES = { preserveScroll: true };
const VARIANTE: Record<string, 'neutral' | 'warning' | 'success' | 'destructive'> = {
  enviado: 'neutral', em_andamento: 'warning', atendido: 'success', nao_atendido: 'destructive',
};

function Encaminhar({ planoId, direito, respostas }: { planoId: number; direito: ChecklistDireitos['direitos'][number]; respostas: Record<string, boolean> }) {
  const form = useForm({ direito: direito.chave, respostas, destino: direito.destino });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({ ...d, respostas }));
    form.post(`/servico-social/casos/${planoId}/encaminhamentos`, OPCOES);
  };

  return (
    <Inline gap={2} align="center" wrap asChild>
      <form onSubmit={enviar}>
        <span className="min-w-48 flex-1 text-sm">{direito.titulo}</span>
        <Label htmlFor={`ss-enc-dest-${direito.chave}`} className="sr-only">Destino na rede</Label>
        <Input id={`ss-enc-dest-${direito.chave}`} className="w-56" value={form.data.destino} onChange={(e) => form.setData('destino', e.target.value)} />
        <Button type="submit" size="sm" variant="outline" disabled={form.processing}><Send className="size-4" aria-hidden="true" /> Encaminhar</Button>
        {(form.errors.direito || form.errors.destino) && <p className="w-full text-xs text-destructive">{form.errors.direito ?? form.errors.destino}</p>}
      </form>
    </Inline>
  );
}

function Situacao({ enc }: { enc: EncaminhamentoTela }) {
  const form = useForm({ situacao: enc.seguintes[0]?.situacao ?? '', retorno: '', retorno_em: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/servico-social/encaminhamentos/${enc.id}/situacao`, { ...OPCOES, onSuccess: () => form.reset('retorno') });
  };
  if (enc.seguintes.length === 0) return null;

  return (
    <Stack gap={2} asChild>
      <form onSubmit={enviar}>
        <Inline gap={2} wrap>
          <Select value={form.data.situacao} onValueChange={(v) => form.setData('situacao', v)}>
            <SelectTrigger aria-label="Nova situação" className="w-44"><SelectValue /></SelectTrigger>
            <SelectContent>{enc.seguintes.map((s) => <SelectItem key={s.situacao} value={s.situacao}>{s.rotulo}</SelectItem>)}</SelectContent>
          </Select>
          <Label htmlFor={`ss-enc-em-${enc.id}`} className="sr-only">Data do retorno</Label>
          <Input id={`ss-enc-em-${enc.id}`} type="date" className="w-40" value={form.data.retorno_em} onChange={(e) => form.setData('retorno_em', e.target.value)} />
        </Inline>
        <Label htmlFor={`ss-enc-ret-${enc.id}`} className="sr-only">Retorno da rede</Label>
        <Textarea id={`ss-enc-ret-${enc.id}`} rows={2} placeholder="Retorno da rede" value={form.data.retorno} onChange={(e) => form.setData('retorno', e.target.value)} />
        {(form.errors.situacao || form.errors.retorno || form.errors.retorno_em) && (
          <p className="text-xs text-destructive">{form.errors.situacao ?? form.errors.retorno ?? form.errors.retorno_em}</p>
        )}
        <Inline justify="end"><Button type="submit" size="sm" disabled={form.processing}>Atualizar</Button></Inline>
      </form>
    </Stack>
  );
}

export default function Encaminhamentos({ planoId, checklist, encaminhamentos, podeEscrever }: {
  planoId: number; checklist: ChecklistDireitos; encaminhamentos: EncaminhamentoTela[]; podeEscrever: boolean;
}) {
  const [respostas, setRespostas] = useState<Record<string, boolean>>({});
  const aplicaveis = useMemo(
    () => checklist.direitos.filter((d) => d.sim.every((k) => respostas[k] === true) && d.nao.every((k) => respostas[k] === false)),
    [checklist, respostas],
  );
  const marcar = (chave: string, v: string) => setRespostas((r) => {
    const n = { ...r };
    if (v === 'sim') n[chave] = true;
    else if (v === 'nao') n[chave] = false;
    else delete n[chave];
    return n;
  });

  return (
    <Stack gap={3}>
      <p className="text-xs text-muted-foreground">Regras do checklist de direitos (versão {checklist.versao}). O resultado diz o que pode se aplicar, nunca que a pessoa tem o direito: quem decide é o órgão.</p>
      {podeEscrever && (
        <>
          <Stack gap={2}>
            {checklist.perguntas.map((p) => (
              <Inline key={p.chave} gap={2} align="center" justify="between">
                <Label htmlFor={`ss-chk-${p.chave}`} className="flex-1 text-sm font-normal">{p.texto}</Label>
                <Select value={respostas[p.chave] === true ? 'sim' : respostas[p.chave] === false ? 'nao' : 'sem'} onValueChange={(v) => marcar(p.chave, v)}>
                  <SelectTrigger id={`ss-chk-${p.chave}`} className="w-28"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SelectItem value="sem">—</SelectItem>
                    <SelectItem value="sim">Sim</SelectItem>
                    <SelectItem value="nao">Não</SelectItem>
                  </SelectContent>
                </Select>
              </Inline>
            ))}
          </Stack>
          <Stack gap={2} data-contract="ss-aplicaveis">
            <span className="text-sm font-medium">Pode se aplicar</span>
            {aplicaveis.length === 0 ? (
              <p className="text-sm text-muted-foreground">Marque as respostas para ver os direitos que podem se aplicar.</p>
            ) : (
              aplicaveis.map((d) => <Encaminhar key={d.chave} planoId={planoId} direito={d} respostas={respostas} />)
            )}
          </Stack>
        </>
      )}
      {encaminhamentos.length === 0 ? (
        <EmptyState icon="send" title="Nenhum encaminhamento" description="Os encaminhamentos à rede, com a situação e o retorno, aparecem aqui." />
      ) : (
        <Stack gap={0} divider asChild>
          <ol>
            {encaminhamentos.map((e) => (
              <Stack key={e.id} gap={2} className="py-2" asChild>
                <li>
                  <Inline gap={2} align="center" wrap>
                    <span className="text-sm font-medium">{e.titulo}</span>
                    <span className="text-xs text-muted-foreground">→ {e.destino}</span>
                    <Badge variant={VARIANTE[e.situacao] ?? 'neutral'}>{e.situacao_rotulo}</Badge>
                  </Inline>
                  {e.retorno && <p className="whitespace-pre-wrap text-sm">{e.retorno}{e.retorno_em ? ` (${e.retorno_em.split('-').reverse().join('/')})` : ''}</p>}
                  {podeEscrever && <Situacao enc={e} />}
                </li>
              </Stack>
            ))}
          </ol>
        </Stack>
      )}
    </Stack>
  );
}
