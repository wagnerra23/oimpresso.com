// Peças das telas da empresa de software: campo, escolha, janela de formulário, cartão e a busca de empresa.
import { useId, useState, type FormEvent, type ReactNode } from 'react';
import { X } from 'lucide-react';
import { Box, Inline, Stack, Text } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import { useCockpit } from '@/Hooks/useCockpit';
import { SITUACAO, TOM_DA_SITUACAO, type Empresa, type Opcao } from './comum';

export const Situacao = ({ s }: { s: string }) => <Badge variant={TOM_DA_SITUACAO[s] ?? 'neutral'} dot>{SITUACAO[s] ?? s}</Badge>;
export const Miudo = ({ children }: { children: ReactNode }) => <Text size="xs" tone="muted" as="span">{children}</Text>;

/** Abre a gaveta da tarefa na lista da Equipe. */
export const LinkDaTarefa = ({ id, children }: { id: string; children?: ReactNode }) => (
  <a className="font-medium text-primary underline-offset-4 hover:underline" href={`/forja/trabalho?tarefa=${encodeURIComponent(id)}`}>{children ?? id}</a>
);

export function Cartao({ titulo, acao, children, id }: { titulo?: ReactNode; acao?: ReactNode; children: ReactNode; id?: string }) {
  return (
    <Box bg="card" border rounded="lg" p={4} data-cartao={id}>
      <Stack gap={3}>
        {(titulo || acao) && (
          <Inline justify="between" gap={3} wrap>
            <Text as="h2" size="base" weight="semibold">{titulo}</Text>
            {acao && <Inline gap={2} wrap>{acao}</Inline>}
          </Inline>
        )}
        {children}
      </Stack>
    </Box>
  );
}

export function Campo({ rotulo, ajuda, erro, children }: { rotulo: string; ajuda?: string; erro?: string | null; children: (id: string) => ReactNode }) {
  const id = useId();
  return (
    <Stack gap={1}>
      <Label htmlFor={id}>{rotulo}</Label>
      {children(id)}
      {ajuda && <Miudo>{ajuda}</Miudo>}
      {erro && <Text size="sm" tone="destructive" role="alert">{erro}</Text>}
    </Stack>
  );
}

export function Escrever({ rotulo, valor, mudar, tipo = 'text', ajuda, linhas, limite, desligado }: {
  rotulo: string; valor: string; mudar: (v: string) => void; tipo?: string; ajuda?: string; linhas?: number; limite?: number; desligado?: boolean;
}) {
  return (
    <Campo rotulo={rotulo} ajuda={ajuda}>
      {(id) => (linhas
        ? <Textarea id={id} rows={linhas} maxLength={limite} disabled={desligado} value={valor} onChange={(e) => mudar(e.target.value)} />
        : <Input id={id} type={tipo} maxLength={limite} disabled={desligado} value={valor} onChange={(e) => mudar(e.target.value)} />)}
    </Campo>
  );
}

const NENHUM = '__nenhum';

export function Escolher({ rotulo, valor, mudar, opcoes, vazio, ajuda, desligado }: {
  rotulo: string; valor: string; mudar: (v: string) => void; opcoes: Opcao[]; /** nome da escolha vazia, se ela existe */ vazio?: string; ajuda?: string; desligado?: boolean;
}) {
  const cockpit = useCockpit();
  return (
    <Campo rotulo={rotulo} ajuda={ajuda}>
      {(id) => (
        <Select value={valor || (vazio ? NENHUM : '')} onValueChange={(v) => mudar(v === NENHUM ? '' : v)} disabled={desligado}>
          <SelectTrigger id={id} className="w-full"><SelectValue placeholder="Escolha" /></SelectTrigger>
          <SelectContent container={cockpit}>
            {vazio && <SelectItem value={NENHUM}>{vazio}</SelectItem>}
            {opcoes.map((o) => <SelectItem key={o.value} value={o.value}>{o.label}</SelectItem>)}
          </SelectContent>
        </Select>
      )}
    </Campo>
  );
}

const semAcento = (t: string) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

