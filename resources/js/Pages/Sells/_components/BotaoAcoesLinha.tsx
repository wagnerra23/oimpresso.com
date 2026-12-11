import { forwardRef, type ButtonHTMLAttributes } from 'react';
import { MoreVertical } from 'lucide-react';
import { cn } from '@/Lib/utils';

/**
 * Botão ⋮ que abre o menu de ações de uma linha nas listas de Vendas.
 *
 * Mesma anatomia do `.vd-row-act` de Todas as vendas (`sells-cowork.css`, vindo do protótipo):
 * 22×22, borda `--border`, raio 4px, ícone de 11px em `--text-mute` e, no hover, o verde de ação
 * (`--pos`, o par global do `--vd-green` daquela tela). Até 2026-12-11 cada lista tinha o seu:
 * Lista de POS e Remessas usavam o `Button` ghost de 36px sem borda (Remessas com o ⋯ deitado) e
 * Rascunhos um outline de 28px.
 *
 * Encaminha a `ref` e as props para funcionar como `DropdownMenuTrigger asChild`. O `aria-label`
 * (que diz de qual linha são as ações) vem de quem usa.
 */
const BotaoAcoesLinha = forwardRef<HTMLButtonElement, ButtonHTMLAttributes<HTMLButtonElement>>(
  function BotaoAcoesLinha({ className, type = 'button', title = 'Ações', ...rest }, ref) {
    return (
      <button
        ref={ref}
        type={type}
        title={title}
        className={cn(
          'inline-grid size-[22px] shrink-0 cursor-pointer place-items-center rounded-[4px] border border-[var(--border)] bg-transparent text-[var(--text-mute)] transition-colors',
          'hover:border-[var(--pos)] hover:bg-[var(--pos-soft)] hover:text-[var(--pos)]',
          'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-50',
          className,
        )}
        {...rest}
      >
        <MoreVertical size={11} aria-hidden />
      </button>
    );
  },
);

export default BotaoAcoesLinha;
