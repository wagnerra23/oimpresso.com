import { useForm } from '@inertiajs/react';
import { toast } from 'sonner';
import { Plus, Save, Trash2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Box, Grid, Inline, Stack } from '@/Components/layout';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';

export interface TurnoLinha {
  dia_semana: number;
  entrada: string;
  saida: string;
  almoco_inicio: string;
  almoco_fim: string;
}

interface TurnoServidor {
  dia_semana: number;
  entrada: string | null;
  saida: string | null;
  almoco_inicio: string | null;
  almoco_fim: string | null;
}

const DIAS = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'];

/**
 * Turnos da escala, editáveis (D-ESC-TURNOS · US-PONTO-021). Um turno por dia da semana;
 * salvar troca o conjunto inteiro (PUT /ponto/escalas/{id}/turnos). Almoço é opcional.
 */
export function TurnosEditor({ escalaId, turnos }: { escalaId: number; turnos: TurnoServidor[] }) {
  const form = useForm<{ turnos: TurnoLinha[] }>({
    turnos: turnos.map((t) => ({
      dia_semana: t.dia_semana,
      entrada: t.entrada ?? '',
      saida: t.saida ?? '',
      almoco_inicio: t.almoco_inicio ?? '',
      almoco_fim: t.almoco_fim ?? '',
    })),
  });

  const linhas = form.data.turnos;
  const usados = new Set(linhas.map((l) => l.dia_semana));
  const livre = [1, 2, 3, 4, 5, 6, 0].find((d) => !usados.has(d));

  const muda = (i: number, campo: keyof TurnoLinha, valor: string | number) =>
    form.setData('turnos', linhas.map((l, j) => (j === i ? { ...l, [campo]: valor } : l)));

  const adiciona = () => {
    if (livre === undefined) return;
    const base = linhas[linhas.length - 1];
    form.setData('turnos', [
      ...linhas,
      base
        ? { ...base, dia_semana: livre }
        : { dia_semana: livre, entrada: '08:00', almoco_inicio: '12:00', almoco_fim: '13:00', saida: '17:00' },
    ]);
  };

  const remove = (i: number) => form.setData('turnos', linhas.filter((_, j) => j !== i));

  const salva = () => {
    form.transform((d) => ({
      turnos: d.turnos.map((l) => ({
        ...l,
        almoco_inicio: l.almoco_inicio || null,
        almoco_fim: l.almoco_fim || null,
      })),
    }));
    form.put(`/ponto/escalas/${escalaId}/turnos`, {
      preserveScroll: true,
      onSuccess: () => toast.success('Turnos salvos.'),
      onError: () => toast.error('Verifique os turnos.'),
    });
  };

  const erro = (i: number, campo: string) =>
    (form.errors as Record<string, string | undefined>)[`turnos.${i}.${campo}`];

  return (
    <Card className="mt-4" data-contract="escalaform-turnos">
      <CardHeader className="pb-3">
        <CardTitle className="text-base">Turnos por dia da semana</CardTitle>
        <CardDescription className="text-xs">
          Um turno por dia. Almoço é opcional; turno que vira a noite (ex.: 19:00 às 07:00) é aceito.
          Intervalos da CLT (Art. 66 e Art. 71) são conferidos na apuração.
        </CardDescription>
      </CardHeader>
      <CardContent>
        <Stack gap={3}>
          {linhas.length === 0 && (
            <p className="text-xs text-muted-foreground">Nenhum turno configurado ainda.</p>
          )}
          {linhas.map((l, i) => (
            <Box key={i} className="rounded-md border p-3" data-testid={`turno-${i}`}>
              <Grid cols={6} gap={2} className="items-end">
                <Stack gap={1}>
                  <Label htmlFor={`turno-${i}-dia`} className="text-xs">Dia</Label>
                  <Select value={String(l.dia_semana)} onValueChange={(v) => muda(i, 'dia_semana', parseInt(v, 10))}>
                    <SelectTrigger id={`turno-${i}-dia`}><SelectValue /></SelectTrigger>
                    <SelectContent>
                      {DIAS.map((nome, d) => (
                        <SelectItem key={d} value={String(d)} disabled={d !== l.dia_semana && usados.has(d)}>
                          {nome}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </Stack>
                {(['entrada', 'almoco_inicio', 'almoco_fim', 'saida'] as const).map((campo) => (
                  <Stack gap={1} key={campo}>
                    <Label htmlFor={`turno-${i}-${campo}`} className="text-xs">
                      {{ entrada: 'Entrada', almoco_inicio: 'Almoço (início)', almoco_fim: 'Almoço (fim)', saida: 'Saída' }[campo]}
                    </Label>
                    <Input
                      id={`turno-${i}-${campo}`}
                      type="time"
                      value={l[campo]}
                      onChange={(e) => muda(i, campo, e.target.value)}
                      aria-invalid={!!erro(i, campo)}
                    />
                  </Stack>
                ))}
                <Inline justify="end">
                  <Button type="button" variant="ghost" size="sm" onClick={() => remove(i)} aria-label={`Remover turno de ${DIAS[l.dia_semana]}`}>
                    <Trash2 size={14} aria-hidden />
                  </Button>
                </Inline>
              </Grid>
              {['dia_semana', 'entrada', 'almoco_inicio', 'almoco_fim', 'saida'].map((c) =>
                erro(i, c) ? <p key={c} className="text-xs text-destructive mt-1">{erro(i, c)}</p> : null,
              )}
            </Box>
          ))}
          <Inline gap={2} justify="between">
            <Button type="button" variant="outline" size="sm" onClick={adiciona} disabled={livre === undefined} className="gap-1.5">
              <Plus size={14} aria-hidden /> Adicionar dia
            </Button>
            <Button type="button" size="sm" onClick={salva} disabled={form.processing} className="gap-1.5" data-testid="turnos-salvar">
              <Save size={14} aria-hidden /> {form.processing ? 'Salvando…' : 'Salvar turnos'}
            </Button>
          </Inline>
        </Stack>
      </CardContent>
    </Card>
  );
}
