// No celular, a lista larga corre para o lado. Este aviso vem logo acima da tabela e só aparece quando ela passa da tela.
import { useEffect, useRef, useState } from 'react';

export function DicaDeRolagem() {
  const aqui = useRef<HTMLParagraphElement>(null);
  const [passa, setPassa] = useState(false);
  // Sem lista de dependências: a largura muda a cada página de linhas.
  useEffect(() => {
    const tabela = aqui.current?.nextElementSibling;
    if (!tabela) return undefined;
    const medir = () => setPassa(tabela.scrollWidth > tabela.clientWidth + 1);
    medir();
    window.addEventListener('resize', medir);
    return () => window.removeEventListener('resize', medir);
  });

  return <p ref={aqui} hidden={!passa} data-contract="dica-de-rolagem" className="text-xs text-muted-foreground sm:hidden print:hidden">Arraste a lista para o lado para ver as outras colunas.</p>;
}
