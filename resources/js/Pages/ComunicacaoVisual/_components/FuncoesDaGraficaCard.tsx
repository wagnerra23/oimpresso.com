// Funções da gráfica (US-COMVIS-024): nascem ligadas em quem tem o pacote (US-COMVIS-088) e quem cuida do cadastro liga e desliga uma a uma.
// A lista vem com a página (CatalogoController::index); ligar é PUT /comunicacao-visual/api/recursos/{recurso}.
import { useEffect, useState } from 'react';
import { ToggleRight } from 'lucide-react';

import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { Inline, Stack } from '@/Components/layout';
import { parseDecimalPtBR } from '@/Lib/numberPtBR';

export interface Funcao { recurso: string; nome: string; efeito: string; ligado: boolean; so_administrador?: boolean; aviso?: string | null; ajuste?: { campo: string; rotulo: string; valor: number | null } | null }

async function mandar(caminho: string, corpo: Record<string, unknown>) {
  const csrf = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
  const res = await fetch(`/comunicacao-visual/api/recursos/${caminho}`, {
    method: 'PUT',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
    body: JSON.stringify(corpo),
  });
  const data = await res.json().catch(() => null);
  if (!res.ok) throw new Error(data?.message || `Não consegui falar com o servidor agora (erro ${res.status}).`);
  return data;
}

/** O número que a função deixa escolher, como o sinal pedido para produzir. */
function Ajuste({ recurso, ajuste, onErro }: { recurso: string; ajuste: NonNullable<Funcao['ajuste']>; onErro: (m: string | null) => void }) {
  const [valor, setValor] = useState(ajuste.valor === null ? '' : String(ajuste.valor).replace('.', ','));
  const [salvo, setSalvo] = useState(false);
  async function salvar() {
    onErro(null);
    try { await mandar(`${recurso}/ajustes`, { [ajuste.campo]: valor.trim() === '' ? '' : String(parseDecimalPtBR(valor)) }); setSalvo(true); } catch (e) { onErro(e instanceof Error ? e.message : 'Falha ao gravar.'); }
  }
  return (
    <form className="pt-1" onSubmit={(e) => { e.preventDefault(); void salvar(); }}>
      <Label htmlFor={`a-${recurso}`} className="text-xs text-muted-foreground">{ajuste.rotulo}</Label>
      <Inline gap={2}>
        <Input id={`a-${recurso}`} inputMode="decimal" className="h-8 w-28!" value={valor} onChange={(e) => { setValor(e.target.value); setSalvo(false); }} />
        <Button type="submit" size="sm" variant="outline" disabled={valor.trim() === '' || salvo}>{salvo ? 'Salvo' : 'Salvar'}</Button>
      </Inline>
    </form>
  );
}

export function FuncoesDaGraficaCard({ iniciais, aoMudar }: { iniciais: Funcao[]; aoMudar?: () => void }) {
  const [funcoes, setFuncoes] = useState<Funcao[]>(iniciais);
  useEffect(() => setFuncoes(iniciais), [iniciais]); // o aviso muda quando o material passa a controlar estoque
  const [mudando, setMudando] = useState<string | null>(null);
  const [erro, setErro] = useState<string | null>(null);

  async function mudar(f: Funcao, ligado: boolean) {
    setMudando(f.recurso);
    setErro(null);
    try {
      setFuncoes((await mandar(f.recurso, { ligado })).recursos);
      aoMudar?.();
    } catch (e) {
      setErro(e instanceof Error ? e.message : 'Falha ao gravar.');
    } finally {
      setMudando(null);
    }
  }

  return (
    <Card data-contract="funcoes">
      <CardHeader>
        <CardTitle className="text-sm font-medium">
          <Inline asChild gap={2}>
            <span><ToggleRight className="h-4 w-4 text-primary" aria-hidden="true" /> Funções da gráfica</span>
          </Inline>
        </CardTitle>
      </CardHeader>
      <CardContent>
        <Stack gap={3}>
          <p className="text-sm text-muted-foreground">Cada função vale para toda a empresa. Desligada, as telas ficam como sempre foram.</p>
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
          <ul className="divide-y divide-border">
            {funcoes.map((f) => (
              <Inline asChild key={f.recurso} align="start" gap={4}>
                <li className="py-3">
                  <Stack gap={1} className="min-w-0 flex-1">
                    <Inline wrap gap={2}><Label htmlFor={`f-${f.recurso}`} className="text-sm font-medium text-foreground">{f.nome}</Label>{f.so_administrador && <Badge variant="outline">Só o administrador liga</Badge>}</Inline>
                    <span className="text-sm text-muted-foreground">{f.efeito}</span>
                    {f.aviso && <span className="text-sm text-warning-fg" data-contract="aviso-da-funcao">{f.aviso}</span>}
                    {f.ajuste && <Ajuste recurso={f.recurso} ajuste={f.ajuste} onErro={setErro} />}
                  </Stack>
                  <Switch id={`f-${f.recurso}`} checked={f.ligado} disabled={mudando !== null} onCheckedChange={(v) => mudar(f, v)} />
                </li>
              </Inline>
            ))}
          </ul>
        </Stack>
      </CardContent>
    </Card>
  );
}
