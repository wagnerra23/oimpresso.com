import { cn } from '@/Lib/utils';

export interface TelaDoSistemaProps {
  src: string;
  alt: string;
  width: number;
  height: number;
  /** `celular` põe a moldura do aparelho; `janela` só a borda. */
  formato?: 'celular' | 'janela';
  /** A do topo da página carrega já; as outras esperam a rolagem. */
  prioridade?: boolean;
}

/** Tela real do sistema com dados fictícios. Nunca usar captura de empresa cliente. */
export default function TelaDoSistema({ src, alt, width, height, formato = 'janela', prioridade = false }: TelaDoSistemaProps) {
  return (
    <div
      className={cn(
        'overflow-hidden bg-card shadow-xl',
        formato === 'celular' ? 'rounded-3xl border-4 border-foreground/80' : 'rounded-xl border border-border',
      )}
    >
      <img src={src} alt={alt} width={width} height={height} loading={prioridade ? 'eager' : 'lazy'} className="block h-auto w-full" />
    </div>
  );
}
