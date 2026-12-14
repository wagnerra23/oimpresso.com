// Seletor de usuários das telas do Essentials (acesso a livro da Base de conhecimento, atribuídos
// de tarefa). Antes eram botões soltos sem busca e sem estado anunciado — ruim com muitos usuários
// e mudo para leitor de tela. Aqui: busca por nome, "Marcar todos os visíveis"/"Limpar",
// `aria-pressed` em cada opção e contagem anunciada.
//
// Só muda a lista de ids escolhidos; quem grava é o formulário da tela.

import { useId, useMemo, useState } from 'react';
import { Check, Search } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Inline, Stack } from '@/Components/layout';

export interface OpcaoUsuario {
  id: number;
  label: string;
}

interface Props {
  rotulo: string;
  usuarios: OpcaoUsuario[];
  selecionados: number[];
  onChange: (ids: number[]) => void;
  /** Texto quando nada está marcado (ex.: "Sem ninguém marcado, a tarefa fica com você."). */
  vazio?: string;
  erro?: string;
}

const normalizar = (s: string) => s.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();

export default function SeletorUsuarios({ rotulo, usuarios, selecionados, onChange, vazio, erro }: Props) {
  const [busca, setBusca] = useState('');
  const id = useId();
  const visiveis = useMemo(() => {
    const q = normalizar(busca.trim());
    return q ? usuarios.filter((u) => normalizar(u.label).includes(q)) : usuarios;
  }, [busca, usuarios]);

  const alternar = (uid: number) =>
    onChange(selecionados.includes(uid) ? selecionados.filter((x) => x !== uid) : [...selecionados, uid]);

  const marcarVisiveis = () => onChange(Array.from(new Set([...selecionados, ...visiveis.map((u) => u.id)])));

  const contagem =
    selecionados.length === 0
      ? (vazio ?? 'Ninguém marcado.')
      : `${selecionados.length} de ${usuarios.length} marcado${selecionados.length === 1 ? '' : 's'}.`;

  return (
    <Stack gap={1} role="group" aria-labelledby={`${id}-rotulo`}>
      <span id={`${id}-rotulo`} className="text-sm font-medium leading-none">{rotulo}</span>
      <Inline gap={2} wrap>
        <div className="relative min-w-0 flex-1">
          <Search size={14} aria-hidden className="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-muted-foreground" />
          <Input
            type="search"
            value={busca}
            onChange={(e) => setBusca(e.target.value)}
            placeholder="Buscar pelo nome…"
            aria-label={`Buscar em ${rotulo.toLowerCase()}`}
            className="pl-8"
          />
        </div>
        <Button type="button" variant="outline" size="sm" onClick={marcarVisiveis} disabled={!visiveis.length}>
          {busca ? 'Marcar os encontrados' : 'Marcar todos'}
        </Button>
        <Button type="button" variant="ghost" size="sm" onClick={() => onChange([])} disabled={!selecionados.length}>
          Limpar
        </Button>
      </Inline>
      <Inline gap={2} wrap className="max-h-48 overflow-y-auto rounded-md border border-border p-2">
        {visiveis.map((u) => {
          const marcado = selecionados.includes(u.id);
          return (
            <Button
              key={u.id}
              type="button"
              size="sm"
              variant={marcado ? 'default' : 'outline'}
              aria-pressed={marcado}
              onClick={() => alternar(u.id)}
              className="h-8 gap-1"
            >
              {marcado && <Check size={12} aria-hidden />}
              {u.label}
            </Button>
          );
        })}
        {!visiveis.length && (
          <p className="px-1 py-1 text-xs text-muted-foreground">
            Nenhum usuário com “{busca}”. Confira a grafia ou limpe a busca.
          </p>
        )}
      </Inline>
      <p role="status" aria-live="polite" className="text-xs text-muted-foreground">{contagem}</p>
      {erro && <p role="alert" className="text-xs text-destructive">{erro}</p>}
    </Stack>
  );
}
