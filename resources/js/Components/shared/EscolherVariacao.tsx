// Busca de produto que devolve a variação escolhida (US-COM-036). Usa o mesmo endpoint da compra, já filtrado pela
// empresa. A grade de tamanho e cor continua no GradeProductCombobox; aqui cada variação é uma linha.

import { useEffect, useState } from 'react';
import { Command, CommandEmpty, CommandInput, CommandItem, CommandList } from '@/Components/ui/command';
import { pedir } from '@/Lib/pedir';

export interface VariacaoEscolhida {
  variation_id: number;
  nome: string;
  /** Unidades do produto, só quando o endereço da busca as devolve. */
  unidades?: { id: number; nome: string }[];
}

interface Props {
  rotulo: string;
  /** Outra busca com a mesma resposta (text + variation_id), filtrada pela empresa no servidor. */
  url?: string;
  onEscolher: (v: VariacaoEscolhida) => void;
}

export default function EscolherVariacao({ rotulo, url = '/purchases/get_products', onEscolher }: Props) {
  const [termo, setTermo] = useState('');
  const [achados, setAchados] = useState<VariacaoEscolhida[] | null>(null);

  useEffect(() => {
    if (termo.trim().length < 2) {
      setAchados(null);
      return;
    }
    let vivo = true;
    const espera = setTimeout(() => {
      pedir<{ text: string; variation_id: number; unidades?: { id: number; nome: string }[] }[]>(`${url}?${new URLSearchParams({ term: termo.trim() })}`)
        .then((linhas) => {
          if (vivo) setAchados(linhas.filter((l) => l.variation_id > 0).slice(0, 12).map((l) => ({ variation_id: l.variation_id, nome: l.text, unidades: l.unidades })));
        })
        .catch(() => {
          if (vivo) setAchados([]);
        });
    }, 250);
    return () => {
      vivo = false;
      clearTimeout(espera);
    };
  }, [termo, url]);

  return (
    <Command shouldFilter={false} className="relative overflow-visible rounded-md border border-input bg-background">
      <CommandInput value={termo} onValueChange={setTermo} placeholder={rotulo} aria-label={rotulo} />
      <CommandList className={`absolute left-0 right-0 top-full z-50 mt-1 max-h-64 rounded-md border bg-popover shadow-md ${achados === null ? 'hidden' : ''}`}>
        {achados !== null && (
          <>
            <CommandEmpty>Nenhum produto encontrado.</CommandEmpty>
            {achados.map((a) => (
              <CommandItem key={a.variation_id} value={String(a.variation_id)} onSelect={() => {
                onEscolher(a);
                setTermo('');
              }}>
                {a.nome}
              </CommandItem>
            ))}
          </>
        )}
      </CommandList>
    </Command>
  );
}
