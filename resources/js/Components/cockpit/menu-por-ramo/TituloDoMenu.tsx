// Título da tela que monta o próprio cabeçalho (Fabricação, Fiscal, Configurações): com o menu por ramo, os nomes em que a
// pessoa clicou; sem ele, o de sempre. Quem usa o `PageHeader` já ganha isso dele.
import { cn } from '@/Lib/utils';
import { CABE_NO_CELULAR, useNomeNoMenu, type TituloDaTela } from './menu';

export function NomeDaTela({ title, suffix = '' }: TituloDaTela) {
  if (!suffix) return <>{title}</>;
  const curto = title.length + suffix.length <= CABE_NO_CELULAR;
  const [traco, nome] = suffix.startsWith(' · ') ? [' · ', suffix.slice(3)] : ['', suffix];
  return (
    <>
      <span className={curto ? undefined : 'max-md:hidden'}>{title}<span className="text-muted-foreground">{traco}</span></span>
      <span className={cn('text-muted-foreground', !curto && 'max-md:text-foreground')}>{nome}</span>
    </>
  );
}

export default function TituloDoMenu({ title }: { title: string }) {
  const doMenu = useNomeNoMenu();
  return doMenu ? <NomeDaTela {...doMenu} /> : <>{title}</>;
}