/** Escolhe em uma lista longa escrevendo: empresa, tarefa. O que foi escolhido fica à vista, com o X. */
export function Buscar<T extends { id: number | string; nome: string }>({ rotulo, todos, escolhidos, mudar, um, ajuda, dica = 'Escreva para achar' }: {
  rotulo: string; todos: T[]; escolhidos: Array<T['id']>; mudar: (ids: Array<T['id']>) => void; /** só uma escolha */ um?: boolean; ajuda?: string; dica?: string;
}) {
  const [texto, setTexto] = useState('');
  const alvo = semAcento(texto.trim());
  const achados = alvo ? todos.filter((x) => !escolhidos.includes(x.id) && semAcento(`${x.id} ${x.nome}`).includes(alvo)).slice(0, 8) : [];
  const nome = (id: T['id']) => todos.find((x) => x.id === id)?.nome ?? String(id);
  const escolher = (id: T['id']) => { mudar(um ? [id] : [...escolhidos, id]); setTexto(''); };
  return (
    <Campo rotulo={rotulo} ajuda={ajuda}>
      {(campo) => (
        <Stack gap={2}>
          {escolhidos.length > 0 && (
            <Inline gap={1} wrap>
              {escolhidos.map((id) => (
                <Badge key={id} variant="secondary">
                  {nome(id)}
                  <button type="button" aria-label={`Tirar ${nome(id)}`} onClick={() => mudar(escolhidos.filter((x) => x !== id))}><X className="size-3" aria-hidden /></button>
                </Badge>
              ))}
            </Inline>
          )}
          {(!um || escolhidos.length === 0) && (
            <Input id={campo} value={texto} placeholder={dica} autoComplete="off" onChange={(e) => setTexto(e.target.value)}
              onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); if (achados[0]) escolher(achados[0].id); } }} />
          )}
          {alvo && (achados.length
            ? <Stack gap={0} aria-label="Encontrados" role="group">{achados.map((x) => <Button key={x.id} type="button" variant="ghost" size="sm" className="h-auto justify-start whitespace-normal py-1.5 text-left" onClick={() => escolher(x.id)}>{x.nome}</Button>)}</Stack>
            : <Miudo>Nada encontrado.</Miudo>)}
        </Stack>
      )}
    </Campo>
  );
}
export const BuscarEmpresas = (p: { rotulo: string; empresas: Empresa[]; escolhidas: number[]; mudar: (ids: number[]) => void; um?: boolean; ajuda?: string }) => (
  <Buscar rotulo={p.rotulo} todos={p.empresas} escolhidos={p.escolhidas} mudar={p.mudar} um={p.um} ajuda={p.ajuda} dica="Escreva o nome da empresa" />
);

/** Janela com formulário. `salvar` devolve o erro para ficar na janela com o que foi escrito, ou nulo para fechar. */
export function Janela({ titulo, explica, botao, salvar, fechar, children, larga }: {
  titulo: string; explica?: string; botao: string; salvar: () => Promise<string | null>; fechar: () => void; children: ReactNode; larga?: boolean;
}) {
  const [erro, setErro] = useState<string | null>(null);
  const [indo, setIndo] = useState(false);
  const cockpit = useCockpit();
  const enviar = async (e: FormEvent) => {
    e.preventDefault();
    e.stopPropagation();
    setIndo(true);
    const r = await salvar();
    setIndo(false);
    setErro(r);
    if (r === null) fechar();
  };
  return (
    <Dialog open onOpenChange={(v) => !v && !indo && fechar()}>
      <DialogContent container={cockpit} className={larga ? 'max-h-[90dvh] overflow-y-auto sm:max-w-2xl' : 'max-h-[90dvh] overflow-y-auto'}>
        <form onSubmit={(e) => void enviar(e)} noValidate>
          <Stack gap={4}>
            <DialogHeader>
              <DialogTitle>{titulo}</DialogTitle>
              <DialogDescription className={explica ? undefined : 'sr-only'}>{explica ?? titulo}</DialogDescription>
            </DialogHeader>
            {children}
            {erro && <Text size="sm" tone="destructive" role="alert">{erro}</Text>}
            <DialogFooter>
              <Button type="button" variant="outline" disabled={indo} onClick={fechar}>Cancelar</Button>
              <Button type="submit" disabled={indo}>{indo ? 'Salvando…' : botao}</Button>
            </DialogFooter>
          </Stack>
        </form>
      </DialogContent>
    </Dialog>
  );
}
