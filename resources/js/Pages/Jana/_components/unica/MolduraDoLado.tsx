// A moldura do que abre ao lado da conversa: título, voltar, fechar e a área que rola.
// Largo, as abas (UC-JUNICA-23) ficam na barra de cima e o painel não tem linha de título (o título fica
// para o leitor de tela). Estreito, as abas ocupam a linha do título. Abrir põe o foco no título; Esc fecha (UC-JUNICA-24).

import { ChevronLeft, X } from 'lucide-react';
import { useEffect, useRef, type ReactNode } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';

export function Carregando() {
    return (
        <Stack gap={3} role="status" aria-busy="true" aria-label="Carregando">
            <Skeleton className="h-24 w-full" />
            <Skeleton className="h-24 w-full" />
        </Stack>
    );
}

export function MolduraDoLado({
    titulo,
    voltarPara,
    onVoltar,
    onFechar,
    abas,
    semCabecalho = false,
    focoVez = 0,
    children,
}: {
    titulo: string;
    voltarPara?: string;
    onVoltar?: () => void;
    onFechar: () => void;
    /** A barra de abas, quando há duas ou mais: entra no lugar do título. */
    abas?: ReactNode;
    /** As abas estão na barra de cima: sem linha de título, o conteúdo começa no alto (o título fica para o leitor de tela). */
    semCabecalho?: boolean;
    /** Muda a cada abertura feita pela pessoa: o foco vai para o título. */
    focoVez?: number;
    children: ReactNode;
}) {
    const cabeca = useRef<HTMLHeadingElement>(null);
    const lado = useRef<HTMLElement>(null);
    const fechar = useRef(onFechar);
    fechar.current = onFechar;
    useEffect(() => {
        if (focoVez > 0) cabeca.current?.focus({ preventScroll: true });
    }, [focoVez]);
    // Esc com o foco no painel fecha. Menu aberto dentro dele trata o próprio Esc (e marca o evento).
    useEffect(() => {
        const el = lado.current;
        if (!el) return;
        const tecla = (e: KeyboardEvent) => {
            if (e.key !== 'Escape' || e.defaultPrevented) return;
            e.stopPropagation();
            fechar.current();
        };
        el.addEventListener('keydown', tecla);
        return () => el.removeEventListener('keydown', tecla);
    }, []);
    return (
        <Stack asChild gap={0} className="h-full min-h-0 bg-background">
            <aside ref={lado} id="jana-lado" aria-label={titulo} data-contract="unica-lado">
                {semCabecalho ? (
                    <h2 ref={cabeca} tabIndex={-1} className="sr-only">
                        {titulo}
                    </h2>
                ) : (
                    <Inline
                        gap={1}
                        className="min-h-11.5 shrink-0 gap-1.5 border-b border-border py-1 pl-4 pr-2"
                    >
                        {onVoltar && (
                            <Button
                                variant="ghost"
                                size="icon"
                                className="-ml-2.5 shrink-0 text-muted-foreground"
                                onClick={onVoltar}
                                aria-label={voltarPara ? `Voltar para ${voltarPara}` : 'Voltar'}
                            >
                                <ChevronLeft className="size-4.5" aria-hidden />
                            </Button>
                        )}
                        <h2
                            ref={cabeca}
                            tabIndex={-1}
                            className={
                                abas
                                    ? 'sr-only'
                                    : 'min-w-0 flex-1 truncate text-[length:var(--fs-5)] font-semibold outline-none'
                            }
                        >
                            {titulo}
                        </h2>
                        {abas}
                        <Button
                            variant="ghost"
                            size="icon"
                            className="ml-auto shrink-0 text-muted-foreground"
                            onClick={onFechar}
                            aria-label={`Fechar ${titulo}`}
                        >
                            <X className="size-4.5" aria-hidden />
                        </Button>
                    </Inline>
                )}
                <div
                    id="jana-lado-conteudo"
                    role={abas || semCabecalho ? 'tabpanel' : undefined}
                    aria-labelledby={abas || semCabecalho ? 'jana-aba-ativa' : undefined}
                    className="min-h-0 flex-1 overflow-y-auto px-4 py-3"
                >
                    {children}
                </div>
            </aside>
        </Stack>
    );
}
