// Tamanhos que a cliente veste (UC-VLOJ-238), na aba Identificação, só pessoa física. Fechado enquanto está vazio:
// quem não vende roupa vê uma linha a mais e nada além disso. Grava ao sair do campo, pelo mesmo caminho dos outros.
import { useEffect, useState } from 'react';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Grid } from '@/Components/layout';

const CAMPOS = [['tamanho_blusa', 'Blusa', 'M'], ['tamanho_calca', 'Calça', '40'], ['tamanho_calcado', 'Calçado', '37']] as const;
type Campo = (typeof CAMPOS)[number][0];
export type Tamanhos = Partial<Record<Campo, string | null>>;

interface Props {
  contact: { id: number } & Tamanhos;
  disabled: boolean;
  salvar: (campo: string, valor: string) => void;
  /** Aviso do campo (salvando, salvo ou o erro do servidor). */
  aviso: (campo: string) => React.ReactNode;
}

export default function TamanhosDaCliente({ contact, disabled, salvar, aviso }: Props) {
  const ler = (): Record<Campo, string> => ({ tamanho_blusa: contact.tamanho_blusa ?? '', tamanho_calca: contact.tamanho_calca ?? '', tamanho_calcado: contact.tamanho_calcado ?? '' });
  const [valores, setValores] = useState(ler);
  const [gravados, setGravados] = useState(ler);
  // eslint-disable-next-line react-hooks/exhaustive-deps -- só ao trocar de cliente; recarregar a lista não apaga o que está sendo digitado
  useEffect(() => { setValores(ler()); setGravados(ler()); }, [contact.id]);

  return (
    <details key={contact.id} className="mt-4" open={CAMPOS.some(([c]) => !!contact[c]) || undefined}>
      <summary className="cursor-pointer text-sm text-muted-foreground">Tamanhos que veste</summary>
      <Grid cols={3} gap={3} className="mt-3">
        {CAMPOS.map(([campo, nome, exemplo]) => (
          <div key={campo}>
            <Label htmlFor={`id-${campo}`}>{nome}</Label>
            <Input
              id={`id-${campo}`} maxLength={10} placeholder={`Ex.: ${exemplo}`} disabled={disabled} value={valores[campo]}
              onChange={(e) => setValores((v) => ({ ...v, [campo]: e.target.value }))}
              onBlur={() => {
                const valor = valores[campo].trim();
                if (valor === gravados[campo]) return;
                setGravados((g) => ({ ...g, [campo]: valor }));
                salvar(campo, valor);
              }}
            />
            {aviso(campo)}
          </div>
        ))}
      </Grid>
    </details>
  );
}
