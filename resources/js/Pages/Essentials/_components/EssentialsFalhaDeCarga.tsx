// Portão de erro em volta do `<Deferred>` das telas do Essentials.
//
// Por que não o `<DeferredComErro>` do DS direto: o guard de arquitetura
// `InertiaDeferredFrontendGuardTest` exige que a PÁGINA importe `Deferred` de
// '@inertiajs/react' (é como ele prova que a região deferida está embrulhada). Então a página
// segue escrevendo o seu `<Deferred>`, e este portão só decide o que mostrar ANTES dele, com o
// mesmo detector do DS (`useFalhaDeferida`): carga adiada que falhou vira o `Alert` com
// "Tentar de novo" (mesmo texto do `DeferredComErro`), em vez de esqueleto eterno.
//
// Uso:
//   <EssentialsFalhaDeCarga data="holidays" titulo="Não foi possível carregar os feriados." fallback={<Skeleton …/>}>
//     <Deferred data="holidays" fallback={<Skeleton …/>}>…</Deferred>
//   </EssentialsFalhaDeCarga>

import { AlertTriangle } from 'lucide-react';
import { useEffect, useRef, type ReactNode } from 'react';

import { useFalhaDeferida } from '@/Components/shared/useFalhaDeferida';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';

interface Props {
  /** As mesmas chaves do `<Deferred>` de dentro. */
  data: string | string[];
  /** O que não carregou, dito para quem opera. */
  titulo: string;
  /** Esqueleto mostrado enquanto "Tentar de novo" está em voo (o mesmo do `<Deferred>`). */
  fallback: ReactNode;
  children: ReactNode;
}

export default function EssentialsFalhaDeCarga({ data, titulo, fallback, children }: Props) {
  const falha = useFalhaDeferida(Array.isArray(data) ? data : [data]);

  // Depois de "Tentar de novo" o botão sai (entra o esqueleto); se falhar de novo, o foco volta
  // a ele — só se ficou perdido no body, nunca tirando de onde o usuário o pôs.
  const botao = useRef<HTMLButtonElement | null>(null);
  const voltarFoco = useRef(false);
  useEffect(() => {
    if (!falha.falhou || !voltarFoco.current) return;
    voltarFoco.current = false;
    if (document.activeElement === document.body) botao.current?.focus();
  }, [falha.falhou]);

  if (falha.tentando) return <div aria-busy="true">{fallback}</div>;

  if (falha.falhou) {
    return (
      <Alert variant="destructive" data-estado="erro">
        <AlertTriangle />
        <AlertTitle>{titulo}</AlertTitle>
        <AlertDescription>
          <p>Nada foi perdido. Tente de novo; se continuar, avise o suporte.</p>
          <Button
            ref={botao}
            type="button"
            variant="outline"
            size="sm"
            onClick={() => { voltarFoco.current = true; falha.tentarDeNovo(); }}
          >
            Tentar de novo
          </Button>
        </AlertDescription>
      </Alert>
    );
  }

  return <>{children}</>;
}
