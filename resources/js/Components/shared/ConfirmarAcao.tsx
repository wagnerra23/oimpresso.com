// Confirmação de ação das telas fiscais — `AlertDialog` do DS no lugar de `window.confirm()` e
// `window.prompt()`.
//
// Por que existe: as telas de Fiscal e NF-e Brasil confirmavam eventos SEFAZ (manifestação,
// reemissão, retransmissão, aplicar regras) com o diálogo nativo do navegador. Ele não segue o
// tema, não diz o que acontece depois, e o `prompt()` da justificativa não mostrava quantos
// caracteres faltavam — o usuário só descobria o mínimo depois de errar.
//
// O que NÃO faz: não valida regra fiscal. O mínimo da justificativa vem de quem pede (a regra
// continua no servidor); aqui ele só impede enviar algo que o servidor já vai recusar e mostra o
// contador enquanto o usuário digita.
//
// Portal: monta dentro do `.cockpit`, onde vivem os tokens do DS (lápide §5 2026-10-19 — fora
// dele `var(--text)`/`--warn` resolvem vazio). Mesmo contrato de `Pages/Produto/Index.tsx`.

import { useId, useLayoutEffect, useState } from 'react';
import {
  AlertDialog,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';

export interface PedidoConfirmacao {
  titulo: string;
  /** O que acontece ao confirmar, em uma ou duas frases. */
  descricao: string;
  rotuloConfirmar: string;
  /** Ação irreversível ou que mexe em documento fiscal: botão vermelho. */
  perigo?: boolean;
  /** Pede um texto antes de liberar o botão (ex.: justificativa SEFAZ). */
  justificativa?: { rotulo: string; minimo: number; maximo?: number; dica?: string };
  onConfirmar: (justificativa?: string) => void;
}

/** Uso pelo hook `useConfirmarAcao` (`@/Hooks/useConfirmarAcao`). */
export default function ConfirmarAcao({
  pedido,
  onFechar,
}: {
  pedido: PedidoConfirmacao | null;
  onFechar: () => void;
}) {
  const [texto, setTexto] = useState('');
  const [cockpit, setCockpit] = useState<HTMLElement | null>(null);
  const idCampo = useId();
  const idAjuda = useId();

  useLayoutEffect(() => {
    setCockpit(document.querySelector<HTMLElement>('.cockpit'));
  }, []);

  // Gaveta aberta fora do `.cockpit` (no fim do <body>) cobria a pergunta, que ficava escondida e sem resposta: aí ela também abre no <body>.
  const gaveta = pedido === null ? null : document.querySelector('[data-slot="sheet-content"][data-state="open"], [data-slot="dialog-content"][data-state="open"]');
  const onde = gaveta !== null && !cockpit?.contains(gaveta) ? undefined : cockpit;

  const just = pedido?.justificativa;
  const tamanho = texto.trim().length;
  const faltam = just ? Math.max(0, just.minimo - tamanho) : 0;
  const pronto = !just || faltam === 0;

  const fechar = () => {
    setTexto('');
    onFechar();
  };

  const confirmar = () => {
    if (!pedido || !pronto) return;
    const valor = just ? texto.trim() : undefined;
    setTexto('');
    onFechar();
    pedido.onConfirmar(valor);
  };

  return (
    <AlertDialog open={pedido !== null} onOpenChange={(aberto) => !aberto && fechar()}>
      <AlertDialogContent container={onde} data-contract="confirmar-acao">
        <AlertDialogHeader>
          <AlertDialogTitle>{pedido?.titulo}</AlertDialogTitle>
          <AlertDialogDescription>{pedido?.descricao}</AlertDialogDescription>
        </AlertDialogHeader>

        {just ? (
          <Stack gap={1}>
            <Label htmlFor={idCampo}>{just.rotulo}</Label>
            <Textarea
              id={idCampo}
              autoFocus
              rows={3}
              value={texto}
              maxLength={just.maximo}
              aria-describedby={idAjuda}
              aria-invalid={tamanho > 0 && !pronto ? true : undefined}
              onChange={(e) => setTexto(e.target.value)}
              onKeyDown={(e) => {
                if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
                  e.preventDefault();
                  confirmar();
                }
              }}
            />
            <p id={idAjuda} aria-live="polite" className="text-xs text-muted-foreground">
              {faltam > 0
                ? `Faltam ${faltam} caractere${faltam === 1 ? '' : 's'} (mínimo ${just.minimo}).`
                : `${tamanho} caracteres — pronto para enviar (Ctrl+Enter).`}
              {just.dica ? ` ${just.dica}` : ''}
            </p>
          </Stack>
        ) : null}

        <AlertDialogFooter>
          <AlertDialogCancel>Cancelar</AlertDialogCancel>
          <Button
            variant={pedido?.perigo ? 'destructive' : 'default'}
            onClick={confirmar}
            disabled={!pronto}
            data-contract="confirmar-acao-ok"
          >
            {pedido?.rotuloConfirmar}
          </Button>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  );
}
