// Moldura comum das telas de saúde do app do paciente (US-ASSOC-040 a 043 · ADR 0488 D2): celular
// primeiro, letra de 16 px, alvos de 44 px e o "Voltar ao início" que leva ao app (`/paciente/{token}`).
// A barra de navegação do app é da tela de início (onda A); estas telas só têm a volta.
import { Head } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { ReactNode } from 'react';
import { Inline, Stack } from '@/Components/layout';

export function MolduraSaude({ titulo, token, children }: { titulo: string; token: string; children: ReactNode }) {
  return (
    <Stack align="center" className="min-h-dvh bg-background text-base text-foreground" data-screen-label={`Núcleo · App do paciente · ${titulo}`}>
      <Head title={titulo} />
      <Stack asChild gap={5} className="w-full max-w-md px-4 pt-6 pb-8">
        <main>
          <a href={`/paciente/${token}`} className="min-h-11 text-base font-medium text-primary underline-offset-4 hover:underline">
            <Inline gap={2} className="min-h-11">
              <ArrowLeft className="size-5" aria-hidden="true" />
              <span>Voltar ao início</span>
            </Inline>
          </a>
          <h1 className="text-2xl font-semibold">{titulo}</h1>
          {children}
        </main>
      </Stack>
    </Stack>
  );
}
