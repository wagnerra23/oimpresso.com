// Busca dos relatórios no servidor (`q`): vale em todas as páginas. Aplica com Enter ou ao sair do campo,
// não a cada tecla. Molde: a busca do relatório de estoque.
import { useEffect, useId, useState } from 'react';
import { Input } from '@/Components/ui/input';
import { CampoFiltro } from './CampoFiltro';

export function RelatoriosBusca({ rotulo, dica, valor, buscar }: { rotulo: string; dica: string; valor?: string; buscar: (q: string) => void }) {
  const atual = valor ?? '';
  const [texto, setTexto] = useState(atual);
  const id = useId();
  useEffect(() => setTexto(atual), [atual]);
  const aplicar = () => {
    if (texto.trim() !== atual) buscar(texto.trim());
  };

  return (
    <CampoFiltro rotulo={rotulo} largura={atual ? 'w-64' : 'w-64 print:hidden'}>
      <Input
        type="search" aria-label={rotulo} aria-describedby={id} placeholder={dica}
        value={texto}
        onChange={e => setTexto(e.target.value)}
        onBlur={aplicar}
        onKeyDown={e => { if (e.key === 'Enter') aplicar(); }}
      />
      <span id={id} className="text-[11px] text-muted-foreground print:hidden">Enter para buscar em todas as páginas</span>
    </CampoFiltro>
  );
}
