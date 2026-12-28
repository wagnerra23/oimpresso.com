// Importar o extrato do canal em dois passos: escolher o arquivo e apontar as colunas. A escolha fica guardada para o próximo.
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Grid, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import Tabela from '../../_shared/Tabela';
import { primeiroErro } from '../../_shared/texto';

interface Lido { linha: number; titulos: string[]; exemplos: string[][]; colunas: Record<string, string> }
interface Feito { novas: number; repetidas: number; recusadas: { linha: number; motivo: string }[] }
const NENHUMA = '__nenhuma';

export default function ImportarExtrato({ canal, nomeDoCanal, campos, obrigatorios, onFechar, onFeito }: {
  canal: string; nomeDoCanal: string; campos: Record<string, string>; obrigatorios: string[]; onFechar: () => void; onFeito: () => void;
}) {
  const [arquivo, setArquivo] = useState<File | null>(null);
  const [lido, setLido] = useState<Lido | null>(null);
  const [linha, setLinha] = useState('');
  const [colunas, setColunas] = useState<Record<string, string>>({});
  const [feito, setFeito] = useState<Feito | null>(null);
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const falta = obrigatorios.filter((c) => !colunas[c]);

  const corpo = (a: File, mais: Record<string, string>) => {
    const f = new FormData();
    f.append('canal', canal); f.append('arquivo', a);
    Object.entries(mais).forEach(([k, v]) => f.append(k, v));
    return f;
  };
  async function ler(a: File, n = '') {
    setOcupado(true); setErro(''); setFeito(null);
    const r = await enviarJson<Lido>('/loja/repasses/ler', corpo(a, n ? { linha: n } : {}));
    setOcupado(false);
    if (!r.ok) { setErro(primeiroErro(r.erros)); return; }
    setLido(r.dados); setLinha(String(r.dados.linha)); setColunas(r.dados.colunas);
  }
  async function importar() {
    if (!arquivo || !lido) return;
    setOcupado(true); setErro('');
    const r = await enviarJson<Feito>('/loja/repasses/importar', corpo(arquivo, { linha: String(lido.linha), ...Object.fromEntries(Object.entries(colunas).map(([c, t]) => [`colunas[${c}]`, t])) }));
    setOcupado(false);
    if (!r.ok) { setErro(primeiroErro(r.erros)); return; }
    setFeito(r.dados); onFeito();
  }

  return (
    <Sheet open onOpenChange={(a) => !a && onFechar()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-2xl">
        <SheetHeader>
          <SheetTitle>Importar extrato: {nomeDoCanal}</SheetTitle>
          <SheetDescription>Baixe o extrato de repasses no painel do canal, em CSV ou Excel. Nada é lançado no Financeiro.</SheetDescription>
        </SheetHeader>
        <Stack gap={4} align="stretch" className="px-4 pb-6">
          <Stack gap={1} align="stretch">
            <Label htmlFor="rep-arquivo">Arquivo do extrato</Label>
            <Input id="rep-arquivo" type="file" accept=".csv,.txt,.xlsx,.xls" onChange={(e) => { const a = e.target.files?.[0] ?? null; setArquivo(a); setLido(null); if (a) void ler(a); }} />
          </Stack>
          {lido && !feito && (
            <>
              <Stack gap={1} align="stretch">
                <Label htmlFor="rep-linha">Os títulos das colunas estão na linha</Label>
                <Input id="rep-linha" inputMode="numeric" className="w-24!" value={linha} onChange={(e) => setLinha(e.target.value.replace(/\D/g, ''))} onBlur={() => { if (arquivo && linha && linha !== String(lido.linha)) void ler(arquivo, linha); }} />
              </Stack>
              <Grid fit="sm" gap={3}>
                {Object.entries(campos).map(([campo, nome]) => (
                  <Stack key={campo} gap={1} align="stretch">
                    <Label htmlFor={`rep-${campo}`}>{nome}{obrigatorios.includes(campo) ? '' : ' (se tiver)'}</Label>
                    <Select value={colunas[campo] ?? NENHUMA} onValueChange={(v) => setColunas((c) => { const n = { ...c }; if (v === NENHUMA) delete n[campo]; else n[campo] = v; return n; })}>
                      <SelectTrigger id={`rep-${campo}`}><SelectValue /></SelectTrigger>
                      <SelectContent><SelectItem value={NENHUMA}>Não tem</SelectItem>{lido.titulos.map((t) => <SelectItem key={t} value={t}>{t}</SelectItem>)}</SelectContent>
                    </Select>
                  </Stack>
                ))}
              </Grid>
              <Tabela legenda="Começo do arquivo" colunas={lido.titulos.map((t, n) => ({ titulo: t, ver: (l: string[]) => l[n] ?? '' }))} linhas={lido.exemplos} chave={(_, n) => n} />
            </>
          )}
          {feito && (
            <Stack gap={1} align="start">
              <p role="status" className="text-sm font-medium">{feito.novas === 0 ? 'Nada novo: este extrato já tinha entrado.' : `${feito.novas} ${feito.novas === 1 ? 'linha entrou' : 'linhas entraram'}.`}{feito.novas > 0 && feito.repetidas > 0 ? ` ${feito.repetidas} já tinham entrado antes.` : ''}</p>
              {feito.recusadas.map((r) => <p key={r.linha} className="text-xs text-muted-foreground">Linha {r.linha} ficou de fora: {r.motivo}</p>)}
            </Stack>
          )}
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        </Stack>
        <SheetFooter className="mt-6">
          <Button variant="outline" onClick={onFechar}>{feito ? 'Ver a conferência' : 'Voltar'}</Button>
          {lido && !feito && <Button disabled={ocupado || falta.length > 0} onClick={() => void importar()}>Importar</Button>}
        </SheetFooter>
      </SheetContent>
    </Sheet>
  );
}
