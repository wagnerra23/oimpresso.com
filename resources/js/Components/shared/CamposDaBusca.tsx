// "Configurar campos de busca" (UC-V456): onde a busca de produto da venda procura. O botão que abre
// vem de quem usa (`children`); a lista e os nomes são os mesmos em todas as telas.
import type { ReactElement } from 'react';
import { Inline } from '@/Components/layout';
import { Checkbox } from '@/Components/ui/checkbox';
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';
import { ALL_SEARCH_FIELDS, rotuloDoCampo, type NomesDosCampos } from '@/Lib/campos-da-busca';

interface Props {
  campos: string[];
  onAlternar: (key: string) => void;
  /** Nomes que a empresa deu aos campos personalizados; sem eles, "Campo personalizado N". */
  nomes?: NomesDosCampos | null;
  /** Onde o painel monta; a Venda V3 passa o `.cockpit`, para herdar o tema. */
  container?: HTMLElement | null;
  children: ReactElement;
}

export default function CamposDaBusca({ campos, onAlternar, nomes, container, children }: Props) {
  return (
    <Popover>
      <PopoverTrigger asChild>{children}</PopoverTrigger>
      <PopoverContent side="bottom" align="end" sideOffset={8} container={container} className="w-72 p-0">
        <div className="border-b border-border px-3 py-2">
          <p className="text-xs font-medium text-foreground">Buscar produto por:</p>
          <p className="text-[10px] text-muted-foreground mt-0.5">A escolha fica guardada neste navegador</p>
        </div>
        <ul className="py-1" role="group" aria-label="Campos de busca">
          {ALL_SEARCH_FIELDS.map((field) => (
            <li key={field.key}>
              <Inline asChild gap={2} className="w-full cursor-pointer px-3 py-1.5 text-sm hover:bg-accent hover:text-accent-foreground">
                <label htmlFor={`search-field-${field.key}`}>
                  <Checkbox
                    id={`search-field-${field.key}`}
                    checked={campos.includes(field.key)}
                    onCheckedChange={() => onAlternar(field.key)}
                    data-testid={`search-field-${field.key}`}
                  />
                  <span className="select-none">{rotuloDoCampo(field, nomes)}</span>
                </label>
              </Inline>
            </li>
          ))}
        </ul>
      </PopoverContent>
    </Popover>
  );
}
