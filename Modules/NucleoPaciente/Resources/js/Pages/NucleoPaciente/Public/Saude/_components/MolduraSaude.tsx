// Moldura comum das telas de saúde do app do paciente (US-ASSOC-040 a 043 · ADR 0488 D2): celular
// primeiro, letra de 16 px, alvos de 44 px e o "Voltar ao início" que leva ao app (`/paciente/{token}`).
// Com a barra do associado (fluxo único, 2026-12-05), a tela mostra a MESMA barra de baixo do início, com a aba
// marcada: ir de Exercícios a Documentos é 1 toque. Sem barra (paciente só da clínica), fica o "Voltar ao início".
import { Head } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { ReactNode } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { BarraDoApp, type DestinoDaBarra } from '../../_components/Hoje';

export function MolduraSaude({ titulo, token, children, barra, ativo }: { titulo: string; token: string; children: ReactNode; barra?: DestinoDaBarra[] | null; ativo?: string }) {
  const comBarra = !!barra && barra.length > 0;
  return (
    <Stack align="center" className="min-h-dvh bg-background text-base text-foreground" data-screen-label={`Núcleo · App do paciente · ${titulo}`}>
      <Head title={titulo} />
      <Stack asChild gap={5} className={comBarra ? 'w-full max-w-md px-4 pt-6 pb-28' : 'w-full max-w-md px-4 pt-6 pb-8'}>
        <main>
          {!comBarra && (
            <a href={`/paciente/${token}`} className="min-h-11 text-base font-medium text-primary underline-offset-4 hover:underline">
              <Inline gap={2} className="min-h-11">
                <ArrowLeft className="size-5" aria-hidden="true" />
                <span>Voltar ao início</span>
              </Inline>
            </a>
          )}
          <h1 className="text-2xl font-semibold">{titulo}</h1>
          {children}
        </main>
      </Stack>
      {comBarra && <BarraDoApp destinos={barra} ativo={ativo ?? null} />}
    </Stack>
  );
}
