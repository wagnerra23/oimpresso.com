// Ficha socioeconômica compatível com o CadÚnico (US-SS-005). O assistente social digita o que está na folha
// resumo do CadÚnico: não há API, então nada é buscado no governo. Só inclusão: salvar registra uma ficha
// nova e a anterior fica no histórico. Layout só por primitivos (ADR 0253).
import { useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';

export interface FichaTela {
  id: number;
  codigo_familiar: string | null;
  cadunico_atualizado_em: string;
  desatualizada: boolean;
  pessoas: number;
  renda_per_capita: number;
  faixa: string | null;
  beneficios: string[];
  moradia: string | null;
  observacao: string | null;
  em: string | null;
  registros: number;
}

export interface OpcoesCadunico {
  faixas: Record<string, string>;
  beneficios: Record<string, string>;
  moradias: Record<string, string>;
}

const dataBR = (iso: string) => iso.split('-').reverse().join('/');
const moedaBR = (n: number) => n.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const SEM = '__sem';

export default function FichaSocioeconomica({ planoId, ficha, opcoes, podeEscrever }: {
  planoId: number; ficha: FichaTela | null; opcoes: OpcoesCadunico; podeEscrever: boolean;
}) {
  const [editando, setEditando] = useState(ficha === null);
  const form = useForm({
    codigo_familiar: ficha?.codigo_familiar ?? '',
    cadunico_atualizado_em: ficha?.cadunico_atualizado_em ?? '',
    pessoas: ficha?.pessoas ?? 1,
    renda_per_capita: ficha?.renda_per_capita ?? 0,
    faixa: ficha?.faixa ?? '',
    beneficios: ficha?.beneficios ?? ([] as string[]),
    moradia: ficha?.moradia ?? '',
    observacao: ficha?.observacao ?? '',
  });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({ ...d, faixa: d.faixa || null, moradia: d.moradia || null }));
    form.post(`/servico-social/casos/${planoId}/ficha`, { preserveScroll: true, onSuccess: () => setEditando(false) });
  };
  const erro = Object.values(form.errors)[0];

  return (
    <Stack gap={3}>
      <p className="text-xs text-muted-foreground">Copie os dados da folha resumo do CadÚnico. Não há integração automática com o CadÚnico. Salvar registra uma ficha nova; a anterior fica no histórico.</p>
      {ficha && !editando && (
        <Stack gap={2} data-contract="ss-ficha-vigente">
          <Inline gap={2} align="center" wrap>
            <span className="text-sm">CadÚnico atualizado em {dataBR(ficha.cadunico_atualizado_em)}</span>
            {ficha.desatualizada ? <Badge variant="warning">atualizar no CRAS</Badge> : <Badge variant="success">em dia</Badge>}
            <span className="text-xs text-muted-foreground">{ficha.registros} registro(s)</span>
          </Inline>
          <Grid gap={2} className="text-sm sm:grid-cols-2">
            <span>Pessoas na família: {ficha.pessoas}</span>
            <span>Renda per capita: {moedaBR(ficha.renda_per_capita)}</span>
            <span>Faixa: {ficha.faixa ? opcoes.faixas[ficha.faixa] : '—'}</span>
            <span>Moradia: {ficha.moradia ? opcoes.moradias[ficha.moradia] : '—'}</span>
            <span className="sm:col-span-2">Benefícios: {ficha.beneficios.length ? ficha.beneficios.map((b) => opcoes.beneficios[b] ?? b).join(', ') : 'nenhum'}</span>
          </Grid>
          {ficha.observacao && <p className="whitespace-pre-wrap text-sm">{ficha.observacao}</p>}
          {podeEscrever && <Inline justify="end"><Button size="sm" variant="outline" onClick={() => setEditando(true)}>Registrar de novo</Button></Inline>}
        </Stack>
      )}
      {podeEscrever && editando && (
        <Stack gap={3} asChild>
          <form onSubmit={enviar}>
            <Grid gap={3} className="sm:grid-cols-2">
              <Stack gap={1}>
                <Label htmlFor="ss-ficha-data">Última atualização no CadÚnico</Label>
                <Input id="ss-ficha-data" type="date" value={form.data.cadunico_atualizado_em} onChange={(e) => form.setData('cadunico_atualizado_em', e.target.value)} />
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="ss-ficha-codigo">Código familiar (opcional)</Label>
                <Input id="ss-ficha-codigo" value={form.data.codigo_familiar} onChange={(e) => form.setData('codigo_familiar', e.target.value)} />
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="ss-ficha-pessoas">Pessoas na família</Label>
                <Input id="ss-ficha-pessoas" type="number" min={1} max={30} value={form.data.pessoas} onChange={(e) => form.setData('pessoas', Number(e.target.value))} />
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="ss-ficha-renda">Renda per capita</Label>
                <NumericInputPtBR id="ss-ficha-renda" value={form.data.renda_per_capita} onChange={(n) => form.setData('renda_per_capita', n)} />
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="ss-ficha-faixa">Faixa de renda</Label>
                <Select value={form.data.faixa || SEM} onValueChange={(v) => form.setData('faixa', v === SEM ? '' : v)}>
                  <SelectTrigger id="ss-ficha-faixa"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SelectItem value={SEM}>—</SelectItem>
                    {Object.entries(opcoes.faixas).map(([k, r]) => <SelectItem key={k} value={k}>{r}</SelectItem>)}
                  </SelectContent>
                </Select>
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="ss-ficha-moradia">Moradia</Label>
                <Select value={form.data.moradia || SEM} onValueChange={(v) => form.setData('moradia', v === SEM ? '' : v)}>
                  <SelectTrigger id="ss-ficha-moradia"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SelectItem value={SEM}>—</SelectItem>
                    {Object.entries(opcoes.moradias).map(([k, r]) => <SelectItem key={k} value={k}>{r}</SelectItem>)}
                  </SelectContent>
                </Select>
              </Stack>
            </Grid>
            <Stack gap={1}>
              <span className="text-sm font-medium">Benefícios que a família recebe</span>
              <Inline gap={3} wrap>
                {Object.entries(opcoes.beneficios).map(([k, r]) => (
                  <Inline key={k} gap={2} align="center">
                    <Checkbox id={`ss-ficha-b-${k}`} checked={form.data.beneficios.includes(k)}
                      onCheckedChange={(v) => form.setData('beneficios', v ? [...form.data.beneficios, k] : form.data.beneficios.filter((x) => x !== k))} />
                    <Label htmlFor={`ss-ficha-b-${k}`} className="font-normal">{r}</Label>
                  </Inline>
                ))}
              </Inline>
            </Stack>
            <Stack gap={1}>
              <Label htmlFor="ss-ficha-obs">Observação (opcional)</Label>
              <Textarea id="ss-ficha-obs" rows={2} value={form.data.observacao} onChange={(e) => form.setData('observacao', e.target.value)} />
            </Stack>
            {erro && <p className="text-xs text-destructive">{erro}</p>}
            <Inline gap={2} justify="end">
              {ficha && <Button type="button" variant="ghost" onClick={() => setEditando(false)}>Cancelar</Button>}
              <Button type="submit" size="sm" disabled={form.processing || form.data.cadunico_atualizado_em === ''}>Registrar ficha</Button>
            </Inline>
          </form>
        </Stack>
      )}
      {!ficha && !podeEscrever && <p className="text-sm text-muted-foreground">Nenhuma ficha registrada.</p>}
    </Stack>
  );
}
