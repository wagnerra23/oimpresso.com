// TrazerRetornoInter.tsx — escolher o arquivo já abre a conferência (UC-PGCNAB-23). Nada é aplicado aqui: a rota de
// envio só guarda o arquivo, e quem aplica é a confirmação da prévia.
import { useRef, useState } from 'react';
import { useForm } from '@inertiajs/react';
import { Upload } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { cn } from '@/Lib/utils';

interface Props { credentialId: number; limites: { tamanho_max_kb: number; extensoes: string[] } }

export default function TrazerRetornoInter({ credentialId, limites }: Props) {
  const campo = useRef<HTMLInputElement>(null);
  const [sobre, setSobre] = useState(false);
  const { transform, post, processing, errors } = useForm<{ arquivo: File | null }>({ arquivo: null });

  const enviar = (arquivo: File | undefined) => {
    if (!arquivo || processing) return;
    transform(() => ({ arquivo }));
    post(`/settings/payment-gateways/${credentialId}/cnab-retorno`, {
      forceFormData: true,
      onFinish: () => { if (campo.current) campo.current.value = ''; },
    });
  };

  return (
    <div>
      <div
        role="group"
        aria-label="Trazer o arquivo de retorno"
        onDragOver={(e) => { e.preventDefault(); setSobre(true); }}
        onDragLeave={() => setSobre(false)}
        onDrop={(e) => { e.preventDefault(); setSobre(false); enviar(e.dataTransfer.files?.[0]); }}
        className={cn(
          'flex flex-col items-center gap-4 rounded-lg border-2 border-dashed px-5 py-6 text-center transition-colors sm:flex-row sm:text-left',
          sobre ? 'border-primary bg-primary/10' : 'border-primary/40 bg-primary/5',
        )}
      >
        <span className="grid size-11 shrink-0 place-items-center rounded-full bg-primary/10 text-primary" aria-hidden="true"><Upload className="size-5" /></span>
        <div className="min-w-0 flex-1">
          <p className="text-sm font-medium text-foreground">
            <span className="max-sm:hidden">Arraste o arquivo de retorno aqui</span>
            <span className="sm:hidden">Arquivo de retorno do Inter</span>
          </p>
          <p className="text-xs text-muted-foreground">{limites.extensoes.join(', ')} · até {Math.round(limites.tamanho_max_kb / 1024)} MB</p>
        </div>
        <input
          ref={campo}
          type="file"
          className="sr-only"
          tabIndex={-1}
          aria-label="Arquivo de retorno do Inter"
          accept={limites.extensoes.map((e) => `.${e}`).join(',')}
          onChange={(e) => enviar(e.target.files?.[0])}
        />
        <Button type="button" className="max-sm:w-full" disabled={processing} onClick={() => campo.current?.click()}>
          {processing ? 'Lendo o arquivo…' : 'Escolher arquivo'}
        </Button>
      </div>
      {errors.arquivo && <p role="alert" className="mt-2 text-sm text-destructive-fg">{errors.arquivo}</p>}
    </div>
  );
}
