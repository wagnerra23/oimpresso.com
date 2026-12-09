// Encerrar e exportar o caso do escritório (US-JURIDICO-021). Decisão [W] de 2026-12-08: encerrar não apaga
// nada nem marca para descarte; exportar entrega o caso completo em ZIP e vale sempre, inclusive em só leitura.
import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Download } from 'lucide-react';
import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { CampoJuridico, ErroJuridico, SecaoJuridica } from './AcoesDoCaso';

export interface OpcaoResultado {
  value: string;
  label: string;
}

/** Link de download do ZIP do caso. GET comum: o navegador baixa o arquivo (visita Inertia quebraria). */
export function ExportarCaso({ casoId }: { casoId: number }) {
  return (
    <Button variant="outline" size="sm" asChild>
      <a href={`/juridico/escritorio/casos/${casoId}/exportar`}>
        <Download className="mr-1 h-4 w-4" aria-hidden />
        Exportar caso
      </a>
    </Button>
  );
}

export function SecaoEncerramento({ casoId, encerrado, resultados }: { casoId: number; encerrado: boolean; resultados: OpcaoResultado[] }) {
  const form = useForm({ resultado: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/juridico/escritorio/casos/${casoId}/encerrar`, { preserveScroll: true });
  };

  return (
    <SecaoJuridica titulo="Encerrar o caso" id="encerramento">
      {encerrado ? (
        <p className="text-sm text-muted-foreground">Caso encerrado. Nada foi apagado: exporte o caso completo quando quiser.</p>
      ) : (
        <form onSubmit={enviar}>
          <Inline gap={2} align="end" wrap>
            <CampoJuridico id="resultado" rotulo="Como o caso terminou">
              <Select value={form.data.resultado} onValueChange={(v) => form.setData('resultado', v)}>
                <SelectTrigger id="resultado" className="w-56">
                  <SelectValue placeholder="Escolha o resultado" />
                </SelectTrigger>
                <SelectContent>
                  {resultados
                    .filter((r) => r.value)
                    .map((r) => (
                      <SelectItem key={r.value} value={r.value}>
                        {r.label}
                      </SelectItem>
                    ))}
                </SelectContent>
              </Select>
            </CampoJuridico>
            <Button type="submit" variant="outline" disabled={form.processing || !form.data.resultado}>
              Encerrar caso
            </Button>
          </Inline>
          <ErroJuridico msg={form.errors.resultado} />
          <p className="mt-2 text-xs text-muted-foreground">Encerrar não apaga o caso, as provas nem o registro de acesso.</p>
        </form>
      )}
    </SecaoJuridica>
  );
}
