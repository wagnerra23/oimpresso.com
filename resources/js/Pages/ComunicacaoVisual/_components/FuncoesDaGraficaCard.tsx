// Funções da gráfica que nascem desligadas (US-COMVIS-024): quem cuida do cadastro liga uma a uma.
// A lista vem com a página (CatalogoController::index); ligar é PUT /comunicacao-visual/api/recursos/{recurso}.
import { useState } from 'react';
import { ToggleRight } from 'lucide-react';

import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { Inline, Stack } from '@/Components/layout';

export interface Funcao { recurso: string; nome: string; efeito: string; ligado: boolean }

async function gravar(recurso: string, ligado: boolean): Promise<Funcao[]> {
  const csrf = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
  const res = await fetch(`/comunicacao-visual/api/recursos/${recurso}`, {
    method: 'PUT',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
    body: JSON.stringify({ ligado }),
  });
  const data = await res.json().catch(() => null);
  if (!res.ok) throw new Error(data?.message || `Não consegui falar com o servidor agora (erro ${res.status}).`);
  return data.recursos;
}

export function FuncoesDaGraficaCard({ iniciais, aoMudar }: { iniciais: Funcao[]; aoMudar?: () => void }) {
  const [funcoes, setFuncoes] = useState<Funcao[]>(iniciais);
  const [mudando, setMudando] = useState<string | null>(null);
  const [erro, setErro] = useState<string | null>(null);

  async function mudar(f: Funcao, ligado: boolean) {
    setMudando(f.recurso);
    setErro(null);
    try {
      setFuncoes(await gravar(f.recurso, ligado));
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
                    <Label htmlFor={`f-${f.recurso}`} className="text-sm font-medium text-foreground">{f.nome}</Label>
                    <span className="text-sm text-muted-foreground">{f.efeito}</span>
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
