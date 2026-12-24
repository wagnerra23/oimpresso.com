import { useState } from 'react';
import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import { Pencil } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { Box, Grid, Inline, Stack } from '@/Components/layout';
import {
  Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger,
} from '@/Components/ui/dialog';

export interface Faixa { tipo: 'int' | 'float' | 'bool'; min: number | null; max: number | null }

export interface CampoEditavel { chave: string; rotulo: string; unidade?: string; artigo?: string }

/**
 * Editor dos parâmetros de um bloco (CLT ou banco de horas) da empresa — US-PONTO-022.
 * Cada campo mostra a faixa que a lei permite; o servidor valida de novo.
 */
export function EditarParametros({
  titulo, bloco, campos, valores, faixas, loja,
}: {
  titulo: string;
  bloco: 'clt' | 'banco_horas' | 'apuracao' | 'aprovacao';
  campos: CampoEditavel[];
  valores: object;
  faixas: Record<string, Faixa>;
  /** Regra só desta loja; sem ela, a da empresa. */
  loja?: { id: number; name: string };
}) {
  const inicial = () =>
    Object.fromEntries(campos.map((c) => [c.chave, (valores as Record<string, unknown>)[c.chave.split('.')[1] ?? '']]));
  const [aberto, setAberto] = useState(false);
  const [dados, setDados] = useState<Record<string, unknown>>(inicial);
  const [erros, setErros] = useState<Record<string, string>>({});
  const [salvando, setSalvando] = useState(false);

  const salva = () => {
    setSalvando(true);
    const valoresEnviados: Record<string, string | number | boolean> = Object.fromEntries(
      Object.entries(dados).map(([k, v]) => [k.replace('.', '__'), v as string | number | boolean]),
    );
    router.put('/ponto/configuracoes', { valores: valoresEnviados, ...(loja ? { loja: loja.id } : {}) }, {
      preserveScroll: true,
      onSuccess: () => { setAberto(false); setErros({}); toast.success('Configuração salva.'); },
      onError: (e) => { setErros(e as Record<string, string>); toast.error('Verifique os valores.'); },
      onFinish: () => setSalvando(false),
    });
  };

  return (
    <Dialog open={aberto} onOpenChange={(o) => { setAberto(o); if (o) { setDados(inicial()); setErros({}); } }}>
      <DialogTrigger asChild>
        <Button variant="outline" size="sm" className="gap-1.5" data-testid={`editar-${bloco}`}>
          <Pencil size={14} aria-hidden /> Editar
        </Button>
      </DialogTrigger>
      <DialogContent className="max-w-xl">
        <DialogHeader>
          <DialogTitle>{titulo}</DialogTitle>
          <DialogDescription>
            Vale para {loja ? `quem trabalha em ${loja.name}` : 'a sua empresa'}, nas próximas apurações. Dias já apurados só mudam se forem reapurados.
          </DialogDescription>
        </DialogHeader>
        <Stack gap={3}>
          {campos.map((c) => {
            const f = faixas[c.chave];
            const erro = erros[`valores.${c.chave.replace('.', '__')}`];
            const id = `param-${c.chave.replace('.', '-')}`;
            return (
              <Box key={c.chave}>
                <Grid cols={2} gap={2} className="items-center">
                  <Label htmlFor={id} className="text-sm">
                    {c.rotulo} {c.artigo && <small className="text-muted-foreground">({c.artigo})</small>}
                  </Label>
                  {f?.tipo === 'bool' ? (
                    <Inline gap={2} align="center">
                      <Switch id={id} checked={!!dados[c.chave]} onCheckedChange={(v) => setDados({ ...dados, [c.chave]: v })} />
                      <span className="text-sm">{dados[c.chave] ? 'Sim' : 'Não'}</span>
                    </Inline>
                  ) : (
                    <Stack gap={1}>
                      <Inline gap={2} align="center">
                        <Input
                          id={id}
                          type="number"
                          min={f?.min ?? undefined}
                          max={f?.max ?? undefined}
                          step={f?.tipo === 'float' ? 0.1 : 1}
                          value={String(dados[c.chave] ?? '')}
                          onChange={(e) => setDados({ ...dados, [c.chave]: e.target.value === '' ? '' : Number(e.target.value) })}
                          aria-invalid={!!erro}
                          className="w-28"
                        />
                        {c.unidade && <span className="text-sm text-muted-foreground">{c.unidade}</span>}
                      </Inline>
                      {f && <small className="text-xs text-muted-foreground">De {f.min} a {f.max}</small>}
                    </Stack>
                  )}
                </Grid>
                {erro && <p className="text-xs text-destructive mt-1">{erro}</p>}
              </Box>
            );
          })}
        </Stack>
        <DialogFooter>
          <Button variant="outline" onClick={() => setAberto(false)} disabled={salvando}>Cancelar</Button>
          <Button onClick={salva} disabled={salvando} data-testid={`salvar-${bloco}`}>
            {salvando ? 'Salvando…' : 'Salvar'}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
