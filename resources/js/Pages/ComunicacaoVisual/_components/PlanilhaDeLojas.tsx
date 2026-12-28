/** Planilha das lojas (US-COMVIS-073): ler, dizer qual coluna é qual, ver os erros por linha e só então gravar. */
import { useState } from 'react';
import { Upload } from 'lucide-react';

import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Recusa } from './campo';
import { API, chamar, useAcao } from '../_lib/campo';
import { EscolherUm } from './Formulario';

interface Lida { titulos: string[]; linhas: string[][]; mapa: Record<string, number | null> }
interface Conferida { lojas: { nome: string; codigo: string | null; itens: unknown[] }[]; erros: { linha: number; motivo: string }[] }

export function PlanilhaDeLojas({ campanhaId, campos, comIa }: { campanhaId: number; campos: Record<string, string>; comIa: boolean }) {
  const { ocupado, erro, agir } = useAcao(['campanha']);
  const [lida, setLida] = useState<Lida | null>(null);
  const [conf, setConf] = useState<Conferida | null>(null);
  const [feito, setFeito] = useState<string | null>(null);
  const url = `${API}/campanhas/${campanhaId}`;
  const ler = (f: File) => { const d = new FormData(); d.append('arquivo', f); setConf(null); setFeito(null); void agir(async () => setLida(await chamar<Lida>('POST', `${url}/planilha`, d))); };
  const conferir = () => void agir(async () => setConf(await chamar<Conferida>('POST', `${url}/importar`, { linhas: lida!.linhas, mapa: lida!.mapa })));
  const gravar = () => void agir(async () => {
    const r = await chamar<{ novas: number; mudadas: number; ignoradas: string[] }>('POST', `${url}/importar`, { linhas: lida!.linhas, mapa: lida!.mapa, gravar: true, pular_erros: conf!.erros.length > 0 });
    setFeito(`Lojas novas: ${r.novas}. Atualizadas: ${r.mudadas}.${r.ignoradas.length ? ` Já liberadas, não mudaram: ${r.ignoradas.join(', ')}.` : ''}`);
    setLida(null); setConf(null);
  });
  const sugerir = () => void agir(async () => { const r = await chamar<{ mapa: Record<string, number | null> }>('POST', `${API}/ia/colunas`, { campanha_id: campanhaId, titulos: lida!.titulos, amostra: lida!.linhas.slice(0, 5) }); setConf(null); setLida({ ...lida!, mapa: { ...lida!.mapa, ...r.mapa } }); });
  const colunas = { '-': 'Não tem', ...Object.fromEntries((lida?.titulos ?? []).map((t, i) => [String(i), t || `Coluna ${i + 1}`])) };
  return (
    <Stack gap={3} data-contract="planilha">
      <Inline wrap gap={2}>
        <label className="inline-flex h-9 w-fit cursor-pointer items-center gap-1.5 rounded-md border border-border px-3 text-sm has-[:disabled]:opacity-50">
          <Upload size={15} aria-hidden /> Trazer a planilha das lojas
          <input type="file" accept=".xlsx,.xls,.csv,.ods" className="sr-only" aria-label="Trazer a planilha das lojas" disabled={ocupado} onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) ler(f); }} />
        </label>
        <a className="inline-flex min-h-9 items-center text-sm text-primary underline-offset-2 hover:underline" href="/comunicacao-visual/rede/planilha-modelo">Baixar o modelo de planilha</a>
        {lida && comIa && <Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={sugerir}>Achar as colunas com IA</Button>}
      </Inline>
      <Recusa erro={erro} />
      {feito && <p role="status" className="text-sm">{feito}</p>}
      {lida && (
        <Stack gap={3} className="rounded-lg border bg-muted/30 p-4">
          <p className="text-sm">{lida.linhas.length} linhas lidas. Confira qual coluna é qual; nada foi gravado.</p>
          <Grid cols={2} gap={3} className="lg:grid-cols-4">
            {Object.entries(campos).map(([k, nome]) => <EscolherUm key={k} id={`mp-${k}`} rotulo={nome} valor={lida.mapa[k] == null ? '-' : String(lida.mapa[k])} onMudar={(v) => { setConf(null); setLida({ ...lida, mapa: { ...lida.mapa, [k]: v === '-' ? null : Number(v) } }); }} opcoes={colunas} />)}
          </Grid>
          {!conf && <div><Button type="button" size="sm" disabled={ocupado || lida.mapa.loja == null} onClick={conferir}>Conferir as linhas</Button></div>}
          {conf && (
            <Stack gap={2}>
              <Inline wrap gap={2}><Badge variant="info">{conf.lojas.length} lojas</Badge>{conf.erros.length > 0 && <Badge variant="destructive">{conf.erros.length} com erro</Badge>}</Inline>
              {conf.erros.length > 0 && <ul className="max-h-40 overflow-y-auto text-sm" aria-label="Erros da planilha">{conf.erros.map((x, i) => <li key={i}>{x.linha > 0 ? `Linha ${x.linha}: ` : ''}{x.motivo}</li>)}</ul>}
              <Inline gap={2}><Button type="button" size="sm" disabled={ocupado || conf.lojas.length === 0} onClick={gravar}>{conf.erros.length > 0 ? 'Gravar sem as linhas com erro' : 'Gravar as lojas'}</Button><Button type="button" size="sm" variant="ghost" onClick={() => { setLida(null); setConf(null); }}>Desistir</Button></Inline>
            </Stack>
          )}
        </Stack>
      )}
    </Stack>
  );
}
